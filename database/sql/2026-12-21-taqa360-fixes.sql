-- taqa360 | 2026-12-21 | MySQL 8 / MariaDB 10.4+
-- Run on an existing installation, in one session, with writes paused and a verified backup.
-- Select the destination database first. Stop on any error. DDL commits implicitly.
-- No USE, DROP TABLE, account changes, role grants or financial recalculation.
SET NAMES utf8mb4;
-- If the production database has a different name, change this one value after checking it.
SET @expected_db = 'taqa360_solutions_platform';
SET @fix_ok=IF(DATABASE()=@expected_db AND (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('admins','drivers','merchants','items','users','merchant_orders','merchant_order_items','services','educational_requests','payments','refund_payments','general_settings','user_addresses','merchant_ibans','permissions','migrations'))=16,1,0);
SELECT DATABASE() AS selected_database,@expected_db AS expected_database, @fix_ok AS preflight_ok;
SELECT b.required_table AS missing_table FROM (SELECT 'admins' AS required_table UNION ALL SELECT 'drivers' AS required_table UNION ALL SELECT 'merchants' AS required_table UNION ALL SELECT 'items' AS required_table UNION ALL SELECT 'users' AS required_table UNION ALL SELECT 'merchant_orders' AS required_table UNION ALL SELECT 'merchant_order_items' AS required_table UNION ALL SELECT 'services' AS required_table UNION ALL SELECT 'educational_requests' AS required_table UNION ALL SELECT 'payments' AS required_table UNION ALL SELECT 'refund_payments' AS required_table UNION ALL SELECT 'general_settings' AS required_table UNION ALL SELECT 'user_addresses' AS required_table UNION ALL SELECT 'merchant_ibans' AS required_table UNION ALL SELECT 'permissions' AS required_table UNION ALL SELECT 'migrations' AS required_table) b WHERE NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=b.required_table);
-- Preserve pre-existing bank account decisions. Only initialize a newly added status column.
SET @init_iban = NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_ibans' AND column_name='is_active');

