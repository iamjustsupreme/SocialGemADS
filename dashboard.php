<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$accountId = (int)$account['id'];
$curr = strtoupper((string)($account['billing_currency'] ?? 'USD'));

// Aggregate KPIs
$kpi = $conn->query("
    SELECT
        COUNT(*) AS total_campaigns,
        SUM(status='active') AS active_campaigns,
        SUM(status='pending_review') AS pending_campaigns,
        COALESCE(SUM(total_impressions),0) AS impressions,
        COALESCE(SUM(total_clicks),0) AS clicks,
        COALESCE(SUM(spent_usd),0) AS spent
    FROM ad_campaigns WHERE account_id = $accountId
")->fetch_assoc();

$blockedClicks = (int)($conn->query("SELECT COALESCE(SUM(invalid_clicks),0) c FROM ad_creatives WHERE account_id = $accountId")->fetch_assoc()['c'] ?? 0);
$pubEarned = (float)($conn->query("SELECT COALESCE(SUM(earnings_usd),0) e FROM ad_publisher_daily_stats WHERE account_id = $accountId")->fetch_assoc()['e'] ?? 0);

$imps = (int)($kpi['impressions'] ?? 0);
$clks = (int)($kpi['clicks'] ?? 0);
$ctr = $imps > 0 ? round(($clks / $imps) * 100, 2) : 0.0;
$spent = (float)($kpi['spent'] ?? 0);
$avgCpc = $clks > 0 ? round($spent / $clks, 3) : 0.0;
$walletBal = (float)($account['wallet_balance_usd'] ?? 0);
$totalCamps = (int)($kpi['total_campaigns'] ?? 0);

$recentCamps = $conn->query("
    SELECT c.*,
           (SELECT review_status FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS review_status,
           (SELECT headline FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS headline,
           (SELECT format FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS format,
           (SELECT billing_model FROM ad_sets s WHERE s.campaign_id = c.id ORDER BY s.id DESC LIMIT 1) AS billing_model
    FROM ad_campaigns c
    WHERE c.account_id = $accountId
    ORDER BY c.id DESC
    LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

$notifs = $conn->query("SELECT * FROM ad_notifications WHERE account_id = $accountId ORDER BY id DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
$conn->query("UPDATE ad_notifications SET is_read = 1 WHERE account_id = $accountId AND is_read = 0");

sg_render_app_start([
    'title'    => 'Overview',
    'active'   => 'dashboard',
    'account'  => $account,
    'is_admin' => $isAdmin,
    'head'     => '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>',
]);
?>

<!-- Hero Greeting + Quick Actions -->
<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
  <div>
    <div class="text-[10.5px] font-mono uppercase tracking-[0.22em] text-stone-400">Advertiser &amp; Publisher Hub</div>
    <h2 class="text-2xl sm:text-3xl font-light tracking-tight text-ink mt-1">
      Welcome back, <span class="font-serif italic"><?php echo SGDB::e($account['display_name'] ?: $account['username']); ?></span>.
    </h2>
  </div>
  <div class="flex flex-wrap items-center gap-2">
    <a href="billing" class="sg-btn sg-btn-outline sg-btn-sm tnum">
      <ion-icon name="wallet-outline" class="text-[15px] text-brand-blue"></ion-icon>
      <span><?php echo SGDB::fmtMoney($walletBal, 2, $curr); ?></span>
    </a>
    <a href="create-ad" class="sg-btn sg-btn-primary sg-btn-sm">
      <ion-icon name="add" class="text-[16px]"></ion-icon>
      <span>Launch Campaign</span>
    </a>
  </div>
</div>

<!-- Quick Action Tiles (2x2 mobile, 4-col desktop) -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
  <a href="create-ad" class="sg-card sg-card-hover p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-ink text-white flex items-center justify-center flex-shrink-0"><ion-icon name="rocket-outline" class="text-[19px]"></ion-icon></div>
    <div class="min-w-0"><div class="text-xs font-semibold text-ink truncate">New Campaign</div><div class="text-[11px] text-stone-500 truncate">Story &amp; Interstitial</div></div>
  </a>
  <a href="billing" class="sg-card sg-card-hover p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center flex-shrink-0"><ion-icon name="card-outline" class="text-[19px]"></ion-icon></div>
    <div class="min-w-0"><div class="text-xs font-semibold text-ink truncate">Top Up Wallet</div><div class="text-[11px] text-stone-500 truncate">Stripe &amp; Paystack</div></div>
  </a>
  <a href="publishers" class="sg-card sg-card-hover p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center flex-shrink-0"><ion-icon name="globe-outline" class="text-[19px]"></ion-icon></div>
    <div class="min-w-0"><div class="text-xs font-semibold text-ink truncate">Monetize &amp; Earn</div><div class="text-[11px] text-stone-500 truncate tnum"><?php echo SGDB::fmtMoney($pubEarned); ?> earned</div></div>
  </a>
  <a href="analytics" class="sg-card sg-card-hover p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center flex-shrink-0"><ion-icon name="bar-chart-outline" class="text-[19px]"></ion-icon></div>
    <div class="min-w-0"><div class="text-xs font-semibold text-ink truncate">Full Analytics</div><div class="text-[11px] text-stone-500 truncate">Hourly, Geo &amp; CSV</div></div>
  </a>
</div>

<?php if ($walletBal <= 0 || $totalCamps === 0): ?>
<!-- Account Launch Checklist -->
<div class="sg-card p-5 mb-6 bg-gradient-to-r from-white to-[#FAF9F6] border-ink/15">
  <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <span class="text-xs font-bold uppercase tracking-[0.14em] text-ink">Quick Start Checklist</span>
    <span class="text-[11px] text-stone-500">Ready in 2 minutes</span>
  </div>
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
    <a href="billing" class="flex items-center gap-2.5 p-3 rounded-xl border <?php echo $walletBal > 0 ? 'bg-emerald-50/70 border-emerald-200 text-emerald-900' : 'bg-white border-ink/10 hover:border-ink'; ?>">
      <ion-icon name="<?php echo $walletBal > 0 ? 'checkmark-circle' : 'ellipse-outline'; ?>" class="text-[18px] <?php echo $walletBal > 0 ? 'text-emerald-600' : 'text-stone-400'; ?>"></ion-icon>
      <div><div class="font-semibold">Fund Wallet</div><div class="text-[11px] opacity-75">Or use code WELCOME25</div></div>
    </a>
    <a href="create-ad" class="flex items-center gap-2.5 p-3 rounded-xl border <?php echo $totalCamps > 0 ? 'bg-emerald-50/70 border-emerald-200 text-emerald-900' : 'bg-white border-ink/10 hover:border-ink'; ?>">
      <ion-icon name="<?php echo $totalCamps > 0 ? 'checkmark-circle' : 'ellipse-outline'; ?>" class="text-[18px] <?php echo $totalCamps > 0 ? 'text-emerald-600' : 'text-stone-400'; ?>"></ion-icon>
      <div><div class="font-semibold">Create First Campaign</div><div class="text-[11px] opacity-75">Pick interests &amp; creative</div></div>
    </a>
    <a href="publishers?tab=journals" class="flex items-center gap-2.5 p-3 rounded-xl border bg-white border-ink/10 hover:border-ink">
      <ion-icon name="sparkles-outline" class="text-[18px] text-brand-blue"></ion-icon>
      <div><div class="font-semibold">Monetize Your Content</div><div class="text-[11px] text-stone-500">Sites &amp; 50+ follower journals</div></div>
    </a>
  </div>
</div>
<?php endif; ?>

<!-- KPI Strip -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4 mb-6">
  <div class="sg-kpi">
    <div class="flex items-center justify-between">
      <span class="text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500">Impressions</span>
      <span class="w-7 h-7 rounded-lg bg-paper flex items-center justify-center text-stone-500"><ion-icon name="eye-outline" class="text-[15px]"></ion-icon></span>
    </div>
    <div class="sg-kpi-val text-2xl sm:text-3xl font-light text-ink mt-2"><?php echo SGDB::fmtCompact($imps); ?></div>
    <div class="text-[11px] text-stone-500 mt-1.5"><?php echo (int)($kpi['active_campaigns'] ?? 0); ?> live &middot; <?php echo (int)($kpi['pending_campaigns'] ?? 0); ?> in review</div>
  </div>
  <div class="sg-kpi">
    <div class="flex items-center justify-between">
      <span class="text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500">Valid Clicks</span>
      <span class="w-7 h-7 rounded-lg bg-blue-50 flex items-center justify-center text-brand-blue"><ion-icon name="hand-left-outline" class="text-[15px]"></ion-icon></span>
    </div>
    <div class="sg-kpi-val text-2xl sm:text-3xl font-light text-ink mt-2"><?php echo SGDB::fmtCompact($clks); ?></div>
    <div class="text-[11px] text-brand-blue font-semibold mt-1.5 tnum"><?php echo $ctr; ?>% CTR &middot; <?php echo SGDB::fmtMoney($avgCpc, 3); ?> CPC</div>
  </div>
  <div class="sg-kpi">
    <div class="flex items-center justify-between">
      <span class="text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500">Total Spend</span>
      <span class="w-7 h-7 rounded-lg bg-paper flex items-center justify-center text-ink"><ion-icon name="trending-up-outline" class="text-[15px]"></ion-icon></span>
    </div>
    <div class="sg-kpi-val text-2xl sm:text-3xl font-light text-ink mt-2"><?php echo SGDB::fmtMoney($spent, 2, $curr); ?></div>
    <div class="text-[11px] text-stone-500 mt-1.5 tnum">Bal: <?php echo SGDB::fmtMoney($walletBal, 2, $curr); ?></div>
  </div>
  <div class="sg-kpi bg-emerald-50/40 border-emerald-200/80">
    <div class="flex items-center justify-between">
      <span class="text-[10px] font-mono uppercase tracking-[0.16em] text-emerald-800">Fraud Shield</span>
      <span class="w-7 h-7 rounded-lg bg-emerald-100 flex items-center justify-center text-emerald-700"><ion-icon name="shield-checkmark-outline" class="text-[15px]"></ion-icon></span>
    </div>
    <div class="sg-kpi-val text-2xl sm:text-3xl font-light text-emerald-900 mt-2"><?php echo SGDB::fmtCompact($blockedClicks); ?></div>
    <div class="text-[11px] text-emerald-700 font-medium mt-1.5">Invalid clicks blocked</div>
  </div>
</div>

<!-- Chart + Activity -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
  <div class="lg:col-span-8 sg-card p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
      <div>
        <h3 class="text-sm font-semibold text-ink">14-Day Delivery</h3>
        <p class="text-xs text-stone-500">Verified impressions and clicks across Tidings, App &amp; Publisher Network</p>
      </div>
      <a href="analytics" class="text-xs font-semibold text-brand-blue hover:underline">Deep Analytics &rarr;</a>
    </div>
    <div class="h-[240px] sm:h-[265px]"><canvas id="dashChart"></canvas></div>
  </div>

  <div id="notifications" class="lg:col-span-4 sg-card p-5 sm:p-6 flex flex-col">
    <div class="flex items-center justify-between mb-4">
      <h3 class="text-sm font-semibold text-ink">Recent Updates</h3>
      <span class="text-[10px] font-mono uppercase tracking-wider text-stone-400">Live</span>
    </div>
    <div class="space-y-2.5 flex-1">
      <?php if (empty($notifs)): ?>
        <div class="text-sm text-stone-400 py-8 text-center">You&rsquo;re all caught up.</div>
      <?php else: foreach ($notifs as $n): ?>
        <a href="<?php echo SGDB::e($n['link_url'] ?: '#'); ?>" class="block p-3.5 rounded-2xl bg-paper border border-ink/[0.06] hover:border-ink/20 transition-colors">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold text-ink"><?php echo SGDB::e($n['title']); ?></span>
            <span class="text-[10px] font-mono text-stone-400 flex-shrink-0"><?php echo date('M j', strtotime($n['created_at'])); ?></span>
          </div>
          <p class="text-xs text-stone-600 mt-1 leading-relaxed"><?php echo SGDB::e($n['message']); ?></p>
        </a>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>

<!-- Recent Campaigns (Mobile Cards + Desktop Table) -->
<div class="sg-card overflow-hidden">
  <div class="px-5 sm:px-6 py-4 border-b border-ink/10 flex items-center justify-between">
    <h3 class="text-sm font-semibold text-ink">Recent Campaigns</h3>
    <a href="campaigns" class="text-xs font-semibold text-brand-blue hover:underline">Manage All &rarr;</a>
  </div>
  <?php if (empty($recentCamps)): ?>
    <div class="p-10 sm:p-12 text-center">
      <div class="w-12 h-12 rounded-2xl bg-paper border border-ink/10 flex items-center justify-center mx-auto mb-3">
        <ion-icon name="megaphone-outline" class="text-[22px] text-brand-blue"></ion-icon>
      </div>
      <h4 class="font-serif text-xl font-semibold text-ink">Launch your first campaign</h4>
      <p class="text-sm text-stone-500 mt-1 mb-5 max-w-sm mx-auto">Reach engaged readers on Tidings, SocialGem App, and vetted partner websites.</p>
      <a href="create-ad" class="sg-btn sg-btn-primary">Create Campaign</a>
    </div>
  <?php else: ?>
    <!-- Mobile Card List -->
    <div class="md:hidden divide-y divide-ink/[0.07]">
      <?php foreach ($recentCamps as $c): ?>
        <div class="p-4 space-y-2.5">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <div class="font-semibold text-sm text-ink truncate"><?php echo SGDB::e($c['name']); ?></div>
              <div class="text-xs text-stone-500 truncate"><?php echo SGDB::e($c['headline'] ?: $c['objective']); ?></div>
            </div>
            <span class="sg-badge sg-badge-<?php echo SGDB::e($c['status']); ?>"><?php echo SGDB::e(str_replace('_', ' ', $c['status'])); ?></span>
          </div>
          <div class="grid grid-cols-3 gap-2 pt-2 border-t border-ink/[0.06] text-xs tnum">
            <div><span class="text-[10px] text-stone-400 block">Impr.</span><strong><?php echo SGDB::fmtCompact($c['total_impressions']); ?></strong></div>
            <div><span class="text-[10px] text-stone-400 block">Clicks</span><strong><?php echo SGDB::fmtCompact($c['total_clicks']); ?></strong></div>
            <div><span class="text-[10px] text-stone-400 block">Spend</span><strong><?php echo SGDB::fmtMoney($c['spent_usd'], 2, $curr); ?></strong></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <!-- Desktop Table -->
    <div class="hidden md:block overflow-x-auto">
      <table class="sg-table">
        <thead><tr><th>Campaign</th><th>Format</th><th>Status</th><th>Model</th><th>Impressions</th><th>Clicks</th><th>Spend</th></tr></thead>
        <tbody>
          <?php foreach ($recentCamps as $c): ?>
            <tr>
              <td>
                <div class="font-semibold text-ink"><?php echo SGDB::e($c['name']); ?></div>
                <div class="text-xs text-stone-500 truncate max-w-[260px]"><?php echo SGDB::e($c['headline'] ?: $c['objective']); ?></div>
              </td>
              <td><span class="sg-badge sg-badge-blue"><?php echo ($c['format'] ?? '') === 'interstitial' ? 'Interstitial' : 'Story Ad'; ?></span></td>
              <td><span class="sg-badge sg-badge-<?php echo SGDB::e($c['status']); ?>"><?php echo SGDB::e(str_replace('_', ' ', $c['status'])); ?></span></td>
              <td class="uppercase font-mono text-xs text-stone-600"><?php echo SGDB::e($c['billing_model'] ?: 'cpc'); ?></td>
              <td class="font-mono text-xs"><?php echo number_format((int)$c['total_impressions']); ?></td>
              <td class="font-mono text-xs"><?php echo number_format((int)$c['total_clicks']); ?></td>
              <td class="font-mono text-xs font-semibold"><?php echo SGDB::fmtMoney($c['spent_usd'], 2, $curr); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
(async function() {
  const res = await SGAds.api('api/analytics.php?days=14');
  if (!res.ok || !res.data.series) return;
  const labels = res.data.series.map(d => d.date.slice(5));
  new Chart(document.getElementById('dashChart').getContext('2d'), {
    type: 'line',
    data: {
      labels,
      datasets: [
        { label: 'Impressions', data: res.data.series.map(d => d.impressions), borderColor: '#141312', backgroundColor: 'rgba(20,19,18,0.05)', tension: 0.35, fill: true, borderWidth: 2, pointRadius: 2 },
        { label: 'Clicks', data: res.data.series.map(d => d.clicks), borderColor: '#007AFF', tension: 0.35, fill: false, borderWidth: 2, pointRadius: 3 }
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { position: 'top', align: 'end', labels: { boxWidth: 10, font: { size: 11 } } } },
      scales: { x: { grid: { display: false }, ticks: { font: { size: 10 } } }, y: { beginAtZero: true, grid: { color: 'rgba(20,19,18,0.06)' }, ticks: { font: { size: 10 } } } }
    }
  });
})();
</script>
HTML;
sg_render_app_end('', $extraScripts);
