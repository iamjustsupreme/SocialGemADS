-- ============================================================================
-- SocialGem Ads Platform — V6 Hyper-Scale Enterprise Migration
-- Adds all 29 remaining enterprise features (except live stream monitor)
-- Safe & Idempotent
-- ============================================================================

USE `iamsuyya_myjourney`;

-- 1. Extend ad_accounts for Multi-Currency, Referrals, 2FA, VAT/Tax
ALTER TABLE `ad_accounts`
  MODIFY COLUMN `billing_currency` enum('USD','NGN','GBP','EUR','GHS','KES','ZAR') NOT NULL DEFAULT 'USD',
  ADD COLUMN IF NOT EXISTS `referral_code` varchar(24) DEFAULT NULL AFTER `tax_id`,
  ADD COLUMN IF NOT EXISTS `referred_by_account_id` bigint(20) unsigned DEFAULT NULL AFTER `referral_code`,
  ADD COLUMN IF NOT EXISTS `totp_enabled` tinyint(1) NOT NULL DEFAULT 0 AFTER `referred_by_account_id`,
  ADD COLUMN IF NOT EXISTS `totp_secret` varchar(64) DEFAULT NULL AFTER `totp_enabled`,
  ADD COLUMN IF NOT EXISTS `vat_rate_pct` decimal(5,2) NOT NULL DEFAULT 0.00 AFTER `totp_secret`;

ALTER TABLE `ad_accounts`
  ADD UNIQUE KEY IF NOT EXISTS `uniq_referral_code` (`referral_code`);

-- 2. Extend ad_creatives for Video Quartiles & AI Pre-Moderation Score
ALTER TABLE `ad_creatives`
  ADD COLUMN IF NOT EXISTS `video_q25` bigint(20) unsigned NOT NULL DEFAULT 0 AFTER `hides`,
  ADD COLUMN IF NOT EXISTS `video_q50` bigint(20) unsigned NOT NULL DEFAULT 0 AFTER `video_q25`,
  ADD COLUMN IF NOT EXISTS `video_q75` bigint(20) unsigned NOT NULL DEFAULT 0 AFTER `video_q50`,
  ADD COLUMN IF NOT EXISTS `video_q100` bigint(20) unsigned NOT NULL DEFAULT 0 AFTER `video_q75`,
  ADD COLUMN IF NOT EXISTS `ai_moderation_score` decimal(5,2) DEFAULT NULL AFTER `quality_score`,
  ADD COLUMN IF NOT EXISTS `ai_moderation_flags` text DEFAULT NULL AFTER `ai_moderation_score`;

-- 3. Extend ad_conversions for Multi-Touch Attribution Windows (View-Through vs Click-Through)
ALTER TABLE `ad_conversions`
  ADD COLUMN IF NOT EXISTS `attribution_type` enum('click_through','view_through') NOT NULL DEFAULT 'click_through' AFTER `source`,
  ADD COLUMN IF NOT EXISTS `attribution_window_days` tinyint(3) unsigned NOT NULL DEFAULT 7 AFTER `attribution_type`;

