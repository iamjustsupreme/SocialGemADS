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
