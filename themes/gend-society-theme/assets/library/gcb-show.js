/**
 * Canvas Blocks on gend.me: the gallery ([gend_template_gallery]) and the template showcase ([gend_template_showcase]).
 * Settings preview writes the same way as the canvas editor's Template settings (builder.js tplRead / tplWrite).
 */
(function () {
	'use strict';

	function $(s, r) { return (r || document).querySelector(s); }
	function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
	function pressed(group, btn) { $$('button', group).forEach(function (b) { b.setAttribute('aria-pressed', String(b === btn)); }); }
	function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function reEsc(s) { return String(s).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }

	/* ------------------------------------------------------------------ gallery */

	// Every card is in the JSON beside the grid; the page holds the first batch. Filters: a type tab (group), then a
	// family chip inside it, and the search words. State lives in the URL so Back and shared links work.
	function gallery(root) {
		var dataEl = $('.gcb-gal-data', root);
		if (!dataEl) return;
		var D;
		try { D = JSON.parse(dataEl.textContent); } catch (err) { return; }
		var grid = $('.gcb-grid', root), empty = $('.gcb-gal-empty', root), input = $('.gcb-search input', root);
		var more = $('.gcb-gal-more', root), count = $('.gcb-gal-count', root), chipsBox = $('.gcb-chips', root);
		var archive = root.closest('.gcb-archive'), h1 = archive && $('h1', archive), crumb = archive && $('.gcb-post-crumb', archive);
		var preset = root.getAttribute('data-family') || '', home = location.pathname;
		var links = {};
		$$('.gcb-chip[data-fam]', root).forEach(function (a) { if (a.getAttribute('data-fam')) links[a.getAttribute('data-fam')] = a.href; });
		var famName = function (f) { return D.fams[f] ? D.fams[f].n : f; };
		var famGroup = function (f) { return D.fams[f] ? D.fams[f].g : ''; };
		D.cards.forEach(function (c) { c.hay = (c.n + ' ' + famName(c.f) + ' ' + (D.groups[famGroup(c.f)] || '') + ' ' + c.k + (c.r ? ' page full page' : '')).toLowerCase(); });

		var st = { group: '', fam: '', q: '', sort: root.getAttribute('data-sort') || 'popular', scheme: 'dark', n: 0 };
		var list = [];

		// On an archive the family is in the path (/category/canvas-blocks/canvas-tabs/).
		function pathFam() {
			for (var f in links) if (new URL(links[f], location.href).pathname === location.pathname) return f;
			return '';
		}
		function fromUrl() {
			var u = new URLSearchParams(location.search);
			var fam = u.has('family') ? u.get('family') : (pathFam() || (location.pathname === home ? preset : ''));
			st.fam = D.fams[fam] ? fam : '';
			var g = u.get('group') || '';
			st.group = st.fam ? famGroup(st.fam) : (D.groups[g] ? g : '');
			st.q = u.get('q') || '';
			var s = u.get('sort');
			st.sort = s === 'new' || s === 'name' || s === 'popular' ? s : (root.getAttribute('data-sort') || 'popular');
			if (input) input.value = st.q;
		}
		function toUrl(push) {
			var base = location.href;
			if (archive && st.fam && links[st.fam]) base = links[st.fam];
			else if (archive) base = D.gallery;
			var u = new URL(base, location.href);
			['family', 'group', 'q', 'sort'].forEach(function (k) { u.searchParams.delete(k); });
			if (st.fam && !(archive && links[st.fam])) u.searchParams.set('family', st.fam);
			if (!st.fam && st.group) u.searchParams.set('group', st.group);
			if (st.q.trim()) u.searchParams.set('q', st.q.trim());
			if (st.sort !== (root.getAttribute('data-sort') || 'popular')) u.searchParams.set('sort', st.sort);
			if (u.href === location.href) return;
			// Keep the state already there: WordPress's Interactivity API reloads the page on Back when its id is missing.
			history[push ? 'pushState' : 'replaceState'](Object.assign({}, history.state, { gcb: 1 }), '', u);
		}

		function thumb(u) { return !u ? '' : /^(https?:)?\//.test(u) ? u : D.thumbs + u; }
		function cardHtml(c) {
			var dark = thumb(c.d), light = thumb(c.l) || dark;
			var img = dark ? '<img src="' + esc(st.scheme === 'light' ? light : dark) + '" data-dark="' + esc(dark) + '" data-light="' + esc(light) + '" alt="" loading="lazy" decoding="async" width="480" height="300">' : '<span class="gcb-card-blank"></span>';
			var pop = c.u > 0 ? '<span class="gcb-card-pop">' + c.u.toLocaleString() + (c.u === 1 ? ' use' : ' uses') + ' this month</span>' : '';
			return '<article class="gcb-card" data-slug="' + esc(c.s) + '"><span class="gcb-card-shot">' + img + (c.r ? '<span class="gcb-card-tag">Full page</span>' : '') + '</span>'
				+ '<span class="gcb-card-meta"><a class="gcb-card-name" href="' + esc(c.p) + '">' + esc(c.n) + '</a><span class="gcb-card-fam">' + esc(famName(c.f)) + '</span>' + pop + '</span>'
				+ '<button type="button" class="gcb-card-peek" data-peek="' + esc(c.s) + '">' + EYE + '<span>Quick look<span class="screen-reader-text">: ' + esc(c.n) + '</span></span></button></article>';
		}

		function compute() {
			var words = st.q.trim().toLowerCase().split(/\s+/).filter(Boolean);
			list = D.cards.filter(function (c) {
				if (st.fam ? c.f !== st.fam : (st.group && famGroup(c.f) !== st.group)) return false;
				return words.every(function (w) { return c.hay.indexOf(w) !== -1; });
			});
			list.sort(function (a, b) {
				if (st.sort === 'name') return a.n.localeCompare(b.n);
				var d = String(b.t).localeCompare(String(a.t));
				return st.sort === 'new' ? d : ((b.u - a.u) || d);
			});
		}
		function render(reset) {
			var from = reset ? 0 : st.n, to = Math.min(list.length, from + D.batch);
			var html = list.slice(from, to).map(cardHtml).join('');
			if (reset) grid.innerHTML = html; else grid.insertAdjacentHTML('beforeend', html);
			st.n = to;
			more.hidden = st.n >= list.length;
			empty.hidden = list.length > 0;
			count.textContent = list.length.toLocaleString() + (list.length === 1 ? ' block' : ' blocks') + (st.q.trim() ? ' for “' + st.q.trim() + '”' : '');
		}
		function controls() {
			$$('.gcb-type', root).forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-group') === st.group)); });
			chipsBox.hidden = !st.group;
			$$('.gcb-chip', chipsBox).forEach(function (a) {
				var f = a.getAttribute('data-fam');
				a.hidden = f ? famGroup(f) !== st.group : a !== allChip(st.group);
				if ((f && f === st.fam) || (!f && !st.fam && !a.hidden)) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
			});
			$$('.gcb-gal-bar .gcb-seg button[data-sort]', root).forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-sort') === st.sort)); });
			if (h1) {
				h1.textContent = st.fam ? famName(st.fam) + ' blocks' : (st.group ? D.groups[st.group] + ' blocks' : 'Canvas Blocks');
				if (crumb) crumb.hidden = !st.fam && !st.group;
			}
		}
		// The "All" chip of each group sits just before that group's first family chip.
		function allChip(g) {
			var all = $$('.gcb-chip', chipsBox), first = all.filter(function (a) { return famGroup(a.getAttribute('data-fam')) === g; })[0];
			var i = all.indexOf(first);
			return i > 0 ? all[i - 1] : null;
		}
		function update(push, keepUrl) {
			compute();
			controls();
			render(true);
			if (!keepUrl) toUrl(push);
		}

		root.addEventListener('click', function (e) {
			var t = e.target;
			var type = t.closest('.gcb-type');
			if (type) { st.group = type.getAttribute('data-group') || ''; st.fam = ''; update(true); return; }
			var chip = t.closest('.gcb-chip');
			if (chip && !e.metaKey && !e.ctrlKey && !e.shiftKey && e.button === 0) {
				e.preventDefault();
				st.fam = chip.getAttribute('data-fam') || '';
				update(true);
				return;
			}
			var peekBtn = t.closest('[data-peek]');
			if (peekBtn) { peek.open(peekBtn.getAttribute('data-peek')); return; }
			if (t.closest('.gcb-gal-more button')) {
				var before = st.n;
				render(false);
				var next = grid.children[before];
				var a = next && $('.gcb-card-name', next);
				if (a) a.focus({ preventScroll: true });
				return;
			}
			var b = t.closest('.gcb-gal-bar .gcb-seg button');
			if (!b) return;
			if (b.hasAttribute('data-sort')) { st.sort = b.getAttribute('data-sort'); update(false); }
			if (b.hasAttribute('data-scheme')) {
				pressed(b.parentNode, b);
				st.scheme = b.getAttribute('data-scheme');
				schemeImgs(grid, st.scheme);
			}
		});
		if (input) {
			input.addEventListener('input', function () { st.q = input.value; update(false); });
			input.addEventListener('keydown', function (e) { if (e.key === 'Escape' && input.value) { input.value = ''; st.q = ''; update(false); } });
		}
		window.addEventListener('popstate', function () { fromUrl(); update(false, true); });

		/* Quick look: the block's live preview page in a modal, stepping through the current list. */
		var dlg = $('.gcb-peek', root), frame = dlg && $('.gcb-show-frame', dlg), ifr = dlg && $('iframe', dlg);
		var peek = { i: -1, scheme: 'dark' };
		peek.src = function (c) {
			var u = new URL(D.show, location.href);
			u.searchParams.set('gsb_canvas', 'show');
			u.searchParams.set('gsb_lib', c.s);
			u.searchParams.set('scheme', peek.scheme);
			return u.href;
		};
		peek.show = function (i) {
			if (!list.length) return;
			peek.i = (i + list.length) % list.length;
			var c = list[peek.i];
			$('#gcb-peek-title', dlg).textContent = c.n;
			$('.gcb-peek-fam', dlg).textContent = famName(c.f);
			$('.gcb-peek-open', dlg).href = c.p;
			$('.gcb-peek-pos', dlg).textContent = (peek.i + 1) + ' / ' + list.length;
			ifr.title = 'Live preview: ' + c.n;
			ifr.src = peek.src(c);
		};
		peek.open = function (slug) {
			if (!dlg) return;
			var i = list.findIndex(function (c) { return c.s === slug; });
			if (i === -1) return;
			peek.scheme = st.scheme;
			$$('[data-pscheme]', dlg).forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-pscheme') === peek.scheme)); });
			peek.show(i);
			if (!dlg.open) dlg.showModal();
		};
		if (dlg) {
			dlg.addEventListener('click', function (e) {
				var t = e.target;
				if (t.closest('.gcb-peek-x')) { dlg.close(); return; }
				var step = t.closest('[data-step]');
				if (step) { peek.show(peek.i + Number(step.getAttribute('data-step'))); return; }
				var dev = t.closest('[data-dev]');
				if (dev && dev.tagName === 'BUTTON') { pressed(dev.parentNode, dev); frame.setAttribute('data-dev', dev.getAttribute('data-dev')); return; }
				var ps = t.closest('[data-pscheme]');
				if (ps) { pressed(ps.parentNode, ps); peek.scheme = ps.getAttribute('data-pscheme'); peek.show(peek.i); }
			});
			dlg.addEventListener('keydown', function (e) {
				if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
					if (e.target.closest && e.target.closest('input, select, textarea')) return;
					e.preventDefault();
					peek.show(peek.i + (e.key === 'ArrowRight' ? 1 : -1));
				}
			});
			// Back on the card it came from, and the preview stops loading.
			dlg.addEventListener('close', function () {
				ifr.removeAttribute('src');
				var c = list[peek.i], card = c && grid.querySelector('.gcb-card[data-slug="' + (window.CSS && CSS.escape ? CSS.escape(c.s) : c.s) + '"] .gcb-card-peek');
				if (card) card.focus({ preventScroll: false });
			});
			// Click outside to close where <dialog closedby> is not supported yet.
			if (!('closedBy' in HTMLDialogElement.prototype)) {
				dlg.addEventListener('click', function (e) {
					if (e.target !== dlg) return;
					var r = dlg.getBoundingClientRect();
					if (r.top <= e.clientY && e.clientY <= r.top + r.height && r.left <= e.clientX && e.clientX <= r.left + r.width) return;
					dlg.close();
				});
			}
		}

		// Start: the page already shows the first batch for its own family; anything else in the URL redraws.
		fromUrl();
		compute();
		controls();
		if (st.fam !== preset || st.q || st.group !== (preset ? famGroup(preset) : '') || st.sort !== (root.getAttribute('data-sort') || 'popular')) render(true);
		else {
			st.n = grid.children.length;
			more.hidden = st.n >= list.length;
		}
	}

	var EYE = '<svg class="gcb-i" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';

	function schemeImgs(root, scheme) {
		$$('img[data-dark]', root).forEach(function (img) { img.src = img.getAttribute(scheme === 'light' ? 'data-light' : 'data-dark'); });
	}

	/* ------------------------------------------------------------------ settings (same rules as the canvas) */

	function targets(root, t) {
		var sel = t && (t.sel || ['text', 'href', 'src'].map(function (k) { return typeof t[k] === 'string' ? t[k] : ''; }).filter(Boolean)[0]);
		if (!sel || sel === ':root') return [root];
		var list;
		try { list = $$(sel, root); } catch (err) { return []; }
		if (root.matches && root.matches(sel)) list.unshift(root);
		return list;
	}
	function read(root, f) {
		var t = f.target || {}, els = targets(root, t), e0 = els[0];
		if (!e0) return '';
		if (t.var) return root.style.getPropertyValue(t.var).trim();
		if (t.prop) return e0.style.getPropertyValue(t.prop) || '';
		if (t.props) return e0.style.getPropertyValue(t.props[0]) || '';
		if (t.attr) return e0.getAttribute(t.attr) || '';
		if (t.class && t.class.prefix) { var m = (e0.getAttribute('class') || '').match(new RegExp('(?:^|\\s)' + reEsc(t.class.prefix) + '([\\w-]+)')); return m ? m[1] : ''; }
		if (t.text) return e0.textContent;
		return '';
	}
	function write(root, f, v) {
		var t = f.target || {}, els = targets(root, t), unit = f.unit || '';
		var val = (v === '' || v === null || v === undefined) ? '' : String(v);
		if (val !== '' && unit && /^-?\d/.test(val) && !/[a-z%]$/i.test(val)) val += unit;
		if (f.map === 'cols') { var n = parseInt(val, 10); val = n > 0 ? 'repeat(' + n + ', minmax(0, 1fr))' : ''; }
		if (t.var) { if (val === '') root.style.removeProperty(t.var); else root.style.setProperty(t.var, val); }
		else if (t.prop || t.props) { (t.props || [t.prop]).forEach(function (p) { els.forEach(function (e) { if (val === '') e.style.removeProperty(p); else e.style.setProperty(p, val); }); }); }
		else if (t.attr) {
			var on = t.on !== undefined ? t.on : 'yes', off = t.off !== undefined ? t.off : 'no';
			els.forEach(function (e) {
				if (f.type === 'toggle') { if (v) e.setAttribute(t.attr, on); else if (off === null || off === '') e.removeAttribute(t.attr); else e.setAttribute(t.attr, off); }
				else if (val === '') e.removeAttribute(t.attr); else e.setAttribute(t.attr, val);
			});
		}
		else if (t.class && t.class.prefix) {
			els.forEach(function (e) {
				var c = (e.getAttribute('class') || '').replace(new RegExp('(^|\\s)' + reEsc(t.class.prefix) + '[\\w-]+', 'g'), '$1').replace(/\s+/g, ' ').trim();
				e.setAttribute('class', (c + (val ? ' ' + t.class.prefix + val : '')).trim());
			});
		}
		else if (t.text) { els.forEach(function (e) { e.textContent = val; }); }
	}
	function opts(f) { return (f.options || []).map(function (o) { return Array.isArray(o) ? [String(o[0]), String(o[1] !== undefined ? o[1] : o[0])] : [String(o), String(o)]; }); }
	var EDITABLE = { select: 1, seg: 1, segmented: 1, range: 1, toggle: 1, text: 1 };

	/* ------------------------------------------------------------------ showcase */

	function showcase(root) {
		var cfg;
		try { cfg = JSON.parse(root.getAttribute('data-gcb-show')); } catch (err) { return; }
		var nonce = root.getAttribute('data-nonce') || '';
		var box = $('.gcb-show-frame', root), frame = $('iframe', root), status = $('.gcb-show-status', root), panel = $('.gcb-show-settings', root);
		var scheme = 'dark', variant = null, values = {}, busy = false;

		function say(msg, bad) { status.textContent = msg || ''; status.classList.toggle('is-bad', !!bad); }
		function src() { var u = new URL(cfg.preview, location.href); u.searchParams.set('scheme', scheme); return u.toString(); }
		function tplRoot(doc) { return doc && (doc.querySelector('[data-gsb-tpl]') || (doc.body && doc.body.firstElementChild)); }
		function changed() { return Object.keys(values).length > 0; }

		window.addEventListener('message', function (e) {
			if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data || typeof e.data.gslShowHeight !== 'number') return;
			frame.style.height = Math.max(160, Math.min(20000, e.data.gslShowHeight)) + 'px'; // 2026-12-22: 5000 cut full pages short (vh loop fixed in the frame)
		});
		frame.addEventListener('load', function () {
			var r = tplRoot(frame.contentDocument);
			if (r && variant && changed()) applyAll(r);
		});

		$('.gcb-show-bar', root).addEventListener('click', function (e) {
			var b = e.target.closest('button');
			if (!b) return;
			pressed(b.parentNode, b);
			if (b.hasAttribute('data-dev')) box.setAttribute('data-dev', b.getAttribute('data-dev'));
			if (b.hasAttribute('data-scheme') && b.getAttribute('data-scheme') !== scheme) { scheme = b.getAttribute('data-scheme'); frame.src = src(); schemeImgs(root, scheme); }
		});

		function openAuth(kind) {
			if (window.GendGuestAuth && typeof window.GendGuestAuth.open === 'function') { window.GendGuestAuth.open(kind); return; }
			location.href = kind === 'login' ? '/wp-login.php?redirect_to=' + encodeURIComponent(location.href) : cfg.register;
		}
		root.addEventListener('click', function (e) {
			var a = e.target.closest('[data-auth]');
			if (a) { e.preventDefault(); openAuth(a.getAttribute('data-auth')); }
		});

		$('.gcb-show-actions', root).addEventListener('click', function (e) {
			var b = e.target.closest('.gcb-act');
			if (!b) return;
			var act = b.getAttribute('data-act');
			if (!cfg.member) {
				try { localStorage.setItem('gcbPending', JSON.stringify({ slug: cfg.slug, act: act, t: Date.now() })); } catch (err) { /* private mode */ }
				say('Join free (or sign in) to use this. You will come back to this block.');
				openAuth('register');
				return;
			}
			if (act === 'settings') { toggleSettings(b); return; }
			if (act === 'leo') { askLeo(); return; }
			run(act);
		});

		// Round 7: Ask Leo puts a request about this block in the chat box; the member edits it and sends it.
		// The chat (signed-in members only) listens for gend-studio-tell; the button shows once the chat is here.
		var leoBtn = $('.gcb-act[data-act="leo"]', root);
		if (leoBtn) {
			var tries = 0;
			(function waitChat() {
				if (document.querySelector('aipa-widget')) { leoBtn.hidden = false; return; }
				if (++tries < 20) setTimeout(waitChat, 500);
			})();
		}
		function askLeo() {
			var text = 'Help me use the "' + (cfg.name || cfg.slug) + '" block (' + cfg.slug + ') from the Canvas Blocks library: ';
			window.dispatchEvent(new CustomEvent('gend-studio-tell', { detail: { text: text } }));
			say('Your request is in the chat box. Add what you want, then send it.');
		}

		function getVariant() {
			if (variant) return Promise.resolve(variant);
			return fetch(cfg.variant, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('The template did not load.'); return r.json(); }).then(function (v) { variant = v; return v; });
		}
		function configured(html) {
			if (!changed()) return html;
			var doc = new DOMParser().parseFromString('<!DOCTYPE html><body>' + html, 'text/html');
			var r = tplRoot(doc);
			if (!r) return html;
			applyAll(r);
			return doc.body.innerHTML;
		}
		function applyAll(r) {
			(variant.schema && variant.schema.fields || []).forEach(function (f) { if (Object.prototype.hasOwnProperty.call(values, f.id)) write(r, f, values[f.id]); });
		}
		function fetchKind(kind) {
			return fetch(cfg.download + (cfg.download.indexOf('?') === -1 ? '?' : '&') + 'kind=' + kind + '&source=post', { credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce } })
				.then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j && j.message) || 'That did not work.'); return j; }); });
		}
		function run(act) {
			if (busy) return;
			busy = true;
			say(act === 'page' ? 'Preparing the page…' : 'Copying…');
			Promise.all([fetchKind(act), changed() ? getVariant() : Promise.resolve(variant)]).then(function (res) {
				var j = res[0], text = j.text;
				if (changed() && variant && variant.html) text = text.split(variant.html).join(configured(variant.html));
				if (act === 'page') {
					var a = document.createElement('a');
					a.href = URL.createObjectURL(new Blob([text], { type: 'text/html' }));
					a.download = j.filename || 'block.html';
					document.body.appendChild(a);
					a.click();
					setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
					say('Downloaded ' + a.download + '.');
					return;
				}
				var what = act === 'prompt' ? 'prompt' : 'HTML';
				return (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(text) : Promise.reject())
					.then(function () { say('Copied the ' + what + (changed() ? ' with your settings.' : '.')); })
					.catch(function () { showText(text, what); say(''); });
			}).catch(function (err) { say(err.message, true); }).then(function () { busy = false; });
		}
		function showText(text, what) {
			var d = document.createElement('dialog');
			d.className = 'gcb-dlg';
			d.innerHTML = '<p>Select all and copy the ' + esc(what) + ':</p><textarea readonly rows="14"></textarea><button type="button" class="gcb-act">Close</button>';
			$('textarea', d).value = text;
			$('button', d).addEventListener('click', function () { d.close(); d.remove(); });
			document.body.appendChild(d);
			d.showModal();
			$('textarea', d).select();
		}

		function toggleSettings(btn) {
			var open = panel.hidden;
			panel.hidden = !open;
			btn.setAttribute('aria-expanded', String(open));
			if (open && !panel.firstChild) {
				panel.textContent = 'Loading the settings…';
				getVariant().then(buildSettings).catch(function (err) { panel.textContent = err.message; });
			}
		}
		function buildSettings(v) {
			var fields = (v.schema && v.schema.fields || []).filter(function (f) { return EDITABLE[f.type] && f.id; });
			var doc = new DOMParser().parseFromString('<!DOCTYPE html><body>' + v.html, 'text/html'), base = tplRoot(doc);
			if (!fields.length || !base) { panel.textContent = 'This block has no settings to preview.'; return; }
			var groups = {}, order = [];
			fields.forEach(function (f) { var g = f.group || 'Settings'; if (!groups[g]) { groups[g] = []; order.push(g); } groups[g].push(f); });
			var h = '<p class="gcb-set-note">Changes show in the preview above and go into Copy HTML, Download page and Copy prompt. Nothing is saved.</p><div class="gcb-set-groups">';
			order.forEach(function (g) {
				h += '<fieldset><legend>' + esc(g) + '</legend>';
				groups[g].forEach(function (f) {
					var id = 'gcb-' + cfg.slug.replace(/[^a-z0-9]/g, '-') + '-' + f.id, cur = read(base, f), c = '';
					if (f.type === 'range') {
						var num = parseFloat(cur);
						if (isNaN(num)) num = f.default !== undefined ? f.default : (f.min || 0);
						c = '<input type="range" id="' + id + '" min="' + esc(f.min !== undefined ? f.min : 0) + '" max="' + esc(f.max !== undefined ? f.max : 100) + '" step="' + esc(f.step || 1) + '" value="' + esc(num) + '"><output>' + esc(num) + esc(f.unit || '') + '</output>';
					} else if (f.type === 'toggle') {
						var t = f.target || {}, onv = t.on !== undefined ? t.on : 'yes';
						c = '<input type="checkbox" id="' + id + '"' + (cur === onv ? ' checked' : '') + '>';
					} else if (f.type === 'text') {
						c = '<input type="text" id="' + id + '" value="' + esc(cur.trim()) + '">';
					} else {
						c = '<select id="' + id + '">' + opts(f).map(function (o) { return '<option value="' + esc(o[0]) + '"' + (o[0] === cur ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>';
					}
					h += '<div class="gcb-set" data-f="' + esc(f.id) + '"><label for="' + id + '">' + esc(f.label || f.id) + '</label>' + c + '</div>';
				});
				h += '</fieldset>';
			});
			h += '</div><button type="button" class="gcb-act gcb-set-reset">Reset</button>';
			panel.innerHTML = h;
			var byId = {};
			fields.forEach(function (f) { byId[f.id] = f; });
			panel.addEventListener('input', function (e) {
				var row = e.target.closest('.gcb-set');
				if (!row) return;
				var f = byId[row.getAttribute('data-f')], val = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
				if (f.type === 'range') { var o = $('output', row); if (o) o.textContent = val + (f.unit || ''); }
				values[f.id] = val;
				var r = tplRoot(frame.contentDocument);
				if (r) write(r, f, val);
			});
			$('.gcb-set-reset', panel).addEventListener('click', function () {
				values = {};
				panel.innerHTML = '';
				frame.src = src();
				buildSettings(v);
			});
		}

		// Back from signing up or in: the action they asked for is ready.
		if (cfg.member) {
			try {
				var p = JSON.parse(localStorage.getItem('gcbPending') || 'null');
				if (p && p.slug === cfg.slug && Date.now() - p.t < 7200000) {
					localStorage.removeItem('gcbPending');
					var acts = $('.gcb-show-actions', root);
					acts.classList.add('is-ready');
					acts.scrollIntoView({ block: 'center', behavior: 'smooth' });
					say('Welcome. The copy buttons are ready.');
					if (p.act === 'settings') toggleSettings($('.gcb-act[data-act="settings"]', root));
				}
			} catch (err) { /* private mode */ }
		}
	}

	function boot() {
		$$('.gcb-gal').forEach(gallery);
		$$('[data-gcb-show]').forEach(showcase);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
