<?php
/**
 * SocialGem Ads Platform — Printable Negative Credit Note PDF (/credit-note?id=...)
 */
require_once __DIR__ . '/includes/auth.php';
$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$rid = (int)($_GET['id'] ?? 0);
$aid = (int)$account['id'];

$where = $isAdmin ? "r.id = $rid" : "r.id = $rid AND r.account_id = $aid";
$ref = $conn->query("SELECT r.*, acc.display_name, acc.business_name, acc.username, acc.contact_email FROM ad_refund_requests r INNER JOIN ad_accounts acc ON acc.id = r.account_id WHERE $where LIMIT 1")->fetch_assoc();
if (!$ref) { http_response_code(404); exit('Credit note not found.'); }
$cn = $ref['credit_note_number'] ?: ('SG-CN-' . str_pad((string)$ref['id'], 6, '0', STR_PAD_LEFT));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Credit Note <?php echo SGDB::e($cn); ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>@media print { .no-print { display:none!important; } }</style>
</head>
<body class="bg-[#FAF9F6] text-[#141312] p-6 sm:p-10 font-sans">
  <div class="max-w-xl mx-auto mb-4 flex justify-between no-print">
    <a href="power-tools" class="text-xs font-semibold text-stone-600">&larr; Back</a>
    <button onclick="window.print()" class="px-4 py-2 rounded-full bg-black text-white text-xs font-semibold uppercase cursor-pointer">Print / Save PDF</button>
  </div>
  <div class="max-w-xl mx-auto bg-white border border-black/10 rounded-3xl p-8 space-y-6">
    <div class="flex justify-between border-b border-black/10 pb-5">
      <div><div class="font-bold text-lg">SocialGem Ads</div><div class="text-xs text-stone-500">Credit Note / Refund Receipt</div></div>
      <div class="text-right font-mono"><div class="text-xs text-stone-400">CREDIT NOTE</div><div class="font-bold"><?php echo SGDB::e($cn); ?></div></div>
    </div>
    <div class="text-xs space-y-1">
      <div><strong>Issued To:</strong> <?php echo SGDB::e($ref['business_name'] ?: $ref['display_name']); ?> (@<?php echo SGDB::e($ref['username']); ?>)</div>
      <div><strong>Status:</strong> <span class="uppercase font-semibold"><?php echo SGDB::e($ref['status']); ?></span></div>
      <div><strong>Reason:</strong> <?php echo SGDB::e($ref['reason']); ?></div>
    </div>
    <div class="border-t border-b border-black/10 py-4 flex justify-between items-center">
      <span class="text-sm font-medium">Wallet Refund Credit</span>
      <span class="font-mono text-xl font-bold text-red-700">-$<?php echo number_format((float)$ref['amount_usd'], 2); ?> USD</span>
    </div>
    <p class="text-[11px] text-stone-400">Issued by SocialGem Ads Billing &middot; ads@socialgem.net</p>
  </div>
</body>
</html>
