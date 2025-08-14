/**
 * Truevo Subscriptions Module JavaScript
 * Frontend and Backend functionality
 */

document.addEventListener('DOMContentLoaded', function() {
    // Initialize Truevo subscription functionality
    TruevoSubscriptions.init();
});

var TruevoSubscriptions = {
    init: function() {
        this.initPaymentOption();
        this.initSubscriptionManagement();
        this.initAdminFeatures();
    },

    // Payment option initialization
    initPaymentOption: function() {
        var paymentOptions = document.querySelectorAll('input[name="payment-option"]');
        paymentOptions.forEach(function(option) {
            if (option.value && option.value.includes('truevosubscriptions')) {
                option.addEventListener('change', function() {
                    TruevoSubscriptions.showSubscriptionInfo();
                });
            }
        });
    },

    // Show subscription information when Truevo is selected
    showSubscriptionInfo: function() {
        var infoDiv = document.querySelector('.truevo-payment-info');
        if (infoDiv) {
            infoDiv.style.display = 'block';
            this.animateElement(infoDiv);
        }
    },

    // Subscription management functionality
    initSubscriptionManagement: function() {
        // Handle subscription action buttons
        var actionButtons = document.querySelectorAll('[data-truevo-action]');
        actionButtons.forEach(function(button) {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                var action = this.getAttribute('data-truevo-action');
                var subscriptionId = this.getAttribute('data-subscription-id');
                TruevoSubscriptions.handleSubscriptionAction(action, subscriptionId);
            });
        });
    },

    // Handle subscription actions (pause, resume, cancel)
    handleSubscriptionAction: function(action, subscriptionId) {
        if (confirm('Are you sure you want to ' + action + ' this subscription?')) {
            // Show loading state
            this.showLoading();
            
            // Make AJAX request
            fetch(prestashop.urls.base_url + 'module/truevosubscriptions/manage', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    action: action,
                    subscription_id: subscriptionId
                })
            })
            .then(response => response.json())
            .then(data => {
                this.hideLoading();
                if (data.success) {
                    this.showMessage('Subscription ' + action + ' successful', 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    this.showMessage('Error: ' + data.message, 'error');
                }
            })
            .catch(error => {
                this.hideLoading();
                this.showMessage('Network error occurred', 'error');
            });
        }
    },

    // Admin features initialization
    initAdminFeatures: function() {
        // Product plan mapping
        var planCheckboxes = document.querySelectorAll('input[name^="truevo_plan_mapping"]');
        planCheckboxes.forEach(function(checkbox) {
            checkbox.addEventListener('change', function() {
                TruevoSubscriptions.updatePlanMapping();
            });
        });

        // Webhook URL copy functionality
        var webhookInput = document.querySelector('input[onclick*="copy"]');
        if (webhookInput) {
            webhookInput.addEventListener('click', function() {
                this.select();
                document.execCommand('copy');
                TruevoSubscriptions.showMessage('Webhook URL copied to clipboard', 'success');
            });
        }
    },

    // Update plan mapping display
    updatePlanMapping: function() {
        var checkedPlans = document.querySelectorAll('input[name^="truevo_plan_mapping"]:checked');
        var mappingInfo = document.querySelector('.truevo-mapping-info');
        
        if (mappingInfo) {
            if (checkedPlans.length > 0) {
                mappingInfo.innerHTML = 'Selected ' + checkedPlans.length + ' subscription plan(s)';
                mappingInfo.style.display = 'block';
            } else {
                mappingInfo.style.display = 'none';
            }
        }
    },

    // Utility functions
    showLoading: function() {
        var loading = document.createElement('div');
        loading.id = 'truevo-loading';
        loading.innerHTML = '<div class="spinner"></div><p>Processing...</p>';
        loading.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            z-index: 9999;
            color: white;
        `;
        document.body.appendChild(loading);
    },

    hideLoading: function() {
        var loading = document.getElementById('truevo-loading');
        if (loading) {
            loading.remove();
        }
    },

    showMessage: function(message, type) {
        var messageDiv = document.createElement('div');
        messageDiv.className = 'truevo-message truevo-' + type;
        messageDiv.innerHTML = message;
        messageDiv.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 12px 20px;
            border-radius: 4px;
            z-index: 10000;
            font-weight: 500;
            max-width: 300px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        `;
        
        if (type === 'success') {
            messageDiv.style.backgroundColor = '#28a745';
            messageDiv.style.color = 'white';
        } else {
            messageDiv.style.backgroundColor = '#dc3545';
            messageDiv.style.color = 'white';
        }
        
        document.body.appendChild(messageDiv);
        
        setTimeout(() => {
            messageDiv.remove();
        }, 3000);
    },

    animateElement: function(element) {
        element.style.opacity = '0';
        element.style.transform = 'translateY(10px)';
        element.style.transition = 'all 0.3s ease';
        
        setTimeout(() => {
            element.style.opacity = '1';
            element.style.transform = 'translateY(0)';
        }, 100);
    }
};

// CSS for loading spinner
var style = document.createElement('style');
style.textContent = `
    #truevo-loading .spinner {
        border: 4px solid #f3f3f3;
        border-top: 4px solid #007cba;
        border-radius: 50%;
        width: 40px;
        height: 40px;
        animation: spin 1s linear infinite;
        margin-bottom: 20px;
    }
    
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
`;
document.head.appendChild(style);