-- notifications
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `notifications` (
  `id` char(36) NOT NULL,
  `type` varchar(255) NOT NULL,
  `notifiable_type` varchar(255) NOT NULL,
  `notifiable_id` bigint(20) unsigned NOT NULL,
  `data` text NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- merchant_order_history
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `merchant_order_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(255) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `changeable_type` varchar(255) NOT NULL,
  `changeable_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `merchant_order_history_order_id_index` (`order_id`),
  KEY `merchant_order_history_changeable_type_changeable_id_index` (`changeable_type`,`changeable_id`),
  CONSTRAINT `merchant_order_history_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- temp_orders
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `temp_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `status` varchar(255) DEFAULT NULL,
  `has_accept` tinyint(1) NOT NULL DEFAULT 0,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `driver_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `temp_orders_order_id_index` (`order_id`),
  KEY `temp_orders_driver_id_index` (`driver_id`),
  CONSTRAINT `temp_orders_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `temp_orders_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- collection_settings
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `collection_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `recipient` varchar(255) NOT NULL DEFAULT ''platform'',
  `enabled_methods` json NOT NULL,
  `methods` json NOT NULL,
  `review_role_ids` json NULL,
  `approval_role_ids` json NULL,
  `correction_role_ids` json NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- order_settlements
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `order_settlements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `driver_id` bigint(20) unsigned DEFAULT NULL,
  `recipient` varchar(255) NOT NULL,
  `method` varchar(255) NOT NULL,
  `recipient_name` varchar(255) NOT NULL,
  `instructions` text NOT NULL,
  `account_data` text NULL,
  `amount` decimal(10,2) NOT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `proof_path` varchar(255) DEFAULT NULL,
  `status` varchar(255) NOT NULL DEFAULT ''pending_review'',
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `received_amount` decimal(10,2) DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `received_by` varchar(255) DEFAULT NULL,
  `receipt_confirmed` tinyint(1) NOT NULL DEFAULT 0,
  `batch_id` bigint(20) unsigned DEFAULT NULL,
  `supply_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_settlements_driver_id_foreign` (`driver_id`),
  KEY `order_settlements_reviewed_by_foreign` (`reviewed_by`),
  KEY `order_settlements_approved_by_foreign` (`approved_by`),
  KEY `order_settlements_order_id_foreign` (`order_id`),
  KEY `order_settlements_batch_id_index` (`batch_id`),
  CONSTRAINT `order_settlements_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `order_settlements_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `order_settlements_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_settlements_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- order_settlement_corrections
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `order_settlement_corrections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `settlement_id` bigint(20) unsigned NOT NULL,
  `corrected_by` bigint(20) unsigned DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `reason` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `order_settlement_corrections_settlement_id_foreign` (`settlement_id`),
  KEY `order_settlement_corrections_corrected_by_foreign` (`corrected_by`),
  CONSTRAINT `order_settlement_corrections_corrected_by_foreign` FOREIGN KEY (`corrected_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `order_settlement_corrections_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `order_settlements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- payment_correction_requests
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `payment_correction_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `movement_type` varchar(20) NOT NULL,
  `movement_id` bigint(20) unsigned NOT NULL,
  `reason` text NOT NULL,
  `requested_by` bigint(20) unsigned NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT ''pending'',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `original_amount` decimal(10,2) DEFAULT NULL,
  `corrected_amount` decimal(10,2) DEFAULT NULL,
  `adjustment_amount` decimal(10,2) DEFAULT NULL,
  `settlement_id` bigint(20) unsigned DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `cancelled_by` bigint(20) unsigned DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `payment_correction_requests_order_id_foreign` (`order_id`),
  KEY `payment_correction_requests_requested_by_foreign` (`requested_by`),
  KEY `payment_correction_requests_movement_type_movement_id_index` (`movement_type`,`movement_id`),
  KEY `payment_correction_requests_settlement_id_foreign` (`settlement_id`),
  KEY `payment_correction_requests_approved_by_foreign` (`approved_by`),
  KEY `payment_correction_requests_cancelled_by_foreign` (`cancelled_by`),
  CONSTRAINT `payment_correction_requests_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payment_correction_requests_cancelled_by_foreign` FOREIGN KEY (`cancelled_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payment_correction_requests_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `payment_correction_requests_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `admins` (`id`) ON DELETE CASCADE,
  CONSTRAINT `payment_correction_requests_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `order_settlements` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- order_settlement_histories
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `order_settlement_histories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `settlement_id` bigint(20) unsigned NOT NULL,
  `actor_type` varchar(255) DEFAULT NULL,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(30) NOT NULL,
  `status_from` varchar(30) DEFAULT NULL,
  `status_to` varchar(30) NOT NULL,
  `note` text NULL,
  `snapshot` json NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `order_settlement_histories_settlement_id_created_at_index` (`settlement_id`,`created_at`),
  CONSTRAINT `order_settlement_histories_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `order_settlements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- driver_collection_failure_reports
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `driver_collection_failure_reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `driver_id` bigint(20) unsigned NOT NULL,
  `failure_type` varchar(30) NOT NULL DEFAULT ''collection'',
  `reason` text NOT NULL,
  `driver_note` text NULL,
  `status` varchar(30) NOT NULL DEFAULT ''open'',
  `admin_instructions` text NULL,
  `decided_by` bigint(20) unsigned DEFAULT NULL,
  `decided_at` timestamp NULL DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `driver_collection_failure_reports_order_id_foreign` (`order_id`),
  KEY `driver_collection_failure_reports_decided_by_foreign` (`decided_by`),
  KEY `driver_collection_failure_reports_status_created_at_index` (`status`,`created_at`),
  KEY `driver_collection_failure_reports_driver_id_status_index` (`driver_id`,`status`),
  KEY `dcfr_type_status_idx` (`failure_type`,`status`),
  CONSTRAINT `driver_collection_failure_reports_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `driver_collection_failure_reports_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `driver_collection_failure_reports_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- driver_collection_failure_report_histories
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `driver_collection_failure_report_histories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` bigint(20) unsigned NOT NULL,
  `action` varchar(40) NOT NULL,
  `status_from` varchar(30) DEFAULT NULL,
  `status_to` varchar(30) NOT NULL,
  `note` text NULL,
  `actor_type` varchar(255) DEFAULT NULL,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `dcfrh_report_created_idx` (`report_id`,`created_at`),
  CONSTRAINT `driver_collection_failure_report_histories_report_id_foreign` FOREIGN KEY (`report_id`) REFERENCES `driver_collection_failure_reports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- product_reviews
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `product_reviews` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `item_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `merchant_order_item_id` bigint(20) unsigned NOT NULL,
  `rating` tinyint(3) unsigned NOT NULL,
  `title` varchar(120) NOT NULL,
  `comment` text NOT NULL,
  `status` varchar(255) NOT NULL DEFAULT ''pending'',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_reviews_item_id_user_id_unique` (`item_id`,`user_id`),
  KEY `product_reviews_user_id_foreign` (`user_id`),
  KEY `product_reviews_merchant_order_item_id_foreign` (`merchant_order_item_id`),
  KEY `product_reviews_item_id_status_index` (`item_id`,`status`),
  CONSTRAINT `product_reviews_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_reviews_merchant_order_item_id_foreign` FOREIGN KEY (`merchant_order_item_id`) REFERENCES `merchant_order_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_reviews_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- merchant_bank_account_requests
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `merchant_bank_account_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `request_number` varchar(32) NOT NULL,
  `merchant_id` bigint(20) unsigned NOT NULL,
  `previous_iban_id` bigint(20) unsigned DEFAULT NULL,
  `parent_request_id` bigint(20) unsigned DEFAULT NULL,
  `bank_name` varchar(255) NOT NULL,
  `beneficiary_full_name` varchar(255) NOT NULL,
  `iban` varchar(34) NOT NULL,
  `iban_file` varchar(255) DEFAULT NULL,
  `iban_file_disk` varchar(32) NOT NULL DEFAULT ''local'',
  `iban_file_mime` varchar(100) DEFAULT NULL,
  `change_reason` text NULL,
  `status` enum(''draft'',''pending_review'',''approved'',''rejected'',''cancelled'') NOT NULL DEFAULT ''pending_review'',
  `submitted_by_type` enum(''merchant'',''admin'') NOT NULL DEFAULT ''merchant'',
  `submitted_by_id` bigint(20) unsigned DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `reviewed_by_admin_id` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text NULL,
  `document_verified` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `merchant_bank_account_requests_request_number_unique` (`request_number`),
  KEY `idx_mbar_merchant_status` (`merchant_id`,`status`),
  KEY `merchant_bank_account_requests_previous_iban_id_index` (`previous_iban_id`),
  KEY `merchant_bank_account_requests_parent_request_id_index` (`parent_request_id`),
  KEY `merchant_bank_account_requests_iban_index` (`iban`),
  KEY `merchant_bank_account_requests_status_index` (`status`),
  CONSTRAINT `merchant_bank_account_requests_merchant_id_foreign` FOREIGN KEY (`merchant_id`) REFERENCES `merchants` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- merchant_bank_account_logs
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `merchant_bank_account_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `request_id` bigint(20) unsigned NOT NULL,
  `merchant_id` bigint(20) unsigned NOT NULL,
  `actor_type` enum(''merchant'',''admin'',''system'') NOT NULL DEFAULT ''merchant'',
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(40) NOT NULL,
  `notes` text NULL,
  `metadata` json NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `merchant_bank_account_logs_merchant_id_foreign` (`merchant_id`),
  KEY `idx_mbal_request_created` (`request_id`,`created_at`),
  CONSTRAINT `merchant_bank_account_logs_merchant_id_foreign` FOREIGN KEY (`merchant_id`) REFERENCES `merchants` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `merchant_bank_account_logs_request_id_foreign` FOREIGN KEY (`request_id`) REFERENCES `merchant_bank_account_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- gateway_rate_history
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'CREATE TABLE IF NOT EXISTS `gateway_rate_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `valid_until` datetime(6) NOT NULL,
  `rates` json NOT NULL,
  PRIMARY KEY (`id`),
  KEY `gateway_rate_history_valid_until_index` (`valid_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- Missing columns only
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_orders' AND column_name='collection_config')),
  'ALTER TABLE merchant_orders ADD COLUMN `collection_config` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='request_config')),
  'ALTER TABLE services ADD COLUMN `request_config` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='deliverables')),
  'ALTER TABLE services ADD COLUMN `deliverables` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='exclusions')),
  'ALTER TABLE services ADD COLUMN `exclusions` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='requirements')),
  'ALTER TABLE services ADD COLUMN `requirements` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='duration')),
  'ALTER TABLE services ADD COLUMN `duration` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='pricing_mode')),
  'ALTER TABLE services ADD COLUMN `pricing_mode` varchar(20) NOT NULL DEFAULT ''quote''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='price')),
  'ALTER TABLE services ADD COLUMN `price` decimal(12,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='benefits')),
  'ALTER TABLE services ADD COLUMN `benefits` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='suitable_for')),
  'ALTER TABLE services ADD COLUMN `suitable_for` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name='process_steps')),
  'ALTER TABLE services ADD COLUMN `process_steps` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='academic_major_other')),
  'ALTER TABLE educational_requests ADD COLUMN `academic_major_other` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='budget_mode')),
  'ALTER TABLE educational_requests ADD COLUMN `budget_mode` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='project_site_type')),
  'ALTER TABLE educational_requests ADD COLUMN `project_site_type` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='solar_system_type')),
  'ALTER TABLE educational_requests ADD COLUMN `solar_system_type` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='service_id')),
  'ALTER TABLE educational_requests ADD COLUMN `service_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='delivery_mode')),
  'ALTER TABLE educational_requests ADD COLUMN `delivery_mode` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='property_type')),
  'ALTER TABLE educational_requests ADD COLUMN `property_type` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='site_city')),
  'ALTER TABLE educational_requests ADD COLUMN `site_city` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='site_city_other')),
  'ALTER TABLE educational_requests ADD COLUMN `site_city_other` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='service_address')),
  'ALTER TABLE educational_requests ADD COLUMN `service_address` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='latitude')),
  'ALTER TABLE educational_requests ADD COLUMN `latitude` decimal(10,7) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='longitude')),
  'ALTER TABLE educational_requests ADD COLUMN `longitude` decimal(10,7) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='access_notes')),
  'ALTER TABLE educational_requests ADD COLUMN `access_notes` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='preferred_date')),
  'ALTER TABLE educational_requests ADD COLUMN `preferred_date` date DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='is_flexible')),
  'ALTER TABLE educational_requests ADD COLUMN `is_flexible` tinyint(1) DEFAULT 1', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='preferred_period')),
  'ALTER TABLE educational_requests ADD COLUMN `preferred_period` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='contact_name')),
  'ALTER TABLE educational_requests ADD COLUMN `contact_name` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='contact_phone')),
  'ALTER TABLE educational_requests ADD COLUMN `contact_phone` varchar(30) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='service_answers')),
  'ALTER TABLE educational_requests ADD COLUMN `service_answers` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payments' AND column_name='settlement_id')),
  'ALTER TABLE payments ADD COLUMN `settlement_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='funded_by')),
  'ALTER TABLE refund_payments ADD COLUMN `funded_by` varchar(255) NOT NULL DEFAULT ''platform''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='driver_id')),
  'ALTER TABLE refund_payments ADD COLUMN `driver_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='status')),
  'ALTER TABLE refund_payments ADD COLUMN `status` varchar(20) NOT NULL DEFAULT ''executed''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='refund_method')),
  'ALTER TABLE refund_payments ADD COLUMN `refund_method` varchar(30) NOT NULL DEFAULT ''wallet''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='collection_payment_record_id')),
  'ALTER TABLE refund_payments ADD COLUMN `collection_payment_record_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='settlement_id')),
  'ALTER TABLE refund_payments ADD COLUMN `settlement_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='requested_by')),
  'ALTER TABLE refund_payments ADD COLUMN `requested_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='requested_at')),
  'ALTER TABLE refund_payments ADD COLUMN `requested_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='executed_by')),
  'ALTER TABLE refund_payments ADD COLUMN `executed_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='executed_at')),
  'ALTER TABLE refund_payments ADD COLUMN `executed_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='reference')),
  'ALTER TABLE refund_payments ADD COLUMN `reference` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='proof_path')),
  'ALTER TABLE refund_payments ADD COLUMN `proof_path` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='visa_commission')),
  'ALTER TABLE general_settings ADD COLUMN `visa_commission` double(8,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='master_commission')),
  'ALTER TABLE general_settings ADD COLUMN `master_commission` double(8,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='mada_commission')),
  'ALTER TABLE general_settings ADD COLUMN `mada_commission` double(8,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='apple_commission')),
  'ALTER TABLE general_settings ADD COLUMN `apple_commission` double(8,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='stc_commission')),
  'ALTER TABLE general_settings ADD COLUMN `stc_commission` double(8,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='moyasar_key')),
  'ALTER TABLE general_settings ADD COLUMN `moyasar_key` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='moyasar_secret')),
  'ALTER TABLE general_settings ADD COLUMN `moyasar_secret` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='moyasar_url')),
  'ALTER TABLE general_settings ADD COLUMN `moyasar_url` varchar(255) DEFAULT ''https://api.moyasar.com''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='support_email')),
  'ALTER TABLE general_settings ADD COLUMN `support_email` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name='support_phone')),
  'ALTER TABLE general_settings ADD COLUMN `support_phone` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='user_addresses' AND column_name='district_name')),
  'ALTER TABLE user_addresses ADD COLUMN `district_name` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_ibans' AND column_name='is_active')),
  'ALTER TABLE merchant_ibans ADD COLUMN `is_active` tinyint(1) NOT NULL DEFAULT 1', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_ibans' AND column_name='approved_at')),
  'ALTER TABLE merchant_ibans ADD COLUMN `approved_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_ibans' AND column_name='approved_by')),
  'ALTER TABLE merchant_ibans ADD COLUMN `approved_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_ibans' AND column_name='superseded_at')),
  'ALTER TABLE merchant_ibans ADD COLUMN `superseded_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_ibans' AND column_name='request_id')),
  'ALTER TABLE merchant_ibans ADD COLUMN `request_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_ibans' AND column_name='iban_file_disk')),
  'ALTER TABLE merchant_ibans ADD COLUMN `iban_file_disk` varchar(32) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name='type')),
  'ALTER TABLE notifications ADD COLUMN `type` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name='notifiable_type')),
  'ALTER TABLE notifications ADD COLUMN `notifiable_type` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name='notifiable_id')),
  'ALTER TABLE notifications ADD COLUMN `notifiable_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name='data')),
  'ALTER TABLE notifications ADD COLUMN `data` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name='read_at')),
  'ALTER TABLE notifications ADD COLUMN `read_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name='created_at')),
  'ALTER TABLE notifications ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name='updated_at')),
  'ALTER TABLE notifications ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='order_id')),
  'ALTER TABLE merchant_order_history ADD COLUMN `order_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='action')),
  'ALTER TABLE merchant_order_history ADD COLUMN `action` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='reason')),
  'ALTER TABLE merchant_order_history ADD COLUMN `reason` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='deleted_at')),
  'ALTER TABLE merchant_order_history ADD COLUMN `deleted_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='created_at')),
  'ALTER TABLE merchant_order_history ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='updated_at')),
  'ALTER TABLE merchant_order_history ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='changeable_type')),
  'ALTER TABLE merchant_order_history ADD COLUMN `changeable_type` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='changeable_id')),
  'ALTER TABLE merchant_order_history ADD COLUMN `changeable_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name='status')),
  'ALTER TABLE temp_orders ADD COLUMN `status` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name='has_accept')),
  'ALTER TABLE temp_orders ADD COLUMN `has_accept` tinyint(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name='order_id')),
  'ALTER TABLE temp_orders ADD COLUMN `order_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name='driver_id')),
  'ALTER TABLE temp_orders ADD COLUMN `driver_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name='created_at')),
  'ALTER TABLE temp_orders ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name='updated_at')),
  'ALTER TABLE temp_orders ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name='recipient')),
  'ALTER TABLE collection_settings ADD COLUMN `recipient` varchar(255) NOT NULL DEFAULT ''platform''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name='enabled_methods')),
  'ALTER TABLE collection_settings ADD COLUMN `enabled_methods` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name='methods')),
  'ALTER TABLE collection_settings ADD COLUMN `methods` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name='review_role_ids')),
  'ALTER TABLE collection_settings ADD COLUMN `review_role_ids` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name='approval_role_ids')),
  'ALTER TABLE collection_settings ADD COLUMN `approval_role_ids` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name='correction_role_ids')),
  'ALTER TABLE collection_settings ADD COLUMN `correction_role_ids` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name='created_at')),
  'ALTER TABLE collection_settings ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name='updated_at')),
  'ALTER TABLE collection_settings ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='order_id')),
  'ALTER TABLE order_settlements ADD COLUMN `order_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='driver_id')),
  'ALTER TABLE order_settlements ADD COLUMN `driver_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='recipient')),
  'ALTER TABLE order_settlements ADD COLUMN `recipient` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='method')),
  'ALTER TABLE order_settlements ADD COLUMN `method` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='recipient_name')),
  'ALTER TABLE order_settlements ADD COLUMN `recipient_name` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='instructions')),
  'ALTER TABLE order_settlements ADD COLUMN `instructions` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='account_data')),
  'ALTER TABLE order_settlements ADD COLUMN `account_data` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='amount')),
  'ALTER TABLE order_settlements ADD COLUMN `amount` decimal(10,2) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='reference')),
  'ALTER TABLE order_settlements ADD COLUMN `reference` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='proof_path')),
  'ALTER TABLE order_settlements ADD COLUMN `proof_path` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='status')),
  'ALTER TABLE order_settlements ADD COLUMN `status` varchar(255) NOT NULL DEFAULT ''pending_review''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='reviewed_by')),
  'ALTER TABLE order_settlements ADD COLUMN `reviewed_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='reviewed_at')),
  'ALTER TABLE order_settlements ADD COLUMN `reviewed_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='approved_by')),
  'ALTER TABLE order_settlements ADD COLUMN `approved_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='approved_at')),
  'ALTER TABLE order_settlements ADD COLUMN `approved_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='created_at')),
  'ALTER TABLE order_settlements ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='updated_at')),
  'ALTER TABLE order_settlements ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='received_amount')),
  'ALTER TABLE order_settlements ADD COLUMN `received_amount` decimal(10,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='received_at')),
  'ALTER TABLE order_settlements ADD COLUMN `received_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='received_by')),
  'ALTER TABLE order_settlements ADD COLUMN `received_by` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='receipt_confirmed')),
  'ALTER TABLE order_settlements ADD COLUMN `receipt_confirmed` tinyint(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='batch_id')),
  'ALTER TABLE order_settlements ADD COLUMN `batch_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='supply_date')),
  'ALTER TABLE order_settlements ADD COLUMN `supply_date` date DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND column_name='settlement_id')),
  'ALTER TABLE order_settlement_corrections ADD COLUMN `settlement_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND column_name='corrected_by')),
  'ALTER TABLE order_settlement_corrections ADD COLUMN `corrected_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND column_name='amount')),
  'ALTER TABLE order_settlement_corrections ADD COLUMN `amount` decimal(10,2) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND column_name='reason')),
  'ALTER TABLE order_settlement_corrections ADD COLUMN `reason` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND column_name='created_at')),
  'ALTER TABLE order_settlement_corrections ADD COLUMN `created_at` timestamp NOT NULL DEFAULT current_timestamp()', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='order_id')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `order_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='movement_type')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `movement_type` varchar(20) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='movement_id')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `movement_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='reason')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `reason` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='requested_by')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `requested_by` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='status')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `status` varchar(20) NOT NULL DEFAULT ''pending''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='created_at')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='updated_at')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='original_amount')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `original_amount` decimal(10,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='corrected_amount')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `corrected_amount` decimal(10,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='adjustment_amount')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `adjustment_amount` decimal(10,2) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='settlement_id')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `settlement_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='approved_by')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `approved_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='approved_at')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `approved_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='cancelled_by')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `cancelled_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='cancelled_at')),
  'ALTER TABLE payment_correction_requests ADD COLUMN `cancelled_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='settlement_id')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `settlement_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='actor_type')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `actor_type` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='actor_id')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `actor_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='action')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `action` varchar(30) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='status_from')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `status_from` varchar(30) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='status_to')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `status_to` varchar(30) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='note')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `note` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='snapshot')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `snapshot` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='created_at')),
  'ALTER TABLE order_settlement_histories ADD COLUMN `created_at` timestamp NOT NULL DEFAULT current_timestamp()', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='order_id')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `order_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='driver_id')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `driver_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='failure_type')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `failure_type` varchar(30) NOT NULL DEFAULT ''collection''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='reason')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `reason` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='driver_note')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `driver_note` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='status')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `status` varchar(30) NOT NULL DEFAULT ''open''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='admin_instructions')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `admin_instructions` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='decided_by')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `decided_by` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='decided_at')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `decided_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='resolved_at')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `resolved_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='created_at')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='updated_at')),
  'ALTER TABLE driver_collection_failure_reports ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='report_id')),
  'ALTER TABLE driver_collection_failure_report_histories ADD COLUMN `report_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='action')),
  'ALTER TABLE driver_collection_failure_report_histories ADD COLUMN `action` varchar(40) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='status_from')),
  'ALTER TABLE driver_collection_failure_report_histories ADD COLUMN `status_from` varchar(30) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='status_to')),
  'ALTER TABLE driver_collection_failure_report_histories ADD COLUMN `status_to` varchar(30) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='note')),
  'ALTER TABLE driver_collection_failure_report_histories ADD COLUMN `note` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='actor_type')),
  'ALTER TABLE driver_collection_failure_report_histories ADD COLUMN `actor_type` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='actor_id')),
  'ALTER TABLE driver_collection_failure_report_histories ADD COLUMN `actor_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='created_at')),
  'ALTER TABLE driver_collection_failure_report_histories ADD COLUMN `created_at` timestamp NOT NULL DEFAULT current_timestamp()', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='item_id')),
  'ALTER TABLE product_reviews ADD COLUMN `item_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='user_id')),
  'ALTER TABLE product_reviews ADD COLUMN `user_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='merchant_order_item_id')),
  'ALTER TABLE product_reviews ADD COLUMN `merchant_order_item_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='rating')),
  'ALTER TABLE product_reviews ADD COLUMN `rating` tinyint(3) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='title')),
  'ALTER TABLE product_reviews ADD COLUMN `title` varchar(120) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='comment')),
  'ALTER TABLE product_reviews ADD COLUMN `comment` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='status')),
  'ALTER TABLE product_reviews ADD COLUMN `status` varchar(255) NOT NULL DEFAULT ''pending''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='created_at')),
  'ALTER TABLE product_reviews ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='updated_at')),
  'ALTER TABLE product_reviews ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='request_number')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `request_number` varchar(32) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='merchant_id')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `merchant_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='previous_iban_id')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `previous_iban_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='parent_request_id')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `parent_request_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='bank_name')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `bank_name` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='beneficiary_full_name')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `beneficiary_full_name` varchar(255) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='iban')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `iban` varchar(34) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='iban_file')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `iban_file` varchar(255) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='iban_file_disk')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `iban_file_disk` varchar(32) NOT NULL DEFAULT ''local''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='iban_file_mime')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `iban_file_mime` varchar(100) DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='change_reason')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `change_reason` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='status')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `status` enum(''draft'',''pending_review'',''approved'',''rejected'',''cancelled'') NOT NULL DEFAULT ''pending_review''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='submitted_by_type')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `submitted_by_type` enum(''merchant'',''admin'') NOT NULL DEFAULT ''merchant''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='submitted_by_id')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `submitted_by_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='submitted_at')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `submitted_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='reviewed_by_admin_id')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `reviewed_by_admin_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='reviewed_at')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `reviewed_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='rejection_reason')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `rejection_reason` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='document_verified')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `document_verified` tinyint(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='created_at')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='updated_at')),
  'ALTER TABLE merchant_bank_account_requests ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='request_id')),
  'ALTER TABLE merchant_bank_account_logs ADD COLUMN `request_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='merchant_id')),
  'ALTER TABLE merchant_bank_account_logs ADD COLUMN `merchant_id` bigint(20) unsigned NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='actor_type')),
  'ALTER TABLE merchant_bank_account_logs ADD COLUMN `actor_type` enum(''merchant'',''admin'',''system'') NOT NULL DEFAULT ''merchant''', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='actor_id')),
  'ALTER TABLE merchant_bank_account_logs ADD COLUMN `actor_id` bigint(20) unsigned DEFAULT NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='action')),
  'ALTER TABLE merchant_bank_account_logs ADD COLUMN `action` varchar(40) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='notes')),
  'ALTER TABLE merchant_bank_account_logs ADD COLUMN `notes` text NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='metadata')),
  'ALTER TABLE merchant_bank_account_logs ADD COLUMN `metadata` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='created_at')),
  'ALTER TABLE merchant_bank_account_logs ADD COLUMN `created_at` timestamp NOT NULL DEFAULT current_timestamp()', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='gateway_rate_history' AND column_name='valid_until')),
  'ALTER TABLE gateway_rate_history ADD COLUMN `valid_until` datetime(6) NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='gateway_rate_history' AND column_name='rates')),
  'ALTER TABLE gateway_rate_history ADD COLUMN `rates` json NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- Verify every required column before recording migrations.
