<?php
/**
 * SocialGem Ads Platform — Admin Command Center API (v2)
 * Controls: Ad Approvals, Publisher Site Approvals (AdSense-style preset reasons),
 * Publisher Payouts, Fraud Flags & Auto-Restrictions, Stripe/Paystack Keys, Toggles, Promos.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/Mailer.php';
require_once dirname(__DIR__) . '/includes/WebhookDispatcher.php';
require_once dirname(__DIR__) . '/includes/PayoutDisburser.php';
require_once dirname(__DIR__) . '/includes/Updater.php';

$admin = SGAuth::requireAdminJson();
$conn = SGDB::conn();
$adminUid = (string)$admin['user_socialgem_id'];

$input = SGDB::readJsonInput();
$action = strtolower(trim((string)($_GET['action'] ?? ($input['action'] ?? 'overview'))));

function logAdminAction(mysqli $conn, string $adminUid, string $type, string $entityId, string $action, string $note = '', $after = null): void
{
    $afterJson = $after !== null ? json_encode($after) : null;
    $stmt = $conn->prepare("INSERT INTO ad_review_logs (admin_socialgem_id, entity_type, entity_id, action, note, after_json) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('ssssss', $adminUid, $type, $entityId, $action, $note, $afterJson);
    $stmt->execute();
    $stmt->close();
}

if ($action === 'overview') {
    SGDB::jsonResponse([
        'success' => true,
        'stats'   => [
            'pending_ads'        => (int)($conn->query("SELECT COUNT(*) c FROM ad_creatives WHERE review_status='pending'")->fetch_assoc()['c'] ?? 0),
            'pending_sites'      => (int)($conn->query("SELECT COUNT(*) c FROM ad_publisher_sites WHERE status='pending'")->fetch_assoc()['c'] ?? 0),
            'pending_payouts'    => (int)($conn->query("SELECT COUNT(*) c FROM ad_publisher_payouts WHERE status='pending'")->fetch_assoc()['c'] ?? 0),
            'flagged_entities'   => (int)($conn->query("SELECT (SELECT COUNT(*) FROM ad_accounts WHERE is_flagged=1) + (SELECT COUNT(*) FROM ad_publisher_sites WHERE is_flagged=1) c")->fetch_assoc()['c'] ?? 0),
            'active_campaigns'   => (int)($conn->query("SELECT COUNT(*) c FROM ad_campaigns WHERE status='active'")->fetch_assoc()['c'] ?? 0),
            'total_revenue_usd'  => (float)($conn->query("SELECT COALESCE(SUM(lifetime_spent_usd),0) r FROM ad_accounts")->fetch_assoc()['r'] ?? 0),
        ],
    ]);
}

if ($action === 'updater_check') {
    SGDB::jsonResponse(['success' => true, 'status' => SGUpdater::checkStatus()]);
}

SGAuth::requireCsrfJson();

// 1. Moderate Ad Creative (with optional preset rejection reason)
if ($action === 'review_creative' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $creativeId = (int)($input['creative_id'] ?? 0);
    $decision = strtolower(trim((string)($input['decision'] ?? '')));
    $reasonCode = trim((string)($input['reason_code'] ?? ''));
    $note = trim((string)($input['note'] ?? ''));
    $qualityScore = isset($input['quality_score']) ? max(1.0, min(10.0, (float)$input['quality_score'])) : null;

    if ($creativeId <= 0 || !in_array($decision, ['approved', 'rejected', 'changes_requested'], true)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Invalid creative ID or decision.'], 422);
    }

    $presetMap = SGDB::config()['ad_rejection_reasons'] ?? [];
    if ($reasonCode !== '' && isset($presetMap[$reasonCode])) {
        $note = $presetMap[$reasonCode] . ($note !== '' ? " — {$note}" : '');
    }

    $stmt = $conn->prepare("SELECT c.id, c.campaign_id, c.account_id, c.headline, camp.name AS campaign_name FROM ad_creatives c INNER JOIN ad_campaigns camp ON camp.id = c.campaign_id WHERE c.id = ? LIMIT 1");
    $stmt->bind_param('i', $creativeId);
    $stmt->execute();
    $cr = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$cr) SGDB::jsonResponse(['success' => false, 'error' => 'Creative not found.'], 404);

    if ($qualityScore !== null) {
        $uCr = $conn->prepare("UPDATE ad_creatives SET review_status=?, review_note=?, reviewed_by=?, reviewed_at=NOW(), quality_score=? WHERE id=?");
        $uCr->bind_param('sssdi', $decision, $note, $adminUid, $qualityScore, $creativeId);
    } else {
        $uCr = $conn->prepare("UPDATE ad_creatives SET review_status=?, review_note=?, reviewed_by=?, reviewed_at=NOW() WHERE id=?");
        $uCr->bind_param('sssi', $decision, $note, $adminUid, $creativeId);
    }
    $uCr->execute();
    $uCr->close();

    $campId = (int)$cr['campaign_id'];
    $newCampStatus = ($decision === 'approved') ? 'active' : (($decision === 'rejected') ? 'rejected' : 'paused');
    $conn->query("UPDATE ad_campaigns SET status = '$newCampStatus' WHERE id = $campId");

    $accId = (int)$cr['account_id'];
    $nTitle = $decision === 'approved' ? 'Ad Approved & Live' : ($decision === 'rejected' ? 'Ad Not Approved' : 'Changes Requested');
    $nMsg = "“{$cr['headline']}” ({$cr['campaign_name']}): " . ($note ?: ucfirst(str_replace('_', ' ', $decision)));
    $nType = $decision === 'approved' ? 'success' : ($decision === 'rejected' ? 'error' : 'warning');
    $nStmt = $conn->prepare("INSERT INTO ad_notifications (account_id, title, message, type, link_url) VALUES (?, ?, ?, ?, 'campaigns.php')");
    $nStmt->bind_param('isss', $accId, $nTitle, $nMsg, $nType);
    $nStmt->execute();
    $nStmt->close();

    SGMailer::sendToAccount($accId, $nTitle, $nTitle, '<p>' . SGDB::e($nMsg) . '</p>', 'View Campaigns', 'https://ads.socialgem.net/campaigns', 'ad_review');
    WebhookDispatcher::dispatch($accId, 'creative.' . $decision, ['creative_id' => $creativeId, 'message' => $nMsg]);

    logAdminAction($conn, $adminUid, 'creative', (string)$creativeId, $decision, $note);
    SGDB::jsonResponse(['success' => true, 'creative_id' => $creativeId, 'review_status' => $decision]);
}

// 2. Review Publisher Site (AdSense-style with preset rejection reasons)
if ($action === 'review_site' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $siteId = (int)($input['site_id'] ?? 0);
    $decision = strtolower(trim((string)($input['decision'] ?? '')));
    $reasonCode = trim((string)($input['reason_code'] ?? ''));
    $note = trim((string)($input['note'] ?? ''));

    if ($siteId <= 0 || !in_array($decision, ['approved', 'rejected', 'changes_requested', 'suspended'], true)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Invalid site ID or decision.'], 422);
    }

    $presets = SGDB::config()['publisher_rejection_reasons'] ?? [];
    if ($reasonCode !== '' && isset($presets[$reasonCode])) {
        $note = $presets[$reasonCode] . ($note !== '' ? " — {$note}" : '');
    }

    $sr = $conn->query("SELECT * FROM ad_publisher_sites WHERE id = $siteId LIMIT 1")->fetch_assoc();
    if (!$sr) SGDB::jsonResponse(['success' => false, 'error' => 'Publisher site not found.'], 404);

    $adsEnabled = ($decision === 'approved') ? 1 : 0;
    $isVer = ($decision === 'approved') ? 1 : (int)$sr['is_verified'];
    $u = $conn->prepare("UPDATE ad_publisher_sites SET status=?, rejection_reason_code=?, review_note=?, reviewed_by=?, reviewed_at=NOW(), ads_enabled=?, is_verified=? WHERE id=?");
    $u->bind_param('ssssiii', $decision, $reasonCode, $note, $adminUid, $adsEnabled, $isVer, $siteId);
    $u->execute();
    $u->close();

    $accId = (int)$sr['account_id'];
    $nTitle = $decision === 'approved' ? "Site approved: {$sr['domain']}" : "Site review update: {$sr['domain']}";
    $nMsg = $decision === 'approved'
        ? 'Your site is approved! Copy your Story Ad or Interstitial embed code from the Publisher Portal to start earning.'
        : ($note ?: 'Status updated to ' . ucfirst(str_replace('_', ' ', $decision)));
    $nType = $decision === 'approved' ? 'success' : 'warning';
    $nStmt = $conn->prepare("INSERT INTO ad_notifications (account_id, title, message, type, link_url) VALUES (?, ?, ?, ?, 'publishers.php')");
    $nStmt->bind_param('isss', $accId, $nTitle, $nMsg, $nType);
    $nStmt->execute();
    $nStmt->close();

    SGMailer::sendToAccount($accId, $nTitle, $nTitle, '<p>' . SGDB::e($nMsg) . '</p>', 'Open Publisher Portal', 'https://ads.socialgem.net/publishers', 'site_review');

    logAdminAction($conn, $adminUid, 'account', 'site_' . $siteId, $decision, $note);
    SGDB::jsonResponse(['success' => true, 'site_id' => $siteId, 'status' => $decision]);
}

// 3. Reset / Clear Fraud Flag on Site or Account
if ($action === 'clear_fraud_flag' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $target = trim((string)($input['target'] ?? 'site'));
    $id = (int)($input['id'] ?? 0);
    if ($target === 'site') {
        $conn->query("UPDATE ad_publisher_sites SET risk_score = 0, is_flagged = 0, flag_reason = NULL, status = IF(status='suspended','approved',status), ads_enabled = 1 WHERE id = $id");
    } else {
        $conn->query("UPDATE ad_accounts SET risk_score = 0, is_flagged = 0, flag_reason = NULL, status = 'active' WHERE id = $id");
    }
    logAdminAction($conn, $adminUid, 'account', $target . '_' . $id, 'clear_fraud_flag');
    SGDB::jsonResponse(['success' => true]);
}

// 4. Process Publisher Payout Request
if ($action === 'process_payout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $payoutId = (int)($input['payout_id'] ?? 0);
    $decision = strtolower(trim((string)($input['decision'] ?? '')));
    $note = trim((string)($input['note'] ?? ''));
    if (!in_array($decision, ['approved', 'paid', 'rejected'], true)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Invalid payout status.'], 422);
    }

    $pr = $conn->query("SELECT * FROM ad_publisher_payouts WHERE id = $payoutId LIMIT 1")->fetch_assoc();
    if (!$pr) SGDB::jsonResponse(['success' => false, 'error' => 'Payout not found.'], 404);

    $paidSql = ($decision === 'paid') ? ', paid_at = NOW()' : '';
    $u = $conn->prepare("UPDATE ad_publisher_payouts SET status=?, admin_note=?, processed_by=? $paidSql WHERE id=?");
    $u->bind_param('sssi', $decision, $note, $adminUid, $payoutId);
    $u->execute();
    $u->close();

    $accId = (int)$pr['account_id'];
    $nTitle = "Payout " . ucfirst($decision) . " ({$pr['reference_code']})";
    $nMsg = "$" . number_format((float)$pr['amount_usd'], 2) . " via {$pr['payout_method']}" . ($note ? " — {$note}" : '');
    $nType = ($decision === 'paid' || $decision === 'approved') ? 'success' : 'error';
    $nStmt = $conn->prepare("INSERT INTO ad_notifications (account_id, title, message, type, link_url) VALUES (?, ?, ?, ?, 'publishers.php')");
    $nStmt->bind_param('isss', $accId, $nTitle, $nMsg, $nType);
    $nStmt->execute();
    $nStmt->close();

    logAdminAction($conn, $adminUid, 'deposit', 'payout_' . $payoutId, $decision, $note);
    SGDB::jsonResponse(['success' => true]);
}

// 5. Process Manual Deposit Request
if ($action === 'process_deposit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $txId = (int)($input['transaction_id'] ?? 0);
    $decision = strtolower(trim((string)($input['decision'] ?? '')));
    if ($txId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Invalid deposit ID or decision.'], 422);
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT * FROM ad_wallet_transactions WHERE id = ? AND tx_type = 'deposit' AND status = 'pending' FOR UPDATE");
        $stmt->bind_param('i', $txId);
        $stmt->execute();
        $tx = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$tx) {
            $conn->rollback();
            SGDB::jsonResponse(['success' => false, 'error' => 'Pending deposit not found.'], 404);
        }
        $accId = (int)$tx['account_id'];
        $amt = (float)$tx['amount_usd'];
        if ($decision === 'approve') {
            $conn->query("UPDATE ad_accounts SET wallet_balance_usd = wallet_balance_usd + $amt, lifetime_deposited_usd = lifetime_deposited_usd + $amt WHERE id = $accId");
            $newBal = (float)($conn->query("SELECT wallet_balance_usd FROM ad_accounts WHERE id = $accId")->fetch_assoc()['wallet_balance_usd'] ?? 0);
            $uTx = $conn->prepare("UPDATE ad_wallet_transactions SET status='completed', balance_after_usd=?, processed_by=?, processed_at=NOW() WHERE id=?");
            $uTx->bind_param('dsi', $newBal, $adminUid, $txId);
            $uTx->execute();
            $uTx->close();
        } else {
            $uTx = $conn->prepare("UPDATE ad_wallet_transactions SET status='rejected', processed_by=?, processed_at=NOW() WHERE id=?");
            $uTx->bind_param('si', $adminUid, $txId);
            $uTx->execute();
            $uTx->close();
        }
        logAdminAction($conn, $adminUid, 'deposit', (string)$txId, $decision);
        $conn->commit();
        SGDB::jsonResponse(['success' => true]);
    } catch (\Throwable $e) {
        $conn->rollback();
        SGDB::jsonResponse(['success' => false, 'error' => 'Failed to process deposit.'], 500);
    }
}

// 6. Manage Advertiser Account (verify/suspend/credit/currency override)
if ($action === 'update_account' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $accId = (int)($input['account_id'] ?? 0);
    $op = strtolower(trim((string)($input['operation'] ?? '')));

    if ($op === 'verify') $conn->query("UPDATE ad_accounts SET is_verified = 1 WHERE id = $accId");
    elseif ($op === 'unverify') $conn->query("UPDATE ad_accounts SET is_verified = 0 WHERE id = $accId");
    elseif ($op === 'suspend') $conn->query("UPDATE ad_accounts SET status = 'suspended', restricted_at = NOW() WHERE id = $accId");
    elseif ($op === 'activate') $conn->query("UPDATE ad_accounts SET status = 'active' WHERE id = $accId");
    elseif ($op === 'unlock_currency') $conn->query("UPDATE ad_accounts SET currency_locked = 0 WHERE id = $accId");
    elseif ($op === 'credit_wallet') {
        $amt = round((float)($input['amount_usd'] ?? 0), 2);
        $reason = substr(trim((string)($input['reason'] ?? 'Admin balance adjustment')), 0, 200);
        $conn->query("UPDATE ad_accounts SET wallet_balance_usd = GREATEST(0, wallet_balance_usd + ($amt)) WHERE id = $accId");
        $newBal = (float)($conn->query("SELECT wallet_balance_usd FROM ad_accounts WHERE id = $accId")->fetch_assoc()['wallet_balance_usd'] ?? 0);
        $txStmt = $conn->prepare("INSERT INTO ad_wallet_transactions (account_id, tx_type, amount_usd, balance_after_usd, status, description, processed_by, processed_at) VALUES (?, 'adjustment', ?, ?, 'completed', ?, ?, NOW())");
        $txStmt->bind_param('iddss', $accId, $amt, $newBal, $reason, $adminUid);
        $txStmt->execute();
        $txStmt->close();
    } else {
        SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported account operation.'], 422);
    }

    logAdminAction($conn, $adminUid, 'account', (string)$accId, $op);
    SGDB::jsonResponse(['success' => true]);
}

// 7. Save Platform Settings (Tidings lock enforced — cannot be turned off!)
if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $settings = $input['settings'] ?? [];
    if (!is_array($settings)) SGDB::jsonResponse(['success' => false, 'error' => 'Invalid settings payload.'], 422);

    // Enforce Tidings always ON
    $settings['tidings_placement_locked'] = '1';

    $stmt = $conn->prepare("
        INSERT INTO ad_platform_settings (setting_key, setting_value, updated_by)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
    ");
    foreach ($settings as $k => $v) {
        $key = trim((string)$k);
        $val = trim((string)$v);
        $stmt->bind_param('sss', $key, $val, $adminUid);
        $stmt->execute();
    }
    $stmt->close();

    logAdminAction($conn, $adminUid, 'setting', 'global', 'update');
    SGDB::jsonResponse(['success' => true, 'message' => 'Platform controls & settings saved.']);
}

// 8. Create Promo Code
if ($action === 'create_promo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = strtoupper(preg_replace('/[^A-Z0-9_-]/', '', trim((string)($input['code'] ?? ''))));
    $credit = round((float)($input['credit_usd'] ?? 0), 2);
    $maxUses = max(1, (int)($input['max_redemptions'] ?? 100));
    if ($code === '' || $credit <= 0) SGDB::jsonResponse(['success' => false, 'error' => 'Valid code and credit required.'], 422);

    $stmt = $conn->prepare("INSERT INTO ad_promo_codes (code, credit_usd, max_redemptions, is_active, created_by) VALUES (?, ?, ?, 1, ?)");
    $stmt->bind_param('sdis', $code, $credit, $maxUses, $adminUid);
    if (!$stmt->execute()) SGDB::jsonResponse(['success' => false, 'error' => 'Promo code already exists.'], 409);
    $stmt->close();
    logAdminAction($conn, $adminUid, 'promo', $code, 'create');
    SGDB::jsonResponse(['success' => true, 'code' => $code]);
}

// 9. Pause/Activate Any Campaign Globally
if ($action === 'campaign_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cid = (int)($input['campaign_id'] ?? 0);
    $status = trim((string)($input['status'] ?? ''));
    if (!in_array($status, ['active', 'paused', 'rejected', 'archived'], true)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Invalid campaign status.'], 422);
    }
    $stmt = $conn->prepare("UPDATE ad_campaigns SET status = ? WHERE id = ?");
    $stmt->bind_param('si', $status, $cid);
    $stmt->execute();
    $stmt->close();
    logAdminAction($conn, $adminUid, 'campaign', (string)$cid, $status);
    SGDB::jsonResponse(['success' => true]);
}

// 10. Moderate Open Journal Monetization (Approve / Suspend / Override Category)
if ($action === 'review_journal' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $jmId = (int)($input['monetization_id'] ?? 0);
    $status = in_array($input['status'] ?? '', ['approved', 'suspended', 'rejected'], true) ? $input['status'] : 'approved';
    $cat = trim((string)($input['category'] ?? ''));
    $isEn = ($status === 'approved') ? 1 : 0;
    if ($cat !== '') {
        $u = $conn->prepare("UPDATE ad_journal_monetization SET status = ?, is_enabled = ?, category = ? WHERE id = ?");
        $u->bind_param('sisi', $status, $isEn, $cat, $jmId);
    } else {
        $u = $conn->prepare("UPDATE ad_journal_monetization SET status = ?, is_enabled = ? WHERE id = ?");
        $u->bind_param('sii', $status, $isEn, $jmId);
    }
    $u->execute();
    $u->close();
    logAdminAction($conn, $adminUid, 'account', 'journal_' . $jmId, $status, $cat);
    SGDB::jsonResponse(['success' => true]);
}

// 11. Verify or Reject Publisher KYC Profile
if ($action === 'review_kyc' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $kycId = (int)($input['kyc_id'] ?? 0);
    $decision = ($input['decision'] ?? '') === 'verified' ? 'verified' : 'rejected';
    $note = trim((string)($input['note'] ?? ''));
    $u = $conn->prepare("UPDATE ad_publisher_kyc SET status = ?, review_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
    $u->bind_param('sssi', $decision, $note, $adminUid, $kycId);
    $u->execute();
    $u->close();
    logAdminAction($conn, $adminUid, 'account', 'kyc_' . $kycId, $decision, $note);
    SGDB::jsonResponse(['success' => true]);
}

// 12. House Ads CRUD (Backfill)
if ($action === 'create_house_ad' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $fmt = ($input['format'] ?? 'story_ad') === 'interstitial' ? 'interstitial' : 'story_ad';
    $hl  = trim((string)($input['headline'] ?? ''));
    $bd  = trim((string)($input['body'] ?? ''));
    $cta = trim((string)($input['cta_text'] ?? 'Explore'));
    $url = trim((string)($input['cta_url'] ?? 'https://socialgem.net'));
    if ($hl === '' || $bd === '') SGDB::jsonResponse(['success' => false, 'error' => 'Headline and body required.'], 422);
    $st = $conn->prepare("INSERT INTO ad_house_ads (format, headline, body, cta_text, cta_url, is_active) VALUES (?, ?, ?, ?, ?, 1)");
    $st->bind_param('sssss', $fmt, $hl, $bd, $cta, $url);
    $st->execute();
    $st->close();
    SGDB::jsonResponse(['success' => true, 'message' => 'House ad added!']);
}

if ($action === 'toggle_house_ad' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $hid = (int)($input['id'] ?? 0);
    $conn->query("UPDATE ad_house_ads SET is_active = IF(is_active=1, 0, 1) WHERE id = $hid");
    SGDB::jsonResponse(['success' => true]);
}

// 13. Automated 1-Click Paystack Transfer Payout
if ($action === 'disburse_paystack' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pid = (int)($input['payout_id'] ?? 0);
    $pr = $conn->query("SELECT p.*, acc.display_name FROM ad_publisher_payouts p INNER JOIN ad_accounts acc ON acc.id = p.account_id WHERE p.id = $pid AND p.status = 'pending' LIMIT 1")->fetch_assoc();
    if (!$pr) SGDB::jsonResponse(['success' => false, 'error' => 'Pending payout not found.'], 404);
    $res = PayoutDisburser::disbursePaystack($pr);
    if (!$res['ok']) SGDB::jsonResponse(['success' => false, 'error' => $res['error']], 400);
    $ref = $conn->real_escape_string($res['reference']);
    $conn->query("UPDATE ad_publisher_payouts SET status='paid', reference_code='$ref', paid_at=NOW(), processed_by='" . $conn->real_escape_string($adminUid) . "' WHERE id=$pid");
    logAdminAction($conn, $adminUid, 'deposit', 'payout_' . $pid, 'paystack_disbursed', $ref);
    SGDB::jsonResponse(['success' => true, 'reference' => $ref, 'message' => 'Paystack transfer initiated!']);
}

// 14. Process Refund Request / Sponsorship Booking / DMCA Report / OpenRTB Partner
if ($action === 'process_refund' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $rid = (int)($input['refund_id'] ?? 0);
    $dec = ($input['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
    $rf = $conn->query("SELECT * FROM ad_refund_requests WHERE id = $rid AND status='pending' LIMIT 1")->fetch_assoc();
    if (!$rf) SGDB::jsonResponse(['success' => false, 'error' => 'Pending refund not found.'], 404);
    $conn->query("UPDATE ad_refund_requests SET status='$dec', processed_by='" . $conn->real_escape_string($adminUid) . "', processed_at=NOW() WHERE id=$rid");
    if ($dec === 'approved') {
        $amt = (float)$rf['amount_usd'];
        $aid = (int)$rf['account_id'];
        $conn->query("UPDATE ad_accounts SET wallet_balance_usd = GREATEST(0, wallet_balance_usd - $amt) WHERE id = $aid");
    }
    SGDB::jsonResponse(['success' => true]);
}

if ($action === 'process_sponsorship' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sid = (int)($input['booking_id'] ?? 0);
    $st = in_array($input['status'] ?? '', ['confirmed','completed','cancelled'], true) ? $input['status'] : 'confirmed';
    $conn->query("UPDATE ad_sponsorship_bookings SET status = '$st' WHERE id = $sid");
    SGDB::jsonResponse(['success' => true]);
}

if ($action === 'update_dmca' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $did = (int)($input['report_id'] ?? 0);
    $st = in_array($input['status'] ?? '', ['under_review','taken_down','dismissed'], true) ? $input['status'] : 'taken_down';
    $conn->query("UPDATE ad_dmca_reports SET status = '$st' WHERE id = $did");
    SGDB::jsonResponse(['success' => true]);
}

if ($action === 'add_openrtb' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string)($input['name'] ?? 'DSP Partner'));
    $url = trim((string)($input['endpoint_url'] ?? ''));
    $floor = max(0.10, (float)($input['bid_floor_cpm'] ?? 1.50));
    if (!filter_var($url, FILTER_VALIDATE_URL)) SGDB::jsonResponse(['success' => false, 'error' => 'Valid endpoint URL required.'], 422);
    $st = $conn->prepare("INSERT INTO ad_openrtb_partners (name, endpoint_url, bid_floor_cpm, is_active) VALUES (?, ?, ?, 1)");
    $st->bind_param('ssd', $name, $url, $floor);
    $st->execute();
    $st->close();
    SGDB::jsonResponse(['success' => true]);
}

// 15. 1-Click GitHub Platform + DB Updater Actions
if ($action === 'updater_run_all' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = SGUpdater::updateFromGitHub();
    logAdminAction($conn, $adminUid, 'setting', 'updater', 'github_update', $res['message'] ?? ($res['error'] ?? ''));
    SGDB::jsonResponse($res, !empty($res['success']) ? 200 : 400);
}

if ($action === 'updater_run_db' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = SGUpdater::runPendingMigrations();
    logAdminAction($conn, $adminUid, 'setting', 'updater', 'db_migrate', implode(',', $res['applied']));
    SGDB::jsonResponse(['success' => true, 'result' => $res, 'message' => 'Applied ' . count($res['applied']) . ' DB migration(s).']);
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported admin action.'], 400);
