/* Canvas Library popups (runtime module "modal", round 6b). Markup from a template:
 *   <a href="#" data-gs-modal-open>…</a>                   opens the popup in the same template (or data-gs-modal-open="name")
 *   <div class="gs-modal" data-gs-modal="name" [data-gs-modal-auto="8"] [data-gs-modal-once="yes"]>
 *     <div class="gs-modal__panel"> … <a href="#" class="gs-modal__close" data-gs-modal-close aria-label="Close"></a></div>
 *   </div>
 * The popup moves to the end of <body> (entrance animations put transforms on its ancestors), takes focus, keeps Tab
 * inside, closes on Esc, the backdrop and every [data-gs-modal-close], and gives focus back. Auto popups open after N
 * seconds, at most once per visitor when data-gs-modal-once="yes". The builder's edit canvas runs no page scripts and
 * shows each popup in place so it can be edited. */
(function () {
	'use strict';
	var D = document, open = null, back = null;
	var FOCUS = 'a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select,textarea,[tabindex]:not([tabindex="-1"])';
	function home(el) { return el.closest('[data-gsb-tpl]') || el.closest('section') || D.body; }
	function key(m) { return 'gsModal:' + location.pathname + ':' + (m.getAttribute('data-gs-modal') || m.__gsmIdx); }
	function focusables(m) { return [].slice.call(m.querySelectorAll(FOCUS)).filter(function (x) { return x.offsetParent !== null || x === D.activeElement; }); }
	function show(m, from) {
		if (!m || open === m) return;
		if (open) hide(open, true);
		back = from || D.activeElement;
		open = m;
		m.classList.add('is-open');
		m.removeAttribute('aria-hidden');
		D.documentElement.classList.add('gs-modal-lock');
		var p = m.querySelector('.gs-modal__panel') || m;
		var f = focusables(p);
		(f[0] || p).focus({ preventScroll: true });
		if (m.getAttribute('data-gs-modal-once') === 'yes') { try { localStorage.setItem(key(m), '1'); } catch (e) {} }
	}
	function hide(m, quiet) {
		if (!m) return;
		m.classList.remove('is-open');
		m.setAttribute('aria-hidden', 'true');
		if (open === m) open = null;
		D.documentElement.classList.remove('gs-modal-lock');
		if (!quiet && back && back.focus) back.focus({ preventScroll: true });
	}
	function find(trigger) {
		var name = trigger.getAttribute('data-gs-modal-open');
		if (name) { var byName = D.querySelector('.gs-modal[data-gs-modal="' + name.replace(/["\\]/g, '') + '"]'); if (byName) return byName; }
		return trigger.__gsmFor || null;
	}
	function init(root) {
		root = root || D;
		var idx = 0;
		root.querySelectorAll('.gs-modal').forEach(function (m) {
			if (m.__gsm) return;
			m.__gsm = 1;
			m.__gsmIdx = idx++;
			var h = home(m);
			// Triggers in the same template open this popup when they name none.
			h.querySelectorAll('[data-gs-modal-open]').forEach(function (t) { if (!t.__gsmFor) t.__gsmFor = m; });
			var p = m.querySelector('.gs-modal__panel') || m;
			p.setAttribute('role', 'dialog');
			p.setAttribute('aria-modal', 'true');
			p.setAttribute('tabindex', '-1');
			var title = p.querySelector('h1,h2,h3');
			if (title && !p.getAttribute('aria-label')) { if (!title.id) title.id = 'gsm-' + Math.random().toString(36).slice(2, 9); p.setAttribute('aria-labelledby', title.id); }
			m.setAttribute('aria-hidden', 'true');
			D.body.appendChild(m);
			var auto = parseFloat(m.getAttribute('data-gs-modal-auto') || '');
			if (auto >= 0 && m.hasAttribute('data-gs-modal-auto')) {
				var seen = false;
				try { seen = m.getAttribute('data-gs-modal-once') === 'yes' && localStorage.getItem(key(m)) === '1'; } catch (e) {}
				if (!seen) setTimeout(function () { if (!open) show(m, null); }, Math.min(auto, 120) * 1000);
			}
		});
	}
	D.addEventListener('click', function (e) {
		var t = e.target.closest && e.target.closest('[data-gs-modal-open]');
		if (t) { var m = find(t); if (m) { e.preventDefault(); show(m, t); } return; }
		if (!open) return;
		var c = e.target.closest && e.target.closest('[data-gs-modal-close]');
		if (c && open.contains(c)) { e.preventDefault(); hide(open); return; }
		if (e.target === open) hide(open);
	});
	D.addEventListener('keydown', function (e) {
		if (!open) return;
		if (e.key === 'Escape') { e.preventDefault(); hide(open); return; }
		if (e.key !== 'Tab') return;
		var f = focusables(open.querySelector('.gs-modal__panel') || open);
		if (!f.length) { e.preventDefault(); return; }
		var first = f[0], last = f[f.length - 1];
		if (e.shiftKey && D.activeElement === first) { e.preventDefault(); last.focus(); } else if (!e.shiftKey && D.activeElement === last) { e.preventDefault(); first.focus(); }
	});
	window.gsModalInit = init;
	if (D.readyState !== 'loading') init(); else D.addEventListener('DOMContentLoaded', function () { init(); });
})();
