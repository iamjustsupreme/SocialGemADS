<?php
/**
 * SocialGem Ads Platform — Publisher Network API
 * Sites, Ad Units (Story Ad / Interstitial), Net-30 Earnings ($50 min payout),
 * and Comprehensive Publisher Analytics.
 */

require_once dirname(__DIR__) . '/includes/auth.php';

$account = SGAuth::requireAuthJson();
$conn = SGDB::conn();
$accountId = (int)$account['id'];
$settings = SGDB::settings();

$input = SGDB::readJsonInput();
$action = strtolower(trim((string)($_GET['action'] ?? ($input['action'] ?? 'overview'))));

function computeNet30Balances(mysqli $conn, int $accountId, int $netDays = 30): array
{
    $totalEarned = (float)($conn->query("SELECT COALESCE(SUM(earnings_usd),0) e FROM ad_publisher_daily_stats WHERE account_id = $accountId")->fetch_assoc()['e'] ?? 0);
    $matureCutoff = gmdate('Y-m-d', strtotime("-{$netDays} days"));
    $maturedEarned = (float)($conn->query("SELECT COALESCE(SUM(earnings_usd),0) e FROM ad_publisher_daily_stats WHERE account_id = $accountId AND stat_date <= '$matureCutoff'")->fetch_assoc()['e'] ?? 0);
    $pendingEarned = max(0.0, $totalEarned - $maturedEarned);

    $paidTotal = (float)($conn->query("SELECT COALESCE(SUM(amount_usd),0) p FROM ad_publisher_payouts WHERE account_id = $accountId AND status = 'paid'")->fetch_assoc()['p'] ?? 0);
    $reservedTotal = (float)($conn->query("SELECT COALESCE(SUM(amount_usd),0) p FROM ad_publisher_payouts WHERE account_id = $accountId AND status IN ('pending','approved')")->fetch_assoc()['p'] ?? 0);
    $available = max(0.0, $maturedEarned - $paidTotal - $reservedTotal);

    return [
        'total_earned_usd'   => round($totalEarned, 4),
        'pending_net30_usd'  => round($pendingEarned, 4),
        'matured_usd'        => round($maturedEarned, 4),
        'paid_out_usd'       => round($paidTotal, 2),
        'reserved_payout_usd'=> round($reservedTotal, 2),
        'available_usd'      => round($available, 4),
        'min_payout_usd'     => (float)SGDB::setting('publisher_min_payout_usd', 50.0),
        'net_days'           => $netDays,
        'rev_share_pct'      => (float)SGDB::setting('publisher_rev_share_pct', 65),
    ];
}

