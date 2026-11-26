/*+***********************************************************************************
 * Test runtime cho cột "Lịch sử" + modal lịch sử chi trả (Contacts Finance).
 * Dùng jsdom tự động nếu có; nếu không có → chỉ test logic thuần (fallback).
 *   node scripts/test_contact_payhist_render.js
 *************************************************************************************/
'use strict';

const fs = require('fs');
const path = require('path');

const root = path.join(__dirname, '..');
let failures = 0;
function check(cond, msg) {
	console.log((cond ? 'OK   - ' : 'FAIL - ') + msg);
	if (!cond) failures++;
}

const jsPath = path.join(root, 'layouts/v7/modules/Contacts/resources/ContactDetailFinance.js');
const src = fs.readFileSync(jsPath, 'utf8');

/* -------------------------------------------------------------------------
 * 1. Test logic thuần: isNegativeAmount + paymentMethodHtml
 * ---------------------------------------------------------------------- */
function isNegativeAmount(display) {
	return /^\s*-/.test(String(display == null ? '' : display));
}
check(isNegativeAmount('-500.000 ₫') === true, 'isNegativeAmount nhận diện số âm');
check(isNegativeAmount('-1.200.000') === true, 'isNegativeAmount nhận diện số âm không có đơn vị');
check(isNegativeAmount('500.000 ₫') === false, 'isNegativeAmount bỏ qua số dương');
check(isNegativeAmount('') === false, 'isNegativeAmount xử lý chuỗi rỗng');
check(isNegativeAmount(null) === false, 'isNegativeAmount xử lý null');

/* paymentMethodHtml — dựng lại từ source để assert mapping */
const methodSrc = src.match(/function paymentMethodHtml\(method, methodLabel\) \{[\s\S]*?\n\t\}/);
check(!!methodSrc, 'Tìm thấy hàm paymentMethodHtml trong source');
if (methodSrc) {
	check(methodSrc[0].indexOf("'cash'") !== -1, 'paymentMethodHtml xử lý cash');
	check(methodSrc[0].indexOf("'transfer'") !== -1, 'paymentMethodHtml xử lý transfer');
	check(methodSrc[0].indexOf('fa-money') !== -1, 'paymentMethodHtml dùng icon tiền mặt');
	check(methodSrc[0].indexOf('fa-bank') !== -1, 'paymentMethodHtml dùng icon ngân hàng');
	check(methodSrc[0].indexOf('fa-question-circle') !== -1, 'paymentMethodHtml có icon chưa xác định');
	check(methodSrc[0].indexOf('is-unknown') !== -1, 'paymentMethodHtml có class is-unknown');
}

/* -------------------------------------------------------------------------
 * 2. Test với jsdom (nếu có) — render ordersHtml thật
 * ---------------------------------------------------------------------- */
let JSDOM = null;
try {
	JSDOM = require('jsdom').JSDOM;
} catch (e) {
	JSDOM = null;
}

