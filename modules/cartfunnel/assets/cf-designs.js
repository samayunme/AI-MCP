/* CartFunnel: checkout design gallery with a read-only preview, shown on the Store Checkout screen. */
(function () {
	'use strict';
	var D = window.CartFunnelDesigns;
	var view = document.getElementById('cfa-view');
	if (!D || !view || !D.designs || !D.designs.length) { return; }

	var byId = {};
	D.designs.forEach(function (d) { byId[d.id] = d; });
	var state = { sel: byId[D.current] ? D.current : D.designs[0].id, tab: 'checkout', dark: false, busy: false };

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function $(s, c) { return (c || view).querySelector(s); }
	function api(action, data) {
		return fetch(D.rest + action, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': D.nonce },
			body: JSON.stringify(data || {})
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) { throw new Error(j && j.message ? j.message : 'Request failed (' + r.status + ')'); }
				return j;
			});
		});
	}
	function isStore() {
		var h = view.querySelector('.cfa-head h1');
		return !!h && h.textContent.trim() === 'Store Checkout';
	}
	function storeId() {
		var pick = view.querySelector('[data-pick]');
		if (pick) { return +pick.value || 0; }
		return view.querySelector('[data-off]') ? +D.store || 0 : 0;
	}
	function rerouteStore() {
		if (location.hash === '#/store') { window.dispatchEvent(new HashChangeEvent('hashchange')); } else { location.hash = '#/store'; }
	}

	/* A preview is a picture: shown inside an inert box so nothing in it can be clicked, typed or focused. */
	function shot(html, cls) {
		return '<div class="cfd-shot ' + (cls || '') + '" inert aria-hidden="true">' + html + '</div>';
	}

	function tiles() {
		return D.designs.map(function (d) {
			var on = d.id === state.sel;
			return '<div class="cfd-tile' + (on ? ' is-on' : '') + '" role="button" tabindex="0" data-cfd="' + esc(d.id) + '" aria-pressed="' + on + '" aria-label="' + esc(d.name) + '">' +
				(d.id === D.current && storeId() ? '<span class="cfd-cur">In use</span>' : '') +
				'<div class="cfd-thumb">' + shot(d.checkout, 'cfd-thumb-inner cartfunnel-step') + '</div>' +
				'<div class="cfd-tile-body"><strong>' + esc(d.name) + '</strong><span>' + esc(d.tag) + '</span></div></div>';
		}).join('');
	}

	function preview() {
		var d = byId[state.sel];
		var brand = D.brand ? ' style="--cf-brand:' + esc(D.brand) + ';--cfd-btn:' + esc(D.brand) + ';--cfd-btn-text:' + esc(D.onBrand || '#fff') + '"' : '';
		return '<div class="cfd-bar"><div><h3>' + esc(d.name) + ' <span class="cfa-help">&middot; ' + esc(d.tag) + ' &middot; Preview</span></h3><p>' + esc(d.desc) + '</p></div>' +
			'<div class="cfd-tools"><span class="cfd-seg"><button type="button" data-cfd-tab="checkout" class="' + (state.tab === 'checkout' ? 'is-on' : '') + '">Checkout</button><button type="button" data-cfd-tab="thankyou" class="' + (state.tab === 'thankyou' ? 'is-on' : '') + '">Thank you</button></span>' +
			'<span class="cfd-seg"><button type="button" data-cfd-dark="0" class="' + (!state.dark ? 'is-on' : '') + '">Light theme</button><button type="button" data-cfd-dark="1" class="' + (state.dark ? 'is-on' : '') + '">Dark theme</button></span></div></div>' +
			'<div class="cfd-canvas' + (state.dark ? ' is-dark' : '') + '"' + brand + '>' + shot(d[state.tab], 'cartfunnel-step') + '</div>';
	}

	function buttons() {
		var cur = storeId(), d = byId[state.sel];
		if (state.busy) { return '<span class="cfa-help">Working&hellip;</span>'; }
		return '<button type="button" class="cfa-btn" data-cfd-new>Create as a new funnel</button>' +
			(cur ? '<button type="button" class="cfa-btn is-primary" data-cfd-apply' + (D.current === d.id ? ' disabled' : '') + '>' + (D.current === d.id ? 'In use on Store Checkout' : 'Apply to Store Checkout') + '</button>'
				: '<button type="button" class="cfa-btn is-primary" data-cfd-store>Create Store Checkout with this design</button>');
	}

	function actions(text, bad) {
		var note = text || ('Preview only, with sample data. On your site, colors, fonts and buttons come from your theme' + (D.brand ? ' and your CartFunnel color' : '') + '.');
		return '<span class="cfa-help"' + (text ? ' style="color:' + (bad ? '#b91c1c' : '#15803d') + ';font-weight:600"' : '') + '>' + esc(note) + '</span>' + buttons();
	}

	function render(box, text, bad) {
		$('.cfd-grid', box).innerHTML = tiles();
		$('.cfd-preview', box).innerHTML = preview();
		$('.cfd-actions', box).innerHTML = actions(text, bad);
		var sel = $('[data-cfd-select]', box);
		if (sel) { sel.value = state.sel; }
	}

	function pick(box, id) {
		state.sel = id;
		state.tab = 'checkout';
		render(box);
		$('.cfd-preview', box).scrollIntoView({ behavior: 'smooth', block: 'start' });
	}

	function build() {
		var box = document.createElement('div');
		box.className = 'cfa-card cfd-gallery';
		box.innerHTML = '<div class="cfd-intro"><div><h2>Checkout designs</h2><p class="cfa-help">Pick a design to preview its checkout and thank-you pages below. Every design follows your theme colors.</p></div>' +
			'<label class="cfd-pick"><span class="cfa-help">Design</span><select data-cfd-select>' + D.designs.map(function (d) { return '<option value="' + esc(d.id) + '">' + esc(d.name) + ' (' + esc(d.tag) + ')</option>'; }).join('') + '</select></label></div>' +
			'<div class="cfd-grid"></div><div class="cfd-preview"></div><div class="cfd-actions"></div>';
		view.appendChild(box);
		render(box);

		box.addEventListener('change', function (e) {
			if (e.target.matches('[data-cfd-select]')) { state.sel = e.target.value; state.tab = 'checkout'; render(box); }
		});
		box.addEventListener('keydown', function (e) {
			var tile = e.target.closest && e.target.closest('[data-cfd]');
			if (tile && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); pick(box, tile.getAttribute('data-cfd')); }
		});
		box.addEventListener('click', function (e) {
			var tile = e.target.closest('[data-cfd]');
			if (tile && box.contains(tile)) { pick(box, tile.getAttribute('data-cfd')); return; }
			var t = e.target.closest('button');
			if (!t || !box.contains(t) || t.disabled) { return; }
			if (t.hasAttribute('data-cfd-tab')) { state.tab = t.getAttribute('data-cfd-tab'); render(box); return; }
			if (t.hasAttribute('data-cfd-dark')) { state.dark = t.getAttribute('data-cfd-dark') === '1'; render(box); return; }
			var d = byId[state.sel];
			if (t.hasAttribute('data-cfd-apply')) {
				if (!window.confirm('Apply "' + d.name + '" to your Store Checkout?\n\nThis replaces the layout of its checkout and thank-you pages. Changes you made to those pages in Elementor will be overwritten.')) { return; }
				state.busy = true; render(box);
				api('apply', { design: d.id, funnel: storeId() }).then(function () {
					D.current = d.id; state.busy = false; render(box, '"' + d.name + '" is now live on your Store Checkout.');
				}).catch(function (err) { state.busy = false; render(box, err.message, true); });
				return;
			}
			if (t.hasAttribute('data-cfd-store') || t.hasAttribute('data-cfd-new')) {
				var store = t.hasAttribute('data-cfd-store');
				state.busy = true; render(box);
				api('create', { design: d.id, store: store ? 1 : 0 }).then(function (f) {
					state.busy = false;
					if (store) { D.current = d.id; D.store = f.id; rerouteStore(); } else { location.hash = '#/funnel/' + f.id; }
				}).catch(function (err) { state.busy = false; render(box, err.message, true); });
			}
		});
	}

	function mount() {
		if (isStore() && !view.querySelector('.cfd-gallery') && !view.querySelector('.cfa-loading')) { build(); }
	}
	new MutationObserver(mount).observe(view, { childList: true });
	mount();
})();
