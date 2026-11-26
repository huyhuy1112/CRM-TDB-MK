<?php
/*+***********************************************************************************
 * E2E: Trang chi tiết "Danh sách chủ quán" (Accounts) — 2 lane:
 *   1) Thông tin chủ quán (Accounts_DetailInfoService)
 *   2) Tài chính & Công nợ (Accounts_FinanceService + Accounts_FinanceApi_Action)
 *
 *   php scripts/_test_accounts_detail_e2e.php
 *
 * Tự tạo dữ liệu test (account + salesorder) và dọn dẹp khi xong.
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
if (isset($dbconfig) && is_array($dbconfig)) {
	$host = (string) $dbconfig['db_server'];
	if ($host === 'db' || $host === 'mysql') {
		$dbconfig['db_server'] = '127.0.0.1';
		$dbconfig['db_port'] = ':3307';
		$dbconfig['db_hostname'] = '127.0.0.1:3307';
	}
}
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');
require_once 'modules/Users/Users.php';
require_once 'modules/Accounts/models/DetailInfoService.php';
require_once 'modules/Accounts/models/FinanceService.php';
require_once 'modules/Accounts/models/LastTouchCallService.php';
require_once 'modules/Accounts/actions/FinanceApi.php';
require_once 'modules/SalesOrder/helpers/OrderMoney.php';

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
function lastId($db, $table, $col) {
	$r = q($db, "SELECT {$col} FROM {$table} ORDER BY {$col} DESC LIMIT 1");
	return $r ? (int) $r[0][$col] : 0;
}
function makeCrmEntity($db, $crmId, $setype) {
	$now = date('Y-m-d H:i:s');
	$db->pquery(
		'INSERT INTO vtiger_crmentity
		 (crmid, setype, smcreatorid, smownerid, modifiedby, createdtime, modifiedtime, version, presence, deleted, label)
		 VALUES (?, ?, 1, 1, 1, ?, ?, 1, 1, 0, ?)',
		array($crmId, $setype, $now, $now, $setype . ' MK Accounts E2E')
	);
}

echo "=== E2E Accounts Detail (2 lane) ===\n\n";

/* ---------- 0. Dọn dẹp dữ liệu test cũ + seed mới ---------- */
$stale = q($db, "SELECT salesorderid FROM vtiger_salesorder WHERE salesorder_no LIKE 'MK-ACCDETAIL-%'");
foreach ($stale as $s) {
	$id = (int) $s['salesorderid'];
	$db->pquery('DELETE FROM vtiger_mk_so_payment WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_invoice WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($id));
}
$staleAcc = q($db, "SELECT accountid FROM vtiger_account WHERE account_no LIKE 'MK-ACCDETAIL-%'");
foreach ($staleAcc as $a) {
	$id = (int) $a['accountid'];
	$db->pquery('DELETE FROM vtiger_mk_account_payment_discount WHERE accountid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_mk_account_debt_adjust WHERE accountid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_bace_acc_profile WHERE accountid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_accountscf WHERE accountid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_account WHERE accountid = ?', array($id));
	$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($id));
}

$base = lastId($db, 'vtiger_crmentity', 'crmid');
$accountId = $base + 1;
$soId = $base + 2;
$total = 1000000.0;

