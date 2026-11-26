<?php
/**
 * Test: Lịch sử file import + 4 cột đối soát (Tồn đầu / Nhập / Xuất / Tồn cuối).
 *
 * Chạy: php modules/Warehouse/scripts/_test_stock_recon_history.php
 */
chdir(dirname(__DIR__, 3));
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
require_once 'modules/Warehouse/helpers/StockExcelImportHelper.php';
require_once 'modules/Warehouse/helpers/StockReconcileHelper.php';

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
		echo "  [FAIL] $label" . ($extra !== '' ? " :: $extra" : "") . "\n";
	}
}

Warehouse_StockReconcile_Helper::ensureSchema($adb);

echo "=== 0. Chuẩn bị dữ liệu ===\n";
$whCode = 'WH-TEST-HIST';
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch_item WHERE batchid IN (SELECT batchid FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?)', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($whCode));
$whId = (int) $adb->getUniqueID('vtiger_warehouse');
$adb->pquery(
	'INSERT INTO vtiger_warehouse (warehouseid, code, name, type, status, createdtime, updatedtime, deleted)
	 VALUES (?,?,?,?,?,?,?,0)',
	array($whId, $whCode, 'Kho test lịch sử import', 'branch', 'active', date('Y-m-d H:i:s'), date('Y-m-d H:i:s'))
);

$mkProduct = function ($sku, $name) use ($current_user) {
	$rm = Vtiger_Record_Model::getCleanInstance('ProductsServices');
	$rm->set('productsservicesname', $name);
	$rm->set('sku', $sku);
	$rm->set('item_type', 'Product');
	$rm->set('assigned_user_id', (int) $current_user->id);
	$rm->save();
	return (int) $rm->getId();
};
$pid1 = $mkProduct('HIST-SKU-01', 'Hàng lịch sử 01');
$pid2 = $mkProduct('HIST-SKU-02', 'Hàng lịch sử 02');
echo "  Kho test: $whCode | SP #$pid1 #$pid2\n";

require_once 'libraries/PHPExcel/PHPExcel.php';
$headers = array('Mã hàng', 'Tên hàng', 'Lô', 'Hạn dùng', 'Vị trí', 'Tồn cuối kì', 'Giá');
function makeXlsx($headers, array $data, $suffix) {
	$book = new PHPExcel();
	$sheet = $book->setActiveSheetIndex(0);
	foreach ($headers as $i => $h) {
		$sheet->setCellValueByColumnAndRow($i, 1, $h);
	}
	$r = 2;
	foreach ($data as $row) {
		foreach ($row as $i => $v) {
			$sheet->setCellValueByColumnAndRow($i, $r, (string) $v);
		}
		$r++;
	}
	$path = sys_get_temp_dir() . '/hist_test_' . $suffix . '_' . date('His') . '.xlsx';
	PHPExcel_IOFactory::createWriter($book, 'Excel2007')->save($path);
	return $path;
}

echo "\n=== 1. Import 2 đợt → lịch sử file ===\n";
$xlsxA = makeXlsx($headers, array(
	array('HIST-SKU-01', 'Hàng lịch sử 01', 'LOT-A', '', 'KHO-1', 100, 50000),
	array('HIST-SKU-02', 'Hàng lịch sử 02', 'LOT-B', '', 'KHO-1', 40, 30000),
), 'a');
$xlsxB = makeXlsx($headers, array(
	array('HIST-SKU-01', 'Hàng lịch sử 01', 'LOT-A', '', 'KHO-1', 130, 50000),
	array('HIST-SKU-02', 'Hàng lịch sử 02', 'LOT-B', '', 'KHO-1', 55, 30000),
), 'b');

$resA = Warehouse_StockExcelImport_Helper::import($adb, $whCode, $xlsxA, true, (int) $current_user->id, 'file_dot_1.xlsx');
$resB = Warehouse_StockExcelImport_Helper::import($adb, $whCode, $xlsxB, true, (int) $current_user->id, 'file_dot_2.xlsx');
ok((int) $resA['batchid'] > 0, 'Đợt 1 tạo batch');
ok((int) $resB['batchid'] > 0, 'Đợt 2 tạo batch');