SET @fix_ok=IF(@fix_ok=1 AND ((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_orders' AND column_name IN ('collection_config'))=1
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='services' AND column_name IN ('request_config','deliverables','exclusions','requirements','duration','pricing_mode','price','benefits','suitable_for','process_steps'))=10
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name IN ('academic_major_other','budget_mode','project_site_type','solar_system_type','service_id','delivery_mode','property_type','site_city','site_city_other','service_address','latitude','longitude','access_notes','preferred_date','is_flexible','preferred_period','contact_name','contact_phone','service_answers'))=19
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payments' AND column_name IN ('settlement_id'))=1
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name IN ('funded_by','driver_id','status','refund_method','collection_payment_record_id','settlement_id','requested_by','requested_at','executed_by','executed_at','reference','proof_path'))=12
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='general_settings' AND column_name IN ('visa_commission','master_commission','mada_commission','apple_commission','stc_commission','moyasar_key','moyasar_secret','moyasar_url','support_email','support_phone'))=10
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='user_addresses' AND column_name IN ('district_name'))=1
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_ibans' AND column_name IN ('is_active','approved_at','approved_by','superseded_at','request_id','iban_file_disk'))=6
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name IN ('id','type','notifiable_type','notifiable_id','data','read_at','created_at','updated_at'))=8
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name IN ('id','order_id','action','reason','deleted_at','created_at','updated_at','changeable_type','changeable_id'))=9
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name IN ('id','status','has_accept','order_id','driver_id','created_at','updated_at'))=7
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collection_settings' AND column_name IN ('id','recipient','enabled_methods','methods','review_role_ids','approval_role_ids','correction_role_ids','created_at','updated_at'))=9
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name IN ('id','order_id','driver_id','recipient','method','recipient_name','instructions','account_data','amount','reference','proof_path','status','reviewed_by','reviewed_at','approved_by','approved_at','created_at','updated_at','received_amount','received_at','received_by','receipt_confirmed','batch_id','supply_date'))=24
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND column_name IN ('id','settlement_id','corrected_by','amount','reason','created_at'))=6
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name IN ('id','order_id','movement_type','movement_id','reason','requested_by','status','created_at','updated_at','original_amount','corrected_amount','adjustment_amount','settlement_id','approved_by','approved_at','cancelled_by','cancelled_at'))=17
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name IN ('id','settlement_id','actor_type','actor_id','action','status_from','status_to','note','snapshot','created_at'))=10
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name IN ('id','order_id','driver_id','failure_type','reason','driver_note','status','admin_instructions','decided_by','decided_at','resolved_at','created_at','updated_at'))=13
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name IN ('id','report_id','action','status_from','status_to','note','actor_type','actor_id','created_at'))=9
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name IN ('id','item_id','user_id','merchant_order_item_id','rating','title','comment','status','created_at','updated_at'))=10
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name IN ('id','request_number','merchant_id','previous_iban_id','parent_request_id','bank_name','beneficiary_full_name','iban','iban_file','iban_file_disk','iban_file_mime','change_reason','status','submitted_by_type','submitted_by_id','submitted_at','reviewed_by_admin_id','reviewed_at','rejection_reason','document_verified','created_at','updated_at'))=22
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name IN ('id','request_id','merchant_id','actor_type','actor_id','action','notes','metadata','created_at'))=9
 AND (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='gateway_rate_history' AND column_name IN ('id','valid_until','rates'))=3),1,0);
