<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$accountId = (int)$account['id'];
$curr = strtoupper((string)($account['billing_currency'] ?? 'USD'));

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

$imps = (int)($kpi['impressions'] ?? 0);
$clks = (int)($kpi['clicks'] ?? 0);
$ctr = $imps > 0 ? round(($clks / $imps) * 100, 2) : 0.0;
$spent = (float)($kpi['spent'] ?? 0);
$avgCpc = $clks > 0 ? round($spent / $clks, 3) : 0.0;
$walletBal = (float)($account['wallet_balance_usd'] ?? 0);
$totalCamps = (int)($kpi['total_campaigns'] ?? 0);
$activeCamps = (int)($kpi['active_campaigns'] ?? 0);
$pendingCamps = (int)($kpi['pending_campaigns'] ?? 0);

$recentCamps = $conn->query("
    SELECT c.*,
           (SELECT headline FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS headline,
           (SELECT format FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS format,
           (SELECT billing_model FROM ad_sets s WHERE s.campaign_id = c.id ORDER BY s.id DESC LIMIT 1) AS billing_model
    FROM ad_campaigns c
    WHERE c.account_id = $accountId
    ORDER BY c.id DESC
    LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

$notifs = $conn->query("SELECT * FROM ad_notifications WHERE account_id = $accountId ORDER BY id DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);
$conn->query("UPDATE ad_notifications SET is_read = 1 WHERE account_id = $accountId AND is_read = 0");

sg_render_app_start([
    'title'    => 'Overview',
    'active'   => 'dashboard',
    'account'  => $account,
    'is_admin' => $isAdmin,
    'head'     => '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>',
]);
?>

<!-- Clean Page Header -->
<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
  <div>
    <h2 class="text-2xl sm:text-[26px] font-medium tracking-tight text-ink">
      Welcome back, <span class="font-serif italic font-normal"><?php echo SGDB::e($account['display_name'] ?: $account['username']); ?></span>
    </h2>
    <p class="text-[13px] text-zinc-500 mt-0.5">Campaign delivery across Tidings, SocialGem App, and partner websites.</p>
  </div>
  <div class="flex flex-wrap items-center gap-2">
    <a href="billing" class="sg-btn sg-btn-outline sg-btn-sm tnum">
      <span>Balance: <?php echo SGDB::fmtMoney($walletBal, 2, $curr); ?></span>
    </a>
    <a href="create-ad" class="sg-btn sg-btn-primary sg-btn-sm">
      <ion-icon name="add" class="text-[16px]"></ion-icon>
      <span>New Campaign</span>
    </a>
  </div>
</div>

<?php if ($walletBal <= 0 || $totalCamps === 0): ?>
<!-- Minimal Single-Line Setup Strip (no nested cards) -->
<div class="mb-6 px-4 py-3 rounded-xl bg-paper border border-ink/10 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-[13px]">
  <div class="text-zinc-600">
    <?php if ($walletBal <= 0): ?>
      <strong class="text-ink font-medium">Ready to launch?</strong> Add funds to your wallet or redeem <code class="font-mono text-xs bg-white px-1.5 py-0.5 rounded border border-ink/10">WELCOME25</code> for $25 starter credit.
    <?php else: ?>
      <strong class="text-ink font-medium">Wallet funded.</strong> Create your first Story Ad or Interstitial campaign to start reaching readers.
    <?php endif; ?>
  </div>
  <div class="flex items-center gap-3 flex-shrink-0 text-xs font-medium">
    <?php if ($walletBal <= 0): ?>
      <a href="billing" class="text-brand-blue hover:underline">Add funds &rarr;</a>
    <?php endif; ?>
    <?php if ($totalCamps === 0): ?>
      <a href="create-ad" class="text-ink hover:underline">Create campaign &rarr;</a>
    <?php endif; ?>
    <a href="journals" class="text-zinc-500 hover:text-ink">Monetize journals</a>
  </div>
</div>
<?php endif; ?>

<!-- Unified Hairline Metric Strip -->
<div class="sg-metric-strip mb-6">
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Impressions</div>
    <div class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5"><?php echo SGDB::fmtCompact($imps); ?></div>
    <div class="text-[12px] text-zinc-500 mt-1.5"><?php echo $activeCamps; ?> active<?php echo $pendingCamps > 0 ? ' &middot; ' . $pendingCamps . ' in review' : ''; ?></div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Clicks</div>
    <div class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5"><?php echo SGDB::fmtCompact($clks); ?></div>
    <div class="text-[12px] text-brand-blue font-medium mt-1.5 tnum"><?php echo $ctr; ?>% CTR &middot; <?php echo SGDB::fmtMoney($avgCpc, 3); ?> avg CPC</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Total Spend</div>
    <div class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5"><?php echo SGDB::fmtMoney($spent, 2, $curr); ?></div>
    <div class="text-[12px] text-zinc-500 mt-1.5"><?php echo $totalCamps; ?> campaign<?php echo $totalCamps === 1 ? '' : 's'; ?> total</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Wallet Balance</div>
    <div class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5"><?php echo SGDB::fmtMoney($walletBal, 2, $curr); ?></div>
    <div class="text-[12px] mt-1.5"><a href="billing" class="text-brand-blue hover:underline font-medium">Top up wallet &rarr;</a></div>
  </div>
</div>

<!-- Performance Chart + Activity Feed -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
  <div class="lg:col-span-8 sg-card p-5 sm:p-6">
    <div class="flex items-center justify-between gap-2 mb-5">
      <div>
        <h3 class="text-[14px] font-semibold text-ink">14-Day Delivery</h3>
        <p class="text-[12px] text-zinc-500 mt-0.5">Impressions and clicks over the last two weeks</p>
      </div>
      <a href="analytics" class="text-[12px] font-medium text-brand-blue hover:underline">View analytics &rarr;</a>
    </div>
    <div class="h-[230px] sm:h-[260px]"><canvas id="dashChart"></canvas></div>
  </div>

  <div id="notifications" class="lg:col-span-4 sg-card flex flex-col overflow-hidden">
    <div class="px-5 py-4 border-b border-ink/[0.08] flex items-center justify-between">
      <h3 class="text-[14px] font-semibold text-ink">Recent Activity</h3>
      <span class="text-[11px] text-zinc-400">Latest</span>
    </div>
    <div class="divide-y divide-ink/[0.06] flex-1">
      <?php if (empty($notifs)): ?>
        <div class="px-5 py-12 text-[13px] text-zinc-400 text-center">No recent updates.</div>
      <?php else: foreach ($notifs as $n): ?>
        <a href="<?php echo SGDB::e($n['link_url'] ?: '#'); ?>" class="block px-5 py-3.5 hover:bg-paper/70 transition-colors">
          <div class="flex items-baseline justify-between gap-2">
            <span class="text-[13px] font-medium text-ink truncate"><?php echo SGDB::e($n['title']); ?></span>
            <span class="text-[11px] text-zinc-400 flex-shrink-0 tnum"><?php echo date('M j', strtotime($n['created_at'])); ?></span>
          </div>
          <p class="text-[12px] text-zinc-500 mt-0.5 leading-relaxed line-clamp-2"><?php echo SGDB::e($n['message']); ?></p>
        </a>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>

<!-- Recent Campaigns -->
<div class="sg-card overflow-hidden">
  <div class="px-5 py-4 border-b border-ink/[0.08] flex items-center justify-between">
    <h3 class="text-[14px] font-semibold text-ink">Campaigns</h3>
    <a href="campaigns" class="text-[12px] font-medium text-brand-blue hover:underline">Manage all &rarr;</a>
  </div>
  <?php if (empty($recentCamps)): ?>
    <div class="px-6 py-12 text-center">
      <h4 class="text-[15px] font-semibold text-ink">No campaigns yet</h4>
      <p class="text-[13px] text-zinc-500 mt-1 mb-5 max-w-sm mx-auto">Reach engaged readers across Tidings, SocialGem App, and vetted partner websites.</p>
      <a href="create-ad" class="sg-btn sg-btn-primary sg-btn-sm">Create Campaign</a>
    </div>
  <?php else: ?>
    <!-- Mobile List -->
    <div class="md:hidden divide-y divide-ink/[0.07]">
      <?php foreach ($recentCamps as $c): ?>
        <a href="edit-campaign?id=<?php echo (int)$c['id']; ?>" class="block p-4 hover:bg-paper/50 transition-colors">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <div class="font-medium text-[14px] text-ink truncate"><?php echo SGDB::e($c['name']); ?></div>
              <div class="text-[12px] text-zinc-500 truncate mt-0.5"><?php echo SGDB::e($c['headline'] ?: $c['objective']); ?></div>
            </div>
            <span class="sg-badge sg-badge-<?php echo SGDB::e($c['status']); ?>"><?php echo SGDB::e(str_replace('_', ' ', $c['status'])); ?></span>
          </div>
          <div class="grid grid-cols-3 gap-2 mt-3 pt-2.5 border-t border-ink/[0.06] text-[12px] tnum">
            <div><span class="text-[11px] text-zinc-400 block">Impr.</span><span class="font-medium text-ink"><?php echo SGDB::fmtCompact($c['total_impressions']); ?></span></div>
            <div><span class="text-[11px] text-zinc-400 block">Clicks</span><span class="font-medium text-ink"><?php echo SGDB::fmtCompact($c['total_clicks']); ?></span></div>
            <div><span class="text-[11px] text-zinc-400 block">Spend</span><span class="font-medium text-ink"><?php echo SGDB::fmtMoney($c['spent_usd'], 2, $curr); ?></span></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
    <!-- Desktop Table -->
    <div class="hidden md:block overflow-x-auto">
      <table class="sg-table">
        <thead>
          <tr>
            <th>Campaign</th>
            <th>Format</th>
            <th>Status</th>
            <th>Model</th>
            <th class="text-right">Impressions</th>
            <th class="text-right">Clicks</th>
            <th class="text-right">Spend</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentCamps as $c): ?>
            <tr>
              <td>
                <a href="edit-campaign?id=<?php echo (int)$c['id']; ?>" class="font-medium text-ink hover:text-brand-blue transition-colors"><?php echo SGDB::e($c['name']); ?></a>
                <div class="text-[12px] text-zinc-500 truncate max-w-[260px]"><?php echo SGDB::e($c['headline'] ?: $c['objective']); ?></div>
              </td>
              <td class="text-[12px] text-zinc-600"><?php echo ($c['format'] ?? '') === 'interstitial' ? 'Interstitial' : 'Story Ad'; ?></td>
              <td><span class="sg-badge sg-badge-<?php echo SGDB::e($c['status']); ?>"><?php echo SGDB::e(str_replace('_', ' ', $c['status'])); ?></span></td>
              <td class="uppercase text-[12px] text-zinc-500"><?php echo SGDB::e($c['billing_model'] ?: 'cpc'); ?></td>
              <td class="text-right tnum text-[13px]"><?php echo number_format((int)$c['total_impressions']); ?></td>
              <td class="text-right tnum text-[13px]"><?php echo number_format((int)$c['total_clicks']); ?></td>
              <td class="text-right tnum text-[13px] font-medium"><?php echo SGDB::fmtMoney($c['spent_usd'], 2, $curr); ?></td>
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
        { label: 'Impressions', data: res.data.series.map(d => d.impressions), borderColor: '#111111', backgroundColor: 'rgba(17,17,17,0.04)', tension: 0.32, fill: true, borderWidth: 1.75, pointRadius: 0, pointHoverRadius: 4 },
        { label: 'Clicks', data: res.data.series.map(d => d.clicks), borderColor: '#007AFF', tension: 0.32, fill: false, borderWidth: 1.75, pointRadius: 0, pointHoverRadius: 4 }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 6, font: { size: 11 } } }
      },
      scales: {
        x: { grid: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } },
        y: { beginAtZero: true, grid: { color: 'rgba(17,17,17,0.05)' }, border: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } }
      }
    }
  });
})();
</script>
HTML;
sg_render_app_end('', $extraScripts);
