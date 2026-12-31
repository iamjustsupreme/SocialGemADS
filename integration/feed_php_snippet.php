<?php
/**
 * SocialGem Ads — Drop-in Integration Snippet for socialgem.net/myjourney/api/feed.php
 *
 * Place this right BEFORE `$conn->close();` and `echo json_encode(...)` in feed.php.
 * It uses your existing `$socialGemId`, `$mergedHiddenAdIds`, `$req`, `$userHomeLat`,
 * `$userHomeLng`, and `$finalOutput` variables seamlessly.
 */

$adsEnginePath = '/path/to/SocialGemADS/includes/AdAuction.php'; // <-- Update server path

if (is_file($adsEnginePath) && count($finalOutput) >= 3) {
    require_once $adsEnginePath;

    $adInterval = max(3, (int)SGDB::setting('feed_ad_interval', 5));
    $maxAdsPerPage = max(1, (int)SGDB::setting('max_ads_per_feed_page', 2));

    $deviceType = 'unknown';
    $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false) $deviceType = 'ios';
    elseif (strpos($ua, 'android') !== false) $deviceType = 'android';
    elseif (!empty($req['device_type'])) $deviceType = (string)$req['device_type'];

    $selectedAds = AdAuction::selectAds([
        'user_socialgem_id' => $socialGemId,
        'placement'         => 'feed_native',
        'limit'             => $maxAdsPerPage,
        'hidden_ad_ids'     => $mergedHiddenAdIds,
        'device_type'       => $deviceType,
        'lat'               => $userHomeLat ?? null,
        'lng'               => $userHomeLng ?? null,
        'context_mood'      => $finalOutput[0]['postFeeling'] ?? '',
        'context_note_id'   => $finalOutput[0]['id'] ?? 0,
    ]);

    if (!empty($selectedAds)) {
        $mergedFeed = [];
        $adCursor = 0;
        $storyCounter = 0;

        foreach ($finalOutput as $storyItem) {
            $mergedFeed[] = $storyItem;
            $storyCounter++;

            if ($storyCounter % $adInterval === 0 && isset($selectedAds[$adCursor])) {
                $adItem = $selectedAds[$adCursor++];
                // Unique per-page key so hide_ad works cleanly with feed.php's regex
                $adItem['ad_id'] = $adItem['ad_id'] . '_p' . (int)$page . '_s' . $storyCounter;
                $mergedFeed[] = $adItem;
            }
        }

        $finalOutput = $mergedFeed;
    }
}

/*
 * Client-side Tracking Calls (from FeedScreen.tsx or web feed):
 *
 * POST https://ads.socialgem.net/api/track.php
 * {
 *   "ad_id": item.ad_id,
 *   "creative_id": item.creative_id,
 *   "event_type": "impression" | "viewable" | "click" | "conversion" | "hide",
 *   "user_socialgem_id": authUserId,
 *   "placement": "feed_native",
 *   "device_type": Platform.OS,
 *   "match_score": item.match_score,
 *   "ecpm_score": item.ecpm_score
 * }
 */
