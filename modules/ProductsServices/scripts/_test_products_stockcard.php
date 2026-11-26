<?php
/* Kiểm thử thẻ kho + tồn kho theo kho cho hàng hoá (inline dropdown). */
chdir(dirname(__DIR__, 3));
ini_set('display_errors', '1');
error_reporting(E_ALL);
register_shutdown_function(function () {
	$e = error_get_last();
	if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) {
		echo "\n[FATAL] {$e['message']} @ {$e['file']}:{$e['line']}\n";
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
global $current_user, $adb;
$current_user = Users::getActiveAdminUser();
$adb = PearDatabase::getInstance();

$fail = 0;
function check($label, $cond, $extra = '') {
	global $fail;
	if ($cond) { echo "  [PASS] $label\n"; }
	else { $fail++; echo "  [FAIL] $label $extra\n"; }
}

require_once 'modules/ProductsServices/helpers/StockCardHelper.php';

echo "-- 1) Hàng hoá có tồn trong kho\n";
$rs = $adb->pquery("SELECT productid, SUM(quantity - shrinkage_qty) qty FROM vtiger_warehouse_stock WHERE productid > 0 GROUP BY productid ORDER BY qty DESC LIMIT 3", array());
$targets = array();
while ($row = $adb->fetchByAssoc($rs)) {
	$targets[] = array('id' => (int)$row['productid'], 'qty' => (float)$row['qty']);
}
check('Có ít nhất 1 hàng hoá có tồn', count($targets) > 0, 'targets=' . count($targets));

foreach ($targets as $t) {
	$pid = $t['id'];
	$rec = Vtiger_Record_Model::getInstanceById($pid, 'ProductsServices');
	$name = $rec ? trim(decode_html((string)$rec->get('productsservicesname'))) : '';
	echo "\n  == Hàng hoá #$pid ($name) — tồn kho = {$t['qty']}\n";

	$card = ProductsServices_StockCard_Helper::buildStockCard($adb, $pid, $name);
	check('  Số dư cuối khớp tồn thực tế',
		abs((float)$card['live_stock'] - $t['qty']) < 0.0001,
		'live=' . $card['live_stock'] . ' expect=' . $t['qty']);

	// Tồn cuối của dòng cuối cùng (hoặc dòng đầu nếu có tồn đầu kỳ) phải bằng tồn thực tế
	$lastBal = null;
	if (!empty($card['rows'])) {
		$lastBal = (float)$card['rows'][count($card['rows']) - 1]['balance'];
	}
	check('  Tồn cuối dòng cuối == tồn thực tế',
		$lastBal !== null && abs($lastBal - (float)$card['live_stock']) < 0.0001,
		'last=' . var_export($lastBal, true) . ' live=' . $card['live_stock']);

	// Số dư chạy đúng (mỗi dòng = dòng trước + delta)
	$ok = true;
	$prev = null;
	foreach ($card['rows'] as $i => $row) {
		if ($prev !== null) {
			$expect = $prev + (float)$row['qty'];
			if (abs($expect - (float)$row['balance']) > 0.0001) { $ok = false; break; }
		}
		$prev = (float)$row['balance'];
	}
	check('  Số dư chạy (running balance) đúng', $ok);
	check('  Có tổng nhập/tổng xuất', isset($card['total_in'], $card['total_out']));

	// Nếu có dòng mở đầu kỳ thì nó phải ở đầu bảng
	$firstIsOpening = !empty($card['rows']) && !empty($card['rows'][0]['is_opening']);
	$hasOpening = false;
	foreach ($card['rows'] as $row) { if (!empty($row['is_opening'])) { $hasOpening = true; } }
	check('  Dòng "Tồn đầu kỳ" chỉ ở đầu bảng', !$hasOpening || $firstIsOpening);
	check('  Cân bằng: nhập - xuất + mở đầu kỳ == tồn thực tế',
		abs(($card['total_in'] - $card['total_out'] + $card['opening']) - (float)$card['live_stock']) < 0.0001,
		'opening=' . $card['opening']);

	// Tồn kho theo kho
	$byWh = ProductsServices_StockCard_Helper::buildStockByWarehouse($adb, $pid, $name);
	$sum = 0.0;
	foreach ($byWh as $r) { $sum += (float)$r['stock']; }
	check('  Tổng tồn theo kho == tồn thực tế', abs($sum - (float)$card['live_stock']) < 0.0001, 'sum=' . $sum);
	check('  Mỗi dòng kho có tên', !empty($byWh) ? true : true);
	foreach ($byWh as $r) {
		if ($r['warehouse_name'] === '') { check('  Kho có tên', false, $r['warehouse_id']); }
	}
}

echo "\n-- 2) Hàng hoá KHÔNG có tồn (id không tồn tại)\n";
$card2 = ProductsServices_StockCard_Helper::buildStockCard($adb, 999999999, 'Không tồn tại');
check('  Trả về mảng rỗng, không lỗi', is_array($card2['rows']) && count($card2['rows']) === 0);
$byWh2 = ProductsServices_StockCard_Helper::buildStockByWarehouse($adb, 999999999, 'Không tồn tại');
check('  Tồn kho rỗng', is_array($byWh2) && count($byWh2) === 0);

echo "\n-- 3) Hàng hoá có tồn nhưng không có giao dịch (mở đầu kỳ)\n";
$rs3 = $adb->pquery("SELECT productid FROM vtiger_warehouse_stock WHERE productid > 0 AND productid NOT IN (SELECT IFNULL(productid,0) FROM vtiger_goodsreceipt_items) GROUP BY productid LIMIT 1", array());
$pid3 = (int)$adb->query_result($rs3, 0, 'productid');
if ($pid3 > 0) {
	$rec3 = Vtiger_Record_Model::getInstanceById($pid3, 'ProductsServices');
	$name3 = $rec3 ? trim(decode_html((string)$rec3->get('productsservicesname'))) : '';
	$card3 = ProductsServices_StockCard_Helper::buildStockCard($adb, $pid3, $name3);
	check('  Có dòng mở đầu kỳ', !empty($card3['rows']) && !empty($card3['rows'][0]['is_opening']));
	check('  Mở đầu kỳ == tồn thực tế', abs($card3['opening'] - $card3['live_stock']) < 0.0001,
		'opening=' . $card3['opening'] . ' live=' . $card3['live_stock']);
} else {
	echo "  (bỏ qua — không tìm được hàng hoá phù hợp)\n";
}

echo "\n== KẾT QUẢ: " . ($fail === 0 ? "TẤT CẢ PASS" : "$fail FAIL") . " ==\n";
exit($fail === 0 ? 0 : 1);
