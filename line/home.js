/* Chabad Line: Home, the lists of whom to call, a subject for every call, a person's page, reactions, voice messages, suggested replies. Server: home.php. */
window.CBSHome = function (K) {
	'use strict';
	var T = K.T, E = K.T.esc, ic = K.ic, H = null, bad = '', busy = false, sel = '', at = {}, PM = {}, sg = null, rec = null, lookUrl = '';
	function $(s) { return document.querySelector('#cbs-app ' + s); }
	function post(u, o) { return T.api('sms/' + u, { method: 'POST', body: K.fd(o) }); }
	function ln() { return K.line() || {}; }
	function day(d) { return !d ? '' : new Date(d + 'T12:00').toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' }); }

	/* ---- Home ---- */
	function load(quiet) { if (busy) return; busy = true; return T.api('sms/home').then(function (d) { busy = false; bad = ''; H = d; K.draw(); if (K.open() === 'today') today(); }).catch(function (x) { busy = false; if (!H) { bad = x.message; K.draw(); } else if (!quiet) K.err(x); }); }
	function all() { // one person can be on more lists: once in "Everyone for today", with every reason
		var o = [], by = {}; (H ? H.lists : []).forEach(function (l) { if (l.k === 'lapsed') return; l.items.forEach(function (x) { var y = by[x.peer]; if (y) { y.why += ' · ' + x.why; y.keys.push(x.key); return; } y = by[x.peer] = { peer: x.peer, name: x.name, num: x.num, why: x.why, keys: [x.key] }; o.push(y); }); }); return o;
	}
	function list(k) { if (k === 'all') return all(); var l = (H ? H.lists : []).filter(function (x) { return x.k === k; })[0]; return l ? l.items.map(function (x) { return { peer: x.peer, name: x.name, num: x.num, why: x.why, keys: [x.key], k: k }; }) : []; }
	function hit(x, q) { return !q || (K.label(x) + ' ' + x.num + ' ' + (x.why || x.body || '')).toLowerCase().indexOf(q.toLowerCase()) > -1; }
	function row(x, vm) { return '<button type="button" class="sms-row" data-hm="open" data-p="' + E(x.peer) + '">' + K.av(x) + '<span class="sms-t"><b dir="auto">' + E(K.label(x)) + '</b><span dir="auto">' + E(vm ? x.vm ? 'Voicemail' + (x.body ? ': ' + x.body : '') : 'Missed call' : x.body) + '</span></span><time>' + K.short(x.at) + '</time></button>'; }
	var more = {};
	function box1(k, ttl, l, vm, q) { l = l.filter(function (x) { return hit(x, q); }); var n = more[k] || q ? 100 : 3; if (!l.length) return ''; return '<h3 class="sms-sec">' + ttl + ' <i class="hm-n">' + l.length + '</i></h3><div class="sms-card hm-c">' + l.slice(0, n).map(function (x) { return row(x, vm); }).join('') + (l.length > n ? '<button type="button" class="sms-op hm-all" data-hm="more" data-k="' + k + '"><span>Show all ' + l.length + '</span></button>' : '') + '</div>'; }
	function tab(q) {
		if (!H) return '<p class="sms-none">' + (bad ? E(bad) : 'Loading…') + '</p>'; var a = all(), h = box1('t', 'Waiting for a reply', H.texts, false, q) + box1('c', 'Missed calls', H.calls, true, q);
		if (q) { var s = {}, f = a.concat(list('lapsed')).filter(function (x) { return hit(x, q) && !s[x.peer] && (s[x.peer] = 1); }); return (h + (f.length ? '<h3 class="sms-sec">To call</h3><div class="sms-card hm-c">' + f.slice(0, 50).map(function (x) { return row({ peer: x.peer, name: x.name, num: x.num, body: x.why, at: '' }).replace(/<time>.*<\/time>/, ''); }).join('') + '</div>' : '')) || '<p class="sms-none">Nothing found on this page.</p>'; }
		if (!h) h = '<p class="hm-ok">' + ic('check') + 'Everyone got an answer.</p>';
		var r = function (k, t, n, sub) { return '<button type="button" class="sms-op" data-hm="list" data-k="' + k + '"' + (n ? '' : ' disabled') + '><span>' + t + (sub ? '<small>' + sub + '</small>' : '') + '</span><b class="hm-b">' + n + '</b></button>'; };
		h += '<h3 class="sms-sec">To call today</h3><div class="sms-card">' + (a.length ? r('all', 'Everyone for today', a.length) : '') + H.lists.map(function (l) { return r(l.k, E(l.t), l.n, l.nop ? K.many(l.nop, 'more person has', 'more people have') + ' no phone number' : ''); }).join('') + (H.lists.length ? '' : '<p>' + (H.crm ? 'No one for today.' : 'Birthdays, gifts and new people show here when CiviCRM or Salesforce is connected.') + '</p>') + '</div>';
		if (H.err) h += '<p class="sms-none">' + E(H.err) + '</p>';
		if (H.nosubj) h += '<div class="sms-card hm-s"><button type="button" class="sms-op" data-hm="nosubj"><span>Calls without a subject<small>From the last 7 days</small></span><b class="hm-b">' + H.nosubj + '</b></button></div>'; return h;
	}

	/* ---- one person after another: #today ---- */
	function names() { return [['all', 'Everyone']].concat((H ? H.lists : []).filter(function (l) { return l.n; }).map(function (l) { return [l.k, l.t]; })); }
	function today() {
		var e = $('.hm-t') || K.subPage('To call', 'hm-t'); if (!H) { load(); return; } var n = names(); if (!n.some(function (x) { return x[0] === sel; })) sel = 'all'; if (sel === 'all' && !all().length && list('lapsed').length) sel = 'lapsed';
		var l = list(sel), i = 0; l.forEach(function (x, j) { if (x.peer === at[sel]) i = j; }); var x = l[i], h = '<div class="hm-f" role="group" aria-label="Lists">' + n.filter(function (y) { return list(y[0]).length; }).map(function (y) { return '<button type="button" data-hm="pick" data-k="' + y[0] + '" aria-pressed="' + (y[0] === sel) + '">' + E(y[1]) + ' ' + list(y[0]).length + '</button>'; }).join('') + '</div>';
		if (!x) { e.innerHTML = h + '<p class="hm-ok">' + ic('check') + 'You are done for today.</p>'; return; } var p = E(x.peer), next = l.slice(i + 1).concat(l.slice(0, i)), mine = x.keys.some(function (k) { return k.indexOf('mine|') === 0; });
		h += '<div class="sms-card hm-p">' + K.av(x) + '<h2 dir="auto">' + E(K.label(x)) + '</h2><p>' + E(x.why) + '</p><p>' + E(x.num) + '</p>' + K.acts(x) + '<div class="hm-d"><button type="button" class="big" data-hm="done" data-p="' + p + '">Done</button><button type="button" data-hm="skip" data-p="' + p + '">Skip for today</button></div>' + (mine ? '<button type="button" class="hm-l" data-hm="done" data-p="' + p + '">Remove from my call list</button>' : '') + '</div>';
		if (next.length) h += '<h3>Up next</h3><div class="sms-card hm-c">' + next.slice(0, 40).map(function (y) { return '<button type="button" class="sms-row" data-hm="at" data-p="' + E(y.peer) + '">' + K.av(y) + '<span class="sms-t"><b dir="auto">' + E(K.label(y)) + '</b><span dir="auto">' + E(y.why) + '</span></span></button>'; }).join('') + '</div>';
		e.innerHTML = h;
	}
	function mark(p, what) { // done or skipped, on every list this person was shown from
		var l = list(sel), i = -1; l.forEach(function (x, j) { if (x.peer === p) i = j; }); if (i < 0) return; var x = l[i], nx = l[i + 1] || l[0]; at[sel] = nx && nx.peer !== p ? nx.peer : ''; var old = JSON.stringify(H);
		H.lists.forEach(function (y) { var n = y.items.length; y.items = y.items.filter(function (z) { return x.keys.indexOf(z.key) < 0; }); y.n -= n - y.items.length; }); H.lists = H.lists.filter(function (y) { return y.n || y.nop; }); today(); K.draw(); var s = $('.hm-t'); if (s) s.scrollTop = 0;
		var go = function (d) { return Promise.all(x.keys.map(function (k) { return post('home', { 'do': d, key: k }); })); };
		go(what).then(function () { T.toast(K.label(x) + (what === 'done' ? ': done.' : ' comes back tomorrow.'), 'Undo', function () { go('undo').then(function () { at[sel] = p; load(); }).catch(K.err); }); }).catch(function (y) { H = JSON.parse(old); today(); K.draw(); K.err(y); });
	}

	/* ---- what a call was about ---- */
	function subs() { return String(ln().subjects || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean); }
	function chips(at1, now) { var l = subs(); if (now && l.indexOf(now) < 0) l.push(now); return '<div class="hm-q" role="group" aria-label="Subject of the call">' + l.map(function (s) { return '<button type="button" data-hm="subj" ' + at1 + ' data-s="' + E(s) + '" aria-pressed="' + (s === now) + '">' + E(s) + '</button>'; }).join('') + '<button type="button" data-hm="other" ' + at1 + '>Other…</button></div>'; }
	function needs(x) { return x.status === 'done' && !x.subj && (x.dir === 'cal' || x.dir === 'cin') && x.peer !== 'private' && Date.now() - new Date(x.at) < 6048e5; }
	function subj(z) { return z.status === 'done' && z.id && z.peer !== 'private' ? '<div class="hm-sj">' + chips('data-id="' + z.id + '"', z.subj || '') + '</div>' : ''; }
	function setSubj(d, s) { return post('subject', d.id ? { id: d.id, s: s } : { peer: d.p, s: s }).then(function (r) { K.list().forEach(function (x) { if (String(x.id) === String(r.id)) x.subj = r.subj; }); var c = K.cur(); if (c) (c.items || []).forEach(function (x) { if (String(x.id) === String(r.id)) x.subj = r.subj; }); if (d.p) { K.store('cbs-last', ''); K.ask(); } T.toast(r.subj ? 'Subject saved: ' + r.subj : 'Subject removed.'); K.calls(); K.redraw(); load(true); }); }
	function other(d) { var x = K.box('What was the call about?', '<label>Subject<input type="text" maxlength="60" dir="auto"></label>' + K.BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>'), f = x[0], i = f.querySelector('input'); i.focus(); f.addEventListener('submit', function (e) { e.preventDefault(); if (!i.value.trim()) return; setSubj(d, i.value.trim()).then(x[1]).catch(function (y) { var b = f.querySelector('.sms-bad'); b.textContent = y.message; b.hidden = false; }); }); }

	/* ---- a person's page ---- */
	function getP(p, cid) { PM[p] = PM[p] || {}; PM[p].t = Date.now(); T.api('sms/person?peer=' + encodeURIComponent(p) + (cid ? '&cid=' + cid : '')).then(function (d) { PM[p] = { d: d, t: Date.now() }; K.redraw(); }).catch(function (x) { PM[p] = { d: PM[p].d, bad: x.message, t: Date.now() }; K.redraw(); }); }
	function person(p) {
		var m = PM[p], d = m && m.d; if (!m || Date.now() - m.t > 3e5) setTimeout(function () { getP(p, d && d.cid); }, 0); if (!d) return '<p class="hm-w">' + E(m && m.bad ? m.bad : 'Loading giving, family and events…') + '</p>'; var P = E(p), sec = function (t, b) { return b ? '<h3 class="hm-h">' + t + '</h3><div class="sms-card hm-i">' + b + '</div>' : ''; }, li = function (a, b, x) { return '<div class="hm-r"><span dir="auto">' + a + '</span><span>' + b + '</span>' + (x || '') + '</div>'; }, h = '';
		if (!d.cid && d.who.length > 1) h += sec('More than one person has this number', d.who.map(function (w) { return '<button type="button" class="sms-op" data-hm="who" data-p="' + P + '" data-c="' + w.cid + '"><span dir="auto">' + E(w.name) + '</span></button>'; }).join(''));
		if (d.tags && d.tags.length) h += '<p class="hm-g">' + d.tags.map(function (t) { return '<span dir="auto">' + E(t) + '</span>'; }).join('') + '</p>';
		var g = d.gifts, e = d.edit; if (e) { var a = [e.street, [e.city, [e.state, e.zip].filter(Boolean).join(' ')].filter(Boolean).join(', ')].filter(Boolean).join(', '); h += sec('About', (e.job ? li('Job', E(e.job)) : '') + (e.birth ? li('Birthday', day(e.birth)) : '') + (e.email ? li('Email', '<a href="mailto:' + E(e.email) + '">' + E(e.email) + '</a>') : '') + (a ? li('Address', E(a)) : '') + '<button type="button" class="sms-op" data-hm="edit" data-p="' + P + '"><span>Edit details</span></button>'); }
		if (g) h += sec('Giving', li('<b>' + E(typeof g.sum === 'string' ? g.sum : '$' + g.sum) + '</b> in all', K.many(g.n, 'gift', 'gifts')) + (g.list || []).map(function (x) { return li(E(x.a) + (x.w ? '<small>' + E(x.w) + '</small>' : ''), day(x.d)); }).join('')); else if (d.cid) h += sec('Giving', '<p>No gifts yet.</p>');
		if (d.family && d.family.length) h += sec('Family and connections', d.family.map(function (x) { var t = '<span dir="auto">' + E(x.name) + '<small>' + E(x.how) + '</small></span>'; return x.peer && x.peer !== p ? '<button type="button" class="sms-op" data-hm="see" data-p="' + E(x.peer) + '">' + t + '</button>' : '<div class="hm-r">' + t + '</div>'; }).join(''));
		if (d.events && d.events.length) h += sec('Events', d.events.map(function (x) { return li(E(x.t) + '<small>' + E(x.s) + '</small>', day(x.d)); }).join(''));
		return h + '<button type="button" class="sms-line sms-ln" data-hm="mine" data-p="' + P + '">' + ic('call') + '<span>' + (d.mine ? 'Remove from my call list' : 'Add to my call list') + '</span></button><button type="button" class="sms-line sms-ln" data-hm="card" data-p="' + P + '">' + ic('person') + '<span>Save to phone’s contacts</span></button>';
	}
	function edit(p) {
		var d = PM[p].d, v = d.edit, F = [['first', 'First name', 'text'], ['last', 'Last name', 'text'], ['job', 'Job', 'text'], ['birth', 'Birthday', 'date'], ['email', 'Email', 'email'], ['street', 'Street address', 'text'], ['city', 'City', 'text'], ['state', 'State (2 letters)', 'text'], ['zip', 'ZIP code', 'text']]; if (d.org) F = F.slice(4);
		var x = K.box('Edit details', F.map(function (f) { return '<label>' + f[1] + '<input type="' + f[2] + '" name="' + f[0] + '" autocomplete="off" dir="auto" value="' + E(v[f[0]]) + '"' + (f[0] === 'state' ? ' maxlength="2"' : '') + '></label>'; }).join('') + '<p class="sms-hint">This is saved in your contacts system.</p>' + K.BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>'), f = x[0], s = f.querySelector('[type=submit]');
		f.noValidate = true; f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; var o = { peer: p, cid: d.cid }; Object.keys(v).forEach(function (k) { var i = f.elements[k]; o[k] = i ? i.value.trim() : v[k]; }); post('person', o).then(function (r) { PM[p] = { d: r, t: Date.now() }; x[1](); T.toast('Details saved.'); K.redraw(); K.load(); }).catch(function (y) { var b = f.querySelector('.sms-bad'); b.textContent = y.message; b.hidden = false; s.disabled = false; }); });
	}
	function vcard(p) {
		var d = PM[p] && PM[p].d, v = d && d.edit || {}, k = K.known(p), n = (d && d.name) || k.name || k.num, q = function (s) { return String(s || '').replace(/\\/g, '\\\\').replace(/\r?\n/g, '\\n').replace(/([,;])/g, '\\$1'); }, l = ['BEGIN:VCARD', 'VERSION:3.0', 'N:' + (v.first || v.last ? q(v.last) + ';' + q(v.first) : ';' + q(n)) + ';;;', 'FN:' + q(n), 'TEL;TYPE=CELL:' + p]; if (v.email) l.push('EMAIL:' + q(v.email)); if (v.birth) l.push('BDAY:' + v.birth); if (v.street || v.city) l.push('ADR;TYPE=HOME:;;' + [v.street, v.city, v.state, v.zip].map(q).join(';') + ';'); l.push('END:VCARD');
		var a = document.createElement('a'), u = URL.createObjectURL(new Blob([l.join('\r\n') + '\r\n'], { type: 'text/vcard' })); a.href = u; a.download = n.replace(/[^\p{L}\p{N} ]/gu, '').trim().replace(/ +/g, '-') + '.vcf'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 6e4);
	}

	/* ---- reactions ---- */
	function react(el, m) { K.pop(el, [['love', '❤️  Love'], ['like', '👍  Like'], ['ha', '😂  Haha'], ['wow', '‼️  Emphasize'], ['what', '❓  Question'], ['no', '👎  Dislike']].map(function (r) { return [r[1], function () { var p = K.open(); post('react', { id: m.id, r: r[0] }).then(function () { K.thread(p); load(true); }).catch(K.err); }]; })); }

	/* ---- above the box for writing: suggestions, saved replies, send later; and the microphone ---- */
	function tools(p) { if (!/^\+/.test(p)) return ''; var o = ln(), b = function (a, i, t) { return '<button type="button" data-hm="' + a + '">' + (i ? ic(i) : '') + t + '</button>'; }; sg = null; return '<div class="hm-sg" aria-live="polite"></div><div class="hm-q hm-tl">' + (+o.aikey && +o.suggest ? b('suggest', 'spark', 'Suggest replies') : '') + (+o.replies ? b('saved', '', 'Saved replies') : '') + (o.later === undefined || +o.later ? b('later', '', 'Send later') : '') + '</div>'; }
	function suggest(bt) {
		var p = K.open(), e = $('.hm-sg'); if (!e || sg === 1) return; sg = 1; bt.disabled = true; e.innerHTML = '<p>Thinking…</p>';
		post('suggest', { peer: p }).then(function (d) { if (K.open() !== p || !e.isConnected) return; e.innerHTML = d.replies.map(function (r) { return '<button type="button" data-hm="use" dir="auto">' + E(r) + '</button>'; }).join('') + '<button type="button" class="x" data-hm="nosg">Close</button>'; }).catch(function (x) { if (e.isConnected) e.innerHTML = ''; K.err(x); }).then(function () { sg = null; bt.disabled = false; });
	}
	function put(t) { var b = $('.sms-in textarea'); if (!b) return; b.value = t; K.drafts[K.open()] = t; K.grow(b); b.focus(); }
	function kind() { return window.MediaRecorder && ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg'].filter(function (t) { return MediaRecorder.isTypeSupported(t); })[0]; }
	function mic() { var k = kind(); return !!(k && navigator.mediaDevices && (+ln().av || k === 'audio/mp4')); }
	function record() {
		var p = K.open(); if (rec || !p) return; if ((K.add[p] || []).length) { T.toast('Send a voice message by itself, without pictures.'); return; }
		navigator.mediaDevices.getUserMedia({ audio: true }).then(function (st) {
			if (K.open() !== p) { st.getTracks().forEach(function (t) { t.stop(); }); return; } var m = new MediaRecorder(st, { mimeType: kind(), audioBitsPerSecond: 32000 }), c = [], e = document.createElement('div'), t0 = Date.now(), keep = false, tm; e.className = 'hm-rec'; e.setAttribute('role', 'group'); e.innerHTML = '<i></i><b>0:00</b><button type="button" data-v="x">Cancel</button><button type="button" class="big" data-v="ok">Done</button>'; $('.sms-in').before(e); $('.sms-in').hidden = true;
			var end = function (k) { keep = k; clearInterval(tm); if (m.state !== 'inactive') m.stop(); }; rec = end; tm = setInterval(function () { var s = Math.floor((Date.now() - t0) / 1000); e.querySelector('b').textContent = Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); if (K.open() !== p || !e.isConnected) end(false); else if (s >= 119) end(true); }, 250);
			m.ondataavailable = function (x) { if (x.data.size) c.push(x.data); }; m.onstop = function () { rec = null; st.getTracks().forEach(function (t) { t.stop(); }); e.remove(); var i = $('.sms-in'); if (i && K.open() === p) i.hidden = false; if (!keep || !c.length) return; var b = new Blob(c, { type: m.mimeType.split(';')[0] }); K.add[p] = [{ blob: b, url: URL.createObjectURL(b) }]; if (K.open() === p) { K.thumbs(); K.grow($('.sms-in textarea')); } };
			e.onclick = function (x) { var v = x.target.dataset.v; if (v) end(v === 'ok'); }; m.start(1000); e.querySelector('.big').focus();
		}).catch(function () { T.toast('The microphone is not allowed. You can allow it in your phone’s or browser’s settings.'); });
	}

	/* ---- everyone coming to an event ---- */
	function event() {
		T.api('sms/event').then(function (l) {
			if (!l.length) { T.toast('There are no events coming up in your contacts system.'); return; }
			var x = K.box('Text everyone coming', '<div class="sms-card in">' + l.map(function (v, i) { return '<label class="sms-op"><span dir="auto">' + E(v.name) + '<small>' + day(v.at) + ' · ' + (v.n === v.of ? K.many(v.n, 'person', 'people') : v.n + ' of ' + v.of + ' can get a text') + '</small></span><input type="radio" name="ev" value="' + E(v.id) + '"' + (v.n ? '' : ' disabled') + '></label>'; }).join('') + '</div><label class="sms-op sms-agree"><span>They agreed to get texts from Chabad<small>For example, on the sign-up form.</small></span><input type="checkbox" name="ok"></label><p class="sms-hint">You write the text on the next page. Nothing is sent yet.</p>' + K.BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Next</button></div>'), f = x[0], s = f.querySelector('[type=submit]');
			f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; var b = f.querySelector('.sms-bad'), v = f.querySelector('[name=ev]:checked'), say = function (t) { b.textContent = t; b.hidden = false; s.disabled = false; }; if (!v) { say('Please choose an event.'); return; } s.disabled = true; post('event', { id: v.value, ok: f.elements.ok.checked ? 1 : 0 }).then(function (d) { x[1](); K.to('#groups/' + d.id); }).catch(function (y) { say(y.message); }); });
		}).catch(K.err);
	}

	/* ---- Settings ---- */
	function setHtml(sw) {
		var o = ln(), op = function (d, t, s) { return '<button type="button" class="sms-op" data-d="' + d + '"><span>' + t + (s ? '<small>' + s + '</small>' : '') + '</span></button>'; };
		return '<h3>Suggested replies</h3><div class="sms-card">' + (+o.aikey ? sw('suggest', +o.suggest, 'Suggest replies', 'A button over the box for writing. You choose, change and send; nothing is sent by itself.') + op('nokey', 'Remove my Claude key') : op('aikey', 'Add my Claude key', 'Claude reads the last 20 messages of that one conversation, only when you tap the button, and suggests three replies.')) + '</div><p class="nt">It uses your own Claude account, usually 1¢ or 2¢ each time. Anthropic keeps what is sent for 30 days.</p>' +
			'<h3>Let an AI assistant look</h3><div class="sms-card">' + (lookUrl ? '<div class="sms-op sms-tx"><label>The address, shown only now<input type="text" readonly id="hm-url" value="' + E(lookUrl) + '"></label><button type="button" data-d="copylook">Copy</button></div>' : '') + (+o.look ? op('look', 'Make a new address', 'The old one stops working.') + op('nolook', 'Turn off', 'The assistant can’t look anymore.') : op('look', 'Turn on', 'You get a private address to add in Claude or ChatGPT as a connector.')) + '</div><p class="nt">The assistant can see who is waiting, whom to call, people’s details and conversations. It can’t send, call or change anything. Whoever has the address can see the same, so keep it private.</p>';
	}
	function set(b) {
		var got = function (d) { K.line(d); K.settings(); };
		if (b === 'aikey') { var x = K.box('Add your Claude key', '<ol class="gv-s"><li><a href="https://platform.claude.com/settings/keys" target="_blank" rel="noopener">Open the Claude Console</a> and sign in. This is separate from a Claude subscription and needs a little credit.</li><li>Create a key and paste it here.</li></ol><label>Key<input type="password" autocomplete="off" spellcheck="false" placeholder="sk-ant-…"></label>' + K.BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Check and save</button></div>'), f = x[0], s = f.querySelector('[type=submit]'); f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; post('ai', { 'do': 'key', key: f.querySelector('input').value.trim() }).then(function (d) { x[1](); got(d); T.toast('Suggested replies are on.'); }).catch(function (y) { var q = f.querySelector('.sms-bad'); q.textContent = y.message; q.hidden = false; s.disabled = false; }); }); return true; }
		if (b === 'nokey') { K.ask1('Remove your Claude key?', 'The “Suggest replies” button goes away. You can add a key again later.', 'Remove', function () { post('ai', { 'do': 'nokey' }).then(got).catch(K.err); }); return true; }
		if (b === 'look') { var go = function () { post('ai', { 'do': 'look' }).then(function (d) { lookUrl = d.url; got(d); }).catch(K.err); }; if (+ln().look) K.ask1('Make a new address?', 'The old address stops working right away.', 'Make new', go); else go(); return true; }
		if (b === 'nolook') { post('ai', { 'do': 'nolook' }).then(function (d) { lookUrl = ''; got(d); T.toast('Turned off.'); }).catch(K.err); return true; }
		if (b === 'copylook') { navigator.clipboard.writeText(lookUrl).then(function () { T.toast('Copied.'); }).catch(function () { var i = document.getElementById('hm-url'); i.focus(); i.select(); }); return true; }
		return false;
	}

	function click(b) {
		var d = b.dataset, a = d.hm, p = d.p;
		if (a === 'open') K.go(p); if (a === 'rx') react(b, { id: d.id }); if (a === 'more') { more[d.k] = 1; K.draw(); } if (a === 'list') { sel = d.k; at = {}; if (K.open() === 'today') today(); else K.to('#today'); } if (a === 'nosubj') K.nosubj();
		if (a === 'pick') { sel = d.k; today(); } if (a === 'at') { at[sel] = p; today(); $('.hm-t').scrollTop = 0; } if (a === 'done' || a === 'skip') mark(p, a);
		if (a === 'subj') setSubj(d, b.getAttribute('aria-pressed') === 'true' ? '' : d.s).catch(K.err); if (a === 'other') other({ id: d.id, p: p });
		if (a === 'who') getP(p, d.c); if (a === 'edit') edit(p); if (a === 'card') vcard(p); if (a === 'see') location.hash = '#i/' + encodeURIComponent(p);
		if (a === 'mine') { var on = PM[p].d.mine ? 0 : 1; post('home', { 'do': 'mine', peer: p, on: on }).then(function () { PM[p].d.mine = on; K.redraw(); T.toast(on ? 'Added to your call list, on Home.' : 'Removed from your call list.'); load(true); }).catch(K.err); }
		if (a === 'suggest') suggest(b); if (a === 'use') { put(b.textContent); $('.hm-sg').innerHTML = ''; } if (a === 'nosg') $('.hm-sg').innerHTML = ''; if (a === 'saved') K.replyPop(b); if (a === 'later') K.timeDlg('text', K.open()); if (a === 'mic') record();
	}
	return { tab: tab, load: load, click: click, today: today, subj: subj, needs: needs, chips: chips, person: person, react: react, tools: tools, mic: mic, event: event, set: set, setHtml: setHtml };
};
