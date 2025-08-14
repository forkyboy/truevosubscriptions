<?php
/**
 * Truevo Security Helper
 * Provides security utilities and validation functions
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoSecurityHelper
{
    /**
     * Generate CSRF token
     */
    public static function generateCSRFToken($action = 'default')
    {
        $key = 'truevo_csrf_' . $action;
        $token = bin2hex(random_bytes(32));
        
        if (isset($_SESSION)) {
            $_SESSION[$key] = $token;
        }
        
        return $token;
    }

    /**
     * Validate CSRF token
     */
    public static function validateCSRFToken($token, $action = 'default')
    {
        if (!$token) {
            return false;
        }
        
        $key = 'truevo_csrf_' . $action;
        
        if (!isset($_SESSION[$key])) {
            return false;
        }
        
        $valid = hash_equals($_SESSION[$key], $token);
        
        // Remove token after use
        unset($_SESSION[$key]);
        
        return $valid;
    }

    /**
     * Sanitize input data
     */
    public static function sanitizeInput($data, $type = 'string')
    {
        if (is_array($data)) {
            return array_map(function($item) use ($type) {
                return self::sanitizeInput($item, $type);
            }, $data);
        }
        
        switch ($type) {
            case 'int':
                return (int)$data;
                
            case 'float':
                return (float)$data;
                
            case 'email':
                return filter_var($data, FILTER_SANITIZE_EMAIL);
                
            case 'url':
                return filter_var($data, FILTER_SANITIZE_URL);
                
            case 'html':
                return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
                
            case 'sql':
                return pSQL($data);
                
            case 'string':
            default:
                return strip_tags(trim($data));
        }
    }

    /**
     * Validate subscription access
     */
    public static function validateSubscriptionAccess($subscriptionId, $customerId)
    {
        if (!$subscriptionId || !$customerId) {
            return false;
        }
        
        $subscription = new TruevoSubscription($subscriptionId);
        
        if (!Validate::isLoadedObject($subscription)) {
            return false;
        }
        
        return $subscription->id_customer == $customerId;
    }

    /**
     * Validate admin access
     */
    public static function validateAdminAccess($employee = null)
    {
        if (!$employee) {
            $employee = Context::getContext()->employee;
        }
        
        if (!$employee || !$employee->id) {
            return false;
        }
        
        // Check if employee has access to module
        return Module::getPermissionStatic(
            Module::getModuleIdByName('truevosubscriptions'),
            'configure',
            $employee
        );
    }

    /**
     * Rate limiting for API calls
     */
    public static function checkRateLimit($key, $maxRequests = 100, $timeWindow = 3600)
    {
        $cacheKey = 'truevo_rate_limit_' . md5($key);
        
        // Get current count from cache
        $current = Cache::retrieve($cacheKey);
        
        if ($current === false) {
            // First request in time window
            Cache::store($cacheKey, 1, $timeWindow);
            return true;
        }
        
        if ($current >= $maxRequests) {
            return false;
        }
        
        // Increment counter
        Cache::store($cacheKey, $current + 1, $timeWindow);
        return true;
    }

    /**
     * Log security events
     */
    public static function logSecurityEvent($event, $details = [], $level = 'warning')
    {
        $context = [
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'timestamp' => date('Y-m-d H:i:s'),
            'details' => $details
        ];
        
        if (Configuration::get('TRUEVO_LOG_WEBHOOKS')) {
            Db::getInstance()->insert('truevo_log', [
                'level' => pSQL($level),
                'message' => pSQL('Security Event: ' . $event),
                'context' => pSQL(json_encode($context)),
                'date_add' => date('Y-m-d H:i:s')
            ]);
        }
    }

    /**
     * Validate webhook signature
     */
    public static function validateWebhookSignature($payload, $signature, $secret = null)
    {
        if (!$secret) {
            $secret = Configuration::get('TRUEVO_WEBHOOK_SECRET');
        }
        
        if (!$secret || !$signature) {
            return false;
        }
        
        $expectedSignature = hash_hmac('sha256', $payload, $secret);
        
        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Validate IP address whitelist
     */
    public static function validateIPWhitelist($ip = null, $whitelist = null)
    {
        if (!$ip) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        }
        
        if (!$whitelist) {
            $whitelist = Configuration::get('TRUEVO_IP_WHITELIST');
        }
        
        if (!$whitelist) {
            return true; // No whitelist configured
        }
        
        $allowedIPs = array_map('trim', explode(',', $whitelist));
        
        foreach ($allowedIPs as $allowedIP) {
            if ($ip === $allowedIP) {
                return true;
            }
            
            // Check CIDR notation
            if (strpos($allowedIP, '/') !== false) {
                if (self::ipInRange($ip, $allowedIP)) {
                    return true;
                }
            }
        }
        
        return false;
    }

    /**
     * Check if IP is in CIDR range
     */
    private static function ipInRange($ip, $range)
    {
        list($subnet, $bits) = explode('/', $range);
        
        if ($bits === null) {
            $bits = 32;
        }
        
        $ip = ip2long($ip);
        $subnet = ip2long($subnet);
        $mask = -1 << (32 - $bits);
        $subnet &= $mask;
        
        return ($ip & $mask) == $subnet;
    }

    /**
     * Encrypt sensitive data
     */
    public static function encrypt($data, $key = null)
    {
        if (!$key) {
            $key = _COOKIE_KEY_;
        }
        
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($data, 'AES-256-CBC', $key, 0, $iv);
        
        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt sensitive data
     */
    public static function decrypt($data, $key = null)
    {
        if (!$key) {
            $key = _COOKIE_KEY_;
        }
        
        $data = base64_decode($data);
        $iv = substr($data, 0, 16);
        $encrypted = substr($data, 16);
        
        return openssl_decrypt($encrypted, 'AES-256-CBC', $key, 0, $iv);
    }

    /**
     * Validate amount format
     */
    public static function validateAmount($amount)
    {
        if (!is_numeric($amount)) {
            return false;
        }
        
        $amount = (float)$amount;
        
        if ($amount < 0) {
            return false;
        }
        
        // Check for reasonable maximum (adjust as needed)
        if ($amount > 999999.99) {
            return false;
        }
        
        return true;
    }

    /**
     * Validate currency code
     */
    public static function validateCurrency($currency)
    {
        $allowedCurrencies = ['ZAR', 'USD', 'EUR', 'GBP']; // Add more as needed
        return in_array(strtoupper($currency), $allowedCurrencies);
    }

    /**
     * Validate subscription interval
     */
    public static function validateInterval($unit, $count)
    {
        $allowedUnits = ['day', 'week', 'month', 'year'];
        
        if (!in_array($unit, $allowedUnits)) {
            return false;
        }
        
        $count = (int)$count;
        
        if ($count < 1 || $count > 365) {
            return false;
        }
        
        return true;
    }

    /**
     * Generate secure random string
     */
    public static function generateSecureToken($length = 32)
    {
        return bin2hex(random_bytes($length / 2));
    }

    /**
     * Validate date format
     */
    public static function validateDate($date, $format = 'Y-m-d H:i:s')
    {
        $d = DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) === $date;
    }

    /**
     * Clean and validate JSON data
     */
    public static function validateJSON($json)
    {
        if (!is_string($json)) {
            return false;
        }
        
        json_decode($json);
        return json_last_error() === JSON_ERROR_NONE;
    }

    /**
     * Prevent SQL injection in raw queries
     */
    public static function escapeSQLIdentifier($identifier)
    {
        // Remove any non-alphanumeric characters except underscore
        return preg_replace('/[^a-zA-Z0-9_]/', '', $identifier);
    }

    /**
     * Validate subscription status transition
     */
    public static function validateStatusTransition($fromStatus, $toStatus)
    {
        $allowedTransitions = [
            'pending' => ['active', 'failed', 'cancelled'],
            'active' => ['paused', 'cancelled', 'expired', 'failed'],
            'paused' => ['active', 'cancelled'],
            'failed' => ['active', 'cancelled'],
            'cancelled' => [], // Final state
            'expired' => []  // Final state
        ];
        
        if (!isset($allowedTransitions[$fromStatus])) {
            return false;
        }
        
        return in_array($toStatus, $allowedTransitions[$fromStatus]);
    }

    /**
     * Obfuscate sensitive data for logging
     */
    public static function obfuscate($data, $visibleChars = 4)
    {
        if (strlen($data) <= $visibleChars) {
            return str_repeat('*', strlen($data));
        }
        
        $visible = substr($data, -$visibleChars);
        $hidden = str_repeat('*', strlen($data) - $visibleChars);
        
        return $hidden . $visible;
    }
}