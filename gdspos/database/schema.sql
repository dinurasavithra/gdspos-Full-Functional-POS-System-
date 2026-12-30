-- =====================================================================
-- OmniPOS - Multi-Branch, Multi-Language (EN/SI/TA), Multi-Category POS
-- Database Schema & Initial Seed Data (MySQL / MariaDB, utf8mb4)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `omnipos_pro`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `omnipos_pro`;

SET FOREIGN_KEY_CHECKS = 0;

-- 1. System Settings
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Branches
CREATE TABLE IF NOT EXISTS `branches` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(30) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `category_override` VARCHAR(60) NULL,
  `address` TEXT NULL,
  `phone` VARCHAR(50) NULL,
  `email` VARCHAR(120) NULL,
  `manager_name` VARCHAR(120) NULL,
  `tax_rate_override` DECIMAL(6,2) NULL,
  `is_main` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Roles & Permissions
CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(50) NOT NULL UNIQUE,
  `description` VARCHAR(255) NULL,
  `permissions_json` TEXT NOT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Users
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `branch_id` INT UNSIGNED NULL,
  `role_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `username` VARCHAR(60) NOT NULL UNIQUE,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `phone` VARCHAR(50) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `preferred_lang` ENUM('en','si','ta') NOT NULL DEFAULT 'en',
  `preferred_theme` ENUM('light','dark') NOT NULL DEFAULT 'light',
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `last_login` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_users_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Categories
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `name_si` VARCHAR(150) NULL,
  `name_ta` VARCHAR(150) NULL,
  `shop_type` VARCHAR(60) NOT NULL DEFAULT 'general',
  `description` TEXT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Brands
CREATE TABLE IF NOT EXISTS `brands` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `description` TEXT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Units (Multi-unit support)
CREATE TABLE IF NOT EXISTS `units` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(60) NOT NULL,
  `short_name` VARCHAR(20) NOT NULL,
  `allow_decimal` TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Products
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `sku` VARCHAR(60) NOT NULL UNIQUE,
  `barcode` VARCHAR(80) NULL,
  `name` VARCHAR(200) NOT NULL,
  `name_si` VARCHAR(200) NULL,
  `name_ta` VARCHAR(200) NULL,
  `category_id` INT UNSIGNED NULL,
  `brand_id` INT UNSIGNED NULL,
  `unit_id` INT UNSIGNED NULL,
  `secondary_unit_id` INT UNSIGNED NULL,
  `conversion_factor` DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
  `cost_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `selling_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `wholesale_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_rate` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `tax_included` TINYINT(1) NOT NULL DEFAULT 0,
  `reorder_level` DECIMAL(12,2) NOT NULL DEFAULT 10.00,
  `image` VARCHAR(255) NULL,
  `description` TEXT NULL,
  `has_expiry` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_products_barcode` (`barcode`),
  INDEX `idx_products_name` (`name`),
  CONSTRAINT `fk_products_cat` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_unit` FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_sec_unit` FOREIGN KEY (`secondary_unit_id`) REFERENCES `units`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Branch-wise Stock Balance
CREATE TABLE IF NOT EXISTS `product_branch_stock` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `branch_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `damaged_qty` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `expired_qty` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_prod_branch` (`product_id`, `branch_id`),
  CONSTRAINT `fk_pbs_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pbs_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Stock History / Movements
CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `branch_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `type` ENUM('in','out','adjustment','transfer_in','transfer_out','sale','sale_return','purchase','purchase_return','damaged','expired','verification') NOT NULL,
  `quantity_change` DECIMAL(14,3) NOT NULL,
  `before_qty` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `after_qty` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `reference_type` VARCHAR(40) NULL,
  `reference_id` INT UNSIGNED NULL,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_sm_branch_date` (`branch_id`, `created_at`),
  INDEX `idx_sm_product` (`product_id`),
  CONSTRAINT `fk_sm_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sm_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sm_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Inter-Branch Stock Transfers
