<?php
/**
 * SocialGem Ads Platform — Central Configuration
 * Supports environment variable overrides for clean production deployment.
 */

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_set_cookie_params([
        'lifetime' => 86400 * 30,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

return [
    'app' => [
        'name'       => 'SocialGem Ads',
        'tagline'    => 'Stories that reach the readers already thinking about you.',
        'base_url'   => getenv('SG_ADS_BASE_URL') ?: '',
        'brand_logo' => 'https://socialgem.org/logo.jpg',
        'site_url'   => 'https://socialgem.net',
        'env'        => getenv('SG_ADS_ENV') ?: 'production',
        'timezone'   => 'UTC',
    ],

    // Connects directly to existing iamsuyya_myjourney database
    'db' => [
        'host'    => getenv('SG_DB_HOST') ?: 'localhost',
        'user'    => getenv('SG_DB_USER') ?: 'iamsuyya_myjourney',
        'pass'    => getenv('SG_DB_PASS') ?: 'SocialGemudeme1#',
        'name'    => getenv('SG_DB_NAME') ?: 'iamsuyya_myjourney',
        'charset' => 'utf8mb4',
    ],

    // Existing SocialGem Auth & Graph endpoints (verified from UniversalOnboardingScreen.tsx & feed.php)
    'socialgem_auth' => [
        'login_api'          => 'https://socialgem.net/appsignin.php',
        'signup_api'         => 'https://socialgem.net/core/auth/create_account.php',
        'username_check_api' => 'https://socialgem.net/myjourney/api/username_signup.php',
        'email_check_api'    => 'https://socialgem.net/myjourney/api/check_email.php',
        'graph_user_api'     => 'https://socialgem.net/graph/user.php',
        'reset_password_url' => 'https://socialgem.net/appconnect/forgotpassword.php',
        'cookie_domain'      => '.socialgem.net',
    ],

    // Optional internal relevance engine key (never exposed to advertisers)
    'embeddings' => [
        'enabled'   => (bool)(getenv('GEMINI_API_KEY') ?: false),
        'api_key'   => getenv('GEMINI_API_KEY') ?: '',
        'model'     => getenv('GEMINI_EMBEDDING_MODEL') ?: 'text-embedding-004',
        'dimension' => 768,
        'timeout'   => 12,
    ],

    // AdSense-style preset rejection reasons for Publisher Site reviews
    'publisher_rejection_reasons' => [
        'low_value_content'     => 'Low-value or insufficient original content',
        'prohibited_content'    => 'Prohibited, adult, or harmful content',
        'site_unreachable'      => 'Site is unreachable, down, or under construction',
        'invalid_traffic'       => 'Invalid or suspicious traffic patterns detected',
        'missing_privacy'       => 'Missing privacy policy or transparency disclosures',
        'policy_violation'      => 'Policy violation or deceptive ad placement risk',
        'verification_failed'   => 'Domain ownership verification could not be confirmed',
    ],

    // Preset rejection reasons for Ad Creatives
    'ad_rejection_reasons' => [
        'misleading_claim'      => 'Misleading or unsubstantiated claims',
        'low_quality_creative'  => 'Creative quality or clarity does not meet standards',
        'destination_mismatch'  => 'Destination URL broken or mismatches ad promise',
        'prohibited_category'   => 'Prohibited product, service, or sensitive content',
        'policy_violation'      => 'Violates SocialGem advertising guidelines',
    ],

    // Hard-coded fallback admin SocialGem user IDs (in addition to ad_accounts.role = 'admin')
    'admin_user_ids' => array_filter(array_map('trim', explode(',', getenv('SG_ADS_ADMIN_IDS') ?: ''))),

    // Upload configuration for ad creative media
    'uploads' => [
        'dir'          => dirname(__DIR__) . '/uploads',
        'public_path'  => 'uploads',
        'max_bytes'    => 10 * 1024 * 1024, // 10 MB
        'allowed_mime' => [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            'video/mp4'  => 'mp4',
        ],
    ],

    // Security salt for hashing IPs & UAs in ad_events / fraud logs
    'security' => [
        'hash_salt' => getenv('SG_ADS_HASH_SALT') ?: 'sg-ads-salt-change-in-production-2026',
    ],
];
