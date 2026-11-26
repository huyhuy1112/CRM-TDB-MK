<?php
/*+***********************************************************************************
 * E2E: Thêm tiền đã trả ở CHI TIẾT KHÁCH HÀNG (Contacts Finance)
 *      → verify lịch sử chi trả ghi đủ (số tiền / hình thức / ngày)
 *      → verify đồng bộ sang Đơn hàng (SalesOrder) + Trạng thái đơn hàng (Invoice)
 *
 *   php scripts/_test_payhist_e2e.php
 *
 * Tự dọn dẹp dữ liệu test khi xong.
 *************************************************************************************/
chdir(dirname(__DIR__));
error_reporting(E_ALL);
ini_set('display_errors', '1');
register_shutdown_function(function () {
	$e = error_get_last();
	if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
		fwrite(STDERR, "[FATAL] {$e['message']} @ {$e['file']}:{$e['line']}\n");
	}
});
require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig);
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');
require_once 'modules/Users/Users.php';
require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
require_once 'modules/SalesOrder/helpers/OrderMoney.php';
require_once 'modules/Contacts/models/FinanceService.php';

global $current_user;
$current_user = Users::getActiveAdminUser();
$db = PearDatabase::getInstance();

$pass = 0;
$fail = 0;
function ok($cond, $label, $extra = '') {
	global $pass, $fail;
	if ($cond) {
		$pass++;
		echo "  [PASS] $label\n";
	} else {
		$fail++;
		echo "  [FAIL] $label" . ($extra !== '' ? " -> {$extra}" : '') . "\n";
	}
}
function q($db, $sql, $params = array()) {
	$rs = $db->pquery($sql, $params);
	if (!$rs) { return array(); }
	$out = array();
	while ($row = $db->fetchByAssoc($rs)) { $out[] = array_change_key_case($row, CASE_LOWER); }
	return $out;
}
function lastId($table, $col) {
	global $db;
	$r = q($db, "SELECT {$col} FROM {$table} ORDER BY {$col} DESC LIMIT 1");
	return $r ? (int) $r[0][$col] : 0;
}
function makeCrmEntity($crmId, $setype) {
	global $db;
	$now = date('Y-m-d H:i:s');
	$db->pquery(
		'INSERT INTO vtiger_crmentity
		 (crmid, setype, smcreatorid, smownerid, modifiedby, createdtime, modifiedtime, version, presence, deleted, label)
		 VALUES (?, ?, 1, 1, 1, ?, ?, 1, 1, 0, ?)',
		array($crmId, $setype, $now, $now, $setype . ' MK Payhist')
	);
}

echo "=== E2E Lich su chi tra (Contacts Finance) ===\n\n";