try {
	makeCrmEntity($db, $accountId, 'Accounts');
	makeCrmEntity($db, $soId, 'SalesOrder');

	$db->pquery(
		'INSERT INTO vtiger_account
		 (accountid, account_no, accountname, parentid, account_type, industry, annualrevenue, rating,
		  ownership, siccode, tickersymbol, phone, otherphone, email1, email2, website, fax, employees,
		  emailoptout, notify_owner, isconvertedfromlead, tags)
		 VALUES (?, ?, ?, 0, ?, ?, 0, ?, ?, "", "", ?, "", ?, "", "", "", 0, 0, 0, 0, "")',
		array(
			$accountId,
			'MK-ACCDETAIL-' . $accountId,
			'MK AccDetail E2E',
			'Chủ quán',
			'Phân phối',
			'Trung bình',
			'0900000000',
			'',
			'mk.accdetail@test.local',
		)
	);
	$db->pquery(
		'INSERT INTO vtiger_accountscf
		 (accountid, tb_contract_no, tb_sign_date, tb_term_years, tb_party_b_name, tb_party_b_phone,
		  tb_party_b_cccd, tb_party_b_email, tb_store_address)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
		array($accountId, 'HD-001', '2026-01-15', '3', 'Nguyễn Văn A', '0912345678', '001099012345', 'a@test.local', '123 Nguyễn Huệ')
	);
	$db->pquery(
		'INSERT INTO vtiger_accountbillads (accountaddressid, bill_city, bill_code, bill_country, bill_state, bill_street, bill_pobox)
		 VALUES (?, ?, "", "", "", ?, "")',
		array($accountId, 'Hồ Chí Minh', '123 Đường ABC')
	);

	$db->pquery(
		'INSERT INTO vtiger_salesorder
		 (salesorderid, subject, salesorder_no, currency_id, conversion_rate, total, subtotal,
		  received, discount_amount, discount_percent, s_h_amount, adjustment, sostatus, contactid, accountid)
		 VALUES (?, ?, ?, 1, 1, ?, ?, 0, 0, 0, 0, 0, ?, 0, ?)',
		array($soId, 'MK AccDetail E2E Order', 'MK-ACCDETAIL-' . $soId, $total, $total, 'Approved', $accountId)
	);
} catch (Exception $e) {
	echo "[FATAL setup] " . $e->getMessage() . "\n";
	exit(1);
}
echo "[Setup] account={$accountId} salesorder={$soId} total=" . number_format($total) . "\n\n";

/* ---------- 1. DetailInfoService ---------- */
echo "-- 1. Thông tin chủ quán (DetailInfoService)\n";
$fields = Accounts_DetailInfoService::getFields($accountId);
ok(is_array($fields) && count($fields) > 0, 'getFields trả về danh sách field', count($fields) . ' field');
ok(isset($fields[0]['label'], $fields[0]['value']), 'Mỗi field có label/value');
$labels = array();
foreach ($fields as $f) { $labels[] = $f['label']; }
ok(in_array('Tên chủ quán', $labels, true), 'Có field "Tên chủ quán"');
ok(in_array('Số điện thoại', $labels, true), 'Có field "Số điện thoại"');
ok(in_array('Mã khách hàng', $labels, true), 'Có field "Mã khách hàng"');
$empty = Accounts_DetailInfoService::getFields(0);
ok(is_array($empty) && count($empty) === 0, 'getFields(0) trả mảng rỗng');
$noAcc = Accounts_DetailInfoService::getFields(999999999);
ok(is_array($noAcc) && count($noAcc) === 0, 'getFields(id không tồn tại) trả mảng rỗng');
echo "\n";

/* ---------- 2. FinanceService: summary + orders ---------- */
echo "-- 2. Tài chính & Công nợ (FinanceService)\n";
Accounts_FinanceService::ensureTables();
$t1 = $db->pquery("SHOW TABLES LIKE 'vtiger_mk_account_payment_discount'");
ok($db->num_rows($t1) === 1, 'Bảng vtiger_mk_account_payment_discount tồn tại');
$t2 = $db->pquery("SHOW TABLES LIKE 'vtiger_mk_account_debt_adjust'");
ok($db->num_rows($t2) === 1, 'Bảng vtiger_mk_account_debt_adjust tồn tại');

$orders = Accounts_FinanceService::getOrders($accountId);
ok(count($orders) === 1, 'getOrders trả về 1 đơn của chủ quán', count($orders) . ' đơn');
$summary = Accounts_FinanceService::getSummary($accountId);
ok(is_array($summary), 'getSummary trả về mảng');
ok(isset($summary['orders']), 'Summary có danh sách đơn');
ok(isset($summary['receivable']), 'Summary có nợ cần thu');
ok(isset($summary['receivable_display']), 'Summary có nợ cần thu (display)');
ok((int)$summary['order_count'] === 1, 'Summary order_count = 1');
ok(abs((float)$summary['total'] - $total) < 1.0, 'Tổng giá trị đơn đúng', (string)$summary['total']);
ok(abs((float)$summary['paid']) < 1.0, 'Đã trả = 0');
ok(abs((float)$summary['receivable'] - $total) < 1.0, 'Nợ cần thu = tổng đơn', (string)$summary['receivable']);
ok($summary['has_debt'] === true, 'has_debt = true');