CREATE TABLE IF NOT EXISTS `stock_transfers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `transfer_no` VARCHAR(50) NOT NULL UNIQUE,
  `from_branch_id` INT UNSIGNED NOT NULL,
  `to_branch_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `status` ENUM('pending','completed','cancelled') NOT NULL DEFAULT 'completed',
  `notes` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `completed_at` DATETIME NULL,
  CONSTRAINT `fk_st_from` FOREIGN KEY (`from_branch_id`) REFERENCES `branches`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_st_to` FOREIGN KEY (`to_branch_id`) REFERENCES `branches`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_st_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stock_transfer_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `transfer_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(14,3) NOT NULL,
  `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  CONSTRAINT `fk_sti_transfer` FOREIGN KEY (`transfer_id`) REFERENCES `stock_transfers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sti_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Physical Stock Verification
CREATE TABLE IF NOT EXISTS `stock_verifications` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `verify_no` VARCHAR(50) NOT NULL UNIQUE,
  `branch_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `notes` TEXT NULL,
  `total_variance` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_sv_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sv_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stock_verification_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `verification_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `system_qty` DECIMAL(14,3) NOT NULL,
  `physical_qty` DECIMAL(14,3) NOT NULL,
  `variance` DECIMAL(14,3) NOT NULL,
  CONSTRAINT `fk_svi_ver` FOREIGN KEY (`verification_id`) REFERENCES `stock_verifications`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_svi_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Customers
CREATE TABLE IF NOT EXISTS `customers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(40) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(50) NULL,
  `email` VARCHAR(150) NULL,
  `address` TEXT NULL,
  `discount_percent` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `loyalty_points` INT NOT NULL DEFAULT 0,
  `credit_limit` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `outstanding_balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `customer_id` INT UNSIGNED NOT NULL,
  `branch_id` INT UNSIGNED NULL,
  `user_id` INT UNSIGNED NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'cash',
  `reference_no` VARCHAR(80) NULL,
  `notes` TEXT NULL,
  `paid_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_cp_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cp_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Suppliers
CREATE TABLE IF NOT EXISTS `suppliers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(40) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `company_name` VARCHAR(150) NULL,
  `phone` VARCHAR(50) NULL,
  `email` VARCHAR(150) NULL,
  `address` TEXT NULL,
  `tax_no` VARCHAR(80) NULL,
  `outstanding_balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Sales
CREATE TABLE IF NOT EXISTS `sales` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `invoice_no` VARCHAR(50) NOT NULL UNIQUE,
  `branch_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED NULL,
  `user_id` INT UNSIGNED NULL,
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `discount_type` ENUM('fixed','percent') NOT NULL DEFAULT 'fixed',
  `discount_value` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `discount_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_rate` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `loyalty_redeemed_points` INT NOT NULL DEFAULT 0,
  `loyalty_discount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `due_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `change_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'cash',
  `payment_details_json` TEXT NULL,
  `loyalty_earned_points` INT NOT NULL DEFAULT 0,
  `status` ENUM('completed','held','cancelled','returned','partial_return') NOT NULL DEFAULT 'completed',
  `hold_name` VARCHAR(120) NULL,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_sales_branch_date` (`branch_id`, `created_at`),
  INDEX `idx_sales_status` (`status`),
  CONSTRAINT `fk_sales_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sales_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sales_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sale_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `sale_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NULL,
  `product_name` VARCHAR(200) NOT NULL,
  `sku` VARCHAR(60) NULL,
  `unit_name` VARCHAR(30) NULL,
  `quantity` DECIMAL(14,3) NOT NULL DEFAULT 1.000,
  `returned_qty` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `unit_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `cost_price` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `discount_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `line_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  CONSTRAINT `fk_si_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_si_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Sales Returns & Refunds
CREATE TABLE IF NOT EXISTS `sale_returns` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `return_no` VARCHAR(50) NOT NULL UNIQUE,
  `sale_id` INT UNSIGNED NOT NULL,
  `branch_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED NULL,
  `user_id` INT UNSIGNED NULL,
  `total_refund` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `refund_method` VARCHAR(40) NOT NULL DEFAULT 'cash',
  `reason` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_sr_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sr_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sr_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sale_return_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `return_id` INT UNSIGNED NOT NULL,
  `sale_item_id` INT UNSIGNED NULL,
  `product_id` INT UNSIGNED NULL,
  `quantity` DECIMAL(14,3) NOT NULL,
  `refund_amount` DECIMAL(14,2) NOT NULL,
  `restock` TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT `fk_sri_ret` FOREIGN KEY (`return_id`) REFERENCES `sale_returns`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sri_si` FOREIGN KEY (`sale_item_id`) REFERENCES `sale_items`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sri_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Purchases & Purchase Orders
