/*!
 * gend-society style check (2026-11-16).
 *
 * window.gendStyleCheck(options) walks the visible text of the current document and reports styling problems:
 * unreadable text (contrast under 4.5:1, or 3:1 for large text), button and link text lost against its own
 * background, form fields whose text or placeholder is under 3:1, text clipped or spilling out of its box, elements
 * wider than the viewport, and unstyled browser-default controls (low severity).
 *
 * It returns a Promise of a plain result object and never throws or rejects. It only reads styles and positions on
 * the page it runs on and collects nothing about visitors. The setup chat runs it, in the owner's own browser, in a
 * hidden same-origin iframe for each part of the owner's site. Nothing in this file runs by itself.
 *
 * Options (all optional): max (findings kept, 40), maxCouldNot (20), budgetMs (30000), scroll (true: scrolls the
 * page in steps so every part is measured on screen, then puts it back), root (element to check, default body).
 */
(function (win) {
  'use strict';
  var document0 = win.document;
  if (!document0 || typeof win.gendStyleCheck === 'function') return;

  var VERSION = 1;
  var SVGNS = 'http://www.w3.org/2000/svg';
  var SKIP_TAGS = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEMPLATE: 1, TITLE: 1, OPTION: 1, OPTGROUP: 1, TEXTAREA: 1, HEAD: 1, META: 1, LINK: 1, DATALIST: 1 };
  var MEDIA_TAGS = { IMG: 'image', VIDEO: 'video', CANVAS: 'canvas', IFRAME: 'embedded frame', EMBED: 'embedded object', OBJECT: 'embedded object' };
  // Parts the check never measures: the chat widget, the admin bar, anything the page marks, screen-reader-only text.
  var IGNORE = 'aipa-widget,#wpadminbar,[data-gs-style-check-ignore],[hidden],[inert],.screen-reader-text,.sr-only,.visually-hidden,.skip-link,.assistive-text';
  var SLIDER = /(carousel|slider|swiper|slick|marquee|ticker|splide|flickity|owl-|embla|glide|scroller)/i;
  var ICON_FONT = /(icon|awesome|dashicons|material|glyph|symbol|emoji)/i;

  // ---------- colours ----------
  var cv = null;
  var cx = null;
  function viaCanvas(s) {
    try {
      if (!cx) { cv = document0.createElement('canvas'); cv.width = cv.height = 1; cx = cv.getContext('2d', { willReadFrequently: true }); }
      cx.clearRect(0, 0, 1, 1);
      cx.fillStyle = '#000';
      cx.fillStyle = s;
      cx.fillRect(0, 0, 1, 1);
      var d = cx.getImageData(0, 0, 1, 1).data;
      return [d[0], d[1], d[2], d[3] / 255];
    } catch (e) { return null; }
  }
  var RGBRE = /^rgba?\(\s*([\d.]+)\s*[, ]\s*([\d.]+)\s*[, ]\s*([\d.]+)\s*(?:[,\/]\s*([\d.]+)(%?)\s*)?\)$/i;
  function clamp01(v) { return v < 0 ? 0 : (v > 1 ? 1 : v); }
  function parseColor(s) {
    if (!s) return null;
    s = String(s).trim();
    if (s === 'transparent') return [0, 0, 0, 0];
    var m = RGBRE.exec(s);
    if (m) return [+m[1], +m[2], +m[3], m[4] === undefined ? 1 : clamp01(parseFloat(m[4]) / (m[5] ? 100 : 1))];
    if (s.charAt(0) === '#') {
      var h = s.slice(1);
      if (h.length === 3 || h.length === 4) h = h.replace(/./g, '$&$&');
      if (/^[0-9a-f]{6}([0-9a-f]{2})?$/i.test(h)) return [parseInt(h.substr(0, 2), 16), parseInt(h.substr(2, 2), 16), parseInt(h.substr(4, 2), 16), h.length === 8 ? parseInt(h.substr(6, 2), 16) / 255 : 1];
    }
    return viaCanvas(s);
  }
  function over(s, d) {
    var a = s[3];
    var da = d[3];
    var oa = a + da * (1 - a);
    if (oa <= 0) return [0, 0, 0, 0];
    return [(s[0] * a + d[0] * da * (1 - a)) / oa, (s[1] * a + d[1] * da * (1 - a)) / oa, (s[2] * a + d[2] * da * (1 - a)) / oa, oa];
  }
  function lin(v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }
  function lum(c) { return 0.2126 * lin(c[0]) + 0.7152 * lin(c[1]) + 0.0722 * lin(c[2]); }
  function ratioOf(a, b) {
    var l1 = lum(a);
    var l2 = lum(b);
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
  }
  function hex(c) {
    function h(v) { v = Math.max(0, Math.min(255, Math.round(v))); return (v < 16 ? '0' : '') + v.toString(16); }
    return '#' + h(c[0]) + h(c[1]) + h(c[2]);
  }

  // ---------- small helpers ----------
  function splitTop(str) {
    var out = [];
    var depth = 0;
    var cur = '';
    for (var i = 0; i < str.length; i++) {
      var ch = str.charAt(i);
      if (ch === '(') depth++;
      else if (ch === ')') depth--;
      if (ch === ',' && depth === 0) { out.push(cur); cur = ''; } else cur += ch;
    }
    if (cur.trim()) out.push(cur);
    return out;
  }
  var COLOR_RE = /(?:rgba?|hsla?|hwb|oklch|oklab|lab|lch|color-mix|color)\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)|#[0-9a-f]{3,8}\b|\btransparent\b/gi;

  /** A gradient layer: its colour stops plus a few points between them, so the worst part of it can be tested. */
  function gradientLayer(p) {
    if (!/gradient\(/i.test(p)) return null;
    var open = p.indexOf('(');
    var inner = p.slice(open + 1, p.lastIndexOf(')'));
    var stops = [];
    var m;
    COLOR_RE.lastIndex = 0;
    while ((m = COLOR_RE.exec(inner))) {
      var c = parseColor(m[0]);
      if (c) stops.push(c);
    }
    if (!stops.length) return { k: 'media', why: 'gradient', mul: 1 };
    var samples = [];
    for (var i = 0; i < stops.length; i++) {
      samples.push(stops[i]);
      if (i + 1 < stops.length) {
        var a = stops[i];
        var b = stops[i + 1];
        for (var t = 1; t < 4; t++) { var f = t / 4; samples.push([a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f, a[2] + (b[2] - a[2]) * f, a[3] + (b[3] - a[3]) * f]); }
      }
    }
    if (samples.length > 12) { var step = (samples.length - 1) / 11; var keep = []; for (var j = 0; j < 12; j++) keep.push(samples[Math.round(j * step)]); samples = keep; }
    var opaque = true;
    for (var k = 0; k < samples.length; k++) if (samples[k][3] < 0.999) opaque = false;
    return { k: 'grad', s: samples, opaque: opaque, mul: 1 };
  }

  var GRAYS = [];
  for (var g0 = 0; g0 <= 8; g0++) GRAYS.push([g0 * 31.875, g0 * 31.875, g0 * 31.875, 1]);

  function textOf(s, n) { s = String(s || '').replace(/\s+/g, ' ').trim(); return s.length > n ? s.slice(0, n - 1) + '…' : s; }

  function pathOf(el) {
    var parts = [];
    var n = el;
    for (var i = 0; n && n.nodeType === 1 && i < 4 && n !== document0.documentElement; i++) {
      var s = n.tagName.toLowerCase();
      if (n.id && !/\d{4,}/.test(n.id)) { parts.unshift(s + '#' + n.id); break; }
      var cls = [];
      var list = n.classList || [];
      for (var c = 0; c < list.length && cls.length < 2; c++) {
        var cn = list[c];
        if (cn.length > 28 || /\d{3,}/.test(cn) || /^(wp-elements-|wp-container-|has-|is-layout|is-)/.test(cn)) continue;
        cls.push(cn);
      }
      parts.unshift(s + (cls.length ? '.' + cls.join('.') : ''));
      n = n.parentElement;
    }
    return parts.join(' > ');
  }
  // The site's own header and footer: the template part (or a banner / contentinfo landmark), not a <header> inside content.
  function chrome(h, kind) {
    if (!h) return false;
    var tag = kind === 'header' ? '.site-header,.gs-site-header,[role="banner"]' : '.site-footer,.gs-site-footer,[role="contentinfo"]';
    if (h.matches('.wp-block-template-part,' + tag)) return true;
    var p = h.parentElement;
    return !!p && (p === document0.body || p.classList.contains('wp-site-blocks'));
  }
  function regionOf(el) {
    try {
      var h = el.closest('header,[role="banner"],.gs-site-header,#bridge-sticky-bar');
      while (h) { if (chrome(h, 'header') || h.id === 'bridge-sticky-bar') return 'header'; h = h.parentElement && h.parentElement.closest('header,[role="banner"],.gs-site-header,#bridge-sticky-bar'); }
      var f = el.closest('footer,[role="contentinfo"],.gs-site-footer');
      while (f) { if (chrome(f, 'footer')) return 'footer'; f = f.parentElement && f.parentElement.closest('footer,[role="contentinfo"],.gs-site-footer'); }
    } catch (e) { /* fall through */ }
    return 'main';
  }
  function frame() {
    return new Promise(function (ok) {
      var done = false;
      function f() { if (!done) { done = true; ok(); } }
      try { win.requestAnimationFrame(f); } catch (e) { /* timer below */ }
      setTimeout(f, 120);
    });
  }
  function wait(ms) { return new Promise(function (ok) { setTimeout(ok, ms); }); }

  // ---------- the checker ----------
  function Checker(opts) {
    this.o = opts;
    this.doc = document0;
    this.de = document0.documentElement;
    this.reset();
    this.raw = [];
    this.couldNot = [];
    this.stats = { checked: 0, occluded: 0, hidden: 0, inputs: 0 };
  }
  var P = Checker.prototype;

  P.reset = function () { this.lay = new WeakMap(); this.opc = new WeakMap(); };

  P.opChain = function (el) {
    var v = this.opc.get(el);
    if (v !== undefined) return v;
    var o = 1;
    try { o = parseFloat(getComputedStyle(el).opacity); if (isNaN(o)) o = 1; } catch (e) { o = 1; }
    var p = el.parentElement;
    v = o * (p ? this.opChain(p) : 1);
    this.opc.set(el, v);
    return v;
  };

  /** The background layers one element paints, top first: overlay pseudo-elements, images, gradients, colour. */
  P.layersOf = function (el) {
    var c = this.lay.get(el);
    if (c) return c;
    var out = { layers: [], clipText: false };
    try {
      var cs = getComputedStyle(el);
      var L = out.layers;
      out.clipText = ((cs.webkitBackgroundClip || cs.backgroundClip || '') + '').indexOf('text') > -1;
      var addBg = function (st, mul) {
        var bi = st.backgroundImage;
        if (bi && bi !== 'none') {
          splitTop(bi).forEach(function (part) {
            part = part.trim();
            var g = gradientLayer(part);
            if (g) { g.mul = mul; L.push(g); } else L.push({ k: 'media', why: 'background image', mul: mul });
          });
        }
        var bc = parseColor(st.backgroundColor);
        if (bc && bc[3] > 0) L.push({ k: 'color', c: bc, mul: mul });
      };
      // Absolutely positioned ::before / ::after overlays that cover their element (the usual dark wash on a hero).
      ['::after', '::before'].forEach(function (ps) {
        var p = getComputedStyle(el, ps);
        if (!p || p.content === 'none' || p.content === 'normal' || p.display === 'none' || p.visibility === 'hidden') return;
        if (p.position !== 'absolute' && p.position !== 'fixed') return;
        var w = parseFloat(p.width);
        var h = parseFloat(p.height);
        if (!(w >= el.clientWidth * 0.9 && h >= el.clientHeight * 0.9 && el.clientWidth > 0)) return;
        var po = parseFloat(p.opacity);
        addBg(p, isNaN(po) ? 1 : po);
      });
      if (el.namespaceURI === SVGNS) L.push({ k: 'media', why: 'graphic', mul: 1 });
      else if (MEDIA_TAGS[el.tagName]) L.push({ k: 'media', why: MEDIA_TAGS[el.tagName], mul: 1 });
      if (!out.clipText) addBg(cs, 1);
    } catch (e) { /* an element that cannot be read adds nothing */ }
    this.lay.set(el, out);
    return out;
  };

  /** Is anything painted by this element solid enough to hide what is behind it? */
  P.solidOver = function (el) {
    var info = this.layersOf(el);
    var op = this.opChain(el);
    for (var i = 0; i < info.layers.length; i++) {
      var l = info.layers[i];
      var eff = l.mul * op;
      if (l.k === 'color' && l.c[3] * eff >= 0.95) return true;
      if (l.k === 'media' && eff >= 0.95 && l.why !== 'graphic') return true;
      if (l.k === 'grad' && l.opaque && eff >= 0.95) return true;
    }
    return false;
  };

  /** Elements under a point, top first, ignoring pointer-events (set aside while the check runs). */
  P.stackAt = function (el, x, y) {
    var vw = this.de.clientWidth;
    var vh = win.innerHeight;
    if (this.o.stack !== false && typeof document0.elementsFromPoint === 'function' && x >= 0 && y >= 0 && x < vw && y < vh) {
      var s = document0.elementsFromPoint(x, y);
      for (var i = 0; i < s.length; i++) if (s[i] === el || el.contains(s[i])) return { stack: s, i: i, exact: true };
      return { stack: s, i: -1, exact: true };
    }
    var arr = [];
    for (var p = el; p && p.nodeType === 1; p = p.parentElement) arr.push(p);
    return { stack: arr, i: 0, exact: false };
  };

  /**
   * What the text sits on at one point. Returns { pairs: [{fg, bg}], uncertain, why, occluded }.
   * fg is the text colour as rgba (alpha before the page behind it), fgSamples replaces it for gradient text.
   */
  P.backdrop = function (el, fg, fgGradient, pt, clipOwner) {
    var st = this.stackAt(el, pt[0], pt[1]);
    if (st.exact && st.i < 0) return { occluded: true };
    var list = [el];
    if (st.exact) {
      for (var k = 0; k < st.i; k++) {
        var a = st.stack[k];
        if (a === el || el.contains(a) || a.contains(el)) continue;
        if (this.solidOver(a)) return { occluded: true };
      }
      // Children of the text's own element that sit behind it (z-index below zero) paint over its own background.
      var under = [];
      var rest = [];
      for (var m = st.i; m < st.stack.length; m++) {
        var b = st.stack[m];
        if (b === el) continue;
        if (el.contains(b)) { if (m > st.stack.indexOf(el) && st.stack.indexOf(el) >= 0) under.push(b); continue; }
        rest.push(b);
      }
      list = under.concat([el], rest);
    } else {
      for (var q = 1; q < st.stack.length; q++) list.push(st.stack[q]);
    }
    // The group opacity the text shares with what it sits on.
    var G = null;
    for (var n = el; n && n.nodeType === 1; n = n.parentElement) {
      var chain = this.opChain(n);
      var pchain = n.parentElement ? this.opChain(n.parentElement) : 1;
      if (pchain > 0 && chain / pchain < 0.999) G = n;
    }
    var g = G ? this.opChain(G) : 1;
    var inside = [];
    var outside = [];
    var uncertain = !!fgGradient;
    var why = fgGradient ? 'gradient text' : '';
    var done = false;
    for (var e = 0; e < list.length && !done; e++) {
      var E = list[e];
      if (clipOwner && E === clipOwner) continue;
      var info = this.layersOf(E);
      var op = this.opChain(E);
      var isIn = G ? G.contains(E) : true;
      var rel = isIn && G ? op / g : op;
      for (var li = 0; li < info.layers.length; li++) {
        var l = info.layers[li];
        var mul = l.mul * rel;
        if (mul <= 0.01) continue;
        var rec = { l: l, mul: mul };
        (isIn ? inside : outside).push(rec);
        var eff = mul * (isIn ? g : 1);
        if ((l.k === 'color' && l.c[3] * eff >= 0.999) || (l.k === 'grad' && l.opaque && eff >= 0.999) || (l.k === 'media' && eff >= 0.999 && l.why !== 'graphic')) { done = true; break; }
      }
    }
    var self = this;
    function fold(recs, base) {
      var cand = base;
      for (var r = recs.length - 1; r >= 0; r--) {
        var l = recs[r].l;
        var mu = recs[r].mul;
        var next = [];
        if (l.k === 'color') {
          for (var i = 0; i < cand.length; i++) next.push(over([l.c[0], l.c[1], l.c[2], l.c[3] * mu], cand[i]));
        } else if (l.k === 'grad') {
          uncertain = true; why = why || 'gradient';
          for (var j = 0; j < cand.length; j++) for (var s = 0; s < l.s.length; s++) next.push(over([l.s[s][0], l.s[s][1], l.s[s][2], l.s[s][3] * mu], cand[j]));
        } else {
          uncertain = true; why = why || l.why;
          for (var h = 0; h < cand.length; h++) for (var z = 0; z < GRAYS.length; z++) next.push(over([GRAYS[z][0], GRAYS[z][1], GRAYS[z][2], mu], cand[h]));
        }
        if (next.length > 48) { var step = next.length / 48; var kept = []; for (var u = 0; u < 48; u++) kept.push(next[Math.floor(u * step)]); next = kept; }
        cand = next;
      }
      return cand;
    }
    var canvas = [[255, 255, 255, 1]];
    var outS = fold(outside, canvas);
    var fgs = fgGradient || [fg];
    var pairs = [];
    if (g >= 0.999) {
      var bgs = fold(inside, outS);
      for (var bi = 0; bi < bgs.length; bi++) for (var fi = 0; fi < fgs.length; fi++) {
        pairs.push({ fg: over(fgs[fi], bgs[bi]), bg: bgs[bi] });
      }
    } else {
      var ins = fold(inside, [[0, 0, 0, 0]]);
      for (var oi = 0; oi < outS.length; oi++) for (var ii = 0; ii < ins.length; ii++) for (var gi = 0; gi < fgs.length; gi++) {
        var bgI = ins[ii];
        var tf = fgs[gi];
        var aB = bgI[3];
        var at = tf[3];
        // The group (text over its own backgrounds), then blended at its opacity over what is outside it.
        var gAlpha = at + (1 - at) * aB;
        var gPx = [0, 0, 0];
        for (var c = 0; c < 3; c++) gPx[c] = at * tf[c] + (1 - at) * aB * bgI[c];
        var fa = g * gAlpha;
        var back = outS[oi];
        var fgFinal = [(g * gPx[0] + (1 - fa) * back[0]), (g * gPx[1] + (1 - fa) * back[1]), (g * gPx[2] + (1 - fa) * back[2]), 1];
        var ba = g * aB;
        var bgFinal = [(g * aB * bgI[0] + (1 - ba) * back[0]), (g * aB * bgI[1] + (1 - ba) * back[1]), (g * aB * bgI[2] + (1 - ba) * back[2]), 1];
        pairs.push({ fg: fgFinal, bg: bgFinal });
      }
    }
    return { pairs: pairs, uncertain: uncertain, why: why };
  };

  /** Verdict for one piece of text or one control: 'pass', 'fail' or 'unsure', with the colours to show. */
  P.judge = function (res, need) {
    if (!res || res.occluded || !res.pairs || !res.pairs.length) return { v: 'skip' };
    var worst = null;
    var best = null;
    for (var i = 0; i < res.pairs.length; i++) {
      var p = res.pairs[i];
      var r = ratioOf(p.fg, p.bg);
      p.r = r;
      if (!worst || r < worst.r) worst = p;
      if (!best || r > best.r) best = p;
    }
    var out = { fg: hex(worst.fg), bg: hex(worst.bg), worst: worst.r, best: best.r, need: need, why: res.why };
    if (worst.r >= need) { out.v = 'pass'; return out; }
    if (!res.uncertain || best.r < need) {
      out.v = 'fail';
      var shown = res.uncertain ? best : worst;
      out.fg = hex(shown.fg); out.bg = hex(shown.bg); out.ratio = shown.r;
      return out;
    }
    out.v = 'unsure';
    out.ratio = worst.r;
    return out;
  };

  /** How much of a box is still visible after the overflow:hidden ancestors, and how far text spills sideways. */
  P.clipInfo = function (el, rects) {
    var vis = null;
    var xl = -Infinity;
    var xr = Infinity;
    var hard = null;
    var skipAll = false;
    var skipStatic = false;
    var union = rects[0];
    for (var i = 1; i < rects.length; i++) union = { left: Math.min(union.left, rects[i].left), top: Math.min(union.top, rects[i].top), right: Math.max(union.right, rects[i].right), bottom: Math.max(union.bottom, rects[i].bottom) };
    vis = { left: union.left, top: union.top, right: union.right, bottom: union.bottom };
    var body = document0.body;
    for (var n = el; n && n.nodeType === 1 && n !== body && n !== this.de; n = n.parentElement) {
      var cs = getComputedStyle(n);
      var clipsMe = n === el || (!skipAll && !(skipStatic && cs.position === 'static' && cs.transform === 'none'));
      var ox = cs.overflowX;
      var oy = cs.overflowY;
      var cx0 = ox === 'hidden' || ox === 'clip' || ox === 'scroll' || ox === 'auto';
      var cy0 = oy === 'hidden' || oy === 'clip' || oy === 'scroll' || oy === 'auto';
      if (clipsMe && (cx0 || cy0)) {
        var br = n.getBoundingClientRect();
        if (cx0) { vis.left = Math.max(vis.left, br.left); vis.right = Math.min(vis.right, br.right); }
        if (cy0) { vis.top = Math.max(vis.top, br.top); vis.bottom = Math.min(vis.bottom, br.bottom); }
        if (ox === 'hidden' || ox === 'clip') {
          xl = Math.max(xl, br.left);
          xr = Math.min(xr, br.right);
          if (!hard) hard = n;
        }
      }
      if (cs.position === 'fixed') skipAll = true;
      else if (cs.position === 'absolute') skipStatic = true;
      else if (cs.position !== 'static' || cs.transform !== 'none') skipStatic = false;
    }
    var area = Math.max(1, (union.right - union.left) * (union.bottom - union.top));
    var visArea = Math.max(0, vis.right - vis.left) * Math.max(0, vis.bottom - vis.top);
    var spill = 0;
    if (hard) {
      for (var r = 0; r < rects.length; r++) {
        var rc = rects[r];
        if (rc.bottom <= vis.top || rc.top >= vis.bottom) continue;
        spill = Math.max(spill, Math.max(0, xl - rc.left) + Math.max(0, rc.right - xr));
      }
    }
    return { frac: visArea / area, spill: spill, hard: hard, vis: vis };
  };

  P.add = function (rec) { this.raw.push(rec); };
  P.mk = function (el, kind, sev, what, extra) {
    var rec = { kind: kind, sev: sev, what: what, region: regionOf(el), path: pathOf(el) };
    for (var k in extra) if (Object.prototype.hasOwnProperty.call(extra, k)) rec[k] = extra[k];
    return rec;
  };

  function sevOf(ratio) { return ratio < 2 ? 'high' : 'medium'; }
  function roleOf(el) {
    try {
      if (el.closest('button,[role="button"],input[type="submit"],input[type="button"],.wp-element-button,.wp-block-button__link,.button,.btn')) return 'button';
      if (el.closest('a[href]')) return 'link';
    } catch (e) { /* plain text */ }
    return 'text';
  }
  function fmt(r) { return (Math.round(r * 100) / 100).toFixed(2); }

  /** Judge a result and record a finding or a could-not-check note. */
  P.record = function (el, res, need, kind, text, role) {
    var j = this.judge(res, need);
    if (j.v === 'skip') { this.stats.occluded++; return; }
    if (j.v === 'pass') return;
    var noun = role === 'button' ? 'Button text' : (role === 'link' ? 'Link text' : 'Text');
    if (kind === 'input-text') noun = 'Text typed in a field';
    if (kind === 'input-placeholder') noun = 'A field’s hint text';
    if (j.v === 'fail') {
      var what = (j.ratio < 1.5 ? noun + ' is invisible against its background' : noun + ' is too faint against its background') + ' (' + fmt(j.ratio) + ':1, needs ' + need + ':1)';
      this.add(this.mk(el, kind, sevOf(j.ratio), what, { text: text, fg: j.fg, bg: j.bg, ratio: Math.round(j.ratio * 100) / 100, need: need }));
    } else {
      this.couldNot.push(this.mk(el, 'could-not-check', 'info', noun + ' sits on a ' + (j.why || 'background that varies') + ', so its contrast could not be checked (between ' + fmt(j.worst) + ':1 and ' + fmt(j.best) + ':1)', { text: text, fg: j.fg, bg: j.bg, ratio: Math.round(j.worst * 100) / 100, need: need, why: j.why || 'varies' }));
    }
  };

  var LETTER = null;
  try { LETTER = new RegExp('[\\p{L}\\p{N}]', 'u'); } catch (e) { LETTER = /[A-Za-z0-9À-￿]/; }

  P.textOwners = function (root) {
    var map = new Map();
    var w = document0.createTreeWalker(root, 4, null);
    var n;
    while ((n = w.nextNode())) {
      var t = n.nodeValue;
      if (!t || !LETTER.test(t)) continue;
      var p = n.parentElement;
      if (!p || SKIP_TAGS[p.tagName] || p.namespaceURI === SVGNS) continue;
      var rec = map.get(p);
      if (!rec) { rec = { el: p, nodes: [], text: '' }; map.set(p, rec); }
      rec.nodes.push(n);
      if (rec.text.length < 120) rec.text += ' ' + t;
    }
    var out = [];
    map.forEach(function (v) {
      try { if (v.el.closest(IGNORE)) return; } catch (e) { return; }
      out.push(v);
    });
    return out;
  };

  P.rectsOf = function (rec) {
    var out = [];
    for (var i = 0; i < rec.nodes.length && out.length < 12; i++) {
      var r = document0.createRange();
      r.selectNodeContents(rec.nodes[i]);
      var list = r.getClientRects();
      for (var j = 0; j < list.length; j++) if (list[j].width >= 1 && list[j].height >= 1) out.push({ left: list[j].left, top: list[j].top, right: list[j].right, bottom: list[j].bottom });
    }
    return out;
  };

  P.pointIn = function (rect, vis) {
    var vh = win.innerHeight;
    var vw = this.de.clientWidth;
    var l = Math.max(rect.left, 0, vis ? vis.left : 0);
    var r = Math.min(rect.right, vw - 1, vis ? vis.right : vw);
    var t = Math.max(rect.top, 0, vis ? vis.top : 0);
    var b = Math.min(rect.bottom, vh - 1, vis ? vis.bottom : vh);
    if (r < l) { l = r = (l + r) / 2; }
    if (b < t) { t = b = (t + b) / 2; }
    return [(l + r) / 2, (t + b) / 2];
  };

  /** One piece of text: hidden? clipped? readable? */
  P.checkText = function (rec) {
    var el = rec.el;
    var cs = getComputedStyle(el);
    if (cs.visibility === 'hidden' || cs.display === 'none') { this.stats.hidden++; return; }
    var fs = parseFloat(cs.fontSize);
    if (!(fs > 0) || this.opChain(el) < 0.02) { this.stats.hidden++; return; }
    var rects = this.rectsOf(rec);
    if (!rects.length) { this.stats.hidden++; return; }
    var sx = win.pageXOffset || 0;
    var u = rects[0];
    if (u.right + sx <= 0 || u.bottom + (win.pageYOffset || 0) <= 0 || u.left + sx >= Math.max(this.de.scrollWidth, this.de.clientWidth) + 2) { this.stats.hidden++; return; }
    var role = roleOf(el);
    var text = textOf(rec.text, 60);
    var ico = (cs.fontFamily || '');
    if (ICON_FONT.test(ico) && text.length <= 3) return;
    if (el.getAttribute('aria-hidden') === 'true' && text.length <= 2) return;
    this.stats.checked++;
    var ci = this.clipInfo(el, rects);
    if (ci.frac < 0.2) { this.stats.hidden++; return; }
    // Text cut off sideways by an overflow:hidden box (ellipsis and sliders are meant).
    if (ci.spill > 3 && ci.hard) {
      var hs = getComputedStyle(ci.hard);
      var sl = false;
      for (var a = el; a && a !== document0.body; a = a.parentElement) { if (SLIDER.test(typeof a.className === 'string' ? a.className : '')) { sl = true; break; } }
      if (hs.textOverflow !== 'ellipsis' && cs.textOverflow !== 'ellipsis' && !sl) {
        this.add(this.mk(el, 'text-clipped', 'medium', 'Text is cut off at the side of its box (about ' + Math.round(ci.spill) + 'px hidden)', { text: text, px: Math.round(ci.spill) }));
      }
    }
    // Text spilling out of the button, card or field it is written in.
    if (!ci.hard) this.checkSpill(el, rects, text);
    // Colours.
    var fill = parseColor(cs.webkitTextFillColor || cs.color);
    var fgGrad = null;
    var clipOwner = null;
    if (!fill) return;
    if (fill[3] === 0) {
      for (var n = el; n && n.nodeType === 1; n = n.parentElement) {
        if (this.layersOf(n).clipText) { clipOwner = n; break; }
      }
      if (!clipOwner) return; // text made transparent on purpose
      var gl = null;
      var cso = getComputedStyle(clipOwner);
      var parts = cso.backgroundImage && cso.backgroundImage !== 'none' ? splitTop(cso.backgroundImage) : [];
      for (var i = 0; i < parts.length && !gl; i++) gl = gradientLayer(parts[i].trim());
      if (gl && gl.k === 'grad') fgGrad = gl.s;
      else { this.couldNot.push(this.mk(el, 'could-not-check', 'info', 'Text is filled with an image, so its contrast could not be checked', { text: text, why: 'image text' })); return; }
    }
    var large = fs >= 24 || (fs >= 18.66 && (cs.fontWeight === 'bold' || parseInt(cs.fontWeight, 10) >= 700));
    var need = large ? 3 : 4.5;
    var fg = fgGrad ? null : [fill[0], fill[1], fill[2], fill[3]];
    // Opacity on the text itself is part of the group: the shared-group logic in backdrop() applies it.
    var res = this.backdrop(el, fg, fgGrad, this.pointIn(rects[0], ci.vis), clipOwner);
    if (res.occluded && rects.length > 1) res = this.backdrop(el, fg, fgGrad, this.pointIn(rects[rects.length - 1], ci.vis), clipOwner);
    if (res.occluded) { this.stats.occluded++; return; }
    this.record(el, res, need, 'text', text, role);
  };

  /** Text running past the box (button, card, field) it is written in, where nothing hides the rest. */
  P.checkSpill = function (el, rects, text) {
    var box = null;
    var n = el;
    for (var i = 0; n && n !== document0.body && i < 6; i++, n = n.parentElement) {
      var cs = getComputedStyle(n);
      if (cs.position === 'absolute' || cs.position === 'fixed' || cs.display === 'contents') return;
      if (SLIDER.test(typeof n.className === 'string' ? n.className : '')) return;
      {
        var bc = parseColor(cs.backgroundColor);
        var visible = (bc && bc[3] > 0.05) || (cs.backgroundImage && cs.backgroundImage !== 'none') || (parseFloat(cs.borderLeftWidth) > 0 && cs.borderLeftStyle !== 'none') || (parseFloat(cs.borderBottomWidth) > 0 && cs.borderBottomStyle !== 'none');
        if (visible && (cs.display !== 'inline')) { box = n; break; }
      }
    }
    if (!box) return;
    var br = box.getBoundingClientRect();
    if (br.width < 4) return;
    // Something between the text and the box sticking out of it (a wide table) is reported on its own.
    for (var up = el; up && up !== box; up = up.parentElement) {
      var ur = up.getBoundingClientRect();
      if (ur.right > br.right + 2 || ur.left < br.left - 2) return;
    }
    var worst = 0;
    for (var r = 0; r < rects.length; r++) {
      if (rects[r].bottom < br.top || rects[r].top > br.bottom) continue;
      worst = Math.max(worst, br.left - rects[r].left, rects[r].right - br.right);
    }
    if (worst > 2) this.add(this.mk(el, 'text-overflow', 'medium', 'Text runs outside the box it is written in (about ' + Math.round(worst) + 'px)', { text: text, px: Math.round(worst), box: pathOf(box) }));
  };

  /** Form fields: typed text and hint text against the field's own background, 3:1. */
  P.checkInput = function (el) {
    {
      {
        var type = (el.getAttribute('type') || 'text').toLowerCase();
        var cs = getComputedStyle(el);
        if (cs.visibility === 'hidden' || cs.display === 'none' || this.opChain(el) < 0.02) return;
        var r = el.getBoundingClientRect();
        if (r.width < 8 || r.height < 8) return;
        var ci = this.clipInfo(el, [{ left: r.left, top: r.top, right: r.right, bottom: r.bottom }]);
        if (ci.frac < 0.2) return;
        this.stats.inputs++;
        var pt = this.pointIn(r, ci.vis);
        var isBtn = /^(submit|button|reset)$/.test(type);
        var txt = isBtn ? textOf(el.value, 40) : textOf(el.getAttribute('placeholder') || el.getAttribute('name') || type, 40);
        var fill = parseColor(cs.webkitTextFillColor || cs.color);
        if (fill && fill[3] > 0 && (!isBtn || el.value)) {
          var need = isBtn ? 4.5 : 3;
          var res = this.backdrop(el, fill, null, pt, null);
          this.record(el, res, need, isBtn ? 'text' : 'input-text', txt, isBtn ? 'button' : 'text');
        }
        if (!isBtn && el.tagName !== 'SELECT' && el.getAttribute('placeholder') && !el.value) {
          var ps = getComputedStyle(el, '::placeholder');
          var pc = ps && parseColor(ps.color);
          var po = ps ? parseFloat(ps.opacity) : 1;
          if (pc && pc[3] > 0) {
            var pf = [pc[0], pc[1], pc[2], pc[3] * (isNaN(po) ? 1 : po)];
            this.record(el, this.backdrop(el, pf, null, pt, null), 3, 'input-placeholder', textOf(el.getAttribute('placeholder'), 40), 'text');
          }
        }
      }
    }
  };
  P.inputList = function (root) {
    var list = root.querySelectorAll('input,textarea,select');
    var out = [];
    for (var i = 0; i < list.length; i++) {
      var el = list[i];
      var type = (el.getAttribute('type') || 'text').toLowerCase();
      if (/^(hidden|checkbox|radio|range|color|file|image)$/.test(type)) continue;
      try { if (el.closest(IGNORE)) continue; } catch (e) { continue; }
      out.push({ el: el, input: true });
    }
    return out;
  };

  /** Does text written directly in this element run past the right edge of the window? */
  function textBeyond(el, vw) {
    for (var i = 0; i < el.childNodes.length; i++) {
      var n = el.childNodes[i];
      if (n.nodeType !== 3 || !n.nodeValue.trim()) continue;
      var r = document0.createRange();
      r.selectNodeContents(n);
      var list = r.getClientRects();
      for (var j = 0; j < list.length; j++) if (list[j].width > 0 && list[j].right > vw + 1) return true;
    }
    return false;
  }

  /** Anything wider than the screen, and tables, pictures and frames wider than the box that holds them. */
  P.checkWidths = function (root, res) {
    var de = this.de;
    var vw = de.clientWidth;
    var all = root.querySelectorAll('*');
    var wide = [];
    for (var i = 0; i < all.length; i++) {
      var el = all[i];
      try {
        if (el.namespaceURI === SVGNS && el.tagName !== 'svg') continue;
        if (SKIP_TAGS[el.tagName]) continue;
        var r = el.getBoundingClientRect();
        if (r.width < 1 || r.height < 1) continue;
        var isTall = /^(TABLE|IMG|PRE|IFRAME|VIDEO|EMBED|OBJECT)$/.test(el.tagName);
        if (isTall) {
          var par = el.parentElement;
          if (par && par !== document0.body) {
            var pcs = getComputedStyle(par);
            var pr = par.getBoundingClientRect();
            if (pcs.overflowX === 'visible' && pr.width > 20 && r.width > pr.width + 3 && r.right <= vw + 1 && !el.closest(IGNORE)) {
              this.add(this.mk(el, 'wide-element', 'medium', el.tagName.toLowerCase() + ' is ' + Math.round(r.width - pr.width) + 'px wider than the box that holds it', { px: Math.round(r.width - pr.width) }));
              continue;
            }
          }
        }
        if (r.right > vw + 1) {
          var cs = getComputedStyle(el);
          if (cs.position === 'fixed' || cs.visibility === 'hidden' || el.closest(IGNORE)) continue;
          var ci = this.clipInfo(el, [{ left: r.left, top: r.top, right: r.right, bottom: r.bottom }]);
          if (ci.frac < 0.9) continue;
          var p = el.parentElement;
          var pr2 = p ? p.getBoundingClientRect() : null;
          if (pr2 && pr2.right > vw + 1 && p !== document0.body) continue; // report the outermost one
          // When the page does not scroll sideways, a full-bleed box running past the edge is only a problem if its own text does.
          if (de.scrollWidth <= de.clientWidth + 1 && (el.getAttribute('aria-hidden') === 'true' || !(isTall || textBeyond(el, vw)))) continue;
          wide.push({ el: el, w: r.width, over: r.right - vw });
        }
      } catch (e) { /* skip */ }
    }
    wide.sort(function (a, b) { return b.over - a.over; });
    var scrolls = de.scrollWidth > de.clientWidth + 1;
    if (scrolls) {
      var cul = [];
      for (var k = 0; k < wide.length && k < 5; k++) cul.push({ path: pathOf(wide[k].el), width: Math.round(wide[k].w) });
      this.add({ kind: 'page-overflow', sev: 'medium', region: 'main', path: 'html', what: 'The page scrolls sideways (' + de.scrollWidth + 'px wide in a ' + vw + 'px window)' + (cul.length ? '; widest: ' + cul[0].path : ''), scrollWidth: de.scrollWidth, width: vw, culprits: cul });
    }
    for (var m = 0; m < wide.length && m < 8; m++) {
      this.add(this.mk(wide[m].el, 'wide-element', 'medium', 'Wider than the screen: ' + Math.round(wide[m].w) + 'px in a ' + vw + 'px window' + (scrolls ? '' : ' (cut off, the page does not scroll)'), { px: Math.round(wide[m].over) }));
    }
    res.docWidth = de.scrollWidth;
  };

  /** Controls and links still in the browser's own default look, inside the page's main content. Low severity. */
  P.checkDefaults = function (root) {
    var list = root.querySelectorAll('button,input,select,textarea,a[href]');
    var seen = 0;
    for (var i = 0; i < list.length && seen < 60; i++) {
      try {
        var el = list[i];
        if (regionOf(el) !== 'main' || el.closest(IGNORE + ',nav,#wpadminbar,.wp-block-navigation')) continue;
        var type = (el.getAttribute('type') || '').toLowerCase();
        if (/^(hidden|checkbox|radio|range|color|file|image)$/.test(type)) continue;
        var cs = getComputedStyle(el);
        var r = el.getBoundingClientRect();
        if (r.width < 8 || r.height < 8 || cs.visibility === 'hidden') continue;
        seen++;
        if (el.tagName === 'A') {
          if (cs.color === 'rgb(0, 0, 238)' && el.textContent.trim() && !el.querySelector('img,svg')) this.add(this.mk(el, 'default-style', 'low', 'Link still has the browser’s default blue', { text: textOf(el.textContent, 40) }));
          continue;
        }
        var bs = cs.borderTopStyle;
        var dflt = parseFloat(cs.fontSize) === 13.3333 || cs.fontSize === '13.3333px';
        var uaBorder = (bs === 'outset' || bs === 'inset' || bs === 'groove' || bs === 'ridge') && parseFloat(cs.borderTopWidth) >= 1.5;
        var uaButton = el.tagName === 'BUTTON' || /^(submit|button|reset)$/.test(type);
        var uaFill = uaButton && cs.backgroundColor === 'rgb(239, 239, 239)';
        if (dflt && (uaBorder || uaFill)) {
          this.add(this.mk(el, 'default-style', 'low', (uaButton ? 'Button' : 'Field') + ' is unstyled (browser default look and font)', { text: textOf(el.value || el.textContent || el.getAttribute('placeholder') || el.getAttribute('name'), 40) }));
        }
      } catch (e) { /* skip */ }
    }
    try {
      var bf = getComputedStyle(document0.body).fontFamily || '';
      if (/^"?Times New Roman"?(,\s*)?(serif)?$/i.test(bf.trim())) this.add({ kind: 'default-style', sev: 'low', region: 'main', path: 'body', what: 'The page text uses the browser’s default serif font (no site font applied)' });
    } catch (e) { /* skip */ }
  };

  /** Wait for transitions that are about to finish (fade-ins on scroll), so text is measured at its final colour. */
  function settle() {
    var tasks = [frame(), frame()];
    try {
      if (typeof document0.getAnimations === 'function') {
        var live = document0.getAnimations().filter(function (a) {
          var t = a.effect && a.effect.getComputedTiming ? a.effect.getComputedTiming() : null;
          return a.playState === 'running' && t && isFinite(t.endTime) && t.endTime - (t.localTime || 0) < 2500;
        });
        if (live.length) tasks.push(Promise.race([Promise.all(live.map(function (a) { return a.finished.catch(function () {}); })), wait(700)]));
      }
    } catch (e) { /* carry on */ }
    return Promise.all(tasks);
  }

  function waitLoaded(ms) {
    return new Promise(function (ok) {
      if (document0.readyState === 'complete') return ok();
      var t = setTimeout(ok, ms);
      win.addEventListener('load', function () { clearTimeout(t); ok(); }, { once: true });
    });
  }

  // ---------- group, sort, cap ----------
  var SEV = { high: 0, medium: 1, low: 2 };
  function group(raw, max) {
    var map = new Map();
    var out = [];
    raw.forEach(function (f) {
      var key = [f.kind, f.region, f.path, f.fg || '', f.bg || '', f.what.replace(/\d+(\.\d+)?/g, '#')].join('|');
      var g = map.get(key);
      if (g) { g.count++; if (g.examples.length < 3 && f.text && g.examples.indexOf(f.text) < 0) g.examples.push(f.text); return; }
      g = {};
      for (var k in f) if (Object.prototype.hasOwnProperty.call(f, k)) g[k] = f[k];
      g.count = 1;
      g.examples = f.text ? [f.text] : [];
      map.set(key, g);
      out.push(g);
    });
    out.sort(function (a, b) {
      var d = SEV[a.sev] - SEV[b.sev];
      if (d) return d;
      if (a.ratio !== undefined && b.ratio !== undefined && a.ratio !== b.ratio) return a.ratio - b.ratio;
      return b.count - a.count;
    });
    return out;
  }

  function run(options) {
    var opts = options || {};
    var t0 = Date.now();
    var budget = opts.budgetMs || 30000;
    var max = opts.max || 40;
    var maxNot = opts.maxCouldNot || 20;
    var de = document0.documentElement;
    var res = {
      version: VERSION,
      url: String(win.location.href),
      title: textOf(document0.title, 80),
      at: new Date().toISOString(),
      viewport: { w: de.clientWidth, h: win.innerHeight },
      counts: { checked: 0, high: 0, medium: 0, low: 0, couldNot: 0, groups: 0 },
      findings: [],
      couldNotCheck: [],
      truncated: false,
      partial: false
    };
    var ck = new Checker(opts);
    var startX = win.pageXOffset || 0;
    var startY = win.pageYOffset || 0;
    var peStyle = null;
    var root = opts.root && opts.root.nodeType === 1 ? opts.root : document0.body;
    if (!root) { res.error = 'no document body'; return Promise.resolve(res); }
    return waitLoaded(8000).then(function () {
      return Promise.race([document0.fonts && document0.fonts.ready ? document0.fonts.ready : Promise.resolve(), wait(2000)]);
    }).then(settle).then(function () {
      // Hit-testing must see every box, including ones set to ignore the pointer.
      try { peStyle = document0.createElement('style'); peStyle.setAttribute('data-gs-style-check', '1'); peStyle.textContent = '*{pointer-events:auto!important}'; (document0.head || de).appendChild(peStyle); } catch (e) { peStyle = null; }
      ck.reset();
      var owners = ck.textOwners(root).concat(ck.inputList(root));
      var sy0 = win.pageYOffset || 0;
      owners.forEach(function (o) {
        try { var r = o.el.getBoundingClientRect(); o.y = r.top + sy0; } catch (e) { o.y = 0; }
      });
      owners.sort(function (a, b) { return a.y - b.y; });
      var i = 0;
      // Text that is fading in (scroll reveals) is measured once its opacity has stopped moving.
      function stabilise(batch) {
        var fading = [];
        for (var b = 0; b < batch.length; b++) { try { if (ck.opChain(batch[b].el) < 0.98) fading.push(batch[b].el); } catch (e) { /* skip */ } }
        if (!fading.length) return Promise.resolve();
        if (fading.length > 80) fading = fading.slice(0, 80);
        var rounds = 0;
        function look() { return fading.map(function (el) { return ck.opChain(el); }); }
        var prev = look();
        function again() {
          return wait(rounds === 0 ? 160 : 120).then(function () {
            ck.reset();
            var now = look();
            var same = true;
            for (var q = 0; q < now.length; q++) if (Math.abs(now[q] - prev[q]) > 0.005) same = false;
            prev = now;
            if (same || ++rounds >= 8) return;
            return again();
          });
        }
        return again();
      }
      function one(o) { if (o.input) ck.checkInput(o.el); else ck.checkText(o); }
      function animated(el) {
        try {
          var n = el;
          for (var d = 0; n && d < 8; d++, n = n.parentElement) if (n.getAnimations && n.getAnimations().length) return true;
        } catch (e) { /* none */ }
        return false;
      }
      function step() {
        if (i >= owners.length) return Promise.resolve();
        if (Date.now() - t0 > budget) { res.partial = true; return Promise.resolve(); }
        var o = owners[i];
        var need = Promise.resolve();
        if (opts.scroll !== false) {
          try {
            var r = o.el.getBoundingClientRect();
            var cy = (r.top + r.bottom) / 2;
            var vh = win.innerHeight;
            if (cy < 6 || cy > vh - 6) {
              var maxY = Math.max(0, de.scrollHeight - vh);
              var want = Math.max(0, Math.min(maxY, (win.pageYOffset || 0) + cy - vh / 2));
              if (Math.abs(want - (win.pageYOffset || 0)) > 4) {
                win.scrollTo({ top: want, left: 0, behavior: 'instant' });
                need = settle().then(function () { ck.reset(); });
              }
            }
          } catch (e) { /* measure where it is */ }
        }
        return need.then(function () {
          // The items that now sit in view are measured together, before the next scroll.
          var end = i;
          while (end < owners.length && end - i < 400) {
            try {
              var rr = owners[end].el.getBoundingClientRect();
              var c2 = (rr.top + rr.bottom) / 2;
              if (end > i && opts.scroll !== false && (c2 < 6 || c2 > win.innerHeight - 6) && rr.height < win.innerHeight) break;
            } catch (e) { /* counted anyway */ }
            end++;
          }
          var batch = owners.slice(i, end);
          i = end;
          return stabilise(batch).then(function () {
            // Text still part way through a scroll-linked animation is brought to the middle of the screen to be read.
            var later = [];
            batch.forEach(function (o) {
              try {
                if (opts.scroll !== false && later.length < 30 && ck.opChain(o.el) < 0.98 && animated(o.el)) later.push(o); else one(o);
              } catch (e) { /* skip */ }
            });
            var k = 0;
            function next() {
              if (k >= later.length) return Promise.resolve();
              var o = later[k++];
              try {
                var r = o.el.getBoundingClientRect();
                win.scrollTo({ top: Math.max(0, (win.pageYOffset || 0) + (r.top + r.bottom) / 2 - win.innerHeight / 2), left: 0, behavior: 'instant' });
              } catch (e) { /* measured where it is */ }
              return settle().then(function () { return wait(60); }).then(function () { ck.reset(); try { one(o); } catch (e) { /* skip */ } return next(); });
            }
            return next().then(step);
          });
        });
      }
      return step();
    }).then(function () {
      try { win.scrollTo({ top: 0, left: 0, behavior: 'instant' }); settle(); } catch (e) { /* measured from the top */ }
      ck.reset();
      try { ck.checkWidths(root, res); } catch (e) { /* skip */ }
      try { ck.checkDefaults(root); } catch (e) { /* skip */ }
    }).then(function () {
      var grouped = group(ck.raw, max);
      var notGrouped = group(ck.couldNot, maxNot);
      res.counts.checked = ck.stats.checked;
      res.counts.groups = grouped.length;
      grouped.forEach(function (g) { res.counts[g.sev] += g.count; });
      res.counts.couldNot = ck.couldNot.length;
      if (grouped.length > max) { res.truncated = true; grouped = grouped.slice(0, max); }
      res.findings = grouped.map(function (g) { g.url = res.url; return g; });
      res.couldNotCheck = notGrouped.slice(0, maxNot).map(function (g) { g.url = res.url; return g; });
      res.stats = { hidden: ck.stats.hidden, covered: ck.stats.occluded, fields: ck.stats.inputs, ms: Date.now() - t0 };
      return res;
    }).then(function (r) { cleanup(); return r; }, function (e) { cleanup(); res.error = String((e && e.message) || e); return res; });
    function cleanup() {
      try { if (peStyle && peStyle.parentNode) peStyle.parentNode.removeChild(peStyle); } catch (e) { /* gone */ }
      try { win.scrollTo({ top: startY, left: startX, behavior: 'instant' }); } catch (e) { /* stays */ }
    }
  }

  var fn = function (options) {
    try {
      return run(options).then(null, function (e) { return { version: VERSION, url: String(win.location.href), error: String((e && e.message) || e), findings: [], couldNotCheck: [], counts: { checked: 0, high: 0, medium: 0, low: 0, couldNot: 0, groups: 0 } }; });
    } catch (e) {
      return Promise.resolve({ version: VERSION, url: String(win.location.href), error: String((e && e.message) || e), findings: [], couldNotCheck: [], counts: { checked: 0, high: 0, medium: 0, low: 0, couldNot: 0, groups: 0 } });
    }
  };
  fn.version = VERSION;
  fn.region = regionOf;
  fn.ratio = function (a, b) { var x = parseColor(a); var y = parseColor(b); return x && y ? ratioOf(x, y) : null; };
  try { fn.scriptUrl = document0.currentScript && document0.currentScript.src ? document0.currentScript.src : ''; } catch (e) { fn.scriptUrl = ''; }
  win.gendStyleCheck = fn;
})(window);
