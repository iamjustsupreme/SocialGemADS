<?php
/**
 * SocialGem Ads Platform — Workspace Enterprise API
 * Handles: Team Seats (RBAC), Advertiser Webhooks, Conversion Pixels,
 * Custom Retargeting Audiences, and Support / Appeal Tickets.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/WebhookDispatcher.php';

$account = SGAuth::requireAuthJson();
$conn = SGDB::conn();
$accountId = (int)$account['id'];
$isAdmin = SGAuth::isAdmin($account);

$input = SGDB::readJsonInput();
$action = strtolower(trim((string)($_GET['action'] ?? ($input['action'] ?? 'overview'))));

if ($action === 'overview') {
    $team = SGDB::tableExists('ad_team_members') ? $conn->query("SELECT * FROM ad_team_members WHERE account_id = $accountId ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC) : [];
    $webhooks = SGDB::tableExists('ad_webhooks') ? $conn->query("SELECT * FROM ad_webhooks WHERE account_id = $accountId ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC) : [];
    $pixels = $conn->query("SELECT * FROM ad_conversion_pixels WHERE account_id = $accountId ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
    $audiences = SGDB::tableExists('ad_custom_audiences') ? $conn->query("SELECT * FROM ad_custom_audiences WHERE account_id = $accountId ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC) : [];
    $convCount = SGDB::tableExists('ad_conversions') ? (int)($conn->query("SELECT COUNT(*) c FROM ad_conversions WHERE account_id = $accountId")->fetch_assoc()['c'] ?? 0) : 0;

    SGDB::jsonResponse([
        'success'     => true,
        'team'        => $team,
        'webhooks'    => $webhooks,
        'pixels'      => $pixels,
        'audiences'   => $audiences,
        'conversions' => $convCount,
    ]);
}

if ($action === 'list_tickets') {
    $where = ($isAdmin && ($_GET['scope'] ?? '') === 'all') ? "1=1" : "t.account_id = $accountId";
    $tickets = $conn->query("
        SELECT t.*, acc.username, acc.display_name,
               (SELECT COUNT(*) FROM ad_ticket_messages m WHERE m.ticket_id = t.id) AS msg_count
        FROM ad_support_tickets t
        INNER JOIN ad_accounts acc ON acc.id = t.account_id
        WHERE $where
        ORDER BY FIELD(t.status,'open','awaiting_user','resolved','closed'), t.updated_at DESC
        LIMIT 80
    ")->fetch_all(MYSQLI_ASSOC);
    SGDB::jsonResponse(['success' => true, 'tickets' => $tickets]);
}

if ($action === 'ticket_messages') {
    $tid = (int)($_GET['ticket_id'] ?? 0);
    $t = $conn->query("SELECT * FROM ad_support_tickets WHERE id = $tid " . ($isAdmin ? '' : "AND account_id = $accountId") . " LIMIT 1")->fetch_assoc();
    if (!$t) SGDB::jsonResponse(['success' => false, 'error' => 'Ticket not found'], 404);
    $msgs = $conn->query("SELECT * FROM ad_ticket_messages WHERE ticket_id = $tid ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
    SGDB::jsonResponse(['success' => true, 'ticket' => $t, 'messages' => $msgs]);
}

SGAuth::requireCsrfJson();

// Team Invite / Revoke
if ($action === 'invite_member') {
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $role  = in_array($input['role'] ?? '', ['manager','billing','viewer'], true) ? $input['role'] : 'viewer';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) SGDB::jsonResponse(['success' => false, 'error' => 'Valid email required.'], 422);
    $tok = bin2hex(random_bytes(16));
    $by = (string)($account['username'] ?: $account['user_socialgem_id']);
    $stmt = $conn->prepare("INSERT INTO ad_team_members (account_id, member_email, role, status, invite_token, invited_by) VALUES (?, ?, ?, 'invited', ?, ?) ON DUPLICATE KEY UPDATE role=VALUES(role), status='invited'");
    $stmt->bind_param('issss', $accountId, $email, $role, $tok, $by);
    $stmt->execute();
    $stmt->close();
    SGDB::jsonResponse(['success' => true, 'message' => "Invitation sent to {$email} ({$role})."]);
}

if ($action === 'revoke_member') {
    $mid = (int)($input['member_id'] ?? 0);
    $conn->query("UPDATE ad_team_members SET status = 'revoked' WHERE id = $mid AND account_id = $accountId");
    SGDB::jsonResponse(['success' => true]);
}

// Webhooks CRUD + Test
if ($action === 'create_webhook') {
    $name = trim((string)($input['name'] ?? 'Webhook'));
    $url  = trim((string)($input['target_url'] ?? ''));
    $events = (array)($input['events'] ?? ['*']);
    if (!filter_var($url, FILTER_VALIDATE_URL)) SGDB::jsonResponse(['success' => false, 'error' => 'Valid HTTPS URL required.'], 422);
    $secret = 'whsec_' . bin2hex(random_bytes(16));
    $evJson = json_encode(array_values($events));
    $stmt = $conn->prepare("INSERT INTO ad_webhooks (account_id, name, target_url, signing_secret, events_json) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('issss', $accountId, $name, $url, $secret, $evJson);
    $stmt->execute();
    $stmt->close();
    SGDB::jsonResponse(['success' => true, 'signing_secret' => $secret, 'message' => 'Webhook registered!']);
}

if ($action === 'test_webhook') {
    $sent = WebhookDispatcher::dispatch($accountId, 'webhook.test', ['message' => 'Test ping from SocialGem Ads — your webhook is live!']);
    SGDB::jsonResponse(['success' => true, 'delivered' => $sent, 'message' => $sent > 0 ? 'Test payload delivered (2xx)!' : 'Test fired — check endpoint response.']);
}

if ($action === 'delete_webhook') {
    $wid = (int)($input['webhook_id'] ?? 0);
    $conn->query("DELETE FROM ad_webhooks WHERE id = $wid AND account_id = $accountId");
    SGDB::jsonResponse(['success' => true]);
}

// Conversion Pixels & Custom Audiences
if ($action === 'create_pixel') {
    $name = trim((string)($input['name'] ?? 'Main Website Pixel'));
    $domain = trim((string)($input['domain'] ?? ''));
    $token = 'sgpx_' . bin2hex(random_bytes(10));
    $stmt = $conn->prepare("INSERT INTO ad_conversion_pixels (account_id, name, pixel_token, domain) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('isss', $accountId, $name, $token, $domain);
    $stmt->execute();
    $stmt->close();
    SGDB::jsonResponse(['success' => true, 'pixel_token' => $token, 'message' => 'Conversion pixel created!']);
}

if ($action === 'create_audience') {
    $name = trim((string)($input['name'] ?? 'Website Visitors (30d)'));
    $type = in_array($input['audience_type'] ?? '', ['website_visitors','ad_clickers','journal_readers'], true) ? $input['audience_type'] : 'website_visitors';
    $pixTok = trim((string)($input['pixel_token'] ?? ''));
    $days = max(7, min(180, (int)($input['lookback_days'] ?? 30)));
    $stmt = $conn->prepare("INSERT INTO ad_custom_audiences (account_id, name, audience_type, pixel_token, lookback_days) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('isssi', $accountId, $name, $type, $pixTok, $days);
    $stmt->execute();
    $stmt->close();
    SGDB::jsonResponse(['success' => true, 'message' => 'Retargeting audience created!']);
}

// Support & Appeal Tickets
if ($action === 'create_ticket') {
    $cat = in_array($input['category'] ?? '', ['ad_appeal','site_appeal','fraud_appeal','billing','payout','technical','other'], true) ? $input['category'] : 'other';
    $subject = trim((string)($input['subject'] ?? ''));
    $ref = substr(trim((string)($input['entity_ref'] ?? '')), 0, 80);
    $msg = trim((string)($input['message'] ?? ''));
    if ($subject === '' || $msg === '') SGDB::jsonResponse(['success' => false, 'error' => 'Subject and message are required.'], 422);

    $stmt = $conn->prepare("INSERT INTO ad_support_tickets (account_id, category, subject, entity_ref, status) VALUES (?, ?, ?, ?, 'open')");
    $stmt->bind_param('isss', $accountId, $cat, $subject, $ref);
    $stmt->execute();
    $tid = (int)$stmt->insert_id;
    $stmt->close();

    $sender = (string)($account['display_name'] ?: $account['username'] ?: 'User');
    $mStmt = $conn->prepare("INSERT INTO ad_ticket_messages (ticket_id, sender_role, sender_name, message) VALUES (?, 'user', ?, ?)");
    $mStmt->bind_param('iss', $tid, $sender, $msg);
    $mStmt->execute();
    $mStmt->close();

    SGDB::jsonResponse(['success' => true, 'ticket_id' => $tid, 'message' => 'Ticket #' . $tid . ' opened. Our team will respond shortly.'], 201);
}

if ($action === 'reply_ticket') {
    $tid = (int)($input['ticket_id'] ?? 0);
    $msg = trim((string)($input['message'] ?? ''));
    $newStatus = trim((string)($input['status'] ?? ''));
    if ($tid <= 0 || $msg === '') SGDB::jsonResponse(['success' => false, 'error' => 'Message is required.'], 422);

    $t = $conn->query("SELECT * FROM ad_support_tickets WHERE id = $tid " . ($isAdmin ? '' : "AND account_id = $accountId") . " LIMIT 1")->fetch_assoc();
    if (!$t) SGDB::jsonResponse(['success' => false, 'error' => 'Ticket not found.'], 404);

    $role = ($isAdmin && (int)$t['account_id'] !== $accountId) ? 'admin' : 'user';
    $sender = $role === 'admin' ? 'SocialGem Trust Team' : (string)($account['display_name'] ?: $account['username']);
    $mStmt = $conn->prepare("INSERT INTO ad_ticket_messages (ticket_id, sender_role, sender_name, message) VALUES (?, ?, ?, ?)");
    $mStmt->bind_param('isss', $tid, $role, $sender, $msg);
    $mStmt->execute();
    $mStmt->close();

    $st = in_array($newStatus, ['open','awaiting_user','resolved','closed'], true) ? $newStatus : ($role === 'admin' ? 'awaiting_user' : 'open');
    $conn->query("UPDATE ad_support_tickets SET status = '$st' WHERE id = $tid");
    SGDB::jsonResponse(['success' => true, 'status' => $st]);
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported workspace action'], 400);
