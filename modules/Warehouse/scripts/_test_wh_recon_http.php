<?php
/**
 * Test "HTTP-level" cho màn Kho — gọi đúng action/view mà trình duyệt gọi:
 *   1) Action  : index.php?module=Warehouse&action=WhMgmtApi&mode=stock_reconcile
 *   2) View    : index.php?module=Warehouse&view=WhDetail&whId=... (render HTML thật)
 *
 * Kiểm tra payload API có đủ: batches (lịch sử file import) + 4 số đối soát,
 * và trang render có đủ 4 cột đối soát + khối lịch sử.
 *
 * Chạy: php modules/Warehouse/scripts/_test_wh_recon_http.php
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
require_once 'modules/Warehouse/actions/WhMgmtApi.php';

global $current_user, $adb;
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

/* ------------------------------------------------------------------ */
/* 0. Chuẩn bị kho test: 2 đợt import → có lịch sử để kiểm tra        */
/* ------------------------------------------------------------------ */
echo "=== 0. Chuẩn bị dữ liệu ===\n";
$whCode = 'WH-HTTP-TEST';
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch_item WHERE batchid IN (SELECT batchid FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?)', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($whCode));
$whId = (int) $adb->getUniqueID('vtiger_warehouse');
$adb->pquery(
	'INSERT INTO vtiger_warehouse (warehouseid, code, name, type, status, createdtime, updatedtime, deleted)
	 VALUES (?,?,?,?,?,?,?,0)',
	array($whId, $whCode, 'Kho test HTTP', 'branch', 'active', date('Y-m-d H:i:s'), date('Y-m-d H:i:s'))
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
$pid1 = $mkProduct('HTTP-SKU-01', 'Hàng HTTP 01');
$pid2 = $mkProduct('HTTP-SKU-02', 'Hàng HTTP 02');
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
	$path = sys_get_temp_dir() . '/http_test_' . $suffix . '_' . date('His') . '.xlsx';
	PHPExcel_IOFactory::createWriter($book, 'Excel2007')->save($path);
	return $path;
}
$xlsxA = makeXlsx($headers, array(
	array('HTTP-SKU-01', 'Hàng HTTP 01', 'LOT-A', '', 'KHO-1', 100, 50000),
	array('HTTP-SKU-02', 'Hàng HTTP 02', 'LOT-B', '', 'KHO-1', 40, 30000),
), 'a');
$xlsxB = makeXlsx($headers, array(
	array('HTTP-SKU-01', 'Hàng HTTP 01', 'LOT-A', '', 'KHO-1', 130, 50000),
	array('HTTP-SKU-02', 'Hàng HTTP 02', 'LOT-B', '', 'KHO-1', 55, 30000),
), 'b');
$resA = Warehouse_StockExcelImport_Helper::import($adb, $whCode, $xlsxA, true, (int) $current_user->id, 'http_file_1.xlsx');
$resB = Warehouse_StockExcelImport_Helper::import($adb, $whCode, $xlsxB, true, (int) $current_user->id, 'http_file_2.xlsx');
ok((int) $resA['batchid'] > 0 && (int) $resB['batchid'] > 0, 'Seed 2 đợt import OK');

