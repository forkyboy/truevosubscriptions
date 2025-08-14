<?php
/**
 * Truevo Plan Model
 * Manages subscription plan definitions
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoPlan extends ObjectModel
{
    public $name;
    public $description;
    public $amount;
    public $currency;
    public $interval_unit;
    public $interval_count;
    public $trial_period_days;
    public $setup_fee;
    public $status;
    public $max_cycles;
    public $date_add;
    public $date_upd;

    public static $definition = [
        'table' => 'truevo_plan',
        'primary' => 'id_plan',
        'multilang' => false,
        'fields' => [
            'name' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 255],
            'description' => ['type' => self::TYPE_HTML, 'validate' => 'isCleanHtml'],
            'amount' => ['type' => self::TYPE_FLOAT, 'validate' => 'isPrice', 'required' => true],
            'currency' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 3, 'required' => true],
            'interval_unit' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'values' => ['day', 'week', 'month', 'year']],
            'interval_count' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'trial_period_days' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'setup_fee' => ['type' => self::TYPE_FLOAT, 'validate' => 'isPrice'],
            'status' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'max_cycles' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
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

    public static function getPlans($activeOnly = false)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_plan`';
        
        if ($activeOnly) {
            $sql .= ' WHERE `status` = 1';
        }
        
        $sql .= ' ORDER BY `name` ASC';
        
        return Db::getInstance()->executeS($sql);
    }

    public static function getActivePlans()
    {
        return self::getPlans(true);
    }

    public function getIntervalText()
    {
        $count = (int)$this->interval_count;
        $unit = $this->interval_unit;
        
        if ($count === 1) {
            switch ($unit) {
                case 'day':
                    return 'daily';
                case 'week':
                    return 'weekly';
                case 'month':
                    return 'monthly';
                case 'year':
                    return 'yearly';
            }
        }
        
        return sprintf('every %d %s%s', $count, $unit, $count > 1 ? 's' : '');
    }

    public function getFormattedAmount($currency = null)
    {
        $currency = $currency ?: $this->currency;
        return Tools::displayPrice($this->amount, Currency::getIdByIsoCode($currency));
    }

    public function getFormattedSetupFee($currency = null)
    {
        if (!$this->setup_fee || $this->setup_fee <= 0) {
            return null;
        }
        
        $currency = $currency ?: $this->currency;
        return Tools::displayPrice($this->setup_fee, Currency::getIdByIsoCode($currency));
    }

    public function getTrialText()
    {
        if (!$this->trial_period_days || $this->trial_period_days <= 0) {
            return null;
        }
        
        if ($this->trial_period_days === 1) {
            return '1 day trial';
        }
        
        return $this->trial_period_days . ' days trial';
    }

    public function getCycleText()
    {
        if (!$this->max_cycles) {
            return 'Unlimited';
        }
        
        return $this->max_cycles . ' payment' . ($this->max_cycles > 1 ? 's' : '');
    }

    public function getFullDescription()
    {
        $parts = [];
        
        // Amount and interval
        $parts[] = $this->getFormattedAmount() . ' ' . $this->getIntervalText();
        
        // Setup fee
        if ($setupFee = $this->getFormattedSetupFee()) {
            $parts[] = 'Setup fee: ' . $setupFee;
        }
        
        // Trial
        if ($trial = $this->getTrialText()) {
            $parts[] = $trial;
        }
        
        // Cycles
        if ($this->max_cycles) {
            $parts[] = $this->getCycleText();
        }
        
        return implode(' • ', $parts);
    }

    public function calculateTrialEndDate($startDate = null)
    {
        if (!$this->trial_period_days || $this->trial_period_days <= 0) {
            return null;
        }
        
        $start = $startDate ? strtotime($startDate) : time();
        return date('Y-m-d H:i:s', strtotime('+' . $this->trial_period_days . ' days', $start));
    }

    public function calculateFirstBillingDate($startDate = null)
    {
        $start = $startDate ? strtotime($startDate) : time();
        
        // If there's a trial period, billing starts after trial
        if ($this->trial_period_days && $this->trial_period_days > 0) {
            $start = strtotime('+' . $this->trial_period_days . ' days', $start);
        }
        
        // Calculate based on interval
        $interval = '+' . $this->interval_count . ' ' . $this->interval_unit;
        if ($this->interval_unit !== 'day') {
            $interval .= 's'; // days, weeks, months, years
        }
        
        return date('Y-m-d H:i:s', strtotime($interval, $start));
    }

    public function getTotalAmount()
    {
        $total = $this->amount;
        
        if ($this->setup_fee && $this->setup_fee > 0) {
            $total += $this->setup_fee;
        }
        
        return $total;
    }

    public static function getByProductId($productId, $productAttributeId = 0)
    {
        $sql = 'SELECT p.* FROM `' . _DB_PREFIX_ . 'truevo_plan` p
                INNER JOIN `' . _DB_PREFIX_ . 'truevo_product_plan` pp ON p.`id_plan` = pp.`id_plan`
                WHERE pp.`id_product` = ' . (int)$productId . '
                AND pp.`id_product_attribute` = ' . (int)$productAttributeId . '
                AND p.`status` = 1
                ORDER BY p.`name` ASC';
        
        return Db::getInstance()->executeS($sql);
    }

    public function duplicate()
    {
        $newPlan = new self();
        $newPlan->name = $this->name . ' (Copy)';
        $newPlan->description = $this->description;
        $newPlan->amount = $this->amount;
        $newPlan->currency = $this->currency;
        $newPlan->interval_unit = $this->interval_unit;
        $newPlan->interval_count = $this->interval_count;
        $newPlan->trial_period_days = $this->trial_period_days;
        $newPlan->setup_fee = $this->setup_fee;
        $newPlan->status = 0; // Set as inactive by default
        $newPlan->max_cycles = $this->max_cycles;
        
        if ($newPlan->add()) {
            return $newPlan;
        }
        
        return false;
    }

    public function delete()
    {
        // Check if plan is used in any active subscriptions
        $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                WHERE `id_plan` = ' . (int)$this->id . ' 
                AND `status` IN (\'active\', \'pending\', \'paused\')';
        
        $activeSubscriptions = Db::getInstance()->getValue($sql);
        
        if ($activeSubscriptions > 0) {
            // Don't delete, just deactivate
            $this->status = 0;
            return $this->update();
        }
        
        return parent::delete();
    }

    public static function getIntervalUnits()
    {
        return [
            'day' => 'Day(s)',
            'week' => 'Week(s)',
            'month' => 'Month(s)',
            'year' => 'Year(s)'
        ];
    }

    public static function getCurrencies()
    {
        // Get available currencies from PrestaShop
        $currencies = Currency::getCurrencies();
        $options = [];
        
        foreach ($currencies as $currency) {
            $options[$currency['iso_code']] = $currency['name'] . ' (' . $currency['iso_code'] . ')';
        }
        
        return $options;
    }

    public function validate($die = null, $error_return = false)
    {
        // Custom validation
        if ($this->amount < 0) {
            return 'Amount must be greater than or equal to 0';
        }
        
        if ($this->interval_count <= 0) {
            return 'Interval count must be greater than 0';
        }
        
        if ($this->trial_period_days < 0) {
            return 'Trial period cannot be negative';
        }
        
        if ($this->setup_fee < 0) {
            return 'Setup fee cannot be negative';
        }
        
        if ($this->max_cycles !== null && $this->max_cycles <= 0) {
            return 'Max cycles must be greater than 0 or null for unlimited';
        }
        
        return parent::validate($die, $error_return);
    }
}