SELECT @fix_ok AS required_columns_ok;

-- Historical orders may have several settlement submissions. Keep the foreign key indexed.
SET @fix_sql = IF(@fix_ok=1 AND (EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlements' AND index_name='order_settlements_order_id_unique') AND NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlements' AND index_name='order_settlements_order_id_foreign')),
  'ALTER TABLE order_settlements ADD INDEX order_settlements_order_id_foreign (order_id)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlements' AND index_name='order_settlements_order_id_unique')),
  'ALTER TABLE order_settlements DROP INDEX order_settlements_order_id_unique', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- Indexes and referential integrity
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='educational_requests' AND index_name='educational_requests_service_id_foreign')),
  'ALTER TABLE educational_requests ADD KEY `educational_requests_service_id_foreign` (`service_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='payments' AND index_name='payments_settlement_id_foreign')),
  'ALTER TABLE payments ADD KEY `payments_settlement_id_foreign` (`settlement_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='refund_payments' AND index_name='refund_payments_driver_id_index')),
  'ALTER TABLE refund_payments ADD KEY `refund_payments_driver_id_index` (`driver_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='refund_payments' AND index_name='refund_payments_collection_payment_record_id_foreign')),
  'ALTER TABLE refund_payments ADD KEY `refund_payments_collection_payment_record_id_foreign` (`collection_payment_record_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='refund_payments' AND index_name='refund_payments_settlement_id_foreign')),
  'ALTER TABLE refund_payments ADD KEY `refund_payments_settlement_id_foreign` (`settlement_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='refund_payments' AND index_name='refund_payments_requested_by_foreign')),
  'ALTER TABLE refund_payments ADD KEY `refund_payments_requested_by_foreign` (`requested_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='refund_payments' AND index_name='refund_payments_executed_by_foreign')),
  'ALTER TABLE refund_payments ADD KEY `refund_payments_executed_by_foreign` (`executed_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='notifications' AND index_name='notifications_notifiable_type_notifiable_id_index')),
  'ALTER TABLE notifications ADD KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND index_name='merchant_order_history_order_id_index')),
  'ALTER TABLE merchant_order_history ADD KEY `merchant_order_history_order_id_index` (`order_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND index_name='merchant_order_history_changeable_type_changeable_id_index')),
  'ALTER TABLE merchant_order_history ADD KEY `merchant_order_history_changeable_type_changeable_id_index` (`changeable_type`,`changeable_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='temp_orders' AND index_name='temp_orders_order_id_index')),
  'ALTER TABLE temp_orders ADD KEY `temp_orders_order_id_index` (`order_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='temp_orders' AND index_name='temp_orders_driver_id_index')),
  'ALTER TABLE temp_orders ADD KEY `temp_orders_driver_id_index` (`driver_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlements' AND index_name='order_settlements_driver_id_foreign')),
  'ALTER TABLE order_settlements ADD KEY `order_settlements_driver_id_foreign` (`driver_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlements' AND index_name='order_settlements_reviewed_by_foreign')),
  'ALTER TABLE order_settlements ADD KEY `order_settlements_reviewed_by_foreign` (`reviewed_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlements' AND index_name='order_settlements_approved_by_foreign')),
  'ALTER TABLE order_settlements ADD KEY `order_settlements_approved_by_foreign` (`approved_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlements' AND index_name='order_settlements_batch_id_index')),
  'ALTER TABLE order_settlements ADD KEY `order_settlements_batch_id_index` (`batch_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND index_name='order_settlement_corrections_settlement_id_foreign')),
  'ALTER TABLE order_settlement_corrections ADD KEY `order_settlement_corrections_settlement_id_foreign` (`settlement_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND index_name='order_settlement_corrections_corrected_by_foreign')),
  'ALTER TABLE order_settlement_corrections ADD KEY `order_settlement_corrections_corrected_by_foreign` (`corrected_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND index_name='payment_correction_requests_order_id_foreign')),
  'ALTER TABLE payment_correction_requests ADD KEY `payment_correction_requests_order_id_foreign` (`order_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND index_name='payment_correction_requests_requested_by_foreign')),
  'ALTER TABLE payment_correction_requests ADD KEY `payment_correction_requests_requested_by_foreign` (`requested_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND index_name='payment_correction_requests_movement_type_movement_id_index')),
  'ALTER TABLE payment_correction_requests ADD KEY `payment_correction_requests_movement_type_movement_id_index` (`movement_type`,`movement_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND index_name='payment_correction_requests_settlement_id_foreign')),
  'ALTER TABLE payment_correction_requests ADD KEY `payment_correction_requests_settlement_id_foreign` (`settlement_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND index_name='payment_correction_requests_approved_by_foreign')),
  'ALTER TABLE payment_correction_requests ADD KEY `payment_correction_requests_approved_by_foreign` (`approved_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND index_name='payment_correction_requests_cancelled_by_foreign')),
  'ALTER TABLE payment_correction_requests ADD KEY `payment_correction_requests_cancelled_by_foreign` (`cancelled_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND index_name='order_settlement_histories_settlement_id_created_at_index')),
  'ALTER TABLE order_settlement_histories ADD KEY `order_settlement_histories_settlement_id_created_at_index` (`settlement_id`,`created_at`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND index_name='driver_collection_failure_reports_order_id_foreign')),
  'ALTER TABLE driver_collection_failure_reports ADD KEY `driver_collection_failure_reports_order_id_foreign` (`order_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND index_name='driver_collection_failure_reports_decided_by_foreign')),
  'ALTER TABLE driver_collection_failure_reports ADD KEY `driver_collection_failure_reports_decided_by_foreign` (`decided_by`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND index_name='driver_collection_failure_reports_status_created_at_index')),
  'ALTER TABLE driver_collection_failure_reports ADD KEY `driver_collection_failure_reports_status_created_at_index` (`status`,`created_at`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND index_name='driver_collection_failure_reports_driver_id_status_index')),
  'ALTER TABLE driver_collection_failure_reports ADD KEY `driver_collection_failure_reports_driver_id_status_index` (`driver_id`,`status`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND index_name='dcfr_type_status_idx')),
  'ALTER TABLE driver_collection_failure_reports ADD KEY `dcfr_type_status_idx` (`failure_type`,`status`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND index_name='dcfrh_report_created_idx')),
  'ALTER TABLE driver_collection_failure_report_histories ADD KEY `dcfrh_report_created_idx` (`report_id`,`created_at`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='product_reviews' AND index_name='product_reviews_item_id_user_id_unique')),
  'ALTER TABLE product_reviews ADD UNIQUE KEY `product_reviews_item_id_user_id_unique` (`item_id`,`user_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='product_reviews' AND index_name='product_reviews_user_id_foreign')),
  'ALTER TABLE product_reviews ADD KEY `product_reviews_user_id_foreign` (`user_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='product_reviews' AND index_name='product_reviews_merchant_order_item_id_foreign')),
  'ALTER TABLE product_reviews ADD KEY `product_reviews_merchant_order_item_id_foreign` (`merchant_order_item_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='product_reviews' AND index_name='product_reviews_item_id_status_index')),
  'ALTER TABLE product_reviews ADD KEY `product_reviews_item_id_status_index` (`item_id`,`status`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND index_name='merchant_bank_account_requests_request_number_unique')),
  'ALTER TABLE merchant_bank_account_requests ADD UNIQUE KEY `merchant_bank_account_requests_request_number_unique` (`request_number`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND index_name='idx_mbar_merchant_status')),
  'ALTER TABLE merchant_bank_account_requests ADD KEY `idx_mbar_merchant_status` (`merchant_id`,`status`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND index_name='merchant_bank_account_requests_previous_iban_id_index')),
  'ALTER TABLE merchant_bank_account_requests ADD KEY `merchant_bank_account_requests_previous_iban_id_index` (`previous_iban_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND index_name='merchant_bank_account_requests_parent_request_id_index')),
  'ALTER TABLE merchant_bank_account_requests ADD KEY `merchant_bank_account_requests_parent_request_id_index` (`parent_request_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND index_name='merchant_bank_account_requests_iban_index')),
  'ALTER TABLE merchant_bank_account_requests ADD KEY `merchant_bank_account_requests_iban_index` (`iban`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND index_name='merchant_bank_account_requests_status_index')),
  'ALTER TABLE merchant_bank_account_requests ADD KEY `merchant_bank_account_requests_status_index` (`status`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND index_name='merchant_bank_account_logs_merchant_id_foreign')),
  'ALTER TABLE merchant_bank_account_logs ADD KEY `merchant_bank_account_logs_merchant_id_foreign` (`merchant_id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND index_name='idx_mbal_request_created')),
  'ALTER TABLE merchant_bank_account_logs ADD KEY `idx_mbal_request_created` (`request_id`,`created_at`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='gateway_rate_history' AND index_name='gateway_rate_history_valid_until_index')),
  'ALTER TABLE gateway_rate_history ADD KEY `gateway_rate_history_valid_until_index` (`valid_until`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='educational_requests' AND column_name='service_id' AND referenced_table_name='services')),
  'ALTER TABLE educational_requests ADD CONSTRAINT `educational_requests_service_id_foreign` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='payments' AND column_name='settlement_id' AND referenced_table_name='order_settlements')),
  'ALTER TABLE payments ADD CONSTRAINT `payments_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `order_settlements` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='collection_payment_record_id' AND referenced_table_name='payments')),
  'ALTER TABLE refund_payments ADD CONSTRAINT `refund_payments_collection_payment_record_id_foreign` FOREIGN KEY (`collection_payment_record_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='executed_by' AND referenced_table_name='admins')),
  'ALTER TABLE refund_payments ADD CONSTRAINT `refund_payments_executed_by_foreign` FOREIGN KEY (`executed_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='requested_by' AND referenced_table_name='admins')),
  'ALTER TABLE refund_payments ADD CONSTRAINT `refund_payments_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='refund_payments' AND column_name='settlement_id' AND referenced_table_name='order_settlements')),
  'ALTER TABLE refund_payments ADD CONSTRAINT `refund_payments_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `order_settlements` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='order_id' AND referenced_table_name='merchant_orders')),
  'ALTER TABLE merchant_order_history ADD CONSTRAINT `merchant_order_history_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name='driver_id' AND referenced_table_name='drivers')),
  'ALTER TABLE temp_orders ADD CONSTRAINT `temp_orders_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='temp_orders' AND column_name='order_id' AND referenced_table_name='merchant_orders')),
  'ALTER TABLE temp_orders ADD CONSTRAINT `temp_orders_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='approved_by' AND referenced_table_name='admins')),
  'ALTER TABLE order_settlements ADD CONSTRAINT `order_settlements_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='driver_id' AND referenced_table_name='drivers')),
  'ALTER TABLE order_settlements ADD CONSTRAINT `order_settlements_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='order_id' AND referenced_table_name='merchant_orders')),
  'ALTER TABLE order_settlements ADD CONSTRAINT `order_settlements_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='order_settlements' AND column_name='reviewed_by' AND referenced_table_name='admins')),
  'ALTER TABLE order_settlements ADD CONSTRAINT `order_settlements_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND column_name='corrected_by' AND referenced_table_name='admins')),
  'ALTER TABLE order_settlement_corrections ADD CONSTRAINT `order_settlement_corrections_corrected_by_foreign` FOREIGN KEY (`corrected_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='order_settlement_corrections' AND column_name='settlement_id' AND referenced_table_name='order_settlements')),
  'ALTER TABLE order_settlement_corrections ADD CONSTRAINT `order_settlement_corrections_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `order_settlements` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='approved_by' AND referenced_table_name='admins')),
  'ALTER TABLE payment_correction_requests ADD CONSTRAINT `payment_correction_requests_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='cancelled_by' AND referenced_table_name='admins')),
  'ALTER TABLE payment_correction_requests ADD CONSTRAINT `payment_correction_requests_cancelled_by_foreign` FOREIGN KEY (`cancelled_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='order_id' AND referenced_table_name='merchant_orders')),
  'ALTER TABLE payment_correction_requests ADD CONSTRAINT `payment_correction_requests_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='requested_by' AND referenced_table_name='admins')),
  'ALTER TABLE payment_correction_requests ADD CONSTRAINT `payment_correction_requests_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `admins` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='payment_correction_requests' AND column_name='settlement_id' AND referenced_table_name='order_settlements')),
  'ALTER TABLE payment_correction_requests ADD CONSTRAINT `payment_correction_requests_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `order_settlements` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='order_settlement_histories' AND column_name='settlement_id' AND referenced_table_name='order_settlements')),
  'ALTER TABLE order_settlement_histories ADD CONSTRAINT `order_settlement_histories_settlement_id_foreign` FOREIGN KEY (`settlement_id`) REFERENCES `order_settlements` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='decided_by' AND referenced_table_name='admins')),
  'ALTER TABLE driver_collection_failure_reports ADD CONSTRAINT `driver_collection_failure_reports_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='driver_id' AND referenced_table_name='drivers')),
  'ALTER TABLE driver_collection_failure_reports ADD CONSTRAINT `driver_collection_failure_reports_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_reports' AND column_name='order_id' AND referenced_table_name='merchant_orders')),
  'ALTER TABLE driver_collection_failure_reports ADD CONSTRAINT `driver_collection_failure_reports_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `merchant_orders` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='driver_collection_failure_report_histories' AND column_name='report_id' AND referenced_table_name='driver_collection_failure_reports')),
  'ALTER TABLE driver_collection_failure_report_histories ADD CONSTRAINT `driver_collection_failure_report_histories_report_id_foreign` FOREIGN KEY (`report_id`) REFERENCES `driver_collection_failure_reports` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='item_id' AND referenced_table_name='items')),
  'ALTER TABLE product_reviews ADD CONSTRAINT `product_reviews_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='merchant_order_item_id' AND referenced_table_name='merchant_order_items')),
  'ALTER TABLE product_reviews ADD CONSTRAINT `product_reviews_merchant_order_item_id_foreign` FOREIGN KEY (`merchant_order_item_id`) REFERENCES `merchant_order_items` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='product_reviews' AND column_name='user_id' AND referenced_table_name='users')),
  'ALTER TABLE product_reviews ADD CONSTRAINT `product_reviews_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_requests' AND column_name='merchant_id' AND referenced_table_name='merchants')),
  'ALTER TABLE merchant_bank_account_requests ADD CONSTRAINT `merchant_bank_account_requests_merchant_id_foreign` FOREIGN KEY (`merchant_id`) REFERENCES `merchants` (`id`) ON UPDATE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='merchant_id' AND referenced_table_name='merchants')),
  'ALTER TABLE merchant_bank_account_logs ADD CONSTRAINT `merchant_bank_account_logs_merchant_id_foreign` FOREIGN KEY (`merchant_id`) REFERENCES `merchants` (`id`) ON UPDATE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (NOT EXISTS(SELECT 1 FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='merchant_bank_account_logs' AND column_name='request_id' AND referenced_table_name='merchant_bank_account_requests')),
  'ALTER TABLE merchant_bank_account_logs ADD CONSTRAINT `merchant_bank_account_logs_request_id_foreign` FOREIGN KEY (`request_id`) REFERENCES `merchant_bank_account_requests` (`id`) ON DELETE CASCADE', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='merchant_order_history' AND column_name='driver_id')),
  'UPDATE merchant_order_history SET changeable_id=driver_id, changeable_type=CONCAT(''Domain'',CHAR(92),''Driver'',CHAR(92),''Models'',CHAR(92),''Driver'') WHERE driver_id IS NOT NULL AND changeable_type IS NULL AND changeable_id IS NULL AND action IN (''driver-accept'',''driver-on-way'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

