/* Chabad Line: text size, zoom, light or dark, and the color of my messages. Kept on this device. Runs in the head, before anything is shown.
   Text follows the phone's own font size (CSS preferred-text-scale); the phone's screen zoom works by itself. */
window.CBSDisplay = (function () {
	'use strict';
	var D = { t: 'phone', z: 1, th: 'phone', c: 'light' }, h = document.documentElement, rules = null;
	try { var s = JSON.parse(localStorage.getItem('cbs-disp') || '{}'); Object.keys(D).forEach(function (k) { if (s[k] !== undefined) D[k] = s[k]; }); } catch (e) {}
	function dark() { // the styles ask the phone; a choice made here answers instead
		if (!rules) { rules = []; [].forEach.call(document.styleSheets, function (x) { try { (function walk(l) { [].forEach.call(l, function (r) { if (r.media && /prefers-color-scheme/.test(r.media.mediaText)) rules.push([r, r.media.mediaText]); if (r.cssRules) walk(r.cssRules); }); })(x.cssRules); } catch (e) {} }); }
		rules.forEach(function (r) { var w = D.th === 'phone' ? r[1] : r[1].replace(/\(prefers-color-scheme:\s*(dark|light)\)/g, function (m, a) { return a === D.th ? '(min-width: 0px)' : '(max-width: 0px)'; }); if (r[0].media.mediaText !== w) r[0].media.mediaText = w; });
		[].forEach.call(document.querySelectorAll('meta[name=theme-color]'), function (m) { var c = m.dataset.c || (m.dataset.c = m.content), d = /dark/.test(m.media); if (!D.c0) D.c0 = {}; D.c0[d ? 'dark' : 'light'] = c; m.content = D.th === 'phone' ? c : (D.c0[D.th] || c); });
		if (D.th !== 'phone') [].forEach.call(document.querySelectorAll('meta[name=theme-color]'), function (m) { m.content = D.c0[D.th] || m.content; });
		h.dataset.th = D.th;
	}
	function apply() {
		if (D.t === 'phone') { delete h.dataset.fs; h.style.removeProperty('--myfs'); } else { h.dataset.fs = 1; h.style.setProperty('--myfs', D.t); }
		h.dataset.c = D.c; var v = document.querySelector('meta[name=viewport]'), z = matchMedia('(pointer: coarse)').matches ? +D.z || 1 : 1, w = z === 1 ? 'width=device-width, initial-scale=1' : 'initial-scale=' + z + ', minimum-scale=' + z + ', maximum-scale=' + z; if (v && v.content !== w) v.content = w; h.style.setProperty('--unz', 1 / z); dark();
	}
	function phone() { // the phone's own text size, 1 = regular; 0 = this browser does not say
		var e = document.createElement('div'); e.style.cssText = 'position:absolute;visibility:hidden;width:calc(100px * env(preferred-text-scale, 0))'; h.appendChild(e); var n = e.getBoundingClientRect().width / 100; e.remove(); return Math.round(n * 100) / 100;
	}
	apply();
	return { get: function () { return D; }, phone: phone, set: function (k, v) { D[k] = v; var o = { t: D.t, z: D.z, th: D.th, c: D.c }; try { localStorage.setItem('cbs-disp', JSON.stringify(o)); } catch (e) {} apply(); } };
})();
