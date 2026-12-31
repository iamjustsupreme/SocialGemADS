<?php
/**
 * SocialGem Ads Platform — Authenticated App Shell Layout
 * Used by dashboard.php, campaigns.php, create-ad.php, analytics.php, billing.php, and admin/index.php
 */

function sg_render_app_start(array $opts): void
{
    $title     = $opts['title'] ?? 'SocialGem Ads';
    $activeNav = $opts['active'] ?? 'dashboard';
    $account   = $opts['account'] ?? [];
    $isAdmin   = !empty($opts['is_admin']);
    $base      = $opts['base'] ?? ''; // '../' for /admin/
    $extraHead = $opts['head'] ?? '';
    $csrf      = SGAuth::csrfToken();

    $walletCurr = strtoupper((string)($account['billing_currency'] ?? 'USD'));
    $walletBal = (float)($account['wallet_balance_usd'] ?? 0);
    $needsCurrencyLock = empty($account['currency_locked']) && empty($isAdmin) && empty($opts['skip_currency_modal']);
    $displayName = $account['display_name'] ?: ($account['username'] ?: 'Advertiser');
    $handle = $account['username'] ? '@' . ltrim($account['username'], '@') : ('ID ' . ($account['user_socialgem_id'] ?? ''));
    $avatar = $account['avatar_url'] ?: 'https://socialgem.org/logo.jpg';

    // Fetch unread notification count + pending review badge for admin
    $unreadCount = 0;
    $pendingReviews = 0;
    $conn = SGDB::tryConn();
    if ($conn && !empty($account['id'])) {
        $aid = (int)$account['id'];
        if (SGDB::tableExists('ad_notifications')) {
            $nr = @$conn->query("SELECT COUNT(*) AS cnt FROM ad_notifications WHERE account_id = $aid AND is_read = 0");
            if ($nr) $unreadCount = (int)($nr->fetch_assoc()['cnt'] ?? 0);
        }
        if ($isAdmin && SGDB::tableExists('ad_creatives')) {
            $pr = @$conn->query("SELECT COUNT(*) AS cnt FROM ad_creatives WHERE review_status = 'pending'");
            if ($pr) $pendingReviews = (int)($pr->fetch_assoc()['cnt'] ?? 0);
        }
    }

    $navItems = [
        ['id' => 'dashboard',  'label' => 'Overview',         'href' => $base . 'dashboard',  'icon' => 'grid-outline'],
        ['id' => 'create',     'label' => 'Create Campaign',  'href' => $base . 'create-ad',  'icon' => 'add-circle-outline'],
        ['id' => 'campaigns',  'label' => 'Campaigns',        'href' => $base . 'campaigns',  'icon' => 'megaphone-outline'],
        ['id' => 'analytics',  'label' => 'Analytics',        'href' => $base . 'analytics',  'icon' => 'bar-chart-outline'],
        ['id' => 'billing',    'label' => 'Billing & Wallet', 'href' => $base . 'billing',    'icon' => 'wallet-outline'],
        ['id' => 'publishers', 'label' => 'Publisher Network','href' => $base . 'publishers',  'icon' => 'globe-outline'],
        ['id' => 'power',      'label' => 'Power Tools',      'href' => $base . 'power-tools', 'icon' => 'flash-outline'],
        ['id' => 'team',       'label' => 'Team & Tools',     'href' => $base . 'team',        'icon' => 'construct-outline'],
        ['id' => 'support',    'label' => 'Support & Appeals','href' => $base . 'support',     'icon' => 'help-buoy-outline'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="sg-csrf" content="<?php echo SGDB::e($csrf); ?>">
  <title><?php echo SGDB::e($title); ?> &mdash; SocialGem Ads</title>
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@200;300;400;500;600;700;800&family=Pacifico&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,400&display=swap" rel="stylesheet">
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
            ink: '#141312',
            brand: { blue: '#007AFF', dark: '#141312', muted: '#71717A' }
          }
        }
      }
    }
  </script>
  <link rel="stylesheet" href="<?php echo $base; ?>assets/css/app.css">
  <?php echo $extraHead; ?>