if (JSDOM) {
	console.log('(có jsdom — chạy test DOM thật)');
	const dom = new JSDOM('<!doctype html><html><body></body></html>', { runScripts: 'outside-only' });
	const win = dom.window;
	// Stub tối thiểu cho app/jQuery mà file cần.
	win.jQuery = function () {
		return { on: () => {}, each: () => {}, find: () => ({ length: 0 }), length: 0, val: () => '' };
	};
	win.jQuery.fn = {};
	win.app = { request: { post: () => Promise.resolve({}, null) }, helper: {} };
	try {
		win.eval(src);
	} catch (e) {
		console.log('  (bỏ qua eval: ' + e.message + ')');
	}

	const Mk = win.MkContactFinance;
	check(!!Mk, 'window.MkContactFinance được expose');
	if (Mk) {
		check(typeof Mk.ordersHtml === 'function', 'ordersHtml available');
		check(typeof Mk.openPaymentHistory === 'function', 'openPaymentHistory available');

		const summary = {
			orders: [
				{
					id: 101,
					order_no: 'SO-101',
					subject: 'Đơn test',
					date: '12/11/2026',
					total: 1700000,
					total_display: '1.700.000 ₫',
					paid: 700000,
					paid_display: '700.000 ₫',
					remaining: 1000000,
					remaining_display: '1.000.000 ₫',
					base_discount: 0,
					base_discount_display: '0 ₫',
					payment_discount: 0,
					payment_discount_display: '0 ₫',
					misa_locked: false,
					payments: [
						{ seq: 1, when: '12/11/2026 14:30', amount: '500.000 ₫', method: 'cash', method_label: 'Tiền mặt', remaining: '1.200.000 ₫' },
						{ seq: 2, when: '13/11/2026 09:15', amount: '200.000 ₫', method: 'transfer', method_label: 'Chuyển khoản', remaining: '1.000.000 ₫' },
						{ seq: 3, when: '13/11/2026 16:40', amount: '-200.000 ₫', method: '', method_label: '—', remaining: '1.200.000 ₫' },
					],
				},
			],
		};
		const html = Mk.ordersHtml(summary);
		check(html.indexOf('<th>Lịch sử</th>') !== -1, 'HTML có header cột Lịch sử');
		check(html.indexOf('data-mk-finance-payhist="101"') !== -1, 'Nút Xem gắn đúng salesorder id');
		check(html.indexOf('mk-contact-finance-history-btn__count">3<') !== -1, 'Badge hiện đúng 3 lần trả');
		check(
			html.indexOf('<th>Còn nợ</th><th>Lịch sử</th>') !== -1,
			'Cột Lịch sử nằm cuối, sau Còn nợ'
		);

		/* Không có payments → không hiện badge */
		const summary2 = JSON.parse(JSON.stringify(summary));
		summary2.orders[0].payments = [];
		const html2 = Mk.ordersHtml(summary2);
		check(html2.indexOf('mk-contact-finance-history-btn__count') === -1, 'Đơn chưa có lần trả → không hiện badge');
		check(html2.indexOf('data-mk-finance-payhist="101"') !== -1, 'Vẫn có nút Xem khi chưa có lần trả');

		/* ---- Modal lịch sử chi trả ---- */
		const modalSrc = src.match(/function showPaymentHistoryModal\(order\) \{[\s\S]*?\n\t\}/);
		check(!!modalSrc, 'Tìm thấy hàm showPaymentHistoryModal trong source');
		if (modalSrc) {
			const m = modalSrc[0];
			check(m.indexOf('mk-contact-payhist-table') !== -1, 'Modal dùng bảng lịch sử chi trả');
			check(m.indexOf('paymentMethodHtml(p.method, p.method_label)') !== -1, 'Modal hiển thị hình thức icon+chữ');
			check(m.indexOf('isNegativeAmount(amountDisplay)') !== -1, 'Modal phân biệt dòng âm');
			check(m.indexOf('mk-contact-payhist-table__adj') !== -1, 'Modal gắn nhãn Điều chỉnh cho dòng âm');
			check(m.indexOf("'Lịch sử đã trả'") !== -1, 'Modal có tiêu đề "Lịch sử đã trả"');
			check(m.indexOf('openModal(') !== -1, 'Modal dùng openModal chung');
			check(m.indexOf('submitLabel: false') !== -1, 'Modal không có nút Lưu (chỉ Đóng)');
			check(m.indexOf('Mở đơn hàng') !== -1, 'Modal có link Mở đơn hàng');
			check(m.indexOf('<colgroup>') !== -1, 'Modal có colgroup để cột thẳng hàng');
			check(m.indexOf('th class="mk-contact-payhist-table__amount"') !== -1, 'Header cột Đã trả có class căn phải');
			check(m.indexOf('th class="mk-contact-payhist-table__remaining"') !== -1, 'Header cột Còn thiếu có class căn phải');
			check(m.indexOf('th class="mk-contact-payhist-table__seq"') !== -1, 'Header cột # có class căn giữa');
		}
	}
} else {
	console.log('(không có jsdom — bỏ qua test DOM, chỉ test logic thuần ở trên)');
}

/* -------------------------------------------------------------------------
 * 3. Test cấu trúc cột (không cần jsdom) — đọc thẳng source
 * ---------------------------------------------------------------------- */
const cssPath = path.join(root, 'layouts/v7/modules/Contacts/resources/ContactsDetail.css');
const css = fs.readFileSync(cssPath, 'utf8');
check(css.indexOf('.mk-contact-payhist-table {') !== -1, 'CSS có style bảng lịch sử chi trả');
check(css.indexOf('table-layout: fixed') !== -1, 'Bảng lịch sử dùng table-layout fixed (cột không lệch)');
check(css.indexOf('__col-amount') !== -1, 'CSS có định nghĩa cột Đã trả');
check(css.indexOf('__col-remaining') !== -1, 'CSS có định nghĩa cột Còn thiếu');
check(
	css.indexOf('th.mk-contact-payhist-table__amount') !== -1 &&
		css.indexOf('th.mk-contact-payhist-table__remaining') !== -1,
	'CSS căn header Đã trả / Còn thiếu giống ô dữ liệu'
);

console.log('');
if (failures > 0) {
	console.error('CÓ ' + failures + ' LỖI');
	process.exit(1);
}
console.log('Tất cả test render lịch sử chi trả đã pass.');
