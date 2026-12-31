<?php
/**
 * SocialGem Ads Platform — Power Tools API
 * Automated Rules, Bulk CSV Campaign Import, Templates, DCO Assets,
 * Direct Tidings Sponsorship Booking, Scheduled Reports, Refunds, Referrals & 2FA TOTP.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/Totp.php';
require_once dirname(__DIR__) . '/includes/ModerationAI.php';

$account = SGAuth::requireAuthJson();
$conn = SGDB::conn();
$accountId = (int)$account['id'];
$input = SGDB::readJsonInput();
$action = strtolower(trim((string)($_GET['action'] ?? ($input['action'] ?? 'overview'))));

// Ensure referral code exists on account
if (empty($account['referral_code'])) {
    $refCode = 'SG' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    @$conn->query("UPDATE ad_accounts SET referral_code = '$refCode' WHERE id = $accountId AND referral_code IS NULL");
    $account['referral_code'] = $refCode;
}

if ($action === 'overview') {
    $rules = SGDB::tableExists('ad_automated_rules') ? $conn->query("SELECT * FROM ad_automated_rules WHERE account_id = $accountId ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC) : [];
    $bookings = SGDB::tableExists('ad_sponsorship_bookings') ? $conn->query("SELECT * FROM ad_sponsorship_bookings WHERE account_id = $accountId ORDER BY booking_date DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC) : [];
    $takenDates = SGDB::tableExists('ad_sponsorship_bookings') ? $conn->query("SELECT booking_date FROM ad_sponsorship_bookings WHERE status IN ('pending','confirmed') AND booking_date >= CURDATE()")->fetch_all(MYSQLI_ASSOC) : [];
    $reports = SGDB::tableExists('ad_scheduled_reports') ? $conn->query("SELECT * FROM ad_scheduled_reports WHERE account_id = $accountId ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC) : [];
    $refunds = SGDB::tableExists('ad_refund_requests') ? $conn->query("SELECT * FROM ad_refund_requests WHERE account_id = $accountId ORDER BY id DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC) : [];
    $refStats = SGDB::tableExists('ad_referrals') ? $conn->query("SELECT COUNT(*) cnt, COALESCE(SUM(total_bonus_earned_usd),0) earned FROM ad_referrals WHERE referrer_account_id = $accountId")->fetch_assoc() : ['cnt'=>0,'earned'=>0];
    $dco = SGDB::tableExists('ad_dco_assets') ? $conn->query("SELECT d.*, c.name AS campaign_name FROM ad_dco_assets d INNER JOIN ad_campaigns c ON c.id = d.campaign_id WHERE d.account_id = $accountId ORDER BY d.id DESC LIMIT 40")->fetch_all(MYSQLI_ASSOC) : [];

    SGDB::jsonResponse([
        'success'         => true,
        'referral_code'   => $account['referral_code'],
        'referral_stats'  => $refStats,
        'totp_enabled'    => (bool)($account['totp_enabled'] ?? 0),
        'takeover_price'  => (float)SGDB::setting('tidings_takeover_price_usd', 150.0),
        'rules'           => $rules,
        'bookings'        => $bookings,
        'taken_dates'     => array_column($takenDates, 'booking_date'),
        'reports'         => $reports,
        'refunds'         => $refunds,
        'dco_assets'      => $dco,
    ]);
}

SGAuth::requireCsrfJson();

// 1. Automated Rules CRUD
if ($action === 'create_rule') {
    $name = trim((string)($input['name'] ?? 'Auto Rule'));
    $metric = in_array($input['metric'] ?? '', ['ctr_pct','spend_usd','cpc_usd','impressions'], true) ? $input['metric'] : 'ctr_pct';
    $op = ($input['operator'] ?? 'lt') === 'gt' ? 'gt' : 'lt';
    $thresh = (float)($input['threshold_value'] ?? 0.5);
    $minImp = max(50, (int)($input['min_impressions'] ?? 500));
    $act = in_array($input['action_type'] ?? '', ['pause_campaign','increase_bid_15pct','decrease_bid_15pct','notify_only'], true) ? $input['action_type'] : 'pause_campaign';
    $cid = !empty($input['campaign_id']) ? (int)$input['campaign_id'] : null;

    $st = $conn->prepare("INSERT INTO ad_automated_rules (account_id, name, campaign_id, metric, operator, threshold_value, min_impressions, action_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $st->bind_param('isissdis', $accountId, $name, $cid, $metric, $op, $thresh, $minImp, $act);
    $st->execute();
    $st->close();
    SGDB::jsonResponse(['success' => true, 'message' => 'Automated rule activated!']);
}

if ($action === 'delete_rule') {
    $rid = (int)($input['rule_id'] ?? 0);
    $conn->query("DELETE FROM ad_automated_rules WHERE id = $rid AND account_id = $accountId");
    SGDB::jsonResponse(['success' => true]);
}

// 2. Bulk CSV Campaign Uploader (Columns: name,objective,daily_budget,billing_model,bid,format,headline,body,cta_url)
if ($action === 'bulk_csv') {
    $csv = trim((string)($input['csv_text'] ?? ''));
    if ($csv === '') SGDB::jsonResponse(['success' => false, 'error' => 'Paste CSV rows first.'], 422);
    $lines = preg_split('/\r\n|\r|\n/', $csv);
    $created = 0;
    foreach ($lines as $idx => $line) {
        $line = trim($line);
        if ($line === '') continue;
        $cols = str_getcsv($line);
        if ($idx === 0 && strtolower(trim($cols[0] ?? '')) === 'name') continue; // skip header
        if (count($cols) < 9) continue;

        $name = trim($cols[0]);
        $obj = in_array(strtolower(trim($cols[1])), ['traffic','awareness','engagement','journal_follows'], true) ? strtolower(trim($cols[1])) : 'traffic';
        $budget = max(5.0, (float)$cols[2]);
        $model = strtolower(trim($cols[3])) === 'cpm' ? 'cpm' : 'cpc';
        $bid = max(0.08, (float)$cols[4]);
        $fmt = strtolower(trim($cols[5])) === 'interstitial' ? 'interstitial' : 'story_ad';
        $hl = trim($cols[6]);
        $bd = trim($cols[7]);
        $url = trim($cols[8]);
        if ($name === '' || $hl === '' || !filter_var($url, FILTER_VALIDATE_URL)) continue;

        $ai = ModerationAI::evaluate($hl, $bd, $url);
        $revStatus = $ai['auto_reject'] ? 'rejected' : 'pending';
        $campStatus = $ai['auto_reject'] ? 'rejected' : 'pending_review';
        $aiScore = $ai['score'];
        $aiFlags = implode(',', $ai['flags']);

        $cSt = $conn->prepare("INSERT INTO ad_campaigns (account_id, name, objective, status, budget_type, daily_budget_usd) VALUES (?, ?, ?, ?, 'daily', ?)");
        $cSt->bind_param('isssd', $accountId, $name, $obj, $campStatus, $budget);
        $cSt->execute();
        $cid = (int)$cSt->insert_id;
        $cSt->close();

        $sn = $name . ' — Set 1';
        $pJson = json_encode(['tidings', 'socialgem_app', 'publisher_network']);
        $sSt = $conn->prepare("INSERT INTO ad_sets (campaign_id, account_id, name, billing_model, bid_amount_usd, placements_json) VALUES (?, ?, ?, ?, ?, ?)");
        $sSt->bind_param('iissds', $cid, $accountId, $sn, $model, $bid, $pJson);
        $sSt->execute();
        $sid = (int)$sSt->insert_id;
        $sSt->close();

        $bn = $account['business_name'] ?: ($account['display_name'] ?: 'Sponsor');
        $bh = $account['username'] ?: 'sponsor';
        $du = parse_url($url, PHP_URL_HOST) ?: 'socialgem.net';
        $crSt = $conn->prepare("INSERT INTO ad_creatives (ad_set_id, campaign_id, account_id, format, headline, body, cta_text, cta_url, display_url, brand_name, brand_handle, review_status, ai_moderation_score, ai_moderation_flags) VALUES (?, ?, ?, ?, ?, ?, 'Learn More', ?, ?, ?, ?, ?, ?, ?)");
        $crSt->bind_param('iiissssssssds', $sid, $cid, $accountId, $fmt, $hl, $bd, $url, $du, $bn, $bh, $revStatus, $aiScore, $aiFlags);
        $crSt->execute();
        $crSt->close();
        $created++;
    }
    SGDB::jsonResponse(['success' => true, 'created' => $created, 'message' => "Imported {$created} campaign(s) successfully!"]);
}

// 3. DCO Asset Add
if ($action === 'add_dco') {
    $cid = (int)($input['campaign_id'] ?? 0);
    $type = in_array($input['asset_type'] ?? '', ['headline','body','image','cta'], true) ? $input['asset_type'] : 'headline';
    $val = trim((string)($input['asset_value'] ?? ''));
    if ($cid <= 0 || $val === '') SGDB::jsonResponse(['success' => false, 'error' => 'Campaign and asset value required.'], 422);
    $st = $conn->prepare("INSERT INTO ad_dco_assets (campaign_id, account_id, asset_type, asset_value) VALUES (?, ?, ?, ?)");
    $st->bind_param('iiss', $cid, $accountId, $type, $val);
    $st->execute();
    $st->close();
    SGDB::jsonResponse(['success' => true, 'message' => 'DCO asset added to rotation!']);
}

// 4. Direct Tidings Sponsorship Booking
if ($action === 'book_sponsorship') {
    $date = trim((string)($input['booking_date'] ?? ''));
    $slot = ($input['slot_type'] ?? '') === 'socialgem_homepage_spotlight' ? 'socialgem_homepage_spotlight' : 'tidings_newsletter_takeover';
    $hl = trim((string)($input['headline'] ?? ''));
    $bd = trim((string)($input['body'] ?? ''));
    $url = trim((string)($input['cta_url'] ?? ''));
    $price = (float)SGDB::setting('tidings_takeover_price_usd', 150.0);

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < gmdate('Y-m-d')) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Pick a valid future date.'], 422);
    }
    if ($hl === '' || $bd === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Headline, body, and valid URL required.'], 422);
    }
    if ((float)$account['wallet_balance_usd'] < $price) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Insufficient wallet balance ($' . number_format($price, 2) . ' required).'], 400);
    }

    $st = $conn->prepare("INSERT INTO ad_sponsorship_bookings (account_id, booking_date, slot_type, price_usd, headline, body, cta_url, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')");
    $st->bind_param('issdsss', $accountId, $date, $slot, $price, $hl, $bd, $url);
    if (!$st->execute()) {
        SGDB::jsonResponse(['success' => false, 'error' => 'That date is already booked! Pick another day.'], 409);
    }
    $st->close();
    SGDB::jsonResponse(['success' => true, 'message' => "Sponsorship reserved for {$date}! Admin will confirm shortly."], 201);
}

// 5. Scheduled Automated Email Reports
if ($action === 'schedule_report') {
    $email = trim((string)($input['recipient_email'] ?? ($account['contact_email'] ?? '')));
    $freq = ($input['frequency'] ?? 'weekly') === 'monthly' ? 'monthly' : 'weekly';
    $scope = in_array($input['report_scope'] ?? '', ['advertiser','publisher','both'], true) ? $input['report_scope'] : 'advertiser';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) SGDB::jsonResponse(['success' => false, 'error' => 'Valid email required.'], 422);
    $st = $conn->prepare("INSERT INTO ad_scheduled_reports (account_id, recipient_email, frequency, report_scope) VALUES (?, ?, ?, ?)");
    $st->bind_param('isss', $accountId, $email, $freq, $scope);
    $st->execute();
    $st->close();
    SGDB::jsonResponse(['success' => true, 'message' => ucfirst($freq) . ' email report scheduled!']);
}

// 6. Self-Serve Refund Request
if ($action === 'request_refund') {
    $amt = round((float)($input['amount_usd'] ?? 0), 2);
    $reason = trim((string)($input['reason'] ?? ''));
    $bal = (float)$account['wallet_balance_usd'];
    if ($amt <= 0 || $amt > $bal) SGDB::jsonResponse(['success' => false, 'error' => 'Refund amount must be between $1 and your available balance ($' . number_format($bal, 2) . ').'], 422);
    if ($reason === '') SGDB::jsonResponse(['success' => false, 'error' => 'Please enter a reason for your refund request.'], 422);
    $cn = 'SG-CN-' . strtoupper(bin2hex(random_bytes(3)));
    $st = $conn->prepare("INSERT INTO ad_refund_requests (account_id, amount_usd, reason, status, credit_note_number) VALUES (?, ?, ?, 'pending', ?)");
    $st->bind_param('idss', $accountId, $amt, $reason, $cn);
    $st->execute();
    $st->close();
    SGDB::jsonResponse(['success' => true, 'message' => 'Refund request submitted! Credit Note #' . $cn . ' generated.']);
}

// 7. 2FA TOTP Setup & Verification
if ($action === 'totp_init') {
    $secret = SGTotp::generateSecret();
    $st = $conn->prepare("UPDATE ad_accounts SET totp_secret = ? WHERE id = ?");
    $st->bind_param('si', $secret, $accountId);
    $st->execute();
    $st->close();
    $uri = SGTotp::getOtpAuthUri($account['username'] ?: $account['user_socialgem_id'], $secret);
    SGDB::jsonResponse(['success' => true, 'secret' => $secret, 'otpauth_uri' => $uri]);
}

if ($action === 'totp_enable') {
    $code = trim((string)($input['code'] ?? ''));
    $secret = (string)($account['totp_secret'] ?? '');
    if ($secret === '' || !SGTotp::verify($secret, $code)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Invalid 6-digit authenticator code. Try again.'], 422);
    }
    $conn->query("UPDATE ad_accounts SET totp_enabled = 1 WHERE id = $accountId");
    SGDB::jsonResponse(['success' => true, 'message' => 'Two-Factor Authentication (2FA) enabled!']);
}

if ($action === 'totp_disable') {
    $conn->query("UPDATE ad_accounts SET totp_enabled = 0, totp_secret = NULL WHERE id = $accountId");
    SGDB::jsonResponse(['success' => true, 'message' => '2FA disabled.']);
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported power action.'], 400);
