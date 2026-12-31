<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$conn = SGDB::conn();
$uid = (string)$account['user_socialgem_id'];
$curr = strtoupper((string)($account['billing_currency'] ?? 'USD'));

$interests = [];
$ir = @$conn->query("SELECT id, title, icon, category FROM interests ORDER BY display_order ASC, id ASC");
if ($ir) $interests = $ir->fetch_all(MYSQLI_ASSOC);

$myFolders = [];
$fStmt = @$conn->prepare("SELECT id, name, username, color FROM folders WHERE user_socialgem_id = ? AND is_open = 1 ORDER BY id DESC");
if ($fStmt) {
    $fStmt->bind_param('s', $uid);
    $fStmt->execute();
    $myFolders = $fStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $fStmt->close();
}

$minDaily = (float)SGDB::setting('min_daily_budget_usd', 5.0);
$minCpc = (float)SGDB::setting('min_cpc_usd', 0.08);
$minCpm = (float)SGDB::setting('min_cpm_usd', 1.20);
$appEnabled = SGDB::setting('socialgem_app_enabled', '1') === '1';
$pubEnabled = SGDB::setting('publisher_network_enabled', '1') === '1';
$storyEnabled = SGDB::setting('story_ad_format_enabled', '1') === '1';
$intEnabled = SGDB::setting('interstitial_format_enabled', '1') === '1';

