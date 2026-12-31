<?php
/**
 * SocialGem Ads Platform — Security, HMAC Signed Event Tokens & Rate Limiter
 */

require_once __DIR__ . '/db.php';

class SGSecurity
{
    private static function secret(): string
    {
        return (string)(SGDB::config()['security']['hash_salt'] ?? 'sg-ads-salt');
    }

    /**
     * Sign an ad delivery payload so api/track.php can verify the click/impression originated from a real serve.
     */
    public static function signAdToken(int $creativeId, string $placement, int $pubSiteId, int $ts): string
    {
        $data = "{$creativeId}|{$placement}|{$pubSiteId}|{$ts}";
        return hash_hmac('sha256', $data, self::secret());
    }

    /**
     * Verify a signed ad token (valid for 2 hours).
     */
    public static function verifyAdToken(int $creativeId, string $placement, int $pubSiteId, int $ts, string $sig): bool
    {
        if ($ts <= 0 || $sig === '') return false;
        if (abs(time() - $ts) > 7200) return false; // 2-hour window
        $expected = self::signAdToken($creativeId, $placement, $pubSiteId, $ts);
        return hash_equals($expected, $sig);
    }

    /**
     * Sliding-window DB-backed rate limiter (gracefully allows if table not yet migrated).
     * Returns true if allowed, false if rate limit exceeded.
     */
    public static function checkRateLimit(string $scope, int $maxHits = 120, int $windowSec = 60): bool
    {
        if (SGDB::setting('rate_limit_enabled', '1') !== '1') {
            return true;
        }
        $conn = SGDB::tryConn();
        if (!$conn || !SGDB::tableExists('ad_rate_limits')) {
            return true;
        }

        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $bucket = hash('sha256', $scope . '|' . $ip . '|' . self::secret());
        $now = time();

        $stmt = @$conn->prepare("SELECT hits, window_start FROM ad_rate_limits WHERE bucket_key = ? LIMIT 1");
        if (!$stmt) return true;
        $stmt->bind_param('s', $bucket);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || ($now - (int)$row['window_start']) >= $windowSec) {
            $up = @$conn->prepare("
                INSERT INTO ad_rate_limits (bucket_key, hits, window_start)
                VALUES (?, 1, ?)
                ON DUPLICATE KEY UPDATE hits = 1, window_start = VALUES(window_start)
            ");
            if ($up) {
                $up->bind_param('si', $bucket, $now);
                $up->execute();
                $up->close();
            }
            return true;
        }

        $hits = (int)$row['hits'] + 1;
        $up = @$conn->prepare("UPDATE ad_rate_limits SET hits = ? WHERE bucket_key = ?");
        if ($up) {
            $up->bind_param('is', $hits, $bucket);
            $up->execute();
            $up->close();
        }
        return $hits <= $maxHits;
    }

    public static function enforceRateLimit(string $scope, int $maxHits = 120, int $windowSec = 60): void
    {
        if (!self::checkRateLimit($scope, $maxHits, $windowSec)) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Too many requests. Please slow down.'], 429);
        }
    }
}