$batches = Warehouse_StockReconcile_Helper::listBatches($adb, $whCode, 20);
ok(count($batches) === 2, 'listBatches trả về 2 đợt', (string) count($batches));
ok((int) $batches[0]['batchid'] === (int) $resB['batchid'], 'Đợt mới nhất đứng đầu');
ok($batches[0]['file_name'] === 'file_dot_2.xlsx', 'file_name đúng (file_dot_2.xlsx)', $batches[0]['file_name']);
ok($batches[1]['file_name'] === 'file_dot_1.xlsx', 'file_name đúng (file_dot_1.xlsx)', $batches[1]['file_name']);
ok(isset($batches[0]['created_by_name']) && $batches[0]['created_by_name'] !== '', 'Có tên người import', $batches[0]['created_by_name']);
ok((int) $batches[0]['rows_count'] === 2, 'rows_count = 2 mã', (string) $batches[0]['rows_count']);
ok((float) $batches[0]['qty_before_total'] === 140.0, 'Tổng tồn đầu đợt 2 = 140', (string) $batches[0]['qty_before_total']);
ok((float) $batches[0]['qty_after_total'] === 185.0, 'Tổng tồn cuối đợt 2 = 185', (string) $batches[0]['qty_after_total']);
ok($batches[0]['created_at'] !== '', 'Có thời gian import');

echo "\n=== 2. Bảng đối soát dùng batch cụ thể ===\n";
$rec = Warehouse_StockReconcile_Helper::buildReconciliation($adb, $whCode, (int) $resA['batchid']);
ok(count($rec['rows']) === 2, 'Đối soát đợt 1 có 2 dòng', (string) count($rec['rows']));
ok((int) $rec['batchid'] === (int) $resA['batchid'], 'Đúng batchid đang xem');
ok($rec['batch_file'] === 'file_dot_1.xlsx', 'batch_file đúng', $rec['batch_file']);
if ($rec['rows']) {
	$row = $rec['rows'][0];
	echo "  row: " . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
	$balance = (float) $row['qty_before'] + (float) $row['qty_in'] - (float) $row['qty_out'];
	ok(abs($balance - (float) $row['qty_after']) < 0.001, 'Cân bằng đợt 1', (string) $balance);
}
ok(count($rec['batches']) === 2, 'Response kèm danh sách batches');

echo "\n=== 3. reconBySku (map 4 số theo SKU) ===\n";
$map = Warehouse_StockReconcile_Helper::reconBySku($adb, $whCode, 0);
ok(count($map) === 2, 'Map có 2 SKU', (string) count($map));
$key1 = Warehouse_StockReconcile_Helper::skuKey('HIST-SKU-01');
ok(isset($map[$key1]), 'Có key SKU-01');
if (isset($map[$key1])) {
	$m = $map[$key1];
	echo "  map: " . json_encode($m, JSON_UNESCAPED_UNICODE) . "\n";
	ok((float) $m['qty_before'] === 100.0, 'Tồn đầu = 100', (string) $m['qty_before']);
	ok((float) $m['qty_after'] === 130.0, 'Tồn cuối = 130', (string) $m['qty_after']);
	$balance = (float) $m['qty_before'] + (float) $m['qty_in'] - (float) $m['qty_out'];
	ok(abs($balance - (float) $m['qty_after']) < 0.001, 'Cân bằng map', (string) $balance);
}

echo "\n=== 4. WhMgmtService::loadStock gắn số đối soát ===\n";
require_once 'modules/Warehouse/models/WhMgmtService.php';
$data = Warehouse_WhMgmtService::getWarehouseData($adb, $whCode);
$stock = $data['stock'];
ok(count($stock) === 2, 'loadStock trả 2 dòng tồn', (string) count($stock));
$withRecon = 0;
foreach ($stock as $s) {
	if ($s['reconBefore'] !== null && $s['reconAfter'] !== null) {
		$withRecon++;
	}
}
ok($withRecon === 2, 'Cả 2 dòng tồn đều có số đối soát', (string) $withRecon);
$found = null;
foreach ($stock as $s) {
	if (strtoupper((string) $s['sku']) === 'HIST-SKU-01') {
		$found = $s;
	}
}
ok($found !== null, 'Tìm thấy dòng tồn SKU-01');
if ($found) {
	echo "  stock row: " . json_encode(array(
		'sku' => $found['sku'],
		'qty' => $found['qty'],
		'reconBefore' => $found['reconBefore'],
		'reconIn' => $found['reconIn'],
		'reconOut' => $found['reconOut'],
		'reconAfter' => $found['reconAfter'],
	), JSON_UNESCAPED_UNICODE) . "\n";
	ok((float) $found['reconBefore'] === 100.0, 'reconBefore = 100');
	ok((float) $found['reconAfter'] === 130.0, 'reconAfter = 130');
	ok((float) $found['qty'] === 130.0, 'Tồn thực tế = 130');
}

