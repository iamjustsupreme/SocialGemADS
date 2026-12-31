<?php
/**
 * SocialGem Ads — Clean, Responsive App Shell (v3)
 * Pure white canvas, calm #FAF9F6 sidebar, crisp [Logo] Ads header,
 * dedicated Open Journals section, smooth mobile drawer (zero broken bottom nav).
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
        ['id' => 'billing',   'label' => 'Billing',         'href' => $base . 'billing',     'icon' => 'card-outline'],
        ['id' => 'power',     'label' => 'Automation',      'href' => $base . 'power-tools', 'icon' => 'flash-outline'],
    ];

    $earnNav = [
        ['id' => 'journals',   'label' => 'Open Journals',  'href' => $base . 'journals',    'icon' => 'book-outline'],
        ['id' => 'publishers', 'label' => 'Websites',       'href' => $base . 'publishers',  'icon' => 'globe-outline'],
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
            paper: '#FAF9F6',
            ink: '#111111',
            brand: { blue: '#007AFF', dark: '#111111', muted: '#71717A' }
          }
        }
      }
    }
  </script>
  <link rel="stylesheet" href="<?php echo $base; ?>assets/css/app.css?v=3">
  <?php echo $extraHead; ?>
</head>
<body class="bg-white text-ink min-h-screen">

  <!-- Mobile Drawer Backdrop -->
  <div id="sg-sidebar-backdrop" onclick="SGAds.toggleSidebar()" class="fixed inset-0 bg-black/35 backdrop-blur-xs z-40 hidden lg:hidden"></div>

  <!-- Calm Left Sidebar -->
  <aside id="sg-sidebar" class="fixed top-0 left-0 bottom-0 w-[248px] bg-paper border-r border-black/[0.08] z-50 flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200">
    <div class="overflow-y-auto no-scrollbar flex-1">
      <!-- Clean Logo: [SocialGem Logo] Ads -->
      <div class="h-[60px] px-5 flex items-center justify-between border-b border-black/[0.07]">
        <a href="<?php echo $base; ?>dashboard" class="flex items-center gap-2">
          <img src="https://socialgem.org/logo.jpg" alt="SocialGem" class="w-7 h-7 rounded-full object-cover ring-1 ring-black/15">
          <span class="text-[15px] font-semibold tracking-tight text-ink">Ads</span>
        </a>
        <button type="button" onclick="SGAds.toggleSidebar()" class="lg:hidden w-8 h-8 rounded-full flex items-center justify-center text-stone-500 hover:text-ink">
          <ion-icon name="close" class="text-[20px]"></ion-icon>
        </button>
      </div>

      <nav class="p-3 space-y-5">
        <!-- Advertise -->
        <div>
          <div class="px-3 pb-1.5 text-[11px] font-medium text-stone-400">Advertise</div>
          <div class="space-y-0.5">
            <?php foreach ($advNav as $item):
              $on = ($activeNav === $item['id']);
            ?>
              <a href="<?php echo $item['href']; ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-[13.5px] transition-colors <?php echo $on ? 'bg-black/[0.06] text-ink font-semibold' : 'text-stone-600 hover:bg-black/[0.03] hover:text-ink font-normal'; ?>">
                <ion-icon name="<?php echo $item['icon']; ?>" class="text-[17px] <?php echo $on ? 'text-ink' : 'text-stone-400'; ?>"></ion-icon>
                <span><?php echo SGDB::e($item['label']); ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Monetize (Separated cleanly: Open Journals vs Websites) -->
        <div>
          <div class="px-3 pb-1.5 text-[11px] font-medium text-stone-400">Monetize</div>
          <div class="space-y-0.5">
            <?php foreach ($earnNav as $item):
              $on = ($activeNav === $item['id']);
            ?>
              <a href="<?php echo $item['href']; ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-[13.5px] transition-colors <?php echo $on ? 'bg-black/[0.06] text-ink font-semibold' : 'text-stone-600 hover:bg-black/[0.03] hover:text-ink font-normal'; ?>">
                <ion-icon name="<?php echo $item['icon']; ?>" class="text-[17px] <?php echo $on ? 'text-ink' : 'text-stone-400'; ?>"></ion-icon>
                <span><?php echo SGDB::e($item['label']); ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Workspace -->
        <div>
          <div class="px-3 pb-1.5 text-[11px] font-medium text-stone-400">Workspace</div>
          <div class="space-y-0.5">
            <?php foreach ($accNav as $item):
              $on = ($activeNav === $item['id']);
            ?>
              <a href="<?php echo $item['href']; ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-[13.5px] transition-colors <?php echo $on ? 'bg-black/[0.06] text-ink font-semibold' : 'text-stone-600 hover:bg-black/[0.03] hover:text-ink font-normal'; ?>">
                <ion-icon name="<?php echo $item['icon']; ?>" class="text-[17px] <?php echo $on ? 'text-ink' : 'text-stone-400'; ?>"></ion-icon>
                <span><?php echo SGDB::e($item['label']); ?></span>
              </a>
            <?php endforeach; ?>

            <?php if ($isAdmin): ?>
              <a href="<?php echo $base; ?>admin" class="flex items-center justify-between px-3 py-2 rounded-lg text-[13.5px] transition-colors <?php echo $activeNav === 'admin' ? 'bg-brand-blue text-white font-semibold' : 'text-brand-blue hover:bg-blue-50 font-medium'; ?>">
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

    <!-- Compact Footer Profile & Balance -->
    <div class="p-3.5 border-t border-black/[0.07] space-y-3">
      <a href="<?php echo $base; ?>billing" class="flex items-center justify-between px-3 py-2.5 rounded-xl bg-white border border-black/[0.08] hover:border-black/20 transition-colors">
        <span class="text-[11px] text-stone-500">Balance</span>
        <span class="text-[13.5px] font-semibold tnum text-ink"><?php echo SGDB::fmtMoney($walletBal, 2, $walletCurr); ?></span>
      </a>
      <div class="flex items-center justify-between gap-2 px-1">
        <div class="flex items-center gap-2.5 min-w-0">
          <img src="<?php echo SGDB::e($avatar); ?>" alt="" class="w-8 h-8 rounded-full object-cover ring-1 ring-black/10 flex-shrink-0">
          <div class="min-w-0">
            <div class="text-[12.5px] font-medium text-ink truncate"><?php echo SGDB::e($displayName); ?></div>
            <div class="text-[11px] text-stone-400 truncate"><?php echo SGDB::e($handle); ?></div>
          </div>
        </div>
        <a href="<?php echo $base; ?>logout" title="Sign Out" class="w-8 h-8 rounded-lg hover:bg-black/5 flex items-center justify-center text-stone-400 hover:text-red-600 transition-colors flex-shrink-0">
          <ion-icon name="log-out-outline" class="text-[17px]"></ion-icon>
        </a>
      </div>
    </div>
  </aside>

  <!-- Main Content Area -->
  <div class="lg:pl-[248px] min-h-screen flex flex-col w-full max-w-full">
    <!-- Crisp Topbar -->
    <header class="sticky top-0 z-30 h-[60px] bg-white/92 backdrop-blur-md border-b border-black/[0.07] px-4 sm:px-8 flex items-center justify-between gap-3">
      <div class="flex items-center gap-3 min-w-0">
        <button type="button" onclick="SGAds.toggleSidebar()" aria-label="Menu" class="lg:hidden w-9 h-9 rounded-lg border border-black/10 flex items-center justify-center text-ink flex-shrink-0">
          <ion-icon name="menu-outline" class="text-[20px]"></ion-icon>
        </button>
        <a href="<?php echo $base; ?>dashboard" class="lg:hidden flex items-center gap-1.5 flex-shrink-0">
          <img src="https://socialgem.org/logo.jpg" alt="" class="w-6 h-6 rounded-full ring-1 ring-black/15">
          <span class="text-sm font-semibold text-ink">Ads</span>
        </a>
        <h1 class="hidden lg:block text-[16px] font-semibold tracking-tight text-ink truncate"><?php echo SGDB::e($title); ?></h1>
      </div>

      <div class="flex items-center gap-2 flex-shrink-0">
        <a href="<?php echo $base; ?>billing" class="lg:hidden px-2.5 py-1.5 rounded-full border border-black/10 text-xs font-semibold tnum text-ink">
          <?php echo SGDB::fmtMoney($walletBal, 2, $walletCurr); ?>
        </a>
        <a href="<?php echo $base; ?>create-ad" class="sg-btn sg-btn-primary sg-btn-sm">
          <ion-icon name="add" class="text-[15px]"></ion-icon>
          <span>New Campaign</span>
        </a>
      </div>
    </header>

    <main class="flex-1 w-full max-w-[1200px] mx-auto px-4 sm:px-8 py-6 sm:py-8 min-w-0">
    <?php
}

function sg_render_app_end(string $base = '', string $extraScripts = ''): void
{
    ?>
    </main>

    <footer class="mt-auto px-4 sm:px-8 py-5 border-t border-black/[0.06] flex flex-wrap items-center justify-between gap-3 text-[12px] text-stone-400">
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
  <div id="currency-lock-modal" class="fixed inset-0 z-[9990] bg-black/55 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 sm:p-7 border border-black/10 shadow-2xl">
      <div class="text-xs font-medium text-brand-blue mb-1">Account Setup</div>
      <h2 class="text-xl font-semibold text-ink">Select your billing region</h2>
      <p class="text-xs text-stone-500 mt-1.5 leading-relaxed">Choose your country and billing currency. Once confirmed, your currency is permanently locked.</p>
      <div class="mt-5 space-y-4">
        <div>
          <label class="sg-label">Country</label>
          <select id="onb-country" onchange="toggleNgCurrency()" class="sg-select">
            <option value="NG">Nigeria (NG)</option>
            <option value="US" selected>United States (US)</option>
            <option value="GB">United Kingdom (GB)</option>
            <option value="CA">Canada (CA)</option>
            <option value="GH">Ghana (GH)</option>
            <option value="KE">Kenya (KE)</option>
            <option value="ZA">South Africa (ZA)</option>
          </select>
        </div>
        <div id="onb-currency-wrap" class="hidden">
          <label class="sg-label">Billing Currency (Permanent)</label>
          <div class="grid grid-cols-2 gap-3">
            <label class="cursor-pointer">
              <input type="radio" name="onb_curr" value="NGN" checked class="peer sr-only">
              <div class="p-3 rounded-xl border border-black/15 peer-checked:bg-ink peer-checked:text-white peer-checked:border-ink text-center">
                <div class="text-base font-semibold">₦ NGN</div>
                <div class="text-[11px] opacity-75">Paystack</div>
              </div>
            </label>
            <label class="cursor-pointer">
              <input type="radio" name="onb_curr" value="USD" class="peer sr-only">
              <div class="p-3 rounded-xl border border-black/15 peer-checked:bg-ink peer-checked:text-white peer-checked:border-ink text-center">
                <div class="text-base font-semibold">$ USD</div>
                <div class="text-[11px] opacity-75">Stripe / Paystack</div>
              </div>
            </label>
          </div>
        </div>
        <button type="button" onclick="confirmCurrencyLock()" class="sg-btn sg-btn-primary w-full">Confirm &amp; Continue</button>
      </div>
    </div>
  </div>
  <script>
    function toggleNgCurrency() {
      document.getElementById('onb-currency-wrap').classList.toggle('hidden', document.getElementById('onb-country').value !== 'NG');
    }
    async function confirmCurrencyLock() {
      const country = document.getElementById('onb-country').value;
      const currency = country === 'NG' ? (document.querySelector('input[name="onb_curr"]:checked')?.value || 'NGN') : 'USD';
      const res = await SGAds.api('<?php echo $base; ?>api/payments.php?action=set_billing_currency', { method: 'POST', body: { country, currency } });
      if (res.ok) { SGAds.toast('Currency locked to ' + res.data.billing_currency, 'success'); setTimeout(() => location.reload(), 450); }
      else SGAds.toast(res.data.error || 'Could not save', 'error');
    }
  </script>
  <?php endif; ?>

  <script src="<?php echo $base; ?>assets/js/app.js?v=3"></script>
  <?php echo $extraScripts; ?>
</body>
</html>
    <?php
}
