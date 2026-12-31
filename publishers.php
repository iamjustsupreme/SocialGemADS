<?php
/**
 * SocialGem Ads — Website Publisher Portal
 * Focused purely on Websites, Ad Codes, and Website Analytics.
 * Payouts & KYC live in dedicated /payouts.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$tab = strtolower(trim((string)($_GET['tab'] ?? 'sites')));
if ($tab === 'journals') { header('Location: journals'); exit; }
if ($tab === 'overview' || $tab === 'payouts') { header('Location: payouts'); exit; }
if ($tab === 'kyc') { header('Location: payouts?tab=kyc'); exit; }
if (!in_array($tab, ['sites', 'units', 'analytics'], true)) $tab = 'sites';

$minPayout = (float)SGDB::setting('publisher_min_payout_usd', 50.0);
$revShare = (float)SGDB::setting('publisher_rev_share_pct', 65);
$netDays = (int)SGDB::setting('publisher_net_days', 30);

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'ads.socialgem.net';
$baseDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$tagScriptUrl = "{$scheme}://{$host}{$baseDir}/assets/js/sg-ad-tag.js";

sg_render_app_start([
    'title'    => 'Websites',
    'active'   => 'publishers',
    'account'  => $account,
    'is_admin' => $isAdmin,
    'head'     => '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>',
]);
?>

<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
  <div>
    <h2 class="text-2xl sm:text-[26px] font-medium tracking-tight text-ink">Websites</h2>
    <p class="text-[13px] text-zinc-500 mt-0.5">
      Earn <?php echo (int)$revShare; ?>% per click with Story Ads and post-load Interstitials &middot; Net-<?php echo $netDays; ?> payouts ($<?php echo number_format($minPayout, 0); ?> min).
    </p>
  </div>
  <div class="flex items-center gap-2">
    <a href="payouts" class="sg-btn sg-btn-outline sg-btn-sm">Manage Payouts &rarr;</a>
  </div>
</div>

<!-- Segmented Tabs -->
<div class="flex items-center gap-1.5 bg-white p-1 rounded-full shadow-[0_1px_2px_rgba(0,0,0,0.05)] w-fit mb-6">
  <?php foreach (['sites' => 'My Websites', 'units' => 'Ad Codes', 'analytics' => 'Analytics'] as $k => $lbl): ?>
    <a href="?tab=<?php echo $k; ?>" class="px-4 py-1.5 rounded-full text-[12.5px] font-medium transition-colors <?php echo $tab === $k ? 'bg-ink text-white' : 'text-zinc-600 hover:text-ink'; ?>">
      <?php echo $lbl; ?>
    </a>
  <?php endforeach; ?>
</div>

<?php if ($tab === 'sites'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="site-form" class="lg:col-span-4 sg-card p-6 space-y-4 h-fit">
      <div>
        <h3 class="text-[15px] font-semibold text-ink">Submit Website</h3>
        <p class="text-[12.5px] text-zinc-500 mt-0.5">Sites are reviewed for original content and clean user experience.</p>
      </div>
      <div><label class="sg-label" for="st-domain">Domain</label><input id="st-domain" type="text" required placeholder="myblog.com" class="sg-input"></div>
      <div><label class="sg-label" for="st-name">Site Name</label><input id="st-name" type="text" required placeholder="My Daily Blog" class="sg-input"></div>
      <div><label class="sg-label" for="st-cat">Category</label>
        <select id="st-cat" class="sg-select">
          <option>Technology</option><option>Lifestyle</option><option>News &amp; Media</option><option>Business &amp; Finance</option>
          <option>Entertainment</option><option>Education</option><option>Travel</option><option>General</option>
        </select>
      </div>
      <div><label class="sg-label" for="st-pv">Est. Monthly Pageviews</label>
        <select id="st-pv" class="sg-select"><option>Under 10k</option><option>10k - 50k</option><option>50k - 250k</option><option>250k+</option></select>
      </div>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Submit for Review</button>
    </form>

    <div class="lg:col-span-8 sg-card overflow-hidden">
      <div class="px-6 pt-5 pb-3"><h3 class="text-[15px] font-semibold text-ink">Your Websites</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table">
          <thead><tr><th>Website</th><th>Status</th><th class="text-right">Clicks</th><th class="text-right">Earnings</th></tr></thead>
          <tbody id="tb-sites"><tr><td colspan="4" class="text-center py-8 text-[12.5px] text-zinc-400">Loading...</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'units'): ?>
  <div class="sg-card p-6 sm:p-7 space-y-5">
    <div>
      <div class="text-[12px] font-medium text-brand-blue mb-1">Auto Ads &middot; Enabled by Default</div>
      <h3 class="text-[16px] font-semibold text-ink">One Code. Everything Handled Automatically.</h3>
      <p class="text-[13px] text-zinc-500 mt-1 max-w-2xl leading-relaxed">
        Paste your site&rsquo;s Auto Ads script once inside your <code class="font-mono text-xs bg-[#F5F5F4] px-1.5 py-0.5 rounded">&lt;head&gt;</code> tag. SocialGem Ads automatically finds the cleanest reading spots for <strong>Story Ads</strong> and serves respectful post-load <strong>Interstitials</strong> &mdash; no manual ad placement needed.
      </p>
    </div>
    <div id="units-list" class="space-y-4">Loading...</div>
  </div>

<?php else: ?>
  <div class="sg-metric-strip mb-6">
    <div class="sg-metric-cell"><div class="text-[12px] text-zinc-500 font-medium">30D Impressions</div><div id="pa-imp" class="sg-kpi-val text-2xl font-medium mt-1.5">0</div></div>
    <div class="sg-metric-cell"><div class="text-[12px] text-zinc-500 font-medium">30D Clicks</div><div id="pa-clk" class="sg-kpi-val text-2xl font-medium mt-1.5">0</div></div>
    <div class="sg-metric-cell"><div class="text-[12px] text-zinc-500 font-medium">Page RPM</div><div id="pa-rpm" class="sg-kpi-val text-2xl font-medium text-brand-blue mt-1.5">$0.00</div></div>
    <div class="sg-metric-cell"><div class="text-[12px] text-zinc-500 font-medium">Avg CTR</div><div id="pa-ctr" class="sg-kpi-val text-2xl font-medium mt-1.5">0%</div></div>
  </div>

  <div class="sg-card p-6 mb-6">
    <h3 class="text-[15px] font-semibold text-ink mb-4">Daily Earnings &amp; Clicks (30 Days)</h3>
    <div class="h-[260px]"><canvas id="pubChart"></canvas></div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="sg-card overflow-hidden">
      <div class="px-6 pt-5 pb-2"><h3 class="text-[14px] font-semibold text-ink">By Format</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table"><thead><tr><th>Format</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th><th class="text-right">Earned</th></tr></thead><tbody id="pa-fmt"></tbody></table>
      </div>
    </div>
    <div class="sg-card overflow-hidden">
      <div class="px-6 pt-5 pb-2"><h3 class="text-[14px] font-semibold text-ink">Top Countries</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table"><thead><tr><th>Country</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th><th class="text-right">Earned</th></tr></thead><tbody id="pa-geo"></tbody></table>
      </div>
    </div>
  </div>

  <div class="sg-card overflow-hidden">
    <div class="px-6 pt-5 pb-2"><h3 class="text-[14px] font-semibold text-ink">Top Earning Page URLs</h3></div>
    <div class="overflow-x-auto">
      <table class="sg-table"><thead><tr><th>Page URL</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th><th class="text-right">Earned</th></tr></thead><tbody id="pa-urls"></tbody></table>
    </div>
  </div>
<?php endif; ?>

<?php
$extraScripts = "<script>
const TAG_SRC = '{$tagScriptUrl}';
const CURRENT_TAB = '{$tab}';

async function loadPubOverview() {
  const res = await SGAds.api('api/publisher.php?action=overview');
  if (!res.ok) return;

  const tbS = document.getElementById('tb-sites');
  if (tbS) {
    const accId = res.data.account_id || 0;
    window.__sgVerifyTags = {};
    tbS.innerHTML = res.data.sites.length
      ? res.data.sites.map(s => {
          const note = s.review_note ? '<div class=\"text-[11.5px] text-amber-700 mt-0.5\">' + SGAds.escapeHtml(s.review_note) + '</div>' : '';
          const metaTag = '<meta name=\"socialgem-ads-verify\" content=\"' + s.verify_token + '\">';
          const adsTxt = 'socialgem.net, pub-' + accId + ', DIRECT';
          window.__sgVerifyTags['m_' + s.id] = metaTag;
          window.__sgVerifyTags['a_' + s.id] = adsTxt;
          const verBadges = (Number(s.is_verified) === 1 ? '<span class=\"text-[11px] font-medium text-emerald-700\">Domain verified</span>' : '<button type=\"button\" onclick=\"verifySite(' + s.id + ')\" class=\"text-[11px] font-medium text-brand-blue hover:underline cursor-pointer\">Verify now</button>')
            + ' &middot; <button type=\"button\" onclick=\"SGAds.copyText(window.__sgVerifyTags[\\'m_' + s.id + '\\'], \\'Meta tag copied\\')\" class=\"text-[11px] text-zinc-500 hover:text-ink cursor-pointer\">Copy meta</button>'
            + ' &middot; <button type=\"button\" onclick=\"SGAds.copyText(window.__sgVerifyTags[\\'a_' + s.id + '\\'], \\'ads.txt copied\\')\" class=\"text-[11px] text-zinc-500 hover:text-ink cursor-pointer\">Copy ads.txt</button>';
          return '<tr><td><div class=\"font-medium text-ink\">' + SGAds.escapeHtml(s.domain) + '</div><div class=\"text-[12px] text-zinc-500\">' + SGAds.escapeHtml(s.site_name) + '</div><div class=\"mt-1\">' + verBadges + '</div>' + note + '</td>' +
            '<td><span class=\"sg-badge sg-badge-' + SGAds.escapeHtml(s.status) + '\">' + SGAds.escapeHtml(s.status) + '</span></td>' +
            '<td class=\"text-right tnum\">' + Number(s.total_clicks).toLocaleString() + '</td>' +
            '<td class=\"text-right tnum font-medium\">' + SGAds.fmtMoney(s.total_earnings_usd) + '</td></tr>';
        }).join('')
      : '<tr><td colspan=\"4\" class=\"text-center py-8 text-[12.5px] text-zinc-400\">Submit your first website on the left to get started.</td></tr>';
  }

  const uList = document.getElementById('units-list');
  if (uList) {
    window.__sgSnippets = {};
    const sites = res.data.sites || [];
    uList.innerHTML = sites.length
      ? sites.map(s => {
          const autoSnippet = '<script async src=\"' + TAG_SRC + '?site=' + s.id + '\" crossorigin=\"anonymous\"><\\/script>';
          window.__sgSnippets['site_' + s.id] = autoSnippet;
          return '<div class=\"bg-[#F7F7F5] rounded-2xl p-5 space-y-3.5\">' +
            '<div class=\"flex flex-wrap items-center justify-between gap-2\">' +
              '<div>' +
                '<div class=\"font-semibold text-[15px] text-ink\">' + SGAds.escapeHtml(s.domain) + '</div>' +
                '<div class=\"text-[12px] text-zinc-500\">Auto Ads: Story Ads + Post-Load Interstitials</div>' +
              '</div>' +
              '<div class=\"flex items-center gap-2\">' +
                '<span class=\"sg-badge sg-badge-' + SGAds.escapeHtml(s.status) + '\">' + SGAds.escapeHtml(s.status) + '</span>' +
                '<button type=\"button\" onclick=\"SGAds.copyText(window.__sgSnippets[\\'site_' + s.id + '\\'], \\'Auto Ads code copied\\')\" class=\"sg-btn sg-btn-primary sg-btn-sm\">Copy Auto Ads Code</button>' +
              '</div>' +
            '</div>' +
            '<pre class=\"bg-[#111111] text-zinc-100 text-[12px] p-4 rounded-xl overflow-x-auto\">' + SGAds.escapeHtml(autoSnippet) + '</pre>' +
            '<div class=\"text-[12px] text-zinc-500 tnum\">Clicks: ' + Number(s.total_clicks || 0).toLocaleString() + ' &middot; Earned: ' + SGAds.fmtMoney(s.total_earnings_usd || 0) + '</div>' +
          '</div>';
        }).join('')
      : '<div class=\"text-[13px] text-zinc-500 py-4\">Submit your website first to get your one-line Auto Ads code.</div>';
  }
}

async function loadPubAnalytics() {
  const res = await SGAds.api('api/publisher.php?action=analytics&days=30');
  if (!res.ok) return;
  const t = res.data.totals;
  document.getElementById('pa-imp').innerText = SGAds.fmtCompact(t.impressions);
  document.getElementById('pa-clk').innerText = SGAds.fmtCompact(t.valid_clicks);
  document.getElementById('pa-rpm').innerText = SGAds.fmtMoney(t.rpm_usd);
  document.getElementById('pa-ctr').innerText = (t.ctr_pct || 0) + '%';

  new Chart(document.getElementById('pubChart'), {
    type: 'line',
    data: {
      labels: res.data.series.map(s => s.date.slice(5)),
      datasets: [
        { label: 'Earnings ($)', data: res.data.series.map(s => s.earnings), borderColor: '#16A34A', tension: 0.32, borderWidth: 1.75, pointRadius: 0, pointHoverRadius: 4 },
        { label: 'Clicks', data: res.data.series.map(s => s.valid_clicks), borderColor: '#007AFF', tension: 0.32, borderWidth: 1.75, pointRadius: 0, pointHoverRadius: 4 }
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 6, font: { size: 11 } } } },
      scales: { x: { grid: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } }, y: { beginAtZero: true, grid: { color: 'rgba(17,17,17,0.04)' }, border: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } } }
    }
  });

  document.getElementById('pa-fmt').innerHTML = res.data.by_format.map(f => {
    const lbl = f.ad_format === 'interstitial' ? 'Interstitial' : (f.ad_format === 'journal_read' ? 'Open Journal Reads' : 'Story Ad');
    return '<tr><td class=\"font-medium text-ink\">' + lbl + '</td><td class=\"text-right tnum\">' + Number(f.imps).toLocaleString() + '</td><td class=\"text-right tnum\">' + Number(f.clks).toLocaleString() + '</td><td class=\"text-right tnum font-medium\">' + SGAds.fmtMoney(f.earn) + '</td></tr>';
  }).join('') || '<tr><td colspan=\"4\" class=\"text-center py-8 text-[12.5px] text-zinc-400\">No data</td></tr>';

  document.getElementById('pa-geo').innerHTML = res.data.by_country.map(g => '<tr><td class=\"font-medium text-ink\">' + SGAds.escapeHtml(g.country) + '</td><td class=\"text-right tnum\">' + Number(g.imps).toLocaleString() + '</td><td class=\"text-right tnum\">' + Number(g.clks).toLocaleString() + '</td><td class=\"text-right tnum font-medium\">' + SGAds.fmtMoney(g.earn) + '</td></tr>').join('') || '<tr><td colspan=\"4\" class=\"text-center py-8 text-[12.5px] text-zinc-400\">No data</td></tr>';

  document.getElementById('pa-urls').innerHTML = res.data.top_urls.map(u => '<tr><td class=\"text-[12.5px] max-w-[380px] truncate\">' + SGAds.escapeHtml(u.page_url) + '</td><td class=\"text-right tnum\">' + Number(u.imps).toLocaleString() + '</td><td class=\"text-right tnum\">' + Number(u.clks).toLocaleString() + '</td><td class=\"text-right tnum font-medium\">' + SGAds.fmtMoney(u.earn) + '</td></tr>').join('') || '<tr><td colspan=\"4\" class=\"text-center py-8 text-[12.5px] text-zinc-400\">No page data yet</td></tr>';
}

async function verifySite(siteId) {
  SGAds.toast('Checking domain & ads.txt...', 'info');
  const res = await SGAds.api('api/publisher.php?action=verify_site', { method: 'POST', body: { site_id: siteId } });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); loadPubOverview(); }
  else SGAds.toast(res.data.error || 'Verification failed', 'error', 5000);
}

const sForm = document.getElementById('site-form');
if (sForm) sForm.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/publisher.php?action=add_site', { method: 'POST', body: { domain: document.getElementById('st-domain').value, site_name: document.getElementById('st-name').value, category: document.getElementById('st-cat').value, monthly_pageviews_est: document.getElementById('st-pv').value } });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); sForm.reset(); loadPubOverview(); }
  else SGAds.toast(res.data.error || 'Could not add site', 'error');
});

document.addEventListener('DOMContentLoaded', () => {
  loadPubOverview();
  if (CURRENT_TAB === 'analytics') loadPubAnalytics();
});
</script>";
sg_render_app_end('', $extraScripts);