echo "\n=== 5. Template: bảng tồn Tồn đầu/Nhập/Xuất/Tồn cuối ===\n";
$tpl = file_get_contents('layouts/v7/modules/Warehouse/WhDetail.tpl');
ok(strpos($tpl, 'mkWhReconHistory') !== false, 'Modal có khối #mkWhReconHistory');
foreach (array('mk-wh-stock-col-recon-before', 'mk-wh-stock-col-recon-in', 'mk-wh-stock-col-recon-out') as $c) {
	ok(strpos($tpl, '<col class="' . $c . '"') !== false, 'Có <col> ' . $c);
	ok(strpos($tpl, '<th class="' . $c . '"') !== false, 'Có <th> ' . $c);
}
ok(strpos($tpl, 'mk-wh-stock-col-recon-after') === false, 'Đã bỏ cột recon-after trùng Tồn cuối');
ok(substr_count($tpl, 'mk-wh-stock-col-qty') >= 2, 'Cột Tồn cuối (qty) vẫn còn');
ok(strpos($tpl, 'id="mkWhProtoFilterDateFrom"') !== false, 'Có lọc Từ ngày');
ok(strpos($tpl, 'id="mkWhProtoFilterDateTo"') !== false, 'Có lọc Đến ngày');
// Đếm số <col> trong bảng tồn
if (preg_match('#<table class="mk-wh-proto-table mk-wh-stock-table".*?</table>#s', $tpl, $m)) {
	$cols = substr_count($m[0], '<col ');
	$ths = substr_count($m[0], '<th ');
	ok($cols === 12, 'Bảng tồn có 12 <col>', (string) $cols);
	ok($ths === 12, 'Bảng tồn có 12 <th>', (string) $ths);
	ok(strpos($m[0], '>Tồn cuối</th>') !== false, 'Header qty = Tồn cuối');
} else {
	ok(false, 'Tìm thấy bảng tồn trong template');
}

echo "\n=== 6. JS: renderStock có 3 cột đối soát + Tồn cuối (qty) ===\n";
$js = file_get_contents('layouts/v7/modules/Warehouse/resources/WarehouseWhDetailPrototype.js');
ok(strpos($js, "function reconCell(kind, value)") !== false, 'Có hàm reconCell()');
ok(strpos($js, "reconCell('before', s.reconBefore)") !== false, 'Render cột Tồn đầu');
ok(strpos($js, "reconCell('in', s.reconIn)") !== false, 'Render cột Nhập');
ok(strpos($js, "reconCell('out', s.reconOut)") !== false, 'Render cột Xuất');
ok(strpos($js, "reconCell('after', s.reconAfter)") === false, 'Không render recon-after (dùng qty = Tồn cuối)');
ok(strpos($js, 'mkWhProtoFilterDateFrom') !== false, 'JS lọc Từ ngày');
ok(strpos($js, 'mkWhProtoFilterDateTo') !== false, 'JS lọc Đến ngày');
ok(strpos($js, 'function reconRenderHistory(batches, activeBatchId)') !== false, 'Có hàm reconRenderHistory()');
ok(strpos($js, 'data-mk-recon-batch') !== false, 'Nút Xem có data-mk-recon-batch');
ok(strpos($js, "qs('#mkWhReconHistory')") !== false, 'Bind khối lịch sử');

echo "\n=== 7. CSS: có style cho cột mới ===\n";
$css = file_get_contents('layouts/v7/modules/Warehouse/resources/WarehouseStockReconcile.css');
ok(strpos($css, '.mk-wh-recon__history-table') !== false, 'CSS có bảng lịch sử');
ok(strpos($css, '.mk-wh-recon__history-btn') !== false, 'CSS có nút Xem');
$css2 = file_get_contents('layouts/v7/modules/Warehouse/resources/WarehouseWhDetailOverrides.css');
ok(strpos($css2, 'mk-wh-stock-col-recon-in') !== false, 'CSS overrides có cột đối soát');

echo "\n=== 8. Template Hàng hoá: thứ tự cột Giá vốn ===\n";
$tplPs = file_get_contents('layouts/v7/modules/Vtiger/partials/MkSalesPosInlineDetail.tpl');
$posTon = strpos($tplPs, '<th class="is-num">Tồn hiện tại</th>');
$posCost = strpos($tplPs, '<th class="is-num">Giá vốn</th>');
$posLoc = strpos($tplPs, '<th>Vị trí lưu kho</th>');
ok($posTon !== false && $posCost !== false && $posLoc !== false, 'Có 3 cột Tồn/Giá vốn/Vị trí');
ok($posTon < $posCost, 'Giá vốn nằm SAU Tồn hiện tại (gần hơn)');
ok($posCost < $posLoc, 'Giá vốn nằm TRƯỚC Vị trí lưu kho');

echo "\n=== 9. Dọn dẹp ===\n";
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch_item WHERE batchid IN (SELECT batchid FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?)', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($whCode));
foreach (array($pid1, $pid2) as $pid) {
	$adb->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($pid));
	$adb->pquery('DELETE FROM vtiger_productsservices WHERE productsservicesid = ?', array($pid));
}
@unlink($xlsxA);
@unlink($xlsxB);
echo "  Đã xoá dữ liệu test\n";

echo "\n========================================\n";
echo "  PASS: $pass | FAIL: $fail\n";
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
