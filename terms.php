<?php
/**
 * SocialGem Ads Platform — Terms of Service (SEO Ready)
 * Clean URL: /terms
 */
require_once __DIR__ . '/includes/db.php';
$minPayout = (float)SGDB::setting('publisher_min_payout_usd', 50.0);
$netDays   = (int)SGDB::setting('publisher_net_days', 30);
$revShare  = (int)SGDB::setting('publisher_rev_share_pct', 65);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Terms of Service &mdash; SocialGem Ads</title>
  <meta name="description" content="Terms of Service governing advertisers, website publishers, and Open Journal creators on the SocialGem Ads Network.">
  <meta name="robots" content="index, follow">
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-paper text-ink">
  <header class="border-b border-ink/10 bg-white/90 backdrop-blur-md sticky top-0 z-30">
    <div class="max-w-4xl mx-auto px-6 h-[68px] flex items-center justify-between">
      <a href="index" class="flex items-center gap-2.5 font-semibold text-sm">
        <img src="https://socialgem.org/logo.jpg" class="w-7 h-7 rounded-full ring-1 ring-ink/15" alt="SocialGem">
        <span>SocialGem Ads</span>
      </a>
      <div class="flex items-center gap-3">
        <a href="help" class="text-xs font-semibold text-stone-600 hover:text-ink">Help Center</a>
        <a href="policies" class="text-xs font-semibold text-stone-600 hover:text-ink">Policies</a>
        <a href="dashboard" class="sg-btn sg-btn-primary sg-btn-sm">Dashboard</a>
      </div>
    </div>
  </header>

  <main class="max-w-4xl mx-auto px-6 py-12 sm:py-16 space-y-8">
    <div>
      <div class="text-xs font-mono uppercase tracking-[0.22em] text-brand-blue mb-2">Legal Agreement &middot; Effective <?php echo date('F Y'); ?></div>
      <h1 class="font-serif text-4xl sm:text-5xl font-bold tracking-tight">Terms of Service</h1>
      <p class="text-sm text-stone-500 mt-3">By creating a campaign, monetizing a website, or enrolling an Open Journal on SocialGem Ads, you agree to these terms.</p>
    </div>

    <div class="space-y-5 text-sm text-stone-600 leading-relaxed">
      <section class="sg-card p-6 sm:p-8 space-y-2.5">
        <h2 class="font-serif text-xl font-bold text-ink">1. Account Eligibility &amp; Single Sign-On</h2>
        <p>Access to SocialGem Ads requires a valid SocialGem account. You are responsible for all activity, campaigns, team member seats, and API keys associated with your account. We reserve the right to suspend accounts that violate our <a href="policies" class="text-brand-blue underline">Advertising &amp; Publisher Policies</a>.</p>
      </section>

      <section class="sg-card p-6 sm:p-8 space-y-2.5">
        <h2 class="font-serif text-xl font-bold text-ink">2. Advertiser Billing, Currency Lock &amp; Auctions</h2>
        <p>Campaigns are prepaid from your SocialGem Ads wallet via Stripe or Paystack. Advertisers located in Nigeria select either NGN or USD upon onboarding; once locked, currency cannot be self-changed. Billing is strictly CPC (per verified click) or CPM (per 1,000 impressions) using Generalized Second-Price clearing. Tidings is always included as a core placement.</p>
      </section>

      <section class="sg-card p-6 sm:p-8 space-y-2.5">
        <h2 class="font-serif text-xl font-bold text-ink">3. Publisher Websites &amp; Open Journal Monetization</h2>
        <p>Approved website publishers earn <strong><?php echo $revShare; ?>%</strong> of verified CPC revenue on Story Ads and post-load Interstitials. Creators with Open Journals reaching 50+ active followers earn per verified completed story read based on category value and reader location. Earnings mature on <strong>Net-<?php echo $netDays; ?></strong> terms with a <strong>$<?php echo number_format($minPayout, 2); ?> USD</strong> minimum payout threshold.</p>
      </section>

      <section class="sg-card p-6 sm:p-8 space-y-2.5">
        <h2 class="font-serif text-xl font-bold text-ink">4. Anti-Fraud, Automated Restrictions &amp; Forfeiture</h2>
        <p>Any attempt to generate invalid clicks, bot traffic, self-clicks, incentivized clicks, read-farming, or multi-account payout rings will trigger automated Fraud Shield blocks and immediate account or site restriction. Earnings derived from invalid traffic are forfeited and refunded to affected advertisers.</p>
      </section>

      <section class="sg-card p-6 sm:p-8 space-y-2.5">
        <h2 class="font-serif text-xl font-bold text-ink">5. Disputes, Appeals &amp; Contact</h2>
        <p>If you believe an ad rejection, site decision, or fraud flag was made in error, submit an appeal via our <a href="support" class="text-brand-blue underline">Support &amp; Appeals Portal</a> or email <a href="mailto:ads@socialgem.net" class="text-brand-blue underline">ads@socialgem.net</a>.</p>
      </section>
    </div>
  </main>
</body>
</html>
