<?php
/**
 * SocialGem Ads Platform — Completed Story Read Reporting API
 * Called by SocialGem mobile/web app when a reader finishes a story in an open journal.
 * Credits publisher Net-30 earnings based on: base_rate × story category value × reader geo.
 *
 * POST /api/journal_read.php
 * {
 *   "folder_id": 44,
 *   "note_id": 1234,
 *   "reader_user_id": "99",
 *   "read_duration_seconds": 62,
 *   "scroll_pct": 95,
 *   "category": "Technology",
 *   "country": "US",          // optional; auto-detected from headers if omitted
 *   "device_type": "ios"      // optional
 * }
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/FraudGuard.php';
require_once dirname(__DIR__) . '/includes/Security.php';
require_once dirname(__DIR__) . '/includes/GeoLocator.php';

SGSecurity::enforceRateLimit('journal_read', 90, 60);

$settings = SGDB::settings();
if (($settings['journal_monetization_enabled'] ?? '1') !== '1') {
    SGDB::jsonResponse(['success' => true, 'credited' => false, 'reason' => 'journal_monetization_disabled']);
}

// Optional shared secret verification when configured in Admin Controls
$appSecret = trim((string)($settings['app_read_api_secret'] ?? ''));
if ($appSecret !== '') {
    $provided = trim((string)($_SERVER['HTTP_X_SG_APP_SECRET'] ?? ''));
    if (!hash_equals($appSecret, $provided)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Unauthorized app secret'], 403);
    }
}

$input = SGDB::readJsonInput();
$folderId = (int)($input['folder_id'] ?? 0);
$noteId   = (int)($input['note_id'] ?? 0);
$readerId = trim((string)($input['reader_user_id'] ?? ($input['user_id'] ?? '')));
$duration = max(0, (int)($input['read_duration_seconds'] ?? 0));
$scroll   = max(0, min(100, (int)($input['scroll_pct'] ?? 0)));
$ua       = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$ip       = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$ipHash   = FraudGuard::hashIp($ip);
$device   = in_array($input['device_type'] ?? '', ['ios', 'android', 'web', 'unknown'], true)
    ? $input['device_type'] : FraudGuard::detectDevice($ua);
$country  = strtoupper(trim((string)(GeoLocator::resolveCountry() ?: ($input['country'] ?? ''))));
if (!preg_match('/^[A-Z]{2}$/', $country)) $country = '';

if ($folderId <= 0 || $noteId <= 0) {
    SGDB::jsonResponse(['success' => false, 'error' => 'folder_id and note_id are required.'], 422);
}

$conn = SGDB::tryConn();
if (!$conn || !SGDB::tableExists('ad_journal_monetization')) {
    SGDB::jsonResponse(['success' => false, 'error' => 'Monetization service unavailable'], 503);
}

// Look up enrolled monetized journal
$jmStmt = $conn->prepare("
    SELECT jm.*, acc.user_socialgem_id AS owner_uid, acc.status AS account_status
    FROM ad_journal_monetization jm
    INNER JOIN ad_accounts acc ON acc.id = jm.account_id
    WHERE jm.folder_id = ? LIMIT 1
");
$jmStmt->bind_param('i', $folderId);
$jmStmt->execute();
$jm = $jmStmt->get_result()->fetch_assoc();
$jmStmt->close();

if (!$jm || $jm['status'] !== 'approved' || (int)$jm['is_enabled'] !== 1 || $jm['account_status'] !== 'active') {
    SGDB::jsonResponse(['success' => true, 'credited' => false, 'reason' => 'journal_not_monetized']);
}

$category = trim((string)($input['category'] ?? ($jm['category'] ?: 'General')));
if ($category === '') $category = 'General';

// Category value multiplier (high-intent advertiser categories earn more)
function getCategoryMultiplier(string $cat): float
{
    $c = strtolower(trim($cat));
    $map = [
        'finance'        => 1.55,
        'investing'      => 1.55,
        'business'       => 1.45,
        'technology'     => 1.45,
        'tech'           => 1.45,
        'startups'       => 1.45,
        'career'         => 1.35,
        'health'         => 1.30,
        'wellness'       => 1.25,
        'education'      => 1.25,
        'travel'         => 1.20,
        'lifestyle'      => 1.15,
        'culture'        => 1.10,
        'creative'       => 1.10,
        'writing'        => 1.10,
        'arts'           => 1.05,
        'entertainment'  => 1.00,
    ];
    foreach ($map as $key => $mult) {
        if (strpos($c, $key) !== false) return $mult;
    }
    return 1.00;
}

// Reader Geo tier & multiplier
function getGeoPricing(string $country, array $settings): array
{
    $tier1 = ['US','GB','CA','AU','DE','FR','NL','CH','SE','NO','DK','FI','IE','NZ','AT','BE','LU'];
    $tier2 = ['AE','SG','JP','KR','IT','ES','PT','BR','ZA','MX','PL','CZ','IL','MY','SA','QA'];
    if (in_array($country, $tier1, true)) {
        return ['tier' => 'tier1', 'mult' => (float)($settings['journal_tier1_multiplier'] ?? 1.60)];
    }
    if (in_array($country, $tier2, true)) {
        return ['tier' => 'tier2', 'mult' => (float)($settings['journal_tier2_multiplier'] ?? 1.15)];
    }
    return ['tier' => 'tier3', 'mult' => (float)($settings['journal_tier3_multiplier'] ?? 0.65)];
}

// Validate genuine completed read
$minSec    = max(5, (int)($settings['journal_min_read_seconds'] ?? 15));
$minScroll = max(50, (int)($settings['journal_min_scroll_pct'] ?? 80));

$isValid = 1;
$invalidReason = null;

if (FraudGuard::isBotUserAgent($ua)) {
    $isValid = 0; $invalidReason = 'bot_user_agent';
} elseif ($readerId !== '' && $readerId === (string)$jm['owner_uid']) {
    $isValid = 0; $invalidReason = 'owner_self_read';
} elseif ($duration < $minSec) {
    $isValid = 0; $invalidReason = 'read_too_short';
} elseif ($scroll < $minScroll) {
    $isValid = 0; $invalidReason = 'incomplete_scroll';
} else {
    // 24h deduplication per reader or IP on same story
    $dStmt = $conn->prepare("
        SELECT id FROM ad_journal_reads
        WHERE note_id = ? AND is_valid = 1
          AND ((? <> '' AND reader_socialgem_id = ?) OR ip_hash = ?)
          AND created_at >= (NOW() - INTERVAL 24 HOUR)
        LIMIT 1
    ");
    $dStmt->bind_param('isss', $noteId, $readerId, $readerId, $ipHash);
    $dStmt->execute();
    $dup = $dStmt->get_result()->fetch_assoc();
    $dStmt->close();
    if ($dup) {
        $isValid = 0; $invalidReason = 'duplicate_read_24h';
    }
}

$baseRate = max(0.001, (float)($settings['journal_base_rate_usd'] ?? 0.015));
$catMult  = getCategoryMultiplier($category);
$geo      = getGeoPricing($country, $settings);
$geoTier  = $geo['tier'];
$geoMult  = $geo['mult'];
$earned   = $isValid === 1 ? round($baseRate * $catMult * $geoMult, 5) : 0.0;

$jmId  = (int)$jm['id'];
$accId = (int)$jm['account_id'];
$today = gmdate('Y-m-d');

$conn->begin_transaction();
try {
    $ins = $conn->prepare("
        INSERT INTO ad_journal_reads
        (monetization_id, account_id, folder_id, note_id, reader_socialgem_id, category, reader_country,
         geo_tier, base_rate_usd, category_multiplier, geo_multiplier, earned_usd, read_duration_seconds,
         scroll_pct, device_type, ip_hash, is_valid, invalid_reason)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $ins->bind_param(
        'iiiissssddddiissss',
        $jmId, $accId, $folderId, $noteId, $readerId, $category, $country,
        $geoTier, $baseRate, $catMult, $geoMult, $earned, $duration,
        $scroll, $device, $ipHash, $isValid, $invalidReason
    );
    $ins->execute();
    $ins->close();

    if ($isValid === 1) {
        $conn->query("UPDATE ad_journal_monetization SET total_paid_reads = total_paid_reads + 1, total_earnings_usd = total_earnings_usd + $earned, last_read_at = NOW() WHERE id = $jmId");
        // Roll into unified publisher Net-30 daily stats (site_id = 0 denotes Open Journals pool)
        $pds = $conn->prepare("
            INSERT INTO ad_publisher_daily_stats (stat_date, site_id, account_id, ad_format, impressions, valid_clicks, earnings_usd)
            VALUES (?, 0, ?, 'journal_read', 1, 1, ?)
            ON DUPLICATE KEY UPDATE
                impressions = impressions + 1,
                valid_clicks = valid_clicks + 1,
                earnings_usd = earnings_usd + VALUES(earnings_usd)
        ");
        $pds->bind_param('sid', $today, $accId, $earned);
        $pds->execute();
        $pds->close();
    } else {
        $conn->query("UPDATE ad_journal_monetization SET total_invalid_reads = total_invalid_reads + 1 WHERE id = $jmId");
    }

    $conn->commit();
    SGDB::jsonResponse([
        'success'             => true,
        'credited'            => ($isValid === 1),
        'reason'              => $invalidReason,
        'earned_usd'          => $earned,
        'geo_tier'            => $geoTier,
        'category_multiplier' => $catMult,
        'geo_multiplier'      => $geoMult,
    ]);
} catch (\Throwable $e) {
    $conn->rollback();
    SGDB::jsonResponse(['success' => false, 'error' => 'Failed to log story read'], 500);
}
