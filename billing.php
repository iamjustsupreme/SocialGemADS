<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$curr = strtoupper((string)($account['billing_currency'] ?? 'USD'));
$country = strtoupper((string)($account['country'] ?? 'US'));
$isLocked = (int)($account['currency_locked'] ?? 0) === 1;
$fxRate = max(1.0, (float)SGDB::setting('usd_to_ngn_rate', 1600));
$minUsd = (float)SGDB::setting('min_deposit_usd', 10.0);
$stripeOn = SGDB::setting('stripe_enabled', '0') === '1';
$paystackOn = SGDB::setting('paystack_enabled', '0') === '1';

sg_render_app_start([
    'title'    => 'Billing & Wallet',
    'active'   => 'billing',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<?php if (($_GET['payment'] ?? '') === 'paystack_verify' && !empty($_GET['ref'])): ?>
  <div id="paystack-banner" class="sg-card p-4 mb-6 bg-blue-50 border-blue-200 text-sm text-blue-900">Verifying your Paystack payment...</div>
<?php elseif (($_GET['payment'] ?? '') === 'stripe_success'): ?>
  <div class="sg-card p-4 mb-6 bg-emerald-50 border-emerald-200 text-sm text-emerald-900">Payment received! Your wallet updates automatically as soon as Stripe confirms.</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-7">
  <!-- Wallet Card -->
  <div class="lg:col-span-4 bg-ink text-white rounded-[24px] p-7 relative overflow-hidden flex flex-col justify-between">
    <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.07]"></div>
    <div class="relative z-10">
      <div class="flex items-center justify-between">
        <span class="text-[10.5px] font-mono uppercase tracking-[0.22em] text-neutral-400">Available Balance</span>
        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-white/10 text-white border border-white/15">
          <?php echo SGDB::e($curr); ?><?php echo $isLocked ? ' · Locked' : ''; ?>
        </span>
      </div>
      <div id="w-balance" class="text-5xl font-light tracking-tight mt-2"><?php echo SGDB::fmtMoney($account['wallet_balance_usd'], 2, $curr); ?></div>
      <?php if ($curr === 'NGN'): ?>
        <div class="text-xs text-neutral-400 mt-1">≈ <?php echo SGDB::fmtMoney($account['wallet_balance_usd']); ?> USD (@ ₦<?php echo number_format($fxRate); ?>/$)</div>
      <?php endif; ?>
    </div>
    <div class="relative z-10 grid grid-cols-2 gap-4 pt-6 mt-6 border-t border-white/10 text-xs">
      <div><div class="text-neutral-400 uppercase font-mono text-[10px]">Deposited</div><div id="w-deposited" class="text-base font-semibold mt-0.5"><?php echo SGDB::fmtMoney($account['lifetime_deposited_usd'], 2, $curr); ?></div></div>
      <div><div class="text-neutral-400 uppercase font-mono text-[10px]">Spent</div><div id="w-spent" class="text-base font-semibold mt-0.5 text-blue-400"><?php echo SGDB::fmtMoney($account['lifetime_spent_usd'], 2, $curr); ?></div></div>
    </div>
  </div>

  <!-- Add Funds (Stripe & Paystack) -->
  <div class="lg:col-span-5 sg-card p-6 space-y-4">
    <div>
      <h3 class="text-base font-semibold text-ink">Add Funds to Wallet</h3>
      <p class="text-xs text-stone-500 mt-0.5">Instant top-up with card or bank transfer.</p>
    </div>

    <!-- Quick Preset Amounts -->
    <div class="flex flex-wrap gap-2">
      <?php
      $presets = $curr === 'NGN' ? [15000, 30000, 75000, 150000] : [25, 50, 100, 250];
      foreach ($presets as $p):
        $lbl = $curr === 'NGN' ? '₦' . number_format($p) : '$' . number_format($p);
      ?>
        <button type="button" onclick="document.getElementById('topup-amt').value=<?php echo $p; ?>" class="px-3 py-1.5 rounded-full text-xs font-semibold tnum bg-paper border border-ink/15 hover:border-ink transition-colors cursor-pointer"><?php echo $lbl; ?></button>
      <?php endforeach; ?>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <div>
        <label class="sg-label" for="topup-amt">Amount (<?php echo SGDB::e($curr); ?>)</label>
        <input id="topup-amt" type="number" step="1" value="<?php echo $curr === 'NGN' ? round($minUsd * $fxRate * 2, -2) : 50; ?>" class="sg-input">
      </div>
      <div>
        <label class="sg-label" for="topup-email">Receipt Email</label>
        <input id="topup-email" type="email" value="<?php echo SGDB::e($account['contact_email'] ?: ''); ?>" placeholder="you@email.com" class="sg-input">
      </div>
    </div>

    <div class="flex flex-col gap-2.5">
      <?php if ($country === 'NG' || $curr === 'NGN'): ?>
        <button type="button" onclick="payWithPaystack()" <?php echo $paystackOn ? '' : 'disabled'; ?> class="sg-btn sg-btn-blue w-full">
          <ion-icon name="card-outline" class="text-[17px]"></ion-icon>
          <span><?php echo $paystackOn ? 'Pay with Paystack (NG)' : 'Paystack (Admin Setup Pending)'; ?></span>
        </button>
      <?php endif; ?>

      <button type="button" onclick="payWithStripe()" <?php echo $stripeOn ? '' : 'disabled'; ?> class="sg-btn sg-btn-primary w-full">
        <ion-icon name="card-outline" class="text-[17px]"></ion-icon>
        <span><?php echo $stripeOn ? 'Pay with Stripe (Card / USD)' : 'Stripe (Admin Setup Pending)'; ?></span>
      </button>

      <details class="pt-1">
        <summary class="text-xs font-semibold text-stone-500 hover:text-ink cursor-pointer">Or submit a manual bank transfer reference</summary>
        <form id="manual-dep-form" class="mt-3 space-y-2.5">
          <input id="dep-ref" type="text" placeholder="Transfer reference / receipt ID" class="sg-input">
          <button type="submit" class="sg-btn sg-btn-outline sg-btn-sm w-full">Submit Manual Deposit</button>
        </form>
      </details>
    </div>
  </div>

  <!-- Promo Code -->
  <div class="lg:col-span-3 sg-card p-6 space-y-4 flex flex-col justify-between">
    <div>
      <h3 class="text-base font-semibold text-ink">Promo Code</h3>
      <p class="text-xs text-stone-500 mt-1">New advertisers can redeem <span class="font-mono font-bold text-ink">WELCOME25</span> for starter credit.</p>
    </div>
    <form id="promo-form" class="space-y-3">
      <input id="promo-code" type="text" placeholder="WELCOME25" required class="sg-input uppercase font-mono">
      <button type="submit" class="sg-btn sg-btn-primary w-full">Apply Credit</button>
    </form>
  </div>
</div>

<!-- Ledger -->
<div class="sg-card overflow-hidden">
  <div class="px-6 pt-5 pb-2 flex items-center justify-between">
    <h3 class="text-[15px] font-semibold text-ink">Transaction Ledger</h3>
    <a href="payouts" class="text-[12px] font-medium text-brand-blue hover:underline">Creator Payouts &rarr;</a>
  </div>
  <div class="overflow-x-auto">
    <table class="sg-table">
      <thead><tr><th>Date</th><th>Type</th><th>Description</th><th>Reference</th><th>Status</th><th class="text-right">Amount (USD)</th><th class="text-right">Balance</th></tr></thead>
      <tbody id="tx-tbody"><tr><td colspan="7" class="text-center py-8 text-stone-400 text-sm">Loading ledger...</td></tr></tbody>
    </table>
  </div>
</div>

<?php
$extraScripts = "<script>
const CURR = '{$curr}';
const FX = {$fxRate};

async function payWithStripe() {
  let amt = Number(document.getElementById('topup-amt').value || 0);
  const amountUsd = CURR === 'NGN' ? Number((amt / FX).toFixed(2)) : amt;
  const res = await SGAds.api('api/payments.php?action=stripe_checkout', { method: 'POST', body: { amount_usd: amountUsd } });
  if (res.ok && res.data.checkout_url) location.href = res.data.checkout_url;
  else SGAds.toast(res.data.error || 'Could not start Stripe checkout', 'error');
}

async function payWithPaystack() {
  const res = await SGAds.api('api/payments.php?action=paystack_init', {
    method: 'POST',
    body: {
      amount: Number(document.getElementById('topup-amt').value || 0),
      email: document.getElementById('topup-email').value.trim()
    }
  });
  if (res.ok && res.data.checkout_url) location.href = res.data.checkout_url;
  else SGAds.toast(res.data.error || 'Could not start Paystack', 'error');
}

async function loadWallet() {
  const res = await SGAds.api('api/wallet.php?action=summary');
  if (!res.ok) return;
  const rows = res.data.transactions || [];
  const tbody = document.getElementById('tx-tbody');
  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan=\"7\" class=\"text-center py-10 text-stone-500 text-sm\">No transactions yet.</td></tr>';
    return;
  }
  tbody.innerHTML = rows.map(tx => {
    const amt = Number(tx.amount_usd);
    return '<tr>' +
      '<td class=\"font-mono text-xs text-stone-500 whitespace-nowrap\">' + SGAds.escapeHtml(tx.created_at) + '</td>' +
      '<td class=\"uppercase font-mono text-[11px] text-stone-600\">' + SGAds.escapeHtml(tx.tx_type.replace('_',' ')) + '</td>' +
      '<td class=\"text-xs text-ink\">' + SGAds.escapeHtml(tx.description) + '</td>' +
      '<td class=\"font-mono text-xs text-stone-500\">' + SGAds.escapeHtml(tx.reference_code || '—') + '</td>' +
      '<td><span class=\"sg-badge sg-badge-' + SGAds.escapeHtml(tx.status) + '\">' + SGAds.escapeHtml(tx.status) + '</span></td>' +
      '<td class=\"text-right font-mono text-xs font-semibold ' + (amt >= 0 ? 'text-emerald-700' : 'text-ink') + '\">' + (amt >= 0 ? '+' : '') + SGAds.fmtMoney(amt, 4) + '</td>' +
      '<td class=\"text-right font-mono text-xs text-stone-600\">' + SGAds.fmtMoney(tx.balance_after_usd) + ' <a href=\"invoice?tx=' + tx.id + '\" class=\"ml-2 text-brand-blue underline\">PDF</a></td>' +
    '</tr>';
  }).join('');
}

