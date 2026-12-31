<?php
/**
 * SocialGem Ads Platform — Authentication, Sessions, CSRF & Role Guards
 * Uses SocialGem's existing Graph API (https://socialgem.net/graph/user.php)
 */

require_once __DIR__ . '/db.php';

class SGAuth
{
    public static function csrfToken(): string
    {
        if (empty($_SESSION['sg_ads_csrf'])) {
            $_SESSION['sg_ads_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['sg_ads_csrf'];
    }

    public static function verifyCsrf(?string $token = null): bool
    {
        $sessionToken = $_SESSION['sg_ads_csrf'] ?? '';
        if ($sessionToken === '') return false;

        if ($token === null) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
        }
        return hash_equals($sessionToken, (string)$token);
    }

    public static function requireCsrfJson(): void
    {
        if (!self::verifyCsrf()) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Invalid or expired security token. Refresh and try again.'], 403);
        }
    }

    /**
     * Extract SocialGem access token from Session, Authorization header, or .socialgem.net cookie.
     */
    public static function extractAccessToken(): ?string
    {
        if (!empty($_SESSION['sg_access_token'])) {
            return (string)$_SESSION['sg_access_token'];
        }

        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['Authorization'] ?? '');
        if ($header && preg_match('/Bearer\s+(.*)$/i', trim($header), $m)) {
            return trim($m[1]);
        }

        if (!empty($_COOKIE['user_id'])) {
            return trim((string)$_COOKIE['user_id']);
        }

