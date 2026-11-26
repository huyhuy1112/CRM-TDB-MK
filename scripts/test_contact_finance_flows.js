/*+***********************************************************************************
 * Kiểm tra các luồng JS/PHP connect với nhau (static wiring).
 * node scripts/test_contact_finance_flows.js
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
function read(rel) {
	return fs.readFileSync(path.join(root, rel), 'utf8');
}

const financeJs = read('layouts/v7/modules/Contacts/resources/ContactDetailFinance.js');
const commerceJs = read('layouts/v7/modules/Contacts/resources/ContactDetailCommerce.js');
const detailJs = read('layouts/v7/modules/Contacts/resources/ContactsDetail.js');
const tpl = read('layouts/v7/modules/Contacts/SummaryViewWidgets.tpl');
const pre = read('layouts/v7/modules/Contacts/DetailViewPreProcess.tpl');
const detailPhp = read('modules/Contacts/views/Detail.php');
const apiPhp = read('modules/Contacts/actions/FinanceApi.php');
const svcPhp = read('modules/Contacts/models/FinanceService.php');
const infoPhp = read('modules/Contacts/models/DetailInfoService.php');

/* 1. Script load order */
check(pre.indexOf('ContactDetailCommerce.js') !== -1, 'PreProcess load ContactDetailCommerce.js');
check(pre.indexOf('ContactDetailFinance.js') !== -1, 'PreProcess load ContactDetailFinance.js');
const commercePos = pre.indexOf('ContactDetailCommerce.js');
const financePos = pre.indexOf('ContactDetailFinance.js');
check(commercePos < financePos, 'Commerce load trước Finance (Finance expose openOrderPopup)');

/* 2. Commerce → Finance popup */
check(commerceJs.indexOf('window.MkContactFinance.openOrderPopup') !== -1, 'Commerce gọi MkContactFinance.openOrderPopup');
check(financeJs.indexOf('window.MkContactFinance.openOrderPopup = openOrderPopup') !== -1, 'Finance expose openOrderPopup');
check(financeJs.indexOf("mode: 'order_detail'") !== -1, 'Finance popup gọi API order_detail');

/* 3. Finance → Commerce refresh sau CK / điều chỉnh nợ */
check(financeJs.indexOf('mkContactRefreshPurchaseHistory') !== -1, 'Finance refresh commerce sau đổi CK/nợ');
check(commerceJs.indexOf('window.mkContactRefreshPurchaseHistory = refreshPurchaseHistory') !== -1, 'Commerce expose refreshPurchaseHistory');

/* 4. Commerce → Finance refresh sau link đơn */
check(commerceJs.indexOf('mkContactRefreshFinance') !== -1, 'Commerce refresh finance sau link đơn');
check(financeJs.indexOf('window.mkContactRefreshFinance = loadSummary') !== -1, 'Finance expose mkContactRefreshFinance');

/* 5. Lane Tài chính */
check(tpl.indexOf('data-mk-contact-lane="finance"') !== -1, 'Tpl có tab Tài chính');
check(tpl.indexOf('data-mk-finance-summary="1"') !== -1, 'Tpl có vùng summary công nợ');
check(tpl.indexOf('data-mk-finance-action="discount"') !== -1, 'Tpl có nút Chiết khấu thanh toán');
check(tpl.indexOf('data-mk-finance-action="adjust"') !== -1, 'Tpl có nút Điều chỉnh nợ');
check(tpl.indexOf('mk-contact-finance-toolbar') !== -1, 'Tpl có toolbar riêng cho nút CK');
check(tpl.indexOf('mk-contact-detail-card--info') !== -1, 'Tpl có card Thông tin chi tiết');
check(tpl.indexOf('data-mk-contact-lane="materials"') === -1, 'UI không còn tab Nguyên liệu');
check(tpl.indexOf('data-mk-contact-lane="franchise"') === -1, 'UI không còn tab Nhượng quyền');
check(detailJs.indexOf('activateContactLane') !== -1, 'ContactsDetail.js có lane switcher');
check(financeJs.indexOf('ensureFinanceToolbar') !== -1, 'Finance JS có failsafe inject nút CK');
check(financeJs.indexOf('data-mk-contact-lane') !== -1, 'Finance lắng nghe chuyển tab Tài chính');

