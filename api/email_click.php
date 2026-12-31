<?php
/**
 * SocialGem Ads Platform — Tidings Email Newsletter Signed Click Redirector
 * Verifies HMAC token, logs valid CPC click under 'tidings' placement, and 302-redirects.
 */

require_once dirname(__DIR__) . '/includes/AdAuction.php';
require_once dirname(__DIR__) . '/includes/Security.php';
require_once dirname(__DIR__) . '/includes/GeoLocator.php';

SGSecurity::enforceRateLimit('email_click', 60, 60);

$cid  = (int)($_GET['cid'] ?? 0);
$ts   = (int)($_GET['ts'] ?? 0);
$sig  = trim((string)($_GET['sig'] ?? ''));
$uid  = trim((string)($_GET['uid'] ?? ''));
$bid  = isset($_GET['bid']) ? (float)$_GET['bid'] : null;
$dest = trim((string)($_GET['dest'] ?? 'https://socialgem.net'));

if (!filter_var($dest, FILTER_VALIDATE_URL)) {
    $dest = 'https://socialgem.net';
}

// Email newsletters can be opened days after sending — allow 14-day signature window for email clicks
$expected = SGSecurity::signAdToken($cid, 'tidings', 0, $ts);
$validSig = ($cid > 0 && $ts > 0 && abs(time() - $ts) <= (14 * 86400) && hash_equals($expected, $sig));

if ($validSig) {
    AdAuction::recordEvent([
        'creative_id'       => $cid,
        'event_type'        => 'click',
        'user_socialgem_id' => $uid,
        'placement'         => 'tidings',
        'clearing_bid_usd'  => $bid,
        'country'           => GeoLocator::resolveCountry(),
        'device_type'       => FraudGuard::detectDevice((string)($_SERVER['HTTP_USER_AGENT'] ?? '')),
        'page_title'        => 'Tidings Email Newsletter',
    ]);
}

header('Location: ' . $dest, true, 302);
exit();
