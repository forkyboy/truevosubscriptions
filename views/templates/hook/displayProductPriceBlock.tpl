{*
* Product Price Block Hook Template
* Shows subscription pricing information on product pages
*}

{if isset($plan) && $plan}
<div class="truevo-subscription-info">
    <div class="subscription-badge">
        <i class="material-icons">&#xE863;</i>
        <span class="subscription-text">
            {l s='Subscription:' mod='truevosubscriptions'} 
            <strong>{$interval_text}</strong>
        </span>
    </div>
    {if isset($plan.trial_days) && $plan.trial_days > 0}
        <div class="trial-info">
            <small>{l s='%d days free trial' sprintf=[$plan.trial_days] mod='truevosubscriptions'}</small>
        </div>
    {/if}
</div>

<style>
.truevo-subscription-info {
    margin-top: 10px;
    padding: 8px 12px;
    background: #f8f9fa;
    border-left: 3px solid #007cba;
    border-radius: 4px;
}

.subscription-badge {
    display: flex;
    align-items: center;
    gap: 8px;
}

.subscription-badge i {
    color: #007cba;
    font-size: 18px;
}

.trial-info {
    margin-top: 5px;
    color: #28a745;
    font-weight: 500;
}
</style>
{/if}