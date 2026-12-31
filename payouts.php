<?php
/**
 * SocialGem Ads — Creator & Publisher Payouts (Dedicated Payments Section)
 * Unified Net-30 balance from Open Journals + Websites, payout requests, history, and KYC/Tax profile.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$tab = strtolower(trim((string)($_GET['tab'] ?? 'payouts')));
if (!in_array($tab, ['payouts', 'kyc'], true)) $tab = 'payouts';

$minPayout = (float)SGDB::setting('publisher_min_payout_usd', 50.0);
$netDays = (int)SGDB::setting('publisher_net_days', 30);

sg_render_app_start([
    'title'    => 'Creator Payouts',
    'active'   => 'payouts',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
  <div>
    <h2 class="text-2xl sm:text-[26px] font-medium tracking-tight text-ink">Creator &amp; Publisher Payouts</h2>
    <p class="text-[13px] text-zinc-500 mt-0.5">
      Unified Net-<?php echo $netDays; ?> earnings from your Open Journals and Websites &middot; $<?php echo number_format($minPayout, 0); ?> minimum withdrawal.
    </p>
  </div>
  <div class="flex items-center gap-1.5 bg-white p-1 rounded-full shadow-[0_1px_2px_rgba(0,0,0,0.05)] w-fit">
    <a href="?tab=payouts" class="px-4 py-1.5 rounded-full text-[12.5px] font-medium transition-colors <?php echo $tab === 'payouts' ? 'bg-ink text-white' : 'text-zinc-600 hover:text-ink'; ?>">Withdrawals</a>
    <a href="?tab=kyc" class="px-4 py-1.5 rounded-full text-[12.5px] font-medium transition-colors <?php echo $tab === 'kyc' ? 'bg-ink text-white' : 'text-zinc-600 hover:text-ink'; ?>">Identity &amp; Tax</a>
  </div>
</div>

<!-- Floating Metric Strip -->
<div class="sg-metric-strip mb-6">
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Available (Matured)</div>
    <div id="po-avail" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-emerald-700 mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-400 mt-1.5">Min payout $<?php echo number_format($minPayout, 0); ?></div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Pending (Net-<?php echo $netDays; ?>)</div>
    <div id="po-pend" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-400 mt-1.5">Clears after <?php echo $netDays; ?> days</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Lifetime Earned</div>
    <div id="po-tot" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-400 mt-1.5">Journals + Websites</div>
  </div>
  <div class="sg-metric-cell">
    <div class="text-[12px] text-zinc-500 font-medium">Total Paid Out</div>
    <div id="po-paid" class="sg-kpi-val text-2xl sm:text-[28px] font-medium text-ink mt-1.5">$0.00</div>
    <div class="text-[12px] text-zinc-400 mt-1.5">Completed transfers</div>
  </div>
</div>

<?php if ($tab === 'payouts'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="payout-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
      <div>
        <h3 class="text-[15px] font-semibold text-ink">Request Withdrawal</h3>
        <p class="text-[12.5px] text-zinc-500 mt-0.5">Available balance must be at least <strong>$<?php echo number_format($minPayout, 2); ?></strong>.</p>
      </div>
      <div><label class="sg-label" for="po-amt">Amount (USD)</label><input id="po-amt" type="number" step="0.01" min="<?php echo $minPayout; ?>" value="<?php echo $minPayout; ?>" required class="sg-input"></div>
      <div>
        <label class="sg-label" for="po-method">Payout Method</label>
        <select id="po-method" class="sg-select">
          <option value="bank_transfer">Bank Transfer</option>
          <option value="payoneer">Payoneer</option>
          <option value="wise">Wise</option>
          <option value="paypal">PayPal</option>
        </select>
      </div>
      <div><label class="sg-label" for="po-dest">Account Email or Bank Details</label><input id="po-dest" type="text" required placeholder="you@email.com or bank details" class="sg-input"></div>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Request Payout</button>
    </form>

    <div class="lg:col-span-7 sg-card overflow-hidden">
      <div class="px-6 pt-5 pb-3 flex items-center justify-between">
        <h3 class="text-[15px] font-semibold text-ink">Payout History</h3>
        <a href="?tab=kyc" class="text-[12px] font-medium text-brand-blue hover:underline">Tax &amp; KYC profile &rarr;</a>
      </div>
      <div class="overflow-x-auto">
        <table class="sg-table">
          <thead><tr><th>Date</th><th>Reference</th><th>Method</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
          <tbody id="tb-payouts"><tr><td colspan="5" class="text-center py-8 text-[12.5px] text-zinc-400">Loading...</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

<?php else: ?>
  <div class="max-w-2xl sg-card p-6 sm:p-7 space-y-5">
    <div class="flex items-center justify-between gap-2">
      <div>
        <h3 class="text-[16px] font-semibold text-ink">Identity &amp; Tax Profile</h3>
        <p class="text-[12.5px] text-zinc-500 mt-0.5">Verify your legal details for smooth Net-<?php echo $netDays; ?> transfers.</p>
      </div>
      <span id="kyc-status-badge" class="sg-badge sg-badge-paused">Not Submitted</span>
    </div>
    <form id="kyc-form" class="space-y-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div><label class="sg-label">Account Type</label><select id="k-entity" class="sg-select"><option value="individual">Individual</option><option value="business">Business / Company</option></select></div>
        <div><label class="sg-label">Country</label><select id="k-country" class="sg-select"></select></div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div><label class="sg-label">Full Legal Name</label><input id="k-name" type="text" required placeholder="As shown on government ID" class="sg-input"></div>
        <div><label class="sg-label">Business Name (Optional)</label><input id="k-biz" type="text" placeholder="Company LLC" class="sg-input"></div>
      </div>
      <div><label class="sg-label">Residential or Business Address</label><input id="k-addr" type="text" required placeholder="Street, City, State, Postal Code" class="sg-input"></div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div><label class="sg-label">ID Type</label><select id="k-idtype" class="sg-select"><option value="national_id">National ID / NIN</option><option value="passport">Passport</option><option value="drivers_license">Driver&rsquo;s License</option><option value="business_reg">Business Reg</option></select></div>
        <div><label class="sg-label">Last 4&ndash;6 of ID</label><input id="k-id4" type="text" maxlength="6" placeholder="1234" class="sg-input font-mono"></div>
        <div><label class="sg-label">Tax ID / TIN (Optional)</label><input id="k-tax" type="text" placeholder="TIN / EIN / SSN" class="sg-input font-mono"></div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div><label class="sg-label">Default Payout Method</label><select id="k-pm" class="sg-select"><option value="bank_transfer">Bank Transfer</option><option value="payoneer">Payoneer</option><option value="wise">Wise</option><option value="paypal">PayPal</option></select></div>
        <div><label class="sg-label">Payout Account / Bank Details</label><input id="k-pd" type="text" required placeholder="Email or Bank Name + Account No." class="sg-input"></div>
      </div>
      <button type="submit" class="sg-btn sg-btn-primary">Save Verification</button>
    </form>
  </div>
<?php endif; ?>

<?php
$defaultCountry = SGDB::e($account['country'] ?: 'US');
$extraScripts = "<script>
const DEFAULT_COUNTRY = '{$defaultCountry}';

async function loadPayouts() {
  if (document.getElementById('k-country') && window.SGPickers) {
    SGPickers.populateCountrySelect('#k-country', DEFAULT_COUNTRY);
  }
  const res = await SGAds.api('api/publisher.php?action=overview');
  if (!res.ok) return;
  const b = res.data.balances || {};
  document.getElementById('po-avail').innerText = SGAds.fmtMoney(b.available_usd || 0);
  document.getElementById('po-pend').innerText = SGAds.fmtMoney(b.pending_net30_usd || 0);
  document.getElementById('po-tot').innerText = SGAds.fmtMoney(b.total_earned_usd || 0);
  document.getElementById('po-paid').innerText = SGAds.fmtMoney(b.paid_out_usd || 0);

  const tb = document.getElementById('tb-payouts');
  if (tb) {
    const list = res.data.payouts || [];
    tb.innerHTML = list.length
      ? list.map(p => '<tr><td class=\"text-[12px] text-zinc-500 tnum\">' + SGAds.escapeHtml(p.requested_at) + '</td><td class=\"font-mono text-[12px]\">' + SGAds.escapeHtml(p.reference_code) + '</td><td class=\"text-[12px] uppercase text-zinc-600\">' + SGAds.escapeHtml(p.payout_method) + '</td><td class=\"text-right tnum font-medium\">' + SGAds.fmtMoney(p.amount_usd) + '</td><td><span class=\"sg-badge sg-badge-' + SGAds.escapeHtml(p.status) + '\">' + SGAds.escapeHtml(p.status) + '</span></td></tr>').join('')
      : '<tr><td colspan=\"5\" class=\"text-center py-8 text-[12.5px] text-zinc-400\">No payout requests yet.</td></tr>';
  }

  if (res.data.kyc && document.getElementById('kyc-status-badge')) {
    const k = res.data.kyc;
    const badge = document.getElementById('kyc-status-badge');
    badge.className = 'sg-badge sg-badge-' + (k.status === 'verified' ? 'active' : (k.status === 'rejected' ? 'rejected' : 'pending'));
    badge.innerText = k.status;
    document.getElementById('k-entity').value = k.entity_type || 'individual';
    if (window.SGPickers) SGPickers.populateCountrySelect('#k-country', k.country || DEFAULT_COUNTRY);
    document.getElementById('k-name').value = k.legal_name || '';
    document.getElementById('k-biz').value = k.business_name || '';
    document.getElementById('k-addr').value = k.address || '';
    document.getElementById('k-idtype').value = k.id_type || 'national_id';
    document.getElementById('k-id4').value = k.id_number_last4 || '';
    document.getElementById('k-tax').value = k.tax_id || '';
    document.getElementById('k-pm').value = k.payout_method || 'bank_transfer';
    document.getElementById('k-pd').value = k.payout_details || '';
  }
}

const pForm = document.getElementById('payout-form');
if (pForm) pForm.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/publisher.php?action=request_payout', {
    method: 'POST',
    body: {
      amount_usd: Number(document.getElementById('po-amt').value),
      payout_method: document.getElementById('po-method').value,
      payout_destination: document.getElementById('po-dest').value.trim(),
    }
  });
  if (res.ok) { SGAds.toast(res.data.message || 'Payout requested', 'success'); loadPayouts(); }
  else SGAds.toast(res.data.error || 'Cannot request payout', 'error');
});

const kForm = document.getElementById('kyc-form');
if (kForm) kForm.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/publisher.php?action=save_kyc', {
    method: 'POST',
    body: {
      entity_type: document.getElementById('k-entity').value,
      country: document.getElementById('k-country').value,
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
  if (res.ok) { SGAds.toast(res.data.message || 'Verification saved', 'success'); loadPayouts(); }
  else SGAds.toast(res.data.error || 'Could not save verification', 'error');
});

document.addEventListener('DOMContentLoaded', loadPayouts);
</script>";
sg_render_app_end('', $extraScripts);