/* --- Dọn rác test cũ (nếu có) --- */
$stale = q($db, "SELECT salesorderid FROM vtiger_salesorder WHERE salesorder_no LIKE 'MK-PAYHIST-%'");
foreach ($stale as $s) {
	$id = (int) $s['salesorderid'];
	$db->pquery('DELETE FROM vtiger_mk_so_payment WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_invoice WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($id));
	echo "[Cleanup] xoa don test cu SO#$id\n";
}

/* --- Setup: dùng ID trên max crmentity để không collide --- */
$base = lastId('vtiger_crmentity', 'crmid');
$contactId = $base + 1;
$soId = $base + 2;
$invoiceId = $base + 3;
$total = 1000000.0;

try {
	/* FK: vtiger_salesorder.salesorderid → vtiger_crmentity.crmid → phải tạo crmentity TRƯỚC. */
	makeCrmEntity($contactId, 'Contacts');
	makeCrmEntity($soId, 'SalesOrder');
	makeCrmEntity($invoiceId, 'Invoice');

	$db->pquery(
		'INSERT INTO vtiger_contactdetails (contactid, firstname, lastname, email, phone) VALUES (?, ?, ?, ?, ?)',
		array($contactId, 'MKPayhist', 'Test', 'mk.payhist@test.local', '0900000000')
	);

	$db->pquery(
		'INSERT INTO vtiger_salesorder
		 (salesorderid, subject, salesorder_no, currency_id, conversion_rate, total, subtotal,
		  received, discount_amount, discount_percent, s_h_amount, adjustment, sostatus, contactid, accountid)
		 VALUES (?, ?, ?, 1, 1, ?, ?, 0, 0, 0, 0, 0, ?, ?, NULL)',
		array($soId, 'MK Payhist E2E', 'MK-PAYHIST-' . $soId, $total, $total, 'Approved', $contactId)
	);
	$check = q($db, 'SELECT salesorderid, contactid, total FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
	echo "[Setup] insert SO -> " . (count($check) ? json_encode($check[0]) : 'THẤT BẠI') . "\n";

	$db->pquery(
		'INSERT INTO vtiger_invoice
		 (invoiceid, salesorderid, subject, currency_id, conversion_rate, total, subtotal,
		  received, discount_amount, discount_percent, s_h_amount, adjustment, invoicestatus, contactid)
		 VALUES (?, ?, ?, 1, 1, ?, ?, 0, 0, 0, 0, 0, ?, ?)',
		array($invoiceId, $soId, 'MK Payhist Invoice', $total, $total, 'Created', $contactId)
	);
} catch (Exception $e) {
	echo "[FATAL setup] " . $e->getMessage() . "\n";
	exit(1);
}
echo "[Setup] contact=$contactId so=$soId invoice=$invoiceId total=" . number_format($total) . "\n";

/* --- Buoc 1: tra 500.000 Tien mat --- */
echo "\n[Buoc 1] Contacts Finance -> update_order_paid 500.000 (Tien mat)\n";
$r1 = Contacts_FinanceService::updateOrderPaid($contactId, $soId, 500000.0, 'cash');
ok(isset($r1['received']) && abs($r1['received'] - 500000.0) < 1, 'setPaid tra ve received = 500.000');

/* --- Buoc 2: tra 800.000 (Chuyen khoan) --- */
echo "[Buoc 2] Contacts Finance -> update_order_paid 800.000 (Chuyen khoan)\n";
$r2 = Contacts_FinanceService::updateOrderPaid($contactId, $soId, 800000.0, 'transfer');
ok(isset($r2['received']) && abs($r2['received'] - 800000.0) < 1, 'setPaid tra ve received = 800.000');

/* --- Buoc 3: giam con 600.000 (dong am) --- */
echo "[Buoc 3] Contacts Finance -> update_order_paid 600.000 (giam -> dong am)\n";
$r3 = Contacts_FinanceService::updateOrderPaid($contactId, $soId, 600000.0, 'cash');
ok(isset($r3['received']) && abs($r3['received'] - 600000.0) < 1, 'setPaid tra ve received = 600.000');

/* --- Verify ledger --- */
echo "\n[Verify] Lich su chi tra (vtiger_mk_so_payment)\n";
$h = SalesOrder_PaymentLedger_Helper::listForOrder($soId);
$rows = $h['rows'];
ok(count($rows) >= 3, 'Ledger co >= 3 dong lich su', 'co ' . count($rows));

$sum = 0.0;
$methods = array();
$hasNeg = false;
foreach ($rows as $r) {
	/* amount là chuỗi đã format (vd "500.000" hoặc "-200.000") → parse bỏ dấu phân tách nghìn. */
	$raw = str_replace(array(' ', '.', ','), '', (string) $r['amount']);
	$sum += (float) $raw;
	$methods[] = $r['method'];
	if ((float) $raw < -0.5) { $hasNeg = true; }
	echo sprintf("     #%s %-20s method=%-9s amount=%-14s remaining=%s\n",
		$r['seq'], $r['when'], $r['method'] === '' ? '(chua xac dinh)' : $r['method'], $r['amount'], $r['remaining']);
}
ok(abs($sum - 600000.0) < 1, 'Tong ledger = 600.000 (khop so da tra)', 'thuc te ' . $sum);
ok(in_array('cash', $methods, true), 'Ledger co hinh thuc "cash" (Tien mat)');
ok(in_array('transfer', $methods, true), 'Ledger co hinh thuc "transfer" (Chuyen khoan)');
ok($hasNeg, 'Ledger co dong am (dieu chinh giam so da tra)');

/* --- Verify FinanceService -> UI --- */
echo "\n[Verify] Contacts Finance -> getOrderDetail tra 'payments' cho UI\n";
$detail = Contacts_FinanceService::getOrderDetail($contactId, $soId);
ok($detail !== null, 'getOrderDetail tra ve don');
if ($detail !== null) {
	ok(isset($detail['payments']) && is_array($detail['payments']), 'Don co truong "payments"');
	ok(count($detail['payments']) === count($rows), 'So dong payments khop ledger');
	if (!empty($detail['payments'])) {
		$first = $detail['payments'][0];
		ok(isset($first['when']) && $first['when'] !== '', 'Dong lich su co "when" (ngay)');
		ok(isset($first['amount']) && $first['amount'] !== '', 'Dong lich su co "amount" (so tien)');
		ok(isset($first['method_label']), 'Dong lich su co "method_label" (hinh thuc)');
	}
	ok(abs((float) $detail['paid'] - 600000.0) < 1, 'Don hien thi paid = 600.000');
}

/* --- Verify Invoice --- */
echo "\n[Verify] Dong bo sang Trang thai don hang (Invoice)\n";
$rs = q($db, 'SELECT received, balance FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
$invReceived = (float) ($rs[0]['received'] ?? 0);
$invBalance = (float) ($rs[0]['balance'] ?? 0);
ok(abs($invReceived - 600000.0) < 1, 'Invoice.received = 600.000 (dong bo)', 'thuc te ' . $invReceived);
ok(abs($invBalance - 400000.0) < 1, 'Invoice.balance = 400.000 (con no)', 'thuc te ' . $invBalance);

$rs = q($db, 'SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
$invSoId = (int) ($rs[0]['salesorderid'] ?? 0);
ok($invSoId === $soId, 'Invoice tro ve dung don goc (salesorderid=' . $soId . ')');
$history = SalesOrder_PaymentLedger_Helper::listForOrder($invSoId);
ok(!empty($history['rows']), 'Invoice PaymentHistory se tra ' . count($history['rows']) . ' dong lich su');

/* --- Cleanup --- */
echo "\n[Cleanup] Xoa du lieu test\n";
$db->pquery('DELETE FROM vtiger_mk_so_payment WHERE salesorderid = ?', array($soId));
$db->pquery('DELETE FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
$db->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
$db->pquery('DELETE FROM vtiger_contactdetails WHERE contactid = ?', array($contactId));
$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid IN (?, ?, ?)', array($soId, $invoiceId, $contactId));

$r = q($db, 'SELECT COUNT(*) AS n FROM vtiger_mk_so_payment WHERE salesorderid = ?', array($soId));
ok((int) ($r[0]['n'] ?? -1) === 0, 'Da xoa sach ledger test');
$r = q($db, 'SELECT COUNT(*) AS n FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
ok((int) ($r[0]['n'] ?? -1) === 0, 'Da xoa sach don test');
$r = q($db, 'SELECT COUNT(*) AS n FROM vtiger_contactdetails WHERE contactid = ?', array($contactId));
ok((int) ($r[0]['n'] ?? -1) === 0, 'Da xoa sach khach test');
$r = q($db, 'SELECT COUNT(*) AS n FROM vtiger_crmentity WHERE crmid IN (?, ?, ?)', array($soId, $invoiceId, $contactId));
ok((int) ($r[0]['n'] ?? -1) === 0, 'Da xoa sach crmentity test');
echo "[Cleanup] contact=$contactId so=$soId invoice=$invoiceId da xoa\n";

echo "\n=== KET QUA: {$pass} pass / {$fail} fail ===\n";
if ($fail > 0) { exit(1); }
