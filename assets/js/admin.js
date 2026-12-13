/*!
 * WPNoinlink admin: reset confirmation + site scanner.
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

	var scanBtn = document.getElementById('wpnl-scan-btn');
	if (!scanBtn) return;

	function host(h) { return String(h || '').toLowerCase().replace(/^www\./, ''); }
	var siteHost = host(cfg.home ? new URL(cfg.home).host : location.host);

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
})();