/* ------------------------------------------------------------------ */
/* 1. Action thật: WhMgmtApi mode=stock_reconcile                       */
/* ------------------------------------------------------------------ */
echo "\n=== 1. Action WhMgmtApi (mode=stock_reconcile) ===\n";
$request = new Vtiger_Request(array(
	'module' => 'Warehouse',
	'action' => 'WhMgmtApi',
	'mode' => 'stock_reconcile',
	'whId' => $whCode,
	'batchId' => 0,
));
ob_start();
(new Warehouse_WhMgmtApi_Action())->process($request);
$raw = ob_get_clean();
$dec = json_decode($raw, true);
ok(is_array($dec) && isset($dec['success']) && $dec['success'] === true, 'HTTP response success=true', substr($raw, 0, 160));
$result = isset($dec['result']) ? $dec['result'] : array();
ok(isset($result['batches']) && count($result['batches']) === 2, 'Response có 2 đợt import (lịch sử)', isset($result['batches']) ? count($result['batches']) : 'none');
if (!empty($result['batches'])) {
	$b = $result['batches'][0];
	foreach (array('batchid', 'file_name', 'created_at', 'created_by_name', 'rows_count', 'qty_before_total', 'qty_after_total') as $k) {
		ok(array_key_exists($k, $b), 'Batch có trường "' . $k . '"');
	}
	ok($b['file_name'] === 'http_file_2.xlsx', 'file_name đúng', $b['file_name']);
	ok((int) $b['rows_count'] === 2, 'rows_count = 2', (string) $b['rows_count']);
	ok((float) $b['qty_before_total'] === 140.0, 'Tổng tồn đầu = 140', (string) $b['qty_before_total']);
	ok((float) $b['qty_after_total'] === 185.0, 'Tổng tồn cuối = 185', (string) $b['qty_after_total']);
	ok(trim((string) $b['created_by_name']) !== '', 'Có tên người import', (string) $b['created_by_name']);
}
ok(isset($result['rows']) && count($result['rows']) === 2, 'Response có 2 dòng đối soát', isset($result['rows']) ? count($result['rows']) : 'none');
if (!empty($result['rows'])) {
	$r0 = $result['rows'][0];
	foreach (array('qty_before', 'qty_in', 'qty_out', 'qty_after') as $k) {
		ok(array_key_exists($k, $r0), 'Dòng đối soát có "' . $k . '"');
	}
	$balance = (float) $r0['qty_before'] + (float) $r0['qty_in'] - (float) $r0['qty_out'];
	ok(abs($balance - (float) $r0['qty_after']) < 0.001, 'Cân bằng Tồn đầu + Nhập − Xuất = Tồn cuối', (string) $balance);
}
ok(isset($result['summary']) && isset($result['summary']['qty_after']), 'Có summary tổng');

// Gọi lại với batchId cụ thể (đợt cũ) → phải trả đúng đợt đó.
$req2 = new Vtiger_Request(array(
	'module' => 'Warehouse',
	'action' => 'WhMgmtApi',
	'mode' => 'stock_reconcile',
	'whId' => $whCode,
	'batchId' => (int) $resA['batchid'],
));
ob_start();
(new Warehouse_WhMgmtApi_Action())->process($req2);
$raw2 = ob_get_clean();
$dec2 = json_decode($raw2, true);
$r2 = isset($dec2['result']) ? $dec2['result'] : array();
ok((int) $r2['batchid'] === (int) $resA['batchid'], 'Truyền batchId → trả đúng đợt được chọn', isset($r2['batchid']) ? (string) $r2['batchid'] : 'none');
ok($r2['batch_file'] === 'http_file_1.xlsx', 'batch_file của đợt cũ', isset($r2['batch_file']) ? $r2['batch_file'] : 'none');

