<?php
/**
 * SocialGem Ads Platform — Edit Campaign, Resubmit & A/B Multi-Creative Manager
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$accountId = (int)$account['id'];
$cid = (int)($_GET['id'] ?? 0);

$camp = $conn->query("SELECT * FROM ad_campaigns WHERE id = $cid AND account_id = $accountId LIMIT 1")->fetch_assoc();
if (!$camp) {
    header('Location: campaigns');
    exit();
}
$adSet = $conn->query("SELECT * FROM ad_sets WHERE campaign_id = $cid ORDER BY id DESC LIMIT 1")->fetch_assoc() ?: [];
$creatives = $conn->query("SELECT * FROM ad_creatives WHERE campaign_id = $cid ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
$primary = $creatives[0] ?? [];
$countries = implode(', ', json_decode($adSet['target_countries_json'] ?? '[]', true) ?: []);

sg_render_app_start([
    'title'    => 'Edit Campaign',
    'active'   => 'campaigns',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
  <a href="campaigns" class="inline-flex items-center gap-1.5 text-xs font-semibold text-stone-500 hover:text-ink">
    <ion-icon name="arrow-back"></ion-icon><span>Back to Campaigns</span>
  </a>
  <div class="flex items-center gap-2">
    <span class="sg-badge sg-badge-<?php echo SGDB::e($camp['status']); ?>"><?php echo SGDB::e(str_replace('_', ' ', $camp['status'])); ?></span>
    <button type="button" onclick="duplicateCamp()" class="sg-btn sg-btn-outline sg-btn-sm"><ion-icon name="copy-outline"></ion-icon>Duplicate</button>
  </div>
</div>

<?php if (!empty($primary['review_note']) && in_array($primary['review_status'] ?? '', ['rejected', 'changes_requested'], true)): ?>
  <div class="sg-card p-4 mb-6 bg-amber-50 border-amber-200 text-sm text-amber-900">
    <strong>Reviewer Feedback:</strong> <?php echo SGDB::e($primary['review_note']); ?> &mdash; Update your creative below and click <strong>Save &amp; Resubmit</strong>.
  </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
  <!-- Left: Campaign & Primary Creative Editor -->
  <form id="edit-form" class="lg:col-span-7 sg-card p-6 space-y-5">
    <h2 class="text-base font-semibold border-b border-ink/10 pb-3">Campaign Settings &amp; Primary Creative</h2>
    <div><label class="sg-label">Campaign Name</label><input id="e-name" type="text" required value="<?php echo SGDB::e($camp['name']); ?>" class="sg-input"></div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div><label class="sg-label">Daily Budget ($)</label><input id="e-budget" type="number" step="0.5" min="5" value="<?php echo SGDB::e($camp['daily_budget_usd']); ?>" class="sg-input"></div>
      <div><label class="sg-label">Billing Model</label>
        <select id="e-model" class="sg-select">
          <option value="cpc" <?php echo ($adSet['billing_model'] ?? 'cpc') === 'cpc' ? 'selected' : ''; ?>>CPC (Per Click)</option>
          <option value="cpm" <?php echo ($adSet['billing_model'] ?? '') === 'cpm' ? 'selected' : ''; ?>>CPM (Per 1K Views)</option>
        </select>
      </div>
      <div><label class="sg-label">Max Bid ($)</label><input id="e-bid" type="number" step="0.01" min="0.08" value="<?php echo SGDB::e($adSet['bid_amount_usd'] ?? '0.25'); ?>" class="sg-input"></div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div><label class="sg-label">Target Countries (ISO)</label><input id="e-countries" type="text" value="<?php echo SGDB::e($countries); ?>" placeholder="NG, US, GB" class="sg-input"></div>
      <div><label class="sg-label">Freq. Cap / Reader / Day</label><input id="e-freq" type="number" min="1" max="10" value="<?php echo (int)($adSet['frequency_cap_day'] ?? 3); ?>" class="sg-input"></div>
    </div>

    <?php if (!empty($primary)): ?>
      <div class="pt-3 border-t border-ink/10 space-y-4">
        <div class="text-xs font-mono uppercase tracking-wider text-stone-400">Primary Creative (#<?php echo (int)$primary['id']; ?>)</div>
        <div><label class="sg-label">Headline</label><input id="e-headline" type="text" value="<?php echo SGDB::e($primary['headline']); ?>" class="sg-input"></div>
        <div><label class="sg-label">Ad Copy</label><textarea id="e-body" rows="3" class="sg-textarea"><?php echo SGDB::e($primary['body']); ?></textarea></div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div><label class="sg-label">CTA Text</label><input id="e-cta-t" type="text" value="<?php echo SGDB::e($primary['cta_text']); ?>" class="sg-input"></div>
          <div class="sm:col-span-2"><label class="sg-label">Destination URL</label><input id="e-cta-u" type="url" value="<?php echo SGDB::e($primary['cta_url']); ?>" class="sg-input"></div>
        </div>
        <div><label class="sg-label">Media URL (Optional)</label><input id="e-media" type="url" value="<?php echo SGDB::e($primary['media_url']); ?>" class="sg-input"></div>
      </div>
    <?php endif; ?>

    <div class="flex flex-wrap justify-end gap-2.5 pt-3 border-t border-ink/10">
      <button type="button" onclick="saveEdits(false)" class="sg-btn sg-btn-outline">Save Changes</button>
      <button type="button" onclick="saveEdits(true)" class="sg-btn sg-btn-primary">Save &amp; Resubmit for Review</button>
    </div>
  </form>

  <!-- Right: A/B Multi-Creative Split Testing -->
  <div class="lg:col-span-5 space-y-5">
    <div class="sg-card p-6 space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <h3 class="text-base font-semibold">A/B Creative Variants (<?php echo count($creatives); ?>)</h3>
          <p class="text-xs text-stone-500">Add multiple variants — the auction automatically favors the highest-CTR creative.</p>
        </div>
      </div>

      <div class="space-y-3">
        <?php foreach ($creatives as $idx => $cr):
          $imps = (int)$cr['impressions'];
          $clks = (int)$cr['clicks'];
          $ctr = $imps > 0 ? round(($clks / $imps) * 100, 2) : 0;
        ?>
          <div class="p-4 rounded-2xl bg-paper border border-ink/10 space-y-2">
            <div class="flex items-center justify-between gap-2">
              <span class="text-[11px] font-mono font-bold text-brand-blue">Variant <?php echo chr(65 + $idx); ?> &middot; <?php echo $cr['format'] === 'interstitial' ? 'Interstitial' : 'Story Ad'; ?></span>
              <span class="sg-badge sg-badge-<?php echo SGDB::e($cr['review_status']); ?>"><?php echo SGDB::e($cr['review_status']); ?></span>
            </div>
            <div class="font-semibold text-sm text-ink"><?php echo SGDB::e($cr['headline']); ?></div>
            <div class="text-xs text-stone-500 line-clamp-2"><?php echo SGDB::e($cr['body']); ?></div>
            <div class="flex items-center justify-between pt-2 border-t border-ink/[0.06] text-[11px] font-mono tnum">
              <span><?php echo number_format($imps); ?> impr &middot; <?php echo number_format($clks); ?> clicks &middot; <strong><?php echo $ctr; ?>% CTR</strong></span>
              <div class="flex gap-1.5">
                <button type="button" onclick="toggleVariant(<?php echo (int)$cr['id']; ?>,'<?php echo $cr['status']==='active'?'paused':'active'; ?>')" class="text-xs font-sans font-semibold text-brand-blue hover:underline cursor-pointer"><?php echo $cr['status']==='active'?'Pause':'Enable'; ?></button>
                <?php if (count($creatives) > 1): ?>
                  <button type="button" onclick="deleteVariant(<?php echo (int)$cr['id']; ?>)" class="text-xs font-sans font-semibold text-red-600 hover:underline cursor-pointer">Remove</button>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Add New Variant Form -->
    <form id="variant-form" class="sg-card p-6 space-y-3.5">
      <h3 class="text-sm font-semibold">+ Add A/B Creative Variant</h3>
      <select id="v-format" class="sg-select text-xs"><option value="story_ad">Story Ad</option><option value="interstitial">Interstitial Ad</option></select>
      <input id="v-headline" type="text" required placeholder="Alternative headline to test..." class="sg-input">
      <textarea id="v-body" rows="2" required placeholder="Alternative ad copy..." class="sg-textarea"></textarea>
      <input id="v-url" type="url" required value="<?php echo SGDB::e($primary['cta_url'] ?? ''); ?>" placeholder="https://..." class="sg-input">
      <input id="v-media" type="url" placeholder="Optional image URL..." class="sg-input">
      <button type="submit" class="sg-btn sg-btn-blue w-full">Add Variant to Split Test</button>
    </form>
  </div>
</div>

<?php
$primaryId = (int)($primary['id'] ?? 0);
$extraScripts = "<script>
const CAMP_ID = {$cid};
const PRIMARY_CR_ID = {$primaryId};

async function saveEdits(resubmit) {
  const res = await SGAds.api('api/campaigns.php?action=update', {
    method: 'POST',
    body: {
      campaign_id: CAMP_ID,
      creative_id: PRIMARY_CR_ID,
      resubmit,
      campaign_name: document.getElementById('e-name').value.trim(),
      daily_budget_usd: Number(document.getElementById('e-budget').value),
      billing_model: document.getElementById('e-model').value,
      bid_amount_usd: Number(document.getElementById('e-bid').value),
      frequency_cap_day: Number(document.getElementById('e-freq').value),
      countries: document.getElementById('e-countries').value.split(',').map(s=>s.trim()).filter(Boolean),
      headline: document.getElementById('e-headline')?.value.trim() || '',
      body: document.getElementById('e-body')?.value.trim() || '',
      cta_text: document.getElementById('e-cta-t')?.value.trim() || 'Learn More',
      cta_url: document.getElementById('e-cta-u')?.value.trim() || '',
      media_url: document.getElementById('e-media')?.value.trim() || ''
    }
  });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 600); }
  else SGAds.toast(res.data.error || 'Could not save', 'error');
}

async function duplicateCamp() {
  const res = await SGAds.api('api/campaigns.php?action=duplicate', { method: 'POST', body: { campaign_id: CAMP_ID } });
  if (res.ok) { SGAds.toast('Duplicated as draft!', 'success'); setTimeout(() => location.href = 'edit-campaign?id=' + res.data.campaign_id, 600); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
}

async function toggleVariant(id, status) {
  const res = await SGAds.api('api/campaigns.php?action=toggle_creative', { method: 'POST', body: { creative_id: id, status } });
  if (res.ok) location.reload();
}

async function deleteVariant(id) {
  if (!confirm('Remove this creative variant?')) return;
  const res = await SGAds.api('api/campaigns.php?action=delete_creative', { method: 'POST', body: { creative_id: id } });
  if (res.ok) location.reload();
}

document.getElementById('variant-form').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/campaigns.php?action=add_creative', {
    method: 'POST',
    body: {
      campaign_id: CAMP_ID,
      format: document.getElementById('v-format').value,
      headline: document.getElementById('v-headline').value.trim(),
      body: document.getElementById('v-body').value.trim(),
      cta_url: document.getElementById('v-url').value.trim(),
      media_url: document.getElementById('v-media').value.trim()
    }
  });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 600); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
});
</script>";
sg_render_app_end('', $extraScripts);