if ($orders) {
	$o0 = $orders[0];
	$detail = Accounts_FinanceService::getOrderDetail($accountId, (int)$o0['id']);
	ok(is_array($detail) && !empty($detail), 'getOrderDetail trả về chi tiết đơn');
	ok(isset($detail['payments']), 'Chi tiết đơn có lịch sử thanh toán');
	ok(isset($detail['order_no']), 'Chi tiết đơn có số đơn');
	$noPerm = Accounts_FinanceService::getOrderDetail($accountId, 999999999);
	ok($noPerm === null, 'getOrderDetail với đơn không thuộc chủ quán → null');
}
echo "\n";

/* ---------- 3. Cập nhật số tiền đã trả ---------- */
echo "-- 3. Cập nhật tiền đã trả (updateOrderPaid)\n";
$upd = Accounts_FinanceService::updateOrderPaid($accountId, $soId, 400000.0, 'cash');
ok(abs((float)$upd['received'] - 400000.0) < 1.0, 'setPaid → received = 400.000', isset($upd['received']) ? $upd['received'] : 'n/a');
$sum2 = Accounts_FinanceService::getSummary($accountId);
ok(abs((float)$sum2['paid'] - 400000.0) < 1.0, 'Summary paid = 400.000');
ok(abs((float)$sum2['receivable'] - 600000.0) < 1.0, 'Summary receivable = 600.000');
echo "\n";

/* ---------- 4. Chiết khấu thanh toán ---------- */
echo "-- 4. Chiết khấu thanh toán\n";
$before = (float)$orders[0]['payment_discount'];
$applied = Accounts_FinanceService::applyPaymentDiscount($accountId, array(array('order_id' => $soId, 'amount' => 10000)), 'MK E2E account');
$afterOrders = Accounts_FinanceService::getOrders($accountId);
$after = (float)$afterOrders[0]['payment_discount'];
ok(abs($after - $before - 10000) < 1.0, 'Áp chiết khấu +10.000', "before={$before} after={$after}");
ok(!empty($applied) && (int)$applied[0]['order_id'] === $soId, 'applyPaymentDiscount trả về danh sách applied');
$rowsD = q($db, "SELECT * FROM vtiger_mk_account_payment_discount WHERE accountid = ? AND salesorderid = ?", array($accountId, $soId));
ok(count($rowsD) > 0, 'Ghi bản ghi lịch sử chiết khấu');
// Chiết khấu thanh toán làm giảm tổng đơn → còn nợ giảm tương ứng.
$sumAfterDisc = Accounts_FinanceService::getSummary($accountId);
ok(abs((float)$sumAfterDisc['receivable'] - 590000.0) < 1.0,
	'Áp chiết khấu 10.000 → nợ cần thu giảm 10.000',
	(string)$sumAfterDisc['receivable']);
echo "\n";

/* ---------- 5. Điều chỉnh nợ ---------- */
echo "-- 5. Điều chỉnh nợ\n";
$beforeAdj = count(Accounts_FinanceService::listAdjustments($accountId));
Accounts_FinanceService::adjustDebt($accountId, -50000, date('Y-m-d'), 'MK E2E adjust');
$afterAdj = count(Accounts_FinanceService::listAdjustments($accountId));
ok($afterAdj === $beforeAdj + 1, 'Thêm 1 bản ghi điều chỉnh nợ', "{$beforeAdj} -> {$afterAdj}");
$adjList = Accounts_FinanceService::listAdjustments($accountId);
$last = end($adjList);
ok(isset($last['amount']) && abs((float)$last['amount'] + 50000) < 1.0, 'Số tiền điều chỉnh đúng', isset($last['amount']) ? $last['amount'] : 'n/a');
$sum3 = Accounts_FinanceService::getSummary($accountId);
ok(abs((float)$sum3['receivable'] - 540000.0) < 1.0, 'Nợ cần thu giảm sau điều chỉnh -50.000', (string)$sum3['receivable']);
$adjId = isset($last['id']) ? (int)$last['id'] : 0;
if ($adjId > 0) {
	$db->pquery("DELETE FROM vtiger_mk_account_debt_adjust WHERE adjustid = ?", array($adjId));
}
$afterDel = count(Accounts_FinanceService::listAdjustments($accountId));
ok($afterDel === $beforeAdj, 'Dọn dẹp bản ghi điều chỉnh nợ');
echo "\n";

