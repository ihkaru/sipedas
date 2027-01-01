/* ============================================================================
 * Dokter V Web Landing Page — Full Blank-Canvas-to-UI 6-Cursor Choreography
 * - Priorities: `Masuk Panel Web` & `Masuk Web` FINISH FIRST (~0.5–0.8s)!
 * - Every hero/navbar/mock UI element starts blank & is drafted by cursors
 * - transitions.dev scroll reveal (`IntersectionObserver`) for all sections below
 * - 120Hz zero-layout-thrash: WeakMap frame rect cache, cached orbit, GPU only
 * ============================================================================ */
(() => {
  'use strict';

  const prefersReduced = () =>
    typeof window === 'undefined' ||
    !window.matchMedia ||
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const smoothEase = (t) => {
    const c = Math.min(Math.max(t, 0), 1);
    const u = Math.pow(c, 0.86);
    return u * u * u * (10 - 15 * u + 6 * u * u);
  };

  const fitts = (dist, size, pace = 0.68) =>
    (105 + 115 * Math.log2(dist / Math.max(size, 6) + 1)) * pace;

  const frameDragDur = (w, h, minMs = 150, maxMs = 320) => {
    const diag = Math.hypot(Math.max(w, 20), Math.max(h, 20));
    return Math.min(Math.max(165 + 88 * Math.log2(diag / 26 + 1), minMs), maxMs);
  };

  const lerpAngle = (cur, target, k) =>
    cur + Math.atan2(Math.sin(target - cur), Math.cos(target - cur)) * k;

  const edgePoint = (pt, vw, vh) => {
    const ds = [pt.x, vw - pt.x, pt.y, vh - pt.y];
    const i = ds.indexOf(Math.min(...ds));
    const cx = Math.min(Math.max(pt.x, 0), vw);
    const cy = Math.min(Math.max(pt.y, 0), vh);
    return [
      { x: -58, y: cy },
      { x: vw + 58, y: cy },
      { x: cx, y: -58 },
      { x: cx, y: vh + 58 },
    ][i];
  };

  // Per-frame rect cache (1× read per element per rAF tick)
  let cacheEpoch = 0;
  const rectCache = new WeakMap();
  const rectEpoch = new WeakMap();
  const resetRectCache = () => {
    cacheEpoch += 1;
  };
  const cachedRect = (el) => {
    if (rectEpoch.get(el) === cacheEpoch) {
      const hit = rectCache.get(el);
      if (hit) return hit;
    }
    const r = el.getBoundingClientRect();
    rectCache.set(el, r);
    rectEpoch.set(el, cacheEpoch);
    return r;
  };

  const resolveAnchor = (a) => {
    if (a.kind === 'point') return a.point;
    if (a.kind === 'getter') return a.get();
    const r = cachedRect(a.el);
    return {
      x: r.left + r.width * a.fx + (a.dx || 0),
      y: r.top + r.height * a.fy + (a.dy || 0),
    };
  };

  const TOOL_SVG = {
    arrow: '<path class="dvc-body" d="M2 2L14 6.7L8.7 8.7L6.7 14Z"/>',
    cross:
      '<path class="dvc-rim" d="M8 2.5V13.5M2.5 8H13.5"/><circle class="dvc-rim" cx="8" cy="8" r="2.8"/><path class="dvc-ink" d="M8 2.5V13.5M2.5 8H13.5"/><circle class="dvc-ink" cx="8" cy="8" r="2.8"/>',
    ibeam:
      '<path class="dvc-rim" d="M6 2.5H10M6 13.5H10M8 2.5V13.5"/><path class="dvc-ink" d="M6 2.5H10M6 13.5H10M8 2.5V13.5"/>',
    type:
      '<path class="dvc-rim" d="M3.5 3.5H12.5M8 3.5V13M5.8 13H10.2"/><path class="dvc-ink" d="M3.5 3.5H12.5M8 3.5V13M5.8 13H10.2"/>',
    eyedropper:
      '<path class="dvc-rim" d="M3 13l2.2-.5L12.6 5.1 10.9 3.4 3.5 10.8zM9.2 3.2l3.6 3.6"/><path class="dvc-body" d="M3 13l2.2-.5L12.6 5.1 10.9 3.4 3.5 10.8z"/><path class="dvc-ink" d="M9.2 3.2l3.6 3.6"/>',
  };

  const HOTSPOT = {
    arrow: { x: 2, y: 2 },
    cross: { x: 8, y: 8 },
    ibeam: { x: 8, y: 8 },
    type: { x: 8, y: 8 },
    eyedropper: { x: 3, y: 13 },
  };
  const ARROW_REST = Math.atan2(-1, -1);

  class Hand {
    constructor(layer, tone, label, startPos, tiltDeg) {
      this.el = document.createElement('i');
      this.el.className = `dvc-hand k-${tone}`;
      this.iconEl = document.createElement('span');
      this.iconEl.className = 'dvc-icon';
      this.tagEl = document.createElement('span');
      this.tagEl.className = 'dvc-tag';
      this.tagEl.textContent = label;
      this.tagEl.style.rotate = `${tiltDeg}deg`;
      this.el.append(this.iconEl, this.tagEl);
      layer.append(this.el);

      this.acts = [];
      this.pos = startPos;
      this.at = { kind: 'point', point: startPos };
      this.tool = null;
      this.down = false;
      this.aim = false;
      this.free = 0;
      this.heading = ARROW_REST;
      this.lastTx = NaN;
      this.lastTy = NaN;
      this.lastAngle = NaN;
      this.setTool('arrow');
      this.place(startPos);
    }

    setTool(t) {
      if (t === this.tool) return;
      this.tool = t;
      this.iconEl.innerHTML = `<svg viewBox="0 0 16 16" aria-hidden="true">${TOOL_SVG[t]}</svg>`;
      const hs = HOTSPOT[t];
      this.iconEl.style.transformOrigin = `${hs.x}px ${hs.y}px`;
    }

    setTag(txt) {
      this.tagEl.textContent = txt;
    }

    setDown(d) {
      if (d === this.down) return;
      this.down = d;
      this.el.classList.toggle('is-down', d);
    }

    place(p) {
      const tool = this.tool || 'arrow';
      const dx = p.x - this.pos.x;
      const dy = p.y - this.pos.y;
      if (this.aim && tool === 'arrow' && Math.hypot(dx, dy) > 0.8) {
        this.heading = lerpAngle(this.heading, Math.atan2(dy, dx), 0.25);
      } else if (tool === 'arrow' && Math.hypot(dx, dy) > 1.2) {
        this.heading = lerpAngle(this.heading, Math.atan2(dy, dx), 0.14);
      } else {
        this.heading = lerpAngle(this.heading, ARROW_REST, 0.25);
      }
      this.pos = p;
      const hs = HOTSPOT[tool];
      const tx = p.x - hs.x;
      const ty = p.y - hs.y;
      if (Number.isNaN(this.lastTx) || Math.abs(tx - this.lastTx) >= 0.18 || Math.abs(ty - this.lastTy) >= 0.18) {
        this.lastTx = tx;
        this.lastTy = ty;
        this.el.style.transform = `translate3d(${tx.toFixed(1)}px, ${ty.toFixed(1)}px, 0)`;
      }
      const rawAng = tool === 'arrow' ? (this.aim ? this.heading - ARROW_REST : (this.heading - ARROW_REST) * 0.18) : 0;
      const ang = Math.abs(rawAng) > 0.01 ? rawAng : 0;
      if (Number.isNaN(this.lastAngle) || Math.abs(ang - this.lastAngle) >= 0.012) {
        this.lastAngle = ang;
        this.iconEl.style.rotate = ang !== 0 ? `${ang.toFixed(3)}rad` : '';
      }
    }

    moveTo(target, t0, size, tool = 'arrow', pace = 0.66) {
      const start = Math.max(t0, this.free);
      const p0 = resolveAnchor(this.at);
      const p1 = resolveAnchor(target);
      const dist = Math.hypot(p1.x - p0.x, p1.y - p0.y);
      if (dist < 2) {
        this.setTool(tool);
        this.at = target;
        this.free = start;
        return start;
      }
      const bow = (Math.random() < 0.5 ? -1 : 1) * (0.03 + Math.random() * 0.04);
      const tEnd = start + fitts(dist, size, pace);
      this.acts.push({ t0: start, t1: tEnd, from: this.at, to: target, tool, bow });
      this.at = target;
      this.free = tEnd;
      return tEnd;
    }

    drag(target, t0, t1, tool = 'cross') {
      this.acts.push({ t0, t1, from: this.at, to: target, tool, down: true, bow: 0 });
      this.at = target;
      this.free = Math.max(this.free, t1);
    }

    orbit(centerEl, t0, dur, phase, radiusK, speed) {
      const r = centerEl.getBoundingClientRect();
      const cx = r.left + r.width / 2;
      const cy = r.top + r.height / 2;
      const rx = Math.max(r.width * 0.44, 100) * radiusK;
      const ry = Math.max(r.height * 0.4, 78) * radiusK;
      const getPt = (tNow) => {
        const a = phase + speed * (tNow - t0);
        return { x: cx + Math.cos(a) * rx, y: cy + Math.sin(a) * ry };
      };
      const startPt = this.pos;
      const flyMs = 340 + Math.random() * 120;
      this.acts.push({
        t0,
        t1: t0 + dur,
        from: this.at,
        to: this.at,
        tool: 'arrow',
        aim: true,
        path: (_p, tNow) => {
          const dest = getPt(tNow);
          const k = smoothEase(Math.min((tNow - t0) / flyMs, 1));
          return { x: startPt.x + (dest.x - startPt.x) * k, y: startPt.y + (dest.y - startPt.y) * k };
        },
      });
      this.at = { kind: 'getter', get: () => getPt(t0 + dur) };
      this.free = t0 + dur * 0.5;
    }

    update(now) {
      while (this.acts.length > 1 && this.acts[0].t1 < now) this.acts.shift();
      const act = this.acts[0];
      if (!act) return;
      this.setTool(act.tool);
      this.setDown(Boolean(act.down && now >= act.t0 && now < act.t1));
      this.aim = Boolean(act.aim && now >= act.t0 && now < act.t1);
      const t = Math.min(Math.max((now - act.t0) / Math.max(act.t1 - act.t0, 1), 0), 1);
      if (act.path) {
        this.place(act.path(t, now));
        return;
      }
      const p0 = resolveAnchor(act.from);
      const p1 = resolveAnchor(act.to);
      const e = smoothEase(t);
      const dx = p1.x - p0.x;
      const dy = p1.y - p0.y;
      const arc = (act.bow || 0) * Math.sin(Math.PI * e);
      this.place({ x: p0.x + dx * e - dy * arc, y: p0.y + dy * e + dx * arc });
    }

    remove() {
      this.el.remove();
    }
  }

  // Typing Engine (CSS.highlights + clip-path fallback + typo slip)
  const buildSlices = (el) => {
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    const chars = [];
    const slices = [];
    let cursor = 0;
    let node = walker.nextNode();
    while (node) {
      const txt = node.nodeValue || '';
      if (txt.length > 0 && !node.parentElement?.closest('svg, .dvc-overlay, .dvc-hands')) {
        const g = Array.from(txt);
        const cu = [];
        let off = 0;
        for (const ch of g) {
          cu.push(off);
          off += ch.length;
          chars.push(ch);
        }
        cu.push(off);
        slices.push({ node, start: cursor, end: cursor + g.length, cu });
        cursor += g.length;
      }
      node = walker.nextNode();
    }
    return { chars, slices };
  };

  const setRangeAt = (range, slices, idx) => {
    const last = slices[slices.length - 1];
    if (!last) return;
    if (idx >= last.end) {
      range.setStart(last.node, last.cu[last.cu.length - 1]);
      range.setEnd(last.node, last.cu[last.cu.length - 1]);
      return;
    }
    const clamped = Math.max(0, idx);
    for (const s of slices) {
      if (clamped >= s.start && clamped < s.end) {
        range.setStart(s.node, s.cu[clamped - s.start]);
        range.setEnd(last.node, last.cu[last.cu.length - 1]);
        return;
      }
    }
  };

  const SWATCHES = [
    { label: 'BPS Blue', hex: '#008ED6', bg: 'linear-gradient(135deg, #004e78 0%, #006aa3 56%, #008ed6 100%)' },
    { label: 'BPS Green', hex: '#5EA828', bg: 'linear-gradient(135deg, #2d5a16 0%, #447e20 55%, #5ea828 100%)' },
    { label: 'BPS Amber', hex: '#E4851A', bg: 'linear-gradient(135deg, #9a470c 0%, #c46a10 55%, #e4851a 100%)' },
    { label: 'Knot Teal', hex: '#0D9488', bg: 'linear-gradient(135deg, #0b5e57 0%, #0f766e 55%, #0d9488 100%)' },
    { label: 'Default', hex: '#006AA3', bg: '' },
  ];

  const FONT_STEPS = [
    { label: 'Newsreader', family: '"Newsreader", Georgia, serif', scale: 1.08, color: '#FEF08A', italic: 'italic' },
    { label: 'Plex Mono', family: '"IBM Plex Mono", ui-monospace, monospace', scale: 0.9, color: '#A5F3FC', italic: 'normal' },
    { label: 'Google Sans', family: '', scale: 1.0, color: '', italic: 'normal' },
  ];

  // Below-the-fold smooth scroll reveal + count-up + active nav ScrollSpy (Jan 2027)
  const animateCountUp = (el) => {
    if (!el || el.dataset.counted === '1') return;
    el.dataset.counted = '1';
    const target = Number.parseInt(el.getAttribute('data-count-to') || el.textContent || '0', 10);
    if (!Number.isFinite(target) || target <= 0 || prefersReduced()) {
      el.textContent = String(target || el.textContent || '');
      return;
    }
    const dur = 580;
    const t0 = performance.now();
    const step = (now) => {
      const p = Math.min(Math.max((now - t0) / dur, 0), 1);
      const eased = 1 - Math.pow(1 - p, 3);
      el.textContent = String(Math.round(target * eased));
      if (p < 1) requestAnimationFrame(step);
      else el.textContent = String(target);
    };
    requestAnimationFrame(step);
  };

  const initScrollSpy = () => {
    const links = Array.from(document.querySelectorAll('.dv-nav-links a[href^="#"]'));
    if (links.length === 0 || typeof IntersectionObserver !== 'function') return;
    const map = new Map();
    const sections = [];
    for (const link of links) {
      const id = link.getAttribute('href')?.slice(1);
      const sec = id ? document.getElementById(id) : null;
      if (sec) {
        map.set(sec, link);
        sections.push(sec);
      }
    }
    if (sections.length === 0) return;
    const setActive = (activeLink) => {
      links.forEach((l) => l.classList.toggle('is-active', l === activeLink));
    };
    const spy = new IntersectionObserver(
      (entries) => {
        const visible = entries
          .filter((e) => e.isIntersecting)
          .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
        if (visible.length > 0) {
          const link = map.get(visible[0].target);
          if (link) setActive(link);
        }
      },
      { rootMargin: '-25% 0px -60% 0px', threshold: 0 },
    );
    sections.forEach((s) => spy.observe(s));
  };

  const initScrollReveals = () => {
    initScrollSpy();
    const els = Array.from(document.querySelectorAll('[data-reveal]'));
    const counters = Array.from(document.querySelectorAll('[data-count-to]'));
    if (els.length === 0 && counters.length === 0) return;

    if (prefersReduced() || typeof IntersectionObserver !== 'function') {
      document.documentElement.classList.remove('dv-js-reveal');
      els.forEach((el) => el.classList.add('is-in'));
      return;
    }

    window.__dvRevealMounted = true;

    const revealNode = (el) => {
      el.classList.add('is-in');
      el.querySelectorAll('[data-count-to]').forEach(animateCountUp);
      if (el.hasAttribute('data-count-to')) animateCountUp(el);
    };

    const removeSweepListeners = () => {
      window.removeEventListener('hashchange', queueSweep);
      window.removeEventListener('scroll', queueSweep);
    };

    // Immediately reveal anything already in or above the viewport (e.g. reload mid-page / hash jump)
    const sweepAboveFold = () => {
      const vh = window.innerHeight || 800;
      let remaining = 0;
      for (const el of els) {
        if (el.classList.contains('is-in')) continue;
        if (el.getBoundingClientRect().top < vh * 0.96) {
          revealNode(el);
        } else {
          remaining += 1;
        }
      }
      if (remaining === 0) removeSweepListeners();
    };

    const io = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting || entry.boundingClientRect.top < 0) {
            revealNode(entry.target);
            io.unobserve(entry.target);
          }
        }
      },
      { threshold: 0.08, rootMargin: '0px 0px -28px 0px' },
    );
    els.forEach((el) => io.observe(el));

    // Handle anchor jumps & ultra-fast flick scrolling safely; self-cleans when all revealed
    let sweepQueued = false;
    function queueSweep() {
      if (sweepQueued) return;
      sweepQueued = true;
      requestAnimationFrame(() => {
        sweepQueued = false;
        sweepAboveFold();
      });
    }
    window.addEventListener('hashchange', queueSweep, { passive: true });
    window.addEventListener('scroll', queueSweep, { passive: true });
    requestAnimationFrame(sweepAboveFold);
  };

  const revealEl = (el, cls = 'dvc-arrive') => {
    if (!el) return;
    el.classList.add('dvc-settled');
    el.classList.remove('dvc-hidden');
    if (cls) {
      el.classList.remove('dvc-arrive', 'dvc-arrive-cta');
      el.classList.add(cls);
      const done = (e) => {
        if (e.target !== el) return;
        el.removeEventListener('animationend', done);
        requestAnimationFrame(() => el.classList.remove(cls));
      };
      el.addEventListener('animationend', done);
      setTimeout(() => el.classList.remove(cls), 520);
    }
  };

  // 120Hz frame-rate-independent pointer-reactive hero backdrop (pure GPU, auto-sleep)
  const initInteractiveBackdrop = () => {
    if (prefersReduced()) return;
    if (!window.matchMedia || !window.matchMedia('(pointer: fine)').matches) return;
    const hero = document.querySelector('.dv-hero-section');
    const spot = document.getElementById('dv-mouse-spotlight');
    const layers = Array.from(document.querySelectorAll('[data-px-depth]')).map((el) => ({
      el,
      depth: Number.parseFloat(el.getAttribute('data-px-depth') || '0') || 0,
    }));
    if (!hero || (!spot && layers.length === 0)) return;

    let heroRect = hero.getBoundingClientRect();
    let targetNx = 0; // -1..1
    let targetNy = 0; // -1..1
    let curNx = 0;
    let curNy = 0;
    let targetSx = heroRect.width * 0.5;
    let targetSy = heroRect.height * 0.45;
    let curSx = targetSx;
    let curSy = targetSy;
    let raf = null;
    let lastTs = 0;

    const refreshRect = () => {
      heroRect = hero.getBoundingClientRect();
    };
    window.addEventListener('resize', refreshRect, { passive: true });
    window.addEventListener('scroll', refreshRect, { passive: true });

    const startLoop = () => {
      if (raf !== null || document.hidden) return;
      lastTs = performance.now();
      raf = requestAnimationFrame(step);
    };

    const step = (ts) => {
      raf = null;
      const dt = Math.min(Math.max((ts - lastTs) / 1000, 0.001), 0.05);
      lastTs = ts;
      // Time-adjusted exponential smoothing (consistent across 60Hz/120Hz/144Hz)
      const k = 1 - Math.pow(0.0012, dt);

      curNx += (targetNx - curNx) * k;
      curNy += (targetNy - curNy) * k;
      curSx += (targetSx - curSx) * k;
      curSy += (targetSy - curSy) * k;

      if (spot) {
        spot.style.transform = `translate3d(${(curSx - 340).toFixed(1)}px, ${(curSy - 340).toFixed(1)}px, 0)`;
      }
      for (const l of layers) {
        const tx = (curNx * l.depth).toFixed(2);
        const ty = (curNy * l.depth * 0.72).toFixed(2);
        l.el.style.transform = `translate3d(${tx}px, ${ty}px, 0)`;
      }

      const moving =
        Math.abs(targetNx - curNx) > 0.002 ||
        Math.abs(targetNy - curNy) > 0.002 ||
        Math.abs(targetSx - curSx) > 0.35 ||
        Math.abs(targetSy - curSy) > 0.35;
      if (moving && !document.hidden) {
        raf = requestAnimationFrame(step);
      }
    };

    hero.addEventListener(
      'pointermove',
      (e) => {
        if (e.pointerType !== 'mouse' && e.pointerType !== 'pen') return;
        const x = e.clientX - heroRect.left;
        const y = e.clientY - heroRect.top;
        targetSx = x;
        targetSy = y;
        targetNx = heroRect.width > 0 ? Math.max(-1, Math.min(1, (x / heroRect.width) * 2 - 1)) : 0;
        targetNy = heroRect.height > 0 ? Math.max(-1, Math.min(1, (y / heroRect.height) * 2 - 1)) : 0;
        spot?.classList.add('is-tracking');
        startLoop();
      },
      { passive: true },
    );

    hero.addEventListener(
      'pointerleave',
      () => {
        targetNx = 0;
        targetNy = 0;
        spot?.classList.remove('is-tracking');
        startLoop();
      },
      { passive: true },
    );

    document.addEventListener('visibilitychange', () => {
      if (document.hidden && raf !== null) {
        cancelAnimationFrame(raf);
        raf = null;
      }
    });
  };

  const mount = () => {
    initScrollReveals();
    initInteractiveBackdrop();

    const stage = document.querySelector('[data-dvc="stage"]');
    if (!stage || prefersReduced()) {
      document.documentElement.classList.remove('dvc-boot-blank');
      return;
    }

    const overlay = document.createElement('div');
    overlay.className = 'dvc-overlay';
    overlay.setAttribute('aria-hidden', 'true');
    const handsLayer = document.createElement('div');
    handsLayer.className = 'dvc-hands';
    handsLayer.setAttribute('aria-hidden', 'true');
    document.body.append(overlay, handsLayer);

    const hlReg = globalThis.CSS?.highlights || null;
    const untyped = hlReg && typeof globalThis.Highlight === 'function' ? new globalThis.Highlight() : null;
    if (hlReg && untyped) hlReg.set('dvc-untyped', untyped);

    let rafId = null;
    let idleTimer = null;
    let active = false;
    let epoch = 0;
    let idleCycle = 0;
    let hands = [];
    let events = [];
    let drivers = [];
    let restores = [];
    let leaves = [];
    let hiddenEls = [];

    const primeBlank = (els) => {
      hiddenEls = [];
      for (const el of els) {
        if (!el) continue;
        el.classList.add('dvc-hidden', 'dvc-settled');
        el.classList.remove('dvc-arrive', 'dvc-arrive-cta');
        hiddenEls.push(el);
      }
    };

    const flushHidden = () => {
      for (const el of hiddenEls) {
        el.classList.remove('dvc-hidden');
        el.classList.add('dvc-settled');
      }
      hiddenEls = [];
    };

    const clearOverlays = () => {
      overlay.innerHTML = '';
      hands.forEach((h) => h.remove());
      hands = [];
      events = [];
      drivers = [];
      for (const leaf of leaves) {
        if (leaf.slip) leaf.slip.remove();
        if (leaf.range && untyped) untyped.delete(leaf.range);
        leaf.el.style.clipPath = leaf.origClip;
      }
      leaves = [];
      untyped?.clear();
      while (restores.length) {
        const fn = restores.pop();
        try { fn(); } catch { /* ignore */ }
      }
      flushHidden();
      document.documentElement.classList.remove('dvc-boot-blank');
    };

    const stop = () => {
      epoch += 1;
      active = false;
      if (rafId !== null) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      clearOverlays();
    };

    const drawGuide = (x, y, vertical, span, t0, dur = 360, hold = 1500, color = 'amber') => {
      const g = document.createElement('div');
      g.className = `dvc-guide ${vertical ? 'is-v' : 'is-h'} c-${color}`;
      g.style.left = `${x}px`;
      g.style.top = `${y}px`;
      if (vertical) {
        g.style.height = `${span}px`;
        g.style.transform = 'scaleY(0)';
      } else {
        g.style.width = `${span}px`;
        g.style.transform = 'scaleX(0)';
      }
      overlay.append(g);
      drivers.push({
        t0,
        t1: t0 + dur,
        fn: (p) => {
          const s = Math.min(smoothEase(p) * 1.05, 1).toFixed(3);
          g.style.transform = vertical ? `scaleY(${s})` : `scaleX(${s})`;
        },
      });
      events.push({ t: t0 + dur + hold, fired: false, fn: () => g.classList.add('is-leaving') });
      events.push({ t: t0 + dur + hold + 420, fired: false, fn: () => g.remove() });
    };

    const createFrame = (variant = 'blue') => {
      const el = document.createElement('div');
      el.className = `dvc-frame is-${variant}`;
      el.innerHTML = '<i class="tl"></i><i class="tr"></i><i class="bl"></i><i class="br"></i><span class="dvc-badge"></span>';
      el._badge = el.querySelector('.dvc-badge');
      overlay.append(el);
      return el;
    };

    const posFrame = (el, x, y, w, h, label) => {
      const rx = Math.round(x);
      const ry = Math.round(y);
      const rw = Math.max(0, Math.round(w));
      const rh = Math.max(0, Math.round(h));
      const key = `${rx}:${ry}:${rw}:${rh}:${label || ''}`;
      if (el.dataset.k === key) return;
      el.dataset.k = key;
      el.style.left = `${rx}px`;
      el.style.top = `${ry}px`;
      el.style.width = `${rw}px`;
      el.style.height = `${rh}px`;
      if (el._badge) el._badge.textContent = label || `${rw} × ${rh}`;
    };

    const spawnRipple = (pt, color) => {
      const el = document.createElement('span');
      el.className = 'dvc-ripple';
      el.style.left = `${pt.x}px`;
      el.style.top = `${pt.y}px`;
      el.style.borderColor = color;
      overlay.append(el);
      setTimeout(() => el.remove(), 520);
    };

    const createPill = (x, y) => {
      const el = document.createElement('div');
      el.className = 'dvc-inspector-pill';
      el.style.left = `${Math.min(Math.max(x, 12), Math.max(12, window.innerWidth - 180))}px`;
      el.style.top = `${Math.max(12, y)}px`;
      overlay.append(el);
      return el;
    };

    const draftEl = (hand, el, t0, variant = 'blue', opts = {}) => {
      if (!el) return t0;
      const r = el.getBoundingClientRect();
      if (r.width < 6 || r.height < 6 || r.bottom < -20 || r.top > window.innerHeight + 20) {
        if (opts.reveal) events.push({ t: t0, fired: false, fn: () => revealEl(el, opts.arriveClass || '') });
        return t0;
      }
      const pace = opts.pace || 0.66;
      const arr = hand.moveTo({ kind: 'element', el, fx: 0, fy: 0 }, t0, Math.min(r.width, r.height, 44), 'cross', pace);
      const dStart = arr + (opts.fast ? 12 : 20);
      const dEnd = dStart + frameDragDur(r.width, r.height, opts.fast ? 120 : 155, opts.fast ? 210 : 320);
      let frame = null;
      let box = r;
      events.push({
        t: dStart,
        fired: false,
        fn: () => {
          box = el.getBoundingClientRect();
          frame = createFrame(variant);
          posFrame(frame, box.left, box.top, 0, 0, opts.label);
        },
      });
      hand.drag({ kind: 'element', el, fx: 1, fy: 1 }, dStart, dEnd, 'cross');
      drivers.push({
        t0: dStart,
        t1: dEnd,
        fn: (p) => {
          if (!frame) return;
          const e = smoothEase(p);
          posFrame(frame, box.left, box.top, box.width * e, box.height * e, opts.label);
        },
      });
      events.push({
        t: dEnd,
        fired: false,
        fn: () => {
          if (opts.reveal) revealEl(el, opts.arriveClass || 'dvc-arrive');
          const hex = variant === 'green' ? '#5EA828' : variant === 'amber' ? '#E4851A' : variant === 'teal' ? '#0D9488' : '#008ED6';
          spawnRipple({ x: box.left + box.width / 2, y: box.top + box.height / 2 }, hex);
        },
      });
      const fadeDelay = opts.fadeDelay ?? 260;
      events.push({ t: dEnd + fadeDelay, fired: false, fn: () => frame?.classList.add('is-leaving') });
      events.push({ t: dEnd + fadeDelay + 380, fired: false, fn: () => frame?.remove() });
      return dEnd;
    };

    const typeEl = (hand, el, t0, maxMs = 640, withTypo = false, revealFirst = false) => {
      if (!el) return t0;
      const { chars, slices } = buildSlices(el);
      const r = el.getBoundingClientRect();
      if (chars.length === 0 || r.height === 0 || r.bottom < -20 || r.top > window.innerHeight + 20) {
        if (revealFirst) events.push({ t: t0, fired: false, fn: () => revealEl(el, '') });
        return t0;
      }

      const leaf = { el, chars, slices, range: null, slip: null, origClip: el.style.clipPath };
      if (untyped) {
        const range = document.createRange();
        setRangeAt(range, slices, 0);
        leaf.range = range;
        untyped.add(range);
      } else {
        el.style.clipPath = 'inset(0 100% 0 0)';
      }
      leaves.push(leaf);

      if (revealFirst) {
        events.push({ t: t0, fired: false, fn: () => revealEl(el, '') });
      }

      const arr = hand.moveTo({ kind: 'element', el, fx: 0, fy: 0.5 }, t0, 32, 'ibeam');
      const total = chars.length;
      const dur = Math.min(maxMs, Math.max(220, total * 22));
      const typoAt = withTypo && total > 10 ? Math.floor(total * 0.42) : -1;

      drivers.push({
        t0: arr,
        t1: arr + dur,
        fn: (p) => {
          const shown = Math.round(total * p);
          if (leaf.range && untyped) {
            try { setRangeAt(leaf.range, leaf.slices, shown); } catch { /* ignore */ }
          } else {
            const pct = Math.max(0, 100 - p * 100);
            el.style.clipPath = pct <= 0.5 ? leaf.origClip : `inset(0 ${pct.toFixed(1)}% 0 0)`;
          }
          if (typoAt > 0 && shown >= typoAt && shown <= typoAt + 2) {
            if (!leaf.slip) {
              const s = document.createElement('span');
              s.className = 'dvc-slip';
              s.textContent = 'k';
              overlay.append(s);
              leaf.slip = s;
            }
            const lr = leaf.range ? leaf.range.getBoundingClientRect() : el.getBoundingClientRect();
            leaf.slip.style.left = `${lr.width > 0 ? lr.left : r.left}px`;
            leaf.slip.style.top = `${lr.height > 0 ? lr.top : r.top}px`;
          } else if (leaf.slip) {
            leaf.slip.remove();
            leaf.slip = null;
          }
        },
      });
      events.push({
        t: arr + dur + 16,
        fired: false,
        fn: () => {
          if (leaf.slip) { leaf.slip.remove(); leaf.slip = null; }
          if (leaf.range && untyped) { untyped.delete(leaf.range); leaf.range = null; }
          el.style.clipPath = leaf.origClip;
        },
      });
      hand.acts.push({ t0: arr, t1: arr + dur, from: hand.at, to: { kind: 'element', el, fx: 0.9, fy: 0.5 }, tool: 'ibeam', down: false, bow: 0 });
      hand.at = { kind: 'element', el, fx: 0.9, fy: 0.5 };
      hand.free = Math.max(hand.free, arr + dur);
      return arr + dur;
    };

    const colorMorph = (hand, heroEl, tStart, stepMs = 380) => {
      if (!heroEl) return tStart;
      const layerA = document.createElement('div');
      const layerB = document.createElement('div');
      layerA.className = 'dvc-hero-tint';
      layerB.className = 'dvc-hero-tint';
      heroEl.prepend(layerA, layerB);
      let activeLayer = 'a';
      restores.push(() => {
        layerA.remove();
        layerB.remove();
      });

      let pill = null;
      let cur = hand.moveTo({ kind: 'element', el: heroEl, fx: 0.82, fy: 0.28 }, tStart, 36, 'eyedropper');
      events.push({
        t: cur,
        fired: false,
        fn: () => {
          const r = heroEl.getBoundingClientRect();
          pill = createPill(r.left + r.width - 140, r.top - 32);
          pill.innerHTML = `<span class="dvc-pill-dot" style="background:${SWATCHES[0].hex}"></span><span>${SWATCHES[0].label}</span>`;
        },
      });

      SWATCHES.forEach((sw) => {
        const at = cur;
        events.push({
          t: at,
          fired: false,
          fn: () => {
            if (!sw.bg) {
              layerA.style.opacity = '0';
              layerB.style.opacity = '0';
            } else {
              const incoming = activeLayer === 'a' ? layerB : layerA;
              const outgoing = activeLayer === 'a' ? layerA : layerB;
              incoming.style.background = sw.bg;
              incoming.style.opacity = '1';
              outgoing.style.opacity = '0';
              activeLayer = activeLayer === 'a' ? 'b' : 'a';
            }
            if (pill) {
              pill.innerHTML = `<span class="dvc-pill-dot" style="background:${sw.hex}"></span><span>${sw.label}</span>`;
            }
          },
        });
        cur += stepMs;
      });
      events.push({ t: cur + 100, fired: false, fn: () => pill?.classList.add('is-leaving') });
      events.push({ t: cur + 380, fired: false, fn: () => pill?.remove() });
      return cur;
    };

    const fontMorph = (hand, targetEl, tStart, stepMs = 420) => {
      if (!targetEl) return tStart;
      const origFam = targetEl.style.fontFamily;
      const origScale = targetEl.style.scale;
      const origColor = targetEl.style.color;
      const origItalic = targetEl.style.fontStyle;
      const origTrans = targetEl.style.transition;
      restores.push(() => {
        targetEl.style.fontFamily = origFam;
        targetEl.style.scale = origScale;
        targetEl.style.color = origColor;
        targetEl.style.fontStyle = origItalic;
        requestAnimationFrame(() => { targetEl.style.transition = origTrans; });
      });

      let pill = null;
      let cur = hand.moveTo({ kind: 'element', el: targetEl, fx: 0.4, fy: 0.5 }, tStart, 36, 'type');
      events.push({
        t: cur,
        fired: false,
        fn: () => {
          targetEl.style.transition = 'scale 220ms cubic-bezier(0.22,1,0.36,1), color 220ms ease';
          const r = targetEl.getBoundingClientRect();
          pill = createPill(r.left, r.top - 32);
          pill.innerHTML = `<span>Aa · ${FONT_STEPS[0].label}</span>`;
        },
      });
      FONT_STEPS.forEach((st) => {
        const at = cur;
        events.push({
          t: at,
          fired: false,
          fn: () => {
            targetEl.style.fontFamily = st.family || origFam;
            targetEl.style.scale = String(st.scale);
            targetEl.style.color = st.color || origColor;
            targetEl.style.fontStyle = st.italic;
            if (pill) pill.innerHTML = `<span>Aa · ${st.label}</span>`;
          },
        });
        cur += stepMs;
      });
      events.push({ t: cur + 100, fired: false, fn: () => pill?.classList.add('is-leaving') });
      events.push({ t: cur + 380, fired: false, fn: () => pill?.remove() });
      return cur;
    };

    const run = (kind) => {
      if (prefersReduced() || document.hidden) {
        document.documentElement.classList.remove('dvc-boot-blank');
        return;
      }
      stop();
      active = true;
      const myEpoch = epoch;
      const vw = window.innerWidth;
      const vh = window.innerHeight;
      const now = performance.now();
      const isWelcome = kind === 'welcome';

      overlay.classList.remove('is-fading');
      handsLayer.classList.remove('is-fading');

      const q = (s) => document.querySelector(s);
      const qa = (s) => Array.from(document.querySelectorAll(s));

      const navBrand = q('[data-dvc="nav-brand"]');
      const navLinks = q('[data-dvc="nav-links"]');
      const navTheme = q('[data-dvc="nav-theme"]');
      const navPwa = q('[data-dvc="nav-pwa"]');
      const navLogin = q('[data-dvc="nav-login"]');

      const heroSatker = q('[data-dvc="hero-satker"]');
      const heroAcronym = q('[data-dvc="hero-acronym"]');
      const heroTitle = q('[data-dvc="hero-title"]');
      const heroDesc = q('[data-dvc="hero-desc"]');
      const ctaPrimary = q('[data-dvc="cta-primary"]');
      const ctaPwa = q('[data-dvc="cta-pwa"]');
      const replayBtn = q('[data-dvc="replay"]');
      const heroTrust = q('[data-dvc="hero-trust"]');

      const webMock = q('[data-dvc="web-mock"]');
      const phoneMock = q('[data-dvc="phone-mock"]');
      const mockHero = q('[data-dvc="mock-hero"]');
      const mockHeading = q('[data-dvc="mock-heading"]');
      const mockKpis = qa('[data-dvc="mock-kpi"]');
      const mockRows = qa('[data-dvc="mock-row"]');
      const phoneCards = qa('[data-dvc="phone-card"]');
      const phoneTabs = qa('.dv-phone-tab');

      // Prime blank canvas cleanly on Welcome (and Replay!)
      if (isWelcome) {
        primeBlank([
          navBrand, navLinks, navTheme, navPwa, navLogin,
          heroSatker, heroAcronym, heroTitle, heroDesc, ctaPrimary, ctaPwa, replayBtn, heroTrust,
          webMock, phoneMock, mockHero, ...mockKpis, ...mockRows, ...phoneCards,
        ]);
        document.documentElement.classList.remove('dvc-boot-blank');
      }

      const sr = stage.getBoundingClientRect();
      const ctaRect = ctaPrimary ? ctaPrimary.getBoundingClientRect() : sr;
      const hTata = new Hand(handsLayer, 'blue', 'Tata', edgePoint({ x: ctaRect.left, y: ctaRect.top }, vw, vh), -4);
      const hWarna = new Hand(handsLayer, 'amber', 'Warna', edgePoint({ x: sr.right, y: sr.top + 30 }, vw, vh), 4);
      const hTipe = new Hand(handsLayer, 'green', 'Tipe', edgePoint({ x: sr.left + 80, y: sr.bottom }, vw, vh), -3);
      const hDesain = new Hand(handsLayer, 'teal', 'Desain', edgePoint({ x: sr.right - 20, y: sr.bottom }, vw, vh), 3);
      const hRapi = new Hand(handsLayer, 'rose', 'Rapi', edgePoint({ x: vw * 0.5, y: 12 }, vw, vh), 2);
      const hVerif = new Hand(handsLayer, 'slate', 'Verif', edgePoint({ x: sr.left + 120, y: 12 }, vw, vh), -2);
      hands = [hTata, hWarna, hTipe, hDesain, hRapi, hVerif];

      // ======================================================================
      // PRIORITY #0 (SELESAI PALING DULUAN!): `Masuk Panel Web` & `Masuk Web`
      // ======================================================================
      let tPrimaryDone = now + 420;
      let tNavLoginDone = now + 420;
      if (isWelcome) {
        tPrimaryDone = draftEl(hTata, ctaPrimary, now + 40, 'blue', {
          reveal: true,
          arriveClass: 'dvc-arrive-cta',
          fast: true,
          pace: 0.42,
          fadeDelay: 220,
          label: 'Siap',
        });
        tNavLoginDone = draftEl(hRapi, navLogin, now + 60, 'blue', {
          reveal: true,
          arriveClass: 'dvc-arrive-cta',
          fast: true,
          pace: 0.45,
          fadeDelay: 200,
          label: 'Masuk',
        });
        // 4 kursor lain melakukan orbit singkat sambil tombol Masuk selesai duluan
        [hWarna, hTipe, hDesain, hVerif].forEach((h, i) => {
          h.orbit(stage, now + 20, 560, (i / 4) * Math.PI * 2, 0.72 + (i % 2) * 0.14, 0.0028 * (i % 2 === 0 ? 1 : -1));
        });
      } else {
        hands.forEach((h, i) => {
          h.orbit(stage, now, 580, (i / hands.length) * Math.PI * 2, 0.72 + (i % 3) * 0.12, 0.0026 * (i % 2 === 0 ? 1 : -1));
        });
      }

      // Guides muncul paralel segera setelah CTA mulai digambar
      const gStart = now + 180;
      drawGuide(Math.round(sr.left), 0, true, vh, gStart, 360, 2200, 'amber');
      drawGuide(Math.round(sr.right), 0, true, vh, gStart + 70, 360, 2100, 'amber');
      drawGuide(0, Math.round(sr.top), false, vw, gStart + 120, 340, 1900, 'blue');

      // Navbar cascade (setelah navLogin selesai duluan!)
      let tNav = tNavLoginDone + 40;
      tNav = draftEl(hRapi, navBrand, tNav, 'blue', { reveal: isWelcome, fast: true });
      tNav = draftEl(hRapi, navPwa, tNav + 20, 'teal', { reveal: isWelcome, fast: true });
      tNav = draftEl(hRapi, navTheme, tNav + 20, 'amber', { reveal: isWelcome, fast: true });
      events.push({ t: tNavLoginDone + 140, fired: false, fn: () => revealEl(navLinks, 'dvc-arrive') });

      // Left Hero Column (paralel setelah ctaPrimary selesai duluan!)
      let tLeft = tPrimaryDone + 50;
      const tSatker = draftEl(hTata, heroSatker, tLeft, 'green', { reveal: isWelcome, fast: true });
      events.push({ t: tSatker + 20, fired: false, fn: () => revealEl(heroAcronym, 'dvc-arrive') });
      const tHeroTitle = typeEl(hTipe, heroTitle, tLeft + 40, 760, isWelcome, isWelcome);
      const tHeroDesc = typeEl(hTata, heroDesc, tSatker + 40, 620, false, isWelcome);
      const tCtaPwa = draftEl(hVerif, ctaPwa, tPrimaryDone + 120, 'teal', { reveal: isWelcome, fast: true });
      events.push({ t: tCtaPwa + 40, fired: false, fn: () => revealEl(replayBtn, 'dvc-arrive') });
      events.push({ t: tHeroDesc + 40, fired: false, fn: () => revealEl(heroTrust, 'dvc-arrive') });

      // Right Dual Showcase (Web Workbench + Mobile PWA) paralel
      let tWeb = draftEl(hVerif, webMock, now + 500, 'blue', { reveal: isWelcome, fast: true });
      let tHeroMock = draftEl(hVerif, mockHero, Math.max(tWeb - 120, now + 680), 'blue', { reveal: isWelcome, fast: true });
      let tMockHead = typeEl(hTipe, mockHeading, tHeroMock + 20, 480, false, false);

      let tKpi = tHeroMock + 40;
      mockKpis.forEach((k, idx) => {
        tKpi = Math.max(tKpi, draftEl(hRapi, k, tHeroMock + 30 + idx * 80, idx === 1 ? 'green' : idx === 2 ? 'amber' : 'blue', { reveal: isWelcome, fast: true }));
      });

      let tRowsA = tKpi + 20;
      let tRowsB = tKpi + 60;
      mockRows.forEach((row, idx) => {
        if (idx % 2 === 0) tRowsA = draftEl(hTata, row, tRowsA, 'blue', { reveal: isWelcome, fast: true }) + 30;
        else tRowsB = draftEl(hVerif, row, tRowsB, 'green', { reveal: isWelcome, fast: true }) + 30;
      });

      let tPhone = draftEl(hDesain, phoneMock, now + 540, 'teal', { reveal: isWelcome, fast: true });
      let tPhoneCards = tPhone + 30;
      phoneCards.forEach((c, idx) => {
        tPhoneCards = draftEl(hDesain, c, tPhoneCards, idx === 0 ? 'teal' : 'amber', { reveal: isWelcome, fast: true }) + 30;
      });

      // Mobile PWA tab highlight pulse wave
      if (phoneTabs.length > 0) {
        phoneTabs.forEach((tab, idx) => {
          const at = tPhoneCards + idx * 140;
          events.push({
            t: at,
            fired: false,
            fn: () => {
              tab.classList.add('is-active-pulse');
              setTimeout(() => tab.classList.remove('is-active-pulse'), 280);
            },
          });
        });
      }

      // Live Color Swatch Morph + Font Morph (paralel!)
      const tColor = colorMorph(hWarna, mockHero, tHeroMock + 120, isWelcome ? 360 : 420);
      const tFont = fontMorph(hTipe, mockHeading, Math.max(tHeroTitle, tMockHead) + 40, isWelcome ? 400 : 460);

      // Konflik kecil di tombol PWA saja (tombol `Masuk Panel Web` tetap bersih & siap!)
      let tClash = Math.max(tRowsA, tRowsB, tPhoneCards, tCtaPwa);
      if (ctaPwa && (isWelcome || idleCycle % 2 === 1)) {
        const cAt = Math.max(tCtaPwa + 240, tKpi + 260);
        const a1 = hRapi.moveTo({ kind: 'element', el: ctaPwa, fx: 0.25, fy: 0.5 }, cAt, 40, 'arrow');
        const a2 = hVerif.moveTo({ kind: 'element', el: ctaPwa, fx: 0.78, fy: 0.5 }, cAt + 40, 40, 'arrow');
        const clashStart = Math.max(a1, a2);
        events.push({
          t: clashStart,
          fired: false,
          fn: () => {
            hRapi.setTag('Konflik!');
            ctaPwa.classList.add('dvc-clash-shake');
            const cr = ctaPwa.getBoundingClientRect();
            const cf = createFrame('clash');
            posFrame(cf, cr.left - 2, cr.top - 2, cr.width + 4, cr.height + 4, 'Konflik');
            setTimeout(() => {
              hRapi.setTag('Rapi');
              ctaPwa.classList.remove('dvc-clash-shake');
              cf.classList.add('is-leaving');
              setTimeout(() => cf.remove(), 360);
            }, 560);
          },
        });
        tClash = Math.max(tClash, clashStart + 620);
      }

      const tExit = Math.max(tNav, tHeroTitle, tHeroDesc, tColor, tFont, tClash) + 120;
      let endAt = tExit + 360;
      hands.forEach((h, i) => {
        endAt = Math.max(endAt, h.moveTo({ kind: 'point', point: edgePoint(h.pos, vw, vh) }, tExit + i * 40, 36, 'arrow') + 110);
      });

      const tick = (tNow) => {
        if (!active || epoch !== myEpoch) return;
        resetRectCache();
        for (const ev of events) {
          if (!ev.fired && tNow >= ev.t) {
            ev.fired = true;
            ev.fn();
          }
        }
        for (const dr of drivers) {
          if (tNow >= dr.t0 && tNow <= dr.t1) {
            dr.fn(Math.min(Math.max((tNow - dr.t0) / Math.max(dr.t1 - dr.t0, 1), 0), 1), tNow);
          }
        }
        for (const h of hands) h.update(tNow);

        if (tNow >= endAt) {
          overlay.classList.add('is-fading');
          handsLayer.classList.add('is-fading');
          setTimeout(() => {
            if (epoch !== myEpoch) return;
            stop();
            idleCycle += 1;
            scheduleIdle(13000);
          }, 260);
          return;
        }
        rafId = requestAnimationFrame(tick);
      };
      rafId = requestAnimationFrame(tick);
    };

    const scheduleIdle = (ms) => {
      if (idleTimer !== null) clearTimeout(idleTimer);
      idleTimer = setTimeout(() => {
        if (!document.hidden && window.scrollY < 420) run('idle');
      }, ms);
    };

    document.querySelector('[data-dvc="replay"]')?.addEventListener('click', () => {
      if (window.scrollY > 280) window.scrollTo({ top: 0, behavior: 'smooth' });
      run('welcome');
    });

    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        stop();
        if (idleTimer !== null) clearTimeout(idleTimer);
      } else {
        scheduleIdle(9000);
      }
    });

    requestAnimationFrame(() => run('welcome'));
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount, { once: true });
  } else {
    mount();
  }
})();
