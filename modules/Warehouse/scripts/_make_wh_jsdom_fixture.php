<?php
/**
 * Sinh fixture cho test jsdom màn Kho (WhDetail):
 *  - /tmp/mkjsdom/wh_page.html   : trang Kho render thật (template + script + state JSON)
 *  - /tmp/mkjsdom/wh_api.json    : payload API thật (đối soát + state kho)
 *
 * Chạy: php modules/Warehouse/scripts/_make_wh_jsdom_fixture.php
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

global $current_user, $adb;
$current_user = Users::getActiveAdminUser();
$adb = PearDatabase::getInstance();

$outDir = '/tmp/mkjsdom';
if (!is_dir($outDir)) {
	mkdir($outDir, 0777, true);
}

// ---------------------------------------------------------------
// 1. Chọn kho (ưu tiên kho có nhiều tồn nhất)
// ---------------------------------------------------------------
$rs = $adb->pquery(
	'SELECT warehouse_id, SUM(quantity) AS q FROM vtiger_warehouse_stock GROUP BY warehouse_id ORDER BY q DESC LIMIT 1',
	array()
);
$whCode = $rs && $adb->num_rows($rs) > 0 ? trim((string) $adb->query_result($rs, 0, 'warehouse_id')) : 'WH-001';
echo "Kho: $whCode\n";

require_once 'modules/Warehouse/models/WhMgmtService.php';
require_once 'modules/Warehouse/helpers/StockReconcileHelper.php';

// ---------------------------------------------------------------
// 1b. Nếu kho chọn chưa có đợt import → tạo kho fixture riêng (2 đợt import)
// ---------------------------------------------------------------
require_once 'modules/Warehouse/helpers/StockExcelImportHelper.php';

function makeFixtureXlsx(array $headers, array $rows, $suffix) {
	require_once 'libraries/PHPExcel/PHPExcel.php';
	$book = new PHPExcel();
	$sheet = $book->setActiveSheetIndex(0);
	foreach ($headers as $i => $h) {
		$sheet->setCellValueByColumnAndRow($i, 1, $h);
	}
	$r = 2;
	foreach ($rows as $row) {
		foreach ($row as $i => $v) {
			$sheet->setCellValueByColumnAndRow($i, $r, (string) $v);
		}
		$r++;
	}
	$path = sys_get_temp_dir() . '/wh_jsdom_fixture_' . $suffix . '_' . date('His') . '.xlsx';
	PHPExcel_IOFactory::createWriter($book, 'Excel2007')->save($path);
	return $path;
}

$batches = Warehouse_StockReconcile_Helper::listBatches($adb, $whCode, 50);
$fixtureWh = $whCode;
$seededProductIds = array();
$seededFiles = array();

if (empty($batches)) {
	echo "  Kho $whCode chưa có đợt import → tạo kho fixture 'WH-JSDOM-TEST'\n";
	$fixtureWh = 'WH-JSDOM-TEST';
	$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch_item WHERE batchid IN (SELECT batchid FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?)', array($fixtureWh));
	$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?', array($fixtureWh));
	$adb->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($fixtureWh));
	$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($fixtureWh));
	$whId = (int) $adb->getUniqueID('vtiger_warehouse');
	$adb->pquery(
		'INSERT INTO vtiger_warehouse (warehouseid, code, name, type, status, createdtime, updatedtime, deleted)
		 VALUES (?,?,?,?,?,?,?,0)',
		array($whId, $fixtureWh, 'Kho fixture jsdom', 'branch', 'active', date('Y-m-d H:i:s'), date('Y-m-d H:i:s'))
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
	$seededProductIds[] = $mkProduct('JSDOM-SKU-01', 'Hàng jsdom 01');
	$seededProductIds[] = $mkProduct('JSDOM-SKU-02', 'Hàng jsdom 02');

	$headers = array('Mã hàng', 'Tên hàng', 'Lô', 'Hạn dùng', 'Vị trí', 'Tồn cuối kì', 'Giá');
	$fileA = makeFixtureXlsx($headers, array(
		array('JSDOM-SKU-01', 'Hàng jsdom 01', 'LOT-A', '', 'KHO-1', 100, 50000),
		array('JSDOM-SKU-02', 'Hàng jsdom 02', 'LOT-B', '', 'KHO-1', 40, 30000),
	), 'a');
	$fileB = makeFixtureXlsx($headers, array(
		array('JSDOM-SKU-01', 'Hàng jsdom 01', 'LOT-A', '', 'KHO-1', 130, 50000),
		array('JSDOM-SKU-02', 'Hàng jsdom 02', 'LOT-B', '', 'KHO-1', 55, 30000),
	), 'b');
	$seededFiles = array($fileA, $fileB);
	Warehouse_StockExcelImport_Helper::import($adb, $fixtureWh, $fileA, true, (int) $current_user->id, 'file_dot_1.xlsx');
	Warehouse_StockExcelImport_Helper::import($adb, $fixtureWh, $fileB, true, (int) $current_user->id, 'file_dot_2.xlsx');
	$whCode = $fixtureWh;
	$batches = Warehouse_StockReconcile_Helper::listBatches($adb, $whCode, 50);
	echo "  Đã seed 2 đợt import cho $fixtureWh\n";
}

$data = Warehouse_WhMgmtService::getWarehouseData($adb, $whCode);
echo "  Tồn: " . count($data['stock']) . " dòng\n";
echo "  Đợt import: " . count($batches) . "\n";

// Payload đối soát (giống hệt API mode=stock_reconcile).
$recon = Warehouse_StockReconcile_Helper::buildReconciliation($adb, $whCode, 0);
if (empty($recon['batches'])) {
	$recon['batches'] = $batches;
}

// ---------------------------------------------------------------
// 2. Render template thật (WhDetail.tpl) qua Vtiger_Viewer
// ---------------------------------------------------------------
$viewer = new Vtiger_Viewer();
$viewer->setTemplateDir(dirname(__DIR__, 3) . '/layouts/v7');
$compileDir = sys_get_temp_dir() . '/smarty_wh_fixture';
if (!is_dir($compileDir)) {
	mkdir($compileDir, 0777, true);
}
$viewer->setCompileDir($compileDir);
$viewer->setCacheDir($compileDir . '_cache');
$viewer->assign('MODULE', 'Warehouse');
$viewer->assign('MK_WH_ID', $whCode);
$viewer->assign('MK_WH_CAN_WRITE', 1);
$viewer->assign('MK_WH_CAN_QC', 1);
$viewer->assign('MK_WH_CAN_PRINT', 1);
$viewer->assign('MK_WH_CAN_ADMIN', 0);
$viewer->assign('MK_WH_USER_NAME', 'Admin Kiểm Thử');
try {
	$html = $viewer->view('modules/Warehouse/WhDetail.tpl', 'Vtiger', true);
} catch (Throwable $e) {
	echo "  Render lỗi: " . $e->getMessage() . "\n";
	$html = '';
}
if (!is_string($html) || strlen($html) < 500) {
	// Fallback: thay biến Smarty bằng tay trong file .tpl.
	$tplSrc = file_get_contents('layouts/v7/modules/Warehouse/WhDetail.tpl');
	$map = array(
		'{$MK_WH_ID|escape:\'html\'}' => $whCode,
		'{$MK_WH_CAN_WRITE|default:0}' => '1',
		'{$MK_WH_CAN_QC|default:0}' => '1',
		'{$MK_WH_CAN_PRINT|default:0}' => '1',
		'{$MK_WH_CAN_ADMIN|default:0}' => '0',
		'{$MK_WH_USER_NAME|escape:\'html\'}' => 'Admin Kiểm Thử',
	);
	$html = strtr($tplSrc, $map);
	echo "  (fallback: thay biến Smarty thủ công)\n";
}
echo "  Render WhDetail.tpl: " . strlen($html) . " bytes\n";

// ---------------------------------------------------------------
// 3. Dựng trang HTML đầy đủ cho jsdom
// ---------------------------------------------------------------
$warehouses = Warehouse_WhMgmtService::listWarehouses($adb);
$state = array(
	'warehouses' => $warehouses,
	'transfers' => array(),
	'data' => array($whCode => $data),
	'settings' => Warehouse_WhMgmtService::publicSettings(),
	'canStockFillAdmin' => 0,
);
$stateJson = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
file_put_contents($outDir . '/wh_state.json', $stateJson);

$page = "<!DOCTYPE html>\n<html lang=\"vi\">\n<head>\n<meta charset=\"utf-8\" />\n"
	. "<title>Fixture Kho</title>\n</head>\n<body class=\"mk-wh-proto-ready\">\n"
	. "<script>window.MK_WH_DB_STATE = " . $stateJson . ";</script>\n"
	. "<script>window.MK_WH_PRODUCT_CATALOG = [];</script>\n"
	. $html . "\n"
	. "</body>\n</html>\n";
file_put_contents($outDir . '/wh_page.html', $page);
echo "Đã ghi wh_page.html (" . strlen($page) . " bytes)\n";
file_put_contents($outDir . '/wh_state.json', $stateJson);
echo "Đã ghi wh_state.json\n";

// ---------------------------------------------------------------
// 4. Xuất JSON phục vụ test
// ---------------------------------------------------------------
file_put_contents(
	$outDir . '/wh_stock.json',
	json_encode(array('warehouse' => $whCode, 'stock' => $data['stock']), JSON_UNESCAPED_UNICODE)
);
file_put_contents(
	$outDir . '/wh_batches.json',
	json_encode($batches, JSON_UNESCAPED_UNICODE)
);
file_put_contents(
	$outDir . '/wh_recon.json',
	json_encode($recon, JSON_UNESCAPED_UNICODE)
);

// Payload cho từng batch (để test click "Xem" đổi đợt).
$perBatch = array();
foreach ($batches as $b) {
	$bid = (int) $b['batchid'];
	$perBatch[(string) $bid] = Warehouse_StockReconcile_Helper::buildReconciliation($adb, $whCode, $bid);
}
file_put_contents(
	$outDir . '/wh_recon_batches.json',
	json_encode($perBatch, JSON_UNESCAPED_UNICODE)
);
echo "Đã ghi wh_stock.json / wh_batches.json / wh_recon.json / wh_recon_batches.json\n";

// ---------------------------------------------------------------
// 5. Kiểm tra nhanh markup lấy được
// ---------------------------------------------------------------
$checks = array(
	'Bảng tồn' => 'id="mkWhProtoStockTbody"',
	'3 cột đối soát + Tồn cuối (th)' => 'mk-wh-stock-col-recon-before',
	'Cột Tồn cuối (qty)' => 'mk-wh-stock-col-qty',
	'Modal đối soát' => 'id="mkWhReconModal"',
	'Khối lịch sử' => 'id="mkWhReconHistory"',
);
foreach ($checks as $label => $needle) {
	echo "  " . (strpos($page, $needle) !== false ? "[OK]  " : "[MISS] ") . $label . "\n";
}

// ---------------------------------------------------------------
// 6. Dọn dữ liệu seed (fixture đã lưu đủ vào file)
// ---------------------------------------------------------------
if ($fixtureWh === 'WH-JSDOM-TEST') {
	$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch_item WHERE batchid IN (SELECT batchid FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?)', array($fixtureWh));
	$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?', array($fixtureWh));
	$adb->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($fixtureWh));
	$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($fixtureWh));
	foreach ($seededProductIds as $pid) {
		$adb->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($pid));
		$adb->pquery('DELETE FROM vtiger_productsservices WHERE productsservicesid = ?', array($pid));
	}
	foreach ($seededFiles as $f) {
		@unlink($f);
	}
	echo "Đã dọn dữ liệu seed WH-JSDOM-TEST\n";
}

echo "DONE\n";