/* ---------- 6. FinanceApi_Action ---------- */
echo "-- 6. FinanceApi_Action\n";
$request = new Vtiger_Request(array(
	'module' => 'Accounts',
	'action' => 'FinanceApi',
	'mode' => 'summary',
	'record' => $accountId,
));
ob_start();
$controller = new Accounts_FinanceApi_Action();
$controller->process($request);
$raw = ob_get_clean();
$decoded = json_decode($raw, true);
ok(is_array($decoded) && isset($decoded['success']) && $decoded['success'] === true, 'mode=summary trả success=true', substr($raw, 0, 120));
ok(is_array($decoded) && isset($decoded['result']['summary']['orders']), 'summary có orders');
ok(is_array($decoded) && isset($decoded['result']['summary']['receivable']), 'summary có receivable');

$req2 = new Vtiger_Request(array(
	'module' => 'Accounts',
	'action' => 'FinanceApi',
	'mode' => 'order_detail',
	'record' => $accountId,
	'salesorder_id' => $soId,
));
ob_start();
(new Accounts_FinanceApi_Action())->process($req2);
$raw2 = ob_get_clean();
$dec2 = json_decode($raw2, true);
ok(is_array($dec2) && isset($dec2['result']['order']), 'mode=order_detail trả về đơn');
ok(is_array($dec2) && isset($dec2['result']['order']['payments']), 'order_detail có payments');

// Mode lỗi → trả success=false
$req3 = new Vtiger_Request(array(
	'module' => 'Accounts',
	'action' => 'FinanceApi',
	'mode' => 'adjust_debt',
	'record' => $accountId,
	'amount' => 0,
));
ob_start();
(new Accounts_FinanceApi_Action())->process($req3);
$raw3 = ob_get_clean();
$dec3 = json_decode($raw3, true);
ok(is_array($dec3) && isset($dec3['success']) && $dec3['success'] === false, 'mode lỗi trả success=false', substr($raw3, 0, 160));
echo "\n";

/* ---------- 7. Last Touch ---------- */
echo "-- 7. Ghi cuộc gọi (Last Touch)\n";
$s0 = Accounts_LastTouchCallService::getSummary($accountId);
ok(is_array($s0) && isset($s0['count']), 'getSummary trả về số cuộc gọi');
ok(isset($s0['max_calls']) && (int)$s0['max_calls'] === 3, 'Tối đa 3 cuộc gọi');
$countBefore = (int)$s0['count'];
$logged = Accounts_LastTouchCallService::logCall($accountId, 'Không nghe máy', 'MK E2E call 1', (int)$current_user->id);
ok(!empty($logged), 'Ghi Call #1 thành công');
$s1 = Accounts_LastTouchCallService::getSummary($accountId);
ok((int)$s1['count'] === $countBefore + 1, 'Số cuộc gọi tăng 1', "{$countBefore} -> {$s1['count']}");
ok((int)$s1['next_n'] === $countBefore + 2, 'next_n = count + 1', 'next_n=' . $s1['next_n']);
ok(!empty($s1['reminder_at_label']), 'Có nhắc lại sau ~5 giờ', $s1['reminder_at_label']);
ok($s1['can_add'] === true, 'Sau "Không nghe máy" vẫn ghi tiếp được');
Accounts_LastTouchCallService::logCall($accountId, 'Nghe máy', 'MK E2E call 2', (int)$current_user->id);
$s2 = Accounts_LastTouchCallService::getSummary($accountId);
ok((int)$s2['count'] === $countBefore + 2, 'Ghi Call #2 thành công');
ok($s2['can_add'] === false, 'Nghe máy → khoá chuỗi gọi', 'can_add=' . var_export($s2['can_add'], true));

// Dọn dẹp: xoá call test.
$rowsC = q($db, "SELECT id FROM bace_account_last_touch_call WHERE accountid = ? ORDER BY id DESC LIMIT 5", array($accountId));
foreach ($rowsC as $r) {
	$db->pquery("DELETE FROM bace_account_last_touch_call WHERE id = ?", array((int)$r['id']));
}
$s3 = Accounts_LastTouchCallService::getSummary($accountId);
ok((int)$s3['count'] === $countBefore, 'Dọn dẹp call test', 'count=' . $s3['count']);
echo "\n";

