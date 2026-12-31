# SocialGem Ads Platform

A full-stack, PHP-powered native ad network built specifically for **SocialGem** (`socialgem.net`) and its `iamsuyya_myjourney` MariaDB database.

## Features Built
- **Storyline Front Homepage** ([index.php](index.php)) matching SocialGem's Swiss Editorial aesthetic (`#FAF9F6` paper, `#141312` ink, `#007AFF` blue, 20px dot matrix, Playfair Display + Inter + Pacifico) with a **live interactive Audience Estimator**.
- **Unified SocialGem Login & Signup** ([login.php](login.php)) mirroring `UniversalOnboardingScreen.tsx` and authenticating against `appsignin.php`, `create_account.php`, `username_signup.php`, `check_email.php`, and `graph/user.php`.
- **768-Dim Semantic Vector Matching & Auction Engine** ([includes/VectorMatcher.php](includes/VectorMatcher.php), [includes/AdAuction.php](includes/AdAuction.php)) compatible with your existing `notes.embedding`, `interests.embedding`, and `user_preference_vectors.vector` columns. Supports optional `GEMINI_API_KEY` for live prompt embeddings, with automatic fallback to blending selected SocialGem interest vectors.
- **Live Audience Estimator** ([includes/AudienceEstimator.php](includes/AudienceEstimator.php), [api/estimate.php](api/estimate.php)) querying real `user_preference_vectors`, `user_interests`, `user_interest_affinities`, contextual moods (`postFeeling`, `postWatching`, `postListening`, `postTraveling`, `postPlaying`), and geo-radius coordinates.
- **Advertiser Workspace**:
  - [dashboard.php](dashboard.php) — KPIs, 14-day Chart.js trend, recent campaigns, notifications
  - [create-ad.php](create-ad.php) — Multi-section builder with live Estimator, media upload, Open Journal promotion selector, and real-time Native Feed Card preview
  - [campaigns.php](campaigns.php) — Filterable Campaign Manager (pause/resume/submit/delete + moderation feedback)
  - [analytics.php](analytics.php) — Multi-window charts, placement/device breakdowns, CSV export
  - [billing.php](billing.php) — Wallet balance, deposit requests, instant promo codes (`WELCOME25`), immutable ledger
- **Full Admin Command Center** ([admin/index.php](admin/index.php)):
  - Ad Approval Queue with full live card preview, quality score (1–10), reviewer note, Approve / Request Changes / Reject
  - Global Campaign Monitor, Advertiser Verification/Suspension & Manual Wallet Credit
  - Deposit Confirmation Queue, Editable Platform Settings & Pricing Floors, Promo Code Manager
  - Click-Fraud / Duplicate Guard Logs & Admin Audit Trail
- **Feed Integration** ([integration/feed_php_snippet.php](integration/feed_php_snippet.php)) + [api/serve.php](api/serve.php) + [api/track.php](api/track.php).

## Setup Instructions
1. **Run the Database Migration**
   Import [sql/ads_schema.sql](sql/ads_schema.sql) into `iamsuyya_myjourney` via phpMyAdmin or CLI:
   ```bash
   mysql -u iamsuyya_myjourney -p iamsuyya_myjourney < sql/ads_schema.sql
   ```
   All tables use `CREATE TABLE IF NOT EXISTS` and prefix `ad_*` — zero existing SocialGem tables are altered.

2. **Environment Variables (Recommended)**
   Defaults live in [config/config.php](config/config.php). You can override via server env vars:
   - `SG_DB_HOST`, `SG_DB_USER`, `SG_DB_PASS`, `SG_DB_NAME`
   - `GEMINI_API_KEY` (optional — enables live 768-dim Gemini embeddings for ad prompts & creatives)
   - `SG_ADS_ADMIN_IDS` (comma-separated SocialGem `user_id`s with admin access)
   - `SG_ADS_HASH_SALT` (secret salt for IP/UA hashing in fraud detection)

3. **Promote Your Admin Account**
   Sign in once via `login.php`, then run:
   ```sql
   UPDATE ad_accounts SET role = 'admin', is_verified = 1 WHERE user_socialgem_id = 'YOUR_USER_ID';
   ```

4. **Test Promo Code**
   The migration seeds promo code `WELCOME25` ($25 starter credit) for instant testing in `billing.php`.

5. **Integrate With `feed.php`**
   Follow [integration/feed_php_snippet.php](integration/feed_php_snippet.php) to inject approved native ads into your existing SocialGem feed while honoring `hidden_ad_ids`.
