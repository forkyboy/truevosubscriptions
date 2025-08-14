<?php
/**
 * Truevo Subscription Model
 * Manages subscription lifecycle and data
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoSubscription extends ObjectModel
{
    public $id_customer;
    public $id_order;
    public $id_plan;
    public $truevo_subscription_id;
    public $truevo_customer_id;
    public $status;
    public $amount;
    public $currency;
    public $start_date;
    public $next_billing_date;
    public $end_date;
    public $trial_end_date;
    public $current_cycle;
    public $max_cycles;
    public $retry_count;
    public $last_payment_date;
    public $last_payment_amount;
    public $setup_fee_paid;
    public $cancellation_reason;
    public $cancelled_by;
    public $paused_until;
    public $metadata;
    public $date_add;
    public $date_upd;

    public static $definition = [
        'table' => 'truevo_subscription',
        'primary' => 'id_truevo_subscription',
        'fields' => [
            'id_customer' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_order' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_plan' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'truevo_subscription_id' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 100],
            'truevo_customer_id' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 100],
            'status' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'values' => ['pending', 'active', 'paused', 'cancelled', 'expired', 'failed']],
            'amount' => ['type' => self::TYPE_FLOAT, 'validate' => 'isPrice', 'required' => true],
            'currency' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 3, 'required' => true],
            'start_date' => ['type' => self::TYPE_DATE, 'validate' => 'isDate', 'required' => true],
            'next_billing_date' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'end_date' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'trial_end_date' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'current_cycle' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'max_cycles' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'retry_count' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'last_payment_date' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'last_payment_amount' => ['type' => self::TYPE_FLOAT, 'validate' => 'isPrice'],
            'setup_fee_paid' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'cancellation_reason' => ['type' => self::TYPE_STRING, 'validate' => 'isCleanHtml'],
            'cancelled_by' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'values' => ['customer', 'admin', 'system']],
            'paused_until' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'metadata' => ['type' => self::TYPE_STRING, 'validate' => 'isJson'],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate']
        ]
    ];

    public function __construct($id = null, $id_lang = null, $id_shop = null)
    {
        parent::__construct($id, $id_lang, $id_shop);
    }

    public function add($auto_date = true, $null_values = false)
    {
        if ($auto_date) {
            $this->date_add = date('Y-m-d H:i:s');
            $this->date_upd = date('Y-m-d H:i:s');
        }
        return parent::add($auto_date, $null_values);
    }

    public function update($null_values = false)
    {
        $this->date_upd = date('Y-m-d H:i:s');
        return parent::update($null_values);
    }

    public static function getByOrderId($orderId)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `id_order` = ' . (int)$orderId;
        return Db::getInstance()->getRow($sql);
    }

    public static function getByCustomerId($customerId, $status = null)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `id_customer` = ' . (int)$customerId;
        
        if ($status) {
            $sql .= ' AND `status` = \'' . pSQL($status) . '\'';
        }
        
        $sql .= ' ORDER BY `date_add` DESC';
        
        return Db::getInstance()->executeS($sql);
    }

    public static function getByTruevoId($truevoSubscriptionId)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `truevo_subscription_id` = \'' . pSQL($truevoSubscriptionId) . '\'';
        return Db::getInstance()->getRow($sql);
    }

    public static function getActiveSubscriptions()
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `status` = \'active\' 
                AND (`next_billing_date` IS NULL OR `next_billing_date` <= NOW())
                ORDER BY `next_billing_date` ASC';
        return Db::getInstance()->executeS($sql);
    }

    public static function getSubscriptionsDueForBilling($limit = 50)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `status` = \'active\' 
                AND `next_billing_date` <= NOW()
                AND (`max_cycles` IS NULL OR `current_cycle` < `max_cycles`)
                ORDER BY `next_billing_date` ASC
                LIMIT ' . (int)$limit;
        return Db::getInstance()->executeS($sql);
    }

    public static function getFailedSubscriptions($retryLimit = null)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `status` = \'failed\'';
        
        if ($retryLimit) {
            $sql .= ' AND `retry_count` < ' . (int)$retryLimit;
        }
        
        $sql .= ' ORDER BY `retry_count` ASC, `date_upd` ASC';
        
        return Db::getInstance()->executeS($sql);
    }

    public function cancel($reason = null, $cancelledBy = 'customer')
    {
        $this->status = 'cancelled';
        $this->cancellation_reason = $reason;
        $this->cancelled_by = $cancelledBy;
        $this->end_date = date('Y-m-d H:i:s');
        
        if ($this->update()) {
            // Cancel at Truevo if we have an ID
            if ($this->truevo_subscription_id) {
                $apiClient = new TruevoApiClient();
                $result = $apiClient->cancelSubscription($this->truevo_subscription_id, $reason);
                
                if (!$result['success']) {
                    $this->logError('Failed to cancel subscription at Truevo', [
                        'subscription_id' => $this->id,
                        'truevo_id' => $this->truevo_subscription_id,
                        'error' => $result['error']
                    ]);
                }
            }
            
            return true;
        }
        
        return false;
    }

    public function pause($pauseUntil = null)
    {
        $this->status = 'paused';
        $this->paused_until = $pauseUntil ?: date('Y-m-d H:i:s', strtotime('+1 month'));
        
        if ($this->update()) {
            // Pause at Truevo if we have an ID
            if ($this->truevo_subscription_id) {
                $apiClient = new TruevoApiClient();
                $result = $apiClient->pauseSubscription($this->truevo_subscription_id, $this->paused_until);
                
                if (!$result['success']) {
                    $this->logError('Failed to pause subscription at Truevo', [
                        'subscription_id' => $this->id,
                        'truevo_id' => $this->truevo_subscription_id,
                        'error' => $result['error']
                    ]);
                }
            }
            
            return true;
        }
        
        return false;
    }

    public function resume()
    {
        $this->status = 'active';
        $this->paused_until = null;
        
        if ($this->update()) {
            // Resume at Truevo if we have an ID
            if ($this->truevo_subscription_id) {
                $apiClient = new TruevoApiClient();
                $result = $apiClient->resumeSubscription($this->truevo_subscription_id);
                
                if (!$result['success']) {
                    $this->logError('Failed to resume subscription at Truevo', [
                        'subscription_id' => $this->id,
                        'truevo_id' => $this->truevo_subscription_id,
                        'error' => $result['error']
                    ]);
                }
            }
            
            return true;
        }
        
        return false;
    }

    public function processPayment($amount, $paymentId = null)
    {
        $this->current_cycle++;
        $this->last_payment_date = date('Y-m-d H:i:s');
        $this->last_payment_amount = $amount;
        $this->retry_count = 0;
        
        // Calculate next billing date
        $plan = new TruevoPlan($this->id_plan);
        $this->next_billing_date = $this->calculateNextBillingDate($plan);
        
        // Check if subscription should end
        if ($this->max_cycles && $this->current_cycle >= $this->max_cycles) {
            $this->status = 'expired';
            $this->end_date = date('Y-m-d H:i:s');
        }
        
        if ($this->update()) {
            // Create renewal order if configured
            if (Configuration::get('TRUEVO_CREATE_RENEWAL_ORDER')) {
                $this->createRenewalOrder($amount, $paymentId);
            }
            
            return true;
        }
        
        return false;
    }

    public function processFailedPayment($reason = null)
    {
        $this->retry_count++;
        $maxRetries = (int)Configuration::get('TRUEVO_RETRY_ATTEMPTS');
        
        if ($this->retry_count >= $maxRetries) {
            $this->status = 'failed';
        }
        
        $this->logError('Payment failed for subscription', [
            'subscription_id' => $this->id,
            'retry_count' => $this->retry_count,
            'reason' => $reason
        ]);
        
        return $this->update();
    }

    private function calculateNextBillingDate($plan)
    {
        $interval = '+' . $plan->interval_count . ' ' . $plan->interval_unit;
        if ($plan->interval_unit === 'day') {
            $interval .= 's';
        } elseif ($plan->interval_unit === 'week') {
            $interval .= 's';
        } elseif ($plan->interval_unit === 'month') {
            $interval .= 's';
        } elseif ($plan->interval_unit === 'year') {
            $interval .= 's';
        }
        
        return date('Y-m-d H:i:s', strtotime($interval, strtotime($this->last_payment_date ?: $this->start_date)));
    }

    private function createRenewalOrder($amount, $paymentId = null)
    {
        $originalOrder = new Order($this->id_order);
        if (!Validate::isLoadedObject($originalOrder)) {
            return false;
        }

        // Create new cart based on original
        $cart = new Cart();
        $cart->id_customer = $this->id_customer;
        $cart->id_currency = $originalOrder->id_currency;
        $cart->id_lang = $originalOrder->id_lang;
        $cart->id_shop = $originalOrder->id_shop;
        $cart->id_shop_group = $originalOrder->id_shop_group;
        $cart->id_carrier = $originalOrder->id_carrier;
        $cart->id_address_delivery = $originalOrder->id_address_delivery;
        $cart->id_address_invoice = $originalOrder->id_address_invoice;

        if ($cart->add()) {
            // Add products from original order
            $products = $originalOrder->getProducts();
            foreach ($products as $product) {
                $cart->updateQty(
                    $product['product_quantity'],
                    $product['product_id'],
                    $product['product_attribute_id'],
                    false,
                    'up'
                );
            }

            // Create order
            $customer = new Customer($this->id_customer);
            $order = new Order();
            $order->id_customer = $this->id_customer;
            $order->id_cart = $cart->id;
            $order->id_currency = $originalOrder->id_currency;
            $order->id_lang = $originalOrder->id_lang;
            $order->id_shop = $originalOrder->id_shop;
            $order->reference = Order::generateReference();
            $order->payment = 'Truevo Subscription Renewal';
            $order->module = 'truevosubscriptions';
            $order->total_paid = $amount;
            $order->total_paid_real = $amount;
            $order->total_products = $amount;
            $order->total_products_wt = $amount;
            $order->conversion_rate = 1;

            if ($order->add()) {
                // Record subscription order
                Db::getInstance()->insert('truevo_subscription_order', [
                    'id_truevo_subscription' => (int)$this->id,
                    'id_order' => (int)$order->id,
                    'cycle_number' => (int)$this->current_cycle,
                    'amount' => (float)$amount,
                    'status' => 'paid',
                    'truevo_payment_id' => pSQL($paymentId),
                    'payment_date' => date('Y-m-d H:i:s'),
                    'date_add' => date('Y-m-d H:i:s')
                ]);

                return $order->id;
            }
        }

        return false;
    }

    private function logError($message, $context = [])
    {
        if (Configuration::get('TRUEVO_LOG_WEBHOOKS')) {
            Db::getInstance()->insert('truevo_log', [
                'level' => 'error',
                'message' => pSQL($message),
                'context' => pSQL(json_encode($context)),
                'id_subscription' => (int)$this->id,
                'id_customer' => (int)$this->id_customer,
                'date_add' => date('Y-m-d H:i:s')
            ]);
        }
    }
}