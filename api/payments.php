<?php
/**
 * SocialGem Ads Platform — Payments API (Stripe + Paystack + One-Time Currency Lock)
 * Keys are configured in Admin Panel (ad_platform_settings).
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/Mailer.php';

$input = SGDB::readJsonInput();
$action = strtolower(trim((string)($_GET['action'] ?? ($input['action'] ?? ''))));
$conn = SGDB::conn();
$settings = SGDB::settings();

function creditOrderAtomically(mysqli $conn, string $reference, string $providerSessionId = ''): array
{
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT * FROM ad_payment_orders WHERE reference = ? FOR UPDATE");
        $stmt->bind_param('s', $reference);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$order) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Order not found'];
        }
        if ($order['status'] === 'paid') {
            $conn->commit();
            return ['ok' => true, 'already_paid' => true, 'amount_usd' => (float)$order['amount_usd']];
        }

        $oid = (int)$order['id'];
        $accId = (int)$order['account_id'];
        $amtUsd = (float)$order['amount_usd'];
        $gw = $order['gateway'];

        $uOrd = $conn->prepare("UPDATE ad_payment_orders SET status='paid', provider_session_id=IF(?<>'', ?, provider_session_id), paid_at=NOW() WHERE id=?");
        $uOrd->bind_param('ssi', $providerSessionId, $providerSessionId, $oid);
        $uOrd->execute();
        $uOrd->close();

        $uAcc = $conn->prepare("UPDATE ad_accounts SET wallet_balance_usd = wallet_balance_usd + ?, lifetime_deposited_usd = lifetime_deposited_usd + ? WHERE id = ?");
        $uAcc->bind_param('ddi', $amtUsd, $amtUsd, $accId);
        $uAcc->execute();
        $uAcc->close();

        $newBal = (float)($conn->query("SELECT wallet_balance_usd FROM ad_accounts WHERE id = $accId LIMIT 1")->fetch_assoc()['wallet_balance_usd'] ?? 0);
        $desc = ucfirst($gw) . " deposit confirmed ({$order['currency']} " . number_format((float)$order['amount_local'], 2) . ")";
        $txStmt = $conn->prepare("
            INSERT INTO ad_wallet_transactions (account_id, tx_type, amount_usd, balance_after_usd, status, payment_method, reference_code, description, processed_by, processed_at)
            VALUES (?, 'deposit', ?, ?, 'completed', ?, ?, ?, ?, NOW())
        ");
        $txStmt->bind_param('iddssss', $accId, $amtUsd, $newBal, $gw, $reference, $desc, $gw);
        $txStmt->execute();
        $txStmt->close();

        $nTitle = 'Payment received';
        $nMsg = SGDB::fmtMoney($amtUsd) . " has been added to your ad wallet via " . ucfirst($gw) . ".";
        $nLink = 'billing.php';
        $nStmt = $conn->prepare("INSERT INTO ad_notifications (account_id, title, message, type, link_url) VALUES (?, ?, ?, 'success', ?)");
        $nStmt->bind_param('isss', $accId, $nTitle, $nMsg, $nLink);
        $nStmt->execute();
        $nStmt->close();

        $conn->commit();
        SGMailer::sendToAccount($accId, 'Deposit Confirmed — SocialGem Ads', 'Your wallet has been funded', '<p>' . SGDB::e($nMsg) . '</p><p>Reference: <strong>' . SGDB::e($reference) . '</strong></p>', 'View Billing', 'https://ads.socialgem.net/billing', 'deposit_confirmed');

        // Award Referral Bonus Credit (e.g. 5%) to referrer if applicable
        if (SGDB::tableExists('ad_referrals')) {
            $rf = @$conn->query("SELECT id, referrer_account_id, bonus_pct FROM ad_referrals WHERE referred_account_id = $accId LIMIT 1")->fetch_assoc();
            if ($rf) {
                $bonus = round($amtUsd * (((float)$rf['bonus_pct']) / 100.0), 2);
                $refAccId = (int)$rf['referrer_account_id'];
                if ($bonus >= 0.10) {
                    $conn->query("UPDATE ad_accounts SET wallet_balance_usd = wallet_balance_usd + $bonus WHERE id = $refAccId");
                    $conn->query("UPDATE ad_referrals SET total_bonus_earned_usd = total_bonus_earned_usd + $bonus WHERE id = " . (int)$rf['id']);
                    $rBal = (float)($conn->query("SELECT wallet_balance_usd FROM ad_accounts WHERE id = $refAccId")->fetch_assoc()['wallet_balance_usd'] ?? 0);
                    $rDesc = "Referral 5% bonus credit (deposit ref {$reference})";
                    $rTx = $conn->prepare("INSERT INTO ad_wallet_transactions (account_id, tx_type, amount_usd, balance_after_usd, status, description, processed_by, processed_at) VALUES (?, 'promo_credit', ?, ?, 'completed', ?, 'referral', NOW())");
                    $rTx->bind_param('idds', $refAccId, $bonus, $rBal, $rDesc);
                    $rTx->execute();
                    $rTx->close();
                }
            }
        }
        return ['ok' => true, 'amount_usd' => $amtUsd, 'new_balance_usd' => $newBal];
    } catch (\Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Failed to credit order'];
    }
}

// -----------------------------------------------------------------------------
// 1. STRIPE WEBHOOK (Unauthenticated, signature verified when secret is set)
// -----------------------------------------------------------------------------
if ($action === 'stripe_webhook') {
    $rawBody = file_get_contents('php://input');
    $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
    $whSecret = trim((string)($settings['stripe_webhook_secret'] ?? ''));

    if ($whSecret !== '' && $sigHeader !== '') {
        $parts = [];
        foreach (explode(',', $sigHeader) as $item) {
            $kv = explode('=', $item, 2);
            if (count($kv) === 2) $parts[$kv[0]] = $kv[1];
        }
        $t = $parts['t'] ?? '';
        $v1 = $parts['v1'] ?? '';
        $expected = hash_hmac('sha256', $t . '.' . $rawBody, $whSecret);
        if (!hash_equals($expected, $v1)) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Invalid signature'], 400);
        }
    }

    $event = json_decode($rawBody, true);
    if (($event['type'] ?? '') === 'checkout.session.completed') {
        $obj = $event['data']['object'] ?? [];
        $ref = (string)($obj['client_reference_id'] ?? ($obj['metadata']['reference'] ?? ''));
        $sessId = (string)($obj['id'] ?? '');
        if ($ref !== '') {
            creditOrderAtomically($conn, $ref, $sessId);
        }
    } elseif (($event['type'] ?? '') === 'charge.dispute.created') {
        // Automated Chargeback & Dispute Freeze
        $obj = $event['data']['object'] ?? [];
        $dispId = (string)($obj['id'] ?? '');
        $amtUsd = round(((int)($obj['amount'] ?? 0)) / 100.0, 2);
        $reason = (string)($obj['reason'] ?? 'dispute');
        $accId  = (int)($obj['metadata']['account_id'] ?? 0);
        if ($dispId !== '' && SGDB::tableExists('ad_chargebacks')) {
            $st = $conn->prepare("INSERT IGNORE INTO ad_chargebacks (account_id, provider, dispute_id, amount_usd, reason, status) VALUES (?, 'stripe', ?, ?, ?, 'open')");
            $st->bind_param('isds', $accId, $dispId, $amtUsd, $reason);
            $st->execute();
            $st->close();
        }
        if ($accId > 0) {
            $conn->query("UPDATE ad_accounts SET status='suspended', is_flagged=1, flag_reason='Stripe chargeback dispute {$dispId}', restricted_at=NOW() WHERE id=$accId");
            $conn->query("UPDATE ad_campaigns SET status='paused' WHERE account_id=$accId AND status='active'");
            require_once dirname(__DIR__) . '/includes/FraudGuard.php';
            FraudGuard::notifyAdmins($conn, 'Stripe Chargeback Dispute Opened', "Account #{$accId} opened dispute {$dispId} (\${$amtUsd} — {$reason}). Account frozen & campaigns paused.", 'admin/index.php?tab=fraud');
        }
    }
    SGDB::jsonResponse(['success' => true]);
}

// -----------------------------------------------------------------------------
// 2. PAYSTACK WEBHOOK (Unauthenticated, HMAC-SHA512 verified)
// -----------------------------------------------------------------------------
if ($action === 'paystack_webhook') {
    $rawBody = file_get_contents('php://input');
    $sig = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
    $secret = trim((string)($settings['paystack_webhook_secret'] ?: ($settings['paystack_secret_key'] ?? '')));

    if ($secret !== '') {
        $expected = hash_hmac('sha512', $rawBody, $secret);
        if (!hash_equals($expected, $sig)) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Invalid signature'], 400);
        }
    }

    $event = json_decode($rawBody, true);
    if (($event['event'] ?? '') === 'charge.success') {
        $ref = (string)($event['data']['reference'] ?? '');
        $pid = (string)($event['data']['id'] ?? '');
        if ($ref !== '') {
            creditOrderAtomically($conn, $ref, $pid);
        }
    }
    SGDB::jsonResponse(['success' => true]);
}

// All actions below require logged-in advertiser
$account = SGAuth::requireAuthJson();
$accountId = (int)$account['id'];
$fxRate = max(1.0, (float)($settings['usd_to_ngn_rate'] ?? 1600));

// -----------------------------------------------------------------------------
// 3. ONE-TIME COUNTRY & BILLING CURRENCY LOCK (NG advertisers choose NGN/USD once)
// -----------------------------------------------------------------------------
if ($action === 'set_billing_currency' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    SGAuth::requireCsrfJson();

    if ((int)($account['currency_locked'] ?? 0) === 1) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Your billing currency is permanently locked and cannot be changed.'], 403);
    }

    $country = strtoupper(substr(trim((string)($input['country'] ?? 'US')), 0, 2));
    if (!preg_match('/^[A-Z]{2}$/', $country)) $country = 'US';

    // Only Nigeria advertisers can choose NGN or USD; everyone else is USD
    $chosen = strtoupper(trim((string)($input['currency'] ?? 'USD')));
    $finalCurrency = ($country === 'NG' && $chosen === 'NGN') ? 'NGN' : 'USD';

    $stmt = $conn->prepare("UPDATE ad_accounts SET country = ?, billing_currency = ?, currency_locked = 1, onboarding_completed = 1 WHERE id = ?");
    $stmt->bind_param('ssi', $country, $finalCurrency, $accountId);
    $stmt->execute();
    $stmt->close();

    SGDB::jsonResponse([
        'success'          => true,
        'country'          => $country,
        'billing_currency' => $finalCurrency,
        'currency_locked'  => true,
        'message'          => "Billing currency locked to {$finalCurrency}.",
    ]);
}

// -----------------------------------------------------------------------------
// 4. CREATE STRIPE CHECKOUT SESSION (Global USD)
// -----------------------------------------------------------------------------
if ($action === 'stripe_checkout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    SGAuth::requireCsrfJson();

    if (($settings['stripe_enabled'] ?? '0') !== '1' || empty($settings['stripe_secret_key'])) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Stripe payments are not enabled yet. Please contact admin.'], 400);
    }

    $minUsd = max(1.0, (float)($settings['min_deposit_usd'] ?? 10.0));
    $amountUsd = round((float)($input['amount_usd'] ?? 0), 2);
    if ($amountUsd < $minUsd) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Minimum deposit is ' . SGDB::fmtMoney($minUsd)], 422);
    }

    $ref = 'STR-' . $accountId . '-' . strtoupper(bin2hex(random_bytes(5)));
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $baseDir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
    $baseUrl = "{$scheme}://{$host}{$baseDir}";

    $ins = $conn->prepare("INSERT INTO ad_payment_orders (account_id, gateway, currency, amount_local, amount_usd, fx_rate_used, reference, status) VALUES (?, 'stripe', 'USD', ?, ?, 1.0000, ?, 'pending')");
    $ins->bind_param('idds', $accountId, $amountUsd, $amountUsd, $ref);
    $ins->execute();
    $ins->close();

    $postFields = http_build_query([
        'mode'                          => 'payment',
        'client_reference_id'           => $ref,
        'customer_email'                => $account['contact_email'] ?: '',
        'success_url'                   => $baseUrl . '/billing.php?payment=stripe_success&ref=' . urlencode($ref) . '&session_id={CHECKOUT_SESSION_ID}',
        'cancel_url'                    => $baseUrl . '/billing.php?payment=cancelled',
        'line_items[0][price_data][currency]' => 'usd',
        'line_items[0][price_data][unit_amount]' => (int)round($amountUsd * 100),
        'line_items[0][price_data][product_data][name]' => 'SocialGem Ads Wallet Top-Up',
        'line_items[0][quantity]'       => 1,
        'metadata[reference]'           => $ref,
        'metadata[account_id]'          => $accountId,
    ]);

    $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postFields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . trim($settings['stripe_secret_key']),
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res = json_decode((string)$raw, true);
    if ($code >= 200 && $code < 300 && !empty($res['url'])) {
        $sid = $conn->real_escape_string($res['id'] ?? '');
        $conn->query("UPDATE ad_payment_orders SET provider_session_id = '$sid' WHERE reference = '$ref'");
        SGDB::jsonResponse(['success' => true, 'checkout_url' => $res['url'], 'reference' => $ref]);
    }

    SGDB::jsonResponse(['success' => false, 'error' => $res['error']['message'] ?? 'Could not initialize Stripe checkout.'], 502);
}

// -----------------------------------------------------------------------------
// 5. PAYSTACK INITIALIZE (For Nigeria Advertisers — NGN or USD)
// -----------------------------------------------------------------------------
if ($action === 'paystack_init' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    SGAuth::requireCsrfJson();

    if (($settings['paystack_enabled'] ?? '0') !== '1' || empty($settings['paystack_secret_key'])) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Paystack payments are not enabled yet. Please contact admin.'], 400);
    }

    $currency = strtoupper($account['billing_currency'] ?? 'NGN');
    $amountInput = round((float)($input['amount'] ?? 0), 2);
    $email = trim((string)($input['email'] ?? ($account['contact_email'] ?: 'advertiser@socialgem.net')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Please enter a valid email address for your receipt.'], 422);
    }

    if ($currency === 'NGN') {
        $minNgn = round((float)($settings['min_deposit_usd'] ?? 10.0) * $fxRate, 0);
        if ($amountInput < $minNgn) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Minimum deposit is ₦' . number_format($minNgn)], 422);
        }
        $amountLocal = $amountInput;
        $amountUsd = round($amountLocal / $fxRate, 4);
    } else {
        $minUsd = (float)($settings['min_deposit_usd'] ?? 10.0);
        if ($amountInput < $minUsd) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Minimum deposit is $' . number_format($minUsd, 2)], 422);
        }
        $amountUsd = $amountInput;
        $amountLocal = round($amountUsd * $fxRate, 2); // Charged in NGN via Paystack
    }

    $ref = 'PSK-' . $accountId . '-' . strtoupper(bin2hex(random_bytes(5)));
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $baseDir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
    $callbackUrl = "{$scheme}://{$host}{$baseDir}/billing.php?payment=paystack_verify&ref=" . urlencode($ref);

    $ins = $conn->prepare("INSERT INTO ad_payment_orders (account_id, gateway, currency, amount_local, amount_usd, fx_rate_used, reference, status) VALUES (?, 'paystack', ?, ?, ?, ?, ?, 'pending')");
    $ins->bind_param('isddds', $accountId, $currency, $amountLocal, $amountUsd, $fxRate, $ref);
    $ins->execute();
    $ins->close();

    $payload = json_encode([
        'email'        => $email,
        'amount'       => (int)round($amountLocal * 100), // Paystack kobo
        'currency'     => 'NGN',
        'reference'    => $ref,
        'callback_url' => $callbackUrl,
        'metadata'     => ['account_id' => $accountId, 'amount_usd' => $amountUsd],
    ]);

    $ch = curl_init('https://api.paystack.co/transaction/initialize');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . trim($settings['paystack_secret_key']),
            'Content-Type: application/json',
        ],
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res = json_decode((string)$raw, true);
    if ($code >= 200 && $code < 300 && !empty($res['data']['authorization_url'])) {
        SGDB::jsonResponse(['success' => true, 'checkout_url' => $res['data']['authorization_url'], 'reference' => $ref]);
    }

    SGDB::jsonResponse(['success' => false, 'error' => $res['message'] ?? 'Could not initialize Paystack checkout.'], 502);
}

// -----------------------------------------------------------------------------
// 6. PAYSTACK VERIFY CALLBACK (Client confirms after redirect)
// -----------------------------------------------------------------------------
if ($action === 'paystack_verify') {
    $ref = trim((string)($_GET['ref'] ?? ($input['reference'] ?? '')));
    if ($ref === '' || empty($settings['paystack_secret_key'])) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Invalid reference'], 400);
    }

    $ch = curl_init('https://api.paystack.co/transaction/verify/' . urlencode($ref));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . trim($settings['paystack_secret_key'])],
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res = json_decode((string)$raw, true);
    if ($code === 200 && ($res['data']['status'] ?? '') === 'success') {
        $credit = creditOrderAtomically($conn, $ref, (string)($res['data']['id'] ?? ''));
        SGDB::jsonResponse(['success' => $credit['ok'], 'result' => $credit]);
    }
    SGDB::jsonResponse(['success' => false, 'error' => 'Payment not completed or verification failed.'], 400);
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported payment action.'], 400);
