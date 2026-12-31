-- ============================================================================
-- SocialGem Ads Platform — V2 Upgrade Migration
-- Run this on iamsuyya_myjourney (safe & idempotent; uses IF NOT EXISTS)
-- Adds:
--  - Publisher Network (sites, ad units, Net-30 earnings, $50 min payouts)
--  - Stripe & Paystack admin settings + NG advertiser currency lock (NGN/USD)
--  - Placements: tidings (always on), socialgem_app, publisher_network
--  - Formats: story_ad, interstitial
--  - Billing: CPC & CPM only (removes CPA)
--  - FraudGuard risk scoring, auto-restriction & page URL/content tracking
-- ============================================================================

USE `iamsuyya_myjourney`;

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Extend ad_accounts for NG Currency Lock & Risk Scoring
-- ----------------------------------------------------------------------------
ALTER TABLE `ad_accounts`
  ADD COLUMN IF NOT EXISTS `billing_currency` enum('USD','NGN') NOT NULL DEFAULT 'USD' AFTER `country`,
  ADD COLUMN IF NOT EXISTS `currency_locked` tinyint(1) NOT NULL DEFAULT 0 AFTER `billing_currency`,
  ADD COLUMN IF NOT EXISTS `onboarding_completed` tinyint(1) NOT NULL DEFAULT 0 AFTER `currency_locked`,
  ADD COLUMN IF NOT EXISTS `risk_score` int(11) NOT NULL DEFAULT 0 AFTER `onboarding_completed`,
  ADD COLUMN IF NOT EXISTS `is_flagged` tinyint(1) NOT NULL DEFAULT 0 AFTER `risk_score`,
  ADD COLUMN IF NOT EXISTS `flag_reason` varchar(255) DEFAULT NULL AFTER `is_flagged`,
  ADD COLUMN IF NOT EXISTS `restricted_at` datetime DEFAULT NULL AFTER `flag_reason`;

-- ----------------------------------------------------------------------------
-- 2. Extend ad_sets & ad_creatives for v2 Placements (CPC/CPM) & Formats (story_ad/interstitial)
-- ----------------------------------------------------------------------------
UPDATE `ad_sets` SET `billing_model` = 'cpc' WHERE `billing_model` = 'cpa';
ALTER TABLE `ad_sets`
  MODIFY COLUMN `billing_model` enum('cpm','cpc') NOT NULL DEFAULT 'cpc';

UPDATE `ad_creatives` SET `format` = 'story_ad' WHERE `format` IN ('native_story','journal_promo','spotlight_card');
UPDATE `ad_creatives` SET `format` = 'interstitial' WHERE `format` = 'inline_banner';
ALTER TABLE `ad_creatives`
  MODIFY COLUMN `format` enum('story_ad','interstitial') NOT NULL DEFAULT 'story_ad',
  ADD COLUMN IF NOT EXISTS `invalid_clicks` bigint(20) unsigned NOT NULL DEFAULT 0 AFTER `clicks`;

-- ----------------------------------------------------------------------------
-- 3. Extend ad_events for Deep Analytics & Contextual Publisher Tracking
-- ----------------------------------------------------------------------------
ALTER TABLE `ad_events`
  ADD COLUMN IF NOT EXISTS `publisher_site_id` bigint(20) unsigned DEFAULT NULL AFTER `account_id`,
  ADD COLUMN IF NOT EXISTS `ad_unit_id` bigint(20) unsigned DEFAULT NULL AFTER `publisher_site_id`,
  ADD COLUMN IF NOT EXISTS `ad_format` enum('story_ad','interstitial') NOT NULL DEFAULT 'story_ad' AFTER `placement`,
  ADD COLUMN IF NOT EXISTS `page_url` varchar(500) DEFAULT NULL AFTER `context_note_id`,
  ADD COLUMN IF NOT EXISTS `page_title` varchar(255) DEFAULT NULL AFTER `page_url`,
  ADD COLUMN IF NOT EXISTS `publisher_earning_usd` decimal(10,5) NOT NULL DEFAULT 0.00000 AFTER `charged_usd`,
  ADD COLUMN IF NOT EXISTS `time_to_click_ms` int(10) unsigned DEFAULT NULL AFTER `dwell_seconds`,
  ADD COLUMN IF NOT EXISTS `fraud_reason` varchar(120) DEFAULT NULL AFTER `is_valid`,
  ADD COLUMN IF NOT EXISTS `visitor_token_hash` char(64) DEFAULT NULL AFTER `ua_hash`;

ALTER TABLE `ad_events`
  ADD KEY IF NOT EXISTS `idx_pub_site_time` (`publisher_site_id`,`event_type`,`created_at`),
  ADD KEY IF NOT EXISTS `idx_format_time` (`ad_format`,`created_at`),
  ADD KEY IF NOT EXISTS `idx_visitor_fraud` (`visitor_token_hash`,`creative_id`,`created_at`),
  ADD KEY IF NOT EXISTS `idx_country_time` (`country`,`created_at`);

