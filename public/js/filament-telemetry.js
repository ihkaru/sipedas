/**
 * Telemetri ringan untuk Laravel Filament v5 (SPA wire:navigate + Livewire).
 * Zero dependency, non-blocking, privacy-safe, tahan navigasi cepat & tutup tab.
 */
(function () {
  if (window.__doktervFilamentTelemetryLoaded) return;
  window.__doktervFilamentTelemetryLoaded = true;

  var ENDPOINT = '/a/telemetry/events';
  var SESSION_KEY = 'dv_filament_tel_session_v1';
  var SESSION_IDLE_MS = 30 * 60 * 1000;
  var FLUSH_INTERVAL_MS = 15000;
  var MAX_BATCH = 20;
  var MAX_KEEPALIVE_BYTES = 48000;

  var buffer = [];
  var activeScreen = normalizePath(window.location.pathname);
  var enteredAt = Date.now();
  var clickTimes = [];
  var lastClickTarget = null;
  var flushing = false;

  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = (Math.random() * 16) | 0;
      return (c === 'x' ? r : (r & 3) | 8).toString(16);
    });
  }

  function normalizePath(raw) {
    var clean = String(raw || '/').split('?')[0].split('#')[0].trim() || '/';
    return clean.replace(/\/\d+(?=\/|$)/g, '/:id').slice(0, 120);
  }

  function getSessionId() {
    var now = Date.now();
    try {
      var saved = JSON.parse(localStorage.getItem(SESSION_KEY) || 'null');
      if (saved && saved.id && now - saved.last < SESSION_IDLE_MS) {
        localStorage.setItem(SESSION_KEY, JSON.stringify({ id: saved.id, last: now }));
        return saved.id;
      }
    } catch (_) {}
    var fresh = uuid();
    try {
      localStorage.setItem(SESSION_KEY, JSON.stringify({ id: fresh, last: now }));
    } catch (_) {}
    return fresh;
  }

  function getCsrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function detectTheme() {
    return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
  }

  function detectPlatform() {
    return window.innerWidth < 768 ? 'filament_mobile' : 'filament_desktop';
  }

  function track(eventType, eventName, opts) {
    opts = opts || {};
    var props = opts.properties || {};
    props.channel = 'filament';

    buffer.push({
      client_event_id: uuid(),
      session_id: getSessionId(),
      event_type: eventType,
      event_name: String(eventName).slice(0, 100),
      screen_name: normalizePath(opts.screenName || activeScreen),
      prev_screen: opts.prevScreen ? normalizePath(opts.prevScreen) : undefined,
      duration_ms: typeof opts.durationMs === 'number' ? Math.max(0, Math.round(opts.durationMs)) : undefined,
      display_mode: 'browser',
      theme: detectTheme(),
      platform: detectPlatform(),
      app_version: 'filament-5',
      viewport_w: window.innerWidth,
      network_type: navigator.onLine ? 'online' : 'offline',
      properties: props,
      occurred_at: new Date().toISOString(),
    });

    if (buffer.length > 200) buffer = buffer.slice(-200);
    if (buffer.length >= MAX_BATCH) flush(false);
  }

  function chunkForKeepalive(events) {
    var chunks = [];
    var cur = [];
    var bytes = 14;
    for (var i = 0; i < events.length; i++) {
      var b = JSON.stringify(events[i]).length + 2;
      if (cur.length > 0 && bytes + b > MAX_KEEPALIVE_BYTES) {
        chunks.push(cur);
        cur = [events[i]];
        bytes = 14 + b;
      } else {
        cur.push(events[i]);
        bytes += b;
      }
    }
    if (cur.length > 0) chunks.push(cur);
    return chunks;
  }

  function flush(isUnload) {
    if (flushing || buffer.length === 0 || !navigator.onLine) return;
    var csrf = getCsrfToken();
    if (!csrf) return;

    var toSend = buffer.splice(0, buffer.length);
    var chunks = isUnload ? chunkForKeepalive(toSend) : [toSend.slice(0, 100)];
    if (!isUnload && toSend.length > 100) {
      buffer = toSend.slice(100).concat(buffer);
    }

    flushing = true;
    var done = 0;
    chunks.forEach(function (chunk) {
      fetch(ENDPOINT, {
        method: 'POST',
        keepalive: !!isUnload,
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrf,
          Accept: 'application/json',
        },
        body: JSON.stringify({ events: chunk }),
      })
        .catch(function () {})
        .finally(function () {
          done++;
          if (done === chunks.length) flushing = false;
        });
    });
  }

  // Initial page open
  track('lifecycle', 'app_open', { screenName: activeScreen });

  // Livewire SPA navigation (wire:navigate)
  document.addEventListener('livewire:navigated', function () {
    var next = normalizePath(window.location.pathname);
    var now = Date.now();
    if (next !== activeScreen) {
      track('screen_view', 'screen_viewed', { screenName: activeScreen, durationMs: now - enteredAt });
      track('navigation', 'route_changed', { prevScreen: activeScreen, screenName: next });
      activeScreen = next;
      enteredAt = now;
    }
  });

  // Livewire round-trip latency, validation error hotspots & zero-result table friction
  document.addEventListener('livewire:init', function () {
    if (!window.Livewire || typeof window.Livewire.hook !== 'function') return;
    window.Livewire.hook('request', function (ctx) {
      var started = Date.now();
      ctx.succeed(function (res) {
        var ms = Date.now() - started;
        if (ms >= 600) {
          track('api_perf', 'livewire_slow_update', {
            durationMs: ms,
            properties: { status: res && res.status ? res.status : 200 },
          });
        }
        // Deteksi tabel kosong pasca-filter (indikator friksi UX pencarian/filter)
        window.setTimeout(function () {
          var emptyState = document.querySelector('.fi-ta-empty-state');
          var hasActiveFilter = !!document.querySelector('.fi-ta-filters-indicator, .fi-badge');
          if (emptyState && hasActiveFilter) {
            track('funnel', 'table_empty_after_filter');
          }
        }, 120);
      });
      ctx.fail(function (res) {
        var status = res && res.status ? res.status : 0;
        track('error', status === 422 ? 'validation_error' : 'livewire_request_error', {
          properties: { status: status, duration_ms: Date.now() - started },
        });
      });
    });
  });

  // Action clicks & rage-click detection (tanpa menangkap nilai input/PII)
  document.addEventListener(
    'click',
    function (e) {
      var el = e.target && e.target.closest ? e.target.closest('button, a, [role="button"]') : null;
      if (el) {
        var label = (el.getAttribute('aria-label') || el.getAttribute('data-fi-action') || el.textContent || '')
          .replace(/\s+/g, ' ')
          .trim()
          .slice(0, 48);
        if (label && el.closest('.fi-header-actions, .fi-ta-actions, .fi-ta-header-toolbar, .fi-modal-footer-actions')) {
          track('action', 'fi_action_click', { properties: { label: label } });
        }
        return;
      }

      // Rage click pada elemen non-interaktif (3 klik < 1.2 detik)
      var now = Date.now();
      if (lastClickTarget === e.target) {
        clickTimes = clickTimes.filter(function (t) {
          return now - t < 1200;
        });
        clickTimes.push(now);
        if (clickTimes.length >= 3) {
          clickTimes = [];
          track('action', 'rage_click', { properties: { tag: (e.target && e.target.tagName) || 'UNKNOWN' } });
        }
      } else {
        lastClickTarget = e.target;
        clickTimes = [now];
      }
    },
    true
  );

  // Core Web Vitals
  if (window.PerformanceObserver) {
    try {
      var lcpObs = new PerformanceObserver(function (list) {
        var entries = list.getEntries();
        var last = entries[entries.length - 1];
        if (last) track('web_vital', 'LCP', { properties: { value: Math.round(last.startTime) } });
      });
      lcpObs.observe({ type: 'largest-contentful-paint', buffered: true });
    } catch (_) {}

    try {
      var navObs = new PerformanceObserver(function (list) {
        var nav = list.getEntries()[0];
        if (nav && nav.responseStart > 0) {
          track('web_vital', 'TTFB', { properties: { value: Math.round(nav.responseStart) } });
        }
      });
      navObs.observe({ type: 'navigation', buffered: true });
    } catch (_) {}

    try {
      var clsVal = 0;
      var clsObs = new PerformanceObserver(function (list) {
        list.getEntries().forEach(function (entry) {
          if (!entry.hadRecentInput && typeof entry.value === 'number') clsVal += entry.value;
        });
      });
      clsObs.observe({ type: 'layout-shift', buffered: true });
      document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden' && clsVal > 0) {
          track('web_vital', 'CLS', { properties: { value: Number(clsVal.toFixed(4)) } });
          clsVal = 0;
        }
      });
    } catch (_) {}
  }

  // Runtime errors
  window.addEventListener('error', function (e) {
    track('error', 'js_error', {
      properties: {
        message: String(e.message || 'Unknown').slice(0, 160),
        source: normalizePath(e.filename || ''),
      },
    });
  });

  window.addEventListener('unhandledrejection', function (e) {
    var msg = e.reason && e.reason.message ? e.reason.message : String(e.reason || 'Rejection');
    track('error', 'unhandled_rejection', { properties: { message: msg.slice(0, 160) } });
  });

  // Lifecycle flush (tahan keluar-masuk tab & bfcache)
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') {
      track('screen_view', 'screen_viewed', { screenName: activeScreen, durationMs: Date.now() - enteredAt });
      track('lifecycle', 'app_background');
      flush(true);
    } else {
      enteredAt = Date.now();
      track('lifecycle', 'app_resume');
    }
  });

  window.addEventListener('pagehide', function (e) {
    if (!e.persisted) {
      track('lifecycle', 'app_close');
      flush(true);
    }
  });

  window.setInterval(function () {
    if (document.visibilityState === 'visible' && buffer.length > 0) {
      flush(false);
    }
  }, FLUSH_INTERVAL_MS);
})();
