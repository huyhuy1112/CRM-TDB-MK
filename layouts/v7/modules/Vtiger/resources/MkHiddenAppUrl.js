/**
 * Cosmetic: drop ?app=SALES (and other menu apps) from the address bar.
 * The CRM still receives app on navigation; session + data-app keep the menu.
 */
(function (window, document) {
	'use strict';

	var SKIP_PATH = /zalo_oa_|oauth|webhook/i;

	function readAppFromSearch(search) {
		try {
			var m = String(search || '').match(/(?:^|[?&])app=([^&]*)/);
			return m && m[1] ? decodeURIComponent(m[1]) : '';
		} catch (e) {
			return '';
		}
	}

	function currentApp() {
		try {
			if (document.body) {
				var bodyApp = document.body.getAttribute('data-app');
				if (bodyApp) {
					return bodyApp;
				}
			}
		} catch (e1) { /* ignore */ }
		try {
			if (typeof _META !== 'undefined' && _META && _META.app) {
				return String(_META.app);
			}
		} catch (e2) { /* ignore */ }
		return window.__mkAppName || '';
	}

	function stripAppParam(url) {
		if (!url || typeof url !== 'string') {
			return url;
		}
		if (SKIP_PATH.test(url)) {
			return url;
		}
		var hash = '';
		var hashIdx = url.indexOf('#');
		if (hashIdx >= 0) {
			hash = url.slice(hashIdx);
			url = url.slice(0, hashIdx);
		}
		var qIdx = url.indexOf('?');
		if (qIdx < 0) {
			return url + hash;
		}
		var path = url.slice(0, qIdx);
		var parts = url.slice(qIdx + 1).split('&').filter(function (part) {
			if (!part) {
				return false;
			}
			return part.split('=')[0].toLowerCase() !== 'app';
		});
		if (parts.length) {
			return path + '?' + parts.join('&') + hash;
		}
		return path + hash;
	}

	function applyVisibleUrl() {
		if (!window.history || typeof history.replaceState !== 'function') {
			return;
		}
		var now = window.location.pathname + window.location.search + window.location.hash;
		var next = stripAppParam(now);
		if (next && next !== now) {
			try {
				history.replaceState(history.state, document.title, next);
			} catch (e) { /* ignore */ }
		}
	}

	function captureFromAddress() {
		var appName = readAppFromSearch(window.location.search);
		if (appName) {
			window.__mkAppName = appName;
		}
	}

	function wrapHistory(methodName) {
		var orig = history[methodName];
		if (typeof orig !== 'function') {
			return;
		}
		history[methodName] = function (state, title, url) {
			if (typeof url === 'string' && url) {
				url = stripAppParam(url);
			}
			if (arguments.length >= 3) {
				return orig.call(this, state, title, url);
			}
			return orig.apply(this, arguments);
		};
	}

	window.mkGetAppName = currentApp;
	captureFromAddress();
	wrapHistory('replaceState');
	wrapHistory('pushState');
	applyVisibleUrl();

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', applyVisibleUrl);
	}
	window.addEventListener('popstate', applyVisibleUrl);
})(window, document);
