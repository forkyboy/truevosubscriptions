<?php
/**
 * Admin Controller for Truevo Plans Management
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTruevoPlansController extends ModuleAdminController
{
    public function __construct()
    {
        $this->table = 'truevo_plan';
        $this->className = 'TruevoPlan';
        $this->identifier = 'id_plan';
        $this->bootstrap = true;
        $this->lang = false;
        $this->explicitSelect = true;
        $this->allow_export = true;
        $this->deleted = false;
        $this->context = Context::getContext();

        $this->_select = '
            CONCAT(a.amount, \' \', a.currency) as formatted_amount,
            CONCAT(a.interval_count, \' \', a.interval_unit, IF(a.interval_count > 1, \'s\', \'\')) as interval_display';

        $this->_orderBy = 'id_plan';
        $this->_orderWay = 'DESC';

        $this->fields_list = [
            'id_plan' => [
                'title' => $this->trans('ID', [], 'Admin.Global'),
                'align' => 'center',
                'class' => 'fixed-width-xs'
            ],
            'name' => [
                'title' => $this->trans('Name', [], 'Admin.Global'),
                'filter_key' => 'a!name'
            ],
            'formatted_amount' => [
                'title' => $this->trans('Amount', [], 'Admin.Global'),
                'align' => 'right',
                'havingFilter' => true
            ],
            'interval_display' => [
                'title' => $this->trans('Interval', [], 'Admin.Global'),
                'align' => 'center',
                'havingFilter' => true
            ],
            'trial_period_days' => [
                'title' => $this->trans('Trial Days', [], 'Admin.Global'),
                'align' => 'center',
                'class' => 'fixed-width-xs'
            ],
            'setup_fee' => [
                'title' => $this->trans('Setup Fee', [], 'Admin.Global'),
                'align' => 'right',
                'type' => 'price'
            ],
            'max_cycles' => [
                'title' => $this->trans('Max Cycles', [], 'Admin.Global'),
                'align' => 'center',
                'class' => 'fixed-width-xs',
                'callback' => 'displayMaxCycles'
            ],
            'status' => [
                'title' => $this->trans('Status', [], 'Admin.Global'),
                'type' => 'bool',
                'active' => 'status',
                'filter_key' => 'a!status'
            ],
            'date_add' => [
                'title' => $this->trans('Created', [], 'Admin.Global'),
                'type' => 'datetime',
                'align' => 'center'
            ]
        ];

        $this->addRowAction('edit');
        $this->addRowAction('delete');
        $this->addRowAction('duplicate');

        $this->bulk_actions = [
            'delete' => [
                'text' => $this->trans('Delete selected', [], 'Admin.Actions'),
                'confirm' => $this->trans('Delete selected items?', [], 'Admin.Global'),
                'icon' => 'icon-trash'
            ],
            'enableSelection' => [
                'text' => $this->trans('Enable selection', [], 'Admin.Actions'),
                'icon' => 'icon-power-off text-success'
            ],
            'disableSelection' => [
                'text' => $this->trans('Disable selection', [], 'Admin.Actions'),
                'icon' => 'icon-power-off text-danger'
            ]
        ];

        parent::__construct();
    }

    public function displayMaxCycles($value, $row)
    {
        return $value ? $value : $this->trans('Unlimited', [], 'Admin.Global');
    }

    public function renderForm()
    {
        $this->fields_form = [
            'legend' => [
                'title' => $this->trans('Subscription Plan', [], 'Admin.Global'),
                'icon' => 'icon-calendar'
            ],
            'input' => [
                [
                    'type' => 'text',
                    'label' => $this->trans('Name', [], 'Admin.Global'),
                    'name' => 'name',
                    'required' => true,
                    'hint' => $this->trans('Plan name (e.g., "Monthly Premium")', [], 'Admin.Global')
                ],
                [
                    'type' => 'textarea',
                    'label' => $this->trans('Description', [], 'Admin.Global'),
                    'name' => 'description',
                    'rows' => 3,
                    'hint' => $this->trans('Optional description for the plan', [], 'Admin.Global')
                ],
                [
                    'type' => 'text',
                    'label' => $this->trans('Amount', [], 'Admin.Global'),
                    'name' => 'amount',
                    'required' => true,
                    'class' => 'fixed-width-sm',
                    'suffix' => Currency::getDefaultCurrency()->iso_code,
                    'hint' => $this->trans('Recurring amount to charge', [], 'Admin.Global')
                ],
                [
                    'type' => 'select',
                    'label' => $this->trans('Currency', [], 'Admin.Global'),
                    'name' => 'currency',
                    'required' => true,
                    'options' => [
                        'query' => $this->getCurrencyOptions(),
                        'id' => 'iso_code',
                        'name' => 'name'
                    ]
                ],
                [
                    'type' => 'text',
                    'label' => $this->trans('Interval Count', [], 'Admin.Global'),
                    'name' => 'interval_count',
                    'required' => true,
                    'class' => 'fixed-width-xs',
                    'hint' => $this->trans('Number of intervals (e.g., 1 for monthly, 3 for quarterly)', [], 'Admin.Global')
                ],
                [
                    'type' => 'select',
                    'label' => $this->trans('Interval Unit', [], 'Admin.Global'),
                    'name' => 'interval_unit',
                    'required' => true,
                    'options' => [
                        'query' => [
                            ['id' => 'day', 'name' => $this->trans('Day(s)', [], 'Admin.Global')],
                            ['id' => 'week', 'name' => $this->trans('Week(s)', [], 'Admin.Global')],
                            ['id' => 'month', 'name' => $this->trans('Month(s)', [], 'Admin.Global')],
                            ['id' => 'year', 'name' => $this->trans('Year(s)', [], 'Admin.Global')]
                        ],
                        'id' => 'id',
                        'name' => 'name'
                    ]
                ],
                [
                    'type' => 'text',
                    'label' => $this->trans('Trial Period (days)', [], 'Admin.Global'),
                    'name' => 'trial_period_days',
                    'class' => 'fixed-width-xs',
                    'hint' => $this->trans('Free trial period in days (0 for no trial)', [], 'Admin.Global')
                ],
                [
                    'type' => 'text',
                    'label' => $this->trans('Setup Fee', [], 'Admin.Global'),
                    'name' => 'setup_fee',
                    'class' => 'fixed-width-sm',
                    'suffix' => Currency::getDefaultCurrency()->iso_code,
                    'hint' => $this->trans('One-time setup fee (0 for no fee)', [], 'Admin.Global')
                ],
                [
                    'type' => 'text',
                    'label' => $this->trans('Max Cycles', [], 'Admin.Global'),
                    'name' => 'max_cycles',
                    'class' => 'fixed-width-xs',
                    'hint' => $this->trans('Maximum number of billing cycles (leave empty for unlimited)', [], 'Admin.Global')
                ],
                [
                    'type' => 'switch',
                    'label' => $this->trans('Active', [], 'Admin.Global'),
                    'name' => 'status',
                    'required' => false,
                    'is_bool' => true,
                    'values' => [
                        [
                            'id' => 'status_on',
                            'value' => 1,
                            'label' => $this->trans('Enabled', [], 'Admin.Global')
                        ],
                        [
                            'id' => 'status_off',
                            'value' => 0,
                            'label' => $this->trans('Disabled', [], 'Admin.Global')
                        ]
                    ]
                ]
            ],
            'submit' => [
                'title' => $this->trans('Save', [], 'Admin.Actions')
            ]
        ];

        if (!($obj = $this->loadObject(true))) {
            return;
        }

        return parent::renderForm();
    }

    public function processSave()
    {
        $object = parent::processSave();
        
        if ($object && Tools::isSubmit('submitAddtruevo_plan')) {
            // Additional validation
            if ((float)Tools::getValue('amount') < 0) {
                $this->errors[] = $this->trans('Amount must be 0 or greater', [], 'Admin.Global');
            }
            
            if ((int)Tools::getValue('interval_count') <= 0) {
                $this->errors[] = $this->trans('Interval count must be greater than 0', [], 'Admin.Global');
            }
            
            if (Tools::getValue('trial_period_days') && (int)Tools::getValue('trial_period_days') < 0) {
                $this->errors[] = $this->trans('Trial period cannot be negative', [], 'Admin.Global');
            }
            
            if (Tools::getValue('setup_fee') && (float)Tools::getValue('setup_fee') < 0) {
                $this->errors[] = $this->trans('Setup fee cannot be negative', [], 'Admin.Global');
            }
            
            if (Tools::getValue('max_cycles') && (int)Tools::getValue('max_cycles') <= 0) {
                $this->errors[] = $this->trans('Max cycles must be greater than 0', [], 'Admin.Global');
            }
        }
        
        return $object;
    }

    public function processDuplicate()
    {
        if ($id = (int)Tools::getValue('id_plan')) {
            $plan = new TruevoPlan($id);
            
            if (Validate::isLoadedObject($plan)) {
                $newPlan = $plan->duplicate();
                
                if ($newPlan) {
                    $this->confirmations[] = $this->trans('Plan duplicated successfully', [], 'Admin.Global');
                    $this->redirect_after = self::$currentIndex . '&id_plan=' . $newPlan->id . '&updatetruevo_plan&token=' . $this->token;
                } else {
                    $this->errors[] = $this->trans('Failed to duplicate plan', [], 'Admin.Global');
                }
            } else {
                $this->errors[] = $this->trans('Plan not found', [], 'Admin.Global');
            }
        }
    }

    public function processDelete()
    {
        if ($id = (int)Tools::getValue('id_plan')) {
            $plan = new TruevoPlan($id);
            
            if (Validate::isLoadedObject($plan)) {
                // Check for active subscriptions
                $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                        WHERE `id_plan` = ' . (int)$id . ' 
                        AND `status` IN (\'active\', \'pending\', \'paused\')';
                
                $activeSubscriptions = Db::getInstance()->getValue($sql);
                
                if ($activeSubscriptions > 0) {
                    $this->errors[] = sprintf(
                        $this->trans('Cannot delete plan with %d active subscription(s). Disable it instead.', [], 'Admin.Global'),
                        $activeSubscriptions
                    );
                    return false;
                }
            }
        }
        
        return parent::processDelete();
    }

    public function displayDuplicateLink($token, $id, $name = null)
    {
        $this->context->smarty->assign([
            'href' => self::$currentIndex .
                '&' . $this->identifier . '=' . $id .
                '&duplicate' . $this->table .
                '&token=' . ($token != null ? $token : $this->token),
            'action' => $this->trans('Duplicate', [], 'Admin.Actions'),
            'icon' => 'icon-copy'
        ]);

        return $this->context->smarty->fetch('helpers/list/list_action_duplicate.tpl');
    }

    protected function getCurrencyOptions()
    {
        $currencies = Currency::getCurrencies(true);
        $options = [];
        
        foreach ($currencies as $currency) {
            $options[] = [
                'iso_code' => $currency['iso_code'],
                'name' => $currency['name'] . ' (' . $currency['iso_code'] . ')'
            ];
        }
        
        return $options;
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        
        $this->addCSS($this->module->getLocalPath() . 'views/css/admin.css');
        $this->addJS($this->module->getLocalPath() . 'views/js/admin.js');
    }

    public function postProcess()
    {
        if (Tools::isSubmit('duplicate' . $this->table)) {
            $this->processDuplicate();
        }

        return parent::postProcess();
    }

    public function initToolbar()
    {
        parent::initToolbar();

        // Add custom buttons
        $this->toolbar_btn['import'] = [
            'href' => '#',
            'desc' => $this->trans('Import Plans', [], 'Admin.Global'),
            'icon' => 'process-icon-upload',
            'js' => 'onclick="showImportModal(); return false;"'
        ];
    }

    public function renderList()
    {
        $this->addRowActionSkipList('duplicate', ['0']);
        
        return parent::renderList();
    }

    public function getList($id_lang, $orderBy = null, $orderWay = null, $start = 0, $limit = null, $id_lang_shop = false)
    {
        parent::getList($id_lang, $orderBy, $orderWay, $start, $limit, $id_lang_shop);

        // Add subscription count for each plan
        foreach ($this->_list as &$row) {
            $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'truevo_subscription` 
                    WHERE `id_plan` = ' . (int)$row['id_plan'];
            $row['subscription_count'] = Db::getInstance()->getValue($sql);
        }
    }

    protected function processBulkDisableSelection()
    {
        if (is_array($this->boxes) && !empty($this->boxes)) {
            $object = new $this->className();
            
            foreach ($this->boxes as $id) {
                $to_disable = new $this->className((int)$id);
                $to_disable->status = 0;
                $to_disable->update();
            }
            
            $this->confirmations[] = $this->trans('The selection has been successfully disabled.', [], 'Admin.Global');
        } else {
            $this->errors[] = $this->trans('You must select at least one element to disable.', [], 'Admin.Global');
        }
    }

    protected function processBulkEnableSelection()
    {
        if (is_array($this->boxes) && !empty($this->boxes)) {
            $object = new $this->className();
            
            foreach ($this->boxes as $id) {
                $to_enable = new $this->className((int)$id);
                $to_enable->status = 1;
                $to_enable->update();
            }
            
            $this->confirmations[] = $this->trans('The selection has been successfully enabled.', [], 'Admin.Global');
        } else {
            $this->errors[] = $this->trans('You must select at least one element to enable.', [], 'Admin.Global');
        }
    }
}