CREATE TABLE IF NOT EXISTS `purchases` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `po_no` VARCHAR(50) NOT NULL UNIQUE,
  `invoice_no` VARCHAR(80) NULL,
  `branch_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `discount_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `shipping_cost` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `due_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `payment_status` ENUM('paid','partial','unpaid') NOT NULL DEFAULT 'unpaid',
  `order_status` ENUM('ordered','partial','received','cancelled') NOT NULL DEFAULT 'ordered',
  `notes` TEXT NULL,
  `purchase_date` DATE NOT NULL,
  `received_date` DATE NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_pur_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pur_sup` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pur_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchase_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `purchase_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(14,3) NOT NULL,
  `received_qty` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `returned_qty` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `unit_cost` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `line_total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  CONSTRAINT `fk_pi_pur` FOREIGN KEY (`purchase_id`) REFERENCES `purchases`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pi_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `supplier_payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `supplier_id` INT UNSIGNED NOT NULL,
  `purchase_id` INT UNSIGNED NULL,
  `branch_id` INT UNSIGNED NULL,
  `user_id` INT UNSIGNED NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'bank_transfer',
  `reference_no` VARCHAR(80) NULL,
  `notes` TEXT NULL,
  `paid_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_sp_sup` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sp_pur` FOREIGN KEY (`purchase_id`) REFERENCES `purchases`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sp_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchase_returns` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `return_no` VARCHAR(50) NOT NULL UNIQUE,
  `purchase_id` INT UNSIGNED NOT NULL,
  `branch_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `total_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `reason` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_pr_pur` FOREIGN KEY (`purchase_id`) REFERENCES `purchases`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pr_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pr_sup` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchase_return_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `return_id` INT UNSIGNED NOT NULL,
  `purchase_item_id` INT UNSIGNED NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(14,3) NOT NULL,
  `unit_cost` DECIMAL(14,2) NOT NULL,
  `line_total` DECIMAL(14,2) NOT NULL,
  CONSTRAINT `fk_pri_ret` FOREIGN KEY (`return_id`) REFERENCES `purchase_returns`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pri_pi` FOREIGN KEY (`purchase_item_id`) REFERENCES `purchase_items`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pri_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Employees & Attendance
CREATE TABLE IF NOT EXISTS `employees` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `emp_code` VARCHAR(40) NOT NULL UNIQUE,
  `branch_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(50) NULL,
  `email` VARCHAR(150) NULL,
  `address` TEXT NULL,
  `nic_no` VARCHAR(40) NULL,
  `job_role` VARCHAR(100) NOT NULL,
  `salary_type` ENUM('monthly','daily','hourly') NOT NULL DEFAULT 'monthly',
  `base_salary` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `join_date` DATE NOT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_emp_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_emp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attendance` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT UNSIGNED NOT NULL,
  `branch_id` INT UNSIGNED NOT NULL,
  `att_date` DATE NOT NULL,
  `check_in` TIME NULL,
  `check_out` TIME NULL,
  `status` ENUM('present','absent','late','half_day','leave') NOT NULL DEFAULT 'present',
  `notes` VARCHAR(255) NULL,
  UNIQUE KEY `uniq_emp_date` (`employee_id`, `att_date`),
  CONSTRAINT `fk_att_emp` FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Expenses
