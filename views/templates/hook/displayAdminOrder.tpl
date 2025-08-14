{*
* Admin Order Display Hook Template
* Shows subscription information in admin order view
*}

{if isset($subscription) && $subscription}
<div class="panel">
    <div class="panel-heading">
        <i class="icon-credit-card"></i>
        {l s='Subscription Information' mod='truevosubscriptions'}
    </div>
    <div class="panel-body">
        <p><strong>{l s='Subscription ID:' mod='truevosubscriptions'}</strong> #{$subscription.id_truevo_subscription}</p>
        <p><strong>{l s='Truevo Subscription ID:' mod='truevosubscriptions'}</strong> {$subscription.truevo_subscription_id}</p>
        <p><strong>{l s='Status:' mod='truevosubscriptions'}</strong> 
            <span class="label label-{if $subscription.status == 'active'}success{elseif $subscription.status == 'paused'}warning{else}danger{/if}">
                {$subscription.status|upper}
            </span>
        </p>
        <p><strong>{l s='Next Billing Date:' mod='truevosubscriptions'}</strong> {$subscription.next_billing_date}</p>
        <div class="btn-group">
            <a href="{$manage_link|escape:'html':'UTF-8'}" class="btn btn-default">
                <i class="icon-cog"></i> {l s='Manage Subscription' mod='truevosubscriptions'}
            </a>
        </div>
    </div>
</div>
{/if}