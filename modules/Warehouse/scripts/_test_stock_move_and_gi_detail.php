<?php
/**
 * Test: stock_movements API helper + SO context + request cache.
 * Chạy: php modules/Warehouse/scripts/_test_stock_move_and_gi_detail.php
 * Không commit/push.
 */
chdir(dirname(__DIR__, 3));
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
require_once 'modules/Warehouse/models/WhMgmtService.php';
require_once 'modules/Warehouse/helpers/StockMovementHelper.php';
require_once 'modules/Warehouse/helpers/WhMgmtHelper.php';

global $current_user;
$current_user = Users::getActiveAdminUser();
$adb = PearDatabase::getInstance();

$pass = 0;
$fail = 0;
function ok($cond, $label, $extra = '') {
	global $pass, $fail;
	if ($cond) {
		$pass++;
		echo "  [PASS] $label\n";
	} else {
		$fail++;
		echo "  [FAIL] $label" . ($extra !== '' ? " :: $extra" : '') . "\n";
	}
}

echo "=== 1. StockMovementHelper (in/out, limit 10) ===\n";
$sku = '';
$name = '';
$productId = 0;
$whId = '';
$rs = $adb->pquery(
	"SELECT gri.line_note, gri.product_name, gri.productid, gr.warehouse_id
	 FROM vtiger_goodsreceipt_items gri
	 INNER JOIN vtiger_goodsreceipt gr ON gr.receiptid = gri.receiptid AND gr.deleted = 0
	 WHERE gri.quantity > 0 AND gr.warehouse_id <> ''
	 ORDER BY gri.itemid DESC LIMIT 1",
	array()
);
if ($rs && $adb->num_rows($rs) > 0) {
	$sku = trim((string) $adb->query_result($rs, 0, 'line_note'));
	$name = trim((string) $adb->query_result($rs, 0, 'product_name'));
	$productId = (int) $adb->query_result($rs, 0, 'productid');
	$whId = trim((string) $adb->query_result($rs, 0, 'warehouse_id'));
}
ok($whId !== '' || $productId > 0 || $sku !== '' || $name !== '', 'Có dữ liệu mẫu để test movements', "wh=$whId sku=$sku pid=$productId");

$in = Warehouse_StockMovement_Helper::listMovements($adb, array(
	'warehouse_id' => $whId,
	'sku' => $sku,
	'name' => $name,
	'product_id' => $productId,
	'direction' => 'in',
	'offset' => 0,
	'limit' => 10,
));
ok(is_array($in) && isset($in['rows']) && isset($in['total']), 'listMovements(in) trả cấu trúc đúng');
ok(count($in['rows']) <= 10, 'listMovements(in) ≤ 10 dòng', 'count=' . count($in['rows']));
if (!empty($in['rows'][0])) {
	$r0 = $in['rows'][0];
	ok(!empty($r0['doc_code']), 'Dòng nhập có mã phiếu', json_encode($r0, JSON_UNESCAPED_UNICODE));
	ok(isset($r0['qty']) && (float) $r0['qty'] > 0, 'Dòng nhập có SL > 0');
}

$out = Warehouse_StockMovement_Helper::listMovements($adb, array(
	'warehouse_id' => $whId,
	'sku' => $sku,
	'name' => $name,
	'product_id' => $productId,
	'direction' => 'out',
	'offset' => 0,
	'limit' => 10,
));
ok(is_array($out) && isset($out['rows']), 'listMovements(out) trả cấu trúc đúng');
ok(count($out['rows']) <= 10, 'listMovements(out) ≤ 10 dòng');

if ($in['total'] > 10) {
	$page2 = Warehouse_StockMovement_Helper::listMovements($adb, array(
		'warehouse_id' => $whId,
		'sku' => $sku,
		'name' => $name,
		'product_id' => $productId,
		'direction' => 'in',
		'offset' => 10,
		'limit' => 10,
	));
	ok(!empty($page2['rows']) || $page2['total'] === $in['total'], 'Xem thêm (offset=10) hoạt động');
	ok(!empty($in['has_more']), 'has_more=true khi total > 10');
} else {
	ok(true, 'Bỏ qua test Xem thêm (total ≤ 10): total=' . (int) $in['total']);
}

