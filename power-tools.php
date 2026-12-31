<?php
/**
 * SocialGem Ads Platform — Power Tools Hub (/power-tools)
 * Automated Rules, Bulk CSV & Playbooks, DCO, Tidings Takeover Booking,
 * Scheduled Email Reports, Refunds & Credit Notes, Referral Program & 2FA.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$aid = (int)$account['id'];
$myCamps = $conn->query("SELECT id, name FROM ad_campaigns WHERE account_id = $aid ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
$tab = strtolower(trim((string)($_GET['tab'] ?? 'rules')));

sg_render_app_start([
    'title'    => 'Power Tools',
    'active'   => 'power',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<div class="sg-tab-strip mb-6">
  <?php foreach ([
      'rules'    => 'Auto Rules',
      'bulk'     => 'Bulk CSV & Playbooks',
      'dco'      => 'DCO Matrix',
      'sponsors' => 'Tidings Takeover',
      'reports'  => 'Email Reports',
      'refunds'  => 'Refunds & Credit Notes',
      'referrals'=> 'Referrals (5%)',
      'security' => '2FA Security',
  ] as $k => $lbl): ?>
    <a href="?tab=<?php echo $k; ?>" class="px-4 py-2 rounded-full text-xs font-semibold border transition-colors <?php echo $tab === $k ? 'bg-ink text-white border-ink' : 'bg-white text-stone-600 border-ink/15 hover:border-ink'; ?>"><?php echo $lbl; ?></a>
  <?php endforeach; ?>
</div>

<?php if ($tab === 'rules'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="rule-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
      <h2 class="text-base font-semibold">Create Automated Rule</h2>
      <p class="text-xs text-stone-500">Evaluated automatically every 15 minutes to protect ROI.</p>
      <input id="r-name" type="text" required placeholder="e.g., Pause low-CTR ads" class="sg-input">
      <div class="grid grid-cols-2 gap-3">
        <select id="r-metric" class="sg-select text-xs"><option value="ctr_pct">CTR (%)</option><option value="cpc_usd">Avg CPC ($)</option><option value="spend_usd">Spend ($)</option></select>
        <select id="r-op" class="sg-select text-xs"><option value="lt">Less Than (&lt;)</option><option value="gt">Greater Than (&gt;)</option></select>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <input id="r-thresh" type="number" step="0.01" value="0.50" required placeholder="Threshold" class="sg-input">
        <input id="r-minimp" type="number" value="500" required placeholder="Min Impr." class="sg-input">
      </div>
      <select id="r-act" class="sg-select text-xs">
        <option value="pause_campaign">Auto-Pause Campaign</option>
        <option value="increase_bid_15pct">Increase Bid +15%</option>
        <option value="decrease_bid_15pct">Decrease Bid -15%</option>
        <option value="notify_only">Send Alert Only</option>
      </select>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Activate Rule</button>
    </form>
    <div class="lg:col-span-7 sg-card p-6 space-y-3">
      <h3 class="text-sm font-semibold">Active Rules</h3>
      <div id="rules-list" class="divide-y divide-ink/[0.07]">Loading...</div>
    </div>
  </div>

<?php elseif ($tab === 'bulk'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-5 sg-card p-6 space-y-4">
      <h2 class="text-base font-semibold">1-Click Industry Playbooks</h2>
      <p class="text-xs text-stone-500">Click any playbook to pre-fill the CSV uploader with proven settings.</p>
      <div class="space-y-2.5">
        <button type="button" onclick="loadPlaybook('saas')" class="w-full text-left p-3.5 rounded-2xl bg-paper border border-ink/10 hover:border-ink cursor-pointer"><div class="font-semibold text-xs">SaaS Product Launch</div><div class="text-[11px] text-stone-500">CPC $0.30 · Story Ad + Interstitial</div></button>
        <button type="button" onclick="loadPlaybook('ecom')" class="w-full text-left p-3.5 rounded-2xl bg-paper border border-ink/10 hover:border-ink cursor-pointer"><div class="font-semibold text-xs">E-Commerce Flash Sale</div><div class="text-[11px] text-stone-500">CPC $0.22 · High-impact Interstitial</div></button>
        <button type="button" onclick="loadPlaybook('journal')" class="w-full text-left p-3.5 rounded-2xl bg-paper border border-ink/10 hover:border-ink cursor-pointer"><div class="font-semibold text-xs">Open Journal Growth</div><div class="text-[11px] text-stone-500">CPC $0.15 · Native Story Ad</div></button>
      </div>
    </div>
    <form id="csv-form" class="lg:col-span-7 sg-card p-6 space-y-4">
      <h2 class="text-base font-semibold">Bulk CSV Campaign Importer</h2>
      <p class="text-xs text-stone-500 font-mono">name,objective,daily_budget,billing_model,bid,format,headline,body,cta_url</p>
      <textarea id="csv-text" rows="7" required placeholder="Launch Camp 1,traffic,25,cpc,0.25,story_ad,Headline here,Short compelling copy,https://example.com" class="sg-textarea font-mono text-xs"></textarea>
      <button type="submit" class="sg-btn sg-btn-primary">Import All Campaigns</button>
    </form>
  </div>

<?php elseif ($tab === 'dco'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="dco-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
      <h2 class="text-base font-semibold">Dynamic Creative Optimization (DCO)</h2>
      <p class="text-xs text-stone-500">Add multiple headlines, bodies &amp; images; our engine mixes &amp; serves top performers.</p>
      <select id="d-camp" class="sg-select text-xs"><?php foreach ($myCamps as $mc): ?><option value="<?php echo (int)$mc['id']; ?>"><?php echo SGDB::e($mc['name']); ?></option><?php endforeach; ?></select>
      <select id="d-type" class="sg-select text-xs"><option value="headline">Headline</option><option value="body">Ad Copy</option><option value="image">Image URL</option><option value="cta">CTA Label</option></select>
      <input id="d-val" type="text" required placeholder="Enter headline, copy, or image URL..." class="sg-input">
      <button type="submit" class="sg-btn sg-btn-blue w-full">Add Asset</button>
    </form>
    <div class="lg:col-span-7 sg-card p-6 space-y-3">
      <h3 class="text-sm font-semibold">DCO Asset Pool</h3>
      <div id="dco-list" class="divide-y divide-ink/[0.07]">Loading...</div>
    </div>
  </div>

<?php elseif ($tab === 'sponsors'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="sp-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
      <h2 class="text-base font-semibold">Book Exclusive Tidings Takeover</h2>
      <p class="text-xs text-stone-500">Reserve an exclusive 24-hour flat-rate sponsorship inside Tidings newsletter (<strong id="sp-price">$150</strong>/day).</p>
      <input id="sp-date" type="date" min="<?php echo gmdate('Y-m-d', strtotime('+1 day')); ?>" required class="sg-input">
      <select id="sp-slot" class="sg-select text-xs"><option value="tidings_newsletter_takeover">Tidings Newsletter Exclusive</option><option value="socialgem_homepage_spotlight">SocialGem Homepage Spotlight</option></select>
      <input id="sp-hl" type="text" required placeholder="Sponsored headline..." class="sg-input">
      <textarea id="sp-bd" rows="3" required placeholder="Sponsored newsletter message..." class="sg-textarea"></textarea>
      <input id="sp-url" type="url" required placeholder="https://..." class="sg-input">
      <button type="submit" class="sg-btn sg-btn-primary w-full">Reserve Date</button>
    </form>
    <div class="lg:col-span-7 sg-card p-6 space-y-3">
      <h3 class="text-sm font-semibold">Your Sponsorship Bookings</h3>
      <div id="sp-list" class="divide-y divide-ink/[0.07]">Loading...</div>
    </div>
  </div>

<?php elseif ($tab === 'reports'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="rep-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
      <h2 class="text-base font-semibold">Automated Email Reports</h2>
      <p class="text-xs text-stone-500">Receive executive performance summaries automatically in your inbox.</p>
      <input id="rep-email" type="email" required value="<?php echo SGDB::e($account['contact_email'] ?: ''); ?>" placeholder="team@company.com" class="sg-input">
      <select id="rep-freq" class="sg-select text-xs"><option value="weekly">Weekly (Every Monday)</option><option value="monthly">Monthly (1st of Month)</option></select>
      <select id="rep-scope" class="sg-select text-xs"><option value="advertiser">Advertiser Performance</option><option value="publisher">Publisher Earnings</option><option value="both">Both</option></select>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Schedule Report</button>
    </form>
    <div class="lg:col-span-7 sg-card p-6 space-y-3">
      <h3 class="text-sm font-semibold">Active Schedules</h3>
      <div id="rep-list" class="divide-y divide-ink/[0.07]">Loading...</div>
    </div>
  </div>

<?php elseif ($tab === 'refunds'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="ref-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
      <h2 class="text-base font-semibold">Request Wallet Refund</h2>
      <p class="text-xs text-stone-500">Request a refund of unused wallet balance. Approved refunds generate printable Credit Notes.</p>
      <input id="rf-amt" type="number" step="0.01" min="1" required placeholder="Amount (USD)" class="sg-input">
      <textarea id="rf-reason" rows="3" required placeholder="Reason for refund..." class="sg-textarea"></textarea>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Submit Refund Request</button>
    </form>
    <div class="lg:col-span-7 sg-card p-6 space-y-3">
      <h3 class="text-sm font-semibold">Refund &amp; Credit Notes</h3>
      <div id="ref-list" class="divide-y divide-ink/[0.07]">Loading...</div>
    </div>
  </div>

<?php elseif ($tab === 'referrals'): ?>
  <div class="max-w-2xl sg-card p-6 sm:p-8 space-y-5">
    <div class="text-xs font-mono uppercase tracking-[0.2em] text-brand-blue">Referral Program</div>
    <h2 class="font-serif text-3xl font-bold">Earn 5% Bonus Ad Credit</h2>
    <p class="text-sm text-stone-600">Share your link with other brands or creators. Whenever they deposit funds, <strong>5% bonus ad credit</strong> is added straight to your wallet automatically.</p>
    <div class="flex flex-col sm:flex-row gap-2">
      <input id="ref-link" type="text" readonly class="sg-input font-mono text-xs flex-1">
      <button type="button" onclick="SGAds.copyText(document.getElementById('ref-link').value,'Referral link copied!')" class="sg-btn sg-btn-primary sg-btn-sm">Copy Link</button>
    </div>
    <div class="grid grid-cols-2 gap-4 pt-3 border-t border-ink/10">
      <div><div class="text-[10px] font-mono uppercase text-stone-400">Referred Accounts</div><div id="ref-cnt" class="text-2xl font-light mt-1">0</div></div>
      <div><div class="text-[10px] font-mono uppercase text-stone-400">Bonus Credit Earned</div><div id="ref-earn" class="text-2xl font-light text-emerald-700 mt-1">$0.00</div></div>
    </div>
  </div>

<?php else: ?>
  <div class="max-w-xl sg-card p-6 sm:p-8 space-y-5">
    <div class="flex items-center justify-between">
      <div>
        <h2 class="text-base font-semibold">Two-Factor Authentication (2FA / TOTP)</h2>
        <p class="text-xs text-stone-500">Protect your wallet, API keys, and admin approvals with an authenticator app.</p>
      </div>
      <span id="totp-badge" class="sg-badge sg-badge-paused">Off</span>
    </div>
    <div id="totp-setup" class="space-y-4">
      <button type="button" onclick="initTotp()" class="sg-btn sg-btn-primary">Generate 2FA Secret</button>
      <div id="totp-qr-wrap" class="hidden space-y-3 pt-3 border-t border-ink/10">
        <div class="text-xs text-stone-600">Scan with Google Authenticator / Authy or enter key manually: <strong id="totp-secret" class="font-mono"></strong></div>
        <img id="totp-qr" src="" alt="2FA QR" class="w-44 h-44 rounded-2xl border border-ink/10">
        <div class="flex gap-2">
          <input id="totp-code" type="text" maxlength="6" placeholder="6-digit code" class="sg-input font-mono w-40">
          <button type="button" onclick="enableTotp()" class="sg-btn sg-btn-blue sg-btn-sm">Verify &amp; Enable</button>
        </div>
      </div>
    </div>
    <div id="totp-active" class="hidden">
      <button type="button" onclick="disableTotp()" class="sg-btn sg-btn-danger sg-btn-sm">Disable 2FA</button>
    </div>
  </div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
async function loadPower() {
  const res = await SGAds.api('api/power.php?action=overview');
  if (!res.ok) return;
  const d = res.data;

  const rl = document.getElementById('rules-list');
  if (rl) rl.innerHTML = d.rules.length
    ? d.rules.map(r => `<div class="py-3 flex justify-between items-center text-xs"><div><strong>${SGAds.escapeHtml(r.name)}</strong><div class="font-mono text-[11px] text-stone-500">If ${r.metric} ${r.operator==='lt'?'<':'>'} ${r.threshold_value} (min ${r.min_impressions} impr) → ${r.action_type}</div></div><button onclick="delRule(${r.id})" class="text-red-600 font-semibold cursor-pointer">Delete</button></div>`).join('')
    : '<div class="py-6 text-xs text-stone-400 text-center">No automated rules yet.</div>';

  const dl = document.getElementById('dco-list');
  if (dl) dl.innerHTML = d.dco_assets.length
    ? d.dco_assets.map(a => `<div class="py-3 flex justify-between text-xs"><div><span class="sg-badge sg-badge-blue mr-2">${a.asset_type}</span><span>${SGAds.escapeHtml(a.asset_value)}</span></div><span class="font-mono text-stone-400">${a.clicks}/${a.impressions}</span></div>`).join('')
    : '<div class="py-6 text-xs text-stone-400 text-center">No DCO assets yet.</div>';

  if (document.getElementById('sp-price')) document.getElementById('sp-price').innerText = SGAds.fmtMoney(d.takeover_price);
  const sl = document.getElementById('sp-list');
  if (sl) sl.innerHTML = d.bookings.length
    ? d.bookings.map(b => `<div class="py-3 flex justify-between items-center text-xs"><div><strong>${b.booking_date}</strong> · ${SGAds.escapeHtml(b.headline)}<div class="text-[11px] text-stone-500">${SGAds.fmtMoney(b.price_usd)}</div></div><span class="sg-badge sg-badge-${b.status}">${b.status}</span></div>`).join('')
    : '<div class="py-6 text-xs text-stone-400 text-center">No sponsorship bookings yet.</div>';

  const repL = document.getElementById('rep-list');
  if (repL) repL.innerHTML = d.reports.length
    ? d.reports.map(r => `<div class="py-3 flex justify-between text-xs"><div><strong>${SGAds.escapeHtml(r.recipient_email)}</strong><div class="text-stone-500 uppercase font-mono text-[10px]">${r.frequency} · ${r.report_scope}</div></div><span class="sg-badge sg-badge-active">Active</span></div>`).join('')
    : '<div class="py-6 text-xs text-stone-400 text-center">No scheduled reports yet.</div>';

  const refL = document.getElementById('ref-list');
  if (refL) refL.innerHTML = d.refunds.length
    ? d.refunds.map(r => `<div class="py-3 flex justify-between items-center text-xs"><div><strong>${SGAds.fmtMoney(r.amount_usd)}</strong> · ${SGAds.escapeHtml(r.credit_note_number || '')}<div class="text-stone-500">${SGAds.escapeHtml(r.reason)}</div></div><div class="flex items-center gap-2"><span class="sg-badge sg-badge-${r.status}">${r.status}</span><a href="credit-note?id=${r.id}" class="text-brand-blue underline font-semibold">PDF</a></div></div>`).join('')
    : '<div class="py-6 text-xs text-stone-400 text-center">No refund requests.</div>';

  if (document.getElementById('ref-link')) {
    document.getElementById('ref-link').value = location.origin + '/login?ref=' + d.referral_code;
    document.getElementById('ref-cnt').innerText = d.referral_stats.cnt || 0;
    document.getElementById('ref-earn').innerText = SGAds.fmtMoney(d.referral_stats.earned || 0);
  }

  if (document.getElementById('totp-badge')) {
    const on = Boolean(d.totp_enabled);
    document.getElementById('totp-badge').className = 'sg-badge ' + (on ? 'sg-badge-active' : 'sg-badge-paused');
    document.getElementById('totp-badge').innerText = on ? 'Protected' : 'Off';
    document.getElementById('totp-setup').classList.toggle('hidden', on);
    document.getElementById('totp-active').classList.toggle('hidden', !on);
  }
}

function loadPlaybook(key) {
  const samples = {
    saas: "name,objective,daily_budget,billing_model,bid,format,headline,body,cta_url\nSaaS Launch Story,traffic,30,cpc,0.30,story_ad,Build faster without the bloat,A calm workspace designed for founders who ship weekly.,https://socialgem.net\nSaaS Launch Interstitial,awareness,25,cpm,2.80,interstitial,Try our 14-day free workspace,Everything your team needs in one clean tab.,https://socialgem.net",
    ecom: "name,objective,daily_budget,billing_model,bid,format,headline,body,cta_url\nWeekend Flash Drop,traffic,40,cpc,0.22,interstitial,48-Hour Archive Sale — Up to 35% Off,Limited small-batch pieces crafted for everyday carry.,https://socialgem.net",
    journal: "name,objective,daily_budget,billing_model,bid,format,headline,body,cta_url\nGrow My Open Journal,journal_follows,15,cpc,0.15,story_ad,Weekly essays on slow tech & quiet ambition,Follow along by email every Sunday morning.,https://socialgem.net/discover"
  };
  document.getElementById('csv-text').value = samples[key] || '';
  SGAds.toast('Playbook loaded — edit your URL & click Import!', 'info');
}

const rf = document.getElementById('rule-form');
if (rf) rf.addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/power.php?action=create_rule', { method:'POST', body:{ name:document.getElementById('r-name').value, metric:document.getElementById('r-metric').value, operator:document.getElementById('r-op').value, threshold_value:Number(document.getElementById('r-thresh').value), min_impressions:Number(document.getElementById('r-minimp').value), action_type:document.getElementById('r-act').value }});
  if (r.ok) { SGAds.toast(r.data.message,'success'); rf.reset(); loadPower(); } else SGAds.toast(r.data.error,'error');
});
async function delRule(id) { await SGAds.api('api/power.php?action=delete_rule', { method:'POST', body:{ rule_id:id }}); loadPower(); }

const cf = document.getElementById('csv-form');
if (cf) cf.addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/power.php?action=bulk_csv', { method:'POST', body:{ csv_text:document.getElementById('csv-text').value }});
  if (r.ok) { SGAds.toast(r.data.message,'success'); } else SGAds.toast(r.data.error,'error');
});

const df = document.getElementById('dco-form');
if (df) df.addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/power.php?action=add_dco', { method:'POST', body:{ campaign_id:Number(document.getElementById('d-camp').value), asset_type:document.getElementById('d-type').value, asset_value:document.getElementById('d-val').value }});
  if (r.ok) { SGAds.toast(r.data.message,'success'); document.getElementById('d-val').value=''; loadPower(); } else SGAds.toast(r.data.error,'error');
});

const sf = document.getElementById('sp-form');
if (sf) sf.addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/power.php?action=book_sponsorship', { method:'POST', body:{ booking_date:document.getElementById('sp-date').value, slot_type:document.getElementById('sp-slot').value, headline:document.getElementById('sp-hl').value, body:document.getElementById('sp-bd').value, cta_url:document.getElementById('sp-url').value }});
  if (r.ok) { SGAds.toast(r.data.message,'success'); sf.reset(); loadPower(); } else SGAds.toast(r.data.error,'error');
});

const repf = document.getElementById('rep-form');
if (repf) repf.addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/power.php?action=schedule_report', { method:'POST', body:{ recipient_email:document.getElementById('rep-email').value, frequency:document.getElementById('rep-freq').value, report_scope:document.getElementById('rep-scope').value }});
  if (r.ok) { SGAds.toast(r.data.message,'success'); loadPower(); } else SGAds.toast(r.data.error,'error');
});

const reff = document.getElementById('ref-form');
if (reff) reff.addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/power.php?action=request_refund', { method:'POST', body:{ amount_usd:Number(document.getElementById('rf-amt').value), reason:document.getElementById('rf-reason').value }});
  if (r.ok) { SGAds.toast(r.data.message,'success'); reff.reset(); loadPower(); } else SGAds.toast(r.data.error,'error');
});

async function initTotp() {
  const r = await SGAds.api('api/power.php?action=totp_init', { method:'POST', body:{} });
  if (r.ok) {
    document.getElementById('totp-secret').innerText = r.data.secret;
    document.getElementById('totp-qr').src = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' + encodeURIComponent(r.data.otpauth_uri);
    document.getElementById('totp-qr-wrap').classList.remove('hidden');
  }
}
async function enableTotp() {
  const r = await SGAds.api('api/power.php?action=totp_enable', { method:'POST', body:{ code:document.getElementById('totp-code').value }});
  if (r.ok) { SGAds.toast(r.data.message,'success'); loadPower(); } else SGAds.toast(r.data.error,'error');
}
async function disableTotp() {
  if (!confirm('Disable 2FA?')) return;
  const r = await SGAds.api('api/power.php?action=totp_disable', { method:'POST', body:{} });
  if (r.ok) { SGAds.toast(r.data.message,'success'); loadPower(); }
}

document.addEventListener('DOMContentLoaded', loadPower);
</script>
HTML;
sg_render_app_end('', $extraScripts);
