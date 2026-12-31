<?php
/**
 * SocialGem Ads Platform — Public Advertising & Publisher Policies
 * Clean URL: /policies
 */
require_once __DIR__ . '/includes/db.php';
$minPayout = (float)SGDB::setting('publisher_min_payout_usd', 50.0);
$netDays = (int)SGDB::setting('publisher_net_days', 30);
$minFollowers = (int)SGDB::setting('journal_min_followers', 50);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Advertising &amp; Publisher Policies &mdash; SocialGem Ads</title>
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-paper text-ink">
  <header class="border-b border-ink/10 bg-white/90 backdrop-blur-md sticky top-0 z-30">
    <div class="max-w-4xl mx-auto px-6 h-[68px] flex items-center justify-between">
      <a href="index" class="flex items-center gap-2.5 font-semibold text-sm">
        <img src="https://socialgem.org/logo.jpg" class="w-7 h-7 rounded-full ring-1 ring-ink/15" alt="">
        <span>SocialGem Ads</span>
      </a>
      <a href="dashboard" class="sg-btn sg-btn-primary sg-btn-sm">Dashboard</a>
    </div>
  </header>

  <main class="max-w-4xl mx-auto px-6 py-12 sm:py-16 space-y-10">
    <div>
      <div class="text-xs font-mono uppercase tracking-[0.22em] text-brand-blue mb-2">Network Standards</div>
      <h1 class="font-serif text-4xl sm:text-5xl font-bold tracking-tight">Advertising &amp; Publisher Policies</h1>
      <p class="text-sm text-stone-500 mt-3">Clear rules that keep SocialGem trustworthy for readers, effective for advertisers, and fair for publishers.</p>
    </div>

    <div class="space-y-6">
      <section class="sg-card p-6 sm:p-8 space-y-3">
        <h2 class="font-serif text-2xl font-bold">1. Prohibited Content &amp; Creative Standards</h2>
        <p class="text-sm text-stone-600 leading-relaxed">All Story Ads and Interstitials are reviewed before serving. We do not allow misleading financial schemes, adult/explicit material, malware or deceptive downloads, counterfeit goods, hate speech, or broken destination URLs. Ads must accurately represent the landing page.</p>
      </section>

      <section class="sg-card p-6 sm:p-8 space-y-3">
        <h2 class="font-serif text-2xl font-bold">2. Click Fraud &amp; Real-Traffic Policy</h2>
        <p class="text-sm text-stone-600 leading-relaxed">Only genuine human engagement is billable or payable. Self-clicks, incentivized clicking, automated bots, headless browsers, or artificially inflated CTRs are automatically blocked. Accounts or publisher sites that cross our risk threshold are automatically restricted and escalated to our trust team, forfeiting fraudulent earnings.</p>
      </section>

      <section class="sg-card p-6 sm:p-8 space-y-3">
        <h2 class="font-serif text-2xl font-bold">3. Publisher Websites &amp; Open Journals</h2>
        <p class="text-sm text-stone-600 leading-relaxed">Websites must publish original, policy-compliant content, pass domain ownership verification (meta tag or <code>ads.txt</code>), and receive admin approval. Open Journals on SocialGem become eligible for read-based monetization once they reach <strong><?php echo $minFollowers; ?> active followers</strong>. Valid completed reads are credited based on story category value and reader location.</p>
      </section>

      <section class="sg-card p-6 sm:p-8 space-y-3">
        <h2 class="font-serif text-2xl font-bold">4. Billing, Currency Lock &amp; Net-<?php echo $netDays; ?> Payouts</h2>
        <p class="text-sm text-stone-600 leading-relaxed">Advertisers fund their wallets via Stripe or Paystack. Nigeria advertisers select NGN or USD once upon onboarding; this currency selection is permanently locked. Publisher earnings mature on <strong>Net-<?php echo $netDays; ?></strong> terms with a minimum payout threshold of <strong>$<?php echo number_format($minPayout, 2); ?> USD</strong>. Unused advertiser wallet credit may be refunded upon verified request to <a href="mailto:ads@socialgem.net" class="text-brand-blue underline">ads@socialgem.net</a>.</p>
      </section>
    </div>
  </main>
</body>
</html>
