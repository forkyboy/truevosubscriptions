<?php
/**
 * Manage Controller
 * Customer subscription management interface
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoSubscriptionsManageModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $auth = true;
    public $authRedirection = 'my-account';
    
    public function initContent()
    {
        parent::initContent();
        
        $customer = $this->context->customer;
        
        // Handle actions
        if (Tools::isSubmit('action')) {
            $this->processAction();
        }
        
        // Get customer subscriptions
        $subscriptions = TruevoSubscription::getByCustomerId($customer->id);
        
        // Format subscriptions for display
        $formattedSubscriptions = [];
        foreach ($subscriptions as $subscriptionData) {
            $subscription = new TruevoSubscription($subscriptionData['id_truevo_subscription']);
            $plan = new TruevoPlan($subscription->id_plan);
            $order = new Order($subscription->id_order);
            
            $formattedSubscriptions[] = [
                'subscription' => $subscription,
                'plan' => $plan,
                'order' => $order,
                'can_cancel' => $this->canCancel($subscription),
                'can_pause' => $this->canPause($subscription),
                'can_resume' => $this->canResume($subscription),
                'renewal_orders' => $this->getRenewalOrders($subscription->id)
            ];
        }
        
        // Get customer payment tokens
        $paymentTokens = TruevoCustomerToken::getCustomerTokensForDisplay($customer->id);
        
        $this->context->smarty->assign([
            'subscriptions' => $formattedSubscriptions,
            'payment_tokens' => $paymentTokens,
            'customer_can_cancel' => Configuration::get('TRUEVO_CUSTOMER_CANCEL'),
            'customer_can_pause' => Configuration::get('TRUEVO_CUSTOMER_PAUSE'),
            'module_name' => $this->module->name
        ]);
        
        $this->setTemplate('module:truevosubscriptions/views/templates/front/manage.tpl');
    }

    private function processAction()
    {
        $action = Tools::getValue('action');
        $subscriptionId = (int)Tools::getValue('id_subscription');
        
        if (!$subscriptionId) {
            $this->errors[] = $this->module->l('Invalid subscription');
            return;
        }
        
        $subscription = new TruevoSubscription($subscriptionId);
        
        if (!Validate::isLoadedObject($subscription) || $subscription->id_customer != $this->context->customer->id) {
            $this->errors[] = $this->module->l('Subscription not found or access denied');
            return;
        }
        
        switch ($action) {
            case 'cancel':
                $this->processCancelSubscription($subscription);
                break;
                
            case 'pause':
                $this->processPauseSubscription($subscription);
                break;
                
            case 'resume':
                $this->processResumeSubscription($subscription);
                break;
                
            case 'update_payment_method':
                $this->processUpdatePaymentMethod($subscription);
                break;
                
            case 'set_default_token':
                $this->processSetDefaultToken();
                break;
                
            case 'delete_token':
                $this->processDeleteToken();
                break;
                
            default:
                $this->errors[] = $this->module->l('Invalid action');
                break;
        }
    }

    private function processCancelSubscription($subscription)
    {
        if (!Configuration::get('TRUEVO_CUSTOMER_CANCEL')) {
            $this->errors[] = $this->module->l('Subscription cancellation is not allowed');
            return;
        }
        
        if (!$this->canCancel($subscription)) {
            $this->errors[] = $this->module->l('This subscription cannot be cancelled');
            return;
        }
        
        $reason = Tools::getValue('cancellation_reason', 'Cancelled by customer');
        
        if ($subscription->cancel($reason, 'customer')) {
            $this->confirmations[] = $this->module->l('Your subscription has been cancelled successfully');
            
            // Send cancellation email
            $this->sendCancellationEmail($subscription);
        } else {
            $this->errors[] = $this->module->l('Failed to cancel subscription. Please contact support.');
        }
    }

    private function processPauseSubscription($subscription)
    {
        if (!Configuration::get('TRUEVO_CUSTOMER_PAUSE')) {
            $this->errors[] = $this->module->l('Subscription pausing is not allowed');
            return;
        }
        
        if (!$this->canPause($subscription)) {
            $this->errors[] = $this->module->l('This subscription cannot be paused');
            return;
        }
        
        $pauseUntil = Tools::getValue('pause_until');
        
        // Default to 1 month if no date specified
        if (!$pauseUntil) {
            $pauseUntil = date('Y-m-d H:i:s', strtotime('+1 month'));
        }
        
        if ($subscription->pause($pauseUntil)) {
            $this->confirmations[] = $this->module->l('Your subscription has been paused successfully');
        } else {
            $this->errors[] = $this->module->l('Failed to pause subscription. Please contact support.');
        }
    }

    private function processResumeSubscription($subscription)
    {
        if (!$this->canResume($subscription)) {
            $this->errors[] = $this->module->l('This subscription cannot be resumed');
            return;
        }
        
        if ($subscription->resume()) {
            $this->confirmations[] = $this->module->l('Your subscription has been resumed successfully');
        } else {
            $this->errors[] = $this->module->l('Failed to resume subscription. Please contact support.');
        }
    }

    private function processUpdatePaymentMethod($subscription)
    {
        $tokenId = (int)Tools::getValue('payment_token_id');
        
        if (!$tokenId) {
            $this->errors[] = $this->module->l('Please select a payment method');
            return;
        }
        
        $token = new TruevoCustomerToken($tokenId);
        
        if (!Validate::isLoadedObject($token) || $token->id_customer != $this->context->customer->id) {
            $this->errors[] = $this->module->l('Invalid payment method');
            return;
        }
        
        // Update subscription with new payment method via API
        if ($subscription->truevo_subscription_id && $token->truevo_token_id) {
            $apiClient = new TruevoApiClient();
            $result = $apiClient->updateSubscription($subscription->truevo_subscription_id, [
                'payment_method_id' => $token->truevo_token_id
            ]);
            
            if ($result['success']) {
                $this->confirmations[] = $this->module->l('Payment method updated successfully');
            } else {
                $this->errors[] = $this->module->l('Failed to update payment method: ') . $result['error'];
            }
        } else {
            $this->errors[] = $this->module->l('Unable to update payment method for this subscription');
        }
    }

    private function processSetDefaultToken()
    {
        $tokenId = (int)Tools::getValue('token_id');
        $token = new TruevoCustomerToken($tokenId);
        
        if (!Validate::isLoadedObject($token) || $token->id_customer != $this->context->customer->id) {
            $this->errors[] = $this->module->l('Invalid payment method');
            return;
        }
        
        if ($token->setAsDefault()) {
            $this->confirmations[] = $this->module->l('Default payment method updated');
        } else {
            $this->errors[] = $this->module->l('Failed to update default payment method');
        }
    }

    private function processDeleteToken()
    {
        $tokenId = (int)Tools::getValue('token_id');
        $token = new TruevoCustomerToken($tokenId);
        
        if (!Validate::isLoadedObject($token) || $token->id_customer != $this->context->customer->id) {
            $this->errors[] = $this->module->l('Invalid payment method');
            return;
        }
        
        // Check if token is used by any active subscriptions
        $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `id_customer` = ' . (int)$this->context->customer->id . '
                AND `status` IN (\'active\', \'paused\')';
        
        $activeSubscriptions = Db::getInstance()->getValue($sql);
        
        if ($activeSubscriptions > 0 && $token->is_default) {
            $this->errors[] = $this->module->l('Cannot delete default payment method while you have active subscriptions');
            return;
        }
        
        if ($token->deactivate()) {
            $this->confirmations[] = $this->module->l('Payment method removed successfully');
        } else {
            $this->errors[] = $this->module->l('Failed to remove payment method');
        }
    }

    private function canCancel($subscription)
    {
        return in_array($subscription->status, ['active', 'paused']) && 
               Configuration::get('TRUEVO_CUSTOMER_CANCEL');
    }

    private function canPause($subscription)
    {
        return $subscription->status === 'active' && 
               Configuration::get('TRUEVO_CUSTOMER_PAUSE');
    }

    private function canResume($subscription)
    {
        return $subscription->status === 'paused';
    }

    private function getRenewalOrders($subscriptionId)
    {
        $sql = 'SELECT so.*, o.reference, o.total_paid, o.date_add as order_date
                FROM `' . _DB_PREFIX_ . 'truevo_subscription_order` so
                LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON so.`id_order` = o.`id_order`
                WHERE so.`id_truevo_subscription` = ' . (int)$subscriptionId . '
                ORDER BY so.`cycle_number` DESC
                LIMIT 10';
        
        return Db::getInstance()->executeS($sql);
    }

    private function sendCancellationEmail($subscription)
    {
        $customer = new Customer($subscription->id_customer);
        $plan = new TruevoPlan($subscription->id_plan);
        
        $templateVars = [
            '{firstname}' => $customer->firstname,
            '{lastname}' => $customer->lastname,
            '{subscription_id}' => $subscription->id,
            '{plan_name}' => $plan->name,
            '{cancellation_date}' => date('Y-m-d'),
            '{end_date}' => $subscription->end_date ? date('Y-m-d', strtotime($subscription->end_date)) : date('Y-m-d')
        ];
        
        Mail::Send(
            (int)$this->context->language->id,
            'subscription_cancelled',
            $this->module->l('Subscription Cancelled'),
            $templateVars,
            $customer->email,
            $customer->firstname . ' ' . $customer->lastname,
            null,
            null,
            null,
            null,
            _PS_MODULE_DIR_ . $this->module->name . '/mails/',
            false,
            (int)$this->context->shop->id
        );
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        
        $breadcrumb['links'][] = [
            'title' => $this->module->l('My Account'),
            'url' => $this->context->link->getPageLink('my-account')
        ];
        
        $breadcrumb['links'][] = [
            'title' => $this->module->l('My Subscriptions'),
            'url' => $this->context->link->getModuleLink($this->module->name, 'manage')
        ];
        
        return $breadcrumb;
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        
        $this->registerStylesheet(
            'truevo-subscription-css',
            'modules/' . $this->module->name . '/views/css/front.css'
        );
        
        $this->registerJavascript(
            'truevo-subscription-js',
            'modules/' . $this->module->name . '/views/js/front.js'
        );
    }
}