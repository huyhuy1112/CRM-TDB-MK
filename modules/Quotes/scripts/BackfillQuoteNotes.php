<?php
/*+***********************************************************************************
 * Backfill ghi chú Báo giá → Đơn hàng → Trạng thái đơn hàng → Phiếu xuất kho.
 *
 * Dùng khi ghi chú đã nhập ở Báo giá (terms_conditions) nhưng chưa được đồng bộ
 * sang đơn hàng (mk_list_note / description) nên bị mất khi in phiếu.
 *
 * Chạy: php modules/Quotes/scripts/BackfillQuoteNotes.php
 *************************************************************************************/

if (!defined('VTIGER_ROOT_PATH')) {
	define('VTIGER_ROOT_PATH', dirname(dirname(dirname(dirname(__FILE__)))));
}

require_once VTIGER_ROOT_PATH . '/include/main/WebUI.php';

require_once 'modules/Invoice/helpers/OrderNotes.php';

$db = PearDatabase::getInstance();

$rs = $db->pquery(
	'SELECT so.salesorderid, so.quoteid, so.salesorder_no
	 FROM vtiger_salesorder so
	 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
	 WHERE so.quoteid > 0'
);

if (!$rs || $db->num_rows($rs) < 1) {
	echo "Không có đơn hàng nào liên kết với báo giá.\n";
	exit(0);
}

$updated = 0;
$skipped = 0;
$total = $db->num_rows($rs);

for ($i = 0; $i < $total; $i++) {
	$soId = (int) $db->query_result($rs, $i, 'salesorderid');
	$quoteId = (int) $db->query_result($rs, $i, 'quoteid');
	$soNo = (string) $db->query_result($rs, $i, 'salesorder_no');

	// Ghi chú hiện tại của đơn hàng — không ghi đè nếu đã có.
	$current = Invoice_OrderNotes_Helper::loadSalesOrderNote($soId);
	if (trim($current) !== '') {
		$skipped++;
		continue;
	}

	$note = Invoice_OrderNotes_Helper::loadQuoteNote($quoteId);
	if (trim($note) === '') {
		$skipped++;
		continue;
	}

	Invoice_OrderNotes_Helper::saveSalesOrderNote($soId, $note);
	$updated++;
	echo "[{$updated}] Đơn hàng {$soNo} (#{$soId}) ← báo giá #{$quoteId}: " . mb_substr($note, 0, 60) . "\n";
}

echo "----\nHoàn tất: {$updated} đơn hàng được cập nhật, {$skipped} bỏ qua.\n";
