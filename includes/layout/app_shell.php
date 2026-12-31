<?php
/**
 * SocialGem Ads — Seamless Blended App Shell (v4)
 * Sidebar blends seamlessly into header & canvas (#F5F5F4) with zero harsh divider lines.
 * Cleanly separated sections: Advertise, Monetize, Payments, Workspace.
 */

function sg_render_app_start(array $opts): void
{
    $title     = $opts['title'] ?? 'Overview';
    $activeNav = $opts['active'] ?? 'dashboard';
    $account   = $opts['account'] ?? [];
    $isAdmin   = !empty($opts['is_admin']);
    $base      = $opts['base'] ?? '';
    $extraHead = $opts['head'] ?? '';
    $csrf      = SGAuth::csrfToken();

    $walletCurr = strtoupper((string)($account['billing_currency'] ?? 'USD'));
    $walletBal  = (float)($account['wallet_balance_usd'] ?? 0);
    $needsCurrencyLock = empty($account['currency_locked']) && empty($isAdmin) && empty($opts['skip_currency_modal']);
    $displayName = $account['display_name'] ?: ($account['username'] ?: 'Advertiser');
    $handle = $account['username'] ? '@' . ltrim($account['username'], '@') : ('ID ' . ($account['user_socialgem_id'] ?? ''));
    $avatar = $account['avatar_url'] ?: 'https://socialgem.org/logo.jpg';

    $pendingReviews = 0;
    $conn = SGDB::tryConn();
    if ($conn && $isAdmin && SGDB::tableExists('ad_creatives')) {
        $pr = @$conn->query("SELECT COUNT(*) AS cnt FROM ad_creatives WHERE review_status = 'pending'");
        if ($pr) $pendingReviews = (int)($pr->fetch_assoc()['cnt'] ?? 0);
    }

    $advNav = [
        ['id' => 'dashboard', 'label' => 'Overview',        'href' => $base . 'dashboard',   'icon' => 'home-outline'],
        ['id' => 'campaigns', 'label' => 'Campaigns',       'href' => $base . 'campaigns',   'icon' => 'megaphone-outline'],
        ['id' => 'create',    'label' => 'New Campaign',    'href' => $base . 'create-ad',   'icon' => 'add-circle-outline'],
        ['id' => 'analytics', 'label' => 'Analytics',       'href' => $base . 'analytics',   'icon' => 'bar-chart-outline'],
        ['id' => 'power',     'label' => 'Automation',      'href' => $base . 'power-tools', 'icon' => 'flash-outline'],
    ];

    $earnNav = [
        ['id' => 'journals',   'label' => 'Open Journals',  'href' => $base . 'journals',    'icon' => 'book-outline'],
        ['id' => 'publishers', 'label' => 'Websites',       'href' => $base . 'publishers',  'icon' => 'globe-outline'],
    ];

    $payNav = [
        ['id' => 'billing',   'label' => 'Billing & Wallet','href' => $base . 'billing',     'icon' => 'card-outline'],
        ['id' => 'payouts',   'label' => 'Creator Payouts', 'href' => $base . 'payouts',     'icon' => 'wallet-outline'],
    ];

    $accNav = [
        ['id' => 'team',    'label' => 'Team & Pixels',     'href' => $base . 'team',        'icon' => 'people-outline'],
        ['id' => 'support', 'label' => 'Support',           'href' => $base . 'support',     'icon' => 'chatbubble-ellipses-outline'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="sg-csrf" content="<?php echo SGDB::e($csrf); ?>">
  <title><?php echo SGDB::e($title); ?> &mdash; SocialGem Ads</title>
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Pacifico&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,400&display=swap" rel="stylesheet">
  <script type="module" src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.esm.js"></script>
  <script nomodule src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.js"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['Inter', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
            serif: ['"Playfair Display"', 'Georgia', 'serif'],
            cursive: ['Pacifico', 'cursive'],
          },
          colors: {
            canvas: '#F5F5F4',
            paper: '#FAF9F6',
            ink: '#111111',
            brand: { blue: '#007AFF', dark: '#111111', muted: '#71717A' }
          }
        }
      }
    }
  </script>
  <link rel="stylesheet" href="<?php echo $base; ?>assets/css/app.css?v=4">
  <script src="<?php echo $base; ?>assets/js/sg-pickers.js?v=4"></script>
  <?php echo $extraHead; ?>
