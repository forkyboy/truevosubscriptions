{*
* Admin Products Extra Hook Template
* Allows mapping products to subscription plans in admin
*}

<div class="panel">
    <div class="panel-heading">
        <i class="icon-credit-card"></i>
        {l s='Subscription Plans' mod='truevosubscriptions'}
    </div>
    <div class="panel-body">
        <p>{l s='Associate this product with subscription plans:' mod='truevosubscriptions'}</p>
        
        {if isset($plans) && $plans|count > 0}
            <div class="form-group">
                <label>{l s='Available Plans:' mod='truevosubscriptions'}</label>
                {foreach $plans as $plan}
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" 
                                   name="truevo_plan_mapping[{$plan.id_plan}][id_plan]" 
                                   value="{$plan.id_plan}"
                                   {if isset($mappings) && in_array($plan.id_plan, array_column($mappings, 'id_plan'))}checked{/if}>
                            {$plan.name} 
                            ({$plan.interval_count} {$plan.interval_unit}{if $plan.interval_count > 1}s{/if})
                            - {Tools::displayPrice($plan.price)}
                        </label>
                        <input type="hidden" name="truevo_plan_mapping[{$plan.id_plan}][id_product_attribute]" value="0">
                    </div>
                {/foreach}
            </div>
        {else}
            <div class="alert alert-info">
                {l s='No subscription plans available. Create plans first in Catalog > Subscription Plans.' mod='truevosubscriptions'}
            </div>
        {/if}
    </div>
</div>