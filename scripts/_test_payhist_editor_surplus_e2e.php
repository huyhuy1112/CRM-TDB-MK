<?php
/*+***********************************************************************************
 * E2E: Lịch sử chi trả — (1) Người nhập/người chỉnh sửa, (2) Tiền khách chuyển dư.
 *
 *   php scripts/_test_payhist_editor_surplus_e2e.php
 *
 * Tự dọn dẹp dữ liệu test khi xong.
 *************************************************************************************/
chdir(dirname(__DIR__));
error_reporting(E_ALL);
ini_set('display_errors', '1');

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
require_once 'modules/Accounts/models/FinanceService.php';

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
		array($crmId, $setype, $now, $now, $setype . ' MK PayhistEditorSurplus')
	);
}

echo "=== E2E Lich su chi tra: Nguoi nhap + Tien chuyen du ===\n\n";

/* --- Dọn rác test cũ --- */
$stale = q($db, "SELECT salesorderid FROM vtiger_salesorder WHERE salesorder_no LIKE 'MK-PHES-%'");
foreach ($stale as $s) {
	$id = (int) $s['salesorderid'];
	$db->pquery('DELETE FROM vtiger_mk_so_payment WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_invoice WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($id));
	echo "[Cleanup] xoa don test cu SO#$id\n";
}

/* --- Setup --- */
$base = lastId('vtiger_crmentity', 'crmid');
$contactId = $base + 1;
$soId = $base + 2;
$invoiceId = $base + 3;
$total = 1000000.0;

try {
	makeCrmEntity($contactId, 'Contacts');
	makeCrmEntity($soId, 'SalesOrder');
	makeCrmEntity($invoiceId, 'Invoice');

	$db->pquery(
		'INSERT INTO vtiger_contactdetails (contactid, firstname, lastname, email, phone) VALUES (?, ?, ?, ?, ?)',
		array($contactId, 'MKPayhistES', 'Test', 'mk.payhistes@test.local', '0900000000')
	);
	$db->pquery(
		'INSERT INTO vtiger_salesorder
		 (salesorderid, subject, salesorder_no, currency_id, conversion_rate, total, subtotal,
		  received, discount_amount, discount_percent, s_h_amount, adjustment, sostatus, contactid, accountid)
		 VALUES (?, ?, ?, 1, 1, ?, ?, 0, 0, 0, 0, 0, ?, ?, NULL)',
		array($soId, 'MK Payhist Editor Surplus', 'MK-PHES-' . $soId, $total, $total, 'Approved', $contactId)
	);
	$db->pquery(
		'INSERT INTO vtiger_invoice
		 (invoiceid, salesorderid, subject, currency_id, conversion_rate, total, subtotal,
		  received, discount_amount, discount_percent, s_h_amount, adjustment, invoicestatus, contactid)
		 VALUES (?, ?, ?, 1, 1, ?, ?, 0, 0, 0, 0, 0, ?, ?)',
		array($invoiceId, $soId, 'MK Payhist ES Invoice', $total, $total, 'Created', $contactId)
	);
} catch (Exception $e) {
	echo "[FATAL setup] " . $e->getMessage() . "\n";
	exit(1);
}
echo "[Setup] contact=$contactId so=$soId invoice=$invoiceId total=" . number_format($total) . "\n";

/* =====================================================================
 * PHẦN 1: Schema row_type
 * ================================================================== */
echo "\n[Phan 1] Schema bang sổ cái (row_type)\n";
SalesOrder_PaymentLedger_Helper::ensureTable();
$cols = array();
foreach (q($db, "SHOW COLUMNS FROM vtiger_mk_so_payment") as $c) {
	$cols[] = $c['field'];
}
ok(in_array('row_type', $cols, true), 'Da co cot row_type trong vtiger_mk_so_payment', implode(',', $cols));
ok(in_array('userid', $cols, true), 'Da co cot userid trong vtiger_mk_so_payment');
ok(in_array('payment_method', $cols, true), 'Da co cot payment_method trong vtiger_mk_so_payment');

$def = q($db, "SHOW COLUMNS FROM vtiger_mk_so_payment LIKE 'row_type'");
ok(!empty($def) && stripos((string) $def[0]['default'], 'payment') !== false,
	'row_type mac dinh = "payment"', !empty($def) ? (string) $def[0]['default'] : 'khong co');

/* =====================================================================
 * PHẦN 2: Người nhập được ghi và hiển thị
 * ================================================================== */
echo "\n[Phan 2] Nguoi nhap duoc ghi va hien thi\n";
$adminId = (int) $current_user->id;
ok($adminId > 0, 'Co user dang dang nhap (id=' . $adminId . ')');

Contacts_FinanceService::updateOrderPaid($contactId, $soId, 400000.0, 'cash');

$h = SalesOrder_PaymentLedger_Helper::listForOrder($soId);
$rows = $h['rows'];
ok(count($rows) === 1, 'Ledger co 1 dong sau lan tra 400.000', 'co ' . count($rows));

$row = $rows[0];
ok(isset($row['editor']), 'Dong ledger co truong "editor" (ten nguoi nhap)');
ok((int) $row['editor_id'] === $adminId, 'editor_id = user dang nhap', 'thuc te ' . $row['editor_id']);
ok(!empty($row['editor']) && $row['editor'] !== '—', 'Ten nguoi nhap khong rong', (string) $row['editor']);
ok(!empty($row['editor_initial']), 'Co chu cai dau (avatar)', (string) $row['editor_initial']);
ok(mb_strlen((string) $row['editor_initial']) === 1, 'editor_initial dung 1 ky tu', (string) $row['editor_initial']);
ok(!empty($row['editor_title']), 'Co tooltip (editor_title)', (string) $row['editor_title']);
ok(isset($row['row_type']) && $row['row_type'] === 'payment', 'Dong nay la row_type=payment', (string) $row['row_type']);
ok((int) $row['is_surplus'] === 0, 'is_surplus = 0');

/* Lay ten that tu DB de doi chieu */
$dbUser = q($db, 'SELECT userlabel FROM vtiger_users WHERE id = ?', array($adminId));
$expectedLabel = $dbUser ? trim((string) $dbUser[0]['userlabel']) : '';
if ($expectedLabel === '') {
	$dbUser = q($db, 'SELECT first_name, last_name FROM vtiger_users WHERE id = ?', array($adminId));
	$expectedLabel = trim((string) ($dbUser[0]['first_name'] ?? '') . ' ' . (string) ($dbUser[0]['last_name'] ?? ''));
}
ok($row['editor'] === $expectedLabel, 'Ten nguoi nhap khop DB', 'ledger="' . $row['editor'] . '" db="' . $expectedLabel . '"');

/* =====================================================================
 * PHẦN 3: Tiền chuyển dư khi khách trả nhiều hơn tổng tiền đơn
 * ================================================================== */
echo "\n[Phan 3] Khach chuyen du (tra nhieu hon tong tien don)\n";
$r = Contacts_FinanceService::updateOrderPaid($contactId, $soId, 1300000.0, 'transfer');
ok(abs((float) $r['received'] - $total) < 1, 'SO.received duoc cap o tong tien don = 1.000.000', 'thuc te ' . $r['received']);
ok(abs((float) $r['balance']) < 1, 'SO.balance = 0 (da tra du)', 'thuc te ' . $r['balance']);
ok(isset($r['surplus']) && abs((float) $r['surplus'] - 300000.0) < 1, 'setPaid tra ve surplus = 300.000', 'thuc te ' . ($r['surplus'] ?? 'null'));

/* SO.received trong DB khong duoc vuot tong tien (an toan MISA/Invoice) */
$soRow = q($db, 'SELECT received, balance FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
ok(abs((float) $soRow[0]['received'] - $total) < 1, 'DB: salesorder.received = 1.000.000 (khong vuot total)', (string) $soRow[0]['received']);
$invRow = q($db, 'SELECT received, balance FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
ok(abs((float) $invRow[0]['received'] - $total) < 1, 'DB: invoice.received = 1.000.000 (khong vuot total)', (string) $invRow[0]['received']);

$h = SalesOrder_PaymentLedger_Helper::listForOrder($soId);
$rows = $h['rows'];
$surplusRows = 0;
$paymentSum = 0.0;
$surplusSum = 0.0;
foreach ($rows as $rr) {
	if ((int) $rr['is_surplus'] === 1) {
		$surplusRows++;
		$surplusSum += (float) $rr['amount_raw'];
	} else {
		$paymentSum += (float) $rr['amount_raw'];
	}
}
ok($surplusRows === 1, 'Ledger co 1 dong surplus', 'co ' . $surplusRows);
ok(abs($surplusSum - 300000.0) < 1, 'Tong dong surplus = 300.000', 'thuc te ' . $surplusSum);
ok(abs($paymentSum - $total) < 1, 'Tong dong payment = 1.000.000 (khop so da tra)', 'thuc te ' . $paymentSum);
ok(abs((float) $h['surplus'] - 300000.0) < 1, 'listForOrder tra surplus = 300.000', 'thuc te ' . $h['surplus']);
ok(!empty($h['surplus_display']), 'Co surplus_display', (string) $h['surplus_display']);

/* Dòng surplus phải có editor riêng (người nhập dòng dư) */
foreach ($rows as $rr) {
	if ((int) $rr['is_surplus'] === 1) {
		ok((int) $rr['editor_id'] === $adminId, 'Dong surplus cung ghi nguoi nhap');
		ok($rr['row_type'] === 'surplus', 'row_type cua dong surplus = "surplus"');
	}
}

/* =====================================================================
 * PHẦN 4: Giảm số đã trả → phần dư bị bù lại (dòng âm)
 * ================================================================== */
echo "\n[Phan 4] Giam so da tra -> phan du bi bu lai\n";
Contacts_FinanceService::updateOrderPaid($contactId, $soId, 900000.0, 'cash');
$h = SalesOrder_PaymentLedger_Helper::listForOrder($soId);
ok(abs((float) $h['surplus']) < 1, 'Sau khi giam, surplus = 0', 'thuc te ' . $h['surplus']);
$soRow = q($db, 'SELECT received FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
ok(abs((float) $soRow[0]['received'] - 900000.0) < 1, 'DB: salesorder.received = 900.000', (string) $soRow[0]['received']);
$negSurplus = false;
foreach ($h['rows'] as $rr) {
	if ((int) $rr['is_surplus'] === 1 && (float) $rr['amount_raw'] < 0) { $negSurplus = true; }
}
ok($negSurplus, 'Co dong surplus am (bu lai phan du da co)');

/* =====================================================================
 * PHẦN 5: FinanceService trả về surplus cho UI
 * ================================================================== */
echo "\n[Phan 5] FinanceService -> du lieu cho UI\n";
Contacts_FinanceService::updateOrderPaid($contactId, $soId, 1250000.0, 'transfer');
$detail = Contacts_FinanceService::getOrderDetail($contactId, $soId);
ok($detail !== null, 'getOrderDetail tra ve don');
if ($detail !== null) {
	ok(isset($detail['surplus']), 'Don co truong "surplus"');
	ok(abs((float) $detail['surplus'] - 250000.0) < 1, 'surplus = 250.000', 'thuc te ' . ($detail['surplus'] ?? 'null'));
	ok(!empty($detail['surplus_display']), 'Don co "surplus_display"');
	ok(isset($detail['payments']) && count($detail['payments']) > 0, 'Don co danh sach payments');
	$first = $detail['payments'][0];
	ok(isset($first['editor']), 'Dong payments co "editor"');
	ok(isset($first['is_surplus']), 'Dong payments co "is_surplus"');
	ok(isset($first['row_type']), 'Dong payments co "row_type"');
}
$summary = Contacts_FinanceService::getSummary($contactId);
ok(isset($summary['surplus']), 'Summary co truong "surplus"');
ok(abs((float) $summary['surplus'] - 250000.0) < 1, 'Summary surplus = 250.000', 'thuc te ' . ($summary['surplus'] ?? 'null'));
ok(!empty($summary['surplus_display']), 'Summary co "surplus_display"');

/* =====================================================================
 * PHẦN 6: Backfill dữ liệu cũ → userid = 0 (không gán nhầm)
 * ================================================================== */
echo "\n[Phan 6] Backfill du lieu cu khong gan nham nguoi nhap\n";
$so2Id = $base + 10;
makeCrmEntity($so2Id, 'SalesOrder');
$db->pquery(
	'INSERT INTO vtiger_salesorder
	 (salesorderid, subject, salesorder_no, currency_id, conversion_rate, total, subtotal,
	  received, discount_amount, discount_percent, s_h_amount, adjustment, sostatus, contactid, accountid)
	 VALUES (?, ?, ?, 1, 1, ?, ?, ?, 0, 0, 0, 0, ?, ?, NULL)',
	array($so2Id, 'MK Payhist Backfill', 'MK-PHES-' . $so2Id, $total, $total, 500000.0, 'Approved', $contactId)
);
$h2 = SalesOrder_PaymentLedger_Helper::listForOrder($so2Id);
ok(count($h2['rows']) === 1, 'Don cu co 1 dong backfill', 'co ' . count($h2['rows']));
if (!empty($h2['rows'])) {
	ok((int) $h2['rows'][0]['editor_id'] === 0, 'Backfill co userid = 0 (khong gan nham)', 'thuc te ' . $h2['rows'][0]['editor_id']);
	ok($h2['rows'][0]['editor'] === '—', 'Backfill hien thi "—" (khong ro nguoi nhap)', (string) $h2['rows'][0]['editor']);
}

/* =====================================================================
 * PHẦN 7: Accounts FinanceService dùng chung helper (không lỗi)
 * ================================================================== */
echo "\n[Phan 7] Accounts FinanceService hoat dong khong loi\n";
$accSummary = Accounts_FinanceService::getSummary(0);
ok(is_array($accSummary), 'Accounts getSummary(0) tra ve mang');
ok(isset($accSummary['surplus']), 'Accounts summary co truong "surplus"');
ok(array_key_exists('surplus_display', $accSummary), 'Accounts summary co "surplus_display"');
$accOrders = Accounts_FinanceService::getOrders(0);
ok(is_array($accOrders), 'Accounts getOrders(0) tra ve mang');

/* =====================================================================
 * Cleanup
 * ================================================================== */
echo "\n[Cleanup] Xoa du lieu test\n";
foreach (array($soId, $so2Id) as $sid) {
	$db->pquery('DELETE FROM vtiger_mk_so_payment WHERE salesorderid = ?', array($sid));
	$db->pquery('DELETE FROM vtiger_invoice WHERE salesorderid = ?', array($sid));
	$db->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($sid));
	$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($sid));
}
$db->pquery('DELETE FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
$db->pquery('DELETE FROM vtiger_contactdetails WHERE contactid = ?', array($contactId));
$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid IN (?, ?, ?)', array($soId, $invoiceId, $contactId));

$r = q($db, 'SELECT COUNT(*) AS n FROM vtiger_mk_so_payment WHERE salesorderid IN (?, ?)', array($soId, $so2Id));
ok((int) ($r[0]['n'] ?? -1) === 0, 'Da xoa sach ledger test');
$r = q($db, 'SELECT COUNT(*) AS n FROM vtiger_salesorder WHERE salesorderid IN (?, ?)', array($soId, $so2Id));
ok((int) ($r[0]['n'] ?? -1) === 0, 'Da xoa sach don test');
$r = q($db, 'SELECT COUNT(*) AS n FROM vtiger_contactdetails WHERE contactid = ?', array($contactId));
ok((int) ($r[0]['n'] ?? -1) === 0, 'Da xoa sach khach test');
echo "[Cleanup] contact=$contactId so=$soId so2=$so2Id invoice=$invoiceId da xoa\n";

echo "\n=== KET QUA: {$pass} pass / {$fail} fail ===\n";
if ($fail > 0) { exit(1); }
