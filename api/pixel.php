<?php
/**
 * SocialGem Ads Platform — Conversion Pixel, S2S Postback & Retargeting API
 * GET/POST /api/pixel.php?token=PIX_TOKEN&event=purchase&value=49.00&sg_click_id=sgc_...
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/FraudGuard.php';
require_once dirname(__DIR__) . '/includes/Security.php';

SGSecurity::enforceRateLimit('pixel', 200, 60);

$input = SGDB::readJsonInput();
$req = array_merge($_GET, $input);

$token = trim((string)($req['token'] ?? ''));
if ($token === '') {
    SGDB::jsonResponse(['success' => false, 'error' => 'Missing pixel token'], 400);
}

$conn = SGDB::tryConn();
if (!$conn) SGDB::jsonResponse(['success' => false], 503);

$pStmt = $conn->prepare("SELECT * FROM ad_conversion_pixels WHERE pixel_token = ? LIMIT 1");
$pStmt->bind_param('s', $token);
$pStmt->execute();
$pixel = $pStmt->get_result()->fetch_assoc();
$pStmt->close();

if (!$pixel) SGDB::jsonResponse(['success' => false, 'error' => 'Invalid pixel token'], 404);

$accId = (int)$pixel['account_id'];
$pixId = (int)$pixel['id'];
$eventName = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($req['event'] ?? 'pageview')), 0, 60) ?: 'pageview';
$valueUsd  = round(max(0.0, (float)($req['value'] ?? 0)), 2);
$clickId   = substr(trim((string)($req['sg_click_id'] ?? '')), 0, 80);
$pageUrl   = substr(trim((string)($req['page_url'] ?? ($_SERVER['HTTP_REFERER'] ?? ''))), 0, 500);
$source    = ($req['source'] ?? '') === 's2s_postback' ? 's2s_postback' : 'js_pixel';
$vTok      = trim((string)($req['visitor_token'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
$vHash     = FraudGuard::hashIp($vTok);

$conn->query("UPDATE ad_conversion_pixels SET total_fires = total_fires + 1, last_fired_at = NOW() WHERE id = $pixId");

// Populate any linked Retargeting Custom Audiences
if (SGDB::tableExists('ad_custom_audiences') && SGDB::tableExists('ad_audience_members')) {
    $audRes = @$conn->query("SELECT id FROM ad_custom_audiences WHERE account_id = $accId AND pixel_token = '" . $conn->real_escape_string($token) . "'");
    if ($audRes) {
        while ($ar = $audRes->fetch_assoc()) {
            $aid = (int)$ar['id'];
            $mStmt = @$conn->prepare("INSERT INTO ad_audience_members (audience_id, visitor_hash, last_seen_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE last_seen_at = NOW()");
            if ($mStmt) {
                $mStmt->bind_param('is', $aid, $vHash);
                $mStmt->execute();
                $mStmt->close();
            }
            @$conn->query("UPDATE ad_custom_audiences SET member_count = (SELECT COUNT(*) FROM ad_audience_members WHERE audience_id = $aid) WHERE id = $aid");
        }
    }
}

// Log conversion event if not just a passive pageview
if ($eventName !== 'pageview' && SGDB::tableExists('ad_conversions')) {
    $cStmt = $conn->prepare("INSERT INTO ad_conversions (account_id, pixel_id, click_id, event_name, value_usd, source, page_url, visitor_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $cStmt->bind_param('iissdsss', $accId, $pixId, $clickId, $eventName, $valueUsd, $source, $pageUrl, $vHash);
    $cStmt->execute();
    $cStmt->close();
}

SGDB::jsonResponse(['success' => true, 'event' => $eventName]);