/* ---------- 8. Assets ---------- */
echo "-- 8. Assets\n";
$files = array(
	'modules/Accounts/models/FinanceService.php',
	'modules/Accounts/actions/FinanceApi.php',
	'modules/Accounts/models/DetailInfoService.php',
	'layouts/v7/modules/Accounts/resources/AccountDetailFinance.js',
	'layouts/v7/modules/Accounts/resources/AccountsDetailLanes.css',
	'layouts/v7/modules/Accounts/resources/AccountsDetail.js',
	'layouts/v7/modules/Accounts/SummaryViewWidgets.tpl',
	'layouts/v7/modules/Accounts/DetailViewPreProcess.tpl',
);
foreach ($files as $f) {
	ok(is_file($f) && filesize($f) > 0, "Tồn tại: {$f}");
}
$tpl = file_get_contents('layouts/v7/modules/Accounts/SummaryViewWidgets.tpl');
ok(strpos($tpl, 'data-mk-acc-lane="overview"') !== false, 'Template có lane Tổng quan');
ok(strpos($tpl, 'data-mk-acc-lane="finance"') !== false, 'Template có lane Tài chính');
ok(strpos($tpl, 'data-mk-acc-lane="calls"') === false, 'Template ĐÃ bỏ lane Ghi cuộc gọi');
ok(strpos($tpl, 'MK_ACCOUNT_INFO_FIELDS') !== false, 'Template dùng MK_ACCOUNT_INFO_FIELDS');
ok(strpos($tpl, 'MK_ACCOUNT_LAST_TOUCH') === false, 'Template ĐÃ bỏ MK_ACCOUNT_LAST_TOUCH');
$pre = file_get_contents('layouts/v7/modules/Accounts/DetailViewPreProcess.tpl');
ok(strpos($pre, 'AccountsDetailLanes.css') !== false, 'DetailViewPreProcess nạp AccountsDetailLanes.css');
ok(strpos($pre, 'AccountDetailFinance.js') !== false, 'DetailViewPreProcess nạp AccountDetailFinance.js');
ok(strpos($pre, 'MkLastTouchCall.js') === false, 'DetailViewPreProcess ĐÃ bỏ MkLastTouchCall.js');
$det = file_get_contents('modules/Accounts/views/Detail.php');
ok(strpos($det, 'MK_ACCOUNT_INFO_FIELDS') !== false, 'Detail.php gán MK_ACCOUNT_INFO_FIELDS');
ok(strpos($det, 'MK_ACCOUNT_LAST_TOUCH') === false, 'Detail.php ĐÃ bỏ MK_ACCOUNT_LAST_TOUCH');
$js = file_get_contents('layouts/v7/modules/Accounts/resources/AccountsDetail.js');
ok(strpos($js, 'activateAccLane') !== false, 'AccountsDetail.js có hàm activateAccLane');
ok(strpos($js, 'renderAccLastTouch') === false, 'AccountsDetail.js ĐÃ bỏ renderAccLastTouch');
echo "\n";

/* ---------- 9. Dọn dẹp toàn bộ ---------- */
$db->pquery('DELETE FROM vtiger_mk_so_payment WHERE salesorderid = ?', array($soId));
$db->pquery('DELETE FROM vtiger_invoice WHERE salesorderid = ?', array($soId));
$db->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
$db->pquery('DELETE FROM vtiger_mk_account_payment_discount WHERE accountid = ?', array($accountId));
$db->pquery('DELETE FROM vtiger_mk_account_debt_adjust WHERE accountid = ?', array($accountId));
$db->pquery('DELETE FROM vtiger_accountscf WHERE accountid = ?', array($accountId));
$db->pquery('DELETE FROM vtiger_accountbillads WHERE accountaddressid = ?', array($accountId));
$db->pquery('DELETE FROM vtiger_account WHERE accountid = ?', array($accountId));
$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid IN (?, ?)', array($accountId, $soId));
echo "[Cleanup] xoá dữ liệu test account={$accountId} so={$soId}\n\n";

echo "=== Tổng: PASS {$pass} / FAIL {$fail} ===\n";
exit($fail > 0 ? 1 : 0);
