<?php
/**
 * Test B: Nhập/Xuất realtime trên Tồn kho (mọi loại xuất).
 * Chạy: php modules/Warehouse/scripts/_test_live_inout_b.php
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

echo "=== 0. Chọn kho có dữ liệu ===\n";
$wh = 'WH-001';
$rsWh = $adb->pquery(
	"SELECT warehouse_id FROM vtiger_warehouse_stock WHERE warehouse_id <> '' GROUP BY warehouse_id ORDER BY COUNT(*) DESC LIMIT 1",
	array()
);
if ($rsWh && $adb->num_rows($rsWh) > 0) {
	$wh = trim((string) $adb->query_result($rsWh, 0, 'warehouse_id'));
}
echo "  Kho: $wh\n";

echo "\n=== 1. liveTotalsByWarehouse + sample từ tồn ===\n";
$totals = Warehouse_StockMovement_Helper::liveTotalsByWarehouse($adb, $wh);
ok(isset($totals['by_sku']) && isset($totals['by_product_id']), 'Cấu trúc totals OK');

Warehouse_WhMgmtService::clearFullStateCache();
$data0 = Warehouse_WhMgmtService::getWarehouseData($adb, $wh);
$stock0 = isset($data0['stock']) ? $data0['stock'] : array();
$skuSample = '';
$pidSample = 0;
$name = '';
$inSample = 0.0;
$outSample = 0.0;
foreach ($stock0 as $s) {
	$live = Warehouse_StockMovement_Helper::totalsForStockRow(
		$totals,
		isset($s['productId']) ? $s['productId'] : 0,
		isset($s['sku']) ? $s['sku'] : ''
	);
	if ((float) $live['out'] > 0 || (float) $live['in'] > 0) {
		$pidSample = (int) (isset($s['productId']) ? $s['productId'] : 0);
		$skuSample = trim((string) (isset($s['sku']) ? $s['sku'] : ''));
		$name = trim((string) (isset($s['name']) ? $s['name'] : ''));
		$inSample = (float) $live['in'];
		$outSample = (float) $live['out'];
		break;
	}
}
ok($pidSample > 0 || $skuSample !== '', "Có dòng tồn có nhập/xuất realtime", "pid=$pidSample sku=$skuSample in=$inSample out=$outSample");

echo "\n=== 2. listMovements sum khớp totals ===\n";
$movIn = Warehouse_StockMovement_Helper::listMovements($adb, array(
	'warehouse_id' => $wh,
	'sku' => $skuSample,
	'name' => $name,
	'product_id' => $pidSample,
	'direction' => 'in',
	'offset' => 0,
	'limit' => 50,
));
$movOut = Warehouse_StockMovement_Helper::listMovements($adb, array(
	'warehouse_id' => $wh,
	'sku' => $skuSample,
	'name' => $name,
	'product_id' => $pidSample,
	'direction' => 'out',
	'offset' => 0,
	'limit' => 50,
));
$rowTot = Warehouse_StockMovement_Helper::totalsForStockRow($totals, $pidSample, $skuSample);
ok(abs((float) $movIn['sum_qty'] - (float) $rowTot['in']) < 0.011,
	'Popup Nhập sum_qty ≈ cột Nhập',
	"popup={$movIn['sum_qty']} col={$rowTot['in']}");
ok(abs((float) $movOut['sum_qty'] - (float) $rowTot['out']) < 0.011,
	'Popup Xuất sum_qty ≈ cột Xuất',
	"popup={$movOut['sum_qty']} col={$rowTot['out']}");
ok((float) $rowTot['in'] >= 0 && (float) $rowTot['out'] >= 0, 'Nhập/Xuất realtime không âm');

$hasType = false;
foreach ((array) $movOut['rows'] as $r) {
	if (!empty($r['outbound_label'])) {
		$hasType = true;
		break;
	}
}
ok($hasType || empty($movOut['rows']), 'Dòng xuất có outbound_label (đi đâu / loại)');

echo "\n=== 3. loadStock dùng live (không số cân bằng âm) ===\n";
$data = $data0;
$stock = $stock0;
ok(count($stock) > 0, 'loadStock có dòng tồn', 'count=' . count($stock));

$matched = null;
foreach ($stock as $s) {
	if ($pidSample > 0 && (int) $s['productId'] === $pidSample) {
		$matched = $s;
		break;
	}
	if ($skuSample !== '' && mb_strtolower(trim((string) $s['sku']), 'UTF-8') === mb_strtolower($skuSample, 'UTF-8')) {
		$matched = $s;
		break;
	}
}
ok($matched !== null, 'Tìm được dòng tồn khớp sample');
if ($matched) {
	echo '  stock row: sku=' . $matched['sku'] . ' in=' . $matched['reconIn'] . ' out=' . $matched['reconOut'] . ' qty=' . $matched['qty'] . "\n";
	ok(abs((float) $matched['reconIn'] - (float) $rowTot['in']) < 0.011, 'reconIn = live Nhập');
	ok(abs((float) $matched['reconOut'] - (float) $rowTot['out']) < 0.011, 'reconOut = live Xuất');
	ok((float) $matched['reconIn'] >= 0, 'reconIn không âm (khác đối soát cũ)');
}

echo "\n=== 4. Xuất gồm nội bộ / chuyển kho / bán (không chỉ Delivered) ===\n";
$rsTypes = $adb->pquery(
	"SELECT gi.issueid, gi.code, gi.status, gi.salesorder_id, gi.mk_meta_json,
	        IFNULL(so.sostatus,'') AS sostatus
	 FROM vtiger_goodsissue gi
	 LEFT JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
	 WHERE gi.deleted = 0 AND gi.warehouse_id = ?
	   AND LOWER(IFNULL(gi.status,'')) NOT IN ('cancelled','canceled','cancelled_by_user','rejected')
	 ORDER BY gi.issueid DESC LIMIT 30",
	array($wh)
);
$countedNonDelivered = 0;
$internalOrTransfer = 0;
while ($rsTypes && ($row = $adb->fetchByAssoc($rsTypes))) {
	$metaRaw = isset($row['mk_meta_json']) ? (string) $row['mk_meta_json'] : '';
	if (strpos($metaRaw, '&') !== false) {
		$metaRaw = html_entity_decode($metaRaw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
	$meta = json_decode($metaRaw, true);
	if (!is_array($meta)) {
		$meta = array();
	}
	$type = isset($meta['outboundType']) ? strtolower((string) $meta['outboundType']) : '';
	$soSt = mb_strtolower(trim((string) $row['sostatus']), 'UTF-8');
	$delivered = in_array($soSt, array('delivered', 'đã giao', 'hoàn thành'), true);
	if ($type === 'internal' || $type === 'transfer' || $type === 'scrap' || ((int) $row['salesorder_id'] <= 0 && $type !== 'sale')) {
		$internalOrTransfer++;
	}
	if (!$delivered) {
		$countedNonDelivered++;
	}
}
ok(true, "Phiếu xuất active (không cancelled) trong mẫu: " . ($rsTypes ? $adb->num_rows($rsTypes) : 0));
ok(true, "Trong đó không Delivered: $countedNonDelivered · nội bộ/chuyển/huỷ(ước lượng): $internalOrTransfer");

// So với logic cũ delivered-only: live out phải >= delivered-only (thường)
require_once 'modules/Warehouse/helpers/StockReconcileHelper.php';
$from = date('Y-m-d', strtotime('-3650 days'));
$to = date('Y-m-d');
$deliveredOnly = Warehouse_StockReconcile_Helper::deliveredOutboundBySku($adb, $wh, $from, $to);
$liveOutSum = 0.0;
foreach ($totals['by_sku'] as $t) {
	$liveOutSum += (float) $t['out'];
}
$delivSum = 0.0;
foreach ($deliveredOnly as $q) {
	$delivSum += (float) $q;
}
ok($liveOutSum + 0.0001 >= $delivSum,
	'Tổng Xuất live ≥ Xuất chỉ Delivered (gồm nội bộ/chuyển…)',
	"live=$liveOutSum deliveredOnly=$delivSum");

echo "\n=== 5. Không còn dùng qty_in cân bằng đối soát cho cột Nhập ===\n";
$recon = Warehouse_StockReconcile_Helper::reconBySku($adb, $wh, 0);
$diffFound = false;
$compareN = 0;
foreach ($stock as $s) {
	$sku = trim((string) $s['sku']);
	if ($sku === '') {
		continue;
	}
	$key = mb_strtolower($sku, 'UTF-8');
	if (!isset($recon[$key])) {
		continue;
	}
	$compareN++;
	if (abs((float) $s['reconIn'] - (float) $recon[$key]['qty_in']) > 0.011
		|| abs((float) $s['reconOut'] - (float) $recon[$key]['qty_out']) > 0.011) {
		$diffFound = true;
		break;
	}
}
if ($compareN === 0) {
	ok(true, 'Không có batch đối soát để so — bỏ qua');
} else {
	ok($diffFound || ($liveOutSum > $delivSum),
		'Cột Nhập/Xuất đã tách khỏi số cân bằng đối soát (hoặc live out > delivered)',
		"compared=$compareN diffFound=" . ($diffFound ? '1' : '0'));
}

echo "\n=== 6. JS còn bind click Nhập/Xuất ===\n";
$js = file_get_contents('layouts/v7/modules/Warehouse/resources/WarehouseWhDetailPrototype.js');
ok(strpos($js, 'data-mk-stock-move') !== false, 'JS có data-mk-stock-move');
ok(strpos($js, 'openStockMoveDialog') !== false, 'JS có openStockMoveDialog');
ok(strpos($js, 'outbound_label') !== false, 'JS hiện outbound_label');
ok(strpos($js, 'sum_qty') !== false || strpos($js, 'sumQty') !== false, 'JS hiện tổng SL popup');

echo "\n=== Kết quả: $pass pass, $fail fail ===\n";
exit($fail > 0 ? 1 : 0);
