/*!
 * WPNoinlink – makes converted (href-less) links behave like real links.
 */
(function () {
	'use strict';

	function decode(s) {
		try {
			var bin = atob(s);
			if (window.TextDecoder) {
				var bytes = new Uint8Array(bin.length);
				for (var i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
				return new TextDecoder('utf-8').decode(bytes);
			}
			return decodeURIComponent(escape(bin));
		} catch (e) {
			return '';
		}
	}

	function getUrl(el) {
		var v = el.getAttribute('data-wpnl') || '';
		return el.hasAttribute('data-wpnl-raw') ? v : decode(v);
	}

	function findEl(target) {
		if (!target || !target.closest) target = target && target.parentElement;
		return target && target.closest ? target.closest('[data-wpnl]') : null;
	}

	function go(el, newTab) {
		var url = getUrl(el);
		if (!url) return;
		var t = el.getAttribute('target') || el.getAttribute('data-wpnl-target');
		if (newTab || (t && t !== '_self')) {
			var w = window.open(url, '_blank', 'noopener');
			if (w) w.opener = null;
		} else {
			window.location.assign(url);
		}
	}

	// Left click (ctrl/cmd/shift = new tab). Runs on document so handlers of other
	// scripts (e.g. WooCommerce AJAX add-to-cart) run first and can preventDefault.
	document.addEventListener('click', function (e) {
		if (e.defaultPrevented || e.button !== 0) return;
		var el = findEl(e.target);
		if (!el || el.disabled) return;
		e.preventDefault();
		go(el, e.ctrlKey || e.metaKey || e.shiftKey);
	});

	// Middle click = new tab.
	document.addEventListener('auxclick', function (e) {
		if (e.defaultPrevented || e.button !== 1) return;
		var el = findEl(e.target);
		if (!el) return;
		e.preventDefault();
		go(el, true);
	});

	// Keyboard: Enter (and Space for role=link elements that are not buttons).
	document.addEventListener('keydown', function (e) {
		if (e.defaultPrevented || (e.key !== 'Enter' && e.key !== ' ')) return;
		var el = findEl(e.target);
		if (!el || el !== e.target || el.tagName === 'BUTTON') return; // Buttons fire click natively.
		e.preventDefault();
		// Dispatch a click so other scripts listening for clicks still work.
		el.click();
	});

	// Admin-bar counter (only present for administrators): count converted links in the DOM.
	function adminBar() {
		var node = document.getElementById('wp-admin-bar-wpnoinlink');
		if (!node) return;
		// Converted links, or links that would be converted in dry-run mode.
		var els = document.querySelectorAll('[data-wpnl],[data-wpnl-dry]');
		var counts = {};
		for (var i = 0; i < els.length; i++) {
			var r = els[i].getAttribute('data-wpnl-rule') || els[i].getAttribute('data-wpnl-dry') || '?';
			counts[r] = (counts[r] || 0) + 1;
		}
		var c = node.querySelector('.wpnl-ab-count');
		if (c) c.textContent = String(els.length);
		var list = node.querySelector('.wpnl-ab-rules');
		if (!list) return;
		var keys = Object.keys(counts).sort(function (a, b) { return counts[b] - counts[a]; }).slice(0, 15);
		if (!keys.length) {
			list.textContent = list.getAttribute('data-empty') || '';
			return;
		}
		list.textContent = '';
		keys.forEach(function (k) {
			var row = document.createElement('span');
			row.setAttribute('dir', 'ltr');
			row.style.display = 'block';
			row.textContent = k + ' × ' + counts[k];
			list.appendChild(row);
		});
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', adminBar);
	} else {
		adminBar();
	}
	window.addEventListener('load', adminBar);
})();
