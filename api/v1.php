<?php
/**
 * SocialGem Ads Platform — Public Developer REST API v1
 * Auth: Authorization: Bearer sg_live_...
 * Endpoints:
 *   GET  /api/v1.php?resource=campaigns
 *   GET  /api/v1.php?resource=analytics&days=30
 *   GET  /api/v1.php?resource=wallet
 *   POST /api/v1.php?resource=campaigns&action=pause|resume  {"campaign_id": 12}
 */

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/Security.php';

SGSecurity::enforceRateLimit('api_v1', 120, 60);

$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['Authorization'] ?? '');
$rawKey = '';
if (preg_match('/Bearer\s+(.+)$/i', trim($authHeader), $m)) {
    $rawKey = trim($m[1]);
}
if ($rawKey === '') {
    SGDB::jsonResponse(['success' => false, 'error' => 'Missing Bearer API key. Generate one at /developers.'], 401);
}

$conn = SGDB::conn();
$keyHash = hash('sha256', $rawKey);
$st = $conn->prepare("
    SELECT k.*, acc.status AS acc_status, acc.wallet_balance_usd, acc.billing_currency
    FROM ad_api_keys k
    INNER JOIN ad_accounts acc ON acc.id = k.account_id
    WHERE k.key_hash = ? AND k.is_active = 1 LIMIT 1
");
$st->bind_param('s', $keyHash);
$st->execute();
$keyRow = $st->get_result()->fetch_assoc();
$st->close();

if (!$keyRow || $keyRow['acc_status'] !== 'active') {
    SGDB::jsonResponse(['success' => false, 'error' => 'Invalid or revoked API key.'], 401);
}

$kid = (int)$keyRow['id'];
$accountId = (int)$keyRow['account_id'];
$conn->query("UPDATE ad_api_keys SET requests_count = requests_count + 1, last_used_at = NOW() WHERE id = $kid");

$resource = strtolower(trim((string)($_GET['resource'] ?? 'campaigns')));
$action   = strtolower(trim((string)($_GET['action'] ?? 'list')));
$input    = SGDB::readJsonInput();

if ($resource === 'wallet') {
    SGDB::jsonResponse([
        'success'          => true,
        'account_id'       => $accountId,
        'balance_usd'      => (float)$keyRow['wallet_balance_usd'],
        'billing_currency' => $keyRow['billing_currency'],
    ]);
}

if ($resource === 'campaigns' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $conn->query("SELECT id, name, objective, status, budget_type, daily_budget_usd, spent_usd, total_impressions, total_clicks, created_at FROM ad_campaigns WHERE account_id = $accountId ORDER BY id DESC LIMIT 100")->fetch_all(MYSQLI_ASSOC);
    SGDB::jsonResponse(['success' => true, 'count' => count($rows), 'campaigns' => $rows]);
}

if ($resource === 'campaigns' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cid = (int)($input['campaign_id'] ?? 0);
    if (in_array($action, ['pause', 'resume'], true) && $cid > 0) {
        $newStatus = $action === 'pause' ? 'paused' : 'active';
        $u = $conn->prepare("UPDATE ad_campaigns SET status = ? WHERE id = ? AND account_id = ?");
        $u->bind_param('sii', $newStatus, $cid, $accountId);
        $u->execute();
        $u->close();
        SGDB::jsonResponse(['success' => true, 'campaign_id' => $cid, 'status' => $newStatus]);
    }
    SGDB::jsonResponse(['success' => false, 'error' => 'Supported POST actions: pause, resume'], 400);
}

if ($resource === 'analytics') {
    $days = max(1, min(90, (int)($_GET['days'] ?? 30)));
    $since = gmdate('Y-m-d', strtotime("-{$days} days"));
    $rows = $conn->query("SELECT stat_date, placement, ad_format, SUM(impressions) impressions, SUM(clicks) clicks, SUM(invalid_clicks) invalid_clicks, SUM(spend_usd) spend_usd FROM ad_daily_stats WHERE account_id = $accountId AND stat_date >= '$since' GROUP BY stat_date, placement, ad_format ORDER BY stat_date ASC")->fetch_all(MYSQLI_ASSOC);
    SGDB::jsonResponse(['success' => true, 'days' => $days, 'data' => $rows]);
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unknown resource. Use campaigns, analytics, or wallet.'], 404);
