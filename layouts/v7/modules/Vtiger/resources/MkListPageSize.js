/**
 * List page size 20 / 50 / 100 — persist per module.
 */
(function (global) {
	'use strict';

	var SIZES = [20, 50, 100];
	var DEFAULT_SIZE = 20;
	var PREFIX = 'mk_list_page_size_';

	function moduleName(mod) {
		if (mod) {
			return String(mod);
		}
		if (global.app && typeof app.getModuleName === 'function') {
			return String(app.getModuleName() || 'default');
		}
		if (document.body && document.body.getAttribute('data-module')) {
			return String(document.body.getAttribute('data-module') || 'default');
		}
		return 'default';
	}

	function normalize(n) {
		var v = parseInt(n, 10);
		if (SIZES.indexOf(v) !== -1) {
			return v;
		}
		return DEFAULT_SIZE;
	}

	function get(mod) {
		var key = PREFIX + moduleName(mod);
		try {
			return normalize(global.localStorage.getItem(key));
		} catch (e) {
			return DEFAULT_SIZE;
		}
	}

	function set(mod, size) {
		var n = normalize(size);
		try {
			global.localStorage.setItem(PREFIX + moduleName(mod), String(n));
		} catch (e) {
			/* ignore */
		}
		return n;
	}

	function selectHtml(current, extraClass) {
		current = normalize(current);
		var cls = 'mk-page-size' + (extraClass ? ' ' + extraClass : '');
		var html =
			'<label class="' +
			cls +
			'"><span class="mk-page-size__label">Mỗi trang</span>' +
			'<select class="mk-page-size__select" aria-label="Số dòng mỗi trang">';
		var i;
		for (i = 0; i < SIZES.length; i++) {
			html +=
				'<option value="' +
				SIZES[i] +
				'"' +
				(SIZES[i] === current ? ' selected' : '') +
				'>' +
				SIZES[i] +
				'</option>';
		}
		html += '</select></label>';
		return html;
	}

	global.MkListPageSize = {
		SIZES: SIZES,
		DEFAULT: DEFAULT_SIZE,
		normalize: normalize,
		get: get,
		set: set,
		selectHtml: selectHtml,
		moduleName: moduleName
	};
})(typeof window !== 'undefined' ? window : this);
