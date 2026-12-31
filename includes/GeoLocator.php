<?php
/**
 * SocialGem Ads Platform — Cached IP Geolocation Resolver
 * 1. Checks CDN/Proxy headers (Cloudflare CF-IPCountry, X-Country-Code, GeoIP)
 * 2. Checks 7-day DB cache (ad_geo_cache)
 * 3. Falls back to fast lightweight IP-geo lookup (ipwho.is) and caches result
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/FraudGuard.php';

class GeoLocator
{
    public static function resolveCountry(?string $ip = null): string
    {
        // 1. Instant CDN header check
        $headerCountry = SGDB::detectVisitorCountry();
        if ($headerCountry !== '') {
            return $headerCountry;
        }

        $ip = trim((string)($ip ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
        if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1' || str_starts_with($ip, '192.168.') || str_starts_with($ip, '10.')) {
            return '';
        }

        $ipHash = FraudGuard::hashIp($ip);
        $conn = SGDB::tryConn();

        // 2. Check 7-day DB cache
        if ($conn && SGDB::tableExists('ad_geo_cache')) {
            $stmt = @$conn->prepare("SELECT country_code FROM ad_geo_cache WHERE ip_hash = ? AND updated_at >= (NOW() - INTERVAL 7 DAY) LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('s', $ipHash);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return strtoupper((string)$row['country_code']);
                }
            }
        }

        // 3. Lightweight external lookup (includes proxy/hosting security info when available)
        $country = '';
        $region = '';
        $city = '';
        $isProxy = 0;
        $isHosting = 0;
        $isp = '';
        $ch = @curl_init('https://ipwho.is/' . urlencode($ip) . '?fields=success,country_code,region,city,connection,security');
        if ($ch) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 2,
                CURLOPT_CONNECTTIMEOUT => 1,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            $raw = @curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code === 200 && $raw) {
                $data = json_decode($raw, true);
                if (!empty($data['success']) && !empty($data['country_code'])) {
                    $country   = strtoupper(substr((string)$data['country_code'], 0, 2));
                    $region    = substr((string)($data['region'] ?? ''), 0, 80);
                    $city      = substr((string)($data['city'] ?? ''), 0, 80);
                    $isp       = substr((string)($data['connection']['isp'] ?? ''), 0, 120);
                    $isProxy   = (!empty($data['security']['vpn']) || !empty($data['security']['proxy']) || !empty($data['security']['tor'])) ? 1 : 0;
                    $isHosting = !empty($data['security']['hosting']) ? 1 : 0;
                    // Heuristic datacenter ISP check
                    $lIsp = strtolower($isp);
                    foreach (['amazon', 'aws', 'digitalocean', 'hetzner', 'ovh', 'linode', 'vultr', 'google cloud', 'microsoft azure'] as $dc) {
                        if (strpos($lIsp, $dc) !== false) { $isHosting = 1; break; }
                    }
                }
            }
        }

        // Cache even empty responses for 7 days to avoid repeated lookups
        if ($conn && SGDB::tableExists('ad_geo_cache')) {
            $up = @$conn->prepare("
                INSERT INTO ad_geo_cache (ip_hash, country_code, region, city, is_proxy, is_hosting, isp, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE country_code=VALUES(country_code), region=VALUES(region), city=VALUES(city), is_proxy=VALUES(is_proxy), is_hosting=VALUES(is_hosting), isp=VALUES(isp), updated_at=NOW()
            ");
            if ($up) {
                $up->bind_param('ssssiis', $ipHash, $country, $region, $city, $isProxy, $isHosting, $isp);
                $up->execute();
                $up->close();
            }
        }

        return $country;
    }

    public static function isSuspiciousNetwork(string $ipHash): bool
    {
        $conn = SGDB::tryConn();
        if (!$conn || !SGDB::tableExists('ad_geo_cache')) return false;
        $stmt = @$conn->prepare("SELECT is_proxy, is_hosting FROM ad_geo_cache WHERE ip_hash = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('s', $ipHash);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return ($r && ((int)($r['is_proxy'] ?? 0) === 1 || (int)($r['is_hosting'] ?? 0) === 1));
    }
}
