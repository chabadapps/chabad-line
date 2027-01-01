/* Chabad Line: the screens, laid out like the messages and phone apps people know. */
(function () {
	'use strict';
	var C = window.CBS, app = document.getElementById('cbs-app'), root, items = null, cur = null, open = null, seq = 0, unread = 0, ready = true, sending = false, lastDraw = '', drafts = {}, pic = {}, toastT;
	function call(p, o) {
		o = o || {}; var h = {}; if (C.nonce) h['X-WP-Nonce'] = C.nonce; if (C.token) h['X-CBM-Token'] = C.token; h['X-CBS-St'] = String(C.st || 1);
		return fetch(C.root + p, { credentials: 'same-origin', method: o.method || 'GET', headers: h, body: o.body }).catch(function () { throw new Error('No internet connection.'); }).then(function (r) {
			if (r.status === 401 || (r.status === 403 && !C.staff)) { if (!sessionStorage.getItem('cbs-re')) { sessionStorage.setItem('cbs-re', '1'); location.reload(); } throw new Error('Please sign in again.'); }
			if (r.ok) sessionStorage.removeItem('cbs-re'); return r;
		});
	}
	var T = {
		esc: function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); },
		api: function (p, o) { return call(p, o).then(function (r) { return r.json().catch(function () { return null; }).then(function (d) { if (!r.ok) throw new Error((d && d.message) || 'Something went wrong. Please try again.'); return d; }); }); },
		blob: function (p) { return call(p).then(function (r) { if (!r.ok) throw new Error('x'); return r.blob(); }); },
		toast: function (m, l, f) { var t = document.querySelector('.sms-toast'); if (t) t.remove(); t = document.createElement('div'); t.className = 'sms-toast'; t.setAttribute('role', 'status'); t.textContent = m; if (l) { var b = document.createElement('button'); b.type = 'button'; b.textContent = l; b.onclick = function () { t.remove(); f(); }; t.appendChild(b); } app.appendChild(t); clearTimeout(toastT); toastT = setTimeout(function () { t.remove(); }, 6000); }
	};
	var I = {
		plus: 'M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z',
		mail: 'M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z',
		wa: 'M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-2.9-.4-4.2-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.4.1-.7.3-.2.3-.9.9-.9 2.1s.9 2.4 1 2.6c.1.2 1.8 2.7 4.3 3.8 1.6.7 2.2.7 3 .6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.1-1.2 0-.2-.2-.2-.4-.4z',
		mic: 'M12 14a3 3 0 0 0 3-3V5a3 3 0 1 0-6 0v6a3 3 0 0 0 3 3zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-3.08A7 7 0 0 0 19 11h-2z',
		smile: 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zM8.5 11a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm7 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zM12 17.5c2.3 0 4.3-1.5 5.1-3.5H6.9c.8 2 2.8 3.5 5.1 3.5z',
		spark: 'M12 2l2.4 7.6L22 12l-7.6 2.4L12 22l-2.4-7.6L2 12l7.6-2.4z',
		check: 'M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z',
		ok: 'M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z',
		pin: 'M16 9V4h1c.55 0 1-.45 1-1s-.45-1-1-1H7c-.55 0-1 .45-1 1s.45 1 1 1h1v5c0 1.66-1.34 3-3 3v2h5.97v7l1 1 1-1v-7H19v-2c-1.66 0-3-1.34-3-3z',
		arch: 'M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12l.94 1H5.12z',
		close: 'M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z',
		info: 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z',
		snz: 'M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67z',
		down: 'M20 12l-1.41-1.41L13 16.17V4h-2v12.17l-5.58-5.59L4 12l8 8 8-8z',
		add: 'M15 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm-9-2V7H4v3H1v2h3v3h2v-3h3v-2H6zm9 4c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z',
		copy: 'M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z',
		card: 'M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zM8 7.5A2.25 2.25 0 1 1 8 12a2.25 2.25 0 0 1 0-4.5zM12.5 17h-9v-.75C3.5 14.75 6.5 14 8 14s4.5.75 4.5 2.25V17zM20 14h-5v-1.5h5V14zm0-3.5h-5V9h5v1.5z',
		chat: 'M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z',
		burger: 'M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z',
		more: 'M12 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm0 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm0 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z',
		back: 'M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z',
		note: 'M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z',
		bell: 'M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.63-5.64-4.5-6.32V4a1.5 1.5 0 0 0-3 0v.68C7.64 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z',
		call: 'M20.01 15.38c-1.23 0-2.42-.2-3.53-.56a.98.98 0 0 0-1.01.24l-1.57 1.97a15.1 15.1 0 0 1-6.89-6.83l1.95-1.66c.27-.28.35-.67.24-1.02a11.4 11.4 0 0 1-.56-3.53c0-.54-.45-.99-.99-.99H4.19C3.65 3 3 3.24 3 3.99 3 13.28 10.73 21 20.01 21c.71 0 .99-.63.99-1.18v-3.45c0-.54-.45-.99-.99-.99z',
		unread: 'M22 8.98V18c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2h10.1A5 5 0 0 0 19 9c1.13 0 2.16-.39 3-1.02zM16 4a3 3 0 1 0 6 0 3 3 0 0 0-6 0z',
		sched: 'M16.500 12.500H15v4l3 2 .750-1.230-2.250-1.520V12.500zM16 9L2 3v7l9 2-9 2v7l7.270-3.110C10.090 20.830 12.790 23 16 23c3.860 0 7-3.140 7-7s-3.140-7-7-7zm0 12c-2.750 0-4.980-2.220-5-4.970v-.070c.020-2.740 2.250-4.970 5-4.970 2.760 0 5 2.240 5 5s-2.240 5-5 5z',
		send: 'M2.01 21L23 12 2.01 3 2 10l15 2-15 2z',
		people: 'M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5s-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z',
		person: 'M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z',
		search: 'M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z'
	};
	var COL = ['#bfb2fa,#adacfc', '#86c6fa,#a98cf5', '#f6b3cc,#f198bb', '#a3cbfb,#88b5f8', '#a9dcb8,#86cb9f', '#fad09a,#f4b873', '#98dbe0,#74c8d2'];
	var MARK = '<svg class="sms-lgo" viewBox="90.7 0 393.8 263.4" aria-hidden="true"><path d="M273.748 48.0851L273.751 48.0892C277.67 53.2491 287.586 61.8513 287.586 61.8513C287.586 61.8513 297.503 53.2491 301.421 48.0892L301.424 48.0851C303.911 45.0985 305.404 41.2917 305.404 37.1467C305.464 32.6164 303.359 26.9911 301.819 21.4999C301.55 20.543 294.102 29.3495 293.656 34.2691C293.45 36.5433 293.964 39.2896 294.331 40.9714C294.404 41.3028 294.291 41.3538 294.084 41.0832C292.119 38.5177 291.363 36.3085 291.318 34.2885C291.186 28.3098 297.287 23.988 296.786 16.982C296.76 4.44331 288.905 0 286.342 0C289.22 15.4894 269.585 21.1174 269.769 37.1467C269.769 41.2917 271.261 45.0985 273.748 48.0851Z"/><path d="M353.749 67.498H314.963L287.587 94.7363L260.21 67.498H221.425L287.587 133.327L353.749 67.498Z"/><path d="M419.659 67.498H380.874L287.587 160.316L194.301 67.498H155.515L287.587 198.905L419.659 67.498Z"/><path d="M445.63 67.498L287.587 224.746L129.543 67.498H90.7578L287.587 263.337L484.416 67.498H445.63Z"/></svg>'; // the menorah of the Chabad logo
	function ic(n) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + I[n] + '"/></svg>'; }
	function $(s) { return root.querySelector(s); }
	function phone() { return matchMedia('(max-width: 782px)').matches; }
	function av(x) { // no name: gray person; a name: its letter on a soft color
		var n = 0, s = x.peer || ''; for (var i = 0; i < s.length; i++) n = (n * 31 + s.charCodeAt(i)) % 997;
		if (!x.name) return '<span class="sms-av no" aria-hidden="true"><svg viewBox="0 0 160 160"><circle cx="80" cy="58" r="15"/><path d="M54 107c0-14 11-25 26-25s26 11 26 25v6c-8 3-17 4-26 4s-18-1-26-4z"/></svg></span>';
		return '<span class="sms-av" style="background:linear-gradient(150deg,' + COL[n % COL.length] + ')" aria-hidden="true">' + T.esc(x.name.trim().charAt(0).toUpperCase()) + '</span>';
	}
	function hm(d) { return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); }
	function days(d) { var a = new Date(d), b = new Date(); a.setHours(12, 0, 0, 0); b.setHours(12, 0, 0, 0); return Math.round((b - a) / 864e5); }
	function short(iso) { var d = new Date(iso), n = days(d), mi = Math.floor((Date.now() - d) / 6e4); if (mi < 60) return mi < 1 ? 'Now' : mi + ' min'; return n === 0 ? hm(d) : n < 7 ? d.toLocaleDateString([], { weekday: 'short' }) : d.toLocaleDateString([], d.getFullYear() === new Date().getFullYear() ? { month: 'short', day: 'numeric' } : { month: 'numeric', day: 'numeric', year: '2-digit' }); }
	function stamp(iso) { var d = new Date(iso), n = days(d); return (n === 0 ? 'Today' : n === 1 ? 'Yesterday' : d.toLocaleDateString([], n < 7 ? { weekday: 'long' } : { weekday: 'long', month: 'short', day: 'numeric', year: d.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' })) + ' · ' + hm(d); }
	function text(s) { // safe text with links
		return T.esc(s).replace(/\bhttps?:\/\/[^\s<]+[^\s<.,;:!?)\]}'"]/g, function (u) { return '<a href="' + u + '" target="_blank" rel="noopener noreferrer">' + u + '</a>'; });
	}
	function nudge(x) { // a question nobody answered for 1 to 3 days
		var n = days(new Date(x.last.at)); return x.last.dir === 'in' && !(HM && HM.wait(x.peer) === false) && !x.unread && n > 0 && n < 4 && /\?/.test(x.last.body) ? '<em>Received ' + (n === 1 ? 'yesterday' : n + ' days ago') + '. Reply?</em>' : '';
	}
	function called(m) { var s = m.sec, h = Math.floor(s / 3600), n = Math.round(s % 3600 / 60); if (m.status === 'missed') return 'Missed call'; if (m.status === 'class') return 'Called the class line' + (s ? ', ' + long(s) : ''); if (m.status === 'blocked') return 'Blocked call'; if (m.status === 'voicemail') return 'Voicemail · ' + clock(s); if (m.dir === 'cin' && m.status !== 'done') return 'Calling you'; return (m.dir === 'cin' ? 'Called you · ' : 'You called · ') + ({ calling: 'Now', busy: 'Busy', noanswer: 'No answer', nogo: 'Not connected' }[m.status] || (s < 60 ? s + ' sec' : (h ? h + ' hr ' : '') + n + ' min')); }
	function dial(p) { // like Google Voice: the phone's own dialer opens on our number, and Twilio connects it to this person
		T.api('sms/call', { method: 'POST', body: fd({ to: p }) }).then(function (r) { store('cbs-last', JSON.stringify({ p: p, at: Date.now() })); location.href = 'tel:' + r.dial; }).catch(err);
	}
	/* internet call: talk inside the app (Twilio's library is loaded only now). The screen is like the phone's own */
	var live = null, LI = {
		mute: 'M19 11h-1.7a5.3 5.3 0 0 1-.49 2.13l1.27 1.27c.58-1 .92-2.17.92-3.4zM15 11.16V5a3 3 0 0 0-6 0v.18l6 5.98zM4.27 3L3 4.27l6 6V11a3 3 0 0 0 3.66 2.92l1.66 1.66c-.71.33-1.5.52-2.32.52-2.76 0-5.3-2.1-5.3-5.1H5c0 3.41 2.72 6.23 6 6.72V21h2v-3.28a7.1 7.1 0 0 0 2.54-.9L19.73 21 21 19.73z',
		pad: 'M6 4a1.7 1.7 0 1 0 0 3.4A1.7 1.7 0 0 0 6 4zm6 0a1.7 1.7 0 1 0 0 3.4A1.7 1.7 0 0 0 12 4zm6 0a1.7 1.7 0 1 0 0 3.4A1.7 1.7 0 0 0 18 4zM6 10.3a1.7 1.7 0 1 0 0 3.4 1.7 1.7 0 0 0 0-3.4zm6 0a1.7 1.7 0 1 0 0 3.4 1.7 1.7 0 0 0 0-3.4zm6 0a1.7 1.7 0 1 0 0 3.4 1.7 1.7 0 0 0 0-3.4zM6 16.6A1.7 1.7 0 1 0 6 20a1.7 1.7 0 0 0 0-3.4zm6 0a1.7 1.7 0 1 0 0 3.4 1.7 1.7 0 0 0 0-3.4zm6 0a1.7 1.7 0 1 0 0 3.4 1.7 1.7 0 0 0 0-3.4z',
		spk: 'M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 7.97v8.05A4.5 4.5 0 0 0 16.5 12zM14 3.23v2.06a7 7 0 0 1 0 13.42v2.06a9 9 0 0 0 0-17.54z',
		bt: 'M17.71 7.71L12 2h-1v7.59L6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 11 14.41V22h1l5.71-5.71-4.3-4.29 4.3-4.29zM13 5.83l1.88 1.88L13 9.59V5.83zm1.88 10.46L13 18.17v-3.76l1.88 1.88z',
		hold: 'M6 19h4V5H6v14zm8-14v14h4V5h-4z',
		more: 'M12 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm0 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm0 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z',
		rec: 'M12 4a8 8 0 1 0 0 16 8 8 0 0 0 0-16zm0 4.5a3.5 3.5 0 1 1 0 7 3.5 3.5 0 0 1 0-7z',
		msg: 'M20 2H4a2 2 0 0 0-2 2v18l4-4h14a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2z',
		add: 'M15 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-9-2V7H4v3H1v2h3v3h2v-3h3v-2H6zm9 4c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z',
		ear: 'M17 1H7a2 2 0 0 0-2 2v18a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3a2 2 0 0 0-2-2zm0 18H7V5h10v14z',
		wire: 'M12 3a9 9 0 0 0-9 9v7a2 2 0 0 0 2 2h4v-8H5v-1a7 7 0 0 1 14 0v1h-4v8h4a2 2 0 0 0 2-2v-7a9 9 0 0 0-9-9z',
		no: 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM4 12a8 8 0 0 1 12.9-6.3L5.7 16.9A7.9 7.9 0 0 1 4 12zm8 8a7.9 7.9 0 0 1-4.9-1.7L18.3 7.1A8 8 0 0 1 12 20z',
		lock: 'M18 8h-1V6A5 5 0 0 0 7 6v2H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10a2 2 0 0 0-2-2zM9 6a3 3 0 0 1 6 0v2H9V6zm3 11a2 2 0 1 1 0-4 2 2 0 0 1 0 4z',
		min: 'M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6z'
	};
	function lic(n) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + (LI[n] || I[n]) + '"/></svg>'; }
	function lib() { return window.Twilio && Twilio.Device ? Promise.resolve() : new Promise(function (ok, no) { var s = document.createElement('script'); s.src = C.voice; s.onload = ok; s.onerror = function () { s.remove(); no(new Error('Calling could not load. Please check your internet.')); }; document.head.appendChild(s); }); }
	/* Android lists where the sound can go (earpiece, loudspeaker, Bluetooth, wired) as microphones: choosing one moves the sound too */
	function sndKind(l) { return /earpiece/i.test(l) ? 'ear' : /speaker/i.test(l) ? 'spk' : /bluetooth/i.test(l) ? 'bt' : /wired|usb|headphone|headset/i.test(l) ? 'wire' : /default|built|microphone|\bmic\b/i.test(l) ? '' : 'bt'; } // anything else is a Bluetooth device by its own name
	function sndList() {
		var m = navigator.mediaDevices; if (!m || !m.enumerateDevices) return Promise.resolve([]);
		return m.enumerateDevices().then(function (l) { return l.filter(function (v) { return v.kind === 'audioinput' && v.label && v.deviceId && v.deviceId !== 'default' && v.deviceId !== 'communications'; }).map(function (v) { return { id: v.deviceId, label: v.label, k: sndKind(v.label) }; }); }).catch(function () { return []; });
	}
	function talk(p, fall, kt, tk) { // kt: the name of the class, when p is "class"; tk: a call that is in the menu now ({id, peer, name, num}), picked up here
		if (live) return; vmStop(); var old = app.querySelector('.sms-live'); if (old) old.remove();
		var x = tk || (kt ? { peer: 'class', name: kt, num: '' } : known(p)), d = document.createElement('div'), t0 = 0, tick, cl, dev, over = false, lock = null, hand = coarse(), real = !kt && /^\+/.test(p || '');
		var outs = [], at = null, want = '', muted = false, held = false, recOn = false, typed = ''; live = d;
		var bn = function (k, l, i) { return '<button type="button" data-k="' + k + '" aria-pressed="false"><i>' + lic(i || k) + '</i><span>' + l + '</span></button>'; };
		d.className = 'sms-live' + (kt ? ' kl' : ''); d.setAttribute('role', 'dialog'); d.setAttribute('aria-modal', 'true'); d.setAttribute('aria-label', 'Call'); app.appendChild(d);
		d.innerHTML = '<button type="button" class="dn" data-k="min" aria-label="Keep talking and use the app">' + lic('min') + '</button>' + (hand ? '<button type="button" class="dn lk" data-k="lock" aria-label="Lock the screen, so your cheek presses nothing">' + lic('lock') + '<span>Lock</span></button>' : '') + '<div class="who"><p class="st" role="status">' + (tk ? 'Connecting…' : 'Calling…') + '</p><h2 dir="auto">' + T.esc(label(x)) + '</h2>' + (x.name || x.maybe ? '<p class="nu">' + T.esc(x.num) + '</p>' : '') + av(x) + '</div>' + (kt ? '<div class="kp"></div>' : '') +
			'<div class="low"><div class="pad" hidden><output></output>' + '123456789*0#'.split('').map(function (n) { return '<button type="button" data-n="' + n + '"' + (n === '*' ? ' aria-label="Star"' : n === '#' ? ' aria-label="Pound"' : '') + '><b>' + (n === '*' ? '∗' : n) + '</b><small>' + (KL[n] || '') + '</small></button>'; }).join('') + '</div><div class="card" role="menu" hidden></div><div class="bts">' +
			(kt ? '' : bn('hold', 'Hold')) + bn('mute', 'Mute') + (hand ? bn('bt', 'Bluetooth') + bn('spk', 'Speaker') : bn('out', 'Sound', 'spk')) + (kt ? '' : bn('pad', 'Keypad') + bn('more', 'More')) + '</div>' +
			'<button type="button" class="end" data-k="end" aria-label="' + (kt ? 'End the class' : 'Hang up') + '">' + ic('call') + '</button></div><div class="pill"><button type="button" data-k="max"><b dir="auto">' + T.esc(label(x)) + '</b><small></small></button><button type="button" class="end" data-k="end" aria-label="' + (kt ? 'End the class' : 'Hang up') + '">' + ic('call') + '</button></div>';
		var q = function (s) { return d.querySelector(s); }, say = function (s) { if (!over) { q('.st').textContent = s; q('.pill small').textContent = s; if (lk) lk.querySelector('p').textContent = s; } }, on = function (k, y) { var b = q('[data-k=' + k + ']'); if (b) b.setAttribute('aria-pressed', !!y); };
		q('.low .end').focus(); recBar();
		var two = function (n) { return (n < 10 ? '0' : '') + n; }, len = function () { var s = Math.floor((Date.now() - t0) / 1000); return (s > 3599 ? Math.floor(s / 3600) + ':' : '') + two(Math.floor(s % 3600 / 60)) + ':' + two(s % 60); };
		var clockOn = function () { clearInterval(tick); var f = function () { say((held ? 'On hold · ' : '') + len()); }; f(); tick = setInterval(f, 1000); };
		var warn = function (e) { e.preventDefault(); e.returnValue = ''; }; window.addEventListener('beforeunload', warn);
		/* the buttons show what is really going on */
		var paint = function () { on('mute', muted); on('hold', held); on('spk', at ? at.k === 'spk' : want === 'spk'); on('bt', at && at.k === 'bt'); d.classList.toggle('rec', recOn); };
		var voice = function () { if (!cl) return; cl.mute(muted || held); var r = cl.getRemoteStream && cl.getRemoteStream(); if (r) r.getAudioTracks().forEach(function (t) { t.enabled = !held; }); };
		var has = function (k) { return outs.filter(function (v) { return v.k === k; })[0]; };
		var use = function (v, again) { // the library learns of a new device a moment after we do, so once more
			return dev.audio.setInputDevice(v.id).then(function () { at = v; voice(); paint(); }, function (e) { if (again || over) throw e; return new Promise(function (r) { setTimeout(r, 500); }).then(function () { return use(v, true); }); });
		};
		var pick = function (v) { use(v).catch(function () { if (!over) T.toast('The sound could not be switched.'); paint(); }); };
		var first = function () { // like a phone: headphones when there are any, else the earpiece
			if (!hand) return Promise.resolve(); return sndList().then(function (l) { outs = l; var v = has(want) || has('bt') || has('wire') || has('ear'); if (!v) { at = has('spk') || null; paint(); return; } return use(v); }).catch(function () {});
		};
		var moved = function () { // headphones connected or gone during the call
			if (over || !dev || !hand) return; var was = outs.map(function (v) { return v.id; });
			sndList().then(function (l) { if (over) return; outs = l; var n = l.filter(function (v) { return (v.k === 'bt' || v.k === 'wire') && was.indexOf(v.id) < 0; })[0], gone = at && !l.some(function (v) { return v.id === at.id; }), v = n || (gone ? has('bt') || has('wire') || has('ear') || has('spk') : null); if (v) use(v).catch(function () {}); });
		};
		var md = navigator.mediaDevices; if (md && md.addEventListener) md.addEventListener('devicechange', moved);
		/* the card over the buttons: More, Bluetooth, Sound */
		var acts = [], shut = function () { q('.card').hidden = true; d.classList.remove('carded'); };
		var card = function (ttl, l, note) {
			acts = l.filter(Boolean); q('.card').innerHTML = (ttl ? '<h3>' + ttl + '</h3>' : '') + acts.map(function (a, i) { return a.h ? '<h4>' + a.h + '</h4>' : '<button type="button" role="menuitem" data-i="' + i + '"><i>' + lic(a.i) + '</i><span dir="auto">' + T.esc(a.t) + '</span>' + (a.on ? '<em>' + lic('check') + '</em>' : '') + '</button>'; }).join('') + (note ? '<p>' + note + '</p>' : '');
			q('.card').hidden = false; d.classList.add('carded'); var b = q('.card button'); if (b) b.focus({ preventScroll: true });
		};
		var NM = { ear: 'Phone', spk: 'Speaker' }, places = function () {
			sndList().then(function (l) { if (over) return; if (l.length) outs = l;
				card('Sound', outs.filter(function (v) { return v.k; }).map(function (v) { return { i: v.k, t: NM[v.k] || v.label, on: at && at.id === v.id, f: function () { pick(v); } }; }), has('bt') ? '' : 'No Bluetooth device is connected. Connect it in your phone’s Bluetooth settings, and the call moves to it.'); });
		};
		var desk = function () { // a computer: which microphone and which speaker
			if (!dev) return; var a = dev.audio, l = [{ h: 'Microphone' }], sp = a.speakerDevices && a.isOutputSelectionSupported ? [].slice.call(Array.from(a.speakerDevices.get())).map(function (v) { return v.deviceId; }) : null;
			a.availableInputDevices.forEach(function (v) { if (v.label) l.push({ i: 'wire', t: v.label, on: a.inputDevice ? a.inputDevice.deviceId === v.deviceId : v.deviceId === 'default', f: function () { a.setInputDevice(v.deviceId).then(voice).catch(err); } }); });
			if (sp) { l.push({ h: 'Speaker' }); a.availableOutputDevices.forEach(function (v) { if (v.label) l.push({ i: 'spk', t: v.label, on: sp.indexOf(v.deviceId) > -1, f: function () { a.speakerDevices.set(v.deviceId).catch(err); } }); }); }
			card('', l, l.length < 2 ? 'No other microphone or speaker was found.' : '');
		};
		/* lock: a black page over everything that takes every touch; only a slide from one end to the other opens it (a second finger, or a cheek, stops the slide) */
		var lk = null, unlock = function () { if (!lk) return; lk.remove(); lk = null; if (document.fullscreenElement) document.exitFullscreen().catch(function () {}); };
		var lockOn = function () {
			if (lk) return; shut(); var ids = {}, x0 = 0, go1 = false, far = 0; lk = document.createElement('div'); lk.className = 'sms-lock'; lk.setAttribute('role', 'dialog'); lk.setAttribute('aria-modal', 'true'); lk.setAttribute('aria-label', 'Screen locked');
			lk.innerHTML = '<p>' + q('.st').textContent + '</p><div class="sl"><span>Slide to unlock</span><button type="button" aria-label="Unlock">' + lic('lock') + '</button></div>'; app.appendChild(lk); var kn = lk.querySelector('button'), sl = lk.querySelector('.sl');
			var home = function () { go1 = false; far = 0; kn.style.transition = ''; kn.style.transform = ''; };
			lk.addEventListener('pointerdown', function (e) { e.preventDefault(); if (e.isPrimary) ids = {}; ids[e.pointerId] = 1; var b = sl.getBoundingClientRect(); if (Object.keys(ids).length > 1 || !sl.contains(e.target) || e.clientX > b.left + 84) { home(); return; } go1 = true; x0 = e.clientX; kn.style.transition = 'none'; try { kn.setPointerCapture(e.pointerId); } catch (y) {} });
			lk.addEventListener('pointermove', function (e) { if (!go1) return; var w = sl.clientWidth - kn.offsetWidth - 12; far = Math.max(0, Math.min(1, (e.clientX - x0) / w)); kn.style.transform = 'translateX(' + far * w + 'px)'; });
			lk.addEventListener('pointerup', function (e) { delete ids[e.pointerId]; if (go1 && far > .9) unlock(); else home(); }); lk.addEventListener('pointercancel', function (e) { delete ids[e.pointerId]; home(); });
			['click', 'contextmenu', 'touchstart', 'touchmove'].forEach(function (t) { lk.addEventListener(t, function (e) { if (e.cancelable) e.preventDefault(); e.stopPropagation(); if (t === 'click' && e.detail === 0 && kn.contains(e.target)) unlock(); }, { passive: false }); }); // detail 0: a keyboard or a screen reader
			var f = document.documentElement; if (f.requestFullscreen) try { f.requestFullscreen({ navigationUI: 'hide' }).catch(function () {}); } catch (y) {} // the phone's own bars are out of reach too
			kn.focus({ preventScroll: true });
		};
		var small = function (y) { d.classList.toggle('min', y); d.setAttribute('aria-modal', !y); shut(); };
		var more = function () {
			card('', [t0 && (+ln.rec || +ln.recall) ? { i: 'rec', t: recOn ? 'Stop recording' : 'Record', f: function () { recAsk(!recOn).then(function (y) { recOn = y; paint(); }).catch(err); } } : null,
				{ i: 'ear', t: 'Where the sound plays', f: hand ? places : desk },
				real && !x.name && !C.staff ? { i: 'add', t: 'Add to contacts', f: function () { nameDlg(p); } } : null,
				real ? { i: 'msg', t: 'Send message', f: function () { small(true); go(p); } } : null]);
		};
		var done = function (s) {
			if (over) return; var mini = d.classList.contains('min'), ran = t0 ? len() : ''; over = true; unlock(); clearInterval(tick); window.removeEventListener('beforeunload', warn); if (md && md.removeEventListener) md.removeEventListener('devicechange', moved); if (lock) lock.release().catch(function () {});
			if (dev) { try { if (dev.audio.unsetInputDevice) dev.audio.unsetInputDevice().catch(function () {}); } catch (e) {} dev.destroy(); } if (t0 && !kt) store('cbs-last', JSON.stringify({ p: p, at: Date.now() - 6e4 }));
			var fresh = function () { ask(); if (kt) klLoad(); load(true); setTimeout(function () { load(true); }, 16000); }, bye = function () { clearTimeout(tm); document.removeEventListener('keydown', esc); d.remove(); if (live === d) live = null; }, esc = function (e) { if (e.key === 'Escape') bye(); }, tm = 0;
			if (t0 && real && !C.staff && CM && +ln.callend) { // what was it about, a note, what is next: a page of its own
				var aft = function () { CM.ended(tk ? tk.id : p, ran); }; if (s) T.toast(s);
				if (!mini) { bye(); fresh(); aft(); return; } q('.pill small').textContent = 'Call ended'; setTimeout(function () { bye(); fresh(); T.toast('Call ended.', 'Write it down', aft); }, 700); return; // they are busy with something else in the app
			}
			if (kt || mini) { q('.st').textContent = q('.pill small').textContent = s || 'Call ended'; setTimeout(function () { bye(); fresh(); }, s ? 3500 : 900); return; }
			/* the page after the call: call again, text, save the name, block */
			live = null; shut(); d.classList.remove('keys', 'rec'); d.classList.add('over'); q('.st').textContent = s || 'Call ended' + (ran ? ' · ' + ran : ''); q('.low').innerHTML = (real ? (C.staff ? '' : '<div class="aft">' + (x.name ? '' : bn('add', 'Add to contacts')) + bn('no', 'Block') + '</div>') + '<div class="aft big">' + bn('again', 'Call', 'call') + bn('text', 'Message', 'msg') + '</div>' : '');
			document.addEventListener('keydown', esc); tm = setTimeout(bye, s ? 9000 : 6000); fresh();
			d.onclick = function (e) { var b = e.target.closest('.low button'), k = b && b.dataset.k; bye(); if (k === 'again') talk(p, fall); if (k === 'text') go(p); if (k === 'add') nameDlg(p); if (k === 'no') ask1('Block this number?', T.esc(label(x)) + ' will not be able to call or text.', 'Block', function () { block(p, true); }); };
		};
		var why = function (e) { var c = e && e.code; return c === 31401 || c === 31402 || (e && /NotAllowed|NotFound/.test(e.name)) ? 'Please allow the microphone for this app, then call again.' : c ? 'The call could not be connected (' + c + ').' : (e && e.message) || 'The call could not be connected.'; };
		var fail = function (e) { if (over) return; var sw = fall && coarse() && !t0 && e && (e.code || e.name !== 'Error' || /could not load/.test(e.message)); done(why(e)); if (sw) T.toast('The internet call did not go through.', 'Phone call', function () { d.remove(); if (live === d) live = null; dial(p); }); };
		d.addEventListener('click', function (e) {
			if (over) return; var b = e.target.closest('button'); if (!b) { if (!e.target.closest('.card')) shut(); return; }
			if (b.dataset.n) { if (cl && t0) { cl.sendDigits(b.dataset.n); typed += b.dataset.n; q('.pad output').textContent = typed.slice(-18); } return; }
			if (b.dataset.i) { var a = acts[+b.dataset.i]; shut(); a.f(); return; } if (b.dataset.k1) { klClick(e); return; } var k = b.dataset.k;
			if (k === 'end' && kt && t0) { ask1('End the class?', 'Everyone on the line is disconnected.', 'End the class', function () { klDo({ 'do': 'end' }).catch(err).then(function () { if (cl) cl.disconnect(); done('The class has ended'); }); }); return; }
			if (k === 'end') { if (cl) cl.disconnect(); done(); return; }
			if (k === 'min') small(true); if (k === 'lock') lockOn(); if (k === 'max') small(false); if (k === 'more') more(); if (k === 'out') desk();
			if (k === 'mute') { muted = !muted; voice(); paint(); }
			if (k === 'hold') { if (!t0) return; held = !held; voice(); paint(); clockOn(); }
			if (k === 'pad') { var y = q('.pad').hidden; shut(); q('.pad').hidden = !y; d.classList.toggle('keys', y); on('pad', y); b.querySelector('span').textContent = y ? 'Hide' : 'Keypad'; }
			if (k === 'spk') {
				if (!dev) { want = want === 'spk' ? '' : 'spk'; paint(); return; }
				sndList().then(function (l) { if (over) return; if (l.length) outs = l; var s = has('spk'), v = at && at.k === 'spk' ? has('bt') || has('wire') || has('ear') : s; if (v) pick(v); else T.toast(s ? 'The sound is already on the speaker.' : 'This phone does not let the app switch to the speaker.'); });
			}
			if (k === 'bt') sndList().then(function (l) { if (over) return; if (l.length) outs = l; var g = outs.filter(function (v) { return v.k === 'bt'; }); if (g.length !== 1 || !dev) places(); else if (at && at.id === g[0].id) { var v = has('ear') || has('spk'); if (v) pick(v); } else pick(g[0]); });
		});
		lib().then(function () { return navigator.mediaDevices.getUserMedia({ audio: true }); }).then(function (s) { s.getTracks().forEach(function (t) { t.stop(); }); return tk ? T.api('sms/pickup', { method: 'POST', body: fd({ call: tk.id }) }) : kt ? T.api('sms/class', { method: 'POST', body: fd({ 'do': 'go', title: kt, via: 'web' }) }) : T.api('sms/call', { method: 'POST', body: fd({ to: p, via: 'web' }) }); }).then(function (r) {
			if (over) return; dev = new Twilio.Device(r.token, { closeProtection: false, logLevel: 'silent' }); dev.on('error', function (e) { fail(e); });
			return Promise.race([first(), new Promise(function (y) { setTimeout(y, 2000); })]).then(function () { if (!over) return dev.connect({ params: { pass: r.pass } }); }).then(function (c) {
				if (!c) return; cl = c; if (over) { c.disconnect(); return; } voice();
				c.on('ringing', function () { say(tk ? 'Connecting…' : 'Ringing…'); });
				c.on('accept', function () { t0 = Date.now(); recOn = !kt && !!+ln.recall; if (kt) klLoad(); voice(); paint(); clockOn(); });
				c.on('reconnecting', function () { clearInterval(tick); say('Weak internet, reconnecting…'); }); c.on('reconnected', function () { if (t0 && !over) { voice(); clockOn(); } });
				c.on('disconnect', function () { done(); }); c.on('cancel', function () { done(); }); c.on('reject', function () { done(); }); c.on('error', fail);
				if (navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { lock = l; if (over) l.release(); }).catch(function () {});
			});
		}).catch(fail);
	}
	function peek(m) { return m.dir === 'cal' ? called(m) : (m.dir === 'out' ? 'You: ' : '') + (m.body || (m.media.length ? 'Picture or file' : '')); }

	function badge(n) { // the number on the app's icon
		unread = n || 0;
		try { if (navigator.setAppBadge) { if (unread) navigator.setAppBadge(unread); else navigator.clearAppBadge(); } } catch (e) {}
	}

	function shell() {
		root = document.createElement('section'); root.id = 'cbs'; root.setAttribute('aria-label', 'Messages');
		root.innerHTML = '<div class="sms-side"><header class="sms-top"></header><div class="sms-panel"><div class="sms-ask" hidden></div>' +
			'<label class="sms-find" hidden><button type="button" class="sms-ib" data-a="find" aria-label="Close search">' + ic('back') + '</button>' + ic('search') + '<input type="search" placeholder="Search conversations" aria-label="Search conversations"></label>' +
			'<div class="sms-list"></div></div><button type="button" class="sms-start" data-a="new" aria-label="New message"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.7 4h8.6a5 5 0 0 1 0 10H12v6L5 13.6A5 5 0 0 1 7.7 4z" fill="none" stroke="currentColor" stroke-width="2.2"/></svg>'  + '<span>New message</span></button><button type="button" class="sms-start sms-dial" data-a="dial" aria-label="Keypad" title="Keypad"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + KP + '"/></svg><span>Keypad</span></button><div class="sms-keys">' + keysHtml() + '</div><button type="button" class="sms-up" data-a="up" aria-label="Back to the top" hidden>' + ic('back') + '</button><nav class="sms-tabs" aria-label="Chabad Line"></nav></div><div class="sms-main"></div>';
		app.innerHTML = ''; app.appendChild(root);
		root.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && app.querySelector('.sms-dlg')) return; if (e.key === 'Escape' && CH.pan()) { CH.shut(true); return; } // only what is on top closes
			if (e.key === 'Escape' && sel) { sel = null; drawList(); return; }
			if (e.key === 'Escape' && open) { back(); return; }
			if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !phone() && !sel && e.target.closest('.sms-list')) { // up and down in a list; a held key only moves, so the server is not asked for each one
				var rs = [].slice.call(root.querySelectorAll('.sms-list .sms-row, .sms-list .sms-rw')), n1 = rs[rs.indexOf(e.target.closest('.sms-row, .sms-rw')) + (e.key === 'ArrowDown' ? 1 : -1)]; if (!n1) return; e.preventDefault(); n1.focus({ preventScroll: true });
				if (n1.dataset.w && !e.repeat) n1.click(); if (root.contains(document.activeElement)) document.activeElement.scrollIntoView({ block: 'nearest' }); return;
			}
			if (e.target.matches('.sms-in textarea') && e.key === 'Enter' && !e.shiftKey && !e.isComposing && !phone()) { e.preventDefault(); send(); }
			if (e.target.matches('.sms-to input') && e.key === 'Enter') { e.preventDefault(); pick(e.target.value); }
		});
		if (few()) { $('.sms-start').hidden = true; $('.sms-dial').hidden = true; } root.addEventListener('click', click); keysOn(); vmOn();
		root.addEventListener('paste', function (e) { var l = [].slice.call((e.clipboardData || {}).files || []).filter(function (f) { return /^image\//.test(f.type); }); if (l.length && $('.sms-in')) { e.preventDefault(); take(l); } });
		root.addEventListener('dragover', function (e) { if ($('.sms-in') && [].indexOf.call(e.dataTransfer.types, 'Files') > -1) e.preventDefault(); });
		root.addEventListener('drop', function (e) { if (!$('.sms-in') || !e.dataTransfer.files.length) return; e.preventDefault(); take([].slice.call(e.dataTransfer.files).filter(function (f) { return /^(image|video)\//.test(f.type); })); });
		root.addEventListener('input', function (e) {
			if (e.target.matches('.sms-in textarea')) { grow(e.target); drafts[open] = e.target.value; }
			if (e.target.matches('.sms-find input')) drawList();
			if (e.target.matches('.sms-to input')) people(e.target.value);
		});
		// scrolling: the top gets smaller and "Start chat" becomes just its picture, like Google Messages
		var side = $('.sms-side'), y0 = 0, onS = function () {
			var y = scr().scrollTop, r = topRoom(); side.classList.toggle('slim', y > 0 && y >= r - 30); $('.sms-up').hidden = tab === 'keys' || y < (phone() ? r + 110 : 300); if (Math.abs(y - y0) > 6) { side.classList.toggle('mini', y > y0 && y > 20); y0 = y; }
		};
		// pull down to refresh (phones)
		var ps = null, pd = 0, pb = false, pe = document.createElement('div'); pe.className = 'sms-ptr'; pe.setAttribute('aria-hidden', 'true'); pe.innerHTML = '<svg viewBox="0 0 24 24"><path d="M17.65 6.35A7.96 7.96 0 0 0 12 4a8 8 0 1 0 7.73 10h-2.08A6 6 0 1 1 12 6c1.66 0 3.14.69 4.22 1.78L13 11h7V4z"/></svg>'; side.appendChild(pe);
		var pset = function (d, still) { pe.style.transition = still ? 'none' : ''; pe.style.transform = 'translateY(' + d + 'px) rotate(' + d * 3 + 'deg)'; pe.style.opacity = Math.min(1, d / 50); pe.classList.toggle('ok', d >= 64); };
		side.addEventListener('touchstart', function (e) { ps = !pb && e.touches.length === 1 && side.scrollTop <= 0 && tab !== 'keys' && !finding && !sel && !e.target.closest('.sms-pl, input, .sms-tabs') ? [e.touches[0].clientX, e.touches[0].clientY] : null; pd = 0; }, { passive: true });
		side.addEventListener('touchmove', function (e) { if (!ps) return; var y = e.touches[0].clientY - ps[1], x = Math.abs(e.touches[0].clientX - ps[0]); if (side.scrollTop > 0 || (!pd && (y < 0 || x > y))) { if (pd) pset(0); pd = 0; if (y < -4 || x > 10) ps = null; return; } if (y < 8) return; pd = Math.min(96, (y - 8) * .5); pset(pd, true); }, { passive: true });
		var pend = function () { var d = pd; ps = null; pd = 0; if (!d) return; if (d < 64) { pset(0); return; } pb = true; pset(64); pe.classList.add('go'); if (navigator.vibrate) try { navigator.vibrate(10); } catch (x) {}
			var all = [load(true), loadCalls(), new Promise(function (r) { setTimeout(r, 700); })]; if (tab === 'people') { week = null; ppl = null; all.push(loadPpl()); } if (tab === 'menu' && MN) all.push(MN.load(true)); Promise.all(all).catch(function () {}).then(function () { pb = false; pe.classList.remove('go'); pset(0); }); };
		side.addEventListener('touchend', pend); side.addEventListener('touchcancel', function () { if (pd) pset(0); ps = null; pd = 0; });
		side.addEventListener('scroll', onS, { passive: true }); $('.sms-list').addEventListener('scroll', onS, { passive: true });
		var fing = false; side.addEventListener('touchmove', function () { fing = true; }, { passive: true }); side.addEventListener('wheel', function () { fing = true; }, { passive: true });
		side.addEventListener('scrollend', function () { var y = side.scrollTop, r = topRoom(), f0 = fing; fing = false; if (f0 && phone() && y > 0 && y < r - 1 && side.scrollHeight - side.clientHeight >= r) side.scrollTo({ top: y < r / 2 ? 0 : r, behavior: 'smooth' }); }); // never stops halfway, like One UI
		// press and hold (or right-click): choose conversations; on a message: its menu
		var tm = null, xy = null, drop = function () { clearTimeout(tm); tm = null; };
		var hold = function (el) { drop(); held = Date.now(); if (el.dataset.peer) { if (C.staff) return; sel = sel || {}; sel[el.dataset.peer] = 1; drawList(); if (navigator.vibrate) try { navigator.vibrate(15); } catch (e) {} } else msgMenu(el); };
		var at = function (e) { return e.target.closest('.sms-list [data-peer], .sms-m'); };
		root.addEventListener('pointerdown', function (e) { var el = at(e); if (e.pointerType !== 'touch' || !el || e.target.closest('a,video,audio')) return; xy = [e.clientX, e.clientY]; drop(); tm = setTimeout(function () { hold(el); }, 480); });
		root.addEventListener('pointermove', function (e) { if (tm && Math.hypot(e.clientX - xy[0], e.clientY - xy[1]) > 10) drop(); });
		root.addEventListener('pointerup', drop); root.addEventListener('pointercancel', drop);
		root.addEventListener('contextmenu', function (e) { var el = at(e); if (!el || e.target.closest('a')) return; if (el.dataset.peer) { e.preventDefault(); if (Date.now() - held > 700) hold(el); } else if (e.pointerType === 'touch') e.preventDefault(); });
		if (window.visualViewport) visualViewport.addEventListener('resize', fit);
	}
	function fit() { // the phone keyboard: keep the writing box above it
		var v = window.visualViewport, small = v && phone() && innerHeight - v.height > 120;
		if (small) store('cbs-kbh', Math.round(innerHeight - v.height)); var pn = CH && CH.pan(); if (pn && phone() && small && document.activeElement && document.activeElement.matches('.sms-in textarea')) { CH.shut(); return; } // the keyboard is back
		if (pn && phone() && !app.classList.contains('pan-find')) small = false; // a panel stands where the keyboard was
		root.style.height = small ? v.height + 'px' : ''; app.classList.toggle('sms-kb', !!small);
		if (small && open) { var l = $('.sms-log'); if (l) l.scrollTop = l.scrollHeight; }
	}
	function grow(t) { t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight, 140) + 'px'; var b = $('.sms-send'), on = !!t.value.trim() || !!(add[open] || []).length; if (b) { b.classList.toggle('on', on); $('.sms-in').classList.toggle('has', on); } }

	function click(e) {
		if (Date.now() - held < 500 && !e.target.closest('.sms-pop')) { return; } // the finger going up after a long press
		var tb = e.target.closest('[data-tab]'); if (tb && tb.tagName === 'BUTTON') { if (tab === 'keys' && history.state && history.state.dial) { dialTo = tb.dataset.tab; history.back(); } else if (tb.dataset.tab === 'recents' && phone() && tab !== 'recents' && tab !== 'vm' && tab !== 'keys' && kset('kopen')) { setTab('recents'); history.pushState({ dial: 1 }, '', location.href); setTab('keys'); } else setTab(tb.dataset.tab); return; }
		var vb = e.target.closest('[data-vf]'); if (vb) { if (vb.dataset.vf === 'x') vfShut(); else vfPick(vb.dataset.vf); return; }
		var rr = e.target.closest('[data-r]'); if (rr && rr.dataset.w) { // a computer: it opens on the right
			var p8 = rr.dataset.w, r8 = rr.dataset.r, own = tab === 'vm' || p8 === 'private', h8 = location.pathname + '#i/' + encodeURIComponent(p8); if (exp === r8 && (own ? !open : open === p8 && detail)) return; exp = r8; lastTab = '';
			if (own) { vmStop(); if (open) { history.replaceState(null, '', location.pathname); route(); } else drawList(); } else if (open === p8 && detail) { drawList(); if (redraw) redraw(); } else { side1 = true; if (open) history.replaceState(null, '', h8); else history.pushState(null, '', h8); route(); }
			var f8 = $('.sms-list [data-r="' + r8 + '"]'); if (f8) f8.focus({ preventScroll: true }); return; }
		if (rr && rr.dataset.vs && phone()) { vfOpen(rr.dataset.vs.split(' '), 0, rr); return; }
		if (rr) { // opens in place: the tapped row does not move, even when another one closes above it
			var was = rr.getBoundingClientRect().top, xl = scr(); exp = exp === rr.dataset.r ? null : rr.dataset.r; var tb0 = $('.sms-top').getBoundingClientRect().bottom; vmStop(); lastTab = ''; drawList(); if (roomy(tb0) || !exp) return;
			var re = $('.sms-list [aria-expanded=true]'), xe = $('.sms-ex') || $('.sms-rc.op'); if (!re || !xe) return; xe.classList.add('grow'); var box0 = xe.classList.contains('op') ? xe : re, d0 = box0.getBoundingClientRect().top - was; if (d0 < -1) xl.scrollTop += d0;
			var xb = xe.nextElementSibling && xe.nextElementSibling.classList.contains('sms-tl') ? xe.nextElementSibling : xe, end = phone() ? $('.sms-tabs').getBoundingClientRect().top - 8 : xl.getBoundingClientRect().bottom - 10, over = xb.getBoundingClientRect().bottom - end; if (over <= 0) return;
			var room = box0.getBoundingClientRect().top - (phone() ? Math.max(68, $('.sms-top').getBoundingClientRect().bottom - over) : xl.getBoundingClientRect().top) - 12, go2 = Math.min(over, Math.max(0, room)); if (go2 > 2) xl.scrollTo({ top: xl.scrollTop + go2, behavior: 'smooth' }); return; }
		var cx = e.target.closest('[data-cm]'); if (cx && CM) { CM.click(cx); return; }
		var hx = e.target.closest('[data-hm]'); if (hx && HM) { HM.click(hx); return; }
		var t = e.target.closest('[data-peer]');
		if (t && sel && t.closest('.sms-list')) { if (sel[t.dataset.peer]) delete sel[t.dataset.peer]; else sel[t.dataset.peer] = 1; if (!Object.keys(sel).length) sel = null; drawList(); return; }
		if (t) { go(t.dataset.peer); return; }
		var a = e.target.closest('[data-a]'); if (!a) return; a = a.dataset.a;
		var bt = e.target.closest('button');
		if (a === 'menu') pop(bt, C.staff ? [['Settings', function () { came = !open; location.hash = 'settings'; }], ['Sign out', function () { location.href = C.signout; }]] : (function () {
			var f = function (h) { return function () { came = !open; location.hash = h; }; }, m = tab === 'msgs';
			return [m && !arch && C.unread !== 0 ? ['Mark all as read', function () { mark('all', 'read'); }, 'check'] : null, m && !arch ? ['Archived', function () { deepA = true; location.hash = 'archived'; }, 'arch'] : null, m ? ['Trash', f('trash'), 'bin'] : null, m ? 0 : ln.now !== 'quiet' && paused() ? ['Resume calls', function () { pause(0); }, 'go'] : ['Pause calls', function () { mnGo('pause'); }, 'stop'], ['Community tools', f('tools'), 'people'], ['Activity and reports', f('activity'), 'tick'], ['Team', function () { came = setDeep = true; setTo = null; location.hash = 'settings/team'; }, 'add'], ['Settings', f('settings'), 'gear']];
		})());
		if (a === 'more') { var x0 = known(open), p9 = open, has = x0.last; pop(bt, [['Details', function () { deep = true; location.hash = '#i/' + encodeURIComponent(p9); }], team() ? [teamTo(p9) ? 'Assigned to ' + mate(teamTo(p9)) + '…' : 'Assign to a team member', function () { givePop(bt, p9); }] : null, team() ? ['Team comment', function () { cmtDlg(p9); }] : null, C.staff || how() === 'ask' ? null : ['Call another way', function () { callPop(bt, p9, true); }], p9.charAt(0) === '+' && +ln.notes ? ['Add note', function () { noteDlg(p9); }] : null, p9.charAt(0) === '+' && +ln.remind ? ['Remind me to call', function () { timeDlg('call', p9); }] : null, giveOk(p9) ? ['Ask for a donation', function () { giveDlg(p9); }] : null, has && !C.staff ? [x0.pin ? 'Unpin' : 'Pin', function () { mark([p9], x0.pin ? 'unpin' : 'pin'); }] : null, has && !C.staff ? [x0.arch ? 'Unarchive' : 'Archive', function () { back(); mark([p9], x0.arch ? 'unarchive' : 'archive'); }] : null, HM && (HM.wait(p9) || (HM.wait(p9) === null && has && x0.last.dir === 'in')) ? ['No reply needed', function () { HM.clear(p9); }] : null, HM && HM.wait(p9) ? ['Snooze', function () { HM.snooze(bt, p9); }] : null, has ? ['Mark as unread', function () { back(); mark([p9], 'unread'); }] : null, !C.staff && p9.charAt(0) === '+' ? (cur && cur.peer === p9 && cur.blocked ? ['Unblock', function () { block(p9, false); }] : ['Block', function () { block(p9, true); }]) : null, has && !C.staff ? ['Delete', function () { CH.del([p9], back); }] : null]); }
		if (a === 'group') { history.replaceState(null, '', location.pathname + '#groups'); route(); }
		if (a === 'unsel') { sel = null; drawList(); }
		if (a === 'mk' && bt.dataset.do === 'del') { CH.del(Object.keys(sel || {}), function () { sel = null; drawList(); }); return; }
		if (a === 'mk') { var l9 = Object.keys(sel || {}); sel = null; drawList(); mark(l9, bt.dataset.do); }
		if (a === 'home') { if (deepA) history.back(); else { history.replaceState(null, '', location.pathname); route(); } }
		if (a === 'down') { var lg = $('.sms-log'); lg.scrollTo({ top: lg.scrollHeight, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); }
		if (a === 'give') givePop(bt, open);
		if (a === 'aidone') { var tk = bt; tk.disabled = true; T.api('sms/ainote', { method: 'POST', body: fd({ id: tk.dataset.id, i: tk.dataset.i, done: tk.getAttribute('aria-pressed') === 'true' ? 0 : 1 }) }).then(function () { return thread(open, true); }).catch(err).then(function () { tk.disabled = false; }); }
		if (a === 'aitext') aiText(bt.dataset.id);
		if (a === 'cmdel') T.api('sms/comment', { method: 'POST', body: fd({ del: bt.dataset.id }) }).then(function () { thread(open, true); }).catch(err);
		if (a === 'nt') noteDlg(bt.dataset.p || open);
		if (a === 'rm') timeDlg('call', bt.dataset.p || open);
		if (a === 'resume') { if (bt.dataset.id) resume1(bt.dataset.id); else pause(0); }
		if (a === 'pauses') mnGo('pause');
		if (a === 'lastn') { var ln1 = lastCall(); store('cbs-last', null); ask(); if (ln1) noteDlg(ln1.p); }
		if (a === 'lastx') { store('cbs-last', null); ask(); }
		if (a === 'rec') recAsk(!(lv && lv.rec)).catch(err);
		if (a === 'recdel') recDel(bt.dataset.id, bt.dataset.n);
		if (a === 'undo') unTodo(bt.dataset.id);
		if (a === 'cl') callPop(bt, bt.dataset.p);
		if (a === 'ms') { if (detail && deep) back(); else go(bt.dataset.p); }
		if (a === 'nf') { side1 = !open; if (open) history.replaceState(null, '', location.pathname + '#i/' + encodeURIComponent(bt.dataset.p)), route(); else location.hash = '#i/' + encodeURIComponent(bt.dataset.p); }
		if (a === 'call') callPop(bt, open);
		if (a === 'book') bookDlg();
		if (a === 'nobook') { store('cbs-book', Date.now()); ask(); }
		if (a === 'new') { came = !open; location.hash = 'new'; }
		if (a === 'back') back();
		if (a === 'send') send();
		if (a === 'emo') CH.emo(); if (a === 'pic') { CH.shut(); choose(); } if (a === 'qlater' || a === 'qtime') CH.later(); if (a === 'qoff') CH.qoff(); if (a === 'qedit') CH.qedit(bt.dataset.id); if (a === 'qnow') { bt.disabled = true; CH.qnow(bt.dataset.id); } if (a === 'snzs') { snzOn = !snzOn; drawList(); }
		if (a === 'info') { deep = true; location.hash = '#i/' + encodeURIComponent(open); }
		if (a === 'blk') block(open, !(cur && cur.blocked));
		if (a === 'copy') { var nm = known(open).num; copy(nm, 'Number copied.'); }
		if (a === 'plus') CH.plus();
		if (a === 'unpic') { var g = add[open].splice(+bt.dataset.i, 1)[0]; URL.revokeObjectURL(g.url); thumbs(); }
		if (a === 'name') nameDlg(bt.dataset.p);
		if (a === 'cid') cidDlg(bt.dataset.p);
		if (a === 'go') pick($('.sms-to input').value);
		if (a === 'up') { scr().scrollTo({ top: 0, behavior: 'smooth' }); return; }
		if (a === 'dial') { if (phone()) history.pushState({ dial: 1 }, '', location.href); setTab('keys'); return; }
		if (a === 'kmore') { keysMenu(bt); return; } if (a === 'kadd') { $('.sms-addn').click(); return; } if (a === 'kfind') { if (history.state && history.state.dial) history.replaceState(null, '', location.href); setTab('recents'); location.hash = 'find'; return; }
		if (a === 'dback') { if (history.state && history.state.dial) history.back(); else setTab('recents'); return; }
		if (a === 'pf') { var f1 = bt.dataset.f; if (f1 === 'vm') { if (tab !== 'vm') setTab('vm'); } else { if (tab !== 'recents') setTab('recents'); cflt = f1; exp = null; lastTab = ''; drawList(); } return; }
		if (a === 'cflt') { pop(bt, CF.map(function (x) { return [(cflt === x[0] ? '✓ ' : '') + x[1], function () { cflt = x[0]; exp = null; lastTab = ''; drawList(); }]; })); return; }
		if (a === 'clkey') { history.replaceState(null, '', location.pathname); setTab('menu'); route(); return; }
		if (a === 'cdet') { location.hash = 'call/' + bt.dataset.id; return; } if (a === 'vmgo') { vmGo(+bt.dataset.id); return; }
		if (a === 'waits') { cflt = cflt === 'wait' ? '' : 'wait'; exp = null; lastTab = ''; drawList(); drawTop(); scr().scrollTop = 0; return; }
		if (a === 'wdone') { waitDone(bt.dataset.p); if (open && detail) info(open); return; }
		if (a === 'fq') { fq = fq === bt.dataset.q ? '' : bt.dataset.q; drawList(); return; }
		if (a === 'find' && phone() && !finding) { location.hash = 'find'; return; } if (a === 'find' && finding) { back(); return; }
		if (a === 'find') { var f = $('.sms-find'); f.hidden = !f.hidden; f.querySelector('input').value = ''; if (!f.hidden) f.querySelector('input').focus(); drawList(); }
		if (a === 'retry') { var m = cur.items.filter(function (x) { return x.dir === 'out'; }).pop(); if (m) { var i = $('.sms-in textarea'); i.value = m.body; grow(i); i.focus(); } }
	}
	function err(x) { if (x.message) T.toast(x.message); }
	/* ---------- the tabs, like Samsung's Phone app (One UI 9): Keypad, Recents, Contacts, Voicemail, Messages ---------- */
	var TB = [['home', 'Home', 'M12 5.69l5 4.5V18h-2v-6H9v6H7v-7.81l5-4.5M12 3L2 12h3v8h6v-6h2v6h6v-8h3L12 3z'], ['keys', 'Keypad', 'M4.3 4a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM10.3 4a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM16.3 4a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM4.3 9.33a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM10.3 9.33a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM16.3 9.33a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM4.3 14.66a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM10.3 14.66a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM16.3 14.66a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0zM10.3 20a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0-3.4 0z'],
		['recents', 'Phone', I.call],
		['msgs', 'Messages', 'M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H5.2L4 17.2V4h16v12z'],
		['people', 'Contacts', 'M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z'],
		['vm', 'Voicemail', 'M18.5 6C15.46 6 13 8.46 13 11.5c0 1.33.47 2.55 1.26 3.5H9.74A5.46 5.46 0 0 0 11 11.5C11 8.46 8.54 6 5.5 6S0 8.46 0 11.5 2.46 17 5.5 17h13c3.04 0 5.5-2.46 5.5-5.5S21.54 6 18.5 6zm-13 9a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7zm13 0a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7z']].concat(C.staff || !window.CBSMenu ? [] : [['menu', 'Call Flow', 'M3 17v2h6v-2H3zM3 5v2h10V5H3zm10 16v-2h8v-2h-8v-2h-2v6h2zM7 9v2H3v2h4v2h2V9H7zm14 4v-2H11v2h10zm-6-4h2V7h4V5h-4V3h-2v6z']]);
	var KP = TB.filter(function (t) { return t[0] === 'keys'; })[0][2], VMI = TB.filter(function (t) { return t[0] === 'vm'; })[0][2];
	/* the tab "Menu" and its pages (#menu/...) are in menu.js */
	var MN = null, HM = null, CM = null; // HM: Home and what goes with it, home.js; never for helpers
	function mnGo(p) { if (!open || /^menu/.test(open)) { came = true; location.hash = 'menu/' + p; } else { history.replaceState(null, '', location.pathname + '#menu/' + p); route(); } }
	function mnMake() {
		var KK = { cm: function () { return CM; }, tabs: function () { drawTabs(); }, T: T, C: C, I: I, ic: ic, box: box, BAD: BAD, ask1: ask1, pop: pop, subPage: subPage, fd: fd, av: av, ra: ra, acts: acts, label: label, known: known, stamp: stamp, hm: hm, short: short, err: err, app: app, store: store, phone: phone, grow: grow, thumbs: thumbs, add: add, drafts: drafts, callPop: callPop, noteDlg: noteDlg, go: go, back: back, many: many, lastCall: lastCall, ask: ask, calls: loadCalls, vm: vmGo, open: function () { return open; }, exp: function (v) { if (v !== undefined) exp = v; return exp; }, line: function (d) { if (d) ln = d; return ln; }, settings: function () { if (open === 'settings') settings(); }, thread: function (p) { if (open === p) thread(p, true); }, redraw: function () { if (detail && redraw) redraw(); }, draw: function () { if (tab === 'home') { lastTab = ''; drawList(); } }, to: function (h) { came = !open; location.hash = h; }, list: function () { return calls || []; }, cur: function () { return cur; }, load: function () { return load(true); }, mark: mark, unread: function (p) { return !!(known(p).unread); }, replyPop: replyPop, timeDlg: timeDlg, tools: function () { return tools().concat(+ln.give ? [['Donations', function () { came = !open; location.hash = 'gifts'; }]] : []); }, unTodo: function (id) { unTodo(id); setTimeout(function () { HM.load(true); }, 900); }, whenIn: function (a) { return CH.whenIn(a); }, nosubj: function () { setTab('recents'); cflt = 'subj'; lastTab = ''; drawList(); },
			name: nameDlg, block: block, todo: todo, home: function () { return HM && HM.state(); }, reload: function () { if (HM) HM.load(true); }, dial: dial, pick: function (x) { talk(x.peer, false, '', x); }, list2: function () { if (tab === 'msgs') drawList(); }, again: function (p) { if (detail && open === p) info(p); } };
		if (!C.staff && window.CBSHome) HM = window.CBSHome(KK); else if (tab === 'home') tab = 'msgs'; if (window.CBSPeople) CM = window.CBSPeople(KK);
		if (C.staff || !window.CBSMenu) { if (tab === 'menu') tab = 'msgs'; return; }
		MN = window.CBSMenu({ T: T, ic: ic, box: box, BAD: BAD, ask1: ask1, pop: pop, subPage: subPage, fd: fd, clock: clock, stamp: stamp, err: err, app: app, go: mnGo, home: function () { history.replaceState(null, '', location.pathname); route(); }, size: function () { if (tab === 'menu') { lastTab = ''; route(); } }, back: back, quiet: vmStop, line: function (d) { ln = d; ask(); }, draw: function (f) { if (tab === 'menu') { if (f) lastTab = ''; drawList(); } },
			busy: function () { var a = document.activeElement; return !!app.querySelector('.sms-dlg, .sms-pop') || !!(a && a.closest('.sms-mn') && /^(INPUT|TEXTAREA)$/.test(a.tagName) && !/checkbox|radio/.test(a.type)); } });
	}
	function clock(s) { return Math.floor(s / 60) + ':' + (s % 60 < 10 ? '0' : '') + s % 60; }
	var dialTo = '';
	window.addEventListener('popstate', function () { if (tab !== 'keys' || (!dialTo && location.hash.length > 1) || (history.state && (history.state.dial || history.state.cbsGuard))) return; var t = dialTo || 'recents'; dialTo = ''; setTab(t); }); // Back closes the dialer
	function phTop() { var f = tab === 'vm' ? 'vm' : cflt, b = function (k, t) { return '<button type="button" data-a="pf" data-f="' + k + '" aria-pressed="' + (f === k) + '">' + t + '</button>'; }; return '<div class="ph-f" role="group" aria-label="Which calls">' + b('', 'All') + b('miss', 'Missed') + b('vm', 'Voicemail' + (C.vm ? ' ' + C.vm : '')) + '</div>'; }
	function drawTabs() {
		var h = TB.filter(function (t) { return t[0] !== 'keys' && t[0] !== 'vm' && (HM || t[0] !== 'home') ; }).map(function (t) { var n = t[0] === 'msgs' ? unread : t[0] === 'recents' ? (C.vmn == null ? C.vm : C.vmn) || 0 : 0, on = tab === t[0] || (t[0] === 'recents' && (tab === 'vm' || tab === 'keys')); return '<button type="button" data-tab="' + t[0] + '"' + (on ? ' aria-current="page"' : '') + '><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + t[2] + '"/></svg><span>' + t[1] + '</span>' + (n ? '<i aria-label="' + n + ' new">' + (n > 99 ? '99+' : n) + '</i>' : '') + '</button>'; }).join('');
		var e = $('.sms-tabs'); if (e.dataset.h !== h) { e.dataset.h = h; e.innerHTML = h; } $('.sms-side').dataset.tab = tab;
		var i = $('.sms-find input'), l = tab === 'people' ? 'Search contacts' : tab === 'msgs' ? 'Search conversations' : tab === 'home' ? 'Search this page' : 'Search calls'; i.placeholder = l; i.setAttribute('aria-label', l);
		/* the strip behind the clock has the color of the page: white over the keypad, gray over the other pages */
		var cv = getComputedStyle(app), bc = cv.getPropertyValue(tab === 'keys' && !open && phone() ? '--panel' : '--smsbg').trim(); if (bc) document.querySelectorAll('meta[name=theme-color]').forEach(function (m) { if (m.content !== bc) m.content = bc; });
	}
	function setTab(t) {
		if (arch) { arch = false; deepA = false; if (location.hash === '#archived') history.replaceState(null, '', location.pathname); }
		vmStop(); if (t !== 'keys') keysUp(); if (HM && t !== 'home') HM.left(); if (MN && t !== 'menu') MN.edit(false); var tb0 = tab; tab = t; store('cbs-tab', t); exp = null; lastTab = ''; sel = null; $('.sms-find').hidden = true; $('.sms-find input').value = ''; $('.sms-side').classList.remove('slim', 'mini'); cflt = ''; drawList(); roomy(); scr().scrollTop = 0;
		if (!phone() && (t === 'menu' || t === 'keys' || t !== tb0)) { if (open) history.replaceState(null, '', location.pathname); route(); } // a computer: what was open on the right belongs to the tab before (what was typed there is kept); Menu shows the menu itself
		if (MN) { MN.hush(); if (t === 'menu') MN.load(); } if (t === 'home') HM.load(); if (t === 'recents' || t === 'vm') loadCalls(); if (t === 'people' || t === 'keys') loadPpl(); if (t === 'msgs') load(true);
	}
	function loadCalls() { return T.api('sms/calls').then(function (d) { calls = d.items; C.vm = d.vm; C.vmn = d.vmn; if (d.see && HM && (tab === 'recents' || tab === 'vm') && !document.hidden) { C.vmn = 0; HM.seen(); } drawList(); }).catch(function (x) { if (!calls) { calls = []; drawList(); err(x); } }); }
	var week = null; function loadWeek() { if (week || !+ln.week) return; week = []; T.api('sms/week').then(function (d) { week = d; if (tab === 'people') drawList(); }).catch(function () { week = null; }); }
	function loadPpl() { loadWeek(); if (ppl) return Promise.resolve(); return T.api('sms/contacts').then(function (d) { ppl = d.sort(function (a, b) { return a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }); }); drawList(); }).catch(function (x) { err(x); }); }
	function acts(x, more) { var p = T.esc(x.peer), b = function (a, i, l) { return '<button type="button" data-a="' + a + '" data-p="' + p + '"><i>' + ic(i) + '</i><span>' + l + '</span></button>'; }; return x.peer === 'private' ? (more || '<p>The number is hidden.</p>') : (more || '') + '<div class="sms-acts">' + b('cl', 'call', 'Call') + b('ms', 'chat', 'Message') + waBtn(x.peer) + b('nf', 'person', 'Details') + (+ln.notes && x.peer.charAt(0) === '+' ? b('nt', 'note', 'Note') : '') + (+ln.remind && x.peer.charAt(0) === '+' ? b('rm', 'bell', 'Remind') : '') + '</div>' + (!x.name && !C.staff && x.asked != null && x.peer.charAt(0) === '+' ? '<div class="sms-acts two">' + whoBtns(x) + '</div>' : ''); }
	function waUrl(p) { return 'https://wa.me/' + p.replace(/\D/g, ''); }
	function waBtn(p) { return /^\+\d{8,15}$/.test(p) ? '<a href="' + waUrl(p) + '" target="_blank" rel="noopener noreferrer"><i>' + ic('wa') + '</i><span>WhatsApp</span></a>' : ''; }
	function drawTab() {
		if (tab === 'home') { var hh = HM.tab($('.sms-find').hidden ? '' : $('.sms-find input').value.trim()); if (hh !== lastTab) { lastTab = hh; $('.sms-list').innerHTML = hh; } pane(); return; }
		if (tab === 'keys') { drawKeys(); return; }
		if (tab === 'menu') { var mh = MN.tab(), lm = $('.sms-list'), am = document.activeElement, ax = am && lm.contains(am) && am.dataset.id; if (mh !== lastTab) { lastTab = mh; lm.innerHTML = mh; if (ax) { am = lm.querySelector('input[data-id="' + ax + '"]'); if (am) am.focus({ preventScroll: true }); } } return; }
		var li = $('.sms-list');
		var q = $('.sms-find').hidden ? '' : $('.sms-find input').value.trim().toLowerCase(), dg = q.replace(/\D/g, ''), h = '', last = '';
		var hit = function (x) { return !q || (x.name + ' ' + (x.maybe || '') + ' ' + x.num + ' ' + (x.body || '')).toLowerCase().indexOf(q) > -1 || (dg.length > 2 && x.peer.indexOf(dg) > -1); };
		if (tab === 'people') {
			if (!ppl) h = '<p class="sms-none">Loading…</p>';
			else {
				if (!q && week && week.length) { h += '<div class="sms-sec">This week</div>'; week.forEach(function (x, i) { var id = 'w' + i, y = x.peer ? { peer: x.peer, name: x.name, num: x.num } : { peer: 'none' + i, name: x.name, num: '' }; h += '<button type="button" class="sms-row wk" data-r="' + id + '"' + ra(id, y.peer) + '>' + av(y) + '<span class="sms-t"><b dir="auto">' + T.esc(x.name) + '</b><span>' + T.esc(x.text) + '</span></span></button>' + (exp === id && (phone() || !x.peer) ? '<div class="sms-ex">' + (x.peer ? acts(y) : '<p>' + (x.cid ? 'No phone number in ' + C.crm + '.' : 'No family member is linked in ' + C.crm + '.') + '</p>') + '</div>' : ''); }); }
				if (!q && !C.staff) h += '<button type="button" class="sms-add" data-a="book">' + ic('add') + '<span>Add names from my phone’s contacts</span></button>';
				ppl.filter(hit).forEach(function (x, i) { var c = x.name.trim().charAt(0).toUpperCase(), id = 'p' + x.peer + i; if (c.toLowerCase() === c.toUpperCase() && !/[\u0590-\u05ff]/.test(c)) c = '#'; if (c !== last) { h += '<div class="sms-sec">' + T.esc(c) + '</div>'; last = c; }
					h += '<button type="button" class="sms-row" data-r="' + T.esc(id) + '"' + ra(id, x.peer) + '>' + av(x) + '<span class="sms-t"><b dir="auto">' + T.esc(x.name) + '</b>' + (exp === id && phone() ? '<span>' + T.esc(x.num) + '</span>' : '') + '</span></button>' + (exp === id && phone() ? '<div class="sms-ex">' + acts(x) + '</div>' : ''); });
				if (!last) h += '<p class="sms-none">' + (q ? 'Nothing found.' : 'No contacts yet.') + '</p>';
			}
		} else if (!calls) h = '<p class="sms-none">Loading…</p>';
		else if (tab === 'recents') h = recents(split(calls.filter(hit)).filter(function (x) { return cflt === 'wait' ? x.wait : cflt === 'subj' ? HM.needs(x) : !cflt || kind(x) === cflt || rkind(x) === cflt; }), q) || '<p class="sms-none">' + (cflt === 'wait' && !q ? 'Everyone got an answer.' : cflt === 'subj' && !q ? 'Every call of the last 7 days has a subject.' : q || cflt ? 'Nothing found.' : 'No calls yet. Calls to and from ' + C.num + ' show up here.') + '</p>';
		else {
			calls.filter(function (x) { return (tab === 'recents' || x.status === 'voicemail') && hit(x); }).forEach(function (x) {
				var d = stamp(x.at).split(' · ')[0], id = 'c' + x.id, vm = tab === 'vm', kind = x.status === 'missed' ? 'miss' : x.dir === 'cal' ? 'out' : 'inc'; if (d !== last) { h += '<div class="sms-sec">' + T.esc(d) + '</div>'; last = d; }
				var arrow = x.status === 'voicemail' ? VMI : kind === 'out' ? 'M9 5v2h6.59L4 18.59 5.41 20 17 8.41V15h2V5z' : kind === 'miss' ? 'M19.59 7L12 14.59 6.41 9H11V7H3v8h2v-4.59l7 7 9-9z' : 'M20 5.41L18.59 4 7 15.59V9H5v10h10v-2H8.41z';
				h += '<button type="button" class="sms-row' + (vm && x['new'] ? ' un' : '') + (kind === 'miss' ? ' miss' : '') + '" data-r="' + id + '"' + (vm ? ' data-vs="' + x.id + '"' : '') + ra(id, x.peer) + '>' + av(x) + '<span class="sms-t"><b dir="auto">' + T.esc(label(x)) + '</b><span class="k"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + arrow + '"/></svg>' + T.esc(vm ? clock(x.sec) + (vmBox(x) ? ' · for ' + vmBox(x) : '') : called(x)) + '</span>' + (vm && x.body && (exp !== id || !phone()) ? '<span class="tx" dir="auto">' + T.esc(x.body) + '</span>' : '') + '</span><span class="sms-d">' + hm(new Date(x.at)) + (vm && x['new'] ? '<i class="dot" aria-label="Not heard"></i>' : '') + '</span></button>' +
					(exp === id && phone() ? '<div class="sms-ex">' + acts(x, x.status === 'voicemail' ? (vmText(x)) + player(x) : recs(x)) + '</div>' : '');
			});
			if (!last) h = '<p class="sms-none">' + (q ? 'Nothing found.' : tab === 'vm' ? 'No voicemails.' : 'No calls yet. Calls to and from ' + C.num + ' show up here.') + '</p>';
		}
		if ((tab === 'recents' || tab === 'vm') && !finding) h = phTop() + h;
		if (h !== lastTab) { lastTab = h; li.innerHTML = h; vmShow(); } vfDraw(); if (tab === 'vm' || tab === 'recents') pane();
	}
	function ra(id, p) { return phone() || /^none/.test(p) ? ' aria-expanded="' + (exp === id) + '"' : ' data-w="' + T.esc(p) + '"' + (exp === id && (tab === 'vm' || (p === 'private' ? !open : open === p)) ? ' aria-current="true"' : ''); }
	/* a computer: what is on the right when no page is open: one voicemail, one call without a number, or a word about the tab */
	var lastP = '';
	function pane() {
		if (open || phone() || tab === 'menu') return; if (tab === 'keys') { lastP = ''; $('.sms-main').innerHTML = ''; return; } /* the dialer itself is there */ var x = tab === 'vm' || tab === 'recents' ? (tab === 'vm' ? calls || [] : split(calls || [])).filter(function (c) { return exp === (tab === 'vm' ? 'c' + c.id : rid(c)) && (tab === 'vm' || c.peer === 'private'); })[0] : null, m = $('.sms-main'), old = m.querySelector('.sms-vp'), bx = x && vmBox(x), v = x && x.status === 'voicemail';
		var w = { home: ['Home', 'Choose a person to see everything about them.'], recents: ['Phone', 'Choose a call to see everything with that person.'], people: ['Contacts', 'Choose a person to see their calls and texts.'], vm: ['Voicemail', 'Choose a message to read or hear it.'] }[tab] || ['Chabad Line', 'Calls and texts of ' + C.num + '.'];
		var h = !x ? '<div class="sms-hello sms-vp"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + TB.filter(function (t) { return t[0] === tab; })[0][2] + '"/></svg><h2>' + w[0] + '</h2><p>' + w[1] + '</p></div>' :
			'<div class="sms-vp"><div class="in"><header>' + av(x) + '<div><h2 dir="auto">' + T.esc(label(x)) + '</h2><p>' + (x.name || x.maybe ? T.esc(x.num) + ' · ' : '') + T.esc(stamp(x.at)) + '</p></div>' + (bx ? '<span class="for">For ' + T.esc(bx) + '</span>' : '') + '</header>' + (v ? player(x) + '<div class="wd">' + (vmText(x) || '<p class="full">There is no text for this message.</p>') + '</div>' : '<div class="wd"><p class="full">' + said(x) + '</p></div>' + recs(x)) + acts(x) + '</div></div>';
		if (old && h === lastP) return; var y = old ? old.scrollTop : 0; lastP = h; m.innerHTML = h; m.firstChild.scrollTop = y; vmShow();
	}
	/* a computer: calls and texts with one person, next to their details */
	function hist(d, p) {
		var l = split(d.items || (calls || []).filter(function (x) { return x.peer === p; })).filter(function (x) { return /^(in|out|cal|cin|nte|rem|que|ain)$/.test(x.dir); }).slice().sort(function (a, b) { return new Date(b.at) - new Date(a.at); }), day = '';
		var h = l.slice(0, 40).map(function (x) {
			var call = x.dir === 'cal' || x.dir === 'cin', k = call ? kind(x) : x.dir, t = stamp(x.at).split(' · ')[0], o = ''; if (t !== day) { o = '<h4>' + T.esc(t) + '</h4>'; day = t; }
			if (x.dir === 'ain') return o + '<div class="ai">' + aiHtml(x) + '</div>';
			var ti = call ? said(x) : { 'in': 'Text received', out: 'Text sent', nte: 'Note', rem: 'Reminder to call', que: 'Text to be sent' }[k], by = !call && x.by ? ' · ' + (x.mine ? 'You' : T.esc(x.by)) : '', n = (x.media || []).length;
			return o + '<div data-ev="' + (call ? rid(x) : '') + '" class="ev ' + k + (call && exp === rid(x) && tab === 'recents' ? ' on' : '') + '"><i>' + (call ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + AR[rkind(x)] + '"/></svg>' : ic(k === 'nte' ? 'note' : k === 'rem' ? 'bell' : 'chat')) + '</i><div><b>' + ti + by + '</b>' + (call ? (k === 'vm' ? vmText(x) + player(x) : recs(x) + links(x)) + (HM ? HM.subj(x) : '') : (x.body ? '<p dir="auto">' + T.esc(x.body) + '</p>' : '') + (n && (k === 'in' || k === 'out') ? '<p>' + (n > 1 ? n + ' pictures or files' : 'A picture or file') + '</p>' : '')) + '</div><time>' + hm(new Date(x.at)) + '</time></div>';
		}).join('');
		return '<section class="his"><h3>Calls and texts</h3>' + (waits().some(function (x) { return x.peer === p; }) ? '<button type="button" class="sms-wt" data-a="wdone" data-p="' + T.esc(p) + '"><span>Needs follow-up</span><em>Mark as done</em></button>' : '') + (h || '<p class="sms-none">' + (d.items ? 'Nothing yet.' : 'Loading…') + '</p>') + (l.length > 40 ? '<button type="button" class="all" data-a="ms" data-p="' + T.esc(p) + '">Open the whole conversation</button>' : '') + '</section>';
	}
	if (window.matchMedia) { var mqV = matchMedia('(max-width: 782px)'); if (mqV.addEventListener) mqV.addEventListener('change', function () { if (vf) { vmStop(); vfGone(); } if (root) drawTabs(); if (!root || tab === 'menu') return; lastTab = ''; if (open) { drawList(); if (detail && redraw) redraw(); } else route(); }); }
	/* Recents, like Samsung's Phone app (One UI 9): an arrow, the name, the time; a tapped call opens as its own card. Calls of one person in a row are together: Name (2) */
	function long(s) { var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), o = []; if (h) o.push(h + (h === 1 ? ' hr' : ' hrs')); if (m) o.push(m + (m === 1 ? ' min' : ' mins')); if (s % 60 && !h || !o.length) o.push(s % 60 + ' sec'); return o.join(' '); }
	function kind(x) { return x.status === 'voicemail' ? 'vm' : x.status === 'missed' ? 'miss' : x.dir === 'cal' ? 'out' : 'inc'; }
	function said(x) { var k = kind(x), n = { 'class': 'class line' + (x.sec ? ', ' + long(x.sec) : ''), calling: 'on the line now', busy: 'busy', noanswer: 'no answer', nogo: 'not connected' }[x.status]; return k === 'vm' ? 'Voicemail, ' + long(x.sec) + (vmBox(x) ? ' · for ' + T.esc(vmBox(x)) : '') : k === 'miss' ? 'Missed call' : (k === 'out' ? 'Outgoing call' : 'Incoming call') + ', ' + (n || (x.dir === 'cin' && x.status !== 'done' ? 'on the line now' : long(x.sec))) + (x.by ? ' · ' + (x.mine ? 'You' : x.by) : ''); }
	var AR = { vm: VMI, out: 'M9 5v2h6.59L4 18.59 5.41 20 17 8.41V15h2V5z', miss: 'M19.59 7L12 14.59 6.41 9H11V7H3v8h2v-4.59l7 7 9-9z', inc: 'M20 5.41L18.59 4 7 15.59V9H5v10h10v-2H8.41z' };
	/* a caller who left a voicemail = two entries: the missed call, and the voicemail. In the list of the server it stays one call. ent: which of the two; rid: its own name on the screen */
	function split(l) {
		var o = []; l.forEach(function (x) {
			var at = x.atvm || (x.status === 'calling' && ((calls || []).filter(function (c) { return c.id === x.id; })[0] || {}).atvm), w = x.media && x.media[0] || {};
			if (x.status === 'calling' && at) o.push(Object.assign({}, x, { status: 'missed', now: at === 1 })); else if (x.dir === 'cin' && x.status === 'voicemail') o.push(Object.assign({}, x, { ent: 'v', at: w.at ? new Date(w.at * 1000).toISOString() : x.at }), Object.assign({}, x, { ent: 'm', status: 'missed', 'new': false })); else o.push(x);
		}); return o;
	}
	function rid(x) { return (x.ent === 'v' ? 'v' : 'c') + x.id; }
	function rkind(x) { return kind(x); }
	function links(x) { // under a missed call: what happened on it, and its voicemail
		if (x.status !== 'missed' || x.dir !== 'cin') return ''; var h = (CM && !C.staff && (x.now || (ln.logfrom && x.at > ln.logfrom)) ? '<button type="button" data-a="cdet" data-id="' + x.id + '">' + ic(x.now ? 'call' : 'info') + (x.now ? 'At the voicemail now' : 'Call details') + '</button>' : '') + (x.ent === 'm' ? '<button type="button" data-a="vmgo" data-id="' + x.id + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + VMI + '"/></svg>Voicemail</button>' : '');
		return h ? '<div class="sms-lk">' + h + '</div>' : '';
	}
	function vmGo(id) { // to the voicemail of this call: on this page when it is here, or the Voicemail tab
		var find = function () { var t = root.querySelector('[data-ev="v' + id + '"]'); if (t) { t.scrollIntoView({ block: 'center' }); t.classList.add('glow'); setTimeout(function () { t.classList.remove('glow'); }, 1800); } return t; }; if (find()) return;
		if (phone()) { if (open || (tab !== 'recents' && tab !== 'vm')) { history.replaceState(null, '', location.pathname); setTab('vm'); route(); } var sh = function () { if (!open && !vf) vfOpen([String(id)], 0, $('.sms-list [data-vs~="' + id + '"]')); }; if (calls && vmFind(id)) sh(); else loadCalls().then(sh); return; }
		history.replaceState(null, '', location.pathname); setTab('vm'); route(); exp = 'c' + id; lastTab = ''; drawList();
	}
	/* a voicemail on a phone: its row in the list grows into the whole screen, and the arrow (or Back, or pulling it down) puts it back into the row. vf: { ids, id, el } */
	var vf = null, vfIn = 'cubic-bezier(.2,.8,.2,1)';
	function vfX() { return vf && vmFind(vf.id); }
	function vfText(x) {
		var o = vf.ids.filter(function (i) { return i !== vf.id; }).map(vmFind).filter(Boolean), at = function (y) { var w = y.media && y.media[0] || {}; return w.at ? w.at * 1000 : y.at; };
		return '<div class="vf-t">' + (vmText(x) || '<p class="full">There is no text for this message.</p>') + '</div>' + (CM && !C.staff && ln.logfrom && x.at > ln.logfrom ? '<div class="sms-lk"><button type="button" data-a="cdet" data-id="' + x.id + '">' + ic('info') + 'Call details</button></div>' : '') +
			(o.length ? '<h3>More from ' + T.esc(x.name || 'this number') + '</h3><div class="vf-o">' + o.map(function (y) { return '<button type="button" data-vf="' + y.id + '"><span dir="auto">' + T.esc(y.body || 'Voicemail, ' + long(y.sec)) + '</span><small>' + (y['new'] ? '<i class="dot" aria-label="Not heard"></i>' : '') + hm(new Date(at(y))) + '</small></button>'; }).join('') + '</div>' : '');
	}
	function vfActs(x) { return acts(x) + (x.wait ? '<button type="button" class="sms-dn1" data-a="wdone" data-p="' + T.esc(x.peer) + '">Mark as done</button>' : ''); }
	function vfHtml(x) {
		var w = x.media && x.media[0] || {}, bx = vmBox(x);
		return '<div class="vf-b"><button type="button" class="sms-ib" data-vf="x" aria-label="Close" title="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.410 8.590L12 13.170l4.590-4.580L18 10l-6 6-6-6z"/></svg></button></div><header><div><h2 dir="auto"><span>' + T.esc(label(x)) + '</span></h2><p>' + (x.name || x.maybe ? T.esc(x.num) + '<br>' : '') + T.esc(stamp(w.at ? w.at * 1000 : x.at)) + (bx ? ' · for ' + T.esc(bx) : '') + '</p></div>' + av(x) + '</header><div class="vf-s">' + vfText(x) + '</div><div class="vf-d">' + player(x) + '<div class="vf-a">' + vfActs(x) + '</div></div>';
	}
	function vfDraw() { // new words or an answered call, while it is open: only the part that changed
		if (!vf || vf.end) return; var x = vfX(); if (!x) return; [['.vf-s', vfText(x)], ['.vf-a', vfActs(x)]].forEach(function (p) { if (vf['h' + p[0]] !== p[1]) { if (vf['h' + p[0]] != null) vf.el.querySelector(p[0]).innerHTML = p[1]; vf['h' + p[0]] = p[1]; } });
	}
	function vfMove(row, back, done) { // the row and the full screen are one thing: the name and the words travel, the rest comes and goes
		var el = vf.el, q = function (s) { return el.querySelector(s); }, R = root.getBoundingClientRect(), r = row && row.getBoundingClientRect(), quick = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches, t = quick || !el.animate ? 1 : back ? 300 : 400, l = [], tr = el.style.transform || 'none';
		if (r && (!r.height || r.bottom < R.top + 40 || r.top > R.bottom - 60)) r = null; el.getAnimations && el.getAnimations({ subtree: true }).forEach(function (a) { a.cancel(); });
		var go1 = function (e, a, b, o) { if (!e || !e.animate) return; var k = back ? [b, a] : [a, b]; l.push(e.animate(k, Object.assign({ duration: t, easing: vfIn, fill: 'both' }, o || {}))); };
		if (!r) { go1(el, { transform: 'translateY(100%)' }, { transform: back ? tr : 'none' }); } else {
			go1(el, { clipPath: 'inset(' + (r.top - R.top) + 'px ' + (R.right - r.right) + 'px ' + (R.bottom - r.bottom) + 'px ' + (r.left - R.left) + 'px round 20px)' }, { clipPath: 'inset(0px 0px 0px 0px round ' + (back && tr !== 'none' ? 28 : 0) + 'px)' }); if (back && tr !== 'none') l.push(el.animate([{ transform: tr }, { transform: 'none' }], { duration: t, easing: vfIn, fill: 'both' }));
			el.style.transform = ''; el.classList.add('mv'); var g = row.cloneNode(true), nb = row.querySelector('b'), tb = row.querySelector('em, .tx'), n = q('h2 span'), x = q('.vf-t'); g.className += ' vf-g'; g.removeAttribute('data-r'); g.removeAttribute('data-vs'); g.setAttribute('aria-hidden', 'true'); g.tabIndex = -1; g.style.cssText = 'top:' + (r.top - R.top) + 'px;left:' + (r.left - R.left) + 'px;width:' + r.width + 'px;height:' + r.height + 'px'; el.appendChild(g); [g.querySelector('b'), g.querySelector('em, .tx')].forEach(function (e) { if (e) e.style.visibility = 'hidden'; }); go1(g, { opacity: 1 }, { opacity: 0 }, { duration: t * .45, delay: back ? t * .55 : 0 });
			var fly = function (e, f, fade) { if (!e || !f) return; var a = f.getBoundingClientRect(), b = e.getBoundingClientRect(), s = parseFloat(getComputedStyle(f).fontSize) / parseFloat(getComputedStyle(e.querySelector('p') || e).fontSize); go1(e, { transform: 'translate(' + (a.left - b.left) + 'px,' + (a.top - b.top) + 'px) scale(' + s + ')', opacity: fade ? .35 : 1 }, { transform: 'none', opacity: 1 }); };
			fly(n, nb); if (q('.vf-s').scrollTop < 8) fly(x, tb, 1); else go1(x, { opacity: 0 }, { opacity: 1 });
			['.vf-b', 'header p', 'header .sms-av', '.vf-s .sms-lk', '.vf-s h3', '.vf-o'].forEach(function (s) { go1(q(s), { opacity: 0 }, { opacity: 1 }, { duration: t * .6, delay: back ? 0 : t * .3, easing: 'ease' }); }); go1(q('.vf-d'), { opacity: 0, transform: 'translateY(56px)' }, { opacity: 1, transform: 'none' }, { duration: t * (back ? .7 : .9), delay: back ? 0 : t * .1 });
		}
		var end = function () { if (g) g.remove(); el.classList.remove('mv'); l.forEach(function (a) { if (!back) a.cancel(); }); done && done(); }, me = vf; setTimeout(function () { if (vf === me) end(); }, t + 20);
	}
	function vfOpen(ids, id, row, still) {
		vfGone(); vmStop(); vf = { ids: ids.map(String), id: String(id || ids[0]) }; var x = vfX(); if (!x) { vf = null; return; }
		var el = vf.el = document.createElement('div'); el.className = 'vf'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true'); el.setAttribute('aria-label', 'Voicemail from ' + label(x)); el.innerHTML = vfHtml(x); root.appendChild(el); vfDraw(); vmShow(); $('.sms-side').inert = true; vfPull(el);
		if (!still) { history.pushState({ vf: vf.ids.join(' ') }, '', location.href); vfMove(row); } el.querySelector('[data-vf=x]').focus({ preventScroll: true });
	}
	function vfPick(id) { var s = vf && vf.el; if (!s) return; vmStop(); vf.id = id; vf['h.vf-s'] = vf['h.vf-a'] = null; s.innerHTML = vfHtml(vfX()); vfDraw(); vmShow(); ['h2', '.vf-s', '.vf-d'].forEach(function (q) { var e = s.querySelector(q); if (e.animate) e.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 180 }); }); }
	function vfGone() { if (!vf) return; vf.el.remove(); vf = null; $('.sms-side').inert = false; }
	function vfShut(gone) { // gone: Back was used, the address is already right
		if (!vf || vf.end) return; vf.end = 1; vmStop(); var i = vf.ids[0]; if (!gone && history.state && history.state.vf) history.back(); var row = $('.sms-list [data-vs~="' + i + '"]'); vfMove(row, true, function () { vfGone(); row = $('.sms-list [data-vs~="' + i + '"]'); if (row) row.focus({ preventScroll: true }); });
	}
	function vfPull(el) { // pulled down with a finger: it follows, and far enough it goes back into the list
		var s = null, d = 0; el.addEventListener('touchstart', function (e) { var b = el.querySelector('.vf-s'); s = e.touches.length === 1 && !e.target.closest('input') && !(b.contains(e.target) && b.scrollTop > 0) ? [e.touches[0].clientX, e.touches[0].clientY, Date.now()] : null; d = 0; }, { passive: true });
		el.addEventListener('touchmove', function (e) { if (!s || !vf || vf.end) return; var y = e.touches[0].clientY - s[1], x = Math.abs(e.touches[0].clientX - s[0]); if (!d && (y < 10 || x > y)) { if (y < -10 || x > 14) s = null; return; } if (e.cancelable) e.preventDefault(); d = Math.max(1, y - 10); el.style.transform = 'translateY(' + d * .7 + 'px) scale(' + Math.max(.9, 1 - d / 4000) + ')'; el.classList.add('pull'); }, { passive: false });
		var up = function () { if (!s || !d || !vf || vf.end) { s = null; return; } var fast = d / (Date.now() - s[2]) > .6; s = null; if (d > 120 || (fast && d > 40)) { vfShut(); return; } var f = el.style.transform; el.style.transform = ''; el.classList.remove('pull'); if (el.animate) el.animate([{ transform: f }, { transform: 'none' }], { duration: 220, easing: vfIn }); d = 0; }; el.addEventListener('touchend', up); el.addEventListener('touchcancel', up);
	}
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && vf && !document.querySelector('.sms-dlg, .sms-pop')) vfShut(); });
	window.addEventListener('hashchange', function () { if (vf && location.hash) { vmStop(); vfGone(); } }); // to the conversation, the details …
	window.addEventListener('popstate', function (e) { var v = e.state && e.state.vf; if (v && !vf && !location.hash) setTimeout(function () { if (!vf && !open && phone() && history.state && history.state.vf === v) vfOpen(v.split(' '), 0, null, true); }, 0); /* … and Back from there shows it again */ else if (!v && vf && !location.hash) vfShut(true); });
	function waits() { return (calls || []).filter(function (x) { return x.wait; }); } // missed calls and voicemails nobody answered since (report.php)
	function waitDone(p) { var w = waits().filter(function (x) { return x.peer === p; })[0]; if (w) w.wait = false; if (cflt === 'wait') { exp = null; if (!waits().length) cflt = ''; } lastTab = ''; drawList(); var post = function (on) { return T.api('sms/done', { method: 'POST', body: fd({ peer: p, on: on }) }); }; post(1).then(function () { if (HM) HM.load(true); T.toast('Marked as done.', 'Undo', function () { post(0).then(loadCalls).catch(err); }); }).catch(function (x) { err(x); loadCalls(); }); }
	function recents(l, q) {
		var g = [], h = '', day = ''; l.forEach(function (x) { var d = stamp(x.at).split(' · ')[0], k = kind(x), two = /^(vm|miss)$/, i = g.length - 1, p = g[i], same = function (y) { return y && y.d === d && y.x.peer === x.peer && x.peer !== 'private'; }; if (same(p) && kind(p.x) !== k && two.test(k) && two.test(kind(p.x))) p = g[i - 1]; /* missed calls and voicemails of one person in a row: one group of each */ if (same(p) && kind(p.x) === k) p.l.push(x); else g.push({ d: d, x: x, l: [x] }); });
		g.forEach(function (y, i) {
			var x = y.x, id = rid(x), k = kind(x), op = phone() && y.l.some(function (z) { return exp === rid(z); }), nw = y.d !== day, n = y.l.length > 1 ? ' (' + y.l.length + ')' : '', ar = '<i class="ar ' + k + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + AR[k] + '"/></svg></i>', p = T.esc(x.peer);
			if (nw) { h += (i ? '</div>' : '') + '<div class="sms-sec">' + T.esc(y.d) + '</div>' + (op ? '' : '<div class="sms-rc">'); day = y.d; }
			if (!op) { h += '<button type="button" class="sms-rw" data-r="' + id + '"' + (k === 'vm' ? ' data-vs="' + y.l.map(function (z) { return z.id; }).join(' ') + '"' : '') + ra(id, x.peer) + ' aria-label="' + T.esc(label(x) + n + ', ' + said(x) + ', ' + hm(new Date(x.at))) + '">' + ar + '<b dir="auto">' + T.esc(label(x)) + n + '</b>' + (k === 'vm' && y.l.some(function (z) { return z['new']; }) ? '<i class="dot" aria-label="Not heard"></i>' : '') + '<span>' + hm(new Date(x.at)) + '</span>' + (x.now ? '<em>At the voicemail now</em>' : k === 'vm' ? '<em dir="auto">' + T.esc(x.body || said(x)) + '</em>' : '') + '</button>'; return; }
			var b = function (a, c, i1, l1) { return '<button type="button" class="' + c + '" data-a="' + a + '" data-p="' + p + '" aria-label="' + l1 + '" title="' + l1 + '">' + i1 + '</button>'; }, us = x.peer.charAt(0) === '+';
			h += (nw ? '' : '</div>') + '<div class="sms-rc op"><button type="button" class="hd" data-r="' + (exp || id) + '" aria-expanded="true"><b dir="auto">' + T.esc(label(x)) + n + '</b></button>' + (x.name || x.maybe ? av(x) : '') + (us && (x.name || x.maybe) ? '<button type="button" class="nu" data-a="nf" data-p="' + p + '" aria-label="Details of ' + T.esc(x.num) + '">' + T.esc(x.num) + '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 6L8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z"/></svg></button>' : '') +
				y.l.map(function (z) { return '<div data-ev="' + rid(z) + '"><p class="ln ' + k + '">' + ar + said(z) + '</p><p class="hr">' + hm(new Date(z.at)) + '</p>' + (k === 'vm' ? vmText(z) + player(z) : recs(z) + links(z)) + (HM ? HM.subj(z) : '') + '</div>'; }).join('') +
				(us ? '<div class="rb">' + b('cl', 'c1', ic('call'), 'Call') + b('ms', 'c2', ic('chat'), 'Message') + '<a class="c3" href="' + waUrl(x.peer) + '" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp" title="WhatsApp">' + ic('wa') + '</a>' + (+ln.notes ? b('nt', '', ic('note'), 'Add note') : '') + (+ln.remind ? b('rm', '', ic('bell'), 'Remind me to call') : '') + b('nf', '', '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6a1.5 1.5 0 1 0 0 .01zM8 5.2h13v1.7H8zM4 12a1.5 1.5 0 1 0 0 .01zM8 11.2h13v1.7H8zM4 18a1.5 1.5 0 1 0 0 .01zM8 17.2h13v1.7H8z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>', 'Details') + '</div>' + (y.l.some(function (z) { return z.wait; }) ? '<button type="button" class="sms-dn1" data-a="wdone" data-p="' + p + '">Mark as done</button>' : '') : '<p class="hr">The number is hidden.</p>') + '</div>' + (us && !x.name && !C.staff ? '<div class="sms-tl">' + whoBtns(x).replace(/<i>.*?<\/i>/g, '') + '</div>' : '') + '<div class="sms-rc">';
		});
		var wn = waits().length; return h ? (wn && !q && !arch ? '<button type="button" class="sms-wt" data-a="waits"><span>' + (cflt === 'wait' ? '<b>Needs follow-up</b>' : '<b>' + wn + (wn === 1 ? ' person' : ' people') + '</b> to follow up with') + '</span><em>' + (cflt === 'wait' ? 'Show all calls' : 'Show') + '</em></button>' : '') + (h + '</div>').replace(/<div class="sms-rc"><\/div>/g, '') : '';
	}
	function vmBox(x) { return x.media && x.media[0] && x.media[0].box || ''; } // the number of the menu they chose
	function vmText(x) { return x.body ? '<p class="full" dir="auto">' + T.esc(x.body) + '</p>' : x.media[0] && x.media[0].none ? '<p class="full">No words were heard.</p>' : Date.now() - new Date(x.at) < 9e5 ? '<p class="full">The text is on its way…</p>' : ''; }
	/* the voicemail player: one sound at a time; the buttons on the screen only show and steer it, so a redraw never stops it */
	var vp = null, SP = [1, 1.25, 1.5, 2, 0.75];
	function vmFind(id) { var f = function (x) { return String(x.id) === String(id).split('r')[0]; }; return (calls || []).filter(f)[0] || (cur && cur.items || []).filter(f)[0] || null; }
	function player(x, nm) {
		var sk = function (d) { return '<button type="button" data-v="' + (d < 0 ? 'back' : 'fwd') + '" aria-label="' + (d < 0 ? 'Back' : 'Ahead') + ' 5 seconds"><svg viewBox="0 0 24 24" aria-hidden="true"><path' + (d > 0 ? ' transform="matrix(-1 0 0 1 24 0)"' : '') + ' d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/><text x="12" y="15.6" text-anchor="middle" font-size="7.5" font-weight="700">5</text></svg></button>'; };
		return '<div class="sms-pl" data-vm="' + x.id + '" data-sec="' + x.sec + '" role="group" aria-label="' + (nm || 'Voicemail') + '"><input type="range" min="0" max="1000" value="0" step="1" aria-label="Position"><div class="tm"><span>0:00</span><span>' + clock(x.sec) + '</span></div><div class="ct"><button type="button" class="sp" data-v="speed" aria-label="Speed">1×</button>' + sk(-1) + '<button type="button" class="pp" data-v="play" aria-label="Play"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></button>' + sk(1) +
			'<button type="button" data-v="share" aria-label="Share"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7c.05-.23.09-.46.09-.7s-.04-.47-.09-.7l7.05-4.11c.54.5 1.25.81 2.04.81 1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3c0 .24.04.47.09.7L8.04 9.81C7.5 9.31 6.79 9 6 9c-1.66 0-3 1.34-3 3s1.34 3 3 3c.79 0 1.5-.31 2.04-.81l7.12 4.16c-.05.21-.08.43-.08.65 0 1.61 1.31 2.92 2.92 2.92s2.92-1.31 2.92-2.92-1.31-2.92-2.92-2.92z"/></svg></button></div></div>';
	}
	function speed() { var s = +store('cbs-speed'); return SP.indexOf(s) > -1 ? s : 1; }
	function vmLen(e) { var a = vp && vp.a; return a && vp.id === e.dataset.vm && isFinite(a.duration) && a.duration > 0 ? a.duration : +e.dataset.sec || 1; }
	function vmShow() {
		root.querySelectorAll('.sms-pl').forEach(function (e) {
			var me = vp && vp.id === e.dataset.vm, a = me ? vp.a : null, len = vmLen(e), at = me ? (vp.drag != null ? vp.drag : a && a.src ? a.currentTime : 0) : 0, on = !!(a && !a.paused && !a.ended), i = e.querySelector('input'), p = e.querySelector('.pp'), k = on ? 'on' : me && vp.wait ? 'wait' : '';
			i.value = Math.round(at / len * 1000); i.style.setProperty('--p', Math.min(100, at / len * 100) + '%'); i.setAttribute('aria-valuetext', clock(Math.floor(at)) + ' of ' + clock(Math.round(len)));
			var s = e.querySelectorAll('.tm span'); s[0].textContent = clock(Math.floor(at)); s[1].textContent = clock(Math.round(len)); e.querySelector('.sp').textContent = speed() + '×';
			if (p.dataset.k !== k) { p.dataset.k = k; p.setAttribute('aria-label', on ? 'Pause' : 'Play'); p.classList.toggle('wait', k === 'wait'); p.querySelector('path').setAttribute('d', on ? 'M6 19h4V5H6v14zm8-14v14h4V5h-4z' : 'M8 5v14l11-7z'); }
		});
	}
	function vmStop() { if (vp && vp.a) vp.a.pause(); }
	function vmBlob(id) { // fetched once; the server marks it heard
		if (pic['b' + id]) return Promise.resolve(pic['b' + id]);
		if (id.charAt(0) === 'k') return T.blob('sms/class?sound=' + id.slice(1)).then(function (b) { pic['b' + id] = b; return b; }, function () { throw new Error('The recording could not be loaded. Please try again.'); });
		if (id.indexOf('r') > 0) return T.blob('sms/recording?id=' + id.replace('r', '&n=')).then(function (b) { pic['b' + id] = b; return b; }, function () { throw new Error('The recording could not be loaded. Please try again.'); });
		return T.blob('sms/voicemail?id=' + id).then(function (b) { pic['b' + id] = b; var x = (calls || []).filter(function (c) { return String(c.id) === id; })[0]; if (x && x['new']) { x['new'] = false; C.vm = Math.max(0, (C.vm || 1) - 1); if (C.vmn) C.vmn--; lastTab = ''; drawList(); } return b; }, function () { throw new Error('The voicemail could not be loaded. Please try again.'); });
	}
	function vmGet(id) { // the sound, ready to play
		if (vp && vp.id === id && vp.ready) return vp.ready;
		vmStop(); var me = vp = { id: id, a: new Audio(), drag: null, wait: true }; vmShow();
		['timeupdate', 'play', 'pause', 'ended', 'loadedmetadata', 'seeked'].forEach(function (n) { me.a.addEventListener(n, function () { if (vp === me) vmShow(); }); });
		me.ready = vmBlob(id).then(function (b) { return new Promise(function (ok, no) { me.a.onloadedmetadata = function () { me.wait = false; ok(me); }; me.a.onerror = function () { no(new Error('This could not be played.')); }; me.a.src = URL.createObjectURL(b); }); });
		me.ready.catch(function () { if (vp === me) { vp = null; vmShow(); } }); return me.ready;
	}
	function vmDo(id, what) {
		if (what === 'speed') { store('cbs-speed', SP[(SP.indexOf(speed()) + 1) % SP.length]); if (vp && vp.a) vp.a.playbackRate = speed(); vmShow(); return; }
		if (what === 'share') return vmShare(id);
		if (what === 'play' && vp && vp.id === id && vp.a && !vp.a.paused) { vp.a.pause(); return; }
		vmGet(id).then(function (v) {
			var a = v.a, len = isFinite(a.duration) ? a.duration : 0; if (vp !== v) return;
			if (what === 'back') a.currentTime = Math.max(0, a.currentTime - 5);
			if (what === 'fwd') a.currentTime = Math.min(len || a.currentTime + 5, a.currentTime + 5);
			if (what === 'play') { if (a.ended) a.currentTime = 0; a.playbackRate = speed(); return a.play(); } vmShow();
		}).catch(function (e) { T.toast(e.name === 'NotAllowedError' ? 'Tap play again.' : e.message); });
	}
	function vmShare(id) { // the phone's own share menu, with the sound itself; without one, it is downloaded
		var ks = id.charAt(0) === 'k' && kl ? kl.items.filter(function (y) { return 'k' + y.id === id; })[0] : null, x = ks || vmFind(id); if (!x) return; var who = ks ? ks.title : label(x.num ? x : known(open)), kind = ks ? 'Class' : id.indexOf('r') > 0 ? 'Call with' : 'Voicemail', d = new Date(ks ? ks.at * 1000 : x.at);
		vmBlob(id).then(function (b) {
			var n = kind + ' ' + who.replace(/[\\\/:*?"<>|]+/g, '') + ' ' + d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) + '.mp3', f = new File([b], n, { type: 'audio/mpeg' });
			if (navigator.canShare && navigator.canShare({ files: [f] })) return navigator.share({ files: [f], title: ks ? who : (kind === 'Voicemail' ? 'Voicemail from ' : 'Call with ') + who }).catch(function (e) { if (e.name === 'AbortError') return; if (e.name === 'NotAllowedError') { T.toast('It is ready. Tap Share again.'); return; } throw e; });
			var l = document.createElement('a'); l.href = URL.createObjectURL(b); l.download = n; document.body.appendChild(l); l.click(); l.remove(); T.toast('Downloaded.');
		}).catch(function (e) { T.toast(e.message || 'It could not be shared.'); });
	}
	function vmOn() {
		root.addEventListener('click', function (e) { var b = e.target.closest('.sms-pl [data-v]'); if (b) vmDo(b.closest('.sms-pl').dataset.vm, b.dataset.v); });
		root.addEventListener('input', function (e) { if (!e.target.matches('.sms-pl input')) return; var p = e.target.closest('.sms-pl'), id = p.dataset.vm; var at = e.target.value / 1000 * vmLen(p); vmGet(id).then(function (v) { if (v.a && vp === v && v.drag != null) { v.a.currentTime = v.drag / v.old * (isFinite(v.a.duration) ? v.a.duration : v.old); if (!v.hold) v.drag = null; vmShow(); } }).catch(err); vp.drag = at; vp.old = vmLen(p); vp.hold = true; vmShow(); });
		root.addEventListener('change', function (e) { if (e.target.matches('.sms-pl input') && vp) { vp.hold = false; vp.ready.then(function (v) { v.drag = null; vmShow(); }).catch(function () {}); } });
	}
	/* how to call (Settings, kept on this device): carrier = the phone's dialer, net = inside the app, ask = choose at every call */
	function coarse() { return matchMedia('(pointer: coarse)').matches; }
	function how() { if (C.staff) return 'net'; var h = store('cbs-calls'); return h === 'net' || (h === 'carrier' && coarse()) ? h : 'ask'; }
	function callPop(bt, p, all) {
		if (!p || p.charAt(0) !== '+') return; var h = all ? 'ask' : how();
		if (h === 'carrier') return dial(p); if (h === 'net') return talk(p, true);
		pop(bt, [coarse() ? ['Phone call from ' + C.num, function () { dial(p); }] : null, ['Internet call from ' + C.num, function () { talk(p); }], ['Call from my own number', function () { location.href = 'tel:' + p; }]]);
	}
	/* keypad */
	var KL = { 2: 'ABC', 3: 'DEF', 4: 'GHI', 5: 'JKL', 6: 'MNO', 7: 'PQRS', 8: 'TUV', 9: 'WXYZ', 0: '+' };
	function keysHtml() {
		return '<div class="sms-hits"></div><div class="sms-kb0"><div class="sms-num" role="textbox" aria-label="Phone number" aria-readonly="true"></div><div class="sms-kw"><span dir="auto"></span><button type="button" class="sms-addn" data-kx="add" hidden>Add to contacts</button></div><div class="sms-pad">' + '123456789*0#'.split('').map(function (n) { return '<button type="button" data-kn="' + n + '"' + (n === '*' ? ' aria-label="Star"><svg class="ks" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M5.1 8l13.8 8M18.9 8L5.1 16" fill="none" stroke="currentColor" stroke-width="2.1"/></svg>' : n === '#' ? ' aria-label="Pound"><b>#</b>' : '><b>' + n + '</b><small>' + (KL[n] || '&nbsp;') + '</small>') + '</button>'; }).join('') +
			'<button type="button" data-kx="text" aria-label="Send a message">' + ic('chat') + '</button><button type="button" class="go" data-kx="go" aria-label="Call">' + ic('call') + '</button><button type="button" data-kx="del" aria-label="Delete">' + '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 3H7c-.69 0-1.23.35-1.59.88L0 12l5.41 8.11c.36.53.9.89 1.59.89h15c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-3 12.59L17.59 17 14 13.41 10.41 17 9 15.59 12.59 12 9 8.41 10.41 7 14 10.59 17.59 7 19 8.41 15.41 12 19 15.59z"/></svg></button></div></div><button type="button" class="sms-kup sms-khide" data-a="dback" aria-label="Hide the keypad"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + [1.6, 6.1, 10.6].map(function (y) { return [4.6, 10.4, 16.2].map(function (x) { return 'M' + x + ' ' + y + 'a1.6 1.6 0 1 0 3.2 0a1.6 1.6 0 1 0-3.2 0z'; }).join(''); }).join('') + 'M12 22.6l-5-5 1.4-1.4 3.6 3.6 3.6-3.6 1.4 1.4z"/></svg></button><button type="button" class="sms-kup" data-kx="up" aria-label="Show the keypad"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + KP + '"/></svg></button><button type="button" class="sms-kup sms-ktop" data-kx="top" aria-label="Back to the top"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5.5h12M6 16l6-6 6 6" fill="none" stroke="currentColor" stroke-width="2"/></svg></button>';
	}
	/* the sound of a key: the two notes of a real phone, soft, as long as the finger is down */
	var snd = null, HZ = { r: [697, 770, 852, 941], c: [1209, 1336, 1477] };
	function kset(k) { var v = store('cbs-' + k); return v == null ? k !== 'kopen' : v === '1'; } // how the keypad behaves, on this phone
	function beepOn() { if (!kset('ksnd') || live) return null; try { if (!snd) snd = new (window.AudioContext || window.webkitAudioContext)({ latencyHint: 'interactive' }); if (snd.state !== 'running') snd.resume(); } catch (x) { snd = null; } return snd; }
	function beep(n) {
		var c = beepOn(), i = '123456789*0#'.indexOf(n); if (!c || i < 0) return function () {}; var g = c.createGain(), t = c.currentTime, end = 0, o = [HZ.r[Math.floor(i / 3)], HZ.c[i % 3]].map(function (f, k) { var x = c.createOscillator(), v = c.createGain(); x.frequency.value = f; v.gain.value = k ? .8 : 1; x.connect(v); v.connect(g); x.start(t); x.stop(t + 1.2); return x; });
		g.gain.setValueAtTime(0, t); g.gain.linearRampToValueAtTime(.075, t + .006); g.connect(c.destination);
		return function () { if (end) return; end = Math.max(c.currentTime, t + .11); g.gain.setValueAtTime(.075, end); g.gain.linearRampToValueAtTime(0, end + .05); o.forEach(function (x) { try { x.stop(end + .06); } catch (y) {} }); };
	}
	/* speed dial: 2 to 9, kept on this phone; holding the key calls */
	function sdGet() { try { return JSON.parse(store('cbs-speed')) || {}; } catch (x) { return {}; } }
	function speedDlg(n) {
		var x = box('Speed dial', '<div class="sd-b"></div><div class="row"><button type="button" class="done" data-d="x">Done</button></div>'), b = x[0].querySelector('.sd-b'), at = n || '';
		var draw = function () {
			var s = sdGet(); if (!at) { b.innerHTML = '<p>Hold a key on the keypad to call.</p>' + '23456789'.split('').map(function (k) { var p = s[k], y = p && known(p); return '<div class="sd-r"><button type="button" data-sd="' + k + '"><i>' + k + '</i><span dir="auto"' + (p ? '' : ' class="no"') + '>' + (p ? T.esc(y.name || y.num) : 'Choose a person') + '</span></button>' + (p ? '<button type="button" class="sms-ib" data-sx="' + k + '" aria-label="Remove ' + T.esc(y.name || y.num) + '">' + ic('close') + '</button>' : '') + '</div>'; }).join(''); return; }
			b.innerHTML = '<label>Who is on ' + at + '?<input type="text" autocomplete="off" placeholder="Name or number"></label><div class="sd-l"></div>'; b.querySelector('input').focus(); list('');
		}, list = function (q) {
			var d = q.replace(/\D/g, ''), l = q ? keysFind(q) : (ppl || []).filter(function (y) { return y.peer.charAt(0) === '+'; }), me = num(q); l = l.slice(0, 30);
			b.querySelector('.sd-l').innerHTML = l.map(function (y) { return '<button type="button" class="sms-row" data-sp="' + T.esc(y.peer) + '">' + av(y) + '<span class="sms-t"><b dir="auto">' + T.esc(label(y)) + '</b><span>' + T.esc(y.num) + '</span></span></button>'; }).join('') || (me ? '<button type="button" class="sms-row" data-sp="' + T.esc(me) + '"><span class="sms-t"><b>' + T.esc(known(me).num) + '</b></span></button>' : '<p>' + (d.length > 6 ? 'Type a full phone number.' : 'No one in your contacts matches.') + '</p>');
		};
		b.addEventListener('input', function (e) { list(e.target.value.trim()); }); x[0].addEventListener('submit', function (e) { e.preventDefault(); });
		b.addEventListener('click', function (e) { var y = e.target.closest('button'), s = sdGet(); if (!y) return; if (y.dataset.sd) at = y.dataset.sd; if (y.dataset.sx) { delete s[y.dataset.sx]; store('cbs-speed', JSON.stringify(s)); } if (y.dataset.sp) { s[at] = y.dataset.sp; store('cbs-speed', JSON.stringify(s)); at = ''; } draw(); }); draw();
	}
	function keysMenu(bt) {
		var leave = function () { if (history.state && history.state.dial) history.replaceState(null, '', location.href); }, sw = function (l, k) { return [(kset(k) ? '✓  ' : '') + l, function () { var v = kset(k); store('cbs-' + k, v ? '0' : '1'); T.toast(l + (v ? ' is off.' : ' is on.')); }]; }, p = num(dialed), set = function (v) { dialed = v.slice(0, 20); drawKeys(); };
		pop(bt, [dialed ? ['Copy number', function () { copy(fmt(dialed), 'Number copied.'); }] : navigator.clipboard && navigator.clipboard.readText ? ['Paste a number', function () { navigator.clipboard.readText().then(function (t) { t = t.trim(); if (/^[\d\s().+*#-]{3,24}$/.test(t)) set(t.replace(/[^\d+*#]/g, '')); else T.toast('No number was copied.'); }).catch(function () { T.toast('Allow the app to see what you copied, then try again.'); }); }] : null, p && !C.staff && +ln.remind ? ['Remind me to call', function () { timeDlg('call', p); }] : null, 0,
			['Speed dial numbers', function () { speedDlg(); }], sw('Open to keypad', 'kopen'), 0, ['Voicemail', function () { leave(); setTab('vm'); }], C.staff ? null : ln.now !== 'quiet' && paused() ? ['Resume calls', function () { pause(0); }] : ['Pause calls', function () { mnGo('pause'); }], ['Call settings', function () { if (C.staff) { came = true; location.hash = 'settings'; } else { came = setDeep = true; location.hash = 'settings/calls'; } }]]);
	}
	function keypadHtml(row, bt) { // Settings, Calls: how the keypad on this phone behaves
		var sw = function (k, t, s) { return row('label class="sms-op"', t, s, '<input type="checkbox" role="switch" data-ks="' + k + '"' + (kset(k) ? ' checked' : '') + '>'); }, n = Object.keys(sdGet()).length;
		return '<h3>Keypad</h3><div class="sms-card">' + bt('speed', 'Speed dial numbers', n ? n + (n === 1 ? ' person. ' : ' people. ') + 'Hold a key to call.' : 'Hold a key from 2 to 9 to call someone.') + sw('kopen', 'Open to keypad', 'Phone opens on the keypad, not on the list of calls.') + sw('ksnd', 'Keypad sounds') + (navigator.vibrate ? sw('kvib', 'Vibrate when I tap a key') : '') + '</div>';
	}
	function blockDlg() {
		var x = box('Block a number', '<label>Phone number<input type="tel" autocomplete="off"></label><p class="sms-hint">Their calls hear a busy signal and their texts stay hidden.</p>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Block</button></div>'), f = x[0], i = f.querySelector('input'), b = f.querySelector('.sms-bad'); i.focus();
		f.addEventListener('submit', function (e) { e.preventDefault(); var p = num(i.value); if (!p) { b.textContent = 'Type a full phone number.'; b.hidden = false; return; } x[1](); block(p, true); });
	}
	function fmt(v) { var d = v.replace(/\D/g, ''); if (/[*#+]/.test(v) || d.length < 4 || d.length > 11 || (d.length === 11 && d.charAt(0) !== '1')) return v; var o = d.length === 11 ? '1 ' : ''; if (o) d = d.slice(1); return o + (d.length < 8 && !o ? d.slice(0, 3) + '-' + d.slice(3) : '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + (d.length > 6 ? '-' + d.slice(6) : '')); }
	function t9(n) { return n.toLowerCase().replace(/[a-z]/g, function (c) { return '22233344455566677778889999'.charAt(c.charCodeAt(0) - 97); }); }
	/* what was typed, inside a number or in the letters of a name: from where to where, to show it in blue */
	function digAt(n, d) { var p = [], t = ''; for (var i = 0; i < n.length; i++) if (/\d/.test(n.charAt(i))) { p.push(i); t += n.charAt(i); } var k = t.indexOf(d); if (k < 0 && d.charAt(0) === '1' && d.length > 1) { d = d.slice(1); k = t.indexOf(d) ? -1 : 0; } return k < 0 ? null : [p[k], p[k + d.length - 1] + 1]; }
	function t9At(n, d) { var c = t9(n), p = [], t = '', st = []; for (var i = 0; i < c.length; i++) if (!/[\s.,-]/.test(c.charAt(i))) { if (!i || /[\s.,-]/.test(c.charAt(i - 1))) st.push(t.length); p.push(i); t += c.charAt(i); } for (var j = 0; j < st.length; j++) if (t.substr(st[j], d.length) === d) return [p[st[j]], p[st[j] + d.length - 1] + 1]; return null; }
	function lit(s, r) { return r ? T.esc(s.slice(0, r[0])) + '<mark>' + T.esc(s.slice(r[0], r[1])) + '</mark>' + T.esc(s.slice(r[1])) : T.esc(s); }
	/* like the Samsung phone: moving the names puts the keypad away, the green button brings it back */
	var kWatch = null;
	function keysDown() { var k = $('.sms-keys'), w = $('.sms-kb0'); if (k.classList.contains('list')) return; w.style.setProperty('--kh', w.offsetHeight + 'px'); k.classList.add('list'); $('.sms-side').classList.add('klist'); kWatch = CH.watch(function () { kWatch = null; keysUp(); }); }
	function keysUp() { var k = $('.sms-keys'); if (kWatch) { var w = kWatch; kWatch = null; w.destroy(); } $('.sms-hits').scrollTop = 0; if (!k.classList.contains('list')) return; k.classList.remove('list'); $('.sms-side').classList.remove('klist'); }
	function drawKeys() {
		var v = dialed, d = v.replace(/\D/g, ''), seen = {}, l = []; $('.sms-num').textContent = fmt(v); if (!phone()) { keysWide(v); return; }
		if (d.length > 1) (items || []).concat(calls || []).filter(function (x) { return x.name; }).concat(ppl || [], items || [], calls || []).forEach(function (x) { // first who you talked to lately, then everyone by name
			if (l.length > 99 || seen[x.peer] || x.peer === 'private') return; var nm = x.name && t9At(x.name, d), nu = digAt(x.num || '', d); if (nm || nu || x.peer.indexOf(d) > -1) { seen[x.peer] = 1; l.push([x, nm, nu]); }
		});
		var h = l.map(function (y) { var x = y[0]; return '<button type="button" class="sms-row" data-kp="' + T.esc(x.peer) + '">' + av(x) + '<b dir="auto">' + (x.name ? lit(x.name, y[1]) : x.maybe ? T.esc(label(x)) : lit(x.num, y[2])) + '</b>' + (x.name || x.maybe ? '<span>' + lit(x.num, y[2]) + '</span>' : '') + '</button>'; }).join(''), e = $('.sms-hits');
		if (e.dataset.d !== d) { e.dataset.d = d; keysUp(); } if (e.innerHTML !== h) e.innerHTML = h; var rh = 52 * Math.min(1.25, parseFloat(getComputedStyle($('.sms-hits')).fontSize) / 16); if (e.clientHeight && !$('.sms-keys').classList.contains('list')) e.style.setProperty('--hr', Math.floor(e.clientHeight / Math.max(1, Math.floor(e.clientHeight / rh))) + 'px'); // whole rows only
		var p = num(v); $('.sms-addn').hidden = !p || !!known(p).name; $('.sms-side').classList.toggle('knew', !$('.sms-addn').hidden); $('.sms-keys').classList.toggle('has', !!v);
	}
	/* a computer: the dialer is the big page on the right, the names are the list on the left: the last calls, or who matches what is typed (a number, its letters, or a name) */
	function keysFind(v) {
		var d = v.replace(/\D/g, ''), q = v.trim().toLowerCase(), abc = /\p{L}/u.test(v), seen = {}, l = []; if (!abc && !d) return l;
		(ppl || []).concat(items || [], calls || []).forEach(function (x) {
			if (l.length > 39 || seen[x.peer] || x.peer.charAt(0) !== '+') return; var n = (x.name || '').toLowerCase(), w = x.name ? t9(x.name).split(/[\s.,-]+/) : [];
			if (abc ? (' ' + n.replace(/[.,-]+/g, ' ')).indexOf(' ' + q) > -1 : x.peer.indexOf(d) > -1 || (d.length > 1 && w.some(function (y, i) { return w.slice(i).join('').indexOf(d) === 0; }))) { seen[x.peer] = 1; l.push(x); }
		}); return l;
	}
	function keysWide(v) {
		var p = num(v), k = p ? known(p) : null, seen = {}, l = v ? keysFind(v) : (calls || []).filter(function (x) { if (seen[x.peer] || x.peer.charAt(0) !== '+') return false; seen[x.peer] = 1; return true; }).slice(0, 30);
		var h = '<div class="sms-sec">' + (v ? 'Matches' : 'Recent') + '</div>' + (l.map(function (x, i) { return '<div class="sms-kr' + (!i && /\p{L}/u.test(v) ? ' on' : '') + '"><button type="button" class="sms-row" data-kp="' + T.esc(x.peer) + '">' + av(x) + '<span class="sms-t"><b dir="auto">' + T.esc(label(x)) + '</b><span>' + (x.name || x.maybe ? T.esc(x.num) : 'Not in contacts') + '</span></span></button><button type="button" class="sms-kc" data-kc="' + T.esc(x.peer) + '" aria-label="Call ' + T.esc(label(x)) + '" title="Call">' + ic('call') + '</button></div>'; }).join('') || '<p class="sms-none">' + (v ? 'No one in your contacts matches.' : calls ? 'No calls yet.' : 'Loading…') + '</p>');
		if (h !== lastTab) { lastTab = h; $('.sms-list').innerHTML = h; }
		$('.sms-hits').innerHTML = ''; $('.sms-kw span').textContent = k ? k.name || (k.maybe ? 'Possibly ' + k.maybe : '') : ''; $('.sms-addn').hidden = !k || !!k.name; $('.sms-keys').classList.toggle('has', !!v); $('.sms-keys').classList.toggle('abc', /\p{L}/u.test(v));
	}
	function keysOn() {
		var k = $('.sms-keys'), tm = null, skip = false, set = function (v) { dialed = v.slice(0, 20); drawKeys(); };
		/* a finger: the key answers when it is touched, not when it is let go, so nothing is lost when typing fast with two thumbs. The names follow right after, so the number never waits for them. */
		var eat = 0; document.addEventListener('click', function (e) { if (eat && Date.now() - eat < 1500) { e.stopPropagation(); e.preventDefault(); } eat = 0; }, true);
		var touch = 0, late = 0, tick = function (n) { if (navigator.vibrate && (kset('kvib') || n > 10)) try { navigator.vibrate(n); } catch (x) {} }, now = function (v) { dialed = v.slice(0, 20); $('.sms-num').textContent = fmt(dialed); k.classList.toggle('has', !!dialed); cancelAnimationFrame(late); late = requestAnimationFrame(function () { late = requestAnimationFrame(drawKeys); }); }, less = function () { return dialed.slice(0, -1).replace(/[\s()-]+$/, ''); };
		k.addEventListener('pointerdown', function (e) {
			var b = e.target.closest('.sms-pad button, .sms-kup'), kn, base = dialed; skip = false; clearTimeout(tm); if (!b || e.button) return; kn = b.dataset.kn; var t0 = Date.now(), f = e.pointerType !== 'mouse';
			b.classList.add('dn'); var quiet = kn ? beep(kn) : null; var up = function (x) { if (x.pointerId !== e.pointerId) return; clearTimeout(tm); if (quiet) quiet(); if (snd && snd.state !== 'running') beepOn(); ['pointerup', 'pointercancel'].forEach(function (n) { document.removeEventListener(n, up, true); }); if (f && (kn || b.dataset.kx === 'del')) touch = Date.now(); if (eat) { eat = Date.now(); setTimeout(function () { eat = 0; }, 350); } setTimeout(function () { b.classList.remove('dn'); }, Math.max(0, 90 - (Date.now() - t0))); };
			['pointerup', 'pointercancel'].forEach(function (n) { document.addEventListener(n, up, true); });
			if (f && (kn || b.dataset.kx === 'del')) { touch = t0; tick(8); now(kn ? dialed + kn : less()); }
			if (kn === '0' || b.dataset.kx === 'del') tm = setTimeout(function () { skip = true; set(kn ? base + '+' : ''); tick(15); }, 500);
			else if (/[2-9]/.test(kn || '') && !base) tm = setTimeout(function () { eat = Date.now(); if (quiet) quiet(); set(''); tick(15); var p = sdGet()[kn]; if (p) { set(known(p).num); callPop(k.querySelector('.go'), p); } else speedDlg(kn); }, 700);
		});
		k.addEventListener('contextmenu', function (e) { e.preventDefault(); }); $('.sms-hits').addEventListener('scroll', function () { if (this.scrollTop > 6) keysDown(); }, { passive: true });
		matchMedia('(max-width: 782px)').addEventListener('change', function () { if (tab === 'keys') { lastTab = ''; drawList(); if (!open) pane(); } });
		$('.sms-list').addEventListener('click', function (e) { // a computer: a name on the left goes into the dialer, its phone picture calls
			var b = e.target.closest('[data-kp],[data-kc]'); if (!b) return; if (b.dataset.kc) { callPop(b, b.dataset.kc); return; }
			if (open) { history.replaceState(null, '', location.pathname); route(); } set(known(b.dataset.kp).num); $('.sms-list').scrollTop = 0; k.querySelector('.go').focus({ preventScroll: true });
		});
		k.addEventListener('click', function (e) {
			var b = e.target.closest('button'); if (!b) return; if (skip) { skip = false; return; } var x = b.dataset.kx, p = num(dialed); if ((b.dataset.kn || x === 'del') && Date.now() - touch < 700) return; // the finger did it already
			if (b.dataset.kn) set(dialed + b.dataset.kn);
			if (x === 'up') { keysUp(); return; } if (x === 'top') { $('.sms-hits').scrollTo({ top: 0, behavior: 'smooth' }); return; } if (b.dataset.kp) set(known(b.dataset.kp).num);
			if (x === 'del') set(less());
			if (x === 'text') { if (p) go(p); else if (dialed) T.toast('Type a full phone number.'); else { came = !open; location.hash = 'new'; } }
			if (x === 'add' && p) { side1 = true; location.hash = '#i/' + encodeURIComponent(p); }
			if (x === 'go' && !p && /\p{L}/u.test(dialed)) { var f1 = keysFind(dialed)[0]; if (f1) set(f1.num); else T.toast('No one in your contacts matches.'); return; }
			if (x === 'go') { if (p) callPop(b, p); else if (!dialed) { var o = (calls || []).filter(function (c) { return c.dir === 'cal'; })[0]; if (o) set(o.num); } else if (/^\d{3,6}$/.test(dialed)) location.href = 'tel:' + dialed; else T.toast('Type a full phone number.'); }
		});
		document.addEventListener('keydown', function (e) { if (tab !== 'keys' || open || live || e.ctrlKey || e.metaKey || e.altKey || /INPUT|TEXTAREA/.test(e.target.tagName) || app.querySelector('.sms-dlg,.sms-pop')) return; if (/^[0-9*#+]$/.test(e.key)) set(dialed + e.key); else if (!phone() && (/^[\p{L}'’-]$/u.test(e.key) || (e.key === ' ' && /\p{L}/u.test(dialed) && !e.target.closest('button')))) { e.preventDefault(); set(dialed + e.key); } else if (e.key === 'Escape' && dialed) set(''); if (e.key === 'Backspace') set(dialed.slice(0, -1).replace(/[\s()-]+$/, '')); if (e.key === 'Enter' && !phone() && dialed && (e.target === document.body || k.contains(e.target) || e.target.closest('.sms-tabs'))) { e.preventDefault(); k.querySelector('.go').click(); } });
		document.addEventListener('paste', function (e) { if (tab !== 'keys' || open || live || phone() || /INPUT|TEXTAREA/.test(e.target.tagName) || app.querySelector('.sms-dlg,.sms-pop')) return; var v = ((e.clipboardData && e.clipboardData.getData('text')) || '').trim(); if (/^[\d\s().+*#-]{3,24}$/.test(v)) { e.preventDefault(); set(fmt(v.replace(/[^\d+*#]/g, ''))); } });
	}
	/* a small menu under a button */
	function pop(b, l) {
		var m = document.createElement('div'), q = b.getBoundingClientRect(), w = app.getBoundingClientRect(); m.className = 'sms-pop'; m.innerHTML = '<div role="menu"></div>'; var bx = m.firstChild, cw;
		var close = function () { m.remove(); if (cw) { cw.destroy(); cw = null; } document.removeEventListener('keydown', k, true); }, k = function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(); b.focus && b.focus(); } var n = [].slice.call(bx.querySelectorAll('button')), i = n.indexOf(document.activeElement); if (e.key === 'ArrowDown') { e.preventDefault(); n[(i + 1) % n.length].focus(); } if (e.key === 'ArrowUp') { e.preventDefault(); n[(i + n.length - 1) % n.length].focus(); } };
		l.filter(function (x) { return x || x === 0; }).forEach(function (x) { if (typeof x === 'string') { var g = document.createElement('h4'); g.textContent = x; bx.appendChild(g); return; } if (!x) { if (bx.lastChild && bx.lastChild.tagName !== 'HR') bx.appendChild(document.createElement('hr')); return; } var i = document.createElement('button'); i.type = 'button'; i.setAttribute('role', 'menuitem'); i.textContent = x[0]; if (x[2]) { i.insertAdjacentHTML('afterbegin', ic(x[2])); bx.classList.add('ics'); } i.onclick = function () { close(); x[1](); }; bx.appendChild(i); }); if (bx.querySelectorAll('button').length < 8) bx.classList.add('few'); /* a short menu has room for bigger rows */
		m.addEventListener('click', function (e) { if (e.target === m) close(); }); document.addEventListener('keydown', k, true); app.appendChild(m); cw = CH.watch(function () { cw = null; close(); });
		bx.style.top = Math.max(8, Math.min(q.bottom - w.top, w.height - bx.offsetHeight - 8)) + 'px'; bx.style.left = Math.max(8, Math.min(q.right - w.left - bx.offsetWidth, w.width - bx.offsetWidth - 8)) + 'px'; bx.querySelector('button').focus({ preventScroll: true });
	}
	function mark(l, what) { // pin, unpin, archive, unarchive, read, unread
		var on = function (x, w) { if (w === 'pin' || w === 'unpin') x.pin = w === 'pin'; if (w === 'archive' || w === 'unarchive') x.arch = w === 'archive'; if (w === 'read') x.unread = 0; if (w === 'unread') x.unread = 1; };
		(items || []).forEach(function (x) { if (l === 'all' || l.indexOf(x.peer) > -1) on(x, what); }); drawList();
		return T.api('sms/mark', { method: 'POST', body: fd({ peers: l === 'all' ? 'all' : l.join(','), 'do': what }) }).then(function (d) {
			badge(d.unread); if (what === 'archive') T.toast(l.length > 1 ? l.length + ' conversations archived.' : 'Conversation archived.', 'Undo', function () { mark(l, 'unarchive'); }); if (what === 'unarchive' && arch) T.toast('Moved back to the main list.'); return load(true);
		}).catch(function (x) { err(x); load(true); });
	}
	function msgMenu(el) { // press and hold a message
		var m = cur && cur.items.filter(function (x) { return String(x.id) === el.dataset.mid; })[0]; if (!m) return;
		pop(el.querySelector('.sms-b') || el, [HM && m.dir === 'in' && open.charAt(0) === '+' && !(cur && cur.blocked) ? ['React…', function () { HM.react(el.querySelector('.sms-b') || el, m); }] : null, m.body ? ['Copy text', function () { copy(m.body, 'Message copied.'); }] : null, m.id && !C.staff && (m.dir === 'in' || m.dir === 'out') ? ['Delete', function () { CH.delMsg(m.id); }] : null, ['View details', function () {
			var d = document.createElement('div'); d.className = 'sms-dlg'; d.innerHTML = '<div role="dialog" aria-modal="true" aria-label="Message details"><h2>Message details</h2><p>' + (m.dir === 'in' ? 'From: ' : 'To: ') + T.esc(label(cur)) + '<br>' + (m.dir === 'in' ? 'Received: ' : 'Sent: ') + T.esc(new Date(m.at).toLocaleString([], { dateStyle: 'full', timeStyle: 'short' })) + (m.dir === 'out' ? '<br>Status: ' + T.esc(m.why || { delivered: 'Delivered', read: 'Read', sent: 'Sent' }[m.status] || 'Sending') : '') + '</p><div class="row"><button type="button" class="done">Done</button></div></div>';
			var c = function () { d.remove(); document.removeEventListener('keydown', k); }, k = function (e) { if (e.key === 'Escape') c(); }; document.addEventListener('keydown', k); d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('button')) c(); }); app.appendChild(d); d.querySelector('button').focus();
		}]]);
	}
	function copy(s, ok) { (navigator.clipboard ? navigator.clipboard.writeText(s) : Promise.reject()).then(function () { T.toast(ok); }, function () { T.toast('Could not copy.'); }); }
	function drawTop() {
		var h, n = sel ? Object.keys(sel) : null, all = function (k) { return n.every(function (p) { return known(p)[k]; }); }, b = function (a, i, l, x) { return '<button type="button" class="sms-ib" data-a="' + a + '"' + (x || '') + ' aria-label="' + l + '" title="' + l + '">' + ic(i) + '</button>'; };
		if (n) h = b('unsel', 'close', 'Cancel') + '<h1>' + n.length + '</h1>' + b('mk', 'pin', all('pin') ? 'Unpin' : 'Pin', ' data-do="' + (all('pin') ? 'unpin' : 'pin') + '"') + b('mk', 'arch', arch ? 'Unarchive' : 'Archive', ' data-do="' + (arch ? 'unarchive' : 'archive') + '"') + b('mk', 'unread', all('unread') ? 'Mark as read' : 'Mark as unread', ' data-do="' + (all('unread') ? 'read' : 'unread') + '"') + b('mk', 'trash', 'Delete', ' data-do="del"');
		else if (tab === 'keys' && phone()) h = '<h1 class="kh">Keypad</h1>' + b('kadd', 'plus', 'Add to contacts') + b('kfind', 'search', 'Search calls') + b('kmore', 'more', 'More');
		else { var lg = MARK, tn = phone() ? { recents: 'Phone', vm: 'Phone', msgs: 'Messages', people: 'Contacts', menu: 'Call Flow' }[tab] : ''; h = '<div class="sms-big" aria-hidden="true"><b>' + (arch ? 'Archived' : tn || lg + '<i>Chabad</i> Line') + '</b></div>' + (arch ? b('home', 'back', 'Back') + '<h1>Archived</h1>' : '<h1>' + (tn || lg + 'Chabad Line') + '</h1>') + (tab === 'recents' && !arch ? b('cflt', 'filter', 'Filter calls', cflt ? ' aria-pressed="true"' : '') : '') + (tab === 'menu' && !arch ? '' : b('find', 'search', 'Search conversations')) + '<button type="button" class="sms-ib sms-me" data-a="menu" aria-label="Menu and settings" title="Menu and settings">' + ic('burger') + '</button>'; }
		var e = $('.sms-top'); if (e.dataset.h !== h) { e.dataset.h = h; e.innerHTML = h; } $('.sms-side').classList.toggle('picking', !!n);
	}
	function fd(o) { var f = new FormData(); Object.keys(o).forEach(function (k) { f.append(k, o[k]); }); return f; }

	/* a newer version is on the server: load it, but only right after the app was opened again or a notification was touched, and never over a call or something being written */
	var woke = Date.now();
	function renew(st) {
		if (!st || !C.st || st === C.st || Date.now() - woke > 8000 || live || $('.sms-dlg, .sms-pop, .sms-thumbs > *')) return; var a = document.activeElement; if (a && /^(INPUT|TEXTAREA)$/.test(a.tagName) && a.value) return; if ([].some.call(document.querySelectorAll('.cm-aft textarea, .cm-aft input[type=text]'), function (x) { return x.value.trim(); })) return; if (Object.keys(drafts).some(function (k) { return drafts[k]; })) return;
		try { if (sessionStorage.getItem('cbs-st') === String(st)) return; sessionStorage.setItem('cbs-st', String(st)); sessionStorage.setItem('cbs-keep', tab === 'keys' ? 'recents' : tab); } catch (x) { return; } location.reload(); // the page that is open stays in the address; the tab is kept here
	}
	function load(quiet) {
		var bt0 = C.boot; C.boot = null; // the first list came with the page: no waiting
		return (bt0 ? Promise.resolve(bt0) : T.api('sms')).then(function (d) {
			renew(d.st); var old = unread; items = d.items; ready = d.ready; C.vm = d.vm || 0; C.vmn = d.vmn; badge(d.unread); drawList(); if (tab === 'recents' || tab === 'vm') loadCalls(); if (HM && tab === 'home') HM.load(true);
			ln.pause = d.pause; ln.pauses = d.pauses || []; lv = d.live || null; recBar(); ask(); if (open && !page(open)) thread(open, true); if (open === 'minyan') minyan(true);
			return old;
		}).catch(function (x) { if (!quiet) { $('.sms-list').innerHTML = '<p class="sms-none">Messages could not load: ' + T.esc(x.message) + '</p>'; } });
	}
	var snzOn = false; function zzz(x) { return !!x.snz && new Date(x.snz) > new Date(); } // snoozed: hidden until then, or until they write again
	function drawList() {
		if (sel && items) { Object.keys(sel).forEach(function (p) { if (!items.some(function (x) { return x.peer === p && !!x.arch === arch; })) delete sel[p]; }); if (!Object.keys(sel).length) sel = null; } drawTop();
		drawTabs(); if (tab !== 'msgs') { drawTab(); return; } lastTab = '';
		if (!items) { $('.sms-list').innerHTML = '<p class="sms-none">Loading…</p>'; return; }
		var q = $('.sms-find').hidden ? '' : $('.sms-find input').value.trim().toLowerCase(), dg = q.replace(/\D/g, '');
		if (finding && !q && !fq) { $('.sms-list').innerHTML = fqHtml(); return; }
		var l = items.filter(function (x) { return (q || fq ? true : !!x.arch === arch && (arch || !zzz(x) || snzOn)); }).filter(fqOk).filter(function (x) { return !q || (x.name + ' ' + (x.maybe || '') + ' ' + x.num + ' ' + x.last.body).toLowerCase().indexOf(q) > -1 || (dg.length > 2 && x.peer.indexOf(dg) > -1); }); l = l.filter(function (x) { return x.pin; }).concat(l.filter(function (x) { return !x.pin; }));
		var nz = q || fq || arch ? 0 : items.filter(function (x) { return zzz(x) && !x.arch; }).length, swp = HM && !sel;
		$('.sms-list').innerHTML = (fq ? fqHtml(true) : '') + (nz ? '<button type="button" class="sms-zz" data-a="snzs" aria-expanded="' + snzOn + '">' + ic('clock') + '<span>Snoozed</span><b>' + nz + '</b></button>' : '') + (l.length ? l.map(function (x) {
			return (swp ? '<div class="hm-sw ms" data-ms="1" data-p="' + T.esc(x.peer) + '" data-l="' + (x.unread ? 'Mark as read' : 'Mark as unread') + '"><div class="hm-x">' : '') + '<button type="button" class="sms-row' + (x.unread ? ' un' : '') + (x.peer === open ? ' on' : '') + (sel && sel[x.peer] ? ' sel' : '') + '"' + (sel ? ' aria-pressed="' + !!sel[x.peer] + '"' : '') + ' data-peer="' + T.esc(x.peer) + '">' + (sel && sel[x.peer] ? '<span class="sms-av ck">' + ic('ok') + '</span>' : av(x)) + '<span class="sms-t"><b dir="auto">' + T.esc(label(x)) + '</b><span dir="auto">' + T.esc(zzz(x) ? 'Back ' + when(x.snz) : peek(x.last).slice(0, 140)) + '</span>' + (x.to && team() ? '<em class="to">' + T.esc(mate(x.to)) + '</em>' : '') + nudge(x) + '</span><span class="sms-d">' + short(x.last.at) + (x.pin ? '<em aria-label="Pinned">' + ic('pin') + '</em>' : '') + (x.unread ? '<i aria-label="' + x.unread + ' not read">' + (x.unread > 99 ? '99+' : x.unread) + '</i>' : '') + '</span></button>' + (swp ? (zzz(x) && !arch ? '<button type="button" class="hm-un" data-hm="unsnz" data-p="' + T.esc(x.peer) + '">Bring back</button>' : '') + '</div></div>' : '');
		}).join('') : '<p class="sms-none">' + (q || fq ? q && CM ? 'No conversation with this name.' : 'Nothing found.' : arch ? 'Archived conversations show up here. A new text brings a conversation back to the main list.' : 'No messages yet. Texts to ' + C.num + ' show up here.') + '</p>') + (q && CM ? CM.search($('.sms-find input').value) : '');
	}

	function thread(p, quiet) {
		var my = ++seq, look = detail && side1 && !phone(); // look: opened from a list on a computer; their texts stay unread until the conversation is opened
		var had = !quiet && !detail && memo[p];
		if (!quiet) { cur = null; lastDraw = ''; frame(known(p)); if (had) { cur = had; var h0 = $('.sms-who'); if (h0) h0.innerHTML = head(had); drawLog(true); } }
		return T.api('sms/thread?peer=' + encodeURIComponent(p) + (detail ? '&brief=1' : '') + (document.visibilityState === 'visible' && !look ? '&seen=1' : '')).then(function (d) {
			if (my !== seq || open !== p) return;
			var hq = $('.sms-who'); if (hq && !detail && cur && (JSON.stringify(cur.near) !== JSON.stringify(d.near) || cur.priv !== d.priv)) hq.innerHTML = head(d); var fresh = !cur; if (!quiet) { var u1 = d.items.filter(function (x) { return x.nw; })[0]; newAt = u1 ? u1.id : 0; } d.items.forEach(function (x) { delete x.nw; }); if (had && newAt) lastDraw = ''; cur = d; memo[p] = d; badge(d.unread);
			if (!look) (items || []).forEach(function (x) { if (x.peer === p) x.unread = 0; }); drawList();
			if (fresh) { var h = $('.sms-who'); if (h && !detail) h.innerHTML = head(d); whoAsk(d); } else if (had) whoAsk(d);
			drawLog(fresh); if (!quiet && newAt) { var nl = $('.sms-new'), lg1 = $('.sms-log'); if (nl && lg1 && nl.getBoundingClientRect().top < lg1.getBoundingClientRect().top) lg1.scrollTop += nl.getBoundingClientRect().top - lg1.getBoundingClientRect().top - 12; } if (detail && redraw) redraw();
		}).catch(function (x) { if (!quiet) err(x); });
	}
	var newAt = 0, mvT, finding = false, fq = '', cflt = '', CF = [['', 'All calls'], ['wait', 'Needs follow-up'], ['miss', 'Missed calls'], ['inc', 'Incoming calls'], ['out', 'Outgoing calls'], ['vm', 'Voicemail']].concat(C.staff ? [] : [['subj', 'Needs a subject']]), FQ = [['un', 'Unread', 'unread'], ['kn', 'Known', 'person'], ['no', 'Unknown', 'search'], ['pin', 'Pinned', 'pin']];
	function fqOk(x) { return !fq || (fq === 'un' ? x.unread > 0 : fq === 'kn' ? !!x.name : fq === 'no' ? !x.name : !!x.pin); }
	function fqHtml(only) { return '<div class="sms-fq' + (only ? ' on' : '') + '">' + FQ.filter(function (x) { return !only || x[0] === fq; }).map(function (x) { return '<button type="button" data-a="fq" data-q="' + x[0] + '" aria-pressed="' + (fq === x[0]) + '">' + ic(x[2]) + '<span>' + x[1] + '</span>' + (only ? ic('close') : '') + '</button>'; }).join('') + '</div>'; }
	function findOn(on) { if (on === finding) return; finding = on; var f = $('.sms-find'), i = f.querySelector('input'); fq = ''; i.value = ''; f.hidden = !on; $('.sms-side').classList.toggle('finding', on); exp = null; lastTab = ''; roomy(); scr().scrollTop = 0; if (on) i.focus(); }
	var memo = {}; // conversations already read, kept only while the app is open: they show at once and are then checked for news
	function warm() { // Recents, Contacts and the first conversations, one after another, so tapping them is instant
		var l = (items || []).filter(function (x) { return !x.arch; }).slice(0, 4).map(function (x) { return x.peer; });
		(calls ? Promise.resolve() : loadCalls()).then(loadPpl).then(function next() { var p = l.shift(); if (!p || document.visibilityState !== 'visible') return; return (memo[p] ? Promise.resolve() : T.api('sms/thread?peer=' + encodeURIComponent(p)).then(function (d) { if (!memo[p]) memo[p] = d; })).then(next); }).catch(function () {});
	}
	function scr() { return phone() ? $('.sms-side') : $('.sms-list'); } // what scrolls
	/* an opened row that fits once the big title is smaller: the title gives up exactly that much and the page does not move */
	function roomy(from) {
		var s = $('.sms-side'), t = $('.sms-top'); s.style.removeProperty('--toph'); s.classList.remove('fit', 'low'); if (!phone()) return false;
		var room = exp ? s.scrollHeight - s.clientHeight : 0, h = t.offsetHeight, ok = room > 0 && room <= topRoom();
		if (ok) { h -= room; s.style.setProperty('--toph', h + 'px'); s.classList.add('fit'); s.classList.toggle('low', h < 150); }
		if (from && (ok || !exp) && Math.abs(from - h) > 2 && t.animate && !matchMedia('(prefers-reduced-motion: reduce)').matches) t.animate([{ height: from + 'px' }, { height: h + 'px' }], { duration: 180, easing: 'ease-out' });
		return ok;
	}
	function topRoom() { return phone() ? Math.max(0, $('.sms-top').offsetHeight - 68) : 60; }
	function label(x) { return x.name || (x.maybe ? 'Possibly ' + x.maybe : x.num); }
	function page(p) { return /^(call|after)\//.test(p || '') || p === 'new' || p === 'trash' || p === 'today' || p === 'tools' || p === 'changes' || p === 'status' || p === 'follow' || p === 'apart' || p === 'settings' || p === 'minyan' || p === 'class' || p === 'gifts' || p === 'activity' || /^(lists|groups)(\/\w+)?$/.test(p || '') || /^menu\//.test(p || ''); }
	function known(p) { var f = function (x) { return x.peer === p; }; return (items || []).filter(f)[0] || (ppl || []).filter(f)[0] || (calls || []).filter(f).map(function (x) { return { peer: p, name: x.name, maybe: x.maybe, num: x.num }; })[0] || (cl && cl.items || []).filter(f)[0] || { peer: p, name: '', num: p.replace(/^\+1(\d{3})(\d{3})(\d{4})$/, '($1) $2-$3') }; }
	function head(x) { return av(x) + '<span><b dir="auto">' + T.esc(label(x)) + '</b>' + (!x.name && x.maybe ? '<small>' + T.esc(x.num) + '</small>' : '') + (CM ? CM.near(x) : '') + '</span>'; }
	/* tap the name or number at the top: Details, like Google Messages (address #i/<number>) */
	function info(p) {
		var was = '';
		var draw = function () {
			if (!detail || open !== p) return;
			var wide = !phone(), tb = wide && side1 && (tab === 'recents' || tab === 'people'), d = cur && cur.peer === p ? cur : wide && memo[p] || known(p), us = p.match(/^\+1(\d{3})(\d{3})(\d{4})$/), shared = d.shared && d.shared.length, here = !C.staff && !d.name && !shared;
			var act = function (i, l, at) { return (at.charAt(0) === 'h' ? '<a ' + at + '>' : '<button type="button" ' + at + '>') + '<i>' + ic(i) + '</i><span>' + l + '</span>' + (at.charAt(0) === 'h' ? '</a>' : '</button>'); };
			var h = (tb ? '' : '<header class="sms-bar"><button type="button" class="sms-ib" data-a="back" aria-label="Back to the conversation">' + ic('back') + '</button><div class="sms-who"><span><b>Details</b></span></div></header>') + '<div class="sms-info' + (wide ? ' wd2' + (tb ? ' top' : '') + '"><div class="g"><section class="pr">' : '">') + av(d) +
				'<h2 dir="auto">' + T.esc(label(d)) + '</h2>' + (d.name || d.maybe ? '<p>' + T.esc(d.num) + '</p>' : '') +
				(d.brief ? '<p>' + T.esc(d.brief) + '</p>' : '') + (shared ? '<p>In your contacts for: ' + T.esc(d.shared.join(', ')) + '</p>' : here ? '<p>' + (d.asked && !d.maybe ? 'Not in your contacts. Caller ID has no name.' : 'Not in your contacts') + '</p>' : '') +
				'<div class="sms-acts">' + act('call', 'Call', 'data-a="call"') + act('chat', 'Message', 'data-a="ms" data-p="' + T.esc(p) + '"') + waBtn(p) + (HM && us && HM.mail(p) ? act('mail', 'Email', HM.mail(p)) : '') + (here ? act('add', 'Save name', 'data-a="name"') : '') +
				(here && us ? act('search', 'Look up', 'href="https://www.fastpeoplesearch.com/' + us[1] + '-' + us[2] + '-' + us[3] + '" target="_blank" rel="noopener noreferrer"') : '') +
				(here && us && d.items && d.items.length && !d.asked ? act('card', 'Caller ID 1¢', 'data-a="cid"') : '') + '</div>' + (wide ? '</section>' + hist(d, p) + '<section class="ls">' : '') + (HM && us ? HM.person(p) : '') +
				(us && +ln.notes ? '<button type="button" class="sms-line sms-ln" data-a="nt">' + ic('note') + '<span>Add note</span></button>' : '') + (us && +ln.remind ? '<button type="button" class="sms-line sms-ln" data-a="rm">' + ic('bell') + '<span>Remind me to call</span></button>' : '') + (CM && us ? CM.details(p, d) : '') + '<button type="button" class="sms-line sms-ln" data-a="copy">' + ic('copy') + '<span>Copy phone number<small>' + T.esc(d.num) + '</small></span></button>' + (us && d.items && !C.staff ? '<button type="button" class="sms-line sms-blk" data-a="blk">' + ic('close') + '<span>' + (d.blocked ? 'Unblock number<small>Calls and texts are blocked now</small>' : 'Block number<small>Callers hear a busy signal, and texts stay hidden</small>') + '</span></button>' : '') + (wide ? '</section></div>' : '') + '</div>';
			if (h !== was) { var o1 = was && $('.sms-info'), y1 = o1 ? o1.scrollTop : 0; was = h; $('.sms-main').innerHTML = h; if (wide) { $('.sms-info').scrollTop = y1; vmShow(); } }
		};
		redraw = draw; draw(); return thread(p, true);
	}
	function again(p) { if (open !== p) return; if (detail) info(p); else thread(p); }
	var cidBusy = false;
	function cidDlg(q0) { // one paid lookup: ask first, unless that is turned off in Settings
		if (store('cbs-cid') === 'go') {
			if (cidBusy) return; cidBusy = true; var p1 = q0 || open; T.toast('Looking up the caller ID…');
			T.api('sms/callerid', { method: 'POST', body: fd({ peer: p1 }) }).then(function (r) { if (r.maybe) nameDlg(p1, r.maybe); else T.toast('Caller ID has no name for this number.'); load(true); loadCalls(); again(p1); }).catch(err).then(function () { cidBusy = false; }); return;
		}
		var p = q0 || open, d = document.createElement('div'); d.className = 'sms-dlg'; app.appendChild(d);
		d.innerHTML = '<div role="alertdialog" aria-modal="true" aria-label="Look up caller ID"><h2>Look up caller ID?</h2><p>' + T.esc(known(p).num) + '</p><p>This costs 1¢, also when no name is found.</p><p class="sms-bad" role="alert" hidden></p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="button" class="done" data-d="go">Look up for 1¢</button></div></div>';
		var go1 = d.querySelector('[data-d=go]'), bad = d.querySelector('.sms-bad'), busy = false;
		var close = function () { if (busy) return; d.remove(); document.removeEventListener('keydown', esc); }, esc = function (e) { if (e.key === 'Escape') close(); };
		document.addEventListener('keydown', esc); d.querySelector('[data-d=x]').focus();
		d.addEventListener('click', function (e) {
			var b = e.target.closest('button'); if (e.target === d || (b && b.dataset.d === 'x')) return close(); if (b !== go1 || busy) return;
			busy = true; go1.disabled = true; go1.textContent = 'Looking…'; bad.hidden = true;
			T.api('sms/callerid', { method: 'POST', body: fd({ peer: p }) }).then(function (r) { busy = false; close(); if (r.maybe) nameDlg(p, r.maybe); else T.toast('Caller ID has no name for this number.'); load(true); loadCalls(); again(p); })
				.catch(function (x) { busy = false; go1.disabled = false; go1.textContent = 'Look up for 1¢'; bad.textContent = x.message; bad.hidden = false; });
		});
	}
	/* names from the phone's contacts: Android's own chooser, or an exported contacts file (only names and numbers leave the phone) */
	function vcf(t) {
		var o = [], n = '', f = '', tel = [], L = t.replace(/\r/g, '').split('\n');
		var qp = function (s) { var b = s.replace(/%/g, '%25').replace(/=([0-9A-F]{2})/gi, '%$1'); try { return decodeURIComponent(b); } catch (e) { return ''; } }, un = function (s) { return s.replace(/\\n/gi, ' ').replace(/\\(.)/g, '$1').trim(); };
		for (var i = 0; i < L.length; i++) {
			var m = /^(?:[\w-]+\.)?(BEGIN|END|FN|N|TEL)([;:].*)$/i.exec(L[i]); if (!m) continue;
			var k = m[1].toUpperCase(), r = m[2], c = r.indexOf(':'), isq = /QUOTED-PRINTABLE/i.test(r.slice(0, c));
			while (isq && /=$/.test(r) && i + 1 < L.length) r = r.slice(0, -1) + L[++i];
			while (!isq && /^[ \t]/.test(L[i + 1] || '')) r += L[++i].slice(1);
			var v = r.slice(c + 1); if (isq) v = qp(v);
			if (k === 'BEGIN') { n = f = ''; tel = []; }
			else if (k === 'FN') f = un(v);
			else if (k === 'N') { var q = v.split(/(?<!\\);/).map(un); n = [q[3], q[1], q[2], q[0], q[4]].filter(Boolean).join(' '); }
			else if (k === 'TEL') tel.push(v.replace(/^tel:/i, '').split(';')[0]);
			else if (f || n) tel.forEach(function (x) { o.push([f || n, x]); });
		}
		return o;
	}
	function bookDlg() {
		var d = document.createElement('div'), busy = false, can = 'contacts' in navigator && 'ContactsManager' in window; d.className = 'sms-dlg'; app.appendChild(d);
		d.innerHTML = '<div role="dialog" aria-modal="true" aria-label="Names from my contacts"><h2>Names from my contacts</h2><p>' + (C.book ? C.book.toLocaleString() + ' saved. ' : '') + 'Only names and phone numbers are saved, for this app only.</p>' +
			(can ? '<button type="button" data-d="pick">Choose people</button>' : '') + '<button type="button" data-d="file">Add everyone from a contacts file</button><p class="sms-hint">To make the file on a Samsung: open Contacts, tap ☰, then Manage contacts, then Export contacts. Then choose that .vcf file here.</p>' +
			(C.book ? '<button type="button" data-d="clear">Remove these names</button>' : '') + '<p class="sms-bad" role="alert" hidden></p><div class="row"><button type="button" class="done" data-d="x">Done</button></div><input type="file" accept=".vcf,text/vcard,text/x-vcard" hidden></div>';
		var bad = d.querySelector('.sms-bad'), inp = d.querySelector('input');
		var close = function () { d.remove(); document.removeEventListener('keydown', esc); }, esc = function (e) { if (e.key === 'Escape') close(); }, no = function (x) { busy = false; bad.textContent = x.message; bad.hidden = false; };
		document.addEventListener('keydown', esc); d.querySelector('.done').focus();
		var save = function (o) { busy = true; bad.hidden = true; return T.api('sms/book', { method: 'POST', body: fd(o) }).then(function (r) { C.book = r.count; ppl = null; if (tab === 'people' || tab === 'keys') loadPpl(); close(); ask(); T.toast(r.added ? r.added.toLocaleString() + (r.added === 1 ? ' name added.' : ' names added.') : 'The names were removed.'); load(true); if (open === 'settings') settings(); else if (open && !page(open)) again(open); }).catch(no); };
		inp.addEventListener('change', function () { var f = inp.files[0]; inp.value = ''; if (!f || busy) return; busy = true; f.text().then(function (t) { var l = vcf(t); if (!l.length) throw new Error('No contacts were found in this file. Please choose the .vcf file.'); return save({ list: JSON.stringify(l) }); }).catch(no); });
		d.addEventListener('click', function (e) {
			var b = e.target.closest('[data-d]'); if (e.target === d || (b && b.dataset.d === 'x')) return close(); if (!b || busy) return; b = b.dataset.d;
			if (b === 'file') inp.click();
			if (b === 'clear') save({ 'do': 'clear' });
			if (b === 'pick') navigator.contacts.select(['name', 'tel'], { multiple: true }).then(function (l) { var o = []; l.forEach(function (x) { (x.tel || []).forEach(function (t) { if (x.name && x.name[0]) o.push([x.name[0], t]); }); }); if (o.length) return save({ list: JSON.stringify(o) }); }).catch(no);
		});
	}
	function nameDlg(q, cid) { // cid: the name Caller ID just gave
		var p = q || open, x = Object.assign({}, cur && cur.peer === p ? cur : known(p), cid ? { maybe: cid } : {}), d = document.createElement('div'); d.className = 'sms-dlg'; app.appendChild(d);
		d.innerHTML = '<form role="dialog" aria-modal="true" aria-label="Save name"><h2>Save name</h2><p>' + T.esc(x.num) + (x.maybe ? '<br>Caller ID says: ' + T.esc(x.maybe) : '') + '</p><label>First name<input name="first" autocomplete="off" autocapitalize="words" maxlength="64"></label><label>Last name<input name="last" autocomplete="off" autocapitalize="words" maxlength="64"></label><div class="sms-same"></div><p class="sms-bad" role="alert" hidden></p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div></form>';
		var f = d.querySelector('form'), same = d.querySelector('.sms-same'), bad = d.querySelector('.sms-bad'), busy = false;
		var close = function () { d.remove(); document.removeEventListener('keydown', esc); }, esc = function (e) { if (e.key === 'Escape') close(); };
		document.addEventListener('keydown', esc); if (x.maybe) { var w = x.maybe.split(' '); f.first.value = w[0]; f.last.value = w.slice(1).join(' '); } f.first.focus();
		var save = function (more) {
			if (busy) return; busy = true; bad.hidden = true;
			var o = { peer: p, first: f.first.value.trim(), last: f.last.value.trim() }; Object.keys(more || {}).forEach(function (k) { o[k] = more[k]; });
			T.api('sms/name', { method: 'POST', body: fd(o) }).then(function (r) {
				if (r.match) { same.innerHTML = '<p>This name is already in your contacts. Same person?</p>' + r.match.map(function (m) { return '<button type="button" data-cid="' + m.id + '">Yes, add the number to ' + T.esc(m.name + (m.more ? ' (' + m.more + ')' : '')) + '</button>'; }).join('') + '<button type="button" data-cid="0">No, this is someone else</button>'; return; }
				close(); ppl = null; T.toast('Saved: ' + r.name); load(true); loadCalls(); if (tab === 'people' || tab === 'keys') loadPpl(); again(p);
			}).catch(function (e) { bad.textContent = e.message; bad.hidden = false; }).then(function () { busy = false; });
		};
		f.addEventListener('submit', function (e) { e.preventDefault(); save(); });
		f.addEventListener('input', function () { same.innerHTML = ''; });
		d.addEventListener('click', function (e) { var b = e.target.closest('button'); if (e.target === d || (b && b.dataset.d === 'x')) return close(); if (b && b.dataset.cid) save(+b.dataset.cid ? { cid: b.dataset.cid } : { 'new': 1 }); });
	}
	function frame(x) {
		$('.sms-main').innerHTML = '<header class="sms-bar"><button type="button" class="sms-ib sms-bk" data-a="back" aria-label="Back">' + ic('back') + '</button><button type="button" class="sms-who" data-a="info" title="Details">' + head(x) + '</button>' +
			'<button type="button" class="sms-ib" data-a="call" aria-label="Call" title="Call">' + ic('call') + '</button><button type="button" class="sms-ib" data-a="more" aria-label="More options" title="More options">' + ic('more') + '</button></header>' +
			'<div class="sms-with" hidden></div><div class="sms-body"><div class="sms-wrap"><div class="sms-log" aria-live="polite"></div><button type="button" class="sms-down" data-a="down" aria-label="Newest message" hidden>' + ic('down') + '</button></div><div class="sms-note" hidden></div>' +
			(HM ? HM.tools(x.peer) : '') + '<div class="sms-in' + (HM && HM.mic() ? ' mic' : '') + '"><div class="sms-pill"><button type="button" class="sms-ib" data-a="plus" aria-label="Add" title="Add">' + ic('pluso') + '</button><div class="sms-w"><div class="sms-thumbs" hidden></div><textarea rows="1" maxlength="1500" dir="auto" placeholder="Text message" aria-label="Text message"></textarea></div><button type="button" class="sms-ib" data-a="emo" aria-label="Emoji" title="Emoji">' + ic('smile') + '</button><button type="button" class="sms-ib sms-pc" data-a="pic" aria-label="Picture" title="Picture">' + ic('img') + '</button>' + (CH.canLater() ? '<button type="button" class="sms-ib sms-lb" data-a="qlater" aria-label="Schedule send" title="Schedule send">' + ic('sched') + '</button>' : '') + '</div>' + (HM && HM.mic() ? '<button type="button" class="sms-ib sms-mic" data-hm="mic" aria-label="Record a voice message" title="Voice message">' + ic('mic') + '</button>' : '') + '<button type="button" class="sms-send" data-a="send" aria-label="Send" title="Send">' + ic('send') + '</button></div></div>'; CH.frame();
		$('.sms-log').addEventListener('scroll', function () { $('.sms-down').hidden = this.scrollHeight - this.scrollTop - this.clientHeight < 240; }, { passive: true });
		var t = $('.sms-in textarea'); t.value = drafts[x.peer] || ''; grow(t); thumbs(); if (!phone()) t.focus();
	}
	/* phones send a reaction as a text of its own, like: Loved “See you then”. It is shown as a small heart on that message */
	var RW = { Loved: '❤️', Liked: '👍', Disliked: '👎', 'Laughed at': '😂', Emphasized: '‼️', Questioned: '❓' }, RX = { heart: '❤️', like: '👍', dislike: '👎', laugh: '😂', exclamation: '‼️', 'question mark': '❓' };
	function react(b) { // [picture, the words it is about ('' = a picture or file), taken back]
		b = b.replace(/[\u200a-\u200d]/g, '').trim(); var q = '[“"]([\\s\\S]*)[”"]$', m = b.match(new RegExp('^(Loved|Liked|Disliked|Laughed at|Emphasized|Questioned) (?:' + q + '|an? (?:image|movie|audio message|attachment)$)')); if (m) return [RW[m[1]], m[2] || '', false];
		m = b.match(new RegExp('^Removed an? (heart|like|dislike|laugh|exclamation|question mark) from (?:' + q + '|an? \\w+)')); if (m) return [RX[m[1]], m[2] || '', true];
		m = b.match(new RegExp('^(?:Reacted )?([^\\s\\w“"]{1,12}) ?to ?' + q)); return m ? [m[1], m[2], false] : null;
	}
	function fold(l) {
		var o = []; l.forEach(function (x) {
			var r = (x.dir === 'in' || x.dir === 'out') && !x.why && !x.media.length && x.body ? react(x.body) : null, w, to = null, i; if (!r) { o.push(x); return; } w = r[1].replace(/\s*(…|\.\.\.)$/, '').trim();
			for (i = o.length - 1; i >= 0 && !to; i--) if ((o[i].dir === 'in' || o[i].dir === 'out') && o[i].dir !== x.dir && (w ? o[i].body.trim().indexOf(w) === 0 : o[i].media.length)) to = i;
			if (to === null) { o.push(x); return; } var y = Object.assign({}, o[to]), me = x.dir === 'out'; y.re = (y.re || []).filter(function (z) { return z.me !== me; }); if (!r[2]) y.re.push({ e: r[0], me: me }); o[to] = y;
		}); return o;
	}
	function drawLog(jump) {
		var l = $('.sms-log'), m = fold(cur.items), k = JSON.stringify(m); if (!l) return;
		var n = $('.sms-note'); n.hidden = ready; n.textContent = ready ? '' : 'You can read texts here. Replies are not delivered yet: the number first has to be registered with the phone companies.';
		withBar(); if (k === lastDraw) return; lastDraw = k;
		var end = jump || l.scrollHeight - l.scrollTop - l.clientHeight < 80, h = '', lastOut = -1;
		m.forEach(function (x, i) { if (x.dir === 'out') lastOut = i; });
		m.forEach(function (x, i) {
			var p = m[i - 1], q = m[i + 1], gap = function (a, b) { return !a || !b || new Date(b.at) - new Date(a.at) > 36e5; };
			if (x.dir === 'asg') { h += '<div class="sms-call"><span>' + T.esc(x.body) + ' · ' + short(x.at) + '</span></div>'; return; }
			if (x.dir === 'cmt') { h += '<div class="sms-nte cm"><small>' + ic('person') + T.esc(x.mine ? 'You' : x.by) + ', only for the team · ' + stamp(x.at) + (x.mine || !C.staff ? '<button type="button" data-a="cmdel" data-id="' + x.id + '">Delete</button>' : '') + '</small><p dir="auto">' + T.esc(x.body) + '</p></div>'; return; }
			if (x.dir === 'ain') { h += aiHtml(x); return; }
			if (x.dir === 'nte' || x.dir === 'rem' || x.dir === 'que') { h += x.dir === 'nte' ? '<div class="sms-nte"><small>' + ic('note') + 'Note · ' + stamp(x.at) + '<button type="button" data-a="undo" data-id="' + x.id + '">Delete</button></small><p dir="auto">' + T.esc(x.body) + '</p></div>' : x.dir === 'rem' ? '<div class="sms-call">' + ic('bell') + '<span>Reminder to call · <span class="sms-cd" data-w="in" data-at="' + x.at + '">' + CH.whenIn(x.at) + '</span></span><button type="button" data-a="undo" data-id="' + x.id + '">Cancel</button></div>' : CH.que(x); return; }
			var g1 = gap(p, x), g2 = gap(x, q), st = '';
			if (newAt && x.id === newAt) h += '<div class="sms-new"><span>Unread</span></div>'; if (g1) h += '<div class="sms-day">' + stamp(x.at) + '</div>';
			if (x.dir === 'cal' || x.dir === 'cin') { split([x]).reverse().forEach(function (z) { var vm = z.ent === 'v'; h += '<div data-ev="' + rid(z) + '" class="sms-call' + (z.status === 'missed' ? ' miss' : '') + '">' + (vm ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + VMI + '"/></svg>' : ic('call')) + '<span>' + T.esc(called(z) + (z.by ? ' · ' + (z.mine ? 'You' : z.by) : '')) + '</span>' + (!vm && z.status !== 'missed' && CM && !C.staff && z.dir === 'cin' && ln.logfrom && z.at > ln.logfrom ? '<button type="button" class="cm-st" data-a="cdet" data-id="' + z.id + '" aria-label="Call details" title="Call details">' + ic('info') + '</button>' : '') + '</div>' + (vm ? player(z) + (z.body ? '<p class="sms-vt" dir="auto">' + T.esc(z.body) + '</p>' : '') : recs(z) + links(z)); }); return; }
			if (x.why) st = '<div class="sms-st bad">' + T.esc(x.why) + (i === lastOut ? ' <button type="button" data-a="retry">Write again</button>' : '') + '</div>';
			else if (x.dir === 'out' && i === lastOut) st = '<div class="sms-st">' + ({ delivered: 'Delivered', read: 'Read', sent: 'Sent' }[x.status] || 'Sending…') + '</div>';
			if (x.by && !x.mine && (!q || q.dir !== 'out' || q.by !== x.by)) st = '<div class="sms-st">Sent by ' + T.esc(x.by) + '</div>' + st;
			if (x.grp) st = '<div class="sms-st">Group text to ' + T.esc(x.grp) + '</div>' + st;
			h += '<div data-mid="' + x.id + '" class="sms-m ' + x.dir + (!g1 && p.dir === x.dir ? ' j1' : '') + (!g2 && q.dir === x.dir ? ' j2' : '') + '" data-t="' + hm(new Date(x.at)) + '" title="' + T.esc(stamp(x.at)) + '">' +
				x.media.map(function (f, j) { return '<span class="sms-pic" data-id="' + x.id + '" data-n="' + j + '" data-type="' + T.esc(f.type) + '">Loading…</span>'; }).join('') +
				(x.body ? '<div class="sms-b" dir="auto">' + text(x.body) + (HM && x.dir === 'in' && x.id && open.charAt(0) === '+' && !cur.blocked ? '<button type="button" class="hm-rx" data-hm="rx" data-id="' + x.id + '" aria-label="React" title="React">' + ic('smile') + '</button>' : '') + '</div>' : '') + (x.re ? '<div class="sms-re">' + x.re.map(function (r) { return '<span title="' + (r.me ? 'You' : 'They') + '">' + T.esc(r.e) + '</span>'; }).join('') + '</div>' : '') + st + '</div>';
		});
		l.innerHTML = h || '<p class="sms-none">Write the first message below.</p>';
		l.querySelectorAll('.sms-pic').forEach(media); vmShow();
		if (end) l.scrollTop = l.scrollHeight;
	}
	function media(el) { // pictures need our sign-in, so they are fetched and then shown
		var k = el.dataset.id + '/' + el.dataset.n, ty = el.dataset.type;
		var show = function (u) {
			var at = /^image\/(jpeg|png|gif|webp)$/.test(ty) ? '<a href="' + u + '" target="_blank"><img src="' + u + '" alt="Picture from this text"></a>' : /^video\/(mp4|3gpp)$/.test(ty) ? '<video controls src="' + u + '"></video>' : /^audio\//.test(ty) ? '<audio controls src="' + u + '"></audio>' : '<a href="' + u + '" download="attachment">Download file</a>';
			el.innerHTML = at; var im = el.querySelector('img'); if (im) im.onload = function () { var l = $('.sms-log'); if (l && l.scrollHeight - l.scrollTop - l.clientHeight < im.height + 80) l.scrollTop = l.scrollHeight; };
		};
		if (pic[k]) return show(pic[k]);
		T.blob('sms/media?id=' + el.dataset.id + '&n=' + el.dataset.n).then(function (b) { pic[k] = URL.createObjectURL(b); show(pic[k]); }).catch(function () { el.textContent = 'The picture could not be loaded.'; });
	}
	/* pictures to send: made smaller here first (phone companies refuse big ones); this also takes out where the photo was taken */
	function choose(cam) {
		var i = document.createElement('input'); i.type = 'file'; i.accept = cam ? 'image/*' : 'image/*,video/*'; if (cam) i.capture = 'environment'; else i.multiple = true;
		i.onchange = function () { take([].slice.call(i.files)); }; i.style.display = 'none'; app.appendChild(i); i.click(); setTimeout(function () { i.remove(); }, 6e5);
	}
	function take(l) {
		var p = open; if (!p || page(p) || !l.length) return; add[p] = add[p] || [];
		if (l.concat(add[p].map(function (x) { return x.blob; })).some(function (f) { return /^(video|audio)\//.test(f.type); })) { if (l.length > 1 || add[p].length) { T.toast('Send a video or a voice message by itself.'); return; } if (l[0].size > (C.up || 6e7)) { T.toast('This video is too big. Please choose a shorter one.'); return; } add[p].push({ blob: l[0], url: URL.createObjectURL(l[0]) }); thumbs(); return; }
		if (add[p].length + l.length > 5) { T.toast('At most 5 pictures in one text.'); l = l.slice(0, 5 - add[p].length); }
		l.reduce(function (c, f) { return c.then(function () { return small(f); }).then(function (b) { add[p].push({ blob: b, url: URL.createObjectURL(b) }); if (open === p) thumbs(); }).catch(function (x) { err(x); }); }, Promise.resolve());
	}
	function small(f) {
		if (f.type === 'image/gif' && f.size < 9e5) return Promise.resolve(f); // keeps moving
		return new Promise(function (ok, no) {
			var u = URL.createObjectURL(f), im = new Image(), bad = function () { URL.revokeObjectURL(u); no(new Error('This picture could not be opened. Please choose another.')); };
			im.onerror = bad; im.onload = function () {
				var side = 1600, q = .85, c = document.createElement('canvas'), go1 = function () {
					var k = Math.min(1, side / Math.max(im.naturalWidth, im.naturalHeight)); c.width = Math.max(1, Math.round(im.naturalWidth * k)); c.height = Math.max(1, Math.round(im.naturalHeight * k));
					var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(im, 0, 0, c.width, c.height);
					c.toBlob(function (b) { if (!b) return bad(); if (b.size > 55e4 && side > 500) { if (q > .65) q -= .1; else side *= .8; return go1(); } URL.revokeObjectURL(u); ok(b); }, 'image/jpeg', q);
				}; go1();
			}; im.src = u;
		});
	}
	function thumbs() {
		var b = $('.sms-thumbs'), l = add[open] || []; if (!b) return; b.hidden = !l.length;
		b.innerHTML = l.map(function (x, i) { var av1 = /^(video|audio)/.exec(x.blob.type); if (av1) return '<span class="' + av1[1] + '"><' + av1[1] + ' controls playsinline src="' + x.url + '"></' + av1[1] + '><button type="button" data-a="unpic" data-i="' + i + '" aria-label="Remove it">' + ic('close') + '</button></span>'; return '<span><img src="' + x.url + '" alt="Picture ' + (i + 1) + ' to send"><button type="button" data-a="unpic" data-i="' + i + '" aria-label="Remove picture ' + (i + 1) + '">' + ic('close') + '</button></span>'; }).join('');
		var t = $('.sms-in textarea'); t.placeholder = l.length ? 'Add text' : 'Text message'; grow(t);
	}
	function send() {
		if (CH.timed()) { CH.sched(); return; }
		var t = $('.sms-in textarea'), v = t ? t.value.trim() : '', p = open, l = (add[p] || []).slice(); if (!t || (!v && !l.length) || sending || !p || page(p)) return;
		sending = true; newAt = 0; $('.sms-send').disabled = true;
		var f = fd({ to: p, body: v }); l.forEach(function (x, i) { var av2 = /^(video|audio)/.exec(x.blob.type); if (av2) T.toast(av2[1] === 'video' ? 'Making the video small enough for a text. This can take a minute…' : 'Sending your voice message…'); f.append('pic[]', x.blob, av2 ? av2[1] + '.mp4' : 'picture-' + (i + 1) + (x.blob.type === 'image/gif' ? '.gif' : '.jpg')); });
		T.api('sms/send', { method: 'POST', body: f }).then(function () {
			delete drafts[p]; l.forEach(function (x) { URL.revokeObjectURL(x.url); }); add[p] = (add[p] || []).filter(function (x) { return l.indexOf(x) < 0; });
			if (open === p && !detail) { var n = $('.sms-in textarea'); if (n) { n.value = ''; thumbs(); } }
			return load(true).then(function () { setTimeout(function () { if (open === p) thread(p, true); }, 3500); });
		}).catch(err).then(function () { sending = false; var b = $('.sms-send'); if (b) b.disabled = false; });
	}

	/* Start chat */
	var pt, pseq = 0;
	function newChat() {
		cur = null; seq++;
		$('.sms-main').innerHTML = '<header class="sms-bar"><button type="button" class="sms-ib sms-bk" data-a="back" aria-label="Back">' + ic('back') + '</button><div class="sms-who"><span><b>New conversation</b></span></div></header>' +
			'<div class="sms-to"><label>To <input type="text" autocomplete="off" placeholder="Type a name or phone number" aria-label="Name or phone number"></label></div><div class="sms-pick"></div>';
		$('.sms-to input').focus(); people('');
	}
	function num(v) { var d = v.replace(/\D/g, ''); if (/[a-z]/i.test(v)) return ''; return v.trim().charAt(0) === '+' ? (d.length > 7 && d.length < 16 ? '+' + d : '') : d.length === 10 ? '+1' + d : d.length === 11 && d.charAt(0) === '1' ? '+' + d : ''; }
	function pick(v) { var p = num(v); if (p) go(p); else T.toast('Choose a person from the list, or type a full phone number.'); }
	function people(v) {
		clearTimeout(pt); var my = ++pseq, p = num(v), box = $('.sms-pick'), top = p ? '<button type="button" class="sms-row" data-peer="' + p + '">' + av({ peer: p }) + '<span class="sms-t"><b>Text ' + T.esc(known(p).num) + '</b></span></button>' : '';
		if (!v.trim()) { box.innerHTML = (+ln.groups && !C.staff ? '<button type="button" class="sms-row" data-a="group"><span class="sms-av gp">' + ic('people') + '</span><span class="sms-t"><b>Group text</b></span></button>' : '') + (items || []).slice(0, 20).map(function (x) { return '<button type="button" class="sms-row" data-peer="' + T.esc(x.peer) + '">' + av(x) + '<span class="sms-t"><b dir="auto">' + T.esc(label(x)) + '</b>' + (x.name || x.maybe ? '<span>' + T.esc(x.num) + '</span>' : '') + '</span></button>'; }).join(''); return; }
		box.innerHTML = top; if (v.trim().length < 2) return;
		if (few()) return; pt = setTimeout(function () { T.api('sms/people?q=' + encodeURIComponent(v.trim())).then(function (l) {
			if (my !== pseq || !box.isConnected) return;
			box.innerHTML = top + l.map(function (x) { return '<button type="button" class="sms-row" data-peer="' + T.esc(x.peer) + '">' + av(x) + '<span class="sms-t"><b dir="auto">' + T.esc(x.name) + '</b><span>' + T.esc(x.num) + '</span></span></button>'; }).join('') || '<p class="sms-none">No one found. You can type a phone number.</p>';
		}).catch(function () {}); }, 250);
	}

	/* addresses: none = list, #c/<number> = conversation, #i/<number> = its Details, #new = Start chat */
	var redraw = null, arch = false, sel = null, held = 0, deepA = false, add = {}; // add: pictures waiting to be sent, for each conversation
	var side1 = false, tab = store('cbs-tab') === 'keys' ? (few() ? 'msgs' : 'recents') : store('cbs-tab') || (C.staff ? 'msgs' : 'home'), calls = null, ppl = null, exp = null, lastTab = '', dialed = ''; try { var kept = sessionStorage.getItem('cbs-keep'); sessionStorage.removeItem('cbs-keep'); if (kept) tab = kept; } catch (x) {} // kept: the app was just started again for an update. side1: Details opened from a tab
	var CH, detail = false, deep = false; // Details is open; the conversation is right behind it
	var toolD = false; // a page opened from Community tools or Settings: Back returns there first
	function under(h) { toolD = came; came = true; location.hash = h; }
	var came = false; // the list is right behind us, so Back can really go back
	function go(p) { var h = '#c/' + encodeURIComponent(p); if (!open) { came = true; location.hash = h; } else { history.replaceState(null, '', location.pathname + h); route(); } }
	function back() {
		if (detail) { if (deep || side1) history.back(); else { history.replaceState(null, '', location.pathname + '#c/' + encodeURIComponent(open)); route(); } return; }
		if (open === 'settings' && setG) { if (setDeep) history.back(); else { history.replaceState(null, '', location.pathname + '#settings'); route(); } return; }
		if (/^menu\//.test(open || '') && came) { history.back(); return; }
		if (came) { came = setDeep || (toolD && open !== 'tools' && open !== 'settings'); if (!came) toolD = false; history.back(); } else { history.replaceState(null, '', location.pathname); route(); }
	}
	function route() {
		var m = location.hash.match(/^#(?:(call\/\d+|after\/\+?\d+|new|today|tools|manage|changes|status|follow|apart|settings(?:\/\w+)?|minyan|class|gifts|activity|trash|(?:lists|groups)(?:\/\w+)?|menu(?:\/\w+)+)|[ci]\/(.+))$/), p = null;
		try { p = m ? m[1] || decodeURIComponent(m[2]) : null; } catch (x) {}
		if (p === 'manage') { p = 'settings'; history.replaceState(null, '', location.pathname + '#settings'); }
		setG = ''; if (/^settings/.test(p || '')) { setG = p.slice(9); p = 'settings'; if (!setG) setDeep = false; } if (!p) setDeep = false;
		detail = !!p && location.hash.slice(0, 3) === '#i/'; if (!detail) { deep = false; side1 = false; } if (location.hash === '#voicemail') { history.replaceState(null, '', location.pathname); tab = 'vm'; loadCalls(); } if (location.hash === '#home') { history.replaceState(null, '', location.pathname); if (HM) { tab = 'home'; HM.load(); } } if (location.hash === '#recents') { history.replaceState(null, '', location.pathname); tab = 'recents'; loadCalls(); } if (location.hash === '#week') { history.replaceState(null, '', location.pathname); tab = 'people'; week = null; loadPpl(); loadWeek(); } if (location.hash === '#menu') { history.replaceState(null, '', location.pathname); if (MN) tab = 'menu'; } if (location.hash === '#archived') tab = 'msgs'; if (p === 'new' && !phone()) tab = 'msgs';
		vmStop(); CH.shut(); sel = null; if (MN && tab !== 'menu') MN.edit(false); arch = location.hash === '#archived' || (arch && !!p); if (!arch) deepA = false;
		if (!p || location.hash === '#find') findOn(location.hash === '#find'); open = p; if (!p) came = false; if (!!p !== app.classList.contains('sms-open')) { app.classList.add('moved'); clearTimeout(mvT); mvT = setTimeout(function () { app.classList.remove('moved'); }, 320); } /* only when a page opens or closes, never between the tabs */ app.classList.toggle('sms-open', !!p); drawList();
		if (C.staff && (p === 'minyan' || p === 'today' || p === 'tools' || p === 'changes' || p === 'status' || p === 'follow' || p === 'apart' || p === 'class' || p === 'gifts' || p === 'activity' || p === 'trash' || /^(call\/|after\/|lists|groups|menu)/.test(p || '') || (p === 'new' && few()))) { history.replaceState(null, '', location.pathname); route(); return; }
		if (MN) { if (/^menu\//.test(p || '')) { MN.open(p.slice(5)); return; } MN.close(); }
		if (p === 'settings') (C.staff ? staffSet : settings)(); else if (/^lists/.test(p || '')) lists(p.slice(6)); else if (/^groups/.test(p || '')) groups(p.slice(7)); else if (/^call\//.test(p || '')) CM.call(p.slice(5)); else if (/^after\//.test(p || '')) CM.after(p.slice(6)); else if (p === 'class') klass(); else if (p === 'gifts') gifts(); else if (p === 'activity') activity(); else if (p === 'trash') CH.trash(); else if (p === 'today') HM.today(); else if (p === 'tools') toolPage(); else if (p === 'changes') CM.changes(); else if (p === 'status') HM.status(); else if (p === 'follow') CM.follow(); else if (p === 'apart') CM.apart(); else if (p === 'minyan') minyan(); else if (p === 'new') newChat(); else if (detail) info(p); else if (p) thread(p); else if (MN && tab === 'menu' && !phone()) MN.open('home'); else if (!phone()) { cur = null; seq++; lastP = ''; $('.sms-main').innerHTML = ''; pane(); } else { cur = null; seq++; $('.sms-main').innerHTML = '<div class="sms-hello">' + ic('chat') + '<h2>Chabad Line</h2><p>Calls and texts of ' + C.num + '.</p></div>'; }
	}

	/* ---------- the team: helpers with their own sign-in (team.php) ---------- */
	function few() { return !!C.staff && !C.staff.all; } // a helper who sees only what was given to them
	function team() { return !!C.staff || !!(ln && +ln.teamon && ln.team.length); }
	function mate(id) { if (id === 'me') return C.staff ? C.owner : 'you'; if (C.staff && C.staff.id === id) return 'you'; return (((ln && ln.team) || []).filter(function (x) { return x.id === id; })[0] || { name: 'a team member' }).name; }
	function teamTo(p) { return cur && cur.peer === p && cur.to != null ? cur.to : known(p).to || ''; }
	function withBar() { var e = $('.sms-with'); if (!e) return; var to = team() && cur ? cur.to || '' : ''; e.hidden = !to; if (to) { var h = '<span>Assigned to ' + T.esc(mate(to)) + '</span><button type="button" data-a="give">Change</button>'; if (e.dataset.h !== h) { e.dataset.h = h; e.innerHTML = h; } } }
	function give(p, to, done) { return T.api('sms/assign', { method: 'POST', body: fd({ peer: p, to: to, done: done ? 1 : '' }) }).then(function (d) { T.toast(d.to ? (mate(d.to) === 'you' ? 'You have it now.' : 'Assigned to ' + mate(d.to) + '.') : done ? 'Marked as done.' : 'No longer assigned.'); if (HM) HM.load(true); if (few()) { back(); load(true); return; } load(true); if (open === p && !detail) thread(p, true); }).catch(err); }
	function givePop(b, p) {
		var to = teamTo(p), me = C.staff ? C.staff.id : 'me', l = [];
		if (to !== me && !few()) l.push(['I’ll take it', function () { give(p, me); }]);
		if (C.staff && to !== 'me') l.push(['Assign to ' + C.owner, function () { give(p, 'me'); }]);
		((ln && ln.team) || []).forEach(function (x) { if (x.id !== to && x.id !== me) l.push(['Assign to ' + x.name, function () { give(p, x.id); }]); });
		if (to) l.push([few() ? 'Give it back' : 'Remove the assignment', function () { give(p, ''); }], ['Mark as done', function () { give(p, '', 1); }]); pop(b, l);
	}
	function cmtDlg(p) {
		var x = box('Team comment', '<p>' + T.esc(label(known(p))) + '</p><label>Comment<textarea rows="3" maxlength="2000" dir="auto"></textarea></label><p class="sms-hint">Only the team sees it, never the person.</p>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), t = f.querySelector('textarea'), s = f.querySelector('[type=submit]'); t.focus();
		f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; T.api('sms/comment', { method: 'POST', body: fd({ peer: p, body: t.value }) }).then(function () { x[1](); if (open === p) thread(p, true); }).catch(function (y) { b.textContent = y.message; b.hidden = false; s.disabled = false; }); });
	}
	function staffDo(o) { return T.api('sms/staff', { method: 'POST', body: fd(o) }).then(function (d) { ln = d; if (open === 'settings') settings(); if (d.login) loginDlg(d.login); return d; }); }
	function loginDlg(l) {
		var tx = 'Chabad Line: https://' + C.host + '\nUsername: ' + l.user + '\nPassword: ' + l.pass, x = box('Sign-in for ' + T.esc(l.name), '<p class="sms-lg" dir="ltr">' + C.host + '<br>Username: <b>' + T.esc(l.user) + '</b><br>Password: <b>' + T.esc(l.pass) + '</b></p><p class="sms-hint">The password is shown only now. You can make a new one any time.</p><div class="row"><button type="button" class="done" data-d="x">Done</button><button type="submit" class="done">Copy</button></div>');
		x[0].addEventListener('submit', function (e) { e.preventDefault(); copy(tx, 'Copied. You can paste it in a message to them.'); }); x[0].querySelector('[type=submit]').focus();
	}
	function mateAdd() {
		var rd = function (v, a, b, on) { return '<label class="sms-op"><span>' + a + '<small>' + b + '</small></span><input type="radio" name="all" value="' + v + '"' + (on ? ' checked' : '') + '></label>'; };
		var x = box('Add a team member', '<label>Name<input name="nm" type="text" maxlength="40" autocomplete="off" autocapitalize="words"></label><div class="sms-card in">' + rd(0, 'Only what I give them', 'You assign a conversation when you want.', 1) + rd(1, 'Every conversation', 'All texts, calls and voicemails, also personal ones.') + '</div>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Add</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), s = f.querySelector('[type=submit]'); f.nm.focus();
		f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; staffDo({ 'do': 'add', name: f.nm.value, all: f.all.value }).then(x[1]).catch(function (y) { b.textContent = y.message; b.hidden = false; s.disabled = false; }); });
	}
	function matePop(b, id) {
		var m = ln.team.filter(function (x) { return x.id === id; })[0]; if (!m) return; var sure = function (t, s, k, o) { var x = box(t, '<p>' + s + '</p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">' + k + '</button></div>'); x[0].addEventListener('submit', function (e) { e.preventDefault(); x[1](); staffDo(o).catch(err); }); };
		pop(b, [[m.all ? 'Show only what I give them' : 'Show every conversation', function () { if (m.all) return staffDo({ 'do': 'all', id: id, v: 0 }).catch(err); sure('Show every conversation?', T.esc(m.name) + ' will see all texts, calls and voicemails, also personal ones.', 'Show', { 'do': 'all', id: id, v: 1 }); }], ['New password', function () { sure('New password?', T.esc(m.name) + ' is signed out until the new one is used.', 'New password', { 'do': 'pw', id: id }); }], ['Remove', function () { sure('Remove ' + T.esc(m.name) + '?', 'They are signed out right away. Their comments and texts stay in the conversations.', 'Remove', { 'do': 'del', id: id }); }]]);
	}
	function staffSet() { // a helper's Settings: only this device
		cur = null; seq++; sub().catch(function () { return null; }).then(function (s) {
			if (open !== 'settings') return; var on = !!(s && store('cbs-push') && Notification.permission === 'granted'), ios = /iPhone|iPad/.test(navigator.userAgent), m = $('.sms-main');
			m.innerHTML = '<header class="sms-bar"><button type="button" class="sms-ib" data-a="back" aria-label="Back">' + ic('back') + '</button><div class="sms-who"><span><b>Settings</b></span></div></header><div class="sms-info sms-set"><h3>Notifications</h3><div class="sms-card">' + (pushOk() ? '<label class="sms-op"><span>Notifications on this device<small>New texts, voicemails and conversations given to you.</small></span><input type="checkbox" role="switch" data-s="push"' + (on ? ' checked' : '') + '></label>' : '<p>' + (ios ? 'To get notifications, install the app first.' : 'This browser can’t show notifications.') + '</p>') + '</div>' +
				(installed() ? '' : '<h3>App</h3><div class="sms-card">' + (window.cbsInstall ? '<button type="button" class="sms-op" data-d="install"><span>Install app</span></button>' : '<p>' + (ios ? 'To install: tap Share, then “Add to Home Screen”.' : 'To install: open your browser’s menu and choose “Install app” or “Add to Home screen”.') + '</p>') + '</div>') + '<h3>Signed in</h3><div class="sms-card"><p>' + T.esc(C.staff.name) + '. ' + (C.staff.all ? 'You see every conversation.' : 'You see the conversations given to you.') + ' People see ' + C.num + ' when you call or text.</p></div></div>';
			$('.sms-set').onchange = function (v) { var i = v.target; if (i.dataset.s !== 'push') return; i.disabled = true; (i.checked ? pushOn() : pushOff()).catch(err).then(function () { if (open === 'settings') staffSet(); }); };
			$('.sms-set').onclick = function (v) { if (v.target.closest('[data-d=install]') && window.cbsInstall) { window.cbsInstall.prompt(); window.cbsInstall = null; staffSet(); } };
		});
	}
	/* ---------- call notes: written by the server from a recorded call (notes.php) ---------- */
	function aiHtml(x) {
		var j; try { j = JSON.parse(x.body); } catch (e) { return ''; }
		return '<div class="sms-nte ai"><small>' + ic('note') + 'Call notes, written by the computer</small><p dir="auto">' + T.esc(j.s) + '</p>' + (j.todo || []).map(function (y, i) { return '<button type="button" class="td" data-a="aidone" data-id="' + x.id + '" data-i="' + i + '" aria-pressed="' + !!y[1] + '"><i>' + (y[1] ? ic('ok') : '') + '</i><span dir="auto">' + T.esc(y[0]) + '</span></button>'; }).join('') + '<div class="ft"><button type="button" data-a="aitext" data-id="' + x.id + '">Read the call</button><button type="button" data-a="undo" data-id="' + x.id + '">Delete</button></div></div>';
	}
	function aiText(id) {
		T.api('sms/ainote?id=' + id).then(function (d) {
			var z = function (s) { s = Math.floor(s); return Math.floor(s / 60) + ':' + (s % 60 < 10 ? '0' : '') + s % 60; };
			box('The call', '<div class="sms-tr">' + d.lines.map(function (l) { return '<p dir="auto"><small>' + z(l[1]) + ' · ' + T.esc(l[0] === 'me' ? (d.me === C.owner ? 'You' : d.me) : d.who) + '</small>' + T.esc(l[2]) + '</p>'; }).join('') + '</div><p class="sms-hint">Written by the computer, so some words can be wrong.</p><div class="row"><button type="button" class="done" data-d="x">Done</button></div>')[0].querySelector('.done').focus();
		}).catch(err);
	}
	/* ---------- call lists: one person after another (calllist.php) ---------- */
	var cl = null, clAt = -1;
	var CR = { ok: 'Spoke', txt: 'Texted', msg: 'Left voicemail', na: 'No answer', skip: 'Skipped', dnc: 'Don’t call again' };
	function lists(id) {
		cur = null; seq++; clAt = -1; cl = id && cl && cl.id === id ? cl : null;
		$('.sms-main').innerHTML = '<header class="sms-bar"><button type="button" class="sms-ib" data-a="back" aria-label="Back">' + ic('back') + '</button><div class="sms-who"><span><b>Call lists</b></span></div></header><div class="sms-info sms-set sms-cl"><p>Loading…</p></div>';
		clE = false; var e = $('.sms-cl'); e.onclick = clClick; e.oninput = function (v) { if (v.target.id === 'cl-b' && cl && cl.items[clAt]) clB[cl.id + cl.items[clAt].peer] = v.target.value; }; var bad = function (x) { if (e.isConnected) e.innerHTML = '<p>' + T.esc(x.message) + '</p>'; };
		T.api('sms/lists' + (id ? '?id=' + id : '')).then(function (d) { if (!e.isConnected) return; if (id) { cl = d; clDraw(); } else clIndex(d); }).catch(bad);
	}
	function clIndex(l) {
		$('.sms-cl').innerHTML = '<div class="sms-card">' + l.map(function (x) { return '<button type="button" class="sms-op" data-c="open" data-id="' + x.id + '"><span dir="auto">' + T.esc(x.name) + '<small>' + (x.left ? x.left + ' of ' + x.n + ' left to call' : 'All ' + x.n + ' done') + '</small></span></button>'; }).join('') + '<button type="button" class="sms-op" data-c="new"><span>' + (l.length ? 'New list' : 'Make your first list') + '<small>Donors, a ' + C.crm + ' group, or numbers you paste</small></span></button></div>';
	}
	var clM = {}, clB = {}, clE = false; // calls or texts, for each list; texts changed for one person; the text for everyone is being written
	function clTx() { return clM[cl.id] === undefined ? cl.items.some(function (y) { return y.st === 'txt'; }) : clM[cl.id]; }
	function clLeft(y) { return !y.st || (clTx() && (y.st === 'na' || y.st === 'msg')); } // no answer on the phone: a text is still to come
	function clNext(from) { for (var i = 0; i < cl.items.length; i++) { var j = (from + i) % cl.items.length; if (clLeft(cl.items[j])) return j; } return -1; }
	function clFill(x) { return clB[cl.id + x.peer] || (x.first ? cl.text.split('{first}').join(x.first) : cl.text.replace(/[ \t]*\{first\}/g, '')); }
	function clCard(x) { // personal texts: the text for everyone, then one person after another
		if (clE || !cl.text) return '<div class="sms-card"><div class="sms-op sms-tx"><label>One text for everyone on the list<textarea id="cl-t" rows="5" maxlength="900" dir="auto">' + T.esc(cl.text || 'Hi {first}, ') + '</textarea></label><div class="sms-2b"><button type="button" data-c="first">Add first name</button></div><small>You see it filled in for each person and can change it. Nothing goes out until you tap Send for that person.</small><button type="button" class="big" data-c="tsave">' + (cl.text ? 'Save' : 'Start') + '</button></div></div>';
		if (!x) return '<div class="sms-card"><p>Everyone on this list is done. Yasher koach!</p></div>'; var off = !cl.ready ? 'Waiting for the phone companies to approve texting from this number.' : cl.quiet ? 'Texts are off on Shabbat and Yom Tov.' : '';
		return '<div class="sms-card sms-cc">' + av(x) + '<h2 dir="auto">' + T.esc(x.name) + '</h2><p>' + T.esc(x.num) + '</p>' + (x.gift ? '<p class="gf">' + T.esc(x.gift) + '</p>' : '') + (x.st ? '<p class="gf">' + CR[x.st] + (x.at ? ', ' + short(x.at * 1000) : '') + '</p>' : '') + clRe(x) + '<div class="more"></div>' + (x.st === 'dnc' ? '' : '<label>Text<textarea id="cl-b" rows="5" maxlength="900" dir="auto">' + T.esc(clFill(x)) + '</textarea></label><p class="cl-h">' + off + '</p><button type="button" class="cb" data-c="tsend"' + (off ? ' disabled' : '') + '>' + ic('send') + '<span dir="auto">Send to ' + T.esc(x.first || x.name) + '</span></button><div class="rs">' + (cl.ai ? '<button type="button" data-c="tai" disabled>Make it personal</button>' : '') + '<button type="button" data-c="st" data-st="skip"' + (x.st === 'skip' ? ' aria-pressed="true"' : '') + '>Skip</button></div>') + '<button type="button" class="dn" data-c="tedit">Change the text for everyone</button></div>';
	}
	function clRe(x) { return x.re ? '<button type="button" class="nn cl-re" data-c="conv" dir="auto"><small>' + (x.re.how === 'call' ? 'Called you' : 'Answered') + ', ' + short(x.re.at) + '</small>' + T.esc(x.re.body) + '</button>' : ''; }
	function clDraw() {
		var e = $('.sms-cl'), h = $('.sms-who b'), n = cl.items.length, tx = clTx(), done = cl.items.filter(function (x) { return !clLeft(x); }).length, ans = cl.items.filter(function (x) { return x.re; }).length, qt = cl.items.filter(function (x) { return x.st === 'txt' && !x.re; }).length; if (!e) return; h.textContent = cl.name; if (clAt < 0) clAt = clNext(0);
		var ag = cl.items.filter(function (y) { return y.st === 'na' || y.st === 'msg'; }), x = cl.items[clAt], tg = function (k, s) { return '<button type="button" data-c="st" data-st="' + k + '"' + (x.st === k ? ' aria-pressed="true"' : '') + '>' + s + '</button>'; };
		e.innerHTML = '<div class="cl-m" role="group" aria-label="Call or text"><button type="button" data-c="mode" data-m="0" aria-pressed="' + !tx + '">Calls</button><button type="button" data-c="mode" data-m="1" aria-pressed="' + tx + '">Personal texts</button></div><div class="sms-pg" role="progressbar" aria-valuemin="0" aria-valuemax="' + n + '" aria-valuenow="' + done + '" aria-label="Called"><i style="width:' + done / n * 100 + '%"></i></div><p class="nt">' + done + ' of ' + n + ' done' + (ans ? ' · ' + ans + ' answered since' : '') + '</p>' +
			(tx ? clCard(x) : x ? '<div class="sms-card sms-cc">' + av(x) + '<h2 dir="auto">' + T.esc(x.name) + '</h2><p>' + T.esc(x.num) + '</p>' + (x.gift ? '<p class="gf">' + T.esc(x.gift) + '</p>' : '') + clRe(x) + '<div class="more"></div><button type="button" class="cb" data-c="call">' + ic('call') + 'Call</button><label>Note<textarea rows="2" maxlength="1500" dir="auto" placeholder="' + (+ln.civi ? 'Saved in the conversation and in ' + C.crm : 'Saved in the conversation') + '">' + '</textarea></label><div class="rs" role="group" aria-label="How did it go?">' + tg('ok', 'Spoke') + tg('msg', 'Left voicemail') + tg('na', 'No answer') + tg('skip', 'Skip') + '</div><button type="button" class="dn" data-c="st" data-st="dnc">Don’t call this person from lists again</button></div>' : '<div class="sms-card"><p>' + (ag.length ? 'You called everyone on this list.' : 'Everyone on this list is done. Yasher koach!') + '</p></div>') +
			(qt && !tx ? '<div class="sms-card"><button type="button" class="sms-op" data-c="calltx"><span>Call those who did not answer<small>' + many(qt, 'person', 'people') + ' you texted</small></span></button></div>' : '') + (ag.length && !tx ? '<div class="sms-card"><button type="button" class="sms-op" data-c="again"><span>Try again<small>' + many(ag.length, 'person', 'people') + ' you did not reach</small></span></button></div>' : '') + '<h3>Everyone</h3><div class="sms-card">' + cl.items.map(function (y, i) { return '<button type="button" class="sms-op' + (i === clAt ? ' on' : '') + '" data-c="to" data-i="' + i + '"><span dir="auto">' + T.esc(y.name) + '<small>' + (y.st ? CR[y.st] + (y.re ? ' · ' + (y.re.how === 'call' ? 'called you' : 'answered: “' + T.esc(y.re.body) + '”') : y.note ? ' · ' + T.esc(y.note) : '') : T.esc(y.gift || y.num)) + '</small></span></button>'; }).join('') + '</div><div class="sms-card"><button type="button" class="sms-op" data-c="copy"><span>Use these people again<small>A new list with the same people, like for the next holiday</small></span></button><button type="button" class="sms-op" data-c="del"><span>Delete this list</span></button></div>';
		if (x) { var p = x.peer; T.api('sms/lists?id=' + cl.id + '&peer=' + encodeURIComponent(p)).then(function (d) { var m = $('.sms-cc .more'); if (!m || !cl || !cl.items[clAt] || cl.items[clAt].peer !== p) return; var ab = $('[data-c=tai]'), th = $('.cl-h'); if (ab) { ab.disabled = !!d.priv; ab.hidden = !!d.priv; } if (th && !th.textContent) th.textContent = (d['new'] ? 'It is your first text to them, so “Reply STOP to opt out.” is added. ' : '') + (ab && !d.priv ? '“Make it personal” sends Claude their first name' + (+ln.ainotes ? ', this text and your last notes.' : ' and this text.') : ''); m.innerHTML = (d.brief ? '<p>' + T.esc(d.brief) + '</p>' : '') + d.notes.map(function (q) { return '<p class="nn" dir="auto"><small>' + short(q.at) + '</small>' + T.esc(q.body) + '</p>'; }).join(''); }).catch(function () {}); }
	}
	function clClick(v) {
		var b = v.target.closest('[data-c]'); if (!b || b.disabled) return; var c = b.dataset.c, x = cl && cl.items[clAt], e = $('.sms-cl');
		if (c === 'open') location.hash = 'lists/' + b.dataset.id;
		if (c === 'new') clNew(b);
		if (c === 'again') { b.disabled = true; T.api('sms/lists', { method: 'POST', body: fd({ 'do': 'again', id: cl.id }) }).then(function (d) { cl = d; clAt = clNext(0); clDraw(); e.scrollTop = 0; }).catch(function (y) { b.disabled = false; err(y); }); }
		if (c === 'mode') { clM[cl.id] = b.dataset.m === '1'; clE = false; clAt = clNext(0); clDraw(); }
		if (c === 'tedit') { clE = true; clDraw(); $('#cl-t').focus(); }
		if (c === 'conv') go(x.peer);
		if (c === 'first') { var ta = $('#cl-t'), tp = ta.selectionStart; ta.value = ta.value.slice(0, tp) + '{first}' + ta.value.slice(ta.selectionEnd); ta.focus(); ta.selectionStart = ta.selectionEnd = tp + 7; }
		var pst = function (o, f) { b.disabled = true; T.api('sms/lists', { method: 'POST', body: fd(o) }).then(function (d) { if (e.isConnected) f(d); }).catch(function (y) { b.disabled = false; err(y); }); };
		if (c === 'tsave') { var tv = $('#cl-t').value.trim(); if (!tv || tv === 'Hi {first},') { T.toast('Write a message first.'); $('#cl-t').focus(); return; } pst({ 'do': 'text', id: cl.id, body: tv }, function (d) { Object.keys(clB).forEach(function (k) { if (!k.indexOf(cl.id)) delete clB[k]; }); cl = d; clE = false; clM[cl.id] = true; if (clAt < 0) clAt = clNext(0); clDraw(); e.scrollTop = 0; }); }
		if (c === 'tsend') pst({ 'do': 'send', id: cl.id, peer: x.peer, body: $('#cl-b').value }, function (d) { var was = clAt; delete clB[cl.id + x.peer]; clM[cl.id] = true; cl = d; clAt = clNext(was + 1 < d.items.length ? was + 1 : 0); T.toast('Sent to ' + (x.first || x.name) + '.'); clDraw(); e.scrollTop = 0; });
		if (c === 'tai') { var o0 = $('#cl-b').value; b.textContent = 'Writing…'; b.disabled = true; T.api('sms/lists', { method: 'POST', body: fd({ 'do': 'ai', id: cl.id, peer: x.peer, body: o0 }) }).then(function (d) { var tb = $('#cl-b'); if (!tb || cl.items[clAt] !== x) return; tb.value = clB[cl.id + x.peer] = d.text; T.toast('Please read it before you send it.', 'Undo', function () { var q = $('#cl-b'); clB[cl.id + x.peer] = o0; if (q && cl.items[clAt] === x) q.value = o0; }); }).catch(err).then(function () { b.disabled = false; b.textContent = 'Make it personal'; }); }
		if (c === 'calltx') pst({ 'do': 'again', st: 'txt', id: cl.id }, function (d) { cl = d; clM[cl.id] = false; clAt = clNext(0); clDraw(); e.scrollTop = 0; });
		if (c === 'copy') { var y3 = box('Use these people again', '<label>Name of the new list<input name="nm" type="text" maxlength="60" autocomplete="off" autocapitalize="sentences"></label><p class="sms-hint">Everyone starts fresh. Your notes about them stay, and so does this list.</p>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Make the list</button></div>'), f3 = y3[0]; f3.nm.value = cl.name; f3.nm.focus(); f3.nm.select(); f3.addEventListener('submit', function (q) { q.preventDefault(); var s3 = f3.querySelector('[type=submit]'), b3 = f3.querySelector('.sms-bad'); if (s3.disabled) return; s3.disabled = true; T.api('sms/lists', { method: 'POST', body: fd({ 'do': 'copy', id: cl.id, name: f3.nm.value }) }).then(function (d) { y3[1](); if (open === 'lists' || /^#?lists/.test(location.hash.slice(1))) location.hash = 'lists/' + d.id; }).catch(function (y) { b3.textContent = y.message; b3.hidden = false; s3.disabled = false; }); }); }
		if (c === 'call') callPop(b, x.peer);
		if (c === 'to') { clAt = +b.dataset.i; clDraw(); e.scrollTop = 0; }
		if (c === 'st') {
			var st = b.dataset.st, go1 = function () { e.querySelectorAll('[data-c=st]').forEach(function (q) { q.disabled = true; }); T.api('sms/lists', { method: 'POST', body: fd({ 'do': 'mark', id: cl.id, peer: x.peer, st: x.st === st ? '' : st, note: clTx() ? '' : e.querySelector('textarea').value }) }).then(function (d) { store('cbs-last', null); var was = clAt, un = x.st === st; if (!e.isConnected) return; cl = d; clAt = un ? was : clNext(was + 1 < d.items.length ? was + 1 : 0); clDraw(); e.scrollTop = 0; }).catch(function (y) { e.querySelectorAll('[data-c=st]').forEach(function (q) { q.disabled = false; }); err(y); }); };
			if (st !== 'dnc' || x.st === 'dnc') return go1(); var y1 = box('Don’t call again?', '<p>' + T.esc(x.name) + ' will be left out of new lists too.</p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Don’t call again</button></div>'); y1[0].addEventListener('submit', function (q) { q.preventDefault(); y1[1](); go1(); });
		}
		if (c === 'del') { var y2 = box('Delete this list?', '<p>The people and your notes about them stay.</p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Delete</button></div>'); y2[0].addEventListener('submit', function (q) { q.preventDefault(); y2[1](); T.api('sms/lists', { method: 'POST', body: fd({ 'do': 'del', id: cl.id }) }).then(function () { back(); }).catch(err); }); }
	}
	function clNew(btn) {
		btn.disabled = true; T.api('sms/lists?src=1').then(function (l) {
			var x = box('New call list', '<label>Name<input name="nm" type="text" maxlength="60" autocomplete="off" autocapitalize="sentences" placeholder="Pesach calls"></label><div class="sms-card in">' + l.map(function (s) { return '<label class="sms-op"><span>' + T.esc(s.l) + '<small>' + (s.n === s.of ? s.n + (s.n === 1 ? ' person' : ' people') : s.n + ' of ' + s.of + ' have a phone number') + '</small></span><input type="checkbox" value="' + s.id + '"' + (s.n ? '' : ' disabled') + '></label>'; }).join('') + '</div><label>Or paste names and numbers, one on a line<textarea rows="3" dir="auto" placeholder="Name 716-555-0100"></textarea></label>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Make the list</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), s = f.querySelector('[type=submit]'); f.nm.focus();
			f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; b.hidden = true; T.api('sms/lists', { method: 'POST', body: fd({ 'do': 'make', name: f.nm.value, src: [].slice.call(f.querySelectorAll('input[type=checkbox]:checked')).map(function (q) { return q.value; }).join(','), typed: f.querySelector('textarea').value }) }).then(function (d) { x[1](); if (open === 'lists') location.hash = 'lists/' + d.id; }).catch(function (y) { b.textContent = y.message; b.hidden = false; s.disabled = false; }); });
		}).catch(err).then(function () { btn.disabled = false; });
	}

	/* ---------- class line: people call and press # (class.php) ---------- */
	var kl = null, klT = null, klOp = null, klN = 0;
	var PH = C.num;
	function subPage(ttl, cls) { cur = null; seq++; $('.sms-main').innerHTML = '<header class="sms-bar"><button type="button" class="sms-ib" data-a="back" aria-label="Back">' + ic('back') + '</button><div class="sms-who"><span><b dir="auto">' + ttl + '</b></span></div></header><div class="sms-info sms-set ' + cls + '"><p>Loading…</p></div>'; return $('.' + cls); }
	function ask1(ttl, txt, go1, f) { var x = box(ttl, '<p>' + txt + '</p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">' + go1 + '</button></div>'); x[0].addEventListener('submit', function (e) { e.preventDefault(); x[1](); f(); }); x[0].querySelector('[data-d=x]').focus(); }
	function klDo(o) { return T.api('sms/class', { method: 'POST', body: o instanceof FormData ? o : fd(o) }).then(function (d) { if (d.items) { klN++; kl = d; klDraw(); } return d; }); }
	function klass() { var e = subPage('Class line', 'sms-kl'); klOp = null; e.onclick = klClick; klLoad(); }
	function klLoad() {
		clearTimeout(klT); var e = $('.sms-kl'), v = live && live.querySelector('.kp'), n = klN; if (!e && !v) return;
		T.api('sms/class').then(function (d) { if (n === klN) { kl = d; klDraw(); } }).catch(function (x) { if (e && e.isConnected && !kl) e.innerHTML = '<p>' + T.esc(x.message) + '</p>'; }).then(function () { clearTimeout(klT); if (document.visibilityState === 'visible' || v) klT = setTimeout(klLoad, kl && (kl.live || kl.here.length) ? 4000 : 20000); else document.addEventListener('visibilitychange', klLoad, { once: true }); });
	}
	function ckey() { var k = ln.ckey; return k === 'the pound key' ? '#' : k || ''; } // the number of the class line in the menu
	function many(n, a, b) { return n + ' ' + (n === 1 ? a : b); }
	function klHere() { // who is on the line; the ones with a raised hand first
		var l = kl.here, on = kl.live && kl.live.on; return l.length ? l.map(function (x) { return '<div class="sms-op sms-bk1' + (x.h ? ' hand' : '') + '"><span dir="auto">' + T.esc(x.name) + '<small>' + (!on ? 'Waiting' : x.h ? 'Raised a hand' : x.m ? 'Listening' : 'Can speak') + '</small></span>' + (on ? '<button type="button" data-k1="mute" data-c="' + x.c + '" data-on="' + (x.m ? 0 : 1) + '">' + (x.m ? 'Unmute' : 'Mute') + '</button>' : '') + '</div>'; }).join('') + (on && l.length > 1 ? '<div class="sms-op sms-2b"><button type="button" data-k1="all" data-on="1">Mute everyone</button><button type="button" data-k1="all" data-on="0">Unmute everyone</button></div>' : '') : '<p>' + (on ? 'No one is on the line yet. People call ' + PH + ' and press ' + ckey() + '.' : '') + '</p>'; }
	function klDraw() {
		var v = live && live.querySelector('.kp'), e = $('.sms-kl'), a = kl.live, h = klHere(); if (v && v.dataset.h !== h) { v.dataset.h = h; v.innerHTML = '<div class="sms-mnc"><b>' + kl.here.length + '</b><span>on the line</span></div>' + h; }
		if (!e) return; var k = JSON.stringify([kl, klOp]); if (e.dataset.k === k) return; e.dataset.k = k; var y = e.scrollTop, op = function (c, t, s) { return '<button type="button" class="sms-op" data-k1="' + c + '"><span>' + t + (s ? '<small>' + s + '</small>' : '') + '</span></button>'; };
		e.innerHTML = (a ? '<h3 dir="auto">' + T.esc(a.title) + '</h3><div class="sms-card"><div class="sms-mnc"><b>' + kl.here.length + '</b><span>' + (a.on ? 'listening now' + (a.rec ? ', recording' : '') : a.left ? 'on the line. You left the class.' : 'on the line. Connecting you…') + '</span></div>' + (a.on || kl.here.length ? h : '') + (a.on ? '' : op('go', a.left ? 'Go back in' : 'Call again', a.left ? 'People can stay on the line for 3 minutes' : '')) + op('end', 'End the class') + '</div>' :
			'<h3>Live class</h3><div class="sms-card">' + (kl.here.length ? '<div class="sms-mnc"><b>' + kl.here.length + '</b><span>waiting for the class</span></div>' + h : '') + op('go', 'Start a class', 'You teach by phone or in the app. People listen by phone.') + (ckey() ? op('inv', 'Copy the invitation', 'Call ' + PH + ' and press ' + ckey()) : '') + '</div>' + (ckey() ? '' : '<button type="button" class="hm-al" data-a="clkey">' + ic('info') + '<span>No number in your Call Flow opens the class line, so callers cannot reach it. Tap to set it up.</span></button>') + '<p class="nt">When no class is on, callers hear ' + (kl.next ? '“The next class: ' + T.esc(kl.next) + '”' : 'that there is no class right now') + ' and can choose a recorded one. You can change this in Settings.</p>') +
			'<h3>Recorded classes</h3><div class="sms-card">' + kl.items.map(function (x) {
				var o = klOp === x.id, s = [new Date(x.at * 1000).toLocaleDateString([], { month: 'short', day: 'numeric' })]; if (x.file) s.push(long(x.sec > 59 ? Math.round(x.sec / 60) * 60 : x.sec)); if (x.came.length) s.push(many(x.came.length, 'person', 'people') + ' came'); s.push(x.wait ? 'the recording is being prepared…' : x.bad ? 'the recording could not be saved' : !x.file ? 'not recorded' : x.on ? 'on the phone line' : 'only here');
				var b = function (c, t) { return '<button type="button" data-k1="' + c + '" data-id="' + x.id + '">' + t + '</button>'; };
				return '<button type="button" class="sms-op" data-k1="open" data-id="' + x.id + '" aria-expanded="' + o + '"><span dir="auto">' + T.esc(x.title) + '<small>' + s.join(' · ') + '</small></span></button>' + (o ? '<div class="sms-op sms-ko">' + (x.file ? player({ id: 'k' + x.id, sec: x.sec }, 'Class') : '') + '<div class="sms-2b">' + (x.file ? b('pub', x.on ? 'Take off the phone line' : 'Put on the phone line') : '') + b('name', 'Rename') + (x.came.length ? b('came', 'Who came') : '') + b('del', 'Delete') + '</div></div>' : '');
			}).join('') + op('up', 'Add a recording', 'From this device, for callers to hear') + '</div>'; e.scrollTop = y; vmShow();
	}
	function klInv() { if (!ckey()) { T.toast('First choose a number for the class line in Call Flow.'); return; } copy('Join our class by phone: call ' + PH + ' and press ' + ckey() + '.' + (kl.next ? ' ' + kl.next + '.' : ''), 'Copied. You can paste it in a message.'); }
	function klGo(again1) {
		var me = 'About 1¢ a minute for you, and 1¢ a minute for each person who calls.' + (+ln.classrec ? ' It is recorded.' : ''), w = how(), rd = function (v, t) { return '<label class="sms-op"><span>' + t + '</span><input type="radio" name="via" value="' + v + '"' + ((w === 'carrier' ? 'tel' : 'web') === v ? ' checked' : '') + '></label>'; };

		var x = box(again1 ? 'Go back in' : 'Start a class', (again1 ? '' : '<label>Name of the class<input name="nm" type="text" maxlength="80" autocomplete="off" autocapitalize="sentences" value="' + T.esc(kl.last) + '" placeholder="Tanya class"></label>') + (coarse() ? '<div class="sms-card in">' + rd('web', 'Teach in the app') + rd('tel', 'Teach by regular phone call') + '</div>' : '') + '<p class="sms-hint">' + me + '</p>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Start</button></div>'), f = x[0], b = f.querySelector('.sms-bad'); if (f.nm) f.nm.focus();
		f.addEventListener('submit', function (e) {
			e.preventDefault(); var t = again1 ? kl.live.title : f.nm.value.trim(), via = coarse() ? f.via.value : 'web'; if (!t) { b.textContent = 'Give the class a name first.'; b.hidden = false; return; }
			if (via === 'web') { x[1](); talk('class', false, t); return; } T.api('sms/class', { method: 'POST', body: fd({ 'do': 'go', title: t }) }).then(function (r) { x[1](); location.href = 'tel:' + r.dial; klLoad(); }).catch(function (y) { b.textContent = y.message; b.hidden = false; });
		});
	}
	function klName(ttl, v, file, f1) {
		var x = box(ttl, (file ? '<label>Recording<input name="snd" type="file" accept="audio/*,.mp3,.m4a,.wav,.ogg"></label>' : '') + '<label>Name of the class<input name="nm" type="text" maxlength="80" autocomplete="off" value="' + T.esc(v) + '"></label>' + (file ? '<p class="sms-hint">Up to 30 MB. Callers can hear it as soon as it is ready.</p>' : '') + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), s = f.querySelector('[type=submit]'), no = function (m) { b.textContent = m; b.hidden = false; s.disabled = false; s.textContent = 'Save'; };
		if (file) f.snd.onchange = function () { if (!f.nm.value && f.snd.files[0]) f.nm.value = f.snd.files[0].name.replace(/\.\w+$/, '').replace(/_/g, ' ').slice(0, 80); }; else f.nm.focus();
		f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; if (file && !f.snd.files[0]) return no('Choose a recording first.'); if (file && f.snd.files[0].size > 31e6) return no('This recording is too big. It can be 30 MB at most.'); s.disabled = true; if (file) s.textContent = 'Uploading…'; f1(f).then(x[1]).catch(function (y) { no(y.message); }); });
	}
	function klClick(v) {
		var b = v.target.closest('[data-k1]'); if (!b || b.disabled) return; var c = b.dataset.k1, id = b.dataset.id, x = id && kl.items.filter(function (y) { return y.id === id; })[0], run = function (o) { b.disabled = true; return klDo(o).catch(err).then(function () { b.disabled = false; }); };
		if (c === 'go') klGo(!!kl.live); if (c === 'inv') klInv(); if (c === 'open') { klOp = klOp === id ? null : id; vmStop(); klDraw(); }
		if (c === 'mute') run({ 'do': 'mute', c: b.dataset.c, on: b.dataset.on }); if (c === 'all') run({ 'do': 'muteall', on: b.dataset.on });
		if (c === 'end') ask1('End the class?', 'Everyone on the line is disconnected.', 'End the class', function () { run({ 'do': 'end' }); });
		if (c === 'pub') run({ 'do': 'pub', id: id, on: x.on ? 0 : 1 }); if (c === 'name') klName('Rename', x.title, false, function (f) { return klDo({ 'do': 'title', id: id, title: f.nm.value }); });
		if (c === 'up') klName('Add a recording', '', true, function (f) { var o = fd({ 'do': 'up', title: f.nm.value }); o.append('sound', f.snd.files[0]); return klDo(o); });
		if (c === 'came') box('Who came', '<p>' + x.came.map(function (n) { return T.esc(n); }).join('<br>') + '</p><div class="row"><button type="button" class="done" data-d="x">Done</button></div>');
		if (c === 'del') ask1('Delete this class?', x.file ? 'The recording can’t be brought back.' : 'It is taken off this list.', 'Delete', function () { vmStop(); run({ 'do': 'del', id: id }); });
	}
	/* ---------- group texts (groups.php) ---------- */
	var gr = null, grT = null, grD = {}; // grD: what is being written, for each group {t, pic, at}
	var HI = C.org + ': ';
	function groups(id) {
		gr = null; clearTimeout(grT); var e = subPage('Group texts', 'sms-gr'); e.onclick = grClick; e.oninput = function (v) { if (v.target.id === 'gr-t') { grD[gr.id].t = v.target.value; grSum(); } if (v.target.id === 'gr-w') { grD[gr.id].at = +v.target.value; grSum(); } if (v.target.id === 'gr-n') { grD[gr.id].need = v.target.value; grSum(); } if (v.target.id === 'gr-pp') { grD[gr.id].ppl = v.target.checked ? 1 : 0; grSum(); } if (v.target.dataset.opt) { grD[gr.id].opts[+v.target.dataset.opt] = v.target.value; grSum(); } };
		T.api('sms/groups' + (id ? '?id=' + id : '')).then(function (d) { if (!e.isConnected) return; if (id) grShow(d); else grIndex(d); }).catch(function (x) { if (e.isConnected) e.innerHTML = '<p>' + T.esc(x.message) + '</p>'; });
	}
	function grIndex(l) { $('.sms-gr').innerHTML = '<div class="sms-card">' + l.map(function (x) { return '<button type="button" class="sms-op" data-g="open" data-id="' + x.id + '"><span dir="auto">' + T.esc(x.name) + '<small>' + many(x.n, 'person', 'people') + (x.last ? ' · last text ' + new Date(x.last * 1000).toLocaleDateString([], { month: 'short', day: 'numeric' }) : '') + '</small></span></button>'; }).join('') + '<button type="button" class="sms-op" data-g="new"><span>' + (l.length ? 'New group' : 'Make your first group') + '<small>Like “Women’s class” or “Hebrew School parents”</small></span></button><button type="button" class="sms-op" data-g="ev"><span>Text everyone coming to an event<small>From the events in ' + C.crm + '</small></span></button></div><p class="nt">Everyone gets a text of their own and answers only to you. Nobody sees who else is in the group.</p>'; }
	var grO = {}; // answers that are open on the screen
	function grTo() { var d = grD[gr.id], w = d && d.ref ? grPart(d.ref, d.only) : null; return gr.people.filter(function (x) { return !x.stop && !x.block && (!w || w.indexOf(x.peer) > -1); }); }
	function grLogOf(b) { return gr.log.filter(function (x) { return x.b === b; })[0]; }
	function grPart(b, only) { var x = grLogOf(b); return x && x.q ? x.q.who.filter(function (w) { return only === 'said' ? w.a : only === 'none' ? !w.a && !w.odd : w.a === only; }).map(function (w) { return w.peer; }) : []; }
	function grOnly(o, lab) { return o === 'yes' ? 'those who said yes' : o === 'none' ? 'those who did not answer yet' : o === 'said' ? 'everyone who answered' : 'those who chose “' + lab + '”'; }
	function grOpts(d) { return d.opts.map(function (s) { return s.trim(); }).filter(Boolean); }
	function grLine(d) { return d.ref || !d.k ? '' : d.k === 'rsvp' ? '\nReply with how many are coming, like ' + (d.ppl ? '2 adults 1 child' : '3') + '. If you cannot come, reply NO.' : d.k === 'help' ? '\nCan you help? Reply YES or NO.' : '\nReply with the number:' + grOpts(d).map(function (s, i) { return '\n' + (i + 1) + ' ' + s; }).join('') + '\nReply STOP to opt out.'; } // the same words as cbm_grp_line
	function grText(d) { return d.t.trim() + grLine(d); }
	function grKind() { // the part of "New text" that depends on what is asked
		var d = grD[gr.id], e = $('.gr-kd'); if (!e) return; e.innerHTML = d.k === 'rsvp' ? '<label class="gr-ck"><input type="checkbox" id="gr-pp"' + (d.ppl ? ' checked' : '') + '>Count adults and children</label>' : d.k === 'help' ? '<label>How many helpers do you need?<input id="gr-n" type="number" inputmode="numeric" min="1" max="500" value="' + T.esc(d.need) + '"></label>' : d.k === 'poll' ? '<label>Choices</label>' + d.opts.map(function (s, i) { return '<input type="text" data-opt="' + i + '" maxlength="40" dir="auto" aria-label="Choice ' + (i + 1) + '" placeholder="' + (['Sunday at 7 PM', 'Monday at 8 PM'][i] || 'Choice ' + (i + 1)) + '" value="' + T.esc(s) + '">'; }).join('') + (d.opts.length < 5 ? '<button type="button" class="gr-ao" data-g="opt">Add a choice</button>' : '') : '';
		document.querySelectorAll('.gr-k button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.k === d.k)); }); var g = $('[data-g=give]'); if (g) g.hidden = !!d.k; grSum();
	}
	function grQ(x) { // totals of a question, and who said what
		var q = x.q, E = T.esc, o = grO[x.b], said = q.who.length - q.none - q.odd, sm = [], nm = function (w) { return w.a === 'yes' ? (q.k === 'help' ? (w.n > 1 ? w.n + ' people' : 'Yes') : w.x ? (w.ad || w.ch ? many(w.ad, 'adult', 'adults') + (w.ch ? ', ' + many(w.ch, 'child', 'children') : '') : String(w.n)) : 'Yes, no number') : w.a === 'no' ? 'No' : w.a ? E(q.opts[+w.a.slice(1)]) : ''; };
		var h = q.k === 'poll' ? q.opts.map(function (s, i) { return '<div class="gr-b"><span dir="auto">' + E(s) + '</span><b>' + q.cnt[i] + '</b><div class="sms-pg"><i style="width:' + (said ? q.cnt[i] / said * 100 : 0) + '%"></i></div></div>'; }).join('') : '<div class="gr-t"><b>' + (q.k === 'help' ? q.n + ' of ' + q.need : q.n) + '</b><span>' + (q.k === 'help' ? (q.need === 1 ? 'helper' : 'helpers') + (q.n >= q.need ? '. You have enough' : '') : (q.n === 1 ? 'person coming' : 'people coming') + (q.ppl && q.n ? '<small>' + many(q.ad, 'adult', 'adults') + ' · ' + many(q.ch, 'child', 'children') + '</small>' : '')) + '</span></div>' + (q.k === 'help' ? '<div class="sms-pg"><i style="width:' + Math.min(100, q.n / q.need * 100) + '%"></i></div>' : '');
		if (q.k !== 'poll') { sm.push(q.yes + ' said yes', q.no + ' said no'); } if (q.odd) sm.push(q.odd + ' wrote something else'); sm.push(q.none ? q.none + ' did not answer yet' : 'everyone answered'); h += '<small>' + sm.join(' · ') + '</small>' + (q.bare && q.k === 'rsvp' ? '<small>' + many(q.bare, 'person', 'people') + ' said yes without a number and ' + (q.bare === 1 ? 'is' : 'are') + ' counted as one.</small>' : '');
		h += '<div class="sms-2b"><button type="button" data-g="show" data-b="' + x.b + '" aria-expanded="' + !!o + '">' + (o ? 'Hide answers' : 'See answers') + '</button><button type="button" data-g="part" data-b="' + x.b + '">Text them</button></div>'; if (!o) return h;
		var row = function (w) { return '<button type="button" class="rp" data-g="who" data-b="' + x.b + '" data-p="' + E(w.peer) + '"><b dir="auto">' + E(w.name) + (w.a ? '<em>' + nm(w) + '</em>' : '') + '</b>' + (w.hand ? '<span>Written down by you</span>' : w.t && !/^\s*(yes|no|\d{1,2})\s*[.!]*\s*$/i.test(w.t) ? '<span dir="auto">' + E(w.t) + '</span>' : '') + (w.bad && !w.a ? '<span>The text did not arrive</span>' : '') + '</button>'; }, sec = function (t, f) { var l = q.who.filter(f); return l.length ? '<h4>' + t + ' (' + l.length + ')</h4>' + l.map(row).join('') : ''; };
		return h + sec('Please read', function (w) { return !w.a && w.odd; }) + (q.k === 'poll' ? q.opts.map(function (s, i) { return sec(E(s), function (w) { return w.a === 'c' + i; }); }).join('') : sec('Yes', function (w) { return w.a === 'yes'; }) + sec('No', function (w) { return w.a === 'no'; })) + sec('No answer yet', function (w) { return !w.a && !w.odd; });
	}
	function grHand(x, w) { // an answer somebody said by phone
		var q = x.q, sel = function (l) { return '<label class="sms-hs">Their answer<select name="a">' + l.map(function (y) { return '<option value="' + y[0] + '"' + (w.a === y[0] ? ' selected' : '') + '>' + T.esc(y[1]) + '</option>'; }).join('') + '</select></label>'; }, no = [['', 'No answer yet']], n = function (k, t, v) { return '<label class="gr-hn">' + t + '<input name="' + k + '" type="number" inputmode="numeric" min="0" max="60" value="' + v + '"></label>'; };
		var f = grDlg('What did they say?', '<p dir="auto">' + T.esc(w.name) + '</p>' + (q.k === 'poll' ? sel(no.concat(q.opts.map(function (s, i) { return ['c' + i, s]; }))) : q.k === 'help' ? sel(no.concat([['yes', 'Yes, I can help'], ['no', 'No']])) : sel(no.concat([['yes', 'Coming'], ['no', 'Not coming']])) + '<div class="gr-hw">' + (q.ppl ? n('ad', 'Adults', w.ad || (w.a ? 0 : 1)) + n('ch', 'Children', w.ch || 0) : n('n', 'How many?', w.n || 1)) + '</div>'), 'Save', function (f) { return { 'do': 'hand', id: gr.id, b: x.b, peer: w.peer, a: f.a.value, n: f.n ? f.n.value : 0, ad: f.ad ? f.ad.value : 0, ch: f.ch ? f.ch.value : 0 }; }, function (d) { gr.log = d.log; grLog(); grSum(); T.toast('Saved.'); }), hw = f.querySelector('.gr-hw'); if (!w.a) f.a.value = q.k === 'poll' ? 'c0' : 'yes'; if (hw) { f.a.onchange = function () { hw.hidden = f.a.value !== 'yes'; }; f.a.onchange(); } f.a.focus();
	}
	function grNew(id) { return grD[id] = { t: HI, pic: null, at: 0, k: '', ppl: 0, need: '', opts: ['', ''] }; }
	function grFill(b, f) { b = b.replace(/\{give\}/g, 'To give, reply with an amount, like 36, and we will charge your Visa ending 4242.').replace(/[’‘]/g, "'").replace(/[“”]/g, '"').replace(/[–—]/g, '-').replace(/…/g, '...').trim(); b = f ? b.split('{first}').join(f) : b.replace(/[ \t]*\{first\}/g, ''); return /\bSTOP\b/.test(b) ? b : b + ' Reply STOP to opt out.'; }
	function segs(s) { var g = /^[@£$¥èéùìòÇ\n\rØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&'()*+,\-.\/0-9:;<=>?¡A-ZÄÖÑÜ§¿a-zäöñüà^{}\\\[~\]|€]*$/.test(s), n = g ? s.length + (s.match(/[\^{}\\\[~\]|€]/g) || []).length : s.length; return n <= (g ? 160 : 70) ? 1 : Math.ceil(n / (g ? 153 : 67)); }
	function grCost(l, d) { var c = 0; l.forEach(function (x) { c += d.pic ? 3.5 : 1.5 * segs(grFill(grText(d), x.first)); }); return c < 100 ? Math.ceil(c) + '¢' : '$' + (c / 100).toFixed(2); }
	function grSum() {
		var d = grD[gr.id], l = grTo(), e = $('.gr-s'), b = $('[data-g=send]'); if (!e) return; var s = segs(grFill(grText(d), (l.filter(function (x) { return x.first; })[0] || {}).first)); e.textContent = l.length ? 'To ' + many(l.length, 'person', 'people') + (s > 1 && !d.pic ? ' · counts as ' + s + ' texts each' : '') + ' · about ' + grCost(l, d) : d.ref ? 'Nobody is on this part of the list now.' : 'Add people first.';
		var li = $('.gr-li'), ln1 = grLine(d).trim(); if (li) { li.hidden = !ln1; li.querySelector('span').textContent = ln1; }
		b.disabled = !l.length || !gr.ready || d.t.trim() === HI.trim() || !d.t.trim() || (d.k === 'help' && !(+d.need > 0)) || (d.k === 'poll' && grOpts(d).length < 2); b.textContent = d.at ? 'Send later' : 'Send'; var w = $('#gr-w'); if (!d.at && !gr.now) { b.disabled = true; }
		var p = $('.gr-p'); p.innerHTML = d.pic ? '<span><img src="' + d.pic.url + '" alt="Picture to send"><button type="button" data-g="unpic" aria-label="Remove the picture">' + ic('close') + '</button></span>' : ''; p.hidden = !d.pic; $('[data-g=pic]').hidden = !!d.pic;
	}
	function grShow(d) { // the whole page; later only the list of sent texts is drawn again
		gr = d; var e = $('.sms-gr'); if (!e) return; $('.sms-who b').textContent = d.name; var D = grD[d.id] || grNew(d.id); if (D.ref && !grLogOf(D.ref)) D = grNew(d.id); if (D.at && !d.times.some(function (x) { return x.t === D.at; })) D.at = 0; if (!D.at && !d.now && d.times[0]) D.at = d.times[0].t;
		e.innerHTML = '<h3>New text</h3><div class="sms-card"><div class="sms-op sms-tx">' + (D.ref ? '<div class="gr-to"><span>To ' + T.esc(grOnly(D.only, D.lab)) + '<small dir="auto">' + T.esc(grLogOf(D.ref).body.split('\n')[0]) + '</small></span><button type="button" data-g="all" aria-label="Write to everyone">' + ic('close') + '</button></div>' : '<div class="gr-k" role="group" aria-label="What to send">' + [['', 'Message'], ['rsvp', 'Who is coming'], ['help', 'Ask for helpers'], ['poll', 'Poll']].map(function (y) { return '<button type="button" data-g="kind" data-k="' + y[0] + '">' + y[1] + '</button>'; }).join('') + '</div>') + '<label>Message<textarea id="gr-t" rows="5" maxlength="900" dir="auto">' + T.esc(D.t) + '</textarea></label><div class="gr-kd"></div><p class="gr-li" hidden><small>Added by itself</small><span dir="auto"></span></p><div class="sms-thumbs gr-p" hidden></div><div class="sms-2b"><button type="button" data-g="first">Add first name</button><button type="button" data-g="pic">Add a picture</button>' + (+ln.give ? '<button type="button" data-g="give">Ask for a donation</button>' : '') + '</div><label>When<select id="gr-w">' + (d.now ? '<option value="0">Now</option>' : '') + d.times.map(function (x) { return '<option value="' + x.t + '"' + (D.at === x.t ? ' selected' : '') + '>' + T.esc(x.l + ', ' + x.s) + '</option>'; }).join('') + '</select></label><small class="gr-s"></small><button type="button" class="big" data-g="send">Send</button></div></div><p class="nt">' + (d.ready ? '' : 'Waiting for the phone companies to approve texting from this number. ') + 'Goes out from 8 AM to 9 PM, never on Shabbat or Yom Tov. “Reply STOP to opt out.” is added by itself.</p><div class="gr-l"></div><h3>People (' + d.people.length + ')</h3><div class="sms-card">' +
			d.people.map(function (x) { return '<div class="sms-op sms-bk1"><span dir="auto">' + T.esc(x.name || x.num) + '<small>' + (x.stop ? 'Asked for no texts' : x.block ? 'Blocked, gets no texts' : x.name ? T.esc(x.num) : 'No name') + '</small></span><button type="button" data-g="remove" data-p="' + T.esc(x.peer) + '">Remove</button></div>'; }).join('') + '<button type="button" class="sms-op" data-g="add"><span>Add people<small>From ' + C.crm + ', or paste names and numbers</small></span></button></div>' + (d.word ? '<p class="nt">People can also join by texting ' + T.esc(d.word) + ' to ' + PH + '.</p>' : '') + '<div class="sms-card"><button type="button" class="sms-op" data-g="edit"><span>Name and word to join</span></button><button type="button" class="sms-op" data-g="del"><span>Delete this group</span></button></div>';
		grKind(); grLog();
	}
	function grLog() {
		var e = $('.gr-l'); if (!e) return; var now = Date.now() / 1000, h = gr.log.length ? '<h3>Sent and waiting</h3><div class="sms-card">' + gr.log.map(function (x) {
			var w = x.at > now + 60, s = w ? 'Goes out ' + when(x.at * 1000) + ' to ' + many(x.n, 'person', 'people') : (x.left ? x.left + ' still waiting · ' : '') + many(x.ok, 'delivered', 'delivered') + (x.go ? ' · ' + x.go + ' on the way' : '') + (x.no ? ' · ' + x.no + ' not delivered' : '');
			return '<div class="sms-op gr-m"><small>' + (w ? '' : stamp(x.at * 1000) + ' · ') + s + (x.only ? ' · to ' + T.esc(grOnly(x.only, x.lab)) : '') + '</small><p dir="auto">' + (x.pic ? '<em>Picture</em> ' : '') + T.esc(x.body) + '</p>' + (x.left ? '<button type="button" data-g="cancel" data-b="' + x.b + '">' + (w ? 'Cancel' : 'Stop sending') + '</button>' : '') + (x.q ? grQ(x) : '') + x.re.map(function (r) { return '<button type="button" class="rp" data-g="to" data-p="' + T.esc(r.peer) + '"><b dir="auto">' + T.esc(r.name) + '</b><span dir="auto">' + T.esc(r.body) + '</span></button>'; }).join('') + '</div>'; }).join('') + '</div>' : '';
		if (e.dataset.h !== h) { e.dataset.h = h; e.innerHTML = h; } clearTimeout(grT); var id = gr.id; if (gr.log.some(function (x) { return x.at < now + 60 && (x.left || (x.go && now - x.at < 900) || now - x.at < 3600); })) grT = setTimeout(function () { if (!$('.gr-l') || !gr || gr.id !== id) return; T.api('sms/groups?id=' + id).then(function (d) { if (gr && gr.id === id && $('.gr-l')) { gr.log = d.log; grLog(); if (grD[id] && grD[id].ref) grSum(); } }).catch(function () {}); }, gr.log[0].left || gr.log[0].go ? 5000 : 30000);
	}
	function grDo(o) { return T.api('sms/groups', { method: 'POST', body: o instanceof FormData ? o : fd(o) }); }
	function grDlg(ttl, html, ok, o, f1) { var x = box(ttl, html + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">' + ok + '</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), s = f.querySelector('[type=submit]'); f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; b.hidden = true; grDo(o(f)).then(function (d) { x[1](); f1(d); }).catch(function (y) { b.textContent = y.message; b.hidden = false; s.disabled = false; }); }); return f; }
	function grName(g) { grDlg(g ? 'Name and word to join' : 'New group', '<label>Name<input name="nm" type="text" maxlength="40" autocomplete="off" autocapitalize="sentences" placeholder="Women’s class" value="' + T.esc(g ? g.name : '') + '"></label><label>Word to join by text<input name="wd" type="text" maxlength="20" autocomplete="off" autocapitalize="characters" placeholder="WOMEN" value="' + T.esc(g ? g.word : '') + '"></label><p class="sms-hint">Someone who texts this word to ' + PH + ' is added by itself. You can leave it empty.</p>', 'Save', function (f) { return { 'do': g ? 'edit' : 'make', id: g ? g.id : '', name: f.nm.value, word: f.wd.value }; }, function (d) { if (g) grShow(d); else location.hash = 'groups/' + d.id; }).nm.focus(); }
	function grAdd(btn) {
		btn.disabled = true; T.api('sms/groups?src=1').then(function (l) {
			grDlg('Add people', '<label>Paste names and numbers, one on a line<textarea rows="3" dir="auto" placeholder="Name 716-555-0100"></textarea></label><p class="sms-hint">Or choose from ' + C.crm + ':</p><div class="sms-card in">' + l.map(function (s) { return '<label class="sms-op"><span>' + T.esc(s.l) + '<small>' + (s.n === s.of ? many(s.n, 'person', 'people') : s.n + ' of ' + s.of + ' have a phone number') + '</small></span><input type="checkbox" name="src" value="' + s.id + '"' + (s.n ? '' : ' disabled') + '></label>'; }).join('') + '</div><label class="sms-op sms-agree"><span>They agreed to get texts from Chabad<small>They signed the sheet, texted us first or told you yes. Your texting registration covers only them.</small></span><input type="checkbox" name="ok"></label>', 'Add', function (f) { return { 'do': 'add', id: gr.id, ok: f.ok.checked ? 1 : 0, typed: f.querySelector('textarea').value, src: [].slice.call(f.querySelectorAll('[name=src]:checked')).map(function (q) { return q.value; }).join(',') }; }, function (d) { T.toast(d.added ? many(d.added, 'person', 'people') + ' added.' : 'They were already in the group.'); grShow(d); });
		}).catch(err).then(function () { btn.disabled = false; });
	}
	function grClick(v) {
		var b = v.target.closest('[data-g]'); if (!b || b.disabled) return; var c = b.dataset.g, d = gr && grD[gr.id], t = $('#gr-t'), run = function (o, f) { b.disabled = true; grDo(o).then(f).catch(function (x) { b.disabled = false; err(x); }); };
		if (c === 'open') location.hash = 'groups/' + b.dataset.id; if (c === 'new') grName(null); if (c === 'ev') HM.event(); if (c === 'edit') grName(gr); if (c === 'add') grAdd(b); if (c === 'to') go(b.dataset.p);
		if (c === 'kind') { d.k = b.dataset.k; if (d.k) { d.t = d.t.replace(/\s*\{give\}/g, ''); t.value = d.t; } grKind(); }
		if (c === 'opt') { d.opts.push(''); grKind(); $('[data-opt="' + (d.opts.length - 1) + '"]').focus(); }
		if (c === 'all') { grNew(gr.id); grShow(gr); }
		if (c === 'show') { grO[b.dataset.b] = !grO[b.dataset.b]; grLog(); }
		if (c === 'who') { var qx = grLogOf(b.dataset.b), qw = qx.q.who.filter(function (y) { return y.peer === b.dataset.p; })[0]; pop(b, [[qw.a ? 'Change their answer' : 'Write down their answer', function () { grHand(qx, qw); }], ['Open the conversation', function () { go(qw.peer); }]]); }
		if (c === 'part') { var px = grLogOf(b.dataset.b), pl = (px.q.k === 'poll' ? px.q.opts.map(function (s, i) { return ['c' + i, s]; }) : [['yes', '']]).concat([['none', ''], ['said', '']]).map(function (y) { var n = grPart(px.b, y[0]).length, s = grOnly(y[0], y[1]); return n ? [s.charAt(0).toUpperCase() + s.slice(1) + ' (' + n + ')', function () { var g = grNew(gr.id); g.ref = px.b; g.only = y[0]; g.lab = y[1]; grShow(gr); $('.sms-gr').scrollTop = 0; $('#gr-t').focus(); }] : null; }).filter(Boolean); pop(b, ['Write a text to'].concat(pl)); }
		if (c === 'remove') run({ 'do': 'remove', id: gr.id, peer: b.dataset.p }, function (r) { var y = $('.sms-gr').scrollTop; grShow(r); $('.sms-gr').scrollTop = y; });
		if (c === 'cancel') run({ 'do': 'cancel', id: gr.id, b: b.dataset.b }, function (r) { gr.log = r.log; grLog(); T.toast('Stopped.'); });
		if (c === 'del') ask1('Delete this group?', 'The people and their conversations stay. Texts that are waiting are not sent.', 'Delete', function () { run({ 'do': 'del', id: gr.id }, function () { back(); }); });
		if (c === 'give') { if (t.value.indexOf('{give}') < 0) t.value = t.value.replace(/\s*$/, '') + ' {give}'; t.focus(); d.t = t.value; grSum(); T.toast('{give} becomes the person’s own way to give: their saved card, or a link.'); }
		if (c === 'first') { var p = t.selectionStart == null ? t.value.length : t.selectionStart; t.value = t.value.slice(0, p) + '{first}' + t.value.slice(t.selectionEnd); t.focus(); t.selectionStart = t.selectionEnd = p + 7; d.t = t.value; grSum(); }
		if (c === 'unpic') { d.pic = null; grSum(); }
		if (c === 'pic') { var i = document.createElement('input'); i.type = 'file'; i.accept = 'image/*'; i.style.display = 'none'; app.appendChild(i); i.onchange = function () { var f = i.files[0]; i.remove(); if (f) small(f).then(function (q) { d.pic = { blob: q, url: URL.createObjectURL(q) }; if ($('.gr-s')) grSum(); }).catch(err); }; i.click(); }
		if (c === 'send') {
			var l = grTo(), one = l.filter(function (x) { return x.first; })[0], w = d.at ? gr.times.filter(function (x) { return x.t === d.at; })[0] : null, x = box((d.at ? 'Send later to ' : 'Send to ') + many(l.length, 'person?', 'people?'), '<p class="gr-v" dir="auto">' + text(grFill(grText(d).replace(/\{give\}/g, '[how to give: their saved card, or a link]'), one && one.first)) + '</p>' + (/\{first\}/.test(d.t) && one ? '<p class="sms-hint">This is how ' + T.esc(one.name) + ' gets it.</p>' : '') + (/\{give\}/.test(d.t) ? '<p class="sms-hint">Everyone gets their own card in the text, or a link when there is no saved card.</p>' : '') + '<p>' + (w ? T.esc(w.l + ', ' + w.s) + '. ' : '') + 'This costs about ' + grCost(l, d) + '.</p>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Send</button></div>'), s = x[0].querySelector('[type=submit]'), key = [].map.call(crypto.getRandomValues(new Uint8Array(6)), function (n) { return ('0' + n.toString(16)).slice(-2); }).join(''); // the same tap is never sent twice
			x[0].addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; var o = fd({ 'do': 'send', id: gr.id, key: key, body: d.t, at: d.at || 0, kind: d.ref ? '' : d.k, ppl: d.ppl, need: d.need, opts: grOpts(d).join('\n'), ref: d.ref || '', only: d.only || '' }); if (d.pic) o.append('pic[]', d.pic.blob, 'picture.' + (d.pic.blob.type === 'image/gif' ? 'gif' : 'jpg')); grDo(o).then(function (r) { x[1](); delete grD[gr.id]; T.toast(d.at ? 'It will be sent ' + when(d.at * 1000) + '.' : 'Sending to ' + many(r.to, 'person', 'people') + '.'); if ($('.sms-gr')) { grShow(r); } }).catch(function (y) { var q = x[0].querySelector('.sms-bad'); q.textContent = y.message; q.hidden = false; s.disabled = false; }); }); s.focus();
		}
	}

	/* ---------- donations, saved replies, activity (give.php, report.php) ---------- */
	function tools() { var f = function (h) { return function () { came = !open; location.hash = h; }; }; return [+ln.follow ? ['Follow-ups', f('follow')] : null, ['Not in touch', f('apart')], +ln.lists ? ['Call lists', f('lists')] : null, +ln.groups ? ['Group texts', f('groups')] : null, +ln['class'] ? ['Class line', f('class')] : null, +ln.minyan ? ['Minyan request', f('minyan')] : null].filter(Boolean); }
	function toolPage() { // #tools: every tool that is on, with what it is for
		var W = { 'Follow-ups': ['check', 'What must not be forgotten', 'follow'], 'Not in touch': ['person', 'People to call or text again', 'apart'], 'Call lists': ['call', 'Call or text people one after another', 'lists'], 'Group texts': ['chat', 'One text to many, and who is coming', 'groups'], 'Class line': ['mic', 'Teach by phone, live or recorded', 'class'], 'Minyan request': ['people', 'Ask who can come', 'minyan'], 'Donations': ['heart', 'Requests, gifts and saved cards', 'gifts'] };
		var l = tools().map(function (x) { return x[0]; }).concat(+ln.give ? ['Donations'] : []);
		hubPage('Community tools', l.map(function (n) { var w = W[n]; return [w[0], n, w[1], w[2]]; }), '<button type="button" class="sms-dn1" data-h="settings/groups">Turn tools on or off</button>');
	}
	function hubPage(ttl, l, end) {
		var e = subPage(ttl, 'sms-hub'); e.innerHTML = '<div class="sms-card sms-mn1">' + l.map(function (w) { return '<button type="button" class="sms-op" data-h="' + w[3] + '"' + (w[4] ? ' data-to="' + w[4] + '"' : '') + '><i>' + ic(w[0]) + '</i><span>' + w[1] + '<small>' + w[2] + '</small></span></button>'; }).join('') + '</div>' + (end || '');
		e.onclick = function (v) { var b = v.target.closest('[data-h]'); if (!b) return; if (/^settings/.test(b.dataset.h)) { setTo = b.dataset.to || null; toolD = came; came = setDeep = true; location.hash = b.dataset.h; } else under(b.dataset.h); };
	}
	function giveOk(p) { return !C.staff && +ln.give && /^\+1\d{10}$/.test(p || '') && !(cur && cur.peer === p && cur.blocked); }
	function replyPop(b) {
		var i = $('.sms-in textarea'), l = (ln.replies || []).map(function (s) { return [s.length > 60 ? s.slice(0, 58).trim() + '…' : s, function () { var p = open, put = function (t) { if (open !== p || !i.isConnected) return; i.value = (i.value.trim() ? i.value.replace(/\s*$/, ' ') : '') + t; drafts[open] = i.value; grow(i); i.focus(); }; if (/\{\w+\}/.test(s)) T.api('sms/fill', { method: 'POST', body: fd({ peer: p, body: s }) }).then(function (d) { put(d.body); }).catch(err); else put(s); }]; });
		if (!l.length && C.staff) { T.toast('There are no saved replies yet.'); return; } pop(b, l.concat(C.staff ? [] : [0, [l.length ? 'Change these' : 'Write your first one', function () { came = !open; location.hash = 'settings/texts'; }]]));
	}
	function giveDlg(p) {
		var x = box('Ask for a donation', '<p>' + T.esc(label(known(p))) + '</p><div class="gv-c" aria-live="polite">Looking for a saved card…</div><label>Message<textarea rows="4" maxlength="600" dir="auto" disabled></textarea></label><p class="sms-hint"></p>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done" disabled>Send</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), t = f.querySelector('textarea'), s = f.querySelector('[type=submit]'), bad = function (y) { b.textContent = y.message; b.hidden = false; };
		T.api('sms/giveask?peer=' + encodeURIComponent(p)).then(function (d) {
			f.querySelector('.gv-c').innerHTML = d.card ? '<b>' + T.esc(d.card) + '</b>They answer with an amount, and this card is charged.' : '<b>They get a link to give</b>' + T.esc(d.no); t.value = d.text; t.disabled = false; f.querySelector('.sms-hint').textContent = 'Added at the end: ' + (d.card ? '“To give, reply with an amount, like 36, and we will charge your ' + d.card + '.”' : 'the link.');
			if (!d.ready) bad({ message: 'The phone companies have not approved texting from this number yet.' }); else if (d.quiet) bad({ message: 'Texts are off on Shabbat and Yom Tov.' }); else { s.disabled = false; t.focus(); }
		}).catch(function (y) { f.querySelector('.gv-c').remove(); bad(y); });
		f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; b.hidden = true; T.api('sms/giveask', { method: 'POST', body: fd({ peer: p, body: t.value }) }).then(function () { x[1](); T.toast('Sent.'); if (open === p && !detail) thread(p, true); load(true); }).catch(function (y) { bad(y); s.disabled = false; }); });
	}
	function gifts() { var e = subPage('Donations', 'sms-gf'); e.onclick = gfClick; T.api('sms/give').then(gfDraw).catch(function (x) { if (e.isConnected) e.innerHTML = '<p>' + T.esc(x.message) + '</p>'; }); }
	function gfDraw(d) {
		var e = $('.sms-gf'); if (!e) return; var E = T.esc, y = e.scrollTop, way = { ask: 'You asked', text: 'By text', phone: 'By phone' }, nm = function (x) { return E(x.name || x.num); }, tile = function (t, x) { return '<div><small>' + t + '</small><b>' + E(x[1]) + '</b><small>' + many(x[0], 'gift', 'gifts') + '</small></div>'; };
		var st = { ask: 'Requested', sure: 'Requested. Waiting for OK', link: 'Awaiting payment by link', going: 'Being charged now', rest: 'Answered on Shabbat. A text goes out afterward' };
		e.innerHTML = '<div class="gv-t">' + tile('This month', d.month) + tile('This year', d.year) + '</div>' + (d.on ? d.ready ? '' : '<p>Donations by text start after the phone companies approve texting from this number.</p>' : '<p>Donations are off. <a href="#settings/give">Open Settings</a></p>') +
			(d.gifts.length ? '<h3>Through Chabad Line</h3><div class="sms-card">' + d.gifts.map(function (x) { return '<button type="button" class="sms-op gv-r' + (x.st === 'paid' ? '' : ' bad') + '" data-g="to" data-p="' + E(x.peer) + '"><span dir="auto">' + nm(x) + '<small>' + (x.st === 'paid' ? 'Received · ' : 'Failed · ') + stamp(x.at) + ' · ' + (way[x.way] || '') + (x.card ? ' · ' + E(x.card) : '') + (x['in'] ? ' · saved in ' + x['in'] : '') + '</small>' + (x.why && x.st === 'paid' ? '<small>' + E(x.why) + '</small>' : '') + '</span><strong>' + E(x.sum) + '</strong></button>'; }).join('') + '</div>' : '<p class="sms-none">No donations yet.' + (d.on ? ' To ask someone, open their conversation and tap +.' : '') + '</p>') +
			(d.open.length ? '<h3>Pending donation requests</h3><div class="sms-card">' + d.open.map(function (x) { return '<div class="sms-op sms-bk1"><span dir="auto">' + nm(x) + '<small>' + (st[x.st] || '') + (x.sum ? ' · ' + E(x.sum) : '') + ' · ' + stamp(x.at) + '</small></span>' + (x.st === 'going' ? '' : '<button type="button" data-g="close" data-id="' + x.id + '" data-n="' + nm(x) + '">Cancel request</button>') + '</div>'; }).join('') + '</div><p class="nt">After you cancel, an answer no longer charges a card, and the link stops working.</p>' : '') +
			(d.cards.length ? '<h3>Saved cards</h3><div class="sms-card">' + d.cards.map(function (x) { return '<div class="sms-op sms-bk1"><span dir="auto">' + nm(x) + '<small>' + E(x.card) + '</small></span><button type="button" data-g="forget" data-id="' + x.id + '" data-n="' + nm(x) + '">Remove</button></div>'; }).join('') + '</div><p class="nt">People who chose to save their card. Cards from GiveWP and ' + C.crm + ' are found when you ask.</p>' : ''); e.scrollTop = y;
	}
	function gfClick(v) {
		var b = v.target.closest('[data-g]'); if (!b || b.disabled) return; var c = b.dataset.g, run = function () { b.disabled = true; T.api('sms/give', { method: 'POST', body: fd({ 'do': c, id: b.dataset.id }) }).then(gfDraw).catch(function (x) { b.disabled = false; err(x); }); };
		if (c === 'to' && b.dataset.p !== 'private') go(b.dataset.p); if (c === 'close') ask1('Cancel this request?', b.dataset.n + ' can no longer give by answering that text or with that link.', 'Cancel request', run); if (c === 'forget') ask1('Remove this card?', b.dataset.n + ' will need to type the card again to give.', 'Remove', run);
	}
	var acD = 7; function activity() { var e = subPage('Activity and reports', 'sms-ac'); e.onclick = function (v) { var b = v.target.closest('[data-g]'); if (!b) return; if (b.dataset.g === 'to') go(b.dataset.p); if (b.dataset.g === 'gifts') location.hash = 'gifts'; if (b.dataset.g === 'wait') { history.replaceState(null, '', location.pathname); setTab('home'); route(); } if (b.dataset.g === 'd') { acD = +b.dataset.n; acLoad(); } }; acLoad(); }
	function acLoad() { var n = acD; T.api('sms/activity?d=' + n).then(function (d) { if (n === acD) acDraw(d); }).catch(function (x) { var e = $('.sms-ac'); if (e) e.innerHTML = '<p>' + T.esc(x.message) + '</p>'; }); }
	function acDraw(d) {
		var e = $('.sms-ac'); if (!e) return; var E = T.esc, top = Math.max.apply(null, d.days.map(function (x) { return x[1] + x[2]; }).concat(1)), dy = function (s) { return new Date(s + 'T12:00').toLocaleDateString([], { month: 'short', day: 'numeric' }); }, hr = d.talk < 60 ? d.talk + ' min' : Math.floor(d.talk / 60) + ' hr ' + d.talk % 60 + ' min';
		e.innerHTML = '<div class="gv-p" role="group" aria-label="How many days">' + [[7, '7 days'], [30, '30 days'], [90, '90 days'], [365, 'Year']].map(function (x) { return '<button type="button" data-g="d" data-n="' + x[0] + '" aria-pressed="' + (d.d === x[0]) + '">' + x[1] + '</button>'; }).join('') + '</div>' +
			'<div class="gv-t">' + d.tiles.map(function (x) { return '<div><small>' + x[0] + '</small><b>' + x[1].toLocaleString() + '</b><small>before: ' + x[2].toLocaleString() + '</small></div>'; }).join('') + '</div>' +
			'<div class="sms-card"><div class="gv-b" role="img" aria-label="Calls and texts of each day">' + d.days.map(function (x) { return '<i' + (x[2] ? '' : ' class="z"') + ' style="--c:' + Math.round(x[1] / top * 100) + ';--t:' + Math.round(x[2] / top * 100) + '" title="' + dy(x[0]) + ': ' + many(x[1], 'call', 'calls') + ', ' + many(x[2], 'text', 'texts') + '"></i>'; }).join('') + '</div><div class="gv-k"><span>' + dy(d.days[0][0]) + '</span><span><b></b>Calls<b class="t"></b>Texts</span><span>Today</span></div></div>' +
			'<div class="sms-card" style="margin-top:14px">' + (d.wait ? '<button type="button" class="sms-op gv-r" data-g="wait"><span>Need a response<small>Texts, missed calls and voicemails</small></span><strong>' + many(d.wait, 'person', 'people') + '</strong></button>' : '') + (d.gifts ? '<button type="button" class="sms-op gv-r" data-g="gifts"><span>Donations<small>' + many(d.gifts[0], 'gift', 'gifts') + '</small></span><strong>' + E(d.gifts[1]) + '</strong></button>' : '') + '<div class="sms-op gv-r"><span>Time on the phone</span><strong>' + hr + '</strong></div>' + (d.rel ? '' : '<div class="sms-op gv-r"><span>People you were in touch with</span><strong>' + d.people.toLocaleString() + '</strong></div>') + '</div>' +
			(CM ? CM.stats(d) : '') + (d.team.length > 1 ? '<h3>Team activity</h3><div class="sms-card">' + d.team.map(function (x) { return '<div class="sms-op gv-r"><span dir="auto">' + E(x.name) + '<small>' + many(x.calls, 'call', 'calls') + (x.min ? ', ' + x.min + ' min' : '') + '</small></span><strong>' + many(x.texts, 'text', 'texts') + '</strong></div>'; }).join('') + '</div>' : '') +
			(d.top.length ? '<h3>Most contacted</h3><div class="sms-card">' + d.top.map(function (x) { return '<button type="button" class="sms-op gv-r" data-g="to" data-p="' + E(x.peer) + '"><span dir="auto">' + E(x.name) + '</span><strong>' + x.n + '</strong></button>'; }).join('') + '</div>' : '');
	}

	/* what costs money (Twilio's prices, December 2026): asked before it is turned on */
	var PAID = {
		rec: ['Turn on the Record button?', 'Recording costs about ¼¢ a minute, or 15¢ an hour. You pay only for calls you record.'],
		recall: ['Record every call?', 'Recording costs about ¼¢ a minute, or 15¢ an hour, for every call.'],
		back: ['Text back missed callers?', 'Each text costs about 1½¢. A long text counts as more than one.'],
		auto: ['Answer texts automatically?', 'Each answer costs about 1½¢. A long text counts as more than one.'],
		'class': ['Turn on the class line?', 'It costs about 1¢ a minute for each person who calls in, and for you. It costs nothing when no one calls.'],
		groups: ['Turn on group texts?', 'Each text costs about 1½¢ for every person. You see the price before every text.'],
		give: ['Turn on donations?', 'Each text costs about 1½¢. Stripe takes its usual fee from each donation. Nothing is charged on Shabbat or Yom Tov.'],
		asks: ['Turn on questions by text?', 'Each question costs about 1½¢, and each answer about 1¢.'],
		tmenu: ['Answer the word MENU?', 'The list counts as two or three texts, about 1½¢ each.'],
		callme: ['Answer CALL ME?', 'Each reply costs about 1½¢.'],
		minyan: ['Turn on the minyan request?', 'Each text costs about 1½¢ for every person, and each reply about 1¢.']
	};
	function cents(n) { return n * 1.5 < 100 ? Math.ceil(n * 1.5) + '¢' : '$' + (n * .015).toFixed(2); }
	function pay(ttl, txt, go1, yes, no) { // like the caller ID question
		var x = box(ttl, '<p>' + txt + '</p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">' + go1 + '</button></div>'), ok = false, w = new MutationObserver(function () { if (!x[0].isConnected) { w.disconnect(); if (!ok) no(); } }); w.observe(app, { childList: true });
		x[0].addEventListener('submit', function (e) { e.preventDefault(); ok = true; x[1](); yes(); }); x[0].querySelector('[data-d=x]').focus();
	}
	function recAsk(on) { return !on || store('cbs-recask') === 'go' ? rec(on) : new Promise(function (y, n) { pay('Record this call?', 'This costs about ¼¢ a minute, or 15¢ an hour.', 'Record', function () { rec(true).then(y, n); }, function () { n(new Error('')); }); }); }
	/* a number without a name: Save name, Look up, Caller ID; asked once, when its conversation is opened the first time */
	function whoBtns(x) { var u = x.peer.match(/^\+1(\d{3})(\d{3})(\d{4})$/), p = T.esc(x.peer); return '<button type="button" data-a="name" data-p="' + p + '"><i>' + ic('add') + '</i><span>Save name</span></button>' + (u ? '<a href="https://www.fastpeoplesearch.com/' + u[1] + '-' + u[2] + '-' + u[3] + '" target="_blank" rel="noopener noreferrer"><i>' + ic('search') + '</i><span>Look up</span></a>' + (x.asked ? '' : '<button type="button" data-a="cid" data-p="' + p + '"><i>' + ic('card') + '</i><span>Caller ID 1¢</span></button>') : ''); }
	function whoAsk(d) {
		if (C.staff || detail || d.name || d.maybe || (d.shared && d.shared.length) || !d.items.length || !/^\+1\d{10}$/.test(d.peer) || app.querySelector('.sms-dlg')) return; var l; try { l = JSON.parse(store('cbs-who')) || []; } catch (e) { l = []; } if (l.indexOf(d.peer) > -1) return; store('cbs-who', JSON.stringify(l.concat(d.peer).slice(-500)));
		var at = $('.sms-who b'), m = document.createElement('div'); if (!at) return; m.className = 'sms-tip'; m.setAttribute('role', 'group'); m.setAttribute('aria-label', d.num + ' is not in your contacts'); m.innerHTML = whoBtns(d); app.appendChild(m);
		var a = at.getBoundingClientRect(), w = app.getBoundingClientRect(), lf = Math.max(12, Math.min(a.left - w.left - 14, w.width - m.offsetWidth - 12)); m.style.left = lf + 'px'; m.style.top = a.bottom - w.top + 12 + 'px'; m.style.setProperty('--ax', Math.min(m.offsetWidth - 30, a.left - w.left - lf + Math.min(a.width / 2, 46)) + 'px');
		var off = function () { m.remove(); document.removeEventListener('pointerdown', out, true); document.removeEventListener('keydown', key1, true); window.removeEventListener('hashchange', off); window.removeEventListener('resize', off); }, out = function (e) { if (!m.contains(e.target)) off(); }, key1 = function (e) { if (e.key !== 'Tab' && !m.contains(e.target)) off(); };
		document.addEventListener('pointerdown', out, true); document.addEventListener('keydown', key1, true); window.addEventListener('hashchange', off); window.addEventListener('resize', off);
		m.addEventListener('click', function (e) { var b = e.target.closest('button, a'); if (!b) return; off(); if (b.dataset.a === 'name') nameDlg(d.peer); if (b.dataset.a === 'cid') cidDlg(d.peer); });
	}
	/* settings + notifications */
	function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { return null; } }
	function installed() { return ['standalone', 'minimal-ui', 'window-controls-overlay'].some(function (m) { return matchMedia('(display-mode: ' + m + ')').matches; }) || navigator.standalone === true; }
	function pushOk() { return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window; }
	function key(s) { var r = atob((s + '='.repeat((4 - s.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/')), a = new Uint8Array(r.length); for (var i = 0; i < r.length; i++) a[i] = r.charCodeAt(i); return a; }
	function sub() { return pushOk() ? navigator.serviceWorker.getRegistration('/').then(function (g) { return g ? g.pushManager.getSubscription() : null; }) : Promise.resolve(null); }
	function pushOn() {
		if (!pushOk()) return Promise.reject(new Error('This browser can’t show notifications. Install the app first.'));
		return Notification.requestPermission().then(function (x) {
			if (x !== 'granted') throw new Error('Notifications were not allowed. You can allow them in the settings of your browser or phone.');
			return navigator.serviceWorker.register('/sw.js', { scope: '/' });
		}).then(function () { return navigator.serviceWorker.ready; }).then(function (g) {
			return g.pushManager.getSubscription().then(function (s) { return s || T.api('push').then(function (i) { return g.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(i.key) }); }); });
		}).then(function (s) { return T.api('push/subscribe', { method: 'POST', body: fd({ sub: JSON.stringify(s), prefs: '{}', app: 'messages' }) }); }).then(function (d) { store('cbs-push', d.id); return d; });
	}
	function pushOff() { return sub().then(function (s) { return s && s.unsubscribe(); }).then(function () { return T.api('push/unsubscribe', { method: 'POST', body: fd({ id: store('cbs-push') || '' }) }); }).then(function () { store('cbs-push', null); }); }
	function ask() { // the small bar above the list
		var a0 = $('.sms-ask'), lc = +ln.notes || HM ? lastCall() : null, bn = paused() ? pauseBar() : lc ? (HM ? '<p>What was your call with ' + T.esc(label(known(lc.p))) + ' about?</p>' + HM.chips('data-p="' + T.esc(lc.p) + '"') : '<p>Add a note about your call with ' + T.esc(label(known(lc.p))) + '?</p>') + '<button type="button" data-a="lastn">Add note</button><button type="button" data-a="lastx">No</button>' : pauseBar();
		if (!a0) return;
		a0.classList.toggle('all', !!bn); a0.classList.toggle('pz', bn.indexOf('sms-pz') > 0); if (bn) { if (a0.dataset.h !== bn) { a0.dataset.h = bn; a0.innerHTML = bn; } a0.hidden = false; return; } if (a0.dataset.h) { a0.dataset.h = ''; a0.innerHTML = ''; }
		var a = $('.sms-ask'), show = !C.book && phone() && Date.now() - (+store('cbs-book') || 0) > 30 * 864e5;
		a.hidden = !show; if (show) a.innerHTML = '<p>Show names from your phone’s contacts?</p><button type="button" data-a="book">Add contacts</button><button type="button" data-a="nobook">Not now</button>';
	}
	/* first a screen that says why, then the browser's own question. Not now: again in a week, three times at most; the switch stays in Settings */
	function askPush() {
		if (window.CBTOUR_ON) { setTimeout(askPush, 1500); return; } // after the tour (tour.js)
		if (!pushOk() || Notification.permission !== 'default' || store('cbs-push') || +store('cbs-askn') >= 3 || Date.now() - (+store('cbs-ask') || 0) < 7 * 864e5 || $1('.sms-np')) return;
		var t = $('.sms-in textarea'); if (document.visibilityState !== 'visible' || live || lv || $1('.sms-dlg, .sms-pop') || /^(call\/|settings|new)/.test(open || '') || (t && t.value.trim())) { setTimeout(askPush, 30000); return; } // busy: a little later
		var no = true, d = document.createElement('div'); d.className = 'sms-dlg sms-np'; d.innerHTML = '<form role="dialog" aria-modal="true" aria-labelledby="sms-nph"><span class="np-i">' + ic('bell') + '</span><h2 id="sms-nph">Know the moment someone texts or calls</h2><p>Chabad Line sends you a notification for texts, voicemails and calls, so you can answer right away, even when the app is closed.</p><p>Next, your browser asks. Press <b>Allow</b>.</p><button type="submit" class="np-y">Continue</button><button type="button" class="np-n">Not now</button></form>'; app.appendChild(d);
		var y = d.querySelector('.np-y'), cw = null, key2 = function (e) { if (e.key === 'Escape') shut(); }, shut = function () { if (!d.isConnected) return; d.remove(); document.removeEventListener('keydown', key2); if (cw) { cw.destroy(); cw = null; } if (no) { store('cbs-ask', Date.now()); store('cbs-askn', (+store('cbs-askn') || 0) + 1); } };
		cw = CH.watch(function () { cw = null; shut(); }); document.addEventListener('keydown', key2); d.querySelector('.np-n').onclick = shut; y.focus();
		d.firstChild.addEventListener('submit', function (e) { e.preventDefault(); if (y.disabled) return; y.disabled = true; pushOn().then(function () { no = false; shut(); T.toast('Notifications are on.'); }).catch(function (x) { shut(); T.toast(x.message); }); });
	}
	/* recording the call that is going on: a bar over every page (a call inside the app has its own button) */
	var lv = null, recBusy = false;
	function recBar() {
		var e = $('.sms-rec'), l = live ? null : lv; if (!l || (!l.rec && !+ln.rec)) { if (e) e.remove(); return; }
		if (!e) { e = document.createElement('div'); e.className = 'sms-rec'; e.setAttribute('role', 'status'); root.appendChild(e); }
		var h = '<span>' + (l.rec ? '<i></i>' : '') + '<b dir="auto">' + T.esc(l.name) + '</b><small>' + (l.rec ? 'Recording' : 'On a call') + '</small></span><button type="button" data-a="rec"' + (recBusy ? ' disabled' : '') + '>' + (l.rec ? 'Stop' : 'Record') + '</button>'; if (e.dataset.h !== h) { e.dataset.h = h; e.innerHTML = h; }
	}
	function rec(on) { // gives back whether it is recording now
		if (recBusy) return Promise.reject(new Error('One moment…')); recBusy = true; recBar();
		return T.api('sms/record', { method: 'POST', body: fd({ 'do': on ? 'start' : 'stop' }) }).then(function (d) { recBusy = false; lv = d.live; recBar(); var y = !!(lv && lv.rec); T.toast(!y ? 'Recording stopped. It will be in the conversation after the call.' : lv.state && !+ln.rectell ? 'Recording. This looks like a ' + lv.state + ' number, where everyone has to agree. Please tell them.' : 'Recording.'); return y; }, function (e) { recBusy = false; recBar(); throw e; });
	}
	function recs(x) { // the recordings of one call
		if (x.dir !== 'cal' && x.dir !== 'cin' || x.status === 'voicemail') return ''; var over = x.status !== 'calling' && x.status !== 'answered', h = '';
		(x.media || []).forEach(function (m, i) { if (m.type !== 'call') return; if (m.sec) h += '<div class="sms-rl"><span>Recording' + (+ln.ai && !m.ai && new Date(x.at) > Date.now() - 1728e5 ? '. Notes are being written…' : '') + '</span><button type="button" data-a="recdel" data-id="' + x.id + '" data-n="' + i + '">Delete</button></div>' + player({ id: x.id + 'r' + i, sec: m.sec }, 'Recording'); else if (over && !h) h = '<div class="sms-rl"><span>The recording is being saved…</span></div>'; }); return h;
	}
	function recDel(id, n) { var x = box('Delete this recording?', '<p>It can’t be brought back.</p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Delete</button></div>'), s = x[0].querySelector('[type=submit]'); x[0].addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; vmStop(); T.api('sms/record', { method: 'POST', body: fd({ 'do': 'del', id: id, n: n }) }).then(function () { x[1](); vp = null; Object.keys(pic).forEach(function (k) { if (k.indexOf('b' + id + 'r') === 0) delete pic[k]; }); T.toast('Recording deleted.'); loadCalls(); if (open && !page(open)) thread(open, true); }).catch(function (y) { s.disabled = false; err(y); }); }); }
	/* the phone line's own switches (the same on every device): office hours, text back, ' + C.crm + ', blocked numbers */
	var ln = C.line || {};
	function lineLoad() { return T.api('sms/line').then(function (d) { ln = d; if (open === 'settings') settings(); }).catch(function (e) { if (open === 'settings') err(e); }); }
	function lineSave(k, v, still) { return T.api('sms/line', { method: 'POST', body: fd({ k: k, v: v }) }).then(function (d) { ln = d; if (open !== 'settings') return; if (still) { var s = $('.sms-now'); if (s) s.textContent = lineNow(); } else settings(); }).catch(function (e) { err(e); if (open === 'settings') settings(); }); }
	function lineNow() { return ln.now === 'quiet' ? 'It is Shabbat or Yom Tov now, so nothing rings.' : ln.now === 'paused' ? 'Paused until ' + till(ln.pause) + '. Callers hear it ring, and then your voicemail greeting.' : ln.now === 'shut' ? 'Closed now. Calls go to voicemail.' : 'Open now. Calls ring your phone.'; }
	function block(p, on) {
		return T.api('sms/block', { method: 'POST', body: fd({ peer: p, on: on ? 1 : 0 }) }).then(function (d) { ln = d; load(true); if (open === 'settings') settings(); else if (open === p) again(p); T.toast(on ? 'Number blocked.' : 'Number unblocked.', on ? 'Undo' : null, on ? function () { block(p, false); } : null); }).catch(err);
	}
	/* pause, notes, reminders, texts for later */
	function till(ts) { var d = new Date(ts * 1000); return (d.toDateString() === new Date().toDateString() ? '' : d.toLocaleDateString([], { weekday: 'long' }) + ', ') + hm(d); }
	function pauseBar() { // on every tab while something is paused: what, until when, and a way to end it
		var l = (ln.pauses || []).filter(function (x) { return x.on && x.ref && x.to * 1000 > Date.now(); }), all = paused(); if (!all && !l.length) return '';
		var t = all ? 'Calls are paused' : l.length === 1 ? T.esc(l[0].name) + ' is paused' : l.length + ' numbers are paused', s = all || l.length === 1 ? 'Until ' + till(all ? ln.pause : l[0].to) : l.map(function (x) { return T.esc(x.name) + ' until ' + till(x.to); }).join(', ');
		var in1 = '<i><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg></i><span dir="auto"><b>' + t + '</b><small>' + s + '</small></span>';
		return C.staff ? '<div class="sms-pz">' + in1 + '</div>' : '<button type="button" class="sms-pz" data-a="pauses">' + in1 + '</button>' + (all || l.length === 1 ? '<button type="button" class="sms-rs" data-a="resume"' + (all ? '' : ' data-id="' + l[0].id + '"') + '>Resume</button>' : '');
	}
	function resume1(id) { return T.api('sms/pause', { method: 'POST', body: fd({ 'do': 'resume', id: id }) }).then(function (d) { ln = d; ask(); if (open === 'settings') settings(); if (MN) MN.load(true); T.toast('Calls ring again.'); }).catch(err); }
	function paused() { return ln.pause * 1000 > Date.now(); }
	function when(at) { var d = new Date(at), n = new Date(), day = function (x) { return new Date(x.getFullYear(), x.getMonth(), x.getDate()); }, k = Math.round((day(d) - day(n)) / 864e5), t1 = d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); return (d < n ? 'soon' : k === 0 ? 'today at ' + t1 : k === 1 ? 'tomorrow at ' + t1 : d.toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' }) + ' at ' + t1); }
	function pause(f) { return T.api('sms/pause', { method: 'POST', body: fd({ 'for': f }) }).then(function (d) { ln = d; ask(); if (open === 'settings') settings(); if (MN) MN.load(true); T.toast(paused() ? 'Calls paused until ' + till(ln.pause) + '.' : 'Calls ring again.'); }).catch(err); }
	function lastCall() { try { var x = JSON.parse(store('cbs-last')), g = Date.now() - x.at; return x && x.p && g > 2e4 && g < 72e5 ? x : null; } catch (e) { return null; } }
	function todo(o, ok) { return T.api('sms/todo', { method: 'POST', body: fd(o) }).then(function (d) { T.toast(typeof ok === 'function' ? ok(d) : ok); if (o.peer && open === o.peer) thread(o.peer, true); return d; }); }
	function unTodo(id) { todo({ del: id }, 'Removed.').then(function () { if (open === 'settings') lineLoad(); else if (open && !page(open)) thread(open, true); }).catch(function (e) { err(e); if (open === 'settings') lineLoad(); }); }
	function box(name, html) { // a dialog with a form; gives back [form, close]
		var d = document.createElement('div'); d.className = 'sms-dlg'; d.innerHTML = '<form role="dialog" aria-modal="true" aria-label="' + name + '"><h2>' + name + '</h2>' + html + '</form>'; app.appendChild(d);
		var c = function () { d.remove(); document.removeEventListener('keydown', k); if (cw) { cw.destroy(); cw = null; } }, k = function (e) { if (e.key === 'Escape') c(); }, cw = CH.watch(function () { cw = null; c(); }); document.addEventListener('keydown', k); d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-d=x]')) c(); });
		return [d.firstChild, c];
	}
	var BAD = '<p class="sms-bad" role="alert" hidden></p>';
	function pciDlg() { // cards on the keypad do nothing until PCI Mode is on in Twilio: said before the switch goes on
		var x = box('First turn on PCI Mode', '<p>Cards on the keypad will not work until you do this in Twilio:</p><ol class="gv-s"><li><a href="https://console.twilio.com/us1/develop/voice/settings/general" target="_blank" rel="noopener">Open Twilio’s voice settings</a> and turn on PCI Mode. <b>It can’t be turned off again.</b></li><li>Install the Stripe Pay Connector and give it a name.</li><li>Write the same name here.</li></ol><label>Name of the connector<input type="text" maxlength="64" autocapitalize="off" autocomplete="off" spellcheck="false" placeholder="Stripe_Connector"></label><p class="sms-hint">Twilio charges 15¢ for each card payment, and Stripe takes its usual fee. Until this is done, callers can still get a link by text.</p>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Not now</button><button type="submit" class="done">I did this, turn on</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), t = f.querySelector('input'), s = f.querySelector('[type=submit]'), put = function (k, v) { return T.api('sms/line', { method: 'POST', body: fd({ k: k, v: v }) }).then(function (d) { ln = d; }); }; t.value = ln.givecon || '';
		f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; b.hidden = true; if (!t.value.trim()) { b.textContent = 'Please write the name of the connector.'; b.hidden = false; t.focus(); return; } s.disabled = true; put('givecon', t.value.trim()).then(function () { return put('givephone', 1); }).then(function () { x[1](); settings(); T.toast('Cards by phone are on.'); }).catch(function (y) { b.textContent = y.message; b.hidden = false; s.disabled = false; }); });
	}
	function noteDlg(p) {
		var x = box('Add note', '<p>' + T.esc(label(known(p))) + '</p><label>Note<textarea rows="4" maxlength="2000" dir="auto"></textarea></label><p class="sms-hint">To say it instead, tap the microphone on your keyboard. The person never sees it.</p>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), t = f.querySelector('textarea'), s = f.querySelector('[type=submit]'); t.focus();
		f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; todo({ kind: 'note', peer: p, body: t.value }, function (d) { return d.civi ? 'Note saved, also in ' + C.crm + '.' : 'Note saved.'; }).then(x[1]).catch(function (y) { b.textContent = y.message; b.hidden = false; s.disabled = false; }); });
	}
	function timeDlg(kind, p) { // when to be reminded to call
		T.api('sms/times').then(function (l) {
			var z = function (n) { return (n < 10 ? '0' : '') + n; }, d0 = new Date(Date.now() + 36e5), v0 = d0.getFullYear() + '-' + z(d0.getMonth() + 1) + '-' + z(d0.getDate()) + 'T' + z(d0.getHours()) + ':00';
			var x = box('Remind me to call', '<p>' + T.esc(label(known(p))) + '</p>' +
				'<div class="sms-tm">' + l.map(function (y) { return '<button type="button" data-t="' + y.t + '"><span>' + T.esc(y.l) + '</span><small>' + T.esc(y.s) + '</small></button>'; }).join('') + '</div><label>Another time<input type="datetime-local" value="' + v0 + '"></label>' + BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Remind me</button></div>');
			var f = x[0], b = f.querySelector('.sms-bad'), busy = false;
			var go1 = function (at) { if (busy || !at) return; busy = true; todo({ kind: kind, peer: p, at: at, body: '' }, 'You will be reminded ' + CH.whenIn(at * 1000) + '.').then(function () { x[1](); }).catch(function (y) { busy = false; b.textContent = y.message; b.hidden = false; }); };
			f.addEventListener('click', function (e) { var q = e.target.closest('[data-t]'); if (q) go1(+q.dataset.t); });
			f.addEventListener('submit', function (e) { e.preventDefault(); go1(Math.round(new Date(f.querySelector('input').value).getTime() / 1000)); });
		}).catch(err);
	}
	/* questions by text */
	function askNew() { // ready-made ones that are not there yet, or empty
		var have = (ln.askl || []).map(function (x) { return x.name; }), l = (ln.askready || []).filter(function (x) { return have.indexOf(x.name) < 0; });
		var x = box('Add questions', '<div class="sms-card in qs-l">' + l.map(function (y, i) { return '<button type="button" class="sms-op" data-i="' + i + '"><span>' + T.esc(y.name) + '<small>' + many(y.qs.length, 'question', 'questions') + '</small></span></button>'; }).join('') + '<button type="button" class="sms-op" data-i="-1"><span>Write my own</span></button></div><div class="row"><button type="button" class="done" data-d="x">Cancel</button></div>');
		x[0].addEventListener('click', function (e) { var b = e.target.closest('[data-i]'); if (!b) return; x[1](); askDlg(l[+b.dataset.i] || { name: '', words: '', kind: 'other', qs: [], end: 'Thank you! We have your answers and will contact you.' }); });
	}
	function askDlg(s) {
		if (!s) return; var K1 = ln.askkinds || {}, x = box(s.id ? 'Questions' : 'New questions', '<label class="qs-on"><span>Turned on</span><input type="checkbox" role="switch" name="on"' + (s.on ? ' checked' : '') + '></label><label>Name<input type="text" name="name" maxlength="40" value="' + T.esc(s.name) + '"></label><label>When they text<input type="text" name="words" maxlength="150" autocapitalize="off" value="' + T.esc(s.words) + '"></label><p class="sms-hint">With commas between the words.</p><label>Goes to Follow-ups as<select name="kind">' + Object.keys(K1).map(function (k) { return '<option value="' + k + '"' + (k === s.kind ? ' selected' : '') + '>' + T.esc(K1[k]) + '</option>'; }).join('') + '</select></label><label>Questions, each on its own line<textarea name="qs" rows="7" dir="auto">' + T.esc(s.qs.join('\n')) + '</textarea></label><p class="sms-hint">8 at most. They can text BACK to change an answer, or EXIT to leave.</p><label>At the end<textarea name="end" rows="3" maxlength="300" dir="auto">' + T.esc(s.end) + '</textarea></label>' + BAD + '<div class="row">' + (s.id ? '<button type="button" class="done qs-del">Delete</button>' : '') + '<button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>'), f = x[0], b = f.querySelector('.sms-bad'), g = f.querySelector('[type=submit]');
		var put = function (o, say) { g.disabled = true; b.hidden = true; return T.api('sms/asks', { method: 'POST', body: fd(o) }).then(function (d) { ln = d; x[1](); settings(); T.toast(say); }).catch(function (y) { b.textContent = y.message; b.hidden = false; g.disabled = false; f.scrollTop = f.scrollHeight; }); };
		f.addEventListener('submit', function (e) { e.preventDefault(); if (g.disabled) return; var v = function (n) { return f.elements[n].value; }; put({ 'do': 'save', id: s.id || '', on: f.elements.on.checked ? 1 : 0, name: v('name'), words: v('words'), kind: v('kind'), qs: v('qs'), end: v('end') }, 'Saved.'); });
		var del = f.querySelector('.qs-del'); if (del) del.onclick = function () { ask1('Delete “' + T.esc(s.name) + '”?', 'People who text this word will no longer get these questions.', 'Delete', function () { put({ 'do': 'del', id: s.id }, 'Deleted.'); }); };
	}
	/* minyan call */
	var mn = null, mdraft = null;
	function minyan(quiet) {
		if (!quiet) { cur = null; seq++; $('.sms-main').innerHTML = '<header class="sms-bar"><button type="button" class="sms-ib" data-a="back" aria-label="Back">' + ic('back') + '</button><div class="sms-who"><span><b>Minyan request</b></span></div></header><div class="sms-info sms-set sms-mn"><p>Loading…</p></div>'; mdraft = null; }
		return T.api('sms/minyan').then(function (d) { if (open === 'minyan') { mn = d; mnDraw(); } }).catch(function (e) { if (!quiet) err(e); });
	}
	function mnDraw() {
		var e = $('.sms-mn'), d = mn; if (!e) return; var k = JSON.stringify(d); if (e.dataset.k === k) return; var y = e.scrollTop, n = d.list.filter(function (x) { return x.on && !x.stop; }).length, foc = document.activeElement, id = foc && e.contains(foc) ? foc.id : ''; if (id && id !== 'mn-need') { return; } e.dataset.k = k;
		var say = { yes: 'Yes', no: 'No', wait: 'No answer yet' };
		e.innerHTML = (d.call ? '<h3>Now</h3><div class="sms-card"><div class="sms-mnc"><b>' + d.yes + ' of ' + d.call.need + '</b><span>' + (d.yes >= d.call.need ? 'You have your minyan!' : 'said yes so far') + '</span></div><button type="button" class="sms-op" data-m="tell"><span>Tell everyone we have a minyan<small>Goes to everyone who didn’t say no</small></span></button><button type="button" class="sms-op" data-m="close"><span>Finish this request</span></button></div>' : '') +
			'<h3>' + (d.call ? 'Ask again' : 'Ask for a minyan') + '</h3><div class="sms-card"><div class="sms-op sms-tx"><label>Message<textarea id="mn-t" rows="4" maxlength="400" dir="auto">' + T.esc(mdraft == null ? d.text : mdraft) + '</textarea></label><label class="mnn">How many are missing?<input id="mn-need" type="number" inputmode="numeric" min="1" max="20" value="' + (d.call ? d.call.need : d.need) + '"></label><button type="button" class="big" data-m="ask"' + (n && d.ready ? '' : ' disabled') + '>' + (n ? 'Text ' + n + (n === 1 ? ' person' : ' people') : 'No one on the list yet') + '</button></div></div>' + (d.ready ? '' : '<p class="nt">Waiting for the phone companies to approve texting from this number.</p>') +
			'<h3>The list</h3><div class="sms-card">' + d.list.map(function (x) { return '<div class="sms-op sms-bk1"><span>' + T.esc(x.name || x.num) + '<small>' + (x.stop ? 'Replied STOP, gets no texts' : x.said ? say[x.said] : x.name ? T.esc(x.num) : 'On the list') + '</small></span>' + (x.on ? '<button type="button" data-m="remove" data-p="' + T.esc(x.peer) + '">Remove</button>' : '') + '</div>'; }).join('') +
			'<div class="sms-op sms-tx"><label>Add a phone number<input id="mn-add" type="tel" autocomplete="off" placeholder="716-555-0100"></label><button type="button" data-m="add">Add</button></div></div><p class="nt">People join by texting ' + T.esc(d.word) + ' to ' + C.num + '. Only add someone who agreed to get these texts.</p>'; e.scrollTop = y;
		e.oninput = function (v) { if (v.target.id === 'mn-t') mdraft = v.target.value; };
		e.onclick = function (v) {
			var b = v.target.closest('[data-m]'); if (!b || b.disabled) return; var m = b.dataset.m, o = { 'do': m, peer: b.dataset.p || '' }; if (m === 'add') o.peer = $('#mn-add').value; if (m === 'ask') { o.body = $('#mn-t').value; o.need = $('#mn-need').value; } if (m === 'tell') o.body = 'We have our minyan, thank you!';
			var go1 = function () { b.disabled = true; b.blur(); T.api('sms/minyan', { method: 'POST', body: fd(o) }).then(function (r) { mn = r; e.dataset.k = ''; if (document.activeElement) document.activeElement.blur(); mnDraw(); if (r.of) T.toast('Sent to ' + r.sent + ' of ' + r.of + '.'); }).catch(function (x) { b.disabled = false; err(x); }); };
			if (m !== 'ask' && m !== 'tell') return go1();
			var x = box(m === 'ask' ? 'Send to ' + n + (n === 1 ? ' person?' : ' people?') : 'Tell everyone?', '<p dir="auto">' + T.esc(o.body) + '</p><p>This costs about ' + cents(m === 'ask' ? n : d.list.filter(function (q) { return q.said !== 'no' && !q.stop; }).length) + '.</p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Send</button></div>'); x[0].addEventListener('submit', function (q) { q.preventDefault(); x[1](); go1(); });
		};
	}
	function lineHtml(sw, bt, row) {
		var o = ln, D = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], L = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
		var who = function (v, t, s) { return row('label class="sms-op"', t, s, '<input type="radio" name="who" value="' + v + '"' + (o.who === v ? ' checked' : '') + '>'); };
		var tm = function (k, l) { return '<label>' + l + '<input type="time" data-l="' + k + '" value="' + o[k] + '"></label>'; }, ta = function (k, l, note) { return '<div class="sms-op sms-tx"><label>' + l + '<textarea rows="3" maxlength="300" data-t="' + k + '">' + T.esc(o[k]) + '</textarea></label><small>' + note + '</small><button type="button" data-d="save" data-k="' + k + '">Save</button></div>'; };
		var gv = function (v, t, s) { return row('label class="sms-op"', t, s, '<input type="radio" name="giveto" value="' + v + '"' + ((o.givein || o.giveto) === v ? ' checked' : '') + '>'); }, ti = function (k, l, ph, note) { return '<div class="sms-op sms-tx"><label>' + l + '<input type="text" maxlength="200" autocapitalize="off" spellcheck="false" data-t="' + k + '" placeholder="' + ph + '" value="' + T.esc(o[k] || '') + '"></label><small>' + note + '</small><button type="button" data-d="save" data-k="' + k + '">Save</button></div>'; };
		return '<h3>Pause calls</h3><div class="sms-card">' + (paused() ? row('div class="sms-op sms-bk1"', 'Paused until ' + till(o.pause), 'Callers hear it ring, and then your voicemail greeting.', '<button type="button" data-d="resume">Resume</button>') : '') + bt('pause', 'Pause calls', 'Every call or one number: now, later or every week. Calls start ringing again by themselves.') + sw('urgent', +o.urgent, 'Urgent calls always ring', (o.urg && o.urg.length ? 'Callers who press ' + T.esc(o.urg.join(' or ')) + '. Also outside your phone hours, never on Shabbat or Yom Tov.' : 'No number in your Call Flow is marked Urgent. Open one there and turn on Urgent.')) + '</div>' +
			'<h3>Phone hours</h3><div class="sms-card">' + sw('hours', +o.hours, 'Phone hours', 'Outside these hours, calls go to voicemail and your phone doesn’t ring.') + (+o.hours ?
			'<div class="sms-op sms-hr"><label>Open<input type="time" data-l="from" value="' + o.from + '"></label><label>Close<input type="time" data-l="to" value="' + o.to + '"></label></div><div class="sms-op sms-dy" role="group" aria-label="Open days">' + D.map(function (x, i) { return '<button type="button" data-day="' + i + '" aria-label="' + L[i] + '" aria-pressed="' + (o.days.indexOf(i) > -1) + '">' + x + '</button>'; }).join('') + '</div>' +
			'' : '') + '</div><p class="nt"><span class="sms-now">' + lineNow() + '</span> On Shabbat and Yom Tov nothing ever rings.</p>' +
			'<h3>Missed calls</h3><div class="sms-card">' + sw('back', +o.back, 'Text back missed callers', 'If they left no voicemail. Once a day at most, 8 AM to 9 PM, never on Shabbat or Yom Tov.') + (+o.back ?
			who('texted', 'Only people who have texted us', 'Covered by your texting registration.') + who('all', 'Every missed caller', 'Not in your texting registration yet. Phone companies could block the texts.') +
			ta('text', 'Message', '“Reply STOP to opt out.” is added by itself.') : '') + '</div>' + (+o.back && !o.ready ? '<p class="nt">Waiting for the phone companies to approve texting. It starts after your first text is delivered.</p>' : '') +
			'<h3>Call recording</h3><div class="sms-card">' + sw('rec', +o.rec, 'Record button', 'For calls through ' + C.num + '. Recordings are kept on your own server.') + (+o.rec ? sw('recask', store('cbs-recask') !== 'go', 'Confirm before recording', 'Shows the price first: about ¼¢ a minute. When this is off, Record starts right away.') : '') + sw('recall', +o.recall, 'Record every call', 'Starts by itself when a call connects. About ¼¢ a minute.') + sw('rectell', +o.rectell, 'Tell the other person', 'Says “This call may be recorded” before you’re connected.') + sw('ai', +o.ai, 'Call notes', 'After a recorded call: a short summary and a to-do list, in the conversation' + (+o.civi ? ' and in ' + C.crm : '') + '. Written on your own server, so it costs nothing and no other company hears it.') + '</div><p class="nt">In some states, like New York, only you have to agree. In others, like Pennsylvania, Florida and California, everyone does. The app reminds you when you tap Record on a number from there.</p>' +
			'<h3>Call lists</h3><div class="sms-card">' + sw('lists', +o.lists, 'Call lists', 'Donors, members or a list of your own: one person after another, with their last gift.') + (+o.lists ? bt('lists', 'Open call lists') : '') + '</div><h3>Thank-yous</h3><div class="sms-card">' + sw('givemonthly', +o.givemonthly, 'Monthly donors: every month', 'Thank them for every payment, not only the first.') + '</div>' +
			'<h3>Group texts</h3><div class="sms-card">' + sw('groups', +o.groups, 'Group texts', 'Text a whole group at once, with first names, and see who answered. About 1½¢ for each person.') + (+o.groups ? bt('groups', 'Open group texts') : '') + '</div>' +
			'<h3>Class line</h3><div class="sms-card">' + sw('class', +o['class'], 'Class line', (ckey() || !+o['class'] ? 'People call ' + C.num + (ckey() ? ' and press ' + ckey() : '') + ' to hear a live class, or a recorded one.' : 'No number in your Call Flow opens the class line, so callers cannot reach it. Open a number there and choose “Open the class line”.') + ' About 1¢ a minute for each person.') + (+o['class'] ? bt('class', 'Open the class line') + sw('classrec', +o.classrec, 'Record live classes', 'People are told, and can hear the class later by phone. About ¼¢ a minute.') + sw('classmute', +o.classmute, 'Listeners start muted', 'They press star to raise a hand, and you unmute them.') + ta('classnext', 'When is the next class?', 'Callers hear this when no class is on. For example: Tuesday at 8 PM. It can stay empty.') : '') + '</div>' +
			'<h3>Team</h3><div class="sms-card">' + sw('team', +o.teamon, 'Shared inbox', 'Team members sign in with their own password, answer texts and call from ' + C.num + '.') + (+o.teamon ? o.team.map(function (x) { return row('button type="button" class="sms-op" data-d="mate" data-id="' + x.id + '"', T.esc(x.name), (x.all ? 'Sees every conversation' : 'Sees only what you assign to them') + (x.last ? '. Signed in ' + new Date(x.last * 1000).toLocaleDateString([], { month: 'short', day: 'numeric' }) : '. Not signed in yet')); }).join('') + bt('mateadd', 'Add a team member') : '') + '</div><p class="nt">Team members never see your notes, reminders, recordings, call notes or Settings.</p>' +
			'<h3>Blocking</h3><div class="sms-card">' + sw('block', +o.block, 'Block numbers', 'Blocked callers hear a busy signal. Their texts stay hidden.') + (+o.block ? bt('blockadd', 'Block a number') : '') + sw('hidden', +o.hidden, 'Block private numbers', 'Callers whose number is private hear a busy signal.') + '</div>' +
			'<h3>Blocked people' + (o.list.length ? ' (' + o.list.length + ')' : '') + '</h3><div class="sms-card">' + (o.list.length ? o.list.map(function (x) { return row('div class="sms-op sms-bk1"', T.esc(x.name || x.num), x.name ? T.esc(x.num) : '', '<button type="button" data-d="unblock" data-p="' + T.esc(x.peer) + '">Unblock</button>'); }).join('') : '<p>No one is blocked. To block someone, open their conversation, tap ⋮ and choose Block.</p>') + '</div>' +
			'<h3>Incoming calls</h3><div class="sms-card">' + sw('callstart', +o.callstart, 'Tell me when a call begins', 'Touch the notification to see where they are in the menu. Never on Shabbat or Yom Tov.') + sw('callend', +o.callend, 'After a call, ask what it was about', 'A page for the subject, a note and what is next.') + (+o.livehas ? sw('livevm', +o.livevm, 'Show voicemails as they are left', 'Read their words while they speak, and pick up if you want. About ½¢ a minute.') : '') + '</div><h3>People</h3><div class="sms-card">' + sw('brief', +o.brief, 'More about who is calling', 'The call notification also shows your last call or text, a birthday or a yahrzeit.') + sw('week', +o.week, 'Birthdays and yahrzeits', 'This week’s list, on top of Contacts. From ' + C.crm + '.') + '</div><h3>Daily and holiday summaries</h3><div class="sms-card">' + sw('today', +o.today, 'Morning reminder to call', 'A notification on days when someone has a birthday or yahrzeit.') + (+o.today ? '<div class="sms-op sms-hr">' + tm('todayat', 'Time') + '</div>' : '') + sw('digest', +o.digest, 'Summary after Shabbat and Yom Tov', 'One notification with everyone who called or texted.') + '</div>' +
			'<h3>Weekly email</h3><div class="sms-card">' + sw('report', +o.report, 'Weekly email', 'Every Monday: calls, texts, who is waiting for an answer, and the cost.') + (+o.report ? ta('reportto', 'Send it to', 'One email address.') + bt('report', 'Send the last 7 days now') : '') + '</div>' +
			'<h3>Notes and ' + C.crm + '</h3><div class="sms-card">' + sw('notes', +o.notes, 'Notes', 'Add a note about a person. The app offers it after your calls.') + sw('civi', +o.civi, 'Save in ' + C.crm, 'Calls, texts, voicemails and notes, on the person’s record, when their number is there.') + ti('subjects', 'Subjects to choose after a call', 'Happy Birthday, Check In', 'With commas between them. “Other” is always there.') + '</div>' +
			'<h3>Reminders</h3><div class="sms-card">' + sw('remind', +o.remind, 'Reminders to call back', 'A notification at the time you chose. It stays on Home until it is done.') + waitRows(row, 'rem') + '</div><h3>Texts for later</h3><div class="sms-card">' + sw('later', +o.later, 'Send texts later', 'Write your message, touch the plane with the clock next to it and choose a time.') + (+o.remind || +o.later ? '<div class="sms-op sms-hr">' + tm('morning', 'Morning means') + tm('evening', 'Evening means') + '</div>' : '') + waitRows(row, 'que') + '</div><p class="nt">Nothing is sent on Shabbat or Yom Tov.</p><h3>One-time codes</h3>' + '<div class="sms-card">' + sw('otp', +o.otp, 'Delete one-time codes after 24 hours', 'Sign-in codes go to Trash. Never from a saved contact.') + '</div>' +
			(CM ? CM.setHtml(sw) : '') + (HM ? HM.setHtml(sw) : '') + '<h3>Automatic answers</h3><div class="sms-card">' + sw('auto', +o.auto, 'Answer texts automatically', 'When someone texts one of your words, they get your answer right away.') + (+o.auto ? '<div class="sms-as">' + o.answers.map(ansRow).join('') + '</div><div class="sms-op sms-tx"><small>Separate words with commas. {times} becomes this week’s candle lighting times, {address} your address and {first} their first name.</small><button type="button" data-d="ansadd">Add</button><button type="button" data-d="anssave">Save</button></div>' : '') + '</div>' +
			'<h3>Questions by text</h3><div class="sms-card">' + sw('asks', +o.asks, 'Questions by text', 'Someone texts a word, like MEZUZAH, and gets a few questions. The answers go to Follow-ups.') + (+o.asks ? (o.askl || []).map(function (x) { return bt('qsed" data-id="' + x.id, T.esc(x.name), (x.on ? 'On' : 'Off') + ' · ' + T.esc(x.words.toUpperCase()) + ' · ' + many(x.qs.length, 'question', 'questions')); }).join('') + bt('qsadd', 'Add questions', 'Choose ready-made ones or write your own.') : '') + '</div>' +
			'<h3>Text menu</h3><div class="sms-card">' + sw('tmenu', +o.tmenu, 'Answer the word MENU', 'They get a numbered list of your questions and automatic answers, and text a number.') + sw('callme', +o.callme, 'Answer CALL ME', 'They get a short reply, and the request goes to Follow-ups.') + '</div>' + ((+o.asks || +o.tmenu || +o.callme) && !o.ready ? '<p class="nt">These texts start after the phone companies approve texting.</p>' : '<p class="nt">Nothing is sent on Shabbat or Yom Tov. Answers that come in wait, and the questions go on afterward.</p>') +
			'<h3>Saved replies</h3><div class="sms-card"><div class="sms-rs">' + (o.replies || []).map(repRow).join('') + '</div><div class="sms-op sms-tx"><small>To use one, tap + in a conversation. You can still change it before you send. These words fill themselves in: {first} name, {times} candle lighting, {address}, {class}, {parsha}, {today}, {give} a link to donate.</small><button type="button" data-d="repadd">Add</button><button type="button" data-d="repsave">Save</button></div>' + ti('address', 'Your address', '1 Main Street, City', 'For {address} in replies and answers.') + '</div>' +
			'<h3>Donations</h3><div class="sms-card">' + (+o.givekey || +o.give ? sw('give', +o.give, 'Donations by text', 'People text GIVE and get a link. When you ask someone, they answer with an amount, and their saved card is charged.') : '<p>Donations need Stripe. ' + (C.setup ? 'Connect it in Setup.' : 'It is not connected yet.') + '</p>') + (+o.give ? bt('gifts', 'Open donations') + ta('giveask', 'What you say when you ask', '{first} becomes the person’s first name. How to give is added by itself: their saved card, or a link.') + '</div><div class="sms-card" style="margin-top:14px" role="radiogroup" aria-label="Where gifts are saved">' + (+o.givewp ? gv('givewp', 'Save gifts in GiveWP', 'The donor gets your usual receipt by email.') : '') + gv('civi', 'Save gifts in ' + C.crm, 'As a contribution of that person. Stripe emails the receipt.') + gv('none', 'Only in Chabad Line') + ti('giveurl', 'Page for monthly giving', 'https://', 'Shown under the form. It can stay empty.') : '') + '</div><p class="nt">Nothing is charged on Shabbat or Yom Tov. Saved cards are kept by Stripe, and their numbers never come here.' + (+o.give && !o.ready ? ' It starts after the phone companies approve texting.' : '') + '</p>' +
			(+o.give ? '<h3>By phone</h3><div class="sms-card">' + sw('givephone', +o.givephone, 'Credit card by phone', 'Callers type their card on the keypad. It goes straight to Stripe. 15¢ for each payment.') + ti('givecon', 'Name of the Stripe connector in Twilio', 'Stripe_Connector', 'In the Twilio Console, turn on PCI Mode and add the Stripe Pay Connector. PCI Mode can’t be turned off again.') + '</div><p class="nt">In Menu, open your number for donations and choose “Take a donation”. Without a connector, callers can still get a link by text.</p>' : '') +
			'<h3>Website form</h3><div class="sms-card">' + sw('webform', +o.webform, 'Website form', 'Name, phone number and what it is about. Each one goes to Follow-ups.') + (+o.webform ? '<div class="sms-op sms-tx"><label>Link to the form<input type="text" readonly data-w="u" value="' + T.esc(o.webu) + '"></label><button type="button" data-d="webcopy" data-w="u">Copy link</button><label>To show it inside a page of your website<input type="text" readonly data-w="c" value="' + T.esc(o.webc) + '"></label><button type="button" data-d="webcopy" data-w="c">Copy code</button></div>' : '') + '</div>' +
			'<h3>Minyan request</h3><div class="sms-card">' + sw('minyan', +o.minyan, 'Minyan request', 'Text your regulars when you need a tenth, and see who is coming.') + (+o.minyan ? bt('minyan', 'Open the minyan request') + '<div class="sms-op sms-hr"><label>Word to join by text<input type="text" data-l="mword" maxlength="20" autocapitalize="off" value="' + T.esc(o.mword) + '"></label><label>Usually missing<input type="number" inputmode="numeric" min="1" max="20" data-l="mneed" value="' + o.mneed + '"></label></div>' + ta('mtext', 'Usual message', 'You can change it each time.') : '') + '</div>' + ((+o.auto || +o.minyan) && !o.ready ? '<p class="nt">Automatic answers and minyan texts start after the phone companies approve texting.</p>' : '');
	}
	function waitRows(row, k) { return ln.wait.filter(function (x) { return x.dir === k; }).map(function (x) { return row('div class="sms-op sms-bk1"', (k === 'rem' ? 'Call ' : 'Text to ') + T.esc(x.name), '<span class="sms-cd" data-w="in" data-at="' + x.at + '">' + CH.whenIn(x.at) + '</span>' + (x.body ? ' · ' + T.esc(x.body.slice(0, 80)) : ''), '<button type="button" data-d="undo" data-id="' + x.id + '">Cancel</button>'); }).join(''); }
	function repRow(a) { return '<div class="sms-op rp1"><textarea rows="2" maxlength="600" dir="auto" aria-label="Saved reply">' + T.esc(a) + '</textarea><button type="button" class="sms-ib" data-d="repdel" aria-label="Remove this reply" title="Remove">' + ic('close') + '</button></div>'; }
	function ansRow(a) { return '<div class="sms-op sms-tx an"><label>When they text<input type="text" maxlength="150" value="' + T.esc(a[0]) + '"></label><label>Answer<textarea rows="2" maxlength="300">' + T.esc(a[1]) + '</textarea></label><button type="button" data-d="ansdel">Remove</button></div>';
	}
	I.filter = 'M3 6h18v2H3zM3 11h9v2H3zM3 16h7v2H3zM13 12h9l-3.4 4v4l-2.2-1.2V16z';
	var setG = '', setDeep = false, SETS = [ // [page, title, the sections (h3) on it]
		['disp', 'Appearance', 'size', ['Text size', 'Zoom', 'Light or dark', 'Color of my messages']],
		['calls', 'Calls', 'call', ['Making calls', 'Keypad', 'Missed calls']],
		['hours', 'Phone hours and pauses', 'snz', ['Phone hours', 'Pause calls']],
		['rec', 'Recording and call notes', 'rec', ['Call recording']],
		['texts', 'Messaging', 'chat', ['Saved replies', 'Automatic answers', 'Questions by text', 'Text menu', 'Texts for later', 'One-time codes', 'Messages']],
		['notif', 'Notifications and reminders', 'bell', ['Notifications', 'Incoming calls', 'Reminders', 'Daily and holiday summaries', 'Weekly email']], 0,
		['people', 'Contacts and CRM', 'person', ['People', 'Notes and ' + C.crm, 'Contacts']],
		['groups', 'Community tools', 'people', ['Follow-ups', 'Call lists', 'Group texts', 'Class line', 'Minyan request', 'Website form']],
		['give', 'Donations', 'heart', ['Donations', 'By phone', 'Thank-yous']],
		['team', 'Team', 'add', ['Team']],
		['ai', 'AI features', 'spark', ['Help from Claude', 'Connect an AI assistant']], 0,
		['tour', 'Take the tour again', 'tour', []], // tour.js
		['block', 'Privacy and blocking', 'ban', ['Blocking', 'Blocked people']],
		['log', 'Log of changes', 'clock', []],
		['devices', 'Signed-in devices', 'lock1', ['Signed-in devices']],
		['cost', 'Usage and pricing', 'card', ['Usage and pricing']],
		['sys', 'System status', 'info', ['System status']]];
	I.stop = 'M6 19h4V5H6v14zm8-14v14h4V5h-4z'; I.go = 'M8 5v14l11-7z'; I.bin = 'M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z'; I.gear = 'M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 0 0 .12-.61l-1.92-3.32a.488.488 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z';
	I.tour = 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm-5.5-2.5l7.51-3.49L17.5 6.5 9.99 9.99 6.5 17.5z'; I.lock1 = 'M17 1H7c-1.100 0-2 .9-2 2v18c0 1.100.9 2 2 2h10c1.100 0 2-.9 2-2V3c0-1.100-.9-2-2-2zm0 18H7V5h10v14z';
	I.tick = 'M5 9.2h3V19H5zM10.6 5h2.8v14h-2.8zm5.6 8H19v6h-2.800z'; I.exit = 'M17 7l-1.410 1.410L18.170 11H8v2h10.170l-2.580 2.580L17 17l5-5zM4 5h8V3H4c-1.100 0-2 .9-2 2v14c0 1.100.9 2 2 2h8v-2H4V5z';
	I.heart = 'M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z';
	I.rec = 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm0-13a5 5 0 1 0 0 10 5 5 0 0 0 0-10z';
	I.spell = 'M12.450 16h2.090L9.430 3H7.570L2.460 16h2.090l1.120-3h5.640l1.140 3zm-6.020-5L8.500 5.480 10.570 11H6.430zm15.160.590l-8.090 8.090L9.830 16l-1.410 1.410 5.090 5.090L23 13l-1.410-1.410z';
	I.lang = 'M12.870 15.070l-2.540-2.510.030-.030A17.520 17.520 0 0 0 14.070 6H17V4h-7V2H8v2H1v1.990h11.170C11.500 7.920 10.440 9.750 9 11.350 8.070 10.320 7.300 9.190 6.690 8h-2c.73 1.630 1.730 3.170 2.980 4.560l-5.090 5.020L4 19l5-5 3.110 3.110.76-2.040zM18.500 10h-2L12 22h2l1.120-3h4.750L21 22h2l-4.500-12zm-2.620 7 1.620-4.330L19.120 17h-3.240z';
	I.ban = 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zM4 12c0-4.42 3.58-8 8-8 1.85 0 3.55.63 4.9 1.69L5.69 16.9A7.9 7.9 0 0 1 4 12zm8 8c-1.85 0-3.55-.63-4.9-1.69L18.31 7.1A7.9 7.9 0 0 1 20 12c0 4.42-3.58 8-8 8z';
	function setSay(g, on) { // the small line under a row: how it is set now
		var o = ln, l = function (a) { a = a.filter(Boolean).join(', '); return a ? a.charAt(0).toUpperCase() + a.slice(1) : ''; };
		return { calls: l([{ carrier: 'carrier only', net: 'Wi-Fi and mobile data', ask: 'you decide every call' }[how()], +o.back && 'text back on']), hours: paused() ? 'Paused until ' + till(o.pause) : +o.hours ? 'Phone hours are on' : 'Rings all day, except Shabbat and Yom Tov', sys: 'Check that everything works',
			rec: +o.recall ? 'Every call is recorded' : l([+o.rec && 'record button', +o.ai && 'call notes']) || 'Off',
			disp: CH.dispSay(), texts: l([+o.later && 'texts for later', +o.auto && 'automatic answers', +o.asks && 'questions']) || 'Saved replies, texts for later, answers',
			people: l([+o.week && 'birthdays and yahrzeits', +o.notes && 'notes']) || 'Birthdays, yahrzeits, notes',
			ai: l([+o.aikey && [+o.suggest && 'replies', +o.aipolish && 'better words', +o.aitr && 'translation'].filter(Boolean).join(', '), +o.look && (o.conns.length ? o.conns.map(function (x) { return x.who; }).filter(function (x, i, a) { return a.indexOf(x) === i; }).join(' and ') + ' can look' : 'assistants on')]) || 'Off',
			give: l([+o.give && 'by text', +o.give && +o.givephone && 'by phone']) || 'Off',
			log: 'To your settings and Call Flow', block: o.list && o.list.length ? o.list.length + ' blocked' : 'No one is blocked',
			groups: l([+o.follow && 'follow-ups', +o.lists && 'call lists', +o.groups && 'group texts', +o['class'] && 'class line', +o.minyan && 'minyan request', +o.webform && 'website form']) || 'Off',
			team: +o.teamon ? (o.team && o.team.length ? o.team.map(function (x) { return T.esc(x.name); }).join(', ') : 'No one yet') : 'Off',
			notif: l([on ? 'on for this device' : 'off for this device', +o.remind && 'reminders', +o.report && 'weekly email']), cost: 'Calls, texts and lookups', devices: 'See where Line is open, and sign a device out' }[g];
	}
	/* search in Settings: every switch and choice of every page, found by its own words or by the usual other words for it */
	var setQ = '', setHold = false, setTo = null, setIx = [], SW = { ai: 'claude chatgpt artificial intelligence key suggest smart reply mcp connector translate hebrew yiddish polish improve summary model haiku opus cost', calls: 'dial dialer phone carrier wifi internet speed dial', hours: 'shabbat night quiet hours ring ringing urgent busy open close', sys: 'status health working broken twilio check', rec: 'record recording transcript transcription notes', texts: 'questions form menu call me address texts sms message auto reply answer schedule later otp verification code', disp: 'display font size text bigger smaller zoom dark light theme color', people: 'birthday yahrzeit crm contacts names caller id', block: 'spam unwanted ban numbers', log: 'history what was changed who by whom', tour: 'help guide how to use learn introduction', groups: 'website form iframe embed contact follow up minyan class lesson shiur broadcast bulk', give: 'donate donation charity tzedakah money card credit stripe givewp', team: 'helper helpers staff users password share assistant', notif: 'push sound alerts email report reminder digest summary', devices: 'signed in logged in login session sessions phone computer sign out log out security', cost: 'what things cost price prices money bill twilio' };
	function setIndex(secs) {
		setIx = []; SETS.forEach(function (g) { if (!g || (g[0] === 'tour' && !(window.CBTOUR && HM))) return; setIx.push({ g: g[0], t: g[1], s: '', w: SW[g[0]] || '', i: g[2], p: '' });
			g[3].forEach(function (t) { secs.forEach(function (x) { if (x.t !== t) return; if (t !== g[1]) setIx.push({ g: g[0], t: t, s: '', w: '', i: g[2], p: g[1], h: t });
				x.n.forEach(function (n) { [].forEach.call(n.querySelectorAll ? n.querySelectorAll('.sms-op, dt') : [], function (r) { var b = r.querySelector('span, label') || r, m = b.querySelector && b.querySelector('small'), ttl = [].filter.call(b.childNodes, function (c) { return c.nodeType === 3; }).map(function (c) { return c.textContent; }).join('').trim(); if (ttl && ttl !== t) setIx.push({ g: g[0], t: ttl, s: m ? m.textContent : '', w: t, i: g[2], p: g[1], h: t }); }); }); }); }); });
	}
	function setFind(e) {
		var w = setQ.toLowerCase().split(/\s+/).filter(Boolean), o = e.querySelector('.sms-sr'), menu = !w.length; e.classList.toggle('on', !menu); e.querySelector('.sms-sq button').hidden = menu; if (menu) { o.innerHTML = ''; return; }
		var seen = {}, l = setIx.map(function (x) { var t = x.t.toLowerCase(), all = t + ' ' + (x.s + ' ' + x.w + ' ' + x.p).toLowerCase(), n = 0; for (var i = 0; i < w.length; i++) { if (t.indexOf(w[i]) === 0) n += 6; else if (t.indexOf(' ' + w[i]) > 0) n += 4; else if ((' ' + all).indexOf(' ' + w[i]) >= 0) n += 1; else return null; } return { x: x, n: n + (x.p ? 0 : .5) }; }).filter(function (r) { if (!r) return false; var k = r.x.g + '|' + r.x.t; if (seen[k]) return false; seen[k] = 1; return true; }).sort(function (a, b) { return b.n - a.n; }).slice(0, 12);
		o.innerHTML = l.length ? '<div class="sms-card sms-mn1">' + l.map(function (r) { var x = r.x; return '<button type="button" class="sms-op" data-g="' + x.g + '" data-to="' + T.esc(x.p ? x.t : '') + '"><i>' + ic(x.i) + '</i><span>' + T.esc(x.t) + '<small>' + T.esc(x.p || 'Settings') + '</small></span></button>'; }).join('') + '</div>' : '<p class="sms-none">Nothing found for “' + T.esc(setQ.trim()) + '”.</p>';
	}
	function setShow(e) { // a tapped result: to its row, with a short glow
		var to = setTo; setTo = null; if (!to) return; var r = [].filter.call(e.querySelectorAll('.sms-op, dt, h3'), function (x) { return x.textContent.trim().indexOf(to) === 0; })[0]; if (!r) return; if (r.tagName === 'DT') r = r.parentNode;
		var a = r.getBoundingClientRect(), b = e.getBoundingClientRect(); e.scrollTop += a.top - b.top - Math.max(20, (b.height - a.height) / 3); r.classList.add('glow'); setTimeout(function () { r.classList.remove('glow'); }, 1800);
	}
	function setCut(e, on) { // e holds every section; keep only what belongs on this page
		var secs = [], c = null; [].slice.call(e.children).forEach(function (x) { if (x.tagName === 'H3') { c = { t: x.textContent.replace(/ \(\d+\)$/, ''), n: [] }; secs.push(c); } if (c) c.n.push(x); x.remove(); });
		var G = SETS.filter(function (g) { return g && g[0] === setG; })[0], put = function (x) { x.n.forEach(function (n) { e.appendChild(n); }); };
		if (G) { $('.sms-main .sms-who b').textContent = G[1]; G[3].forEach(function (t) { secs.forEach(function (x) { if (x.t === t) { if (G[3].length === 1) x.n.shift(); put(x); } }); }); return; }
		var val = function (g) { var s = setSay(g, on); return g === 'notif' ? (on ? 'On' : 'Off') : g === 'hours' ? (paused() ? 'Paused' : '') : g === 'block' ? (ln.list && ln.list.length ? ln.list.length : '') : s === 'Off' ? s : ''; }; /* one line a row, and only a short answer at the end, like on an iPhone */
		var known1 = {}, h = '<div class="sms-card sms-mn1 st">'; SETS.forEach(function (g) { if (!g) { h += '</div><div class="sms-card sms-mn1 st">'; return; } if (g[0] === 'tour' && !(window.CBTOUR && HM)) return; g[3].forEach(function (t) { known1[t] = 1; }); h += '<button type="button" class="sms-op" data-g="' + g[0] + '"><i>' + ic(g[2]) + '</i><span>' + g[1] + '</span><em>' + val(g[0]) + '</em></button>'; });
		setIndex(secs); e.innerHTML = '<label class="sms-sq">' + ic('search') + '<input type="search" placeholder="Search settings" aria-label="Search settings" enterkeyhint="search" autocomplete="off"><button type="button" class="sms-ib" aria-label="Clear search" hidden>' + ic('close') + '</button></label><div class="sms-sr" aria-live="polite"></div>' + h + (C.signout ? '</div><div class="sms-card sms-mn1 st"><button type="button" class="sms-op" data-g="out"><i>' + ic('exit') + '</i><span>Sign out</span></button>' : '') + '</div>' + (C.ver ? '<p class="nt sms-ver">Chabad Line, version ' + T.esc(C.ver) + '</p>' : ''); secs.forEach(function (x) { if (!known1[x.t]) put(x); }); /* whatever has no page (Install app) stays here */
		var sq = e.querySelector('.sms-sq'), q = sq.querySelector('input'); q.value = setQ; setFind(e); q.oninput = function () { setQ = q.value; setFind(e); e.scrollTop = 0; }; q.onkeydown = function (k) { if (k.key === 'Enter') { k.preventDefault(); var f = e.querySelector('.sms-sr [data-g]'); if (f) f.click(); } }; sq.querySelector('button').onclick = function (v) { v.preventDefault(); v.stopPropagation(); q.value = setQ = ''; setFind(e); q.focus(); };
	}
	function settings() { // a page of its own (#settings), One UI cards
		var ios = /iPhone|iPad/.test(navigator.userAgent), m = $('.sms-main'), old = $('.sms-set[data-cur]'), y = old && old.dataset.cur === setG ? old.scrollTop : 0; if (!old) { setQ = ''; cur = null; seq++; lineLoad(); }
		var row = function (at, ttl, sub, end) { return '<' + at + '><span>' + ttl + (sub ? '<small>' + sub + '</small>' : '') + '</span>' + (end || '') + '</' + at.split(' ')[0] + '>'; };
		var radio = function (v, ttl, sub) { return row('label class="sms-op"', ttl, sub, '<input type="radio" name="calls" value="' + v + '"' + (how() === v ? ' checked' : '') + '>'); };
		var sw = function (k, on, ttl, sub) { return row('label class="sms-op"', ttl, sub, '<input type="checkbox" role="switch" data-s="' + k + '"' + (on ? ' checked' : '') + '>'); };
		var bt = function (k, ttl, sub) { return row('button type="button" class="sms-op" data-d="' + k + '"', ttl, sub); };
		sub().catch(function () { return null; }).then(function (s) {
			if (open !== 'settings') return; var foc = !!$1('.sms-sq input:focus'), on = !!(s && store('cbs-push') && Notification.permission === 'granted');
			m.innerHTML = '<header class="sms-bar"><button type="button" class="sms-ib" data-a="back" aria-label="Back">' + ic('back') + '</button><div class="sms-who"><span><b>Settings</b></span></div></header><div class="sms-info sms-set">' +
				'<h3>Making calls</h3><div class="sms-card" role="radiogroup" aria-label="Making calls">' + (coarse() ? radio('carrier', 'Use carrier only', 'Your phone’s own dialer and minutes, plus about 2¼¢ a minute.') : '') +
				radio('net', 'Prefer Wi-Fi and mobile data', 'Make calls over Wi-Fi and mobile data when available. About 2¢ a minute.' + (coarse() ? ' If a call can’t connect, you can switch to your carrier, and carrier rates may apply.' : '')) + radio('ask', 'Let me decide every call', 'Choose each time you tap Call.') + '</div><p class="nt">People see ' + C.num + '. Incoming calls ring on your phone as regular calls. This choice is for this device only.</p>' +
				(coarse() ? keypadHtml(row, bt) : '') + CH.dispHtml() + lineHtml(sw, bt, row) + '<h3>Messages</h3><div class="sms-card">' + sw('cid', store('cbs-cid') !== 'go', 'Confirm before looking up caller ID', 'Each lookup costs 1¢. When this is off, tapping Caller ID looks it up right away.') + '</div>' +
				'<h3>Usage and pricing</h3><div class="sms-card sms-pr"><dl>' + [['Incoming call to your phone', '2¼¢ a minute'], ['Phone call you make', '2¼¢ a minute'], ['Internet call you make', '1¾¢ a minute'], ['Voicemail', '1¢ a minute'], ['Recording a call', '¼¢ a minute'], ['Text you send', '1½¢'], ['Text you get', '1¢'], ['Picture you send', '3½¢'], ['Class line, each person', '1¢ a minute'], ['Caller ID lookup', '1¢'], ['Card payment by phone', '15¢'], ['The phone number', '$1.15 a month'], ['Call notes, call lists, team', 'Free']].map(function (x) { return '<div><dt>' + x[0] + '</dt><dd>' + x[1] + '</dd></div>'; }).join('') + '</dl></div><p class="nt">About what Twilio charges, December 2026. A long text counts as more than one. For donations, Stripe also takes its usual fee.</p>' +
				'<h3>Signed-in devices</h3><div class="sms-card" style="padding:4px 20px" data-dev></div>' +
				'<h3>Notifications</h3><div class="sms-card">' + (pushOk() ? sw('push', on, 'Notifications on this device', 'Texts, voicemails and who is calling.') + (coarse() && !installed() ? '<p>You are in the browser. Install the app on this phone, so a notification opens the app.</p>' + (window.cbsInstall ? bt('install', 'Install app') : '') : '') + (on ? bt('test', 'Send a test notification') + (coarse() ? bt('popup', 'It doesn’t pop up on top?') : '') : '') : '<p>' + (ios ? 'To get notifications, install the app first.' : 'This browser can’t show notifications.') + '</p>') + '</div>' +
				'<h3>Setup</h3><div class="sms-card"><a class="sms-op" href="' + C.setup + '"><span>Setup<small>The phone menu, Twilio, sign-in, ' + C.crm + ' and email.</small></span></a></div><h3>Contacts</h3><div class="sms-card">' + bt('book', 'Names from my phone’s contacts', C.book ? C.book.toLocaleString() + ' saved' : 'None added yet') + '</div>' +
				(installed() ? '' : '<h3>App</h3><div class="sms-card">' + (window.cbsInstall ? bt('install', 'Install app') : '<p>' + (ios ? 'To install: tap Share, then “Add to Home Screen”.' : 'To install: open your browser’s menu and choose “Install app” or “Add to Home screen”.') + '</p>') + '</div>') + '</div>';
			var e = $('.sms-set'); e.dataset.cur = setG; setCut(e, on); var dv = e.querySelector('[data-dev]'); if (dv && window.CBDEV) window.CBDEV(dv, { get: function () { return T.api('devices'); }, post: function (o) { return T.api('devices', { method: 'POST', body: fd(o) }); } }); e.scrollTop = y; if (setG) setShow(e); else if (foc) $1('.sms-sq input').focus();
			e.onchange = function (v) { if (CH.dispSet(v.target)) return; if (v.target.dataset.ks) { store('cbs-' + v.target.dataset.ks, v.target.checked ? '1' : '0'); return; } var i = v.target, pk = i.checked && i.dataset.s && PAID[i.dataset.s]; if (i.dataset.s === 'recask') { store('cbs-recask', i.checked ? 'ask' : 'go'); return; } if (i.dataset.s === 'givephone' && i.checked) { i.checked = false; pciDlg(); return; } if (pk) { pay(pk[0], pk[1], 'Turn on', function () { lineSave(i.dataset.s, 1); }, function () { i.checked = false; }); return; } if (i.name === 'calls') store('cbs-calls', i.value); if (i.dataset.s === 'cid') store('cbs-cid', i.checked ? 'ask' : 'go'); if (i.name === 'who' || i.name === 'giveto') lineSave(i.name, i.value); if (i.dataset.l && i.value) lineSave(i.dataset.l, i.value, true); if (i.dataset.s && i.dataset.s !== 'cid' && i.dataset.s !== 'push') { if (i.dataset.s === 'week') { week = null; } lineSave(i.dataset.s, i.checked ? 1 : 0); } if (i.dataset.s === 'push') { i.disabled = true; (i.checked ? pushOn() : pushOff()).catch(err).then(function () { ask(); if (open === 'settings') settings(); }); } };
			e.onclick = function (v) { if (CH.dispSet(v.target.closest('button[data-dk]'))) return; var gg = v.target.closest('[data-g]'); if (gg && gg.dataset.g === 'sys') { under('status'); return; } if (gg && gg.dataset.g === 'tour') { setQ = ''; window.CBTOUR(); return; } if (gg && gg.dataset.g === 'log') { under('changes'); return; } if (gg && gg.dataset.g === 'out') { location.href = C.signout; return; } if (gg) { setTo = gg.dataset.to || null; setDeep = true; location.hash = 'settings/' + gg.dataset.g; return; } var y = v.target.closest('[data-day]'); if (y) { y.setAttribute('aria-pressed', y.getAttribute('aria-pressed') !== 'true'); lineSave('days', [].slice.call(e.querySelectorAll('[data-day][aria-pressed=true]')).map(function (x) { return x.dataset.day; }).join(''), true); return; } var b = v.target.closest('[data-d]'); if (!b) return; var bb = b; b = b.dataset.d; if (HM && HM.set(b, bb)) return;
				if (b === 'speed') speedDlg(); if (b === 'blockadd') blockDlg();
				if (b === 'report') { bb.disabled = true; T.api('sms/report', { method: 'POST' }).then(function (r) { T.toast('Sent to ' + r.to + '.'); }).catch(err).then(function () { bb.disabled = false; }); }
				if (b === 'popup') box('Notifications on top', (ios ? '<p>On your iPhone, open Settings, then Notifications, then Chabad Line. Turn on Banners and Sounds.</p>' : '<p>Your phone decides whether a notification pops up on top or only waits in the list.</p><p>1. When one arrives, press and hold it, then touch Settings.</p><p>2. Choose Alert or Default, not Silent.</p><p>3. Turn on “Pop on screen” or “Show as pop-up”. The name is different on every phone.</p><p>Do Not Disturb and battery saving can also hold it back.</p>') + '<div class="row"><button type="button" class="done" data-d="x">Done</button></div>');
				if (b === 'test') T.api('push/test', { method: 'POST', body: fd({ id: store('cbs-push') }) }).then(function () { T.toast('Test sent.'); }).catch(err);
				if (b === 'pause') mnGo('pause'); if (b === 'resume') pause(0); if (b === 'unblock') { bb.disabled = true; block(bb.dataset.p, false); } if (b === 'undo') { bb.disabled = true; unTodo(bb.dataset.id); } if (b === 'mateadd') mateAdd(); if (b === 'mate') matePop(bb, bb.dataset.id); if (b === 'lists') { history.replaceState(null, '', location.pathname + '#lists'); route(); } if (b === 'minyan' || b === 'class' || b === 'groups') { history.replaceState(null, '', location.pathname + '#' + b); route(); }
				if (b === 'save') { var tx = e.querySelector('[data-t=' + bb.dataset.k + ']').value.trim(); lineSave(bb.dataset.k, tx, true).then(function () { if (ln[bb.dataset.k] === tx) T.toast('Saved.'); }); }
				if (b === 'gifts') { history.replaceState(null, '', location.pathname + '#gifts'); route(); }
				if (b === 'repdel') bb.closest('.rp1').remove(); if (b === 'repadd') { e.querySelector('.sms-rs').insertAdjacentHTML('beforeend', repRow('')); e.querySelector('.rp1:last-child textarea').focus(); }
				if (b === 'repsave') { var rl = [].map.call(e.querySelectorAll('.rp1 textarea'), function (x) { return x.value; }); T.api('sms/line', { method: 'POST', body: fd({ k: 'replies', v: JSON.stringify(rl) }) }).then(function (d) { ln = d; settings(); T.toast('Saved.'); }).catch(err); }
				if (b === 'qsadd') askNew(); if (b === 'qsed') askDlg(ln.askl.filter(function (x) { return x.id === bb.dataset.id; })[0]); if (b === 'webcopy') { var wi = e.querySelector('input[data-w=' + bb.dataset.w + ']'); wi.select(); (navigator.clipboard ? navigator.clipboard.writeText(wi.value) : Promise.reject()).then(function () { T.toast('Copied.'); }, function () { document.execCommand('copy'); T.toast('Copied.'); }); }
				if (b === 'ansdel') bb.closest('.an').remove(); if (b === 'ansadd') { e.querySelector('.sms-as').insertAdjacentHTML('beforeend', ansRow(['', ''])); e.querySelector('.an:last-child input').focus(); }
				if (b === 'anssave') { var al = [].slice.call(e.querySelectorAll('.an')).map(function (x) { return [x.querySelector('input').value, x.querySelector('textarea').value]; }); T.api('sms/line', { method: 'POST', body: fd({ k: 'answers', v: JSON.stringify(al) }) }).then(function (d) { ln = d; settings(); T.toast('Answers saved.'); }).catch(err); }
				if (b === 'book') bookDlg(); if (b === 'install' && window.cbsInstall) { window.cbsInstall.prompt(); window.cbsInstall = null; settings(); } };
		});
	}

	CH = window.CBSChat({ cm: function () { return CM; }, T: T, C: C, I: I, ic: ic, app: app, store: store, phone: phone, coarse: coarse, pop: pop, box: box, BAD: BAD, ask1: ask1, subPage: subPage, fd: fd, av: av, err: err, many: many, stamp: stamp, when: when, text: text, badge: badge, choose: choose, thumbs: thumbs, add: add, drafts: drafts, replyPop: replyPop, giveOk: giveOk, giveDlg: giveDlg, noteDlg: noteDlg, timeDlg: timeDlg, fit: fit, settings: settings, line: function () { return ln; }, open: function () { return open && !page(open) && !detail ? open : null; }, cur: function () { return cur; }, thread: function (p) { if (open === p) return thread(p, true); }, load: function () { return load(true); } });
	mnMake(); shell(); if (MN) { $('.sms-list').addEventListener('click', function (e) { if (tab === 'menu') MN.click(e); }); $('.sms-list').addEventListener('change', function (e) { if (tab === 'menu') MN.change(e); }); }
	ask(); setTimeout(askPush, 1500); badge(C.unread);
	function leaveGuard() { // the installed app: under the list lies a marked copy of it; Back lands there and asks once more
		var base = location.pathname + location.search, h = location.hash, st = history.state, seen = false; try { seen = sessionStorage.getItem('cbs-guard') === '1'; sessionStorage.setItem('cbs-guard', '1'); } catch (x) {}
		if (st && st.cbsGuard) history.pushState(null, '', base); else if (!seen) { history.replaceState({ cbsGuard: 1 }, '', base); if (!/^#(home|voicemail|recents|week|menu)$/.test(h)) history.pushState(null, '', base); if (h && h !== '#') history.pushState(null, '', base + h); }
		if (h && h !== '#') came = true;
		window.addEventListener('popstate', function (e) {
			var old = $1('.sms-leave'); if (!(e.state && e.state.cbsGuard)) { if (old) old.remove(); return; }
			var dl = document.querySelectorAll('.sms-dlg, .sms-pop'); if (dialed && tab === 'keys') { dialed = ''; drawKeys(); history.forward(); return; } var af = $1('.sms-live.over'); if (af) af.click(); if (dl.length || sel || af || $1('.sms-live')) { [].forEach.call(dl, function (x) { x.remove(); }); if (sel) { sel = null; drawList(); } history.forward(); return; } // Back closes what is open; a call is never cut off
			if (old) return; var n = document.createElement('div'); n.className = 'sms-leave'; n.setAttribute('role', 'status'); n.textContent = 'Press back again to exit'; app.appendChild(n);
			setTimeout(function () { if (n.isConnected) { n.remove(); history.forward(); } }, 3000);
		});
	}
	function $1(q) { return document.querySelector(q); }
	if (installed() && coarse()) leaveGuard();
	else if (open === null && location.hash) { var h0 = location.hash; history.replaceState(null, '', location.pathname); history.pushState(null, '', location.pathname + h0); came = true; } // opened from a notification: Back shows the list
	if (C.boot) items = C.boot.items; // the names are there from the first moment
	route(); load().then(function () { setTimeout(warm, 500); }); if (tab === 'people' || tab === 'keys') loadPpl(); if (tab === 'home') HM.load();
	window.addEventListener('hashchange', function () { if (setHold && !location.hash) return; setHold = false; route(); });
	window.addEventListener('popstate', function () { if (!location.hash && open === 'settings' && !setG && setQ) { setQ = ''; setHold = true; setTimeout(function () { setHold = false; }, 700); history.forward(); return; } /* Back clears the search first */ if (!location.hash && (open || arch || finding)) route(); });
	if (navigator.serviceWorker) navigator.serviceWorker.addEventListener('message', function (e) { // a tapped notification: straight there, without opening the app again
		if (e.data && e.data.cbsWho) { if (e.ports[0]) e.ports[0].postMessage(installed() ? 'app' : 'tab'); return; } var u = e.data && e.data.cbsGo; if (!u) return; woke = Date.now(); if (e.ports[0]) e.ports[0].postMessage(1); var h = String(u).split('#')[1]; [].forEach.call(document.querySelectorAll('.sms-dlg, .sms-pop'), function (x) { if (!x.querySelector('textarea, input[type=text]')) x.remove(); });
		load(true); if (!h || location.hash === '#' + h) return; if (open) { history.replaceState(null, '', location.pathname + '#' + h); route(); } else { came = true; location.hash = h; }
	});
	setInterval(function () { if (document.visibilityState === 'visible') load(true); }, 10000);
	document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') { woke = Date.now(); ask(); load(true); } });
	var inApp = function () { if (window.caches) caches.open('cbs-installed').then(function (c) { return c.put('/installed', new Response('1')); }).catch(function () {}); }; if (installed()) inApp(); window.addEventListener('appinstalled', inApp); // for sw.js: a tapped notification opens the app, not a browser tab
	if (pushOk() && store('cbs-push')) sub().then(function (s) { if (s) return T.api('push/refresh', { method: 'POST', body: fd({ sub: JSON.stringify(s) }) }).then(function (d) { if (!d.on) return pushOn(); }); }).catch(function () {});
})();
