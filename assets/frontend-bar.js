/* GenD Society — Frontend Bar Script v1.1.0 */
(function () {
    'use strict';

    var sidebar = document.querySelector('.gs-front-sidebar');
    if (!sidebar) { return; }

    var toggle = document.getElementById('gs-float-menu');
    var hideTimer = null;
    var HIDE_DELAY = 350;

    function reveal() {
        if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
        sidebar.classList.add('gs-revealed');
        sidebar.setAttribute('aria-hidden', 'false');
        if (toggle) { toggle.setAttribute('aria-expanded', 'true'); }
    }
    function hide() {
        sidebar.classList.remove('gs-revealed');
        sidebar.setAttribute('aria-hidden', 'true');
        if (toggle) { toggle.setAttribute('aria-expanded', 'false'); }
    }
    function scheduleHide() {
        // Keep the menu open while the member is typing in the group picker.
        if (document.activeElement && document.activeElement.classList && document.activeElement.classList.contains('gs-group-pick__input')) { return; }
        if (hideTimer) { clearTimeout(hideTimer); }
        hideTimer = setTimeout(hide, HIDE_DELAY);
    }
    function cancelHide() {
        if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
    }
    // True when a mouseleave is heading into the menu itself (see the notifications list / flyout handlers).
    function intoMenu(e) { return !!(e && e.relatedTarget && sidebar.contains(e.relatedTarget)); }

    // The menu drops down OVER the toggle (2026-12-06), so it carries its own close X in the toggle's spot.
    // Clicking where the toggle was closes the menu, as the toggle's X did before.
    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'gs-sidebar-close';
    closeBtn.setAttribute('aria-label', (toggle && toggle.getAttribute('data-close-label')) || 'Close menu');
    closeBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
    sidebar.insertBefore(closeBtn, sidebar.firstChild);
    // After the X closes the menu the pointer is resting on the toggle: don't let the next tiny mouse move
    // re-open it by hover. Hover works again once the pointer has left the toggle.
    var hoverHold = false;
    closeBtn.addEventListener('click', function (e) {
        e.preventDefault();
        hoverHold = true;
        cancelHide();
        hide();
        // Keyboard close: hand focus back to the toggle.
        if (e.detail === 0 && toggle) { toggle.focus(); }
    });
    document.addEventListener('pointermove', function (e) {
        if (hoverHold && !(toggle && toggle.contains(e.target))) { hoverHold = false; }
    }, { passive: true });

    if (toggle) {
        // Click toggles (primary interaction, also covers touch devices)
        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            if (sidebar.classList.contains('gs-revealed')) { hide(); }
            else {
                reveal();
                // Keyboard open: the toggle is now under the menu, so move focus to the menu's close X.
                if (e.detail === 0) { closeBtn.focus(); }
            }
        });
        // Hover-intent reveal for a real mouse only. A tap also fires a compat mouseenter just before its click,
        // which used to open the menu and then the click closed it again on phones (2026-11-09).
        toggle.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse' && !hoverHold) { reveal(); } });
        toggle.addEventListener('pointerleave', function (e) {
            if (e.pointerType !== 'mouse') { return; }
            hoverHold = false;
            scheduleHide();
        });
    }
    sidebar.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') { cancelHide(); } });
    sidebar.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') { scheduleHide(); } });

    // Click outside the sidebar (and not on the toggle) closes it
    document.addEventListener('click', function (e) {
        if (!sidebar.classList.contains('gs-revealed')) { return; }
        if (sidebar.contains(e.target)) { return; }
        if (toggle && toggle.contains(e.target)) { return; }
        hide();
    });
    // Esc closes
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar.classList.contains('gs-revealed')) { hide(); }
    });

    // ---- Submenus ----------------------------------------------
    // Desktop (hover + wide screen): flyout beside the menu, moved to <body> so the sidebar's overflow doesn't clip it.
    // Touch or narrow screens: there is no room beside the menu and no hover, so the submenu folds open INSIDE the
    // menu (accordion) and tapping the parent row toggles it instead of following the link (2026-11-09).
    var inlineMq = window.matchMedia ? window.matchMedia('(hover: none), (max-width: 782px)') : null;
    function isInline() { return !!(inlineMq && inlineMq.matches); }
    var subItems = [];
    function closeAllSubs(except) {
        subItems.forEach(function (s) { if (s.item !== except) { s.setOpen(false); } });
    }

    document.querySelectorAll('.gs-sidebar-item[data-has-sub]').forEach(function (item) {
        var flyout = item.querySelector('.gs-sidebar-flyout');
        var link = item.querySelector('.gs-sidebar-link');
        if (!flyout || !link) { return; }
        var ft = null;

        function setOpen(on) {
            item.classList.toggle('is-open', on);
            link.setAttribute('aria-expanded', on ? 'true' : 'false');
        }
        function place() {
            if (isInline()) {
                flyout.classList.add('is-inline');
                flyout.style.top = flyout.style.right = flyout.style.left = flyout.style.display = '';
                if (flyout.parentNode !== item) { item.appendChild(flyout); }
            } else {
                flyout.classList.remove('is-inline');
                setOpen(false);
                if (flyout.parentNode !== document.body) { document.body.appendChild(flyout); }
            }
        }
        subItems.push({ item: item, place: place, setOpen: setOpen });
        place();

        link.addEventListener('click', function (e) {
            if (!isInline()) { return; }
            e.preventDefault();
            var on = !item.classList.contains('is-open');
            closeAllSubs(item);
            setOpen(on);
        });

        function showFlyout() {
            if (isInline()) { return; }
            if (ft) { clearTimeout(ft); }
            var rect = item.getBoundingClientRect();
            var sbRect = sidebar.getBoundingClientRect();
            // The Leo chat bar also uses the top z-index; at a tie the later element paints on top,
            // so keep the flyout as the last child of <body> (the widget is injected after load).
            if (document.body.lastElementChild !== flyout) { document.body.appendChild(flyout); }
            // Anchor to the right edge of the viewport so the flyout opens
            // to the LEFT of the right-pinned sidebar (toward page center).
            flyout.style.left = '';
            flyout.style.right = (window.innerWidth - sbRect.left + 8) + 'px';
            flyout.style.top = rect.top + 'px';
            flyout.style.display = 'block';
            // Low rows (Store, Social): lift the flyout so it stays fully on screen.
            var maxTop = window.innerHeight - flyout.offsetHeight - 12;
            if (rect.top > maxTop) { flyout.style.top = Math.max(12, maxTop) + 'px'; }
        }
        function hideFlyout() {
            if (isInline()) { return; }
            ft = setTimeout(function () { flyout.style.display = 'none'; }, 200);
        }

        item.addEventListener('mouseenter', showFlyout);
        item.addEventListener('mouseleave', hideFlyout);
        // While the cursor is over the flyout, the sidebar should stay
        // open even though the flyout lives outside the sidebar DOM (it
        // gets appended to <body> to escape overflow:hidden). Cancel the
        // sidebar-level hideTimer on enter and re-arm it on leave so the
        // sidebar doesn't slide out from under the submenu.
        flyout.addEventListener('mouseenter', function () {
            if (ft) clearTimeout(ft);
            cancelHide();
        });
        flyout.addEventListener('mouseleave', function (e) {
            if (isInline()) { return; }
            hideFlyout();
            if (!intoMenu(e)) { scheduleHide(); }
        });
    });
    if (inlineMq) {
        var onMode = function () { subItems.forEach(function (s) { s.place(); }); };
        if (inlineMq.addEventListener) { inlineMq.addEventListener('change', onMode); }
        else if (inlineMq.addListener) { inlineMq.addListener(onMode); }
    }
    // Closing the menu folds every submenu back up.
    new MutationObserver(function () { if (!sidebar.classList.contains('gs-revealed')) { closeAllSubs(null); } })
        .observe(sidebar, { attributes: true, attributeFilter: ['class'] });

    

    // ---- Notifications: live count + list sliding out from under the menu ----
    var nLink = sidebar.querySelector('[data-gs-notif]');
    var nPanel = document.getElementById('gs-notif-panel');
    if (nLink && nPanel) {
        document.body.appendChild(nPanel);
        var nList = nPanel.querySelector('.gs-notif-panel__list');
        var nTimer = null, nLoaded = 0, nSeq = 0, nMode = 'unread';
        var nAll = nPanel.querySelector('[data-gs-notif-all]');
        // Unread / Read toggle at the top of the list.
        nPanel.querySelectorAll('[data-gs-notif-mode]').forEach(function (b) {
            b.addEventListener('click', function (e) {
                e.preventDefault(); e.stopPropagation();
                var m = b.getAttribute('data-gs-notif-mode');
                if (m === nMode) return;
                nMode = m;
                nPanel.querySelectorAll('[data-gs-notif-mode]').forEach(function (o) {
                    var on = o === b; o.classList.toggle('is-on', on); o.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                if (nAll) nAll.href = nAll.getAttribute('data-' + m) || nAll.href;
                nList.innerHTML = '<div class="gs-notif-panel__load"><i></i></div>';
                load(true);
            });
        });
        var noHover = window.matchMedia && window.matchMedia('(hover: none)').matches;
        function setCount(n) {
            n = parseInt(n, 10) || 0;
            sidebar.querySelectorAll('[data-gs-notif-count]').forEach(function (b) { b.textContent = n > 99 ? '99+' : n; b.hidden = !n; });
            var tb = document.getElementById('gs-float-menu-badge');
            if (tb) { tb.textContent = n > 99 ? '99+' : n; tb.hidden = !n; }
        }
        function respond(card, id, act) {
            card.classList.add('is-busy');
            var fd = new FormData(); fd.append('action', 'gend_society_connect_respond'); fd.append('nonce', nPanel.getAttribute('data-nonce')); fd.append('user_id', id); fd.append('do', act);
            fetch(nPanel.getAttribute('data-ajax'), { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    var acts = card.querySelector('.gs-notif-req__acts'), msg = document.createElement('span');
                    msg.className = 'gs-notif-req__done';
                    msg.textContent = j && j.success ? (act === 'accept' ? 'Connected' : 'Declined') : ((j && j.data && j.data.message) || 'That did not work.');
                    acts.replaceWith(msg);
                    load(true);
                })
                .catch(function () { card.classList.remove('is-busy'); });
        }
        function renderRequests(reqs) {
            reqs.forEach(function (rq, i) {
                var c = document.createElement('div');
                c.className = 'gs-notif-item gs-notif-req'; c.style.setProperty('--i', i);
                var top = document.createElement('a'); top.className = 'gs-notif-req__who'; top.href = rq.url || '#';
                var im = document.createElement('img'); im.alt = ''; im.src = rq.avatar || ''; top.appendChild(im);
                var t = document.createElement('span'); t.className = 'gs-notif-item__t'; t.textContent = rq.name + ' wants to connect'; top.appendChild(t);
                c.appendChild(top);
                if (rq.note) { var q = document.createElement('blockquote'); q.className = 'gs-notif-req__note'; q.textContent = rq.note; c.appendChild(q); }
                var acts = document.createElement('div'); acts.className = 'gs-notif-req__acts';
                [['accept', 'Accept'], ['decline', 'Decline']].forEach(function (a) {
                    var b = document.createElement('button'); b.type = 'button'; b.className = 'gs-notif-req__btn is-' + a[0]; b.textContent = a[1];
                    b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); respond(c, rq.id, a[0]); });
                    acts.appendChild(b);
                });
                c.appendChild(acts);
                nList.appendChild(c);
            });
        }
        function render(items, reqs) {
            nList.textContent = '';
            reqs = reqs || [];
            renderRequests(reqs);
            if (!items.length && reqs.length) return;
            if (!items.length) {
                var e = document.createElement('p'); e.className = 'gs-notif-panel__empty'; e.textContent = nMode === 'read' ? 'No read notifications yet.' : 'You are all caught up.'; nList.appendChild(e); return;
            }
            items.forEach(function (it, i) {
                var a = document.createElement(it.url ? 'a' : 'div');
                a.className = 'gs-notif-item' + (nMode === 'read' ? ' is-read' : ''); a.style.setProperty('--i', i + reqs.length);
                if (it.url) a.href = it.url;
                var t = document.createElement('span'); t.className = 'gs-notif-item__t'; t.textContent = it.text;
                a.appendChild(t);
                if (it.when) { var w = document.createElement('small'); w.textContent = it.when; a.appendChild(w); }
                nList.appendChild(a);
            });
        }
        function load(force) {
            if (!force && Date.now() - nLoaded < 20000) return;
            // Only the newest request paints, so a slow reply for the other tab never overwrites the list.
            var seq = ++nSeq, mode = nMode;
            var fd = new FormData(); fd.append('action', 'gend_society_bar_notifications'); fd.append('nonce', nPanel.getAttribute('data-nonce')); fd.append('status', mode);
            fetch(nPanel.getAttribute('data-ajax'), { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j || !j.success) return;
                    setCount(j.data.count);
                    if (seq !== nSeq || mode !== nMode) return;
                    nLoaded = Date.now();
                    render(j.data.items || [], j.data.requests || []);
                })
                .catch(function () {});
        }
        function place() {
            var sb = sidebar.getBoundingClientRect();
            // No room beside the menu (phones): the list slides in over the menu instead.
            var narrow = sb.left < 276;
            // Beside the menu, the middle of the Unread/Read tabs sits just above (6px) the middle of the bell
            // (left of the profile picture; owner 2026-12-06) and the list runs down to the menu's bottom, lifted only
            // as far as needed to keep ~320px of list. The bell's middle is measured from its row (+ top padding),
            // which doesn't move when the bell lifts on hover; the tabs need the panel visible (openPanel un-hides it first).
            // Phones (over the menu): start below the top-left Messages launcher (18px + 52px).
            var row = nLink.parentNode;
            var bellMid = row.getBoundingClientRect().top + (parseFloat(getComputedStyle(row).paddingTop) || 0) + nLink.offsetHeight / 2;
            var seg = nPanel.querySelector('.gs-notif-panel__seg');
            var segMid = seg && !nPanel.hidden ? seg.offsetTop + seg.offsetHeight / 2 : 0;
            var top = narrow ? Math.max(sb.top, 80) : Math.max(8, Math.min(bellMid - 6 - segMid, sb.bottom - 320));
            nPanel.style.top = top + 'px';
            nPanel.style.maxHeight = (sb.bottom - top) + 'px';
            nPanel.classList.toggle('is-narrow', narrow);
            nPanel.style.left = narrow ? '12px' : '';
            // Otherwise it is tucked 16px under the menu's left edge, so it slides out from beneath it.
            nPanel.style.right = narrow ? '12px' : (window.innerWidth - sb.left - 16) + 'px';
        }
        function openPanel() {
            if (nTimer) { clearTimeout(nTimer); nTimer = null; }
            cancelHide();
            nPanel.hidden = false;
            place();
            requestAnimationFrame(function () { nPanel.classList.add('is-open'); });
            nLink.setAttribute('aria-expanded', 'true');
            load(false);
        }
        function closePanel(now) {
            if (nTimer) clearTimeout(nTimer);
            nTimer = setTimeout(function () {
                nPanel.classList.remove('is-open');
                nLink.setAttribute('aria-expanded', 'false');
                setTimeout(function () { if (!nPanel.classList.contains('is-open')) nPanel.hidden = true; }, 380);
            }, now ? 0 : 260);
        }
        nLink.addEventListener('mouseenter', openPanel);
        nLink.addEventListener('focus', openPanel);
        nLink.addEventListener('mouseleave', function () { closePanel(false); });
        nPanel.addEventListener('mouseenter', function () { if (nTimer) clearTimeout(nTimer); cancelHide(); });
        // Mouse events fire after pointer events, so moving back into the menu has already run the menu's
        // pointerenter (cancelHide): only arm the hide when the pointer is going somewhere other than the menu.
        nPanel.addEventListener('mouseleave', function (e) { closePanel(false); if (!intoMenu(e)) { scheduleHide(); } });
        // Touch screens have no hover: the first tap opens the list, a second tap goes to the Notifications page.
        nLink.addEventListener('click', function (e) {
            if (noHover && !nPanel.classList.contains('is-open')) { e.preventDefault(); openPanel(); }
        });
        // Every other sidebar row (and the profile / cart buttons and hub search) closes the list when hovered.
        sidebar.querySelectorAll('.gs-sidebar-link:not([data-gs-notif]), .gs-sidebar-action-btn, .gs-sidebar-quick .gs-float-btn:not([data-gs-notif]), .gs-group-pick, .gs-sidebar-brand').forEach(function (l) { l.addEventListener('mouseenter', function () { closePanel(true); }); });
        // The menu closing (or Esc / a click elsewhere) closes the list too.
        new MutationObserver(function () { if (!sidebar.classList.contains('gs-revealed')) closePanel(true); }).observe(sidebar, { attributes: true, attributeFilter: ['class'] });
        document.addEventListener('click', function (e) {
            if (!nPanel.classList.contains('is-open') || nPanel.contains(e.target) || nLink.contains(e.target)) return;
            closePanel(true);
        });
        window.addEventListener('resize', function () { if (!nPanel.hidden) place(); });
        // Keep the count live: on load, when the menu opens, when the tab comes back, and every 2 minutes while visible.
        if (toggle) toggle.addEventListener('mouseenter', function () { load(false); });
        if (toggle) toggle.addEventListener('click', function () { load(false); });
        document.addEventListener('visibilitychange', function () { if (!document.hidden) load(true); });
        setInterval(function () { if (!document.hidden) load(true); }, 120000);
        setCount(parseInt((sidebar.querySelector('[data-gs-notif-count]') || {}).textContent, 10) || 0);
    }

    // ---- Settings: the designed settings popup ---------------------
    // On your own profile the header's Settings button opens it in place; elsewhere the link goes to your profile with
    // #gs-settings, which opens it there.
    var sLink = sidebar.querySelector('[data-gs-settings]');
    if (sLink) {
        sLink.addEventListener('click', function (e) {
            var btn = document.getElementById('gdc-nav-settings');
            if (!btn) return;
            e.preventDefault();
            hide();
            btn.click();
        });
    }

    // ---- Mark active sidebar link --------------------------------
    // Exact-path match (after stripping trailing slashes + query/hash) so
    // Overview's base URL "/members/<u>/" doesn't substring-match every
    // other profile sub-page like "/members/<u>/groups/".
    function gsNormalizePath(u) {
        try {
            var url = new URL(u, window.location.origin);
            var p = url.pathname.replace(/\/+$/, '');
            return p + (url.search || '');
        } catch (e) {
            return String(u || '').split('#')[0].replace(/\/+$/, '');
        }
    }
    var curPath = gsNormalizePath(window.location.href);
    document.querySelectorAll('.gs-sidebar-link').forEach(function (a) {
        var href = a.getAttribute('href') || '';
        if (!href || href === '#') return;
        if (gsNormalizePath(href) === curPath) {
            a.classList.add('gs-active');
        }
    });
    // ---- Group picker (2026-12-01) -------------------------------
    // Under profile + cart. Focus/click on the empty field = the member's 3 most recent groups; typing searches all of
    // their groups (wp_ajax_gend_society_bar_groups, scoped server-side to the signed-in member). Arrows + Enter work.
    (function () {
        var box = sidebar.querySelector('.gs-group-pick');
        if (!box) { return; }
        var input = box.querySelector('.gs-group-pick__input');
        var list = box.querySelector('.gs-group-pick__list');
        var head = box.querySelector('.gs-group-pick__head');
        var cache = {};
        var timer = null;
        var seq = 0;
        var active = -1;

        function rows() { return list.querySelectorAll('.gs-group-pick__item'); }
        function setActive(i) {
            var r = rows();
            if (!r.length) { active = -1; input.removeAttribute('aria-activedescendant'); return; }
            active = (i + r.length) % r.length;
            r.forEach(function (el, n) { el.classList.toggle('is-active', n === active); el.setAttribute('aria-selected', n === active ? 'true' : 'false'); });
            input.setAttribute('aria-activedescendant', r[active].id);
            r[active].scrollIntoView({ block: 'nearest' });
        }
        function open() { list.hidden = false; head.hidden = false; input.setAttribute('aria-expanded', 'true'); box.classList.add('is-open'); }
        function close() {
            list.hidden = true; head.hidden = true; active = -1;
            input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); box.classList.remove('is-open');
        }
        function note(text) {
            list.textContent = '';
            var li = document.createElement('li');
            li.className = 'gs-group-pick__empty';
            li.textContent = text;
            list.appendChild(li);
        }
        function render(data, q) {
            head.textContent = q ? 'Your hubs' : 'Recent hubs';
            list.textContent = '';
            active = -1;
            var items = (data && data.items) || [];
            if (!items.length) {
                note(q ? 'No hubs match “' + q + '”' : 'You haven’t joined any hubs yet');
                open();
                return;
            }
            items.forEach(function (g, n) {
                var li = document.createElement('li');
                li.setAttribute('role', 'option');
                li.id = 'gs-group-pick-opt-' + n;
                li.className = 'gs-group-pick__item';
                var a = document.createElement('a');
                a.href = g.url;
                a.tabIndex = -1;
                var av = document.createElement('span');
                av.className = 'gs-group-pick__avatar';
                if (g.avatar) {
                    var img = document.createElement('img');
                    img.src = g.avatar; img.alt = ''; img.loading = 'lazy'; img.decoding = 'async';
                    av.appendChild(img);
                } else {
                    av.textContent = (g.name || '?').charAt(0).toUpperCase();
                }
                var nm = document.createElement('span');
                nm.className = 'gs-group-pick__name';
                nm.textContent = g.name;
                a.appendChild(av); a.appendChild(nm);
                li.appendChild(a);
                li.addEventListener('pointerenter', function () { setActive(n); });
                list.appendChild(li);
            });
            open();
        }
        function load(q) {
            var key = q.toLowerCase();
            if (cache[key]) { render(cache[key], q); return; }
            var mine = ++seq;
            if (list.hidden || !list.children.length) { head.textContent = q ? 'Your hubs' : 'Recent hubs'; note('Loading…'); open(); }
            box.classList.add('is-loading');
            var fd = new FormData();
            fd.append('action', 'gend_society_bar_groups'); fd.append('nonce', box.getAttribute('data-nonce')); fd.append('q', q);
            fetch(box.getAttribute('data-ajax'), { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (mine !== seq) { return; }
                    box.classList.remove('is-loading');
                    if (!j || !j.success) { note('Couldn’t load your hubs'); open(); return; }
                    cache[key] = j.data;
                    if (document.activeElement === input || !list.hidden) { render(j.data, q); }
                })
                .catch(function () { if (mine === seq) { box.classList.remove('is-loading'); note('Couldn’t load your hubs'); open(); } });
        }
        function current() { return input.value.trim(); }

        input.addEventListener('focus', function () { load(current()); });
        input.addEventListener('click', function () { if (list.hidden) { load(current()); } });
        input.addEventListener('input', function () {
            if (timer) { clearTimeout(timer); }
            var q = current();
            timer = setTimeout(function () { load(q); }, q ? 220 : 0);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); if (list.hidden) { load(current()); } else { setActive(active + 1); } }
            else if (e.key === 'ArrowUp') { e.preventDefault(); if (!list.hidden) { setActive(active - 1); } }
            else if (e.key === 'Enter') {
                var r = rows();
                var pick = r[active >= 0 ? active : 0];
                if (!list.hidden && pick) { e.preventDefault(); window.location.href = pick.querySelector('a').href; }
            } else if (e.key === 'Escape' && !list.hidden) {
                // Close the list first; a second Esc closes the menu.
                e.stopPropagation(); close();
            }
        });
        document.addEventListener('click', function (e) { if (!list.hidden && !box.contains(e.target)) { close(); } });
    })();
})();


