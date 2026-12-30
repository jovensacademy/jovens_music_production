-- Jovens Academy Music Production Enquiry & Course Application System
-- Database: music_production_ja

CREATE DATABASE IF NOT EXISTS `music_production_ja`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `music_production_ja`;

-- 1. Admins
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(100) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('super_admin', 'admin', 'staff') NOT NULL DEFAULT 'admin',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `failed_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL DEFAULT NULL,
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Countries
CREATE TABLE IF NOT EXISTS `countries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `iso2` CHAR(2) NOT NULL,
  `phone_code` VARCHAR(10) NOT NULL,
  `default_timezone` VARCHAR(64) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_countries_iso2` (`iso2`),
  UNIQUE KEY `uq_countries_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. States
CREATE TABLE IF NOT EXISTS `states` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `country_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `code` VARCHAR(20) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_states_country_id` (`country_id`),
  UNIQUE KEY `uq_states_country_name` (`country_id`, `name`),
  CONSTRAINT `fk_states_country` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Cities
CREATE TABLE IF NOT EXISTS `cities` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `state_id` INT UNSIGNED NOT NULL,
  `country_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cities_state_id` (`state_id`),
  KEY `idx_cities_country_id` (`country_id`),
  CONSTRAINT `fk_cities_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cities_country` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Masterclasses
CREATE TABLE IF NOT EXISTS `masterclasses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(220) NOT NULL,
  `instructor_name` VARCHAR(150) NOT NULL DEFAULT 'Jovens Academy Faculty',
  `description` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `registration_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_masterclasses_slug` (`slug`),
  KEY `idx_masterclasses_active` (`is_active`, `registration_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Country-wise Masterclass Schedules
CREATE TABLE IF NOT EXISTS `masterclass_country_schedules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `masterclass_id` INT UNSIGNED NOT NULL,
  `country_id` INT UNSIGNED NOT NULL,
  `webinar_date` DATE NOT NULL,
  `webinar_time` TIME NOT NULL,
  `timezone` VARCHAR(64) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `registration_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mcs_masterclass_country` (`masterclass_id`, `country_id`),
  KEY `idx_mcs_country_active` (`country_id`, `is_active`, `registration_enabled`),
  CONSTRAINT `fk_mcs_masterclass` FOREIGN KEY (`masterclass_id`) REFERENCES `masterclasses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mcs_country` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Masterclass Enquiries
CREATE TABLE IF NOT EXISTS `masterclass_enquiries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `masterclass_id` INT UNSIGNED NOT NULL,
  `schedule_id` INT UNSIGNED NULL DEFAULT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(180) NOT NULL,
  `country_code` VARCHAR(10) NOT NULL,
  `phone_number` VARCHAR(30) NOT NULL,
  `country_id` INT UNSIGNED NOT NULL,
  `country_name` VARCHAR(100) NOT NULL,
  `state_name` VARCHAR(120) NOT NULL,
  `city_name` VARCHAR(120) NOT NULL,
  `pin_code` VARCHAR(20) NOT NULL,
  `preferred_date` DATE NULL DEFAULT NULL,
  `preferred_time` VARCHAR(30) NULL DEFAULT NULL,
  `browser_timezone` VARCHAR(64) NULL DEFAULT NULL,
  `selected_timezone` VARCHAR(64) NOT NULL,
  `geolocation_permission` ENUM('granted', 'denied', 'unavailable', 'not_requested') NOT NULL DEFAULT 'not_requested',
  `latitude` DECIMAL(10, 7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10, 7) NULL DEFAULT NULL,
  `location_source` ENUM('auto', 'manual') NOT NULL DEFAULT 'manual',
  `status` ENUM('New', 'Contacted', 'Interested', 'Converted', 'Not Interested') NOT NULL DEFAULT 'New',
  `google_sheet_sync_status` ENUM('pending', 'synced', 'failed') NOT NULL DEFAULT 'pending',
  `google_sheet_synced_at` DATETIME NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_me_email_masterclass` (`email`, `masterclass_id`),
  KEY `idx_me_country_id` (`country_id`),
  KEY `idx_me_status` (`status`),
  KEY `idx_me_created_at` (`created_at`),
  KEY `idx_me_sync_status` (`google_sheet_sync_status`),
  CONSTRAINT `fk_me_masterclass` FOREIGN KEY (`masterclass_id`) REFERENCES `masterclasses` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_me_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `masterclass_country_schedules` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_me_country` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Course Applications
