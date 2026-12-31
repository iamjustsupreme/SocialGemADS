/**
 * SocialGem Ads Platform — Shared Frontend Utilities
 */

window.SGAds = (function () {
  function getCsrf() {
    const meta = document.querySelector('meta[name="sg-csrf"]');
    return meta ? meta.getAttribute('content') : '';
  }

  function toast(message, type = 'info', duration = 3600) {
    let root = document.getElementById('sg-toast-root');
    if (!root) {
      root = document.createElement('div');
      root.id = 'sg-toast-root';
      document.body.appendChild(root);
    }
    const el = document.createElement('div');
    el.className = `sg-toast ${type}`;
    const icon = type === 'success' ? 'checkmark-circle' : (type === 'error' ? 'alert-circle' : 'information-circle');
    el.innerHTML = `<ion-icon name="${icon}" style="font-size:18px;flex-shrink:0;"></ion-icon><span>${escapeHtml(message)}</span>`;
    root.appendChild(el);
    setTimeout(() => {
      el.style.opacity = '0';
      el.style.transform = 'translateY(8px)';
      el.style.transition = 'all 0.25s ease';
      setTimeout(() => el.remove(), 260);
    }, duration);
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  async function api(url, options = {}) {
    const headers = Object.assign(
      { 'Accept': 'application/json', 'X-CSRF-Token': getCsrf() },
      options.headers || {}
    );
    let body = options.body;
    if (body && !(body instanceof FormData) && typeof body === 'object') {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }
    const res = await fetch(url, Object.assign({}, options, { headers, body }));
    const text = await res.text();
    let json = {};
    try { json = JSON.parse(text); } catch (e) { json = { success: false, error: 'Invalid server response' }; }
    if (!res.ok && !json.error) {
      json.error = `Request failed (${res.status})`;
    }
    return { ok: res.ok && json.success !== false, status: res.status, data: json };
  }

  function fmtMoney(val, decimals = 2) {
    const n = Number(val || 0);
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
  }

  function fmtCompact(val) {
    const n = Number(val || 0);
    if (n >= 1000000) return (n / 1000000).toFixed(1) + 'M';
    if (n >= 1000) return (n / 1000).toFixed(1) + 'K';
    return Math.round(n).toLocaleString('en-US');
  }

  function toggleSidebar() {
    const sb = document.getElementById('sg-sidebar');
    const bd = document.getElementById('sg-sidebar-backdrop');
    if (!sb) return;
    sb.classList.toggle('-translate-x-full');
    if (bd) bd.classList.toggle('hidden');
  }

  // Bot-safe editorial reveal
  function initReveal() {
    document.documentElement.classList.add('sg-js');
    const targets = document.querySelectorAll('.sg-reveal');
    if (!targets.length) return;
    if (!('IntersectionObserver' in window)) {
      targets.forEach(el => el.classList.add('sg-visible'));
      return;
    }
    const obs = new IntersectionObserver((entries) => {
      entries.forEach(e => {
        if (e.isIntersecting) {
          e.target.classList.add('sg-visible');
          obs.unobserve(e.target);
        }
      });
    }, { rootMargin: '40px', threshold: 0.05 });
    targets.forEach(el => obs.observe(el));
    setTimeout(() => targets.forEach(el => el.classList.add('sg-visible')), 1100);
  }

  async function copyText(text, label = 'Copied to clipboard') {
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        await navigator.clipboard.writeText(text);
      } else {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
      }
      toast(label, 'success', 2200);
    } catch (e) {
      toast('Could not copy automatically', 'error');
    }
  }

  document.addEventListener('DOMContentLoaded', initReveal);

  return { toast, api, escapeHtml, fmtMoney, fmtCompact, toggleSidebar, getCsrf, copyText };
})();
