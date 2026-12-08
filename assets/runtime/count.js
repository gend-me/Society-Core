/* Canvas Library countdowns (runtime module "count", round 6e). Markup from a template:
 *   <div class="gs-count" data-gs-count-to="2027-01-15T09:00:00-05:00" [data-gs-count-end="hide|keep"]>
 *     <span data-gs-count="d">12</span> <span data-gs-count="h">08</span> <span data-gs-count="m">45</span> <span data-gs-count="s">10</span>
 *     <div data-gs-count-live> … shown while counting … </div>
 *     <div data-gs-count-done hidden> … shown once the time has passed … </div>
 *   </div>
 * The numbers in the template are what visitors see until the script runs (and in the builder's edit canvas, which runs
 * no page scripts). Units left out roll into the next larger one that is present (no days: hours can pass 24). When the
 * time passes every unit shows 0, the root gets is-done, [data-gs-count-done] shows and [data-gs-count-live] hides;
 * with data-gs-count-end="hide" the whole countdown hides instead. A date that does not parse leaves the template as is.
 * One timer ticks for every countdown on the page; it rests while the tab is hidden. */
(function () {
	'use strict';
	var D = document, list = [], timer = null;
	var SEC = { d: 86400, h: 3600, m: 60, s: 1 };
	function pad(n, u) { return u === 'd' ? String(n) : (n < 10 ? '0' + n : String(n)); }
	function paint(c) {
		var left = Math.max(0, Math.floor((c.to - Date.now()) / 1000)), rest = left;
		['d', 'h', 'm', 's'].forEach(function (u) {
			var els = c.units[u];
			if (!els.length) return;
			var v = Math.floor(rest / SEC[u]);
			rest -= v * SEC[u];
			var t = pad(v, u);
			els.forEach(function (e) { if (e.textContent !== t) e.textContent = t; });
		});
		if (left === 0 && !c.done) {
			c.done = true;
			c.el.classList.add('is-done');
			c.el.querySelectorAll('[data-gs-count-done]').forEach(function (e) { e.hidden = false; });
			c.el.querySelectorAll('[data-gs-count-live]').forEach(function (e) { e.hidden = true; });
			if (c.el.getAttribute('data-gs-count-end') === 'hide') c.el.hidden = true;
		}
		return !c.done;
	}
	function tick() {
		list = list.filter(paint);
		if (!list.length && timer) { clearInterval(timer); timer = null; }
	}
	function start() { if (!timer && list.length && !D.hidden) timer = setInterval(tick, 1000); }
	function init(root) {
		(root || D).querySelectorAll('.gs-count[data-gs-count-to]').forEach(function (el) {
			if (el.__gsc) return;
			el.__gsc = 1;
			var to = Date.parse(el.getAttribute('data-gs-count-to') || '');
			if (isNaN(to)) return;
			var units = {};
			['d', 'h', 'm', 's'].forEach(function (u) { units[u] = [].slice.call(el.querySelectorAll('[data-gs-count="' + u + '"]')); });
			if (!el.hasAttribute('role')) el.setAttribute('role', 'timer');
			var c = { el: el, to: to, units: units, done: false };
			if (paint(c)) list.push(c);
		});
		start();
	}
	D.addEventListener('visibilitychange', function () {
		if (D.hidden) { if (timer) { clearInterval(timer); timer = null; } } else { tick(); start(); }
	});
	window.gsCountInit = init;
	if (D.readyState !== 'loading') init(); else D.addEventListener('DOMContentLoaded', function () { init(); });
})();
