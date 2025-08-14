# Truevo Subscriptions Module for PrestaShop

A production-ready PrestaShop module that enables subscription-based recurring payments through the Truevo payment gateway with comprehensive subscription lifecycle management.

![PrestaShop](https://img.shields.io/badge/PrestaShop-8.1%20%7C%209.x-blue)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-purple)
![License](https://img.shields.io/badge/License-Commercial-red)
![Version](https://img.shields.io/badge/Version-1.0.0-green)

## 🚀 Features

### Core Subscription Management
- **Full Subscription Lifecycle**: Create, activate, pause, resume, and cancel subscriptions
- **Flexible Billing Cycles**: Support for daily, weekly, monthly, and yearly intervals
- **Trial Periods**: Optional free trial periods for subscription plans
- **Mixed Cart Support**: Allow subscription and one-time products in the same cart
- **Automatic Renewals**: Seamless recurring billing through Truevo's API

### Payment Integration
- **Truevo HPP Integration**: Secure Hosted Payment Page integration
- **Multiple Currencies**: Support for all PrestaShop enabled currencies
- **Sandbox & Live Modes**: Complete testing environment support
- **Webhook Processing**: Real-time subscription status updates via HMAC-verified webhooks
- **Payment Retry Logic**: Configurable retry attempts for failed payments

### Admin Management
- **Subscription Dashboard**: Complete overview of all subscriptions
- **Plan Management**: Create and manage subscription plans with flexible pricing
- **Product-Plan Mapping**: Associate products with subscription plans
- **Order Integration**: View subscription details directly in order management
- **Advanced Configuration**: Comprehensive settings for all module features

### Customer Experience
- **Self-Service Portal**: Customers can manage their own subscriptions
- **Account Integration**: Subscription management integrated into customer accounts
- **Email Notifications**: Automated notifications for subscription events
- **Transparent Pricing**: Clear subscription pricing display on product pages

### Security & Compliance
- **HMAC Verification**: Secure webhook signature verification
- **CSRF Protection**: Cross-site request forgery protection
- **Data Encryption**: Secure handling of sensitive payment data
- **GDPR Compliance**: Automatic log cleanup and data retention policies
- **PCI Compliance**: No sensitive card data stored locally

## 📋 Requirements

- **PrestaShop**: 8.1.0 or higher (compatible with 9.x)
- **PHP**: 7.4 or higher
- **PHP Extensions**: curl, json, mbstring, openssl
- **Database**: MySQL 5.7+ or MariaDB 10.2+
- **SSL Certificate**: Required for production webhook endpoints
- **Truevo Account**: Active Truevo merchant account with API credentials

## 🔧 Installation

### Method 1: ZIP Upload (Recommended)
1. Download the latest release ZIP file
2. Go to **Modules > Module Manager** in your PrestaShop admin
3. Click **"Upload a module"**
4. Select the ZIP file and upload
5. Click **"Install"** when the module appears
6. Configure your Truevo API credentials

### Method 2: Manual Installation
1. Extract the module files to `/modules/truevosubscriptions/`
2. Set proper file permissions (644 for files, 755 for directories)
3. Go to **Modules > Module Manager**
4. Search for "Truevo Subscriptions" and install
5. Configure your API credentials

### Method 3: Command Line
```bash
# Copy module to PrestaShop modules directory
cp -r truevosubscriptions /path/to/prestashop/modules/

# Set permissions
chmod -R 644 /path/to/prestashop/modules/truevosubscriptions/
find /path/to/prestashop/modules/truevosubscriptions/ -type d -exec chmod 755 {} \;

# Install via PrestaShop CLI (if available)
php bin/console prestashop:module install truevosubscriptions
```

## ⚙️ Configuration

### 1. Basic Setup
Navigate to **Modules > Module Manager > Truevo Subscriptions > Configure**

**Required Settings:**
- **API Key**: Your Truevo API key
- **API Secret**: Your Truevo API secret  
- **Merchant ID**: Your Truevo merchant identifier
- **Environment**: Sandbox (testing) or Live (production)
- **Webhook Secret**: Shared secret for webhook verification

### 2. Webhook Configuration
Copy the provided webhook URL and configure it in your Truevo dashboard:
```
https://yourdomain.com/module/truevosubscriptions/webhook
```

**Webhook Events to Enable:**
- `subscription.created`
- `subscription.activated`
- `subscription.cancelled`
- `subscription.paused`
- `subscription.resumed`
- `payment.succeeded`
- `payment.failed`

### 3. Advanced Settings
- **Create Order per Renewal**: Generate new PrestaShop orders for each renewal
- **Allow Mixed Cart**: Enable subscription + regular products in same cart
- **Customer Controls**: Allow customers to pause/cancel subscriptions
- **Retry Settings**: Configure payment retry attempts and intervals
- **Logging**: Enable webhook logging for debugging
- **Data Retention**: Set log retention period for GDPR compliance

## 📊 Usage Guide

### Creating Subscription Plans
1. Go to **Catalog > Subscription Plans**
2. Click **"Add New Plan"**
3. Configure plan details:
   - **Name**: Plan display name
   - **Price**: Subscription amount
   - **Billing Cycle**: Interval and frequency
   - **Trial Period**: Optional free trial days
   - **Status**: Active/Inactive

### Mapping Products to Plans
1. Edit any product in **Catalog > Products**
2. Scroll to **"Subscription Plans"** section
3. Select applicable subscription plans
4. Save product

### Managing Subscriptions
1. View all subscriptions in **Orders > Truevo Subscriptions**
2. Filter by status, customer, or date range
3. Perform actions: View, Pause, Resume, Cancel
4. View detailed subscription history and payments

### Customer Self-Service
Customers can manage subscriptions via:
- **My Account > My Subscriptions**
- View active subscriptions
- Pause/resume subscriptions (if enabled)
- Cancel subscriptions (if enabled)
- Download invoices

## 🔌 Hooks & Integration

The module integrates seamlessly with PrestaShop through these hooks:

- **paymentOptions**: Display Truevo payment option at checkout
- **paymentReturn**: Show subscription confirmation after payment
- **displayAdminOrder**: Show subscription info in admin order view
- **displayCustomerAccount**: Add subscription link to customer account
- **displayProductPriceBlock**: Show subscription pricing on products
- **actionFrontControllerSetMedia**: Load module CSS/JS assets
- **displayAdminProductsExtra**: Product-plan mapping interface
- **actionObjectProductUpdateAfter**: Save product-plan mappings
- **actionOrderStatusPostUpdate**: Handle order status changes
- **actionPaymentConfirmation**: Process subscription confirmations

## 🗄️ Database Schema

The module creates 7 database tables:

- **truevo_plan**: Subscription plan definitions
- **truevo_subscription**: Customer subscription records
- **truevo_customer_token**: Stored payment tokens
- **truevo_product_plan**: Product-to-plan mappings
- **truevo_log**: Webhook and system logs
- **truevo_transaction**: Payment transaction records
- **truevo_subscription_history**: Subscription status changes

## 🔒 Security Features

- **HMAC Signature Verification**: All webhooks verified with shared secret
- **CSRF Protection**: Forms protected against cross-site attacks
- **Input Sanitization**: All user inputs sanitized and validated
- **SQL Injection Prevention**: Parameterized queries throughout
- **XSS Protection**: Template variables properly escaped
- **Access Control**: Admin functions require proper permissions
- **Secure Logging**: No sensitive data logged

## 🧪 Testing

### Sandbox Testing
1. Set **Environment** to "Sandbox" in module configuration
2. Use Truevo test API credentials
3. Create test subscription plans
4. Process test payments with Truevo test cards
5. Verify webhooks in sandbox environment

### Production Checklist
- [ ] SSL certificate installed and valid
- [ ] Webhook URL accessible and responding
- [ ] Live API credentials configured
- [ ] Test subscription flow end-to-end
- [ ] Verify email notifications
- [ ] Test customer self-service features
- [ ] Confirm admin management functions

## 🐛 Troubleshooting

### Common Issues

**Module won't install:**
- Check PHP version and required extensions
- Verify file permissions
- Check PrestaShop error logs

**Webhooks not working:**
- Verify webhook URL is accessible externally
- Check HMAC signature configuration
- Enable webhook logging for debugging
- Ensure SSL certificate is valid

**Payment option not showing:**
- Verify API credentials are correct
- Check if products have subscription plans mapped
- Ensure module is active and configured
- Check currency compatibility

**Subscriptions not creating:**
- Check Truevo API connectivity
- Verify webhook endpoint is reachable
- Review system logs for errors
- Confirm database tables exist

### Debug Mode
Enable detailed logging by:
1. Set **Log Webhooks** to "Yes"
2. Check logs in **Advanced Parameters > Logs**
3. Review webhook logs in database
4. Monitor PHP error logs

### Support Resources
- Check PrestaShop system requirements
- Review Truevo API documentation
- Enable debug mode for detailed error messages
- Check module's built-in diagnostic tools

## 🔄 Updates & Maintenance

### Automatic Updates
The module supports automatic updates through PrestaShop's module manager when new versions are available.

### Manual Updates
1. Backup your database and files
2. Download the latest version
3. Replace module files (preserve configuration)
4. Run any database migrations if prompted
5. Clear PrestaShop cache

### Maintenance Tasks
- **Log Cleanup**: Automatic based on retention settings
- **Database Optimization**: Regular subscription status sync
- **Webhook Monitoring**: Verify webhook deliverability
- **Security Updates**: Keep module updated to latest version

## 🤝 Contributing

This is a commercial module. For feature requests or bug reports, please contact Truevo Integration support.

## 📝 License

This module is released under a Commercial License. See the LICENSE file for details.

## 🆘 Support

For technical support:
- **Documentation**: Check this README and inline help
- **Logs**: Enable debugging and check system logs  
- **Webhook Testing**: Use module's built-in diagnostic tools
- **API Issues**: Verify Truevo API credentials and connectivity

## 📈 Changelog

### Version 1.0.0 (Initial Release)
- Complete subscription lifecycle management
- Truevo HPP payment integration
- Admin management interface
- Customer self-service portal
- Webhook processing with HMAC verification
- Product-plan mapping system
- Multi-language and multi-currency support
- GDPR compliance features
- Comprehensive security measures
- PrestaShop 8.1+ and 9.x compatibility

---

**Built for PrestaShop merchants who need reliable subscription management with the security and flexibility of the Truevo payment platform.**