<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$aid = (int)$account['id'];
$myCampaigns = $conn->query("SELECT id, name FROM ad_campaigns WHERE account_id = $aid ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);

sg_render_app_start([
    'title'    => 'Comprehensive Analytics',
    'active'   => 'analytics',
    'account'  => $account,
    'is_admin' => $isAdmin,
    'head'     => '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>',
]);
?>

<!-- Toolbar -->
<div class="flex flex-col md:flex-row md:items-center justify-between gap-3 mb-6">
  <div class="sg-tab-strip">
    <?php foreach ([7 => '7 Days', 14 => '14 Days', 30 => '30 Days', 90 => '90 Days'] as $d => $label): ?>
      <button type="button" data-days="<?php echo $d; ?>" onclick="setDays(<?php echo $d; ?>)"
        class="day-btn px-4 py-2 rounded-full text-xs font-semibold border transition-colors cursor-pointer <?php echo $d === 30 ? 'bg-ink text-white border-ink' : 'bg-white text-stone-600 border-ink/15 hover:border-ink'; ?>">
        <?php echo $label; ?>
      </button>
    <?php endforeach; ?>
  </div>
  <div class="flex items-center gap-2">
    <select id="camp-filter" onchange="loadAnalytics()" class="sg-select flex-1 md:w-[200px] py-2 text-xs">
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

<!-- 8-KPI Executive Strip with Period Deltas -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-7">
  <div class="sg-card p-5">
    <div class="flex items-center justify-between text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500"><span>Impressions</span><span id="d-imp" class="font-bold"></span></div>
    <div id="k-imp" class="text-3xl font-light mt-2">0</div>
    <div id="k-uniq" class="text-xs text-stone-500 mt-1">0 unique readers</div>
  </div>
  <div class="sg-card p-5">
    <div class="flex items-center justify-between text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500"><span>Valid Clicks</span><span id="d-clk" class="font-bold"></span></div>
    <div id="k-clk" class="text-3xl font-light mt-2">0</div>
    <div id="k-ctr" class="text-xs text-brand-blue font-semibold mt-1">0% CTR</div>
  </div>
  <div class="sg-card p-5">
    <div class="flex items-center justify-between text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500"><span>Total Spend</span><span id="d-spd" class="font-bold"></span></div>
    <div id="k-spd" class="text-3xl font-light mt-2">$0.00</div>
    <div id="k-cost" class="text-xs text-stone-500 mt-1">$0.00 CPC · $0.00 CPM</div>
  </div>
  <div class="sg-card p-5 bg-emerald-50/60 border-emerald-200">
    <div class="text-[10px] font-mono uppercase tracking-[0.16em] text-emerald-800">Fraud Protection</div>
    <div id="k-inv" class="text-3xl font-light text-emerald-900 mt-2">0</div>
    <div id="k-save" class="text-xs text-emerald-700 font-medium mt-1">Est. $0.00 saved</div>
  </div>
</div>

<!-- Viewability & Engagement Sub-Strip -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-7">
  <div class="sg-card px-5 py-3.5 flex items-center justify-between"><span class="text-xs text-stone-500">Viewable Impr.</span><span id="k-view" class="font-mono text-sm font-semibold">0</span></div>
  <div class="sg-card px-5 py-3.5 flex items-center justify-between"><span class="text-xs text-stone-500">Viewability Rate</span><span id="k-vr" class="font-mono text-sm font-semibold text-brand-blue">0%</span></div>
  <div class="sg-card px-5 py-3.5 flex items-center justify-between"><span class="text-xs text-stone-500">Avg Dwell Time</span><span id="k-dwell" class="font-mono text-sm font-semibold">0s</span></div>
  <div class="sg-card px-5 py-3.5 flex items-center justify-between"><span class="text-xs text-stone-500">Ad Hides</span><span id="k-hides" class="font-mono text-sm font-semibold">0</span></div>
</div>

<!-- Main Trend Chart + Format Doughnut -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-7">
  <div class="lg:col-span-8 sg-card p-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
      <h3 class="text-sm font-semibold text-ink">Performance Over Time</h3>
      <div class="flex gap-1.5" id="metric-toggles">
        <button type="button" onclick="setSeriesMode('volume')" data-m="volume" class="m-btn px-3 py-1 rounded-full text-[11px] font-semibold bg-ink text-white cursor-pointer">Impr. &amp; Clicks</button>
        <button type="button" onclick="setSeriesMode('efficiency')" data-m="efficiency" class="m-btn px-3 py-1 rounded-full text-[11px] font-semibold bg-paper text-stone-600 cursor-pointer">CTR % &amp; Spend</button>
      </div>
    </div>
    <div class="h-[300px]"><canvas id="mainChart"></canvas></div>
  </div>
  <div class="lg:col-span-4 sg-card p-6">
    <h3 class="text-sm font-semibold text-ink mb-4">By Ad Format</h3>
    <div class="h-[210px] flex items-center justify-center"><canvas id="formatChart"></canvas></div>
    <div id="format-legend" class="mt-4 space-y-2 text-xs"></div>
  </div>
</div>

<!-- Hour of Day + Day of Week Timing Charts -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-7">
  <div class="lg:col-span-8 sg-card p-6">
    <h3 class="text-sm font-semibold text-ink mb-1">Hourly Performance (UTC)</h3>
    <p class="text-xs text-stone-500 mb-4">See when your audience reads and clicks most</p>
    <div class="h-[230px]"><canvas id="hourChart"></canvas></div>
  </div>
  <div class="lg:col-span-4 sg-card p-6">
    <h3 class="text-sm font-semibold text-ink mb-1">By Day of Week</h3>
    <p class="text-xs text-stone-500 mb-4">Clicks distributed Sun–Sat</p>
    <div class="h-[230px]"><canvas id="dowChart"></canvas></div>
  </div>
</div>

<!-- Placement & Campaign Breakdowns -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-7">
  <div class="lg:col-span-5 sg-card overflow-hidden">
    <div class="px-6 py-4 border-b border-ink/10"><h3 class="text-sm font-semibold text-ink">By Placement</h3></div>
    <div class="overflow-x-auto">
      <table class="sg-table">
        <thead><tr><th>Placement</th><th>Impr.</th><th>Clicks</th><th>CTR</th><th>Spend</th></tr></thead>
        <tbody id="tb-placement"></tbody>
      </table>
    </div>
  </div>
  <div class="lg:col-span-7 sg-card overflow-hidden">
    <div class="px-6 py-4 border-b border-ink/10"><h3 class="text-sm font-semibold text-ink">Campaign Leaderboard</h3></div>
    <div class="overflow-x-auto">
      <table class="sg-table">
        <thead><tr><th>Campaign</th><th>Format</th><th>Impr.</th><th>Clicks</th><th>Blocked</th><th>Spend</th></tr></thead>
        <tbody id="tb-campaigns"></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Country, Device, Mood & Fraud Reason Breakdowns -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-xs font-bold uppercase tracking-wider text-stone-600">Top Countries</h3></div>
    <table class="sg-table"><thead><tr><th>Country</th><th>Impr.</th><th>Clicks</th></tr></thead><tbody id="tb-country"></tbody></table>
  </div>
  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-xs font-bold uppercase tracking-wider text-stone-600">Devices</h3></div>
    <table class="sg-table"><thead><tr><th>Device</th><th>Impr.</th><th>Clicks</th></tr></thead><tbody id="tb-device"></tbody></table>
  </div>
  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-xs font-bold uppercase tracking-wider text-stone-600">Reader Moods</h3></div>
    <table class="sg-table"><thead><tr><th>Mood</th><th>Impr.</th><th>Clicks</th></tr></thead><tbody id="tb-mood"></tbody></table>
  </div>
  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-xs font-bold uppercase tracking-wider text-emerald-700">Blocked Clicks Log</h3></div>
    <table class="sg-table"><thead><tr><th>Reason</th><th class="text-right">Count</th></tr></thead><tbody id="tb-fraud"></tbody></table>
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
  el.innerText = (n > 0 ? '+' : '') + n + '%';
  el.className = 'font-bold ' + (n > 0 ? 'text-emerald-600' : (n < 0 ? 'text-red-600' : 'text-stone-400'));
}

