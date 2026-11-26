<?php
/**
 * Fix regression: cột Xuất theo SKU nhưng popup chỉ lọc productId → trống.
 * Case: HH_BOTTSDUALUOI / GIN-0010 (productid=0 trên dòng phiếu, stock productId=4750).
 *
 * Chạy: php modules/Warehouse/scripts/_test_popup_xuat_sku_pid.php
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
require_once 'modules/Warehouse/helpers/StockMovementHelper.php';
require_once 'modules/Warehouse/models/WhMgmtService.php';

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

$wh = 'WH-001';
$sku = 'HH_BOTTSDUALUOI';
$stockPid = 4750;

echo "=== Case $sku @ $wh (stock productId=$stockPid) ===\n";

$tot = Warehouse_StockMovement_Helper::liveTotalsByWarehouse($adb, $wh);
$col = Warehouse_StockMovement_Helper::totalsForStockRow($tot, $stockPid, $sku);
echo '  cột Xuất=' . $col['out'] . ' Nhập=' . $col['in'] . "\n";
ok((float) $col['out'] >= 98.0 - 0.001, 'Cột Xuất ≥ 98 (theo SKU)', 'out=' . $col['out']);

$mov = Warehouse_StockMovement_Helper::listMovements($adb, array(
	'warehouse_id' => $wh,
	'sku' => $sku,
	'name' => 'Bột Trà sữa dưa lưới 1kg',
	'product_id' => $stockPid, // như click từ UI
	'direction' => 'out',
	'offset' => 0,
	'limit' => 10,
));
ok((int) $mov['total'] > 0, 'Popup có ít nhất 1 phiếu xuất', 'total=' . $mov['total']);
ok(abs((float) $mov['sum_qty'] - (float) $col['out']) < 0.011,
	'Popup sum_qty khớp cột Xuất',
	'popup=' . $mov['sum_qty'] . ' col=' . $col['out']);

$codes = array();
foreach ((array) $mov['rows'] as $r) {
	$codes[] = $r['doc_code'];
}
ok(in_array('GIN-0010', $codes, true) || (float) $mov['sum_qty'] >= 98, 'Có GIN-0010 hoặc đủ SL 98', json_encode($codes));

Warehouse_WhMgmtService::clearFullStateCache();
$data = Warehouse_WhMgmtService::getWarehouseData($adb, $wh);
$found = null;
foreach ((array) $data['stock'] as $s) {
	if (mb_strtolower(trim((string) $s['sku']), 'UTF-8') === mb_strtolower($sku, 'UTF-8')) {
		$found = $s;
		break;
	}
}
ok($found !== null, 'loadStock có dòng SKU');
if ($found) {
	ok(abs((float) $found['reconOut'] - (float) $col['out']) < 0.011, 'loadStock.reconOut = live Xuất');
}

echo "\n=== Kết quả: $pass pass, $fail fail ===\n";
exit($fail > 0 ? 1 : 0);
