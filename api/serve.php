<?php
/**
 * SocialGem Ads Platform — Contextual, Geo & Auto Ads Serving API (v3)
 * Serves Story Ads & Interstitials to:
 * - Tidings (always enabled)
 * - SocialGem App
 * - Approved Publisher Websites via Auto Ads (single site script) or explicit unit_key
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

SGSecurity::enforceRateLimit('serve', 200, 60);

$input = SGDB::readJsonInput();
$req = array_merge($_GET, $input);

$conn = SGDB::tryConn();
$mode = strtolower(trim((string)($req['mode'] ?? '')));
$siteIdParam = (int)($req['site_id'] ?? ($req['site'] ?? 0));
$unitKey = trim((string)($req['unit_key'] ?? ''));

$hiddenAdIds = [];
if (!empty($req['hidden_ad_ids'])) {
    $hiddenAdIds = is_array($req['hidden_ad_ids'])
        ? $req['hidden_ad_ids']
        : explode(',', (string)$req['hidden_ad_ids']);
}

$visitorCountry = GeoLocator::resolveCountry() ?: strtoupper(trim((string)($req['country'] ?? '')));
$pageUrl = (string)($req['page_url'] ?? ($_SERVER['HTTP_REFERER'] ?? ''));
$pageTitle = (string)($req['page_title'] ?? '');
$pageContent = (string)($req['page_content'] ?? '');
$serveTs = time();

// ============================================================================
// AUTO ADS MODE (Single Script per Website — AdSense-Style Default)
// Automatically returns both optimal Story Ads + Post-Load Interstitial
// ============================================================================
if (($mode === 'auto' || ($siteIdParam > 0 && $unitKey === '')) && $conn) {
    $site = null;
    if ($siteIdParam > 0) {
        $sStmt = @$conn->prepare("
            SELECT id, domain, status, ads_enabled, story_ads_enabled, interstitial_enabled
            FROM ad_publisher_sites WHERE id = ? LIMIT 1
        ");
        if ($sStmt) {
            $sStmt->bind_param('i', $siteIdParam);
            $sStmt->execute();
            $site = $sStmt->get_result()->fetch_assoc();
            $sStmt->close();
        }
    } elseif ($pageUrl !== '') {
        $host = strtolower((string)(parse_url($pageUrl, PHP_URL_HOST) ?? ''));
        $host = preg_replace('/^www\./', '', $host);
        if ($host !== '') {
            $sStmt = @$conn->prepare("
                SELECT id, domain, status, ads_enabled, story_ads_enabled, interstitial_enabled
                FROM ad_publisher_sites WHERE domain = ? LIMIT 1
            ");
            if ($sStmt) {
                $sStmt->bind_param('s', $host);
                $sStmt->execute();
                $site = $sStmt->get_result()->fetch_assoc();
                $sStmt->close();
            }
        }
    }

    if (!$site || $site['status'] !== 'approved' || (int)$site['ads_enabled'] !== 1) {
        SGDB::jsonResponse([
            'success'      => true,
            'mode'         => 'auto',
            'story_ads'    => [],
            'interstitial' => null,
            'reason'       => 'site_inactive_or_unapproved',
        ]);
    }

    $pubSiteId = (int)$site['id'];
    $storyOn = ((int)$site['story_ads_enabled'] === 1) && (SGDB::setting('story_ad_format_enabled', '1') === '1');
    $intOn   = ((int)$site['interstitial_enabled'] === 1) && (SGDB::setting('interstitial_format_enabled', '1') === '1');

    // Resolve default unit IDs for clean per-format attribution
    $storyUnitId = 0;
    $intUnitId = 0;
    $uRes = @$conn->query("SELECT id, format FROM ad_publisher_units WHERE site_id = $pubSiteId AND status = 'active' ORDER BY id ASC");
    if ($uRes) {
        while ($ur = $uRes->fetch_assoc()) {
            if ($ur['format'] === 'story_ad' && $storyUnitId === 0) $storyUnitId = (int)$ur['id'];
            if ($ur['format'] === 'interstitial' && $intUnitId === 0) $intUnitId = (int)$ur['id'];
        }
    }

    $baseCtx = [
        'user_socialgem_id' => $req['user_socialgem_id'] ?? '',
        'placement'         => 'publisher_network',
        'hidden_ad_ids'     => $hiddenAdIds,
        'device_type'       => $req['device_type'] ?? '',
        'country'           => $visitorCountry,
        'page_url'          => $pageUrl,
        'page_title'        => $pageTitle,
        'page_content'      => $pageContent,
    ];

    $requestedSlots = max(1, min(4, (int)($req['story_slots'] ?? 3)));
    $storyAds = [];
    if ($storyOn) {
        $storyAds = AdAuction::selectAds(array_merge($baseCtx, [
            'format' => 'story_ad',
            'limit'  => $requestedSlots,
        ]));
        foreach ($storyAds as &$a) {
            $a['publisher_site_id'] = $pubSiteId;
            $a['ad_unit_id']        = $storyUnitId ?: null;
            $a['visitor_country']   = $visitorCountry;
            $a['serve_ts']          = $serveTs;
            $a['serve_sig']         = SGSecurity::signAdToken((int)$a['creative_id'], 'publisher_network', $pubSiteId, $serveTs);
        }
        unset($a);
    }

    $interstitialAd = null;
    if ($intOn) {
        $intList = AdAuction::selectAds(array_merge($baseCtx, [
            'format' => 'interstitial',
            'limit'  => 1,
        ]));
        if (!empty($intList[0])) {
            $interstitialAd = $intList[0];
            $interstitialAd['publisher_site_id'] = $pubSiteId;
            $interstitialAd['ad_unit_id']        = $intUnitId ?: null;
            $interstitialAd['visitor_country']   = $visitorCountry;
            $interstitialAd['serve_ts']          = $serveTs;
            $interstitialAd['serve_sig']         = SGSecurity::signAdToken((int)$interstitialAd['creative_id'], 'publisher_network', $pubSiteId, $serveTs);
        }
    }

    SGDB::jsonResponse([
        'success'         => true,
        'mode'            => 'auto',
        'site_id'         => $pubSiteId,
        'visitor_country' => $visitorCountry,
        'config'          => [
            'story_ads_enabled'         => $storyOn,
            'interstitial_enabled'      => $intOn,
            'max_story_ads'             => $requestedSlots,
            'min_paragraphs_between'    => 3,
            'interstitial_delay_ms'     => 1200,
            'interstitial_cooldown_sec' => 180,
        ],
        'story_ads'       => $storyAds,
        'interstitial'    => $interstitialAd,
    ]);
}

// ============================================================================
// STANDARD MODE (Tidings, SocialGem App, or explicit manual unit_key)
// ============================================================================
$placement = strtolower(trim((string)($req['placement'] ?? 'tidings')));
$format = strtolower(trim((string)($req['format'] ?? '')));
$pubSiteId = 0;
$adUnitId = 0;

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
    'page_url'          => $pageUrl,
    'page_title'        => $pageTitle,
    'page_content'      => $pageContent,
]);

foreach ($ads as &$a) {
    if ($pubSiteId > 0) {
        $a['publisher_site_id'] = $pubSiteId;
        $a['ad_unit_id'] = $adUnitId;
    }
    $a['visitor_country'] = $visitorCountry;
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
