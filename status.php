<?php
/**
 * SocialGem Ads Platform — Public System Status Page (/status)
 */
require_once __DIR__ . '/includes/db.php';

$t0 = microtime(true);
$conn = SGDB::tryConn();
$dbLatencyMs = round((microtime(true) - $t0) * 1000, 1);
$dbOk = ($conn !== null);
$settings = SGDB::settings();

$services = [
    ['name' => 'Ad Auction & Delivery Engine',  'ok' => $dbOk && ($settings['platform_enabled'] ?? '1') === '1', 'detail' => $dbOk ? "DB {$dbLatencyMs}ms" : 'DB offline'],
    ['name' => 'Tidings Email Newsletter Ads',  'ok' => $dbOk && ($settings['tidings_email_ads_enabled'] ?? '1') === '1', 'detail' => 'Open pixel & signed redirector'],
    ['name' => 'Publisher Network Ad Tag',      'ok' => $dbOk && ($settings['publisher_network_enabled'] ?? '1') === '1', 'detail' => 'Story Ad & Interstitial'],
    ['name' => 'Open Journal Read Metering',    'ok' => $dbOk && ($settings['journal_monetization_enabled'] ?? '1') === '1', 'detail' => 'Category + Geo payout engine'],
    ['name' => 'Fraud Shield & Real Traffic',   'ok' => ($settings['fraud_shield_enabled'] ?? '1') === '1', 'detail' => 'Signed tokens, VPN & bot guard'],
    ['name' => 'Stripe Global Checkout',        'ok' => ($settings['stripe_enabled'] ?? '0') === '1', 'detail' => ($settings['stripe_enabled'] ?? '0') === '1' ? 'Active (USD)' : 'Standby'],
    ['name' => 'Paystack Nigeria Gateway',      'ok' => ($settings['paystack_enabled'] ?? '0') === '1', 'detail' => ($settings['paystack_enabled'] ?? '0') === '1' ? 'Active (NGN/USD)' : 'Standby'],
];
$allOk = $dbOk && ($settings['platform_enabled'] ?? '1') === '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>System Status &mdash; SocialGem Ads</title>
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-paper text-ink min-h-screen">
  <header class="border-b border-ink/10 bg-white/90 sticky top-0 z-30">
    <div class="max-w-3xl mx-auto px-6 h-[64px] flex items-center justify-between">
      <a href="./" class="font-semibold text-[15px] flex items-center gap-2.5"><img src="https://socialgem.org/logo.jpg" class="w-7 h-7 rounded-full ring-1 ring-ink/15" alt="SocialGem"><span>Ads</span><span class="text-[11px] font-normal text-zinc-400">/ Status</span></a>
      <a href="dashboard" class="sg-btn sg-btn-primary sg-btn-sm">Dashboard</a>
    </div>
  </header>
  <main class="max-w-3xl mx-auto px-6 py-12 space-y-6">
    <div class="sg-card p-6 flex items-center justify-between gap-4 <?php echo $allOk ? 'bg-emerald-50 border-emerald-200' : 'bg-amber-50 border-amber-200'; ?>">
      <div>
        <div class="text-xs font-mono uppercase tracking-widest <?php echo $allOk ? 'text-emerald-700' : 'text-amber-800'; ?>">Live Health Check</div>
        <h1 class="font-serif text-2xl sm:text-3xl font-bold mt-1"><?php echo $allOk ? 'All Core Systems Operational' : 'Degraded or Maintenance Mode'; ?></h1>
      </div>
      <span class="w-4 h-4 rounded-full <?php echo $allOk ? 'bg-emerald-500' : 'bg-amber-500'; ?> flex-shrink-0"></span>
    </div>

    <div class="sg-card divide-y divide-ink/[0.07] overflow-hidden">
      <?php foreach ($services as $s): ?>
        <div class="px-6 py-4 flex items-center justify-between gap-4">
          <div>
            <div class="font-semibold text-sm"><?php echo SGDB::e($s['name']); ?></div>
            <div class="text-xs text-stone-500"><?php echo SGDB::e($s['detail']); ?></div>
          </div>
          <span class="sg-badge <?php echo $s['ok'] ? 'sg-badge-active' : 'sg-badge-paused'; ?>"><?php echo $s['ok'] ? 'Operational' : 'Standby'; ?></span>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="text-center text-xs text-stone-400 font-mono">Checked at <?php echo gmdate('Y-m-d H:i:s'); ?> UTC</div>
  </main>
</body>
</html>
