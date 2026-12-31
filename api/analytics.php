<?php
/**
 * SocialGem Ads Platform — Comprehensive Advertiser Analytics API
 * Period comparison deltas, viewability, fraud savings, breakdowns by
 * Placement, Format, Campaign, Country, Device, Hour of Day, Day of Week, Mood & CSV Export.
 */

require_once dirname(__DIR__) . '/includes/auth.php';

$account = SGAuth::requireAuthJson();
$conn = SGDB::conn();
$accountId = (int)$account['id'];
$isAdmin = SGAuth::isAdmin($account);

$days = max(7, min(90, (int)($_GET['days'] ?? 30)));
$campaignId = isset($_GET['campaign_id']) ? (int)$_GET['campaign_id'] : 0;
$scopeAll = ($isAdmin && isset($_GET['scope']) && $_GET['scope'] === 'all');

$where = $scopeAll ? "1=1" : "account_id = $accountId";
if ($campaignId > 0) $where .= " AND campaign_id = $campaignId";

$since = gmdate('Y-m-d', strtotime("-{$days} days"));
$prevStart = gmdate('Y-m-d', strtotime("-" . ($days * 2) . " days"));

// CSV Export (Full Granular Report)
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="socialgem-ads-full-report-' . $days . 'd.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Placement', 'Format', 'Impressions', 'Viewable', 'Clicks', 'Invalid Clicks Blocked', 'CTR %', 'Avg CPC USD', 'Spend USD']);
    $res = $conn->query("
        SELECT stat_date, placement, ad_format, SUM(impressions) AS imps, SUM(viewable_impressions) AS views,
               SUM(clicks) AS clks, SUM(invalid_clicks) AS inv, SUM(spend_usd) AS spend
        FROM ad_daily_stats
        WHERE $where AND stat_date >= '$since'
        GROUP BY stat_date, placement, ad_format
        ORDER BY stat_date ASC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $ctr = $r['imps'] > 0 ? round(($r['clks'] / $r['imps']) * 100, 2) : 0;
            $cpc = $r['clks'] > 0 ? round($r['spend'] / $r['clks'], 3) : 0;
            fputcsv($out, [$r['stat_date'], $r['placement'], $r['ad_format'], $r['imps'], $r['views'], $r['clks'], $r['inv'], $ctr, $cpc, number_format((float)$r['spend'], 4, '.', '')]);
        }
    }
    fclose($out);
    exit();
}