START TRANSACTION;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE merchant_ibans SET is_active=IF(is_temp=1,0,1), approved_at=IF(is_temp=0,COALESCE(approved_at,updated_at,created_at,NOW()),approved_at) WHERE @init_iban=1 AND is_temp IN (0,1)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- Permission definitions only. No employee or role is granted access.
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'INSERT INTO permissions (guard_name,name,team_type,group_name,group_name_ar,name_ar,created_at,updated_at)
SELECT v.guard_name,v.name,v.team_type,v.group_name,v.group_name_ar,v.name_ar,NOW(),NOW() FROM (
SELECT ''merchant_employee'' AS guard_name, ''show_coupons'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''coupons'' AS group_name, ''أكواد الخصم'' AS group_name_ar, ''عرض_أكواد الخصم'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''create_coupons'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''coupons'' AS group_name, ''أكواد الخصم'' AS group_name_ar, ''إنشاء_أكواد الخصم'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''edit_coupons'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''coupons'' AS group_name, ''أكواد الخصم'' AS group_name_ar, ''تعديل_أكواد الخصم'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''delete_coupons'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''coupons'' AS group_name, ''أكواد الخصم'' AS group_name_ar, ''تعطيل_أكواد الخصم'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''show_cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''cashbacks'' AS group_name, ''الكاش باك'' AS group_name_ar, ''عرض_الكاش باك'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''create_cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''cashbacks'' AS group_name, ''الكاش باك'' AS group_name_ar, ''إنشاء_الكاش باك'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''edit_cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''cashbacks'' AS group_name, ''الكاش باك'' AS group_name_ar, ''تعديل_الكاش باك'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''delete_cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''cashbacks'' AS group_name, ''الكاش باك'' AS group_name_ar, ''تعطيل_الكاش باك'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_coupons'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''coupons'' AS group_name, ''أكواد الخصم'' AS group_name_ar, ''عرض_أكواد الخصم'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''create_coupons'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''coupons'' AS group_name, ''أكواد الخصم'' AS group_name_ar, ''إنشاء_أكواد الخصم'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''edit_coupons'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''coupons'' AS group_name, ''أكواد الخصم'' AS group_name_ar, ''تعديل_أكواد الخصم'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''delete_coupons'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''coupons'' AS group_name, ''أكواد الخصم'' AS group_name_ar, ''تعطيل_أكواد الخصم'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''cashbacks'' AS group_name, ''الكاش باك'' AS group_name_ar, ''عرض_الكاش باك'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''create_cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''cashbacks'' AS group_name, ''الكاش باك'' AS group_name_ar, ''إنشاء_الكاش باك'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''edit_cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''cashbacks'' AS group_name, ''الكاش باك'' AS group_name_ar, ''تعديل_الكاش باك'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''delete_cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''cashbacks'' AS group_name, ''الكاش باك'' AS group_name_ar, ''تعطيل_الكاش باك'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_merchant coupons'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''merchant coupons'' AS group_name, ''كوبونات التجار'' AS group_name_ar, ''عرض_كوبونات التجار'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''create_merchant coupons'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''merchant coupons'' AS group_name, ''كوبونات التجار'' AS group_name_ar, ''إنشاء_كوبونات التجار'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''edit_merchant coupons'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''merchant coupons'' AS group_name, ''كوبونات التجار'' AS group_name_ar, ''تعديل_كوبونات التجار'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''delete_merchant coupons'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''merchant coupons'' AS group_name, ''كوبونات التجار'' AS group_name_ar, ''تعطيل_كوبونات التجار'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_merchant cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''merchant cashbacks'' AS group_name, ''كاش باك المتاجر'' AS group_name_ar, ''عرض_كاش باك المتاجر'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''create_merchant cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''merchant cashbacks'' AS group_name, ''كاش باك المتاجر'' AS group_name_ar, ''إنشاء_كاش باك المتاجر'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''edit_merchant cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''merchant cashbacks'' AS group_name, ''كاش باك المتاجر'' AS group_name_ar, ''تعديل_كاش باك المتاجر'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''delete_merchant cashbacks'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''merchant cashbacks'' AS group_name, ''كاش باك المتاجر'' AS group_name_ar, ''تعطيل_كاش باك المتاجر'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''show_products'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''products'' AS group_name, ''المنتجات'' AS group_name_ar, ''عرض_المنتجات'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''create_products'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''products'' AS group_name, ''المنتجات'' AS group_name_ar, ''إضافة_المنتجات'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''edit_products'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''products'' AS group_name, ''المنتجات'' AS group_name_ar, ''تعديل_المنتجات'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''delete_products'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''products'' AS group_name, ''المنتجات'' AS group_name_ar, ''حذف_المنتجات'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''accept_orders'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''orders'' AS group_name, ''الطلبات'' AS group_name_ar, ''قبول الطلبات_الطلبات'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''prepare_orders'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''orders'' AS group_name, ''الطلبات'' AS group_name_ar, ''بدء التجهيز وتحديث الجاهزية_الطلبات'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''cancel_orders'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''orders'' AS group_name, ''الطلبات'' AS group_name_ar, ''إلغاء الطلبات_الطلبات'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''receive returns_orders'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''orders'' AS group_name, ''الطلبات'' AS group_name_ar, ''تأكيد استلام المرتجعات_الطلبات'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''show_financial reports'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''financial reports'' AS group_name, ''التقارير المالية'' AS group_name_ar, ''عرض تقارير الطلبات_التقارير المالية'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''export_financial reports'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''financial reports'' AS group_name, ''التقارير المالية'' AS group_name_ar, ''تصدير التقارير_التقارير المالية'' AS name_ar
UNION ALL
SELECT ''merchant_employee'' AS guard_name, ''settlements_financial reports'' AS name, CONCAT(''Domain'',CHAR(92),''MarketPlace'',CHAR(92),''Models'',CHAR(92),''Merchant'') AS team_type, ''financial reports'' AS group_name, ''التقارير المالية'' AS group_name_ar, ''عرض التحصيل والتسويات والمستحقات_التقارير المالية'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_collection settings'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''collection settings'' AS group_name, ''إعدادات التحصيل'' AS group_name_ar, ''عرض_إعدادات التحصيل'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''edit_collection settings'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''collection settings'' AS group_name, ''إعدادات التحصيل'' AS group_name_ar, ''تعديل_إعدادات التحصيل'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_driver custody'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''driver custody'' AS group_name, ''عهد السائقين'' AS group_name_ar, ''عرض العهد وكشوف الحساب_عهد السائقين'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_settlements'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''settlements'' AS group_name, ''تسويات السائقين'' AS group_name_ar, ''عرض التسويات والمرفقات_تسويات السائقين'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''review_settlements'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''settlements'' AS group_name, ''تسويات السائقين'' AS group_name_ar, ''المراجعة والإرجاع والرفض_تسويات السائقين'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''approve_settlements'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''settlements'' AS group_name, ''تسويات السائقين'' AS group_name_ar, ''اعتماد التسويات_تسويات السائقين'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''correct_settlements'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''settlements'' AS group_name, ''تسويات السائقين'' AS group_name_ar, ''تصحيح الحركات المالية_تسويات السائقين'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_collection failures'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''collection failures'' AS group_name, ''بلاغات تعذر التحصيل والتسليم'' AS group_name_ar, ''عرض البلاغات_بلاغات تعذر التحصيل والتسليم'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''resolve_collection failures'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''collection failures'' AS group_name, ''بلاغات تعذر التحصيل والتسليم'' AS group_name_ar, ''توجيه إعادة المحاولة أو الإرجاع_بلاغات تعذر التحصيل والتسليم'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_bank accounts'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''bank accounts'' AS group_name, ''الحسابات البنكية للمتاجر'' AS group_name_ar, ''عرض الطلبات والشهادات_الحسابات البنكية للمتاجر'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''review_bank accounts'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''bank accounts'' AS group_name, ''الحسابات البنكية للمتاجر'' AS group_name_ar, ''اعتماد الطلبات أو رفضها_الحسابات البنكية للمتاجر'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_driver files'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''driver files'' AS group_name, ''ملفات السائقين'' AS group_name_ar, ''عرض المستندات_ملفات السائقين'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''edit_driver files'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''driver files'' AS group_name, ''ملفات السائقين'' AS group_name_ar, ''تحديث المستندات_ملفات السائقين'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''change status_order operations'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''order operations'' AS group_name, ''عمليات الطلبات'' AS group_name_ar, ''قبول الطلب وبدء التجهيز وتحديث الجاهزية_عمليات الطلبات'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''cancel_order operations'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''order operations'' AS group_name, ''عمليات الطلبات'' AS group_name_ar, ''إلغاء الطلبات_عمليات الطلبات'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''assign_order operations'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''order operations'' AS group_name, ''عمليات الطلبات'' AS group_name_ar, ''إسناد السائق_عمليات الطلبات'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''collect_order operations'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''order operations'' AS group_name, ''عمليات الطلبات'' AS group_name_ar, ''تأكيد التحصيل النقدي_عمليات الطلبات'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''edit_order operations'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''order operations'' AS group_name, ''عمليات الطلبات'' AS group_name_ar, ''تعديل الملاحظات وعلامات الطلب_عمليات الطلبات'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_product reviews'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''product reviews'' AS group_name, ''تقييمات المنتجات'' AS group_name_ar, ''عرض التقييمات_تقييمات المنتجات'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''review_product reviews'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''product reviews'' AS group_name, ''تقييمات المنتجات'' AS group_name_ar, ''اعتماد التقييمات أو رفضها_تقييمات المنتجات'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''show_technical support'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''technical support'' AS group_name, ''الدعم الفني'' AS group_name_ar, ''عرض بيانات الدعم_الدعم الفني'' AS name_ar
UNION ALL
SELECT ''admin'' AS guard_name, ''edit_technical support'' AS name, CONCAT(''Domain'',CHAR(92),''Admin'',CHAR(92),''Models'',CHAR(92),''Admin'') AS team_type, ''technical support'' AS group_name, ''الدعم الفني'' AS group_name_ar, ''تعديل بيانات الدعم_الدعم الفني'' AS name_ar
) AS v LEFT JOIN permissions p ON p.guard_name=v.guard_name AND p.name=v.name WHERE p.id IS NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- Existing Arabic labels only; leave custom labels untouched.
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE permissions SET name_ar=REPLACE(name_ar,''عرض التفاصيب'',''عرض التفاصيل''),group_name_ar=REPLACE(group_name_ar,''عرض التفاصيب'',''عرض التفاصيل'') WHERE guard_name=''admin'' AND (name_ar LIKE ''%عرض التفاصيب%'' OR group_name_ar=''عرض التفاصيب'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE permissions SET name_ar=REPLACE(name_ar,''عرض تقرير طلبات السائقيين'',''عرض تقرير طلبات السائقين''),group_name_ar=REPLACE(group_name_ar,''عرض تقرير طلبات السائقيين'',''عرض تقرير طلبات السائقين'') WHERE guard_name=''admin'' AND (name_ar LIKE ''%عرض تقرير طلبات السائقيين%'' OR group_name_ar=''عرض تقرير طلبات السائقيين'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE permissions SET name_ar=REPLACE(name_ar,''تصدير تقرير طلبات السائقيين'',''تصدير تقرير طلبات السائقين''),group_name_ar=REPLACE(group_name_ar,''تصدير تقرير طلبات السائقيين'',''تصدير تقرير طلبات السائقين'') WHERE guard_name=''admin'' AND (name_ar LIKE ''%تصدير تقرير طلبات السائقيين%'' OR group_name_ar=''تصدير تقرير طلبات السائقيين'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE permissions SET name_ar=REPLACE(name_ar,''تعديل المعلومات الاساسية'',''تعديل المعلومات الأساسية''),group_name_ar=REPLACE(group_name_ar,''تعديل المعلومات الاساسية'',''تعديل المعلومات الأساسية'') WHERE guard_name=''admin'' AND (name_ar LIKE ''%تعديل المعلومات الاساسية%'' OR group_name_ar=''تعديل المعلومات الاساسية'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE permissions SET name_ar=REPLACE(name_ar,''عرض محتوي صفحات التسجيل'',''عرض محتوى صفحات التسجيل''),group_name_ar=REPLACE(group_name_ar,''عرض محتوي صفحات التسجيل'',''عرض محتوى صفحات التسجيل'') WHERE guard_name=''admin'' AND (name_ar LIKE ''%عرض محتوي صفحات التسجيل%'' OR group_name_ar=''عرض محتوي صفحات التسجيل'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE permissions SET name_ar=REPLACE(name_ar,''تعديل محتوي صفحات التسجيل'',''تعديل محتوى صفحات التسجيل''),group_name_ar=REPLACE(group_name_ar,''تعديل محتوي صفحات التسجيل'',''تعديل محتوى صفحات التسجيل'') WHERE guard_name=''admin'' AND (name_ar LIKE ''%تعديل محتوي صفحات التسجيل%'' OR group_name_ar=''تعديل محتوي صفحات التسجيل'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE permissions SET name_ar=REPLACE(name_ar,''الأعدادات'',''الإعدادات''),group_name_ar=REPLACE(group_name_ar,''الأعدادات'',''الإعدادات'') WHERE guard_name=''admin'' AND (name_ar LIKE ''%الأعدادات%'' OR group_name_ar=''الأعدادات'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'UPDATE permissions SET name_ar=REPLACE(name_ar,''الكوبونات المحفظة'',''كوبونات المحفظة''),group_name_ar=REPLACE(group_name_ar,''الكوبونات المحفظة'',''كوبونات المحفظة'') WHERE guard_name=''admin'' AND (name_ar LIKE ''%الكوبونات المحفظة%'' OR group_name_ar=''الكوبونات المحفظة'')', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;

-- Register completed Laravel migrations without duplicates. Do not roll back this batch.
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'SET @fix_batch=(SELECT COALESCE(MAX(batch),0)+1 FROM migrations)', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'INSERT INTO migrations (migration,batch)
SELECT x.migration,@fix_batch FROM (
SELECT ''2023_10_03_130803_create_notifications_table'' AS migration
UNION ALL
SELECT ''2023_09_12_1513223_create_merchant_order_history_table'' AS migration
UNION ALL
SELECT ''2024_06_05_5413223_add_changed_by_to_merchant_order_history_table'' AS migration
UNION ALL
SELECT ''2023_10_24_182427_create_temp_orders_table'' AS migration
UNION ALL
SELECT ''2024_06_13_2134240_add_payment_commission_to_general_settings_table'' AS migration
UNION ALL
SELECT ''2026_11_17_125433_create_add_moyasar_keys_to_general_settingss_table'' AS migration
UNION ALL
SELECT ''2026_11_25_000000_add_technical_support_contacts_to_general_settings_table'' AS migration
UNION ALL
SELECT ''2026_11_16_014700_add_district_name_to_user_addresses_table'' AS migration
UNION ALL
SELECT ''2026_11_22_000002_add_request_config_to_services_table'' AS migration
UNION ALL
SELECT ''2026_11_23_000002_add_service_definition_fields_to_services_table'' AS migration
UNION ALL
SELECT ''2026_12_04_000001_add_service_detail_content_fields'' AS migration
UNION ALL
SELECT ''2026_12_10_000001_add_budget_mode_and_academic_major_other_to_educational_requests_table'' AS migration
UNION ALL
SELECT ''2026_11_16_000000_create_collection_settings_and_order_settlements_tables'' AS migration
UNION ALL
SELECT ''2026_11_16_000001_create_payment_correction_requests_table'' AS migration
UNION ALL
SELECT ''2026_11_16_000002_add_driver_custody_fields_to_refund_payments_table'' AS migration
UNION ALL
SELECT ''2026_11_16_000003_create_order_settlement_histories_table'' AS migration
UNION ALL
SELECT ''2026_11_16_000004_add_receipt_reconciliation_to_order_settlements'' AS migration
UNION ALL
SELECT ''2026_11_16_000005_create_driver_collection_failure_reports'' AS migration
UNION ALL
SELECT ''2026_11_16_000006_add_approved_financial_movement_corrections'' AS migration
UNION ALL
SELECT ''2026_11_17_000000_add_refund_execution_tracking'' AS migration
UNION ALL
SELECT ''2026_11_18_000000_add_driver_settlement_batch_fields'' AS migration
UNION ALL
SELECT ''2026_12_15_000001_add_failure_type_to_driver_collection_failure_reports'' AS migration
UNION ALL
SELECT ''2026_11_21_000001_create_product_reviews_table'' AS migration
UNION ALL
SELECT ''2026_11_27_000001_create_merchant_bank_account_requests_tables'' AS migration
UNION ALL
SELECT ''2026_12_21_000001_create_gateway_rate_history'' AS migration
UNION ALL
SELECT ''2026_12_21_000002_repair_driver_report_and_settlement_schema'' AS migration
UNION ALL
SELECT ''2026_12_21_000001_register_offer_permissions'' AS migration
UNION ALL
SELECT ''2026_12_21_000002_register_dashboard_permissions'' AS migration
UNION ALL
SELECT ''2026_11_09_000002_add_service_fields_to_educational_requests_table'' AS migration
UNION ALL
SELECT ''2026_11_12_000001_add_service_id_to_educational_requests_table'' AS migration
UNION ALL
SELECT ''2026_11_22_000003_add_taqa_request_details_to_educational_requests_table'' AS migration
) AS x LEFT JOIN migrations m ON m.migration=x.migration WHERE m.id IS NULL', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
COMMIT;
SET @fix_sql = IF(@fix_ok=1 AND (1),
  'SELECT DATABASE() AS target_database, (SELECT COUNT(*) FROM migrations WHERE migration IN (''2023_10_03_130803_create_notifications_table'',''2023_09_12_1513223_create_merchant_order_history_table'',''2024_06_05_5413223_add_changed_by_to_merchant_order_history_table'',''2023_10_24_182427_create_temp_orders_table'',''2024_06_13_2134240_add_payment_commission_to_general_settings_table'',''2026_11_17_125433_create_add_moyasar_keys_to_general_settingss_table'',''2026_11_25_000000_add_technical_support_contacts_to_general_settings_table'',''2026_11_16_014700_add_district_name_to_user_addresses_table'',''2026_11_22_000002_add_request_config_to_services_table'',''2026_11_23_000002_add_service_definition_fields_to_services_table'',''2026_12_04_000001_add_service_detail_content_fields'',''2026_12_10_000001_add_budget_mode_and_academic_major_other_to_educational_requests_table'',''2026_11_16_000000_create_collection_settings_and_order_settlements_tables'',''2026_11_16_000001_create_payment_correction_requests_table'',''2026_11_16_000002_add_driver_custody_fields_to_refund_payments_table'',''2026_11_16_000003_create_order_settlement_histories_table'',''2026_11_16_000004_add_receipt_reconciliation_to_order_settlements'',''2026_11_16_000005_create_driver_collection_failure_reports'',''2026_11_16_000006_add_approved_financial_movement_corrections'',''2026_11_17_000000_add_refund_execution_tracking'',''2026_11_18_000000_add_driver_settlement_batch_fields'',''2026_12_15_000001_add_failure_type_to_driver_collection_failure_reports'',''2026_11_21_000001_create_product_reviews_table'',''2026_11_27_000001_create_merchant_bank_account_requests_tables'',''2026_12_21_000001_create_gateway_rate_history'',''2026_12_21_000002_repair_driver_report_and_settlement_schema'',''2026_12_21_000001_register_offer_permissions'',''2026_12_21_000002_register_dashboard_permissions'',''2026_11_09_000002_add_service_fields_to_educational_requests_table'',''2026_11_12_000001_add_service_id_to_educational_requests_table'',''2026_11_22_000003_add_taqa_request_details_to_educational_requests_table'')) AS migrations_present, 31 AS migrations_expected, (SELECT COUNT(*) FROM permissions WHERE guard_name=''admin'' AND name=''assign_order operations'') AS driver_assignment_permission', 'DO 0');
PREPARE fix_stmt FROM @fix_sql;
EXECUTE fix_stmt;
DEALLOCATE PREPARE fix_stmt;
SELECT IF(@fix_ok=1,'CHECK MIGRATION COUNTS ABOVE','SKIPPED - CHECK DATABASE AND REQUIRED TABLES OR COLUMNS') AS patch_status;
