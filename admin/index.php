<?php
/**
 * SocialGem Ads Platform — Admin Command Center (v2)
 * Full Controls & Toggles, Stripe & Paystack Keys, Ad Queue, Publisher Site Queue
 * (AdSense-style preset rejection reasons), Payouts, Fraud Shield & Auto-Restrictions.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/layout/app_shell.php';

$admin = SGAuth::requireAdminPage('../login.php');
$conn = SGDB::conn();
$tab = strtolower(trim((string)($_GET['tab'] ?? 'controls')));
$settings = SGDB::settings(true);

$pubReasons = SGDB::config()['publisher_rejection_reasons'] ?? [];
$adReasons  = SGDB::config()['ad_rejection_reasons'] ?? [];

$pendingAds    = (int)($conn->query("SELECT COUNT(*) c FROM ad_creatives WHERE review_status='pending'")->fetch_assoc()['c'] ?? 0);
$pendingSites  = (int)($conn->query("SELECT COUNT(*) c FROM ad_publisher_sites WHERE status='pending'")->fetch_assoc()['c'] ?? 0);
$pendingPay    = (int)($conn->query("SELECT COUNT(*) c FROM ad_publisher_payouts WHERE status='pending'")->fetch_assoc()['c'] ?? 0);
$flaggedCnt    = (int)($conn->query("SELECT (SELECT COUNT(*) FROM ad_accounts WHERE is_flagged=1) + (SELECT COUNT(*) FROM ad_publisher_sites WHERE is_flagged=1) c")->fetch_assoc()['c'] ?? 0);
$activeCamps   = (int)($conn->query("SELECT COUNT(*) c FROM ad_campaigns WHERE status='active'")->fetch_assoc()['c'] ?? 0);
$fin           = $conn->query("SELECT COALESCE(SUM(lifetime_spent_usd),0) rev FROM ad_accounts")->fetch_assoc();

sg_render_app_start([
    'title'               => 'Admin Command Center',
    'active'              => 'admin',
    'account'             => $admin,
    'is_admin'            => true,
    'base'                => '../',
    'skip_currency_modal' => true,
]);
?>

<!-- Top Network KPIs -->
<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
  <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Pending Ads</div><div class="text-2xl font-light text-amber-700 mt-1"><?php echo $pendingAds; ?></div></div>
  <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Pending Sites</div><div class="text-2xl font-light text-amber-700 mt-1"><?php echo $pendingSites; ?></div></div>
  <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Pending Payouts</div><div class="text-2xl font-light text-brand-blue mt-1"><?php echo $pendingPay; ?></div></div>
  <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Flagged / Fraud</div><div class="text-2xl font-light text-red-700 mt-1"><?php echo $flaggedCnt; ?></div></div>
  <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Active Camps</div><div class="text-2xl font-light text-emerald-700 mt-1"><?php echo $activeCamps; ?></div></div>
  <div class="sg-card p-4"><div class="text-[10px] font-mono uppercase text-stone-500">Total Revenue</div><div class="text-2xl font-light text-ink mt-1"><?php echo SGDB::fmtMoney($fin['rev'] ?? 0); ?></div></div>
</div>

<!-- Tabs -->
<div class="sg-tab-strip mb-6">
  <?php
  $tabs = [
      'controls'    => 'Controls & Toggles',
      'payments'    => 'Stripe, Paystack & Email',
      'tidings'     => 'Tidings Email Kit',
      'queue'       => "Ad Queue ({$pendingAds})",
      'publishers'  => "Sites ({$pendingSites})",
      'journals'    => 'Open Journals',
      'kyc'         => 'Publisher KYC',
      'payouts'     => "Payouts ({$pendingPay})",
      'house'       => 'House Ads',
      'tickets'     => 'Support Tickets',
      'fraud'       => "Fraud & Flags ({$flaggedCnt})",
      'advertisers' => 'Advertisers',
      'promos'      => 'Promo Codes',
      'updater'     => 'System Updater',
  ];
  foreach ($tabs as $k => $lbl):
    $cls = $tab === $k ? 'bg-ink text-white border-ink' : 'bg-white text-stone-600 border-ink/15 hover:border-ink';
  ?>
    <a href="?tab=<?php echo $k; ?>" class="px-4 py-2 rounded-full text-xs font-semibold border transition-colors <?php echo $cls; ?>"><?php echo SGDB::e($lbl); ?></a>
  <?php endforeach; ?>
</div>

<?php if ($tab === 'controls'): ?>
  <form id="controls-form" class="space-y-6">
    <!-- Master Toggles -->
    <div class="sg-card p-6 space-y-4">
      <h3 class="text-base font-semibold border-b border-ink/10 pb-3">Network Switches &amp; Placements</h3>
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php
        $toggles = [
            ['platform_enabled',            'Master Ad Serving',      'Turn entire ad network ON or OFF', false],
            ['tidings_placement_locked',    'Tidings Placement',      'Locked ON — cannot be disabled', true],
            ['socialgem_app_enabled',       'SocialGem App Feed',     'Serve ads inside SocialGem mobile/web feed', false],
            ['publisher_network_enabled',   'Publisher Network',      'Serve ads on approved partner websites', false],
            ['story_ad_format_enabled',     'Story Ad Format',        'Allow native Story Ads network-wide', false],
            ['interstitial_format_enabled', 'Interstitial Format',    'Allow post-page-load Interstitials', false],
            ['contextual_matching_enabled', 'Contextual Page Engine', 'Analyze page URL & content before serving', false],
            ['geo_targeting_enabled',       'Visitor Geo Matching',   'Match visitor country & location', false],
            ['fraud_shield_enabled',        'Bot & Fraud Shield',     'Block bots, headless traffic & dup clicks', false],
            ['fraud_auto_restrict_enabled', 'Auto-Restrict Scammers', 'Suspend accounts crossing risk threshold', false],
            ['auto_approve_verified',       'Auto-Approve Verified',  'Skip manual queue for verified advertisers', false],
            ['publisher_auto_approve',      'Auto-Approve Sites',     'Skip manual queue for new publisher sites', false],
            ['journal_monetization_enabled','Open Journal Reads',     'Pay creators per completed story read (50+)', false],
            ['require_signed_ad_tokens',    'Signed Click Tokens',    'Require HMAC signatures on clicks & views', false],
            ['rate_limit_enabled',          'API Rate Limiter',       'Block IP floods on serve/track/auth APIs', false],
            ['require_kyc_for_payout',      'Require KYC for Payout', 'Block publisher payouts until KYC verified', false],
            ['gsp_second_price_enabled',    'GSP Second-Price',       'Winner pays $0.01 above runner-up eCPM', false],
            ['intraday_pacing_enabled',     'Smooth 24h Pacing',      'Prevent campaigns burning budget early', false],
            ['house_ads_fallback_enabled',  'House Ads Backfill',     'Fill empty slots with SocialGem promos', false],
            ['vpn_proxy_block_enabled',     'VPN / Datacenter Block', 'Block VPN/proxy/cloud hosting clicks', false],
            ['landing_page_scanner_enabled','Broken URL Scanner',     'Auto-pause ads with 4xx/5xx URLs in cron', false],
            ['tidings_email_ads_enabled',   'Tidings Email Ads',      'Serve tracked Story Ads in newsletters', false],
            ['auto_payout_paystack_enabled','Paystack Auto-Payout',   'Enable 1-click Paystack Transfer payouts', false],
            ['ai_premoderation_enabled',    'AI Pre-Moderation',      'Auto-flag scams & policy violations on submit', false],
            ['async_event_queue_enabled',   'Async Event Queue',      'Buffer high-volume tracking writes for cron', false],
            ['openrtb_enabled',             'OpenRTB 2.5 DSPs',       'Fan out unmatched publisher slots to DSPs', false],
            ['gdpr_consent_banner_enabled', 'GDPR / Ad Choices',      'Show privacy & opt-out controls on ad tags', false],
        ];
        foreach ($toggles as $t):
          $val = $t[3] ? '1' : ($settings[$t[0]] ?? '0');
        ?>
          <div class="flex items-start justify-between gap-3 p-4 rounded-2xl bg-paper border border-ink/[0.08] <?php echo $t[3] ? 'opacity-85' : ''; ?>">
            <div>
              <div class="text-xs font-semibold text-ink"><?php echo $t[1]; ?> <?php if ($t[3]): ?><span class="text-[10px] font-mono text-brand-blue">LOCKED</span><?php endif; ?></div>
              <div class="text-[11px] text-stone-500 mt-0.5"><?php echo $t[2]; ?></div>
            </div>
            <label class="sg-switch">
              <input type="checkbox" data-toggle-key="<?php echo $t[0]; ?>" <?php echo $val === '1' ? 'checked' : ''; ?> <?php echo $t[3] ? 'disabled' : ''; ?>>
              <span class="sg-switch-slider"></span>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Pricing, Publisher Economics & Fraud Thresholds -->
    <div class="sg-card p-6 space-y-4">
      <h3 class="text-base font-semibold border-b border-ink/10 pb-3">Pricing Floors, Publisher Economics &amp; Fraud Guard Thresholds</h3>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <?php
        $nums = [
            'min_cpc_usd'                   => 'Min CPC Bid (USD)',
            'min_cpm_usd'                   => 'Min CPM Bid (USD)',
            'min_daily_budget_usd'          => 'Min Daily Budget (USD)',
            'min_deposit_usd'               => 'Min Deposit (USD)',
            'publisher_rev_share_pct'       => 'Publisher Rev Share (%)',
            'publisher_min_payout_usd'      => 'Publisher Min Payout ($)',
            'publisher_net_days'            => 'Net Payout Days',
            'feed_ad_interval'              => 'Feed Ad Interval (Stories)',
            'fraud_risk_restrict_threshold' => 'Auto-Restrict Risk (0-100)',
            'fraud_ctr_spike_pct'           => 'CTR Spike Flag (%)',
            'fraud_max_clicks_ip_hour'      => 'Max Clicks / IP / Hour',
            'fraud_min_click_delay_ms'      => 'Min Click Delay (ms)',
            'journal_min_followers'         => 'Journal Min Followers',
            'journal_base_rate_usd'         => 'Journal Base Read ($)',
            'journal_tier1_multiplier'      => 'Tier 1 Geo Multiplier',
            'journal_tier2_multiplier'      => 'Tier 2 Geo Multiplier',
            'journal_tier3_multiplier'      => 'Tier 3 Geo Multiplier',
            'journal_min_read_seconds'      => 'Min Read Duration (s)',
        ];
        foreach ($nums as $k => $lbl): ?>
          <div>
            <label class="sg-label"><?php echo $lbl; ?></label>
            <input type="text" data-setting-key="<?php echo $k; ?>" value="<?php echo SGDB::e($settings[$k] ?? ''); ?>" class="sg-input font-mono text-xs">
          </div>
        <?php endforeach; ?>
      </div>
      <div class="flex justify-end pt-2">
        <button type="submit" class="sg-btn sg-btn-primary px-8">Save All Network Controls</button>
      </div>
    </div>
  </form>

<?php elseif ($tab === 'payments'): ?>
  <form id="payments-form" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Stripe -->
    <div class="sg-card p-6 space-y-4">
      <div class="flex items-center justify-between border-b border-ink/10 pb-3">
        <div>
          <h3 class="text-base font-semibold">Stripe (Global USD)</h3>
          <p class="text-xs text-stone-500">Credit &amp; debit card checkout for global advertisers</p>
        </div>
        <label class="sg-switch" title="Enable Stripe">
          <input type="checkbox" data-toggle-key="stripe_enabled" <?php echo ($settings['stripe_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>>
          <span class="sg-switch-slider"></span>
        </label>
      </div>
      <div><label class="sg-label">Publishable Key</label><input type="text" data-setting-key="stripe_publishable_key" value="<?php echo SGDB::e($settings['stripe_publishable_key'] ?? ''); ?>" placeholder="pk_live_..." class="sg-input font-mono text-xs"></div>
      <div><label class="sg-label">Secret Key</label><input type="password" data-setting-key="stripe_secret_key" value="<?php echo SGDB::e($settings['stripe_secret_key'] ?? ''); ?>" placeholder="sk_live_..." class="sg-input font-mono text-xs"></div>
      <div><label class="sg-label">Webhook Signing Secret</label><input type="password" data-setting-key="stripe_webhook_secret" value="<?php echo SGDB::e($settings['stripe_webhook_secret'] ?? ''); ?>" placeholder="whsec_..." class="sg-input font-mono text-xs"></div>
      <p class="text-[11px] font-mono text-stone-400">Webhook URL: /api/payments.php?action=stripe_webhook</p>
    </div>

    <!-- Paystack -->
    <div class="sg-card p-6 space-y-4">
      <div class="flex items-center justify-between border-b border-ink/10 pb-3">
        <div>
          <h3 class="text-base font-semibold">Paystack (Nigeria — NGN / USD)</h3>
          <p class="text-xs text-stone-500">Local cards, bank transfer &amp; USSD for NG advertisers</p>
        </div>
        <label class="sg-switch" title="Enable Paystack">
          <input type="checkbox" data-toggle-key="paystack_enabled" <?php echo ($settings['paystack_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>>
          <span class="sg-switch-slider"></span>
        </label>
      </div>
      <div><label class="sg-label">Public Key</label><input type="text" data-setting-key="paystack_public_key" value="<?php echo SGDB::e($settings['paystack_public_key'] ?? ''); ?>" placeholder="pk_live_..." class="sg-input font-mono text-xs"></div>
      <div><label class="sg-label">Secret Key</label><input type="password" data-setting-key="paystack_secret_key" value="<?php echo SGDB::e($settings['paystack_secret_key'] ?? ''); ?>" placeholder="sk_live_..." class="sg-input font-mono text-xs"></div>
      <div><label class="sg-label">USD → NGN Exchange Rate</label><input type="number" step="1" data-setting-key="usd_to_ngn_rate" value="<?php echo SGDB::e($settings['usd_to_ngn_rate'] ?? '1600'); ?>" class="sg-input font-mono text-xs"></div>
      <p class="text-[11px] font-mono text-stone-400">Webhook URL: /api/payments.php?action=paystack_webhook</p>
    </div>

    <!-- Email & Cron Security -->
    <div class="lg:col-span-2 sg-card p-6 space-y-4">
      <div class="flex items-center justify-between border-b border-ink/10 pb-3">
        <div>
          <h3 class="text-base font-semibold">Transactional Email &amp; API Secrets</h3>
          <p class="text-xs text-stone-500">Send branded HTML emails via Resend or PHP mail(), and secure cron &amp; app read endpoints</p>
        </div>
        <label class="sg-switch" title="Enable Emails">
          <input type="checkbox" data-toggle-key="email_enabled" <?php echo ($settings['email_enabled'] ?? '1') === '1' ? 'checked' : ''; ?>>
          <span class="sg-switch-slider"></span>
        </label>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div><label class="sg-label">Email Provider</label><input type="text" data-setting-key="email_provider" value="<?php echo SGDB::e($settings['email_provider'] ?? 'php_mail'); ?>" placeholder="php_mail or resend" class="sg-input font-mono text-xs"></div>
        <div><label class="sg-label">Resend API Key</label><input type="password" data-setting-key="resend_api_key" value="<?php echo SGDB::e($settings['resend_api_key'] ?? ''); ?>" placeholder="re_..." class="sg-input font-mono text-xs"></div>
        <div><label class="sg-label">App Read API Secret</label><input type="password" data-setting-key="app_read_api_secret" value="<?php echo SGDB::e($settings['app_read_api_secret'] ?? ''); ?>" placeholder="Optional X-SG-App-Secret" class="sg-input font-mono text-xs"></div>
        <div><label class="sg-label">Cron Secret Key</label><input type="text" data-setting-key="cron_secret_key" value="<?php echo SGDB::e($settings['cron_secret_key'] ?? ''); ?>" class="sg-input font-mono text-xs"></div>
      </div>
    </div>

    <div class="lg:col-span-2 flex justify-end">
      <button type="submit" class="sg-btn sg-btn-primary px-8">Save Keys &amp; Settings</button>
    </div>
  </form>

<?php elseif ($tab === 'tidings'):
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $host = $_SERVER['HTTP_HOST'] ?? 'ads.socialgem.net';
  $baseDir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
  $emailApiUrl = "{$scheme}://{$host}{$baseDir}/api/email_ad.php";
?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-6 sg-card p-6 space-y-4">
      <div class="text-[10.5px] font-mono uppercase tracking-[0.2em] text-brand-blue">Tidings Newsletter Integration</div>
      <h3 class="font-serif text-2xl font-bold">Embed Tracked Story Ads in Email</h3>
      <p class="text-xs text-stone-600 leading-relaxed">When sending your Tidings newsletter, call our Email Ad endpoint for each subscriber. It returns an email-client-safe HTML table card with a signed 1×1 impression pixel and verified click redirector — all impressions &amp; clicks automatically appear under <strong>Tidings</strong> in Advertiser Analytics.</p>

      <div>
        <div class="flex items-center justify-between mb-1"><span class="sg-label mb-0">PHP Newsletter Sender Snippet</span><button type="button" onclick="SGAds.copyText(document.getElementById('tidings-php').innerText,'PHP snippet copied!')" class="text-xs font-semibold text-brand-blue cursor-pointer">Copy</button></div>
        <pre id="tidings-php" class="bg-ink text-green-300 text-[11px] p-4 rounded-2xl overflow-x-auto">$adHtml = @file_get_contents("<?php echo SGDB::e($emailApiUrl); ?>?format=html&amp;country=" . urlencode($subscriberCountry) . "&amp;user_id=" . urlencode($subscriberId) . "&amp;topic=" . urlencode($issueTopic));
// Insert $adHtml directly inside your newsletter HTML body!</pre>
      </div>

      <div>
        <div class="flex items-center justify-between mb-1"><span class="sg-label mb-0">JSON Endpoint (For Custom Templates)</span><button type="button" onclick="SGAds.copyText('<?php echo SGDB::e($emailApiUrl); ?>?format=json&country=US','URL copied!')" class="text-xs font-semibold text-brand-blue cursor-pointer">Copy</button></div>
        <div class="font-mono text-xs bg-paper p-3 rounded-xl border border-ink/10 break-all"><?php echo SGDB::e($emailApiUrl); ?>?format=json&amp;country=US&amp;topic=technology</div>
      </div>
    </div>

    <div class="lg:col-span-6 sg-card p-6 space-y-3">
      <div class="flex items-center justify-between">
        <h3 class="text-sm font-semibold">Live Email Ad Preview</h3>
        <button type="button" onclick="loadEmailPreview()" class="sg-btn sg-btn-outline sg-btn-sm">Refresh Preview</button>
      </div>
      <div id="email-ad-preview" class="bg-paper rounded-2xl p-4 border border-ink/10 min-h-[240px]">Loading live email card...</div>
    </div>
  </div>
  <script>
    async function loadEmailPreview() {
      const box = document.getElementById('email-ad-preview');
      const r = await fetch('../api/email_ad.php?format=html&topic=technology');
      const html = await r.text();
      box.innerHTML = html || '<div class="text-xs text-stone-400 text-center py-10">No approved Story Ads or House Ads available yet.</div>';
    }
    document.addEventListener('DOMContentLoaded', loadEmailPreview);
  </script>

<?php elseif ($tab === 'house'):
  $houseAds = SGDB::tableExists('ad_house_ads') ? $conn->query("SELECT * FROM ad_house_ads ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC) : [];
?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="house-form" class="lg:col-span-4 sg-card p-6 space-y-3.5 h-fit">
      <h3 class="text-sm font-semibold">Add House / Backfill Ad</h3>
      <select id="h-fmt" class="sg-select text-xs"><option value="story_ad">Story Ad</option><option value="interstitial">Interstitial</option></select>
      <input id="h-hl" type="text" required placeholder="Headline" class="sg-input">
      <textarea id="h-bd" rows="3" required placeholder="Copy..." class="sg-textarea"></textarea>
      <input id="h-cta" type="text" value="Learn More" class="sg-input">
      <input id="h-url" type="url" value="https://ads.socialgem.net" class="sg-input">
      <button type="submit" class="sg-btn sg-btn-primary w-full">Save House Ad</button>
    </form>
    <div class="lg:col-span-8 sg-card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="sg-table">
          <thead><tr><th>Headline</th><th>Format</th><th>Impr.</th><th>Status</th><th class="text-right">Action</th></tr></thead>
          <tbody>
            <?php foreach ($houseAds as $h): ?>
              <tr>
                <td class="text-xs font-semibold"><?php echo SGDB::e($h['headline']); ?></td>
                <td class="text-xs font-mono"><?php echo SGDB::e($h['format']); ?></td>
                <td class="text-xs font-mono"><?php echo number_format((int)$h['impressions']); ?></td>
                <td><span class="sg-badge <?php echo $h['is_active']?'sg-badge-active':'sg-badge-paused'; ?>"><?php echo $h['is_active']?'Active':'Paused'; ?></span></td>
                <td class="text-right"><button onclick="toggleHouse(<?php echo (int)$h['id']; ?>)" class="sg-btn sg-btn-outline sg-btn-sm">Toggle</button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'tickets'):
  $tks = SGDB::tableExists('ad_support_tickets') ? $conn->query("SELECT t.*, acc.username FROM ad_support_tickets t INNER JOIN ad_accounts acc ON acc.id = t.account_id ORDER BY FIELD(t.status,'open','awaiting_user','resolved','closed'), t.updated_at DESC LIMIT 60")->fetch_all(MYSQLI_ASSOC) : [];
?>
  <div class="sg-card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="sg-table">
        <thead><tr><th>ID</th><th>User</th><th>Category</th><th>Subject</th><th>Status</th><th class="text-right">Reply</th></tr></thead>
        <tbody>
          <?php if (empty($tks)): ?><tr><td colspan="6" class="text-center py-10 text-xs text-stone-400">No support tickets.</td></tr><?php endif; ?>
          <?php foreach ($tks as $t): ?>
            <tr>
              <td class="font-mono text-xs">#<?php echo (int)$t['id']; ?></td>
              <td class="text-xs font-mono">@<?php echo SGDB::e($t['username']); ?></td>
              <td class="text-xs"><?php echo SGDB::e(str_replace('_',' ',$t['category'])); ?></td>
              <td class="text-xs font-semibold"><?php echo SGDB::e($t['subject']); ?></td>
              <td><span class="sg-badge sg-badge-<?php echo $t['status']==='resolved'?'active':'pending'; ?>"><?php echo SGDB::e($t['status']); ?></span></td>
              <td class="text-right"><button onclick="adminReplyTicket(<?php echo (int)$t['id']; ?>)" class="sg-btn sg-btn-primary sg-btn-sm">Reply / Resolve</button></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($tab === 'queue'):
  $queue = $conn->query("
      SELECT cr.*, camp.name AS campaign_name, camp.daily_budget_usd, s.billing_model, s.bid_amount_usd, acc.display_name, acc.username
      FROM ad_creatives cr
      INNER JOIN ad_campaigns camp ON camp.id = cr.campaign_id
      INNER JOIN ad_sets s ON s.id = cr.ad_set_id
      INNER JOIN ad_accounts acc ON acc.id = cr.account_id
      WHERE cr.review_status IN ('pending','changes_requested')
      ORDER BY cr.created_at ASC LIMIT 50
  ")->fetch_all(MYSQLI_ASSOC);
?>
  <div class="space-y-5">
    <?php if (empty($queue)): ?>
      <div class="sg-card p-12 text-center text-stone-500 text-sm">No ads waiting for review.</div>
    <?php else: foreach ($queue as $ad): ?>
      <div class="sg-card p-6 grid grid-cols-1 lg:grid-cols-12 gap-6" id="ad-card-<?php echo (int)$ad['id']; ?>">
        <div class="lg:col-span-6 space-y-2.5">
          <div class="flex justify-between items-center">
            <span class="text-xs font-semibold"><?php echo SGDB::e($ad['brand_name']); ?> <span class="text-stone-400 font-mono">@<?php echo SGDB::e($ad['brand_handle']); ?></span></span>
            <span class="sg-badge sg-badge-blue"><?php echo $ad['format'] === 'interstitial' ? 'Interstitial' : 'Story Ad'; ?></span>
          </div>
          <h4 class="font-serif text-xl font-bold"><?php echo SGDB::e($ad['headline']); ?></h4>
          <?php if (!empty($ad['media_url'])): ?><img src="<?php echo SGDB::e($ad['media_url']); ?>" class="w-full h-40 object-cover rounded-2xl"><?php endif; ?>
          <p class="text-sm text-stone-600"><?php echo SGDB::e($ad['body']); ?></p>
          <a href="<?php echo SGDB::e($ad['cta_url']); ?>" target="_blank" class="text-xs font-mono text-brand-blue underline break-all"><?php echo SGDB::e($ad['cta_url']); ?></a>
        </div>
        <div class="lg:col-span-6 lg:border-l border-ink/10 lg:pl-6 space-y-3 flex flex-col justify-between">
          <div class="space-y-3">
            <div class="text-xs font-mono bg-paper p-3 rounded-xl border border-ink/[0.06]">
              <?php echo SGDB::e($ad['campaign_name']); ?> &bull; <?php echo SGDB::fmtMoney($ad['daily_budget_usd']); ?>/d &bull; <?php echo SGDB::fmtMoney($ad['bid_amount_usd']); ?> <?php echo strtoupper(SGDB::e($ad['billing_model'])); ?>
            </div>
            <div>
              <label class="sg-label">Preset Rejection Reason (Optional)</label>
              <select id="ad-reason-<?php echo (int)$ad['id']; ?>" class="sg-select text-xs">
                <option value="">None / Custom note</option>
                <?php foreach ($adReasons as $rc => $rl): ?><option value="<?php echo SGDB::e($rc); ?>"><?php echo SGDB::e($rl); ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="grid grid-cols-3 gap-2">
              <input id="ad-note-<?php echo (int)$ad['id']; ?>" type="text" placeholder="Custom note..." class="sg-input col-span-2 text-xs">
              <input id="ad-qs-<?php echo (int)$ad['id']; ?>" type="number" step="0.5" min="1" max="10" value="<?php echo SGDB::e($ad['quality_score']); ?>" class="sg-input text-xs" title="Quality Score">
            </div>
          </div>
          <div class="flex flex-wrap gap-2">
            <button onclick="reviewAd(<?php echo (int)$ad['id']; ?>,'approved')" class="sg-btn sg-btn-primary sg-btn-sm">Approve</button>
            <button onclick="reviewAd(<?php echo (int)$ad['id']; ?>,'changes_requested')" class="sg-btn sg-btn-outline sg-btn-sm">Request Changes</button>
            <button onclick="reviewAd(<?php echo (int)$ad['id']; ?>,'rejected')" class="sg-btn sg-btn-danger sg-btn-sm">Reject</button>
          </div>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>

<?php elseif ($tab === 'publishers'):
  $sites = $conn->query("SELECT s.*, acc.display_name, acc.username FROM ad_publisher_sites s INNER JOIN ad_accounts acc ON acc.id = s.account_id ORDER BY FIELD(s.status,'pending','changes_requested','suspended','approved','rejected'), s.id DESC LIMIT 80")->fetch_all(MYSQLI_ASSOC);
?>
  <div class="space-y-4">
    <?php if (empty($sites)): ?>
      <div class="sg-card p-12 text-center text-stone-500 text-sm">No publisher sites submitted yet.</div>
    <?php else: foreach ($sites as $s): ?>
      <div class="sg-card p-5 grid grid-cols-1 lg:grid-cols-12 gap-4 items-center">
        <div class="lg:col-span-5">
          <div class="flex items-center gap-2">
            <a href="https://<?php echo SGDB::e($s['domain']); ?>" target="_blank" class="font-semibold text-base text-ink hover:text-brand-blue"><?php echo SGDB::e($s['domain']); ?></a>
            <span class="sg-badge sg-badge-<?php echo SGDB::e($s['status']); ?>"><?php echo SGDB::e($s['status']); ?></span>
          </div>
          <div class="text-xs text-stone-500 mt-1"><?php echo SGDB::e($s['site_name']); ?> &bull; <?php echo SGDB::e($s['category']); ?> &bull; <?php echo SGDB::e($s['monthly_pageviews_est']); ?> PV/mo &bull; Owner: @<?php echo SGDB::e($s['username']); ?></div>
          <div class="text-[11px] font-mono text-stone-500 mt-1">Risk: <strong><?php echo (int)$s['risk_score']; ?>/100</strong> &bull; Clicks: <?php echo (int)$s['total_clicks']; ?> &bull; Invalid: <?php echo (int)$s['total_invalid_clicks']; ?> &bull; Earned: <?php echo SGDB::fmtMoney($s['total_earnings_usd']); ?></div>
        </div>
        <div class="lg:col-span-7 flex flex-wrap items-center gap-2 justify-end">
          <select id="pub-reason-<?php echo (int)$s['id']; ?>" class="sg-select w-auto min-w-[220px] text-xs py-2">
            <option value="">Select rejection reason...</option>
            <?php foreach ($pubReasons as $rc => $rl): ?><option value="<?php echo SGDB::e($rc); ?>"><?php echo SGDB::e($rl); ?></option><?php endforeach; ?>
          </select>
          <button onclick="reviewSite(<?php echo (int)$s['id']; ?>,'approved')" class="sg-btn sg-btn-primary sg-btn-sm">Approve</button>
          <button onclick="reviewSite(<?php echo (int)$s['id']; ?>,'rejected')" class="sg-btn sg-btn-danger sg-btn-sm">Reject</button>
          <button onclick="reviewSite(<?php echo (int)$s['id']; ?>,'suspended')" class="sg-btn sg-btn-outline sg-btn-sm">Suspend</button>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>

<?php elseif ($tab === 'journals'):
  $jRows = SGDB::tableExists('ad_journal_monetization')
      ? $conn->query("SELECT jm.*, acc.username, acc.display_name FROM ad_journal_monetization jm INNER JOIN ad_accounts acc ON acc.id = jm.account_id ORDER BY jm.total_earnings_usd DESC, jm.id DESC LIMIT 100")->fetch_all(MYSQLI_ASSOC)
      : [];
?>
  <div class="sg-card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="sg-table">
        <thead><tr><th>Open Journal</th><th>Creator</th><th>Category</th><th>Paid Reads</th><th>Invalid</th><th>Earned</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
          <?php if (empty($jRows)): ?><tr><td colspan="8" class="text-center py-10 text-xs text-stone-400">No Open Journals enrolled yet.</td></tr><?php endif; ?>
          <?php foreach ($jRows as $j): ?>
            <tr>
              <td class="font-semibold text-xs"><?php echo SGDB::e($j['folder_name']); ?> <span class="text-stone-400 font-mono">#<?php echo (int)$j['folder_id']; ?></span></td>
              <td class="text-xs">@<?php echo SGDB::e($j['username']); ?></td>
              <td>
                <select id="jm-cat-<?php echo (int)$j['id']; ?>" class="sg-select py-1.5 text-xs w-auto">
                  <?php foreach (['General','Technology','Finance','Business','Health','Education','Travel','Lifestyle','Culture','Entertainment'] as $cat): ?>
                    <option <?php echo $j['category'] === $cat ? 'selected' : ''; ?>><?php echo $cat; ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td class="font-mono text-xs"><?php echo number_format((int)$j['total_paid_reads']); ?></td>
              <td class="font-mono text-xs text-red-600"><?php echo number_format((int)$j['total_invalid_reads']); ?></td>
              <td class="font-mono text-xs font-semibold"><?php echo SGDB::fmtMoney($j['total_earnings_usd']); ?></td>
              <td><span class="sg-badge sg-badge-<?php echo SGDB::e($j['status']); ?>"><?php echo SGDB::e($j['status']); ?></span></td>
              <td class="text-right whitespace-nowrap space-x-1">
                <button onclick="reviewJournal(<?php echo (int)$j['id']; ?>,'approved')" class="sg-btn sg-btn-primary sg-btn-sm">Save / Approve</button>
                <button onclick="reviewJournal(<?php echo (int)$j['id']; ?>,'suspended')" class="sg-btn sg-btn-danger sg-btn-sm">Suspend</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($tab === 'kyc'):
  $kRows = SGDB::tableExists('ad_publisher_kyc')
      ? $conn->query("SELECT k.*, acc.username FROM ad_publisher_kyc k INNER JOIN ad_accounts acc ON acc.id = k.account_id ORDER BY FIELD(k.status,'pending','verified','rejected'), k.id DESC LIMIT 80")->fetch_all(MYSQLI_ASSOC)
      : [];
?>
  <div class="sg-card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="sg-table">
        <thead><tr><th>Publisher</th><th>Legal Name / Entity</th><th>Country / ID</th><th>Payout Details</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
          <?php if (empty($kRows)): ?><tr><td colspan="6" class="text-center py-10 text-xs text-stone-400">No KYC submissions yet.</td></tr><?php endif; ?>
          <?php foreach ($kRows as $k): ?>
            <tr>
              <td class="font-mono text-xs">@<?php echo SGDB::e($k['username']); ?></td>
              <td class="text-xs"><strong><?php echo SGDB::e($k['legal_name']); ?></strong> <span class="text-stone-400">(<?php echo SGDB::e($k['entity_type']); ?>)</span></td>
              <td class="text-xs font-mono"><?php echo SGDB::e($k['country'] . ' · ' . $k['id_type'] . ' *' . $k['id_number_last4']); ?></td>
              <td class="text-xs"><?php echo SGDB::e(strtoupper($k['payout_method']) . ': ' . $k['payout_details']); ?></td>
              <td><span class="sg-badge sg-badge-<?php echo $k['status']==='verified'?'active':($k['status']==='rejected'?'rejected':'pending'); ?>"><?php echo SGDB::e($k['status']); ?></span></td>
              <td class="text-right whitespace-nowrap space-x-1">
                <button onclick="reviewKyc(<?php echo (int)$k['id']; ?>,'verified')" class="sg-btn sg-btn-primary sg-btn-sm">Verify</button>
                <button onclick="reviewKyc(<?php echo (int)$k['id']; ?>,'rejected')" class="sg-btn sg-btn-danger sg-btn-sm">Reject</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($tab === 'payouts'):
  $payouts = $conn->query("SELECT p.*, acc.display_name, acc.username FROM ad_publisher_payouts p INNER JOIN ad_accounts acc ON acc.id = p.account_id ORDER BY FIELD(p.status,'pending','approved','paid','rejected'), p.id DESC LIMIT 80")->fetch_all(MYSQLI_ASSOC);
?>
  <div class="sg-card overflow-hidden">
    <div class="overflow-x-auto">
    <table class="sg-table">
      <thead><tr><th>Date</th><th>Publisher</th><th>Method / Destination</th><th>Amount</th><th>Status</th><th class="text-right">Action</th></tr></thead>
      <tbody>
        <?php foreach ($payouts as $p): ?>
          <tr>
            <td class="font-mono text-xs text-stone-500"><?php echo SGDB::e($p['requested_at']); ?></td>
            <td class="text-xs font-semibold"><?php echo SGDB::e($p['display_name'] ?: $p['username']); ?></td>
            <td class="text-xs"><?php echo SGDB::e(strtoupper($p['payout_method']) . ': ' . $p['payout_destination']); ?></td>
            <td class="font-mono text-xs font-semibold"><?php echo SGDB::fmtMoney($p['amount_usd']); ?></td>
            <td><span class="sg-badge sg-badge-<?php echo SGDB::e($p['status']); ?>"><?php echo SGDB::e($p['status']); ?></span></td>
            <td class="text-right space-x-1 whitespace-nowrap">
              <?php if ($p['status'] === 'pending'): ?>
                <button onclick="disbursePaystack(<?php echo (int)$p['id']; ?>)" class="sg-btn sg-btn-blue sg-btn-sm">Paystack Transfer</button>
                <button onclick="processPayout(<?php echo (int)$p['id']; ?>,'paid')" class="sg-btn sg-btn-primary sg-btn-sm">Mark Paid</button>
                <button onclick="processPayout(<?php echo (int)$p['id']; ?>,'rejected')" class="sg-btn sg-btn-danger sg-btn-sm">Decline</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>

<?php elseif ($tab === 'fraud'):
  $flagSites = $conn->query("SELECT id, domain, risk_score, flag_reason, status FROM ad_publisher_sites WHERE is_flagged = 1 OR risk_score >= 30 ORDER BY risk_score DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);
  $flagAccs = $conn->query("SELECT id, username, display_name, risk_score, flag_reason, status FROM ad_accounts WHERE is_flagged = 1 OR risk_score >= 30 ORDER BY risk_score DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);
  $logs = $conn->query("SELECT * FROM ad_fraud_logs ORDER BY id DESC LIMIT 60")->fetch_all(MYSQLI_ASSOC);
?>
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="sg-card overflow-hidden">
      <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-sm font-semibold text-red-700">Flagged Publisher Sites</h3></div>
      <table class="sg-table">
        <thead><tr><th>Domain</th><th>Risk</th><th>Reason</th><th class="text-right">Action</th></tr></thead>
        <tbody>
          <?php foreach ($flagSites as $fs): ?>
            <tr><td class="text-xs font-semibold"><?php echo SGDB::e($fs['domain']); ?></td><td class="font-mono text-xs text-red-600 font-bold"><?php echo (int)$fs['risk_score']; ?></td><td class="text-xs text-stone-500"><?php echo SGDB::e($fs['flag_reason']); ?></td><td class="text-right"><button onclick="clearFlag('site',<?php echo (int)$fs['id']; ?>)" class="sg-btn sg-btn-outline sg-btn-sm">Clear &amp; Restore</button></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="sg-card overflow-hidden">
      <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-sm font-semibold text-red-700">Flagged Accounts</h3></div>
      <table class="sg-table">
        <thead><tr><th>User</th><th>Risk</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
          <?php foreach ($flagAccs as $fa): ?>
            <tr><td class="text-xs font-semibold">@<?php echo SGDB::e($fa['username']); ?></td><td class="font-mono text-xs text-red-600 font-bold"><?php echo (int)$fa['risk_score']; ?></td><td><span class="sg-badge sg-badge-<?php echo SGDB::e($fa['status']); ?>"><?php echo SGDB::e($fa['status']); ?></span></td><td class="text-right"><button onclick="clearFlag('account',<?php echo (int)$fa['id']; ?>)" class="sg-btn sg-btn-outline sg-btn-sm">Clear &amp; Restore</button></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="sg-card overflow-hidden">
    <div class="px-5 py-3.5 border-b border-ink/10"><h3 class="text-sm font-semibold">Recent Fraud Guard Blocks</h3></div>
    <table class="sg-table">
      <thead><tr><th>Time</th><th>Reason</th><th>Action Taken</th><th>Sev.</th><th>Details</th></tr></thead>
      <tbody>
        <?php foreach ($logs as $l): ?>
          <tr><td class="font-mono text-[11px] text-stone-500"><?php echo SGDB::e($l['created_at']); ?></td><td class="font-mono text-xs"><?php echo SGDB::e($l['reason']); ?></td><td class="text-xs font-semibold"><?php echo SGDB::e($l['action_taken'] ?? 'click_blocked'); ?></td><td><span class="sg-badge sg-badge-<?php echo $l['severity']==='high'?'rejected':'pending'; ?>"><?php echo SGDB::e($l['severity']); ?></span></td><td class="text-xs text-stone-500 max-w-[300px] truncate"><?php echo SGDB::e($l['details']); ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

<?php elseif ($tab === 'advertisers'):
  $advs = $conn->query("SELECT * FROM ad_accounts ORDER BY id DESC LIMIT 80")->fetch_all(MYSQLI_ASSOC);
?>
  <div class="sg-card overflow-hidden">
    <div class="overflow-x-auto">
    <table class="sg-table">
      <thead><tr><th>Account</th><th>Country / Currency</th><th>Wallet</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($advs as $a): ?>
          <tr>
            <td><div class="font-semibold text-xs"><?php echo SGDB::e($a['display_name']); ?></div><div class="text-[11px] font-mono text-stone-500">@<?php echo SGDB::e($a['username']); ?></div></td>
            <td class="font-mono text-xs"><?php echo SGDB::e(($a['country'] ?: 'US') . ' / ' . ($a['billing_currency'] ?: 'USD')); ?></td>
            <td class="font-mono text-xs font-semibold"><?php echo SGDB::fmtMoney($a['wallet_balance_usd']); ?></td>
            <td><span class="sg-badge sg-badge-<?php echo SGDB::e($a['status']); ?>"><?php echo SGDB::e($a['status']); ?></span></td>
            <td class="text-right space-x-1 whitespace-nowrap">
              <button onclick="creditWallet(<?php echo (int)$a['id']; ?>)" class="sg-btn sg-btn-outline sg-btn-sm">Credit $</button>
              <button onclick="accOp(<?php echo (int)$a['id']; ?>,'unlock_currency')" class="sg-btn sg-btn-outline sg-btn-sm">Unlock Curr</button>
              <button onclick="accOp(<?php echo (int)$a['id']; ?>,'<?php echo $a['status']==='suspended'?'activate':'suspend'; ?>')" class="sg-btn sg-btn-danger sg-btn-sm"><?php echo $a['status']==='suspended'?'Restore':'Suspend'; ?></button>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>

<?php elseif ($tab === 'updater'): ?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Left: GitHub Repository Settings -->
    <form id="updater-cfg-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
      <div class="border-b border-ink/10 pb-3">
        <div class="text-[10px] font-mono uppercase tracking-[0.2em] text-brand-blue">GitHub Sync</div>
        <h3 class="text-base font-semibold mt-0.5">Repository Configuration</h3>
        <p class="text-xs text-stone-500 mt-0.5">Connect your GitHub repository to enable 1-click platform &amp; database updates. Your <code>config/config.php</code> and <code>uploads/</code> are always preserved.</p>
      </div>
      <div><label class="sg-label">GitHub Owner / Org</label><input type="text" data-setting-key="github_repo_owner" value="<?php echo SGDB::e($settings['github_repo_owner'] ?? ''); ?>" placeholder="your-github-username" class="sg-input font-mono text-xs"></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="sg-label">Repository Name</label><input type="text" data-setting-key="github_repo_name" value="<?php echo SGDB::e($settings['github_repo_name'] ?? 'SocialGemADS'); ?>" class="sg-input font-mono text-xs"></div>
        <div><label class="sg-label">Branch</label><input type="text" data-setting-key="github_branch" value="<?php echo SGDB::e($settings['github_branch'] ?? 'main'); ?>" class="sg-input font-mono text-xs"></div>
      </div>
      <div><label class="sg-label">Personal Access Token (Private Repos Only)</label><input type="password" data-setting-key="github_token" value="<?php echo SGDB::e($settings['github_token'] ?? ''); ?>" placeholder="ghp_... (leave blank for public repo)" class="sg-input font-mono text-xs"></div>
      <button type="submit" class="sg-btn sg-btn-primary w-full">Save GitHub Settings</button>
    </form>

    <!-- Right: Live Update Status & 1-Click Controls -->
    <div class="lg:col-span-7 space-y-5">
      <div class="bg-ink text-white rounded-[24px] p-6 relative overflow-hidden space-y-5">
        <div class="pointer-events-none absolute inset-0 dot-canvas-dark opacity-[0.07]"></div>
        <div class="relative z-10 flex flex-wrap items-center justify-between gap-3">
          <div>
            <div class="text-[10px] font-mono uppercase tracking-[0.22em] text-blue-400">1-Click System Updater</div>
            <h3 class="font-serif text-2xl font-bold mt-1">Platform &amp; Database Version</h3>
          </div>
          <button type="button" onclick="checkUpdater()" class="sg-btn bg-white/10 text-white hover:bg-white/20 sg-btn-sm">Check Now</button>
        </div>

        <div class="relative z-10 grid grid-cols-2 sm:grid-cols-3 gap-4 pt-3 border-t border-white/10 text-xs">
          <div><span class="text-neutral-400 block text-[10px] font-mono uppercase">Installed</span><strong id="up-local" class="text-lg font-mono">v1.0.0</strong></div>
          <div><span class="text-neutral-400 block text-[10px] font-mono uppercase">GitHub Latest</span><strong id="up-remote" class="text-lg font-mono text-blue-400">Checking...</strong></div>
          <div><span class="text-neutral-400 block text-[10px] font-mono uppercase">Pending SQL</span><strong id="up-sql" class="text-lg font-mono text-amber-400">0</strong></div>
        </div>

        <div id="up-commit" class="relative z-10 text-xs text-neutral-300 font-mono bg-white/5 p-3.5 rounded-xl border border-white/10">Checking GitHub...</div>

        <div class="relative z-10 flex flex-wrap gap-2.5 pt-1">
          <button type="button" id="btn-run-all" onclick="runFullUpdate()" class="sg-btn bg-white text-ink hover:bg-brand-blue hover:text-white">
            <ion-icon name="cloud-download-outline" class="text-[17px]"></ion-icon>
            <span>1-Click Update Platform + DB</span>
          </button>
          <button type="button" id="btn-run-db" onclick="runDbOnly()" class="sg-btn bg-white/10 text-white hover:bg-white/20">
            <ion-icon name="server-outline" class="text-[16px]"></ion-icon>
            <span>Run Pending DB Migrations Only</span>
          </button>
        </div>
      </div>

      <div id="up-log-card" class="hidden sg-card p-5 space-y-2">
        <div class="text-xs font-bold uppercase tracking-wider text-stone-500">Update Output Log</div>
        <pre id="up-log" class="bg-paper p-3.5 rounded-xl text-xs font-mono overflow-x-auto whitespace-pre-wrap"></pre>
      </div>
    </div>
  </div>
  <script>
    const ucf = document.getElementById('updater-cfg-form');
    if (ucf) ucf.addEventListener('submit', async e => { e.preventDefault(); await saveFormSettings(ucf); setTimeout(checkUpdater, 300); });

    async function checkUpdater() {
      const r = await SGAds.api('../api/admin.php?action=updater_check');
      if (!r.ok || !r.data.status) return;
      const s = r.data.status;
      document.getElementById('up-local').innerText = 'v' + s.local.version + (s.local.last_commit ? ' (' + s.local.last_commit + ')' : '');
      document.getElementById('up-sql').innerText = (s.pending_migrations || []).length;
      if (!s.remote.configured) {
        document.getElementById('up-remote').innerText = 'Not Set';
        document.getElementById('up-commit').innerText = 'Enter your GitHub Owner & Repo on the left and click Save.';
      } else if (!s.remote.reachable) {
        document.getElementById('up-remote').innerText = 'Error';
        document.getElementById('up-commit').innerText = s.remote.error || 'Could not reach GitHub.';
      } else {
        document.getElementById('up-remote').innerText = (s.remote.version ? 'v' + s.remote.version + ' ' : '') + '(' + s.remote.commit_sha + ')';
        document.getElementById('up-commit').innerText = (s.remote.update_avail ? '🔔 Update available: ' : '✅ Up to date: ') + s.remote.commit_msg;
      }
    }

    async function runFullUpdate() {
      if (!confirm('Download latest code from GitHub and apply any pending DB migrations? Your config/config.php & uploads/ will be preserved.')) return;
      const btn = document.getElementById('btn-run-all');
      btn.disabled = true;
      SGAds.toast('Pulling update from GitHub...', 'info', 6000);
      const r = await SGAds.api('../api/admin.php?action=updater_run_all', { method: 'POST', body: {} });
      btn.disabled = false;
      document.getElementById('up-log-card').classList.remove('hidden');
      document.getElementById('up-log').innerText = JSON.stringify(r.data, null, 2);
      if (r.ok) { SGAds.toast(r.data.message || 'Updated!', 'success'); checkUpdater(); }
      else SGAds.toast(r.data.error || 'Update failed', 'error', 5000);
    }

    async function runDbOnly() {
      const r = await SGAds.api('../api/admin.php?action=updater_run_db', { method: 'POST', body: {} });
      document.getElementById('up-log-card').classList.remove('hidden');
      document.getElementById('up-log').innerText = JSON.stringify(r.data, null, 2);
      if (r.ok) { SGAds.toast(r.data.message, 'success'); checkUpdater(); }
      else SGAds.toast(r.data.error || 'Migration failed', 'error');
    }

    document.addEventListener('DOMContentLoaded', checkUpdater);
  </script>

<?php else:
  $promos = $conn->query("SELECT * FROM ad_promo_codes ORDER BY id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
?>
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <form id="promo-create-form" class="lg:col-span-4 sg-card p-6 space-y-4 h-fit">
      <h3 class="text-sm font-semibold">Create Promo Code</h3>
      <input id="pc-code" type="text" required placeholder="CODE50" class="sg-input uppercase font-mono">
      <input id="pc-amt" type="number" step="1" min="1" value="25" required class="sg-input">
      <input id="pc-max" type="number" min="1" value="100" required class="sg-input">
      <button type="submit" class="sg-btn sg-btn-primary w-full">Create</button>
    </form>
    <div class="lg:col-span-8 sg-card overflow-hidden">
      <table class="sg-table">
        <thead><tr><th>Code</th><th>Credit</th><th>Used / Max</th></tr></thead>
        <tbody><?php foreach ($promos as $p): ?><tr><td class="font-mono font-bold"><?php echo SGDB::e($p['code']); ?></td><td class="font-mono text-xs"><?php echo SGDB::fmtMoney($p['credit_usd']); ?></td><td class="font-mono text-xs"><?php echo (int)$p['redemptions_count'] . ' / ' . (int)$p['max_redemptions']; ?></td></tr><?php endforeach; ?></tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
async function saveFormSettings(form) {
  const settings = {};
  form.querySelectorAll('[data-setting-key]').forEach(el => { settings[el.getAttribute('data-setting-key')] = el.value; });
  form.querySelectorAll('[data-toggle-key]').forEach(el => { settings[el.getAttribute('data-toggle-key')] = el.checked ? '1' : '0'; });
  const res = await SGAds.api('../api/admin.php?action=save_settings', { method: 'POST', body: { settings } });
  if (res.ok) SGAds.toast('Saved!', 'success');
  else SGAds.toast(res.data.error || 'Failed', 'error');
}
const cf = document.getElementById('controls-form'); if (cf) cf.addEventListener('submit', e => { e.preventDefault(); saveFormSettings(cf); });
const pf = document.getElementById('payments-form'); if (pf) pf.addEventListener('submit', e => { e.preventDefault(); saveFormSettings(pf); });

async function reviewAd(id, decision) {
  const res = await SGAds.api('../api/admin.php?action=review_creative', {
    method: 'POST',
    body: {
      creative_id: id, decision,
      reason_code: document.getElementById('ad-reason-' + id)?.value || '',
      note: document.getElementById('ad-note-' + id)?.value || '',
      quality_score: Number(document.getElementById('ad-qs-' + id)?.value || 7.5)
    }
  });
  if (res.ok) { SGAds.toast('Ad ' + decision, 'success'); document.getElementById('ad-card-' + id)?.remove(); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
}

async function reviewSite(id, decision) {
  const res = await SGAds.api('../api/admin.php?action=review_site', {
    method: 'POST',
    body: { site_id: id, decision, reason_code: document.getElementById('pub-reason-' + id)?.value || '' }
  });
  if (res.ok) { SGAds.toast('Site ' + decision, 'success'); setTimeout(() => location.reload(), 500); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
}

async function reviewJournal(id, status) {
  const category = document.getElementById('jm-cat-' + id)?.value || '';
  const res = await SGAds.api('../api/admin.php?action=review_journal', { method: 'POST', body: { monetization_id: id, status, category } });
  if (res.ok) { SGAds.toast('Journal updated', 'success'); setTimeout(() => location.reload(), 500); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
}

async function reviewKyc(id, decision) {
  const res = await SGAds.api('../api/admin.php?action=review_kyc', { method: 'POST', body: { kyc_id: id, decision } });
  if (res.ok) { SGAds.toast('KYC ' + decision, 'success'); setTimeout(() => location.reload(), 500); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
}

async function disbursePaystack(id) {
  if (!confirm('Initiate real Paystack bank transfer for Payout #' + id + '?')) return;
  const res = await SGAds.api('../api/admin.php?action=disburse_paystack', { method: 'POST', body: { payout_id: id } });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 600); }
  else SGAds.toast(res.data.error || 'Transfer failed', 'error', 5000);
}

async function toggleHouse(id) {
  const res = await SGAds.api('../api/admin.php?action=toggle_house_ad', { method: 'POST', body: { id } });
  if (res.ok) location.reload();
}

const hf = document.getElementById('house-form');
if (hf) hf.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('../api/admin.php?action=create_house_ad', { method: 'POST', body: { format: document.getElementById('h-fmt').value, headline: document.getElementById('h-hl').value, body: document.getElementById('h-bd').value, cta_text: document.getElementById('h-cta').value, cta_url: document.getElementById('h-url').value } });
  if (res.ok) { SGAds.toast('House ad saved', 'success'); setTimeout(() => location.reload(), 500); }
});

async function adminReplyTicket(id) {
  const msg = prompt('Enter admin reply for Ticket #' + id + ':');
  if (!msg) return;
  const resolve = confirm('Mark Ticket #' + id + ' as RESOLVED?');
  const res = await SGAds.api('../api/workspace.php?action=reply_ticket', { method: 'POST', body: { ticket_id: id, message: msg, status: resolve ? 'resolved' : 'awaiting_user' } });
  if (res.ok) { SGAds.toast('Reply sent', 'success'); setTimeout(() => location.reload(), 500); }
}

async function processPayout(id, decision) {
  const res = await SGAds.api('../api/admin.php?action=process_payout', { method: 'POST', body: { payout_id: id, decision } });
  if (res.ok) { SGAds.toast('Payout ' + decision, 'success'); setTimeout(() => location.reload(), 500); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
}

async function clearFlag(target, id) {
  const res = await SGAds.api('../api/admin.php?action=clear_fraud_flag', { method: 'POST', body: { target, id } });
  if (res.ok) { SGAds.toast('Cleared & restored', 'success'); setTimeout(() => location.reload(), 500); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
}

async function accOp(id, operation) {
  const res = await SGAds.api('../api/admin.php?action=update_account', { method: 'POST', body: { account_id: id, operation } });
  if (res.ok) { SGAds.toast('Updated', 'success'); setTimeout(() => location.reload(), 500); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
}

async function creditWallet(id) {
  const amt = Number(prompt('USD amount to credit (negative to deduct):', '25'));
  if (!amt || isNaN(amt)) return;
  const res = await SGAds.api('../api/admin.php?action=update_account', { method: 'POST', body: { account_id: id, operation: 'credit_wallet', amount_usd: amt, reason: 'Admin credit' } });
  if (res.ok) { SGAds.toast('Credited', 'success'); setTimeout(() => location.reload(), 500); }
}

const pcf = document.getElementById('promo-create-form');
if (pcf) pcf.addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('../api/admin.php?action=create_promo', { method: 'POST', body: { code: document.getElementById('pc-code').value.trim(), credit_usd: Number(document.getElementById('pc-amt').value), max_redemptions: Number(document.getElementById('pc-max').value) } });
  if (res.ok) { SGAds.toast('Created!', 'success'); setTimeout(() => location.reload(), 500); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
});
</script>
HTML;
sg_render_app_end('../', $extraScripts);
