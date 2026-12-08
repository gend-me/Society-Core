/**
 * GenD Builder: Canvas Block Library panel (2026-12-07).
 *
 * The library is data on gend.me: a small manifest (names, tags, thumbnails, popularity) loads once and is cached;
 * a template's HTML and settings load only when it is previewed or added. Nothing here ships template code to the
 * page: an added block is ordinary builder HTML stamped data-gsb-tpl="family/variant@version", and its behaviour
 * comes from the runtime modules the page already loads when a block uses them.
 *
 * window.GSB_LIBRARY (from inc/library.php): rest, previewUrl, registry, remote, canManage, favs, recent, gallery,
 * editUrl, devWidths. window.gsBuilder.lib (from builder.js): insertHtml, swapHtml, drag, ic, esc, toast, api,
 * openLeft, closeLeft, renderLeft, select, tplId.
 */
(function () {
	'use strict';

	var CFG = window.GSB_LIBRARY || {};
	var GS = null, B = null;
	var M = null, LOADING = null, ERR = '';
	var VC = {}, PEND = {};
	var FAVS = (CFG.favs || []).slice(), RECENT = (CFG.recent || []).slice();
	var SAVED = null;
	var ST = { sub: 'browse', view: 'home', fam: '', q: '', sort: 'popular', tags: [], dev: 'd', swap: null };
	var LS = 'gsbLibManifest.v1';
	var GROUPS = ['Page openers', 'Structure', 'Content', 'Proof', 'Conversion', 'Media', 'Controls', 'Forms', 'Data', 'Navigation', 'Feedback', 'Account'];
	var NEW_DAYS = 21;
	// Library managers can review drafts (the manifest with drafts is private and never cached).
	var DRAFTS = false;
	try { DRAFTS = !!(CFG.canManage && CFG.registry) && sessionStorage.getItem('gsbLibDrafts') === '1'; } catch (e) { DRAFTS = false; }

	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function ic(n, c) { return B ? B.ic(n, c) : ''; }
	function toast(m) { if (B) B.toast(m); }
	function el(tag, cls, html) { var e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; }
	function restUrl(path) { return (CFG.rest || '') + (path ? '/' + path : ''); }

	/* ------------------------------------------------------------------ data */

	function setManifest(m) {
		if (!m || !m.variants) return;
		M = m;
		M.bySlug = {};
		M.famBySlug = {};
		(M.families || []).forEach(function (f) { M.famBySlug[f.slug] = f; });
		M.variants.forEach(function (v) { M.bySlug[v.slug] = v; });
		ERR = '';
	}
	function loadManifest(force) {
		if (LOADING && !force) return LOADING;
		if (DRAFTS && B) {
			LOADING = B.api('library?drafts=1').then(function (m) { setManifest(m); refresh(); return M; }).catch(function (e) {
				ERR = e.message || 'The block library could not be loaded.';
				LOADING = null;
				refresh();
				throw e;
			});
			return LOADING;
		}
		var cached = null;
		try { cached = JSON.parse(localStorage.getItem(LS) || 'null'); } catch (e) { cached = null; }
		if (cached && cached.src !== CFG.rest) cached = null;
		if (cached && cached.m && !M) setManifest(cached.m);
		var h = {};
		if (cached && cached.etag && !force) h['If-None-Match'] = cached.etag;
		LOADING = fetch(restUrl(''), { credentials: 'same-origin', headers: h, cache: 'no-cache' }).then(function (r) {
			if (r.status === 304 && cached) return cached.m;
			return r.json().then(function (j) {
				if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status));
				try { localStorage.setItem(LS, JSON.stringify({ src: CFG.rest, etag: r.headers.get('ETag') || '', m: j })); } catch (e) { /* full storage: run without the cache */ }
				return j;
			});
		}).then(function (m) {
			var before = M && M.generated;
			setManifest(m);
			if (!before || before !== m.generated) refresh();
			return M;
		}).catch(function (e) {
			ERR = e.message || 'The block library could not be loaded.';
			LOADING = null;
			refresh();
			throw e;
		});
		return LOADING;
	}
	function get(slug, fresh) {
		if (!fresh && VC[slug]) return Promise.resolve(VC[slug]);
		if (!fresh && PEND[slug]) return PEND[slug];
		var draft = M && M.bySlug[slug] && M.bySlug[slug].status === 'draft';
		var req = draft && B ? B.api('library/' + slug) : fetch(restUrl(slug), { credentials: 'same-origin', cache: fresh ? 'reload' : 'default' }).then(function (r) {
			return r.json().then(function (j) { if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status)); return j; });
		});
		PEND[slug] = req.then(function (v) { VC[slug] = v; delete PEND[slug]; return v; }, function (e) { delete PEND[slug]; throw e; });
		return PEND[slug];
	}
	function famOf(slug) { return M && M.famBySlug[slug]; }
	function isFav(slug) { return FAVS.indexOf(slug) !== -1; }
	function toggleFav(slug) {
		var on = !isFav(slug);
		FAVS = FAVS.filter(function (s) { return s !== slug; });
		if (on) FAVS.unshift(slug);
		if (B) B.api('library/fav', { method: 'POST', body: { slug: slug, on: on ? 1 : 0 } }).catch(function () { /* kept locally */ });
		return on;
	}
	function used(slug) {
		if (!slug) return;
		RECENT = [slug].concat(RECENT.filter(function (s) { return s !== slug; })).slice(0, 24);
		if (M && M.bySlug[slug]) { M.bySlug[slug].uses = (M.bySlug[slug].uses || 0) + 1; }
		if (B) B.api('library/recent', { method: 'POST', body: { slug: slug } }).catch(function () { /* counts are best effort */ });
	}

	/* ------------------------------------------------------------------ lists */

	function isNew(v) { var d = v.date ? Date.parse(v.date.replace(' ', 'T') + 'Z') : 0; return d && (Date.now() - d) < NEW_DAYS * 86400000; }
	function sortList(list) {
		var by = ST.sort;
		return list.slice().sort(function (a, b) {
			if (by === 'newest') return (b.date || '').localeCompare(a.date || '') || a.name.localeCompare(b.name);
			if (by === 'az') return a.name.localeCompare(b.name);
			return ((b.pop || 0) - (a.pop || 0)) || ((b.uses || 0) - (a.uses || 0)) || a.name.localeCompare(b.name);
		});
	}
	function matches(v, q) {
		if (!q) return true;
		var f = famOf(v.family), hay = (v.name + ' ' + v.family + ' ' + (f ? f.name + ' ' + (f.group || '') : '') + ' ' + (v.tags || []).join(' ') + ' ' + (v.features || []).join(' ')).toLowerCase();
		return q.toLowerCase().split(/\s+/).filter(Boolean).every(function (t) { return hay.indexOf(t) !== -1; });
	}
	function variantsOf(fam) { return M ? M.variants.filter(function (v) { return v.family === fam; }) : []; }

	/* ------------------------------------------------------------------ thumbnails */

	function cleanSvg(svg) {
		try {
			var doc = new DOMParser().parseFromString(svg, 'image/svg+xml'), root = doc.documentElement;
			if (!root || root.nodeName.toLowerCase() !== 'svg') return '';
			Array.prototype.forEach.call(root.querySelectorAll('script,foreignObject,iframe,object,embed'), function (n) { n.remove(); });
			[root].concat(Array.prototype.slice.call(root.querySelectorAll('*'))).forEach(function (n) {
				Array.prototype.slice.call(n.attributes).forEach(function (a) {
					if (/^on/i.test(a.name) || (/href$/i.test(a.name) && /^\s*javascript:/i.test(a.value))) n.removeAttribute(a.name);
				});
			});
			return new XMLSerializer().serializeToString(root);
		} catch (e) { return ''; }
	}
	function thumbHtml(v) {
		var t = v.thumb, f = famOf(v.family);
		if (t && t.url) return '<div class="gsb-lib-thumb gsb-lib-thumb--img"><img src="' + esc(CFG.siteScheme === 'light' && t.light ? t.light : t.url) + '" alt="" loading="lazy" decoding="async"></div>';
		if (t && t.svg) { var s = cleanSvg(t.svg); if (s) return '<div class="gsb-lib-thumb gsb-lib-thumb--svg">' + s + '</div>'; }
		if (t && t.rects && t.rects.length) {
			return '<div class="gsb-lib-thumb gsb-lib-thumb--rects">' + t.rects.map(function (r, i) {
				return '<i' + (i === 0 ? ' class="is-key"' : '') + ' style="left:' + (+r[0]) + '%;top:' + (+r[1]) + '%;width:' + (+r[2]) + '%;height:' + (+r[3]) + '%"></i>';
			}).join('') + '</div>';
		}
		return '<div class="gsb-lib-thumb gsb-lib-thumb--icon">' + ic((f && f.icon) || 'block') + '<span>' + esc(f ? f.name : v.family) + '</span></div>';
	}
	function badges(v) {
		var out = [];
		if (v.status === 'draft') out.push('<em class="is-draft">Draft</em>');
		else if (isNew(v)) out.push('<em class="is-new">New</em>');
		if ((v.features || []).length) out.push('<em class="is-live" title="Interactive: it works on the page without extra code">Interactive</em>');
		if (v.scheme === 'dark' || v.scheme === 'light') out.push('<em>' + (v.scheme === 'dark' ? 'Dark' : 'Light') + '</em>');
		(v.tags || []).filter(function (t) { return ['dark', 'light', 'interactive'].indexOf(t) === -1; }).slice(0, 2).forEach(function (t) { out.push('<em>' + esc(t) + '</em>'); });
		return out.join('');
	}

	/* ------------------------------------------------------------------ peek: the live preview column */

	var PEEK = null, peekT = 0, peekSlug = '', peekRO = null;
	function wide() { return window.innerWidth >= 1100; }
	function makePeek() {
		PEEK = el('aside', 'gsb-lib-peek is-idle');
		PEEK.setAttribute('aria-label', 'Live preview');
		PEEK.innerHTML =
			'<div class="gsb-lib-peek-hd">' +
				'<div class="gsb-lib-peek-ttl"><b>Live preview</b><small>Point at a block to see it on your site</small></div>' +
				'<div class="gsb-lib-dev" role="group" aria-label="Preview size">' +
					'<button type="button" data-dev="d" aria-label="Desktop">' + ic('desktop') + '</button>' +
					'<button type="button" data-dev="t" aria-label="Tablet">' + ic('tablet') + '</button>' +
					'<button type="button" data-dev="m" aria-label="Phone">' + ic('phone') + '</button>' +
				'</div>' +
				'<button type="button" class="gsb-lib-peek-x" aria-label="Close the preview">' + ic('x') + '</button>' +
			'</div>' +
			'<div class="gsb-lib-peek-stage"><div class="gsb-lib-peek-frame"><iframe title="Template preview" tabindex="-1"></iframe></div><div class="gsb-lib-peek-load"><span class="gsb-lib-spin"></span></div>' +
				'<div class="gsb-lib-peek-idle">' + ic('eye') + '<p>Point at any block to preview it here, in your site’s fonts and colours. Click it, or drag it onto the page, to add it.</p></div></div>' +
			'<div class="gsb-lib-peek-ft"><div class="gsb-lib-peek-info"></div><div class="gsb-lib-peek-acts"></div></div>';
		var fr = PEEK.querySelector('iframe');
		fr.addEventListener('load', function () { if (fr.getAttribute('src')) PEEK.classList.remove('is-loading'); });
		PEEK.addEventListener('click', function (e) {
			var d = e.target.closest('[data-dev]');
			if (d) { ST.dev = d.getAttribute('data-dev'); if (peekSlug) showPeek(peekSlug, PEEK.classList.contains('is-float')); else layoutPeek(); return; }
			if (e.target.closest('.gsb-lib-peek-x')) { hidePeek(); return; }
			var a = e.target.closest('[data-peek]');
			if (!a) return;
			var act = a.getAttribute('data-peek');
			if (act === 'add') { var s = peekSlug; hidePeek(); addVariant(s); }
			else if (act === 'swap') { swapTo(peekSlug); }
			else if (act === 'fav') { var on = toggleFav(peekSlug); a.setAttribute('aria-pressed', on); a.innerHTML = ic('star') + (on ? 'Favourited' : 'Favourite'); drawResults(); }
		});
		if (window.ResizeObserver) { peekRO = new ResizeObserver(function () { layoutPeek(); }); peekRO.observe(PEEK.querySelector('.gsb-lib-peek-stage')); }
		Array.prototype.forEach.call(PEEK.querySelectorAll('[data-dev]'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-dev') === ST.dev); });
		return PEEK;
	}
	function layoutPeek() {
		if (!PEEK) return;
		var stage = PEEK.querySelector('.gsb-lib-peek-stage'), box = PEEK.querySelector('.gsb-lib-peek-frame'), fr = PEEK.querySelector('iframe');
		var sw = stage.clientWidth, sh = stage.clientHeight;
		if (!sw || !sh) return;
		var dw = (CFG.devWidths && CFG.devWidths[ST.dev]) || ({ d: 1280, t: 834, m: 390 })[ST.dev];
		var fw = ST.dev === 'd' ? sw : Math.min(sw - 24, ST.dev === 't' ? Math.round(sw * 0.74) : Math.max(220, Math.round(sh * 0.5)));
		var fh = ST.dev === 'd' ? sh : sh - 24;
		var k = fw / dw;
		box.style.width = fw + 'px';
		box.style.height = fh + 'px';
		fr.style.width = dw + 'px';
		fr.style.height = Math.ceil(fh / k) + 'px';
		fr.style.transform = 'scale(' + k + ')';
		PEEK.setAttribute('data-dev', ST.dev);
		Array.prototype.forEach.call(PEEK.querySelectorAll('[data-dev]'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-dev') === ST.dev); });
	}
	function previewSrc(slug) {
		var u = CFG.previewUrl || '';
		return u + (u.indexOf('?') === -1 ? '?' : '&') + 'gsb_lib=' + encodeURIComponent(slug) + '&dev=' + ST.dev;
	}
	function showPeek(slug, float) {
		if (!PEEK || !M || !M.bySlug[slug] || !CFG.previewUrl) return;
		clearTimeout(peekT);
		var v = M.bySlug[slug], f = famOf(v.family), fr = PEEK.querySelector('iframe'), src = previewSrc(slug);
		peekSlug = slug;
		PEEK.classList.remove('is-idle');
		PEEK.classList.toggle('is-float', !!float && !wide());
		PEEK.querySelector('.gsb-lib-peek-ttl b').textContent = v.name;
		PEEK.querySelector('.gsb-lib-peek-ttl small').textContent = (f ? f.name : v.family) + (v.version > 1 ? ' · v' + v.version : '');
		var kb = v.size ? Math.max(1, Math.round(v.size / 1024)) + ' KB' : '';
		PEEK.querySelector('.gsb-lib-peek-info').innerHTML = '<span class="gsb-lib-badges">' + badges(v) + '</span>' + (kb ? '<small>' + kb + (v.uses ? ' · added ' + v.uses + '×' : '') + '</small>' : '');
		PEEK.querySelector('.gsb-lib-peek-acts').innerHTML =
			'<button type="button" class="gsb-lib-btn" data-peek="fav" aria-pressed="' + isFav(slug) + '">' + ic('star') + (isFav(slug) ? 'Favourited' : 'Favourite') + '</button>' +
			(v.post ? '<a class="gsb-lib-btn" href="' + esc(v.post) + '" target="_blank" rel="noopener">' + ic('link') + 'Guide</a>' : '') +
			(ST.swap ? '<button type="button" class="gsb-lib-btn is-primary" data-peek="swap">' + ic('refresh') + 'Use this look</button>'
				: '<button type="button" class="gsb-lib-btn is-primary" data-peek="add">' + ic('plus') + 'Add to page</button>');
		Array.prototype.forEach.call(document.querySelectorAll('.gsb-lib-tile.is-peek'), function (t) { t.classList.remove('is-peek'); });
		Array.prototype.forEach.call(document.querySelectorAll('.gsb-lib-tile[data-slug="' + slug.replace(/"/g, '') + '"]'), function (t) { t.classList.add('is-peek'); });
		layoutPeek();
		if (fr.getAttribute('src') !== src) { PEEK.classList.add('is-loading'); fr.setAttribute('src', src); }
		get(slug).catch(function () { /* the insert reports it */ });
	}
	function schedPeek(slug) {
		if (!wide() || (PEEK && PEEK.classList.contains('is-float'))) return;
		clearTimeout(peekT);
		peekT = setTimeout(function () { showPeek(slug, false); }, peekSlug ? 140 : 260);
	}
	function hidePeek() {
		clearTimeout(peekT);
		if (!PEEK) return;
		if (PEEK.classList.contains('is-float')) { PEEK.classList.remove('is-float'); return; }
		peekSlug = '';
		PEEK.classList.add('is-idle');
		PEEK.querySelector('.gsb-lib-peek-ttl b').textContent = 'Live preview';
		PEEK.querySelector('.gsb-lib-peek-ttl small').textContent = 'Point at a block to see it on your site';
		PEEK.querySelector('.gsb-lib-peek-info').innerHTML = '';
		PEEK.querySelector('.gsb-lib-peek-acts').innerHTML = '';
		Array.prototype.forEach.call(document.querySelectorAll('.gsb-lib-tile.is-peek'), function (t) { t.classList.remove('is-peek'); });
	}
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && PEEK && PEEK.classList.contains('is-float')) { e.stopPropagation(); hidePeek(); } }, true);

	/* ------------------------------------------------------------------ actions */

	/** Marks the tiles of a template as loading while its HTML is fetched (a click must always answer). */
	function busy(slug, on) {
		Array.prototype.forEach.call(document.querySelectorAll('.gsb-lib-tile[data-slug="' + String(slug).replace(/"/g, '') + '"]'), function (t) { t.classList.toggle('is-busy', on); t.setAttribute('aria-busy', on ? 'true' : 'false'); });
	}
	function fetchFor(slug) {
		if (VC[slug]) return Promise.resolve(VC[slug]);
		busy(slug, true);
		return get(slug).then(function (v) { busy(slug, false); return v; }, function (e) { busy(slug, false); throw e; });
	}

	function addVariant(slug) {
		if (!B) return Promise.reject(new Error('The builder is not ready.'));
		if (ST.swap) { swapTo(slug); return Promise.resolve(null); }
		hidePeek();
		return fetchFor(slug).then(function (v) { return B.insertHtml(v.html, v.role, v.slug, v.name); }).catch(function (e) { toast(e.message || 'That template could not be loaded.'); throw e; });
	}
	function swapTo(slug) {
		var root = ST.swap;
		if (!root || !root.isConnected) { ST.swap = null; toast('That block is no longer on the page.'); refresh(); return; }
		fetchFor(slug).then(function (v) {
			ST.swap = null;
			hidePeek();
			B.swapHtml(root, v);
			if (GS.state.left) B.closeLeft();
			toast('New look applied. Your words and images moved over.');
		}).catch(function (e) { toast(e.message || 'That template could not be loaded.'); });
	}

	/* ------------------------------------------------------------------ rendering */

	var bodyEl = null, resultsEl = null, lastView = '';

	function tile(v) {
		var t = el('div', 'gsb-lib-tile' + (ST.swap && ST.swap.getAttribute('data-gsb-tpl') && ST.swap.getAttribute('data-gsb-tpl').split('@')[0] === v.slug ? ' is-current' : ''));
		t.setAttribute('role', 'button');
		t.tabIndex = 0;
		t.setAttribute('data-slug', v.slug);
		t.setAttribute('aria-label', (ST.swap ? 'Use the look ' : 'Add ') + v.name);
		t.innerHTML = thumbHtml(v) +
			'<div class="gsb-lib-tile-ft"><div class="gsb-lib-tile-nm"><b></b><span class="gsb-lib-badges">' + badges(v) + '</span></div>' +
			'<div class="gsb-lib-tile-acts">' +
				'<button type="button" data-act="fav" aria-label="Favourite" aria-pressed="' + isFav(v.slug) + '">' + ic('star') + '</button>' +
				'<button type="button" data-act="peek" aria-label="Preview">' + ic('eye') + '</button>' +
			'</div></div>' +
			'<span class="gsb-lib-tile-cta">' + (ST.swap ? ic('refresh') + 'Use this look' : ic('plus') + 'Click or drag') + '</span>';
		t.querySelector('.gsb-lib-tile-nm b').textContent = v.name;
		Array.prototype.forEach.call(t.querySelectorAll('[data-act]'), function (b) {
			b.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
			b.addEventListener('click', function (e) {
				e.stopPropagation();
				var a = b.getAttribute('data-act');
				if (a === 'fav') { var on = toggleFav(v.slug); b.setAttribute('aria-pressed', on); if (ST.sub === 'fav') drawResults(); }
				else if (a === 'peek') showPeek(v.slug, true);
			});
		});
		t.addEventListener('pointerenter', function () { get(v.slug).catch(function () {}); schedPeek(v.slug); });
		t.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); addVariant(v.slug); } });
		B.drag(t, function () {
			// A page template (several sections) goes in with a click, below the selected section.
			if (ST.swap || v.role === 'page') return null;
			var x = VC[v.slug];
			if (!x) { get(v.slug).catch(function () {}); toast('Loading the template, drag it again in a moment.'); return null; }
			hidePeek();
			return { key: null, html: x.html, label: x.name, role: x.role, lib: x.slug };
		}, function () { addVariant(v.slug); });
		return t;
	}
	function grid(list, empty) {
		var g = el('div', 'gsb-lib-grid');
		if (!list.length) { g.className = 'gsb-lib-none'; g.innerHTML = '<p class="gsb-empty">' + esc(empty || 'Nothing here yet.') + '</p>'; return g; }
		list.forEach(function (v) { g.appendChild(tile(v)); });
		return g;
	}
	function famCard(f) {
		var vs = sortList(variantsOf(f.slug)), c = el('button', 'gsb-lib-fam');
		c.type = 'button';
		c.setAttribute('data-fam', f.slug);
		var art = vs.slice(0, 3).map(function (v) { return thumbHtml(v); }).join('');
		c.innerHTML = '<span class="gsb-lib-fam-art" data-n="' + Math.min(3, vs.length) + '">' + art + '</span>' +
			'<span class="gsb-lib-fam-meta"><span class="gsb-lib-fam-ic">' + ic(f.icon || 'block') + '</span><b></b><small></small></span>' +
			'<span class="gsb-lib-fam-n">' + vs.length + '</span>';
		c.querySelector('b').textContent = f.name;
		c.querySelector('small').textContent = f.blurb || '';
		c.addEventListener('click', function () { ST.view = 'family'; ST.fam = f.slug; ST.tags = []; ST.q = ''; refresh(); });
		if (vs[0]) c.addEventListener('pointerenter', function () { schedPeek(vs[0].slug); });
		return c;
	}
	function toolbar() {
		var bar = el('div', 'gsb-lib-bar');
		bar.innerHTML =
			'<label class="gsb-lib-search">' + ic('search') + '<input type="search" placeholder="Search ' + (M ? M.variants.length + ' ' : '') + 'blocks: hero, pricing, dark, glass…" aria-label="Search the block library"></label>' +
			'<div class="gsb-lib-sort" role="group" aria-label="Sort">' +
				[['popular', 'Popular'], ['newest', 'Newest'], ['az', 'A–Z']].map(function (s) { return '<button type="button" data-sort="' + s[0] + '" aria-pressed="' + (ST.sort === s[0]) + '">' + s[1] + '</button>'; }).join('') +
			'</div>';
		var inp = bar.querySelector('input');
		inp.value = ST.q;
		inp.addEventListener('input', function () {
			ST.q = inp.value;
			// Search covers the whole library (a family page returns when the box is cleared); a swap stays in its family.
			if (ST.q && !ST.swap && ST.view !== 'search') { ST.back = ST.view; ST.view = 'search'; }
			else if (!ST.q && ST.view === 'search') { ST.view = ST.back || 'home'; }
			drawResults();
		});
		inp.addEventListener('keydown', function (e) { if (e.key === 'Escape' && inp.value) { e.stopPropagation(); inp.value = ''; ST.q = ''; if (ST.view === 'search') ST.view = ST.back || 'home'; drawResults(); } });
		Array.prototype.forEach.call(bar.querySelectorAll('[data-sort]'), function (b) {
			b.addEventListener('click', function () {
				ST.sort = b.getAttribute('data-sort');
				Array.prototype.forEach.call(bar.querySelectorAll('[data-sort]'), function (x) { x.setAttribute('aria-pressed', x === b); });
				drawResults();
			});
		});
		return bar;
	}
	function swapBanner() {
		var root = ST.swap, name = root ? ((M && M.bySlug[(root.getAttribute('data-gsb-tpl') || '').split('@')[0]]) || {}).name : '';
		var d = el('div', 'gsb-lib-swapbar');
		d.innerHTML = '<span>' + ic('refresh') + '<span>Choose a new look' + (name ? ' for <b></b>' : '') + '. Words, images and links move over.</span></span><button type="button" class="gsb-lib-btn">Cancel</button>';
		if (name) d.querySelector('b').textContent = name;
		d.querySelector('button').addEventListener('click', function () { ST.swap = null; hidePeek(); refresh(); });
		return d;
	}
	function drawHome(box) {
		var famList = (M.families || []).filter(function (f) { return variantsOf(f.slug).length; });
		var rec = RECENT.map(function (s) { return M.bySlug[s]; }).filter(Boolean).slice(0, 4);
		if (rec.length && !ST.swap) {
			box.appendChild(el('div', 'gsb-h', 'Recently used'));
			box.appendChild(grid(rec));
		}
		var groups = {};
		famList.forEach(function (f) { var g = f.group || 'More'; (groups[g] = groups[g] || []).push(f); });
		var order = GROUPS.filter(function (g) { return groups[g]; }).concat(Object.keys(groups).filter(function (g) { return GROUPS.indexOf(g) === -1; }));
		order.forEach(function (g) {
			box.appendChild(el('div', 'gsb-h', esc(g)));
			var wrap = el('div', 'gsb-lib-fams');
			groups[g].sort(function (a, b) { return (a.order || 0) - (b.order || 0) || a.name.localeCompare(b.name); }).forEach(function (f) { wrap.appendChild(famCard(f)); });
			box.appendChild(wrap);
		});
		if (!famList.length) box.appendChild(el('p', 'gsb-empty', 'The library is empty for now.'));
	}
	function drawFamily(box) {
		var f = famOf(ST.fam);
		if (!f) { ST.view = 'home'; drawHome(box); return; }
		var all = variantsOf(f.slug), tags = {};
		all.forEach(function (v) { (v.tags || []).forEach(function (t) { tags[t] = (tags[t] || 0) + 1; }); });
		var hd = el('div', 'gsb-lib-famhd');
		hd.innerHTML = '<button type="button" class="gsb-lib-back" aria-label="All blocks">' + ic('back') + '<span>All blocks</span></button>' +
			'<div class="gsb-lib-famttl"><span class="gsb-lib-fam-ic">' + ic(f.icon || 'block') + '</span><div><b></b><small></small></div></div>' +
			(CFG.gallery ? '<a class="gsb-lib-btn" target="_blank" rel="noopener" href="' + esc(CFG.gallery + f.slug + '/') + '">' + ic('link') + 'Gallery and guides</a>' : '');
		hd.querySelector('b').textContent = f.name;
		hd.querySelector('small').textContent = f.blurb || '';
		hd.querySelector('.gsb-lib-back').addEventListener('click', function () { ST.view = 'home'; ST.fam = ''; ST.tags = []; refresh(); });
		box.appendChild(hd);
		var tk = Object.keys(tags).sort();
		if (tk.length > 1) {
			var chips = el('div', 'gsb-lib-chips');
			tk.forEach(function (t) {
				var b = el('button', 'gsb-pat-chip' + (ST.tags.indexOf(t) !== -1 ? ' is-active' : ''), '<span>' + esc(t) + '</span><small>' + tags[t] + '</small>');
				b.type = 'button';
				b.addEventListener('click', function () { var i = ST.tags.indexOf(t); if (i === -1) ST.tags.push(t); else ST.tags.splice(i, 1); drawResults(); });
				chips.appendChild(b);
			});
			box.appendChild(chips);
		}
		// A swap keeps the block's place in the page, so only looks of the same kind (section, container, widget) are offered.
		var swapRole = ST.swap ? ((M.bySlug[(ST.swap.getAttribute('data-gsb-tpl') || '').split('@')[0]] || {}).role || '') : '';
		var list = sortList(all.filter(function (v) { return (!swapRole || v.role === swapRole) && matches(v, ST.q) && ST.tags.every(function (t) { return (v.tags || []).indexOf(t) !== -1; }); }));
		box.appendChild(grid(list, 'No ' + f.name.toLowerCase() + ' match that. Clear the search or the tags.'));
	}
	function drawSearch(box) {
		var list = sortList(M.variants.filter(function (v) { return matches(v, ST.q) && !(ST.swap && v.role === 'page'); }));
		box.appendChild(el('div', 'gsb-h', list.length + ' match' + (list.length === 1 ? '' : 'es')));
		box.appendChild(grid(list, 'Nothing matches “' + ST.q + '”. Try a block type such as hero, pricing or form.'));
	}
	function drawSaved(box) {
		if (!SAVED) {
			box.appendChild(el('p', 'gsb-empty', 'Loading your saved sections…'));
			B.api('library/saved').then(function (l) { SAVED = l || []; drawResults(); }).catch(function () { SAVED = []; drawResults(); });
			return;
		}
		var q = ST.q.trim().toLowerCase(), list = SAVED.filter(function (p) { return !q || p.name.toLowerCase().indexOf(q) !== -1; });
		box.appendChild(el('div', 'gsb-h', 'Saved on this site'));
		if (!list.length) { box.appendChild(el('p', 'gsb-empty', 'Select a section and choose “Save as pattern” to reuse it on any page of this site.')); return; }
		var g = el('div', 'gsb-lib-grid');
		list.forEach(function (p) {
			var role = /^\s*<section/i.test(p.html) ? 'section' : 'container';
			var t = el('div', 'gsb-lib-tile is-saved');
			t.setAttribute('role', 'button');
			t.tabIndex = 0;
			t.innerHTML = '<div class="gsb-lib-thumb gsb-lib-thumb--icon">' + ic(role === 'section' ? 'section' : 'container') + '<span>Saved ' + role + '</span></div>' +
				'<div class="gsb-lib-tile-ft"><div class="gsb-lib-tile-nm"><b></b></div><div class="gsb-lib-tile-acts"><button type="button" data-act="del" aria-label="Delete">' + ic('trash') + '</button></div></div>' +
				'<span class="gsb-lib-tile-cta">' + ic('plus') + 'Click or drag</span>';
			t.querySelector('b').textContent = p.name;
			var del = t.querySelector('[data-act="del"]');
			del.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
			del.addEventListener('click', function (e) {
				e.stopPropagation();
				if (!window.confirm('Delete the saved section “' + p.name + '”?')) return;
				B.api('library/saved/' + p.id, { method: 'DELETE' }).then(function () { SAVED = SAVED.filter(function (x) { return x.id !== p.id; }); drawResults(); }).catch(function (er) { toast(er.message); });
			});
			var src = function () { return { key: null, html: p.html, label: p.name, role: role }; };
			B.drag(t, src, function () { B.insertHtml(p.html, role, '', p.name); });
			g.appendChild(t);
		});
		box.appendChild(g);
	}
	function drawResults() {
		if (!resultsEl) return;
		// A new view starts at the top; a redraw of the same view (search, sort, favourite) keeps its place.
		var viewKey = ST.sub + '|' + ST.view + '|' + ST.fam + '|' + (ST.swap ? 1 : 0);
		var keep = bodyEl && viewKey === lastView ? bodyEl.scrollTop : 0;
		lastView = viewKey;
		resultsEl.innerHTML = '';
		if (!M) {
			resultsEl.appendChild(el('div', 'gsb-lib-state', ERR ? '<b>The block library could not be loaded.</b><p>' + esc(ERR) + '</p><button type="button" class="gsb-lib-btn is-primary">Try again</button>' : '<span class="gsb-lib-spin"></span><p>Loading the block library…</p>'));
			var rb = resultsEl.querySelector('button');
			if (rb) rb.addEventListener('click', function () { ERR = ''; drawResults(); loadManifest(true).catch(function () {}); });
			return;
		}
		if (ST.swap) resultsEl.appendChild(swapBanner());
		if (ST.sub === 'fav') {
			var fl = sortList(FAVS.map(function (s) { return M.bySlug[s]; }).filter(Boolean).filter(function (v) { return matches(v, ST.q); }));
			resultsEl.appendChild(el('div', 'gsb-h', 'Favourites'));
			resultsEl.appendChild(grid(fl, 'Star a block to keep it here.'));
		} else if (ST.sub === 'recent') {
			var rl = RECENT.map(function (s) { return M.bySlug[s]; }).filter(Boolean).filter(function (v) { return matches(v, ST.q); });
			resultsEl.appendChild(el('div', 'gsb-h', 'Recently used'));
			resultsEl.appendChild(grid(rl, 'Blocks you add show here.'));
		} else if (ST.sub === 'saved') {
			drawSaved(resultsEl);
		} else if (ST.view === 'family') {
			drawFamily(resultsEl);
		} else if (ST.view === 'search') {
			drawSearch(resultsEl);
		} else {
			drawHome(resultsEl);
		}
		if (bodyEl) bodyEl.scrollTop = keep;
	}
	function render(body) {
		bodyEl = body;
		body.innerHTML = '';
		var wrap = el('div', 'gsb-lib' + (ST.sub === 'saved' ? ' is-saved' : ''));
		wrap.appendChild(toolbar());
		var split = el('div', 'gsb-lib-split');
		resultsEl = el('div', 'gsb-lib-results');
		split.appendChild(resultsEl);
		if (peekRO) { peekRO.disconnect(); peekRO = null; }
		var keepSlug = peekSlug;
		peekSlug = '';
		split.appendChild(makePeek());
		wrap.appendChild(split);
		if (CFG.canManage && CFG.registry) {
			var ft = el('div', 'gsb-lib-admin', ic('sliders') + '<span>You manage this library.</span><button type="button" class="gsb-lib-drafts" aria-pressed="' + (DRAFTS ? 'true' : 'false') + '">' + (DRAFTS ? 'Hide drafts' : 'Show drafts') + '</button><a href="' + esc((CFG.editUrl || '').replace(/post\.php.*$/, 'edit.php?post_type=gsb_template')) + '" target="_blank" rel="noopener">Edit templates</a>');
			ft.querySelector('.gsb-lib-drafts').addEventListener('click', function () {
				DRAFTS = !DRAFTS;
				try { sessionStorage.setItem('gsbLibDrafts', DRAFTS ? '1' : '0'); } catch (e) { /* this view only */ }
				M = null; LOADING = null; VC = {};
				if (!DRAFTS) { try { var c0 = JSON.parse(localStorage.getItem(LS) || 'null'); if (c0 && c0.m) setManifest(c0.m); } catch (e) { /* refetch below */ } }
				loadManifest(true).catch(function () {});
				if (B) B.renderLeft();
			});
			wrap.appendChild(ft);
		}
		body.appendChild(wrap);
		drawResults();
		layoutPeek();
		if (keepSlug && M && M.bySlug[keepSlug] && wide() && ST.sub !== 'saved') showPeek(keepSlug, false);
		if (!M && !LOADING) loadManifest().catch(function () {});
	}
	function tabs() {
		return [['browse', 'Browse'], ['fav', 'Favourites'], ['recent', 'Recent'], ['saved', 'Saved']].map(function (t) {
			var n = t[0] === 'fav' ? FAVS.length : 0;
			return '<button type="button" role="tab" data-subtab="' + t[0] + '" aria-selected="' + (ST.sub === t[0]) + '">' + t[1] + (n ? ' <small class="gsb-lib-tabn">' + n + '</small>' : '') + '</button>';
		}).join('');
	}
	function refresh() {
		var S = GS && GS.state;
		if (S && S.left && S.leftTab === 'library') B.renderLeft();
	}
	function banner() {
		var d = el('div', 'gsb-lib-banner');
		var n = M ? M.variants.length : 0, fams = M ? (M.families || []).filter(function (f) { return variantsOf(f.slug).length; }).length : 0;
		d.innerHTML = '<span class="gsb-lib-banner-ic">' + ic('spark') + '</span><span class="gsb-lib-banner-tx"><b>Canvas Library</b><small>' + n + ' designed blocks in ' + fams + ' families. Each one comes with settings to match your site.</small></span><button type="button" class="gsb-lib-btn is-primary">Open the library</button>';
		d.querySelector('button').addEventListener('click', function () { ST.sub = 'browse'; ST.view = 'home'; B.openLeft('library'); });
		return d;
	}

	/* ------------------------------------------------------------------ public */

	window.GSB_LIB = {
		ready: function (gs) {
			if (GS === gs) return;
			GS = gs;
			B = gs.lib;
			loadManifest().catch(function () {});
		},
		hasManifest: function () { return !!(M && M.variants && M.variants.length); },
		tabs: tabs,
		render: render,
		banner: banner,
		subtab: function (id) { ST.sub = id; if (id !== 'browse') ST.swap = null; if (id === 'saved') SAVED = null; hidePeek(); B.renderLeft(); },
		go: function (view, fam) { ST.sub = 'browse'; ST.view = view || 'home'; if (fam) ST.fam = fam; refresh(); },
		cached: function (slug) { return VC[slug] || null; },
		get: get,
		manifest: function () { return M; },
		state: function () { return { sub: ST.sub, view: ST.view, fam: ST.fam, q: ST.q, sort: ST.sort, swapping: !!ST.swap }; },
		familyName: function (slug) { var f = famOf(slug); return f ? f.name : ''; },
		search: function (q, fam) { if (!M) return []; return sortList(M.variants.filter(function (v) { return (!fam || v.family === fam) && matches(v, q || ''); })); },
		insert: function (slug) { return loadManifest().then(function () { return addVariant(slug); }); },
		used: used,
		swap: function (root) {
			if (!root) return;
			var slug = (root.getAttribute('data-gsb-tpl') || '').split('@')[0];
			ST.swap = root;
			ST.sub = 'browse';
			ST.view = 'family';
			ST.fam = slug.split('/')[0];
			ST.q = '';
			ST.tags = [];
			var S = GS.state;
			if (S.left && S.leftTab === 'library') B.renderLeft(); else B.openLeft('library');
		},
		upgrade: function (root) {
			var slug = (root.getAttribute('data-gsb-tpl') || '').split('@')[0];
			get(slug, true).then(function (v) { B.swapHtml(root, v); toast('Updated to the newest version. Your words and images stayed.'); }).catch(function (e) { toast(e.message); });
		},
		invalidateSaved: function () { SAVED = null; }
	};
	if (window.gsBuilder && window.gsBuilder.lib) window.GSB_LIB.ready(window.gsBuilder);
}());
