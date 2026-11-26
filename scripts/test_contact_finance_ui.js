/*+***********************************************************************************
 * Test render UI — Contacts Finance (ContactDetailFinance.js).
 *
 * Chạy: node scripts/test_contact_finance_ui.js
 * Dùng DOM stub tối giản để kiểm tra HTML sinh ra cho:
 *   - Tiles tổng quan công nợ (nợ / đã trả / còn nợ).
 *   - Bảng lịch sử đặt hàng (mã đơn bấm được, hiện CK thanh toán).
 *   - Bảng lịch sử điều chỉnh nợ (tăng / giảm).
 *************************************************************************************/

'use strict';

const fs = require('fs');
const path = require('path');

/* ---------------- DOM stub tối giản ---------------- */
function makeElement() {
	const el = {
		_text: '',
		_innerHTML: '',
		attributes: {},
		children: [],
		get innerHTML() {
			return this._innerHTML;
		},
		set innerHTML(v) {
			this._innerHTML = v;
		},
		get textContent() {
			return this._text;
		},
		set textContent(v) {
			this._text = String(v);
			// Mô phỏng trình duyệt: textContent -> innerHTML đã escape.
			this._innerHTML = String(v)
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;');
		},
		getAttribute(name) {
			return Object.prototype.hasOwnProperty.call(this.attributes, name)
				? this.attributes[name]
				: null;
		},
		setAttribute(name, value) {
			this.attributes[name] = String(value);
		},
		removeAttribute(name) {
			delete this.attributes[name];
		},
		addEventListener() {},
		querySelector() {
			return null;
		},
		querySelectorAll() {
			return [];
		},
	};
	return el;
}

const documentElement = makeElement();
const body = makeElement();
const doc = {
	documentElement: documentElement,
	body: body,
	readyState: 'complete',
	createElement: makeElement,
	getElementById: () => null,
	querySelector: () => null,
	querySelectorAll: () => [],
	addEventListener: () => {},
};

const win = {
	document: doc,
	alert: () => {},
	setTimeout: (fn) => fn(),
	clearTimeout: () => {},
	open: () => {},
};

global.document = doc;
global.window = win;
global.Intl = Intl;
global.app = undefined;

/* ---------------- Nạp file JS ---------------- */
const jsPath = path.join(__dirname, '..', 'layouts', 'v7', 'modules', 'Contacts', 'resources', 'ContactDetailFinance.js');
const src = fs.readFileSync(jsPath, 'utf8');
// eslint-disable-next-line no-new-func
new Function('window', 'document', 'jQuery', 'app', src)(win, doc, function () { return {}; }, undefined);

const F = win.MkContactFinance;
if (!F || typeof F.summaryHtml !== 'function') {
	console.error('FAIL - Không nạp được ContactDetailFinance.js');
	process.exit(1);
}

/* ---------------- Assert ---------------- */
let failures = 0;
function check(cond, msg) {
	if (cond) {
		console.log('OK   - ' + msg);
	} else {
		console.log('FAIL - ' + msg);
		failures++;
	}
}

const summary = {
	contact_id: 12,
	orders: [
		{
			id: 101,
			order_no: 'SO-0001',
			subject: 'Gói 990k',
			date: '01/11/2026',
			total: 1000000,
			paid: 400000,
			remaining: 600000,
			base_discount: 100000,
			payment_discount: 200000,
			total_discount: 300000,
			total_display: '1.000.000 ₫',
			paid_display: '400.000 ₫',
			remaining_display: '600.000 ₫',
			base_discount_display: '100.000 ₫',
			payment_discount_display: '200.000 ₫',
			total_discount_display: '300.000 ₫',
			misa_locked: false,
			editable: true,
			payments: [],
		},
		{
			id: 102,
			order_no: 'SO-0002',
			subject: '',
			date: '02/11/2026',
			total: 500000,
			paid: 500000,
			remaining: 0,
			base_discount: 0,
			payment_discount: 0,
			total_discount: 0,
			total_display: '500.000 ₫',
			paid_display: '500.000 ₫',
			remaining_display: '0 ₫',
			base_discount_display: '0 ₫',
			payment_discount_display: '0 ₫',
			total_discount_display: '0 ₫',
			misa_locked: true,
			misa_lock_reason: 'Đơn đã đồng bộ MISA',
			editable: false,
			payments: [],
		},
	],
	order_count: 2,
	total: 1500000,
	paid: 900000,
	remaining: 600000,
	discount_total: 300000,
	adjustments: [
		{ id: 1, amount: -100000, amount_display: '-100.000 ₫', direction: 'decrease', date: '03/11/2026', description: 'Hoàn 1 phần', created: '03/11/2026' },
		{ id: 2, amount: 50000, amount_display: '50.000 ₫', direction: 'increase', date: '04/11/2026', description: 'Phí vận chuyển', created: '04/11/2026' },
	],
	adjustment_total: -50000,
	receivable: 550000,
	has_debt: true,
	total_display: '1.500.000 ₫',
	paid_display: '900.000 ₫',
	remaining_display: '600.000 ₫',
	receivable_display: '550.000 ₫',
	adjustment_display: '-50.000 ₫',
};

