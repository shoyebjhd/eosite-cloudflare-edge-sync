(function () {
	'use strict';
	if (typeof window.eositeEcfpData === 'undefined') {
		return;
	}
	var cfg = window.eositeEcfpData;
	var toastEl = document.getElementById('eosite-ecfp-toast');

	function showToast(msg) {
		if (!toastEl) {
			return;
		}
		toastEl.textContent = msg;
		toastEl.classList.add('is-visible');
		window.clearTimeout(toastEl._t);
		toastEl._t = window.setTimeout(function () {
			toastEl.classList.remove('is-visible');
		}, 2800);
	}

	function api(endpoint, payload) {
		return window.fetch(cfg.restUrl + endpoint, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify(payload || {})
		}).then(function (r) {
			if (!r.ok) {
				throw new Error('HTTP ' + r.status);
			}
			return r.json();
		});
	}

	function collectSettings(extra) {
		var payload = Object.assign({}, extra || {});
		var z = document.getElementById('eosite-ecfp-zone-id');
		var t = document.getElementById('eosite-ecfp-api-token');
		var ttl = document.getElementById('eosite-ecfp-edge-ttl');
		var swr = document.getElementById('eosite-ecfp-swr-ttl');
		var ex = document.getElementById('eosite-ecfp-extra-urls');

		if (z && !z.disabled) {
			payload.zone_id = z.value.trim();
		}
		if (t && !t.disabled && t.value.trim() !== '') {
			payload.api_token = t.value.trim();
		}
		if (ttl) {
			payload.edge_ttl = parseInt(ttl.value, 10) || 3600;
		}
		if (swr) {
			payload.swr_ttl = parseInt(swr.value, 10) || 0;
		}
		if (ex) {
			payload.extra_purge_urls = ex.value;
		}
		document.querySelectorAll('[data-ecfp-bool]').forEach(function (el) {
			payload[el.getAttribute('data-ecfp-bool')] = !!el.checked;
		});
		return payload;
	}

	function renderLog(entries) {
		var tbody = document.getElementById('eosite-ecfp-log-body');
		if (!tbody || !Array.isArray(entries)) {
			return;
		}
		while (tbody.firstChild) {
			tbody.removeChild(tbody.firstChild);
		}
		if (!entries.length) {
			var tr0 = document.createElement('tr');
			var td0 = document.createElement('td');
			td0.colSpan = 5;
			td0.textContent = 'No Cloudflare purge events recorded yet.';
			tr0.appendChild(td0);
			tbody.appendChild(tr0);
			return;
		}
		entries.forEach(function (row) {
			var tr = document.createElement('tr');
			var c1 = document.createElement('td');
			var code = document.createElement('code');
			code.textContent = String(row.time || '');
			c1.appendChild(code);

			var c2 = document.createElement('td');
			var pScope = document.createElement('span');
			pScope.className = 'eosite-ecfp-pill';
			pScope.textContent = String(row.scope || 'urls').toUpperCase();
			c2.appendChild(pScope);

			var c3 = document.createElement('td');
			c3.textContent = String(row.reason || '');

			var c4 = document.createElement('td');
			var pOk = document.createElement('span');
			pOk.className = 'eosite-ecfp-pill ' + (row.ok ? 'is-good' : 'is-crit');
			pOk.textContent = row.ok ? 'OK' : 'FAIL';
			c4.appendChild(pOk);

			var c5 = document.createElement('td');
			c5.textContent = String(row.message || '');

			tr.appendChild(c1);
			tr.appendChild(c2);
			tr.appendChild(c3);
			tr.appendChild(c4);
			tr.appendChild(c5);
			tbody.appendChild(tr);
		});
	}

	document.querySelectorAll('.eosite-ecfp-tab').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var tab = btn.getAttribute('data-tab');
			document.querySelectorAll('.eosite-ecfp-tab').forEach(function (b) {
				b.classList.toggle('is-active', b === btn);
				b.setAttribute('aria-selected', b === btn ? 'true' : 'false');
			});
			document.querySelectorAll('.eosite-ecfp-tab-pane').forEach(function (p) {
				p.classList.toggle('is-active', p.getAttribute('data-pane') === tab);
			});
		});
	});

	function handleSave(extra) {
		api('settings', collectSettings(extra)).then(function () {
			var t = document.getElementById('eosite-ecfp-api-token');
			if (t) {
				t.value = '';
			}
			showToast(cfg.i18n.saved);
		}).catch(function () {
			showToast(cfg.i18n.error);
		});
	}

	var saveBtn = document.getElementById('eosite-ecfp-save-btn');
	if (saveBtn) {
		saveBtn.addEventListener('click', function () {
			handleSave({});
		});
	}
	var saveHdrBtn = document.getElementById('eosite-ecfp-save-headers-btn');
	if (saveHdrBtn) {
		saveHdrBtn.addEventListener('click', function () {
			handleSave({});
		});
	}
	var clearBtn = document.getElementById('eosite-ecfp-clear-token-btn');
	if (clearBtn) {
		clearBtn.addEventListener('click', function () {
			handleSave({ clear_token: true });
		});
	}

	var verifyBtn = document.getElementById('eosite-ecfp-verify-btn');
	if (verifyBtn) {
		verifyBtn.addEventListener('click', function () {
			showToast(cfg.i18n.verifying);
			api('verify', {}).then(function (res) {
				var out = document.getElementById('eosite-ecfp-verify-output');
				if (out) {
					out.hidden = false;
					out.className = 'eosite-ecfp-status-box ' + (res.ok ? 'is-ok' : 'is-err');
					out.textContent = (res.zone_name ? res.zone_name + ' — ' : '') + String(res.message || '');
				}
				var kpiConn = document.getElementById('eosite-ecfp-kpi-conn');
				if (kpiConn && res.ok) {
					kpiConn.textContent = 'Verified';
				}
				showToast(String(res.message || ''));
			}).catch(function () {
				showToast(cfg.i18n.error);
			});
		});
	}

	var purgeAllBtn = document.getElementById('eosite-ecfp-purge-all-btn');
	if (purgeAllBtn) {
		purgeAllBtn.addEventListener('click', function () {
			if (!window.confirm(cfg.i18n.confirmAll)) {
				return;
			}
			showToast(cfg.i18n.purging);
			api('purge', { mode: 'all' }).then(function (res) {
				renderLog(res.log);
				showToast(String(res.message || ''));
			}).catch(function () {
				showToast(cfg.i18n.error);
			});
		});
	}

	var purgeUrlsBtn = document.getElementById('eosite-ecfp-purge-urls-btn');
	if (purgeUrlsBtn) {
		purgeUrlsBtn.addEventListener('click', function () {
			var ta = document.getElementById('eosite-ecfp-manual-urls');
			showToast(cfg.i18n.purging);
			api('purge', { mode: 'urls', urls: ta ? ta.value : '' }).then(function (res) {
				renderLog(res.log);
				showToast(String(res.message || ''));
			}).catch(function () {
				showToast(cfg.i18n.error);
			});
		});
	}

	var flushBtn = document.getElementById('eosite-ecfp-flush-queue-btn');
	if (flushBtn) {
		flushBtn.addEventListener('click', function () {
			api('flush-queue', {}).then(function (res) {
				renderLog(res.log);
				var qEl = document.getElementById('eosite-ecfp-kpi-queue');
				if (qEl) {
					qEl.textContent = '0';
				}
				showToast('Queue flushed (' + String(res.flushed || 0) + ' URLs).');
			}).catch(function () {
				showToast(cfg.i18n.error);
			});
		});
	}

	function runProbe() {
		showToast(cfg.i18n.probing);
		api('probe', {}).then(function (res) {
			var out = document.getElementById('eosite-ecfp-probe-output');
			if (out) {
				out.textContent = JSON.stringify(res, null, 2);
			}
			showToast('CF-Cache-Status: ' + String(res.cf_cache_status || 'N/A'));
		}).catch(function () {
			showToast(cfg.i18n.error);
		});
	}

	var probeBtn1 = document.getElementById('eosite-ecfp-probe-btn');
	var probeBtn2 = document.getElementById('eosite-ecfp-probe-btn-2');
	if (probeBtn1) {
		probeBtn1.addEventListener('click', runProbe);
	}
	if (probeBtn2) {
		probeBtn2.addEventListener('click', runProbe);
	}

	var copyExprBtn = document.getElementById('eosite-ecfp-copy-expr');
	if (copyExprBtn) {
		copyExprBtn.addEventListener('click', function () {
			var pre = document.getElementById('eosite-ecfp-bypass-expr');
			if (pre && navigator.clipboard) {
				navigator.clipboard.writeText(pre.textContent || '').then(function () {
					showToast(cfg.i18n.copied);
				});
			}
		});
	}

	var exportJsonBtn = document.getElementById('eosite-ecfp-export-json');
	if (exportJsonBtn) {
		exportJsonBtn.addEventListener('click', function () {
			window.fetch(cfg.restUrl + 'export-settings', {
				method: 'GET',
				headers: { 'X-WP-Nonce': cfg.nonce }
			}).then(function (r) { return r.json(); }).then(function (res) {
				var ta = document.getElementById('eosite-ecfp-import-textarea');
				var out = JSON.stringify(res, null, 2);
				if (ta) { ta.value = out; }
				if (navigator.clipboard) {
					navigator.clipboard.writeText(out).catch(function () {});
				}
				showToast(cfg.i18n.copied);
			}).catch(function () { showToast(cfg.i18n.error); });
		});
	}

	var importJsonBtn = document.getElementById('eosite-ecfp-import-json');
	if (importJsonBtn) {
		importJsonBtn.addEventListener('click', function () {
			var ta = document.getElementById('eosite-ecfp-import-textarea');
			if (!ta || !ta.value.trim()) { return; }
			api('import-settings', { payload: ta.value.trim() }).then(function (res) {
				showToast(String((res && res.message) || cfg.i18n.saved));
				window.setTimeout(function () { window.location.reload(); }, 600);
			}).catch(function () { showToast(cfg.i18n.error); });
		});
	}
})();
