<?php
/**
 * SocialGem Ads Platform — Team Seats (RBAC), Conversion Pixels, Retargeting, Webhooks & Tax Statements
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'ads.socialgem.net';
$baseDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$pixelSrc = "{$scheme}://{$host}{$baseDir}/assets/js/sg-pixel.js";
$postbackBase = "{$scheme}://{$host}{$baseDir}/api/pixel.php";

sg_render_app_start([
    'title'    => 'Team, Pixels & Webhooks',
    'active'   => 'team',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
  <!-- 1. Team / Agency Seats (RBAC) -->
  <section class="sg-card p-6 space-y-4">
    <div>
      <h2 class="text-base font-semibold">Team &amp; Agency Seats</h2>
      <p class="text-xs text-stone-500">Invite media buyers or finance staff with scoped permissions.</p>
    </div>
    <form id="invite-form" class="flex flex-col sm:flex-row gap-2">
      <input id="inv-email" type="email" required placeholder="teammate@company.com" class="sg-input flex-1">
      <select id="inv-role" class="sg-select sm:w-32">
        <option value="manager">Manager</option>
        <option value="billing">Billing</option>
        <option value="viewer">Viewer</option>
      </select>
      <button type="submit" class="sg-btn sg-btn-primary sg-btn-sm">Invite</button>
    </form>
    <div id="team-list" class="divide-y divide-ink/[0.06]"></div>
  </section>

  <!-- 2. Webhooks (Slack / Zapier / Custom) -->
  <section class="sg-card p-6 space-y-4">
    <div class="flex items-center justify-between gap-2">
      <div>
        <h2 class="text-base font-semibold">Webhooks (Slack &amp; Zapier)</h2>
        <p class="text-xs text-stone-500">Real-time alerts for approvals, 80% budget, and deposits.</p>
      </div>
      <button type="button" onclick="testWebhook()" class="sg-btn sg-btn-outline sg-btn-sm">Send Test</button>
    </div>
    <form id="wh-form" class="flex flex-col sm:flex-row gap-2">
      <input id="wh-name" type="text" required placeholder="Slack Alerts" class="sg-input sm:w-36">
      <input id="wh-url" type="url" required placeholder="https://hooks.slack.com/..." class="sg-input flex-1">
      <button type="submit" class="sg-btn sg-btn-primary sg-btn-sm">Add</button>
    </form>
    <div id="wh-list" class="divide-y divide-ink/[0.06]"></div>
  </section>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
  <!-- 3. Conversion Pixel & S2S Postback -->
  <section class="sg-card p-6 space-y-4">
    <div>
      <h2 class="text-base font-semibold">Conversion Pixels &amp; S2S Postbacks</h2>
      <p class="text-xs text-stone-500">Track signups &amp; purchases via JS pixel or backend <code>sg_click_id</code> postback.</p>
    </div>
    <form id="px-form" class="flex flex-col sm:flex-row gap-2">
      <input id="px-name" type="text" required placeholder="Store Checkout Pixel" class="sg-input flex-1">
      <input id="px-dom" type="text" placeholder="mystore.com" class="sg-input sm:w-40">
      <button type="submit" class="sg-btn sg-btn-blue sg-btn-sm">Create</button>
    </form>
    <div id="px-list" class="space-y-3"></div>
  </section>

  <!-- 4. Retargeting Custom Audiences + Annual Tax Statement -->
  <section class="space-y-6">
    <div class="sg-card p-6 space-y-4">
      <div>
        <h2 class="text-base font-semibold">Retargeting Audiences</h2>
        <p class="text-xs text-stone-500">Build custom audiences from your pixel visitors or past ad clickers.</p>
      </div>
      <form id="aud-form" class="flex flex-col sm:flex-row gap-2">
        <input id="aud-name" type="text" required placeholder="Checkout Visitors (30d)" class="sg-input flex-1">
        <input id="aud-pix" type="text" placeholder="Pixel token (optional)" class="sg-input sm:w-40 font-mono text-xs">
        <button type="submit" class="sg-btn sg-btn-primary sg-btn-sm">Create</button>
      </form>
      <div id="aud-list" class="divide-y divide-ink/[0.06]"></div>
    </div>

    <div class="sg-card p-6 flex flex-wrap items-center justify-between gap-4 bg-ink text-white">
      <div>
        <div class="text-[10px] font-mono uppercase tracking-[0.2em] text-blue-400">Annual Compliance</div>
        <h3 class="text-base font-semibold mt-0.5">Annual Tax &amp; Earnings Statement</h3>
        <p class="text-xs text-neutral-400 mt-0.5">Printable yearly summary for advertisers &amp; publishers (1099 / WHT).</p>
      </div>
      <a href="tax-statement?year=<?php echo date('Y'); ?>" class="sg-btn bg-white text-ink hover:bg-brand-blue hover:text-white sg-btn-sm">Open <?php echo date('Y'); ?> Statement</a>
    </div>
  </section>
</div>

<?php
$extraScripts = "<script>
const PIX_SRC = '{$pixelSrc}';
const PB_BASE = '{$postbackBase}';

async function loadWorkspace() {
  const res = await SGAds.api('api/workspace.php?action=overview');
  if (!res.ok) return;

  const tList = document.getElementById('team-list');
  tList.innerHTML = res.data.team.length
    ? res.data.team.map(m => '<div class=\"py-3 flex items-center justify-between gap-2 text-xs\"><div><div class=\"font-semibold\">' + SGAds.escapeHtml(m.member_email) + '</div><div class=\"font-mono text-[11px] text-stone-500 uppercase\">' + SGAds.escapeHtml(m.role) + ' · ' + SGAds.escapeHtml(m.status) + '</div></div>' + (m.status!=='revoked'?'<button onclick=\"revokeMember('+m.id+')\" class=\"text-red-600 font-semibold cursor-pointer\">Revoke</button>':'') + '</div>').join('')
    : '<div class=\"py-5 text-xs text-stone-400 text-center\">No team members invited yet.</div>';

  const wList = document.getElementById('wh-list');
  wList.innerHTML = res.data.webhooks.length
    ? res.data.webhooks.map(w => '<div class=\"py-3 flex items-center justify-between gap-2 text-xs\"><div class=\"min-w-0\"><div class=\"font-semibold truncate\">' + SGAds.escapeHtml(w.name) + '</div><div class=\"font-mono text-[10.5px] text-stone-400 truncate\">' + SGAds.escapeHtml(w.target_url) + '</div></div><button onclick=\"delWh('+w.id+')\" class=\"text-red-600 font-semibold cursor-pointer\">Delete</button></div>').join('')
    : '<div class=\"py-5 text-xs text-stone-400 text-center\">No webhooks configured.</div>';

  const pList = document.getElementById('px-list');
  window.__pxCode = {};
  pList.innerHTML = res.data.pixels.length
    ? res.data.pixels.map(p => {
        const tag = '<script async src=\"' + PIX_SRC + '\" data-token=\"' + p.pixel_token + '\"><\\/script>';
        const s2s = PB_BASE + '?token=' + p.pixel_token + '&source=s2s_postback&event=purchase&value=49.00&sg_click_id=CLICK_ID';
        window.__pxCode['j_' + p.id] = tag;
        window.__pxCode['s_' + p.id] = s2s;
        return '<div class=\"p-3.5 rounded-2xl bg-paper border border-ink/10 space-y-2 text-xs\">' +
          '<div class=\"flex justify-between items-center\"><strong>' + SGAds.escapeHtml(p.name) + '</strong><span class=\"font-mono text-stone-500\">' + Number(p.total_fires) + ' fires</span></div>' +
          '<div class=\"font-mono text-[11px] text-brand-blue\">Token: ' + SGAds.escapeHtml(p.pixel_token) + '</div>' +
          '<div class=\"flex gap-2\"><button onclick=\"SGAds.copyText(window.__pxCode[\\'j_'+p.id+'\\'],\\'JS Pixel copied\\')\" class=\"sg-btn sg-btn-outline sg-btn-sm\">Copy JS Tag</button><button onclick=\"SGAds.copyText(window.__pxCode[\\'s_'+p.id+'\\'],\\'S2S URL copied\\')\" class=\"sg-btn sg-btn-outline sg-btn-sm\">Copy S2S URL</button></div></div>';
      }).join('')
    : '<div class=\"py-4 text-xs text-stone-400 text-center\">Create your first conversion pixel above.</div>';

  const aList = document.getElementById('aud-list');
  aList.innerHTML = res.data.audiences.length
    ? res.data.audiences.map(a => '<div class=\"py-3 flex justify-between items-center text-xs\"><div><div class=\"font-semibold\">' + SGAds.escapeHtml(a.name) + '</div><div class=\"font-mono text-[10.5px] text-stone-500\">' + SGAds.escapeHtml(a.audience_type) + ' · ' + a.lookback_days + 'd</div></div><span class=\"sg-badge sg-badge-blue\">' + Number(a.member_count) + ' users</span></div>').join('')
    : '<div class=\"py-4 text-xs text-stone-400 text-center\">No custom audiences yet.</div>';
}

document.getElementById('invite-form').addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/workspace.php?action=invite_member', { method:'POST', body:{ email: document.getElementById('inv-email').value, role: document.getElementById('inv-role').value }});
  if (r.ok) { SGAds.toast(r.data.message, 'success'); e.target.reset(); loadWorkspace(); } else SGAds.toast(r.data.error, 'error');
});
async function revokeMember(id) { await SGAds.api('api/workspace.php?action=revoke_member', { method:'POST', body:{ member_id: id }}); loadWorkspace(); }

document.getElementById('wh-form').addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/workspace.php?action=create_webhook', { method:'POST', body:{ name: document.getElementById('wh-name').value, target_url: document.getElementById('wh-url').value }});
  if (r.ok) { SGAds.toast(r.data.message, 'success'); e.target.reset(); loadWorkspace(); } else SGAds.toast(r.data.error, 'error');
});
async function testWebhook() { const r = await SGAds.api('api/workspace.php?action=test_webhook', { method:'POST', body:{} }); SGAds.toast(r.data.message || 'Done', r.ok?'success':'error'); }
async function delWh(id) { await SGAds.api('api/workspace.php?action=delete_webhook', { method:'POST', body:{ webhook_id: id }}); loadWorkspace(); }

document.getElementById('px-form').addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/workspace.php?action=create_pixel', { method:'POST', body:{ name: document.getElementById('px-name').value, domain: document.getElementById('px-dom').value }});
  if (r.ok) { SGAds.toast(r.data.message, 'success'); e.target.reset(); loadWorkspace(); } else SGAds.toast(r.data.error, 'error');
});

document.getElementById('aud-form').addEventListener('submit', async e => {
  e.preventDefault();
  const r = await SGAds.api('api/workspace.php?action=create_audience', { method:'POST', body:{ name: document.getElementById('aud-name').value, pixel_token: document.getElementById('aud-pix').value }});
  if (r.ok) { SGAds.toast(r.data.message, 'success'); e.target.reset(); loadWorkspace(); } else SGAds.toast(r.data.error, 'error');
});

document.addEventListener('DOMContentLoaded', loadWorkspace);
</script>";
sg_render_app_end('', $extraScripts);