function setDays(d) {
  currentDays = d;
  document.querySelectorAll('.day-btn').forEach(b => {
    const a = Number(b.getAttribute('data-days')) === d;
    b.className = a
      ? 'day-btn px-4 py-2 rounded-full text-xs font-semibold border transition-colors cursor-pointer bg-ink text-white border-ink'
      : 'day-btn px-4 py-2 rounded-full text-xs font-semibold border transition-colors cursor-pointer bg-white text-stone-600 border-ink/15 hover:border-ink';
  });
  loadAnalytics();
}

function setSeriesMode(mode) {
  seriesMode = mode;
  document.querySelectorAll('.m-btn').forEach(b => {
    const a = b.getAttribute('data-m') === mode;
    b.className = a ? 'm-btn px-3 py-1 rounded-full text-[11px] font-semibold bg-ink text-white cursor-pointer' : 'm-btn px-3 py-1 rounded-full text-[11px] font-semibold bg-paper text-stone-600 cursor-pointer';
  });
  if (lastData) renderMainChart(lastData.series);
}

function renderMainChart(series) {
  if (charts.main) charts.main.destroy();
  const labels = series.map(x => x.date.slice(5));
  const datasets = seriesMode === 'volume'
    ? [
        { label: 'Impressions', data: series.map(x => x.impressions), borderColor: '#141312', backgroundColor: 'rgba(20,19,18,0.06)', fill: true, tension: 0.3, borderWidth: 2, pointRadius: 1.5 },
        { label: 'Valid Clicks', data: series.map(x => x.clicks), borderColor: '#007AFF', tension: 0.3, borderWidth: 2, pointRadius: 2 },
        { label: 'Blocked Clicks', data: series.map(x => x.invalid_clicks), borderColor: '#DC2626', borderDash: [4,4], tension: 0.3, borderWidth: 1.5, pointRadius: 0 }
      ]
    : [
        { label: 'CTR %', data: series.map(x => x.ctr), borderColor: '#007AFF', tension: 0.3, borderWidth: 2 },
        { label: 'Spend ($)', data: series.map(x => x.spend), borderColor: '#16A34A', tension: 0.3, borderWidth: 2 }
      ];
  charts.main = new Chart(document.getElementById('mainChart'), {
    type: 'line',
    data: { labels, datasets },
    options: { responsive: true, maintainAspectRatio: false, scales: { x: { grid: { display: false } }, y: { beginAtZero: true } } }
  });
}

