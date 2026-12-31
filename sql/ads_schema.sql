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
