<?php
/**
 * Admin Controller for Truevo Subscriptions Management
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTruevoSubscriptionsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->table = 'truevo_subscription';
        $this->className = 'TruevoSubscription';
        $this->identifier = 'id_truevo_subscription';
        $this->bootstrap = true;
        $this->lang = false;
        $this->explicitSelect = true;
        $this->allow_export = true;
        $this->deleted = false;
        $this->context = Context::getContext();

        $this->_select = '
            c.firstname, c.lastname, c.email,
            o.reference as order_reference,
            p.name as plan_name,
            CONCAT(a.amount, \' \', a.currency) as formatted_amount';

        $this->_join = '
            LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON (c.`id_customer` = a.`id_customer`)
            LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON (o.`id_order` = a.`id_order`)
            LEFT JOIN `' . _DB_PREFIX_ . 'truevo_plan` p ON (p.`id_plan` = a.`id_plan`)';

        $this->_orderBy = 'id_truevo_subscription';
        $this->_orderWay = 'DESC';

        $this->fields_list = [
            'id_truevo_subscription' => [
                'title' => $this->trans('ID', [], 'Admin.Global'),
                'align' => 'center',
                'class' => 'fixed-width-xs'
            ],
            'firstname' => [
                'title' => $this->trans('Customer', [], 'Admin.Global'),
                'havingFilter' => true,
                'callback' => 'displayCustomerName'
            ],
            'email' => [
                'title' => $this->trans('Email', [], 'Admin.Global'),
                'havingFilter' => true
            ],
            'order_reference' => [
                'title' => $this->trans('Order', [], 'Admin.Global'),
                'havingFilter' => true
            ],
            'plan_name' => [
                'title' => $this->trans('Plan', [], 'Admin.Global'),
                'havingFilter' => true
            ],
            'status' => [
                'title' => $this->trans('Status', [], 'Admin.Global'),
                'type' => 'select',
                'list' => [
                    'pending' => $this->trans('Pending', [], 'Admin.Global'),
                    'active' => $this->trans('Active', [], 'Admin.Global'),
                    'paused' => $this->trans('Paused', [], 'Admin.Global'),
                    'cancelled' => $this->trans('Cancelled', [], 'Admin.Global'),
                    'expired' => $this->trans('Expired', [], 'Admin.Global'),
                    'failed' => $this->trans('Failed', [], 'Admin.Global')
                ],
                'filter_key' => 'a!status',
                'callback' => 'displayStatus'
            ],
            'formatted_amount' => [
                'title' => $this->trans('Amount', [], 'Admin.Global'),
                'align' => 'right',
                'havingFilter' => true
            ],
            'current_cycle' => [
                'title' => $this->trans('Cycle', [], 'Admin.Global'),
                'align' => 'center',
                'class' => 'fixed-width-xs'
            ],
            'next_billing_date' => [
                'title' => $this->trans('Next Billing', [], 'Admin.Global'),
                'type' => 'datetime',
                'align' => 'center'
            ],
            'date_add' => [
                'title' => $this->trans('Created', [], 'Admin.Global'),
                'type' => 'datetime',
                'align' => 'center'
            ]
        ];

        $this->addRowAction('view');
        $this->addRowAction('cancel');
        $this->addRowAction('pause');
        $this->addRowAction('resume');

        parent::__construct();
    }

    public function displayCustomerName($value, $row)
    {
        return $row['firstname'] . ' ' . $row['lastname'];
    }

    public function displayStatus($value, $row)
    {
        $status_colors = [
            'pending' => 'warning',
            'active' => 'success',
            'paused' => 'info',
            'cancelled' => 'danger',
            'expired' => 'default',
            'failed' => 'danger'
        ];

        $color = isset($status_colors[$value]) ? $status_colors[$value] : 'default';
        return '<span class="badge badge-' . $color . '">' . ucfirst($value) . '</span>';
    }

    public function renderView()
    {
        $subscription = new TruevoSubscription((int)Tools::getValue('id_truevo_subscription'));
        
        if (!Validate::isLoadedObject($subscription)) {
            $this->errors[] = $this->trans('Subscription not found', [], 'Admin.Global');
            return $this->renderList();
        }

        // Get customer information
        $customer = new Customer($subscription->id_customer);
        $order = new Order($subscription->id_order);
        $plan = new TruevoPlan($subscription->id_plan);

        // Get subscription orders
        $subscriptionOrders = $this->getSubscriptionOrders($subscription->id);

        // Get subscription logs
        $logs = $this->getSubscriptionLogs($subscription->id);

        $this->context->smarty->assign([
            'subscription' => $subscription,
            'customer' => $customer,
            'order' => $order,
            'plan' => $plan,
            'subscription_orders' => $subscriptionOrders,
            'logs' => $logs,
            'can_cancel' => in_array($subscription->status, ['active', 'paused']),
            'can_pause' => $subscription->status === 'active',
            'can_resume' => $subscription->status === 'paused'
        ]);

        return $this->context->smarty->fetch($this->getTemplatePath() . 'subscription_view.tpl');
    }

    public function processCancel()
    {
        $subscription = new TruevoSubscription((int)Tools::getValue('id_truevo_subscription'));
        
        if (!Validate::isLoadedObject($subscription)) {
            $this->errors[] = $this->trans('Subscription not found', [], 'Admin.Global');
            return;
        }

        $reason = Tools::getValue('cancellation_reason', 'Cancelled by admin');
        
        if ($subscription->cancel($reason, 'admin')) {
            $this->confirmations[] = $this->trans('Subscription cancelled successfully', [], 'Admin.Global');
        } else {
            $this->errors[] = $this->trans('Failed to cancel subscription', [], 'Admin.Global');
        }
    }

    public function processPause()
    {
        $subscription = new TruevoSubscription((int)Tools::getValue('id_truevo_subscription'));
        
        if (!Validate::isLoadedObject($subscription)) {
            $this->errors[] = $this->trans('Subscription not found', [], 'Admin.Global');
            return;
        }

        $pauseUntil = Tools::getValue('pause_until');
        
        if ($subscription->pause($pauseUntil)) {
            $this->confirmations[] = $this->trans('Subscription paused successfully', [], 'Admin.Global');
        } else {
            $this->errors[] = $this->trans('Failed to pause subscription', [], 'Admin.Global');
        }
    }

    public function processResume()
    {
        $subscription = new TruevoSubscription((int)Tools::getValue('id_truevo_subscription'));
        
        if (!Validate::isLoadedObject($subscription)) {
            $this->errors[] = $this->trans('Subscription not found', [], 'Admin.Global');
            return;
        }

        if ($subscription->resume()) {
            $this->confirmations[] = $this->trans('Subscription resumed successfully', [], 'Admin.Global');
        } else {
            $this->errors[] = $this->trans('Failed to resume subscription', [], 'Admin.Global');
        }
    }

    public function displayCancelLink($token, $id, $name = null)
    {
        if (!array_key_exists('Cancel', self::$cache_lang)) {
            self::$cache_lang['Cancel'] = $this->trans('Cancel', [], 'Admin.Actions');
        }

        $this->context->smarty->assign([
            'href' => self::$currentIndex .
                '&' . $this->identifier . '=' . $id .
                '&cancel' . $this->table .
                '&token=' . ($token != null ? $token : $this->token),
            'action' => self::$cache_lang['Cancel'],
            'confirm' => $this->trans('Are you sure you want to cancel this subscription?', [], 'Admin.Global')
        ]);

        return $this->context->smarty->fetch('helpers/list/list_action_cancel.tpl');
    }

    public function displayPauseLink($token, $id, $name = null)
    {
        $this->context->smarty->assign([
            'href' => self::$currentIndex .
                '&' . $this->identifier . '=' . $id .
                '&pause' . $this->table .
                '&token=' . ($token != null ? $token : $this->token),
            'action' => 'Pause'
        ]);

        return $this->context->smarty->fetch('helpers/list/list_action_pause.tpl');
    }

    public function displayResumeLink($token, $id, $name = null)
    {
        $this->context->smarty->assign([
            'href' => self::$currentIndex .
                '&' . $this->identifier . '=' . $id .
                '&resume' . $this->table .
                '&token=' . ($token != null ? $token : $this->token),
            'action' => 'Resume'
        ]);

        return $this->context->smarty->fetch('helpers/list/list_action_resume.tpl');
    }

    protected function getSubscriptionOrders($subscriptionId)
    {
        $sql = 'SELECT so.*, o.reference, o.total_paid, o.date_add as order_date
                FROM `' . _DB_PREFIX_ . 'truevo_subscription_order` so
                LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON so.`id_order` = o.`id_order`
                WHERE so.`id_truevo_subscription` = ' . (int)$subscriptionId . '
                ORDER BY so.`cycle_number` DESC';
        
        return Db::getInstance()->executeS($sql);
    }

    protected function getSubscriptionLogs($subscriptionId)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'truevo_log`
                WHERE `id_subscription` = ' . (int)$subscriptionId . '
                ORDER BY `date_add` DESC
                LIMIT 20';
        
        return Db::getInstance()->executeS($sql);
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        
        $this->addCSS($this->module->getLocalPath() . 'views/css/admin.css');
        $this->addJS($this->module->getLocalPath() . 'views/js/admin.js');
    }

    public function postProcess()
    {
        if (Tools::isSubmit('cancel' . $this->table)) {
            $this->processCancel();
        } elseif (Tools::isSubmit('pause' . $this->table)) {
            $this->processPause();
        } elseif (Tools::isSubmit('resume' . $this->table)) {
            $this->processResume();
        }

        return parent::postProcess();
    }

    protected function getTemplatePath()
    {
        return _PS_MODULE_DIR_ . 'truevosubscriptions/views/templates/admin/';
    }

    public function initToolbar()
    {
        parent::initToolbar();

        // Remove add button as subscriptions are created via orders
        unset($this->toolbar_btn['new']);

        // Add custom buttons
        $this->toolbar_btn['sync'] = [
            'href' => self::$currentIndex . '&sync&token=' . $this->token,
            'desc' => $this->trans('Sync with Truevo', [], 'Admin.Global'),
            'icon' => 'process-icon-refresh'
        ];
    }

    public function processSync()
    {
        $apiClient = new TruevoApiClient();
        $synced = 0;
        $errors = 0;

        // Get all active subscriptions
        $subscriptions = TruevoSubscription::getActiveSubscriptions();

        foreach ($subscriptions as $subData) {
            if (!empty($subData['truevo_subscription_id'])) {
                $result = $apiClient->getSubscription($subData['truevo_subscription_id']);
                
                if ($result['success']) {
                    $subscription = new TruevoSubscription($subData['id_truevo_subscription']);
                    $truevoData = $result['data'];
                    
                    // Update status and billing date if different
                    if ($subscription->status !== $truevoData['status']) {
                        $subscription->status = $truevoData['status'];
                    }
                    
                    if (isset($truevoData['next_billing_date'])) {
                        $subscription->next_billing_date = $truevoData['next_billing_date'];
                    }
                    
                    if ($subscription->update()) {
                        $synced++;
                    }
                } else {
                    $errors++;
                }
            }
        }

        if ($synced > 0) {
            $this->confirmations[] = sprintf(
                $this->trans('Synced %d subscriptions successfully', [], 'Admin.Global'),
                $synced
            );
        }

        if ($errors > 0) {
            $this->errors[] = sprintf(
                $this->trans('Failed to sync %d subscriptions', [], 'Admin.Global'),
                $errors
            );
        }
    }
}