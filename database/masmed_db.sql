-- ============================================================
-- MASMED Parcel Hub System — Complete Database Schema
-- Generated for XAMPP MySQL
-- Encoding: UTF-8
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+08:00";

-- ============================================================
-- CREATE DATABASE
-- ============================================================
CREATE DATABASE IF NOT EXISTS `masmed_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `masmed_db`;

-- ============================================================
-- TABLE: users
-- ============================================================
CREATE TABLE IF NOT EXISTS `users` (
  `user_id`         INT(11)        NOT NULL AUTO_INCREMENT,
  `student_id`      VARCHAR(20)    DEFAULT NULL COMMENT 'e.g. 2021234567 — only for student role',
  `full_name`       VARCHAR(100)   NOT NULL,
  `email`           VARCHAR(100)   NOT NULL,
  `phone`           VARCHAR(20)    DEFAULT NULL,
  `password_hash`   VARCHAR(255)   NOT NULL,
  `role`            ENUM('student','staff','admin') NOT NULL DEFAULT 'student',
  `status`          ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
  `profile_picture` VARCHAR(255)   DEFAULT NULL,
  `created_at`      TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `last_login`      TIMESTAMP      NULL DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_email` (`email`),
  UNIQUE KEY `uq_student_id` (`student_id`),
  KEY `idx_role` (`role`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: locker_slots
-- ============================================================
CREATE TABLE IF NOT EXISTS `locker_slots` (
  `slot_id`    INT(11)       NOT NULL AUTO_INCREMENT,
  `slot_code`  VARCHAR(20)   NOT NULL COMMENT 'e.g. A-01, B-03',
  `location`   VARCHAR(100)  NOT NULL DEFAULT 'Main Hub',
  `size`       ENUM('small','medium','large') NOT NULL DEFAULT 'medium',
  `status`     ENUM('available','occupied','defective','reserved') NOT NULL DEFAULT 'available',
  `created_at` TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`slot_id`),
  UNIQUE KEY `uq_slot_code` (`slot_code`),
  KEY `idx_status` (`status`),
  KEY `idx_size` (`size`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: parcels
-- ============================================================
CREATE TABLE IF NOT EXISTS `parcels` (
  `parcel_id`        INT(11)       NOT NULL AUTO_INCREMENT,
  `tracking_number`  VARCHAR(100)  NOT NULL,
  `student_id`       INT(11)       NOT NULL COMMENT 'FK → users.user_id (student)',
  `slot_id`          INT(11)       DEFAULT NULL COMMENT 'FK → locker_slots.slot_id',
  `courier`          VARCHAR(100)  NOT NULL DEFAULT 'Unknown',
  `weight`           DECIMAL(8,2)  DEFAULT 0.00 COMMENT 'Weight in kg',
  `size`             ENUM('small','medium','large') NOT NULL DEFAULT 'medium',
  `description`      TEXT          DEFAULT NULL,
  `arrived_at`       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When staff registered the parcel',
  `collected_at`     TIMESTAMP     NULL DEFAULT NULL,
  `status`           ENUM('pending','stored','collected','unclaimed') NOT NULL DEFAULT 'pending',
  `qr_token`         VARCHAR(255)  DEFAULT NULL,
  `qr_expires_at`    TIMESTAMP     NULL DEFAULT NULL,
  `registered_by`    INT(11)       NOT NULL COMMENT 'FK → users.user_id (staff)',
  `created_at`       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`parcel_id`),
  UNIQUE KEY `uq_tracking_number` (`tracking_number`),
  UNIQUE KEY `uq_qr_token` (`qr_token`),
  KEY `idx_student_id` (`student_id`),
  KEY `idx_slot_id` (`slot_id`),
  KEY `idx_status` (`status`),
  KEY `idx_arrived_at` (`arrived_at`),
  CONSTRAINT `fk_parcel_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_parcel_slot` FOREIGN KEY (`slot_id`) REFERENCES `locker_slots` (`slot_id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_parcel_staff` FOREIGN KEY (`registered_by`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: payments
-- ============================================================
CREATE TABLE IF NOT EXISTS `payments` (
  `payment_id`     INT(11)        NOT NULL AUTO_INCREMENT,
  `parcel_id`      INT(11)        NOT NULL,
  `student_id`     INT(11)        NOT NULL,
  `base_fee`       DECIMAL(8,2)   NOT NULL DEFAULT 1.50 COMMENT 'Base collection fee',
  `late_days`      INT(11)        NOT NULL DEFAULT 0,
  `late_fee`       DECIMAL(8,2)   NOT NULL DEFAULT 0.00,
  `total_amount`   DECIMAL(8,2)   NOT NULL DEFAULT 1.50,
  `payment_method` ENUM('cash','online') NOT NULL DEFAULT 'cash',
  `payment_status` ENUM('pending','paid','waived') NOT NULL DEFAULT 'pending',
  `paid_at`        TIMESTAMP      NULL DEFAULT NULL,
  `receipt_number` VARCHAR(50)    DEFAULT NULL,
  `processed_by`   INT(11)        DEFAULT NULL COMMENT 'FK → users.user_id (staff)',
  `created_at`     TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `uq_receipt_number` (`receipt_number`),
  UNIQUE KEY `uq_parcel_payment` (`parcel_id`),
  KEY `idx_student_id` (`student_id`),
  KEY `idx_payment_status` (`payment_status`),
  KEY `idx_paid_at` (`paid_at`),
  CONSTRAINT `fk_payment_parcel` FOREIGN KEY (`parcel_id`) REFERENCES `parcels` (`parcel_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_staff` FOREIGN KEY (`processed_by`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: notifications
-- ============================================================
CREATE TABLE IF NOT EXISTS `notifications` (
  `notification_id` INT(11)       NOT NULL AUTO_INCREMENT,
  `user_id`         INT(11)       NOT NULL COMMENT 'Recipient user',
  `title`           VARCHAR(255)  NOT NULL,
  `message`         TEXT          NOT NULL,
  `type`            ENUM('parcel_arrived','reminder','collected','announcement') NOT NULL DEFAULT 'announcement',
  `is_read`         TINYINT(1)    NOT NULL DEFAULT 0,
  `created_at`      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_is_read` (`is_read`),
  KEY `idx_type` (`type`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: activity_log
-- ============================================================
CREATE TABLE IF NOT EXISTS `activity_log` (
  `log_id`      INT(11)      NOT NULL AUTO_INCREMENT,
  `user_id`     INT(11)      DEFAULT NULL COMMENT 'Actor — NULL for system actions',
  `action`      VARCHAR(100) NOT NULL,
  `description` TEXT         NOT NULL,
  `ip_address`  VARCHAR(45)  DEFAULT NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: settings
-- ============================================================
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_id`    INT(11)      NOT NULL AUTO_INCREMENT,
  `setting_key`   VARCHAR(100) NOT NULL,
  `setting_value` TEXT         NOT NULL,
  `updated_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_id`),
  UNIQUE KEY `uq_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: password_resets
-- ============================================================
CREATE TABLE IF NOT EXISTS `password_resets` (
  `reset_id`   INT(11)      NOT NULL AUTO_INCREMENT,
  `email`      VARCHAR(100) NOT NULL,
  `token`      VARCHAR(255) NOT NULL,
  `expires_at` TIMESTAMP    NOT NULL,
  `used`       TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`reset_id`),
  KEY `idx_email` (`email`),
  UNIQUE KEY `uq_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SAMPLE DATA
-- ============================================================

-- Default Settings
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('app_name', 'MASMED Parcel Hub'),
('free_days', '7'),
('base_fee', '1.50'),
('late_fee_per_day', '1.00'),
('qr_refresh_seconds', '60'),
('admin_email', 'admin@masmed.edu.my'),
('smtp_host', 'localhost'),
('smtp_port', '587'),
('maintenance_mode', '0');

-- Admin User (password: Admin@1234)
INSERT INTO `users` (`full_name`, `email`, `phone`, `password_hash`, `role`, `status`) VALUES
('System Administrator', 'admin@masmed.edu.my', '0123456789',
 '$2y$12$LhPMD7RV0LsG8BmrKsEuSe9GXHKhQ2KkXoZN9DqF1PaGQ7LsOdlKC', 'admin', 'active');

-- Staff User (password: Staff@1234)
INSERT INTO `users` (`full_name`, `email`, `phone`, `password_hash`, `role`, `status`) VALUES
('Ahmad Fadzil', 'staff@masmed.edu.my', '0112345678',
 '$2y$12$oBQm1.3sdq5pHf6GKmSlFO.P3B1RxA7LuLkXQXVe0JCTmknF8Lkzm', 'staff', 'active');

-- Student Users (password: Student@1234)
INSERT INTO `users` (`student_id`, `full_name`, `email`, `phone`, `password_hash`, `role`, `status`) VALUES
('2021234567', 'Nurul Farhana binti Azmi', 'nurul@student.masmed.edu.my', '0187654321',
 '$2y$12$u3GzH1oW7bMN5YVqLX7.TuXnrLKmJpF1dMzHqVfPZA0mZW8L3OoGu', 'student', 'active'),
('2021234568', 'Muhammad Haziq bin Roslan', 'haziq@student.masmed.edu.my', '0196543210',
 '$2y$12$u3GzH1oW7bMN5YVqLX7.TuXnrLKmJpF1dMzHqVfPZA0mZW8L3OoGu', 'student', 'active'),
('2021234569', 'Siti Aisyah binti Kamal', 'aisyah@student.masmed.edu.my', '0179876543',
 '$2y$12$u3GzH1oW7bMN5YVqLX7.TuXnrLKmJpF1dMzHqVfPZA0mZW8L3OoGu', 'student', 'active');

-- Locker Slots
INSERT INTO `locker_slots` (`slot_code`, `location`, `size`, `status`) VALUES
('A-01', 'Block A Ground Floor', 'small', 'available'),
('A-02', 'Block A Ground Floor', 'small', 'available'),
('A-03', 'Block A Ground Floor', 'medium', 'available'),
('A-04', 'Block A Ground Floor', 'medium', 'available'),
('A-05', 'Block A Ground Floor', 'large', 'available'),
('B-01', 'Block B Ground Floor', 'small', 'available'),
('B-02', 'Block B Ground Floor', 'small', 'defective'),
('B-03', 'Block B Ground Floor', 'medium', 'available'),
('B-04', 'Block B Ground Floor', 'medium', 'available'),
('B-05', 'Block B Ground Floor', 'large', 'available'),
('C-01', 'Block C Ground Floor', 'small', 'available'),
('C-02', 'Block C Ground Floor', 'medium', 'available'),
('C-03', 'Block C Ground Floor', 'large', 'available'),
('C-04', 'Block C Ground Floor', 'large', 'available'),
('C-05', 'Block C Ground Floor', 'large', 'available');

-- Sample Parcels (student_id=3 = Nurul, slot_id=3 = A-03, registered_by=2 = staff)
INSERT INTO `parcels`
  (`tracking_number`, `student_id`, `slot_id`, `courier`, `weight`, `size`, `description`, `arrived_at`, `status`, `registered_by`)
VALUES
('MY1234567890', 3, 3, 'Pos Laju', 1.20, 'medium', 'Online purchase from Shopee', DATE_SUB(NOW(), INTERVAL 10 DAY), 'stored', 2),
('MY9876543210', 4, 4, 'J&T Express', 0.50, 'small', 'Books', DATE_SUB(NOW(), INTERVAL 2 DAY), 'stored', 2),
('MY5555555555', 3, 5, 'DHL', 3.80, 'large', 'Electronics', DATE_SUB(NOW(), INTERVAL 15 DAY), 'collected', 2);

-- Update locker status for stored parcels
UPDATE `locker_slots` SET `status` = 'occupied' WHERE `slot_id` IN (3, 4);
-- Slot 5 freed after collection
UPDATE `locker_slots` SET `status` = 'available' WHERE `slot_id` = 5;

-- QR token for parcel MY1234567890 (parcel_id=1)
UPDATE `parcels` SET
  `qr_token` = 'SAMPLE_QR_TOKEN_PARCEL1_REPLACE_ON_FIRST_VIEW',
  `qr_expires_at` = DATE_ADD(NOW(), INTERVAL 60 SECOND)
WHERE `parcel_id` = 1;

-- Payments
INSERT INTO `payments`
  (`parcel_id`, `student_id`, `base_fee`, `late_days`, `late_fee`, `total_amount`, `payment_method`, `payment_status`, `paid_at`, `receipt_number`, `processed_by`)
VALUES
-- Parcel 1 (10 days old → 3 late days): 1.50 + 3.00 = 4.50 — PENDING
(1, 3, 1.50, 3, 3.00, 4.50, 'cash', 'pending', NULL, NULL, NULL),
-- Parcel 2 (2 days old → 0 late days): 1.50 — PENDING
(2, 4, 1.50, 0, 0.00, 1.50, 'cash', 'pending', NULL, NULL, NULL),
-- Parcel 3 (15 days → 8 late days → COLLECTED): PAID
(3, 3, 1.50, 8, 8.00, 9.50, 'cash', 'paid', DATE_SUB(NOW(), INTERVAL 1 DAY), 'RCP-2024-00001', 2);

-- Update collected_at for parcel 3
UPDATE `parcels` SET `collected_at` = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE `parcel_id` = 3;

-- Notifications
INSERT INTO `notifications` (`user_id`, `title`, `message`, `type`, `is_read`) VALUES
(3, 'Parcel Arrived!', 'Your parcel with tracking number MY1234567890 from Pos Laju has arrived and has been stored in locker A-03. Please collect it within 7 days to avoid late fees.', 'parcel_arrived', 0),
(3, 'Overdue Reminder', 'Your parcel MY1234567890 is overdue by 3 days. Please collect it as soon as possible. Current penalty: RM3.00.', 'reminder', 0),
(4, 'Parcel Arrived!', 'Your parcel with tracking number MY9876543210 from J&T Express has arrived and has been stored in locker B-04. Please collect it within 7 days to avoid late fees.', 'parcel_arrived', 0),
(3, 'Collection Confirmed', 'Your parcel MY5555555555 has been successfully collected. Thank you!', 'collected', 1),
(3, 'System Announcement', 'MASMED Parcel Hub operating hours: Monday–Friday, 8:00 AM – 5:00 PM. Saturday: 9:00 AM – 1:00 PM.', 'announcement', 1);

-- Activity Logs
INSERT INTO `activity_log` (`user_id`, `action`, `description`, `ip_address`) VALUES
(1, 'login', 'Admin logged in successfully.', '127.0.0.1'),
(2, 'login', 'Staff Ahmad Fadzil logged in successfully.', '127.0.0.1'),
(2, 'parcel_registered', 'Registered parcel MY1234567890 for student Nurul Farhana (2021234567). Locker A-03 assigned.', '127.0.0.1'),
(2, 'parcel_registered', 'Registered parcel MY9876543210 for student Muhammad Haziq (2021234568). Locker B-04 assigned.', '127.0.0.1'),
(2, 'parcel_registered', 'Registered parcel MY5555555555 for student Nurul Farhana (2021234567). Locker A-05 assigned.', '127.0.0.1'),
(3, 'login', 'Student Nurul Farhana logged in successfully.', '127.0.0.1'),
(2, 'collection_confirmed', 'Parcel MY5555555555 collected by Nurul Farhana (2021234567). Payment: RM9.50 received.', '127.0.0.1'),
(2, 'payment_processed', 'Payment of RM9.50 processed for parcel MY5555555555. Receipt: RCP-2024-00001.', '127.0.0.1');

-- ============================================================
-- END OF SCHEMA
-- ============================================================