-- 4. GDPR / CCPA / NDPR Consent & TCF v2.2 Log
CREATE TABLE IF NOT EXISTS `ad_consent_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `visitor_hash` char(64) NOT NULL,
  `region` varchar(16) NOT NULL DEFAULT 'GLOBAL',
  `personalized_ads` tinyint(1) NOT NULL DEFAULT 1,
  `tcf_string` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_consent_visitor` (`visitor_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. DMCA / Trademark Takedown Reports
CREATE TABLE IF NOT EXISTS `ad_dmca_reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reporter_name` varchar(160) NOT NULL,
  `reporter_email` varchar(191) NOT NULL,
  `company_name` varchar(160) DEFAULT NULL,
  `report_type` enum('dmca','trademark','counterfeit','impersonation') NOT NULL DEFAULT 'dmca',
  `target_ad_ref` varchar(120) NOT NULL,
  `evidence_url` varchar(500) DEFAULT NULL,
  `description` text NOT NULL,
  `status` enum('open','under_review','taken_down','dismissed') NOT NULL DEFAULT 'open',
  `admin_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_dmca_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Automated Rules Engine (Auto-Pause / Bid Adjust)
CREATE TABLE IF NOT EXISTS `ad_automated_rules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `campaign_id` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL = apply to all active campaigns',
  `metric` enum('ctr_pct','spend_usd','cpc_usd','impressions') NOT NULL DEFAULT 'ctr_pct',
  `operator` enum('lt','gt') NOT NULL DEFAULT 'lt',
  `threshold_value` decimal(12,4) NOT NULL,
  `min_impressions` int(10) unsigned NOT NULL DEFAULT 500,
  `action_type` enum('pause_campaign','increase_bid_15pct','decrease_bid_15pct','notify_only') NOT NULL DEFAULT 'pause_campaign',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `times_triggered` int(10) unsigned NOT NULL DEFAULT 0,
  `last_triggered_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rules_acc` (`account_id`,`is_active`),
  CONSTRAINT `fk_rules_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Dynamic Creative Optimization (DCO Assets Matrix)
CREATE TABLE IF NOT EXISTS `ad_dco_assets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `campaign_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `asset_type` enum('headline','body','image','cta') NOT NULL,
  `asset_value` text NOT NULL,
  `impressions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_dco_camp` (`campaign_id`,`asset_type`,`is_active`),
  CONSTRAINT `fk_dco_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `ad_campaigns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Direct Flat-Rate Tidings Sponsorship Booking Calendar
CREATE TABLE IF NOT EXISTS `ad_sponsorship_bookings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `booking_date` date NOT NULL,
  `slot_type` enum('tidings_newsletter_takeover','socialgem_homepage_spotlight') NOT NULL DEFAULT 'tidings_newsletter_takeover',
  `price_usd` decimal(10,2) NOT NULL DEFAULT 150.00,
  `headline` varchar(180) NOT NULL,
  `body` text NOT NULL,
  `cta_url` varchar(500) NOT NULL,
  `media_url` varchar(500) DEFAULT NULL,
  `status` enum('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_slot_date` (`booking_date`,`slot_type`),
  KEY `idx_sb_acc` (`account_id`),
  CONSTRAINT `fk_sb_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Multi-Currency Daily FX Rates (Synced via Cron)
CREATE TABLE IF NOT EXISTS `ad_fx_rates` (
  `currency_code` varchar(6) NOT NULL,
  `rate_per_usd` decimal(14,4) NOT NULL,
  `symbol` varchar(8) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`currency_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ad_fx_rates` (`currency_code`, `rate_per_usd`, `symbol`) VALUES
  ('USD', 1.0000, '$'),
  ('NGN', 1600.0000, '₦'),
  ('GBP', 0.7900, '£'),
  ('EUR', 0.9200, '€'),
  ('GHS', 15.5000, '₵'),
  ('KES', 129.0000, 'KSh'),
  ('ZAR', 18.2000, 'R')
ON DUPLICATE KEY UPDATE `currency_code` = `currency_code`;

-- 10. Scheduled Automated Email Reports
CREATE TABLE IF NOT EXISTS `ad_scheduled_reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `recipient_email` varchar(191) NOT NULL,
  `frequency` enum('weekly','monthly') NOT NULL DEFAULT 'weekly',
  `report_scope` enum('advertiser','publisher','both') NOT NULL DEFAULT 'advertiser',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sr_active` (`is_active`,`frequency`),
  CONSTRAINT `fk_sr_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Stripe Chargebacks & Disputes Log
CREATE TABLE IF NOT EXISTS `ad_chargebacks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `provider` enum('stripe','paystack') NOT NULL DEFAULT 'stripe',
  `dispute_id` varchar(128) NOT NULL,
  `amount_usd` decimal(10,2) NOT NULL,
  `reason` varchar(120) DEFAULT NULL,
  `status` enum('open','won','lost') NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_dispute` (`dispute_id`),
  KEY `idx_cb_acc` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Advertiser Self-Serve Refund & Credit Note Requests
CREATE TABLE IF NOT EXISTS `ad_refund_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `amount_usd` decimal(10,2) NOT NULL,
  `reason` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `credit_note_number` varchar(40) DEFAULT NULL,
  `admin_note` text DEFAULT NULL,
  `processed_by` varchar(255) DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ref_acc` (`account_id`,`status`),
  CONSTRAINT `fk_ref_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Referral & Affiliate Program Ledger
CREATE TABLE IF NOT EXISTS `ad_referrals` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `referrer_account_id` bigint(20) unsigned NOT NULL,
  `referred_account_id` bigint(20) unsigned NOT NULL,
  `bonus_pct` decimal(5,2) NOT NULL DEFAULT 5.00,
  `total_bonus_earned_usd` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_referred` (`referred_account_id`),
  KEY `idx_referrer` (`referrer_account_id`),
  CONSTRAINT `fk_rf_referrer` FOREIGN KEY (`referrer_account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Public Developer REST API Keys
CREATE TABLE IF NOT EXISTS `ad_api_keys` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `key_prefix` varchar(20) NOT NULL,
  `key_hash` char(64) NOT NULL,
  `scopes` varchar(120) NOT NULL DEFAULT 'read,write',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `requests_count` bigint(20) unsigned NOT NULL DEFAULT 0,
  `last_used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_key_hash` (`key_hash`),
  KEY `idx_ak_acc` (`account_id`,`is_active`),
  CONSTRAINT `fk_ak_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. OpenRTB 2.5 Demand Partner Adapters
CREATE TABLE IF NOT EXISTS `ad_openrtb_partners` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `endpoint_url` varchar(500) NOT NULL,
  `auth_header` varchar(255) DEFAULT NULL,
  `bid_floor_cpm` decimal(8,2) NOT NULL DEFAULT 1.50,
  `timeout_ms` int(11) NOT NULL DEFAULT 180,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `total_wins` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Async Event Queue Buffer (For High-Volume Burst Absorption)
CREATE TABLE IF NOT EXISTS `ad_event_queue` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payload_json` longtext NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Hyper-Scale Settings
INSERT INTO `ad_platform_settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
  ('async_event_queue_enabled', '0', 'scale', 'Buffer tracking writes in ad_event_queue and flush in cron'),
  ('ai_premoderation_enabled', '1', 'moderation', 'Automatically score & flag policy-violating creatives on submit'),
  ('openrtb_enabled', '0', 'auction', 'Fan out unmatched publisher slots to configured OpenRTB 2.5 DSPs'),
  ('tidings_takeover_price_usd', '150.00', 'pricing', 'Flat-rate daily price for exclusive Tidings Newsletter Sponsorship'),
  ('referral_bonus_pct', '5.0', 'billing', 'Bonus ad credit % awarded to referrers on referred deposits'),
  ('default_vat_pct', '0.0', 'billing', 'Default VAT/GST % applied on advertiser invoices (e.g. 7.5 for NG VAT)'),
  ('gdpr_consent_banner_enabled', '1', 'privacy', 'Show GDPR/CCPA/NDPR Ad Choices & consent controls on publisher tags'),
  ('cdn_base_url', '', 'scale', 'Optional CDN base URL prefix for creative media & static assets')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;
