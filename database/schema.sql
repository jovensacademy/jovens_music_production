-- Jovens Academy — Masterclass Registration & Course Application System
-- Database: `music_production_ja`
-- MySQL 8 / MariaDB 10.4+ — utf8mb4, InnoDB, foreign keys, PDO prepared statements only.

CREATE DATABASE IF NOT EXISTS `music_production_ja`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `music_production_ja`;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ---------------------------------------------------------------------------
-- Admin users
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_username` (`username`),
  UNIQUE KEY `uq_admins_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Geography reference
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `countries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` CHAR(2) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `phone_code` VARCHAR(8) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_countries_code` (`code`),
  UNIQUE KEY `uq_countries_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `states` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `country_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `code` VARCHAR(10) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_states_country_name` (`country_id`, `name`),
  KEY `idx_states_country` (`country_id`),
  CONSTRAINT `fk_states_country` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cities` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `state_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cities_state_name` (`state_id`, `name`),
  KEY `idx_cities_state` (`state_id`),
  CONSTRAINT `fk_cities_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Masterclass schedule (independent per country: India / USA / Canada)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `masterclass_sessions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `country_code` CHAR(2) NOT NULL,
  `country` VARCHAR(50) NOT NULL,
  `region` VARCHAR(100) NULL DEFAULT NULL,
  `title` VARCHAR(150) NOT NULL,
  `session_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `timezone` VARCHAR(64) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_country_active` (`country_code`, `is_active`, `session_date`, `start_time`),
  KEY `idx_sessions_date` (`session_date`),
  CONSTRAINT `fk_sessions_country` FOREIGN KEY (`country_code`) REFERENCES `countries` (`code`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Masterclass registrations
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `masterclass_registrations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `phone_country_code` VARCHAR(8) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `country` VARCHAR(50) NOT NULL,
  `state` VARCHAR(100) NOT NULL,
  `city` VARCHAR(100) NOT NULL,
  `pincode` VARCHAR(12) NOT NULL,
  `specialization` VARCHAR(100) NOT NULL,
  `masterclass_session_id` INT UNSIGNED NOT NULL,
  `timezone` VARCHAR(64) NOT NULL,
  `local_time` VARCHAR(40) NOT NULL,
  `latitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `location_source` ENUM('gps','pincode','ip','manual') NOT NULL DEFAULT 'manual',
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` VARCHAR(500) NULL DEFAULT NULL,
  `status` ENUM('new','contacted','enrolled','rejected') NOT NULL DEFAULT 'new',
  `google_sheet_sync_status` ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
  `google_sheet_error` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mr_email` (`email`),
  KEY `idx_mr_created_at` (`created_at`),
  KEY `idx_mr_country` (`country`),
  KEY `idx_mr_session` (`masterclass_session_id`),
  KEY `idx_mr_status` (`status`),
  KEY `idx_mr_sync` (`google_sheet_sync_status`),
  KEY `idx_mr_ip_created` (`ip_address`, `created_at`),
  CONSTRAINT `fk_mr_session` FOREIGN KEY (`masterclass_session_id`) REFERENCES `masterclass_sessions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Course applications
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `course_applications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `phone` VARCHAR(25) NOT NULL,
  `dob` DATE NOT NULL,
  `country` VARCHAR(50) NOT NULL,
  `specialization` VARCHAR(100) NOT NULL,
  `course_opted` VARCHAR(60) NOT NULL,
  `message` TEXT NULL DEFAULT NULL,
  `verification_code` CHAR(2) NOT NULL DEFAULT '',
  `timezone` VARCHAR(64) NOT NULL,
  `local_time` VARCHAR(40) NOT NULL,
  `latitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10,7) NULL DEFAULT NULL,
  `location_source` ENUM('gps','pincode','ip','manual') NOT NULL DEFAULT 'manual',
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` VARCHAR(500) NULL DEFAULT NULL,
  `status` ENUM('new','contacted','enrolled','rejected') NOT NULL DEFAULT 'new',
  `google_sheet_sync_status` ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
  `google_sheet_error` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ca_email` (`email`),
  KEY `idx_ca_created_at` (`created_at`),
  KEY `idx_ca_country` (`country`),
  KEY `idx_ca_course` (`course_opted`),
  KEY `idx_ca_status` (`status`),
  KEY `idx_ca_sync` (`google_sheet_sync_status`),
  KEY `idx_ca_ip_created` (`ip_address`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Admin activity log
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity` VARCHAR(60) NULL DEFAULT NULL,
  `entity_id` INT UNSIGNED NULL DEFAULT NULL,
  `meta_json` JSON NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aal_admin` (`admin_id`),
  KEY `idx_aal_created_at` (`created_at`),
  KEY `idx_aal_entity` (`entity`, `entity_id`),
  CONSTRAINT `fk_aal_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Google Sheets sync log
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `google_sheet_sync_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enquiry_type` ENUM('masterclass','course') NOT NULL,
  `enquiry_id` INT UNSIGNED NOT NULL,
  `status` ENUM('success','failed') NOT NULL,
  `error_message` TEXT NULL DEFAULT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gsl_enquiry` (`enquiry_type`, `enquiry_id`),
  KEY `idx_gsl_status` (`status`),
  KEY `idx_gsl_attempted_at` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Login attempts (admin brute-force lockout + audit)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `username` VARCHAR(190) NULL DEFAULT NULL,
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_la_ip_user_time` (`ip_address`, `username`, `attempted_at`),
  KEY `idx_la_time` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Per-IP rate limiting
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rate_limits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bucket` VARCHAR(40) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rl_bucket_ip_time` (`bucket`, `ip_address`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Short-lived cache for reverse geocoding / IP lookups
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `location_cache` (
  `cache_key` VARCHAR(191) NOT NULL,
  `payload` MEDIUMTEXT NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`cache_key`),
  KEY `idx_lc_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
