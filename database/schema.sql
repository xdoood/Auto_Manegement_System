-- Auto Management System schema for a new database. No data is included.
CREATE DATABASE IF NOT EXISTS auto_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE auto_management;
SET NAMES utf8mb4;

CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL DEFAULT '' UNIQUE,
  `name` VARCHAR(100) NOT NULL DEFAULT '',
  `email` VARCHAR(150) NOT NULL DEFAULT '' UNIQUE,
  `phone` VARCHAR(20) NOT NULL DEFAULT '',
  `age` INT NOT NULL DEFAULT 0,
  `gender` VARCHAR(10) NOT NULL DEFAULT '',
  `password` VARCHAR(255) NOT NULL DEFAULT '',
  `role` ENUM('owner','manager','admin','engineer','technical','customer') NOT NULL DEFAULT 'customer',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cars` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `owner_id` INT UNSIGNED NOT NULL,
  `brand` VARCHAR(60) NOT NULL DEFAULT '',
  `model` VARCHAR(60) NOT NULL DEFAULT '',
  `year` INT NOT NULL DEFAULT 0,
  `plate_number` VARCHAR(30) NOT NULL DEFAULT '',
  `color` VARCHAR(30) NOT NULL DEFAULT '',
  `notes` TEXT NULL,
  `service_interval_months` INT NULL,
  FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(60) NOT NULL DEFAULT '',
  `description` VARCHAR(200) NOT NULL DEFAULT '',
  `quantity` INT NOT NULL DEFAULT 0,
  `unit_price` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `min_stock` INT NOT NULL DEFAULT 0,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `archived_at` DATETIME NULL,
  `archived_by` INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `job_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `customer_id` INT UNSIGNED NOT NULL,
  `car_id` INT UNSIGNED NOT NULL,
  `complaint` TEXT NULL,
  `date` DATE NULL,
  `technician_id` INT UNSIGNED NULL,
  `status` VARCHAR(40) NOT NULL DEFAULT 'Open',
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NULL,
  `assigned_by` INT UNSIGNED NULL,
  `assigned_at` DATETIME NULL,
  `started_at` DATETIME NULL,
  `submitted_at` DATETIME NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `approved_at` DATETIME NULL,
  `completed_by` INT UNSIGNED NULL,
  `completed_at` DATETIME NULL,
  `reopened_by` INT UNSIGNED NULL,
  `reopened_at` DATETIME NULL,
  `reopen_reason` TEXT NULL,
  FOREIGN KEY (customer_id) REFERENCES users(id),
  FOREIGN KEY (car_id) REFERENCES cars(id),
  FOREIGN KEY (technician_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reports` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_order_id` INT UNSIGNED NOT NULL,
  `technician_id` INT UNSIGNED NULL,
  `examination_results` TEXT NULL,
  `problems` TEXT NULL,
  `repairs` TEXT NULL,
  `notes` TEXT NULL,
  `date` DATE NULL,
  `revision` INT NOT NULL DEFAULT 1,
  `review_status` VARCHAR(40) NOT NULL DEFAULT '',
  `review_notes` TEXT NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `created_at` DATETIME NULL,
  `updated_at` DATETIME NULL,
  FOREIGN KEY (job_order_id) REFERENCES job_orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `report_parts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `report_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NULL,
  `name` VARCHAR(100) NOT NULL DEFAULT '',
  `quantity` INT NOT NULL DEFAULT 0,
  FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES inventory(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `purchase_requisitions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_order_id` INT UNSIGNED NOT NULL,
  `report_id` INT UNSIGNED NOT NULL,
  `requested_by` INT UNSIGNED NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'Pending',
  `revision` INT NOT NULL DEFAULT 1,
  `source_report_revision` INT NOT NULL DEFAULT 1,
  `created_at` DATETIME NULL,
  `updated_at` DATETIME NULL,
  `decided_by` INT UNSIGNED NULL,
  `decided_at` DATETIME NULL,
  `decision_note` TEXT NULL,
  `purchase_order_id` INT UNSIGNED NULL,
  FOREIGN KEY (job_order_id) REFERENCES job_orders(id),
  FOREIGN KEY (report_id) REFERENCES reports(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `requisition_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `requisition_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NULL,
  `name` VARCHAR(100) NOT NULL DEFAULT '',
  `quantity` INT NOT NULL DEFAULT 0,
  FOREIGN KEY (requisition_id) REFERENCES purchase_requisitions(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES inventory(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `requisition_history` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `requisition_id` INT UNSIGNED NOT NULL,
  `revision` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(30) NOT NULL DEFAULT '',
  `items_text` TEXT NULL,
  `decided_by` INT UNSIGNED NULL,
  `decided_at` DATETIME NULL,
  `decision_note` TEXT NULL,
  `purchase_order_id` INT UNSIGNED NULL,
  FOREIGN KEY (requisition_id) REFERENCES purchase_requisitions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `purchase_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `requisition_id` INT UNSIGNED NULL,
  `report_id` INT UNSIGNED NULL,
  `job_order_id` INT UNSIGNED NULL,
  `date` DATE NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'Pending',
  `legacy` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NULL,
  `updated_at` DATETIME NULL,
  `issued_at` DATETIME NULL,
  `cancelled_by` INT UNSIGNED NULL,
  `cancelled_at` DATETIME NULL,
  `cancel_reason` TEXT NULL,
  FOREIGN KEY (requisition_id) REFERENCES purchase_requisitions(id),
  FOREIGN KEY (report_id) REFERENCES reports(id),
  FOREIGN KEY (job_order_id) REFERENCES job_orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `purchase_order_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `purchase_order_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NULL,
  `name` VARCHAR(100) NOT NULL DEFAULT '',
  `quantity` INT NOT NULL DEFAULT 0,
  FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES inventory(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_movements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(100) NULL UNIQUE,
  `type` VARCHAR(30) NOT NULL DEFAULT '',
  `item_id` INT UNSIGNED NOT NULL,
  `item_name` VARCHAR(100) NOT NULL DEFAULT '',
  `quantity` INT NOT NULL DEFAULT 0,
  `quantity_before` INT NOT NULL DEFAULT 0,
  `quantity_after` INT NOT NULL DEFAULT 0,
  `reference_type` VARCHAR(40) NOT NULL DEFAULT '',
  `reference_id` INT UNSIGNED NULL,
  `user_id` INT UNSIGNED NULL,
  `date` DATE NULL,
  `created_at` DATETIME NULL,
  `note` TEXT NULL,
  `requisition_id` INT UNSIGNED NULL,
  `purchase_order_id` INT UNSIGNED NULL,
  `job_order_id` INT UNSIGNED NULL,
  `report_id` INT UNSIGNED NULL,
  `issue_id` INT UNSIGNED NULL,
  FOREIGN KEY (item_id) REFERENCES inventory(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `approvals` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `requester_id` INT UNSIGNED NOT NULL,
  `action_type` VARCHAR(40) NOT NULL DEFAULT '',
  `related_type` VARCHAR(40) NOT NULL DEFAULT '',
  `related_id` INT UNSIGNED NULL,
  `description` TEXT NULL,
  `quantity` INT NULL,
  `quantity_at_request` INT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'Pending',
  `created_at` DATETIME NULL,
  `started_at` DATETIME NULL,
  `decided_by` INT UNSIGNED NULL,
  `decided_at` DATETIME NULL,
  `decision_note` TEXT NULL,
  `executed_at` DATETIME NULL,
  `quantity_before` INT NULL,
  `quantity_after` INT NULL,
  FOREIGN KEY (requester_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `financials` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `date` DATE NULL,
  `sales` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `expenses` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `manufacturer_gain` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `source` VARCHAR(50) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messages` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL DEFAULT '',
  `email` VARCHAR(150) NOT NULL DEFAULT '',
  `message` TEXT NULL,
  `date` DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
