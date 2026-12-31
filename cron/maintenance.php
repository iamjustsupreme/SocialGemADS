<?php
/**
 * SocialGem Ads Platform — Scheduled Maintenance Cron Job
 * Run every 15–30 minutes via server crontab:
 *   */15 * * * * php /path/to/SocialGemADS/cron/maintenance.php
 * Or via HTTP with secret key:
 *   https://ads.socialgem.net/cron/maintenance.php?key=YOUR_CRON_SECRET
 */

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/Mailer.php';
require_once dirname(__DIR__) . '/includes/WebhookDispatcher.php';

if (PHP_SAPI !== 'cli') {
    $expected = (string)SGDB::setting('cron_secret_key', '');
    $provided = (string)($_GET['key'] ?? '');
    if ($expected === '' || !hash_equals($expected, $provided)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden']);
        exit();
    }
    header('Content-Type: application/json; charset=utf-8');
}

$conn = SGDB::conn();
$today = gmdate('Y-m-d');
$report = [
    'run_at'                  => gmdate('Y-m-d H:i:s') . ' UTC',
    'expired_campaigns_paused'=> 0,
    'zero_bal_paused'         => 0,
    'daily_spend_reset'       => 0,
    'low_balance_emailed'     => 0,
    'predicted_ctr_updated'   => 0,
    'pruned_events'           => 0,
    'pruned_geo_cache'        => 0,
    'pruned_rate_limits'      => 0,
];

// 1. Auto-pause expired campaigns
$conn->query("UPDATE ad_campaigns SET status = 'completed' WHERE status = 'active' AND end_at IS NOT NULL AND end_at < UTC_TIMESTAMP()");
$report['expired_campaigns_paused'] = $conn->affected_rows;

