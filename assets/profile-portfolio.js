/**
 * Overview › Portfolio (gend-society inc/profile-portfolio-mosaic.php): filters, photo zoom, and the owner's
 * Add new popups — type cards, drag-and-drop upload dashboards, the Link form, and the blog post dashboard with the block editor.
 */
(function () {
    'use strict';

    function boot() {
        var root = document.querySelector('[data-gs-pf]');
        if (!root || root.dataset.wired) return;
        root.dataset.wired = '1';
        var ajax = root.getAttribute('data-ajax');
        var nonce = root.getAttribute('data-nonce');
        var status = root.querySelector('[data-gs-pf-status]');
        var mosaic = root.querySelector('[data-gs-pf-mosaic]');
        var empty = root.querySelector('[data-gs-pf-empty]');
        var types = {};
        try { types = JSON.parse(root.getAttribute('data-types') || '{}') || {}; } catch (e) { types = {}; }
        var current = 'all';
        var changed = false;   // something was added — refresh counts when the popups close
        var ws = parseInt(root.getAttribute('data-ws') || '0', 10) || 0;
        var studioItems = {};
        try { studioItems = JSON.parse(root.getAttribute('data-studio-items') || '{}') || {}; } catch (e) { studioItems = {}; }

        // Popups live on <body> so profile layout styles can't clip them.
        root.querySelectorAll('.gs-pf-modal').forEach(function (m) { document.body.appendChild(m); });
        function modal(name) { return document.querySelector('.gs-pf-modal[data-gs-pf-modal="' + name + '"]'); }
        function closeAll() {
            document.querySelectorAll('.gs-pf-modal').forEach(function (m) { m.hidden = true; });
            document.body.classList.remove('gs-pf-modal-open');
            var stage = document.querySelector('[data-gs-pf-editor-stage]');
            if (stage) {
                if (!stage.hidden) { location.hash = 'media'; location.reload(); return; }   // pick up the saved post
            }
        }
        function open(name) {
            document.querySelectorAll('.gs-pf-modal').forEach(function (m) { m.hidden = true; });
            var m = modal(name);
            if (!m) return;
            if (SIDE_KIND[name]) popSide(name, SIDE_KIND[name]);
            m.hidden = false;
            document.body.classList.add('gs-pf-modal-open');
        }

        function say(text, isError) { status.textContent = text || ''; status.classList.toggle('is-error', !!isError); }
        function post(fd) {
            return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); }).catch(function () { return null; });
        }

        // ── Filters ──────────────────────────────────────────────────────
        function setFilter(f) {
            current = f;
            root.querySelectorAll('[data-gs-pf-filter]').forEach(function (b) {
                var on = b.getAttribute('data-gs-pf-filter') === f;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            var pane = (f === 'post' || f === 'playlist') ? f : 'mosaic';
            root.querySelectorAll('[data-gs-pf-pane]').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-gs-pf-pane') === pane); });
            if (pane === 'mosaic') {
                var shown = 0;
                mosaic.querySelectorAll('.gs-pf-tile').forEach(function (t) {
                    var hit = f === 'all' || t.getAttribute('data-kind') === f;
                    t.hidden = !hit;
                    if (hit) shown++;
                });
                empty.hidden = shown > 0;
            }
            paintAddbar(f);
            try { document.dispatchEvent(new CustomEvent('gs:pf-filter', { detail: { filter: f } })); } catch (e) {}
        }

        // ── Add new (top of the list) + Projects menu, per filter (owner 2026-11-26) ──
        var ADD = {
            all: ['Add new', 'Photos, videos, audio, slides, characters, files, links, blog posts and playlists'],
            image: ['Add photos', 'Upload pictures, or make one in the Image Studio'],
            video: ['Add videos', 'Upload a clip, or make a film in the Video Studio'],
            audio: ['Add audio', 'Upload tracks, or make a voice-over in the Audio Studio'],
            slides: ['New slide deck', 'Build a presentation in the Design Studio'],
            characters: ['New character', 'Design a character with a look, a personality and a voice'],
            file: ['Add files', 'Decks, case studies and documents people can open'],
            link: ['Add a link', 'A live site, a case study or an article'],
            post: ['Write a blog post', 'The full block editor with categories, a featured image and SEO'],
            playlist: ['New playlist', 'Curate videos, tracks and posts into a collection']
        };
        var STUDIO_KIND = { image: 'image', video: 'video', audio: 'audio', slides: 'slides', characters: 'characters' };
        var addbar = root.querySelector('[data-gs-pf-addbar]');
        var proj = root.querySelector('[data-gs-pf-proj]');
        var projSel = root.querySelector('[data-gs-pf-proj-select]');
        var projReq = 0;
        function paintAddbar(f) {
            if (!addbar) return;
            var t = ADD[f] || ADD.all;
            addbar.className = 'gs-pf-addbar gs-pf-type--' + f;
            addbar.querySelector('[data-gs-pf-addnew-title]').textContent = t[0];
            addbar.querySelector('[data-gs-pf-addnew-text]').textContent = t[1];
            fillProjects(f);
        }
        // Image / video / audio projects are saved by the Studio in this browser (IndexedDB gend-studio-projects).
        function idbProjects(kind) {
            return new Promise(function (resolve) {
                if (!ws || !window.indexedDB) { resolve([]); return; }
                var req;
                try { req = indexedDB.open('gend-studio-projects'); } catch (e) { resolve([]); return; }
                req.onupgradeneeded = function () { try { req.transaction.abort(); } catch (e) {} resolve([]); };   // the Studio creates the store
                req.onerror = function () { resolve([]); };
                req.onsuccess = function () {
                    var d = req.result;
                    try {
                        if (!d.objectStoreNames.contains('projects')) { d.close(); resolve([]); return; }
                        var q = d.transaction('projects', 'readonly').objectStore('projects').index('groupId').getAll(ws);
                        q.onsuccess = function () {
                            d.close();
                            resolve((q.result || []).filter(function (p) { return (p.kind || 'video') === kind; })
                                .sort(function (a, b) { return (b.updatedAt || 0) - (a.updatedAt || 0); })
                                .map(function (p) { return { id: p.id, title: p.name || 'Untitled project' }; }));
                        };
                        q.onerror = function () { d.close(); resolve([]); };
                    } catch (e) { try { d.close(); } catch (x) {} resolve([]); }
                };
            });
        }
        function fillProjects(f) {
            if (!proj || !projSel) return;
            var kind = STUDIO_KIND[f];
            if (!kind) { proj.hidden = true; return; }
            var my = ++projReq;
            var get = (kind === 'slides' || kind === 'characters') ? Promise.resolve(studioItems[kind] || []) : idbProjects(kind);
            get.then(function (list) {
                if (my !== projReq) return;
                projSel.innerHTML = '';
                var first = document.createElement('option');
                first.value = '';
                first.textContent = list.length ? projSel.getAttribute('data-pick') : projSel.getAttribute('data-empty');
                projSel.appendChild(first);
                list.forEach(function (it) { var o = document.createElement('option'); o.value = it.id; o.textContent = it.title || it.id; projSel.appendChild(o); });
                projSel.disabled = !list.length;
                proj.hidden = false;
            });
        }
        if (projSel) projSel.addEventListener('change', function () {
            var kind = STUDIO_KIND[current], id = projSel.value;
            if (!kind || !id) return;
            var title = projSel.options[projSel.selectedIndex] ? projSel.options[projSel.selectedIndex].textContent : '';
            projSel.value = '';
            openStudio(kind, { kind: kind, id: id, title: title });
        });
        // The Design Studio of the chat widget, on the member's Personal workspace; `pending` = a project to open in it
        // (taken by that Studio screen on open: window.__gendStudioPendingProject, gend-media-studio.js).
        function openStudio(kind, pending) {
            closeAll();
            window.__gendStudioPendingProject = pending || null;
            var x = ws ? { groupId: ws } : {};
            if (typeof window.gendOpenStudio === 'function') window.gendOpenStudio(kind, x);
            else window.__gendOpenStudioQueue = { kind: kind, extra: x };
        }
        function addNew() {
            var f = current;
            if (f === 'all') { open('addnew'); return; }
            if (types[f]) { openMedia(f); return; }
            if (f === 'link') { openLink(); return; }
            if (f === 'post') { open('post'); return; }
            if (f === 'slides' || f === 'characters') { openStudio(f, null); return; }
            if (f === 'playlist') { var nb = root.querySelector('[data-gs-pf-pane="playlist"] [data-action="new-playlist"]'); if (nb) nb.click(); }
        }

        // ── Show / hide on the profile ──
        function setVis(btn, on) {
            btn.classList.toggle('is-on', on);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            var sp = btn.querySelector('span'); if (sp) sp.textContent = sp.getAttribute(on ? 'data-on' : 'data-off');
            btn.title = on ? 'Visitors can see this. Click to hide it from your profile.' : 'Only you can see this. Click to show it on your profile.';
            var tile = btn.closest('.gs-pf-tile'); if (tile) tile.classList.toggle('is-hidden', !on);
        }
        function toggleVis(btn) {
            if (btn.dataset.busy) return;
            var on = !btn.classList.contains('is-on');
            btn.dataset.busy = '1';
            setVis(btn, on);
            var fd = new FormData();
            fd.append('action', 'gend_society_portfolio_visibility');
            fd.append('nonce', nonce);
            fd.append('key', btn.getAttribute('data-gs-pf-vis'));
            fd.append('show', on ? '1' : '0');
            post(fd).then(function (j) {
                delete btn.dataset.busy;
                if (j && j.success) { say(on ? 'Shown on your profile.' : 'Hidden from visitors.'); return; }
                setVis(btn, !on);
                say((j && j.data && j.data.message) || 'Couldn\u2019t change that.', true);
            });
        }

        // ── Sidebar (Studio CTA + storage) in the Add new popups too ──
        var SIDE_KIND = { addnew: 'all', link: 'all', post: 'all' };
        function popSide(name, kind) {
            var m = modal(name);
            var box = m && m.querySelector('.gs-pf-modal__box');
            var src = document.querySelector('.gs-pf .gs-mm-side');
            if (!box || !src) return;
            var side = box.querySelector(':scope > .gs-pf-popside');
            if (!side) {
                var main = document.createElement('div');
                main.className = 'gs-pf-popmain';
                Array.prototype.slice.call(box.children).forEach(function (c) { if (!c.classList.contains('gs-pf-modal__x')) main.appendChild(c); });
                side = document.createElement('aside');
                side.className = 'gs-pf-popside';
                box.appendChild(main);
                box.appendChild(side);
            }
            box.classList.add('has-side');   // openMedia() resets the box's classes
            side.innerHTML = '';
            Array.prototype.forEach.call(src.children, function (c) { side.appendChild(c.cloneNode(true)); });
            var cta = side.querySelector('.gs-mm-cta');
            if (cta && typeof window.gsMmSetCta === 'function') window.gsMmSetCta(cta, kind || 'all');
        }

        // Filter chip counts follow the mosaic (posts and playlists keep their server counts).
        function recount() {
            var total = 0;
            root.querySelectorAll('[data-gs-pf-filter]').forEach(function (b) {
                var k = b.getAttribute('data-gs-pf-filter');
                if (k === 'all' || k === 'post' || k === 'playlist') return;
                var n = mosaic.querySelectorAll('.gs-pf-tile[data-kind="' + k + '"]').length;
                setChip(b, n);
            });
            total = mosaic.querySelectorAll('.gs-pf-tile').length;
            var all = root.querySelector('[data-gs-pf-filter="all"]');
            if (all) setChip(all, total);
        }
        function setChip(b, n) {
            var c = b.querySelector('[data-gs-pf-n]');
            if (!n) { if (c) c.remove(); return; }
            if (!c) { c = document.createElement('span'); c.setAttribute('data-gs-pf-n', ''); b.appendChild(document.createTextNode(' ')); b.appendChild(c); }
            c.textContent = n;
        }

        function addTile(html, kind) {
            if (!html) return null;
            var tmp = document.createElement('div');
            tmp.innerHTML = html;
            var tile = tmp.firstElementChild;
            if (!tile) return null;
            mosaic.insertBefore(tile, mosaic.firstChild);
            setFilter(current === 'all' ? 'all' : kind);
            recount();
            return tile;
        }

        // ── Clicks (profile + popups) ────────────────────────────────────
        document.addEventListener('click', function (e) {
            var fb = e.target.closest('[data-gs-pf-filter]');
            if (fb && root.contains(fb)) { setFilter(fb.getAttribute('data-gs-pf-filter')); return; }

            var z = e.target.closest('[data-gs-pf-zoom]');
            if (z) {
                var box = root.querySelector('[data-gs-pf-zoom-box]');
                box.querySelector('img').src = z.getAttribute('data-gs-pf-zoom');
                box.hidden = false;
                return;
            }
            if (e.target.closest('[data-gs-pf-zoom-box]')) { root.querySelector('[data-gs-pf-zoom-box]').hidden = true; return; }

            if (e.target.closest('[data-gs-pf-addnew]') && root.contains(e.target)) { addNew(); return; }
            var vb = e.target.closest('[data-gs-pf-vis]');
            if (vb && root.contains(vb)) { e.preventDefault(); toggleVis(vb); return; }
            var st = e.target.closest('[data-gs-pf-studio]');
            if (st && root.contains(st)) {
                var sk = st.getAttribute('data-gs-pf-studio');
                openStudio(sk, { kind: sk, id: st.getAttribute('data-gs-pf-project'), title: st.getAttribute('data-gs-pf-project-title') || '' });
                return;
            }
            // The Studio CTA (sidebar or a popup's) opens over everything: close the popups first.
            if (e.target.closest('[data-gs-mm-studio]') && document.body.classList.contains('gs-pf-modal-open')) closeAll();

            var op = e.target.closest('[data-gs-pf-open]');
            if (op) {
                var what = op.getAttribute('data-gs-pf-open');
                if (what.indexOf('studio:') === 0) { openStudio(what.slice(7), null); return; }
                if (what === 'addnew' || what === 'post') { open(what); return; }
                if (what === 'link') { openLink(); return; }
                if (what === 'playlist') {
                    closeAll();
                    setFilter('playlist');
                    var nb = root.querySelector('[data-gs-pf-pane="playlist"] [data-action="new-playlist"]');
                    if (nb) nb.click();
                    return;
                }
                if (what.indexOf('media:') === 0) { openMedia(what.slice(6)); return; }
            }
            if (e.target.closest('[data-gs-pf-close]') || (e.target.classList && e.target.classList.contains('gs-pf-modal'))) { closeAll(); return; }

            var ed = e.target.closest('[data-gs-pf-editor]');
            if (ed) { openEditor(parseInt(ed.getAttribute('data-gs-pf-editor'), 10) || 0, ed); return; }
            if (e.target.closest('[data-gs-pf-editor-close]')) { location.hash = 'media'; location.reload(); return; }

            var rm = e.target.closest('[data-gs-pf-remove]');
            if (rm && root.contains(rm)) {
                if (!rm.dataset.armed) { rm.dataset.armed = '1'; rm.textContent = 'Remove?'; setTimeout(function () { delete rm.dataset.armed; rm.innerHTML = '&times;'; }, 3000); return; }
                var fd = new FormData();
                fd.append('action', rm.getAttribute('data-gs-pf-remove-kind') === 'link' ? 'gend_society_portfolio_link_remove' : 'gend_society_portfolio_remove');
                fd.append('nonce', nonce);
                fd.append('id', rm.getAttribute('data-gs-pf-remove'));
                post(fd).then(function (j) {
                    if (j && j.success) { rm.closest('.gs-pf-tile').remove(); setFilter(current); recount(); say('Removed.'); }
                    else say((j && j.data && j.data.message) || 'Couldn’t remove that.', true);
                });
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            var z = root.querySelector('[data-gs-pf-zoom-box]'); if (z) z.hidden = true;
            var stage = document.querySelector('[data-gs-pf-editor-stage]');
            if (stage) { if (!stage.hidden) return; }   // Escape belongs to the editor while it's open
            closeAll();
        });

        // ── Media upload dashboard (photo / video / audio / file) ────────
        var mediaType = null, sessionCount = 0;
        var dash = document.querySelector('[data-gs-pf-media-dash]');
        function iconFor(kind) {
            var card = document.querySelector('.gs-pf-type--' + kind + ' .gs-pf-type__icon');
            return card ? card.innerHTML : '';
        }
        function openMedia(kind) {
            var t = types[kind];
            if (!t || !dash) return;
            mediaType = kind;
            sessionCount = 0;
            dash.className = 'gs-pf-modal__box gs-pf-modal__box--wide gs-pf-dash gs-pf-dash--' + kind;
            dash.querySelector('[data-gs-pf-media-icon]').innerHTML = iconFor(kind);
            dash.querySelector('[data-gs-pf-media-icon]').className = 'gs-pf-dash__icon gs-pf-type--' + kind;
            dash.querySelector('[data-gs-pf-drop-icon]').innerHTML = iconFor(kind);
            dash.querySelector('[data-gs-pf-media-title]').textContent = 'Add ' + t.plural.toLowerCase();
            dash.querySelector('[data-gs-pf-media-blurb]').textContent = t.blurb;
            dash.querySelector('[data-gs-pf-media-count]').textContent = mosaic.querySelectorAll('.gs-pf-tile[data-kind="' + kind + '"]').length;
            dash.querySelector('[data-gs-pf-media-session]').textContent = '0';
            dash.querySelector('[data-gs-pf-media-rules]').textContent = t.formats + ' · up to ' + t.max + ' MB each · add several at once';
            dash.querySelector('[data-gs-pf-files]').setAttribute('accept', t.accept);
            dash.querySelector('[data-gs-pf-queue]').innerHTML = '';
            renderRecent(kind);
            popSide('media', kind === 'file' ? 'all' : kind);
            open('media');
        }
        function renderRecent(kind) {
            var grid = dash.querySelector('[data-gs-pf-recent]');
            grid.innerHTML = '';
            var tiles = mosaic.querySelectorAll('.gs-pf-tile[data-kind="' + kind + '"]');
            if (!tiles.length) { grid.innerHTML = '<p class="gs-pf-recent__none">Nothing yet — your first upload lands here.</p>'; return; }
            Array.prototype.slice.call(tiles, 0, 8).forEach(function (t) {
                var c = t.cloneNode(true);
                c.hidden = false;
                var x = c.querySelector('.gs-pf-remove'); if (x) x.remove();
                grid.appendChild(c);
            });
        }
        function fmtSize(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
        function uploadOne(file, row) {
            return new Promise(function (resolve) {
                var t = types[mediaType];
                if (file.size > t.max * 1048576) { row.classList.add('is-error'); row.querySelector('em').textContent = 'Larger than ' + t.max + ' MB'; resolve(); return; }
                var fd = new FormData();
                fd.append('action', 'gend_society_portfolio_upload');
                fd.append('nonce', nonce);
                fd.append('type', mediaType);
                fd.append('file', file);
                var xhr = new XMLHttpRequest();
                xhr.open('POST', ajax);
                xhr.withCredentials = true;
                xhr.upload.onprogress = function (ev) {
                    if (!ev.lengthComputable) return;
                    var pct = Math.round(ev.loaded / ev.total * 100);
                    row.querySelector('i').style.width = pct + '%';
                    row.querySelector('em').textContent = pct < 100 ? pct + '%' : 'Processing…';
                };
                xhr.onload = function () {
                    var j = null; try { j = JSON.parse(xhr.responseText); } catch (err) { j = null; }
                    if (j && j.success) {
                        row.classList.add('is-done');
                        row.querySelector('i').style.width = '100%';
                        row.querySelector('em').textContent = 'Added';
                        addTile(j.data.html, j.data.kind);
                        sessionCount++;
                        changed = true;
                        dash.querySelector('[data-gs-pf-media-session]').textContent = sessionCount;
                        dash.querySelector('[data-gs-pf-media-count]').textContent = mosaic.querySelectorAll('.gs-pf-tile[data-kind="' + mediaType + '"]').length;
                        renderRecent(mediaType);
                    } else {
                        row.classList.add('is-error');
                        row.querySelector('em').textContent = (j && j.data && j.data.message) || 'Upload failed';
                    }
                    resolve();
                };
                xhr.onerror = function () { row.classList.add('is-error'); row.querySelector('em').textContent = 'Network error'; resolve(); };
                xhr.send(fd);
            });
        }
        function queueFiles(list) {
            if (!list || !list.length || !mediaType) return;
            var q = dash.querySelector('[data-gs-pf-queue]');
            var jobs = [];
            Array.prototype.forEach.call(list, function (f) {
                var li = document.createElement('li');
                li.innerHTML = '<span class="gs-pf-queue__name"></span><span class="gs-pf-queue__size"></span><span class="gs-pf-queue__bar"><i></i></span><em>Waiting…</em>';
                li.querySelector('.gs-pf-queue__name').textContent = f.name;
                li.querySelector('.gs-pf-queue__size').textContent = fmtSize(f.size);
                q.appendChild(li);
                jobs.push([f, li]);
            });
            // one at a time so large uploads don't compete
            jobs.reduce(function (chain, job) { return chain.then(function () { return uploadOne(job[0], job[1]); }); }, Promise.resolve());
        }
        if (dash) {
            var drop = dash.querySelector('[data-gs-pf-drop]');
            var input = dash.querySelector('[data-gs-pf-files]');
            input.addEventListener('change', function () { queueFiles(input.files); input.value = ''; });
            ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
            ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
            drop.addEventListener('drop', function (e) { if (e.dataTransfer) queueFiles(e.dataTransfer.files); });
        }

        // ── Links ─────────────────────────────────────────────────────────
        var linkForm = document.querySelector('[data-gs-pf-linkform]');
        function openLink() {
            if (!linkForm) return;
            linkForm.reset();
            linkForm.querySelector('[data-gs-pf-link-msg]').textContent = '';
            open('link');
            setTimeout(function () { var u = linkForm.querySelector('[name="url"]'); if (u) u.focus(); }, 60);
        }
        if (linkForm) {
            linkForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var msg = linkForm.querySelector('[data-gs-pf-link-msg]');
                var btn = linkForm.querySelector('[type="submit"]');
                function fld(n) { return linkForm.querySelector('[name="' + n + '"]'); }
                var url = fld('url').value.trim();
                if (url && !/^https?:\/\//i.test(url)) { url = 'https://' + url; fld('url').value = url; }
                var fd = new FormData();
                fd.append('action', 'gend_society_portfolio_link_add');
                fd.append('nonce', nonce);
                fd.append('url', url);
                fd.append('title', fld('title').value);
                fd.append('desc', fld('desc').value);
                btn.disabled = true;
                msg.classList.remove('is-error');
                msg.textContent = 'Adding…';
                post(fd).then(function (j) {
                    btn.disabled = false;
                    if (j && j.success) {
                        addTile(j.data.html, 'link');
                        changed = true;
                        var n = document.querySelector('[data-gs-pf-link-count]'); if (n) n.textContent = j.data.count;
                        linkForm.reset();
                        msg.textContent = 'Added to your portfolio. Add another, or close this window.';
                    } else {
                        msg.classList.add('is-error');
                        msg.textContent = (j && j.data && j.data.message) || 'Couldn’t add that link.';
                    }
                });
            });
        }

        // ── Blog posts: block editor inside the popup ────────────────────
        function openEditor(postId, btn) {
            var fd = new FormData();
            fd.append('action', 'gend_society_portfolio_editor');
            fd.append('nonce', nonce);
            fd.append('post_id', postId);
            if (btn) btn.disabled = true;
            post(fd).then(function (j) {
                if (btn) btn.disabled = false;
                if (!j || !j.success) { say((j && j.data && j.data.message) || 'Couldn’t open the editor.', true); return; }
                var m = modal('post');
                m.querySelector('[data-gs-pf-post-dash]').hidden = true;
                var stage = m.querySelector('[data-gs-pf-editor-stage]');
                stage.hidden = false;
                m.classList.add('is-editing');
                stage.querySelector('[data-gs-pf-editor-frame]').src = j.data.url;
            });
        }

        paintAddbar(current);

        // Old #posts / #playlists links (those were Overview tabs) open Portfolio on the matching filter.
        var legacy = { '#posts': 'post', '#playlists': 'playlist' }[location.hash];
        if (legacy || location.hash === '#media') {
            var tab = document.querySelector('.gs-overview-tab[data-gs-ov-tab="media"]');
            if (tab) tab.click();
            if (legacy) { if (root.querySelector('[data-gs-pf-filter="' + legacy + '"]')) setFilter(legacy); }
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
}());