/* 6. Backend wiring */
check(detailPhp.indexOf('DetailInfoService') !== -1, 'Detail.php gán DetailInfoService');
check(svcPhp.indexOf('class Contacts_FinanceService') !== -1, 'FinanceService class tồn tại');
check(apiPhp.indexOf("'apply_discount'") !== -1, 'FinanceApi có apply_discount');
check(apiPhp.indexOf("'adjust_debt'") !== -1, 'FinanceApi có adjust_debt');
check(apiPhp.indexOf("'order_detail'") !== -1, 'FinanceApi có order_detail');
check(apiPhp.indexOf("'update_order_paid'") !== -1, 'FinanceApi có update_order_paid');
check(apiPhp.indexOf("'update_order_discount'") !== -1, 'FinanceApi có update_order_discount');
check(svcPhp.indexOf('applyPaymentDiscount') !== -1, 'FinanceService có applyPaymentDiscount');
check(svcPhp.indexOf('updateOrderPaid') !== -1, 'FinanceService có updateOrderPaid');
check(svcPhp.indexOf('updateOrderDiscount') !== -1, 'FinanceService có updateOrderDiscount');
check(svcPhp.indexOf('adjustDebt') !== -1, 'FinanceService có adjustDebt');
check(svcPhp.indexOf('inv_received') !== -1, 'FinanceService đọc Invoice.received (heal SO stale)');
check(svcPhp.indexOf('misa_locked') !== -1, 'FinanceService trả misa_locked');
check(infoPhp.indexOf('columnExists') !== -1, 'DetailInfoService check cột profile an toàn');
check(infoPhp.indexOf('tagLabelList') !== -1, 'DetailInfoService count lớp học đúng kiểu array');

const orderMoney = read('modules/SalesOrder/helpers/OrderMoney.php');
check(orderMoney.indexOf('class SalesOrder_OrderMoney_Helper') !== -1, 'OrderMoney helper tồn tại');
check(orderMoney.indexOf('function setPaid') !== -1, 'OrderMoney có setPaid');
check(orderMoney.indexOf('function applyPaymentDiscountDelta') !== -1, 'OrderMoney có applyPaymentDiscountDelta');
check(orderMoney.indexOf('function syncPaidFromInvoice') !== -1, 'OrderMoney có syncPaidFromInvoice');
check(orderMoney.indexOf('function isMisaLocked') !== -1, 'OrderMoney có isMisaLocked');

const followUp = read('modules/Invoice/actions/PaymentFollowUp.php');
check(followUp.indexOf('OrderMoney') !== -1, 'PaymentFollowUp dùng OrderMoney');
const invHandler = read('modules/Invoice/InvoiceHandler.php');
check(invHandler.indexOf('syncPaidFromInvoice') !== -1, 'InvoiceHandler gọi syncPaidFromInvoice');
const soSave = read('modules/SalesOrder/actions/SaveAjax.php');
check(soSave.indexOf('pushMoneyDownstream') !== -1, 'SalesOrder SaveAjax pushMoneyDownstream');

/* 7. Error recovery UI */
check(financeJs.indexOf('data-mk-finance-action="reload"') !== -1, 'Có nút Thử lại khi lỗi tải');
check(financeJs.indexOf("removeAttribute('data-mk-finance-loaded')") !== -1, 'Lỗi tải → clear loaded để retry');

/* 8. Cap CK theo remaining (OrderMoney) */
check(orderMoney.indexOf('$maxDelta') !== -1, 'CK thanh toán bị cap theo remaining trong OrderMoney');