CREATE TABLE IF NOT EXISTS `course_applications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(180) NOT NULL,
  `country_code` VARCHAR(10) NOT NULL,
  `phone_number` VARCHAR(30) NOT NULL,
  `country_id` INT UNSIGNED NOT NULL,
  `country_name` VARCHAR(100) NOT NULL,
  `state_name` VARCHAR(120) NOT NULL,
  `city_name` VARCHAR(120) NOT NULL,
  `pin_code` VARCHAR(20) NOT NULL,
  `selected_course` VARCHAR(150) NOT NULL,
  `application_type` VARCHAR(80) NOT NULL DEFAULT 'Course Application',
  `experience_level` VARCHAR(80) NULL DEFAULT NULL,
  `preferred_batch` VARCHAR(80) NULL DEFAULT NULL,
  `goals` TEXT NULL,
  `browser_timezone` VARCHAR(64) NULL DEFAULT NULL,
  `selected_timezone` VARCHAR(64) NOT NULL,
  `geolocation_permission` ENUM('granted', 'denied', 'unavailable', 'not_requested') NOT NULL DEFAULT 'not_requested',
  `latitude` DECIMAL(10, 7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10, 7) NULL DEFAULT NULL,
  `location_source` ENUM('auto', 'manual') NOT NULL DEFAULT 'manual',
  `status` ENUM('New', 'Contacted', 'Interested', 'Converted', 'Not Interested') NOT NULL DEFAULT 'New',
  `google_sheet_sync_status` ENUM('pending', 'synced', 'failed') NOT NULL DEFAULT 'pending',
  `google_sheet_synced_at` DATETIME NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ca_email_course` (`email`, `selected_course`),
  KEY `idx_ca_country_id` (`country_id`),
  KEY `idx_ca_status` (`status`),
  KEY `idx_ca_created_at` (`created_at`),
  KEY `idx_ca_sync_status` (`google_sheet_sync_status`),
  CONSTRAINT `fk_ca_country` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Admin Activity Logs
CREATE TABLE IF NOT EXISTS `admin_activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(80) NULL DEFAULT NULL,
  `entity_id` INT UNSIGNED NULL DEFAULT NULL,
  `details` TEXT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aal_admin_id` (`admin_id`),
  KEY `idx_aal_created_at` (`created_at`),
  CONSTRAINT `fk_aal_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Google Sheet Sync Logs
CREATE TABLE IF NOT EXISTS `google_sheet_sync_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` ENUM('masterclass_enquiry', 'course_application') NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL,
  `sheet_type` ENUM('masterclass', 'course') NOT NULL,
  `status` ENUM('pending', 'synced', 'failed') NOT NULL DEFAULT 'pending',
  `request_payload` MEDIUMTEXT NULL,
  `response_payload` MEDIUMTEXT NULL,
  `error_message` TEXT NULL,
  `retry_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_attempt_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gssl_entity` (`entity_type`, `entity_id`),
  KEY `idx_gssl_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Countries: India, United States, Canada
INSERT INTO `countries` (`name`, `iso2`, `phone_code`, `default_timezone`, `is_active`) VALUES
  ('India', 'IN', '+91', 'Asia/Kolkata', 1),
  ('United States', 'US', '+1', 'America/New_York', 1),
  ('Canada', 'CA', '+1', 'America/Toronto', 1)
ON DUPLICATE KEY UPDATE
  `phone_code` = VALUES(`phone_code`),
  `default_timezone` = VALUES(`default_timezone`);

-- Seed Sample Masterclasses
INSERT INTO `masterclasses` (`title`, `slug`, `instructor_name`, `description`, `is_active`, `registration_enabled`) VALUES
  ('Music Production 101', 'music-production-101', 'Jovens Academy Faculty', 'Learn the fundamentals of DAW workflow, beat making, arrangement, and vocal recording in this live interactive session.', 1, 1),
  ('Mixing & Mastering Essentials', 'mixing-mastering-essentials', 'Jovens Academy Faculty', 'Discover EQ, compression, spatial effects, and mastering chains to make your tracks radio-ready.', 1, 1),
  ('Beat Making & Sound Design', 'beat-making-sound-design', 'Jovens Academy Faculty', 'Craft punchy drums, lush synths, and signature sounds from scratch.', 1, 1)
ON DUPLICATE KEY UPDATE
  `title` = VALUES(`title`);

-- Seed Country-wise Schedules (India, USA, Canada)
INSERT IGNORE INTO `masterclass_country_schedules` (`masterclass_id`, `country_id`, `webinar_date`, `webinar_time`, `timezone`, `is_active`, `registration_enabled`)
SELECT m.id, c.id, '2026-01-12', '10:00:00',
  CASE c.iso2
    WHEN 'IN' THEN 'Asia/Kolkata'
    WHEN 'US' THEN 'America/New_York'
    WHEN 'CA' THEN 'America/Toronto'
  END,
  1, 1
FROM `masterclasses` m
CROSS JOIN `countries` c
WHERE m.slug = 'music-production-101';

INSERT IGNORE INTO `masterclass_country_schedules` (`masterclass_id`, `country_id`, `webinar_date`, `webinar_time`, `timezone`, `is_active`, `registration_enabled`)
SELECT m.id, c.id, '2026-01-19', '19:00:00',
  CASE c.iso2
    WHEN 'IN' THEN 'Asia/Kolkata'
    WHEN 'US' THEN 'America/New_York'
    WHEN 'CA' THEN 'America/Toronto'
  END,
  1, 1
FROM `masterclasses` m
CROSS JOIN `countries` c
WHERE m.slug = 'mixing-mastering-essentials';
