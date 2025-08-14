<?php
/**
 * Start Payment Controller
 * Initiates the payment process for subscriptions
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoSubscriptionsStartModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    
    public function initContent()
    {
        parent::initContent();
        
        $cart = $this->context->cart;
        
        if (!$this->module->active || !Validate::isLoadedObject($cart) || $cart->nbProducts() <= 0) {
            Tools::redirect('index.php?controller=order&step=1');
        }

        // Validate customer
        $customer = new Customer($cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect('index.php?controller=authentication&back=' . urlencode($this->context->link->getModuleLink($this->module->name, 'start')));
        }

        // Check if cart has subscription products
        if (!$this->hasSubscriptionProducts($cart)) {
            $this->errors[] = $this->module->l('No subscription products found in cart');
            $this->redirectWithNotifications('index.php?controller=order&step=1');
        }

        // Get subscription plan for cart
        $subscriptionData = $this->getCartSubscriptionData($cart);
        
        if (!$subscriptionData) {
            $this->errors[] = $this->module->l('Unable to process subscription');
            $this->redirectWithNotifications('index.php?controller=order&step=1');
        }

        try {
            // Create order first
            $this->module->validateOrder(
                $cart->id,
                Configuration::get('PS_OS_PREPARATION'),
                $cart->getOrderTotal(true, Cart::BOTH),
                $this->module->displayName,
                null,
                [],
                (int)$cart->id_currency,
                false,
                $customer->secure_key
            );

            $orderId = $this->module->currentOrder;
            
            // Create subscription record
            $subscription = $this->createSubscription($orderId, $subscriptionData, $customer);
            
            if (!$subscription) {
                throw new Exception('Failed to create subscription record');
            }

            // Prepare HPP session data
            $hppData = $this->prepareHppData($cart, $customer, $subscription, $subscriptionData);
            
            // Create HPP session
            $apiClient = new TruevoApiClient();
            $result = $apiClient->createHppSession($hppData);
            
            if (!$result['success']) {
                throw new Exception('Failed to create payment session: ' . $result['error']);
            }

            // Redirect to Truevo HPP
            Tools::redirect($result['data']['hpp_url']);
            
        } catch (Exception $e) {
            $this->errors[] = $this->module->l('Payment error: ') . $e->getMessage();
            $this->redirectWithNotifications('index.php?controller=order&step=1');
        }
    }

    private function hasSubscriptionProducts($cart)
    {
        $products = $cart->getProducts();
        
        foreach ($products as $product) {
            if (TruevoProductPlan::hasSubscriptionPlan($product['id_product'], $product['id_product_attribute'])) {
                return true;
            }
        }
        
        return false;
    }

    private function getCartSubscriptionData($cart)
    {
        $products = $cart->getProducts();
        $subscriptionPlans = [];
        
        foreach ($products as $product) {
            $plans = TruevoProductPlan::getPlansForProduct($product['id_product'], $product['id_product_attribute'], true);
            
            if (!empty($plans)) {
                // Use the first plan for now (could be extended to allow plan selection)
                $plan = $plans[0];
                $subscriptionPlans[] = [
                    'product' => $product,
                    'plan' => $plan,
                    'quantity' => $product['quantity']
                ];
            }
        }
        
        if (empty($subscriptionPlans)) {
            return null;
        }
        
        // For simplicity, use the first subscription plan
        // In a more complex implementation, you might want to handle multiple subscription products differently
        return $subscriptionPlans[0];
    }

    private function createSubscription($orderId, $subscriptionData, $customer)
    {
        $plan = new TruevoPlan($subscriptionData['plan']['id_plan']);
        $cart = $this->context->cart;
        
        $subscription = new TruevoSubscription();
        $subscription->id_customer = $customer->id;
        $subscription->id_order = $orderId;
        $subscription->id_plan = $plan->id;
        $subscription->status = 'pending';
        $subscription->amount = $plan->amount * $subscriptionData['quantity'];
        $subscription->currency = $plan->currency;
        $subscription->start_date = date('Y-m-d H:i:s');
        $subscription->max_cycles = $plan->max_cycles;
        
        // Calculate trial end date if applicable
        if ($plan->trial_period_days > 0) {
            $subscription->trial_end_date = $plan->calculateTrialEndDate();
        }
        
        // Calculate first billing date
        $subscription->next_billing_date = $plan->calculateFirstBillingDate();
        
        if ($subscription->add()) {
            return $subscription;
        }
        
        return false;
    }

    private function prepareHppData($cart, $customer, $subscription, $subscriptionData)
    {
        $plan = new TruevoPlan($subscriptionData['plan']['id_plan']);
        $currency = new Currency($cart->id_currency);
        
        // Calculate total amount (including setup fee if applicable)
        $amount = $subscription->amount;
        if ($plan->setup_fee > 0) {
            $amount += $plan->setup_fee;
        }
        
        $hppData = [
            'amount' => $amount * 100, // Convert to cents
            'currency' => $currency->iso_code,
            'reference' => 'SUB-' . $subscription->id . '-' . time(),
            'description' => 'Subscription: ' . $plan->name,
            'customer' => [
                'id' => $customer->id,
                'email' => $customer->email,
                'first_name' => $customer->firstname,
                'last_name' => $customer->lastname,
                'phone' => isset($customer->phone) ? $customer->phone : null
            ],
            'billing_address' => $this->getBillingAddress($cart),
            'return_url' => $this->context->link->getModuleLink($this->module->name, 'return', ['id_subscription' => $subscription->id], true),
            'cancel_url' => $this->context->link->getPageLink('order', true),
            'webhook_url' => $this->context->link->getModuleLink($this->module->name, 'webhook', [], true),
            'metadata' => [
                'subscription_id' => $subscription->id,
                'plan_id' => $plan->id,
                'customer_id' => $customer->id,
                'order_id' => $subscription->id_order,
                'is_subscription' => true,
                'setup_fee' => $plan->setup_fee,
                'recurring_amount' => $plan->amount
            ]
        ];

        // Add subscription-specific data
        if ($plan->trial_period_days > 0) {
            $hppData['metadata']['trial_days'] = $plan->trial_period_days;
        }

        return $hppData;
    }

    private function getBillingAddress($cart)
    {
        $address = new Address($cart->id_address_invoice);
        $country = new Country($address->id_country);
        $state = $address->id_state ? new State($address->id_state) : null;
        
        return [
            'line1' => $address->address1,
            'line2' => $address->address2,
            'city' => $address->city,
            'state' => $state ? $state->name : null,
            'postal_code' => $address->postcode,
            'country' => $country->iso_code
        ];
    }

    private function logError($message, $context = [])
    {
        if (Configuration::get('TRUEVO_LOG_WEBHOOKS')) {
            Db::getInstance()->insert('truevo_log', [
                'level' => 'error',
                'message' => pSQL($message),
                'context' => pSQL(json_encode($context)),
                'date_add' => date('Y-m-d H:i:s')
            ]);
        }
    }
}