-- ----------------------------------------------------------------------------
-- 4. Extend ad_daily_stats for Format, Invalid Clicks & Revenue
-- ----------------------------------------------------------------------------
ALTER TABLE `ad_daily_stats`
  ADD COLUMN IF NOT EXISTS `ad_format` enum('story_ad','interstitial') NOT NULL DEFAULT 'story_ad' AFTER `placement`,
  ADD COLUMN IF NOT EXISTS `invalid_clicks` int(10) unsigned NOT NULL DEFAULT 0 AFTER `clicks`,
  ADD COLUMN IF NOT EXISTS `publisher_earning_usd` decimal(12,4) NOT NULL DEFAULT 0.0000 AFTER `spend_usd`;

-- ----------------------------------------------------------------------------
-- 5. Publisher Sites (AdSense-Style Website Monetization + Review Queue)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_publisher_sites` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `domain` varchar(191) NOT NULL,
  `site_name` varchar(191) NOT NULL,
  `category` varchar(80) NOT NULL DEFAULT 'General',
  `description` text DEFAULT NULL,
  `language` varchar(16) NOT NULL DEFAULT 'en',
  `monthly_pageviews_est` varchar(40) DEFAULT NULL,
  `verify_token` varchar(64) NOT NULL,
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pending','approved','rejected','changes_requested','suspended') NOT NULL DEFAULT 'pending',
  `rejection_reason_code` varchar(80) DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `reviewed_by` varchar(255) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `ads_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `story_ads_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `interstitial_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `risk_score` int(11) NOT NULL DEFAULT 0,
  `is_flagged` tinyint(1) NOT NULL DEFAULT 0,
  `flag_reason` varchar(255) DEFAULT NULL,
  `total_impressions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_invalid_clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_earnings_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `last_seen_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pub_domain` (`domain`),
  KEY `idx_pub_account` (`account_id`),
  KEY `idx_pub_status` (`status`,`created_at`),
  KEY `idx_pub_risk` (`is_flagged`,`risk_score`),
  CONSTRAINT `fk_pub_sites_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Publisher Ad Units (Story Ad & Interstitial Embeds)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_publisher_units` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `site_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `unit_key` varchar(40) NOT NULL,
  `name` varchar(120) NOT NULL,
  `format` enum('story_ad','interstitial') NOT NULL DEFAULT 'story_ad',
  `status` enum('active','paused') NOT NULL DEFAULT 'active',
  `theme` enum('light','dark','auto') NOT NULL DEFAULT 'auto',
  `total_impressions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_earnings_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_unit_key` (`unit_key`),
  KEY `idx_unit_site` (`site_id`),
  CONSTRAINT `fk_pub_units_site` FOREIGN KEY (`site_id`) REFERENCES `ad_publisher_sites` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pub_units_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Publisher Daily Earnings (Supports Net-30 Maturity Calculation)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_publisher_daily_stats` (
  `stat_date` date NOT NULL,
  `site_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `ad_format` enum('story_ad','interstitial') NOT NULL DEFAULT 'story_ad',
  `impressions` int(10) unsigned NOT NULL DEFAULT 0,
  `valid_clicks` int(10) unsigned NOT NULL DEFAULT 0,
  `invalid_clicks` int(10) unsigned NOT NULL DEFAULT 0,
  `earnings_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  PRIMARY KEY (`stat_date`,`site_id`,`ad_format`),
  KEY `idx_pds_account_date` (`account_id`,`stat_date`),
  KEY `idx_pds_site_date` (`site_id`,`stat_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Publisher Payouts ($50 Min Threshold, Net-30 Terms)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_publisher_payouts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `amount_usd` decimal(10,2) NOT NULL,
  `currency` enum('USD','NGN') NOT NULL DEFAULT 'USD',
  `payout_method` enum('bank_transfer','payoneer','wise','paypal') NOT NULL DEFAULT 'bank_transfer',
  `payout_destination` varchar(255) NOT NULL,
  `status` enum('pending','approved','paid','rejected') NOT NULL DEFAULT 'pending',
  `reference_code` varchar(128) DEFAULT NULL,
  `admin_note` text DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `paid_at` datetime DEFAULT NULL,
  `processed_by` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_payout_acc_status` (`account_id`,`status`),
  KEY `idx_payout_status` (`status`,`requested_at`),
  CONSTRAINT `fk_pub_payouts_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Payment Gateway Orders (Stripe & Paystack)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_payment_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `gateway` enum('stripe','paystack') NOT NULL,
  `currency` enum('USD','NGN') NOT NULL DEFAULT 'USD',
  `amount_local` decimal(12,2) NOT NULL,
  `amount_usd` decimal(12,4) NOT NULL,
  `fx_rate_used` decimal(12,4) NOT NULL DEFAULT 1.0000,
  `reference` varchar(128) NOT NULL,
  `provider_session_id` varchar(191) DEFAULT NULL,
  `status` enum('pending','paid','failed','cancelled') NOT NULL DEFAULT 'pending',
  `meta_json` longtext DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_payment_ref` (`reference`),
  KEY `idx_pay_acc` (`account_id`,`status`),
  CONSTRAINT `fk_pay_orders_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Expand Fraud Logs to Support Publishers & Auto-Restriction
