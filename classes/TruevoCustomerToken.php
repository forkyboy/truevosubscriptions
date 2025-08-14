<?php
/**
 * Truevo Customer Token Model
 * Manages customer payment tokens for recurring payments
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoCustomerToken extends ObjectModel
{
    public $id_customer;
    public $truevo_token_id;
    public $token_type;
    public $masked_card;
    public $card_brand;
    public $card_last_four;
    public $expires_at;
    public $is_default;
    public $status;
    public $date_add;
    public $date_upd;

    public static $definition = [
        'table' => 'truevo_customer_token',
        'primary' => 'id_customer_token',
        'fields' => [
            'id_customer' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'truevo_token_id' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 100, 'required' => true],
            'token_type' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 50, 'required' => true],
            'masked_card' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 50],
            'card_brand' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 20],
            'card_last_four' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 4],
            'expires_at' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'is_default' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'status' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'values' => ['active', 'expired', 'invalid']],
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
        
        // If this is set as default, unset all other default tokens for this customer
        if ($this->is_default) {
            $this->unsetOtherDefaults();
        }
        
        return parent::add($auto_date, $null_values);
    }

    public function update($null_values = false)
    {
        $this->date_upd = date('Y-m-d H:i:s');
        
        // If this is set as default, unset all other default tokens for this customer
        if ($this->is_default) {
            $this->unsetOtherDefaults();
        }
        
        return parent::update($null_values);
    }

    private function unsetOtherDefaults()
    {
        Db::getInstance()->update(
            'truevo_customer_token',
            ['is_default' => 0],
            'id_customer = ' . (int)$this->id_customer . ' AND id_customer_token != ' . (int)$this->id
        );
    }

    public static function getByCustomerId($customerId, $activeOnly = true)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_customer_token` 
                WHERE `id_customer` = ' . (int)$customerId;
        
        if ($activeOnly) {
            $sql .= ' AND `status` = \'active\'';
        }
        
        $sql .= ' ORDER BY `is_default` DESC, `date_add` DESC';
        
        return Db::getInstance()->executeS($sql);
    }

    public static function getByTruevoId($truevoTokenId)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_customer_token` 
                WHERE `truevo_token_id` = \'' . pSQL($truevoTokenId) . '\'';
        return Db::getInstance()->getRow($sql);
    }

    public static function getDefaultByCustomerId($customerId)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_customer_token` 
                WHERE `id_customer` = ' . (int)$customerId . '
                AND `is_default` = 1 
                AND `status` = \'active\'
                LIMIT 1';
        return Db::getInstance()->getRow($sql);
    }

    public static function getActiveByCustomerId($customerId)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_customer_token` 
                WHERE `id_customer` = ' . (int)$customerId . '
                AND `status` = \'active\'
                ORDER BY `is_default` DESC, `date_add` DESC
                LIMIT 1';
        return Db::getInstance()->getRow($sql);
    }

    public function setAsDefault()
    {
        $this->is_default = true;
        return $this->update();
    }

    public function deactivate()
    {
        $this->status = 'invalid';
        $this->is_default = false;
        return $this->update();
    }

    public function isExpired()
    {
        if (!$this->expires_at) {
            return false;
        }
        
        return strtotime($this->expires_at) < time();
    }

    public static function cleanupExpiredTokens()
    {
        $sql = 'UPDATE `' . _DB_PREFIX_ . 'truevo_customer_token` 
                SET `status` = \'expired\', `is_default` = 0
                WHERE `expires_at` IS NOT NULL 
                AND `expires_at` < NOW() 
                AND `status` = \'active\'';
        
        return Db::getInstance()->execute($sql);
    }

    public static function createFromPayment($customerId, $paymentData)
    {
        $token = new self();
        $token->id_customer = (int)$customerId;
        $token->truevo_token_id = pSQL($paymentData['token_id']);
        $token->token_type = pSQL($paymentData['type'] ?? 'card');
        $token->status = 'active';
        
        // Extract card information if available
        if (isset($paymentData['card'])) {
            $card = $paymentData['card'];
            $token->masked_card = pSQL($card['masked_number'] ?? '');
            $token->card_brand = pSQL($card['brand'] ?? '');
            $token->card_last_four = pSQL(substr($card['last_four'] ?? '', -4));
            
            if (isset($card['exp_month']) && isset($card['exp_year'])) {
                $token->expires_at = date('Y-m-d H:i:s', mktime(23, 59, 59, $card['exp_month'], 1, $card['exp_year']));
            }
        }
        
        // Set as default if customer has no other tokens
        $existingTokens = self::getByCustomerId($customerId, true);
        $token->is_default = empty($existingTokens) ? true : false;
        
        if ($token->add()) {
            return $token;
        }
        
        return false;
    }

    public function getMaskedDisplay()
    {
        if ($this->masked_card) {
            return $this->masked_card;
        }
        
        $display = '';
        if ($this->card_brand) {
            $display .= ucfirst($this->card_brand) . ' ';
        }
        
        if ($this->card_last_four) {
            $display .= '****' . $this->card_last_four;
        }
        
        return $display ?: $this->token_type;
    }

    public function getExpiryDisplay()
    {
        if (!$this->expires_at) {
            return '';
        }
        
        return date('m/Y', strtotime($this->expires_at));
    }

    public static function getCustomerTokensForDisplay($customerId)
    {
        $tokens = self::getByCustomerId($customerId, true);
        $formatted = [];
        
        foreach ($tokens as $tokenData) {
            $token = new self($tokenData['id_customer_token']);
            $formatted[] = [
                'id' => $token->id,
                'truevo_id' => $token->truevo_token_id,
                'display' => $token->getMaskedDisplay(),
                'expiry' => $token->getExpiryDisplay(),
                'is_default' => $token->is_default,
                'is_expired' => $token->isExpired()
            ];
        }
        
        return $formatted;
    }
}