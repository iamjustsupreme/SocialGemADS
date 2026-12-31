<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout/app_shell.php';

$account = SGAuth::requireAuthPage();
$isAdmin = SGAuth::isAdmin($account);

sg_render_app_start([
    'title'    => 'Support & Appeals',
    'active'   => 'support',
    'account'  => $account,
    'is_admin' => $isAdmin,
]);
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
  <!-- Open New Ticket / Appeal -->
  <form id="ticket-form" class="lg:col-span-5 sg-card p-6 space-y-4 h-fit">
    <div>
      <h2 class="text-base font-semibold text-ink">Open Support Ticket or Appeal</h2>
      <p class="text-xs text-stone-500 mt-0.5">Dispute an ad rejection, site decision, fraud flag, or billing issue.</p>
    </div>
    <div>
      <label class="sg-label">Category</label>
      <select id="t-cat" class="sg-select">
        <option value="ad_appeal">Ad Rejection Appeal</option>
        <option value="site_appeal">Publisher Site Appeal</option>
        <option value="fraud_appeal">Fraud Flag Appeal</option>
        <option value="billing">Billing &amp; Deposits</option>
        <option value="payout">Publisher Payouts</option>
        <option value="technical">Technical / Tag Setup</option>
        <option value="other">Other</option>
      </select>
    </div>
    <div><label class="sg-label">Reference ID (Optional)</label><input id="t-ref" type="text" placeholder="e.g., Campaign #12 or domain.com" class="sg-input"></div>
    <div><label class="sg-label">Subject</label><input id="t-sub" type="text" required placeholder="Brief summary of your request..." class="sg-input"></div>
    <div><label class="sg-label">Details</label><textarea id="t-msg" rows="4" required placeholder="Explain clearly what happened and any steps you took..." class="sg-textarea"></textarea></div>
    <button type="submit" class="sg-btn sg-btn-primary w-full">Submit Ticket</button>
    <div class="text-center pt-1"><a href="help" class="text-xs font-semibold text-brand-blue hover:underline">Browse Help Center Guides &rarr;</a></div>
  </form>

  <!-- Tickets List + Thread Viewer -->
  <div class="lg:col-span-7 space-y-5">
    <div class="sg-card overflow-hidden">
      <div class="px-5 py-4 border-b border-ink/10"><h3 class="text-sm font-semibold">Your Tickets</h3></div>
      <div id="tickets-list" class="divide-y divide-ink/[0.07]">
        <div class="p-6 text-center text-xs text-stone-400">Loading tickets...</div>
      </div>
    </div>

    <div id="thread-box" class="hidden sg-card p-6 space-y-4">
      <div class="flex items-center justify-between border-b border-ink/10 pb-3">
        <div>
          <div id="th-title" class="font-semibold text-sm"></div>
          <div id="th-meta" class="text-[11px] font-mono text-stone-400"></div>
        </div>
        <span id="th-status" class="sg-badge"></span>
      </div>
      <div id="th-msgs" class="space-y-3 max-h-[320px] overflow-y-auto"></div>
      <form id="reply-form" class="flex gap-2 pt-2 border-t border-ink/10">
        <input id="reply-input" type="text" required placeholder="Write a reply..." class="sg-input flex-1">
        <button type="submit" class="sg-btn sg-btn-primary sg-btn-sm">Send</button>
      </form>
    </div>
  </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
let activeTicketId = 0;

async function loadTickets() {
  const res = await SGAds.api('api/workspace.php?action=list_tickets');
  if (!res.ok) return;
  const list = document.getElementById('tickets-list');
  const rows = res.data.tickets || [];
  if (!rows.length) {
    list.innerHTML = '<div class="p-8 text-center text-xs text-stone-400">No support tickets yet.</div>';
    return;
  }
  list.innerHTML = rows.map(t => `
    <button type="button" onclick="openTicket(${t.id})" class="w-full text-left px-5 py-4 hover:bg-paper transition-colors flex items-center justify-between gap-3 cursor-pointer">
      <div class="min-w-0">
        <div class="font-semibold text-sm text-ink truncate">#${t.id} &middot; ${SGAds.escapeHtml(t.subject)}</div>
        <div class="text-[11px] font-mono text-stone-500 mt-0.5">${SGAds.escapeHtml(t.category.replace('_',' '))} &middot; ${t.msg_count} msg(s)</div>
      </div>
      <span class="sg-badge sg-badge-${t.status==='resolved'||t.status==='closed'?'active':'pending'}">${SGAds.escapeHtml(t.status.replace('_',' '))}</span>
    </button>
  `).join('');
}

async function openTicket(id) {
  activeTicketId = id;
  const res = await SGAds.api('api/workspace.php?action=ticket_messages&ticket_id=' + id);
  if (!res.ok) return;
  const t = res.data.ticket;
  document.getElementById('thread-box').classList.remove('hidden');
  document.getElementById('th-title').innerText = '#' + t.id + ' — ' + t.subject;
  document.getElementById('th-meta').innerText = t.category.replace('_',' ') + (t.entity_ref ? ' · ' + t.entity_ref : '');
  const st = document.getElementById('th-status');
  st.className = 'sg-badge sg-badge-' + (t.status==='resolved'||t.status==='closed'?'active':'pending');
  st.innerText = t.status.replace('_',' ');

  document.getElementById('th-msgs').innerHTML = (res.data.messages || []).map(m => `
    <div class="p-3.5 rounded-2xl ${m.sender_role==='admin'?'bg-blue-50 border border-blue-200':'bg-paper border border-ink/10'}">
      <div class="flex justify-between text-[11px] mb-1"><strong>${SGAds.escapeHtml(m.sender_name)}</strong><span class="font-mono text-stone-400">${SGAds.escapeHtml(m.created_at)}</span></div>
      <div class="text-xs text-ink leading-relaxed">${SGAds.escapeHtml(m.message)}</div>
    </div>
  `).join('');
}

document.getElementById('ticket-form').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await SGAds.api('api/workspace.php?action=create_ticket', {
    method: 'POST',
    body: {
      category: document.getElementById('t-cat').value,
      entity_ref: document.getElementById('t-ref').value.trim(),
      subject: document.getElementById('t-sub').value.trim(),
      message: document.getElementById('t-msg').value.trim(),
    }
  });
  if (res.ok) { SGAds.toast(res.data.message, 'success'); e.target.reset(); loadTickets(); openTicket(res.data.ticket_id); }
  else SGAds.toast(res.data.error || 'Failed', 'error');
});

document.getElementById('reply-form').addEventListener('submit', async e => {
  e.preventDefault();
  if (!activeTicketId) return;
  const res = await SGAds.api('api/workspace.php?action=reply_ticket', {
    method: 'POST',
    body: { ticket_id: activeTicketId, message: document.getElementById('reply-input').value.trim() }
  });
  if (res.ok) { document.getElementById('reply-input').value = ''; openTicket(activeTicketId); loadTickets(); }
});

document.addEventListener('DOMContentLoaded', loadTickets);
</script>
HTML;
sg_render_app_end('', $extraScripts);
