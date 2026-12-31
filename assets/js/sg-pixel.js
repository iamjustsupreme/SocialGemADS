/**
 * SocialGem Ads — Conversion & Retargeting Pixel (sg-pixel.js)
 * Usage:
 *   <script async src="https://ads.socialgem.net/assets/js/sg-pixel.js" data-token="YOUR_PIXEL_TOKEN"></script>
 *   <script>window.sgTrack && sgTrack('purchase', 49.00);</script>
 */
(function () {
  var sc = document.currentScript || document.querySelector('script[src*="sg-pixel.js"]');
  if (!sc) return;
  var token = sc.getAttribute('data-token') || '';
  if (!token) return;

  var apiBase = '';
  try {
    var u = new URL(sc.src);
    apiBase = u.origin + u.pathname.replace(/\/assets\/js\/sg-pixel\.js.*$/, '');
  } catch (e) {}

  function getVTok() {
    try {
      var t = localStorage.getItem('_sg_vtok');
      if (!t) { t = 'v_' + Math.random().toString(36).slice(2) + Date.now().toString(36); localStorage.setItem('_sg_vtok', t); }
      return t;
    } catch (e) { return 'v_anon'; }
  }

  // Persist sg_click_id from URL landing param for 30 days
  try {
    var cid = new URLSearchParams(window.location.search).get('sg_click_id');
    if (cid) localStorage.setItem('_sg_click_id', cid);
  } catch (e) {}

  function fire(eventName, valueUsd) {
    var savedClick = '';
    try { savedClick = localStorage.getItem('_sg_click_id') || ''; } catch (e) {}
    var payload = JSON.stringify({
      token: token,
      event: eventName || 'pageview',
      value: Number(valueUsd || 0),
      sg_click_id: savedClick,
      visitor_token: getVTok(),
      page_url: window.location.href,
      source: 'js_pixel'
    });
    if (navigator.sendBeacon) {
      navigator.sendBeacon(apiBase + '/api/pixel.php', new Blob([payload], { type: 'application/json' }));
    } else {
      fetch(apiBase + '/api/pixel.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: payload, keepalive: true }).catch(function () {});
    }
  }

  window.sgTrack = fire;
  fire('pageview', 0);
})();
