<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);

sg_render_app_start([
    'title'    => 'Campaigns',
    'active'   => 'campaigns',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<!-- Summary KPI Ribbon -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
  <div class="sg-kpi"><div class="text-[10px] font-mono uppercase text-stone-500">Active</div><div id="sum-act" class="sg-kpi-val text-2xl font-light text-emerald-700 mt-1">0</div></div>
  <div class="sg-kpi"><div class="text-[10px] font-mono uppercase text-stone-500">In Review</div><div id="sum-rev" class="sg-kpi-val text-2xl font-light text-amber-700 mt-1">0</div></div>
  <div class="sg-kpi"><div class="text-[10px] font-mono uppercase text-stone-500">Total Clicks</div><div id="sum-clk" class="sg-kpi-val text-2xl font-light text-ink mt-1">0</div></div>
  <div class="sg-kpi"><div class="text-[10px] font-mono uppercase text-stone-500">Total Spend</div><div id="sum-spd" class="sg-kpi-val text-2xl font-light text-brand-blue mt-1">$0.00</div></div>
</div>

<!-- Scrollable Filter Tabs + Live Search -->
<div class="flex flex-col md:flex-row md:items-center justify-between gap-3 mb-5">
  <div class="sg-tab-strip" id="status-tabs">
    <?php foreach (['all' => 'All', 'active' => 'Active', 'pending_review' => 'In Review', 'paused' => 'Paused', 'draft' => 'Drafts', 'rejected' => 'Rejected'] as $val => $label): ?>
      <button type="button" data-status="<?php echo $val; ?>" onclick="setFilter('<?php echo $val; ?>')"
        class="tab-btn px-4 py-2 rounded-full text-xs font-semibold border transition-colors cursor-pointer <?php echo $val === 'all' ? 'bg-ink text-white border-ink' : 'bg-white text-stone-600 border-ink/15 hover:border-ink'; ?>">
        <?php echo $label; ?>
      </button>
    <?php endforeach; ?>
  </div>
  <div class="flex items-center gap-2">
    <div class="relative flex-1 md:w-56">
      <ion-icon name="search-outline" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-stone-400 text-[16px]"></ion-icon>
      <input id="camp-search" type="search" oninput="renderCampaigns()" placeholder="Search campaigns..." class="sg-input pl-9 py-2 text-xs">
    </div>
    <a href="create-ad" class="sg-btn sg-btn-primary sg-btn-sm flex-shrink-0">
      <ion-icon name="add" class="text-[15px]"></ion-icon>
      <span class="hidden sm:inline">New</span>
    </a>
  </div>
</div>

<!-- Mobile Cards View -->
<div id="campaigns-mobile" class="md:hidden space-y-3">
  <div class="sg-card p-5 space-y-3"><div class="sg-skeleton h-4 w-2/3"></div><div class="sg-skeleton h-3 w-1/2"></div></div>
</div>

<!-- Desktop Table View -->
<div class="hidden md:block sg-card overflow-hidden">
  <div class="overflow-x-auto">
    <table class="sg-table">
      <thead>
        <tr>
          <th>Campaign / Creative</th>
          <th>Format</th>
          <th>Status</th>
          <th>Review</th>
          <th>Budget / Bid</th>
          <th>Impr.</th>
          <th>Clicks / CTR</th>
          <th>Spend</th>
          <th class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody id="campaigns-tbody">
        <tr><td colspan="9" class="p-6"><div class="sg-skeleton h-4 w-full mb-2"></div><div class="sg-skeleton h-4 w-3/4"></div></td></tr>
      </tbody>
    </table>
  </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
let currentFilter = 'all';
let cachedRows = [];

function setFilter(status) {
  currentFilter = status;
  document.querySelectorAll('.tab-btn').forEach(b => {
    const active = b.getAttribute('data-status') === status;
    b.className = active
      ? 'tab-btn px-4 py-2 rounded-full text-xs font-semibold border transition-colors cursor-pointer bg-ink text-white border-ink'
      : 'tab-btn px-4 py-2 rounded-full text-xs font-semibold border transition-colors cursor-pointer bg-white text-stone-600 border-ink/15 hover:border-ink';
  });
  loadCampaigns();
}

async function loadCampaigns() {
  const res = await SGAds.api(`api/campaigns.php?action=list&status=${encodeURIComponent(currentFilter)}`);
  if (!res.ok) {
    SGAds.toast(res.data.error || 'Failed to load campaigns', 'error');
    return;
  }
  cachedRows = res.data.campaigns || [];
  let act = 0, rev = 0, clks = 0, spd = 0;
  cachedRows.forEach(c => {
    if (c.status === 'active') act++;
    if (c.status === 'pending_review') rev++;
    clks += Number(c.total_clicks || 0);
    spd += Number(c.spent_usd || 0);
  });
  document.getElementById('sum-act').innerText = act;
  document.getElementById('sum-rev').innerText = rev;
  document.getElementById('sum-clk').innerText = SGAds.fmtCompact(clks);
  document.getElementById('sum-spd').innerText = SGAds.fmtMoney(spd);
  renderCampaigns();
}

function renderCampaigns() {
  const q = (document.getElementById('camp-search')?.value || '').trim().toLowerCase();
  const rows = q
    ? cachedRows.filter(c => (c.name + ' ' + (c.headline || '')).toLowerCase().includes(q))
    : cachedRows;

  const tbody = document.getElementById('campaigns-tbody');
  const mob = document.getElementById('campaigns-mobile');

  if (!rows.length) {
    const empty = `<div class="sg-card p-10 text-center text-stone-500 text-sm">No campaigns match. <a href="create-ad" class="text-brand-blue font-semibold underline">Create one now</a>.</div>`;
    mob.innerHTML = empty;
    tbody.innerHTML = `<tr><td colspan="9" class="text-center py-12 text-stone-500 text-sm">No campaigns found. <a href="create-ad" class="text-brand-blue font-semibold underline">Create one now</a>.</td></tr>`;
    return;
  }

  mob.innerHTML = rows.map(c => {
    const imps = Number(c.total_impressions || 0);
    const clks = Number(c.total_clicks || 0);
    const ctr = imps > 0 ? ((clks / imps) * 100).toFixed(2) : '0.00';
    const fmt = c.format === 'interstitial' ? 'Interstitial' : 'Story Ad';
    const toggleBtn = c.status === 'active'
      ? `<button onclick="updateStatus(${c.id},'paused')" class="sg-btn sg-btn-outline sg-btn-sm flex-1">Pause</button>`
      : ((c.status === 'paused' || c.status === 'draft')
          ? `<button onclick="updateStatus(${c.id},'active')" class="sg-btn sg-btn-blue sg-btn-sm flex-1">${c.status==='draft'?'Submit':'Resume'}</button>` : '');
    return `
      <div class="sg-card p-4 space-y-3">
        <div class="flex items-start justify-between gap-2">
          <div class="min-w-0">
            <div class="font-semibold text-sm text-ink truncate">${SGAds.escapeHtml(c.name)}</div>
            <div class="text-xs text-stone-500 truncate">${SGAds.escapeHtml(c.headline || '')}</div>
          </div>
          <span class="sg-badge sg-badge-${SGAds.escapeHtml(c.status)}">${SGAds.escapeHtml(c.status.replace('_',' '))}</span>
        </div>
        <div class="flex items-center gap-2 text-[11px]">
          <span class="sg-badge sg-badge-blue">${fmt}</span>
          <span class="sg-badge sg-badge-${SGAds.escapeHtml(c.latest_review_status || 'pending')}">${SGAds.escapeHtml((c.latest_review_status||'pending').replace('_',' '))}</span>
        </div>
        <div class="grid grid-cols-3 gap-2 pt-2 border-t border-ink/[0.06] text-xs tnum">
          <div><span class="text-[10px] text-stone-400 block">Impr.</span><strong>${SGAds.fmtCompact(imps)}</strong></div>
          <div><span class="text-[10px] text-stone-400 block">Clicks</span><strong>${SGAds.fmtCompact(clks)} (${ctr}%)</strong></div>
          <div><span class="text-[10px] text-stone-400 block">Spend</span><strong>${SGAds.fmtMoney(c.spent_usd)}</strong></div>
        </div>
        <div class="flex items-center gap-2 pt-1">
          <a href="edit-campaign?id=${c.id}" class="sg-btn sg-btn-outline sg-btn-sm">Edit / A/B</a>
          ${toggleBtn}
          <button onclick="deleteCampaign(${c.id})" class="sg-btn sg-btn-danger sg-btn-sm">Delete</button>
        </div>
      </div>`;
  }).join('');

  tbody.innerHTML = rows.map(c => {
    const imps = Number(c.total_impressions || 0);
    const clks = Number(c.total_clicks || 0);
    const ctr = imps > 0 ? ((clks / imps) * 100).toFixed(2) : '0.00';
    const fmt = c.format === 'interstitial' ? 'Interstitial' : 'Story Ad';
    const budget = c.budget_type === 'lifetime' ? `${SGAds.fmtMoney(c.lifetime_budget_usd)} life` : `${SGAds.fmtMoney(c.daily_budget_usd)}/day`;
    const bid = c.bid_amount_usd ? `${SGAds.fmtMoney(c.bid_amount_usd)} ${(c.billing_model||'cpc').toUpperCase()}` : '';
    const revNote = c.latest_review_note ? `<div class="text-[11px] text-amber-700 mt-0.5">${SGAds.escapeHtml(c.latest_review_note)}</div>` : '';
    const toggleBtn = c.status === 'active'
      ? `<button onclick="updateStatus(${c.id},'paused')" class="sg-btn sg-btn-outline sg-btn-sm">Pause</button>`
      : ((c.status === 'paused' || c.status === 'draft')
          ? `<button onclick="updateStatus(${c.id},'active')" class="sg-btn sg-btn-blue sg-btn-sm">${c.status==='draft'?'Submit':'Resume'}</button>` : '');
    return `
      <tr>
        <td>
          <div class="font-semibold text-ink">${SGAds.escapeHtml(c.name)}</div>
          <div class="text-xs text-stone-500 max-w-[240px] truncate">${SGAds.escapeHtml(c.headline || '')}</div>
          ${revNote}
        </td>
        <td><span class="sg-badge sg-badge-blue">${fmt}</span></td>
        <td><span class="sg-badge sg-badge-${SGAds.escapeHtml(c.status)}">${SGAds.escapeHtml(c.status.replace('_',' '))}</span></td>
        <td><span class="sg-badge sg-badge-${SGAds.escapeHtml(c.latest_review_status || 'pending')}">${SGAds.escapeHtml((c.latest_review_status||'pending').replace('_',' '))}</span></td>
        <td><div class="text-xs font-semibold text-ink">${budget}</div><div class="text-[11px] font-mono text-stone-500">${bid}</div></td>
        <td class="font-mono text-xs">${imps.toLocaleString()}</td>
        <td class="font-mono text-xs">${clks.toLocaleString()} <span class="text-stone-400">(${ctr}%)</span></td>
        <td class="font-mono text-xs font-semibold">${SGAds.fmtMoney(c.spent_usd)}</td>
        <td class="text-right">
          <div class="inline-flex items-center gap-1.5">
            <a href="edit-campaign?id=${c.id}" class="sg-btn sg-btn-outline sg-btn-sm">Edit / A/B</a>
            ${toggleBtn}
            <button onclick="deleteCampaign(${c.id})" title="Delete" class="w-8 h-8 rounded-full border border-ink/10 hover:bg-red-50 hover:text-red-600 flex items-center justify-center text-stone-400 cursor-pointer">
              <ion-icon name="trash-outline" class="text-[15px]"></ion-icon>
            </button>
          </div>
        </td>
      </tr>`;
  }).join('');
}

async function updateStatus(id, status) {
  const res = await SGAds.api('api/campaigns.php?action=update_status', { method: 'POST', body: { campaign_id: id, status } });
  if (res.ok) { SGAds.toast('Campaign updated', 'success'); loadCampaigns(); }
  else SGAds.toast(res.data.error || 'Could not update', 'error');
}

async function deleteCampaign(id) {
  if (!confirm('Delete this campaign permanently?')) return;
  const res = await SGAds.api('api/campaigns.php?action=delete', { method: 'POST', body: { campaign_id: id } });
  if (res.ok) { SGAds.toast('Campaign deleted', 'success'); loadCampaigns(); }
  else SGAds.toast(res.data.error || 'Could not delete', 'error');
}

document.addEventListener('DOMContentLoaded', loadCampaigns);
</script>
HTML;
sg_render_app_end('', $extraScripts);
