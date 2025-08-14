<?php
/**
 * Cron Controller
 * Handles scheduled tasks for subscription processing
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoSubscriptionsCronModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    
    public function display()
    {
        $this->ajax = true;
        
        // Basic security check - require cron token or IP whitelist
        if (!$this->validateCronAccess()) {
            http_response_code(403);
            die('Access denied');
        }
        
        $task = Tools::getValue('task', 'process_renewals');
        
        try {
            switch ($task) {
                case 'process_renewals':
                    $result = $this->processRenewals();
                    break;
                    
                case 'retry_failed_payments':
                    $result = $this->retryFailedPayments();
                    break;
                    
                case 'cleanup_logs':
                    $result = $this->cleanupLogs();
                    break;
                    
                case 'sync_subscriptions':
                    $result = $this->syncSubscriptions();
                    break;
                    
                case 'cleanup_tokens':
                    $result = $this->cleanupExpiredTokens();
                    break;
                    
                default:
                    $result = ['success' => false, 'message' => 'Invalid task'];
                    break;
            }
            
            http_response_code(200);
            echo json_encode($result);
            
        } catch (Exception $e) {
            $this->logError('Cron task error: ' . $e->getMessage(), [
                'task' => $task,
                'trace' => $e->getTraceAsString()
            ]);
            
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        
        exit;
    }

    private function validateCronAccess()
    {
        // Check for cron token
        $cronToken = Tools::getValue('token');
        $configToken = Configuration::get('TRUEVO_CRON_TOKEN');
        
        if ($configToken && $cronToken === $configToken) {
            return true;
        }
        
        // Check for local access
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
        $allowedIPs = ['127.0.0.1', '::1', 'localhost'];
        
        if (in_array($remoteAddr, $allowedIPs)) {
            return true;
        }
        
        return false;
    }

    private function processRenewals()
    {
        $subscriptions = TruevoSubscription::getSubscriptionsDueForBilling();
        $processed = 0;
        $failed = 0;
        
        foreach ($subscriptions as $subscriptionData) {
            try {
                $subscription = new TruevoSubscription($subscriptionData['id_truevo_subscription']);
                
                if ($this->processSubscriptionRenewal($subscription)) {
                    $processed++;
                } else {
                    $failed++;
                }
                
            } catch (Exception $e) {
                $failed++;
                $this->logError('Renewal processing error', [
                    'subscription_id' => $subscriptionData['id_truevo_subscription'],
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return [
            'success' => true,
            'message' => "Processed {$processed} renewals, {$failed} failed",
            'processed' => $processed,
            'failed' => $failed
        ];
    }

    private function processSubscriptionRenewal($subscription)
    {
        // Get customer's default payment token
        $token = TruevoCustomerToken::getDefaultByCustomerId($subscription->id_customer);
        
        if (!$token) {
            $this->logError('No payment token found for renewal', [
                'subscription_id' => $subscription->id,
                'customer_id' => $subscription->id_customer
            ]);
            return false;
        }
        
        // Charge the token
        $apiClient = new TruevoApiClient();
        $result = $apiClient->chargeToken(
            $token['truevo_token_id'],
            $subscription->amount * 100, // Convert to cents
            $subscription->currency,
            [
                'subscription_id' => $subscription->id,
                'cycle_number' => $subscription->current_cycle + 1,
                'type' => 'subscription_renewal'
            ]
        );
        
        if ($result['success']) {
            // Payment successful
            $paymentData = $result['data'];
            return $subscription->processPayment($subscription->amount, $paymentData['id']);
        } else {
            // Payment failed
            $subscription->processFailedPayment($result['error']);
            return false;
        }
    }

    private function retryFailedPayments()
    {
        $retryLimit = (int)Configuration::get('TRUEVO_RETRY_ATTEMPTS');
        $retryInterval = (int)Configuration::get('TRUEVO_RETRY_INTERVAL');
        
        // Get failed subscriptions that are eligible for retry
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `status` = \'failed\'
                AND `retry_count` < ' . (int)$retryLimit . '
                AND `date_upd` <= DATE_SUB(NOW(), INTERVAL ' . (int)$retryInterval . ' HOUR)
                ORDER BY `retry_count` ASC, `date_upd` ASC
                LIMIT 10';
        
        $subscriptions = Db::getInstance()->executeS($sql);
        $retried = 0;
        $successful = 0;
        
        foreach ($subscriptions as $subscriptionData) {
            try {
                $subscription = new TruevoSubscription($subscriptionData['id_truevo_subscription']);
                
                if ($this->processSubscriptionRenewal($subscription)) {
                    $successful++;
                } else {
                    // Increment retry count was handled in processFailedPayment
                }
                
                $retried++;
                
            } catch (Exception $e) {
                $this->logError('Retry processing error', [
                    'subscription_id' => $subscriptionData['id_truevo_subscription'],
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return [
            'success' => true,
            'message' => "Retried {$retried} payments, {$successful} successful",
            'retried' => $retried,
            'successful' => $successful
        ];
    }

    private function cleanupLogs()
    {
        $retentionDays = (int)Configuration::get('TRUEVO_LOG_RETENTION');
        
        if ($retentionDays <= 0) {
            return ['success' => true, 'message' => 'Log cleanup disabled'];
        }
        
        $dateLimit = date('Y-m-d H:i:s', strtotime('-' . $retentionDays . ' days'));
        
        // Cleanup general logs
        $sql1 = 'DELETE FROM `' . _DB_PREFIX_ . 'truevo_log`
                 WHERE `date_add` < \'' . pSQL($dateLimit) . '\'';
        
        $deleted1 = Db::getInstance()->execute($sql1);
        $count1 = Db::getInstance()->Affected_Rows();
        
        // Cleanup webhook logs
        $sql2 = 'DELETE FROM `' . _DB_PREFIX_ . 'truevo_webhook_log`
                 WHERE `date_add` < \'' . pSQL($dateLimit) . '\'';
        
        $deleted2 = Db::getInstance()->execute($sql2);
        $count2 = Db::getInstance()->Affected_Rows();
        
        return [
            'success' => true,
            'message' => "Cleaned up {$count1} log entries and {$count2} webhook logs",
            'log_entries' => $count1,
            'webhook_logs' => $count2
        ];
    }

    private function syncSubscriptions()
    {
        if (!TruevoApiClient::isConfigured()) {
            return ['success' => false, 'message' => 'API not configured'];
        }
        
        $apiClient = new TruevoApiClient();
        $subscriptions = TruevoSubscription::getActiveSubscriptions();
        $synced = 0;
        $errors = 0;
        
        foreach ($subscriptions as $subscriptionData) {
            if (!empty($subscriptionData['truevo_subscription_id'])) {
                $result = $apiClient->getSubscription($subscriptionData['truevo_subscription_id']);
                
                if ($result['success']) {
                    $subscription = new TruevoSubscription($subscriptionData['id_truevo_subscription']);
                    $truevoData = $result['data'];
                    
                    $updated = false;
                    
                    // Update status if different
                    $mappedStatus = $this->mapTruevoStatus($truevoData['status']);
                    if ($subscription->status !== $mappedStatus) {
                        $subscription->status = $mappedStatus;
                        $updated = true;
                    }
                    
                    // Update next billing date if provided
                    if (isset($truevoData['next_billing_date'])) {
                        $newBillingDate = date('Y-m-d H:i:s', strtotime($truevoData['next_billing_date']));
                        if ($subscription->next_billing_date !== $newBillingDate) {
                            $subscription->next_billing_date = $newBillingDate;
                            $updated = true;
                        }
                    }
                    
                    if ($updated && $subscription->update()) {
                        $synced++;
                    }
                } else {
                    $errors++;
                }
            }
        }
        
        return [
            'success' => true,
            'message' => "Synced {$synced} subscriptions, {$errors} errors",
            'synced' => $synced,
            'errors' => $errors
        ];
    }

    private function cleanupExpiredTokens()
    {
        $cleaned = TruevoCustomerToken::cleanupExpiredTokens();
        
        return [
            'success' => true,
            'message' => "Cleaned up expired tokens",
            'updated' => $cleaned
        ];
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