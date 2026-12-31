<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$aid = (int)$account['id'];
$myCampaigns = $conn->query("SELECT id, name FROM ad_campaigns WHERE account_id = $aid ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);

sg_render_app_start([
    'title'    => 'Analytics',
    'active'   => 'analytics',
    'account'  => $account,
    'is_admin' => $isAdmin,
    'head'     => '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>',
]);
?>

<!-- Clean Header & Filters -->
<div class="flex flex-col md:flex-row md:items-center justify-between gap-3 mb-6">
  <div class="sg-tab-strip">
    <?php foreach ([7 => '7D', 14 => '14D', 30 => '30D', 90 => '90D'] as $d => $label): ?>
      <button type="button" data-days="<?php echo $d; ?>" onclick="setDays(<?php echo $d; ?>)"
        class="day-btn px-3.5 py-1.5 rounded-full text-[12px] font-medium border transition-colors cursor-pointer <?php echo $d === 30 ? 'bg-ink text-white border-ink' : 'bg-white text-zinc-600 border-ink/15 hover:border-ink'; ?>">
        <?php echo $label; ?>
      </button>
    <?php endforeach; ?>
  </div>
  <div class="flex items-center gap-2">
    <select id="camp-filter" onchange="loadAnalytics()" class="sg-select flex-1 md:w-[210px] py-1.5 text-[12.5px]">
      <option value="0">All Campaigns</option>
      <?php foreach ($myCampaigns as $mc): ?>
        <option value="<?php echo (int)$mc['id']; ?>"><?php echo SGDB::e($mc['name']); ?></option>
      <?php endforeach; ?>
    </select>
    <a id="csv-link" href="api/analytics.php?days=30&export=csv" class="sg-btn sg-btn-outline sg-btn-sm flex-shrink-0">
      <ion-icon name="download-outline" class="text-[15px]"></ion-icon>
      <span class="hidden sm:inline">Export CSV</span>
    </a>
  </div>
</div>

<!-- Unified 4-Column Metric Strip -->
<div class="sg-metric-strip mb-6">
  <div class="sg-metric-cell">
    <div class="flex items-center justify-between text-[12px] text-zinc-500 font-medium">
      <span>Impressions</span>
      <span id="d-imp" class="text-[11px] font-medium tnum"></span>
    </div>
    <div id="k-imp" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">0</div>
    <div id="k-uniq" class="text-[12px] text-zinc-500 mt-1.5">0 unique readers</div>
  </div>
  <div class="sg-metric-cell">
    <div class="flex items-center justify-between text-[12px] text-zinc-500 font-medium">
      <span>Clicks</span>
      <span id="d-clk" class="text-[11px] font-medium tnum"></span>
    </div>
    <div id="k-clk" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">0</div>
    <div id="k-ctr" class="text-[12px] text-brand-blue font-medium mt-1.5 tnum">0% CTR</div>
  </div>
  <div class="sg-metric-cell">
    <div class="flex items-center justify-between text-[12px] text-zinc-500 font-medium">
      <span>Total Spend</span>
      <span id="d-spd" class="text-[11px] font-medium tnum"></span>
    </div>
    <div id="k-spd" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div id="k-cost" class="text-[12px] text-zinc-500 mt-1.5 tnum">$0.00 CPC &middot; $0.00 CPM</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Viewability</div>
    <div id="k-vr" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">0%</div>
    <div class="text-[12px] text-zinc-500 mt-1.5 tnum">
      <span id="k-view">0</span> viewable &middot; <span id="k-dwell">0s</span> dwell
    </div>
  </div>
</div>

<!-- Main Trend Chart + Format Breakdown -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
  <div class="lg:col-span-8 sg-card p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-5">
      <h3 class="text-[14px] font-semibold text-ink">Performance Over Time</h3>
      <div class="flex gap-1.5" id="metric-toggles">
        <button type="button" onclick="setSeriesMode('volume')" data-m="volume" class="m-btn px-3 py-1 rounded-full text-[11.5px] font-medium bg-ink text-white cursor-pointer">Impr. &amp; Clicks</button>
        <button type="button" onclick="setSeriesMode('efficiency')" data-m="efficiency" class="m-btn px-3 py-1 rounded-full text-[11.5px] font-medium bg-paper text-zinc-600 cursor-pointer">CTR % &amp; Spend</button>
      </div>
    </div>
    <div class="h-[260px] sm:h-[290px]"><canvas id="mainChart"></canvas></div>
  </div>
  <div class="lg:col-span-4 sg-card p-5 sm:p-6 flex flex-col justify-between">
    <div>
      <h3 class="text-[14px] font-semibold text-ink mb-4">By Format</h3>
      <div class="h-[190px] flex items-center justify-center"><canvas id="formatChart"></canvas></div>
    </div>
    <div id="format-legend" class="mt-5 pt-4 border-t border-ink/[0.07] space-y-2.5 text-[12.5px]"></div>
  </div>
</div>

<!-- Timing Charts: Hourly & Day of Week -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
  <div class="lg:col-span-8 sg-card p-5 sm:p-6">
    <h3 class="text-[14px] font-semibold text-ink">Hourly Engagement (UTC)</h3>
    <p class="text-[12px] text-zinc-500 mt-0.5 mb-4">Clicks distributed across each hour of the day</p>
    <div class="h-[210px]"><canvas id="hourChart"></canvas></div>
  </div>
  <div class="lg:col-span-4 sg-card p-5 sm:p-6">
    <h3 class="text-[14px] font-semibold text-ink">By Day of Week</h3>
    <p class="text-[12px] text-zinc-500 mt-0.5 mb-4">Clicks distributed Sun&ndash;Sat</p>
    <div class="h-[210px]"><canvas id="dowChart"></canvas></div>
  </div>
</div>

<!-- Placement & Campaign Breakdowns -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
  <div class="lg:col-span-5 sg-card overflow-hidden">
    <div class="px-5 py-4 border-b border-ink/[0.08]"><h3 class="text-[14px] font-semibold text-ink">By Placement</h3></div>
    <div class="overflow-x-auto">
      <table class="sg-table">
        <thead><tr><th>Placement</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th><th class="text-right">CTR</th><th class="text-right">Spend</th></tr></thead>
        <tbody id="tb-placement"></tbody>
      </table>
    </div>
  </div>
  <div class="lg:col-span-7 sg-card overflow-hidden">
    <div class="px-5 py-4 border-b border-ink/[0.08]"><h3 class="text-[14px] font-semibold text-ink">Campaign Leaderboard</h3></div>
    <div class="overflow-x-auto">
      <table class="sg-table">
        <thead><tr><th>Campaign</th><th>Format</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th><th class="text-right">CTR</th><th class="text-right">Spend</th></tr></thead>
        <tbody id="tb-campaigns"></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Audience Breakdowns: Countries, Devices, Reader Moods -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/[0.08]"><h3 class="text-[13px] font-semibold text-ink">Top Countries</h3></div>
    <div class="overflow-x-auto">
      <table class="sg-table"><thead><tr><th>Country</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th></tr></thead><tbody id="tb-country"></tbody></table>
    </div>
  </div>
  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/[0.08]"><h3 class="text-[13px] font-semibold text-ink">Devices</h3></div>
    <div class="overflow-x-auto">
      <table class="sg-table"><thead><tr><th>Device</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th></tr></thead><tbody id="tb-device"></tbody></table>
    </div>
  </div>
  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/[0.08]"><h3 class="text-[13px] font-semibold text-ink">Reader Moods</h3></div>
    <div class="overflow-x-auto">
      <table class="sg-table"><thead><tr><th>Mood</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th></tr></thead><tbody id="tb-mood"></tbody></table>
    </div>
  </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
let currentDays = 30;
let seriesMode = 'volume';
let lastData = null;
let charts = {};

function fmtDelta(elId, val) {
  const el = document.getElementById(elId);
  if (!el) return;
  const n = Number(val || 0);
  if (n === 0) { el.innerText = ''; return; }
  el.innerText = (n > 0 ? '+' : '') + n + '%';
  el.className = 'text-[11px] font-medium tnum ' + (n > 0 ? 'text-emerald-600' : 'text-red-600');
}

function setDays(d) {
  currentDays = d;
  document.querySelectorAll('.day-btn').forEach(b => {
    const a = Number(b.getAttribute('data-days')) === d;
    b.className = a
      ? 'day-btn px-3.5 py-1.5 rounded-full text-[12px] font-medium border transition-colors cursor-pointer bg-ink text-white border-ink'
      : 'day-btn px-3.5 py-1.5 rounded-full text-[12px] font-medium border transition-colors cursor-pointer bg-white text-zinc-600 border-ink/15 hover:border-ink';
  });
  loadAnalytics();
}

function setSeriesMode(mode) {
  seriesMode = mode;
  document.querySelectorAll('.m-btn').forEach(b => {
    const a = b.getAttribute('data-m') === mode;
    b.className = a
      ? 'm-btn px-3 py-1 rounded-full text-[11.5px] font-medium bg-ink text-white cursor-pointer'
      : 'm-btn px-3 py-1 rounded-full text-[11.5px] font-medium bg-paper text-zinc-600 cursor-pointer';
  });
  if (lastData) renderMainChart(lastData.series);
}

function renderMainChart(series) {
  if (charts.main) charts.main.destroy();
  const labels = series.map(x => x.date.slice(5));
  const datasets = seriesMode === 'volume'
    ? [
        { label: 'Impressions', data: series.map(x => x.impressions), borderColor: '#111111', backgroundColor: 'rgba(17,17,17,0.04)', fill: true, tension: 0.32, borderWidth: 1.75, pointRadius: 0, pointHoverRadius: 4 },
        { label: 'Clicks', data: series.map(x => x.clicks), borderColor: '#007AFF', tension: 0.32, borderWidth: 1.75, pointRadius: 0, pointHoverRadius: 4 }
      ]
    : [
        { label: 'CTR %', data: series.map(x => x.ctr), borderColor: '#007AFF', tension: 0.32, borderWidth: 1.75, pointRadius: 0, pointHoverRadius: 4 },
        { label: 'Spend ($)', data: series.map(x => x.spend), borderColor: '#16A34A', tension: 0.32, borderWidth: 1.75, pointRadius: 0, pointHoverRadius: 4 }
      ];
  charts.main = new Chart(document.getElementById('mainChart'), {
    type: 'line',
    data: { labels, datasets },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 6, font: { size: 11 } } } },
      scales: {
        x: { grid: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } },
        y: { beginAtZero: true, grid: { color: 'rgba(17,17,17,0.05)' }, border: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } }
      }
    }
  });
}