</head>
<body class="bg-canvas text-ink min-h-screen">

  <!-- Mobile Drawer Backdrop -->
  <div id="sg-sidebar-backdrop" onclick="SGAds.toggleSidebar()" class="fixed inset-0 bg-black/30 backdrop-blur-xs z-40 hidden lg:hidden"></div>

  <!-- Seamless Left Sidebar (blends directly into canvas & header, zero border lines) -->
  <aside id="sg-sidebar" class="fixed top-0 left-0 bottom-0 w-[244px] bg-canvas z-50 flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200">
    <div class="overflow-y-auto no-scrollbar flex-1">
      <!-- Clean Logo: [SocialGem Logo] Ads -->
      <div class="h-[64px] px-6 flex items-center justify-between">
        <a href="<?php echo $base; ?>dashboard" class="flex items-center gap-2.5">
          <img src="https://socialgem.org/logo.jpg" alt="SocialGem" class="w-7 h-7 rounded-full object-cover ring-1 ring-black/10">
          <span class="text-[16px] font-semibold tracking-tight text-ink">Ads</span>
        </a>
        <button type="button" onclick="SGAds.toggleSidebar()" class="lg:hidden w-8 h-8 rounded-full flex items-center justify-center text-zinc-500 hover:text-ink">
          <ion-icon name="close" class="text-[20px]"></ion-icon>
        </button>
      </div>

      <nav class="px-3.5 py-2 space-y-5">
        <?php
        $renderGroup = function (string $label, array $items) use ($activeNav) {
            echo '<div>';
            echo '<div class="px-3 pb-1.5 text-[11px] font-medium text-zinc-400">' . SGDB::e($label) . '</div>';
            echo '<div class="space-y-0.5">';
            foreach ($items as $item) {
                $on = ($activeNav === $item['id']);
                $cls = $on
                    ? 'bg-white text-ink font-medium shadow-[0_1px_3px_rgba(0,0,0,0.06)]'
                    : 'text-zinc-600 hover:bg-black/[0.04] hover:text-ink font-normal';
                $iconCls = $on ? 'text-ink' : 'text-zinc-400';
                echo '<a href="' . $item['href'] . '" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-[13.5px] transition-all ' . $cls . '">';
                echo '<ion-icon name="' . $item['icon'] . '" class="text-[17px] ' . $iconCls . '"></ion-icon>';
                echo '<span>' . SGDB::e($item['label']) . '</span>';
                echo '</a>';
            }
            echo '</div></div>';
        };

        $renderGroup('Advertise', $advNav);
        $renderGroup('Monetize', $earnNav);
        $renderGroup('Payments', $payNav);
        ?>

        <div>
          <div class="px-3 pb-1.5 text-[11px] font-medium text-zinc-400">Workspace</div>
          <div class="space-y-0.5">
            <?php foreach ($accNav as $item):
              $on = ($activeNav === $item['id']);
            ?>
              <a href="<?php echo $item['href']; ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-[13.5px] transition-all <?php echo $on ? 'bg-white text-ink font-medium shadow-[0_1px_3px_rgba(0,0,0,0.06)]' : 'text-zinc-600 hover:bg-black/[0.04] hover:text-ink font-normal'; ?>">
                <ion-icon name="<?php echo $item['icon']; ?>" class="text-[17px] <?php echo $on ? 'text-ink' : 'text-zinc-400'; ?>"></ion-icon>
                <span><?php echo SGDB::e($item['label']); ?></span>
              </a>
            <?php endforeach; ?>

            <?php if ($isAdmin): ?>
              <a href="<?php echo $base; ?>admin" class="flex items-center justify-between px-3 py-2 rounded-xl text-[13.5px] transition-all <?php echo $activeNav === 'admin' ? 'bg-brand-blue text-white font-medium shadow-xs' : 'text-brand-blue hover:bg-blue-500/10 font-medium'; ?>">
                <span class="flex items-center gap-2.5">
                  <ion-icon name="shield-checkmark-outline" class="text-[17px]"></ion-icon>
                  <span>Network Admin</span>
                </span>
                <?php if ($pendingReviews > 0): ?>
                  <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold <?php echo $activeNav === 'admin' ? 'bg-white text-brand-blue' : 'bg-blue-100 text-brand-blue'; ?>"><?php echo $pendingReviews; ?></span>
                <?php endif; ?>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </nav>
    </div>

    <!-- Soft Floating Profile Footer -->
    <div class="p-3.5 space-y-2.5">
      <a href="<?php echo $base; ?>billing" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-white shadow-[0_1px_2px_rgba(0,0,0,0.04)] hover:shadow-[0_2px_6px_rgba(0,0,0,0.07)] transition-shadow">
        <span class="text-[11.5px] text-zinc-500">Ad Wallet</span>
        <span class="text-[13.5px] font-semibold tnum text-ink"><?php echo SGDB::fmtMoney($walletBal, 2, $walletCurr); ?></span>
      </a>
      <div class="flex items-center justify-between gap-2 px-1.5 py-1">
        <div class="flex items-center gap-2.5 min-w-0">
          <img src="<?php echo SGDB::e($avatar); ?>" alt="" class="w-8 h-8 rounded-full object-cover ring-1 ring-black/10 flex-shrink-0">
          <div class="min-w-0">
            <div class="text-[12.5px] font-medium text-ink truncate"><?php echo SGDB::e($displayName); ?></div>
            <div class="text-[11px] text-zinc-400 truncate"><?php echo SGDB::e($handle); ?></div>
          </div>
        </div>
        <a href="<?php echo $base; ?>logout" title="Sign Out" class="w-8 h-8 rounded-lg hover:bg-black/5 flex items-center justify-center text-zinc-400 hover:text-red-600 transition-colors flex-shrink-0">
          <ion-icon name="log-out-outline" class="text-[17px]"></ion-icon>
        </a>
      </div>
    </div>
  </aside>

  <!-- Main Content Area (blended topbar, zero lines) -->
  <div class="lg:pl-[244px] min-h-screen flex flex-col w-full max-w-full">
    <header class="sticky top-0 z-30 h-[64px] bg-canvas/85 backdrop-blur-md px-4 sm:px-8 flex items-center justify-between gap-3">
      <div class="flex items-center gap-3 min-w-0">
        <button type="button" onclick="SGAds.toggleSidebar()" aria-label="Menu" class="lg:hidden w-9 h-9 rounded-xl bg-white shadow-[0_1px_2px_rgba(0,0,0,0.06)] flex items-center justify-center text-ink flex-shrink-0">
          <ion-icon name="menu-outline" class="text-[20px]"></ion-icon>
        </button>
        <a href="<?php echo $base; ?>dashboard" class="lg:hidden flex items-center gap-2 flex-shrink-0">
          <img src="https://socialgem.org/logo.jpg" alt="" class="w-6 h-6 rounded-full ring-1 ring-black/10">
          <span class="text-[15px] font-semibold text-ink">Ads</span>
        </a>
        <h1 class="hidden lg:block text-[17px] font-semibold tracking-tight text-ink truncate"><?php echo SGDB::e($title); ?></h1>
      </div>

      <div class="flex items-center gap-2.5 flex-shrink-0">
        <a href="<?php echo $base; ?>billing" class="lg:hidden px-3 py-1.5 rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,0.05)] text-xs font-semibold tnum text-ink">
          <?php echo SGDB::fmtMoney($walletBal, 2, $walletCurr); ?>
        </a>
        <a href="<?php echo $base; ?>create-ad" class="sg-btn sg-btn-primary sg-btn-sm">
          <ion-icon name="add" class="text-[15px]"></ion-icon>
          <span>New Campaign</span>
        </a>
      </div>
    </header>

    <main class="flex-1 w-full max-w-[1180px] mx-auto px-4 sm:px-8 pb-10 pt-2 min-w-0">
    <?php
}

