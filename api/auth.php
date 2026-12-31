<?php
/**
 * SocialGem Ads Platform — Auth Proxy API
 * Mirrors UniversalOnboardingScreen.tsx unified email-or-username flow:
 * actions: identify | check_username | login | signup | logout | me
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/Security.php';

header('Content-Type: application/json; charset=utf-8');
SGSecurity::enforceRateLimit('auth', 30, 60);

$input = SGDB::readJsonInput();
$action = strtolower(trim((string)($_GET['action'] ?? ($input['action'] ?? ''))));
$cfg = SGDB::config()['socialgem_auth'];

function httpGetJson(string $url): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !$raw) return null;
    $d = json_decode($raw, true);
    return is_array($d) ? $d : null;
}

function httpPostFormJson(string $url, array $fields): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ],
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = $raw ? json_decode($raw, true) : null;
    return ['code' => $code, 'data' => is_array($data) ? $data : []];
}

if ($action === 'me') {
    $acc = SGAuth::currentAccount();
    if (!$acc) SGDB::jsonResponse(['success' => false, 'authenticated' => false], 401);
    SGDB::jsonResponse(['success' => true, 'authenticated' => true, 'account' => $acc, 'is_admin' => SGAuth::isAdmin($acc)]);
}

if ($action === 'logout') {
    SGAuth::logout();
    SGDB::jsonResponse(['success' => true]);
}

if ($action === 'check_username') {
    $u = trim((string)($_GET['username'] ?? ($input['username'] ?? '')));
    if ($u === '' || !preg_match('/^[a-zA-Z0-9_]{3,30}$/', $u)) {
        SGDB::jsonResponse(['success' => true, 'available' => false, 'message' => '3–30 letters, numbers, or _ only']);
    }
    $res = httpGetJson($cfg['username_check_api'] . '?username=' . urlencode($u));
    if ($res === null) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Could not check username right now'], 502);
    }
    SGDB::jsonResponse([
        'success'   => true,
        'available' => !empty($res['available']),
        'message'   => $res['message'] ?? (!empty($res['available']) ? "@{$u} is available" : 'Username is taken'),
    ]);
}

if ($action === 'identify') {
    $raw = trim((string)($input['identifier'] ?? ($_GET['identifier'] ?? '')));
    if (str_starts_with($raw, '@') && substr_count($raw, '@') === 1 && strpos($raw, '.') === false) {
        $raw = substr($raw, 1);
    }
    if ($raw === '') {
        SGDB::jsonResponse(['success' => false, 'error' => 'Enter your email or username.'], 422);
    }
    $isEmail = strpos($raw, '@') !== false;
    if ($isEmail && !filter_var($raw, FILTER_VALIDATE_EMAIL)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Enter a valid email address.'], 422);
    }
    if (!$isEmail && !preg_match('/^[a-zA-Z0-9_]{3,30}$/', $raw)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Username must be 3–30 letters, numbers, or _.'], 422);
    }

    $exists = null;
    if (!$isEmail) {
        $uRes = httpGetJson($cfg['username_check_api'] . '?username=' . urlencode($raw));
        if (isset($uRes['available'])) $exists = !$uRes['available'];
    }
    if ($exists === null) {
        $eRes = httpGetJson($cfg['email_check_api'] . '?identifier=' . urlencode($raw));
        if ($eRes !== null) {
            if (isset($eRes['exists'])) $exists = (bool)$eRes['exists'];
            elseif (isset($eRes['registered'])) $exists = (bool)$eRes['registered'];
            elseif (isset($eRes['taken'])) $exists = (bool)$eRes['taken'];
            elseif (isset($eRes['available'])) $exists = !$eRes['available'];
        }
    }

    SGDB::jsonResponse([
        'success'    => true,
        'identifier' => $raw,
        'is_email'   => $isEmail,
        'exists'     => $exists,
        'next_step'  => ($exists === true) ? 'login' : 'signup',
    ]);
}

if ($action === 'login') {
    $identifier = trim((string)($input['username'] ?? ($input['identifier'] ?? '')));
    $password = (string)($input['password'] ?? '');
    if (str_starts_with($identifier, '@') && substr_count($identifier, '@') === 1 && strpos($identifier, '.') === false) {
        $identifier = substr($identifier, 1);
    }
    if ($identifier === '' || $password === '') {
        SGDB::jsonResponse(['success' => false, 'error' => 'Enter your username/email and password.'], 422);
    }

    $resp = httpPostFormJson($cfg['login_api'], [
        'username' => $identifier,
        'password' => $password,
    ]);
    $data = $resp['data'];

    if ($resp['code'] === 200 && (int)($data['api_status'] ?? 0) === 200 && !empty($data['access_token'])) {
        $token = (string)$data['access_token'];
        $graphUser = SGAuth::verifyWithGraph($token) ?: [
            'user_id'         => (string)($data['user_id'] ?? ''),
            'username'        => $identifier,
            'first_name'      => '',
            'last_name'       => '',
            'profile_picture' => '',
        ];
        $acc = SGAuth::establishSession($token, $graphUser);
        SGDB::jsonResponse([
            'success'  => true,
            'account'  => $acc,
            'redirect' => 'dashboard.php',
        ]);
    }

    SGDB::jsonResponse([
        'success' => false,
        'error'   => 'Incorrect password or account not found. Try again or reset your password.',
    ], 401);
}

if ($action === 'signup') {
    $email = trim((string)($input['email'] ?? ''));
    $username = preg_replace('/\s+/', '', trim((string)($input['username'] ?? '')));
    $password = (string)($input['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Please enter a valid email address.'], 422);
    }
    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Username must be 3–30 letters, numbers, or _.'], 422);
    }
    if (strlen($password) < 6) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Password must be at least 6 characters.'], 422);
    }

    $resp = httpPostFormJson($cfg['signup_api'], [
        'email'            => $email,
        'username'         => $username,
        'password'         => $password,
        'confirm_password' => $password,
    ]);
    $data = $resp['data'];

    if ($resp['code'] === 200 && (int)($data['api_status'] ?? 0) === 200 && !empty($data['access_token'])) {
        $token = (string)$data['access_token'];
        $graphUser = SGAuth::verifyWithGraph($token) ?: [
            'user_id'         => (string)($data['user_id'] ?? ''),
            'username'        => $username,
            'email'           => $email,
            'first_name'      => '',
            'last_name'       => '',
            'profile_picture' => '',
        ];
        $acc = SGAuth::establishSession($token, $graphUser);
        SGDB::jsonResponse([
            'success'  => true,
            'account'  => $acc,
            'redirect' => 'dashboard.php',
        ]);
    }

    $errText = $data['errors']['error_text'] ?? ($data['error_message'] ?? 'Could not create account.');
    SGDB::jsonResponse(['success' => false, 'error' => $errText], 400);
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported auth action'], 400);