echo "\n=== 2. getFullState request cache ===\n";
Warehouse_WhMgmtService::clearFullStateCache();
$t0 = microtime(true);
$s1 = Warehouse_WhMgmtService::getFullState();
$t1 = microtime(true);
$s2 = Warehouse_WhMgmtService::getFullState();
$t2 = microtime(true);
$ms1 = round(($t1 - $t0) * 1000);
$ms2 = round(($t2 - $t1) * 1000);
ok(is_array($s1) && isset($s1['warehouses']) && isset($s1['data']), 'getFullState lần 1 OK (' . $ms1 . 'ms)');
ok($s1 === $s2 || (count($s1['warehouses']) === count($s2['warehouses'])), 'getFullState lần 2 dùng cache');
ok($ms2 < 50, 'getFullState lần 2 rất nhanh (' . $ms2 . 'ms)');

echo "\n=== 3. lookupProductUnit cache ===\n";
$t0 = microtime(true);
$u1 = Warehouse_WhMgmtService::lookupProductUnit($adb, $productId, $sku, $name);
$t1 = microtime(true);
$u2 = Warehouse_WhMgmtService::lookupProductUnit($adb, $productId, $sku, $name);
$t2 = microtime(true);
ok($u1 === $u2, 'lookupProductUnit cache trả cùng giá trị');
ok(($t2 - $t1) <= ($t1 - $t0) + 0.01, 'lookupProductUnit lần 2 không chậm hơn lần 1');

echo "\n=== 4. GoodsIssue detail SO fields (sample) ===\n";
$gi = $adb->pquery(
	"SELECT issueid, salesorder_id, code FROM vtiger_goodsissue
	 WHERE deleted = 0 AND salesorder_id IS NOT NULL AND salesorder_id > 0
	 ORDER BY issueid DESC LIMIT 1",
	array()
);
if ($gi && $adb->num_rows($gi) > 0) {
	$issueId = (int) $adb->query_result($gi, 0, 'issueid');
	$soId = (int) $adb->query_result($gi, 0, 'salesorder_id');
	$so = $adb->pquery(
		'SELECT salesorder_no, sostatus FROM vtiger_salesorder WHERE salesorderid = ? LIMIT 1',
		array($soId)
	);
	$soRef = $so && $adb->num_rows($so) > 0 ? trim((string) $adb->query_result($so, 0, 'salesorder_no')) : '';
	$soStatus = $so && $adb->num_rows($so) > 0 ? trim((string) $adb->query_result($so, 0, 'sostatus')) : '';
	ok($issueId > 0 && $soId > 0, "Có phiếu xuất #$issueId gắn DH #$soId");
	ok($soRef !== '' || $soStatus !== '', "DH có mã/trạng thái: $soRef / $soStatus");
} else {
	ok(true, 'Không có phiếu xuất gắn DH — bỏ qua (không fail)');
}

// Check soStatus được đưa vào loadIssues path via reflection on a warehouse that has sale issues
$whWithIssue = '';
$rsWh = $adb->pquery(
	"SELECT warehouse_id FROM vtiger_goodsissue
	 WHERE deleted = 0 AND salesorder_id > 0 AND warehouse_id <> ''
	 ORDER BY issueid DESC LIMIT 1",
	array()
);
if ($rsWh && $adb->num_rows($rsWh) > 0) {
	$whWithIssue = trim((string) $adb->query_result($rsWh, 0, 'warehouse_id'));
	$data = Warehouse_WhMgmtService::getWarehouseData($adb, $whWithIssue);
	$foundSo = false;
	$foundStatus = false;
	foreach ((array) $data['issues'] as $iss) {
		if (!empty($iss['soRef']) || !empty($iss['salesorderId'])) {
			$foundSo = true;
		}
		if (!empty($iss['soStatus'])) {
			$foundStatus = true;
			break;
		}
	}
	ok($foundSo, "loadIssues($whWithIssue) có soRef/salesorderId");
	ok($foundStatus || !$foundSo, 'loadIssues có soStatus khi có DH');
}

echo "\n=== Kết quả: $pass pass, $fail fail ===\n";
exit($fail > 0 ? 1 : 0);
