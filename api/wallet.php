<?php
/**
 * SocialGem Ads Platform — Wallet, Deposits, Promo Codes & Transaction Ledger API
 */

require_once dirname(__DIR__) . '/includes/auth.php';

$account = SGAuth::requireAuthJson();
$conn = SGDB::conn();
$accountId = (int)$account['id'];

$input = SGDB::readJsonInput();
$action = strtolower(trim((string)($_GET['action'] ?? ($input['action'] ?? 'summary'))));

if ($action === 'summary') {
    $txRes = $conn->query("
        SELECT * FROM ad_wallet_transactions
        WHERE account_id = $accountId
        ORDER BY id DESC
        LIMIT 50
    ");
    $transactions = $txRes ? $txRes->fetch_all(MYSQLI_ASSOC) : [];

    SGDB::jsonResponse([
        'success' => true,
        'wallet'  => [
            'balance_usd'            => (float)$account['wallet_balance_usd'],
            'lifetime_spent_usd'     => (float)$account['lifetime_spent_usd'],
            'lifetime_deposited_usd' => (float)$account['lifetime_deposited_usd'],
            'min_deposit_usd'        => (float)SGDB::setting('min_deposit_usd', 10.0),
        ],
        'transactions' => $transactions,
    ]);
}

SGAuth::requireCsrfJson();

// Request a wallet deposit (credited once admin confirms payment reference, or via Stripe/Paystack webhook)
if ($action === 'request_deposit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $minDeposit = (float)SGDB::setting('min_deposit_usd', 10.0);
    $amount = round((float)($input['amount_usd'] ?? 0), 2);
    $method = substr(trim((string)($input['payment_method'] ?? 'bank_transfer')), 0, 60);
    $reference = substr(trim((string)($input['reference_code'] ?? '')), 0, 128);

    if ($amount < $minDeposit) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Minimum deposit is ' . SGDB::fmtMoney($minDeposit)], 422);
    }
    if ($reference === '') {
        $reference = 'DEP-' . strtoupper(bin2hex(random_bytes(4)));
    }

    $bal = (float)$account['wallet_balance_usd'];
    $desc = "Deposit request via " . ucwords(str_replace('_', ' ', $method)) . " (Pending verification)";

    $stmt = $conn->prepare("
        INSERT INTO ad_wallet_transactions (account_id, tx_type, amount_usd, balance_after_usd, status, payment_method, reference_code, description)
        VALUES (?, 'deposit', ?, ?, 'pending', ?, ?, ?)
    ");
    $stmt->bind_param('iddsss', $accountId, $amount, $bal, $method, $reference, $desc);
    $stmt->execute();
    $txId = (int)$stmt->insert_id;
    $stmt->close();

    SGDB::jsonResponse([
        'success'        => true,
        'transaction_id' => $txId,
        'reference_code' => $reference,
        'message'        => 'Deposit request submitted! Your wallet will be credited once our team confirms your payment.',
    ], 201);
}

// Redeem a Promo Code (instant credit)
if ($action === 'redeem_promo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = strtoupper(trim((string)($input['code'] ?? '')));
    if ($code === '') {
        SGDB::jsonResponse(['success' => false, 'error' => 'Enter a promo code.'], 422);
    }

    $conn->begin_transaction();
    try {
        $pStmt = $conn->prepare("SELECT * FROM ad_promo_codes WHERE code = ? AND is_active = 1 FOR UPDATE");
        $pStmt->bind_param('s', $code);
        $pStmt->execute();
        $promo = $pStmt->get_result()->fetch_assoc();
        $pStmt->close();

        if (!$promo) {
            $conn->rollback();
            SGDB::jsonResponse(['success' => false, 'error' => 'Promo code not found or inactive.'], 404);
        }
        if (!empty($promo['expires_at']) && strtotime($promo['expires_at']) < time()) {
            $conn->rollback();
            SGDB::jsonResponse(['success' => false, 'error' => 'This promo code has expired.'], 400);
        }
        if ((int)$promo['redemptions_count'] >= (int)$promo['max_redemptions']) {
            $conn->rollback();
            SGDB::jsonResponse(['success' => false, 'error' => 'This promo code has reached its usage limit.'], 400);
        }

        $promoId = (int)$promo['id'];
        $chk = $conn->prepare("SELECT id FROM ad_promo_redemptions WHERE promo_id = ? AND account_id = ? LIMIT 1");
        $chk->bind_param('ii', $promoId, $accountId);
        $chk->execute();
        $already = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($already) {
            $conn->rollback();
            SGDB::jsonResponse(['success' => false, 'error' => 'You have already redeemed this promo code.'], 400);
        }

        $credit = (float)$promo['credit_usd'];

        $rStmt = $conn->prepare("INSERT INTO ad_promo_redemptions (promo_id, account_id, credit_usd) VALUES (?, ?, ?)");
        $rStmt->bind_param('iid', $promoId, $accountId, $credit);
        $rStmt->execute();
        $rStmt->close();

        $conn->query("UPDATE ad_promo_codes SET redemptions_count = redemptions_count + 1 WHERE id = $promoId");

        $uAcc = $conn->prepare("UPDATE ad_accounts SET wallet_balance_usd = wallet_balance_usd + ? WHERE id = ?");
        $uAcc->bind_param('di', $credit, $accountId);
        $uAcc->execute();
        $uAcc->close();

        $bRes = $conn->query("SELECT wallet_balance_usd FROM ad_accounts WHERE id = $accountId LIMIT 1");
        $newBal = (float)($bRes->fetch_assoc()['wallet_balance_usd'] ?? 0);

        $desc = "Promo code {$code} redeemed";
        $txStmt = $conn->prepare("
            INSERT INTO ad_wallet_transactions (account_id, tx_type, amount_usd, balance_after_usd, status, reference_code, description, processed_by, processed_at)
            VALUES (?, 'promo_credit', ?, ?, 'completed', ?, ?, 'system', NOW())
        ");
        $txStmt->bind_param('iddss', $accountId, $credit, $newBal, $code, $desc);
        $txStmt->execute();
        $txStmt->close();

        $conn->commit();
        SGDB::jsonResponse([
            'success'         => true,
            'credit_usd'      => $credit,
            'new_balance_usd' => $newBal,
            'message'         => SGDB::fmtMoney($credit) . ' ad credit added to your wallet!',
        ]);
    } catch (\Throwable $e) {
        $conn->rollback();
        SGDB::jsonResponse(['success' => false, 'error' => 'Could not redeem promo code.'], 500);
    }
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported wallet action.'], 400);