// Current & Previous Period Totals (for % deltas)
$cur = $conn->query("
    SELECT COALESCE(SUM(impressions),0) AS imps,
           COALESCE(SUM(viewable_impressions),0) AS views,
           COALESCE(SUM(clicks),0) AS clks,
           COALESCE(SUM(invalid_clicks),0) AS inv,
           COALESCE(SUM(hides),0) AS hides,
           COALESCE(SUM(spend_usd),0) AS spend
    FROM ad_daily_stats WHERE $where AND stat_date >= '$since'
")->fetch_assoc();

$prv = $conn->query("
    SELECT COALESCE(SUM(impressions),0) AS imps,
           COALESCE(SUM(clicks),0) AS clks,
           COALESCE(SUM(spend_usd),0) AS spend
    FROM ad_daily_stats WHERE $where AND stat_date >= '$prevStart' AND stat_date < '$since'
")->fetch_assoc();

$imps = (int)$cur['imps'];
$views = (int)$cur['views'];
$clks = (int)$cur['clks'];
$inv = (int)$cur['inv'];
$spend = (float)$cur['spend'];
$ctr = $imps > 0 ? round(($clks / $imps) * 100, 2) : 0.0;
$cpc = $clks > 0 ? round($spend / $clks, 3) : 0.0;
$cpm = $imps > 0 ? round(($spend / $imps) * 1000, 2) : 0.0;
$viewability = $imps > 0 ? round(($views / $imps) * 100, 1) : 0.0;
$estFraudSavings = round($inv * max(0.15, $cpc), 2);

// Avg dwell & unique readers from ad_events
$evRow = $conn->query("
    SELECT COUNT(DISTINCT NULLIF(CONCAT(ip_hash, COALESCE(user_socialgem_id,'')), '')) AS uniq_readers,
           COALESCE(AVG(NULLIF(dwell_seconds, 0)), 0) AS avg_dwell
    FROM ad_events
    WHERE $where AND event_type = 'impression' AND created_at >= (NOW() - INTERVAL $days DAY)
")->fetch_assoc();

$pctDelta = fn($now, $prev) => $prev > 0 ? round((($now - $prev) / $prev) * 100, 1) : ($now > 0 ? 100.0 : 0.0);

// Daily Series
$seriesMap = [];
for ($i = $days - 1; $i >= 0; $i--) {
    $d = gmdate('Y-m-d', strtotime("-{$i} days"));
    $seriesMap[$d] = ['date' => $d, 'impressions' => 0, 'viewable' => 0, 'clicks' => 0, 'invalid_clicks' => 0, 'spend' => 0.0, 'ctr' => 0.0];
}
$sRes = $conn->query("
    SELECT stat_date, SUM(impressions) AS imps, SUM(viewable_impressions) AS views,
           SUM(clicks) AS clks, SUM(invalid_clicks) AS inv, SUM(spend_usd) AS spend
    FROM ad_daily_stats WHERE $where AND stat_date >= '$since'
    GROUP BY stat_date ORDER BY stat_date ASC
");
if ($sRes) {
    while ($r = $sRes->fetch_assoc()) {
        $d = $r['stat_date'];
        if (isset($seriesMap[$d])) {
            $ri = (int)$r['imps'];
            $rc = (int)$r['clks'];
            $seriesMap[$d] = [
                'date'           => $d,
                'impressions'    => $ri,
                'viewable'       => (int)$r['views'],
                'clicks'         => $rc,
                'invalid_clicks' => (int)$r['inv'],
                'spend'          => round((float)$r['spend'], 4),
                'ctr'            => $ri > 0 ? round(($rc / $ri) * 100, 2) : 0.0,
            ];
        }
    }
}

// Breakdown: Placement
$placements = $conn->query("
    SELECT placement, SUM(impressions) AS imps, SUM(viewable_impressions) AS views,
           SUM(clicks) AS clks, SUM(invalid_clicks) AS inv, SUM(spend_usd) AS spend
    FROM ad_daily_stats WHERE $where AND stat_date >= '$since'
    GROUP BY placement ORDER BY spend DESC, imps DESC
")->fetch_all(MYSQLI_ASSOC);

// Breakdown: Format (Story Ad vs Interstitial)
$formats = $conn->query("
    SELECT ad_format, SUM(impressions) AS imps, SUM(viewable_impressions) AS views,
           SUM(clicks) AS clks, SUM(invalid_clicks) AS inv, SUM(spend_usd) AS spend
    FROM ad_daily_stats WHERE $where AND stat_date >= '$since'
    GROUP BY ad_format ORDER BY imps DESC
")->fetch_all(MYSQLI_ASSOC);

// Breakdown: Campaigns
$cWhere = $scopeAll ? "1=1" : "c.account_id = $accountId";
$campaigns = $conn->query("
    SELECT c.id, c.name, c.status, c.total_impressions AS imps, c.total_clicks AS clks, c.spent_usd AS spend,
           COALESCE((SELECT SUM(invalid_clicks) FROM ad_creatives WHERE campaign_id = c.id), 0) AS inv,
           (SELECT format FROM ad_creatives WHERE campaign_id = c.id ORDER BY id DESC LIMIT 1) AS format
    FROM ad_campaigns c WHERE $cWhere ORDER BY c.spent_usd DESC, c.total_impressions DESC LIMIT 20
")->fetch_all(MYSQLI_ASSOC);

// Breakdown: Countries
$countries = $conn->query("
    SELECT COALESCE(NULLIF(country,''), 'Unknown') AS country,
           SUM(event_type='impression') AS imps,
           SUM(event_type='click') AS clks,
           SUM(event_type='invalid_click') AS inv,
           SUM(charged_usd) AS spend
    FROM ad_events WHERE $where AND created_at >= (NOW() - INTERVAL $days DAY)
    GROUP BY country ORDER BY imps DESC LIMIT 15
")->fetch_all(MYSQLI_ASSOC);

// Breakdown: Devices
$devices = $conn->query("
    SELECT device_type,
           SUM(event_type='impression') AS imps,
           SUM(event_type='click') AS clks,
           SUM(charged_usd) AS spend
    FROM ad_events WHERE $where AND created_at >= (NOW() - INTERVAL $days DAY)
    GROUP BY device_type ORDER BY imps DESC
")->fetch_all(MYSQLI_ASSOC);

// Breakdown: Hour of Day (0..23 UTC)
$hours = array_fill(0, 24, ['hour' => 0, 'imps' => 0, 'clks' => 0]);
for ($h = 0; $h < 24; $h++) $hours[$h]['hour'] = $h;
$hRes = $conn->query("
    SELECT HOUR(created_at) AS hr, SUM(event_type='impression') AS imps, SUM(event_type='click') AS clks
    FROM ad_events WHERE $where AND created_at >= (NOW() - INTERVAL $days DAY)
    GROUP BY hr
");
if ($hRes) {
    while ($r = $hRes->fetch_assoc()) {
        $hr = (int)$r['hr'];
        $hours[$hr] = ['hour' => $hr, 'imps' => (int)$r['imps'], 'clks' => (int)$r['clks']];
    }
}

// Breakdown: Day of Week
$dowLabels = [1 => 'Sun', 2 => 'Mon', 3 => 'Tue', 4 => 'Wed', 5 => 'Thu', 6 => 'Fri', 7 => 'Sat'];
$dow = [];
foreach ($dowLabels as $k => $lbl) $dow[$k] = ['day' => $lbl, 'imps' => 0, 'clks' => 0];
$dRes = $conn->query("
    SELECT DAYOFWEEK(created_at) AS dw, SUM(event_type='impression') AS imps, SUM(event_type='click') AS clks
    FROM ad_events WHERE $where AND created_at >= (NOW() - INTERVAL $days DAY)
    GROUP BY dw
");
if ($dRes) {
    while ($r = $dRes->fetch_assoc()) {
        $dw = (int)$r['dw'];
        if (isset($dow[$dw])) {
            $dow[$dw]['imps'] = (int)$r['imps'];
            $dow[$dw]['clks'] = (int)$r['clks'];
        }
    }
}

// Breakdown: Contextual Moods
$moods = $conn->query("
    SELECT context_mood AS mood, SUM(event_type='impression') AS imps, SUM(event_type='click') AS clks, SUM(charged_usd) AS spend
    FROM ad_events
    WHERE $where AND context_mood IS NOT NULL AND context_mood <> '' AND created_at >= (NOW() - INTERVAL $days DAY)
    GROUP BY context_mood ORDER BY clks DESC, imps DESC LIMIT 10
")->fetch_all(MYSQLI_ASSOC);

// Fraud block reasons
$fraudReasons = $conn->query("
    SELECT COALESCE(NULLIF(fraud_reason,''), 'duplicate_or_bot') AS reason, COUNT(*) AS cnt
    FROM ad_events
    WHERE $where AND event_type = 'invalid_click' AND created_at >= (NOW() - INTERVAL $days DAY)
    GROUP BY reason ORDER BY cnt DESC LIMIT 8
")->fetch_all(MYSQLI_ASSOC);

// Multi-Touch Attribution & Video Quartiles
$attribution = ['click_through' => 0, 'view_through' => 0, 'total_value_usd' => 0.0];
if (SGDB::tableExists('ad_conversions')) {
    $atRes = @$conn->query("SELECT attribution_type, COUNT(*) cnt, COALESCE(SUM(value_usd),0) val FROM ad_conversions WHERE $where AND created_at >= (NOW() - INTERVAL $days DAY) GROUP BY attribution_type");
    if ($atRes) {
        while ($ar = $atRes->fetch_assoc()) {
            $attribution[$ar['attribution_type']] = (int)$ar['cnt'];
            $attribution['total_value_usd'] += (float)$ar['val'];
        }
    }
}
$vq = @$conn->query("SELECT COALESCE(SUM(video_q25),0) q25, COALESCE(SUM(video_q50),0) q50, COALESCE(SUM(video_q75),0) q75, COALESCE(SUM(video_q100),0) q100 FROM ad_creatives WHERE $where")->fetch_assoc() ?: ['q25'=>0,'q50'=>0,'q75'=>0,'q100'=>0];

// Open Journal Follower Retention Cohort (30d+ active followers)
$ownerUid = $conn->real_escape_string((string)$account['user_socialgem_id']);
$cohort = @$conn->query("
    SELECT COUNT(*) AS total_followers,
           SUM(ff.created_at <= NOW() - INTERVAL 30 DAY AND ff.status='active') AS retained_30d,
           SUM(ff.created_at <= NOW() - INTERVAL 60 DAY AND ff.status='active') AS retained_60d
    FROM folder_followers ff
    INNER JOIN folders f ON f.id = ff.folder_id
    WHERE f.user_socialgem_id = '$ownerUid' AND f.is_open = 1
")->fetch_assoc() ?: ['total_followers'=>0,'retained_30d'=>0,'retained_60d'=>0];

SGDB::jsonResponse([
    'success' => true,
    'days'    => $days,
    'totals'  => [
        'impressions'       => $imps,
        'viewable'          => $views,
        'viewability_pct'   => $viewability,
        'clicks'            => $clks,
        'invalid_clicks'    => $inv,
        'hides'             => (int)$cur['hides'],
        'fraud_savings_usd' => $estFraudSavings,
        'spend_usd'         => round($spend, 2),
        'ctr_pct'           => $ctr,
        'avg_cpc_usd'       => $cpc,
        'avg_cpm_usd'       => $cpm,
        'unique_readers'    => (int)($evRow['uniq_readers'] ?? 0),
        'avg_dwell_sec'     => round((float)($evRow['avg_dwell'] ?? 0), 1),
        'deltas' => [
            'impressions' => $pctDelta($imps, (int)$prv['imps']),
            'clicks'      => $pctDelta($clks, (int)$prv['clks']),
            'spend'       => $pctDelta($spend, (float)$prv['spend']),
        ],
    ],
    'attribution'    => $attribution,
    'video_quartiles'=> $vq,
    'journal_cohort' => $cohort,
    'series'        => array_values($seriesMap),
    'placements'    => $placements,
    'formats'       => $formats,
    'campaigns'     => $campaigns,
    'countries'     => $countries,
    'devices'       => $devices,
    'hours'         => array_values($hours),
    'weekdays'      => array_values($dow),
    'moods'         => $moods,
    'fraud_reasons' => $fraudReasons,
]);
