/* Chabad Line: follow-ups, people we have not been in touch with, a goal, search in everything, what happened on a call, changes, private conversations. Server: community.php. */
window.CBSPeople = function (K) {
	'use strict';
	var T = K.T, E = K.T.esc, ic = K.ic, F = null, view = 'open', A = null, ad = 60, as = 'all', pick = {};
	function $(s) { return document.querySelector('#cbs-app ' + s); }
	function post(u, o) { return T.api('sms/' + u, { method: 'POST', body: K.fd(o) }); }
	function ln() { return K.line() || {}; }
	function day(iso) { var d = new Date(iso), n = Math.round((new Date(d.toDateString()) - new Date(new Date().toDateString())) / 864e5); return n === 0 ? 'Today' : n === 1 ? 'Tomorrow' : n === -1 ? 'Yesterday' : d.toLocaleDateString([], n > 1 && n < 7 ? { weekday: 'long' } : { month: 'short', day: 'numeric', year: d.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' }); }
	function ago(t) { var n = Math.floor((Date.now() / 1000 - t) / 86400); return n < 1 ? 'today' : n < 60 ? K.many(n, 'day', 'days') + ' ago' : Math.round(n / 30) + ' months ago'; }
	var EV = [[0, 'Once'], [7, 'Every week'], [14, 'Every 2 weeks'], [30, 'Every month'], [91, 'Every 3 months'], [182, 'Every half year'], [365, 'Every year']];

	/* ---- follow-ups: #follow ---- */
	function what(x) { return x.title || x.k; }
	function fuRow(x, home) {
		var sub = [x.name || x.num ? what(x) : '', x.priv && home ? '' : x.note ? x.note.split('\n')[0].slice(0, 90) : ''].filter(Boolean).join(' · '), wh = x.st === 'done' ? 'Done ' + day(x.done).toLowerCase() : [x.due ? day(x.due) : '', x.every ? (EV.filter(function (e) { return e[0] === x.every; })[0] || [0, 'every ' + x.every + ' days'])[1].toLowerCase() : ''].filter(Boolean).join(', ');
		if (home && x.priv) sub = 'Private';
		return '<div class="hm-x"><button type="button" class="sms-row" data-cm="edit" data-id="' + x.id + '">' + K.av({ peer: x.peer || 'f' + x.id, name: x.name || what(x), num: x.num }) + '<span class="sms-t"><b dir="auto">' + E(x.name || x.num || (home && x.priv ? 'Private follow-up' : what(x))) + '</b><span dir="auto">' + E(sub) + '</span>' + (wh ? '<span class="hm-tr">' + E(wh) + (x.priv && !home ? ' · Private' : '') + '</span>' : x.priv && !home ? '<span class="hm-tr">Private</span>' : '') + '</span></button>' + (x.st === 'done' ? '<button type="button" class="hm-un" data-cm="back" data-id="' + x.id + '">Bring back</button>' : '<button type="button" class="sms-ib hm-ck" data-cm="done" data-id="' + x.id + '" aria-label="Done: ' + E(x.name || what(x)) + '" title="Done">' + ic('check') + '</button>') + '</div>';
	}
	function follow(quiet) {
		var e = $('.cm-fu') || K.subPage('Follow-ups', 'cm-fu'); if (F && !quiet) fuDraw(); return T.api('sms/follow').then(function (d) { F = d; if (e.isConnected) fuDraw(); }).catch(function (x) { if (e.isConnected && !F) e.innerHTML = '<p class="hm-w">' + E(x.message) + '</p>'; });
	}
	function fuDraw() {
		var e = $('.cm-fu'); if (!e || !F) return; var l = F.open, now = l.filter(function (x) { return x.now; }), lt = l.filter(function (x) { return !x.now; }), sec = function (t, a) { return a.length ? '<h3>' + t + '</h3><div class="sms-card hm-c">' + a.map(function (x) { return fuRow(x); }).join('') + '</div>' : ''; };
		e.innerHTML = '<div class="hm-f" role="group" aria-label="Show">' + [['open', 'Open ' + l.length], ['done', 'Done']].map(function (v) { return '<button type="button" data-cm="view" data-k="' + v[0] + '" aria-pressed="' + (view === v[0]) + '">' + v[1] + '</button>'; }).join('') + '</div>' +
			(view === 'done' ? sec('Done lately', F.done) || '<p class="hm-w">Nothing yet.</p>' : (sec('Now', now) + sec('Coming up', lt) || '<p class="hm-ok">' + ic('check') + 'Nothing to follow up.</p>') + '<button type="button" class="hm-l cm-add" data-cm="add">' + ic('plus') + 'Add a follow-up</button><p class="nt">For whatever must not be forgotten: a mezuzah, a visit, a call. You get a notification when it is time, never on Shabbat or Yom Tov.</p>');
	}
	function find(id) { return (F ? F.open.concat(F.done) : []).concat(K.home() && K.home().fu ? K.home().fu.now : []).filter(function (x) { return String(x.id) === String(id); })[0]; }
	function pad(n) { return ('0' + n).slice(-2); }
	function dlg(x) { // a new one ({peer, name}) or one that is there
		x = x || {}; var d = x.due ? new Date(x.due) : null, kinds = F ? F.kinds : null; if (!kinds) { T.api('sms/follow').then(function (r) { if (!r || !r.kinds) throw new Error('This could not be opened. Please try again.'); F = r; dlg(x); }).catch(K.err); return; }
		var b = K.box(x.id ? 'Follow-up' : 'New follow-up', (x.peer ? '<p dir="auto">' + E(x.name || '') + (x.num ? (x.name ? ', ' : '') + E(x.num) : '') + '</p>' : '<label>Name<input name="name" maxlength="190" autocomplete="off" autocapitalize="words" dir="auto" value="' + E(x.name || '') + '"></label><label>Phone number, if you have it<input name="peer" type="tel" autocomplete="off"></label>') +
			'<label>About<select name="kind">' + Object.keys(kinds).map(function (k) { return '<option value="' + k + '"' + ((x.kind || 'call') === k ? ' selected' : '') + '>' + E(kinds[k]) + '</option>'; }).join('') + '</select></label><label>What to do<input name="title" maxlength="190" autocomplete="off" dir="auto" placeholder="For example: check the front door mezuzah" value="' + E(x.title || '') + '"></label><label>Note<textarea name="note" rows="3" maxlength="4000" dir="auto">' + E(x.note || '') + '</textarea></label>' +
			'<div class="cm-2"><label>Day<input type="date" name="day" value="' + (d ? d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) : '') + '"></label><label>Time<input type="time" name="time" value="' + (d ? pad(d.getHours()) + ':' + pad(d.getMinutes()) : ln().morning || '10:00') + '"></label></div><label>Repeat<select name="every">' + EV.concat(x.every && !EV.some(function (v) { return v[0] === x.every; }) ? [[x.every, 'Every ' + x.every + ' days']] : []).map(function (v) { return '<option value="' + v[0] + '"' + ((x.every || 0) === v[0] ? ' selected' : '') + '>' + v[1] + '</option>'; }).join('') + '</select></label>' +
			'<label class="sms-op sms-agree"><span>Private<small>Not in notifications, not on the call screen, never sent to AI.</small></span><input type="checkbox" name="priv"' + (x.priv ? ' checked' : '') + '></label>' + K.BAD + '<div class="row">' + (x.id ? '<button type="button" class="done" data-v="del">Delete</button>' : '') + '<button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>'), f = b[0], s = f.querySelector('[type=submit]'), bad = f.querySelector('.sms-bad');
		if (x.id && x.peer) { var p = document.createElement('div'); p.className = 'cm-to'; p.innerHTML = '<button type="button" data-v="call">' + ic('call') + 'Call</button><button type="button" data-v="msg">' + ic('chat') + 'Message</button>'; f.querySelector('p').after(p); }
		f.noValidate = true; f.addEventListener('click', function (e) { var v = e.target.closest('[data-v]'); if (!v) return; v = v.dataset.v; if (v === 'call') { b[1](); K.dial(x.peer); } if (v === 'msg') { b[1](); K.go(x.peer); } if (v === 'del') { b[1](); act('del', x.id).then(function () { T.toast('Deleted.'); }); } });
		f.addEventListener('submit', function (e) {
			e.preventDefault(); if (s.disabled) return; s.disabled = true; var g = function (n) { return f.elements[n] ? f.elements[n].value.trim() : ''; }, due = g('day') ? Math.round(new Date(g('day') + 'T' + (g('time') || '10:00')) / 1000) : 0;
			post('follow', { 'do': x.id ? 'edit' : 'add', id: x.id || 0, peer: x.peer || g('peer'), name: x.peer ? x.name || '' : g('name'), kind: g('kind'), title: g('title'), note: g('note'), due: due, every: g('every'), priv: f.elements.priv.checked ? 1 : 0 }).then(function (r) { b[1](); T.toast('Saved.'); fresh(r); }).catch(function (y) { bad.textContent = y.message; bad.hidden = false; s.disabled = false; });
		});
	}
	function fresh(r) { if (K.home() && r && r.now) { K.home().fu = { now: r.now, later: r.later }; K.draw(); } if (K.open() === 'follow') follow(true); else F = F && Object.assign(F, {}); K.redraw(); }
	function act(d, id, o) { return post('follow', Object.assign({ 'do': d, id: id }, o || {})).then(function (r) { fresh(r); return r; }).catch(function (x) { K.err(x); throw x; }); }
	function home(q) { // on Home: what is due
		var h = K.home(), f = h && h.fu; if (!f) return ''; var l = f.now.filter(function (x) { return !q || ((x.name || '') + ' ' + x.num + ' ' + what(x) + (x.priv ? '' : ' ' + x.note)).toLowerCase().indexOf(q.toLowerCase()) > -1; }); if (!l.length) return '';
		return '<h3 class="sms-sec">Follow-ups</h3><div class="sms-card hm-c">' + l.slice(0, q ? 50 : 3).map(function (x) { return fuRow(x, true); }).join('') + (l.length > 3 && !q || f.later && !q ? '<button type="button" class="sms-op hm-all" data-cm="all"><span>' + (l.length > 3 ? 'Show all ' + l.length : K.many(f.later, 'more', 'more') + ' coming up') + '</span></button>' : '') + '</div>';
	}

	/* ---- not in touch: #apart ---- */
	function apart() {
		var e = $('.cm-ap') || K.subPage('Not in touch', 'cm-ap'), n = ad + as; e.innerHTML = apTop() + '<p class="hm-w">Loading…</p>'; T.api('sms/apart?days=' + ad + '&src=' + as).then(function (d) { if (n !== ad + as || !e.isConnected) return; A = d; pick = {}; apDraw(); }).catch(function (x) { if (e.isConnected) e.innerHTML = apTop() + '<p class="hm-w">' + E(x.message) + '</p>'; });
	}
	function apTop() {
		return '<div class="hm-f" role="group" aria-label="For how long">' + [[30, '30 days'], [60, '60 days'], [90, '90 days'], [180, 'Half a year'], [365, 'A year']].map(function (v) { return '<button type="button" data-cm="days" data-k="' + v[0] + '" aria-pressed="' + (ad === v[0]) + '">' + v[1] + '</button>'; }).join('') + '</div>' + (A && A.srcs && A.srcs.length ? '<label class="cm-src">From<select data-cms="src"><option value="all">Everyone</option>' + A.srcs.filter(function (s) { return s.id !== 'all' && s.n; }).map(function (s) { return '<option value="' + E(s.id) + '"' + (as === s.id ? ' selected' : '') + '>' + E(s.l) + '</option>'; }).join('') + '</select></label>' : '');
	}
	function apDraw() {
		var e = $('.cm-ap'); if (!e || !A) return; var n = Object.keys(pick).length, mine = {}; A.mine.forEach(function (p) { mine[p] = 1; }); var y = e.scrollTop;
		e.innerHTML = apTop() + '<p class="hm-stt">' + (A.n ? K.many(A.n, 'person', 'people') + (A.n > A.items.length ? '. The first ' + A.items.length + ':' : '') : 'You were in touch with everyone here.') + '</p>' + (A.items.length ? '<div class="sms-card hm-c">' + A.items.map(function (x) { var on = pick[x.peer]; return '<div class="hm-x"><button type="button" class="sms-row" data-cm="see" data-p="' + E(x.peer) + '">' + K.av(x) + '<span class="sms-t"><b dir="auto">' + E(x.name || x.num) + '</b><span>' + (x.at ? E(x.how) + ' ' + ago(x.at) : 'Never, as far as this app knows') + '</span></span></button>' + (mine[x.peer] ? '<span class="cm-in">On your list</span>' : '<button type="button" class="sms-ib hm-ck cm-pk" data-cm="pick" data-p="' + E(x.peer) + '" aria-pressed="' + !!on + '" aria-label="Choose ' + E(x.name || x.num) + '">' + ic(on ? 'check' : 'plus') + '</button>') + '</div>'; }).join('') + '</div>' : '') +
			'<p class="nt">A text you wrote or a call where you spoke counts. Group texts and calls without an answer do not. ' + (A.nop ? K.many(A.nop, 'more person here has', 'more people here have') + ' no phone number in ' + E(K.C.crm || 'your contacts system') + '. ' : '') + (A.since ? 'This app knows your calls and texts since ' + new Date(A.since * 1000).toLocaleDateString([], { month: 'long', day: 'numeric', year: 'numeric' }) + '.' : '') + '</p>' + (n ? '<div class="cm-bar"><button type="button" class="hm-l" data-cm="tocall">Add ' + K.many(n, 'person', 'people') + ' to my call list</button></div>' : ''); e.scrollTop = y;
	}

	/* ---- a goal of people to reach ---- */
	function goal() { var g = K.home() && K.home().goal; if (!g) return ''; var p = Math.min(100, Math.round(g[1] / g[0] * 100)); return '<button type="button" class="cm-goal" data-cm="goal"><span>' + (g[1] >= g[0] ? 'You reached your goal: ' : '') + '<b>' + g[1] + ' of ' + g[0] + '</b> people ' + (g[2] === 'week' ? 'this week' : 'today') + '</span><i><s style="width:' + p + '%"></s></i></button>'; }
	function goalDlg() {
		var o = ln(), b = K.box('A goal', '<p>How many different people you want to speak with or text, one by one.</p><div class="cm-2"><label>People<input type="number" name="n" inputmode="numeric" min="0" max="200" value="' + (+o.goal || '') + '" placeholder="0"></label><label>Every<select name="per"><option value="day">Day</option><option value="week"' + (o.goalper === 'week' ? ' selected' : '') + '>Week</option></select></label></div><p class="sms-hint">0 means no goal.</p>' + K.BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>'), f = b[0];
		f.addEventListener('submit', function (e) { e.preventDefault(); post('line', { k: 'goalper', v: f.elements.per.value }).then(function () { return post('line', { k: 'goal', v: f.elements.n.value || 0 }); }).then(function (d) { K.line(d); b[1](); K.settings(); K.reload(); }).catch(function (x) { var y = f.querySelector('.sms-bad'); y.textContent = x.message; y.hidden = false; }); });
	}

	/* ---- numbers about people, for Activity ---- */
	function stats(d) {
		var r = d.rel; if (!r) return ''; var row = function (t, s, v, a) { return '<' + (a ? 'button type="button" data-cm="' + a[0] + '"' + (a[1] ? ' data-k="' + a[1] + '"' : '') : 'div') + ' class="sms-op gv-r"><span>' + t + (s ? '<small>' + s + '</small>' : '') + '</span><strong>' + v + '</strong></' + (a ? 'button' : 'div') + '>'; }, m = r.reply;
		return '<h3>People</h3><div class="sms-card">' + row('People you spoke with or texted', 'One by one, without group texts', r.met.toLocaleString()) + (r['new'] ? row('First time in touch', '', r['new']) : '') + (m === null ? '' : row('Usual time until you answer a text', 'Half of the answers were faster', m < 1 ? 'Under a minute' : m < 60 ? m + ' min' : m < 2880 ? Math.round(m / 60) + ' hr' : Math.round(m / 1440) + ' days')) + (r.gave ? row('Donors you were in touch with after their gift', '', r.thanked + ' of ' + r.gave) : '') + (r.gnew ? row('First gifts', 'With a call or text from you after it', r.gnewt + ' of ' + r.gnew) : '') + (r.fdone || r.fopen ? row('Follow-ups done', r.fopen + ' open', r.fdone, ['all']) : '') + '</div><h3>Not in touch</h3><div class="sms-card">' + [30, 60, 90].map(function (n) { return row('For ' + n + ' days or more', '', r.apart[n].toLocaleString(), ['apart', n]); }).join('') + '</div>';
	}

	/* ---- search in texts, voicemails and notes, under the conversations ---- */
	var fq = '', ft = 0, fr = null, fk = '';
	function search(q) { // gives what is known now; more is drawn when it comes
		q = q.trim(); if (q.length < 2) { fq = ''; return ''; } var key = q + '|' + fk; if (fq !== key) { fq = key; fr = null; clearTimeout(ft); ft = setTimeout(function () { T.api('sms/find?q=' + encodeURIComponent(q) + '&k=' + fk).then(function (d) { if (fq === key) { fr = d.items; K.list2(); } }).catch(function () { if (fq === key) { fr = []; K.list2(); } }); }, 300); }
		var ks = [['', 'Everything'], ['text', 'Texts'], ['vm', 'Voicemails']].concat(K.C.staff ? [] : [['note', 'Notes'], ['rem', 'Reminders']]), h = '<h3 class="sms-sec">In what was said</h3><div class="hm-f cm-f" role="group" aria-label="Search in">' + ks.map(function (k) { return '<button type="button" data-cm="fk" data-k="' + k[0] + '" aria-pressed="' + (fk === k[0]) + '">' + k[1] + '</button>'; }).join('') + '</div>';
		if (!fr) return h + '<p class="sms-none">Searching…</p>'; var mark = function (s) { var i = s.toLowerCase().indexOf(q.toLowerCase()); return i < 0 ? E(s) : E(s.slice(0, i)) + '<mark>' + E(s.slice(i, i + q.length)) + '</mark>' + E(s.slice(i + q.length)); };
		return h + (fr.length ? fr.map(function (x) { return '<button type="button" class="sms-row" data-cm="' + (x.fu ? 'all' : 'hit') + '" data-p="' + E(x.peer) + '">' + K.av(x) + '<span class="sms-t"><b dir="auto">' + E(x.name || x.num || 'Follow-up') + '</b><span dir="auto">' + mark(x.body) + '</span><span class="hm-tr">' + E(x.k) + '</span></span><time>' + K.short(x.at) + '</time></button>'; }).join('') : '<p class="sms-none">Nothing found in what was said.</p>');
	}

	/* ---- what happened ---- */
	function lines(l, no, pg) { var last = ''; return '<div class="' + (pg ? 'sms-card cm-lg' : 'sd-b') + '">' + (l.map(function (x) { var s = K.stamp(x.at).split(' · '), h = s[0] !== last ? '<h4 class="oa-d">' + E(s[0]) + '</h4>' : ''; last = s[0]; return h + '<p class="oa-l"><span dir="auto">' + E(x.what) + (x.name ? ': ' + E(x.name) : '') + (x.who && x.k !== 'call' ? '<small class="cm-w">' + E(x.who) + '</small>' : '') + '</span><small>' + E(s[1]) + '</small></p>'; }).join('') || '<p>' + no + '</p>') + '</div>' + (pg ? '' : '<div class="row"><button type="button" class="done" data-d="x">Done</button></div>'); }
	function story(id) { T.api('sms/log?call=' + id).then(function (l) { l.forEach(function (x) { x.k = 'call'; }); K.box('What happened on this call', lines(l, 'Nothing was written down for this call.')); }).catch(K.err); }
	function changes() { var e = K.subPage('Log of changes', 'cm-chg'); T.api('sms/log').then(function (l) { if (e.isConnected) e.innerHTML = lines(l, 'No changes yet.', 1) + '<p class="nt">Your settings and the Call Flow, the last 90 days.</p>'; }).catch(function (x) { if (e.isConnected) e.innerHTML = '<p>' + E(x.message) + '</p>'; }); }

	/* ---- a call as it happens: #call/<id>, opened from the notification ---- */
	var lvT = 0, lvH = null, lvD = null; // lvH: listening along, lvD: the call on the screen
	function call(id) {
		clearTimeout(lvT); var e = K.subPage('Call', 'cm-call'), was = '', d = null;
		function clock() { var c = e.querySelector('.lv-c'); if (c && d) { var s = Math.max(0, Math.round((Date.now() - new Date(d.at)) / 1000)); c.textContent = Math.floor(s / 60) + ':' + pad(s % 60); } }
		/* what they hear: one part at a time, and the words move along with the voice; Listen along plays the same sounds here at the same moment */
		var skew = 0, hk = '', sec = '', W = [], wi = -2, AF = { press: 'Waiting for them to press a number', ring: 'Ringing…', rec: 'The beep. They can leave a message now.' };
		function where() { // [which sound, seconds into it]
			var h = d && d.hear; if (!h) return null; var s = Date.now() / 1000 + skew - h.t - 1.2, i = 0; while (i < h.l.length && s >= h.l[i][1]) s -= h.l[i++][1]; return [i, Math.max(0, s)];
		}
		function part(p, i) { for (var k = 0; k < p.length; k++) if (i < p[k][2] + p[k][3]) return k; return p.length; }
		function left(s) { return s[1] === 'x' ? 'Hung up' : s[1] === 'a' ? 'Was picked up' : s[1] === 'v' ? 'Went to voicemail' : 'Pressed ' + E(s[1].slice(1)); }
		function words(a, n) { // every word of sounds a to a+n, with the second it is said; estimated from its length when the time is not known
			var o = []; for (var k = a; k < a + n && k < d.hear.l.length; k++) { var x = d.hear.l[k], w = x[0].split(/\s+/).filter(Boolean), t = x[3] && x[3].length === w.length ? x[3] : null, all = w.join(' ').length || 1, r = 0; w.forEach(function (y, i) { o.push([k, t ? t[i] : x[1] * .94 * r / all, y]); r += y.length + 1; }); } return o;
		}
		function said() { // the voicemail while they leave it: new words come in blue
			var w = d.say[0].split(/\s+/).filter(Boolean), on = d.say[1] === 1 && d.live, n; if (d.say[0] !== sayT) { sayP = sayN; sayN = w.length; sayT = d.say[0]; } n = on ? Math.min(sayP, w.length) : w.length;
			return '<div class="sms-card tp tp-v"><p class="tp-h"><span>' + (on ? 'Leaving a voicemail now' : 'Their voicemail') + '</span></p><div class="tp-w" dir="auto" role="log">' + (w.map(function (x, i) { return '<span class="' + (i < n ? 'p' : 'c') + '">' + E(x) + '</span>'; }).join(' ') || '<span>' + (on ? 'Waiting for them to speak…' : 'No words were heard.') + '</span>') + '</div>' + (!on && w.length && d.say[1] !== 2 ? '<p class="tp-f">First draft. The exact text comes with the voicemail.</p>' : '') + '</div>';
		}
		var sayN = 0, sayP = 0, sayT = '';
		function nowHtml() {
			var g = d.gr, s = d.stop, h = d.hear; if (d.say && (d.say[0] || (!h && d.live))) return said(); if (h) return '<div class="sms-card tp"><div class="tp-b" aria-hidden="true">' + (h.p && h.p.length > 1 ? h.p.map(function () { return '<i></i>'; }).join('') : '') + '</div><p class="tp-h"><span>Hearing now</span><span class="tp-n"></span></p><h2 class="tp-t" dir="auto"></h2><div class="tp-w" dir="auto"></div>' + (h.l.some(function (x) { return x[2]; }) ? '<button type="button" class="tp-l" data-cm="lvhear" aria-pressed="' + !!lvH + '">' + (lvH ? '<span class="tp-q" aria-hidden="true"><i></i><i></i><i></i></span>Stop listening' : ic('phones') + 'Listen along') + '</button>' : '') + '</div>';
			if (!g || !s || d.live) return ''; var all = s[0] >= g.p.length;
			return '<div class="sms-card tp"><div class="tp-b" aria-hidden="true">' + g.p.map(function (x, i) { return '<i class="' + (i < s[0] ? 'p' : i === s[0] ? 'c' : '') + '"></i>'; }).join('') + '</div><p class="tp-h"><span>' + (all ? 'Heard the whole greeting' : 'Heard ' + (s[0] + 1) + ' of ' + g.p.length + ' parts') + '</span></p><h2 class="tp-t" dir="auto">' + left(s) + (all ? (s[1].charAt(0) === 'k' ? ' after the last choice' : ' without pressing a number') : ' during “' + E(g.p[s[0]][0]) + '”') + '</h2></div>';
		}
		function play() {
			var w = where(), c = e.querySelector('.tp:not(.tp-v) .tp-w'), h = d && d.hear, P = h && h.p, n = h ? (P ? P.length : h.l.length) : 0, j = w && (P ? part(P, w[0]) : w[0]);
			if (c && w) { var over = j >= n, key = h.t + '|' + (over ? 'x' : j);
				if (c.dataset.k !== key) { // the next part
					c.dataset.k = key; wi = -2; W = over ? [] : P ? words(P[j][2], P[j][3]) : words(j, 1); var T1 = e.querySelector('.tp-t'), no = !over && P ? P[j][1] : '', ttl = over ? AF[h.end] || d.now : P ? P[j][0] : String(d.now || '').replace(/^Listening to:? /, ''); T1.innerHTML = (no ? '<i>' + E(no) + '</i>' : '') + '<span>' + E(ttl || '') + '</span>';
					c.hidden = over; c.innerHTML = W.map(function (x) { return '<span>' + E(x[2]) + '</span>'; }).join(' '); c.scrollTop = 0; e.querySelector('.tp-h span').textContent = over && h.end === 'press' ? 'Heard everything' : 'Hearing now'; e.querySelector('.tp-n').textContent = P && !over ? (j + 1) + ' of ' + n : ''; [].forEach.call(e.querySelectorAll('.tp-b i'), function (o, i) { o.className = i < j ? 'p' : i === j ? 'c' : ''; });
					if (sec && sec !== key) [T1, c].forEach(function (o) { o.classList.remove('in'); void o.offsetWidth; o.classList.add('in'); }); sec = key;
				}
				var at = -1; for (var q = 0; q < W.length; q++) { if (W[q][0] < w[0] || (W[q][0] === w[0] && W[q][1] <= w[1])) at = q; else break; }
				if (at !== wi) { wi = at; [].forEach.call(c.children, function (o, i) { o.className = i < at ? 'p' : i === at ? 'c' : ''; }); var o = c.children[at]; if (o && c.scrollHeight > c.clientHeight + 4) c.scrollTop = Math.max(0, o.offsetTop - c.clientHeight / 2 + o.offsetHeight / 2); }
			}
			if (!lvH) { hk = ''; return; } if (!w) { lvH.pause(); hk = ''; return; } var x = d.hear.l[w[0]], k = d.hear.t + '|' + w[0]; if (k === hk) return; hk = k; if (!x || !x[2]) { lvH.pause(); return; }
			var a = lvH, at2 = w[1]; a.onloadedmetadata = function () { if (at2 > .4) a.currentTime = Math.min(at2, a.duration || at2); }; a.src = x[2]; a.play().catch(function () {});
		}
		(function beat() { if (!e.isConnected) { if (lvH) { lvH.pause(); lvH = null; } return; } play(); setTimeout(beat, 90); })();
		function box(t, a, b) { return '<div><small>' + t + '</small><b dir="auto">' + E(a) + '</b><span dir="auto">' + E(b) + '</span></div>'; }
		function facts() {
			var f = d.facts || [], c = f.filter(function (x) { return x[2] === 'c'; }).sort(function (a, b) { return b[3] - a[3]; })[0], g = f.filter(function (x) { return x[2] === 'g'; })[0], o = f.filter(function (x) { return !x[2]; }); if (d.peer === 'private' || !+ln().brief) return '';
			return '<div class="lv-x">' + box('Last connection', c ? c[1] : 'None found', c ? ({ 'Last spoke': 'You spoke', 'Last voicemail': 'Voicemail', 'Last message': 'Text message' })[c[0]] || '' : '') + box('Last donation', g ? g[3] : 'None found', g ? g[4] : '') + '</div>' + (o.length ? '<dl class="lv-o">' + o.map(function (x) { return '<div><dt>' + E(x[0]) + '</dt><dd dir="auto">' + E(x[1]) + '</dd></div>'; }).join('') + '</dl>' : '');
		}
		function btn(k, i, t, c, x) { return '<button type="button" class="' + (c || '') + '" data-cm="' + k + '" data-p="' + E(d.peer) + '"' + (x || '') + '>' + ic(i) + '<span>' + t + '</span></button>'; }
		function btns() {
			var real = /^\+/.test(d.peer), h = (d.pick ? btn('lvpick', 'call', 'Pick up now', 'yes') : '') + (d.pick && d.dec ? (d.ring ? btn('lvdec', 'belloff', 'Stop ringing', '', ' data-on="1"') : d.hush ? btn('lvdec', 'bell', 'Ring me', '', ' data-on="0"') : btn('lvdec', 'belloff', 'Don’t ring me', '', ' data-on="1"')) : '') + (!d.live && real ? btn('lvcall', 'call', 'Call back', 'yes') : '') + (real ? btn('hit', 'chat', 'Message') + btn('see', 'info', 'Details') : '') + (!d.live && d.status === 'voicemail' ? btn('lvvm', 'voicemail', 'Voicemail') : '');
			return h ? '<div class="lv-g">' + h + '</div>' + (d.pick && d.hush && !d.ring ? '<p class="lv-q" role="status">' + ic('belloff') + 'Your phone won’t ring. They can still leave a voicemail.</p>' : '') : '';
		}
		function draw() {
			lvD = { id: d.id, peer: d.peer, name: d.name, maybe: d.maybe, num: d.num || 'Private number', redraw: draw, hush: function (r) { if (r.sent) { d.dec = 0; T.toast('Stopped. They can leave a voicemail.'); } else { d.hush = r.hush; if (!r.hush) T.toast('Your phone will ring as usual.'); } draw(); } }; if (!d.hear && lvH) { lvH.pause(); lvH = null; }
			var y = e.scrollTop, st = d.live ? d.now || 'On the line' : ({ done: 'The call ended', missed: 'Hung up without a message', voicemail: 'Left a voicemail', blocked: 'The number is blocked' })[d.status] || 'The call ended', who = d.name || d.maybe;
			e.innerHTML = '<div class="sms-card lv-i"><div class="lv-h">' + K.av({ peer: d.peer, name: d.name, num: d.num }) + '<div><h2 dir="auto">' + E(d.name || (d.maybe ? 'Possibly ' + d.maybe : d.num || 'Private number')) + '</h2>' + (d.num && who ? '<p>' + E(d.num) + '</p>' : '') + '<p class="lv-s' + (d.live ? ' live' : '') + '" role="status"><i></i><span dir="auto">' + E(st) + '</span>' + (d.live ? '<span class="lv-c" aria-hidden="true"></span>' : '') + '</p></div></div>' + (d.live < 0 ? '<p class="lv-late">The phone company did not answer, so this may be behind.</p>' : '') + facts() + '</div>' + btns() + nowHtml() +
				(d.live ? '' : '<h3>Step by step</h3><div class="sms-card lv-l">' + (d.log.map(function (x) { return '<p><span dir="auto">' + E(x.what) + '</span><small>' + new Date(x.at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' }) + '</small></p>'; }).join('') || '<p><span>Nothing was written down for this call.</span></p>') + '</div>'); e.scrollTop = y; var v = e.querySelector('.tp-v .tp-w'); if (v && d.live) v.scrollTop = v.scrollHeight; clock(); play();
		}
		(function look(n) { // every second while the call goes on and the page is open; drawn again only when something changed
			if (!e.isConnected) return; clock(); if (document.visibilityState !== 'visible') { lvT = setTimeout(function () { look(0); }, 1000); return; }
			T.api('sms/live?call=' + id).then(function (r) { if (!e.isConnected) return; skew = r.clock - Date.now() / 1000; delete r.clock; d = r; var k = JSON.stringify(r); if (k !== was) { was = k; draw(); } if (r.live || (r.say && r.say[1] === 1)) lvT = setTimeout(function () { look(1); }, 1000); }).catch(function (x) { if (!e.isConnected) return; if (!d) e.innerHTML = '<p>' + E(x.message) + '</p>'; lvT = setTimeout(function () { look(0); }, 5000); });
		})(0);
	}

	/* ---- after a call: #after/<id>, or #after/<phone number> for the last call with them ---- */
	K.I.belloff = 'M20 18.690L7.840 6.140 5.270 3.490 4 4.760l2.800 2.800v.010C6.280 8.560 6 9.730 6 11v5l-2 2v1h13.730l2 2L21 19.720l-1-1.030zM12 22a2 2 0 0 0 2-2h-4a2 2 0 0 0 2 2zm6-7.320V11c0-3.080-1.640-5.640-4.500-6.320V4a1.500 1.500 0 0 0-3 0v.680c-.510.120-.990.310-1.430.540L18 14.680z'; K.I.phones = 'M12 3a9 9 0 0 0-9 9v7a2 2 0 0 0 2 2h4v-8H5v-1a7 7 0 0 1 14 0v1h-4v8h4a2 2 0 0 0 2-2v-7a9 9 0 0 0-9-9z';
	K.I.voicemail = K.I.voicemail || 'M18.500 6C15.460 6 13 8.460 13 11.500c0 1.330.470 2.550 1.260 3.500H9.740A5.460 5.460 0 0 0 11 11.500C11 8.460 8.540 6 5.500 6S0 8.460 0 11.500 2.460 17 5.500 17h13c3.040 0 5.500-2.460 5.500-5.500S21.540 6 18.500 6zm-13 9a3.500 3.500 0 1 1 0-7 3.500 3.500 0 0 1 0 7zm13 0a3.500 3.500 0 1 1 0-7 3.500 3.500 0 0 1 0 7z';
	var ran = null, here = false; // here: the page opened over another one, so closing it goes back there. ran: how long the call in the app was; the server learns it a little later
	function ended(id, t) { ran = { id: String(id), t: t }; var h = '#after/' + id; if (location.hash === h) after(String(id)); else { here = !!K.open(); K.to(h); } }
	function after(id) {
		var e = K.subPage('After the call', 'cm-aft'), d, st = { subj: '', due: 0, pick: '' }, did = {}, key; T.api('sms/after?call=' + encodeURIComponent(id)).then(function (r) { if (!e.isConnected) return; d = r; st.subj = d.subj; key = 'cbs-aft' + d.id; draw(); }).catch(function (x) { if (e.isConnected) e.innerHTML = '<p>' + E(x.message) + '</p>'; });
		function val(s) { var x = e.querySelector(s); return x ? x.value.trim() : ''; }
		function press(g, v) { e.querySelectorAll('[data-g=' + g + ']').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.v === String(v)); }); }
		function chip(g, v, t, on) { return '<button type="button" data-g="' + g + '" data-v="' + E(v) + '" aria-pressed="' + !!on + '">' + t + '</button>'; }
		function who() { return d.name || d.num; }
		function draw() {
			var o = ln(), real = !!d.num, t = ran && ran.id === id ? ran.t : d.sec ? Math.floor(d.sec / 60) + ':' + pad(d.sec % 60) : '', l = String(o.subjects || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean), old = K.store(key) || '';
			if (d.ask && l.indexOf(d.ask) < 0) l.unshift(d.ask); if (d.subj && l.indexOf(d.subj) < 0) l.unshift(d.subj);
			e.innerHTML = '<div class="sms-card lv-i"><div class="lv-h">' + K.av({ peer: d.peer, name: d.name, num: d.num }) + '<div><h2 dir="auto">' + E(d.name || (d.maybe ? 'Possibly ' + d.maybe : d.num || 'Private number')) + '</h2><p>' + (d.out ? 'You called' : 'They called') + (t ? ' · ' + t : '') + ' · ' + K.hm(new Date(d.at)) + '</p>' + (d.ask ? '<p dir="auto">Chose: ' + E(d.ask) + '</p>' : '') + '</div></div>' + (real && !d.name ? '<div class="lv-a af-n"><button type="button" data-af="name">' + ic('person') + 'Add to contacts</button><button type="button" data-af="block">' + ic('ban') + 'Block</button></div>' : '') + '</div>' +
				'<h3>What was it about?</h3><div class="hm-q" role="group" aria-label="What was it about?">' + l.map(function (s) { return chip('subj', s, E(s), s === d.subj); }).join('') + chip('subj', '*', 'Something else') + '</div><input type="text" class="af-o" maxlength="60" dir="auto" autocomplete="off" aria-label="What was it about?" placeholder="In a few words" hidden>' +
				(real && +o.notes ? '<h3>Note</h3><textarea class="af-t" rows="4" maxlength="2000" dir="auto" aria-label="Note" placeholder="What did you talk about? What should you remember?">' + E(old) + '</textarea><p class="sms-hint">Saved under ' + E(who()) + (d.civi ? ', also in ' + E(K.C.crm || 'your contacts system') : '') + '. They never see it.</p>' : '') +
				(real && +o.follow ? '<h3>What’s next?</h3><input type="text" class="af-w" maxlength="190" dir="auto" autocomplete="off" aria-label="What to do next" placeholder="For example: bring a mezuzah"><div class="hm-q" role="group" aria-label="When">' + d.days.map(function (x) { return chip('due', x[0], E(x[1]) + '<small>' + E(x[2]) + '</small>'); }).join('') + chip('due', '*', 'Pick a day') + '</div><input type="date" class="af-d" aria-label="Day" hidden>' : '') +
				(d.open.length ? '<h3>Still open with them</h3><div class="sms-card">' + d.open.map(function (x) { return '<label class="sms-op"><span dir="auto">' + E(x.title || x.k) + (x.title ? '<small>' + E(x.k) + '</small>' : '') + '</span><input type="checkbox" data-fu="' + x.id + '" aria-label="Done: ' + E(x.title || x.k) + '"></label>'; }).join('') + '</div><p class="sms-hint">Check what is done.</p>' : '') +
				'<p class="sms-bad" role="alert" hidden></p><div class="lv-b2"><button type="button" class="yes" data-af="save">Save</button><button type="button" class="no" data-af="skip">Not now</button></div>' +
				(real ? '<div class="lv-a"><button type="button" data-af="call">' + ic('call') + 'Call again</button><button type="button" data-af="msg">' + ic('chat') + 'Message</button><button type="button" data-af="see">' + ic('info') + 'Details</button></div>' : '');
		}
		function bad(s) { var b = e.querySelector('.sms-bad'); b.textContent = s; b.hidden = false; b.scrollIntoView({ block: 'nearest' }); }
		function save(btn) { // one thing after the other; what was saved is not saved again when a later one fails
			var subj = st.subj === '*' ? val('.af-o') : st.subj, note = val('.af-t'), todo = val('.af-w'), due = +st.due || 0, l = [], fus = [].slice.call(e.querySelectorAll('[data-fu]:checked')); e.querySelector('.sms-bad').hidden = true;
			if (st.due === '*') { var v = val('.af-d'); if (!v) { bad('Please choose the day.'); return; } due = Math.round(new Date(v + 'T' + (ln().morning || '10:00')) / 1000); }
			if ((todo || due) && !did.fu) l.push(function () { return post('follow', { 'do': 'add', id: 0, peer: d.peer, name: d.name, kind: todo ? 'other' : 'call', title: todo || (subj ? 'Call back about: ' + subj : ''), note: '', due: due, every: 0, priv: 0 }).then(function () { did.fu = 1; }); });
			if (note && !did.note) l.push(function () { return K.todo({ kind: 'note', peer: d.peer, body: note }, function () { return 'Saved.'; }).then(function () { did.note = 1; K.store(key, null); }); });
			if (subj !== d.subj) l.push(function () { return post('subject', { id: d.id, s: subj }).then(function () { d.subj = subj; }); });
			fus.forEach(function (c) { l.push(function () { return post('follow', { 'do': 'done', id: c.dataset.fu }).then(function () { c.checked = false; c.closest('label').remove(); }); }); });
			if (!l.length) { if (did.fu || did.note) { leave(); return; } bad('Choose what it was about, or write something first.'); return; } btn.disabled = true;
			l.reduce(function (p, f) { return p.then(f); }, Promise.resolve()).then(function () { T.toast('Saved under ' + who() + '.'); leave(); }).catch(function (x) { btn.disabled = false; bad(x.message); });
		}
		function leave() { K.store('cbs-last', null); K.ask(); K.calls(); K.reload(); if (!e.isConnected) return; if (here) { here = false; history.back(); } else K.back(); }
		e.addEventListener('input', function (x) { if (x.target.matches('.af-t')) K.store(key, x.target.value || null); });
		e.addEventListener('click', function (x) {
			var b = x.target.closest('button'), g = b && b.dataset.g, v = b && b.dataset.v, a = b && b.dataset.af, o; if (!b || !d) return;
			if (g) { st[g] = b.getAttribute('aria-pressed') === 'true' ? (g === 'due' ? 0 : '') : v; press(g, st[g] || '-'); o = e.querySelector(g === 'due' ? '.af-d' : '.af-o'); o.hidden = st[g] !== '*'; if (!o.hidden) o.focus(); }
			if (a === 'save') save(b); if (a === 'skip') leave(); if (a === 'call') K.dial(d.peer); if (a === 'msg') K.go(d.peer); if (a === 'see') K.to('#i/' + encodeURIComponent(d.peer)); if (a === 'name') K.name(d.peer); if (a === 'block') K.ask1('Block this number?', E(d.num) + ' will not be able to call or text.', 'Block', function () { K.block(d.peer, true); });
		});
	}

	/* ---- Details and the conversation ---- */
	function details(p, d) { // buttons on Details
		if (K.C.staff || !/^\+/.test(p)) return ''; var b = function (a, i, t, s) { return '<button type="button" class="sms-line sms-ln" data-cm="' + a + '" data-p="' + E(p) + '">' + ic(i) + '<span>' + t + (s ? '<small>' + s + '</small>' : '') + '</span></button>'; };
		return (+ln().aikey && +ln().aibrief && !d.priv ? b('brief', 'spark', 'Sum up before a call', 'Claude reads your texts and voicemails with them') : '') + (+ln().follow ? b('new', 'check', 'Add a follow-up') : '') + b('priv', 'ban', d.priv ? 'This conversation is private' : 'Make this conversation private', d.priv ? 'Touch to change it back' : 'Not for helpers or AI, not in notifications or ' + E(K.C.crm || 'your contacts system'));
	}
	function privAsk(p, on) { if (!on) return privSet(p, 0); K.ask1('Make this conversation private?', 'Helpers don’t see it. No AI reads it. Notifications don’t show the words. From now on nothing of it is saved in ' + (K.C.crm || 'your contacts system') + '. What was saved there before stays.', 'Make private', function () { privSet(p, 1); }); }
	function privSet(p, on) { post('private', { peer: p, on: on }).then(function () { T.toast(on ? 'This conversation is private now.' : 'This conversation is no longer private.'); K.thread(p); K.again(p); K.load(); }).catch(K.err); }
	function near(d) { var l = d.near || []; return (d.priv ? '<small class="cm-nr">Private</small>' : '') + (l.length ? '<small class="cm-nr" role="status">' + E(l.join(' and ')) + (l.length > 1 ? ' are' : ' is') + ' here too</small>' : ''); }
	document.addEventListener('click', function (e) { // a link from somebody we don't know: one question first
		var a = e.target.closest && e.target.closest('.sms-m.in .sms-b a[href^=http]'), c = K.cur(); if (!a || !c || c.name || a.dataset.ok || (c.items || []).some(function (x) { return x.dir === 'out' && !x.grp && !x.auto; })) return; e.preventDefault();
		var u = a.href, h = ''; try { h = new URL(u).hostname; } catch (x) {} K.ask1('Open this link?', 'You don’t know this number and never wrote to it. The link goes to ' + E(h) + '. Never enter a password, a code or a card there.', 'Open', function () { window.open(u, '_blank', 'noopener'); });
	}, true);

	/* ---- help from Claude: only after a tap, nothing goes out by itself ---- */
	var LG = [['he', 'Hebrew'], ['yi', 'Yiddish'], ['ru', 'Russian'], ['es', 'Spanish'], ['fr', 'French'], ['en', 'English']];
	function box() { return $('.sms-in textarea'); }
	function putIn(p, s) { K.drafts[p] = s; if (K.open() !== p) return; var b = box(); if (b) { b.value = s; K.grow(b); b.focus(); } }
	function aid(o) { return post('aid', Object.assign({ peer: K.open() }, o)); }
	function polish(at) {
		var p = K.open(), b = box(), was = b ? b.value.trim() : ''; if (!was) { T.toast('Write a few words first.'); return; }
		K.pop(at, [['warm', 'Warmer'], ['short', 'Shorter'], ['formal', 'More professional'], ['fix', 'Only spelling and grammar']].map(function (x) { return [x[1], function () { T.toast('One moment…'); aid({ 'do': 'polish', how: x[0], text: was }).then(function (d) { putIn(p, d.text); T.toast('Look it over before you send.', 'Undo', function () { putIn(p, was); }); }).catch(K.err); }]; }));
	}
	function translate(at) {
		var p = K.open(), b = box(), mine = b ? b.value.trim() : '', c = K.cur(), l = (c && c.items || []).filter(function (x) { return x.dir === 'in' && x.body; }).slice(-1)[0], o = []; if (l) o.push(['Their last text, into English', function () { T.toast('One moment…'); aid({ 'do': 'tr', to: 'en', text: l.body.slice(0, 1500) }).then(function (d) { K.box('Translation', '<p class="cm-o" dir="auto">' + E(l.body) + '</p><p class="cm-tr" dir="auto">' + E(d.text) + '</p><p class="sms-hint">' + (d.from ? 'From ' + E(d.from) + '. ' : '') + 'Made by Claude: it can be wrong.</p><div class="row"><button type="button" class="done" data-d="x">Done</button></div>'); }).catch(K.err); }]);
		if (mine) { if (o.length) o.push(0); LG.forEach(function (x) { o.push(['What I wrote, into ' + x[1], function () { T.toast('One moment…'); aid({ 'do': 'tr', to: x[0], text: mine }).then(function (d) { putIn(p, d.text); T.toast('Look it over before you send.', 'Undo', function () { putIn(p, mine); }); }).catch(K.err); }]); }); } if (!o.length) { T.toast('Write a few words first.'); return; } K.pop(at, o);
	}
	function brief(p) {
		var x = K.box('Before you call', '<div class="cm-bf"><p>Reading your conversation…</p></div><div class="row"><button type="button" class="done" data-d="x">Close</button></div>'), e = x[0].querySelector('.cm-bf'), k = K.known(p);
		post('aid', { 'do': 'brief', peer: p }).then(function (d) {
			if (!e.isConnected) return; e.innerHTML = '<p class="cm-tr" dir="auto">' + E(d.sum) + '</p>' + (d.todo.length ? '<h4 class="oa-d">Promised or asked</h4>' + d.todo.map(function (t, i) { return '<div class="cm-td"><span dir="auto">' + E(t[0]) + (t[1] ? '<small>' + E(day(t[1] + 'T12:00')) + '</small>' : '') + '</span><button type="button" data-i="' + i + '">Add follow-up</button></div>'; }).join('') : '') + (d.info.length ? '<h4 class="oa-d">Details they gave</h4>' + d.info.map(function (t) { return '<p class="oa-l"><span dir="auto">' + E(t[0] ? t[0] + ': ' : '') + E(t[1]) + '</span></p>'; }).join('') + '<p class="sms-hint">To save them, use “Edit details”. Nothing is saved by itself.</p>' : '') + '<p class="sms-hint">Made by Claude from your ' + (d.notes ? 'texts, voicemails and notes' : 'texts and voicemails') + '. It can be wrong.</p>';
			e.onclick = function (v) { var b = v.target.closest('[data-i]'); if (!b) return; var t = d.todo[+b.dataset.i]; dlg({ peer: p, name: k.name, num: k.num, kind: 'other', title: t[0], due: t[1] ? new Date(t[1] + 'T' + (ln().morning || '10:00')).toISOString() : null }); };
		}).catch(function (y) { if (e.isConnected) e.innerHTML = '<p>' + E(y.message) + '</p>'; });
	}
	function modelHtml() { var o = ln(), m = function (v, t, s) { return '<label class="sms-op"><span>' + t + '<small>' + s + '</small></span><input type="radio" name="aimodel" data-cms="model" value="' + v + '"' + (o.aimodel === v ? ' checked' : '') + '></label>'; }; return m('best', 'Best writing', 'Claude Opus 5.6, and Haiku for simple corrections. About 1¢ or 2¢.') + m('fast', 'Fast and cheap', 'Claude Haiku 5.5 for everything. Less than ¼¢.'); }

	/* ---- ready words for a text, by the reason (no AI) ---- */
	var RW = {
		bday: ['Happy birthday, {first}! May Hashem bless you with a year of good health, happiness and success.', 'Happy birthday, {first}! Thinking of you today. How are you and the family?'],
		hbday: ['Happy Jewish birthday, {first}! It is a good day to give some tzedakah, learn some Torah and take on one more mitzvah. May it be a year of blessing.', 'Mazal tov on your Jewish birthday, {first}! May Hashem bless you with a wonderful year.'],
		yahr: ['Hi {first}, I am thinking of you for the yahrzeit. May the neshamah have an aliyah. Would you like help with a minyan for Kaddish?', 'Hi {first}, for the yahrzeit it is customary to light a candle, say Kaddish and give tzedakah. Is there something I can help with?'],
		thanks: ['Hi {first}, thank you so much for your donation! It makes a real difference. May Hashem bless you and your family.', 'Hi {first}, thank you for being a partner in our work. It means a lot to us.'],
		first: ['Hi {first}, thank you for your first donation to Chabad! I would love to meet you and show you what you made possible.', 'Hi {first}, thank you so much for your donation, and welcome! May Hashem bless you and your family.'],
		'new': ['Hi {first}, it was good to be in touch. Would you like to join us for a Shabbat meal or a class?', 'Hi {first}, welcome! If there is anything Jewish you need, a mezuzah, a class or a place for Shabbat, please write to me.'],
		mine: ['Hi {first}, I was thinking of you. How are you?', 'Hi {first}, when is a good time to talk for a few minutes?'],
		lapsed: ['Hi {first}, I was thinking of you and wanted to say thank you for your support in the past. How are you?', 'Hi {first}, it has been a while! I would love to hear how you are doing.'] };
	function ready(b, p, k) { K.pop(b, (RW[k] || RW.mine).map(function (s) { return [s.replace('{first}, ', '').replace(', {first}!', '!').slice(0, 74) + '…', function () { post('fill', { peer: p, body: s }).then(function (d) { K.drafts[p] = d.body; K.go(p); }).catch(K.err); }]; })); }

	/* ---- Settings ---- */
	function setHtml(sw) {
		var o = ln(); return '<h3>Follow-ups</h3><div class="sms-card">' + sw('follow', +o.follow, 'Follow-ups', 'One list of everything that must not be forgotten. It shows on Home when it is time.') + '<button type="button" class="sms-op" data-cm="goal"><span>A goal<small>' + (+o.goal ? K.many(+o.goal, 'person', 'people') + ' every ' + (o.goalper === 'week' ? 'week' : 'day') : 'How many people to reach every day or week. None now.') + '</small></span></button></div>';
	}

	function click(b) {
		var d = b.dataset, a = d.cm, p = d.p, x;
		if (a === 'add') dlg(); if (a === 'new') { var k = K.known(p); dlg({ peer: p, name: k.name, num: k.num }); } if (a === 'edit') { x = find(d.id); if (x) dlg(x); } if (a === 'view') { view = d.k; fuDraw(); } if (a === 'all') K.to('#follow');
		if (a === 'done') { b.disabled = true; act('done', d.id).then(function (r) { T.toast(r.next ? 'Done. It comes back next time.' : 'Done.', 'Undo', function () { act('back', d.id, { next: r.next || 0 }).catch(function () {}); }); }).catch(function () { b.disabled = false; }); } if (a === 'back') act('back', d.id).catch(function () {});
		if (a === 'days') { ad = +d.k; apart(); } if (a === 'apart') { ad = +d.k || 60; as = 'all'; K.to('#apart'); } if (a === 'see') location.hash = '#i/' + encodeURIComponent(p); if (a === 'pick') { if (pick[p]) delete pick[p]; else if (Object.keys(pick).length < 100) pick[p] = 1; else T.toast('At most 100 people at once.'); apDraw(); }
		if (a === 'tocall') { b.disabled = true; var l = Object.keys(pick); post('apart', { peers: l.join(',') }).then(function (r) { T.toast(K.many(r.n, 'person is', 'people are') + ' on your call list, on Home.'); A.mine = A.mine.concat(l); pick = {}; apDraw(); K.reload(); }).catch(function (y) { b.disabled = false; K.err(y); }); }
		if (a === 'goal') goalDlg(); if (a === 'brief') brief(p); if (a === 'ready') ready(b, p, d.k); if (a === 'fk') { fk = d.k; K.list2(); } if (a === 'hit') K.go(p); if (a === 'lvcall') K.dial(p); if (a === 'lvvm' && lvD) K.vm(lvD.id); if (a === 'lvpick' && lvD) { if (lvH) { lvH.pause(); lvH = null; lvD.redraw(); } K.pick(lvD); } if (a === 'lvdec' && lvD) { b.disabled = true; post('decline', { call: lvD.id, on: d.on }).then(function (r) { lvD.hush(r); }).catch(function (x) { b.disabled = false; K.err(x); }); } if (a === 'lvhear' && lvD) { if (lvH) { lvH.pause(); lvH = null; } else lvH = new Audio(); lvD.redraw(); } if (a === 'story') story(d.id); if (a === 'priv') { x = K.cur(); privAsk(p, !(x && x.peer === p && x.priv)); }
	}
	document.addEventListener('change', function (e) { if (e.target.dataset && e.target.dataset.cms === 'src') { as = e.target.value; apart(); } if (e.target.dataset && e.target.dataset.cms === 'model') post('line', { k: 'aimodel', v: e.target.value }).then(function (d) { K.line(d); T.toast('Saved.'); }).catch(K.err); });
	return { click: click, call: call, after: after, ended: ended, follow: follow, apart: apart, home: home, goal: goal, stats: stats, search: search, details: details, near: near, setHtml: setHtml, changes: changes, polish: polish, translate: translate, modelHtml: modelHtml, add: dlg };
};
