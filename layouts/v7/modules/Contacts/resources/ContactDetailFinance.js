/**
 * Contacts Detail — Tài chính & công nợ:
 *   - Nợ cần thu (theo lịch sử chi trả của các đơn).
 *   - Lịch sử đặt hàng: mã đơn + bấm để popup chi tiết đơn.
 *   - Chiết khấu thanh toán (cộng thêm vào chiết khấu tổng của đơn).
 *   - Điều chỉnh nợ (tăng/giảm kèm ngày + mô tả).
 */
(function ($) {
	'use strict';

	function byId(id) {
		return document.getElementById(id);
	}

	function esc(s) {
		var d = document.createElement('div');
		d.textContent = s == null ? '' : String(s);
		return d.innerHTML;
	}

	function formatVnd(n) {
		try {
			return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(n || 0);
		} catch (e) {
			return (n || 0).toLocaleString('vi-VN') + ' đ';
		}
	}

	/**
	 * Hình thức thanh toán → icon + chữ.
	 * cash = Tiền mặt, transfer = Chuyển khoản, còn lại = chưa xác định.
	 */
	function paymentMethodHtml(method, methodLabel) {
		var m = String(method == null ? '' : method).toLowerCase();
		var label = String(methodLabel == null ? '' : methodLabel).trim();
		if (m === 'cash') {
			return (
				'<span class="mk-contact-payhist-method is-cash">' +
				'<i class="fa fa-money" aria-hidden="true"></i>' +
				'<span>' + esc(label || 'Tiền mặt') + '</span></span>'
			);
		}
		if (m === 'transfer') {
			return (
				'<span class="mk-contact-payhist-method is-transfer">' +
				'<i class="fa fa-bank" aria-hidden="true"></i>' +
				'<span>' + esc(label || 'Chuyển khoản') + '</span></span>'
			);
		}
		return (
			'<span class="mk-contact-payhist-method is-unknown">' +
			'<i class="fa fa-question-circle" aria-hidden="true"></i>' +
			'<span>' + esc(label || 'Chưa xác định') + '</span></span>'
		);
	}

	/**
	 * Dòng lịch sử âm (điều chỉnh / thu hồi) → CurrencyField ghi ký tự '-' ở đầu.
	 */
	function isNegativeAmount(display) {
		return /^\s*-/.test(String(display == null ? '' : display));
	}

	/**
	 * Chip "Người nhập": avatar tròn chữ cái đầu + tên đầy đủ.
	 * Dữ liệu cũ không rõ người → hiển thị "—" (chip xám, không avatar).
	 */
	function editorHtml(row) {
		var name = String((row && row.editor) || '').trim();
		var initial = String((row && row.editor_initial) || '').trim();
		var title = String((row && row.editor_title) || '').trim();
		if (!name || name === '—') {
			return (
				'<span class="mk-contact-payhist-editor is-unknown" title="Không rõ người nhập">' +
				'<span class="mk-contact-payhist-editor__avatar is-empty" aria-hidden="true">?</span>' +
				'<span class="mk-contact-payhist-editor__name">—</span></span>'
			);
		}
		if (!initial) {
			initial = name.substring(0, 1);
		}
		return (
			'<span class="mk-contact-payhist-editor" title="' + esc(title || ('Người nhập: ' + name)) + '">' +
			'<span class="mk-contact-payhist-editor__avatar" aria-hidden="true">' + esc(initial) + '</span>' +
			'<span class="mk-contact-payhist-editor__name">' + esc(name) + '</span></span>'
		);
	}

	/**
	 * Chip "Chuyển dư" cho dòng lịch sử là tiền khách trả nhiều hơn tổng tiền đơn.
	 */
	function surplusChipHtml(row) {
		if (!row || !row.is_surplus) {
			return '';
		}
		return '<em class="mk-contact-payhist-table__surplus">Chuyển dư</em>';
	}

	/**
	 * Ô meta "Tiền khách chuyển dư" trong header modal (chỉ hiện khi > 0).
	 */
	function surplusMetaHtml(surplusDisplay) {
		if (!surplusDisplay || surplusDisplay === '0' || surplusDisplay === '0 ₫') {
			return '';
		}
		return (
			'<div class="mk-contact-order-modal__meta-item is-surplus">' +
			'<span>Tiền khách chuyển dư</span>' +
			'<strong class="mk-contact-order-modal__surplus">' + esc(surplusDisplay) + '</strong>' +
			'</div>'
		);
	}

	function recordId() {
		var el = byId('recordId') || document.querySelector('input[name="record_id"]');
		return el && el.value ? String(el.value) : '';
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

	function apiPost(data, done) {
		if (typeof app === 'undefined' || !app.request) {
			done({ message: 'Không kết nối được máy chủ.' }, null);
			return;
		}
		app.request.post({ data: data }).then(function (err, res) {
			if (err) {
				done(typeof err === 'string' ? { message: err } : err, null);
				return;
			}
			// Một số bản Vtiger bọc thêm { result: {...} }.
			if (res && res.result && typeof res.result === 'object' && res.summary === undefined && res.order === undefined) {
				res = res.result;
			}
			if (res && res.success === false) {
				done((res.error && res.error.message) || res.error || res.message || res, res);
				return;
			}
			done(null, res);
		});
	}

	/** Đồng bộ lại lịch sử mua hàng (lane Nguyên liệu) sau khi đổi CK / công nợ. */
	function refreshLinkedCommerce() {
		try {
			if (typeof window.mkContactRefreshPurchaseHistory === 'function') {
				window.mkContactRefreshPurchaseHistory();
			}
		} catch (e) {
			/* ignore */
		}
	}

	/* ---------------------------------------------------------------
	 * Popup chi tiết đơn hàng (dùng chung với lịch sử mua hàng)
	 * ------------------------------------------------------------- */
	function openOrderPopup(orderId) {
		var id = parseInt(orderId, 10);
		if (!id) return;
		apiPost(
			{
				module: 'Contacts',
				action: 'FinanceApi',
				mode: 'order_detail',
				record: recordId(),
				salesorder_id: id,
			},
			function (err, res) {
				if (err || !res || !res.order) {
					notifyError((err && err.message) || 'Không tải được chi tiết đơn hàng.');
					return;
				}
				showOrderModal(res.order);
			}
		);
	}

	function showOrderModal(order) {
		var lines = (order && order.lines) || [];
		var payments = (order && order.payments) || [];
		var lineRows = lines
			.map(function (l) {
				return (
					'<tr><td>' +
					esc(l.product) +
					'</td><td>' +
					esc(l.qty) +
					'</td><td>' +
					esc(l.value_display) +
					'</td></tr>'
				);
			})
			.join('');
		var payRows = payments
			.map(function (p, i) {
				var amountDisplay = p.amount || '';
				var neg = isNegativeAmount(amountDisplay);
				var surplus = !!p.is_surplus;
				return (
					'<tr class="' + (neg ? 'is-negative ' : '') + (surplus ? 'is-surplus' : '') + '">' +
					'<td class="mk-contact-payhist-table__seq">' +
					esc(i + 1) +
					'</td><td class="mk-contact-payhist-table__when">' +
					esc(p.when || '') +
					'</td><td class="mk-contact-payhist-table__editor">' +
					editorHtml(p) +
					'</td><td class="mk-contact-payhist-table__method">' +
					paymentMethodHtml(p.method, p.method_label) +
					'</td><td class="mk-contact-payhist-table__amount ' +
					(neg ? 'is-negative' : '') +
					(surplus ? ' is-surplus' : '') +
					'">' +
					(neg ? '<em class="mk-contact-payhist-table__adj">Điều chỉnh</em>' : '') +
					surplusChipHtml(p) +
					esc(amountDisplay) +
					'</td><td class="mk-contact-payhist-table__remaining">' +
					esc(p.remaining || '') +
					'</td></tr>'
				);
			})
			.join('');
		var remaining = Number(order.remaining) || 0;
		var body =
			'<div class="mk-contact-order-modal__meta">' +
			'<div><span>Mã đơn</span><strong>' +
			esc(order.order_no || ('SO #' + order.id)) +
			'</strong></div>' +
			'<div><span>Ngày</span><strong>' +
			esc(order.date || '—') +
			'</strong></div>' +
			'<div><span>Tổng tiền</span><strong>' +
			esc(order.total_display) +
			'</strong></div>' +
			'<div><span>Chiết khấu</span><strong>' +
			esc(order.total_discount_display) +
			'</strong></div>' +
			'<div><span>Đã trả</span><strong>' +
			esc(order.paid_display) +
			'</strong></div>' +
			'<div><span>Còn nợ</span><strong class="' +
			(remaining > 0 ? 'is-debt' : 'is-clear') +
			'">' +
			esc(order.remaining_display) +
			'</strong></div>' +
			surplusMetaHtml(order.surplus_display) +
			'</div>' +
			(order.subject
				? '<p class="mk-contact-order-modal__subject">' + esc(order.subject) + '</p>'
				: '') +
			(lineRows
				? '<h4 class="mk-contact-finance-subtitle">Sản phẩm</h4><div class="mk-contact-finance-table-wrap"><table class="mk-contact-finance-table"><thead><tr><th>Sản phẩm</th><th>SL</th><th>Thành tiền</th></tr></thead><tbody>' +
				  lineRows +
				  '</tbody></table></div>'
				: '') +
			(payRows
				? '<h4 class="mk-contact-finance-subtitle">Lịch sử chi trả</h4><div class="mk-contact-finance-table-wrap"><table class="mk-contact-finance-table mk-contact-payhist-table">' +
				  '<colgroup>' +
				  '<col class="mk-contact-payhist-table__col-seq" />' +
				  '<col class="mk-contact-payhist-table__col-when" />' +
				  '<col class="mk-contact-payhist-table__col-editor" />' +
				  '<col class="mk-contact-payhist-table__col-method" />' +
				  '<col class="mk-contact-payhist-table__col-amount" />' +
				  '<col class="mk-contact-payhist-table__col-remaining" />' +
				  '</colgroup>' +
				  '<thead>' +
				  '<tr>' +
				  '<th class="mk-contact-payhist-table__seq">#</th>' +
				  '<th class="mk-contact-payhist-table__when">Thời điểm</th>' +
				  '<th class="mk-contact-payhist-table__editor">Người nhập</th>' +
				  '<th class="mk-contact-payhist-table__method">Hình thức</th>' +
				  '<th class="mk-contact-payhist-table__amount">Đã trả</th>' +
				  '<th class="mk-contact-payhist-table__remaining">Còn thiếu</th>' +
				  '</tr></thead><tbody>' +
				  payRows +
				  '</tbody></table></div>'
				: '');
		openModal(
			'Chi tiết đơn hàng',
			body,
			null,
			{ submitLabel: false, closeLabel: 'Đóng' }
		);
	}

	/* ---------------------------------------------------------------
	 * Popup lịch sử đã trả của một đơn (nút "Xem" ở cột Lịch sử)
	 * ------------------------------------------------------------- */
	function openPaymentHistory(orderId) {
		var id = parseInt(orderId, 10);
		if (!id) return;
		apiPost(
			{
				module: 'Contacts',
				action: 'FinanceApi',
				mode: 'order_detail',
				record: recordId(),
				salesorder_id: id,
			},
			function (err, res) {
				if (err || !res || !res.order) {
					notifyError((err && err.message) || 'Không tải được lịch sử đã trả.');
					return;
				}
				showPaymentHistoryModal(res.order);
			}
		);
	}

	function showPaymentHistoryModal(order) {
		var payments = (order && order.payments) || [];
		var payRows = payments
			.map(function (p, i) {
				var amountDisplay = p.amount || '';
				var neg = isNegativeAmount(amountDisplay);
				var surplus = !!p.is_surplus;
				return (
					'<tr class="' + (neg ? 'is-negative ' : '') + (surplus ? 'is-surplus' : '') + '">' +
					'<td class="mk-contact-payhist-table__seq">' +
					esc(p.seq != null ? p.seq : i + 1) +
					'</td><td class="mk-contact-payhist-table__when">' +
					esc(p.when || '—') +
					'</td><td class="mk-contact-payhist-table__editor">' +
					editorHtml(p) +
					'</td><td class="mk-contact-payhist-table__method">' +
					paymentMethodHtml(p.method, p.method_label) +
					'</td><td class="mk-contact-payhist-table__amount ' +
					(neg ? 'is-negative' : '') +
					(surplus ? ' is-surplus' : '') +
					'">' +
					(neg ? '<em class="mk-contact-payhist-table__adj">Điều chỉnh</em>' : '') +
					surplusChipHtml(p) +
					esc(amountDisplay) +
					'</td><td class="mk-contact-payhist-table__remaining">' +
					esc(p.remaining || '—') +
					'</td></tr>'
				);
			})
			.join('');

		var payHead =
			'<colgroup>' +
			'<col class="mk-contact-payhist-table__col-seq" />' +
			'<col class="mk-contact-payhist-table__col-when" />' +
			'<col class="mk-contact-payhist-table__col-editor" />' +
			'<col class="mk-contact-payhist-table__col-method" />' +
			'<col class="mk-contact-payhist-table__col-amount" />' +
			'<col class="mk-contact-payhist-table__col-remaining" />' +
			'</colgroup>';
		var payTitleRow =
			'<tr>' +
			'<th class="mk-contact-payhist-table__seq">#</th>' +
			'<th class="mk-contact-payhist-table__when">Thời điểm</th>' +
			'<th class="mk-contact-payhist-table__editor">Người nhập</th>' +
			'<th class="mk-contact-payhist-table__method">Hình thức</th>' +
			'<th class="mk-contact-payhist-table__amount">Đã trả</th>' +
			'<th class="mk-contact-payhist-table__remaining">Còn thiếu</th>' +
			'</tr>';

		var totalDisplay = order.total_display || '0';
		var paidDisplay = order.paid_display || '0';
		var remainingDisplay = order.remaining_display || '0';
		var remaining = Number(order.remaining) || 0;

		var body =
			'<div class="mk-contact-order-modal__meta">' +
			'<div><span>Mã đơn</span><strong>' +
			esc(order.order_no || ('SO #' + order.id)) +
			'</strong></div>' +
			'<div><span>Tổng tiền</span><strong>' +
			esc(totalDisplay) +
			'</strong></div>' +
			'<div><span>Đã trả</span><strong>' +
			esc(paidDisplay) +
			'</strong></div>' +
			'<div><span>Còn nợ</span><strong class="' +
			(remaining > 0 ? 'is-debt' : 'is-clear') +
			'">' +
			esc(remainingDisplay) +
			'</strong></div>' +
			surplusMetaHtml(order.surplus_display) +
			'</div>' +
			'<p class="mk-contact-finance-modal__hint">Dưới đây là từng lần khách đã trả cho đơn này: <strong>số tiền</strong>, <strong>hình thức thanh toán</strong>, <strong>thời điểm</strong> và <strong>người nhập</strong>. Dòng <em>Điều chỉnh</em> (số tiền âm) là lần giảm số đã trả. Dòng <em>Chuyển dư</em> là phần khách trả nhiều hơn tổng tiền đơn.</p>' +
			(payRows
				? '<div class="mk-contact-finance-table-wrap"><table class="mk-contact-finance-table mk-contact-payhist-table">' +
				  payHead +
				  '<thead>' +
				  payTitleRow +
				  '</thead><tbody>' +
				  payRows +
				  '</tbody></table></div>'
				: '<p class="mk-contact-purchase__empty">Đơn này chưa có lần trả nào được ghi nhận.</p>');

		openModal(
			'Lịch sử đã trả',
			body,
			null,
			{ submitLabel: false, closeLabel: 'Đóng' }
		);
	}

	window.MkContactFinance = window.MkContactFinance || {};
	window.MkContactFinance.openOrderPopup = openOrderPopup;
	window.MkContactFinance.openPaymentHistory = openPaymentHistory;
	// Expose hàm render để test / debug giao diện.
	window.MkContactFinance.summaryHtml = summaryHtml;
	window.MkContactFinance.ordersHtml = ordersHtml;
	window.MkContactFinance.adjustmentsHtml = adjustmentsHtml;
	window.MkContactFinance.renderSummary = renderSummary;
	// Expose helper để test / debug giao diện.
	window.MkContactFinance.editorHtml = editorHtml;
	window.MkContactFinance.surplusChipHtml = surplusChipHtml;
	window.MkContactFinance.surplusMetaHtml = surplusMetaHtml;
	window.MkContactFinance.paymentMethodHtml = paymentMethodHtml;
	window.MkContactFinance.isNegativeAmount = isNegativeAmount;

	/* ---------------------------------------------------------------
	 * Render
	 * ------------------------------------------------------------- */
	function summaryHtml(summary) {
		if (!summary) {
			return (
				'<p class="mk-contact-purchase__empty">Chưa có dữ liệu công nợ. ' +
				'<button type="button" class="btn btn-link mk-contact-finance-retry" data-mk-finance-action="reload">Thử lại</button></p>'
			);
		}
		var receivable = Number(summary.receivable) || 0;
		var rows = [
			{ label: 'Tổng giá trị đơn', value: summary.total_display, tone: 'plain' },
			{ label: 'Đã trả', value: summary.paid_display, tone: 'ok' },
			{ label: 'Còn phải thu theo đơn', value: summary.remaining_display, tone: receivable > 0 ? 'warn' : 'ok' },
		];
		if (Number(summary.adjustment_total) !== 0) {
			rows.push({
				label: 'Điều chỉnh nợ',
				value: summary.adjustment_display,
				tone: Number(summary.adjustment_total) > 0 ? 'warn' : 'ok',
			});
		}
		/* Tiền khách chuyển dư (trả nhiều hơn tổng tiền đơn) — chỉ hiện khi có. */
		if (Number(summary.surplus) > 0) {
			rows.push({
				label: 'Tiền khách chuyển dư',
				value: summary.surplus_display,
				tone: 'surplus',
			});
		}
		var tiles = rows
			.map(function (r) {
				return (
					'<div class="mk-contact-finance-summary__tile is-' +
					r.tone +
					'"><span class="mk-contact-finance-summary__label">' +
					esc(r.label) +
					'</span><span class="mk-contact-finance-summary__value">' +
					esc(r.value) +
					'</span></div>'
				);
			})
			.join('');
		var badge = receivable > 0
			? '<span class="mk-contact-finance-summary__badge is-debt">Còn nợ ' + esc(summary.receivable_display) + '</span>'
			: '<span class="mk-contact-finance-summary__badge is-clear">Đã trả hết</span>';
		return (
			'<div class="mk-contact-finance-summary__tiles">' +
			tiles +
			'</div><div class="mk-contact-finance-summary__foot">' +
			badge +
			'<span class="mk-contact-finance-summary__count">Số đơn: ' +
			esc(summary.order_count) +
			'</span></div>'
		);
	}

	function parseMoneyInput(raw) {
		if (raw == null) return NaN;
		var s = String(raw).trim();
		if (!s) return NaN;
		// Accept "1.200.000" / "1,200,000" / "1200000"
		s = s.replace(/\s/g, '').replace(/đ|vnd/gi, '');
		if (s.indexOf(',') >= 0 && s.indexOf('.') >= 0) {
			// Assume last separator is decimal; strip the other as thousands.
			if (s.lastIndexOf(',') > s.lastIndexOf('.')) {
				s = s.replace(/\./g, '').replace(',', '.');
			} else {
				s = s.replace(/,/g, '');
			}
		} else if (s.indexOf(',') >= 0) {
			s = s.replace(/,/g, '');
		} else if (/^\d{1,3}(\.\d{3})+$/.test(s)) {
			s = s.replace(/\./g, '');
		}
		var n = Number(s);
		return isFinite(n) ? n : NaN;
	}

	function editableMoneyCell(opts) {
		var locked = !!opts.locked;
		var title = locked
			? esc(opts.lockReason || 'Đơn đã khóa MISA — không sửa được.')
			: esc(opts.hint || 'Bấm để sửa');
		var extra = opts.extraHtml || '';
		if (locked) {
			return (
				'<td class="mk-contact-finance-order__money is-locked" title="' +
				title +
				'">' +
				'<span class="mk-contact-finance-order__money-text">' +
				esc(opts.display) +
				'</span>' +
				extra +
				' <span class="mk-contact-finance-order__lock">MISA</span></td>'
			);
		}
		return (
			'<td class="mk-contact-finance-order__money is-editable" data-mk-finance-edit="' +
			esc(opts.field) +
			'" data-mk-finance-order-id="' +
			esc(opts.orderId) +
			'" data-mk-finance-value="' +
			esc(opts.value) +
			'" title="' +
			title +
			'">' +
			'<button type="button" class="mk-contact-finance-order__money-btn" data-mk-finance-edit-start="1">' +
			'<span class="mk-contact-finance-order__money-text">' +
			esc(opts.display) +
			'</span>' +
			extra +
			'</button></td>'
		);
	}

	function ordersHtml(summary) {
		var orders = (summary && summary.orders) || [];
		if (!orders.length) {
			return '<p class="mk-contact-purchase__empty">Khách chưa có đơn hàng nào.</p>';
		}
		var rows = orders
			.map(function (o) {
				var remaining = Number(o.remaining) || 0;
				var state = remaining > 0 ? 'is-debt' : 'is-clear';
				var stateText = remaining > 0 ? 'Còn nợ' : 'Đã trả hết';
				var locked = !!o.misa_locked || o.editable === false;
				var lockReason = o.misa_lock_reason || '';
				var discountExtra =
					Number(o.payment_discount) > 0
						? ' <em class="mk-contact-finance-order__extra">(CK TT: ' +
						  esc(o.payment_discount_display) +
						  ')</em>'
						: '';
				/* Cột Lịch sử: badge số lần trả + nút "Xem". */
				var payCount = (o.payments && o.payments.length) || 0;
				var historyCell =
					'<td class="mk-contact-finance-order__history">' +
					'<button type="button" class="mk-contact-finance-history-btn" data-mk-finance-payhist="' +
					esc(o.id) +
					'" title="Xem lịch sử đã trả của đơn này">' +
					'<i class="fa fa-history" aria-hidden="true"></i>' +
					'<span class="mk-contact-finance-history-btn__text">Xem</span>' +
					(payCount > 0
						? '<span class="mk-contact-finance-history-btn__count">' + esc(payCount) + '</span>'
						: '') +
					'</button></td>';
				return (
					'<tr data-mk-finance-order="' +
					esc(o.id) +
					'"' +
					(locked ? ' class="is-misa-locked"' : '') +
					'><td><button type="button" class="mk-contact-finance-order__no" data-mk-finance-open-order="' +
					esc(o.id) +
					'" title="Xem chi tiết đơn">' +
					esc(o.order_no || ('SO #' + o.id)) +
					'</button><div class="mk-contact-finance-order__subject">' +
					esc(o.subject || '') +
					'</div></td>' +
					'<td>' +
					esc(o.date || '—') +
					'</td>' +
					'<td>' +
					esc(o.total_display) +
					'</td>' +
					editableMoneyCell({
						field: 'payment_discount',
						orderId: o.id,
						value: Number(o.payment_discount) || 0,
						display: o.payment_discount_display || formatVnd(o.payment_discount || 0),
						extraHtml: discountExtra
							? ''
							: Number(o.base_discount) > 0
							  ? ' <em class="mk-contact-finance-order__extra">(gốc: ' +
							    esc(o.base_discount_display) +
							    ')</em>'
							  : '',
						locked: locked,
						lockReason: lockReason,
						hint: 'Sửa chiết khấu thanh toán',
					}) +
					editableMoneyCell({
						field: 'paid',
						orderId: o.id,
						value: Number(o.paid) || 0,
						display: o.paid_display || formatVnd(o.paid || 0),
						locked: locked,
						lockReason: lockReason,
						hint: 'Sửa số đã trả (tuyệt đối)',
					}) +
					'<td class="mk-contact-finance-order__remaining ' +
					state +
					'">' +
					esc(o.remaining_display) +
					' <span class="mk-contact-finance-order__state">' +
					esc(stateText) +
					'</span></td>' +
					historyCell +
					'</tr>'
				);
			})
			.join('');
		return (
			'<h3 class="mk-contact-finance-subtitle">Lịch sử đặt hàng</h3>' +
			'<p class="mk-contact-finance-hint">Bấm vào <strong>Chiết khấu TT</strong> hoặc <strong>Đã trả</strong> để sửa. Bấm <strong>Xem</strong> ở cột Lịch sử để xem các lần khách đã trả. Đơn đã đồng bộ MISA sẽ bị khóa.</p>' +
			'<div class="mk-contact-finance-table-wrap"><table class="mk-contact-finance-table">' +
			'<thead><tr><th>Mã đơn hàng</th><th>Ngày</th><th>Tổng tiền</th><th>Chiết khấu TT</th><th>Đã trả</th><th>Còn nợ</th><th>Lịch sử</th></tr></thead>' +
			'<tbody>' +
			rows +
			'</tbody></table></div>'
		);
	}

	function startInlineEdit(cell) {
		if (!cell || cell.getAttribute('data-mk-finance-editing') === '1') return;
		if (cell.classList.contains('is-locked')) return;
		var field = cell.getAttribute('data-mk-finance-edit');
		var orderId = cell.getAttribute('data-mk-finance-order-id');
		var current = cell.getAttribute('data-mk-finance-value') || '0';
		cell.setAttribute('data-mk-finance-editing', '1');
		var input = document.createElement('input');
		input.type = 'text';
		input.inputMode = 'decimal';
		input.className = 'mk-contact-finance-order__money-input';
		input.value = String(Math.round(Number(current) || 0));
		input.setAttribute('data-mk-finance-edit-input', '1');
		input.setAttribute('aria-label', field === 'paid' ? 'Đã trả' : 'Chiết khấu thanh toán');
		cell.innerHTML = '';
		cell.appendChild(input);

		// Ô "Đã trả" → cho chọn hình thức thanh toán (Tiền mặt / Chuyển khoản).
		var methodSelect = null;
		if (field === 'paid') {
			methodSelect = document.createElement('select');
			methodSelect.className = 'mk-contact-finance-order__method-select';
			methodSelect.setAttribute('data-mk-finance-method', '1');
			methodSelect.setAttribute('aria-label', 'Hình thức thanh toán');
			methodSelect.innerHTML =
				'<option value="">Hình thức</option>' +
				'<option value="cash">Tiền mặt</option>' +
				'<option value="transfer">Chuyển khoản</option>';
			cell.appendChild(methodSelect);
		}

		input.focus();
		input.select();

		var saving = false;
		function cancel() {
			cell.removeAttribute('data-mk-finance-editing');
			loadSummary({ force: true });
		}
		function commit() {
			if (saving) return;
			var next = parseMoneyInput(input.value);
			if (!isFinite(next) || next < 0) {
				notifyError('Số tiền không hợp lệ.');
				cancel();
				return;
			}
			var prev = Number(current) || 0;
			if (Math.abs(next - prev) < 0.5) {
				cancel();
				return;
			}
			saving = true;
			cell.classList.add('is-saving');
			input.disabled = true;
			var payload = {
				module: 'Contacts',
				action: 'FinanceApi',
				record: recordId(),
				salesorder_id: orderId,
			};
			if (field === 'paid') {
				payload.mode = 'update_order_paid';
				payload.paid = next;
				payload.payment_method = methodSelect ? (methodSelect.value || '') : '';
			} else {
				payload.mode = 'update_order_discount';
				payload.payment_discount = next;
			}
			apiPost(payload, function (err, res) {
				saving = false;
				cell.classList.remove('is-saving');
				cell.removeAttribute('data-mk-finance-editing');
				if (err || !res || !res.success) {
					notifyError((err && err.message) || (err && err.error) || 'Không lưu được.');
					loadSummary({ force: true });
					return;
				}
				notifyOk(field === 'paid' ? 'Đã cập nhật số đã trả.' : 'Đã cập nhật chiết khấu thanh toán.');
				if (res.summary) {
					renderSummary(res.summary);
				} else {
					loadSummary({ force: true });
				}
				refreshLinkedCommerce();
			});
		}
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				commit();
			} else if (e.key === 'Escape') {
				e.preventDefault();
				cancel();
			}
		});
		input.addEventListener('blur', function () {
			setTimeout(function () {
				// Đang chọn hình thức thanh toán → chưa commit.
				if (methodSelect && document.activeElement === methodSelect) {
					return;
				}
				if (cell.getAttribute('data-mk-finance-editing') === '1') {
					commit();
				}
			}, 80);
		});
		if (methodSelect) {
			methodSelect.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					commit();
				} else if (e.key === 'Escape') {
					e.preventDefault();
					cancel();
				}
			});
			methodSelect.addEventListener('blur', function () {
				setTimeout(function () {
					if (document.activeElement === input) {
						return;
					}
					if (cell.getAttribute('data-mk-finance-editing') === '1') {
						commit();
					}
				}, 80);
			});
		}
	}

	function adjustmentsHtml(summary) {
		var list = (summary && summary.adjustments) || [];
		if (!list.length) {
			return '';
		}
		var rows = list
			.map(function (a) {
				var inc = Number(a.amount) >= 0;
				return (
					'<tr><td>' +
					esc(a.date || '—') +
					'</td><td class="mk-contact-finance-adjust__amount ' +
					(inc ? 'is-up' : 'is-down') +
					'">' +
					(inc ? '+' : '') +
					esc(a.amount_display) +
					'</td><td>' +
					esc(a.description || '—') +
					'</td></tr>'
				);
			})
			.join('');
		return (
			'<h3 class="mk-contact-finance-subtitle">Lịch sử điều chỉnh nợ</h3>' +
			'<div class="mk-contact-finance-table-wrap"><table class="mk-contact-finance-table">' +
			'<thead><tr><th>Ngày</th><th>Thay đổi</th><th>Mô tả</th></tr></thead><tbody>' +
			rows +
			'</tbody></table></div>'
		);
	}

	function renderSummary(summary) {
		var summaryHost = document.querySelector('[data-mk-finance-summary="1"]');
		if (summaryHost) {
			summaryHost.innerHTML = summaryHtml(summary);
		}
		var ordersHost = document.querySelector('[data-mk-finance-orders="1"]');
		if (ordersHost) {
			ordersHost.innerHTML = ordersHtml(summary);
		}
		var adjHost = document.querySelector('[data-mk-finance-adjustments="1"]');
		if (adjHost) {
			adjHost.innerHTML = adjustmentsHtml(summary);
		}
	}

	/** Cache summary để modal dùng lại mà không cần gọi API lần nữa. */
	var lastSummary = null;

	function loadSummary(options) {
		options = options || {};
		var id = recordId();
		if (!id) return Promise.resolve(lastSummary);
		var host = document.querySelector('[data-mk-finance-summary="1"]');
		if (!host) {
			return Promise.resolve(lastSummary);
		}
		if (!options.force && host.getAttribute('data-mk-finance-loaded') === '1') {
			// Đã tải rồi (không cần tải lại khi bấm nút trong cùng 1 lần mở tab).
			return Promise.resolve(lastSummary);
		}
		if (host.getAttribute('data-mk-finance-loading') === '1' && !options.force) {
			return Promise.resolve(lastSummary);
		}
		host.setAttribute('data-mk-finance-loading', '1');
		host.removeAttribute('data-mk-finance-loaded');
		host.innerHTML = '<p class="mk-contact-purchase__empty">Đang tải thông tin công nợ…</p>';
		return new Promise(function (resolve) {
			apiPost(
				{
					module: 'Contacts',
					action: 'FinanceApi',
					mode: 'summary',
					record: id,
				},
				function (err, res) {
					var host2 = document.querySelector('[data-mk-finance-summary="1"]');
					if (host2) host2.removeAttribute('data-mk-finance-loading');
					if (err) {
						if (host2) {
							host2.removeAttribute('data-mk-finance-loaded');
							host2.innerHTML =
								'<p class="mk-contact-purchase__empty">Không tải được công nợ. ' +
								'<button type="button" class="btn btn-link mk-contact-finance-retry" data-mk-finance-action="reload">Thử lại</button></p>';
						}
						notifyError((err && err.message) || 'Không tải được công nợ khách hàng.');
						resolve(null);
						return;
					}
					var summary = (res && res.summary) || null;
					lastSummary = summary;
					if (host2) host2.setAttribute('data-mk-finance-loaded', '1');
					renderSummary(summary);
					resolve(summary);
				}
			);
		});
	}

	/* ---------------------------------------------------------------
	 * Modal: chiết khấu thanh toán
	 * ------------------------------------------------------------- */
	function openModal(title, bodyHtml, onSubmit, options) {
		options = options || {};
		var root = document.createElement('div');
		root.className = 'mk-contact-finance-modal';
		root.innerHTML =
			'<div class="mk-contact-finance-modal__backdrop" data-mk-finance-close="1"></div>' +
			'<div class="mk-contact-finance-modal__card" role="dialog" aria-modal="true">' +
			'<h3 class="mk-contact-finance-modal__title">' +
			esc(title) +
			'</h3><div class="mk-contact-finance-modal__body">' +
			bodyHtml +
			'</div><div class="mk-contact-finance-modal__actions">' +
			'<button type="button" class="mk-contact-finance-modal__btn" data-mk-finance-close="1">' +
			esc(options.closeLabel || 'Huỷ') +
			'</button>' +
			(options.submitLabel === false
				? ''
				: '<button type="button" class="mk-contact-finance-modal__btn is-primary" data-mk-finance-submit="1">' +
				  esc(options.submitLabel || 'Lưu') +
				  '</button>') +
			'</div></div>';
		document.body.appendChild(root);

		function close() {
			if (root.parentNode) {
				root.parentNode.removeChild(root);
			}
		}
		root.mkClose = close;
		root.addEventListener('click', function (e) {
			var t = e.target;
			var closeBtn = t && t.closest ? t.closest('[data-mk-finance-close]') : null;
			if (closeBtn && root.contains(closeBtn)) {
				close();
				return;
			}
			var submitBtn = t && t.closest ? t.closest('[data-mk-finance-submit]') : null;
			if (submitBtn && root.contains(submitBtn)) {
				var ok = onSubmit ? onSubmit(root) : true;
				if (ok !== false) {
					close();
				}
			}
		});
		return root;
	}

	function openDiscountModal(summary) {
		var orders = ((summary && summary.orders) || []).filter(function (o) {
			return Number(o.remaining) > 0;
		});
		if (!orders.length) {
			notifyError('Không có đơn nào đang còn nợ để áp dụng chiết khấu thanh toán.');
			return;
		}
		var rows = orders
			.map(function (o) {
				return (
					'<tr><td><input type="checkbox" data-mk-disc-check="' +
					esc(o.id) +
					'" /></td>' +
					'<td><strong>' +
					esc(o.order_no || ('SO #' + o.id)) +
					'</strong><div class="mk-contact-finance-modal__sub">' +
					esc(o.subject || '') +
					'</div></td>' +
					'<td>' +
					esc(o.remaining_display) +
					'</td>' +
					'<td>' +
					esc(o.total_discount_display) +
					'</td>' +
					'<td><input type="number" min="0" step="1000" class="mk-contact-finance-modal__input" data-mk-disc-amount="' +
					esc(o.id) +
					'" placeholder="0" /></td></tr>'
				);
			})
			.join('');
		var body =
			'<p class="mk-contact-finance-modal__hint">Chọn đơn và nhập số tiền chiết khấu thanh toán. Số tiền này được <strong>cộng thêm</strong> vào chiết khấu tổng của đơn.</p>' +
			'<div class="mk-contact-finance-table-wrap"><table class="mk-contact-finance-table"><thead><tr>' +
			'<th></th><th>Đơn hàng</th><th>Còn nợ</th><th>Chiết khấu hiện tại</th><th>CK thanh toán thêm</th>' +
			'</tr></thead><tbody>' +
			rows +
			'</tbody></table></div>' +
			'<label class="mk-contact-finance-modal__label">Ghi chú</label>' +
			'<input type="text" class="mk-contact-finance-modal__input" data-mk-disc-note="1" placeholder="Ví dụ: Khách thân thiết — chiết khấu thêm" />';

		openModal(
			'Chiết khấu thanh toán',
			body,
			function (root) {
				var items = [];
				root.querySelectorAll('[data-mk-disc-check]').forEach(function (box) {
					if (!box.checked) return;
					var orderId = box.getAttribute('data-mk-disc-check');
					var input = root.querySelector('[data-mk-disc-amount="' + orderId + '"]');
					var amount = input
						? parseFloat(String(input.value).replace(/\./g, '').replace(',', '.'))
						: 0;
					if (!isFinite(amount) || amount <= 0) return;
					items.push({ order_id: parseInt(orderId, 10), amount: amount });
				});
				if (!items.length) {
					notifyError('Chọn ít nhất 1 đơn và nhập số tiền chiết khấu.');
					return false;
				}
				var noteInput = root.querySelector('[data-mk-disc-note="1"]');
				setBusy(root, true);
				apiPost(
					{
						module: 'Contacts',
						action: 'FinanceApi',
						mode: 'apply_discount',
						record: recordId(),
						items: items
							.map(function (it) {
								return parseInt(it.order_id, 10) + ':' + it.amount;
							})
							.join('|'),
						note: noteInput ? noteInput.value : '',
					},
					function (err, res) {
						setBusy(root, false);
						if (err) {
							notifyError((err && err.message) || 'Không cộng được chiết khấu.');
							return;
						}
						notifyOk('Đã cộng chiết khấu thanh toán cho ' + items.length + ' đơn.');
						lastSummary = (res && res.summary) || null;
						renderSummary(lastSummary);
						refreshLinkedCommerce();
						if (root.mkClose) root.mkClose();
					}
				);
				// Giữ modal mở cho tới khi có kết quả từ server.
				return false;
			}
		);
	}

	/* ---------------------------------------------------------------
	 * Modal: điều chỉnh nợ
	 * ------------------------------------------------------------- */
	function openAdjustModal(summary) {
		var current = summary ? summary.receivable_display : '0';
		var body =
			'<p class="mk-contact-finance-modal__hint">Nợ cần thu hiện tại: <strong>' +
			esc(current) +
			'</strong>. Nhập số tiền điều chỉnh (âm = giảm nợ, dương = tăng nợ).</p>' +
			'<label class="mk-contact-finance-modal__label" for="mk-finance-adjust-amount">Số tiền điều chỉnh</label>' +
			'<input type="number" id="mk-finance-adjust-amount" class="mk-contact-finance-modal__input" data-mk-adj-amount="1" placeholder="-100000" />' +
			'<label class="mk-contact-finance-modal__label" for="mk-finance-adjust-date">Ngày</label>' +
			'<input type="date" id="mk-finance-adjust-date" class="mk-contact-finance-modal__input" data-mk-adj-date="1" />' +
			'<label class="mk-contact-finance-modal__label" for="mk-finance-adjust-desc">Mô tả</label>' +
			'<textarea id="mk-finance-adjust-desc" class="mk-contact-finance-modal__input" data-mk-adj-desc="1" rows="3" placeholder="Ví dụ: Hoàn 1 phần nợ do đổi hàng"></textarea>';
		openModal(
			'Điều chỉnh nợ',
			body,
			function (root) {
				var amountInput = root.querySelector('[data-mk-adj-amount="1"]');
				var amount = amountInput
					? parseFloat(String(amountInput.value).replace(/\./g, '').replace(',', '.'))
					: 0;
				if (!isFinite(amount) || Math.abs(amount) < 0.5) {
					notifyError('Nhập số tiền điều chỉnh hợp lệ.');
					return false;
				}
				var dateInput = root.querySelector('[data-mk-adj-date="1"]');
				var descInput = root.querySelector('[data-mk-adj-desc="1"]');
				setBusy(root, true);
				apiPost(
					{
						module: 'Contacts',
						action: 'FinanceApi',
						mode: 'adjust_debt',
						record: recordId(),
						amount: amount,
						date: dateInput ? dateInput.value : '',
						description: descInput ? descInput.value : '',
					},
					function (err, res) {
						setBusy(root, false);
						if (err) {
							notifyError((err && err.message) || 'Không điều chỉnh được nợ.');
							return;
						}
						notifyOk('Đã điều chỉnh nợ khách hàng.');
						lastSummary = (res && res.summary) || null;
						renderSummary(lastSummary);
						refreshLinkedCommerce();
						if (root.mkClose) root.mkClose();
					}
				);
				return false;
			}
		);
	}

	/** Khoá nút Lưu trong lúc đang chờ server trả kết quả. */
	function setBusy(root, busy) {
		if (!root) return;
		var btn = root.querySelector('[data-mk-finance-submit]');
		if (!btn) return;
		if (busy) {
			btn.setAttribute('disabled', 'disabled');
			btn.setAttribute('data-mk-busy-label', btn.textContent);
			btn.textContent = 'Đang lưu…';
		} else {
			btn.removeAttribute('disabled');
			var old = btn.getAttribute('data-mk-busy-label');
			if (old) btn.textContent = old;
		}
	}

	/**
	 * Đảm bảo luôn có toolbar + nút Chiết khấu thanh toán trong card Tài chính.
	 * (Phòng trường hợp template cũ / cache chưa có nút.)
	 */
	function ensureFinanceToolbar() {
		var section = byId('mk-contact-section-finance');
		if (!section) return;
		var toolbar = section.querySelector('[data-mk-finance-toolbar="1"]');
		if (!toolbar) {
			toolbar = document.createElement('div');
			toolbar.className = 'mk-contact-finance-toolbar';
			toolbar.setAttribute('data-mk-finance-toolbar', '1');
			var summary = section.querySelector('[data-mk-finance-summary="1"]');
			if (summary && summary.parentNode === section) {
				section.insertBefore(toolbar, summary);
			} else {
				var head = section.querySelector('.mk-contact-detail-card__head');
				if (head && head.nextSibling) {
					section.insertBefore(toolbar, head.nextSibling);
				} else {
					section.appendChild(toolbar);
				}
			}
		}
		if (!toolbar.querySelector('[data-mk-finance-action="discount"]')) {
			var discountBtn = document.createElement('button');
			discountBtn.type = 'button';
			discountBtn.id = 'mk-contact-finance-btn-discount';
			discountBtn.className = 'btn mk-contact-finance-toolbar__btn mk-contact-finance-toolbar__btn--primary';
			discountBtn.setAttribute('data-mk-finance-action', 'discount');
			discountBtn.textContent = 'Chiết khấu thanh toán';
			toolbar.insertBefore(discountBtn, toolbar.firstChild);
		}
		if (!toolbar.querySelector('[data-mk-finance-action="adjust"]')) {
			var adjustBtn = document.createElement('button');
			adjustBtn.type = 'button';
			adjustBtn.id = 'mk-contact-finance-btn-adjust';
			adjustBtn.className = 'btn mk-contact-finance-toolbar__btn mk-contact-finance-toolbar__btn--ghost';
			adjustBtn.setAttribute('data-mk-finance-action', 'adjust');
			adjustBtn.textContent = 'Điều chỉnh nợ';
			toolbar.appendChild(adjustBtn);
		}
		// Ẩn bản nút cũ trong header (nếu còn) để tránh trùng.
		section.querySelectorAll('.mk-contact-detail-card__actions [data-mk-finance-action]').forEach(function (btn) {
			btn.style.display = 'none';
		});
	}

	/* ---------------------------------------------------------------
	 * Bind
	 * ------------------------------------------------------------- */
	function bindActions() {
		ensureFinanceToolbar();
		if (document.documentElement.getAttribute('data-mk-finance-bound') === '1') {
			return;
		}
		document.documentElement.setAttribute('data-mk-finance-bound', '1');
		document.addEventListener('click', function (e) {
			var openBtn = e.target && e.target.closest ? e.target.closest('[data-mk-finance-open-order]') : null;
			if (openBtn) {
				e.preventDefault();
				openOrderPopup(openBtn.getAttribute('data-mk-finance-open-order'));
				return;
			}
			/* Nút "Xem" ở cột Lịch sử → mở popup lịch sử đã trả của đơn đó. */
			var payHistBtn =
				e.target && e.target.closest ? e.target.closest('[data-mk-finance-payhist]') : null;
			if (payHistBtn) {
				e.preventDefault();
				e.stopPropagation();
				openPaymentHistory(payHistBtn.getAttribute('data-mk-finance-payhist'));
				return;
			}
			var editStart =
				e.target && e.target.closest
					? e.target.closest('[data-mk-finance-edit-start], [data-mk-finance-edit].is-editable')
					: null;
			if (editStart) {
				var cell = editStart.closest
					? editStart.closest('[data-mk-finance-edit]')
					: null;
				if (!cell && editStart.getAttribute && editStart.getAttribute('data-mk-finance-edit')) {
					cell = editStart;
				}
				if (cell) {
					e.preventDefault();
					e.stopPropagation();
					startInlineEdit(cell);
					return;
				}
			}
			var actionBtn = e.target && e.target.closest ? e.target.closest('[data-mk-finance-action]') : null;
			if (!actionBtn) return;
			e.preventDefault();
			var action = actionBtn.getAttribute('data-mk-finance-action');
			if (action === 'reload') {
				loadSummary({ force: true });
				return;
			}
			// Luôn nạp lại dữ liệu mới nhất trước khi mở modal.
			loadSummary({ force: true }).then(function (summary) {
				var data = summary || lastSummary;
				if (action === 'discount') {
					openDiscountModal(data);
				} else if (action === 'adjust') {
					openAdjustModal(data);
				}
			});
		});
		// Khi user chuyển sang tab Tài chính → đảm bảo đã nạp (hoặc nạp lại nếu lần trước lỗi).
		document.addEventListener('click', function (e) {
			var laneBtn = e.target && e.target.closest ? e.target.closest('[data-mk-contact-lane]') : null;
			if (!laneBtn) return;
			if (laneBtn.getAttribute('data-mk-contact-lane') !== 'finance') return;
			window.setTimeout(function () {
				ensureFinanceToolbar();
				var host = document.querySelector('[data-mk-finance-summary="1"]');
				if (!host) return;
				if (host.getAttribute('data-mk-finance-loaded') !== '1') {
					loadSummary({ force: true });
				}
			}, 40);
		});
	}

	function boot() {
		var body = document.body;
		if (!body || body.getAttribute('data-module') !== 'Contacts' || body.getAttribute('data-view') !== 'Detail') {
			return;
		}
		ensureFinanceToolbar();
		bindActions();
		loadSummary();
		window.mkContactRefreshFinance = loadSummary;
		if (typeof app !== 'undefined' && app.event && app.event.on) {
			app.event.on('post.summaryview.load', function () {
				ensureFinanceToolbar();
				bindActions();
				loadSummary();
			});
			app.event.on('post.detailedview.load', function () {
				ensureFinanceToolbar();
				bindActions();
				loadSummary();
			});
		}
		watchSummaryHost();
	}

	/**
	 * Tab "Summary" của trang chi tiết được nạp bằng PJAX nên vùng tài chính
	 * có thể xuất hiện sau khi script chạy. Dùng MutationObserver để phát hiện
	 * và tự tải dữ liệu khi vùng tài chính được render.
	 */
	function watchSummaryHost() {
		if (typeof MutationObserver === 'undefined') return;
		if (document.documentElement.getAttribute('data-mk-finance-watch') === '1') {
			return;
		}
		document.documentElement.setAttribute('data-mk-finance-watch', '1');
		var timer = null;
		var observer = new MutationObserver(function () {
			var host = document.querySelector('[data-mk-finance-summary="1"]');
			if (!host) return;
			// Vùng tài chính đã được render (mới) → nạp dữ liệu.
			if (timer) window.clearTimeout(timer);
			timer = window.setTimeout(function () {
				timer = null;
				ensureFinanceToolbar();
				loadSummary();
			}, 80);
		});
		observer.observe(document.body, { childList: true, subtree: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})(jQuery);