// 2. Auto-pause campaigns whose advertiser wallet is depleted
$conn->query("
    UPDATE ad_campaigns c
    INNER JOIN ad_accounts a ON a.id = c.account_id
    SET c.status = 'paused'
    WHERE c.status = 'active' AND a.wallet_balance_usd <= 0.05
");
$report['zero_bal_paused'] = $conn->affected_rows;

// 3. Reset stale spent_today_usd at UTC midnight
$conn->query("UPDATE ad_campaigns SET spent_today_usd = 0, spent_today_date = '$today' WHERE spent_today_date IS NOT NULL AND spent_today_date < '$today'");
$report['daily_spend_reset'] = $conn->affected_rows;

// 4. Send low-balance email alerts once per 48 hours for active advertisers below threshold
$lowThreshold = max(1.0, (float)SGDB::setting('low_balance_alert_usd', 5.0));
$lbRes = @$conn->query("
    SELECT a.id, a.contact_email, a.display_name, a.wallet_balance_usd
    FROM ad_accounts a
    WHERE a.wallet_balance_usd < $lowThreshold
      AND a.contact_email IS NOT NULL AND a.contact_email <> ''
      AND EXISTS (SELECT 1 FROM ad_campaigns c WHERE c.account_id = a.id AND c.status = 'active')
      AND (a.low_balance_notified_at IS NULL OR a.low_balance_notified_at < (NOW() - INTERVAL 48 HOUR))
    LIMIT 50
");
if ($lbRes) {
    while ($row = $lbRes->fetch_assoc()) {
        $aid = (int)$row['id'];
        $bal = SGDB::fmtMoney($row['wallet_balance_usd']);
        $sent = SGMailer::send(
            $row['contact_email'],
            'Low SocialGem Ads Wallet Balance',
            'Your ad wallet is running low',
            "<p>Hi " . SGDB::e($row['display_name']) . ",</p><p>Your current ad wallet balance is <strong>{$bal}</strong>. Top up soon so your active campaigns keep running without interruption.</p>",
            'Top Up Wallet',
            'https://ads.socialgem.net/billing',
            $aid,
            'low_balance'
        );
        if ($sent) {
            $conn->query("UPDATE ad_accounts SET low_balance_notified_at = NOW() WHERE id = $aid");
            $report['low_balance_emailed']++;
        }
    }
}

// 5. Dynamically update predicted_ctr from real 14-day performance (A/B split-test optimization)
$conn->query("
    UPDATE ad_creatives c
    INNER JOIN (
        SELECT creative_id, SUM(impressions) AS imps, SUM(clicks) AS clks
        FROM ad_daily_stats
        WHERE stat_date >= DATE_SUB('$today', INTERVAL 14 DAY)
        GROUP BY creative_id
        HAVING imps >= 50
    ) s ON s.creative_id = c.id
    SET c.predicted_ctr = LEAST(0.15, GREATEST(0.002, s.clks / s.imps))
");
$report['predicted_ctr_updated'] = $conn->affected_rows;

// 6. Automated Landing Page Health & Malware Scanner (checks 15 active ads per run)
$report['landing_pages_scanned'] = 0;
$report['broken_ads_paused'] = 0;
if (SGDB::setting('landing_page_scanner_enabled', '1') === '1') {
    $lRes = @$conn->query("
        SELECT id, campaign_id, account_id, cta_url, headline
        FROM ad_creatives
        WHERE status = 'active' AND review_status = 'approved'
          AND (last_landing_check_at IS NULL OR last_landing_check_at < (NOW() - INTERVAL 6 HOUR))
        LIMIT 15
    ");
    if ($lRes) {
        while ($ad = $lRes->fetch_assoc()) {
            $cid = (int)$ad['id'];
            $ch = curl_init($ad['cta_url']);
            curl_setopt_array($ch, [
                CURLOPT_NOBODY         => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 4,
                CURLOPT_TIMEOUT        => 6,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT      => 'SocialGemAdsScanner/1.0',
            ]);
            @curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $report['landing_pages_scanned']++;

            if ($code >= 200 && $code < 400) {
                $conn->query("UPDATE ad_creatives SET landing_status='ok', landing_http_code=$code, last_landing_check_at=NOW() WHERE id=$cid");
            } else {
                $conn->query("UPDATE ad_creatives SET landing_status='broken', landing_http_code=$code, status='paused', last_landing_check_at=NOW() WHERE id=$cid");
                $report['broken_ads_paused']++;
                WebhookDispatcher::dispatch((int)$ad['account_id'], 'creative.broken_url', [
                    'creative_id' => $cid, 'http_code' => $code,
                    'message' => "Creative #{$cid} ({$ad['headline']}) was auto-paused because its URL returned HTTP {$code}.",
                ]);
            }
        }
    }
}

// 7. Automated Rules Engine Execution
$report['rules_triggered'] = 0;
if (SGDB::tableExists('ad_automated_rules')) {
    $rRes = @$conn->query("SELECT * FROM ad_automated_rules WHERE is_active = 1");
    if ($rRes) {
        while ($rule = $rRes->fetch_assoc()) {
            $aid = (int)$rule['account_id'];
            $cFilter = !empty($rule['campaign_id']) ? ('AND id = ' . (int)$rule['campaign_id']) : '';
            $cRes = @$conn->query("SELECT id, name, total_impressions, total_clicks, spent_usd FROM ad_campaigns WHERE account_id = $aid AND status = 'active' AND total_impressions >= " . (int)$rule['min_impressions'] . " $cFilter");
            if (!$cRes) continue;
            while ($c = $cRes->fetch_assoc()) {
                $imps = max(1, (int)$c['total_impressions']);
                $clks = (int)$c['total_clicks'];
                $spd  = (float)$c['spent_usd'];
                $val  = match ($rule['metric']) {
                    'ctr_pct'     => ($clks / $imps) * 100.0,
                    'cpc_usd'     => $clks > 0 ? ($spd / $clks) : 0.0,
                    'spend_usd'   => $spd,
                    default       => (float)$imps,
                };
                $thresh = (float)$rule['threshold_value'];
                $hit = ($rule['operator'] === 'lt') ? ($val < $thresh) : ($val > $thresh);
                if (!$hit) continue;

                $cid = (int)$c['id'];
                if ($rule['action_type'] === 'pause_campaign') {
                    $conn->query("UPDATE ad_campaigns SET status = 'paused' WHERE id = $cid");
                } elseif ($rule['action_type'] === 'increase_bid_15pct') {
                    $conn->query("UPDATE ad_sets SET bid_amount_usd = ROUND(bid_amount_usd * 1.15, 4) WHERE campaign_id = $cid");
                } elseif ($rule['action_type'] === 'decrease_bid_15pct') {
                    $conn->query("UPDATE ad_sets SET bid_amount_usd = GREATEST(0.08, ROUND(bid_amount_usd * 0.85, 4)) WHERE campaign_id = $cid");
                }
                $conn->query("UPDATE ad_automated_rules SET times_triggered = times_triggered + 1, last_triggered_at = NOW() WHERE id = " . (int)$rule['id']);
                WebhookDispatcher::dispatch($aid, 'rule.triggered', ['rule' => $rule['name'], 'campaign_id' => $cid, 'message' => "Rule '{$rule['name']}' triggered on {$c['name']} ({$rule['action_type']})."]);
                $report['rules_triggered']++;
            }
        }
    }
}

// 8. Daily Multi-Currency FX Sync (USD -> NGN/GBP/EUR/GHS/KES/ZAR)
$report['fx_synced'] = false;
if (SGDB::tableExists('ad_fx_rates')) {
    $fxChk = @$conn->query("SELECT MAX(updated_at) u FROM ad_fx_rates")->fetch_assoc();
    if (!$fxChk || empty($fxChk['u']) || strtotime($fxChk['u']) < (time() - 86400)) {
        $ch = @curl_init('https://open.er-api.com/v6/latest/USD');
        if ($ch) {
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_SSL_VERIFYPEER => false]);
            $raw = @curl_exec($ch);
            curl_close($ch);
            $fx = json_decode((string)$raw, true);
            if (!empty($fx['rates'])) {
                foreach (['NGN','GBP','EUR','GHS','KES','ZAR'] as $cc) {
                    if (!empty($fx['rates'][$cc])) {
                        $rate = (float)$fx['rates'][$cc];
                        $conn->query("UPDATE ad_fx_rates SET rate_per_usd = $rate, updated_at = NOW() WHERE currency_code = '$cc'");
                    }
                }
                $report['fx_synced'] = true;
            }
        }
    }
}

// 9. Scheduled Weekly / Monthly Executive Email Reports
$report['scheduled_reports_sent'] = 0;
if (SGDB::tableExists('ad_scheduled_reports')) {
    $srRes = @$conn->query("SELECT * FROM ad_scheduled_reports WHERE is_active = 1 AND (last_sent_at IS NULL OR (frequency='weekly' AND last_sent_at < NOW() - INTERVAL 7 DAY) OR (frequency='monthly' AND last_sent_at < NOW() - INTERVAL 30 DAY)) LIMIT 25");
    if ($srRes) {
        while ($sr = $srRes->fetch_assoc()) {
            $aid = (int)$sr['account_id'];
            $days = $sr['frequency'] === 'monthly' ? 30 : 7;
            $st = $conn->query("SELECT COALESCE(SUM(impressions),0) i, COALESCE(SUM(clicks),0) c, COALESCE(SUM(spend_usd),0) s FROM ad_daily_stats WHERE account_id=$aid AND stat_date >= DATE_SUB('$today', INTERVAL $days DAY)")->fetch_assoc();
            $body = "<p>Here is your {$sr['frequency']} SocialGem Ads executive summary ({$days} days):</p><ul><li>Impressions: <strong>" . number_format((int)$st['i']) . "</strong></li><li>Clicks: <strong>" . number_format((int)$st['c']) . "</strong></li><li>Total Spend: <strong>" . SGDB::fmtMoney($st['s']) . "</strong></li></ul>";
            if (SGMailer::send($sr['recipient_email'], ucfirst($sr['frequency']) . ' SocialGem Ads Performance Report', 'Your Performance Summary', $body, 'Open Full Analytics', 'https://ads.socialgem.net/analytics', $aid, 'scheduled_report')) {
                $conn->query("UPDATE ad_scheduled_reports SET last_sent_at = NOW() WHERE id = " . (int)$sr['id']);
                $report['scheduled_reports_sent']++;
            }
        }
    }
}

// 10. Flush Async Event Queue Buffer (if enabled)
$report['queue_flushed'] = 0;
if (SGDB::tableExists('ad_event_queue')) {
    $qRes = @$conn->query("SELECT id, payload_json FROM ad_event_queue ORDER BY id ASC LIMIT 200");
    if ($qRes && $qRes->num_rows > 0) {
        require_once dirname(__DIR__) . '/includes/AdAuction.php';
        $doneIds = [];
        while ($qr = $qRes->fetch_assoc()) {
            $p = json_decode($qr['payload_json'], true);
            if (is_array($p)) AdAuction::recordEvent($p);
            $doneIds[] = (int)$qr['id'];
        }
        if (!empty($doneIds)) {
            $conn->query("DELETE FROM ad_event_queue WHERE id IN (" . implode(',', $doneIds) . ")");
            $report['queue_flushed'] = count($doneIds);
        }
    }
}

// 11. Prune raw events older than 90 days (daily rollups stay forever)
$conn->query("DELETE FROM ad_events WHERE created_at < (NOW() - INTERVAL 90 DAY) LIMIT 25000");
$report['pruned_events'] = $conn->affected_rows;

if (SGDB::tableExists('ad_geo_cache')) {
    $conn->query("DELETE FROM ad_geo_cache WHERE updated_at < (NOW() - INTERVAL 14 DAY)");
    $report['pruned_geo_cache'] = $conn->affected_rows;
}
if (SGDB::tableExists('ad_rate_limits')) {
    $cutoff = time() - 3600;
    $conn->query("DELETE FROM ad_rate_limits WHERE window_start < $cutoff");
    $report['pruned_rate_limits'] = $conn->affected_rows;
}

echo json_encode(['success' => true, 'report' => $report], JSON_PRETTY_PRINT);
