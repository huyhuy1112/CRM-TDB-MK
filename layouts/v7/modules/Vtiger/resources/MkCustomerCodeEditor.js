/**
 * Mã khách hàng — hiển thị + sửa inline trên trang chi tiết Khách hàng (Contacts) / Chủ quán (Accounts).
 *
 * - Quyền sửa: Admin + role Sales (NK Sale, NK Sale Manager…) + Kế toán (NK KTT, NK Ke toan).
 * - Lưu qua ModernApi mode=save_customer_code (uitype 4 không sửa được bằng form stock).
 * - Server tự đồng bộ mã mới sang Đơn hàng / Trạng thái đơn hàng (customerno).
 *
 * Cấu hình được inject từ PHP (modules/{Contacts,Accounts}/views/Detail.php):
 *   window.MK_CUSTOMER_CODE_EDIT = { module, id, code, canEdit }
 */
(function ($) {
	'use strict';

	function config() {
		return window.MK_CUSTOMER_CODE_EDIT || {};
	}

	function isScoped() {
		var b = document.body;
		if (!b) return false;
		if (b.getAttribute('data-view') !== 'Detail') return false;
		var mod = b.getAttribute('data-module');
		return mod === 'Contacts' || mod === 'Accounts';
	}

	function recordId() {
		var cfg = config();
		if (cfg.id) return String(cfg.id);
		var el = document.getElementById('recordId');
		return el ? String(el.value || '').trim() : '';
	}

	function apiPost(data) {
		if (typeof app !== 'undefined' && app.request && app.request.post) {
			return app.request.post({ data: data });
		}
		return $.Deferred(function (d) {
			$.ajax({ url: 'index.php', type: 'POST', dataType: 'json', data: data })
				.done(function (r) { d.resolve(null, r && r.result ? r.result : r); })
				.fail(function (xhr) { d.resolve({ message: (xhr && xhr.responseText) || 'Không lưu được mã khách hàng.' }, null); });
		}).promise();
	}

	function notifyError(msg) {
		if (typeof app !== 'undefined' && app.helper && app.helper.showErrorNotification) {
			app.helper.showErrorNotification({ message: String(msg) });
		} else {
			window.alert(String(msg));
		}
	}

	function notifyOk(msg) {
		if (typeof app !== 'undefined' && app.helper && app.helper.showSuccessNotification) {
			app.helper.showSuccessNotification({ message: String(msg) });
		}
	}

	function esc(s) {
		return String(s == null ? '' : s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function decodeEntities(s) {
		if (s == null || s === '') return '';
		var str = String(s);
		if (str.indexOf('&') === -1) return str;
		var ta = document.createElement('textarea');
		ta.innerHTML = str;
		return ta.value;
	}

	function currentCode() {
		var cfg = config();
		if (cfg.code !== undefined && cfg.code !== null && String(cfg.code) !== '') {
			return decodeEntities(String(cfg.code));
		}
		var $row = $('[data-mk-customer-code-row="1"]');
		if (!$row.length) return '';
		var text = String($row.find('.mk-customer-code__value').first().text() || '').trim();
		if (text === '—' || text === '--' || text === '') return '';
		return decodeEntities(text);
	}

	/** Nội dung ô giá trị (kèm nút sửa nếu được phép). */
	function cellHtml(code, editable) {
		var action = editable
			? '<span class="mk-customer-code__pencil" title="Sửa mã khách hàng"><i class="fa fa-pencil" aria-hidden="true"></i></span>'
			: '';
		return (
			'<div class="mk-customer-code__wrap">' +
				'<span class="value mk-customer-code__value">' + (code !== '' ? esc(code) : '—') + '</span>' +
				action +
			'</div>' +
			'<div class="mk-customer-code__editor hide">' +
				'<input type="text" class="inputElement mk-customer-code__input" maxlength="100" placeholder="Nhập mã khách hàng" value="' + esc(code) + '" />' +
				'<button type="button" class="btn btn-sm btn-default mk-customer-code__save">Lưu</button>' +
				'<button type="button" class="btn btn-sm btn-default mk-customer-code__cancel">Hủy</button>' +
			'</div>'
		);
	}

	function bindRow($row) {
		if (!$row || !$row.length || $row.data('mkBound')) return;
		$row.data('mkBound', 1);

		var $wrap = $row.find('.mk-customer-code__wrap').first();
		var $editor = $row.find('.mk-customer-code__editor').first();
		var $input = $row.find('.mk-customer-code__input').first();
		var $value = $row.find('.mk-customer-code__value').first();

		$row.on('click', '.mk-customer-code__pencil', function (e) {
			e.preventDefault();
			e.stopPropagation();
			$input.val(currentCode());
			$wrap.addClass('hide');
			$editor.removeClass('hide');
			$input.focus();
			$input.select();
		});

		$row.on('click', '.mk-customer-code__cancel', function (e) {
			e.preventDefault();
			e.stopPropagation();
			$editor.addClass('hide');
			$wrap.removeClass('hide');
		});

		$row.on('keydown', '.mk-customer-code__input', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				$row.find('.mk-customer-code__save').first().trigger('click');
			} else if (e.key === 'Escape') {
				e.preventDefault();
				$row.find('.mk-customer-code__cancel').first().trigger('click');
			}
		});

		$row.on('click', '.mk-customer-code__save', function (e) {
			e.preventDefault();
			e.stopPropagation();
			var $btn = $(this);
			var code = String($input.val() || '').trim();
			var rid = recordId();
			if (!rid) {
				notifyError('Không tìm thấy khách hàng.');
				return;
			}
			$btn.prop('disabled', true);
			apiPost({
				module: (config().module || (document.body.getAttribute('data-module') || '')),
				action: 'ModernApi',
				mode: 'save_customer_code',
				record: rid,
				customer_code: code
			}).then(function (err, res) {
				$btn.prop('disabled', false);
				if (err || !res || res.success === false) {
					var msg = (res && (res.message || res.error)) || (err && (err.message || err.error)) || 'Không lưu được mã khách hàng.';
					notifyError(msg);
					return;
				}
				var saved = res.code !== undefined && res.code !== null ? res.code : code;
				$value.text(saved !== '' ? saved : '—');
				$editor.addClass('hide');
				$wrap.removeClass('hide');
				var cfg = config();
				cfg.code = saved;
				window.MK_CUSTOMER_CODE_EDIT = cfg;
				notifyOk('Đã cập nhật mã khách hàng.');
				try {
					document.dispatchEvent(new CustomEvent('mk-customer-code-updated', {
						detail: { module: config().module, id: rid, code: saved }
					}));
				} catch (evErr) { /* ignore */ }
			});
		});
	}

	/** Tìm tbody của bảng "Thông tin chính" (key fields) trên trang chi tiết. */
	function summaryBody() {
		var selectors = [
			'.mk-contact-detail-kv-wrap .summary-table > tbody',
			'.mk-acc-detail-kv-wrap .summary-table > tbody'
		];
		for (var i = 0; i < selectors.length; i++) {
			var $body = $(selectors[i]).first();
			if ($body.length) return $body;
		}
		return $('body[data-view="Detail"] .summary-table > tbody').first();
	}

	function labelIsCode($label) {
		var text = String($label.text() || '').replace(/\*/g, '').replace(/\s+/g, ' ').trim().toLowerCase();
		if (text === '') return false;
		var needles = ['mã khách hàng', 'mã khach hang', 'mã tuibao', 'ma tuibao', 'mã khách', 'ma khach', 'contact id', 'account no', 'customer no'];
		for (var i = 0; i < needles.length; i++) {
			if (text === needles[i]) return true;
		}
		return false;
	}

	/** Ô trong bảng chi tiết đầy đủ (detailview-table). */
	function detailCell() {
		var mod = document.body.getAttribute('data-module');
		var field = mod === 'Accounts' ? 'account_no' : 'contact_no';
		var id = mod + '_detailView_fieldValue_' + field;
		var el = document.getElementById(id);
		if (el) return $(el);
		// Tìm theo nhãn.
		var $found = $('table.detailview-table td.fieldLabel').filter(function () {
			return labelIsCode($(this));
		}).first();
		if ($found.length) {
			return $found.next('td.fieldValue');
		}
		return $();
	}

	function syncValue($row, cfg) {
		if (cfg.code === undefined || cfg.code === null || String(cfg.code) === '') return;
		var $val = $row.find('.mk-customer-code__value').first();
		if ($val.length && String($val.text() || '').trim() !== String(cfg.code).trim()) {
			$val.text(String(cfg.code));
		}
	}

	function injectSummary($body, editable, code) {
		// 1. Row đã có sẵn do module render (field "Mã khách hàng" trong key fields)?
		var $existing = $body.find('[data-mk-customer-code-row="1"]').first();
		if ($existing.length) {
			syncValue($existing, config());
			return true;
		}
		var $found = $body.find('tr.summaryViewEntries').filter(function () {
			return labelIsCode($(this).find('td.fieldLabel').first());
		}).first();
		if ($found.length) {
			$found.attr('data-mk-customer-code-row', '1');
			$found.find('td.fieldValue').first().html(cellHtml(code, editable));
			bindRow($found);
			return true;
		}

		// 2. Chưa có → chèn row mới ở đầu bảng.
		var $row = $(
			'<tr class="summaryViewEntries mk-customer-code-row" data-mk-customer-code-row="1">' +
				'<td class="fieldLabel">' +
					'<label class="muted textOverflowEllipsis" title="Mã khách hàng">Mã khách hàng</label>' +
				'</td>' +
				'<td class="fieldValue"><div class="mk-customer-code__cell"></div></td>' +
			'</tr>'
		);
		$row.find('.mk-customer-code__cell').html(cellHtml(code, editable));
		$body.prepend($row);
		bindRow($row);
		return true;
	}

	function injectDetail($cell, editable, code) {
		if (!$cell || !$cell.length) return false;
		if ($cell.attr('data-mk-customer-code-row') === '1') {
			syncValue($cell, config());
			return true;
		}
		var $host = $cell.length ? $cell : $();
		$host.attr('data-mk-customer-code-row', '1');
		$host.html(cellHtml(code, editable));
		bindRow($host);
		return true;
	}

	function inject() {
		if (!isScoped()) return;
		var cfg = config();
		var editable = !!(cfg.canEdit && Number(cfg.canEdit) === 1);
		var code = currentCode();

		var $body = summaryBody();
		if ($body.length) {
			injectSummary($body, editable, code);
			return;
		}
		var $cell = detailCell();
		if ($cell.length) {
			injectDetail($cell, editable, code);
		}
	}

	function boot() {
		inject();
		setTimeout(inject, 250);
		setTimeout(inject, 700);
		setTimeout(inject, 1500);
		if (typeof MutationObserver !== 'undefined') {
			var mo = new MutationObserver(function () { inject(); });
			var root = document.querySelector('.detailview-content') || document.body;
			if (root) {
				mo.observe(root, { childList: true, subtree: true });
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}

	window.MkCustomerCodeEditor = { inject: inject };
})(jQuery);