sg_render_app_start([
    'title'    => 'Create Campaign',
    'active'   => 'create',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<!-- Step Progress Indicator -->
<div class="sg-tab-strip mb-6">
  <span class="px-3.5 py-1.5 rounded-full bg-ink text-white text-[11px] font-semibold">01 Goal &amp; Placements</span>
  <span class="text-stone-300">&rarr;</span>
  <span class="px-3.5 py-1.5 rounded-full bg-white border border-ink/15 text-stone-600 text-[11px] font-semibold">02 Interests &amp; Audience</span>
  <span class="text-stone-300">&rarr;</span>
  <span class="px-3.5 py-1.5 rounded-full bg-white border border-ink/15 text-stone-600 text-[11px] font-semibold">03 Story / Interstitial</span>
  <span class="text-stone-300">&rarr;</span>
  <span class="px-3.5 py-1.5 rounded-full bg-white border border-ink/15 text-stone-600 text-[11px] font-semibold">04 Budget &amp; Bid</span>
</div>

<form id="campaign-form" class="grid grid-cols-1 xl:grid-cols-12 gap-7 items-start">

  <div class="xl:col-span-7 space-y-6">

    <!-- Step 1: Objective & Placements -->
    <section class="sg-card p-6 space-y-5">
      <div class="border-b border-ink/10 pb-3.5">
        <span class="text-[10px] font-mono uppercase tracking-[0.22em] text-brand-blue">Step 01</span>
        <h2 class="text-lg font-semibold text-ink">Campaign Goal &amp; Placements</h2>
      </div>

      <div>
        <label class="sg-label" for="f-name">Campaign Name</label>
        <input id="f-name" type="text" required placeholder="e.g., Spring Product Launch" class="sg-input">
      </div>

      <div>
        <label class="sg-label">Campaign Objective</label>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
          <?php
          $objectives = [
              ['traffic',         'link-outline',  'Traffic',         'Drive website clicks'],
              ['awareness',       'eye-outline',   'Awareness',       'Reach more readers'],
              ['journal_follows', 'book-outline',  'Follows',         'Grow your journal'],
              ['engagement',      'heart-outline', 'Engagement',      'Reads & shares'],
          ];
          foreach ($objectives as $idx => $obj): ?>
            <label class="cursor-pointer">
              <input type="radio" name="objective" value="<?php echo $obj[0]; ?>" class="peer sr-only" <?php echo $idx === 0 ? 'checked' : ''; ?> onchange="onObjectiveChange(this.value)">
              <div class="p-3.5 rounded-2xl border border-ink/15 bg-paper peer-checked:bg-ink peer-checked:text-white peer-checked:border-ink transition-all h-full">
                <ion-icon name="<?php echo $obj[1]; ?>" class="text-[18px] mb-1"></ion-icon>
                <div class="text-xs font-semibold"><?php echo $obj[2]; ?></div>
                <div class="text-[10.5px] opacity-70 mt-0.5"><?php echo $obj[3]; ?></div>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <label class="sg-label">Where Your Ad Runs</label>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <!-- Tidings LOCKED ON -->
          <div class="p-3.5 rounded-2xl border-2 border-ink bg-ink text-white flex flex-col justify-between">
            <div class="flex items-center justify-between">
              <span class="text-xs font-semibold">Tidings</span>
              <ion-icon name="lock-closed" class="text-[14px] opacity-80"></ion-icon>
            </div>
            <div class="text-[10.5px] opacity-75 mt-1">Always included</div>
            <input type="hidden" name="placements_locked" value="tidings">
          </div>

          <label class="<?php echo $appEnabled ? 'cursor-pointer' : 'opacity-50 pointer-events-none'; ?>">
            <input type="checkbox" name="placements" value="socialgem_app" <?php echo $appEnabled ? 'checked' : ''; ?> onchange="runEstimate()" class="peer sr-only">
            <div class="p-3.5 rounded-2xl border border-ink/15 bg-paper peer-checked:border-brand-blue peer-checked:bg-blue-50 transition-all">
              <div class="text-xs font-semibold text-ink">SocialGem App</div>
              <div class="text-[10.5px] text-stone-500 mt-1">Inside the reader feed</div>
            </div>
          </label>

          <label class="<?php echo $pubEnabled ? 'cursor-pointer' : 'opacity-50 pointer-events-none'; ?>">
            <input type="checkbox" name="placements" value="publisher_network" <?php echo $pubEnabled ? 'checked' : ''; ?> onchange="runEstimate()" class="peer sr-only">
            <div class="p-3.5 rounded-2xl border border-ink/15 bg-paper peer-checked:border-brand-blue peer-checked:bg-blue-50 transition-all">
              <div class="text-xs font-semibold text-ink">Publisher Network</div>
              <div class="text-[10.5px] text-stone-500 mt-1">Approved partner sites</div>
            </div>
          </label>
        </div>
      </div>
    </section>

    <!-- Step 2: Audience Targeting (Clean, zero tech jargon) -->
    <section class="sg-card p-6 space-y-5">
      <div class="border-b border-ink/10 pb-3.5">
        <span class="text-[10px] font-mono uppercase tracking-[0.22em] text-brand-blue">Step 02</span>
        <h2 class="text-lg font-semibold text-ink">Audience &amp; Interests</h2>
      </div>

      <div>
        <label class="sg-label">Reader Interests</label>
        <div class="flex flex-wrap gap-2">
          <?php foreach ($interests as $i): ?>
            <button type="button" data-id="<?php echo (int)$i['id']; ?>" onclick="toggleInterest(this)"
              class="int-chip px-3.5 py-2 rounded-full text-xs font-medium border border-ink/15 bg-paper hover:border-ink transition-all cursor-pointer">
              <?php echo SGDB::e($i['icon'] . ' ' . $i['title']); ?>
            </button>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <label class="sg-label" for="f-semantic">Describe Your Ideal Audience</label>
        <textarea id="f-semantic" rows="2" oninput="debouncedEstimate()" placeholder="e.g., busy professionals, founders, creatives, and avid readers interested in design and personal growth..." class="sg-textarea"></textarea>
        <p class="text-[11px] text-stone-500 mt-1">Our smart matching places your ad alongside the most relevant stories and partner pages.</p>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="sg-label" for="f-moods">Reader Moods (comma-separated)</label>
          <input id="f-moods" type="text" oninput="debouncedEstimate()" placeholder="inspired, focused, grateful" class="sg-input">
        </div>
        <div>
          <label class="sg-label" for="f-countries">Target Countries (ISO codes)</label>
          <input id="f-countries" type="text" placeholder="NG, US, GB, CA" class="sg-input">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="sg-label" for="f-mode">Audience Reach</label>
          <select id="f-mode" onchange="runEstimate()" class="sg-select">
            <option value="targeted">Focused (Best Relevance)</option>
            <option value="lookalike">Expanded Reach (+45%)</option>
            <option value="broad">Broad Network</option>
          </select>
        </div>
        <div>
          <label class="sg-label" for="f-listening">Topics &amp; Activities</label>
          <input id="f-listening" type="text" oninput="debouncedEstimate()" placeholder="music, travel, business, books" class="sg-input">
        </div>
      </div>
    </section>

    <!-- Step 3: Ad Creative (ONLY Story Ad & Interstitial) -->
    <section class="sg-card p-6 space-y-5">
      <div class="border-b border-ink/10 pb-3.5">
        <span class="text-[10px] font-mono uppercase tracking-[0.22em] text-brand-blue">Step 03</span>
        <h2 class="text-lg font-semibold text-ink">Ad Creative</h2>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <label class="<?php echo $storyEnabled ? 'cursor-pointer' : 'opacity-50 pointer-events-none'; ?>">
          <input type="radio" name="format" value="story_ad" <?php echo $storyEnabled ? 'checked' : ''; ?> onchange="updatePreview()" class="peer sr-only">
          <div class="p-4 rounded-2xl border border-ink/15 bg-paper peer-checked:bg-ink peer-checked:text-white peer-checked:border-ink transition-all">
            <div class="text-sm font-semibold">Story Ad</div>
            <div class="text-[11px] opacity-75 mt-0.5">Native editorial card inside feeds &amp; articles</div>
          </div>
        </label>
        <label class="<?php echo $intEnabled ? 'cursor-pointer' : 'opacity-50 pointer-events-none'; ?>">
          <input type="radio" name="format" value="interstitial" onchange="updatePreview()" class="peer sr-only">
          <div class="p-4 rounded-2xl border border-ink/15 bg-paper peer-checked:bg-ink peer-checked:text-white peer-checked:border-ink transition-all">
            <div class="text-sm font-semibold">Interstitial Ad</div>
            <div class="text-[11px] opacity-75 mt-0.5">High-impact overlay after page load</div>
          </div>
        </label>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="sg-label" for="f-brand">Brand Name</label>
          <input id="f-brand" type="text" required value="<?php echo SGDB::e($account['business_name'] ?: $account['display_name']); ?>" oninput="updatePreview()" class="sg-input">
        </div>
        <div>
          <label class="sg-label" for="f-handle">Handle</label>
          <input id="f-handle" type="text" value="<?php echo SGDB::e($account['username'] ?: 'brand'); ?>" oninput="updatePreview()" class="sg-input">
        </div>
        <div>
          <label class="sg-label" for="f-color">Accent Color</label>
          <input id="f-color" type="color" value="#007AFF" oninput="updatePreview()" class="sg-input h-[44px] p-1 cursor-pointer">
        </div>
      </div>

      <div>
        <label class="sg-label" for="f-headline">Headline</label>
        <input id="f-headline" type="text" required maxlength="160" placeholder="Write a headline readers want to tap..." oninput="updatePreview()" class="sg-input">
      </div>

      <div>
        <label class="sg-label" for="f-body">Ad Copy</label>
        <textarea id="f-body" rows="3" required placeholder="Share your story clearly and concisely..." oninput="updatePreview()" class="sg-textarea"></textarea>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="sg-label" for="f-cta-text">Call to Action</label>
          <select id="f-cta-text" onchange="updatePreview()" class="sg-select">
            <option>Learn More</option>
            <option>Visit Site</option>
            <option>Read Story</option>
            <option>Follow Journal</option>
            <option>Shop Now</option>
            <option>Get Started</option>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="sg-label" for="f-cta-url">Destination URL</label>
          <input id="f-cta-url" type="url" required placeholder="https://..." oninput="updatePreview()" class="sg-input">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
        <div>
          <label class="sg-label" for="f-media-url">Image URL (Optional)</label>
          <input id="f-media-url" type="url" placeholder="https://..." oninput="updatePreview()" class="sg-input">
        </div>
        <label class="sg-btn sg-btn-outline w-full cursor-pointer">
          <ion-icon name="cloud-upload-outline" class="text-[17px]"></ion-icon>
          <span id="upload-label">Upload Image / MP4</span>
          <input type="file" accept="image/*,video/mp4" class="hidden" onchange="uploadMedia(this)">
        </label>
      </div>
    </section>

    <!-- Step 4: Budget & Bidding (CPC & CPM ONLY — CPA REMOVED) -->
    <section class="sg-card p-6 space-y-5">
      <div class="border-b border-ink/10 pb-3.5">
        <span class="text-[10px] font-mono uppercase tracking-[0.22em] text-brand-blue">Step 04</span>
        <h2 class="text-lg font-semibold text-ink">Budget &amp; Bidding</h2>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="sg-label" for="f-budget-type">Budget Type</label>
          <select id="f-budget-type" class="sg-select">
            <option value="daily">Daily Budget</option>
            <option value="lifetime">Lifetime Budget</option>
          </select>
        </div>
        <div>
          <label class="sg-label" for="f-daily-budget">Daily Budget (USD eq.)</label>
          <input id="f-daily-budget" type="number" step="0.5" min="<?php echo $minDaily; ?>" value="20" oninput="debouncedEstimate()" class="sg-input">
        </div>
        <div>
          <label class="sg-label" for="f-freq-cap">Views / Reader / Day</label>
          <input id="f-freq-cap" type="number" min="1" max="10" value="3" class="sg-input">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="sg-label" for="f-billing">Billing Model</label>
          <select id="f-billing" onchange="onBillingChange()" class="sg-select">
            <option value="cpc">Cost Per Click (CPC)</option>
            <option value="cpm">Cost Per 1,000 Views (CPM)</option>
          </select>
        </div>
        <div>
          <label class="sg-label" for="f-bid">Max Bid (USD)</label>
          <input id="f-bid" type="number" step="0.01" min="<?php echo $minCpc; ?>" value="0.25" class="sg-input">
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-ink/10">
        <button type="button" onclick="submitCampaign(true)" class="sg-btn sg-btn-outline">Save Draft</button>
        <button type="submit" id="btn-submit" class="sg-btn sg-btn-primary px-8">Submit for Review</button>
      </div>
    </section>
  </div>

  <!-- RIGHT: Sticky Estimator & Live Ad Preview -->
  <div class="xl:col-span-5 space-y-6 xl:sticky xl:top-[92px]">
    <div class="bg-ink text-white rounded-[24px] p-6 relative overflow-hidden">
      <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.07]"></div>
      <div class="relative z-10 space-y-4">
        <div class="flex items-center justify-between">
          <span class="text-[10.5px] font-mono uppercase tracking-[0.22em] text-neutral-400">Estimated Reach</span>
          <span id="est-health" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-brand-blue/25 text-blue-300 border border-blue-400/30">Balanced</span>
        </div>
        <div class="flex items-baseline gap-2">
          <span id="est-reach" class="text-5xl font-light tracking-tight">—</span>
          <span class="text-xs text-neutral-400">readers</span>
        </div>
        <div class="grid grid-cols-2 gap-3 pt-4 border-t border-white/10 text-xs">
          <div><div class="text-neutral-400 text-[10px] uppercase font-mono">Est. Daily Views</div><div id="est-impr" class="text-base font-semibold mt-0.5">—</div></div>
          <div><div class="text-neutral-400 text-[10px] uppercase font-mono">Est. Daily Clicks</div><div id="est-clicks" class="text-base font-semibold mt-0.5 text-blue-400">—</div></div>
          <div><div class="text-neutral-400 text-[10px] uppercase font-mono">Suggested CPC</div><div id="est-cpc" class="text-xs font-medium mt-0.5">—</div></div>
          <div><div class="text-neutral-400 text-[10px] uppercase font-mono">Suggested CPM</div><div id="est-cpm" class="text-xs font-medium mt-0.5">—</div></div>
        </div>
      </div>
    </div>

    <div class="space-y-2">
      <div class="flex items-center justify-between px-1">
        <span class="text-[10.5px] font-mono uppercase tracking-[0.2em] text-stone-500">Live Preview</span>
        <span id="prev-format-badge" class="sg-badge sg-badge-blue">Story Ad</span>
      </div>
      <div id="prev-frame" class="transition-all duration-200 rounded-[24px]">
        <article id="prev-card" class="bg-white rounded-[22px] p-5 border border-ink/15 shadow-sm relative">
          <button type="button" id="prev-int-close" class="hidden absolute top-3.5 right-3.5 w-7 h-7 rounded-full bg-paper border border-ink/15 text-stone-500 items-center justify-center text-base leading-none">&times;</button>
          <div class="flex items-center gap-3 pb-3.5 mb-3.5 border-b border-ink/[0.08]">
            <div class="sg-mini-book"><div class="p-right"></div><div class="p-cover" id="prev-book" style="background:#007AFF;">B</div></div>
            <div class="min-w-0 pr-6">
              <div id="prev-brand" class="text-[13px] font-semibold text-ink truncate">Your Brand</div>
              <div class="text-[11px] font-mono text-stone-500 truncate"><span id="prev-handle">@brand</span> &bull; <span class="text-brand-blue font-semibold">Sponsored</span></div>
            </div>
          </div>
          <h3 id="prev-headline" class="font-serif text-[19px] font-bold text-ink leading-snug mb-2">Write a headline readers want to tap</h3>
          <div id="prev-media-wrap" class="hidden w-full h-[170px] rounded-2xl overflow-hidden bg-stone-100 mb-3">
            <img id="prev-media" src="" alt="" class="w-full h-full object-cover">
          </div>
          <p id="prev-body" class="text-[13px] text-stone-600 leading-relaxed mb-4">Your message appears cleanly alongside relevant stories and partner sites.</p>
          <div class="pt-3.5 border-t border-ink/[0.08] flex items-center justify-between gap-3">
            <span id="prev-domain" class="text-[11px] font-mono text-stone-400 truncate">socialgem.net</span>
            <span id="prev-cta" class="inline-flex items-center bg-ink text-white px-4 py-2 rounded-full text-[11px] font-semibold uppercase tracking-[0.12em]">Learn More</span>
          </div>
        </article>
      </div>
    </div>
  </div>
</form>

<?php
$extraScripts = "<script>
const MIN_BIDS = { cpc: {$minCpc}, cpm: {$minCpm} };
const selectedInterests = new Set();
let estTimer = null;

function toggleInterest(btn) {
  const id = btn.getAttribute('data-id');
  if (selectedInterests.has(id)) {
    selectedInterests.delete(id);
    btn.className = 'int-chip px-3.5 py-2 rounded-full text-xs font-medium border border-ink/15 bg-paper hover:border-ink transition-all cursor-pointer';
  } else {
    selectedInterests.add(id);
    btn.className = 'int-chip px-3.5 py-2 rounded-full text-xs font-semibold border border-ink bg-ink text-white transition-all cursor-pointer';
  }
  runEstimate();
}
function onObjectiveChange(obj) {
  document.getElementById('f-billing').value = (obj === 'awareness') ? 'cpm' : 'cpc';
  onBillingChange();
}
function onBillingChange() {
  const m = document.getElementById('f-billing').value;
  const bid = document.getElementById('f-bid');
  bid.min = MIN_BIDS[m];
  if (m === 'cpm' && Number(bid.value) < MIN_BIDS.cpm) bid.value = '2.40';
  if (m === 'cpc' && Number(bid.value) > 2) bid.value = '0.25';
  runEstimate();
}
function debouncedEstimate() { clearTimeout(estTimer); estTimer = setTimeout(runEstimate, 360); }
function collectPlacements() {
  const out = ['tidings'];
  document.querySelectorAll('input[name=\"placements\"]:checked').forEach(el => out.push(el.value));
  return out;
}
function splitCsv(id) { return document.getElementById(id).value.split(',').map(s => s.trim()).filter(Boolean); }

async function runEstimate() {
  const res = await SGAds.api('api/estimate.php', {
    method: 'POST',
    body: {
      interest_ids: Array.from(selectedInterests).map(Number),
      moods: splitCsv('f-moods'),
      listening: splitCsv('f-listening'),
      countries: splitCsv('f-countries'),
      audience_mode: document.getElementById('f-mode').value,
      placements: collectPlacements(),
      billing_model: document.getElementById('f-billing').value,
      daily_budget_usd: Number(document.getElementById('f-daily-budget').value || 20),
      semantic_prompt: document.getElementById('f-semantic').value.trim(),
    }
  });
  if (!res.ok || !res.data.estimate) return;
  const e = res.data.estimate;
  document.getElementById('est-reach').innerText = SGAds.fmtCompact(e.estimated_reach);
  document.getElementById('est-health').innerText = e.audience_health;
  document.getElementById('est-impr').innerText = SGAds.fmtCompact(e.estimated_daily_impressions);
  document.getElementById('est-clicks').innerText = SGAds.fmtCompact(e.estimated_daily_clicks);
  document.getElementById('est-cpc').innerText = '$' + e.suggested_cpc_range[0] + ' – $' + e.suggested_cpc_range[1];
  document.getElementById('est-cpm').innerText = '$' + e.suggested_cpm_range[0] + ' – $' + e.suggested_cpm_range[1];
}

function updatePreview() {
  const fmt = document.querySelector('input[name=\"format\"]:checked')?.value || 'story_ad';
  const isInt = fmt === 'interstitial';
  document.getElementById('prev-format-badge').innerText = isInt ? 'Interstitial Ad (After Page Load)' : 'Story Ad';
  const frame = document.getElementById('prev-frame');
  const closeBtn = document.getElementById('prev-int-close');
  if (frame) frame.className = isInt ? 'p-4 rounded-[26px] bg-ink/75 backdrop-blur-xs transition-all duration-200' : 'transition-all duration-200 rounded-[24px]';
  if (closeBtn) closeBtn.className = isInt ? 'flex absolute top-3.5 right-3.5 w-7 h-7 rounded-full bg-paper border border-ink/15 text-stone-600 items-center justify-center text-base leading-none' : 'hidden';
  const brand = document.getElementById('f-brand').value.trim() || 'Your Brand';
  document.getElementById('prev-brand').innerText = brand;
  document.getElementById('prev-handle').innerText = '@' + (document.getElementById('f-handle').value.trim() || 'brand').replace(/^@/,'');
  document.getElementById('prev-book').style.background = document.getElementById('f-color').value || '#007AFF';
  document.getElementById('prev-book').innerText = brand.charAt(0).toUpperCase();
  document.getElementById('prev-headline').innerText = document.getElementById('f-headline').value.trim() || 'Write a headline readers want to tap';
  document.getElementById('prev-body').innerText = document.getElementById('f-body').value.trim() || 'Your message appears cleanly alongside relevant stories and partner sites.';
  document.getElementById('prev-cta').innerText = document.getElementById('f-cta-text').value;
  try { document.getElementById('prev-domain').innerText = document.getElementById('f-cta-url').value ? new URL(document.getElementById('f-cta-url').value).hostname : 'socialgem.net'; } catch {}
  const media = document.getElementById('f-media-url').value.trim();
  const wrap = document.getElementById('prev-media-wrap');
  if (media) { document.getElementById('prev-media').src = media; wrap.classList.remove('hidden'); } else wrap.classList.add('hidden');
}

async function uploadMedia(input) {
  if (!input.files || !input.files[0]) return;
  document.getElementById('upload-label').innerText = 'Uploading...';
  const fd = new FormData(); fd.append('file', input.files[0]);
  const res = await SGAds.api('api/campaigns.php?action=upload_media', { method: 'POST', body: fd });
  if (res.ok && res.data.url) {
    document.getElementById('f-media-url').value = res.data.url;
    updatePreview(); SGAds.toast('Uploaded', 'success');
    document.getElementById('upload-label').innerText = 'Change Media';
  } else {
    SGAds.toast(res.data.error || 'Upload failed', 'error');
    document.getElementById('upload-label').innerText = 'Upload Image / MP4';
  }
}

async function submitCampaign(saveDraft) {
  const btn = document.getElementById('btn-submit'); btn.disabled = true;
  const payload = {
    campaign_name: document.getElementById('f-name').value.trim(),
    objective: document.querySelector('input[name=\"objective\"]:checked')?.value || 'traffic',
    save_as_draft: saveDraft,
    budget_type: document.getElementById('f-budget-type').value,
    daily_budget_usd: Number(document.getElementById('f-daily-budget').value || 20),
    frequency_cap_day: Number(document.getElementById('f-freq-cap').value || 3),
    billing_model: document.getElementById('f-billing').value,
    bid_amount_usd: Number(document.getElementById('f-bid').value || 0.25),
    audience_mode: document.getElementById('f-mode').value,
    placements: collectPlacements(),
    interest_ids: Array.from(selectedInterests).map(Number),
    moods: splitCsv('f-moods'),
    listening: splitCsv('f-listening'),
    countries: splitCsv('f-countries'),
    semantic_prompt: document.getElementById('f-semantic').value.trim(),
    format: document.querySelector('input[name=\"format\"]:checked')?.value || 'story_ad',
    brand_name: document.getElementById('f-brand').value.trim(),
    brand_handle: document.getElementById('f-handle').value.trim(),
    brand_color: document.getElementById('f-color').value,
    headline: document.getElementById('f-headline').value.trim(),
    body: document.getElementById('f-body').value.trim(),
    cta_text: document.getElementById('f-cta-text').value,
    cta_url: document.getElementById('f-cta-url').value.trim(),
    media_url: document.getElementById('f-media-url').value.trim(),
  };
  const res = await SGAds.api('api/campaigns.php?action=create', { method: 'POST', body: payload });
  btn.disabled = false;
  if (res.ok) {
    SGAds.toast(res.data.message || 'Campaign created!', 'success');
    setTimeout(() => location.href = 'campaigns.php', 700);
  } else SGAds.toast(res.data.error || 'Could not create campaign', 'error');
}

document.getElementById('campaign-form').addEventListener('submit', e => { e.preventDefault(); submitCampaign(false); });
document.addEventListener('DOMContentLoaded', () => { updatePreview(); runEstimate(); });
</script>";
sg_render_app_end('', $extraScripts);