        return null;
    }

    /**
     * Verify a SocialGem access token against graph/user.php
     */
    public static function verifyWithGraph(string $accessToken): ?array
    {
        $cfg = SGDB::config()['socialgem_auth'];
        $url = $cfg['graph_user_api'] . '?app=' . urlencode($accessToken);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200 || !$raw) {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['user_id'])) {
            return null;
        }

        return $data;
    }

    /**
     * Establish authenticated PHP session + cookie and auto-provision ad_accounts row.
     */
    public static function establishSession(string $accessToken, array $graphUser): ?array
    {
        $_SESSION['sg_access_token'] = $accessToken;
        $_SESSION['sg_user'] = [
            'user_id'         => (string)$graphUser['user_id'],
            'username'        => (string)($graphUser['username'] ?? ''),
            'first_name'      => (string)($graphUser['first_name'] ?? ''),
            'last_name'       => (string)($graphUser['last_name'] ?? ''),
            'profile_picture' => (string)($graphUser['profile_picture'] ?? ''),
            'email'           => (string)($graphUser['email'] ?? ''),
            'verified_at'     => time(),
        ];

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $cookieDomain = SGDB::config()['socialgem_auth']['cookie_domain'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';

        if ($cookieDomain && strpos($host, 'socialgem.net') !== false) {
            setcookie('user_id', $accessToken, [
                'expires'  => time() + 86400 * 30,
                'path'     => '/',
                'domain'   => $cookieDomain,
                'secure'   => $isHttps,
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
        }

        return self::syncAdAccount($_SESSION['sg_user']);
    }

    /**
     * Auto-provision or sync the user's ad_accounts record from SocialGem profile.
     */
    public static function syncAdAccount(array $user): ?array
    {
        $conn = SGDB::tryConn();
        if (!$conn || !SGDB::tableExists('ad_accounts')) {
            return null;
        }

        $uid = (string)$user['user_id'];
        $username = (string)($user['username'] ?? '');
        $displayName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        if ($displayName === '') {
            $displayName = $username !== '' ? $username : ('User ' . $uid);
        }
        $avatar = (string)($user['profile_picture'] ?? '');
        $email = (string)($user['email'] ?? '');

        $adminIds = SGDB::config()['admin_user_ids'] ?? [];
        $defaultRole = in_array($uid, $adminIds, true) ? 'admin' : 'advertiser';

        $stmt = $conn->prepare("SELECT * FROM ad_accounts WHERE user_socialgem_id = ? LIMIT 1");
        $stmt->bind_param('s', $uid);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existing) {
            $role = in_array($uid, $adminIds, true) ? 'admin' : $existing['role'];
            $upd = $conn->prepare("
                UPDATE ad_accounts
                SET username = IF(? <> '', ?, username),
                    display_name = IF(? <> '', ?, display_name),
                    avatar_url = IF(? <> '', ?, avatar_url),
                    contact_email = IF(contact_email IS NULL OR contact_email = '', ?, contact_email),
                    role = ?
                WHERE id = ?
            ");
            $accId = (int)$existing['id'];
            $upd->bind_param('ssssssssi', $username, $username, $displayName, $displayName, $avatar, $avatar, $email, $role, $accId);
            $upd->execute();
            $upd->close();

            $existing['username'] = $username ?: $existing['username'];
            $existing['display_name'] = $displayName ?: $existing['display_name'];
            $existing['avatar_url'] = $avatar ?: $existing['avatar_url'];
            $existing['role'] = $role;
            return $existing;
        }

        // First advertiser account created on a fresh install can be promoted via SQL or SG_ADS_ADMIN_IDS
        $ins = $conn->prepare("
            INSERT INTO ad_accounts (user_socialgem_id, username, display_name, contact_email, avatar_url, role, status)
            VALUES (?, ?, ?, ?, ?, ?, 'active')
        ");
        $ins->bind_param('ssssss', $uid, $username, $displayName, $email, $avatar, $defaultRole);
        $ins->execute();
        $newId = (int)$ins->insert_id;
        $ins->close();

        // Welcome notification
        if ($newId > 0 && SGDB::tableExists('ad_notifications')) {
            $title = 'Welcome to SocialGem Ads';
            $msg = 'Your ad account is ready. Use promo code WELCOME25 in Billing for $25 starter credit, or launch your first campaign now.';
            $link = 'billing.php';
            $nStmt = $conn->prepare("INSERT INTO ad_notifications (account_id, title, message, type, link_url) VALUES (?, ?, ?, 'info', ?)");
            $nStmt->bind_param('isss', $newId, $title, $msg, $link);
            $nStmt->execute();
            $nStmt->close();
        }

        $fetch = $conn->prepare("SELECT * FROM ad_accounts WHERE id = ? LIMIT 1");
        $fetch->bind_param('i', $newId);
        $fetch->execute();
        $row = $fetch->get_result()->fetch_assoc();
        $fetch->close();

        return $row ?: null;
    }

    /**
     * Get the currently logged-in SocialGem user & ad account (validating cookie SSO if needed).
     */
    public static function currentAccount(): ?array
    {
        if (!empty($_SESSION['sg_user']['user_id'])) {
            $conn = SGDB::tryConn();
            if ($conn && SGDB::tableExists('ad_accounts')) {
                $uid = (string)$_SESSION['sg_user']['user_id'];
                $stmt = $conn->prepare("SELECT * FROM ad_accounts WHERE user_socialgem_id = ? LIMIT 1");
                $stmt->bind_param('s', $uid);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    $adminIds = SGDB::config()['admin_user_ids'] ?? [];
                    if (in_array($uid, $adminIds, true)) {
                        $row['role'] = 'admin';
                    }
                    return $row;
                }
            }
            return self::syncAdAccount($_SESSION['sg_user']);
        }

        // Seamless SSO from existing .socialgem.net cookie
        $token = self::extractAccessToken();
        if ($token) {
            $graphUser = self::verifyWithGraph($token);
            if ($graphUser) {
                return self::establishSession($token, $graphUser);
            }
        }

        return null;
    }

    public static function isLoggedIn(): bool
    {
        return self::currentAccount() !== null;
    }

    public static function isAdmin(?array $account = null): bool
    {
        $acc = $account ?? self::currentAccount();
        if (!$acc) return false;
        if (($acc['role'] ?? '') === 'admin') return true;
        $adminIds = SGDB::config()['admin_user_ids'] ?? [];
        return in_array((string)($acc['user_socialgem_id'] ?? ''), $adminIds, true);
    }

    public static function requireAuthPage(string $redirectTo = 'login.php'): array
    {
        $acc = self::currentAccount();
        if (!$acc) {
            $next = urlencode($_SERVER['REQUEST_URI'] ?? 'dashboard.php');
            header("Location: {$redirectTo}?next={$next}");
            exit();
        }
        return $acc;
    }

    public static function requireAuthJson(): array
    {
        $acc = self::currentAccount();
        if (!$acc) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Authentication required. Please sign in.'], 401);
        }
        if (($acc['status'] ?? 'active') === 'suspended') {
            SGDB::jsonResponse(['success' => false, 'error' => 'Your advertiser account is currently suspended.'], 403);
        }
        return $acc;
    }

    public static function requireAdminPage(string $redirectTo = '../login.php'): array
    {
        $acc = self::requireAuthPage($redirectTo);
        if (!self::isAdmin($acc)) {
            http_response_code(403);
            echo '<!DOCTYPE html><html><head><title>Access Denied</title><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="font-family:Inter,sans-serif;background:#FAF9F6;color:#141312;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;text-align:center;"><div><h1 style="font-weight:300;font-size:40px;margin:0 0 12px;">403 / Admin Only</h1><p style="color:#71717A;margin:0 0 24px;">Your account (' . SGDB::e($acc['user_socialgem_id']) . ') does not have administrator access.</p><a href="../dashboard.php" style="display:inline-block;padding:12px 24px;background:#141312;color:#fff;border-radius:999px;text-decoration:none;font-size:13px;font-weight:600;">Return to Dashboard</a></div></body></html>';
            exit();
        }
        return $acc;
    }

    public static function requireAdminJson(): array
    {
        $acc = self::requireAuthJson();
        if (!self::isAdmin($acc)) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Administrator privileges required.'], 403);
        }
        return $acc;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();

        $cookieDomain = SGDB::config()['socialgem_auth']['cookie_domain'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($cookieDomain && strpos($host, 'socialgem.net') !== false) {
            setcookie('user_id', '', time() - 42000, '/', $cookieDomain);
        }
    }
}
