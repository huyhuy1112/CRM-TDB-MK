/**
 * Mua hàng + Nhà cung cấp — form MH + list filter/expand.
 */
(function () {
	'use strict';

	function esc(s) {
		return String(s == null ? '' : s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function money(n) {
		return Math.round(Number(n) || 0).toLocaleString('vi-VN');
	}

	function unwrap(res) {
		if (!res || typeof res !== 'object') return res || {};
		if (res.result && typeof res.result === 'object') {
			return Object.assign({ success: true }, res.result);
		}
		return res;
	}

	function apiPost(data) {
		var req = Object.assign({ module: 'Warehouse', action: 'WhMgmtApi' }, data || {});
		return new Promise(function (resolve, reject) {
			if (typeof app === 'undefined' || !app.request || !app.request.post) {
				reject('Thiếu app.request');
				return;
			}
			app.request.post({ data: req }).then(function (err, res) {
				if (err) {
					var em = err && typeof err === 'object' ? (err.message || err.statusText) : err;
					reject(String(em || 'Lỗi mạng'));
					return;
				}
				var body = unwrap(res);
				if (body && (body.success === false || body.error)) {
					var msg = body.error || body.message || 'Lỗi API';
					if (msg && typeof msg === 'object') msg = msg.message || JSON.stringify(msg);
					reject(String(msg));
					return;
				}
				resolve(body || {});
			});
		});
	}

	function statusLabel(st) {
		var s = String(st || '').toLowerCase();
		if (s === 'chua_thuc_hien' || s === 'draft' || s === 'pending') return 'Chưa thực hiện';
		if (s === 'dang_thuc_hien' || s === 'in_progress' || s === 'progress') return 'Đang thực hiện';
		if (s === 'hoan_thanh' || s === 'done' || s === 'completed') return 'Hoàn thành';
		if (s === 'huy_bo' || s === 'cancelled' || s === 'canceled') return 'Hủy bỏ';
		if (s === 'pending_qc') return 'Chờ QC';
		if (s === 'stored') return 'Đã nhập kho';
		return st || '—';
	}

	function purchaseStatusOf(r) {
		if (!r) return 'chua_thuc_hien';
		if (r.purchaseStatus) return String(r.purchaseStatus).toLowerCase();
		return String(r.status || 'chua_thuc_hien').toLowerCase();
	}

	function paintMisaChip(chip, misa) {
		if (!chip) return;
		misa = misa || {};
		chip.hidden = !misa.label;
		var chipText = 'MISA: ' + (misa.label || '');
		if (misa.refno) chipText += ' · ' + misa.refno;
		if (misa.note) chipText += ' · ' + misa.note;
		chip.textContent = chipText;
		chip.className = 'mk-purchase-misa' + (misa.state ? (' is-' + misa.state) : '');
	}

	function openPurchaseDialog(opts) {
		opts = opts || {};
		return new Promise(function (resolve) {
			var old = document.getElementById('mkPurchaseMisaDialog');
			if (old && old.parentNode) old.parentNode.removeChild(old);
			var root = document.createElement('div');
			root.id = 'mkPurchaseMisaDialog';
			root.className = 'mk-purchase-dialog' + (opts.tone ? (' is-' + opts.tone) : '');
			root.innerHTML =
				'<div class="mk-purchase-dialog__card" role="dialog" aria-modal="true">' +
				'<h3></h3><p class="mk-purchase-dialog__text"></p>' +
				(opts.hint ? '<p class="mk-purchase-dialog__hint"></p>' : '') +
				'<div class="mk-purchase-dialog__actions">' +
				(opts.cancelLabel ? '<button type="button" class="mk-purchase-dialog__cancel"></button>' : '') +
				'<button type="button" class="mk-purchase-dialog__ok"></button>' +
				'</div></div>';
			root.querySelector('h3').textContent = opts.title || '';
			root.querySelector('.mk-purchase-dialog__text').textContent = opts.text || '';
			if (opts.hint) root.querySelector('.mk-purchase-dialog__hint').textContent = opts.hint;
			var okBtn = root.querySelector('.mk-purchase-dialog__ok');
			okBtn.textContent = opts.okLabel || 'Đóng';
			var cancelBtn = root.querySelector('.mk-purchase-dialog__cancel');
			if (cancelBtn) cancelBtn.textContent = opts.cancelLabel;
			function close(ok) {
				document.removeEventListener('keydown', onKey);
				if (root.parentNode) root.parentNode.removeChild(root);
				resolve(!!ok);
			}
			function onKey(e) {
				if (e.key === 'Escape') close(false);
			}
			root.addEventListener('click', function (e) {
				if (e.target === root) close(false);
			});
			if (cancelBtn) cancelBtn.addEventListener('click', function () { close(false); });
			okBtn.addEventListener('click', function () { close(true); });
			document.addEventListener('keydown', onKey);
			document.body.appendChild(root);
			okBtn.focus();
		});
	}

	function showToast(el, text, isErr) {
		if (!el) return;
		if (!text) { el.hidden = true; el.textContent = ''; return; }
		el.hidden = false;
		el.textContent = text;
		el.className = 'mk-purchase-toast ' + (isErr ? 'is-error' : 'is-ok');
		clearTimeout(el._t);
		el._t = setTimeout(function () { el.hidden = true; }, 4500);
	}

	function detailUrl(code, wh) {
		return 'index.php?module=Warehouse&view=PurchaseDetail&app=INVENTORY&code=' +
			encodeURIComponent(code || '') + '&whId=' + encodeURIComponent(wh || '');
	}

	/** Render chi tiết phiếu vào một bộ DOM (trang full hoặc panel phải). */
	function paintPurchaseReceipt(ids, r, opts) {
		opts = opts || {};
		var code = r.code || opts.code || '—';
		var created = r.createdAt ? new Date(r.createdAt).toLocaleString('vi-VN') : '—';
		var ps = purchaseStatusOf(r);
		if (ids.code) ids.code.textContent = code;
		if (ids.status) {
			ids.status.textContent = statusLabel(ps);
			ids.status.className = 'mk-purchase-badge mk-purchase-badge--' + String(ps || '');
		}
		if (ids.meta) {
			ids.meta.textContent =
				created + (r.vendorCode ? ' · ' + r.vendorCode : '') + (r.supplier ? ' · ' + r.supplier : '');
		}
		if (ids.wh) {
			ids.wh.innerHTML = 'Kho: <strong>' + esc(r.warehouse || '—') + '</strong>';
		}
		if (ids.info) {
			ids.info.innerHTML =
				'<div><span>Người tạo</span><strong>' + esc(r.createdBy || '—') + '</strong></div>' +
				'<div><span>Ngày ĐH</span><strong>' + esc(r.orderDate || created) + '</strong></div>' +
				'<div><span>Nhà cung cấp</span><strong>' + esc(r.supplier || '—') + '</strong></div>' +
				'<div><span>MST</span><strong>' + esc(r.vendorTax || '—') + '</strong></div>' +
				'<div><span>Địa chỉ</span><strong>' + esc(r.vendorAddress || '—') + '</strong></div>' +
				'<div><span>Mã MH</span><strong>' + esc(code) + '</strong></div>';
		}
		var lines = r.lines || [];
		if (ids.lines) {
			if (!lines.length) {
				ids.lines.innerHTML = '<tr><td colspan="6">Không có dòng hàng.</td></tr>';
			} else {
				ids.lines.innerHTML = lines.map(function (ln) {
					var amt = (Number(ln.qty) || 0) * (Number(ln.unit_price) || 0);
					var vat = Number(ln.vatRate) || 0;
					return '<tr><td>' + esc(ln.sku || '—') + '</td><td>' + esc(ln.name || '—') + '</td>' +
						'<td class="is-num">' + esc(ln.qty) + '</td><td class="is-num">' + money(ln.unit_price || 0) + '</td>' +
						'<td class="is-num">' + esc(vat) + '%</td>' +
						'<td class="is-num">' + money(amt) + '</td></tr>';
				}).join('');
			}
		}
		if (ids.note) {
			ids.note.textContent =
				(r.description || r.paymentNote || r.note)
					? ('Ghi chú: ' + (r.description || r.paymentNote || r.note))
					: 'Không có ghi chú';
		}
		if (ids.totals) {
			ids.totals.innerHTML =
				'<div class="row"><span>Số lượng mặt hàng</span><strong>' + esc(r.lineCount || 0) + '</strong></div>' +
				'<div class="row"><span>Tổng tiền hàng</span><strong>' + money(r.amount || 0) + '</strong></div>' +
				'<div class="row"><span>Thuế GTGT</span><strong>' + money(r.vatAmount || 0) + '</strong></div>' +
				'<div class="row"><span>Giảm giá</span><strong>' + money(r.discount || 0) + '</strong></div>' +
				'<div class="row total"><span>Tổng thanh toán</span><strong>' + money(r.dueAmount || Math.max(0, (r.amount || 0) + (r.vatAmount || 0) - (r.discount || 0))) + '</strong></div>';
		}
		if (ids.actions) {
			ids.actions.innerHTML = '';
			if (!opts.hideMisa) {
			var misa = r.misa || {};
			var chip = document.createElement('div');
			paintMisaChip(chip, misa);
			ids.actions.appendChild(chip);
			var misaBtn = document.createElement('button');
			misaBtn.type = 'button';
			misaBtn.className = 'mk-kiot-btn mk-kiot-btn--ghost';
			misaBtn.textContent = 'Chuyển qua MISA';
			misaBtn.addEventListener('click', function () {
				if (misa.state === 'published' || misa.refno) {
					openPurchaseDialog({
						title: 'Đơn mua hàng',
						text: misa.refno
							? ('Phiếu đã vào Đơn mua hàng. ' + misa.refno)
							: 'Phiếu này đã vào Đơn mua hàng trên MISA.',
						okLabel: 'Đóng',
						tone: 'ok'
					});
					return;
				}
				openPurchaseDialog({
					title: 'Chuyển qua MISA',
					text: 'Gửi phiếu này sang MISA thành Đơn mua hàng?',
					hint: 'Phiếu sẽ vào AMIS → Mua hàng → Đơn mua hàng.',
					cancelLabel: 'Huỷ',
					okLabel: 'Gửi'
				}).then(function (ok) {
					if (!ok) return;
					misaBtn.disabled = true;
					apiPost({ mode: 'transfer_purchase_misa', code: r.code, whId: r.warehouse || '' }).then(function (res) {
						misaBtn.disabled = false;
						var message = (res && res.message) || 'Đã gửi phiếu sang MISA thành Đơn mua hàng. Trạng thái CRM: Chờ kế toán.';
						misa = {
							label: (res && res.misa_status) || 'Chờ kế toán',
							refno: (res && res.misa_refno) || '',
							state: (res && res.misa_state) || 'pending',
							note: ''
						};
						r.misa = misa;
						paintMisaChip(chip, misa);
						openPurchaseDialog({
							title: 'Đã gửi Đơn mua hàng',
							text: message,
							okLabel: 'Đóng',
							tone: 'ok'
						});
					}).catch(function (err) {
						misaBtn.disabled = false;
						var message = String(err || 'Không gửi được phiếu sang MISA.');
						misa = {
							label: 'Chưa gửi được',
							refno: '',
							state: 'rejected',
							note: message
						};
						r.misa = misa;
						paintMisaChip(chip, misa);
						openPurchaseDialog({
							title: 'Chưa gửi được Đơn mua hàng',
							text: message,
							okLabel: 'Đóng',
							tone: 'error'
						});
					});
				});
			});
			ids.actions.appendChild(misaBtn);
			} else {
				var hint = document.createElement('p');
				hint.className = 'mk-mh-misa-hint';
				hint.textContent = 'Chuyển MISA thực hiện trên phiếu nhập kho (gắn mã MH).';
				ids.actions.appendChild(hint);
			}
			if (opts.showBackLink) {
				var back = document.createElement('a');
				back.className = 'mk-kiot-btn mk-kiot-btn--ghost';
				back.href = 'index.php?module=Warehouse&view=PurchaseHistory&app=INVENTORY';
				back.textContent = 'Danh sách mua hàng';
				ids.actions.appendChild(back);
			}
		}
	}

	/* ---------- Create / Edit phiếu mua hàng ---------- */
	function initCreate() {
		var root = document.getElementById('mkPurchaseCreateRoot');
		if (!root) return;

		var lines = [];
		var catalog = Array.isArray(window.MK_WH_PRODUCT_CATALOG) ? window.MK_WH_PRODUCT_CATALOG : [];
		var whSelect = document.getElementById('mkPurchaseWh');
		var vendorQ = document.getElementById('mkPurchaseVendorQ');
		var vendorCodeEl = document.getElementById('mkPurchaseVendorCode');
		var vendorId = document.getElementById('mkPurchaseVendorId');
		var supplier = document.getElementById('mkPurchaseSupplier');
		var vendorSuggest = document.getElementById('mkPurchaseVendorSuggest');
		var vendorSuggestCode = document.getElementById('mkPurchaseVendorSuggestCode');
		var productQ = document.getElementById('mkPurchaseProductQ');
		var productSuggest = document.getElementById('mkPurchaseProductSuggest');
		var body = document.getElementById('mkPurchaseLinesBody');
		var msg = document.getElementById('mkPurchaseMsg');
		var lineCountEl = document.getElementById('mkPurchaseLineCount');
		var vendorTimer = null;
		var canWrite = String(root.getAttribute('data-can-write') || '0') === '1';
		var editCode = '';
		try {
			var params = new URLSearchParams(window.location.search || '');
			editCode = String(params.get('code') || params.get('mh') || '').trim();
		} catch (eUrl) {
			editCode = '';
		}
		var orderDateEl = document.getElementById('mkPurchaseOrderDate');
		if (orderDateEl && !orderDateEl.value) {
			var d = new Date();
			var mm = String(d.getMonth() + 1);
			var dd = String(d.getDate());
			if (mm.length < 2) mm = '0' + mm;
			if (dd.length < 2) dd = '0' + dd;
			orderDateEl.value = d.getFullYear() + '-' + mm + '-' + dd;
		}
		if (editCode) {
			var crumb = root.querySelector('.mk-mh-toolbar__crumb');
			var title = root.querySelector('.mk-mh-toolbar__title');
			if (crumb) crumb.textContent = 'Mua hàng · Chỉnh sửa';
			if (title) title.textContent = 'Sửa phiếu ' + editCode;
			['mkPurchaseCompleteBtn', 'mkPurchaseCompleteBtnFoot'].forEach(function (id) {
				var btn = document.getElementById(id);
				if (btn) {
					var label = btn.querySelector('span') || btn;
					if (btn.childNodes.length) {
						btn.innerHTML = btn.innerHTML.replace(/Cất|Lưu phiếu|Hoàn thành/g, 'Lưu thay đổi');
					}
				}
			});
		}

		function setMsg(text, isErr) { showToast(msg, text, !!isErr); }

		function emptyLinesHtml() {
			return '<tr class="mk-purchase-empty-row"><td colspan="10"><div class="mk-purchase-empty">' +
				'<div class="mk-purchase-empty__icon" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></div>' +
				'<p class="mk-purchase-empty__title">Chưa có dòng hàng</p>' +
				'<p class="mk-purchase-empty__sub">Gõ mã hoặc tên sản phẩm rồi chọn để thêm.</p></div></td></tr>';
		}

		function loadWarehouses() {
			var list = ((window.MK_WH_DB_STATE || {}).warehouses) || [];
			whSelect.innerHTML = '';
			list.filter(function (w) { return String(w.status || 'active') !== 'archived'; }).forEach(function (w) {
				var opt = document.createElement('option');
				opt.value = w.id || w.code;
				opt.textContent = (w.code || w.id) + ' — ' + (w.name || '');
				whSelect.appendChild(opt);
			});
			if (!whSelect.options.length) {
				var empty = document.createElement('option');
				empty.value = '';
				empty.textContent = 'Chưa có kho — tạo kho trước';
				whSelect.appendChild(empty);
			}
		}

		function looksLikeMst(val) {
			return /^[\d\-]{8,20}$/.test(String(val || '').trim());
		}

		function applyVendor(v) {
			if (!v) return;
			vendorId.value = v.id || '';
			supplier.value = v.name || '';
			vendorQ.value = v.name || '';
			if (vendorCodeEl) vendorCodeEl.value = v.code || '';
			var taxEl = document.getElementById('mkPurchaseVendorTax');
			var addrEl = document.getElementById('mkPurchaseVendorAddress');
			var contactEl = document.getElementById('mkPurchaseContact');
			var tax = String(v.tax || '').trim();
			var phone = String(v.phone || '').trim();
			// Import cũ có thể ghi MST vào phone thay vì description.
			if (!tax && looksLikeMst(phone)) tax = phone;
			if (taxEl) taxEl.value = tax;
			if (addrEl) addrEl.value = v.address || '';
			// Không đổ MST/mã số vào ô Người liên hệ.
			if (contactEl && !contactEl.value && phone && !looksLikeMst(phone) && phone !== tax) {
				contactEl.value = phone;
			}
		}

		function lineAmount(ln) {
			if (ln && ln.amountManual && ln.amount != null && ln.amount !== '') {
				return Number(ln.amount) || 0;
			}
			return (Number(ln.qty) || 0) * (Number(ln.price) || 0);
		}

		function lineVat(ln) {
			var amt = lineAmount(ln);
			if (ln && ln.vatManual && ln.vatAmount != null && ln.vatAmount !== '') {
				return Number(ln.vatAmount) || 0;
			}
			return amt * (Number(ln.vatRate) || 0) / 100;
		}

		function renderLines() {
			if (lineCountEl) lineCountEl.textContent = lines.length + ' mặt hàng';
			if (!lines.length) { body.innerHTML = emptyLinesHtml(); updateTotals(); return; }
			body.innerHTML = lines.map(function (ln, idx) {
				var amount = lineAmount(ln);
				var vat = lineVat(ln);
				return '<tr data-idx="' + idx + '">' +
					'<td>' + (idx + 1) + '</td>' +
					'<td class="mk-purchase-col-sku"><span class="mk-purchase-code">' + esc(ln.sku || '—') + '</span></td>' +
					'<td class="mk-purchase-col-name">' + esc(ln.name) + '</td>' +
					'<td><input class="mk-purchase-cell" data-f="unit" value="' + esc(ln.unit || '') + '" placeholder="ĐVT" /></td>' +
					'<td class="is-num"><input class="mk-purchase-cell mk-purchase-cell--num" data-f="qty" type="number" min="0" step="1" value="' + esc(ln.qty) + '" /></td>' +
					'<td class="is-num"><input class="mk-purchase-cell mk-purchase-cell--num" data-f="price" type="number" min="0" step="1000" value="' + esc(ln.price) + '" /></td>' +
					'<td class="is-num"><input class="mk-purchase-cell mk-purchase-cell--num mk-purchase-line-amount" data-f="amount" type="number" min="0" step="1" value="' + esc(Math.round(amount)) + '" title="Có thể chỉnh tay sau khi nhập đơn giá" /></td>' +
					'<td class="is-num"><input class="mk-purchase-cell mk-purchase-cell--num" data-f="vatRate" type="number" min="0" max="100" step="1" value="' + esc(ln.vatRate || 0) + '" /></td>' +
					'<td class="is-num"><input class="mk-purchase-cell mk-purchase-cell--num mk-purchase-line-vat" data-f="vatAmount" type="number" min="0" step="1" value="' + esc(Math.round(vat)) + '" title="Có thể chỉnh tay tiền VAT" /></td>' +
					'<td class="is-action"><button type="button" class="mk-purchase-remove" data-idx="' + idx + '">×</button></td></tr>';
			}).join('');
			updateTotals();
		}

		function updateTotals() {
			var sub = 0;
			var vatSum = 0;
			lines.forEach(function (ln) {
				sub += lineAmount(ln);
				vatSum += lineVat(ln);
			});
			var disc = Number(document.getElementById('mkPurchaseDiscount').value) || 0;
			var due = Math.max(0, sub + vatSum - disc);
			document.getElementById('mkPurchaseSubtotal').textContent = money(sub);
			document.getElementById('mkPurchaseDiscountLbl').textContent = money(disc);
			var vatEl = document.getElementById('mkPurchaseVatTotal');
			if (vatEl) vatEl.textContent = money(vatSum);
			document.getElementById('mkPurchaseDue').textContent = money(due);
			var grand = document.getElementById('mkPurchaseGrandTotal');
			if (grand) grand.textContent = money(due);
		}

		body.addEventListener('input', function (e) {
			var t = e.target;
			if (!t.classList.contains('mk-purchase-cell')) return;
			var tr = t.closest('tr');
			var idx = tr ? Number(tr.getAttribute('data-idx')) : -1;
			if (idx < 0 || !lines[idx]) return;
			var f = t.getAttribute('data-f');
			var ln = lines[idx];
			if (f === 'unit') ln.unit = t.value;
			if (f === 'qty') {
				ln.qty = Number(t.value) || 0;
				ln.amountManual = false;
				ln.vatManual = false;
			}
			if (f === 'price') {
				ln.price = Number(t.value) || 0;
				ln.amountManual = false;
				ln.vatManual = false;
			}
			if (f === 'vatRate') {
				ln.vatRate = Number(t.value) || 0;
				ln.vatManual = false;
			}
			if (f === 'amount') {
				ln.amount = Number(t.value) || 0;
				ln.amountManual = true;
				var q = Number(ln.qty) || 0;
				if (q > 0) ln.price = Math.round((ln.amount / q) * 100) / 100;
				var priceEl = tr.querySelector('[data-f="price"]');
				if (priceEl) priceEl.value = ln.price;
				ln.vatManual = false;
			}
			if (f === 'vatAmount') {
				ln.vatAmount = Number(t.value) || 0;
				ln.vatManual = true;
				var base = lineAmount(ln);
				if (base > 0) {
					ln.vatRate = Math.round((ln.vatAmount / base) * 10000) / 100;
					var rateEl = tr.querySelector('[data-f="vatRate"]');
					if (rateEl) rateEl.value = ln.vatRate;
				}
			}
			if (f === 'qty' || f === 'price' || f === 'vatRate' || f === 'amount') {
				var amount = lineAmount(ln);
				var vat = lineVat(ln);
				ln.amount = amount;
				ln.vatAmount = vat;
				var amtInp = tr.querySelector('[data-f="amount"]');
				var vatInp = tr.querySelector('[data-f="vatAmount"]');
				if (amtInp && f !== 'amount') amtInp.value = Math.round(amount);
				if (vatInp && f !== 'vatAmount') vatInp.value = Math.round(vat);
			}
			updateTotals();
		});
		body.addEventListener('click', function (e) {
			var btn = e.target.closest('.mk-purchase-remove');
			if (!btn) return;
			lines.splice(Number(btn.getAttribute('data-idx')), 1);
			renderLines();
		});
		document.getElementById('mkPurchaseDiscount').addEventListener('input', updateTotals);

		function renderVendorSuggest(target, vendors) {
			if (!target) return;
			if (!vendors.length) { target.hidden = true; return; }
			target.innerHTML = vendors.map(function (v) {
				return '<button type="button" class="mk-purchase-suggest__item" data-id="' + esc(v.id) + '"' +
					' data-name="' + esc(v.name) + '" data-code="' + esc(v.code || '') + '"' +
					' data-tax="' + esc(v.tax || '') + '" data-address="' + esc(v.address || '') + '"' +
					' data-phone="' + esc(v.phone || '') + '">' +
					'<strong>' + esc(v.name) + '</strong><span>' + esc(v.code || '') + (v.tax ? ' · MST ' + esc(v.tax) : '') + '</span></button>';
			}).join('');
			target.hidden = false;
		}

		function searchVendors(q, target) {
			apiPost({ mode: 'search_vendors', q: q }).then(function (res) {
				renderVendorSuggest(target, (res && res.vendors) || []);
			}).catch(function () { if (target) target.hidden = true; });
		}

		function onVendorPick(btn) {
			applyVendor({
				id: btn.getAttribute('data-id'),
				name: btn.getAttribute('data-name'),
				code: btn.getAttribute('data-code'),
				tax: btn.getAttribute('data-tax'),
				address: btn.getAttribute('data-address'),
				phone: btn.getAttribute('data-phone'),
			});
			if (vendorSuggest) vendorSuggest.hidden = true;
			if (vendorSuggestCode) vendorSuggestCode.hidden = true;
		}

		vendorQ.addEventListener('input', function () {
			vendorId.value = '';
			clearTimeout(vendorTimer);
			var q = vendorQ.value.trim();
			if (q.length < 1) { vendorSuggest.hidden = true; return; }
			vendorTimer = setTimeout(function () { searchVendors(q, vendorSuggest); }, 250);
		});
		if (vendorCodeEl) {
			vendorCodeEl.addEventListener('input', function () {
				vendorId.value = '';
				clearTimeout(vendorTimer);
				var q = vendorCodeEl.value.trim();
				if (q.length < 1) { vendorSuggestCode.hidden = true; return; }
				vendorTimer = setTimeout(function () { searchVendors(q, vendorSuggestCode); }, 250);
			});
		}
		vendorSuggest.addEventListener('click', function (e) {
			var btn = e.target.closest('.mk-purchase-suggest__item');
			if (btn) onVendorPick(btn);
		});
		if (vendorSuggestCode) {
			vendorSuggestCode.addEventListener('click', function (e) {
				var btn = e.target.closest('.mk-purchase-suggest__item');
				if (btn) onVendorPick(btn);
			});
		}

		function showProductSuggest(q) {
			q = String(q || '').toLowerCase().trim();
			var hits = catalog.filter(function (p) {
				var name = String(p.name || '').toLowerCase();
				var sku = String(p.sku || '').toLowerCase();
				return !q || name.indexOf(q) >= 0 || sku.indexOf(q) >= 0;
			}).slice(0, 12);
			if (!hits.length) { productSuggest.hidden = true; return; }
			productSuggest.innerHTML = hits.map(function (p) {
				return '<button type="button" class="mk-purchase-suggest__item" data-id="' + esc(p.id) + '" data-name="' + esc(p.name) + '" data-sku="' + esc(p.sku || '') + '" data-price="' + esc(p.price || 0) + '" data-unit="' + esc(p.unit || '') + '">' +
					'<strong>' + esc(p.name) + '</strong><span>' + esc(p.sku || '') + (p.price ? ' · ' + money(p.price) : '') + '</span></button>';
			}).join('');
			productSuggest.hidden = false;
		}
		productQ.addEventListener('input', function () { showProductSuggest(productQ.value); });
		productQ.addEventListener('focus', function () { showProductSuggest(productQ.value); });

		function addProductFromBtn(btn) {
			var id = Number(btn.getAttribute('data-id') || 0);
			var name = btn.getAttribute('data-name') || '';
			if (!name) return;
			var existing = lines.find(function (ln) { return ln.product_id === id && id > 0; });
			if (existing) existing.qty = (Number(existing.qty) || 0) + 1;
			else lines.push({
				product_id: id,
				sku: btn.getAttribute('data-sku') || '',
				name: name,
				unit: btn.getAttribute('data-unit') || '',
				qty: 1,
				price: Number(btn.getAttribute('data-price') || 0),
				vatRate: 0,
			});
			productQ.value = '';
			productSuggest.hidden = true;
			renderLines();
		}
		productSuggest.addEventListener('click', function (e) {
			var btn = e.target.closest('.mk-purchase-suggest__item');
			if (btn) addProductFromBtn(btn);
		});
		document.getElementById('mkPurchaseAddProductBtn').addEventListener('click', function () {
			var first = productSuggest.querySelector('.mk-purchase-suggest__item');
			if (first) addProductFromBtn(first);
			else { showProductSuggest(productQ.value); setMsg('Chọn một sản phẩm từ gợi ý.', true); }
		});

		function submit() {
			if (!canWrite) { setMsg('Bạn không có quyền tạo phiếu.', true); return; }
			try {
				var wh = (whSelect.value || '').trim();
				var name = (supplier.value || vendorQ.value || '').trim();
				if (!wh) throw new Error('Chọn kho nhận.');
				if (!name) throw new Error('Chọn hoặc nhập nhà cung cấp.');
				var clean = lines.filter(function (ln) { return (Number(ln.qty) || 0) > 0 && ln.name; }).map(function (ln) {
					return {
						product_id: ln.product_id || 0,
						sku: ln.sku || '',
						name: ln.name,
						unit: String(ln.unit || '').trim(),
						qty: Number(ln.qty) || 0,
						qtyOrdered: Number(ln.qty) || 0,
						price: Number(ln.price) || 0,
						vatRate: Number(ln.vatRate) || 0,
					};
				});
				if (!clean.length) throw new Error('Thêm ít nhất một dòng hàng.');
				var payload = {
					docKind: 'purchase',
					isPurchaseOrder: 1,
					warehouse: wh,
					whId: wh,
					supplier: name,
					vendorId: Number(vendorId.value || 0) || 0,
					vendorCode: (vendorCodeEl && vendorCodeEl.value) || '',
					vendorTax: (document.getElementById('mkPurchaseVendorTax').value || '').trim(),
					vendorAddress: (document.getElementById('mkPurchaseVendorAddress').value || '').trim(),
					contactName: (document.getElementById('mkPurchaseContact').value || '').trim(),
					buyerName: (document.getElementById('mkPurchaseBuyer').value || '').trim(),
					paymentTerms: (document.getElementById('mkPurchasePayTerms').value || '').trim(),
					creditDays: Number(document.getElementById('mkPurchaseCreditDays').value) || 0,
					orderDate: (document.getElementById('mkPurchaseOrderDate').value || '').trim(),
					deliveryDate: (document.getElementById('mkPurchaseDeliveryDate').value || '').trim(),
					description: (document.getElementById('mkPurchaseDescription').value || '').trim(),
					purchaseStatus: (document.getElementById('mkPurchaseStatus').value || 'dang_thuc_hien'),
					poRef: (document.getElementById('mkPurchasePoRef').value || '').trim(),
					discount: Number(document.getElementById('mkPurchaseDiscount').value) || 0,
					paidAmount: Number(document.getElementById('mkPurchasePaid').value) || 0,
					paymentNote: (document.getElementById('mkPurchasePayNote').value || '').trim(),
					lines: clean,
				};
				if (editCode) {
					payload.code = editCode;
					payload.mhCode = editCode;
					if (!payload.poRef) payload.poRef = editCode;
				}
				setMsg(editCode ? 'Đang lưu thay đổi…' : 'Đang lưu phiếu mua hàng…');
				apiPost({ mode: 'save_purchase', whId: wh, payload: JSON.stringify(payload) }).then(function (res) {
					var code = (res && res.code) || editCode || '';
					window.location.href = 'index.php?module=Warehouse&view=PurchaseHistory&app=INVENTORY&mh=' + encodeURIComponent(code);
				}).catch(function (err) { setMsg(String(err), true); });
			} catch (e) {
				setMsg(e.message || String(e), true);
			}
		}
		['mkPurchaseCompleteBtn', 'mkPurchaseCompleteBtnFoot'].forEach(function (id) {
			var btn = document.getElementById(id);
			if (btn) btn.addEventListener('click', submit);
		});
		var draftBtn = document.getElementById('mkPurchaseDraftBtn');
		if (draftBtn) draftBtn.addEventListener('click', submit);
		document.addEventListener('click', function (e) {
			if (vendorSuggest && !vendorSuggest.contains(e.target) && e.target !== vendorQ) vendorSuggest.hidden = true;
			if (vendorSuggestCode && vendorCodeEl && !vendorSuggestCode.contains(e.target) && e.target !== vendorCodeEl) vendorSuggestCode.hidden = true;
			if (!productSuggest.contains(e.target) && e.target !== productQ) productSuggest.hidden = true;
		});
		loadWarehouses();
		renderLines();

		function hydrateEdit(r) {
			if (!r) return;
			applyVendor({
				id: r.vendorId || '',
				name: r.supplier || '',
				code: r.vendorCode || '',
				tax: r.vendorTax || '',
				address: r.vendorAddress || '',
				phone: r.contactName || '',
			});
			if (whSelect && r.warehouse) whSelect.value = r.warehouse;
			var map = {
				mkPurchaseContact: r.contactName,
				mkPurchaseBuyer: r.buyerName,
				mkPurchasePayTerms: r.paymentTerms,
				mkPurchaseCreditDays: r.creditDays,
				mkPurchaseOrderDate: r.orderDate,
				mkPurchaseDeliveryDate: r.deliveryDate,
				mkPurchaseDescription: r.description,
				mkPurchaseStatus: r.purchaseStatus || r.status,
				mkPurchasePoRef: r.poRef || r.code,
				mkPurchaseDiscount: r.discount,
				mkPurchasePaid: r.paidAmount,
				mkPurchasePayNote: r.paymentNote,
			};
			Object.keys(map).forEach(function (id) {
				var el = document.getElementById(id);
				if (el && map[id] != null && map[id] !== '') el.value = map[id];
			});
			lines = (r.lines || []).map(function (ln) {
				return {
					product_id: ln.product_id || ln.productid || 0,
					sku: ln.sku || '',
					name: ln.name || ln.product_name || '',
					unit: ln.unit || '',
					qty: Number(ln.qty != null ? ln.qty : ln.quantity) || 0,
					price: Number(ln.unit_price != null ? ln.unit_price : ln.price) || 0,
					vatRate: Number(ln.vatRate != null ? ln.vatRate : 0) || 0,
				};
			}).filter(function (ln) { return ln.name; });
			renderLines();
		}

		if (editCode) {
			setMsg('Đang tải phiếu ' + editCode + '…');
			apiPost({ mode: 'get_purchase', code: editCode }).then(function (res) {
				hydrateEdit((res && res.receipt) || {});
				setMsg('');
			}).catch(function (err) {
				setMsg(String(err), true);
			});
		}
	}

	/* ---------- List Mua hàng + expand ---------- */
	function initHistory() {
		var root = document.getElementById('mkPurchaseHistoryRoot');
		if (!root) return;
		var body = document.getElementById('mkPurchaseHistBody');
		var msg = document.getElementById('mkPurchaseHistMsg');
		var qInput = document.getElementById('mkPurchaseHistQ');
		var whSelect = document.getElementById('mkPurchaseHistWh');
		var dueSum = document.getElementById('mkPurchaseHistDueSum');
		var allRows = [];
		var expandedCode = null;
		var timer = null;

		function fillWh() {
			var list = ((window.MK_WH_DB_STATE || {}).warehouses) || [];
			list.forEach(function (w) {
				var opt = document.createElement('option');
				opt.value = w.id || w.code;
				opt.textContent = (w.code || w.id) + ' — ' + (w.name || '');
				whSelect.appendChild(opt);
			});
		}

		function selectedStatuses() {
			var boxes = root.querySelectorAll('#mkPurchaseHistFilters input[data-status]');
			var set = {};
			Array.prototype.forEach.call(boxes, function (b) {
				if (b.checked) set[b.getAttribute('data-status')] = true;
			});
			return set;
		}

		function expandHtml(r) {
			var lines = (r.lines || []).map(function (ln, i) {
				return '<tr><td>' + (i + 1) + '</td><td>' + esc(ln.sku || '—') + '</td><td>' + esc(ln.name || '—') +
					'</td><td class="is-num">' + esc(ln.qty) + '</td><td class="is-num">' + money(ln.unit_price || ln.price || 0) +
					'</td><td class="is-num">' + esc(ln.vatRate != null ? ln.vatRate : '0') + '%</td></tr>';
			}).join('') || '<tr><td colspan="6">Không có dòng hàng</td></tr>';
			var editHref = 'index.php?module=Warehouse&view=PurchaseCreate&app=INVENTORY&code=' + encodeURIComponent(r.code || '');
			var ps = purchaseStatusOf(r);
			var canEdit = ps !== 'huy_bo' && ps !== 'hoan_thanh';
			var canCancel = ps === 'chua_thuc_hien' || ps === 'dang_thuc_hien';
			var actions = '';
			if (canEdit) {
				actions += '<a class="mk-kiot-btn mk-kiot-btn--primary" href="' + editHref + '">Chỉnh sửa phiếu</a>';
			}
			if (canCancel) {
				actions += '<button type="button" class="mk-kiot-btn mk-kiot-btn--ghost mk-mh-cancel-btn" data-cancel-mh="' +
					esc(r.code) + '" data-wh="' + esc(r.warehouse || '') + '">Huỷ phiếu</button>';
			}
			if (!actions) {
				actions = '<span class="mk-mh-expand__hint">' +
					(ps === 'huy_bo' ? 'Phiếu đã hủy bỏ.' : 'Phiếu đã hoàn thành.') + '</span>';
			}
			return '<tr class="mk-mh-expand-row" data-expand-for="' + esc(r.code) + '"><td colspan="8">' +
				'<div class="mk-mh-expand">' +
				'<div class="mk-mh-expand__actions">' + actions + '</div>' +
				'<div class="mk-mh-expand__grid">' +
				'<div><span>MST</span><strong>' + esc(r.vendorTax || '—') + '</strong></div>' +
				'<div><span>Địa chỉ</span><strong>' + esc(r.vendorAddress || '—') + '</strong></div>' +
				'<div><span>Người LH</span><strong>' + esc(r.contactName || '—') + '</strong></div>' +
				'<div><span>NV mua</span><strong>' + esc(r.buyerName || '—') + '</strong></div>' +
				'<div><span>ĐKTT</span><strong>' + esc(r.paymentTerms || '—') + '</strong></div>' +
				'<div><span>Ngày giao</span><strong>' + esc(r.deliveryDate || '—') + '</strong></div>' +
				'<div><span>Diễn giải</span><strong>' + esc(r.description || '—') + '</strong></div>' +
				'</div>' +
				'<table class="mk-kiot-table mk-kiot-table--compact"><thead><tr><th>#</th><th>Mã</th><th>Tên</th><th class="is-num">SL</th><th class="is-num">Giá</th><th class="is-num">VAT</th></tr></thead><tbody>' +
				lines + '</tbody></table></div></td></tr>';
		}

		function filteredPurchaseRows() {
			var st = selectedStatuses();
			var wh = (whSelect.value || '').trim();
			return allRows.filter(function (r) {
				if (wh && String(r.warehouse) !== wh) return false;
				var ps = purchaseStatusOf(r);
				return !!st[ps];
			});
		}

		function exportPurchaseRows() {
			var rows = filteredPurchaseRows();
			if (!rows.length) {
				showToast(msg, 'Không có phiếu để xuất.', true);
				return;
			}
			var data = rows.map(function (r) {
				var ps = purchaseStatusOf(r);
				var orderDate = r.orderDate || (r.createdAt ? new Date(r.createdAt).toLocaleDateString('vi-VN') : '');
				return [
					r.code || '',
					orderDate,
					r.supplier || '',
					r.vendorTax || '',
					r.warehouse || '',
					r.dueAmount || 0,
					statusLabel(ps),
				];
			});
			if (window.MkListExport && typeof window.MkListExport.downloadCsv === 'function') {
				window.MkListExport.downloadCsv(
					'PurchaseHistory_export.csv',
					['Mã MH', 'Ngày', 'NCC', 'MST', 'Kho', 'Còn phải trả', 'Trạng thái'],
					data
				);
				return;
			}
			showToast(msg, 'Không tải được module xuất file.', true);
		}

		function render() {
			var rows = filteredPurchaseRows();
			var due = 0;
			rows.forEach(function (r) { due += Number(r.dueAmount) || 0; });
			if (dueSum) dueSum.textContent = money(due);
			if (!rows.length) {
				body.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:36px;color:#5b7268">Chưa có phiếu mua hàng.</td></tr>';
				return;
			}
			body.innerHTML = rows.map(function (r) {
				var ps = purchaseStatusOf(r);
				var stLabel = statusLabel(ps);
				var orderDate = r.orderDate || (r.createdAt ? new Date(r.createdAt).toLocaleDateString('vi-VN') : '—');
				var open = expandedCode === r.code;
				return '<tr class="mk-kiot-purchase-row' + (open ? ' is-open' : '') + '" data-code="' + esc(r.code) + '" data-wh="' + esc(r.warehouse) + '">' +
					'<td><button type="button" class="mk-mh-expand-toggle" aria-label="Mở rộng">' + (open ? '▾' : '▸') + '</button></td>' +
					'<td><button type="button" class="mk-kiot-code-link">' + esc(r.code) + '</button></td>' +
					'<td>' + esc(orderDate) + '</td>' +
					'<td>' + esc(r.supplier || '—') + '</td>' +
					'<td>' + esc(r.vendorTax || '—') + '</td>' +
					'<td>' + esc(r.warehouse || '—') + '</td>' +
					'<td class="is-num">' + money(r.dueAmount || 0) + '</td>' +
					'<td><span class="mk-purchase-badge mk-purchase-badge--' + esc(ps) + '">' + esc(stLabel) + '</span></td></tr>' +
					(open ? expandHtml(r) : '');
			}).join('');
		}

		function load() {
			body.innerHTML = '<tr><td colspan="8">Đang tải…</td></tr>';
			apiPost({ mode: 'list_purchases', q: (qInput.value || '').trim(), status: 'all' }).then(function (res) {
				allRows = (res && res.receipts) || [];
				render();
			}).catch(function (err) {
				body.innerHTML = '<tr><td colspan="8">Không tải được danh sách.</td></tr>';
				showToast(msg, String(err), true);
			});
		}

		body.addEventListener('click', function (e) {
			var cancelBtn = e.target.closest('[data-cancel-mh]');
			if (cancelBtn) {
				e.preventDefault();
				e.stopPropagation();
				var cCode = cancelBtn.getAttribute('data-cancel-mh') || '';
				if (!cCode) return;
				openPurchaseDialog({
					title: 'Huỷ phiếu mua hàng',
					text: 'Huỷ phiếu ' + cCode + '? Tình trạng sẽ chuyển sang Hủy bỏ.',
					hint: 'Không thể hoàn tác trạng thái Hủy bỏ.',
					cancelLabel: 'Không',
					okLabel: 'Huỷ phiếu',
					tone: 'error'
				}).then(function (ok) {
					if (!ok) return;
					cancelBtn.disabled = true;
					apiPost({ mode: 'cancel_purchase', code: cCode, whId: cancelBtn.getAttribute('data-wh') || '' }).then(function () {
						showToast(msg, 'Đã huỷ phiếu ' + cCode + '.', false);
						load();
					}).catch(function (err) {
						cancelBtn.disabled = false;
						showToast(msg, String(err), true);
					});
				});
				return;
			}
			if (e.target.closest('a') || e.target.closest('button.mk-kiot-btn')) return;
			if (e.target.closest('.mk-mh-expand-row')) return;
			var tr = e.target.closest('tr[data-code]');
			if (!tr) return;
			var code = tr.getAttribute('data-code');
			if (expandedCode === code) expandedCode = null;
			else expandedCode = code;
			render();
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && expandedCode) {
				expandedCode = null;
				render();
			}
		});
		root.querySelectorAll('#mkPurchaseHistFilters input[data-status]').forEach(function (b) {
			b.addEventListener('change', render);
		});
		whSelect.addEventListener('change', render);
		qInput.addEventListener('input', function () {
			clearTimeout(timer);
			timer = setTimeout(load, 280);
		});
		var exportBtn = document.getElementById('mkPurchaseHistExportBtn');
		if (exportBtn) {
			exportBtn.addEventListener('click', function (e) {
				e.preventDefault();
				exportPurchaseRows();
			});
		}
		fillWh();
		load();
	}

	/* ---------- Detail (trang full — fallback / deep-link) ---------- */
	function initDetail() {
		var root = document.getElementById('mkPurchaseDetailRoot');
		if (!root) return;
		var code = root.getAttribute('data-code') || '';
		var wh = root.getAttribute('data-wh') || '';
		var msg = document.getElementById('mkPurchaseDetailMsg');
		var ids = {
			code: document.getElementById('mkPurchaseDetailCode'),
			status: document.getElementById('mkPurchaseDetailStatus'),
			meta: document.getElementById('mkPurchaseDetailMeta'),
			wh: document.getElementById('mkPurchaseDetailWh'),
			info: document.getElementById('mkPurchaseDetailInfo'),
			lines: document.getElementById('mkPurchaseDetailLines'),
			note: document.getElementById('mkPurchaseDetailNote'),
			totals: document.getElementById('mkPurchaseDetailTotals'),
			actions: document.getElementById('mkPurchaseDetailActions'),
			msg: msg
		};

		apiPost({ mode: 'get_purchase', code: code, whId: wh }).then(function (res) {
			paintPurchaseReceipt(ids, (res && res.receipt) || {}, { code: code, showBackLink: true, hideMisa: true });
		}).catch(function (err) {
			showToast(msg, String(err), true);
		});
	}

	/* ---------- Vendors ---------- */
	function initVendors() {
		var root = document.getElementById('mkVendorListRoot');
		if (!root) return;
		var body = document.getElementById('mkVendorListBody');
		var qInput = document.getElementById('mkVendorListQ');
		var groupSel = document.getElementById('mkVendorGroupFilter');
		var dueSum = document.getElementById('mkVendorDueSum');
		var totalSum = document.getElementById('mkVendorTotalSum');
		var modal = document.getElementById('mkVendorModal');
		var form = document.getElementById('mkVendorForm');
		var all = [];
		var openId = null;
		var openTab = 'info';
		var ledgerCache = {};
		var tabSearch = {}; // key: vendorId -> { history: '', debt: '' }
		var timer = null;
		var TAB_ROW_LIMIT = 5;

		function groupsFrom(rows) {
			if (!groupSel) return;
			var map = {};
			rows.forEach(function (v) {
				var g = String(v.category || '').trim();
				if (g) map[g] = true;
			});
			var cur = groupSel.value;
			groupSel.innerHTML = '<option value="">Tất cả nhóm</option>';
			Object.keys(map).sort().forEach(function (g) {
				var opt = document.createElement('option');
				opt.value = g;
				opt.textContent = g;
				groupSel.appendChild(opt);
			});
			groupSel.value = cur;
		}

		function tabQ(vendorId, tab) {
			var bag = tabSearch[vendorId] || {};
			return String(bag[tab] || '').trim();
		}

		function setTabQ(vendorId, tab, value) {
			if (!tabSearch[vendorId]) tabSearch[vendorId] = {};
			tabSearch[vendorId][tab] = value;
		}

		function matchLedgerRow(row, q) {
			if (!q) return true;
			q = String(q).toLowerCase();
			var hay = [
				row.code, row.typeLabel, row.type, row.date, row.warehouse, row.status,
				row.paymentTerms, statusLabel(row.status)
			].join(' ').toLowerCase();
			return hay.indexOf(q) >= 0;
		}

		function filterLimitRows(rows, q) {
			var filtered = (rows || []).filter(function (r) { return matchLedgerRow(r, q); });
			return {
				total: filtered.length,
				rows: filtered.slice(0, TAB_ROW_LIMIT),
				truncated: filtered.length > TAB_ROW_LIMIT,
			};
		}

		function tabSearchHtml(tab, vendorId, placeholder) {
			var val = tabQ(vendorId, tab);
			return '<label class="mk-kiot-expand-search">' +
				'<svg viewBox="0 0 24 24" width="14" height="14" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.7"/><path d="m20 20-3.5-3.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>' +
				'<input type="search" data-vendor-tab-q="' + esc(tab) + '" data-vendor-id="' + esc(vendorId) + '"' +
				' value="' + esc(val) + '" placeholder="' + esc(placeholder) + '" autocomplete="off" />' +
				'</label>';
		}

		function tabMetaHtml(shown, total, truncated) {
			if (!total) return '';
			var text = truncated
				? ('Hiển thị ' + shown + '/' + total + ' dòng (tối đa ' + TAB_ROW_LIMIT + ')')
				: (total + ' dòng');
			return '<p class="mk-kiot-expand-meta-count">' + esc(text) + '</p>';
		}

		function infoPaneHtml(v) {
			return '<h3 class="mk-kiot-expand-title">' + esc(v.name) + '<code>' + esc(v.code || '') + '</code></h3>' +
				'<p class="mk-kiot-expand-meta">Người tạo: ' + esc(v.createdBy || '—') +
				' | Ngày tạo: ' + esc(v.createdAt ? new Date(v.createdAt).toLocaleDateString('vi-VN') : '—') +
				' | Nhóm: ' + esc(v.category || 'Chưa có') + '</p>' +
				'<div class="mk-kiot-expand-grid">' +
				'<div><span>Điện thoại</span><strong>' + esc(v.phone || 'Chưa có') + '</strong></div>' +
				'<div><span>Email</span><strong>' + esc(v.email || 'Chưa có') + '</strong></div>' +
				'<div class="full"><span>Địa chỉ</span><strong>' + esc(v.address || 'Chưa có') + '</strong></div>' +
				'<div><span>MST</span><strong>' + esc(v.tax || 'Chưa có') + '</strong></div>' +
				'<div><span>Phiếu nhập</span><strong>' + esc(v.receiptCount || 0) + '</strong></div>' +
				'</div>' +
				'<div class="mk-kiot-expand-actions">' +
				'<button type="button" class="mk-kiot-btn mk-kiot-btn--primary" data-edit="' + esc(v.id) + '">Chỉnh sửa</button>' +
				'</div>';
		}

		function historyPaneHtml(v, ledger) {
			var q = tabQ(v.id, 'history');
			var pack = filterLimitRows((ledger && ledger.history) || [], q);
			var head = tabSearchHtml('history', v.id, 'Tìm mã phiếu, loại, ngày…') +
				tabMetaHtml(pack.rows.length, pack.total, pack.truncated);
			if (!pack.total) {
				return head + '<p class="mk-kiot-expand-empty">' +
					(q ? 'Không tìm thấy lịch sử khớp tìm kiếm.' : 'Chưa có lịch sử nhập / mua / trả với NCC này.') +
					'</p>';
			}
			return head + '<table class="mk-kiot-table mk-kiot-table--compact"><thead><tr>' +
				'<th>Ngày</th><th>Loại</th><th>Mã phiếu</th><th>Kho</th><th class="is-num">Giá trị</th><th class="is-num">Còn nợ</th><th>TT</th>' +
				'</tr></thead><tbody>' + pack.rows.map(function (h) {
					return '<tr><td>' + esc(h.date || '—') + '</td><td>' + esc(h.typeLabel || h.type || '—') +
						'</td><td><code>' + esc(h.code || '—') + '</code></td><td>' + esc(h.warehouse || '—') +
						'</td><td class="is-num">' + money(h.amount || 0) + '</td><td class="is-num">' + money(h.dueAmount || 0) +
						'</td><td>' + esc(statusLabel(h.status) || h.status || '—') + '</td></tr>';
				}).join('') + '</tbody></table>';
		}

		function debtPaneHtml(v, ledger) {
			var q = tabQ(v.id, 'debt');
			var pack = filterLimitRows((ledger && ledger.debts) || [], q);
			var due = ledger && ledger.dueTotal != null ? ledger.dueTotal : (v.dueAmount || 0);
			var head = tabSearchHtml('debt', v.id, 'Tìm mã phiếu, loại, ngày…') +
				'<p class="mk-kiot-expand-debt-sum">Tổng nợ cần trả: <strong>' + money(due) + '</strong></p>' +
				tabMetaHtml(pack.rows.length, pack.total, pack.truncated);
			if (!pack.total) {
				return head + '<p class="mk-kiot-expand-empty">' +
					(q ? 'Không tìm thấy khoản nợ khớp tìm kiếm.' : 'Không còn khoản nợ mở.') +
					'</p>';
			}
			return head + '<table class="mk-kiot-table mk-kiot-table--compact"><thead><tr>' +
				'<th>Ngày</th><th>Loại</th><th>Mã phiếu</th><th class="is-num">Giá trị</th><th class="is-num">Đã trả</th><th class="is-num">Còn nợ</th><th>ĐKTT</th>' +
				'</tr></thead><tbody>' + pack.rows.map(function (d) {
					return '<tr><td>' + esc(d.date || '—') + '</td><td>' + esc(d.typeLabel || '—') +
						'</td><td><code>' + esc(d.code || '—') + '</code></td>' +
						'<td class="is-num">' + money(d.amount || 0) + '</td><td class="is-num">' + money(d.paidAmount || 0) +
						'</td><td class="is-num">' + money(d.dueAmount || 0) + '</td><td>' +
						esc(d.paymentTerms || (d.creditDays ? (d.creditDays + ' ngày') : '—')) + '</td></tr>';
				}).join('') + '</tbody></table>';
		}

		function expandHtml(v) {
			var tab = openTab || 'info';
			var ledger = ledgerCache[v.id];
			var pane = '';
			if (tab === 'history') {
				pane = ledger ? historyPaneHtml(v, ledger) : '<p class="mk-kiot-expand-empty">Đang tải lịch sử…</p>';
			} else if (tab === 'debt') {
				pane = ledger ? debtPaneHtml(v, ledger) : '<p class="mk-kiot-expand-empty">Đang tải nợ…</p>';
			} else {
				pane = infoPaneHtml(v);
			}
			return '<tr class="mk-kiot-expand" data-expand="' + esc(v.id) + '"><td colspan="6"><div class="mk-kiot-expand-panel">' +
				'<div class="mk-kiot-expand-tabs">' +
				'<button type="button" class="mk-kiot-expand-tab' + (tab === 'info' ? ' is-active' : '') + '" data-vendor-tab="info">Thông tin</button>' +
				'<button type="button" class="mk-kiot-expand-tab' + (tab === 'history' ? ' is-active' : '') + '" data-vendor-tab="history">Lịch sử nhập/trả hàng</button>' +
				'<button type="button" class="mk-kiot-expand-tab' + (tab === 'debt' ? ' is-active' : '') + '" data-vendor-tab="debt">Nợ cần trả nhà cung cấp</button>' +
				'</div>' +
				'<div class="mk-kiot-expand-pane" data-vendor-pane="1">' + pane + '</div>' +
				'</div></td></tr>';
		}

		function restoreTabSearchFocus(tab, vendorId, caret) {
			var el = body.querySelector('[data-vendor-tab-q="' + tab + '"][data-vendor-id="' + vendorId + '"]');
			if (!el) return;
			el.focus();
			try {
				var pos = typeof caret === 'number' ? caret : el.value.length;
				el.setSelectionRange(pos, pos);
			} catch (ePos) { /* ignore */ }
		}

		function ensureLedger(v, done) {
			if (!v) return;
			if (ledgerCache[v.id]) {
				if (done) done(ledgerCache[v.id]);
				return;
			}
			apiPost({ mode: 'vendor_ledger', vendorId: v.id, vendorName: v.name || '' }).then(function (res) {
				ledgerCache[v.id] = {
					history: (res && res.history) || [],
					debts: (res && res.debts) || [],
					dueTotal: res && res.dueTotal != null ? res.dueTotal : (v.dueAmount || 0),
				};
				if (done) done(ledgerCache[v.id]);
			}).catch(function () {
				ledgerCache[v.id] = { history: [], debts: [], dueTotal: v.dueAmount || 0 };
				if (done) done(ledgerCache[v.id]);
			});
		}

		function openModal(v) {
			if (!modal || !form) return;
			form.reset();
			form.elements.id.value = v && v.id ? v.id : '';
			var title = document.getElementById('mkVendorModalTitle');
			if (title) title.textContent = v && v.id ? 'Sửa nhà cung cấp' : 'Tạo nhà cung cấp';
			if (v) {
				['name', 'code', 'phone', 'email', 'street', 'city', 'state', 'category', 'note', 'company', 'tax', 'identity'].forEach(function (key) {
					if (form.elements[key]) form.elements[key].value = v[key] || '';
				});
			}
			modal.hidden = false;
			if (form.elements.name) form.elements.name.focus();
		}

		function closeModal() {
			if (modal) modal.hidden = true;
		}

		function render() {
			var q = (qInput.value || '').trim().toLowerCase();
			var g = groupSel ? (groupSel.value || '').trim() : '';
			var rows = all.filter(function (v) {
				if (g && String(v.category || '') !== g) return false;
				if (!q) return true;
				return String(v.name || '').toLowerCase().indexOf(q) >= 0 ||
					String(v.code || '').toLowerCase().indexOf(q) >= 0 ||
					String(v.phone || '').toLowerCase().indexOf(q) >= 0 ||
					String(v.email || '').toLowerCase().indexOf(q) >= 0 ||
					String(v.tax || '').toLowerCase().indexOf(q) >= 0 ||
					String(v.address || '').toLowerCase().indexOf(q) >= 0 ||
					String(v.street || '').toLowerCase().indexOf(q) >= 0 ||
					String(v.company || '').toLowerCase().indexOf(q) >= 0;
			});
			var due = 0, tot = 0;
			rows.forEach(function (v) { due += Number(v.dueAmount) || 0; tot += Number(v.totalPurchase) || 0; });
			if (dueSum) dueSum.textContent = money(due);
			if (totalSum) totalSum.textContent = money(tot);
			if (!rows.length) {
				body.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:36px;color:#5b7268">Không có nhà cung cấp. Tạo mới hoặc import NCC.</td></tr>';
				return;
			}
			var html = '';
			rows.forEach(function (v) {
				var mst = v.tax || v.phone || '';
				var addr = v.address || v.street || v.email || '';
				if (addr) {
					addr = String(addr).replace(/^[\s,]+|[\s,]+$/g, '').replace(/,\s*,+/g, ',');
				}
				html += '<tr class="mk-kiot-vendor-row' + (openId === v.id ? ' is-open' : '') + '" data-id="' + esc(v.id) + '">' +
					'<td><span class="mk-purchase-code">' + esc(v.code || '—') + '</span></td>' +
					'<td>' + esc(v.name || '—') + '</td>' +
					'<td>' + esc(mst || '—') + '</td>' +
					'<td title="' + esc(addr) + '">' + esc(addr || '—') + '</td>' +
					'<td class="is-num">' + money(v.dueAmount || 0) + '</td>' +
					'<td class="is-num">' + money(v.totalPurchase || 0) + '</td></tr>';
				if (openId === v.id) html += expandHtml(v);
			});
			body.innerHTML = html;
		}

		function load() {
			body.innerHTML = '<tr><td colspan="6">Đang tải…</td></tr>';
			apiPost({ mode: 'list_vendors', q: '' }).then(function (res) {
				all = (res && res.vendors) || [];
				groupsFrom(all);
				render();
			}).catch(function () {
				body.innerHTML = '<tr><td colspan="6">Không tải được danh sách NCC.</td></tr>';
			});
		}

		body.addEventListener('input', function (e) {
			var inp = e.target.closest('[data-vendor-tab-q]');
			if (!inp) return;
			var tab = inp.getAttribute('data-vendor-tab-q') || '';
			var vid = Number(inp.getAttribute('data-vendor-id') || 0);
			if (!tab || !vid) return;
			var caret = inp.selectionStart;
			setTabQ(vid, tab, inp.value || '');
			render();
			restoreTabSearchFocus(tab, vid, caret);
		});
		body.addEventListener('click', function (e) {
			if (e.target.closest('[data-vendor-tab-q]')) return;
			var editBtn = e.target.closest('[data-edit]');
			if (editBtn) {
				var editId = Number(editBtn.getAttribute('data-edit'));
				var found = null;
				all.forEach(function (v) { if (Number(v.id) === editId) found = v; });
				if (found) openModal(found);
				return;
			}
			var tabBtn = e.target.closest('[data-vendor-tab]');
			if (tabBtn) {
				e.preventDefault();
				openTab = tabBtn.getAttribute('data-vendor-tab') || 'info';
				var cur = null;
				all.forEach(function (v) { if (Number(v.id) === Number(openId)) cur = v; });
				render();
				if (cur && (openTab === 'history' || openTab === 'debt')) {
					ensureLedger(cur, function () { render(); });
				}
				return;
			}
			if (e.target.closest('a') || e.target.closest('.mk-kiot-expand-panel')) return;
			var tr = e.target.closest('tr.mk-kiot-vendor-row');
			if (!tr) return;
			var id = Number(tr.getAttribute('data-id'));
			if (openId === id) {
				openId = null;
			} else {
				openId = id;
				openTab = 'info';
			}
			render();
		});
		var createBtn = document.getElementById('mkVendorCreateBtn');
		if (createBtn) createBtn.addEventListener('click', function () { openModal(null); });
		if (modal) {
			modal.addEventListener('click', function (e) {
				if (e.target.closest('[data-mk-vendor-close]')) closeModal();
			});
		}
		if (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				var payload = { mode: 'save_vendor' };
				['id', 'name', 'code', 'phone', 'email', 'street', 'city', 'state', 'category', 'note', 'company', 'tax', 'identity'].forEach(function (key) {
					payload[key] = form.elements[key] ? form.elements[key].value : '';
				});
				apiPost(payload).then(function () {
					closeModal();
					load();
				}).catch(function (err) {
					window.alert(err || 'Không lưu được nhà cung cấp.');
				});
			});
		}
		var importBtn = document.getElementById('mkVendorImportBtn');
		var importFile = document.getElementById('mkVendorImportFile');
		if (importBtn && importFile) {
			importBtn.addEventListener('click', function () { importFile.click(); });
			importFile.addEventListener('change', function () {
				var file = importFile.files && importFile.files[0];
				importFile.value = '';
				if (!file) return;
				var fd = new FormData();
				fd.append('module', 'Warehouse');
				fd.append('action', 'WhMgmtApi');
				fd.append('mode', 'import_vendors');
				fd.append('vendorExcel', file);
				try {
					var csrf = '';
					if (window.jQuery && jQuery('[name="__vtrftk"]').length) csrf = jQuery('[name="__vtrftk"]').val() || '';
					else if (typeof csrfMagicToken !== 'undefined') csrf = csrfMagicToken;
					if (csrf) fd.append('__vtrftk', csrf);
				} catch (errCsrf) { /* ignore */ }
				jQuery.ajax({
					url: 'index.php',
					method: 'POST',
					data: fd,
					processData: false,
					contentType: false,
					dataType: 'json'
				}).done(function (res) {
					var bodyRes = unwrap(res);
					if (!bodyRes || bodyRes.success === false || bodyRes.error) {
						window.alert((bodyRes && (bodyRes.error || bodyRes.message)) || 'Import thất bại');
						return;
					}
					var stats = bodyRes.stats || {};
					window.alert('Đã tạo ' + (stats.create || 0) + ', cập nhật ' + (stats.update || 0) + '.');
					load();
				}).fail(function () {
					window.alert('Import thất bại');
				});
			});
		}
		qInput.addEventListener('input', function () {
			clearTimeout(timer);
			timer = setTimeout(render, 200);
		});
		if (groupSel) groupSel.addEventListener('change', render);
		load();
	}

	document.addEventListener('DOMContentLoaded', function () {
		initCreate();
		initHistory();
		initDetail();
		initVendors();
	});
})();
