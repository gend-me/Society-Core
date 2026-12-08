/*
 * Live dashboard widgets, advanced ([gs_live range|compare|view|refresh], inc/live-widgets-pro.php): the period
 * switch re-fetches just that widget from gs/v1/live, auto-refresh runs only while the tab is shown and the widget is
 * on screen, table columns sort from their header buttons, and the trend chart reads out the point under the pointer
 * or the arrow keys. Without this script every widget still shows its numbers for the period it was saved with.
 */
(function () {
  'use strict';
  var cfg = window.gsLivePro || {};
  var lang = document.documentElement.lang || undefined;
  var collator = new Intl.Collator(lang, { numeric: true, sensitivity: 'base' });

  function text(s) { return String(s == null ? '' : s); }
  function say(w, msg) {
    var st = w.querySelector(':scope > .gs-live__sr[role="status"]');
    if (st) st.textContent = msg;
  }

  // ---- Period switch and refresh ----

  function pressed(w, range) {
    w.querySelectorAll('.gs-live__range-btn').forEach(function (b) {
      b.setAttribute('aria-pressed', String(b.getAttribute('data-range') === String(range)));
    });
  }

  function showError(w, range) {
    var body = w.querySelector('.gs-live__body');
    var old = body.querySelector('.gs-live__error');
    if (old) old.remove();
    var p = document.createElement('p');
    p.className = 'gs-live__error';
    p.setAttribute('role', 'alert');
    p.textContent = text(cfg.error || 'The latest numbers could not be loaded.') + ' ';
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'gs-live__retry';
    b.textContent = text(cfg.retry || 'Try again');
    b.addEventListener('click', function () { load(w, range, false); });
    p.appendChild(b);
    body.prepend(p);
  }

  function load(w, range, quiet) {
    if (w._gsBusy || !cfg.rest) return;
    var body = w.querySelector('.gs-live__body');
    var url = new URL(cfg.rest, location.href);
    url.searchParams.set('type', w.dataset.type);
    url.searchParams.set('range', range);
    url.searchParams.set('view', w.dataset.view);
    url.searchParams.set('compare', w.dataset.compare === '1' ? '1' : '0');
    w._gsBusy = true;
    w.classList.add('is-loading');
    body.setAttribute('aria-busy', 'true');
    var ctrl = 'AbortController' in window ? new AbortController() : null;
    var timer = setTimeout(function () { if (ctrl) ctrl.abort(); }, 20000);
    fetch(url.toString(), { credentials: 'same-origin', headers: { 'X-WP-Nonce': text(cfg.nonce), Accept: 'application/json' }, signal: ctrl ? ctrl.signal : undefined })
      .then(function (r) { if (!r.ok) throw new Error(String(r.status)); return r.json(); })
      .then(function (d) {
        if (!d || typeof d.html !== 'string') throw new Error('bad');
        // The server's own escaped markup for this widget.
        body.innerHTML = d.html;
        w.dataset.range = String(range);
        pressed(w, range);
        w._gsAt = Date.now();
        if (!quiet && d.label) say(w, text(cfg.showing || 'Showing %s').replace('%s', d.label));
      })
      .catch(function () {
        pressed(w, w.dataset.range);
        if (!quiet) showError(w, range);
      })
      .then(function () {
        clearTimeout(timer);
        w._gsBusy = false;
        w.classList.remove('is-loading');
        body.removeAttribute('aria-busy');
      });
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.gs-live--pro .gs-live__range-btn');
    if (!b || b.getAttribute('aria-pressed') === 'true') return;
    var w = b.closest('.gs-live--pro');
    pressed(w, b.getAttribute('data-range'));
    load(w, b.getAttribute('data-range'), false);
  });

  // Auto-refresh: paused while the tab is hidden or the widget is off screen.
  var onScreen = new WeakMap();
  var io = 'IntersectionObserver' in window ? new IntersectionObserver(function (entries) {
    entries.forEach(function (en) { onScreen.set(en.target, en.isIntersecting); });
  }, { rootMargin: '200px' }) : null;
  var watched = new Set();
  function watch(root) {
    (root || document).querySelectorAll('.gs-live--pro[data-refresh]').forEach(function (w) {
      if (watched.has(w) || !(parseInt(w.dataset.refresh, 10) > 0)) return;
      watched.add(w);
      w._gsAt = Date.now();
      if (io) io.observe(w);
    });
  }
  function due() {
    if (document.hidden) return;
    watched.forEach(function (w) {
      if (!w.isConnected) { watched.delete(w); return; }
      var every = Math.max(30, parseInt(w.dataset.refresh, 10) || 0) * 1000;
      if (io && onScreen.get(w) === false) return;
      if (Date.now() - (w._gsAt || 0) >= every) load(w, w.dataset.range, true);
    });
  }
  setInterval(due, 5000);
  document.addEventListener('visibilitychange', due);

  // ---- Sortable tables ----

  function sortBy(btn) {
    var th = btn.closest('th');
    var table = th.closest('table');
    var tbody = table.tBodies[0];
    if (!tbody) return;
    var dir = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
    Array.prototype.forEach.call(table.tHead.rows[0].cells, function (h) { h.removeAttribute('aria-sort'); });
    th.setAttribute('aria-sort', dir);
    var idx = th.cellIndex;
    var num = th.getAttribute('data-type') === 'number';
    var f = dir === 'ascending' ? 1 : -1;
    var rows = Array.prototype.map.call(tbody.rows, function (r) {
      var c = r.cells[idx];
      var v = c ? (c.dataset.value != null ? c.dataset.value : c.textContent.trim()) : '';
      return { r: r, v: num ? parseFloat(v) || 0 : v };
    });
    rows.sort(function (a, b) { return f * (num ? a.v - b.v : collator.compare(a.v, b.v)); });
    rows.forEach(function (x) {
      if (typeof tbody.moveBefore === 'function') tbody.moveBefore(x.r, null);
      else tbody.appendChild(x.r);
    });
    var w = table.closest('.gs-live');
    if (w) say(w, text(cfg.sorted || 'Sorted by %1$s, %2$s').replace('%1$s', btn.textContent.trim()).replace('%2$s', dir === 'ascending' ? text(cfg.asc || 'ascending') : text(cfg.desc || 'descending')));
  }
  if ('commandForElement' in HTMLButtonElement.prototype) {
    // Invoker commands: the event fires on the table; it does not bubble, so listen while capturing.
    document.addEventListener('command', function (e) {
      if (e.command === '--sort' && e.source && e.source.classList.contains('gs-live__sort')) sortBy(e.source);
    }, true);
  } else {
    document.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('.gs-live__sort');
      if (b) sortBy(b);
    });
  }

  // ---- Trend chart readout ----

  function fmt(fig, v) {
    var f = fig.dataset.fmt;
    var dec = f === 'money' ? 2 : (f === 'pct' ? 1 : 0);
    return (fig.dataset.prefix || '') + new Intl.NumberFormat(lang, { minimumFractionDigits: dec, maximumFractionDigits: dec }).format(v) + (f === 'pct' ? '%' : '');
  }
  function point(plot, i) {
    var fig = plot.closest('.gs-live__chart--pro');
    var vals = JSON.parse(fig.dataset.values || '[]');
    if (vals.length < 2) return;
    i = Math.max(0, Math.min(vals.length - 1, i));
    plot._gsI = i;
    var prev = fig.dataset.prev ? JSON.parse(fig.dataset.prev) : null;
    var step = parseInt(fig.dataset.step, 10) || 1;
    var day = new Date((parseInt(fig.dataset.from, 10) + i * step * 86400) * 1000);
    var date = day.toLocaleDateString(lang, { month: 'short', day: 'numeric' });
    if (step > 1) date = text(cfg.weekOf || 'Week of %s').replace('%s', date);
    var x = i / (vals.length - 1) * 100;
    var cross = plot.querySelector('.gs-live__cross');
    var tip = plot.querySelector('.gs-live__tip');
    cross.hidden = false;
    cross.style.left = x + '%';
    tip.hidden = false;
    tip.textContent = '';
    var b = document.createElement('b');
    b.textContent = fmt(fig, vals[i]);
    tip.append(date, document.createElement('br'), b);
    if (prev && prev[i] != null) {
      var s = document.createElement('span');
      s.textContent = text(cfg.prev || 'Previous period') + ': ' + fmt(fig, prev[i]);
      tip.append(document.createElement('br'), s);
    }
    tip.style.left = x + '%';
    tip.classList.toggle('is-end', x > 70);
    tip.classList.toggle('is-start', x < 30);
  }
  function hide(plot) {
    var c = plot.querySelector('.gs-live__cross');
    var t = plot.querySelector('.gs-live__tip');
    if (c) c.hidden = true;
    if (t) t.hidden = true;
  }
  document.addEventListener('pointermove', function (e) {
    var plot = e.target.closest && e.target.closest('.gs-live__plot');
    if (!plot) return;
    var fig = plot.closest('.gs-live__chart--pro');
    var n = JSON.parse(fig.dataset.values || '[]').length;
    var r = plot.getBoundingClientRect();
    point(plot, Math.round((e.clientX - r.left) / r.width * (n - 1)));
  });
  document.addEventListener('pointerout', function (e) {
    var plot = e.target.closest && e.target.closest('.gs-live__plot');
    if (plot && !plot.contains(e.relatedTarget)) hide(plot);
  });
  document.addEventListener('keydown', function (e) {
    var plot = e.target.closest && e.target.closest('.gs-live__plot');
    if (!plot) return;
    var n = JSON.parse(plot.closest('.gs-live__chart--pro').dataset.values || '[]').length;
    var i = plot._gsI == null ? n - 1 : plot._gsI;
    var to = { ArrowLeft: i - 1, ArrowRight: i + 1, Home: 0, End: n - 1 }[e.key];
    if (to === undefined) { if (e.key === 'Escape') hide(plot); return; }
    e.preventDefault();
    point(plot, to);
  });
  document.addEventListener('focusout', function (e) {
    if (e.target.classList && e.target.classList.contains('gs-live__plot')) hide(e.target);
  });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { watch(); });
  else watch();
  // Dashboards swapped in without a page load (tabs) are watched too, one look per frame.
  var queued = false;
  new MutationObserver(function () {
    if (queued) return;
    queued = true;
    requestAnimationFrame(function () { queued = false; watch(); });
  }).observe(document.documentElement, { childList: true, subtree: true });
}());
