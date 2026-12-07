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

	function gallery(root) {
		var grid = $('.gcb-grid', root), empty = $('.gcb-gal-empty', root), input = $('.gcb-search input', root);
		var cards = $$('.gcb-card', grid);
		var url = new URLSearchParams(location.search);
		var st = { fam: url.get('family') || root.getAttribute('data-family') || '', q: '', sort: root.getAttribute('data-sort') || 'popular' };
		if (st.fam && !$$('.gcb-chip', root).some(function (b) { return b.getAttribute('data-fam') === st.fam; })) st.fam = '';

		function apply() {
			var q = st.q.trim().toLowerCase(), shown = 0;
			cards.forEach(function (c) {
				var ok = (!st.fam || c.getAttribute('data-fam') === st.fam) && (!q || c.getAttribute('data-name').indexOf(q) !== -1);
				c.hidden = !ok;
				if (ok) shown++;
			});
			empty.hidden = shown > 0;
			$$('.gcb-chip', root).forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-fam') === st.fam)); });
		}
		function order() {
			cards.sort(function (a, b) {
				var d = String(b.getAttribute('data-date')).localeCompare(String(a.getAttribute('data-date')));
				return st.sort === 'new' ? d : ((+b.getAttribute('data-pop') - +a.getAttribute('data-pop')) || d);
			});
			cards.forEach(function (c) { grid.appendChild(c); });
		}
		root.addEventListener('click', function (e) {
			var chip = e.target.closest('.gcb-chip');
			if (chip) {
				st.fam = chip.getAttribute('data-fam') || '';
				var u = new URL(location.href);
				if (st.fam) u.searchParams.set('family', st.fam); else u.searchParams.delete('family');
				history.replaceState(null, '', u);
				apply();
				return;
			}
			var b = e.target.closest('.gcb-seg button');
			if (!b) return;
			pressed(b.parentNode, b);
			if (b.hasAttribute('data-sort')) { st.sort = b.getAttribute('data-sort'); order(); }
			if (b.hasAttribute('data-scheme')) schemeImgs(root, b.getAttribute('data-scheme'));
		});
		if (input) input.addEventListener('input', function () { st.q = input.value; apply(); });
		order();
		apply();
	}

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
			frame.style.height = Math.max(160, Math.min(5000, e.data.gslShowHeight)) + 'px';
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
			run(act);
		});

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
