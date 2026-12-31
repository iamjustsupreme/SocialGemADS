/**
 * SocialGem Ads — Embeddable Publisher Ad Tag (v2)
 * Supports two formats:
 *   1. Story Ad (inline native card)
 *   2. Interstitial Ad (loads automatically after page load)
 *
 * Usage:
 *   <div data-sg-unit="sg_XXXXXXXXXX" data-sg-format="story_ad"></div>
 *   <script async src="https://ads.socialgem.net/assets/js/sg-ad-tag.js"></script>
 */
(function () {
  if (window.__sgAdsTagLoaded) return;
  window.__sgAdsTagLoaded = true;

  var scriptEl = document.currentScript || document.querySelector('script[src*="sg-ad-tag.js"]');
  var apiBase = '';
  if (scriptEl && scriptEl.src) {
    try {
      var u = new URL(scriptEl.src);
      apiBase = u.origin + u.pathname.replace(/\/assets\/js\/sg-ad-tag\.js.*$/, '');
    } catch (e) {}
  }

  function getVisitorToken() {
    try {
      var key = '_sg_vtok';
      var t = localStorage.getItem(key);
      if (!t) {
        t = 'v_' + Math.random().toString(36).slice(2) + Date.now().toString(36);
        localStorage.setItem(key, t);
      }
      return t;
    } catch (e) {
      return 'v_anon_' + Math.random().toString(36).slice(2);
    }
  }

  function getPageContext() {
    var metaDesc = document.querySelector('meta[name="description"]');
    var h1 = document.querySelector('h1');
    var bodyText = (document.body ? document.body.innerText : '').replace(/\s+/g, ' ').trim().slice(0, 700);
    return {
      page_url: window.location.href,
      page_title: document.title || '',
      page_content: ((metaDesc ? metaDesc.content : '') + ' ' + (h1 ? h1.innerText : '') + ' ' + bodyText).trim().slice(0, 900)
    };
  }

  function esc(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function track(payload) {
    var body = JSON.stringify(Object.assign({ visitor_token: getVisitorToken() }, payload));
    try {
      if (navigator.sendBeacon) {
        navigator.sendBeacon(apiBase + '/api/track.php', new Blob([body], { type: 'application/json' }));
        return;
      }
    } catch (e) {}
    fetch(apiBase + '/api/track.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true }).catch(function () {});
  }

  // Human interaction telemetry (scroll, pointer, touch) for FraudGuard
  var hadHumanInteraction = false;
  ['mousemove', 'touchstart', 'scroll', 'keydown'].forEach(function (ev) {
    window.addEventListener(ev, function () { hadHumanInteraction = true; }, { once: true, passive: true });
  });

  function observeMrcViewability(el, baseMeta) {
    if (!('IntersectionObserver' in window)) {
      setTimeout(function () { track(Object.assign({ event_type: 'viewable', dwell_seconds: 1 }, baseMeta)); }, 1500);
      return;
    }
    var timer = null;
    var fired = false;
    var obs = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (fired) return;
        if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
          timer = setTimeout(function () {
            fired = true;
            track(Object.assign({ event_type: 'viewable', dwell_seconds: 1 }, baseMeta));
            obs.disconnect();
          }, 1000); // MRC Standard: >=50% in viewport for >=1 continuous second
        } else if (timer) {
          clearTimeout(timer);
          timer = null;
        }
      });
    }, { threshold: [0.5] });
    obs.observe(el);
  }

  function renderStoryAd(container, ad, ctx) {
    var renderTime = Date.now();
    var accent = ad.brand_color || '#007AFF';
    var mediaHtml = '';
    if (ad.media_url) {
      if (ad.media_type === 'video' || /\.mp4(\?|$)/i.test(ad.media_url)) {
        mediaHtml = '<video class="sg-ad-video" src="' + esc(ad.media_url) + '" muted playsinline controls style="width:100%;max-height:240px;border-radius:14px;margin:10px 0;display:block;background:#000;"></video>';
      } else {
        mediaHtml = '<img src="' + esc(ad.media_url) + '" alt="" style="width:100%;max-height:220px;object-fit:cover;border-radius:14px;margin:10px 0;display:block;">';
      }
    }
    container.innerHTML =
      '<div style="position:relative;font-family:Inter,-apple-system,sans-serif;background:#fff;border:1px solid rgba(20,19,18,0.14);border-radius:18px;padding:18px;color:#141312;max-width:620px;margin:16px auto;box-shadow:0 10px 28px -16px rgba(0,0,0,0.15);">' +
        '<a class="sg-hp-trap" href="#sg-hp" tabindex="-1" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;">ad</a>' +
        '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;padding-bottom:10px;border-bottom:1px solid rgba(20,19,18,0.08);">' +
          '<div style="display:flex;align-items:center;gap:10px;">' +
            '<div style="width:30px;height:30px;border-radius:8px;background:' + esc(accent) + ';color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center;font-size:13px;">' + esc((ad.brand_name || 'S').charAt(0).toUpperCase()) + '</div>' +
            '<div><div style="font-size:13px;font-weight:600;">' + esc(ad.brand_name) + '</div><div style="font-size:10.5px;color:#71717A;">Sponsored &bull; SocialGem Ads</div></div>' +
          '</div>' +
          '<button type="button" class="sg-why-btn" title="Why am I seeing this ad?" style="background:none;border:1px solid rgba(20,19,18,0.12);border-radius:999px;padding:2px 8px;font-size:10px;color:#71717A;cursor:pointer;">Ad Choices</button>' +
        '</div>' +
        '<div style="font-size:18px;font-weight:700;line-height:1.3;margin-bottom:6px;">' + esc(ad.headline) + '</div>' +
        mediaHtml +
        '<div style="font-size:13.5px;color:#52525B;line-height:1.5;margin-bottom:12px;">' + esc(ad.body) + '</div>' +
        '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">' +
          '<span style="font-size:11px;color:#A1A1AA;">' + esc(ad.display_url) + '</span>' +
          '<a class="sg-ad-cta" href="' + esc(ad.cta_url) + '" target="_blank" rel="noopener sponsored" style="background:#141312;color:#fff;padding:9px 18px;border-radius:999px;font-size:11.5px;font-weight:600;text-decoration:none;text-transform:uppercase;letter-spacing:0.06em;">' + esc(ad.cta_text || 'Learn More') + '</a>' +
        '</div>' +
      '</div>';

    var baseMeta = {
      creative_id: ad.creative_id,
      ad_id: ad.ad_id,
      placement: 'publisher_network',
      publisher_site_id: ad.publisher_site_id || null,
      ad_unit_id: ad.ad_unit_id || null,
      page_url: ctx.page_url,
      page_title: ctx.page_title,
      match_score: ad.match_score,
      ecpm_score: ad.ecpm_score,
      clearing_bid_usd: ad.clearing_bid_usd || null,
      serve_ts: ad.serve_ts || 0,
      serve_sig: ad.serve_sig || ''
    };
    if (!ad.is_house_ad) {
      track(Object.assign({ event_type: 'impression' }, baseMeta));
      observeMrcViewability(container, baseMeta);
    }

    var hp = container.querySelector('.sg-hp-trap');
    if (hp) hp.addEventListener('click', function (e) { e.preventDefault(); track(Object.assign({ event_type: 'click', hp_triggered: true }, baseMeta)); });

    // Ad Choices / "Why am I seeing this ad?" + GDPR/CCPA Opt-Out
    var whyBtn = container.querySelector('.sg-why-btn');
    if (whyBtn) {
      whyBtn.addEventListener('click', function () {
        if (confirm('SocialGem Ads matched this story based on this page’s topic and your region (' + (ad.visitor_country || 'Global') + ').\n\nClick OK to opt out of personalized ads on this browser.')) {
          track({ event_type: 'consent', personalized_ads: 0, region: ad.visitor_country || 'GLOBAL' });
          whyBtn.innerText = 'Opted Out';
        }
      });
    }

    // Video Quartile Tracking (25%, 50%, 75%, 100%)
    var vid = container.querySelector('.sg-ad-video');
    if (vid && !ad.is_house_ad) {
      var qFired = {};
      vid.addEventListener('timeupdate', function () {
        if (!vid.duration) return;
        var pct = (vid.currentTime / vid.duration) * 100;
        [25, 50, 75, 100].forEach(function (q) {
          if (pct >= q && !qFired[q]) {
            qFired[q] = true;
            track({ event_type: 'video_q' + q, creative_id: ad.creative_id });
          }
        });
      });
    }

    var cta = container.querySelector('.sg-ad-cta');
    if (cta && !ad.is_house_ad) {
      cta.addEventListener('click', function () {
        track(Object.assign({ event_type: 'click', time_to_click_ms: Date.now() - renderTime, had_interaction: hadHumanInteraction }, baseMeta));
      });
    }
  }

  function renderInterstitial(ad, ctx) {
    var renderTime = Date.now();
    var overlay = document.createElement('div');
    overlay.style.cssText = 'position:fixed;inset:0;z-index:2147483640;background:rgba(20,19,18,0.68);backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;padding:20px;font-family:Inter,-apple-system,sans-serif;';
    var mediaHtml = ad.media_url
      ? '<img src="' + esc(ad.media_url) + '" alt="" style="width:100%;max-height:240px;object-fit:cover;border-radius:16px;margin-bottom:14px;display:block;">'
      : '';
    overlay.innerHTML =
      '<div style="background:#fff;color:#141312;border-radius:24px;max-width:460px;width:100%;padding:24px;position:relative;box-shadow:0 28px 60px rgba(0,0,0,0.35);">' +
        '<button class="sg-int-close" aria-label="Close ad" style="position:absolute;top:14px;right:14px;width:32px;height:32px;border-radius:999px;border:1px solid rgba(20,19,18,0.14);background:#FAF9F6;cursor:pointer;font-size:18px;line-height:1;">&times;</button>' +
        '<div style="font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:0.14em;color:#007AFF;margin-bottom:10px;">Sponsored &bull; ' + esc(ad.brand_name) + '</div>' +
        mediaHtml +
        '<div style="font-size:22px;font-weight:700;line-height:1.25;margin-bottom:8px;">' + esc(ad.headline) + '</div>' +
        '<div style="font-size:14px;color:#52525B;line-height:1.55;margin-bottom:18px;">' + esc(ad.body) + '</div>' +
        '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">' +
          '<button class="sg-int-skip" style="background:none;border:none;color:#71717A;font-size:12px;cursor:pointer;text-decoration:underline;">Continue to page</button>' +
          '<a class="sg-int-cta" href="' + esc(ad.cta_url) + '" target="_blank" rel="noopener sponsored" style="background:#141312;color:#fff;padding:11px 22px;border-radius:999px;font-size:12px;font-weight:700;text-decoration:none;text-transform:uppercase;letter-spacing:0.08em;">' + esc(ad.cta_text || 'Learn More') + '</a>' +
        '</div>' +
      '</div>';

    document.body.appendChild(overlay);
    var baseMeta = {
      creative_id: ad.creative_id,
      ad_id: ad.ad_id,
      placement: 'publisher_network',
      publisher_site_id: ad.publisher_site_id || null,
      ad_unit_id: ad.ad_unit_id || null,
      page_url: ctx.page_url,
      page_title: ctx.page_title,
      match_score: ad.match_score,
      ecpm_score: ad.ecpm_score,
      serve_ts: ad.serve_ts || 0,
      serve_sig: ad.serve_sig || ''
    };
    track(Object.assign({ event_type: 'impression' }, baseMeta));

    function close() { overlay.remove(); }
    overlay.querySelector('.sg-int-close').addEventListener('click', close);
    overlay.querySelector('.sg-int-skip').addEventListener('click', close);
    overlay.querySelector('.sg-int-cta').addEventListener('click', function () {
      track(Object.assign({ event_type: 'click', time_to_click_ms: Date.now() - renderTime }, baseMeta));
      close();
    });
  }

  function loadUnit(el, ctx) {
    var unitKey = el.getAttribute('data-sg-unit');
    var format = el.getAttribute('data-sg-format') || 'story_ad';
    if (!unitKey) return;

    fetch(apiBase + '/api/serve.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        unit_key: unitKey,
        placement: 'publisher_network',
        format: format,
        limit: 1,
        page_url: ctx.page_url,
        page_title: ctx.page_title,
        page_content: ctx.page_content
      })
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ads || !data.ads.length) return;
        if (format === 'interstitial') renderInterstitial(data.ads[0], ctx);
        else renderStoryAd(el, data.ads[0], ctx);
      })
      .catch(function () {});
  }

  function init() {
    var ctx = getPageContext();
    var nodes = document.querySelectorAll('[data-sg-unit]');
    nodes.forEach(function (el) {
      var fmt = el.getAttribute('data-sg-format') || 'story_ad';
      if (fmt === 'interstitial') {
        // Always loads after page load completes
        if (document.readyState === 'complete') loadUnit(el, ctx);
        else window.addEventListener('load', function () { loadUnit(el, ctx); });
      } else {
        loadUnit(el, ctx);
      }
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
