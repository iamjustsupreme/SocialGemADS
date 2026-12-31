<?php
/**
 * SocialGem Ads Platform — Compelling Storyline Front Homepage
 * Matches SocialGem's exact Swiss Editorial visual DNA.
 */

require_once __DIR__ . '/includes/auth.php';

$currentAccount = SGAuth::currentAccount();
$isLoggedIn = $currentAccount !== null;
$isAdmin = SGAuth::isAdmin($currentAccount);

// Pull live network stats & interests cleanly (with safe fallbacks before DB import)
$networkStats = [
    'stories'   => 2882,
    'journals'  => 171,
    'vectors'   => 508,
    'interests' => 12,
];
$interests = [];
$conn = SGDB::tryConn();
if ($conn) {
    $r1 = @$conn->query("SELECT COUNT(*) c FROM notes WHERE is_open=1 AND is_secret=0");
    if ($r1) $networkStats['stories'] = (int)($r1->fetch_assoc()['c'] ?? $networkStats['stories']);
    $r2 = @$conn->query("SELECT COUNT(*) c FROM folders WHERE is_open=1");
    if ($r2) $networkStats['journals'] = (int)($r2->fetch_assoc()['c'] ?? $networkStats['journals']);
    $r3 = @$conn->query("SELECT COUNT(*) c FROM user_preference_vectors");
    if ($r3) $networkStats['vectors'] = (int)($r3->fetch_assoc()['c'] ?? $networkStats['vectors']);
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
  <title>SocialGem Ads &mdash; Reach Readers Who Already Care</title>
  <meta name="description" content="Advertise natively inside SocialGem, The Social Journal. Precision 768-dim semantic targeting, mood & soundtrack context, geo-radius reach, and transparent auction billing.">
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100;200;300;400;500;600;700;800;900&family=Pacifico&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,400;1,600&display=swap" rel="stylesheet">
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
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-paper text-ink selection:bg-ink selection:text-paper overflow-x-hidden">

  <!-- Fixed Architectural Dot Matrix -->
  <div class="pointer-events-none fixed inset-0 z-0 dot-canvas-light opacity-[0.09]" aria-hidden="true"></div>

  <!-- Right-Edge Vertical Stamp -->
  <a href="<?php echo $isLoggedIn ? 'create-ad.php' : 'login.php'; ?>" class="hidden lg:flex fixed right-0 top-1/2 -translate-y-1/2 z-40 items-center group">
    <div class="bg-ink text-paper py-6 px-3 text-[10.5px] font-bold tracking-[0.24em] uppercase transition-colors duration-300 group-hover:bg-brand-blue">
      <span class="block rotate-180 [writing-mode:vertical-rl]">SOCIALGEM ADS</span>
    </div>
  </a>

  <!-- Minimal Swiss Header -->
  <header class="fixed top-0 inset-x-0 z-50 h-[72px] bg-paper/85 backdrop-blur-md border-b border-ink/10">
    <div class="max-w-7xl mx-auto h-full px-6 sm:px-10 flex items-center justify-between gap-4">
      <a href="index.php" class="flex items-center gap-2.5">
        <img src="https://socialgem.org/logo.jpg" alt="SocialGem" class="w-8 h-8 rounded-full object-cover ring-1 ring-ink/20">
        <span class="text-[15px] font-semibold tracking-tight text-ink">SocialGem</span>
        <span class="text-[10px] font-mono uppercase tracking-[0.2em] text-brand-blue px-2 py-0.5 rounded-full border border-brand-blue/25 bg-blue-50/70">Ads</span>
      </a>

      <nav class="hidden md:flex items-center gap-7 text-xs font-semibold uppercase tracking-[0.14em] text-stone-600">
        <a href="#story" class="hover:text-ink transition-colors">The Story</a>
        <a href="#estimator" class="hover:text-ink transition-colors">Estimator</a>
        <a href="#targeting" class="hover:text-ink transition-colors">Targeting</a>
        <a href="#formats" class="hover:text-ink transition-colors">Formats</a>
        <a href="#auction" class="hover:text-ink transition-colors">Pricing</a>
      </nav>

      <div class="flex items-center gap-2.5">
        <?php if ($isLoggedIn): ?>
          <?php if ($isAdmin): ?>
            <a href="admin/index.php" class="sg-btn sg-btn-outline sg-btn-sm hidden sm:inline-flex">Admin</a>
          <?php endif; ?>
          <a href="dashboard.php" class="sg-btn sg-btn-primary sg-btn-sm">Dashboard</a>
        <?php else: ?>
          <a href="login.php" class="text-xs font-semibold uppercase tracking-[0.14em] text-stone-700 hover:text-ink px-3 py-2">Sign In</a>
          <a href="login.php" class="sg-btn sg-btn-primary sg-btn-sm">Start Campaign</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="relative z-10 pt-[72px]">

    <!-- =======================================================================
         HERO: MONUMENTAL SWISS EDITORIAL POSTER LOCKUP
         ======================================================================= -->
    <section class="relative pt-16 sm:pt-24 pb-16 sm:pb-24 px-6 sm:px-10 border-b border-ink/15">
      <div class="max-w-7xl mx-auto">

        <div class="flex flex-col gap-2 sm:gap-1 md:items-center w-full">
          <!-- Row 1 -->
          <div class="md:flex gap-6 items-center sg-reveal">
            <p class="text-xs text-stone-500 md:text-sm text-start md:text-right leading-5 max-w-[230px] mb-3 md:mb-0">
              Your audience isn&rsquo;t scrolling past memes. They&rsquo;re reading stories that matter.
            </p>
            <h1 class="text-6xl sm:text-7xl md:text-8xl xl:text-[9rem] font-light leading-none tracking-wider select-none">
              REACH
            </h1>
          </div>

          <!-- Row 2 -->
          <div class="md:flex gap-6 items-center sg-reveal" style="transition-delay:0.08s;">
            <div class="text-6xl sm:text-7xl md:text-8xl xl:text-[9rem] flex items-center font-light leading-none tracking-wider select-none">
              <span>READ</span>
              <img src="https://socialgem.org/logo.jpg" alt="O" class="w-11 h-11 sm:w-16 sm:h-16 md:w-20 md:h-20 xl:w-28 xl:h-28 rounded-full object-cover mx-1 sm:mx-2 ring-1 ring-ink/20 flex-shrink-0">
              <span>RS</span>
            </div>
            <p class="text-xs text-stone-500 md:text-sm pt-2 md:pt-6 leading-5 max-w-[240px]">
              Smart audience matching. Real reader interests. Across Tidings, SocialGem App &amp; Partner Sites.
            </p>
          </div>

          <!-- Row 3 -->
          <div class="md:flex gap-6 items-center sg-reveal" style="transition-delay:0.16s;">
            <div class="text-6xl sm:text-7xl md:text-8xl xl:text-[9rem] flex flex-wrap items-center font-light leading-none tracking-wider select-none">
              <span>WHO</span>
              <span class="inline-flex items-center mx-2 sm:mx-3" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-11 h-11 sm:w-16 sm:h-16 md:w-20 md:h-20 xl:w-28 xl:h-28" viewBox="0 0 24 24" fill="#007AFF">
                  <path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5" />
                </svg>
              </span>
              <span>CARE</span>
            </div>
          </div>
        </div>

        <!-- Signature Hairline + Wordmark -->
        <div class="mt-10 sm:mt-14 md:flex justify-end items-center gap-5 sg-reveal" style="transition-delay:0.22s;">
          <div class="h-px w-full my-3 md:my-6 bg-ink/15"></div>
          <div class="text-[11px] whitespace-nowrap tracking-[0.18em] text-stone-500 uppercase">
            Use code <span class="text-ink font-bold">WELCOME25</span> for $25 starter credit
          </div>
          <div class="flex items-baseline gap-2.5 flex-shrink-0">
            <span class="text-2xl md:text-4xl font-thin tracking-wider text-ink">SOCIALGEM</span>
            <span class="text-3xl md:text-5xl font-cursive text-brand-blue">ads</span>
          </div>
        </div>

        <!-- Hero Actions + Live Network Pulse -->
        <div class="mt-12 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center sg-reveal" style="transition-delay:0.26s;">
          <div class="lg:col-span-7 flex flex-wrap items-center gap-3.5">
            <a href="<?php echo $isLoggedIn ? 'create-ad.php' : 'login.php'; ?>" class="sg-btn sg-btn-primary h-[54px] px-8 text-[13px]">
              <span>Launch a Campaign</span>
              <ion-icon name="arrow-forward" class="text-[16px]"></ion-icon>
            </a>
            <a href="#estimator" class="sg-btn sg-btn-outline h-[54px] px-7 text-[13px]">
              <ion-icon name="analytics-outline" class="text-[17px] text-brand-blue"></ion-icon>
              <span>Estimate Your Audience</span>
            </a>
          </div>

          <div class="lg:col-span-5 grid grid-cols-3 gap-4 border-t lg:border-t-0 lg:border-l border-ink/15 pt-6 lg:pt-0 lg:pl-8">
            <div>
              <div class="text-2xl sm:text-3xl font-light tracking-tight text-ink"><?php echo SGDB::fmtCompact($networkStats['stories']); ?>+</div>
              <div class="text-[10px] font-mono uppercase tracking-[0.18em] text-stone-500 mt-1">Open Stories</div>
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-light tracking-tight text-ink"><?php echo SGDB::fmtCompact($networkStats['journals']); ?>+</div>
              <div class="text-[10px] font-mono uppercase tracking-[0.18em] text-stone-500 mt-1">Live Journals</div>
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-light tracking-tight text-brand-blue">65%</div>
              <div class="text-[10px] font-mono uppercase tracking-[0.18em] text-stone-500 mt-1">Publisher Share</div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         ACT 01: THE STORYLINE — WHY SOCIALGEM ADS WORK
         ======================================================================= -->
    <section id="story" class="py-24 sm:py-32 px-6 sm:px-10 bg-white border-b border-ink/15">
      <div class="max-w-7xl mx-auto">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-start">
          <div class="lg:col-span-4 sg-reveal">
            <div class="text-xs font-mono uppercase tracking-[0.24em] text-stone-400 mb-4">01 / The Story</div>
            <h2 class="text-4xl sm:text-5xl font-light tracking-tight leading-[1.06] text-ink">
              The internet is <span class="font-serif italic text-stone-500">loud.</span><br>
              Attention moved to quiet places.
            </h2>
          </div>

          <div class="lg:col-span-8 space-y-10 sg-reveal">
            <p class="font-serif text-xl sm:text-2xl text-ink leading-relaxed">
              Every day, people open SocialGem to write what they&rsquo;re actually feeling, log the music they&rsquo;re listening to, follow serialized journals, and reflect on where they&rsquo;re going next. It isn&rsquo;t a dopamine slot machine &mdash; it&rsquo;s high-intent reading.
            </p>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 pt-8 border-t border-ink/12">
              <div>
                <div class="text-xs font-mono text-brand-blue mb-2">CHAPTER I</div>
                <h3 class="text-base font-semibold text-ink mb-2">Interruption is dead.</h3>
                <p class="text-sm text-stone-600 leading-relaxed">Pop-ups and flashing banners get skipped in 0.4 seconds. Readers on SocialGem stay to finish stories.</p>
              </div>
              <div>
                <div class="text-xs font-mono text-brand-blue mb-2">CHAPTER II</div>
                <h3 class="text-base font-semibold text-ink mb-2">Context beats cookies.</h3>
                <p class="text-sm text-stone-600 leading-relaxed">Match your message to real 768-dimension taste vectors, live moods, soundtracks, travel logs, and locations.</p>
              </div>
              <div>
                <div class="text-xs font-mono text-brand-blue mb-2">CHAPTER III</div>
                <h3 class="text-base font-semibold text-ink mb-2">Native earns trust.</h3>
                <p class="text-sm text-stone-600 leading-relaxed">Your campaign arrives as a calm, clearly labeled Sponsored Story &mdash; respecting the editorial rhythm readers love.</p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         ACT 02: INTERACTIVE LIVE AUDIENCE ESTIMATOR
         ======================================================================= -->
    <section id="estimator" class="py-24 sm:py-32 px-6 sm:px-10 bg-paper border-b border-ink/15">
      <div class="max-w-7xl mx-auto">
        <div class="max-w-2xl mb-12 sg-reveal">
          <div class="text-xs font-mono uppercase tracking-[0.24em] text-stone-400 mb-3">02 / Live Reach Engine</div>
          <h2 class="text-4xl sm:text-6xl font-light tracking-tight text-ink">
            See your audience <span class="font-serif italic text-stone-500">before</span> you spend.
          </h2>
          <p class="mt-4 text-sm sm:text-base text-stone-600 leading-relaxed">
            Our estimator queries live SocialGem interest affinities, vector preference profiles, and contextual mood signals in real time.
          </p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch sg-reveal">
          <!-- Controls -->
          <div class="lg:col-span-7 sg-card p-6 sm:p-8 space-y-6">
            <div>
              <label class="sg-label">Select Reader Interests</label>
              <div class="flex flex-wrap gap-2 mt-2" id="hp-interests">
                <?php foreach ($interests as $i): ?>
                  <button type="button" data-id="<?php echo (int)$i['id']; ?>" onclick="toggleHpInterest(this)"
                    class="hp-interest-chip px-3.5 py-2 rounded-full text-xs font-medium border border-ink/15 bg-paper hover:border-ink transition-all cursor-pointer">
                    <span><?php echo SGDB::e($i['icon']); ?></span>
                    <span class="ml-1"><?php echo SGDB::e($i['title']); ?></span>
                  </button>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
              <div>
                <label class="sg-label" for="hp-mood">Contextual Mood</label>
                <select id="hp-mood" onchange="runHpEstimate()" class="sg-select">
                  <option value="">Any reader mood</option>
                  <option value="inspired">Inspired</option>
                  <option value="focused">Focused</option>
                  <option value="grateful">Grateful</option>
                  <option value="reflective">Reflective</option>
                  <option value="adventurous">Adventurous</option>
                  <option value="motivated">Motivated</option>
                </select>
              </div>
              <div>
                <label class="sg-label" for="hp-budget">Daily Budget: <span id="hp-budget-val" class="text-ink">$25/day</span></label>
                <input id="hp-budget" type="range" min="5" max="250" step="5" value="25" oninput="document.getElementById('hp-budget-val').innerText='$'+this.value+'/day'; runHpEstimate();" class="w-full accent-[#007AFF] mt-3">
              </div>
            </div>

            <div>
              <label class="sg-label" for="hp-prompt">Describe Your Ideal Audience</label>
              <input id="hp-prompt" type="text" placeholder="e.g., founders building creative apps, travelers, and daily readers..." oninput="debouncedHpEstimate()" class="sg-input">
            </div>
          </div>

          <!-- Live Result Panel -->
          <div class="lg:col-span-5 bg-ink text-white rounded-[24px] p-6 sm:p-8 flex flex-col justify-between relative overflow-hidden">
            <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.07]"></div>
            <div class="relative z-10 space-y-6">
              <div class="flex items-center justify-between">
                <span class="text-[10.5px] font-mono uppercase tracking-[0.22em] text-neutral-400">Estimated Reach</span>
                <span id="hp-health" class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-brand-blue/20 text-blue-300 border border-blue-400/30">Balanced</span>
              </div>

              <div>
                <div id="hp-reach" class="text-5xl sm:text-6xl font-light tracking-tight">0</div>
                <div class="text-xs text-neutral-400 mt-1">Addressable SocialGem readers</div>
              </div>

              <div class="grid grid-cols-2 gap-4 pt-5 border-t border-white/10">
                <div>
                  <div class="text-[10px] font-mono uppercase tracking-[0.18em] text-neutral-400">Est. Daily Impr.</div>
                  <div id="hp-impr" class="text-xl font-semibold mt-1">—</div>
                </div>
                <div>
                  <div class="text-[10px] font-mono uppercase tracking-[0.18em] text-neutral-400">Est. Daily Clicks</div>
                  <div id="hp-clicks" class="text-xl font-semibold mt-1 text-blue-400">—</div>
                </div>
                <div>
                  <div class="text-[10px] font-mono uppercase tracking-[0.18em] text-neutral-400">Suggested CPC</div>
                  <div id="hp-cpc" class="text-sm font-medium mt-1">—</div>
                </div>
                <div>
                  <div class="text-[10px] font-mono uppercase tracking-[0.18em] text-neutral-400">Match Precision</div>
                  <div id="hp-prec" class="text-sm font-medium mt-1">—</div>
                </div>
              </div>
            </div>

            <div class="relative z-10 mt-8">
              <a href="<?php echo $isLoggedIn ? 'create-ad.php' : 'login.php'; ?>" class="w-full h-[50px] rounded-full bg-white text-ink hover:bg-brand-blue hover:text-white text-xs font-bold uppercase tracking-[0.14em] flex items-center justify-center gap-2 transition-colors">
                <span>Build With This Audience</span>
                <ion-icon name="arrow-forward" class="text-[15px]"></ion-icon>
              </a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         ACT 03: FOUR PRECISION TARGETING LAYERS
         ======================================================================= -->
    <section id="targeting" class="py-24 sm:py-32 px-6 sm:px-10 bg-white border-b border-ink/15">
      <div class="max-w-7xl mx-auto">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-14 sg-reveal">
          <div>
            <div class="text-xs font-mono uppercase tracking-[0.24em] text-stone-400 mb-3">03 / Targeting Architecture</div>
            <h2 class="text-4xl sm:text-6xl font-light tracking-tight text-ink">Four signals. Zero guesswork.</h2>
          </div>
          <p class="text-sm text-stone-600 max-w-sm">Every auction scores relevance across four independent layers before ranking by quality-adjusted eCPM.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5 sg-reveal">
          <div class="sg-card p-6 space-y-4">
            <div class="w-11 h-11 rounded-2xl bg-blue-50 text-brand-blue flex items-center justify-center">
              <ion-icon name="sparkles-outline" class="text-[22px]"></ion-icon>
            </div>
            <div class="text-[10.5px] font-mono uppercase tracking-[0.18em] text-stone-400">Placement Reach</div>
            <h3 class="text-lg font-semibold text-ink">Tidings, App &amp; Web</h3>
            <p class="text-sm text-stone-600 leading-relaxed">Run automatically on Tidings, inside the SocialGem App, and across vetted partner websites in our Publisher Network.</p>
          </div>
          <div class="sg-card p-6 space-y-4">
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 text-emerald-700 flex items-center justify-center">
              <ion-icon name="compass-outline" class="text-[22px]"></ion-icon>
            </div>
            <div class="text-[10.5px] font-mono uppercase tracking-[0.18em] text-stone-400">Reader Intent</div>
            <h3 class="text-lg font-semibold text-ink">Interest Targeting</h3>
            <p class="text-sm text-stone-600 leading-relaxed">Reach people by their chosen interests and the topics they actively read, like, and engage with every day.</p>
          </div>
          <div class="sg-card p-6 space-y-4">
            <div class="w-11 h-11 rounded-2xl bg-amber-50 text-amber-700 flex items-center justify-center">
              <ion-icon name="document-text-outline" class="text-[22px]"></ion-icon>
            </div>
            <div class="text-[10.5px] font-mono uppercase tracking-[0.18em] text-stone-400">Live Context</div>
            <h3 class="text-lg font-semibold text-ink">Page &amp; Mood Context</h3>
            <p class="text-sm text-stone-600 leading-relaxed">We analyze each page&rsquo;s content and reader mood before serving so your Story Ad or Interstitial always feels relevant.</p>
          </div>
          <div class="sg-card p-6 space-y-4">
            <div class="w-11 h-11 rounded-2xl bg-zinc-100 text-ink flex items-center justify-center">
              <ion-icon name="location-outline" class="text-[22px]"></ion-icon>
            </div>
            <div class="text-[10.5px] font-mono uppercase tracking-[0.18em] text-stone-400">Precision Geo</div>
            <h3 class="text-lg font-semibold text-ink">Country &amp; Region</h3>
            <p class="text-sm text-stone-600 leading-relaxed">Target visitors by real location with built-in fraud shielding that blocks bots and protects every dollar you spend.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         ACT 04: NATIVE AD FORMAT SHOWCASE
         ======================================================================= -->
    <section id="formats" class="py-24 sm:py-32 px-6 sm:px-10 bg-paper border-b border-ink/15">
      <div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
        <div class="lg:col-span-5 space-y-5 sg-reveal">
          <div class="text-xs font-mono uppercase tracking-[0.24em] text-stone-400">04 / Native Formats</div>
          <h2 class="text-4xl sm:text-5xl font-light tracking-tight text-ink leading-tight">
            Looks like a story.<br><span class="font-serif italic text-stone-500">Performs like an engine.</span>
          </h2>
          <p class="text-sm sm:text-base text-stone-600 leading-relaxed">
            Every SocialGem ad blends cleanly into the reading experience with clear <strong>Sponsored</strong> labeling, frequency capping, and one-tap reader controls.
          </p>
          <ul class="space-y-2.5 text-sm text-stone-700 pt-2">
            <li class="flex items-center gap-2.5"><ion-icon name="checkmark-circle" class="text-brand-blue text-[18px]"></ion-icon><span><strong>Story Ad</strong> — Native editorial card inside Tidings, App &amp; partner sites</span></li>
            <li class="flex items-center gap-2.5"><ion-icon name="checkmark-circle" class="text-brand-blue text-[18px]"></ion-icon><span><strong>Interstitial Ad</strong> — High-impact card shown cleanly after page load</span></li>
          </ul>
        </div>

        <div class="lg:col-span-7 flex justify-center sg-reveal">
          <article class="w-full max-w-[440px] bg-white rounded-[26px] p-6 border border-ink/15 shadow-[0_24px_60px_-24px_rgba(20,19,18,0.18)]">
            <div class="flex items-center justify-between gap-3 pb-4 mb-4 border-b border-ink/[0.08]">
              <div class="flex items-center gap-3">
                <div class="sg-mini-book">
                  <div class="p-right"></div>
                  <div class="p-cover" style="background:#007AFF;">N</div>
                </div>
                <div>
                  <div class="text-[13.5px] font-semibold text-ink">Northstar Press</div>
                  <div class="text-[11px] font-mono text-stone-500">@northstar &bull; <span class="text-brand-blue font-semibold">Sponsored</span></div>
                </div>
              </div>
              <span class="px-2.5 py-1 rounded-full text-[10px] font-semibold bg-paper border border-ink/10 text-stone-500">94% Match</span>
            </div>

            <h3 class="font-serif text-[22px] font-bold text-ink leading-snug mb-2.5">
              A slower kind of notebook for people who think in chapters.
            </h3>

            <div class="flex flex-wrap gap-1.5 mb-3">
              <span class="inline-flex items-center gap-1 bg-paper border border-ink/10 text-ink px-2.5 py-0.5 rounded-full text-[11px] font-medium">✨ Inspired</span>
              <span class="inline-flex items-center gap-1 bg-paper border border-ink/10 text-ink px-2.5 py-0.5 rounded-full text-[11px] font-medium">Creative Writing</span>
            </div>

            <p class="text-[13.5px] text-stone-600 leading-relaxed mb-5">
              Numbered archival pages, fountain-pen friendly paper, and a quiet promise: zero notifications inside. Crafted for daily writers.
            </p>

            <div class="flex items-center justify-between gap-3 pt-4 border-t border-ink/[0.08]">
              <span class="text-[11px] font-mono text-stone-400">northstarpress.co</span>
              <span class="inline-flex items-center gap-1.5 bg-ink text-white px-5 py-2.5 rounded-full text-xs font-semibold uppercase tracking-[0.12em]">
                <span>Explore Edition</span>
                <ion-icon name="arrow-up-outline" class="rotate-45 text-sm"></ion-icon>
              </span>
            </div>
          </article>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         ACT 05: TRANSPARENT AUCTION & PRICING
         ======================================================================= -->
    <section id="auction" class="py-24 sm:py-32 px-6 sm:px-10 bg-white border-b border-ink/15">
      <div class="max-w-7xl mx-auto">
        <div class="text-center max-w-2xl mx-auto mb-14 sg-reveal">
          <div class="text-xs font-mono uppercase tracking-[0.24em] text-stone-400 mb-3">05 / Fair Auction</div>
          <h2 class="text-4xl sm:text-5xl font-light tracking-tight text-ink">Pay for real attention. Never bot bursts.</h2>
          <p class="mt-4 text-sm text-stone-600">Built-in self-click blocking, duplicate window suppression, and atomic ledger billing keep every cent accountable.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 sg-reveal">
          <div class="sg-card p-7 space-y-3">
            <div class="text-xs font-mono uppercase tracking-[0.18em] text-stone-400">CPC &bull; Traffic</div>
            <div class="text-4xl font-light text-ink">From <?php echo SGDB::fmtMoney(SGDB::setting('min_cpc_usd', 0.08)); ?></div>
            <p class="text-sm text-stone-600 leading-relaxed">Pay only when a verified human reader clicks your Story Ad or Interstitial. Bots and duplicate clicks are automatically blocked.</p>
          </div>
          <div class="sg-card p-7 space-y-3 border-ink bg-paper">
            <div class="text-xs font-mono uppercase tracking-[0.18em] text-brand-blue">CPM &bull; Awareness</div>
            <div class="text-4xl font-light text-ink">From <?php echo SGDB::fmtMoney(SGDB::setting('min_cpm_usd', 1.20)); ?></div>
            <p class="text-sm text-stone-600 leading-relaxed">Smoothly paced visibility across Tidings, SocialGem App, and vetted Publisher Network sites with Paystack (NG) &amp; Stripe billing.</p>
          </div>
          <div class="sg-card p-7 space-y-3">
            <div class="text-xs font-mono uppercase tracking-[0.18em] text-emerald-700">Publishers &bull; Net-30</div>
            <div class="text-4xl font-light text-ink">Earn <?php echo (int)SGDB::setting('publisher_rev_share_pct', 65); ?>% CPC</div>
            <p class="text-sm text-stone-600 leading-relaxed">Own a website? Monetize with Story Ads and post-load Interstitials. Get paid per valid click with a $50 minimum payout.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- =======================================================================
         INVERTED DARK CLOSING STAGE
         ======================================================================= -->
    <section class="relative bg-ink text-white py-24 sm:py-32 px-6 sm:px-10 overflow-hidden">
      <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.08]"></div>
      <div class="relative z-10 max-w-4xl mx-auto text-center sg-reveal">
        <div class="text-xs font-mono uppercase tracking-[0.26em] text-brand-blue mb-5">06 / Ready When You Are</div>
        <h2 class="text-5xl sm:text-7xl font-light tracking-tight leading-[1.02]">
          Put your story in<br>
          <span class="font-cursive font-normal text-4xl sm:text-6xl inline-block mt-2">the right journal.</span>
        </h2>
        <p class="mt-6 text-base text-neutral-400 max-w-lg mx-auto leading-relaxed">
          Sign in with your existing SocialGem account in seconds. Claim <strong class="text-white">$25 starter credit</strong> with code <span class="font-mono text-blue-400">WELCOME25</span>.
        </p>
        <div class="mt-10 flex flex-wrap items-center justify-center gap-3.5">
          <a href="<?php echo $isLoggedIn ? 'create-ad.php' : 'login.php'; ?>" class="h-[54px] px-9 rounded-full bg-white text-ink hover:bg-brand-blue hover:text-white text-xs font-bold uppercase tracking-[0.16em] inline-flex items-center gap-2 transition-colors">
            <span>Launch Your First Ad</span>
            <ion-icon name="arrow-forward" class="text-[16px]"></ion-icon>
          </a>
          <a href="dashboard.php" class="h-[54px] px-7 rounded-full border border-white/25 text-white hover:bg-white/10 text-xs font-semibold uppercase tracking-[0.16em] inline-flex items-center gap-2 transition-colors">
            <span>Open Ad Manager</span>
          </a>
        </div>
      </div>
    </section>

  </main>

  <footer class="bg-ink text-neutral-400 border-t border-white/10 px-6 sm:px-10 py-8">
    <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-4 text-xs">
      <div class="flex items-center gap-2.5">
        <img src="https://socialgem.org/logo.jpg" alt="" class="w-6 h-6 rounded-full">
        <span>&copy; <?php echo date('Y'); ?> SocialGem Ads Network</span>
      </div>
      <div class="flex items-center gap-6">
        <a href="https://socialgem.net" class="hover:text-white">SocialGem.net</a>
        <a href="help" class="hover:text-white">Help Center</a>
        <a href="policies" class="hover:text-white">Policies</a>
        <a href="terms" class="hover:text-white">Terms</a>
        <a href="login" class="hover:text-white">Advertiser Login</a>
      </div>
    </div>
  </footer>

  <script src="assets/js/app.js"></script>
  <script>
    const selectedHpInterests = new Set();
    let hpTimer = null;

    function toggleHpInterest(btn) {
      const id = btn.getAttribute('data-id');
      if (selectedHpInterests.has(id)) {
        selectedHpInterests.delete(id);
        btn.className = 'hp-interest-chip px-3.5 py-2 rounded-full text-xs font-medium border border-ink/15 bg-paper hover:border-ink transition-all cursor-pointer';
      } else {
        selectedHpInterests.add(id);
        btn.className = 'hp-interest-chip px-3.5 py-2 rounded-full text-xs font-semibold border border-ink bg-ink text-white transition-all cursor-pointer';
      }
      runHpEstimate();
    }

    function debouncedHpEstimate() {
      clearTimeout(hpTimer);
      hpTimer = setTimeout(runHpEstimate, 380);
    }

    async function runHpEstimate() {
      const payload = {
        interest_ids: Array.from(selectedHpInterests).map(Number),
        moods: document.getElementById('hp-mood').value ? [document.getElementById('hp-mood').value] : [],
        daily_budget_usd: Number(document.getElementById('hp-budget').value || 25),
        semantic_prompt: document.getElementById('hp-prompt').value.trim(),
        placements: ['feed_native'],
      };
      const res = await SGAds.api('api/estimate.php', { method: 'POST', body: payload });
      if (!res.ok || !res.data.estimate) return;
      const e = res.data.estimate;
      document.getElementById('hp-reach').innerText = SGAds.fmtCompact(e.estimated_reach);
      document.getElementById('hp-health').innerText = e.audience_health;
      document.getElementById('hp-impr').innerText = SGAds.fmtCompact(e.estimated_daily_impressions);
      document.getElementById('hp-clicks').innerText = SGAds.fmtCompact(e.estimated_daily_clicks);
      document.getElementById('hp-cpc').innerText = `$${e.suggested_cpc_range[0]} – $${e.suggested_cpc_range[1]}`;
      document.getElementById('hp-prec').innerText = `${e.precision_score}% match score`;
    }

    document.addEventListener('DOMContentLoaded', runHpEstimate);
  </script>
</body>
</html>
