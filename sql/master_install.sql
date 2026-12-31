-- ============================================================================
-- SocialGem Ads Platform — MASTER 1ST-TIME INSTALL SQL
-- Target Database: iamsuyya_myjourney (MariaDB 11.4+ / InnoDB / utf8mb4)
-- Complete out-of-the-box schema (includes V1–V6 + Migration Tracker + Updater)
-- Safe & Idempotent: Touches ZERO existing SocialGem tables.
-- ============================================================================

USE `iamsuyya_myjourney`;
SET FOREIGN_KEY_CHECKS = 0;

-- Schema Migration Tracker (used by 1-Click GitHub DB Updater)
CREATE TABLE IF NOT EXISTS `ad_schema_migrations` (
  `migration_name` varchar(160) NOT NULL,
  `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`migration_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- >>> MODULE: ads_schema.sql
-- ============================================================================
-- SocialGem Ads Platform — Database Schema Migration
-- Target Database: iamsuyya_myjourney (MariaDB 11.4+ / InnoDB / utf8mb4)
-- Safe & Idempotent: Uses CREATE TABLE IF NOT EXISTS, touches zero existing tables.
-- ============================================================================

USE `iamsuyya_myjourney`;

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Platform Configuration & Pricing Floors (Admin Editable)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_platform_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `setting_group` varchar(50) NOT NULL DEFAULT 'general',
  `description` varchar(255) DEFAULT NULL,
  `updated_by` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`),
  KEY `idx_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ad_platform_settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
  ('platform_enabled', '1', 'general', 'Master switch for ad serving across SocialGem'),
  ('auto_approve_verified', '0', 'moderation', 'Auto-approve ads from verified advertisers'),
  ('min_daily_budget_usd', '5.00', 'pricing', 'Minimum daily budget per campaign in USD'),
  ('min_lifetime_budget_usd', '15.00', 'pricing', 'Minimum lifetime budget per campaign in USD'),
  ('min_cpc_usd', '0.08', 'pricing', 'Floor CPC bid in USD'),
  ('min_cpm_usd', '1.20', 'pricing', 'Floor CPM bid in USD'),
  ('min_cpa_usd', '0.50', 'pricing', 'Floor CPA/follow bid in USD'),
  ('min_deposit_usd', '10.00', 'billing', 'Minimum wallet deposit amount in USD'),
  ('default_frequency_cap_day', '3', 'auction', 'Default max impressions per user per day per ad'),
  ('feed_ad_interval', '5', 'auction', 'Inject 1 native ad every N organic stories in feed.php'),
  ('max_ads_per_feed_page', '2', 'auction', 'Max sponsored entries per paginated feed response'),
  ('click_dedup_seconds', '300', 'fraud', 'Suppress duplicate click charges from same user+ad within window'),
  ('impression_dedup_seconds', '60', 'fraud', 'Suppress duplicate impression charges from same user+ad within window'),
  ('semantic_match_weight', '0.40', 'auction', 'Weight of 768-dim embedding cosine similarity in relevance score'),
  ('interest_match_weight', '0.30', 'auction', 'Weight of user interest & affinity score in relevance score'),
  ('context_match_weight', '0.20', 'auction', 'Weight of mood/activity/media context in relevance score'),
  ('geo_match_weight', '0.10', 'auction', 'Weight of geographic proximity in relevance score'),
  ('currency', 'USD', 'general', 'Primary billing currency'),
  ('support_email', 'ads@socialgem.net', 'general', 'Advertiser support contact email')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

-- ----------------------------------------------------------------------------
-- 2. Advertiser Accounts (Linked to SocialGem user_id / socialgem_id)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_socialgem_id` varchar(255) NOT NULL,
  `username` varchar(191) DEFAULT NULL,
  `display_name` varchar(255) DEFAULT NULL,
  `business_name` varchar(255) DEFAULT NULL,
  `website_url` varchar(500) DEFAULT NULL,
  `contact_email` varchar(255) DEFAULT NULL,
  `avatar_url` varchar(500) DEFAULT NULL,
  `role` enum('advertiser','admin') NOT NULL DEFAULT 'advertiser',
  `status` enum('active','suspended','pending_review') NOT NULL DEFAULT 'active',
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `wallet_balance_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `held_balance_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `lifetime_spent_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `lifetime_deposited_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `country` varchar(4) DEFAULT 'US',
  `timezone` varchar(64) DEFAULT 'UTC',
  `tax_id` varchar(100) DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_ad_account_user` (`user_socialgem_id`(191)),
  KEY `idx_role_status` (`role`,`status`),
  KEY `idx_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Campaigns (Top-Level Container)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_campaigns` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `objective` enum('awareness','traffic','engagement','journal_follows','conversions') NOT NULL DEFAULT 'traffic',
  `status` enum('draft','pending_review','active','paused','completed','rejected','archived') NOT NULL DEFAULT 'draft',
  `budget_type` enum('daily','lifetime') NOT NULL DEFAULT 'daily',
  `daily_budget_usd` decimal(10,2) NOT NULL DEFAULT 10.00,
  `lifetime_budget_usd` decimal(12,2) DEFAULT NULL,
  `spent_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `spent_today_usd` decimal(10,4) NOT NULL DEFAULT 0.0000,
  `spent_today_date` date DEFAULT NULL,
  `start_at` datetime DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `pacing_mode` enum('standard','accelerated') NOT NULL DEFAULT 'standard',
  `total_impressions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_conversions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_account_status` (`account_id`,`status`),
  KEY `idx_active_schedule` (`status`,`start_at`,`end_at`),
  CONSTRAINT `fk_ad_campaigns_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Ad Sets (Targeting, Embeddings, Geo, Context, Bidding & Placements)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_sets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `campaign_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `status` enum('active','paused','archived') NOT NULL DEFAULT 'active',
  `billing_model` enum('cpm','cpc','cpa') NOT NULL DEFAULT 'cpc',
  `bid_strategy` enum('manual','auto_lowest_cost','target_cap') NOT NULL DEFAULT 'manual',
  `bid_amount_usd` decimal(10,4) NOT NULL DEFAULT 0.2500,
  `frequency_cap_day` int(10) unsigned NOT NULL DEFAULT 3,
  `frequency_cap_week` int(10) unsigned NOT NULL DEFAULT 12,
  `placements_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`placements_json`)),
  `audience_mode` enum('broad','targeted','lookalike') NOT NULL DEFAULT 'targeted',
  `target_interests_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_interests_json`)),
  `target_countries_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_countries_json`)),
  `target_cities_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_cities_json`)),
  `target_lat` decimal(9,6) DEFAULT NULL,
  `target_lng` decimal(10,6) DEFAULT NULL,
  `target_radius_km` int(10) unsigned DEFAULT NULL,
  `target_moods_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_moods_json`)),
  `target_watching_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_watching_json`)),
  `target_listening_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_listening_json`)),
  `target_traveling_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_traveling_json`)),
  `target_playing_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_playing_json`)),
  `target_keywords` text DEFAULT NULL,
  `target_devices_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`target_devices_json`)),
  `target_min_activity_days` int(10) unsigned DEFAULT 30,
  `target_followers_only` tinyint(1) NOT NULL DEFAULT 0,
  `exclude_folder_followers` int(11) DEFAULT NULL,
  `semantic_prompt` text DEFAULT NULL COMMENT 'Natural-language description of ideal reader',
  `targeting_embedding` longtext DEFAULT NULL COMMENT '768-dim Gemini float vector for cosine matching against user_preference_vectors & notes.embedding',
  `estimated_reach` int(10) unsigned NOT NULL DEFAULT 0,
  `estimated_cpm_usd` decimal(10,2) DEFAULT NULL,
  `estimated_cpc_usd` decimal(10,2) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_campaign` (`campaign_id`),
  KEY `idx_account` (`account_id`),
  KEY `idx_geo` (`target_lat`,`target_lng`),
  CONSTRAINT `fk_ad_sets_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `ad_campaigns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ad_sets_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Ad Creatives (With Moderation Queue, Embeddings & Quality Score)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_creatives` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ad_set_id` bigint(20) unsigned NOT NULL,
  `campaign_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `format` enum('native_story','journal_promo','spotlight_card','inline_banner') NOT NULL DEFAULT 'native_story',
  `headline` varchar(180) NOT NULL,
  `body` text NOT NULL,
  `cta_text` varchar(40) NOT NULL DEFAULT 'Learn More',
  `cta_url` varchar(700) NOT NULL,
  `display_url` varchar(255) DEFAULT NULL,
  `media_url` varchar(700) DEFAULT NULL,
  `media_type` enum('none','image','video') NOT NULL DEFAULT 'image',
  `brand_name` varchar(120) NOT NULL,
  `brand_handle` varchar(80) DEFAULT NULL,
  `brand_avatar` varchar(500) DEFAULT NULL,
  `brand_color` varchar(20) NOT NULL DEFAULT '#007AFF',
  `promoted_folder_id` int(11) DEFAULT NULL,
  `promoted_note_id` int(11) DEFAULT NULL,
  `mood_tag` varchar(60) DEFAULT NULL,
  `music_track_id` varchar(64) DEFAULT NULL,
  `creative_embedding` longtext DEFAULT NULL COMMENT '768-dim embedding of headline + body for contextual placement',
  `status` enum('active','paused','archived') NOT NULL DEFAULT 'active',
  `review_status` enum('draft','pending','approved','rejected','changes_requested') NOT NULL DEFAULT 'pending',
  `review_note` text DEFAULT NULL,
  `reviewed_by` varchar(255) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `quality_score` decimal(5,2) NOT NULL DEFAULT 7.50 COMMENT '1.00 - 10.00 score used in eCPM auction',
  `predicted_ctr` decimal(7,5) NOT NULL DEFAULT 0.01800,
  `impressions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `viewable_impressions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `conversions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `hides` int(10) unsigned NOT NULL DEFAULT 0,
  `spent_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ad_set` (`ad_set_id`),
  KEY `idx_campaign` (`campaign_id`),
  KEY `idx_review_queue` (`review_status`,`created_at`),
  KEY `idx_serving` (`review_status`,`status`,`format`),
  CONSTRAINT `fk_ad_creatives_set` FOREIGN KEY (`ad_set_id`) REFERENCES `ad_sets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ad_creatives_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `ad_campaigns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ad_creatives_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Ad Events Log (Granular Impressions, Clicks, Conversions, Hides)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `creative_id` bigint(20) unsigned NOT NULL,
  `ad_set_id` bigint(20) unsigned NOT NULL,
  `campaign_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `event_type` enum('impression','viewable','click','conversion','hide','invalid_click') NOT NULL,
  `user_socialgem_id` varchar(64) DEFAULT NULL,
  `placement` varchar(50) NOT NULL DEFAULT 'feed_native',
  `context_note_id` int(11) DEFAULT NULL,
  `context_mood` varchar(60) DEFAULT NULL,
  `match_score` decimal(6,4) DEFAULT NULL,
  `ecpm_score` decimal(10,4) DEFAULT NULL,
  `dwell_seconds` int(10) unsigned DEFAULT 0,
  `charged_usd` decimal(10,5) NOT NULL DEFAULT 0.00000,
  `device_type` enum('ios','android','web','unknown') NOT NULL DEFAULT 'unknown',
  `country` varchar(4) DEFAULT NULL,
  `ip_hash` char(64) DEFAULT NULL,
  `ua_hash` char(64) DEFAULT NULL,
  `is_valid` tinyint(1) NOT NULL DEFAULT 1,
  `meta_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta_json`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_creative_event_time` (`creative_id`,`event_type`,`created_at`),
  KEY `idx_user_freq` (`user_socialgem_id`,`creative_id`,`event_type`,`created_at`),
  KEY `idx_campaign_time` (`campaign_id`,`created_at`),
  KEY `idx_account_time` (`account_id`,`created_at`),
  KEY `idx_ip_fraud` (`ip_hash`,`creative_id`,`event_type`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Daily Pre-Aggregated Stats (Fast Dashboard & Analytics Charts)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_daily_stats` (
  `stat_date` date NOT NULL,
  `creative_id` bigint(20) unsigned NOT NULL,
  `campaign_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `placement` varchar(50) NOT NULL DEFAULT 'feed_native',
  `impressions` int(10) unsigned NOT NULL DEFAULT 0,
  `viewable_impressions` int(10) unsigned NOT NULL DEFAULT 0,
  `clicks` int(10) unsigned NOT NULL DEFAULT 0,
  `conversions` int(10) unsigned NOT NULL DEFAULT 0,
  `hides` int(10) unsigned NOT NULL DEFAULT 0,
  `spend_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  PRIMARY KEY (`stat_date`,`creative_id`,`placement`),
  KEY `idx_account_date` (`account_id`,`stat_date`),
  KEY `idx_campaign_date` (`campaign_id`,`stat_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Wallet Transactions Ledger (Immutable Double-Entry Style Log)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_wallet_transactions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `tx_type` enum('deposit','spend_charge','refund','promo_credit','adjustment') NOT NULL,
  `amount_usd` decimal(12,4) NOT NULL COMMENT 'Positive adds credit, negative deducts',
  `balance_after_usd` decimal(12,4) NOT NULL,
  `status` enum('pending','completed','rejected','cancelled') NOT NULL DEFAULT 'completed',
  `payment_method` varchar(60) DEFAULT NULL,
  `reference_code` varchar(128) DEFAULT NULL,
  `campaign_id` bigint(20) unsigned DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `processed_by` varchar(255) DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `meta_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta_json`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_account_created` (`account_id`,`created_at`),
  KEY `idx_status` (`status`,`tx_type`),
  KEY `idx_reference` (`reference_code`),
  CONSTRAINT `fk_ad_wallet_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Promo Codes & Redemptions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_promo_codes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `credit_usd` decimal(10,2) NOT NULL,
  `max_redemptions` int(11) NOT NULL DEFAULT 100,
  `redemptions_count` int(11) NOT NULL DEFAULT 0,
  `min_deposit_usd` decimal(10,2) NOT NULL DEFAULT 0.00,
  `expires_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_promo_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ad_promo_redemptions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `promo_id` int(11) NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `credit_usd` decimal(10,2) NOT NULL,
  `redeemed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_promo_account` (`promo_id`,`account_id`),
  CONSTRAINT `fk_ad_redemption_promo` FOREIGN KEY (`promo_id`) REFERENCES `ad_promo_codes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ad_redemption_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed welcome promo code for launch testing
INSERT INTO `ad_promo_codes` (`code`, `credit_usd`, `max_redemptions`, `min_deposit_usd`, `is_active`, `created_by`)
VALUES ('WELCOME25', 25.00, 500, 0.00, 1, 'system')
ON DUPLICATE KEY UPDATE `code` = `code`;

-- ----------------------------------------------------------------------------
-- 10. Admin Audit Trail / Moderation Review Logs
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_review_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admin_socialgem_id` varchar(255) NOT NULL,
  `entity_type` enum('creative','campaign','account','deposit','promo','setting') NOT NULL,
  `entity_id` varchar(100) NOT NULL,
  `action` varchar(60) NOT NULL,
  `note` text DEFAULT NULL,
  `before_json` longtext DEFAULT NULL,
  `after_json` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_entity` (`entity_type`,`entity_id`),
  KEY `idx_admin_time` (`admin_socialgem_id`(191),`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. Click Fraud & Abuse Guard Logs
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_fraud_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `creative_id` bigint(20) unsigned DEFAULT NULL,
  `account_id` bigint(20) unsigned DEFAULT NULL,
  `user_socialgem_id` varchar(64) DEFAULT NULL,
  `reason` varchar(120) NOT NULL,
  `severity` enum('low','medium','high') NOT NULL DEFAULT 'medium',
  `ip_hash` char(64) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_severity_time` (`severity`,`created_at`),
  KEY `idx_creative` (`creative_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. In-App Notifications for Advertisers & Admins
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `title` varchar(160) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','success','warning','error') NOT NULL DEFAULT 'info',
  `link_url` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_account_read` (`account_id`,`is_read`,`created_at`),
  CONSTRAINT `fk_ad_notif_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. Conversion Tracking Pixels / Tokens
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_conversion_pixels` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `pixel_token` varchar(64) NOT NULL,
  `domain` varchar(191) DEFAULT NULL,
  `total_fires` bigint(20) unsigned NOT NULL DEFAULT 0,
  `last_fired_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pixel_token` (`pixel_token`),
  KEY `idx_account` (`account_id`),
  CONSTRAINT `fk_ad_pixel_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- OPTIONAL: Promote your own SocialGem user_id to Platform Admin after login:
-- UPDATE `ad_accounts` SET `role` = 'admin', `is_verified` = 1 WHERE `user_socialgem_id` = 'YOUR_USER_ID';
-- ============================================================================

-- >>> MODULE: ads_upgrade_v2.sql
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

-- >>> MODULE: ads_upgrade_v3_journals.sql
-- ============================================================================
-- SocialGem Ads Platform — V3 Upgrade Migration
-- Adds Open Journal Monetization (50 follower threshold, paid per completed
-- story read based on story category value & reader geo)
-- ============================================================================

USE `iamsuyya_myjourney`;

-- 1. Allow 'journal_read' in publisher daily earnings rollup
ALTER TABLE `ad_publisher_daily_stats`
  MODIFY COLUMN `ad_format` enum('story_ad','interstitial','journal_read') NOT NULL DEFAULT 'story_ad';

-- 2. Enrolled Open Journals (Linked to existing folders table)
CREATE TABLE IF NOT EXISTS `ad_journal_monetization` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `folder_id` int(11) NOT NULL,
  `folder_name` varchar(255) NOT NULL,
  `category` varchar(80) NOT NULL DEFAULT 'General',
  `status` enum('pending','approved','rejected','suspended') NOT NULL DEFAULT 'approved',
  `review_note` text DEFAULT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `followers_at_enrollment` int(10) unsigned NOT NULL DEFAULT 0,
  `total_paid_reads` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_invalid_reads` bigint(20) unsigned NOT NULL DEFAULT 0,
  `total_earnings_usd` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `last_read_at` datetime DEFAULT NULL,
  `enrolled_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_monetized_folder` (`folder_id`),
  KEY `idx_jm_account` (`account_id`),
  KEY `idx_jm_status` (`status`,`is_enabled`),
  CONSTRAINT `fk_jm_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Completed Story Read Log (Dedup + Category/Geo Pricing Audit)
CREATE TABLE IF NOT EXISTS `ad_journal_reads` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `monetization_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `folder_id` int(11) NOT NULL,
  `note_id` int(11) NOT NULL,
  `reader_socialgem_id` varchar(64) DEFAULT NULL,
  `category` varchar(80) NOT NULL DEFAULT 'General',
  `reader_country` varchar(4) DEFAULT NULL,
  `geo_tier` enum('tier1','tier2','tier3') NOT NULL DEFAULT 'tier3',
  `base_rate_usd` decimal(10,5) NOT NULL DEFAULT 0.01500,
  `category_multiplier` decimal(5,2) NOT NULL DEFAULT 1.00,
  `geo_multiplier` decimal(5,2) NOT NULL DEFAULT 1.00,
  `earned_usd` decimal(10,5) NOT NULL DEFAULT 0.00000,
  `read_duration_seconds` int(10) unsigned NOT NULL DEFAULT 0,
  `scroll_pct` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `device_type` enum('ios','android','web','unknown') NOT NULL DEFAULT 'unknown',
  `ip_hash` char(64) DEFAULT NULL,
  `is_valid` tinyint(1) NOT NULL DEFAULT 1,
  `invalid_reason` varchar(120) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_jr_dedup` (`note_id`,`reader_socialgem_id`,`created_at`),
  KEY `idx_jr_ip_dedup` (`note_id`,`ip_hash`,`created_at`),
  KEY `idx_jr_folder_time` (`folder_id`,`created_at`),
  KEY `idx_jr_account_time` (`account_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Platform Settings for Open Journal Monetization
INSERT INTO `ad_platform_settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
  ('journal_monetization_enabled', '1', 'publishers', 'Enable Open Journal read-based monetization'),
  ('journal_min_followers', '50', 'publishers', 'Minimum active journal followers required to monetize'),
  ('journal_base_rate_usd', '0.015', 'publishers', 'Base USD payout per completed story read'),
  ('journal_min_read_seconds', '15', 'publishers', 'Minimum reading duration (seconds) to qualify as valid read'),
  ('journal_min_scroll_pct', '80', 'publishers', 'Minimum scroll completion % to qualify as valid read'),
  ('journal_tier1_multiplier', '1.60', 'publishers', 'Geo payout multiplier for Tier 1 countries (US, GB, CA, AU, DE, etc.)'),
  ('journal_tier2_multiplier', '1.15', 'publishers', 'Geo payout multiplier for Tier 2 countries (AE, SG, JP, ZA, BR, etc.)'),
  ('journal_tier3_multiplier', '0.65', 'publishers', 'Geo payout multiplier for Tier 3 countries (NG, GH, KE, IN, etc.)')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

-- >>> MODULE: ads_upgrade_v4_production.sql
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

-- >>> MODULE: ads_upgrade_v5_enterprise.sql
-- ============================================================================
-- SocialGem Ads Platform — V5 Enterprise Upgrade Migration
-- Adds all 20 enterprise features + Tidings Email Newsletter Ads + SEO Help Center
-- Safe & Idempotent (CREATE TABLE IF NOT EXISTS / ADD COLUMN IF NOT EXISTS)
-- ============================================================================

USE `iamsuyya_myjourney`;

-- 1. Extend ad_sets for Dayparting, Language/OS, Brand Safety Blocklists, Auto-UTM, Retargeting & Auto-Bid
ALTER TABLE `ad_sets`
  ADD COLUMN IF NOT EXISTS `dayparting_json` longtext DEFAULT NULL COMMENT '{"days":[0..6],"hours":[0..23]}',
  ADD COLUMN IF NOT EXISTS `target_languages_json` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `target_os_json` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `excluded_domains_json` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `excluded_categories_json` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `retargeting_audience_id` bigint(20) unsigned DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `auto_utm_enabled` tinyint(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `auto_bid_mode` enum('manual','maximize_clicks') NOT NULL DEFAULT 'manual';

-- 2. Extend ad_creatives for Landing Page Scanner & GSP Clearing Price
ALTER TABLE `ad_creatives`
  ADD COLUMN IF NOT EXISTS `landing_status` enum('ok','broken','flagged') NOT NULL DEFAULT 'ok',
  ADD COLUMN IF NOT EXISTS `landing_http_code` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `last_landing_check_at` datetime DEFAULT NULL;

-- 3. Extend ad_publisher_sites for Brand Safety Blocklists & Custom Fallback HTML
ALTER TABLE `ad_publisher_sites`
  ADD COLUMN IF NOT EXISTS `blocked_advertiser_domains_json` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `blocked_categories_json` longtext DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `fallback_html` text DEFAULT NULL;

-- 4. Extend ad_geo_cache for VPN / Proxy / Datacenter Detection
ALTER TABLE `ad_geo_cache`
  ADD COLUMN IF NOT EXISTS `is_proxy` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `is_hosting` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `isp` varchar(120) DEFAULT NULL;

-- 5. House Ads / Fallback Backfill
CREATE TABLE IF NOT EXISTS `ad_house_ads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `format` enum('story_ad','interstitial') NOT NULL DEFAULT 'story_ad',
  `brand_name` varchar(120) NOT NULL DEFAULT 'SocialGem',
  `brand_handle` varchar(80) NOT NULL DEFAULT 'socialgem',
  `brand_color` varchar(20) NOT NULL DEFAULT '#007AFF',
  `headline` varchar(180) NOT NULL,
  `body` text NOT NULL,
  `cta_text` varchar(40) NOT NULL DEFAULT 'Explore',
  `cta_url` varchar(500) NOT NULL DEFAULT 'https://socialgem.net',
  `media_url` varchar(500) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `impressions` bigint(20) unsigned NOT NULL DEFAULT 0,
  `clicks` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ad_house_ads` (`format`, `brand_name`, `brand_handle`, `brand_color`, `headline`, `body`, `cta_text`, `cta_url`, `is_active`)
SELECT 'story_ad', 'SocialGem Ads', 'socialgem', '#007AFF',
       'Reach thoughtful readers on SocialGem & Tidings',
       'Promote your brand or open journal natively with real-time analytics, fraud protection, and transparent CPC pricing.',
       'Start Advertising', 'https://ads.socialgem.net', 1
WHERE NOT EXISTS (SELECT 1 FROM `ad_house_ads` LIMIT 1);

-- 6. Custom Audiences & Retargeting
CREATE TABLE IF NOT EXISTS `ad_custom_audiences` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `audience_type` enum('website_visitors','ad_clickers','journal_readers') NOT NULL DEFAULT 'website_visitors',
  `pixel_token` varchar(64) DEFAULT NULL,
  `lookback_days` int(11) NOT NULL DEFAULT 30,
  `member_count` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ca_account` (`account_id`),
  CONSTRAINT `fk_ca_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ad_audience_members` (
  `audience_id` bigint(20) unsigned NOT NULL,
  `visitor_hash` char(64) NOT NULL,
  `last_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`audience_id`,`visitor_hash`),
  KEY `idx_seen` (`last_seen_at`),
  CONSTRAINT `fk_am_audience` FOREIGN KEY (`audience_id`) REFERENCES `ad_custom_audiences` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Conversion Pixel & S2S Postback Log
CREATE TABLE IF NOT EXISTS `ad_conversions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `pixel_id` bigint(20) unsigned DEFAULT NULL,
  `creative_id` bigint(20) unsigned DEFAULT NULL,
  `campaign_id` bigint(20) unsigned DEFAULT NULL,
  `click_id` varchar(80) DEFAULT NULL,
  `event_name` varchar(60) NOT NULL DEFAULT 'conversion',
  `value_usd` decimal(12,2) NOT NULL DEFAULT 0.00,
  `source` enum('js_pixel','s2s_postback') NOT NULL DEFAULT 'js_pixel',
  `page_url` varchar(500) DEFAULT NULL,
  `visitor_hash` char(64) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_conv_acc_time` (`account_id`,`created_at`),
  KEY `idx_conv_click` (`click_id`),
  CONSTRAINT `fk_conv_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Team / Agency Multi-User Seats & RBAC
CREATE TABLE IF NOT EXISTS `ad_team_members` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `member_email` varchar(191) NOT NULL,
  `member_username` varchar(120) DEFAULT NULL,
  `role` enum('manager','billing','viewer') NOT NULL DEFAULT 'viewer',
  `status` enum('invited','active','revoked') NOT NULL DEFAULT 'invited',
  `invite_token` varchar(64) NOT NULL,
  `invited_by` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_team_member` (`account_id`,`member_email`),
  CONSTRAINT `fk_tm_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Advertiser Webhooks (Slack / Zapier / Custom)
CREATE TABLE IF NOT EXISTS `ad_webhooks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `target_url` varchar(500) NOT NULL,
  `signing_secret` varchar(64) NOT NULL,
  `events_json` text NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_status_code` int(11) DEFAULT NULL,
  `last_fired_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_wh_acc` (`account_id`,`is_active`),
  CONSTRAINT `fk_wh_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. In-App Support Tickets & Rejection Appeals
CREATE TABLE IF NOT EXISTS `ad_support_tickets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` bigint(20) unsigned NOT NULL,
  `category` enum('ad_appeal','site_appeal','fraud_appeal','billing','payout','technical','other') NOT NULL DEFAULT 'other',
  `subject` varchar(200) NOT NULL,
  `entity_ref` varchar(80) DEFAULT NULL,
  `status` enum('open','awaiting_user','resolved','closed') NOT NULL DEFAULT 'open',
  `priority` enum('normal','high') NOT NULL DEFAULT 'normal',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tk_acc` (`account_id`,`status`),
  KEY `idx_tk_status` (`status`,`updated_at`),
  CONSTRAINT `fk_tk_account` FOREIGN KEY (`account_id`) REFERENCES `ad_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ad_ticket_messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint(20) unsigned NOT NULL,
  `sender_role` enum('user','admin') NOT NULL DEFAULT 'user',
  `sender_name` varchar(120) NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tm_ticket` (`ticket_id`,`created_at`),
  CONSTRAINT `fk_tmsg_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `ad_support_tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. SEO Help Center & Knowledge Base Articles
CREATE TABLE IF NOT EXISTS `ad_help_articles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(120) NOT NULL,
  `category` varchar(60) NOT NULL,
  `title` varchar(200) NOT NULL,
  `meta_description` varchar(260) NOT NULL,
  `summary` text NOT NULL,
  `body_html` longtext NOT NULL,
  `reading_minutes` tinyint(3) unsigned NOT NULL DEFAULT 3,
  `views` int(10) unsigned NOT NULL DEFAULT 0,
  `helpful_yes` int(10) unsigned NOT NULL DEFAULT 0,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `display_order` int(11) NOT NULL DEFAULT 100,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_help_slug` (`slug`),
  KEY `idx_help_cat` (`category`,`is_published`,`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed 14 Comprehensive SEO Help Articles
INSERT INTO `ad_help_articles` (`slug`, `category`, `title`, `meta_description`, `summary`, `body_html`, `reading_minutes`, `display_order`) VALUES
('getting-started-with-socialgem-ads', 'Getting Started', 'How to Launch Your First SocialGem Ads Campaign',
 'Step-by-step guide to creating a Story Ad or Interstitial campaign on SocialGem Ads across Tidings, the SocialGem App, and Publisher Network.',
 'Sign in with your SocialGem account, fund your wallet with Stripe or Paystack, pick reader interests, and submit your first Story Ad or Interstitial in minutes.',
 '<h2>1. Sign In With Your SocialGem Account</h2><p>Every SocialGem user already has access to SocialGem Ads. Simply sign in at <strong>/login</strong> with your email or username. New accounts automatically receive an advertiser workspace and publisher portal.</p><h2>2. Choose Your Billing Region &amp; Currency</h2><p>On first login, confirm your country. Advertisers in Nigeria (NG) choose <strong>NGN</strong> or <strong>USD</strong> once—this selection is locked permanently for accurate accounting and Paystack/Stripe settlement.</p><h2>3. Fund Your Wallet</h2><p>Visit <strong>Billing &amp; Wallet</strong> to top up instantly via Stripe or Paystack, or redeem a launch promo code like <code>WELCOME25</code>.</p><h2>4. Build &amp; Submit Your Campaign</h2><p>Pick your objective (Traffic, Awareness, Follows, or Engagement), select reader interests and countries, design a <strong>Story Ad</strong> or <strong>Interstitial</strong>, set your CPC or CPM bid, and submit for moderation.</p>', 3, 10),

('understanding-placements-tidings-app-publishers', 'Campaigns', 'Understanding Placements: Tidings, SocialGem App & Publisher Network',
 'Learn where your SocialGem ads run: Tidings newsletter & reader feed (always on), SocialGem mobile app, and vetted Publisher Network websites.',
 'Your campaigns reach engaged readers across three curated placements: Tidings (always included), SocialGem App, and approved external websites.',
 '<h2>Tidings (Always Included)</h2><p><strong>Tidings</strong> is SocialGem’s flagship editorial and newsletter stream. Every campaign automatically runs on Tidings—including inside Tidings email newsletters with full open and click reporting—so your message reaches high-intent readers.</p><h2>SocialGem App</h2><p>Native Story Ads appear seamlessly between journal entries inside the SocialGem mobile and web feed, matched to reader interests and moods.</p><h2>Publisher Network</h2><p>Expand reach onto vetted independent blogs, publications, and partner sites. Before serving, our engine analyzes each page’s URL, content, and visitor country to deliver contextually relevant ads.</p>', 3, 20),

('story-ad-vs-interstitial-formats', 'Creatives', 'Story Ad vs Interstitial Ad: Which Format Should You Choose?',
 'Compare SocialGem Ads two high-performing formats: native Story Ads and post-page-load Interstitial Ads.',
 'SocialGem focuses on two clean, high-attention formats: native Story Ads for organic engagement and Interstitials for high-impact launches.',
 '<h2>Story Ad Format</h2><p>Blends naturally into Tidings newsletters, the SocialGem App feed, and partner article streams. Ideal for content marketing, journal growth, SaaS products, and steady CPC traffic.</p><h2>Interstitial Ad Format</h2><p>Loads cleanly after page load completes on partner sites with a clear close button and editorial framing. Best for major product launches, limited-time offers, and high-visibility announcements.</p><h2>A/B Split Testing</h2><p>You can add multiple Story Ad or Interstitial variants inside any campaign via <strong>Edit Campaign</strong>. Our auction automatically shifts impressions toward the highest-CTR variant.</p>', 3, 30),

('tidings-newsletter-email-ads-guide', 'Campaigns', 'How Ads Work Inside Tidings Email Newsletters',
 'Learn how SocialGem Ads delivers, tracks, and reports Story Ads inside Tidings email newsletters.',
 'Ads served in Tidings newsletters use email-safe HTML cards, signed open pixels, and verified click redirects that appear directly in your Analytics.',
 '<h2>Native Newsletter Integration</h2><p>When a Tidings newsletter is sent, our email ad server selects the most relevant approved Story Ad for the subscriber’s interests and region, rendering an email-safe editorial card.</p><h2>Accurate Reporting</h2><p>Opens are tracked via a lightweight signed pixel and clicks pass through our verified redirect tracker, applying the same Fraud Shield and duplicate-click protection used on web and app traffic. All metrics appear under the <strong>Tidings</strong> placement in Analytics.</p>', 2, 40),

('cpc-cpm-gsp-auction-pricing', 'Billing & Pricing', 'How CPC, CPM & Second-Price (GSP) Bidding Work',
 'Understand SocialGem Ads CPC and CPM billing models, eCPM auction ranking, and how Generalized Second-Price clearing saves advertisers money.',
 'You only pay for verified human clicks (CPC) or 1,000 impressions (CPM), with second-price auction clearing ensuring you never overpay.',
 '<h2>CPC vs CPM</h2><p>Choose <strong>Cost Per Click (CPC)</strong> when you want guaranteed website visits or journal traffic, or <strong>Cost Per 1,000 Views (CPM)</strong> for brand awareness.</p><h2>Second-Price Clearing (GSP)</h2><p>Our auction ranks eligible ads by relevance, quality score, and bid. Instead of blindly charging your maximum bid, GSP charges just $0.01 above what was required to beat the next competing ad—rewarding high-relevance creatives with lower costs.</p><h2>Smooth Intraday Pacing</h2><p>Standard pacing distributes your daily budget smoothly across 24 hours so you capture morning, afternoon, and evening readers evenly.</p>', 3, 50),

('stripe-paystack-and-nigeria-currency-lock', 'Billing & Pricing', 'Funding Your Wallet With Stripe, Paystack & NGN/USD Currency Lock',
 'Complete guide to paying with Stripe (global USD), Paystack (Nigeria NGN/USD), printable PDF invoices, and permanent currency lock.',
 'Global advertisers top up with Stripe in USD; Nigeria advertisers can pay with Paystack in NGN or USD after locking their currency once.',
 '<h2>Global Payments via Stripe</h2><p>Advertisers worldwide can fund their wallet instantly in USD using Visa, Mastercard, Apple Pay, or local cards through Stripe Checkout.</p><h2>Nigeria Advertisers &amp; Paystack</h2><p>When an advertiser in Nigeria enters the platform for the first time, they choose either <strong>NGN (₦)</strong> or <strong>USD ($)</strong>. Once confirmed, this currency is permanently locked to preserve ledger integrity. Paystack supports local Nigerian cards, bank transfers, and USSD.</p><h2>Printable PDF Invoices</h2><p>Every deposit and ledger transaction includes a one-click <strong>PDF</strong> invoice in Billing &amp; Wallet for accounting and tax records.</p>', 3, 60),

('publisher-website-monetization-guide', 'Publishers', 'How to Monetize Your Website With SocialGem Publisher Network',
 'Earn 65% of every valid click by placing Story Ads and Interstitials on your website. Learn verification, ads.txt, and approval tips.',
 'Submit your domain, verify ownership with a meta tag or ads.txt, pass editorial review, and earn per valid click with Net-30 payouts.',
 '<h2>1. Submit Your Domain</h2><p>Open <strong>Publisher Network &rarr; My Websites</strong> and submit your domain, category, and estimated monthly traffic.</p><h2>2. Verify Ownership &amp; ads.txt</h2><p>Copy your unique <code>&lt;meta name="socialgem-ads-verify"&gt;</code> tag into your site’s <code>&lt;head&gt;</code> or add your <code>socialgem.net, pub-ID, DIRECT</code> line to <code>/ads.txt</code>, then click <strong>Verify Now</strong>.</p><h2>3. Install Ad Codes</h2><p>Once approved, copy your Story Ad or Interstitial embed snippet. Interstitials automatically wait until page load finishes before appearing.</p>', 4, 70),

('monetizing-open-journals-50-followers', 'Open Journals', 'Monetizing SocialGem Open Journals (50+ Followers)',
 'Turn your SocialGem Open Journal into recurring revenue once you reach 50 active followers. Paid per completed story read based on category and geo.',
 'Creators with 50+ active journal followers earn automatically on every verified completed story read, priced by category value and reader country.',
 '<h2>Eligibility Requirement</h2><p>Any SocialGem Open Journal (<code>is_open = 1</code>) with at least <strong>50 active followers</strong> unlocks one-click monetization in <strong>Publisher Network &rarr; Open Journals</strong>.</p><h2>How Read Payouts Are Calculated</h2><p>Instead of disruptive banners, Open Journal creators are paid per <strong>verified completed read</strong> (minimum reading duration and 80%+ scroll completion). Payouts scale with your story’s category value (e.g., Finance, Technology, Business) and reader geographic tier (Tier 1, Tier 2, Tier 3).</p><h2>Unified Net-30 Balance</h2><p>Open Journal earnings combine with any website earnings in your unified publisher balance with a $50 minimum Net-30 payout.</p>', 3, 80),

('publisher-payouts-net30-and-kyc', 'Publishers', 'Publisher Payouts: $50 Minimum Threshold, Net-30 & KYC',
 'Everything publishers need to know about Net-30 earnings maturity, the $50 minimum payout threshold, KYC verification, and annual tax statements.',
 'Earnings mature 30 days after being earned. Once your matured balance reaches $50 USD, request payout via Bank Transfer, Payoneer, Wise, or PayPal.',
 '<h2>Net-30 Maturity Explained</h2><p>Valid click and story-read earnings remain in <strong>Pending</strong> for 30 days while automated traffic audits finalize. After 30 days they move to <strong>Available (Matured)</strong>.</p><h2>$50 Minimum Threshold</h2><p>Whenever your Available balance is at least <strong>$50.00 USD</strong>, submit a payout request in Publisher Network. Complete your <strong>KYC &amp; Tax</strong> profile to avoid payout holds.</p><h2>Annual Tax Statements</h2><p>Download your yearly earnings and withholding summary anytime from <strong>Team &amp; Tools &rarr; Annual Tax Statement</strong>.</p>', 3, 90),

('click-fraud-protection-and-real-traffic', 'Trust & Safety', 'How Fraud Shield Protects Advertisers & Keeps Traffic Real',
 'Learn how SocialGem Ads detects bots, VPNs, self-clicks, rapid bursts, and CTR spikes—and automatically restricts bad actors.',
 'Our multi-layer Fraud Shield blocks non-human traffic before it is billed and automatically suspends abusive sites or accounts.',
 '<h2>What Gets Filtered Automatically</h2><ul><li>Known bots, crawlers, and headless browsers</li><li>VPN, proxy, and datacenter hosting IPs</li><li>Inhuman click speeds (&lt;450ms) and zero-interaction scripts</li><li>Advertiser &amp; publisher self-clicks and duplicate click windows</li><li>Abnormal publisher CTR spikes and multi-account payout rings</li></ul><h2>Zero Charge on Blocked Clicks</h2><p>Blocked clicks are never deducted from advertiser wallets and never credited to publishers. View your exact blocked count and estimated savings in <strong>Analytics</strong>.</p>', 3, 100),

('conversion-pixel-retargeting-and-utms', 'Tracking & Analytics', 'Setting Up Conversion Pixels, S2S Postbacks, Retargeting & Auto-UTMs',
 'Track purchases and signups with the SocialGem conversion pixel, server-to-server postbacks, custom retargeting audiences, and automatic UTM tags.',
 'Install our lightweight pixel or fire S2S postbacks with sg_click_id to measure real ROI and build retargeting audiences.',
 '<h2>Conversion Pixel</h2><p>Generate a pixel in <strong>Team &amp; Tools</strong> and paste the single script tag on your confirmation page. Call <code>sgTrack("purchase", 49.00)</code> to log conversions.</p><h2>Server-to-Server (S2S) Postback</h2><p>When Auto-UTM is enabled, every ad click appends <code>sg_click_id</code> to your URL. Fire a GET/POST request to <code>/api/pixel.php?token=YOUR_TOKEN&amp;sg_click_id=CLICK_ID&amp;event=signup&amp;value=25</code> from your backend for cookie-less attribution.</p>', 3, 110),

('brand-safety-blocklists-and-dayparting', 'Campaigns', 'Brand Safety Blocklists, Dayparting & Audience Controls',
 'Control exactly when and where your ads appear using hour/day scheduling, domain exclusions, language/OS filters, and publisher blocklists.',
 'Fine-tune delivery with dayparting schedules, excluded domains, language and OS filters, and publisher-side competitor blocklists.',
 '<h2>Advertiser Brand Safety</h2><p>Exclude specific publisher domains or categories from your ad set, and enable Dayparting to run ads only during peak business hours.</p><h2>Publisher Competitor Blocking</h2><p>Publishers can block specific advertiser domains or categories from appearing on their websites, and supply custom fallback HTML whenever a slot has no matching paid ad.</p>', 2, 120),

('team-seats-rbac-and-webhooks', 'Account & Teams', 'Inviting Team Members (RBAC) & Setting Up Slack/Zapier Webhooks',
 'Collaborate safely with agency seats (Manager, Billing, Viewer) and receive real-time campaign alerts via webhooks.',
 'Add teammates with granular permissions and connect Slack, Zapier, or custom endpoints for instant budget and moderation alerts.',
 '<h2>Team Roles</h2><ul><li><strong>Manager:</strong> Create, edit, pause, and A/B test campaigns.</li><li><strong>Billing:</strong> Fund wallets, apply promo codes, and download PDF invoices.</li><li><strong>Viewer:</strong> Read-only access to Analytics and reports.</li></ul><h2>Real-Time Webhooks</h2><p>Register any HTTPS URL in <strong>Team &amp; Tools &rarr; Webhooks</strong> to receive signed JSON payloads whenever an ad is approved, rejected, hits 80% daily budget, or a deposit clears.</p>', 2, 130),

('appeals-disputes-and-support-guide', 'Trust & Safety', 'How to Appeal an Ad Rejection, Site Decision, or Account Flag',
 'Disagree with a moderation decision or automated flag? Submit an appeal through the Support & Disputes portal.',
 'Open a ticket in Support & Appeals with your campaign or site ID—our trust team reviews appeals within 24–48 hours.',
 '<h2>Before Appealing</h2><p>Check the reviewer note on your rejected ad or publisher site. For ads, you can fix the headline, image, or destination URL directly in <strong>Edit Campaign</strong> and click <strong>Save &amp; Resubmit</strong>.</p><h2>Filing a Formal Appeal</h2><p>Visit <strong>/support</strong>, select <em>Ad Appeal</em>, <em>Site Appeal</em>, or <em>Fraud Appeal</em>, include your reference ID and explanation, and track admin replies directly in your dashboard.</p>', 2, 140)
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);

-- 12. Enterprise Platform Settings
INSERT INTO `ad_platform_settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
  ('gsp_second_price_enabled', '1', 'auction', 'Use Generalized Second-Price (GSP) clearing instead of first-price bid'),
  ('intraday_pacing_enabled', '1', 'auction', 'Smoothly throttle standard-paced campaigns across 24h'),
  ('house_ads_fallback_enabled', '1', 'auction', 'Serve house ads when zero paid ads match a request'),
  ('vpn_proxy_block_enabled', '1', 'fraud', 'Block VPN, proxy, and datacenter hosting IPs from billable clicks'),
  ('multi_account_ring_detection', '1', 'fraud', 'Flag accounts sharing identical payout destinations or fraud IP hashes'),
  ('landing_page_scanner_enabled', '1', 'moderation', 'Auto-pause ads whose destination URL returns 4xx/5xx errors in cron'),
  ('auto_payout_paystack_enabled', '0', 'payments', 'Enable 1-click Paystack Transfer API disbursement from Admin'),
  ('publisher_wht_pct', '0', 'billing', 'Optional withholding tax % displayed on annual publisher tax statements'),
  ('tidings_email_ads_enabled', '1', 'placements', 'Enable Story Ad serving inside Tidings email newsletters')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

-- >>> MODULE: ads_upgrade_v6_hyperscale.sql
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

-- ----------------------------------------------------------------------------
-- GitHub 1-Click Updater Settings & Baseline Migration Records
-- ----------------------------------------------------------------------------
INSERT INTO `ad_platform_settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
  ('app_version', '1.0.0', 'updater', 'Currently installed SocialGem Ads version'),
  ('github_repo_owner', 'iamjustsupreme', 'updater', 'GitHub username or organization hosting SocialGemADS'),
  ('github_repo_name', 'SocialGemADS', 'updater', 'GitHub repository name'),
  ('github_branch', 'main', 'updater', 'GitHub branch to pull 1-click updates from'),
  ('github_token', '', 'updater', 'Optional GitHub Personal Access Token (required only for private repos)'),
  ('last_updated_commit', '', 'updater', 'Short SHA of last applied GitHub commit')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

INSERT IGNORE INTO `ad_schema_migrations` (`migration_name`) VALUES
  ('ads_schema.sql'),
  ('ads_upgrade_v2.sql'),
  ('ads_upgrade_v3_journals.sql'),
  ('ads_upgrade_v4_production.sql'),
  ('ads_upgrade_v5_enterprise.sql'),
  ('ads_upgrade_v6_hyperscale.sql');

SET FOREIGN_KEY_CHECKS = 1;
-- END OF MASTER 1ST-TIME INSTALL SQL
