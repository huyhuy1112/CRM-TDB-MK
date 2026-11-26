<?php
/**
 * Test E2E: Import tồn kho (chặn SKU lạ) + Đối soát tồn kho.
 *
 * Chạy: php modules/Warehouse/scripts/_test_stock_reconcile.php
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

echo "=== 0. Schema ===\n";
$rs = $adb->pquery("SHOW TABLES LIKE 'vtiger_warehouse_stock_batch'", array());
ok($rs && $adb->num_rows($rs) > 0, 'Bảng vtiger_warehouse_stock_batch tồn tại');
$rs = $adb->pquery("SHOW TABLES LIKE 'vtiger_warehouse_stock_batch_item'", array());
ok($rs && $adb->num_rows($rs) > 0, 'Bảng vtiger_warehouse_stock_batch_item tồn tại');

echo "\n=== 1. Chuẩn bị dữ liệu ===\n";
// Kho test
$whCode = 'WH-TEST-RECON';
$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($whCode));
$whId = (int) $adb->getUniqueID('vtiger_warehouse');
$adb->pquery(
	'INSERT INTO vtiger_warehouse (warehouseid, code, name, type, status, createdtime, updatedtime, deleted)
	 VALUES (?,?,?,?,?,?,?,0)',
	array($whId, $whCode, 'Kho test đối soát', 'branch', 'active', date('Y-m-d H:i:s'), date('Y-m-d H:i:s'))
);
echo "  Kho test: $whCode\n";

// 2 hàng hoá: 1 có SKU trong catalog, 1 không có (SKU lạ)
$mkProduct = function ($sku, $name) use ($current_user, $adb) {
	$rm = Vtiger_Record_Model::getCleanInstance('ProductsServices');
	$rm->set('productsservicesname', $name);
	$rm->set('sku', $sku);
	$rm->set('item_type', 'Product');
	$rm->set('assigned_user_id', (int) $current_user->id);
	$rm->save();
	return (int) $rm->getId();
};
$pidKnown = $mkProduct('RECON-KNOWN-01', 'Hàng hoá đã có');
echo "  Hàng hoá có sẵn: #$pidKnown (RECON-KNOWN-01)\n";

// File Excel test: 1 SKU có, 1 SKU lạ
$xlsx = sys_get_temp_dir() . '/recon_test_' . date('His') . '.xlsx';
require_once 'libraries/PHPExcel/PHPExcel.php';
$book = new PHPExcel();
$sheet = $book->setActiveSheetIndex(0);
$headers = array('Mã hàng', 'Tên hàng', 'Lô', 'Hạn dùng', 'Vị trí', 'Tồn cuối kì', 'Giá');
foreach ($headers as $i => $h) {
	$sheet->setCellValueByColumnAndRow($i, 1, $h);
}
$data = array(
	array('RECON-KNOWN-01', 'Hàng hoá đã có', 'LOT-A', '', 'KHO-1', 100, 50000),
	array('RECON-UNKNOWN-99', 'Mã lạ chưa có trong hàng hoá', 'LOT-B', '', 'KHO-1', 55, 30000),
);
$r = 2;
foreach ($data as $row) {
	foreach ($row as $i => $v) {
		$sheet->setCellValueByColumnAndRow($i, $r, (string) $v);
	}
	$r++;
}
PHPExcel_IOFactory::createWriter($book, 'Excel2007')->save($xlsx);
echo "  File Excel: $xlsx\n";

echo "\n=== 2. Import: SKU lạ bị chặn ===\n";
$res = Warehouse_StockExcelImport_Helper::import($adb, $whCode, $xlsx, true, (int) $current_user->id, 'recon_test.xlsx');
$st = $res['stats'];
echo "  stats: " . json_encode($st, JSON_UNESCAPED_UNICODE) . "\n";
echo "  unknown: " . json_encode($res['unknown_sku'], JSON_UNESCAPED_UNICODE) . "\n";

ok((int) $st['excel'] === 2, 'Đọc được 2 dòng Excel');
ok((int) $st['matched'] === 1, 'Chỉ 1 SKU khớp hàng hoá');
ok((int) $st['skipped_unknown_sku'] === 1, '1 SKU lạ bị bỏ qua');
ok((int) $st['created_sku'] === 0, 'KHÔNG tạo hàng hoá mới');
ok(count($res['unknown_sku']) === 1, 'Trả về danh sách 1 mã lạ');
ok(
	isset($res['unknown_sku'][0]['sku']) && $res['unknown_sku'][0]['sku'] === 'RECON-UNKNOWN-99',
	'Mã lạ đúng: RECON-UNKNOWN-99',
	json_encode($res['unknown_sku'])
);
ok(isset($res['unknown_sku'][0]['name']) && $res['unknown_sku'][0]['name'] !== '', 'Có tên mã lạ');

// Hàng hoá mới KHÔNG được tạo
$rs = $adb->pquery(
	'SELECT COUNT(*) AS c FROM vtiger_productsservices WHERE sku = ?',
	array('RECON-UNKNOWN-99')
);
ok((int) $adb->query_result($rs, 0, 'c') === 0, 'SKU lạ KHÔNG được tạo trong Hàng hoá');

// Tồn kho: chỉ SKU có trong hàng hoá
$rs = $adb->pquery(
	'SELECT product_key, quantity FROM vtiger_warehouse_stock WHERE warehouse_id = ?',
	array($whCode)
);
$stockRows = array();
while ($rs && ($row = $adb->fetchByAssoc($rs))) {
	$stockRows[] = $row;
}
echo "  stock rows: " . count($stockRows) . "\n";
ok(count($stockRows) === 1, 'Chỉ ghi 1 dòng tồn (SKU lạ không vào tồn kho)');
ok(
	strpos((string) $stockRows[0]['product_key'], 'RECON-UNKNOWN-99') === false,
	'Không có dòng tồn cho SKU lạ'
);
ok((float) $stockRows[0]['quantity'] === 100.0, 'Tồn SKU hợp lệ = 100');

echo "\n=== 3. Batch + snapshot ===\n";
$batchId = (int) $res['batchid'];
ok($batchId > 0, 'Tạo được batch id');
$rs = $adb->pquery(
	'SELECT sku, qty_before, qty_after FROM vtiger_warehouse_stock_batch_item WHERE batchid = ?',
	array($batchId)
);
$items = array();
while ($rs && ($row = $adb->fetchByAssoc($rs))) {
	$items[$row['sku']] = $row;
}
ok(count($items) === 1, 'Batch lưu 1 item (SKU lạ không vào batch)');
ok(isset($items['RECON-KNOWN-01']), 'Batch có SKU hợp lệ');
ok((float) $items['RECON-KNOWN-01']['qty_after'] === 100.0, 'qty_after = 100');
ok((float) $items['RECON-KNOWN-01']['qty_before'] === 0.0, 'qty_before = 0 (kho mới)');

echo "\n=== 4. Bảng đối soát ===\n";
$rec = Warehouse_StockReconcile_Helper::buildReconciliation($adb, $whCode, 0);
ok($rec['success'] === true, 'buildReconciliation trả success');
ok(count($rec['rows']) === 1, 'Bảng đối soát có 1 dòng (SKU lạ bị ẩn)');
if ($rec['rows']) {
	$row = $rec['rows'][0];
	echo "  row: " . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
	ok($row['sku'] === 'RECON-KNOWN-01', 'Dòng đúng SKU');
	ok((float) $row['qty_before'] === 0.0, 'Tồn đầu = 0');
	ok((float) $row['qty_after'] === 100.0, 'Tồn cuối = 100');
	ok((float) $row['qty_out'] === 0.0, 'Xuất = 0 (chưa có đơn bán giao)');
	ok((float) $row['qty_in'] === 100.0, 'Nhập = 100');
	// Cân bằng: đầu + nhập − xuất = cuối
	$balance = (float) $row['qty_before'] + (float) $row['qty_in'] - (float) $row['qty_out'];
	ok(abs($balance - (float) $row['qty_after']) < 0.001, 'Cân bằng: đầu + nhập − xuất = cuối', (string) $balance);
}
ok((int) $rec['hidden_count'] === 0, 'hidden_count = 0 (SKU lạ chưa vào batch)');
ok(isset($rec['period_from']) && $rec['period_from'] !== '', 'Có mốc kỳ đối soát');
echo "  kỳ: " . $rec['period_from'] . ' → ' . $rec['period_to'] . "\n";

echo "\n=== 5. Import lần 2 (có tồn cũ) ===\n";
// Tồn hiện tại = 100. Import lại file với tồn 150 → before=100, after=150
// File 2: CHỈ 1 dòng SKU hợp lệ, tồn = 150.
$book2 = new PHPExcel();
$sheet2 = $book2->setActiveSheetIndex(0);
foreach ($headers as $i => $h) {
	$sheet2->setCellValueByColumnAndRow($i, 1, $h);
}
$sheet2->setCellValueByColumnAndRow(0, 2, 'RECON-KNOWN-01');
$sheet2->setCellValueByColumnAndRow(1, 2, 'Hàng hoá đã có');
$sheet2->setCellValueByColumnAndRow(2, 2, 'LOT-A');
$sheet2->setCellValueByColumnAndRow(5, 2, '150');
$sheet2->setCellValueByColumnAndRow(6, 2, '50000');
$xlsx2 = sys_get_temp_dir() . '/recon_test2_' . date('His') . '.xlsx';
PHPExcel_IOFactory::createWriter($book2, 'Excel2007')->save($xlsx2);

$res2 = Warehouse_StockExcelImport_Helper::import($adb, $whCode, $xlsx2, true, (int) $current_user->id, 'recon_test2.xlsx');
ok((int) $res2['stats']['matched'] === 1, 'Lần 2 khớp 1 SKU');
ok((int) $res2['stats']['skipped_unknown_sku'] === 0, 'Lần 2 không có SKU lạ');

$rec2 = Warehouse_StockReconcile_Helper::buildReconciliation($adb, $whCode, 0);
ok(count($rec2['rows']) === 1, 'Đối soát lần 2 có 1 dòng');
if ($rec2['rows']) {
	$row = $rec2['rows'][0];
	echo "  row2: " . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
	ok((float) $row['qty_before'] === 100.0, 'Tồn đầu lần 2 = 100 (giữ tồn cũ)');
	ok((float) $row['qty_after'] === 150.0, 'Tồn cuối lần 2 = 150');
	ok((float) $row['qty_in'] === 50.0, 'Nhập lần 2 = 50 (150 − 100)');
}
ok($rec2['period_from'] !== $rec['period_from'], 'Kỳ lần 2 lấy từ batch trước');

echo "\n=== 6. Xuất từ đơn bán đã giao ===\n";
// Tạo SO đã giao + phiếu xuất liên kết để kiểm tra số xuất.
$soId = 0;
try {
	$so = Vtiger_Record_Model::getCleanInstance('SalesOrder');
	$so->set('subject', 'RECON TEST SO');
	$so->set('assigned_user_id', (int) $current_user->id);
	$so->save();
	$soId = (int) $so->getId();
	$adb->pquery(
		"UPDATE vtiger_salesorder SET sostatus = 'Delivered' WHERE salesorderid = ?",
		array($soId)
	);
	// Phiếu xuất
	$issueId = (int) $adb->getUniqueID('vtiger_goodsissue');
	$now = date('Y-m-d H:i:s');
	$adb->pquery(
		'INSERT INTO vtiger_goodsissue
		 (issueid, code, subject, issued_date, status, salesorder_id, warehouse_id, createdtime, updatedtime, deleted)
		 VALUES (?,?,?,?,?,?,?,?,?,0)',
		array($issueId, 'RECON-OUT-1', 'Phiếu xuất đối soát', date('Y-m-d'), 'completed', $soId, $whCode, $now, $now)
	);
	$itemId = (int) $adb->getUniqueID('vtiger_goodsissue_items');
	$adb->pquery(
		'INSERT INTO vtiger_goodsissue_items (itemid, issueid, productid, product_name, quantity, unit_price)
		 VALUES (?,?,?,?,?,?)',
		array($itemId, $issueId, $pidKnown, 'Hàng hoá đã có', 30.0, 50000)
	);
	echo "  SO #$soId (Delivered) + phiếu xuất #$issueId qty 30\n";
} catch (Exception $ex) {
	echo "  WARN: không tạo được SO/phiếu xuất: " . $ex->getMessage() . "\n";
}

if ($soId > 0) {
	$rec3 = Warehouse_StockReconcile_Helper::buildReconciliation($adb, $whCode, 0);
	if ($rec3['rows']) {
		$row = $rec3['rows'][0];
		echo "  row3: " . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
		ok((float) $row['qty_out'] === 30.0, 'Xuất = 30 (đơn bán Delivered)');
		ok((float) $row['qty_in'] === 80.0, 'Nhập = 50 + 30 = 80 (cân bằng)');
		$balance = (float) $row['qty_before'] + (float) $row['qty_in'] - (float) $row['qty_out'];
		ok(abs($balance - (float) $row['qty_after']) < 0.001, 'Vẫn cân bằng sau khi có xuất', (string) $balance);
	}
}

echo "\n=== 7. Dọn dẹp ===\n";
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch_item WHERE batchid IN (SELECT batchid FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?)', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($whCode));
$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($whCode));
if ($soId > 0) {
	$adb->pquery('DELETE FROM vtiger_goodsissue_items WHERE issueid IN (SELECT issueid FROM vtiger_goodsissue WHERE salesorder_id = ?)', array($soId));
	$adb->pquery('DELETE FROM vtiger_goodsissue WHERE salesorder_id = ?', array($soId));
	$adb->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($soId));
	$adb->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
	// Dọn notification sinh ra khi tạo/giao đơn test (nếu không sẽ tích tụ
	// trong chuông của user sau mỗi lần chạy test).
	$adb->pquery('DELETE FROM vtiger_notifications WHERE module = ? AND recordid = ?', array('SalesOrder', $soId));
	$adb->pquery('DELETE FROM bace_notification_schedule WHERE module = ? AND recordid = ?', array('SalesOrder', $soId));
}
$adb->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($pidKnown));
$adb->pquery('DELETE FROM vtiger_productsservices WHERE productsservicesid = ?', array($pidKnown));
@unlink($xlsx);
if (isset($xlsx2)) {
	@unlink($xlsx2);
}
echo "  Đã xoá dữ liệu test\n";

echo "\n========================================\n";
echo "  PASS: $pass | FAIL: $fail\n";
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
