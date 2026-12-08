/**
 * Projects → My Projects: Calendar + My Connections tabs appended right of My Tasks (gend-society
 * inc/profile-board-tabs.php). Each panel frames that page chrome-stripped, sized to its content; the board's own
 * delegated tab handler (projects plugin pm-admin.js) switches them. My Connections carries the connection count and
 * the pending-request count, refreshed every minute and whenever the frame changes.
 */
(function () {
    'use strict';
    var CFG = window.GS_BOARD_TABS || {};
    if (!CFG.tabs) return;
    var frames = [];

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    function badge(c) {
        c = c || {};
        var html = '<span class="gs-board-count" title="' + esc((c.friends || 0) + '') + '">' + (c.friends || 0) + '</span>';
        if (c.requests) html += '<span class="gs-board-count gs-board-count--req" title="' + esc(c.requests + ' ' + (CFG.i18n || {}).requests) + '">+' + c.requests + '</span>';
        return html;
    }
    function paintCounts(c) {
        document.querySelectorAll('[data-gs-board-count]').forEach(function (el) { el.innerHTML = badge(c); });
        // Apps → My Projects: owned app memberships + app groups joined (owner 2026-11-14)
        if (c && typeof c.apps === 'number') document.querySelectorAll('[data-gs-apps-count]').forEach(function (el) {
            el.textContent = c.apps > 99 ? '99+' : String(c.apps);
            el.hidden = !c.apps;
        });
    }
    function refreshCounts() {
        if (!CFG.ajax) return;
        var body = new URLSearchParams({ action: 'gend_society_board_counts', nonce: CFG.nonce });
        fetch(CFG.ajax, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) { if (res && res.success) paintCounts(res.data); })
            .catch(function () {});
    }

    function load(panel) {
        var f = panel.querySelector('iframe');
        if (f && !f.getAttribute('src')) f.setAttribute('src', f.dataset.src);
    }

    function inject(app) {
        // Read the CURRENT config: after a profile PJAX swap (member-profile-header.php gdc-nav-pjax) this file is not
        // re-run (same src) but its inline GS_BOARD_TABS is, so the copy captured at load can be the Overview's
        // (no Calendar). Tabs are de-duplicated by slug, so re-running is safe (owner 2026-11-21: Calendar missing).
        CFG = window.GS_BOARD_TABS || CFG;
        var nav = app.querySelector(':scope > .psoo-pm-tabs');
        var panels = app.querySelector(':scope > .psoo-pm-panels');
        if (!nav || !panels) return;
        app.dataset.gsBoardTabs = '1';
        (CFG.tabs || []).forEach(function (t) {
            if (nav.querySelector('[data-tab="' + t.slug + '"]')) return;
            if (t.slug === 'gs-connections' && document.querySelector('[data-gs-top-connections]')) return; // it's a top tab now
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'psoo-pm-tab gs-board-tab';
            b.dataset.tab = t.slug;
            b.setAttribute('role', 'tab');
            b.setAttribute('aria-selected', 'false');
            b.innerHTML = '<span class="dashicons ' + esc(t.icon) + '"></span> ' + esc(t.label) + (t.count ? ' <span class="gs-board-counts" data-gs-board-count>' + badge(CFG.counts) + '</span>' : '');
            nav.appendChild(b);

            var p = document.createElement('div');
            p.className = 'psoo-pm-panel gs-board-panel';
            p.dataset.panel = t.slug;
            p.innerHTML = '<div class="gs-board-frame-wrap"><div class="gs-board-loading"><span></span>' + esc((CFG.i18n || {}).loading) + '</div>' +
                '<iframe class="gs-board-frame" title="' + esc(t.label) + '" data-src="' + esc(t.src) + '"></iframe></div>';
            panels.appendChild(p);
            var f = p.querySelector('iframe');
            frames.push(f);
            f.addEventListener('load', function () {
                var l = p.querySelector('.gs-board-loading'); if (l) l.remove();
                if (t.count) refreshCounts();
            });
            b.addEventListener('click', function () {
                // same switch PM.initTabs does (idempotent with it), so these tabs never depend on its init order
                nav.querySelectorAll(':scope > .psoo-pm-tab').forEach(function (x) { x.classList.toggle('psoo-pm-tab--active', x === b); x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
                panels.querySelectorAll(':scope > .psoo-pm-panel').forEach(function (x) { x.classList.toggle('psoo-pm-panel--active', x === p); });
                load(p);
            });
            if (/(^|[?&])tab=/.test(location.search) && new URLSearchParams(location.search).get('tab') === t.slug) setTimeout(function () { b.click(); }, 0);
        });
    }

    var css = document.createElement('style');
    css.textContent =
        '.gs-board-counts{display:inline-flex;gap:4px;margin-left:6px;vertical-align:middle}' +
        '.gs-board-count{min-width:20px;height:20px;padding:0 6px;border-radius:999px;display:inline-grid;place-items:center;background:rgba(255,255,255,.12);color:#fff;font:700 .7rem/1 Inter,system-ui,sans-serif}' +
        '.gs-board-count--req{background:#e11d48;box-shadow:0 0 0 0 rgba(225,29,72,.6);animation:gsBoardPing 2s ease-out infinite}' +
        '@keyframes gsBoardPing{0%{box-shadow:0 0 0 0 rgba(225,29,72,.55)}80%,100%{box-shadow:0 0 0 8px rgba(225,29,72,0)}}' +
        '.gs-board-frame-wrap{position:relative;min-height:420px}' +
        '.psoo-pm-panels:has(> .gs-board-panel[data-panel="gs-calendar"].psoo-pm-panel--active){padding-top:8px!important}' +
        '.gs-board-frame{display:block;width:100%;height:80vh;border:0;background:transparent}' +
        '.gs-board-loading{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;gap:12px;color:#94a3b8}' +
        '.gs-board-loading span{width:22px;height:22px;border-radius:50%;border:3px solid rgba(255,255,255,.15);border-top-color:#00d2ff;animation:gsBoardSpin .8s linear infinite}' +
        '@keyframes gsBoardSpin{to{transform:rotate(360deg)}}' +
        '@media (prefers-reduced-motion: reduce){.gs-board-count--req{animation:none}}';
    document.head.appendChild(css);

    window.addEventListener('message', function (e) {
        if (e.origin !== CFG.origin || !e.data) return;
        var f = null;
        for (var i = 0; i < frames.length; i++) if (frames[i].contentWindow === e.source) f = frames[i];
        if (!f) return;
        if (e.data.gsEmbedHeight) f.style.height = Math.max(420, e.data.gsEmbedHeight) + 'px';
        if (typeof e.data.gsEmbedFocus === 'number') {
            var top = f.getBoundingClientRect().top + window.pageYOffset + e.data.gsEmbedFocus - window.innerHeight / 2;
            window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        }
    });

    // My Connections = Overview sub-tab (member-profile-pages.php, owner 2026-11-14; was an Apps sub-tab): lazy-load its
    // frame on first open. #connections-requests (old /friends/requests/ links) opens the Requests screen in it.
    // Runs on first load AND whenever a PJAX swap brings in a new Overview (gdc:pjax-load / the observer below): before
    // 2026-11-21 a profile reached by PJAX never got its frame src, so My Connections sat on "Loading…" forever.
    function openTop(f) {
        if (f.getAttribute('src')) return;
        var req = /^#connections-requests$/.test(location.hash) && f.dataset.srcRequests;
        f.setAttribute('src', req || f.dataset.src);
    }
    function bootTop() {
        var wrap = document.querySelector('[data-gs-top-connections]');
        if (!wrap || wrap.dataset.gsReady) return;
        wrap.dataset.gsReady = '1';
        var f = wrap.querySelector('iframe');
        if (!f) return;
        frames.push(f);
        f.addEventListener('load', function () { var l = wrap.querySelector('.gs-board-loading'); if (l) l.remove(); refreshCounts(); });
        var b = document.querySelector('[data-gs-conn-tab]');
        var panel = wrap.closest('[data-gs-ov-panel]');
        if ((b && b.classList.contains('is-active')) || (panel && panel.classList.contains('is-active'))) openTop(f); // opened by #connections before this ran
    }
    // the tab's click opens the frame (document level, so a tab swapped in by PJAX works too)
    document.addEventListener('click', function (e) {
        if (!(e.target.closest && e.target.closest('[data-gs-conn-tab]'))) return;
        bootTop();
        var f = document.querySelector('[data-gs-top-connections] iframe');
        if (f) openTop(f);
    });

    function boot() {
        paintCounts(CFG.counts);
        bootTop();
        var app = document.getElementById('psoo-pm-app');
        if (app) inject(app);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
    // the board can be re-rendered (mobile PJAX nav); re-inject when it reappears
    new MutationObserver(function () {
        var a = document.getElementById('psoo-pm-app'); if (a && !a.dataset.gsBoardTabs) inject(a);
        if (document.querySelector('[data-gs-top-connections]:not([data-gs-ready])')) bootTop();
    }).observe(document.documentElement, { childList: true, subtree: true });
    // After a PJAX swap the destination page's inline config has run: add any tab the first pass missed.
    document.addEventListener('gdc:pjax-load', function () { var a = document.getElementById('psoo-pm-app'); if (a) inject(a); bootTop(); });
    setInterval(function () { if (!document.hidden) refreshCounts(); }, 60000);
}());
