<?php
/**
 * Truevo Product Plan Model
 * Manages mapping between products and subscription plans
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoProductPlan extends ObjectModel
{
    public $id_product;
    public $id_product_attribute;
    public $id_plan;
    public $date_add;

    public static $definition = [
        'table' => 'truevo_product_plan',
        'primary' => 'id_product_plan',
        'fields' => [
            'id_product' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_product_attribute' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'id_plan' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate']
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
        }
        return parent::add($auto_date, $null_values);
    }

    public static function getByProductId($productId, $productAttributeId = null)
    {
        $sql = 'SELECT pp.*, p.name as plan_name, p.amount, p.currency, p.interval_unit, p.interval_count
                FROM `' . _DB_PREFIX_ . 'truevo_product_plan` pp
                LEFT JOIN `' . _DB_PREFIX_ . 'truevo_plan` p ON pp.`id_plan` = p.`id_plan`
                WHERE pp.`id_product` = ' . (int)$productId;
        
        if ($productAttributeId !== null) {
            $sql .= ' AND pp.`id_product_attribute` = ' . (int)$productAttributeId;
        }
        
        $sql .= ' ORDER BY p.`name` ASC';
        
        return Db::getInstance()->executeS($sql);
    }

    public static function getByPlanId($planId)
    {
        $sql = 'SELECT pp.*, p.name as product_name, p.reference
                FROM `' . _DB_PREFIX_ . 'truevo_product_plan` pp
                LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON pp.`id_product` = p.`id_product`
                WHERE pp.`id_plan` = ' . (int)$planId . '
                ORDER BY p.`name` ASC';
        
        return Db::getInstance()->executeS($sql);
    }

    public static function getPlansForProduct($productId, $productAttributeId = 0, $activeOnly = true)
    {
        $sql = 'SELECT p.* FROM `' . _DB_PREFIX_ . 'truevo_plan` p
                INNER JOIN `' . _DB_PREFIX_ . 'truevo_product_plan` pp ON p.`id_plan` = pp.`id_plan`
                WHERE pp.`id_product` = ' . (int)$productId . '
                AND pp.`id_product_attribute` = ' . (int)$productAttributeId;
        
        if ($activeOnly) {
            $sql .= ' AND p.`status` = 1';
        }
        
        $sql .= ' ORDER BY p.`name` ASC';
        
        return Db::getInstance()->executeS($sql);
    }

    public static function getProductsForPlan($planId)
    {
        $sql = 'SELECT DISTINCT pp.id_product, p.name, p.reference, p.price
                FROM `' . _DB_PREFIX_ . 'truevo_product_plan` pp
                INNER JOIN `' . _DB_PREFIX_ . 'product` p ON pp.`id_product` = p.`id_product`
                WHERE pp.`id_plan` = ' . (int)$planId . '
                ORDER BY p.`name` ASC';
        
        return Db::getInstance()->executeS($sql);
    }

    public static function hasSubscriptionPlan($productId, $productAttributeId = 0)
    {
        $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'truevo_product_plan` pp
                INNER JOIN `' . _DB_PREFIX_ . 'truevo_plan` p ON pp.`id_plan` = p.`id_plan`
                WHERE pp.`id_product` = ' . (int)$productId . '
                AND pp.`id_product_attribute` = ' . (int)$productAttributeId . '
                AND p.`status` = 1';
        
        return (bool)Db::getInstance()->getValue($sql);
    }

    public static function deleteByProductId($productId, $productAttributeId = null)
    {
        $sql = 'DELETE FROM `' . _DB_PREFIX_ . 'truevo_product_plan` 
                WHERE `id_product` = ' . (int)$productId;
        
        if ($productAttributeId !== null) {
            $sql .= ' AND `id_product_attribute` = ' . (int)$productAttributeId;
        }
        
        return Db::getInstance()->execute($sql);
    }

    public static function deleteByPlanId($planId)
    {
        $sql = 'DELETE FROM `' . _DB_PREFIX_ . 'truevo_product_plan` 
                WHERE `id_plan` = ' . (int)$planId;
        
        return Db::getInstance()->execute($sql);
    }

    public static function exists($productId, $productAttributeId, $planId)
    {
        $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'truevo_product_plan` 
                WHERE `id_product` = ' . (int)$productId . '
                AND `id_product_attribute` = ' . (int)$productAttributeId . '
                AND `id_plan` = ' . (int)$planId;
        
        return (bool)Db::getInstance()->getValue($sql);
    }

    public static function createMapping($productId, $productAttributeId, $planId)
    {
        // Check if mapping already exists
        if (self::exists($productId, $productAttributeId, $planId)) {
            return true;
        }
        
        $mapping = new self();
        $mapping->id_product = (int)$productId;
        $mapping->id_product_attribute = (int)$productAttributeId;
        $mapping->id_plan = (int)$planId;
        
        return $mapping->add();
    }

    public static function removeMapping($productId, $productAttributeId, $planId)
    {
        $sql = 'DELETE FROM `' . _DB_PREFIX_ . 'truevo_product_plan` 
                WHERE `id_product` = ' . (int)$productId . '
                AND `id_product_attribute` = ' . (int)$productAttributeId . '
                AND `id_plan` = ' . (int)$planId;
        
        return Db::getInstance()->execute($sql);
    }

    public static function getProductSubscriptionInfo($productId, $productAttributeId = 0)
    {
        $plans = self::getPlansForProduct($productId, $productAttributeId, true);
        
        if (empty($plans)) {
            return null;
        }
        
        // Return the first active plan for display purposes
        $plan = $plans[0];
        
        return [
            'has_subscription' => true,
            'plan_id' => $plan['id_plan'],
            'plan_name' => $plan['name'],
            'amount' => $plan['amount'],
            'currency' => $plan['currency'],
            'interval' => $plan['interval_count'] . ' ' . $plan['interval_unit'] . ($plan['interval_count'] > 1 ? 's' : ''),
            'trial_days' => $plan['trial_period_days'],
            'setup_fee' => $plan['setup_fee'],
            'all_plans' => $plans
        ];
    }

    public static function bulkUpdateProductMappings($productId, $mappings)
    {
        // Start transaction
        Db::getInstance()->execute('START TRANSACTION');
        
        try {
            // Delete all existing mappings for this product
            self::deleteByProductId($productId);
            
            // Add new mappings
            foreach ($mappings as $mapping) {
                if (!empty($mapping['id_plan'])) {
                    $productPlan = new self();
                    $productPlan->id_product = (int)$productId;
                    $productPlan->id_product_attribute = (int)($mapping['id_product_attribute'] ?? 0);
                    $productPlan->id_plan = (int)$mapping['id_plan'];
                    
                    if (!$productPlan->add()) {
                        throw new Exception('Failed to add product plan mapping');
                    }
                }
            }
            
            Db::getInstance()->execute('COMMIT');
            return true;
            
        } catch (Exception $e) {
            Db::getInstance()->execute('ROLLBACK');
            return false;
        }
    }

    public static function getAvailablePlansForProduct($productId, $excludeExisting = true)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_plan` 
                WHERE `status` = 1';
        
        if ($excludeExisting) {
            $sql .= ' AND `id_plan` NOT IN (
                        SELECT `id_plan` FROM `' . _DB_PREFIX_ . 'truevo_product_plan` 
                        WHERE `id_product` = ' . (int)$productId . '
                    )';
        }
        
        $sql .= ' ORDER BY `name` ASC';
        
        return Db::getInstance()->executeS($sql);
    }

    public static function getSubscriptionProducts($limit = null)
    {
        $sql = 'SELECT DISTINCT p.id_product, p.name, p.reference, p.price, 
                       COUNT(pp.id_plan) as plan_count
                FROM `' . _DB_PREFIX_ . 'product` p
                INNER JOIN `' . _DB_PREFIX_ . 'truevo_product_plan` pp ON p.`id_product` = pp.`id_product`
                INNER JOIN `' . _DB_PREFIX_ . 'truevo_plan` plan ON pp.`id_plan` = plan.`id_plan`
                WHERE plan.`status` = 1
                GROUP BY p.id_product, p.name, p.reference, p.price
                ORDER BY p.`name` ASC';
        
        if ($limit) {
            $sql .= ' LIMIT ' . (int)$limit;
        }
        
        return Db::getInstance()->executeS($sql);
    }

    public function getPlan()
    {
        return new TruevoPlan($this->id_plan);
    }

    public function getProduct()
    {
        return new Product($this->id_product);
    }

    public function getProductAttribute()
    {
        if ($this->id_product_attribute > 0) {
            return new ProductAttribute($this->id_product_attribute);
        }
        return null;
    }
}