-- ----------------------------------------------------------------------------
ALTER TABLE `ad_fraud_logs`
  ADD COLUMN IF NOT EXISTS `publisher_site_id` bigint(20) unsigned DEFAULT NULL AFTER `account_id`,
  ADD COLUMN IF NOT EXISTS `action_taken` varchar(60) DEFAULT 'click_blocked' AFTER `severity`,
  ADD COLUMN IF NOT EXISTS `resolved` tinyint(1) NOT NULL DEFAULT 0 AFTER `details`,
  ADD COLUMN IF NOT EXISTS `resolved_by` varchar(255) DEFAULT NULL AFTER `resolved`,
  ADD COLUMN IF NOT EXISTS `resolved_at` datetime DEFAULT NULL AFTER `resolved_by`;

-- ----------------------------------------------------------------------------
-- 11. Preset Settings for Network Admin Controls, Toggles, Stripe & Paystack
-- ----------------------------------------------------------------------------
INSERT INTO `ad_platform_settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
  ('tidings_placement_locked', '1', 'placements', 'Tidings placement is always ON and cannot be disabled'),
  ('socialgem_app_enabled', '1', 'placements', 'Enable ad delivery inside SocialGem App feed'),
  ('publisher_network_enabled', '1', 'placements', 'Enable ad delivery on external Publisher Network websites'),
  ('story_ad_format_enabled', '1', 'formats', 'Allow Story Ad format network-wide'),
  ('interstitial_format_enabled', '1', 'formats', 'Allow Interstitial Ad format network-wide'),
  ('contextual_matching_enabled', '1', 'targeting', 'Analyze publisher page URL & content before serving ads'),
  ('geo_targeting_enabled', '1', 'targeting', 'Match visitor country & location before serving ads'),
  ('publisher_rev_share_pct', '65', 'publishers', 'Percentage of valid CPC click price paid to publishers'),
  ('publisher_min_payout_usd', '50.00', 'publishers', 'Minimum publisher balance required to request payout (USD)'),
  ('publisher_net_days', '30', 'publishers', 'Net-30 payout maturity window in days'),
  ('publisher_auto_approve', '0', 'publishers', 'Auto-approve newly submitted publisher websites'),
  ('fraud_shield_enabled', '1', 'fraud', 'Master switch for real-time bot & click-fraud filtering'),
  ('fraud_auto_restrict_enabled', '1', 'fraud', 'Automatically restrict accounts/sites exceeding risk threshold'),
  ('fraud_risk_restrict_threshold', '85', 'fraud', 'Risk score (0-100) triggering automatic restriction & admin flag'),
  ('fraud_ctr_spike_pct', '18', 'fraud', 'Flag publisher site if CTR exceeds this % on >= 30 impressions'),
  ('fraud_max_clicks_ip_hour', '5', 'fraud', 'Max valid clicks per IP hash per ad per hour before blocking'),
  ('fraud_min_click_delay_ms', '450', 'fraud', 'Block clicks fired faster than N milliseconds after impression'),
  ('stripe_enabled', '0', 'payments', 'Enable Stripe Checkout for global advertiser deposits'),
  ('stripe_publishable_key', '', 'payments', 'Stripe Publishable Key (pk_live_... or pk_test_...)'),
  ('stripe_secret_key', '', 'payments', 'Stripe Secret Key (sk_live_... or sk_test_...)'),
  ('stripe_webhook_secret', '', 'payments', 'Stripe Webhook Signing Secret (whsec_...)'),
  ('paystack_enabled', '0', 'payments', 'Enable Paystack for Nigeria (NG) advertiser deposits'),
  ('paystack_public_key', '', 'payments', 'Paystack Public Key (pk_live_... or pk_test_...)'),
  ('paystack_secret_key', '', 'payments', 'Paystack Secret Key (sk_live_... or sk_test_...)'),
  ('paystack_webhook_secret', '', 'payments', 'Paystack Webhook Secret (defaults to secret key)'),
  ('usd_to_ngn_rate', '1600', 'payments', 'Conversion rate used for NGN wallet billing & Paystack')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

SET FOREIGN_KEY_CHECKS = 1;
