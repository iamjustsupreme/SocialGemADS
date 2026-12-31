/**
 * SocialGem Ads — Auto Ads Tag (v3, AdSense-Style Single Script)
 *
 * One line inside <head> — everything works automatically:
 *   <script async src="https://ads.socialgem.net/assets/js/sg-ad-tag.js?site=SITE_ID" crossorigin="anonymous"></script>
 *
 * Automatically:
 *   1. Analyzes page URL, title, content, and DOM structure
 *   2. Places native Story Ads in the cleanest editorial spots
 *   3. Shows a respectful Post-Load Interstitial with session cooldown
 *   4. Tracks MRC viewability, human interaction, and signed anti-fraud tokens
 */
(function () {
  if (window.__sgAdsTagLoaded) return;
  window.__sgAdsTagLoaded = true;

  var scriptEl = document.currentScript || document.querySelector('script[src*="sg-ad-tag.js"]');
  var apiBase = '';
  var siteId = 0;

  if (scriptEl) {
    if (scriptEl.getAttribute('data-sg-site')) {
      siteId = parseInt(scriptEl.getAttribute('data-sg-site'), 10) || 0;
    }
    if (scriptEl.src) {
      try {
        var u = new URL(scriptEl.src);
        apiBase = u.origin + u.pathname.replace(/\/assets\/js\/sg-ad-tag\.js.*$/, '');
        if (!siteId && u.searchParams.get('site')) {
          siteId = parseInt(u.searchParams.get('site'), 10) || 0;
        }
      } catch (e) {}
    }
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
    var bodyText = (document.body ? document.body.innerText : '').replace(/\s+/g, ' ').trim().slice(0, 750);
    return {
      page_url: window.location.href,
      page_title: document.title || '',
      page_content: ((metaDesc ? metaDesc.content : '') + ' ' + (h1 ? h1.innerText : '') + ' ' + bodyText).trim().slice(0, 950)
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
    fetch(apiBase + '/api/track.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: body,
      keepalive: true
    }).catch(function () {});
  }

  // Silent human interaction telemetry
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
          }, 1000);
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
        mediaHtml = '<video class="sg-ad-video" src="' + esc(ad.media_url) + '" muted playsinline controls style="width:100%;max-height:240px;border-radius:12px;margin:10px 0;display:block;background:#000;"></video>';
      } else {
        mediaHtml = '<img src="' + esc(ad.media_url) + '" alt="" loading="lazy" style="width:100%;max-height:220px;object-fit:cover;border-radius:12px;margin:10px 0;display:block;">';
      }
    }
    container.innerHTML =
      '<div class="sg-auto-story" style="position:relative;font-family:Inter,-apple-system,BlinkMacSystemFont,sans-serif;background:#fff;border:1px solid rgba(17,17,17,0.08);border-radius:16px;padding:18px;color:#111;max-width:640px;margin:22px auto;box-shadow:0 6px 24px -12px rgba(0,0,0,0.12);box-sizing:border-box;">' +
        '<a class="sg-hp-trap" href="#sg-hp" tabindex="-1" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;">ad</a>' +
        '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;padding-bottom:10px;border-bottom:1px solid rgba(17,17,17,0.06);">' +
          '<div style="display:flex;align-items:center;gap:10px;min-width:0;">' +
            '<div style="width:28px;height:28px;border-radius:8px;background:' + esc(accent) + ';color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center;font-size:12px;flex-shrink:0;">' + esc((ad.brand_name || 'S').charAt(0).toUpperCase()) + '</div>' +
            '<div style="min-width:0;"><div style="font-size:13px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + esc(ad.brand_name) + '</div><div style="font-size:10.5px;color:#71717A;">Sponsored &bull; SocialGem Ads</div></div>' +
          '</div>' +
          '<button type="button" class="sg-why-btn" title="Ad Choices" style="background:none;border:none;font-size:10.5px;color:#A1A1AA;cursor:pointer;padding:2px 6px;">Ad Choices</button>' +
        '</div>' +
        '<div style="font-size:17px;font-weight:600;line-height:1.35;margin-bottom:6px;color:#111;">' + esc(ad.headline) + '</div>' +
        mediaHtml +
        '<div style="font-size:13.5px;color:#52525B;line-height:1.55;margin-bottom:14px;">' + esc(ad.body) + '</div>' +
        '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">' +
          '<span style="font-size:11px;color:#A1A1AA;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(ad.display_url) + '</span>' +
          '<a class="sg-ad-cta" href="' + esc(ad.cta_url) + '" target="_blank" rel="noopener sponsored" style="background:#111;color:#fff;padding:8px 18px;border-radius:999px;font-size:12px;font-weight:500;text-decoration:none;white-space:nowrap;">' + esc(ad.cta_text || 'Learn More') + '</a>' +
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

    var whyBtn = container.querySelector('.sg-why-btn');
    if (whyBtn) {
      whyBtn.addEventListener('click', function () {
        if (confirm('SocialGem Ads matched this story to this page and your region (' + (ad.visitor_country || 'Global') + ').\n\nClick OK to opt out of personalized ads on this browser.')) {
          track({ event_type: 'consent', personalized_ads: 0, region: ad.visitor_country || 'GLOBAL' });
          whyBtn.innerText = 'Opted Out';
        }
      });
    }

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
    overlay.style.cssText = 'position:fixed;inset:0;z-index:2147483640;background:rgba(17,17,17,0.62);backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;padding:20px;font-family:Inter,-apple-system,BlinkMacSystemFont,sans-serif;';
    var mediaHtml = ad.media_url
      ? '<img src="' + esc(ad.media_url) + '" alt="" style="width:100%;max-height:230px;object-fit:cover;border-radius:14px;margin-bottom:14px;display:block;">'
      : '';
    overlay.innerHTML =
      '<div style="background:#fff;color:#111;border-radius:20px;max-width:440px;width:100%;padding:24px;position:relative;box-shadow:0 28px 60px rgba(0,0,0,0.32);">' +
        '<button class="sg-int-close" aria-label="Close ad" style="position:absolute;top:14px;right:14px;width:32px;height:32px;border-radius:999px;border:none;background:#F4F4F5;color:#52525B;cursor:pointer;font-size:18px;line-height:1;">&times;</button>' +
        '<div style="font-size:11px;font-weight:600;color:#007AFF;margin-bottom:10px;">Sponsored &bull; ' + esc(ad.brand_name) + '</div>' +
        mediaHtml +
        '<div style="font-size:21px;font-weight:600;line-height:1.25;margin-bottom:8px;">' + esc(ad.headline) + '</div>' +
        '<div style="font-size:14px;color:#52525B;line-height:1.55;margin-bottom:18px;">' + esc(ad.body) + '</div>' +
        '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">' +
          '<button class="sg-int-skip" style="background:none;border:none;color:#71717A;font-size:12.5px;cursor:pointer;">Continue to page</button>' +
          '<a class="sg-int-cta" href="' + esc(ad.cta_url) + '" target="_blank" rel="noopener sponsored" style="background:#111;color:#fff;padding:10px 22px;border-radius:999px;font-size:12.5px;font-weight:500;text-decoration:none;">' + esc(ad.cta_text || 'Learn More') + '</a>' +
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
      clearing_bid_usd: ad.clearing_bid_usd || null,
      serve_ts: ad.serve_ts || 0,
      serve_sig: ad.serve_sig || ''
    };
    if (!ad.is_house_ad) {
      track(Object.assign({ event_type: 'impression' }, baseMeta));
    }

    function close() { overlay.remove(); }
    overlay.querySelector('.sg-int-close').addEventListener('click', close);
    overlay.querySelector('.sg-int-skip').addEventListener('click', close);
    overlay.querySelector('.sg-int-cta').addEventListener('click', function () {
      if (!ad.is_house_ad) {
        track(Object.assign({ event_type: 'click', time_to_click_ms: Date.now() - renderTime, had_interaction: hadHumanInteraction }, baseMeta));
      }
      close();
    });
  }

  /**
   * Smart Auto Ads DOM Placement Engine
   * Finds clean, readable slots inside articles or main content — never breaks nav/header/footer.
   */
  function findAutoStorySlots(maxSlots, minGap) {
    var slots = [];
    var forbidden = 'nav, header, footer, aside, form, dialog, [role="dialog"], .sg-auto-slot';

    // 1. Prefer semantic article/main content containers
    var root = document.querySelector('article, main, [role="main"], .post-content, .entry-content, .article-content, .article-body') || document.body;
    if (!root) return slots;

    var paragraphs = Array.prototype.slice.call(root.querySelectorAll('p')).filter(function (p) {
      if (p.closest(forbidden)) return false;
      var txt = (p.innerText || '').trim();
      return txt.length >= 60 && p.offsetParent !== null;
    });

    if (paragraphs.length >= 2) {
      // Place after 2nd paragraph, then every `minGap` paragraphs up to maxSlots
      var targetIdx = 1;
      while (targetIdx < paragraphs.length && slots.length < maxSlots) {
        var anchor = paragraphs[targetIdx];
        var host = document.createElement('div');
        host.className = 'sg-auto-slot';
        if (anchor.parentNode) {
          anchor.parentNode.insertBefore(host, anchor.nextSibling);
          slots.push(host);
        }
        targetIdx += Math.max(3, minGap || 3);
      }
    } else if (root !== document.body) {
      // Short page or card-grid layout: append one clean slot at the bottom of <main>/<article>
      var endSlot = document.createElement('div');
      endSlot.className = 'sg-auto-slot';
      root.appendChild(endSlot);
      slots.push(endSlot);
    } else {
      // Fallback: insert cleanly before <footer> or at end of <body>
      var fbSlot = document.createElement('div');
      fbSlot.className = 'sg-auto-slot';
      var footer = document.querySelector('footer');
      if (footer && footer.parentNode) footer.parentNode.insertBefore(fbSlot, footer);
      else document.body.appendChild(fbSlot);
      slots.push(fbSlot);
    }

    return slots;
  }

  function canShowInterstitial(cooldownSec) {
    try {
      var key = '_sg_int_last';
      var last = parseInt(sessionStorage.getItem(key) || '0', 10);
      var now = Math.floor(Date.now() / 1000);
      if (last > 0 && (now - last) < cooldownSec) return false;
      sessionStorage.setItem(key, String(now));
      return true;
    } catch (e) {
      return true;
    }
  }

  function runAutoAds(ctx) {
    fetch(apiBase + '/api/serve.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        mode: 'auto',
        site_id: siteId,
        story_slots: 3,
        page_url: ctx.page_url,
        page_title: ctx.page_title,
        page_content: ctx.page_content
      })
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.success) return;
        var cfg = data.config || {};

        // 1. Auto-place Story Ads
        var storyAds = Array.isArray(data.story_ads) ? data.story_ads : [];
        if (cfg.story_ads_enabled !== false && storyAds.length) {
          var slots = findAutoStorySlots(storyAds.length, cfg.min_paragraphs_between || 3);
          for (var i = 0; i < slots.length && i < storyAds.length; i++) {
            renderStoryAd(slots[i], storyAds[i], ctx);
          }
        }

        // 2. Auto-show Post-Load Interstitial (respects cooldown & full page load)
        if (cfg.interstitial_enabled !== false && data.interstitial) {
          var showInt = function () {
            if (!canShowInterstitial(cfg.interstitial_cooldown_sec || 180)) return;
            setTimeout(function () {
              renderInterstitial(data.interstitial, ctx);
            }, cfg.interstitial_delay_ms || 1200);
          };
          if (document.readyState === 'complete') showInt();
          else window.addEventListener('load', showInt, { once: true });
        }
      })
      .catch(function () {});
  }

  // Optional legacy manual slot support
  function loadManualUnit(el, ctx) {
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
    var manualNodes = document.querySelectorAll('[data-sg-unit]');

    if (manualNodes.length > 0 && !siteId) {
      manualNodes.forEach(function (el) {
        var fmt = el.getAttribute('data-sg-format') || 'story_ad';
        if (fmt === 'interstitial') {
          if (document.readyState === 'complete') loadManualUnit(el, ctx);
          else window.addEventListener('load', function () { loadManualUnit(el, ctx); }, { once: true });
        } else {
          loadManualUnit(el, ctx);
        }
      });
      return;
    }

    // Default & Required: Full Auto Ads
    runAutoAds(ctx);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
