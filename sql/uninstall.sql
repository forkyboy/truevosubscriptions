-- Truevo Subscriptions Module Uninstall Schema
-- Removes all tables and data

-- Drop tables in reverse order due to foreign key constraints
DROP TABLE IF EXISTS `PREFIX_truevo_subscription_order`;
DROP TABLE IF EXISTS `PREFIX_truevo_product_plan`;
DROP TABLE IF EXISTS `PREFIX_truevo_webhook_log`;
DROP TABLE IF EXISTS `PREFIX_truevo_log`;
DROP TABLE IF EXISTS `PREFIX_truevo_customer_token`;
DROP TABLE IF EXISTS `PREFIX_truevo_subscription`;
DROP TABLE IF EXISTS `PREFIX_truevo_plan`;