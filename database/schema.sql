-- Ideafluxstudio_crm v2.0 — Complete Database Schema
-- Compatible with MySQL 8.0+ / MariaDB 10.6+

CREATE DATABASE IF NOT EXISTS `ybt_management`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `ybt_management`;

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Businesses (multi-business isolation via business_id)
CREATE TABLE IF NOT EXISTS `businesses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(180) NOT NULL,
  `legal_name` VARCHAR(180) NULL,
  `owner_name` VARCHAR(150) NULL,
  `business_type` VARCHAR(80) NULL,
  `industry` VARCHAR(100) NULL,
  `registration_number` VARCHAR(100) NULL,
  `establishment_date` DATE NULL,
  `logo_path` VARCHAR(255) NULL,
  `tagline` VARCHAR(255) NULL,
  `website` VARCHAR(255) NULL,
  `description` TEXT NULL,
  `email` VARCHAR(180) NULL,
  `alt_email` VARCHAR(180) NULL,
  `phone` VARCHAR(40) NULL,
  `alt_phone` VARCHAR(40) NULL,
  `whatsapp` VARCHAR(40) NULL,
  `landline` VARCHAR(40) NULL,
  `support_contact` VARCHAR(120) NULL,
  `address_line1` VARCHAR(255) NULL,
  `address_line2` VARCHAR(255) NULL,
  `landmark` VARCHAR(150) NULL,
  `city` VARCHAR(100) NULL,
  `district` VARCHAR(100) NULL,
  `state` VARCHAR(100) NULL,
  `postal_code` VARCHAR(30) NULL,
  `country` VARCHAR(100) NOT NULL DEFAULT 'India',
  `gst_status` ENUM('registered','unregistered','composition') NOT NULL DEFAULT 'registered',
  `gstin` VARCHAR(25) NULL,
  `pan` VARCHAR(20) NULL,
  `tax_registration_type` VARCHAR(80) NULL,
  `place_of_business` VARCHAR(100) NULL,
  `bank_name` VARCHAR(150) NULL,
  `bank_account_holder` VARCHAR(150) NULL,
  `bank_account_number` VARCHAR(60) NULL,
  `bank_ifsc` VARCHAR(30) NULL,
  `bank_branch` VARCHAR(120) NULL,
  `upi_id` VARCHAR(120) NULL,
  `payment_instructions` TEXT NULL,
  `is_demo_mode` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Users
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(180) NOT NULL,
  `phone` VARCHAR(40) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role_slug` ENUM('owner','manager') NOT NULL DEFAULT 'manager',
  `job_title` VARCHAR(100) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `last_login_at` DATETIME NULL,
  `last_login_ip` VARCHAR(64) NULL,
  `password_changed_at` DATETIME NULL,
  `remember_token_hash` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_users_email` (`email`),
  KEY `idx_users_business` (`business_id`),
  CONSTRAINT `fk_users_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Roles
CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(50) NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Permissions
CREATE TABLE IF NOT EXISTS `permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(80) NOT NULL,
  `group_name` VARCHAR(80) NOT NULL,
  `label` VARCHAR(150) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_permissions_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Role Permissions
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. User Roles
CREATE TABLE IF NOT EXISTS `user_roles` (
  `user_id` INT UNSIGNED NOT NULL,
  `role_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`user_id`, `role_id`),
  CONSTRAINT `fk_ur_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ur_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. User-level Permission Overrides (individual Manager permissions controlled by Owner)
CREATE TABLE IF NOT EXISTS `user_permissions` (
  `user_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  `granted` TINYINT(1) NOT NULL DEFAULT 1,
  `granted_by` INT UNSIGNED NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `permission_id`),
  CONSTRAINT `fk_up_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_up_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. User Preferences
CREATE TABLE IF NOT EXISTS `user_preferences` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `pref_key` VARCHAR(80) NOT NULL,
  `pref_value` LONGTEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_pref` (`user_id`, `pref_key`),
  CONSTRAINT `fk_upref_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Business Settings
CREATE TABLE IF NOT EXISTS `business_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `category` VARCHAR(60) NOT NULL,
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` LONGTEXT NULL,
  `updated_by` INT UNSIGNED NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_biz_setting` (`business_id`, `category`, `setting_key`),
  CONSTRAINT `fk_bset_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Sessions & Login Security
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_token_hash` VARCHAR(128) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `business_id` INT UNSIGNED NOT NULL,
  `ip_address` VARCHAR(64) NULL,
  `user_agent` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_activity_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sess_hash` (`session_token_hash`),
  KEY `idx_sess_user` (`user_id`),
  CONSTRAINT `fk_sess_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(180) NOT NULL,
  `ip_address` VARCHAR(64) NOT NULL,
  `succeeded` TINYINT(1) NOT NULL DEFAULT 0,
  `reason` VARCHAR(100) NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_la_email_time` (`email`, `attempted_at`),
  KEY `idx_la_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `token_hash` VARCHAR(128) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_prt_hash` (`token_hash`),
  KEY `idx_prt_user` (`user_id`),
  CONSTRAINT `fk_prt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Customers