function sg_render_app_end(string $base = '', string $extraScripts = ''): void
{
    ?>
    </main>

    <footer class="mt-auto px-4 sm:px-8 py-6 flex flex-wrap items-center justify-between gap-3 text-[12px] text-zinc-400">
      <span>&copy; <?php echo date('Y'); ?> SocialGem Ads</span>
      <div class="flex flex-wrap items-center gap-4">
        <a href="<?php echo $base; ?>help" class="hover:text-ink">Help</a>
        <a href="<?php echo $base; ?>developers" class="hover:text-ink">API</a>
        <a href="<?php echo $base; ?>status" class="hover:text-ink">Status</a>
        <a href="<?php echo $base; ?>policies" class="hover:text-ink">Policies</a>
        <a href="<?php echo $base; ?>terms" class="hover:text-ink">Terms</a>
      </div>
    </footer>
  </div>

  <?php if (!empty($needsCurrencyLock)): ?>
  <!-- One-Time Country & Currency Lock Modal -->
  <div id="currency-lock-modal" class="fixed inset-0 z-[9990] bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 sm:p-7 shadow-2xl">
      <div class="text-xs font-medium text-brand-blue mb-1">Account Setup</div>
      <h2 class="text-xl font-semibold text-ink">Select your billing region</h2>
      <p class="text-xs text-zinc-500 mt-1.5 leading-relaxed">Choose your country and billing currency. Once confirmed, your currency is permanently locked.</p>
      <div class="mt-5 space-y-4">
        <div>
          <label class="sg-label">Country</label>
          <select id="onb-country" onchange="toggleNgCurrency()" class="sg-select"></select>
        </div>
        <div id="ng-currency-wrap" class="hidden p-4 rounded-xl bg-blue-50/70 space-y-2.5">
          <div class="text-xs font-semibold text-ink">Choose your Nigeria billing currency</div>
          <p class="text-[11px] text-zinc-600">Select Naira (NGN) via Paystack or USD via Stripe/Paystack. This cannot be changed later.</p>
          <div class="grid grid-cols-2 gap-2.5">
            <label class="cursor-pointer"><input type="radio" name="onb_curr" value="NGN" checked class="peer sr-only"><div class="p-3 rounded-xl bg-white ring-1 ring-black/10 peer-checked:bg-ink peer-checked:text-white text-center text-xs font-semibold">NGN (&#8358; Naira)</div></label>
            <label class="cursor-pointer"><input type="radio" name="onb_curr" value="USD" class="peer sr-only"><div class="p-3 rounded-xl bg-white ring-1 ring-black/10 peer-checked:bg-ink peer-checked:text-white text-center text-xs font-semibold">USD ($ Dollar)</div></label>
          </div>
        </div>
        <button type="button" onclick="confirmRegionLock()" class="sg-btn sg-btn-primary w-full">Confirm &amp; Lock Currency</button>
      </div>
    </div>
  </div>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      if (window.SGPickers) SGPickers.populateCountrySelect('#onb-country', 'US');
    });
    function toggleNgCurrency() {
      const c = document.getElementById('onb-country').value;
      document.getElementById('ng-currency-wrap').classList.toggle('hidden', c !== 'NG');
    }
    async function confirmRegionLock() {
      const country = document.getElementById('onb-country').value;
      const currency = country === 'NG' ? (document.querySelector('input[name="onb_curr"]:checked')?.value || 'NGN') : 'USD';
      const res = await SGAds.api('<?php echo $base; ?>api/payments.php?action=lock_currency', { method: 'POST', body: { country, currency } });
      if (res.ok) { SGAds.toast('Billing currency locked to ' + currency, 'success'); setTimeout(() => location.reload(), 500); }
      else SGAds.toast(res.data.error || 'Could not save currency', 'error');
    }
  </script>
  <?php endif; ?>

  <div id="sg-toast-root" aria-live="polite"></div>
  <script src="<?php echo $base; ?>assets/js/app.js?v=4"></script>
  <?php echo $extraScripts; ?>
</body>
</html>
    <?php
}