</head>
<body class="bg-paper text-ink min-h-screen">
  <div class="pointer-events-none fixed inset-0 z-0 dot-canvas-light opacity-[0.06]" aria-hidden="true"></div>

  <!-- Mobile Sidebar Backdrop -->
  <div id="sg-sidebar-backdrop" onclick="SGAds.toggleSidebar()" class="fixed inset-0 bg-black/40 backdrop-blur-xs z-40 hidden lg:hidden"></div>

  <!-- Fixed Left Sidebar -->
  <aside id="sg-sidebar" class="fixed top-0 left-0 bottom-0 w-[258px] bg-white border-r border-ink/10 z-50 flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200">
    <div>
      <!-- Brand Lockup -->
      <div class="h-[68px] px-5 flex items-center justify-between border-b border-ink/10">
        <a href="<?php echo $base; ?>index.php" class="flex items-center gap-2.5">
          <img src="https://socialgem.org/logo.jpg" alt="SocialGem" class="w-8 h-8 rounded-full object-cover ring-1 ring-ink/15">
          <div class="leading-none">
            <div class="text-[14px] font-bold tracking-tight text-ink">SocialGem</div>
            <div class="text-[9.5px] font-mono uppercase tracking-[0.2em] text-brand-blue mt-0.5">Ads Network</div>
          </div>
        </a>
        <button type="button" onclick="SGAds.toggleSidebar()" class="lg:hidden text-stone-400 hover:text-ink">
          <ion-icon name="close" class="text-[22px]"></ion-icon>
        </button>
      </div>

      <!-- Navigation -->
      <nav class="p-3.5 space-y-1">
        <div class="px-3 pt-2 pb-1.5 text-[10px] font-mono uppercase tracking-[0.22em] text-stone-400">Advertiser</div>
        <?php foreach ($navItems as $item):
          $isActive = ($activeNav === $item['id']);
          $cls = $isActive
            ? 'bg-ink text-white'
            : 'text-stone-600 hover:bg-paper hover:text-ink';
        ?>
          <a href="<?php echo $item['href']; ?>" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-[13.5px] font-medium transition-colors <?php echo $cls; ?>">
            <ion-icon name="<?php echo $item['icon']; ?>" class="text-[18px]"></ion-icon>
            <span><?php echo SGDB::e($item['label']); ?></span>
          </a>
        <?php endforeach; ?>

        <?php if ($isAdmin): ?>
          <div class="px-3 pt-5 pb-1.5 text-[10px] font-mono uppercase tracking-[0.22em] text-stone-400">Administration</div>
          <a href="<?php echo $base; ?>admin/index.php" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-[13.5px] font-medium transition-colors <?php echo $activeNav === 'admin' ? 'bg-brand-blue text-white' : 'text-stone-700 hover:bg-paper hover:text-ink'; ?>">
            <span class="flex items-center gap-3">
              <ion-icon name="shield-checkmark-outline" class="text-[18px]"></ion-icon>
              <span>Admin Panel</span>
            </span>
            <?php if ($pendingReviews > 0): ?>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?php echo $activeNav === 'admin' ? 'bg-white text-brand-blue' : 'bg-amber-100 text-amber-800'; ?>">
                <?php echo $pendingReviews; ?>
              </span>
            <?php endif; ?>
          </a>
        <?php endif; ?>
      </nav>
    </div>

    <!-- Bottom Wallet & User Card -->
    <div class="p-4 border-t border-ink/10 space-y-3">
      <a href="<?php echo $base; ?>billing.php" class="block bg-paper border border-ink/10 rounded-2xl p-3.5 hover:border-ink/25 transition-colors">
        <div class="flex items-center justify-between text-[10px] font-mono uppercase tracking-[0.18em] text-stone-500">
          <span>Wallet Balance</span>
          <span class="text-brand-blue font-semibold">Top Up</span>
        </div>
        <div class="text-[22px] font-semibold tracking-tight text-ink mt-1"><?php echo SGDB::fmtMoney($walletBal, 2, $walletCurr); ?></div>
      </a>

      <div class="flex items-center justify-between gap-2 px-1">
        <div class="flex items-center gap-2.5 min-w-0">
          <img src="<?php echo SGDB::e($avatar); ?>" alt="" class="w-9 h-9 rounded-full object-cover ring-1 ring-ink/15 flex-shrink-0">
          <div class="min-w-0">
            <div class="text-[12.5px] font-semibold text-ink truncate"><?php echo SGDB::e($displayName); ?></div>
            <div class="text-[11px] font-mono text-stone-500 truncate"><?php echo SGDB::e($handle); ?></div>
          </div>
        </div>
        <a href="<?php echo $base; ?>logout.php" title="Sign Out" class="w-8 h-8 rounded-full hover:bg-paper flex items-center justify-center text-stone-400 hover:text-red-600 transition-colors flex-shrink-0">
          <ion-icon name="log-out-outline" class="text-[18px]"></ion-icon>
        </a>
      </div>
    </div>
  </aside>

  <!-- Main Content Shell -->
  <div class="relative z-10 lg:pl-[258px] min-h-screen flex flex-col">
    <!-- Topbar -->
    <header class="sticky top-0 z-30 h-[68px] bg-paper/90 backdrop-blur-md border-b border-ink/10 px-5 sm:px-8 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3 min-w-0">
        <button type="button" onclick="SGAds.toggleSidebar()" class="lg:hidden w-9 h-9 rounded-full bg-white border border-ink/15 flex items-center justify-center text-ink">
          <ion-icon name="menu-outline" class="text-[20px]"></ion-icon>
        </button>
        <div class="min-w-0">
          <h1 class="text-[18px] sm:text-[20px] font-semibold tracking-tight text-ink truncate"><?php echo SGDB::e($title); ?></h1>
        </div>
      </div>

      <div class="flex items-center gap-2 sm:gap-2.5 flex-shrink-0">
        <!-- Quick Wallet Pill on Mobile & Tablet -->
        <a href="<?php echo $base; ?>billing" class="lg:hidden inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white border border-ink/15 text-xs font-semibold tnum text-ink">
          <ion-icon name="wallet-outline" class="text-brand-blue text-[14px]"></ion-icon>
          <span><?php echo SGDB::fmtMoney($walletBal, 2, $walletCurr); ?></span>
        </a>
        <?php if (!empty($opts['header_cta'])): ?>
          <?php echo $opts['header_cta']; ?>
        <?php else: ?>
          <a href="<?php echo $base; ?>create-ad" class="sg-btn sg-btn-primary sg-btn-sm hidden sm:inline-flex">
            <ion-icon name="add" class="text-[15px]"></ion-icon>
            <span>New Campaign</span>
          </a>
        <?php endif; ?>
        <a href="<?php echo $base; ?>dashboard#notifications" class="relative w-9 h-9 rounded-full bg-white border border-ink/15 flex items-center justify-center text-stone-600 hover:text-ink hover:border-ink transition-colors">
          <ion-icon name="notifications-outline" class="text-[17px]"></ion-icon>
          <?php if ($unreadCount > 0): ?>
            <span class="absolute -top-0.5 -right-0.5 w-4 h-4 rounded-full bg-brand-blue text-white text-[9px] font-bold flex items-center justify-center"><?php echo min(9, $unreadCount); ?></span>
          <?php endif; ?>
        </a>
      </div>
    </header>

    <main class="flex-1 p-4 sm:p-7 lg:p-8 pb-24 lg:pb-10 max-w-[1380px] w-full mx-auto">
    <?php
}

