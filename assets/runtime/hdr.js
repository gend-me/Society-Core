/* Canvas Library headers (runtime module "hdr", round 6b). Markup from a template:
 *   <section class="gs-hdr" [data-gs-hdr-sticky="yes"]> … <button type="button" class="gs-hdr__toggle" data-gs-hdr-toggle
 *     aria-label="Menu"></button> <div class="gs-hdr__panel"> links and buttons </div> … </section>
 * Phones: the toggle opens and closes the panel (Esc, a link click or a click outside closes it); aria-expanded follows.
 * Sticky headers stay at the top and take the class is-scrolled once the page moves. */
(function () {
	'use strict';
	var D = document;
	function close(h) { h.classList.remove('is-open'); var t = h.querySelector('[data-gs-hdr-toggle]'); if (t) t.setAttribute('aria-expanded', 'false'); }
	function init(root) {
		root = root || D;
		root.querySelectorAll('.gs-hdr').forEach(function (h, i) {
			if (h.__gsh) return;
			h.__gsh = 1;
			var t = h.querySelector('[data-gs-hdr-toggle]'), p = h.querySelector('.gs-hdr__panel');
			if (t && p) {
				if (!p.id) p.id = 'gs-hdr-panel-' + i;
				t.setAttribute('aria-controls', p.id);
				t.setAttribute('aria-expanded', 'false');
				if (!t.getAttribute('aria-label')) t.setAttribute('aria-label', 'Menu');
				t.addEventListener('click', function (e) {
					e.preventDefault();
					var on = !h.classList.contains('is-open');
					h.classList.toggle('is-open', on);
					t.setAttribute('aria-expanded', on ? 'true' : 'false');
					if (on) { var f = p.querySelector('a,button'); if (f) f.focus({ preventScroll: true }); }
				});
				p.addEventListener('click', function (e) { if (e.target.closest('a')) close(h); });
			}
			if (h.getAttribute('data-gs-hdr-sticky') === 'yes') {
				var tick = function () { h.classList.toggle('is-scrolled', (window.scrollY || 0) > 8); };
				window.addEventListener('scroll', tick, { passive: true });
				tick();
			}
		});
	}
	D.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') return;
		D.querySelectorAll('.gs-hdr.is-open').forEach(function (h) { close(h); var t = h.querySelector('[data-gs-hdr-toggle]'); if (t) t.focus(); });
	});
	D.addEventListener('click', function (e) {
		D.querySelectorAll('.gs-hdr.is-open').forEach(function (h) { if (!h.contains(e.target)) close(h); });
	});
	window.gsHdrInit = init;
	if (D.readyState !== 'loading') init(); else D.addEventListener('DOMContentLoaded', function () { init(); });
})();
