<?php
/**
 * SocialGem Ads Platform — Live Audience Estimator API
 * Public read-only mode works for homepage preview; full mode authenticated.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/AudienceEstimator.php';

$input = SGDB::readJsonInput();
$params = array_merge($_GET, $input);

if (isset($params['interest_ids']) && is_string($params['interest_ids'])) {
    $params['interest_ids'] = array_filter(array_map('intval', explode(',', $params['interest_ids'])));
}
foreach (['moods', 'watching', 'listening', 'traveling', 'playing', 'countries', 'placements'] as $k) {
    if (isset($params[$k]) && is_string($params[$k])) {
        $params[$k] = array_filter(array_map('trim', explode(',', $params[$k])));
    }
}

$result = AudienceEstimator::estimate($params);
SGDB::jsonResponse(['success' => true, 'estimate' => $result]);
