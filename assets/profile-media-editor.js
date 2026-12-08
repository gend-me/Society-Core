/*
 * gend-society: profile photo + cover editor (shared by the profile header and the Settings popup).
 * window.gdcMediaEditor.open({
 *   kind: 'avatar' | 'cover', title, rec, current (url), outW, outH, recW, recH, maxBytes,
 *   extra: Node (optional, shown in the side column while open, put back afterwards),
 *   save: function (canvas, quality) -> Promise   (throw / reject with Error(message) to show it)
 * }) -> Promise<boolean>  (true when saved)
 * The image in use now opens ready to drag / zoom / filter; choosing a file replaces it. Save turns on after a change.
 */
(function () {
    'use strict';
    if (window.gdcMediaEditor) { return; }

    var T = {
        choose: 'Choose a new image', zoom: 'Zoom', zoomIn: 'Zoom in', zoomOut: 'Zoom out', reset: 'Reset',
        filter: 'Filter', brightness: 'Brightness', contrast: 'Contrast', quality: 'Image quality',
        cancel: 'Cancel', save: 'Save', saving: 'Saving…', close: 'Close',
        drag: 'Drag the picture to reposition it. Scroll, pinch or use Zoom to crop in closer.',
        viewOnly: 'This image cannot be edited here. Choose a new image to replace it.',
        empty: 'No image yet. Choose one to get started.',
        small: 'This image is %1$s px, smaller than the recommended %2$s px, so it may look soft. Choose a larger image for a sharp result.',
        tooBig: 'That file is too large. The limit is %s MB.', badImage: 'That file is not a readable image.',
        failed: 'Could not save. Please try again.',
        f: { none: 'Original', vivid: 'Vivid', warm: 'Warm', cool: 'Cool', mono: 'B&W', sepia: 'Sepia', fade: 'Fade' }
    };
    (function merge(src) {
        if (!src) { return; }
        Object.keys(src).forEach(function (k) {
            if (k === 'f' && src.f) { Object.keys(src.f).forEach(function (x) { T.f[x] = src.f[x]; }); } else { T[k] = src[k]; }
        });
    })(window.gdcMediaEditorI18n);

    var FILTERS = [
        ['none', ''], ['vivid', 'saturate(1.45) contrast(1.08)'], ['warm', 'sepia(.22) saturate(1.25) hue-rotate(-8deg)'],
        ['cool', 'saturate(1.1) hue-rotate(14deg) brightness(1.03)'], ['mono', 'grayscale(1) contrast(1.08)'],
        ['sepia', 'sepia(.85)'], ['fade', 'contrast(.86) brightness(1.08) saturate(.78)']
    ];
    var ICON_UP = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></svg>';

    var D = null;   // dialog parts, built once
    function el(tag, cls, html) { var e = document.createElement(tag); if (cls) { e.className = cls; } if (html) { e.innerHTML = html; } return e; }
    function txt(e, s) { e.textContent = s; return e; }

    function build() {
        var root = el('div', 'gme');
        root.hidden = true;
        root.setAttribute('role', 'dialog'); root.setAttribute('aria-modal', 'true'); root.setAttribute('aria-labelledby', 'gme-title');
        root.innerHTML =
            '<div class="gme__box">' +
              '<div class="gme__stagecol">' +
                '<div class="gme__stage"><div class="gme__frame" tabindex="0"><canvas class="gme__cv"></canvas><div class="gme__mask" aria-hidden="true"></div><div class="gme__empty"></div><div class="gme__busy" hidden><i></i></div></div></div>' +
                '<div class="gme__zoombar">' +
                  '<button type="button" class="gme__ic" data-z="out"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14"/></svg></button>' +
                  '<input type="range" class="gme__zoom" min="1" max="5" step="0.01" value="1">' +
                  '<button type="button" class="gme__ic" data-z="in"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14M12 5v14"/></svg></button>' +
                  '<button type="button" class="gme__lnk gme__reset"></button>' +
                '</div>' +
              '</div>' +
              '<div class="gme__side">' +
                '<div class="gme__head"><h2 class="gme__title" id="gme-title"></h2><button type="button" class="gme__x">&times;</button></div>' +
                '<p class="gme__rec"></p>' +
                '<label class="gme__pick">' + ICON_UP + '<span></span><input type="file" accept="image/jpeg,image/png,image/webp,image/gif"></label>' +
                '<p class="gme__hint"></p>' +
                '<p class="gme__warn" hidden></p>' +
                '<div class="gme__tools">' +
                  '<div class="gme__lbl gme__lbl--f"></div><div class="gme__chips" role="group"></div>' +
                  '<div class="gme__row gme__row--fx"><label class="gme__lbl" for="gme-bri"></label><input type="range" id="gme-bri" min="0.5" max="1.5" step="0.01" value="1"><output class="gme__val" data-v="bri">0</output></div>' +
                  '<div class="gme__row gme__row--fx"><label class="gme__lbl" for="gme-con"></label><input type="range" id="gme-con" min="0.5" max="1.5" step="0.01" value="1"><output class="gme__val" data-v="con">0</output></div>' +
                  '<div class="gme__row"><label class="gme__lbl" for="gme-q"></label><input type="range" id="gme-q" min="0.5" max="1" step="0.05" value="0.9"><output class="gme__val" data-v="q">90%</output></div>' +
                '</div>' +
                '<div class="gme__extra"></div>' +
                '<div class="gme__err" role="alert" hidden></div>' +
                '<div class="gme__actions"><button type="button" class="gme__btn gme__cancel"></button><button type="button" class="gme__btn gme__btn--primary gme__save" disabled></button></div>' +
              '</div>' +
            '</div>';
        document.body.appendChild(root);
        var q = function (s) { return root.querySelector(s); };
        D = {
            root: root, box: q('.gme__box'), stage: q('.gme__stage'), frame: q('.gme__frame'), cv: q('.gme__cv'), empty: q('.gme__empty'), busy: q('.gme__busy'),
            zoom: q('.gme__zoom'), zin: q('[data-z="in"]'), zout: q('[data-z="out"]'), reset: q('.gme__reset'),
            title: q('.gme__title'), x: q('.gme__x'), rec: q('.gme__rec'), pick: q('.gme__pick'), file: q('.gme__pick input'),
            hint: q('.gme__hint'), warn: q('.gme__warn'), tools: q('.gme__tools'), chips: q('.gme__chips'),
            bri: q('#gme-bri'), con: q('#gme-con'), q: q('#gme-q'), extra: q('.gme__extra'), err: q('.gme__err'),
            cancel: q('.gme__cancel'), save: q('.gme__save'), zoombar: q('.gme__zoombar')
        };
        D.ctx = D.cv.getContext('2d');
        D.canFilter = typeof D.ctx.filter === 'string';
        txt(D.pick.querySelector('span'), T.choose);
        txt(q('.gme__lbl--f'), T.filter); D.chips.setAttribute('aria-label', T.filter);
        txt(root.querySelector('label[for="gme-bri"]'), T.brightness);
        txt(root.querySelector('label[for="gme-con"]'), T.contrast);
        txt(root.querySelector('label[for="gme-q"]'), T.quality);
        txt(D.reset, T.reset); txt(D.cancel, T.cancel); txt(D.save, T.save);
        D.x.setAttribute('aria-label', T.close); D.zin.setAttribute('aria-label', T.zoomIn); D.zout.setAttribute('aria-label', T.zoomOut);
        D.zoom.setAttribute('aria-label', T.zoom); D.frame.setAttribute('aria-label', T.drag);
        FILTERS.forEach(function (f) {
            var b = el('button', 'gme__chip');
            b.type = 'button'; b.setAttribute('data-f', f[0]); b.setAttribute('aria-pressed', 'false');
            var c = el('canvas', 'gme__chip-cv'); c.width = 96; c.height = 96;
            b.appendChild(c); b.appendChild(txt(el('span'), T.f[f[0]] || f[0]));
            D.chips.appendChild(b);
        });
        if (!D.canFilter) { D.tools.classList.add('gme__tools--nofx'); }
        wire();
    }

    // ── editing session ───────────────────────────────────────────────────
    var S = null;   // { o, img, editable, isNew, dirty, W, H, base, z, cx, cy, f, bri, con, resolve, opener, token, busy }
    var token = 0;

    function fx() {
        var f = '';
        FILTERS.forEach(function (x) { if (x[0] === S.f) { f = x[1]; } });
        if (S.bri !== 1) { f += ' brightness(' + S.bri + ')'; }
        if (S.con !== 1) { f += ' contrast(' + S.con + ')'; }
        return f.trim() || 'none';
    }
    function fitFrame() {
        // Largest box with the output's aspect ratio that fits the stage.
        var r = D.stage.getBoundingClientRect(), pad = 24;
        var aw = Math.max(80, r.width - pad * 2), ah = Math.max(80, r.height - pad * 2), ratio = S.o.outW / S.o.outH;
        var w = aw, h = w / ratio;
        if (h > ah) { h = ah; w = h * ratio; }
        w = Math.floor(w); h = Math.floor(h);
        var ow = S.W;
        D.frame.style.width = w + 'px'; D.frame.style.height = h + 'px';
        S.W = w; S.H = h;
        var d = window.devicePixelRatio || 1;
        D.cv.width = Math.round(w * d); D.cv.height = Math.round(h * d);
        D.cv.style.width = w + 'px'; D.cv.style.height = h + 'px';
        D.ctx.setTransform(d, 0, 0, d, 0, 0);
        D.ctx.imageSmoothingQuality = 'high';
        if (S.img) {
            S.base = Math.max(w / S.img.naturalWidth, h / S.img.naturalHeight);
            if (ow) { S.cx *= w / ow; S.cy *= w / ow; } else { S.cx = w / 2; S.cy = h / 2; }
            clamp();
        }
        draw();
    }
    function clamp() {
        var sw = S.img.naturalWidth * S.base * S.z, sh = S.img.naturalHeight * S.base * S.z;
        S.cx = Math.min(sw / 2, Math.max(S.W - sw / 2, S.cx));
        S.cy = Math.min(sh / 2, Math.max(S.H - sh / 2, S.cy));
    }
    function draw() {
        var c = D.ctx;
        c.clearRect(0, 0, S.W, S.H);
        if (!S.img) { return; }
        var sw = S.img.naturalWidth * S.base * S.z, sh = S.img.naturalHeight * S.base * S.z;
        if (D.canFilter) { c.filter = fx(); }
        c.drawImage(S.img, S.cx - sw / 2, S.cy - sh / 2, sw, sh);
        if (D.canFilter) { c.filter = 'none'; }
    }
    function thumbs() {
        // Each filter chip previews the picture with that filter.
        var chips = D.chips.querySelectorAll('.gme__chip');
        Array.prototype.forEach.call(chips, function (b) {
            var c = b.querySelector('canvas'), x = c.getContext('2d');
            x.clearRect(0, 0, c.width, c.height);
            if (!S.img) { return; }
            var iw = S.img.naturalWidth, ih = S.img.naturalHeight, s = Math.min(iw, ih);
            if (D.canFilter) { FILTERS.forEach(function (f) { if (f[0] === b.getAttribute('data-f')) { x.filter = f[1] || 'none'; } }); }
            x.drawImage(S.img, (iw - s) / 2, (ih - s) / 2, s, s, 0, 0, c.width, c.height);
            x.filter = 'none';
            b.setAttribute('aria-pressed', b.getAttribute('data-f') === S.f ? 'true' : 'false');
        });
    }
    function sync() {
        var on = !!S.img && S.editable && !S.busy;
        D.root.classList.toggle('gme--editable', !!S.img && S.editable);
        D.tools.hidden = !(S.img && S.editable);
        D.zoombar.classList.toggle('is-off', !(S.img && S.editable));
        [D.zoom, D.zin, D.zout, D.reset, D.bri, D.con, D.q].forEach(function (i) { i.disabled = !on; });
        Array.prototype.forEach.call(D.chips.children, function (b) { b.disabled = !on; b.setAttribute('aria-pressed', b.getAttribute('data-f') === S.f ? 'true' : 'false'); });
        D.file.disabled = !!S.busy; D.pick.classList.toggle('is-off', !!S.busy);
        D.empty.hidden = !!S.img; txt(D.empty, T.empty);
        txt(D.hint, !S.img ? '' : (S.editable ? T.drag : T.viewOnly));
        D.hint.hidden = !S.img;
        D.save.disabled = !(on && (S.isNew || S.dirty));
        D.zoom.value = S.z;
        D.root.querySelector('[data-v="bri"]').textContent = Math.round((S.bri - 1) * 100);
        D.root.querySelector('[data-v="con"]').textContent = Math.round((S.con - 1) * 100);
        D.root.querySelector('[data-v="q"]').textContent = Math.round(parseFloat(D.q.value) * 100) + '%';
    }
    function changed() { S.dirty = true; draw(); sync(); }
    function show(im, editable, isNew) {
        S.img = im; S.editable = editable; S.isNew = isNew; S.dirty = false;
        S.z = 1; S.f = 'none'; S.bri = 1; S.con = 1; D.bri.value = D.con.value = '1';
        S.W = 0; fitFrame();
        var w = im.naturalWidth, h = im.naturalHeight, small = w < S.o.recW || h < S.o.recH;
        D.warn.hidden = !small;
        if (small) { txt(D.warn, T.small.replace('%1$s', w + ' × ' + h).replace('%2$s', S.o.recW + ' × ' + S.o.recH)); }
        thumbs(); sync();
    }
    function loadImg(src) {
        return new Promise(function (ok, no) { var im = new Image(); im.onload = function () { ok(im); }; im.onerror = function () { no(new Error(T.badImage)); }; im.src = src; });
    }
    function sameOrigin(u) {
        try {
            var x = new URL(u, location.href);
            if (x.protocol === 'data:' || x.protocol === 'blob:') { return x.href; }
            if (x.hostname !== location.hostname) { return null; }
            x.protocol = location.protocol;   // BuddyPress can hand back http:// URLs on the https site
            return x.href;
        } catch (e) { return null; }
    }
    function loadCurrent(src) {
        var my = ++token;
        if (!src) { return; }
        // Same-origin bytes -> blob URL keep the canvas exportable, so the current image can be repositioned and saved.
        var local = sameOrigin(src);
        (local ? fetch(local, { credentials: 'same-origin', cache: 'no-cache' }).then(function (r) {
            if (!r.ok) { throw new Error('http ' + r.status); }
            return r.blob();
        }).then(function (b) { return loadImg(URL.createObjectURL(b)); }) : Promise.reject(new Error('cross-origin')))
            .then(function (im) { if (S && my === token) { show(im, true, false); } })
            .catch(function () {
                loadImg(src).then(function (im) { if (S && my === token) { show(im, false, false); } }).catch(function () {});
            });
    }
    function err(m) { D.err.hidden = !m; txt(D.err, m || ''); }

    function zoomTo(nz, px, py) {
        if (!S.img || !S.editable) { return; }
        nz = Math.min(5, Math.max(1, nz));
        if (px == null) { px = S.W / 2; py = S.H / 2; }
        S.cx = px - (px - S.cx) * nz / S.z; S.cy = py - (py - S.cy) * nz / S.z; S.z = nz;
        clamp(); changed();
    }

    function wire() {
        var ptrs = {}, last = null, pinch = 0;
        function pt(e) { var r = D.frame.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
        function dist() { var k = Object.keys(ptrs); return k.length < 2 ? 0 : Math.hypot(ptrs[k[0]].x - ptrs[k[1]].x, ptrs[k[0]].y - ptrs[k[1]].y); }
        D.frame.addEventListener('pointerdown', function (e) {
            if (!S || !S.img || !S.editable || S.busy) { return; }
            e.preventDefault();
            D.frame.setPointerCapture(e.pointerId);
            ptrs[e.pointerId] = pt(e); last = pt(e); pinch = dist();
            D.frame.classList.add('is-drag');
        });
        D.frame.addEventListener('pointermove', function (e) {
            if (!ptrs[e.pointerId]) { return; }
            ptrs[e.pointerId] = pt(e);
            if (Object.keys(ptrs).length > 1) { var d = dist(); if (pinch) { zoomTo(S.z * d / pinch); } pinch = d; return; }
            var p = pt(e), bx = S.cx, by = S.cy;
            S.cx += p.x - last.x; S.cy += p.y - last.y; last = p; clamp();
            if (S.cx !== bx || S.cy !== by) { changed(); }
        });
        function up(e) {
            delete ptrs[e.pointerId]; pinch = dist();
            var k = Object.keys(ptrs); last = k.length ? ptrs[k[0]] : null;
            if (!k.length) { D.frame.classList.remove('is-drag'); }
        }
        D.frame.addEventListener('pointerup', up);
        D.frame.addEventListener('pointercancel', up);
        D.frame.addEventListener('wheel', function (e) {
            if (!S || !S.img || !S.editable) { return; }
            e.preventDefault();
            var p = pt(e); zoomTo(S.z * Math.exp(-e.deltaY * 0.0015), p.x, p.y);
        }, { passive: false });
        D.frame.addEventListener('keydown', function (e) {
            if (!S || !S.img || !S.editable) { return; }
            var m = { ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10] }[e.key];
            if (m) { e.preventDefault(); S.cx += m[0]; S.cy += m[1]; clamp(); changed(); return; }
            if (e.key === '+' || e.key === '=') { e.preventDefault(); zoomTo(S.z * 1.1); }
            if (e.key === '-') { e.preventDefault(); zoomTo(S.z / 1.1); }
        });
        D.zoom.addEventListener('input', function () { zoomTo(parseFloat(D.zoom.value) || 1); });
        D.zin.addEventListener('click', function () { zoomTo(S.z * 1.2); });
        D.zout.addEventListener('click', function () { zoomTo(S.z / 1.2); });
        D.reset.addEventListener('click', function () {
            if (!S.img) { return; }
            S.z = 1; S.cx = S.W / 2; S.cy = S.H / 2; S.f = 'none'; S.bri = S.con = 1; D.bri.value = D.con.value = '1';
            clamp(); S.dirty = S.isNew ? S.dirty : false; draw(); sync();
        });
        D.chips.addEventListener('click', function (e) {
            var b = e.target.closest('[data-f]'); if (!b || b.disabled) { return; }
            S.f = b.getAttribute('data-f'); changed();
        });
        D.bri.addEventListener('input', function () { S.bri = parseFloat(D.bri.value) || 1; changed(); });
        D.con.addEventListener('input', function () { S.con = parseFloat(D.con.value) || 1; changed(); });
        D.q.addEventListener('input', function () { if (S.img && S.editable) { S.dirty = true; } sync(); });
        D.file.addEventListener('change', function () {
            var f = D.file.files && D.file.files[0];
            D.file.value = '';
            err('');
            if (!f) { return; }
            if (f.size > S.o.maxBytes) { err(T.tooBig.replace('%s', Math.round(S.o.maxBytes / 1048576))); return; }
            token++;
            var u = URL.createObjectURL(f);
            loadImg(u).then(function (im) { show(im, true, true); }, function (e2) { err(e2.message); });
        });
        D.x.addEventListener('click', function () { close(false); });
        D.cancel.addEventListener('click', function () { close(false); });
        D.root.addEventListener('mousedown', function (e) { if (e.target === D.root) { close(false); } });
        document.addEventListener('keydown', function (e) {
            if (!S || D.root.hidden) { return; }
            if (e.key === 'Escape') { e.preventDefault(); close(false); return; }
            if (e.key === 'Tab') {   // keep focus inside the dialog
                var f = Array.prototype.filter.call(D.box.querySelectorAll('button,input,[tabindex="0"]'), function (n) { return !n.disabled && n.offsetParent !== null; });
                if (!f.length) { return; }
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
            }
        });
        window.addEventListener('resize', function () { if (S && !D.root.hidden) { fitFrame(); } });
        D.save.addEventListener('click', function () {
            if (!S || !S.img || !S.editable || S.busy) { return; }
            err('');
            var o = S.o, out = document.createElement('canvas'), k = o.outW / S.W;
            out.width = o.outW; out.height = o.outH;
            var x = out.getContext('2d'), sw = S.img.naturalWidth * S.base * S.z, sh = S.img.naturalHeight * S.base * S.z;
            x.imageSmoothingQuality = 'high';
            x.fillStyle = '#0b0e14'; x.fillRect(0, 0, o.outW, o.outH);
            if (D.canFilter) { x.filter = fx(); }
            x.drawImage(S.img, (S.cx - sw / 2) * k, (S.cy - sh / 2) * k, sw * k, sh * k);
            S.busy = true; D.busy.hidden = false; txt(D.save, T.saving); sync();
            Promise.resolve().then(function () { return o.save(out, parseFloat(D.q.value) || 0.9); }).then(function () {
                S.busy = false; close(true);
            }).catch(function (e2) {
                S.busy = false;
                err(e2 && e2.message && e2.message !== 'save_failed' ? e2.message : T.failed);
            }).then(function () {
                D.busy.hidden = true; txt(D.save, T.save); if (S) { sync(); }
            });
        });
    }

    function close(saved) {
        if (!S || S.busy) { return; }
        var s = S;
        token++;
        D.root.hidden = true;
        document.documentElement.classList.remove('gme-open');
        if (s.extraHome && s.o.extra) { s.extraHome.parentNode.insertBefore(s.o.extra, s.extraHome); s.extraHome.remove(); }
        S = null;
        try { if (s.opener && s.opener.focus) { s.opener.focus(); } } catch (e) {}
        s.resolve(!!saved);
    }

    function open(o) {
        if (!D) { build(); }
        if (S) { close(false); }
        o = o || {};
        o.outW = o.outW || 600; o.outH = o.outH || 600;
        o.recW = o.recW || o.outW; o.recH = o.recH || o.outH;
        o.maxBytes = o.maxBytes || 5 * 1048576;
        return new Promise(function (resolve) {
            S = { o: o, img: null, editable: false, isNew: false, dirty: false, W: 0, H: 0, base: 1, z: 1, cx: 0, cy: 0,
                  f: 'none', bri: 1, con: 1, resolve: resolve, opener: document.activeElement, busy: false };
            D.root.classList.toggle('gme--round', o.kind === 'avatar');
            D.root.classList.toggle('gme--cover', o.kind === 'cover');
            txt(D.title, o.title || ''); txt(D.rec, o.rec || ''); D.rec.hidden = !o.rec;
            D.warn.hidden = true; err(''); D.q.value = '0.9';
            D.extra.innerHTML = '';
            if (o.extra) {
                S.extraHome = document.createComment('gme-extra');
                o.extra.parentNode && o.extra.parentNode.insertBefore(S.extraHome, o.extra);
                if (!o.extra.parentNode || !S.extraHome.parentNode) { S.extraHome = null; }
                D.extra.appendChild(o.extra);
            }
            D.extra.hidden = !o.extra;
            D.root.hidden = false;
            document.documentElement.classList.add('gme-open');
            fitFrame(); sync();
            loadCurrent(o.current);
            setTimeout(function () { try { D.pick.querySelector('input').focus({ preventScroll: true }); } catch (e) {} }, 30);
        });
    }

    window.gdcMediaEditor = { open: open, isOpen: function () { return !!S; } };
})();
