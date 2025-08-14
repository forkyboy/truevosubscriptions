{*
* Payment Return Hook Template
* Displays confirmation after successful subscription setup
*}

{if $status == 'ok'}
    <div class="box">
        <h3>{l s='Your subscription order is complete.' mod='truevosubscriptions'}</h3>
        <p>
            <strong>{l s='Your order on %s is complete.' sprintf=[$shop_name] mod='truevosubscriptions'}</strong>
        </p>
        <p>
            {l s='Order reference:' mod='truevosubscriptions'} <span class="bold">{$order->reference}</span><br>
            {l s='Subscription ID:' mod='truevosubscriptions'} <span class="bold">#{$subscription.id_truevo_subscription}</span><br>
            {l s='Amount:' mod='truevosubscriptions'} <span class="price"><strong>{Tools::displayPrice($order->total_paid)}</strong></span>
        </p>
        <p>
            {l s='Your subscription has been activated. You will receive an email confirmation shortly.' mod='truevosubscriptions'}
        </p>
        <p>
            {l s='You can manage your subscription from your customer account.' mod='truevosubscriptions'}
        </p>
        <p>
            <a href="{$link->getPageLink('my-account', true)}" class="btn btn-primary">
                {l s='Go to My Account' mod='truevosubscriptions'}
            </a>
        </p>
    </div>
{else}
    <div class="box">
        <h3>{l s='Payment Error' mod='truevosubscriptions'}</h3>
        <p class="warning">
            {l s='We noticed a problem with your subscription order. If you think this is an error, feel free to contact our expert customer service team.' mod='truevosubscriptions'}
        </p>
        <p>
            <a href="{$link->getPageLink('contact', true)}" class="btn btn-default">
                {l s='Contact Customer Service' mod='truevosubscriptions'}
            </a>
        </p>
    </div>
{/if}