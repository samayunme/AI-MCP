/* CartFunnel admin app. Plain JavaScript, no build step. Talks to POST ai-mcp/v1/cartfunnel/<action>. */
(function () {
	'use strict';
	var A = window.CartFunnelAdmin || {};
	var root = document.getElementById('cartfunnel-app');
	if (!root) { return; }

	/* ---------- Helpers ---------- */

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function api(action, data) {
		return fetch(A.rest + action, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': A.nonce },
			body: JSON.stringify(data || {})
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) { throw new Error(j && j.message ? j.message : 'Request failed (' + r.status + ')'); }
				return j;
			});
		});
	}
	var $ = function (sel, ctx) { return (ctx || root).querySelector(sel); };
	var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); };
	function money(v) {
		var n = Number(v || 0);
		return (A.currency || '$') + n.toLocaleString(undefined, { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
	}
	function num(v) { return Number(v || 0).toLocaleString(); }
	function clone(o) { return JSON.parse(JSON.stringify(o)); }
	function debounce(fn, ms) { var t; return function () { var a = arguments, s = this; clearTimeout(t); t = setTimeout(function () { fn.apply(s, a); }, ms); }; }
	function getPath(o, p) { return p.split('.').reduce(function (x, k) { return x == null ? undefined : x[k]; }, o); }
	function setPath(o, p, v) {
		var ks = p.split('.'), cur = o;
		for (var i = 0; i < ks.length - 1; i++) {
			if (cur[ks[i]] == null || typeof cur[ks[i]] !== 'object') { cur[ks[i]] = {}; }
			cur = cur[ks[i]];
		}
		cur[ks[ks.length - 1]] = v;
	}
	function typeInfo(t) { return (A.types || {})[t] || { label: t, color: '#64748b' }; }
	function badge(t) { var i = typeInfo(t); return '<span class="cfa-type" style="--c:' + esc(i.color) + '">' + esc(i.label) + '</span>'; }

	var toastEl = document.createElement('div');
	toastEl.className = 'cfa-toast';
	toastEl.hidden = true;
	document.body.appendChild(toastEl);
	var toastTimer;
	function toast(msg, type) {
		toastEl.textContent = msg;
		toastEl.className = 'cfa-toast' + (type ? ' is-' + type : '');
		toastEl.hidden = false;
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { toastEl.hidden = true; }, type === 'error' ? 6000 : 2600);
	}
	function fail(e) { toast(e && e.message ? e.message : String(e), 'error'); }

	function modal(title, body, buttons) {
		return new Promise(function (resolve) {
			var wrap = document.createElement('div');
			wrap.className = 'cfa cfa-modal-wrap';
			var btns = (buttons || [{ label: 'Close', value: null }]).map(function (b, i) {
				return '<button type="button" class="cfa-btn ' + (b.primary ? 'is-primary' : '') + (b.danger ? ' is-danger' : '') + '" data-i="' + i + '">' + esc(b.label) + '</button>';
			}).join('');
			wrap.innerHTML = '<div class="cfa-modal" role="dialog" aria-modal="true"><div class="cfa-modal-head"><h2>' + esc(title) + '</h2><button type="button" class="cfa-x" data-close aria-label="Close">&times;</button></div><div class="cfa-modal-body">' + body + '</div><div class="cfa-modal-foot">' + btns + '</div></div>';
			document.body.appendChild(wrap);
			function close(v) { wrap.remove(); resolve(v); }
			wrap.addEventListener('click', function (e) {
				if (e.target === wrap || e.target.closest('[data-close]')) { close(null); return; }
				var b = e.target.closest('[data-i]');
				if (b) {
					var def = buttons[+b.getAttribute('data-i')];
					close(typeof def.value === 'function' ? def.value(wrap) : def.value);
				}
			});
			var first = wrap.querySelector('input, textarea, select');
			if (first) { first.focus(); }
			wrap._close = close;
			if (buttons && buttons.onOpen) { buttons.onOpen(wrap); }
		});
	}
	function confirmBox(title, text, label) {
		return modal(title, '<p>' + esc(text) + '</p>', [{ label: 'Cancel', value: false }, { label: label || 'Delete', value: true, danger: true }]);
	}
	function copyText(t) {
		if (navigator.clipboard) { navigator.clipboard.writeText(t).then(function () { toast('Copied'); }); }
	}
	document.addEventListener('click', function (e) {
		var c = e.target.closest('.cfa [data-copy]');
		if (c) { copyText(c.getAttribute('data-copy')); }
	});
	function download(name, text, mime) {
		var a = document.createElement('a');
		a.href = URL.createObjectURL(new Blob([text], { type: mime || 'application/json' }));
		a.download = name;
		document.body.appendChild(a);
		a.click();
		setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
	}
	function sw(attrs, on) { return '<label class="cfa-switch"><input type="checkbox" ' + attrs + (on ? ' checked' : '') + '><span></span></label>'; }
	function field(label, input, help) { return '<div class="cfa-field"><label class="cfa-label">' + esc(label) + '</label>' + input + (help ? '<p class="cfa-help">' + help + '</p>' : '') + '</div>'; }
	function toggleRow(label, attrs, on, help) {
		return '<div class="cfa-toggle-row"><div><strong>' + esc(label) + '</strong>' + (help ? '<p class="cfa-help">' + help + '</p>' : '') + '</div>' + sw(attrs, on) + '</div>';
	}
	function options(list, cur) {
		return list.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(cur) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('');
	}
	function empty(icon, title, text, action) {
		return '<div class="cfa-empty"><span class="dashicons ' + icon + '"></span><h3>' + esc(title) + '</h3><p>' + esc(text) + '</p>' + (action || '') + '</div>';
	}

	/* ---------- Products ---------- */

	var P = {};
	function loadProducts(ids) {
		ids = (ids || []).filter(function (id) { return id && !P[id]; });
		if (!ids.length) { return Promise.resolve(); }
		return api('search_products', { ids: ids }).then(function (list) { list.forEach(function (p) { P[p.id] = p; }); });
	}
	function productThumb(p) {
		return p && p.image ? '<img src="' + esc(p.image) + '" alt="">' : '<span class="dashicons dashicons-products"></span>';
	}
	/* A search box that lists products and calls onPick(product). */
	function picker(box, onPick, placeholder) {
		box.innerHTML = '<div class="cfa-picker"><span class="dashicons dashicons-search"></span><input type="search" placeholder="' + esc(placeholder || 'Search products by name or SKU…') + '"><div class="cfa-picker-list" hidden></div></div>';
		var input = $('input', box), list = $('.cfa-picker-list', box);
		var run = debounce(function () {
			api('search_products', { search: input.value }).then(function (items) {
				items.forEach(function (p) { P[p.id] = p; });
				list.innerHTML = items.length ? items.map(function (p) {
					return '<button type="button" data-id="' + p.id + '">' + productThumb(p) + '<span>' + esc(p.name) + '</span><em>' + esc(p.price_html) + '</em></button>';
				}).join('') : '<p class="cfa-help">No products found.</p>';
				list.hidden = false;
			}).catch(fail);
		}, 250);
		input.addEventListener('input', run);
		input.addEventListener('focus', run);
		list.addEventListener('click', function (e) {
			var b = e.target.closest('[data-id]');
			if (!b) { return; }
			list.hidden = true;
			input.value = '';
			onPick(P[+b.getAttribute('data-id')]);
		});
		document.addEventListener('click', function (e) { if (!box.contains(e.target)) { list.hidden = true; } });
	}
	var discountTypes = [['none', 'No discount'], ['percent', '% off'], ['amount', A.currency + ' off'], ['price', 'Fixed price']];

	/* ---------- Shell ---------- */

	var nav = [['dashboard', 'Dashboard'], ['funnels', 'Funnels'], ['store', 'Store Checkout'], ['settings', 'Settings']];
	root.innerHTML = '<header class="cfa-top"><a class="cfa-brand" href="#/dashboard"><span class="cfa-logo"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M2 3h16l-5.5 6.5V16l-5 2v-8.5z"/></svg></span>CartFunnel<small>v' + esc(A.version) + '</small></a><nav class="cfa-nav">' +
		nav.map(function (n) { return '<a href="#/' + n[0] + '" data-nav="' + n[0] + '">' + n[1] + '</a>'; }).join('') +
		'</nav><a class="cfa-btn is-primary" href="#/new"><span class="dashicons dashicons-plus-alt2"></span>Create New Funnel</a></header><main class="cfa-view" id="cfa-view"></main>';
	var view = $('#cfa-view');
	function setNav(k) { $$('[data-nav]').forEach(function (a) { a.classList.toggle('is-active', a.getAttribute('data-nav') === k); }); }
	function loading() { view.innerHTML = '<div class="cfa-loading"><span class="cfa-spin"></span>Loading…</div>'; }
	function go(hash) { if (location.hash === hash) { route(); } else { location.hash = hash; } }

	var guard = null; // Unsaved changes check for the step editor.
	function route() {
		if (guard && guard() && !window.confirm('You have unsaved changes. Leave anyway?')) { history.back(); return; }
		guard = null;
		view.onclick = null;
		view.onchange = null;
		var parts = (location.hash || '#/' + (A.start || 'dashboard')).replace(/^#\/?/, '').split('/');
		var r = parts[0] || 'dashboard';
		loading();
		window.scrollTo(0, 0);
		try {
			if (r === 'funnels') { setNav('funnels'); return funnelsView(); }
			if (r === 'new') { setNav('funnels'); return newView(); }
			if (r === 'funnel') { setNav('funnels'); return funnelView(+parts[1], parts[2] || 'steps'); }
			if (r === 'step') { setNav('funnels'); return stepView(+parts[1], parts[2] || ''); }
			if (r === 'store') { setNav('store'); return storeView(); }
			if (r === 'settings') { setNav('settings'); return settingsView(); }
			setNav('dashboard');
			return dashboardView();
		} catch (e) { fail(e); }
	}
	window.addEventListener('hashchange', route);
	window.addEventListener('beforeunload', function (e) { if (guard && guard()) { e.preventDefault(); e.returnValue = ''; } });

	/* ---------- Charts ---------- */

	function chart(series, key, label) {
		var max = Math.max.apply(null, series.map(function (d) { return d[key]; }).concat([1]));
		var bars = series.map(function (d) {
			var h = Math.round(d[key] / max * 100);
			var v = key === 'revenue' ? money(d[key]) : num(d[key]);
			return '<div class="cfa-bar" title="' + esc(d.day + ': ' + v) + '"><span style="height:' + Math.max(h, d[key] ? 3 : 0) + '%"></span></div>';
		}).join('');
		var first = series.length ? series[0].day : '', last = series.length ? series[series.length - 1].day : '';
		return '<div class="cfa-chart"><div class="cfa-chart-head"><strong>' + esc(label) + '</strong><span class="cfa-help">' + esc(first) + ' – ' + esc(last) + '</span></div><div class="cfa-bars">' + bars + '</div></div>';
	}
	function stat(label, value, icon) {
		return '<div class="cfa-stat"><span class="dashicons ' + icon + '"></span><div><span class="cfa-stat-val">' + value + '</span><span class="cfa-stat-label">' + esc(label) + '</span></div></div>';
	}
	function rangeSelect(cur) {
		return '<select class="cfa-range" data-range>' + options([[7, 'Last 7 days'], [30, 'Last 30 days'], [90, 'Last 90 days'], [365, 'Last 12 months']], cur) + '</select>';
	}

	/* ---------- Dashboard ---------- */

	var dashDays = 30;
	function dashboardView() {
		Promise.all([api('get_dashboard', { days: dashDays }), api('list_funnels', { per_page: 5 })]).then(function (res) {
			var d = res[0], f = res[1], t = d.totals;
			var h = '<div class="cfa-head"><div><h1>Dashboard</h1><p class="cfa-help">How your funnels are doing.</p></div><div class="cfa-row">' + rangeSelect(dashDays) + '</div></div>';
			if (!A.woo) { h += '<div class="cfa-notice is-warn">WooCommerce is not active. Checkout, offers and revenue need it.</div>'; }
			if (A.cfStore) { h += '<div class="cfa-notice is-warn"><strong>CartFlows Store Checkout is on.</strong> It sends every checkout to CartFlows, so a CartFunnel Store Checkout would never be reached. Turn it off in CartFlows when you switch.</div>'; }
			h += '<div class="cfa-stats">' + stat('Revenue', money(t.revenue), 'dashicons-chart-area') + stat('Orders', num(t.orders), 'dashicons-cart') + stat('Conversion rate', t.rate + '%', 'dashicons-chart-line') + stat('Visits', num(t.visits), 'dashicons-visibility') + stat('Offers accepted', num(t.offers), 'dashicons-thumbs-up') + stat('Order bumps', num(t.bumps), 'dashicons-plus-alt') + '</div>';
			h += '<div class="cfa-grid-2">' + '<div class="cfa-card">' + chart(d.series, 'revenue', 'Revenue') + '</div><div class="cfa-card">' + chart(d.series, 'visits', 'Visits') + '</div></div>';
			var top = d.top.length ? '<table class="cfa-table"><thead><tr><th>Funnel</th><th>Visits</th><th>Revenue</th></tr></thead><tbody>' + d.top.map(function (r) {
				return '<tr><td><a href="#/funnel/' + r.id + '">' + esc(r.title) + '</a></td><td>' + num(r.visits) + '</td><td>' + money(r.revenue) + '</td></tr>';
			}).join('') + '</tbody></table>' : '<p class="cfa-help">No visits in this period yet.</p>';
			var orders = d.orders.length ? '<table class="cfa-table"><thead><tr><th>Order</th><th>Funnel</th><th>Status</th><th>Total</th></tr></thead><tbody>' + d.orders.map(function (o) {
				return '<tr><td><a href="' + esc(o.edit) + '">#' + esc(o.number) + '</a> ' + esc(o.name) + '<br><small class="cfa-help">' + esc(o.date) + '</small></td><td>' + esc(o.funnel) + '</td><td><span class="cfa-pill">' + esc(o.status) + '</span></td><td>' + esc(o.total) + '</td></tr>';
			}).join('') + '</tbody></table>' : '<p class="cfa-help">Orders placed through a funnel show up here.</p>';
			h += '<div class="cfa-grid-2"><div class="cfa-card"><h2>Top funnels</h2>' + top + '</div><div class="cfa-card"><h2>Latest funnel orders</h2>' + orders + '</div></div>';
			if (!f.total) {
				h += '<div class="cfa-card cfa-hero"><div><h2>Create your first funnel</h2><p>Pick a template, choose your products and publish. Every step is a page you can design with ' + (A.elementor ? 'Elementor' : 'the block editor') + '.</p></div><a class="cfa-btn is-primary is-lg" href="#/new">Create New Funnel</a></div>';
			} else {
				h += '<div class="cfa-card"><div class="cfa-card-head"><h2>Recent funnels</h2><a href="#/funnels">View all</a></div>' + f.items.map(funnelLine).join('') + '</div>';
			}
			view.innerHTML = h;
			$('[data-range]', view).addEventListener('change', function (e) { dashDays = +e.target.value; dashboardView(); });
		}).catch(function (e) { view.innerHTML = '<div class="cfa-notice is-error">' + esc(e.message) + '</div>'; });
	}
	function stepChips(types) {
		return '<span class="cfa-chips">' + types.map(function (t) { var i = typeInfo(t); return '<i style="--c:' + esc(i.color) + '" title="' + esc(i.label) + '"></i>'; }).join('') + '</span>';
	}
	function funnelLine(f) {
		return '<a class="cfa-line" href="#/funnel/' + f.id + '"><strong>' + esc(f.title) + '</strong>' + stepChips(f.types) + '<span class="cfa-status is-' + f.status + '">' + (f.status === 'live' ? 'Live' : 'Draft') + '</span>' + (f.store ? '<span class="cfa-pill is-accent">Store Checkout</span>' : '') + '</a>';
	}

	/* ---------- Funnels list ---------- */

	var listState = { search: '', status: '', page: 1 };
	function funnelsView() {
		view.innerHTML = '<div class="cfa-head"><div><h1>Funnels</h1><p class="cfa-help">Every funnel is a series of pages: landing, optin, checkout, upsell, downsell and thank you.</p></div><div class="cfa-row"><button type="button" class="cfa-btn" data-import><span class="dashicons dashicons-upload"></span>Import</button><button type="button" class="cfa-btn" data-import-cf hidden><span class="dashicons dashicons-migrate"></span>Import from CartFlows</button><a class="cfa-btn is-primary" href="#/new"><span class="dashicons dashicons-plus-alt2"></span>Create New Funnel</a></div></div>' +
			'<div class="cfa-card cfa-list-card"><div class="cfa-toolbar"><div class="cfa-tabs-inline">' + [['', 'All'], ['live', 'Live'], ['draft', 'Draft']].map(function (s) { return '<button type="button" data-status="' + s[0] + '" class="' + (listState.status === s[0] ? 'is-active' : '') + '">' + s[1] + '</button>'; }).join('') + '</div><input type="search" placeholder="Search funnels" value="' + esc(listState.search) + '" data-search></div><div data-list><div class="cfa-loading"><span class="cfa-spin"></span>Loading…</div></div></div><input type="file" accept=".json,application/json" hidden data-file>';
		loadList();
		api('get_cartflows_status', {}).then(function (s) { if (s.funnels) { $('[data-import-cf]', view).hidden = false; } }).catch(function () {});
		$('[data-search]', view).addEventListener('input', debounce(function (e) { listState.search = e.target.value; listState.page = 1; loadList(); }, 300));
		view.onclick = listClick;
		$('[data-file]', view).addEventListener('change', importFile);
	}
	function loadList() {
		var box = $('[data-list]', view);
		api('list_funnels', { search: listState.search, status: listState.status, page: listState.page }).then(function (r) {
			if (!r.items.length) {
				box.innerHTML = listState.search || listState.status ? '<p class="cfa-help cfa-pad">No funnels match.</p>' : empty('dashicons-filter', 'No funnels yet', 'Create one from a template in a few clicks.', '<a class="cfa-btn is-primary" href="#/new">Create New Funnel</a>');
				return;
			}
			box.innerHTML = '<table class="cfa-table cfa-funnels"><thead><tr><th>Funnel</th><th>Steps</th><th>Status</th><th>Created</th><th class="cfa-right">Actions</th></tr></thead><tbody>' + r.items.map(function (f) {
				return '<tr data-id="' + f.id + '"><td><a class="cfa-strong" href="#/funnel/' + f.id + '">' + esc(f.title) + '</a>' + (f.store ? ' <span class="cfa-pill is-accent">Store Checkout</span>' : '') + '</td><td>' + stepChips(f.types) + ' <span class="cfa-help">' + f.steps + '</span></td><td>' + sw('data-live="' + f.id + '"', f.status === 'live') + ' <span class="cfa-status is-' + f.status + '">' + (f.status === 'live' ? 'Live' : 'Draft') + '</span></td><td>' + esc(f.date) + '</td><td class="cfa-right cfa-actions">' +
					'<a class="cfa-icon" href="#/funnel/' + f.id + '" title="Edit"><span class="dashicons dashicons-edit"></span></a>' +
					(f.url ? '<a class="cfa-icon" href="' + esc(f.url) + '" target="_blank" rel="noopener" title="View"><span class="dashicons dashicons-visibility"></span></a>' : '') +
					'<button type="button" class="cfa-icon" data-dup="' + f.id + '" title="Duplicate"><span class="dashicons dashicons-admin-page"></span></button>' +
					'<button type="button" class="cfa-icon" data-export="' + f.id + '" title="Export"><span class="dashicons dashicons-download"></span></button>' +
					'<button type="button" class="cfa-icon is-danger" data-del="' + f.id + '" title="Delete"><span class="dashicons dashicons-trash"></span></button></td></tr>';
			}).join('') + '</tbody></table>' + (r.pages > 1 ? '<div class="cfa-pager">' + (r.page > 1 ? '<button type="button" class="cfa-btn" data-page="' + (r.page - 1) + '">Previous</button>' : '') + '<span class="cfa-help">Page ' + r.page + ' of ' + r.pages + '</span>' + (r.page < r.pages ? '<button type="button" class="cfa-btn" data-page="' + (r.page + 1) + '">Next</button>' : '') + '</div>' : '');
			$$('[data-live]', box).forEach(function (c) {
				c.addEventListener('change', function () {
					api('update_funnel', { id: +c.getAttribute('data-live'), status: c.checked ? 'live' : 'draft' }).then(function () { toast(c.checked ? 'Funnel is live' : 'Funnel is a draft'); loadList(); }).catch(fail);
				});
			});
		}).catch(function (e) { box.innerHTML = '<p class="cfa-notice is-error">' + esc(e.message) + '</p>'; });
	}
	function listClick(e) {
		var t = e.target.closest('[data-status],[data-page],[data-dup],[data-export],[data-del],[data-import],[data-import-cf]');
		if (!t || !view.contains(t)) { return; }
		if (t.hasAttribute('data-status')) { listState.status = t.getAttribute('data-status'); listState.page = 1; $$('[data-status]', view).forEach(function (b) { b.classList.toggle('is-active', b === t); }); loadList(); }
		else if (t.hasAttribute('data-page')) { listState.page = +t.getAttribute('data-page'); loadList(); }
		else if (t.hasAttribute('data-dup')) { api('duplicate_funnel', { id: +t.getAttribute('data-dup') }).then(function () { toast('Funnel copied (as a draft)', 'success'); loadList(); }).catch(fail); }
		else if (t.hasAttribute('data-export')) { exportFunnel(+t.getAttribute('data-export')); }
		else if (t.hasAttribute('data-del')) {
			confirmBox('Delete funnel?', 'The funnel and its step pages go to the Trash.').then(function (ok) {
				if (ok) { api('delete_funnel', { id: +t.getAttribute('data-del') }).then(function () { toast('Funnel deleted'); loadList(); }).catch(fail); }
			});
		}
		else if (t.hasAttribute('data-import')) { $('[data-file]', view).click(); }
		else if (t.hasAttribute('data-import-cf')) { cartflowsImport(); }
	}
	function exportFunnel(id) {
		api('export_funnel', { id: id }).then(function (d) {
			download('cartfunnel-' + (d.title || 'funnel').toLowerCase().replace(/[^a-z0-9]+/g, '-') + '.json', JSON.stringify(d, null, 2));
		}).catch(fail);
	}
	function importFile(e) {
		var f = e.target.files[0];
		if (!f) { return; }
		var rd = new FileReader();
		rd.onload = function () {
			var data;
			try { data = JSON.parse(rd.result); } catch (err) { toast('That file is not valid JSON.', 'error'); return; }
			api('import_funnel', { data: data }).then(function (r) { toast('Funnel imported as a draft', 'success'); go('#/funnel/' + r.id); }).catch(fail);
		};
		rd.readAsText(f);
		e.target.value = '';
	}
	function cartflowsImport() {
		api('get_cartflows_status', {}).then(function (s) {
			var rows = s.flows.map(function (f) {
				return '<tr><td><strong>' + esc(f.title) + '</strong><br><small class="cfa-help">' + f.steps + ' steps · ' + esc(f.status) + '</small></td><td class="cfa-right">' + (f.imported ? '<a href="#/funnel/' + f.imported + '" data-close>Imported, open</a>' : '<button type="button" class="cfa-btn is-sm" data-cfimp="' + f.id + '">Import</button>') + '</td></tr>';
			}).join('');
			var body = '<p>Copies funnels, step pages, Elementor layouts, products, order bumps and offers into CartFunnel. CartFlows itself is not changed. Imported funnels arrive as drafts so you can check them first.</p>' + (s.store_checkout ? '<div class="cfa-notice is-warn">CartFlows Store Checkout is on. Turn it off in CartFlows before you make a CartFunnel funnel your Store Checkout.</div>' : '') + '<table class="cfa-table">' + rows + '</table>';
			var btns = [{ label: 'Close', value: null }, { label: 'Import all', primary: true, value: 'all' }];
			btns.onOpen = function (wrap) {
				wrap.addEventListener('click', function (e) {
					var b = e.target.closest('[data-cfimp]');
					if (!b) { return; }
					b.disabled = true; b.textContent = 'Importing…';
					api('import_cartflows', { id: +b.getAttribute('data-cfimp') }).then(function (r) { showImport(r); wrap._close(null); loadList(); }).catch(function (err) { b.disabled = false; b.textContent = 'Import'; fail(err); });
				});
			};
			modal('Import from CartFlows', body, btns).then(function (v) {
				if (v === 'all') { toast('Importing…'); api('import_cartflows', { id: 0 }).then(function (r) { showImport(r); loadList(); }).catch(fail); }
			});
		}).catch(fail);
	}
	function showImport(r) {
		var ok = r.results.filter(function (x) { return x.funnel && !x.skipped; });
		var notes = [].concat.apply([], ok.map(function (x) { return x.notes || []; }));
		toast(ok.length ? 'Imported ' + ok.length + ' funnel' + (ok.length > 1 ? 's' : '') + ' as drafts' : 'Nothing new to import', 'success');
		if (notes.length) { modal('Import notes', '<ul class="cfa-list">' + notes.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('') + '</ul><p class="cfa-help">Check each step\'s design in ' + (A.elementor ? 'Elementor' : 'the editor') + ' before you set the funnel live.</p>'); }
	}

	/* ---------- New funnel ---------- */

	function newView() {
		var chosen = [];
		var tpl = 'sales';
		var cards = (A.templates || []).map(function (t) {
			return '<button type="button" class="cfa-tpl' + (t.id === tpl ? ' is-active' : '') + '" data-tpl="' + esc(t.id) + '"><div class="cfa-tpl-flow">' + (t.steps.length ? t.steps.map(function (s) { var i = typeInfo(s); return '<span style="--c:' + esc(i.color) + '">' + esc(i.label) + '</span>'; }).join('<i class="dashicons dashicons-arrow-right-alt"></i>') : '<span class="is-blank">+</span>') + '</div><strong>' + esc(t.name) + '</strong><p>' + esc(t.description) + '</p></button>';
		}).join('');
		view.innerHTML = '<div class="cfa-head"><div><a class="cfa-back" href="#/funnels"><span class="dashicons dashicons-arrow-left-alt2"></span>Funnels</a><h1>Create a new funnel</h1></div></div>' +
			'<div class="cfa-card"><div class="cfa-grid-2">' + field('Funnel name', '<input type="text" data-title placeholder="e.g. Logo Design Course launch">') + '<div class="cfa-field"><label class="cfa-label">Products for the checkout <small class="cfa-help">(optional, change later)</small></label><div data-picker></div><div class="cfa-chosen" data-chosen></div></div></div></div>' +
			'<h2 class="cfa-h2">Choose a template</h2><div class="cfa-tpls">' + cards + '</div><div class="cfa-savebar"><span class="cfa-help">Every step gets a ready page' + (A.elementor ? ' you can open in Elementor' : '') + '.</span><button type="button" class="cfa-btn is-primary is-lg" data-create>Create funnel</button></div>';
		function drawChosen() {
			$('[data-chosen]', view).innerHTML = chosen.map(function (p, i) { return '<span class="cfa-chip">' + productThumb(p) + esc(p.title || p.name) + '<button type="button" data-unpick="' + i + '" aria-label="Remove">&times;</button></span>'; }).join('');
		}
		picker($('[data-picker]', view), function (p) { if (!chosen.some(function (c) { return c.id === p.id; })) { chosen.push(p); drawChosen(); } });
		view.onclick = function (e) {
			var t = e.target.closest('[data-tpl]');
			if (t) { tpl = t.getAttribute('data-tpl'); $$('[data-tpl]', view).forEach(function (b) { b.classList.toggle('is-active', b === t); }); }
			var u = e.target.closest('[data-unpick]');
			if (u) { chosen.splice(+u.getAttribute('data-unpick'), 1); drawChosen(); }
			var c = e.target.closest('[data-create]');
			if (c) {
				c.disabled = true; c.textContent = 'Creating…';
				api('create_funnel', { title: $('[data-title]', view).value, template: tpl, products: chosen.map(function (p) { return { product: p.id, quantity: 1 }; }) }).then(function (f) {
					toast('Funnel created', 'success');
					go('#/funnel/' + f.id);
				}).catch(function (err) { c.disabled = false; c.textContent = 'Create funnel'; fail(err); });
			}
		};
	}

	/* ---------- One funnel ---------- */

	function funnelView(id, tab) {
		api('get_funnel', { id: id }).then(function (f) {
			var hasOptin = f.steps.some(function (s) { return s.type === 'optin'; });
			var tabs = [['steps', 'Steps'], ['analytics', 'Analytics']].concat(hasOptin ? [['leads', 'Leads']] : []).concat([['settings', 'Settings']]);
			view.innerHTML = '<div class="cfa-head"><div><a class="cfa-back" href="#/funnels"><span class="dashicons dashicons-arrow-left-alt2"></span>Funnels</a><h1 class="cfa-edit-title"><input type="text" value="' + esc(f.title) + '" data-ftitle aria-label="Funnel name"></h1></div><div class="cfa-row">' +
				'<label class="cfa-live">' + sw('data-flive', f.status === 'live') + '<span data-livetxt>' + (f.status === 'live' ? 'Live' : 'Draft') + '</span></label>' +
				(f.url ? '<a class="cfa-btn" href="' + esc(f.url) + '" target="_blank" rel="noopener"><span class="dashicons dashicons-visibility"></span>View funnel</a>' : '') +
				'<button type="button" class="cfa-btn" data-fexport><span class="dashicons dashicons-download"></span>Export</button></div></div>' +
				'<nav class="cfa-subtabs">' + tabs.map(function (t) { return '<a href="#/funnel/' + id + '/' + t[0] + '" class="' + (t[0] === tab ? 'is-active' : '') + '">' + t[1] + '</a>'; }).join('') + '</nav><div data-ftab></div>';
			$('[data-ftitle]', view).addEventListener('change', function (e) { api('update_funnel', { id: id, title: e.target.value }).then(function () { toast('Saved'); }).catch(fail); });
			$('[data-flive]', view).addEventListener('change', function (e) {
				api('update_funnel', { id: id, status: e.target.checked ? 'live' : 'draft' }).then(function () { e.target.closest('.cfa-live').querySelector('[data-livetxt]').textContent = e.target.checked ? 'Live' : 'Draft'; toast(e.target.checked ? 'Funnel is live' : 'Funnel is a draft: only editors can see it'); }).catch(fail);
			});
			$('[data-fexport]', view).addEventListener('click', function () { exportFunnel(id); });
			var box = $('[data-ftab]', view);
			if (tab === 'analytics') { return analyticsTab(box, f); }
			if (tab === 'leads') { return leadsTab(box, f); }
			if (tab === 'settings') { return funnelSettingsTab(box, f); }
			stepsTab(box, f);
		}).catch(function (e) { view.innerHTML = '<div class="cfa-notice is-error">' + esc(e.message) + ' <a href="#/funnels">Back to funnels</a></div>'; });
	}

	function stepRow(s, i) {
		var acts = '<a class="cfa-icon" href="' + esc(s.url) + '" target="_blank" rel="noopener" title="View"><span class="dashicons dashicons-visibility"></span></a>' +
			'<a class="cfa-icon" href="' + esc(s.edit) + '" title="' + (s.elementor ? 'Edit with Elementor' : 'Edit page') + '"><span class="dashicons ' + (s.elementor ? 'dashicons-art' : 'dashicons-edit-page') + '"></span></a>' +
			'<a class="cfa-icon" href="#/step/' + s.id + '" title="Settings"><span class="dashicons dashicons-admin-generic"></span></a>' +
			'<button type="button" class="cfa-icon" data-sdup="' + s.id + '" title="Duplicate"><span class="dashicons dashicons-admin-page"></span></button>' +
			'<button type="button" class="cfa-icon' + (s.ab ? ' is-on' : '') + '" data-ab="' + s.id + '" title="A/B split test"><span class="dashicons dashicons-randomize"></span></button>' +
			'<button type="button" class="cfa-icon is-danger" data-sdel="' + s.id + '" title="Delete"><span class="dashicons dashicons-trash"></span></button>';
		var h = '<li class="cfa-step" draggable="true" data-step="' + s.id + '"><span class="cfa-drag dashicons dashicons-move" title="Drag to reorder"></span><span class="cfa-step-n">' + (i + 1) + '</span>' + badge(s.type) +
			'<div class="cfa-step-main"><a class="cfa-strong" href="#/step/' + s.id + '">' + esc(s.title) + '</a>' + (s.ab ? ' <span class="cfa-pill is-accent">A/B test ' + (s.variants.length + 1) + ' versions</span>' : '') + '<small class="cfa-help">' + esc(s.url.replace(/^https?:\/\/[^/]+/, '')) + (s.summary ? ' · ' + esc(s.summary) : '') + '</small></div><div class="cfa-actions">' + acts + '</div></li>';
		if (s.variants.length) {
			h += '<li class="cfa-variants" data-variants-of="' + s.id + '"><div class="cfa-variant"><span class="cfa-pill">A · original</span><span>' + esc(s.title) + '</span><span class="cfa-help">' + s.ab_weight + '% of traffic</span><button type="button" class="cfa-link" data-winner="' + s.id + '" data-control="' + s.id + '">Declare winner</button></div>' +
				s.variants.map(function (v, k) {
					return '<div class="cfa-variant"><span class="cfa-pill">' + String.fromCharCode(66 + k) + '</span><a href="#/step/' + v.id + '">' + esc(v.title) + '</a><span class="cfa-help">' + v.weight + '% of traffic</span><a class="cfa-link" href="' + esc(v.url) + '" target="_blank" rel="noopener">View</a><a class="cfa-link" href="' + esc(v.edit) + '">Edit</a><button type="button" class="cfa-link" data-winner="' + v.id + '" data-control="' + s.id + '">Declare winner</button><button type="button" class="cfa-link is-danger" data-sdel="' + v.id + '">Delete</button></div>';
				}).join('') + '<div class="cfa-variant-actions"><button type="button" class="cfa-btn is-sm" data-abadd="' + s.id + '">Add variant</button><button type="button" class="cfa-btn is-sm" data-absplit="' + s.id + '">Traffic split</button><button type="button" class="cfa-btn is-sm" data-abpause="' + s.id + '">' + (s.ab ? 'Pause test' : 'Resume test') + '</button></div></li>';
		}
		return h;
	}

	function stepsTab(box, f) {
		var draw = function (fl) {
			f = fl;
			box.innerHTML = (f.steps.length ? '<ol class="cfa-steps" data-steps>' + f.steps.map(stepRow).join('') + '</ol>' : empty('dashicons-editor-ol', 'No steps yet', 'Add a landing page, checkout, offer or thank-you page.')) + '<button type="button" class="cfa-add-step" data-addstep><span class="dashicons dashicons-plus-alt2"></span>Add New Step</button>' +
				(f.stats ? '<div class="cfa-mini-stats">' + stat('Visitors (30 days)', num(f.stats.uniques), 'dashicons-groups') + stat('Orders', num(f.stats.orders), 'dashicons-cart') + stat('Revenue', money(f.stats.revenue), 'dashicons-chart-area') + stat('Conversion', f.stats.rate + '%', 'dashicons-chart-line') + '</div>' : '');
			dnd();
		};
		var reload = function () { api('get_funnel', { id: f.id }).then(draw).catch(fail); };
		draw(f);
		function dnd() {
			var list = $('[data-steps]', box), drag = null;
			if (!list) { return; }
			list.addEventListener('dragstart', function (e) { drag = e.target.closest('.cfa-step'); if (drag) { drag.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; } });
			list.addEventListener('dragend', function () {
				if (!drag) { return; }
				drag.classList.remove('is-drag');
				drag = null;
				var order = $$('.cfa-step', list).map(function (li) { return +li.getAttribute('data-step'); });
				api('reorder_steps', { funnel: f.id, order: order }).then(function (fl) { toast('Order saved'); fl.stats = f.stats; draw(fl); }).catch(fail);
			});
			list.addEventListener('dragover', function (e) {
				e.preventDefault();
				var over = e.target.closest('.cfa-step');
				if (!drag || !over || over === drag) { return; }
				var r = over.getBoundingClientRect();
				var after = e.clientY > r.top + r.height / 2;
				list.insertBefore(drag, after ? over.nextSibling : over);
				$$('.cfa-variants', list).forEach(function (v) { var owner = $('[data-step="' + v.getAttribute('data-variants-of') + '"]', list); if (owner) { list.insertBefore(v, owner.nextSibling); } });
			});
		}
		box.onclick = function (e) {
			var t = e.target.closest('[data-addstep],[data-sdup],[data-sdel],[data-ab],[data-abadd],[data-absplit],[data-abpause],[data-winner]');
			if (!t) { return; }
			if (t.hasAttribute('data-addstep')) { addStepModal(f).then(function (ok) { if (ok) { reload(); } }); }
			else if (t.hasAttribute('data-sdup')) { api('duplicate_step', { id: +t.getAttribute('data-sdup') }).then(function () { toast('Step copied', 'success'); reload(); }).catch(fail); }
			else if (t.hasAttribute('data-sdel')) {
				confirmBox('Delete step?', 'The step page goes to the Trash and leaves this funnel.').then(function (ok) { if (ok) { api('delete_step', { id: +t.getAttribute('data-sdel') }).then(function () { toast('Step deleted'); reload(); }).catch(fail); } });
			}
			else if (t.hasAttribute('data-ab')) {
				var sid = +t.getAttribute('data-ab');
				var st = f.steps.filter(function (x) { return x.id === sid; })[0];
				if (st && st.variants.length) { $('[data-variants-of="' + sid + '"]', box).scrollIntoView({ behavior: 'smooth', block: 'center' }); return; }
				modal('Start an A/B split test', '<p>CartFunnel makes a copy of this step (variant B) and sends half of the visitors to each version. Every visitor keeps seeing the same version. Edit variant B, wait for results in Analytics, then declare the winner.</p>', [{ label: 'Cancel', value: false }, { label: 'Start test', primary: true, value: true }]).then(function (ok) {
					if (ok) { api('ab_test', { id: sid, do: 'start' }).then(function () { toast('A/B test started', 'success'); reload(); }).catch(fail); }
				});
			}
			else if (t.hasAttribute('data-abadd')) { api('ab_test', { id: +t.getAttribute('data-abadd'), do: 'add_variant' }).then(function () { toast('Variant added'); reload(); }).catch(fail); }
			else if (t.hasAttribute('data-abpause')) { var s2 = f.steps.filter(function (x) { return x.id === +t.getAttribute('data-abpause'); })[0]; api('ab_test', { id: s2.id, do: s2.ab ? 'pause' : 'resume' }).then(function () { toast(s2.ab ? 'Test paused: everyone sees the original' : 'Test running again'); reload(); }).catch(fail); }
			else if (t.hasAttribute('data-absplit')) { splitModal(f, +t.getAttribute('data-absplit')).then(function (ok) { if (ok) { reload(); } }); }
			else if (t.hasAttribute('data-winner')) {
				confirmBox('Declare the winner?', 'The winning version stays in the funnel. The other versions go to the Trash and the test ends.', 'Declare winner').then(function (ok) {
					if (ok) { api('ab_test', { id: +t.getAttribute('data-control'), do: 'winner', winner: +t.getAttribute('data-winner') }).then(function () { toast('Winner declared', 'success'); reload(); }).catch(fail); }
				});
			}
		};
	}

	function addStepModal(f) {
		var type = 'landing';
		var cards = Object.keys(A.types).map(function (k) { var i = A.types[k]; return '<button type="button" class="cfa-type-card' + (k === type ? ' is-active' : '') + '" data-stype="' + k + '" style="--c:' + esc(i.color) + '"><span></span>' + esc(i.label) + '</button>'; }).join('');
		var pos = '<select data-spos><option value="">At the end</option>' + f.steps.map(function (s, i) { return '<option value="' + i + '">Before ' + (i + 1) + '. ' + esc(s.title) + '</option>'; }).join('') + '</select>';
		var btns = [{ label: 'Cancel', value: null }, {
			label: 'Add step', primary: true, value: function (w) {
				return { type: type, title: w.querySelector('[data-stitle]').value, position: w.querySelector('[data-spos]').value };
			}
		}];
		btns.onOpen = function (w) {
			w.addEventListener('click', function (e) {
				var c = e.target.closest('[data-stype]');
				if (!c) { return; }
				type = c.getAttribute('data-stype');
				w.querySelectorAll('[data-stype]').forEach(function (b) { b.classList.toggle('is-active', b === c); });
			});
		};
		return modal('Add a new step', '<div class="cfa-type-cards">' + cards + '</div>' + field('Step name', '<input type="text" data-stitle placeholder="Leave empty to use the step type">') + field('Position', pos), btns).then(function (v) {
			if (!v) { return false; }
			return api('add_step', { funnel: f.id, type: v.type, title: v.title, position: v.position === '' ? null : +v.position }).then(function () { toast('Step added', 'success'); return true; }).catch(function (e) { fail(e); return false; });
		});
	}

	function splitModal(f, sid) {
		var s = f.steps.filter(function (x) { return x.id === sid; })[0];
		var rows = [{ id: s.id, title: 'A · ' + s.title, w: s.ab_weight }].concat(s.variants.map(function (v, k) { return { id: v.id, title: String.fromCharCode(66 + k) + ' · ' + v.title, w: v.weight }; }));
		var body = rows.map(function (r) { return '<div class="cfa-split"><span>' + esc(r.title) + '</span><input type="range" min="0" max="100" value="' + r.w + '" data-w="' + r.id + '"><output>' + r.w + '%</output></div>'; }).join('') + '<p class="cfa-help" data-sum></p>';
		var btns = [{ label: 'Cancel', value: null }, { label: 'Save split', primary: true, value: function (w) { var o = {}; w.querySelectorAll('[data-w]').forEach(function (i) { o[i.getAttribute('data-w')] = +i.value; }); return o; } }];
		btns.onOpen = function (w) {
			var upd = function () { var sum = 0; w.querySelectorAll('[data-w]').forEach(function (i) { sum += +i.value; i.nextElementSibling.textContent = i.value + '%'; }); w.querySelector('[data-sum]').textContent = 'Total: ' + sum + '% (must be 100%)'; };
			w.addEventListener('input', upd); upd();
		};
		return modal('Traffic split', body, btns).then(function (split) {
			if (!split) { return false; }
			return api('ab_test', { id: sid, do: 'split', split: split }).then(function () { toast('Split saved'); return true; }).catch(function (e) { fail(e); return false; });
		});
	}

	var anDays = 30;
	function analyticsTab(box, f) {
		box.innerHTML = '<div class="cfa-loading"><span class="cfa-spin"></span>Loading…</div>';
		api('get_analytics', { id: f.id, days: anDays }).then(function (r) {
			var t = r.totals;
			var rows = r.steps.map(function (s) {
				return '<tr class="' + (s.variant ? 'is-variant' : '') + '"><td>' + (s.variant ? '<span class="cfa-help">↳ variant</span> ' : '') + badge(s.type) + ' ' + esc(s.title) + '</td><td>' + num(s.visits) + '</td><td>' + num(s.uniques) + '</td><td>' + (s.type === 'thankyou' ? '–' : num(s.conversions)) + '</td><td>' + (s.type === 'thankyou' ? '–' : s.rate + '%') + '</td><td>' + (s.revenue ? money(s.revenue) : '–') + (s.bumps ? '<br><small class="cfa-help">' + s.bumps + ' bumps · ' + money(s.bump_revenue) + '</small>' : '') + '</td></tr>';
			}).join('');
			box.innerHTML = '<div class="cfa-card-head"><h2>Analytics</h2><div class="cfa-row">' + rangeSelect(anDays) + '<button type="button" class="cfa-btn is-sm" data-reset>Reset</button></div></div>' +
				'<div class="cfa-stats">' + stat('Unique visitors', num(t.uniques), 'dashicons-groups') + stat('Orders', num(t.orders), 'dashicons-cart') + stat('Revenue', money(t.revenue), 'dashicons-chart-area') + stat('Conversion rate', t.rate + '%', 'dashicons-chart-line') + stat('Average order', money(t.avg_order), 'dashicons-money-alt') + stat('Offers accepted', num(t.offers) + (t.offer_revenue ? ' · ' + money(t.offer_revenue) : ''), 'dashicons-thumbs-up') + '</div>' +
				'<div class="cfa-card">' + chart(r.series, 'revenue', 'Revenue per day') + '</div>' +
				'<div class="cfa-card"><table class="cfa-table"><thead><tr><th>Step</th><th>Visits</th><th>Unique</th><th>Conversions</th><th>Rate</th><th>Revenue</th></tr></thead><tbody>' + rows + '</tbody></table><p class="cfa-help">Landing: moved on to the next step. Optin: form sent. Checkout: order paid or on hold. Offers: accepted. Visits by logged-in editors are not counted' + '.</p></div>';
			$('[data-range]', box).addEventListener('change', function (e) { anDays = +e.target.value; analyticsTab(box, f); });
			$('[data-reset]', box).addEventListener('click', function () {
				confirmBox('Reset analytics?', 'All visits, conversions and revenue numbers of this funnel are deleted. Orders are not touched.', 'Reset').then(function (ok) { if (ok) { api('reset_analytics', { id: f.id }).then(function () { toast('Analytics reset'); analyticsTab(box, f); }).catch(fail); } });
			});
		}).catch(function (e) { box.innerHTML = '<p class="cfa-notice is-error">' + esc(e.message) + '</p>'; });
	}

	function leadsTab(box, f, page) {
		page = page || 1;
		api('list_leads', { id: f.id, page: page }).then(function (r) {
			if (!r.items.length) { box.innerHTML = empty('dashicons-email', 'No leads yet', 'Emails sent through this funnel\'s optin form show up here.'); return; }
			box.innerHTML = '<div class="cfa-card"><div class="cfa-card-head"><h2>' + num(r.total) + ' leads</h2><button type="button" class="cfa-btn is-sm" data-csv><span class="dashicons dashicons-download"></span>Export CSV</button></div><table class="cfa-table"><thead><tr><th>Email</th><th>Name</th><th>Phone</th><th>Date</th></tr></thead><tbody>' + r.items.map(function (l) {
				return '<tr><td>' + esc(l.email) + '</td><td>' + esc((l.first_name + ' ' + l.last_name).trim()) + '</td><td>' + esc(l.phone) + '</td><td>' + esc(l.created) + '</td></tr>';
			}).join('') + '</tbody></table>' + (r.pages > 1 ? '<div class="cfa-pager">' + (page > 1 ? '<button type="button" class="cfa-btn" data-lp="' + (page - 1) + '">Previous</button>' : '') + '<span class="cfa-help">Page ' + page + ' of ' + r.pages + '</span>' + (page < r.pages ? '<button type="button" class="cfa-btn" data-lp="' + (page + 1) + '">Next</button>' : '') + '</div>' : '') + '</div>';
			box.onclick = function (e) {
				var p = e.target.closest('[data-lp]');
				if (p) { leadsTab(box, f, +p.getAttribute('data-lp')); }
				if (e.target.closest('[data-csv]')) {
					api('list_leads', { id: f.id, per_page: 500 }).then(function (all) {
						var q = function (v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; };
						download('leads-' + f.id + '.csv', ['email,first_name,last_name,phone,date'].concat(all.items.map(function (l) { return [l.email, l.first_name, l.last_name, l.phone, l.created].map(q).join(','); })).join('\n'), 'text/csv');
					}).catch(fail);
				}
			};
		}).catch(fail);
	}

	function funnelSettingsTab(box, f) {
		api('get_settings', {}).then(function (s) {
			var isStore = +s.store_checkout === f.id;
			var hasCheckout = f.steps.some(function (x) { return x.type === 'checkout'; });
			box.innerHTML = '<div class="cfa-grid-2"><div class="cfa-card"><h2>Funnel</h2>' + field('Funnel name', '<input type="text" value="' + esc(f.title) + '" data-fs-title>') +
				toggleRow('Store Checkout', 'data-fs-store' + (hasCheckout ? '' : ' disabled'), isStore, hasCheckout ? 'Send the WooCommerce checkout page (and every "Buy" button) to this funnel\'s checkout.' : 'Add a checkout step first.') + '</div>' +
				'<div class="cfa-card"><h2>Danger zone</h2><p class="cfa-help">Deleting moves the funnel and its pages to the Trash.</p><div class="cfa-row"><button type="button" class="cfa-btn" data-fs-dup>Duplicate funnel</button><button type="button" class="cfa-btn is-danger" data-fs-del>Delete funnel</button></div></div></div>';
			$('[data-fs-title]', box).addEventListener('change', function (e) { api('update_funnel', { id: f.id, title: e.target.value }).then(function () { toast('Saved'); }).catch(fail); });
			$('[data-fs-store]', box).addEventListener('change', function (e) { api('update_settings', { changes: { store_checkout: e.target.checked ? f.id : 0 } }).then(function () { toast(e.target.checked ? 'This funnel is now your Store Checkout' : 'Store Checkout turned off'); }).catch(function (err) { e.target.checked = !e.target.checked; fail(err); }); });
			$('[data-fs-dup]', box).addEventListener('click', function () { api('duplicate_funnel', { id: f.id }).then(function (n) { toast('Copied', 'success'); go('#/funnel/' + n.id); }).catch(fail); });
			$('[data-fs-del]', box).addEventListener('click', function () { confirmBox('Delete funnel?', 'The funnel and its step pages go to the Trash.').then(function (ok) { if (ok) { api('delete_funnel', { id: f.id }).then(function () { toast('Deleted'); go('#/funnels'); }).catch(fail); } }); });
		}).catch(fail);
	}

	/* ---------- Step editor ---------- */

	var fieldList = null;
	function stepView(id, tab) {
		api('get_step', { id: id }).then(function (st) {
			var S = clone(st.settings);
			if (Array.isArray(S.fields)) { S.fields = {}; }
			if (S.ab && Array.isArray(S.ab.split)) { S.ab.split = {}; }
			var meta = { title: st.title, slug: st.slug };
			var saved = JSON.stringify([S, meta]);
			guard = function () { return JSON.stringify([S, meta]) !== saved; };
			var tabs = {
				checkout: [['products', 'Products'], ['bumps', 'Order Bumps'], ['form', 'Checkout Form'], ['settings', 'Settings']],
				upsell: [['offer', 'Offer'], ['settings', 'Settings']],
				downsell: [['offer', 'Offer'], ['settings', 'Settings']],
				optin: [['optin', 'Optin Form'], ['settings', 'Settings']],
				thankyou: [['thankyou', 'Thank You'], ['settings', 'Settings']],
				landing: [['settings', 'Settings']]
			}[st.type] || [['settings', 'Settings']];
			if (!tab || !tabs.some(function (t) { return t[0] === tab; })) { tab = tabs[0][0]; }
			view.innerHTML = '<div class="cfa-head"><div><a class="cfa-back" href="#/funnel/' + st.flow + '"><span class="dashicons dashicons-arrow-left-alt2"></span>' + esc(st.flow_title) + '</a><h1>' + esc(st.title) + ' ' + badge(st.type) + (st.control !== st.id ? ' <span class="cfa-pill">A/B variant</span>' : '') + '</h1></div><div class="cfa-row"><a class="cfa-btn" href="' + esc(st.url) + '" target="_blank" rel="noopener"><span class="dashicons dashicons-visibility"></span>View</a><a class="cfa-btn" href="' + esc(st.edit) + '"><span class="dashicons ' + (st.elementor ? 'dashicons-art' : 'dashicons-edit-page') + '"></span>' + (st.elementor ? 'Edit with Elementor' : 'Edit page') + '</a></div></div>' +
				'<nav class="cfa-subtabs">' + tabs.map(function (t) { return '<a href="#/step/' + id + '/' + t[0] + '" class="' + (t[0] === tab ? 'is-active' : '') + '">' + t[1] + '</a>'; }).join('') + '</nav><div data-stab></div><div class="cfa-savebar"><span class="cfa-help" data-dirty></span><button type="button" class="cfa-btn is-primary is-lg" data-save>Save changes</button></div>';
			var box = $('[data-stab]', view);
			var dirty = function () { $('[data-dirty]', view).textContent = guard() ? 'Unsaved changes' : ''; };
			// Generic binding: data-path inputs write into S (data-meta into meta).
			box.addEventListener('input', bind);
			box.addEventListener('change', bind);
			function bind(e) {
				var el = e.target;
				var p = el.getAttribute('data-path'), m = el.getAttribute('data-meta');
				if (!p && !m) { return; }
				var v = el.type === 'checkbox' ? (el.checked ? 1 : 0) : (el.type === 'number' || el.hasAttribute('data-num') ? (el.value === '' ? 0 : +el.value) : el.value);
				if (p) { setPath(S, p, v); } else { meta[m] = v; }
				dirty();
			}
			$('[data-save]', view).addEventListener('click', function (e) {
				var b = e.target;
				b.disabled = true; b.textContent = 'Saving…';
				api('update_step', { id: id, title: meta.title, slug: meta.slug, settings: S }).then(function (r) {
					S = clone(r.settings); if (Array.isArray(S.fields)) { S.fields = {}; } if (S.ab && Array.isArray(S.ab.split)) { S.ab.split = {}; } meta = { title: r.title, slug: r.slug }; saved = JSON.stringify([S, meta]);
					guard = function () { return JSON.stringify([S, meta]) !== saved; };
					dirty();
					toast('Saved', 'success');
					draw();
				}).catch(fail).then(function () { b.disabled = false; b.textContent = 'Save changes'; });
			});
			var ctx = { st: st, S: function () { return S; }, set: function (p, v) { setPath(S, p, v); dirty(); }, redraw: function () { draw(); dirty(); }, meta: function () { return meta; } };
			function draw() {
				var fn = { products: productsTab, bumps: bumpsTab, form: formTab, offer: offerTab, optin: optinTab, thankyou: thankyouTab, settings: stepSettingsTab }[tab];
				fn(box, ctx);
			}
			draw();
		}).catch(function (e) { view.innerHTML = '<div class="cfa-notice is-error">' + esc(e.message) + '</div>'; });
	}

	function productRows(rows, opts) {
		return rows.map(function (r, i) {
			var p = P[r.product] || { name: '#' + r.product };
			return '<div class="cfa-prod" data-i="' + i + '"><div class="cfa-prod-img">' + productThumb(p) + '</div><div class="cfa-prod-name"><strong>' + esc(p.title || p.name) + '</strong><small class="cfa-help">' + esc(p.price_html || '') + '</small></div>' +
				'<label>Qty<input type="number" min="1" value="' + (r.quantity || 1) + '" data-path="' + opts.base + '.' + i + '.quantity"></label>' +
				'<label>Discount<select data-path="' + opts.base + '.' + i + '.discount_type">' + options(discountTypes, r.discount_type || 'none') + '</select></label>' +
				'<label>Value<input type="number" min="0" step="any" value="' + (r.discount_value || 0) + '" data-path="' + opts.base + '.' + i + '.discount_value"></label>' +
				(opts.defaults ? '<label class="cfa-def"><input type="checkbox" data-path="' + opts.base + '.' + i + '.default"' + (r['default'] ? ' checked' : '') + '>Selected by default</label>' : '') +
				'<button type="button" class="cfa-icon is-danger" data-rm="' + i + '" title="Remove"><span class="dashicons dashicons-no-alt"></span></button></div>';
		}).join('');
	}

	function productsTab(box, c) {
		var S = c.S();
		loadProducts(S.products.map(function (r) { return r.product; })).then(function () {
			box.innerHTML = '<div class="cfa-card"><div class="cfa-card-head"><h2>Products</h2></div><p class="cfa-help">What this checkout sells. Opening the step empties the cart and adds these products with your prices. Leave it empty to check out whatever is already in the cart.</p><div class="cfa-prods">' + (S.products.length ? productRows(S.products, { base: 'products', defaults: S.product_options !== 'none' }) : '<p class="cfa-help cfa-pad">No products yet: this checkout uses the cart.</p>') + '</div><div data-pick></div></div>' +
				'<div class="cfa-grid-2"><div class="cfa-card"><h2>Product options</h2>' + field('Let buyers choose', '<select data-path="product_options">' + options([['none', 'No: sell all products above'], ['single', 'Yes: pick one (radio buttons)'], ['multiple', 'Yes: pick any (checkboxes)']], S.product_options) + '</select>', 'Shows the products above the order summary so buyers can switch, e.g. Basic vs Pro.') + toggleRow('Buyers can change the quantity', 'data-path="allow_quantity"', S.allow_quantity) + '</div>' +
				'<div class="cfa-card"><h2>Cart</h2>' + toggleRow('Keep the cart', 'data-path="keep_cart"', S.keep_cart, 'Do not reset the cart when it already has products (handy for a Store Checkout).') + '</div></div>';
			picker($('[data-pick]', box), function (p) { S.products.push({ product: p.id, quantity: 1, discount_type: 'none', discount_value: 0, 'default': S.products.length ? 0 : 1 }); c.redraw(); }, 'Add a product…');
			box.onclick = function (e) { var rm = e.target.closest('[data-rm]'); if (rm) { S.products.splice(+rm.getAttribute('data-rm'), 1); c.redraw(); } };
			box.onchange = function (e) { if (e.target.getAttribute('data-path') === 'product_options') { setTimeout(c.redraw, 0); } };
		}).catch(fail);
	}

	var bumpPositions = [['before_payment', 'Before the payment methods'], ['after_payment', 'After the Place order button'], ['after_customer', 'After the customer details'], ['before_checkout', 'Top of the checkout']];
	function bumpsTab(box, c) {
		var S = c.S();
		loadProducts(S.bumps.map(function (b) { return b.product; })).then(function () {
			var cards = S.bumps.map(function (b, i) {
				var p = P[b.product] || { name: '#' + b.product };
				var base = 'bumps.' + i + '.';
				return '<div class="cfa-card cfa-bump-edit"><div class="cfa-card-head"><h2>' + sw('data-path="' + base + 'enabled"', b.enabled) + ' Order bump ' + (i + 1) + '</h2><button type="button" class="cfa-icon is-danger" data-brm="' + i + '" title="Remove"><span class="dashicons dashicons-trash"></span></button></div>' +
					'<div class="cfa-grid-2"><div>' +
					'<div class="cfa-prod is-single"><div class="cfa-prod-img">' + productThumb(p) + '</div><div class="cfa-prod-name"><strong>' + esc(p.title || p.name) + '</strong><small class="cfa-help">' + esc(p.price_html || '') + '</small></div></div><div data-bpick="' + i + '"></div>' +
					'<div class="cfa-grid-3">' + field('Quantity', '<input type="number" min="1" value="' + b.quantity + '" data-path="' + base + 'quantity">') + field('Discount', '<select data-path="' + base + 'discount_type">' + options(discountTypes, b.discount_type) + '</select>') + field('Value', '<input type="number" min="0" step="any" value="' + b.discount_value + '" data-path="' + base + 'discount_value">') + '</div>' +
					field('Position', '<select data-path="' + base + 'position">' + options(bumpPositions, b.position) + '</select>') + '</div><div>' +
					field('Checkbox label', '<input type="text" value="' + esc(b.label) + '" data-path="' + base + 'label">') + field('Title', '<input type="text" value="' + esc(b.title) + '" placeholder="' + esc(p.title || p.name) + '" data-path="' + base + 'title">') + field('Description', '<textarea rows="3" data-path="' + base + 'description">' + esc(b.description) + '</textarea>', 'Why they want it. One or two lines.') +
					'<div class="cfa-grid-2">' + toggleRow('Show product image', 'data-path="' + base + 'image"', b.image) + field('Highlight color', '<input type="color" value="' + esc(b.color || '#f06335') + '" data-path="' + base + 'color">') + '</div></div></div></div>';
			}).join('');
			box.innerHTML = '<p class="cfa-help">A checkbox offer on the checkout ("Yes, add the workbook for ' + esc(A.currency) + '9"). One click adds it to the order.</p>' + (cards || empty('dashicons-plus-alt', 'No order bumps', 'Add one to raise the average order value.')) + '<div class="cfa-card"><h2>Add an order bump</h2><div data-newbump></div></div>';
			picker($('[data-newbump]', box), function (p) { S.bumps.push({ enabled: 1, product: p.id, quantity: 1, discount_type: 'none', discount_value: 0, title: '', label: 'Yes, add it to my order', description: '', position: 'before_payment', image: 1, color: '' }); c.redraw(); }, 'Pick the bump product…');
			$$('[data-bpick]', box).forEach(function (el) { picker(el, function (p) { S.bumps[+el.getAttribute('data-bpick')].product = p.id; c.redraw(); }, 'Change product…'); });
			box.onclick = function (e) { var rm = e.target.closest('[data-brm]'); if (rm) { S.bumps.splice(+rm.getAttribute('data-brm'), 1); c.redraw(); } };
			box.onchange = null;
		}).catch(fail);
	}

	function formTab(box, c) {
		var S = c.S();
		var get = fieldList ? Promise.resolve(fieldList) : api('list_checkout_fields', {}).then(function (l) { fieldList = l; return l; });
		get.then(function (list) {
			var layouts = [['two-column', 'Two column', 'Details left, order summary right.'], ['one-column', 'One column', 'Everything in one tidy column.'], ['two-step', 'Two step', 'Step 1 details, step 2 payment. Great on mobile.'], ['modern', 'Modern', 'Clean cards with the summary on top.']];
			var lay = '<div class="cfa-layouts">' + layouts.map(function (l) { return '<label class="cfa-layout' + (S.layout === l[0] ? ' is-active' : '') + '"><input type="radio" name="cf_layout" value="' + l[0] + '" data-path="layout"' + (S.layout === l[0] ? ' checked' : '') + '><span class="cfa-layout-pic is-' + l[0] + '"><i></i><i></i></span><strong>' + l[1] + '</strong><small>' + l[2] + '</small></label>'; }).join('') + '</div>';
			var rows = list.map(function (f) {
				var o = (S.fields && S.fields[f.key]) || {};
				var base = 'fields.' + f.key + '.';
				var on = o.enabled === undefined ? 1 : o.enabled;
				var req = o.required === undefined ? (f.required ? 1 : 0) : o.required;
				return '<tr class="' + (on ? '' : 'is-off') + '"><td>' + (f.key === 'billing_email' ? '<span class="cfa-help">always</span>' : sw('data-path="' + base + 'enabled"', on)) + '</td><td><code>' + esc(f.key) + '</code><br><small class="cfa-help">' + esc(f.group) + '</small></td><td><input type="text" value="' + esc(o.label || '') + '" placeholder="' + esc(f.label) + '" data-path="' + base + 'label"></td><td>' + sw('data-path="' + base + 'required"', req) + '</td><td><select data-path="' + base + 'width">' + options([['', 'Default'], ['full', 'Full'], ['half', 'Half']], o.width || '') + '</select></td></tr>';
			}).join('');
			box.innerHTML = '<div class="cfa-card"><h2>Layout</h2>' + lay + '</div><div class="cfa-grid-2"><div class="cfa-card"><h2>Look &amp; text</h2>' + field('Primary color', '<input type="color" value="' + esc(S.primary_color || '#f06335') + '" data-path="primary_color">', 'Buttons, links and highlights on this step.') + field('Heading above the form', '<input type="text" value="' + esc(S.heading) + '" data-path="heading" placeholder="Optional">') + field('Place order button', '<input type="text" value="' + esc(S.button_text) + '" data-path="button_text" placeholder="Place order">') + '</div>' +
				'<div class="cfa-card"><h2>Options</h2>' + toggleRow('Coupon field', 'data-path="coupon_field"', S.coupon_field) + toggleRow('Order notes', 'data-path="order_notes"', S.order_notes) + '</div></div>' +
				'<div class="cfa-card"><h2>Checkout fields</h2><p class="cfa-help">Hide fields you do not need (digital products rarely need a shipping address), rename them or make them required. The email field always stays.</p><table class="cfa-table cfa-fields"><thead><tr><th>Show</th><th>Field</th><th>Label</th><th>Required</th><th>Width</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
			box.onclick = null;
			box.onchange = function (e) { if (e.target.name === 'cf_layout') { $$('.cfa-layout', box).forEach(function (l) { l.classList.toggle('is-active', l.contains(e.target)); }); } };
		}).catch(fail);
	}

	function siblingOptions(c, cur) {
		return '<option value="0">Automatic (next step in the funnel)</option>' + c.st.siblings.filter(function (s) { return s.id !== c.st.control; }).map(function (s) { return '<option value="' + s.id + '"' + (+cur === s.id ? ' selected' : '') + '>' + esc(typeInfo(s.type).label + ': ' + s.title) + '</option>'; }).join('');
	}

	function offerTab(box, c) {
		var S = c.S();
		loadProducts([S.product]).then(function () {
			var p = S.product ? (P[S.product] || { name: '#' + S.product }) : null;
			box.innerHTML = '<div class="cfa-grid-2"><div class="cfa-card"><h2>Offer product</h2>' + (p ? '<div class="cfa-prod is-single"><div class="cfa-prod-img">' + productThumb(p) + '</div><div class="cfa-prod-name"><strong>' + esc(p.title || p.name) + '</strong><small class="cfa-help">' + esc(p.price_html || '') + '</small></div></div>' : '<p class="cfa-help">Pick the product you offer on this page.</p>') + '<div data-opick></div>' +
				'<div class="cfa-grid-3">' + field('Quantity', '<input type="number" min="1" value="' + S.quantity + '" data-path="quantity">') + field('Discount', '<select data-path="discount_type">' + options(discountTypes, S.discount_type) + '</select>') + field('Value', '<input type="number" min="0" step="any" value="' + S.discount_value + '" data-path="discount_value">') + '</div>' +
				'<div class="cfa-notice">Bank transfer, cheque and cash on delivery orders get the offer added in one click. Card orders get a second order for the offer, paid on the WooCommerce pay page (saved cards fill in automatically).</div></div>' +
				'<div class="cfa-card"><h2>Buttons &amp; next steps</h2>' + field('Accept button', '<input type="text" value="' + esc(S.yes_text) + '" data-path="yes_text">') + field('Decline link', '<input type="text" value="' + esc(S.no_text) + '" data-path="no_text">') +
				field('After "Yes" go to', '<select data-path="yes_next" data-num>' + siblingOptions(c, S.yes_next) + '</select>', c.st.type === 'upsell' ? 'Automatic skips the downsell that follows this upsell.' : '') + field('After "No" go to', '<select data-path="no_next" data-num>' + siblingOptions(c, S.no_next) + '</select>') +
				'<p class="cfa-help">Shortcodes on this page: <code data-copy="[cartfunnel_offer_product]">[cartfunnel_offer_product]</code> <code data-copy="[cartfunnel_offer_yes]">[cartfunnel_offer_yes]</code> <code data-copy="[cartfunnel_offer_no]">[cartfunnel_offer_no]</code></p></div></div>';
			picker($('[data-opick]', box), function (pp) { S.product = pp.id; c.redraw(); }, p ? 'Change product…' : 'Pick the offer product…');
			box.onclick = null; box.onchange = null;
		}).catch(fail);
	}

	function optinTab(box, c) {
		var S = c.S();
		box.innerHTML = '<div class="cfa-grid-2"><div class="cfa-card"><h2>Form fields</h2><p class="cfa-help">Email is always asked.</p>' + toggleRow('First name', 'data-path="fields.first_name"', S.fields.first_name) + toggleRow('Last name', 'data-path="fields.last_name"', S.fields.last_name) + toggleRow('Phone', 'data-path="fields.phone"', S.fields.phone) +
			field('Button text', '<input type="text" value="' + esc(S.button_text) + '" data-path="button_text">') + field('Consent checkbox', '<input type="text" value="' + esc(S.consent) + '" data-path="consent" placeholder="Optional, e.g. I agree to get emails from ZABINAS">') + '</div>' +
			'<div class="cfa-card"><h2>Send leads to</h2>' + field('Webhook URL', '<input type="url" value="' + esc(S.webhook_url) + '" data-path="webhook_url" placeholder="https://hooks.zapier.com/…">', 'Every signup is posted as JSON (email, name, phone, funnel, step). Works with Zapier, Make, n8n, Mailchimp or FluentCRM webhooks.') + '<p class="cfa-help">Leads are also saved in the funnel\'s Leads tab.</p><p class="cfa-help">Shortcode: <code data-copy="[cartfunnel_optin]">[cartfunnel_optin]</code></p></div></div>';
		box.onclick = null; box.onchange = null;
	}

	function thankyouTab(box, c) {
		var S = c.S();
		box.innerHTML = '<div class="cfa-grid-2"><div class="cfa-card"><h2>Thank-you page</h2>' + toggleRow('Show order details', 'data-path="order_details"', S.order_details, 'Order number, products, totals and addresses.') + field('Message above the details', '<textarea rows="4" data-path="message">' + esc(S.message) + '</textarea>', 'Optional. Basic HTML allowed.') + '</div>' +
			'<div class="cfa-card"><h2>Redirect</h2>' + field('Send buyers to another URL', '<input type="url" value="' + esc(S.redirect_url) + '" data-path="redirect_url" placeholder="https://… (optional)">', 'For example your course login page. Leave empty to show this page.') + '<p class="cfa-help">Shortcode: <code data-copy="[cartfunnel_order_details]">[cartfunnel_order_details]</code></p></div></div>';
		box.onclick = null; box.onchange = null;
	}

	function stepSettingsTab(box, c) {
		var S = c.S(), m = c.meta();
		var base = c.st.url.replace(/[^/]+\/?$/, '');
		box.innerHTML = '<div class="cfa-grid-2"><div class="cfa-card"><h2>General</h2>' + field('Step name', '<input type="text" value="' + esc(m.title) + '" data-meta="title">') + field('URL slug', '<div class="cfa-slug"><span>' + esc(base) + '</span><input type="text" value="' + esc(m.slug) + '" data-meta="slug"></div>') +
			field('Page template', '<select data-path="template">' + options([['canvas', 'Canvas: no header or footer (recommended)'], ['full_width', 'Full width with header and footer'], ['theme', 'Theme default']], S.template) + '</select>') +
			(c.st.type !== 'upsell' && c.st.type !== 'downsell' ? field('Next step', '<select data-path="next_step" data-num>' + siblingOptions(c, S.next_step) + '</select>') : '') +
			toggleRow('Hide from search engines', 'data-path="noindex"', S.noindex, 'Funnel pages usually should not show up in Google.') + '</div>' +
			'<div class="cfa-card"><h2>Custom CSS</h2>' + field('CSS for this step only', '<textarea rows="8" class="cfa-code" data-path="custom_css" placeholder=".cf-button { border-radius: 40px; }">' + esc(S.custom_css) + '</textarea>') + '<h2>Shortcodes</h2><p class="cfa-help">' + (c.st.shortcodes || []).map(function (s) { return '<code data-copy="' + esc(s) + '">' + esc(s) + '</code>'; }).join(' ') + ' <code data-copy="[cartfunnel_next]">[cartfunnel_next]</code></p><p class="cfa-help">Click to copy. In Elementor use the Shortcode widget.</p></div></div>';
		box.onclick = null; box.onchange = null;
	}

	/* ---------- Store Checkout ---------- */

	function storeView() {
		Promise.all([api('get_settings', {}), api('list_funnels', { per_page: 100 })]).then(function (r) {
			var s = r[0], flows = r[1].items.filter(function (f) { return f.types.indexOf('checkout') > -1; });
			var cur = +s.store_checkout;
			var curF = r[1].items.filter(function (f) { return f.id === cur; })[0];
			var h = '<div class="cfa-head"><div><h1>Store Checkout</h1><p class="cfa-help">Replace the WooCommerce checkout for the whole store. Every cart, "Buy now" link and /checkout/ visit goes to this funnel: checkout, order bumps, upsells and your thank-you page.</p></div></div>';
			if (A.cfStore) { h += '<div class="cfa-notice is-warn"><strong>CartFlows Store Checkout is on.</strong> CartFlows sends the checkout to its own funnel first. Turn it off in CartFlows > Store Checkout, then switch here.</div>'; }
			if (curF) {
				h += '<div class="cfa-card cfa-hero"><div><span class="cfa-status is-live">Active</span><h2>' + esc(curF.title) + '</h2><p>' + stepChips(curF.types) + ' ' + curF.steps + ' steps</p></div><div class="cfa-row"><a class="cfa-btn" href="#/funnel/' + curF.id + '">Edit funnel</a><button type="button" class="cfa-btn is-danger" data-off>Turn off</button></div></div>';
			} else {
				h += '<div class="cfa-card cfa-hero"><div><h2>No Store Checkout yet</h2><p>Customers use the normal WooCommerce checkout.</p></div><button type="button" class="cfa-btn is-primary is-lg" data-make>Create Store Checkout</button></div>';
			}
			h += '<div class="cfa-card"><h2>Use an existing funnel</h2>' + (flows.length ? field('Funnel', '<select data-pick>' + '<option value="0">None (WooCommerce checkout)</option>' + flows.map(function (f) { return '<option value="' + f.id + '"' + (f.id === cur ? ' selected' : '') + '>' + esc(f.title) + (f.status === 'draft' ? ' (draft)' : '') + '</option>'; }).join('') + '</select>', 'Only live funnels take over the checkout. The funnel uses whatever is in the cart (turn on "Keep the cart" on its checkout step if it also has products).') : '<p class="cfa-help">No funnel has a checkout step yet.</p>') + '</div>';
			view.innerHTML = h;
			var set = function (v) { return api('update_settings', { changes: { store_checkout: v } }).then(function () { toast(v ? 'Store Checkout is on' : 'Store Checkout is off', 'success'); storeView(); }).catch(fail); };
			var pick = $('[data-pick]', view);
			if (pick) { pick.addEventListener('change', function () { set(+pick.value); }); }
			var off = $('[data-off]', view);
			if (off) { off.addEventListener('click', function () { set(0); }); }
			var make = $('[data-make]', view);
			if (make) {
				make.addEventListener('click', function () {
					make.disabled = true;
					api('create_funnel', { title: 'Store Checkout', template: 'checkout' }).then(function (f) {
						var co = f.steps.filter(function (x) { return x.type === 'checkout'; })[0];
						return api('update_step', { id: co.id, settings: { keep_cart: 1 } }).then(function () { return set(f.id); });
					}).catch(function (e) { make.disabled = false; fail(e); });
				});
			}
		}).catch(fail);
	}

	/* ---------- Settings ---------- */

	function settingsView() {
		api('get_settings', {}).then(function (s) {
			var cf = s.cartflows;
			view.innerHTML = '<div class="cfa-head"><div><h1>Settings</h1></div></div><div class="cfa-grid-2"><div class="cfa-card"><h2>General</h2>' +
				field('Step URL base', '<div class="cfa-slug"><span>' + esc(location.origin) + '/</span><input type="text" value="' + esc(s.slug_base) + '" data-set="slug_base"><span>/step-name/</span></div>', 'Changing it changes every step URL. Old links stop working.') +
				field('Default primary color', '<input type="color" value="' + esc(s.primary_color) + '" data-set="primary_color">') +
				toggleRow('Hide all funnel steps from search engines', 'data-set="noindex"', s.noindex) + toggleRow('Do not count visits by logged-in editors', 'data-set="exclude_admins"', s.exclude_admins, 'Keeps your own testing out of the analytics.') + '</div>' +
				'<div class="cfa-card"><h2>Import from CartFlows</h2>' + (cf.funnels ? '<p>' + cf.funnels + ' CartFlows funnels found, ' + cf.imported + ' steps imported so far.</p><button type="button" class="cfa-btn is-primary" data-cfimport>Import from CartFlows</button>' : '<p class="cfa-help">No CartFlows funnels on this site.</p>') +
				'<h2>Status</h2><ul class="cfa-list"><li>WooCommerce: ' + (s.woocommerce ? 'active' : '<strong>not active</strong>') + '</li><li>Elementor: ' + (s.elementor ? 'active, steps open in Elementor' : 'not active, steps use the block editor') + '</li><li>CartFlows: ' + (cf.active ? 'active' + (cf.store_checkout ? ' (Store Checkout on)' : '') : 'not active') + '</li></ul>' +
				'<h2>AI</h2><p class="cfa-help">Apps connected to AI MCP over MCP get 25 cf_ tools to build funnels, set products, bumps and offers, run A/B tests and read analytics. <a href="' + esc(A.urls.aimcp) + '">MCP settings</a></p></div></div>';
			view.onchange = function (e) {
				var el = e.target, k = el.getAttribute('data-set');
				if (!k) { return; }
				var ch = {}; ch[k] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value;
				api('update_settings', { changes: ch }).then(function () { toast('Saved'); }).catch(fail);
			};
			var b = $('[data-cfimport]', view);
			if (b) { b.addEventListener('click', cartflowsImport); }
		}).catch(fail);
	}

	route();
})();
