<?php
/**
 * Return Controller
 * Handles return from Truevo HPP after payment
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoSubscriptionsReturnModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    
    public function initContent()
    {
        parent::initContent();
        
        $subscriptionId = (int)Tools::getValue('id_subscription');
        $paymentStatus = Tools::getValue('status');
        $paymentId = Tools::getValue('payment_id');
        $signature = Tools::getValue('signature');
        
        if (!$subscriptionId) {
            $this->errors[] = $this->module->l('Invalid subscription reference');
            $this->redirectWithNotifications('index.php?controller=history');
        }

        $subscription = new TruevoSubscription($subscriptionId);
        
        if (!Validate::isLoadedObject($subscription)) {
            $this->errors[] = $this->module->l('Subscription not found');
            $this->redirectWithNotifications('index.php?controller=history');
        }

        // Verify customer access
        if ($subscription->id_customer != $this->context->customer->id) {
            $this->errors[] = $this->module->l('Access denied');
            $this->redirectWithNotifications('index.php?controller=history');
        }

        try {
            switch ($paymentStatus) {
                case 'success':
                case 'completed':
                    $this->handleSuccessfulPayment($subscription, $paymentId);
                    break;
                    
                case 'failed':
                case 'declined':
                    $this->handleFailedPayment($subscription);
                    break;
                    
                case 'cancelled':
                    $this->handleCancelledPayment($subscription);
                    break;
                    
                default:
                    $this->handlePendingPayment($subscription);
                    break;
            }
            
        } catch (Exception $e) {
            $this->logError('Error processing payment return', [
                'subscription_id' => $subscriptionId,
                'payment_status' => $paymentStatus,
                'error' => $e->getMessage()
            ]);
            
            $this->errors[] = $this->module->l('An error occurred processing your payment');
            $this->redirectWithNotifications('index.php?controller=history');
        }
    }

    private function handleSuccessfulPayment($subscription, $paymentId)
    {
        $order = new Order($subscription->id_order);
        
        // Update subscription status
        $subscription->status = 'active';
        $subscription->truevo_subscription_id = $paymentId; // This should be the subscription ID from Truevo
        $subscription->last_payment_date = date('Y-m-d H:i:s');
        
        $plan = new TruevoPlan($subscription->id_plan);
        
        // Mark setup fee as paid if applicable
        if ($plan->setup_fee > 0) {
            $subscription->setup_fee_paid = 1;
            $subscription->last_payment_amount = $subscription->amount + $plan->setup_fee;
        } else {
            $subscription->last_payment_amount = $subscription->amount;
        }
        
        // If there's a trial period, the next billing date should be after trial
        if ($subscription->trial_end_date && strtotime($subscription->trial_end_date) > time()) {
            // Customer is in trial, next billing after trial ends
            $subscription->next_billing_date = $plan->calculateFirstBillingDate($subscription->trial_end_date);
        } else {
            // No trial or trial ended, calculate next billing from now
            $subscription->next_billing_date = $plan->calculateFirstBillingDate();
            $subscription->current_cycle = 1;
        }
        
        if ($subscription->update()) {
            // Update order status
            $order->setCurrentState(Configuration::get('PS_OS_PAYMENT'));
            
            // Send confirmation email
            $this->sendSubscriptionConfirmationEmail($subscription, $order);
            
            $this->confirmations[] = $this->module->l('Your subscription has been activated successfully!');
            
            // Redirect to order confirmation or subscription management
            $redirectUrl = $this->context->link->getPageLink('order-confirmation', true, null, [
                'id_cart' => $order->id_cart,
                'id_module' => $this->module->id,
                'id_order' => $order->id,
                'key' => $order->getCustomer()->secure_key
            ]);
            
        } else {
            throw new Exception('Failed to update subscription status');
        }
        
        Tools::redirect($redirectUrl);
    }

    private function handleFailedPayment($subscription)
    {
        $order = new Order($subscription->id_order);
        
        // Update subscription to failed status
        $subscription->status = 'failed';
        $subscription->retry_count++;
        
        if ($subscription->update()) {
            // Update order status
            $order->setCurrentState(Configuration::get('PS_OS_ERROR'));
            
            $this->errors[] = $this->module->l('Your payment failed. Please try again or contact support.');
            
        } else {
            throw new Exception('Failed to update subscription status');
        }
        
        $this->redirectWithNotifications('index.php?controller=history');
    }

    private function handleCancelledPayment($subscription)
    {
        $order = new Order($subscription->id_order);
        
        // Update order status to cancelled
        $order->setCurrentState(Configuration::get('PS_OS_CANCELED'));
        
        // Mark subscription as cancelled
        $subscription->status = 'cancelled';
        $subscription->cancelled_by = 'customer';
        $subscription->cancellation_reason = 'Payment cancelled by customer';
        $subscription->end_date = date('Y-m-d H:i:s');
        
        if ($subscription->update()) {
            $this->errors[] = $this->module->l('Payment was cancelled. Your subscription was not activated.');
        } else {
            throw new Exception('Failed to update subscription status');
        }
        
        $this->redirectWithNotifications('index.php?controller=order&step=3');
    }

    private function handlePendingPayment($subscription)
    {
        // Keep subscription in pending status
        $this->context->smarty->assign([
            'subscription' => $subscription,
            'message' => $this->module->l('Your payment is being processed. You will receive an email confirmation once completed.')
        ]);
        
        $this->setTemplate('module:truevosubscriptions/views/templates/front/payment_pending.tpl');
    }

    private function sendSubscriptionConfirmationEmail($subscription, $order)
    {
        $customer = new Customer($subscription->id_customer);
        $plan = new TruevoPlan($subscription->id_plan);
        
        $templateVars = [
            '{firstname}' => $customer->firstname,
            '{lastname}' => $customer->lastname,
            '{email}' => $customer->email,
            '{subscription_id}' => $subscription->id,
            '{plan_name}' => $plan->name,
            '{amount}' => Tools::displayPrice($subscription->amount),
            '{interval}' => $plan->getIntervalText(),
            '{next_billing_date}' => date('Y-m-d', strtotime($subscription->next_billing_date)),
            '{order_reference}' => $order->reference,
            '{manage_url}' => $this->context->link->getModuleLink($this->module->name, 'manage')
        ];
        
        Mail::Send(
            (int)$this->context->language->id,
            'subscription_confirmation',
            $this->module->l('Subscription Activated'),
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