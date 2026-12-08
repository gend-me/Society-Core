/* =============================================================================
 * GenD Society — Personal calendar tools (layered on member-calendar.js)
 *
 *   • Event editor: create / edit / delete, all-day, repeat (daily · weekly on chosen days · monthly by date or
 *     nth weekday · yearly; ends never / on a date / after N), reminders, attendees (members + e-mail), location,
 *     video link, colour, "show as busy"
 *   • Recurring edits: this event · this and following · all events
 *   • RSVP for events you are invited to
 *   • Drag to move + drag the bottom edge to resize (week / day) and drag between days (month), with Undo
 *   • Agenda view, search, keyboard shortcuts
 *   • Share & sync: subscribe feed (Google / Outlook / Apple), booking-page link, .ics import
 *
 * Registers window.gsCalendarPro; member-calendar.js calls its hooks (every call is optional there).
 * ========================================================================== */
(function () {
	'use strict';

	var CFG = window.gsCalProData || {};
	var REST = String(CFG.restUrl || (window.wpApiSettings && window.wpApiSettings.root ? window.wpApiSettings.root + 'gs/v1/' : '/wp-json/gs/v1/')).replace(/\/?$/, '/');
	var NONCE = CFG.nonce || (window.wpApiSettings && window.wpApiSettings.nonce) || '';
	var DAY = 86400000;
	var COLORS = ['#f59e0b', '#ef4444', '#ec4899', '#b608c9', '#6366f1', '#3b82f6', '#06b6d4', '#10b981', '#84cc16', '#64748b'];
	var REMINDERS = [[0, 'At time'], [5, '5 min'], [10, '10 min'], [30, '30 min'], [60, '1 hour'], [1440, '1 day'], [10080, '1 week']];
	var DOW = [['SU', 'S', 'Sun'], ['MO', 'M', 'Mon'], ['TU', 'T', 'Tue'], ['WE', 'W', 'Wed'], ['TH', 'T', 'Thu'], ['FR', 'F', 'Fri'], ['SA', 'S', 'Sat']];
	var cal = null;       // the live Calendar instance
	var lastDrag = 0;     // timestamp of the last finished drag (suppresses the click that follows it)

	/* --------------------------------------------------------------- utils */
	function h(tag, attrs, kids) {
		var el = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			var v = attrs[k];
			if (v == null || v === false) { return; }
			if (k === 'class') { el.className = v; }
			else if (k === 'text') { el.textContent = v; }
			else if (k.slice(0, 2) === 'on') { el.addEventListener(k.slice(2), v); }
			else if (k === 'style') { el.style.cssText = v; }
			else { el.setAttribute(k, v === true ? '' : v); }
		});
		(kids || []).forEach(function (c) { if (c != null) { el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
		return el;
	}
	function pad(n) { return String(n).padStart(2, '0'); }

	function api(method, path, body) {
		var opts = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': NONCE } };
		if (body !== undefined) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
		return fetch(REST + path.replace(/^\//, ''), opts).then(function (r) {
			return r.json().catch(function () { return null; }).then(function (d) {
				if (!r.ok) { throw new Error((d && d.message) || ('Request failed (' + r.status + ')')); }
				return d;
			});
		});
	}

	function tzOffsetMs(tz, utcMs) {
		var p = {};
		new Intl.DateTimeFormat('en-US', { timeZone: tz, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' })
			.formatToParts(new Date(utcMs)).forEach(function (x) { p[x.type] = x.value; });
		return Date.UTC(+p.year, +p.month - 1, +p.day, +p.hour % 24, +p.minute, +p.second) - Math.floor(utcMs / 1000) * 1000;
	}
	/** Wall-clock time in `tz` → UTC ms. */
	function zonedToUtcMs(y, mo, d, hh, mi, tz) {
		var guess = Date.UTC(y, mo - 1, d, hh, mi);
		var off = tzOffsetMs(tz, guess), res = guess - off, off2 = tzOffsetMs(tz, res);
		if (off2 !== off) { res = guess - off2; }
		return res;
	}
	/** UTC ISO → {date:'YYYY-MM-DD', time:'HH:MM'} as seen in `tz`. */
	function toInputs(iso, tz, allDay) {
		var ms = new Date(iso).getTime();
		if (allDay) { var u = new Date(ms); return { date: u.getUTCFullYear() + '-' + pad(u.getUTCMonth() + 1) + '-' + pad(u.getUTCDate()), time: '00:00' }; }
		var p = {};
		new Intl.DateTimeFormat('en-US', { timeZone: tz, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' })
			.formatToParts(new Date(ms)).forEach(function (x) { p[x.type] = x.value; });
		return { date: p.year + '-' + p.month + '-' + p.day, time: pad(+p.hour % 24) + ':' + p.minute };
	}
	function fromInputs(date, time, tz, allDay) {
		var d = (date || '').split('-').map(Number);
		if (d.length < 3 || !d[0]) { return null; }
		if (allDay) { return new Date(Date.UTC(d[0], d[1] - 1, d[2])).toISOString().replace('.000', ''); }
		var t = (time || '00:00').split(':').map(Number);
		return new Date(zonedToUtcMs(d[0], d[1], d[2], t[0] || 0, t[1] || 0, tz)).toISOString().replace('.000', '');
	}
	function dayKey(ms, tz) { var i = toInputs(new Date(ms).toISOString(), tz); return i.date; }
	function fmtTz(tz, opts, ms) { return new Intl.DateTimeFormat(undefined, Object.assign({ timeZone: tz }, opts)).format(new Date(ms)); }
	function nth(n) { return ['th', 'st', 'nd', 'rd'][(n % 100 > 10 && n % 100 < 14) ? 0 : (n % 10 < 4 ? n % 10 : 0)]; }

	function toast(msg, actionLabel, onAction) {
		var host = document.getElementById('gs-pro-toasts');
		if (!host) { host = h('div', { id: 'gs-pro-toasts', 'aria-live': 'polite' }); document.body.appendChild(host); }
		var t = h('div', { class: 'gs-pro-toast' }, [h('span', { text: msg })]);
		if (actionLabel) { t.appendChild(h('button', { type: 'button', class: 'gs-pro-toast__act', text: actionLabel, onclick: function () { t.remove(); onAction && onAction(); } })); }
		host.appendChild(t);
		setTimeout(function () { t.classList.add('is-out'); setTimeout(function () { t.remove(); }, 300); }, actionLabel ? 8000 : 3500);
	}

	function modal(title, body, opts) {
		opts = opts || {};
		var prevFocus = document.activeElement;
		var overlay = h('div', { class: 'gs-pro-overlay', role: 'dialog', 'aria-modal': 'true', 'aria-label': title });
		var box = h('div', { class: 'gs-pro-modal' + (opts.wide ? ' is-wide' : '') + (opts.small ? ' is-small' : '') });
		var head = h('div', { class: 'gs-pro-modal__head' }, [h('h3', { text: title }), h('button', { type: 'button', class: 'gs-pro-x', 'aria-label': 'Close', text: '×', onclick: close })]);
		box.appendChild(head); box.appendChild(body);
		overlay.appendChild(box);
		function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } }
		function close() { document.removeEventListener('keydown', onKey, true); overlay.remove(); document.body.classList.remove('gs-pro-modal-open'); if (prevFocus && prevFocus.focus) { try { prevFocus.focus(); } catch (e) {} } opts.onClose && opts.onClose(); }
		overlay.addEventListener('mousedown', function (e) { if (e.target === overlay) { close(); } });
		document.addEventListener('keydown', onKey, true);
		document.body.appendChild(overlay);
		document.body.classList.add('gs-pro-modal-open');
		var first = box.querySelector('input,textarea,button.gs-pro-primary'); if (first && !opts.noFocus) { setTimeout(function () { try { first.focus({ preventScroll: true }); } catch (e) { first.focus(); } }, 30); }
		return { close: close, el: overlay, box: box };
	}

	/** Small choice dialog: resolves to the chosen scope or null. */
	function askScope(verb) {
		return new Promise(function (resolve) {
			var val = 'this';
			var rows = [['this', 'This event'], ['following', 'This and following events'], ['all', 'All events in the series']].map(function (o) {
				var id = 'gs-scope-' + o[0];
				var inp = h('input', { type: 'radio', name: 'gs-scope', id: id, value: o[0], onchange: function () { val = o[0]; } });
				if (o[0] === 'this') { inp.checked = true; }
				return h('label', { class: 'gs-pro-radio', for: id }, [inp, h('span', { text: o[1] })]);
			});
			var m;
			var body = h('div', { class: 'gs-pro-modal__body' }, [
				h('p', { class: 'gs-pro-muted', text: verb + ' a repeating event — which ones?' }),
				h('div', { class: 'gs-pro-radios' }, rows),
				h('div', { class: 'gs-pro-actions' }, [
					h('button', { type: 'button', class: 'gs-pro-btn', text: 'Cancel', onclick: function () { m.close(); resolve(null); } }),
					h('button', { type: 'button', class: 'gs-pro-btn gs-pro-primary', text: 'OK', onclick: function () { m.close(); resolve(val); } })
				])
			]);
			m = modal(verb + ' repeating event', body, { small: true, onClose: function () { resolve(null); } });
		});
	}

	/* ---------------------------------------------------------- the editor */
	function rruleText(r, startDow) {
		if (!r) { return ''; }
		var n = r.interval || 1, unit = { daily: 'day', weekly: 'week', monthly: 'month', yearly: 'year' }[r.freq];
		var t = n > 1 ? 'Every ' + n + ' ' + unit + 's' : 'Every ' + unit;
		if (r.freq === 'weekly' && r.byday && r.byday.length) { t += ' on ' + r.byday.map(function (c) { return (DOW.filter(function (d) { return d[0] === c; })[0] || [0, 0, c])[2]; }).join(', '); }
		if (r.until) { t += ' until ' + new Date(r.until).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }); }
		if (r.count) { t += ', ' + r.count + ' times'; }
		return t;
	}

	function openEditor(c, init) {
		var tz = c.tz;
		var st = Object.assign({
			event_id: 0, occurrence: '', recurring: false, title: '', all_day: false, startDate: '', startTime: '09:00', endDate: '', endTime: '10:00',
			location: '', video_url: '', description: '', color: COLORS[0], visibility: 'default', rrule: null, reminders: [10], attendees: []
		}, init || {});
		var isEdit = !!st.event_id;
		var m;
		var f = {}; // field refs

		function lab(text, node, cls) { return h('label', { class: 'gs-pro-field ' + (cls || '') }, [h('span', { class: 'gs-pro-lbl', text: text }), node]); }
		function inp(type, val, extra) { var e = h('input', Object.assign({ type: type, class: 'gs-pro-in' }, extra || {})); if (val != null) { e.value = val; } return e; }

		f.title = inp('text', st.title, { placeholder: 'Add a title', maxlength: 190, class: 'gs-pro-in gs-pro-title' });
		f.allDay = h('input', { type: 'checkbox', class: 'gs-pro-sw' }); f.allDay.checked = !!st.all_day;
		f.sd = inp('date', st.startDate); f.st = inp('time', st.startTime); f.ed = inp('date', st.endDate); f.et = inp('time', st.endTime);
		f.loc = inp('text', st.location, { placeholder: 'Add a place or address', maxlength: 255 });
		f.video = inp('url', st.video_url, { placeholder: 'https:// video-call link (Meet, Zoom, Teams…)' });
		f.desc = h('textarea', { class: 'gs-pro-in', rows: 3, placeholder: 'Notes, agenda, links…', maxlength: 5000 }); f.desc.value = st.description;
		f.busy = h('input', { type: 'checkbox', class: 'gs-pro-sw' }); f.busy.checked = st.visibility === 'private';

		function syncAllDay() {
			var a = f.allDay.checked;
			f.st.style.display = f.et.style.display = a ? 'none' : '';
			remBox.style.display = a ? 'none' : '';
		}

		// colour swatches
		var colorRow = h('div', { class: 'gs-pro-colors', role: 'radiogroup', 'aria-label': 'Colour' }, COLORS.map(function (col) {
			var b = h('button', { type: 'button', class: 'gs-pro-color' + (col === st.color ? ' is-on' : ''), style: 'background:' + col, 'aria-label': col, role: 'radio', 'aria-checked': col === st.color ? 'true' : 'false',
				onclick: function () { st.color = col; Array.prototype.forEach.call(colorRow.children, function (x) { x.classList.toggle('is-on', x === b); x.setAttribute('aria-checked', x === b ? 'true' : 'false'); }); } });
			return b;
		}));

		// reminders
		var remBox = h('div', { class: 'gs-pro-chips' });
		REMINDERS.forEach(function (r) {
			var b = h('button', { type: 'button', class: 'gs-pro-chip' + (st.reminders.indexOf(r[0]) >= 0 ? ' is-on' : ''), text: r[1], 'aria-pressed': st.reminders.indexOf(r[0]) >= 0 ? 'true' : 'false',
				onclick: function () { var i = st.reminders.indexOf(r[0]); if (i >= 0) { st.reminders.splice(i, 1); } else { st.reminders.push(r[0]); } b.classList.toggle('is-on', i < 0); b.setAttribute('aria-pressed', i < 0 ? 'true' : 'false'); } });
			remBox.appendChild(b);
		});

		// repeat
		var rep = st.rrule || { freq: '' };
		f.freq = h('select', { class: 'gs-pro-in' }, [['', 'Does not repeat'], ['daily', 'Every day'], ['weekly', 'Every week'], ['monthly', 'Every month'], ['yearly', 'Every year']].map(function (o) { var op = h('option', { value: o[0], text: o[1] }); if (o[0] === (rep.freq || '')) { op.selected = true; } return op; }));
		f.interval = inp('number', rep.interval || 1, { min: 1, max: 99, class: 'gs-pro-in gs-pro-num' });
		f.unit = h('span', { class: 'gs-pro-muted' });
		var dowRow = h('div', { class: 'gs-pro-chips gs-pro-dow' });
		var byday = (rep.byday || []).slice();
		DOW.forEach(function (d) {
			var b = h('button', { type: 'button', class: 'gs-pro-chip gs-pro-chip--round' + (byday.indexOf(d[0]) >= 0 ? ' is-on' : ''), text: d[1], title: d[2], 'aria-pressed': byday.indexOf(d[0]) >= 0 ? 'true' : 'false',
				onclick: function () { var i = byday.indexOf(d[0]); if (i >= 0) { byday.splice(i, 1); } else { byday.push(d[0]); } b.classList.toggle('is-on', i < 0); b.setAttribute('aria-pressed', i < 0 ? 'true' : 'false'); } });
			dowRow.appendChild(b);
		});
		f.mode = h('select', { class: 'gs-pro-in' }); // monthly: by date / nth weekday
		f.endKind = h('select', { class: 'gs-pro-in' }, [['never', 'Never ends'], ['until', 'Ends on a date'], ['count', 'Ends after…']].map(function (o) { return h('option', { value: o[0], text: o[1] }); }));
		f.until = inp('date', rep.until ? toInputs(rep.until, tz).date : ''); f.count = inp('number', rep.count || 10, { min: 1, max: 1000, class: 'gs-pro-in gs-pro-num' });
		if (rep.until) { f.endKind.value = 'until'; } else if (rep.count) { f.endKind.value = 'count'; }
		var repBox = h('div', { class: 'gs-pro-repeat' }, [
			h('div', { class: 'gs-pro-row gs-pro-row--wrap' }, [h('span', { class: 'gs-pro-muted', text: 'Every' }), f.interval, f.unit]),
			dowRow,
			h('div', { class: 'gs-pro-row' }, [f.mode]),
			h('div', { class: 'gs-pro-row gs-pro-row--wrap' }, [f.endKind, f.until, f.count, h('span', { class: 'gs-pro-muted gs-pro-count-lbl', text: 'times' })])
		]);
		function startParts() { var d = (f.sd.value || '').split('-').map(Number); return { y: d[0], m: d[1], d: d[2] }; }
		function syncRepeat() {
			var fr = f.freq.value; repBox.style.display = fr ? '' : 'none';
			f.unit.textContent = { daily: 'day(s)', weekly: 'week(s)', monthly: 'month(s)', yearly: 'year(s)' }[fr] || '';
			dowRow.style.display = fr === 'weekly' ? '' : 'none';
			f.mode.style.display = fr === 'monthly' ? '' : 'none';
			var sp = startParts();
			if (fr === 'monthly' && sp.y) {
				var dt = new Date(Date.UTC(sp.y, sp.m - 1, sp.d)), n = Math.ceil(sp.d / 7), wd = DOW[dt.getUTCDay()][2];
				var cur = f.mode.value || (rep.mode || 'date');
				f.mode.textContent = '';
				[['date', 'On day ' + sp.d], ['nth_weekday', 'On the ' + n + nth(n) + ' ' + wd]].forEach(function (o) { var op = h('option', { value: o[0], text: o[1] }); if (o[0] === cur) { op.selected = true; } f.mode.appendChild(op); });
			}
			if (fr === 'weekly' && !byday.length && sp.y) { var code = DOW[new Date(Date.UTC(sp.y, sp.m - 1, sp.d)).getUTCDay()][0]; byday.push(code); Array.prototype.forEach.call(dowRow.children, function (b, i) { var on = DOW[i][0] === code; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); }); }
			f.until.style.display = f.endKind.value === 'until' ? '' : 'none';
			f.count.style.display = f.endKind.value === 'count' ? '' : 'none';
			repBox.querySelector('.gs-pro-count-lbl').style.display = f.endKind.value === 'count' ? '' : 'none';
		}
		[f.freq, f.endKind, f.sd, f.mode].forEach(function (e) { e.addEventListener('change', syncRepeat); });
		f.allDay.addEventListener('change', syncAllDay);
		// keep the end after the start when the start moves
		var lastStartMs = null;
		function msOf(d, t) { var iso = fromInputs(d, t, tz, f.allDay.checked); return iso ? new Date(iso).getTime() : null; }
		function startChanged() {
			var s = msOf(f.sd.value, f.st.value), e = msOf(f.ed.value, f.et.value);
			if (lastStartMs && s && e && e >= lastStartMs) { var ne = toInputs(new Date(s + (e - lastStartMs)).toISOString(), tz, f.allDay.checked); f.ed.value = ne.date; f.et.value = ne.time; }
			lastStartMs = s;
		}
		f.sd.addEventListener('change', startChanged); f.st.addEventListener('change', startChanged);
		lastStartMs = msOf(st.startDate, st.startTime);

		// attendees
		var attList = st.attendees.map(function (a) { return Object.assign({}, a); });
		var attChips = h('div', { class: 'gs-pro-att' });
		function drawAtt() {
			if (typeof saveBtn !== 'undefined' && saveBtn) { saveBtn.textContent = isEdit ? 'Save' : (attList.length ? 'Create & send ' + attList.length + ' invite' + (attList.length === 1 ? '' : 's') : 'Create event'); }
			attChips.textContent = '';
			attList.forEach(function (a, i) {
				var dot = h('i', { class: 'gs-pro-dot gs-pro-dot--' + (a.status || 'needs_action'), title: (a.status || 'pending').replace('_', ' ') });
				attChips.appendChild(h('span', { class: 'gs-pro-att__chip' }, [dot, h('span', { text: a.name || a.email }), h('button', { type: 'button', 'aria-label': 'Remove', text: '×', onclick: function () { attList.splice(i, 1); drawAtt(); } })]));
			});
		}
		f.att = inp('text', '', { placeholder: 'Invite people — type a name or an e-mail address, then press Enter', autocomplete: 'off' });
		var sugg = h('div', { class: 'gs-pro-sugg', hidden: true });
		var sTimer = null;
		function addAtt(a) { if (!attList.some(function (x) { return (a.user_id && x.user_id === a.user_id) || (a.email && x.email === a.email); })) { attList.push(a); drawAtt(); } f.att.value = ''; sugg.hidden = true; }
		function tryEmail() { var v = f.att.value.trim().replace(/[,;]$/, ''); if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) { addAtt({ email: v.toLowerCase(), name: '' }); return true; } return false; }
		f.att.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ',') { if (tryEmail()) { e.preventDefault(); } else if (e.key === 'Enter') { e.preventDefault(); var first = sugg.querySelector('button'); if (first) { first.click(); } } } });
		f.att.addEventListener('blur', function () { setTimeout(function () { tryEmail(); sugg.hidden = true; }, 150); });
		f.att.addEventListener('input', function () {
			clearTimeout(sTimer); var q = f.att.value.trim();
			if (q.length < 2 || q.indexOf('@') >= 0) { sugg.hidden = true; return; }
			sTimer = setTimeout(function () {
				api('GET', 'calendar/members/search?q=' + encodeURIComponent(q)).then(function (list) {
					list = Array.isArray(list) ? list : (list && list.items) || [];
					sugg.textContent = '';
					list.slice(0, 6).forEach(function (u) {
						sugg.appendChild(h('button', { type: 'button', class: 'gs-pro-sugg__row', onmousedown: function (e) { e.preventDefault(); addAtt({ user_id: +u.id, name: u.name, email: '' }); } },
							[u.avatar_url ? h('img', { src: u.avatar_url, alt: '', width: 24, height: 24 }) : null, h('span', { text: u.name })]));
					});
					sugg.hidden = !list.length;
				}).catch(function () { sugg.hidden = true; });
			}, 220);
		});
		drawAtt();

		var err = h('div', { class: 'gs-pro-err', role: 'alert', hidden: true });
		var saveBtn = h('button', { type: 'button', class: 'gs-pro-btn gs-pro-primary', text: isEdit ? 'Save' : 'Create event' });
		drawAtt();

		function collect() {
			var title = f.title.value.trim(); if (!title) { return { error: 'Please give the event a title.' }; }
			var all = f.allDay.checked;
			var s = fromInputs(f.sd.value, f.st.value, tz, all), e = fromInputs(f.ed.value || f.sd.value, all ? '00:00' : (f.ed.value ? f.et.value : f.et.value), tz, all);
			if (!s) { return { error: 'Please choose a start date.' }; }
			if (!all && new Date(e).getTime() <= new Date(s).getTime()) { return { error: 'The event must end after it starts.' }; }
			if (all && new Date(e).getTime() < new Date(s).getTime()) { return { error: 'The end date is before the start date.' }; }
			var p = { title: title, start: s, end: e, all_day: all, tz: tz, location: f.loc.value.trim(), video_url: f.video.value.trim(), description: f.desc.value.trim(), color: st.color,
				visibility: f.busy.checked ? 'private' : 'default', reminders: all ? [] : st.reminders.slice().sort(function (a, b) { return b - a; }),
				attendees: attList.map(function (a) { return a.user_id ? { user_id: a.user_id, name: a.name } : { email: a.email, name: a.name }; }) };
			var fr = f.freq.value;
			if (fr) {
				var r = { freq: fr, interval: Math.max(1, parseInt(f.interval.value, 10) || 1) };
				if (fr === 'weekly') { r.byday = byday.slice(); }
				if (fr === 'monthly') { r.mode = f.mode.value || 'date'; }
				if (f.endKind.value === 'until' && f.until.value) { r.until = fromInputs(f.until.value, '23:59', tz, false); }
				else if (f.endKind.value === 'count') { r.count = Math.max(1, parseInt(f.count.value, 10) || 1); }
				p.rrule = r;
			} else { p.rrule = null; }
			return { payload: p };
		}

		saveBtn.addEventListener('click', function () {
			// An address typed in the guest box but not yet confirmed (Enter / comma / picking a suggestion) must not be silently dropped.
			var pending = f.att.value.trim();
			if (pending) {
				if (!tryEmail()) { err.textContent = '“' + pending + '” is not a guest yet — type a full e-mail address and press Enter, or pick someone from the list.'; err.hidden = false; f.att.focus(); return; }
			}
			var res = collect();
			if (res.error) { err.textContent = res.error; err.hidden = false; return; }
			err.hidden = true;
			var go = function (scope) {
				var p = res.payload;
				if (isEdit && st.recurring) { p.scope = scope; p.occurrence = st.occurrence; }
				saveBtn.disabled = true; saveBtn.textContent = 'Saving…';
				(isEdit ? api('POST', 'calendar/event/' + st.event_id, p) : api('POST', 'calendar/event', p)).then(function () {
					m.close(); c.refresh(); toast(isEdit ? 'Event updated' : 'Event created' + (attList.length ? ' — invitations sent' : ''));
				}).catch(function (e) { err.textContent = e.message; err.hidden = false; saveBtn.disabled = false; drawAtt(); });
			};
			if (isEdit && st.recurring) { askScope('Edit').then(function (sc) { if (sc) { go(sc); } }); } else { go('all'); }
		});

		var actions = [h('button', { type: 'button', class: 'gs-pro-btn', text: 'Cancel', onclick: function () { m.close(); } })];
		if (isEdit) {
			actions.unshift(h('button', { type: 'button', class: 'gs-pro-btn gs-pro-danger', text: 'Delete', onclick: function () { m.close(); deleteEvent(c, { event_id: st.event_id, occurrence: st.occurrence, recurring: st.recurring, title: st.title, attendees: attList }); } }));
		}
		actions.push(saveBtn);

		var body = h('div', { class: 'gs-pro-modal__body' }, [
			f.title,
			h('div', { class: 'gs-pro-when' }, [
				h('div', { class: 'gs-pro-row gs-pro-row--wrap' }, [f.sd, f.st, h('span', { class: 'gs-pro-muted', text: 'to' }), f.et, f.ed]),
				h('label', { class: 'gs-pro-switch' }, [f.allDay, h('span', { text: 'All day' })]),
				h('div', { class: 'gs-pro-tznote', text: 'Times in ' + tz.replace('_', ' ') })
			]),
			lab('Repeat', h('div', {}, [f.freq, repBox])),
			lab('Guests', h('div', { class: 'gs-pro-attwrap' }, [f.att, sugg, attChips]), 'gs-pro-field--guests'),
			lab('Location', f.loc),
			lab('Video call', f.video),
			lab('Description', f.desc),
			lab('Reminders', remBox),
			lab('Colour', colorRow),
			h('label', { class: 'gs-pro-switch' }, [f.busy, h('span', { text: 'Show only as “Busy” to people I share my calendar with' })]),
			isEdit ? null : h('p', { class: 'gs-pro-muted gs-pro-meetlink' }, [
				'Want to book time with a specific person using your availability? ',
				h('button', { type: 'button', class: 'gs-pro-link', text: 'Schedule a meeting instead →', onclick: function () { m.close(); document.dispatchEvent(new CustomEvent('gs:schedule-open', { detail: { start: st.startDate + 'T' + st.startTime } })); } })
			]),
			err,
			h('div', { class: 'gs-pro-actions' }, actions)
		]);
		m = modal(isEdit ? 'Edit event' : 'New event', body, { wide: true });
		syncAllDay(); syncRepeat();
	}

	/** New event pre-filled from a 'YYYY-MM-DDTHH:MM' wall-clock start in the member's timezone. */
	function newEvent(c, localStart, allDay) {
		var now = new Date();
		var d = localStart || (dayKey(now.getTime(), c.tz) + 'T' + pad(Math.min(23, Number(toInputs(now.toISOString(), c.tz).time.slice(0, 2)) + 1)) + ':00');
		var date = d.slice(0, 10), t = d.slice(11, 16) || '09:00';
		var hh = parseInt(t.slice(0, 2), 10), mm = t.slice(3, 5);
		var endIso = fromInputs(date, t, c.tz, false);
		var e = toInputs(new Date(new Date(endIso).getTime() + 3600000).toISOString(), c.tz);
		openEditor(c, allDay ? { startDate: date, startTime: t, endDate: date, endTime: e.time, all_day: true } : { startDate: date, startTime: t, endDate: e.date, endTime: e.time });
	}

	function editEvent(c, ev) {
		api('GET', 'calendar/event/' + ev.event_id + '?occurrence=' + encodeURIComponent(ev.occurrence || '')).then(function (d) {
			var s = toInputs(d.start, c.tz, d.all_day), e = toInputs(d.end, c.tz, d.all_day);
			openEditor(c, {
				event_id: d.event_id, occurrence: ev.occurrence || d.start, recurring: !!(d.rrule || d.parent_id || ev.recurring), title: d.title, all_day: d.all_day,
				startDate: s.date, startTime: s.time, endDate: e.date, endTime: e.time, location: d.location, video_url: d.video_url, description: d.description,
				color: d.color || COLORS[0], visibility: d.visibility, rrule: d.rrule, reminders: d.reminders || [], attendees: d.attendees || []
			});
		}).catch(function (e) { toast(e.message); });
	}

	function deleteEvent(c, ev) {
		var go = function (scope) {
			api('DELETE', 'calendar/event/' + ev.event_id + '?scope=' + scope + '&occurrence=' + encodeURIComponent(ev.occurrence || '')).then(function () {
				c.refresh(); toast('Event deleted' + ((ev.attendees || []).length && scope === 'all' ? ' — guests notified' : ''));
			}).catch(function (e) { toast(e.message); });
		};
		if (ev.recurring) { askScope('Delete').then(function (sc) { if (sc) { go(sc); } }); return; }
		var m;
		m = modal('Delete event?', h('div', { class: 'gs-pro-modal__body' }, [
			h('p', { text: '“' + ev.title + '” will be removed' + ((ev.attendees || []).length ? ' and your guests will get a cancellation e-mail.' : '.') }),
			h('div', { class: 'gs-pro-actions' }, [h('button', { type: 'button', class: 'gs-pro-btn', text: 'Keep it', onclick: function () { m.close(); } }), h('button', { type: 'button', class: 'gs-pro-btn gs-pro-danger gs-pro-primary', text: 'Delete', onclick: function () { m.close(); go('all'); } })])
		]), { small: true });
	}

	/* ----------------------------------------------------- popover extras */
	function decoratePopover(pop, ev, c) {
		var isNative = ev.source === 'events' || ev.source === 'ev';
		var isMeeting = ev.source === 'meetings' || ev.source === 'mtg';
		var extra = h('div', { class: 'gs-pro-pop' });
		if (isNative) {
			if (ev.recurring && ev.rrule) { extra.appendChild(h('div', { class: 'gs-pro-pop__row', text: '↻ ' + rruleText(ev.rrule) })); }
			else if (ev.recurring) { extra.appendChild(h('div', { class: 'gs-pro-pop__row', text: '↻ Repeats' })); }
			if (ev.location) { extra.appendChild(h('div', { class: 'gs-pro-pop__row', text: '📍 ' + ev.location })); }
			if (ev.video_url) { extra.appendChild(h('a', { class: 'gs-pro-pop__join', href: ev.video_url, target: '_blank', rel: 'noopener noreferrer', text: '🎥 Join video call' })); }
			if (ev.description) { extra.appendChild(h('div', { class: 'gs-pro-pop__desc', text: ev.description.length > 220 ? ev.description.slice(0, 220) + '…' : ev.description })); }
			if (ev.attendees && ev.attendees.length) {
				var al = h('div', { class: 'gs-pro-pop__att' });
				ev.attendees.forEach(function (a) { al.appendChild(h('div', { class: 'gs-pro-pop__arow' }, [h('i', { class: 'gs-pro-dot gs-pro-dot--' + a.status }), h('span', { text: a.name || a.email })])); });
				extra.appendChild(al);
			}
			if (!ev.is_owner && ev.event_id) {
				var mine = ev.my_status || 'needs_action';
				var rs = h('div', { class: 'gs-pro-rsvp' }, [h('span', { class: 'gs-pro-muted', text: 'Going?' })]);
				[['accepted', 'Yes'], ['tentative', 'Maybe'], ['declined', 'No']].forEach(function (o) {
					rs.appendChild(h('button', { type: 'button', class: 'gs-pro-chip' + (mine === o[0] ? ' is-on' : ''), text: o[1], onclick: function () {
						api('POST', 'calendar/event/' + ev.event_id + '/rsvp', { status: o[0] }).then(function () { c.closePopover(); c.refresh(); toast('Response saved'); }).catch(function (e) { toast(e.message); });
					} }));
				});
				extra.appendChild(rs);
			}
			if (ev.can_edit) {
				extra.appendChild(h('div', { class: 'gs-pro-pop__btns' }, [
					h('button', { type: 'button', class: 'gs-pro-btn gs-pro-btn--sm gs-pro-primary', text: 'Edit', onclick: function () { c.closePopover(); editEvent(c, ev); } }),
					h('button', { type: 'button', class: 'gs-pro-btn gs-pro-btn--sm gs-pro-danger', text: 'Delete', onclick: function () { c.closePopover(); deleteEvent(c, ev); } })
				]));
			}
		} else if (isMeeting && ev.meeting_id) {
			extra.appendChild(h('div', { class: 'gs-pro-pop__btns' }, [h('button', { type: 'button', class: 'gs-pro-btn gs-pro-btn--sm gs-pro-danger', text: 'Cancel meeting', onclick: function () {
				if (!window.confirm('Cancel this meeting? The other person will be notified.')) { return; }
				api('POST', 'calendar/meetings/' + ev.meeting_id + '/cancel', {}).then(function () { c.closePopover(); c.refresh(); toast('Meeting cancelled'); }).catch(function (e) { toast(e.message); });
			} })]));
		}
		if (extra.children.length) { pop.appendChild(extra); }
	}

	/* ---------------------------------------------------------- chips etc. */
	function decorateChip(chip, ev) {
		if (ev.source !== 'events' && ev.source !== 'ev') { return; }
		if (ev.recurring) { chip.classList.add('gs-pro-recurring'); }
		if (ev.my_status === 'needs_action' && !ev.is_owner) { chip.classList.add('gs-pro-invited'); }
		if (ev.my_status === 'declined') { chip.classList.add('is-cancelled'); }
		if (ev.can_edit && !ev.all_day) { chip.appendChild(h('span', { class: 'gs-pro-resize', 'aria-hidden': 'true' })); }
	}

	/* ------------------------------------------------------------- toolbar */
	function decorateToolbar(bar, c) {
		var q = h('input', { type: 'search', class: 'gs-pro-search', placeholder: 'Search events…', 'aria-label': 'Search events', autocomplete: 'off' });
		var res = h('div', { class: 'gs-pro-results', hidden: true });
		var timer = null;
		// The toolbar is rebuilt whenever the calendar repaints (e.g. fresh events arrive) — keep what was typed.
		q.value = c._proQ || '';
		q.addEventListener('focus', function () { c._proQFocus = true; });
		q.addEventListener('blur', function () { setTimeout(function () { if (q.isConnected) { c._proQFocus = false; } }, 0); });
		function runSearch() {
			clearTimeout(timer); var v = q.value.trim(); c._proQ = q.value;
			if (v.length < 2) { res.hidden = true; return; }
			timer = setTimeout(function () {
				api('GET', 'calendar/search?q=' + encodeURIComponent(v)).then(function (d) {
					res.textContent = '';
					var items = (d && d.items) || [];
					if (!items.length) { res.appendChild(h('div', { class: 'gs-pro-results__none', text: 'No matching events' })); }
					items.forEach(function (it) {
						var when = it.all_day ? fmtTz(c.tz, { dateStyle: 'medium' }, new Date(it.start).getTime()) : fmtTz(c.tz, { dateStyle: 'medium', timeStyle: 'short' }, new Date(it.start).getTime());
						res.appendChild(h('button', { type: 'button', class: 'gs-pro-results__row', onclick: function () { res.hidden = true; q.value = ''; c._proQ = ''; c._proQFocus = false; jumpTo(c, it); } }, [h('b', { text: it.title }), h('span', { text: when + (it.location ? ' · ' + it.location : '') })]));
					});
					res.hidden = false;
				}).catch(function () { res.hidden = true; });
			}, 250);
		}
		q.addEventListener('input', function () { c._proQFocus = true; runSearch(); });
		q.addEventListener('keydown', function (e) { if (e.key === 'Escape') { res.hidden = true; c._proQ = ''; q.value = ''; c._proQFocus = false; q.blur(); } });
		document.addEventListener('click', function (e) { if (!bar.contains(e.target)) { res.hidden = true; } }, true);
		var tools = h('div', { class: 'gs-pro-tools' }, [
			h('div', { class: 'gs-pro-searchwrap' }, [h('span', { class: 'gs-pro-searchico', 'aria-hidden': 'true', text: '⌕' }), q, res]),
			h('button', { type: 'button', class: 'gs-cal-btn gs-pro-new', text: '＋ New event', onclick: function () { newEvent(c); } }),
			h('button', { type: 'button', class: 'gs-cal-btn', text: '🔗 Share & sync', onclick: function () { openShare(c); } })
		]);
		bar.appendChild(tools);
		if (c._proQ && c._proQ.trim().length >= 2) { runSearch(); }
		if (c._proQFocus) { setTimeout(function () { if (q.isConnected) { q.focus(); try { q.setSelectionRange(q.value.length, q.value.length); } catch (e) {} } }, 0); }
	}

	function jumpTo(c, it) {
		c.state.cursor = new Date(it.start);
		c.state.view = 'day';
		c.render(); c.ensureEvents(true);
		setTimeout(function () {
			var want = String(it.id).split('~')[0];
			var chip = Array.prototype.filter.call(c.root.querySelectorAll('.gs-cal-chip'), function (x) { return String(x.getAttribute('data-event-id')).indexOf(want) === 0; })[0];
			if (chip) { chip.click(); }
		}, 700);
	}

	/* ---------------------------------------------------------------- agenda */
	function agenda() {
		var c = this, tz = c.tz;
		var wrap = h('div', { class: 'gs-pro-agenda' });
		var cur = c.state.cursor;
		var startKey = dayKey(new Date(cur.getFullYear(), cur.getMonth(), cur.getDate(), 12).getTime(), tz);
		var sp = startKey.split('-').map(Number);
		var from = zonedToUtcMs(sp[0], sp[1], sp[2], 0, 0, tz), to = from + 28 * DAY;
		var evs = c.visibleEvents().filter(function (e) { var s = new Date(e.start).getTime(), en = e.end ? new Date(e.end).getTime() : s; return s < to && Math.max(en, s + 1) > from; })
			.sort(function (a, b) { if (a.all_day !== b.all_day) { return a.all_day ? -1 : 1; } return new Date(a.start) - new Date(b.start); });
		var groups = {}, order = [];
		evs.forEach(function (e) { var k = dayKey(Math.max(new Date(e.start).getTime(), from), tz); if (!groups[k]) { groups[k] = []; order.push(k); } groups[k].push(e); });
		order.sort();
		if (!order.length) {
			wrap.appendChild(h('div', { class: 'gs-pro-agenda__empty' }, [h('div', { class: 'gs-pro-agenda__emptyico', text: '📅' }), h('p', { text: 'Nothing scheduled in this period.' }),
				h('button', { type: 'button', class: 'gs-cal-btn gs-pro-new', text: '＋ Add an event', onclick: function () { newEvent(c); } })]));
			return wrap;
		}
		var todayK = dayKey(Date.now(), tz), tomK = dayKey(Date.now() + DAY, tz);
		order.forEach(function (k) {
			var p = k.split('-').map(Number), noon = zonedToUtcMs(p[0], p[1], p[2], 12, 0, tz);
			var label = fmtTz(tz, { weekday: 'long', month: 'long', day: 'numeric' }, noon);
			var sec = h('section', { class: 'gs-pro-agenda__day' + (k === todayK ? ' is-today' : '') }, [
				h('header', {}, [h('b', { text: k === todayK ? 'Today' : (k === tomK ? 'Tomorrow' : label) }), (k === todayK || k === tomK) ? h('span', { text: label }) : null])
			]);
			groups[k].forEach(function (e) {
				var s = new Date(e.start).getTime(), en = e.end ? new Date(e.end).getTime() : s;
				var time = e.all_day ? 'All day' : fmtTz(tz, { hour: 'numeric', minute: '2-digit' }, s) + ' – ' + fmtTz(tz, { hour: 'numeric', minute: '2-digit' }, en);
				var meta = [];
				if (e.recurring) { meta.push('↻'); }
				if (e.location) { meta.push('📍 ' + e.location); }
				if (e.video_url) { meta.push('🎥 video'); }
				if (e.attendees && e.attendees.length) { meta.push('👥 ' + e.attendees.length); }
				if (!e.is_owner && e.my_status === 'needs_action' && e.source === 'events') { meta.push('✉ invited'); }
				var row = h('button', { type: 'button', class: 'gs-pro-agenda__row', 'data-event-id': e.id, style: '--c:' + (e.color && e.color.charAt(0) === '#' ? e.color : '#00ff88') }, [
					h('span', { class: 'gs-pro-agenda__time', text: time }), h('i', { class: 'gs-pro-agenda__bar' }),
					h('span', { class: 'gs-pro-agenda__main' }, [h('b', { text: e.title }), meta.length ? h('em', { text: meta.join('  ·  ') }) : null])
				]);
				row.addEventListener('click', function (x) { x.stopPropagation(); c.openPopover(e, row); });
				sec.appendChild(row);
			});
			wrap.appendChild(sec);
		});
		return wrap;
	}

	/* ------------------------------------------------------------ share/sync */
	function openShare(c) {
		var body = h('div', { class: 'gs-pro-modal__body gs-pro-share' }, [h('p', { class: 'gs-pro-muted', text: 'Loading…' })]);
		var m = modal('Share & sync', body, { wide: true, noFocus: true });
		function copy(text, btn) { (navigator.clipboard && navigator.clipboard.writeText ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = 'Copy'; }, 1500); }, function () { window.prompt('Copy this link:', text); }); }
		function render(info) {
			body.textContent = '';
			var feed = info.feed_url;
			var urlBox = function (u) { var b = h('button', { type: 'button', class: 'gs-pro-btn gs-pro-btn--sm', text: 'Copy' }); b.addEventListener('click', function () { copy(u, b); }); return h('div', { class: 'gs-pro-urlbox' }, [h('code', { text: u }), b]); };
			body.appendChild(h('section', { class: 'gs-pro-card' }, [
				h('h4', { text: 'Subscribe in Google, Outlook or Apple Calendar' }),
				h('p', { class: 'gs-pro-muted', text: 'Your events, meetings and bookings appear in the calendar app you already use and stay up to date automatically (one-way). Keep this link private — anyone with it can see your calendar. Private events show only as “Busy”, and video-call links are not included.' }),
				urlBox(feed),
				h('div', { class: 'gs-pro-linkrow' }, [
					h('a', { class: 'gs-pro-btn gs-pro-btn--sm', target: '_blank', rel: 'noopener noreferrer', href: 'https://calendar.google.com/calendar/r?cid=' + encodeURIComponent(info.webcal_url), text: 'Add to Google' }),
					h('a', { class: 'gs-pro-btn gs-pro-btn--sm', target: '_blank', rel: 'noopener noreferrer', href: 'https://outlook.live.com/calendar/0/addfromweb?url=' + encodeURIComponent(feed) + '&name=gend.me', text: 'Add to Outlook' }),
					h('a', { class: 'gs-pro-btn gs-pro-btn--sm', href: info.webcal_url, text: 'Apple / other' }),
					h('button', { type: 'button', class: 'gs-pro-btn gs-pro-btn--sm gs-pro-danger', text: 'Reset link', onclick: function () { if (window.confirm('Reset the link? Calendars subscribed to the old link will stop updating.')) { api('POST', 'calendar/feed/rotate', {}).then(render).catch(function (e) { toast(e.message); }); } } })
				])
			]));
			body.appendChild(h('section', { class: 'gs-pro-card' }, [
				h('h4', { text: 'Booking page' }),
				info.booking_url
					? h('div', {}, [h('p', { class: 'gs-pro-muted', text: 'Share this link so people can book a time that suits your availability.' }), urlBox(info.booking_url), h('div', { class: 'gs-pro-linkrow' }, [h('a', { class: 'gs-pro-btn gs-pro-btn--sm', href: info.booking_url, target: '_blank', rel: 'noopener noreferrer', text: 'Open booking page' })])])
					: h('p', { class: 'gs-pro-muted', text: 'Set your working hours in the availability settings below the calendar to turn on your public booking page.' }),
				h('div', { class: 'gs-pro-linkrow' }, [h('button', { type: 'button', class: 'gs-pro-btn gs-pro-btn--sm', text: 'Availability & who can see my calendar', onclick: function () { m.close(); var t = document.getElementById('gs-avail-settings'); if (t && t.scrollIntoView) { t.scrollIntoView({ behavior: 'smooth', block: 'start' }); } } })])
			]));
			body.appendChild(rulesCard());
			var file = h('input', { type: 'file', accept: '.ics,text/calendar', class: 'gs-pro-file' });
			file.addEventListener('change', function () {
				var fl = file.files && file.files[0]; if (!fl) { return; }
				var rd = new FileReader();
				rd.onload = function () { api('POST', 'calendar/import', { ics: String(rd.result) }).then(function (r) { c.refresh(); toast('Imported ' + r.imported + ' event' + (r.imported === 1 ? '' : 's') + (r.skipped ? ' (' + r.skipped + ' skipped)' : '')); file.value = ''; }).catch(function (e) { toast(e.message); }); };
				rd.readAsText(fl);
			});
			body.appendChild(h('section', { class: 'gs-pro-card' }, [h('h4', { text: 'Import events' }), h('p', { class: 'gs-pro-muted', text: 'Bring events in from Google, Outlook or Apple Calendar — export an .ics file there and choose it here. Repeats and all-day events are kept.' }), file]));
		}
		api('GET', 'calendar/feed/info').then(render).catch(function (e) { body.textContent = ''; body.appendChild(h('p', { class: 'gs-pro-err', text: e.message })); });
	}

	/** Booking rules: notice, buffer between meetings, daily cap (stored in the availability settings; round-trips the rest untouched). */
	function rulesCard() {
		var card = h('section', { class: 'gs-pro-card' }, [h('h4', { text: 'Booking rules' }), h('p', { class: 'gs-pro-muted', text: 'Loading…' })]);
		function sel(opts, val) { var s = h('select', { class: 'gs-pro-in' }, opts.map(function (o) { var op = h('option', { value: String(o[0]), text: o[1] }); if (+o[0] === +val) { op.selected = true; } return op; })); return s; }
		api('GET', 'calendar/availability').then(function (st) {
			var bs = (st && st.booking_settings) || {};
			var notice = sel([[0, 'No minimum'], [30, '30 minutes'], [60, '1 hour'], [120, '2 hours'], [240, '4 hours'], [1440, '1 day'], [2880, '2 days']], bs.min_notice_minutes != null ? bs.min_notice_minutes : 60);
			var buffer = sel([[0, 'None'], [5, '5 minutes'], [10, '10 minutes'], [15, '15 minutes'], [30, '30 minutes'], [60, '1 hour']], bs.buffer_minutes != null ? bs.buffer_minutes : 0);
			var cap = h('input', { type: 'number', min: 1, max: 50, class: 'gs-pro-in gs-pro-num', value: bs.max_bookings_per_day != null ? bs.max_bookings_per_day : 8 });
			var status = h('span', { class: 'gs-pro-muted' });
			var save = h('button', { type: 'button', class: 'gs-pro-btn gs-pro-btn--sm gs-pro-primary', text: 'Save rules' });
			save.addEventListener('click', function () {
				var merged = JSON.parse(JSON.stringify(bs));
				merged.min_notice_minutes = +notice.value; merged.buffer_minutes = +buffer.value; merged.max_bookings_per_day = Math.max(1, Math.min(50, parseInt(cap.value, 10) || 8));
				status.textContent = 'Saving…';
				api('PUT', 'calendar/availability', { timezone: st.timezone || 'UTC', working_hours: st.working_hours || {}, blocked_ranges: st.blocked_ranges || [], booking_settings: merged })
					.then(function (r) { bs = (r && r.booking_settings) || merged; st = r || st; status.textContent = 'Saved.'; setTimeout(function () { status.textContent = ''; }, 2500); })
					.catch(function (e) { status.textContent = e.message; });
			});
			card.textContent = '';
			card.appendChild(h('h4', { text: 'Booking rules' }));
			card.appendChild(h('p', { class: 'gs-pro-muted', text: 'Apply to your public booking page. Your own events and meetings always block those times.' }));
			card.appendChild(h('div', { class: 'gs-pro-rules' }, [
				h('label', { class: 'gs-pro-field' }, [h('span', { class: 'gs-pro-lbl', text: 'Minimum notice' }), notice]),
				h('label', { class: 'gs-pro-field' }, [h('span', { class: 'gs-pro-lbl', text: 'Buffer between meetings' }), buffer]),
				h('label', { class: 'gs-pro-field' }, [h('span', { class: 'gs-pro-lbl', text: 'Max bookings per day' }), cap])
			]));
			card.appendChild(h('div', { class: 'gs-pro-linkrow' }, [save, status]));
		}).catch(function () { card.textContent = ''; card.appendChild(h('h4', { text: 'Booking rules' })); card.appendChild(h('p', { class: 'gs-pro-muted', text: 'Set your working hours first (Availability), then booking rules appear here.' })); });
		return card;
	}

	/* -------------------------------------------------------- drag + resize */
	function snap(min) { return Math.round(min / 15) * 15; }

	function attachDrag(c) {
		var root = c.root, active = null;
		function evOf(chip) { var id = chip.getAttribute('data-event-id'); return c.state.events.filter(function (e) { return e.id === id; })[0]; }
		function minutesAt(col, y) { var r = col.getBoundingClientRect(); return Math.max(0, Math.min(1440, (y - r.top) / r.height * 1440)); }
		function colAt(x) { var cols = root.querySelectorAll('.gs-cal-day-col'), hit = null; Array.prototype.forEach.call(cols, function (cl) { var r = cl.getBoundingClientRect(); if (x >= r.left && x <= r.right) { hit = cl; } }); return hit; }
		function cellAt(x, y) { var el = document.elementFromPoint(x, y); return el && el.closest ? el.closest('.gs-cal-cell[data-gs-day]') : null; }
		function labelFor(startMs, endMs) { return fmtTz(c.tz, { weekday: 'short', hour: 'numeric', minute: '2-digit' }, startMs) + ' – ' + fmtTz(c.tz, { hour: 'numeric', minute: '2-digit' }, endMs); }
		function ymd(k) { return k.split('-').map(Number); }

		root.addEventListener('pointerdown', function (e) {
			if (e.button !== 0) { return; }
			var chip = e.target.closest && e.target.closest('.gs-cal-chip');
			if (!chip) { return; }
			if (String(chip.getAttribute('data-event-id')).indexOf('ev-') !== 0) { return; }
			var ev = evOf(chip); if (!ev || !ev.can_edit) { return; }
			var abs = chip.classList.contains('gs-cal-chip--abs');
			var mode = e.target.classList && e.target.classList.contains('gs-pro-resize') ? 'resize' : 'move';
			if (!abs && mode === 'resize') { return; }
			var s0 = new Date(ev.start).getTime(), e0 = ev.end ? new Date(ev.end).getTime() : s0 + 3600000;
			var rect = chip.getBoundingClientRect();
			active = { chip: chip, ev: ev, abs: abs, mode: mode, x0: e.clientX, y0: e.clientY, moved: false, s0: s0, e0: e0, dur: e0 - s0, grab: e.clientY - rect.top, ghost: null, ns: s0, ne: e0, rect: rect };
			chip.setPointerCapture && chip.setPointerCapture(e.pointerId);
		}, true);

		root.addEventListener('pointermove', function (e) {
			if (!active) { return; }
			var a = active;
			if (!a.moved) { if (Math.abs(e.clientX - a.x0) + Math.abs(e.clientY - a.y0) < 5) { return; } a.moved = true; a.chip.classList.add('gs-pro-dragging'); document.body.classList.add('gs-pro-drag-active'); c.closePopover(); a.ghost = h('div', { class: 'gs-pro-ghost' }); document.body.appendChild(a.ghost); }
			if (a.abs) {
				var col = colAt(e.clientX) || a.chip.parentElement;
				if (a.mode === 'resize') {
					var colR = a.chip.parentElement; var startMin = (new Date(a.s0)).getTime();
					var mins = snap(minutesAt(colR, e.clientY)), sMin = c._minutesInTz(new Date(a.s0));
					var durMin = Math.max(15, mins - sMin); a.ns = a.s0; a.ne = a.s0 + durMin * 60000;
					a.chip.style.height = (durMin / 1440 * 100) + '%';
				} else {
					var topMin = snap(minutesAt(col, e.clientY - a.grab + 2)); topMin = Math.max(0, Math.min(1440 - 15, topMin));
					var k = col.getAttribute('data-gs-day'), p = ymd(k);
					a.ns = zonedToUtcMs(p[0], p[1], p[2], Math.floor(topMin / 60), topMin % 60, c.tz); a.ne = a.ns + a.dur;
					if (col !== a.chip.parentElement) { col.appendChild(a.chip); }
					a.chip.style.top = (topMin / 1440 * 100) + '%';
				}
				a.ghost.textContent = labelFor(a.ns, a.ne);
			} else { // month: day cell under the pointer
				var cell = cellAt(e.clientX, e.clientY);
				root.querySelectorAll('.gs-pro-drop').forEach(function (x) { x.classList.remove('gs-pro-drop'); });
				if (cell) {
					cell.classList.add('gs-pro-drop');
					var kk = cell.getAttribute('data-gs-day'), pp = ymd(kk), os = toInputs(new Date(a.s0).toISOString(), c.tz, a.ev.all_day);
					var tt = os.time.split(':').map(Number);
					a.ns = a.ev.all_day ? Date.UTC(pp[0], pp[1] - 1, pp[2]) : zonedToUtcMs(pp[0], pp[1], pp[2], tt[0], tt[1], c.tz);
					a.ne = a.ns + a.dur;
					a.ghost.textContent = fmtTz(c.tz, { weekday: 'short', month: 'short', day: 'numeric' }, a.ns + (a.ev.all_day ? 43200000 : 0));
				}
			}
			a.ghost.style.left = (e.clientX + 14) + 'px'; a.ghost.style.top = (e.clientY + 14) + 'px';
		}, true);

		function finish(e, cancel) {
			if (!active) { return; }
			var a = active; active = null;
			a.chip.classList.remove('gs-pro-dragging'); document.body.classList.remove('gs-pro-drag-active');
			root.querySelectorAll('.gs-pro-drop').forEach(function (x) { x.classList.remove('gs-pro-drop'); });
			if (a.ghost) { a.ghost.remove(); }
			if (!a.moved) { return; }
			lastDrag = Date.now();
			if (cancel || (a.ns === a.s0 && a.ne === a.e0)) { c.render(); return; }
			var iso = function (ms) { return new Date(ms).toISOString().replace('.000', ''); };
			var ev = a.ev;
			api('POST', 'calendar/event/' + ev.event_id + '/move', { start: iso(a.ns), end: iso(a.ne), occurrence: ev.occurrence, scope: ev.recurring ? 'this' : 'all' }).then(function (d) {
				c.refresh();
				toast((a.mode === 'resize' ? 'Event resized' : 'Moved to ' + fmtTz(c.tz, { weekday: 'short', month: 'short', day: 'numeric', hour: ev.all_day ? undefined : 'numeric', minute: ev.all_day ? undefined : '2-digit' }, a.ns + (ev.all_day ? 43200000 : 0))) + (ev.recurring ? ' (this occurrence)' : ''), 'Undo', function () {
					api('POST', 'calendar/event/' + (d.event_id || ev.event_id) + '/move', { start: iso(a.s0), end: iso(a.e0), occurrence: ev.occurrence, scope: ev.recurring ? 'this' : 'all' }).then(function () { c.refresh(); }).catch(function (x) { toast(x.message); });
				});
			}).catch(function (x) { toast(x.message); c.render(); });
		}
		root.addEventListener('pointerup', function (e) { finish(e, false); }, true);
		root.addEventListener('pointercancel', function (e) { finish(e, true); }, true);
		// a drag must not also open the popover
		root.addEventListener('click', function (e) { if (Date.now() - lastDrag < 350) { e.stopPropagation(); e.preventDefault(); } }, true);
	}

	/* ------------------------------------------------------------ shortcuts */
	function attachKeys(c) {
		document.addEventListener('keydown', function (e) {
			if (e.metaKey || e.ctrlKey || e.altKey) { return; }
			var t = e.target, tag = t && t.tagName;
			if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (t && t.isContentEditable)) { return; }
			if (document.body.classList.contains('gs-pro-modal-open')) { return; }
			if (!document.getElementById('gs-calendar-app')) { return; }
			var k = e.key.toLowerCase();
			if (k === 'c') { e.preventDefault(); newEvent(c); }
			else if (k === 't') { c.goToday(); }
			else if (e.key === 'ArrowLeft') { c.shift(-1); }
			else if (e.key === 'ArrowRight') { c.shift(1); }
			else if (k === 'm') { c.setView('month'); }
			else if (k === 'w') { c.setView('week'); }
			else if (k === 'd') { c.setView('day'); }
			else if (e.key === '/') { var s = c.root.querySelector('.gs-pro-search'); if (s) { e.preventDefault(); s.focus(); } }
		});
	}

	/* ---------------------------------------------------------------- export */
	window.gsCalendarPro = {
		attach: function (c) {
			cal = c;
			var proto = Object.getPrototypeOf(c);
			proto.renderAgenda = agenda;
			attachDrag(c);
			attachKeys(c);
			if (!window.__gsProAttached) { window.__gsProAttached = true; }
		},
		decorateToolbar: decorateToolbar, decorateChip: decorateChip, decoratePopover: decoratePopover,
		newEvent: newEvent, editEvent: editEvent, deleteEvent: deleteEvent, openShare: openShare,
		_zonedToUtcMs: zonedToUtcMs, _toInputs: toInputs
	};
})();
