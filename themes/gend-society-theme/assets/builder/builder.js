/**

 * GenD Builder — visual page builder that replaces the block editor.

 *

 * Model: the canvas iframe's DOM *is* the document. Sections › Containers › Widgets are

 * read from the HTML (data-gsb attributes where the builder made them, structure where

 * the chat or a person wrote plain HTML), edited in place, and written back to the

 * classic `content` field as wp:html blocks. Other blocks stay as they were.

 */

(function () {

	'use strict';



	var C = window.GSB_CONFIG;

	var form = document.getElementById('post');

	var app = document.getElementById('gsb-app');

	var ta = document.getElementById('content');

	if (!C || !form || !app || !ta) return;



	/* =========================================================================================

	 * Utilities

	 * ======================================================================================= */

	function $(s, r) { return (r || document).querySelector(s); }

	function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

	function clamp(n, a, b) { return Math.max(a, Math.min(b, n)); }

	function round(n, d) { var p = Math.pow(10, d || 0); return Math.round(n * p) / p; }

	function debounce(fn, ms) { var t; return function () { var a = arguments, s = this; clearTimeout(t); t = setTimeout(function () { fn.apply(s, a); }, ms); }; }

	function b64enc(s) { return btoa(unescape(encodeURIComponent(s))); }

	function b64dec(s) { try { return decodeURIComponent(escape(atob(s))); } catch (e) { return ''; } }

	function frag(html, d) { var t = (d || document).createElement('template'); t.innerHTML = html.trim(); return t.content; }

	function el1(html, d) { return frag(html, d).firstElementChild; }

	function isMac() { return /Mac|iPhone|iPad/.test(navigator.platform); }

	function mod(e) { return isMac() ? e.metaKey : e.ctrlKey; }

	function toast(msg, ms) {

		var t = document.createElement('div');

		t.className = 'gsb-toast';

		t.textContent = msg;

		document.body.appendChild(t);

		setTimeout(function () { t.remove(); }, ms || 2600);

	}

	function api(path, opts) {

		opts = opts || {};

		return fetch(C.rest + path, {

			method: opts.method || 'GET',

			credentials: 'same-origin',

			headers: Object.assign({ 'X-WP-Nonce': C.restNonce }, opts.body ? { 'Content-Type': 'application/json' } : {}),

			body: opts.body ? JSON.stringify(opts.body) : undefined

		}).then(function (r) {

			return r.json().then(function (j) { if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status)); return j; });

		});

	}



	var P = {

		plus: '<path d="M12 5v14M5 12h14"/>', minus: '<path d="M5 12h14"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>', undo: '<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 010 11H11"/>',

		redo: '<path d="M15 14l5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 000 11H13"/>', layers: '<path d="M4 6h16M4 12h10M4 18h13"/>',

		desktop: '<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/>', tablet: '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M11 18h2"/>',

		phone: '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/>', sidebar: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M14 4v16"/>',

		dots: '<circle cx="12" cy="5" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="12" cy="19" r="1.2"/>', search: '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>',

		image: '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M20.5 16l-5-5L6 19.5"/>', para: '<path d="M13 4v16M17 4v16M19 4H9.5a4 4 0 000 8H13"/>',

		heading: '<path d="M6 4v16M18 4v16M6 12h12"/>', list: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r=".8"/><circle cx="4.5" cy="12" r=".8"/><circle cx="4.5" cy="18" r=".8"/>',

		quote: '<path d="M7 9h4v4c0 2-1 4-4 5M14 9h4v4c0 2-1 4-4 5"/>', code: '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4"/>', details: '<path d="M4 6h16M4 12h16M9 18h11"/>',

		math: '<path d="M4 13l3 6 5-15h8"/>', pre: '<rect x="4" y="4" width="16" height="16" rx="1.5"/><path d="M8 9h8M8 13h5"/>', pull: '<path d="M4 5h16M4 19h16M8 10h8M8 14h8"/>',

		gallery: '<rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/>',

		video: '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3"/>', columns: '<rect x="4" y="4" width="16" height="16" rx="1.5"/><path d="M12 4v16"/>',

		table: '<rect x="4" y="4" width="16" height="16" rx="1.5"/><path d="M4 10h16M4 15h16M10 4v16"/>', button: '<rect x="3" y="8" width="18" height="8" rx="4"/><path d="M8 12h8"/>',

		section: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9h18"/>', container: '<rect x="5" y="5" width="14" height="14" rx="2" stroke-dasharray="3 2"/>',

		row: '<rect x="3" y="7" width="5" height="10" rx="1"/><rect x="9.5" y="7" width="5" height="10" rx="1"/><rect x="16" y="7" width="5" height="10" rx="1"/>',

		fit: '<path d="M12 3v6M9 6l3 3 3-3M12 21v-6M9 18l3-3 3 3M4 12h16"/>',

		grid: '<rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/>',

		free: '<path d="M5 9V5h4M19 9V5h-4M5 15v4h4M19 15v4h-4"/><rect x="9" y="9" width="6" height="6" rx="1"/>', spacer: '<path d="M12 4v16M8 7l4-3 4 3M8 17l4 3 4-3"/>',

		divider: '<path d="M3 12h18"/>', html: '<path d="M9 8l-5 4 5 4M15 8l5 4-5 4M13 5l-2 14"/>', short: '<path d="M8 4H5v16h3M16 4h3v16h-3"/>', embed: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9.5v5l4.5-2.5z"/>',

		star: '<path d="M12 4l2.4 5 5.6.8-4 3.9.9 5.5L12 16.6l-4.9 2.6.9-5.5-4-3.9 5.6-.8z"/>', card: '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8M8 13h5"/>',

		chev: '<path d="M6 9l6 6 6-6"/>', chevr: '<path d="M9 6l6 6-6 6"/>', eye: '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.6"/>',

		eyeoff: '<path d="M3 3l18 18M10.6 6c.5-.1.9-.1 1.4-.1 6 0 9.5 6.1 9.5 6.1a17 17 0 01-2.9 3.6M6.2 7.4A16.6 16.6 0 002.5 12S6 18.5 12 18.5c1.5 0 2.9-.4 4.1-1"/>',

		trash: '<path d="M4 7h16M9 7V4.5h6V7M6.5 7l1 13h9l1-13"/>', copy: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5.5A1.5 1.5 0 0014.5 4h-9A1.5 1.5 0 004 5.5v9A1.5 1.5 0 005.5 16H8"/>',

		up: '<path d="M12 19V5M6 11l6-6 6 6"/>', grip: '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>',

		send: '<path d="M12 19V5M6 11l6-6 6 6"/>', refresh: '<path d="M20 12a8 8 0 11-2.3-5.6"/><path d="M20 4v5h-5"/>', gauge: '<path d="M4 16a8 8 0 1116 0"/><path d="M12 16l4-5"/>',

		link: '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>', play: '<path d="M8 5v14l11-7z"/>',

		spark: '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6"/>', wrap: '<rect x="3" y="3" width="18" height="18" rx="2" stroke-dasharray="3 2"/><rect x="8" y="8" width="8" height="8" rx="1"/>',

		save: '<path d="M5 4h11l3 3v13H5z"/><path d="M8 4v5h7V4M8 20v-6h8v6"/>', upload: '<path d="M12 16V4M7 9l5-5 5 5M5 20h14"/>', form: '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 9h8M8 13h8M8 17h4"/>',

		sq: '<rect x="4" y="6" width="16" height="12"/>', rounded: '<rect x="4" y="6" width="16" height="12" rx="4"/>', circle: '<circle cx="12" cy="12" r="8"/>', pill: '<rect x="3" y="8" width="18" height="8" rx="4"/>',

		triangle: '<path d="M12 4l9 16H3z"/>', diamond: '<path d="M12 3l9 9-9 9-9-9z"/>', hex: '<path d="M7 4h10l5 8-5 8H7l-5-8z"/>', ring: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/>',

		blob: '<path d="M6 8c2-5 10-5 13-1s1 10-4 11-11 1-11-4 0-4 2-6z"/>', line: '<path d="M4 12h16"/>', arrow: '<path d="M4 12h14M13 6l6 6-6 6"/>',

		al: '<path d="M4 6h16M4 10h10M4 14h16M4 18h10"/>', ac: '<path d="M4 6h16M7 10h10M4 14h16M7 18h10"/>', ar: '<path d="M4 6h16M10 10h10M4 14h16M10 18h10"/>', aj: '<path d="M4 6h16M4 10h16M4 14h16M4 18h16"/>',

		back: '<path d="M19 12H5M11 6l-6 6 6 6"/>',

		sliders: '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>',

		block: '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>', text: '<path d="M5 6h14M12 6v13"/>', align: '<path d="M4 6h16M4 10h10M4 14h16M4 18h10"/>',
		store: '<path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7V5a3 3 0 016 0v2"/>',
		users: '<circle cx="9" cy="8" r="3"/><path d="M3 19a6 6 0 0112 0"/><circle cx="16.5" cy="9.5" r="2.5"/><path d="M16 14a4.5 4.5 0 015 4.5"/>',
		tag: '<path d="M20.6 13.4l-7.2 7.2a2 2 0 01-2.8 0L3 13V4h9l8.6 8.6a2 2 0 010 .8z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
		wallet: '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M16 12.5h5"/><circle cx="17.5" cy="12.5" r="1"/>',
		membership: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="12" r="2.5"/><path d="M14 10h4M14 14h4"/>',
		projects: '<path d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/>',
		globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/>'

	};

	// 2026-12-01 (owner): every app block gets an icon for what it is (they all showed the same cube).
	Object.assign(P, {
		cart: '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 12.2a1.6 1.6 0 001.6 1.3h8.6a1.6 1.6 0 001.6-1.2L21 8H6"/>',
		bag: '<path d="M5 8h14l-1 12H6L5 8z"/><path d="M9 8V6a3 3 0 016 0v2"/>',
		box: '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
		receipt: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
		user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>',
		userplus: '<circle cx="10" cy="8" r="4"/><path d="M3 21a7 7 0 0114 0M19 8v6M16 11h6"/>',
		idcard: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16a3 3 0 016 0M15 10h3M15 14h3"/>',
		card2: '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
		download: '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
		truck: '<path d="M2 6h11v10H2zM13 10h5l3 3v3h-8z"/><circle cx="6" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/>',
		bars: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
		trend: '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
		pie: '<path d="M21 12A9 9 0 1112 3v9z"/><path d="M15 3.5A9 9 0 0120.5 9H15z"/>',
		dollar: '<path d="M12 2v20M17 6H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>',
		percent: '<path d="M19 5L5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
		coins: '<ellipse cx="9" cy="7" rx="6" ry="3"/><path d="M3 7v5c0 1.7 2.7 3 6 3s6-1.3 6-3V7"/><path d="M9 15v2c0 1.7 2.7 3 6 3s6-1.3 6-3v-5c0-1.7-2.7-3-6-3"/>',
		gift: '<rect x="3" y="8" width="18" height="5" rx="1"/><path d="M5 13v8h14v-8M12 8v13M12 8S10.5 3 8 4s0 4 4 4zM12 8s1.5-5 4-4 0 4-4 4z"/>',
		medal: '<circle cx="12" cy="15" r="6"/><path d="M8.5 3L12 9l3.5-6M12 12.5l.9 1.8 2 .3-1.4 1.4.3 2-1.8-.9-1.8.9.3-2-1.4-1.4 2-.3z"/>',
		trophy: '<path d="M8 4h8v5a4 4 0 01-8 0V4zM8 6H4a3 3 0 003 4M16 6h4a3 3 0 01-3 4M12 13v4M8 21h8M9 17h6"/>',
		calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		briefcase: '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5h6v2M3 13h18"/>',
		clipboard: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12l2 2 4-4"/>',
		file: '<path d="M14 3H6v18h12V7l-4-4z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
		chat: '<path d="M21 12a8 8 0 01-11.7 7.1L3 21l1.9-6.3A8 8 0 1121 12z"/>',
		mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
		bell: '<path d="M6 16V11a6 6 0 0112 0v5l2 2H4l2-2zM10 20a2 2 0 004 0"/>',
		heart: '<path d="M12 20s-8-4.8-8-10.5A4.5 4.5 0 0112 7a4.5 4.5 0 018 2.5C20 15.2 12 20 12 20z"/>',
		rss: '<path d="M5 19h.01M5 11a8 8 0 018 8M5 4a15 15 0 0115 15"/>',
		menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
		login: '<path d="M14 4h4a2 2 0 012 2v12a2 2 0 01-2 2h-4M10 16l4-4-4-4M14 12H3"/>',
		key: '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M15 8l2 2"/>',
		shield: '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
		cookie: '<path d="M21 12a9 9 0 11-9-9 3 3 0 004 4 3 3 0 005 5z"/><path d="M8 10h.01M15 15h.01M10 16h.01"/>',
		home: '<path d="M3 11l9-8 9 8M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
		server: '<rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01"/>',
		cloud: '<path d="M7 18a4.5 4.5 0 01-.6-9A6 6 0 0118 9.5 4.3 4.3 0 0117.5 18z"/>',
		rocket: '<path d="M5 15c-1.5 1.5-2 5-2 5s3.5-.5 5-2M9 15l-3-3c1-4 4-8 11-9-1 7-5 10-9 11zM14 9h.01"/>',
		filter: '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
		sort: '<path d="M7 4v16M3 8l4-4 4 4M17 20V4M13 16l4 4 4-4"/>',
		wand: '<path d="M4 20L15 9M14 4v3M19 9h-3M17.5 5.5l-2 2M18 14v2M6 4v2M9 7H7"/>',
		megaphone: '<path d="M3 10v4h4l9 5V5L7 10H3zM19 9a4 4 0 010 6"/>',
		share: '<circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="M8.2 10.8l7.6-3.6M8.2 13.2l7.6 3.6"/>',
		forum: '<path d="M4 4h12v9H8l-4 3V4zM20 8v11l-3-2h-7v-2"/>',
		chartline: '<path d="M3 3v18h18"/><path d="M7 14l4-4 3 3 5-6"/>',
		eyebrow: '<path d="M4 7h10M4 12h16M4 17h12"/>',
		swap: '<path d="M4 8h14l-3-3M20 16H6l3 3"/>',
		send2: '<path d="M22 2L11 13M22 2l-7 20-4-9-9-4z"/>',
		ticket: '<path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z"/><path d="M13 6v12"/>',
		logo: '<circle cx="12" cy="12" r="9"/><path d="M8 12a4 4 0 108 0 4 4 0 00-8 0"/>',
		title: '<path d="M5 6V4h14v2M12 4v16M9 20h6"/>',
		pin: '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0114 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
		cpu: '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 9h6v6H9zM9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
		layoutdash: '<rect x="3" y="3" width="8" height="10" rx="1"/><rect x="13" y="3" width="8" height="6" rx="1"/><rect x="13" y="11" width="8" height="10" rx="1"/><rect x="3" y="15" width="8" height="6" rx="1"/>',
		tabs: '<path d="M3 8h6V5h6v3h6v11H3z"/>'
	});

	/** An icon for an app block from its name (first match wins). */
	function iconFor(label, html) {
		var l = String(label || '').toLowerCase();
		var rules = [
			[/additional field/, 'receipt'],
			[/profile header|profile widget/, 'idcard'],
			[/paying users/, 'dollar'],
			[/completeness/, 'gauge'],
			[/self hosted/, 'server'],
			[/spend summary/, 'coins'],
			[/deliveries/, 'truck'],
			[/mini-cart|cart button|^cart|cart link|add to cart|purchase options/, 'cart'],
			[/checkout|payment method|pay later|paypal|payment cards|billing/, 'card2'],
			[/order (status|summary|totals|downloads)|order cards|orders|your orders|order tracking|order detail|receipt|confirmation|thank you|invoices/, 'receipt'],
			[/download/, 'download'],
			[/shipping|address/, 'truck'],
			[/review/, 'star'],
			[/stock|inventory/, 'box'],
			[/categor|attribute|filter|catalog sorting|results count|terms list|tag cloud/, 'filter'],
			[/product|shop|store|variation|price|best sellers|on sale|newest|top rated|featured/, 'bag'],
			[/account|profile (field|name|@username|member type)|customer account|member$|^member /, 'user'],
			[/avatar|photo|cover/, 'image'],
			[/registration|register|join|invite|sign.?up/, 'userplus'],
			[/login|log in|logout|loginout/, 'login'],
			[/badge|rank|leaderboard/, 'medal'],
			[/trophy|reward|bonus/, 'trophy'],
			[/coupon|redeem|trial code/, 'ticket'],
			[/point|balance|wallet|coin|token|dgen|withdraw|transfer|send points|exchange|ledger/, 'coins'],
			[/commission|earnings|revenue|sales|refund|visits|funnel|calculator|customers/, 'dollar'],
			[/chart|history|circulation|trend|workload/, 'chartline'],
			[/kpi|stats|live data|pipeline|by stage|proposal value|community/, 'bars'],
			[/dashboard heading|dashboard tabs|tabs|menu navigation|filter bar/, 'tabs'],
			[/dashboard|portal/, 'layoutdash'],
			[/affiliate|referr|network offer|share/, 'share'],
			[/hiring|careers|roles|job|application status|applicant/, 'briefcase'],
			[/team|members|friends|online|recently active|people/, 'users'],
			[/group/, 'users'],
			[/task|retainer|support ticket|bookings/, 'clipboard'],
			[/calendar|date|booking/, 'calendar'],
			[/project|proposal|contract|vendor|consult|section/, 'projects'],
			[/chat|talk flows chat|aipa media/, 'chat'],
			[/form|wireframe/, 'form'],
			[/forum|topic|activity|notices|latest activities|networkwide|posts/, 'forum'],
			[/notification|bell/, 'bell'],
			[/email|mail/, 'mail'],
			[/navigation|menu|page list/, 'menu'],
			[/search/, 'search'],
			[/site logo|logo/, 'logo'],
			[/title|tagline|heading|hero/, 'title'],
			[/excerpt|content|text/, 'text'],
			[/featured image|image|gallery|slide/, 'image'],
			[/rss|feed/, 'rss'],
			[/privacy|trust|cookie|consent/, 'shield'],
			[/plan|membership|pricing|limits|upgrade|change plan/, 'membership'],
			[/server|container|hosting|gcp|backup|domain|site actions|my sites|current site/, 'server'],
			[/cloud|wordpress/, 'cloud'],
			[/template|archive|legacy|classic|accordion|template part/, 'section'],
			[/launch|rocket/, 'rocket'],
			[/financial|projection|investment/, 'pie'],
			[/hook|trigger|action/, 'spark'],
			[/scroll scene|video/, 'video'],
			[/messages/, 'chat'],
			[/breadcrumb|link/, 'link'],
			[/calendar|rss|archives/, 'calendar'],
			[/shortcode/, 'short']
		];
		for (var i = 0; i < rules.length; i++) { if (rules[i][0].test(l)) return rules[i][1]; }
		return 'block';
	}

	function ic(name, cls) { return '<svg class="gsb-ico ' + (cls || '') + '" viewBox="0 0 24 24" aria-hidden="true">' + (P[name] || P.block) + '</svg>'; }



	/* =========================================================================================

	 * Library: widgets, layout items and section patterns

	 * ======================================================================================= */

	var IMG_PH = 'aspect-ratio: 16 / 10; border-radius: 18px; background: linear-gradient(135deg, var(--wp--preset--color--brand-primary), var(--wp--preset--color--brand-secondary));';

	var W = {

		section: { label: 'Section', icon: 'section', role: 'section', html: '<section data-gsb="section" data-gsb-host class="gsb-section alignfull" style="min-height: 560px;"></section>' },

		container: { label: 'Container', icon: 'container', role: 'container', html: '<div data-gsb="container" class="gsb-c"></div>' },

		row: { label: 'Row', icon: 'row', role: 'container', html: '<div data-gsb="container" class="gsb-c" style="flex-direction: row; flex-wrap: wrap; align-items: center;"></div>' },

		columns: { label: 'Columns', icon: 'columns', role: 'container', html: '<div data-gsb="container" class="gsb-c" style="flex-direction: row; gap: 32px;"><div data-gsb="container" class="gsb-c" style="flex: 1 1 0;"><h3>Left column</h3><p>Add anything here.</p></div><div data-gsb="container" class="gsb-c" style="flex: 1 1 0;"><h3>Right column</h3><p>And here.</p></div></div>' },

		grid: { label: 'Grid', icon: 'grid', role: 'container', html: '<div data-gsb="container" class="gsb-c" data-gsb-layout="grid" style="grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px;"><div data-gsb="container" class="gsb-c gsb-card"><h3>First</h3><p>A short line about it.</p></div><div data-gsb="container" class="gsb-c gsb-card"><h3>Second</h3><p>A short line about it.</p></div><div data-gsb="container" class="gsb-c gsb-card"><h3>Third</h3><p>A short line about it.</p></div></div>' },

		free: { label: 'Free canvas', icon: 'free', role: 'container', html: '<div data-gsb="container" class="gsb-c" data-gsb-layout="free" style="height: 440px;"><h2 style="left: 6%; top: 60px; width: 52%;">Place anything anywhere</h2><p style="left: 6%; top: 190px; width: 40%;">Drag items to position them. Resize from the corners.</p></div>' },

		card: { label: 'Card', icon: 'card', role: 'container', html: '<div data-gsb="container" class="gsb-c gsb-card" data-gsb-hover="lift"><span class="gsb-icon">✦</span><h3>Card title</h3><p>Say what makes this worth a click.</p></div>' },

		paragraph: { label: 'Paragraph', icon: 'para', html: '<p>Write something people will want to read.</p>' },

		heading: { label: 'Heading', icon: 'heading', html: '<h2>Your headline</h2>' },

		list: { label: 'List', icon: 'list', html: '<ul><li>First point</li><li>Second point</li><li>Third point</li></ul>' },

		quote: { label: 'Quote', icon: 'quote', html: '<blockquote><p>“Words worth repeating.”</p><cite>Name, Title</cite></blockquote>' },

		code: { label: 'Code', icon: 'code', html: '<pre><code>const hello = "world";</code></pre>' },

		details: { label: 'Details', icon: 'details', html: '<details class="gsb-details"><summary>A question people ask</summary><p>The answer, in a sentence or two.</p></details>' },

		math: { label: 'Math', icon: 'math', html: '<p style="font-family: var(--gs-font-mono, monospace); font-size: 1.25rem; text-align: center;">a² + b² = c²</p>' },

		preformatted: { label: 'Preformatted', icon: 'pre', html: '<pre>Text that keeps   its spacing.</pre>' },

		pullquote: { label: 'Pullquote', icon: 'pull', html: '<blockquote style="text-align: center; font-family: var(--gs-font-heading); font-size: 1.75rem; line-height: 1.3; padding: 24px 0; border-top: 1px solid #ffffff2e; border-bottom: 1px solid #ffffff2e;"><p>“A line that deserves the spotlight.”</p></blockquote>' },

		image: { label: 'Image', icon: 'image', html: '<div data-gsb="widget" data-gsb-kind="image" style="' + IMG_PH + '"></div>', after: 'pickImage' },

		gallery: { label: 'Gallery', icon: 'gallery', html: '<div data-gsb="widget" data-gsb-kind="gallery" class="gsb-gallery" style="grid-template-columns: repeat(3, minmax(0, 1fr));"></div>', after: 'pickGallery' },

		video: { label: 'Video', icon: 'video', html: '<div data-gsb="widget" data-gsb-kind="video" style="' + IMG_PH + '"></div>', after: 'pickVideo' },

		table: { label: 'Table', icon: 'table', html: '<table class="gsb-table"><thead><tr><th>Plan</th><th>For</th><th>Price</th></tr></thead><tbody><tr><td>Starter</td><td>Getting going</td><td>$0</td></tr><tr><td>Pro</td><td>Growing teams</td><td>$29</td></tr></tbody></table>' },

		button: { label: 'Button', icon: 'button', html: '<a class="gsb-btn gsb-btn--primary" href="#">Get started</a>' },

		buttons: { label: 'Buttons', icon: 'button', role: 'container', html: '<div data-gsb="container" class="gsb-c" style="flex-direction: row; flex-wrap: wrap; gap: 12px; align-items: center;"><a class="gsb-btn gsb-btn--primary" href="#">Get started</a><a class="gsb-btn gsb-btn--secondary" href="#">Learn more</a></div>' },

		spacer: { label: 'Spacer', icon: 'spacer', html: '<div data-gsb="widget" data-gsb-kind="spacer" class="gsb-spacer" aria-hidden="true"></div>' },

		divider: { label: 'Divider', icon: 'divider', html: '<hr class="gsb-divider">' },

		eyebrow: { label: 'Eyebrow', icon: 'text', html: '<p class="gsb-eyebrow">New</p>' },

		icon: { label: 'Icon', icon: 'star', html: '<span data-gsb="widget" data-gsb-kind="icon" class="gsb-icon">✦</span>' },

		embed: { label: 'Embed', icon: 'embed', html: '<iframe class="gsb-embed" src="https://www.youtube-nocookie.com/embed/" title="Embedded video" allowfullscreen loading="lazy"></iframe>', after: 'askEmbed' },

		html: { label: 'Custom HTML', icon: 'html', html: '<div data-gsb="html"><p>Custom HTML</p></div>', after: 'editHtml' },

		shortcode: { label: 'Shortcode', icon: 'short', html: '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="Shortcode"><div class="gsb-live-src">[shortcode]</div></div>' }

	};

	function shapeHtml(kind, size, fill) { return '<div data-gsb="widget" data-gsb-kind="shape" data-gsb-shape="' + kind + '" class="gsb-shape" style="' + size + ' ' + (fill || 'background-color: var(--wp--preset--color--brand-primary);') + '"></div>'; }

	[['rect', 'Rectangle', 'sq', 'width: 240px; height: 150px;'], ['rounded', 'Rounded', 'rounded', 'width: 240px; height: 150px;'], ['circle', 'Circle', 'circle', 'width: 180px; height: 180px;'], ['pill', 'Pill', 'pill', 'width: 240px; height: 72px;'],

		['triangle', 'Triangle', 'triangle', 'width: 180px; height: 160px;'], ['diamond', 'Diamond', 'diamond', 'width: 180px; height: 180px;'], ['hexagon', 'Hexagon', 'hex', 'width: 190px; height: 170px;'], ['star', 'Star', 'star', 'width: 180px; height: 180px;'],

		['blob', 'Blob', 'blob', 'width: 260px; height: 230px;'], ['ring', 'Ring', 'ring', 'width: 180px; height: 180px;', 'border: 14px solid var(--wp--preset--color--brand-primary); background-color: transparent;'], ['line', 'Line', 'line', 'width: 260px; height: 4px;'], ['arrow', 'Arrow', 'arrow', 'width: 220px; height: 90px;']

	].forEach(function (x) { W['shape_' + x[0]] = { label: x[1], icon: x[2], html: shapeHtml(x[0], x[3], x[4]) }; });

	// Layout panel (owner 2026-11-30): empty Container / Row / Grid. data-gsb-drop = widgets dragged over them drop into their flow.

	W.layout_container = { label: 'Container', icon: 'container', role: 'container', html: '<div data-gsb="container" data-gsb-drop class="gsb-c" style="padding: 24px;"></div>' };

	W.layout_row = { label: 'Row', icon: 'row', role: 'container', html: '<div data-gsb="container" data-gsb-drop class="gsb-c" style="flex-direction: row; flex-wrap: wrap; align-items: center; padding: 16px; width: 80%;"></div>' };

	W.layout_grid = { label: 'Grid', icon: 'grid', role: 'container', html: '<div data-gsb="container" data-gsb-drop class="gsb-c" data-gsb-layout="grid" style="grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; width: 80%;"><div data-gsb="container" data-gsb-drop class="gsb-c"></div><div data-gsb="container" data-gsb-drop class="gsb-c"></div><div data-gsb="container" data-gsb-drop class="gsb-c"></div></div>' };

	// 2026-12-01 (owner): Accordion and Tabs - containers whose items / panels hold any blocks (runtime: gend-society
	// inc/builder-interactive.php). Settings: inspector section 'Accordion' / 'Tabs' (ixControls).
	var ACC_ITEM = function (t, body) { return '<div data-gsb="container" class="gsb-c gs-acc__item"><h3 class="gs-acc__head">' + t + '</h3><div data-gsb="container" class="gsb-c gs-acc__body"><p>' + body + '</p></div></div>'; };
	W.accordion = { label: 'Accordion', icon: 'details', role: 'container', html: '<div data-gsb="container" class="gsb-c gs-acc gs-acc--separated" data-gs-acc-open="first" data-gs-acc-multi="no" data-gs-acc-icon="chevron" data-gs-acc-iconpos="right" style="width:100%">' + ACC_ITEM('What is included?', 'Everything you need to get started, set up for you.') + ACC_ITEM('How long does it take?', 'Most people are up and running the same day.') + ACC_ITEM('Can I change it later?', 'Yes - every part stays editable.') + '</div>' };
	// Carousel: slides are containers holding any blocks (owner 2026-12-01: advanced carousel for media).
	var CAR_SLIDE = function (n, t, body) { return '<div data-gsb="container" class="gsb-c gs-car__slide" data-label="Slide ' + n + '" style="background:linear-gradient(135deg,#2a0f3a,#0f1a33);border-radius:18px;padding:40px;min-height:260px;justify-content:flex-end"><h3>' + t + '</h3><p>' + body + '</p></div>'; };
	W.carousel = { label: 'Carousel', icon: 'gallery', role: 'container', html: '<div data-gsb="container" class="gsb-c gs-car" data-gs-car-per="1" data-gs-car-per-t="1" data-gs-car-per-m="1" data-gs-car-effect="slide" data-gs-car-auto="yes" data-gs-car-int="5000" data-gs-car-pause="yes" data-gs-car-loop="yes" data-gs-car-arrows="yes" data-gs-car-arrowpos="inside" data-gs-car-dots="dots" data-gs-car-swipe="yes" style="width:100%">' + CAR_SLIDE(1, 'First slide', 'Put images, text and buttons on each slide.') + CAR_SLIDE(2, 'Second slide', 'Slides change by themselves, by arrows, dots or a swipe.') + CAR_SLIDE(3, 'Third slide', 'Show one at a time or several side by side.') + '</div>' };
	var TAB_PANEL = function (t, body) { return '<div data-gsb="container" class="gsb-c gs-tabs__panel" data-label="' + t + '"><h3>' + t + '</h3><p>' + body + '</p></div>'; };
	W.tabs = { label: 'Tabs', icon: 'tabs', role: 'container', html: '<div data-gsb="container" class="gsb-c gs-tabs gs-tabs--pills" data-gs-tabs-align="left" data-gs-tabs-pos="top" data-gs-tabs-event="click" data-gs-tabs-anim="fade" style="width:100%"><div data-gsb="html" class="gs-tabs__nav" role="tablist"><button type="button" class="gs-tabs__btn">Overview</button><button type="button" class="gs-tabs__btn">Features</button><button type="button" class="gs-tabs__btn">Pricing</button></div>' + TAB_PANEL('Overview', 'What it is, in a sentence or two.') + TAB_PANEL('Features', 'The three things people love most.') + TAB_PANEL('Pricing', 'Simple plans that grow with you.') + '</div>' };

	// App widgets (store, social, sales, wallet…): everything the site can render, as live widgets.

	var APP_GROUPS = [];

	var CONTENT_APPS = [];

	(function () {

		var byGroup = {};

		// Each block in a group gets its own icon: its best match, else a related one, else any unused (owner: unique icons).
		var ALT = {
			dollar: ['coins', 'percent', 'trend', 'pie', 'receipt', 'card2', 'wallet', 'gift', 'bars', 'chartline'],
			share: ['link', 'megaphone', 'send2', 'userplus', 'swap', 'rocket', 'spark'],
			coins: ['wallet', 'dollar', 'swap', 'gift', 'ticket', 'card2', 'chartline', 'bars', 'pie'],
			medal: ['trophy', 'star', 'gift', 'spark', 'heart'],
			bag: ['box', 'tag', 'store', 'star', 'gift', 'cart', 'filter', 'sort'],
			receipt: ['card2', 'truck', 'download', 'file', 'clipboard', 'cart', 'bag'],
			user: ['idcard', 'userplus', 'users', 'heart', 'shield', 'key', 'membership'],
			users: ['user', 'userplus', 'idcard', 'forum', 'chat', 'heart', 'share'],
			forum: ['chat', 'mail', 'megaphone', 'rss', 'bell', 'heart'],
			filter: ['sort', 'tag', 'list', 'search', 'grid'],
			projects: ['briefcase', 'clipboard', 'file', 'calendar', 'clock', 'layoutdash', 'cpu', 'wand'],
			server: ['cloud', 'cpu', 'globe', 'shield', 'key', 'rocket', 'gauge'],
			layoutdash: ['grid', 'bars', 'tabs', 'gauge', 'chartline', 'pie'],
			bars: ['chartline', 'pie', 'trend', 'gauge', 'layoutdash'],
			card2: ['receipt', 'wallet', 'coins', 'shield', 'key'],
			membership: ['idcard', 'star', 'key', 'ticket', 'shield'],
			title: ['heading', 'text', 'para', 'eyebrow', 'sparkle'],
			section: ['container', 'columns', 'grid', 'sidebar', 'row']
		};
		var POOL = Object.keys(P).filter(function (k) { return ['block', 'chev', 'chevr', 'grip', 'dots', 'x', 'minus', 'al', 'ac', 'ar', 'aj', 'back', 'undo', 'redo', 'up', 'trash', 'copy', 'eyeoff', 'sq', 'rounded', 'circle', 'pill', 'triangle', 'diamond', 'hex', 'ring', 'blob', 'line', 'desktop', 'tablet', 'phone'].indexOf(k) === -1; });
		var usedIn = {};
		var pickIcon = function (group, best) {
			var used = usedIn[group] = usedIn[group] || {};
			var tries = [best].concat(ALT[best] || [], POOL);
			for (var t = 0; t < tries.length; t++) { if (P[tries[t]] && !used[tries[t]]) { used[tries[t]] = true; return tries[t]; } }
			return best;
		};

		(C.apps || []).forEach(function (a, i) {

			var key = 'app_' + i;

			W[key] = { label: a.l, icon: pickIcon(a.g, iconFor(a.l, a.h)), html: a.h, after: 'refreshLive', app: true };

			(byGroup[a.g] = byGroup[a.g] || []).push(key);

		});

		Object.keys(byGroup).forEach(function (g) {
			// Forms & chat (and anything the site files under Content) join the Content group.
			if (g === 'Forms & chat' || g === 'Content') { CONTENT_APPS = CONTENT_APPS.concat(byGroup[g]); return; }
			APP_GROUPS.push([g, byGroup[g]]);
		});
		var siteGrp = null;
		for (var si = 0; si < APP_GROUPS.length; si++) {
			if (APP_GROUPS[si][0] === 'Site') { siteGrp = APP_GROUPS[si]; break; }
		}
		if (!siteGrp) { siteGrp = ['Site', []]; APP_GROUPS.push(siteGrp); }
		siteGrp[1].push('html', 'shortcode');

	}());


	function catIcon(label) {
		var l = (label || '').toLowerCase();
		if (l === 'text' || l === 'content') return 'text';
		if (l.indexOf('dashboard') > -1) return 'grid';
		if (l.indexOf('team') > -1) return 'users';
		if (l === 'shapes') return 'diamond';
		if (l === 'media') return 'image';
		if (l === 'layout' || l === 'layouts') return 'section';
		if (l.indexOf('store') > -1) return 'store';
		if (l.indexOf('social') > -1) return 'users';
		if (l.indexOf('sales') > -1 || l.indexOf('affiliate') > -1) return 'tag';
		if (l.indexOf('wallet') > -1 || l.indexOf('reward') > -1) return 'wallet';
		if (l.indexOf('member') > -1) return 'membership';
		if (l.indexOf('project') > -1) return 'projects';
		if (l.indexOf('form') > -1 || l.indexOf('chat') > -1) return 'form';
		if (l.indexOf('site') > -1) return 'globe';
		return 'sliders';
	}

	var MEDIA_BLOCK_KEYS = ['image', 'gallery', 'carousel', 'video', 'embed', 'table', 'button'];
	var LAYOUT_BLOCK_KEYS = ['section', 'layout_container', 'layout_row', 'layout_grid', 'spacer', 'divider', 'icon', 'shape_rect', 'shape_rounded', 'shape_circle', 'shape_pill', 'shape_triangle', 'shape_diamond', 'shape_hexagon', 'shape_star', 'shape_blob', 'shape_ring', 'shape_line', 'shape_arrow'];

	// 2026-12-01 (owner): text, media blocks and forms & chat are one group, Content.
	var GROUPS = [

		['Content', ['paragraph', 'heading', 'list', 'quote', 'code', 'details', 'accordion', 'tabs', 'math', 'preformatted', 'pullquote', 'eyebrow'].concat(MEDIA_BLOCK_KEYS, CONTENT_APPS)]

	];

	var SIDEBAR_ORDER = [
		'content',
		'site',
		'dashboards & data',
		'store',
		'sales & affiliates',
		'projects & work',
		'team & hr',
		'social & community',
		'wallet & rewards',
		'membership & plans'
	];
	// 2026-12-01 (owner): the rail shows sets; a set's groups are its top menu.
	// Matches the Theme builder's menu: App, Store, Social (plus Content for text, media and forms).
	var RAIL_SETS = [
		['Content', ['Content', '__media']],
		['App', ['Site', 'Dashboards & data']],
		['Store', ['Shop', 'Products', 'Orders', 'Account', 'Store', 'Sales & affiliates', 'Projects & work', 'Membership & plans']],
		['Social', ['Social & community', 'Team & HR', 'Wallet', 'Rewards']]
	];
	var blockSet = '';
	function railEntries() {
		var have = {};
		orderedBlockGroups().forEach(function (g) { have[g[0]] = true; });
		var inSet = {};
		var out = [];
		RAIL_SETS.forEach(function (s) {
			var members = s[1].filter(function (m) { return m === '__media' || have[m]; });
			members.forEach(function (m) { inSet[m] = true; });
			if (members.filter(function (m) { return m !== '__media'; }).length) out.push([s[0], members]);
		});
		orderedBlockGroups().forEach(function (g) { if (!inSet[g[0]]) out.push([g[0], [g[0]]]); });
		return out;
	}
	function setOf(name) {
		var r = railEntries();
		for (var i = 0; i < r.length; i++) { if (r[i][0] === name) return r[i]; }
		return null;
	}

	function orderedBlockGroups() {
		return GROUPS.concat(APP_GROUPS).slice().sort(function (a, b) {
			var ia = SIDEBAR_ORDER.indexOf((a[0] || '').toLowerCase());
			var ib = SIDEBAR_ORDER.indexOf((b[0] || '').toLowerCase());
			if (ia === -1) ia = 999;
			if (ib === -1) ib = 999;
			return ia - ib;
		});
	}



	// Section patterns: brand presets only, so they follow the style guide.

	function secOpen(extra, style) { return '<section data-gsb="section" class="gsb-section alignfull' + (extra ? ' ' + extra : '') + '"' + (style ? ' style="' + style + '"' : '') + '>'; }

	var PATTERNS = [

		{ id: 'gend-aiwb-hero', name: 'AI Web Builder Hero', category: 'Heroes', thumb: "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 320 160\" width=\"100%\" height=\"100%\" preserveAspectRatio=\"xMidYMid slice\"><defs><linearGradient id=\"ta-bg\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"1\"><stop offset=\"0%\" stop-color=\"#f7f4fc\"/><stop offset=\"100%\" stop-color=\"#ede5f7\"/></linearGradient><radialGradient id=\"ta-glow\" cx=\"75%\" cy=\"40%\" r=\"50%\"><stop offset=\"0%\" stop-color=\"#e06bff\" stop-opacity=\"0.35\"/><stop offset=\"100%\" stop-color=\"#e06bff\" stop-opacity=\"0\"/></radialGradient><linearGradient id=\"ta-btn\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"0\"><stop offset=\"0%\" stop-color=\"#b608c9\"/><stop offset=\"100%\" stop-color=\"#e06bff\"/></linearGradient></defs><rect width=\"320\" height=\"160\" fill=\"url(#ta-bg)\"/><rect width=\"320\" height=\"160\" fill=\"url(#ta-glow)\"/><circle cx=\"22\" cy=\"34\" r=\"3\" fill=\"#b608c9\"/><rect x=\"30\" y=\"31\" width=\"60\" height=\"6\" rx=\"3\" fill=\"#b608c9\" opacity=\"0.7\"/><rect x=\"22\" y=\"46\" width=\"110\" height=\"10\" rx=\"3\" fill=\"#1a1523\" opacity=\"0.85\"/><rect x=\"22\" y=\"60\" width=\"90\" height=\"10\" rx=\"3\" fill=\"#1a1523\" opacity=\"0.75\"/><rect x=\"22\" y=\"74\" width=\"70\" height=\"10\" rx=\"3\" fill=\"#b608c9\" opacity=\"0.8\"/><rect x=\"22\" y=\"92\" width=\"130\" height=\"5\" rx=\"2\" fill=\"#655b78\" opacity=\"0.5\"/><rect x=\"22\" y=\"101\" width=\"120\" height=\"5\" rx=\"2\" fill=\"#655b78\" opacity=\"0.4\"/><rect x=\"22\" y=\"115\" width=\"70\" height=\"22\" rx=\"11\" fill=\"url(#ta-btn)\"/><rect x=\"98\" y=\"115\" width=\"70\" height=\"22\" rx=\"11\" fill=\"none\" stroke=\"#d9d1e3\" stroke-width=\"1.5\"/><rect x=\"98\" y=\"115\" width=\"70\" height=\"22\" rx=\"11\" fill=\"#fff\" opacity=\"0.6\"/><rect x=\"185\" y=\"10\" width=\"125\" height=\"140\" rx=\"12\" fill=\"#1a1523\" opacity=\"0.08\"/><circle cx=\"248\" cy=\"80\" r=\"45\" fill=\"#b608c9\" opacity=\"0.12\"/><circle cx=\"248\" cy=\"80\" r=\"28\" fill=\"#e06bff\" opacity=\"0.15\"/><circle cx=\"248\" cy=\"80\" r=\"14\" fill=\"#b608c9\" opacity=\"0.3\"/><rect x=\"195\" y=\"100\" width=\"90\" height=\"32\" rx=\"8\" fill=\"#fff\" opacity=\"0.9\"/><rect x=\"203\" y=\"108\" width=\"40\" height=\"4\" rx=\"2\" fill=\"#b608c9\" opacity=\"0.5\"/><rect x=\"203\" y=\"116\" width=\"60\" height=\"4\" rx=\"2\" fill=\"#1a1523\" opacity=\"0.3\"/></svg>",

			html: '<section data-gsb="section" class="gsb-section alignfull rch-hero-bg" style="padding:0;min-height:860px;overflow:hidden;position:relative;--rch-page:#f7f4fc;--rch-accent:#b608c9;--rch-glow:#e06bff;--rch-ink:#1a1523;--rch-muted:#655b78;--rch-panel:#ffffff;"><div data-gsb="html" style="position:absolute;inset:0;pointer-events:none;z-index:0;"><style>.rch-hero-bg{background-color:var(--rch-page,#f7f4fc);color:var(--rch-ink,#1a1523);}.rch-hero-bg .bg{position:absolute;inset:0;overflow:hidden;pointer-events:none;z-index:0;}.rch-hero-bg .bg i{position:absolute;border-radius:50%;filter:blur(90px);opacity:.48;}.rch-hero-bg .bg .b1{left:-8%;top:-12%;width:52vw;height:44vw;background:radial-gradient(closest-side,color-mix(in srgb,var(--rch-glow,#e06bff) 26%,transparent),transparent);}.rch-hero-bg .bg .b2{right:-10%;top:-6%;width:48vw;height:42vw;background:radial-gradient(closest-side,color-mix(in srgb,var(--rch-accent,#b608c9) 14%,transparent),transparent);}.rch-hero-bg .bg .b3{left:22%;top:22%;width:56vw;height:36vw;background:radial-gradient(closest-side,rgba(255,255,255,.95),transparent);opacity:.9;}.rch-hero-bg .bg .b4{left:50%;bottom:-14%;width:60vw;height:32vw;transform:translateX(-50%);background:radial-gradient(closest-side,color-mix(in srgb,var(--rch-glow,#e06bff) 14%,transparent),transparent);}.rch-hero-bg .dome{position:absolute;left:50%;top:404px;width:960px;height:520px;margin-left:-480px;border-radius:50%;background:radial-gradient(50% 48% at 50% 0%,color-mix(in srgb,var(--rch-accent,#b608c9) 24%,transparent),color-mix(in srgb,var(--rch-accent,#b608c9) 6%,transparent) 52%,transparent 75%);-webkit-mask-image:linear-gradient(#000 0 65%,transparent);mask-image:linear-gradient(#000 0 65%,transparent);}.rch-hero-bg .beacon{position:absolute;z-index:5;left:50%;top:374px;width:60px;height:60px;margin-left:-30px;pointer-events:none;}.rch-hero-bg .btile{width:100%;height:100%;border-radius:18px;overflow:hidden;background-color:var(--rch-accent,#b608c9);display:grid;place-items:center;box-shadow:inset 0 1px 0 rgba(255,255,255,.3),0 0 0 6px rgba(255,255,255,.72),0 0 0 7px color-mix(in srgb,var(--rch-accent,#b608c9) 22%,transparent),0 18px 34px -12px color-mix(in srgb,var(--rch-accent,#b608c9) 75%,transparent);}.rch-hero-bg .btile img{width:100%;height:100%;object-fit:cover;display:block;}.rch-hero-bg .compose{position:absolute;z-index:5;left:50%;top:448px;pointer-events:none;}.rch-hero-bg .cen{position:absolute;left:0;top:0;transform:translateX(-50%);width:max-content;}.rch-hero-bg .cbox{display:flex;align-items:center;gap:8px;height:30px;padding:0 13px 0 5px;border-radius:999px;background:rgba(255,255,255,.94);border:1px solid color-mix(in srgb,var(--rch-accent,#b608c9) 18%,transparent);box-shadow:0 14px 30px -14px rgba(45,16,64,.35);font-size:13px;color:var(--rch-ink,#1a1523);white-space:nowrap;transform-origin:50% 0;}.rch-hero-bg .cbox .lab{height:20px;padding:0 8px;border-radius:999px;background:color-mix(in srgb,var(--rch-accent,#b608c9) 12%,#f5e6fa);color:var(--rch-accent,#b608c9);font:500 11px/20px "JetBrains Mono",ui-monospace,monospace;}.rch-hero-bg .caret{width:1.5px;height:14px;margin-left:-4px;background:var(--rch-accent,#b608c9);animation:rch-blink 1s steps(1) infinite;display:inline-block;}@keyframes rch-blink{50%{opacity:0;}}.rch-hero-bg .crowd{position:absolute;z-index:2;left:0;right:0;top:500px;height:360px;pointer-events:none;}.rch-hero-bg .fx{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:3;}.rch-hero-bg .pw{position:absolute;left:0;}.rch-hero-bg .pe{width:100%;height:100%;will-change:transform;transform-origin:50% 88%;}.rch-hero-bg .hp{position:relative;width:100%;height:100%;}.rch-hero-bg .pw img{display:block;width:100%;height:100%;transition:filter .45s,transform .5s cubic-bezier(.3,1.6,.5,1);}.rch-hero-bg .ok{position:absolute;left:64%;top:8%;width:24px;height:24px;border-radius:50%;background:var(--rch-accent,#b608c9);box-shadow:0 0 0 2.5px #fff,0 6px 12px -4px color-mix(in srgb,var(--rch-accent,#b608c9) 60%,transparent);display:grid;place-items:center;transform:scale(0);transition:transform .45s cubic-bezier(.3,1.7,.5,1);}.rch-hero-bg .ok svg{width:13px;height:13px;}.rch-hero-bg .pw.done .ok{transform:scale(1);}.rch-hero-bg .tip{position:absolute;z-index:4;left:0;top:0;pointer-events:none;will-change:transform;}.rch-hero-bg .tip .cen{top:auto;bottom:0;}.rch-hero-bg .tbox{position:relative;display:flex;align-items:center;gap:8px;height:36px;padding:0 13px 0 7px;border-radius:12px;background:var(--rch-panel,#fff);border:1px solid rgba(26,21,35,.08);box-shadow:0 18px 40px -16px rgba(45,16,64,.35),0 2px 6px -2px rgba(45,16,64,.1);font-size:13px;font-weight:600;color:var(--rch-ink,#1a1523);white-space:nowrap;transform:scale(0);opacity:0;transform-origin:50% 100%;}.rch-hero-bg .tbox::after{content:"";position:absolute;left:50%;bottom:-5px;width:9px;height:9px;margin-left:-5px;background:var(--rch-panel,#fff);border-right:1px solid rgba(26,21,35,.08);border-bottom:1px solid rgba(26,21,35,.08);transform:rotate(45deg);}.rch-hero-bg .tbox.reply{font-weight:500;}.rch-hero-bg .tg{display:inline-flex;align-items:center;height:22px;padding:0 7px;border-radius:6px;font-size:12px;font-weight:600;}.rch-hero-bg .tg.caution{color:#8c4b00;background:#fdf1dc;}.rch-hero-bg .tg.route{color:#8a0599;background:#f5e2fa;}.rch-hero-bg .tg.plain{color:#1a678a;background:#e1f2f9;}</style><div class="bg" aria-hidden="true"><i class="b1"></i><i class="b2"></i><i class="b3"></i><i class="b4"></i><div class="dome"></div></div><div class="crowd" aria-hidden="true"></div><canvas class="fx" aria-hidden="true"></canvas><div class="rch-tips" aria-hidden="true"></div><div class="beacon" aria-hidden="true"><div class="btile"><img class="skip-lazy" data-no-lazy="1" src="https://gend.me/wp-content/uploads/2026/11/gend-rabbit.jpg" alt="GenD" width="60" height="60" loading="eager" decoding="sync"></div></div><div class="compose" aria-hidden="true"><div class="cen"><div class="cbox"><span class="lab">AI &middot; Layout</span><span class="txt">Generating hero section&hellip;</span><i class="caret"></i></div></div></div></div><div data-gsb="container" class="gsb-c" style="position:relative;z-index:6;max-width:780px;margin:0 auto;padding:64px 20px 0;display:flex;flex-direction:column;align-items:center;text-align:center;gap:0;"><p class="gsb-eyebrow" style="color:var(--rch-accent,#b608c9);margin:0 0 18px;letter-spacing:.08em;">AI-Powered Web Builder</p><h1 style="font-family:\'Playfair Display\',Georgia,serif;font-size:clamp(42px,5.2vw,72px);line-height:1.04;letter-spacing:-.035em;color:var(--rch-ink,#1a1523);margin:0;">Websites that actually <em style="color:var(--rch-accent,#b608c9);font-style:italic;">ship themselves.</em></h1><p style="font-size:clamp(16px,1.7vw,18px);line-height:1.6;color:var(--rch-muted,#655b78);max-width:560px;margin:18px auto 26px;">GenD captures your vision, designs every section, writes conversion-ready copy, and launches straight to your domain. One workspace instead of five tools.</p><div data-gsb="container" class="gsb-c" style="flex-direction:row;flex-wrap:wrap;justify-content:center;gap:12px;"><a class="gsb-btn gsb-btn--primary" href="/launch/" style="border-radius:100px;padding:13px 26px;background:var(--rch-accent,#b608c9);color:#fff;font-weight:600;text-decoration:none;box-shadow:0 12px 28px -10px color-mix(in srgb,var(--rch-accent,#b608c9) 65%,transparent);">Start Free Trial &rarr;</a><a class="gsb-btn gsb-btn--secondary" href="#how-it-works" style="border-radius:100px;padding:13px 26px;background:var(--rch-panel,#fff);color:var(--rch-ink,#1a1523);border:1px solid color-mix(in srgb,var(--rch-accent,#b608c9) 18%,#d9d1e3);font-weight:600;text-decoration:none;">See how it works</a></div></div><div data-gsb="html" style="display:none;"><script>(function(){ function initRch(root){ if(!root||root.dataset.rchInit)return; var crowd=root.querySelector(\'.crowd\'),fx=root.querySelector(\'.fx\'),btile=root.querySelector(\'.btile\'); var cbox=root.querySelector(\'.cbox\'),clab=root.querySelector(\'.cbox .lab\'),ctxt=root.querySelector(\'.cbox .txt\'); if(!crowd||!fx||!btile||!cbox)return; root.dataset.rchInit=\'1\'; var doc=root.ownerDocument,win=doc.defaultView||window; var frozen=win.matchMedia&&win.matchMedia(\'(prefers-reduced-motion:reduce)\').matches; var ASSET=function(id){return\'https://wbarljqnwyapytycfglm.supabase.co/storage/v1/object/public/canvas_assets/c5b084d7-d978-4942-8775-19c92226e9c1/\'+id+\'.svg\';}; var PEEPS=["381d6479-f5b5-49ca-82f3-474c87c62996","9df39fca-20db-4273-bf7e-488d04a13321","3c8ee64a-67b3-4a2c-84d5-c665c725e7c5","3ccafa92-f479-4885-a6fb-0af92993b7f6","735686b6-9bd5-4ab1-9fe6-59c50b5e2eb0","3f775475-8920-4f55-b7c1-16bf192a0b1f","b56ceaf5-7fb3-40a2-bb1a-d41c547c71ca","4bd0452d-b321-4488-b57a-0c52dc73ceb1","5d3553c5-a46f-4238-bcb5-02ff60b0f907","6669baf9-e6d8-476b-abd4-e3d52517aee8","2a2fffcb-9e4e-4610-a2ec-c2c334e29001","742a5c0b-c77f-4ab3-96eb-dbca387f5ff8","da0b3073-d6fd-46d2-a1f6-747fbfedf2b1","d9738cd5-9685-47c4-9eab-e004c4d83776","706557e0-8408-4b07-bcab-2968cf4c493e","45a054f3-181d-4746-983d-12be5078e2f0","38ab3806-883c-4868-9198-a1db96941d06","6a165ed6-e6e5-4695-9aff-bd2cd51c4b1e","c5d7e55b-3899-4297-8632-a5f6a186ac05","25b3470e-e046-42f5-9b36-591d37e72d28"].map(ASSET); var DATA=[ {tag:"Prompt",tc:"caution",signal:"SaaS founder needs a launch page today",lab:"AI \\u00b7 Layout",line:"Generating hero, pricing & waitlist \\u2014",rtag:"Published",rc:"route",reply:"Live on custom domain in 42 seconds!"}, {tag:"Redesign",tc:"route",signal:"Agency client wants a modern portfolio",lab:"AI \\u00b7 Theme",line:"Applying palette & kinetic typography \\u2014",rtag:"Approved",rc:"plain",reply:"Client signed off on the first draft"}, {tag:"Store",tc:"caution",signal:"Boutique brand launching 12 products",lab:"AI \\u00b7 Copy",line:"Writing product pages & checkout flow",rtag:"Orders",rc:"caution",reply:"First 3 orders came in within an hour"}, {tag:"Landing",tc:"caution",signal:"Startup prepping for Product Hunt",lab:"Step 1 \\u00b7 Build",line:"Interactive demo & waitlist ready",rtag:"Shipped",rc:"route",reply:"Ready for launch tomorrow morning!"} ]; var seed=(Math.random()*1e9)|0; function rnd(){seed=(seed+0x6d2b79f5)|0;var t=Math.imul(seed^(seed>>>15),1|seed);t=(t+Math.imul(t^(t>>>7),61|t))^t;return((t^(t>>>14))>>>0)/4294967296;} function ease(k){return k<0.5?4*k*k*k:1-Math.pow(-2*k+2,3)/2;} function wa(el,kf,opts){return el.animate?el.animate(kf,Object.assign({fill:\'forwards\'},opts)):null;} var g=fx.getContext(\'2d\'),dpr=Math.min(win.devicePixelRatio||1,2); var W=root.clientWidth||1200,H=root.clientHeight||860; function size(){W=root.clientWidth||1200;H=root.clientHeight||860;fx.width=W*dpr;fx.height=H*dpr;g.setTransform(dpr,0,0,dpr,0,0);} size(); if(win.ResizeObserver)new win.ResizeObserver(size).observe(root); function readAc(){ var v=win.getComputedStyle(root).getPropertyValue(\'--rch-accent\').trim()||\'#b608c9\'; g.fillStyle=\'#b608c9\';g.fillStyle=v;var s=g.fillStyle; if(s[0]===\'#\')return[parseInt(s.slice(1,3),16),parseInt(s.slice(3,5),16),parseInt(s.slice(5,7),16)].join(\',\'); var m=s.match(/[\\d.]+/g);return m?m.slice(0,3).join(\',\'):\'182,8,201\'; } var AC=readAc(),COL=\'rgb(\'+AC+\')\',al=function(o){return\'rgba(\'+AC+\',\'+o+\')\';}; var BY=404,TOP=500,BH=360; var P=[]; function fade(p){return\'blur(\'+Math.max(0,(74-p.t)*0.045).toFixed(2)+\'px) contrast(\'+(0.36+0.3*p.depth).toFixed(2)+\') brightness(\'+(1/(0.68+0.15*p.depth)).toFixed(2)+\')\';} function place(p,anywhere){ p.t=31+rnd()*54;p.depth=(p.t-31)/54;p.w=146+(p.t-31.8)*2.62;p.h=p.w*1.35; p.dir=rnd()<0.5?1:-1;p.speed=108/(12+rnd()*26); p.x=anywhere?-4+rnd()*108:p.dir>0?-10:110; p.v=1;p.state=\'walk\';p.reached=false; p.ph=rnd()*6.283;p.f=1.5+p.speed*0.22;p.bob=0;p.px=(p.x/100)*W; p.el.className=\'pw\'; p.el.style.cssText=\'top:\'+p.t.toFixed(2)+\'%;width:\'+p.w.toFixed(1)+\'px;height:\'+p.h.toFixed(1)+\'px;z-index:\'+(p.t|0); p.img.src=PEEPS[(rnd()*PEEPS.length)|0];p.img.style.filter=fade(p);p.img.style.transform=\'scaleX(\'+p.dir+\')\'; } crowd.innerHTML=\'\'; for(var i=0;i<36;i++){ var el=doc.createElement(\'div\');el.setAttribute(\'data-gsb-runtime\',\'1\'); el.innerHTML=\'<div class="pe"><div class="hp"><img alt="" draggable="false" decoding="async"><i class="ok"><svg viewBox="0 0 24 24"><path fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5"/></svg></i></div></div>\'; crowd.appendChild(el); var p={el:el,pe:el.firstChild,hp:el.firstChild.firstChild,img:el.querySelector(\'img\')}; place(p,true);P.push(p); } function head(p){return[p.px,TOP+(BH*p.t)/100-p.h/2+p.h*0.3+p.bob];} var tipHost=root.querySelector(\'.rch-tips\')||root; var S=[0,1,2].map(function(){ var tip=doc.createElement(\'div\');tip.className=\'tip\';tip.setAttribute(\'data-gsb-runtime\',\'1\'); tip.innerHTML=\'<div class="cen"><div class="tbox"></div></div>\'; tipHost.appendChild(tip); return{tip:tip,box:tip.firstChild.firstChild,p:null,t0:0,st:0,d:null,ly:0,hx:0,ty:0}; }); var di=0,nextAt=1.0,comp=null,acTick=0; function pop(box,open){wa(box,open?[{transform:\'scale(0)\',opacity:0},{transform:\'scale(1.06)\',opacity:1,offset:0.68},{transform:\'scale(1)\',opacity:1}]:[{transform:\'scale(1)\',opacity:1},{transform:\'scale(0)\',opacity:0}],{duration:open?360:220,easing:open?\'cubic-bezier(0.22,1,0.36,1)\':\'ease-in\'});} function bump(s){wa(btile,[{transform:\'scale(1)\'},{transform:\'scale(\'+s+\')\',offset:0.35},{transform:\'scale(1)\'}],{duration:420,easing:\'cubic-bezier(0.22,1,0.36,1)\'});} function hop(p){wa(p.hp,[{transform:\'translateY(0)\'},{transform:\'translateY(-10px)\',offset:0.4},{transform:\'translateY(0)\'}],{duration:420,easing:\'cubic-bezier(0.22,1,0.36,1)\'});} function flip(s){s.box.className=\'tbox reply\';s.box.innerHTML=\'<span class="tg \'+s.d.rc+\'">\'+s.d.rtag+\'</span>\'+s.d.reply;wa(s.box,[{transform:\'scale(0.92)\',opacity:1},{transform:\'scale(1.05)\',opacity:1,offset:0.55},{transform:\'scale(1)\',opacity:1}],{duration:360,easing:\'cubic-bezier(0.22,1,0.36,1)\'});} function startReach(now){ var slot=S.find(function(s){return!s.p;});if(!slot){nextAt=now+0.5;return;} var cand=P.filter(function(p){return p.state===\'walk\'&&!p.reached&&p.x>12&&p.x<88&&p.t>38&&p.t<80&&!S.some(function(s){return s.p&&Math.abs(s.p.x-p.x)<16;});}); if(!cand.length){nextAt=now+0.4;return;} var p=cand[(rnd()*cand.length)|0],d=DATA[di++%DATA.length]; p.state=\'locked\';p.el.style.zIndex=92; slot.p=p;slot.t0=now;slot.st=0;slot.d=d;slot.ly=0;slot.box.style.opacity=\'0\';slot.box.style.transform=\'scale(0)\'; nextAt=now+2.8+rnd()*1.0; } function envelope(x,y,ang,sc){ g.save();g.translate(x,y);g.rotate(ang);g.scale(sc,sc); g.shadowColor=al(0.5);g.shadowBlur=12;g.fillStyle=\'#fff\';g.strokeStyle=COL;g.lineWidth=1.8; g.beginPath();if(g.roundRect)g.roundRect(-13,-9,26,18,3);else g.rect(-13,-9,26,18); g.fill();g.shadowBlur=0;g.stroke(); g.beginPath();g.moveTo(-12,-7);g.lineTo(0,2);g.lineTo(12,-7);g.stroke(); g.restore(); } function drawReach(s,a,now,hx,hy){ var p=s.p,bx=W/2,by=BY,cy=Math.min(by,hy)-Math.min(180,Math.max(40,Math.hypot(hx-bx,hy-by)*0.32)); var B=function(u){var m=1-u;return[m*m*bx+2*m*u*(bx+hx)/2+u*u*hx,m*m*by+2*m*u*cy+u*u*hy];}; var seg=function(u0,u1,n){g.beginPath();for(var i=0;i<=n;i++){var q=B(u0+(u1-u0)*i/n);i?g.lineTo(q[0],q[1]):g.moveTo(q[0],q[1]);}g.stroke();}; g.strokeStyle=COL;g.fillStyle=COL;g.lineCap=\'round\'; if(a>=0.9&&a<1.5){var k=(a-0.9)/0.6,e=1-Math.pow(1-k,3),R=p.w*0.24;g.save();g.translate(hx,hy);g.rotate(-k*1.2);g.globalAlpha=0.9*k;g.lineWidth=2;g.setLineDash([R*0.5,R*0.285]);g.beginPath();g.arc(0,0,R*(2.2-1.2*e),0,6.2832);g.stroke();g.restore();} if(a<6.2){g.save();g.lineWidth=1.2;if(a<3.75){g.globalAlpha=0.55;g.setLineDash([3,6]);g.lineDashOffset=-now*24;seg(0,Math.min(1,a/0.6),28);}else{g.globalAlpha=0.35*Math.min(1,(6.2-a)/0.4);seg(0,1,28);}g.restore();} if(a>=2.9&&a<3.75){var u=ease((a-2.9)/0.85);g.save();g.shadowColor=al(0.8);g.shadowBlur=14;for(var i=0;i<14;i++){var u1=u-(0.46*i)/14,u0=u-(0.46*(i+1))/14;if(u1<=0)break;var f=1-i/14;g.globalAlpha=f*0.22;g.lineWidth=16*f;seg(Math.max(0,u0),u1,3);g.globalAlpha=f*0.95;g.lineWidth=6*f+1;seg(Math.max(0,u0),u1,3);}g.restore();var q=B(u),q2=B(Math.min(1,u+0.02)),dx=q2[0]-q[0];envelope(q[0],q[1],Math.atan2(q2[1]-q[1],Math.abs(dx)||1e-6)*(dx>=0?1:-1)*0.6,Math.min(1,(a-2.9)/0.15));} if(a>=3.75&&a<4.4){var kk=(a-3.75)/0.65,ee=1-Math.pow(1-kk,3);g.save();g.globalAlpha=1-kk;g.lineWidth=2.5;g.beginPath();g.arc(hx,hy,p.w*0.2+ee*p.w*0.32,0,6.2832);g.stroke();g.lineWidth=2;for(var i=0;i<10;i++){var an=(i/10)*6.2832+s.t0,r0=p.w*0.3+ee*p.w*0.22,r1=r0+12*(1-kk);g.beginPath();g.moveTo(hx+Math.cos(an)*r0,hy+Math.sin(an)*r0);g.lineTo(hx+Math.cos(an)*r1,hy+Math.sin(an)*r1);g.stroke();}g.restore();} if(a>=5.3&&a<6){var uu=1-ease((a-5.3)/0.7);g.save();for(var i=0;i<8;i++){var uu0=uu+(0.22*i)/8,uu1=uu+(0.22*(i+1))/8;if(uu0>=1)break;g.globalAlpha=(1-i/8)*0.7;g.lineWidth=3*(1-i/10);seg(uu0,Math.min(1,uu1),3);}var qq=B(uu);g.globalAlpha=1;g.shadowColor=al(0.8);g.shadowBlur=12;g.fillStyle=COL;g.beginPath();g.arc(qq[0],qq[1],6,0,6.2832);g.fill();g.shadowBlur=0;g.fillStyle=\'#fff\';g.beginPath();g.arc(qq[0],qq[1],2.4,0,6.2832);g.fill();g.restore();} } var mx=0,tmx=0; root.addEventListener(\'pointermove\',function(e){tmx=(e.clientX-root.getBoundingClientRect().left)/W-0.5;},{passive:true}); btile.style.transform=\'scale(1)\';crowd.style.opacity=\'1\'; var last=win.performance.now(),now=0; function loop(ms){ if(!root.isConnected)return; var dt=Math.min(0.25,Math.max(0,(ms-last)/1000));last=ms;now+=dt; if(++acTick%30===0){AC=readAc();COL=\'rgb(\'+AC+\')\';} mx+=(tmx-mx)*Math.min(1,dt*4); P.forEach(function(p){ var tv=p.state===\'walk\'?1:p.state===\'locked\'?0.45:0; p.v+=(tv-p.v)*Math.min(1,dt*5); p.x+=p.dir*p.speed*p.v*dt; if((p.x>111||p.x<-11)&&p.state===\'walk\')place(p,false); var s=Math.sin(now*Math.PI*p.f+p.ph); p.bob=-Math.abs(s)*(1.5+2.5*p.depth)*p.v; p.px=(p.x/100)*W-mx*p.depth*W*0.02; p.pe.style.transform=\'translate3d(\'+(p.px-p.w/2).toFixed(1)+\'px,\'+((-p.h/2+p.bob).toFixed(1))+\'px,0) rotate(\'+(s*0.7*p.v).toFixed(2)+\'deg)\'; }); if(now>=nextAt)startReach(now); g.clearRect(0,0,W,H); S.forEach(function(s){ if(!s.p)return; var a=now-s.t0,p=s.p,d=s.d; if(s.st<1&&a>=0.9){s.st=1;s.box.className=\'tbox\';s.box.innerHTML=\'<span class="tg \'+d.tc+\'">\'+d.tag+\'</span>\'+d.signal;pop(s.box,true);} if(s.st<2&&a>=1.8){s.st=2;comp={d:d,t0:now,n:-1};clab.textContent=d.lab;ctxt.textContent=\'\';pop(cbox,true);} if(s.st<3&&a>=2.9){s.st=3;if(comp&&comp.d===d){pop(cbox,false);comp=null;}bump(1.16);} if(s.st<4&&a>=3.75){s.st=4;p.state=\'read\';p.reached=true;p.img.style.filter=\'drop-shadow(0 0 14px \'+al(0.6)+\')\';hop(p);} if(s.st<5&&a>=4.45){s.st=5;flip(s);} if(s.st<6&&a>=6){s.st=6;bump(1.1);p.el.classList.add(\'done\');} if(s.st<7&&a>=6.7){s.st=7;pop(s.box,false);p.state=\'walk\';p.el.style.zIndex=p.t|0;p.img.style.transform=\'scaleX(\'+p.dir+\')\';p.img.style.filter=\'drop-shadow(0 0 8px \'+al(0.45)+\')\';} if(a>=7.1){s.p=null;return;} var hd=head(p);s.hx=hd[0];s.ty=hd[1]-p.h*0.21-14; var lift=0; S.forEach(function(o){if(o!==s&&o.p&&o.t0<s.t0&&Math.abs(o.hx-s.hx)<350&&Math.abs(o.ty-s.ty)<46)lift=-46;}); s.ly+=(lift-s.ly)*Math.min(1,dt*8); s.tip.style.transform=\'translate(\'+s.hx.toFixed(1)+\'px,\'+(s.ty+s.ly).toFixed(1)+\'px)\'; drawReach(s,a,now,s.hx,hd[1]); }); if(comp){var L=comp.d.line,n=Math.ceil(Math.min(1,(now-comp.t0)/0.8)*L.length);if(n!==comp.n){comp.n=n;ctxt.textContent=L.slice(0,n);}} if(!frozen)win.requestAnimationFrame(loop); } win.requestAnimationFrame(loop); } document.querySelectorAll(\'.rch-hero-bg\').forEach(initRch); })();</script></div></section>' },

		{ id: 'gend-hosting-hero', name: 'Hosting Stack Hero', category: 'Heroes', thumb: "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 320 160\" width=\"100%\" height=\"100%\" preserveAspectRatio=\"xMidYMid slice\"><defs><linearGradient id=\"th-bg\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"1\"><stop offset=\"0%\" stop-color=\"#f7f4fc\"/><stop offset=\"100%\" stop-color=\"#f0eaf8\"/></linearGradient><linearGradient id=\"th-slab-body\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"1\"><stop offset=\"0%\" stop-color=\"#fff\"/><stop offset=\"100%\" stop-color=\"#ddd1eb\"/></linearGradient><linearGradient id=\"th-slab-top\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"1\"><stop offset=\"0%\" stop-color=\"#fff\"/><stop offset=\"100%\" stop-color=\"#f5eefc\"/></linearGradient><linearGradient id=\"th-btn\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"0\"><stop offset=\"0%\" stop-color=\"#b608c9\"/><stop offset=\"100%\" stop-color=\"#e06bff\"/></linearGradient></defs><rect width=\"320\" height=\"160\" fill=\"url(#th-bg)\"/><circle cx=\"22\" cy=\"28\" r=\"3\" fill=\"#b608c9\"/><rect x=\"30\" y=\"25\" width=\"68\" height=\"6\" rx=\"3\" fill=\"#b608c9\" opacity=\"0.7\"/><rect x=\"22\" y=\"40\" width=\"115\" height=\"9\" rx=\"3\" fill=\"#1a1523\" opacity=\"0.85\"/><rect x=\"22\" y=\"53\" width=\"100\" height=\"9\" rx=\"3\" fill=\"#1a1523\" opacity=\"0.75\"/><rect x=\"22\" y=\"66\" width=\"80\" height=\"9\" rx=\"3\" fill=\"#b608c9\" opacity=\"0.75\"/><rect x=\"22\" y=\"82\" width=\"130\" height=\"4\" rx=\"2\" fill=\"#655b78\" opacity=\"0.4\"/><rect x=\"22\" y=\"90\" width=\"120\" height=\"4\" rx=\"2\" fill=\"#655b78\" opacity=\"0.35\"/><rect x=\"22\" y=\"104\" width=\"68\" height=\"20\" rx=\"10\" fill=\"url(#th-btn)\"/><rect x=\"96\" y=\"104\" width=\"68\" height=\"20\" rx=\"10\" fill=\"#fff\" stroke=\"#d9d1e3\" stroke-width=\"1.2\" opacity=\"0.8\"/><polygon points=\"210,115 268,82 268,97 210,130\" fill=\"#ddd1eb\" stroke=\"#cfc5df\" stroke-width=\"0.8\"/><polygon points=\"162,82 220,49 268,82 210,115\" fill=\"url(#th-slab-top)\" stroke=\"#fff\" stroke-width=\"0.8\"/><polygon points=\"162,82 162,97 210,130 210,115\" fill=\"#e8e0f4\" stroke=\"#cfc5df\" stroke-width=\"0.8\"/><polygon points=\"210,80 268,47 268,62 210,95\" fill=\"#9500a8\"/><polygon points=\"162,47 220,14 268,47 210,80\" fill=\"#b608c9\" stroke=\"#8f059e\" stroke-width=\"0.8\"/><polygon points=\"162,47 162,62 210,95 210,80\" fill=\"#8f059e\"/><polygon points=\"216,52 252,30 252,42 216,64\" fill=\"#ddd1eb\" stroke=\"#cfc5df\" stroke-width=\"0.6\"/><polygon points=\"188,30 224,8 252,30 216,52\" fill=\"url(#th-slab-top)\" stroke=\"#fff\" stroke-width=\"0.6\"/><polygon points=\"188,30 188,42 216,64 216,52\" fill=\"#e8e0f4\" stroke=\"#cfc5df\" stroke-width=\"0.6\"/><ellipse cx=\"215\" cy=\"80\" rx=\"52\" ry=\"30\" fill=\"none\" stroke=\"#b608c9\" stroke-width=\"0.8\" stroke-dasharray=\"3 4\" opacity=\"0.5\"/><rect x=\"273\" y=\"38\" width=\"42\" height=\"20\" rx=\"4\" fill=\"#fff\" opacity=\"0.9\" stroke=\"#d9d1e3\" stroke-width=\"0.8\"/><rect x=\"278\" y=\"43\" width=\"20\" height=\"3\" rx=\"1\" fill=\"#655b78\" opacity=\"0.4\"/><rect x=\"278\" y=\"49\" width=\"30\" height=\"4\" rx=\"1\" fill=\"#1a1523\" opacity=\"0.6\"/><rect x=\"273\" y=\"65\" width=\"42\" height=\"20\" rx=\"4\" fill=\"#fff\" opacity=\"0.9\" stroke=\"#d9d1e3\" stroke-width=\"0.8\"/><rect x=\"278\" y=\"70\" width=\"20\" height=\"3\" rx=\"1\" fill=\"#655b78\" opacity=\"0.4\"/><rect x=\"278\" y=\"76\" width=\"30\" height=\"4\" rx=\"1\" fill=\"#1a1523\" opacity=\"0.6\"/><rect x=\"273\" y=\"92\" width=\"42\" height=\"20\" rx=\"4\" fill=\"#fff\" opacity=\"0.9\" stroke=\"#b608c9\" stroke-width=\"1\"/><rect x=\"278\" y=\"97\" width=\"20\" height=\"3\" rx=\"1\" fill=\"#b608c9\" opacity=\"0.5\"/><rect x=\"278\" y=\"103\" width=\"30\" height=\"4\" rx=\"1\" fill=\"#1a1523\" opacity=\"0.6\"/></svg>",

			html: '<section data-gsb="section" class="gsb-section alignfull n3-hero-bg" style="padding:clamp(40px,6vh,80px) clamp(20px,5vw,80px);min-height:92vh;position:relative;overflow:hidden;display:flex;align-items:center;--n3-page:#f7f4fc;--n3-accent:#b608c9;--n3-glow:#e06bff;--n3-accent-dark:#8f059e;--n3-plate-top:#ffffff;--n3-plate-side:#ddd1eb;--n3-line:#d9d1e3;--n3-grid-lit:#b608c9;"><div data-gsb="html" style="position:absolute;inset:0;pointer-events:none;z-index:0;"><style>@keyframes n3Float{0%,100%{transform:translateY(0);}50%{transform:translateY(-10px);}}@keyframes n3OrbitSpin{0%{stroke-dashoffset:0;}100%{stroke-dashoffset:-40;}}.n3-core-svg .n3-float{animation:n3Float 5.5s ease-in-out infinite;}.n3-core-svg .n3-orbit-0{animation:n3OrbitSpin 7s linear infinite;}.n3-visual-col [data-plate]{transition:transform .6s cubic-bezier(.22,1,.36,1);}.n3-visual-col .n3-lines{transition:opacity .45s;}.n3-visual-col:hover [data-plate=\'0\']{transform:translateY(130px);}.n3-visual-col:hover [data-plate=\'1\']{transform:translateY(72px);}.n3-visual-col:hover [data-plate=\'2\']{transform:translateY(22px);}.n3-visual-col:hover [data-plate=\'3\']{transform:translateY(-44px);}.n3-visual-col:hover [data-plate=\'4\']{transform:translateY(-110px);}.n3-visual-col:hover .n3-lines{opacity:1;}.n3-cards-free > div{opacity:0;transform:translateY(10px);transition:opacity .3s ease,transform .3s ease;position:absolute!important;pointer-events:auto;}.n3-visual-col:hover .n3-cards-free > div{opacity:1;transform:translateY(0);}.n3-visual-col:hover .n3-cards-free > div:nth-child(1){transition-delay:.00s;}.n3-visual-col:hover .n3-cards-free > div:nth-child(2){transition-delay:.06s;}.n3-visual-col:hover .n3-cards-free > div:nth-child(3){transition-delay:.12s;}.n3-visual-col:hover .n3-cards-free > div:nth-child(4){transition-delay:.18s;}.n3-visual-col:hover .n3-cards-free > div:nth-child(5){transition-delay:.24s;}.gsb-editing .n3-cards-free > div{opacity:1!important;transform:none!important;}.n3-visual-col{position:relative;}.n3-vc-glow{position:absolute;inset:-40px;background:radial-gradient(ellipse 80% 75% at 55% 50%,color-mix(in srgb,var(--n3-glow,#e06bff) 22%,transparent) 0%,color-mix(in srgb,var(--n3-accent,#b608c9) 10%,transparent) 40%,transparent 72%);pointer-events:none;z-index:0;border-radius:50%;}.n3-hero-bg{background-color:var(--n3-page,#f7f4fc);background-image:radial-gradient(ellipse 60% 70% at 74% 52%,rgba(255,255,255,0.92) 0%,rgba(255,255,255,0) 70%),radial-gradient(ellipse 40% 45% at 78% 58%,color-mix(in srgb,var(--n3-accent,#b608c9) 10%,transparent) 0%,transparent 70%),radial-gradient(ellipse 50% 40% at 100% 0%,color-mix(in srgb,var(--n3-glow,#e06bff) 16%,transparent) 0%,transparent 70%);}.n3-floor-wrap{position:absolute;inset:0;pointer-events:none;overflow:hidden;z-index:0;}.n3-floor,.n3-floor-lit{position:absolute;inset:0;--n3-fa:radial-gradient(ellipse 75% 80% at 72% 65%,#000 20%,transparent 100%);--n3-fe:linear-gradient(to left,transparent 0%,#000 22%),linear-gradient(to top,transparent 0%,#000 28%);-webkit-mask-image:var(--n3-fa),var(--n3-fe);mask-image:var(--n3-fa),var(--n3-fe);-webkit-mask-composite:source-in;mask-composite:intersect;}.n3-floor{opacity:0.45;color:var(--n3-line,#d9d1e3);}.n3-floor-spot{position:absolute;top:0;left:0;width:440px;height:440px;opacity:0;transition:opacity 400ms ease;will-change:transform,opacity;-webkit-mask-image:radial-gradient(closest-side,#000 0%,transparent 100%);mask-image:radial-gradient(closest-side,#000 0%,transparent 100%);overflow:hidden;}.n3-floor-wrap[data-spot=\'on\']>.n3-floor-spot{opacity:0.78;}.n3-floor-lit{width:100vw;height:100vh;min-width:1600px;min-height:1000px;color:var(--n3-grid-lit,var(--n3-accent,#b608c9));will-change:transform;}.n3-svg-abs{position:absolute;inset:0;z-index:1;pointer-events:none;}.n3-core-svg{display:block;width:100%;height:100%;overflow:visible;}.n3-cards-free{position:absolute!important;inset:0;pointer-events:none;}</style><div class="n3-floor-wrap" aria-hidden="true"><div class="n3-floor"><svg width="100%" height="100%" style="display:block;width:100%;height:100%;"><defs><pattern id="n3-fg-base" width="84" height="48" patternUnits="userSpaceOnUse"><path d="M42 0 L84 24 L42 48 L0 24 Z" fill="none" stroke="currentColor" stroke-width="1"/></pattern></defs><rect width="100%" height="100%" fill="url(#n3-fg-base)"/></svg></div><div class="n3-floor-spot"><div class="n3-floor-lit"><svg width="100%" height="100%" style="display:block;width:100%;height:100%;"><defs><pattern id="n3-fg-lit" width="84" height="48" patternUnits="userSpaceOnUse"><path d="M42 0 L84 24 L42 48 L0 24 Z" fill="none" stroke="currentColor" stroke-width="1.2"/></pattern></defs><rect width="100%" height="100%" fill="url(#n3-fg-lit)"/></svg></div></div></div></div><div data-gsb="container" class="gsb-c" data-gsb-layout="grid" style="position:relative;z-index:2;grid-template-columns:1fr 1fr;gap:40px;align-items:center;width:100%;max-width:1360px;margin:0 auto;"><div data-gsb="container" class="gsb-c" style="gap:16px;"><p class="gsb-eyebrow" style="color:var(--n3-accent,#b608c9);display:inline-flex;align-items:center;gap:8px;">Next-Gen Cloud &amp; Crypto Hosting</p><h1 style="font-family:\'Playfair Display\',Georgia,serif;font-size:clamp(38px,5vw,72px);line-height:1.06;letter-spacing:-.035em;color:#1a1523;margin:0;">Host smarter, scale faster, pay with <em style="background:linear-gradient(135deg,var(--n3-accent,#b608c9),var(--n3-glow,#e06bff));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;">crypto.</em></h1><p style="font-size:clamp(15px,1.6vw,18px);line-height:1.65;color:#655b78;max-width:500px;margin:0;">High-availability NVMe clusters, instant global edge routing, and transparent on-chain billing.</p><div data-gsb="container" class="gsb-c" style="flex-direction:row;flex-wrap:wrap;gap:12px;"><a class="gsb-btn gsb-btn--primary" href="/launch/" style="border-radius:100px;padding:13px 26px;background:var(--n3-accent,#b608c9);color:#fff;font-weight:600;">Deploy Now &rarr;</a><a class="gsb-btn gsb-btn--secondary" href="#plans" style="border-radius:100px;padding:13px 26px;background:#fff;color:#1a1523;border:1.5px solid var(--n3-line,#d9d1e3);font-weight:600;">Explore Plans</a></div><div data-gsb="container" class="gsb-c" style="flex-direction:row;gap:28px;flex-wrap:wrap;"><div data-gsb="container" class="gsb-c" style="gap:2px;"><strong style="font-family:\'Playfair Display\',Georgia,serif;font-size:28px;color:var(--n3-accent,#b608c9);line-height:1;">1,200+</strong><span style="font-size:12px;color:#655b78;">Hosting nodes</span></div><div data-gsb="container" class="gsb-c" style="gap:2px;"><strong style="font-family:\'Playfair Display\',Georgia,serif;font-size:28px;color:var(--n3-accent,#b608c9);line-height:1;">99.9%</strong><span style="font-size:12px;color:#655b78;">Network uptime</span></div><div data-gsb="container" class="gsb-c" style="gap:2px;"><strong style="font-family:\'Playfair Display\',Georgia,serif;font-size:28px;color:var(--n3-accent,#b608c9);line-height:1;">42</strong><span style="font-size:12px;color:#655b78;">Global regions</span></div></div></div><div data-gsb="container" class="gsb-c n3-visual-col" style="position:relative;min-height:520px;align-items:center;justify-content:center;"><div data-gsb="html" class="n3-svg-abs" style="position:absolute;inset:0;z-index:1;pointer-events:none;"><div class="n3-vc-glow" aria-hidden="true"></div><svg class="n3-core-svg" viewBox="0 0 1000 1000" aria-label="Interactive 3D hosting architecture core" role="img"><defs><linearGradient id="n3-body" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" style="stop-color:var(--n3-plate-top,#ffffff)"/><stop offset="55%" style="stop-color:color-mix(in srgb,var(--n3-plate-top,#ffffff) 85%,var(--n3-plate-side,#ddd1eb))"/><stop offset="100%" style="stop-color:var(--n3-plate-side,#ddd1eb)"/></linearGradient><linearGradient id="n3-top" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" style="stop-color:var(--n3-plate-top,#ffffff)"/><stop offset="100%" style="stop-color:color-mix(in srgb,var(--n3-plate-top,#ffffff) 92%,var(--n3-plate-side,#ddd1eb))"/></linearGradient><linearGradient id="n3-seam" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" style="stop-color:var(--n3-glow,#e06bff)"/><stop offset="50%" style="stop-color:var(--n3-accent,#b608c9)"/><stop offset="100%" style="stop-color:var(--n3-accent-dark,#8f059e)"/></linearGradient><filter id="n3-blur" x="-40%" y="-40%" width="180%" height="180%"><feGaussianBlur stdDeviation="24"/></filter></defs><g class="n3-bg-layer"><line x1="80" y1="260" x2="920" y2="740" stroke="var(--n3-line,#d9d1e3)" stroke-width="1" stroke-dasharray="4 6" opacity="0.6"/><line x1="920" y1="260" x2="80" y2="740" stroke="var(--n3-line,#d9d1e3)" stroke-width="1" stroke-dasharray="4 6" opacity="0.6"/></g><g class="n3-ring-layer"><path class="n3-orbit-0" d="M 100 500 A 400 228 0 1 0 900 500 A 400 228 0 1 0 100 500" fill="none" stroke="var(--n3-accent,#b608c9)" stroke-width="1.3" stroke-dasharray="4 6" opacity="0.45"/><path class="n3-orbit-1" d="M -30 500 A 530 302.1 0 1 0 1030 500 A 530 302.1 0 1 0 -30 500" fill="none" stroke="var(--n3-line,#c9bddb)" stroke-width="1" stroke-dasharray="2 8" opacity="0.55"/></g><path d="M548.50 687.00L541.75 690.42L534.29 693.29L526.25 695.58L517.75 697.25L508.95 698.26L500.00 698.60L491.05 698.26L482.25 697.25L473.75 695.58L465.71 693.29L458.25 690.42L451.50 687.00L229.81 559.00L223.89 555.11L218.91 550.80L214.94 546.15L212.06 541.25L210.31 536.17L209.72 531.00L210.31 525.83L212.06 520.75L214.94 515.85L218.91 511.20L223.89 506.89L229.81 503.00L451.50 375.00L458.25 371.58L465.71 368.71L473.75 366.42L482.25 364.75L491.05 363.74L500.00 363.40L508.95 363.74L517.75 364.75L526.25 366.42L534.29 368.71L541.75 371.58L548.50 375.00L770.19 503.00L776.11 506.89L781.09 511.20L785.06 515.85L787.94 520.75L789.69 525.83L790.28 531.00L789.69 536.17L787.94 541.25L785.06 546.15L781.09 550.80L776.11 555.11L770.19 559.00Z" fill="rgb(182 8 201 / 0.16)" filter="url(#n3-blur)"/><g class="n3-lines" opacity="0"><line x1="621.0" y1="818.5" x2="780" y2="818.5" stroke="var(--n3-accent,#b608c9)" stroke-width="1.2" stroke-dasharray="3 4" opacity="0.45"/><line x1="379.0" y1="658.5" x2="220" y2="658.5" stroke="var(--n3-accent,#b608c9)" stroke-width="1.2" stroke-dasharray="3 4" opacity="0.45"/><line x1="608.7" y1="504.0" x2="780" y2="504.0" stroke="var(--n3-accent,#b608c9)" stroke-width="1.2" stroke-dasharray="3 4" opacity="0.45"/><line x1="427.3" y1="333.5" x2="220" y2="333.5" stroke="var(--n3-accent,#b608c9)" stroke-width="1.2" stroke-dasharray="3 4" opacity="0.45"/><line x1="572.7" y1="173.5" x2="780" y2="173.5" stroke="var(--n3-accent,#b608c9)" stroke-width="1.2" stroke-dasharray="3 4" opacity="0.45"/></g><g class="n3-float"><g data-plate="0"><path d="M229.32 492.00L229.73 488.31L230.98 484.68L233.04 481.18L235.88 477.86L239.44 474.78L243.66 472.00L465.36 344.00L470.18 341.56L475.51 339.51L481.25 337.87L487.32 336.68L493.61 335.96L500.00 335.72L506.39 335.96L512.68 336.68L518.75 337.87L524.49 339.51L529.82 341.56L534.64 344.00L756.34 472.00L760.56 474.78L764.12 477.86L766.96 481.18L769.02 484.68L770.27 488.31L770.68 492.00L770.68 509.00L770.27 512.69L769.02 516.32L766.96 519.82L764.12 523.14L760.56 526.22L756.34 529.00L534.64 657.00L529.82 659.44L524.49 661.49L518.75 663.13L512.68 664.32L506.39 665.04L500.00 665.28L493.61 665.04L487.32 664.32L481.25 663.13L475.51 661.49L470.18 659.44L465.36 657.00L243.66 529.00L239.44 526.22L235.88 523.14L233.04 519.82L230.98 516.32L229.73 512.69L229.32 509.00Z" fill="url(#n3-body)" stroke="var(--n3-plate-side,#cfc5df)" stroke-width="1.2"/><path d="M534.64 640.00L529.82 642.44L524.49 644.49L518.75 646.13L512.68 647.32L506.39 648.04L500.00 648.28L493.61 648.04L487.32 647.32L481.25 646.13L475.51 644.49L470.18 642.44L465.36 640.00L243.66 512.00L239.44 509.22L235.88 506.14L233.04 502.82L230.98 499.32L229.73 495.69L229.32 492.00L229.73 488.31L230.98 484.68L233.04 481.18L235.88 477.86L239.44 474.78L243.66 472.00L465.36 344.00L470.18 341.56L475.51 339.51L481.25 337.87L487.32 336.68L493.61 335.96L500.00 335.72L506.39 335.96L512.68 336.68L518.75 337.87L524.49 339.51L529.82 341.56L534.64 344.00L756.34 472.00L760.56 474.78L764.12 477.86L766.96 481.18L769.02 484.68L770.27 488.31L770.68 492.00L770.27 495.69L769.02 499.32L766.96 502.82L764.12 506.14L760.56 509.22L756.34 512.00Z" fill="url(#n3-top)" stroke="var(--n3-plate-top,#ffffff)" stroke-width="1.2"/></g><g data-plate="1"><path d="M229.32 475.00L229.73 471.31L230.98 467.68L233.04 464.18L235.88 460.86L239.44 457.78L243.66 455.00L465.36 327.00L470.18 324.56L475.51 322.51L481.25 320.87L487.32 319.68L493.61 318.96L500.00 318.72L506.39 318.96L512.68 319.68L518.75 320.87L524.49 322.51L529.82 324.56L534.64 327.00L756.34 455.00L760.56 457.78L764.12 460.86L766.96 464.18L769.02 467.68L770.27 471.31L770.68 475.00L770.68 492.00L770.27 495.69L769.02 499.32L766.96 502.82L764.12 506.14L760.56 509.22L756.34 512.00L534.64 640.00L529.82 642.44L524.49 644.49L518.75 646.13L512.68 647.32L506.39 648.04L500.00 648.28L493.61 648.04L487.32 647.32L481.25 646.13L475.51 644.49L470.18 642.44L465.36 640.00L243.66 512.00L239.44 509.22L235.88 506.14L233.04 502.82L230.98 499.32L229.73 495.69L229.32 492.00Z" fill="url(#n3-body)" stroke="var(--n3-plate-side,#cfc5df)" stroke-width="1.2"/><path d="M534.64 623.00L529.82 625.44L524.49 627.49L518.75 629.13L512.68 630.32L506.39 631.04L500.00 631.28L493.61 631.04L487.32 630.32L481.25 629.13L475.51 627.49L470.18 625.44L465.36 623.00L243.66 495.00L239.44 492.22L235.88 489.14L233.04 485.82L230.98 482.32L229.73 478.69L229.32 475.00L229.73 471.31L230.98 467.68L233.04 464.18L235.88 460.86L239.44 457.78L243.66 455.00L465.36 327.00L470.18 324.56L475.51 322.51L481.25 320.87L487.32 319.68L493.61 318.96L500.00 318.72L506.39 318.96L512.68 319.68L518.75 320.87L524.49 322.51L529.82 324.56L534.64 327.00L756.34 455.00L760.56 457.78L764.12 460.86L766.96 464.18L769.02 467.68L770.27 471.31L770.68 475.00L770.27 478.69L769.02 482.32L766.96 485.82L764.12 489.14L760.56 492.22L756.34 495.00Z" fill="url(#n3-top)" stroke="var(--n3-plate-top,#ffffff)" stroke-width="1.2"/></g><g data-plate="2"><path d="M256.73 429.00L257.11 425.68L258.23 422.41L260.09 419.26L262.64 416.27L265.84 413.50L269.64 411.00L468.82 296.00L473.16 293.80L477.96 291.95L483.13 290.48L488.59 289.41L494.25 288.76L500.00 288.54L505.75 288.76L511.41 289.41L516.87 290.48L522.04 291.95L526.84 293.80L531.18 296.00L730.36 411.00L734.16 413.50L737.36 416.27L739.91 419.26L741.77 422.41L742.89 425.68L743.27 429.00L743.27 457.00L742.89 460.32L741.77 463.59L739.91 466.74L737.36 469.73L734.16 472.50L730.36 475.00L531.18 590.00L526.84 592.20L522.04 594.05L516.87 595.52L511.41 596.59L505.75 597.24L500.00 597.46L494.25 597.24L488.59 596.59L483.13 595.52L477.96 594.05L473.16 592.20L468.82 590.00L269.64 475.00L265.84 472.50L262.64 469.73L260.09 466.74L258.23 463.59L257.11 460.32L256.73 457.00Z" fill="url(#n3-seam)" stroke="var(--n3-accent-dark,#8f059e)" stroke-width="1.2"/><path d="M531.18 562.00L526.84 564.20L522.04 566.05L516.87 567.52L511.41 568.59L505.75 569.24L500.00 569.46L494.25 569.24L488.59 568.59L483.13 567.52L477.96 566.05L473.16 564.20L468.82 562.00L269.64 447.00L265.84 444.50L262.64 441.73L260.09 438.74L258.23 435.59L257.11 432.32L256.73 429.00L257.11 425.68L258.23 422.41L260.09 419.26L262.64 416.27L265.84 413.50L269.64 411.00L468.82 296.00L473.16 293.80L477.96 291.95L483.13 290.48L488.59 289.41L494.25 288.76L500.00 288.54L505.75 288.76L511.41 289.41L516.87 290.48L522.04 291.95L526.84 293.80L531.18 296.00L730.36 411.00L734.16 413.50L737.36 416.27L739.91 419.26L741.77 422.41L742.89 425.68L743.27 429.00L742.89 432.32L741.77 435.59L739.91 438.74L737.36 441.73L734.16 444.50L730.36 447.00Z" fill="var(--n3-accent,#d63be8)" stroke="var(--n3-glow,#f5b8ff)" stroke-width="1.2"/></g><g data-plate="3"><path d="M339.27 431.00L339.57 428.42L340.44 425.88L341.88 423.42L343.87 421.10L346.36 418.95L349.32 417.00L475.75 344.00L479.12 342.29L482.85 340.85L486.88 339.71L491.12 338.88L495.52 338.37L500.00 338.20L504.48 338.37L508.88 338.88L513.12 339.71L517.15 340.85L520.88 342.29L524.25 344.00L650.68 417.00L653.64 418.95L656.13 421.10L658.12 423.42L659.56 425.88L660.43 428.42L660.73 431.00L660.73 438.00L660.43 440.58L659.56 443.12L658.12 445.58L656.13 447.90L653.64 450.05L650.68 452.00L524.25 525.00L520.88 526.71L517.15 528.15L513.12 529.29L508.88 530.12L504.48 530.63L500.00 530.80L495.52 530.63L491.12 530.12L486.88 529.29L482.85 528.15L479.12 526.71L475.75 525.00L349.32 452.00L346.36 450.05L343.87 447.90L341.88 445.58L340.44 443.12L339.57 440.58L339.27 438.00Z" fill="url(#n3-body)" stroke="var(--n3-plate-side,#cfc5df)" stroke-width="1.2"/><path d="M524.25 518.00L520.88 519.71L517.15 521.15L513.12 522.29L508.88 523.12L504.48 523.63L500.00 523.80L495.52 523.63L491.12 523.12L486.88 522.29L482.85 521.15L479.12 519.71L475.75 518.00L349.32 445.00L346.36 443.05L343.87 440.90L341.88 438.58L340.44 436.12L339.57 433.58L339.27 431.00L339.57 428.42L340.44 425.88L341.88 423.42L343.87 421.10L346.36 418.95L349.32 417.00L475.75 344.00L479.12 342.29L482.85 340.85L486.88 339.71L491.12 338.88L495.52 338.37L500.00 338.20L504.48 338.37L508.88 338.88L513.12 339.71L517.15 340.85L520.88 342.29L524.25 344.00L650.68 417.00L653.64 418.95L656.13 421.10L658.12 423.42L659.56 425.88L660.43 428.42L660.73 431.00L660.43 433.58L659.56 436.12L658.12 438.58L656.13 440.90L653.64 443.05L650.68 445.00Z" fill="url(#n3-top)" stroke="var(--n3-plate-top,#ffffff)" stroke-width="1.2"/></g><g data-plate="4"><path d="M339.27 424.00L339.57 421.42L340.44 418.88L341.88 416.42L343.87 414.10L346.36 411.95L349.32 410.00L475.75 337.00L479.12 335.29L482.85 333.85L486.88 332.71L491.12 331.88L495.52 331.37L500.00 331.20L504.48 331.37L508.88 331.88L513.12 332.71L517.15 333.85L520.88 335.29L524.25 337.00L650.68 410.00L653.64 411.95L656.13 414.10L658.12 416.42L659.56 418.88L660.43 421.42L660.73 424.00L660.73 431.00L660.43 433.58L659.56 436.12L658.12 438.58L656.13 440.90L653.64 443.05L650.68 445.00L524.25 518.00L520.88 519.71L517.15 521.15L513.12 522.29L508.88 523.12L504.48 523.63L500.00 523.80L495.52 523.63L491.12 523.12L486.88 522.29L482.85 521.15L479.12 519.71L475.75 518.00L349.32 445.00L346.36 443.05L343.87 440.90L341.88 438.58L340.44 436.12L339.57 433.58L339.27 431.00Z" fill="url(#n3-body)" stroke="var(--n3-plate-side,#cfc5df)" stroke-width="1.2"/><path d="M524.25 511.00L520.88 512.71L517.15 514.15L513.12 515.29L508.88 516.12L504.48 516.63L500.00 516.80L495.52 516.63L491.12 516.12L486.88 515.29L482.85 514.15L479.12 512.71L475.75 511.00L349.32 438.00L346.36 436.05L343.87 433.90L341.88 431.58L340.44 429.12L339.57 426.58L339.27 424.00L339.57 421.42L340.44 418.88L341.88 416.42L343.87 414.10L346.36 411.95L349.32 410.00L475.75 337.00L479.12 335.29L482.85 333.85L486.88 332.71L491.12 331.88L495.52 331.37L500.00 331.20L504.48 331.37L508.88 331.88L513.12 332.71L517.15 333.85L520.88 335.29L524.25 337.00L650.68 410.00L653.64 411.95L656.13 414.10L658.12 416.42L659.56 418.88L660.43 421.42L660.73 424.00L660.43 426.58L659.56 429.12L658.12 431.58L656.13 433.90L653.64 436.05L650.68 438.00Z" fill="url(#n3-top)" stroke="var(--n3-plate-top,#ffffff)" stroke-width="1.2"/><path d="M503.46 495.00L502.98 495.24L502.45 495.45L501.87 495.61L501.27 495.73L500.64 495.80L500.00 495.83L499.36 495.80L498.73 495.73L498.13 495.61L497.55 495.45L497.02 495.24L496.54 495.00L377.03 426.00L376.61 425.72L376.25 425.41L375.97 425.08L375.76 424.73L375.64 424.37L375.59 424.00L375.64 423.63L375.76 423.27L375.97 422.92L376.25 422.59L376.61 422.28L377.03 422.00L496.54 353.00L497.02 352.76L497.55 352.55L498.13 352.39L498.73 352.27L499.36 352.20L500.00 352.17L500.64 352.20L501.27 352.27L501.87 352.39L502.45 352.55L502.98 352.76L503.46 353.00L622.97 422.00L623.39 422.28L623.75 422.59L624.03 422.92L624.24 423.27L624.36 423.63L624.41 424.00L624.36 424.37L624.24 424.73L624.03 425.08L623.75 425.41L623.39 425.72L622.97 426.00Z" fill="none" stroke="var(--n3-accent,#b608c9)" stroke-width="2" opacity="0.65"/><circle cx="500" cy="424" r="8" fill="var(--n3-accent,#b608c9)"/></g></g></svg></div><div data-gsb="container" class="gsb-c n3-cards-free" data-gsb-layout="free" style="position:absolute;inset:0;width:100%;height:520px;z-index:4;"><div data-gsb="container" class="gsb-c" style="background:#ffffff;border:1.5px solid var(--n3-line,#d9d1e3);border-radius:14px;padding:12px 16px;box-shadow:0 4px 20px rgba(26,21,35,0.10);display:flex;flex-direction:column;gap:4px;left:60%;top:20px;width:37%;"><p style="font-size:10px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--n3-accent,#b608c9);margin:0;line-height:1.2;">LAYER 01</p><strong style="font-size:14px;font-weight:700;color:#1a1523;margin:0;line-height:1.3;">Edge CDN</strong><span style="font-size:12px;color:#655b78;margin:0;line-height:1.4;">Global cache &middot; DDoS shield</span></div><div data-gsb="container" class="gsb-c" style="background:#ffffff;border:1.5px solid var(--n3-line,#d9d1e3);border-radius:14px;padding:12px 16px;box-shadow:0 4px 20px rgba(26,21,35,0.10);display:flex;flex-direction:column;gap:4px;left:2%;top:118px;width:37%;"><p style="font-size:10px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--n3-accent,#b608c9);margin:0;line-height:1.2;">LAYER 02</p><strong style="font-size:14px;font-weight:700;color:#1a1523;margin:0;line-height:1.3;">NVMe Nodes</strong><span style="font-size:12px;color:#655b78;margin:0;line-height:1.4;">Isolated containers &middot; SSD</span></div><div data-gsb="container" class="gsb-c" style="background:#ffffff;border:1.5px solid var(--n3-line,#d9d1e3);border-radius:14px;padding:12px 16px;box-shadow:0 4px 20px rgba(26,21,35,0.10);display:flex;flex-direction:column;gap:4px;left:60%;top:216px;width:37%;"><p style="font-size:10px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--n3-accent,#b608c9);margin:0;line-height:1.2;">LAYER 03</p><strong style="font-size:14px;font-weight:700;color:#1a1523;margin:0;line-height:1.3;">AI Routing</strong><span style="font-size:12px;color:#655b78;margin:0;line-height:1.4;">Auto-failover &middot; Smart load</span></div><div data-gsb="container" class="gsb-c" style="background:#ffffff;border:1.5px solid var(--n3-line,#d9d1e3);border-radius:14px;padding:12px 16px;box-shadow:0 4px 20px rgba(26,21,35,0.10);display:flex;flex-direction:column;gap:4px;left:2%;top:314px;width:37%;"><p style="font-size:10px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--n3-accent,#b608c9);margin:0;line-height:1.2;">LAYER 04</p><strong style="font-size:14px;font-weight:700;color:#1a1523;margin:0;line-height:1.3;">Zero-Downtime</strong><span style="font-size:12px;color:#655b78;margin:0;line-height:1.4;">Instant rollbacks &middot; CI/CD</span></div><div data-gsb="container" class="gsb-c" style="background:#ffffff;border:1.5px solid var(--n3-line,#d9d1e3);border-radius:14px;padding:12px 16px;box-shadow:0 4px 20px rgba(26,21,35,0.10);display:flex;flex-direction:column;gap:4px;left:60%;top:412px;width:37%;"><p style="font-size:10px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--n3-accent,#b608c9);margin:0;line-height:1.2;">LAYER 05</p><strong style="font-size:14px;font-weight:700;color:#1a1523;margin:0;line-height:1.3;">Analytics</strong><span style="font-size:12px;color:#655b78;margin:0;line-height:1.4;">99.99% SLA &middot; Live metrics</span></div></div></div></div><div data-gsb="html" style="display:none;"><script>(function(){document.querySelectorAll(\'.n3-hero-bg\').forEach(function(sec){if(sec.dataset.n3Spot)return;sec.dataset.n3Spot=\'1\';var fw=sec.querySelector(\'.n3-floor-wrap\');if(!fw)return;var sp=fw.querySelector(\'.n3-floor-spot\'),lt=fw.querySelector(\'.n3-floor-lit\');if(!sp||!lt)return;sec.addEventListener(\'pointermove\',function(e){var r=sec.getBoundingClientRect();fw.setAttribute(\'data-spot\',\'on\');sp.style.transform=\'translate3d(\'+(e.clientX-r.left-220).toFixed(1)+\'px,\'+(e.clientY-r.top-220).toFixed(1)+\'px,0)\';lt.style.transform=\'translate3d(\'+(-e.clientX+r.left+220).toFixed(1)+\'px,\'+(-e.clientY+r.top+220).toFixed(1)+\'px,0)\';},{passive:true});sec.addEventListener(\'pointerleave\',function(){fw.removeAttribute(\'data-spot\');});});})();</script></div></section>' },

		{ id: 'gend-ih-hero', name: 'Integration Hub Hero', category: 'Heroes', thumb: "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 320 160\" width=\"100%\" height=\"100%\" preserveAspectRatio=\"xMidYMid slice\"><defs><radialGradient id=\"ti-glow\" cx=\"40%\" cy=\"50%\" r=\"60%\"><stop offset=\"0%\" stop-color=\"#b608c9\" stop-opacity=\"0.3\"/><stop offset=\"100%\" stop-color=\"#b608c9\" stop-opacity=\"0\"/></radialGradient><linearGradient id=\"ti-btn\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"0\"><stop offset=\"0%\" stop-color=\"#b608c9\"/><stop offset=\"100%\" stop-color=\"#e06bff\"/></linearGradient></defs><rect width=\"320\" height=\"160\" fill=\"#05070d\"/><rect width=\"320\" height=\"160\" fill=\"url(#ti-glow)\"/><circle cx=\"10\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"70\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"90\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.20\"/><circle cx=\"110\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.25\"/><circle cx=\"130\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.26\"/><circle cx=\"150\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.25\"/><circle cx=\"170\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.20\"/><circle cx=\"190\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"210\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"230\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"10\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"10\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"70\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.21\"/><circle cx=\"90\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.29\"/><circle cx=\"110\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.34\"/><circle cx=\"130\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.36\"/><circle cx=\"150\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.34\"/><circle cx=\"170\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.29\"/><circle cx=\"190\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.21\"/><circle cx=\"210\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"230\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"28\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"10\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.17\"/><circle cx=\"70\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.27\"/><circle cx=\"90\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.36\"/><circle cx=\"110\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.43\"/><circle cx=\"130\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.46\"/><circle cx=\"150\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.43\"/><circle cx=\"170\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.36\"/><circle cx=\"190\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.27\"/><circle cx=\"210\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.17\"/><circle cx=\"230\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"46\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"10\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.20\"/><circle cx=\"70\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.31\"/><circle cx=\"90\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.41\"/><circle cx=\"110\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.51\"/><circle cx=\"130\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.56\"/><circle cx=\"150\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.51\"/><circle cx=\"170\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.41\"/><circle cx=\"190\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.31\"/><circle cx=\"210\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.20\"/><circle cx=\"230\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"64\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"10\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.21\"/><circle cx=\"70\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.32\"/><circle cx=\"90\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.43\"/><circle cx=\"110\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.54\"/><circle cx=\"130\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.64\"/><circle cx=\"150\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.54\"/><circle cx=\"170\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.43\"/><circle cx=\"190\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.32\"/><circle cx=\"210\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.21\"/><circle cx=\"230\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"82\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"10\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.19\"/><circle cx=\"70\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.30\"/><circle cx=\"90\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.40\"/><circle cx=\"110\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.49\"/><circle cx=\"130\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.54\"/><circle cx=\"150\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.49\"/><circle cx=\"170\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.40\"/><circle cx=\"190\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.30\"/><circle cx=\"210\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.19\"/><circle cx=\"230\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"100\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"10\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.16\"/><circle cx=\"70\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.26\"/><circle cx=\"90\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.34\"/><circle cx=\"110\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.41\"/><circle cx=\"130\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.44\"/><circle cx=\"150\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.41\"/><circle cx=\"170\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.34\"/><circle cx=\"190\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.26\"/><circle cx=\"210\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.16\"/><circle cx=\"230\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"118\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"10\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"70\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.19\"/><circle cx=\"90\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.27\"/><circle cx=\"110\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.32\"/><circle cx=\"130\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.34\"/><circle cx=\"150\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.32\"/><circle cx=\"170\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.27\"/><circle cx=\"190\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.19\"/><circle cx=\"210\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"230\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"136\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"10\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"30\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"50\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"70\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"90\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.18\"/><circle cx=\"110\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.22\"/><circle cx=\"130\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.24\"/><circle cx=\"150\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.22\"/><circle cx=\"170\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.18\"/><circle cx=\"190\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"210\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"230\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"250\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"270\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"290\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><circle cx=\"310\" cy=\"154\" r=\"1\" fill=\"#b608c9\" opacity=\"0.15\"/><line x1=\"40\" y1=\"60\" x2=\"140\" y2=\"60\" stroke=\"#b608c9\" stroke-width=\"0.8\" stroke-dasharray=\"4 6\" opacity=\"0.4\"/><line x1=\"130\" y1=\"60\" x2=\"210\" y2=\"40\" stroke=\"#e06bff\" stroke-width=\"0.8\" stroke-dasharray=\"4 6\" opacity=\"0.3\"/><line x1=\"130\" y1=\"60\" x2=\"200\" y2=\"80\" stroke=\"#b608c9\" stroke-width=\"0.8\" stroke-dasharray=\"4 6\" opacity=\"0.3\"/><circle cx=\"40\" cy=\"60\" r=\"5\" fill=\"#b608c9\" opacity=\"0.8\"/><circle cx=\"130\" cy=\"60\" r=\"7\" fill=\"#b608c9\" opacity=\"0.9\"/><circle cx=\"210\" cy=\"40\" r=\"4\" fill=\"#e06bff\" opacity=\"0.7\"/><circle cx=\"200\" cy=\"80\" r=\"4\" fill=\"#e06bff\" opacity=\"0.6\"/><circle cx=\"260\" cy=\"55\" r=\"5\" fill=\"#b608c9\" opacity=\"0.5\"/><rect x=\"22\" y=\"108\" width=\"120\" height=\"10\" rx=\"3\" fill=\"#f0f4ff\" opacity=\"0.85\"/><rect x=\"22\" y=\"122\" width=\"90\" height=\"10\" rx=\"3\" fill=\"#E06BFF\" opacity=\"0.75\"/><rect x=\"22\" y=\"138\" width=\"68\" height=\"16\" rx=\"8\" fill=\"url(#ti-btn)\"/><rect x=\"195\" y=\"20\" width=\"110\" height=\"120\" rx=\"8\" fill=\"#0f1420\" stroke=\"#ffffff15\" stroke-width=\"1\"/><rect x=\"203\" y=\"30\" width=\"50\" height=\"4\" rx=\"2\" fill=\"#b608c9\" opacity=\"0.5\"/><rect x=\"203\" y=\"40\" width=\"90\" height=\"3\" rx=\"1\" fill=\"#f0f4ff\" opacity=\"0.3\"/><rect x=\"203\" y=\"47\" width=\"80\" height=\"3\" rx=\"1\" fill=\"#f0f4ff\" opacity=\"0.25\"/><rect x=\"203\" y=\"54\" width=\"70\" height=\"3\" rx=\"1\" fill=\"#E06BFF\" opacity=\"0.4\"/><rect x=\"203\" y=\"70\" width=\"94\" height=\"1\" fill=\"#ffffff10\"/><circle cx=\"210\" cy=\"85\" r=\"6\" fill=\"#b608c9\" opacity=\"0.6\"/><circle cx=\"228\" cy=\"85\" r=\"6\" fill=\"#e06bff\" opacity=\"0.5\"/><circle cx=\"246\" cy=\"85\" r=\"6\" fill=\"#b608c9\" opacity=\"0.4\"/><rect x=\"203\" y=\"100\" width=\"90\" height=\"28\" rx=\"4\" fill=\"#b608c9\" opacity=\"0.15\"/><rect x=\"209\" y=\"109\" width=\"60\" height=\"4\" rx=\"2\" fill=\"#f0f4ff\" opacity=\"0.5\"/></svg>",

			html: '<section data-gsb="section" class="gsb-section alignfull hx-hero-bg" style="padding:0;min-height:480px;height:50vh;overflow:hidden;position:relative;background:var(--hx-bg,#05070d);--hx-bg:#05070d;--hx-fg:#f0f4ff;--hx-accent:#E06BFF;--hx-dot-base:#b8bcc6;--hx-btn-b:#38bdf8;--hx-btn-c:#f472b6;"><div data-gsb="html" style="position:absolute;inset:0;pointer-events:none;z-index:0;"><style>@property --gm-ang{syntax:"<angle>";inherits:false;initial-value:0deg;}.hx-hero-bg{background:var(--hx-bg,#05070d);color:var(--hx-fg,#f0f4ff);}.hx-hero-bg .hx-hero__canvas{position:absolute;inset:0;width:100%;height:100%;display:block;}.hx-hero-bg .gm-launch__btn{pointer-events:auto;cursor:pointer;position:relative;display:inline-flex;align-items:center;justify-content:center;gap:14px;padding:3px;border-radius:999px;text-decoration:none!important;filter:drop-shadow(0 0 28px color-mix(in srgb,var(--hx-accent,#E06BFF) 70%,transparent));animation:gmPulse 2.8s ease-in-out infinite;transition:transform .35s cubic-bezier(.2,1,.3,1),filter .35s;}.hx-hero-bg .gm-launch__btn::before{content:"";position:absolute;inset:0;border-radius:inherit;background:conic-gradient(from var(--gm-ang,0deg),var(--hx-accent,#E06BFF),var(--hx-btn-b,#38bdf8),#4ade80,var(--hx-btn-c,#f472b6),var(--hx-accent,#E06BFF));animation:gmRing 3s linear infinite;}.hx-hero-bg .gm-launch__face{position:relative;display:inline-flex;align-items:center;gap:12px;overflow:hidden;padding:15px 28px;border-radius:999px;background:linear-gradient(135deg,var(--hx-accent,#E06BFF),color-mix(in srgb,var(--hx-accent,#E06BFF) 55%,var(--hx-bg,#05070d)));color:var(--hx-fg,#f0f4ff)!important;font-weight:800;text-transform:uppercase;letter-spacing:.12em;font-size:clamp(.8rem,1.1vw,.95rem);white-space:nowrap;}.hx-hero-bg .gm-launch__face::after{content:"";position:absolute;top:0;bottom:0;width:40%;left:-60%;background:linear-gradient(105deg,transparent,rgba(255,255,255,.55),transparent);transform:skewX(-20deg);animation:gmShine 3.2s ease-in-out infinite;}.hx-hero-bg .gm-launch__arrow{display:inline-block;transition:transform .35s cubic-bezier(.2,1,.3,1);}.hx-hero-bg .gm-launch__btn:hover{transform:translateY(-4px) scale(1.04);}.hx-hero-bg .gm-launch__btn:hover .gm-launch__arrow{transform:translateX(8px);}@keyframes gmRing{to{--gm-ang:360deg;}}@keyframes gmShine{0%,55%{left:-60%;}100%{left:130%;}}@keyframes gmPulse{50%{filter:drop-shadow(0 0 44px color-mix(in srgb,var(--hx-btn-b,#38bdf8) 65%,transparent));}}</style><canvas class="hx-hero__canvas" aria-hidden="true"></canvas></div><div data-gsb="container" class="gsb-c" style="position:relative;z-index:3;display:flex;flex-direction:column;justify-content:flex-end;height:100%;min-height:480px;padding:clamp(24px,4vh,48px) clamp(20px,4vw,56px);box-sizing:border-box;"><div data-gsb="container" class="gsb-c" style="flex-direction:row;justify-content:space-between;align-items:flex-end;gap:clamp(20px,3vw,40px);flex-wrap:wrap;width:100%;"><h1 style="font-family:\'Inter\',system-ui,sans-serif;font-weight:700;font-size:clamp(40px,6.2vw,92px);line-height:.92;letter-spacing:-.05em;color:var(--hx-fg,#f0f4ff);margin:0;flex:1 1 360px;min-width:0;">Connect Every Tool <span style="color:var(--hx-accent,#E06BFF);">Together.</span></h1><div data-gsb="container" class="gsb-c" style="flex:0 1 420px;max-width:420px;gap:18px;padding-bottom:8px;"><p style="font-family:\'JetBrains Mono\',ui-monospace,monospace;font-size:15px;line-height:1.6;color:color-mix(in srgb,var(--hx-fg,#f0f4ff) 82%,transparent);margin:0;">Every app in your stack feels the pull. Move closer and watch it bend into one unified workspace.</p><div data-gsb="container" class="gsb-c" style="flex-direction:row;gap:12px;"><a class="gm-launch__btn" href="/launch/"><span class="gm-launch__face">Start my 7-day free trial&nbsp;<span class="gm-launch__arrow" aria-hidden="true">&#8594;</span></span></a></div></div></div></div><div data-gsb="html" style="display:none;"><script>(function(){ function initHx(root){ if(!root||root.dataset.hxInit)return; var c=root.querySelector(\'.hx-hero__canvas\')||root.querySelector(\'#hxCanvasPattern\')||(root.ownerDocument||document).getElementById(\'hxCanvasPattern\'); if(!c)return; var ctx=c.getContext(\'2d\'); if(!ctx)return; root.dataset.hxInit=\'1\'; var doc=root.ownerDocument,win=doc.defaultView||window; var calm=win.matchMedia&&win.matchMedia(\'(prefers-reduced-motion:reduce)\').matches; function parseRgb(v,fb){ ctx.fillStyle=\'#000\';ctx.fillStyle=v||fb;var s=ctx.fillStyle; if(s[0]===\'#\')return[parseInt(s.slice(1,3),16),parseInt(s.slice(3,5),16),parseInt(s.slice(5,7),16)]; var m=s.match(/[\\d.]+/g);return m?m.slice(0,3).map(Number):[224,107,255]; } var BASE,ACC,INK,RAMP,STEPS=32; function syncColors(){ var cs=win.getComputedStyle(root); BASE=parseRgb(cs.getPropertyValue(\'--hx-dot-base\').trim()||\'#b8bcc6\',\'#b8bcc6\'); ACC=parseRgb(cs.getPropertyValue(\'--hx-accent\').trim()||\'#E06BFF\',\'#E06BFF\'); INK=parseRgb(cs.getPropertyValue(\'--hx-fg\').trim()||\'#f0f4ff\',\'#f0f4ff\'); RAMP=[]; for(var i=0;i<=STEPS;i++)RAMP.push(\'rgb(\'+BASE.map(function(b,j){return Math.round(b+(ACC[j]-b)*i/STEPS);}).join(\',\')+\')\'); } syncColors(); var m={x:-9999,y:-9999,tx:-9999,ty:-9999,last:-Infinity},dots=[],w=0,h=0,dpr=1,pol=1,burst=null,before=0,pace=1,tick=0; function radius(){return 240*(w<640?0.6:1);} function share(r){return pace===1?r:1-Math.pow(1-r,pace);} function keep(v){return pace===1?v:Math.pow(v,pace);} function build(){ dpr=Math.min(win.devicePixelRatio||1,2); w=c.clientWidth||root.clientWidth||1200; h=c.clientHeight||root.clientHeight||480; c.width=w*dpr;c.height=h*dpr;ctx.setTransform(dpr,0,0,dpr,0,0); var s=Math.max(16,Math.sqrt(w*h/16000)),ox=(w%s)/2,oy=(h%s)/2; dots=[]; for(var y=oy;y<h;y+=s)for(var x=ox;x<w;x+=s)dots.push({bx:x,by:y,x:x,y:y,vx:0,vy:0,rnd:Math.random()}); } var held=new Set(); function loop(now){ if(!root.isConnected)return; if(++tick%40===0)syncColors(); pace=before?(now-before)/(1000/60):1;before=now; pace=Math.abs(pace-1)<0.2?1:Math.min(pace,3); var R=radius(),F=R*2.4,pull=1; var auto=!calm&&!held.size&&now-m.last>2500; if(auto){var t=now*0.0003;m.tx=w*0.62+Math.sin(t*1.9)*w*0.22;m.ty=h*0.4+Math.cos(t*1.3)*h*0.18;} if(m.x<-9000){m.x=m.tx;m.y=m.ty;} var es=share(auto?0.03:0.22);m.x+=(m.tx-m.x)*es;m.y+=(m.ty-m.y)*es; ctx.clearRect(0,0,w,h);ctx.lineCap=\'round\'; var ar=ACC[0],ag=ACC[1],ab=ACC[2],turn=calm?0:0.9,in9=keep(0.9),out88=keep(0.88); var rest=new Path2D(),tone=-1; for(var i=0;i<dots.length;i++){ var d=dots[i],dx=m.x-d.x,dy=m.y-d.y,dist=Math.hypot(dx,dy)||1,ux=dx/dist,uy=dy/dist,inf=0; if(dist<R){inf=1-dist/R;var r0=R*(0.12+d.rnd*0.42),fr=(dist-r0)*0.012*pull*(0.4+inf);d.vx+=(ux*fr-uy*turn*inf*pol*pull)*pace;d.vy+=(uy*fr+ux*turn*inf*pol*pull)*pace;} else if(dist<F){inf=1-dist/R;var f2=(1-dist/F)*0.008*pull;d.vx+=(ux*f2-uy*0.35*f2*pol)*pace;d.vy+=(uy*f2+ux*0.35*f2*pol)*pace;} d.vx+=(d.bx-d.x)*0.055*pace;d.vy+=(d.by-d.y)*0.055*pace; var damp=inf>0?in9:out88;d.vx*=damp;d.vy*=damp;d.x+=d.vx*pace;d.y+=d.vy*pace; var ax,ay,len; if(dist<R*1.4){ var ang=Math.atan2(dy,dx)+pol*inf*0.55; ax=Math.cos(ang);ay=Math.sin(ang);len=5+inf*11; }else{ax=1;ay=0;len=2.2;} var key=Math.round(Math.max(0,Math.min(1,inf*1.3))*STEPS); if(key===0){rest.moveTo(d.x-ax*len/2,d.y-ay*len/2);rest.lineTo(d.x+ax*len/2,d.y+ay*len/2);continue;} if(key!==tone){ctx.strokeStyle=RAMP[key];tone=key;} ctx.globalAlpha=0.28+inf*0.72;ctx.lineWidth=1.5+inf*1.1; ctx.beginPath();ctx.moveTo(d.x-ax*len/2,d.y-ay*len/2);ctx.lineTo(d.x+ax*len/2,d.y+ay*len/2);ctx.stroke(); } ctx.strokeStyle=RAMP[0];ctx.globalAlpha=0.26;ctx.lineWidth=1.4;ctx.stroke(rest);ctx.globalAlpha=1; if(burst){ var k=Math.min(1,Math.max(0,(now-burst.t)/700)); ctx.strokeStyle=\'rgba(\'+ar+\',\'+ag+\',\'+ab+\',\'+(1-k)*0.7+\')\';ctx.lineWidth=1.6; ctx.beginPath();ctx.arc(burst.x,burst.y,20+k*R*1.6,0,6.2832);ctx.stroke(); if(k>=1)burst=null; } ctx.fillStyle=\'rgb(\'+ar+\',\'+ag+\',\'+ab+\')\';ctx.beginPath();ctx.arc(m.x,m.y,4.5,0,6.2832);ctx.fill(); win.requestAnimationFrame(loop); } function place(e){var r=c.getBoundingClientRect(),x=e.clientX-r.left,y=e.clientY-r.top;return x<0||y<0||x>r.width||y>r.height?null:[x,y];} function flip(x,y){ pol*=-1;var R2=radius(); for(var i=0;i<dots.length;i++){var d=dots[i],dx=d.x-x,dy=d.y-y,dist=Math.hypot(dx,dy);if(dist<R2*1.5){var k=1-dist/(R2*1.5);d.vx+=(dx/(dist||1))*k*14;d.vy+=(dy/(dist||1))*k*14;}} burst={x:x,y:y,t:win.performance.now()}; } root.addEventListener(\'pointermove\',function(e){var at=place(e);if(!at)return;m.tx=at[0];m.ty=at[1];m.last=win.performance.now();},{passive:true}); root.addEventListener(\'pointerdown\',function(e){var at=place(e);if(!at)return;held.add(e.pointerId);flip(at[0],at[1]);},{passive:true}); root.addEventListener(\'pointerup\',function(e){held.delete(e.pointerId);},{passive:true}); if(win.ResizeObserver)new win.ResizeObserver(build).observe(root); win.addEventListener(\'resize\',build); build(); win.requestAnimationFrame(loop); } document.querySelectorAll(\'.hx-hero-bg\').forEach(initHx); })();</script></div></section>' },

		{ id: 'hero', name: 'Hero', category: 'Heroes', thumb: [[8, 22, 50, 12], [8, 40, 40, 6], [8, 52, 34, 6], [8, 66, 18, 10], [62, 14, 30, 72]],

			html: secOpen('', 'min-height: 86vh; justify-content: center; background-image: radial-gradient(1200px 600px at 80% 10%, #b608c955 0%, #b608c900 60%);') + '<div data-gsb="container" class="gsb-c" style="flex-direction: row; align-items: center; gap: 56px;"><div data-gsb="container" class="gsb-c" style="flex: 1 1 0; gap: 22px;"><p class="gsb-eyebrow" data-gsb-in="fade-up">Introducing</p><h1 data-gsb-in="fade-up" style="--gsb-in-delay: .08s; font-size: clamp(44px, 6vw, 84px); line-height: 1.02;">A headline that makes them stay</h1><p data-gsb-in="fade-up" style="--gsb-in-delay: .16s; font-size: 1.2rem; max-width: 560px; color: var(--wp--preset--color--brand-on-surface-muted);">One or two lines on what you do and who it’s for. Keep it about them.</p><div data-gsb="container" class="gsb-c" data-gsb-in="fade-up" style="--gsb-in-delay: .24s; flex-direction: row; flex-wrap: wrap; gap: 12px;"><a class="gsb-btn gsb-btn--primary" href="#">Get started</a><a class="gsb-btn gsb-btn--secondary" href="#">See how it works</a></div></div><div data-gsb="widget" data-gsb-kind="image" data-gsb-in="zoom-in" data-gsb-hover="tilt" style="flex: 1 1 0; ' + IMG_PH + ' aspect-ratio: 4 / 5;"></div></div></section>' },

		{ id: 'split', name: 'Split media', category: 'Content', thumb: [[8, 16, 40, 68], [56, 26, 34, 10], [56, 42, 30, 6], [56, 52, 28, 6], [56, 66, 16, 10]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c" style="flex-direction: row; align-items: center; gap: 64px;"><div data-gsb="widget" data-gsb-kind="image" data-gsb-in="fade-right" style="flex: 1 1 0; ' + IMG_PH + '"></div><div data-gsb="container" class="gsb-c" style="flex: 1 1 0; gap: 18px;"><p class="gsb-eyebrow">Why it works</p><h2 data-gsb-in="fade-up">Show the moment it clicks</h2><p data-gsb-in="fade-up" style="--gsb-in-delay: .1s;">Pair one strong image with a short story. What changes for them, and how fast?</p><a class="gsb-btn gsb-btn--primary" href="#" data-gsb-in="fade-up" style="--gsb-in-delay: .2s;">Start now</a></div></div></section>' },

		{ id: 'features', name: 'Feature cards', category: 'Content', thumb: [[30, 10, 40, 8], [6, 30, 27, 56], [36.5, 30, 27, 56], [67, 30, 27, 56]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c" style="align-items: center; text-align: center; gap: 12px; max-width: 760px;"><p class="gsb-eyebrow">Features</p><h2 data-gsb-in="fade-up">Everything they need, nothing they don’t</h2></div><div data-gsb="container" class="gsb-c" data-gsb-layout="grid" style="grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px;">' + [0, 1, 2].map(function (i) { return '<div data-gsb="container" class="gsb-c gsb-card" data-gsb-in="fade-up" data-gsb-hover="lift" style="--gsb-in-delay: ' + (i * 0.1).toFixed(1) + 's;"><span class="gsb-icon">' + ['✦', '◎', '⚡'][i] + '</span><h3>' + ['Fast to start', 'Built to grow', 'Always on'][i] + '</h3><p>One sentence on the benefit, not the feature.</p></div>'; }).join('') + '</div></section>' },

		{ id: 'steps', name: 'Steps', category: 'Content', thumb: [[30, 12, 40, 8], [6, 34, 20, 44], [29, 34, 20, 44], [52, 34, 20, 44], [75, 34, 20, 44]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c" style="align-items: center; text-align: center; gap: 12px;"><p class="gsb-eyebrow">How it works</p><h2>Four steps to done</h2></div><div data-gsb="container" class="gsb-c" data-gsb-layout="grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px; --gsb-t-grid-template-columns: repeat(2, minmax(0, 1fr));">' + [1, 2, 3, 4].map(function (n) { return '<div data-gsb="container" class="gsb-c" data-gsb-in="fade-up" style="--gsb-in-delay: ' + ((n - 1) * 0.08).toFixed(2) + 's; gap: 10px;"><p class="gsb-eyebrow">0' + n + '</p><h3>Step ' + n + '</h3><p>What happens, in plain words.</p></div>'; }).join('') + '</div></section>' },

		{ id: 'stats', name: 'Stats band', category: 'Social Proof', thumb: [[6, 30, 20, 30], [29, 30, 20, 30], [52, 30, 20, 30], [75, 30, 20, 30]],

			html: secOpen('', 'padding-top: 56px; padding-bottom: 56px;') + '<div data-gsb="container" class="gsb-c" data-gsb-layout="grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 24px; text-align: center; --gsb-m-grid-template-columns: repeat(2, minmax(0, 1fr));">' + [['12k', 'members'], ['98%', 'stay a year'], ['3 min', 'to set up'], ['24/7', 'support']].map(function (s, i) { return '<div data-gsb="container" class="gsb-c" data-gsb-in="zoom-in" style="--gsb-in-delay: ' + (i * 0.08).toFixed(2) + 's; gap: 4px;"><h2 data-gsb-text-fill="gradient" style="font-size: clamp(40px, 5vw, 64px);">' + s[0] + '</h2><p style="color: var(--wp--preset--color--brand-on-surface-muted);">' + s[1] + '</p></div>'; }).join('') + '</div></section>' },

		{ id: 'testimonial', name: 'Testimonial', category: 'Social Proof', thumb: [[20, 22, 60, 22], [40, 54, 20, 8], [44, 66, 12, 12]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c gsb-card gsb-glass" data-gsb-in="blur-in" style="max-width: 860px; align-items: center; text-align: center; gap: 22px; padding: 48px;"><p style="font-family: var(--gs-font-heading); font-size: clamp(24px, 3vw, 34px); line-height: 1.3;">“It took an afternoon to set up and it paid for itself in a week.”</p><p class="gsb-eyebrow">Alex Rivera · Founder, Northwind</p></div></section>' },

		{ id: 'faq', name: 'FAQ', category: 'Conversion', thumb: [[30, 10, 40, 8], [15, 28, 70, 12], [15, 44, 70, 12], [15, 60, 70, 12], [15, 76, 70, 12]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c" style="max-width: 820px; gap: 14px;"><h2 style="text-align: center; margin-bottom: 18px;">Questions, answered</h2>' + ['How long does it take?', 'Can I cancel any time?', 'Do you help me set up?', 'What does it cost?'].map(function (q) { return '<details class="gsb-details" data-gsb-in="fade-up"><summary>' + q + '</summary><p>A clear, short answer that removes the doubt.</p></details>'; }).join('') + '</div></section>' },

		{ id: 'cta', name: 'Call to action', category: 'Conversion', thumb: [[10, 22, 80, 56]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c" data-gsb-in="zoom-in" style="align-items: center; text-align: center; gap: 20px; padding: 64px 32px; border-radius: 28px; background-image: linear-gradient(120deg, var(--wp--preset--color--brand-primary) 0%, var(--wp--preset--color--accent-3, #503aa8) 100%);"><h2 style="font-size: clamp(32px, 4vw, 52px); color: #ffffff;">Ready when you are</h2><p style="color: #ffffffd9; max-width: 560px;">Start free. No card needed. Bring your team when you’re ready.</p><a class="gsb-btn" href="#" data-gsb-hover="grow" style="background-color: #ffffff; color: #111111;">Start free trial</a></div></section>' },

		{ id: 'pricing', name: 'Pricing', category: 'Conversion', thumb: [[6, 22, 27, 62], [36.5, 16, 27, 70], [67, 22, 27, 62]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c" style="align-items: center; text-align: center; gap: 10px;"><p class="gsb-eyebrow">Pricing</p><h2>Simple plans</h2></div><div data-gsb="container" class="gsb-c" data-gsb-layout="grid" style="grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; align-items: stretch;">' + [['Starter', '$0', 'secondary'], ['Pro', '$29', 'primary'], ['Team', '$79', 'secondary']].map(function (p, i) { return '<div data-gsb="container" class="gsb-c gsb-card" data-gsb-in="fade-up" data-gsb-hover="lift" style="--gsb-in-delay: ' + (i * 0.1).toFixed(1) + 's; gap: 14px;' + (i === 1 ? ' border-color: var(--wp--preset--color--brand-primary);' : '') + '"><h3>' + p[0] + '</h3><p><strong style="font-size: 2.6rem;">' + p[1] + '</strong> / month</p><ul><li>Everything to start</li><li>Email support</li><li>Cancel any time</li></ul><a class="gsb-btn gsb-btn--' + p[2] + '" href="#">Choose ' + p[0] + '</a></div>'; }).join('') + '</div></section>' },

		{ id: 'gallery', name: 'Image wall', category: 'Content', thumb: [[6, 14, 28, 34], [36, 14, 28, 34], [66, 14, 28, 34], [6, 52, 28, 34], [36, 52, 28, 34], [66, 52, 28, 34]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c" data-gsb-layout="grid" style="grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px;">' + [0, 1, 2, 3, 4, 5].map(function (i) { return '<div data-gsb="widget" data-gsb-kind="image" data-gsb-in="zoom-in" style="--gsb-in-delay: ' + (i * 0.05).toFixed(2) + 's; ' + IMG_PH + ' aspect-ratio: 1;"></div>'; }).join('') + '</div></section>' },

		{ id: 'free', name: 'Free layout', category: 'Content', thumb: [[8, 18, 36, 14], [8, 40, 30, 8], [54, 12, 36, 52], [30, 62, 30, 26]],

			html: secOpen() + '<div data-gsb="container" class="gsb-c" data-gsb-layout="free" style="height: 560px;"><h2 data-gsb-in="fade-right" style="left: 4%; top: 70px; width: 44%; font-size: clamp(36px, 4.6vw, 64px); line-height: 1.05;">Layered, like a poster</h2><p data-gsb-in="fade-right" style="--gsb-in-delay: .1s; left: 4%; top: 250px; width: 36%;">Drag anything anywhere. On phones it stacks neatly.</p><div data-gsb="widget" data-gsb-kind="image" data-gsb-in="zoom-in" style="left: 52%; top: 30px; width: 40%; ' + IMG_PH + ' aspect-ratio: 4 / 5;"></div><div data-gsb="container" class="gsb-c gsb-card gsb-glass" data-gsb-backdrop="16" data-gsb-in="fade-up" style="--gsb-in-delay: .25s; left: 36%; top: 380px; width: 30%;"><h3>Glass card</h3><p>Sits above the image.</p></div></div></section>' }

	];



	/* =========================================================================================

	 * State

	 * ======================================================================================= */

	var S = {

		frame: null, doc: null, win: null, root: null,

		sel: null, hover: null, editing: null,

		dev: 'd', mode: 'edit',

		hist: [], hi: -1, dirty: false, ready: false,

		leftTab: 'blocks', rightTab: 'block', left: false, right: true,

		clip: null, styleClip: null,

		known: C.modifiedGmt, awaitingChat: 0,

		expanded: new WeakMap(), roleCache: new WeakMap(),

		framing: null

	};

	var isProduct = C.postType === 'product';



	/* =========================================================================================

	 * Document model: roles, kinds, names

	 * ======================================================================================= */

	var INLINE = new Set('A ABBR B BDI BDO BR CITE CODE DATA DFN EM I KBD MARK Q S SAMP SMALL SPAN STRONG SUB SUP TIME U VAR WBR LABEL FONT DEL INS'.split(' '));

	var LEAF = new Set('H1 H2 H3 H4 H5 H6 P IMG PICTURE VIDEO AUDIO IFRAME BUTTON UL OL DL BLOCKQUOTE PRE TABLE HR SVG FORM CANVAS DETAILS INPUT TEXTAREA SELECT OBJECT EMBED FIGCAPTION'.split(' '));

	var SKIP = new Set('SCRIPT STYLE LINK META TEMPLATE NOSCRIPT SOURCE TRACK BR WBR TITLE BASE'.split(' '));

	var ATOMIC = { block: 1, html: 1, shortcode: 1 };



	function isHost(n) {

		return n === S.root || (!!n && n.nodeType === 1 && n.parentNode === S.root && (n.classList.contains('gs-page') || n.getAttribute('data-gsb') === 'page'));

	}

	function role(el) {

		if (!el || el.nodeType !== 1 || !S.root || el === S.root || !S.root.contains(el)) return null;

		if (S.roleCache.has(el)) return S.roleCache.get(el);

		var r = computeRole(el);

		S.roleCache.set(el, r);

		return r;

	}

	function computeRole(el) {

		if (SKIP.has(el.tagName) || el.classList.contains('gsb-bg-video') || el.classList.contains('gsb-bg-video-wrap') || isHost(el)) return null;

		var d = el.getAttribute('data-gsb');

		var pr = el.parentElement;

		if (!isHost(pr)) {

			var prr = role(pr);

			if (prr !== 'section' && prr !== 'container') return null;

			if (prr === 'section' && !canHold(pr)) return null;

		}

		if (d && ATOMIC[d]) return 'atomic';

		if (d === 'section' || d === 'container') return d;

		if (d === 'widget') return 'widget';

		if (isHost(pr)) return 'section';

		if (INLINE.has(el.tagName) || LEAF.has(el.tagName) || el.tagName === 'FIGURE') return 'widget';

		if (el.tagName === 'A') return 'widget';

		for (var i = 0; i < el.children.length; i++) {

			var c = el.children[i];

			if (!INLINE.has(c.tagName) && !SKIP.has(c.tagName) && !c.classList.contains('gsb-bg-video') && !c.classList.contains('gsb-bg-video-wrap')) return 'container';

		}

		return 'widget';

	}

	function canHold(el) {

		var r = role(el);

		if (r === 'container') return true;

		if (r === 'section') return !LEAF.has(el.tagName) && !INLINE.has(el.tagName) && el.tagName !== 'A' && el.tagName !== 'FIGURE';

		return false;

	}

	function kind(el) {

		var r = role(el);

		if (!r) return '';

		if (r === 'section' || r === 'container') return r;

		if (r === 'atomic') return el.getAttribute('data-gsb');

		var k = el.getAttribute('data-gsb-kind');

		if (k) return k;

		var t = el.tagName;

		if (/^H[1-6]$/.test(t)) return 'heading';

		if (t === 'IMG' || t === 'PICTURE' || (t === 'FIGURE' && el.querySelector('img'))) return 'image';

		if (t === 'A' || t === 'BUTTON') return 'button';

		if (t === 'UL' || t === 'OL' || t === 'DL') return 'list';

		if (t === 'BLOCKQUOTE') return 'quote';

		if (t === 'PRE') return 'code';

		if (t === 'VIDEO' || t === 'AUDIO' || (t === 'FIGURE' && el.querySelector('video'))) return 'video';

		if (t === 'IFRAME' || t === 'EMBED' || t === 'OBJECT') return 'embed';

		if (t === 'TABLE') return 'table';

		if (t === 'HR') return 'divider';

		if (t === 'DETAILS') return 'details';

		if (t === 'FORM') return 'form';

		if (t === 'SVG') return 'graphic';

		if (el.classList.contains('gsb-spacer')) return 'spacer';

		return 'text';

	}

	var KIND_LABEL = { section: 'Section', container: 'Container', heading: 'Heading', text: 'Text', image: 'Image', button: 'Button', list: 'List', quote: 'Quote', code: 'Code', video: 'Video', embed: 'Embed', table: 'Table', divider: 'Divider', details: 'Details', form: 'Form', graphic: 'Graphic', spacer: 'Spacer', gallery: 'Gallery', icon: 'Icon', shape: 'Shape', live: 'App widget', block: 'Block', html: 'HTML', shortcode: 'Shortcode' };

	var KIND_ICON = { section: 'section', container: 'container', heading: 'heading', text: 'para', image: 'image', button: 'button', list: 'list', quote: 'quote', code: 'code', video: 'video', embed: 'embed', table: 'table', divider: 'divider', details: 'details', form: 'form', graphic: 'star', spacer: 'spacer', gallery: 'gallery', icon: 'star', shape: 'blob', live: 'block', block: 'block', html: 'html', shortcode: 'short' };

	function layoutOf(el) {

		var l = el.getAttribute('data-gsb-layout');

		if (l) return l;

		var cs = S.win.getComputedStyle(el);

		if (cs.display.indexOf('grid') > -1) return 'grid';

		if (cs.display.indexOf('flex') > -1 && cs.flexDirection.indexOf('row') === 0) return 'row';

		return 'stack';

	}

	function nameOf(el) {

		var n = el.getAttribute('data-gsb-name');

		if (n) return n;

		var k = kind(el);

		if (k === 'block') return (el.getAttribute('data-gsb-name') || 'Block').replace(/^core\//, '');

		if (k === 'container') {

			var l = layoutOf(el);

			return l === 'grid' ? 'Grid' : l === 'row' ? 'Row' : l === 'free' ? 'Free canvas' : (el.classList.contains('gsb-card') ? 'Card' : 'Container');

		}

		if (k === 'section') {

			var h = el.querySelector('h1,h2,h3');

			return h ? 'Section · ' + h.textContent.trim().slice(0, 28) : 'Section';

		}

		var txt = (el.textContent || '').trim().replace(/\s+/g, ' ');

		if (txt && /heading|text|button|quote|list|details/.test(k)) return txt.slice(0, 34) + (txt.length > 34 ? '…' : '');

		if (k === 'image') { var im = el.tagName === 'IMG' ? el : el.querySelector('img'); if (im && im.alt) return im.alt.slice(0, 34); }

		return KIND_LABEL[k] || el.tagName.toLowerCase();

	}

	function selectableFrom(node) {

		// Containers are structure only: a click picks the widget under the pointer, or its section.

		var n = node && node.nodeType === 3 ? node.parentNode : node;

		while (n && n !== S.root && S.root.contains(n)) {

			var r = role(n);

			if (r && r !== 'container') return n;

			if (r === 'container' && isFree(n)) return n;

			n = n.parentNode;

		}

		return null;

	}

	/**

	 * What a click or hover picks (owner 2026-11-27: containers and grids were hard to reach). Clicking a container's own

	 * padding or gaps (not a widget inside it) selects that container; Alt-click selects the container around what was

	 * clicked; otherwise the widget under the pointer, as before.

	 */

	function pickTarget(e) {

		var t = e && e.target && e.target.nodeType === 3 ? e.target.parentNode : (e ? e.target : null);

		if (!t || !S.root || !S.root.contains(t) || t === S.root) return selectableFrom(t);

		if (e.altKey) {

			var n = t;

			while (n && n !== S.root && S.root.contains(n)) { if (role(n) === 'container') return n; n = n.parentNode; }

		}

		if (role(t) === 'container') return t;

		return selectableFrom(t);

	}

	function parentSel(el) { var p = el && el.parentElement; while (p && p !== S.root) { if (role(p)) return p; p = p.parentElement; } return null; }

	function kids(el) { return Array.prototype.filter.call(el.children, function (c) { return !!role(c); }); }

	function hostOf(el) { var h = el.parentNode; return isHost(h) ? h : S.root; }

	function sectionsIn(host) { return Array.prototype.filter.call(host.children, function (c) { return role(c) === 'section' || role(c) === 'atomic' || (isHost(c) && c !== host); }); }

	function isFree(el) { return !!(el && el.getAttribute && el.getAttribute('data-gsb-layout') === 'free' && (!S.win || S.win.getComputedStyle(el).display !== 'flex')); }

	function pathOf(el) {

		var p = [];

		while (el && el !== S.root && el.parentNode) { p.unshift(Array.prototype.indexOf.call(el.parentNode.children, el)); el = el.parentNode; }

		return el === S.root ? p : null;

	}

	function fromPath(p) {

		if (!p) return null;

		var el = S.root;

		for (var i = 0; i < p.length; i++) { el = el && el.children[p[i]]; }

		return el && el !== S.root ? el : null;

	}



	/* =========================================================================================

	 * Styles with breakpoints

	 * ======================================================================================= */

	var RESP = new Set(['display', 'flex-direction', 'flex-wrap', 'flex-shrink', 'justify-content', 'align-items', 'gap', 'grid-template-columns', 'width', 'max-width', 'height', 'min-height', 'padding', 'margin', 'font-size', 'line-height', 'letter-spacing', 'text-align', 'left', 'top', 'border-radius']);

	/* ---------------------------------------------------------------- desktop-only values (owner 2026-12-02: changes in
	   the desktop, tablet or phone view must not change the other layouts). Tablet and phone already write their own
	   --gsb-t-* / --gsb-m-* values. In the desktop view the page keeps plain inline styles while editing; every layout
	   value changed there is remembered with its earlier (shared) value in data-gsb-dbase, and when saving (or leaving the
	   desktop view) the shared value is put back and the desktop one is written as --gsb-d-<prop> (gsb-front.css applies
	   it from 1025 px). */
	var DESKP = ['display', 'flex-direction', 'flex-wrap', 'flex-shrink', 'justify-content', 'align-items', 'gap', 'grid-template-columns', 'width', 'max-width', 'height', 'min-height', 'font-size', 'line-height', 'letter-spacing', 'text-align', 'left', 'top', 'border-radius', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left'];
	var DEVT = { obs: null };
	function devBase(el) { try { return JSON.parse(el.getAttribute('data-gsb-dbase') || '{}') || {}; } catch (e) { return {}; } }
	function devTrack(records) {
		if (!records || !records.length || S.dev !== 'd' || !S.root) return;
		var seen = new Map(), old = S.doc.createElement('div');
		records.forEach(function (r) {
			var el = r.target;
			if (!el || el.nodeType !== 1 || el.classList.contains('gsb-pxl') || !S.root.contains(el)) return;
			var base = seen.get(el);
			if (!base) { base = devBase(el); seen.set(el, base); }
			old.setAttribute('style', r.oldValue || '');
			DESKP.forEach(function (p) {
				if (Object.prototype.hasOwnProperty.call(base, p)) return;
				var ov = old.style.getPropertyValue(p).trim();
				if (ov !== el.style.getPropertyValue(p).trim()) base[p] = ov + (ov && old.style.getPropertyPriority(p) ? ' !important' : '');
			});
		});
		seen.forEach(function (base, el) { if (Object.keys(base).length) el.setAttribute('data-gsb-dbase', JSON.stringify(base)); });
	}
	/** Take the style changes made so far (recorded only in the desktop view); `drop` discards them. */
	function devFlush(drop) {
		if (!DEVT.obs) return;
		var recs = DEVT.obs.takeRecords();
		if (!drop) devTrack(recs);
	}
	/** Saved form: shared value back in place, the desktop one as --gsb-d-<prop>. */
	function devCollapse(root) {
		Array.prototype.forEach.call(root.querySelectorAll('[data-gsb-dbase]'), function (el) {
			var base = devBase(el), pos = el.getAttribute('data-gsb-pos');
			Object.keys(base).forEach(function (p) {
				if (DESKP.indexOf(p) < 0) return;
				var bv = String(base[p] == null ? '' : base[p]), imp = / !important$/.test(bv);
				bv = bv.replace(/ !important$/, '').trim();
				var cur = el.style.getPropertyValue(p).trim(), dk = '--gsb-d-' + p, tk = '--gsb-t-' + p;
				var place = /^(left|top|width)$/.test(p);
				if (cur === bv) { el.style.removeProperty(dk); return; }
				if (!cur) {
					// Removed in the desktop view: the tablet (and phone, which follows it) keep the earlier value.
					el.style.removeProperty(p);
					el.style.removeProperty(dk);
					if (bv && !/^(padding|margin)-/.test(p) && !(pos === 'rel' && place) && !el.style.getPropertyValue(tk)) el.style.setProperty(tk, bv);
					return;
				}
				if (bv) el.style.setProperty(p, bv, imp ? 'important' : ''); else el.style.removeProperty(p);
				el.style.setProperty(dk, cur);
				// A block placed freely in the desktop view starts on tablets where it was placed (it has no shared spot).
				if (pos === 'abs' && place && !bv && !el.style.getPropertyValue(tk)) el.style.setProperty(tk, cur);
			});
			el.removeAttribute('data-gsb-dbase');
			if (!el.getAttribute('style')) el.removeAttribute('style');
		});
	}
	/** Editing form for the desktop view: desktop values as plain inline styles, shared ones remembered. */
	function devExpand(root) {
		Array.prototype.forEach.call(root.querySelectorAll('[style*="--gsb-d-"]'), function (el) {
			var base = devBase(el), n = 0;
			DESKP.forEach(function (p) {
				var dv = el.style.getPropertyValue('--gsb-d-' + p).trim();
				if (!dv) return;
				if (!Object.prototype.hasOwnProperty.call(base, p)) { var pv = el.style.getPropertyValue(p).trim(); base[p] = pv + (pv && el.style.getPropertyPriority(p) ? ' !important' : ''); }
				el.style.setProperty(p, dv);
				el.style.removeProperty('--gsb-d-' + p);
				n++;
			});
			if (n) el.setAttribute('data-gsb-dbase', JSON.stringify(base));
		});
	}
	/** Put the canvas in the form for the current view (after loading, undo/redo or switching the view). */
	function devForm() {
		if (!S.root) return;
		devFlush(true);
		if (S.dev === 'd') devExpand(S.root); else devCollapse(S.root);
		devFlush(true);
	}
	function devTrackStart() {
		if (DEVT.obs) { try { DEVT.obs.disconnect(); } catch (e) { /* gone with the old canvas */ } }
		DEVT.obs = null;
		if (!S.root || !S.win || !S.win.MutationObserver) return;
		DEVT.obs = new S.win.MutationObserver(devTrack);
		DEVT.obs.observe(S.root, { subtree: true, attributes: true, attributeFilter: ['style'], attributeOldValue: true });
		devForm();
	}
	/* ---------------------------------------------------------------- parallax backgrounds in the edit canvas
	   (owner 2026-12-02: they were very glitchy). The canvas is scrolled by script to follow the workspace, and a
	   background-attachment: fixed image made every scroll step repaint the whole canvas. In the canvas the image is
	   drawn on an editor-only layer that is moved with a transform instead (same look, saved page unchanged). */
	function pxLayer(el) { for (var i = 0; i < el.children.length; i++) { if (el.children[i].classList.contains('gsb-pxl')) return el.children[i]; } return null; }
	function pxSync() {
		if (!S.root || !S.win) return;
		Array.prototype.forEach.call(S.root.querySelectorAll('.gsb-pxh'), function (h) {
			if (h.hasAttribute('data-gsb-parallax') && /url\(/.test(h.style.backgroundImage)) return;
			h.classList.remove('gsb-pxh', 'gsb-pxh-pos');
			var l = pxLayer(h); if (l) l.remove();
		});
		var list = S.root.querySelectorAll('[data-gsb-parallax]');
		if (!list.length) return;
		var vw = S.win.innerWidth, vh = S.win.innerHeight;
		Array.prototype.forEach.call(list, function (el) {
			var img = el.style.backgroundImage;
			if (!/url\(/.test(img)) return;
			var lay = pxLayer(el);
			if (!lay) {
				lay = S.doc.createElement('div');
				lay.className = 'gsb-bg-video-wrap gsb-pxl';
				lay.setAttribute('data-gsb-runtime', '1');
				lay.setAttribute('aria-hidden', 'true');
				el.insertBefore(lay, el.firstChild);
			}
			if (!el.classList.contains('gsb-pxh')) {
				el.classList.add('gsb-pxh');
				if (S.win.getComputedStyle(el).position === 'static') el.classList.add('gsb-pxh-pos');
			}
			var r = el.getBoundingClientRect(), s = lay.style, cs = S.win.getComputedStyle(el);
			var rad = parseFloat(cs.borderTopLeftRadius) || 0;
			s.backgroundImage = img;
			s.backgroundSize = el.style.backgroundSize || 'auto';
			s.backgroundPosition = el.style.backgroundPosition || '0% 0%';
			s.backgroundRepeat = el.style.backgroundRepeat || 'repeat';
			s.width = vw + 'px';
			s.height = vh + 'px';
			s.transform = 'translate3d(' + Math.round(-r.left - el.clientLeft) + 'px,' + Math.round(-r.top - el.clientTop) + 'px,0)';
			s.clipPath = 'inset(' + Math.max(0, Math.round(r.top)) + 'px ' + Math.max(0, Math.round(vw - r.right)) + 'px ' + Math.max(0, Math.round(vh - r.bottom)) + 'px ' + Math.max(0, Math.round(r.left)) + 'px' + (rad ? ' round ' + rad + 'px' : '') + ')';
		});
	}
	function stripPx(html) { return html.replace(/<div class="gsb-bg-video-wrap gsb-pxl"[\s\S]*?><\/div>/g, ''); }

	function bpKey(prop) { return S.dev === 'd' || !RESP.has(prop) ? prop : '--gsb-' + S.dev + '-' + prop; }

	function getS(el, prop) {

		if (!el) return '';

		if (S.dev !== 'd' && RESP.has(prop)) {

			var v = el.style.getPropertyValue('--gsb-' + S.dev + '-' + prop).trim();

			if (v) return v;

			if (S.dev === 'm') { v = el.style.getPropertyValue('--gsb-t-' + prop).trim(); if (v) return v; }

		}

		return longhand(el, prop);

	}

	function ownS(el, prop) { return el ? el.style.getPropertyValue(bpKey(prop)).trim() : ''; }

	function longhand(el, prop) {

		var v = el.style.getPropertyValue(prop);

		if (v) return v.trim();

		if (prop === 'padding' || prop === 'margin') {

			var t = el.style.getPropertyValue(prop + '-top'), r = el.style.getPropertyValue(prop + '-right'), b = el.style.getPropertyValue(prop + '-bottom'), l = el.style.getPropertyValue(prop + '-left');

			if (t || r || b || l) return [t || '0', r || '0', b || '0', l || '0'].join(' ');

		}

		return '';

	}

	function setS(el, prop, val, opts) {

		if (!el) return;

		val = val == null ? '' : String(val).trim();

		var key = bpKey(prop);

		if (key === prop && (prop === 'padding' || prop === 'margin')) { ['top', 'right', 'bottom', 'left'].forEach(function (s) { el.style.removeProperty(prop + '-' + s); }); }

		if (val === '') el.style.removeProperty(key);

		else el.style.setProperty(key, val);

		if (!el.getAttribute('style')) el.removeAttribute('style');

		if (!opts || !opts.silent) changed();

	}

	function setAttr(el, name, val) {

		if (val === '' || val == null || val === false) el.removeAttribute(name);

		else el.setAttribute(name, val === true ? '' : val);

		S.roleCache = new WeakMap();

		changed();

	}

	function computed(el, prop) { try { return S.win.getComputedStyle(el).getPropertyValue(prop); } catch (e) { return ''; } }



	/* =========================================================================================

	 * History + serialization

	 * ======================================================================================= */

	function snapshot() { devFlush(); return { html: stripPx(S.root.innerHTML), sel: S.sel ? pathOf(S.sel) : null }; }

	function pushHist() {

		var snap = snapshot();

		if (S.hi >= 0 && S.hist[S.hi].html === snap.html) { S.hist[S.hi].sel = snap.sel; return false; }

		S.hist = S.hist.slice(0, S.hi + 1);

		S.hist.push(snap);

		if (S.hist.length > 120) S.hist.shift();

		S.hi = S.hist.length - 1;

		return true;

	}

	function restore(i) {

		if (i < 0 || i >= S.hist.length) return;

		stopEditing(true);

		S.hi = i;

		S.root.innerHTML = S.hist[i].html;
		devForm();
		pxSync();

		S.roleCache = new WeakMap();

		S.sel = fromPath(S.hist[i].sel);

		S.dirty = true;

		syncContent();

		refreshAll();

	}

	function undo() { if (S.hi > 0) restore(S.hi - 1); }

	function redo() { if (S.hi < S.hist.length - 1) restore(S.hi + 1); }



	var commitSoon = debounce(function () { commit(); }, 350);

	function changed() { drawOverlay(); commitSoon(); syncChatPageAreasSoon(); }

	var syncChatPageAreasSoon = debounce(syncChatPageAreas, 300);

	function syncChatPageAreas() {

		if (!S.root) return;

		var vh = (S.win && S.win.innerHeight) || 800;

		var clean = function (s) { return String(s || '').replace(/\s+/g, ' ').trim(); };

		var areas = [];

		allSections().forEach(function (sec, idx) {

			var h = $('h1, h2, h3, h4', sec);

			var live = $('.gsb-live-src', sec);

			var sc = live ? clean(live.textContent) : '';

			var name = sec.getAttribute('data-gend-area') || (live && live.closest('.gsb-live') && live.closest('.gsb-live').getAttribute('data-gsb-name')) || '';

			var heading = h ? clean(h.textContent).slice(0, 100) : (name || 'Section ' + (idx + 1));

			var hints = [];

			if (sec.classList.contains('gsb-section') || sec.hasAttribute('data-gsb')) hints.push('gsb');

			if (sec.hasAttribute('data-gsb-pin')) hints.push('pinned');

			if (sec.classList.contains('alignfull')) hints.push('full-width');

			if (sc) hints.push('shortcode:' + sc.replace(/^\[([^\s\]]+).*$/, '$1'));

			var r = sec.getBoundingClientRect();

			areas.push({

				index: idx,

				id: sec.id || '',

				heading: heading,

				shortcode: sc,

				layout: hints.join(', '),

				inView: r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < vh,

				preview: sc || clean(sec.textContent).slice(0, 120),
				tpl: sec.getAttribute('data-gsb-tpl') || (function () { var t = $('[data-gsb-tpl]', sec); return t ? t.getAttribute('data-gsb-tpl') : ''; }())

			});

		});

		window.GSB_PAGE_AREAS = areas;
		var selTpl = S.sel && S.sel.closest ? S.sel.closest('[data-gsb-tpl]') : null;
		window.GSB_PAGE_SELECTED = S.sel ? { tpl: selTpl ? selTpl.getAttribute('data-gsb-tpl') : '', name: nameOf(S.sel) } : null;
		// 2026-12-07 (library round 4): the chat bar sends this page and the selected library block with each message,
		// so "make this boxed" reaches library_configure. The Design Studio sets its own context; it is left alone.
		if (!window.gsChatPageContext || window.gsChatPageContext.gsb) {
			var tplAll = S.root && S.root.querySelectorAll ? [].slice.call(S.root.querySelectorAll('[data-gsb-tpl]')) : [];
			window.gsChatPageContext = { gsb: 1, post_id: C.postId || 0, post_type: C.postType || 'page', title: C.title || '', block: selTpl ? { tpl: selTpl.getAttribute('data-gsb-tpl'), index: tplAll.indexOf(selTpl), name: nameOf(S.sel) } : null };
		}

		window.GSB_BUILDER_API = {

			getAreas: function () { return window.GSB_PAGE_AREAS || []; },

			insertTemplate: function (slug) { return window.GSB_LIB ? window.GSB_LIB.insert(slug) : Promise.reject(new Error('The library is not loaded.')); },
			insertPattern: function (idOrHtml, label) {

				var pat = PATTERNS.find(function (p) { return p.id === idOrHtml; });

				insertSmart({ html: pat ? pat.html : idOrHtml, label: label || (pat && pat.name) || 'Section', role: 'section' });

			},

			updateShortcode: function (index, newShortcode) {

				var secs = allSections();

				var sec = secs[index];

				if (!sec) return false;

				var src = $('.gsb-live-src', sec);

				if (!src) return false;

				src.textContent = newShortcode;

				changed();

				refreshLive(src.closest('.gsb-live'));

				return true;

			},

			selectArea: function (index) {

				var secs = allSections();

				if (secs[index]) { select(secs[index], { force: true }); return true; }

				return false;

			}

		};

		try {

			window.dispatchEvent(new CustomEvent('aipa:page-regions', { detail: areas }));

		} catch (e) {}

	}

	function commit() {

		if (!S.root) return;

		S.roleCache = new WeakMap();

		if (pushHist()) {

			S.dirty = true;

			syncContent();

		}

		refreshTop();

		renderLayers();

		drawOverlay();

		watchAnimations();
		pxSync();

		runMotion();

		// Not while a field in the motion panel is in use (it would be rebuilt under the pointer); it refreshes itself.

		var moBox = S.motion ? $('.gsb-motion', app) : null;

		if (moBox && !(document.activeElement && moBox.contains(document.activeElement))) renderMotion();

	}



	function serialize() {

		devFlush();
		var clone = S.root.cloneNode(true);
		devCollapse(clone);
		$$('.gsb-pxh', clone).forEach(function (e) { e.classList.remove('gsb-pxh', 'gsb-pxh-pos'); });

		$$('[contenteditable]', clone).forEach(function (e) { e.removeAttribute('contenteditable'); e.removeAttribute('spellcheck'); });

		$$('.gsb-uploading, .gsb-live-preview, [data-gsb-runtime]', clone).forEach(function (e) { e.remove(); });

		$$('video[data-gsb-orig-src]', clone).forEach(function (v) { v.setAttribute('src', v.getAttribute('data-gsb-orig-src')); v.removeAttribute('data-gsb-orig-src'); });

		$$('[style*="--gsbr-"]', clone).forEach(function (e) { ['--gsbr-t', '--gsbr-o', '--gsbr-f'].forEach(function (pp) { e.style.removeProperty(pp); }); });

		$$('.gsb-dragging,.gsb-play,.gsb-is-in,.gsb-is-out,.gsb-reveal,.gsb-reveal-tf,.gsb-reveal-clip,.gsb-unfix,.gsb-pe,.gsb-reveal-fx', clone).forEach(function (e) { e.classList.remove('gsb-dragging', 'gsb-play', 'gsb-is-in', 'gsb-is-out', 'gsb-reveal', 'gsb-reveal-tf', 'gsb-reveal-clip', 'gsb-unfix', 'gsb-pe', 'gsb-reveal-fx'); });

		// Panels opened only for editing (tabs / accordions, see showPanel) are saved as the page had them.

		$$('[data-gsb-was-hidden]', clone).forEach(function (e) { e.setAttribute('hidden', ''); e.removeAttribute('data-gsb-was-hidden'); });

		$$('[data-gsb-was-exp]', clone).forEach(function (e) { var v = e.getAttribute('data-gsb-was-exp'); if (v) e.setAttribute('aria-expanded', v); else e.removeAttribute('aria-expanded'); e.removeAttribute('data-gsb-was-exp'); });

		$$('[class=""]', clone).forEach(function (e) { e.removeAttribute('class'); });

		$$('[style=""]', clone).forEach(function (e) { e.removeAttribute('style'); });

		var parts = [], buf = '';

		function flush() {

			var t = buf.trim();

			if (t) parts.push('<!-- wp:html -->\n' + restoreScripts(t) + '\n<!-- /wp:html -->');

			buf = '';

		}

		Array.prototype.slice.call(clone.childNodes).forEach(function (n) {

			if (n.nodeType === 1 && n.getAttribute('data-gsb') === 'block' && n.hasAttribute('data-gsb-raw')) {

				flush();

				parts.push(b64dec(n.getAttribute('data-gsb-raw')).trim());

				return;

			}

			if (n.nodeType === 1) buf += n.outerHTML + '\n';

			else if (n.nodeType === 3) { if (n.textContent.trim()) buf += n.textContent; }

			else if (n.nodeType === 8) buf += '<!--' + n.data + '-->\n';

		});

		flush();

		return parts.join('\n\n');

	}

	function restoreScripts(html) {

		html = html.replace(/<!--gsb-shell:([A-Za-z0-9+\/=]+)-->/g, function (m, b) { return b64dec(b); });
		// Editor-only: the parallax layer and the desktop-value memo never leave the canvas.
		html = stripPx(html).replace(/\sdata-gsb-dbase="[^"]*"/g, '').replace(/ ?\bgsb-pxh(?:-pos)?\b/g, '');

		// Hero widgets (Integration Hub dot field, AI Web Builder crowd) flag their root as started and size their canvas

		// while they run in the canvas. Saved, the flag makes the live page skip the hero, so the animation never starts.

		html = html.replace(/\s+data-(?:hx|rch)-init="[^"]*"/g, '');

		// The theme's header script can move the shop cart button into the first <header> it finds, and in the canvas

		// that can be a <header> inside the page. Saved, the page got a second #gs-mini-cart-btn (one more per save).

		html = html.replace(/<a\b[^>]*\bid="gs-mini-cart-btn"[^>]*>[\s\S]*?<\/a>/g, '');

		// A copied widget carries its look in a <style data-gsb-css> block; duplicating or pasting it twice left the same

		// block (sometimes 100 KB+) once per copy. The first copy is enough: the rules are page-wide.

		var gsbCssSeen = {};

		html = html.replace(/<style\b[^>]*\bdata-gsb-css\b[^>]*>([\s\S]*?)<\/style>/g, function (m, body) { if (gsbCssSeen[body]) return ''; gsbCssSeen[body] = 1; return m; });

		html = html.replace(/<canvas\b[^>]*>/g, function (t) { return /hx-hero__canvas|hxCanvasPattern|class="fx"/.test(t) ? t.replace(/\s+(?:width|height)="\d*"/g, '') : t; });

		return html.replace(/<script type="text\/gsb-inert" data-gsb-attrs="([^"]*)">/g, function (m, a) { return '<script' + b64dec(a) + '>'; });

	}

	function syncContent() {

		if (!S.dirty) return;

		ta.value = serialize();

		try { ta.dispatchEvent(new Event('input', { bubbles: true })); ta.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) { /* old browsers */ }

	}



	/* =========================================================================================

	 * Shell

	 * ======================================================================================= */

	var TL = C.typeLabel || 'Page';

	var titlePh = isProduct ? 'Product name' : 'Add title';

	function buildShell() {

		app.removeAttribute('aria-busy');

		app.innerHTML =

			'<header class="gsb-top">' +

				'<a class="gsb-sq gsb-back" href="' + esc(C.listUrl) + '" title="' + esc(C.backLabel || 'Back to ' + TL + 's') + '" aria-label="' + esc(C.backLabel || 'Back to ' + TL + 's') + '">' + ic('back') + '</a>' +

				'<button type="button" class="gsb-sq" data-act="undo" title="Undo (Ctrl+Z)">' + ic('undo') + '</button>' +

				'<button type="button" class="gsb-sq" data-act="redo" title="Redo (Ctrl+Shift+Z)">' + ic('redo') + '</button>' +

				'<div class="gsb-top-mid">' +

					'<div class="gsb-seg" role="group" aria-label="Mode"><button type="button" data-act="mode-edit" aria-pressed="true">Backend</button><button type="button" data-act="mode-front" aria-pressed="false">Frontend</button></div>' + (C.storeViews && C.storeViews.length ? '<label class="gsb-viewer" title="The demo data this store page is shown with while you edit it (only in the editor)"><span>Store view</span><select data-gsb-storeview aria-label="Store view">' + C.storeViews.map(function (g) { return '<option value="' + esc(g[0]) + '"' + (g[0] === C.storeView ? ' selected' : '') + '>' + esc(g[1]) + '</option>'; }).join('') + '</select></label>' : '') + (C.exampleGroups && C.exampleGroups.length ? '<label class="gsb-viewer" title="The group this page is shown with while you edit it"><span>Group</span><select data-gsb-exgroup aria-label="Example group">' + C.exampleGroups.map(function (g) { return '<option value="' + g[0] + '"' + (g[0] === C.exampleGroup ? ' selected' : '') + '>' + esc(g[1]) + '</option>'; }).join('') + '</select></label>' : '') +

					'<button type="button" class="gsb-titlebtn" data-act="page" aria-haspopup="dialog" title="' + esc(TL) + ' details"><span class="gsb-t-title"></span><span class="dot">·</span><b>' + esc(TL) + '</b>' + ic('chev', 'sm') + '</button>' +

				'</div>' +

				'<div class="gsb-top-right">' +



					'<span class="gsb-state"></span>' +

					(C.viewers && C.viewers.length > 1 ? '<label class="gsb-sq gsb-viewer-eye" title="View as: ' + esc(C.viewers[0].label) + ' (opens the Frontend preview)">' + ic('eye') + '<select data-gsb-viewer aria-label="View as">' + C.viewers.map(function (v) { return '<option value="' + esc(v.key) + '">' + esc(v.label) + '</option>'; }).join('') + '</select></label>' : '') +
					'<button type="button" class="gsb-sq gsb-guides-btn is-on" data-act="guides" title="Alignment guides: centre lines, spacing and lined-up edges for the selected item" aria-pressed="true">' + ic('grid') + '</button>' +

					'<button type="button" class="gsb-sq gsb-dev" data-act="device" title="Device">' + ic('desktop') + '</button>' +

					'<button type="button" class="gsb-sq" data-act="palette" title="Search (' + (isMac() ? '⌘' : 'Ctrl') + '+K)">' + ic('search') + '</button>' +

					'<button type="button" class="gsb-pill" data-act="save-draft">Save draft</button>' +

					'<button type="button" class="gsb-pill is-accent" data-act="publish">Publish</button>' +

					'<button type="button" class="gsb-sq" data-act="more" title="More">' + ic('dots') + '</button>' +
					'<button type="button" class="gsb-sq" data-act="layers" title="Layers">' + ic('layers') + '</button>' +

				'</div>' +

			'</header>' +

			'<nav class="gsb-rail" aria-label="Insert and Layers">' +

				'<button type="button" class="gsb-rail-btn gsb-rail-lib" data-ltab="library" aria-label="Library">' + ic('spark') + '<span class="gsb-rail-flyout">Library</span></button>' +

				'<button type="button" class="gsb-rail-btn" data-ltab="patterns" aria-label="Layouts">' + ic('section') + '<span class="gsb-rail-flyout">Layouts</span></button>' +

				railEntries().map(function (g) {
					var icn = g[0] === 'App' ? 'globe' : catIcon(g[0]);
					return '<button type="button" class="gsb-rail-btn" data-ltab="blocks" data-bcat="' + esc(g[0]) + '" aria-label="' + esc(g[0]) + '">' + ic(icn) + '<span class="gsb-rail-flyout">' + esc(g[0]) + '</span></button>';
				}).join('') +

			'</nav>' +

			'<aside class="gsb-left" aria-label="Library">' +

				'<div class="gsb-left-shell">' +

					'<div class="gsb-left-sub" aria-label="Filter menu"></div>' +

					'<div class="gsb-left-main">' +

						'<div class="gsb-left-head">' +

							'<div class="gsb-tabs" role="tablist">' +

								'<button type="button" role="tab" data-ltab="blocks">Blocks</button>' +

							'</div>' +

							'<button type="button" class="gsb-x" data-act="close-left" title="Close (Esc)">' + ic('x') + '</button>' +

						'</div>' +

						'<div class="gsb-left-body"></div>' +

					'</div>' +

				'</div>' +

			'</aside>' +

			'<section class="gsb-main">' +

				'<div class="gsb-scroll">' +

					'<div class="gsb-notices"></div>' +

					'<div class="gsb-stage"><div class="gsb-holder"><iframe class="gsb-frame" name="gsb-canvas-' + C.postId + '" title="Page canvas" scrolling="no"></iframe><div class="gsb-ov"></div><div class="gsb-loading">Loading the canvas…</div></div></div>' +

					'<div class="gsb-addsec"><button type="button" data-act="add-section" title="Add a section">' + ic('plus') + '<span>Add section</span></button></div>' +

					'<div class="gsb-metaboxes"></div>' +

				'</div>' +

				'<div class="gsb-motion" hidden></div>' +

				'<div class="gsb-bottom"><div class="gsb-bottom-bar"><span class="lbl">' + ic('gauge') + 'Speed &amp; SEO</span><span class="gsb-bottom-chips"></span><button type="button" class="tog" title="Open or close">' + ic('chev') + '</button></div><div class="gsb-bottom-body"></div></div>' +

			'</section>' +

			'<div class="gsb-pagepanel" role="dialog" aria-label="' + esc(TL) + ' details"><div class="gsb-right-body"></div></div>';

		app.setAttribute('data-dev', S.dev);

		if (C.embed) { var bk = $('.gsb-back', app); if (bk) bk.remove(); }

	}



	/* =========================================================================================

	 * WordPress classic screen: meta boxes, notices, title, publish controls

	 * ======================================================================================= */

	var WPX = { side: [], main: [], hold: null, seo: null };

	// postcustom (Custom Fields: raw meta rows) is not shown (owner 2026-11-26).

	var REPLACED = ['submitdiv', 'postimagediv', 'slugdiv', 'authordiv', 'pageparentdiv', 'commentstatusdiv', 'commentsdiv', 'trackbacksdiv', 'revisionsdiv', 'formatdiv', 'postcustom'];

	function adoptWordPress() {

		WPX.hold = document.createElement('div');

		WPX.hold.hidden = true;

		WPX.hold.className = 'gsb-hold';

		app.appendChild(WPX.hold);

		$$('#poststuff .postbox').forEach(function (box) {

			// Only real metaboxes: WooCommerce's attribute and variation rows also carry .postbox (owner 2026-11-26: an

			// attribute row was pulled out of Product data into its own untitled card).

			if (box.parentElement && box.parentElement.closest('.postbox')) return;

			var id = box.id;

			var title = (($('.hndle', box) || $('h2', box) || {}).textContent || id).trim();

			box.classList.remove('closed');

			if (id === 'bm-editor-panel') { WPX.seo = box; return; }

			if (REPLACED.indexOf(id) > -1 || box.classList.contains('hide-if-js')) { WPX.hold.appendChild(box); return; }

			var ctx = box.closest('#side-sortables') ? 'side' : 'main';

			box.style.display = '';

			(ctx === 'side' ? WPX.side : WPX.main).push({ id: id, title: title, box: box });

		});

		// Publish controls stay in the form (hidden), our buttons click them.

		var sub = $('#submitdiv');

		WPX.sub = sub;

		if (sub && sub.parentNode !== WPX.hold) WPX.hold.appendChild(sub);

	}

	// WordPress may store "&" in titles as &amp;: show the character, not the code.

	function wpTitle() { var t = $('#title'); if (!t) return ''; var d = document.createElement('textarea'); d.innerHTML = t.value; return d.value; }

	function statusInfo() {

		var st = ($('#original_post_status') || {}).value || C.status;

		var disp = ($('#post-status-display') || {}).textContent || st;

		return { status: st, label: (disp || '').trim(), published: st === 'publish' || st === 'future' || st === 'private' };

	}



	function renderMetaboxes() {

		var wrap = $('.gsb-metaboxes', app);

		wrap.innerHTML = '';

		WPX.main.forEach(function (m) {

			var card = document.createElement('div');

			card.className = 'gsb-card-box';

			var label = m.id === 'woocommerce-product-data' ? 'Product data' : m.id === 'postexcerpt' ? (isProduct ? 'Short description <small>Shown next to the price and in product cards.</small>' : 'Excerpt') : esc(m.title);

			card.innerHTML = '<h3>' + label + '</h3>';

			card.appendChild(m.box);

			wrap.appendChild(card);

		});

		wrap.hidden = !WPX.main.length;

		if (WPX.seo) {

			$('.gsb-bottom-body', app).appendChild(WPX.seo);

			WPX.seo.style.display = '';

			seoChips();

			new MutationObserver(debounce(seoChips, 400)).observe(WPX.seo, { childList: true, subtree: true, characterData: true });

		} else {

			$('.gsb-bottom', app).hidden = true;

		}

	}

	function seoChips() {

		var box = WPX.seo, chips = [];

		var num = function (el) { var m = el && (el.textContent || '').match(/\d{1,3}/); return m ? +m[0] : null; };

		var seo = $('.bm-ep-card[data-tab="seo"]', box);

		if (seo) {

			var score = num($('svg', seo) || seo);

			var todo = ((($('.bm-ep-card-sub', seo) || {}).textContent || '').match(/(\d+) things? to improve/) || [])[1];

			if (score != null) chips.push('<span class="gsb-chip ' + (score < 70 ? 'bad' : '') + '">SEO ' + score + (todo ? ' · ' + todo + ' to fix' : '') + '</span>');

		}

		var mob = $('.bm-ep-card[data-strategy="mobile"]', box);

		var mobSub = mob ? ($('.bm-ep-card-sub', mob) || {}).textContent || '' : '';

		if (/publish/i.test(mobSub)) chips.push('<span class="note">Speed measured after publishing</span>');

		else if (mob && num($('svg', mob)) != null) chips.push('<span class="gsb-chip">Mobile speed ' + num($('svg', mob)) + '</span>');

		var on = $$('.bm-ep-chip.is-on', box).map(function (c) { return c.textContent.trim(); });

		var cache = on.filter(function (t) { return /cache on/i.test(t); })[0];

		var fixes = on.filter(function (t) { return /speed fix/i.test(t); })[0];

		if (cache) chips.push('<span class="gsb-chip ok">Cache on' + (fixes ? ' · ' + esc(fixes.replace(/ on$/, '')) : '') + '</span>');

		$('.gsb-bottom-chips', app).innerHTML = chips.join(' ') || '<span class="note">Open for search and speed checks</span>';

	}



	function renderNotices() {

		var box = $('.gsb-notices', app);

		box.innerHTML = '';

		// Browser backup (wp-autosave) — WordPress shows #local-storage-notice when it differs.

		var ls = $('#local-storage-notice');

		if (ls && ls.style.display !== 'none' && !ls.classList.contains('hidden') && ls.offsetParent !== null) {

			addNotice('There’s a newer backup of this ' + TL.toLowerCase() + ' from your last session.', 'Restore backup', function () {

				var a = $('.restore-backup', ls);

				if (a) a.click();

				setTimeout(function () { loadCanvas(ta.value); S.dirty = true; renderRight(); refreshTop(); }, 120);

			});

		}

		$$('#wpbody-content .wrap > .notice, #wpbody-content .wrap > .updated, #wpbody-content .wrap > .error, #post > .notice').forEach(function (n) {

			if (n.id === 'local-storage-notice' || n.id === 'lost-connection-notice' || n.closest('.gsb-app')) return;

			if (n.classList.contains('hidden') || n.classList.contains('hide-if-js') || getComputedStyle(n).display === 'none') return;

			var text = (n.textContent || '').trim().replace(/\s+/g, ' ');

			if (!text) return;

			n.style.display = 'none';

			if (/updated\.|published\.|saved\.|scheduled|submitted/i.test(text) && n.id === 'message') { toast(text.replace(/View .*$/, '').trim()); return; }

			var link = $('a', n);

			addNotice(text.replace(link ? link.textContent : '', '').trim(), link ? link.textContent.trim() : '', link ? function () { link.click(); } : null, 'is-info');

		});

	}

	function addNotice(text, actLabel, act, cls) {

		var n = document.createElement('div');

		n.className = 'gsb-notice ' + (cls || '');

		n.innerHTML = ic('refresh') + '<span class="grow"></span>' + (actLabel ? '<button type="button" class="act"></button>' : '') + '<button type="button" class="cls" title="Dismiss">' + ic('x') + '</button>';

		$('.grow', n).textContent = text;

		if (actLabel) { $('.act', n).textContent = actLabel; $('.act', n).addEventListener('click', function () { if (act) act(); n.remove(); }); }

		$('.cls', n).addEventListener('click', function () { n.remove(); });

		$('.gsb-notices', app).appendChild(n);

		return n;

	}



	function refreshTop() {

		var st = statusInfo();

		$('[data-act="undo"]', app).disabled = S.hi <= 0;

		$('[data-act="redo"]', app).disabled = S.hi >= S.hist.length - 1;

		$('[data-act="publish"]', app).textContent = C.mode === 'template' || C.mode === 'term' ? 'Save' : st.published ? 'Update' : ($('#publish') && /schedule/i.test($('#publish').value) ? 'Schedule' : 'Publish');

		var sd = $('[data-act="save-draft"]', app);

		sd.hidden = !$('#save-post');

		var t = wpTitle().trim();

		$('.gsb-t-title', app).textContent = t || 'Untitled';

		var s = $('.gsb-state', app);

		s.classList.toggle('is-dirty', S.dirty);

		s.textContent = (C.mode === 'template' || C.mode === 'term' ? TL : (st.label || st.status)) + ' · ' + (S.dirty ? 'unsaved changes' : (C.modifiedGmt ? 'edited ' + ago(C.modifiedGmt) : C.mode === 'term' ? 'saved' : 'from the theme'));

		$('[data-act="mode-edit"]', app).setAttribute('aria-pressed', S.mode === 'edit');

		$('[data-act="mode-front"]', app).setAttribute('aria-pressed', S.mode === 'front');

		$('[data-act="device"]', app).innerHTML = ic(S.dev === 'm' ? 'phone' : S.dev === 't' ? 'tablet' : 'desktop');

		var plus = $('[data-act="toggle-left"]', app);

		if (plus) plus.innerHTML = ic(S.left ? 'x' : 'plus');

		$$('.gsb-rail-btn', app).forEach(function (b) {

			var ltab = b.getAttribute('data-ltab');
			var bcat = b.getAttribute('data-bcat');
			var isActive = S.left && ltab === S.leftTab && (!bcat || bcat === blockSet);
			b.setAttribute('aria-pressed', isActive ? 'true' : 'false');

		});

	}

	function ago(gmt) {

		if (!gmt || /^0000/.test(gmt)) return 'just now';

		var d = (Date.now() - new Date(gmt.replace(' ', 'T') + 'Z').getTime()) / 60000;

		if (d < 1) return 'just now';

		if (d < 60) return Math.round(d) + ' min ago';

		if (d < 1440) return Math.round(d / 60) + ' h ago';

		return Math.round(d / 1440) + ' d ago';

	}



	/* =========================================================================================

	 * Canvas loading

	 * ======================================================================================= */

	var postForm = null;

	function canvasPost(target, content, mode) {

		if (!postForm) {

			postForm = document.createElement('form');

			postForm.method = 'post';

			postForm.style.display = 'none';

			postForm.innerHTML = '<input type="hidden" name="gsb_content"><input type="hidden" name="gsb_mode"><input type="hidden" name="_gsbn"><input type="hidden" name="gsb_canvas"><input type="hidden" name="gsb_view"><input type="hidden" name="gsb_tpl">';

			document.body.appendChild(postForm);

		}

		postForm.action = C.canvasUrl;

		postForm.target = target;

		postForm.elements.gsb_content.value = content;

		postForm.elements.gsb_mode.value = mode;
		postForm.elements.gsb_view.value = mode === 'front' ? (S.viewer || '') : '';
		postForm.elements.gsb_tpl.value = C.templateId || '';

		postForm.elements._gsbn.value = C.canvasNonce;

		postForm.elements.gsb_canvas.value = C.canvasId || C.postId;

		postForm.submit();

	}

	function loadCanvas(content, keep) {

		var keepScroll = keep ? scroller().scrollTop : 0;

		var keepSel = keep && S.sel ? pathOf(S.sel) : null;

		S.ready = false;

		$('.gsb-loading', app).hidden = false;

		S.frame.onload = function () {

			S.doc = S.frame.contentDocument;

			S.win = S.frame.contentWindow;

			S.root = S.doc && S.doc.getElementById('gsb-root');

			if (!S.root) { $('.gsb-loading', app).textContent = 'The canvas could not load. Reload the page to try again.'; return; }

			S.roleCache = new WeakMap();

			fontMap = null;

			S.selSync = false;

			S.sel = keepSel ? fromPath(keepSel) : null;

			S.hover = null;

			S.editing = null;

			wireCanvas();

			liveifyShortcodes();

			upgradeLiveShortcodes();

			var splitN = autoSplitLive() + ensureLive();

			markButtons(S.root);

			$$('.gsb-live', S.root).forEach(function (el) { var pv = $('.gsb-live-preview', el); if (!pv || $('.gsb-block-ph', pv)) refreshLive(el); });

			if (splitN) setTimeout(function () { changed(); toast('The dashboard is now separate blocks - heading, tabs and each section - each with its own settings. Save to keep it.'); }, 400);

			autoEditableLive();

			revealHidden();

			setTimeout(runMotion, 50);

			if (animIO) { animIO.disconnect(); animIO = null; }

			animSeen = new WeakMap();

			setTimeout(watchAnimations, 300);

			devTrackStart();
			setTimeout(pxSync, 60);
			if (!keep) { S.hist = []; S.hi = -1; }

			pushHist();

			S.ready = true;

			$('.gsb-loading', app).hidden = true;

			fitFrame();

			if (keepScroll) { scroller().scrollTop = keepScroll; syncScroll(); }

			refreshAll();

			try { var saved = JSON.parse(sessionStorage.getItem('gsb-view-' + C.postId) || 'null'); if (saved && !keep) { scroller().scrollTop = saved.y || 0; syncScroll(); if (saved.sel) select(fromPath(saved.sel)); sessionStorage.removeItem('gsb-view-' + C.postId); } } catch (e) { /* none */ }

		};

		canvasPost(S.frame.name, content, 'edit');

	}

	/*

	 * The canvas renders at the real device width (desktop 1280 px or wider, tablet 834, phone 390)

	 * and is scaled down to fit, so the site's own breakpoints are the ones you see.

	 */

	var DEV_W = { d: 1280, t: 834, m: 390 };

	function scroller() { return $('.gsb-scroll', app); }

	function stageTop() { return $('.gsb-stage', app).offsetTop; }

	function canvasScrollY() { return Math.max(0, (scroller().scrollTop - stageTop()) / (S.scale || 1)); }

	function canvasScrollTo(y, smooth) { scroller().scrollTo({ top: Math.max(0, stageTop() + y * (S.scale || 1)), behavior: smooth ? 'smooth' : 'auto' }); }

	/* The canvas never scrolls itself: the workspace scrolls and the canvas page follows it. */

	function syncScroll() {

		if (!S.win || !S.doc || !S.doc.documentElement) return;

		var max = Math.max(0, S.doc.documentElement.scrollHeight - S.win.innerHeight);

		S.win.scrollTo(0, clamp(canvasScrollY(), 0, max));

	}

	/** Bottom of the last visible section or block (trailing wrapper padding/margins don't count). */

	function contentBottom() {

		var b = 0;

		(function walk(node) {

			Array.prototype.forEach.call(node.children, function (c) {

				if (isHost(c) && c !== S.root) { walk(c); return; }

				if (!role(c)) return;

				var r = c.getBoundingClientRect();

				if (r.height > 0) b = Math.max(b, r.bottom);

			});

		}(S.root));

		if (!b) b = S.root.getBoundingClientRect().top + 90;

		return Math.ceil(b + S.win.scrollY + 12);

	}

	function fitFrame() {

		if (!S.frame) return;

		var sc = scroller(), stage = $('.gsb-stage', app), holder = $('.gsb-holder', app);

		var avail = Math.max(300, sc.clientWidth);

		var W = S.dev === 'd' ? Math.max(DEV_W.d, avail) : DEV_W[S.dev];

		var s = Math.min(1, avail / W);

		S.scale = s;

		var viewH = sc.clientHeight;

		// Height of the content itself (the canvas document is never shorter than its frame, so measure the root).

		var docH = S.root && S.win ? contentBottom() : viewH / s;

		var holderH = Math.max(90, Math.min(viewH, docH * s));

		stage.style.width = Math.round(W * s) + 'px';

		stage.style.height = Math.round(Math.max(holderH, docH * s)) + 'px';

		holder.style.height = Math.round(holderH) + 'px';

		[S.frame, FRONT].forEach(function (f) {

			if (!f) return;

			f.style.width = W + 'px';

			f.style.height = Math.round(holderH / s) + 'px';

			f.style.transformOrigin = '0 0';

			f.style.transform = s < 0.999 ? 'scale(' + s + ')' : '';

		});

		syncScroll();

	}

	function relayout() { fitFrame(); drawOverlay(); }



	/* =========================================================================================

	 * Canvas: events, overlay, selection

	 * ======================================================================================= */

	function frameOffset() { return { x: S.frame.offsetLeft, y: S.frame.offsetTop }; }

	function rectIn(el) {

		var r = el.getBoundingClientRect(), o = frameOffset(), k = S.scale || 1;

		return { x: r.left * k + o.x, y: r.top * k + o.y, w: r.width * k, h: r.height * k, l: r.left * k, t: r.top * k, r: r.right * k, b: r.bottom * k };

	}

	function toFrame(clientX, clientY) {

		var fr = S.frame.getBoundingClientRect();

		var k = S.scale || 1;

		return { x: (clientX - fr.left) / k, y: (clientY - fr.top) / k, inside: clientX >= fr.left && clientX <= fr.right && clientY >= fr.top && clientY <= fr.bottom };

	}





	function initHeroWidgets(d) {

		if (!d) return;

		try {

			var aiwbCode = '(function(){ function initRch(root){ if(!root||root.dataset.rchInit)return; var crowd=root.querySelector(\'.crowd\'),fx=root.querySelector(\'.fx\'),btile=root.querySelector(\'.btile\'); var cbox=root.querySelector(\'.cbox\'),clab=root.querySelector(\'.cbox .lab\'),ctxt=root.querySelector(\'.cbox .txt\'); if(!crowd||!fx||!btile||!cbox)return; root.dataset.rchInit=\'1\'; var doc=root.ownerDocument,win=doc.defaultView||window; var frozen=win.matchMedia&&win.matchMedia(\'(prefers-reduced-motion:reduce)\').matches; var ASSET=function(id){return\'https://wbarljqnwyapytycfglm.supabase.co/storage/v1/object/public/canvas_assets/c5b084d7-d978-4942-8775-19c92226e9c1/\'+id+\'.svg\';}; var PEEPS=["381d6479-f5b5-49ca-82f3-474c87c62996","9df39fca-20db-4273-bf7e-488d04a13321","3c8ee64a-67b3-4a2c-84d5-c665c725e7c5","3ccafa92-f479-4885-a6fb-0af92993b7f6","735686b6-9bd5-4ab1-9fe6-59c50b5e2eb0","3f775475-8920-4f55-b7c1-16bf192a0b1f","b56ceaf5-7fb3-40a2-bb1a-d41c547c71ca","4bd0452d-b321-4488-b57a-0c52dc73ceb1","5d3553c5-a46f-4238-bcb5-02ff60b0f907","6669baf9-e6d8-476b-abd4-e3d52517aee8","2a2fffcb-9e4e-4610-a2ec-c2c334e29001","742a5c0b-c77f-4ab3-96eb-dbca387f5ff8","da0b3073-d6fd-46d2-a1f6-747fbfedf2b1","d9738cd5-9685-47c4-9eab-e004c4d83776","706557e0-8408-4b07-bcab-2968cf4c493e","45a054f3-181d-4746-983d-12be5078e2f0","38ab3806-883c-4868-9198-a1db96941d06","6a165ed6-e6e5-4695-9aff-bd2cd51c4b1e","c5d7e55b-3899-4297-8632-a5f6a186ac05","25b3470e-e046-42f5-9b36-591d37e72d28"].map(ASSET); var DATA=[ {tag:"Prompt",tc:"caution",signal:"SaaS founder needs a launch page today",lab:"AI \\u00b7 Layout",line:"Generating hero, pricing & waitlist \\u2014",rtag:"Published",rc:"route",reply:"Live on custom domain in 42 seconds!"}, {tag:"Redesign",tc:"route",signal:"Agency client wants a modern portfolio",lab:"AI \\u00b7 Theme",line:"Applying palette & kinetic typography \\u2014",rtag:"Approved",rc:"plain",reply:"Client signed off on the first draft"}, {tag:"Store",tc:"caution",signal:"Boutique brand launching 12 products",lab:"AI \\u00b7 Copy",line:"Writing product pages & checkout flow",rtag:"Orders",rc:"caution",reply:"First 3 orders came in within an hour"}, {tag:"Landing",tc:"caution",signal:"Startup prepping for Product Hunt",lab:"Step 1 \\u00b7 Build",line:"Interactive demo & waitlist ready",rtag:"Shipped",rc:"route",reply:"Ready for launch tomorrow morning!"} ]; var seed=(Math.random()*1e9)|0; function rnd(){seed=(seed+0x6d2b79f5)|0;var t=Math.imul(seed^(seed>>>15),1|seed);t=(t+Math.imul(t^(t>>>7),61|t))^t;return((t^(t>>>14))>>>0)/4294967296;} function ease(k){return k<0.5?4*k*k*k:1-Math.pow(-2*k+2,3)/2;} function wa(el,kf,opts){return el.animate?el.animate(kf,Object.assign({fill:\'forwards\'},opts)):null;} var g=fx.getContext(\'2d\'),dpr=Math.min(win.devicePixelRatio||1,2); var W=root.clientWidth||1200,H=root.clientHeight||860; function size(){W=root.clientWidth||1200;H=root.clientHeight||860;fx.width=W*dpr;fx.height=H*dpr;g.setTransform(dpr,0,0,dpr,0,0);} size(); if(win.ResizeObserver)new win.ResizeObserver(size).observe(root); function readAc(){ var v=win.getComputedStyle(root).getPropertyValue(\'--rch-accent\').trim()||\'#b608c9\'; g.fillStyle=\'#b608c9\';g.fillStyle=v;var s=g.fillStyle; if(s[0]===\'#\')return[parseInt(s.slice(1,3),16),parseInt(s.slice(3,5),16),parseInt(s.slice(5,7),16)].join(\',\'); var m=s.match(/[\\d.]+/g);return m?m.slice(0,3).join(\',\'):\'182,8,201\'; } var AC=readAc(),COL=\'rgb(\'+AC+\')\',al=function(o){return\'rgba(\'+AC+\',\'+o+\')\';}; var BY=404,TOP=500,BH=360; var P=[]; function fade(p){return\'blur(\'+Math.max(0,(74-p.t)*0.045).toFixed(2)+\'px) contrast(\'+(0.36+0.3*p.depth).toFixed(2)+\') brightness(\'+(1/(0.68+0.15*p.depth)).toFixed(2)+\')\';} function place(p,anywhere){ p.t=31+rnd()*54;p.depth=(p.t-31)/54;p.w=146+(p.t-31.8)*2.62;p.h=p.w*1.35; p.dir=rnd()<0.5?1:-1;p.speed=108/(12+rnd()*26); p.x=anywhere?-4+rnd()*108:p.dir>0?-10:110; p.v=1;p.state=\'walk\';p.reached=false; p.ph=rnd()*6.283;p.f=1.5+p.speed*0.22;p.bob=0;p.px=(p.x/100)*W; p.el.className=\'pw\'; p.el.style.cssText=\'top:\'+p.t.toFixed(2)+\'%;width:\'+p.w.toFixed(1)+\'px;height:\'+p.h.toFixed(1)+\'px;z-index:\'+(p.t|0); p.img.src=PEEPS[(rnd()*PEEPS.length)|0];p.img.style.filter=fade(p);p.img.style.transform=\'scaleX(\'+p.dir+\')\'; } crowd.innerHTML=\'\'; for(var i=0;i<36;i++){ var el=doc.createElement(\'div\');el.setAttribute(\'data-gsb-runtime\',\'1\'); el.innerHTML=\'<div class="pe"><div class="hp"><img alt="" draggable="false" decoding="async"><i class="ok"><svg viewBox="0 0 24 24"><path fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5"/></svg></i></div></div>\'; crowd.appendChild(el); var p={el:el,pe:el.firstChild,hp:el.firstChild.firstChild,img:el.querySelector(\'img\')}; place(p,true);P.push(p); } function head(p){return[p.px,TOP+(BH*p.t)/100-p.h/2+p.h*0.3+p.bob];} var tipHost=root.querySelector(\'.rch-tips\')||root; var S=[0,1,2].map(function(){ var tip=doc.createElement(\'div\');tip.className=\'tip\';tip.setAttribute(\'data-gsb-runtime\',\'1\'); tip.innerHTML=\'<div class="cen"><div class="tbox"></div></div>\'; tipHost.appendChild(tip); return{tip:tip,box:tip.firstChild.firstChild,p:null,t0:0,st:0,d:null,ly:0,hx:0,ty:0}; }); var di=0,nextAt=1.0,comp=null,acTick=0; function pop(box,open){wa(box,open?[{transform:\'scale(0)\',opacity:0},{transform:\'scale(1.06)\',opacity:1,offset:0.68},{transform:\'scale(1)\',opacity:1}]:[{transform:\'scale(1)\',opacity:1},{transform:\'scale(0)\',opacity:0}],{duration:open?360:220,easing:open?\'cubic-bezier(0.22,1,0.36,1)\':\'ease-in\'});} function bump(s){wa(btile,[{transform:\'scale(1)\'},{transform:\'scale(\'+s+\')\',offset:0.35},{transform:\'scale(1)\'}],{duration:420,easing:\'cubic-bezier(0.22,1,0.36,1)\'});} function hop(p){wa(p.hp,[{transform:\'translateY(0)\'},{transform:\'translateY(-10px)\',offset:0.4},{transform:\'translateY(0)\'}],{duration:420,easing:\'cubic-bezier(0.22,1,0.36,1)\'});} function flip(s){s.box.className=\'tbox reply\';s.box.innerHTML=\'<span class="tg \'+s.d.rc+\'">\'+s.d.rtag+\'</span>\'+s.d.reply;wa(s.box,[{transform:\'scale(0.92)\',opacity:1},{transform:\'scale(1.05)\',opacity:1,offset:0.55},{transform:\'scale(1)\',opacity:1}],{duration:360,easing:\'cubic-bezier(0.22,1,0.36,1)\'});} function startReach(now){ var slot=S.find(function(s){return!s.p;});if(!slot){nextAt=now+0.5;return;} var cand=P.filter(function(p){return p.state===\'walk\'&&!p.reached&&p.x>12&&p.x<88&&p.t>38&&p.t<80&&!S.some(function(s){return s.p&&Math.abs(s.p.x-p.x)<16;});}); if(!cand.length){nextAt=now+0.4;return;} var p=cand[(rnd()*cand.length)|0],d=DATA[di++%DATA.length]; p.state=\'locked\';p.el.style.zIndex=92; slot.p=p;slot.t0=now;slot.st=0;slot.d=d;slot.ly=0;slot.box.style.opacity=\'0\';slot.box.style.transform=\'scale(0)\'; nextAt=now+2.8+rnd()*1.0; } function envelope(x,y,ang,sc){ g.save();g.translate(x,y);g.rotate(ang);g.scale(sc,sc); g.shadowColor=al(0.5);g.shadowBlur=12;g.fillStyle=\'#fff\';g.strokeStyle=COL;g.lineWidth=1.8; g.beginPath();if(g.roundRect)g.roundRect(-13,-9,26,18,3);else g.rect(-13,-9,26,18); g.fill();g.shadowBlur=0;g.stroke(); g.beginPath();g.moveTo(-12,-7);g.lineTo(0,2);g.lineTo(12,-7);g.stroke(); g.restore(); } function drawReach(s,a,now,hx,hy){ var p=s.p,bx=W/2,by=BY,cy=Math.min(by,hy)-Math.min(180,Math.max(40,Math.hypot(hx-bx,hy-by)*0.32)); var B=function(u){var m=1-u;return[m*m*bx+2*m*u*(bx+hx)/2+u*u*hx,m*m*by+2*m*u*cy+u*u*hy];}; var seg=function(u0,u1,n){g.beginPath();for(var i=0;i<=n;i++){var q=B(u0+(u1-u0)*i/n);i?g.lineTo(q[0],q[1]):g.moveTo(q[0],q[1]);}g.stroke();}; g.strokeStyle=COL;g.fillStyle=COL;g.lineCap=\'round\'; if(a>=0.9&&a<1.5){var k=(a-0.9)/0.6,e=1-Math.pow(1-k,3),R=p.w*0.24;g.save();g.translate(hx,hy);g.rotate(-k*1.2);g.globalAlpha=0.9*k;g.lineWidth=2;g.setLineDash([R*0.5,R*0.285]);g.beginPath();g.arc(0,0,R*(2.2-1.2*e),0,6.2832);g.stroke();g.restore();} if(a<6.2){g.save();g.lineWidth=1.2;if(a<3.75){g.globalAlpha=0.55;g.setLineDash([3,6]);g.lineDashOffset=-now*24;seg(0,Math.min(1,a/0.6),28);}else{g.globalAlpha=0.35*Math.min(1,(6.2-a)/0.4);seg(0,1,28);}g.restore();} if(a>=2.9&&a<3.75){var u=ease((a-2.9)/0.85);g.save();g.shadowColor=al(0.8);g.shadowBlur=14;for(var i=0;i<14;i++){var u1=u-(0.46*i)/14,u0=u-(0.46*(i+1))/14;if(u1<=0)break;var f=1-i/14;g.globalAlpha=f*0.22;g.lineWidth=16*f;seg(Math.max(0,u0),u1,3);g.globalAlpha=f*0.95;g.lineWidth=6*f+1;seg(Math.max(0,u0),u1,3);}g.restore();var q=B(u),q2=B(Math.min(1,u+0.02)),dx=q2[0]-q[0];envelope(q[0],q[1],Math.atan2(q2[1]-q[1],Math.abs(dx)||1e-6)*(dx>=0?1:-1)*0.6,Math.min(1,(a-2.9)/0.15));} if(a>=3.75&&a<4.4){var kk=(a-3.75)/0.65,ee=1-Math.pow(1-kk,3);g.save();g.globalAlpha=1-kk;g.lineWidth=2.5;g.beginPath();g.arc(hx,hy,p.w*0.2+ee*p.w*0.32,0,6.2832);g.stroke();g.lineWidth=2;for(var i=0;i<10;i++){var an=(i/10)*6.2832+s.t0,r0=p.w*0.3+ee*p.w*0.22,r1=r0+12*(1-kk);g.beginPath();g.moveTo(hx+Math.cos(an)*r0,hy+Math.sin(an)*r0);g.lineTo(hx+Math.cos(an)*r1,hy+Math.sin(an)*r1);g.stroke();}g.restore();} if(a>=5.3&&a<6){var uu=1-ease((a-5.3)/0.7);g.save();for(var i=0;i<8;i++){var uu0=uu+(0.22*i)/8,uu1=uu+(0.22*(i+1))/8;if(uu0>=1)break;g.globalAlpha=(1-i/8)*0.7;g.lineWidth=3*(1-i/10);seg(uu0,Math.min(1,uu1),3);}var qq=B(uu);g.globalAlpha=1;g.shadowColor=al(0.8);g.shadowBlur=12;g.fillStyle=COL;g.beginPath();g.arc(qq[0],qq[1],6,0,6.2832);g.fill();g.shadowBlur=0;g.fillStyle=\'#fff\';g.beginPath();g.arc(qq[0],qq[1],2.4,0,6.2832);g.fill();g.restore();} } var mx=0,tmx=0; root.addEventListener(\'pointermove\',function(e){tmx=(e.clientX-root.getBoundingClientRect().left)/W-0.5;},{passive:true}); btile.style.transform=\'scale(1)\';crowd.style.opacity=\'1\'; var last=win.performance.now(),now=0; function loop(ms){ if(!root.isConnected)return; var dt=Math.min(0.25,Math.max(0,(ms-last)/1000));last=ms;now+=dt; if(++acTick%30===0){AC=readAc();COL=\'rgb(\'+AC+\')\';} mx+=(tmx-mx)*Math.min(1,dt*4); P.forEach(function(p){ var tv=p.state===\'walk\'?1:p.state===\'locked\'?0.45:0; p.v+=(tv-p.v)*Math.min(1,dt*5); p.x+=p.dir*p.speed*p.v*dt; if((p.x>111||p.x<-11)&&p.state===\'walk\')place(p,false); var s=Math.sin(now*Math.PI*p.f+p.ph); p.bob=-Math.abs(s)*(1.5+2.5*p.depth)*p.v; p.px=(p.x/100)*W-mx*p.depth*W*0.02; p.pe.style.transform=\'translate3d(\'+(p.px-p.w/2).toFixed(1)+\'px,\'+((-p.h/2+p.bob).toFixed(1))+\'px,0) rotate(\'+(s*0.7*p.v).toFixed(2)+\'deg)\'; }); if(now>=nextAt)startReach(now); g.clearRect(0,0,W,H); S.forEach(function(s){ if(!s.p)return; var a=now-s.t0,p=s.p,d=s.d; if(s.st<1&&a>=0.9){s.st=1;s.box.className=\'tbox\';s.box.innerHTML=\'<span class="tg \'+d.tc+\'">\'+d.tag+\'</span>\'+d.signal;pop(s.box,true);} if(s.st<2&&a>=1.8){s.st=2;comp={d:d,t0:now,n:-1};clab.textContent=d.lab;ctxt.textContent=\'\';pop(cbox,true);} if(s.st<3&&a>=2.9){s.st=3;if(comp&&comp.d===d){pop(cbox,false);comp=null;}bump(1.16);} if(s.st<4&&a>=3.75){s.st=4;p.state=\'read\';p.reached=true;p.img.style.filter=\'drop-shadow(0 0 14px \'+al(0.6)+\')\';hop(p);} if(s.st<5&&a>=4.45){s.st=5;flip(s);} if(s.st<6&&a>=6){s.st=6;bump(1.1);p.el.classList.add(\'done\');} if(s.st<7&&a>=6.7){s.st=7;pop(s.box,false);p.state=\'walk\';p.el.style.zIndex=p.t|0;p.img.style.transform=\'scaleX(\'+p.dir+\')\';p.img.style.filter=\'drop-shadow(0 0 8px \'+al(0.45)+\')\';} if(a>=7.1){s.p=null;return;} var hd=head(p);s.hx=hd[0];s.ty=hd[1]-p.h*0.21-14; var lift=0; S.forEach(function(o){if(o!==s&&o.p&&o.t0<s.t0&&Math.abs(o.hx-s.hx)<350&&Math.abs(o.ty-s.ty)<46)lift=-46;}); s.ly+=(lift-s.ly)*Math.min(1,dt*8); s.tip.style.transform=\'translate(\'+s.hx.toFixed(1)+\'px,\'+(s.ty+s.ly).toFixed(1)+\'px)\'; drawReach(s,a,now,s.hx,hd[1]); }); if(comp){var L=comp.d.line,n=Math.ceil(Math.min(1,(now-comp.t0)/0.8)*L.length);if(n!==comp.n){comp.n=n;ctxt.textContent=L.slice(0,n);}} if(!frozen)win.requestAnimationFrame(loop); } win.requestAnimationFrame(loop); } document.querySelectorAll(\'.rch-hero-bg\').forEach(initRch); })();';

			var ihCode = '(function(){ function initHx(root){ if(!root||root.dataset.hxInit)return; var c=root.querySelector(\'.hx-hero__canvas\')||root.querySelector(\'#hxCanvasPattern\')||(root.ownerDocument||document).getElementById(\'hxCanvasPattern\'); if(!c)return; var ctx=c.getContext(\'2d\'); if(!ctx)return; root.dataset.hxInit=\'1\'; var doc=root.ownerDocument,win=doc.defaultView||window; var calm=win.matchMedia&&win.matchMedia(\'(prefers-reduced-motion:reduce)\').matches; function parseRgb(v,fb){ ctx.fillStyle=\'#000\';ctx.fillStyle=v||fb;var s=ctx.fillStyle; if(s[0]===\'#\')return[parseInt(s.slice(1,3),16),parseInt(s.slice(3,5),16),parseInt(s.slice(5,7),16)]; var m=s.match(/[\\d.]+/g);return m?m.slice(0,3).map(Number):[224,107,255]; } var BASE,ACC,INK,RAMP,STEPS=32; function syncColors(){ var cs=win.getComputedStyle(root); BASE=parseRgb(cs.getPropertyValue(\'--hx-dot-base\').trim()||\'#b8bcc6\',\'#b8bcc6\'); ACC=parseRgb(cs.getPropertyValue(\'--hx-accent\').trim()||\'#E06BFF\',\'#E06BFF\'); INK=parseRgb(cs.getPropertyValue(\'--hx-fg\').trim()||\'#f0f4ff\',\'#f0f4ff\'); RAMP=[]; for(var i=0;i<=STEPS;i++)RAMP.push(\'rgb(\'+BASE.map(function(b,j){return Math.round(b+(ACC[j]-b)*i/STEPS);}).join(\',\')+\')\'); } syncColors(); var m={x:-9999,y:-9999,tx:-9999,ty:-9999,last:-Infinity},dots=[],w=0,h=0,dpr=1,pol=1,burst=null,before=0,pace=1,tick=0; function radius(){return 240*(w<640?0.6:1);} function share(r){return pace===1?r:1-Math.pow(1-r,pace);} function keep(v){return pace===1?v:Math.pow(v,pace);} function build(){ dpr=Math.min(win.devicePixelRatio||1,2); w=c.clientWidth||root.clientWidth||1200; h=c.clientHeight||root.clientHeight||480; c.width=w*dpr;c.height=h*dpr;ctx.setTransform(dpr,0,0,dpr,0,0); var s=Math.max(16,Math.sqrt(w*h/16000)),ox=(w%s)/2,oy=(h%s)/2; dots=[]; for(var y=oy;y<h;y+=s)for(var x=ox;x<w;x+=s)dots.push({bx:x,by:y,x:x,y:y,vx:0,vy:0,rnd:Math.random()}); } var held=new Set(); function loop(now){ if(!root.isConnected)return; if(++tick%40===0)syncColors(); pace=before?(now-before)/(1000/60):1;before=now; pace=Math.abs(pace-1)<0.2?1:Math.min(pace,3); var R=radius(),F=R*2.4,pull=1; var auto=!calm&&!held.size&&now-m.last>2500; if(auto){var t=now*0.0003;m.tx=w*0.62+Math.sin(t*1.9)*w*0.22;m.ty=h*0.4+Math.cos(t*1.3)*h*0.18;} if(m.x<-9000){m.x=m.tx;m.y=m.ty;} var es=share(auto?0.03:0.22);m.x+=(m.tx-m.x)*es;m.y+=(m.ty-m.y)*es; ctx.clearRect(0,0,w,h);ctx.lineCap=\'round\'; var ar=ACC[0],ag=ACC[1],ab=ACC[2],turn=calm?0:0.9,in9=keep(0.9),out88=keep(0.88); var rest=new Path2D(),tone=-1; for(var i=0;i<dots.length;i++){ var d=dots[i],dx=m.x-d.x,dy=m.y-d.y,dist=Math.hypot(dx,dy)||1,ux=dx/dist,uy=dy/dist,inf=0; if(dist<R){inf=1-dist/R;var r0=R*(0.12+d.rnd*0.42),fr=(dist-r0)*0.012*pull*(0.4+inf);d.vx+=(ux*fr-uy*turn*inf*pol*pull)*pace;d.vy+=(uy*fr+ux*turn*inf*pol*pull)*pace;} else if(dist<F){inf=1-dist/R;var f2=(1-dist/F)*0.008*pull;d.vx+=(ux*f2-uy*0.35*f2*pol)*pace;d.vy+=(uy*f2+ux*0.35*f2*pol)*pace;} d.vx+=(d.bx-d.x)*0.055*pace;d.vy+=(d.by-d.y)*0.055*pace; var damp=inf>0?in9:out88;d.vx*=damp;d.vy*=damp;d.x+=d.vx*pace;d.y+=d.vy*pace; var ax,ay,len; if(dist<R*1.4){ var ang=Math.atan2(dy,dx)+pol*inf*0.55; ax=Math.cos(ang);ay=Math.sin(ang);len=5+inf*11; }else{ax=1;ay=0;len=2.2;} var key=Math.round(Math.max(0,Math.min(1,inf*1.3))*STEPS); if(key===0){rest.moveTo(d.x-ax*len/2,d.y-ay*len/2);rest.lineTo(d.x+ax*len/2,d.y+ay*len/2);continue;} if(key!==tone){ctx.strokeStyle=RAMP[key];tone=key;} ctx.globalAlpha=0.28+inf*0.72;ctx.lineWidth=1.5+inf*1.1; ctx.beginPath();ctx.moveTo(d.x-ax*len/2,d.y-ay*len/2);ctx.lineTo(d.x+ax*len/2,d.y+ay*len/2);ctx.stroke(); } ctx.strokeStyle=RAMP[0];ctx.globalAlpha=0.26;ctx.lineWidth=1.4;ctx.stroke(rest);ctx.globalAlpha=1; if(burst){ var k=Math.min(1,Math.max(0,(now-burst.t)/700)); ctx.strokeStyle=\'rgba(\'+ar+\',\'+ag+\',\'+ab+\',\'+(1-k)*0.7+\')\';ctx.lineWidth=1.6; ctx.beginPath();ctx.arc(burst.x,burst.y,20+k*R*1.6,0,6.2832);ctx.stroke(); if(k>=1)burst=null; } ctx.fillStyle=\'rgb(\'+ar+\',\'+ag+\',\'+ab+\')\';ctx.beginPath();ctx.arc(m.x,m.y,4.5,0,6.2832);ctx.fill(); win.requestAnimationFrame(loop); } function place(e){var r=c.getBoundingClientRect(),x=e.clientX-r.left,y=e.clientY-r.top;return x<0||y<0||x>r.width||y>r.height?null:[x,y];} function flip(x,y){ pol*=-1;var R2=radius(); for(var i=0;i<dots.length;i++){var d=dots[i],dx=d.x-x,dy=d.y-y,dist=Math.hypot(dx,dy);if(dist<R2*1.5){var k=1-dist/(R2*1.5);d.vx+=(dx/(dist||1))*k*14;d.vy+=(dy/(dist||1))*k*14;}} burst={x:x,y:y,t:win.performance.now()}; } root.addEventListener(\'pointermove\',function(e){var at=place(e);if(!at)return;m.tx=at[0];m.ty=at[1];m.last=win.performance.now();},{passive:true}); root.addEventListener(\'pointerdown\',function(e){var at=place(e);if(!at)return;held.add(e.pointerId);flip(at[0],at[1]);},{passive:true}); root.addEventListener(\'pointerup\',function(e){held.delete(e.pointerId);},{passive:true}); if(win.ResizeObserver)new win.ResizeObserver(build).observe(root); win.addEventListener(\'resize\',build); build(); win.requestAnimationFrame(loop); } document.querySelectorAll(\'.hx-hero-bg\').forEach(initHx); })();';

			function injectScript(doc, code, attr) {
				var s = doc.createElement('script');
				s.setAttribute('data-gsb-runtime', '1');
				if (attr) s.setAttribute(attr, '1');
				s.textContent = code;
				(doc.body || doc.documentElement).appendChild(s);
			}
			if (d.querySelector('.rch-hero-bg:not([data-rch-init])')) {
				injectScript(d, aiwbCode, 'data-rch-injected');
			}
			if (d.querySelector('.hx-hero-bg:not([data-hx-init])')) {
				injectScript(d, ihCode, 'data-hx-injected');
			}
		} catch (err) { console.warn('initHeroWidgets', err); }

	}



	function wireCanvas() {

		var d = S.doc;

		initHeroWidgets(d);

		d.addEventListener('mousemove', function (e) {

			if (DRAG.on || RS.on) return;

			var t = pickTarget(e);

			if (t !== S.hover) { S.hover = t; drawOverlay(); }

		});

		d.addEventListener('mouseleave', function () { S.hover = null; drawOverlay(); });

		d.addEventListener('pointermove', function (e) {

			var sec = e.target && e.target.closest ? e.target.closest('.n3-hero-bg') : null;

			d.querySelectorAll('.n3-floor-wrap[data-spot="on"]').forEach(function (fw) {

				if (!sec || !sec.contains(fw)) fw.removeAttribute('data-spot');

			});

			if (!sec) return;

			var fw = sec.querySelector('.n3-floor-wrap');

			if (!fw) return;

			var sp = fw.querySelector('.n3-floor-spot'), lt = fw.querySelector('.n3-floor-lit');

			if (!sp || !lt) return;

			var r = sec.getBoundingClientRect();

			fw.setAttribute('data-spot', 'on');

			sp.style.transform = 'translate3d(' + (e.clientX - r.left - 220).toFixed(1) + 'px,' + (e.clientY - r.top - 220).toFixed(1) + 'px,0)';

			lt.style.transform = 'translate3d(' + (-e.clientX + r.left + 220).toFixed(1) + 'px,' + (-e.clientY + r.top + 220).toFixed(1) + 'px,0)';

		}, { passive: true });

		d.addEventListener('pointerdown', onCanvasDown, true);

		d.addEventListener('mousedown', function (e) { if (!(S.editing && S.editing.contains(e.target))) e.preventDefault(); }, true);

		d.addEventListener('click', function (e) {

			if (S.editing && S.editing.contains(e.target)) return;

			e.preventDefault();

		}, true);

		d.addEventListener('submit', function (e) { e.preventDefault(); }, true);

		d.addEventListener('dblclick', function (e) {

			var t = selectableFrom(e.target);

			if (!t) return;

			e.preventDefault();

			if (pickMedia(t)) return;

			// A live-data widget: double-click opens its settings (Live data: content, layout, sections, colours...).
			if (kind(t) === 'live') { select(t); openQuick(null); return; }

			if (role(t) === 'atomic') { editHtml(t); return; }

			if (role(t) === 'section' || role(t) === 'container') {

				var inner = deepestAt(e.clientX, e.clientY, t);

				if (inner && inner !== t) { select(inner); return; }

			}

			startEditing(textTarget(e.target, t), e);

		});

		d.addEventListener('contextmenu', function (e) {

			var t = pickTarget(e);

			if (S.editing && S.editing.contains(e.target)) return;

			e.preventDefault();

			if (t) select(t);

			var fr = S.frame.getBoundingClientRect();

			contextMenu(fr.left + e.clientX * (S.scale || 1), fr.top + e.clientY * (S.scale || 1));

		});

		d.addEventListener('keydown', onKey, true);

		d.addEventListener('paste', function (e) {

			if (!S.editing) {

				var html = (e.clipboardData || window.clipboardData).getData('text/plain');

				if (S.mode === 'edit' && pasteHtml(html)) e.preventDefault();

				return;

			}

			e.preventDefault();

			var text = (e.clipboardData || window.clipboardData).getData('text/plain');

			S.doc.execCommand('insertText', false, text);

		});

		S.win.addEventListener('scroll', function () { pxSync(); runMotion(); drawOverlay(); if (TTB) positionTextBar(); }, { passive: true });

		// Wheel over the canvas scrolls the workspace (one scrollbar).

		d.addEventListener('wheel', function (e) { if (e.ctrlKey) return; e.preventDefault(); scroller().scrollBy(0, e.deltaY * (e.deltaMode === 1 ? 16 : 1) * (S.scale || 1)); }, { passive: false });

		S.win.addEventListener('resize', function () { pxSync(); drawOverlay(); });

		d.addEventListener('dragstart', function (e) { e.preventDefault(); });

		d.addEventListener('dragover', function (e) {

			if (!hasFiles(e) || S.mode !== 'edit') return;

			e.preventDefault();

			e.dataTransfer.dropEffect = 'copy';

			var h = hostAt(e.clientX, e.clientY, null);

			if (h !== FILEDROP.host) { FILEDROP.host = h; drawOverlay(); }

			autoScroll({ inside: true, y: e.clientY });

		});

		d.addEventListener('dragleave', function (e) { if (!e.relatedTarget) { FILEDROP.host = null; drawOverlay(); } });

		d.addEventListener('drop', function (e) {

			if (!hasFiles(e)) return;

			e.preventDefault();

			FILEDROP.host = null;

			if (S.mode === 'edit') dropFiles(e.dataTransfer.files, e.clientX, e.clientY);

		});

		// Inputs in the content must not take focus while editing.

		$$('input,textarea,select,button', S.root).forEach(function (f) { f.setAttribute('tabindex', '-1'); });

		try { new S.win.ResizeObserver(debounce(function () { fitFrame(); drawOverlay(); }, 60)).observe(S.root); } catch (e) { /* old browsers */ }

	}



	/*

	 * Content that a page script fades in (scroll reveals) stays invisible in the edit canvas, where

	 * page scripts don't run. Show it while editing; the class is stripped when saving.

	 */

	function revealHidden() {

		if (S.doc && !S.doc.getElementById('gsb-pe-style')) {

			var pst = S.doc.createElement('style');

			pst.id = 'gsb-pe-style';

			// .gsb-pe: click-through text/pictures can be picked. Intro states a page script would play (hidden, blurred,

			// shifted, e.g. .reveal-ui until .active) show at rest while editing; scroll-motion elements keep their motion.

			pst.textContent = '.gsb-pe{pointer-events:auto!important}.gsb-reveal:not([data-gsb-scroll]){filter:none!important;transform:none!important;transition:none!important}.gsb-reveal-fx:not([data-gsb-scroll]){filter:none!important;transition:none!important}' +
				'.gsb-pxh{background-image:none!important;isolation:isolate}.gsb-pxh-pos{position:relative}.gsb-pxh>.gsb-pxl{position:absolute!important;inset:0 auto auto 0!important;z-index:-1!important;overflow:visible!important;pointer-events:none!important;background-attachment:scroll!important;border-radius:0!important;margin:0!important;will-change:transform}';

			(S.doc.head || S.doc.documentElement).appendChild(pst);

		}

		// Fixed or sticky top-level parts (a site header that slides in) sit in place while editing.

		var pinStage = function (el) { return el.classList.contains('gsb-pin-stage') || !!(el.parentElement && el.parentElement.hasAttribute('data-gsb-pin')); };

		(function walk(node) {

			Array.prototype.forEach.call(node.children, function (c) {

				if (isHost(c) && c !== S.root) { walk(c); return; }

				var pos = S.win.getComputedStyle(c).position;

				// a pinned section's stage stays sticky: scrolling through it is how its motion is previewed

				if ((pos === 'fixed' || pos === 'sticky') && !pinStage(c)) c.classList.add('gsb-unfix');

				Array.prototype.forEach.call(c.children, function (d) { var p2 = S.win.getComputedStyle(d).position; if ((p2 === 'fixed' || p2 === 'sticky') && !pinStage(d)) d.classList.add('gsb-unfix'); });

			});

		}(S.root));

		$$('*', S.root).forEach(function (el) {

			if (SKIP.has(el.tagName) || el.classList.contains('gsb-bg-video') || el.classList.contains('gsb-bg-video-wrap')) return;

			var cs = S.win.getComputedStyle(el);

			if (!(el.textContent || '').trim() && !el.querySelector('img,video,picture,svg') && el.tagName !== 'IMG') return;

			if (parseFloat(cs.opacity) <= 0.05 || cs.visibility === 'hidden') el.classList.add('gsb-reveal');

			// Text or a picture the page lets clicks pass through (pointer-events: none) can still be picked while editing.

			if (cs.pointerEvents === 'none') el.classList.add('gsb-pe');

			if (/blur\(\s*[1-9]/.test(cs.filter || '') && !el.hasAttribute('data-gsb-scroll')) el.classList.add('gsb-reveal-fx');

			// Squashed by an intro transform (e.g. rotateX(90deg)) or clipped away until a script plays it.

			var r = el.getBoundingClientRect();

			if (cs.transform !== 'none' && (r.width < 2 || r.height < 2) && (el.scrollWidth > 2 || el.scrollHeight > 2)) el.classList.add('gsb-reveal-tf');

			if (cs.clipPath && cs.clipPath !== 'none' && /100%/.test(cs.clipPath)) el.classList.add('gsb-reveal-clip');

		});

	}



	var FILEDROP = { host: null };

	function hasFiles(e) { return !!(e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') > -1); }

	function uploadFile(file) {

		var name = (file.name || 'upload').replace(/[^\w.\-]+/g, '-');

		return fetch(C.adminUrl.replace(/wp-admin\/?$/, '') + '?rest_route=/wp/v2/media&post=' + C.postId, {

			method: 'POST',

			credentials: 'same-origin',

			headers: { 'X-WP-Nonce': C.restNonce, 'Content-Disposition': 'attachment; filename="' + name + '"', 'Content-Type': file.type || 'application/octet-stream' },

			body: file

		}).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status)); return j; }); });

	}

	/** Files dropped from the computer: a placeholder at the drop point now, the real media once uploaded. */

	function dropFiles(list, x, y) {

		var files = Array.prototype.slice.call(list || [], 0, 20);

		if (!files.length || !S.ready) return;

		var host = hostAt(x, y, null) || appendSection(el1(W.section.html, S.doc));

		var hr = host.getBoundingClientRect();

		files.forEach(function (file, i) {

			var isImg = /^image\//.test(file.type), isVid = /^video\//.test(file.type);

			var ph = el1('<div data-gsb="widget" data-gsb-kind="' + (isVid ? 'video' : 'image') + '" class="gsb-uploading" style="' + IMG_PH + (isImg || isVid ? '' : ' aspect-ratio: 5 / 1;') + '"></div>', S.doc);

			pinTo(ph, host);

			defaultWidth(ph, host);

			ph.style.setProperty(bpKey('left'), Math.round(x - hr.left - 20 + i * 26) + 'px');

			ph.style.setProperty(bpKey('top'), Math.round(y - hr.top - 20 + i * 26) + 'px');

			finishAbs(ph);

			uploadFile(file).then(function (att) {

				var sz = att.media_details && att.media_details.sizes;

				var m = { id: att.id, url: att.source_url, alt: att.alt_text || '', type: isVid ? 'video' : 'image', large: sz && sz.large ? sz.large.source_url : att.source_url, width: att.media_details && att.media_details.width, height: att.media_details && att.media_details.height };

				var n = isImg || isVid ? el1(mediaHtml(m), S.doc) : el1('<a class="gsb-btn gsb-btn--secondary" href="' + esc(att.source_url) + '" download>Download ' + esc(file.name) + '</a>', S.doc);

				n.setAttribute('style', ph.getAttribute('style') || '');

				['background', 'background-image', 'aspect-ratio'].forEach(function (pp) { n.style.removeProperty(pp); });

				['data-gsb-pos'].forEach(function (a) { if (ph.hasAttribute(a)) n.setAttribute(a, ph.getAttribute(a)); });

				if (!ph.isConnected) return;

				ph.parentNode.replaceChild(n, ph);

				S.roleCache = new WeakMap();

				commit();

				if (S.sel === ph || !S.sel) select(n, { force: true, noScroll: true });

				mediaItems = null;

			}).catch(function (err) {

				if (ph.isConnected) ph.remove();

				S.roleCache = new WeakMap();

				commit();

				toast('Couldn’t upload ' + file.name + ': ' + err.message, 5000);

			});

		});

		S.roleCache = new WeakMap();

		commit();

		toast(files.length === 1 ? 'Uploading ' + files[0].name + '…' : 'Uploading ' + files.length + ' files…');

	}



	/** Image, video and gallery widgets (and their placeholders): open the media picker. */

	function pickMedia(el) {

		var k = el && kind(el);

		if (k === 'image') { AFTER.pickImage(el); return true; }

		if (k === 'video') { AFTER.pickVideo(el); return true; }

		if (k === 'gallery') { AFTER.pickGallery(el); return true; }

		return false;

	}



	function deepestAt(x, y, within) {

		var stack = S.doc.elementsFromPoint(x, y);

		for (var i = 0; i < stack.length; i++) {

			if (within.contains(stack[i]) && stack[i] !== within) { var s = selectableFrom(stack[i]); if (s && s !== within && within.contains(s)) { var p = s; while (parentSel(p) && parentSel(p) !== within) p = parentSel(p); return p; } }

		}

		return null;

	}



	/*

	 * Tabs and accordions (owner 2026-11-26): a page script opens their panels (a button with aria-controls → a panel

	 * with the hidden attribute, e.g. /register-app/), and page scripts don't run in the canvas, so the panels could not

	 * be edited. A selected toggle offers "Show it while editing"; picking anything inside a hidden panel (Layers) opens

	 * it. serialize() puts hidden / aria-expanded back, so the page is saved exactly as it was.

	 */

	function panelOf(el) {

		var t = el && el.closest ? el.closest('[aria-controls]') : null;

		if (!t || !S.root || !S.root.contains(t)) return null;

		var id = (t.getAttribute('aria-controls') || '').split(/\s+/)[0];

		var p = id && S.doc ? S.doc.getElementById(id) : null;

		return p && S.root.contains(p) && p !== t ? { toggle: t, panel: p } : null;

	}

	function panelShown(tp) { return tp.panel.hasAttribute('data-gsb-was-hidden'); }

	function showPanel(tp, on) {

		var t = tp.toggle, p = tp.panel;

		if (on) {

			if (p.hasAttribute('hidden')) { p.setAttribute('data-gsb-was-hidden', ''); p.removeAttribute('hidden'); }

			if (!t.hasAttribute('data-gsb-was-exp')) t.setAttribute('data-gsb-was-exp', t.getAttribute('aria-expanded') || '');

			t.setAttribute('aria-expanded', 'true');

		} else {

			if (p.hasAttribute('data-gsb-was-hidden')) { p.setAttribute('hidden', ''); p.removeAttribute('data-gsb-was-hidden'); }

			if (t.hasAttribute('data-gsb-was-exp')) { var v = t.getAttribute('data-gsb-was-exp'); if (v) t.setAttribute('aria-expanded', v); else t.removeAttribute('aria-expanded'); t.removeAttribute('data-gsb-was-exp'); }

		}

		drawOverlay();

		renderLayersSoon();

	}

	function unhideFor(el) {

		for (var n = el; n && n !== S.root && n.nodeType === 1; n = n.parentElement) {

			if (n.hasAttribute('hidden')) { n.setAttribute('data-gsb-was-hidden', ''); n.removeAttribute('hidden'); }

		}

	}

	function select(el, opts) {

		if (el === S.sel && !(opts && opts.force)) return;

		if (S.editing && S.editing !== el && !(el && S.editing.contains(el))) stopEditing();

		if (el && el.closest && el.closest('[hidden]') && S.root && S.root.contains(el)) unhideFor(el);

		S.sel = el || null;

		if (el && !(opts && opts.noScroll)) {

			var r = el.getBoundingClientRect();

			if (r.bottom < 0 || r.top > S.win.innerHeight) canvasScrollTo(canvasScrollY() + r.top - 80, true);

		}

		if (el) {

			var p = parentSel(el);

			while (p) { S.expanded.set(p, true); p = parentSel(p); }

		}

		drawOverlay();

		renderRight();

		renderLayers();

		renderAskCtx();
		syncChatPageAreasSoon(); // 2026-12-07 (library round 4): the chat knows the selected block

	}



	/* ---------------------------------------------------------------- overlay */

	/*

	 * Alignment guides for the selected item, in any layout (owner 2026-11-26: there was no way to line things up

	 * without guessing). The parent's centre lines (green when the item is centred on them), the space to each parent

	 * edge in canvas px ("=" in green when both sides match), and pink lines where an edge or centre lines up with a

	 * sibling's. Topbar "Guides" switches them off (remembered per browser).

	 */

	try { S.noGuides = localStorage.getItem('gsb.noGuides') === '1'; } catch (err) { S.noGuides = false; }

	function alignGuides(el, par) {

		var r = rectIn(el), p = rectIn(par), k = S.scale || 1, tol = 1.5, h = '';

		if (!r.w || !r.h || !p.w || !p.h) return '';

		var cx = r.x + r.w / 2, cy = r.y + r.h / 2, pcx = p.x + p.w / 2, pcy = p.y + p.h / 2;

		var vl = function (x, y1, y2, c) { return '<div class="gsb-ag v ' + c + '" style="left:' + x + 'px;top:' + Math.min(y1, y2) + 'px;height:' + Math.abs(y2 - y1) + 'px"></div>'; };

		var hl = function (y, x1, x2, c) { return '<div class="gsb-ag h ' + c + '" style="top:' + y + 'px;left:' + Math.min(x1, x2) + 'px;width:' + Math.abs(x2 - x1) + 'px"></div>'; };

		var lab = function (x, y, txt, c) { return '<span class="gsb-ag-lab ' + c + '" style="left:' + x + 'px;top:' + y + 'px">' + txt + '</span>'; };

		var midX = Math.abs(cx - pcx) <= tol, midY = Math.abs(cy - pcy) <= tol;

		h += vl(pcx, p.y, p.y + p.h, midX ? 'is-hit' : 'is-axis');

		h += hl(pcy, p.x, p.x + p.w, midY ? 'is-hit' : 'is-axis');

		if (midX) h += lab(pcx, p.y + p.h - 22, 'centred', 'is-hit');

		var L = r.x - p.x, R = p.x + p.w - (r.x + r.w), T = r.y - p.y, B = p.y + p.h - (r.y + r.h);

		var symX = L > 2 && R > 2 && Math.abs(L - R) <= tol * 2, symY = T > 2 && B > 2 && Math.abs(T - B) <= tol * 2;

		var px = function (n) { return Math.round(n / k) + 'px'; };

		if (L > 2) { h += hl(cy, p.x, r.x, 'is-gap' + (symX ? ' is-sym' : '')); h += lab(p.x + L / 2, cy - 18, (symX ? '= ' : '') + px(L), symX ? 'is-sym' : ''); }

		if (R > 2) { h += hl(cy, r.x + r.w, p.x + p.w, 'is-gap' + (symX ? ' is-sym' : '')); h += lab(r.x + r.w + R / 2, cy - 18, (symX ? '= ' : '') + px(R), symX ? 'is-sym' : ''); }

		if (T > 2) { h += vl(cx, p.y, r.y, 'is-gap' + (symY ? ' is-sym' : '')); h += lab(cx + 6, p.y + T / 2 - 8, (symY ? '= ' : '') + px(T), symY ? 'is-sym' : ''); }

		if (B > 2) { h += vl(cx, r.y + r.h, p.y + p.h, 'is-gap' + (symY ? ' is-sym' : '')); h += lab(cx + 6, r.y + r.h + B / 2 - 8, (symY ? '= ' : '') + px(B), symY ? 'is-sym' : ''); }

		var xs = [r.x, cx, r.x + r.w], ys = [r.y, cy, r.y + r.h], seen = {};

		Array.prototype.forEach.call(par.children, function (s) {

			if (s === el || s.nodeType !== 1 || SKIP.has(s.tagName)) return;

			var q = rectIn(s);

			if (!q.w || !q.h) return;

			[q.x, q.x + q.w / 2, q.x + q.w].forEach(function (sx) {

				xs.forEach(function (x) { if (Math.abs(sx - x) <= tol && !seen['v' + Math.round(x)]) { seen['v' + Math.round(x)] = 1; h += vl(x, Math.min(r.y, q.y), Math.max(r.y + r.h, q.y + q.h), 'is-match'); } });

			});

			[q.y, q.y + q.h / 2, q.y + q.h].forEach(function (sy) {

				ys.forEach(function (y) { if (Math.abs(sy - y) <= tol && !seen['h' + Math.round(y)]) { seen['h' + Math.round(y)] = 1; h += hl(y, Math.min(r.x, q.x), Math.max(r.x + r.w, q.x + q.w), 'is-match'); } });

			});

		});

		return h;

	}

	var OV = null;

	function drawOverlay() {

		if (!OV) OV = $('.gsb-ov', app);

		if (!S.ready || S.mode !== 'edit') { OV.innerHTML = ''; return; }

		var html = '';

		if (S.sel && !S.sel.isConnected) S.sel = null;

		if (S.hover && S.hover !== S.sel && S.hover.isConnected && !DRAG.on && !RS.on) {

			var hr = rectIn(S.hover), hk = role(S.hover);

			html += '<div class="gsb-box is-hover ' + (hk === 'section' ? 'is-section' : hk === 'container' ? 'is-container' : '') + '" style="left:' + hr.x + 'px;top:' + hr.y + 'px;width:' + hr.w + 'px;height:' + hr.h + 'px"><div class="gsb-tag' + (hr.t < 26 ? ' below' : '') + (hk === 'section' ? ' is-section' : hk === 'container' ? ' is-container' : '') + '">' + esc(nameOf(S.hover)) + '</div></div>';

		}

		if (S.sel) {

			var par = parentSel(S.sel);

			if (par && !DRAG.on) { var pr = rectIn(par); html += '<div class="gsb-box is-parent" style="left:' + pr.x + 'px;top:' + pr.y + 'px;width:' + pr.w + 'px;height:' + pr.h + 'px"></div>'; }

			if (par && !DRAG.on && !S.editing && !S.noGuides) html += alignGuides(S.sel, par);

			var r = rectIn(S.sel), k = role(S.sel);

			var cls = k === 'section' ? 'is-section' : k === 'container' ? 'is-container' : '';

			html += '<div class="gsb-box is-sel ' + cls + '" style="left:' + r.x + 'px;top:' + r.y + 'px;width:' + r.w + 'px;height:' + r.h + 'px">';

			if (!S.editing) {

				html += '<div class="gsb-tag ' + cls + (r.t < 26 ? ' below' : '') + '" data-ov="drag" title="Drag to move">' + ic('grip', 'sm') + esc(nameOf(S.sel)) + '</div>';

				// 2026-12-01 (owner): with no room above, the toolbar (and its Settings button) stays at the top, inside the
				// block and in view, instead of dropping to the bottom edge of a tall block, off screen.
				var tbIn = r.t < 40 && r.h >= 90;
				html += '<div class="gsb-tb' + (tbIn ? ' inside' : (r.t < 40 ? ' below' : '')) + '"' + (tbIn ? ' style="top:' + Math.round(Math.max(8, 8 - r.t)) + 'px"' : '') + '>' +

					(/^(image|video|gallery)$/.test(kind(S.sel)) ? '<button type="button" data-ov="media" title="Replace media (double-click)">' + ic('image', 'sm') + '</button>' : '') +

					(par ? '<button type="button" data-ov="parent" title="Select parent (Esc)">' + ic('up', 'sm') + '</button>' : '') +

					(listOf(S.sel) ? '<button type="button" data-ov="li-add" title="Add a list item">' + ic('plus', 'sm') + '</button><button type="button" data-ov="li-del" title="Remove a list item (the one you are typing in, or the last)">' + ic('minus', 'sm') + '</button>' : '') +

					(k === 'section' || k === 'container' ? '<button type="button" data-ov="fit" title="Fit height to content: removes extra empty space (or double-click the bottom handle)">' + ic('fit', 'sm') + '</button>' : '') +

					'<button type="button" data-ov="dup" title="Duplicate (Ctrl+D)">' + ic('copy', 'sm') + '</button>' +

					'<button type="button" data-ov="del" title="Delete">' + ic('trash', 'sm') + '</button>' +

					'<button type="button" data-ov="motion" title="Scroll motion timeline">' + ic('play', 'sm') + '</button>' +

					'<button type="button" data-ov="menu" title="More">' + ic('dots', 'sm') + '</button>' +

					'<button type="button" data-ov="quick" class="is-quick' + (QUICK ? ' is-on' : '') + '" title="Settings (click to open or close)">' + ic('sliders', 'sm') + '</button></div>';

				var hs = k === 'section' ? ['s'] : role(S.sel) === 'atomic' && kind(S.sel) === 'block' ? [] : ['n', 's', 'e', 'w', 'nw', 'ne', 'sw', 'se'];

				hs.forEach(function (h) { html += '<span class="gsb-h-handle" data-h="' + h + '"></span>'; });

				if (!RS.on || RS.sp) html += spacingMarkup(S.sel);

				if (RS.on) html += '<span class="gsb-dims">' + esc(RS.label) + '</span>';

			}

			html += '</div>';

			if (k === 'section' && !S.editing && !DRAG.on) {

				html += '<button type="button" class="gsb-insert" data-ov="add-section" style="top:' + (r.y + r.h) + 'px;left:' + (r.x + r.w / 2) + 'px" title="Add a section below">' + ic('plus', 'sm') + '</button>';

			}

		}

		if (FILEDROP.host) { var fdr = rectIn(FILEDROP.host); html += '<div class="gsb-box is-target" style="left:' + fdr.x + 'px;top:' + fdr.y + 'px;width:' + fdr.w + 'px;height:' + fdr.h + 'px"></div>'; }

		if (DRAG.on && DRAG.target && DRAG.target.host) { var thr = rectIn(DRAG.target.host); html += '<div class="gsb-box is-target" style="left:' + thr.x + 'px;top:' + thr.y + 'px;width:' + thr.w + 'px;height:' + thr.h + 'px"></div>'; }

		else if (DRAG.on && DRAG.target) html += dropMarkup(DRAG.target);

		if (DRAG.guides) DRAG.guides.forEach(function (g) { html += '<div class="gsb-guide ' + g.d + '" style="' + (g.d === 'v' ? 'left:' + g.p + 'px;top:0;bottom:0' : 'top:' + g.p + 'px;left:0;right:0') + '"></div>'; });

		OV.innerHTML = html;

		if (QUICK) { if (!S.sel) closeQuick(); else QUICK.classList.toggle('is-dim', !!(DRAG.on || RS.on)); }

		OV.classList.toggle('show-insert', !!S.sel);

		if (S.editing) positionTextBar();

	}

	function dropMarkup(t) {

		var o = frameOffset();

		if (t.free) {

			var cr = rectIn(t.parent);

			return '<div class="gsb-box is-target" style="left:' + cr.x + 'px;top:' + cr.y + 'px;width:' + cr.w + 'px;height:' + cr.h + 'px"></div>';

		}

		if (t.line) {

			var L = t.line, k = S.scale || 1;

			return '<div class="gsb-drop-line ' + (L.v ? 'v' : 'h') + '" style="left:' + (L.x * k + o.x) + 'px;top:' + (L.y * k + o.y) + 'px;width:' + (L.v ? 3 : L.len * k) + 'px;height:' + (L.v ? L.len * k : 3) + 'px"></div>' +

				(t.parent && t.parent !== S.root && !isHost(t.parent) ? (function () { var pr = rectIn(t.parent); return '<div class="gsb-box is-parent" style="left:' + pr.x + 'px;top:' + pr.y + 'px;width:' + pr.w + 'px;height:' + pr.h + 'px"></div>'; }()) : '');

		}

		if (t.parent && t.parent !== S.root) { var r = rectIn(t.parent); return '<div class="gsb-box is-target" style="left:' + r.x + 'px;top:' + r.y + 'px;width:' + r.w + 'px;height:' + r.h + 'px"></div>'; }

		return '';

	}



	/* ---------------------------------------------------------------- text editing */

	function textTarget(node, sel) {

		var n = node.nodeType === 3 ? node.parentNode : node;

		var blockish = /^(P|H[1-6]|LI|TD|TH|BLOCKQUOTE|FIGCAPTION|SUMMARY|CITE|DT|DD|LABEL|SPAN|A|BUTTON|PRE|CODE|DIV|STRONG|EM|SMALL)$/;

		while (n && n !== sel && !(blockish.test(n.tagName) && !hasBlockKids(n))) n = n.parentNode;

		if (n && n !== sel && sel.contains(n)) {

			// Climb out of inline wrappers to the text block.

			while (n.parentNode !== sel && INLINE.has(n.tagName) && n.parentNode && !LEAF.has(n.parentNode.tagName) && n.parentNode.tagName !== 'LI') n = n.parentNode;

			if (INLINE.has(n.tagName) && n.parentNode && (LEAF.has(n.parentNode.tagName) || n.parentNode.tagName === 'LI')) n = n.parentNode;

			return n;

		}

		return sel;

	}

	function hasBlockKids(n) { for (var i = 0; i < n.children.length; i++) { if (!INLINE.has(n.children[i].tagName)) return true; } return false; }

	/* ---------------------------------------------------------------- bullet / numbered list items */

	function listOf(el) { return el && el.closest ? el.closest('ul,ol') : null; }

	/** The item the caret is in while editing that list, else null. */

	function caretItem(list) {

		if (!S.editing || !S.win) return null;

		var sel = S.win.getSelection();

		var n = sel && sel.rangeCount ? sel.getRangeAt(0).startContainer : null;

		var li = n ? (n.nodeType === 1 ? n : n.parentElement) : null;

		li = li && li.closest ? li.closest('li') : null;

		return li && li.parentElement === list ? li : null;

	}

	function placeCaret(node, selectAll) {

		var r = S.doc.createRange();

		r.selectNodeContents(node);

		if (!selectAll) r.collapse(false);

		var sel = S.win.getSelection();

		sel.removeAllRanges();

		sel.addRange(r);

	}

	/** Adds an item after the caret's item (or at the end), shaped like its neighbour, and starts typing in it. */

	function addListItem(list) {

		if (!list) return;

		var items = Array.prototype.filter.call(list.children, function (c) { return c.tagName === 'LI'; });

		var ref = caretItem(list) || items[items.length - 1];

		var li = ref ? ref.cloneNode(false) : S.doc.createElement('li');

		var lead = ref && ref.firstElementChild && /^(B|STRONG)$/.test(ref.firstElementChild.tagName) && ref.firstChild === ref.firstElementChild;

		li.innerHTML = lead ? '<' + ref.firstElementChild.tagName.toLowerCase() + '>New item:</' + ref.firstElementChild.tagName.toLowerCase() + '>&nbsp;' : 'New item';

		list.insertBefore(li, ref ? ref.nextSibling : null);

		if (S.editing !== list) { stopEditing(); startEditing(list); }

		// typing replaces the label and keeps its bold; End then continues with the text after it

		placeCaret(lead ? li.firstElementChild : li, true);

		commit();

		drawOverlay();

	}

	/** Removes the caret's item (or the last one); a list keeps at least one item. */

	function removeListItem(list) {

		if (!list) return;

		var items = Array.prototype.filter.call(list.children, function (c) { return c.tagName === 'LI'; });

		if (items.length <= 1) { toast('A list keeps at least one item. To remove the whole list, delete it.', 3500); return; }

		var li = caretItem(list) || items[items.length - 1], i = items.indexOf(li);

		li.remove();

		if (S.editing === list) { var next = items[i + 1] || items[i - 1]; if (next) placeCaret(next); }

		commit();

		drawOverlay();

	}

	function startEditing(target, e) {

		if (!target || target.tagName === 'IMG' || target.tagName === 'VIDEO' || target.tagName === 'IFRAME' || target.tagName === 'HR') return;

		var k = kind(selectableFrom(target) || target);

		if (/^(image|video|embed|divider|spacer|gallery|form|graphic|shape|live|chart)$/.test(k)) return;

		stopEditing();

		S.editing = target;

		S.editStart = target.innerHTML;

		target.setAttribute('contenteditable', 'true');

		target.setAttribute('spellcheck', 'true');

		target.focus();

		if (e && S.doc.caretRangeFromPoint) {

			var rg = S.doc.caretRangeFromPoint(e.clientX, e.clientY);

			if (rg) { var s = S.win.getSelection(); s.removeAllRanges(); s.addRange(rg); }

		}

		target.addEventListener('blur', onEditBlur);

		if (!S.selSync) { S.selSync = true; S.doc.addEventListener('selectionchange', debounce(function () { if (S.editing) syncTextBar(); }, 60)); }

		target.addEventListener('input', onEditInput);

		drawOverlay();

		showTextBar();

	}

	function onEditInput() { positionTextBar(); renderLayersSoon(); }

	function onEditBlur() {

		setTimeout(function () {

			if (!S.editing) return;

			var a = document.activeElement;

			if (a && a.closest && a.closest('.gsb-ttb, .gsb-pop')) return;

			if (S.doc.activeElement === S.editing) return;

			stopEditing();

		}, 120);

	}

	function stopEditing(silent) {

		var t = S.editing;

		if (!t) return;

		S.editing = null;

		t.removeAttribute('contenteditable');

		t.removeAttribute('spellcheck');

		t.removeEventListener('blur', onEditBlur);

		t.removeEventListener('input', onEditInput);

		hideTextBar();

		if (!silent && t.innerHTML !== S.editStart) commit();

		drawOverlay();

		renderRight();

	}



	var TTB = null;

	function showTextBar() {

		hideTextBar();

		TTB = document.createElement('div');

		TTB.className = 'gsb-ttb';

		var fonts = (C.fonts || []).map(function (f) { return '<option value="var(--wp--preset--font-family--' + esc(f.slug) + ')">' + esc(f.name) + '</option>'; }).join('');

		TTB.innerHTML =

			'<select data-t="block" title="Text style"><option value="">Style</option><option value="h1">Heading 1</option><option value="h2">Heading 2</option><option value="h3">Heading 3</option><option value="h4">Heading 4</option><option value="h5">Heading 5</option><option value="h6">Heading 6</option><option value="p">Paragraph</option></select>' +

			'<i class="sep"></i><button type="button" data-t="bold" title="Bold"><b>B</b></button><button type="button" data-t="italic" title="Italic"><i>I</i></button><button type="button" data-t="underline" title="Underline"><u>U</u></button><button type="button" data-t="strikeThrough" title="Strikethrough"><s>S</s></button>' +

			'<i class="sep"></i><button type="button" data-t="align-left" title="Align left">' + ic('al', 'sm') + '</button><button type="button" data-t="align-center" title="Align centre">' + ic('ac', 'sm') + '</button><button type="button" data-t="align-right" title="Align right">' + ic('ar', 'sm') + '</button><button type="button" data-t="align-justify" title="Justify">' + ic('aj', 'sm') + '</button>' +

			'<select data-t="size" title="Font size"><option value="">Size</option>' + [12, 14, 16, 18, 20, 24, 28, 32, 40, 48, 56, 64, 72, 96, 120].map(function (n) { return '<option value="' + n + 'px">' + n + '</option>'; }).join('') + '<option value="custom">Custom…</option></select>' +

			'<i class="sep"></i><button type="button" data-t="link" title="Link">' + ic('link', 'sm') + '</button><button type="button" data-t="color" title="Text colour"><span style="display:block;width:14px;height:14px;border-radius:4px;background:linear-gradient(135deg,#e100ff,#6ec1e4)"></span></button>' +

			'<select data-t="font" title="Font"><option value="">Font</option><option value="var(--gs-font-heading)">Heading font</option><option value="var(--gs-font-body)">Body font</option><option value="var(--gs-font-mono)">Mono</option>' + fonts + '</select>' +

			(listOf(S.editing) ? '<i class="sep"></i><button type="button" data-t="li-add" title="Add a list item after this one (or press Enter)">' + ic('plus', 'sm') + '</button><button type="button" data-t="li-del" title="Remove this list item">' + ic('minus', 'sm') + '</button>' : '') +

			'<i class="sep"></i><button type="button" data-t="removeFormat" title="Clear formatting">⌫</button><button type="button" data-t="done" title="Done (Esc)">✓</button>';

		$('.gsb-holder', app).appendChild(TTB);

		TTB.addEventListener('mousedown', function (e) { if (e.target.tagName !== 'SELECT' && e.target.tagName !== 'OPTION') e.preventDefault(); });

		TTB.addEventListener('click', function (e) {

			var b = e.target.closest('button[data-t]');

			if (!b || !S.editing) return;

			var c = b.getAttribute('data-t');

			if (c === 'done') { stopEditing(); return; }

			if (c === 'li-add') { addListItem(listOf(S.editing)); return; }

			if (c === 'li-del') { removeListItem(listOf(S.editing)); return; }

			if (c.indexOf('align-') === 0) {

				setS(S.editing, 'text-align', c.slice(6));

				$$('[data-t^="align-"]', TTB).forEach(function (x) { x.classList.toggle('on', x === b); });

				S.editing.focus();

				return;

			}

			if (c === 'link') {

				var u = prompt('Link address', 'https://');

				if (u) S.doc.execCommand('createLink', false, u);

				return;

			}

			if (c === 'color') {

				var rr = b.getBoundingClientRect();

				colorPop(rr.left, rr.bottom + 6, '', function (v) { wrapSelection('color', v); }, true);

				return;

			}

			S.doc.execCommand(c, false, null);

			S.editing.focus();

			syncTextBar();

		});

		TTB.addEventListener('change', function (e) {

			var s = e.target;

			if (!S.editing) return;

			if (s.getAttribute('data-t') === 'block' && s.value) {

				var t = S.editing;

				stopEditing(true);

				var n = retag(t, s.value);

				commit();

				select(selectableFrom(n) || n, { force: true });

			} else if (s.getAttribute('data-t') === 'font' && s.value && s.value !== '__cur') {

				wrapSelection('font-family', s.value);

			} else if (s.getAttribute('data-t') === 'size' && s.value) {

				var v = s.value;

				if (v === 'custom') { var n = parseFloat(prompt('Font size in px', '22')); v = n > 0 ? n + 'px' : ''; }

				if (v) {

					var sel0 = S.win.getSelection();

					// Nothing highlighted: size the whole text block (works per device).

					if (!sel0.rangeCount || sel0.isCollapsed) { setS(S.editing, 'font-size', v); S.editing.focus(); }

					else wrapSelection('font-size', v);

				}

			}

			syncTextBar();

		});

		syncTextBar();

		positionTextBar();

	}

	/** Show what is under the caret: tag, font, size, bold/italic/underline/strike and alignment. */

	var fontMap = null;

	function familyOf(v) {

		var probe = S.doc.createElement('span');

		probe.style.fontFamily = v;

		S.doc.body.appendChild(probe);

		var f = S.win.getComputedStyle(probe).fontFamily;

		probe.remove();

		return f;

	}

	function syncTextBar() {

		if (!TTB || !S.editing) return;

		var sel = S.win.getSelection();

		var at = sel && sel.anchorNode && S.editing.contains(sel.anchorNode) ? sel.anchorNode : S.editing;

		if (at.nodeType === 3) at = at.parentNode;

		var cs = S.win.getComputedStyle(at);

		// Style: the text block's own tag

		var tag = S.editing.tagName.toLowerCase(), st = $('select[data-t="block"]', TTB);

		st.value = $('option[value="' + tag + '"]', st) ? tag : '';

		// Font: match the computed family against the style-guide fonts

		var fs = $('select[data-t="font"]', TTB);

		if (!fontMap) { fontMap = {}; Array.prototype.forEach.call(fs.options, function (o) { if (o.value && o.value.indexOf('var(') === 0) fontMap[o.value] = familyOf(o.value); }); }

		var fam = cs.fontFamily, hit = '';

		Object.keys(fontMap).some(function (k) { if (fontMap[k] === fam) { hit = k; return true; } return false; });

		$$('option[data-cur]', fs).forEach(function (o) { o.remove(); });

		if (!hit) {

			var o = document.createElement('option');

			o.value = '__cur';

			o.setAttribute('data-cur', '');

			o.textContent = (fam.split(',')[0] || 'Font').replace(/["']/g, '').trim();

			fs.insertBefore(o, fs.options[1] || null);

			hit = '__cur';

		}

		fs.value = hit;

		// Size: the computed px size

		var ss = $('select[data-t="size"]', TTB), px = Math.round(parseFloat(cs.fontSize)) + 'px';

		$$('option[data-cur]', ss).forEach(function (o) { o.remove(); });

		if (!$('option[value="' + px + '"]', ss)) {

			var o2 = document.createElement('option');

			o2.value = px;

			o2.setAttribute('data-cur', '');

			o2.textContent = parseInt(px, 10);

			ss.insertBefore(o2, ss.options[1] || null);

		}

		ss.value = px;

		// Toggles

		['bold', 'italic', 'underline', 'strikeThrough'].forEach(function (c) {

			var b = $('[data-t="' + c + '"]', TTB);

			var on = false;

			try { on = S.doc.queryCommandState(c); } catch (e) { on = false; }

			if (b) b.classList.toggle('on', !!on);

		});

		var al = S.win.getComputedStyle(S.editing).textAlign.replace('start', 'left').replace('end', 'right');

		$$('[data-t^="align-"]', TTB).forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-t') === 'align-' + al); });

	}

	function wrapSelection(prop, val) {

		if (!S.editing) return;

		S.editing.focus();

		var sel = S.win.getSelection();

		if (!sel.rangeCount || sel.isCollapsed) { S.editing.style.setProperty(prop, val); changed(); return; }

		S.doc.execCommand('fontName', false, 'gsbmark');

		$$('font[face="gsbmark"]', S.editing).forEach(function (f) {

			var sp = S.doc.createElement('span');

			sp.style.setProperty(prop, val);

			while (f.firstChild) sp.appendChild(f.firstChild);

			f.parentNode.replaceChild(sp, f);

		});

	}

	function positionTextBar() {

		if (!TTB || !S.editing) return;

		var r = rectIn(S.editing);

		var top = r.y - 48;

		if (r.t < 54) top = r.y + r.h + 8;

		TTB.style.left = clamp(r.x, 8, $('.gsb-holder', app).clientWidth - TTB.offsetWidth - 8) + 'px';

		TTB.style.top = top + 'px';

	}

	function hideTextBar() { if (TTB) { TTB.remove(); TTB = null; } }

	function retag(el, tag) {

		var n = S.doc.createElement(tag);

		Array.prototype.forEach.call(el.attributes, function (a) { if (a.name !== 'contenteditable' && a.name !== 'spellcheck') n.setAttribute(a.name, a.value); });

		while (el.firstChild) n.appendChild(el.firstChild);

		el.parentNode.replaceChild(n, el);

		S.roleCache = new WeakMap();

		return n;

	}



	/* =========================================================================================

	 * Drag and drop (canvas, library, layers) + free positioning

	 * ======================================================================================= */

	var DRAG = { on: false };

	var RS = { on: false };



	function onCanvasDown(e) {

		S.layersFocus = false;

		if (e.button !== 0) return;

		if (S.editing && S.editing.contains(e.target)) return;

		e.preventDefault();

		try { S.win.getSelection().removeAllRanges(); } catch (er) { /* none */ }

		var t = pickTarget(e);

		if (S.editing) stopEditing();

		if (!t) { select(null); return; }

		if (t !== S.sel) select(t, { noScroll: true });

		var start = { x: e.clientX, y: e.clientY };

		var el = t, finished = false;

		try { e.target.setPointerCapture(e.pointerId); } catch (er) { /* not capturable */ }

		var finish = function (ev, drop) {

			if (finished) return;

			finished = true;

			S.doc.removeEventListener('pointermove', move, true);

			S.doc.removeEventListener('pointerup', up, true);

			S.doc.removeEventListener('pointercancel', cancel, true);

			window.removeEventListener('pointerup', cancel, true);

			if (DRAG.on) { if (drop) dragEnd(ev.clientX, ev.clientY, true, ev); else cancelDrag(); }

		};

		if (S.motion && S.motion.el === el && S.motion.kf != null && S.motionPreview) {

			// Editing a keyframe: dragging the element sets that keyframe's position (in the keyframe's own unit).

			var d0 = MO.parse(el), k0 = d0 && d0.k[S.motion.kf];

			if (k0) {

				S.motion.hold = true;

				var ux = MO.len(k0.x != null ? k0.x : 0).u, uy = MO.len(k0.y != null ? k0.y : 0).u;

				var bx = MO.toPx(k0.x != null ? k0.x : 0, 'x', el, S.win), by = MO.toPx(k0.y != null ? k0.y : 0, 'y', el, S.win);

				var kmoved = false;

				var kmove = function (ev) {

					if (!ev.buttons) { kup(); return; }

					if (!kmoved && Math.hypot(ev.clientX - start.x, ev.clientY - start.y) < 3) return;

					kmoved = true;

					k0.x = moFromPx(bx + ev.clientX - start.x, ux === 'c' ? 'px' : ux, 'x', el);

					k0.y = moFromPx(by + ev.clientY - start.y, uy === 'c' ? 'px' : uy, 'y', el);

					el.setAttribute('data-gsb-scroll', JSON.stringify(Object.assign({}, JSON.parse(el.getAttribute('data-gsb-scroll')), { k: d0.k.map(moClean) })));

					moAsk();

					drawOverlay();

					var box = $('.gsb-motion', app);

					['x', 'y'].forEach(function (a) { var inp = box && box.querySelector('input[type="number"][data-mp="' + a + '"]'); if (inp) { inp.disabled = false; inp.value = parseFloat(k0[a]); } });

				};

				var kup = function () {

					S.doc.removeEventListener('pointermove', kmove, true);

					S.doc.removeEventListener('pointerup', kup, true);

					if (!kmoved) return; // a plain click changes nothing

					S.motion.kf = writeMotion(el, d0, k0);

					renderMotion();

				};

				S.doc.addEventListener('pointermove', kmove, true);

				S.doc.addEventListener('pointerup', kup, true);

				return;

			}

		}

		var move = function (ev) {

			if (!ev.buttons) { finish(ev, false); return; }

			if (!DRAG.on && Math.hypot(ev.clientX - start.x, ev.clientY - start.y) > 6) {

				beginDrag({ el: el, html: null, label: nameOf(el), role: dragRole(el) }, ev, true);

			}

			if (DRAG.on) dragMove(ev.clientX, ev.clientY, true, ev);

		};

		var up = function (ev) { finish(ev, true); };

		var cancel = function (ev) { finish(ev, false); };

		S.doc.addEventListener('pointermove', move, true);

		S.doc.addEventListener('pointerup', up, true);

		S.doc.addEventListener('pointercancel', cancel, true);

		// Released outside the canvas (over the chat bar or a panel): stop without dropping.

		window.addEventListener('pointerup', cancel, true);

	}

	/**

	 * A drag or resize that starts outside the canvas. While it runs the canvas iframe ignores the

	 * pointer, so moves over it (and over the chat bar) keep coming here. It ends on release, on a

	 * move with no button down, or when the window loses focus, so it can never get stuck.

	 */

	function parentGesture(onMove, onEnd) {

		var frames = [S.frame, FRONT].filter(Boolean), done = false;

		frames.forEach(function (f) { f.style.pointerEvents = 'none'; });

		function mv(ev) { if (!ev.buttons) { fin(ev); return; } onMove(ev); }

		function fin(ev) {

			if (done) return;

			done = true;

			window.removeEventListener('pointermove', mv, true);

			window.removeEventListener('pointerup', fin, true);

			window.removeEventListener('pointercancel', fin, true);

			window.removeEventListener('blur', fin);

			frames.forEach(function (f) { f.style.pointerEvents = ''; });

			onEnd(ev && ev.type === 'pointerup' ? ev : null);

		}

		window.addEventListener('pointermove', mv, true);

		window.addEventListener('pointerup', fin, true);

		window.addEventListener('pointercancel', fin, true);

		window.addEventListener('blur', fin);

	}



	function dragRole(el) {

		var r = role(el);

		if (r === 'atomic' && el.getAttribute('data-gsb') === 'block') return 'block';

		return r === 'atomic' ? 'widget' : r;

	}



	/** Put a moved widget back where the layout puts it. */

	function clearPos(el) {

		el.removeAttribute('data-gsb-pos');

		el.removeAttribute('data-gsb-anchor');

		el.style.removeProperty('--gsb-bottom');

		['left', 'top', '--gsb-t-left', '--gsb-t-top', '--gsb-m-left', '--gsb-m-top', 'z-index'].forEach(function (pp) { el.style.removeProperty(pp); });

		if (!el.getAttribute('style')) el.removeAttribute('style');

	}

	function resetPos(el) {

		if (!el) return;

		var wasAbs = el.getAttribute('data-gsb-pos') === 'abs';

		clearPos(el);

		if (wasAbs) { el.style.removeProperty('width'); if (!el.getAttribute('style')) el.removeAttribute('style'); }

		S.roleCache = new WeakMap();

		commit();

		drawOverlay();

		renderRight();

	}

	function isAbs(el) { return !!el && (el.getAttribute('data-gsb-pos') === 'abs' || isFree(el.parentElement)); }

	function allSections() {

		var out = [];

		Array.prototype.forEach.call(S.root.children, function (c) {

			if (isHost(c) && c !== S.root) Array.prototype.forEach.call(c.children, function (d) { if (role(d) === 'section' && canHold(d)) out.push(d); });

			else if (role(c) === 'section' && canHold(c)) out.push(c);

		});

		return out;

	}

	/** The section (or free canvas) under a point; between sections, the nearest one. */

	function hostAt(x, y, el) {

		var stack = S.doc.elementsFromPoint(x, y);

		for (var i = 0; i < stack.length; i++) {

			var n = stack[i];

			if (el && (n === el || el.contains(n))) continue;

			while (n && n !== S.root && S.root.contains(n)) {

				var r = role(n);

				if ((r === 'section' && canHold(n) && !n.hasAttribute('data-gsb-pin')) || (r === 'container' && (isFree(n) || n.classList.contains('gsb-pin-stage')))) return n;

				n = n.parentNode;

			}

		}

		var secs = allSections().filter(function (sct) { return sct !== el; });

		return secs.length ? nearest(secs, x, y) : null;

	}

	/**

	 * A Container / Row / Grid under the pointer that takes drops into its flow: one made from the Layout panel

	 * (data-gsb-drop), an empty one, or a grid. Alt-drag ignores them (free placement).

	 */

	function flowBoxAt(x, y, el) {

		var stack = S.doc.elementsFromPoint(x, y);

		for (var i = 0; i < stack.length; i++) {

			var n = stack[i];

			if (el && (n === el || el.contains(n))) continue;

			while (n && n !== S.root && S.root.contains(n)) {

				var r = role(n);

				if (r === 'section') return null;

				if (r === 'container' && !isFree(n) && !n.classList.contains('gsb-pin-stage') && (n.hasAttribute('data-gsb-drop') || (!(el && n.contains(el)) && (!kids(n).length || layoutOf(n) === 'grid')))) return n;

				n = n.parentNode;

			}

			return null;

		}

		return null;

	}

	function flowMove(p, ev) {

		var box = p.inside && !(ev && ev.altKey) ? flowBoxAt(p.x, p.y, DRAG.el) : null;

		var t = box ? childSlot(box, p.x, p.y, DRAG.el) : null;

		if (!t) {

			if (DRAG.flow) {

				DRAG.flow = null;

				if (DRAG.el) DRAG.el.style.visibility = '';

				if (DRAG.flowGhost && DRAG.ghost) { DRAG.ghost.remove(); DRAG.ghost = null; }

				DRAG.flowGhost = false;

			}

			return false;

		}

		if (!DRAG.flow) {

			if (DRAG.el) DRAG.el.style.visibility = 'hidden';

			if (!DRAG.ghost) {

				DRAG.ghost = document.createElement('div');

				DRAG.ghost.className = 'gsb-ghost';

				DRAG.ghost.textContent = DRAG.src.label || (DRAG.el ? nameOf(DRAG.el) : '');

				document.body.appendChild(DRAG.ghost);

				DRAG.flowGhost = true;

			}

		}

		DRAG.flow = t;

		DRAG.target = t;

		DRAG.guides = null;

		DRAG.moved = true;

		autoScroll(p);

		drawOverlay();

		return true;

	}

	function hostOfEl(el) {

		var n = el && el.parentElement;

		while (n && n !== S.root) { var r = role(n); if ((r === 'section' && canHold(n) && !n.hasAttribute('data-gsb-pin')) || (r === 'container' && (isFree(n) || n.classList.contains('gsb-pin-stage')))) return n; n = n.parentElement; }

		return null;

	}

	function appendSection(sec) {

		var wrapEl = Array.prototype.find.call(S.root.children, function (c) { return isHost(c) && c !== S.root; });

		(wrapEl || S.root).appendChild(sec);

		S.roleCache = new WeakMap();

		return sec;

	}

	/** Sensible starting width for a widget placed freely. */

	function defaultWidth(el, host) {

		if (ownS(el, 'width') || el.style.width) return;

		var k = kind(el), hw = host.getBoundingClientRect().width;

		var f = { heading: 0.46, text: 0.36, quote: 0.42, list: 0.32, details: 0.42, code: 0.4, image: 0.34, video: 0.42, embed: 0.48, table: 0.56, gallery: 0.56, container: 0.4, form: 0.42, live: 0.9 }[k];

		if (f) el.style.setProperty(bpKey('width'), Math.round(hw * f) + 'px');

	}

	/** Take an element out of the flow and pin it inside `host` (keeps its size). */

	function pinTo(el, host) {

		var r = el.isConnected ? el.getBoundingClientRect() : null;

		if (r && r.width && !el.style.width && !isAbs(el)) el.style.setProperty(bpKey('width'), Math.round(r.width) + 'px');

		if (el.parentNode !== host) host.appendChild(el);

		if (!isFree(host)) { el.setAttribute('data-gsb-pos', 'abs'); host.setAttribute('data-gsb-host', ''); }

		['flex', 'align-self', 'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right'].forEach(function (pp) { el.style.removeProperty(pp); });

		S.roleCache = new WeakMap();

	}



	function beginDrag(src, ev, inFrame) {

		var p0 = inFrame ? { x: ev.clientX, y: ev.clientY } : toFrame(ev.clientX, ev.clientY);

		var r = src.role;

		// 2026-12-01 (owner: new blocks landed off to the right wherever they were dropped): widgets drop into the
		// normal flow where they are placed. Free placement (anywhere, may overlap) is for blocks already placed
		// freely, or hold Alt while dragging. Free-layout sections still place freely (drop target free).

		// 2026-12-02 (owner: "I am no longer able to move items"): blocks already on the page move freely again (in a
		// flowing layout they keep their slot and are offset; freely placed ones stay free). Shift-drag moves one into the
		// flow. New blocks from the library still drop into the flow (Alt places them freely). On tablet and phone a drag
		// only nudges the block for that screen size: it never moves it elsewhere in the page, which every size shares.
		var movable = r !== 'section' && r !== 'block';
		var lock = movable && !!src.el && S.dev !== 'd';
		var abs = movable && (lock || (src.el ? !(ev && ev.shiftKey) : (S.dev !== 'm' && !!(ev && ev.altKey) && !(ev && ev.shiftKey))));

		DRAG = { on: true, src: src, inFrame: inFrame, target: null, guides: null, abs: abs, lock: lock, el: src.el || null, startRect: src.el ? src.el.getBoundingClientRect() : null, startHist: S.hi, moved: false };

		app.classList.add('is-dragging');

		if (src.el) {

			var er = src.el.getBoundingClientRect();

			DRAG.grabX = p0.x - er.left;

			DRAG.grabY = p0.y - er.top;

			// In a flowing layout (existing pages) the widget keeps its slot and is offset from it, so

			// nothing else moves; it only lifts out when dropped into another section.

			if (abs && (lock ? !(isAbs(src.el) && S.dev === 't') : (!isAbs(src.el) && !isFree(src.el.parentElement) && !src.el.parentElement.hasAttribute('data-gsb-drop')))) {

				DRAG.rel = true;

				DRAG.relHome = hostOfEl(src.el);

				DRAG.relStart = { l: parseFloat(src.el.style.getPropertyValue(bpKey('left'))) || 0, t: parseFloat(src.el.style.getPropertyValue(bpKey('top'))) || 0, x0: p0.x, y0: p0.y };

			}

			if (abs && S.dev === 'd') unanchorAbs(src.el);

			src.el.style.pointerEvents = 'none';

			if (!abs) src.el.classList.add('gsb-dragging');

		} else {

			DRAG.grabX = 24;

			DRAG.grabY = 16;

		}

		if (!abs || !src.el) {

			DRAG.ghost = document.createElement('div');

			DRAG.ghost.className = 'gsb-ghost';

			DRAG.ghost.textContent = src.label;

			document.body.appendChild(DRAG.ghost);

		}

		drawOverlay();

	}

	function dragMove(cx, cy, inFrame, ev) {

		var fr = S.frame.getBoundingClientRect();

		var k0 = S.scale || 1, px = inFrame ? cx * k0 + fr.left : cx, py = inFrame ? cy * k0 + fr.top : cy;

		if (DRAG.ghost) { DRAG.ghost.style.left = px + 'px'; DRAG.ghost.style.top = py + 'px'; }

		var p = inFrame ? { x: cx, y: cy, inside: true } : toFrame(cx, cy);

		DRAG.lastP = p;

		if (DRAG.abs) {

			if (!DRAG.lock && flowMove(p, ev)) { if (DRAG.ghost) { DRAG.ghost.style.left = px + 'px'; DRAG.ghost.style.top = py + 'px'; } return; }

			absMove(p, ev);

			return;

		}

		DRAG.target = p.inside ? findDrop(p.x, p.y, DRAG.src.role, DRAG.src.el) : null;

		autoScroll(p);

		drawOverlay();

	}

	function absMove(p, ev) {

		var el = DRAG.el;

		if (!p.inside) { DRAG.target = null; drawOverlay(); return; }

		var host = DRAG.lock ? (DRAG.rel ? DRAG.relHome : el.parentElement) : hostAt(p.x, p.y, el);

		if (DRAG.rel) {

			if (host === DRAG.relHome || !host || DRAG.lock) {

				if (!DRAG.lock) el.setAttribute('data-gsb-pos', 'rel');
				else if (!el.hasAttribute('data-gsb-pos') && !el.hasAttribute('data-gsb-nudge') && S.win.getComputedStyle(el).position === 'static') el.setAttribute('data-gsb-nudge', '');

				el.style.setProperty(bpKey('left'), Math.round(DRAG.relStart.l + p.x - DRAG.relStart.x0) + 'px');

				el.style.setProperty(bpKey('top'), Math.round(DRAG.relStart.t + p.y - DRAG.relStart.y0) + 'px');

				DRAG.target = { host: DRAG.relHome };

				DRAG.guides = null;

				DRAG.moved = true;

				autoScroll(p);

				drawOverlay();

				return;

			}

			// Into another section: lift it out and place it freely there.

			DRAG.rel = false;

			clearPos(el);

		}

		if (!host) host = appendSection(el1(W.section.html, S.doc));

		if (!el) {

			el = materialize(DRAG.src.key, DRAG.src.html);

			if (!el) return;

			DRAG.el = el;

			DRAG.created = true;

			if (DRAG.ghost) { DRAG.ghost.remove(); DRAG.ghost = null; }

			el.style.pointerEvents = 'none';

			pinTo(el, host);

			defaultWidth(el, host);

		} else if (el.parentNode !== host || !isAbs(el)) {

			pinTo(el, host);

		}

		var hr = host.getBoundingClientRect(), er = el.getBoundingClientRect();

		var nx = p.x - DRAG.grabX - hr.left, ny = p.y - DRAG.grabY - hr.top;

		var guides = [];

		if (!ev || !ev.altKey) {

			var T = 6, xs = [0, hr.width / 2, hr.width], ys = [0, hr.height / 2, hr.height];

			Array.prototype.forEach.call(host.children, function (c) {

				if (c === el || !role(c)) return;

				var r = c.getBoundingClientRect();

				xs.push(r.left - hr.left, r.left - hr.left + r.width / 2, r.right - hr.left);

				ys.push(r.top - hr.top, r.top - hr.top + r.height / 2, r.bottom - hr.top);

			});

			var sx = snap1([nx, nx + er.width / 2, nx + er.width], xs, T), sy = snap1([ny, ny + er.height / 2, ny + er.height], ys, T);

			var k = S.scale || 1, o = frameOffset();

			if (sx) { nx += sx.d; guides.push({ d: 'v', p: (hr.left + sx.at) * k + o.x }); }

			if (sy) { ny += sy.d; guides.push({ d: 'h', p: (hr.top + sy.at) * k + o.y }); }

		}

		el.style.setProperty(bpKey('left'), Math.round(nx) + 'px');

		el.style.setProperty(bpKey('top'), Math.round(ny) + 'px');

		DRAG.guides = guides;

		DRAG.target = { host: host };

		DRAG.moved = true;

		autoScroll(p);

		drawOverlay();

	}

	/** After a free move: left as % of the section, section tall enough, phone order follows the layout. */

	function finishAbs(el) {

		var host = el.parentElement;

		if (!host) return;

		var hr = host.getBoundingClientRect(), er = el.getBoundingClientRect();

		var lk = bpKey('left');

		var lx = er.left - hr.left;

		el.style.setProperty(lk, round(lx / Math.max(1, hr.width) * 100, 2) + '%');

		var wv = ownS(el, 'width');

		if (/px$/.test(wv) && !/^(shape|icon|button|spacer)$/.test(kind(el))) el.style.setProperty(bpKey('width'), Math.min(100, round(parseFloat(wv) / Math.max(1, hr.width) * 100, 2)) + '%');

		var need = Math.ceil(er.bottom - hr.top + 32);

		if (need > hr.height) setS(host, 'min-height', need + 'px', { silent: true });

		// The order of freely placed blocks is shared by every screen size (phones stack them in it): only the desktop view sets it.
		var sib = S.dev !== 'd' ? el.nextElementSibling : Array.prototype.find.call(host.children, function (c) { return c !== el && isAbs(c) && c.getBoundingClientRect().top > er.top; });

		if (sib && sib !== el.nextElementSibling) host.insertBefore(el, sib);

		else if (!sib) host.appendChild(el);

		if (S.dev === 'd') anchorAbs(el, host);

	}

	// A section whose height follows the screen (a 100svh hero with its content at the bottom) is taller or shorter

	// on the live page than in the canvas, so an element measured from the top drifted onto the bottom content.

	// Elements placed in the lower half keep their distance from the bottom instead (gsb-front.css applies it).

	function anchorAbs(el, host) {

		var vh = /[0-9.](?:s|d|l)?vh/;

		var tall = vh.test(host.style.getPropertyValue('height')) || vh.test(host.style.getPropertyValue('min-height'));

		var hr = host.getBoundingClientRect(), er = el.getBoundingClientRect();

		if (tall && er.top + er.height / 2 - hr.top > hr.height / 2) {

			el.setAttribute('data-gsb-anchor', 'b');

			el.style.setProperty('--gsb-bottom', Math.round(hr.bottom - er.bottom) + 'px');

		} else unanchorAbs(el);

	}

	// Back to top-based placement at the element's current spot (before a move or resize, and on reset).

	function unanchorAbs(el) {

		if (!el.hasAttribute('data-gsb-anchor')) return;

		var host = el.parentElement;

		if (host && S.dev === 'd') el.style.setProperty('top', Math.round(el.getBoundingClientRect().top - host.getBoundingClientRect().top) + 'px');

		el.removeAttribute('data-gsb-anchor');

		el.style.removeProperty('--gsb-bottom');

	}

	function afterDrag() {

		app.classList.remove('is-dragging');

		if (!S.leftPinned) closeLeft();

	}

	/* Scroll the canvas only while the pointer is held right at its top or bottom edge. */

	function autoScroll(p) {

		if (!p.inside) return;

		var y = p.y, h = S.win.innerHeight, edge = 36;

		var step = y < edge ? -Math.ceil((edge - y) / 3) : y > h - edge ? Math.ceil((y - (h - edge)) / 3) : 0;

		if (step) scroller().scrollBy(0, clamp(step, -12, 12) * (S.scale || 1));

	}

	function cancelDrag() {

		var d = DRAG;

		DRAG = { on: false };

		if (d.ghost) d.ghost.remove();

		if (d.el) { d.el.classList.remove('gsb-dragging'); d.el.style.pointerEvents = ''; d.el.style.visibility = ''; }

		if (d.moved && d.abs) restore(d.startHist);

		afterDrag();

		drawOverlay();

	}

	function dragEnd(cx, cy, inFrame, ev) {

		var d = DRAG;

		DRAG = { on: false };

		if (d.ghost) d.ghost.remove();

		afterDrag();

		if (d.abs && d.flow) {

			var fn = d.el;

			if (fn) {

				var wasAbs = fn.getAttribute('data-gsb-pos') === 'abs';

				fn.style.visibility = '';

				fn.style.pointerEvents = '';

				clearPos(fn);

				if (wasAbs || d.created) ['width', '--gsb-t-width', '--gsb-m-width'].forEach(function (pp) { fn.style.removeProperty(pp); });

			} else fn = materialize(d.src.key, d.src.html);

			if (!fn) { drawOverlay(); return; }

			placeNode(fn, d.flow);

			if (!fn.getAttribute('style')) fn.removeAttribute('style');

			S.roleCache = new WeakMap();

			commit();

			select(fn, { force: true, noScroll: true });

			if (!d.src.el && d.src.key && W[d.src.key] && W[d.src.key].after) AFTER[W[d.src.key].after](fn);
			if (!d.src.el && d.src.lib) afterLibInsert(fn, d.src);

			return;

		}

		if (d.abs) {

			var el = d.el;

			if (!el) { drawOverlay(); return; }

			el.style.pointerEvents = '';

			if (!d.moved) { drawOverlay(); return; }

			if (d.created && d.lastP && !d.lastP.inside) { restore(d.startHist); return; }

			if (!d.rel && el.getAttribute('data-gsb-pos') !== 'rel') finishAbs(el);

			S.roleCache = new WeakMap();

			commit();

			select(el, { force: true, noScroll: true });

			if (d.created && d.src.key && W[d.src.key] && W[d.src.key].after) AFTER[W[d.src.key].after](el);
			if (d.created && d.src.lib) afterLibInsert(el, d.src);

			return;

		}

		var t = d.target, src = d.src;

		var lp = d.lastP, sr = d.startRect;

		if (src.el && sr && lp && lp.x >= sr.left && lp.x <= sr.right && lp.y >= sr.top && lp.y <= sr.bottom) t = null;

		if (src.el) { src.el.classList.remove('gsb-dragging'); src.el.style.pointerEvents = ''; if (!src.el.getAttribute('style')) src.el.removeAttribute('style'); }

		if (!t) { drawOverlay(); return; }

		var node = src.el;

		if (!node) {

			node = materialize(src.key, src.html);

			if (!node) return;

		}

		if (src.el && isAbs(src.el) && !t.free) { ['left', 'top', '--gsb-t-left', '--gsb-t-top', '--gsb-m-left', '--gsb-m-top'].forEach(function (pp) { src.el.style.removeProperty(pp); }); src.el.removeAttribute('data-gsb-pos'); }

		placeNode(node, t);

		S.roleCache = new WeakMap();

		commit();

		select(selectableFrom(node) || node, { force: true });

		if (!src.el && src.key && W[src.key] && W[src.key].after) AFTER[W[src.key].after](node);
		if (!src.el && src.lib) afterLibInsert(node, src);

	}



	function materialize(key, html) {

		var src = html || (W[key] && W[key].html);

		if (!src) return null;

		var f = frag(src, S.doc);

		return f.childElementCount === 1 ? f.firstElementChild : wrapFrag(f);

	}

	function wrapFrag(f) { var c = el1(W.container.html, S.doc); c.appendChild(f); return c; }

	function placeNode(node, t) {

		var r = node.getAttribute('data-gsb') === 'section' || node.tagName === 'SECTION' ? 'section' : null;

		if (t.newSection) {

			var sec = el1(W.section.html, S.doc);

			if (r === 'section') sec = node;

			else sec.appendChild(node);

			t.parent.insertBefore(sec, t.before || null);

			return;

		}

		if (t.wrapContainer) {

			var c = el1(W.container.html, S.doc);

			c.appendChild(node);

			t.parent.insertBefore(c, t.before || null);

			return;

		}

		if (t.free) {

			node.style.left = round(clamp(t.x, 0, t.pw) / t.pw * 100, 2) + '%';

			node.style.top = Math.round(Math.max(0, t.y)) + 'px';

			if (!node.style.width && node.tagName !== 'A' && node.tagName !== 'SPAN') node.style.width = Math.min(60, round(Math.max(180, node.getBoundingClientRect().width || 320) / t.pw * 100, 1)) + '%';

			t.parent.appendChild(node);

			return;

		}

		// Leaving a free canvas: drop the absolute placement.

		if (node.parentElement && isFree(node.parentElement)) ['left', 'top', '--gsb-t-left', '--gsb-t-top', '--gsb-m-left', '--gsb-m-top'].forEach(function (pp) { node.style.removeProperty(pp); });

		t.parent.insertBefore(node, t.before || null);

	}

	function dragRoleGuess(node) {

		var d = node.getAttribute('data-gsb');

		if (d === 'section' || node.tagName === 'SECTION') return 'section';

		if (d === 'container') return 'container';

		return 'widget';

	}



	/**

	 * Where would something of role `dr` land at frame point (x, y)?

	 * Returns { parent, before, line } or { parent, free, x, y } or { parent, before, newSection|wrapContainer }.

	 */

	function findDrop(x, y, dr, dragEl) {

		var host = S.root;

		if (dr === 'section' || dr === 'block') {

			if (dr === 'section') { var wrapEl = Array.prototype.find.call(S.root.children, function (c) { return isHost(c) && c !== S.root; }); if (wrapEl && !(dragEl && dragEl.parentNode === S.root)) host = wrapEl; }

			return sectionSlot(host, y, dragEl);

		}

		var stack = S.doc.elementsFromPoint(x, y);

		var hit = null;

		for (var i = 0; i < stack.length; i++) { if (dragEl && (stack[i] === dragEl || dragEl.contains(stack[i]))) continue; hit = selectableFrom(stack[i]); if (hit) break; }

		if (!hit) {

			// Below or between sections: a new section.

			var slot = sectionSlot(host === S.root ? (Array.prototype.find.call(S.root.children, function (c) { return isHost(c) && c !== S.root; }) || S.root) : host, y, dragEl);

			slot.newSection = true;

			return slot;

		}

		var cont = hit;

		while (cont && !canHold(cont)) cont = parentSel(cont);

		if (!cont) { var sl = sectionSlot(hostOf(hit), y, dragEl); sl.newSection = true; return sl; }

		if (dragEl && (cont === dragEl || dragEl.contains(cont))) return null;

		// Near a section's top/bottom edge with a section-level item: between sections.

		if (role(cont) === 'section') {

			var cs = kids(cont).filter(function (c) { return role(c) === 'container' && c !== dragEl; });

			if (dr === 'widget') {

				if (!cs.length) return { parent: cont, before: null, wrapContainer: true, line: lineInside(cont) };

				cont = nearest(cs, x, y);

			}

		}

		if (isFree(cont)) {

			var cr = cont.getBoundingClientRect();

			return { parent: cont, free: true, x: x - cr.left, y: y - cr.top, pw: cr.width };

		}

		return childSlot(cont, x, y, dragEl);

	}

	function nearest(list, x, y) {

		var best = list[0], bd = Infinity;

		list.forEach(function (c) {

			var r = c.getBoundingClientRect();

			var dx = x < r.left ? r.left - x : x > r.right ? x - r.right : 0;

			var dy = y < r.top ? r.top - y : y > r.bottom ? y - r.bottom : 0;

			var dd = dx * dx + dy * dy;

			if (dd < bd) { bd = dd; best = c; }

		});

		return best;

	}

	function lineInside(cont) { var r = cont.getBoundingClientRect(); return { x: r.left + 12, y: r.top + r.height / 2, len: Math.max(20, r.width - 24) }; }

	function childSlot(cont, x, y, dragEl) {

		var list = kids(cont).filter(function (c) { return c !== dragEl; });

		var cr = cont.getBoundingClientRect();

		if (!list.length) return { parent: cont, before: null, line: lineInside(cont) };

		var lay = layoutOf(cont);

		var horiz = lay === 'row' || lay === 'grid';

		for (var i = 0; i < list.length; i++) {

			var r = list[i].getBoundingClientRect();

			var before = horiz ? (y < r.top || (y <= r.bottom && x < r.left + r.width / 2)) : (y < r.top + r.height / 2);

			if (before) {

				return { parent: cont, before: list[i], line: horiz ? { v: true, x: r.left - 3, y: r.top, len: r.height } : { x: r.left, y: r.top - 3, len: r.width } };

			}

		}

		var last = list[list.length - 1].getBoundingClientRect();

		return { parent: cont, before: null, line: horiz ? { v: true, x: last.right + 1, y: last.top, len: last.height } : { x: last.left, y: last.bottom + 1, len: last.width } };

	}

	function sectionSlot(host, y, dragEl) {

		var list = sectionsIn(host).filter(function (c) { return c !== dragEl; });

		var hr = (host === S.root ? S.root : host).getBoundingClientRect();

		for (var i = 0; i < list.length; i++) {

			var r = list[i].getBoundingClientRect();

			if (y < r.top + r.height / 2) return { parent: list[i].parentNode, before: list[i], line: { x: hr.left, y: r.top - 2, len: hr.width } };

		}

		var lastR = list.length ? list[list.length - 1].getBoundingClientRect() : { bottom: hr.top + 4 };

		return { parent: host, before: null, line: { x: hr.left, y: lastR.bottom - 1, len: hr.width } };

	}



	/* ---------------------------------------------------------------- free placement with snapping */

	function freeMove(p, ev) {

		var f = DRAG.free, el = DRAG.src.el;

		var cr = f.par.getBoundingClientRect();

		var zk = DRAG.inFrame ? 1 : (S.scale || 1);

		var nx = f.ox + (ev.clientX - f.sx) / zk, ny = f.oy + (ev.clientY - f.sy) / zk;

		var guides = [];

		if (!ev.altKey) {

			var T = 6;

			var xs = [0, cr.width / 2, cr.width], ys = [0, cr.height / 2, cr.height];

			Array.prototype.forEach.call(f.par.children, function (c) {

				if (c === el || !role(c)) return;

				var r = c.getBoundingClientRect();

				xs.push(r.left - cr.left, r.left - cr.left + r.width / 2, r.right - cr.left);

				ys.push(r.top - cr.top, r.top - cr.top + r.height / 2, r.bottom - cr.top);

			});

			var snapX = snap1([nx, nx + f.w / 2, nx + f.w], xs, T), snapY = snap1([ny, ny + f.h / 2, ny + f.h], ys, T);

			if (snapX) { nx += snapX.d; guides.push({ d: 'v', p: (cr.left + snapX.at) * (S.scale || 1) + frameOffset().x }); }

			if (snapY) { ny += snapY.d; guides.push({ d: 'h', p: (cr.top + snapY.at) * (S.scale || 1) + frameOffset().y }); }

		}

		nx = clamp(nx, -f.w + 20, cr.width - 20);

		ny = Math.max(-f.h + 20, ny);

		el.style.setProperty(bpKey('left'), Math.round(nx) + 'px');

		el.style.setProperty(bpKey('top'), Math.round(ny) + 'px');

		DRAG.guides = guides;

		drawOverlay();

	}

	function snap1(edges, targets, T) {

		var best = null;

		edges.forEach(function (e) { targets.forEach(function (t) { var d = t - e; if (Math.abs(d) <= T && (!best || Math.abs(d) < Math.abs(best.d))) best = { d: d, at: t }; }); });

		return best;

	}

	function finishFree(el, f) {

		var cr = f.par.getBoundingClientRect();

		var k = bpKey('left');

		var px = parseFloat(el.style.getPropertyValue(k)) || 0;

		el.style.setProperty(k, round(px / cr.width * 100, 2) + '%');

		DRAG.guides = null;

	}



	/* ---------------------------------------------------------------- library + media drag */

	function libraryDrag(tile, srcFn, onClick) {

		tile.addEventListener('pointerdown', function (e) {

			if (e.button !== 0) return;

			var start = { x: e.clientX, y: e.clientY }, began = false;

			var move = function (ev) {

				if (!began && Math.hypot(ev.clientX - start.x, ev.clientY - start.y) > 5) {

					if (!S.ready || S.mode !== 'edit') return;

					began = true;

					tile.classList.add('is-dragging');

					var s0 = srcFn(); if (!s0) { began = false; tile.classList.remove('is-dragging'); return; } beginDrag(s0, ev, false);

				}

				if (began) dragMove(ev.clientX, ev.clientY, false, ev);

			};

			parentGesture(move, function (ev) {

				tile.classList.remove('is-dragging');

				// The library only hides while dragging; once the block is placed it closes so it does not cover it (owner 2026-12-01).
				if (began) { if (ev) { dragEnd(ev.clientX, ev.clientY, false, ev); if (S.left) closeLeft(); } else cancelDrag(); }

				else if (ev) { if (onClick) onClick(ev); else { var s1 = srcFn(); if (s1) insertSmart(s1); } }

			});

		});

	}

	/** Click on a library item: put it after the selection, inside a selected container, or at the end. */

	function insertSmart(src) {

		if (!S.ready) return;

		var node = materialize(src.key, src.html);

		if (!node) return;

		var sel = S.sel, wrapEl = Array.prototype.find.call(S.root.children, function (c) { return isHost(c) && c !== S.root; });

		if (src.role === 'section') {

			var sec = sel; while (sec && role(sec) !== 'section' && role(sec) !== 'atomic') sec = parentSel(sec);

			if (sec) sec.parentNode.insertBefore(node, sec.nextElementSibling); else (wrapEl || S.root).appendChild(node);

			initHeroWidgets(S.doc);

			S.roleCache = new WeakMap();

			commit();

			select(node, { force: true });

			if (S.left) closeLeft();

			return;

		}

		var host = sel ? ((role(sel) === 'section' && canHold(sel)) || isFree(sel) ? sel : hostOfEl(sel)) : null;

		if (!host) {

			var mid = S.win.innerHeight / 2;

			host = allSections().filter(function (x) { var r = x.getBoundingClientRect(); return r.top <= mid && r.bottom >= mid; })[0] || allSections()[0];

		}

		if (!host) host = appendSection(el1(W.section.html, S.doc));

		if (!isFree(host) && !host.classList.contains('gsb-pin-stage')) {
			// A flowing layout: the new block goes into the flow, not pinned on top of it.
			var after = sel && sel !== host && host.contains(sel) && !canHold(sel) ? sel : null;
			var into = sel && canHold(sel) && role(sel) !== 'section' ? sel : null;
			if (!after && !into) {
				into = kids(host).filter(function (c) { return role(c) === 'container'; })[0] || null;
				if (!into) {
					into = el1(W.container.html, S.doc);
					host.appendChild(into);
				}
			}
			if (after) after.parentNode.insertBefore(node, after.nextElementSibling);
			else into.appendChild(node);
			S.roleCache = new WeakMap();
			commit();
			select(node, { force: true });
			if (S.left) closeLeft();
			if (src.key && W[src.key] && W[src.key].after) AFTER[W[src.key].after](node);
			return;
		}

		pinTo(node, host);

		defaultWidth(node, host);

		var hr = host.getBoundingClientRect();

		var n = Array.prototype.filter.call(host.children, isAbs).length;

		var top = clamp(S.win.innerHeight / 2 - hr.top - 40, 24, Math.max(24, hr.height - 140)) + (n % 5) * 18;

		node.style.setProperty(bpKey('left'), Math.round(hr.width * 0.08 + (n % 5) * 18) + 'px');

		node.style.setProperty(bpKey('top'), Math.round(top) + 'px');

		finishAbs(node);

		S.roleCache = new WeakMap();

		commit();

		select(node, { force: true });

		if (S.left) closeLeft();

		if (src.key && W[src.key] && W[src.key].after) AFTER[W[src.key].after](node);

	}

	function addSection() {

		var sec = appendSection(el1(W.section.html, S.doc));

		commit();

		select(sec, { force: true });

		setTimeout(function () { canvasScrollTo(canvasScrollY() + sec.getBoundingClientRect().top - 60, true); }, 60);

	}



	/* ---------------------------------------------------------------- overlay interactions: handles, chip drag, toolbar */

	function wireOverlay() {

		var ov = $('.gsb-ov', app);

		ov.addEventListener('pointerdown', function (e) {

			var spg = e.target.closest('.gsb-sp-grip');

			if (spg && S.sel) { e.preventDefault(); startSpacing(spg.getAttribute('data-sp'), e); return; }

			var h = e.target.closest('.gsb-h-handle');

			var tag = e.target.closest('[data-ov="drag"]');

			if (h && S.sel) { e.preventDefault(); startResize(h.getAttribute('data-h'), e); return; }

			if (tag && S.sel) {

				e.preventDefault();

				var el = S.sel, start = { x: e.clientX, y: e.clientY }, began = false;

				var move = function (ev) {

					if (!began && Math.hypot(ev.clientX - start.x, ev.clientY - start.y) > 4) { began = true; beginDrag({ el: el, label: nameOf(el), role: dragRole(el) }, ev, false); }

					if (began) dragMove(ev.clientX, ev.clientY, false, ev);

				};

				parentGesture(move, function (ev) { if (began) { if (ev) dragEnd(ev.clientX, ev.clientY, false, ev); else cancelDrag(); } });

			}

		});

		ov.addEventListener('pointerdown', function (e) { if (e.target.closest('[data-ov="menu"]')) e.stopPropagation(); }, true);

		ov.addEventListener('click', function (e) {

			var b = e.target.closest('[data-ov]');

			if (!b || !S.sel) return;

			var a = b.getAttribute('data-ov');

			if (a === 'parent') selectParent();

			else if (a === 'dup') duplicate();

			else if (a === 'fit') fitContent(S.sel);

			else if (a === 'li-add') addListItem(listOf(S.sel));

			else if (a === 'li-del') removeListItem(listOf(S.sel));

			else if (a === 'del') removeSel();

			else if (a === 'menu') { var r = b.getBoundingClientRect(); contextMenu(r.left, r.bottom + 6, 'block-menu'); }

			else if (a === 'quick') { openQuick(b); b.classList.toggle('is-on', !!QUICK); }

			else if (a === 'media') pickMedia(S.sel);

			else if (a === 'motion') openMotion(S.sel);

			else if (a === 'add-section') { openLeft('patterns'); toast('Pick a pattern or drag one onto the page'); }

		});

		ov.addEventListener('dblclick', function (e) { if (e.target.closest('[data-ov="drag"]') && S.sel) startEditing(S.sel); });

	}



	function startResize(h, e) {

		var el = S.sel;

		var r0 = el.getBoundingClientRect();

		var par = el.parentElement, free = isAbs(el);

		var pw = par.getBoundingClientRect().width;

		var k = role(el);

		var useMin = !/^(image|video|embed|spacer|gallery|shape|icon)$/.test(kind(el));
		// 2026-12-02 (owner: resizing containers collapsed them): in a row the others are width 100% and shrink, so a box
		// dragged to 460 px was squeezed to under 300. A resized box in a row keeps its size (% of the row, no shrinking).
		var pcs = par && S.win.getComputedStyle(par);
		var inRow = !free && k !== 'section' && !!pcs && /flex/.test(pcs.display) && !/column/.test(pcs.flexDirection);
		if (!free && pcs) pw = Math.max(1, pw - (parseFloat(pcs.paddingLeft) || 0) - (parseFloat(pcs.paddingRight) || 0) - (parseFloat(pcs.borderLeftWidth) || 0) - (parseFloat(pcs.borderRightWidth) || 0));

		var iconFont = kind(el) === 'icon' ? (parseFloat(getComputedStyle0(el, 'font-size')) || 0) : 0;

		var hProp = useMin ? 'min-height' : 'height';

		// A fixed height (the Integration Hub hero is height: 100svh) beats any min-height, so dragging only changed

		// min-height and the section never got shorter. When the element has its own height, drag that instead.

		var ownH = useMin ? (ownS(el, 'height') || el.style.getPropertyValue('height').trim()) : '';

		if (ownH && ownH !== 'auto') hProp = 'height';

		var minPx = hProp === 'height' && useMin ? (parseFloat(getComputedStyle0(el, 'min-height')) || 0) : 0;

		// A section is sized by its minimum height: a fixed height clipped the content whenever it needed more room

		// (a title wrapping on a narrower screen, phones). Start from the current height so nothing jumps.

		if (k === 'section' && hProp === 'height') {

			el.style.setProperty(bpKey('min-height'), Math.round(r0.height) + 'px');

			if (S.dev === 'd') el.style.removeProperty('height'); else el.style.setProperty(bpKey('height'), 'auto');

			hProp = 'min-height'; minPx = 0;

		}

		var ratio = r0.width / Math.max(1, r0.height);

		var lockRatio = kind(el) === 'image' || kind(el) === 'video';

		if (free && S.dev === 'd') unanchorAbs(el);

		var startL = free ? (parseFloat(getComputedStyle0(el, 'left')) || 0) : 0, startT = free ? (parseFloat(getComputedStyle0(el, 'top')) || 0) : 0;

		RS = { on: true, label: '' };

		var sx = e.clientX, sy = e.clientY;

		var move = function (ev) {

			var dx = (ev.clientX - sx) / (S.scale || 1), dy = (ev.clientY - sy) / (S.scale || 1);

			if (!RS.moved && Math.hypot(ev.clientX - sx, ev.clientY - sy) < 3) return;

			if (!RS.moved) app.classList.add('is-dragging');

			RS.moved = true;

			var w = r0.width, hh = r0.height;

			if (h.indexOf('e') > -1) w = r0.width + dx;

			if (h.indexOf('w') > -1) w = r0.width - dx;

			if (h.indexOf('s') > -1) hh = r0.height + dy;

			if (h.indexOf('n') > -1) hh = r0.height - dy;

			w = Math.max(16, w); hh = Math.max(8, hh);

			if ((lockRatio && !ev.shiftKey || !lockRatio && ev.shiftKey) && h.length === 2) hh = w / ratio;

			var label = [];

			if (h !== 'n' && h !== 's') {

				if (inRow) w = Math.min(w, pw);
				var pct = w / pw * 100, snapPct = [25, 33.333, 50, 66.667, 75, 100].filter(function (p) { return Math.abs(p - pct) < 1.2; })[0];

				var wv = snapPct ? round(snapPct, 2) + '%' : Math.round(w) + 'px';

				if (!snapPct && (free || inRow || /%$/.test(ownS(el, 'width')))) wv = round(pct, 1) + '%';

				el.style.setProperty(bpKey('width'), wv);

				if (w > r0.width) liftWidthCap(el);

				if (!free && k !== 'section' && el.style.flex && S.dev === 'd') el.style.removeProperty('flex');
				if (inRow) el.style.setProperty(bpKey('flex-shrink'), '0');

				label.push(wv);

			}

			if (h !== 'e' && h !== 'w') {

				el.style.setProperty(bpKey(hProp), Math.round(hh) + 'px');

				if (minPx > hh) el.style.setProperty(bpKey('min-height'), Math.round(hh) + 'px');

				// A full-height column inside (hero layouts: height 100% + its own min-height) follows the section, so its

				// content stays bottom-aligned at the new size instead of being clipped or leaving a gap.

				if (k === 'section') Array.prototype.forEach.call(el.children, function (c) {

					if (c.getAttribute('data-gsb') !== 'container' || isAbs(c) || !/100%/.test(c.style.getPropertyValue('height'))) return;

					c.style.setProperty(bpKey('min-height'), Math.round(hh) + 'px');

				});

				label.push(Math.round(hh) + 'px');

			}

			if (iconFont && h.length === 2) el.style.setProperty(bpKey('font-size'), Math.max(8, Math.round(iconFont * Math.min(w / Math.max(1, r0.width), hh / Math.max(1, r0.height)))) + 'px');

			if (free && h.indexOf('w') > -1) el.style.setProperty(bpKey('left'), round((startL + (r0.width - w)) / pw * 100, 2) + '%');

			if (free && h.indexOf('n') > -1) el.style.setProperty(bpKey('top'), Math.round(startT + (r0.height - hh)) + 'px');

			RS.label = label.join(' × ');

			drawOverlay();

		};

		parentGesture(move, function () {

			var moved = RS.moved;

			RS = { on: false };

			app.classList.remove('is-dragging');

			if (moved && isAbs(el)) finishAbs(el);

			if (!moved) {

				var now = Date.now(), lc = S.lastHandleClick;

				S.lastHandleClick = { h: h, el: el, t: now };

				if ((h === 's' || h === 'n') && lc && lc.h === h && lc.el === el && now - lc.t < 450) { S.lastHandleClick = null; fitContent(el); return; }

				drawOverlay();

				return;

			}

			commit();

			renderRight();

		});

	}

	function getComputedStyle0(el, p) { return S.win.getComputedStyle(el).getPropertyValue(p); }

	/* A width limit beat the new width (owner 2026-12-29: dragging the pricing title wider changed the % label but not
	   the box; the page's stylesheet has h1 { max-width: 14ch }). When a max-width is what holds the box back, it is
	   switched off for the screen size being edited, so the width just given is the width shown. "100%" is left alone:
	   that limit only keeps pictures and blocks inside their parent. Returns true when the limit was lifted. */
	function liftWidthCap(el) {
		var mw = getComputedStyle0(el, 'max-width');
		if (!mw || mw === 'none' || mw === '100%') return false;
		var key = bpKey('max-width'), prev = el.style.getPropertyValue(key), pri = el.style.getPropertyPriority(key);
		var w1 = el.getBoundingClientRect().width;
		el.style.setProperty(key, 'none');
		if (el.getBoundingClientRect().width > w1 + 0.5) return true;
		if (prev) el.style.setProperty(key, prev, pri); else el.style.removeProperty(key);
		return false;
	}



	/* ---------------------------------------------------------------- spacing handles + fit (owner 2026-11-30: extra space in sections could not be removed) */

	/** Padding (green) and margin (orange) zones on the selected element, each with a grip to drag. */

	function spacingMarkup(el) {

		if (!el || !S.win || kind(el) === 'spacer' || role(el) === 'atomic') return '';

		var cs = S.win.getComputedStyle(el), k = S.scale || 1, h = '';

		function n(p) { return Math.max(0, parseFloat(cs.getPropertyValue(p)) || 0) * k; }

		var pt = n('padding-top'), pr = n('padding-right'), pb = n('padding-bottom'), pl = n('padding-left');

		var mt = Math.max(0, (parseFloat(cs.marginTop) || 0) * k), mb = Math.max(0, (parseFloat(cs.marginBottom) || 0) * k);

		function zone(cls, st) { return '<div class="gsb-sp ' + cls + '" style="' + st + '"></div>'; }

		function grip(sp, dir, st, what) { return '<span class="gsb-sp-grip ' + dir + (sp.charAt(0) === 'm' ? ' is-mar' : '') + '" data-sp="' + sp + '" style="' + st + '" title="Drag to change ' + what + ' (Alt: both sides, Shift: steps of 8)"></span>'; }

		if (pt) h += zone('is-pad', 'left:0;right:0;top:0;height:' + pt + 'px');

		if (pb) h += zone('is-pad', 'left:0;right:0;bottom:0;height:' + pb + 'px');

		if (pl) h += zone('is-pad', 'left:0;top:' + pt + 'px;bottom:' + pb + 'px;width:' + pl + 'px');

		if (pr) h += zone('is-pad', 'right:0;top:' + pt + 'px;bottom:' + pb + 'px;width:' + pr + 'px');

		// Sections and containers always get padding grips; other widgets only where there is space to trim.

		var box = role(el) === 'section' || role(el) === 'container';

		if (box || pt) h += grip('pt', 'is-h', 'left:calc(25% - 14px);top:' + (pt - 3) + 'px', 'the top padding');

		if (box || pb) h += grip('pb', 'is-h', 'left:calc(25% - 14px);bottom:' + (pb - 3) + 'px', 'the bottom padding');

		if (role(el) !== 'section') {

			if (box || pl) h += grip('pl', 'is-v', 'top:calc(25% - 14px);left:' + (pl - 3) + 'px', 'the left padding');

			if (box || pr) h += grip('pr', 'is-v', 'top:calc(25% - 14px);right:' + (pr - 3) + 'px', 'the right padding');

		}

		if (!isAbs(el)) {

			if (mt) h += zone('is-mar', 'left:0;right:0;bottom:100%;height:' + mt + 'px');

			if (mb) h += zone('is-mar', 'left:0;right:0;top:100%;height:' + mb + 'px');

			if (mt) h += grip('mt', 'is-h', 'left:calc(62% - 14px);top:' + (-mt - 3) + 'px', 'the space above (margin)');

			if (mb) h += grip('mb', 'is-h', 'left:calc(62% - 14px);bottom:' + (-mb - 3) + 'px', 'the space below (margin)');

		}

		return h;

	}

	function startSpacing(sp, e) {

		var el = S.sel;

		if (!el) return;

		var prop = sp.charAt(0) === 'p' ? 'padding' : 'margin';

		var s = { t: 'top', r: 'right', b: 'bottom', l: 'left' }[sp.charAt(1)];

		var opp = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' }[s];

		var cs = S.win.getComputedStyle(el), start = {}, orig = {};

		['top', 'right', 'bottom', 'left'].forEach(function (x) { start[x] = Math.round(parseFloat(cs.getPropertyValue(prop + '-' + x)) || 0); orig[x] = el.style.getPropertyValue(prop + '-' + x); });

		// Padding grows as its grip moves into the element; margin grows as its grip moves away from it.

		var dir = ({ top: 1, bottom: -1, left: 1, right: -1 })[s] * (prop === 'margin' ? -1 : 1);

		var vert = s === 'top' || s === 'bottom';

		var sx = e.clientX, sy = e.clientY;

		RS = { on: true, sp: true, label: '' };

		var move = function (ev) {

			if (!RS.moved && Math.hypot(ev.clientX - sx, ev.clientY - sy) < 3) return;

			if (!RS.moved) app.classList.add('is-dragging');

			RS.moved = true;

			var d = (vert ? ev.clientY - sy : ev.clientX - sx) / (S.scale || 1) * dir;

			var v = start[s] + d;

			v = ev.shiftKey ? Math.round(v / 8) * 8 : Math.round(v);

			v = prop === 'padding' ? Math.max(0, v) : Math.max(-400, v);

			var vals = { top: start.top, right: start.right, bottom: start.bottom, left: start.left };

			vals[s] = v;

			if (ev.altKey) vals[opp] = v;

			if (S.dev === 'd') {

				el.style.setProperty(prop + '-' + s, v + 'px');

				if (ev.altKey) el.style.setProperty(prop + '-' + opp, v + 'px');

				else if (orig[opp]) el.style.setProperty(prop + '-' + opp, orig[opp]);

				else el.style.removeProperty(prop + '-' + opp);

			} else el.style.setProperty(bpKey(prop), [vals.top, vals.right, vals.bottom, vals.left].map(function (x) { return x + 'px'; }).join(' '));

			RS.label = (prop === 'padding' ? 'Padding ' : 'Margin ') + (ev.altKey ? s + ' + ' + opp : s) + ': ' + v + 'px';

			drawOverlay();

		};

		parentGesture(move, function () {

			var moved = RS.moved;

			RS = { on: false };

			app.classList.remove('is-dragging');

			if (!moved) { drawOverlay(); return; }

			commit();

			renderRight();

		});

	}

	/** Shrink a section or container to its content: drops a fixed height / min-height (keeping room for freely placed items). */

	function fitContent(el) {

		if (!el) return;

		var h0 = el.getBoundingClientRect().height;

		['height', 'min-height'].forEach(function (p) {

			if (S.dev === 'd') el.style.removeProperty(p);

			else el.style.setProperty(bpKey(p), p === 'height' ? 'auto' : '0px');

		});

		// A height or min-height from the page's own CSS (a hero at 100vh) also holds the space open: override it.

		var cs = S.win.getComputedStyle(el);

		if ((parseFloat(cs.minHeight) || 0) > 0) el.style.setProperty(bpKey('min-height'), '0px');

		var hA = el.getBoundingClientRect().height;

		el.style.setProperty(bpKey('height'), 'auto');

		if (el.getBoundingClientRect().height >= hA - 0.5 && S.dev === 'd') el.style.removeProperty('height');

		var er = el.getBoundingClientRect(), need = 0;

		Array.prototype.forEach.call(el.children, function (c) {

			if (!role(c) || !isAbs(c)) return;

			var cr = c.getBoundingClientRect();

			need = Math.max(need, cr.bottom - er.top);

		});

		if (need) {

			need = Math.ceil(need + (parseFloat(getComputedStyle0(el, 'padding-bottom')) || 0));

			if (need > er.height) el.style.setProperty(bpKey('min-height'), need + 'px');

		}

		if (!el.getAttribute('style')) el.removeAttribute('style');

		commit();

		drawOverlay();

		renderRight();

		var h1 = el.getBoundingClientRect().height;

		toast(h1 < h0 - 1 ? 'Fitted to the content: ' + Math.round(h0 - h1) + 'px of empty height removed. Drag the green bars to trim padding.' : 'Already fits its content. The green bars on the selection trim its padding.');

	}



	/* =========================================================================================

	 * Right panel: Page settings + Block inspector

	 * ======================================================================================= */

	var openSecs = { content: true, gamstyle: true, gaestyle: true, layout: true, size: false, spacing: false, type: false, bg: false, border: false, effects: false, anim: false, adv: false };

	function renderRight() {

		if (QUICK && (!S.sel || !S.sel.isConnected)) closeQuick();

		else if (QUICK && QUICK.el !== S.sel) openQuick(null, { rebuild: true });

		else if (QUICK && !quickBusy()) quickShow(QUICK.cur, true);

		if (!app.classList.contains('is-page')) return;

		var body = $('.gsb-right-body', app);

		var keepScroll = body.scrollTop;

		S.rightTab = 'page';

		renderPage(body);

		body.scrollTop = keepScroll;

	}



	/* ---------------------------------------------------------------- page tab */

	function renderTemplatePage(body) {

		var area = C.templateArea ? C.templateArea.charAt(0).toUpperCase() + C.templateArea.slice(1) : '';

		body.innerHTML = '<div class="gsb-f gsb-title-f"><label>' + esc(TL) + '</label><div class="gsb-title-in" style="pointer-events:none">' + esc(wpTitle()) + '</div></div>' +

			'<div class="gsb-rows">' +

			row('Type', '<span class="val">' + esc(TL) + '</span>') +

			(area ? row('Area', '<span class="val">' + esc(area) + '</span>') : '') +

			row('ID', '<span class="val mono">' + esc(C.templateId) + '</span>') +

			row('Source', '<span class="val">' + (C.templateSource === 'custom' ? 'Customised' : 'Theme file') + '</span>') +

			'</div><div class="gsb-btn-row"><a class="gsb-mini-btn" href="' + esc(C.blockEditor) + '">Open in the site editor</a></div>' +

			'<p class="gsb-hint" style="margin-top:12px">Saving stores your version of this ' + esc(TL.toLowerCase()) + '. WordPress blocks (header and footer parts, Page content, queries) show as live previews you can move or edit as HTML.</p>';

	}

	/* A category description (page=gsb-term): name and links only; the rest is edited in the category popup. */
	function renderTermPage(body) {
		var one = (C.termLabel || 'Category').toLowerCase();
		body.innerHTML = '<div class="gsb-f gsb-title-f"><label>' + esc(C.termLabel || 'Category') + '</label><div class="gsb-title-in" style="pointer-events:none">' + esc(wpTitle()) + '</div></div>' +
			'<div class="gsb-rows">' +
			row('Shows on', C.permalink ? '<a class="val" href="' + esc(C.permalink) + '" target="_blank" rel="noopener">The ' + esc(one) + ' page</a>' : '<span class="val">The ' + esc(one) + ' page</span>') +
			(typeof C.termCount === 'number' ? row('Products', '<span class="val">' + C.termCount + '</span>') : '') +
			'</div><div class="gsb-btn-row"><a class="gsb-mini-btn" href="' + esc(C.listUrl) + '">' + esc(C.backLabel || 'Back') + '</a></div>' +
			'<p class="gsb-hint" style="margin-top:12px">This is the ' + esc(one) + '’s description. On its store page it shows full width between the title and the products, as it does here. The name, image and parent are edited in the ' + esc(one) + ' popup.</p>';
	}
	function renderPage(body) {

		if (C.mode === 'template') { renderTemplatePage(body); return; }
		if (C.mode === 'term') { renderTermPage(body); return; }

		var st = statusInfo();

		var thumbInput = $('#_thumbnail_id');

		var hasThumb = !!thumbInput;

		var thumbUrl = S.thumbUrl !== undefined ? S.thumbUrl : (C.thumb ? C.thumb.url : '');

		var html = '<div class="gsb-f gsb-title-f"><label>Title</label><input type="text" class="gsb-title-in" placeholder="' + esc(titlePh) + '" value="' + esc(wpTitle()) + '" autocomplete="off"></div>';

		if (hasThumb) {

			html += '<button type="button" class="gsb-feat" data-pg="thumb">' + (thumbUrl ? '<img src="' + esc(thumbUrl) + '" alt=""><span class="rm" data-pg="thumb-rm">Remove</span>' : '<span>' + ic('image') + '<strong>' + (isProduct ? 'Set product image' : 'Set featured image') + '</strong><small>' + (isProduct ? 'Square, at least 800 px' : 'Drop an image or click to choose') + '</small></span>') + '</button>';

		}

		html += '<div class="gsb-rows">';

		html += row('Status', '<button type="button" class="val status' + (st.published ? ' pub' : '') + '" data-pg="publish-box">' + esc(st.label || st.status) + '</button>');

		html += row('Publish', '<button type="button" class="val" data-pg="publish-box">' + esc((($('#timestamp') || {}).textContent || 'Immediately').replace(/^\s*(Publish immediately|Publish|Published on|Scheduled for)\s*:?\s*(on:)?\s*/i, '').trim() || 'Immediately') + '</button>');

		var slug = ($('#post_name') || {}).value || ($('#editable-post-name-full') || {}).textContent || C.postId;

		html += row('Slug', '<button type="button" class="val mono" data-pg="pop:#post_name">/' + esc(slug) + '</button>');

		var au = $('#post_author_override');

		if (au) html += row('Author', '<button type="button" class="val" data-pg="pop:#post_author_override">' + esc(au.options[au.selectedIndex] ? au.options[au.selectedIndex].text : C.user) + '</button>');

		var tp = $('#page_template');

		html += row('Template', '<button type="button" class="val"' + (tp ? ' data-pg="pop:#page_template"' : '') + '>' + esc(tp && tp.options[tp.selectedIndex] ? tp.options[tp.selectedIndex].text : (isProduct ? 'Single product' : TL + 's')) + '</button>');

		var cm = $('#comment_status');

		if (cm) html += row('Discussion', '<button type="button" class="val" data-pg="toggle:#comment_status">' + (cm.checked ? 'Open' : 'Closed') + '</button>');

		if (C.revisions && !C.revisions.off) html += row('Revisions', C.revisions.count ? '<a class="val" href="' + esc(C.revisions.url) + '">' + C.revisions.count + ' · Browse</a>' : '<span class="val" style="color:var(--b-muted)">None yet</span>');

		var pa = $('#parent_id');

		if (pa) html += row('Parent', '<button type="button" class="val" data-pg="pop:#parent_id">' + esc(pa.options[pa.selectedIndex] && pa.value ? pa.options[pa.selectedIndex].text.trim() : 'None') + '</button>');

		html += '</div>';

		if (C.framing && hasThumb) html += acc('framing', 'Image framing', '<div class="gsb-frames"></div><p class="gsb-hint" style="margin-top:10px">Drag the picture inside each shape to choose which part stays in view there.</p>');

		html += acc('publish', 'Publish settings', '');

		// Re-rendering replaces the panel's HTML: move WordPress's boxes out first, or #submitdiv (and #publish) are destroyed

		// and Publish settings comes back empty (owner 2026-12-02, product 156344).

		if (WPX.hold) { if (WPX.sub) WPX.hold.appendChild(WPX.sub); WPX.side.forEach(function (m) { if (m.box) WPX.hold.appendChild(m.box); }); }

		body.innerHTML = html;

		// Publish settings: WordPress's own box (visibility, schedule, trash…).

		var sub = WPX.sub || $('#submitdiv');

		if (sub) { $('[data-acc="publish"] .bd', body).appendChild(sub); sub.style.display = ''; }

		WPX.side.forEach(function (m) {

			var a = el1(acc(m.id, m.title, ''));

			$('.bd', a).appendChild(m.box);

			body.appendChild(a);

		});

		if (C.framing && hasThumb) renderFraming($('.gsb-frames', body));

	}

	function row(label, val) { return '<div class="gsb-row"><span>' + esc(label) + '</span>' + val + '</div>'; }

	var accOpen = { publish: false };

	function acc(id, title, inner) { return '<div class="gsb-acc' + (accOpen[id] ? ' is-open' : '') + '" data-acc="' + esc(id) + '"><button type="button">' + esc(title) + ic('chev') + '</button><div class="bd">' + inner + '</div></div>'; }



	function wirePage() {

		var body = $('.gsb-right-body', app);

		body.addEventListener('input', function (e) {

			if (!e.target.classList.contains('gsb-title-in')) return;

			var t = $('#title');

			if (t) { t.value = e.target.value; t.dispatchEvent(new Event('input', { bubbles: true })); }

			S.dirty = S.dirty || e.target.value !== (C.title || '');

			refreshTop();

		});

		body.addEventListener('click', function (e) {

			if (S.rightTab !== 'page') return;

			var a = e.target.closest('.gsb-acc > button');

			if (a) { var box = a.parentNode; box.classList.toggle('is-open'); accOpen[box.getAttribute('data-acc')] = box.classList.contains('is-open'); return; }

			var b = e.target.closest('[data-pg]');

			if (!b) return;

			var act = b.getAttribute('data-pg');

			if (act === 'thumb-rm') { e.stopPropagation(); $('#_thumbnail_id').value = '-1'; S.thumbUrl = ''; markDirty(); renderRight(); return; }

			if (act === 'thumb') {

				media({ title: isProduct ? 'Product image' : 'Featured image', type: 'image' }, function (att) { $('#_thumbnail_id').value = att.id; S.thumbUrl = (att.sizes && att.sizes.large ? att.sizes.large.url : att.url); C.thumb = { id: att.id, url: S.thumbUrl }; markDirty(); renderRight(); });

				return;

			}

			if (act === 'publish-box') { accOpen.publish = true; renderRight(); var p = $('[data-acc="publish"]', body); if (p) p.scrollIntoView({ behavior: 'smooth' }); return; }

			if (act.indexOf('toggle:') === 0) { var cb = $(act.slice(7)); cb.checked = !cb.checked; markDirty(); renderRight(); return; }

			if (act.indexOf('pop:') === 0) {

				var ctl = $(act.slice(4));

				if (!ctl) return;

				var r = b.getBoundingClientRect();

				var home = ctl.parentNode, next = ctl.nextSibling;

				var pop = popover(r.right - 300, r.bottom + 6, '', true);

				pop.style.width = '300px';

				pop.appendChild(ctl);

				ctl.style.width = '100%';

				ctl.focus();

				pop.onclose = function () { home.insertBefore(ctl, next); markDirty(); renderRight(); };

				ctl.addEventListener('change', function () { closePop(); }, { once: true });

			}

		});

	}

	function markDirty() { S.dirty = true; refreshTop(); }



	// Natural sizes of the framing images (the drag maps pointer pixels to the picture's overflow).

	var FR_DIMS = {};

	function frImgDims(u, cb) {

		if (FR_DIMS[u]) { cb(FR_DIMS[u]); return; }

		var im = new Image();

		im.onload = function () { FR_DIMS[u] = { w: im.naturalWidth, h: im.naturalHeight }; cb(FR_DIMS[u]); };

		im.src = u;

	}

	function renderFraming(box) {

		var val = {};

		try { val = JSON.parse(S.framing != null ? S.framing : (C.framing.value || '{}')) || {}; } catch (e) { val = {}; }

		var url = S.thumbUrl !== undefined ? S.thumbUrl : (C.thumb ? C.thumb.url : '');

		box.innerHTML = C.framing.shapes.map(function (s) {

			var e = val[s.key] || {};

			var x = e.x != null ? e.x : 0.5, y = e.y != null ? e.y : 0.5;

			return '<div class="fr" data-shape="' + s.key + '"><div style="aspect-ratio:' + s.ratio + ';background-image:url(' + esc(e.imgUrl || url) + ');background-position:' + (x * 100) + '% ' + (y * 100) + '%"><span class="focus" style="left:' + (x * 100) + '%;top:' + (y * 100) + '%"></span></div><div class="row2"><span>' + s.label + '</span><button type="button" data-fr="img">' + (e.img ? 'Own image ✓' : 'Other image') + '</button></div></div>';

		}).join('');

		function save() { S.framing = JSON.stringify(val); var inp = $('#gsb-image-framing'); inp.disabled = false; inp.value = S.framing; markDirty(); renderFraming(box); }

		// Owner 2026-11-26: drag the picture to place it (a click no longer moves it). Dragging right shows more of the

		// left side, like moving a photo in a frame; the arrow keys nudge it.

		function fit(v) { return Math.max(0, Math.min(1, v)); }

		$$('.fr > div', box).forEach(function (d) {

			var k = d.parentNode.getAttribute('data-shape');

			var u = (val[k] && val[k].imgUrl) || url;

			if (u) frImgDims(u, function () {});

			d.setAttribute('tabindex', '0');

			d.setAttribute('role', 'slider');

			d.setAttribute('aria-label', 'Image position for ' + d.parentNode.querySelector('.row2 span').textContent + '. Drag, or use the arrow keys.');

			function paint(x, y) {

				d.style.backgroundPosition = (x * 100) + '% ' + (y * 100) + '%';

				var f = d.querySelector('.focus'); if (f) { f.style.left = (x * 100) + '%'; f.style.top = (y * 100) + '%'; }

			}

			d.addEventListener('pointerdown', function (e) {

				if (e.button !== 0) return;

				e.preventDefault();

				var r = d.getBoundingClientRect(), e0 = val[k] || {}, sx = e.clientX, sy = e.clientY;

				var x0 = e0.x != null ? e0.x : 0.5, y0 = e0.y != null ? e0.y : 0.5, cur = { x: x0, y: y0 }, moved = false;

				// How far the picture overflows the frame (background-size: cover): the drag moves it by that much.

				var D = FR_DIMS[u], ovX = r.width, ovY = r.height;

				if (D) { var sc = Math.max(r.width / D.w, r.height / D.h); ovX = D.w * sc - r.width; ovY = D.h * sc - r.height; }

				try { d.setPointerCapture(e.pointerId); } catch (err) {}

				d.classList.add('is-dragging');

				function mv(ev) {

					var dx = ev.clientX - sx, dy = ev.clientY - sy;

					if (Math.abs(dx) + Math.abs(dy) > 2) moved = true;

					cur.x = ovX > 1 ? fit(x0 - dx / ovX) : x0;

					cur.y = ovY > 1 ? fit(y0 - dy / ovY) : y0;

					paint(cur.x, cur.y);

				}

				function up() {

					d.removeEventListener('pointermove', mv);

					d.removeEventListener('pointerup', up);

					d.removeEventListener('pointercancel', up);

					d.classList.remove('is-dragging');

					if (moved) { val[k] = Object.assign(val[k] || {}, { x: round(cur.x, 3), y: round(cur.y, 3) }); save(); }

				}

				d.addEventListener('pointermove', mv);

				d.addEventListener('pointerup', up);

				d.addEventListener('pointercancel', up);

			});

			d.addEventListener('keydown', function (e) {

				var step = e.shiftKey ? 0.1 : 0.02, dx = 0, dy = 0;

				if (e.key === 'ArrowLeft') dx = -step; else if (e.key === 'ArrowRight') dx = step; else if (e.key === 'ArrowUp') dy = -step; else if (e.key === 'ArrowDown') dy = step; else return;

				e.preventDefault();

				var e0 = val[k] || {};

				val[k] = Object.assign(val[k] || {}, { x: round(fit((e0.x != null ? e0.x : 0.5) + dx), 3), y: round(fit((e0.y != null ? e0.y : 0.5) + dy), 3) });

				save();

				var again = $('.fr[data-shape="' + k + '"] > div', box); if (again) again.focus();

			});

		});

		$$('[data-fr="img"]', box).forEach(function (b) {

			b.addEventListener('click', function () {

				var k = b.closest('.fr').getAttribute('data-shape');

				if (val[k] && val[k].img) { delete val[k].img; delete val[k].imgUrl; save(); return; }

				media({ title: 'Image for this shape', type: 'image' }, function (att) { val[k] = Object.assign(val[k] || {}, { img: att.id, imgUrl: att.url }); save(); });

			});

		});

	}



	/* ---------------------------------------------------------------- inspector */

	function renderInspector(body) {

		var el = S.sel;

		if (!el || !el.isConnected) {

			body.innerHTML = '<div class="gsb-noselect"><div class="big">' + ic('free') + '</div><strong>Nothing selected</strong>Click anything on the canvas to edit it. Drag widgets in from the <b>+</b> panel, or ask gend.me below.</div>';

			return;

		}

		var k = kind(el), r = role(el);

		var crumbs = [], p = el;

		while (p) { crumbs.unshift(p); p = parentSel(p); }

		var h = '<div class="gsb-insp-head"><div class="kind ' + (r === 'section' ? 'section' : r === 'container' ? 'container' : '') + '">' + ic(KIND_ICON[k] || 'block') + '</div><div class="nm"><input type="text" data-in="name" value="' + esc(nameOf(el)) + '" aria-label="Layer name"><small>' + esc(KIND_LABEL[k] || k) + ' · &lt;' + el.tagName.toLowerCase() + '&gt;</small></div></div>';

		h += '<div class="gsb-crumbs">' + crumbs.map(function (c, i) { return (i ? '<span>›</span>' : '') + '<button type="button" data-crumb="' + i + '">' + esc(nameOf(c).slice(0, 18)) + '</button>'; }).join('') + '</div>';

		if (S.dev !== 'd') h += '<div class="gsb-bpnote">' + ic(S.dev === 'm' ? 'phone' : 'tablet', 'sm') + 'Size, spacing, layout and type changes apply to ' + (S.dev === 'm' ? 'phones' : 'tablets and phones') + ' only.</div>';

		body.innerHTML = h;

		S.crumbs = crumbs;

		var tp = panelOf(el);

		if (tp) {

			var pn = document.createElement('div');

			pn.className = 'gsb-panelnote';

			var pname = nameOf(tp.panel) || tp.panel.id;

			pn.innerHTML = '<div><b>Opens a panel</b><small>' + esc(pname) + ' · hidden until a visitor opens it</small></div><button type="button">' + (panelShown(tp) ? 'Hide it' : 'Show it while editing') + '</button>';

			pn.querySelector('button').addEventListener('click', function () {

				var on = !panelShown(tp);

				showPanel(tp, on);

				if (on) { var r = tp.panel.getBoundingClientRect(); canvasScrollTo(canvasScrollY() + r.top - 120, true); }

				this.textContent = on ? 'Hide it' : 'Show it while editing';

			});

			body.appendChild(pn);

		}

		var add = function (id, title, fn) {

			var sec = document.createElement('div');

			sec.className = 'gsb-sec' + (openSecs[id] ? ' is-open' : '');

			sec.setAttribute('data-sec', id);

			sec.innerHTML = '<button type="button">' + esc(title) + ic('chev') + '</button><div class="bd"></div>';

			var bd = $('.bd', sec);

			fn(bd);

			if (bd.childNodes.length) body.appendChild(sec);

		};

		inspectorSections(el).forEach(function (x) { add(x[0], x[1], x[2]); });

	}

	/** Carousel settings: slides, layout, motion, controls, style. */
	function carControls(bd, root) {
		var slides = function () { return [].slice.call(root.children).filter(function (c) { return c.classList.contains('gs-car__slide'); }); };
		var redraw = function () { S.roleCache = new WeakMap(); changed(); bd.innerHTML = ''; carControls(bd, root); };
		var A = function (k, d) { return root.getAttribute('data-gs-car-' + k) || d; };
		var setA = function (k, v) { root.setAttribute('data-gs-car-' + k, v); changed(); };
		var setVar = function (k, v, unit) { if (v === '' || v === null) root.style.removeProperty(k); else root.style.setProperty(k, v + (unit || '')); changed(); };
		var head = function (t) { var x = document.createElement('div'); x.className = 'gsb-h'; x.textContent = t; x.style.margin = '14px 0 6px'; bd.appendChild(x); };
		bd.appendChild(hint('Each slide is a box you fill with any blocks (images, text, buttons): select a slide on the canvas, then add blocks to it. In the editor all slides show; visitors see the carousel.'));
		head('Slides');
		slides().forEach(function (sl, i) {
			var row = btnRow([btn('Slide ' + (i + 1) + ' - select', function () { select(sl, { force: true }); }), btn('Up', function () { if (i) { root.insertBefore(sl, slides()[i - 1]); redraw(); } }), btn('Down', function () { var nx = slides()[i + 1]; if (nx) { root.insertBefore(nx, sl); redraw(); } }), btn('Remove', function () { if (slides().length < 2) { toast('Keep at least one slide.'); return; } sl.remove(); redraw(); })]);
			bd.appendChild(row);
		});
		bd.appendChild(btnRow([btn('Add slide', function () { var l = slides(), last = l[l.length - 1], n = last.cloneNode(true); n.setAttribute('data-label', 'Slide ' + (l.length + 1)); root.insertBefore(n, last.nextSibling); redraw(); }, 'is-primary', 'plus'), btn('Add image slides from media', function () {
			if (!window.wp || !wp.media) { toast('The media library is not available here.'); return; }
			var fr = wp.media({ title: 'Choose images for slides', multiple: true, library: { type: 'image' } });
			fr.on('select', function () { fr.state().get('selection').each(function (att) { var u = att.get('url'), alt = att.get('alt') || ''; var n = el1('<div data-gsb="container" class="gsb-c gs-car__slide" data-label="Image"><img src="' + esc(u) + '" alt="' + esc(alt) + '" style="width:100%;height:100%;object-fit:cover;border-radius:inherit"></div>', S.doc); root.appendChild(n); }); redraw(); });
			fr.open();
		})]));
		head('Layout');
		[['per', 'Slides in view (desktop)'], ['per-t', 'Slides in view (tablet)'], ['per-m', 'Slides in view (phone)']].forEach(function (c) {
			bd.appendChild(selectCtl(c[1], [['1', '1'], ['1.2', '1 + a peek'], ['2', '2'], ['2.5', '2 + a peek'], ['3', '3'], ['4', '4'], ['5', '5']], A(c[0], '1'), function (v) { setA(c[0], v); }));
		});
		bd.appendChild(selectCtl('Slide height', [['auto', 'Fit the content'], ['240', '240 px'], ['320', '320 px'], ['420', '420 px'], ['520', '520 px'], ['70vh', '70% of the screen'], ['100vh', 'Full screen']], A('height', 'auto'), function (v) { setA('height', v); }));
		bd.appendChild(selectCtl('Align slides', [['start', 'Start'], ['center', 'Centre']], A('align', 'start'), function (v) { setA('align', v); }));
		head('Motion');
		bd.appendChild(selectCtl('Effect', [['slide', 'Slide'], ['fade', 'Fade'], ['zoom', 'Zoom fade'], ['coverflow', 'Coverflow']], A('effect', 'slide'), function (v) { setA('effect', v); }));
		bd.appendChild(toggleCtl('Play by itself', A('auto', 'yes') === 'yes', function (on) { setA('auto', on ? 'yes' : 'no'); }));
		bd.appendChild(selectCtl('Time per slide', [['2500', '2.5 s'], ['4000', '4 s'], ['5000', '5 s'], ['7000', '7 s'], ['10000', '10 s']], A('int', '5000'), function (v) { setA('int', v); }));
		bd.appendChild(toggleCtl('Pause when the pointer is over it', A('pause', 'yes') === 'yes', function (on) { setA('pause', on ? 'yes' : 'no'); }));
		bd.appendChild(toggleCtl('Loop back to the start', A('loop', 'yes') === 'yes', function (on) { setA('loop', on ? 'yes' : 'no'); }));
		bd.appendChild(toggleCtl('Swipe and drag', A('swipe', 'yes') === 'yes', function (on) { setA('swipe', on ? 'yes' : 'no'); }));
		bd.appendChild(selectCtl('Transition speed', [['300', 'Fast'], ['550', 'Medium'], ['900', 'Slow']], A('speed', '550'), function (v) { setA('speed', v); }));
		head('Controls');
		bd.appendChild(toggleCtl('Arrows', A('arrows', 'yes') === 'yes', function (on) { setA('arrows', on ? 'yes' : 'no'); }));
		bd.appendChild(selectCtl('Arrow place', [['inside', 'On the slides'], ['outside', 'Beside the slides'], ['below', 'Below, with the dots']], A('arrowpos', 'inside'), function (v) { setA('arrowpos', v); }));
		bd.appendChild(selectCtl('Arrow style', [['circle', 'Circle'], ['square', 'Rounded square'], ['plain', 'Plain']], A('arrowstyle', 'circle'), function (v) { setA('arrowstyle', v); }));
		bd.appendChild(selectCtl('Position indicator', [['dots', 'Dots'], ['lines', 'Lines'], ['numbers', '1 / 5'], ['progress', 'Progress bar'], ['thumbs', 'Thumbnails'], ['none', 'None']], A('dots', 'dots'), function (v) { setA('dots', v); }));
		head('Style');
		[['--gsx-gap', 'Space between slides', 0, 64, 2, 'px'], ['--gsx-r', 'Slide corners', 0, 48, 1, 'px'], ['--gsx-as', 'Arrow size', 28, 72, 2, 'px']].forEach(function (c) {
			var lab = document.createElement('div'); lab.className = 'gsb-lab'; lab.textContent = c[1]; bd.appendChild(lab);
			bd.appendChild(bgRangeCtl(c[1], parseFloat(root.style.getPropertyValue(c[0])) || '', c[2], c[3], c[4], c[5], function (v) { setVar(c[0], v, c[5]); }));
		});
		[['--gsx-ab', 'Arrow background'], ['--gsx-af', 'Arrow colour'], ['--gsx-dot', 'Indicator'], ['--gsx-dota', 'Active indicator']].forEach(function (c) {
			bd.appendChild(colorCtl(root, c[0], c[1], { get: function () { return root.style.getPropertyValue(c[0]).trim(); }, set: function (v) { setVar(c[0], v); } }));
		});
	}

	/** Animated text: effect and options on a heading or text (data-gsx-text…), run by the site's runtime. */
	function textAnimControls(bd, el) {
		var A = function (k, d) { return el.getAttribute('data-gsx-' + k) || d; };
		var setA = function (k, v) { if (v === '' || v == null) el.removeAttribute('data-gsx-' + k); else el.setAttribute('data-gsx-' + k, v); changed(); };
		var fx = A('text', '');
		bd.appendChild(selectCtl('Effect', [['', 'None'], ['typewriter', 'Typewriter'], ['words', 'Words fade in'], ['letters', 'Letters rise'], ['blur', 'Blur in'], ['shimmer', 'Gradient shimmer'], ['highlight', 'Marker highlight'], ['rotate', 'Rotating words'], ['counter', 'Count up numbers'], ['wave', 'Wave'], ['glitch', 'Glitch']], fx, function (v) { setA('text', v); bd.innerHTML = ''; textAnimControls(bd, el); }));
		if (!fx) { bd.appendChild(hint('Pick an effect: it plays on the site when the text comes into view.')); return; }
		if (fx === 'rotate') bd.appendChild(textCtl('Words to rotate (split with |)', A('words', ''), function (v) { setA('words', v); }, { ph: 'faster|smarter|together' }));
		if (fx === 'rotate') bd.appendChild(hint('The last word of the text is swapped with these, in turn.'));
		bd.appendChild(selectCtl('Speed', [['slow', 'Slow'], ['', 'Medium'], ['fast', 'Fast']], A('speed', ''), function (v) { setA('speed', v); }));
		bd.appendChild(selectCtl('Delay before it starts', [['', 'None'], ['200', '0.2 s'], ['500', '0.5 s'], ['1000', '1 s'], ['2000', '2 s']], A('delay', ''), function (v) { setA('delay', v); }));
		bd.appendChild(selectCtl('Starts', [['', 'When it comes into view'], ['load', 'As soon as the page opens']], A('start', ''), function (v) { setA('start', v); }));
		if (['typewriter', 'rotate', 'shimmer', 'wave', 'glitch', 'counter', 'highlight'].indexOf(fx) !== -1) bd.appendChild(toggleCtl('Repeat', A('loop', fx === 'rotate' || fx === 'shimmer' || fx === 'wave' || fx === 'glitch' ? 'yes' : 'no') === 'yes', function (on) { setA('loop', on ? 'yes' : 'no'); }));
		if (['shimmer', 'highlight', 'typewriter', 'glitch'].indexOf(fx) !== -1) {
			bd.appendChild(colorCtl(el, '--gsx-c1', fx === 'highlight' ? 'Marker colour' : fx === 'typewriter' ? 'Caret colour' : 'Colour 1', { get: function () { return el.style.getPropertyValue('--gsx-c1').trim(); }, set: function (v) { if (v) el.style.setProperty('--gsx-c1', v); else el.style.removeProperty('--gsx-c1'); changed(); } }));
			if (fx === 'shimmer' || fx === 'glitch') bd.appendChild(colorCtl(el, '--gsx-c2', 'Colour 2', { get: function () { return el.style.getPropertyValue('--gsx-c2').trim(); }, set: function (v) { if (v) el.style.setProperty('--gsx-c2', v); else el.style.removeProperty('--gsx-c2'); changed(); } }));
		}
		bd.appendChild(btnRow([btn('Preview', function () {
			var R = window.GSB_LIVE && window.GSB_LIVE.ixRuntime;
			if (!R) { toast('Preview is not available here.'); return; }
			if (!S.win.gsxText) { var sc = S.doc.createElement('script'); sc.textContent = 'window.__gsxNoAuto=true;' + R; S.doc.head.appendChild(sc); }
			var keep = el.innerHTML;
			el.setAttribute('data-gsb-preview', '1');
			try { S.win.gsxText(el, true); } catch (e) {}
			setTimeout(function () { el.innerHTML = keep; el.removeAttribute('data-gsb-preview'); el.classList.remove('gsx-go', 'gsx-done'); drawOverlay(); }, 4500);
		}, 'is-primary', 'play')]));
	}

	/** Accordion / Tabs settings: items, behaviour and style (CSS variables --gsx-* on the block). */
	// Canvas Library charts (round 6c, 2026-12-07): a chart's numbers and look live in its data-gs-* attributes;
	// gend-society's chart module (assets/runtime/chart.js) draws them, here in the canvas too, as they change.
	function chartControls(bd, ch) {
		var A = function (n) { return ch.getAttribute('data-gs-' + n) || ''; };
		var set = function (n, v) { if (v === '' || v === null || v === undefined) ch.removeAttribute('data-gs-' + n); else ch.setAttribute('data-gs-' + n, v); changed(); };
		var timers = {};
		var later = function (n) { return function (v) { clearTimeout(timers[n]); timers[n] = setTimeout(function () { set(n, v); }, 350); }; };
		var tidy = function (v) { return String(v).split('\n').map(function (x) { return x.trim().replace(/\s*,\s*/g, ', ').replace(/,\s*$/, ''); }).filter(Boolean).join(' | '); };
		var type = A('chart') || 'bar';
		var redraw = function () { bd.innerHTML = ''; chartControls(bd, ch); };
		var multi = /^(bar|hbar|line|area|spark)$/.test(type), ring = /^(donut|pie)$/.test(type);
		bd.appendChild(selectCtl('Chart', [['bar', 'Bars'], ['hbar', 'Horizontal bars'], ['line', 'Line'], ['area', 'Area'], ['spark', 'Sparkline (no axes)'], ['donut', 'Donut'], ['pie', 'Pie'], ['gauge', 'Gauge (one number toward a goal)']], type, function (v) { set('chart', v); redraw(); }));
		bd.appendChild(textCtl(type === 'gauge' ? 'Value' : multi ? 'Numbers (one line for each series)' : 'Numbers', A('values').split('|').map(function (x) { return x.trim(); }).join('\n'), function (v) { later('values')(tidy(v)); }, { area: multi, rows: 3, ph: type === 'gauge' ? '72' : '12, 18, 9, 24' }));
		if (type !== 'gauge') bd.appendChild(hint('Separate numbers with commas, and write 1200 rather than 1,200.'));
		if (type !== 'gauge') bd.appendChild(textCtl(ring ? 'Slice names' : 'Labels', A('labels'), later('labels'), { ph: ring ? 'Direct, Search, Social' : 'Jan, Feb, Mar, Apr' }));
		if (multi) bd.appendChild(textCtl('Series names', A('series'), later('series'), { ph: 'This year, Last year' }));
		if (type === 'gauge') bd.appendChild(textCtl('Goal', A('max'), later('max'), { ph: '100' }));
		if (type === 'gauge' || type === 'donut') bd.appendChild(textCtl('Words under the number', A('center'), later('center'), { ph: type === 'gauge' ? 'of 100' : 'Total' }));
		bd.appendChild(textCtl('Before each number', A('before'), later('before'), { ph: '$' }));
		bd.appendChild(textCtl('After each number', A('after'), later('after'), { ph: '%' }));
		bd.appendChild(selectCtl('Colours', [['', 'Brand colours'], ['mono', 'One colour in steps'], ['accent', 'Accent colours']], A('colors'), function (v) { set('colors', v); }));
		var tg = function (label, n, def) {
			var cur = A(n), on = cur === '' ? def : !/^(no|0|false|off)$/i.test(cur);
			bd.appendChild(toggleCtl(label, on, function (v) { set(n, v === def ? '' : (v ? 'yes' : 'no')); }));
		};
		if (/^(bar|hbar)$/.test(type)) tg('Stack the series', 'stack', false);
		if (/^(line|area|spark)$/.test(type)) tg('Smooth curve', 'smooth', true);
		if (type === 'line') tg('Dots on the points', 'dots', true);
		if (/^(bar|hbar|line|area)$/.test(type)) tg('Show the numbers', 'show-values', type === 'hbar');
		if (/^(bar|line|area)$/.test(type)) tg('Grid lines', 'grid', true);
		if (multi && type !== 'spark' || ring) tg('Legend', 'legend', ring || A('values').indexOf('|') !== -1);
		tg('Short numbers (12.4k)', 'compact', false);
		if (type !== 'hbar') {
			var hNow = parseFloat(ch.style.getPropertyValue('--gs-chart-h')) || { spark: 56, donut: 220, pie: 220, gauge: 190 }[type] || 260;
			var hl = document.createElement('div'); hl.className = 'gsb-lab'; hl.textContent = 'Height'; bd.appendChild(hl);
			bd.appendChild(bgRangeCtl('Height', hNow, 40, 640, 10, 'px', function (v) { ch.style.setProperty('--gs-chart-h', v + 'px'); changed(); }));
		}
		bd.appendChild(textCtl('Name for screen readers', A('title'), later('title'), { ph: 'Monthly revenue, 2026' }));
		bd.appendChild(hint('Visitors see the numbers on hover, and screen readers get them as a table.'));
	}
	function ixControls(bd, root) {
		var acc = root.classList.contains('gs-acc');
		var nav = function () { return root.querySelector(':scope > .gs-tabs__nav'); };
		var items = function () { return [].slice.call(root.children).filter(function (c) { return c.classList.contains(acc ? 'gs-acc__item' : 'gs-tabs__panel'); }); };
		var btns = function () { var n = nav(); return n ? [].slice.call(n.querySelectorAll('.gs-tabs__btn')) : []; };
		var redraw = function () { S.roleCache = new WeakMap(); changed(); bd.innerHTML = ''; ixControls(bd, root); };
		var titleOf = function (i) { if (acc) { var hd = items()[i].querySelector(':scope > .gs-acc__head'); return hd ? hd.textContent : ''; } var b = btns()[i]; return b ? b.textContent : ''; };
		var setTitle = function (i, v) {
			if (acc) { var hd = items()[i].querySelector(':scope > .gs-acc__head'); if (hd) hd.textContent = v; }
			else { var b = btns()[i]; if (b) { var lb = b.querySelector('.gs-tabs__label'); if (lb) lb.textContent = v; else b.textContent = v; } items()[i].setAttribute('data-label', v); }
			changed();
		};
		var move = function (i, d) {
			var list = items(), j = i + d;
			if (j < 0 || j >= list.length) return;
			if (d < 0) root.insertBefore(list[i], list[j]); else root.insertBefore(list[j], list[i]);
			if (!acc) { var bl = btns(); if (d < 0) nav().insertBefore(bl[i], bl[j]); else nav().insertBefore(bl[j], bl[i]); }
			redraw();
		};
		var remove = function (i) {
			if (items().length < 2) { toast('Keep at least one.'); return; }
			items()[i].remove();
			if (!acc && btns()[i]) btns()[i].remove();
			redraw();
		};
		var add = function () {
			var list = items(), last = list[list.length - 1];
			var n = last.cloneNode(true), label = (acc ? 'New item ' : 'New tab ') + (list.length + 1);
			last.parentNode.insertBefore(n, last.nextSibling);
			if (acc) { var hd = n.querySelector(':scope > .gs-acc__head'); if (hd) hd.textContent = label; }
			else { var b = document.createElement('button'); b.type = 'button'; b.className = 'gs-tabs__btn'; b.textContent = label; nav().appendChild(b); n.setAttribute('data-label', label); }
			redraw();
		};
		var attr = function (k, v) { root.setAttribute(k, v); changed(); };
		var variant = function (v) { root.className = root.className.replace(acc ? /\bgs-acc--[\w-]+/g : /\bgs-tabs--[\w-]+/g, '').trim() + ' ' + (acc ? 'gs-acc--' : 'gs-tabs--') + v; changed(); };
		var curVariant = (root.className.match(acc ? /\bgs-acc--([\w-]+)/ : /\bgs-tabs--([\w-]+)/) || [])[1] || (acc ? 'separated' : 'pills');
		var cssVar = function (k) { return parseFloat(root.style.getPropertyValue(k)) || ''; };
		var setVar = function (k, v, unit) { if (v === '' || v === null) root.style.removeProperty(k); else root.style.setProperty(k, v + (unit || '')); changed(); };
		var head = function (t) { var x = document.createElement('div'); x.className = 'gsb-h'; x.textContent = t; x.style.margin = '14px 0 6px'; bd.appendChild(x); };

		bd.appendChild(hint(acc ? 'Each item is a title people click and a body you can fill with any blocks: select a body on the canvas, then add blocks to it.' : 'Each tab has a label and a panel you can fill with any blocks: select a panel on the canvas, then add blocks to it. In the editor every panel shows; visitors see one at a time.'));
		head(acc ? 'Items' : 'Tabs');
		items().forEach(function (it, i) {
			bd.appendChild(textCtl((acc ? 'Item ' : 'Tab ') + (i + 1), titleOf(i), function (v) { setTitle(i, v); }));
			var row = [btn('Up', function () { move(i, -1); }), btn('Down', function () { move(i, 1); }), btn('Remove', function () { remove(i); })];
			if (!acc) {
				// Owner 2026-12-01: an image on each tab.
				var tb = btns()[i];
				var timg = tb && tb.querySelector('.gs-tabs__img');
				row.push(btn(timg ? 'Change image' : 'Add image', function () {
					if (!window.wp || !wp.media) { toast('The media library is not available here.'); return; }
					var fr = wp.media({ title: 'Image for this tab', multiple: false, library: { type: 'image' } });
					fr.on('select', function () {
						var att = fr.state().get('selection').first();
						if (!att || !tb) return;
						var sz = att.get('sizes') || {};
						var url = (sz.medium || sz.thumbnail || {}).url || att.get('url');
						var lb = tb.querySelector('.gs-tabs__label');
						if (!lb) { lb = S.doc.createElement('span'); lb.className = 'gs-tabs__label'; lb.textContent = tb.textContent; tb.textContent = ''; tb.appendChild(lb); }
						var im = tb.querySelector('.gs-tabs__img');
						if (!im) { im = S.doc.createElement('img'); im.className = 'gs-tabs__img'; tb.insertBefore(im, lb); }
						im.src = url;
						im.alt = '';
						redraw();
					});
					fr.open();
				}));
				if (timg) row.push(btn('Remove image', function () { timg.remove(); redraw(); }));
			}
			bd.appendChild(btnRow(row));
		});
		bd.appendChild(btnRow([btn(acc ? 'Add item' : 'Add tab', add, 'is-primary', 'plus')]));

		head('Behaviour');
		if (acc) {
			bd.appendChild(selectCtl('Open at the start', [['first', 'First item'], ['none', 'All closed'], ['all', 'All open']], root.getAttribute('data-gs-acc-open') || 'first', function (v) { attr('data-gs-acc-open', v); }));
			bd.appendChild(toggleCtl('Several open at once', root.getAttribute('data-gs-acc-multi') === 'yes', function (on) { attr('data-gs-acc-multi', on ? 'yes' : 'no'); }));
			bd.appendChild(selectCtl('Icon', [['chevron', 'Chevron'], ['plus', 'Plus / minus'], ['arrow', 'Arrow'], ['none', 'None']], root.getAttribute('data-gs-acc-icon') || 'chevron', function (v) { attr('data-gs-acc-icon', v); }));
			bd.appendChild(segCtl('Icon side', [['right', 'Right'], ['left', 'Left']], root.getAttribute('data-gs-acc-iconpos') || 'right', function (v) { attr('data-gs-acc-iconpos', v); }));
		} else {
			bd.appendChild(selectCtl('Open at the start', items().map(function (x, j) { return [String(j + 1), titleOf(j) || ('Tab ' + (j + 1))]; }).concat([['none', 'All closed']]), root.getAttribute('data-gs-tabs-open') || '1', function (v) { attr('data-gs-tabs-open', v); }));
			bd.appendChild(toggleCtl('Click the open tab to close it', root.getAttribute('data-gs-tabs-collapse') === 'yes' || root.getAttribute('data-gs-tabs-open') === 'none', function (on) { attr('data-gs-tabs-collapse', on ? 'yes' : 'no'); }));
			bd.appendChild(selectCtl('Switch tabs on', [['click', 'Click'], ['hover', 'Hover']], root.getAttribute('data-gs-tabs-event') || 'click', function (v) { attr('data-gs-tabs-event', v); }));
			bd.appendChild(segCtl('Tabs', [['top', 'On top'], ['left', 'At the side']], root.getAttribute('data-gs-tabs-pos') || 'top', function (v) { attr('data-gs-tabs-pos', v); }));
			bd.appendChild(selectCtl('Align tabs', [['left', 'Left'], ['center', 'Centre'], ['right', 'Right'], ['stretch', 'Full width']], root.getAttribute('data-gs-tabs-align') || 'left', function (v) { attr('data-gs-tabs-align', v); }));
			bd.appendChild(selectCtl('Panel animation', [['fade', 'Fade'], ['slide', 'Slide up'], ['none', 'None']], root.getAttribute('data-gs-tabs-anim') || 'fade', function (v) { attr('data-gs-tabs-anim', v); }));
			bd.appendChild(toggleCtl('Scroll tabs sideways on phones', root.getAttribute('data-gs-tabs-scroll') === 'yes', function (on) { attr('data-gs-tabs-scroll', on ? 'yes' : 'no'); }));
		}

		head('Style');
		bd.appendChild(selectCtl('Look', acc ? [['separated', 'Separate cards'], ['boxed', 'One box with dividers'], ['flush', 'Lines only'], ['minimal', 'Minimal']] : [['pills', 'Pills'], ['underline', 'Underline'], ['boxed', 'Folder tabs'], ['segmented', 'Segmented']], curVariant, variant));
		[['--gsx-hbg', acc ? 'Title background' : 'Tab background'], ['--gsx-hfg', acc ? 'Title text' : 'Tab text'], ['--gsx-abg', acc ? 'Open title background' : 'Active tab background'], ['--gsx-afg', acc ? 'Open title text' : 'Active tab text'], ['--gsx-bbg', acc ? 'Body background' : 'Panel background'], ['--gsx-bfg', acc ? 'Body text' : 'Panel text'], ['--gsx-bd', 'Borders'], ['--gsx-ac', acc ? 'Icon' : 'Accent (indicator)']].forEach(function (c) {
			bd.appendChild(colorCtl(root, c[0], c[1], { get: function () { return root.style.getPropertyValue(c[0]).trim(); }, set: function (v) { setVar(c[0], v); } }));
		});
		[['--gsx-r', 'Corners', 0, 40, 1, 'px'], ['--gsx-gap', 'Space between', 0, 48, 1, 'px'], ['--gsx-hp', acc ? 'Title padding' : 'Tab padding', 4, 40, 1, 'px'], ['--gsx-bp', acc ? 'Body padding' : 'Panel padding', 0, 64, 1, 'px'], ['--gsx-fs', acc ? 'Title size' : 'Tab text size', 11, 36, 1, 'px'], ['--gsx-bw', 'Border width', 0, 4, 1, 'px'], ['--gsx-dur', 'Animation speed', 0, 1000, 50, 'ms']].forEach(function (c) {
			var lab = document.createElement('div'); lab.className = 'gsb-lab'; lab.textContent = c[1]; bd.appendChild(lab);
			bd.appendChild(bgRangeCtl(c[1], cssVar(c[0]) === '' ? '' : cssVar(c[0]), c[2], c[3], c[4], c[5], function (v) { setVar(c[0], v, c[5]); }));
		});
		if (!acc) {
			bd.appendChild(selectCtl('Tab images', [['left', 'Beside the label'], ['top', 'Above the label'], ['only', 'Image only'], ['cover', 'Image cards']], root.getAttribute('data-gs-tabs-img') || 'left', function (v) { attr('data-gs-tabs-img', v); }));
			var il = document.createElement('div'); il.className = 'gsb-lab'; il.textContent = 'Image size'; bd.appendChild(il);
			bd.appendChild(bgRangeCtl('Image size', parseFloat(root.style.getPropertyValue('--gsx-is')) || '', 16, 200, 2, 'px', function (v) { setVar('--gsx-is', v, 'px'); }));
		}
		bd.appendChild(selectCtl(acc ? 'Title weight' : 'Tab weight', [['', 'Standard'], ['400', 'Regular'], ['500', 'Medium'], ['600', 'Semibold'], ['700', 'Bold'], ['800', 'Extra bold']], root.style.getPropertyValue('--gsx-fw').trim(), function (v) { setVar('--gsx-fw', v); }));
		bd.appendChild(btnRow([btn('Reset style', function () { ['--gsx-hbg', '--gsx-hfg', '--gsx-abg', '--gsx-afg', '--gsx-bbg', '--gsx-bfg', '--gsx-bd', '--gsx-ac', '--gsx-r', '--gsx-gap', '--gsx-hp', '--gsx-bp', '--gsx-fs', '--gsx-bw', '--gsx-dur', '--gsx-fw'].forEach(function (k) { root.style.removeProperty(k); }); redraw(); })]));
	}


	/* =========================================================================================
	 * Canvas Block Library (2026-12-07): template identity (data-gsb-tpl="family/variant@v"), content slots
	 * (data-gsb-slot) and the schema-driven "Template" settings. The panel itself lives in builder-library.js.
	 * ======================================================================================= */
	function tplIdOf(root) { var v = (root.getAttribute('data-gsb-tpl') || '').split('@'); return { slug: v[0], version: parseInt(v[1], 10) || 1 }; }
	function tplEsc(s) { return String(s).replace(/[-/\\^$*+?.()|[\]{}]/g, '\\$&'); }
	function tplTargets(root, t) {
		var sel = t && (t.sel || ['text', 'href', 'src'].map(function (k) { return typeof t[k] === 'string' ? t[k] : ''; }).filter(Boolean)[0]);
		if (!sel || sel === ':root') return [root];
		var list = $$(sel, root);
		if (root.matches && root.matches(sel)) list.unshift(root);
		return list;
	}
	function tplRead(root, f) {
		var t = f.target || {}, els = tplTargets(root, t), e0 = els[0];
		if (!e0) return '';
		if (t.var) return root.style.getPropertyValue(t.var).trim();
		if (t.prop) return ownS(e0, t.prop) || '';
		if (t.props) return ownS(e0, t.props[0]) || '';
		if (t.attr) return e0.getAttribute(t.attr) || '';
		if (t.class && t.class.prefix) { var m = (e0.className || '').match(new RegExp('(?:^|\\s)' + tplEsc(t.class.prefix) + '([\\w-]+)')); return m ? m[1] : ''; }
		if (t.text) return e0.textContent;
		if (t.href) return e0.getAttribute('href') || '';
		if (t.src) return e0.tagName === 'IMG' ? (e0.getAttribute('src') || '') : ((e0.style.backgroundImage.match(/url\(["']?([^"')]+)/) || [])[1] || '');
		return '';
	}
	function tplColsValue(v) { var n = parseInt(v, 10); return n > 0 ? 'repeat(' + n + ', minmax(0, 1fr))' : ''; }
	function tplWrite(root, f, v, opts) {
		var t = f.target || {}, els = tplTargets(root, t), unit = f.unit || '';
		var val = (v === '' || v === null || v === undefined) ? '' : String(v);
		if (val !== '' && unit && /^-?\d/.test(val) && !/[a-z%]$/i.test(val)) val += unit;
		if (f.map === 'cols') val = tplColsValue(val);
		if (t.var) { if (val === '') root.style.removeProperty(t.var); else root.style.setProperty(t.var, val); }
		else if (t.prop || t.props) { var ps = t.props || [t.prop]; els.forEach(function (e) { ps.forEach(function (p) { setS(e, p, val, { silent: true }); }); }); }
		else if (t.attr) {
			var on = t.on !== undefined ? t.on : 'yes', off = t.off !== undefined ? t.off : 'no';
			els.forEach(function (e) {
				if (f.type === 'toggle') { if (v) e.setAttribute(t.attr, on); else if (off === null || off === '') e.removeAttribute(t.attr); else e.setAttribute(t.attr, off); }
				else if (val === '') e.removeAttribute(t.attr); else e.setAttribute(t.attr, val);
			});
		}
		else if (t.class && t.class.prefix) { els.forEach(function (e) { e.className = e.className.replace(new RegExp('(^|\\s)' + tplEsc(t.class.prefix) + '[\\w-]+', 'g'), '$1').replace(/\s+/g, ' ').trim(); if (val) e.classList.add(t.class.prefix + val); }); }
		else if (t.text) { els.forEach(function (e) { e.textContent = val; }); }
		else if (t.href) { els.forEach(function (e) { e.setAttribute('href', val || '#'); }); }
		else if (t.src) { els.forEach(function (e) { if (e.tagName === 'IMG') { e.src = val; e.removeAttribute('srcset'); e.removeAttribute('sizes'); } else setS(e, 'background-image', val ? 'url(' + val + ')' : '', { silent: true }); }); }
		if (!opts || !opts.silent) changed();
	}
	function tplOpts(f) { return (f.options || []).map(function (o) { return Array.isArray(o) ? [String(o[0]), String(o[1])] : [String(o), String(o)]; }); }
	function redrawTpl(root) { S.roleCache = new WeakMap(); changed(); if (QUICK && QUICK.el) quickShow(QUICK.cur, true); else renderRight(); }
	function tplField(bd, root, f) {
		var cur = tplRead(root, f), def = f['default'] !== undefined && f['default'] !== null ? String(f['default']) : '', label = f.label || f.id;
		var lab = function () { var l = document.createElement('div'); l.className = 'gsb-lab'; l.textContent = label; bd.appendChild(l); };
		switch (f.type) {
			case 'color':
				bd.appendChild(colorCtl(root, (f.target && (f.target['var'] || f.target.prop)) || 'color', label, { get: function () { return tplRead(root, f) || ''; }, set: function (val) { tplWrite(root, f, val); } }));
				break;
			case 'range': {
				lab();
				var num = parseFloat(cur), t0 = f.target || {}, e0 = tplTargets(root, t0)[0];
				if (isNaN(num) && e0 && S.win && (t0.prop || t0.props)) num = parseFloat(S.win.getComputedStyle(e0).getPropertyValue(t0.prop || t0.props[0]));
				if (isNaN(num)) num = parseFloat(def);
				if (isNaN(num)) num = f.min !== undefined ? f.min : 0;
				bd.appendChild(bgRangeCtl(label, num, f.min !== undefined ? f.min : 0, f.max !== undefined ? f.max : 100, f.step || 1, f.unit || '', function (val) { tplWrite(root, f, val); }));
				break;
			}
			case 'select':
				bd.appendChild(selectCtl(label, tplOpts(f), (f.map === 'cols' ? String((cur.match(/repeat\((\d+)/) || [])[1] || '') : cur) || def, function (val) { tplWrite(root, f, val === def && !f.keep ? '' : val); if (f.redraw) redrawTpl(root); }));
				break;
			case 'seg':
				bd.appendChild(segCtl(label, tplOpts(f), (f.map === 'cols' ? String((cur.match(/repeat\((\d+)/) || [])[1] || '') : cur) || def, function (val) { tplWrite(root, f, val === def && !f.keep ? '' : val); }));
				break;
			case 'toggle': {
				var t = f.target || {}, on = t.on !== undefined ? t.on : 'yes';
				var isOn = t.attr ? (cur === '' ? !!f['default'] : cur === String(on)) : (cur ? true : !!f['default']);
				bd.appendChild(toggleCtl(label, isOn, function (v) { tplWrite(root, f, v); }));
				break;
			}
			case 'link':
				bd.appendChild(textCtl(label, cur, function (val) { tplWrite(root, f, val); }, { ph: 'https://' }));
				break;
			case 'image': {
				lab();
				bd.appendChild(btnRow([btn(cur ? 'Change image' : 'Choose image', function () { media({ title: label, type: 'image' }, function (att) { tplWrite(root, f, att.sizes && att.sizes.large ? att.sizes.large.url : att.url); redrawTpl(root); }); }, 'is-primary', 'image'), cur ? btn('Remove', function () { tplWrite(root, f, ''); redrawTpl(root); }) : null].filter(Boolean)));
				break;
			}
			case 'font':
				bd.appendChild(selectCtl(label, [['', 'Theme default']].concat((C.fonts || []).map(function (x) { return ['var(--wp--preset--font-family--' + x.slug + ')', x.name]; })), cur, function (val) { tplWrite(root, f, val); }));
				break;
			case 'spacing': {
				var e0 = tplTargets(root, f.target)[0];
				if (e0) bd.appendChild(unitCtl(e0, (f.target && f.target.prop) || 'padding', label));
				break;
			}
			case 'repeater':
				tplRepeater(bd, root, f);
				break;
			default: {
				var te = tplTargets(root, f.target || {})[0];
				// Rich text (spans, line breaks) is edited on the page; a plain field would flatten it.
				if (!te || (f.target && f.target.text && te.children.length)) break;
				bd.appendChild(textCtl(label, cur, function (val) { tplWrite(root, f, val); }, { ph: f.placeholder || def }));
			}
		}
	}
	function tplRepeater(bd, root, f) {
		var t = f.target || {}, sel = t.sel || '[data-gsb-slot="item"]';
		var list = $$(sel, root).filter(function (x) { return x !== root && x.parentElement && x.parentElement.closest('[data-gsb-tpl]') === root; });
		var min = f.min || 1, max = f.max || 24, il = f.itemLabel || 'Item';
		if (!list.length) return;
		bd.appendChild(hint(f.help || 'Select an item on the canvas to edit its words; add, remove or reorder them here.'));
		list.forEach(function (it, i) {
			var ttl = f.titleSel ? $(f.titleSel, it) : null;
			var row = document.createElement('div'); row.className = 'gsb-tpl-item';
			if (ttl) row.appendChild(textCtl(il + ' ' + (i + 1), ttl.textContent, function (v) { ttl.textContent = v; changed(); }));
			else { var l = document.createElement('div'); l.className = 'gsb-lab'; l.textContent = il + ' ' + (i + 1); row.appendChild(l); }
			row.appendChild(btnRow([
				btn('Up', function () { if (i > 0) { it.parentNode.insertBefore(it, list[i - 1]); redrawTpl(root); } }),
				btn('Down', function () { if (i < list.length - 1) { it.parentNode.insertBefore(list[i + 1], it); redrawTpl(root); } }),
				btn('Select', function () { select(it, { force: true }); }),
				btn('Remove', function () { if (list.length <= min) { toast('Keep at least ' + min + '.'); return; } it.remove(); redrawTpl(root); })
			]));
			bd.appendChild(row);
		});
		bd.appendChild(btnRow([btn('Add ' + il.toLowerCase(), function () {
			if (list.length >= max) { toast('That is the most this block holds.'); return; }
			var last = list[list.length - 1], n = last.cloneNode(true);
			$$('[contenteditable]', n).forEach(function (e) { e.removeAttribute('contenteditable'); });
			n.removeAttribute('id');
			last.parentNode.insertBefore(n, last.nextSibling);
			redrawTpl(root);
			select(n, { force: true });
		}, 'is-primary', 'plus')]));
	}
	function tplReset(root, fields) {
		fields.forEach(function (f) {
			if (['text', 'link', 'image', 'repeater', 'icon'].indexOf(f.type) !== -1) return;
			var t = f.target || {};
			if (t['class'] && t['class'].prefix && f['default'] !== undefined) tplWrite(root, f, String(f['default']), { silent: true });
			else tplWrite(root, f, '', { silent: true });
		});
		redrawTpl(root);
		toast('Back to the template look. Your words and images stayed.');
	}
	function tplDetach(root) {
		root.removeAttribute('data-gsb-tpl');
		$$('[data-gsb-slot]', root).forEach(function (e) { e.removeAttribute('data-gsb-slot'); });
		S.roleCache = new WeakMap();
		commit();
		select(root, { force: true });
		toast('Detached: it is ordinary content now.');
	}
	function tplControls(bd, root, el) {
		var L = window.GSB_LIB, idv = tplIdOf(root), v = L && L.cached(idv.slug);
		if (!L) { bd.appendChild(hint('The library panel has not loaded.')); return; }
		if (!v) {
			bd.appendChild(hint('Loading the template settings…'));
			L.get(idv.slug).then(function () { redrawTpl(root); }).catch(function () {
				bd.innerHTML = '';
				bd.appendChild(hint('This block came from the library, but its template could not be loaded. Its ordinary settings below still work.'));
				bd.appendChild(btnRow([btn('Detach from the template', function () { tplDetach(root); })]));
			});
			return;
		}
		var fields = (v.schema && v.schema.fields) || [];
		var head = function (t) { var x = document.createElement('div'); x.className = 'gsb-h'; x.textContent = t; x.style.margin = '14px 0 6px'; bd.appendChild(x); };
		var top = document.createElement('div'); top.className = 'gsb-tpl-head';
		top.innerHTML = '<b></b><small></small>';
		$('b', top).textContent = v.name;
		$('small', top).textContent = (L.familyName(v.family) || v.family) + ' · v' + idv.version + (v.version > idv.version ? ' · update available' : '');
		bd.appendChild(top);
		if (el !== root) bd.appendChild(hint('You selected a part of this block; these settings apply to the whole block.'));
		var groups = ['Content', 'Look', 'Layout', 'Behaviour', 'Motion', 'Data', 'Advanced'], byG = {};
		fields.forEach(function (f) { var g = f.group || 'Look'; (byG[g] = byG[g] || []).push(f); });
		Object.keys(byG).forEach(function (g) { if (groups.indexOf(g) === -1) groups.push(g); });
		var any = false;
		groups.forEach(function (g) {
			if (!byG[g]) return;
			var box = document.createElement('div');
			byG[g].forEach(function (f) { tplField(box, root, f); });
			if (!box.childNodes.length) return; // every field of the group targets a part this layout does not have
			any = true;
			head(g);
			while (box.firstChild) bd.appendChild(box.firstChild);
		});
		if (!any) bd.appendChild(hint('This template has no settings of its own. The sections below set its size, spacing, colours and motion.'));
		head('Template');
		var row = [btn('Swap look', function () { L.swap(root); }, 'is-primary', 'refresh'), btn('Reset look', function () { tplReset(root, fields); }, '', 'undo'), btn('Detach', function () { tplDetach(root); }, '', 'x')];
		if (v.version > idv.version) row.push(btn('Update to v' + v.version, function () { L.upgrade(root); }));
		bd.appendChild(btnRow(row));
		if (v.post) { var a = document.createElement('a'); a.className = 'gsb-mini-btn'; a.href = v.post; a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'Open the guide'; bd.appendChild(btnRow([a])); }
	}
	/** Swaps a template block for another variant's HTML; words, images and links travel by slot name. */
	function tplSwapHtml(root, v) {
		var n = el1(v.html, S.doc);
		if (!n) return null;
		$$('[data-gsb-slot]', n).forEach(function (ns) {
			var name = ns.getAttribute('data-gsb-slot');
			if (name === 'item' || ns.closest('[data-gsb-slot="item"]') !== null && ns.closest('[data-gsb-slot="item"]') !== ns) return;
			var os = root.getAttribute('data-gsb-slot') === name ? root : $('[data-gsb-slot="' + name + '"]', root);
			if (!os) return;
			if (ns.tagName === 'IMG' && os.tagName === 'IMG') { ns.src = os.src; if (os.alt) ns.alt = os.alt; }
			else if (ns.tagName === 'A' && os.tagName === 'A') { ns.setAttribute('href', os.getAttribute('href') || '#'); ns.innerHTML = os.innerHTML; }
			else if (ns.hasAttribute('data-gsb-kind') || os.hasAttribute('data-gsb-kind')) { var bg = os.style.backgroundImage; if (bg && bg !== 'none') ns.style.backgroundImage = bg; if (os.tagName === 'IMG' && ns.tagName !== 'IMG') ns.style.backgroundImage = 'url(' + os.src + ')'; }
			else ns.innerHTML = os.innerHTML;
		});
		var oi = $$('[data-gsb-slot="item"]', root), ni = $$('[data-gsb-slot="item"]', n);
		if (oi.length && ni.length) {
			while (ni.length < oi.length) { var last = ni[ni.length - 1], c = last.cloneNode(true); last.parentNode.insertBefore(c, last.nextSibling); ni.push(c); }
			while (ni.length > oi.length) ni.pop().remove();
			ni.forEach(function (it, i) {
				var o = oi[i];
				$$('[data-gsb-slot]', it).forEach(function (ns) { var os = $('[data-gsb-slot="' + ns.getAttribute('data-gsb-slot') + '"]', o); if (os) { if (ns.tagName === 'IMG' && os.tagName === 'IMG') ns.src = os.src; else ns.innerHTML = os.innerHTML; } });
			});
		}
		['data-gsb-pos', 'data-gsb-host', 'data-gsb-anchor', 'data-gsb-hide', 'data-gsb-name', 'id'].forEach(function (a) { if (root.hasAttribute(a)) n.setAttribute(a, root.getAttribute(a)); });
		['left', 'top', 'width', '--gsb-t-left', '--gsb-t-top', '--gsb-m-left', '--gsb-m-top', '--gsb-bottom'].forEach(function (p) { var val = root.style.getPropertyValue(p); if (val) n.style.setProperty(p, val); });
		root.parentNode.replaceChild(n, root);
		S.roleCache = new WeakMap();
		commit();
		select(n, { force: true });
		afterLibInsert(n, { lib: v.slug });
		return n;
	}
	/** A library template was placed (click, drag, swap or chat): remember it and open its settings. */
	function afterLibInsert(node, src) {
		if (!node) return;
		if (window.GSB_LIB && src && src.lib) window.GSB_LIB.used(src.lib);
		S.quickSec = 'tpl';
		setTimeout(function () { if (S.sel && S.mode === 'edit') openQuick(null, { rebuild: !!QUICK }); }, 80);
	}
	/**
	 * A page template (round 6f) is several sections, each stamped with its own section template: they go in one
	 * after another below the selected section (or at the end of the page) as one change, so one Undo removes them.
	 */
	function insertLibraryPage(html, slug) {
		var nodes = Array.prototype.slice.call(frag(html, S.doc).children);
		if (!nodes.length) return null;
		var sec = S.sel; while (sec && role(sec) !== 'section' && role(sec) !== 'atomic') sec = parentSel(sec);
		var wrapEl = Array.prototype.find.call(S.root.children, function (c) { return isHost(c) && c !== S.root; });
		var parent = sec ? sec.parentNode : (wrapEl || S.root), before = sec ? sec.nextElementSibling : null;
		nodes.forEach(function (n) { parent.insertBefore(n, before); });
		initHeroWidgets(S.doc);
		S.roleCache = new WeakMap();
		commit();
		select(nodes[0], { force: true });
		if (S.left) closeLeft();
		afterLibInsert(nodes[0], { lib: slug });
		return nodes[0];
	}
	function insertLibraryHtml(html, role, slug, name) {
		if (!S.ready || !html) return null;
		if (role === 'page') return insertLibraryPage(html, slug);
		insertSmart({ key: null, html: html, label: name || 'Template', role: role || 'section', lib: slug });
		var node = S.sel;
		afterLibInsert(node, { lib: slug });
		return node;
	}

	function inspectorSections(el) {

		var k = kind(el), r = role(el), out = [];

		out.push(['content', 'Content', function (bd) { contentControls(bd, el, k); }]);
		var tplRoot = el.closest ? el.closest('[data-gsb-tpl]') : null;
		if (tplRoot && tplRoot !== S.root && window.GSB_LIB) out.unshift(['tpl', 'Template', function (bd) { tplControls(bd, tplRoot, el); }]);
		var ixRoot = el.closest ? el.closest('.gs-acc, .gs-tabs') : null;
		if (ixRoot) out.push(['ix', ixRoot.classList.contains('gs-acc') ? 'Accordion' : 'Tabs', function (bd) { ixControls(bd, ixRoot); }]);
		var chRoot = el.closest ? el.closest('.gs-chart') : null;
		if (chRoot) out.unshift(['chart', 'Chart', function (bd) { chartControls(bd, chRoot); }]);
		// 2026-12-01 (owner: everything editable): any code-drawn widget without a ready layout becomes ordinary,
		// fully editable content (inc/make-editable.php); per-group / per-member values stay live as {{tokens}}.
		if (k === 'live' && window.GSB_LIVE && window.GSB_LIVE.editableUrl) {
			var mkPh = $('[data-gs-live-block]', el);
			var mkName = mkPh ? mkPh.getAttribute('data-gs-live-block') : '';
			// Menus are built per member / group when the page loads: they stay live (owner 2026-12-01: a converted profile
			// menu kept one item). Their items are set in Social > Profile / Group Pages > Menu.
			var mkMenu = /(menu|nav)(-bar)?$|navigation|account-menu/.test(mkName) || (!mkName && /\[(gend_account_menu|bp_nav|nav)/.test(liveSource(el)));
			if (mkMenu) out.unshift(['mkmenu', 'Menu items', function (bd) {
				var grp = /group/.test(mkName);
				bd.appendChild(hint('This menu is built for each ' + (grp ? 'group' : 'member') + ' when the page loads, so it stays live. Rename, reorder and hide its items in Design Studio > Social > ' + (grp ? 'Group' : 'Profile') + ' Pages > Menu; style it with the settings below.'));
				var a = document.createElement('a'); a.className = 'gsb-mini-btn is-primary'; a.target = '_blank'; a.rel = 'noopener';
				a.href = (C.adminUrl || '/wp-admin/') + 'admin.php?page=gs-design-studio#/social/' + (grp ? 'group' : 'profile') + '-pages';
				a.textContent = 'Open the menu settings';
				bd.appendChild(btnRow([a]));
			}]);
			// Each viewer's own data and interactive apps stay live (owner 2026-12-01: a converted My Account section kept an
			// empty snapshot). Their tabs are edited as pages (Design Studio panels); design around them here.
			else if (!/\/live-dash-(part|aff|wal|pts|ven|pm)/.test(mkName) && /(woocommerce|my-?account|account|order|download|payment|wallet|cart|checkout|history|ledger|balance|transfer|withdraw|commission|earning|dashboard|task|contract|chat|form|points|subscription|invoice)/i.test(mkName + ' ' + (mkName ? '' : liveSource(el)))) out.unshift(['mklive', 'Live data', function (bd) {
				bd.appendChild(hint('This part shows each viewer their own live data (or runs an app), so it stays live: turning it into fixed content would freeze one empty snapshot. Style it with the settings below and design around it. Dashboard and wallet tabs each get their own editable page in Design Studio (Edit next to each tab); My Account pages under Store > My Account.'));
			}]);
			else if (!(mkName && window.GSB_LIVE.layouts && window.GSB_LIVE.layouts[mkName])) out.unshift(['mkedit', 'Make it editable', function (bd) {
				bd.appendChild(hint('This part is drawn by code as one piece. Make it editable to turn it into ordinary content: every heading, text, button, image and box becomes its own part you can edit, move, restyle or delete, and you can add anything. What changes for each group or member (names, links, photos) stays live as {{tokens}}. Numbers and lists that change over time become fixed text, so keep interactive apps (dashboards, wallets, forms) as they are. Nothing changes on the site until you save; Undo puts it back.'));
				var go = btn('Make it editable', function () {
					go.disabled = true;
					makeEditable(el)
						.then(function (d) {
							var nodes = d.nodes || [];
							changed();
							commit();
							var first = nodes.filter(function (n) { return n.nodeType === 1 && !n.classList.contains('gs-mk-assets'); })[0];
							if (first) select(first, { force: true });
							toast((d.tokens && d.tokens.length ? 'Now editable. Live values: ' + d.tokens.slice(0, 4).map(function (t) { return '{{' + t + '}}'; }).join(', ') + (d.tokens.length > 4 ? '…' : '') + '. ' : 'Now editable. ') + 'Save to keep it.');
						})
						.catch(function (e) { go.disabled = false; toast(e.message || 'It could not be converted.'); });
				}, 'is-primary');
				bd.appendChild(btnRow([go]));
			}]);
		}
		var carRoot = el.closest ? el.closest('.gs-car') : null;
		if (carRoot) out.push(['car', 'Carousel', function (bd) { carControls(bd, carRoot); }]);
		if (/^(heading|text|eyebrow|quote)$/.test(k) || (el.matches && el.matches('h1,h2,h3,h4,h5,h6,p'))) out.push(['textfx', 'Animated text', function (bd) { textAnimControls(bd, el); }]);
		// 2026-11-30 Live blocks (gend-society inc/live-blocks.php): every live-data widget gets the same settings as in
		// the block editor - Content, Layout, Sections, Colours, Visibility, Empty state, Advanced - stored in data-gs-attrs.
		if (k === 'live' && window.GSB_LIVE) {
			var lbPh = $('[data-gs-live-block]', el);
			var lbDef = lbPh ? (window.GSB_LIVE.blocks || {})[lbPh.getAttribute('data-gs-live-block')] : null;
			var lbSrc = $('.gsb-live-src', el);
			var lbTag = lbSrc ? (lbSrc.textContent.trim().match(/^\[([a-z0-9_]+)/i) || [])[1] : '';
			var lbUp = lbTag ? (window.GSB_LIVE.tags || {})[lbTag] : '';
			if (lbDef) {
				var lbGet = function () { try { return JSON.parse(lbPh.getAttribute('data-gs-attrs') || '{}') || {}; } catch (e) { return {}; } };
				var lbRefresh = debounce(function () { refreshLive(el); }, 600);
				var lbSet = function (patch, now) {
					var a = lbGet();
					Object.keys(patch).forEach(function (key) {
						var v = patch[key];
						if (v === '' || v === null || v === undefined || (typeof v === 'object' && !Array.isArray(v) && !Object.keys(v).length)) delete a[key]; else a[key] = v;
					});
					var j = JSON.stringify(a);
					if (j === '{}') lbPh.removeAttribute('data-gs-attrs'); else lbPh.setAttribute('data-gs-attrs', j);
					changed();
					if (now) refreshLive(el); else lbRefresh();
				};
				var lbCustom = function (patch) { var c = Object.assign({}, lbGet().custom || {}); Object.keys(patch).forEach(function (key) { var v = patch[key]; if (v === '' || v === null || (typeof v === 'object' && !Array.isArray(v) && !Object.keys(v).length)) delete c[key]; else c[key] = v; }); lbSet({ custom: c }); };
				var lbNice = function (n) { return String(n).replace(/[_-]+/g, ' ').replace(/^\w/, function (c) { return c.toUpperCase(); }); };
				// 2026-11-30: a header card or the built-in profile header becomes a layout of blocks - every value
				// (name, photo, status, links...) its own block with settings, shown with real example data.
				if (window.GSB_LIVE.layouts && window.GSB_LIVE.layouts[lbPh.getAttribute('data-gs-live-block')]) out.push(['livemake', 'Make it editable', function (bd) {
					var L = window.GSB_LIVE;
					var name = lbPh.getAttribute('data-gs-live-block');
					var classic = name === 'gend-society/profile-header-classic';
					bd.appendChild(hint(classic
						? 'This is the built-in header, drawn by code on each profile, so it cannot be edited as it is. Rebuild it as editable parts: the cover, photo, name, member type, @username, bio, buttons and profile menu each become a block with its own settings, which you can move, restyle or remove, and you can add anything else. The built-in balances and groups summary are not part of it. Nothing changes on profiles until you save.'
						: 'This card is drawn by code as one piece. Make it editable to split it into blocks: its photo, name, status, description, links and buttons each become a block with its own settings, which you can move, restyle or remove. It keeps its look, and each group still shows its own details.'));
					var put = function (html) {
						var box = S.doc.createElement('div');
						box.innerHTML = html;
						var nodes = [].slice.call(box.childNodes);
						var parent = el.parentNode;
						nodes.forEach(function (n) { parent.insertBefore(n, el); });
						el.remove();
						nodes.forEach(function (n) {
							if (n.nodeType !== 1) return;
							var phs = n.matches('[data-gs-live-block]') ? [n] : [].slice.call(n.querySelectorAll('[data-gs-live-block]'));
							phs.forEach(function (ph) {
								if (ph.parentNode && ph.parentNode.classList && ph.parentNode.classList.contains('gsb-live')) { refreshLive(ph.parentNode); return; }
								var w = S.doc.createElement('div');
								w.setAttribute('data-gsb', 'widget');
								w.setAttribute('data-gsb-kind', 'live');
								w.className = 'gsb-live';
								var d = (L.blocks || {})[ph.getAttribute('data-gs-live-block')];
								w.setAttribute('data-gsb-name', d ? d.title : 'Live part');
								ph.parentNode.insertBefore(w, ph);
								w.appendChild(ph);
								refreshLive(w);
							});
						});
						changed();
						commit();
						toast(classic ? 'The header is now editable blocks. Save to use it on profiles.' : 'The card is now editable blocks. Save to keep it.');
					};
					bd.appendChild(btnRow([btn(classic ? 'Rebuild as editable parts' : 'Make it editable', function () { put(L.layouts[name]); }, 'is-primary')]));
				}]);
				out.push(['livecontent', 'Live data: content', function (bd) {
					var a = lbGet();
					bd.appendChild(hint(lbDef.title + ' - shows live data for each visitor. These settings apply to this widget only, on top of the site-wide look (Design Studio).'));
					bd.appendChild(textCtl('Heading above it', a.heading || '', function (v) { lbSet({ heading: v }); }));
					bd.appendChild(selectCtl('Heading level', [1, 2, 3, 4, 5, 6].map(function (n) { return [String(n), 'H' + n]; }), String(a.headingLevel || 2), function (v) { lbSet({ headingLevel: v === '2' ? '' : parseInt(v, 10) }, true); }));
					if (lbDef.noTexts) return;
					var box = document.createElement('div');
					box.appendChild(hint('Loading its headings and buttons…'));
					bd.appendChild(box);
					fetch(window.GSB_LIVE.textsUrl + (window.GSB_LIVE.textsUrl.indexOf('?') === -1 ? '?' : '&') + 'tag=' + encodeURIComponent(lbDef.tag) + '&atts=' + encodeURIComponent(JSON.stringify(lbGet().atts || {})), { credentials: 'same-origin', headers: { 'X-WP-Nonce': C.restNonce } }).then(function (r) { return r.json(); }).then(function (d) {
						box.innerHTML = '';
						var list = (d && d.texts) || [];
						if (!list.length) { box.appendChild(hint('No headings or buttons to rename.')); return; }
						box.appendChild(hint('Rename its headings and buttons (leave empty to keep the original):'));
						list.forEach(function (t) {
							var cur = (lbGet().custom || {}).texts || {};
							box.appendChild(textCtl(t, cur[t] || '', function (v) { var tx = Object.assign({}, (lbGet().custom || {}).texts || {}); if (v.trim()) tx[t] = v; else delete tx[t]; lbCustom({ texts: tx }); }, { ph: t }));
						});
					}).catch(function () { box.innerHTML = ''; box.appendChild(hint('Its wording could not be loaded.')); });
				}]);
				// 2026-12-01 (owner): edit the chosen form or chat flow in a popup, without leaving the page.
				var lbEd = (window.GSB_LIVE.editors || {})[lbPh.getAttribute('data-gs-live-block')];
				if (lbEd) out.push(['liveedit', 'Edit the ' + lbEd.noun, function (bd) {
					var cur = (lbGet().atts || {})[lbEd.att] || '';
					var opt = ((lbDef.atts || []).filter(function (x) { return x.name === lbEd.att; })[0] || {}).options || [];
					if (!cur && opt.length) cur = opt[0][0];
					bd.appendChild(hint(cur ? 'Change the questions, fields and wording of this ' + lbEd.noun + ' here. It saves in Talk Flows, so every page that shows it updates.' : 'Pick a ' + lbEd.noun + ' under Live data: layout, or make a new one.'));
					var open = function (url, isNew) {
						itemPopup('Talk Flows', url, function (href) {
							var m = /[?&]post=(\d+)/.exec(href || '');
							if (isNew && m) {
								var n = Object.assign({}, lbGet().atts || {}); n[lbEd.att] = m[1]; lbSet({ atts: n });
								var a0 = (lbDef.atts || []).filter(function (x) { return x.name === lbEd.att; })[0];
								if (a0) { a0.options = (a0.options || []).concat([[m[1], 'New ' + lbEd.noun + ' #' + m[1]]]); }
							}
							lbRefresh();
						});
					};
					bd.appendChild(btnRow([
						cur ? btn('Edit this ' + lbEd.noun, function () { open(lbEd.url.replace('__ID__', encodeURIComponent(cur)), false); }, 'is-primary') : null,
						btn('New ' + lbEd.noun, function () { open(lbEd.newUrl, true); }, '', 'plus')
					].filter(Boolean)));
				}]);
				if (!lbDef.extend) out.push(['livelayout', 'Live data: layout', function (bd) {
					var atts = lbDef.atts || [];
					if (!atts.length) { bd.appendChild(hint('This widget has no layout options of its own. Use Style for its size, spacing and background.')); return; }
					var cur = lbGet().atts || {};
					var bools = ['yes', 'no', 'true', 'false', 'on', 'off', '1', '0'];
					atts.forEach(function (at) {
						var def = String(at['default'] || '').replace(/^['"]|['"]$/g, '');
						var lc = def.toLowerCase();
						var setAtt = function (v) { var n = Object.assign({}, lbGet().atts || {}); if (v === '' || v === undefined) delete n[at.name]; else n[at.name] = v; lbSet({ atts: n }); };
						if (at.options && at.options.length) {
							bd.appendChild(selectCtl(lbNice(at.name), at.options.map(function (o) { return [o[0], o[1]]; }), cur[at.name] !== undefined ? String(cur[at.name]) : def, function (v) { setAtt(v === def ? '' : v); lbRefresh(); }));
						} else if (bools.indexOf(lc) !== -1) {
							var yes = { yes: 'yes', no: 'yes', 'true': 'true', 'false': 'true', on: 'on', off: 'on', '1': '1', '0': '1' }[lc];
							var no = { yes: 'no', no: 'no', 'true': 'false', 'false': 'false', on: 'off', off: 'off', '1': '0', '0': '0' }[lc];
							bd.appendChild(toggleCtl(lbNice(at.name), (cur[at.name] || lc) === yes, function (on) { var v = on ? yes : no; setAtt(v === lc ? '' : v); lbRefresh(); }));
						} else {
							bd.appendChild(textCtl(lbNice(at.name), cur[at.name] !== undefined ? String(cur[at.name]) : '', setAtt, { ph: def || 'default' }));
						}
					});
				}]);
				if ((lbDef.sections || []).length) out.push(['livesections', 'Live data: sections', function (bd) {
					var c = lbGet().custom || {};
					var hide = c.ownHide ? (c.hide || []) : null;
					bd.appendChild(hint(hide ? 'This widget shows only the ticked parts.' : 'Using the site-wide choice. Change any to set this widget\'s own.'));
					lbDef.sections.forEach(function (s) {
						bd.appendChild(toggleCtl(s.label, hide ? hide.indexOf(s.key) === -1 : true, function (on) {
							var c2 = lbGet().custom || {};
							var h = (c2.ownHide ? (c2.hide || []) : []).filter(function (x) { return x !== s.key; });
							if (!on) h.push(s.key);
							lbCustom({ hide: h, ownHide: true });
						}));
					});
					if (hide) bd.appendChild(btnRow([btn('Use the site-wide choice', function () { lbCustom({ hide: '', ownHide: '' }); select(el, { force: true }); })]));
				}]);
				if ((lbDef.colors || []).length) out.push(['livecolors', 'Live data: colours', function (bd) {
					bd.appendChild(hint('Colours for this widget\'s own parts (buttons, cards, numbers, borders).'));
					lbDef.colors.forEach(function (cr) {
						bd.appendChild(colorCtl(el, '--gs-live-' + cr.key, cr.label, {
							get: function () { return ((lbGet().custom || {}).colors || {})[cr.key] || ''; },
							set: function (v) {
								var cols = Object.assign({}, (lbGet().custom || {}).colors || {});
								var hex = v ? resolveColor(v) : '';
								if (hex && /^#[0-9a-f]{6}/i.test(hex)) cols[cr.key] = hex.slice(0, 7); else delete cols[cr.key];
								lbCustom({ colors: cols });
							}
						}));
					});
				}]);
				// 2026-12-01 (owner): button styling and animations, text sizes and an entrance animation for any live widget.
				out.push(['livefx', 'Live data: buttons & motion', function (bd) {
					var fx = function () { return (lbGet().custom || {}).fx || {}; };
					var setFx = function (k, v) { var f = Object.assign({}, fx()); if (v === '' || v === null || v === undefined) delete f[k]; else f[k] = v; lbCustom({ fx: f }); };
					var numCtl = function (label, k, ph) { return textCtl(label, fx()[k] != null ? String(fx()[k]) : '', function (v) { setFx(k, v.trim() === '' ? '' : parseInt(v, 10)); }, { ph: ph || 'Standard' }); };
					bd.appendChild(hint('Buttons and tabs inside this widget: shape, size, lettering and what happens on hover. Leave a field empty for the standard look.'));
					bd.appendChild(selectCtl('Button hover', [['', 'Standard'], ['none', 'No effect'], ['lift', 'Lift'], ['glow', 'Glow'], ['grow', 'Grow'], ['shine', 'Shine sweep'], ['pulse', 'Pulse'], ['slide', 'Nudge right']], fx().btnHover || '', function (v) { setFx('btnHover', v); }));
					bd.appendChild(numCtl('Button corners (px)', 'btnRadius'));
					bd.appendChild(numCtl('Button text size (px)', 'btnSize'));
					bd.appendChild(selectCtl('Button text weight', [['', 'Standard'], ['400', 'Regular'], ['500', 'Medium'], ['600', 'Semi-bold'], ['700', 'Bold'], ['800', 'Extra bold']], fx().btnWeight ? String(fx().btnWeight) : '', function (v) { setFx('btnWeight', v ? parseInt(v, 10) : ''); }));
					bd.appendChild(selectCtl('Button lettering', [['', 'Standard'], ['none', 'As written'], ['upper', 'CAPITALS'], ['cap', 'Capitalised Words']], fx().btnCase || '', function (v) { setFx('btnCase', v); }));
					bd.appendChild(numCtl('Button padding top/bottom (px)', 'btnPadY'));
					bd.appendChild(numCtl('Button padding left/right (px)', 'btnPadX'));
					bd.appendChild(numCtl('Card corners (px)', 'cardRadius'));
					bd.appendChild(numCtl('Text size (px)', 'textSize'));
					bd.appendChild(numCtl('Heading size (px)', 'headSize'));
					bd.appendChild(selectCtl('Entrance animation', [['', 'None'], ['fade', 'Fade in'], ['rise', 'Rise up'], ['zoom', 'Zoom in'], ['left', 'Slide in from left'], ['stagger', 'Items one after another']], fx().enter || '', function (v) { setFx('enter', v); }));
					bd.appendChild(numCtl('Entrance delay (ms)', 'enterDelay', '0'));
				}]);
				out.push(['livevis', 'Live data: visibility', function (bd) {
					var v = lbGet().visibility || {};
					var setV = function (p) { lbSet({ visibility: Object.assign({}, lbGet().visibility || {}, p) }, true); };
					bd.appendChild(selectCtl('Who sees it', [['all', 'Everyone'], ['in', 'Signed-in members only'], ['out', 'Visitors only (signed out)']], v.who || 'all', function (x) { setV({ who: x === 'all' ? '' : x }); }));
					if (v.who !== 'out') {
						bd.appendChild(hint('Only these member roles (none ticked = everyone signed in):'));
						(window.GSB_LIVE.roles || []).forEach(function (r) {
							bd.appendChild(toggleCtl(r.label, (v.roles || []).indexOf(r.value) !== -1, function (on) {
								var rs = ((lbGet().visibility || {}).roles || []).filter(function (x) { return x !== r.value; });
								if (on) rs.push(r.value);
								setV({ roles: rs.length ? rs : '' });
							}));
						});
					}
					bd.appendChild(hint('The canvas always shows it, so you can design it.'));
				}]);
				out.push(['liveempty', 'Live data: empty state', function (bd) {
					bd.appendChild(textCtl('Message when there is nothing to show', lbGet().emptyMessage || '', function (v) { lbSet({ emptyMessage: v }); }, { area: true, rows: 3, ph: 'Leave empty to show nothing' }));
				}]);
				out.push(['liveadv', 'Live data: advanced', function (bd) {
					bd.appendChild(textCtl('Extra CSS for this widget only', (lbGet().custom || {}).css || '', function (v) { lbCustom({ css: v }); }, { area: true, rows: 6, ph: '.gs-live-heading { letter-spacing: .02em; }' }));
				}]);
			} else if (lbUp) {
				out.push(['liveupgrade', 'Live data settings', function (bd) {
					bd.appendChild(hint('This part has a GenD block with full settings: heading, wording, layout options, sections, colours, who sees it and an empty-state message.'));
					bd.appendChild(btnRow([btn('Use the GenD block', function () {
						var raw = lbSrc.textContent.trim();
						var atts = {};
						raw.replace(/([a-z0-9_-]+)\s*=\s*("([^"]*)"|'([^']*)'|([^\s\]]+))/gi, function (m, key, q, d1, d2, d3) { atts[key.toLowerCase()] = d1 !== undefined ? d1 : (d2 !== undefined ? d2 : d3); return m; });
						var ph = S.doc.createElement('div');
						ph.setAttribute('data-gs-live-block', lbUp);
						if (Object.keys(atts).length) ph.setAttribute('data-gs-attrs', JSON.stringify({ atts: atts }));
						lbSrc.replaceWith(ph);
						var def = (window.GSB_LIVE.blocks || {})[lbUp];
						if (def) el.setAttribute('data-gsb-name', def.title);
						changed();
						commit();
						refreshLive(el);
						select(el, { force: true });
					}, 'is-primary')]));
				}]);
			}
		}
		if (k === 'live') {
			var liveSrcEl = $('.gsb-live-src', el);
			var liveTxt = liveSrcEl ? liveSrcEl.textContent.trim() : '';
			// Canvas Library form slot (round 6a): which form or sign-in it shows; the site's forms come from Talk Flows.
			if (liveSrcEl && /^\[gend_form_slot\b/i.test(liveTxt)) {
				out.push(['gsbformslot', 'Form', function (bd) {
					var fa = { kind: 'contact', form: '', button: '' };
					liveTxt.replace(/([a-z0-9_-]+)\s*=\s*("([^"]*)"|'([^']*)'|([^\s\]]+))/gi, function (m, key, q, d1, d2, d3) { fa[key.toLowerCase()] = d1 !== undefined ? d1 : (d2 !== undefined ? d2 : d3); return m; });
					var put = function () {
						var s = '[gend_form_slot kind="' + fa.kind + '"';
						if (/^\d+$/.test(String(fa.form)) && fa.kind !== 'signin' && fa.kind !== 'signup') s += ' form="' + fa.form + '"';
						var b = String(fa.button || '').replace(/["\[\]<>]/g, '').trim();
						if (b && (fa.kind === 'signin' || fa.kind === 'signup')) s += ' button="' + b + '"';
						liveSrcEl.textContent = s + ']';
						liveTxt = liveSrcEl.textContent;
						changed();
						refreshLive(el);
					};
					var isForm = fa.kind !== 'signin' && fa.kind !== 'signup';
					bd.appendChild(selectCtl('Shows', [['contact', 'Contact form'], ['newsletter', 'Newsletter sign-up'], ['booking', 'Booking request'], ['chat', 'Chat form'], ['signin', 'Sign-in'], ['signup', 'Sign-up button']], fa.kind, function (v) {
						var wasChat = fa.kind === 'chat';
						fa.kind = v;
						if ((v === 'chat') !== wasChat) fa.form = '';
						put();
						select(el, { force: true });
					}));
					if (!isForm) {
						var btnT = 0;
						bd.appendChild(textCtl('Button words', fa.button || '', function (v) { fa.button = v; clearTimeout(btnT); btnT = setTimeout(put, 600); }, { ph: fa.kind === 'signin' ? 'Sign in' : 'Create your account' }));
						bd.appendChild(hint(fa.kind === 'signin' ? 'The site\'s own sign-in: password reset, gend.me sign-in where the site offers it, and "Create an account" when sign-ups are on.' : 'Shows only when the site takes sign-ups (Settings › General › Anyone can register).'));
						return;
					}
					var box = document.createElement('div');
					box.appendChild(hint('Loading this site\'s forms…'));
					bd.appendChild(box);
					api('forms').then(function (r) {
						box.innerHTML = '';
						if (!r || !r.talk_flows) { box.appendChild(hint('Forms come from Talk Flows, which this site does not have. Visitors see nothing here.')); return; }
						var want = fa.kind === 'chat' ? 'chat' : 'form';
						var list = (r.forms || []).filter(function (f) { return f.type === want; });
						box.appendChild(selectCtl('Form', [['', list.length ? 'Choose a form…' : 'No forms yet']].concat(list.map(function (f) { return [String(f.id), f.title || ('Form ' + f.id)]; })), String(fa.form || ''), function (v) { fa.form = v; put(); }));
						var nu = r['new'] && r['new'][want];
						if (nu) {
							var a = document.createElement('a');
							a.href = nu; a.target = '_blank'; a.rel = 'noopener'; a.className = 'gsb-hint';
							a.textContent = list.length ? 'Make another form in Talk Flows ↗' : 'Make a form in Talk Flows ↗';
							box.appendChild(a);
						}
						box.appendChild(hint('Visitors see nothing here until a form is chosen. The words around it are the template\'s.'));
					}).catch(function (e) { box.innerHTML = ''; box.appendChild(hint('Could not load the forms: ' + e.message)); });
				}]);
			}
			if (/^\[gend_account_menu\b/i.test(liveTxt)) {
				out.push(['gamstyle', 'Account Menu Style', function (bd) {
					var curLayout = /layout\s*=\s*["']?vertical/i.test(liveTxt) ? 'vertical' : 'horizontal';
					bd.appendChild(segCtl('Layout', [['horizontal', 'Horizontal'], ['vertical', 'Vertical']], curLayout, function (v) {
						liveSrcEl.textContent = '[gend_account_menu layout="' + v + '"]';
						var wrap = $('.gend-account-menu-wrap', el);
						if (wrap) wrap.setAttribute('data-layout', v);
						changed();
					}));
					bd.appendChild(colorCtl(el, '--gam-bg', 'Pill background', { ph: 'rgba(255,255,255,.06)' }));
					bd.appendChild(colorCtl(el, '--gam-border', 'Pill border', { ph: 'rgba(255,255,255,.12)' }));
					bd.appendChild(colorCtl(el, '--gam-color', 'Pill text', { ph: '#e2e8f0' }));
					bd.appendChild(colorCtl(el, '--gam-active-bg', 'Active pill fill', { ph: 'rgba(182,8,201,.22)' }));
					bd.appendChild(colorCtl(el, '--gam-active-border', 'Active pill border', { ph: 'rgba(225,0,255,.5)' }));
					bd.appendChild(colorCtl(el, '--gam-active-color', 'Active pill text', { ph: '#ffffff' }));
					bd.appendChild(textCtl('Pill corner radius', el.style.getPropertyValue('--gam-radius') || '999px', function (val) {
						if (val) el.style.setProperty('--gam-radius', val); else el.style.removeProperty('--gam-radius');
						changed();
					}, { ph: '999px' }));
					bd.appendChild(textCtl('Gap between pills', el.style.getPropertyValue('--gam-gap') || '8px', function (val) {
						if (val) el.style.setProperty('--gam-gap', val); else el.style.removeProperty('--gam-gap');
						changed();
					}, { ph: '8px' }));
				}]);
			} else if (/^\[(woocommerce_my_account|gend_wallet|gend_account_content)\b/i.test(liveTxt)) {
				out.push(['gaestyle', 'Account Block Style', function (bd) {
					var epM = liveTxt.match(/\[woocommerce_my_account\b[^\]]*endpoint\s*=\s*["']?([\w-]+)/i);
					if (epM) {
						bd.appendChild(selectCtl('Endpoint', [
							['dashboard', 'Dashboard'],
							['orders', 'Orders'],
							['downloads', 'Downloads'],
							['edit-address', 'Addresses'],
							['edit-account', 'Account Details'],
							['payment-methods', 'Payment Methods'],
							['subscriptions', 'Subscriptions'],
							['memberships', 'Memberships'],
							['earnings', 'Earnings']
						], epM[1], function (v) {
							liveSrcEl.textContent = '[woocommerce_my_account endpoint="' + v + '"]';
							changed();
							refreshLive(el);
						}));
					}
					bd.appendChild(colorCtl(el, '--gae-bg', 'Surface / table bg', { ph: 'rgba(255,255,255,.03)' }));
					bd.appendChild(colorCtl(el, '--gae-border', 'Border color', { ph: 'rgba(255,255,255,.10)' }));
					bd.appendChild(colorCtl(el, '--gae-text', 'Text color', { ph: '#e2e8f0' }));
					bd.appendChild(colorCtl(el, '--gae-accent', 'Accent / headers', { ph: '#e100ff' }));
					bd.appendChild(colorCtl(el, '--gae-btn-bg', 'Button background', { ph: '#b608c9' }));
					bd.appendChild(colorCtl(el, '--gae-btn-text', 'Button text', { ph: '#ffffff' }));
					bd.appendChild(textCtl('Corner radius', el.style.getPropertyValue('--gae-radius') || '14px', function (val) {
						if (val) el.style.setProperty('--gae-radius', val); else el.style.removeProperty('--gae-radius');
						changed();
					}, { ph: '14px' }));

					// Orders column visibility + reorder (only shown when endpoint=orders or downloads)
					if (epM && /^(orders|downloads)$/.test(epM[1])) {
						var colSep = document.createElement('div');
						colSep.className = 'gsb-sep'; colSep.style.cssText = 'margin:14px 0 10px;border-top:1px solid rgba(255,255,255,.08);';
						bd.appendChild(colSep);

						var colHdr = document.createElement('div');
						colHdr.className = 'lbl2';
						colHdr.textContent = 'Table columns';
						colHdr.style.cssText = 'font:600 10px/1 var(--b-mono);letter-spacing:.12em;text-transform:uppercase;color:var(--b-muted);margin-bottom:8px;';
						bd.appendChild(colHdr);

						var colHint = document.createElement('p');
						colHint.className = 'gsb-hint';
						colHint.textContent = 'Show, hide, and reorder table columns. Changes apply live.';
						colHint.style.marginBottom = '10px';
						bd.appendChild(colHint);

						// Default column sets per endpoint
						var colDefs = epM[1] === 'downloads'
							? [
								{ key: 'product',  label: 'Product',  nth: 1 },
								{ key: 'downloads', label: 'Downloads', nth: 2 },
								{ key: 'expires',  label: 'Expires',  nth: 3 },
								{ key: 'actions',  label: 'Actions',  nth: 4 }
							] : [
								{ key: 'order',    label: 'Order',    nth: 1 },
								{ key: 'date',     label: 'Date',     nth: 2 },
								{ key: 'status',   label: 'Status',   nth: 3 },
								{ key: 'total',    label: 'Total',    nth: 4 },
								{ key: 'actions',  label: 'Actions',  nth: 5 }
							];

						// Read saved order/visibility from data attr
						var savedCols = el.getAttribute('data-gae-cols');
						var cols = savedCols ? JSON.parse(savedCols) : colDefs.map(function(c) { return { key: c.key, label: c.label, visible: true }; });
						// Ensure any new cols exist
						colDefs.forEach(function(def) {
							if (!cols.find(function(c) { return c.key === def.key; })) {
								cols.push({ key: def.key, label: def.label, visible: true });
							}
						});

						function applyColsCss() {
							// Build CSS that reorders and hides columns using nth-child
							var rules = [];
							// Hide hidden cols
							cols.forEach(function(c, i) {
								var origNth = (colDefs.find(function(d) { return d.key === c.key; }) || {}).nth;
								if (origNth === undefined) return;
								if (!c.visible) {
									rules.push('.gend-ep-styled table.shop_table th:nth-child(' + origNth + '),.gend-ep-styled table.shop_table td:nth-child(' + origNth + '){display:none!important}');
								}
							});
							// Apply reorder via order property (flex display on tr)
							rules.push('.gend-ep-styled table.shop_table tr{display:flex;flex-wrap:nowrap;align-items:center}');
							rules.push('.gend-ep-styled table.shop_table th,.gend-ep-styled table.shop_table td{flex:1;min-width:0}');
							cols.forEach(function(c, visIdx) {
								var origNth = (colDefs.find(function(d) { return d.key === c.key; }) || {}).nth;
								if (origNth === undefined) return;
								rules.push('.gend-ep-styled table.shop_table th:nth-child(' + origNth + '),.gend-ep-styled table.shop_table td:nth-child(' + origNth + '){order:' + visIdx + '}');
							});
							var styleId = 'gae-col-style-' + (el.getAttribute('data-gsb-id') || 'x');
							var existing = document.getElementById(styleId);
							if (!existing) { existing = document.createElement('style'); existing.id = styleId; document.head.appendChild(existing); }
							existing.textContent = rules.join('');
							el.setAttribute('data-gae-cols', JSON.stringify(cols));
							changed();
						}

						function buildColList() {
							var list = document.createElement('div');
							list.style.cssText = 'display:flex;flex-direction:column;gap:4px;';
							cols.forEach(function(col, idx) {
								var row2 = document.createElement('div');
								row2.style.cssText = 'display:flex;align-items:center;gap:6px;padding:6px 8px;border-radius:8px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);cursor:default;';

								var grip = document.createElement('span');
								grip.textContent = '⠿';
								grip.style.cssText = 'color:var(--b-muted);font-size:14px;user-select:none;cursor:grab;';

								var chk = document.createElement('input');
								chk.type = 'checkbox'; chk.checked = col.visible; chk.style.cssText = 'flex:none;accent-color:var(--b-plum);';
								chk.addEventListener('change', function() {
									col.visible = chk.checked;
									applyColsCss();
									bd.querySelectorAll('.gae-col-list').forEach(function(l) { l.remove(); });
									var newList = buildColList(); newList.className = 'gae-col-list';
									bd.appendChild(newList);
								});

								var lbl2 = document.createElement('span');
								lbl2.textContent = col.label;
								lbl2.style.cssText = 'flex:1;font-size:13px;color:' + (col.visible ? 'var(--b-fg)' : 'var(--b-muted)') + ';';

								var upBtn = document.createElement('button');
								upBtn.type = 'button'; upBtn.textContent = '↑'; upBtn.title = 'Move up';
								upBtn.style.cssText = 'background:none;border:none;color:var(--b-muted);cursor:pointer;padding:0 3px;font-size:14px;';
								upBtn.disabled = idx === 0;
								upBtn.addEventListener('click', function() {
									if (idx === 0) return;
									var tmp = cols[idx]; cols[idx] = cols[idx - 1]; cols[idx - 1] = tmp;
									applyColsCss();
									bd.querySelectorAll('.gae-col-list').forEach(function(l) { l.remove(); });
									var newList = buildColList(); newList.className = 'gae-col-list';
									bd.appendChild(newList);
								});

								var dnBtn = document.createElement('button');
								dnBtn.type = 'button'; dnBtn.textContent = '↓'; dnBtn.title = 'Move down';
								dnBtn.style.cssText = 'background:none;border:none;color:var(--b-muted);cursor:pointer;padding:0 3px;font-size:14px;';
								dnBtn.disabled = idx === cols.length - 1;
								dnBtn.addEventListener('click', function() {
									if (idx === cols.length - 1) return;
									var tmp = cols[idx]; cols[idx] = cols[idx + 1]; cols[idx + 1] = tmp;
									applyColsCss();
									bd.querySelectorAll('.gae-col-list').forEach(function(l) { l.remove(); });
									var newList = buildColList(); newList.className = 'gae-col-list';
									bd.appendChild(newList);
								});

								row2.appendChild(grip); row2.appendChild(chk); row2.appendChild(lbl2);
								row2.appendChild(upBtn); row2.appendChild(dnBtn);
								list.appendChild(row2);
							});
							return list;
						}

						var colList = buildColList();
						colList.className = 'gae-col-list';
						bd.appendChild(colList);

						// Apply on load if saved
						if (savedCols) applyColsCss();
					}
				}]);
			} else if (/^\[(gend_order_cards|gend_download_cards|gend_payment_cards)\b/i.test(liveTxt)) {
				var cardMatch = liveTxt.match(/^\[gend_(order|download|payment)_cards/i);
				var cardType = cardMatch ? cardMatch[1].toLowerCase() : 'order';
				out.push(['gocdesign', 'Card Design', function (bd) {
					var fieldDefs = cardType === 'download' ? [
						{ key: 'dl_image',     label: 'Product Image' },
						{ key: 'dl_name',      label: 'Product Name' },
						{ key: 'dl_file',      label: 'File Name' },
						{ key: 'dl_remaining', label: 'Downloads Left' },
						{ key: 'dl_expires',   label: 'Expiry' },
						{ key: 'dl_button',    label: 'Download Button' }
					] : cardType === 'payment' ? [
						{ key: 'pay_icon',    label: 'Card Icon' },
						{ key: 'pay_name',    label: 'Card Name' },
						{ key: 'pay_expires', label: 'Expiry' },
						{ key: 'pay_default', label: 'Default Badge' },
						{ key: 'pay_actions', label: 'Actions' }
					] : [
						{ key: 'order_products', label: 'Product Images' },
						{ key: 'order_number',   label: 'Order #' },
						{ key: 'order_date',     label: 'Date' },
						{ key: 'order_status',   label: 'Status' },
						{ key: 'order_total',    label: 'Total' },
						{ key: 'order_actions',  label: 'Actions' }
					];

					var curTxt = liveSrcEl ? liveSrcEl.textContent.trim() : liveTxt;
					var layoutM = curTxt.match(/\blayout\s*=\s*["']?(list|grid)/i);
					var curLayout = layoutM ? layoutM[1].toLowerCase() : 'list';
					var fieldsM = curTxt.match(/\bfields\s*=\s*["']([^"']*)["']/i);
					var activeKeys = fieldsM
						? fieldsM[1].split(',').map(function (s) { return s.trim(); }).filter(Boolean)
						: fieldDefs.map(function (d) { return d.key; });

					// Build ordered state: active keys first in order, then any hidden keys
					var cardFields = [];
					activeKeys.forEach(function (k) {
						var def = fieldDefs.find(function (d) { return d.key === k; });
						if (def) cardFields.push({ key: def.key, label: def.label, visible: true });
					});
					fieldDefs.forEach(function (def) {
						if (!cardFields.find(function (c) { return c.key === def.key; })) {
							cardFields.push({ key: def.key, label: def.label, visible: false });
						}
					});

					function syncShortcode() {
						var vis = cardFields.filter(function (c) { return c.visible; }).map(function (c) { return c.key; });
						var scName = 'gend_' + cardType + '_cards';
						liveSrcEl.textContent = '[' + scName + ' fields="' + vis.join(',') + '" layout="' + curLayout + '"]';
						var listEl = $('.gend-oc-list', el);
						if (listEl) listEl.setAttribute('data-layout', curLayout);
						changed();
						refreshLive(el);
					}

					bd.appendChild(segCtl('Layout', [['list', 'List'], ['grid', 'Grid']], curLayout, function (v) {
						curLayout = v;
						syncShortcode();
					}));

					var fldHdr = document.createElement('div');
					fldHdr.className = 'lbl2';
					fldHdr.textContent = 'Card items (order & visibility)';
					fldHdr.style.cssText = 'font:600 10px/1 var(--b-mono);letter-spacing:.12em;text-transform:uppercase;color:var(--b-muted);margin:12px 0 8px;';
					bd.appendChild(fldHdr);

					function buildFieldList() {
						var list = document.createElement('div');
						list.className = 'goc-field-list';
						list.style.cssText = 'display:flex;flex-direction:column;gap:4px;margin-bottom:12px;';
						cardFields.forEach(function (cf, idx) {
							var row2 = document.createElement('div');
							row2.style.cssText = 'display:flex;align-items:center;gap:6px;padding:6px 8px;border-radius:8px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);';

							var chk = document.createElement('input');
							chk.type = 'checkbox'; chk.checked = cf.visible; chk.style.cssText = 'flex:none;accent-color:var(--b-plum);';
							chk.addEventListener('change', function () {
								cf.visible = chk.checked;
								syncShortcode();
								bd.querySelectorAll('.goc-field-list').forEach(function (l) { l.remove(); });
								fldHdr.insertAdjacentElement('afterend', buildFieldList());
							});

							var lbl2 = document.createElement('span');
							lbl2.textContent = cf.label;
							lbl2.style.cssText = 'flex:1;font-size:13px;color:' + (cf.visible ? 'var(--b-fg)' : 'var(--b-muted)') + ';';

							var upBtn = document.createElement('button');
							upBtn.type = 'button'; upBtn.textContent = '↑'; upBtn.title = 'Move up';
							upBtn.style.cssText = 'background:none;border:none;color:var(--b-muted);cursor:pointer;padding:0 3px;font-size:14px;';
							upBtn.disabled = idx === 0;
							upBtn.addEventListener('click', function () {
								if (idx === 0) return;
								var tmp = cardFields[idx]; cardFields[idx] = cardFields[idx - 1]; cardFields[idx - 1] = tmp;
								syncShortcode();
								bd.querySelectorAll('.goc-field-list').forEach(function (l) { l.remove(); });
								fldHdr.insertAdjacentElement('afterend', buildFieldList());
							});

							var dnBtn = document.createElement('button');
							dnBtn.type = 'button'; dnBtn.textContent = '↓'; dnBtn.title = 'Move down';
							dnBtn.style.cssText = 'background:none;border:none;color:var(--b-muted);cursor:pointer;padding:0 3px;font-size:14px;';
							dnBtn.disabled = idx === cardFields.length - 1;
							dnBtn.addEventListener('click', function () {
								if (idx === cardFields.length - 1) return;
								var tmp = cardFields[idx]; cardFields[idx] = cardFields[idx + 1]; cardFields[idx + 1] = tmp;
								syncShortcode();
								bd.querySelectorAll('.goc-field-list').forEach(function (l) { l.remove(); });
								fldHdr.insertAdjacentElement('afterend', buildFieldList());
							});

							row2.appendChild(chk); row2.appendChild(lbl2); row2.appendChild(upBtn); row2.appendChild(dnBtn);
							list.appendChild(row2);
						});
						return list;
					}
					bd.appendChild(buildFieldList());

					bd.appendChild(colorCtl(el, '--goc-bg', 'Card background', { ph: 'rgba(255,255,255,.04)' }));
					bd.appendChild(colorCtl(el, '--goc-border', 'Card border', { ph: 'rgba(255,255,255,.10)' }));
					bd.appendChild(colorCtl(el, '--goc-price-color', 'Title / price color', { ph: '#ffffff' }));
					bd.appendChild(colorCtl(el, '--goc-label-color', 'Subtext / date color', { ph: '#94a3b8' }));
					bd.appendChild(colorCtl(el, '--goc-btn-pay-bg', 'Primary button bg', { ph: '#b608c9' }));
					bd.appendChild(colorCtl(el, '--goc-btn-view-color', 'Secondary button text', { ph: '#e2e8f0' }));

					[
						['Corner radius', '--goc-radius', '16px'],
						['Card padding', '--goc-padding', '14px 18px'],
						['Gap between cards', '--goc-gap', '10px'],
						['Item spacing', '--goc-field-gap', '16px'],
						['Thumbnail size', '--goc-thumb-size', '44px'],
						['Thumbnail radius', '--goc-thumb-radius', '10px'],
						['Button radius', '--goc-btn-radius', '999px']
					].forEach(function (spec) {
						bd.appendChild(textCtl(spec[0], el.style.getPropertyValue(spec[1]) || spec[2], function (val) {
							if (val) el.style.setProperty(spec[1], val); else el.style.removeProperty(spec[1]);
							changed();
						}, { ph: spec[2] }));
					});
				}]);
			}
		}

		var n3Sec = el.classList && el.classList.contains('n3-hero-bg') ? el : (el.classList && el.classList.contains('n3-visual-col') && el.closest ? el.closest('.n3-hero-bg') : null);

		if (n3Sec) {

			out.push(['n3colors', 'Hero & Stack Colors', function (bd) {

				bd.appendChild(colorCtl(n3Sec, '--n3-page', 'Page background', { ph: '#f7f4fc' }));

				bd.appendChild(colorCtl(n3Sec, '--n3-accent', 'Primary accent (stack & grid)', { ph: '#b608c9' }));

				bd.appendChild(colorCtl(n3Sec, '--n3-glow', 'Secondary glow / highlight', { ph: '#e06bff' }));

				bd.appendChild(colorCtl(n3Sec, '--n3-accent-dark', 'Accent shadow', { ph: '#8f059e' }));

				bd.appendChild(colorCtl(n3Sec, '--n3-plate-top', '3D plates top', { ph: '#ffffff' }));

				bd.appendChild(colorCtl(n3Sec, '--n3-plate-side', '3D plates edge', { ph: '#ddd1eb' }));

				bd.appendChild(colorCtl(n3Sec, '--n3-line', 'Floor grid lines', { ph: '#d9d1e3' }));

				bd.appendChild(colorCtl(n3Sec, '--n3-grid-lit', 'Hover grid spotlight', { ph: '#b608c9' }));

			}]);

		}

		var rchSec = el.classList && el.classList.contains('rch-hero-bg') ? el : (el.closest ? el.closest('.rch-hero-bg') : null);

		if (rchSec) {

			out.push(['rchcolors', 'AI Builder Colors', function (bd) {

				bd.appendChild(colorCtl(rchSec, '--rch-page', 'Page background', { ph: '#f7f4fc' }));

				bd.appendChild(colorCtl(rchSec, '--rch-accent', 'Primary accent & arcs', { ph: '#b608c9' }));

				bd.appendChild(colorCtl(rchSec, '--rch-glow', 'Ambient glow', { ph: '#e06bff' }));

				bd.appendChild(colorCtl(rchSec, '--rch-ink', 'Heading text', { ph: '#1a1523' }));

				bd.appendChild(colorCtl(rchSec, '--rch-muted', 'Body text', { ph: '#655b78' }));

				bd.appendChild(colorCtl(rchSec, '--rch-panel', 'Bubbles & button fill', { ph: '#ffffff' }));

			}]);

		}

		var hxSec = el.classList && el.classList.contains('hx-hero-bg') ? el : (el.closest ? el.closest('.hx-hero-bg') : null);

		if (hxSec) {

			out.push(['hxcolors', 'Integration Hub Colors', function (bd) {

				bd.appendChild(colorCtl(hxSec, '--hx-bg', 'Background', { ph: '#05070d' }));

				bd.appendChild(colorCtl(hxSec, '--hx-fg', 'Text color', { ph: '#f0f4ff' }));

				bd.appendChild(colorCtl(hxSec, '--hx-accent', 'Magnet & button accent', { ph: '#E06BFF' }));

				bd.appendChild(colorCtl(hxSec, '--hx-dot-base', 'Resting dots color', { ph: '#b8bcc6' }));

				bd.appendChild(colorCtl(hxSec, '--hx-btn-b', 'Button ring glow 2', { ph: '#38bdf8' }));

				bd.appendChild(colorCtl(hxSec, '--hx-btn-c', 'Button ring glow 3', { ph: '#f472b6' }));

			}]);

		}

		if (r === 'section' || r === 'container') out.push(['layout', 'Layout', function (bd) { layoutControls(bd, el); }]);

		out.push(['size', 'Size & position', function (bd) { sizeControls(bd, el); }]);

		out.push(['spacing', 'Spacing', function (bd) { bd.appendChild(boxModel(el, 'padding')); bd.appendChild(boxModel(el, 'margin')); }]);

		if (r !== 'atomic' || k === 'html' || k === 'live') out.push(['type', 'Typography', function (bd) { typeControls(bd, el); }]);

		out.push(['bg', 'Background', function (bd) { bgControls(bd, el); }]);

		out.push(['border', 'Border & corners', function (bd) { borderControls(bd, el); }]);

		out.push(['effects', 'Effects', function (bd) { effectControls(bd, el); }]);

		out.push(['anim', 'Animation', function (bd) { animControls(bd, el); }]);

		out.push(['adv', 'Visibility & advanced', function (bd) { advControls(bd, el); }]);

		return out;

	}



	/*

	 * Settings flyout on the selection toolbar: hover the sliders icon for the same sections as the

	 * sidebar, hover a section to edit it in place. Closes when the pointer moves away.

	 */

	var QUICK = null, quickT = 0;

	/*

	 * Owner 2026-11-27: the settings panel covered the item being edited and popped up in odd places. It is now a

	 * docked panel: it opens on a click of the sliders icon (click again, x or Esc to close), sits on the side of the

	 * workspace away from the selected item, stays where it is while you work and follows the selection. Drag its

	 * header to put it anywhere (remembered); double-click the header to dock it again.

	 */

	var QPOS = null;

	try { QPOS = JSON.parse(localStorage.getItem('gsbQuickPos') || 'null'); } catch (e) { QPOS = null; }

	function quickBusy() {

		var a = document.activeElement;

		if (!QUICK || !a || !QUICK.contains(a)) return false;

		if (a.tagName === 'TEXTAREA' || a.isContentEditable) return true;

		return a.tagName === 'INPUT' && !/^(button|checkbox|radio|submit)$/i.test(a.type || '');

	}

	function openQuick(anchor, opts) {

		opts = opts || {};

		if (!S.sel) return;

		clearTimeout(quickT);

		if (QUICK && !opts.side && !opts.rebuild) { closeQuick(); return; } // the sliders icon toggles it

		var keep = QUICK && opts.rebuild ? { left: QUICK.style.left, top: QUICK.style.top, width: QUICK.style.width, height: QUICK.style.height, stay: QUICK.stay, side: QUICK.side } : null;

		closeQuick();

		QUICK = document.createElement('div');

		QUICK.className = 'gsb-pop gsb-quick';

		QUICK.el = S.sel;

		QUICK.secs = inspectorSections(S.sel);

		QUICK.innerHTML = '<nav class="gsb-quick-nav"><div class="hd" title="Drag to move \u00b7 double-click to dock"></div>' + QUICK.secs.map(function (x) { return '<button type="button" data-q="' + x[0] + '">' + esc(x[1]) + ic('chevr', 'sm') + '</button>'; }).join('') + '</nav><div class="gsb-quick-body"></div><button type="button" class="gsb-quick-x" title="Close (Esc)" aria-label="Close settings">\u00d7</button>';

		$('.hd', QUICK).textContent = nameOf(S.sel);

		document.body.appendChild(QUICK);

		// sections switch on click (hover switching changed the section while the pointer crossed the list)

		QUICK.addEventListener('click', function (e) {

			if (e.target.closest('.gsb-quick-x')) { closeQuick(); return; }

			var b = e.target.closest('[data-q]'); if (b) quickShow(b.getAttribute('data-q'));

		});

		QUICK.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !POP) { e.stopPropagation(); e.preventDefault(); closeQuick(); } });

		quickDrag($('.hd', QUICK));

		if (keep) {

			['left', 'top', 'width', 'height'].forEach(function (p) { QUICK.style[p] = keep[p]; });

			QUICK.stay = keep.stay; QUICK.side = keep.side;

		} else if (opts.side === 'right') {

			// beside the Layers panel

			QUICK.stay = true; QUICK.side = 'right';

			var r = anchor.getBoundingClientRect(), panel = left0() || anchor.closest('.gsb-left') || anchor, pr = panel.getBoundingClientRect();
			var placeLeft = pr.left > (window.innerWidth / 2);
			var avail = placeLeft ? (pr.left - 24) : (window.innerWidth - pr.right - 24);
			var w = Math.min(window.innerWidth - 24, Math.max(400, Math.min(580, avail)));

			var top = clamp(r.top - 20, 70, window.innerHeight - 300);

			QUICK.style.width = w + 'px';

			QUICK.style.left = (placeLeft ? Math.max(12, pr.left - w - 10) : Math.min(pr.right + 10, window.innerWidth - w - 12)) + 'px';

			QUICK.style.top = top + 'px';

			QUICK.style.height = Math.min(640, window.innerHeight - top - 16) + 'px';

		} else dockQuick();

		quickShow(S.quickSec && QUICK.secs.some(function (x) { return x[0] === S.quickSec; }) ? S.quickSec : 'content');

	}

	/** Where the selected item sits in the editor window. */

	function selScreenRect(el) {

		if (!el || !S.frame) return null;

		var fr = S.frame.getBoundingClientRect(), r = el.getBoundingClientRect(), k = S.scale || 1;

		return { left: fr.left + r.left * k, right: fr.left + r.right * k, top: fr.top + r.top * k, bottom: fr.top + r.bottom * k };

	}

	function dockQuick() {

		if (!QUICK) return;

		var vw = window.innerWidth, vh = window.innerHeight;

		var w = Math.min(vw < 900 ? 440 : 560, vw - 24);

		var topBar = $('.gsb-top', app), top0 = topBar ? Math.round(topBar.getBoundingClientRect().bottom) + 10 : 70;

		var left, top = top0;

		if (QPOS && typeof QPOS.x === 'number') {

			left = clamp(QPOS.x, 8, vw - w - 8);

			top = clamp(QPOS.y, 8, vh - 240);

		} else {

			// the side of the workspace with more room next to the selected item

			var ws = ($('.gsb-scroll', app) || app).getBoundingClientRect(), r = selScreenRect(S.sel);

			var roomL = r ? r.left - ws.left : 0, roomR = r ? ws.right - r.right : 1, room = Math.max(roomL, roomR) - 28;

			// narrower (down to 400px) when that keeps it clear of the selected item

			if (r && room < w && room >= 400) w = room;

			left = roomR >= roomL ? ws.right - w - 14 : ws.left + 14;

			left = clamp(left, 8, vw - w - 8);

		}

		QUICK.style.width = w + 'px';

		QUICK.style.left = left + 'px';

		QUICK.style.top = top + 'px';

		QUICK.style.height = Math.max(260, Math.min(680, vh - top - 16)) + 'px';

	}

	function quickDrag(handle) {

		handle.addEventListener('dblclick', function () { QPOS = null; try { localStorage.removeItem('gsbQuickPos'); } catch (e) { /* storage off */ } dockQuick(); });

		handle.addEventListener('pointerdown', function (e) {

			if (e.button !== 0 || !QUICK) return;

			e.preventDefault();

			var q = QUICK, r = q.getBoundingClientRect(), dx = e.clientX - r.left, dy = e.clientY - r.top;

			parentGesture(function (ev) {

				q.style.left = clamp(ev.clientX - dx, 8, window.innerWidth - r.width - 8) + 'px';

				q.style.top = clamp(ev.clientY - dy, 8, window.innerHeight - 120) + 'px';

			}, function () {

				QPOS = { x: parseFloat(q.style.left), y: parseFloat(q.style.top) };

				q.style.height = Math.max(260, Math.min(680, window.innerHeight - QPOS.y - 16)) + 'px';

				try { localStorage.setItem('gsbQuickPos', JSON.stringify(QPOS)); } catch (err) { /* storage off */ }

			});

		});

	}

	function placeQuick() { /* kept for older callers: the panel no longer follows the toolbar */ }

	function quickShow(id, keepScroll) {

		if (!QUICK) return;

		if (keepScroll) QUICK.secs = inspectorSections(QUICK.el);

		var x = QUICK.secs.filter(function (y) { return y[0] === id; })[0] || QUICK.secs[0];

		QUICK.cur = x[0];

		S.quickSec = x[0];

		$$('[data-q]', QUICK).forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-q') === x[0]); });

		var bd = $('.gsb-quick-body', QUICK), st = keepScroll ? bd.scrollTop : 0;

		bd.innerHTML = '';

		var wrap = document.createElement('div');

		wrap.className = 'gsb-quick-sec';

		x[2](wrap);

		if (!wrap.childNodes.length) wrap.innerHTML = '<p class="gsb-hint">Nothing to set here for this item.</p>';

		bd.appendChild(wrap);

		bd.scrollTop = st;

	}

	function quickCloseSoon() {

		clearTimeout(quickT);

		if (QUICK && QUICK.stay) return;

		quickT = setTimeout(function () {

			if (!QUICK) return;

			if (QUICK.matches(':hover') || (POP && POP.matches(':hover'))) return;

			var q = $('[data-ov="quick"]', app);

			if (q && q.matches(':hover')) return;

			closeQuick();

		}, 350);

	}

	function closeQuick() { clearTimeout(quickT); var fromLayers = QUICK && QUICK.side === 'right'; if (QUICK) { QUICK.remove(); QUICK = null; } if (fromLayers && S.left && !S.leftPinned) closeLeftSoon(); if (OV) { var qb = $('[data-ov="quick"]', OV); if (qb) qb.classList.remove('is-on'); } }

	function wireInspector() {

		var body = $('.gsb-right-body', app);

		body.addEventListener('click', function (e) {

			if (S.rightTab !== 'block') return;

			var sb = e.target.closest('.gsb-sec > button');

			if (sb) { var sec = sb.parentNode; sec.classList.toggle('is-open'); openSecs[sec.getAttribute('data-sec')] = sec.classList.contains('is-open'); return; }

			var cb = e.target.closest('[data-crumb]');

			if (cb) { select(S.crumbs[+cb.getAttribute('data-crumb')]); }

		});

		body.addEventListener('change', function (e) {

			if (e.target.getAttribute('data-in') === 'name' && S.sel) { setAttr(S.sel, 'data-gsb-name', e.target.value.trim() && e.target.value.trim() !== nameOf(S.sel) ? e.target.value.trim() : (e.target.value.trim() ? S.sel.getAttribute('data-gsb-name') : '')); renderLayers(); }

		});

	}



	/* ---------------------------------------------------------------- control builders */

	function field(label, prop, inner, opts) {

		opts = opts || {};

		var f = document.createElement('div');

		f.className = 'gsb-f' + (opts.set ? ' is-set' : '') + (opts.span ? '' : '');

		f.innerHTML = '<label' + (opts.scrub ? ' class="scrub"' : '') + '>' + esc(label) + (opts.resp && S.dev !== 'd' ? '<span class="bp">' + (S.dev === 'm' ? '??' : '?') + '</span>' : '') + (opts.set && opts.clear ? '<button type="button" class="clr" title="Reset">reset</button>' : '') + '</label>';

		if (typeof inner === 'string') f.insertAdjacentHTML('beforeend', inner); else f.appendChild(inner);

		if (opts.set && opts.clear) $('.clr', f).addEventListener('click', function () { opts.clear(); renderRight(); });

		return f;

	}

	function splitUnit(v) {

		var m = String(v || '').trim().match(/^(-?[\d.]+)\s*(px|%|svh|dvh|lvh|vw|vh|vmin|vmax|rem|em|ch|fr|s|deg)?$/);

		return m ? { n: m[1], u: m[2] || '' } : { n: v || '', u: '' };

	}

	function unitCtl(el, prop, label, o) {

		o = o || {};

		var units = o.units || ['px', '%', 'rem', 'vw', 'vh', 'auto'];

		var own = ownS(el, prop), cur = getS(el, prop) || own;

		var sp = splitUnit(cur);

		if (sp.u && !o.unitless && units.indexOf(sp.u) < 0) units = units.concat([sp.u]);

		var ph = o.ph != null ? o.ph : (computed(el, prop) || '').replace(/(\.\d)\d+/g, '$1');

		var isWord = sp.n !== '' && isNaN(parseFloat(sp.n));

		var u = isWord ? 'auto' : (sp.u || (o.unitless ? '' : units[0]));

		var wrap = document.createElement('div');

		wrap.className = 'gsb-unit';

		wrap.innerHTML = '<input type="text" inputmode="decimal" value="' + esc(isWord ? cur : sp.n) + '" placeholder="' + esc(ph) + '">' + (o.unitless ? '' : '<select>' + units.map(function (x) { return '<option' + (x === u ? ' selected' : '') + '>' + x + '</option>'; }).join('') + '</select>');

		var inp = $('input', wrap), sel = $('select', wrap);

		var apply = function () {

			var v = inp.value.trim();

			if (v === '') { setS(el, prop, ''); return; }

			if (sel && sel.value === 'auto') { setS(el, prop, 'auto'); return; }

			if (isNaN(parseFloat(v)) || /[a-z(]/i.test(v)) { setS(el, prop, v); return; }

			if (prop === 'width' && !ownS(el, 'max-width')) { setS(el, prop, v + (sel ? sel.value : (o.unit || '')), { silent: true }); liftWidthCap(el); changed(); return; }

			setS(el, prop, v + (sel ? sel.value : (o.unit || '')));

		};

		inp.addEventListener('input', apply);

		inp.addEventListener('keydown', function (e) {

			if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;

			e.preventDefault();

			var n = parseFloat(inp.value || ph) || 0, st = (e.shiftKey ? 10 : 1) * (o.step || 1);

			inp.value = round(n + (e.key === 'ArrowUp' ? st : -st), 3);

			apply();

		});

		if (sel) sel.addEventListener('change', apply);

		var f = field(label, prop, wrap, { resp: RESP.has(prop), scrub: true, set: !!own, clear: function () { setS(el, prop, ''); } });

		scrub($('label', f), inp, apply, o.step || 1);

		return f;

	}

	/** Drag the label left/right to change the number, like Figma. */

	function scrub(label, inp, apply, step) {

		label.addEventListener('pointerdown', function (e) {

			if (e.target.closest('.clr')) return;

			e.preventDefault();

			var sx = e.clientX, base = parseFloat(inp.value || inp.placeholder) || 0;

			label.setPointerCapture(e.pointerId);

			var mv = function (ev) { inp.value = round(base + Math.round((ev.clientX - sx) / 2) * step * (ev.shiftKey ? 10 : 1), 3); apply(); };

			var up = function () { label.removeEventListener('pointermove', mv); label.removeEventListener('pointerup', up); };

			label.addEventListener('pointermove', mv);

			label.addEventListener('pointerup', up);

		});

	}

	function segCtl(label, opts, cur, onPick, o) {

		o = o || {};

		var d = document.createElement('div');

		d.className = 'gsb-segs';

		d.innerHTML = opts.map(function (x) { return '<button type="button" data-v="' + esc(x[0]) + '" aria-pressed="' + (String(cur) === String(x[0])) + '" title="' + esc(x[2] || x[1]) + '">' + (x[3] ? ic(x[3], 'sm') : esc(x[1])) + '</button>'; }).join('');

		d.addEventListener('click', function (e) {

			var b = e.target.closest('button');

			if (!b) return;

			var v = b.getAttribute('data-v');

			if (o.toggle && String(cur) === v) v = '';

			onPick(v);

			cur = v;

			$$('button', d).forEach(function (x) { x.setAttribute('aria-pressed', x.getAttribute('data-v') === v); });

		});

		return label ? field(label, '', d, { resp: o.resp, set: o.set, clear: o.clear }) : d;

	}

	function styleSeg(el, prop, label, opts) {

		var own = ownS(el, prop);

		return segCtl(label, opts, getS(el, prop) || '', function (v) { setS(el, prop, v); }, { resp: RESP.has(prop), set: !!own, clear: function () { setS(el, prop, ''); }, toggle: true });

	}

	function selectCtl(label, opts, cur, onPick, o) {

		var s = document.createElement('select');

		s.innerHTML = opts.map(function (x) { return '<option value="' + esc(x[0]) + '"' + (String(x[0]) === String(cur) ? ' selected' : '') + '>' + esc(x[1]) + '</option>'; }).join('');

		s.addEventListener('change', function () { onPick(s.value); });

		return label ? field(label, '', s, o || {}) : s;

	}

	function textCtl(label, val, onSet, o) {

		o = o || {};

		var i = document.createElement(o.area ? 'textarea' : 'input');

		if (!o.area) i.type = 'text'; else i.rows = o.rows || 3;

		i.value = val || '';

		if (o.ph) i.placeholder = o.ph;

		i.addEventListener('input', function () { onSet(i.value); });

		return label ? field(label, '', i) : i;

	}

	function toggleCtl(label, on, onSet) {

		var l = document.createElement('label');

		l.style.cssText = 'display:flex;align-items:center;gap:10px;color:var(--b-soft);font-size:13.5px;cursor:pointer';

		l.innerHTML = '<input type="checkbox"' + (on ? ' checked' : '') + '><span></span>';

		$('span', l).textContent = label;

		$('input', l).addEventListener('change', function (e) { onSet(e.target.checked); });

		return l;

	}

	function grid(n, items) { var d = document.createElement('div'); d.className = 'gsb-' + n; items.forEach(function (i) { if (i) d.appendChild(i); }); return d; }

	/** Focus point for an <img>: click or drag on the whole picture; writes object-position (all screen sizes). */
	function focusPicker(img) {
		var KW = { left: 0, top: 0, center: 50, right: 100, bottom: 100 };
		var cur = (img.style.objectPosition || (S.win ? S.win.getComputedStyle(img).objectPosition : '') || '50% 50%').trim().split(/\s+/);
		var pos = [0, 1].map(function (i) { var v = cur[i] || '50%'; return v in KW ? KW[v] : (/%$/.test(v) ? parseFloat(v) : 50); });
		var wrap = document.createElement('div');
		wrap.className = 'gsb-focus-pick';
		var pic = document.createElement('img');
		pic.alt = '';
		pic.draggable = false;
		pic.src = img.currentSrc || img.getAttribute('src') || '';
		var dot = document.createElement('span');
		dot.className = 'focus';
		wrap.appendChild(pic);
		wrap.appendChild(dot);
		var out = document.createElement('small');
		out.className = 'gsb-focus-val';
		function show() {
			dot.style.left = pos[0] + '%'; dot.style.top = pos[1] + '%';
			out.textContent = (pos[0] === 50 && pos[1] === 50) ? 'Centre' : Math.round(pos[0]) + '% across, ' + Math.round(pos[1]) + '% down';
		}
		function write(silent) { setS(img, 'object-position', pos[0] === 50 && pos[1] === 50 ? '' : Math.round(pos[0]) + '% ' + Math.round(pos[1]) + '%', { silent: silent }); if (silent) drawOverlay(); }
		function at(e) {
			var r = pic.getBoundingClientRect();
			pos = [clamp((e.clientX - r.left) / r.width * 100, 0, 100), clamp((e.clientY - r.top) / r.height * 100, 0, 100)];
			show(); write(true);
		}
		wrap.addEventListener('pointerdown', function (e) {
			if (e.button !== 0) return;
			e.preventDefault();
			try { wrap.setPointerCapture(e.pointerId); } catch (x) {}
			at(e);
			var mv = function (ev) { at(ev); };
			var up = function () { wrap.removeEventListener('pointermove', mv); wrap.removeEventListener('pointerup', up); wrap.removeEventListener('pointercancel', up); changed(); };
			wrap.addEventListener('pointermove', mv);
			wrap.addEventListener('pointerup', up);
			wrap.addEventListener('pointercancel', up);
		});
		show();
		var box = document.createElement('div');
		box.appendChild(wrap);
		var row = document.createElement('div');
		row.className = 'gsb-focus-row';
		row.appendChild(out);
		row.appendChild(btn('Centre', function () { pos = [50, 50]; show(); write(false); }));
		box.appendChild(row);
		return field('Focus point · click or drag to the spot to keep in view', '', box);
	}
	function btn(label, fn, cls, icon) { var b = document.createElement('button'); b.type = 'button'; b.className = 'gsb-mini-btn ' + (cls || ''); b.innerHTML = (icon ? ic(icon, 'sm') : '') + esc(label); b.addEventListener('click', fn); return b; }

	function btnRow(list) { var d = document.createElement('div'); d.className = 'gsb-btn-row'; list.forEach(function (b) { d.appendChild(b); }); return d; }

	function hint(t) { var p = document.createElement('p'); p.className = 'gsb-hint'; p.textContent = t; return p; }



	/* Colours: brand presets first (they follow the style guide), any colour as hex. */

	function presetVar(slug) { return 'var(--wp--preset--color--' + slug + ')'; }

	function colorLabel(v) {

		var m = String(v || '').match(/--wp--preset--color--([a-z0-9-]+)/);

		if (m) { var p = (C.palette || []).filter(function (x) { return x.slug === m[1]; })[0]; return p ? p.name : m[1]; }

		return v || '';

	}

	function swatchBg(v) {

		if (!v) return 'transparent';

		var m = String(v).match(/--wp--preset--color--([a-z0-9-]+)/);

		if (m) {

			var p = (C.palette || []).filter(function (x) { return x.slug === m[1]; })[0];

			if (p && p.color) return p.color;

			if (S && S.win && S.doc) {

				var cv = S.win.getComputedStyle(S.doc.documentElement).getPropertyValue('--wp--preset--color--' + m[1]).trim();

				if (cv) return cv;

			}

		}

		return v;

	}

	function colorCtl(el, prop, label, o) {

		o = o || {};

		var cur = o.get ? o.get() : el.style.getPropertyValue(prop).trim();

		var set = o.set || function (v) { setS(el, prop, v); };

		var d = document.createElement('div');

		d.className = 'gsb-color';

		d.innerHTML = '<button type="button" class="sw"><i style="background:' + esc(swatchBg(cur || o.ph)) + '"></i></button><input type="text" placeholder="' + esc(o.ph || computed(el, prop) || 'none') + '" value="' + esc(colorLabel(cur)) + '">';

		var inp = $('input', d);

		$('.sw', d).addEventListener('click', function (e) {

			var r = e.currentTarget.getBoundingClientRect();

			colorPop(r.left, r.bottom + 6, cur, function (v) { cur = v; set(v); $('.sw i', d).style.background = swatchBg(v); inp.value = colorLabel(v); }, false, r);

		});

		inp.addEventListener('change', function () {

			var v = inp.value.trim();

			var p = (C.palette || []).filter(function (x) { return x.name.toLowerCase() === v.toLowerCase() || x.slug === v; })[0];

			v = p ? presetVar(p.slug) : v;

			cur = v; set(v); $('.sw i', d).style.background = swatchBg(v);

		});

		return field(label, prop, d, { set: !!cur, clear: function () { set(''); } });

	}

	function hex8(hex, a) {

		hex = String(hex || '').replace('#', '');

		if (hex.length === 3) hex = hex.split('').map(function (c) { return c + c; }).join('');

		hex = hex.slice(0, 6);

		if (a >= 1) return '#' + hex;

		return '#' + hex + ('0' + Math.round(clamp(a, 0, 1) * 255).toString(16)).slice(-2);

	}

	function resolveColor(v) {

		var m = String(v || '').match(/--wp--preset--color--([a-z0-9-]+)/);

		if (m) { var p = (C.palette || []).filter(function (x) { return x.slug === m[1]; })[0]; return p && /^#/.test(p.color) ? p.color : '#b608c9'; }

		return /^#/.test(v || '') ? v : '#ffffff';

	}

	function colorPop(x, y, cur, onPick, inline, anchor) {

		var pop = popover(x, y, '', true, anchor);

		pop.classList.add('pad');

		pop.style.width = '280px';

		var sw = (C.palette || []).filter(function (p) { return !/color-mix|currentColor/.test(p.color); });

		pop.innerHTML = '<div class="lbl2">Brand colours</div><div class="gsb-swatches"><button type="button" class="none" data-c="" title="None"></button>' +

			sw.map(function (p) { var v = presetVar(p.slug); return '<button type="button" data-c="' + esc(v) + '" title="' + esc(p.name) + '" style="background:' + esc(p.color) + '"' + (v === cur ? ' class="on"' : '') + '></button>'; }).join('') +

			'</div><div class="lbl2">Any colour</div><div class="row"><input type="color" value="' + esc(resolveColor(cur).slice(0, 7)) + '"><input type="range" min="0" max="100" value="100" title="Opacity"><span class="op" style="width:38px;text-align:right;color:var(--b-muted)">100%</span></div>' +

			'<p class="gsb-hint" style="margin-top:10px">Brand colours follow the style guide. A custom colour stays fixed. Pick a colour, then set its opacity.</p>' +

			'<div style="display:flex;justify-content:flex-end;margin-top:8px"><button type="button" class="gsb-mini-btn accent" data-cp-done>Done</button></div>';

		var col = $('input[type=color]', pop), rng = $('input[type=range]', pop);

		var m = String(cur || '').match(/^#([0-9a-f]{6})([0-9a-f]{2})$/i);

		if (m) { rng.value = Math.round(parseInt(m[2], 16) / 2.55); $('.op', pop).textContent = rng.value + '%'; }

		// Owner 2026-11-27: picking a swatch no longer closes the picker, so its opacity can be set straight after.

		var picked = null; // { brand: preset var, hex: its colour } | { hex: custom colour }

		var brandHex = function (v) { var p = sw.filter(function (q) { return presetVar(q.slug) === v; })[0]; return p && /^#/.test(p.color) ? p.color : ''; };

		var apply = function () {

			var a = +rng.value / 100;

			$('.op', pop).textContent = rng.value + '%';

			if (!picked) return;

			if (picked.brand && (a >= 1 || !picked.hex)) { onPick(picked.brand); return; }

			onPick(hex8(picked.hex, a));

		};

		$('.gsb-swatches', pop).addEventListener('click', function (e) {

			var b = e.target.closest('button');

			if (!b) return;

			var v = b.getAttribute('data-c');

			$$('.gsb-swatches button', pop).forEach(function (x) { x.classList.toggle('on', x === b); });

			if (!v) { picked = null; onPick(''); closePop(); return; }

			var hx = brandHex(v);

			picked = { brand: v, hex: hx };

			if (hx) col.value = hx.slice(0, 7);

			apply();

		});

		$('[data-cp-done]', pop).addEventListener('click', function () { closePop(); });

		col.addEventListener('input', function () { picked = { hex: col.value }; apply(); });

		rng.addEventListener('input', function () { if (!picked) picked = { hex: col.value }; apply(); });

		return pop;

	}



	function boxModel(el, prop) {

		var cur = getS(el, prop), own = ownS(el, prop);

		var parts = cur ? cur.split(/\s+/) : [];

		var full = parts.length === 1 ? [parts[0], parts[0], parts[0], parts[0]] : parts.length === 2 ? [parts[0], parts[1], parts[0], parts[1]] : parts.length === 3 ? [parts[0], parts[1], parts[2], parts[1]] : parts.length === 4 ? parts : ['', '', '', ''];

		var cs = S.win.getComputedStyle(el);

		var ph = ['top', 'right', 'bottom', 'left'].map(function (s) { return (cs.getPropertyValue(prop + '-' + s) || '').replace(/\.\d+/, ''); });

		var linked = full[0] === full[1] && full[1] === full[2] && full[2] === full[3];

		var d = document.createElement('div');

		d.className = 'gsb-box-model';

		d.innerHTML = '<span class="lbl">' + prop + '</span>' + ['t', 'r', 'b', 'l'].map(function (s, i) { return '<input class="' + s + '" type="text" value="' + esc(full[i]) + '" placeholder="' + esc(ph[i]) + '">'; }).join('') + '<div class="inner">' + (prop === 'padding' ? 'content' : 'element') + '</div><button type="button" class="lk' + (linked && cur ? ' on' : '') + '" title="Same on all sides">??</button>';

		var ins = $$('input', d), lk = $('.lk', d);

		function apply(src) {

			var vals = ins.map(function (i) { var v = i.value.trim(); return v === '' ? '' : (/^-?[\d.]+$/.test(v) ? v + 'px' : v); });

			if (lk.classList.contains('on') && src) { var v = vals[ins.indexOf(src)]; vals = [v, v, v, v]; ins.forEach(function (i) { i.value = src.value; }); }

			if (vals.every(function (v) { return v === ''; })) { setS(el, prop, ''); return; }

			setS(el, prop, vals.map(function (v, i) { return v || ph[i] || '0'; }).join(' '));

		}

		ins.forEach(function (i) {

			i.addEventListener('input', function () { apply(i); });

			i.addEventListener('keydown', function (e) {

				if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;

				e.preventDefault();

				var n = parseFloat(i.value || i.placeholder) || 0;

				i.value = n + (e.key === 'ArrowUp' ? 1 : -1) * (e.shiftKey ? 10 : 1);

				apply(i);

			});

		});

		lk.addEventListener('click', function () { lk.classList.toggle('on'); });

		return field(prop === 'padding' ? 'Padding' : 'Margin', prop, d, { resp: true, set: !!own, clear: function () { setS(el, prop, ''); } });

	}



	/* ---------------------------------------------------------------- content */

	function contentControls(bd, el, k) {

		var simpleText = !hasElementKids(el);

		if (k === 'heading' || k === 'text') {

			bd.appendChild(segCtl('Tag', [['H1', 'H1'], ['H2', 'H2'], ['H3', 'H3'], ['H4', 'H4'], ['P', 'P'], ['DIV', 'Div']], el.tagName, function (v) { var n = retag(el, v.toLowerCase()); commit(); select(n, { force: true }); }));

		}

		if (/^(heading|text|button|quote|code|details)$/.test(k)) {

			if (simpleText) bd.appendChild(textCtl('Text', el.textContent, function (v) { el.textContent = v; changed(); }, { area: k !== 'button' && k !== 'heading', rows: 3 }));

			else bd.appendChild(hint('Double-click the text on the canvas to edit it in place.'));

		}

		if (k === 'button') {

			var a = el.tagName === 'A' ? el : el.querySelector('a');

			if (a) {

				bd.appendChild(textCtl('Link', a.getAttribute('href'), function (v) { a.setAttribute('href', v); changed(); }, { ph: 'https://' }));
				// Popups (Design Studio > App > Popups): pick one and the button opens it.
				var pops = (window.GSB_LIVE && window.GSB_LIVE.popups) || [];
				if (pops.length) {
					var curHref = a.getAttribute('href') || '';
					bd.appendChild(selectCtl('Open a popup', [['', '- none -']].concat(pops.map(function (pp) { return [pp.href, pp.title]; })), pops.some(function (pp) { return pp.href === curHref; }) ? curHref : '', function (v) { if (v) { a.setAttribute('href', v); a.removeAttribute('target'); a.removeAttribute('rel'); } else if (/^#popup-/.test(a.getAttribute('href') || '')) a.setAttribute('href', '#'); changed(); renderRight && renderRight(); }));
				}

				bd.appendChild(toggleCtl('Open in a new tab', a.target === '_blank', function (on) { if (on) { a.target = '_blank'; a.rel = 'noopener'; } else { a.removeAttribute('target'); a.removeAttribute('rel'); } changed(); }));

			}

			var styleNow = el.classList.contains('gsb-btn--primary') ? 'primary' : el.classList.contains('gsb-btn--secondary') ? 'secondary' : el.classList.contains('gsb-btn--ghost') ? 'ghost' : el.classList.contains('gsb-btn') ? 'plain' : '';

			bd.appendChild(segCtl('Style', [['primary', 'Primary'], ['secondary', 'Outline'], ['ghost', 'Soft'], ['', 'Link']], styleNow, function (v) {

				el.classList.remove('gsb-btn', 'gsb-btn--primary', 'gsb-btn--secondary', 'gsb-btn--ghost');

				if (v) el.classList.add('gsb-btn', 'gsb-btn--' + v);

				changed();

			}));

		}

		if (k === 'image') {

			var img = el.tagName === 'IMG' ? el : el.querySelector('img');

			var pick = document.createElement('button');

			pick.type = 'button';

			pick.className = 'gsb-img-pick';

			if (img) pick.style.backgroundImage = 'url("' + img.currentSrc + '")';

			pick.textContent = img ? '' : 'Choose an image';

			pick.addEventListener('click', function () { AFTER.pickImage(el); });

			bd.appendChild(field(img ? 'Image · click to replace' : 'Image', '', pick));

			if (img) {

				// Owner 2026-11-27: edit the picture in the Design Studio and put it straight back here.

				if (typeof window.gendStudioEdit === 'function') bd.appendChild(btnRow([btn('Edit in Design Studio', function () {

					var mm = (img.className || '').match(/(?:^|\s)wp-image-(\d+)(?:\s|$)/);

					window.gendStudioEdit({

						id: mm ? +mm[1] : 0, url: img.currentSrc || img.getAttribute('src'), name: img.getAttribute('alt') || '', mode: 'page',

						onSaved: function (d) {

							if (!d || !d.url) return;

							img.setAttribute('src', d.url);

							img.removeAttribute('srcset');

							img.removeAttribute('sizes');

							if (d.id && !d.replaced) img.className = ((img.className || '').replace(/(?:^|\s)wp-image-\d+(?=\s|$)/g, '') + ' wp-image-' + d.id).trim();

							changed(); commitSoon(); renderRight();

						}

					});

				}, '', 'image')]));

				bd.appendChild(textCtl('Alt text', img.getAttribute('alt'), function (v) { img.setAttribute('alt', v); changed(); }, { ph: 'Describe the image for screen readers' }));

				bd.appendChild(styleSeg(img, 'object-fit', 'Fit', [['cover', 'Cover'], ['contain', 'Contain'], ['fill', 'Stretch']]));
				// Owner 2026-11-30: pick the focus point of the picture (object-position): the spot that stays in view when it is cropped.
				bd.appendChild(focusPicker(img));

				bd.appendChild(selectCtl('Shape', [['', 'Original'], ['1 / 1', 'Square'], ['4 / 3', 'Landscape 4:3'], ['16 / 9', 'Wide 16:9'], ['3 / 4', 'Portrait 3:4'], ['21 / 9', 'Cinema 21:9']], img.style.aspectRatio || '', function (v) { setS(img, 'aspect-ratio', v); if (v) { setS(img, 'object-fit', img.style.objectFit || 'cover'); setS(img, 'width', img.style.width || '100%'); } }));

			}

		}

		if (k === 'gallery') {

			bd.appendChild(btnRow([btn('Add images', function () { AFTER.pickGallery(el); }, 'accent', 'plus'), btn('Clear', function () { el.innerHTML = ''; changed(); })]));

			bd.appendChild(colsCtl(el));

		}

		if (k === 'video') {

			var v = el.tagName === 'VIDEO' ? el : el.querySelector('video');

			bd.appendChild(btnRow([btn(v ? 'Replace video' : 'Choose video', function () { AFTER.pickVideo(el); }, 'accent', 'video'), v ? btn('Poster image', function () { media({ title: 'Poster', type: 'image' }, function (att) { v.setAttribute('poster', att.url); changed(); }); }) : null].filter(Boolean)));

			if (v) {

				[['autoplay', 'Autoplay'], ['loop', 'Loop'], ['muted', 'Muted'], ['controls', 'Show controls'], ['playsinline', 'Play inline on phones']].forEach(function (x) {

					bd.appendChild(toggleCtl(x[1], v.hasAttribute(x[0]), function (on) { if (on) v.setAttribute(x[0], ''); else v.removeAttribute(x[0]); changed(); }));

				});

			}

		}

		if (k === 'embed') {

			var f = el.tagName === 'IFRAME' ? el : el.querySelector('iframe');

			if (f) bd.appendChild(textCtl('Address', f.getAttribute('src'), function (val) { f.setAttribute('src', embedUrl(val)); changed(); }, { ph: 'YouTube, Vimeo, Maps or any page' }));

		}

		if (k === 'list') {

			bd.appendChild(segCtl('Type', [['UL', 'Bullets'], ['OL', 'Numbers']], el.tagName, function (t) { var n = retag(el, t.toLowerCase()); commit(); select(n, { force: true }); }));

			bd.appendChild(toggleCtl('Hide the markers', el.classList.contains('is-style-none') || el.style.paddingLeft === '0px', function (on) { el.style.listStyleType = on ? 'none' : ''; el.style.paddingLeft = on ? '0px' : ''; changed(); }));

		}

		if (k === 'live') {

			var srcEl = $('.gsb-live-src', el), ph = $('[data-gs-live-block]', el);

			if (srcEl) {

				bd.appendChild(textCtl('Shortcode', srcEl.textContent.trim(), debounce(function (v) { srcEl.textContent = v; changed(); refreshLive(el); }, 600), { area: true, rows: 2 }));

				bd.appendChild(hint('Set options inside the brackets, e.g. [products limit="8" columns="4"] or an id="…".'));

			}

			if (ph) {

				bd.appendChild(field('Widget', '', '<div class="gsb-hint" style="font-family:var(--b-mono)">' + esc(ph.getAttribute('data-gs-live-block')) + '</div>'));

				bd.appendChild(textCtl('Options (JSON)', ph.getAttribute('data-gs-attrs') || '{}', debounce(function (v) {

					try { var o = JSON.parse(v || '{}'); var j = JSON.stringify(o); if (j === '{}') ph.removeAttribute('data-gs-attrs'); else ph.setAttribute('data-gs-attrs', j); changed(); refreshLive(el); } catch (e) { /* keep typing */ }

				}, 700), { area: true, rows: 3 }));

			}

			bd.appendChild(btnRow([btn('Refresh preview', function () { refreshLive(el); }, '', 'refresh')]));

			bd.appendChild(hint('This part runs live on the site (carts, accounts, feeds update for each visitor). The canvas shows a preview.'));

		}

		if (k === 'shape') {

			bd.appendChild(selectCtl('Shape', [['rect', 'Rectangle'], ['rounded', 'Rounded'], ['circle', 'Circle'], ['pill', 'Pill'], ['triangle', 'Triangle'], ['diamond', 'Diamond'], ['hexagon', 'Hexagon'], ['star', 'Star'], ['blob', 'Blob'], ['ring', 'Ring'], ['line', 'Line'], ['arrow', 'Arrow']], el.getAttribute('data-gsb-shape'), function (v) { setAttr(el, 'data-gsb-shape', v); }));

			bd.appendChild(colorCtl(el, el.getAttribute('data-gsb-shape') === 'ring' ? 'border-color' : 'background-color', 'Fill'));

			bd.appendChild(hint('Use Background for gradients or an image fill, and Effects for glass, blur and blend.'));

		}

		if (k === 'spacer') bd.appendChild(hint('Drag the bottom handle on the canvas to change the height.'));

		if (k === 'icon') bd.appendChild(textCtl('Symbol', el.textContent, function (val) { el.textContent = val; changed(); }, { ph: '✦ ★ ⚡ ✓ →' }));

		if (k === 'shortcode') bd.appendChild(textCtl('Shortcode', el.textContent, function (val) { el.textContent = val; changed(); }, { area: true, rows: 3 }));

		if (k === 'block') bd.appendChild(hint('A WordPress block (' + el.getAttribute('data-gsb-name') + '). It is kept exactly as it is; move it between sections, or edit its markup.'));

		if (k === 'html' || k === 'block' || k === 'form' || k === 'table' || k === 'graphic' || k === 'shortcode') bd.appendChild(btnRow([btn('Edit HTML', function () { editHtml(el); }, '', 'code')]));

		if (k === 'section' || k === 'container') {

			var n = kids(el).length;

			bd.appendChild(hint(n ? n + ' item' + (n === 1 ? '' : 's') + ' inside. Drop widgets in, or double-click a child to select it.' : 'Empty. Drag widgets from the + panel into it.'));

			bd.appendChild(selectCtl('HTML tag', [['SECTION', 'section'], ['DIV', 'div'], ['ARTICLE', 'article'], ['ASIDE', 'aside'], ['HEADER', 'header'], ['FOOTER', 'footer'], ['NAV', 'nav']], el.tagName, function (t) { var nn = retag(el, t.toLowerCase()); commit(); select(nn, { force: true }); }));

		}

	}

	function hasElementKids(el) { for (var i = 0; i < el.children.length; i++) { if (el.children[i].tagName !== 'BR') return true; } return false; }

	function embedUrl(u) {

		var m = String(u).match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/shorts\/)([\w-]{6,})/);

		if (m) return 'https://www.youtube-nocookie.com/embed/' + m[1];

		m = String(u).match(/vimeo\.com\/(\d+)/);

		if (m) return 'https://player.vimeo.com/video/' + m[1];

		return u;

	}

	function colsCtl(el) {

		var cur = getS(el, 'grid-template-columns');
		// Phone view: with no phone columns set, show the default gsb-front.css applies there (1, galleries 2).
		if (S.dev === 'm' && !el.style.getPropertyValue('--gsb-m-grid-template-columns').trim()) cur = 'repeat(' + (el.classList.contains('gsb-gallery') ? 2 : 1) + ', minmax(0, 1fr))';

		var m = cur.match(/repeat\((\d+)/);

		var n = m ? m[1] : '';

		return segCtl('Columns', [['1', '1'], ['2', '2'], ['3', '3'], ['4', '4'], ['5', '5'], ['6', '6']], n, function (v) { setS(el, 'grid-template-columns', v ? 'repeat(' + v + ', minmax(0, 1fr))' : ''); }, { resp: true });

	}



	/* ---------------------------------------------------------------- layout */

	function layoutControls(bd, el) {

		var lay = layoutOf(el);

		if (role(el) === 'section') {

			var pinLen = el.hasAttribute('data-gsb-pin') ? String(parseFloat(el.style.getPropertyValue('--gsb-pin')) || 200) : '';

			bd.appendChild(segCtl('Pin while scrolling', [['', 'Off'], ['100', '1×'], ['200', '2×'], ['300', '3×'], ['500', '5×']], pinLen, function (v) { setPin(el, v); }));

			bd.appendChild(hint('A pinned section holds still for that many screens of scrolling while things inside it move (set their motion on the timeline).'));

		}

		bd.appendChild(segCtl('Arrange', [['stack', 'Stack', 'Stacked, top to bottom', 'container'], ['row', 'Row', 'Side by side', 'row'], ['grid', 'Grid', 'Grid', 'grid'], ['free', 'Free', 'Free placement', 'free']], lay, function (v) { setLayout(el, v); renderRight(); }));

		if (lay === 'free') {

			bd.appendChild(hint('Drag items anywhere inside. Hold Alt to turn off snapping. On phones they stack unless you keep free placement.'));

			bd.appendChild(toggleCtl('Keep free placement on phones', el.hasAttribute('data-gsb-mfree'), function (on) { setAttr(el, 'data-gsb-mfree', on); }));

			bd.appendChild(unitCtl(el, 'height', 'Canvas height', { units: ['px', 'vh'] }));

			return;

		}

		if (lay === 'grid') {

			bd.appendChild(colsCtl(el));

		}

		if (lay === 'row' || lay === 'stack') {

			bd.appendChild(styleSeg(el, 'flex-wrap', 'Wrap', [['nowrap', 'No wrap'], ['wrap', 'Wrap']]));

		}

		var mainAxis = lay === 'row' ? 'Horizontal' : 'Vertical';

		bd.appendChild(styleSeg(el, 'justify-content', 'Distribute (' + mainAxis.toLowerCase() + ')', [['flex-start', 'Start'], ['center', 'Center'], ['flex-end', 'End'], ['space-between', 'Spread']]));

		bd.appendChild(styleSeg(el, 'align-items', 'Align', [['flex-start', 'Start'], ['center', 'Center'], ['flex-end', 'End'], ['stretch', 'Fill']]));

		bd.appendChild(unitCtl(el, 'gap', 'Gap', { units: ['px', 'rem', '%'] }));

		if (lay === 'row' && S.dev !== 'd') bd.appendChild(styleSeg(el, 'flex-direction', 'Direction here', [['row', 'Side by side'], ['column', 'Stacked']]));

		else if (lay === 'row') bd.appendChild(hint('Rows stack on phones automatically. Switch to the phone view to change that.'));

	}

	function setLayout(el, v) {

		if (S.dev !== 'd' && (v === 'row' || v === 'stack')) { setS(el, 'flex-direction', v === 'row' ? 'row' : 'column'); return; }

		el.removeAttribute('data-gsb-layout');

		['display', 'flex-direction', 'grid-template-columns'].forEach(function (p) { el.style.removeProperty(p); });

		if (!el.getAttribute('data-gsb')) el.setAttribute('data-gsb', role(el) === 'section' ? 'section' : 'container');

		if (!el.classList.contains('gsb-c') && !el.classList.contains('gsb-section')) el.style.display = v === 'grid' ? 'grid' : v === 'free' ? 'block' : 'flex';

		if (v === 'row') el.style.flexDirection = 'row';

		if (v === 'stack' && !el.classList.contains('gsb-c') && !el.classList.contains('gsb-section')) el.style.flexDirection = 'column';

		if (v === 'grid') { el.setAttribute('data-gsb-layout', 'grid'); el.style.gridTemplateColumns = 'repeat(' + Math.max(2, Math.min(4, kids(el).length || 3)) + ', minmax(0, 1fr))'; }

		if (v === 'free') {

			var cr = el.getBoundingClientRect();

			// Keep everything where it is now, then switch to absolute placement.

			var pos = kids(el).map(function (c) { var r = c.getBoundingClientRect(); return [c, r.left - cr.left, r.top - cr.top, r.width]; });

			el.setAttribute('data-gsb-layout', 'free');

			el.style.height = Math.max(320, Math.round(cr.height)) + 'px';

			pos.forEach(function (p) { p[0].style.left = round(p[1] / cr.width * 100, 2) + '%'; p[0].style.top = Math.round(p[2]) + 'px'; p[0].style.width = round(p[3] / cr.width * 100, 2) + '%'; });

		} else {

			el.style.removeProperty('height');

			kids(el).forEach(function (c) { ['left', 'top'].forEach(function (p) { c.style.removeProperty(p); }); });

		}

		S.roleCache = new WeakMap();

		changed();

	}



	/* ---------------------------------------------------------------- size & position */

	function sizeControls(bd, el) {

		var par = parentSel(el);

		if (el.hasAttribute('data-gsb-pos')) bd.appendChild(btnRow([btn('Reset position', function () { resetPos(el); }, '', 'refresh')]));

		var inFree = isAbs(el);

		if (inFree) {

			bd.appendChild(grid(2, [unitCtl(el, 'left', 'X', { units: ['%', 'px'] }), unitCtl(el, 'top', 'Y', { units: ['px', '%'] })]));

			bd.appendChild(grid(2, [unitCtl(el, 'z-index', 'Layer order', { unitless: true }), unitCtl(el, 'transform', 'Rotate', { units: ['deg'], ph: '0' })]));

			fixRotate(bd, el);

		}

		bd.appendChild(grid(2, [unitCtl(el, 'width', 'Width'), unitCtl(el, 'height', 'Height')]));

		bd.appendChild(grid(2, [unitCtl(el, 'min-height', 'Min height', { units: ['px', 'vh', '%'] }), unitCtl(el, 'max-width', 'Max width')]));

		if (par && !inFree && /row|stack/.test(layoutOf(par))) {

			var grow = /^1/.test(el.style.flex || '');

			bd.appendChild(toggleCtl('Fill the remaining space', grow, function (on) { setS(el, 'flex', on ? '1 1 0' : ''); }));

			bd.appendChild(styleSeg(el, 'align-self', 'Align self', [['flex-start', 'Start'], ['center', 'Center'], ['flex-end', 'End'], ['stretch', 'Fill']]));

		}

		if (role(el) === 'section') bd.appendChild(btnRow([btn('Full screen height', function () { setS(el, 'min-height', '100vh'); renderRight(); }), btn('Content width', function () { setS(el, 'min-height', ''); renderRight(); })]));

	}

	function fixRotate(bd, el) {

		// The rotate control writes transform: rotate(Ndeg).

		var f = $$('.gsb-f', bd).filter(function (x) { return /Rotate/.test(x.textContent); })[0];

		if (!f) return;

		var inp = $('input', f), sel = $('select', f);

		var m = (el.style.transform || '').match(/rotate\((-?[\d.]+)deg\)/);

		inp.value = m ? m[1] : '';

		var ap = function (ev) { ev.stopImmediatePropagation(); setS(el, 'transform', inp.value ? 'rotate(' + parseFloat(inp.value) + 'deg)' : ''); };

		inp.addEventListener('input', ap, true);

		if (sel) sel.style.display = 'none';

	}



	/* ---------------------------------------------------------------- typography */

	var WEIGHTS = [['', 'Default'], ['300', 'Light'], ['400', 'Regular'], ['500', 'Medium'], ['600', 'Semibold'], ['700', 'Bold'], ['800', 'Extra bold'], ['900', 'Black']];

	function typeControls(bd, el) {

		var fams = [['', 'Inherit'], ['var(--gs-font-heading)', 'Heading font'], ['var(--gs-font-body)', 'Body font'], ['var(--gs-font-button)', 'Button font'], ['var(--gs-font-mono)', 'Mono']].concat((C.fonts || []).map(function (f) { return ['var(--wp--preset--font-family--' + f.slug + ')', f.name]; }));

		bd.appendChild(selectCtl('Font', fams, el.style.fontFamily.replace(/\s+/g, ' ').trim(), function (v) { setS(el, 'font-family', v); }, { set: !!el.style.fontFamily, clear: function () { setS(el, 'font-family', ''); } }));

		bd.appendChild(grid(2, [unitCtl(el, 'font-size', 'Size', { units: ['px', 'rem', 'em', 'vw'] }), selectCtl('Weight', WEIGHTS, el.style.fontWeight, function (v) { setS(el, 'font-weight', v); })]));

		bd.appendChild(grid(2, [unitCtl(el, 'line-height', 'Line height', { unitless: true, step: 0.05 }), unitCtl(el, 'letter-spacing', 'Letter spacing', { units: ['em', 'px'], step: 0.01 })]));

		bd.appendChild(colorCtl(el, 'color', 'Colour'));

		bd.appendChild(styleSeg(el, 'text-align', 'Align', [['left', 'Left'], ['center', 'Center'], ['right', 'Right'], ['justify', 'Justify']]));

		bd.appendChild(styleSeg(el, 'text-transform', 'Case', [['none', 'Aa'], ['uppercase', 'AA'], ['lowercase', 'aa'], ['capitalize', 'Aa Bb']]));

		bd.appendChild(segCtl('Style', [['italic', 'Italic'], ['underline', 'Underline'], ['gradient', 'Gradient fill']], el.getAttribute('data-gsb-text-fill') === 'gradient' ? 'gradient' : el.style.fontStyle === 'italic' ? 'italic' : el.style.textDecoration === 'underline' ? 'underline' : '', function (v) {

			setS(el, 'font-style', v === 'italic' ? 'italic' : '', { silent: true });

			setS(el, 'text-decoration', v === 'underline' ? 'underline' : '', { silent: true });

			setAttr(el, 'data-gsb-text-fill', v === 'gradient' ? 'gradient' : '');

		}, { toggle: true }));

		bd.appendChild(selectCtl('Text shadow', [['', 'None'], ['soft', 'Soft'], ['strong', 'Strong'], ['glow', 'Brand glow']], el.getAttribute('data-gsb-tshadow') || '', function (v) { setAttr(el, 'data-gsb-tshadow', v); }));

	}



	/* ---------------------------------------------------------------- background */

	function bgState(el) {

		var img = el.style.backgroundImage || '';

		var vid = bgVideoNode(el);

		var url = (img.match(/url\(["']?([^"')]+)["']?\)/) || [])[1] || '';

		var grads = img.match(/(linear|radial)-gradient\((?:[^()]|\([^()]*\))*\)/g) || [];

		var ov = '';

		if (url && grads.length && /linear-gradient\((#[0-9a-f]{3,8}|var\([^)]*\)) 0%, \1 100%\)/i.test(grads[0])) ov = grads[0].match(/linear-gradient\(([^ ]+) 0%/)[1];

		var mode = vid ? 'video' : url ? 'image' : grads.length ? 'gradient' : el.style.backgroundColor ? 'color' : 'none';

		return { mode: mode, url: url, grads: grads, ov: ov || (vid ? el.style.getPropertyValue('--gsb-ov').trim() : ''), vid: vid };

	}

	function bgControls(bd, el) {

		var st = bgState(el);

		bd.appendChild(segCtl('', [['none', 'None'], ['color', 'Colour'], ['gradient', 'Gradient'], ['image', 'Image'], ['video', 'Video']], st.mode, function (v) { setBgMode(el, v, st); renderRight(); }));

		if (st.mode === 'color' || st.mode === 'gradient' || st.mode === 'image') bd.appendChild(colorCtl(el, 'background-color', st.mode === 'color' ? 'Colour' : 'Base colour'));

		if (st.mode === 'gradient') gradCtl(bd, el, st);

		if (st.mode === 'image') {

			var pick = document.createElement('button');

			pick.type = 'button';

			pick.className = 'gsb-img-pick';

			pick.style.backgroundImage = 'url("' + st.url + '")';

			var pos = (el.style.backgroundPosition || '50% 50%').split(/\s+/).map(function (v) { return parseFloat(v); });

			if (isNaN(pos[0])) pos = [50, 50];

			pick.innerHTML = '<span class="focus" style="left:' + pos[0] + '%;top:' + (isNaN(pos[1]) ? 50 : pos[1]) + '%"></span>';

			pick.addEventListener('click', function (e) {

				var r = pick.getBoundingClientRect();

				var x = round((e.clientX - r.left) / r.width * 100, 0), y = round((e.clientY - r.top) / r.height * 100, 0);

				setS(el, 'background-position', x + '% ' + y + '%');

				$('.focus', pick).style.left = x + '%'; $('.focus', pick).style.top = y + '%';

			});

			bd.appendChild(field('Image · click to set the focus point', '', pick));

			bd.appendChild(btnRow([btn('Replace image', function () { media({ title: 'Background image', type: 'image' }, function (att) { writeBg(el, att.url, ovxLayers(ovxOf(el, st))); renderRight(); }); }, '', 'image')]));

			bd.appendChild(styleSeg(el, 'background-size', 'Size', [['cover', 'Cover'], ['contain', 'Contain'], ['auto', 'Original']]));

			bd.appendChild(toggleCtl('Repeat (pattern)', el.style.backgroundRepeat === 'repeat', function (on) { setS(el, 'background-repeat', on ? 'repeat' : 'no-repeat'); }));

			bd.appendChild(toggleCtl('Parallax (fixed while scrolling)', el.hasAttribute('data-gsb-parallax'), function (on) { setAttr(el, 'data-gsb-parallax', on); }));

			overlayCtl(bd, el, st);

		}

		if (st.mode === 'video') {

			bd.appendChild(btnRow([btn(st.vid ? 'Replace video' : 'Choose video', function () { media({ title: 'Background video', type: 'video' }, function (att) { setBgVideo(el, att.url); renderRight(); }); }, 'accent', 'video')]));

			if (st.vid) bd.appendChild(hint((st.vid.getAttribute('src') || '').split('/').pop()));

			var sc = st.vid ? bgVideoScrollCfg(st.vid) : null;

			bd.appendChild(segCtl('Playback', [['loop', 'Autoplay loop'], ['scroll', 'Scroll-scrubbed']], sc ? 'scroll' : 'loop', function (mode) {
				setBgVideoScroll(el, mode === 'scroll', sc || { r: 'view', sm: 0.55, start: 0, end: 100, e: 'linear', rev: false });
				renderRight();
			}));

			if (sc) {
				var pushSc = function (patch) {
					var next = Object.assign({}, sc, patch);
					sc = next;
					setBgVideoScroll(el, true, next);
				};
				bd.appendChild(toggleCtl('Stick while scrolling (sticky)', el.hasAttribute('data-gsb-vpin'), function (on) { setBgVideoPin(el, on); }));
				bd.appendChild(segCtl('Scroll trigger', [['view', 'While in view'], ['section', 'Pinned section']], sc.r, function (v) { pushSc({ r: v }); }));
				bd.appendChild(grid('2', [
					bgRangeCtl('Start scroll', sc.start, 0, 100, 1, '%', function (v) { pushSc({ start: v }); }),
					bgRangeCtl('Finish scroll', sc.end, 0, 100, 1, '%', function (v) { pushSc({ end: v }); })
				]));
				bd.appendChild(bgRangeCtl('Smoothing', sc.sm, 0, 0.95, 0.05, '', function (v) { pushSc({ sm: v }); }));
				bd.appendChild(selectCtl('Scroll easing', [['linear', 'Linear (even)'], ['smooth', 'Smooth (ease in & out)'], ['out', 'Ease out'], ['in', 'Ease in']], sc.e || 'linear', function (v) { pushSc({ e: v }); }));
				bd.appendChild(toggleCtl('Reverse playback', !!sc.rev, function (on) { pushSc({ rev: on }); }));
			}

			var vopRaw = el.style.getPropertyValue('--gsb-vop').trim();
			var vopVal = vopRaw !== '' && !isNaN(parseFloat(vopRaw)) ? Math.round(parseFloat(vopRaw) * 100) : 100;
			bd.appendChild(bgRangeCtl('Video opacity', vopVal, 5, 100, 1, '%', function (v) {
				if (v >= 100) { el.style.removeProperty('--gsb-vop'); changed(); } else setS(el, '--gsb-vop', String(Math.round(v) / 100));
			}));

			// Owner 2026-11-27: an overlay you can see and tune, filters for the clip, and where the clip sits.

			overlayCtl(bd, el, st);

			if (ovxOf(el, st).t === 'solid') bd.appendChild(selectCtl('Overlay style', [['', 'Even'], ['bottom', 'Darker at the bottom'], ['top', 'Darker at the top'], ['left', 'Darker on the left'], ['right', 'Darker on the right'], ['vignette', 'Vignette (edges)']], el.getAttribute('data-gsb-ovs') || '', function (v) { setAttr(el, 'data-gsb-ovs', v); }));

			bd.appendChild(selectCtl('Video filter', [['', 'None'], ['blur', 'Soft blur'], ['dim', 'Darker'], ['bright', 'Brighter'], ['mono', 'Black & white'], ['sepia', 'Warm (sepia)'], ['cool', 'Cool'], ['vivid', 'Vivid'], ['fade', 'Faded']], el.getAttribute('data-gsb-vf') || '', function (v) { setAttr(el, 'data-gsb-vf', v); }));

			bd.appendChild(selectCtl('Video covers', [['', 'The whole section'], ['contain', 'Whole clip, no cropping'], ['left', 'Left half'], ['right', 'Right half'], ['top', 'Top half'], ['bottom', 'Bottom half']], el.getAttribute('data-gsb-varea') || '', function (v) { setAttr(el, 'data-gsb-varea', v); }));

			bd.appendChild(styleSegAttr(el, 'data-gsb-vpos', 'Video focus', [['left', 'Left'], ['', 'Centre'], ['right', 'Right'], ['top', 'Top'], ['bottom', 'Bottom']]));

			bd.appendChild(hint('Halves stack full width on phones. The overlay sits over the video only.'));

		}

	}

	function styleSegAttr(el, name, label, opts) {

		return segCtl(label, opts, el.getAttribute(name) || '', function (v) { setAttr(el, name, v); });

	}

	function setBgMode(el, v, st) {

		if (v !== 'video' && st.vid) { var wr = st.vid.parentElement && st.vid.parentElement.classList.contains('gsb-bg-video-wrap') ? st.vid.parentElement : null; st.vid.remove(); if (wr) wr.remove(); ['data-gsb-bgv', 'data-gsb-ovs', 'data-gsb-vf', 'data-gsb-varea', 'data-gsb-vpos', 'data-gsb-vpin'].forEach(function (a) { el.removeAttribute(a); }); el.style.removeProperty('--gsb-ov'); el.style.removeProperty('--gsb-vop'); }

		if (v === 'none') { ['background', 'background-color', 'background-image', 'background-size', 'background-position', 'background-repeat'].forEach(function (p) { el.style.removeProperty(p); }); el.removeAttribute('data-gsb-parallax'); changed(); return; }

		if (v === 'color') {

			el.style.removeProperty('background-image');

			if (!el.style.backgroundColor) {

				var shown = bakeColor(computed(el, 'background-color') || '');

				el.style.backgroundColor = /^#[0-9a-f]{6}([0-9a-f]{2})?$/i.test(shown) && !/^#[0-9a-f]{6}00$/i.test(shown) ? shown : presetVar('brand-primary');

			}

			changed(); return;

		}

		if (v === 'gradient') { el.style.backgroundImage = 'linear-gradient(135deg, ' + presetVar('brand-primary') + ' 0%, ' + presetVar('brand-secondary') + ' 100%)'; changed(); return; }

		if (v === 'image') { media({ title: 'Background image', type: 'image' }, function (att) { writeBg(el, att.url, '#00000066'); renderRight(); }); return; }

		if (v === 'video') { media({ title: 'Background video', type: 'video' }, function (att) { setBgVideo(el, att.url); renderRight(); }); }

	}

	/*

	 * Overlays (owner 2026-11-27): solid, gradient, or "light spots" (radial glows you drag into place). Kept in

	 * data-gsb-ovx as JSON so they can be edited again; written as background layers over the image, or as --gsb-ov

	 * (the video's overlay layer).

	 */

	function ovxOf(el, st) {

		try { var j = JSON.parse(el.getAttribute('data-gsb-ovx') || 'null'); if (j && j.t) return j; } catch (e) { /* old markup */ }

		var c = '';

		if (st && st.mode === 'video') c = el.style.getPropertyValue('--gsb-ov').trim();

		else if (st && st.grads && st.grads[0]) { var m = st.grads[0].match(/^linear-gradient\((.+?) 0%, \1 100%\)$/); if (m) c = m[1]; }

		if (c && !/gradient/.test(c)) return { t: 'solid', c: /^(#|var\()/.test(c) ? c : bakeColor(c) };

		return { t: 'none' };

	}

	function ovxLayers(o) {

		if (!o || o.t === 'none') return [];

		if (o.t === 'solid') return o.c ? ['linear-gradient(' + o.c + ' 0%, ' + o.c + ' 100%)'] : [];

		if (o.t === 'gradient') return ['linear-gradient(' + (o.a != null ? o.a : 180) + 'deg, ' + (o.c1 || '#00000000') + ' 0%, ' + (o.c2 || '#000000cc') + ' 100%)'];

		if (o.t === 'spots') {

			var out = (o.s || []).map(function (p) { return 'radial-gradient(circle at ' + p.x + '% ' + p.y + '%, ' + (p.c || '#e06bff66') + ' 0%, transparent ' + (p.r || 35) + '%)'; });

			if (o.base) out.push('linear-gradient(' + o.base + ' 0%, ' + o.base + ' 100%)');

			return out;

		}

		return [];

	}

	function writeOverlay(el, st, o) {

		if (!o || o.t === 'none') el.removeAttribute('data-gsb-ovx'); else el.setAttribute('data-gsb-ovx', JSON.stringify(o));

		var layers = ovxLayers(o);

		if (st.mode === 'video') {

			if (layers.length) setS(el, '--gsb-ov', layers.length === 1 && o.t === 'solid' ? o.c : layers.join(', '), { silent: true }); else el.style.removeProperty('--gsb-ov');

			if (o.t !== 'solid') el.removeAttribute('data-gsb-ovs');

			changed();

		} else writeBg(el, st.url, layers);

	}

	function overlayCtl(bd, el, st) {

		var o = ovxOf(el, st);

		bd.appendChild(segCtl('Overlay', [['none', 'None'], ['solid', 'Solid'], ['gradient', 'Gradient'], ['spots', 'Light spots']], o.t, function (v) {

			if (v === o.t) return;

			if (v === 'solid') o = { t: 'solid', c: '#05070a99' };

			else if (v === 'gradient') o = { t: 'gradient', a: 180, c1: '#05070a00', c2: '#05070acc' };

			else if (v === 'spots') o = { t: 'spots', base: '#05070a66', s: [{ x: 25, y: 30, r: 40, c: presetVarHex('brand-primary', 0.45) }, { x: 75, y: 70, r: 35, c: presetVarHex('brand-secondary', 0.35) }] };

			else o = { t: 'none' };

			writeOverlay(el, st, o);

			renderRight();

		}));

		var w = function () { writeOverlay(el, st, o); };

		if (o.t === 'solid') bd.appendChild(colorCtl(el, '', 'Overlay colour', { get: function () { return o.c; }, set: function (v) { o.c = v || '#05070a99'; w(); }, ph: 'Pick a colour + opacity' }));

		if (o.t === 'gradient') {

			var a = document.createElement('input'); a.type = 'range'; a.min = 0; a.max = 360; a.value = o.a != null ? o.a : 180;

			a.addEventListener('input', function () { o.a = +a.value; w(); });

			bd.appendChild(field('Direction', '', a));

			bd.appendChild(grid(2, [colorCtl(el, '', 'From', { get: function () { return o.c1; }, set: function (v) { o.c1 = v || '#00000000'; w(); } }), colorCtl(el, '', 'To', { get: function () { return o.c2; }, set: function (v) { o.c2 = v || '#000000cc'; w(); } })]));

		}

		if (o.t === 'spots') spotsCtl(bd, el, st, o, w);

	}

	function presetVarHex(slug, a) { var p = (C.palette || []).filter(function (x) { return x.slug === slug; })[0]; return p && /^#/.test(p.color) ? hex8(p.color, a) : hex8('#b608c9', a); }

	function spotsCtl(bd, el, st, o, w) {

		o.s = o.s || [];

		var cur = 0;

		var box = document.createElement('div');

		box.className = 'gsb-spots';

		var bgUrl = st.url || '';

		function paint() {

			box.style.backgroundImage = ovxLayers(o).concat(bgUrl ? ['url("' + bgUrl + '")'] : []).join(', ') || 'none';

			box.innerHTML = o.s.map(function (p, i) { return '<span class="gsb-spot' + (i === cur ? ' on' : '') + '" data-i="' + i + '" style="left:' + p.x + '%;top:' + p.y + '%;background:' + esc(p.c) + '"></span>'; }).join('');

		}

		paint();

		box.addEventListener('pointerdown', function (e) {

			var dot = e.target.closest('.gsb-spot'); if (!dot) return;

			e.preventDefault();

			cur = +dot.getAttribute('data-i'); paint(); renderSpot();

			var r = box.getBoundingClientRect();

			parentGesture(function (ev) {

				var p = o.s[cur]; if (!p) return;

				p.x = Math.round(clamp((ev.clientX - r.left) / r.width * 100, 0, 100));

				p.y = Math.round(clamp((ev.clientY - r.top) / r.height * 100, 0, 100));

				paint(); w();

			}, function () { w(); });

		});

		bd.appendChild(field('Light spots · drag to move them', '', box));

		var edit = document.createElement('div');

		bd.appendChild(edit);

		function renderSpot() {

			edit.innerHTML = '';

			var p = o.s[cur];

			if (p) {

				var sz = document.createElement('input'); sz.type = 'range'; sz.min = 10; sz.max = 90; sz.value = p.r || 35;

				sz.addEventListener('input', function () { p.r = +sz.value; paint(); w(); });

				edit.appendChild(grid(2, [colorCtl(el, '', 'Spot colour', { get: function () { return p.c; }, set: function (v) { p.c = v || '#ffffff55'; paint(); w(); } }), field('Spot size', '', sz)]));

			}

			edit.appendChild(btnRow([

				btn('Add a spot', function () { o.s.push({ x: 50, y: 50, r: 35, c: presetVarHex('brand-highlight', 0.4) }); cur = o.s.length - 1; paint(); renderSpot(); w(); }, '', 'plus'),

				btn('Remove this spot', function () { if (!o.s.length) return; o.s.splice(cur, 1); cur = Math.max(0, cur - 1); paint(); renderSpot(); w(); })

			]));

			edit.appendChild(colorCtl(el, '', 'Darken under the spots', { get: function () { return o.base || ''; }, set: function (v) { o.base = v; paint(); w(); }, ph: 'None' }));

		}

		renderSpot();

	}

	function writeBg(el, url, ov) {

		var layers = [];

		if (Array.isArray(ov)) layers = ov.slice();

		else if (ov) layers.push('linear-gradient(' + ov + ' 0%, ' + ov + ' 100%)');

		if (url) layers.push('url(' + url + ')');

		el.style.backgroundImage = layers.join(', ');

		if (!el.style.backgroundSize) el.style.backgroundSize = 'cover';

		if (!el.style.backgroundPosition) el.style.backgroundPosition = '50% 50%';

		if (!el.style.backgroundRepeat) el.style.backgroundRepeat = 'no-repeat';

		changed();

	}

	function bgVideoNode(el) {

		if (!el) return null;

		for (var i = 0; i < el.children.length; i++) {

			var c = el.children[i];

			if (c.classList.contains('gsb-bg-video')) return c;

			if (c.classList.contains('gsb-bg-video-wrap')) { var v = $('.gsb-bg-video', c); if (v) return v; }

		}

		return null;

	}

	function bgRangeCtl(label, val, min, max, step, unit, onSet) {

		var row = document.createElement('div');

		row.style.cssText = 'display:flex;align-items:center;gap:8px';

		var r = document.createElement('input');

		r.type = 'range'; r.min = String(min); r.max = String(max); r.step = String(step); r.value = String(val);

		r.style.cssText = 'flex:1;min-width:0;accent-color:var(--b-accent,#b608c9)';

		var out = document.createElement('span');

		out.style.cssText = 'min-width:40px;text-align:right;font:500 12px/1 var(--b-mono);color:var(--b-soft)';

		out.textContent = String(val) + (unit || '');

		r.addEventListener('input', function () { var n = parseFloat(r.value); out.textContent = String(n) + (unit || ''); onSet(n); });

		row.appendChild(r); row.appendChild(out);

		return field(label, '', row);

	}

	function bgVideoScrollCfg(v) {

		if (!v || !v.hasAttribute('data-gsb-scroll')) return null;

		var d = MO.parse(v);

		if (!d) return null;

		var k = d.k || [];

		return { r: d.r === 'section' ? 'section' : 'view', sm: d.sm != null ? d.sm : 0.55, start: k.length > 0 ? k[0].t : 0, end: k.length > 1 ? k[k.length - 1].t : 100, e: (k.length > 1 && k[1].e) || 'linear', rev: !!d.rev };

	}

	function setBgVideoPin(el, on) {

		var v = bgVideoNode(el); if (!v) return;

		var wr = v.parentElement && v.parentElement.classList.contains('gsb-bg-video-wrap') ? v.parentElement : null;

		if (on) {

			if (!wr) { wr = S.doc.createElement('div'); wr.className = 'gsb-bg-video-wrap'; wr.setAttribute('aria-hidden', 'true'); el.insertBefore(wr, v); wr.appendChild(v); }

			el.setAttribute('data-gsb-vpin', '');

		} else {

			el.removeAttribute('data-gsb-vpin');

			if (wr) { el.insertBefore(v, wr); wr.remove(); }

		}

		S.roleCache = new WeakMap(); changed(); moAsk();

	}

	function setBgVideoScroll(el, on, cfg) {

		var v = bgVideoNode(el); if (!v) return;

		if (on) {

			var c = cfg || {};

			var t0 = Math.max(0, Math.min(100, c.start != null ? +c.start : 0));

			var t1 = Math.max(0, Math.min(100, c.end != null ? +c.end : 100));

			if (t1 <= t0) t1 = Math.min(100, t0 + 1);

			var payload = { r: c.r === 'section' ? 'section' : 'view', v: 1, sm: c.sm != null ? Math.round(+c.sm * 100) / 100 : 0.55, k: [{ t: t0 }, { t: t1, e: c.e || 'linear' }] };

			if (c.rev) payload.rev = 1;

			['autoplay', 'loop'].forEach(function (a) { v.removeAttribute(a); });

			v.setAttribute('muted', ''); v.setAttribute('playsinline', ''); v.setAttribute('preload', 'none'); v.setAttribute('disablepictureinpicture', ''); v.setAttribute('disableremoteplayback', ''); v.setAttribute('tabindex', '-1');

			v.muted = true; try { v.pause(); } catch (e) { /* ok */ }

			v.setAttribute('data-gsb-scroll', JSON.stringify(payload));

			moPrepVideo(v);

		} else {

			v.removeAttribute('data-gsb-scroll');

			setBgVideoPin(el, false);

			['disablepictureinpicture', 'disableremoteplayback', 'tabindex', 'preload'].forEach(function (a) { v.removeAttribute(a); });

			['autoplay', 'muted', 'loop', 'playsinline'].forEach(function (a) { v.setAttribute(a, ''); });

			v.muted = true; v.loop = true; try { var pr = v.play(); if (pr && pr.catch) pr.catch(function () {}); } catch (e) { /* ok */ }

		}

		S.moState.delete(v); changed(); moAsk();

	}

	function setBgVideo(el, url) {

		var v = bgVideoNode(el);

		if (!v) {

			v = S.doc.createElement('video');

			v.className = 'gsb-bg-video';

			['autoplay', 'muted', 'loop', 'playsinline'].forEach(function (a) { v.setAttribute(a, ''); });

			v.setAttribute('aria-hidden', 'true');

			el.insertBefore(v, el.firstChild);

		}

		delete v.__gsbPrepped;

		v.setAttribute('src', url);

		el.setAttribute('data-gsb-bgv', '');

		if (!el.style.getPropertyValue('--gsb-ov')) el.style.setProperty('--gsb-ov', '#00000055');

		S.roleCache = new WeakMap();

		if (v.hasAttribute('data-gsb-scroll')) moPrepVideo(v);

		changed();

	}

	function gradCtl(bd, el, st) {

		var g = st.grads[0] || '';

		var type = /^radial/.test(g) ? 'radial' : 'linear';

		var ang = (g.match(/(-?\d+)deg/) || [])[1] || '135';

		var stops = (g.replace(/^[a-z-]+\(/, '').replace(/\)$/, '').match(/(var\([^)]+\)|#[0-9a-f]{3,8})/gi) || [presetVar('brand-primary'), presetVar('brand-secondary')]);

		var c1 = stops[0], c2 = stops[1] || stops[0];

		function write() {

			el.style.backgroundImage = type === 'radial' ? 'radial-gradient(circle at 50% 30%, ' + c1 + ' 0%, ' + c2 + ' 100%)' : 'linear-gradient(' + ang + 'deg, ' + c1 + ' 0%, ' + c2 + ' 100%)';

			changed();

		}

		bd.appendChild(segCtl('Type', [['linear', 'Linear'], ['radial', 'Radial']], type, function (v) { type = v; write(); }));

		var rng = document.createElement('input');

		rng.type = 'range'; rng.min = 0; rng.max = 360; rng.value = ang;

		rng.addEventListener('input', function () { ang = rng.value; write(); });

		if (type === 'linear') bd.appendChild(field('Angle', '', rng));

		bd.appendChild(grid(2, [colorCtl(el, '', 'From', { get: function () { return c1; }, set: function (v) { c1 = v || 'transparent'; write(); } }), colorCtl(el, '', 'To', { get: function () { return c2; }, set: function (v) { c2 = v || 'transparent'; write(); } })]));

	}



	/* ---------------------------------------------------------------- border, effects */

	var SHADOWS = { '': 'None', sm: '0 2px 8px #00000040', md: '0 12px 30px -10px #00000080', lg: '0 30px 70px -20px #000000a6', glow: '0 0 0 1px #b608c966, 0 0 50px -8px #b608c9b3', inner: 'inset 0 1px 0 #ffffff1f, inset 0 0 0 1px #ffffff12' };

	function borderControls(bd, el) {

		bd.appendChild(grid(2, [unitCtl(el, 'border-width', 'Width', { units: ['px'] }), selectCtl('Style', [['', 'None'], ['solid', 'Solid'], ['dashed', 'Dashed'], ['dotted', 'Dotted']], el.style.borderStyle, function (v) { setS(el, 'border-style', v); if (v && !el.style.borderWidth) setS(el, 'border-width', '1px'); })]));

		bd.appendChild(colorCtl(el, 'border-color', 'Colour'));

		bd.appendChild(unitCtl(el, 'border-radius', 'Corner radius', { units: ['px', '%', 'rem'] }));

		bd.appendChild(btnRow(['0', '8px', '16px', '28px', '999px'].map(function (r) { return btn(r === '999px' ? 'Pill' : r === '0' ? 'Square' : r, function () { setS(el, 'border-radius', r === '0' ? '0' : r); renderRight(); }); })));

		var ba = el.getAttribute('data-gsb-banim') || '';

		bd.appendChild(selectCtl('Border animation', [['', 'None'], ['pulse', 'Pulse'], ['glow', 'Glow'], ['spin', 'Rotating gradient'], ['shimmer', 'Shimmer'], ['breathe', 'Colour breathe'], ['flicker', 'Neon flicker']], ba, function (v) {

			setAttr(el, 'data-gsb-banim', v);

			if (v === 'breathe' && !el.style.borderWidth) { setS(el, 'border-width', '2px', { silent: true }); setS(el, 'border-style', 'solid'); }

			if (!v) el.removeAttribute('data-gsb-banim-speed');

			renderRight();

			if (QUICK) quickShow(QUICK.cur);

		}));

		if (ba) bd.appendChild(segCtl('Speed', [['slow', 'Slow'], ['', 'Normal'], ['fast', 'Fast']], el.getAttribute('data-gsb-banim-speed') || '', function (v) { setAttr(el, 'data-gsb-banim-speed', v); }));

		if (ba === 'spin' || ba === 'shimmer') bd.appendChild(hint('Uses your brand colours. Give the element some corner radius for the smoothest look.'));

	}

	function effectControls(bd, el) {

		var curSh = Object.keys(SHADOWS).filter(function (k) { return k && el.style.boxShadow === SHADOWS[k]; })[0] || (el.style.boxShadow ? 'custom' : '');

		bd.appendChild(selectCtl('Shadow', [['', 'None'], ['sm', 'Small'], ['md', 'Medium'], ['lg', 'Large'], ['glow', 'Brand glow'], ['inner', 'Inner edge']].concat(curSh === 'custom' ? [['custom', 'Custom']] : []), curSh, function (v) { if (v !== 'custom') setS(el, 'box-shadow', v ? SHADOWS[v] : ''); }));

		var op = document.createElement('input');

		op.type = 'range'; op.min = 0; op.max = 100; op.value = el.style.opacity !== '' ? Math.round(parseFloat(el.style.opacity) * 100) : 100;

		op.addEventListener('input', function () { setS(el, 'opacity', +op.value === 100 ? '' : String(op.value / 100)); });

		bd.appendChild(field('Opacity', 'opacity', op, { set: el.style.opacity !== '' }));

		bd.appendChild(selectCtl('Glass (background blur)', [['', 'None'], ['4', 'Light'], ['8', 'Medium'], ['16', 'Strong'], ['28', 'Frosted']], el.getAttribute('data-gsb-backdrop') || '', function (v) { setAttr(el, 'data-gsb-backdrop', v); }));

		bd.appendChild(grid(2, [

			selectCtl('Filter', [['', 'None'], ['blur', 'Blur'], ['grayscale', 'Black & white'], ['sepia', 'Sepia'], ['bright', 'Brighter'], ['dim', 'Darker'], ['contrast', 'Contrast'], ['invert', 'Invert']], el.getAttribute('data-gsb-filter') || '', function (v) { setAttr(el, 'data-gsb-filter', v); }),

			selectCtl('Blend', [['', 'Normal'], ['multiply', 'Multiply'], ['screen', 'Screen'], ['overlay', 'Overlay'], ['soft-light', 'Soft light'], ['difference', 'Difference'], ['luminosity', 'Luminosity']], el.getAttribute('data-gsb-blend') || '', function (v) { setAttr(el, 'data-gsb-blend', v); })

		]));

		bd.appendChild(styleSeg(el, 'overflow', 'Overflow', [['visible', 'Show'], ['hidden', 'Clip']]));

	}



	/* ---------------------------------------------------------------- animation */

	var IN = [['', 'None'], ['fade', 'Fade'], ['fade-up', 'Fade up'], ['fade-down', 'Fade down'], ['fade-left', 'From right'], ['fade-right', 'From left'], ['zoom-in', 'Zoom in'], ['zoom-out', 'Zoom out'], ['blur-in', 'Blur in'], ['flip-up', 'Flip up'], ['rotate-in', 'Rotate in'], ['rise', 'Rise'], ['clip-up', 'Reveal'], ['bounce-in', 'Bounce']];

	var OUT = [['', 'None'], ['fade', 'Fade'], ['fade-up', 'Fade up'], ['fade-down', 'Fade down'], ['fade-left', 'To left'], ['fade-right', 'To right'], ['zoom-out', 'Shrink away'], ['zoom-in', 'Grow away'], ['blur-out', 'Blur out'], ['shrink', 'Recede']];

	function animControls(bd, el) {

		var cur = el.getAttribute('data-gsb-in') || '';

		var grid4 = document.createElement('div');

		grid4.className = 'gsb-anim-prev';

		grid4.innerHTML = IN.map(function (a) { return '<button type="button" data-a="' + a[0] + '" aria-pressed="' + (a[0] === cur) + '"><i></i>' + a[1] + '</button>'; }).join('');

		grid4.addEventListener('click', function (e) {

			var b = e.target.closest('button');

			if (!b) return;

			var v = b.getAttribute('data-a');

			el.toggleAttribute('data-gsb-in', !!v);

			if (v) el.setAttribute('data-gsb-in', v);

			changed();

			renderRight();

			if (v) play(el, 'in');

		});

		bd.appendChild(field('Entrance', '', grid4));

		if (cur) {

			bd.appendChild(grid(2, [timeCtl(el, '--gsb-in-dur', 'Duration', 0.8), timeCtl(el, '--gsb-in-delay', 'Delay', 0)]));

			bd.appendChild(grid(2, [

				selectCtl('Easing', [['', 'Smooth'], ['snappy', 'Snappy'], ['gentle', 'Gentle'], ['spring', 'Spring'], ['linear', 'Linear']], el.getAttribute('data-gsb-ease') || '', function (v) { setAttr(el, 'data-gsb-ease', v); }),

				selectCtl('Distance', [['sm', 'Short'], ['', 'Medium'], ['lg', 'Long']], el.getAttribute('data-gsb-dist') || '', function (v) { setAttr(el, 'data-gsb-dist', v); })

			]));

			var trig = el.getAttribute('data-gsb-in-trigger') === 'load' ? 'load' : el.hasAttribute('data-gsb-in-repeat') ? 'repeat' : 'once';

			bd.appendChild(segCtl('Plays', [['once', 'On scroll'], ['repeat', 'Every time'], ['load', 'On load']], trig, function (v) {

				el.removeAttribute('data-gsb-in-repeat'); el.removeAttribute('data-gsb-in-trigger');

				if (v === 'repeat') el.setAttribute('data-gsb-in-repeat', '');

				if (v === 'load') el.setAttribute('data-gsb-in-trigger', 'load');

				changed();

			}));

		}

		bd.appendChild(selectCtl('Exit (when it scrolls away)', OUT, el.getAttribute('data-gsb-out') || '', function (v) { setAttr(el, 'data-gsb-out', v); renderRight(); if (v) play(el, 'out'); }));

		if (el.getAttribute('data-gsb-out')) bd.appendChild(timeCtl(el, '--gsb-out-dur', 'Exit duration', 0.6));

		bd.appendChild(selectCtl('Hover', [['', 'None'], ['lift', 'Lift'], ['grow', 'Grow'], ['shrink', 'Press'], ['glow', 'Brand glow'], ['brighten', 'Brighten'], ['tilt', '3D tilt']], el.getAttribute('data-gsb-hover') || '', function (v) { setAttr(el, 'data-gsb-hover', v); }));

		bd.appendChild(field('Scroll motion', '', btnRow([btn(el.hasAttribute('data-gsb-scroll') ? 'Edit motion timeline' : 'Open motion timeline', function () { openMotion(el); }, el.hasAttribute('data-gsb-scroll') ? 'accent' : '', 'play')])));

		var row2 = [btn('Play', function () { play(el, 'in'); setTimeout(function () { if (el.getAttribute('data-gsb-out')) play(el, 'out'); }, 1400); }, 'accent', 'play')];

		if (role(el) === 'container' || role(el) === 'section') row2.push(btn('Stagger children', function () { stagger(el, cur || 'fade-up'); }, '', 'spark'));

		bd.appendChild(btnRow(row2));

	}

	function timeCtl(el, prop, label, def) {

		var v = parseFloat(el.style.getPropertyValue(prop)) ;

		var i = document.createElement('div');

		i.className = 'gsb-unit';

		i.innerHTML = '<input type="text" inputmode="decimal" value="' + (isNaN(v) ? '' : v) + '" placeholder="' + def + '"><select disabled><option>s</option></select>';

		var inp = $('input', i);

		var ap = function () { var n = parseFloat(inp.value); setS(el, prop, isNaN(n) ? '' : clamp(n, 0, 10) + 's'); };

		inp.addEventListener('input', ap);

		var f = field(label, prop, i, { scrub: true, set: !isNaN(v), clear: function () { setS(el, prop, ''); } });

		scrub($('label', f), inp, ap, 0.05);

		return f;

	}

	function play(el, dir) {

		clearTimeout(el.__gsbPlayT);

		el.style.setProperty('transition', 'none', 'important');

		el.classList.remove('gsb-is-in', 'gsb-is-out');

		el.classList.add('gsb-play');

		if (dir === 'out') el.classList.add('gsb-is-in');

		void el.offsetWidth;

		el.style.removeProperty('transition');

		if (!el.getAttribute('style')) el.removeAttribute('style');

		void el.offsetWidth;

		var dur = (parseFloat(el.style.getPropertyValue(dir === 'out' ? '--gsb-out-dur' : '--gsb-in-dur')) || (dir === 'out' ? 0.6 : 0.8)) + (dir === 'in' ? parseFloat(el.style.getPropertyValue('--gsb-in-delay')) || 0 : 0);

		S.win.requestAnimationFrame(function () { S.win.requestAnimationFrame(function () { el.classList.add(dir === 'out' ? 'gsb-is-out' : 'gsb-is-in'); }); });

		el.__gsbPlayT = setTimeout(function () { el.classList.remove('gsb-play', 'gsb-is-in', 'gsb-is-out'); drawOverlay(); }, dur * 1000 + 350);

	}

	/* Entrance animations play in the workspace as elements scroll into view, like on the site. */

	var animIO = null, animSeen = new WeakMap();

	function watchAnimations() {

		if (!S.win || !S.win.IntersectionObserver) return;

		if (!animIO) {

			animIO = new S.win.IntersectionObserver(function (entries) {

				entries.forEach(function (en) {

					var el = en.target;

					if (!en.isIntersecting) { if (el.hasAttribute('data-gsb-out') && animSeen.get(el)) play(el, 'out'); return; }

					if (DRAG.on || RS.on || el === S.editing || !el.hasAttribute('data-gsb-in')) return;

					var last = animSeen.get(el) || 0;

					if (Date.now() - last < 1200) return;

					animSeen.set(el, Date.now());

					play(el, 'in');

				});

			}, { threshold: 0.15 });

		}

		$$('[data-gsb-in],[data-gsb-out]', S.root).forEach(function (el) { animIO.observe(el); });

	}

	function stagger(el, anim) {

		kids(el).forEach(function (c, i) {

			c.setAttribute('data-gsb-in', c.getAttribute('data-gsb-in') || anim);

			c.style.setProperty('--gsb-in-delay', round(i * 0.08, 2) + 's');

		});

		changed();

		kids(el).forEach(function (c) { play(c, 'in'); });

		toast('Each item now enters a little after the one before');

	}



	/* ---------------------------------------------------------------- visibility & advanced */

	function advControls(bd, el) {

		var hide = (el.getAttribute('data-gsb-hide') || '').split(/\s+/).filter(Boolean);

		var vis = document.createElement('div');

		vis.className = 'gsb-segs';

		vis.innerHTML = [['d', 'Desktop', 'desktop'], ['t', 'Tablet', 'tablet'], ['m', 'Phone', 'phone']].map(function (x) { return '<button type="button" data-v="' + x[0] + '" aria-pressed="' + (hide.indexOf(x[0]) === -1) + '">' + ic(x[2], 'sm') + '</button>'; }).join('');

		vis.addEventListener('click', function (e) {

			var b = e.target.closest('button');

			if (!b) return;

			var v = b.getAttribute('data-v'), i = hide.indexOf(v);

			if (i > -1) hide.splice(i, 1); else hide.push(v);

			setAttr(el, 'data-gsb-hide', hide.join(' '));

			b.setAttribute('aria-pressed', hide.indexOf(v) === -1);

			renderLayers();

		});

		bd.appendChild(field('Show on', '', vis));

		bd.appendChild(hint('Hidden items show faded in the builder so you can still edit them.'));

		bd.appendChild(textCtl('Anchor (ID)', el.id, function (v) { el.id = v.replace(/[^\w-]/g, '-'); if (!el.id) el.removeAttribute('id'); changed(); }, { ph: 'e.g. pricing — link with #pricing' }));

		bd.appendChild(textCtl('CSS classes', el.getAttribute('class') || '', function (v) { if (v.trim()) el.setAttribute('class', v.trim()); else el.removeAttribute('class'); S.roleCache = new WeakMap(); changed(); }));

		bd.appendChild(textCtl('Accessible label', el.getAttribute('aria-label') || '', function (v) { if (v) el.setAttribute('aria-label', v); else el.removeAttribute('aria-label'); changed(); }));

		bd.appendChild(btnRow([

			btn('Edit HTML', function () { editHtml(el); }, '', 'code'),

			btn('Copy style', function () { S.styleClip = { style: el.getAttribute('style') || '', data: dataAttrs(el) }; toast('Style copied'); }, '', 'copy'),

			S.styleClip ? btn('Paste style', function () { pasteStyle(el); }) : null,

			btn('Reset style', function () { el.removeAttribute('style'); changed(); renderRight(); }, 'danger')

		].filter(Boolean)));

		if (role(el) === 'section' || role(el) === 'container') bd.appendChild(btnRow([btn('Save as pattern', function () { savePattern(el); }, '', 'save')]));

	}

	var STYLE_DATA = ['data-gsb-banim', 'data-gsb-banim-speed', 'data-gsb-in', 'data-gsb-out', 'data-gsb-hover', 'data-gsb-ease', 'data-gsb-dist', 'data-gsb-backdrop', 'data-gsb-filter', 'data-gsb-blend', 'data-gsb-tshadow', 'data-gsb-text-fill', 'data-gsb-parallax'];

	function dataAttrs(el) { var o = {}; STYLE_DATA.forEach(function (a) { if (el.hasAttribute(a)) o[a] = el.getAttribute(a); }); return o; }

	function pasteStyle(el) {

		if (!S.styleClip) return;

		if (S.styleClip.style) el.setAttribute('style', S.styleClip.style); else el.removeAttribute('style');

		STYLE_DATA.forEach(function (a) { el.removeAttribute(a); });

		Object.keys(S.styleClip.data).forEach(function (a) { el.setAttribute(a, S.styleClip.data[a]); });

		changed();

		renderRight();

	}



	/* =========================================================================================

	 * Left panel: Blocks, Patterns, Media, Layers

	 * ======================================================================================= */

	var savedPatterns = null, mediaItems = null, libQuery = '', patQuery = '', blockFilter = 'all', patFilter = 'all', layoutSubTab = 'templates', mediaSubTab = 'library';

	var leftT = 0;

	function openLeft(tab, pin) { clearTimeout(leftT); if (app.classList.contains('is-page')) closePage(); var was = S.left; S.left = true; if (pin) S.leftPinned = true; var nextTab = tab || S.leftTab; var modeChanged = app.classList.contains('is-layers-mode') !== (nextTab === 'layers'); app.classList.toggle('is-layers-mode', nextTab === 'layers'); if (modeChanged && !was) { var l = left0(); if (l) void l.offsetWidth; } if (tab && (tab !== S.leftTab || !was)) { S.leftTab = tab; renderLeft(); } else if (!was) renderLeft(); app.classList.add('is-left'); refreshTop(); }

	function closeLeft() { clearTimeout(leftT); S.left = false; S.leftPinned = false; app.classList.remove('is-left'); refreshTop(); }

	function closeLeftSoon() { clearTimeout(leftT); if (S.leftPinned) return; leftT = setTimeout(function () { if (QUICK && QUICK.side === 'right') return; var p = plus0(); if (!DRAG.on && !left0().matches(':hover') && (!p || !p.matches(':hover'))) closeLeft(); }, 300); }

	function left0() { return $('.gsb-left', app); }

	function plus0() { return $('[data-act="toggle-left"]', app); }

	function renderLeft() {

		if (!S.left) return;

		var catArea = $('.gsb-cat-area', app);
		if (catArea) catArea.innerHTML = '';

		var tabs = $('.gsb-tabs', app);
		if (tabs) {
			if (S.leftTab === 'library') {
				tabs.innerHTML = window.GSB_LIB ? window.GSB_LIB.tabs() : '';
			} else if (S.leftTab === 'patterns') {
				tabs.innerHTML =
					'<button type="button" role="tab" data-subtab="blocks" aria-selected="' + (layoutSubTab === 'blocks') + '">Blocks</button>' +
					'<button type="button" role="tab" data-subtab="templates" aria-selected="' + (layoutSubTab === 'templates') + '">Templates</button>' +
					'<button type="button" role="tab" data-subtab="saved" aria-selected="' + (layoutSubTab === 'saved') + '">Saved</button>';
			} else if (S.leftTab === 'media') {
				tabs.innerHTML =
					'<button type="button" role="tab" data-subtab="blocks" aria-selected="' + (mediaSubTab === 'blocks') + '">Blocks</button>' +
					'<button type="button" role="tab" data-subtab="library" aria-selected="' + (mediaSubTab === 'library') + '">Library</button>';
			} else if (S.leftTab === 'layers') {
				tabs.innerHTML = '<button type="button" role="tab" data-ltab="layers" aria-selected="true">Layers</button>';
			} else {
				var set = setOf(blockSet) || [blockFilter, [blockFilter]];
				tabs.innerHTML = set[1].map(function (m) {
					return '<button type="button" role="tab" data-subtab="grp:' + esc(m) + '" aria-selected="' + (m === blockFilter) + '">' + esc(m === '__media' ? 'Media library' : (set[1].length === 1 ? m : (m === 'Content' ? 'Blocks' : (m === 'Social & community' ? 'Community' : m)))) + '</button>';
				}).join('');
			}
		}

		var sub = $('.gsb-left-sub', app);
		if (sub) { sub.innerHTML = ''; sub.hidden = true; }

		var body = $('.gsb-left-body', app);

		if (S.leftTab === 'blocks' && blockFilter === '__media') { mediaSubTab = 'library'; renderMedia(body); }

		else if (S.leftTab === 'blocks') renderBlocks(body);

		else if (S.leftTab === 'library') { if (window.GSB_LIB) window.GSB_LIB.render(body); else body.innerHTML = '<p class="gsb-empty">The library is loading…</p>'; }

		else if (S.leftTab === 'patterns') renderPatterns(body);

		else if (S.leftTab === 'media') renderMedia(body);

		else renderLayers(true);

	}

	function searchBox(ph, val, onInput) {

		var d = document.createElement('div');

		d.className = 'gsb-search';

		d.innerHTML = ic('search') + '<input type="search" placeholder="' + esc(ph) + '" value="' + esc(val) + '">';

		var i = $('input', d);

		i.addEventListener('input', function () { onInput(i.value); });

		return d;

	}

	function renderSubMenu(items, active, onSelect, title) {

		/* Hide the old left-sub panel - categories now live in the rail */
		var sub = $('.gsb-left-sub', app);
		if (sub) sub.hidden = true;

		/* Populate the rail cat area */
		var catArea = $('.gsb-cat-area', app);
		if (!catArea) return;
		catArea.innerHTML = '';
		catArea.setAttribute('aria-label', esc(title || 'Filter'));

		items.forEach(function (it) {

			var b = document.createElement('button');

			b.type = 'button';

			b.className = 'gsb-cat-btn' + (it.id === active ? ' is-active' : '');

			b.title = it.label;

			b.innerHTML = ic(catIcon(it.label)) + '<span class="gsb-cat-label">' + esc(it.label) + '</span>' + (it.count != null ? '<small class="gsb-cat-count">' + it.count + '</small>' : '');

			b.addEventListener('click', function () { onSelect(it.id); });

			catArea.appendChild(b);

		});

	}

	function renderBlocks(body) {

		var allGroups = orderedBlockGroups();

		if (!blockFilter || blockFilter === 'all') blockFilter = allGroups[0] ? allGroups[0][0] : 'Content';

		body.innerHTML = '';

		var sb = searchBox('Search ' + blockFilter + '…', libQuery, function (v) { libQuery = v; drawTiles(); });

		body.appendChild(sb);

		var list = document.createElement('div');

		body.appendChild(list);

		function drawTiles() {

			var q = libQuery.trim().toLowerCase();

			list.innerHTML = '';

			allGroups.forEach(function (g) {

				if (g[0] !== blockFilter) return;

				var keys = g[1].filter(function (k) { return W[k] && (!q || W[k].label.toLowerCase().indexOf(q) > -1 || k.indexOf(q) > -1 || g[0].toLowerCase().indexOf(q) > -1); });

				if (!keys.length) return;

				list.insertAdjacentHTML('beforeend', '<div class="gsb-h">' + esc(g[0]) + '</div>');

				var tiles = document.createElement('div');

				tiles.className = 'gsb-tiles';

				keys.forEach(function (k) {

					var t = document.createElement('button');

					t.type = 'button';

					t.className = 'gsb-tile' + (W[k].app ? ' is-app' : '');

					t.innerHTML = ic(W[k].icon) + '<span>' + esc(W[k].label) + '</span>';

					t.title = 'Click to add or drag onto the page';

					libraryDrag(t, function () { return { key: k, html: null, label: W[k].label, role: W[k].role || 'widget' }; });

					tiles.appendChild(t);

				});

				list.appendChild(tiles);

			});

			if (!list.children.length) list.innerHTML = '<p class="gsb-empty">Nothing matches “' + esc(q) + '”.</p>';

		}

		drawTiles();

	}

	function patThumb(t) { if (typeof t === 'string') return '<div class="gsb-pat-thumb gsb-pat-thumb--svg">' + t + '</div>'; return '<div class="gsb-pat-thumb">' + (t || [[10, 20, 80, 60]]).map(function (r) { return '<i style="left:' + r[0] + '%;top:' + r[1] + '%;width:' + r[2] + '%;height:' + r[3] + '%"></i>'; }).join('') + '</div>'; }

	function renderSingleGroupBlocks(body, title, keysList, placeholder) {
		body.innerHTML = '';
		var localQ = '';
		body.appendChild(searchBox(placeholder, '', function (v) { localQ = v; draw(); }));
		var list = document.createElement('div');
		body.appendChild(list);
		function draw() {
			var q = localQ.trim().toLowerCase();
			list.innerHTML = '';
			var keys = keysList.filter(function (k) {
				return W[k] && (!q || W[k].label.toLowerCase().indexOf(q) > -1 || k.indexOf(q) > -1);
			});
			if (!keys.length) {
				list.innerHTML = '<p class="gsb-empty">Nothing matches “' + esc(q) + '”.</p>';
				return;
			}
			list.insertAdjacentHTML('beforeend', '<div class="gsb-h">' + esc(title) + '</div>');
			var tiles = document.createElement('div');
			tiles.className = 'gsb-tiles';
			keys.forEach(function (k) {
				var t = document.createElement('button');
				t.type = 'button';
				t.className = 'gsb-tile' + (W[k].app ? ' is-app' : '');
				t.innerHTML = ic(W[k].icon) + '<span>' + esc(W[k].label) + '</span>';
				t.title = 'Click to add or drag onto the page';
				libraryDrag(t, function () { return { key: k, html: null, label: W[k].label, role: W[k].role || 'widget' }; });
				tiles.appendChild(t);
			});
			list.appendChild(tiles);
		}
		draw();
	}

	function renderPatterns(body) {
		if (layoutSubTab === 'blocks') {
			renderSingleGroupBlocks(body, 'Layout', LAYOUT_BLOCK_KEYS, 'Search layout blocks…');
			return;
		}

		if (layoutSubTab === 'saved') {
			body.innerHTML = '';
			body.appendChild(searchBox('Search saved layouts…', patQuery, function (v) { patQuery = v; drawSaved(); }));
			var wrapSaved = document.createElement('div');
			wrapSaved.innerHTML = '<div class="gsb-h">Saved Layouts</div><div class="gsb-patterns" data-p="saved"><p class="gsb-empty">Loading…</p></div>';
			body.appendChild(wrapSaved);
			function drawSaved() {
				var q = patQuery.trim().toLowerCase();
				var savedBox = $('[data-p="saved"]', wrapSaved);
				if (!savedPatterns) { savedBox.innerHTML = '<p class="gsb-empty">Loading…</p>'; return; }
				var slist = savedPatterns.filter(function (p) { return !q || p.name.toLowerCase().indexOf(q) > -1; });
				savedBox.innerHTML = slist.length ? '' : '<p class="gsb-empty">Select a section and choose “Save as pattern” to reuse it on any page.</p>';
				slist.forEach(function (p) {
					var c = patCard(p.name, null, function () { return { html: p.html, label: p.name, role: /^\s*<section/i.test(p.html) ? 'section' : 'container' }; }, function () {
						if (!confirm('Delete the saved layout “' + p.name + '”?')) return;
						api('library/saved/' + p.id, { method: 'DELETE' }).then(function () { savedPatterns = savedPatterns.filter(function (x) { return x.id !== p.id; }); drawSaved(); }).catch(function (e) { toast(e.message); });
					});
					savedBox.appendChild(c);
				});
			}
			drawSaved();
			if (!savedPatterns) api('library/saved').then(function (l) { savedPatterns = l || []; drawSaved(); }).catch(function () { savedPatterns = []; drawSaved(); });
			return;
		}

		/* Templates tab (default); the Canvas Library gets a banner at the top when it has loaded. */
		if (window.GSB_LIB && window.GSB_LIB.hasManifest()) { body.innerHTML = ''; body.appendChild(window.GSB_LIB.banner()); var libBody = document.createElement('div'); body.appendChild(libBody); body = libBody; }
		body.innerHTML = '';
		var toolbar = document.createElement('div');
		toolbar.className = 'gsb-pat-toolbar';
		toolbar.appendChild(searchBox('Search templates…', patQuery, function (v) { patQuery = v; drawAll(); }));
		var filterBar = document.createElement('div');
		filterBar.className = 'gsb-pat-filters';
		toolbar.appendChild(filterBar);
		body.appendChild(toolbar);

		var wrap = document.createElement('div');
		wrap.innerHTML = '<div class="gsb-h" data-h="built">Sections</div><div class="gsb-patterns" data-p="built"></div>';
		body.appendChild(wrap);
		var cats = [];
		PATTERNS.forEach(function (p) { var c = p.category || 'Sections'; if (cats.indexOf(c) === -1) cats.push(c); });
		if (patFilter === 'saved') patFilter = 'all';

		function drawSub() {
			var items = [{ id: 'all', label: 'All Templates', count: PATTERNS.length }]
				.concat(cats.map(function (c) { return { id: c, label: c, count: PATTERNS.filter(function (p) { return (p.category || 'Sections') === c; }).length }; }));
			filterBar.innerHTML = '';
			items.forEach(function (it) {
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'gsb-pat-chip' + (it.id === patFilter ? ' is-active' : '');
				b.innerHTML = '<span>' + esc(it.label) + '</span><small>' + it.count + '</small>';
				b.addEventListener('click', function () {
					patFilter = it.id;
					drawSub();
					drawAll();
				});
				filterBar.appendChild(b);
			});
		}

		function drawAll() {
			var q = patQuery.trim().toLowerCase();
			var builtH = $('[data-h="built"]', wrap), built = $('[data-p="built"]', wrap);
			built.innerHTML = '';
			var list = PATTERNS.filter(function (p) {
				if (patFilter !== 'all' && (p.category || 'Sections') !== patFilter) return false;
				return !q || p.name.toLowerCase().indexOf(q) > -1 || (p.category || '').toLowerCase().indexOf(q) > -1;
			});
			builtH.hidden = !list.length;
			built.hidden = !list.length;
			list.forEach(function (p) { built.appendChild(patCard(p.name, p.thumb, function () { return { html: p.html, label: p.name, role: 'section' }; })); });
			if (!list.length) built.innerHTML = '<p class="gsb-empty">Nothing matches “' + esc(q) + '”.</p>';
		}

		drawSub();
		drawAll();
	}

	function patCard(name, thumb, srcFn, onDel) {

		var b = document.createElement('div');

		b.className = 'gsb-pat';

		b.setAttribute('role', 'button');

		b.tabIndex = 0;

		b.innerHTML = patThumb(thumb) + '<div class="gsb-pat-meta"><span></span>' + (onDel ? '<button type="button" class="gsb-pat-del" title="Delete">' + ic('trash', 'sm') + '</button>' : '<small>Drag or click</small>') + '</div>';

		$('.gsb-pat-meta span', b).textContent = name;

		if (onDel) $('.gsb-pat-del', b).addEventListener('pointerdown', function (e) { e.stopPropagation(); onDel(); });

		libraryDrag(b, srcFn);

		return b;

	}

	function savePattern(el) {

		var name = prompt('Name this pattern', nameOf(el).replace(/^Section · /, ''));

		if (!name) return;

		var clone = el.cloneNode(true);

		$$('[contenteditable]', clone).forEach(function (e) { e.removeAttribute('contenteditable'); });

		api('library/saved', { method: 'POST', body: { name: name, html: restoreScripts(clone.outerHTML) } }).then(function (p) {

			(savedPatterns = savedPatterns || []).unshift(p);

			toast('Saved. Find it under Layouts › Saved.');

			if (S.left && S.leftTab === 'patterns') renderLeft();

		}).catch(function (e) { toast(e.message); });

	}

	function renderMedia(body) {

		if (mediaSubTab === 'blocks') {
			renderSingleGroupBlocks(body, 'Media', MEDIA_BLOCK_KEYS, 'Search media blocks…');
			return;
		}

		body.innerHTML = '';

		var up = document.createElement('button');

		up.type = 'button';

		up.className = 'gsb-btn-wide';

		up.innerHTML = 'Upload or browse the media library';

		up.addEventListener('click', function () { media({ title: 'Add media', type: '' }, function (att) { insertSmart({ html: mediaHtml(att), label: att.title, role: 'widget' }); mediaItems = null; }); });

		body.appendChild(up);

		var q = '';

		body.appendChild(searchBox('Search media', '', debounce(function (v) { q = v; load(); }, 300)));

		var grid0 = document.createElement('div');

		grid0.className = 'gsb-media-grid';

		body.appendChild(grid0);

		function draw(items) {

			grid0.innerHTML = items.length ? '' : '<p class="gsb-empty" style="grid-column:1/-1">No media yet.</p>';

			items.forEach(function (m) {

				var b = document.createElement('button');

				b.type = 'button';

				b.title = m.title || '';

				var th = m.thumb || m.url;

				b.innerHTML = m.type === 'video' ? '<span style="display:grid;place-items:center;height:100%">' + ic('video') + '</span>' : '<img src="' + esc(th) + '" alt="" loading="lazy">';

				libraryDrag(b, function () { return { html: mediaHtml(m), label: m.title || 'Media', role: 'widget' }; });

				grid0.appendChild(b);

			});

		}

		function load() {

			if (!q && mediaItems) { draw(mediaItems); return; }

			grid0.innerHTML = '<p class="gsb-empty" style="grid-column:1/-1">Loading…</p>';

			fetch(C.adminUrl.replace(/wp-admin\/?$/, '') + '?rest_route=/wp/v2/media&per_page=48&_fields=id,source_url,alt_text,title,media_type,mime_type,media_details' + (q ? '&search=' + encodeURIComponent(q) : ''), { credentials: 'same-origin', headers: { 'X-WP-Nonce': C.restNonce } })

				.then(function (r) { return r.json(); })

				.then(function (list) {

					var items = (Array.isArray(list) ? list : []).filter(function (m) { return m.media_type === 'image' || /^video/.test(m.mime_type || ''); }).map(function (m) {

						var s = m.media_details && m.media_details.sizes;

						return { id: m.id, url: m.source_url, thumb: s && s.medium ? s.medium.source_url : m.source_url, large: s && s.large ? s.large.source_url : m.source_url, alt: m.alt_text, title: m.title && m.title.rendered, type: /^video/.test(m.mime_type || '') ? 'video' : 'image', width: m.media_details && m.media_details.width, height: m.media_details && m.media_details.height };

					});

					if (!q) mediaItems = items;

					draw(items);

				}).catch(function () { grid0.innerHTML = '<p class="gsb-empty" style="grid-column:1/-1">Could not load media.</p>'; });

		}

		load();

	}

	function mediaHtml(m) {

		var type = m.type || (/^video/.test(m.mime || '') ? 'video' : 'image');

		if (type === 'video') return '<video class="gsb-video" src="' + esc(m.url) + '" controls playsinline preload="metadata"></video>';

		var url = m.large || (m.sizes && m.sizes.large ? m.sizes.large.url : m.url);

		return '<img class="gsb-img wp-image-' + (m.id | 0) + '" src="' + esc(url) + '" alt="' + esc(m.alt || '') + '"' + (m.width ? ' width="' + m.width + '" height="' + m.height + '"' : '') + ' loading="lazy" decoding="async">';

	}



	/* ---------------------------------------------------------------- layers */

	var renderLayersSoon = debounce(function () { renderLayers(); }, 200);

	function renderLayers(force) {

		if (!S.left || S.leftTab !== 'layers' || !S.root) return;

		var body = $('.gsb-left-body', app);

		var rows = [];

		(function walk(node, depth) {

			Array.prototype.forEach.call(node.children, function (c) {

				if (isHost(c) && c !== S.root) { walk(c, depth); return; }

				var r = role(c);

				if (!r) return;

				rows.push({ el: c, depth: depth, open: !!S.expanded.get(c), parent: r === 'section' || r === 'container' ? kids(c).length : 0 });

				if ((r === 'section' || r === 'container') && S.expanded.get(c)) walk(c, depth + 1);

			});

		}(S.root, 0));

		S.layerRows = rows;

		var html = '<div class="gsb-h">Layers <span style="float:right;letter-spacing:0;text-transform:none;font-family:var(--b-font)">' + rows.length + '</span></div><div class="gsb-layers">';

		html += rows.map(function (rw, i) {

			var k = kind(rw.el), hidden = (rw.el.getAttribute('data-gsb-hide') || '').indexOf(S.dev) > -1;

			return '<div class="gsb-layer' + (rw.el === S.sel ? ' is-sel' : '') + '" data-li="' + i + '" style="padding-left:' + (6 + rw.depth * 16) + 'px">' +

				'<button type="button" class="tw' + (rw.open ? ' open' : '') + '" data-tw="' + i + '">' + (rw.parent ? ic('chevr', 'sm') : '') + '</button>' +

				'<span class="ic">' + ic(KIND_ICON[k] || 'block', 'sm') + '</span>' +

				'<span class="nm">' + esc(nameOf(rw.el)) + (rw.el.getAttribute('data-gsb-in') ? '<small>✦</small>' : '') + '</span>' +

				'<button type="button" class="eye' + (hidden ? ' off' : '') + '" data-eye="' + i + '" title="Show or hide on this device">' + ic(hidden ? 'eyeoff' : 'eye', 'sm') + '</button>' +



				'<button type="button" class="gear" data-gear="' + i + '" title="Settings">' + ic('sliders', 'sm') + '</button></div>';

		}).join('');

		html += '</div>' + (rows.length ? '' : '<p class="gsb-empty">The page is empty. Add a section from Blocks or Patterns.</p>');

		body.innerHTML = html;

		var selRow = $('.gsb-layer.is-sel', body);

		if (selRow && !force) selRow.scrollIntoView({ block: 'nearest' });

	}

	function wireLayers() {

		var body = $('.gsb-left-body', app);

		body.addEventListener('click', function (e) {

			if (S.leftTab !== 'layers') return;

			var tw = e.target.closest('[data-tw]');

			if (tw) { var r = S.layerRows[+tw.getAttribute('data-tw')]; S.expanded.set(r.el, !S.expanded.get(r.el)); renderLayers(true); return; }

			var eye = e.target.closest('[data-eye]');

			if (eye) {

				var el = S.layerRows[+eye.getAttribute('data-eye')].el;

				var hide = (el.getAttribute('data-gsb-hide') || '').split(/\s+/).filter(Boolean);

				var i = hide.indexOf(S.dev);

				if (i > -1) hide.splice(i, 1); else hide.push(S.dev);

				setAttr(el, 'data-gsb-hide', hide.join(' '));

				renderLayers(true);

			}

			var gear = e.target.closest('[data-gear]');

			if (gear) {

				var li = +gear.getAttribute('data-gear');

				select(S.layerRows[li].el, { noScroll: true });

				closeQuick();

				var row = $('.gsb-layer[data-li="' + li + '"]', body) || gear.closest('[data-li]');

				openQuick(row, { side: 'right', stay: true });

				return;

			}

		});

		body.addEventListener('mouseover', function (e) {

			var row0 = e.target.closest('[data-li]');

			var el = row0 && S.layerRows ? S.layerRows[+row0.getAttribute('data-li')].el : null;

			if (el !== S.hover) { S.hover = el; drawOverlay(); }

		});

		body.addEventListener('contextmenu', function (e) {

			if (S.leftTab !== 'layers') return;

			var rowEl = e.target.closest('[data-li]');

			if (!rowEl) return;

			e.preventDefault();

			S.layersFocus = true;

			var li = +rowEl.getAttribute('data-li');

			select(S.layerRows[li].el, { noScroll: true });

			closeQuick();

			var row = $('.gsb-layer[data-li="' + li + '"]', body) || rowEl;

			openQuick(row, { side: 'right', stay: true });

		});

		body.addEventListener('pointerdown', function (e) {

			if (S.leftTab !== 'layers') return;

			S.layersFocus = true;

			var rowEl = e.target.closest('[data-li]');

			if (!rowEl || e.target.closest('button')) return;

			var src = S.layerRows[+rowEl.getAttribute('data-li')].el;

			var sy = e.clientY, moving = false, tgt = null;

			var mv = function (ev) {

				if (!moving && Math.abs(ev.clientY - sy) > 4) moving = true;

				if (!moving) return;

				$$('.gsb-layer', body).forEach(function (r) { r.classList.remove('drop-before', 'drop-after', 'drop-in'); });

				var over = document.elementFromPoint(ev.clientX, ev.clientY);

				var ro = over && over.closest && over.closest('[data-li]');

				tgt = null;

				if (!ro) return;

				var dest = S.layerRows[+ro.getAttribute('data-li')].el;

				if (dest === src || src.contains(dest)) return;

				var rr = ro.getBoundingClientRect(), f = (ev.clientY - rr.top) / rr.height;

				var srcRole = dragRole(src);

				var pos = canHold(dest) && f > 0.3 && f < 0.7 && srcRole !== 'section' && srcRole !== 'block' ? 'in' : f < 0.5 ? 'before' : 'after';

				if ((srcRole === 'section' || srcRole === 'block') && pos !== 'in' && role(dest) !== 'section' && role(dest) !== 'atomic') return;

				if (srcRole !== 'section' && srcRole !== 'block' && pos !== 'in' && !parentSel(dest) && !canHold(dest.parentNode)) return;

				tgt = { dest: dest, pos: pos };

				ro.classList.add('drop-' + pos);

			};

			var up = function () {

				document.removeEventListener('pointermove', mv);

				document.removeEventListener('pointerup', up);

				if (!moving) { select(src); return; }

				if (!tgt) { renderLayers(true); return; }

				if (tgt.pos === 'in') placeNode(src, isFree(tgt.dest) ? { parent: tgt.dest, free: true, x: 40, y: 40, pw: tgt.dest.getBoundingClientRect().width } : { parent: tgt.dest, before: null });

				else placeNode(src, { parent: tgt.dest.parentNode, before: tgt.pos === 'before' ? tgt.dest : tgt.dest.nextSibling });

				zByList(src.parentNode);

				commit();

				select(src, { force: true });

			};

			document.addEventListener('pointermove', mv);

			document.addEventListener('pointerup', up);

		});

	}



	/* =========================================================================================

	 * Actions

	 * ======================================================================================= */

	function selectParent() { if (S.sel) { var p = parentSel(S.sel); select(p || null); } }

	function duplicate() {

		if (!S.sel) return;

		var c = S.sel.cloneNode(true);

		c.removeAttribute('id');

		if (isFree(S.sel.parentElement)) { c.style.top = (parseFloat(S.sel.style.top) || 0) + 24 + 'px'; }

		S.sel.parentNode.insertBefore(c, S.sel.nextSibling);

		S.roleCache = new WeakMap();

		commit();

		select(c, { force: true });

	}

	// A <style data-gsb-css> block inside a widget can hold the rules for other copies of that widget (saving keeps

	// only the first identical block), so before deleting it, move any block whose classes are still in use.

	function keepSharedCss(el) {

		if (!el || !el.parentNode) return;

		Array.prototype.forEach.call(el.querySelectorAll('style[data-gsb-css]'), function (st) {

			var cls = (st.textContent.match(/\.(gsbc[a-z0-9]+-\d+)/g) || []).map(function (c) { return c.slice(1); });

			var used = cls.some(function (c) { return Array.prototype.some.call(S.root.getElementsByClassName(c), function (u) { return !el.contains(u); }); });

			if (used) el.parentNode.insertBefore(st, el);

		});

	}

	function removeSel() {

		if (!S.sel) return;

		var next = S.sel.nextElementSibling && role(S.sel.nextElementSibling) ? S.sel.nextElementSibling : (S.sel.previousElementSibling && role(S.sel.previousElementSibling) ? S.sel.previousElementSibling : parentSel(S.sel));

		keepSharedCss(S.sel);

		S.sel.remove();

		S.sel = null;

		S.roleCache = new WeakMap();

		commit();

		select(next || null, { force: true });

	}

	// The clipboard is kept in this browser (localStorage), so a copied section, container or widget pastes on any

	// page or template, in any tab. The HTML also goes to the system clipboard (paste across sites).

	var CLIP_KEY = 'gsbClip';

	function loadClip() {

		try {

			var c = JSON.parse(localStorage.getItem(CLIP_KEY) || 'null');

			if (c && c.html && Date.now() - (c.at || 0) < 14 * 864e5) return c;

		} catch (e) { /* storage off */ }

		return null;

	}

	function getClip() {

		var lc = loadClip();

		if (lc && (!S.clip || (lc.at || 0) >= (S.clip.at || 0))) return lc;

		return S.clip || lc || null;

	}

	/*

	 * Copy keeps the look: most of a page's styling comes from its own stylesheet and from where the element sits

	 * (".hero-card .pill"), which a bare copy leaves behind. Each copied element gets the visual properties it really

	 * has written inline, minus what the theme gives that tag anyway; its own inline style always wins.

	 */

	var BAKE_INH = ['color', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height', 'letter-spacing', 'text-transform', 'text-align', 'white-space', 'word-spacing'];

	var BAKE_OWN = ['display', 'flex-direction', 'flex-wrap', 'justify-content', 'align-items', 'align-content', 'row-gap', 'column-gap', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'max-width', 'min-height', 'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width', 'border-top-style', 'border-right-style', 'border-bottom-style', 'border-left-style', 'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color', 'border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius', 'background-color', 'background-image', 'background-size', 'background-position', 'background-repeat', 'box-shadow', 'opacity', 'overflow', 'text-decoration-line', 'text-decoration-color', 'object-fit', 'aspect-ratio', 'vertical-align', 'list-style-type'];

	var bakeBase = {};

	function bakeBaseline(tag) {

		if (bakeBase[tag]) return bakeBase[tag];

		var probe = S.doc.createElement('div');

		probe.style.cssText = 'position:absolute;left:-9999px;top:0;width:800px;visibility:hidden';

		var t = S.doc.createElement(tag);

		probe.appendChild(t);

		S.doc.body.appendChild(probe);

		var cs = S.win.getComputedStyle(t), out = {};

		BAKE_INH.concat(BAKE_OWN).forEach(function (p) { out[p] = cs.getPropertyValue(p); });

		probe.remove();

		return (bakeBase[tag] = out);

	}

	/** rgb()/rgba() to #hex (WordPress strips rgba() from members' styles). */

	function bakeColor(v) {

		return String(v).replace(/rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)(?:[,\s/]+([\d.]+%?))?\s*\)/g, function (m, r, g, b, a) {

			var h = function (n) { return ('0' + Math.max(0, Math.min(255, Math.round(+n))).toString(16)).slice(-2); };

			var al = a == null ? 1 : (/%$/.test(a) ? parseFloat(a) / 100 : +a);

			return '#' + h(r) + h(g) + h(b) + (al < 1 ? h(al * 255) : '');

		});

	}

	function bakeStyles(src, cssMode) {

		var out = src.cloneNode(true);

		var walk = function (o, c, parentCs) {

			if (cssMode) return;

			if (o.nodeType !== 1 || /^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT)$/.test(o.tagName)) return;

			var cs = S.win.getComputedStyle(o), base = bakeBaseline(o.tagName.toLowerCase());

			var moving = o.hasAttribute('data-gsb-scroll') || o.hasAttribute('data-gsb-in');

			var add = {};

			BAKE_INH.forEach(function (p) { var v = cs.getPropertyValue(p); if (v && v !== (parentCs ? parentCs.getPropertyValue(p) : base[p])) add[p] = v; });

			BAKE_OWN.forEach(function (p) {

				if (p === 'opacity' && moving) return;

				var v = cs.getPropertyValue(p);

				if (!v || v === base[p] || v === 'none' && /image|shadow|max-width/.test(p) || v === 'normal' && /gap/.test(p)) return;

				add[p] = v;

			});

			// centred blocks keep auto side margins

			if (add['margin-left'] && add['margin-left'] === add['margin-right'] && parseFloat(add['margin-left']) > 0 && cs.display === 'block') { add['margin-left'] = 'auto'; add['margin-right'] = 'auto'; }

			if (/^(IMG|VIDEO|CANVAS|IFRAME)$/.test(o.tagName)) { add.width = cs.width; add.height = 'auto'; }

			if (o.tagName === 'svg' || o.tagName === 'SVG') { add.width = cs.width; add.height = cs.height; }

			Object.keys(add).forEach(function (p) { if (!c.style.getPropertyValue(p)) c.style.setProperty(p, bakeColor(add[p])); });

			if (o.namespaceURI === 'http://www.w3.org/2000/svg') return; // the SVG's insides carry their own attributes

			for (var i = 0; i < o.children.length; i++) walk(o.children[i], c.children[i], cs);

		};

		walk(src, out, src.parentElement ? S.win.getComputedStyle(src.parentElement) : null);

		// editor-only state never travels

		$$('[contenteditable]', out).concat(out.hasAttribute('contenteditable') ? [out] : []).forEach(function (e) { e.removeAttribute('contenteditable'); e.removeAttribute('spellcheck'); });

		$$('.gsb-uploading, .gsb-live-preview', out).forEach(function (e) { e.remove(); });

		$$('video[data-gsb-orig-src]', out).forEach(function (v) { v.setAttribute('src', v.getAttribute('data-gsb-orig-src')); v.removeAttribute('data-gsb-orig-src'); });

		[out].concat($$('*', out)).forEach(function (e) {

			if (!e.style) return;

			['--gsbr-t', '--gsbr-o', '--gsbr-f'].forEach(function (pp) { e.style.removeProperty(pp); });

			if (e.classList) e.classList.remove('gsb-dragging', 'gsb-play', 'gsb-is-in', 'gsb-is-out', 'gsb-reveal', 'gsb-reveal-tf', 'gsb-reveal-clip', 'gsb-unfix', 'gsb-pe', 'gsb-reveal-fx');

		});

		return out;

	}

	/*

	 * Copy carries the page's own CSS (editors who may save <style>): every rule from the page's stylesheets that styles

	 * a copied element is rewritten onto a class given to that element, inside the same @media/@supports, with its

	 * :hover / ::before part, ordered by the original specificity and order. @keyframes and @property it uses come too,

	 * and CSS variables defined above the copy are set on it. The result is one <style> inside the copied element.

	 */

	function cssSplitSel(sel) {

		var out = [], depth = 0, cur = '';

		for (var i = 0; i < sel.length; i++) {

			var ch = sel[i];

			if (ch === '(' || ch === '[') depth++;

			else if (ch === ')' || ch === ']') depth--;

			if (ch === ',' && depth === 0) { out.push(cur.trim()); cur = ''; } else cur += ch;

		}

		if (cur.trim()) out.push(cur.trim());

		return out;

	}

	function cssSpec(sel) {

		var s = sel.replace(/::?[a-zA-Z-]+\([^)]*\)/g, function (m) { return m.indexOf('::') === 0 ? ' x' : ' .x'; });

		var ids = (s.match(/#[\w-]+/g) || []).length;

		var cls = (s.match(/\.[\w-]+|\[[^\]]+\]|:(?!:)[\w-]+/g) || []).length;

		var els = (s.match(/(^|[\s>+~(])[a-zA-Z][\w-]*/g) || []).length + (s.match(/::[\w-]+/g) || []).length;

		return ids * 10000 + cls * 100 + els;

	}

	function carryCss(src, out) {

		// source and copy are paired by a temporary data-gsbk number (the copy drops editor-only nodes)

		var srcEls = [src].concat($$('[data-gsbk]', src)), outEls = srcEls.map(function (e) { var k = e.getAttribute('data-gsbk'); return k === '0' ? out : out.querySelector('[data-gsbk="' + k + '"]'); });

		var keep = srcEls.map(function (e, i) { return !!outEls[i]; });

		srcEls = srcEls.filter(function (e, i) { return keep[i]; });

		outEls = outEls.filter(function (e) { return !!e; });

		var tag = 'gsbc' + Date.now().toString(36).slice(-5), names = new Map(), n = 0;

		var cls = function (i) { if (!names.has(i)) { var c = tag + '-' + (n++); names.set(i, c); outEls[i].classList.add(c); } return names.get(i); };

		// The class is written three times so the copied rules outrank the pasted-into page's own (e.g. ".page h2 span").

		var sel3 = function (i) { var c = cls(i); return '.' + c + '.' + c + '.' + c; };

		var items = [], order = 0, frames = {}, propMap = {};

		// The page's own CSS: every <style> in the body (a whole-page block keeps its stylesheet in the content wrapper,

		// just outside the editable area). Linked theme and plugin sheets load on every page anyway; the editor's own are skipped.

		var sheets = Array.prototype.filter.call(S.doc.styleSheets, function (sh) { var o = sh.ownerNode; return o && o.tagName === 'STYLE' && S.doc.body.contains(o) && !/^gsb-/.test(o.id || '') && !src.contains(o); });

		/*

		 * Chrome writes a shorthand that uses var() as empty longhands ("background-image: ;") when the same rule

		 * also sets one of its longhands, so the declaration is lost. Then the rule's own text is read from the

		 * stylesheet source instead.

		 */

		var srcText = '';

		var rawBody = function (r) {

			var sel = r.selectorText, from = 0, at;

			while ((at = srcText.indexOf(sel, from)) > -1) {

				var k = at + sel.length;

				while (k < srcText.length && /\s/.test(srcText[k])) k++;

				var before = at > 0 ? srcText[at - 1] : '}';

				if (srcText[k] === '{' && /[\s}{;,]/.test(before)) {

					var end = srcText.indexOf('}', k);

					if (end > k) return srcText.slice(k + 1, end).trim();

				}

				from = at + 1;

			}

			return '';

		};

		var gated = {};

		var hides = /(^|;)\s*(opacity:\s*0(\.0+)?\s*(;|$)|visibility:\s*hidden|filter:\s*blur|clip-path:\s*inset)/;

		var walk = function (rules, wrap) {

			Array.prototype.forEach.call(rules, function (r) {

				order++;

				if (r.type === 1) {

					var body = r.style.cssText;

					if (/:\s*;/.test(body)) body = rawBody(r) || body.replace(/[\w-]+:\s*;\s*/g, '');

					if (!body) return;

					// A hiding rule that waits for a script state (".hr-js .hr-s", ".is-ready .x") does not match in the

					// editor (scripts are off) but would on the live page: the copy must show at rest there.

					if (hides.test(body)) cssSplitSel(r.selectorText).forEach(function (sel) {

						var last = sel.replace(/::?[a-zA-Z-]+(\([^()]*\))?/g, '').split(/[\s>+~]+/).filter(Boolean).pop();

						if (!last || last === sel.trim()) return;

						for (var gi = 0; gi < srcEls.length; gi++) {

							try { if (srcEls[gi].matches(last) && !srcEls[gi].matches(sel.replace(/::?[a-zA-Z-]+(\([^()]*\))?$/, '') || last)) gated[gi] = 1; } catch (err) { /* selector the browser can't test */ }

						}

					});

					cssSplitSel(r.selectorText).forEach(function (sel) {

						var m = sel.match(/^([\s\S]*?)((?::{1,2}[a-zA-Z-]+(?:\([^()]*\))?)*)$/);

						var base = (m ? m[1] : sel).trim(), pseudo = m ? m[2] : '';

						if (!base || /^(html|body|:root|\*)$/.test(base)) return;

						var spec = cssSpec(sel);

						for (var i = 0; i < srcEls.length; i++) {

							var ok = false;

							try { ok = srcEls[i].matches(base); } catch (e) { return; }

							if (ok) items.push({ spec: spec, order: order, wrap: wrap, text: sel3(i) + pseudo + '{' + body + '}' });

						}

					});

				} else if (r.type === 4 || r.type === 12) {

					walk(r.cssRules, wrap.concat([(r.type === 4 ? '@media ' : '@supports ') + r.conditionText]));

				} else if (r.type === 7) {

					frames[r.name] = r.cssText;

				} else if (/^@property/.test(r.cssText || '')) {

					var pm = (r.cssText || '').match(/@property\s+(--[\w-]+)/);

					var pn = r.name || (pm && pm[1]);

					if (pn && !propMap[pn]) propMap[pn] = r.cssText;

				}

			});

		};

		sheets.forEach(function (sh) { srcText = sh.ownerNode ? sh.ownerNode.textContent || '' : ''; try { walk(sh.cssRules, []); } catch (e) { /* not readable */ } });

		items.sort(function (a, b) { return a.spec - b.spec || a.order - b.order; });

		var css = items.map(function (it) { return it.wrap.reduceRight(function (acc, w) { return w + '{' + acc + '}'; }, it.text); }).join('\n');

		// what the copy inherited from above it (colour, type) and the CSS variables it uses

		var rootCs = S.win.getComputedStyle(src), bodyCs = S.win.getComputedStyle(S.doc.body), head = [];

		BAKE_INH.forEach(function (p) { var v = rootCs.getPropertyValue(p); if (v && v !== bodyCs.getPropertyValue(p)) head.push(p + ':' + bakeColor(v)); });

		var vars = {};

		(css.match(/var\(\s*--[\w-]+/g) || []).forEach(function (v) { vars[v.replace(/var\(\s*/, '')] = 1; });

		Object.keys(vars).forEach(function (v) { var val = rootCs.getPropertyValue(v).trim(); if (val && !/^--wp--preset/.test(v)) head.push(v + ':' + val); });

		if (/\d(cqi|cqw|cqh|cqb|cqmin|cqmax)\b/.test(css)) { var a = src.parentElement; while (a && S.win.getComputedStyle(a).containerType === 'normal') a = a.parentElement; if (a) head.push('container-type:inline-size'); }

		if (head.length) css = sel3(0) + '{' + head.join(';') + '}\n' + css;

		// Content the source page's script reveals (it starts hidden, blurred or shifted) would stay hidden where no

		// such script runs: it shows at rest and gets the builder's own fade-up entrance instead.

		var shown = [];

		srcEls.forEach(function (e, i) {

			if (!/\bgsb-reveal(-fx|-tf|-clip)?\b/.test(e.className && e.className.baseVal == null ? e.className : '')) return;

			if (e.hasAttribute('data-gsb-scroll')) return;

			shown.push(sel3(i) + '{opacity:1;visibility:visible;transform:none;filter:none;clip-path:none}');

			if (!outEls[i].hasAttribute('data-gsb-in')) outEls[i].setAttribute('data-gsb-in', 'fade-up');

		});

		Object.keys(gated).forEach(function (gi) {

			if (srcEls[gi].hasAttribute('data-gsb-scroll')) return;

			shown.push(sel3(+gi) + '{opacity:1!important;visibility:visible!important;filter:none!important;clip-path:none!important;transform:none}');

		});

		if (shown.length) css += '\n' + shown.join('\n');

		// Background videos a page script loads and scrubs (no src in the HTML): take the clip from that script

		// (the one that names the closest id or class) and let the builder scrub it with the scroll.

		var pageScripts = $$('script', S.root).map(function (sc) { return sc.textContent || ''; });

		outEls.forEach(function (o, i) {

			if (o.tagName !== 'VIDEO' || o.getAttribute('src') || o.querySelector('source')) return;

			var url = '';

			for (var e = srcEls[i]; e && !url && e !== S.root; e = e.parentElement) {

				var toks = [];

				if (e.id) toks.push("'" + e.id + "'", '"' + e.id + '"', '#' + e.id);

				Array.prototype.forEach.call(e.classList || [], function (c) { if (!/^gsb/.test(c)) toks.push('.' + c); });

				pageScripts.some(function (t) {

					if (!toks.some(function (k) { return t.indexOf(k) > -1; })) return false;

					var mm = t.match(/https?:\/\/[^"'\s)]+\.(?:mp4|webm)/);

					if (mm) { url = mm[0]; return true; }

					return false;

				});

			}

			if (!url) return;

			o.setAttribute('src', url);

			o.setAttribute('preload', 'none');

			o.setAttribute('muted', '');

			o.setAttribute('playsinline', '');

			o.style.setProperty('opacity', '1');

			if (!o.hasAttribute('data-gsb-scroll')) o.setAttribute('data-gsb-scroll', JSON.stringify({ r: 'view', v: 1, sm: 0.55, k: [{ t: 0 }, { t: 100, e: 'linear' }] }));

		});

		// @keyframes the copied rules use, and @property definitions

		var used = {};

		(css.match(/animation(?:-name)?\s*:[^;}]+/g) || []).forEach(function (d) { d.replace(/^[^:]+:/, '').split(/[\s,]+/).forEach(function (t) { if (frames[t]) used[t] = 1; }); });

		css += Object.keys(used).map(function (k) { return '\n' + frames[k]; }).join('');

		var propList = Object.keys(propMap).filter(function (k) { return css.indexOf(k) > -1; }).map(function (k) { return propMap[k]; });

		if (propList.length) css = propList.join('\n') + '\n' + css;

		if (!css.trim()) return '';

		var st = S.doc.createElement('style');

		st.setAttribute('data-gsb-css', '');

		st.textContent = css;

		out.insertBefore(st, out.firstChild);

		return css;

	}

	function copySel(cut) {

		if (!S.sel) return;

		// Editors who may save <style> get the page's real CSS with the copy; others get the look written inline.

		var cssMode = !!C.canUnfiltered;

		if (cssMode) [S.sel].concat($$('*', S.sel)).forEach(function (e, i) { e.setAttribute('data-gsbk', String(i)); });

		var cl = bakeStyles(S.sel, cssMode);

		if (cssMode) {

			try { carryCss(S.sel, cl); } catch (e) { /* fall back to the plain copy */ }

			[S.sel].concat($$('[data-gsbk]', S.sel)).forEach(function (e) { e.removeAttribute('data-gsbk'); });

			[cl].concat($$('[data-gsbk]', cl)).forEach(function (e) { e.removeAttribute('data-gsbk'); });

		}

		var baked = restoreScripts(cl.outerHTML).replace(/style="([^"]*)"/g, function (m, v) { return 'style="' + bakeColor(v) + '"'; });

		S.clip = { html: baked, role: dragRole(S.sel), label: nameOf(S.sel), at: Date.now() };

		try { localStorage.setItem(CLIP_KEY, JSON.stringify(S.clip)); } catch (e) { try { localStorage.removeItem(CLIP_KEY); } catch (e2) {} /* too big or storage off: this page only */ }

		try { var cp = navigator.clipboard && navigator.clipboard.writeText(S.clip.html); if (cp && cp.catch) cp.catch(function () {}); } catch (e) { /* not allowed */ }

		if (cut) removeSel();

		toast((cut ? 'Cut' : 'Copied') + ' “' + S.clip.label + '”. Paste it here or on any other page with ' + K + 'V.', 3500);

	}

	/** Builder HTML pasted from the system clipboard (another site, or a copy made outside the builder). */

	function pasteHtml(text) {

		text = String(text || '').trim();

		if (!/^<[a-z!]/i.test(text)) return false;

		var tmp = S.doc.createElement('div');

		tmp.innerHTML = text;

		var first = tmp.firstElementChild;

		var r = first && (first.tagName === 'SECTION' || first.getAttribute('data-gsb') === 'section') ? 'section' : (first && first.getAttribute('data-gsb') === 'container' ? 'container' : 'widget');

		S.clip = { html: text, role: r, label: 'Pasted', at: Date.now() };

		paste();

		return true;

	}

	function paste(opts) {

		opts = opts || {};

		S.clip = getClip();

		if (!S.clip) return;

		var sel = S.sel && S.sel.isConnected && S.root.contains(S.sel) ? S.sel : null;

		if (sel && !(role(sel) === 'section' && sel.hasAttribute('data-gsb-host') && !opts.after)) {

			var h0 = S.clip.html.replace(/<script\b([^>]*)>/gi, function (m, a) { return '<script type="text/gsb-inert" data-gsb-attrs="' + b64enc(a) + '">'; });

			var node = materialize(null, h0);

			if (!node) return;

			var isSec = node.tagName === 'SECTION' || node.getAttribute('data-gsb') === 'section' || S.clip.role === 'section';

			var r = role(sel);

			if (isSec) {

				// a section goes between sections: after the one holding the selection

				var sec = sel; while (sec && role(sec) !== 'section' && role(sec) !== 'atomic') sec = parentSel(sec);

				sec = sec || sel;

				sec.parentNode.insertBefore(node, sec.nextSibling);

			} else if (!opts.after && (r === 'container' || r === 'section') && canHold(sel)) {

				sel.appendChild(node); // into the selected container, at the end

			} else {

				sel.parentNode.insertBefore(node, sel.nextSibling);

				if (node.getAttribute('data-gsb-pos') === 'abs') { node.style.setProperty(bpKey('top'), ((parseFloat(node.style.getPropertyValue(bpKey('top'))) || 0) + 24) + 'px'); }

			}

			S.roleCache = new WeakMap();

			commit();

			select(node, { force: true });

			toast('Pasted “' + (S.clip.label || 'copied item') + '”', 2000);

			return;

		}

		var html = S.clip.html.replace(/<script\b([^>]*)>/gi, function (m, a) { return '<script type="text/gsb-inert" data-gsb-attrs="' + b64enc(a) + '">'; });

		insertSmart({ html: html, label: 'Paste', role: S.clip.role === 'block' ? 'section' : S.clip.role });

	}

	function wrapSel() {

		if (!S.sel || role(S.sel) === 'section') return;

		var c = el1(W.container.html, S.doc);

		S.sel.parentNode.insertBefore(c, S.sel);

		c.appendChild(S.sel);

		S.roleCache = new WeakMap();

		commit();

		select(c, { force: true });

	}

	function unwrapSel() {

		if (!S.sel || !(role(S.sel) === 'container' || role(S.sel) === 'section')) return;

		var first = S.sel.firstElementChild;

		var par = S.sel.parentNode;

		if (isHost(par) && role(S.sel) === 'section') { toast('Sections can’t be unwrapped. Delete it or move its items first.'); return; }

		while (S.sel.firstChild) par.insertBefore(S.sel.firstChild, S.sel);

		S.sel.remove();

		S.sel = null;

		S.roleCache = new WeakMap();

		commit();

		select(first && role(first) ? first : null, { force: true });

	}

	/** Where siblings overlap (one is absolutely placed), the one higher in the Layers list is drawn in front. */

	function zByList(parent) {

		if (!parent || parent === S.root || !S.win) return;

		var sibs = Array.prototype.filter.call(parent.children, function (c) { return !!role(c); });

		var overlap = sibs.some(function (c) { var p = S.win.getComputedStyle(c).position; return p === 'absolute' || p === 'fixed'; });

		if (!overlap) return;

		sibs.forEach(function (c, i) {

			if (S.win.getComputedStyle(c).position === 'static') c.style.setProperty('position', 'relative');

			c.style.setProperty('z-index', String(sibs.length - i));

		});

	}

	/** Bring to front / send to back among its siblings (drawing order only; the layout stays). */

	function zOrder(el, how) {

		var par = el && el.parentElement;

		if (!par) return;

		var sibs = Array.prototype.filter.call(par.children, function (c) { return c !== el && !!role(c); });

		var zs = sibs.map(function (c) { return parseInt(S.win.getComputedStyle(c).zIndex, 10) || 0; });

		if (S.win.getComputedStyle(el).position === 'static') el.style.setProperty('position', 'relative');

		if (how === 'front') el.style.setProperty('z-index', String((zs.length ? Math.max.apply(null, zs) : 0) + 1));

		else {

			sibs.forEach(function (c, i) {

				if (S.win.getComputedStyle(c).position === 'static') c.style.setProperty('position', 'relative');

				c.style.setProperty('z-index', String(Math.max(1, zs[i] + 1)));

			});

			el.style.setProperty('z-index', '0');

		}

		commit();

		drawOverlay();

		toast(how === 'front' ? 'Brought to front' : 'Sent to back', 1500);

	}

	function moveSel(dir) {

		if (!S.sel) return;

		var sib = dir < 0 ? S.sel.previousElementSibling : S.sel.nextElementSibling;

		while (sib && !role(sib) && !(isHost(sib))) sib = dir < 0 ? sib.previousElementSibling : sib.nextElementSibling;

		if (!sib) return;

		if (dir < 0) sib.parentNode.insertBefore(S.sel, sib); else sib.parentNode.insertBefore(S.sel, sib.nextSibling);

		zByList(S.sel.parentNode);

		commit();

		drawOverlay();

	}

	function nudge(dx, dy) {

		if (S.sel && S.sel.getAttribute('data-gsb-pos') === 'rel') {

			S.sel.style.setProperty(bpKey('left'), Math.round((parseFloat(S.sel.style.getPropertyValue(bpKey('left'))) || 0) + dx) + 'px');

			S.sel.style.setProperty(bpKey('top'), Math.round((parseFloat(S.sel.style.getPropertyValue(bpKey('top'))) || 0) + dy) + 'px');

			changed();

			return true;

		}

		if (!S.sel || !isAbs(S.sel)) return false;

		var cr = S.sel.parentElement.getBoundingClientRect(), r = S.sel.getBoundingClientRect();

		S.sel.style.setProperty(bpKey('left'), round((r.left - cr.left + dx) / cr.width * 100, 2) + '%');

		S.sel.style.setProperty(bpKey('top'), Math.round(r.top - cr.top + dy) + 'px');

		changed();

		return true;

	}



	/* ---------------------------------------------------------------- media + after-insert helpers */

	function media(o, cb) {

		if (!window.wp || !wp.media) { toast('The media library is not available here.'); return; }

		var f = wp.media({ title: o.title || 'Choose', library: o.type ? { type: o.type } : {}, multiple: !!o.multiple, button: { text: o.button || 'Use this' } });

		f.on('select', function () {

			var sel = f.state().get('selection').toJSON();

			if (o.multiple) cb(sel); else if (sel[0]) cb(sel[0]);

		});

		f.open();

	}

	/** Source markup of a live widget: the live-block placeholder, or the shortcode text. */

	function liveSource(el) {

		var ph = $('[data-gs-live-block]', el);

		if (ph) { var c = ph.cloneNode(false); return c.outerHTML; }

		var src = $('.gsb-live-src', el);

		return src ? src.textContent.trim() : '';

	}

	/** Ask the site to render a live widget (front-end request, so carts and accounts have their context). */

	function refreshLive(el) {

		if (!el || !el.isConnected) return;

		var src = liveSource(el);

		if (!src) return;

		var old = $('.gsb-live-preview', el);

		if (old) old.style.opacity = '.45';

		var fd = new FormData();

		fd.append('gsb_content', src);

		fd.append('gsb_mode', 'live');

		fd.append('gsb_label', el.getAttribute('data-gsb-name') || '');

		fd.append('_gsbn', C.canvasNonce);

		fd.append('gsb_canvas', C.canvasId || C.postId);
		if (C.templateId) fd.append('gsb_tpl', C.templateId);

		fetch(C.canvasUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.text(); }).then(function (html) {

			if (!el.isConnected) return;

			var cur = $('.gsb-live-preview', el);

			if (cur) cur.remove();

			el.insertAdjacentHTML('beforeend', html.replace(/<script\b([^>]*)>/gi, function (m, a) { return '<script type="text/gsb-inert" data-gsb-attrs="' + b64enc(a) + '">'; }));

			drawOverlay();

		}).catch(function () { if (old) old.style.opacity = ''; });

	}

	/** Bare shortcode text in the HTML ([woocommerce_cart]) becomes a live widget with a preview. */

	/** A shortcode widget whose feature has a GenD live block (gend-society inc/live-blocks.php) becomes that block, keeping
	 *  its options, so it shows as the feature (not [tag]) and gets the Live data settings. Saved with the next save. */
	/** A popup over the builder with another editor in a frame (a Talk Flows form…); onClose gets the frame's last address. */
	function itemPopup(title, url, onClose) {
		var ov = document.createElement('div');
		ov.className = 'gsb-item-pop';
		ov.setAttribute('role', 'dialog');
		ov.setAttribute('aria-label', title);
		ov.style.cssText = 'position:fixed;inset:0;z-index:2147483600;background:rgba(5,7,15,.72);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;padding:28px';
		ov.innerHTML = '<div style="width:min(1240px,100%);height:min(900px,100%);display:flex;flex-direction:column;background:#0f1220;border:1px solid rgba(255,255,255,.1);border-radius:18px;overflow:hidden;box-shadow:0 40px 100px rgba(0,0,0,.6)">'
			+ '<div style="display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid rgba(255,255,255,.08);color:#e2e8f0;font:600 14px/1.2 Inter,system-ui,sans-serif"><span style="flex:1">' + esc(title) + ' <span style="opacity:.6;font-weight:500">- save in the editor below, then close</span></span>'
			+ '<button type="button" data-close style="background:#b608c9;color:#fff;border:0;border-radius:999px;padding:8px 16px;font:600 13px Inter,system-ui,sans-serif;cursor:pointer">Done</button></div>'
			+ '<iframe style="flex:1;width:100%;border:0;background:#0b0e14" src="' + esc(url) + '"></iframe></div>';
		var frame = ov.querySelector('iframe');
		var close = function () {
			var href = '';
			try { href = frame.contentWindow.location.href; } catch (e) { href = ''; }
			ov.remove();
			document.removeEventListener('keydown', onKey, true);
			if (onClose) onClose(href);
		};
		var onKey = function (e) { if (e.key === 'Escape') { e.preventDefault(); close(); } };
		ov.querySelector('[data-close]').addEventListener('click', close);
		ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
		document.addEventListener('keydown', onKey, true);
		document.body.appendChild(ov);
	}

	// Store view (owner 2026-12-01): the demo data a store page is edited with (cart with products, empty, order placed).
	document.addEventListener('change', function (e) {
		var s = e.target && e.target.closest ? e.target.closest('[data-gsb-storeview]') : null;
		if (!s || !C.storeViewUrl) return;
		fetch(C.storeViewUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.restNonce }, body: JSON.stringify({ view: s.value }) }).then(function () {
			C.storeView = s.value;
			if (S.dirty) { toast('Store view saved: save your changes, then reload to see it.'); return; }
			location.reload();
		});
	});

	// The example group (group headers, group pages, banners): saved for this editor, then the canvas reloads.
	document.addEventListener('change', function (e) {
		var s = e.target && e.target.closest ? e.target.closest('[data-gsb-exgroup]') : null;
		if (!s || !C.exampleGroupUrl) return;
		fetch(C.exampleGroupUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.restNonce }, body: JSON.stringify({ group_id: +s.value }) }).then(function () { location.reload(); });
	});

	/** Links and buttons styled as buttons become Button widgets with their own settings; a row of them becomes a
	 *  container (owner 2026-12-01: converted button rows were one text block). Links inside text stay text. */
	function holdsBlocks(c) {
		if (INLINE.has(c.tagName) || LEAF.has(c.tagName) || c.tagName === 'FIGURE' || c.tagName === 'A') return false;
		for (var i = 0; i < c.children.length; i++) { var k = c.children[i]; if (!INLINE.has(k.tagName) && !SKIP.has(k.tagName)) return true; }
		return false;
	}
	function markButtons(scope) {
		var n = 0;
		// 2027-01-01: until now every sibling of a button was stamped as one widget, so a card grid, a price table or a
		// link list next to a button was locked: nothing inside it could be selected. Boxes that hold blocks are left to
		// the normal rules (they become containers), and boxes stamped by earlier saves are handed back here.
		$$('[data-gsb="container"] > [data-gsb="widget"]:not([data-gsb-kind])', scope || S.root).forEach(function (c) {
			if (!S.root.contains(c) || c.closest('.gsb-live, [data-gsb="html"]') || !holdsBlocks(c)) return;
			c.removeAttribute('data-gsb');
			n++;
		});
		$$('a, button', scope || S.root).forEach(function (a) {
			if (!S.root.contains(a) || a.closest('.gsb-live, [data-gsb="html"], .gs-tabs__nav, nav, .gs-pop__close')) return;
			var cls = typeof a.className === 'string' ? a.className : '';
			if (a.tagName !== 'BUTTON' && !/(^|[\s_-])(btn|button|cta)([\s_-]|$)/i.test(cls)) return;
			var p = a.parentElement;
			if (!p || p === S.root || p.tagName === 'P' || p.tagName === 'LI' || /^H[1-6]$/.test(p.tagName) || p.tagName === 'SPAN') return;
			if (!a.getAttribute('data-gsb')) { a.setAttribute('data-gsb', 'widget'); n++; }
			if (!p.getAttribute('data-gsb')) {
				p.setAttribute('data-gsb', 'container');
				[].forEach.call(p.children, function (c) { if (!c.getAttribute('data-gsb') && !SKIP.has(c.tagName) && !holdsBlocks(c)) c.setAttribute('data-gsb', 'widget'); });
				n++;
			}
		});
		if (n) S.roleCache = new WeakMap();
		return n;
	}

	/** A live widget turned into editable HTML (gend-society inc/make-editable.php). Resolves with the tokens it kept. */
	function makeEditable(el) {
		return fetch(window.GSB_LIVE.editableUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.restNonce }, body: JSON.stringify({ source: liveSource(el), postId: C.postId || 0 }) })
			.then(function (r) { return r.json().then(function (d) { if (!r.ok) throw new Error(d && d.message ? d.message : 'It could not be converted.'); return d; }); })
			.then(function (d) {
				if (!el.isConnected) return d;
				var box = S.doc.createElement('div');
				box.innerHTML = d.html;
				var nodes = [].slice.call(box.childNodes);
				var parent = el.parentNode;
				nodes.forEach(function (n) { parent.insertBefore(n, el); });
				el.remove();
				S.roleCache = new WeakMap();
				nodes.forEach(function (n) { if (n.nodeType === 1) markButtons(n); });
				d.nodes = nodes;
				return d;
			});
	}

	/** Blocks in GSB_LIVE.autoEditable become editable content as soon as the page opens (saved with the next save). */
	function autoEditableLive() {
		var L = window.GSB_LIVE;
		if (!L || !L.editableUrl || !L.autoEditable || !L.autoEditable.length) return;
		var todo = $$('.gsb-live', S.root).filter(function (w) { var ph = $('[data-gs-live-block]', w); return ph && L.autoEditable.indexOf(ph.getAttribute('data-gs-live-block')) !== -1; });
		if (!todo.length) return;
		Promise.all(todo.map(function (w) { return makeEditable(w).catch(function () { return null; }); })).then(function (rs) {
			var ok = rs.filter(Boolean).length;
			if (!ok) return;
			changed();
			commit();
			toast('This page is now editable content: every heading, button and card is its own part. Save to keep it.');
		});
	}

	/** Blocks this kind of page always has (GSB_LIVE.ensure, e.g. the Group Menu in a group header) are added when missing. */
	function ensureLive() {
		var L = window.GSB_LIVE;
		var want = L && L.ensure ? L.ensure[C.postType] : null;
		if (!want) return 0;
		var n = 0;
		[].concat(want).forEach(function (name) {
			if ($('[data-gs-live-block="' + name + '"]', S.root)) return;
			var d = (L.blocks || {})[name];
			var sec = el1('<section data-gsb="section" class="gsb-section"><div data-gsb="container" class="gsb-c"><div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' + esc(d ? d.title : 'Live part') + '"><div data-gs-live-block="' + esc(name) + '"></div></div></div></section>', S.doc);
			S.root.appendChild(sec);
			n++;
		});
		if (n) S.roleCache = new WeakMap();
		return n;
	}

	/** One-piece dashboards (GSB_LIVE.autoSplit) become their blocks on load, like "Make it editable". 2026-12-01. */
	function autoSplitLive() {
		var L = window.GSB_LIVE;
		if (!L || !L.autoSplit || !L.autoSplit.length || !L.layouts) return 0;
		var n = 0;
		$$('.gsb-live', S.root).forEach(function (el) {
			var ph = $('[data-gs-live-block]', el);
			var name = ph ? ph.getAttribute('data-gs-live-block') : '';
			if (!name || L.autoSplit.indexOf(name) === -1 || !L.layouts[name]) return;
			var box = S.doc.createElement('div');
			box.innerHTML = L.layouts[name];
			var nodes = [].slice.call(box.childNodes);
			nodes.forEach(function (nd) { el.parentNode.insertBefore(nd, el); });
			el.remove();
			nodes.forEach(function (nd) {
				if (nd.nodeType !== 1) return;
				var phs = nd.matches('[data-gs-live-block]') ? [nd] : [].slice.call(nd.querySelectorAll('[data-gs-live-block]'));
				phs.forEach(function (p) {
					// Already in its widget (a layout that names its parts): not wrapped twice (2026-12-01).
					if (p.parentNode && p.parentNode.classList && p.parentNode.classList.contains('gsb-live')) return;
					var w = S.doc.createElement('div');
					w.setAttribute('data-gsb', 'widget');
					w.setAttribute('data-gsb-kind', 'live');
					w.className = 'gsb-live';
					var d = (L.blocks || {})[p.getAttribute('data-gs-live-block')];
					w.setAttribute('data-gsb-name', d ? d.title : 'Live part');
					p.parentNode.insertBefore(w, p);
					w.appendChild(p);
				});
			});
			n++;
		});
		if (n) S.roleCache = new WeakMap();
		return n;
	}

	function upgradeLiveShortcodes() {
		var L = window.GSB_LIVE;
		if (!L || !L.tags) return;
		$$('.gsb-live', S.root).forEach(function (el) {
			var src = $('.gsb-live-src', el);
			if (!src) return;
			var m = src.textContent.trim().match(/^\[([a-z0-9_]+)([^\]]*)\]$/i);
			var name = m ? L.tags[m[1].toLowerCase()] : '';
			if (!name) return;
			var atts = {};
			m[2].replace(/([a-z0-9_-]+)\s*=\s*("([^"]*)"|'([^']*)'|([^\s\]]+))/gi, function (x, key, q, d1, d2, d3) { atts[key.toLowerCase()] = d1 !== undefined ? d1 : (d2 !== undefined ? d2 : d3); return x; });
			var ph = S.doc.createElement('div');
			ph.setAttribute('data-gs-live-block', name);
			if (Object.keys(atts).length) ph.setAttribute('data-gs-attrs', JSON.stringify({ atts: atts }));
			src.replaceWith(ph);
			var def = (L.blocks || {})[name];
			var label = el.getAttribute('data-gsb-name') || '';
			if (def && (!label || /^shortcode$|^\[/i.test(label))) el.setAttribute('data-gsb-name', def.title);
		});
	}

	function liveifyShortcodes() {

		var made = [];

		$$('*', S.root).forEach(function (el) {

			if (el.closest('.gsb-live, [data-gsb="block"], [data-gsb="shortcode"]') || !role(el) || el.children.length) return;

			var t = (el.textContent || '').trim();

			var m = t.match(/^\[([a-z][\w-]*)[^\]]*\]$/i);

			if (!m) return;

			var w = el1('<div data-gsb="widget" data-gsb-kind="live" class="gsb-live"><div class="gsb-live-src"></div></div>', S.doc);

			$('.gsb-live-src', w).textContent = t;

			w.setAttribute('data-gsb-name', m[1].replace(/^(gend|gdc|gs|psoo|wu|mycred|bbp|aas|em)[_-]/, '').replace(/[_-]+/g, ' ').replace(/\b\w/g, function (x) { return x.toUpperCase(); }).replace(/^Woocommerce /, ''));

			['style', 'data-gsb-pos', 'data-gsb-in', 'data-gsb-hide', 'id'].forEach(function (a) { if (el.hasAttribute(a)) w.setAttribute(a, el.getAttribute(a)); });

			el.parentNode.replaceChild(w, el);

			made.push(w);

		});

		// Bare shortcode text between other elements (e.g. a cart page's "[woocommerce_cart]").

		var tw = S.doc.createTreeWalker(S.root, NodeFilter.SHOW_TEXT, null), tn, texts = [];

		while ((tn = tw.nextNode())) texts.push(tn);

		texts.forEach(function (n) {

			var t = (n.textContent || '').trim(), par = n.parentElement;

			if (!par || par.closest('.gsb-live, [data-gsb="block"], script, style, textarea, pre, code')) return;

			var m = t.match(/^\[([a-z][\w-]*)[^\]]*\]$/i);

			if (!m || (!isHost(par) && role(par) !== 'section' && role(par) !== 'container')) return;

			var w = el1('<div data-gsb="widget" data-gsb-kind="live" class="gsb-live"><div class="gsb-live-src"></div></div>', S.doc);

			$('.gsb-live-src', w).textContent = t;

			w.setAttribute('data-gsb-name', m[1].replace(/^(gend|gdc|gs|psoo|wu|mycred|bbp|aas|em)[_-]/, '').replace(/^woocommerce_/, '').replace(/[_-]+/g, ' ').replace(/\b\w/g, function (x) { return x.toUpperCase(); }));

			par.replaceChild(w, n);

			made.push(w);

		});

		$$('[data-gsb="shortcode"]', S.root).forEach(function (el) {

			var t = (el.textContent || '').trim();

			if (!/^\[[a-z]/i.test(t)) return;

			var w = el1('<div data-gsb="widget" data-gsb-kind="live" class="gsb-live"><div class="gsb-live-src"></div></div>', S.doc);

			$('.gsb-live-src', w).textContent = t;

			w.setAttribute('data-gsb-name', 'Shortcode');

			el.parentNode.replaceChild(w, el);

			made.push(w);

		});

		if (made.length) { S.roleCache = new WeakMap(); made.forEach(refreshLive); }

	}

	var AFTER = {

		refreshLive: function (el) { refreshLive(el); },

		pickImage: function (el) {

			media({ title: 'Choose an image', type: 'image' }, function (att) {

				var img = el.tagName === 'IMG' ? el : el.querySelector('img');

				if (img) {

					img.src = att.sizes && att.sizes.large ? att.sizes.large.url : att.url;

					img.removeAttribute('srcset'); img.removeAttribute('sizes');

					img.className = img.className.replace(/\bwp-image-\d+\b/, '').trim() + ' wp-image-' + att.id;

					if (!img.getAttribute('alt')) img.alt = att.alt || '';

					$$('source', img.parentNode).forEach(function (s) { if (img.parentNode.tagName === 'PICTURE') s.remove(); });

					changed();

				} else {

					var n = el1(mediaHtml(att), S.doc);

					['style', 'data-gsb-in', 'data-gsb-out', 'data-gsb-hover', 'data-gsb-hide', 'data-gsb-name'].forEach(function (a) { if (el.hasAttribute(a)) n.setAttribute(a, el.getAttribute(a)); });

					// The placeholder's gradient + ratio go; size and placement stay.

					n.style.removeProperty('background'); n.style.removeProperty('background-image');

					if (n.style.aspectRatio) n.style.objectFit = 'cover';

					n.style.width = n.style.width || '100%';

					el.parentNode.replaceChild(n, el);

					S.roleCache = new WeakMap();

					commit();

					select(n, { force: true });

				}

			});

		},

		pickGallery: function (el) {

			media({ title: 'Gallery images', type: 'image', multiple: true, button: 'Add to gallery' }, function (list) {

				list.forEach(function (att) { el.insertAdjacentHTML('beforeend', '<img src="' + esc(att.sizes && att.sizes.large ? att.sizes.large.url : att.url) + '" alt="' + esc(att.alt || '') + '" loading="lazy" class="wp-image-' + att.id + '">'); });

				changed();

				drawOverlay();

			});

		},

		pickVideo: function (el) {

			// An audio player (Canvas Library audio family, round 6e) takes an audio file and keeps its own element.
			var aud = el.tagName === 'AUDIO' ? el : (el.querySelector('video') ? null : el.querySelector('audio'));

			media({ title: aud ? 'Choose an audio file' : 'Choose a video', type: aud ? 'audio' : 'video' }, function (att) {

				var v = aud || (el.tagName === 'VIDEO' ? el : el.querySelector('video'));

				if (v) { v.src = att.url; changed(); return; }

				var n = el1('<video class="gsb-video" src="' + esc(att.url) + '" controls playsinline preload="metadata"></video>', S.doc);

				['data-gsb-in', 'data-gsb-hide', 'data-gsb-name'].forEach(function (a) { if (el.hasAttribute(a)) n.setAttribute(a, el.getAttribute(a)); });

				el.parentNode.replaceChild(n, el);

				S.roleCache = new WeakMap();

				commit();

				select(n, { force: true });

			});

		},

		askEmbed: function (el) {

			var u = prompt('Paste a YouTube, Vimeo or page address');

			if (u) { el.setAttribute('src', embedUrl(u.trim())); changed(); }

		},

		editHtml: function (el) { editHtml(el); }

	};



	/* ---------------------------------------------------------------- code editor */

	function modal(title, inner, buttons) {

		var scrim = document.createElement('div');

		scrim.className = 'gsb-scrim';

		scrim.innerHTML = '<div class="gsb-modal" role="dialog" aria-modal="true"><header><span class="grow"></span><button type="button" class="gsb-sq" data-m="x">' + ic('x') + '</button></header>' + inner + '<footer></footer></div>';

		$('header .grow', scrim).textContent = title;

		var close = function () { scrim.remove(); document.removeEventListener('keydown', k, true); };

		var k = function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } };

		document.addEventListener('keydown', k, true);

		$('[data-m="x"]', scrim).addEventListener('click', close);

		scrim.addEventListener('mousedown', function (e) { if (e.target === scrim) close(); });

		(buttons || []).forEach(function (b) { var x = btn(b[0], function () { if (b[1]() !== false) close(); }, b[2]); $('footer', scrim).appendChild(x); });

		if (!buttons || !buttons.length) $('footer', scrim).remove();

		document.body.appendChild(scrim);

		return scrim;

	}

	/** Indent HTML for the code editor: one block element per line, inline content kept together. */

	var PRETTY_BLOCK = /^(SECTION|DIV|HEADER|FOOTER|MAIN|ARTICLE|ASIDE|NAV|UL|OL|LI|TABLE|THEAD|TBODY|TFOOT|TR|TD|TH|FIGURE|FORM|H[1-6]|P|BLOCKQUOTE|DETAILS|SUMMARY|PICTURE|VIDEO|AUDIO|SELECT|DL|DT|DD|FIGCAPTION|HR|IMG|STYLE|SCRIPT|IFRAME|SOURCE|LINK|META|TITLE|CANVAS|SVG|TEMPLATE|NOSCRIPT|FIELDSET|LEGEND|INPUT|TEXTAREA|BUTTON)$/;

	var PRETTY_RAW = /^(SCRIPT|STYLE|PRE|TEXTAREA|SVG)$/;

	function prettyHtml(html) {

		var t = document.createElement('template');

		t.innerHTML = html;

		var out = [];

		function startTag(el) { var c = el.cloneNode(false), o = c.outerHTML, close = '</' + el.tagName.toLowerCase() + '>'; return o.slice(-close.length) === close ? o.slice(0, -close.length) : o; }

		function hasBlockKids(el) { for (var i = 0; i < el.children.length; i++) { if (PRETTY_BLOCK.test(el.children[i].tagName)) return true; } return false; }

		function escTxt(x) { return x.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

		(function walk(node, depth) {

			var ind = new Array(depth + 1).join('  ');

			Array.prototype.forEach.call(node.childNodes, function (n) {

				if (n.nodeType === 3) { var tx = n.textContent.replace(/\s+/g, ' ').trim(); if (tx) out.push(ind + escTxt(tx)); return; }

				if (n.nodeType === 8) { out.push(ind + '<!--' + n.data + '-->'); return; }

				if (n.nodeType !== 1) return;

				if (!PRETTY_RAW.test(n.tagName) && hasBlockKids(n)) {

					out.push(ind + startTag(n));

					walk(n.tagName === 'TEMPLATE' ? n.content : n, depth + 1);

					out.push(ind + '</' + n.tagName.toLowerCase() + '>');

				} else out.push(ind + n.outerHTML);

			});

		}(t.content, 0));

		return out.join('\n');

	}



	function editHtml(el) {

		var isBlock = el.getAttribute('data-gsb') === 'block';

		var src = isBlock ? b64dec(el.getAttribute('data-gsb-raw')) : prettyHtml(restoreScripts(el.outerHTML).replace(/ (class|style)=""/g, ''));

		var m = modal(isBlock ? 'Block markup · ' + el.getAttribute('data-gsb-name') : 'Edit HTML · ' + nameOf(el), '<textarea spellcheck="false"></textarea>', [['Cancel', function () {}], ['Apply', function () {

			var v = $('textarea', m).value;

			if (isBlock) {

				el.setAttribute('data-gsb-raw', b64enc(v.trim()));

				markDirty(); S.dirty = true; syncContent(); toast('Saved. The preview updates after the next reload.');

				return;

			}

			var f = frag(v.replace(/<script\b([^>]*)>/gi, function (mm, a) { return '<script type="text/gsb-inert" data-gsb-attrs="' + b64enc(a) + '">'; }), S.doc);

			var first = f.firstElementChild;

			if (!first) { el.remove(); S.sel = null; } else el.parentNode.replaceChild(f, el);

			S.roleCache = new WeakMap();

			commit();

			if (first) select(selectableFrom(first) || first, { force: true });

		}, 'accent']]);

		var t = $('textarea', m);

		t.value = src;

		t.focus();

		t.addEventListener('keydown', function (e) { if (e.key === 'Tab') { e.preventDefault(); var s = t.selectionStart; t.value = t.value.slice(0, s) + '\t' + t.value.slice(t.selectionEnd); t.selectionStart = t.selectionEnd = s + 1; } });

	}

	function editPageHtml() {

		syncNow();

		var m = modal('Page HTML', '<textarea spellcheck="false"></textarea>', [['Cancel', function () {}], ['Apply', function () {

			ta.value = $('textarea', m).value;

			S.dirty = true;

			loadCanvas(ta.value);

		}, 'accent']]);

		$('textarea', m).value = S.dirty ? serialize() : ta.value;

	}



	/* ---------------------------------------------------------------- popovers + menus */

	var POP = null;

	function popover(x, y, html, keep, anchor) {

		closePop();

		POP = document.createElement('div');

		POP.className = 'gsb-pop';

		POP.innerHTML = html || '';

		document.body.appendChild(POP);

		var w = POP.offsetWidth || 240, h = POP.offsetHeight || 200;

		POP.style.left = clamp(x, 8, window.innerWidth - w - 8) + 'px';

		POP.style.top = clamp(y, 8, window.innerHeight - Math.min(h, 400) - 8) + 'px';

		// Owner 2026-11-27: pops near the bottom of a panel ran off the screen once their content was filled in. They

		// re-fit as they grow: above the control when there is no room below, never past the window.

		POP.style.maxHeight = (window.innerHeight - 16) + 'px';

		POP.style.overflowY = 'auto';

		var me = POP;

		var fit = function () {

			if (POP !== me) return;

			var r = me.getBoundingClientRect(), vh = window.innerHeight, top = r.top;

			if (r.bottom > vh - 8) top = anchor && anchor.top - r.height - 6 >= 8 ? anchor.top - r.height - 6 : Math.max(8, vh - r.height - 8);

			if (Math.round(top) !== Math.round(r.top)) me.style.top = top + 'px';

			var left = clamp(r.left, 8, window.innerWidth - r.width - 8);

			if (Math.round(left) !== Math.round(r.left)) me.style.left = left + 'px';

		};

		requestAnimationFrame(fit);

		if (window.ResizeObserver) { var ro = new ResizeObserver(fit); ro.observe(me); me.addEventListener('gsb-popclose', function () { ro.disconnect(); }); }

		setTimeout(function () { document.addEventListener('pointerdown', outside, true); if (S.doc) S.doc.addEventListener('pointerdown', closePop, true); }, 0);

		return POP;

	}

	function outside(e) {

		if (!POP || POP.contains(e.target)) return;

		// The button that opened a menu toggles it on click; don't close it here first.

		if (POP.opener === 'block-menu' && e.target.closest && e.target.closest('[data-ov="menu"]')) return;

		closePop();

	}

	function closePop() {

		if (!POP) return;

		var p = POP;

		POP = null;

		document.removeEventListener('pointerdown', outside, true);

		if (S.doc) S.doc.removeEventListener('pointerdown', closePop, true);

		if (p.onclose) p.onclose();

		try { p.dispatchEvent(new Event('gsb-popclose')); } catch (e) { /* old browsers */ }

		p.remove();

	}

	function menu(x, y, items, opener) {

		if (opener && POP && POP.opener === opener) { closePop(); return null; }

		var pop = popover(x, y, '<div class="gsb-menu"></div>');

		pop.opener = opener || null;

		// Menus close when the pointer leaves them (after it has been in), like the other flyouts.

		var t = 0, been = false;

		pop.addEventListener('mouseenter', function () { been = true; clearTimeout(t); });

		pop.addEventListener('mouseleave', function () { if (!been) return; clearTimeout(t); t = setTimeout(function () { if (POP === pop && !pop.matches(':hover')) closePop(); }, 300); });

		var m = $('.gsb-menu', pop);

		items.forEach(function (it) {

			if (!it) return;

			if (it === '-') { m.appendChild(document.createElement('hr')); return; }

			var b = document.createElement('button');

			b.type = 'button';

			if (it.danger) b.className = 'danger';

			if (it.on) b.classList.add('on');

			b.innerHTML = (it.icon ? ic(it.icon, 'sm') : '') + '<span></span>' + (it.kbd ? '<kbd>' + esc(it.kbd) + '</kbd>' : '');

			$('span', b).textContent = it.label;

			b.addEventListener('click', function () { closePop(); it.run(); });

			m.appendChild(b);

		});

		// Re-place now that the size is known.

		pop.style.left = clamp(x, 8, window.innerWidth - pop.offsetWidth - 8) + 'px';

		pop.style.top = clamp(y, 8, window.innerHeight - pop.offsetHeight - 8) + 'px';

		return pop;

	}

	var K = isMac() ? '⌘' : 'Ctrl+';

	function contextMenu(x, y, opener) {

		var s = S.sel, r = s ? role(s) : null;

		menu(x, y, [

			s && { label: 'Edit text', icon: 'text', kbd: 'Enter', run: function () { startEditing(s); } },

			s && { label: 'Duplicate', icon: 'copy', kbd: K + 'D', run: duplicate },

			s && { label: 'Copy', kbd: K + 'C', run: function () { copySel(); } },

			s && { label: 'Cut', kbd: K + 'X', run: function () { copySel(true); } },

			getClip() && { label: 'Paste “' + (getClip().label || 'copied item') + '”' + (s ? (S.layersFocus ? ' after it' : ' here') : ''), kbd: K + 'V', run: function () { paste({ after: !!S.layersFocus }); } },

			'-',

			s && parentSel(s) && { label: 'Select parent', icon: 'up', kbd: 'Esc', run: selectParent },

			s && s.hasAttribute('data-gsb-pos') && { label: 'Reset position', icon: 'refresh', run: function () { resetPos(s); } },

			s && r !== 'section' && { label: 'Bring to front', icon: 'up', run: function () { zOrder(s, 'front'); } },

			s && r !== 'section' && { label: 'Send to back', run: function () { zOrder(s, 'back'); } },

			s && { label: 'Move up', kbd: 'Alt+↑', run: function () { moveSel(-1); } },

			s && { label: 'Move down', kbd: 'Alt+↓', run: function () { moveSel(1); } },

			'-',

			s && { label: 'Edit HTML', icon: 'code', run: function () { editHtml(s); } },

			s && { label: 'Copy style', run: function () { S.styleClip = { style: s.getAttribute('style') || '', data: dataAttrs(s) }; toast('Style copied'); } },

			s && S.styleClip && { label: 'Paste style', run: function () { pasteStyle(s); } },

			s && (r === 'section' || r === 'container') && { label: 'Save as pattern', icon: 'save', run: function () { savePattern(s); } },

			'-',

			s && { label: 'Delete', icon: 'trash', kbd: 'Del', danger: true, run: removeSel },

			!s && { label: 'Add a section', icon: 'plus', run: function () { openLeft('patterns'); } }

		], opener);

	}

	function moreMenu(x, y) {

		var trash = $('#delete-action a');

		var rev = $('.misc-pub-revisions a');

		menu(x, y, [

			{ label: 'Preview in a new tab', icon: 'embed', run: preview },

			C.permalink && statusInfo().published && { label: C.viewLabel || 'View ' + TL.toLowerCase(), icon: 'link', run: function () { window.open(C.permalink, '_blank'); } },

			'-',

			{ label: 'Edit page HTML', icon: 'code', run: editPageHtml },

			{ label: 'Keyboard shortcuts', kbd: '?', run: shortcuts },

			rev && { label: 'Revisions', icon: 'refresh', run: function () { location.href = rev.href; } },

			'-',

			C.blockEditor && { label: C.mode === 'template' ? 'Open in the site editor' : 'Open in the block editor', icon: 'block', run: function () { if (!S.dirty || confirm('Leave without saving your changes?')) { S.dirty = false; location.href = C.blockEditor; } } },

			trash && { label: 'Move to trash', icon: 'trash', danger: true, run: function () { if (confirm('Move this ' + TL.toLowerCase() + ' to the trash?')) location.href = trash.href; } }

		]);

	}

	function deviceMenu(x, y) {

		menu(x, y, [['d', 'Desktop', 'desktop'], ['t', 'Tablet · 834 px', 'tablet'], ['m', 'Phone · 390 px', 'phone']].map(function (d) { return { label: d[1], icon: d[2], on: S.dev === d[0], kbd: { d: '1', t: '2', m: '3' }[d[0]], run: function () { setDevice(d[0]); } }; }));

	}

	function setDevice(d) {

		if (S.root && d !== S.dev) { devFlush(); S.dev = d; devForm(); }
		S.dev = d;

		app.setAttribute('data-dev', d);

		refreshTop();

		renderRight();

		renderLayers();

		setTimeout(function () { fitFrame(); drawOverlay(); }, 320);

	}

	function shortcuts() {

		var list = [['Undo / Redo', K + 'Z · ' + K + 'Shift+Z'], ['Save', K + 'S'], ['Command menu', K + 'K'], ['Duplicate', K + 'D'], ['Copy / Cut / Paste', K + 'C · X · V'], ['Wrap in container', K + 'G'], ['Delete', 'Del'], ['Select parent', 'Esc'], ['Edit text', 'Enter or double-click'], ['Move up / down', 'Alt+↑ / ↓'], ['Nudge (free canvas)', 'Arrows · Shift = 10px'], ['Desktop / Tablet / Phone', '1 · 2 · 3'], ['Add panel', 'A'], ['Layers', 'L'], ['Settings panel', K + '\\'], ['Snap off while dragging', 'Hold Alt']];

		modal('Keyboard shortcuts', '<div class="body"><div class="gsb-kbd-list">' + list.map(function (x) { return '<div><span>' + esc(x[0]) + '</span><kbd>' + esc(x[1]) + '</kbd></div>'; }).join('') + '</div></div>');

	}



	/* ---------------------------------------------------------------- command palette */

	function palette() {

		var scrim = document.createElement('div');

		scrim.className = 'gsb-scrim';

		scrim.innerHTML = '<div class="gsb-palette"><input type="text" placeholder="Search actions, widgets, patterns and layers…"><div class="list"></div></div>';

		document.body.appendChild(scrim);

		var inp = $('input', scrim), list = $('.list', scrim), items = [], at = 0;

		var acts = [

			['Save', function () { save(false); }], ['Publish / Update', function () { save(true); }], ['Preview in a new tab', preview], ['Undo', undo], ['Redo', redo],

			['Desktop view', function () { setDevice('d'); }], ['Tablet view', function () { setDevice('t'); }], ['Phone view', function () { setDevice('m'); }],

			['Frontend preview', function () { setMode('front'); }], ['Back to editing', function () { setMode('edit'); }], ['Show layers', function () { openLeft('layers'); }],

			['Edit page HTML', editPageHtml], ['Keyboard shortcuts', shortcuts], ['Page details', openPage]

		];

		function build(q) {

			q = q.trim().toLowerCase();

			var m = function (s) { return !q || s.toLowerCase().indexOf(q) > -1; };

			items = [];

			acts.forEach(function (a) { if (m(a[0])) items.push({ g: 'Actions', label: a[0], run: a[1] }); });

			Object.keys(W).forEach(function (k) { if (m('add ' + W[k].label)) items.push({ g: 'Add', label: 'Add ' + W[k].label, run: function () { insertSmart({ key: k, label: W[k].label, role: W[k].role || 'widget' }); } }); });

			PATTERNS.forEach(function (p) { if (m('section ' + p.name)) items.push({ g: 'Sections', label: p.name + ' section', run: function () { insertSmart({ html: p.html, label: p.name, role: 'section' }); } }); });

			if (q && S.root) {

				$$('*', S.root).forEach(function (el) { if (items.length < 80 && role(el) && m(nameOf(el))) items.push({ g: 'On this page', label: nameOf(el), hint: KIND_LABEL[kind(el)], run: function () { select(el); } }); });

			}

			at = 0;

			draw();

		}

		function draw() {

			var g = '';

			list.innerHTML = items.slice(0, 80).map(function (it, i) { var h = it.g !== g ? '<div class="grp">' + esc(it.g) + '</div>' : ''; g = it.g; return h + '<div class="it' + (i === at ? ' on' : '') + '" data-i="' + i + '">' + esc(it.label) + (it.hint ? '<small>' + esc(it.hint) + '</small>' : '') + '</div>'; }).join('') || '<p class="gsb-empty">No matches</p>';

			var on = $('.it.on', list);

			if (on) on.scrollIntoView({ block: 'nearest' });

		}

		function close() { scrim.remove(); }

		function run(i) { var it = items[i]; close(); if (it) it.run(); }

		inp.addEventListener('input', function () { build(inp.value); });

		inp.addEventListener('keydown', function (e) {

			if (e.key === 'ArrowDown') { at = Math.min(items.length - 1, at + 1); draw(); e.preventDefault(); }

			else if (e.key === 'ArrowUp') { at = Math.max(0, at - 1); draw(); e.preventDefault(); }

			else if (e.key === 'Enter') { run(at); e.preventDefault(); }

			else if (e.key === 'Escape') { close(); e.stopPropagation(); }

		});

		list.addEventListener('click', function (e) { var it = e.target.closest('[data-i]'); if (it) run(+it.getAttribute('data-i')); });

		scrim.addEventListener('mousedown', function (e) { if (e.target === scrim) close(); });

		build('');

		inp.focus();

	}



	/* ---------------------------------------------------------------- keyboard */

	function typing(e) {

		if (S.editing) return true;

		// The gend.me chat bar lives in a shadow root, where e.target is only its host element: look at the real

		// target, and leave keys aimed at any other widget (chat, inbox) to that widget (copy / paste included).

		var path = e.composedPath ? e.composedPath() : [e.target];

		var t = path[0] || e.target;

		if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return true;

		for (var i = 0; i < path.length; i++) {

			var n = path[i];

			if (typeof ShadowRoot !== 'undefined' && n instanceof ShadowRoot) return true;

			if (n && n.id === 'em-chat-widget-root') return true;

		}

		return false;

	}

	function onKey(e) {

		var k = e.key, m = mod(e);

		if (m && (k === 's' || k === 'S')) { e.preventDefault(); save(false); return; }

		if (m && (k === 'k' || k === 'K')) { e.preventDefault(); palette(); return; }

		if (m && k === '\\') { e.preventDefault(); toggleRight(); return; }

		if (k === 'Escape') {

			if (POP) { closePop(); return; }

			if (S.editing) { e.preventDefault(); var t = S.editing; stopEditing(); select(selectableFrom(t) || t, { force: true }); return; }

			if (S.mode === 'front') { setMode('edit'); return; }

			if (!typing(e) && S.sel) { e.preventDefault(); selectParent(); }

			return;

		}

		if (typing(e)) return;

		if (m && (k === 'z' || k === 'Z')) { e.preventDefault(); if (e.shiftKey) redo(); else undo(); return; }

		if (m && (k === 'y' || k === 'Y')) { e.preventDefault(); redo(); return; }

		if (S.mode !== 'edit') return;

		if (m && (k === 'd' || k === 'D')) { e.preventDefault(); duplicate(); return; }

		if (m && (k === 'c' || k === 'C')) { if (S.sel) { e.preventDefault(); copySel(); } return; }

		if (m && (k === 'x' || k === 'X')) { if (S.sel) { e.preventDefault(); copySel(true); } return; }

		if (m && (k === 'v' || k === 'V')) { if (getClip()) { e.preventDefault(); paste({ after: !!S.layersFocus }); } return; }

		if (m && (k === 'g' || k === 'G')) { e.preventDefault(); wrapSel(); return; }

		if (m) return;

		if ((k === 'Delete' || k === 'Backspace') && S.sel) { e.preventDefault(); removeSel(); return; }

		if (k === 'Enter' && S.sel && pickMedia(S.sel)) { e.preventDefault(); return; }

		if (k === 'Enter' && S.sel) { e.preventDefault(); if (role(S.sel) === 'section' || role(S.sel) === 'container') { var c = kids(S.sel)[0]; if (c) select(c); } else startEditing(S.sel); return; }

		if (/^Arrow/.test(k) && S.sel) {

			var st = e.shiftKey ? 10 : 1;

			if (e.altKey && (k === 'ArrowUp' || k === 'ArrowLeft')) { e.preventDefault(); moveSel(-1); return; }

			if (e.altKey && (k === 'ArrowDown' || k === 'ArrowRight')) { e.preventDefault(); moveSel(1); return; }

			if (nudge(k === 'ArrowLeft' ? -st : k === 'ArrowRight' ? st : 0, k === 'ArrowUp' ? -st : k === 'ArrowDown' ? st : 0)) { e.preventDefault(); return; }

			e.preventDefault();

			var sib = k === 'ArrowUp' || k === 'ArrowLeft' ? S.sel.previousElementSibling : S.sel.nextElementSibling;

			while (sib && !role(sib)) sib = k === 'ArrowUp' || k === 'ArrowLeft' ? sib.previousElementSibling : sib.nextElementSibling;

			if (sib) select(sib);

			return;

		}

		if (k === 'Escape' && S.left) { e.preventDefault(); closeLeft(); return; }

		if (k === '1') setDevice('d'); else if (k === '2') setDevice('t'); else if (k === '3') setDevice('m');

		else if (k === 'a' || k === 'A') { if (S.left && S.leftTab === 'blocks') closeLeft(); else openLeft('blocks', true); }

		else if (k === 'l' || k === 'L') { if (S.left && S.leftTab === 'layers') closeLeft(); else openLeft('layers', true); }

		else if (k === '?') shortcuts();

	}



	/* =========================================================================================

	 * Modes, saving, chat

	 * ======================================================================================= */

	function toggleRight() { if (app.classList.contains('is-page')) closePage(); else openPage(); }

	/* Page details: a slide-down under the title in the top bar. Hover opens it; leaving closes it. */

	var pageT = 0;

	function pagePanel() { return $('.gsb-pagepanel', app); }

	function openPage() {

		clearTimeout(pageT);

		if (app.classList.contains('is-page')) return;

		closeLeft();

		closeQuick();

		app.classList.add('is-page');

		S.rightTab = 'page';

		renderRight();

	}

	function closePage() { clearTimeout(pageT); app.classList.remove('is-page'); }

	function mediaOpen() { return $$('.media-modal').some(function (m) { return m.offsetParent !== null; }); }

	function closePageSoon() {

		clearTimeout(pageT);

		pageT = setTimeout(function () {

			var pp = pagePanel(), a = document.activeElement;

			if (pp.matches(':hover') || $('[data-act="page"]', app).matches(':hover') || (POP && POP.matches(':hover')) || mediaOpen()) return;

			if (a && pp.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) && a.type !== 'checkbox') return;

			closePage();

		}, 350);

	}

	var FRONT = null;

	function setMode(m) {

		if (m === S.mode) return;

		S.mode = m;

		app.classList.toggle('is-front', m === 'front');

		stopEditing();

		if (m === 'front') {

			syncNow();

			FRONT = document.createElement('iframe');

			FRONT.className = 'gsb-frame is-front';

			FRONT.name = 'gsb-front-' + C.postId;

			FRONT.title = 'Front-end preview';

			$('.gsb-holder', app).appendChild(FRONT);

			fitFrame();

			canvasPost(FRONT.name, S.dirty ? serialize() : ta.value, 'front');

		} else if (FRONT) { FRONT.remove(); FRONT = null; }

		refreshTop();

		drawOverlay();

	}

	function syncNow() { if (S.dirty && S.root) { ta.value = serialize(); } }

	function rememberView() { try { sessionStorage.setItem('gsb-view-' + C.postId, JSON.stringify({ y: scroller().scrollTop, sel: S.sel ? pathOf(S.sel) : null })); } catch (e) { /* private mode */ } }

	function saveTemplate() {

		stopEditing();

		syncNow();

		var b = $('[data-act="publish"]', app);

		b.classList.add('is-busy');

		b.textContent = 'Saving…';

		fetch(C.adminUrl.replace(/wp-admin\/?$/, '') + '?rest_route=' + encodeURIComponent('/wp/v2/' + (C.postType === 'wp_template_part' ? 'template-parts' : 'templates') + '/').replace(/%2F/g, '/') + C.templateId, {

			method: 'POST',

			credentials: 'same-origin',

			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.restNonce },

			body: JSON.stringify({ content: ta.value })

		}).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status)); return j; }); }).then(function (j) {

			S.dirty = false;

			C.templateSource = j.source || 'custom';

			C.modifiedGmt = new Date().toISOString().slice(0, 19).replace('T', ' ');

			toast(TL + ' saved');

		}).catch(function (e) { toast('Couldn’t save: ' + e.message, 6000); }).then(function () {

			b.classList.remove('is-busy');

			refreshTop();

		});

	}

	/* A category description (page=gsb-term) saves to the term, not a post. */
	function saveTerm() {
		stopEditing();
		syncNow();
		var b = $('[data-act="publish"]', app);
		b.classList.add('is-busy');
		b.textContent = 'Saving…';
		fetch(C.adminUrl.replace(/wp-admin\/?$/, '') + '?rest_route=' + encodeURIComponent('/gend-builder/v1/term/' + C.termId).replace(/%2F/g, '/'), {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.restNonce },
			body: JSON.stringify({ content: ta.value })
		}).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status)); return j; }); }).then(function () {
			S.dirty = false;
			C.modifiedGmt = new Date().toISOString().slice(0, 19).replace('T', ' ');
			toast(TL + ' saved');
		}).catch(function (e) { toast('Couldn’t save: ' + e.message, 6000); }).then(function () {
			b.classList.remove('is-busy');
			refreshTop();
		});
	}
	function save(publish) {

		if (C.mode === 'template') { saveTemplate(); return; }
		if (C.mode === 'term') { saveTerm(); return; }

		stopEditing();

		syncNow();

		var b = publish ? $('#publish') : ($('#save-post') || $('#publish'));

		if (!b) {

			// WordPress's own button is missing (another plugin, or the lock screen took it): submit the edit form

			// directly, or save in the background when even the form is gone.

			var form = $('form#post');

			console.warn('[gsb] save: no WordPress save button', { form: !!form, publish: !!$('#publish'), submitdiv: !!$('#submitdiv') });

			if (form) {

				rememberView();

				var hid = document.createElement('input');

				hid.type = 'hidden';

				hid.name = publish && !statusInfo().published ? 'publish' : 'save';

				hid.value = publish && !statusInfo().published ? 'Publish' : 'Update';

				form.appendChild(hid);

				var ov0 = document.createElement('div');

				ov0.className = 'gsb-saving';

				ov0.textContent = statusInfo().published ? 'Updating…' : 'Saving…';

				document.body.appendChild(ov0);

				S.leaving = true;

				HTMLFormElement.prototype.submit.call(form);

				return;

			}

			restSave().then(function () { toast('Saved'); refreshTop(); }, function (e) { toast('Couldn’t save: ' + e.message, 6000); });

			return;

		}

		rememberView();

		var ov = document.createElement('div');

		ov.className = 'gsb-saving';

		ov.textContent = publish ? (statusInfo().published ? 'Updating…' : 'Publishing…') : 'Saving…';

		document.body.appendChild(ov);

		S.leaving = true;

		b.click();

		// If the browser blocked the submit (validation), give the screen back.

		setTimeout(function () { if (document.body.contains(ov) && !document.querySelector('#post.is-submitting') && S.leaving) { /* still here after 15 s */ } }, 15000);

	}

	function preview() {

		syncNow();

		var p = $('#post-preview');

		if (p) p.click(); else if (C.previewUrl) window.open(C.previewUrl, '_blank');

	}



	function renderAskCtx() { /* the site's own chat bar is used */ }

	function restSave() {

		syncNow();

		if (!C.restBase) return Promise.reject(new Error('this type can’t be saved in the background'));

		return fetch(C.adminUrl.replace(/wp-admin\/?$/, '') + '?rest_route=/wp/v2/' + C.restBase + '/' + C.postId, {

			method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.restNonce },

			body: JSON.stringify({ content: ta.value, title: wpTitle() })

		}).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || r.status); return j; }); }).then(function (j) {

			S.known = (j.modified_gmt || '').replace('T', ' ');

			S.dirty = false;

			C.modifiedGmt = S.known;

			refreshTop();

		});

	}



	/* Chat (or anyone) changed the post on the server: reload it, or offer to. */

	var pollT = 0, changedNotice = null;

	function poll() {

		clearTimeout(pollT);

		if (C.mode === 'template' || C.mode === 'term') return;

		var fast = S.awaitingChat && Date.now() - S.awaitingChat < 10 * 60 * 1000;

		pollT = setTimeout(function () {

			if (document.hidden || S.leaving) { poll(); return; }

			api('doc/' + C.postId).then(function (d) {

				if (d.modified_gmt && S.known && d.modified_gmt !== S.known && d.modified_gmt > S.known) {

					S.known = d.modified_gmt;

					return api('doc/' + C.postId + '?content=1').then(function (full) {

						var norm = function (x) { return String(x || '').replace(/\s+/g, ' ').trim(); };

						var theirs = norm(full.content);

						// Same as what this editor has (or last autosaved): it was our own save.

						if (theirs === norm(ta.value) || (S.autoSent && theirs === norm(S.autoSent))) { C.modifiedGmt = full.modified_gmt; refreshTop(); return; }

						externalChange(full);

					});

				}

			}).catch(function () { /* offline */ }).then(poll);

		}, fast ? 4000 : 20000);

	}

	/** The post changed on the server and it wasn't this editor: reload it, or offer to if there are unsaved edits. */

	function externalChange(full) {

		if (!S.dirty) {

			ta.value = full.content;

			if (full.title && $('#title')) { $('#title').value = full.title; renderRight(); }

			C.modifiedGmt = full.modified_gmt;

			loadCanvas(full.content, true);

			toast(S.awaitingChat ? 'gend.me updated the page' : 'This ' + TL.toLowerCase() + ' changed elsewhere and was reloaded');

			return;

		}

		if (changedNotice && changedNotice.isConnected) return;

		changedNotice = addNotice('This ' + TL.toLowerCase() + ' was changed outside the builder (by gend.me or someone else).', 'Load that version', function () {

			ta.value = full.content;

			S.dirty = false;

			loadCanvas(full.content);

			refreshTop();

		}, 'is-info');

	}



	/* =========================================================================================

	 * Scroll motion: keyframes over scroll progress, pinned sections, video scrub, motion studio

	 * (the engine is the same as the front runtime in assets/js/gsb-front.js)

	 * ======================================================================================= */

	var MO = (function () {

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

		function scrollFor(el, d, p, win) {

			var vh = win.innerHeight;

			if (d.r === 'section') {

				var h = host(el), total = h.offsetHeight - vh;

				if (total > 0) return docTop(h) + p / 100 * total;

				return docTop(h) - vh + p / 100 * (vh + h.offsetHeight);

			}

			var box = el.classList.contains('gsb-bg-video') ? (el.closest('[data-gsb-bgv]') || el.parentElement || el) : el;

			return docTop(box) - vh + p / 100 * (vh + box.offsetHeight);

		}

		return { DEF: DEF, EASE: EASE, len: len, toPx: toPx, parse: parse, state: state, progress: progress, apply: apply, scrub: scrub, media: media, step: step, docTop: docTop, host: host, scrollFor: scrollFor };

	}());

	/* ---------------------------------------------------------------------------------------

	 * Motion studio: every animated element on one timeline, glass dock over the canvas

	 * ------------------------------------------------------------------------------------- */

	S.motionPreview = true;

	S.moState = new WeakMap();

	S.moH = Math.round(Math.max(180, Math.min(window.innerHeight * 0.7, +(localStorage.getItem('gsbMoH') || 320))));

	S.moMin = false;

	S.moClip = (function () { try { return JSON.parse(localStorage.getItem('gsbMoClip') || 'null'); } catch (e) { return null; } }());

	var moRaf = 0, moLast = 0;

	function moAsk() { if (!moRaf) moRaf = requestAnimationFrame(moFrame); }

	/** While a keyframe is being edited, its element holds that keyframe's pose. */

	function moHeld(el) { return !!(S.motion && S.motion.el === el && S.motion.kf != null && S.motion.hold); }

	function moPrepVideo(v) {

		if (!v || v.__gsbPrepped) return;

		v.__gsbPrepped = true;

		try { v.pause(); } catch (e) { /* ok */ }

		v.muted = true;

		var again = function () {

			var d = MO.parse(v); if (!d || v.__gsbQ == null) return;

			var k = d.k || [], t0 = k.length > 1 ? k[0].t : 0, t1 = k.length > 1 ? k[k.length - 1].t : 100;

			MO.scrub(v, d, t0 + v.__gsbQ * (t1 - t0));

		};

		v.addEventListener('seeked', again);

		v.addEventListener('loadeddata', function () { try { v.pause(); } catch (e) {} again(); });

		var srcAttr = v.getAttribute('src') || '';

		if (srcAttr && srcAttr.indexOf('blob:') !== 0 && window.fetch && window.URL) {

			fetch(srcAttr).then(function (r) { if (!r.ok) throw new Error(r.status); return r.blob(); })

				.then(function (b) { if (v.isConnected && v.hasAttribute('data-gsb-scroll')) { if (!v.hasAttribute('data-gsb-orig-src')) v.setAttribute('data-gsb-orig-src', srcAttr); v.src = URL.createObjectURL(b); v.preload = 'auto'; v.load(); } })

				.catch(function () { v.preload = 'auto'; v.load(); });

		} else { v.preload = 'auto'; }

	}

	function moFrame(now) {

		moRaf = 0;

		if (!S.root || !S.win) { moLast = 0; return; }

		var dt = moLast ? Math.min(64, now - moLast) : 16.67, busy = false;

		moLast = now;

		$$('[data-gsb-scroll]', S.root).forEach(function (el) {

			var d = MO.parse(el);

			if (!d) return;

			if (d.v) { var mv = MO.media(el); if (mv) moPrepVideo(mv); }

			var x = S.moState.get(el);

			if (!x) { x = { el: el }; S.moState.set(el, x); }

			x.d = d;

			if (!S.motionPreview) { MO.apply(el, null); return; }

			if (moHeld(el)) {

				var k = d.k[S.motion.kf];

				if (k) { MO.apply(el, MO.state(d, k.t, el, S.win)); MO.scrub(el, d, k.t); x.cur = k.t; x.q = null; }

				return;

			}

			if (MO.step(x, S.win, dt, false)) busy = true;

		});

		motionPlayhead();

		if (busy) moRaf = requestAnimationFrame(moFrame); else moLast = 0;

	}

	/** Runs every element's scroll motion in the workspace (the canvas runs no page scripts). */

	function runMotion() {

		if (!S.root || !S.win) return;

		S.doc.documentElement.classList.toggle('gsb-rest', !S.motionPreview);

		// Scrolling the canvas yourself lets go of a held keyframe pose.

		if (S.motion && S.motion.hold && Date.now() - (S.moJumpAt || 0) > 400 && Math.abs(S.win.scrollY - (S.moJumpY || 0)) > 4) {

			S.motion.hold = false;

			var box = $('.gsb-motion', app);

			if (box) box.classList.remove('is-holding');

		}

		moAsk();

	}

	function moClean(k) {

		var o = {};

		Object.keys(k).forEach(function (key) { if (k[key] !== '' && k[key] != null && !(key === 'e' && k[key] === 'smooth')) o[key] = k[key]; });

		return o;

	}

	/** Saves an element's motion. Returns the new index of `track` (a keyframe object) after sorting. */

	function writeMotion(el, d, track) {

		var idx = null;

		if (!d.k.length && !d.v && !d.au) { el.removeAttribute('data-gsb-scroll'); MO.apply(el, null); S.moState.delete(el); }

		else {

			d.k.sort(function (a, b) { return a.t - b.t; });

			if (track) idx = d.k.indexOf(track);

			var out = { r: d.r === 'section' ? 'section' : 'view' };

			if (d.m === 'play') { out.m = 'play'; out.du = Math.round((+d.du || 0.8) * 100) / 100; }

			else if (d.sm != null && Math.abs(d.sm - 0.5) > 0.001) out.sm = Math.round(d.sm * 100) / 100;

			if (d.v) out.v = 1;

			if (d.au === 'play' || d.au === 'scrub') out.au = d.au;

			out.k = d.k.map(moClean);

			el.setAttribute('data-gsb-scroll', JSON.stringify(out));

			var x = S.moState.get(el);

			if (x) { x.cur = null; x.q = null; }

		}

		S.roleCache = new WeakMap();

		changed();

		runMotion();

		return idx;

	}



	var MPRESETS = {

		'fade-up': { r: 'view', k: [{ t: 0, o: 0, y: '80px' }, { t: 35, o: 1, y: '0px', e: 'out' }] },

		'fade-down': { r: 'view', k: [{ t: 0, o: 0, y: '-80px' }, { t: 35, o: 1, y: '0px', e: 'out' }] },

		'slide-left': { r: 'view', k: [{ t: 0, o: 0, x: '-160px' }, { t: 35, o: 1, x: '0px', e: 'out' }] },

		'slide-right': { r: 'view', k: [{ t: 0, o: 0, x: '160px' }, { t: 35, o: 1, x: '0px', e: 'out' }] },

		'from-centre': { r: 'view', k: [{ t: 0, x: 'c' }, { t: 40, x: '0px' }] },

		'zoom-in': { r: 'view', k: [{ t: 0, o: 0, s: 0.7 }, { t: 40, o: 1, s: 1, e: 'out' }] },

		'zoom-out': { r: 'view', k: [{ t: 0, o: 0, s: 1.3 }, { t: 40, o: 1, s: 1, e: 'out' }] },

		'blur-in': { r: 'view', k: [{ t: 0, o: 0, b: 16, y: '30px' }, { t: 35, o: 1, b: 0, y: '0px', e: 'out' }] },

		'spin': { r: 'view', k: [{ t: 0, o: 0, r: -25, s: 0.8 }, { t: 40, o: 1, r: 0, s: 1, e: 'out' }] },

		'tilt-up': { r: 'view', k: [{ t: 0, o: 0, rx: 70, y: '60px' }, { t: 40, o: 1, rx: 0, y: '0px', e: 'out' }] },

		'flip': { r: 'view', k: [{ t: 0, o: 0, ry: -90 }, { t: 40, o: 1, ry: 0, e: 'out' }] },

		'pop': { r: 'view', m: 'play', du: 0.5, k: [{ t: 20, o: 0, s: 0.6 }, { t: 21, o: 1, s: 1, e: 'back' }] },

		'reveal': { r: 'view', m: 'play', du: 0.9, k: [{ t: 20, o: 0, y: '28px', b: 12 }, { t: 21, o: 1, y: '0px', b: 0, e: 'out' }] },

		'fade-out-up': { r: 'view', k: [{ t: 60, o: 1, y: '0px' }, { t: 100, o: 0, y: '-80px', e: 'in' }] },

		'parallax-slow': { r: 'view', sm: 0.7, k: [{ t: 0, y: '-80px' }, { t: 100, y: '80px', e: 'linear' }] },

		'parallax-fast': { r: 'view', sm: 0.7, k: [{ t: 0, y: '160px' }, { t: 100, y: '-160px', e: 'linear' }] },

		'row-sideways': { r: 'section', k: [{ t: 0, x: '0%' }, { t: 100, x: '-70%', e: 'linear' }] },

		'scrub-video': { r: 'section', v: 1, sm: 0.6, k: [{ t: 0 }, { t: 100, e: 'linear' }] },

		'sound-reached': { r: 'view', au: 'play', k: [{ t: 25 }, { t: 26 }] },

		'scrub-audio': { r: 'section', au: 'scrub', sm: 0.6, k: [{ t: 0 }, { t: 100, e: 'linear' }] }

	};

	var MPRESET_LABELS = [['', 'Add a preset…'], ['fade-up', 'Fade up in'], ['fade-down', 'Fade down in'], ['slide-left', 'Slide in from the left'], ['slide-right', 'Slide in from the right'], ['from-centre', 'Start centred, move into place'], ['zoom-in', 'Zoom in'], ['zoom-out', 'Zoom out in'], ['blur-in', 'Blur in'], ['spin', 'Spin in'], ['tilt-up', '3D tilt up'], ['flip', '3D flip in'], ['pop', 'Pop in when reached (plays)'], ['reveal', 'Soft reveal when reached (plays)'], ['fade-out-up', 'Fade out upward'], ['parallax-slow', 'Parallax (slow)'], ['parallax-fast', 'Parallax (fast)'], ['row-sideways', 'Slide a row sideways (pinned section)'], ['scrub-video', 'Scrub a video with the scroll (pinned section)'], ['sound-reached', 'Play a sound when reached'], ['scrub-audio', 'Scrub audio with the scroll (pinned section)']];

	var MO_EASES = [['smooth', 'Smooth: eases in and out'], ['out', 'Ease out: fast, then settles'], ['in', 'Ease in: slow start, speeds up'], ['linear', 'Linear: even speed'], ['back', 'Overshoot: springs past, then back'], ['hold', 'Jump: no in-between']];

	var MO_PROPS = [

		{ k: 'o', label: 'Opacity', min: 0, max: 1, step: 0.01 },

		{ k: 's', label: 'Scale', min: 0, max: 3, step: 0.01 },

		{ k: 'r', label: 'Rotate', unit: '°', min: -360, max: 360, step: 1 },

		{ k: 'rx', label: 'Tilt X', unit: '°', min: -90, max: 90, step: 1 },

		{ k: 'ry', label: 'Tilt Y', unit: '°', min: -90, max: 90, step: 1 },

		{ k: 'b', label: 'Blur', unit: 'px', min: 0, max: 40, step: 0.5 }

	];



	function openMotion(el) {

		S.motion = { el: el || null, kf: null, hold: false };

		var box = $('.gsb-motion', app);

		box.hidden = false;

		app.classList.add('gsb-mo-open');

		app.style.setProperty('--mo-h', (S.moMin ? 48 : S.moH) + 'px');

		renderMotion();

		runMotion();

	}

	function closeMotion() {

		S.motion = null;

		var box = $('.gsb-motion', app);

		box.hidden = true;

		app.classList.remove('gsb-mo-open');

		runMotion();

	}

	function moRowsList() {

		var els = $$('[data-gsb-scroll]', S.root);

		var cur = S.motion && S.motion.el && S.motion.el.isConnected ? S.motion.el : null;

		if (cur && els.indexOf(cur) === -1) els.unshift(cur);

		var groups = [], byKey = new Map(), rows = [];

		els.forEach(function (el) {

			var d = MO.parse(el) || { r: 'view', m: 'scrub', du: 0.8, sm: 0.5, k: [] };

			var pin = d.r === 'section' ? el.closest('[data-gsb-pin]') : null;

			var key = d.r === 'section' ? (pin || MO.host(el)) : 'view';

			var g = byKey.get(key);

			if (!g) { g = { key: key, pin: pin, rows: [] }; byKey.set(key, g); groups.push(g); }

			var row = { el: el, d: d, i: rows.length };

			rows.push(row);

			g.rows.push(row);

		});

		S.moRows = rows;

		return groups;

	}

	function moRowOf(el) { return (S.moRows || []).filter(function (r) { return r.el === el; })[0]; }

	function moIssues(el, d) {

		var out = [];

		if (!d.k.length) out.push(['info', 'No motion yet. Pick a preset above, or scroll to a point and press “+ Keyframe”.']);

		else if (d.k.length === 1) out.push(['warn', 'Only one keyframe: add a second one so there is something to move between.']);

		if (d.r === 'section' && !el.closest('[data-gsb-pin]')) out.push(['warn', 'It counts through its section while the section passes by. Pin the section to hold it still while this plays.', 'pin']);

		if (d.m === 'play' && d.k.length > 1) out.push(['info', 'Plays over ' + d.du + ' s once the page reaches ' + Math.round(d.k[0].t) + '%, and plays back when scrolled above it.']);

		d.k.forEach(function (k) {

			['x', 'y'].forEach(function (a) {

				if (k[a] == null) return;

				var s = String(k[a]).trim();

				if (!/^(-?[\d.]+(px|%|vw|vh)?|c|center)$/.test(s)) out.push(['err', 'Keyframe at ' + k.t + '%: “' + s + '” is not a position. Use a number with px, %, vw or vh, or Centre.']);

			});

		});

		if (d.v && !(el.tagName === 'VIDEO' || el.querySelector('video'))) out.push(['warn', 'Scrub video is on, but there is no video in this element.']);

		if (d.au && !(el.tagName === 'AUDIO' || el.querySelector('audio'))) out.push(['warn', 'A sound setting is on, but there is no audio in this element.']);

		return out;

	}

	function moNum(v) { return Math.round(v * 100) / 100; }

	function renderMotion() {

		var box = $('.gsb-motion', app);

		if (!S.motion) { closeMotion(); return; }

		if (S.motion.el && !S.motion.el.isConnected) S.motion.el = null;

		var groups = moRowsList();

		var el = S.motion.el, d = el ? (MO.parse(el) || { r: 'view', m: 'scrub', du: 0.8, sm: 0.5, k: [] }) : null;

		if (d && S.motion.kf != null && !d.k[S.motion.kf]) S.motion.kf = null;

		var kf = d && S.motion.kf != null ? d.k[S.motion.kf] : null;

		var ticks = '';

		for (var t = 0; t <= 100; t += 10) ticks += '<i style="left:' + t + '%"><span>' + t + '%</span></i>';

		var tl = groups.map(function (g) {

			var label = g.key === 'view' ? 'As each one crosses the screen' : (g.pin ? 'Pinned section · ' : 'Through its section · ') + esc(nameOf(g.key));

			return '<div class="mo-group"><div class="mo-ghead"><span>' + label + '</span></div>' + g.rows.map(function (row) {

				var rd = row.d, on = row.el === el, kfs = rd.k;

				var span = kfs.length > 1 ? '<i class="mo-span' + (rd.m === 'play' ? ' play' : '') + '" data-mo-span="' + row.i + '" style="left:' + kfs[0].t + '%;width:' + Math.max(0.6, kfs[kfs.length - 1].t - kfs[0].t) + '%" title="Drag to move all its keyframes together">' + (rd.m === 'play' ? '<em>plays ' + rd.du + 's</em>' : '') + '</i>' : '';

				var dots = kfs.map(function (k, j) { return '<b class="kf' + (on && j === S.motion.kf ? ' on' : '') + (k.e && k.e !== 'smooth' ? ' e-' + k.e : '') + '" data-row="' + row.i + '" data-kf="' + j + '" style="left:' + k.t + '%" title="' + k.t + '% · ' + esc((MO_EASES.filter(function (e) { return e[0] === (k.e || 'smooth'); })[0] || MO_EASES[0])[1]) + '"></b>'; }).join('');

				var tags = (rd.m === 'play' ? '<em>plays</em>' : '') + (rd.v ? '<em>video</em>' : '') + (!kfs.length ? '<em class="dim">no motion</em>' : '');

				return '<div class="mo-row' + (on ? ' on' : '') + '"><button type="button" class="mo-nm" data-mo="pick" data-row="' + row.i + '" title="Select this element"><span>' + esc(nameOf(row.el)) + '</span>' + tags + '</button>' +

					'<div class="mo-lane" data-row="' + row.i + '">' + span + dots + '<i class="mo-ph" data-ph="' + row.i + '"></i></div></div>';

			}).join('') + '</div>';

		}).join('') || '<p class="mo-empty">Nothing moves on this page yet. Select an element on the canvas, then pick a preset or add keyframes.</p>';

		var insp = '';

		if (!el) {

			insp = '<div class="mo-sec"><h4>Get started</h4><ol class="mo-steps"><li>Click an element on the canvas (or in the list).</li><li>Pick a preset, or scroll to where it should start and press <b>+ Keyframe</b>.</li><li>Scroll on, change a value (or drag the element on the canvas) and add the next keyframe.</li></ol><p class="gsb-hint">The timeline is the scroll: 0% is where an element first comes into view (or its pinned section starts), 100% is where it leaves (or the pinned section ends).</p></div>';

		} else {

			var pinned = !!el.closest('[data-gsb-pin]');

			var issues = moIssues(el, d).map(function (it) { return '<p class="mo-msg ' + it[0] + '">' + esc(it[1]) + (it[2] === 'pin' ? ' <button type="button" class="gsb-mini-btn" data-mo="pin">Pin the section</button>' : '') + '</p>'; }).join('');

			insp += '<div class="mo-sec"><h4>' + esc(nameOf(el)) + '</h4>' + issues +

				'<label class="mo-f"><span>Moves</span><div class="gsb-segs"><button type="button" data-mo="range-view" aria-pressed="' + (d.r !== 'section') + '" title="0% = it comes into view at the bottom, 100% = it leaves at the top">While it crosses the screen</button><button type="button" data-mo="range-section" aria-pressed="' + (d.r === 'section') + '" title="0% = the section reaches the top, 100% = the end of its pinned length">Through its ' + (pinned ? 'pinned ' : '') + 'section</button></div></label>' +

				'<label class="mo-f"><span>Playback</span><div class="gsb-segs"><button type="button" data-mo="mode-scrub" aria-pressed="' + (d.m !== 'play') + '" title="Follows the scrollbar back and forth">Follow the scroll</button><button type="button" data-mo="mode-play" aria-pressed="' + (d.m === 'play') + '" title="Plays on its own once the page reaches the first keyframe">Play when reached</button></div></label>' +

				(d.m === 'play'

					? '<label class="mo-f mo-slide"><span>Duration <b>' + d.du + ' s</b></span><input type="range" min="0.1" max="4" step="0.05" value="' + d.du + '" data-mo-set="du"></label>'

					: '<label class="mo-f mo-slide"><span>Smoothness <b>' + (d.sm <= 0 ? 'locked to the scroll' : Math.round(d.sm * 100) + '%') + '</b></span><input type="range" min="0" max="1" step="0.05" value="' + d.sm + '" data-mo-set="sm"></label>') +

				(el.tagName === 'VIDEO' || el.querySelector('video') ? '<label class="mo-check"><input type="checkbox" data-mo-set="v"' + (d.v ? ' checked' : '') + '> Scrub the video between the first and last keyframe</label>' : '') +

				(el.tagName === 'AUDIO' || el.querySelector('audio') ? '<label class="mo-f"><span>Sound</span><select data-mo-set="au"><option value=""' + (!d.au ? ' selected' : '') + '>As set on the audio</option><option value="play"' + (d.au === 'play' ? ' selected' : '') + '>Play when the first keyframe is reached</option><option value="scrub"' + (d.au === 'scrub' ? ' selected' : '') + '>Scrub with the scroll (first to last keyframe)</option></select></label>' + (d.au === 'play' ? '<p class="mo-msg info">Browsers only play sound once the visitor has clicked or tapped on the page.</p>' : '') : '') +

				'<div class="mo-btns"><button type="button" class="gsb-mini-btn accent" data-mo="add-kf">' + ic('plus', 'sm') + 'Keyframe at playhead</button><button type="button" class="gsb-mini-btn" data-mo="copy" title="Copy this element’s motion">' + ic('copy', 'sm') + 'Copy</button>' + (S.moClip ? '<button type="button" class="gsb-mini-btn" data-mo="paste" title="Give this element the copied motion">Paste</button>' : '') + '<button type="button" class="gsb-mini-btn danger" data-mo="clear">Clear</button></div></div>';

			if (kf) {

				var j = S.motion.kf, ease = kf.e || 'smooth';

				var pos = ['x', 'y'].map(function (a) {

					var l = MO.len(kf[a] != null ? kf[a] : 0), u = l.u;

					return '<label class="mo-f mo-pos"><span>' + a.toUpperCase() + '</span><input type="number" step="1" data-mp="' + a + '" value="' + (u === 'c' ? '' : moNum(l.n)) + '"' + (u === 'c' ? ' disabled placeholder="centred"' : '') + '><select data-mo-unit="' + a + '">' + [['px', 'px'], ['%', '% of itself'], ['vw', 'vw (screen width)'], ['vh', 'vh (screen height)'], ['c', 'Centre of the screen']].map(function (o) { return '<option value="' + o[0] + '"' + (o[0] === u ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select></label>';

				}).join('');

				var props = MO_PROPS.map(function (pp) {

					var v = kf[pp.k] != null ? +kf[pp.k] : MO.DEF[pp.k];

					return '<label class="mo-f mo-prop' + (kf[pp.k] != null ? ' set' : '') + '"><span>' + pp.label + '</span><input type="range" min="' + pp.min + '" max="' + pp.max + '" step="' + pp.step + '" value="' + v + '" data-mp="' + pp.k + '"><input type="number" min="' + pp.min + '" max="' + pp.max + '" step="' + pp.step + '" value="' + moNum(v) + '" data-mp="' + pp.k + '"><button type="button" class="mo-x" data-mo-reset="' + pp.k + '" title="Back to the default">' + ic('x', 'sm') + '</button></label>';

				}).join('');

				insp += '<div class="mo-sec mo-kf"><h4><button type="button" class="gsb-sq" data-mo="prev-kf" title="Previous keyframe"' + (j === 0 ? ' disabled' : '') + '>' + ic('back', 'sm') + '</button>Keyframe ' + (j + 1) + ' of ' + d.k.length + '<button type="button" class="gsb-sq" data-mo="next-kf" title="Next keyframe"' + (j === d.k.length - 1 ? ' disabled' : '') + '>' + ic('chevr', 'sm') + '</button></h4>' +

					'<p class="mo-msg info">The element shows this keyframe on the canvas: drag it there to change its position. Scroll the canvas to go back to playing.</p>' +

					'<label class="mo-f mo-prop set"><span>At</span><input type="range" min="0" max="100" step="0.5" value="' + kf.t + '" data-mp="t"><input type="number" min="0" max="100" step="0.5" value="' + kf.t + '" data-mp="t"><i class="mo-u">%</i></label>' +

					'<label class="mo-f"><span>Easing into it</span><select data-mo-ease>' + MO_EASES.map(function (e) { return '<option value="' + e[0] + '"' + (e[0] === ease ? ' selected' : '') + '>' + e[1] + '</option>'; }).join('') + '</select></label>' +

					pos + props +

					'<div class="mo-btns"><button type="button" class="gsb-mini-btn" data-mo="dup-kf">' + ic('copy', 'sm') + 'Duplicate at playhead</button><button type="button" class="gsb-mini-btn danger" data-mo="del-kf">' + ic('trash', 'sm') + 'Delete keyframe</button></div></div>';

			}

		}

		box.classList.toggle('is-min', !!S.moMin);

		box.classList.toggle('is-holding', !!(S.motion.hold && kf));

		box.innerHTML =

			'<div class="mo-grip" data-mo-grip title="Drag to resize"></div>' +

			'<header><strong>' + ic('play', 'sm') + 'Motion</strong>' +

			'<select data-mo-preset' + (el ? '' : ' disabled') + '>' + MPRESET_LABELS.map(function (x) { return '<option value="' + x[0] + '">' + esc(x[1]) + '</option>'; }).join('') + '</select>' +

			'<button type="button" class="gsb-mini-btn" data-mo="add-kf"' + (el ? '' : ' disabled') + '>' + ic('plus', 'sm') + 'Keyframe</button>' +

			'<span class="mo-sp"></span>' +

			'<button type="button" class="gsb-mini-btn' + (S.motionPreview ? ' accent' : '') + '" data-mo="preview" title="' + (S.motionPreview ? 'Showing the motion as you scroll. Switch to Rest pose to see every element in its final place.' : 'Showing every element in its final place. Switch back to play the motion.') + '">' + ic(S.motionPreview ? 'eye' : 'eyeoff', 'sm') + (S.motionPreview ? 'Playing' : 'Rest pose') + '</button>' +

			'<button type="button" class="gsb-sq" data-mo="min" title="' + (S.moMin ? 'Show the timeline' : 'Hide the timeline') + '">' + ic('chev', 'sm' + (S.moMin ? '' : ' flip')) + '</button>' +

			'<button type="button" class="gsb-sq" data-mo="close" title="Close">' + ic('x') + '</button></header>' +

			'<div class="mo-main"><div class="mo-tl"><div class="mo-rule"><span class="mo-rl">Element</span><div class="mo-ruler" data-mo-ruler>' + ticks + '<i class="mo-rh"></i></div></div><div class="mo-rows">' + tl + '</div>' +

			'<p class="mo-legend"><b class="kf"></b> keyframe: click to edit, drag to retime · drag the bar to move them all · double-click a row to add one · drag the ruler to scrub</p></div>' +

			'<aside class="mo-insp">' + insp + '</aside></div>';

		motionPlayhead();

	}

	function motionPlayhead() {

		if (!S.motion || !S.win || !S.moRows) return;

		var box = $('.gsb-motion', app);

		if (!box || box.hidden) return;

		S.moRows.forEach(function (row) {

			var ph = box.querySelector('[data-ph="' + row.i + '"]');

			if (!ph) return;

			var p = MO.progress(row.el, row.d, S.win);

			ph.style.left = p + '%';

		});

		var rh = box.querySelector('.mo-rh');

		if (rh) {

			var row = S.motion.el ? moRowOf(S.motion.el) : (S.moRows[0] || null);

			if (row) { var p = MO.progress(row.el, row.d, S.win); rh.style.left = p + '%'; rh.setAttribute('data-p', Math.round(p) + '%'); rh.hidden = false; } else rh.hidden = true;

		}

	}

	function moJumpTo(el, d, p) {

		var y = MO.scrollFor(el, d, Math.max(0, Math.min(100, p)), S.win);

		S.moJumpAt = Date.now();

		S.moJumpY = Math.max(0, y);

		canvasScrollTo(y);

	}

	function moPick(el, kfIndex) {

		S.motion.el = el;

		S.motion.kf = kfIndex == null ? null : kfIndex;

		S.motion.hold = kfIndex != null;

		if (el && el !== S.sel) select(el, { noScroll: true });

		var d = MO.parse(el);

		if (kfIndex != null && d && d.k[kfIndex]) moJumpTo(el, d, d.k[kfIndex].t);

		renderMotion();

		runMotion();

	}

	function moAddKf(el, d, p) {

		p = Math.round(p * 2) / 2;

		var st = d.k.length ? MO.state(d, p, el, S.win) : null;

		var k = { t: p };

		if (st) {

			if (Math.abs(st.o - 1) > 0.001) k.o = moNum(st.o);

			if (Math.abs(st.x) > 0.5) k.x = Math.round(st.x) + 'px';

			if (Math.abs(st.y) > 0.5) k.y = Math.round(st.y) + 'px';

			['s', 'r', 'rx', 'ry', 'b'].forEach(function (key) { if (Math.abs(st[key] - MO.DEF[key]) > 0.001) k[key] = moNum(st[key]); });

		}

		d.k = d.k.filter(function (x) { return Math.abs(x.t - p) > 0.01; }).concat([k]);

		var i = writeMotion(el, d, k);

		moPick(el, i);

	}

	function wireMotion() {

		var box = $('.gsb-motion', app);

		var cur = function () { var el = S.motion && S.motion.el; return el ? { el: el, d: MO.parse(el) || { r: 'view', m: 'scrub', du: 0.8, sm: 0.5, k: [] } } : null; };

		box.addEventListener('click', function (e) {

			var b = e.target.closest('[data-mo],[data-mo-reset]');

			if (!b || !S.motion) return;

			var c = cur(), a = b.getAttribute('data-mo');

			if (b.hasAttribute('data-mo-reset') && c && S.motion.kf != null) {

				var kk = c.d.k[S.motion.kf];

				if (kk) { delete kk[b.getAttribute('data-mo-reset')]; S.motion.kf = writeMotion(c.el, c.d, kk); renderMotion(); }

				return;

			}

			if (a === 'close') { closeMotion(); return; }

			if (a === 'min') { S.moMin = !S.moMin; app.style.setProperty('--mo-h', (S.moMin ? 48 : S.moH) + 'px'); renderMotion(); return; }

			if (a === 'preview') { S.motionPreview = !S.motionPreview; S.motion.hold = false; runMotion(); renderMotion(); return; }

			if (a === 'pick') { var row = S.moRows[+b.getAttribute('data-row')]; if (row) moPick(row.el, null); return; }

			if (!c) return;

			var el = c.el, d = c.d;

			if (a === 'range-view' || a === 'range-section') { d.r = a === 'range-view' ? 'view' : 'section'; writeMotion(el, d); renderMotion(); }

			else if (a === 'mode-scrub' || a === 'mode-play') { d.m = a === 'mode-play' ? 'play' : 'scrub'; writeMotion(el, d); renderMotion(); }

			else if (a === 'pin') { var sec = MO.host(el); if (sec && (sec.tagName === 'SECTION' || role(sec) === 'section')) { setPin(sec, 200); toast('Section pinned for 200% of the screen height. Change the length in Layout › Pin while scrolling.', 4000); } renderMotion(); }

			else if (a === 'add-kf') moAddKf(el, d, MO.progress(el, d, S.win));

			else if (a === 'dup-kf' && S.motion.kf != null) {

				var src = d.k[S.motion.kf], p = Math.round(MO.progress(el, d, S.win) * 2) / 2;

				if (Math.abs(p - src.t) < 0.5) p = Math.min(100, src.t + 5);

				var cp = JSON.parse(JSON.stringify(src));

				cp.t = p;

				d.k = d.k.filter(function (x) { return Math.abs(x.t - p) > 0.01; }).concat([cp]);

				moPick(el, writeMotion(el, d, cp));

			} else if (a === 'del-kf' && S.motion.kf != null) {

				d.k.splice(S.motion.kf, 1);

				writeMotion(el, d);

				S.motion.kf = null;

				S.motion.hold = false;

				renderMotion();

			} else if (a === 'prev-kf' || a === 'next-kf') {

				var n = (S.motion.kf || 0) + (a === 'next-kf' ? 1 : -1);

				if (d.k[n]) moPick(el, n);

			} else if (a === 'copy') { S.moClip = JSON.parse(el.getAttribute('data-gsb-scroll') || '{"r":"view","k":[]}'); try { localStorage.setItem('gsbMoClip', JSON.stringify(S.moClip)); } catch (er) { /* this page only */ } toast('Motion copied. Select another element (on any page) and press Paste.', 3000); renderMotion(); }

			else if (a === 'paste' && S.moClip) { var tmp = document.createElement('div'); tmp.setAttribute('data-gsb-scroll', JSON.stringify(S.moClip)); writeMotion(el, MO.parse(tmp)); S.motion.kf = null; S.motion.hold = false; renderMotion(); }

			else if (a === 'clear') { writeMotion(el, { r: 'view', k: [] }); S.motion.kf = null; S.motion.hold = false; renderMotion(); }

		});

		box.addEventListener('change', function (e) {

			if (!S.motion) return;

			var c = cur(), t = e.target;

			if (!c) return;

			var el = c.el, d = c.d;

			if (t.hasAttribute('data-mo-preset') && t.value) {

				var pr = JSON.parse(JSON.stringify(MPRESETS[t.value]));

				pr.k = pr.k || [];

				writeMotion(el, pr);

				S.motion.kf = null;

				S.motion.hold = false;

				if (pr.r === 'section' && !el.closest('[data-gsb-pin]')) toast('Tip: pin the section (Layout › Pin while scrolling) so it holds still while this plays.', 5000);

				renderMotion();

			} else if (t.getAttribute('data-mo-set') === 'v') { d.v = t.checked ? 1 : 0; writeMotion(el, d); renderMotion(); }

			else if (t.getAttribute('data-mo-set') === 'au') { d.au = t.value || ''; writeMotion(el, d); renderMotion(); }

			else if (t.hasAttribute('data-mo-ease') && S.motion.kf != null) { var k = d.k[S.motion.kf]; k.e = t.value; S.motion.kf = writeMotion(el, d, k); renderMotion(); }

			else if (t.hasAttribute('data-mo-unit') && S.motion.kf != null) {

				var ax = t.getAttribute('data-mo-unit'), k2 = d.k[S.motion.kf], u = t.value;

				if (u === 'c') k2[ax] = 'c';

				else {

					// keep the same place on screen in the new unit

					var pxv = MO.toPx(k2[ax] != null ? k2[ax] : 0, ax, el, S.win);

					k2[ax] = moFromPx(pxv, u, ax, el);

				}

				S.motion.kf = writeMotion(el, d, k2);

				renderMotion();

			} else if (t.matches('[data-mp]') || t.matches('[data-mo-set]')) renderMotion();

		});

		box.addEventListener('input', function (e) {

			if (!S.motion) return;

			var c = cur(), t = e.target;

			if (!c) return;

			var el = c.el, d = c.d;

			var set = t.getAttribute('data-mo-set');

			if (set === 'du' || set === 'sm') {

				d[set] = parseFloat(t.value);

				writeMotion(el, d);

				var lab = t.parentNode.querySelector('b');

				if (lab) lab.textContent = set === 'du' ? d.du + ' s' : (d.sm <= 0 ? 'locked to the scroll' : Math.round(d.sm * 100) + '%');

				return;

			}

			var key = t.getAttribute('data-mp');

			if (!key || S.motion.kf == null) return;

			var k = d.k[S.motion.kf];

			if (!k) return;

			var v = t.value.trim();

			if (v === '' || isNaN(parseFloat(v))) return;

			var n = parseFloat(v);

			if (key === 'x' || key === 'y') k[key] = n + MO.len(k[key] != null ? k[key] : 0).u.replace('c', 'px');

			else if (key === 't') k.t = Math.max(0, Math.min(100, n));

			else k[key] = n;

			S.motion.kf = writeMotion(el, d, k);

			// mirror the twin control (slider <-> number) without re-rendering while dragging

			$$('[data-mp="' + key + '"]', box).forEach(function (o) { if (o !== t) o.value = key === 'x' || key === 'y' ? n : n; });

			if (key === 't') { S.moJumpAt = Date.now(); moJumpTo(el, MO.parse(el), k.t); }

		});

		// Timeline: retime a keyframe, move a whole animation, scrub, add with a double-click.

		box.addEventListener('pointerdown', function (e) {

			if (!S.motion) return;

			var grip = e.target.closest('[data-mo-grip]');

			if (grip) {

				e.preventDefault();

				var y0 = e.clientY, h0 = S.moH;

				parentGesture(function (ev) {

					S.moH = Math.round(Math.max(150, Math.min(window.innerHeight * 0.8, h0 + (y0 - ev.clientY))));

					S.moMin = false;

					app.style.setProperty('--mo-h', S.moH + 'px');

				}, function () { localStorage.setItem('gsbMoH', String(S.moH)); renderMotion(); });

				return;

			}

			var ruler = e.target.closest('[data-mo-ruler]');

			var lane = e.target.closest('.mo-lane');

			var area = ruler || lane;

			if (!area) return;

			e.preventDefault();

			var rect = area.getBoundingClientRect();

			var at = function (ev, fine) { var v = (ev.clientX - rect.left) / rect.width * 100; return Math.max(0, Math.min(100, fine ? Math.round(v * 10) / 10 : Math.round(v * 2) / 2)); };

			var row = lane ? S.moRows[+lane.getAttribute('data-row')] : (S.motion.el ? moRowOf(S.motion.el) : S.moRows[0]);

			if (!row) return;

			var el = row.el;

			var kfEl = e.target.closest('.kf');

			var spanEl = e.target.closest('.mo-span');

			if (kfEl) {

				var i = +kfEl.getAttribute('data-kf'), moved = false;

				var d0 = MO.parse(el), track = d0.k[i];

				var x0k = e.clientX;

				parentGesture(function (ev) {

					if (!moved && Math.abs(ev.clientX - x0k) < 3) return;

					moved = true;

					track.t = at(ev, ev.shiftKey);

					kfEl.style.left = track.t + '%';

					el.setAttribute('data-gsb-scroll', JSON.stringify(Object.assign({}, JSON.parse(el.getAttribute('data-gsb-scroll')), { k: d0.k.map(moClean) })));

					moAsk();

				}, function () {

					if (!moved) { moPick(el, i); return; } // a click only selects the keyframe

					moPick(el, writeMotion(el, d0, track));

				});

				return;

			}

			if (spanEl) {

				var dS = MO.parse(el), x0 = e.clientX, base = dS.k.map(function (k) { return k.t; });

				var lo = -Math.min.apply(null, base), hi = 100 - Math.max.apply(null, base);

				parentGesture(function (ev) {

					var dt = Math.max(lo, Math.min(hi, Math.round((ev.clientX - x0) / rect.width * 200) / 2));

					dS.k.forEach(function (k, j) { k.t = base[j] + dt; });

					el.setAttribute('data-gsb-scroll', JSON.stringify(Object.assign({}, JSON.parse(el.getAttribute('data-gsb-scroll')), { k: dS.k.map(moClean) })));

					moAsk();

					renderMotionLanes(row, dS);

				}, function () { if (dS.k.some(function (k, j) { return k.t !== base[j]; })) writeMotion(el, dS); renderMotion(); });

				return;

			}

			// scrub: this element's timeline follows the pointer

			if (S.motion.el !== el) { S.motion.el = el; S.motion.kf = null; S.motion.hold = false; if (el !== S.sel) select(el, { noScroll: true }); renderMotion(); }

			else if (S.motion.hold) { S.motion.hold = false; renderMotion(); }

			var dd = MO.parse(el) || row.d;

			moJumpTo(el, dd, at(e));

			parentGesture(function (ev) { moJumpTo(el, dd, at(ev)); }, function () {});

		});

		box.addEventListener('dblclick', function (e) {

			var lane = e.target.closest('.mo-lane');

			if (!lane || e.target.closest('.kf')) return;

			var row = S.moRows[+lane.getAttribute('data-row')];

			if (!row) return;

			var r = lane.getBoundingClientRect();

			moAddKf(row.el, MO.parse(row.el) || row.d, Math.max(0, Math.min(100, (e.clientX - r.left) / r.width * 100)));

		});

		box.addEventListener('keydown', function (e) {

			if (!S.motion || S.motion.kf == null || /INPUT|SELECT|TEXTAREA/.test(e.target.tagName)) return;

			if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); var b = box.querySelector('[data-mo="del-kf"]'); if (b) b.click(); }

		});

	}

	/** Moves a row's keyframe marks while its whole animation is dragged (no full re-render). */

	function renderMotionLanes(row, d) {

		var lane = $('.gsb-motion .mo-lane[data-row="' + row.i + '"]', app);

		if (!lane) return;

		$$('.kf', lane).forEach(function (b, j) { if (d.k[j]) b.style.left = d.k[j].t + '%'; });

		var sp = $('.mo-span', lane);

		if (sp && d.k.length > 1) { sp.style.left = d.k[0].t + '%'; sp.style.width = Math.max(0.6, d.k[d.k.length - 1].t - d.k[0].t) + '%'; }

	}

	/** A px offset written in another unit, for this element. */

	function moFromPx(pxv, u, axis, el) {

		var n;

		if (u === 'vw') n = pxv / (S.win.innerWidth / 100);

		else if (u === 'vh') n = pxv / (S.win.innerHeight / 100);

		else if (u === '%') n = pxv / ((axis === 'x' ? el.offsetWidth : el.offsetHeight) / 100 || 1);

		else return Math.round(pxv) + 'px';

		return (Math.round(n * 10) / 10) + u;

	}



	/** Pin a section: it holds still for `len` vh of scrolling while its contents animate. */

	function setPin(sec, len) {

		var stage = Array.prototype.find.call(sec.children, function (c) { return c.classList.contains('gsb-pin-stage'); });

		if (len) {

			if (!stage) {

				stage = el1('<div data-gsb="container" data-gsb-host class="gsb-c gsb-pin-stage"></div>', S.doc);

				Array.prototype.slice.call(sec.childNodes).forEach(function (n) { if (!(n.nodeType === 1 && (n.classList.contains('gsb-bg-video') || n.classList.contains('gsb-bg-video-wrap')))) stage.appendChild(n); });

				sec.appendChild(stage);

			}

			sec.setAttribute('data-gsb-pin', '');

			sec.style.setProperty('--gsb-pin', len + 'vh');

		} else {

			if (stage) { while (stage.firstChild) sec.insertBefore(stage.firstChild, stage); stage.remove(); }

			sec.removeAttribute('data-gsb-pin');

			sec.style.removeProperty('--gsb-pin');

		}

		S.roleCache = new WeakMap();

		commit();

		runMotion();

		renderRight();

	}



	/* =========================================================================================

	 * Wiring + boot

	 * ======================================================================================= */

	function refreshAll() { refreshTop(); renderLeft(); renderRight(); drawOverlay(); renderAskCtx(); syncChatPageAreasSoon(); }

	function wireShell() {
		// View as (owner 2026-11-30): redraw the Frontend preview as the chosen viewer.
		app.addEventListener('change', function (e) {
			var v = e.target && e.target.closest ? e.target.closest('[data-gsb-viewer]') : null;
			if (!v) return;
			S.viewer = v.value;
			var eye = v.closest('.gsb-viewer-eye');
			if (eye) { eye.classList.toggle('is-on', v.selectedIndex > 0); eye.title = 'View as: ' + v.options[v.selectedIndex].text + ' (opens the Frontend preview)'; }
			if (S.mode !== 'front') setMode('front');
			else if (FRONT) canvasPost(FRONT.name, S.dirty ? serialize() : ta.value, 'front');
		});

		app.addEventListener('click', function (e) {

			var b = e.target.closest('[data-act]');

			if (b) {

				var a = b.getAttribute('data-act'), r = b.getBoundingClientRect();

				if (a === 'toggle-left') { if (S.left) closeLeft(); else openLeft(S.leftTab === 'layers' ? 'blocks' : S.leftTab, true); }

				else if (a === 'close-left') closeLeft();

				else if (a === 'add-section') addSection();

				else if (a === 'layers') { if (S.left && S.leftTab === 'layers') closeLeft(); else openLeft('layers', true); }

				else if (a === 'undo') undo();

				else if (a === 'redo') redo();

				else if (a === 'mode-edit') setMode('edit');

				else if (a === 'mode-front') setMode('front');

				else if (a === 'palette') palette();

				else if (a === 'device') deviceMenu(r.left - 120, r.bottom + 8);

				else if (a === 'guides') { S.noGuides = !S.noGuides; try { localStorage.setItem('gsb.noGuides', S.noGuides ? '1' : ''); } catch (err) {} b.classList.toggle('is-on', !S.noGuides); b.setAttribute('aria-pressed', S.noGuides ? 'false' : 'true'); drawOverlay(); }

				else if (a === 'page') { if (app.classList.contains('is-page')) closePage(); else openPage(); }

				else if (a === 'save-draft') save(false);

				else if (a === 'publish') save(true);

				else if (a === 'more') moreMenu(r.right - 240, r.bottom + 8);

				else if (a === 'bottom') { $('.gsb-bottom', app).classList.toggle('is-open'); }

				return;

			}

			var lt = e.target.closest('[data-ltab]');

			if (lt) {

				var tab = lt.getAttribute('data-ltab');
				var bcat = lt.getAttribute('data-bcat');

				if (bcat) {
					if (S.left && S.leftTab === 'blocks' && blockSet === bcat && lt.closest('.gsb-rail')) closeLeft();
					else {
						var rs = setOf(bcat);
						blockSet = bcat;
						blockFilter = rs ? rs[1][0] : bcat;
						openLeft('blocks', true);
						renderLeft();
						refreshTop();
					}
					return;
				}

				if (S.left && S.leftTab === tab && lt.closest('.gsb-rail')) closeLeft();

				else openLeft(tab, true);

				return;

			}

			var st = e.target.closest('[data-subtab]');

			if (st) {

				var sub = st.getAttribute('data-subtab');

				if (S.leftTab === 'library') { if (window.GSB_LIB) window.GSB_LIB.subtab(sub); return; }

				if (S.leftTab === 'patterns') layoutSubTab = sub;

				else if (S.leftTab === 'blocks' && sub.indexOf('grp:') === 0) { blockFilter = sub.slice(4); libQuery = ''; }

				else if (S.leftTab === 'media') mediaSubTab = sub;

				renderLeft();

				return;

			}

			var rt = e.target.closest('[data-rtab]');

			if (rt) { S.rightTab = rt.getAttribute('data-rtab'); renderRight(); }

		});

		C.title = wpTitle();

		var tb = $('[data-act="page"]', app), pp = pagePanel();

		tb.addEventListener('mouseenter', openPage);

		tb.addEventListener('mouseleave', closePageSoon);

		pp.addEventListener('mouseenter', function () { clearTimeout(pageT); });

		pp.addEventListener('mouseleave', closePageSoon);

		pp.addEventListener('focusout', function () { setTimeout(closePageSoon, 50); });

		var plus = $('[data-act="toggle-left"]', app), left = $('.gsb-left', app);

		if (plus) {

			plus.addEventListener('mouseenter', function () { if (!S.left) openLeft(S.leftTab === 'layers' ? 'blocks' : S.leftTab); else clearTimeout(leftT); });

			plus.addEventListener('mouseleave', closeLeftSoon);

		}

		left.addEventListener('mouseenter', function () { clearTimeout(leftT); });

		left.addEventListener('mouseleave', function () { if (!DRAG.on) closeLeftSoon(); });

		

		var bar = $('.gsb-bottom-bar', app);

		bar.addEventListener('click', function (e) {

			if (e.target.closest('a')) return;

			$('.gsb-bottom', app).classList.toggle('is-open');

		});

		document.addEventListener('keydown', onKey, true);

		window.addEventListener('dragover', function (e) { if (hasFiles(e) && !e.target.closest('.media-modal, input[type=file], .gsb-metaboxes')) e.preventDefault(); });

		window.addEventListener('drop', function (e) { if (hasFiles(e) && !e.target.closest('.media-modal, input[type=file], .gsb-metaboxes')) e.preventDefault(); });

		window.addEventListener('resize', debounce(relayout, 100));

		$('.gsb-scroll', app).addEventListener('scroll', function () { syncScroll(); }, { passive: true });

		// WordPress's own leave warning compares the content field; our saves submit the form, so it never fires on them.

		window.addEventListener('beforeunload', function (e) { if (S.dirty && !S.leaving) { syncNow(); e.preventDefault(); e.returnValue = ''; } });

		form.addEventListener('submit', function () { S.leaving = true; syncNow(); rememberView(); });

		// Remember what WordPress's autosave sends, so the change check knows it was us.

		if (window.jQuery) jQuery(document).on('before-autosave', function () { syncNow(); S.autoSent = ta.value; });

	}



	/*

	 * Chat widgets, inbox launchers and notification popups don't belong on the editor: hide anything

	 * floating (position: fixed) outside the builder, except WordPress's own dialogs (media, links).

	 */

	var KEEP = '.gsb-app,.gsb-pop,.gsb-scrim,.gsb-toast,.gsb-ghost,.gsb-saving,.media-modal,.media-modal-backdrop,.media-frame,.supports-drag-drop,#wp-link-wrap,#wp-link-backdrop,.ui-dialog,.ui-widget-overlay,#TB_window,#TB_overlay,.wp-tooltip__bubble,.mce-container,.select2-container,.wp-pointer,#post-lock-dialog,.notification-dialog,.notification-dialog-background,#wp-auth-check-wrap,#wp-auth-check,#wp-auth-check-bg,.gsb-quick';

	function hideFloaters() {

		var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_ELEMENT, {

			acceptNode: function (n) {

				if (n === form || n.matches(KEEP)) return NodeFilter.FILTER_REJECT;

				return NodeFilter.FILTER_ACCEPT;

			}

		});

		var n;

		while ((n = walker.nextNode())) {

			if (/^(SCRIPT|STYLE|LINK|TEMPLATE|NOSCRIPT)$/.test(n.tagName) || n.hasAttribute('data-gsb-hidden')) continue;

			var pos = getComputedStyle(n).position;

			if (pos === 'fixed' || pos === 'sticky' || n.tagName.indexOf('-') > 0 && n.tagName !== 'WP-TOOLTIP') {

				if (n.closest(KEEP)) continue;

				n.setAttribute('data-gsb-hidden', '');

				n.style.setProperty('display', 'none', 'important');

			}

		}

	}



	function boot() {

		// WordPress prints the mount inside #poststuff (hidden); keep it in the form so moved fields still submit.

		form.appendChild(app);

		buildShell();

		adoptWordPress();

		renderMetaboxes();

		renderNotices();

		wireShell();

		wireOverlay();

		wirePage();

		wireInspector();

		wireLayers();

		wireMotion();

		S.frame = $('.gsb-frame', app);

		refreshTop();

		renderRight();

		loadCanvas(ta.value);

		poll();



		// WordPress shows the browser-backup notice a moment after load.

		setTimeout(renderNotices, 1500);

		if (!wpTitle()) setTimeout(function () { openPage(); var t = $('.gsb-title-in', app); if (t) t.focus(); }, 500);

		if (!(ta.value || '').trim()) setTimeout(function () { if (!S.sel) openLeft('patterns', true); }, 400);

		window.gsBuilder = { select: function (p) { select(fromPath(p)); }, serialize: serialize, reload: function () { loadCanvas(ta.value, true); }, state: S,
			lib: { insertHtml: insertLibraryHtml, swapHtml: tplSwapHtml, drag: libraryDrag, ic: ic, esc: esc, toast: toast, api: api, closeLeft: closeLeft, renderLeft: renderLeft, openLeft: function (tab) { openLeft(tab || 'library', true); }, select: function (el) { select(el, { force: true }); }, quickShow: function (id) { if (QUICK) quickShow(id, true); }, popover: popover, closePop: closePop, tplId: tplIdOf, kindOf: kind, nameOf: nameOf } };
		if (window.GSB_LIB && window.GSB_LIB.ready) window.GSB_LIB.ready(window.gsBuilder);

	}



	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);

	else boot();

}());