// Overview (Sites + Units + Payouts + Net-30 Balances)
if ($action === 'overview') {
    $netDays = max(1, (int)($settings['publisher_net_days'] ?? 30));
    $balances = computeNet30Balances($conn, $accountId, $netDays);
    $sites = $conn->query("SELECT * FROM ad_publisher_sites WHERE account_id = $accountId ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
    $units = $conn->query("SELECT u.*, s.domain, s.status AS site_status FROM ad_publisher_units u INNER JOIN ad_publisher_sites s ON s.id = u.site_id WHERE u.account_id = $accountId ORDER BY u.id DESC")->fetch_all(MYSQLI_ASSOC);
    $payouts = $conn->query("SELECT * FROM ad_publisher_payouts WHERE account_id = $accountId ORDER BY id DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);

    // Fetch creator's Open Journals from existing `folders` table + active follower counts
    $ownerUid = $conn->real_escape_string((string)$account['user_socialgem_id']);
    $minFollowers = max(1, (int)($settings['journal_min_followers'] ?? 50));
    $openJournals = [];
    $jRes = @$conn->query("
        SELECT f.id, f.name, f.username, f.color, f.cover_image, f.description,
               (SELECT COUNT(*) FROM folder_followers ff
                WHERE ff.folder_id = f.id AND ff.status = 'active'
                  AND (ff.expires_at IS NULL OR ff.expires_at > UTC_TIMESTAMP())) AS follower_count,
               (SELECT COUNT(*) FROM notes n
                WHERE n.folder_id = f.id AND n.is_open = 1 AND n.is_secret = 0) AS story_count,
               jm.id AS monetization_id, jm.status AS monetization_status,
               jm.is_enabled AS monetization_enabled, jm.category AS monetization_category,
               jm.total_paid_reads, jm.total_invalid_reads, jm.total_earnings_usd
        FROM folders f
        LEFT JOIN ad_journal_monetization jm ON jm.folder_id = f.id
        WHERE f.user_socialgem_id = '$ownerUid' AND f.is_open = 1
        ORDER BY follower_count DESC, f.id DESC
    ");
    if ($jRes) {
        while ($jr = $jRes->fetch_assoc()) {
            $jr['follower_count'] = (int)$jr['follower_count'];
            $jr['story_count'] = (int)$jr['story_count'];
            $jr['min_followers'] = $minFollowers;
            $jr['is_eligible'] = ($jr['follower_count'] >= $minFollowers);
            $openJournals[] = $jr;
        }
    }

    $kyc = SGDB::tableExists('ad_publisher_kyc')
        ? ($conn->query("SELECT * FROM ad_publisher_kyc WHERE account_id = $accountId LIMIT 1")->fetch_assoc() ?: null)
        : null;

    SGDB::jsonResponse([
        'success'       => true,
        'account_id'    => $accountId,
        'balances'      => $balances,
        'sites'         => $sites,
        'units'         => $units,
        'payouts'       => $payouts,
        'open_journals' => $openJournals,
        'kyc'           => $kyc,
        'journal_rules' => [
            'enabled'        => ($settings['journal_monetization_enabled'] ?? '1') === '1',
            'min_followers'  => $minFollowers,
            'base_rate_usd'  => (float)($settings['journal_base_rate_usd'] ?? 0.015),
        ],
    ]);
}

// Comprehensive Publisher Analytics
if ($action === 'analytics') {
    $days = max(7, min(90, (int)($_GET['days'] ?? 30)));
    $siteId = isset($_GET['site_id']) ? (int)$_GET['site_id'] : 0;
    $since = gmdate('Y-m-d', strtotime("-{$days} days"));
    $prevStart = gmdate('Y-m-d', strtotime("-" . ($days * 2) . " days"));

    $w = "account_id = $accountId" . ($siteId > 0 ? " AND site_id = $siteId" : "");
    $ew = "publisher_site_id IN (SELECT id FROM ad_publisher_sites WHERE account_id = $accountId" . ($siteId > 0 ? " AND id = $siteId" : "") . ")";

    // Totals (current vs previous period)
    $cur = $conn->query("SELECT COALESCE(SUM(impressions),0) imps, COALESCE(SUM(valid_clicks),0) clks, COALESCE(SUM(invalid_clicks),0) inv, COALESCE(SUM(earnings_usd),0) earn FROM ad_publisher_daily_stats WHERE $w AND stat_date >= '$since'")->fetch_assoc();
    $prv = $conn->query("SELECT COALESCE(SUM(impressions),0) imps, COALESCE(SUM(valid_clicks),0) clks, COALESCE(SUM(earnings_usd),0) earn FROM ad_publisher_daily_stats WHERE $w AND stat_date >= '$prevStart' AND stat_date < '$since'")->fetch_assoc();

    $imps = (int)$cur['imps'];
    $clks = (int)$cur['clks'];
    $inv  = (int)$cur['inv'];
    $earn = (float)$cur['earn'];
    $ctr  = $imps > 0 ? round(($clks / $imps) * 100, 2) : 0.0;
    $rpm  = $imps > 0 ? round(($earn / $imps) * 1000, 2) : 0.0;
    $cpc  = $clks > 0 ? round($earn / $clks, 3) : 0.0;
    $trafficQuality = ($clks + $inv) > 0 ? round(($clks / ($clks + $inv)) * 100, 1) : 100.0;

    // Daily series
    $seriesMap = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = gmdate('Y-m-d', strtotime("-{$i} days"));
        $seriesMap[$d] = ['date' => $d, 'impressions' => 0, 'valid_clicks' => 0, 'invalid_clicks' => 0, 'earnings' => 0.0];
    }
    $sRes = $conn->query("SELECT stat_date, SUM(impressions) imps, SUM(valid_clicks) clks, SUM(invalid_clicks) inv, SUM(earnings_usd) earn FROM ad_publisher_daily_stats WHERE $w AND stat_date >= '$since' GROUP BY stat_date ORDER BY stat_date ASC");
    if ($sRes) {
        while ($r = $sRes->fetch_assoc()) {
            if (isset($seriesMap[$r['stat_date']])) {
                $seriesMap[$r['stat_date']] = [
                    'date'           => $r['stat_date'],
                    'impressions'    => (int)$r['imps'],
                    'valid_clicks'   => (int)$r['clks'],
                    'invalid_clicks' => (int)$r['inv'],
                    'earnings'       => round((float)$r['earn'], 4),
                ];
            }
        }
    }

    // By Format (Story Ad vs Interstitial)
    $byFormat = $conn->query("SELECT ad_format, SUM(impressions) imps, SUM(valid_clicks) clks, SUM(invalid_clicks) inv, SUM(earnings_usd) earn FROM ad_publisher_daily_stats WHERE $w AND stat_date >= '$since' GROUP BY ad_format ORDER BY earn DESC")->fetch_all(MYSQLI_ASSOC);

    // By Site
    $bySite = $conn->query("SELECT s.id, s.domain, s.site_name, s.risk_score, SUM(d.impressions) imps, SUM(d.valid_clicks) clks, SUM(d.invalid_clicks) inv, SUM(d.earnings_usd) earn FROM ad_publisher_daily_stats d INNER JOIN ad_publisher_sites s ON s.id = d.site_id WHERE d.account_id = $accountId AND d.stat_date >= '$since' GROUP BY s.id ORDER BY earn DESC")->fetch_all(MYSQLI_ASSOC);

    // Top Page URLs
    $topUrls = $conn->query("SELECT page_url, COUNT(*) FILTERED_CNT, SUM(event_type='impression') imps, SUM(event_type='click') clks, SUM(publisher_earning_usd) earn FROM ad_events WHERE $ew AND page_url IS NOT NULL AND page_url <> '' AND created_at >= (NOW() - INTERVAL $days DAY) GROUP BY page_url ORDER BY earn DESC, imps DESC LIMIT 15");
    if (!$topUrls) {
        $topUrls = $conn->query("SELECT page_url, SUM(event_type='impression') imps, SUM(event_type='click') clks, SUM(publisher_earning_usd) earn FROM ad_events WHERE $ew AND page_url IS NOT NULL AND page_url <> '' AND created_at >= (NOW() - INTERVAL $days DAY) GROUP BY page_url ORDER BY earn DESC, imps DESC LIMIT 15");
    }
    $urlRows = $topUrls ? $topUrls->fetch_all(MYSQLI_ASSOC) : [];

    // By Country
    $byCountry = $conn->query("SELECT COALESCE(NULLIF(country,''),'Unknown') country, SUM(event_type='impression') imps, SUM(event_type='click') clks, SUM(publisher_earning_usd) earn FROM ad_events WHERE $ew AND created_at >= (NOW() - INTERVAL $days DAY) GROUP BY country ORDER BY earn DESC, imps DESC LIMIT 12")->fetch_all(MYSQLI_ASSOC);

    // By Device
    $byDevice = $conn->query("SELECT device_type, SUM(event_type='impression') imps, SUM(event_type='click') clks, SUM(publisher_earning_usd) earn FROM ad_events WHERE $ew AND created_at >= (NOW() - INTERVAL $days DAY) GROUP BY device_type ORDER BY imps DESC")->fetch_all(MYSQLI_ASSOC);

    // Publisher RPM & Ad-Density Advisor (recommends highest-RPM format & top earning pages)
    $advisor = [];
    if ($imps > 0) {
        $advisor[] = $rpm < 1.50
            ? 'Your current Page RPM is $' . number_format($rpm, 2) . '. Adding a post-load Interstitial unit alongside Story Ads typically lifts RPM by 35–60%.'
            : 'Strong Page RPM ($' . number_format($rpm, 2) . '). Keep 1 Story Ad per 600 words for optimal viewability without hurting reader retention.';
    }
    if ($trafficQuality < 90) {
        $advisor[] = 'Traffic quality is ' . $trafficQuality . '%. Review referral sources to prevent automated Fraud Shield restrictions.';
    }

    SGDB::jsonResponse([
        'success'    => true,
        'days'       => $days,
        'totals'     => [
            'impressions'     => $imps,
            'valid_clicks'    => $clks,
            'invalid_clicks'  => $inv,
            'earnings_usd'    => round($earn, 4),
            'ctr_pct'         => $ctr,
            'rpm_usd'         => $rpm,
            'avg_cpc_usd'     => $cpc,
            'traffic_quality' => $trafficQuality,
            'prev_earnings'   => round((float)$prv['earn'], 4),
            'prev_clicks'     => (int)$prv['clks'],
        ],
        'advisor'    => $advisor,
        'series'     => array_values($seriesMap),
        'by_format'  => $byFormat,
        'by_site'    => $bySite,
        'top_urls'   => $urlRows,
        'by_country' => $byCountry,
        'by_device'  => $byDevice,
    ]);
}

// Mutations require CSRF
SGAuth::requireCsrfJson();

// Add Publisher Website
if ($action === 'add_site' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawDomain = strtolower(trim((string)($input['domain'] ?? '')));
    $rawDomain = preg_replace('#^https?://#', '', $rawDomain);
    $rawDomain = preg_replace('#^www\.#', '', $rawDomain);
    $domain = explode('/', $rawDomain)[0];
    $domain = explode(':', $domain)[0];

    $siteName = trim((string)($input['site_name'] ?? $domain));
    $category = trim((string)($input['category'] ?? 'General'));
    $desc     = trim((string)($input['description'] ?? ''));
    $pageviews = trim((string)($input['monthly_pageviews_est'] ?? '10k-50k'));

    if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Enter a valid domain name (e.g., myblog.com).'], 422);
    }

    $verifyToken = 'sg-verify-' . bin2hex(random_bytes(12));
    $autoApprove = ($settings['publisher_auto_approve'] ?? '0') === '1';
    $status = $autoApprove ? 'approved' : 'pending';

    $stmt = $conn->prepare("
        INSERT INTO ad_publisher_sites (account_id, domain, site_name, category, description, monthly_pageviews_est, verify_token, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param('isssssss', $accountId, $domain, $siteName, $category, $desc, $pageviews, $verifyToken, $status);
    if (!$stmt->execute()) {
        SGDB::jsonResponse(['success' => false, 'error' => 'This domain is already registered on SocialGem Ads.'], 409);
    }
    $siteId = (int)$stmt->insert_id;
    $stmt->close();

    // Auto-create one Story Ad unit & one Interstitial unit so publishers can test immediately after approval
    $uStmt = $conn->prepare("INSERT INTO ad_publisher_units (site_id, account_id, unit_key, name, format) VALUES (?, ?, ?, ?, ?)");
    foreach ([['story_ad', 'Story Ad — Main Feed'], ['interstitial', 'Interstitial — After Page Load']] as $pair) {
        $ukey = 'sg_' . substr(bin2hex(random_bytes(6)), 0, 10);
        $uStmt->bind_param('iisss', $siteId, $accountId, $ukey, $pair[1], $pair[0]);
        $uStmt->execute();
    }
    $uStmt->close();

    SGDB::jsonResponse([
        'success'      => true,
        'site_id'      => $siteId,
        'status'       => $status,
        'verify_token' => $verifyToken,
        'message'      => $autoApprove ? 'Site approved and ready!' : 'Site submitted for review. Most sites are reviewed within 24–48 hours.',
    ], 201);
}

// Create Ad Unit (Story Ad or Interstitial ONLY)
if ($action === 'create_unit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $siteId = (int)($input['site_id'] ?? 0);
    $name = trim((string)($input['name'] ?? 'Ad Unit'));
    $format = ($input['format'] ?? 'story_ad') === 'interstitial' ? 'interstitial' : 'story_ad';
    $theme = in_array($input['theme'] ?? 'auto', ['light','dark','auto'], true) ? $input['theme'] : 'auto';

    $chk = $conn->query("SELECT id FROM ad_publisher_sites WHERE id = $siteId AND account_id = $accountId LIMIT 1");
    if (!$chk || !$chk->num_rows) SGDB::jsonResponse(['success' => false, 'error' => 'Site not found.'], 404);

    $unitKey = 'sg_' . substr(bin2hex(random_bytes(6)), 0, 10);
    $stmt = $conn->prepare("INSERT INTO ad_publisher_units (site_id, account_id, unit_key, name, format, theme) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('iissss', $siteId, $accountId, $unitKey, $name, $format, $theme);
    $stmt->execute();
    $uid = (int)$stmt->insert_id;
    $stmt->close();

    SGDB::jsonResponse(['success' => true, 'unit_id' => $uid, 'unit_key' => $unitKey], 201);
}

// Enroll an Open Journal for Read-Based Monetization (Requires 50+ active followers)
if ($action === 'enroll_journal' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($settings['journal_monetization_enabled'] ?? '1') !== '1') {
        SGDB::jsonResponse(['success' => false, 'error' => 'Open Journal monetization is currently paused by admin.'], 400);
    }
    $folderId = (int)($input['folder_id'] ?? 0);
    $category = trim((string)($input['category'] ?? 'General'));
    $ownerUid = (string)$account['user_socialgem_id'];
    $minFollowers = max(1, (int)($settings['journal_min_followers'] ?? 50));

    $fStmt = $conn->prepare("
        SELECT f.id, f.name,
               (SELECT COUNT(*) FROM folder_followers ff
                WHERE ff.folder_id = f.id AND ff.status = 'active'
                  AND (ff.expires_at IS NULL OR ff.expires_at > UTC_TIMESTAMP())) AS follower_count
        FROM folders f
        WHERE f.id = ? AND f.user_socialgem_id = ? AND f.is_open = 1 LIMIT 1
    ");
    $fStmt->bind_param('is', $folderId, $ownerUid);
    $fStmt->execute();
    $folder = $fStmt->get_result()->fetch_assoc();
    $fStmt->close();

    if (!$folder) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Open journal not found on your account.'], 404);
    }
    $followers = (int)$folder['follower_count'];
    if ($followers < $minFollowers) {
        SGDB::jsonResponse([
            'success' => false,
            'error'   => "This journal has {$followers} active followers. You need at least {$minFollowers} to enable monetization.",
        ], 400);
    }

    $name = (string)$folder['name'];
    $stmt = $conn->prepare("
        INSERT INTO ad_journal_monetization (account_id, folder_id, folder_name, category, status, is_enabled, followers_at_enrollment)
        VALUES (?, ?, ?, ?, 'approved', 1, ?)
        ON DUPLICATE KEY UPDATE category = VALUES(category), is_enabled = 1
    ");
    $stmt->bind_param('iissi', $accountId, $folderId, $name, $category, $followers);
    $stmt->execute();
    $stmt->close();

    SGDB::jsonResponse(['success' => true, 'message' => "“{$name}” is now monetized! You earn per completed story read based on category value and reader location."]);
}

// Toggle Open Journal Monetization ON/OFF
if ($action === 'toggle_journal' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $folderId = (int)($input['folder_id'] ?? 0);
    $enabled = !empty($input['enabled']) ? 1 : 0;
    $stmt = $conn->prepare("UPDATE ad_journal_monetization SET is_enabled = ? WHERE folder_id = ? AND account_id = ?");
    $stmt->bind_param('iii', $enabled, $folderId, $accountId);
    $stmt->execute();
    $stmt->close();
    SGDB::jsonResponse(['success' => true, 'is_enabled' => (bool)$enabled]);
}

// Automated Domain Ownership (<meta>) & ads.txt Verification
if ($action === 'verify_site' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $siteId = (int)($input['site_id'] ?? 0);
    $site = $conn->query("SELECT * FROM ad_publisher_sites WHERE id = $siteId AND account_id = $accountId LIMIT 1")->fetch_assoc();
    if (!$site) SGDB::jsonResponse(['success' => false, 'error' => 'Site not found.'], 404);

    $domain = (string)$site['domain'];
    $token = (string)$site['verify_token'];
    $expectedAdsTxt = "socialgem.net, pub-{$accountId}, DIRECT";

    $fetch = function (string $url): string {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'SocialGemAdsVerifier/1.0',
        ]);
        $out = (string)curl_exec($ch);
        curl_close($ch);
        return $out;
    };

    $homeHtml = $fetch("https://{$domain}/") ?: $fetch("http://{$domain}/");
    $adsTxt   = $fetch("https://{$domain}/ads.txt") ?: $fetch("http://{$domain}/ads.txt");

    $metaOk = ($homeHtml !== '' && stripos($homeHtml, $token) !== false);
    $adsOk  = ($adsTxt !== '' && stripos($adsTxt, "pub-{$accountId}") !== false && stripos($adsTxt, 'socialgem.net') !== false);

    if ($metaOk || $adsOk) {
        $isV = $metaOk ? 1 : (int)$site['is_verified'];
        $aV  = $adsOk ? 1 : (int)($site['ads_txt_verified'] ?? 0);
        if ($adsOk) $isV = 1;
        $conn->query("UPDATE ad_publisher_sites SET is_verified = $isV, ads_txt_verified = $aV, verified_at = NOW() WHERE id = $siteId");
        SGDB::jsonResponse([
            'success'          => true,
            'meta_verified'    => $metaOk,
            'ads_txt_verified' => $adsOk,
            'message'          => ($metaOk && $adsOk) ? 'Domain & ads.txt verified!' : ($metaOk ? 'Domain meta tag verified!' : 'ads.txt verified!'),
        ]);
    }

    SGDB::jsonResponse([
        'success' => false,
        'error'   => "Could not find your meta tag ({$token}) or ads.txt line ({$expectedAdsTxt}) on {$domain}. Please publish it and try again.",
    ], 422);
}

// Submit or Update Publisher KYC & Tax Profile
if ($action === 'save_kyc' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $entityType = ($input['entity_type'] ?? 'individual') === 'business' ? 'business' : 'individual';
    $legalName  = trim((string)($input['legal_name'] ?? ''));
    $bizName    = trim((string)($input['business_name'] ?? ''));
    $country    = strtoupper(substr(trim((string)($input['country'] ?? 'US')), 0, 2));
    $address    = trim((string)($input['address'] ?? ''));
    $taxId      = trim((string)($input['tax_id'] ?? ''));
    $idType     = in_array($input['id_type'] ?? '', ['national_id','passport','drivers_license','business_reg'], true) ? $input['id_type'] : 'national_id';
    $idLast4    = substr(preg_replace('/[^a-zA-Z0-9]/', '', (string)($input['id_number_last4'] ?? '')), -6);
    $pMethod    = in_array($input['payout_method'] ?? '', ['bank_transfer','payoneer','wise','paypal'], true) ? $input['payout_method'] : 'bank_transfer';
    $pDetails   = trim((string)($input['payout_details'] ?? ''));

    if ($legalName === '' || $address === '' || $pDetails === '') {
        SGDB::jsonResponse(['success' => false, 'error' => 'Legal name, address, and payout details are required.'], 422);
    }

    $stmt = $conn->prepare("
        INSERT INTO ad_publisher_kyc (account_id, entity_type, legal_name, business_name, country, address, tax_id, id_type, id_number_last4, payout_method, payout_details, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ON DUPLICATE KEY UPDATE
            entity_type=VALUES(entity_type), legal_name=VALUES(legal_name), business_name=VALUES(business_name),
            country=VALUES(country), address=VALUES(address), tax_id=VALUES(tax_id), id_type=VALUES(id_type),
            id_number_last4=VALUES(id_number_last4), payout_method=VALUES(payout_method), payout_details=VALUES(payout_details),
            status='pending'
    ");
    $stmt->bind_param('issssssssss', $accountId, $entityType, $legalName, $bizName, $country, $address, $taxId, $idType, $idLast4, $pMethod, $pDetails);
    $stmt->execute();
    $stmt->close();

    SGDB::jsonResponse(['success' => true, 'message' => 'KYC & payout verification submitted for admin review.']);
}

// Request Net-30 Payout ($50 min threshold)
if ($action === 'request_payout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $netDays = max(1, (int)($settings['publisher_net_days'] ?? 30));
    $balances = computeNet30Balances($conn, $accountId, $netDays);
    $minPayout = $balances['min_payout_usd'];
    $available = $balances['available_usd'];

    $amount = round((float)($input['amount_usd'] ?? $available), 2);
    $method = in_array($input['payout_method'] ?? '', ['bank_transfer','payoneer','wise','paypal'], true) ? $input['payout_method'] : 'bank_transfer';
    $dest = trim((string)($input['payout_destination'] ?? ''));

    if (SGDB::setting('require_kyc_for_payout', '0') === '1' && SGDB::tableExists('ad_publisher_kyc')) {
        $k = $conn->query("SELECT status FROM ad_publisher_kyc WHERE account_id = $accountId LIMIT 1")->fetch_assoc();
        if (!$k || $k['status'] !== 'verified') {
            SGDB::jsonResponse(['success' => false, 'error' => 'Please complete and verify your Publisher KYC profile before requesting a payout.'], 403);
        }
    }

    if ($dest === '') {
        SGDB::jsonResponse(['success' => false, 'error' => 'Enter your payout account email or bank details.'], 422);
    }
    if ($available < $minPayout) {
        SGDB::jsonResponse(['success' => false, 'error' => "Minimum Net-30 payout threshold is $" . number_format($minPayout, 2) . ". Your available matured balance is $" . number_format($available, 2) . "."], 400);
    }
    if ($amount < $minPayout || $amount > $available) {
        SGDB::jsonResponse(['success' => false, 'error' => "Amount must be between $" . number_format($minPayout, 2) . " and $" . number_format($available, 2) . "."], 422);
    }

    $curr = $account['billing_currency'] ?: 'USD';
    $ref = 'PO-' . strtoupper(bin2hex(random_bytes(4)));
    $stmt = $conn->prepare("INSERT INTO ad_publisher_payouts (account_id, amount_usd, currency, payout_method, payout_destination, status, reference_code) VALUES (?, ?, ?, ?, ?, 'pending', ?)");
    $stmt->bind_param('idssss', $accountId, $amount, $curr, $method, $dest, $ref);
    $stmt->execute();
    $stmt->close();

    require_once dirname(__DIR__) . '/includes/FraudGuard.php';
    FraudGuard::checkMultiAccountRing($conn, $accountId, $dest);

    SGDB::jsonResponse(['success' => true, 'reference_code' => $ref, 'message' => 'Payout request submitted! Payments are processed on Net-30 terms.'], 201);
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported publisher action.'], 400);
