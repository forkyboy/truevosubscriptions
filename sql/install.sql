-- Truevo Subscriptions Module Database Schema
-- Creates tables for subscription management

-- Table: truevo_plan (Subscription Plans)
CREATE TABLE IF NOT EXISTS `PREFIX_truevo_plan` (
  `id_plan` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` text,
  `amount` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `currency` varchar(3) NOT NULL DEFAULT 'ZAR',
  `interval_unit` enum('day','week','month','year') NOT NULL DEFAULT 'month',
  `interval_count` int(11) NOT NULL DEFAULT '1',
  `trial_period_days` int(11) DEFAULT '0',
  `setup_fee` decimal(20,6) DEFAULT '0.000000',
  `status` tinyint(1) NOT NULL DEFAULT '1',
  `max_cycles` int(11) DEFAULT NULL COMMENT 'NULL for unlimited',
  `date_add` datetime NOT NULL,
  `date_upd` datetime NOT NULL,
  PRIMARY KEY (`id_plan`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: truevo_subscription (Customer Subscriptions)
CREATE TABLE IF NOT EXISTS `PREFIX_truevo_subscription` (
  `id_truevo_subscription` int(11) NOT NULL AUTO_INCREMENT,
  `id_customer` int(11) NOT NULL,
  `id_order` int(11) NOT NULL,
  `id_plan` int(11) NOT NULL,
  `truevo_subscription_id` varchar(100) DEFAULT NULL COMMENT 'Truevo subscription ID',
  `truevo_customer_id` varchar(100) DEFAULT NULL,
  `status` enum('pending','active','paused','cancelled','expired','failed') NOT NULL DEFAULT 'pending',
  `amount` decimal(20,6) NOT NULL,
  `currency` varchar(3) NOT NULL,
  `start_date` datetime NOT NULL,
  `next_billing_date` datetime DEFAULT NULL,
  `end_date` datetime DEFAULT NULL,
  `trial_end_date` datetime DEFAULT NULL,
  `current_cycle` int(11) NOT NULL DEFAULT '0',
  `max_cycles` int(11) DEFAULT NULL,
  `retry_count` int(11) NOT NULL DEFAULT '0',
  `last_payment_date` datetime DEFAULT NULL,
  `last_payment_amount` decimal(20,6) DEFAULT NULL,
  `setup_fee_paid` tinyint(1) NOT NULL DEFAULT '0',
  `cancellation_reason` text,
  `cancelled_by` enum('customer','admin','system') DEFAULT NULL,
  `paused_until` datetime DEFAULT NULL,
  `metadata` text COMMENT 'JSON metadata',
  `date_add` datetime NOT NULL,
  `date_upd` datetime NOT NULL,
  PRIMARY KEY (`id_truevo_subscription`),
  UNIQUE KEY `truevo_subscription_id` (`truevo_subscription_id`),
  KEY `id_customer` (`id_customer`),
  KEY `id_order` (`id_order`),
  KEY `id_plan` (`id_plan`),
  KEY `status` (`status`),
  KEY `next_billing_date` (`next_billing_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: truevo_customer_token (Payment Tokens)
CREATE TABLE IF NOT EXISTS `PREFIX_truevo_customer_token` (
  `id_customer_token` int(11) NOT NULL AUTO_INCREMENT,
  `id_customer` int(11) NOT NULL,
  `truevo_token_id` varchar(100) NOT NULL,
  `token_type` varchar(50) NOT NULL DEFAULT 'card',
  `masked_card` varchar(50) DEFAULT NULL,
  `card_brand` varchar(20) DEFAULT NULL,
  `card_last_four` varchar(4) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `status` enum('active','expired','invalid') NOT NULL DEFAULT 'active',
  `date_add` datetime NOT NULL,
  `date_upd` datetime NOT NULL,
  PRIMARY KEY (`id_customer_token`),
  UNIQUE KEY `truevo_token_id` (`truevo_token_id`),
  KEY `id_customer` (`id_customer`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: truevo_product_plan (Product-Plan Mapping)
CREATE TABLE IF NOT EXISTS `PREFIX_truevo_product_plan` (
  `id_product_plan` int(11) NOT NULL AUTO_INCREMENT,
  `id_product` int(11) NOT NULL,
  `id_product_attribute` int(11) NOT NULL DEFAULT '0',
  `id_plan` int(11) NOT NULL,
  `date_add` datetime NOT NULL,
  PRIMARY KEY (`id_product_plan`),
  UNIQUE KEY `product_attribute_plan` (`id_product`, `id_product_attribute`, `id_plan`),
  KEY `id_product` (`id_product`),
  KEY `id_plan` (`id_plan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: truevo_subscription_order (Renewal Orders)
CREATE TABLE IF NOT EXISTS `PREFIX_truevo_subscription_order` (
  `id_subscription_order` int(11) NOT NULL AUTO_INCREMENT,
  `id_truevo_subscription` int(11) NOT NULL,
  `id_order` int(11) NOT NULL,
  `cycle_number` int(11) NOT NULL,
  `amount` decimal(20,6) NOT NULL,
  `status` enum('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `truevo_payment_id` varchar(100) DEFAULT NULL,
  `payment_date` datetime DEFAULT NULL,
  `failure_reason` text,
  `date_add` datetime NOT NULL,
  PRIMARY KEY (`id_subscription_order`),
  KEY `id_truevo_subscription` (`id_truevo_subscription`),
  KEY `id_order` (`id_order`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: truevo_webhook_log (Webhook Logging)
CREATE TABLE IF NOT EXISTS `PREFIX_truevo_webhook_log` (
  `id_webhook_log` int(11) NOT NULL AUTO_INCREMENT,
  `webhook_id` varchar(100) DEFAULT NULL,
  `event_type` varchar(100) NOT NULL,
  `payload` longtext NOT NULL,
  `headers` text,
  `signature` varchar(255) DEFAULT NULL,
  `verified` tinyint(1) NOT NULL DEFAULT '0',
  `processed` tinyint(1) NOT NULL DEFAULT '0',
  `processing_result` text,
  `error_message` text,
  `ip_address` varchar(45) DEFAULT NULL,
  `date_add` datetime NOT NULL,
  PRIMARY KEY (`id_webhook_log`),
  KEY `event_type` (`event_type`),
  KEY `processed` (`processed`),
  KEY `verified` (`verified`),
  KEY `date_add` (`date_add`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: truevo_log (General Logging)
CREATE TABLE IF NOT EXISTS `PREFIX_truevo_log` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `level` enum('debug','info','warning','error','critical') NOT NULL DEFAULT 'info',
  `message` text NOT NULL,
  `context` text COMMENT 'JSON context data',
  `id_subscription` int(11) DEFAULT NULL,
  `id_customer` int(11) DEFAULT NULL,
  `date_add` datetime NOT NULL,
  PRIMARY KEY (`id_log`),
  KEY `level` (`level`),
  KEY `id_subscription` (`id_subscription`),
  KEY `date_add` (`date_add`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key constraints
ALTER TABLE `PREFIX_truevo_subscription` 
ADD CONSTRAINT `fk_truevo_subscription_plan` FOREIGN KEY (`id_plan`) REFERENCES `PREFIX_truevo_plan` (`id_plan`) ON DELETE CASCADE;

ALTER TABLE `PREFIX_truevo_product_plan` 
ADD CONSTRAINT `fk_truevo_product_plan_plan` FOREIGN KEY (`id_plan`) REFERENCES `PREFIX_truevo_plan` (`id_plan`) ON DELETE CASCADE;

ALTER TABLE `PREFIX_truevo_subscription_order` 
ADD CONSTRAINT `fk_truevo_subscription_order_subscription` FOREIGN KEY (`id_truevo_subscription`) REFERENCES `PREFIX_truevo_subscription` (`id_truevo_subscription`) ON DELETE CASCADE;