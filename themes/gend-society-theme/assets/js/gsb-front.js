/**
 * GenD Builder front-end runtime: entrance / exit animations and tilt hover.
 *
 * data-gsb-in="fade-up"        entrance, played when the element scrolls into view
 * data-gsb-in-trigger="load"   play on page load instead of on scroll
 * data-gsb-in-repeat           play every time it comes back into view
 * data-gsb-out="fade"          exit, played when the element scrolls out of view
 * data-gsb-hover="tilt"        3D tilt that follows the pointer
 */
(function () {
	'use strict';
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var seen = new WeakSet();

	function showAll(list) { list.forEach(function (el) { el.classList.add('gsb-is-in'); }); }

	function setup(root) {
		var anims = [].slice.call((root || document).querySelectorAll('[data-gsb-in],[data-gsb-out]')).filter(function (el) {
			if (seen.has(el)) return false;
			seen.add(el);
			return true;
		});
		if (!anims.length) return;
		if (reduce || !('IntersectionObserver' in window)) { showAll(anims); return; }

		// 2026-11-26: a clip reveal starts clipped to nothing, and the browser measures the clipped area, so it never
		// counted as on screen and stayed hidden. Those are watched through their parent (the box they unveil in).
		var watched = new Map();
		var watch = function (el) {
			var by = /^clip/.test(el.getAttribute('data-gsb-in') || '') && el.parentElement ? el.parentElement : el;
			if (!watched.has(by)) watched.set(by, []);
			watched.get(by).push(el);
			io.observe(by);
		};
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (en) {
				var keep = false;
				(watched.get(en.target) || [en.target]).forEach(function (el) {
					if (en.isIntersecting) {
						el.classList.remove('gsb-is-out');
						el.classList.add('gsb-is-in');
						el.__gsbWasIn = true;
						if (el.hasAttribute('data-gsb-out') || el.hasAttribute('data-gsb-in-repeat')) keep = true;
					} else {
						if (el.__gsbWasIn) {
							if (el.hasAttribute('data-gsb-out')) el.classList.add('gsb-is-out');
							if (el.hasAttribute('data-gsb-in-repeat')) el.classList.remove('gsb-is-in');
						}
						keep = true;
					}
				});
				if (!keep) io.unobserve(en.target);
			});
		}, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });

		anims.forEach(function (el) {
			if (!el.hasAttribute('data-gsb-in')) el.classList.add('gsb-is-in');
			if (el.getAttribute('data-gsb-in-trigger') === 'load') {
				requestAnimationFrame(function () { requestAnimationFrame(function () { el.classList.add('gsb-is-in'); el.__gsbWasIn = true; }); });
				if (el.hasAttribute('data-gsb-out')) watch(el);
				return;
			}
			watch(el);
		});
	}

	function tilt() {
		if (reduce || !window.matchMedia('(hover: hover)').matches) return;
		document.addEventListener('pointermove', function (e) {
			var el = e.target && e.target.closest ? e.target.closest('[data-gsb-hover="tilt"]') : null;
			if (!el) return;
			var r = el.getBoundingClientRect();
			var x = (e.clientX - r.left) / r.width - 0.5;
			var y = (e.clientY - r.top) / r.height - 0.5;
			el.style.transform = 'perspective(900px) rotateY(' + (x * 10).toFixed(2) + 'deg) rotateX(' + (y * -10).toFixed(2) + 'deg)';
			if (!el.__gsbTilt) {
				el.__gsbTilt = true;
				el.addEventListener('pointerleave', function () { el.style.transform = ''; }, { passive: true });
			}
		}, { passive: true });
	}

	/*
	 * Scroll motion: data-gsb-scroll='{"r":"view"|"section","m":"scrub"|"play","du":0.8,"sm":0.5,"v":1,"k":[{"t":0,"o":0,"y":"80px","e":"out"},…]}'
	 * k = keyframes. t = progress 0-100 (while the element crosses the view, or through its pinned section).
	 *   o opacity, x/y length (px % vw vh, or "c" = centred on the screen), s scale, r rotate, rx/ry tilt, b blur,
	 *   e = easing into this keyframe: smooth (default), linear, in, out, back (overshoot), hold.
	 * m "scrub" follows the scrollbar (sm = smoothing 0-1, 0 = locked to it); "play" plays the keyframes over du
	 *   seconds once the first keyframe's point is reached, and back when scrolled above it.
	 * v = scrub a video between the first and last keyframe.
	 * Values land in --gsbr-t / --gsbr-o / --gsbr-f, which the stylesheet applies.
	 */
	var M = window.GSBMotion = (function () {
		var DEF = { o: 1, x: 0, y: 0, s: 1, r: 0, rx: 0, ry: 0, b: 0 };
		var EASE = {
			linear: function (f) { return f; },
			smooth: function (f) { return f * f * (3 - 2 * f); },
			'in': function (f) { return f * f * f; },
			out: function (f) { return 1 - Math.pow(1 - f, 3); },
			back: function (f) { var c1 = 1.70158, c3 = c1 + 1; return 1 + c3 * Math.pow(f - 1, 3) + c1 * Math.pow(f - 1, 2); },
			hold: function (f) { return f < 1 ? 0 : 1; }
		};
		function ease(name, f) { return (EASE[name] || EASE.smooth)(f); }
		function len(v) {
			var s = String(v == null ? '' : v).trim();
			if (s === 'c' || s === 'center') return { n: 0, u: 'c' };
			var m = s.match(/^(-?[\d.]+)(px|%|vw|vh)?$/);
			return m ? { n: +m[1], u: m[2] || 'px' } : { n: 0, u: 'px' };
		}
		/** A length in px for this element (so keyframes in different units blend without a jump). */
		function toPx(v, axis, el, win) {
			var l = len(v);
			if (l.u === 'c') {
				// centred on the screen: from the element's layout box (its own transform and any transition don't count)
				var op = el.offsetParent, ob = op ? op.getBoundingClientRect() : { left: 0, top: 0 };
				if (axis === 'x') return win.innerWidth / 2 - (ob.left + (op ? op.clientLeft : 0) + el.offsetLeft + el.offsetWidth / 2);
				return win.innerHeight / 2 - (ob.top + (op ? op.clientTop : 0) + el.offsetTop + el.offsetHeight / 2);
			}
			if (l.u === 'vw') return l.n * win.innerWidth / 100;
			if (l.u === 'vh') return l.n * win.innerHeight / 100;
			if (l.u === '%') return l.n * (axis === 'x' ? el.offsetWidth : el.offsetHeight) / 100;
			return l.n;
		}
		function parse(el) {
			try {
				var d = JSON.parse(el.getAttribute('data-gsb-scroll') || '{}');
				d.k = (d.k || []).slice().sort(function (a, b) { return a.t - b.t; });
				d.r = d.r === 'section' ? 'section' : 'view';
				d.m = d.m === 'play' ? 'play' : 'scrub';
				d.du = +d.du > 0 ? +d.du : 0.8;
				d.sm = d.sm == null ? 0.5 : Math.max(0, Math.min(1, +d.sm || 0));
				return d;
			} catch (e) { return null; }
		}
		function state(d, p, el, win) {
			var k = d.k || [];
			if (!k.length) return null;
			var a = k[0], b = k[k.length - 1];
			for (var i = 0; i < k.length; i++) {
				if (k[i].t <= p) a = k[i];
				if (k[i].t >= p) { b = k[i]; break; }
			}
			var f = b.t === a.t ? 0 : Math.max(0, Math.min(1, (p - a.t) / (b.t - a.t)));
			f = a === b ? 0 : ease(b.e, f);
			var st = {};
			Object.keys(DEF).forEach(function (key) {
				var va = a[key] != null ? a[key] : DEF[key], vb = b[key] != null ? b[key] : DEF[key];
				if (key === 'x' || key === 'y') {
					var pa = toPx(va, key, el, win), pb = a === b ? pa : toPx(vb, key, el, win);
					st[key] = pa + (pb - pa) * f;
				} else st[key] = (+va) + ((+vb) - (+va)) * f;
			});
			return st;
		}
		function docTop(el) { var t = 0; while (el) { t += el.offsetTop || 0; el = el.offsetParent; } return t; }
		function host(el) { return el.closest('[data-gsb-pin]') || el.closest('section') || el.parentElement || el; }
		function progress(el, d, win) {
			var vh = win.innerHeight, sy = win.scrollY;
			if (d.r === 'section') {
				var h = host(el), top = docTop(h) - sy, total = h.offsetHeight - vh;
				var q = total > 0 ? -top / total : (vh - top) / (vh + h.offsetHeight);
				return Math.max(0, Math.min(100, q * 100));
			}
			var box = el.classList.contains('gsb-bg-video') ? (el.closest('[data-gsb-bgv]') || el.parentElement || el) : el;
			var t2 = docTop(box) - sy;
			return Math.max(0, Math.min(100, (vh - t2) / (vh + box.offsetHeight) * 100));
		}
		function apply(el, st) {
			if (!st) {
				el.__gsbTx = 0;
				el.__gsbTy = 0;
				['--gsbr-t', '--gsbr-o', '--gsbr-f'].forEach(function (pp) { el.style.removeProperty(pp); });
				return;
			}
			var r2 = function (n) { return Math.round(n * 100) / 100; };
			el.__gsbTx = st.x;
			el.__gsbTy = st.y;
			var tf = (st.rx || st.ry ? 'perspective(1000px) ' : '') + 'translate3d(' + r2(st.x) + 'px,' + r2(st.y) + 'px,0)' + (st.rx ? ' rotateX(' + r2(st.rx) + 'deg)' : '') + (st.ry ? ' rotateY(' + r2(st.ry) + 'deg)' : '') + (st.r ? ' rotate(' + r2(st.r) + 'deg)' : '') + (st.s !== 1 ? ' scale(' + (Math.round(st.s * 1000) / 1000) + ')' : '');
			el.style.setProperty('--gsbr-t', tf);
			el.style.setProperty('--gsbr-o', String(Math.round(Math.max(0, Math.min(1, st.o)) * 1000) / 1000));
			el.style.setProperty('--gsbr-f', st.b > 0.05 ? 'blur(' + r2(st.b) + 'px)' : 'none');
		}
		// One seek at a time, on 1/30 s steps; the latest position is kept and applied when the seek lands.
		function media(el, kind) {
			var t = el.tagName;
			if (kind === 'audio') return t === 'AUDIO' ? el : el.querySelector('audio');
			return t === 'VIDEO' ? el : (el.querySelector('video') || (t === 'AUDIO' ? el : el.querySelector('audio')));
		}
		function scrub(el, d, p) {
			if (!d.v && d.au !== 'scrub') return;
			var v = d.v ? media(el) : media(el, 'audio');
			if (!v) return;
			var k = d.k || [], t0 = k.length > 1 ? k[0].t : 0, t1 = k.length > 1 ? k[k.length - 1].t : 100;
			var q = t1 > t0 ? Math.max(0, Math.min(1, (p - t0) / (t1 - t0))) : p / 100;
			if (k.length > 1 && k[1].e && EASE[k[1].e]) q = EASE[k[1].e](q);
			if (d.rev) q = 1 - q;
			v.__gsbQ = q;
			if (!v.duration || v.seeking) return;
			var t = Math.round(Math.max(0, v.duration - 0.05) * q * 30) / 30;
			if (Math.abs(v.currentTime - t) > 0.001) { try { v.currentTime = t; } catch (e) { /* not seekable yet */ } }
		}
		/**
		 * One frame for one element ({el, d, cur, q}). dt = ms since the last frame; exact = no smoothing, no playing.
		 * @return {boolean} still moving (ask for another frame)
		 */
		function step(x, win, dt, exact) {
			var d = x.d, k = d.k || [];
			if (!k.length) return false;
			var p = progress(x.el, d, win), t, busy = false;
			if (d.m === 'play' && k.length > 1) {
				var goal = p >= k[0].t ? 1 : 0;
				if (x.q == null || exact) x.q = goal;
				var rate = (dt || 16.67) / 1000 / d.du;
				x.q = x.q < goal ? Math.min(goal, x.q + rate) : Math.max(goal, x.q - rate);
				busy = x.q !== goal;
				t = k[0].t + x.q * (k[k.length - 1].t - k[0].t);
				x.cur = p;
			} else {
				if (x.cur == null || exact || d.sm <= 0) x.cur = p;
				else {
					var a0 = 0.5 * Math.pow(0.12, d.sm), a = 1 - Math.pow(1 - a0, (dt || 16.67) / 16.67);
					x.cur += (p - x.cur) * a;
					if (Math.abs(p - x.cur) < 0.02) x.cur = p;
				}
				busy = x.cur !== p;
				t = x.cur;
			}
			apply(x.el, state(d, t, x.el, win));
			scrub(x.el, d, t);
			if (d.au === 'play') {
				var au = media(x.el, 'audio'), on = p >= k[0].t;
				if (au && on !== x.auOn) {
					x.auOn = on;
					// browsers only allow sound after the visitor has clicked or typed on the page
					if (on) { try { au.currentTime = 0; var pr = au.play(); if (pr && pr.catch) pr.catch(function () {}); } catch (e) { /* not ready */ } } else au.pause();
				}
			}
			return busy;
		}
		return { DEF: DEF, EASE: EASE, len: len, toPx: toPx, parse: parse, state: state, progress: progress, apply: apply, scrub: scrub, media: media, step: step, docTop: docTop, host: host };
	}());
	function motion() {
		var list = [].slice.call(document.querySelectorAll('[data-gsb-scroll]')).map(function (el) { return { el: el, d: M.parse(el) }; }).filter(function (x) { return x.d; });
		if (!list.length) return;
		if (reduce) return;
		list.forEach(function (x) {
			var v = x.d.v ? M.media(x.el) : (x.d.au === 'scrub' ? M.media(x.el, 'audio') : null);
			if (!v) return;
			v.pause();
			v.muted = true;
			var again = function () {
				if (v.__gsbQ == null) return;
				var k = x.d.k, t0 = k.length > 1 ? k[0].t : 0, t1 = k.length > 1 ? k[k.length - 1].t : 100;
				M.scrub(x.el, x.d, t0 + v.__gsbQ * (t1 - t0));
			};
			v.addEventListener('seeked', again);
			v.addEventListener('loadeddata', function () { v.pause(); again(); });
			// The whole clip is loaded into memory after the page, so every seek is local (no range requests while scrubbing).
			var src = v.getAttribute('src') || '';
			if (!src || src.indexOf('blob:') === 0) { v.preload = 'auto'; return; }
			var load = function () {
				if (!window.fetch || !window.URL) { v.preload = 'auto'; v.load(); return; }
				fetch(src).then(function (r) { if (!r.ok) throw new Error(r.status); return r.blob(); })
					.then(function (b) { v.src = URL.createObjectURL(b); v.load(); })
					.catch(function () { v.preload = 'auto'; v.load(); });
			};
			if (document.readyState === 'complete') load(); else window.addEventListener('load', load, { once: true });
		});
		// Smoothing and "play" keep asking for frames until everything has settled.
		var raf = 0, last = 0;
		function frame(now) {
			raf = 0;
			var dt = last ? Math.min(64, now - last) : 16.67, busy = false;
			last = now;
			list.forEach(function (x) { if (M.step(x, window, dt)) busy = true; });
			if (busy) raf = requestAnimationFrame(frame); else last = 0;
		}
		function ask() { if (!raf) raf = requestAnimationFrame(frame); }
		window.addEventListener('scroll', ask, { passive: true });
		window.addEventListener('resize', function () { list.forEach(function (x) { x.cur = null; }); ask(); });
		frame(performance.now());
	}

	function boot() {
		setup(document);
		tilt();
		motion();
		// Content added later (PJAX / AJAX tabs) gets its animations too.
		if ('MutationObserver' in window) {
			var t = 0;
			new MutationObserver(function () {
				clearTimeout(t);
				t = setTimeout(function () { setup(document); }, 120);
			}).observe(document.body, { childList: true, subtree: true });
		}
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
	else boot();
}());