document.getElementById('manual-dep-form').addEventListener('submit', async e => {
  e.preventDefault();
  let amt = Number(document.getElementById('topup-amt').value || 0);
  const amountUsd = CURR === 'NGN' ? Number((amt / FX).toFixed(2)) : amt;
  const res = await SGAds.api('api/wallet.php?action=request_deposit', {
    method: 'POST',
    body: { amount_usd: amountUsd, payment_method: 'bank_transfer', reference_code: document.getElementById('dep-ref').value.trim() }
  });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); loadWallet(); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
});

document.getElementById('promo-form').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/wallet.php?action=redeem_promo', { method: 'POST', body: { code: document.getElementById('promo-code').value.trim() } });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 600); }
  else SGAds.toast(res.data.error || 'Invalid code', 'error');
});

// Auto-verify Paystack redirect callback
const pParams = new URLSearchParams(location.search);
if (pParams.get('payment') === 'paystack_verify' && pParams.get('ref')) {
  SGAds.api('api/payments.php?action=paystack_verify&ref=' + encodeURIComponent(pParams.get('ref'))).then(r => {
    const b = document.getElementById('paystack-banner');
    if (r.ok && b) { b.className = 'sg-card p-4 mb-6 bg-emerald-50 text-sm text-emerald-900'; b.innerText = 'Payment verified and wallet credited!'; setTimeout(() => location.href = 'billing', 1000); }
    else if (b) { b.className = 'sg-card p-4 mb-6 bg-red-50 border-red-200 text-sm text-red-900'; b.innerText = r.data.error || 'Verification failed.'; }
  });
}

document.addEventListener('DOMContentLoaded', loadWallet);
</script>";
sg_render_app_end('', $extraScripts);
