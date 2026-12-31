<?php
/**
 * SocialGem Ads — Website Publisher Portal
 * Register websites (AdSense-style review), generate Story Ad & Interstitial embed tags,
 * review website analytics, KYC/Tax verification, and request Net-30 payouts ($50 min).
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$tab = strtolower(trim((string)($_GET['tab'] ?? 'sites')));
if ($tab === 'journals') {
    header('Location: journals');
    exit;
}
$validTabs = ['sites', 'units', 'overview', 'analytics', 'kyc'];
if (!in_array($tab, $validTabs, true)) $tab = 'sites';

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

<!-- Clean Header -->
<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
  <div>
    <h2 class="text-2xl sm:text-[26px] font-medium tracking-tight text-ink">Websites</h2>
    <p class="text-[13px] text-zinc-500 mt-0.5">
      Earn <?php echo (int)$revShare; ?>% per click with Story Ads and post-load Interstitials &middot; Net-<?php echo $netDays; ?> payouts ($<?php echo number_format($minPayout, 0); ?> min).
    </p>
  </div>
  <div class="flex items-center gap-2">
    <a href="journals" class="sg-btn sg-btn-outline sg-btn-sm">Open Journals</a>
    <?php if ($tab !== 'sites'): ?>
      <a href="?tab=sites" class="sg-btn sg-btn-primary sg-btn-sm">+ Add Website</a>
    <?php endif; ?>
  </div>
</div>

<!-- Tabs -->
<div class="sg-tab-strip mb-6">
  <?php foreach ([
    'sites'     => 'My Websites',
    'units'     => 'Ad Codes',
    'overview'  => 'Payouts',
    'analytics' => 'Analytics',
    'kyc'       => 'KYC & Tax',
  ] as $k => $lbl): ?>
    <a href="?tab=<?php echo $k; ?>" class="px-3.5 py-1.5 rounded-full text-[12.5px] font-medium border transition-colors <?php echo $tab === $k ? 'bg-ink text-white border-ink' : 'bg-white text-zinc-600 border-ink/15 hover:border-ink'; ?>">
      <?php echo $lbl; ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- Unified Net-30 Balances Strip -->
<div class="sg-metric-strip mb-6">
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Available (Matured)</div>
    <div id="pb-avail" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-emerald-700 mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-500 mt-1.5">Min payout $<?php echo number_format($minPayout, 0); ?></div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Pending (Net-<?php echo $netDays; ?>)</div>
    <div id="pb-pend" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-500 mt-1.5">Maturing after <?php echo $netDays; ?> days</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Total Earned</div>
    <div id="pb-tot" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-500 mt-1.5">Lifetime publisher share</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Total Paid Out</div>
    <div id="pb-paid" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-500 mt-1.5">Completed transfers</div>
  </div>
</div>

<?php if ($tab === 'sites'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="site-form" class="lg:col-span-4 sg-card p-5 sm:p-6 space-y-4 h-fit">
      <div>
        <h3 class="text-[15px] font-semibold text-ink">Submit Website</h3>
        <p class="text-[12px] text-zinc-500 mt-0.5">Sites are reviewed for original content and clean user experience.</p>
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
      <div class="px-5 py-4 border-b border-ink/[0.08]"><h3 class="text-[14px] font-semibold text-ink">Your Websites</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table">
          <thead><tr><th>Website</th><th>Status</th><th class="text-right">Clicks</th><th class="text-right">Earnings</th></tr></thead>
          <tbody id="tb-sites"><tr><td colspan="4" class="text-center py-8 text-[12.5px] text-zinc-400">Loading...</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'units'): ?>
  <div class="sg-card p-5 sm:p-6 space-y-5">
    <div>
      <h3 class="text-[15px] font-semibold text-ink">Ad Units &amp; Embed Codes</h3>
      <p class="text-[12.5px] text-zinc-500 mt-0.5">Place a <strong>Story Ad</strong> container inside your article feed, or drop an <strong>Interstitial</strong> tag before <code class="font-mono text-xs">&lt;/body&gt;</code> (loads after page load).</p>
    </div>
    <div id="units-list" class="space-y-4">Loading...</div>
  </div>

<?php elseif ($tab === 'overview'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="payout-form" class="lg:col-span-5 sg-card p-5 sm:p-6 space-y-4 h-fit">
      <div>
        <h3 class="text-[15px] font-semibold text-ink">Request Net-<?php echo $netDays; ?> Payout</h3>
        <p class="text-[12.5px] text-zinc-500 mt-0.5">Available matured balance must be at least <strong>$<?php echo number_format($minPayout, 2); ?></strong>.</p>
      </div>
      <div><label class="sg-label" for="po-amt">Amount (USD)</label><input id="po-amt" type="number" step="0.01" min="<?php echo $minPayout; ?>" value="<?php echo $minPayout; ?>" required class="sg-input"></div>
      <div><label class="sg-label" for="po-method">Payout Method</label>
        <select id="po-method" class="sg-select">
          <option value="bank_transfer">Bank Transfer</option>
          <option value="payoneer">Payoneer</option>
          <option value="wise">Wise</option>
          <option value="paypal">PayPal</option>
        </select>
      </div>
      <div><label class="sg-label" for="po-dest">Account Email / Bank Details</label><input id="po-dest" type="text" required placeholder="payoneer@email.com or bank details" class="sg-input"></div>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Request Payout</button>
    </form>

    <div class="lg:col-span-7 sg-card overflow-hidden">
      <div class="px-5 py-4 border-b border-ink/[0.08]"><h3 class="text-[14px] font-semibold text-ink">Payout History</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table">
          <thead><tr><th>Date</th><th>Reference</th><th>Method</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
          <tbody id="tb-payouts"><tr><td colspan="5" class="text-center py-8 text-[12.5px] text-zinc-400">No payouts yet</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'kyc'): ?>
  <div class="max-w-2xl sg-card p-5 sm:p-6 space-y-5">
    <div class="flex items-center justify-between gap-2 border-b border-ink/[0.08] pb-4">
      <div>
        <h3 class="text-[15px] font-semibold text-ink">Publisher Identity &amp; Tax Profile</h3>
        <p class="text-[12.5px] text-zinc-500 mt-0.5">Verify your legal details for uninterrupted Net-<?php echo $netDays; ?> transfers.</p>
      </div>
      <span id="kyc-status-badge" class="sg-badge sg-badge-paused">Not Submitted</span>
    </div>
    <form id="kyc-form" class="space-y-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div><label class="sg-label">Account Type</label><select id="k-entity" class="sg-select"><option value="individual">Individual</option><option value="business">Business / Company</option></select></div>
        <div><label class="sg-label">Country (ISO)</label><input id="k-country" type="text" maxlength="2" required value="<?php echo SGDB::e($account['country'] ?: 'US'); ?>" class="sg-input uppercase font-mono"></div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div><label class="sg-label">Full Legal Name</label><input id="k-name" type="text" required placeholder="As shown on government ID" class="sg-input"></div>
        <div><label class="sg-label">Business Name (Optional)</label><input id="k-biz" type="text" placeholder="Company LLC" class="sg-input"></div>
      </div>
      <div><label class="sg-label">Residential / Business Address</label><input id="k-addr" type="text" required placeholder="Street, City, State, Postal Code" class="sg-input"></div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div><label class="sg-label">ID Type</label><select id="k-idtype" class="sg-select"><option value="national_id">National ID / NIN</option><option value="passport">Passport</option><option value="drivers_license">Driver&rsquo;s License</option><option value="business_reg">Business Reg</option></select></div>
        <div><label class="sg-label">Last 4&ndash;6 of ID</label><input id="k-id4" type="text" maxlength="6" placeholder="1234" class="sg-input font-mono"></div>
        <div><label class="sg-label">Tax ID / TIN (Optional)</label><input id="k-tax" type="text" placeholder="TIN / EIN / SSN" class="sg-input font-mono"></div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div><label class="sg-label">Default Payout Method</label><select id="k-pm" class="sg-select"><option value="bank_transfer">Bank Transfer</option><option value="payoneer">Payoneer</option><option value="wise">Wise</option><option value="paypal">PayPal</option></select></div>
        <div><label class="sg-label">Payout Account / Bank Details</label><input id="k-pd" type="text" required placeholder="Email or Bank Name + Account No." class="sg-input"></div>
      </div>
      <button type="submit" class="sg-btn sg-btn-primary">Submit Verification</button>
    </form>
  </div>

<?php else: ?>
  <div class="sg-metric-strip mb-6">
    <div class="sg-metric-cell"><div class="text-[12px] text-zinc-500 font-medium">30D Impressions</div><div id="pa-imp" class="sg-kpi-val text-2xl font-medium mt-1">0</div></div>
    <div class="sg-metric-cell"><div class="text-[12px] text-zinc-500 font-medium">30D Clicks</div><div id="pa-clk" class="sg-kpi-val text-2xl font-medium mt-1">0</div></div>
    <div class="sg-metric-cell"><div class="text-[12px] text-zinc-500 font-medium">Page RPM</div><div id="pa-rpm" class="sg-kpi-val text-2xl font-medium text-brand-blue mt-1">$0.00</div></div>
    <div class="sg-metric-cell"><div class="text-[12px] text-zinc-500 font-medium">Avg CTR</div><div id="pa-ctr" class="sg-kpi-val text-2xl font-medium mt-1">0%</div></div>
  </div>

  <div class="sg-card p-5 sm:p-6 mb-6">
    <h3 class="text-[14px] font-semibold text-ink mb-4">Daily Earnings &amp; Clicks (30 Days)</h3>
    <div class="h-[260px]"><canvas id="pubChart"></canvas></div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="sg-card overflow-hidden">
      <div class="px-5 py-3.5 border-b border-ink/[0.08]"><h3 class="text-[13px] font-semibold text-ink">By Format</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table"><thead><tr><th>Format</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th><th class="text-right">Earned</th></tr></thead><tbody id="pa-fmt"></tbody></table>
      </div>
    </div>
    <div class="sg-card overflow-hidden">
      <div class="px-5 py-3.5 border-b border-ink/[0.08]"><h3 class="text-[13px] font-semibold text-ink">Top Countries</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table"><thead><tr><th>Country</th><th class="text-right">Impr.</th><th class="text-right">Clicks</th><th class="text-right">Earned</th></tr></thead><tbody id="pa-geo"></tbody></table>
      </div>
    </div>
  </div>

  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/[0.08]"><h3 class="text-[13px] font-semibold text-ink">Top Earning Page URLs</h3></div>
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
  const b = res.data.balances;
  document.getElementById('pb-avail').innerText = SGAds.fmtMoney(b.available_usd);
  document.getElementById('pb-pend').innerText = SGAds.fmtMoney(b.pending_net30_usd);
  document.getElementById('pb-tot').innerText = SGAds.fmtMoney(b.total_earned_usd);
  document.getElementById('pb-paid').innerText = SGAds.fmtMoney(b.paid_out_usd);

  const tbP = document.getElementById('tb-payouts');
  if (tbP) {
    tbP.innerHTML = res.data.payouts.length
      ? res.data.payouts.map(p => '<tr><td class=\"text-[12px] text-zinc-500 tnum\">' + SGAds.escapeHtml(p.requested_at) + '</td><td class=\"font-mono text-[12px]\">' + SGAds.escapeHtml(p.reference_code) + '</td><td class=\"text-[12px] uppercase text-zinc-600\">' + SGAds.escapeHtml(p.payout_method) + '</td><td class=\"text-right tnum font-medium\">' + SGAds.fmtMoney(p.amount_usd) + '</td><td><span class=\"sg-badge sg-badge-' + SGAds.escapeHtml(p.status) + '\">' + SGAds.escapeHtml(p.status) + '</span></td></tr>').join('')
      : '<tr><td colspan=\"5\" class=\"text-center py-8 text-[12.5px] text-zinc-400\">No payout requests yet.</td></tr>';
  }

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

  if (res.data.kyc && document.getElementById('kyc-status-badge')) {
    const k = res.data.kyc;
    const b = document.getElementById('kyc-status-badge');
    b.className = 'sg-badge sg-badge-' + (k.status === 'verified' ? 'active' : (k.status === 'rejected' ? 'rejected' : 'pending'));
    b.innerText = k.status;
    document.getElementById('k-entity').value = k.entity_type || 'individual';
    document.getElementById('k-country').value = k.country || 'US';
    document.getElementById('k-name').value = k.legal_name || '';
    document.getElementById('k-biz').value = k.business_name || '';
    document.getElementById('k-addr').value = k.address || '';
    document.getElementById('k-idtype').value = k.id_type || 'national_id';
    document.getElementById('k-id4').value = k.id_number_last4 || '';
    document.getElementById('k-tax').value = k.tax_id || '';
    document.getElementById('k-pm').value = k.payout_method || 'bank_transfer';
    document.getElementById('k-pd').value = k.payout_details || '';
  }

  const uList = document.getElementById('units-list');
  if (uList) {
    window.__sgSnippets = {};
    uList.innerHTML = res.data.units.length
      ? res.data.units.map(u => {
          const snippet = '<div data-sg-unit=\"' + u.unit_key + '\" data-sg-format=\"' + u.format + '\"></div>\\n<script async src=\"' + TAG_SRC + '\"><\\/script>';
          window.__sgSnippets[u.unit_key] = snippet;
          return '<div class=\"border border-ink/10 rounded-xl p-4 space-y-3\">' +
            '<div class=\"flex flex-wrap items-center justify-between gap-2\">' +
              '<div><span class=\"font-medium text-[14px] text-ink\">' + SGAds.escapeHtml(u.name) + '</span> <span class=\"text-[12px] text-zinc-500\">(' + SGAds.escapeHtml(u.domain) + ')</span></div>' +
              '<div class=\"flex items-center gap-2\"><span class=\"sg-badge ' + (u.format==='interstitial'?'sg-badge-blue':'sg-badge-active') + '\">' + (u.format==='interstitial'?'Interstitial':'Story Ad') + '</span>' +
              '<button type=\"button\" onclick=\"SGAds.copyText(window.__sgSnippets[\\'' + u.unit_key + '\\'], \\'Embed code copied\\')\" class=\"sg-btn sg-btn-outline sg-btn-sm\">Copy Code</button></div>' +
            '</div>' +
            '<pre class=\"bg-[#111111] text-zinc-200 text-[11.5px] p-3.5 rounded-lg overflow-x-auto\">' + SGAds.escapeHtml(snippet) + '</pre>' +
            '<div class=\"text-[12px] text-zinc-500 tnum\">Impr: ' + Number(u.total_impressions).toLocaleString() + ' &middot; Clicks: ' + Number(u.total_clicks).toLocaleString() + ' &middot; Earned: ' + SGAds.fmtMoney(u.total_earnings_usd) + '</div>' +
          '</div>';
        }).join('')
      : '<div class=\"text-[13px] text-zinc-500 py-4\">Add and verify a website first to generate ad embed codes.</div>';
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
      scales: { x: { grid: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } }, y: { beginAtZero: true, grid: { color: 'rgba(17,17,17,0.05)' }, border: { display: false }, ticks: { font: { size: 11 }, color: '#71717A' } } }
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

const kForm = document.getElementById('kyc-form');
if (kForm) kForm.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/publisher.php?action=save_kyc', {
    method: 'POST',
    body: {
      entity_type: document.getElementById('k-entity').value,
      country: document.getElementById('k-country').value.trim(),
      legal_name: document.getElementById('k-name').value.trim(),
      business_name: document.getElementById('k-biz').value.trim(),
      address: document.getElementById('k-addr').value.trim(),
      id_type: document.getElementById('k-idtype').value,
      id_number_last4: document.getElementById('k-id4').value.trim(),
      tax_id: document.getElementById('k-tax').value.trim(),
      payout_method: document.getElementById('k-pm').value,
      payout_details: document.getElementById('k-pd').value.trim(),
    }
  });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); loadPubOverview(); }
  else SGAds.toast(res.data.error || 'Could not save KYC', 'error');
});

const sForm = document.getElementById('site-form');
if (sForm) sForm.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/publisher.php?action=add_site', { method: 'POST', body: { domain: document.getElementById('st-domain').value, site_name: document.getElementById('st-name').value, category: document.getElementById('st-cat').value, monthly_pageviews_est: document.getElementById('st-pv').value } });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); sForm.reset(); loadPubOverview(); }
  else SGAds.toast(res.data.error || 'Could not add site', 'error');
});

const pForm = document.getElementById('payout-form');
if (pForm) pForm.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/publisher.php?action=request_payout', { method: 'POST', body: { amount_usd: Number(document.getElementById('po-amt').value), payout_method: document.getElementById('po-method').value, payout_destination: document.getElementById('po-dest').value } });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); loadPubOverview(); }
  else SGAds.toast(res.data.error || 'Cannot request payout', 'error');
});

document.addEventListener('DOMContentLoaded', () => {
  loadPubOverview();
  if (CURRENT_TAB === 'analytics') loadPubAnalytics();
});
</script>";
sg_render_app_end('', $extraScripts);
