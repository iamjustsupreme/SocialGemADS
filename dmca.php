<?php
/**
 * SocialGem Ads Platform — DMCA & Trademark Takedown Portal (/dmca)
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/FraudGuard.php';

$submitted = false;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string)($_POST['reporter_name'] ?? ''));
    $email = trim((string)($_POST['reporter_email'] ?? ''));
    $company = trim((string)($_POST['company_name'] ?? ''));
    $type = in_array($_POST['report_type'] ?? '', ['dmca','trademark','counterfeit','impersonation'], true) ? $_POST['report_type'] : 'dmca';
    $target = trim((string)($_POST['target_ad_ref'] ?? ''));
    $evUrl = trim((string)($_POST['evidence_url'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $target === '' || $desc === '') {
        $error = 'Please fill in your name, valid email, target ad/URL, and description.';
    } else {
        $conn = SGDB::tryConn();
        if ($conn && SGDB::tableExists('ad_dmca_reports')) {
            $st = $conn->prepare("INSERT INTO ad_dmca_reports (reporter_name, reporter_email, company_name, report_type, target_ad_ref, evidence_url, description) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $st->bind_param('sssssss', $name, $email, $company, $type, $target, $evUrl, $desc);
            $st->execute();
            $st->close();
            FraudGuard::notifyAdmins($conn, 'New DMCA / Trademark Report', "{$name} ({$type}) reported {$target}.", 'admin/index.php?tab=dmca');
            $submitted = true;
        } else {
            $error = 'Service temporarily unavailable.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>DMCA &amp; Trademark Takedown &mdash; SocialGem Ads</title>
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-paper text-ink min-h-screen">
  <header class="border-b border-ink/10 bg-white/90 sticky top-0 z-30">
    <div class="max-w-3xl mx-auto px-6 h-[64px] flex items-center justify-between">
      <a href="./" class="font-semibold text-[15px] flex items-center gap-2.5"><img src="https://socialgem.org/logo.jpg" class="w-7 h-7 rounded-full ring-1 ring-ink/15" alt="SocialGem">Ads</a>
      <a href="policies" class="text-xs font-semibold text-stone-600 hover:text-ink">Policies</a>
    </div>
  </header>
  <main class="max-w-2xl mx-auto px-6 py-12">
    <div class="text-xs font-mono uppercase tracking-[0.2em] text-brand-blue mb-2">Brand Protection</div>
    <h1 class="font-serif text-3xl sm:text-4xl font-bold">DMCA &amp; Trademark Takedown</h1>
    <p class="text-sm text-stone-500 mt-2 mb-8">Report copyright infringement, trademark misuse, counterfeit offers, or impersonating ads on SocialGem Ads.</p>

    <?php if ($submitted): ?>
      <div class="sg-card p-8 bg-emerald-50 border-emerald-200 text-emerald-900 space-y-2">
        <h2 class="font-semibold text-lg">Report Received</h2>
        <p class="text-sm">Our Trust &amp; Legal team has been alerted and will review your takedown notice within 24 hours.</p>
      </div>
    <?php else: ?>
      <?php if ($error): ?><div class="sg-card p-4 mb-5 bg-red-50 border-red-200 text-red-800 text-xs font-semibold"><?php echo SGDB::e($error); ?></div><?php endif; ?>
      <form method="post" class="sg-card p-6 sm:p-8 space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div><label class="sg-label">Your Full Name</label><input name="reporter_name" type="text" required class="sg-input"></div>
          <div><label class="sg-label">Contact Email</label><input name="reporter_email" type="email" required class="sg-input"></div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div><label class="sg-label">Company / Rights Holder</label><input name="company_name" type="text" class="sg-input"></div>
          <div><label class="sg-label">Violation Type</label>
            <select name="report_type" class="sg-select">
              <option value="dmca">DMCA Copyright Infringement</option>
              <option value="trademark">Trademark Misuse</option>
              <option value="counterfeit">Counterfeit Product</option>
              <option value="impersonation">Brand Impersonation</option>
            </select>
          </div>
        </div>
        <div><label class="sg-label">Target Ad ID, Headline, or Destination URL</label><input name="target_ad_ref" type="text" required placeholder="e.g., Creative #42 or https://..." class="sg-input"></div>
        <div><label class="sg-label">Official Rights / Proof URL (Optional)</label><input name="evidence_url" type="url" placeholder="https://..." class="sg-input"></div>
        <div><label class="sg-label">Detailed Description</label><textarea name="description" rows="4" required class="sg-textarea"></textarea></div>
        <button type="submit" class="sg-btn sg-btn-primary w-full">Submit Takedown Notice</button>
      </form>
    <?php endif; ?>
  </main>
</body>
</html>
