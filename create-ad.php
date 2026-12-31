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

$minDaily = (float)SGDB::setting('min_daily_budget_usd', 5.0);
$minCpc = (float)SGDB::setting('min_cpc_usd', 0.08);
$minCpm = (float)SGDB::setting('min_cpm_usd', 1.20);
$appEnabled = SGDB::setting('socialgem_app_enabled', '1') === '1';
$pubEnabled = SGDB::setting('publisher_network_enabled', '1') === '1';
$storyEnabled = SGDB::setting('story_ad_format_enabled', '1') === '1';
$intEnabled = SGDB::setting('interstitial_format_enabled', '1') === '1';

sg_render_app_start([
    'title'    => 'New Campaign',
    'active'   => 'create',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<form id="campaign-form" class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

  <!-- LEFT: Campaign Builder -->
  <div class="xl:col-span-7 space-y-5">

    <!-- 1. Goal & Placements -->
    <section class="sg-card p-6 sm:p-7 space-y-5">
      <div>
        <div class="text-[11.5px] font-medium text-brand-blue">Step 1 of 4</div>
        <h2 class="text-[17px] font-semibold text-ink mt-0.5">Goal &amp; Placements</h2>
      </div>

      <div>
        <label class="sg-label" for="f-name">Campaign Name</label>
        <input id="f-name" type="text" required placeholder="e.g., Spring Product Launch" class="sg-input">
      </div>

      <div>
        <label class="sg-label">Objective</label>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
          <?php
          $objectives = [
              ['traffic',         'link-outline',  'Traffic',        'Website clicks'],
              ['awareness',       'eye-outline',   'Awareness',      'Reach readers'],
              ['journal_follows', 'book-outline',  'Follow Journal', 'Grow followers'],
              ['engagement',      'heart-outline', 'Engagement',     'Reads & shares'],
          ];
          foreach ($objectives as $idx => $obj): ?>
            <label class="cursor-pointer">
              <input type="radio" name="objective" value="<?php echo $obj[0]; ?>" class="peer sr-only" <?php echo $idx === 0 ? 'checked' : ''; ?> onchange="onObjectiveChange(this.value)">
              <div class="p-3.5 rounded-xl bg-[#F7F7F5] peer-checked:bg-ink peer-checked:text-white transition-all h-full">
                <ion-icon name="<?php echo $obj[1]; ?>" class="text-[18px] mb-1.5"></ion-icon>
                <div class="text-[13px] font-semibold leading-tight"><?php echo $obj[2]; ?></div>
                <div class="text-[11px] opacity-70 mt-0.5"><?php echo $obj[3]; ?></div>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Journal Picker (Shown ONLY when objective === journal_follows) -->
      <div id="journal-picker-section" class="hidden p-4 rounded-xl bg-[#F7F7F5] space-y-3">
        <div class="flex items-center justify-between gap-2">
          <label class="sg-label mb-0">Select Open Journal to Promote</label>
          <span class="text-[11px] text-zinc-400">Journal details auto-fill your ad</span>
        </div>
        <div class="relative">
          <ion-icon name="search-outline" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-zinc-400 text-[15px] pointer-events-none"></ion-icon>
          <input id="journal-search" type="text" placeholder="Search your journals or any Open Journal..." oninput="searchJournals(this.value)" onfocus="searchJournals(this.value)" class="sg-input pl-9 bg-white">
        </div>
        <div id="journal-results" class="hidden bg-white rounded-xl shadow-md max-h-52 overflow-y-auto py-1"></div>
        <div id="selected-journal-card" class="hidden p-3.5 rounded-xl bg-white flex items-center justify-between gap-3">
          <div class="flex items-center gap-3 min-w-0">
            <div id="sj-color" class="w-9 h-9 rounded-lg flex items-center justify-center text-white font-serif font-bold text-sm flex-shrink-0">J</div>
            <div class="min-w-0">
              <div id="sj-name" class="text-[13.5px] font-semibold text-ink truncate"></div>
              <div id="sj-meta" class="text-[11.5px] text-zinc-500 truncate"></div>
            </div>
          </div>
          <button type="button" onclick="clearSelectedJournal()" class="text-[12px] text-zinc-400 hover:text-red-600 cursor-pointer">Change</button>
        </div>
        <input type="hidden" id="f-promoted-folder-id" value="">
      </div>

      <div>
        <label class="sg-label">Placements</label>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
          <div class="p-3.5 rounded-xl bg-ink text-white flex flex-col justify-between">
            <div class="flex items-center justify-between">
              <span class="text-[13px] font-semibold">Tidings</span>
              <ion-icon name="lock-closed" class="text-[13px] opacity-75"></ion-icon>
            </div>
            <div class="text-[11px] opacity-70 mt-1">Web &amp; email digest</div>
          </div>

          <label class="<?php echo $appEnabled ? 'cursor-pointer' : 'opacity-50 pointer-events-none'; ?>">
            <input type="checkbox" name="placements" value="socialgem_app" <?php echo $appEnabled ? 'checked' : ''; ?> onchange="runEstimate()" class="peer sr-only">
            <div class="p-3.5 rounded-xl bg-[#F7F7F5] peer-checked:bg-blue-50 peer-checked:ring-1 peer-checked:ring-brand-blue/40 transition-all">
              <div class="text-[13px] font-semibold text-ink">SocialGem App</div>
              <div class="text-[11px] text-zinc-500 mt-1">In-app reader feed</div>
            </div>
          </label>

          <label class="<?php echo $pubEnabled ? 'cursor-pointer' : 'opacity-50 pointer-events-none'; ?>">
            <input type="checkbox" name="placements" value="publisher_network" <?php echo $pubEnabled ? 'checked' : ''; ?> onchange="runEstimate()" class="peer sr-only">
            <div class="p-3.5 rounded-xl bg-[#F7F7F5] peer-checked:bg-blue-50 peer-checked:ring-1 peer-checked:ring-brand-blue/40 transition-all">
              <div class="text-[13px] font-semibold text-ink">Partner Websites</div>
              <div class="text-[11px] text-zinc-500 mt-1">Vetted publisher sites</div>
            </div>
          </label>
        </div>
      </div>
    </section>

    <!-- 2. Audience (Meta-Ads-style Searchable Interests + Searchable Countries + Ideal Audience) -->
    <section class="sg-card p-6 sm:p-7 space-y-5">
      <div>
        <div class="text-[11.5px] font-medium text-brand-blue">Step 2 of 4</div>
        <h2 class="text-[17px] font-semibold text-ink mt-0.5">Audience</h2>
      </div>

      <div>
        <label class="sg-label">Reader Interests</label>
        <div id="interest-picker-root"></div>
      </div>

      <div>
        <label class="sg-label" for="f-semantic">Describe Your Ideal Audience</label>
        <textarea id="f-semantic" rows="2" oninput="debouncedEstimate()" placeholder="e.g., founders, creatives, and daily readers interested in design, startups, and personal growth..." class="sg-textarea"></textarea>
        <p class="text-[11.5px] text-zinc-400 mt-1.5">We match your campaign to the most relevant stories and partner pages automatically.</p>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="sg-label">Target Locations</label>
          <div id="country-picker-root"></div>
        </div>
        <div>
          <label class="sg-label" for="f-mode">Audience Expansion</label>
          <select id="f-mode" onchange="runEstimate()" class="sg-select">
            <option value="targeted">Focused (Highest Relevance)</option>
            <option value="lookalike">Expanded Reach (+45%)</option>
            <option value="broad">Broad Network</option>
          </select>
        </div>
      </div>
    </section>

    <!-- 3. Ad Creative (Both Story Ad & Interstitial selected by default, clean fields) -->
    <section class="sg-card p-6 sm:p-7 space-y-5">
      <div>
        <div class="text-[11.5px] font-medium text-brand-blue">Step 3 of 4</div>
        <h2 class="text-[17px] font-semibold text-ink mt-0.5">Ad Creative</h2>
      </div>

      <div>
        <label class="sg-label">Ad Formats <span class="font-normal text-zinc-400">(both selected by default for maximum reach)</span></label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <label class="<?php echo $storyEnabled ? 'cursor-pointer' : 'opacity-50 pointer-events-none'; ?>">
            <input type="checkbox" name="formats" value="story_ad" <?php echo $storyEnabled ? 'checked' : ''; ?> onchange="onFormatsChange()" class="peer sr-only">
            <div class="p-4 rounded-xl bg-[#F7F7F5] peer-checked:bg-ink peer-checked:text-white transition-all flex items-start justify-between gap-2">
              <div>
                <div class="text-[13.5px] font-semibold">Story Ad</div>
                <div class="text-[11.5px] opacity-75 mt-0.5">Native card inside feeds &amp; articles</div>
              </div>
              <ion-icon name="checkmark-circle" class="text-[18px] opacity-80 flex-shrink-0"></ion-icon>
            </div>
          </label>

          <label class="<?php echo $intEnabled ? 'cursor-pointer' : 'opacity-50 pointer-events-none'; ?>">
            <input type="checkbox" name="formats" value="interstitial" <?php echo $intEnabled ? 'checked' : ''; ?> onchange="onFormatsChange()" class="peer sr-only">
            <div class="p-4 rounded-xl bg-[#F7F7F5] peer-checked:bg-ink peer-checked:text-white transition-all flex items-start justify-between gap-2">
              <div>
                <div class="text-[13.5px] font-semibold">Interstitial Ad</div>
                <div class="text-[11.5px] opacity-75 mt-0.5">Full-focus overlay after page load</div>
              </div>
              <ion-icon name="checkmark-circle" class="text-[18px] opacity-80 flex-shrink-0"></ion-icon>
            </div>
          </label>
        </div>
      </div>

      <!-- Brand & Color (hidden when promoting a Journal since journal details are used automatically) -->
      <div id="brand-fields-row" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="sm:col-span-2">
          <label class="sg-label" for="f-brand">Brand / Advertiser Name</label>
          <input id="f-brand" type="text" required value="<?php echo SGDB::e($account['business_name'] ?: $account['display_name']); ?>" oninput="updatePreview()" class="sg-input">
        </div>
        <div>
          <label class="sg-label" for="f-color">Accent Color</label>
          <input id="f-color" type="color" value="#007AFF" oninput="updatePreview()" class="sg-input h-[42px] p-1 cursor-pointer">
        </div>
      </div>

      <div>
        <label class="sg-label" for="f-headline">Headline</label>
        <input id="f-headline" type="text" required maxlength="160" placeholder="Write a headline readers want to tap..." oninput="updatePreview()" class="sg-input">
      </div>

      <div>
        <label class="sg-label" for="f-body">Ad Copy</label>
        <textarea id="f-body" rows="3" required placeholder="Share your message clearly and concisely..." oninput="updatePreview()" class="sg-textarea"></textarea>
      </div>

      <!-- CTA & Destination URL (Hidden automatically when objective === journal_follows) -->
      <div id="cta-url-row" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="sg-label" for="f-cta-text">Call to Action</label>
          <select id="f-cta-text" onchange="updatePreview()" class="sg-select">
            <option>Learn More</option>
            <option>Visit Site</option>
            <option>Read Story</option>
            <option>Shop Now</option>
            <option>Get Started</option>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="sg-label" for="f-cta-url">Destination URL</label>
          <input id="f-cta-url" type="url" required placeholder="https://yourwebsite.com" oninput="updatePreview()" class="sg-input">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
        <div>
          <label class="sg-label" for="f-media-url">Media URL (Optional)</label>
          <input id="f-media-url" type="url" placeholder="https://..." oninput="updatePreview()" class="sg-input">
        </div>
        <label class="sg-btn sg-btn-outline w-full cursor-pointer">
          <ion-icon name="cloud-upload-outline" class="text-[17px]"></ion-icon>
          <span id="upload-label">Upload Image / MP4</span>
          <input type="file" accept="image/*,video/mp4" class="hidden" onchange="uploadMedia(this)">
        </label>
      </div>
    </section>

    <!-- 4. Budget & Bidding (CPC & CPM only) -->
    <section class="sg-card p-6 sm:p-7 space-y-5">
      <div>
        <div class="text-[11.5px] font-medium text-brand-blue">Step 4 of 4</div>
        <h2 class="text-[17px] font-semibold text-ink mt-0.5">Budget &amp; Bidding</h2>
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
          <label class="sg-label" for="f-daily-budget">Budget (USD eq.)</label>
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

      <div class="flex flex-wrap items-center justify-end gap-2.5 pt-2">
        <button type="button" onclick="submitCampaign(true)" class="sg-btn sg-btn-outline">Save Draft</button>
        <button type="submit" id="btn-submit" class="sg-btn sg-btn-primary px-7">Submit for Review</button>
      </div>
    </section>
  </div>

  <!-- RIGHT: Sticky Estimator & Live Ad Preview -->
  <div class="xl:col-span-5 space-y-5 xl:sticky xl:top-[84px]">
    <!-- Live Reach Card -->
    <div class="bg-ink text-white rounded-2xl p-6 relative overflow-hidden">
      <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.07]"></div>
      <div class="relative z-10 space-y-4">
        <div class="flex items-center justify-between text-[12px]">
          <span class="text-zinc-400">Estimated Reach</span>
          <span id="est-health" class="text-blue-400 font-medium">Balanced</span>
        </div>
        <div class="flex items-baseline gap-2">
          <span id="est-reach" class="text-5xl font-light tracking-tight tnum">&mdash;</span>
          <span class="text-[12.5px] text-zinc-400">readers</span>
        </div>
        <div class="grid grid-cols-2 gap-4 pt-4 border-t border-white/10 text-[12.5px] tnum">
          <div><div class="text-zinc-400 text-[11px]">Est. Daily Views</div><div id="est-impr" class="text-[16px] font-medium mt-0.5">&mdash;</div></div>
          <div><div class="text-zinc-400 text-[11px]">Est. Daily Clicks</div><div id="est-clicks" class="text-[16px] font-medium mt-0.5 text-blue-400">&mdash;</div></div>
          <div><div class="text-zinc-400 text-[11px]">Suggested CPC</div><div id="est-cpc" class="text-[13px] font-medium mt-0.5">&mdash;</div></div>
          <div><div class="text-zinc-400 text-[11px]">Suggested CPM</div><div id="est-cpm" class="text-[13px] font-medium mt-0.5">&mdash;</div></div>
        </div>
      </div>
    </div>

    <!-- Live Format Preview with Story Ad / Interstitial Switcher -->
    <div class="sg-card p-5 space-y-4">
      <div class="flex items-center justify-between gap-2">
        <span class="text-[12.5px] font-semibold text-ink">Live Preview</span>
        <div class="flex items-center gap-1 bg-[#F5F5F4] p-1 rounded-full text-[11.5px]">
          <button type="button" id="pv-btn-story" onclick="setPreviewMode('story_ad')" class="px-3 py-1 rounded-full bg-white text-ink font-medium shadow-xs cursor-pointer">Story Ad</button>
          <button type="button" id="pv-btn-int" onclick="setPreviewMode('interstitial')" class="px-3 py-1 rounded-full text-zinc-500 font-medium cursor-pointer">Interstitial</button>
        </div>
      </div>

      <div id="prev-frame" class="transition-all duration-200 rounded-2xl">
        <article id="prev-card" class="bg-white rounded-2xl p-5 shadow-[0_1px_3px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.05] relative">
          <button type="button" id="prev-int-close" class="hidden absolute top-3.5 right-3.5 w-7 h-7 rounded-full bg-[#F5F5F4] text-zinc-500 items-center justify-center text-base leading-none">&times;</button>
          <div class="flex items-center gap-3 pb-3.5 mb-3.5 border-b border-black/[0.05]">
            <div class="sg-mini-book"><div class="p-right"></div><div class="p-cover" id="prev-book" style="background:#007AFF;">B</div></div>
            <div class="min-w-0 pr-6">
              <div id="prev-brand" class="text-[13.5px] font-semibold text-ink truncate">Your Brand</div>
              <div class="text-[11.5px] text-zinc-500 truncate">
                <span id="prev-handle-wrap" class="hidden"><span id="prev-handle"></span> &middot; </span><span class="text-brand-blue font-medium">Sponsored</span>
              </div>
            </div>
          </div>
          <h3 id="prev-headline" class="font-serif text-[19px] font-semibold text-ink leading-snug mb-2">Write a headline readers want to tap</h3>
          <div id="prev-media-wrap" class="hidden w-full h-[170px] rounded-xl overflow-hidden bg-zinc-100 mb-3">
            <img id="prev-media" src="" alt="" class="w-full h-full object-cover">
          </div>
          <p id="prev-body" class="text-[13px] text-zinc-600 leading-relaxed mb-4">Your message appears cleanly alongside relevant stories and partner sites.</p>
          <div class="pt-3 border-t border-black/[0.05] flex items-center justify-between gap-3">
            <span id="prev-domain" class="text-[11.5px] text-zinc-400 truncate">socialgem.net</span>
            <span id="prev-cta" class="inline-flex items-center bg-ink text-white px-4 py-1.5 rounded-full text-[11.5px] font-medium">Learn More</span>
          </div>
        </article>
      </div>
    </div>
  </div>
</form>

<?php
$interestsJson = json_encode($interests, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$extraScripts = "<script>
const MIN_BIDS = { cpc: {$minCpc}, cpm: {$minCpm} };
const INTEREST_ITEMS = {$interestsJson};
let interestPicker = null;
let countryPicker = null;
let selectedJournal = null;
let previewMode = 'story_ad';
let estTimer = null;
let journalTimer = null;

document.addEventListener('DOMContentLoaded', () => {
  interestPicker = SGPickers.createInterestPicker('#interest-picker-root', {
    items: INTEREST_ITEMS,
    onChange: () => runEstimate()
  });
  countryPicker = SGPickers.createCountryPicker('#country-picker-root', {
    onChange: () => runEstimate()
  });
  updatePreview();
  runEstimate();
});

function getObjective() {
  return document.querySelector('input[name=\"objective\"]:checked')?.value || 'traffic';
}

function getSelectedFormats() {
  return Array.from(document.querySelectorAll('input[name=\"formats\"]:checked')).map(el => el.value);
}

function onFormatsChange() {
  const fmts = getSelectedFormats();
  if (!fmts.length) {
    // Keep at least one format selected
    const first = document.querySelector('input[name=\"formats\"]');
    if (first) first.checked = true;
    SGAds.toast('Keep at least one ad format selected', 'info');
  }
  const active = getSelectedFormats();
  if (!active.includes(previewMode) && active.length) {
    setPreviewMode(active[0]);
  }
}

function setPreviewMode(mode) {
  previewMode = mode;
  const isInt = mode === 'interstitial';
  document.getElementById('pv-btn-story').className = !isInt
    ? 'px-3 py-1 rounded-full bg-white text-ink font-medium shadow-xs cursor-pointer'
    : 'px-3 py-1 rounded-full text-zinc-500 font-medium cursor-pointer';
  document.getElementById('pv-btn-int').className = isInt
    ? 'px-3 py-1 rounded-full bg-white text-ink font-medium shadow-xs cursor-pointer'
    : 'px-3 py-1 rounded-full text-zinc-500 font-medium cursor-pointer';
  updatePreview();
}

function onObjectiveChange(obj) {
  const isJournal = obj === 'journal_follows';
  document.getElementById('journal-picker-section').classList.toggle('hidden', !isJournal);
  document.getElementById('brand-fields-row').classList.toggle('hidden', isJournal);
  document.getElementById('cta-url-row').classList.toggle('hidden', isJournal);

  document.getElementById('f-brand').required = !isJournal;
  document.getElementById('f-cta-url').required = !isJournal;

  document.getElementById('f-billing').value = (obj === 'awareness') ? 'cpm' : 'cpc';
  onBillingChange();
  if (isJournal && !selectedJournal) {
    searchJournals('');
  }
  updatePreview();
}

function searchJournals(query) {
  clearTimeout(journalTimer);
  journalTimer = setTimeout(async () => {
    const res = await SGAds.api('api/campaigns.php?action=search_journals&q=' + encodeURIComponent(query || ''));
    if (!res.ok) return;
    const list = res.data.journals || [];
    const box = document.getElementById('journal-results');
    if (!list.length) {
      box.innerHTML = '<div class=\"px-3.5 py-3 text-[12.5px] text-zinc-400\">No Open Journals found</div>';
    } else {
      window.__sgJournalCache = {};
      box.innerHTML = list.map(j => {
        window.__sgJournalCache[j.id] = j;
        const handle = j.username ? '@' + j.username.replace(/^@/, '') : 'Open Journal';
        const tag = Number(j.is_mine) === 1 ? '<span class=\"text-[10.5px] text-brand-blue font-medium\">Yours</span>' : '';
        return '<button type=\"button\" onclick=\"selectJournal(' + j.id + ')\" class=\"w-full text-left px-3.5 py-2.5 hover:bg-black/[0.04] flex items-center justify-between gap-3 cursor-pointer\">' +
          '<div class=\"flex items-center gap-2.5 min-w-0\">' +
            '<span class=\"w-7 h-7 rounded-lg flex items-center justify-center text-white text-xs font-serif font-bold flex-shrink-0\" style=\"background:' + SGAds.escapeHtml(j.color || '#111111') + ';\">' + SGAds.escapeHtml((j.name || 'J').charAt(0).toUpperCase()) + '</span>' +
            '<div class=\"min-w-0\"><div class=\"text-[13px] font-medium text-ink truncate\">' + SGAds.escapeHtml(j.name) + '</div><div class=\"text-[11px] text-zinc-400 truncate\">' + SGAds.escapeHtml(handle) + ' &middot; ' + Number(j.follower_count || 0) + ' followers</div></div>' +
          '</div>' + tag +
        '</button>';
      }).join('');
    }
    box.classList.remove('hidden');
  }, 180);
}

function selectJournal(id) {
  const j = (window.__sgJournalCache || {})[id];
  if (!j) return;
  selectedJournal = j;
  document.getElementById('f-promoted-folder-id').value = j.id;
  document.getElementById('journal-results').classList.add('hidden');
  document.getElementById('journal-search').value = '';
  document.getElementById('sj-color').style.background = j.color || '#111111';
  document.getElementById('sj-color').innerText = (j.name || 'J').charAt(0).toUpperCase();
  document.getElementById('sj-name').innerText = j.name;
  document.getElementById('sj-meta').innerText = (j.username ? '@' + j.username.replace(/^@/,'') + ' · ' : '') + Number(j.follower_count || 0) + ' active followers';
  document.getElementById('selected-journal-card').classList.remove('hidden');
  if (!document.getElementById('f-media-url').value && j.cover_image) {
    document.getElementById('f-media-url').value = j.cover_image;
  }
  updatePreview();
}

function clearSelectedJournal() {
  selectedJournal = null;
  document.getElementById('f-promoted-folder-id').value = '';
  document.getElementById('selected-journal-card').classList.add('hidden');
  searchJournals('');
  updatePreview();
}

function onBillingChange() {
  const m = document.getElementById('f-billing').value;
  const bid = document.getElementById('f-bid');
  bid.min = MIN_BIDS[m];
  if (m === 'cpm' && Number(bid.value) < MIN_BIDS.cpm) bid.value = '2.40';
  if (m === 'cpc' && Number(bid.value) > 2) bid.value = '0.25';
  runEstimate();
}

function debouncedEstimate() { clearTimeout(estTimer); estTimer = setTimeout(runEstimate, 320); }

function collectPlacements() {
  const out = ['tidings'];
  document.querySelectorAll('input[name=\"placements\"]:checked').forEach(el => out.push(el.value));
  return out;
}

async function runEstimate() {
  const res = await SGAds.api('api/estimate.php', {
    method: 'POST',
    body: {
      interest_ids: interestPicker ? interestPicker.getValues() : [],
      countries: countryPicker ? countryPicker.getValues() : [],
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
  const isInt = previewMode === 'interstitial';
  const isJournal = getObjective() === 'journal_follows';
  const frame = document.getElementById('prev-frame');
  const closeBtn = document.getElementById('prev-int-close');
  if (frame) frame.className = isInt ? 'p-4 rounded-2xl bg-ink/80 transition-all duration-200' : 'transition-all duration-200 rounded-2xl';
  if (closeBtn) closeBtn.className = isInt ? 'flex absolute top-3.5 right-3.5 w-7 h-7 rounded-full bg-[#F5F5F4] text-zinc-600 items-center justify-center text-base leading-none' : 'hidden';

  const brand = (isJournal && selectedJournal) ? selectedJournal.name : (document.getElementById('f-brand').value.trim() || 'Your Brand');
  const color = (isJournal && selectedJournal && selectedJournal.color) ? selectedJournal.color : (document.getElementById('f-color').value || '#007AFF');
  document.getElementById('prev-brand').innerText = brand;
  document.getElementById('prev-book').style.background = color;
  document.getElementById('prev-book').innerText = brand.charAt(0).toUpperCase();

  // Handle ONLY shown for Follow Journal objective
  const handleWrap = document.getElementById('prev-handle-wrap');
  if (isJournal && selectedJournal && selectedJournal.username) {
    document.getElementById('prev-handle').innerText = '@' + selectedJournal.username.replace(/^@/, '');
    handleWrap.classList.remove('hidden');
  } else {
    handleWrap.classList.add('hidden');
  }

  document.getElementById('prev-headline').innerText = document.getElementById('f-headline').value.trim() || 'Write a headline readers want to tap';
  document.getElementById('prev-body').innerText = document.getElementById('f-body').value.trim() || 'Your message appears cleanly alongside relevant stories and partner sites.';
  document.getElementById('prev-cta').innerText = isJournal ? 'Follow Journal' : document.getElementById('f-cta-text').value;

  if (isJournal) {
    document.getElementById('prev-domain').innerText = selectedJournal ? ('socialgem.net/@' + (selectedJournal.username || 'journal').replace(/^@/,'')) : 'socialgem.net';
  } else {
    try { document.getElementById('prev-domain').innerText = document.getElementById('f-cta-url').value ? new URL(document.getElementById('f-cta-url').value).hostname : 'socialgem.net'; } catch {}
  }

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
    updatePreview(); SGAds.toast('Media uploaded', 'success');
    document.getElementById('upload-label').innerText = 'Change Media';
  } else {
    SGAds.toast(res.data.error || 'Upload failed', 'error');
    document.getElementById('upload-label').innerText = 'Upload Image / MP4';
  }
}

async function submitCampaign(saveAsDraft) {
  const objective = getObjective();
  const formats = getSelectedFormats();
  if (!formats.length) {
    SGAds.toast('Select at least one ad format', 'error');
    return;
  }
  if (objective === 'journal_follows' && !document.getElementById('f-promoted-folder-id').value) {
    SGAds.toast('Please select an Open Journal to promote', 'error');
    return;
  }

  const btn = document.getElementById('btn-submit');
  btn.disabled = true;
  const res = await SGAds.api('api/campaigns.php?action=create', {
    method: 'POST',
    body: {
      save_as_draft: saveAsDraft,
      campaign_name: document.getElementById('f-name').value.trim(),
      objective,
      placements: collectPlacements(),
      interest_ids: interestPicker ? interestPicker.getValues() : [],
      countries: countryPicker ? countryPicker.getValues() : [],
      audience_mode: document.getElementById('f-mode').value,
      semantic_prompt: document.getElementById('f-semantic').value.trim(),
      formats,
      promoted_folder_id: document.getElementById('f-promoted-folder-id').value ? Number(document.getElementById('f-promoted-folder-id').value) : null,
      brand_name: document.getElementById('f-brand').value.trim(),
      brand_color: document.getElementById('f-color').value,
      headline: document.getElementById('f-headline').value.trim(),
      body: document.getElementById('f-body').value.trim(),
      cta_text: objective === 'journal_follows' ? 'Follow Journal' : document.getElementById('f-cta-text').value,
      cta_url: objective === 'journal_follows' ? '' : document.getElementById('f-cta-url').value.trim(),
      media_url: document.getElementById('f-media-url').value.trim(),
      budget_type: document.getElementById('f-budget-type').value,
      daily_budget_usd: Number(document.getElementById('f-daily-budget').value || 20),
      frequency_cap_day: Number(document.getElementById('f-freq-cap').value || 3),
      billing_model: document.getElementById('f-billing').value,
      bid_amount_usd: Number(document.getElementById('f-bid').value || 0.25),
    }
  });
  btn.disabled = false;
  if (res.ok) {
    SGAds.toast(res.data.message || 'Campaign submitted!', 'success');
    setTimeout(() => location.href = 'campaigns', 650);
  } else {
    SGAds.toast(res.data.error || 'Could not create campaign', 'error');
  }
}

document.getElementById('campaign-form').addEventListener('submit', e => {
  e.preventDefault();
  submitCampaign(false);
});
</script>";
sg_render_app_end('', $extraScripts);
