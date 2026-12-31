<?php
/**
 * SocialGem Ads Platform — Printable Annual Tax, WHT & Earnings Statement
 * URL: /tax-statement?year=2026
 */
require_once __DIR__ . '/includes/auth.php';

$account = SGAuth::requireAuthPage();
$conn = SGDB::conn();
$aid = (int)$account['id'];
$year = max(2024, min((int)date('Y') + 1, (int)($_GET['year'] ?? date('Y'))));
$whtPct = max(0.0, min(35.0, (float)SGDB::setting('publisher_wht_pct', 0)));

$kyc = SGDB::tableExists('ad_publisher_kyc')
    ? ($conn->query("SELECT * FROM ad_publisher_kyc WHERE account_id = $aid LIMIT 1")->fetch_assoc() ?: [])
    : [];

$advSpend = (float)($conn->query("SELECT COALESCE(SUM(spend_usd),0) s FROM ad_daily_stats WHERE account_id = $aid AND YEAR(stat_date) = $year")->fetch_assoc()['s'] ?? 0);
$advDeposits = (float)($conn->query("SELECT COALESCE(SUM(amount_usd),0) d FROM ad_wallet_transactions WHERE account_id = $aid AND tx_type='deposit' AND status='completed' AND YEAR(created_at) = $year")->fetch_assoc()['d'] ?? 0);
$pubEarned = (float)($conn->query("SELECT COALESCE(SUM(earnings_usd),0) e FROM ad_publisher_daily_stats WHERE account_id = $aid AND YEAR(stat_date) = $year")->fetch_assoc()['e'] ?? 0);
$pubPaid = (float)($conn->query("SELECT COALESCE(SUM(amount_usd),0) p FROM ad_publisher_payouts WHERE account_id = $aid AND status='paid' AND YEAR(paid_at) = $year")->fetch_assoc()['p'] ?? 0);
$whtAmt = round($pubPaid * ($whtPct / 100.0), 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Annual Tax Statement <?php echo $year; ?> &mdash; SocialGem Ads</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Inter', sans-serif; background: #FAF9F6; color: #141312; }
    @media print { .no-print { display: none !important; } body { background: #fff; } .sheet { box-shadow: none !important; border: none !important; } }
  </style>
</head>
<body class="p-4 sm:p-10">
  <div class="max-w-2xl mx-auto mb-5 flex items-center justify-between no-print">
    <a href="team" class="text-xs font-semibold text-stone-600 hover:text-ink">&larr; Back to Team &amp; Tools</a>
    <button onclick="window.print()" class="px-5 py-2.5 rounded-full bg-[#141312] text-white text-xs font-semibold uppercase tracking-wider cursor-pointer hover:bg-[#007AFF]">Print / Save PDF</button>
  </div>

  <div class="sheet max-w-2xl mx-auto bg-white border border-black/10 rounded-[24px] p-8 sm:p-12 shadow-sm space-y-8">
    <div class="flex flex-wrap justify-between gap-4 pb-6 border-b border-black/10">
      <div>
        <div class="text-lg font-bold">SocialGem Ads Network</div>
        <div class="text-xs text-stone-500">Annual Account Tax &amp; Earnings Summary</div>
      </div>
      <div class="sm:text-right">
        <div class="text-[11px] font-mono uppercase text-stone-400">Tax Year</div>
        <div class="text-2xl font-mono font-bold"><?php echo $year; ?></div>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs pb-6 border-b border-black/10">
      <div>
        <div class="text-[10px] font-mono uppercase text-stone-400 mb-1">Account Holder</div>
        <div class="font-semibold text-sm"><?php echo SGDB::e($kyc['legal_name'] ?? ($account['business_name'] ?: $account['display_name'])); ?></div>
        <div class="text-stone-500 mt-0.5">@<?php echo SGDB::e($account['username']); ?> &middot; <?php echo SGDB::e($kyc['country'] ?? ($account['country'] ?: 'US')); ?></div>
        <?php if (!empty($kyc['address'])): ?><div class="text-stone-500"><?php echo SGDB::e($kyc['address']); ?></div><?php endif; ?>
      </div>
      <div class="sm:text-right">
        <div class="text-[10px] font-mono uppercase text-stone-400 mb-1">Tax Identifier</div>
        <div class="font-mono font-semibold"><?php echo SGDB::e($kyc['tax_id'] ?? ($account['tax_id'] ?: 'Not Provided')); ?></div>
        <div class="text-stone-500 mt-0.5">Generated: <?php echo date('M j, Y'); ?></div>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
      <div class="p-5 rounded-2xl bg-[#FAF9F6] border border-black/10 space-y-2 text-xs">
        <div class="text-[10px] font-mono uppercase text-stone-500">Advertiser Summary</div>
        <div class="flex justify-between"><span>Total Deposits</span><strong class="font-mono">$<?php echo number_format($advDeposits, 2); ?></strong></div>
        <div class="flex justify-between"><span>Total Ad Spend</span><strong class="font-mono">$<?php echo number_format($advSpend, 2); ?></strong></div>
      </div>
      <div class="p-5 rounded-2xl bg-[#FAF9F6] border border-black/10 space-y-2 text-xs">
        <div class="text-[10px] font-mono uppercase text-stone-500">Publisher Summary (Sites + Journals)</div>
        <div class="flex justify-between"><span>Gross Earnings</span><strong class="font-mono">$<?php echo number_format($pubEarned, 2); ?></strong></div>
        <div class="flex justify-between"><span>Total Paid Out</span><strong class="font-mono">$<?php echo number_format($pubPaid, 2); ?></strong></div>
        <div class="flex justify-between"><span>Est. Withholding (<?php echo $whtPct; ?>%)</span><strong class="font-mono">$<?php echo number_format($whtAmt, 2); ?></strong></div>
      </div>
    </div>

    <p class="text-[11px] text-stone-400">This summary is provided for bookkeeping and tax preparation (e.g., 1099-NEC / W-8BEN / local WHT filings). Consult a qualified tax advisor for jurisdiction-specific obligations.</p>
  </div>
</body>
</html>
