<?php
/**
 * SocialGem Ads — Open Journals Monetization Studio
 * Dedicated creator monetization portal for SocialGem Open Journals (50+ active followers).
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$minPayout = (float)SGDB::setting('publisher_min_payout_usd', 50.0);
$netDays = (int)SGDB::setting('publisher_net_days', 30);
$minFollowers = (int)SGDB::setting('journal_min_followers', 50);

sg_render_app_start([
    'title'    => 'Open Journals',
    'active'   => 'journals',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<!-- Clean Page Header -->
<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
  <div>
    <h2 class="text-2xl sm:text-[26px] font-medium tracking-tight text-ink">Open Journals</h2>
    <p class="text-[13px] text-zinc-500 mt-0.5">
      Earn per completed story read once a journal reaches <?php echo $minFollowers; ?> active followers. Rates scale by category and reader location.
    </p>
  </div>
  <div class="flex items-center gap-2">
    <a href="publishers?tab=kyc" class="sg-btn sg-btn-outline sg-btn-sm">Tax &amp; Payout Profile</a>
  </div>
</div>

<!-- Unified Hairline Metric Strip -->
<div class="sg-metric-strip mb-6">
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Available to Withdraw</div>
    <div id="jn-avail" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-emerald-700 mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-500 mt-1.5">Min payout $<?php echo number_format($minPayout, 0); ?></div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Pending (Net-<?php echo $netDays; ?>)</div>
    <div id="jn-pend" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-500 mt-1.5">Matures after <?php echo $netDays; ?> days</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Journal Earnings</div>
    <div id="jn-earned" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-500 mt-1.5">Lifetime from reads</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Completed Paid Reads</div>
    <div id="jn-reads" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">0</div>
    <div class="text-[12px] text-zinc-500 mt-1.5">Across monetized journals</div>
  </div>
</div>

<!-- Your Open Journals Shelf -->
<div class="mb-8">
  <div class="flex items-center justify-between gap-2 mb-4">
    <div>
      <h3 class="text-[15px] font-semibold text-ink">Your Open Journals</h3>
      <p class="text-[12.5px] text-zinc-500 mt-0.5">Select a story category and enable monetization on any eligible journal.</p>
    </div>
    <span id="jn-count" class="text-[12px] text-zinc-400 tnum"></span>
  </div>

  <div id="journals-grid" class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <div class="col-span-full sg-card p-10 text-center text-[13px] text-zinc-400">Loading your Open Journals...</div>
  </div>
</div>

<!-- Creator Payouts Section -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
  <form id="jn-payout-form" class="lg:col-span-5 sg-card p-5 sm:p-6 space-y-4 h-fit">
    <div>
      <h3 class="text-[15px] font-semibold text-ink">Request Payout</h3>
      <p class="text-[12.5px] text-zinc-500 mt-0.5">Withdraw once your matured Net-<?php echo $netDays; ?> balance reaches $<?php echo number_format($minPayout, 2); ?>.</p>
    </div>
    <div>
      <label class="sg-label" for="jpo-amt">Amount (USD)</label>
      <input id="jpo-amt" type="number" step="0.01" min="<?php echo $minPayout; ?>" value="<?php echo $minPayout; ?>" required class="sg-input">
    </div>
    <div>
      <label class="sg-label" for="jpo-method">Payout Method</label>
      <select id="jpo-method" class="sg-select">
        <option value="bank_transfer">Bank Transfer</option>
        <option value="payoneer">Payoneer</option>
        <option value="wise">Wise</option>
        <option value="paypal">PayPal</option>
      </select>
    </div>
    <div>
      <label class="sg-label" for="jpo-dest">Account Email / Bank Details</label>
      <input id="jpo-dest" type="text" required placeholder="you@email.com or bank details" class="sg-input">
    </div>
    <button type="submit" class="sg-btn sg-btn-primary w-full">Request Payout</button>
  </form>

  <div class="lg:col-span-7 sg-card overflow-hidden">
    <div class="px-5 py-4 border-b border-ink/[0.08] flex items-center justify-between">
      <h3 class="text-[14px] font-semibold text-ink">Payout History</h3>
      <span class="text-[12px] text-zinc-400">Net-<?php echo $netDays; ?></span>
    </div>
    <div class="overflow-x-auto">
      <table class="sg-table">
        <thead>
          <tr><th>Date</th><th>Reference</th><th>Method</th><th class="text-right">Amount</th><th>Status</th></tr>
        </thead>
        <tbody id="jn-payouts">
          <tr><td colspan="5" class="text-center py-8 text-[12.5px] text-zinc-400">No payout requests yet.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
const CATEGORIES = ['General','Technology','Finance','Business','Health','Education','Travel','Lifestyle','Culture','Entertainment'];

async function loadJournals() {
  const res = await SGAds.api('api/publisher.php?action=overview');
  if (!res.ok) return;

  const b = res.data.balances || {};
  const journals = res.data.open_journals || [];
  const payouts = res.data.payouts || [];

  document.getElementById('jn-avail').innerText = SGAds.fmtMoney(b.available_usd || 0);
  document.getElementById('jn-pend').innerText = SGAds.fmtMoney(b.pending_net30_usd || 0);

  let totalJournalEarned = 0;
  let totalPaidReads = 0;
  journals.forEach(j => {
    totalJournalEarned += Number(j.total_earnings_usd || 0);
    totalPaidReads += Number(j.total_paid_reads || 0);
  });
  document.getElementById('jn-earned').innerText = SGAds.fmtMoney(totalJournalEarned);
  document.getElementById('jn-reads').innerText = totalPaidReads.toLocaleString();
  document.getElementById('jn-count').innerText = journals.length + (journals.length === 1 ? ' journal' : ' journals');

  const grid = document.getElementById('journals-grid');
  if (!journals.length) {
    grid.innerHTML = `
      <div class="col-span-full sg-card p-10 sm:p-12 text-center">
        <h4 class="text-[15px] font-semibold text-ink">No Open Journals found</h4>
        <p class="text-[13px] text-zinc-500 mt-1.5 max-w-md mx-auto leading-relaxed">
          Switch any journal folder to <strong>Open</strong> inside the SocialGem app to start building followers and earning per completed story read.
        </p>
      </div>`;
  } else {
    grid.innerHTML = journals.map(j => {
      const minF = Number(j.min_followers || 50);
      const followers = Number(j.follower_count || 0);
      const pct = Math.min(100, Math.round((followers / minF) * 100));
      const enrolled = Boolean(j.monetization_id);
      const active = enrolled && Number(j.monetization_enabled) === 1;
      const bg = j.color || '#111111';
      const coverStyle = j.cover_image
        ? `background-image: linear-gradient(180deg, rgba(17,17,17,0.18), rgba(17,17,17,0.72)), url('${SGAds.escapeHtml(j.cover_image)}'); background-size: cover; background-position: center;`
        : `background: ${SGAds.escapeHtml(bg)};`;

      const catOpts = CATEGORIES.map(c => `<option value="${c}"${j.monetization_category === c ? ' selected' : ''}>${c}</option>`).join('');

      let statusBadge = '<span class="sg-badge sg-badge-paused">Locked</span>';
      if (active) statusBadge = '<span class="sg-badge sg-badge-active">Monetized</span>';
      else if (enrolled) statusBadge = '<span class="sg-badge sg-badge-paused">Paused</span>';
      else if (j.is_eligible) statusBadge = '<span class="sg-badge sg-badge-blue">Eligible</span>';

      let controlsHtml = '';
      if (!j.is_eligible && !enrolled) {
        controlsHtml = `<div class="text-[12px] text-zinc-500">Need <strong class="text-ink">${minF - followers}</strong> more active follower${(minF - followers) === 1 ? '' : 's'} to unlock.</div>`;
      } else if (enrolled) {
        controlsHtml = `
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-[12px] text-zinc-500">Category: <strong class="text-ink">${SGAds.escapeHtml(j.monetization_category || 'General')}</strong></span>
            <button type="button" onclick="toggleJournal(${j.id}, ${active ? 'false' : 'true'})" class="sg-btn ${active ? 'sg-btn-outline' : 'sg-btn-primary'} sg-btn-sm">
              ${active ? 'Pause' : 'Resume'}
            </button>
          </div>`;
      } else {
        controlsHtml = `
          <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
            <select id="jcat-${j.id}" class="sg-select py-1.5 text-[12.5px] flex-1">${catOpts}</select>
            <button type="button" onclick="enrollJournal(${j.id})" class="sg-btn sg-btn-primary sg-btn-sm flex-shrink-0">Enable Monetization</button>
          </div>`;
      }

      return `
        <div class="sg-card p-5 flex gap-4 sm:gap-5 items-start">
          <!-- Tactile 3D Hardcover Book -->
          <div class="w-[74px] sm:w-[86px] flex-shrink-0">
            <div class="sg-book-3d">
              <div class="sg-pages-right"></div>
              <div class="sg-pages-bottom"></div>
              <div class="sg-book-cover" style="${coverStyle}">
                <div class="sg-spine"></div>
                <div class="relative z-10 text-[9px] uppercase tracking-wider opacity-75">Open</div>
                <div class="relative z-10 font-serif text-[12px] font-semibold leading-tight line-clamp-3">${SGAds.escapeHtml(j.name)}</div>
              </div>
            </div>
          </div>

          <!-- Details & Monetization Controls -->
          <div class="flex-1 min-w-0 flex flex-col justify-between gap-3.5">
            <div>
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <div class="font-semibold text-[15px] text-ink truncate">${SGAds.escapeHtml(j.name)}</div>
                  <div class="text-[12px] text-zinc-500 mt-0.5">${j.story_count} published stor${j.story_count === 1 ? 'y' : 'ies'}</div>
                </div>
                ${statusBadge}
              </div>

              <!-- Follower Threshold Bar -->
              <div class="mt-3.5">
                <div class="flex items-center justify-between text-[11.5px] mb-1.5">
                  <span class="text-zinc-500">Active followers</span>
                  <span class="font-medium text-ink tnum">${followers} / ${minF}</span>
                </div>
                <div class="h-1.5 rounded-full bg-zinc-100 overflow-hidden">
                  <div class="h-full rounded-full transition-all" style="width:${pct}%;background:${j.is_eligible ? '#16A34A' : '#007AFF'};"></div>
                </div>
              </div>

              ${enrolled ? `
                <div class="grid grid-cols-2 gap-3 mt-3.5 pt-3 border-t border-ink/[0.07] text-[12px] tnum">
                  <div><span class="text-zinc-400 block text-[11px]">Paid Reads</span><span class="font-semibold text-ink">${Number(j.total_paid_reads || 0).toLocaleString()}</span></div>
                  <div><span class="text-zinc-400 block text-[11px]">Earned</span><span class="font-semibold text-emerald-700">${SGAds.fmtMoney(j.total_earnings_usd || 0)}</span></div>
                </div>` : ''}
            </div>

            <div class="pt-1">${controlsHtml}</div>
          </div>
        </div>`;
    }).join('');
  }

  document.getElementById('jn-payouts').innerHTML = payouts.length
    ? payouts.map(p => `
        <tr>
          <td class="text-[12px] text-zinc-500 tnum">${SGAds.escapeHtml(p.requested_at)}</td>
          <td class="font-mono text-[12px]">${SGAds.escapeHtml(p.reference_code)}</td>
          <td class="text-[12px] uppercase text-zinc-600">${SGAds.escapeHtml(p.payout_method)}</td>
          <td class="text-right tnum font-medium">${SGAds.fmtMoney(p.amount_usd)}</td>
          <td><span class="sg-badge sg-badge-${SGAds.escapeHtml(p.status)}">${SGAds.escapeHtml(p.status)}</span></td>
        </tr>`).join('')
    : '<tr><td colspan="5" class="text-center py-8 text-[12.5px] text-zinc-400">No payout requests yet.</td></tr>';
}

async function enrollJournal(folderId) {
  const category = document.getElementById('jcat-' + folderId)?.value || 'General';
  const res = await SGAds.api('api/publisher.php?action=enroll_journal', { method: 'POST', body: { folder_id: folderId, category } });
  if (res.ok) { SGAds.toast(res.data.message || 'Journal monetization enabled', 'success'); loadJournals(); }
  else SGAds.toast(res.data.error || 'Could not enable monetization', 'error');
}

async function toggleJournal(folderId, enabled) {
  const res = await SGAds.api('api/publisher.php?action=toggle_journal', { method: 'POST', body: { folder_id: folderId, enabled } });
  if (res.ok) { SGAds.toast(enabled ? 'Monetization resumed' : 'Monetization paused', 'success'); loadJournals(); }
  else SGAds.toast(res.data.error || 'Update failed', 'error');
}

document.getElementById('jn-payout-form').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/publisher.php?action=request_payout', {
    method: 'POST',
    body: {
      amount_usd: Number(document.getElementById('jpo-amt').value),
      payout_method: document.getElementById('jpo-method').value,
      payout_destination: document.getElementById('jpo-dest').value.trim(),
    }
  });
  if (res.ok) { SGAds.toast(res.data.message || 'Payout requested', 'success'); loadJournals(); }
  else SGAds.toast(res.data.error || 'Cannot request payout', 'error');
});

document.addEventListener('DOMContentLoaded', loadJournals);
</script>
HTML;
sg_render_app_end('', $extraScripts);