/* 1. summaryHtml */
const sHtml = F.summaryHtml(summary);
check(sHtml.indexOf('Tổng giá trị đơn') !== -1, 'Summary: có tile "Tổng giá trị đơn"');
check(sHtml.indexOf('Còn phải thu theo đơn') !== -1, 'Summary: có tile "Còn phải thu theo đơn"');
check(sHtml.indexOf('Còn nợ 550.000 ₫') !== -1, 'Summary: badge hiển thị nợ cần thu 550.000 ₫');
check(sHtml.indexOf('Số đơn: 2') !== -1, 'Summary: hiển thị số đơn = 2');
check(sHtml.indexOf('Điều chỉnh nợ') !== -1, 'Summary: có tile điều chỉnh nợ khi khác 0');

const sHtml2 = F.summaryHtml({
	receivable: 0,
	adjustment_total: 0,
	total_display: '0 ₫',
	paid_display: '0 ₫',
	remaining_display: '0 ₫',
	receivable_display: '0 ₫',
	order_count: 0,
});
check(sHtml2.indexOf('Đã trả hết') !== -1, 'Summary: khách đã trả hết hiện badge "Đã trả hết"');
check(sHtml2.indexOf('Điều chỉnh nợ') === -1, 'Summary: ẩn tile điều chỉnh nợ khi bằng 0');

const sHtmlNull = F.summaryHtml(null);
check(sHtmlNull.indexOf('data-mk-finance-action="reload"') !== -1, 'Summary null: có nút Thử lại (reload)');
check(typeof F.openOrderPopup === 'function', 'Expose openOrderPopup để Commerce gọi popup đơn');

/* 2. ordersHtml */
const oHtml = F.ordersHtml(summary);
check(oHtml.indexOf('data-mk-finance-open-order="101"') !== -1, 'Orders: mã đơn có data-mk-finance-open-order để bấm popup');
check(oHtml.indexOf('SO-0001') !== -1, 'Orders: hiển thị mã đơn hàng');
check(oHtml.indexOf('Gói 990k') !== -1, 'Orders: hiển thị tiêu đề đơn');
check(oHtml.indexOf('200.000 ₫') !== -1, 'Orders: hiển thị CK thanh toán');
check(oHtml.indexOf('data-mk-finance-edit="payment_discount"') !== -1, 'Orders: ô Chiết khấu TT editable');
check(oHtml.indexOf('data-mk-finance-edit="paid"') !== -1, 'Orders: ô Đã trả editable');
check(oHtml.indexOf('is-misa-locked') !== -1, 'Orders: đơn MISA locked có class');
check(oHtml.indexOf('mk-contact-finance-order__lock') !== -1, 'Orders: badge MISA khi khóa');
check(oHtml.indexOf('Còn nợ') !== -1 && oHtml.indexOf('Đã trả hết') !== -1, 'Orders: phân biệt đơn còn nợ / đã trả hết');
check(oHtml.indexOf('<th>Mã đơn hàng</th>') !== -1, 'Orders: có cột "Mã đơn hàng"');
check(oHtml.indexOf('<th>Chiết khấu TT</th>') !== -1, 'Orders: cột Chiết khấu TT');
check(F.ordersHtml({ orders: [] }).indexOf('Khách chưa có đơn hàng nào') !== -1, 'Orders: empty state khi không có đơn');

/* 3. adjustmentsHtml */
const aHtml = F.adjustmentsHtml(summary);
check(aHtml.indexOf('Hoàn 1 phần') !== -1, 'Adjustments: hiển thị mô tả');
check(aHtml.indexOf('is-down') !== -1, 'Adjustments: điều chỉnh giảm dùng class is-down');
check(aHtml.indexOf('is-up') !== -1, 'Adjustments: điều chỉnh tăng dùng class is-up');
check(F.adjustmentsHtml({ adjustments: [] }) === '', 'Adjustments: không render bảng khi không có lịch sử');

/* 4. Escape HTML (chống XSS từ dữ liệu khách hàng) */
const xss = F.ordersHtml({
	orders: [
		{
			id: 1,
			order_no: '<img src=x onerror=alert(1)>',
			subject: '<script>alert(2)</script>',
			date: '',
			total: 0,
			paid: 0,
			remaining: 0,
			total_display: '0',
			paid_display: '0',
			remaining_display: '0',
			total_discount_display: '0',
			payment_discount: 0,
			payment_discount_display: '0',
		},
	],
});
check(xss.indexOf('<img src=x') === -1, 'Orders: escape HTML trong mã đơn');
check(xss.indexOf('<script>') === -1, 'Orders: escape HTML trong tiêu đề đơn');

console.log('');
if (failures > 0) {
	console.error('CÓ ' + failures + ' LỖI');
	process.exit(1);
}
console.log('Tất cả test UI đã pass.');
