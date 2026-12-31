<?php
/**
 * SocialGem Ads Platform — Contextual & Geo Ad Serving API (v2)
 * Serves Story Ads & Interstitials to:
 * - Tidings (always enabled)
 * - SocialGem App
 * - Approved Publisher Network websites (with page URL + content + visitor location analysis)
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

SGSecurity::enforceRateLimit('serve', 180, 60);

$input = SGDB::readJsonInput();
$req = array_merge($_GET, $input);

$conn = SGDB::tryConn();
$placement = strtolower(trim((string)($req['placement'] ?? 'tidings')));
$format = strtolower(trim((string)($req['format'] ?? '')));
$pubSiteId = 0;
$adUnitId = 0;

// If served on a Publisher Website via unit_key, verify the site is approved & active
$unitKey = trim((string)($req['unit_key'] ?? ''));
if ($unitKey !== '' && $conn) {
    $uStmt = @$conn->prepare("
        SELECT u.id AS unit_id, u.site_id, u.format, u.status AS unit_status,
               s.status AS site_status, s.domain, s.ads_enabled, s.story_ads_enabled, s.interstitial_enabled
        FROM ad_publisher_units u
        INNER JOIN ad_publisher_sites s ON s.id = u.site_id
        WHERE u.unit_key = ? LIMIT 1
    ");
    if ($uStmt) {
        $uStmt->bind_param('s', $unitKey);
        $uStmt->execute();
        $unit = $uStmt->get_result()->fetch_assoc();
        $uStmt->close();

        if (!$unit || $unit['unit_status'] !== 'active' || $unit['site_status'] !== 'approved' || (int)$unit['ads_enabled'] !== 1) {
            SGDB::jsonResponse(['success' => true, 'count' => 0, 'ads' => [], 'reason' => 'unit_inactive_or_unapproved']);
        }
        $adUnitId = (int)$unit['unit_id'];
        $pubSiteId = (int)$unit['site_id'];
        $placement = 'publisher_network';
        $format = ($unit['format'] === 'interstitial') ? 'interstitial' : 'story_ad';

        if ($format === 'story_ad' && (int)$unit['story_ads_enabled'] !== 1) {
            SGDB::jsonResponse(['success' => true, 'count' => 0, 'ads' => []]);
        }
        if ($format === 'interstitial' && (int)$unit['interstitial_enabled'] !== 1) {
            SGDB::jsonResponse(['success' => true, 'count' => 0, 'ads' => []]);
        }
    }
}

$hiddenAdIds = [];
if (!empty($req['hidden_ad_ids'])) {
    $hiddenAdIds = is_array($req['hidden_ad_ids'])
        ? $req['hidden_ad_ids']
        : explode(',', (string)$req['hidden_ad_ids']);
}

// Detect visitor location server-side (CDN headers -> cached GeoLocator -> client hint)
$visitorCountry = GeoLocator::resolveCountry() ?: strtoupper(trim((string)($req['country'] ?? '')));

$ads = AdAuction::selectAds([
    'user_socialgem_id' => $req['user_socialgem_id'] ?? ($req['user_id'] ?? ''),
    'placement'         => $placement,
    'format'            => $format,
    'limit'             => (int)($req['limit'] ?? ($format === 'interstitial' ? 1 : 2)),
    'hidden_ad_ids'     => $hiddenAdIds,
    'device_type'       => $req['device_type'] ?? '',
    'country'           => $visitorCountry,
    'lat'               => $req['lat'] ?? null,
    'lng'               => $req['lng'] ?? null,
    'context_mood'      => $req['context_mood'] ?? '',
    'context_note_id'   => $req['context_note_id'] ?? 0,
    'page_url'          => $req['page_url'] ?? ($_SERVER['HTTP_REFERER'] ?? ''),
    'page_title'        => $req['page_title'] ?? '',
    'page_content'      => $req['page_content'] ?? '',
]);

// Attach publisher site/unit IDs and HMAC signed serve token for anti-forgery verification
$serveTs = time();
foreach ($ads as &$a) {
    if ($pubSiteId > 0) {
        $a['publisher_site_id'] = $pubSiteId;
        $a['ad_unit_id'] = $adUnitId;
    }
    $a['serve_ts']  = $serveTs;
    $a['serve_sig'] = SGSecurity::signAdToken((int)$a['creative_id'], (string)$a['placement'], (int)($a['publisher_site_id'] ?? 0), $serveTs);
}
unset($a);

SGDB::jsonResponse([
    'success'         => true,
    'count'           => count($ads),
    'visitor_country' => $visitorCountry,
    'interval'        => (int)SGDB::setting('feed_ad_interval', 5),
    'ads'             => $ads,
]);
