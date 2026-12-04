/* Brownie admin script (vanilla JS). Author: Saiful Pantho. Toasts, copy buttons, tool switches, presets, search, folds. */
(function () {
'use strict';
var d = document, wrap = d.querySelector('.brownie-wrap'), L = window.brownieL10n || {}, stack;
if (!wrap) { return; }
// Shorthand: querySelectorAll as an array.
function $$(s, r) { return [].slice.call((r || d).querySelectorAll(s)); }

// Show a toast in the bottom-right stack; closes itself after 4 seconds.
function toast(c, type) {
	var t = d.createElement('div'), b = d.createElement('div'), x = d.createElement('button');
	if (!stack) { stack = d.createElement('div'); stack.className = 'brownie-toasts'; stack.setAttribute('aria-live', 'polite'); wrap.appendChild(stack); }
	t.className = 'brownie-toast is-' + type; b.className = 'brownie-toast-body';
	if (typeof c === 'string') { b.textContent = c; } else { b.appendChild(c); }
	x.type = 'button'; x.className = 'brownie-toast-x'; x.textContent = '×'; x.setAttribute('aria-label', L.close || 'Close');
	// Fade the toast out, then remove it.
	function close() { t.classList.add('is-out'); setTimeout(function () { t.remove(); }, 200); }
	x.onclick = close; t.appendChild(b); t.appendChild(x); stack.appendChild(t); setTimeout(close, 4000);
}

// Success/info notices become toasts; errors, warnings and inline notices stay in place.
$$('.notice-success, .notice-info, .notice.updated').forEach(function (n) {
	if (n.classList.contains('inline') || n.querySelector('form, input') || n.textContent.length > 400) { return; }
	var c = d.createElement('div');
	[].forEach.call(n.childNodes, function (k) { c.appendChild(k.cloneNode(true)); });
	toast(c, n.classList.contains('notice-info') ? 'info' : 'success'); n.remove();
});

// Copy buttons: data-brownie-copy is "#element-id" (its value or text) or a literal text.
d.addEventListener('click', function (e) {
	var b = e.target.closest('[data-brownie-copy]'), a, el, txt, label;
	if (!b) { return; }
	a = b.getAttribute('data-brownie-copy'); el = a.charAt(0) === '#' ? d.querySelector(a) : null;
	if (a.charAt(0) === '#' && !el) { return; }
	txt = el ? (typeof el.value === 'string' ? el.value : el.textContent) : a;
	if (!navigator.clipboard) { prompt('Copy:', txt); return; }
	label = b.getAttribute('data-label') || b.textContent; b.setAttribute('data-label', label);
	navigator.clipboard.writeText(txt).then(function () {
		b.textContent = '✓ ' + (L.copied || 'Copied'); clearTimeout(b._t);
		b._t = setTimeout(function () { b.textContent = label; }, 2000);
	}, function () {});
});

// Connections page: wizard (choose an AI, show its steps, live pairing status).
(function () {
	var w = d.getElementById('brownie-conn-wizard');
	// Open the wizard from "Connect an AI" buttons.
	$$('[data-conn-open]').forEach(function (a) { a.addEventListener('click', function (e) { if (w) { e.preventDefault(); w.open = true; w.scrollIntoView({ behavior: 'smooth' }); } }); });
	if (!w) { return; }
	w.classList.add('is-js');
	var radios = $$('input[name="brownie_conn_ai"]', w);
	// Show only the steps of the chosen AI and keep the pairing form and name in step with it.
	function pick() {
		var v = (radios.filter(function (r) { return r.checked; })[0] || {}).value, nm = { 'claude-code': 'Claude Code', codex: 'Codex', dsh: 'DSH' };
		$$('.brownie-conn-panel', w).forEach(function (p) { p.classList.toggle('is-on', (p.getAttribute('data-conn-ai') || '').split(' ').indexOf(v) > -1); });
		$$('[data-conn-ai-field]', w).forEach(function (f) { if (v === 'codex' || v === 'claude-code') { f.value = v; } });
		$$('[data-conn-ai-name]', w).forEach(function (n) { if (nm[v]) { n.textContent = nm[v]; } });
	}
	radios.forEach(function (r) { r.addEventListener('change', pick); });
	pick();
	var live = w.querySelector('.brownie-conn-live');
	if (!live) { return; }
	var secs = +live.getAttribute('data-secs') || 60, left = secs, polls = 0, msg = live.querySelector('.brownie-conn-live-msg'), cnt = live.querySelector('.brownie-conn-secs'), bar = live.querySelector('.brownie-conn-bar i'), t0 = Date.now(), tick, poll;
	bar.style.animationDuration = secs + 's';
	// Stop the timers and show the final message.
	function end(cls, text) {
		clearInterval(tick); clearInterval(poll); live.classList.add('is-done', cls); msg.textContent = text;
		if (cls === 'is-ok') { live.querySelector('a').hidden = false; }
	}
	// Count down once a second; give up shortly after the key expires.
	tick = setInterval(function () { left = Math.max(0, secs - Math.round((Date.now() - t0) / 1000)); cnt.textContent = left + 's'; if (Date.now() - t0 > 70000) { end('is-bad', w.getAttribute('data-live-exp')); } }, 1000);
	// Ask the server every 3 seconds whether the key was used (only the key's id is sent, never the key).
	function ask() {
		var f = new FormData(); f.append('action', 'brownie_pairing_status'); f.append('nonce', live.getAttribute('data-nonce')); f.append('hash', live.getAttribute('data-hash'));
		fetch(w.getAttribute('data-ajax'), { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
			var s = j && j.success && j.data ? j.data.status : '';
			if (s === 'connected') { end('is-ok', '\u00a0' + w.getAttribute('data-live-ok') + ' ' + j.data.ai); } else if (s === 'expired') { end('is-bad', w.getAttribute('data-live-exp')); }
		}, function () {});
	}
	poll = setInterval(ask, 3000);
})();

// Tools page only from here on.
var grid = d.getElementById('brownie-tool-grid');
if (!grid) { return; }
var boxes = $$('.brownie-tool-box', grid), rows = $$('.brownie-tool-row', grid), q = d.getElementById('brownie-tool-search'), note = d.getElementById('brownie-unsaved-note'), filter = 'all', SK = 'brownieOpenBoxes';
// Box keys that count as SEO for the "SEO only" preset (plus every read tool).
var SEO = ['seo', 'redirects'];
// Get one tool row's switch.
function cb(r) { return r.querySelector('.brownie-tool-cb'); }
// Read the boxes the user opened from sessionStorage.
function opened() { try { return JSON.parse(sessionStorage.getItem(SK)) || []; } catch (e) { return []; } }
// Open boxes the user opened before, or that the server opened (search or Try it target).
function restore() { var s = opened(); boxes.forEach(function (b) { b.open = b.hasAttribute('data-forced') || s.indexOf(b.getAttribute('data-box')) > -1; }); }
// Remember open boxes (not while a search auto-opens them).
function remember() {
	if (q && q.value.trim()) { return; }
	try { sessionStorage.setItem(SK, JSON.stringify(boxes.filter(function (b) { return b.open; }).map(function (b) { return b.getAttribute('data-box'); }))); } catch (e) {}
}
restore();
boxes.forEach(function (b) {
	b.addEventListener('toggle', remember);
	// A click on a switch inside the summary must not fold the box.
	$$('summary .brownie-switch', b).forEach(function (s) { s.addEventListener('click', function (e) { e.stopPropagation(); }); });
});

// Refresh live counts, master switch states and the unsaved note.
function sync() {
	var dirty = 0;
	boxes.forEach(function (b) {
		var rs = $$('.brownie-tool-row', b), on = 0, n = 0, tick = 0, m = b.querySelector('.brownie-box-master'), p, c, i;
		rs.forEach(function (r) {
			c = cb(r); i = c ? c.checked : r.getAttribute('data-enabled') === '1';
			if (i && !r.hasAttribute('data-guard')) { on++; }
			if (c) { n++; tick += c.checked ? 1 : 0; r.setAttribute('data-enabled', c.checked ? '1' : '0'); dirty += (c.checked ? '1' : '0') !== c.getAttribute('data-orig') ? 1 : 0; }
		});
		if (m && n) {
			p = tick > 0 && tick < n; m.checked = tick === n;
			if (p) { m.setAttribute('data-state', 'partial'); } else { m.removeAttribute('data-state'); }
			m.setAttribute('aria-checked', m.checked ? 'true' : 'false');
			m.setAttribute('aria-label', p ? (L.some || 'Some tools on') : m.getAttribute('data-label'));
		}
		b.querySelector('.brownie-tool-box-count').textContent = (L.count || '%1$d of %2$d on').replace('%1$d', on).replace('%2$d', rs.length);
	});
	if (note) { note.textContent = dirty ? dirty + ' ' + (L.unsaved || 'unsaved change(s)') : ''; }
}

// Apply search text and filter pill; while searching, open boxes with matches.
function apply() {
	var s = q ? q.value.trim().toLowerCase() : '';
	boxes.forEach(function (b) {
		var v = 0;
		$$('.brownie-tool-row', b).forEach(function (r) {
			var g = r.hasAttribute('data-guard'), en = r.getAttribute('data-enabled') === '1', k = r.getAttribute('data-kind'), ok = !s || (r.getAttribute('data-search') || '').indexOf(s) > -1;
			if (filter === 'on') { ok = ok && en && !g; } else if (filter === 'off') { ok = ok && (!en || g); } else if (filter === 'read' || filter === 'write') { ok = ok && k === filter; } else if (filter === 'ext') { ok = ok && r.getAttribute('data-ext') === '1'; }
			r.style.display = ok ? '' : 'none'; v += ok ? 1 : 0;
		});
		b.style.display = v ? '' : 'none';
		if (s) { b.open = v > 0; }
	});
	if (!s) { restore(); }
}

// Set switches for a preset (guard-disabled tools stay as they are); nothing is saved.
function preset(kind, btn) {
	rows.forEach(function (r) {
		var c = cb(r), rd = r.getAttribute('data-kind') === 'read';
		if (c && !r.hasAttribute('data-guard')) { c.checked = kind === 'all' || (kind === 'read' && rd) || (kind === 'seo' && (rd || SEO.indexOf(r.getAttribute('data-box')) > -1)); }
	});
	$$('.brownie-presets .button').forEach(function (o) { o.classList.toggle('is-active', o === btn); });
	sync(); toast(L.preset || 'Preset applied — press Save to keep it', 'info');
}

// Set the switches of the given rows (visible ones only) on or off.
function setRows(list, v) { list.forEach(function (r) { var c = cb(r); if (c && r.style.display !== 'none') { c.checked = v; } }); sync(); }

$$('.brownie-box-master', grid).forEach(function (m) { m.addEventListener('change', function () { setRows($$('.brownie-tool-row', m.closest('.brownie-tool-box')), m.checked); }); });
rows.forEach(function (r) { if (cb(r)) { cb(r).addEventListener('change', sync); } });
if (q) { q.addEventListener('input', apply); }
$$('.brownie-tool-pill').forEach(function (p) {
	p.onclick = function () { $$('.brownie-tool-pill').forEach(function (o) { o.classList.toggle('is-active', o === p); }); filter = p.getAttribute('data-filter') || 'all'; apply(); };
});
$$('[data-brownie-preset]').forEach(function (b) { b.onclick = function () { preset(b.getAttribute('data-brownie-preset'), b); }; });
[['brownie-enable-visible', true], ['brownie-disable-visible', false]].forEach(function (a) { var e = d.getElementById(a[0]); if (e) { e.onclick = function () { setRows(rows, a[1]); }; } });
if (q && q.value) { apply(); }
sync();
})();
