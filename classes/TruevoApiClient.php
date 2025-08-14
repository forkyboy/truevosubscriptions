<?php
/**
 * Truevo API Client
 * Handles communication with Truevo payment gateway
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoApiClient
{
    private $apiKey;
    private $apiSecret;
    private $merchantId;
    private $environment;
    private $baseUrl;

    public function __construct()
    {
        $this->apiKey = Configuration::get('TRUEVO_API_KEY');
        $this->apiSecret = Configuration::get('TRUEVO_API_SECRET');
        $this->merchantId = Configuration::get('TRUEVO_MERCHANT_ID');
        $this->environment = Configuration::get('TRUEVO_ENVIRONMENT');
        
        $this->baseUrl = $this->environment === 'live' 
            ? 'https://api.truevo.co.za/v1/' 
            : 'https://sandbox-api.truevo.co.za/v1/';
    }

    public function createHppSession($data)
    {
        $endpoint = 'hpp/create';
        $payload = array_merge($data, [
            'merchant_id' => $this->merchantId,
            'timestamp' => time()
        ]);

        return $this->makeRequest('POST', $endpoint, $payload);
    }

    public function createSubscription($data)
    {
        $endpoint = 'subscriptions';
        return $this->makeRequest('POST', $endpoint, $data);
    }

    public function getSubscription($subscriptionId)
    {
        $endpoint = 'subscriptions/' . $subscriptionId;
        return $this->makeRequest('GET', $endpoint);
    }

    public function updateSubscription($subscriptionId, $data)
    {
        $endpoint = 'subscriptions/' . $subscriptionId;
        return $this->makeRequest('PUT', $endpoint, $data);
    }

    public function cancelSubscription($subscriptionId, $reason = null)
    {
        $endpoint = 'subscriptions/' . $subscriptionId . '/cancel';
        $data = [];
        if ($reason) {
            $data['reason'] = $reason;
        }
        return $this->makeRequest('POST', $endpoint, $data);
    }

    public function pauseSubscription($subscriptionId, $pauseUntil = null)
    {
        $endpoint = 'subscriptions/' . $subscriptionId . '/pause';
        $data = [];
        if ($pauseUntil) {
            $data['pause_until'] = $pauseUntil;
        }
        return $this->makeRequest('POST', $endpoint, $data);
    }

    public function resumeSubscription($subscriptionId)
    {
        $endpoint = 'subscriptions/' . $subscriptionId . '/resume';
        return $this->makeRequest('POST', $endpoint);
    }

    public function createCustomerToken($customerId, $paymentMethodId)
    {
        $endpoint = 'tokens';
        $data = [
            'customer_id' => $customerId,
            'payment_method_id' => $paymentMethodId
        ];
        return $this->makeRequest('POST', $endpoint, $data);
    }

    public function chargeToken($tokenId, $amount, $currency = 'ZAR', $metadata = [])
    {
        $endpoint = 'charges';
        $data = [
            'token_id' => $tokenId,
            'amount' => $amount,
            'currency' => $currency,
            'metadata' => $metadata
        ];
        return $this->makeRequest('POST', $endpoint, $data);
    }

    public function verifyWebhookSignature($payload, $signature, $timestamp = null)
    {
        $webhookSecret = Configuration::get('TRUEVO_WEBHOOK_SECRET');
        if (empty($webhookSecret)) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $payload, $webhookSecret);
        
        return hash_equals($expectedSignature, $signature);
    }

    private function makeRequest($method, $endpoint, $data = null)
    {
        $url = $this->baseUrl . $endpoint;
        
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: PrestaShop-TruevoSubscriptions/1.0.0'
        ];

        $curl = curl_init();
        
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'PrestaShop-TruevoSubscriptions/1.0.0'
        ]);

        if ($method === 'POST' || $method === 'PUT') {
            curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
            if ($data) {
                curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
            }
        } elseif ($method === 'GET' && $data) {
            curl_setopt($curl, CURLOPT_URL, $url . '?' . http_build_query($data));
        }

        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        
        curl_close($curl);

        if ($error) {
            $this->logError('CURL Error: ' . $error, ['endpoint' => $endpoint]);
            return ['success' => false, 'error' => 'Network error: ' . $error];
        }

        $decodedResponse = json_decode($response, true);
        
        if ($httpCode >= 200 && $httpCode < 300) {
            return ['success' => true, 'data' => $decodedResponse];
        } else {
            $errorMessage = isset($decodedResponse['message']) 
                ? $decodedResponse['message'] 
                : 'HTTP Error ' . $httpCode;
            
            $this->logError('API Error: ' . $errorMessage, [
                'endpoint' => $endpoint,
                'http_code' => $httpCode,
                'response' => $decodedResponse
            ]);
            
            return ['success' => false, 'error' => $errorMessage, 'http_code' => $httpCode];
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

    public static function isConfigured()
    {
        return !empty(Configuration::get('TRUEVO_API_KEY')) &&
               !empty(Configuration::get('TRUEVO_API_SECRET')) &&
               !empty(Configuration::get('TRUEVO_MERCHANT_ID'));
    }
}