function emptyRow(cols, msg = 'No data yet') {
  return `<tr><td colspan="${cols}" class="text-center py-8 text-[12.5px] text-zinc-400">${msg}</td></tr>`;
}

async function loadAnalytics() {
  const cid = document.getElementById('camp-filter').value || 0;
  document.getElementById('csv-link').href = `api/analytics.php?days=${currentDays}&campaign_id=${cid}&export=csv`;
  const res = await SGAds.api(`api/analytics.php?days=${currentDays}&campaign_id=${cid}`);
  if (!res.ok) return;
  lastData = res.data;
  const t = res.data.totals;

  document.getElementById('k-imp').innerText = SGAds.fmtCompact(t.impressions);
  document.getElementById('k-uniq').innerText = SGAds.fmtCompact(t.unique_readers) + ' unique readers';
  document.getElementById('k-clk').innerText = SGAds.fmtCompact(t.clicks);
  document.getElementById('k-ctr').innerText = t.ctr_pct + '% CTR';
  document.getElementById('k-spd').innerText = SGAds.fmtMoney(t.spend_usd);
  document.getElementById('k-cost').innerText = SGAds.fmtMoney(t.avg_cpc_usd, 3) + ' CPC · ' + SGAds.fmtMoney(t.avg_cpm_usd) + ' CPM';
  document.getElementById('k-view').innerText = SGAds.fmtCompact(t.viewable);
  document.getElementById('k-vr').innerText = t.viewability_pct + '%';
  document.getElementById('k-dwell').innerText = t.avg_dwell_sec + 's';
  fmtDelta('d-imp', t.deltas.impressions);
  fmtDelta('d-clk', t.deltas.clicks);
  fmtDelta('d-spd', t.deltas.spend);

  renderMainChart(res.data.series);

  // Format Doughnut
  const fmts = res.data.formats || [];
  if (charts.fmt) charts.fmt.destroy();
  charts.fmt = new Chart(document.getElementById('formatChart'), {
    type: 'doughnut',
    data: {
      labels: fmts.length ? fmts.map(f => f.ad_format === 'interstitial' ? 'Interstitial' : 'Story Ad') : ['No Data'],
      datasets: [{ data: fmts.length ? fmts.map(f => Number(f.imps)) : [1], backgroundColor: ['#111111', '#007AFF'], borderWidth: 0 }]
    },
    options: { responsive: true, maintainAspectRatio: false, cutout: '70%', plugins: { legend: { display: false } } }
  });
  document.getElementById('format-legend').innerHTML = fmts.map((f, i) => {
    const lbl = f.ad_format === 'interstitial' ? 'Interstitial' : 'Story Ad';
    const ctr = f.imps > 0 ? ((f.clks / f.imps) * 100).toFixed(2) : '0.00';
    return `<div class="flex items-center justify-between"><span class="flex items-center gap-2 text-zinc-700"><span class="w-2 h-2 rounded-full" style="background:${i===0?'#111111':'#007AFF'}"></span>${lbl}</span><span class="tnum text-zinc-500">${Number(f.imps).toLocaleString()} &middot; ${ctr}%</span></div>`;
  }).join('') || '<div class="text-zinc-400 text-center text-[12px]">No impressions recorded yet.</div>';

  // Hourly Chart
  if (charts.hr) charts.hr.destroy();
  charts.hr = new Chart(document.getElementById('hourChart'), {
    type: 'bar',
    data: { labels: res.data.hours.map(h => h.hour + ':00'), datasets: [{ label: 'Clicks', data: res.data.hours.map(h => h.clks), backgroundColor: '#007AFF', borderRadius: 4 }] },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { x: { grid: { display: false }, ticks: { font: { size: 10 }, color: '#71717A' } }, y: { beginAtZero: true, grid: { color: 'rgba(17,17,17,0.05)' }, border: { display: false }, ticks: { font: { size: 10 }, color: '#71717A' } } }
    }
  });

  // Weekday Chart
  if (charts.dw) charts.dw.destroy();
  charts.dw = new Chart(document.getElementById('dowChart'), {
    type: 'bar',
    data: { labels: res.data.weekdays.map(w => w.day), datasets: [{ label: 'Clicks', data: res.data.weekdays.map(w => w.clks), backgroundColor: '#111111', borderRadius: 4 }] },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { x: { grid: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } }, y: { beginAtZero: true, grid: { color: 'rgba(17,17,17,0.05)' }, border: { display: false }, ticks: { font: { size: 10 }, color: '#71717A' } } }
    }
  });

  // Tables
  document.getElementById('tb-placement').innerHTML = res.data.placements.length
    ? res.data.placements.map(p => {
        const ctr = p.imps > 0 ? ((p.clks / p.imps) * 100).toFixed(2) : '0.00';
        const name = p.placement === 'tidings' ? 'Tidings' : (p.placement === 'publisher_network' ? 'Partner Websites' : 'SocialGem App');
        return `<tr><td class="font-medium text-ink">${name}</td><td class="text-right tnum">${Number(p.imps).toLocaleString()}</td><td class="text-right tnum">${Number(p.clks).toLocaleString()}</td><td class="text-right tnum">${ctr}%</td><td class="text-right tnum font-medium">${SGAds.fmtMoney(p.spend)}</td></tr>`;
      }).join('') : emptyRow(5);

  document.getElementById('tb-campaigns').innerHTML = res.data.campaigns.length
    ? res.data.campaigns.map(c => {
        const ctr = c.imps > 0 ? ((c.clks / c.imps) * 100).toFixed(2) : '0.00';
        return `<tr><td class="font-medium text-ink">${SGAds.escapeHtml(c.name)}</td><td class="text-[12px] text-zinc-500">${c.format==='interstitial'?'Interstitial':'Story Ad'}</td><td class="text-right tnum">${Number(c.imps).toLocaleString()}</td><td class="text-right tnum">${Number(c.clks).toLocaleString()}</td><td class="text-right tnum">${ctr}%</td><td class="text-right tnum font-medium">${SGAds.fmtMoney(c.spend)}</td></tr>`;
      }).join('') : emptyRow(6);

  document.getElementById('tb-country').innerHTML = res.data.countries.length
    ? res.data.countries.map(r => `<tr><td class="font-medium text-ink">${SGDB_ESC(r.country)}</td><td class="text-right tnum">${Number(r.imps).toLocaleString()}</td><td class="text-right tnum">${Number(r.clks).toLocaleString()}</td></tr>`).join('') : emptyRow(3);

  document.getElementById('tb-device').innerHTML = res.data.devices.length
    ? res.data.devices.map(r => `<tr><td class="capitalize text-ink">${SGDB_ESC(r.device_type)}</td><td class="text-right tnum">${Number(r.imps).toLocaleString()}</td><td class="text-right tnum">${Number(r.clks).toLocaleString()}</td></tr>`).join('') : emptyRow(3);

  document.getElementById('tb-mood').innerHTML = res.data.moods.length
    ? res.data.moods.map(r => `<tr><td class="capitalize text-ink">${SGDB_ESC(r.mood)}</td><td class="text-right tnum">${Number(r.imps).toLocaleString()}</td><td class="text-right tnum">${Number(r.clks).toLocaleString()}</td></tr>`).join('') : emptyRow(3);
}
const SGDB_ESC = s => SGAds.escapeHtml(s);
document.addEventListener('DOMContentLoaded', loadAnalytics);
</script>
HTML;
sg_render_app_end('', $extraScripts);
