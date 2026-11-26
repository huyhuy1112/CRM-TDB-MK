/**
 * CRM overlay dialogs — replace native window.alert / confirm / prompt.
 */
(function (global) {
	'use strict';

	var ROOT_ID = 'mkCrmDialog';
	var STYLE_ID = 'mkCrmDialogStyle';
	var nativeAlert = global.alert;

	function esc(s) {
		return String(s == null ? '' : s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function inferTone(message, options) {
		if (options && options.tone) {
			return options.tone === 'danger' ? 'danger' : 'primary';
		}
		if (/xoá|xóa|xoa|thùng rác|xóa vĩnh viễn|delete|purge/i.test(String(message || ''))) {
			return 'danger';
		}
		return 'primary';
	}

	function lineHtml(message) {
		return String(message || '')
			.split(/\n+/)
			.map(function (line) {
				return line.trim();
			})
			.filter(Boolean)
			.map(function (line) {
				return '<p>' + esc(line) + '</p>';
			})
			.join('');
	}

	function ensureRoot() {
		var existing = document.getElementById(ROOT_ID);
		if (existing && existing.parentNode) {
			existing.parentNode.removeChild(existing);
		}
		var root = document.createElement('div');
		root.id = ROOT_ID;
		return root;
	}

	function openDialog(opts) {
		opts = opts || {};
		return new Promise(function (resolve) {
			var root = ensureRoot();
			var tone = inferTone(opts.message, opts);
			var title = opts.title || (opts.mode === 'prompt' ? 'Nhập thông tin' : opts.mode === 'alert' ? 'Thông báo' : 'Xác nhận');
			var okLabel = opts.okLabel || (opts.mode === 'alert' ? 'Đóng' : opts.mode === 'prompt' ? 'Lưu' : 'Xác nhận');
			var body = lineHtml(opts.message);
			var inputHtml = '';
			if (opts.mode === 'prompt') {
				inputHtml =
					'<input class="mk-crm-dialog__input" type="text" value="' +
					esc(opts.value || '') +
					'" placeholder="' +
					esc(opts.placeholder || '') +
					'" autocomplete="off" />';
			}
			var cancelHtml =
				opts.mode === 'alert'
					? ''
					: '<button type="button" class="mk-crm-dialog__btn mk-crm-dialog__btn--cancel">Huỷ</button>';
			root.innerHTML =
				'<div class="mk-crm-dialog__card mk-crm-dialog__card--' +
				tone +
				'" role="dialog" aria-modal="true">' +
				'<h3 class="mk-crm-dialog__title">' +
				esc(title) +
				'</h3>' +
				'<div class="mk-crm-dialog__body">' +
				body +
				inputHtml +
				'</div>' +
				'<div class="mk-crm-dialog__actions">' +
				cancelHtml +
				'<button type="button" class="mk-crm-dialog__btn mk-crm-dialog__btn--ok mk-crm-dialog__btn--' +
				tone +
				'">' +
				esc(okLabel) +
				'</button></div></div>';

			function close(result) {
				if (root.parentNode) {
					root.parentNode.removeChild(root);
				}
				document.removeEventListener('keydown', onKey, true);
				resolve(result);
			}

			function onKey(e) {
				if (e.key === 'Escape' || e.which === 27) {
					e.preventDefault();
					close(opts.mode === 'confirm' ? false : null);
				}
				if ((e.key === 'Enter' || e.which === 13) && opts.mode !== 'alert') {
					if (e.target && e.target.tagName === 'TEXTAREA') {
						return;
					}
					e.preventDefault();
					finishOk();
				}
			}

			function finishOk() {
				if (opts.mode === 'prompt') {
					var input = root.querySelector('.mk-crm-dialog__input');
					close(input ? String(input.value) : '');
					return;
				}
				close(opts.mode === 'alert' ? true : true);
			}

			root.addEventListener('click', function (e) {
				if (e.target === root) {
					close(opts.mode === 'confirm' ? false : opts.mode === 'alert' ? true : null);
				}
			});
			var cancelBtn = root.querySelector('.mk-crm-dialog__btn--cancel');
			if (cancelBtn) {
				cancelBtn.addEventListener('click', function () {
					close(opts.mode === 'confirm' ? false : null);
				});
			}
			root.querySelector('.mk-crm-dialog__btn--ok').addEventListener('click', finishOk);
			document.addEventListener('keydown', onKey, true);
			(document.body || document.documentElement).appendChild(root);
			var focusEl = root.querySelector('.mk-crm-dialog__input') || root.querySelector('.mk-crm-dialog__btn--ok');
			if (focusEl && focusEl.focus) {
				setTimeout(function () {
					focusEl.focus();
					if (focusEl.select && opts.mode === 'prompt') {
						focusEl.select();
					}
				}, 0);
			}
		});
	}

	var api = {
		alert: function (message, options) {
			options = options || {};
			options.mode = 'alert';
			options.message = message;
			if (!options.title) {
				options.title = 'Thông báo';
			}
			return openDialog(options);
		},
		confirm: function (message, options) {
			options = options || {};
			options.mode = 'confirm';
			options.message = message;
			if (!options.title) {
				options.title = 'Xác nhận thao tác';
			}
			return openDialog(options).then(function (ok) {
				return !!ok;
			});
		},
		prompt: function (message, defaultValue, options) {
			options = options || {};
			options.mode = 'prompt';
			options.message = message;
			options.value = defaultValue == null ? '' : defaultValue;
			if (!options.title) {
				options.title = 'Nhập thông tin';
			}
			return openDialog(options);
		},
		guard: function (message, fn, options) {
			return api.confirm(message, options).then(function (ok) {
				if (!ok) {
					return false;
				}
				if (typeof fn === 'function') {
					return fn();
				}
				return true;
			});
		}
	};

	global.MkCrmDialog = api;
	if (typeof global.MkWhConfirm !== 'function') {
		global.MkWhConfirm = function (message) {
			return api.confirm(message);
		};
	}

	try {
		global.alert = function (message) {
			try {
				api.alert(message);
			} catch (err) {
				if (typeof nativeAlert === 'function') {
					nativeAlert(String(message == null ? '' : message));
				}
			}
		};
	} catch (patchErr) {
		/* ignore */
	}
})(typeof window !== 'undefined' ? window : this);
