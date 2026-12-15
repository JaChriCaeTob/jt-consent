/*! JT Consent banner UI */
(function (w, d) {
	'use strict';
	var API = w.JTConsent;
	var root = d.getElementById('jtc');
	if (!API || !root) return;

	var dialog = root.querySelector('.jtc__dialog');
	var views = { main: root.querySelector('[data-jtc-view="main"]'), settings: root.querySelector('[data-jtc-view="settings"]') };
	var floatBtn = d.getElementById('jtc-float');
	var lastFocus = null;

	function $all(sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }

	function show(view) {
		lastFocus = d.activeElement;
		root.hidden = false;
		d.documentElement.classList.add('jtc-open');
		setView(view || 'main');
		if (floatBtn) floatBtn.hidden = true;
	}

	function hide() {
		root.hidden = true;
		d.documentElement.classList.remove('jtc-open');
		if (floatBtn) floatBtn.hidden = false;
		if (lastFocus && lastFocus.focus) lastFocus.focus();
	}

	function setView(name) {
		views.main.hidden = name !== 'main';
		views.settings.hidden = name !== 'settings';
		if (name === 'settings') syncToggles();
		dialog.focus({ preventScroll: true });
	}

	function syncToggles() {
		var st = API.get();
		$all('[data-jtc-toggle-cat]').forEach(function (cb) {
			if (cb.disabled) return;
			cb.checked = !!st && API.has(cb.getAttribute('data-jtc-toggle-cat'));
			cb.indeterminate = false;
		});
		$all('[data-jtc-toggle-svc]').forEach(function (cb) {
			cb.checked = !!st && API.has(cb.getAttribute('data-jtc-toggle-svc'));
		});
		$all('[data-jtc-toggle-cat]').forEach(updateCatState);
	}

	function svcBoxes(cat) {
		return $all('[data-jtc-toggle-svc]').filter(function (b) {
			return b.getAttribute('data-jtc-svc-cat') === cat;
		});
	}

	function findCatBox(cat) {
		var boxes = $all('[data-jtc-toggle-cat]');
		for (var i = 0; i < boxes.length; i++) {
			if (boxes[i].getAttribute('data-jtc-toggle-cat') === cat) return boxes[i];
		}
		return null;
	}

	function updateCatState(catBox) {
		if (catBox.disabled) return;
		var boxes = svcBoxes(catBox.getAttribute('data-jtc-toggle-cat'));
		if (!boxes.length) return;
		var on = boxes.filter(function (b) { return b.checked; }).length;
		catBox.checked = on === boxes.length;
		catBox.indeterminate = on > 0 && on < boxes.length;
	}

	function collect() {
		var cats = [], services = {};
		$all('[data-jtc-toggle-cat]').forEach(function (cb) {
			if (cb.disabled) return;
			var cat = cb.getAttribute('data-jtc-toggle-cat');
			var boxes = svcBoxes(cat);
			if (cb.checked && !cb.indeterminate) {
				cats.push(cat);
			} else if (boxes.length) {
				boxes.forEach(function (b) { if (b.checked) services[b.getAttribute('data-jtc-toggle-svc')] = true; });
			}
		});
		$all('[data-jtc-toggle-svc]').forEach(function (b) {
			var c = b.getAttribute('data-jtc-svc-cat');
			if (cats.indexOf(c) > -1 && !b.checked) services[b.getAttribute('data-jtc-toggle-svc')] = false;
		});
		return { cats: cats, services: services };
	}

	root.addEventListener('click', function (e) {
		var b = e.target && e.target.closest && e.target.closest('[data-jtc-action]');
		if (!b) return;
		var a = b.getAttribute('data-jtc-action');
		if (a === 'accept') { API.acceptAll(); hide(); }
		else if (a === 'reject') { API.rejectAll(); hide(); }
		else if (a === 'settings') setView('settings');
		else if (a === 'back') setView('main');
		else if (a === 'save') { var r = collect(); API.set(r.cats, r.services, 'custom'); hide(); }
	});

	root.addEventListener('change', function (e) {
		var t = e.target;
		if (t.hasAttribute('data-jtc-toggle-cat')) {
			svcBoxes(t.getAttribute('data-jtc-toggle-cat')).forEach(function (b) { b.checked = t.checked; });
			t.indeterminate = false;
		} else if (t.hasAttribute('data-jtc-toggle-svc')) {
			var cb = findCatBox(t.getAttribute('data-jtc-svc-cat'));
			if (cb) updateCatState(cb);
		}
	});

	root.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			if (API.decided()) { hide(); return; }
			if (views.settings && !views.settings.hidden) { setView('main'); return; }
		}
		if (e.key !== 'Tab' || dialog.getAttribute('aria-modal') !== 'true') return;
		var f = Array.prototype.slice.call(dialog.querySelectorAll('a[href], button, input:not([disabled]), summary'))
			.filter(function (el) { return el.offsetParent !== null; });
		if (!f.length) return;
		var first = f[0], last = f[f.length - 1];
		if (e.shiftKey && d.activeElement === first) { e.preventDefault(); last.focus(); }
		else if (!e.shiftKey && d.activeElement === last) { e.preventDefault(); first.focus(); }
	});

	if (floatBtn) floatBtn.addEventListener('click', function () { show('settings'); });
	d.addEventListener('jtc:open', function () { show('settings'); });

	function catLabel(cat) {
		var rows = $all('[data-jtc-cat]');
		for (var i = 0; i < rows.length; i++) {
			if (rows[i].getAttribute('data-jtc-cat') === cat) {
				var lab = rows[i].querySelector('.jtc-cat__label');
				if (lab) return lab.textContent;
			}
		}
		return cat;
	}

	function renderStatus() {
		var st = API.get();
		$doc('[data-jtc-status-id]').forEach(function (el) { el.textContent = st ? st.id : '–'; });
		$doc('[data-jtc-status-date]').forEach(function (el) { el.textContent = st ? new Date(st.t * 1000).toLocaleString() : '–'; });
		$doc('[data-jtc-status-cats]').forEach(function (el) {
			if (!st || !Array.isArray(st.c)) { el.textContent = '–'; return; }
			var names = st.c.map(catLabel);
			el.textContent = names.length ? names.join(', ') : catLabel('necessary');
		});
	}
	function $doc(sel) { return Array.prototype.slice.call(d.querySelectorAll(sel)); }
	API.onChange(renderStatus);
	renderStatus();

	if (!API.decided()) show('main');
	else if (w.__jtcOpen) show('settings');
	else if (floatBtn) floatBtn.hidden = false;
})(window, document);
