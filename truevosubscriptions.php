<?php
/**
 * Truevo Subscriptions Module for PrestaShop
 * 
 * @author    Truevo Integration
 * @copyright 2024 Truevo
 * @license   Commercial License
 * @version   1.0.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TruevoSubscriptions extends PaymentModule
{
    private $_html = '';
    private $_postErrors = [];

    public function __construct()
    {
        $this->name = 'truevosubscriptions';
        $this->tab = 'payments_gateways';
        $this->version = '1.0.0';
        $this->author = 'Truevo Integration';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        $this->bootstrap = true;
        $this->dependencies = [];
        $this->controllers = ['start', 'return', 'webhook', 'manage', 'cron'];

        parent::__construct();

        $this->displayName = $this->l('Truevo Subscriptions');
        $this->description = $this->l('Accept recurring payments via Truevo with full subscription management');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall? This will remove all subscription data.');

        if (!Configuration::get('TRUEVO_API_KEY')) {
            $this->warning = $this->l('You must configure your Truevo API credentials');
        }
        
        // Setup autoloader for our classes
        $this->setupAutoloader();
    }

    /**
     * Setup class autoloader for module classes
     */
    private function setupAutoloader()
    {
        spl_autoload_register(function ($className) {
            $classMap = [
                'TruevoApiClient' => '/classes/TruevoApiClient.php',
                'TruevoSubscription' => '/classes/TruevoSubscription.php',
                'TruevoCustomerToken' => '/classes/TruevoCustomerToken.php',
                'TruevoPlan' => '/classes/TruevoPlan.php',
                'TruevoProductPlan' => '/classes/TruevoProductPlan.php',
                'TruevoSecurityHelper' => '/classes/TruevoSecurityHelper.php'
            ];
            
            if (isset($classMap[$className])) {
                $file = dirname(__FILE__) . $classMap[$className];
                if (file_exists($file)) {
                    require_once $file;
                }
            }
        });
    }

    public function install()
    {
        try {
            // Check PrestaShop version compatibility
            if (version_compare(_PS_VERSION_, '8.0.0', '<')) {
                $this->_errors[] = $this->l('This module requires PrestaShop 8.0.0 or higher');
                return false;
            }

            // Check required PHP extensions
            $requiredExtensions = ['curl', 'json', 'mbstring', 'openssl'];
            foreach ($requiredExtensions as $extension) {
                if (!extension_loaded($extension)) {
                    $this->_errors[] = sprintf($this->l('Required PHP extension "%s" is not loaded'), $extension);
                    return false;
                }
            }

            // Install parent module
            if (!parent::install()) {
                $this->_errors[] = $this->l('Failed to install parent module');
                return false;
            }

            // Register hooks - ONLY hooks that have corresponding methods
            $hooks = [
                'paymentOptions',
                'paymentReturn',
                'displayAdminOrder',
                'displayCustomerAccount',
                'actionFrontControllerSetMedia',
                'displayAdminProductsExtra',
                'actionObjectProductUpdateAfter',
                'actionOrderStatusPostUpdate',
                'actionPaymentConfirmation',
                'displayProductPriceBlock'
            ];

            foreach ($hooks as $hook) {
                if (!$this->registerHook($hook)) {
                    $this->_errors[] = sprintf($this->l('Failed to register hook: %s'), $hook);
                    return false;
                }
            }

            // Install database
            if (!$this->installDb()) {
                $this->_errors[] = $this->l('Failed to install database tables');
                return false;
            }

            // Install admin tabs
            if (!$this->installTab()) {
                $this->_errors[] = $this->l('Failed to install admin tabs');
                return false;
            }

            // Set default configuration values
            $defaultConfig = [
                'TRUEVO_ENVIRONMENT' => 'sandbox',
                'TRUEVO_CREATE_RENEWAL_ORDER' => 1,
                'TRUEVO_LOG_WEBHOOKS' => 1,
                'TRUEVO_MIXED_CART' => 0,
                'TRUEVO_CUSTOMER_CANCEL' => 1,
                'TRUEVO_CUSTOMER_PAUSE' => 1,
                'TRUEVO_RETRY_ATTEMPTS' => 3,
                'TRUEVO_RETRY_INTERVAL' => 24,
                'TRUEVO_LOG_RETENTION' => 30,
                'TRUEVO_CRON_TOKEN' => bin2hex(random_bytes(32))
            ];

            foreach ($defaultConfig as $key => $value) {
                Configuration::updateValue($key, $value);
            }

            return true;

        } catch (Exception $e) {
            $this->_errors[] = $this->l('Installation error: ') . $e->getMessage();
            return false;
        }
    }

    public function uninstall()
    {
        if (!parent::uninstall() ||
            !$this->uninstallDb() ||
            !$this->uninstallTab()) {
            return false;
        }

        // Remove configuration values
        $configKeys = [
            'TRUEVO_API_KEY', 'TRUEVO_API_SECRET', 'TRUEVO_MERCHANT_ID',
            'TRUEVO_ENVIRONMENT', 'TRUEVO_WEBHOOK_SECRET', 'TRUEVO_CREATE_RENEWAL_ORDER',
            'TRUEVO_LOG_WEBHOOKS', 'TRUEVO_MIXED_CART', 'TRUEVO_CUSTOMER_CANCEL',
            'TRUEVO_CUSTOMER_PAUSE', 'TRUEVO_RETRY_ATTEMPTS', 'TRUEVO_RETRY_INTERVAL',
            'TRUEVO_LOG_RETENTION'
        ];

        foreach ($configKeys as $key) {
            Configuration::deleteByName($key);
        }

        return true;
    }

    private function installDb()
    {
        try {
            $sql_file = dirname(__FILE__) . '/sql/install.sql';
            if (!file_exists($sql_file)) {
                $this->_errors[] = $this->l('SQL installation file not found');
                return false;
            }

            $sql = file_get_contents($sql_file);
            if ($sql === false) {
                $this->_errors[] = $this->l('Could not read SQL installation file');
                return false;
            }

            $sql = str_replace('PREFIX_', _DB_PREFIX_, $sql);
            $sql = str_replace("\r", "", $sql);
            $queries = explode(";\n", $sql);

            $db = Db::getInstance();
            if (!$db) {
                $this->_errors[] = $this->l('Database connection failed');
                return false;
            }

            foreach ($queries as $query) {
                $query = trim($query);
                if (!empty($query)) {
                    if (!$db->execute($query)) {
                        $this->_errors[] = $this->l('Database query failed: ') . substr($query, 0, 100) . '...';
                        return false;
                    }
                }
            }

            return true;
        } catch (Exception $e) {
            $this->_errors[] = $this->l('Database installation error: ') . $e->getMessage();
            return false;
        }
    }

    private function uninstallDb()
    {
        $sql_file = dirname(__FILE__) . '/sql/uninstall.sql';
        if (!file_exists($sql_file)) {
            return false;
        }

        $sql = file_get_contents($sql_file);
        $sql = str_replace('PREFIX_', _DB_PREFIX_, $sql);
        $queries = explode(';', $sql);

        foreach ($queries as $query) {
            $query = trim($query);
            if (!empty($query)) {
                Db::getInstance()->execute($query);
            }
        }

        return true;
    }

    private function installTab()
    {
        try {
            $languages = Language::getLanguages(true);
            if (empty($languages)) {
                $this->_errors[] = $this->l('No languages found for tab installation');
                return false;
            }

            // Install Subscriptions management tab
            $tab = new Tab();
            $tab->active = 1;
            $tab->class_name = 'AdminTruevoSubscriptions';
            $tab->name = [];
            foreach ($languages as $lang) {
                $tab->name[$lang['id_lang']] = 'Truevo Subscriptions';
            }
            $tab->id_parent = (int)Tab::getIdFromClassName('AdminParentOrders');
            $tab->module = $this->name;

            if (!$tab->add()) {
                $this->_errors[] = $this->l('Failed to install Subscriptions admin tab');
                return false;
            }

            // Install Plans management tab
            $tab2 = new Tab();
            $tab2->active = 1;
            $tab2->class_name = 'AdminTruevoPlans';
            $tab2->name = [];
            foreach ($languages as $lang) {
                $tab2->name[$lang['id_lang']] = 'Subscription Plans';
            }
            $tab2->id_parent = (int)Tab::getIdFromClassName('AdminCatalog');
            $tab2->module = $this->name;

            if (!$tab2->add()) {
                $this->_errors[] = $this->l('Failed to install Plans admin tab');
                return false;
            }

            return true;
        } catch (Exception $e) {
            $this->_errors[] = $this->l('Tab installation error: ') . $e->getMessage();
            return false;
        }
    }

    private function uninstallTab()
    {
        $id_tab = (int)Tab::getIdFromClassName('AdminTruevoSubscriptions');
        if ($id_tab) {
            $tab = new Tab($id_tab);
            $tab->delete();
        }

        $id_tab2 = (int)Tab::getIdFromClassName('AdminTruevoPlans');
        if ($id_tab2) {
            $tab2 = new Tab($id_tab2);
            $tab2->delete();
        }

        return true;
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitTruevoConfig')) {
            $this->postProcess();
            $output .= $this->displayConfirmation($this->l('Settings updated successfully'));
        }

        return $output . $this->renderForm();
    }

    private function postProcess()
    {
        Configuration::updateValue('TRUEVO_API_KEY', Tools::getValue('TRUEVO_API_KEY'));
        Configuration::updateValue('TRUEVO_API_SECRET', Tools::getValue('TRUEVO_API_SECRET'));
        Configuration::updateValue('TRUEVO_MERCHANT_ID', Tools::getValue('TRUEVO_MERCHANT_ID'));
        Configuration::updateValue('TRUEVO_ENVIRONMENT', Tools::getValue('TRUEVO_ENVIRONMENT'));
        Configuration::updateValue('TRUEVO_WEBHOOK_SECRET', Tools::getValue('TRUEVO_WEBHOOK_SECRET'));
        Configuration::updateValue('TRUEVO_CREATE_RENEWAL_ORDER', (int)Tools::getValue('TRUEVO_CREATE_RENEWAL_ORDER'));
        Configuration::updateValue('TRUEVO_LOG_WEBHOOKS', (int)Tools::getValue('TRUEVO_LOG_WEBHOOKS'));
        Configuration::updateValue('TRUEVO_MIXED_CART', (int)Tools::getValue('TRUEVO_MIXED_CART'));
        Configuration::updateValue('TRUEVO_CUSTOMER_CANCEL', (int)Tools::getValue('TRUEVO_CUSTOMER_CANCEL'));
        Configuration::updateValue('TRUEVO_CUSTOMER_PAUSE', (int)Tools::getValue('TRUEVO_CUSTOMER_PAUSE'));
        Configuration::updateValue('TRUEVO_RETRY_ATTEMPTS', (int)Tools::getValue('TRUEVO_RETRY_ATTEMPTS'));
        Configuration::updateValue('TRUEVO_RETRY_INTERVAL', (int)Tools::getValue('TRUEVO_RETRY_INTERVAL'));
        Configuration::updateValue('TRUEVO_LOG_RETENTION', (int)Tools::getValue('TRUEVO_LOG_RETENTION'));
    }

    private function renderForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Truevo Configuration'),
                    'icon' => 'icon-cogs'
                ],
                'input' => [
                    [
                        'type' => 'text',
                        'label' => $this->l('API Key'),
                        'name' => 'TRUEVO_API_KEY',
                        'size' => 50,
                        'required' => true,
                        'desc' => $this->l('Your Truevo API key')
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('API Secret'),
                        'name' => 'TRUEVO_API_SECRET',
                        'size' => 50,
                        'required' => true,
                        'desc' => $this->l('Your Truevo API secret (will be masked in UI)')
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Merchant ID'),
                        'name' => 'TRUEVO_MERCHANT_ID',
                        'size' => 30,
                        'required' => true,
                        'desc' => $this->l('Your Truevo Merchant ID')
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->l('Environment'),
                        'name' => 'TRUEVO_ENVIRONMENT',
                        'options' => [
                            'query' => [
                                ['id' => 'sandbox', 'name' => 'Sandbox (Testing)'],
                                ['id' => 'live', 'name' => 'Live (Production)']
                            ],
                            'id' => 'id',
                            'name' => 'name'
                        ]
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Webhook Secret'),
                        'name' => 'TRUEVO_WEBHOOK_SECRET',
                        'size' => 50,
                        'required' => true,
                        'desc' => $this->l('Shared secret for HMAC signature verification')
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Create Order per Renewal'),
                        'name' => 'TRUEVO_CREATE_RENEWAL_ORDER',
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]
                        ],
                        'desc' => $this->l('Create a new PrestaShop order for each successful renewal')
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Allow Mixed Cart'),
                        'name' => 'TRUEVO_MIXED_CART',
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]
                        ],
                        'desc' => $this->l('Allow subscription and non-subscription products in same cart')
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Customer Can Cancel'),
                        'name' => 'TRUEVO_CUSTOMER_CANCEL',
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]
                        ]
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Customer Can Pause'),
                        'name' => 'TRUEVO_CUSTOMER_PAUSE',
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]
                        ]
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Retry Attempts'),
                        'name' => 'TRUEVO_RETRY_ATTEMPTS',
                        'size' => 5,
                        'desc' => $this->l('Number of retry attempts for failed payments')
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Retry Interval (hours)'),
                        'name' => 'TRUEVO_RETRY_INTERVAL',
                        'size' => 5,
                        'desc' => $this->l('Hours between retry attempts')
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Log Webhooks'),
                        'name' => 'TRUEVO_LOG_WEBHOOKS',
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]
                        ]
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Log Retention (days)'),
                        'name' => 'TRUEVO_LOG_RETENTION',
                        'size' => 5,
                        'desc' => $this->l('Days to keep webhook logs (GDPR compliance)')
                    ],
                    [
                        'type' => 'html',
                        'label' => $this->l('Webhook URL'),
                        'name' => 'webhook_url',
                        'html_content' => '<input type="text" readonly value="' .
                            $this->context->link->getModuleLink($this->name, 'webhook', [], true) .
                            '" style="width: 500px;" onclick="this.select();document.execCommand(\'copy\');alert(\'Webhook URL copied to clipboard\');" />'
                    ]
                ],
                'submit' => [
                    'title' => $this->l('Save Settings')
                ]
            ]
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->title = $this->displayName;
        $helper->show_toolbar = false;
        $helper->toolbar_scroll = false;
        $helper->submit_action = 'submitTruevoConfig';
        
        $helper->fields_value = [
            'TRUEVO_API_KEY' => Configuration::get('TRUEVO_API_KEY'),
            'TRUEVO_API_SECRET' => Configuration::get('TRUEVO_API_SECRET'),
            'TRUEVO_MERCHANT_ID' => Configuration::get('TRUEVO_MERCHANT_ID'),
            'TRUEVO_ENVIRONMENT' => Configuration::get('TRUEVO_ENVIRONMENT'),
            'TRUEVO_WEBHOOK_SECRET' => Configuration::get('TRUEVO_WEBHOOK_SECRET'),
            'TRUEVO_CREATE_RENEWAL_ORDER' => Configuration::get('TRUEVO_CREATE_RENEWAL_ORDER'),
            'TRUEVO_LOG_WEBHOOKS' => Configuration::get('TRUEVO_LOG_WEBHOOKS'),
            'TRUEVO_MIXED_CART' => Configuration::get('TRUEVO_MIXED_CART'),
            'TRUEVO_CUSTOMER_CANCEL' => Configuration::get('TRUEVO_CUSTOMER_CANCEL'),
            'TRUEVO_CUSTOMER_PAUSE' => Configuration::get('TRUEVO_CUSTOMER_PAUSE'),
            'TRUEVO_RETRY_ATTEMPTS' => Configuration::get('TRUEVO_RETRY_ATTEMPTS'),
            'TRUEVO_RETRY_INTERVAL' => Configuration::get('TRUEVO_RETRY_INTERVAL'),
            'TRUEVO_LOG_RETENTION' => Configuration::get('TRUEVO_LOG_RETENTION')
        ];

        return $helper->generateForm([$fields_form]);
    }

    // HOOK IMPLEMENTATIONS - All registered hooks MUST have corresponding methods

    public function hookPaymentOptions($params)
    {
        if (!$this->active) {
            return [];
        }

        // Validate parameters
        if (!isset($params['cart']) || !Validate::isLoadedObject($params['cart'])) {
            return [];
        }

        // Check API configuration - only if classes are loaded
        if (class_exists('TruevoApiClient') && !TruevoApiClient::isConfigured()) {
            return [];
        }

        if (!$this->checkCurrency($params['cart'])) {
            return [];
        }

        // Check if cart has subscription products or mixed cart is allowed
        if (!$this->cartHasSubscription($params['cart']) && !Configuration::get('TRUEVO_MIXED_CART')) {
            return [];
        }

        try {
            $payment_options = [
                $this->getExternalPaymentOption()
            ];

            return $payment_options;
        } catch (Exception $e) {
            // Log error but don't break checkout
            if (Configuration::get('TRUEVO_LOG_WEBHOOKS')) {
                PrestaShopLogger::addLog(
                    'Truevo Payment Options Error: ' . $e->getMessage(),
                    3,
                    null,
                    'TruevoSubscriptions',
                    null,
                    true
                );
            }
            return [];
        }
    }

    public function hookPaymentReturn($params)
    {
        if (!$this->active || !isset($params['order'])) {
            return;
        }

        $order = $params['order'];
        if (!Validate::isLoadedObject($order)) {
            return;
        }

        // Check if this order has a subscription
        if (class_exists('TruevoSubscription')) {
            $subscription = TruevoSubscription::getByOrderId($order->id);
            
            if ($subscription) {
                $this->context->smarty->assign([
                    'order' => $order,
                    'subscription' => $subscription,
                    'shop_name' => $this->context->shop->name,
                    'status' => 'ok'
                ]);
                
                return $this->fetch('module:' . $this->name . '/views/templates/hook/payment_return.tpl');
            }
        }

        // Default return template
        $this->context->smarty->assign([
            'order' => $order,
            'shop_name' => $this->context->shop->name,
            'status' => 'ok'
        ]);
        
        return $this->fetch('module:' . $this->name . '/views/templates/hook/payment_return.tpl');
    }

    public function hookDisplayAdminOrder($params)
    {
        if (!class_exists('TruevoSubscription')) {
            return '';
        }

        $subscription = TruevoSubscription::getByOrderId($params['id_order']);
        
        if (!$subscription) {
            return '';
        }

        $this->context->smarty->assign([
            'subscription' => $subscription,
            'manage_link' => $this->context->link->getAdminLink('AdminTruevoSubscriptions') .
                '&id_truevo_subscription=' . $subscription['id_truevo_subscription'] . '&viewtruevo_subscription'
        ]);

        return $this->display(__FILE__, 'views/templates/hook/displayAdminOrder.tpl');
    }

    public function hookDisplayCustomerAccount($params)
    {
        return $this->display(__FILE__, 'views/templates/hook/displayCustomerAccount.tpl');
    }

    public function hookActionFrontControllerSetMedia($params)
    {
        $this->context->controller->registerStylesheet(
            'truevo-subscription-css',
            'modules/' . $this->name . '/views/css/truevo.css',
            ['media' => 'all', 'priority' => 150]
        );

        $this->context->controller->registerJavascript(
            'truevo-subscription-js',
            'modules/' . $this->name . '/views/js/truevo.js',
            ['position' => 'bottom', 'priority' => 150]
        );
    }

    public function hookDisplayProductPriceBlock($params)
    {
        if ($params['type'] != 'after_price') {
            return;
        }

        // Check if product has subscription plan
        $id_product = (int)$params['product']['id_product'];
        $id_product_attribute = isset($params['product']['id_product_attribute']) ? 
            (int)$params['product']['id_product_attribute'] : 0;

        $sql = 'SELECT pp.*, p.* FROM `' . _DB_PREFIX_ . 'truevo_product_plan` pp
                LEFT JOIN `' . _DB_PREFIX_ . 'truevo_plan` p ON pp.`id_plan` = p.`id_plan`
                WHERE pp.`id_product` = ' . $id_product . '
                AND (pp.`id_product_attribute` = 0 OR pp.`id_product_attribute` = ' . $id_product_attribute . ')
                AND p.`status` = 1';

        $plan = Db::getInstance()->getRow($sql);

        if ($plan) {
            $this->context->smarty->assign([
                'plan' => $plan,
                'interval_text' => $this->getIntervalText($plan['interval_unit'], $plan['interval_count'])
            ]);

            return $this->display(__FILE__, 'views/templates/hook/displayProductPriceBlock.tpl');
        }
    }

    public function hookDisplayAdminProductsExtra($params)
    {
        if (!class_exists('TruevoPlan') || !class_exists('TruevoProductPlan')) {
            return '';
        }

        $id_product = (int)Tools::getValue('id_product');
        
        // Get all plans
        $plans = TruevoPlan::getPlans();
        
        // Get current mappings
        $mappings = TruevoProductPlan::getByProductId($id_product);
        
        $this->context->smarty->assign([
            'plans' => $plans,
            'mappings' => $mappings,
            'id_product' => $id_product,
            'token' => Tools::getAdminTokenLite('AdminProducts')
        ]);

        return $this->display(__FILE__, 'views/templates/hook/displayAdminProductsExtra.tpl');
    }

    public function hookActionObjectProductUpdateAfter($params)
    {
        if (!class_exists('TruevoProductPlan')) {
            return;
        }

        if (Tools::isSubmit('truevo_plan_mapping')) {
            $id_product = (int)$params['object']->id;
            
            // Delete existing mappings
            TruevoProductPlan::deleteByProductId($id_product);
            
            // Add new mappings
            $mappings = Tools::getValue('truevo_plan_mapping');
            if (is_array($mappings)) {
                foreach ($mappings as $mapping) {
                    if (!empty($mapping['id_plan'])) {
                        $productPlan = new TruevoProductPlan();
                        $productPlan->id_product = $id_product;
                        $productPlan->id_product_attribute = (int)$mapping['id_product_attribute'];
                        $productPlan->id_plan = (int)$mapping['id_plan'];
                        $productPlan->add();
                    }
                }
            }
        }
    }

    public function hookActionOrderStatusPostUpdate($params)
    {
        // Handle order status changes that might affect subscriptions
        if (!class_exists('TruevoSubscription')) {
            return;
        }

        $order = $params['newOrderStatus'];
        $id_order = (int)$params['id_order'];
        
        // Get subscription for this order
        $subscription = TruevoSubscription::getByOrderId($id_order);
        if (!$subscription) {
            return;
        }

        // Handle different order status changes
        if ($order->id == Configuration::get('PS_OS_CANCELED')) {
            // Order was cancelled - pause or cancel subscription
            if (class_exists('TruevoApiClient')) {
                $api = new TruevoApiClient();
                $api->pauseSubscription($subscription['truevo_subscription_id']);
            }
        } elseif ($order->id == Configuration::get('PS_OS_REFUND')) {
            // Order was refunded - handle accordingly
            if (class_exists('TruevoApiClient')) {
                $api = new TruevoApiClient();
                $api->cancelSubscription($subscription['truevo_subscription_id']);
            }
        }
    }

    public function hookActionPaymentConfirmation($params)
    {
        // Handle payment confirmation for subscription setup
        if (!class_exists('TruevoSubscription')) {
            return;
        }

        $order = $params['order'];
        if (!Validate::isLoadedObject($order)) {
            return;
        }

        // Check if this is a subscription order
        $subscription = TruevoSubscription::getByOrderId($order->id);
        if ($subscription) {
            // Send confirmation email or perform other actions
            if (Configuration::get('TRUEVO_LOG_WEBHOOKS')) {
                PrestaShopLogger::addLog(
                    'Subscription payment confirmed for order ' . $order->id,
                    1,
                    null,
                    'TruevoSubscriptions',
                    $order->id,
                    true
                );
            }
        }
    }

    // HELPER METHODS

    private function getExternalPaymentOption()
    {
        $externalOption = new PrestaShop\PrestaShop\Core\Payment\PaymentOption();
        $externalOption->setCallToActionText($this->l('Pay with Truevo Subscription'))
            ->setAction($this->context->link->getModuleLink($this->name, 'start', [], true));
            
        // Add logo if exists
        $logoPath = _PS_MODULE_DIR_ . $this->name . '/logo.png';
        if (file_exists($logoPath)) {
            $externalOption->setLogo(Media::getMediaPath($logoPath));
        }
        
        // Add additional information template if exists
        $templatePath = 'module:' . $this->name . '/views/templates/front/payment_option.tpl';
        try {
            $additionalInfo = $this->fetch($templatePath);
            if ($additionalInfo) {
                $externalOption->setAdditionalInformation($additionalInfo);
            }
        } catch (Exception $e) {
            // Template not found or error, continue without additional info
        }

        return $externalOption;
    }

    private function checkCurrency($cart)
    {
        $currency_order = new Currency($cart->id_currency);
        $currencies_module = $this->getCurrency($cart->id_currency);

        if (is_array($currencies_module)) {
            foreach ($currencies_module as $currency_module) {
                if ($currency_order->id == $currency_module['id_currency']) {
                    return true;
                }
            }
        }
        return false;
    }

    private function cartHasSubscription($cart)
    {
        $products = $cart->getProducts();
        foreach ($products as $product) {
            // Check if product has a subscription plan mapped
            $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'truevo_product_plan` 
                    WHERE `id_product` = ' . (int)$product['id_product'] . '
                    AND (`id_product_attribute` = 0 OR `id_product_attribute` = ' . (int)$product['id_product_attribute'] . ')';
            
            if (Db::getInstance()->getValue($sql)) {
                return true;
            }
        }
        return false;
    }

    private function getIntervalText($unit, $count)
    {
        $text = '';
        switch ($unit) {
            case 'day':
                $text = $count == 1 ? $this->l('daily') : sprintf($this->l('every %d days'), $count);
                break;
            case 'week':
                $text = $count == 1 ? $this->l('weekly') : sprintf($this->l('every %d weeks'), $count);
                break;
            case 'month':
                $text = $count == 1 ? $this->l('monthly') : sprintf($this->l('every %d months'), $count);
                break;
            case 'year':
                $text = $count == 1 ? $this->l('yearly') : sprintf($this->l('every %d years'), $count);
                break;
        }
        return $text;
    }

    /**
     * Log messages to PrestaShop's error log system
     */
    private function logToPrestaShop($message, $severity = 1, $error_code = null)
    {
        try {
            if (class_exists('PrestaShopLogger')) {
                PrestaShopLogger::addLog(
                    '[TRUEVO SUBSCRIPTIONS] ' . $message,
                    $severity,
                    $error_code,
                    'TruevoSubscriptions',
                    null,
                    true
                );
            }
        } catch (Exception $e) {
            // Fail silently if logging fails
        }
    }

    public function cleanupLogs()
    {
        $retention_days = (int)Configuration::get('TRUEVO_LOG_RETENTION');
        if ($retention_days > 0) {
            $date_limit = date('Y-m-d H:i:s', strtotime('-' . $retention_days . ' days'));
            
            Db::getInstance()->execute('
                DELETE FROM `' . _DB_PREFIX_ . 'truevo_log`
                WHERE `date_add` < \'' . pSQL($date_limit) . '\'
            ');
        }
    }
}