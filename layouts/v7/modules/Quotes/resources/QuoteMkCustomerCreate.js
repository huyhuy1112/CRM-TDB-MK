/**
 * Quotes (Create/Edit) — nút "+" ở ô Khách hàng → popup tạo khách hàng nhanh.
 *
 * - Chặn quick-create mặc định của Vtiger (referenceCreateHandler → #quickCreateModules).
 * - Mở modal với các trường giống form Tạo khách hàng hiện đại:
 *   Tên KH, SĐT, Mã KH, Email, Địa chỉ, Mô hình KD, Phụ trách,
 *   Đã cấp bằng, Đã cấp tài khoản, Tags, Công ty / chủ quán.
 * - Lưu xong tự động chọn khách hàng vừa tạo vào báo giá (không reload).
 */
(function ($) {
	'use strict';

	var MK_BUILD = '20261031_quote_cust_create';
	var MODAL_ID = 'mk-qt-cust-create-modal';
	var state = {
		meta: null,
		metaLoaded: false,
		opening: false,
		tags: {},
		accountTimer: null,
		accountItems: []
	};

	function esc(s) {
		return String(s == null ? '' : s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function notify(message, isError) {
		var msg = $.trim(String(message || ''));
		if (!msg) {
			return;
		}
		if (window.app && app.helper) {
			if (isError && app.helper.showErrorNotification) {
				app.helper.showErrorNotification({ message: msg });
				return;
			}
			if (!isError && app.helper.showSuccessNotification) {
				app.helper.showSuccessNotification({ message: msg });
				return;
			}
		}
		if (isError) {
			window.alert(msg);
		}
	}

	function apiPost(data) {
		if (window.app && app.request && app.request.post) {
			return app.request.post({ data: data });
		}
		return $.Deferred(function (d) {
			$.ajax({ url: 'index.php', type: 'POST', dataType: 'json', data: data })
				.done(function (r) {
					d.resolve(null, (r && r.result) ? r.result : r);
				})
				.fail(function (xhr) {
					d.resolve({ message: (xhr && xhr.responseText) || 'Không kết nối được máy chủ.' }, null);
				});
		}).promise();
	}

	function tagRef() {
		return window.ContactsLovableRef || null;
	}

	function tagCatalog() {
		var ref = tagRef();
		if (!ref || !ref.getCreateTagCatalog) {
			return [];
		}
		var catalog = ref.getCreateTagCatalog();
		if (window.MkTagCatalog && window.MkTagCatalog.filterCatalog) {
			catalog = window.MkTagCatalog.filterCatalog(catalog);
		}
		return catalog || [];
	}

	function loadMeta() {
		if (state.metaLoaded && state.meta) {
			return $.Deferred().resolve(state.meta).promise();
		}
		return apiPost({
			module: 'Contacts',
			action: 'ModernApi',
			mode: 'create_meta'
		}).then(function (err, res) {
			if (err || !res) {
				return null;
			}
			state.meta = res || {};
			state.metaLoaded = true;
			return state.meta;
		});
	}

	function selectedTagKeys() {
		var keys = [];
		$.each(state.tags, function (k, on) {
			if (on) {
				keys.push(k);
			}
		});
		return keys;
	}

	function renderTagGroups($host) {
		var catalog = tagCatalog();
		if (!$host.length) {
			return;
		}
		$host.html(
			catalog
				.map(function (g) {
					var chips = (g.tags || [])
						.map(function (t) {
							var on = !!state.tags[t.key];
							var cls = t.cls || '';
							return (
								'<button type="button" class="mk-qt-cc-chip' +
								(cls ? ' ' + cls : '') +
								(on ? ' is-on' : '') +
								'" data-tag="' +
								esc(t.key) +
								'" data-group="' +
								esc(g.id) +
								'" aria-pressed="' +
								(on ? 'true' : 'false') +
								'">' +
								esc(t.label) +
								'</button>'
							);
						})
						.join('');
					return (
						'<div class="mk-qt-cc-group" data-group="' +
						esc(g.id) +
						'">' +
						'<div class="mk-qt-cc-group__title">' +
						esc(g.label) +
						'</div>' +
						'<div class="mk-qt-cc-group__chips">' +
						chips +
						'</div></div>'
					);
				})
				.join('')
		);
	}

	function field(label, name, opts) {
		opts = opts || {};
		var required = opts.required ? ' <span class="redColor">*</span>' : '';
		var input;
		if (opts.type === 'select') {
			input =
				'<select name="' +
				esc(name) +
				'" class="inputElement mk-qt-cc-input" id="mk-qt-cc-' +
				esc(name) +
				'">' +
				(opts.options || [])
					.map(function (o) {
						var val = typeof o === 'string' ? o : o.id;
						var lbl = typeof o === 'string' ? o : o.label;
						return '<option value="' + esc(val) + '">' + esc(lbl) + '</option>';
					})
					.join('') +
				'</select>';
		} else {
			input =
				'<input type="' +
				(opts.type || 'text') +
				'" name="' +
				esc(name) +
				'" class="inputElement mk-qt-cc-input' +
				(opts.required ? ' required' : '') +
				'" id="mk-qt-cc-' +
				esc(name) +
				'" value="' +
				esc(opts.value || '') +
				'" maxlength="' +
				(opts.maxlength || 100) +
				'" placeholder="' +
				esc(opts.placeholder || '') +
				'" autocomplete="off"' +
				(opts.required ? ' data-rule-required="true"' : '') +
				' />';
		}
		return (
			'<div class="mk-qt-cc-field' +
			(opts.half ? ' mk-qt-cc-field--half' : '') +
			'">' +
			'<label for="mk-qt-cc-' +
			esc(name) +
			'">' +
			esc(label) +
			required +
			'</label>' +
			input +
			(opts.hint ? '<small class="mk-qt-cc-hint">' + esc(opts.hint) + '</small>' : '') +
			'</div>'
		);
	}

	function buildModalHtml(meta) {
		var bizOptions = [''].concat((meta && meta.business_models) || []);
		var users = [{ id: '', label: '— Chưa phân công —' }].concat((meta && meta.assignable_users) || []);
		var creds = (meta && meta.credentials) || {};
		var canEditCode = !!(meta && meta.can_edit_code);

		var html =
			'<div class="mk-qt-cc-modal" id="' +
			MODAL_ID +
			'" role="dialog" aria-modal="true" aria-label="Tạo khách hàng">' +
			'<div class="mk-qt-cc-backdrop" data-mk-cc-close="1"></div>' +
			'<div class="mk-qt-cc-panel">' +
			'<header class="mk-qt-cc-head">' +
			'<div>' +
			'<span class="mk-qt-cc-eyebrow">Báo giá · Khách hàng</span>' +
			'<h3>Tạo khách hàng mới</h3>' +
			'<p class="mk-qt-cc-sub">Điền thông tin và bấm "Tạo &amp; dùng ngay" — khách hàng sẽ được chọn thẳng vào báo giá.</p>' +
			'</div>' +
			'<button type="button" class="mk-qt-cc-x" data-mk-cc-close="1" aria-label="Đóng">&times;</button>' +
			'</header>' +
			'<div class="mk-qt-cc-body">' +
			'<div class="mk-qt-cc-grid">';

		html += field('Tên khách hàng', 'lastname', {
			required: true,
			placeholder: 'VD: Nguyễn Văn A',
			maxlength: 100
		});
		html += field('Số điện thoại', 'phone', {
			half: true,
			placeholder: 'VD: 0912345678',
			maxlength: 10
		});
		html += field('Email', 'email', {
			half: true,
			type: 'email',
			placeholder: 'VD: khachhang@gmail.com',
			maxlength: 100
		});
		if (canEditCode) {
			html += field('Mã khách hàng', 'mk_customer_code', {
				half: true,
				placeholder: 'Để trống để CRM tự tạo KL_...',
				hint: 'Để trống → CRM tự sinh KL_{tên}_{4 số ĐT}'
			});
		}
		html += field('Mô hình kinh doanh', 'mk_business_model', {
			half: true,
			type: 'select',
			options: bizOptions
		});
		html += field('Phụ trách', 'assigned_user_id', {
			half: true,
			type: 'select',
			options: users
		});
		html += field('Địa chỉ', 'mailingstreet', {
			placeholder: 'Số nhà, đường, phường/xã, tỉnh/thành',
			maxlength: 200
		});
		html += field('Đã cấp bằng', 'da_cap_bang', {
			half: true,
			type: 'select',
			options: creds.bang_options || ['Chưa cấp', 'Đã cấp']
		});
		html += field('Đã cấp tài khoản', 'da_cap_tai_khoan', {
			half: true,
			type: 'select',
			options: creds.tk_options || ['Chưa cấp tài khoản', 'Đã cấp']
		});

		html +=
			'<div class="mk-qt-cc-field mk-qt-cc-field--full">' +
			'<label for="mk-qt-cc-account">Công ty / Chủ quán <small>(tuỳ chọn)</small></label>' +
			'<input type="text" id="mk-qt-cc-account" class="inputElement mk-qt-cc-input" ' +
			'name="account_display" autocomplete="off" placeholder="Gõ tên công ty / chủ quán để tìm…" />' +
			'<input type="hidden" name="account_id" id="mk-qt-cc-account-id" value="" />' +
			'<div class="mk-qt-cc-ac" id="mk-qt-cc-ac-list"></div>' +
			'</div>';

		html +=
			'<div class="mk-qt-cc-field mk-qt-cc-field--full">' +
			'<label>Tags</label>' +
			'<div class="mk-qt-cc-tags" id="mk-qt-cc-tags"></div>' +
			'<small class="mk-qt-cc-hint">Tag "Miutea" → mã khách tự sinh dạng MIUTEA_…</small>' +
			'</div>';

		html +=
			'</div>' +
			'<div class="mk-qt-cc-error" id="mk-qt-cc-error" style="display:none"></div>' +
			'</div>' +
			'<footer class="mk-qt-cc-foot">' +
			'<button type="button" class="mk-qt-cc-btn mk-qt-cc-btn--ghost" data-mk-cc-close="1">Hủy</button>' +
			'<button type="button" class="mk-qt-cc-btn mk-qt-cc-btn--primary" id="mk-qt-cc-save">' +
			'<i class="fa fa-check" aria-hidden="true"></i> Tạo &amp; dùng ngay' +
			'</button>' +
			'</footer>' +
			'</div></div>';

		return html;
	}

	function showError(text) {
		var $err = $('#mk-qt-cc-error');
		if (!$err.length) {
			return;
		}
		if (!text) {
			$err.hide().text('');
			return;
		}
		$err.text(text).show();
	}

	function closeModal() {
		$('#' + MODAL_ID).remove();
		$('body').removeClass('mk-qt-cc-open');
		$('body > .mk-qt-cc-backdrop').remove();
	}

	function searchAccounts(q) {
		if (!q || q.length < 2) {
			return $.Deferred().resolve([]).promise();
		}
		return apiPost({
			module: 'Quotes',
			action: 'SearchCustomer',
			q: q,
			scope: 'franchise',
			limit: 12
		}).then(function (err, res) {
			if (err || !res) {
				return [];
			}
			var grouped = res.grouped || {};
			return grouped.ServiceContracts || [];
		});
	}

	function renderAccountList(items) {
		var $box = $('#mk-qt-cc-ac-list');
		if (!$box.length) {
			return;
		}
		if (!items || !items.length) {
			$box.html('').hide();
			return;
		}
		$box
			.html(
				items
					.map(function (it, idx) {
						return (
							'<button type="button" class="mk-qt-cc-ac-item" data-idx="' +
							idx +
							'">' +
							'<span class="mk-qt-cc-ac-item__label">' +
							esc(it.label || '') +
							'</span>' +
							(it.subtitle ? '<span class="mk-qt-cc-ac-item__sub">' + esc(it.subtitle) + '</span>' : '') +
							'</button>'
						);
					})
					.join('')
			)
			.show();
		state.accountItems = items;
	}

	function openModal() {
		if ($('#' + MODAL_ID).length || state.opening) {
			return;
		}
		state.opening = true;
		$('body').addClass('mk-qt-cc-open');
		state.tags = {};
		state.accountItems = [];
		loadMeta().then(function (meta) {
			$('body').append(buildModalHtml(meta || {}));
			var $modal = $('#' + MODAL_ID);
			renderTagGroups($modal.find('#mk-qt-cc-tags'));
			bindModalEvents();
			$modal.find('.mk-qt-cc-input').first().trigger('focus');
		}).always(function () {
			state.opening = false;
		});
	}

	function bindModalEvents() {
		var $modal = $('#' + MODAL_ID);
		if (!$modal.length || $modal.data('mkBound')) {
			return;
		}
		$modal.data('mkBound', 1);

		$modal.on('click', '[data-mk-cc-close]', function (e) {
			e.preventDefault();
			closeModal();
		});

		$modal.on('click', '.mk-qt-cc-chip', function () {
			var $chip = $(this);
			var key = $chip.attr('data-tag');
			var group = $chip.attr('data-group');
			var turningOn = !$chip.hasClass('is-on');
			if (group && turningOn && group !== 'class') {
				$modal
					.find('.mk-qt-cc-chip[data-group="' + group + '"].is-on')
					.each(function () {
						var k = $(this).attr('data-tag');
						if (k) {
							state.tags[k] = false;
						}
						$(this).removeClass('is-on').attr('aria-pressed', 'false');
					});
			}
			state.tags[key] = turningOn;
			$chip.toggleClass('is-on', turningOn).attr('aria-pressed', turningOn ? 'true' : 'false');
		});

		$modal.on('input', '#mk-qt-cc-account', function () {
			var $input = $(this);
			var q = $.trim($input.val() || '');
			$modal.find('#mk-qt-cc-account-id').val('');
			if (state.accountTimer) {
				clearTimeout(state.accountTimer);
			}
			if (!q) {
				renderAccountList([]);
				return;
			}
			state.accountTimer = setTimeout(function () {
				searchAccounts(q).then(function (items) {
					renderAccountList(items);
				});
			}, 280);
		});

		$modal.on('mousedown', '.mk-qt-cc-ac-item', function (e) {
			e.preventDefault();
			var idx = parseInt($(this).attr('data-idx'), 10);
			var item = state.accountItems[idx];
			if (!item) {
				return;
			}
			$modal.find('#mk-qt-cc-account').val(item.label || '');
			$modal.find('#mk-qt-cc-account-id').val(item.account_id || item.id || '');
			renderAccountList([]);
		});

		$modal.on('click', '#mk-qt-cc-save', function () {
			submitModal($modal);
		});

		$modal.on('keydown', 'input', function (e) {
			if (e.keyCode === 13) {
				e.preventDefault();
				submitModal($modal);
			}
		});
	}

	function submitModal($modal) {
		showError('');
		var $btn = $modal.find('#mk-qt-cc-save');
		var lastname = $.trim($modal.find('[name="lastname"]').val() || '');
		if (!lastname) {
			showError('Vui lòng nhập tên khách hàng.');
			$modal.find('[name="lastname"]').trigger('focus');
			return;
		}

		var payload = {
			module: 'Contacts',
			action: 'SaveAjax',
			lastname: lastname,
			phone: $.trim($modal.find('[name="phone"]').val() || ''),
			email: $.trim($modal.find('[name="email"]').val() || ''),
			mailingstreet: $.trim($modal.find('[name="mailingstreet"]').val() || ''),
			mk_customer_code: $.trim($modal.find('[name="mk_customer_code"]').val() || ''),
			mk_business_model: $.trim($modal.find('[name="mk_business_model"]').val() || ''),
			assigned_user_id: $.trim($modal.find('[name="assigned_user_id"]').val() || ''),
			da_cap_bang: $.trim($modal.find('[name="da_cap_bang"]').val() || ''),
			da_cap_tai_khoan: $.trim($modal.find('[name="da_cap_tai_khoan"]').val() || ''),
			account_id: $.trim($modal.find('#mk-qt-cc-account-id').val() || ''),
			mk_tags: JSON.stringify(selectedTagKeys())
		};
		if (payload.mk_business_model === '') {
			delete payload.mk_business_model;
		}
		if (payload.assigned_user_id === '') {
			delete payload.assigned_user_id;
		}
		if (payload.account_id === '') {
			delete payload.account_id;
		}

		$btn.prop('disabled', true).addClass('is-busy');
		apiPost(payload).then(function (err, res) {
			$btn.prop('disabled', false).removeClass('is-busy');
			if (err || !res || res.success === false) {
				var msg = (err && (err.message || err)) || (res && res.message) || 'Không tạo được khách hàng.';
				showError(String(msg));
				notify(String(msg), true);
				return;
			}
			var recordId = res._recordId || (res.result && res.result._recordId) || 0;
			if (!recordId) {
				showError('Tạo khách hàng xong nhưng không lấy được mã bản ghi. Vui lòng thử lại.');
				return;
			}
			bindAfterCreate(recordId);
		});
	}

	function bindAfterCreate(recordId) {
		apiPost({
			module: 'Contacts',
			action: 'ModernApi',
			mode: 'contact_summary',
			record: recordId
		}).then(function (err, res) {
			if (err || !res || res.success === false) {
				showError('Đã tạo khách hàng nhưng không đọc lại được thông tin. Vui lòng tìm và chọn khách hàng.');
				return;
			}
			var item = {
				module: 'Contacts',
				module_label: 'Khách hàng',
				id: res.contact_id || recordId,
				contact_id: res.contact_id || recordId,
				potential_id: 0,
				lead_id: 0,
				servicecontract_id: 0,
				label: res.label || '',
				subtitle: [res.customer_code, res.phone, res.email].filter(Boolean).join(' · '),
				phone: res.phone || '',
				email: res.email || '',
				address: res.address || '',
				extra: res.account_name || '',
				account_id: res.account_id || 0,
				customer_code: res.customer_code || ''
			};
			closeModal();
			var applied = false;
			if (window.__mkQuoteCreateUi && typeof window.__mkQuoteCreateUi.applyCustomerSelection === 'function') {
				window.__mkQuoteCreateUi.applyCustomerSelection(item);
				applied = true;
			}
			notify(
				applied
					? 'Đã tạo khách hàng "' + (item.label || '') + '" và chọn vào báo giá.'
					: 'Đã tạo khách hàng "' + (item.label || '') + '".',
				!applied
			);
		});
	}

	/**
	 * Chặn quick-create mặc định của Vtiger và mở modal của ta.
	 * Bắt ở capture phase để chặn trước handler của Vtiger_Edit_Js.
	 */
	function interceptPlus() {
		document.addEventListener(
			'click',
			function (e) {
				var target = e.target;
				if (!target || !target.closest) {
					return;
				}
				var $plus = $(target).closest('.createReferenceRecord');
				if (!$plus.length) {
					return;
				}
				if (!$plus.closest('.mk-qt-customer-ref, .mk-qt-contact-ref, tr.mk-qt-customer-row').length) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				e.stopImmediatePropagation();
				openModal();
			},
			true
		);
	}

	$(function () {
		interceptPlus();

		$(document).on('keydown.mkQtCc', function (e) {
			if (e.keyCode === 27 && $('#' + MODAL_ID).length) {
				closeModal();
			}
		});
	});

	window.MkQuoteCustomerCreate = {
		open: openModal,
		close: closeModal,
		build: MK_BUILD
	};
})(jQuery);
