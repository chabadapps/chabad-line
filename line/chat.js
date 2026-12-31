/* Chabad Line: around the box for writing (the + panel, emoji, schedule send), texts that wait, Trash, and Display in Settings.
   Started by messages.js, which gives it what it needs (K). Server: line-more.php (later), trash.php. */
window.CBSChat = function (K) {
	'use strict';
	var T = K.T, E = K.T.esc, ic = K.ic, app = K.app, I = K.I, pan = null, cw = null, was = [0, 0], times = null;
	var $ = function (s) { return document.querySelector(s); }, ta = function () { return $('.sms-in textarea'); }, ln = function () { return K.line(); };
	I.pluso = 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zm1-13h-2v4H7v2h4v4h2v-4h4v-2h-4z';
	I.img = 'M19 5v14H5V5h14m0-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-4.86 8.86-3 3.87L9 13.14 6 17h12l-3.86-5.14z';
	I.cam = 'M20 5h-3.2L15 3H9L7.2 5H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 14H4V7h4.05l1.83-2h4.24l1.83 2H20v12zM12 8a5 5 0 1 0 0 10 5 5 0 0 0 0-10zm0 8a3 3 0 1 1 0-6 3 3 0 0 1 0 6z';
	I.clock = 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67z';
	I.moon = 'M12.3 4.9c.4-.2.6-.7.5-1.1s-.6-.8-1.1-.8C6.8 3.1 3 7.1 3 12a9 9 0 0 0 9 9c3.8 0 7.1-2.4 8.4-5.9.2-.4 0-.9-.4-1.2s-.9-.2-1.2.1A5.9 5.9 0 0 1 9.1 9.6c0-1.9 1.2-3.7 3.2-4.7z';
	I.sun = 'M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10zM11 1h2v3h-2zm0 19h2v3h-2zM1 11h3v2H1zm19 0h3v2h-3zM4.2 5.6l1.4-1.4 2.1 2.1-1.4 1.4zm12.1 12.1 1.4-1.4 2.1 2.1-1.4 1.4zm1.4-10L16.3 6.3l2.1-2.1 1.4 1.4zM4.2 18.4l2.1-2.1 1.4 1.4-2.1 2.1z';
	I.cal = 'M19 4h-1V2h-2v2H8V2H6v2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z';
	I.kb = 'M20 7v10H4V7h16m0-2H4c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm-9 3h2v2h-2zm0 3h2v2h-2zM8 8h2v2H8zm0 3h2v2H8zm-3 0h2v2H5zm0-3h2v2H5zm3 6h8v2H8zm6-3h2v2h-2zm0-3h2v2h-2zm3 3h2v2h-2zm0-3h2v2h-2z';
	I.del = 'M22 3H7c-.7 0-1.2.4-1.6.9L0 12l5.4 8.1c.4.5.9.9 1.6.9h15c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 16H7.1L2.4 12l4.7-7H22v14zm-11.6-2L14 13.4l3.6 3.6 1.4-1.4-3.6-3.6L19 8.4 17.6 7 14 10.6 10.4 7 9 8.4l3.6 3.6L9 15.6z';
	I.trash = 'M16 9v10H8V9h8m-1.5-6h-5l-1 1H5v2h14V4h-3.5l-1-1zM18 7H6v12c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7z';
	I.size = 'M2.5 4v3h5v12h3V7h5V4h-13zm19 5h-9v3h3v7h3v-7h3V9z';

	/* Back closes what is open on top (Android); elsewhere Escape does */
	function watch(f) { try { if (!window.CloseWatcher) return null; var w = new window.CloseWatcher(); w.onclose = f; return w; } catch (e) { return null; } }

	/* ---- the panels: on a phone in the place of the keyboard, on a computer over the box ---- */
	function kbh() { var h = +K.store('cbs-kbh') || 300; return Math.round(Math.max(230, Math.min(h, innerHeight * .5))); }
	function shut(write) {
		if (!pan) return; var p = pan; pan = null; if (cw) { var c = cw; cw = null; c.destroy(); } p.remove(); app.classList.remove('has-pan', 'pan-find'); strip(); btns(); if (write && ta()) ta().focus(); K.fit();
	}
	function btns() { var a = $('.sms-in [data-a=plus]'), b = $('.sms-in [data-a=emo]'), k = pan && pan.dataset.k; if (a) { a.setAttribute('aria-expanded', k === 'plus'); a.classList.toggle('x', k === 'plus'); } if (b) { b.setAttribute('aria-expanded', k === 'emo'); b.innerHTML = ic(k === 'emo' && K.phone() ? 'kb' : 'smile'); b.setAttribute('aria-label', k === 'emo' && K.phone() ? 'Keyboard' : 'Emoji'); } }
	function show(k, html) {
		var t = ta(), body = $('.sms-body'); if (!body) return null; if (pan) shut(); if (t) was = [t.selectionStart, t.selectionEnd];
		pan = document.createElement('div'); pan.className = 'sms-pan ' + k + (K.phone() ? '' : ' over'); pan.dataset.k = k; pan.innerHTML = html; if (K.phone()) pan.style.height = kbh() + 'px';
		(K.phone() ? body : $('.sms-in')).appendChild(pan); app.classList.add('has-pan'); cw = watch(function () { cw = null; shut(); }); if (t && K.phone()) t.blur(); btns(); K.fit(); var l = $('.sms-log'); if (l) l.scrollTop = l.scrollHeight; return pan;
	}
	function plus() {
		if (pan && pan.dataset.k === 'plus') { shut(); return; } var p = K.open(), n = p.charAt(0) === '+', o = ln(), st = !!K.C.staff, cam = K.coarse();
		var l = [['img', cam ? 'Gallery' : 'Picture or video', function () { K.choose(); }], cam ? ['cam', 'Camera', function () { K.choose(true); }] : null, !st && n && +o.later ? ['sched', 'Schedule send', later] : null, !st && o.replies && o.replies.length ? ['chat', 'Saved replies', function () { K.replyPop($('.sms-in [data-a=plus]')); }] : null, !st && n && +o.aikey && +o.suggest ? ['spark', 'Suggest replies', function () { var b = $('[data-hm=suggest]'); if (b) b.click(); }] : null, !st && n && +o.aikey && +o.aipolish && K.cm() ? ['spell', 'Improve my words', function () { K.cm().polish($('.sms-in [data-a=plus]')); }] : null, !st && n && +o.aikey && +o.aitr && K.cm() ? ['lang', 'Translate', function () { K.cm().translate($('.sms-in [data-a=plus]')); }] : null, K.giveOk(p) ? ['heart', 'Ask for a donation', function () { K.giveDlg(p); }] : null, !st && n && +o.notes ? ['note', 'Add note', function () { K.noteDlg(p); }] : null, !st && n && +o.remind ? ['bell', 'Remind me to call', function () { K.timeDlg('call', p); }] : null].filter(Boolean);
		if (!K.phone()) { K.pop($('.sms-in [data-a=plus]'), l.map(function (x) { return [x[1], x[2]]; })); return; }
		var e = show('plus', '<div class="sms-tiles">' + l.map(function (x, i) { return '<button type="button" data-i="' + i + '"><i>' + ic(x[0]) + '</i><span>' + x[1] + '</span></button>'; }).join('') + '</div>');
		e.onclick = function (v) { var b = v.target.closest('[data-i]'); if (b) { shut(); l[+b.dataset.i][2](); } };
	}

	/* emoji */
	var eLoad = null, KEY = 'cbs-emo';
	function emoji() { if (window.CBS_EMOJI) return Promise.resolve(); return eLoad || (eLoad = new Promise(function (ok, no) { var s = document.createElement('script'); s.src = K.C.emoji; s.onload = ok; s.onerror = function () { eLoad = null; s.remove(); no(new Error('The emoji could not load. Please check your internet.')); }; document.head.appendChild(s); })); }
	function recent() { try { return JSON.parse(K.store(KEY) || '[]'); } catch (e) { return []; } }
	function eb(x) { return '<button type="button" data-e="' + x + '">' + x + '</button>'; }
	function eHtml(q) {
		var G = window.CBS_EMOJI, r = recent(); if (q) { var w = q.toLowerCase().split(/\s+/).filter(Boolean), a = [], b = []; G.forEach(function (g) { g[2].split('|').forEach(function (x) { var s = ' ' + x.slice(x.indexOf(' ') + 1); if (w.every(function (y) { return s.indexOf(' ' + y) > -1; })) (s.indexOf(' ' + w[0]) === 0 ? a : b).push(x.split(' ')[0]); }); }); a = a.concat(b).slice(0, 90); return a.length ? '<div class="g">' + a.map(eb).join('') + '</div>' : '<p>Nothing found for “' + E(q) + '”.</p>'; }
		return (r.length ? '<section data-s="r"><h4>Recent</h4><div class="g">' + r.map(eb).join('') + '</div></section>' : '') + G.map(function (g, i) { return '<section data-s="' + i + '"><h4>' + g[0] + '</h4><div class="g">' + g[2].split('|').map(function (x) { return eb(x.split(' ')[0]); }).join('') + '</div></section>'; }).join('');
	}
	function emo() {
		if (pan && pan.dataset.k === 'emo') { shut(true); return; }
		var e = show('emo', '<label class="sms-ef">' + ic('search') + '<input type="search" placeholder="Search emoji" aria-label="Search emoji" autocomplete="off" enterkeyhint="search"></label><div class="sms-el" tabindex="-1"><p>Loading…</p></div><div class="sms-eb"></div>'); if (!e) return; var l = e.querySelector('.sms-el'), f = e.querySelector('input'), bar = e.querySelector('.sms-eb');
		e.addEventListener('mousedown', function (v) { if (!v.target.closest('input')) v.preventDefault(); }); // the cursor stays in the message
		emoji().then(function () {
			if (pan !== e) return; l.innerHTML = eHtml(''); bar.innerHTML = (recent().length ? '<button type="button" data-t="r" aria-label="Recent">' + ic('clock') + '</button>' : '') + window.CBS_EMOJI.map(function (g, i) { return '<button type="button" data-t="' + i + '" aria-label="' + g[0] + '">' + g[1] + '</button>'; }).join('') + '<button type="button" class="bk" data-t="x" aria-label="Delete">' + ic('del') + '</button>';
			var mark = function () { var y = l.getBoundingClientRect().top + 30, c = null; [].forEach.call(l.querySelectorAll('section'), function (s) { if (!c || s.getBoundingClientRect().top <= y) c = s.dataset.s; }); [].forEach.call(bar.children, function (b) { b.classList.toggle('on', b.dataset.t === c); }); }; l.addEventListener('scroll', mark, { passive: true }); mark();
		}).catch(function (x) { if (pan === e) l.innerHTML = '<p>' + E(x.message) + '</p>'; });
		f.oninput = function () { if (window.CBS_EMOJI) { l.innerHTML = eHtml(f.value.trim()); l.scrollTop = 0; } };
		f.onfocus = function () { app.classList.add('pan-find'); K.fit(); }; f.onblur = function () { app.classList.remove('pan-find'); K.fit(); };
		e.onclick = function (v) {
			var b = v.target.closest('button'); if (!b) return; if (b.dataset.e) { put(b.dataset.e); var r = recent(), i = r.indexOf(b.dataset.e); if (i > -1) r.splice(i, 1); r.unshift(b.dataset.e); K.store(KEY, JSON.stringify(r.slice(0, 27))); return; }
			if (b.dataset.t === 'x') { rub(); return; } if (b.dataset.t) { if (f.value) { f.value = ''; l.innerHTML = eHtml(''); } var s = l.querySelector('[data-s="' + b.dataset.t + '"]'); if (s) l.scrollTop = s.offsetTop - l.offsetTop; }
		};
	}
	function at() { var t = ta(); return document.activeElement === t ? [t.selectionStart, t.selectionEnd] : was; }
	function done(t) { was = [t.selectionStart, t.selectionEnd]; t.dispatchEvent(new Event('input', { bubbles: true })); t.scrollTop = t.scrollHeight; }
	function put(x) { var t = ta(), s = at(); if (!t || t.value.length + x.length > 1500) return; t.setRangeText(x, Math.min(s[0], t.value.length), Math.min(s[1], t.value.length), 'end'); done(t); }
	function rub() { // one whole emoji or letter
		var t = ta(), s = at(), a = s[0]; if (!t) return; if (a === s[1]) { if (!a) return; var b = t.value.slice(0, a), l = window.Intl && Intl.Segmenter ? Array.from(new Intl.Segmenter().segment(b)).map(function (x) { return x.segment; }) : Array.from(b); a -= l[l.length - 1].length; } t.setRangeText('', a, s[1], 'end'); done(t);
	}
	document.addEventListener('pointerdown', function (e) { if (pan && !K.phone() && !e.target.closest('.sms-pan, [data-a=emo]')) shut(); }, true);
	document.addEventListener('focusin', function (e) { if (pan && K.phone() && e.target === ta()) setTimeout(function () { if (pan && document.activeElement === ta()) shut(); }, 350); }); // when the keyboard is up, fit() has already closed it

	/* ---- Schedule send, like Google Messages: choose a time, it stands on top of the box, then Send ---- */
	var SQ = {};
	function canLater() { var p = K.open(); return !K.C.staff && !!p && p.charAt(0) === '+' && +ln().later; }

	function left(ms) { // "3 hours 42 minutes"
		var m = Math.ceil(ms / 6e4), h = Math.floor(m / 60), w = function (n, a) { return n + ' ' + a + (n === 1 ? '' : 's'); }; if (ms < 6e4) return 'less than a minute'; m = m % 60; return (h ? w(h, 'hour') : '') + (h && m ? ' ' : '') + (m ? w(m, 'minute') : '');
	}
	function whenIn(t) { var ms = new Date(t) - Date.now(); return K.when(t) + (ms > 0 && ms < 864e5 ? ', in ' + left(ms) : ''); }
	function cap(t) { var s = whenIn(t); return s.charAt(0).toUpperCase() + s.slice(1); }
	function say(t) { return new Date(t) - Date.now() <= 0 ? 'Sending now…' : 'Will be sent ' + whenIn(t); }
	setInterval(function () { // the time that is left goes down by itself
		if (document.visibilityState !== 'visible') return; var due = false; [].forEach.call(document.querySelectorAll('.sms-cd'), function (e) { var s = (e.dataset.w === 'in' ? whenIn : e.dataset.w === 'cap' ? cap : say)(e.dataset.at), d = Date.now() - new Date(e.dataset.at); if (e.textContent !== s) e.textContent = s; if (d > 1500 && d < 9e4 && e.closest('.que')) due = true; });
		if (due && K.open()) K.thread(K.open());
	}, 3000);
	function que(x) {
		return '<div class="sms-m out que" data-q="' + x.id + '">' + x.media.map(function (f, j) { return '<span class="sms-pic" data-id="' + x.id + '" data-n="' + j + '" data-type="' + E(f.type) + '">Loading…</span>'; }).join('') + (x.body ? '<div class="sms-b" dir="auto">' + K.text(x.body) + '</div>' : '') + '<div class="sms-st">' + ic('clock') + '<span class="sms-cd" data-at="' + x.at + '">' + say(x.at) + '</span></div><div class="sms-qa"><button type="button" data-a="qnow" data-id="' + x.id + '">Send now</button>' + (x.media.length ? '' : '<button type="button" data-a="qedit" data-id="' + x.id + '">Edit</button>') + '<button type="button" data-a="undo" data-id="' + x.id + '">Cancel</button></div></div>';
	}
	function qnow(id) { T.api('sms/todo', { method: 'POST', body: K.fd({ now: id }) }).then(function () { T.toast('Sent.'); K.load(); }).catch(K.err).then(function () { if (K.open()) K.thread(K.open()); }); }
	function setBox(v) { var t = ta(); if (!t) return; t.value = v; t.dispatchEvent(new Event('input', { bubbles: true })); }
	function qedit(id) { // back in the box with its time; the old one keeps waiting until the new one is saved
		var c = K.cur(), x = c && c.items.filter(function (y) { return String(y.id) === String(id); })[0], p = K.open(), t = ta(); if (!x || !t) return; var o = SQ[p]; SQ[p] = { at: Math.round(new Date(x.at) / 1000), id: id, keep: o && o.id ? o.keep : t.value }; setBox(x.body); strip(); t.focus(); t.setSelectionRange(t.value.length, t.value.length);
	}
	function strip() { // the chosen time, on top of the box
		var p = K.open(), s = SQ[p], b = $('.sms-in'), l = b && b.querySelector('.sms-pill'), o = l && l.querySelector('.sms-strip'), g = b && b.querySelector('.sms-send'); if (!l) return; if (o) o.remove(); b.classList.toggle('sq', !!s);
		if (s) { o = document.createElement('div'); o.className = 'sms-strip'; o.innerHTML = '<button type="button" data-a="qtime" title="Change the time"><span class="sms-cd" data-w="cap" data-at="' + new Date(s.at * 1000).toISOString() + '">' + cap(s.at * 1000) + '</span></button><button type="button" class="sms-ib" data-a="qoff" aria-label="' + (s.id ? 'Do not change this text' : 'Do not schedule') + '">' + ic('close') + '</button>'; l.insertBefore(o, l.firstChild); }
		if (g) { g.innerHTML = ic(s ? 'sched' : 'send'); g.setAttribute('aria-label', s ? 'Schedule' : 'Send'); g.title = s ? 'Schedule' : 'Send'; }
	}
	function qoff() { var p = K.open(), s = SQ[p]; if (!s) return; delete SQ[p]; if (s.id) { setBox(s.keep); T.toast('Nothing was changed. It is still scheduled.'); } strip(); var t = ta(); if (t) t.focus(); }
	function timed() { return !!SQ[K.open()]; }
	function sched() { // Send, with a time chosen
		var p = K.open(), s = SQ[p], t = ta(), pics = (K.add[p] || []).slice(), g = $('.sms-send'); if (!s || !t || s.busy || (!t.value.trim() && !pics.length)) return; s.busy = true; if (g) g.disabled = true;
		var o = K.fd({ kind: 'text', peer: p, at: s.at, body: t.value.trim() }); if (s.id) o.append('old', s.id); pics.forEach(function (y, i) { var a = /^(video|audio)/.exec(y.blob.type); o.append('pic[]', y.blob, a ? a[1] + '.mp4' : 'picture-' + (i + 1) + (y.blob.type === 'image/gif' ? '.gif' : '.jpg')); });
		T.api('sms/todo', { method: 'POST', body: o }).then(function () {
			pics.forEach(function (y) { URL.revokeObjectURL(y.url); }); K.add[p] = (K.add[p] || []).filter(function (y) { return pics.indexOf(y) < 0; }); delete SQ[p]; delete K.drafts[p]; if (K.open() === p && ta()) { setBox(s.keep || ''); K.thumbs(); strip(); K.thread(p, true); } else if (s.keep) K.drafts[p] = s.keep;
			if (K.store('cbs-later1')) T.toast(say(s.at * 1000) + '.'); else first(s.at);
		}).catch(function (y) { s.busy = false; K.err(y); }).then(function () { var b = $('.sms-send'); if (b) b.disabled = false; });
	}

	function later() {
		var p = K.open(), t = ta(); if (!t || !canLater()) return; shut(); t.blur();
		(times && Date.now() - times[0] < 6e4 ? Promise.resolve(times[1]) : T.api('sms/times')).then(function (l) {
			times = [Date.now(), l]; if (K.open() !== p) return; var z = function (n) { return (n < 10 ? '0' : '') + n; }, d0 = new Date(SQ[p] ? SQ[p].at * 1000 : Date.now() + 36e5), day = function (d) { return d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()); }, busy = false;
			var x = K.box('Schedule send', '<div class="one"><p>It goes out by itself, also when your phone is off.</p><div class="sms-tm">' + l.map(function (y) { var h = new Date(y.t * 1000).getHours(), tom = /^Tomorrow/.test(y.l); return '<button type="button" data-t="' + y.t + '">' + ic(/^In /.test(y.l) ? 'clock' : h >= 17 || h < 5 ? 'moon' : 'sun') + '<span>' + E((y.l === 'Tonight' ? 'Later tonight' : y.l) + ', ' + (tom ? y.s.replace(/^\w+, /, '') : y.s.replace(/^(\w+), /, '$1 '))) + '</span></button>'; }).join('') + '<button type="button" data-p="1">' + ic('cal') + '<span>Pick date and time</span></button></div>' + K.BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button></div></div>' +
				'<div class="two" hidden><label>Date<input type="date" min="' + day(new Date()) + '" value="' + day(d0) + '"></label><label>Time<input type="time" value="' + z(d0.getHours()) + ':' + z(d0.getMinutes()) + '"></label><p class="sms-cd2" aria-live="polite"></p><p class="sms-bad" role="alert" hidden></p><div class="row"><button type="button" class="done" data-p="0">Back</button><button type="submit" class="done">Set time</button></div></div>');
			var f = x[0], one = f.querySelector('.one'), two = f.querySelector('.two'), di = f.querySelector('[type=date]'), ti = f.querySelector('[type=time]'), get = function () { return new Date(di.value + 'T' + ti.value + ':00').getTime(); }, see = function () { var v = get(); two.querySelector('.sms-cd2').textContent = isNaN(v) ? '' : v <= Date.now() ? 'That time has passed.' : say(v); };
			f.classList.add('sms-lt'); di.oninput = ti.oninput = see; see();
			var go = function (at) {
				if (busy || !at) return; busy = true; T.api('sms/todo', { method: 'POST', body: K.fd({ kind: 'text', peer: p, at: at, check: 1 }) }).then(function () { // Shabbat, Yom Tov and past times are refused here already
					x[1](); SQ[p] = Object.assign(SQ[p] || {}, { at: at }); if (K.open() !== p) return; strip(); var n = ta(); if (n) n.focus();
				}).catch(function (y) { busy = false; [].forEach.call(f.querySelectorAll('.sms-bad'), function (b) { b.textContent = y.message; b.hidden = false; }); });
			};
			f.addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return; if (b.dataset.t) go(+b.dataset.t); if (b.dataset.p) { one.hidden = b.dataset.p === '1'; two.hidden = !one.hidden; [].forEach.call(f.querySelectorAll('.sms-bad'), function (q) { q.hidden = true; }); see(); } });
			f.addEventListener('submit', function (e) { e.preventDefault(); if (two.hidden) return; var v = get(); if (isNaN(v)) return; go(Math.round(v / 1000)); });
		}).catch(K.err);
	}
	function first(at) { // the first time only: what to expect
		K.store('cbs-later1', 1); K.box('Your text is scheduled', '<p><b>' + E(say(at * 1000)) + '.</b></p><p>It goes out by itself, also when the app is closed or your phone is off. Usually that is within a few seconds of the time you chose. Once in a while it can take up to 5 minutes longer.</p><p>Nothing is sent on Shabbat or Yom Tov. Until it goes out, you can change it, send it now or cancel it in the conversation.</p><div class="row"><button type="submit" class="done" data-d="x">Got it</button></div>')[0].addEventListener('submit', function (e) { e.preventDefault(); });
	}

	/* ---- a new conversation screen: drag to the left to see when each text came, like Google Messages ---- */
	function frame() {
		pan = null; if (cw) { cw.destroy(); cw = null; } app.classList.remove('has-pan', 'pan-find'); strip(); var l = $('.sms-log'), s = null; if (!l) return;
		l.addEventListener('touchstart', function (e) { s = e.touches.length === 1 && !e.target.closest('input, video, audio, .sms-pl') ? { x: e.touches[0].clientX, y: e.touches[0].clientY } : null; }, { passive: true });
		l.addEventListener('touchmove', function (e) { if (!s) return; var dx = e.touches[0].clientX - s.x, dy = e.touches[0].clientY - s.y; if (!s.on) { if (Math.abs(dy) > 10 && Math.abs(dy) >= Math.abs(dx)) { s = null; return; } if (dx > -14) return; s.on = true; l.classList.add('tms'); } l.style.setProperty('--tmx', Math.max(-76, Math.min(0, dx + 14)) + 'px'); }, { passive: true });
		var end = function () { if (s && s.on) { l.classList.remove('tms'); l.style.setProperty('--tmx', '0px'); } s = null; }; l.addEventListener('touchend', end); l.addEventListener('touchcancel', end);
	}

	/* ---- Trash ---- */
	function toTrash(o, words) { return T.api('sms/trash', { method: 'POST', body: K.fd(Object.assign({ 'do': 'put' }, o)) }).then(function (d) { K.badge(d.unread); T.toast(words, 'Undo', function () { T.api('sms/trash', { method: 'POST', body: K.fd({ 'do': 'back', peer: o.peer || d.peer, gone: d.gone }) }).then(function () { K.load(); if (K.open()) K.thread(K.open()); }).catch(K.err); }); return K.load(); }).catch(function (x) { K.err(x); K.load(); }); }
	function del(l, then) { K.ask1(l.length > 1 ? 'Delete ' + l.length + ' conversations?' : 'Delete this conversation?', 'The texts go to Trash for 30 days, and you can bring them back from there. Calls, voicemails and notes stay. Texts waiting to be sent are canceled.', 'Delete', function () { if (then) then(); toTrash({ peer: l.join(',') }, l.length > 1 ? 'Conversations moved to Trash.' : 'Conversation moved to Trash.'); }); }
	function delMsg(id) { toTrash({ id: id }, 'Moved to Trash.').then(function () { if (K.open()) K.thread(K.open()); }); }
	function trash() {
		var e = K.subPage('Trash', 'sms-trs'), L = [], op = null, see = {}, key = function (x) { return x.peer + '|' + x.gone; };
		var draw = function () {
			if (!e.isConnected) return; e.innerHTML = '<p class="nt">Texts stay here for 30 days and are then deleted by themselves.</p>' + (L.length ? '<div class="sms-card">' + L.map(function (x, i) { var k = key(x); return '<div class="tr1"><button type="button" class="sms-row" data-i="' + i + '" aria-expanded="' + (op === k) + '">' + K.av(x) + '<span class="sms-t"><b dir="auto">' + E(x.name || x.num) + '</b><span dir="auto">' + (x.out ? 'You: ' : '') + E(x.body.slice(0, 120)) + '</span><em>' + K.many(x.n, 'text', 'texts') + ' · ' + K.many(x.left, 'day', 'days') + ' left</em></span></button>' + (op === k ? '<div class="trm">' + (see[k] ? see[k].map(function (m) { return '<div class="sms-m ' + m.dir + '"><div class="sms-b" dir="auto">' + (m.body ? K.text(m.body) : 'Picture or file') + '</div><div class="sms-st">' + K.stamp(m.at) + '</div></div>'; }).join('') : '<p>Loading…</p>') + '</div><div class="tra"><button type="button" data-x="back" data-i="' + i + '">Restore</button><button type="button" class="r" data-x="forget" data-i="' + i + '">Delete forever</button></div>' : '') + '</div>'; }).join('') + '</div><button type="button" class="tre" data-x="empty">Empty Trash</button>' : '<p class="sms-none">Trash is empty.</p>');
		}, got = function (d) { L = d.items; draw(); }, act = function (o, words) { return T.api('sms/trash', { method: 'POST', body: K.fd(o) }).then(function (d) { got(d); T.toast(words); K.load(); }).catch(K.err); };
		e.onclick = function (v) {
			var b = v.target.closest('button'), x = b && L[+b.dataset.i], a = b && b.dataset.x; if (!b) return;
			if (a === 'empty') { K.ask1('Empty Trash?', 'Everything in Trash is deleted for good.', 'Delete forever', function () { act({ 'do': 'empty' }, 'Trash is empty.'); }); return; } if (!x) return;
			if (a === 'back') { act({ 'do': 'back', peer: x.peer, gone: x.gone }, 'Restored.'); return; } if (a === 'forget') { K.ask1('Delete forever?', 'These texts cannot be brought back.', 'Delete forever', function () { act({ 'do': 'forget', peer: x.peer, gone: x.gone }, 'Deleted for good.'); }); return; }
			var k = key(x); op = op === k ? null : k; draw(); if (op && !see[k]) T.api('sms/trash?peer=' + encodeURIComponent(x.peer) + '&gone=' + encodeURIComponent(x.gone)).then(function (d) { see[k] = d.items; draw(); }).catch(K.err);
		};
		T.api('sms/trash').then(got).catch(function (x) { if (e.isConnected) e.innerHTML = '<p>' + E(x.message) + '</p>'; });
	}

	/* ---- Settings → Display ---- */
	var TS = [[.85, 'Small'], [1, 'Regular'], [1.15, 'Large'], [1.3, 'Larger'], [1.5, 'Largest']], ZS = [[.85, 'Smallest'], [.93, 'Smaller'], [1, 'Regular'], [1.1, 'Bigger'], [1.2, 'Biggest']];
	function dispHtml() {
		var D = window.CBSDisplay.get(), ph = window.CBSDisplay.phone(), seg = function (k, l, v, f) { return '<div class="sms-seg" role="group">' + l.map(function (x, i) { return '<button type="button" data-dk="' + k + '" data-dv="' + x[0] + '" aria-pressed="' + (String(v) === String(x[0])) + '" aria-label="' + x[1] + '">' + f(x, i) + '</button>'; }).join('') + '</div>'; }, nm = function (l, v) { return (l.filter(function (x) { return x[0] === +v; })[0] || ['', ''])[1]; };
		return '<h3>Text size</h3><div class="sms-card"><div class="sms-pv" aria-hidden="true"><div class="sms-m in"><div class="sms-b">How are you?</div></div><div class="sms-m out"><div class="sms-b">Would you like to join us for Shabbos?</div></div></div>' +
			'<label class="sms-op"><span>Same as my phone<small>' + (ph ? 'Follows “Font size” in your phone’s settings.' + (ph !== 1 ? ' Now ' + Math.round(ph * 100) + '%.' : '') : 'This browser doesn’t tell the phone’s font size. You can choose one here.') + '</small></span><input type="checkbox" role="switch" data-dk="t"' + (D.t === 'phone' ? ' checked' : '') + '></label>' + (D.t === 'phone' ? '' : seg('t', TS, D.t, function (x, i) { return '<b style="font-size:' + (13 + i * 3) + 'px">A</b>'; }) + '<p class="sms-sgn">' + nm(TS, D.t) + '</p>') + '</div>' +
			(K.coarse() ? '<h3>Zoom</h3><div class="sms-card">' + seg('z', ZS, D.z, function (x, i) { return '<i style="width:' + (12 + i * 4) + 'px;height:' + (12 + i * 4) + 'px"></i>'; }) + '<p class="sms-sgn">' + nm(ZS, D.z) + '</p></div><p class="nt">Makes everything bigger or smaller, also buttons and pictures. “Regular” follows “Screen zoom” in your phone’s settings.</p>' : '') +
			'<h3>Light or dark</h3><div class="sms-card">' + [['phone', 'Same as my phone'], ['light', 'Light'], ['dark', 'Dark']].map(function (x) { return '<label class="sms-op"><span>' + x[1] + '</span><input type="radio" name="disp-th" data-dk="th" value="' + x[0] + '"' + (D.th === x[0] ? ' checked' : '') + '></label>'; }).join('') + '</div>' +
			'<h3>Color of my messages</h3><div class="sms-card"><div class="sms-cols" role="group">' + [['light', 'Light blue'], ['blue', 'Blue'], ['green', 'Green'], ['purple', 'Purple']].map(function (x) { return '<button type="button" data-dk="c" data-dv="' + x[0] + '" aria-pressed="' + (D.c === x[0]) + '"><i class="' + x[0] + '"></i><span>' + x[1] + '</span></button>'; }).join('') + '</div></div><p class="nt">These choices are for this device only.</p>';
	}
	function dispSet(el) { // a switch, choice or button of this page; true = it was ours
		var k = el && el.dataset && el.dataset.dk; if (!k) return false; var v = el.type === 'checkbox' ? (el.checked ? 'phone' : 1) : el.type === 'radio' ? el.value : el.dataset.dv; if ((k === 't' || k === 'z') && v !== 'phone') v = +v; window.CBSDisplay.set(k, v); K.settings(); return true;
	}
	function dispSay() { var D = window.CBSDisplay.get(); return D.t === 'phone' && D.z === 1 && D.th === 'phone' ? 'Same as your phone' : 'Text size, zoom and colors'; }

	return { plus: plus, emo: emo, later: later, shut: shut, pan: function () { return pan; }, que: que, qnow: qnow, qedit: qedit, qoff: qoff, timed: timed, sched: sched, canLater: canLater, whenIn: whenIn, frame: frame, watch: watch, del: del, delMsg: delMsg, trash: trash, dispHtml: dispHtml, dispSet: dispSet, dispSay: dispSay };
};
