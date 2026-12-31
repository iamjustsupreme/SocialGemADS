<?php
/**
 * SocialGem Ads Platform — Printable / Save-as-PDF Tax Invoice & Receipt
 * URL: /invoice?tx={transaction_id}
 */

require_once __DIR__ . '/includes/auth.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$txId = (int)($_GET['tx'] ?? 0);
$aid = (int)$account['id'];

$where = $isAdmin ? "tx.id = $txId" : "tx.id = $txId AND tx.account_id = $aid";
$tx = $conn->query("
    SELECT tx.*, acc.display_name, acc.business_name, acc.username, acc.contact_email, acc.country, acc.billing_currency, acc.tax_id
    FROM ad_wallet_transactions tx
    INNER JOIN ad_accounts acc ON acc.id = tx.account_id
    WHERE $where LIMIT 1
")->fetch_assoc();

if (!$tx) {
    http_response_code(404);
    echo 'Invoice not found.';
    exit();
}

$invNum = 'SG-INV-' . str_pad((string)$tx['id'], 6, '0', STR_PAD_LEFT);
$amt = abs((float)$tx['amount_usd']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Invoice <?php echo SGDB::e($invNum); ?> &mdash; SocialGem Ads</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Inter', sans-serif; background: #FAF9F6; color: #141312; }
    @media print { .no-print { display: none !important; } body { background: #fff; } .inv-sheet { box-shadow: none !important; border: none !important; } }
  </style>
</head>
<body class="p-4 sm:p-10">
  <div class="max-w-2xl mx-auto mb-5 flex items-center justify-between no-print">
    <a href="billing" class="text-xs font-semibold text-stone-600 hover:text-ink">&larr; Back to Billing</a>
    <button onclick="window.print()" class="px-5 py-2.5 rounded-full bg-[#141312] text-white text-xs font-semibold uppercase tracking-wider cursor-pointer hover:bg-[#007AFF]">Print / Save PDF</button>
  </div>

  <div class="inv-sheet max-w-2xl mx-auto bg-white border border-black/10 rounded-[24px] p-8 sm:p-12 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-4 pb-8 border-b border-black/10">
      <div class="flex items-center gap-3">
        <img src="https://socialgem.org/logo.jpg" alt="" class="w-10 h-10 rounded-full ring-1 ring-black/15">
        <div>
          <div class="text-lg font-bold">SocialGem Ads</div>
          <div class="text-xs text-stone-500">socialgem.net &middot; ads@socialgem.net</div>
        </div>
      </div>
      <div class="text-left sm:text-right">
        <div class="text-[11px] font-mono uppercase tracking-widest text-stone-400">Receipt / Invoice</div>
        <div class="text-lg font-mono font-bold mt-0.5"><?php echo SGDB::e($invNum); ?></div>
        <div class="text-xs text-stone-500 mt-0.5"><?php echo date('F j, Y', strtotime($tx['created_at'])); ?></div>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 py-8 border-b border-black/10 text-sm">
      <div>
        <div class="text-[10.5px] font-mono uppercase tracking-wider text-stone-400 mb-1">Billed To</div>
        <div class="font-semibold"><?php echo SGDB::e($tx['business_name'] ?: $tx['display_name']); ?></div>
        <div class="text-xs text-stone-500 mt-0.5">@<?php echo SGDB::e($tx['username']); ?> &middot; <?php echo SGDB::e($tx['country'] ?: 'US'); ?></div>
        <?php if (!empty($tx['contact_email'])): ?><div class="text-xs text-stone-500"><?php echo SGDB::e($tx['contact_email']); ?></div><?php endif; ?>
        <?php if (!empty($tx['tax_id'])): ?><div class="text-xs text-stone-500">Tax ID: <?php echo SGDB::e($tx['tax_id']); ?></div><?php endif; ?>
      </div>
      <div class="sm:text-right">
        <div class="text-[10.5px] font-mono uppercase tracking-wider text-stone-400 mb-1">Payment Details</div>
        <div class="text-xs">Status: <strong class="uppercase"><?php echo SGDB::e($tx['status']); ?></strong></div>
        <div class="text-xs text-stone-500 mt-0.5">Method: <?php echo SGDB::e($tx['payment_method'] ?: $tx['tx_type']); ?></div>
        <div class="text-xs font-mono text-stone-500 mt-0.5">Ref: <?php echo SGDB::e($tx['reference_code'] ?: 'N/A'); ?></div>
      </div>
    </div>

    <table class="w-full my-8 text-sm">
      <thead>
        <tr class="border-b border-black/10 text-[10.5px] font-mono uppercase text-stone-400">
          <th class="text-left pb-3">Description</th>
          <th class="text-right pb-3">Amount (USD)</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td class="py-4 font-medium"><?php echo SGDB::e($tx['description']); ?></td>
          <td class="py-4 text-right font-mono font-semibold">$<?php echo number_format($amt, 2); ?></td>
        </tr>
      </tbody>
      <tfoot>
        <tr class="border-t border-black/15">
          <td class="pt-4 font-bold">Total</td>
          <td class="pt-4 text-right font-mono text-lg font-bold">$<?php echo number_format($amt, 2); ?> USD</td>
        </tr>
      </tfoot>
    </table>

    <div class="text-[11px] text-stone-400 pt-6 border-t border-black/10">
      Thank you for advertising on SocialGem. For billing questions, contact ads@socialgem.net.
    </div>
  </div>
</body>
</html>
