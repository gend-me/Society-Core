/* Canvas Library lightbox (runtime module "lightbox", round 6e). Markup from a template:
 *   <div class="gs-lightbox" [data-gs-lightbox-label="Studio photos"]>
 *     <figure data-gs-lb> <img src="…" alt="…"> [<figcaption>…</figcaption>] </figure>   (or <a href="large.jpg" data-gs-lb>)
 *     …
 *   </div>
 * Every [data-gs-lb] inside a .gs-lightbox opens a full-screen viewer of that group: the large picture is the link's
 * address when it points at an image, else data-gs-full, else the picture's own (largest) source. The caption is the
 * item's figcaption, else the picture's alt text. Keys: Esc closes, arrows step, Home and End jump; swipe on touch.
 * The viewer is one <dialog> made by the script (focus stays inside and returns to the picture). Without the script
 * (and in the builder's edit canvas) the pictures are an ordinary gallery. */
(function () {
	'use strict';
	var D = document, dlg = null, items = [], at = 0, back = null;
	var IMG = /\.(jpe?g|png|webp|avif|gif)(\?.*)?$/i;
	function big(item) {
		var img = item.querySelector('img'), href = item.getAttribute('href') || '';
		if (href && IMG.test(href)) return href;
		if (item.getAttribute('data-gs-full')) return item.getAttribute('data-gs-full');
		if (!img) return '';
		var set = img.getAttribute('srcset');
		if (set) {
			var best = '', w = 0;
			set.split(',').forEach(function (p) { var b = p.trim().split(/\s+/), n = parseInt(b[1], 10) || 0; if (n >= w) { w = n; best = b[0]; } });
			if (best) return best;
		}
		return img.currentSrc || img.src;
	}
	function caption(item) {
		var fc = item.querySelector('figcaption'), img = item.querySelector('img');
		return (fc && fc.textContent.trim()) || (img && img.getAttribute('alt')) || '';
	}
	function el(tag, cls, html) { var e = D.createElement(tag); if (cls) e.className = cls; if (html) e.innerHTML = html; return e; }
	function build() {
		dlg = el('dialog', 'gs-lb');
		dlg.setAttribute('aria-label', 'Picture viewer');
		dlg.innerHTML = '<figure class="gs-lb__fig"><img class="gs-lb__img" alt=""><figcaption class="gs-lb__cap"></figcaption></figure>' +
			'<p class="gs-lb__count" aria-live="polite"></p>' +
			'<button type="button" class="gs-lb__btn gs-lb__prev" aria-label="Previous picture"></button>' +
			'<button type="button" class="gs-lb__btn gs-lb__next" aria-label="Next picture"></button>' +
			'<button type="button" class="gs-lb__btn gs-lb__close" aria-label="Close"></button>';
		D.body.appendChild(dlg);
		dlg.querySelector('.gs-lb__prev').addEventListener('click', function () { go(at - 1); });
		dlg.querySelector('.gs-lb__next').addEventListener('click', function () { go(at + 1); });
		dlg.querySelector('.gs-lb__close').addEventListener('click', close);
		dlg.addEventListener('click', function (e) { if (e.target === dlg || e.target.classList.contains('gs-lb__fig')) close(); });
		dlg.addEventListener('close', function () { D.documentElement.classList.remove('gs-lb-lock'); if (back && back.focus) back.focus({ preventScroll: true }); });
		dlg.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight') { e.preventDefault(); go(at + 1); }
			else if (e.key === 'ArrowLeft') { e.preventDefault(); go(at - 1); }
			else if (e.key === 'Home') { e.preventDefault(); go(0); }
			else if (e.key === 'End') { e.preventDefault(); go(items.length - 1); }
		});
		var x0 = null;
		dlg.addEventListener('pointerdown', function (e) { if (e.pointerType !== 'mouse') x0 = e.clientX; });
		dlg.addEventListener('pointerup', function (e) { if (x0 === null) return; var dx = e.clientX - x0; x0 = null; if (Math.abs(dx) > 50) go(at + (dx < 0 ? 1 : -1)); });
	}
	function go(i) {
		if (!items.length) return;
		at = (i + items.length) % items.length;
		var it = items[at], img = dlg.querySelector('.gs-lb__img'), cap = caption(it);
		var src = it.querySelector('img');
		img.src = big(it);
		img.alt = (src && src.getAttribute('alt')) || '';
		dlg.querySelector('.gs-lb__cap').textContent = cap;
		dlg.querySelector('.gs-lb__cap').hidden = !cap;
		dlg.querySelector('.gs-lb__count').textContent = items.length > 1 ? (at + 1) + ' of ' + items.length : '';
		dlg.classList.toggle('is-single', items.length < 2);
	}
	function open(item) {
		var group = item.closest('.gs-lightbox');
		if (!group) return;
		if (!dlg) build();
		items = [].slice.call(group.querySelectorAll('[data-gs-lb]')).filter(function (x) { return !!x.querySelector('img'); });
		if (items.indexOf(item) < 0) return;
		back = item;
		go(items.indexOf(item));
		if (!dlg.open) { if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', ''); }
		D.documentElement.classList.add('gs-lb-lock');
		dlg.querySelector('.gs-lb__close').focus({ preventScroll: true });
	}
	function close() { if (dlg && dlg.open) { if (dlg.close) dlg.close(); else { dlg.removeAttribute('open'); D.documentElement.classList.remove('gs-lb-lock'); } } }
	function init(root) {
		(root || D).querySelectorAll('.gs-lightbox [data-gs-lb]').forEach(function (it) {
			if (it.__gslb || !it.querySelector('img')) return; // a picture not chosen yet (still a placeholder) does not open
			it.__gslb = 1;
			if (it.tagName !== 'A' && it.tagName !== 'BUTTON') {
				it.setAttribute('tabindex', '0');
				it.setAttribute('role', 'button');
			}
			if (!it.hasAttribute('aria-label')) {
				var c = caption(it);
				it.setAttribute('aria-label', 'Open picture' + (c ? ': ' + c : ''));
			}
			it.classList.add('is-lb');
		});
	}
	D.addEventListener('click', function (e) {
		var it = e.target.closest && e.target.closest('.gs-lightbox [data-gs-lb].is-lb');
		if (!it || e.button !== 0 || e.metaKey || e.ctrlKey) return;
		e.preventDefault();
		open(it);
	});
	D.addEventListener('keydown', function (e) {
		if (e.key !== 'Enter' && e.key !== ' ') return;
		var it = e.target.closest && e.target.closest('.gs-lightbox [data-gs-lb].is-lb');
		if (!it || it.tagName === 'A' || it.tagName === 'BUTTON') return;
		e.preventDefault();
		open(it);
	});
	window.gsLightboxInit = init;
	if (D.readyState !== 'loading') init(); else D.addEventListener('DOMContentLoaded', function () { init(); });
})();
