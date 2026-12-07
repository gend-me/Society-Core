/* Canvas Library toasts and dismissible alerts (runtime module "toast", round 6b). Markup from a template:
 *   <div class="gs-toast" data-gs-toast-delay="4" data-gs-toast-stay="8" data-gs-toast-pos="bottom-right"
 *        [data-gs-toast-once="yes"] [data-gs-toast-on="click"]> … <a href="#" data-gs-dismiss aria-label="Close"></a></div>
 *     shows by itself after N seconds (or only from a [data-gs-toast-show] button in the same template when
 *     data-gs-toast-on="click"), hides after M seconds (0: stays until closed), at most once per visitor with once=yes.
 *   <div data-gs-dismissible [data-gs-dismiss-remember="yes"]> … <a href="#" data-gs-dismiss aria-label="Close"></a></div>
 *     an alert or announcement bar the visitor can close (remembered on this browser with remember=yes).
 * Toasts move to the end of <body>, stack per corner and announce themselves politely to screen readers. */
(function () {
	'use strict';
	var D = document, stacks = {};
	function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; } return null; }
	function key(el, i) { return 'gsDismiss:' + location.pathname + ':' + (el.getAttribute('data-gs-key') || i); }
	function stack(pos) {
		if (!/^(top|bottom)-(left|right|center)$/.test(pos)) pos = 'bottom-right';
		if (!stacks[pos]) { var s = D.createElement('div'); s.className = 'gs-toast-stack gs-toast-stack--' + pos; D.body.appendChild(s); stacks[pos] = s; }
		return stacks[pos];
	}
	function show(t) {
		if (t.__gstShown) return;
		t.__gstShown = 1;
		var s = stack(t.getAttribute('data-gs-toast-pos') || 'bottom-right');
		if (/^top/.test(s.className.split('--')[1] || '')) s.insertBefore(t, s.firstChild); else s.appendChild(t);
		requestAnimationFrame(function () { t.classList.add('is-in'); });
		if (t.getAttribute('data-gs-toast-once') === 'yes') store(key(t, t.__gstIdx), '1');
		var stay = parseFloat(t.getAttribute('data-gs-toast-stay') || '8');
		if (stay > 0) {
			var left = stay * 1000, started = Date.now(), timer = null;
			var run = function () { started = Date.now(); timer = setTimeout(function () { hide(t); }, left); };
			t.addEventListener('mouseenter', function () { clearTimeout(timer); left -= Date.now() - started; });
			t.addEventListener('mouseleave', run);
			t.addEventListener('focusin', function () { clearTimeout(timer); });
			run();
		}
	}
	function hide(el) {
		el.classList.remove('is-in');
		el.classList.add('is-out');
		setTimeout(function () { el.hidden = true; el.classList.remove('is-out'); el.__gstShown = 0; }, 260);
	}
	function init(root) {
		root = root || D;
		var i = 0;
		root.querySelectorAll('.gs-toast').forEach(function (t) {
			if (t.__gst) return;
			t.__gst = 1;
			t.__gstIdx = 'toast' + (i++);
			t.setAttribute('role', 'status');
			t.setAttribute('aria-live', 'polite');
			var home = t.closest('[data-gsb-tpl]') || t.closest('section');
			if (home) home.querySelectorAll('[data-gs-toast-show]').forEach(function (b) { if (!b.__gstFor) b.__gstFor = t; });
			if (t.getAttribute('data-gs-toast-once') === 'yes' && store(key(t, t.__gstIdx)) === '1') { t.hidden = true; return; }
			D.body.appendChild(t); // out of the page flow until it shows
			if (t.getAttribute('data-gs-toast-on') === 'click') return;
			setTimeout(function () { show(t); }, Math.min(parseFloat(t.getAttribute('data-gs-toast-delay') || '3'), 120) * 1000);
		});
		root.querySelectorAll('[data-gs-dismissible]').forEach(function (a, n) {
			if (a.__gsd) return;
			a.__gsd = 1;
			a.__gsdIdx = 'alert' + n;
			if (a.getAttribute('data-gs-dismiss-remember') === 'yes' && store(key(a, a.__gsdIdx)) === '1') a.hidden = true;
		});
	}
	D.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('[data-gs-toast-show]');
		if (b && b.__gstFor) { e.preventDefault(); var t = b.__gstFor; t.hidden = false; show(t); return; }
		var x = e.target.closest && e.target.closest('[data-gs-dismiss]');
		if (!x) return;
		var el = x.closest('.gs-toast, [data-gs-dismissible]');
		if (!el) return;
		e.preventDefault();
		if (el.hasAttribute('data-gs-dismissible') && el.getAttribute('data-gs-dismiss-remember') === 'yes') store(key(el, el.__gsdIdx), '1');
		hide(el);
	});
	window.gsToastInit = init;
	if (D.readyState !== 'loading') init(); else D.addEventListener('DOMContentLoaded', function () { init(); });
})();
