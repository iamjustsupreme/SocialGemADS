<?php
/**
 * SocialGem Ads Platform — FraudGuard (Real Traffic Shield & Automated Restriction)
 * Protects advertisers and publisher payouts against bots, headless browsers,
 * rapid click bursts, self-clicks, duplicate floods, and CTR manipulation.
 */

require_once __DIR__ . '/db.php';

class FraudGuard
{
    private const BOT_PATTERNS = [
        'bot', 'crawl', 'spider', 'slurp', 'mediapartners', 'headless', 'phantomjs',
        'puppeteer', 'playwright', 'selenium', 'webdriver', 'curl/', 'wget/', 'python-requests',
        'scrapy', 'httpclient', 'go-http-client', 'java/', 'libwww', 'okhttp', 'axios/',
        'node-fetch', 'lighthouse', 'pingdom', 'uptimerobot', 'gtmetrix', 'ahrefs', 'semrush',
        'mj12bot', 'dotbot', 'yandex', 'baiduspider', 'duckduckbot', 'facebookexternalhit',
    ];

    public static function isBotUserAgent(string $ua): bool
    {
        $ua = strtolower(trim($ua));
        if ($ua === '' || strlen($ua) < 12) {
            return true;
        }
        foreach (self::BOT_PATTERNS as $sig) {
            if (strpos($ua, $sig) !== false) {
                return true;
            }
        }
        return false;
    }

    public static function hashIp(string $ip): string
    {
        $salt = SGDB::config()['security']['hash_salt'] ?? 'sg-ads';
        return hash('sha256', trim($ip) . '|' . $salt);
    }

    public static function hashUa(string $ua): string
    {
        $salt = SGDB::config()['security']['hash_salt'] ?? 'sg-ads';
        return hash('sha256', trim($ua) . '|' . $salt);
    }

    public static function detectDevice(string $ua): string
    {
        $l = strtolower($ua);
        if (strpos($l, 'iphone') !== false || strpos($l, 'ipad') !== false || strpos($l, 'ipod') !== false) return 'ios';
        if (strpos($l, 'android') !== false) return 'android';
        if ($l !== '') return 'web';
        return 'unknown';
    }