/* 9. Inline edit wiring */
check(financeJs.indexOf("update_order_paid") !== -1, 'JS gọi update_order_paid');
check(financeJs.indexOf("update_order_discount") !== -1, 'JS gọi update_order_discount');
check(financeJs.indexOf('startInlineEdit') !== -1, 'JS có startInlineEdit');
check(financeJs.indexOf('data-mk-finance-edit') !== -1, 'JS render ô editable');
/* Cache bump: version hiện tại của ContactDetailFinance.js + ContactsDetail.css trong DetailViewPreProcess.
   Dùng regex để không vỡ mỗi lần bump version. */
const financeAssetVersion = (pre.match(/ContactDetailFinance\.js'[^>]*?mk_v=([0-9_a-z]+)/) || [])[1];
const cssAssetVersion = (pre.match(/ContactsDetail\.css'[^>]*?mk_v=([0-9_a-z]+)/) || [])[1];
check(!!financeAssetVersion, 'DetailViewPreProcess có cache-bump cho ContactDetailFinance.js');
check(!!cssAssetVersion, 'DetailViewPreProcess có cache-bump cho ContactsDetail.css');
check(
	!!financeAssetVersion && !!cssAssetVersion && financeAssetVersion === cssAssetVersion,
	'Cache bump đồng bộ giữa JS và CSS (payhist_v4)',
	`js=${financeAssetVersion} css=${cssAssetVersion}`
);

/* 10. Cột "Lịch sử" + nút "Xem" + modal lịch sử chi trả */
check(financeJs.indexOf('data-mk-finance-payhist') !== -1, 'JS có attribute data-mk-finance-payhist (nút Xem)');
check(financeJs.indexOf('mk-contact-finance-history-btn') !== -1, 'JS render nút Xem trong cột Lịch sử');
check(financeJs.indexOf('openPaymentHistory') !== -1, 'JS có hàm openPaymentHistory');
check(financeJs.indexOf('showPaymentHistoryModal') !== -1, 'JS có modal lịch sử chi trả');
check(financeJs.indexOf("mode: 'order_detail'") !== -1, 'Modal lịch sử gọi API order_detail');
check(financeJs.indexOf('<th>Lịch sử</th>') !== -1, 'Bảng Lịch sử đặt hàng có cột Lịch sử ở cuối');
check(financeJs.indexOf('paymentMethodHtml') !== -1, 'JS có helper hiển thị hình thức thanh toán');
check(financeJs.indexOf('is-cash') !== -1 && financeJs.indexOf('is-transfer') !== -1, 'Hình thức có icon cash/transfer');
check(financeJs.indexOf('isNegativeAmount') !== -1, 'JS phân biệt dòng lịch sử âm (điều chỉnh)');
check(financeJs.indexOf('mk-contact-payhist-table__adj') !== -1, 'Dòng âm có nhãn Điều chỉnh');
check(financeJs.indexOf('mk-contact-finance-history-btn__count') !== -1, 'Nút Xem hiện badge số lần trả');
check(
  financeJs.indexOf('<th>Còn nợ</th><th>Lịch sử</th>') !== -1,
  'Cột Lịch sử nằm SAU cột Còn nợ (cuối bảng)'
);
const detailCss = read('layouts/v7/modules/Contacts/resources/ContactsDetail.css');
check(detailCss.indexOf('.mk-contact-finance-history-btn') !== -1, 'CSS có style nút Xem');
check(detailCss.indexOf('.mk-contact-payhist-method') !== -1, 'CSS có style hình thức thanh toán');
check(detailCss.indexOf('.mk-contact-payhist-table__amount.is-negative') !== -1, 'CSS có style dòng âm màu đỏ');
check(detailCss.indexOf('.mk-contact-payhist-table__adj') !== -1, 'CSS có style nhãn Điều chỉnh');

console.log('');
if (failures > 0) {
	console.error('CÓ ' + failures + ' LỖI');
	process.exit(1);
}
console.log('Tất cả test flow connection đã pass.');
