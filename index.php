<?php
/**
 * SocialGem Ads — Public Homepage
 * Monumental Swiss Editorial Hero + Stark Hairline Editorial Architecture.
 */

require_once __DIR__ . '/includes/auth.php';

$currentAccount = SGAuth::currentAccount();
$isLoggedIn = $currentAccount !== null;
$isAdmin = SGAuth::isAdmin($currentAccount);

$networkStats = [
    'stories'   => 2882,
    'journals'  => 171,
    'interests' => 12,
];
$interests = [];
$conn = SGDB::tryConn();
if ($conn) {
    $r1 = @$conn->query("SELECT COUNT(*) c FROM notes WHERE is_open=1 AND is_secret=0");
    if ($r1) $networkStats['stories'] = (int)($r1->fetch_assoc()['c'] ?? $networkStats['stories']);
    $r2 = @$conn->query("SELECT COUNT(*) c FROM folders WHERE is_open=1");
    if ($r2) $networkStats['journals'] = (int)($r2->fetch_assoc()['c'] ?? $networkStats['journals']);
    $ir = @$conn->query("SELECT id, title, icon, category FROM interests ORDER BY display_order ASC, id ASC LIMIT 12");
    if ($ir) {
        $interests = $ir->fetch_all(MYSQLI_ASSOC);
        $networkStats['interests'] = count($interests);
    }
}
if (empty($interests)) {
    $interests = [
        ['id' => 1, 'title' => 'Tech & Startups', 'icon' => '🚀', 'category' => 'Career'],
        ['id' => 2, 'title' => 'Personal Growth', 'icon' => '🌱', 'category' => 'Lifestyle'],
        ['id' => 3, 'title' => 'Travel & Culture', 'icon' => '✈️', 'category' => 'Lifestyle'],
        ['id' => 4, 'title' => 'Music & Audio', 'icon' => '🎧', 'category' => 'Culture'],
        ['id' => 5, 'title' => 'Creative Writing', 'icon' => '✍️', 'category' => 'Arts'],
        ['id' => 6, 'title' => 'Health & Wellness', 'icon' => '🧘', 'category' => 'Lifestyle'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SocialGem Ads &mdash; Reach Readers Who Care</title>
  <meta name="description" content="Advertise natively across Tidings, SocialGem App, and vetted partner websites. Transparent CPC and CPM pricing, real reader interests, and creator monetization.">
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100;200;300;400;500;600;700;800&family=Pacifico&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,400;1,600&display=swap" rel="stylesheet">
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
  <link rel="stylesheet" href="assets/css/app.css?v=3">
</head>
<body class="bg-paper text-ink selection:bg-ink selection:text-paper overflow-x-hidden">

  <!-- Fixed Architectural Dot Matrix -->
  <div class="pointer-events-none fixed inset-0 z-0 dot-canvas-light opacity-[0.08]" aria-hidden="true"></div>

  <!-- Minimal Swiss Header ([Logo] Ads) -->
  <header class="fixed top-0 inset-x-0 z-50 h-[64px] bg-paper/90 backdrop-blur-md border-b border-ink/10">
    <div class="max-w-7xl mx-auto h-full px-5 sm:px-10 flex items-center justify-between gap-4">
      <a href="./" class="flex items-center gap-2.5 flex-shrink-0">
        <img src="https://socialgem.org/logo.jpg" alt="SocialGem" class="w-7 h-7 rounded-full object-cover ring-1 ring-ink/15">
        <span class="text-[16px] font-semibold tracking-tight text-ink">Ads</span>
      </a>

      <nav class="hidden md:flex items-center gap-8 text-[13px] font-medium text-zinc-600">
        <a href="#placements" class="hover:text-ink transition-colors">Placements</a>
        <a href="#estimator" class="hover:text-ink transition-colors">Estimator</a>
        <a href="#formats" class="hover:text-ink transition-colors">Formats</a>
        <a href="#monetize" class="hover:text-ink transition-colors">Monetize</a>
        <a href="help" class="hover:text-ink transition-colors">Help</a>
      </nav>

      <div class="flex items-center gap-2">
        <?php if ($isLoggedIn): ?>
          <?php if ($isAdmin): ?>
            <a href="admin/" class="sg-btn sg-btn-outline sg-btn-sm hidden sm:inline-flex">Admin</a>
          <?php endif; ?>
          <a href="dashboard" class="sg-btn sg-btn-primary sg-btn-sm">Dashboard</a>
        <?php else: ?>
          <a href="login" class="text-[13px] font-medium text-zinc-600 hover:text-ink px-3 py-1.5">Sign in</a>
          <a href="login" class="sg-btn sg-btn-primary sg-btn-sm">Get Started</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="relative z-10 pt-[64px]">

    <!-- =======================================================================
         HERO: MONUMENTAL SWISS EDITORIAL POSTER LOCKUP
         ======================================================================= -->
    <section class="relative pt-14 sm:pt-24 pb-16 sm:pb-24 px-5 sm:px-10 border-b border-ink/15">
      <div class="max-w-7xl mx-auto">

        <div class="flex flex-col gap-2 sm:gap-1 md:items-center w-full">
          <!-- Row 1 -->
          <div class="md:flex gap-6 items-center sg-reveal">
            <p class="text-xs text-zinc-500 md:text-sm text-start md:text-right leading-5 max-w-[230px] mb-3 md:mb-0">
              Your audience isn&rsquo;t scrolling past memes. They&rsquo;re reading stories that matter.
            </p>
            <h1 class="text-[3.5rem] sm:text-7xl md:text-8xl xl:text-[9rem] font-light leading-none tracking-wider select-none">
              REACH
            </h1>
          </div>

          <!-- Row 2 -->
          <div class="md:flex gap-6 items-center sg-reveal" style="transition-delay:0.08s;">
            <div class="text-[3.5rem] sm:text-7xl md:text-8xl xl:text-[9rem] flex items-center font-light leading-none tracking-wider select-none">
              <span>PE</span>
              <img src="https://socialgem.org/logo.jpg" alt="O" class="w-10 h-10 sm:w-16 sm:h-16 md:w-20 md:h-20 xl:w-28 xl:h-28 rounded-full object-cover mx-1 sm:mx-2 ring-1 ring-ink/20 flex-shrink-0">
              <span>PLE</span>
            </div>
            <p class="text-xs text-zinc-500 md:text-sm pt-2 md:pt-6 leading-5 max-w-[240px]">
              Real reader interests. Calm editorial formats. Across Tidings, SocialGem App &amp; Partner Websites.
            </p>
          </div>

          <!-- Row 3 -->
          <div class="md:flex gap-6 items-center sg-reveal" style="transition-delay:0.16s;">
            <div class="text-[3.5rem] sm:text-7xl md:text-8xl xl:text-[9rem] flex flex-wrap items-center font-light leading-none tracking-wider select-none">
              <span>WHO</span>
              <span class="inline-flex items-center mx-1.5 sm:mx-3" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-10 h-10 sm:w-16 sm:h-16 md:w-20 md:h-20 xl:w-28 xl:h-28" viewBox="0 0 24 24" fill="#007AFF">
                  <path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5" />
                </svg>
              </span>
              <span>READ</span>
            </div>
          </div>
        </div>

        <!-- Signature Hairline + Wordmark -->
        <div class="mt-10 sm:mt-14 md:flex justify-end items-center gap-5 sg-reveal" style="transition-delay:0.22s;">
          <div class="h-px w-full my-3 md:my-6 bg-ink/15"></div>
          <div class="text-[11px] whitespace-nowrap tracking-[0.16em] text-zinc-500 uppercase">
            Use code <span class="text-ink font-semibold">WELCOME25</span> for $25 starter credit
          </div>
          <div class="flex items-baseline gap-2.5 flex-shrink-0 mt-2 md:mt-0">
            <span class="text-2xl md:text-4xl font-thin tracking-wider text-ink">SOCIALGEM</span>
            <span class="text-3xl md:text-5xl font-cursive text-brand-blue">ads</span>
          </div>
        </div>

        <!-- Hero Actions + Live Pulse -->
        <div class="mt-10 sm:mt-12 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center sg-reveal" style="transition-delay:0.26s;">
          <div class="lg:col-span-7 flex flex-wrap items-center gap-3">
            <a href="<?php echo $isLoggedIn ? 'create-ad' : 'login'; ?>" class="sg-btn sg-btn-primary h-[48px] px-7 text-[13.5px]">
              <span>Launch a Campaign</span>
              <ion-icon name="arrow-forward" class="text-[15px]"></ion-icon>
            </a>
            <a href="#estimator" class="sg-btn sg-btn-outline h-[48px] px-6 text-[13.5px]">
              <span>Estimate Your Reach</span>
            </a>
          </div>

          <div class="lg:col-span-5 grid grid-cols-3 gap-4 border-t lg:border-t-0 lg:border-l border-ink/15 pt-6 lg:pt-0 lg:pl-8 tnum">
            <div>
              <div class="text-2xl sm:text-3xl font-light tracking-tight text-ink"><?php echo SGDB::fmtCompact($networkStats['stories']); ?>+</div>
              <div class="text-[11px] text-zinc-500 mt-1">Open Stories</div>
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-light tracking-tight text-ink"><?php echo SGDB::fmtCompact($networkStats['journals']); ?>+</div>
              <div class="text-[11px] text-zinc-500 mt-1">Live Journals</div>
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-light tracking-tight text-brand-blue">65%</div>
              <div class="text-[11px] text-zinc-500 mt-1">Publisher Share</div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         01 / THREE SURFACES (STARK HAIRLINE EDITORIAL — ZERO BOXED CARDS)
         ======================================================================= -->
    <section id="placements" class="bg-white border-b border-ink/15">
      <div class="max-w-7xl mx-auto px-5 sm:px-10 py-20 sm:py-28">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 mb-16">
          <div class="lg:col-span-5">
            <div class="text-[12px] font-medium text-brand-blue mb-3">01 &mdash; Where your ads appear</div>
            <h2 class="text-3xl sm:text-5xl font-light tracking-tight leading-[1.08] text-ink">
              Attention moved to <span class="font-serif italic">quiet</span> places.
            </h2>
          </div>
          <div class="lg:col-span-7 lg:pt-6">
            <p class="text-[15px] sm:text-[17px] text-zinc-600 leading-relaxed max-w-2xl">
              People open SocialGem to read serialized journals, follow writers, and reflect &mdash; not to mindlessly swipe past noise. One campaign reaches them across three calm, high-attention surfaces with transparent CPC or CPM billing.
            </p>
          </div>
        </div>

        <!-- 3-Column Hairline Ledger -->
        <div class="grid grid-cols-1 md:grid-cols-3 border-t border-ink/15">
          <div class="py-8 md:pr-8 md:border-r border-b md:border-b-0 border-ink/15 flex flex-col justify-between gap-6">
            <div>
              <div class="flex items-center justify-between text-[12px] text-zinc-400 mb-5">
                <span class="font-mono">01</span>
                <span class="text-brand-blue font-medium">Always included</span>
              </div>
              <h3 class="font-serif text-2xl font-medium text-ink">Tidings</h3>
              <p class="text-[14px] text-zinc-600 mt-3 leading-relaxed">
                SocialGem&rsquo;s editorial digest on web and directly inside subscriber email newsletters. High-intent readers, clean typography, and full impression and click reporting.
              </p>
            </div>
            <div class="text-[12px] text-zinc-500 pt-4 border-t border-ink/[0.07]">Web Feed &middot; Email Newsletter</div>
          </div>

          <div class="py-8 md:px-8 md:border-r border-b md:border-b-0 border-ink/15 flex flex-col justify-between gap-6">
            <div>
              <div class="flex items-center justify-between text-[12px] text-zinc-400 mb-5">
                <span class="font-mono">02</span>
                <span>Optional toggle</span>
              </div>
              <h3 class="font-serif text-2xl font-medium text-ink">SocialGem App</h3>
              <p class="text-[14px] text-zinc-600 mt-3 leading-relaxed">
                Native Story Ads placed naturally between open journals. Matched to reader interests, country, and reading mood without breaking the flow of the feed.
              </p>
            </div>
            <div class="text-[12px] text-zinc-500 pt-4 border-t border-ink/[0.07]">iOS &amp; Android &middot; Story Feed</div>
          </div>

          <div class="py-8 md:pl-8 flex flex-col justify-between gap-6">
            <div>
              <div class="flex items-center justify-between text-[12px] text-zinc-400 mb-5">
                <span class="font-mono">03</span>
                <span>Optional toggle</span>
              </div>
              <h3 class="font-serif text-2xl font-medium text-ink">Partner Websites</h3>
              <p class="text-[14px] text-zinc-600 mt-3 leading-relaxed">
                Human-reviewed independent blogs and publications. Every ad request reads the page topic and visitor location before serving a relevant Story Ad or post-load Interstitial.
              </p>
            </div>
            <div class="text-[12px] text-zinc-500 pt-4 border-t border-ink/[0.07]">Vetted Sites &middot; Context Matched</div>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         02 / LIVE AUDIENCE ESTIMATOR (MINIMAL HAIRLINE SPLIT)
         ======================================================================= -->
    <section id="estimator" class="bg-paper border-b border-ink/15">
      <div class="max-w-7xl mx-auto px-5 sm:px-10 py-20 sm:py-28">
        <div class="max-w-xl mb-12">
          <div class="text-[12px] font-medium text-brand-blue mb-3">02 &mdash; Audience Estimator</div>
          <h2 class="text-3xl sm:text-5xl font-light tracking-tight leading-[1.08] text-ink">
            See your reach <span class="font-serif italic">before</span> you spend.
          </h2>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 border border-ink/15 rounded-2xl overflow-hidden bg-white">
          <!-- Controls -->
          <div class="lg:col-span-7 p-6 sm:p-10 space-y-7 border-b lg:border-b-0 lg:border-r border-ink/10">
            <div>
              <label class="sg-label">Reader Interests</label>
              <div class="flex flex-wrap gap-2 mt-2" id="hp-interests">
                <?php foreach ($interests as $i): ?>
                  <button type="button" data-id="<?php echo (int)$i['id']; ?>" onclick="toggleHpInterest(this)"
                    class="hp-interest-chip px-3.5 py-1.5 rounded-full text-[12.5px] font-medium border border-ink/15 bg-paper text-ink hover:border-ink transition-colors cursor-pointer">
                    <span><?php echo SGDB::e($i['title']); ?></span>
                  </button>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
              <div>
                <label class="sg-label" for="hp-mood">Reader Mood</label>
                <select id="hp-mood" onchange="runHpEstimate()" class="sg-select">
                  <option value="">Any mood</option>
                  <option value="inspired">Inspired</option>
                  <option value="focused">Focused</option>
                  <option value="grateful">Grateful</option>
                  <option value="reflective">Reflective</option>
                  <option value="adventurous">Adventurous</option>
                  <option value="motivated">Motivated</option>
                </select>
              </div>
              <div>
                <label class="sg-label" for="hp-budget">Daily Budget &mdash; <span id="hp-budget-val" class="text-ink font-semibold tnum">$25/day</span></label>
                <input id="hp-budget" type="range" min="5" max="250" step="5" value="25" oninput="document.getElementById('hp-budget-val').innerText='$'+this.value+'/day'; runHpEstimate();" class="w-full accent-[#111111] mt-3">
              </div>
            </div>

            <div>
              <label class="sg-label" for="hp-prompt">Who are you trying to reach?</label>
              <input id="hp-prompt" type="text" placeholder="e.g., founders, creative writers, daily newsletter readers..." oninput="debouncedHpEstimate()" class="sg-input">
            </div>
          </div>

          <!-- Stark Ink Readout -->
          <div class="lg:col-span-5 bg-ink text-white p-6 sm:p-10 flex flex-col justify-between relative overflow-hidden">
            <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.07]"></div>
            <div class="relative z-10 space-y-6">
              <div class="flex items-center justify-between text-[12px]">
                <span class="text-zinc-400">Estimated Addressable Audience</span>
                <span id="hp-health" class="text-blue-400 font-medium">Balanced</span>
              </div>

              <div>
                <div id="hp-reach" class="text-5xl sm:text-6xl font-light tracking-tight tnum">&mdash;</div>
                <div class="text-[12.5px] text-zinc-400 mt-1.5">Active readers matching your filters</div>
              </div>

              <div class="grid grid-cols-2 gap-y-5 gap-x-4 pt-6 border-t border-white/10 tnum">
                <div>
                  <div class="text-[11.5px] text-zinc-400">Est. Daily Impr.</div>
                  <div id="hp-impr" class="text-xl font-medium mt-1">&mdash;</div>
                </div>
                <div>
                  <div class="text-[11.5px] text-zinc-400">Est. Daily Clicks</div>
                  <div id="hp-clicks" class="text-xl font-medium mt-1 text-blue-400">&mdash;</div>
                </div>
                <div>
                  <div class="text-[11.5px] text-zinc-400">Suggested CPC</div>
                  <div id="hp-cpc" class="text-[14px] font-medium mt-1">&mdash;</div>
                </div>
                <div>
                  <div class="text-[11.5px] text-zinc-400">Audience Fit</div>
                  <div id="hp-prec" class="text-[14px] font-medium mt-1">&mdash;</div>
                </div>
              </div>
            </div>

            <div class="relative z-10 mt-8 pt-6 border-t border-white/10">
              <a href="<?php echo $isLoggedIn ? 'create-ad' : 'login'; ?>" class="w-full h-[46px] rounded-full bg-white text-ink hover:bg-brand-blue hover:text-white text-[13px] font-medium flex items-center justify-center gap-2 transition-colors">
                <span>Build With This Audience</span>
                <ion-icon name="arrow-forward" class="text-[15px]"></ion-icon>
              </a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         03 / TWO FORMATS, ZERO CLUTTER (INTERACTIVE PREVIEW)
         ======================================================================= -->
    <section id="formats" class="bg-white border-b border-ink/15">
      <div class="max-w-7xl mx-auto px-5 sm:px-10 py-20 sm:py-28">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
          <div class="lg:col-span-5 space-y-6">
            <div>
              <div class="text-[12px] font-medium text-brand-blue mb-3">03 &mdash; Ad Formats</div>
              <h2 class="text-3xl sm:text-5xl font-light tracking-tight leading-[1.08] text-ink">
                Two disciplined formats. <span class="font-serif italic">Nothing else.</span>
              </h2>
            </div>
            <p class="text-[15px] text-zinc-600 leading-relaxed">
              No flashing sidebars, no pop-under traps. Every campaign runs in clean, editorial-grade layouts designed to respect the reader and earn genuine clicks.
            </p>

            <!-- Format Switcher -->
            <div class="flex items-center gap-2 pt-2">
              <button type="button" id="fmt-btn-story" onclick="switchFormat('story')" class="px-4 py-2 rounded-full text-[13px] font-medium bg-ink text-white border border-ink transition-colors cursor-pointer">
                Story Ad
              </button>
              <button type="button" id="fmt-btn-interstitial" onclick="switchFormat('interstitial')" class="px-4 py-2 rounded-full text-[13px] font-medium bg-white text-zinc-600 border border-ink/15 hover:border-ink transition-colors cursor-pointer">
                Interstitial (Post-Load)
              </button>
            </div>

            <div id="fmt-desc-story" class="pt-4 border-t border-ink/10 space-y-2 text-[13.5px] text-zinc-600">
              <div class="font-medium text-ink">Native Story Ad</div>
              <p>Renders inside Tidings (web &amp; email), SocialGem App feeds, and partner article streams with your headline, story excerpt, cover media, and clear call to action.</p>
            </div>
            <div id="fmt-desc-interstitial" class="hidden pt-4 border-t border-ink/10 space-y-2 text-[13.5px] text-zinc-600">
              <div class="font-medium text-ink">Post-Load Interstitial</div>
              <p>Appears calmly after a page finishes loading on partner websites and between reading sessions, with an instant close control and full-bleed editorial framing.</p>
            </div>
          </div>

          <!-- Live Format Stage -->
          <div class="lg:col-span-7">
            <div class="bg-paper border border-ink/15 rounded-2xl p-6 sm:p-10 min-h-[380px] flex items-center justify-center">
              <!-- Story Ad Preview -->
              <div id="stage-story" class="w-full max-w-[440px] bg-white border border-ink/12 rounded-2xl overflow-hidden">
                <div class="px-5 py-3.5 border-b border-ink/[0.07] flex items-center justify-between">
                  <div class="flex items-center gap-2.5">
                    <div class="w-7 h-7 rounded-full bg-ink text-white text-[11px] font-serif flex items-center justify-center">K</div>
                    <div>
                      <div class="text-[12.5px] font-semibold text-ink leading-tight">Kanso Studio</div>
                      <div class="text-[11px] text-zinc-400">Sponsored Story</div>
                    </div>
                  </div>
                  <span class="text-[11px] text-zinc-400">Tidings</span>
                </div>
                <div class="h-[175px] bg-gradient-to-br from-[#18181B] via-[#27272A] to-[#007AFF]/70 p-6 flex flex-col justify-end text-white">
                  <span class="text-[10.5px] uppercase tracking-[0.18em] text-white/70">Design Journal</span>
                  <div class="font-serif text-xl sm:text-2xl leading-snug mt-1">Build calmer software for people who read.</div>
                </div>
                <div class="p-5 flex items-center justify-between gap-4">
                  <p class="text-[12.5px] text-zinc-600 leading-relaxed">A field guide to typography, pacing, and humane digital products.</p>
                  <span class="sg-btn sg-btn-primary sg-btn-sm flex-shrink-0">Read More</span>
                </div>
              </div>

              <!-- Interstitial Preview -->
              <div id="stage-interstitial" class="hidden w-full max-w-[440px] bg-ink text-white rounded-2xl p-6 sm:p-8 relative overflow-hidden">
                <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.09]"></div>
                <div class="relative z-10 flex items-center justify-between text-[11px] text-zinc-400 mb-8">
                  <span>Sponsored &middot; Post-Load</span>
                  <span class="w-7 h-7 rounded-full border border-white/20 flex items-center justify-center text-white text-xs">&times;</span>
                </div>
                <div class="relative z-10 space-y-3 mb-8">
                  <div class="text-[11.5px] text-blue-400 font-medium">Kanso Studio</div>
                  <h4 class="font-serif text-2xl sm:text-3xl leading-tight">Write without distraction. Publish everywhere.</h4>
                  <p class="text-[13.5px] text-zinc-300 leading-relaxed">Try our minimal editorial workspace free for 30 days &mdash; built for independent writers and teams.</p>
                </div>
                <div class="relative z-10 flex items-center justify-between pt-5 border-t border-white/10">
                  <span class="text-[12px] text-zinc-400">kanso.studio</span>
                  <span class="px-5 py-2.5 rounded-full bg-white text-ink text-[12.5px] font-medium">Explore Workspace &rarr;</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         04 / CREATORS & PUBLISHERS (DEDICATED SPLIT: OPEN JOURNALS vs WEBSITES)
         ======================================================================= -->
    <section id="monetize" class="bg-paper border-b border-ink/15">
      <div class="max-w-7xl mx-auto px-5 sm:px-10 py-20 sm:py-28">
        <div class="max-w-2xl mb-14">
          <div class="text-[12px] font-medium text-brand-blue mb-3">04 &mdash; Earn With SocialGem</div>
          <h2 class="text-3xl sm:text-5xl font-light tracking-tight leading-[1.08] text-ink">
            Built for writers and <span class="font-serif italic">independent</span> publishers.
          </h2>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 border-t border-ink/15">
          <!-- Open Journals Column -->
          <div class="py-10 lg:pr-12 border-b lg:border-b-0 lg:border-r border-ink/15 flex flex-col justify-between gap-8">
            <div class="flex flex-col sm:flex-row gap-6 items-start">
              <!-- Tactile 3D Hardcover Book Visual -->
              <div class="w-[88px] flex-shrink-0">
                <div class="sg-book-3d">
                  <div class="sg-pages-right"></div>
                  <div class="sg-pages-bottom"></div>
                  <div class="sg-book-cover" style="background: linear-gradient(155deg, #1E293B 0%, #0F172A 100%);">
                    <div class="sg-spine"></div>
                    <div class="relative z-10 text-[9px] uppercase tracking-wider text-blue-300">Open</div>
                    <div class="relative z-10 font-serif text-[13px] font-semibold leading-tight">Notes from Lagos</div>
                  </div>
                </div>
              </div>
              <div>
                <div class="text-[12px] text-zinc-500 font-medium mb-1">For SocialGem Creators</div>
                <h3 class="font-serif text-2xl sm:text-3xl text-ink">Open Journals</h3>
                <p class="text-[14px] text-zinc-600 mt-3 leading-relaxed">
                  Once your Open Journal reaches <strong>50 active followers</strong>, turn on monetization in one click. You earn on every completed story read, scaled by story category and reader location.
                </p>
              </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 pt-6 border-t border-ink/10">
              <div class="text-[12.5px] text-zinc-500">50+ followers &middot; Paid per completed read &middot; Net-30</div>
              <a href="<?php echo $isLoggedIn ? 'journals' : 'login'; ?>" class="text-[13px] font-medium text-ink hover:text-brand-blue transition-colors">
                Open Journals Studio &rarr;
              </a>
            </div>
          </div>

          <!-- Website Publishers Column -->
          <div class="py-10 lg:pl-12 flex flex-col justify-between gap-8">
            <div>
              <div class="text-[12px] text-zinc-500 font-medium mb-1">For Independent Websites</div>
              <h3 class="font-serif text-2xl sm:text-3xl text-ink">Website Publishers</h3>
              <p class="text-[14px] text-zinc-600 mt-3 leading-relaxed">
                Submit your blog, magazine, or publication for review. Paste one Auto Ads script into your <code class="font-mono text-xs">&lt;head&gt;</code> &mdash; SocialGem handles Story Ad placement and post-load Interstitials automatically while you keep <strong>65% of every click</strong>.
              </p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 pt-6 border-t border-ink/10">
              <div class="text-[12.5px] text-zinc-500">65% CPC share &middot; $50 minimum &middot; Bank, Payoneer, Wise</div>
              <a href="<?php echo $isLoggedIn ? 'publishers' : 'login'; ?>" class="text-[13px] font-medium text-ink hover:text-brand-blue transition-colors">
                Website Publisher Portal &rarr;
              </a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         05 / INVERTED DARK CLOSING STAGE
         ======================================================================= -->
    <section class="bg-ink text-white relative overflow-hidden">
      <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.07]"></div>
      <div class="relative z-10 max-w-7xl mx-auto px-5 sm:px-10 py-20 sm:py-28 flex flex-col lg:flex-row lg:items-end justify-between gap-10">
        <div class="max-w-2xl">
          <div class="text-[12px] text-blue-400 font-medium mb-3">Transparent CPC &amp; CPM &middot; Built for Real Readers</div>
          <h2 class="text-3xl sm:text-5xl font-light tracking-tight leading-[1.08]">
            Put your work in front of people who actually <span class="font-serif italic">read.</span>
          </h2>
          <p class="text-[14.5px] text-zinc-400 mt-4 max-w-lg">
            Sign in with your existing SocialGem account. Redeem <code class="text-white font-mono text-xs">WELCOME25</code> for $25 starter ad credit on your first campaign.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
          <a href="<?php echo $isLoggedIn ? 'create-ad' : 'login'; ?>" class="sg-btn bg-white text-ink hover:bg-brand-blue hover:text-white h-[48px] px-7 text-[13.5px]">
            <span>Start Advertising</span>
            <ion-icon name="arrow-forward" class="text-[15px]"></ion-icon>
          </a>
          <a href="<?php echo $isLoggedIn ? 'journals' : 'login'; ?>" class="sg-btn bg-transparent text-white border border-white/25 hover:border-white h-[48px] px-6 text-[13.5px]">
            <span>Monetize Content</span>
          </a>
        </div>
      </div>
    </section>

  </main>

  <!-- Minimal Editorial Footer -->
  <footer class="bg-white border-t border-ink/10 relative z-10">
    <div class="max-w-7xl mx-auto px-5 sm:px-10 py-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
      <div class="flex items-center gap-2.5">
        <img src="https://socialgem.org/logo.jpg" alt="SocialGem" class="w-6 h-6 rounded-full object-cover ring-1 ring-ink/15">
        <span class="text-[14px] font-semibold text-ink">Ads</span>
        <span class="text-[12px] text-zinc-400 ml-2">&copy; <?php echo date('Y'); ?> SocialGem</span>
      </div>

      <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-[12.5px] text-zinc-500">
        <a href="help" class="hover:text-ink transition-colors">Help Center</a>
        <a href="policies" class="hover:text-ink transition-colors">Ad Policies</a>
        <a href="terms" class="hover:text-ink transition-colors">Terms</a>
        <a href="dmca" class="hover:text-ink transition-colors">DMCA</a>
        <a href="developers" class="hover:text-ink transition-colors">Developers</a>
        <a href="status" class="hover:text-ink transition-colors">Status</a>
      </div>
    </div>
  </footer>

  <script>
    document.documentElement.classList.add('sg-js');
    const reveals = document.querySelectorAll('.sg-reveal');
    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((entries) => {
        entries.forEach(e => { if (e.isIntersecting) { e.target.classList.add('sg-visible'); io.unobserve(e.target); } });
      }, { threshold: 0.08 });
      reveals.forEach(el => io.observe(el));
    } else {
      reveals.forEach(el => el.classList.add('sg-visible'));
    }

    function switchFormat(fmt) {
      const isStory = fmt === 'story';
      document.getElementById('stage-story').classList.toggle('hidden', !isStory);
      document.getElementById('stage-interstitial').classList.toggle('hidden', isStory);
      document.getElementById('fmt-desc-story').classList.toggle('hidden', !isStory);
      document.getElementById('fmt-desc-interstitial').classList.toggle('hidden', isStory);

      document.getElementById('fmt-btn-story').className = isStory
        ? 'px-4 py-2 rounded-full text-[13px] font-medium bg-ink text-white border border-ink transition-colors cursor-pointer'
        : 'px-4 py-2 rounded-full text-[13px] font-medium bg-white text-zinc-600 border border-ink/15 hover:border-ink transition-colors cursor-pointer';
      document.getElementById('fmt-btn-interstitial').className = !isStory
        ? 'px-4 py-2 rounded-full text-[13px] font-medium bg-ink text-white border border-ink transition-colors cursor-pointer'
        : 'px-4 py-2 rounded-full text-[13px] font-medium bg-white text-zinc-600 border border-ink/15 hover:border-ink transition-colors cursor-pointer';
    }

    const selectedInterestIds = new Set();
    let estTimer = null;

    function toggleHpInterest(btn) {
      const id = Number(btn.getAttribute('data-id'));
      if (selectedInterestIds.has(id)) {
        selectedInterestIds.delete(id);
        btn.classList.remove('bg-ink', 'text-white', 'border-ink');
        btn.classList.add('bg-paper', 'text-ink', 'border-ink/15');
      } else {
        selectedInterestIds.add(id);
        btn.classList.remove('bg-paper', 'text-ink', 'border-ink/15');
        btn.classList.add('bg-ink', 'text-white', 'border-ink');
      }
      runHpEstimate();
    }

    function debouncedHpEstimate() {
      clearTimeout(estTimer);
      estTimer = setTimeout(runHpEstimate, 260);
    }

    async function runHpEstimate() {
      const mood = document.getElementById('hp-mood').value;
      const budget = Number(document.getElementById('hp-budget').value || 25);
      const prompt = document.getElementById('hp-prompt').value.trim();

      try {
        const res = await fetch('api/estimate.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            interest_ids: Array.from(selectedInterestIds),
            moods: mood ? [mood] : [],
            daily_budget_usd: budget,
            semantic_prompt: prompt
          })
        });
        const data = await res.json();
        if (!data || !data.success) return;

        document.getElementById('hp-reach').innerText = Number(data.estimated_reach || 0).toLocaleString();
        document.getElementById('hp-impr').innerText = Number(data.est_daily_impressions_min || 0).toLocaleString() + '–' + Number(data.est_daily_impressions_max || 0).toLocaleString();
        document.getElementById('hp-clicks').innerText = Number(data.est_daily_clicks_min || 0).toLocaleString() + '–' + Number(data.est_daily_clicks_max || 0).toLocaleString();
        document.getElementById('hp-cpc').innerText = '$' + Number(data.suggested_cpc_usd || 0.15).toFixed(2);
        document.getElementById('hp-prec').innerText = data.audience_health === 'narrow' ? 'Focused' : (data.audience_health === 'broad' ? 'Broad' : 'High');
        const hEl = document.getElementById('hp-health');
        hEl.innerText = data.audience_health ? (data.audience_health.charAt(0).toUpperCase() + data.audience_health.slice(1)) : 'Balanced';
      } catch (e) {}
    }

    document.addEventListener('DOMContentLoaded', runHpEstimate);
  </script>
</body>
</html>