    /**
     * Evaluate whether an incoming serve/impression/click request looks like genuine human traffic.
     * Returns ['valid' => bool, 'reason' => ?string, 'severity' => 'low'|'medium'|'high', 'risk_delta' => int]
     */
    public static function evaluateEvent(mysqli $conn, array $ctx): array
    {
        $settings = SGDB::settings();
        if (($settings['fraud_shield_enabled'] ?? '1') !== '1') {
            return ['valid' => true, 'reason' => null, 'severity' => 'low', 'risk_delta' => 0];
        }

        $eventType     = (string)($ctx['event_type'] ?? 'impression');
        $ua            = (string)($ctx['ua'] ?? '');
        $ipHash        = (string)($ctx['ip_hash'] ?? '');
        $visitorHash   = (string)($ctx['visitor_token_hash'] ?? '');
        $userId        = (string)($ctx['user_socialgem_id'] ?? '');
        $creativeId    = (int)($ctx['creative_id'] ?? 0);
        $ownerUid      = (string)($ctx['owner_uid'] ?? '');
        $pubOwnerUid   = (string)($ctx['pub_owner_uid'] ?? '');
        $pubSiteId     = (int)($ctx['publisher_site_id'] ?? 0);
        $timeToClickMs = isset($ctx['time_to_click_ms']) ? (int)$ctx['time_to_click_ms'] : null;

        // 1. Bot / headless browser User-Agent check
        if (self::isBotUserAgent($ua)) {
            return ['valid' => false, 'reason' => 'bot_or_headless_ua', 'severity' => 'high', 'risk_delta' => 15];
        }

        // 1b. Invisible Honeypot & Zero-Interaction Bot Telemetry check
        if (!empty($ctx['hp_triggered'])) {
            return ['valid' => false, 'reason' => 'honeypot_trap_triggered', 'severity' => 'high', 'risk_delta' => 30];
        }
        if ($eventType === 'click' && isset($ctx['had_interaction']) && $ctx['had_interaction'] === false) {
            return ['valid' => false, 'reason' => 'zero_human_interaction_telemetry', 'severity' => 'high', 'risk_delta' => 20];
        }

        // 1c. VPN / Proxy / Datacenter IP block
        if ($eventType === 'click' && ($settings['vpn_proxy_block_enabled'] ?? '1') === '1' && $ipHash !== '') {
            require_once __DIR__ . '/GeoLocator.php';
            if (GeoLocator::isSuspiciousNetwork($ipHash)) {
                return ['valid' => false, 'reason' => 'vpn_proxy_or_datacenter_ip', 'severity' => 'medium', 'risk_delta' => 12];
            }
        }

        // 2. Self-click checks (advertiser clicking own ad or publisher clicking own site)
        if ($eventType === 'click' && $userId !== '') {
            if ($ownerUid !== '' && $userId === $ownerUid) {
                return ['valid' => false, 'reason' => 'advertiser_self_click', 'severity' => 'high', 'risk_delta' => 12];
            }
            if ($pubOwnerUid !== '' && $userId === $pubOwnerUid) {
                return ['valid' => false, 'reason' => 'publisher_self_click', 'severity' => 'high', 'risk_delta' => 25];
            }
        }

        // 3. Impossible click speed (bots firing click immediately after render)
        $minDelay = max(150, (int)($settings['fraud_min_click_delay_ms'] ?? 450));
        if ($eventType === 'click' && $timeToClickMs !== null && $timeToClickMs >= 0 && $timeToClickMs < $minDelay) {
            return ['valid' => false, 'reason' => 'inhuman_click_speed_' . $timeToClickMs . 'ms', 'severity' => 'high', 'risk_delta' => 20];
        }

        // 4. Duplicate dedup window (same user/IP/visitor on same creative)
        if ($eventType === 'click' || $eventType === 'impression') {
            $window = $eventType === 'click'
                ? max(30, (int)($settings['click_dedup_seconds'] ?? 300))
                : max(15, (int)($settings['impression_dedup_seconds'] ?? 60));

            $dupStmt = @$conn->prepare("
                SELECT id FROM ad_events
                WHERE creative_id = ?
                  AND event_type = ?
                  AND (
                    ip_hash = ?
                    OR (? <> '' AND user_socialgem_id = ?)
                    OR (? <> '' AND visitor_token_hash = ?)
                  )
                  AND created_at >= (NOW() - INTERVAL ? SECOND)
                LIMIT 1
            ");
            if ($dupStmt) {
                $dupStmt->bind_param('issssssi', $creativeId, $eventType, $ipHash, $userId, $userId, $visitorHash, $visitorHash, $window);
                $dupStmt->execute();
                $found = $dupStmt->get_result()->fetch_assoc();
                $dupStmt->close();
                if ($found) {
                    return ['valid' => false, 'reason' => 'duplicate_' . $eventType . '_window', 'severity' => 'low', 'risk_delta' => ($eventType === 'click' ? 5 : 0)];
                }
            }
        }

        // 5. IP burst guard (max valid clicks per IP per hour across an ad)
        if ($eventType === 'click' && $ipHash !== '') {
            $maxPerHour = max(2, (int)($settings['fraud_max_clicks_ip_hour'] ?? 5));
            $bStmt = @$conn->prepare("
                SELECT COUNT(*) AS cnt FROM ad_events
                WHERE ip_hash = ?
                  AND event_type = 'click'
                  AND created_at >= (NOW() - INTERVAL 1 HOUR)
            ");
            if ($bStmt) {
                $bStmt->bind_param('s', $ipHash);
                $bStmt->execute();
                $cnt = (int)($bStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
                $bStmt->close();
                if ($cnt >= $maxPerHour) {
                    return ['valid' => false, 'reason' => 'ip_click_burst_exceeded', 'severity' => 'high', 'risk_delta' => 18];
                }
            }
        }

        // 6. Publisher CTR spike check (only on clicks from publisher network)
        if ($eventType === 'click' && $pubSiteId > 0) {
            $ctrThreshold = max(8.0, (float)($settings['fraud_ctr_spike_pct'] ?? 18));
            $sRes = @$conn->query("SELECT total_impressions, total_clicks FROM ad_publisher_sites WHERE id = $pubSiteId LIMIT 1");
            if ($sRes && ($sr = $sRes->fetch_assoc())) {
                $imps = (int)$sr['total_impressions'];
                $clks = (int)$sr['total_clicks'] + 1;
                if ($imps >= 30) {
                    $siteCtr = ($clks / $imps) * 100.0;
                    if ($siteCtr > $ctrThreshold) {
                        self::recordFraudAndMaybeRestrict($conn, [
                            'creative_id'       => $creativeId,
                            'publisher_site_id' => $pubSiteId,
                            'account_id'        => (int)($ctx['pub_account_id'] ?? 0),
                            'user_socialgem_id' => $userId,
                            'reason'            => 'publisher_ctr_spike_' . round($siteCtr, 1) . 'pct',
                            'severity'          => 'high',
                            'risk_delta'        => 22,
                            'ip_hash'           => $ipHash,
                            'details'           => "Publisher site #{$pubSiteId} CTR reached " . round($siteCtr, 2) . "% ({$clks}/{$imps})",
                        ]);
                    }
                }
            }
        }

        return ['valid' => true, 'reason' => null, 'severity' => 'low', 'risk_delta' => 0];
    }

    /**
     * Log fraud signal, increment risk score on publisher site / account,
     * auto-restrict when score crosses threshold, and immediately alert admins.
     */
    public static function recordFraudAndMaybeRestrict(mysqli $conn, array $info): void
    {
        $settings     = SGDB::settings();
        $autoRestrict = ($settings['fraud_auto_restrict_enabled'] ?? '1') === '1';
        $threshold    = max(30, min(100, (int)($settings['fraud_risk_restrict_threshold'] ?? 85)));

        $creativeId = !empty($info['creative_id']) ? (int)$info['creative_id'] : null;
        $pubSiteId  = !empty($info['publisher_site_id']) ? (int)$info['publisher_site_id'] : null;
        $accountId  = !empty($info['account_id']) ? (int)$info['account_id'] : null;
        $userId     = substr((string)($info['user_socialgem_id'] ?? ''), 0, 64);
        $reason     = substr((string)($info['reason'] ?? 'suspicious_activity'), 0, 120);
        $severity   = in_array($info['severity'] ?? 'medium', ['low', 'medium', 'high'], true) ? $info['severity'] : 'medium';
        $delta      = max(0, (int)($info['risk_delta'] ?? 0));
        $ipHash     = (string)($info['ip_hash'] ?? '');
        $details    = (string)($info['details'] ?? '');
        $actionTaken = 'click_blocked';

        // Update publisher site risk score if applicable
        if ($pubSiteId && $delta > 0) {
            @$conn->query("UPDATE ad_publisher_sites SET risk_score = LEAST(100, risk_score + $delta), is_flagged = IF(risk_score + $delta >= 40, 1, is_flagged), flag_reason = IF(risk_score + $delta >= 40, '" . $conn->real_escape_string($reason) . "', flag_reason) WHERE id = $pubSiteId");
            if ($autoRestrict) {
                $rRes = @$conn->query("SELECT risk_score, account_id, domain, status FROM ad_publisher_sites WHERE id = $pubSiteId LIMIT 1");
                if ($rRes && ($sr = $rRes->fetch_assoc())) {
                    if ((int)$sr['risk_score'] >= $threshold && $sr['status'] !== 'suspended') {
                        @$conn->query("UPDATE ad_publisher_sites SET status = 'suspended', ads_enabled = 0, flag_reason = 'Auto-restricted: {$conn->real_escape_string($reason)}' WHERE id = $pubSiteId");
                        $actionTaken = 'site_auto_suspended';
                        self::notifyAdmins($conn, 'Publisher Site Auto-Restricted', "Site {$sr['domain']} (#{$pubSiteId}) was automatically suspended due to risk score {$sr['risk_score']} ({$reason}).", 'admin/index.php?tab=fraud');
                    }
                }
            }
        }

        // Update account risk score if applicable
        if ($accountId && $delta > 0) {
            @$conn->query("UPDATE ad_accounts SET risk_score = LEAST(100, risk_score + $delta), is_flagged = IF(risk_score + $delta >= 45, 1, is_flagged), flag_reason = IF(risk_score + $delta >= 45, '" . $conn->real_escape_string($reason) . "', flag_reason) WHERE id = $accountId");
            if ($autoRestrict && !$pubSiteId) {
                $aRes = @$conn->query("SELECT risk_score, username, role, status FROM ad_accounts WHERE id = $accountId LIMIT 1");
                if ($aRes && ($ar = $aRes->fetch_assoc())) {
                    if ($ar['role'] !== 'admin' && (int)$ar['risk_score'] >= $threshold && $ar['status'] !== 'suspended') {
                        @$conn->query("UPDATE ad_accounts SET status = 'suspended', restricted_at = NOW() WHERE id = $accountId");
                        $actionTaken = 'account_auto_suspended';
                        self::notifyAdmins($conn, 'Account Auto-Restricted', "Account @{$ar['username']} (#{$accountId}) was automatically restricted (risk {$ar['risk_score']}: {$reason}).", 'admin/index.php?tab=fraud');
                    }
                }
            }
        }

        $stmt = @$conn->prepare("
            INSERT INTO ad_fraud_logs (creative_id, account_id, publisher_site_id, user_socialgem_id, reason, severity, action_taken, ip_hash, details)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($stmt) {
            $stmt->bind_param('iiissssss', $creativeId, $accountId, $pubSiteId, $userId, $reason, $severity, $actionTaken, $ipHash, $details);
            $stmt->execute();
            $stmt->close();
        }
    }

    public static function checkMultiAccountRing(mysqli $conn, int $accountId, string $payoutDestination): void
    {
        if (SGDB::setting('multi_account_ring_detection', '1') !== '1') return;
        $dest = strtolower(trim($payoutDestination));
        if ($dest === '' || strlen($dest) < 5) return;
        $stmt = @$conn->prepare("SELECT COUNT(DISTINCT account_id) AS cnt FROM ad_publisher_payouts WHERE LOWER(TRIM(payout_destination)) = ? AND account_id <> ?");
        if (!$stmt) return;
        $stmt->bind_param('si', $dest, $accountId);
        $stmt->execute();
        $otherCount = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmt->close();
        if ($otherCount > 0) {
            self::recordFraudAndMaybeRestrict($conn, [
                'account_id' => $accountId,
                'reason'     => 'multi_account_shared_payout_destination',
                'severity'   => 'high',
                'risk_delta' => 35,
                'details'    => "Account #{$accountId} shares payout destination with {$otherCount} other account(s).",
            ]);
        }
    }

    public static function notifyAdmins(mysqli $conn, string $title, string $message, string $link = 'admin/index.php?tab=fraud'): void
    {
        $res = @$conn->query("SELECT id FROM ad_accounts WHERE role = 'admin'");
        if (!$res) return;
        $stmt = @$conn->prepare("INSERT INTO ad_notifications (account_id, title, message, type, link_url) VALUES (?, ?, ?, 'error', ?)");
        if (!$stmt) return;
        while ($row = $res->fetch_assoc()) {
            $aid = (int)$row['id'];
            $stmt->bind_param('isss', $aid, $title, $message, $link);
            $stmt->execute();
        }
        $stmt->close();
    }
}
