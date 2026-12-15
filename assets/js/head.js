/*! JT Consent runtime. Printed inline as the first element in <head>. */
(function (w, d) {
	'use strict';
	var C = w.JTC_CONFIG;
	if (!C || w.JTConsent) return;

	var S = C.s || {};
	var has = Object.prototype.hasOwnProperty;
	var temp = {};          // services allowed for this page view only ("Inhalt laden")
	var listeners = [];
	var state = read();

	/* ------------------------------------------------------------------ state */

	function read() {
		var m = d.cookie.match(new RegExp('(?:^|; )' + C.cookie + '=([^;]*)'));
		if (!m) return null;
		try {
			var s = JSON.parse(decodeURIComponent(m[1]));
			if (!s || s.v !== C.v || !Array.isArray(s.c)) return null;
			var cats = [];
			for (var i = 0; i < s.c.length; i++) {
				if (typeof s.c[i] === 'string' && /^[a-z0-9_-]+$/.test(s.c[i])) cats.push(s.c[i]);
			}
			var svcs = {};
			if (s.s && typeof s.s === 'object' && !Array.isArray(s.s)) {
				for (var k in s.s) {
					if (has.call(s.s, k) && /^[a-z0-9:._-]+$/i.test(k)) svcs[k] = !!s.s[k];
				}
			}
			return {
				v: C.v,
				id: (typeof s.id === 'string' && /^[0-9a-f-]{36}$/i.test(s.id)) ? s.id.toLowerCase() : uuid(),
				t: typeof s.t === 'number' ? s.t : Math.floor(Date.now() / 1000),
				c: cats,
				s: svcs
			};
		} catch (e) { return null; }
	}

	function write(s) {
		var exp = new Date(Date.now() + C.days * 864e5).toUTCString();
		d.cookie = C.cookie + '=' + encodeURIComponent(JSON.stringify(s)) + '; expires=' + exp +
			'; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
	}

	function uuid() {
		if (w.crypto && w.crypto.randomUUID) return w.crypto.randomUUID();
		if (w.crypto && w.crypto.getRandomValues) {
			var b = new Uint8Array(16);
			w.crypto.getRandomValues(b);
			b[6] = (b[6] & 15) | 64;
			b[8] = (b[8] & 63) | 128;
			var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
			return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
		}
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
			var r = Math.random() * 16 | 0;
			return (c === 'x' ? r : (r & 3 | 8)).toString(16);
		});
	}

	function catOf(id, fallback) {
		return S[id] ? S[id].c : (fallback || 'marketing');
	}

	function allowed(id, cat) {
		cat = id ? catOf(id, cat) : (cat || 'marketing');
		if (cat === 'necessary') return true;
		if (id && temp[id]) return true;
		if (!state) return false;
		if (id && state.s && has.call(state.s, id)) return !!state.s[id];
		return state.c.indexOf(cat) > -1;
	}

	/* ------------------------------------------------------------------ classification */

	function hostAllowed(h) {
		for (var i = 0; i < C.allow.length; i++) {
			var a = C.allow[i];
			if (h === a || h.slice(-(a.length + 1)) === '.' + a) return true;
		}
		return false;
	}

	function classify(url) {
		url = String(url || '');
		var lu = url.toLowerCase();
		if (!lu || /^(data|blob|about|javascript):/.test(lu)) return null;
		for (var id in S) {
			if (!has.call(S, id)) continue;
			var p = S[id].p;
			for (var i = 0; i < p.length; i++) {
				if (lu.indexOf(p[i]) > -1) return S[id].c === 'necessary' ? null : { id: id, c: S[id].c };
			}
		}
		if (C.strict) {
			try {
				var u = new URL(url, location.href);
				var h = u.hostname.toLowerCase();
				if (/^https?:$/.test(u.protocol) && h !== location.hostname && !hostAllowed(h)) {
					return { id: 'host:' + h, c: 'marketing' };
				}
			} catch (e) { /* ignore */ }
		}
		return null;
	}

	/* ------------------------------------------------------------------ Google Consent Mode v2 */

	function gcmState() {
		var g = function (cat) { return allowed(null, cat) ? 'granted' : 'denied'; };
		return {
			ad_storage: g('marketing'),
			ad_user_data: g('marketing'),
			ad_personalization: g('marketing'),
			analytics_storage: g('statistics'),
			functionality_storage: 'granted',
			personalization_storage: g('preferences'),
			security_storage: 'granted'
		};
	}

	if (C.gcm) {
		w.dataLayer = w.dataLayer || [];
		w.gtag = w.gtag || function () { w.dataLayer.push(arguments); };
		var def = gcmState();
		if (!state) {
			for (var k in def) if (k !== 'functionality_storage' && k !== 'security_storage') def[k] = 'denied';
		}
		def.wait_for_update = 500;
		w.gtag('consent', 'default', def);
		w.gtag('set', 'ads_data_redaction', true);
	}

	/* ------------------------------------------------------------------ dynamic interception */

	var NP = Node.prototype, EP = Element.prototype;
	var origAppend = NP.appendChild, origInsert = NP.insertBefore, origReplace = NP.replaceChild;
	var origSetAttr = EP.setAttribute;
	var srcDesc = {};

	function neutralize(el, r, src) {
		origSetAttr.call(el, 'data-jtc-src', src);
		origSetAttr.call(el, 'data-jtc-service', r.id);
		origSetAttr.call(el, 'data-jtc-category', r.c);
		el.removeAttribute('src');
		if (el.tagName === 'SCRIPT') {
			var t = el.getAttribute('type');
			if (t) origSetAttr.call(el, 'data-jtc-type', t);
			origSetAttr.call(el, 'type', 'text/plain');
		} else {
			el.classList.add('jtc-hidden');
		}
		el.__jtcDyn = true;
	}

	function check(node) {
		if (!node || (node.nodeType !== 1 && node.nodeType !== 11)) return;
		var t = node.nodeType === 1 ? node.tagName : '';
		if ((t === 'SCRIPT' || t === 'IFRAME') && !node.hasAttribute('data-jtc-skip')) {
			var src = node.getAttribute('src');
			if (!src) return;
			var r = classify(src);
			if (r && !allowed(r.id, r.c)) neutralize(node, r, src);
			return;
		}
		if (node.querySelectorAll) {
			var list = node.querySelectorAll('script[src],iframe[src]');
			for (var i = 0; i < list.length; i++) check(list[i]);
		}
	}

	function after(node) {
		if (!node) return;
		if (node.__jtcDyn && node.tagName === 'IFRAME' && !node.__jtcPh) {
			addPlaceholder(node);
			return;
		}
		if ((node.nodeType === 1 || node.nodeType === 11) && node.querySelectorAll) {
			var frames = node.querySelectorAll('iframe[data-jtc-service]');
			for (var i = 0; i < frames.length; i++) {
				if (frames[i].__jtcDyn && !frames[i].__jtcPh) addPlaceholder(frames[i]);
			}
		}
	}

	NP.appendChild = function (n) { check(n); var r = origAppend.call(this, n); after(n); return r; };
	NP.insertBefore = function (n, ref) { check(n); var r = origInsert.call(this, n, ref); after(n); return r; };
	NP.replaceChild = function (n, old) { check(n); var r = origReplace.call(this, n, old); after(n); return r; };
	['append', 'prepend', 'before', 'after', 'replaceWith'].forEach(function (m) {
		var o = EP[m];
		if (!o) return;
		EP[m] = function () {
			for (var i = 0; i < arguments.length; i++) check(arguments[i]);
			var r = o.apply(this, arguments);
			for (var j = 0; j < arguments.length; j++) after(arguments[j]);
			return r;
		};
	});
	EP.setAttribute = function (name, value) {
		var t = this.tagName;
		if ((t === 'SCRIPT' || t === 'IFRAME') && String(name).toLowerCase() === 'src' && !this.hasAttribute('data-jtc-skip')) {
			var r = classify(value);
			if (r && !allowed(r.id, r.c)) {
				neutralize(this, r, String(value));
				if (this.isConnected) after(this);
				return;
			}
		}
		return origSetAttr.apply(this, arguments);
	};
	['HTMLScriptElement', 'HTMLIFrameElement'].forEach(function (n) {
		var P = w[n] && w[n].prototype;
		var desc = P && Object.getOwnPropertyDescriptor(P, 'src');
		if (!desc || !desc.set) return;
		srcDesc[n] = desc;
		Object.defineProperty(P, 'src', {
			configurable: true,
			enumerable: desc.enumerable,
			get: function () { return desc.get.call(this); },
			set: function (v) {
				if (!this.hasAttribute('data-jtc-skip')) {
					var r = classify(v);
					if (r && !allowed(r.id, r.c)) {
						neutralize(this, r, String(v));
						if (this.isConnected) after(this);
						return;
					}
				}
				desc.set.call(this, v);
			}
		});
	});

	// Safety net for iframes injected via innerHTML.
	if (w.MutationObserver) {
		new MutationObserver(function (muts) {
			for (var i = 0; i < muts.length; i++) {
				var added = muts[i].addedNodes;
				for (var j = 0; j < added.length; j++) {
					var n = added[j];
					if (n.nodeType !== 1) continue;
					var frames = n.tagName === 'IFRAME' ? [n] : (n.querySelectorAll ? n.querySelectorAll('iframe[src]') : []);
					for (var f = 0; f < frames.length; f++) {
						var fr = frames[f];
						if (fr.hasAttribute('data-jtc-skip') || fr.hasAttribute('data-jtc-service')) continue;
						var src = fr.getAttribute('src');
						var r = src && classify(src);
						if (r && !allowed(r.id, r.c)) { neutralize(fr, r, src); after(fr); }
					}
				}
			}
		}).observe(d.documentElement, { childList: true, subtree: true });
	}

	/* ------------------------------------------------------------------ placeholders */

	function fmt(s, id) {
		var svc = S[id] || {};
		var name = svc.n || id.replace(/^host:/, '');
		return String(s).replace(/\{service\}/g, name).replace(/\{provider\}/g, svc.pr || name);
	}

	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function addPlaceholder(el) {
		var id = el.getAttribute('data-jtc-service');
		var uid = 'jtcd' + Math.random().toString(36).slice(2, 9);
		el.__jtcPh = true;
		origSetAttr.call(el, 'data-jtc-id', uid);
		var t = C.t, svc = S[id] || {};
		var ph = d.createElement('div');
		ph.className = 'jtc-ph';
		ph.setAttribute('data-jtc-for', uid);
		ph.setAttribute('data-jtc-service', id);
		var wd = parseInt(el.getAttribute('width'), 10), ht = parseInt(el.getAttribute('height'), 10);
		if (wd > 0 && ht > 0) ph.style.aspectRatio = wd + ' / ' + ht;
		var safeLink = (svc.l && /^https?:\/\//i.test(svc.l)) ? svc.l : '';
		ph.innerHTML = '<div class="jtc-ph__inner"><p class="jtc-ph__text">' + esc(fmt(t.ph_text, id)) + '</p>' +
			'<div class="jtc-ph__actions"><button type="button" class="jtc-btn jtc-btn--primary" data-jtc-load="' + esc(id) + '">' + esc(t.ph_load) + '</button>' +
			(id.indexOf('host:') === 0 ? '' : '<button type="button" class="jtc-btn" data-jtc-always="' + esc(id) + '">' + esc(fmt(t.ph_always, id)) + '</button>') + '</div>' +
			(safeLink ? '<a class="jtc-ph__link" href="' + esc(safeLink) + '" target="_blank" rel="noopener nofollow">' + esc(t.privacy_link) + '</a>' : '') + '</div>';
		if (el.parentNode) origInsert.call(el.parentNode, ph, el);
		fitPlaceholder(ph);
	}

	function fitPlaceholder(ph) {
		var p = ph.parentElement;
		if (!p) return;
		var cs = w.getComputedStyle(p);
		if (cs.position !== 'static' && (parseFloat(cs.paddingTop) > 0 || parseFloat(cs.paddingBottom) > 0) && p.clientHeight > 0) {
			ph.classList.add('jtc-ph--fill'); // classic padding-top responsive wrapper
		}
	}

	/* ------------------------------------------------------------------ release */

	var releasing = false, pending = false, queue = [];

	function release() {
		if (releasing) { pending = true; return; }
		releasing = true;
		var items = d.querySelectorAll('[data-jtc-category]');
		queue = [];
		for (var i = 0; i < items.length; i++) {
			var el = items[i];
			if (el.classList.contains('jtc-ph')) {
				// Standalone placeholders (e.g. Elementor JS video overlay) disappear once allowed.
				if (!el.hasAttribute('data-jtc-for') && allowed(el.getAttribute('data-jtc-service'), el.getAttribute('data-jtc-category'))) {
					var parent = el.parentNode;
					if (parent) {
						if (parent.classList) parent.classList.remove('jtc-has-ph');
						parent.removeChild(el);
					}
				}
				continue;
			}
			if (allowed(el.getAttribute('data-jtc-service'), el.getAttribute('data-jtc-category'))) queue.push(el);
		}
		next();
	}

	function next() {
		var el = queue.shift();
		if (!el) {
			releasing = false;
			if (pending) { pending = false; release(); }
			return;
		}
		var tag = el.tagName;
		if (tag === 'SCRIPT') return runScript(el, next);
		if (tag === 'IFRAME') {
			var src = el.getAttribute('data-jtc-src');
			strip(el);
			el.classList.remove('jtc-hidden');
			var uid = el.getAttribute('data-jtc-id');
			if (uid && /^[a-z0-9_-]+$/i.test(uid)) {
				var ph = d.querySelector('.jtc-ph[data-jtc-for="' + uid + '"]');
				if (ph && ph.parentNode) ph.parentNode.removeChild(ph);
			}
			if (srcDesc.HTMLIFrameElement) srcDesc.HTMLIFrameElement.set.call(el, src); else origSetAttr.call(el, 'src', src);
		} else if (tag === 'IMG') {
			var s = el.getAttribute('data-jtc-src'), ss = el.getAttribute('data-jtc-srcset');
			strip(el);
			if (ss) origSetAttr.call(el, 'srcset', ss);
			origSetAttr.call(el, 'src', s);
		} else if (tag === 'LINK') {
			var h = el.getAttribute('data-jtc-href');
			strip(el);
			origSetAttr.call(el, 'href', h);
		} else {
			strip(el);
			el.classList.remove('jtc-blocked');
		}
		next();
	}

	function strip(el) {
		['data-jtc-src', 'data-jtc-srcset', 'data-jtc-href', 'data-jtc-service', 'data-jtc-category'].forEach(function (a) {
			el.removeAttribute(a);
		});
	}

	function runScript(old, done) {
		var src = old.getAttribute('data-jtc-src');
		var type = old.getAttribute('data-jtc-type');
		if (old.__jtcDyn && src && old.isConnected) {
			strip(old);
			if (type) origSetAttr.call(old, 'type', type); else old.removeAttribute('type');
			old.removeAttribute('data-jtc-type');
			srcDesc.HTMLScriptElement ? srcDesc.HTMLScriptElement.set.call(old, src) : origSetAttr.call(old, 'src', src);
			return done();
		}
		if (!old.parentNode) return done();
		var s = d.createElement('script');
		for (var i = 0; i < old.attributes.length; i++) {
			var a = old.attributes[i];
			if (a.name === 'type' || a.name.indexOf('data-jtc-') === 0) continue;
			origSetAttr.call(s, a.name, a.value);
		}
		if (type) origSetAttr.call(s, 'type', type);
		var finished = false;
		var fin = function () { if (!finished) { finished = true; done(); } };
		if (src) {
			var waits = !old.hasAttribute('async');
			s.async = false;
			if (waits) {
				s.onload = s.onerror = fin;
				setTimeout(fin, 4000);
			}
			if (srcDesc.HTMLScriptElement) srcDesc.HTMLScriptElement.set.call(s, src); else origSetAttr.call(s, 'src', src);
			origInsert.call(old.parentNode, s, old);
			old.parentNode.removeChild(old);
			if (!waits) fin();
		} else {
			s.text = old.text;
			origInsert.call(old.parentNode, s, old);
			old.parentNode.removeChild(old);
			fin();
		}
	}

	/* ------------------------------------------------------------------ cookies */

	function deleteCookies(names) {
		var all = d.cookie.split('; ').map(function (c) { return c.split('=')[0]; });
		var host = location.hostname, parts = host.split('.');
		var domains = ['', host, '.' + host];
		if (parts.length > 2) domains.push('.' + parts.slice(-2).join('.'));
		var sec = location.protocol === 'https:' ? '; Secure' : '';
		names.forEach(function (pat) {
			pat = String(pat || '').trim();
			if (!pat) return;
			var re = new RegExp('^' + pat.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*') + '$');
			all.forEach(function (n) {
				if (!re.test(n) || n === C.cookie) return;
				domains.forEach(function (dm) {
					var base = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (dm ? '; domain=' + dm : '');
					d.cookie = base;
					d.cookie = base + '; SameSite=Lax' + sec;
				});
			});
		});
	}

	/* ------------------------------------------------------------------ public API */

	function log(action) {
		if (!C.log || !state) return;
		var body = JSON.stringify({ id: state.id, a: action, c: state.c, s: state.s || {}, v: C.v, u: location.pathname });
		try {
			if (navigator.sendBeacon) navigator.sendBeacon(C.log, new Blob([body], { type: 'application/json' }));
			else fetch(C.log, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' } });
		} catch (e) { /* ignore */ }
	}

	function set(cats, services, action) {
		var before = {};
		for (var id in S) if (has.call(S, id)) before[id] = allowed(id);
		var beforeCats = C.cats.map(function (c) { return allowed(null, c); });

		state = { v: C.v, id: (state && state.id) || uuid(), t: Math.floor(Date.now() / 1000), c: cats.slice(), s: services || {} };
		write(state);

		var revoked = false, names = [];
		for (var sid in S) {
			if (has.call(S, sid) && before[sid] && !allowed(sid)) { revoked = true; names = names.concat(S[sid].k || []); }
		}
		C.cats.forEach(function (c, i) { if (beforeCats[i] && !allowed(null, c)) revoked = true; });

		if (C.gcm) w.gtag('consent', 'update', gcmState());
		if (w.dataLayer) w.dataLayer.push({ event: 'jtc_consent_update', jtc_categories: state.c });
		log(action || 'custom');
		if (names.length) deleteCookies(names);
		listeners.forEach(function (fn) { try { fn(state); } catch (e) { /* ignore */ } });
		d.dispatchEvent(new CustomEvent('jtc:consent', { detail: state }));

		if (revoked && C.reload) { location.reload(); return; }
		release();
	}

	w.JTConsent = {
		config: C,
		get: function () { return state; },
		decided: function () { return !!state; },
		has: function (key) { return S[key] ? allowed(key) : allowed(null, key); },
		set: set,
		acceptAll: function () { set(C.cats, {}, 'accept_all'); },
		rejectAll: function () { set([], {}, 'reject_all'); },
		allowService: function (id, persist) {
			if (!persist) { temp[id] = true; release(); return; }
			var s = {}, k;
			var cur = state ? state.s || {} : {};
			for (k in cur) if (has.call(cur, k)) s[k] = cur[k];
			s[id] = true;
			set(state ? state.c : [], s, 'service');
		},
		onChange: function (fn) { listeners.push(fn); },
		open: function () { w.__jtcOpen = true; d.dispatchEvent(new CustomEvent('jtc:open')); },
		release: release,
		classify: classify
	};

	/* ------------------------------------------------------------------ boot */

	d.addEventListener('click', function (e) {
		var b = e.target && e.target.closest && e.target.closest('[data-jtc-load],[data-jtc-always],a[href="#jtc-settings"],.jtc-open-settings');
		if (!b) return;
		e.preventDefault();
		if (b.hasAttribute('data-jtc-load')) w.JTConsent.allowService(b.getAttribute('data-jtc-load'), false);
		else if (b.hasAttribute('data-jtc-always')) w.JTConsent.allowService(b.getAttribute('data-jtc-always'), true);
		else w.JTConsent.open();
	});

	function boot() {
		var phs = d.querySelectorAll('.jtc-ph');
		for (var i = 0; i < phs.length; i++) fitPlaceholder(phs[i]);
		if (state) release();
	}
	if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', boot); else boot();
})(window, document);
