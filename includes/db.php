<?php
/**
 * SocialGem Ads Platform — Database Connection & Helpers
 */

class SGDB
{
    private static ?mysqli $conn = null;
    private static ?array $config = null;
    private static ?array $settingsCache = null;

    public static function config(): array
    {
        if (self::$config === null) {
            self::$config = require dirname(__DIR__) . '/config/config.php';
        }
        return self::$config;
    }

    public static function conn(): mysqli
    {
        if (self::$conn instanceof mysqli) {
            return self::$conn;
        }

        $cfg = self::config()['db'];
        mysqli_report(MYSQLI_REPORT_OFF);
        $mysqli = @new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['name']);

        if ($mysqli->connect_error) {
            throw new RuntimeException('Database connection failed: ' . $mysqli->connect_error);
        }

        $mysqli->set_charset($cfg['charset'] ?? 'utf8mb4');
        self::$conn = $mysqli;
        return self::$conn;
    }

    public static function tryConn(): ?mysqli
    {
        try {
            return self::conn();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function settings(bool $fresh = false): array
    {
        if (self::$settingsCache !== null && !$fresh) {
            return self::$settingsCache;
        }

        $defaults = [
            'platform_enabled'          => '1',
            'auto_approve_verified'     => '0',
            'min_daily_budget_usd'      => '5.00',
            'min_lifetime_budget_usd'   => '15.00',
            'min_cpc_usd'               => '0.08',
            'min_cpm_usd'               => '1.20',
            'min_cpa_usd'               => '0.50',
            'min_deposit_usd'           => '10.00',
            'default_frequency_cap_day' => '3',
            'feed_ad_interval'          => '5',
            'max_ads_per_feed_page'     => '2',
            'click_dedup_seconds'       => '300',
            'impression_dedup_seconds'  => '60',
            'semantic_match_weight'     => '0.40',
            'interest_match_weight'     => '0.30',
            'context_match_weight'      => '0.20',
            'geo_match_weight'          => '0.10',
            'currency'                  => 'USD',
            'support_email'             => 'ads@socialgem.net',
            'tidings_placement_locked'  => '1',
            'socialgem_app_enabled'     => '1',
            'publisher_network_enabled' => '1',
            'story_ad_format_enabled'   => '1',
            'interstitial_format_enabled' => '1',
            'contextual_matching_enabled' => '1',
            'geo_targeting_enabled'     => '1',
            'publisher_rev_share_pct'   => '65',
            'publisher_min_payout_usd'  => '50.00',
            'publisher_net_days'        => '30',
            'fraud_shield_enabled'      => '1',
            'fraud_auto_restrict_enabled' => '1',
            'fraud_risk_restrict_threshold' => '85',
            'fraud_ctr_spike_pct'       => '18',
            'fraud_max_clicks_ip_hour'  => '5',
            'fraud_min_click_delay_ms'  => '450',
            'stripe_enabled'            => '0',
            'stripe_publishable_key'    => '',
            'stripe_secret_key'         => '',
            'stripe_webhook_secret'     => '',
            'paystack_enabled'          => '0',
            'paystack_public_key'       => '',
            'paystack_secret_key'       => '',
            'paystack_webhook_secret'   => '',
            'usd_to_ngn_rate'           => '1600',
        ];

        $conn = self::tryConn();
        if ($conn) {
            $res = @$conn->query("SELECT setting_key, setting_value FROM ad_platform_settings");
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $defaults[$row['setting_key']] = $row['setting_value'];
                }
            }
        }

        self::$settingsCache = $defaults;
        return self::$settingsCache;
    }

    public static function setting(string $key, $default = null)
    {
        $all = self::settings();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function tableExists(string $table): bool
    {
        $conn = self::tryConn();
        if (!$conn) return false;
        $safe = $conn->real_escape_string($table);
        $res = @$conn->query("SHOW TABLES LIKE '$safe'");
        return ($res && $res->num_rows > 0);
    }

    public static function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit();
    }

    public static function readJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        if (!$raw) return [];
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function e(?string $str): string
    {
        return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
    }

    public static function fmtMoney($amount, int $decimals = 2, string $currency = 'USD'): string
    {
        if (strtoupper($currency) === 'NGN') {
            $rate = max(1.0, (float)self::setting('usd_to_ngn_rate', 1600));
            return '₦' . number_format((float)$amount * $rate, $decimals);
        }
        return '$' . number_format((float)$amount, $decimals);
    }

    public static function fmtRawMoney($amount, string $currency = 'USD', int $decimals = 2): string
    {
        $sym = strtoupper($currency) === 'NGN' ? '₦' : '$';
        return $sym . number_format((float)$amount, $decimals);
    }

    public static function detectVisitorCountry(): string
    {
        $headers = [
            'HTTP_CF_IPCOUNTRY',
            'HTTP_X_COUNTRY_CODE',
            'HTTP_X_APPENGINE_COUNTRY',
            'GEOIP_COUNTRY_CODE',
        ];
        foreach ($headers as $h) {
            if (!empty($_SERVER[$h])) {
                $cc = strtoupper(trim((string)$_SERVER[$h]));
                if (preg_match('/^[A-Z]{2}$/', $cc) && $cc !== 'XX') {
                    return $cc;
                }
            }
        }
        return '';
    }

    public static function fmtCompact($num): string
    {
        $n = (float)$num;
        if ($n >= 1000000) return round($n / 1000000, 1) . 'M';
        if ($n >= 1000) return round($n / 1000, 1) . 'K';
        return number_format((int)$n);
    }
}
