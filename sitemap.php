<?php
/**
 * SocialGem Ads Platform — Dynamic SEO Sitemap (served at /sitemap.xml)
 */
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/xml; charset=utf-8');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'ads.socialgem.net';
$base = "{$scheme}://{$host}" . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$today = gmdate('Y-m-d');

$staticUrls = [
    ['loc' => $base . '/',           'prio' => '1.0', 'freq' => 'daily'],
    ['loc' => $base . '/help',       'prio' => '0.9', 'freq' => 'weekly'],
    ['loc' => $base . '/policies',   'prio' => '0.7', 'freq' => 'monthly'],
    ['loc' => $base . '/terms',      'prio' => '0.7', 'freq' => 'monthly'],
    ['loc' => $base . '/developers', 'prio' => '0.8', 'freq' => 'weekly'],
    ['loc' => $base . '/status',     'prio' => '0.6', 'freq' => 'daily'],
    ['loc' => $base . '/dmca',       'prio' => '0.5', 'freq' => 'monthly'],
];

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($staticUrls as $u) {
    echo "  <url><loc>" . htmlspecialchars($u['loc'], ENT_XML1) . "</loc><lastmod>{$today}</lastmod><changefreq>{$u['freq']}</changefreq><priority>{$u['prio']}</priority></url>\n";
}

$conn = SGDB::tryConn();
if ($conn && SGDB::tableExists('ad_help_articles')) {
    $res = @$conn->query("SELECT slug, updated_at FROM ad_help_articles WHERE is_published = 1 ORDER BY display_order ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $loc = $base . '/help?slug=' . rawurlencode($r['slug']);
            $mod = substr((string)$r['updated_at'], 0, 10) ?: $today;
            echo "  <url><loc>" . htmlspecialchars($loc, ENT_XML1) . "</loc><lastmod>{$mod}</lastmod><changefreq>weekly</changefreq><priority>0.8</priority></url>\n";
        }
    }
}
echo '</urlset>';
