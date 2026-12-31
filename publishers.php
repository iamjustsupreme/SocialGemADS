<?php
/**
 * SocialGem Ads Platform — Publisher Network Portal
 * Register websites (AdSense-style review), generate Story Ad / Interstitial embed tags,
 * view comprehensive publisher analytics, and request Net-30 payouts ($50 min threshold).
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$tab = strtolower(trim((string)($_GET['tab'] ?? 'overview')));
$minPayout = (float)SGDB::setting('publisher_min_payout_usd', 50.0);
$revShare = (float)SGDB::setting('publisher_rev_share_pct', 65);
$netDays = (int)SGDB::setting('publisher_net_days', 30);

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'ads.socialgem.net';
$baseDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$tagScriptUrl = "{$scheme}://{$host}{$baseDir}/assets/js/sg-ad-tag.js";

sg_render_app_start([
    'title'    => 'Publisher Network',
    'active'   => 'publishers',
    'account'  => $account,
    'is_admin' => $isAdmin,
    'head'     => '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>',
]);
?>

<!-- Publisher Hero Banner -->
<div class="bg-ink text-white rounded-[24px] p-6 sm:p-7 mb-6 relative overflow-hidden flex flex-wrap items-center justify-between gap-4">
  <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.07]"></div>
  <div class="relative z-10">
    <div class="text-[10.5px] font-mono uppercase tracking-[0.22em] text-blue-400">Website Monetization &bull; Pay Per Click</div>
    <h2 class="font-serif text-2xl sm:text-3xl font-bold mt-1">Earn <?php echo (int)$revShare; ?>% of every valid click.</h2>
    <p class="text-xs sm:text-sm text-neutral-400 mt-1">Story Ads &amp; Interstitials (after page load) &bull; Net-<?php echo $netDays; ?> payouts &bull; $<?php echo number_format($minPayout, 0); ?> minimum threshold</p>
  </div>
  <div class="relative z-10 flex gap-2">
    <a href="?tab=sites" class="sg-btn bg-white text-ink hover:bg-blue-500 hover:text-white sg-btn-sm">+ Add Website</a>
  </div>
</div>

<!-- Tabs -->
<div class="sg-tab-strip mb-6">
  <?php foreach (['overview' => 'Earnings & Payouts', 'journals' => 'Open Journals (50+)', 'sites' => 'My Websites', 'units' => 'Ad Codes', 'kyc' => 'KYC & Tax', 'analytics' => 'Full Analytics'] as $k => $lbl): ?>
    <a href="?tab=<?php echo $k; ?>" class="px-4 py-2 rounded-full text-xs font-semibold border transition-colors <?php echo $tab === $k ? 'bg-ink text-white border-ink' : 'bg-white text-stone-600 border-ink/15 hover:border-ink'; ?>"><?php echo $lbl; ?></a>
  <?php endforeach; ?>
</div>

<!-- Net-30 Balances Strip -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-7">
  <div class="sg-card p-5"><div class="text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500">Available (Matured)</div><div id="pb-avail" class="text-3xl font-light text-emerald-700 mt-1.5">$0.00</div><div class="text-[11px] text-stone-400 mt-1">Min payout: $<?php echo number_format($minPayout, 2); ?></div></div>
  <div class="sg-card p-5"><div class="text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500">Pending (Net-<?php echo $netDays; ?>)</div><div id="pb-pend" class="text-3xl font-light text-amber-700 mt-1.5">$0.00</div><div class="text-[11px] text-stone-400 mt-1">Maturing after <?php echo $netDays; ?> days</div></div>
  <div class="sg-card p-5"><div class="text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500">Total Earned</div><div id="pb-tot" class="text-3xl font-light text-ink mt-1.5">$0.00</div><div class="text-[11px] text-stone-400 mt-1">Valid clicks only</div></div>
  <div class="sg-card p-5"><div class="text-[10px] font-mono uppercase tracking-[0.16em] text-stone-500">Total Paid Out</div><div id="pb-paid" class="text-3xl font-light text-brand-blue mt-1.5">$0.00</div><div class="text-[11px] text-stone-400 mt-1">Completed transfers</div></div>
</div>

<?php if ($tab === 'overview'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="payout-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
      <h3 class="text-base font-semibold">Request Net-<?php echo $netDays; ?> Payout</h3>
      <p class="text-xs text-stone-500">Available matured balance must be at least <strong>$<?php echo number_format($minPayout, 2); ?></strong>. Valid human clicks are audited before payment.</p>
      <div><label class="sg-label">Amount (USD)</label><input id="po-amt" type="number" step="0.01" min="<?php echo $minPayout; ?>" value="<?php echo $minPayout; ?>" required class="sg-input"></div>
      <div><label class="sg-label">Payout Method</label>
        <select id="po-method" class="sg-select">
          <option value="bank_transfer">Bank Transfer</option>
          <option value="payoneer">Payoneer</option>
          <option value="wise">Wise</option>
          <option value="paypal">PayPal</option>
        </select>
      </div>
      <div><label class="sg-label">Account Email / Bank Details</label><input id="po-dest" type="text" required placeholder="payoneer@email.com or bank info" class="sg-input"></div>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Request Payout</button>
    </form>

    <div class="lg:col-span-7 sg-card overflow-hidden">
      <div class="px-6 py-4 border-b border-ink/10"><h3 class="text-sm font-semibold">Payout History</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table">
          <thead><tr><th>Date</th><th>Ref</th><th>Method</th><th>Amount</th><th>Status</th></tr></thead>
          <tbody id="tb-payouts"><tr><td colspan="5" class="text-center py-8 text-xs text-stone-400">No payouts yet</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'journals'): ?>
  <div class="sg-card p-6 space-y-5">
    <div>
      <h3 class="text-base font-semibold text-ink">Monetize Your Open Journals</h3>
      <p class="text-xs text-stone-500 mt-1">Once an open journal reaches <strong>50 active followers</strong>, you can enable monetization and earn per completed story read based on your story category value and reader location. Earnings roll into your unified Net-<?php echo $netDays; ?> balance ($<?php echo number_format($minPayout, 0); ?> min payout).</p>
    </div>
    <div id="journals-list" class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="text-sm text-stone-400 py-8">Loading your open journals...</div>
    </div>
  </div>

<?php elseif ($tab === 'sites'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="site-form" class="lg:col-span-4 sg-card p-6 space-y-4 h-fit">
      <h3 class="text-base font-semibold">Submit Website for Review</h3>
      <div><label class="sg-label">Domain</label><input id="st-domain" type="text" required placeholder="myblog.com" class="sg-input"></div>
      <div><label class="sg-label">Site Name</label><input id="st-name" type="text" required placeholder="My Daily Blog" class="sg-input"></div>
      <div><label class="sg-label">Category</label>
        <select id="st-cat" class="sg-select">
          <option>Technology</option><option>Lifestyle</option><option>News &amp; Media</option><option>Business &amp; Finance</option>
          <option>Entertainment</option><option>Education</option><option>Travel</option><option>General</option>
        </select>
      </div>
      <div><label class="sg-label">Est. Monthly Pageviews</label>
        <select id="st-pv" class="sg-select"><option>Under 10k</option><option>10k - 50k</option><option>50k - 250k</option><option>250k+</option></select>
      </div>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Submit Site</button>
    </form>

    <div class="lg:col-span-8 sg-card overflow-hidden">
      <div class="px-6 py-4 border-b border-ink/10"><h3 class="text-sm font-semibold">Your Websites</h3></div>
      <div class="overflow-x-auto">
        <table class="sg-table">
          <thead><tr><th>Website</th><th>Status</th><th>Traffic Health</th><th>Clicks</th><th>Earnings</th></tr></thead>
          <tbody id="tb-sites"><tr><td colspan="5" class="text-center py-8 text-xs text-stone-400">Loading...</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'units'): ?>
  <div class="sg-card p-6 space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h3 class="text-base font-semibold">Your Ad Units &amp; Embed Codes</h3>
        <p class="text-xs text-stone-500">Paste your tag where you want the <strong>Story Ad</strong> to appear, or anywhere before <code>&lt;/body&gt;</code> for <strong>Interstitial</strong> (loads after page load).</p>
      </div>
    </div>
    <div id="units-list" class="space-y-4">Loading...</div>
  </div>

<?php elseif ($tab === 'kyc'): ?>
  <div class="max-w-2xl sg-card p-6 space-y-5">
    <div class="flex items-center justify-between gap-2 border-b border-ink/10 pb-3.5">
      <div>
        <h3 class="text-base font-semibold text-ink">Publisher Identity &amp; Tax Profile (KYC)</h3>
        <p class="text-xs text-stone-500 mt-0.5">Verify your legal identity and payout details for smooth Net-<?php echo $netDays; ?> transfers.</p>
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
        <div><label class="sg-label">Last 4–6 of ID</label><input id="k-id4" type="text" maxlength="6" placeholder="1234" class="sg-input font-mono"></div>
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
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Impressions</div><div id="pa-imp" class="text-2xl font-light mt-1">0</div></div>
    <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Valid Clicks</div><div id="pa-clk" class="text-2xl font-light mt-1">0</div></div>
    <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Page RPM</div><div id="pa-rpm" class="text-2xl font-light text-brand-blue mt-1">$0.00</div></div>
    <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Traffic Quality</div><div id="pa-tq" class="text-2xl font-light text-emerald-700 mt-1">100%</div></div>
  </div>

  <div class="sg-card p-6 mb-6">
    <h3 class="text-sm font-semibold mb-4">Daily Earnings &amp; Clicks (30 Days)</h3>
    <div class="h-[270px]"><canvas id="pubChart"></canvas></div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="sg-card overflow-hidden">
      <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-xs font-bold uppercase tracking-wider text-stone-600">By Format</h3></div>
      <table class="sg-table"><thead><tr><th>Format</th><th>Impr.</th><th>Clicks</th><th>Earned</th></tr></thead><tbody id="pa-fmt"></tbody></table>
    </div>
    <div class="sg-card overflow-hidden">
      <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-xs font-bold uppercase tracking-wider text-stone-600">Top Countries</h3></div>
      <table class="sg-table"><thead><tr><th>Country</th><th>Impr.</th><th>Clicks</th><th>Earned</th></tr></thead><tbody id="pa-geo"></tbody></table>
    </div>
  </div>

  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-xs font-bold uppercase tracking-wider text-stone-600">Top Earning Page URLs</h3></div>
    <table class="sg-table"><thead><tr><th>Page URL</th><th>Impr.</th><th>Clicks</th><th>Earned</th></tr></thead><tbody id="pa-urls"></tbody></table>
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
      ? res.data.payouts.map(p => '<tr><td class=\"font-mono text-xs text-stone-500\">' + SGAds.escapeHtml(p.requested_at) + '</td><td class=\"font-mono text-xs\">' + SGAds.escapeHtml(p.reference_code) + '</td><td class=\"text-xs uppercase\">' + SGAds.escapeHtml(p.payout_method) + '</td><td class=\"font-mono text-xs font-semibold\">' + SGAds.fmtMoney(p.amount_usd) + '</td><td><span class=\"sg-badge sg-badge-' + SGAds.escapeHtml(p.status) + '\">' + SGAds.escapeHtml(p.status) + '</span></td></tr>').join('')
      : '<tr><td colspan=\"5\" class=\"text-center py-8 text-xs text-stone-400\">No payout requests yet.</td></tr>';
  }

  const tbS = document.getElementById('tb-sites');
  if (tbS) {
    const accId = res.data.account_id || 0;
    window.__sgVerifyTags = {};
    tbS.innerHTML = res.data.sites.length
      ? res.data.sites.map(s => {
          const note = s.review_note ? '<div class=\"text-[11px] text-amber-700 mt-0.5\">' + SGAds.escapeHtml(s.review_note) + '</div>' : '';
          const risk = Number(s.risk_score || 0);
          const metaTag = '<meta name=\"socialgem-ads-verify\" content=\"' + s.verify_token + '\">';
          const adsTxt = 'socialgem.net, pub-' + accId + ', DIRECT';
          window.__sgVerifyTags['m_' + s.id] = metaTag;
          window.__sgVerifyTags['a_' + s.id] = adsTxt;
          const verBadges = (Number(s.is_verified) === 1 ? '<span class=\"text-[10px] font-semibold text-emerald-700\">✓ Domain Verified</span>' : '<button type=\"button\" onclick=\"verifySite(' + s.id + ')\" class=\"text-[10.5px] font-semibold text-brand-blue underline cursor-pointer\">Verify Now</button>')
            + ' · <button type=\"button\" onclick=\"SGAds.copyText(window.__sgVerifyTags[\\'m_' + s.id + '\\'], \\'Meta tag copied\\')\" class=\"text-[10.5px] text-stone-500 underline cursor-pointer\">Copy Meta</button>'
            + ' · <button type=\"button\" onclick=\"SGAds.copyText(window.__sgVerifyTags[\\'a_' + s.id + '\\'], \\'ads.txt line copied\\')\" class=\"text-[10.5px] text-stone-500 underline cursor-pointer\">Copy ads.txt</button>';
          return '<tr><td><div class=\"font-semibold text-ink\">' + SGAds.escapeHtml(s.domain) + '</div><div class=\"text-xs text-stone-500\">' + SGAds.escapeHtml(s.site_name) + '</div><div class=\"mt-1\">' + verBadges + '</div>' + note + '</td>' +
            '<td><span class=\"sg-badge sg-badge-' + SGAds.escapeHtml(s.status) + '\">' + SGAds.escapeHtml(s.status) + '</span></td>' +
            '<td class=\"text-xs font-mono ' + (risk >= 40 ? 'text-red-600 font-bold' : 'text-emerald-700') + '\">' + (risk >= 40 ? 'Flagged ('+risk+')' : 'Healthy') + '</td>' +
            '<td class=\"font-mono text-xs\">' + Number(s.total_clicks).toLocaleString() + '</td>' +
            '<td class=\"font-mono text-xs font-semibold\">' + SGAds.fmtMoney(s.total_earnings_usd) + '</td></tr>';
        }).join('')
      : '<tr><td colspan=\"5\" class=\"text-center py-8 text-xs text-stone-400\">Add your first website to get started.</td></tr>';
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

  const jList = document.getElementById('journals-list');
  if (jList) {
    const journals = res.data.open_journals || [];
    if (!journals.length) {
      jList.innerHTML = '<div class=\"col-span-full text-center py-10 text-sm text-stone-500\">You do not have any Open Journals yet. Switch a journal folder to Open inside SocialGem to start growing followers and monetizing reads.</div>';
    } else {
      jList.innerHTML = journals.map(j => {
        const minF = Number(j.min_followers || 50);
        const pct = Math.min(100, Math.round((j.follower_count / minF) * 100));
        const enrolled = Boolean(j.monetization_id);
        const active = enrolled && Number(j.monetization_enabled) === 1;
        const cats = ['General','Technology','Finance','Business','Health','Education','Travel','Lifestyle','Culture','Entertainment'];
        const catOpts = cats.map(c => '<option value=\"' + c + '\"' + (j.monetization_category === c ? ' selected' : '') + '>' + c + '</option>').join('');
        let actionHtml = '';
        if (!j.is_eligible && !enrolled) {
          actionHtml = '<div class=\"text-xs text-stone-500 font-medium\">Need ' + (minF - j.follower_count) + ' more follower(s) to unlock monetization.</div>';
        } else if (enrolled) {
          actionHtml = '<button type=\"button\" onclick=\"toggleJournal(' + j.id + ', ' + (active ? 'false' : 'true') + ')\" class=\"sg-btn ' + (active ? 'sg-btn-outline' : 'sg-btn-primary') + ' sg-btn-sm\">' + (active ? 'Pause Monetization' : 'Resume Monetization') + '</button>';
        } else {
          actionHtml = '<div class=\"flex gap-2 items-center\"><select id=\"jcat-' + j.id + '\" class=\"sg-select py-2 text-xs w-auto\">' + catOpts + '</select><button type=\"button\" onclick=\"enrollJournal(' + j.id + ')\" class=\"sg-btn sg-btn-primary sg-btn-sm whitespace-nowrap\">Enable Monetization</button></div>';
        }
        return '<div class=\"bg-paper border border-ink/10 rounded-2xl p-5 flex flex-col justify-between gap-4\">' +
          '<div>' +
            '<div class=\"flex items-center justify-between gap-2\">' +
              '<div class=\"flex items-center gap-2.5 min-w-0\">' +
                '<div class=\"w-9 h-9 rounded-xl flex items-center justify-center text-white font-bold text-sm flex-shrink-0\" style=\"background:' + SGAds.escapeHtml(j.color || '#007AFF') + ';\">' + SGAds.escapeHtml((j.name || 'J').charAt(0).toUpperCase()) + '</div>' +
                '<div class=\"min-w-0\"><div class=\"font-semibold text-sm text-ink truncate\">' + SGAds.escapeHtml(j.name) + '</div><div class=\"text-[11px] font-mono text-stone-500\">' + j.story_count + ' stories</div></div>' +
              '</div>' +
              '<span class=\"sg-badge ' + (active ? 'sg-badge-active' : (j.is_eligible ? 'sg-badge-blue' : 'sg-badge-paused')) + '\">' + (active ? 'Monetized' : (j.is_eligible ? 'Eligible' : 'Locked')) + '</span>' +
            '</div>' +
            '<div class=\"mt-4\">' +
              '<div class=\"flex justify-between text-[11px] mb-1\"><span class=\"text-stone-500\">Followers</span><span class=\"font-mono font-semibold\">' + j.follower_count + ' / ' + minF + '</span></div>' +
              '<div class=\"h-2 rounded-full bg-zinc-200 overflow-hidden\"><div class=\"h-full rounded-full transition-all\" style=\"width:' + pct + '%;background:' + (j.is_eligible ? '#16A34A' : '#007AFF') + ';\"></div></div>' +
            '</div>' +
            (enrolled ? '<div class=\"grid grid-cols-2 gap-3 mt-4 pt-3 border-t border-ink/[0.08] text-xs\"><div><span class=\"text-stone-400\">Paid Reads</span><div class=\"font-mono font-semibold\">' + Number(j.total_paid_reads || 0).toLocaleString() + '</div></div><div><span class=\"text-stone-400\">Earned</span><div class=\"font-mono font-semibold text-emerald-700\">' + SGAds.fmtMoney(j.total_earnings_usd || 0) + '</div></div></div>' : '') +
          '</div>' +
          '<div class=\"pt-1\">' + actionHtml + '</div>' +
        '</div>';
      }).join('');
    }
  }

  const uList = document.getElementById('units-list');
  if (uList) {
    window.__sgSnippets = {};
    uList.innerHTML = res.data.units.length
      ? res.data.units.map(u => {
          const snippet = '<div data-sg-unit=\"' + u.unit_key + '\" data-sg-format=\"' + u.format + '\"></div>\\n<script async src=\"' + TAG_SRC + '\"><\\/script>';
          window.__sgSnippets[u.unit_key] = snippet;
          return '<div class=\"bg-paper border border-ink/10 rounded-2xl p-4 space-y-2.5\">' +
            '<div class=\"flex flex-wrap items-center justify-between gap-2\">' +
              '<div><span class=\"font-semibold text-sm\">' + SGAds.escapeHtml(u.name) + '</span> <span class=\"text-xs font-mono text-stone-500\">(' + SGAds.escapeHtml(u.domain) + ')</span></div>' +
              '<div class=\"flex items-center gap-2\"><span class=\"sg-badge ' + (u.format==='interstitial'?'sg-badge-blue':'sg-badge-active') + '\">' + (u.format==='interstitial'?'Interstitial':'Story Ad') + '</span>' +
              '<button type=\"button\" onclick=\"SGAds.copyText(window.__sgSnippets[\\'' + u.unit_key + '\\'], \\'Embed code copied!\\')\" class=\"sg-btn sg-btn-outline sg-btn-sm\"><ion-icon name=\"copy-outline\"></ion-icon>Copy</button></div>' +
            '</div>' +
            '<pre class=\"bg-ink text-green-300 text-[11.5px] p-3.5 rounded-xl overflow-x-auto\">' + SGAds.escapeHtml(snippet) + '</pre>' +
            '<div class=\"text-xs text-stone-500 font-mono tnum\">Impr: ' + Number(u.total_impressions) + ' · Clicks: ' + Number(u.total_clicks) + ' · Earned: ' + SGAds.fmtMoney(u.total_earnings_usd) + '</div>' +
          '</div>';
        }).join('')
      : '<div class=\"text-sm text-stone-500\">Add a website first to generate your ad embed codes.</div>';
  }
}

async function loadPubAnalytics() {
  const res = await SGAds.api('api/publisher.php?action=analytics&days=30');
  if (!res.ok) return;
  const t = res.data.totals;
  document.getElementById('pa-imp').innerText = SGAds.fmtCompact(t.impressions);
  document.getElementById('pa-clk').innerText = SGAds.fmtCompact(t.valid_clicks);
  document.getElementById('pa-rpm').innerText = SGAds.fmtMoney(t.rpm_usd);
  document.getElementById('pa-tq').innerText = t.traffic_quality + '%';

  new Chart(document.getElementById('pubChart'), {
    type: 'line',
    data: {
      labels: res.data.series.map(s => s.date.slice(5)),
      datasets: [
        { label: 'Earnings ($)', data: res.data.series.map(s => s.earnings), borderColor: '#16A34A', tension: 0.3, borderWidth: 2 },
        { label: 'Valid Clicks', data: res.data.series.map(s => s.valid_clicks), borderColor: '#007AFF', tension: 0.3, borderWidth: 2 }
      ]
    },
    options: { responsive: true, maintainAspectRatio: false, scales: { x: { grid: { display: false } }, y: { beginAtZero: true } } }
  });

  document.getElementById('pa-fmt').innerHTML = res.data.by_format.map(f => {
    const lbl = f.ad_format === 'interstitial' ? 'Interstitial' : (f.ad_format === 'journal_read' ? 'Open Journal Reads' : 'Story Ad');
    return '<tr><td class=\"text-xs font-semibold\">' + lbl + '</td><td class=\"font-mono text-xs\">' + f.imps + '</td><td class=\"font-mono text-xs\">' + f.clks + '</td><td class=\"font-mono text-xs font-semibold\">' + SGAds.fmtMoney(f.earn) + '</td></tr>';
  }).join('') || '<tr><td colspan=\"4\" class=\"text-center py-6 text-xs text-stone-400\">No data</td></tr>';
  document.getElementById('pa-geo').innerHTML = res.data.by_country.map(g => '<tr><td class=\"font-mono text-xs font-semibold\">' + SGAds.escapeHtml(g.country) + '</td><td class=\"font-mono text-xs\">' + g.imps + '</td><td class=\"font-mono text-xs\">' + g.clks + '</td><td class=\"font-mono text-xs font-semibold\">' + SGAds.fmtMoney(g.earn) + '</td></tr>').join('') || '<tr><td colspan=\"4\" class=\"text-center py-6 text-xs text-stone-400\">No data</td></tr>';
  document.getElementById('pa-urls').innerHTML = res.data.top_urls.map(u => '<tr><td class=\"text-xs max-w-[380px] truncate\">' + SGAds.escapeHtml(u.page_url) + '</td><td class=\"font-mono text-xs\">' + u.imps + '</td><td class=\"font-mono text-xs\">' + u.clks + '</td><td class=\"font-mono text-xs font-semibold\">' + SGAds.fmtMoney(u.earn) + '</td></tr>').join('') || '<tr><td colspan=\"4\" class=\"text-center py-6 text-xs text-stone-400\">No page data yet</td></tr>';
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

async function enrollJournal(folderId) {
  const category = document.getElementById('jcat-' + folderId)?.value || 'General';
  const res = await SGAds.api('api/publisher.php?action=enroll_journal', { method: 'POST', body: { folder_id: folderId, category } });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); loadPubOverview(); }
  else SGAds.toast(res.data.error || 'Could not enable monetization', 'error');
}

async function toggleJournal(folderId, enabled) {
  const res = await SGAds.api('api/publisher.php?action=toggle_journal', { method: 'POST', body: { folder_id: folderId, enabled } });
  if (res.ok) { SGAds.toast(enabled ? 'Monetization resumed' : 'Monetization paused', 'success'); loadPubOverview(); }
  else SGAds.toast(res.data.error || 'Update failed', 'error');
}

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
