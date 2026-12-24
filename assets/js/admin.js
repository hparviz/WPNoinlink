/*!
 * WPNoinlink admin: reset confirmation, live preview and site scanner.
 */
(function () {
	'use strict';
	var cfg = window.wpnlAdmin || { i18n: {} };

	// Confirm "restore recommended settings".
	document.addEventListener('click', function (e) {
		var btn = e.target.closest && e.target.closest('.wpnl-reset');
		if (btn && !window.confirm(cfg.i18n.reset)) {
			e.preventDefault();
		}
	});

	// Fetch with a hard timeout so one slow page never blocks the scan.
	function fetchTimeout(url, opts, ms) {
		var ctrl = window.AbortController ? new AbortController() : null;
		if (ctrl) opts.signal = ctrl.signal;
		var timer = setTimeout(function () { if (ctrl) ctrl.abort(); }, ms);
		return fetch(url, opts).then(function (r) {
			clearTimeout(timer);
			return r;
		}, function (err) {
			clearTimeout(timer);
			throw err;
		});
	}

	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		var n = 0;
		return String(str || '').replace(/%(\d+\$)?d/g, function (m, pos) {
			return String(pos ? args[parseInt(pos, 10) - 1] : args[n++]);
		});
	}

	/* ------------------------------------------------------------------
	 * Clean-up: open ten old URLs, one after another.
	 * ---------------------------------------------------------------- */
	(function checkOld() {
		var box = document.getElementById('wpnl-check-old');
		if (!box) return;
		var btn = box.querySelector('button');
		var state = box.querySelector('.wpnl-check-state');
		var list = box.querySelector('.wpnl-check-list');

		function ask(key) {
			var body = new FormData();
			body.append('action', 'wpnl_check_old');
			body.append('nonce', cfg.old);
			body.append('key', key);
			return fetchTimeout(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }, 40000)
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (!j || !j.success) throw new Error('check');
					return j.data;
				});
		}

		function row(d) {
			var li = document.createElement('li');
			var code = document.createElement('code');
			code.className = 'wpnl-badge ' + (d.ok ? 'ok' : 'warn');
			code.textContent = d.code || '—';
			var url = document.createElement('span');
			url.dir = 'ltr';
			url.className = 'wpnl-check-url';
			url.textContent = d.url;
			var text = document.createElement('div');
			text.textContent = d.text;
			li.append(code, ' ', url, text);
			list.append(li);
		}

		btn.addEventListener('click', function () {
			btn.disabled = true;
			list.textContent = '';
			list.hidden = false;
			state.textContent = '…';
			ask('').then(function (keys) {
				var fine = 0;
				return keys.reduce(function (p, key, i) {
					return p.then(function () {
						state.textContent = fmt(cfg.i18n.old_running, i + 1, keys.length);
						return ask(key);
					}).then(function (d) {
						fine += d.ok ? 1 : 0;
						row(d);
					});
				}, Promise.resolve()).then(function () {
					state.textContent = fmt(cfg.i18n.old_done, fine, keys.length);
				});
			}).catch(function () {
				state.textContent = cfg.i18n.old_failed;
			}).then(function () { btn.disabled = false; });
		});
	})();

	/* ------------------------------------------------------------------
	 * Information for support: copy. Browsers offer the clipboard only over https.
	 * ---------------------------------------------------------------- */
	(function support() {
		var btn = document.getElementById('wpnl-support-copy');
		if (!btn) return;
		var text = document.getElementById('wpnl-support-text');
		var state = document.getElementById('wpnl-support-state');

		function byHand() {
			var ok = false;
			text.focus();
			text.select();
			try { ok = document.execCommand('copy'); } catch (e) {}
			state.textContent = ok ? cfg.i18n.copied : cfg.i18n.copy_hand;
		}

		btn.addEventListener('click', function () {
			if (!navigator.clipboard) return byHand();
			navigator.clipboard.writeText(text.value).then(function () { state.textContent = cfg.i18n.copied; }, byHand);
		});
	})();

	/* ------------------------------------------------------------------
	 * Live preview: count the links of a real page that the unsaved form would hide.
	 * ---------------------------------------------------------------- */
	(function preview() {
		var box = document.getElementById('wpnl-preview');
		var form = document.querySelector('.wpnl-form');
		if (!box) return; // The setup shows a page without the settings form.
		var select = document.getElementById('wpnl-preview-page');
		var out = document.getElementById('wpnl-preview-out');
		var cache = {};
		var timer = null;
		var seq = 0;

		function formData() {
			if (!form) return {};
			var data = { presets: [] };
			Array.prototype.forEach.call(form.elements, function (el) {
				var m = /\[(presets|custom_rules|exclude_rules|other_params|allowed_params|classes|external)\]/.exec(el.name || '');
				if (!m) return;
				if (m[1] === 'presets') {
					if (el.checked) data.presets.push(el.value);
				} else if (el.type === 'checkbox') {
					data[m[1]] = el.checked ? 1 : 0;
				} else {
					data[m[1]] = el.value;
				}
			});
			return data;
		}

		// The page as a guest sees it; null when the browser cannot load it (the server then fetches it).
		function pageHtml(url) {
			if (cache[url] !== undefined) return Promise.resolve(cache[url]);
			return fetchTimeout(url, { credentials: 'omit', cache: 'no-store', redirect: 'follow' }, 8000)
				.then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
				.catch(function () { return null; })
				.then(function (html) { cache[url] = html; return html; });
		}

		function el(tag, cls, text) {
			var e = document.createElement(tag);
			if (cls) e.className = cls;
			if (text !== undefined) e.textContent = text;
			return e;
		}

		function list(title, urls, cls) {
			if (!urls || !urls.length) return null;
			var wrap = el('div', 'wpnl-pv-list ' + cls);
			wrap.appendChild(el('strong', '', title));
			var ul = el('ul');
			ul.setAttribute('dir', 'ltr');
			urls.forEach(function (u) {
				var short = u;
				try { var x = new URL(u, cfg.home); short = decodeURIComponent(x.pathname + x.search); } catch (e) {}
				ul.appendChild(el('li', '', short));
			});
			wrap.appendChild(ul);
			return wrap;
		}

		function render(d) {
			out.textContent = '';
			var head = el('p', 'wpnl-pv-head');
			head.appendChild(el('strong', '', fmt(form ? cfg.i18n.pv_result : cfg.i18n.pv_setup, d.draft, d.total)));
			if (d.saved !== d.draft) {
				var diff = d.draft - d.saved;
				head.appendChild(el('span', 'wpnl-pill ' + (diff > 0 ? 'on' : 'off'), (diff > 0 ? '+' : '') + diff));
			}
			if (form) head.appendChild(el('span', 'wpnl-muted', ' (' + fmt(cfg.i18n.pv_saved, d.saved) + ')'));
			out.appendChild(head);
			var chips = el('div', 'wpnl-chips');
			chips.setAttribute('dir', 'ltr');
			Object.keys(d.rules || {}).forEach(function (r) {
				var c = el('span');
				c.appendChild(el('code', '', r));
				c.appendChild(document.createTextNode(' × ' + d.rules[r]));
				chips.appendChild(c);
			});
			if (chips.childNodes.length) out.appendChild(chips);
			var h = list(cfg.i18n.pv_hidden, d.hidden, 'hidden-now');
			if (h) out.appendChild(h);
			var a = list(cfg.i18n.pv_added, d.added, 'added');
			var b = list(cfg.i18n.pv_removed, d.removed, 'removed');
			if (a) out.appendChild(a);
			if (b) out.appendChild(b);
			if (d.risky && d.risky.length) {
				var rb = el('div', 'wpnl-pv-risky');
				rb.appendChild(el('strong', '', cfg.i18n.pv_risky));
				var ul = el('ul');
				d.risky.forEach(function (r) {
					var li = el('li', '', r.label + ' — ');
					var code = el('code', '', r.rule);
					code.setAttribute('dir', 'ltr');
					li.appendChild(code);
					ul.appendChild(li);
				});
				rb.appendChild(ul);
				if (!form) rb.appendChild(el('p', '', cfg.i18n.pv_fix));
				out.appendChild(rb);
			} else if (!form) {
				out.appendChild(el('p', 'wpnl-pv-safe', '✔ ' + cfg.i18n.pv_safe));
			}
		}

		function run() {
			var my = ++seq;
			var url = select.value;
			out.textContent = cfg.i18n.pv_loading;
			box.classList.add('is-loading');
			function ask(html) {
				var body = new FormData();
				body.append('action', 'wpnl_preview');
				body.append('nonce', cfg.preview);
				body.append('url', url);
				body.append('form', JSON.stringify(formData()));
				if (html) body.append('html', html);
				return fetchTimeout(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' }, 30000)
					.then(function (r) { return r.json(); });
			}
			pageHtml(url).then(function (html) {
				if (!html) return ask('');
				// Firewalls of some hosts refuse a request that contains HTML: then the server opens the page itself.
				return ask(html).catch(function () { cache[url] = ''; return ask(''); });
			}).then(function (j) {
				if (my !== seq) return;
				box.classList.remove('is-loading');
				if (!j || !j.success) throw new Error('preview');
				render(j.data);
			}).catch(function () {
				if (my !== seq) return;
				box.classList.remove('is-loading');
				out.textContent = cfg.i18n.pv_error;
			});
		}

		function later() {
			clearTimeout(timer);
			timer = setTimeout(run, 700);
		}

		if (form) form.addEventListener('input', function (e) { if (/\[(custom_rules|exclude_rules|allowed_params|classes)\]/.test(e.target.name || '')) later(); });
		if (form) form.addEventListener('change', function (e) { if (/\[(presets|other_params|external)\]/.test(e.target.name || '')) later(); });
		select.addEventListener('change', run);
		document.getElementById('wpnl-preview-run').addEventListener('click', function () { delete cache[select.value]; run(); });
		run();
	})();

	var scanBtn = document.getElementById('wpnl-scan-btn');
	if (!scanBtn) return;

	function host(h) { return String(h || '').toLowerCase().replace(/^www\./, ''); }
	var siteHost = host(cfg.home ? new URL(cfg.home).host : location.host);

	// 1st choice: load the page in the browser as a guest (no cookies) and read its links.
	function scanInBrowser(url) {
		return fetchTimeout(url, { credentials: 'omit', cache: 'no-store', redirect: 'follow' }, 15000)
			.then(function (r) {
				if (!r.ok) throw new Error('HTTP ' + r.status);
				return r.text();
			})
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var out = [];
				Array.prototype.forEach.call(doc.querySelectorAll('a[href]'), function (a) {
					if (a.classList.contains('ab-item')) return;
					var h = a.getAttribute('href') || '';
					if (!h || h.charAt(0) === '#' || /^(mailto|tel|javascript|data|sms):/i.test(h)) return;
					var u;
					try { u = new URL(h, url); } catch (err) { return; }
					if (host(u.host) !== siteHost || /\/wp-admin\//.test(u.pathname)) return;
					u.hash = '';
					out.push(u.href);
				});
				return out;
			});
	}

	// Fallback: let the server fetch the page.
	function scanOnServer(url) {
		var body = new FormData();
		body.append('action', 'wpnl_scan_page');
		body.append('nonce', cfg.nonce);
		body.append('url', url);
		return fetchTimeout(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' }, 30000)
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (j && j.success && j.data && j.data.links) return j.data.links;
				throw new Error('server');
			});
	}

	scanBtn.addEventListener('click', function () {
		var urls = [];
		try { urls = JSON.parse(scanBtn.getAttribute('data-urls') || '[]'); } catch (err) { urls = []; }
		var log = document.getElementById('wpnl-scan-log');
		var found = {};
		var failed = 0;
		var i = 0;
		scanBtn.disabled = true;

		function finish() {
			var list = Object.keys(found);
			if (!list.length) {
				log.textContent = cfg.i18n.none + (failed ? ' (' + cfg.i18n.failed + ': ' + failed + ')' : '');
				scanBtn.disabled = false;
				return;
			}
			log.textContent = cfg.i18n.done;
			document.getElementById('wpnl-urls').value = list.join('\n');
			document.getElementById('wpnl-suspicious').value = '1';
			document.getElementById('wpnl-analyze-form').submit();
		}

		function next() {
			if (i >= urls.length) {
				finish();
				return;
			}
			var url = urls[i++];
			log.textContent = cfg.i18n.scanning + ' (' + i + '/' + urls.length + ') ' + url + (failed ? ' — ' + cfg.i18n.failed + ': ' + failed : '');
			scanInBrowser(url)
				.catch(function () { return scanOnServer(url); })
				.then(function (links) {
					links.forEach(function (l) { found[l] = 1; });
				}, function () { failed++; })
				.then(next);
		}
		next();
	});

	/* ------------------------------------------------------------------
	 * Background scan: "Scan now" runs the scan step by step while the page is open.
	 * ---------------------------------------------------------------- */
	(function bgScanNow() {
		var btn = document.getElementById('wpnl-bg-now');
		if (!btn) return;
		var text = document.getElementById('wpnl-bg-text');
		var bar = document.getElementById('wpnl-bg-bar');
		var status = document.getElementById('wpnl-bg-status');
		var errors = 0;

		function step() {
			var body = new FormData();
			body.append('action', 'wpnl_bgscan_step');
			body.append('nonce', cfg.bgscan);
			fetchTimeout(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }, 60000)
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (!j || !j.success) throw new Error('step');
					errors = 0;
					var d = j.data;
					if (text) text.textContent = fmt(cfg.i18n.bg_progress, d.done, d.total, d.links);
					if (bar) bar.style.width = (d.total ? Math.min(100, Math.round(100 * d.done / d.total)) : 0) + '%';
					if ('running' !== d.status) {
						status.textContent = cfg.i18n.bg_done;
						window.location.href = cfg.bgdone;
						return;
					}
					setTimeout(step, 500);
				})
				.catch(function () {
					errors++;
					status.textContent = cfg.i18n.bg_error;
					if (errors < 10) setTimeout(step, 5000);
					else btn.disabled = false;
				});
		}

		btn.addEventListener('click', function () {
			btn.disabled = true;
			status.textContent = cfg.i18n.bg_running;
			step();
		});

		// Started or restarted a moment ago: run it right away.
		if (/[?&]wpnl_msg=bgscan_started\b/.test(window.location.search)) {
			btn.click();
		}
	})();
})();