function emptyRow(cols, msg = 'No data yet') {
  return `<tr><td colspan="${cols}" class="text-center py-6 text-xs text-stone-400">${msg}</td></tr>`;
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
  document.getElementById('k-inv').innerText = SGAds.fmtCompact(t.invalid_clicks) + ' blocked';
  document.getElementById('k-save').innerText = 'Est. ' + SGAds.fmtMoney(t.fraud_savings_usd) + ' saved';
  document.getElementById('k-view').innerText = SGAds.fmtCompact(t.viewable);
  document.getElementById('k-vr').innerText = t.viewability_pct + '%';
  document.getElementById('k-dwell').innerText = t.avg_dwell_sec + 's';
  document.getElementById('k-hides').innerText = Number(t.hides).toLocaleString();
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
      datasets: [{ data: fmts.length ? fmts.map(f => Number(f.imps)) : [1], backgroundColor: ['#141312', '#007AFF'] }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
  });
  document.getElementById('format-legend').innerHTML = fmts.map((f, i) => {
    const lbl = f.ad_format === 'interstitial' ? 'Interstitial' : 'Story Ad';
    const ctr = f.imps > 0 ? ((f.clks / f.imps) * 100).toFixed(2) : '0.00';
    return `<div class="flex justify-between"><span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full" style="background:${i===0?'#141312':'#007AFF'}"></span>${lbl}</span><span class="font-mono">${Number(f.imps).toLocaleString()} · ${ctr}% CTR</span></div>`;
  }).join('') || '<div class="text-stone-400 text-center">No impressions recorded yet.</div>';

  // Hourly Chart
  if (charts.hr) charts.hr.destroy();
  charts.hr = new Chart(document.getElementById('hourChart'), {
    type: 'bar',
    data: { labels: res.data.hours.map(h => h.hour + ':00'), datasets: [{ label: 'Clicks', data: res.data.hours.map(h => h.clks), backgroundColor: '#007AFF', borderRadius: 4 }] },
    options: { responsive: true, maintainAspectRatio: false, scales: { x: { grid: { display: false } }, y: { beginAtZero: true } } }
  });

  // Weekday Chart
  if (charts.dw) charts.dw.destroy();
  charts.dw = new Chart(document.getElementById('dowChart'), {
    type: 'bar',
    data: { labels: res.data.weekdays.map(w => w.day), datasets: [{ label: 'Clicks', data: res.data.weekdays.map(w => w.clks), backgroundColor: '#141312', borderRadius: 5 }] },
    options: { responsive: true, maintainAspectRatio: false, scales: { x: { grid: { display: false } }, y: { beginAtZero: true } } }
  });

  // Tables
  document.getElementById('tb-placement').innerHTML = res.data.placements.length
    ? res.data.placements.map(p => {
        const ctr = p.imps > 0 ? ((p.clks / p.imps) * 100).toFixed(2) : '0.00';
        const name = p.placement === 'tidings' ? 'Tidings' : (p.placement === 'publisher_network' ? 'Publisher Network' : 'SocialGem App');
        return `<tr><td class="text-xs font-semibold">${name}</td><td class="font-mono text-xs">${Number(p.imps).toLocaleString()}</td><td class="font-mono text-xs">${Number(p.clks).toLocaleString()}</td><td class="font-mono text-xs">${ctr}%</td><td class="font-mono text-xs font-semibold">${SGAds.fmtMoney(p.spend)}</td></tr>`;
      }).join('') : emptyRow(5);

  document.getElementById('tb-campaigns').innerHTML = res.data.campaigns.length
    ? res.data.campaigns.map(c => `<tr><td class="text-xs font-semibold">${SGAds.escapeHtml(c.name)}</td><td class="text-[11px] font-mono">${c.format==='interstitial'?'Interstitial':'Story Ad'}</td><td class="font-mono text-xs">${Number(c.imps).toLocaleString()}</td><td class="font-mono text-xs">${Number(c.clks).toLocaleString()}</td><td class="font-mono text-xs text-red-600">${Number(c.inv).toLocaleString()}</td><td class="font-mono text-xs font-semibold">${SGAds.fmtMoney(c.spend)}</td></tr>`).join('') : emptyRow(6);

  document.getElementById('tb-country').innerHTML = res.data.countries.length
    ? res.data.countries.map(r => `<tr><td class="font-mono text-xs font-semibold">${SGDB_ESC(r.country)}</td><td class="font-mono text-xs">${Number(r.imps)}</td><td class="font-mono text-xs">${Number(r.clks)}</td></tr>`).join('') : emptyRow(3);

  document.getElementById('tb-device').innerHTML = res.data.devices.length
    ? res.data.devices.map(r => `<tr><td class="uppercase font-mono text-xs">${SGDB_ESC(r.device_type)}</td><td class="font-mono text-xs">${Number(r.imps)}</td><td class="font-mono text-xs">${Number(r.clks)}</td></tr>`).join('') : emptyRow(3);

  document.getElementById('tb-mood').innerHTML = res.data.moods.length
    ? res.data.moods.map(r => `<tr><td class="capitalize text-xs">${SGDB_ESC(r.mood)}</td><td class="font-mono text-xs">${Number(r.imps)}</td><td class="font-mono text-xs">${Number(r.clks)}</td></tr>`).join('') : emptyRow(3);

  document.getElementById('tb-fraud').innerHTML = res.data.fraud_reasons.length
    ? res.data.fraud_reasons.map(r => `<tr><td class="text-[11px] font-mono text-stone-600">${SGDB_ESC(r.reason.replace(/_/g,' '))}</td><td class="text-right font-mono text-xs font-bold text-red-700">${Number(r.cnt)}</td></tr>`).join('') : emptyRow(2, 'Clean traffic!');
}
const SGDB_ESC = s => SGAds.escapeHtml(s);
document.addEventListener('DOMContentLoaded', loadAnalytics);
</script>
HTML;
sg_render_app_end('', $extraScripts);
