<?php
/**
 * SocialGem Ads Platform — Event Tracking API (v2)
 * Real-traffic FraudGuard verification + advertiser spend + publisher CPC Net-30 credit.
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once dirname(__DIR__) . '/includes/AdAuction.php';
require_once dirname(__DIR__) . '/includes/Security.php';
require_once dirname(__DIR__) . '/includes/GeoLocator.php';

SGSecurity::enforceRateLimit('track', 120, 60);

$input = SGDB::readJsonInput();
$req = array_merge($_GET, $input);

// Handle GDPR / Ad Choices opt-out consent update
$evType = strtolower(trim((string)($req['event_type'] ?? '')));
if ($evType === 'consent') {
    $conn = SGDB::tryConn();
    if ($conn && SGDB::tableExists('ad_consent_logs')) {
        $vHash = FraudGuard::hashIp((string)($req['visitor_token'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
        $pers = !empty($req['personalized_ads']) ? 1 : 0;
        $reg = substr(strtoupper((string)($req['region'] ?? GeoLocator::resolveCountry() ?: 'GLOBAL')), 0, 16);
        $tcf = substr((string)($req['tcf_string'] ?? ''), 0, 255);
        $st = $conn->prepare("INSERT INTO ad_consent_logs (visitor_hash, region, personalized_ads, tcf_string) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE personalized_ads=VALUES(personalized_ads), tcf_string=VALUES(tcf_string)");
        $st->bind_param('ssis', $vHash, $reg, $pers, $tcf);
        $st->execute();
        $st->close();
    }
    SGDB::jsonResponse(['success' => true]);
}

// Handle Video Ad Quartile completion tracking (video_q25, video_q50, video_q75, video_q100)
if (in_array($evType, ['video_q25', 'video_q50', 'video_q75', 'video_q100'], true)) {
    $cid = (int)($req['creative_id'] ?? 0);
    $conn = SGDB::tryConn();
    if ($conn && $cid > 0) {
        @$conn->query("UPDATE ad_creatives SET {$evType} = {$evType} + 1 WHERE id = $cid");
    }
    SGDB::jsonResponse(['success' => true, 'quartile' => $evType]);
}

// Async Event Queue Buffer mode (for high-volume burst absorption)
if (SGDB::setting('async_event_queue_enabled', '0') === '1' && in_array($evType, ['impression', 'viewable'], true)) {
    $conn = SGDB::tryConn();
    if ($conn && SGDB::tableExists('ad_event_queue')) {
        $req['ip'] = $_SERVER['REMOTE_ADDR'] ?? '';
        $req['ua'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $json = json_encode($req);
        $q = $conn->prepare("INSERT INTO ad_event_queue (payload_json) VALUES (?)");
        $q->bind_param('s', $json);
        $q->execute();
        $q->close();
        SGDB::jsonResponse(['success' => true, 'queued' => true]);
    }
}

// Verify HMAC serve signature on clicks/impressions when enabled
if (SGDB::setting('require_signed_ad_tokens', '1') === '1' && in_array($evType, ['click', 'impression'], true)) {
    $cid = (int)($req['creative_id'] ?? 0);
    $pl  = trim((string)($req['placement'] ?? 'tidings'));
    $ps  = (int)($req['publisher_site_id'] ?? 0);
    $ts  = (int)($req['serve_ts'] ?? 0);
    $sig = trim((string)($req['serve_sig'] ?? ''));
    if ($sig !== '' || $pl === 'publisher_network') {
        if (!SGSecurity::verifyAdToken($cid, $pl, $ps, $ts, $sig)) {
            $conn = SGDB::tryConn();
            if ($conn) {
                FraudGuard::recordFraudAndMaybeRestrict($conn, [
                    'creative_id'       => $cid,
                    'publisher_site_id' => $ps,
                    'reason'            => 'invalid_or_forged_event_signature',
                    'severity'          => 'high',
                    'risk_delta'        => 25,
                    'ip_hash'           => FraudGuard::hashIp((string)($_SERVER['REMOTE_ADDR'] ?? '')),
                    'details'           => "Rejected unsigned/tampered {$evType} on {$pl}",
                ]);
            }
            SGDB::jsonResponse(['success' => false, 'error' => 'Invalid event signature'], 403);
        }
    }
}

$result = AdAuction::recordEvent([
    'creative_id'       => $req['creative_id'] ?? 0,
    'ad_id'             => $req['ad_id'] ?? '',
    'event_type'        => $req['event_type'] ?? '',
    'user_socialgem_id' => $req['user_socialgem_id'] ?? ($req['user_id'] ?? ''),
    'placement'         => $req['placement'] ?? 'tidings',
    'publisher_site_id' => $req['publisher_site_id'] ?? null,
    'ad_unit_id'        => $req['ad_unit_id'] ?? null,
    'page_url'          => $req['page_url'] ?? ($_SERVER['HTTP_REFERER'] ?? null),
    'page_title'        => $req['page_title'] ?? null,
    'context_note_id'   => $req['context_note_id'] ?? null,
    'context_mood'      => $req['context_mood'] ?? null,
    'dwell_seconds'     => $req['dwell_seconds'] ?? 0,
    'time_to_click_ms'  => $req['time_to_click_ms'] ?? null,
    'visitor_token'     => $req['visitor_token'] ?? '',
    'match_score'       => $req['match_score'] ?? null,
    'ecpm_score'        => $req['ecpm_score'] ?? null,
    'device_type'       => $req['device_type'] ?? '',
    'country'           => $req['country'] ?? GeoLocator::resolveCountry(),
]);

SGDB::jsonResponse($result, !empty($result['success']) ? 200 : 400);
