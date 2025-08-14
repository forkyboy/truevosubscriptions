{*
* Payment Option Template
* Additional information shown during checkout for Truevo payment
*}

<div class="truevo-payment-info">
    <p class="payment-description">
        {l s='Secure subscription payment powered by Truevo' mod='truevosubscriptions'}
    </p>
    <div class="security-badges">
        <span class="badge badge-success">
            <i class="material-icons">&#xE897;</i> {l s='SSL Secured' mod='truevosubscriptions'}
        </span>
        <span class="badge badge-info">
            <i class="material-icons">&#xE863;</i> {l s='Recurring Billing' mod='truevosubscriptions'}
        </span>
    </div>
</div>

<style>
.truevo-payment-info {
    padding: 10px 0;
}

.payment-description {
    margin-bottom: 10px;
    color: #666;
    font-size: 14px;
}

.security-badges .badge {
    margin-right: 8px;
    padding: 4px 8px;
    font-size: 12px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.security-badges i {
    font-size: 14px;
}
</style>