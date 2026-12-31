-- ============================================================================
-- SocialGem Ads Platform — V4 Production Hardening Migration
-- Adds:
--  - IP Geolocation cache (ad_geo_cache)
--  - Transactional Email log (ad_email_logs) + Mailer settings
--  - Publisher KYC & Tax Verification (ad_publisher_kyc)
--  - ads.txt verification column on ad_publisher_sites
--  - Rate-limiting table (ad_rate_limits)
--  - Low-balance alert tracking on ad_accounts
--  - Cron secret & App secret settings
-- ============================================================================

USE `iamsuyya_myjourney`;

-- 1. IP Geolocation Cache (7-day TTL, avoids external lookups per request)
CREATE TABLE IF NOT EXISTS `ad_geo_cache` (
  `ip_hash` char(64) NOT NULL,
  `country_code` varchar(4) NOT NULL DEFAULT '',
  `region` varchar(80) DEFAULT NULL,
  `city` varchar(80) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`ip_hash`),
  KEY `idx_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Server-Side Sliding-Window Rate Limiter
CREATE TABLE IF NOT EXISTS `ad_rate_limits` (
  `bucket_key` char(64) NOT NULL,
  `hits` int(10) unsigned NOT NULL DEFAULT 1,
  `window_start` int(10) unsigned NOT NULL,
  PRIMARY KEY (`bucket_key`),
  KEY `idx_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Transactional Email Delivery Log
CREATE TABLE IF NOT EXISTS `ad_email_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned DEFAULT NULL,
  `recipient_email` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `template` varchar(60) NOT NULL DEFAULT 'general',
  `provider` varchar(30) NOT NULL DEFAULT 'php_mail',
  `status` enum('sent','failed','skipped') NOT NULL DEFAULT 'sent',
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_acc_time` (`account_id`,`created_at`),
  KEY `idx_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Publisher KYC & Tax Verification Profile
CREATE TABLE IF NOT EXISTS `ad_publisher_kyc` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `entity_type` enum('individual','business') NOT NULL DEFAULT 'individual',
  `legal_name` varchar(191) NOT NULL,
  `business_name` varchar(191) DEFAULT NULL,
  `country` varchar(4) NOT NULL DEFAULT 'US',
  `address` varchar(255) NOT NULL,
  `tax_id` varchar(80) DEFAULT NULL,
  `id_type` enum('national_id','passport','drivers_license','business_reg') NOT NULL DEFAULT 'national_id',
  `id_number_last4` varchar(16) DEFAULT NULL,
  `payout_method` enum('bank_transfer','payoneer','wise','paypal') NOT NULL DEFAULT 'bank_transfer',
  `payout_details` varchar(255) NOT NULL,
  `status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `review_note` text DEFAULT NULL,
  `reviewed_by` varchar(255) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_kyc_account` (`account_id`),
  KEY `idx_kyc_status` (`status`),
  CONSTRAINT `fk_kyc_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Extend Publisher Sites for ads.txt & Meta Verification
ALTER TABLE `ad_publisher_sites`
  ADD COLUMN IF NOT EXISTS `ads_txt_verified` tinyint(1) NOT NULL DEFAULT 0 AFTER `is_verified`,
  ADD COLUMN IF NOT EXISTS `verified_at` datetime DEFAULT NULL AFTER `ads_txt_verified`;

-- 6. Track Low-Balance Email Alerts on Accounts
ALTER TABLE `ad_accounts`
  ADD COLUMN IF NOT EXISTS `low_balance_notified_at` datetime DEFAULT NULL AFTER `restricted_at`;

-- 7. Production Security, Email & Cron Settings
INSERT INTO `ad_platform_settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
  ('require_signed_ad_tokens', '1', 'security', 'Require HMAC-signed serve tokens on click/impression tracking'),
  ('rate_limit_enabled', '1', 'security', 'Enable server-side IP rate limiting on public endpoints'),
  ('app_read_api_secret', '', 'security', 'Optional shared secret header X-SG-App-Secret for journal_read.php'),
  ('cron_secret_key', 'change-this-cron-key-2026', 'security', 'Secret key for running /cron/maintenance.php over HTTP'),
  ('require_kyc_for_payout', '0', 'publishers', 'Require verified KYC before publisher can request payout'),
  ('email_enabled', '1', 'email', 'Send transactional HTML emails for approvals, deposits & alerts'),
  ('email_provider', 'php_mail', 'email', 'Email transport: php_mail or resend'),
  ('resend_api_key', '', 'email', 'Resend.com API key (if email_provider = resend)'),
  ('email_from_address', 'ads@socialgem.net', 'email', 'Sender email address'),
  ('email_from_name', 'SocialGem Ads', 'email', 'Sender display name'),
  ('low_balance_alert_usd', '5.00', 'billing', 'Send low balance email alert when wallet drops below this USD amount')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;
