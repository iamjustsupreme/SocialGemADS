<?php
/**
 * SocialGem Ads Platform — Tidings Email Newsletter Ad Server & Open Pixel
 *
 * 1. Fetch email-safe HTML ad snippet (or JSON) when composing a Tidings newsletter:
 *    GET /api/email_ad.php?format=html&country=US&user_id=123&topic=technology
 *    GET /api/email_ad.php?format=json&country=NG
 *
 * 2. 1x1 Transparent GIF Open/Impression Pixel (embedded automatically in the HTML):
 *    GET /api/email_ad.php?mode=pixel&cid=12&ts=...&sig=...&uid=...
 */

require_once dirname(__DIR__) . '/includes/AdAuction.php';
require_once dirname(__DIR__) . '/includes/Security.php';
require_once dirname(__DIR__) . '/includes/GeoLocator.php';

$mode = strtolower(trim((string)($_GET['mode'] ?? 'serve')));

// -----------------------------------------------------------------------------
// MODE 1: 1x1 TRANSPARENT GIF OPEN / IMPRESSION PIXEL
// -----------------------------------------------------------------------------
if ($mode === 'pixel') {
    $cid = (int)($_GET['cid'] ?? 0);
    $ts  = (int)($_GET['ts'] ?? 0);
    $sig = trim((string)($_GET['sig'] ?? ''));
    $uid = trim((string)($_GET['uid'] ?? ''));
    $bid = isset($_GET['bid']) ? (float)$_GET['bid'] : null;

    if ($cid > 0 && SGSecurity::verifyAdToken($cid, 'tidings', 0, $ts, $sig)) {
        AdAuction::recordEvent([
            'creative_id'       => $cid,
            'event_type'        => 'impression',
            'user_socialgem_id' => $uid,
            'placement'         => 'tidings',
            'clearing_bid_usd'  => $bid,
            'country'           => GeoLocator::resolveCountry(),
            'device_type'       => FraudGuard::detectDevice((string)($_SERVER['HTTP_USER_AGENT'] ?? '')),
            'page_title'        => 'Tidings Email Newsletter',
        ]);
    }

    header('Content-Type: image/gif');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    // 1x1 transparent GIF
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit();
}

// -----------------------------------------------------------------------------
// MODE 2: SERVE EMAIL-SAFE STORY AD FOR TIDINGS NEWSLETTER
// -----------------------------------------------------------------------------
if (SGDB::setting('tidings_email_ads_enabled', '1') !== '1') {
    if (($_GET['format'] ?? 'html') === 'json') {
        SGDB::jsonResponse(['success' => true, 'ad' => null, 'html' => '']);
    }
    exit('');
}

$country = strtoupper(trim((string)($_GET['country'] ?? '')));
$userId  = trim((string)($_GET['user_id'] ?? ''));
$topic   = trim((string)($_GET['topic'] ?? ''));
$outFmt  = strtolower(trim((string)($_GET['format'] ?? 'html')));

$ads = AdAuction::selectAds([
    'user_socialgem_id' => $userId,
    'placement'         => 'tidings',
    'format'            => 'story_ad',
    'limit'             => 1,
    'country'           => $country,
    'page_title'        => $topic ?: 'Tidings Newsletter',
    'page_content'      => $topic,
]);

if (empty($ads)) {
    if ($outFmt === 'json') SGDB::jsonResponse(['success' => true, 'ad' => null, 'html' => '']);
    exit('');
}

$ad = $ads[0];
$cid = (int)$ad['creative_id'];
$ts  = time();
$sig = SGSecurity::signAdToken($cid, 'tidings', 0, $ts);

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'ads.socialgem.net';
$baseDir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
$baseUrl = "{$scheme}://{$host}{$baseDir}";

$bidQ = isset($ad['clearing_bid_usd']) ? '&bid=' . urlencode((string)$ad['clearing_bid_usd']) : '';
$uidQ = $userId !== '' ? '&uid=' . urlencode($userId) : '';

$pixelUrl = "{$baseUrl}/api/email_ad.php?mode=pixel&cid={$cid}&ts={$ts}&sig={$sig}{$bidQ}{$uidQ}";
$clickUrl = "{$baseUrl}/api/email_click.php?cid={$cid}&ts={$ts}&sig={$sig}{$bidQ}{$uidQ}&dest=" . urlencode($ad['cta_url']);

$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$accent = $e($ad['brand_color'] ?: '#007AFF');
$imgRow = !empty($ad['media_url'])
    ? '<tr><td style="padding:12px 0 4px 0;"><a href="' . $e($clickUrl) . '" target="_blank"><img src="' . $e($ad['media_url']) . '" alt="' . $e($ad['headline']) . '" width="540" style="display:block;width:100%;max-width:540px;height:auto;border-radius:14px;border:0;"></a></td></tr>'
    : '';

// 100% Email-Client Safe Table Layout (Gmail, Apple Mail, Outlook compatible)
$emailHtml = '
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:600px;margin:20px auto;background:#FFFFFF;border:1px solid #E4E4E7;border-radius:18px;font-family:-apple-system,BlinkMacSystemFont,Inter,Segoe UI,Arial,sans-serif;color:#141312;">
  <tr>
    <td style="padding:20px 24px;">
      <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
        <tr>
          <td style="padding-bottom:10px;border-bottom:1px solid #F0EFEA;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:' . $accent . ';">
            Sponsored &middot; ' . $e($ad['brand_name']) . '
          </td>
          <td align="right" style="padding-bottom:10px;border-bottom:1px solid #F0EFEA;font-size:10px;color:#A1A1AA;">
            Tidings Partner
          </td>
        </tr>
        <tr>
          <td colspan="2" style="padding-top:14px;">
            <a href="' . $e($clickUrl) . '" target="_blank" style="color:#141312;text-decoration:none;font-size:20px;font-weight:700;line-height:1.3;display:block;">
              ' . $e($ad['headline']) . '
            </a>
          </td>
        </tr>
        ' . $imgRow . '
        <tr>
          <td colspan="2" style="padding:10px 0 16px 0;font-size:14px;line-height:1.6;color:#52525B;">
            ' . $e($ad['body']) . '
          </td>
        </tr>
        <tr>
          <td style="font-size:11px;color:#A1A1AA;">' . $e($ad['display_url']) . '</td>
          <td align="right">
            <a href="' . $e($clickUrl) . '" target="_blank" style="display:inline-block;background:#141312;color:#FFFFFF;padding:10px 20px;border-radius:999px;font-size:12px;font-weight:700;text-decoration:none;text-transform:uppercase;letter-spacing:0.06em;">
              ' . $e($ad['cta_text'] ?: 'Learn More') . ' &rarr;
            </a>
          </td>
        </tr>
      </table>
      <img src="' . $e($pixelUrl) . '" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;opacity:0;">
    </td>
  </tr>
</table>';

if ($outFmt === 'json') {
    SGDB::jsonResponse([
        'success'   => true,
        'ad'        => $ad,
        'pixel_url' => $pixelUrl,
        'click_url' => $clickUrl,
        'html'      => $emailHtml,
    ]);
}

header('Content-Type: text/html; charset=utf-8');
echo $emailHtml;
