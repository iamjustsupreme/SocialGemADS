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
