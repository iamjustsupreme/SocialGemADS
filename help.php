<?php
/**
 * SocialGem Ads Platform — SEO-Optimized Help Center & Knowledge Base
 * Clean URLs: /help  and  /help?slug=article-slug
 * Includes JSON-LD FAQPage & Article structured data, live search, and category browsing.
 */
require_once __DIR__ . '/includes/db.php';

$conn = SGDB::tryConn();
$slug = trim((string)($_GET['slug'] ?? ''));
$catFilter = trim((string)($_GET['category'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));

$article = null;
$articles = [];
$categories = [];

if ($conn && SGDB::tableExists('ad_help_articles')) {
    if ($slug !== '') {
        $st = $conn->prepare("SELECT * FROM ad_help_articles WHERE slug = ? AND is_published = 1 LIMIT 1");
        $st->bind_param('s', $slug);
        $st->execute();
        $article = $st->get_result()->fetch_assoc();
        $st->close();
        if ($article) {
            @$conn->query("UPDATE ad_help_articles SET views = views + 1 WHERE id = " . (int)$article['id']);
        }
    }

    $cRes = @$conn->query("SELECT category, COUNT(*) AS cnt FROM ad_help_articles WHERE is_published = 1 GROUP BY category ORDER BY MIN(display_order) ASC");
    if ($cRes) $categories = $cRes->fetch_all(MYSQLI_ASSOC);

    $where = "is_published = 1";
    if ($catFilter !== '') $where .= " AND category = '" . $conn->real_escape_string($catFilter) . "'";
    if ($q !== '') {
        $safeQ = $conn->real_escape_string($q);
        $where .= " AND (title LIKE '%$safeQ%' OR summary LIKE '%$safeQ%' OR body_html LIKE '%$safeQ%')";
    }
    $aRes = @$conn->query("SELECT id, slug, category, title, meta_description, summary, reading_minutes, views, updated_at FROM ad_help_articles WHERE $where ORDER BY display_order ASC, id ASC");
    if ($aRes) $articles = $aRes->fetch_all(MYSQLI_ASSOC);
}

$pageTitle = $article ? ($article['title'] . ' — SocialGem Ads Help') : 'Help Center & Guides — SocialGem Ads';
$pageDesc  = $article ? $article['meta_description'] : 'Complete guides for SocialGem Ads advertisers, Tidings newsletter ads, Publisher Network websites, Open Journal monetization (50+ followers), Stripe/Paystack billing, and Fraud Shield.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo SGDB::e($pageTitle); ?></title>
  <meta name="description" content="<?php echo SGDB::e($pageDesc); ?>">
  <meta name="robots" content="index, follow, max-snippet:-1, max-image-preview:large">
  <meta property="og:title" content="<?php echo SGDB::e($pageTitle); ?>">
  <meta property="og:description" content="<?php echo SGDB::e($pageDesc); ?>">
  <meta property="og:type" content="<?php echo $article ? 'article' : 'website'; ?>">
  <meta property="og:image" content="https://socialgem.org/logo.jpg">
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,400&display=swap" rel="stylesheet">
  <script type="module" src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.esm.js"></script>
  <link rel="stylesheet" href="assets/css/app.css">
  <style>
    .help-prose h2 { font-family: 'Playfair Display', Georgia, serif; font-size: 1.45rem; font-weight: 700; margin: 1.75rem 0 0.65rem; color: #141312; }
    .help-prose p { margin: 0.75rem 0; line-height: 1.75; color: #3F3F46; font-size: 0.95rem; }
    .help-prose ul { margin: 0.75rem 0; padding-left: 1.25rem; list-style: disc; color: #3F3F46; font-size: 0.95rem; }
    .help-prose li { margin: 0.35rem 0; line-height: 1.65; }
    .help-prose code { background: #F4F3EF; padding: 2px 6px; border-radius: 6px; font-size: 0.84rem; color: #141312; }
  </style>
  <?php if ($article): ?>
  <script type="application/ld+json">
  <?php echo json_encode([
      '@context' => 'https://schema.org',
      '@type'    => 'Article',
      'headline' => $article['title'],
      'description' => $article['meta_description'],
      'publisher' => ['@type' => 'Organization', 'name' => 'SocialGem Ads'],
      'dateModified' => $article['updated_at'],
  ], JSON_UNESCAPED_SLASHES); ?>
  </script>
  <?php elseif (!empty($articles)): ?>
  <script type="application/ld+json">
  <?php echo json_encode([
      '@context'   => 'https://schema.org',
      '@type'      => 'FAQPage',
      'mainEntity' => array_map(fn($a) => [
          '@type' => 'Question',
          'name'  => $a['title'],
          'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a['summary']],
      ], array_slice($articles, 0, 8)),
  ], JSON_UNESCAPED_SLASHES); ?>
  </script>
  <?php endif; ?>
</head>
<body class="bg-paper text-ink min-h-screen flex flex-col">
  <header class="border-b border-ink/10 bg-white/90 backdrop-blur-md sticky top-0 z-30">
    <div class="max-w-6xl mx-auto px-5 sm:px-8 h-[68px] flex items-center justify-between gap-4">
      <a href="index" class="flex items-center gap-2.5 font-semibold text-sm">
        <img src="https://socialgem.org/logo.jpg" class="w-7 h-7 rounded-full ring-1 ring-ink/15" alt="SocialGem">
        <span>SocialGem Ads</span>
        <span class="text-[10px] font-mono uppercase tracking-widest text-brand-blue">Help</span>
      </a>
      <div class="flex items-center gap-3">
        <a href="policies" class="hidden sm:inline text-xs font-semibold text-stone-600 hover:text-ink">Policies</a>
        <a href="terms" class="hidden sm:inline text-xs font-semibold text-stone-600 hover:text-ink">Terms</a>
        <a href="support" class="sg-btn sg-btn-outline sg-btn-sm">Support</a>
        <a href="dashboard" class="sg-btn sg-btn-primary sg-btn-sm">Dashboard</a>
      </div>
    </div>
  </header>

  <main class="flex-1 max-w-6xl w-full mx-auto px-5 sm:px-8 py-10 sm:py-14">
    <?php if ($article): ?>
      <div class="max-w-3xl mx-auto">
        <a href="help" class="inline-flex items-center gap-1.5 text-xs font-semibold text-stone-500 hover:text-ink mb-6">
          <ion-icon name="arrow-back"></ion-icon><span>All Help Articles</span>
        </a>

        <article class="sg-card p-6 sm:p-10">
          <div class="flex flex-wrap items-center gap-2.5 text-xs font-mono text-stone-500 mb-3">
            <span class="sg-badge sg-badge-blue"><?php echo SGDB::e($article['category']); ?></span>
            <span><?php echo (int)$article['reading_minutes']; ?> min read</span>
            <span>&middot;</span>
            <span>Updated <?php echo date('M j, Y', strtotime($article['updated_at'])); ?></span>
          </div>
          <h1 class="font-serif text-3xl sm:text-4xl font-bold text-ink leading-tight"><?php echo SGDB::e($article['title']); ?></h1>
          <p class="text-base text-stone-500 mt-3 pb-6 border-b border-ink/10"><?php echo SGDB::e($article['summary']); ?></p>
          <div class="help-prose mt-6"><?php echo $article['body_html']; ?></div>
        </article>

        <div class="mt-8 sg-card p-6 flex flex-wrap items-center justify-between gap-4">
          <div>
            <div class="font-semibold text-sm">Still have questions?</div>
            <div class="text-xs text-stone-500 mt-0.5">Open a ticket or appeal with our team and get a fast reply.</div>
          </div>
          <a href="support" class="sg-btn sg-btn-primary sg-btn-sm">Contact Support</a>
        </div>
      </div>

    <?php else: ?>
      <!-- Hero Search -->
      <div class="text-center max-w-2xl mx-auto mb-10">
        <div class="text-xs font-mono uppercase tracking-[0.22em] text-brand-blue mb-2">Knowledge Base</div>
        <h1 class="font-serif text-4xl sm:text-5xl font-bold tracking-tight">How can we help?</h1>
        <p class="text-sm text-stone-500 mt-3">Guides for campaigns, Tidings email ads, Open Journal monetization, Publisher websites, Stripe &amp; Paystack billing, and Fraud Shield.</p>
        <form method="get" action="help" class="mt-6 relative max-w-xl mx-auto">
          <ion-icon name="search-outline" class="absolute left-4 top-1/2 -translate-y-1/2 text-stone-400 text-[18px]"></ion-icon>
          <input type="search" name="q" value="<?php echo SGDB::e($q); ?>" placeholder="Search articles (e.g., Paystack, Tidings, Open Journals, Net-30)..." class="sg-input pl-11 pr-24 py-3.5 rounded-full bg-white shadow-sm">
          <button type="submit" class="absolute right-1.5 top-1.5 bottom-1.5 px-5 rounded-full bg-ink text-white text-xs font-semibold uppercase tracking-wider cursor-pointer hover:bg-brand-blue">Search</button>
        </form>
      </div>

      <!-- Category Pills -->
      <div class="sg-tab-strip justify-start sm:justify-center mb-8">
        <a href="help" class="px-4 py-2 rounded-full text-xs font-semibold border <?php echo $catFilter === '' ? 'bg-ink text-white border-ink' : 'bg-white text-stone-600 border-ink/15 hover:border-ink'; ?>">All Topics (<?php echo count($articles); ?>)</a>
        <?php foreach ($categories as $c): ?>
          <a href="help?category=<?php echo urlencode($c['category']); ?>" class="px-4 py-2 rounded-full text-xs font-semibold border <?php echo $catFilter === $c['category'] ? 'bg-ink text-white border-ink' : 'bg-white text-stone-600 border-ink/15 hover:border-ink'; ?>">
            <?php echo SGDB::e($c['category']); ?> (<?php echo (int)$c['cnt']; ?>)
          </a>
        <?php endforeach; ?>
      </div>

      <!-- Articles Grid -->
      <?php if (empty($articles)): ?>
        <div class="sg-card p-12 text-center text-stone-500 text-sm">No articles found. Try another search term or <a href="support" class="text-brand-blue underline font-semibold">contact support</a>.</div>
      <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
          <?php foreach ($articles as $a): ?>
            <a href="help?slug=<?php echo urlencode($a['slug']); ?>" class="sg-card sg-card-hover p-6 flex flex-col justify-between gap-4">
              <div>
                <div class="flex items-center justify-between gap-2 mb-3">
                  <span class="sg-badge sg-badge-blue"><?php echo SGDB::e($a['category']); ?></span>
                  <span class="text-[11px] font-mono text-stone-400"><?php echo (int)$a['reading_minutes']; ?> min</span>
                </div>
                <h2 class="font-serif text-lg font-bold text-ink leading-snug"><?php echo SGDB::e($a['title']); ?></h2>
                <p class="text-xs text-stone-600 mt-2 leading-relaxed line-clamp-3"><?php echo SGDB::e($a['summary']); ?></p>
              </div>
              <div class="text-xs font-semibold text-brand-blue inline-flex items-center gap-1 pt-2 border-t border-ink/[0.06]">
                <span>Read guide</span><ion-icon name="arrow-forward" class="text-[13px]"></ion-icon>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </main>

  <footer class="border-t border-ink/10 py-6 px-6 text-center text-xs text-stone-500">
    &copy; <?php echo date('Y'); ?> SocialGem Ads &middot; <a href="terms" class="hover:text-ink underline">Terms</a> &middot; <a href="policies" class="hover:text-ink underline">Policies</a> &middot; <a href="support" class="hover:text-ink underline">Support</a>
  </footer>
</body>
</html>