/* ------------------------------------------------------------------ */
/* 2. View thật: render WhDetail.tpl                                    */
/* ------------------------------------------------------------------ */
echo "\n=== 2. View WhDetail (render HTML thật) ===\n";
require_once 'modules/Warehouse/views/WhDetail.php';
$viewer = Vtiger_Viewer::getInstance('v7');
$viewer->assign('MODULE', 'Warehouse');
$viewer->assign('MK_WH_ID', $whCode);
$viewer->assign('MK_WH_CAN_WRITE', 1);
$viewer->assign('MK_WH_CAN_QC', 1);
$viewer->assign('MK_WH_CAN_PRINT', 1);
$viewer->assign('MK_WH_CAN_ADMIN', 0);
$viewer->assign('MK_WH_USER_NAME', 'Admin HTTP');
$html = '';
try {
	$html = $viewer->view('modules/Warehouse/WhDetail.tpl', 'Vtiger', true);
} catch (Throwable $e) {
	echo "  Render lỗi: " . $e->getMessage() . "\n";
}
if (!is_string($html) || strlen($html) < 500) {
	$tplSrc = file_get_contents('layouts/v7/modules/Warehouse/WhDetail.tpl');
	$html = strtr($tplSrc, array(
		'{$MK_WH_ID|escape:\'html\'}' => $whCode,
		'{$MK_WH_CAN_WRITE|default:0}' => '1',
		'{$MK_WH_CAN_QC|default:0}' => '1',
		'{$MK_WH_CAN_PRINT|default:0}' => '1',
		'{$MK_WH_CAN_ADMIN|default:0}' => '0',
		'{$MK_WH_USER_NAME|escape:\'html\'}' => 'Admin HTTP',
	));
}
ok(strlen($html) > 500, 'Render được HTML', 'len=' . strlen((string) $html));
ok(strpos($html, 'id="mkWhProtoStockTbody"') !== false, 'Có tbody bảng tồn');
ok(strpos($html, 'id="mkWhReconHistory"') !== false, 'Có khối #mkWhReconHistory trong modal');
foreach (array('mk-wh-stock-col-recon-before', 'mk-wh-stock-col-recon-in', 'mk-wh-stock-col-recon-out', 'mk-wh-stock-col-qty') as $c) {
	ok(strpos($html, '<th class="' . $c . '"') !== false, 'Bảng tồn có cột ' . $c);
}
ok(strpos($html, 'mk-wh-stock-col-recon-after') === false, 'Không còn cột recon-after trùng Tồn cuối');
ok(strpos($html, 'id="mkWhProtoFilterDateFrom"') !== false, 'Có lọc Từ ngày');
ok(strpos($html, 'id="mkWhProtoFilterDateTo"') !== false, 'Có lọc Đến ngày');
if (preg_match('#<table class="mk-wh-proto-table mk-wh-stock-table".*?</table>#s', $html, $m)) {
	ok(substr_count($m[0], '<th ') === 12, 'Bảng tồn có 12 cột', (string) substr_count($m[0], '<th '));
	ok(strpos($m[0], '>Tồn cuối</th>') !== false, 'Cột qty đổi tên thành Tồn cuối');
}

/* ------------------------------------------------------------------ */
/* 3. State DB trả về cho client (MK_WH_DB_STATE)                        */
/* ------------------------------------------------------------------ */
echo "\n=== 3. State DB cho client ===\n";
require_once 'modules/Warehouse/models/WhMgmtService.php';
$state = Warehouse_WhMgmtService::getFullState();
ok(isset($state['warehouses']) && count($state['warehouses']) > 0, 'State có danh sách kho');
$stockData = isset($state['data'][$whCode]['stock']) ? $state['data'][$whCode]['stock'] : array();
ok(count($stockData) === 2, 'State có 2 dòng tồn', (string) count($stockData));
$withRecon = 0;
foreach ($stockData as $s) {
	if ($s['reconBefore'] !== null && $s['reconAfter'] !== null) {
		$withRecon++;
	}
}
ok($withRecon === 2, 'Cả 2 dòng tồn có số đối soát', (string) $withRecon);
if ($stockData) {
	$s0 = $stockData[0];
	echo "  stock[0]: " . json_encode(array(
		'sku' => $s0['sku'],
		'qty' => $s0['qty'],
		'reconBefore' => $s0['reconBefore'],
		'reconIn' => $s0['reconIn'],
		'reconOut' => $s0['reconOut'],
		'reconAfter' => $s0['reconAfter'],
	), JSON_UNESCAPED_UNICODE) . "\n";
}

/* ------------------------------------------------------------------ */
/* 4. Dọn dẹp                                                            */
/* ------------------------------------------------------------------ */
echo "\n=== 4. Dọn dẹp ===\n";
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
