{*
* Customer Account Hook Template
* Displays link to subscription management in customer account
*}

<div class="links">
    <a class="col-lg-4 col-md-6 col-sm-6 col-xs-12" 
       href="{$link->getModuleLink('truevosubscriptions', 'manage')|escape:'html':'UTF-8'}" 
       title="{l s='Manage my subscriptions' mod='truevosubscriptions'}">
        <span class="link-item">
            <i class="material-icons">&#xE863;</i>
            {l s='My Subscriptions' mod='truevosubscriptions'}
        </span>
    </a>
</div>