function sg_render_app_end(string $base = '', string $extraScripts = ''): void
{
    ?>
    </main>

    <footer class="px-5 sm:px-8 py-5 pb-24 lg:pb-5 border-t border-ink/10 flex flex-wrap items-center justify-between gap-2 text-[11.5px] text-stone-500">
      <span>&copy; <?php echo date('Y'); ?> SocialGem Ads Network &mdash; The Social Journal</span>
      <div class="flex items-center gap-4">
        <a href="<?php echo $base; ?>help" class="hover:text-ink">Help Center</a>
        <a href="<?php echo $base; ?>developers" class="hover:text-ink">API Docs</a>
        <a href="<?php echo $base; ?>status" class="hover:text-ink">Status</a>
        <a href="<?php echo $base; ?>policies" class="hover:text-ink">Policies</a>
        <a href="<?php echo $base; ?>terms" class="hover:text-ink">Terms</a>
        <a href="<?php echo $base; ?>dmca" class="hover:text-ink">DMCA</a>
      </div>
    </footer>
  </div>

  <!-- Native-Feel Mobile Bottom Navigation -->
  <nav class="sg-bottom-nav" aria-label="Mobile Navigation">
    <a href="<?php echo $base; ?>dashboard" class="<?php echo $activeNav === 'dashboard' ? 'is-active' : ''; ?>">
      <ion-icon name="grid-outline"></ion-icon><span>Overview</span>
    </a>
    <a href="<?php echo $base; ?>campaigns" class="<?php echo $activeNav === 'campaigns' ? 'is-active' : ''; ?>">
      <ion-icon name="megaphone-outline"></ion-icon><span>Campaigns</span>
    </a>
    <a href="<?php echo $base; ?>create-ad" class="is-primary">
      <ion-icon name="add-outline"></ion-icon><span>Create</span>
    </a>
    <a href="<?php echo $base; ?>analytics" class="<?php echo $activeNav === 'analytics' ? 'is-active' : ''; ?>">
      <ion-icon name="bar-chart-outline"></ion-icon><span>Analytics</span>
    </a>
    <a href="<?php echo $base; ?>publishers" class="<?php echo $activeNav === 'publishers' ? 'is-active' : ''; ?>">
      <ion-icon name="globe-outline"></ion-icon><span>Publish</span>
    </a>
  </nav>

  <?php if (!empty($needsCurrencyLock)): ?>
  <!-- One-Time Country & Currency Lock Modal (Nigeria advertisers choose NGN/USD permanently) -->
  <div id="currency-lock-modal" class="fixed inset-0 z-[9990] bg-black/65 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-[26px] max-w-md w-full p-7 shadow-2xl">
      <div class="text-[10.5px] font-mono uppercase tracking-[0.22em] text-brand-blue mb-2">Account Setup</div>
      <h2 class="font-serif text-2xl font-bold text-ink">Choose your billing region</h2>
      <p class="text-sm text-stone-600 mt-1.5 leading-relaxed">Select your country and billing currency. <strong>This cannot be changed later</strong> once confirmed.</p>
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
            <option value="DE">Germany (DE)</option>
            <option value="FR">France (FR)</option>
            <option value="AU">Australia (AU)</option>
          </select>
        </div>
        <div id="onb-currency-wrap" class="hidden">
          <label class="sg-label">Billing Currency (Permanent)</label>
          <div class="grid grid-cols-2 gap-3">
            <label class="cursor-pointer">
              <input type="radio" name="onb_curr" value="NGN" checked class="peer sr-only">
              <div class="p-3.5 rounded-2xl border border-ink/15 peer-checked:bg-ink peer-checked:text-white peer-checked:border-ink text-center">
                <div class="text-lg font-bold">₦ NGN</div>
                <div class="text-[11px] opacity-75">Pay with Paystack</div>
              </div>
            </label>
            <label class="cursor-pointer">
              <input type="radio" name="onb_curr" value="USD" class="peer sr-only">
              <div class="p-3.5 rounded-2xl border border-ink/15 peer-checked:bg-ink peer-checked:text-white peer-checked:border-ink text-center">
                <div class="text-lg font-bold">$ USD</div>
                <div class="text-[11px] opacity-75">Paystack or Stripe</div>
              </div>
            </label>
          </div>
          <p class="text-[11px] text-amber-700 mt-2">⚠️ Once confirmed, your currency selection is permanently locked.</p>
        </div>
        <button type="button" onclick="confirmCurrencyLock()" class="sg-btn sg-btn-primary w-full">Confirm &amp; Continue</button>
      </div>
    </div>
  </div>
  <script>
    function toggleNgCurrency() {
      const c = document.getElementById('onb-country').value;
      document.getElementById('onb-currency-wrap').classList.toggle('hidden', c !== 'NG');
    }
    async function confirmCurrencyLock() {
      const country = document.getElementById('onb-country').value;
      const currency = country === 'NG' ? (document.querySelector('input[name="onb_curr"]:checked')?.value || 'NGN') : 'USD';
      const res = await SGAds.api('<?php echo $base; ?>api/payments.php?action=set_billing_currency', {
        method: 'POST',
        body: { country, currency }
      });
      if (res.ok) {
        SGAds.toast('Currency locked to ' + res.data.billing_currency, 'success');
        setTimeout(() => location.reload(), 500);
      } else {
        SGAds.toast(res.data.error || 'Could not save', 'error');
      }
    }
  </script>
  <?php endif; ?>

  <script src="<?php echo $base; ?>assets/js/app.js"></script>
  <?php echo $extraScripts; ?>
</body>
</html>
    <?php
}
