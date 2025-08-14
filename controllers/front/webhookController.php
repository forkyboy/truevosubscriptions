<?php
/**
 * Webhook Controller
 * Handles webhooks from Truevo for subscription events
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoSubscriptionsWebhookModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    
    public function display()
    {
        $this->ajax = true;
        
        // Get raw POST data
        $payload = file_get_contents('php://input');
        $headers = getallheaders();
        
        // Log webhook for debugging if enabled
        if (Configuration::get('TRUEVO_LOG_WEBHOOKS')) {
            $this->logWebhook($payload, $headers);
        }
        
        try {
            // Verify webhook signature
            if (!$this->verifySignature($payload, $headers)) {
                http_response_code(401);
                die('Unauthorized');
            }
            
            // Parse webhook data
            $data = json_decode($payload, true);
            
            if (!$data) {
                http_response_code(400);
                die('Invalid JSON');
            }
            
            // Process webhook based on event type
            $result = $this->processWebhook($data);
            
            if ($result) {
                http_response_code(200);
                echo json_encode(['status' => 'success']);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Processing failed']);
            }
            
        } catch (Exception $e) {
            $this->logError('Webhook processing error: ' . $e->getMessage(), [
                'payload' => $payload,
                'headers' => $headers
            ]);
            
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        
        exit;
    }

    private function verifySignature($payload, $headers)
    {
        $signature = $headers['X-Truevo-Signature'] ?? $headers['x-truevo-signature'] ?? null;
        
        if (!$signature) {
            return false;
        }
        
        $apiClient = new TruevoApiClient();
        return $apiClient->verifyWebhookSignature($payload, $signature);
    }

    private function processWebhook($data)
    {
        $eventType = $data['event_type'] ?? null;
        $webhookId = $data['id'] ?? uniqid();
        
        // Log webhook processing
        $logId = $this->logWebhookProcessing($webhookId, $eventType, $data);
        
        try {
            switch ($eventType) {
                case 'subscription.created':
                    $result = $this->handleSubscriptionCreated($data);
                    break;
                    
                case 'subscription.updated':
                    $result = $this->handleSubscriptionUpdated($data);
                    break;
                    
                case 'subscription.cancelled':
                    $result = $this->handleSubscriptionCancelled($data);
                    break;
                    
                case 'subscription.payment_succeeded':
                    $result = $this->handlePaymentSucceeded($data);
                    break;
                    
                case 'subscription.payment_failed':
                    $result = $this->handlePaymentFailed($data);
                    break;
                    
                case 'subscription.trial_ended':
                    $result = $this->handleTrialEnded($data);
                    break;
                    
                case 'invoice.payment_succeeded':
                    $result = $this->handleInvoicePaymentSucceeded($data);
                    break;
                    
                case 'invoice.payment_failed':
                    $result = $this->handleInvoicePaymentFailed($data);
                    break;
                    
                default:
                    $this->logError('Unknown webhook event type: ' . $eventType, $data);
                    $result = true; // Return success for unknown events to avoid retries
                    break;
            }
            
            // Update webhook log with result
            $this->updateWebhookLog($logId, true, $result ? 'Success' : 'Failed');
            
            return $result;
            
        } catch (Exception $e) {
            $this->updateWebhookLog($logId, false, 'Error: ' . $e->getMessage());
            throw $e;
        }
    }

    private function handleSubscriptionCreated($data)
    {
        $subscriptionData = $data['data'];
        $truevoSubscriptionId = $subscriptionData['id'];
        
        // Find subscription by metadata or reference
        $subscription = $this->findSubscriptionFromWebhook($subscriptionData);
        
        if ($subscription) {
            $subscription->truevo_subscription_id = $truevoSubscriptionId;
            $subscription->truevo_customer_id = $subscriptionData['customer_id'] ?? null;
            $subscription->status = $this->mapTruevoStatus($subscriptionData['status']);
            
            return $subscription->update();
        }
        
        return false;
    }

    private function handleSubscriptionUpdated($data)
    {
        $subscriptionData = $data['data'];
        $subscription = TruevoSubscription::getByTruevoId($subscriptionData['id']);
        
        if ($subscription) {
            $subscriptionObj = new TruevoSubscription($subscription['id_truevo_subscription']);
            $subscriptionObj->status = $this->mapTruevoStatus($subscriptionData['status']);
            
            if (isset($subscriptionData['next_billing_date'])) {
                $subscriptionObj->next_billing_date = date('Y-m-d H:i:s', strtotime($subscriptionData['next_billing_date']));
            }
            
            return $subscriptionObj->update();
        }
        
        return false;
    }

    private function handleSubscriptionCancelled($data)
    {
        $subscriptionData = $data['data'];
        $subscription = TruevoSubscription::getByTruevoId($subscriptionData['id']);
        
        if ($subscription) {
            $subscriptionObj = new TruevoSubscription($subscription['id_truevo_subscription']);
            $subscriptionObj->status = 'cancelled';
            $subscriptionObj->cancelled_by = 'system';
            $subscriptionObj->cancellation_reason = $subscriptionData['cancellation_reason'] ?? 'Cancelled via webhook';
            $subscriptionObj->end_date = date('Y-m-d H:i:s');
            
            return $subscriptionObj->update();
        }
        
        return false;
    }

    private function handlePaymentSucceeded($data)
    {
        $paymentData = $data['data'];
        $subscription = TruevoSubscription::getByTruevoId($paymentData['subscription_id']);
        
        if ($subscription) {
            $subscriptionObj = new TruevoSubscription($subscription['id_truevo_subscription']);
            
            // Process successful renewal payment
            $amount = $paymentData['amount'] / 100; // Convert from cents
            $paymentId = $paymentData['id'];
            
            return $subscriptionObj->processPayment($amount, $paymentId);
        }
        
        return false;
    }

    private function handlePaymentFailed($data)
    {
        $paymentData = $data['data'];
        $subscription = TruevoSubscription::getByTruevoId($paymentData['subscription_id']);
        
        if ($subscription) {
            $subscriptionObj = new TruevoSubscription($subscription['id_truevo_subscription']);
            $reason = $paymentData['failure_reason'] ?? 'Payment failed';
            
            return $subscriptionObj->processFailedPayment($reason);
        }
        
        return false;
    }

    private function handleTrialEnded($data)
    {
        $subscriptionData = $data['data'];
        $subscription = TruevoSubscription::getByTruevoId($subscriptionData['id']);
        
        if ($subscription) {
            $subscriptionObj = new TruevoSubscription($subscription['id_truevo_subscription']);
            
            // Update next billing date to start regular billing
            $plan = new TruevoPlan($subscriptionObj->id_plan);
            $subscriptionObj->next_billing_date = $plan->calculateFirstBillingDate();
            
            return $subscriptionObj->update();
        }
        
        return false;
    }

    private function handleInvoicePaymentSucceeded($data)
    {
        $invoiceData = $data['data'];
        
        // If this is a subscription invoice
        if (isset($invoiceData['subscription_id'])) {
            return $this->handlePaymentSucceeded($data);
        }
        
        return true; // Non-subscription invoice, just acknowledge
    }

    private function handleInvoicePaymentFailed($data)
    {
        $invoiceData = $data['data'];
        
        // If this is a subscription invoice
        if (isset($invoiceData['subscription_id'])) {
            return $this->handlePaymentFailed($data);
        }
        
        return true; // Non-subscription invoice, just acknowledge
    }

    private function findSubscriptionFromWebhook($subscriptionData)
    {
        // Try to find by metadata first
        if (isset($subscriptionData['metadata']['subscription_id'])) {
            $subscription = new TruevoSubscription($subscriptionData['metadata']['subscription_id']);
            if (Validate::isLoadedObject($subscription)) {
                return $subscription;
            }
        }
        
        // Try to find by customer and amount
        if (isset($subscriptionData['customer_id']) && isset($subscriptionData['amount'])) {
            $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                    WHERE `truevo_customer_id` = \'' . pSQL($subscriptionData['customer_id']) . '\'
                    AND `amount` = ' . (float)($subscriptionData['amount'] / 100) . '
                    AND `status` = \'pending\'
                    ORDER BY `date_add` DESC
                    LIMIT 1';
            
            $result = Db::getInstance()->getRow($sql);
            if ($result) {
                return new TruevoSubscription($result['id_truevo_subscription']);
            }
        }
        
        return null;
    }

    private function mapTruevoStatus($truevoStatus)
    {
        $statusMap = [
            'active' => 'active',
            'cancelled' => 'cancelled',
            'paused' => 'paused',
            'past_due' => 'failed',
            'unpaid' => 'failed',
            'incomplete' => 'pending',
            'incomplete_expired' => 'failed',
            'trialing' => 'active'
        ];
        
        return $statusMap[$truevoStatus] ?? 'pending';
    }

    private function logWebhook($payload, $headers)
    {
        $data = json_decode($payload, true);
        $eventType = $data['event_type'] ?? 'unknown';
        $webhookId = $data['id'] ?? null;
        $signature = $headers['X-Truevo-Signature'] ?? $headers['x-truevo-signature'] ?? null;
        
        Db::getInstance()->insert('truevo_webhook_log', [
            'webhook_id' => pSQL($webhookId),
            'event_type' => pSQL($eventType),
            'payload' => pSQL($payload),
            'headers' => pSQL(json_encode($headers)),
            'signature' => pSQL($signature),
            'verified' => 0,
            'processed' => 0,
            'ip_address' => pSQL($_SERVER['REMOTE_ADDR'] ?? ''),
            'date_add' => date('Y-m-d H:i:s')
        ]);
    }

    private function logWebhookProcessing($webhookId, $eventType, $data)
    {
        $sql = 'UPDATE `' . _DB_PREFIX_ . 'truevo_webhook_log` 
                SET `verified` = 1, `processed` = 0
                WHERE `webhook_id` = \'' . pSQL($webhookId) . '\'';
        
        Db::getInstance()->execute($sql);
        
        return Db::getInstance()->Insert_ID();
    }

    private function updateWebhookLog($logId, $processed, $result)
    {
        if ($logId) {
            Db::getInstance()->update('truevo_webhook_log', [
                'processed' => $processed ? 1 : 0,
                'processing_result' => pSQL($result)
            ], 'id_webhook_log = ' . (int)$logId);
        }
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