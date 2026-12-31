/* Chabad Line: Home, the lists of whom to call, a subject for every call, a person's page, reactions, voice messages, suggested replies. Server: home.php. */
window.CBSHome = function (K) {
	'use strict';
	var T = K.T, E = K.T.esc, ic = K.ic, H = null, bad = '', busy = false, sel = '', at = {}, PM = {}, sg = null, rec = null;
	function $(s) { return document.querySelector('#cbs-app ' + s); }
	function post(u, o) { return T.api('sms/' + u, { method: 'POST', body: K.fd(o) }); }
	function ln() { return K.line() || {}; }
	function day(d) { return !d ? '' : new Date(d + 'T12:00').toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' }); }

	/* ---- Home ---- */
	function load(quiet) { if (busy) return; busy = true; return T.api('sms/home').then(function (d) { busy = false; bad = ''; H = d; K.draw(); if (K.open() === 'today') today(); }).catch(function (x) { busy = false; if (!H) { bad = x.message; K.draw(); } else if (!quiet) K.err(x); }); }
	function all() { // one person can be on more lists: once in "Everyone for today", with every reason
		var o = [], by = {}; (H ? H.lists : []).forEach(function (l) { if (l.k === 'lapsed') return; l.items.forEach(function (x) { var y = by[x.peer]; if (y) { y.why += ' · ' + x.why; y.keys.push(x.key); return; } y = by[x.peer] = { peer: x.peer, name: x.name, num: x.num, why: x.why, keys: [x.key] }; o.push(y); }); }); return o;
	}
	function list(k) { if (k === 'all') return all(); var l = (H ? H.lists : []).filter(function (x) { return x.k === k; })[0]; return l ? l.items.map(function (x) { return { peer: x.peer, name: x.name, num: x.num, why: x.why, tried: x.tried, keys: [x.key], k: k }; }) : []; }
	function hit(x, q) { return !q || (K.label(x) + ' ' + x.num + ' ' + (x.why || x.body || '')).toLowerCase().indexOf(q.toLowerCase()) > -1; }
	function row(x, vm) { return '<button type="button" class="sms-row" data-hm="open" data-p="' + E(x.peer) + '">' + K.av(x) + '<span class="sms-t"><b dir="auto">' + E(K.label(x)) + '</b><span dir="auto">' + E(vm ? x.vm ? 'Voicemail' + (x.body ? ': ' + x.body : '') : 'Missed call' : x.bad ? 'Your text did not arrive: ' + x.body : x.body) + '</span>' + (x.tried ? '<span class="hm-tr">' + E(x.tried) + '</span>' : '') + '</span><time>' + K.short(x.at) + '</time></button>'; }
	var more = {};
	function wait(p) { return H ? H.texts.concat(H.calls, H.snz || []).some(function (x) { return x.peer === p; }) : null; } // null: not known yet
	function seen(p) { // looked at: the red number goes away, the call stays until it is answered or marked
		if (H) H.calls.forEach(function (x) { if (!p || x.peer === p) x['new'] = false; }); return post('home', { 'do': 'seen', peer: p || '' }).then(function (d) { K.C.vmn = d.vmn; K.tabs(); }).catch(function () {});
	}
	function clear(p) { // taken care of, or no reply needed. A new text or call from them brings them back
		var post1 = function (on) { return post('done', { peer: p, on: on }); }, was = H && { t: H.texts, c: H.calls, s: H.snz }, no = function (x) { return x.peer !== p; };
		if (H) { H.texts = H.texts.filter(no); H.calls = H.calls.filter(no); H.snz = (H.snz || []).filter(no); } K.draw(); K.redraw();
		post1(1).then(function () { load(true); K.calls(); T.toast('Marked as done.', 'Undo', function () { post1(0).then(function () { load(true); K.calls(); }).catch(K.err); }); }).catch(function (y) { if (was && H) { H.texts = was.t; H.calls = was.c; H.snz = was.s; } K.draw(); K.err(y); });
	}
	function when(d) { return d.toDateString() === new Date().toDateString() ? 'at ' + d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : d.toLocaleString([], { weekday: 'short', hour: 'numeric', minute: '2-digit' }); }
	function snooze(b, p, msg) { // not now: comes back by itself
		var n = new Date(), at1 = function (days, h) { var d = new Date(); d.setDate(d.getDate() + days); d.setHours(h, 0, 0, 0); return d; }, w = n.getDay(), o = [['In 1 hour', new Date(+n + 36e5)]];
		if (n.getHours() < 17 && w < 5) o.push(['This evening', at1(0, 19)]);
		o.push(w === 5 ? ['Sunday morning', at1(2, 9)] : ['Tomorrow morning', at1(1, 9)]); if (w !== 0) o.push(['Monday morning', at1((8 - w) % 7 || 7, 9)]);
		var seen1 = {}; K.pop(b, o.filter(function (x) { var k = +x[1]; if (seen1[k]) return false; return (seen1[k] = 1); }).map(function (x) { return [x[0], function () { snz(p, x[1], msg); }]; }));
	}
	function snz(p, d, msg) {
		post('home', { 'do': 'snooze', peer: p, until: d ? Math.round(d / 1000) : 0, msg: msg ? 1 : 0 }).then(function () { load(true); K.load(); T.toast(d ? 'Back ' + when(d) + '.' : 'Back on the list.', d ? 'Undo' : '', d ? function () { snz(p, 0); } : null); }).catch(K.err);
	}
	// swipe a person on Home: to the right = done, to the left = snooze. In Messages: to the right = read or unread
	(function () {
		var s = null, end = function (ok) {
			var g = s; s = null; if (!g || !g.on) return; var x = g.el.firstChild, go = ok && Math.abs(g.d) > Math.min(110, g.w * .3), back1 = function () { x.style.transition = 'transform .18s'; x.style.transform = ''; setTimeout(function () { g.el.classList.remove('ok', 'zz'); x.style.transition = ''; }, 190); };
			if (go && navigator.vibrate) try { navigator.vibrate(10); } catch (e) {}
			if (go && g.d > 0 && g.el.dataset.ms) { back1(); setTimeout(function () { K.mark([g.el.dataset.p], K.unread(g.el.dataset.p) ? 'read' : 'unread'); }, 200); return; }
			if (go && g.d > 0) { x.style.transition = 'transform .16s'; x.style.transform = 'translateX(100%)'; setTimeout(function () { clear(g.el.dataset.p); }, 170); return; }
			back1(); if (go) setTimeout(function () { snooze(g.el.isConnected ? g.el : $('.sms-list'), g.el.dataset.p, !!g.el.dataset.ms); }, 60);
		};
		document.addEventListener('touchstart', function (e) { var el = e.target.closest && e.target.closest('.hm-sw'); s = el && e.touches.length === 1 && !e.target.closest('.hm-un') ? { el: el, x: e.touches[0].clientX, y: e.touches[0].clientY, d: 0, w: el.offsetWidth } : null; }, { passive: true });
		document.addEventListener('touchmove', function (e) {
			if (!s) return; var dx = e.touches[0].clientX - s.x, dy = e.touches[0].clientY - s.y; if (!s.on) { if (Math.abs(dy) > 10 && Math.abs(dy) >= Math.abs(dx)) { s = null; return; } if (Math.abs(dx) < 12) return; s.on = true; s.x += dx > 0 ? 12 : -12; dx = e.touches[0].clientX - s.x; }
			s.d = dx; s.el.classList.toggle('ok', dx > 0); s.el.classList.toggle('zz', dx < 0); s.el.classList.toggle('far', Math.abs(dx) > Math.min(110, s.w * .3)); s.el.firstChild.style.transform = 'translateX(' + dx + 'px)';
		}, { passive: true });
		document.addEventListener('touchend', function () { end(true); }); document.addEventListener('touchcancel', function () { end(false); });
	})();
	function snzBox() {
		var l = H.snz || []; if (!l.length) return ''; return '<div class="sms-card hm-s hm-z"><button type="button" class="sms-op" data-hm="more" data-k="z" aria-expanded="' + !!more.z + '">' + li('zz') + '<span>Snoozed<small>They come back by themselves</small></span><b class="hm-b">' + l.length + '</b></button>' + (more.z ? l.map(function (x) { return '<div class="hm-x">' + row({ peer: x.peer, name: x.name, maybe: x.maybe, num: x.num, body: 'Back ' + when(new Date(x.until)), at: x.at }).replace(/<time>.*<\/time>/, '') + '<button type="button" class="hm-un" data-hm="unsnz" data-p="' + E(x.peer) + '">Bring back</button></div>'; }).join('') : '') + '</div>';
	}
	/* Waiting for a reply: the number counts only what is new here, and is gone the next time */
	var FR = {}; window.addEventListener('hashchange', function () { if (location.hash.length > 1) FR = {}; }); document.addEventListener('visibilitychange', function () { if (document.hidden) FR = {}; });
	function fresh(l) {
		var s = {}, n = {}, c = 0; try { s = JSON.parse(K.store('cbs-wseen')) || {}; } catch (x) {}
		l = l.filter(function (x) { return !x.old; }); l.forEach(function (x) { var k = String(x.at); if (s[x.peer] !== k && !document.hidden) FR[x.peer] = k; if (FR[x.peer] === k) c++; if (s[x.peer] === k || !document.hidden) n[x.peer] = k; });
		n = Object.assign({}, s, n); var o = JSON.stringify(n), ks = Object.keys(n); if (ks.length > 300) { ks.slice(0, 100).forEach(function (k) { delete n[k]; }); o = JSON.stringify(n); } if (o !== K.store('cbs-wseen')) K.store('cbs-wseen', o); return c;
	}
	function box1(k, ttl, l, vm, q) { l = l.filter(function (x) { return hit(x, q); }); var n = more[k] || q ? 100 : 3; if (!l.length) return ''; return '<h3 class="sms-sec">' + ttl + (function () { var c = vm ? l.filter(function (x) { return x['new']; }).length : fresh(l); return (c === l.length ? '' : '<span class="hm-c1">' + l.length + '</span>') + (c ? ' <i class="hm-n">' + c + ' new</i>' : ''); })() + '</h3><div class="sms-card hm-c">' + l.slice(0, n).map(function (x) { var w = vm || x.bad ? 'Mark as done' : 'No reply needed'; return '<div class="hm-sw" data-p="' + E(x.peer) + '"><div class="hm-x">' + row(x, vm) + '<button type="button" class="sms-ib hm-ck" data-hm="clear" data-p="' + E(x.peer) + '" aria-label="' + w + ': ' + E(K.label(x)) + '" title="' + w + '">' + ic('check') + '</button></div></div>'; }).join('') + (l.length > n ? '<button type="button" class="sms-op hm-all" data-hm="more" data-k="' + k + '"><span>Show all ' + l.length + '</span></button>' : '') + '</div>'; }
	var LI = { // a picture for every list
		all: K.I.call, nosubj: K.I.note, zz: 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zm.5-13H11v6l5.200 3.200.800-1.300-4.500-2.700V7z',
		bday: 'M12 6c1.11 0 2-.9 2-2 0-.38-.1-.73-.29-1.03L12 0l-1.71 2.97c-.19.3-.29.65-.29 1.03 0 1.1.9 2 2 2zm6 3h-5V7h-2v2H6c-1.66 0-3 1.34-3 3v9c0 .55.45 1 1 1h16c.55 0 1-.45 1-1v-9c0-1.66-1.34-3-3-3zm1 11H5v-3c.9-.1 1.7-.4 2.300-1 .8.700 1.700 1 2.700 1s1.600-.3 2-.7c.4.400 1 .7 2 .7s1.900-.3 2.700-1c.6.600 1.400.900 2.300 1v3zm0-4.500c-.8 0-1.500-.4-2.300-1.200-.8.800-1.700 1.200-2.700 1.200s-1.500-.4-2-1c-.5.600-1 1-2 1s-1.900-.4-2.700-1.200C6.500 15.100 5.800 15.500 5 15.500V12c0-.55.45-1 1-1h12c.55 0 1 .45 1 1v3.500z',
		hbday: 'M12 1.500 8.970 6.750H2.900L5.930 12 2.900 17.250h6.070L12 22.500l3.030-5.250h6.070L18.070 12l3.030-5.250h-6.070L12 1.500zm0 4 .720 1.250h-1.440L12 5.500zM6.360 8.750h1.450l-.72 1.250-.73-1.250zm3.760 0h3.760L15.760 12l-1.880 3.250h-3.760L8.240 12l1.880-3.250zm6.070 0h1.450l-.73 1.250-.72-1.250zM7.090 14l.72 1.250H6.360L7.090 14zm9.820 0 .73 1.250h-1.450l.72-1.250zm-5.630 3.250h1.440L12 18.500l-.72-1.250z',
		yahr: 'M12 2c.5 3.500 6 6.700 6 12a6 6 0 0 1-12 0c0-2.300 1.100-4.200 2.500-5.700.3 1.400 1 2.200 1.800 2.500C10 7.600 10.600 4.600 12 2zm0 10.500c-1 1.200-2 2.200-2 3.500a2 2 0 0 0 4 0c0-1.300-1-2.300-2-3.500z',
		thanks: K.I.heart,
		first: 'M20 6h-2.180c.11-.31.18-.65.18-1a3 3 0 0 0-5.500-1.650l-.5.670-.5-.680A3 3 0 0 0 6 5c0 .35.070.690.180 1H4c-1.110 0-1.990.890-1.990 2L2 19c0 1.110.890 2 2 2h16c1.110 0 2-.890 2-2V8c0-1.110-.890-2-2-2zm-5-2a1 1 0 1 1 0 2 1 1 0 0 1 0-2zM9 4a1 1 0 1 1 0 2 1 1 0 0 1 0-2zm11 15H4v-2h16v2zm0-5H4V8h5.080L7 10.830 8.620 12 12 7.400l3.380 4.600L17 10.830 14.920 8H20v6z',
		'new': 'M15 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-9-2V7H4v3H1v2h3v3h2v-3h3v-2H6zm9 4c-2.670 0-8 1.340-8 4v2h16v-2c0-2.660-5.330-4-8-4z',
		lapsed: 'M13 3a9 9 0 0 0-9 9H1l3.890 3.890.070.140L9 12H6a7 7 0 1 1 2.060 4.940l-1.420 1.420A9 9 0 1 0 13 3zm-1 5v5l4.280 2.540.720-1.210-3.500-2.080V8H12z',
		mine: 'M3 13h2v-2H3v2zm0 4h2v-2H3v2zm0-8h2V7H3v2zm4 4h14v-2H7v2zm0 4h14v-2H7v2zM7 7v2h14V7H7z' };
	function li(k) { return '<i class="hm-i1"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + (LI[k] || LI.mine) + '"/></svg></i>'; }
	function mail(p) { // opens Chabad Mail when it is here too, or else the person's own mail app
		var d = PM[p] && PM[p].d, m = d && d.edit && d.edit.email; if (!m || !/^[^\s@"<>?&]+@[^\s@"<>?&]+$/.test(m)) return ''; return K.C.mail ? 'href="' + E(K.C.mail + '/?compose=1&to=' + encodeURIComponent(m)) + '" target="_blank" rel="noopener"' : 'href="mailto:' + E(encodeURIComponent(m).replace('%40', '@')) + '"';
	}
	function tab(q) {
		if (!H) return '<p class="sms-none">' + (bad ? E(bad) : 'Loading…') + '</p>'; var a = all(), nw = function (x) { return !x.old; }, od = H.texts.concat(H.calls).filter(function (x) { return x.old; }), h = remBox(q) + (K.cm() ? K.cm().home(q) : '') + box1('t', 'Needs a response', H.texts.filter(nw), false, q) + box1('c', 'Missed calls', H.calls.filter(function (x) { return !x.old && !x.vm; }), true, q) + box1('v', 'Voicemails', H.calls.filter(function (x) { return !x.old && x.vm; }), true, q) + (od.length ? more.o || q ? box1('o', 'Older than 30 days', od, false, q) : '<div class="sms-card hm-s"><button type="button" class="sms-op" data-hm="more" data-k="o">' + li('zz') + '<span>Older than 30 days<small>Still need a response</small></span><b class="hm-b">' + od.length + '</b></button></div>' : '');
		if (q) { var s = {}, f = a.concat(list('lapsed')).filter(function (x) { return hit(x, q) && !s[x.peer] && (s[x.peer] = 1); }); return (h + (f.length ? '<h3 class="sms-sec">Today’s outreach</h3><div class="sms-card hm-c">' + f.slice(0, 50).map(function (x) { return row({ peer: x.peer, name: x.name, num: x.num, body: x.why, at: '' }).replace(/<time>.*<\/time>/, ''); }).join('') + '</div>' : '')) || '<p class="sms-none">Nothing found on this page.</p>'; }
		if (!h && !(H.snz || []).length) h = '<p class="hm-ok">' + ic('check') + 'Everyone got an answer.</p>'; h += snzBox();
		var r = function (k, t, n, sub) { return '<button type="button" class="sms-op" data-hm="list" data-k="' + k + '"' + (n ? '' : ' disabled') + '>' + li(k) + '<span>' + t + (sub ? '<small>' + sub + '</small>' : '') + '</span><b class="hm-b">' + n + '</b></button>'; };
		h += '<h3 class="sms-sec">By reason</h3><div class="sms-card">' + H.lists.map(function (l) { return r(l.k, E(l.t), l.n, l.nop ? K.many(l.nop, 'more person has', 'more people have') + ' no phone number' : ''); }).join('') + (H.lists.length ? '' : '<p>' + (H.crm ? 'No one for today.' : 'Birthdays, gifts and new people show here when CiviCRM or Salesforce is connected.') + '</p>') + '</div>';
		if (a.length) h = '<button type="button" class="hm-go" data-hm="list" data-k="all">' + ic('call') + '<span><b>Today’s outreach</b><small dir="auto">' + E(a.slice(0, 3).map(function (x) { return K.label(x); }).join(', ') + (a.length > 3 ? ' and ' + (a.length - 3) + ' more' : '')) + (H.did ? '. ' + H.did + ' done today' : '') + '</small></span><i>' + a.length + '</i></button>' + (K.cm() ? K.cm().goal() : '') + h; else if (K.cm()) h = K.cm().goal() + h;
		h = (H.sick || []).map(function (s) { return '<button type="button" class="hm-al" data-hm="status">' + ic('info') + '<span>' + E(s) + '</span></button>'; }).join('') + h + quickBox();
		if (H.err) h += '<p class="sms-none">' + E(H.err) + '</p>';
		if (H.nosubj) h += '<div class="sms-card hm-s"><button type="button" class="sms-op" data-hm="nosubj">' + li('nosubj') + '<span>Calls without a subject<small>From the last 7 days</small></span><b class="hm-b">' + H.nosubj + '</b></button></div>'; return h;
	}

	/* reminders: those whose time has come stay until Done */
	function remBox(q) {
		var l = (H.rem || []).filter(function (x) { return hit(x, q) && (x.due || q || more.r || +new Date(x.at) < Date.now() + 6048e5); }), rest = (H.rem || []).length - l.length; if (!l.length) return ''; var due = l.filter(function (x) { return x.due; }).length;
		return '<h3 class="sms-sec">Reminders' + (due ? ' <i class="hm-n">' + due + ' now</i>' : '') + '</h3><div class="sms-card hm-c">' + l.map(function (x) { return '<div class="hm-x">' + row({ peer: x.peer, name: x.name, maybe: x.maybe, num: x.num, body: x.body || 'Call back', at: x.at }).replace(/<time>.*?<\/time>/, x.due ? '<time>Now</time>' : '').replace('</span></span>', '</span>' + (x.due ? '' : '<span class="hm-tr">' + E(K.whenIn(x.at)) + '</span>') + '</span>') + '<button type="button" class="sms-ib hm-ck" data-hm="' + (x.due ? 'remdone' : 'remoff') + '" data-id="' + x.id + '" aria-label="' + (x.due ? 'Done' : 'Cancel this reminder') + ': ' + E(K.label(x)) + '" title="' + (x.due ? 'Done' : 'Cancel this reminder') + '">' + ic(x.due ? 'check' : 'close') + '</button></div>'; }).join('') + (rest && !q ? '<button type="button" class="sms-op hm-all" data-hm="more" data-k="r"><span>Show ' + rest + ' more</span></button>' : '') + '</div>';
	}
	/* shortcuts the user chooses, on this phone */
	function quickAll() { return K.tools().map(function (x) { return { t: x[0], f: x[1] }; }); }
	function quickBox() {
		var a = quickAll(), l = null; if (!a.length) return ''; try { l = JSON.parse(K.store('cbs-quick')); } catch (x) {} var on = a.filter(function (x) { return !l || l.indexOf(x.t) > -1; });
		return '<h3 class="sms-sec">Shortcuts<button type="button" class="hm-ed" data-hm="quick">Change</button></h3><div class="hm-qk">' + on.map(function (x) { return '<button type="button" data-hm="qgo" data-k="' + E(x.t) + '">' + E(x.t) + '</button>'; }).join('') + '</div>';
	}
	function quickDlg() {
		var a = quickAll(), l = null; try { l = JSON.parse(K.store('cbs-quick')); } catch (x) {}
		var x = K.box('Shortcuts on Home', '<div class="sms-card in">' + a.map(function (y) { return '<label class="sms-op"><span>' + E(y.t) + '</span><input type="checkbox" value="' + E(y.t) + '"' + (!l || l.indexOf(y.t) > -1 ? ' checked' : '') + '></label>'; }).join('') + '</div><p class="sms-hint">For this phone only.</p><div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Save</button></div>');
		x[0].addEventListener('submit', function (e) { e.preventDefault(); K.store('cbs-quick', JSON.stringify([].map.call(x[0].querySelectorAll('input:checked'), function (i) { return i.value; }))); x[1](); K.draw(); });
	}
	/* System status: every line is a real check (status.php) */
	function status() {
		var e = K.subPage('System status', 'hm-st'); e.innerHTML = '<p class="hm-w">Checking…</p>'; var W = { ok: 'Working', warn: 'Needs attention', off: 'Not set up', err: 'Not working', 'new': 'Nothing to check yet' };
		T.api('sms/status').then(function (d) {
			if (!e.isConnected) return; var o = { err: 0, warn: 1, ok: 2, 'new': 3, off: 4 }, n = d.items.filter(function (x) { return x.st === 'err' || x.st === 'warn'; }).length, l = d.items.slice().sort(function (a, b) { return o[a.st] - o[b.st]; });
			e.innerHTML = '<p class="hm-stt ' + (n ? 'bad' : '') + '">' + (n ? K.many(n, 'thing needs', 'things need') + ' your attention.' : 'Everything that is set up works.') + '</p><div class="sms-card">' + l.map(function (x) { return '<' + (x.go ? 'a href="#' + E(x.go) + '"' : 'div') + ' class="sms-op hm-sr"><span>' + E(x.t) + '<small>' + E(x.s) + '</small></span><em class="' + x.st + '">' + W[x.st] + '</em></' + (x.go ? 'a' : 'div') + '>'; }).join('') + '</div><p class="nt">Checked just now. The app also checks by itself every hour and sends you a notification when something stops working.</p><button type="button" class="hm-l" data-hm="status2">Check again</button>';
		}).catch(function (x) { if (e.isConnected) e.innerHTML = '<p class="hm-w">' + E(x.message) + '</p>'; });
	}

	/* ---- one person after another: #today ---- */
	function names() { return [['all', 'Everyone']].concat((H ? H.lists : []).filter(function (l) { return l.n; }).map(function (l) { return [l.k, l.t]; })); }
	function today() {
		var e = $('.hm-t') || K.subPage('Today’s outreach', 'hm-t'); if (!H) { load(); return; } var n = names(); if (!n.some(function (x) { return x[0] === sel; })) sel = 'all'; if (sel === 'all' && !all().length && list('lapsed').length) sel = 'lapsed';
		var l = list(sel), i = 0; l.forEach(function (x, j) { if (x.peer === at[sel]) i = j; }); var x = l[i], h = '<div class="hm-f" role="group" aria-label="Lists">' + n.filter(function (y) { return list(y[0]).length; }).map(function (y) { return '<button type="button" data-hm="pick" data-k="' + y[0] + '" aria-pressed="' + (y[0] === sel) + '">' + E(y[1]) + ' ' + list(y[0]).length + '</button>'; }).join('') + '</div>';
		if (!x) { e.innerHTML = h + '<p class="hm-ok">' + ic('check') + 'You are done for today.</p>'; return; } var p = E(x.peer), next = l.slice(i + 1).concat(l.slice(0, i)), mine = x.keys.some(function (k) { return k.indexOf('mine|') === 0; });
		h += '<div class="sms-card hm-p">' + K.av(x) + '<h2 dir="auto">' + E(K.label(x)) + '</h2><p>' + E(x.why) + '</p>' + (x.tried ? '<p class="hm-tr">' + E(x.tried) + '</p>' : '') + '<p>' + E(x.num) + '</p><button type="button" class="hm-call" data-a="cl" data-p="' + p + '">' + ic('call') + '<span>Call</span></button>' + K.acts(x).replace(/<button type="button" data-a="cl"[\s\S]*?<\/button>/, '') + (K.cm() ? '<button type="button" class="hm-l cm-rd" data-cm="ready" data-p="' + p + '" data-k="' + E((x.keys[0] || '').split('|')[0]) + '">Ready words for a text</button>' : '') + '<h3 class="hm-hw">How did it go?</h3><div class="hm-q hm-how" role="group" aria-label="How did it go?">' + [['done', '', 'Spoke'], ['done', 'text', 'Sent a text'], ['skip', 'msg', 'Left voicemail'], ['skip', 'na', 'No answer'], ['later', '', 'Follow up later'], ['skip', '', 'Skip for today']].map(function (o) { return '<button type="button" data-hm="' + o[0] + '" data-how="' + o[1] + '" data-p="' + p + '">' + o[2] + '</button>'; }).join('') + '</div><p class="hm-nt">No answer and voicemail come back tomorrow.</p>' + (mine ? '<button type="button" class="hm-l" data-hm="done" data-p="' + p + '">Remove from my call list</button>' : '') + '</div>';
		if (next.length) h += '<h3>Up next</h3><div class="sms-card hm-c">' + next.slice(0, 40).map(function (y) { return '<div class="hm-x"><button type="button" class="sms-row" data-hm="at" data-p="' + E(y.peer) + '">' + K.av(y) + '<span class="sms-t"><b dir="auto">' + E(K.label(y)) + '</b><span dir="auto">' + E(y.why) + '</span></span></button><button type="button" class="sms-ib" data-hm="off" data-p="' + E(y.peer) + '" aria-label="Remove ' + E(K.label(y)) + '" title="Remove">' + ic('close') + '</button></div>'; }).join('') + '</div>';
		e.innerHTML = h;
	}
	function mark(p, what, off, how, until) { // done or skipped, on every list this person was shown from
		var l = list(sel), i = -1; l.forEach(function (x, j) { if (x.peer === p) i = j; }); if (i < 0) return; var x = l[i], nx = l[i + 1] || l[0], was = at[sel], y0 = ($('.hm-t') || {}).scrollTop; if (!off) at[sel] = nx && nx.peer !== p ? nx.peer : ''; var old = JSON.stringify(H);
		H.lists.forEach(function (y) { var n = y.items.length; y.items = y.items.filter(function (z) { return x.keys.indexOf(z.key) < 0; }); y.n -= n - y.items.length; }); H.lists = H.lists.filter(function (y) { return y.n || y.nop; }); today(); K.draw(); var s = $('.hm-t'); if (s) s.scrollTop = off ? y0 : 0;
		var go = function (d) { return Promise.all(x.keys.map(function (k) { return post('home', { 'do': d, key: k, how: how || '', until: until || 0 }); })); };
		if (what === 'done' && !off) { H.did = (H.did || 0) + 1; post('home', { 'do': 'did', on: 1 }).catch(function () {}); }
		go(what).then(function () { T.toast(K.label(x) + (off ? ' was removed.' : what === 'done' ? ': done.' : until ? ' comes back ' + when(new Date(until * 1000)) + '.' : ' comes back tomorrow.'), 'Undo', function () { if (what === 'done' && !off) post('home', { 'do': 'did', on: 0 }).catch(function () {}); go('undo').then(function () { at[sel] = off ? was : p; load(); }).catch(K.err); }); }).catch(function (y) { H = JSON.parse(old); today(); K.draw(); K.err(y); });
	}

	function later(b, p) { var at1 = function (n) { var d = new Date(); d.setDate(d.getDate() + n); d.setHours(8, 0, 0, 0); return Math.round(d / 1000); }; K.pop(b, [['In 3 days', 3], ['In a week', 7], ['In 2 weeks', 14], ['In a month', 30], ['In 3 months', 91]].map(function (x) { return [x[0], function () { mark(p, 'skip', false, 'later', at1(x[1])); }]; })); }

	/* ---- what a call was about ---- */
	function subs() { return String(ln().subjects || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean); }
	function chips(at1, now) { var l = subs().concat(['Left voicemail', 'No answer']); if (now && l.indexOf(now) < 0) l.push(now); return '<div class="hm-q" role="group" aria-label="Subject of the call">' + l.map(function (s) { return '<button type="button" data-hm="subj" ' + at1 + ' data-s="' + E(s) + '" aria-pressed="' + (s === now) + '">' + E(s) + '</button>'; }).join('') + '<button type="button" data-hm="other" ' + at1 + '>Other…</button></div>'; }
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

	/* ---- above the box for writing: suggestions; and the microphone ---- */
	function tools(p) { if (!/^\+/.test(p)) return ''; var o = ln(), b = function (a, i, t) { return '<button type="button" data-hm="' + a + '">' + (i ? ic(i) : '') + t + '</button>'; }; sg = null; return '<div class="hm-sg" aria-live="polite"></div><div class="hm-q hm-tl">' + (+o.aikey && +o.suggest ? b('suggest', 'spark', 'Suggest replies') : '') + '</div>'; }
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
		return '<h3>Help from Claude</h3><div class="sms-card">' + (+o.aikey ? sw('suggest', +o.suggest, 'Suggest replies', 'Three replies to choose from, with your address, times and answers. You change and send.') + sw('aipolish', +o.aipolish, 'Improve my words', 'Warmer, shorter, more professional, or only the spelling.') + sw('aitr', +o.aitr, 'Translate', 'Their text, or yours before you send it.') + sw('aibrief', +o.aibrief, 'Sum up before a call', 'On Details: what you talked about, what you promised, and details they gave.') + sw('ainotes', +o.ainotes, 'Also read my notes', 'Your notes and the notes of recorded calls, for the summary before a call, and to make a text on a call list personal.') + (K.cm() ? K.cm().modelHtml() : '') + op('nokey', 'Remove my Claude key') : op('aikey', 'Add my Claude key', 'For suggested replies, better wording, translation and a summary before a call.')) + '</div><p class="nt">It uses your own Claude account: usually 1¢ or 2¢ each time, or less than ¼¢ with the fast one. Everything here happens only when you tap it. Voicemails and recorded calls are turned into words on your own server, not by Claude. Private conversations are never sent. Anthropic keeps what is sent for 30 days.</p>' +
			'<h3>Connect an AI assistant</h3><div class="sms-card">' + (+o.look ? '<div class="sms-op sms-tx"><label>Add this address in Claude or ChatGPT, as a connector<input type="text" readonly id="hm-url" value="' + E(o.mcp) + '"></label><small>It asks you to sign in here, and you choose what it may see.</small><button type="button" data-d="copylook">Copy</button></div>' +
			o.conns.map(function (x) { var d = function (t) { return new Date(t * 1000).toLocaleDateString([], { month: 'short', day: 'numeric' }); }; return '<div class="sms-op sms-bk1"><span>' + E(x.who) + '<small>' + (x.last ? 'Last looked ' + E(K.stamp(new Date(x.last * 1000).toISOString()).replace(' · ', ', ')) : 'Connected ' + d(x.at)) + '. Sees ' + ['calls'].concat(x.see.map(function (y) { return { people: 'people', texts: 'conversations', notes: 'private notes' }[y]; })).join(', ') + '.' + (x.exp ? ' Ends ' + d(x.exp) + '.' : '') + '</small></span><button type="button" data-d="cutlook" data-id="' + E(x.id) + '">Disconnect</button></div>'; }).join('') + op('ailog', 'What was opened', 'Everything an assistant looked at in the last 90 days.') + op('nolook', 'Turn off', 'Disconnects every assistant right away.') : op('look', 'Turn on', 'Then you add an address in Claude or ChatGPT and sign in.')) + '</div><p class="nt">An assistant can look, and never send, call or change anything. Each one has its own access, which you can end here. What it opens goes to the company that runs it.</p>';
	}
	function set(b, bb) {
		var got = function (d) { K.line(d); K.settings(); };
		if (b === 'aikey') { var x = K.box('Add your Claude key', '<ol class="gv-s"><li><a href="https://platform.claude.com/settings/keys" target="_blank" rel="noopener">Open the Claude Console</a> and sign in. This is separate from a Claude subscription and needs a little credit.</li><li>Create a key and paste it here.</li></ol><label>Key<input type="password" autocomplete="off" spellcheck="false" placeholder="sk-ant-…"></label>' + K.BAD + '<div class="row"><button type="button" class="done" data-d="x">Cancel</button><button type="submit" class="done">Check and save</button></div>'), f = x[0], s = f.querySelector('[type=submit]'); f.addEventListener('submit', function (e) { e.preventDefault(); if (s.disabled) return; s.disabled = true; post('ai', { 'do': 'key', key: f.querySelector('input').value.trim() }).then(function (d) { x[1](); got(d); T.toast('Suggested replies are on.'); }).catch(function (y) { var q = f.querySelector('.sms-bad'); q.textContent = y.message; q.hidden = false; s.disabled = false; }); }); return true; }
		if (b === 'nokey') { K.ask1('Remove your Claude key?', 'The “Suggest replies” button goes away. You can add a key again later.', 'Remove', function () { post('ai', { 'do': 'nokey' }).then(got).catch(K.err); }); return true; }
		if (b === 'look') { post('ai', { 'do': 'look' }).then(got).catch(K.err); return true; }
		if (b === 'nolook') { K.ask1('Turn this off?', 'Every assistant is disconnected right away.', 'Turn off', function () { post('ai', { 'do': 'nolook' }).then(function (d) { got(d); T.toast('Turned off.'); }).catch(K.err); }); return true; }
		if (b === 'cutlook') { bb.disabled = true; post('ai', { 'do': 'cut', id: bb.dataset.id }).then(function (d) { got(d); T.toast('Disconnected.'); }).catch(function (x) { bb.disabled = false; K.err(x); }); return true; }
		if (b === 'ailog') { T.api('sms/ailog').then(function (d) { var W = { waiting: 'Who needs a response', to_call_today: 'Today’s outreach', recent_calls: 'The last calls', find_person: 'Searched for', person: 'Details of', conversation: 'Conversation with', on: 'Connected', off: 'Disconnected', stop: 'Stopped for safety: its key was used twice', no: 'Not allowed' }, last = ''; K.box('What was opened', '<div class="sd-b">' + (d.items.map(function (x) { var s = K.stamp(x.at).split(' · '), h = s[0] !== last ? '<h4 class="oa-d">' + E(s[0]) + '</h4>' : ''; last = s[0]; return h + '<p class="oa-l"><span dir="auto">' + E(x.who) + ': ' + E(W[x.tool] || x.tool) + (x.what && x.tool !== 'no' ? ' ' + E(x.what) : '') + '</span><small>' + E(s[1]) + '</small></p>'; }).join('') || '<p>Nothing yet.</p>') + '</div><div class="row"><button type="button" class="done" data-d="x">Done</button></div>'); }).catch(K.err); return true; }
		if (b === 'copylook') { navigator.clipboard.writeText(ln().mcp).then(function () { T.toast('Copied.'); }).catch(function () { var i = document.getElementById('hm-url'); i.focus(); i.select(); }); return true; }
		return false;
	}

	function click(b) {
		var d = b.dataset, a = d.hm, p = d.p;
		if (a === 'open') { if (H && H.calls.some(function (x) { return x.peer === p && x['new']; })) seen(p); K.go(p); } if (a === 'clear') clear(p); if (a === 'unsnz') snz(p, 0); if (a === 'rx') react(b, { id: d.id }); if (a === 'more') { more[d.k] = d.k === 'z' ? !more.z : 1; K.draw(); } if (a === 'list') { sel = d.k; at = {}; if (K.open() === 'today') today(); else K.to('#today'); } if (a === 'nosubj') K.nosubj();
		if (a === 'pick') { sel = d.k; today(); } if (a === 'at') { at[sel] = p; today(); $('.hm-t').scrollTop = 0; } if (a === 'done' || a === 'skip') mark(p, a, false, d.how); if (a === 'later') later(b, p); if (a === 'status') K.to('#status'); if (a === 'status2') status(); if (a === 'quick') quickDlg(); if (a === 'qgo') quickAll().forEach(function (x) { if (x.t === d.k) x.f(); }); if (a === 'remoff') K.unTodo(d.id); if (a === 'remdone') { b.disabled = true; post('home', { 'do': 'remdone', id: d.id }).then(function () { load(true); T.toast('Done.', 'Undo', function () { post('home', { 'do': 'remback', id: d.id }).then(function () { load(true); }).catch(K.err); }); }).catch(function (x) { b.disabled = false; K.err(x); }); } if (a === 'off') mark(p, 'done', true);
		if (a === 'subj') setSubj(d, b.getAttribute('aria-pressed') === 'true' ? '' : d.s).catch(K.err); if (a === 'other') other({ id: d.id, p: p });
		if (a === 'who') getP(p, d.c); if (a === 'edit') edit(p); if (a === 'card') vcard(p); if (a === 'see') location.hash = '#i/' + encodeURIComponent(p);
		if (a === 'mine') { var on = PM[p].d.mine ? 0 : 1; post('home', { 'do': 'mine', peer: p, on: on }).then(function () { PM[p].d.mine = on; K.redraw(); T.toast(on ? 'Added to your call list, on Home.' : 'Removed from your call list.'); load(true); }).catch(K.err); }
		if (a === 'suggest') suggest(b); if (a === 'use') { put(b.textContent); $('.hm-sg').innerHTML = ''; } if (a === 'nosg') $('.hm-sg').innerHTML = ''; if (a === 'mic') record();
	}
	return { state: function () { return H; }, status: status, left: function () { FR = {}; }, tab: tab, snooze: snooze, seen: seen, wait: wait, clear: clear, mail: mail, load: load, click: click, today: today, subj: subj, needs: needs, chips: chips, person: person, react: react, tools: tools, mic: mic, event: event, set: set, setHtml: setHtml };
};
