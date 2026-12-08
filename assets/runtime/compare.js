/* Canvas Library before and after (runtime module "compare", round 6e). Markup from a template:
 *   <figure class="gs-compare" [data-gs-compare-pos="50"] [data-gs-compare-dir="v"]>
 *     <div class="gs-compare__stage">
 *       <first picture: before> <second picture: after>   (image placeholders or <img>; the order matters, not the classes)
 *       <span class="gs-compare__label gs-compare__label--before">Before</span> <span class="gs-compare__label gs-compare__label--after">After</span>
 *     </div>
 *     <figcaption>…</figcaption>
 *   </figure>
 * Without the script (and in the builder's edit canvas) the two pictures show split at data-gs-compare-pos (CSS). The
 * script lays a range control over the stage: drag anywhere, or use the arrow keys, Home and End, to move the split.
 * The control and the handle it draws are marked data-gsb-runtime (never saved). */
(function () {
	'use strict';
	var D = document;
	function clamp(v) { v = parseFloat(v); return isNaN(v) ? 50 : Math.max(0, Math.min(100, v)); }
	function init(root) {
		(root || D).querySelectorAll('.gs-compare').forEach(function (fig) {
			if (fig.__gscmp) return;
			var stage = fig.querySelector('.gs-compare__stage') || fig;
			if (stage.children.length < 2) return;
			fig.__gscmp = 1;
			var vert = fig.getAttribute('data-gs-compare-dir') === 'v';
			var pos = clamp(fig.getAttribute('data-gs-compare-pos'));
			var handle = D.createElement('span');
			handle.className = 'gs-compare__handle';
			handle.setAttribute('data-gsb-runtime', '');
			handle.setAttribute('aria-hidden', 'true');
			var range = D.createElement('input');
			range.type = 'range';
			range.min = '0';
			range.max = '100';
			range.step = '1';
			range.value = String(Math.round(pos));
			range.className = 'gs-compare__range';
			range.setAttribute('data-gsb-runtime', '');
			range.setAttribute('aria-label', fig.getAttribute('data-gs-compare-label') || 'Move to compare before and after');
			if (vert) range.setAttribute('aria-orientation', 'vertical');
			var set = function (v) { stage.style.setProperty('--gs-compare-pos', clamp(v) + '%'); };
			range.addEventListener('input', function () { set(range.value); });
			stage.appendChild(handle);
			stage.appendChild(range);
			fig.classList.add('is-live');
			set(pos);
		});
	}
	window.gsCompareInit = init;
	if (D.readyState !== 'loading') init(); else D.addEventListener('DOMContentLoaded', function () { init(); });
})();
