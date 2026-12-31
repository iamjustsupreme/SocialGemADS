<?php
/**
 * SocialGem Ads Platform — Public Developer Portal & API Key Manager (/developers)
 */
require_once __DIR__ . '/includes/auth.php';

$account = SGAuth::currentAccount();
$conn = SGDB::tryConn();
$newPlainKey = '';
$keys = [];

if ($account && $conn && SGDB::tableExists('ad_api_keys')) {
    $aid = (int)$account['id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && SGAuth::verifyCsrf($_POST['csrf_token'] ?? '')) {
        if (($_POST['op'] ?? '') === 'create') {
            $name = trim((string)($_POST['name'] ?? 'Agency API Key'));
            $plain = 'sg_live_' . bin2hex(random_bytes(20));
            $prefix = substr($plain, 0, 14) . '...';
            $hash = hash('sha256', $plain);
            $st = $conn->prepare("INSERT INTO ad_api_keys (account_id, name, key_prefix, key_hash) VALUES (?, ?, ?, ?)");
            $st->bind_param('isss', $aid, $name, $prefix, $hash);
            $st->execute();
            $st->close();
            $newPlainKey = $plain;
        } elseif (($_POST['op'] ?? '') === 'revoke') {
            $kid = (int)($_POST['key_id'] ?? 0);
            $conn->query("UPDATE ad_api_keys SET is_active = 0 WHERE id = $kid AND account_id = $aid");
        }
    }
    $keys = $conn->query("SELECT * FROM ad_api_keys WHERE account_id = $aid ORDER BY id DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC);
}
$csrf = SGAuth::csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Developer API &amp; Docs &mdash; SocialGem Ads</title>
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-paper text-ink min-h-screen">
  <header class="border-b border-ink/10 bg-white/90 sticky top-0 z-30">
    <div class="max-w-5xl mx-auto px-6 h-[64px] flex items-center justify-between">
      <a href="./" class="font-semibold text-[15px] flex items-center gap-2.5"><img src="https://socialgem.org/logo.jpg" class="w-7 h-7 rounded-full ring-1 ring-ink/15" alt="SocialGem"><span>Ads</span><span class="text-[11px] font-normal text-zinc-400">/ API v1</span></a>
      <a href="dashboard" class="sg-btn sg-btn-primary sg-btn-sm">Dashboard</a>
    </div>
  </header>
  <main class="max-w-5xl mx-auto px-6 py-12 space-y-8">
    <div>
      <div class="text-xs font-mono uppercase tracking-[0.2em] text-brand-blue mb-2">REST API v1</div>
      <h1 class="font-serif text-4xl font-bold">Build on SocialGem Ads</h1>
      <p class="text-sm text-stone-500 mt-2">Automate campaign reporting, wallet monitoring, and pause/resume workflows with Bearer API keys.</p>
    </div>

    <?php if ($newPlainKey): ?>
      <div class="sg-card p-5 bg-emerald-50 border-emerald-200 space-y-2">
        <div class="text-xs font-bold uppercase text-emerald-800">Copy your new API key now — it will only be shown once:</div>
        <pre class="bg-ink text-green-300 p-3 rounded-xl text-xs overflow-x-auto"><?php echo SGDB::e($newPlainKey); ?></pre>
      </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
      <div class="lg:col-span-5 sg-card p-6 space-y-4">
        <h2 class="text-base font-semibold">Your API Keys</h2>
        <?php if (!$account): ?>
          <p class="text-xs text-stone-500">Sign in to generate and manage API keys.</p>
          <a href="login?next=developers" class="sg-btn sg-btn-primary sg-btn-sm">Sign In</a>
        <?php else: ?>
          <form method="post" class="flex gap-2">
            <input type="hidden" name="csrf_token" value="<?php echo SGDB::e($csrf); ?>">
            <input type="hidden" name="op" value="create">
            <input name="name" type="text" required placeholder="Key name (e.g. Agency Sync)" class="sg-input flex-1">
            <button type="submit" class="sg-btn sg-btn-primary sg-btn-sm">Create</button>
          </form>
          <div class="divide-y divide-ink/[0.07]">
            <?php foreach ($keys as $k): ?>
              <div class="py-3 flex items-center justify-between gap-2 text-xs">
                <div><div class="font-semibold"><?php echo SGDB::e($k['name']); ?></div><div class="font-mono text-[11px] text-stone-500"><?php echo SGDB::e($k['key_prefix']); ?> &middot; <?php echo (int)$k['requests_count']; ?> reqs</div></div>
                <?php if ($k['is_active']): ?>
                  <form method="post"><input type="hidden" name="csrf_token" value="<?php echo SGDB::e($csrf); ?>"><input type="hidden" name="op" value="revoke"><input type="hidden" name="key_id" value="<?php echo (int)$k['id']; ?>"><button class="text-red-600 font-semibold cursor-pointer">Revoke</button></form>
                <?php else: ?><span class="text-stone-400">Revoked</span><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="lg:col-span-7 sg-card p-6 space-y-4">
        <h2 class="text-base font-semibold">Quick Reference</h2>
        <div class="space-y-3 text-xs">
          <div><div class="font-semibold mb-1">1. List Campaigns</div><pre class="bg-ink text-green-300 p-3.5 rounded-xl overflow-x-auto">curl -H "Authorization: Bearer sg_live_YOUR_KEY" \
  "https://ads.socialgem.net/api/v1.php?resource=campaigns"</pre></div>
          <div><div class="font-semibold mb-1">2. Pull 30-Day Analytics</div><pre class="bg-ink text-green-300 p-3.5 rounded-xl overflow-x-auto">curl -H "Authorization: Bearer sg_live_YOUR_KEY" \
  "https://ads.socialgem.net/api/v1.php?resource=analytics&amp;days=30"</pre></div>
          <div><div class="font-semibold mb-1">3. Pause / Resume a Campaign</div><pre class="bg-ink text-green-300 p-3.5 rounded-xl overflow-x-auto">curl -X POST -H "Authorization: Bearer sg_live_YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"campaign_id": 12}' \
  "https://ads.socialgem.net/api/v1.php?resource=campaigns&amp;action=pause"</pre></div>
        </div>
      </div>
    </div>
  </main>
</body>
</html>
