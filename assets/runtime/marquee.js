/* Canvas Library marquee (runtime module "marquee", round 6e). Markup from a template:
 *   <div class="gs-marquee" [data-gs-marquee-speed="40"] [data-gs-marquee-dir="left|right"] [data-gs-marquee-label="Our clients"]>
 *     <div class="gs-marquee__track"> … logos, words or cards … </div>
 *   </div>
 * Without the script (in the builder's edit canvas, and for visitors who ask for reduced motion) the track is a still
 * row that wraps. The script copies the track enough times to fill the strip (copies are aria-hidden, unfocusable and
 * marked data-gsb-runtime) and scrolls it at data-gs-marquee-speed pixels a second. It pauses on hover and keyboard focus
 * and adds a Pause / Play button, so moving content can always be stopped (WCAG 2.2.2). */
(function () {
	'use strict';
	var D = document;
	var still = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
	function layout(m) {
		var track = m.__gsmqTrack, w = track.scrollWidth;
		if (!w) return;
		m.querySelectorAll('.gs-marquee__rail > .gs-marquee__track[data-gsb-runtime]').forEach(function (c) { c.remove(); });
		var need = Math.max(1, Math.ceil((m.clientWidth * 2) / w));
		for (var i = 0; i < need; i++) {
			var c = track.cloneNode(true);
			c.setAttribute('aria-hidden', 'true');
			c.setAttribute('data-gsb-runtime', '');
			c.querySelectorAll('a,button,[tabindex]').forEach(function (x) { x.setAttribute('tabindex', '-1'); });
			c.querySelectorAll('[id]').forEach(function (x) { x.removeAttribute('id'); });
			m.__gsmqRail.appendChild(c);
		}
		var speed = Math.max(8, Math.min(400, parseFloat(m.getAttribute('data-gs-marquee-speed') || '40') || 40));
		m.style.setProperty('--gs-marquee-dist', '-' + w + 'px');
		m.style.setProperty('--gs-marquee-dur', (w / speed).toFixed(2) + 's');
	}
	function setup(m) {
		if (m.__gsmq) return;
		var track = m.querySelector(':scope > .gs-marquee__track');
		if (!track || !track.children.length) return;
		m.__gsmq = 1;
		var view = D.createElement('div'), rail = D.createElement('div');
		view.className = 'gs-marquee__view';
		rail.className = 'gs-marquee__rail';
		m.insertBefore(view, track);
		view.appendChild(rail);
		rail.appendChild(track);
		m.__gsmqTrack = track;
		m.__gsmqRail = rail;
		if (!m.hasAttribute('role')) m.setAttribute('role', 'region');
		if (!m.hasAttribute('aria-label')) m.setAttribute('aria-label', m.getAttribute('data-gs-marquee-label') || 'Scrolling list');
		var btn = D.createElement('button');
		btn.type = 'button';
		btn.className = 'gs-marquee__toggle';
		btn.setAttribute('data-gsb-runtime', '');
		btn.setAttribute('aria-pressed', 'false');
		btn.innerHTML = '<span class="gs-marquee__sr">Pause scrolling</span>';
		btn.addEventListener('click', function () {
			var off = m.classList.toggle('is-paused');
			btn.setAttribute('aria-pressed', off ? 'true' : 'false');
			btn.firstChild.textContent = off ? 'Play scrolling' : 'Pause scrolling';
		});
		m.appendChild(btn);
		layout(m);
		m.classList.add('is-running');
		if (window.ResizeObserver) {
			var last = m.clientWidth;
			new ResizeObserver(function () { if (Math.abs(m.clientWidth - last) > 40) { last = m.clientWidth; layout(m); } }).observe(m);
		}
	}
	function init(root) {
		if (still.matches) return;
		(root || D).querySelectorAll('.gs-marquee').forEach(setup);
	}
	window.gsMarqueeInit = init;
	if (D.readyState !== 'loading') init(); else D.addEventListener('DOMContentLoaded', function () { init(); });
	if (D.fonts && D.fonts.ready) D.fonts.ready.then(function () { D.querySelectorAll('.gs-marquee.is-running').forEach(layout); });
})();
