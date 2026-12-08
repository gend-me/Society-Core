/* Canvas Library tooltips (runtime module "tip", round 6e). Tooltips are CSS only (a [data-gs-tip] trigger and its
 * role="tooltip" tip show on hover and keyboard focus); this only lets a visitor dismiss a showing tip with Esc without
 * moving the pointer or focus (WCAG 1.4.13). The tip comes back on the next pointer move or focus change. */
(function () {
	'use strict';
	var D = document, H = D.documentElement;
	function on() { if (H.classList.contains('gs-tip-off')) H.classList.remove('gs-tip-off'); }
	D.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape' || !D.querySelector('[data-gs-tip]')) return;
		H.classList.add('gs-tip-off');
	});
	D.addEventListener('pointermove', on, { passive: true });
	D.addEventListener('focusin', on);
})();