CREATE TABLE IF NOT EXISTS `expense_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expenses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `ref_no` VARCHAR(50) NOT NULL UNIQUE,
  `branch_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `title` VARCHAR(180) NOT NULL,
  `description` TEXT NULL,
  `amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'cash',
  `expense_date` DATE NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_exp_branch_date` (`branch_id`, `expense_date`),
  CONSTRAINT `fk_exp_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_exp_cat` FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_exp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Activity Logs
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NULL,
  `branch_id` INT UNSIGNED NULL,
  `action` VARCHAR(100) NOT NULL,
  `module` VARCHAR(60) NOT NULL,
  `details` TEXT NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_logs_created` (`created_at`),
  CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_logs_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- DEFAULT SEED DATA
-- =====================================================================

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
('shop_name', 'OmniPOS Store'),
('shop_tagline', 'Smart Multi-Branch Point of Sale'),
('shop_category', 'general'),
('shop_logo', ''),
('shop_phone', '+94 11 234 5678'),
('shop_email', 'info@omnipos.local'),
('shop_address', 'No. 120, Galle Road, Colombo 03, Sri Lanka'),
('tax_number', 'VAT-102938475'),
('currency_symbol', 'Rs.'),
('currency_code', 'LKR'),
('tax_name', 'VAT'),
('default_tax_rate', '0'),
('default_lang', 'en'),
('default_theme', 'light'),
('receipt_header', 'Welcome! Thank you for shopping with us.'),
('receipt_footer', 'Goods once sold will be exchanged within 7 days with receipt. ස්තුතියි! நன்றி!'),
('receipt_paper_width', '80mm'),
('invoice_prefix', 'INV'),
('po_prefix', 'PO'),
('transfer_prefix', 'TRF'),
('loyalty_enabled', '1'),
('loyalty_points_per_100', '1'),
('loyalty_value_per_point', '1.00');

INSERT IGNORE INTO `branches` (`id`, `code`, `name`, `address`, `phone`, `email`, `manager_name`, `is_main`, `status`) VALUES
(1, 'BR-001', 'Main Branch - Colombo', 'No. 120, Galle Road, Colombo 03', '+94 11 234 5678', 'colombo@omnipos.local', 'Admin Manager', 1, 'active'),
(2, 'BR-002', 'City Branch - Kandy', 'No. 45, Peradeniya Road, Kandy', '+94 81 223 4455', 'kandy@omnipos.local', 'Kandy Manager', 0, 'active');

INSERT IGNORE INTO `roles` (`id`, `name`, `slug`, `description`, `permissions_json`, `is_system`) VALUES
(1, 'Administrator', 'admin', 'Full unrestricted access to all branches and system modules', '["*"]', 1),
(2, 'Branch Manager', 'manager', 'Manage sales, products, inventory, purchases, staff, expenses and reports', '["dashboard","pos","sales","products","inventory","purchases","customers","suppliers","employees","expenses","reports","branches.view"]', 1),
(3, 'Cashier', 'cashier', 'Operate POS terminal, view sales, manage customers and print receipts', '["dashboard","pos","sales","customers"]', 1);

-- Default accounts:
-- admin / admin123
-- cashier / cashier123
INSERT IGNORE INTO `users` (`id`, `branch_id`, `role_id`, `full_name`, `username`, `email`, `phone`, `password_hash`, `preferred_lang`, `preferred_theme`, `status`) VALUES
(1, 1, 1, 'System Administrator', 'admin', 'admin@omnipos.local', '+94 77 100 0001', '$2y$10$IpOp82MrwD7uxWeD0sfYVub4kSU70S36AUBzeRoCgSFCUZ63ZZ1AG', 'en', 'light', 'active'),
(2, 1, 3, 'Main Cashier', 'cashier', 'cashier@omnipos.local', '+94 77 100 0002', '$2y$10$6kj4i8ZPgnnGZkoBZDY/j.NSzvkYvAsLHXyVfmBhrpW9XsFQxK59y', 'en', 'light', 'active');

INSERT IGNORE INTO `units` (`id`, `name`, `short_name`, `allow_decimal`) VALUES
(1, 'Piece', 'pcs', 0),
(2, 'Kilogram', 'kg', 1),
(3, 'Gram', 'g', 1),
(4, 'Liter', 'L', 1),
(5, 'Pack', 'pkt', 0),
(6, 'Box', 'box', 0),
(7, 'Dozen', 'dz', 0),
(8, 'Meter', 'm', 1);

INSERT IGNORE INTO `categories` (`id`, `name`, `name_si`, `name_ta`, `shop_type`, `description`) VALUES
(1, 'Groceries', 'සිල්ලර බඩු', 'மளிகை பொருட்கள்', 'grocery', 'Everyday food and pantry essentials'),
(2, 'Beverages', 'පාන වර්ග', 'பானங்கள்', 'grocery', 'Tea, coffee, juices and soft drinks'),
(3, 'Electronics', 'ඉලෙක්ට්‍රොනික්', 'மின்னணு பொருட்கள்', 'electronics', 'Accessories, cables, gadgets and devices'),
(4, 'Apparel', 'ඇඳුම් පැළඳුම්', 'ஆடைகள்', 'clothing', 'Shirts, casual wear and fashion items'),
(5, 'Health & Personal Care', 'සෞඛ්‍ය සහ පුද්ගලික සත්කාර', 'சுகாதாரம் மற்றும் தனிப்பட்ட பராமரிப்பு', 'pharmacy', 'OTC wellness and personal care'),
(6, 'Stationery', 'ලිපි ද්‍රව්‍ය', 'எழுதுபொருட்கள்', 'bookstore', 'Books, pens and office supplies'),
(7, 'Hardware', 'දෘඩාංග', 'வன்பொருள்', 'hardware', 'Tools and maintenance items');

INSERT IGNORE INTO `brands` (`id`, `name`, `description`) VALUES
(1, 'Generic', 'Unbranded / House brand'),
(2, 'Ceylon Fresh', 'Local quality grocery & beverage brand'),
(3, 'ApexTech', 'Consumer electronics & accessories'),
(4, 'PureCare', 'Personal care and hygiene'),
(5, 'MetroStyle', 'Modern apparel & essentials');

INSERT IGNORE INTO `products` (`id`, `sku`, `barcode`, `name`, `name_si`, `name_ta`, `category_id`, `brand_id`, `unit_id`, `secondary_unit_id`, `conversion_factor`, `cost_price`, `selling_price`, `wholesale_price`, `tax_rate`, `reorder_level`, `has_expiry`, `status`) VALUES
(1, 'GRC-001', '890100100001', 'Ceylon Black Tea 400g', 'ලංකා කළු තේ 400g', 'இலங்கை கருப்பு தேநீர் 400g', 2, 2, 5, 6, 12, 680.00, 890.00, 820.00, 0, 15, 1, 'active'),
(2, 'GRC-002', '890100100002', 'Basmati Rice 1kg', 'බාස්මතී සහල් 1kg', 'பாஸ்மதி அரிசி 1kg', 1, 2, 2, 5, 5, 420.00, 560.00, 520.00, 0, 25, 1, 'active'),
(3, 'GRC-003', '890100100003', 'Fresh Milk 1L', 'නැවුම් කිරි 1L', 'புதிய பால் 1L', 2, 2, 4, 6, 12, 340.00, 450.00, 410.00, 0, 12, 1, 'active'),
(4, 'GRC-004', '890100100004', 'White Sugar 1kg', 'සුදු සීනි 1kg', 'வெள்ளை சர்க்கரை 1kg', 1, 1, 2, 5, 10, 240.00, 310.00, 285.00, 0, 30, 0, 'active'),
(5, 'ELC-001', '890100100005', 'USB-C Fast Cable 1.5m', 'USB-C කේබල් 1.5m', 'USB-C கேபிள் 1.5m', 3, 3, 1, 6, 20, 650.00, 1250.00, 1050.00, 5, 10, 0, 'active'),
(6, 'ELC-002', '890100100006', 'Wireless Mouse Pro', 'රැහැන් රහිත මවුස්', 'வயர்லெஸ் மவுஸ்', 3, 3, 1, NULL, 1, 1800.00, 2950.00, 2600.00, 5, 8, 0, 'active'),
(7, 'APP-001', '890100100007', 'Cotton Polo T-Shirt', 'කපු පෝලෝ ටී-ෂර්ට්', 'பருத்தி போலோ டி-ஷர்ட்', 4, 5, 1, 7, 12, 1450.00, 2490.00, 2100.00, 0, 10, 0, 'active'),
(8, 'HPC-001', '890100100008', 'Herbal Hand Wash 500ml', 'ඖෂධීය අත් සේදුම් 500ml', 'மூலிகை கை கழுவி 500ml', 5, 4, 1, 6, 12, 390.00, 580.00, 520.00, 0, 15, 1, 'active'),
(9, 'STN-001', '890100100009', 'A4 Exercise Book 120pg', 'A4 අභ්‍යාස පොත පිටු 120', 'A4 பயிற்சி புத்தகம் 120 பக்', 6, 1, 1, 7, 12, 180.00, 290.00, 250.00, 0, 20, 0, 'active'),
(10, 'HDW-001', '890100100010', 'LED Bulb 12W Cool White', 'LED බල්බය 12W', 'LED பல்ப் 12W', 7, 3, 1, 6, 10, 320.00, 550.00, 480.00, 0, 15, 0, 'active');

INSERT IGNORE INTO `product_branch_stock` (`product_id`, `branch_id`, `quantity`, `damaged_qty`, `expired_qty`) VALUES
(1, 1, 48, 1, 0), (2, 1, 80, 0, 0), (3, 1, 9, 0, 2), (4, 1, 120, 0, 0), (5, 1, 35, 0, 0),
(6, 1, 6, 0, 0), (7, 1, 24, 0, 0), (8, 1, 40, 0, 0), (9, 1, 95, 0, 0), (10, 1, 52, 1, 0),
(1, 2, 22, 0, 0), (2, 2, 45, 0, 0), (3, 2, 18, 0, 0), (4, 2, 60, 0, 0), (5, 2, 14, 0, 0),
(6, 2, 10, 0, 0), (7, 2, 15, 0, 0), (8, 2, 20, 0, 0), (9, 2, 50, 0, 0), (10, 2, 28, 0, 0);

INSERT IGNORE INTO `customers` (`id`, `code`, `name`, `phone`, `email`, `address`, `discount_percent`, `loyalty_points`, `credit_limit`, `outstanding_balance`) VALUES
(1, 'CUS-000', 'Walk-in Customer', '', '', '', 0.00, 0, 0.00, 0.00),
(2, 'CUS-001', 'Kamal Perera', '+94 77 234 5678', 'kamal@example.com', 'Colombo 05', 5.00, 145, 25000.00, 1500.00),
(3, 'CUS-002', 'Anitha Rajendran', '+94 71 987 6543', 'anitha@example.com', 'Kandy', 3.00, 90, 15000.00, 0.00),
(4, 'CUS-003', 'Nimal Fernando', '+94 76 555 1234', 'nimal@example.com', 'Dehiwala', 0.00, 42, 10000.00, 0.00);

INSERT IGNORE INTO `suppliers` (`id`, `code`, `name`, `company_name`, `phone`, `email`, `address`, `tax_no`, `outstanding_balance`) VALUES
(1, 'SUP-001', 'Ruwan Silva', 'Lanka Wholesale Distributors', '+94 11 456 7890', 'orders@lankawholesale.lk', 'Pettah, Colombo 11', 'TAX-8801', 12500.00),
(2, 'SUP-002', 'Suresh Kumar', 'Apex Tech Imports Ltd', '+94 11 334 9988', 'sales@apextech.lk', 'Colombo 04', 'TAX-9921', 0.00);

INSERT IGNORE INTO `employees` (`id`, `emp_code`, `branch_id`, `user_id`, `full_name`, `phone`, `email`, `job_role`, `salary_type`, `base_salary`, `join_date`, `status`) VALUES
(1, 'EMP-001', 1, 1, 'System Administrator', '+94 77 100 0001', 'admin@omnipos.local', 'Store Manager', 'monthly', 120000.00, '2025-01-01', 'active'),
(2, 'EMP-002', 1, 2, 'Kasun Jayawardena', '+94 77 100 0002', 'cashier@omnipos.local', 'Senior Cashier', 'monthly', 65000.00, '2025-03-15', 'active'),
(3, 'EMP-003', 2, NULL, 'Meena Subramanian', '+94 71 222 3344', 'meena@omnipos.local', 'Branch Supervisor', 'monthly', 85000.00, '2025-05-10', 'active');

INSERT IGNORE INTO `expense_categories` (`id`, `name`, `description`) VALUES
(1, 'Rent & Lease', 'Shop and warehouse monthly rent'),
(2, 'Electricity & Water', 'Utility bills'),
(3, 'Salaries & Wages', 'Staff payroll & overtime'),
(4, 'Transport & Delivery', 'Fuel, courier and logistics'),
(5, 'Internet & Phone', 'Communication services'),
(6, 'Maintenance & Supplies', 'Repairs, cleaning and packaging');
