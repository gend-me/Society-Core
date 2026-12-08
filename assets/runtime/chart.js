/* Canvas Library charts (runtime module "chart", round 6c).
 *
 * A chart is an element of the page itself:
 *   <div data-gsb="widget" data-gsb-kind="chart" class="gs-chart" data-gs-chart="bar"
 *        data-gs-values="12, 18, 9 | 8, 11, 14" data-gs-labels="Jan, Feb, Mar" data-gs-series="2026, 2025">
 * Its numbers live in data attributes (the builder's Chart settings edit them), and this script draws them as
 * inline SVG inside a holder marked [data-gsb-runtime], which the builder drops when it saves. The module also
 * runs in the builder's edit canvas, so a chart redraws the moment its settings change.
 *
 * Types: bar, line, area, spark, hbar, donut, pie, gauge. Series are separated by "|", values by ",".
 * Options: data-gs-before / -after (units), -max / -min, -stack, -smooth, -dots, -show-values, -grid, -legend,
 * -compact (12.4k), -colors (brand | mono | accent), -center (caption inside a donut or gauge), -title.
 * Series colours come from the site's palette through CSS (chart.css), so a chart takes on every web app's brand.
 * Screen readers get the same numbers as a table.
 */
(function () {
	'use strict';
	if (window.gsChart) {
		return;
	}
	var NS = 'http://www.w3.org/2000/svg';
	var doc = document;
	var html = doc.documentElement;
	var ATTRS = ['chart', 'values', 'labels', 'series', 'before', 'after', 'max', 'min', 'stack', 'smooth', 'dots', 'show-values', 'grid', 'legend', 'compact', 'colors', 'center', 'title'].map(function (a) { return 'data-gs-' + a; });
	var HEIGHTS = { bar: 260, line: 260, area: 260, spark: 56, donut: 220, pie: 220, gauge: 190, hbar: 0 };
	var reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
	var uid = 0;
	var raf = 0;

	function editing() {
		return html.classList.contains('gsb-editing');
	}
	function svg(tag, attrs, parent) {
		var e = doc.createElementNS(NS, tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (attrs[k] !== null && attrs[k] !== undefined) {
				e.setAttribute(k, attrs[k]);
			}
		});
		if (parent) {
			parent.appendChild(e);
		}
		return e;
	}
	function node(tag, cls, parent, text) {
		var e = doc.createElement(tag);
		if (cls) {
			e.className = cls;
		}
		if (text !== undefined) {
			e.textContent = text;
		}
		if (parent) {
			parent.appendChild(e);
		}
		return e;
	}
	function list(s, sep) {
		return String(s || '').split(sep).map(function (x) { return x.trim(); }).filter(function (x) { return x !== ''; });
	}
	function num(x) {
		var n = parseFloat(String(x).replace(/[^0-9.eE+-]/g, ''));
		return isFinite(n) ? n : 0;
	}
	function r1(n) {
		return Math.round(n * 10) / 10;
	}
	function col(i) {
		return 'var(--gs-c' + ((i % 6) + 1) + ')';
	}
	function sum(a) {
		return a.reduce(function (s, v) { return s + v; }, 0);
	}

	function read(c) {
		var a = function (n) { return c.getAttribute('data-gs-' + n); };
		var yes = function (n, d) {
			var v = a(n);
			return v === null || v === '' ? d : !/^(no|0|false|off)$/i.test(v);
		};
		var type = String(a('chart') || 'bar').toLowerCase();
		if (!Object.prototype.hasOwnProperty.call(HEIGHTS, type)) {
			type = 'bar';
		}
		var series = list(a('values'), '|').map(function (s) { return list(s, ',').map(num); }).filter(function (s) { return s.length; });
		if (!series.length) {
			series = [[0]];
		}
		var n = Math.max.apply(null, series.map(function (s) { return s.length; }));
		var ring = type === 'donut' || type === 'pie';
		var maxA = a('max');
		var minA = a('min');
		return {
			type: type,
			series: series,
			n: n,
			labels: list(a('labels'), ','),
			names: list(a('series'), ','),
			before: a('before') || '',
			after: a('after') || '',
			max: maxA !== null && maxA !== '' ? num(maxA) : null,
			min: minA !== null && minA !== '' ? num(minA) : null,
			stack: yes('stack', false),
			smooth: yes('smooth', true),
			dots: yes('dots', type === 'line' && n <= 16),
			showValues: yes('show-values', type === 'hbar'),
			grid: yes('grid', true),
			legend: yes('legend', ring || series.length > 1),
			compact: yes('compact', false),
			center: a('center'),
			title: a('title') || c.getAttribute('aria-label') || ''
		};
	}
	function fmt(o, v, short) {
		var lang = html.lang || undefined;
		var s;
		try {
			s = (o.compact || short) && Math.abs(v) >= 1000 ?
				new Intl.NumberFormat(lang, { notation: 'compact', maximumFractionDigits: 1 }).format(v) :
				new Intl.NumberFormat(lang, { maximumFractionDigits: 2 }).format(v);
		} catch (e) {
			s = String(v);
		}
		return o.before + s + o.after;
	}
	function scale(lo, hi, ticks) {
		if (hi === lo) {
			hi = lo + 1;
		}
		var raw = (hi - lo) / ticks;
		var mag = Math.pow(10, Math.floor(Math.log(raw) / Math.LN10));
		var r = raw / mag;
		var step = (r <= 1 ? 1 : r <= 2 ? 2 : r <= 2.5 ? 2.5 : r <= 5 ? 5 : 10) * mag;
		return { lo: Math.floor(lo / step + 1e-9) * step, hi: Math.ceil(hi / step - 1e-9) * step, step: step };
	}
	// Monotone cubic through the points: smooth, and never overshoots a value.
	function curve(P, smooth) {
		var i;
		if (!smooth || P.length < 3) {
			return 'M' + P.map(function (p) { return r1(p[0]) + ',' + r1(p[1]); }).join('L');
		}
		var n = P.length, dx = [], m = [], t = [];
		for (i = 0; i < n - 1; i++) {
			dx[i] = P[i + 1][0] - P[i][0];
			m[i] = dx[i] ? (P[i + 1][1] - P[i][1]) / dx[i] : 0;
		}
		t[0] = m[0];
		t[n - 1] = m[n - 2];
		for (i = 1; i < n - 1; i++) {
			t[i] = m[i - 1] * m[i] <= 0 ? 0 : (m[i - 1] + m[i]) / 2;
		}
		for (i = 0; i < n - 1; i++) {
			if (!m[i]) {
				t[i] = 0;
				t[i + 1] = 0;
				continue;
			}
			var a = t[i] / m[i], b = t[i + 1] / m[i], h = a * a + b * b;
			if (h > 9) {
				var s = 3 / Math.sqrt(h);
				t[i] = s * a * m[i];
				t[i + 1] = s * b * m[i];
			}
		}
		var d = 'M' + r1(P[0][0]) + ',' + r1(P[0][1]);
		for (i = 0; i < n - 1; i++) {
			var h3 = dx[i] / 3;
			d += 'C' + r1(P[i][0] + h3) + ',' + r1(P[i][1] + t[i] * h3) + ',' + r1(P[i + 1][0] - h3) + ',' + r1(P[i + 1][1] - t[i + 1] * h3) + ',' + r1(P[i + 1][0]) + ',' + r1(P[i + 1][1]);
		}
		return d;
	}
	// A bar with rounded ends away from the baseline.
	function barPath(x, y0, w, y1) {
		var up = y1 < y0, hgt = Math.abs(y1 - y0), r = Math.min(6, w / 2, hgt);
		if (hgt < 0.5) {
			return '';
		}
		if (up) {
			return 'M' + r1(x) + ',' + r1(y0) + 'V' + r1(y1 + r) + 'Q' + r1(x) + ',' + r1(y1) + ',' + r1(x + r) + ',' + r1(y1) + 'H' + r1(x + w - r) + 'Q' + r1(x + w) + ',' + r1(y1) + ',' + r1(x + w) + ',' + r1(y1 + r) + 'V' + r1(y0) + 'Z';
		}
		return 'M' + r1(x) + ',' + r1(y0) + 'V' + r1(y1 - r) + 'Q' + r1(x) + ',' + r1(y1) + ',' + r1(x + r) + ',' + r1(y1) + 'H' + r1(x + w - r) + 'Q' + r1(x + w) + ',' + r1(y1) + ',' + r1(x + w) + ',' + r1(y1 - r) + 'V' + r1(y0) + 'Z';
	}
	function nameOf(o, j) {
		return o.names[j] || (o.series.length > 1 ? 'Series ' + (j + 1) : 'Value');
	}
	function labelOf(o, i) {
		return o.labels[i] !== undefined ? o.labels[i] : String(i + 1);
	}

	function legend(o, out, items) {
		var lg = node('ul', 'gs-chart__legend', out);
		items.forEach(function (name, i) {
			var k = node('li', 'gs-chart__key', lg, name);
			k.style.setProperty('--k', col(i));
		});
	}
	function table(o, out, rows, heads) {
		var t = node('table', 'gs-chart__sr', out);
		if (o.title) {
			node('caption', '', t, o.title);
		}
		var hr = node('tr', '', node('thead', '', t));
		node('th', '', hr, '');
		heads.forEach(function (h) { node('th', '', hr, h); });
		var tb = node('tbody', '', t);
		rows.forEach(function (r) {
			var tr = node('tr', '', tb);
			var th = node('th', '', tr, r[0]);
			th.setAttribute('scope', 'row');
			r.slice(1).forEach(function (v) { node('td', '', tr, v); });
		});
	}

	function cartesian(c, o, out, H) {
		var bars = o.type === 'bar', spark = o.type === 'spark', area = o.type === 'area';
		var S = o.series, n = o.n, i, j;
		if (o.legend && !spark && S.length > 1) {
			legend(o, out, S.map(function (s, k) { return nameOf(o, k); }));
		}
		var box = node('div', 'gs-chart__plot', out);
		var W = Math.max(120, Math.round(box.clientWidth || c.clientWidth || 320));
		var all = [];
		if (bars && o.stack) {
			for (i = 0; i < n; i++) {
				var pos = 0, neg = 0;
				for (j = 0; j < S.length; j++) {
					var v = S[j][i] || 0;
					if (v >= 0) {
						pos += v;
					} else {
						neg += v;
					}
				}
				all.push(pos, neg);
			}
		} else {
			S.forEach(function (s) { all = all.concat(s); });
		}
		var dmin = Math.min.apply(null, all), dmax = Math.max.apply(null, all);
		var lo = spark ? dmin : Math.min(0, dmin), hi = spark ? dmax : Math.max(0, dmax);
		if (o.max !== null) {
			hi = o.max;
		}
		if (o.min !== null) {
			lo = o.min;
		}
		var sc = spark ? { lo: lo, hi: hi === lo ? lo + 1 : hi, step: 0 } : scale(lo, hi, H < 200 ? 3 : 4);
		var ticks = [];
		if (!spark) {
			for (var tv = sc.lo; tv <= sc.hi + sc.step / 2; tv += sc.step) {
				ticks.push(Math.round(tv / sc.step) * sc.step);
			}
		}
		var tickTxt = ticks.map(function (t) { return fmt(o, t, true); });
		var hasX = !spark && o.labels.length > 0;
		var padL = spark ? 3 : Math.min(76, 12 + Math.max.apply(null, tickTxt.map(function (t) { return t.length; }).concat([1])) * 7.4);
		var padR = spark ? 5 : bars ? 4 : 16;
		var padT = spark ? 5 : o.showValues ? 22 : 10;
		var padB = spark ? 5 : hasX ? 30 : 8;
		var pw = Math.max(20, W - padL - padR), ph = Math.max(20, H - padT - padB);
		var y = function (v) { return padT + ph - ((v - sc.lo) / (sc.hi - sc.lo)) * ph; };
		var band = pw / Math.max(1, n);
		var x = function (k) { return bars ? padL + band * (k + 0.5) : n > 1 ? padL + (pw * k) / (n - 1) : padL + pw / 2; };
		var s = svg('svg', { 'class': 'gs-chart__svg', width: W, height: H, viewBox: '0 0 ' + W + ' ' + H, 'aria-hidden': 'true', focusable: 'false' }, box);
		if (!spark) {
			var g = svg('g', { 'class': 'gs-chart__grid' }, s);
			var ax = svg('g', { 'class': 'gs-chart__axis' }, s);
			ticks.forEach(function (t, k) {
				var yy = Math.round(y(t)) + 0.5;
				if (o.grid || t === 0) {
					svg('line', { x1: padL, x2: W - padR, y1: yy, y2: yy, 'class': t === 0 && sc.lo < 0 ? 'is-zero' : null }, g);
				}
				var tx = svg('text', { x: padL - 10, y: yy, 'text-anchor': 'end', 'dominant-baseline': 'middle' }, ax);
				tx.textContent = tickTxt[k];
			});
			if (hasX) {
				var widest = Math.max.apply(null, o.labels.map(function (l) { return l.length; })) * 7 + 14;
				var room = bars ? band : n > 1 ? pw / (n - 1) : pw;
				var every = Math.max(1, Math.ceil(widest / Math.max(1, room)));
				var shown = [];
				for (i = 0; i < n; i++) {
					if (i % every) {
						continue;
					}
					var anchor = !bars && n > 1 ? (i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle') : 'middle';
					var xl = svg('text', { x: r1(x(i)), y: H - 8, 'text-anchor': anchor }, ax);
					xl.textContent = labelOf(o, i);
					shown.push(xl);
				}
				// The estimate above can be short for wide fonts: measure, and drop any label that would touch the one before.
				var right = -Infinity;
				shown.forEach(function (t) {
					var bb;
					try {
						bb = t.getBBox();
					} catch (e) {
						return;
					}
					if (!bb.width) {
						return;
					}
					if (bb.x < right + 8) {
						t.remove();
					} else {
						right = bb.x + bb.width;
					}
				});
			}
		}
		var base = y(Math.max(sc.lo, Math.min(0, sc.hi)));
		var cols = [];
		if (bars) {
			var inner = band * (n > 12 ? 0.8 : 0.66);
			var each = o.stack ? inner : inner / S.length;
			var gap = o.stack || S.length === 1 ? 0 : Math.min(4, each * 0.18);
			for (i = 0; i < n; i++) {
				var gc = svg('g', { 'class': 'gs-chart__col' }, s);
				cols.push(gc);
				var up = base, down = base;
				for (j = 0; j < S.length; j++) {
					var val = S[j][i] || 0;
					var bx = o.stack ? x(i) - inner / 2 : x(i) - inner / 2 + j * each + gap / 2;
					var bw = Math.max(2, each - gap);
					var y0, y1;
					if (o.stack) {
						if (val >= 0) {
							y0 = up;
							y1 = up - (base - y(val));
							up = y1;
						} else {
							y0 = down;
							y1 = down + (y(val) - base);
							down = y1;
						}
					} else {
						y0 = base;
						y1 = y(val);
					}
					var top = !o.stack || j === S.length - 1 || val < 0;
					var d = top ? barPath(bx, y0, bw, y1) : (Math.abs(y1 - y0) < 0.5 ? '' : 'M' + r1(bx) + ',' + r1(y0) + 'V' + r1(y1) + 'H' + r1(bx + bw) + 'V' + r1(y0) + 'Z');
					if (d) {
						var bar = svg('path', { d: d, 'class': 'gs-chart__bar' + (val < 0 ? ' is-neg' : '') }, gc);
						bar.style.fill = col(j);
						bar.style.transitionDelay = Math.min(i * 45, 600) + 'ms';
					}
					if (o.showValues && (!o.stack || j === S.length - 1)) {
						var vt = svg('text', { x: r1(bx + bw / 2), y: r1((o.stack ? up : y1) - 7), 'text-anchor': 'middle', 'class': 'gs-chart__val' }, gc);
						vt.textContent = fmt(o, o.stack ? S.reduce(function (t2, sr) { return t2 + (sr[i] || 0); }, 0) : val, true);
					}
				}
			}
		} else {
			S.forEach(function (sr, k) {
				var P = sr.map(function (v, ii) { return [x(ii), y(v)]; });
				var d = curve(P, o.smooth);
				if (area || spark) {
					var id = 'gs-chart-g' + (++uid);
					var defs = svg('defs', {}, s);
					var lg = svg('linearGradient', { id: id, x1: 0, x2: 0, y1: 0, y2: 1 }, defs);
					var s1 = svg('stop', { offset: '0%' }, lg);
					var s2 = svg('stop', { offset: '100%' }, lg);
					s1.style.stopColor = col(k);
					s1.style.stopOpacity = S.length > 1 ? 0.22 : spark ? 0.26 : 0.34;
					s2.style.stopColor = col(k);
					s2.style.stopOpacity = 0;
					var ab = spark ? padT + ph : base;
					var fill = svg('path', { d: d + 'L' + r1(P[P.length - 1][0]) + ',' + r1(ab) + 'L' + r1(P[0][0]) + ',' + r1(ab) + 'Z', 'class': 'gs-chart__area' }, s);
					fill.style.fill = 'url(#' + id + ')';
				}
				var ln = svg('path', { d: d, 'class': 'gs-chart__line', pathLength: 1, 'stroke-dasharray': 1, 'stroke-dashoffset': 0 }, s);
				ln.style.stroke = col(k);
				ln.style.transitionDelay = k * 120 + 'ms';
				if (o.dots || spark) {
					P.forEach(function (p, ii) {
						if (spark && ii !== P.length - 1) {
							return;
						}
						var dot = svg('circle', { cx: r1(p[0]), cy: r1(p[1]), r: spark ? 3 : 3.5, 'class': 'gs-chart__dot' }, s);
						dot.style.fill = col(k);
					});
				}
				if (o.showValues) {
					P.forEach(function (p, ii) {
						var vt = svg('text', { x: r1(p[0]), y: r1(p[1] - 10), 'text-anchor': 'middle', 'class': 'gs-chart__val' }, s);
						vt.textContent = fmt(o, sr[ii], true);
					});
				}
			});
		}
		// Hover: the values at the nearest point (not in the builder, where a click selects the chart).
		if (!spark && !editing()) {
			var tip = node('div', 'gs-chart__tip', box);
			tip.hidden = true;
			var guide = bars ? null : svg('line', { 'class': 'gs-chart__guide', y1: padT, y2: padT + ph, x1: 0, x2: 0 }, s);
			if (guide) {
				guide.style.opacity = 0;
			}
			var show = function (ev) {
				var r = s.getBoundingClientRect();
				var px = ((ev.clientX - r.left) / r.width) * W;
				var k = bars ? Math.floor((px - padL) / band) : n > 1 ? Math.round(((px - padL) / pw) * (n - 1)) : 0;
				k = Math.max(0, Math.min(n - 1, k));
				tip.textContent = '';
				node('b', '', tip, labelOf(o, k));
				S.forEach(function (sr, jj) {
					var row = node('span', '', tip);
					var sw = node('i', '', row);
					sw.style.background = col(jj);
					node('em', '', row, S.length > 1 ? nameOf(o, jj) : '');
					node('strong', '', row, fmt(o, sr[k] || 0));
				});
				var topY = Math.min.apply(null, S.map(function (sr) { return y(Math.max(0, sr[k] || 0)); }));
				tip.hidden = false;
				var tx2 = Math.max(tip.offsetWidth / 2 + 2, Math.min(W - tip.offsetWidth / 2 - 2, (x(k) / W) * r.width));
				tip.style.left = tx2 + 'px';
				tip.style.top = Math.max(0, (topY / H) * r.height) + 'px';
				cols.forEach(function (cg, ci) { cg.classList.toggle('is-hot', ci === k); });
				s.classList.add('is-hovering');
				if (guide) {
					guide.setAttribute('x1', r1(x(k)));
					guide.setAttribute('x2', r1(x(k)));
					guide.style.opacity = 1;
				}
			};
			var hide = function () {
				tip.hidden = true;
				s.classList.remove('is-hovering');
				cols.forEach(function (cg) { cg.classList.remove('is-hot'); });
				if (guide) {
					guide.style.opacity = 0;
				}
			};
			s.addEventListener('pointermove', show);
			s.addEventListener('pointerdown', show);
			s.addEventListener('pointerleave', hide);
		}
		var heads = S.map(function (sr, k) { return nameOf(o, k); });
		var rows = [];
		for (i = 0; i < n; i++) {
			rows.push([labelOf(o, i)].concat(S.map(function (sr) { return fmt(o, sr[i] || 0); })));
		}
		table(o, out, rows, heads);
	}

	function hbars(c, o, out) {
		var S = o.series, n = o.n, i, j;
		if (o.legend && S.length > 1) {
			legend(o, out, S.map(function (s, k) { return nameOf(o, k); }));
		}
		var totals = [];
		for (i = 0; i < n; i++) {
			totals.push(o.stack ? S.reduce(function (t, s) { return t + Math.max(0, s[i] || 0); }, 0) : Math.max.apply(null, S.map(function (s) { return s[i] || 0; })));
		}
		var max = o.max !== null ? o.max : Math.max.apply(null, totals.concat([1]));
		var wrap = node('div', 'gs-chart__rows', out);
		for (i = 0; i < n; i++) {
			var row = node('div', 'gs-chart__row', wrap);
			node('span', 'gs-chart__lab', row, labelOf(o, i));
			var tracks = node('span', 'gs-chart__tracks', row);
			var reps = o.stack ? [S] : S.map(function (s) { return [s]; });
			reps.forEach(function (grp, gi) {
				var tr = node('span', 'gs-chart__track', tracks);
				grp.forEach(function (s, k) {
					var jj = o.stack ? k : gi;
					var f = node('span', 'gs-chart__fill', tr);
					f.style.width = Math.max(0, Math.min(100, ((s[i] || 0) / max) * 100)) + '%';
					f.style.setProperty('--k', col(jj));
					f.style.transitionDelay = Math.min(i * 70, 700) + 'ms';
				});
			});
			if (o.showValues) {
				node('span', 'gs-chart__num', row, fmt(o, o.stack ? totals[i] : S[0][i] || 0));
			}
		}
		var rows = [];
		for (i = 0; i < n; i++) {
			var r = [labelOf(o, i)];
			for (j = 0; j < S.length; j++) {
				r.push(fmt(o, S[j][i] || 0));
			}
			rows.push(r);
		}
		table(o, out, rows, S.map(function (s, k) { return nameOf(o, k); }));
	}

	function ring(c, o, out, H) {
		var vals = o.series[0].map(function (v) { return Math.max(0, v); });
		var total = sum(vals);
		var pie = o.type === 'pie';
		out.classList.add('is-ring');
		var holder = node('div', 'gs-chart__ring', out);
		var W = Math.max(120, Math.round(c.clientWidth || 320));
		var size = Math.max(120, Math.min(H, W, 360));
		holder.style.width = size + 'px';
		holder.style.height = size + 'px';
		var sw = pie ? size / 2 : Math.max(14, Math.round(size * 0.13));
		var rad = pie ? size / 4 : (size - sw) / 2;
		var s = svg('svg', { 'class': 'gs-chart__svg', width: size, height: size, viewBox: '0 0 ' + size + ' ' + size, 'aria-hidden': 'true', focusable: 'false' }, holder);
		var cx = size / 2;
		svg('circle', { cx: cx, cy: cx, r: rad, 'class': 'gs-chart__track-ring', 'stroke-width': sw }, s);
		var gapU = !pie && vals.filter(Boolean).length > 1 ? 0.8 : 0;
		var at = 0;
		vals.forEach(function (v, i) {
			if (!total || !v) {
				return;
			}
			var len = (v / total) * 100;
			var seg = svg('circle', {
				cx: cx,
				cy: cx,
				r: rad,
				pathLength: 100,
				'stroke-width': sw,
				'stroke-dasharray': r1(Math.max(0.01, len - gapU)) + ' ' + r1(100 - Math.max(0.01, len - gapU)),
				'stroke-dashoffset': r1(-at),
				transform: 'rotate(-90 ' + cx + ' ' + cx + ')',
				'class': 'gs-chart__seg'
			}, s);
			seg.style.stroke = col(i);
			seg.style.transitionDelay = i * 90 + 'ms';
			at += len;
		});
		// Numbers that are already shares (after "%") show the biggest slice in the middle, not a 100% total.
		var shares = o.after.trim() === '%';
		if (!pie) {
			var top = vals.indexOf(Math.max.apply(null, vals));
			var mid = node('div', 'gs-chart__center', holder);
			var big = node('b', '', mid, shares ? fmt(o, vals[top] || 0, true) : fmt(o, total, true));
			big.style.fontSize = Math.round(Math.max(18, Math.min(40, size * 0.15))) + 'px';
			node('small', '', mid, o.center ? o.center : shares ? labelOf(o, top) : 'Total');
		}
		if (o.legend) {
			var ul = node('ul', 'gs-chart__list', out);
			vals.forEach(function (v, i) {
				var li = node('li', '', ul);
				li.style.setProperty('--k', col(i));
				node('i', '', li);
				node('span', '', li, labelOf(o, i));
				node('b', '', li, fmt(o, v));
				if (!shares) {
					node('em', '', li, total ? Math.round((v / total) * 100) + '%' : '0%');
				}
			});
		}
		table(o, out, vals.map(function (v, i) { return [labelOf(o, i), fmt(o, v), total ? Math.round((v / total) * 100) + '%' : '0%']; }), [nameOf(o, 0), 'Share']);
	}

	function gauge(c, o, out, H) {
		var v = o.series[0][0] || 0;
		var max = o.max !== null && o.max > 0 ? o.max : 100;
		var pct = Math.max(0, Math.min(1, v / max));
		out.classList.add('is-gauge');
		var W = Math.max(140, Math.round(c.clientWidth || 320));
		var size = Math.max(140, Math.min(W, H * 2 - 20, 420));
		var sw = Math.max(14, Math.round(size * 0.09));
		var rad = (size - sw) / 2;
		var hgt = Math.round(size / 2 + sw / 2 + 2);
		var holder = node('div', 'gs-chart__ring is-gauge', out);
		holder.style.width = size + 'px';
		holder.style.height = hgt + 'px';
		var s = svg('svg', { 'class': 'gs-chart__svg', width: size, height: hgt, viewBox: '0 0 ' + size + ' ' + hgt, 'aria-hidden': 'true', focusable: 'false' }, holder);
		var cx = size / 2, cy = size / 2;
		var arc = 'M' + r1(cx - rad) + ',' + r1(cy) + 'A' + r1(rad) + ',' + r1(rad) + ' 0 0 1 ' + r1(cx + rad) + ',' + r1(cy);
		svg('path', { d: arc, 'class': 'gs-chart__track-ring', 'stroke-width': sw }, s);
		var val = svg('path', { d: arc, pathLength: 100, 'stroke-width': sw, 'stroke-dasharray': r1(pct * 100) + ' 100', 'class': 'gs-chart__seg is-gauge' }, s);
		val.style.stroke = col(0);
		var mid = node('div', 'gs-chart__center is-gauge', holder);
		var big = node('b', '', mid, fmt(o, v, true));
		big.style.fontSize = Math.round(Math.max(20, Math.min(44, size * 0.13))) + 'px';
		node('small', '', mid, o.center !== null && o.center !== '' ? o.center : 'of ' + fmt(o, max, true));
		table(o, out, [[labelOf(o, 0), fmt(o, v), fmt(o, max)]], ['Value', 'Goal']);
	}

	function draw(c, animate) {
		var o = read(c);
		var old = c.querySelectorAll(':scope > .gs-chart__out');
		Array.prototype.forEach.call(old, function (e) { e.remove(); });
		var out = node('div', 'gs-chart__out', null);
		out.setAttribute('data-gsb-runtime', '1');
		c.appendChild(out);
		var hv = parseFloat(getComputedStyle(c).getPropertyValue('--gs-chart-h'));
		var H = hv > 0 ? hv : HEIGHTS[o.type] || 260;
		var anim = animate && !reduce && !editing() && 'IntersectionObserver' in window;
		if (anim) {
			c.classList.add('is-anim');
		}
		if (o.type === 'hbar') {
			hbars(c, o, out);
		} else if (o.type === 'donut' || o.type === 'pie') {
			ring(c, o, out, H);
		} else if (o.type === 'gauge') {
			gauge(c, o, out, H);
		} else {
			cartesian(c, o, out, H);
		}
		if (anim) {
			var io = new IntersectionObserver(function (es) {
				es.forEach(function (e) {
					if (e.isIntersecting) {
						io.disconnect();
						requestAnimationFrame(function () { requestAnimationFrame(function () { c.classList.remove('is-anim'); }); });
					}
				});
			}, { threshold: 0.2 });
			io.observe(c);
		} else {
			c.classList.remove('is-anim');
		}
	}

	var ro = 'ResizeObserver' in window ? new ResizeObserver(function () { schedule(); }) : null;
	function sig(c) {
		return ATTRS.map(function (a) { return c.getAttribute(a) || ''; }).join('\u0001') + '|' + c.clientWidth + '|' + getComputedStyle(c).getPropertyValue('--gs-chart-h') + '|' + (editing() ? 1 : 0);
	}
	function scan() {
		raf = 0;
		Array.prototype.forEach.call(doc.querySelectorAll('.gs-chart'), function (c) {
			if (c.closest('[data-gsb-runtime]')) {
				return;
			}
			if (ro && !c.gsChartRo) {
				c.gsChartRo = 1;
				ro.observe(c);
			}
			if (!c.clientWidth) {
				return; // hidden (a closed tab or popup): drawn when it is shown
			}
			var s = sig(c);
			if (c.gsChartSig === s && c.querySelector(':scope > .gs-chart__out')) {
				return;
			}
			var first = c.gsChartSig === undefined;
			c.gsChartSig = s;
			draw(c, first);
		});
	}
	function schedule() {
		if (!raf) {
			raf = requestAnimationFrame(scan);
		}
	}
	function inRuntime(n) {
		var e = n && (n.nodeType === 1 ? n : n.parentElement);
		return !!(e && e.closest && e.closest('[data-gsb-runtime]'));
	}
	if ('MutationObserver' in window) {
		new MutationObserver(function (muts) {
			for (var i = 0; i < muts.length; i++) {
				var m = muts[i];
				if (inRuntime(m.target)) {
					continue;
				}
				if (m.type === 'attributes' || (m.addedNodes.length && !Array.prototype.every.call(m.addedNodes, inRuntime)) || m.removedNodes.length) {
					schedule();
					return;
				}
			}
		}).observe(html, { subtree: true, childList: true, attributes: true, attributeFilter: ATTRS.concat(['style']) });
	}
	window.gsChart = { refresh: schedule };
	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', schedule);
	} else {
		schedule();
	}
	window.addEventListener('load', schedule);
})();