CREATE TABLE IF NOT EXISTS `customers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `customer_type` ENUM('individual','business') NOT NULL DEFAULT 'business',
  `full_name` VARCHAR(150) NOT NULL,
  `company_name` VARCHAR(180) NULL,
  `primary_contact` VARCHAR(150) NULL,
  `email` VARCHAR(180) NULL,
  `mobile` VARCHAR(40) NULL,
  `alt_phone` VARCHAR(40) NULL,
  `billing_address` TEXT NULL,
  `shipping_address` TEXT NULL,
  `city` VARCHAR(100) NULL,
  `state` VARCHAR(100) NULL,
  `postal_code` VARCHAR(30) NULL,
  `country` VARCHAR(100) NOT NULL DEFAULT 'India',
  `gstin` VARCHAR(25) NULL,
  `pan` VARCHAR(20) NULL,
  `category` VARCHAR(80) NULL,
  `tags` VARCHAR(255) NULL,
  `notes` TEXT NULL,
  `custom_fields_json` LONGTEXT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cust_biz` (`business_id`, `archived_at`),
  KEY `idx_cust_email` (`business_id`, `email`),
  KEY `idx_cust_mobile` (`business_id`, `mobile`),
  KEY `idx_cust_demo` (`business_id`, `is_demo`),
  CONSTRAINT `fk_cust_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Leads
CREATE TABLE IF NOT EXISTS `leads` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `contact_name` VARCHAR(150) NOT NULL,
  `company_name` VARCHAR(180) NULL,
  `email` VARCHAR(180) NULL,
  `phone` VARCHAR(40) NULL,
  `source` VARCHAR(80) NULL,
  `stage` VARCHAR(50) NOT NULL DEFAULT 'new',
  `status` ENUM('open','won','lost') NOT NULL DEFAULT 'open',
  `deal_value` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `expected_close_date` DATE NULL,
  `follow_up_date` DATE NULL,
  `assigned_to` INT UNSIGNED NULL,
  `converted_customer_id` INT UNSIGNED NULL,
  `lost_reason` VARCHAR(255) NULL,
  `notes` TEXT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_leads_biz_stage` (`business_id`, `stage`, `archived_at`),
  KEY `idx_leads_assigned` (`assigned_to`),
  CONSTRAINT `fk_leads_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_leads_cust` FOREIGN KEY (`converted_customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Products & Services
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `item_type` ENUM('product','service') NOT NULL DEFAULT 'service',
  `name` VARCHAR(180) NOT NULL,
  `sku` VARCHAR(60) NULL,
  `hsn_sac` VARCHAR(25) NULL,
  `category` VARCHAR(100) NULL,
  `description` TEXT NULL,
  `unit` VARCHAR(40) NOT NULL DEFAULT 'Unit',
  `selling_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `cost_price` DECIMAL(14,2) NULL,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 18.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_prod_biz` (`business_id`, `archived_at`),
  CONSTRAINT `fk_prod_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Tasks & Reminders
CREATE TABLE IF NOT EXISTS `tasks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT NULL,
  `priority` ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `status` ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  `due_date` DATE NULL,
  `reminder_at` DATETIME NULL,
  `completed_at` DATETIME NULL,
  `assigned_to` INT UNSIGNED NULL,
  `customer_id` INT UNSIGNED NULL,
  `lead_id` INT UNSIGNED NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tasks_biz_status` (`business_id`, `status`, `due_date`),
  CONSTRAINT `fk_tasks_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tasks_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tasks_lead` FOREIGN KEY (`lead_id`) REFERENCES `leads` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Quotations
CREATE TABLE IF NOT EXISTS `quotations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `quotation_number` VARCHAR(60) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `quotation_date` DATE NOT NULL,
  `valid_until` DATE NULL,
  `tax_mode` ENUM('gst_intra','gst_inter','non_gst') NOT NULL DEFAULT 'gst_intra',
  `place_of_supply` VARCHAR(100) NULL,
  `currency_code` VARCHAR(10) NOT NULL DEFAULT 'INR',
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `discount_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `taxable_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `cgst_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `sgst_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `igst_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `grand_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('draft','sent','accepted','rejected','expired','converted') NOT NULL DEFAULT 'draft',
  `converted_invoice_id` INT UNSIGNED NULL,
  `notes` TEXT NULL,
  `terms` TEXT NULL,
  `business_snapshot_json` LONGTEXT NULL,
  `customer_snapshot_json` LONGTEXT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_quote_num` (`business_id`, `quotation_number`),
  KEY `idx_quote_cust` (`customer_id`),
  CONSTRAINT `fk_quote_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_quote_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Quotation Items
CREATE TABLE IF NOT EXISTS `quotation_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `quotation_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NULL,
  `item_name` VARCHAR(200) NOT NULL,
  `description` TEXT NULL,
  `hsn_sac` VARCHAR(25) NULL,
  `quantity` DECIMAL(12,3) NOT NULL DEFAULT 1.000,
  `unit` VARCHAR(40) NOT NULL DEFAULT 'Unit',
  `unit_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `discount_percent` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `discount_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `taxable_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `cgst_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `sgst_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `igst_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `line_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_qi_quote` (`quotation_id`),
  CONSTRAINT `fk_qi_quote` FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Invoices
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `invoice_number` VARCHAR(60) NOT NULL,
  `invoice_type` ENUM('standard','gst','non_gst','proforma','credit_note') NOT NULL DEFAULT 'gst',
  `tax_mode` ENUM('gst_intra','gst_inter','non_gst') NOT NULL DEFAULT 'gst_intra',
  `customer_id` INT UNSIGNED NOT NULL,
  `quotation_id` INT UNSIGNED NULL,
  `parent_invoice_id` INT UNSIGNED NULL,
  `invoice_date` DATE NOT NULL,
  `due_date` DATE NULL,
  `place_of_supply` VARCHAR(100) NULL,
  `currency_code` VARCHAR(10) NOT NULL DEFAULT 'INR',
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `discount_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `taxable_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `cgst_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `sgst_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `igst_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `round_off` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `grand_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `amount_paid` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `credit_applied` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `balance_due` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('draft','issued','partial','paid','overdue','void') NOT NULL DEFAULT 'draft',
  `issued_at` DATETIME NULL,
  `voided_at` DATETIME NULL,
  `void_reason` VARCHAR(255) NULL,
  `payment_terms` TEXT NULL,
  `notes` TEXT NULL,
  `footer_text` TEXT NULL,
  `business_snapshot_json` LONGTEXT NULL,
  `customer_snapshot_json` LONGTEXT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_inv_num` (`business_id`, `invoice_number`),
  KEY `idx_inv_biz_status` (`business_id`, `status`, `invoice_date`),
  KEY `idx_inv_cust` (`customer_id`),
  KEY `idx_inv_due` (`business_id`, `due_date`, `balance_due`),
  CONSTRAINT `fk_inv_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inv_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Invoice Items
CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NULL,
  `item_name` VARCHAR(200) NOT NULL,
  `description` TEXT NULL,
  `hsn_sac` VARCHAR(25) NULL,
  `quantity` DECIMAL(12,3) NOT NULL DEFAULT 1.000,
  `unit` VARCHAR(40) NOT NULL DEFAULT 'Unit',
  `unit_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `discount_percent` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `discount_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `taxable_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `cgst_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `sgst_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `igst_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `line_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_ii_inv` (`invoice_id`),
  CONSTRAINT `fk_ii_inv` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Payments
CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `payment_number` VARCHAR(60) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `allocated_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `method` ENUM('cash','bank_transfer','upi','card','cheque','other') NOT NULL DEFAULT 'bank_transfer',
  `reference_number` VARCHAR(120) NULL,
  `notes` TEXT NULL,
  `status` ENUM('recorded','reversed') NOT NULL DEFAULT 'recorded',
  `reversed_at` DATETIME NULL,
  `reversed_by` INT UNSIGNED NULL,
  `reversal_reason` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(100) NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pay_num` (`business_id`, `payment_number`),
  UNIQUE KEY `uniq_pay_idem` (`business_id`, `idempotency_key`),
  KEY `idx_pay_biz_date` (`business_id`, `payment_date`, `status`),
  KEY `idx_pay_cust` (`customer_id`),
  CONSTRAINT `fk_pay_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pay_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Payment Allocations
CREATE TABLE IF NOT EXISTS `payment_allocations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id` INT UNSIGNED NOT NULL,
  `invoice_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pa_pay` (`payment_id`),
  KEY `idx_pa_inv` (`invoice_id`),
  CONSTRAINT `fk_pa_pay` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pa_inv` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. Expense Categories
CREATE TABLE IF NOT EXISTS `expense_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `color` VARCHAR(20) NOT NULL DEFAULT '#0EA5E9',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_expcat_name` (`business_id`, `name`),
  CONSTRAINT `fk_expcat_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. Expenses
CREATE TABLE IF NOT EXISTS `expenses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NULL,
  `expense_date` DATE NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `vendor` VARCHAR(150) NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `method` ENUM('cash','bank_transfer','upi','card','cheque','other') NOT NULL DEFAULT 'bank_transfer',
  `reference_number` VARCHAR(120) NULL,
  `receipt_file_id` INT UNSIGNED NULL,
  `notes` TEXT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_exp_biz_date` (`business_id`, `expense_date`, `archived_at`),
  CONSTRAINT `fk_exp_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_exp_cat` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. Files
CREATE TABLE IF NOT EXISTS `files` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `category` ENUM('upload','receipt','logo','invoice_pdf','export','backup') NOT NULL DEFAULT 'upload',
  `original_name` VARCHAR(255) NOT NULL,
  `stored_name` VARCHAR(255) NOT NULL,
  `relative_path` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(120) NOT NULL,
  `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `checksum_sha256` VARCHAR(64) NULL,
  `uploaded_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_files_biz` (`business_id`, `category`),
  CONSTRAINT `fk_files_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. Notifications
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `type` VARCHAR(50) NOT NULL DEFAULT 'info',
  `title` VARCHAR(180) NOT NULL,
  `message` TEXT NULL,
  `link_url` VARCHAR(255) NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `read_at` DATETIME NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user` (`business_id`, `user_id`, `is_read`),
  CONSTRAINT `fk_notif_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 25. Activity Logs (Audit Trail)
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `action` VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(60) NULL,
  `entity_id` INT UNSIGNED NULL,
  `summary` VARCHAR(255) NOT NULL,
  `details_json` LONGTEXT NULL,
  `ip_address` VARCHAR(64) NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_act_biz_time` (`business_id`, `created_at`),
  KEY `idx_act_entity` (`entity_type`, `entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26. Backup Records
CREATE TABLE IF NOT EXISTS `backup_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `backup_type` ENUM('full','database','files','invoices','recovery') NOT NULL DEFAULT 'full',
  `filename` VARCHAR(255) NOT NULL,
  `relative_path` VARCHAR(255) NOT NULL,
  `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `checksum_sha256` VARCHAR(64) NOT NULL,
  `schema_version` VARCHAR(30) NOT NULL,
  `summary_json` LONGTEXT NULL,
  `status` ENUM('completed','failed','restored') NOT NULL DEFAULT 'completed',
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bkp_biz` (`business_id`, `created_at`),
  CONSTRAINT `fk_bkp_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 27. Schema Migrations
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version` VARCHAR(50) NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `php_sessions` (
  `id` VARCHAR(128) NOT NULL,
  `data` MEDIUMTEXT NOT NULL,
  `updated_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ps_upd` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 28. Idempotency Keys
CREATE TABLE IF NOT EXISTS `idempotency_keys` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `idem_key` VARCHAR(120) NOT NULL,
  `scope` VARCHAR(60) NOT NULL,
  `response_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_idem` (`business_id`, `scope`, `idem_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- AI ASSISTANT TABLES (PRD Section 30.2)
-- ============================================================

-- 29. AI Provider Configs (API key strictly encrypted with AES-256-GCM)
CREATE TABLE IF NOT EXISTS `ai_provider_configs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `provider_type` ENUM('openai','openrouter','anthropic','gemini','custom') NOT NULL,
  `display_name` VARCHAR(120) NOT NULL,
  `base_url` VARCHAR(255) NOT NULL,
  `api_key_encrypted` TEXT NULL,
  `api_key_last4` VARCHAR(10) NULL,
  `model_id` VARCHAR(150) NOT NULL,
  `org_project_id` VARCHAR(120) NULL,
  `custom_headers_json` TEXT NULL,
  `protocol` ENUM('openai_chat','anthropic_messages','gemini_generate') NOT NULL DEFAULT 'openai_chat',
  `connect_timeout` INT NOT NULL DEFAULT 10,
  `request_timeout` INT NOT NULL DEFAULT 45,
  `max_tokens` INT NOT NULL DEFAULT 1500,
  `temperature` DECIMAL(3,2) NULL DEFAULT 0.20,
  `top_p` DECIMAL(3,2) NULL,
  `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `last_test_status` VARCHAR(40) NULL,
  `last_test_message` VARCHAR(255) NULL,
  `last_tested_at` DATETIME NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiprov_biz` (`business_id`, `is_enabled`),
  CONSTRAINT `fk_aiprov_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 30. AI Access Policies
CREATE TABLE IF NOT EXISTS `ai_access_policies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `ai_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `allow_local_engine` TINYINT(1) NOT NULL DEFAULT 1,
  `allow_managers` TINYINT(1) NOT NULL DEFAULT 1,
  `allowed_modules_json` TEXT NOT NULL,
  `allow_financial_data` TINYINT(1) NOT NULL DEFAULT 1,
  `mask_sensitive_fields` TINYINT(1) NOT NULL DEFAULT 1,
  `allow_action_proposals` TINYINT(1) NOT NULL DEFAULT 1,
  `allow_bulk_proposals` TINYINT(1) NOT NULL DEFAULT 0,
  `memory_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `conversation_history_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `user_pref_memory_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `business_memory_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `retention_days` INT NOT NULL DEFAULT 90,
  `daily_request_limit_per_user` INT NOT NULL DEFAULT 100,
  `max_result_rows` INT NOT NULL DEFAULT 50,
  `updated_by` INT UNSIGNED NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_aipol_biz` (`business_id`),
  CONSTRAINT `fk_aipol_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 31. AI Conversations
CREATE TABLE IF NOT EXISTS `ai_conversations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(180) NOT NULL DEFAULT 'New Conversation',
  `summary` TEXT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiconv_user` (`business_id`, `user_id`, `updated_at`),
  CONSTRAINT `fk_aiconv_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 32. AI Messages
CREATE TABLE IF NOT EXISTS `ai_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` INT UNSIGNED NOT NULL,
  `business_id` INT UNSIGNED NOT NULL,
  `role` ENUM('user','assistant','system') NOT NULL,
  `content` LONGTEXT NOT NULL,
  `payload_json` LONGTEXT NULL,
  `provider_label` VARCHAR(120) NULL,
  `model_label` VARCHAR(150) NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aimsg_conv` (`conversation_id`, `created_at`),
  CONSTRAINT `fk_aimsg_conv` FOREIGN KEY (`conversation_id`) REFERENCES `ai_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 33. AI Memory Entries
CREATE TABLE IF NOT EXISTS `ai_memory_entries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `memory_type` ENUM('user_preference','business_context','conversation_summary') NOT NULL,
  `memory_key` VARCHAR(120) NOT NULL,
  `memory_value` TEXT NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aimem_biz` (`business_id`, `memory_type`, `user_id`),
  CONSTRAINT `fk_aimem_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 34. AI Prompt Versions
CREATE TABLE IF NOT EXISTS `ai_prompt_versions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `version_number` INT UNSIGNED NOT NULL,
  `assistant_role` VARCHAR(150) NOT NULL DEFAULT 'Digital Business Manager',
  `tone` VARCHAR(60) NOT NULL DEFAULT 'concise_professional',
  `language` VARCHAR(60) NOT NULL DEFAULT 'English',
  `system_prompt` LONGTEXT NOT NULL,
  `business_instructions` TEXT NULL,
  `reporting_conventions` TEXT NULL,
  `formatting_preferences` TEXT NULL,
  `custom_instructions` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 0,
  `edited_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiprompt_biz` (`business_id`, `version_number`),
  CONSTRAINT `fk_aiprompt_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 35. AI Action Proposals
CREATE TABLE IF NOT EXISTS `ai_action_proposals` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `conversation_id` INT UNSIGNED NULL,
  `requested_by` INT UNSIGNED NOT NULL,
  `action_type` VARCHAR(80) NOT NULL,
  `target_entity` VARCHAR(60) NOT NULL,
  `target_id` INT UNSIGNED NULL,
  `affected_count` INT UNSIGNED NOT NULL DEFAULT 1,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT NULL,
  `current_values_json` LONGTEXT NULL,
  `proposed_values_json` LONGTEXT NOT NULL,
  `consequences` TEXT NULL,
  `risk_level` ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  `approval_token_hash` VARCHAR(128) NOT NULL,
  `target_state_hash` VARCHAR(64) NULL,
  `expires_at` DATETIME NOT NULL,
  `status` ENUM('pending','approved','executed','rejected','cancelled','expired','failed') NOT NULL DEFAULT 'pending',
  `result_json` LONGTEXT NULL,
  `decided_by` INT UNSIGNED NULL,
  `decided_at` DATETIME NULL,
  `decision_note` VARCHAR(255) NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_proposal_token` (`approval_token_hash`),
  KEY `idx_prop_biz_status` (`business_id`, `status`, `created_at`),
  CONSTRAINT `fk_prop_biz` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 36. AI Approval Events
CREATE TABLE IF NOT EXISTS `ai_approval_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `proposal_id` INT UNSIGNED NOT NULL,
  `business_id` INT UNSIGNED NOT NULL,
  `actor_id` INT UNSIGNED NULL,
  `event_type` ENUM('created','approved','rejected','cancelled','executed','failed','expired') NOT NULL,
  `note` TEXT NULL,
  `ip_address` VARCHAR(64) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_appevt_prop` (`proposal_id`),
  CONSTRAINT `fk_appevt_prop` FOREIGN KEY (`proposal_id`) REFERENCES `ai_action_proposals` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 37. AI Usage Logs
CREATE TABLE IF NOT EXISTS `ai_usage_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `business_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `provider_type` VARCHAR(40) NOT NULL,
  `model_id` VARCHAR(150) NOT NULL,
  `tool_name` VARCHAR(80) NULL,
  `request_kind` ENUM('chat','tool','connection_test','sandbox') NOT NULL DEFAULT 'chat',
  `prompt_tokens` INT NULL,
  `completion_tokens` INT NULL,
  `total_tokens` INT NULL,
  `is_estimated` TINYINT(1) NOT NULL DEFAULT 0,
  `latency_ms` INT NULL,
  `status` ENUM('ok','error','denied') NOT NULL DEFAULT 'ok',
  `error_code` VARCHAR(80) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiuse_biz_time` (`business_id`, `created_at`),
  KEY `idx_aiuse_user_time` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

INSERT IGNORE INTO `schema_migrations` (`version`, `description`)
VALUES ('2.0.0', 'Initial Ideafluxstudio_crm v2.0 schema with CRM, Billing, Analytics, Backup, and AI Assistant');
