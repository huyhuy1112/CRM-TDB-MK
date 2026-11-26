<?php
/**
 * Test với file thật của khách: BaoCaoXuatNhapTonChiTiet_KV05102026-150608-395.xlsx
 * Chạy: php modules/Warehouse/scripts/_test_stock_reconcile_real.php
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
require_once 'modules/Warehouse/helpers/StockExcelImportHelper.php';
require_once 'modules/Warehouse/helpers/StockReconcileHelper.php';

global $current_user;
$current_user = Users::getActiveAdminUser();
$adb = PearDatabase::getInstance();

$pass = 0;
$fail = 0;
function ok($cond, $label, $extra = '') {
	global $pass, $fail;
	if ($cond) { $pass++; echo "  [PASS] $label\n"; }
	else { $fail++; echo "  [FAIL] $label" . ($extra !== '' ? " :: $extra" : "") . "\n"; }
}

$src = 'input/BaoCaoXuatNhapTonChiTiet_KV05102026-150608-395.xlsx';
if (!file_exists($src)) {
	echo "Không tìm thấy file: $src\n";
	exit(1);
}
$tmp = sys_get_temp_dir() . '/real_recon_' . date('His') . '.xlsx';
copy($src, $tmp);

$wh = 'WH-TEST-REAL2';
$adb->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($wh));
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?', array($wh));
$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($wh));
$wid = (int) $adb->getUniqueID('vtiger_warehouse');
$adb->pquery(
	'INSERT INTO vtiger_warehouse (warehouseid, code, name, type, status, createdtime, updatedtime, deleted) VALUES (?,?,?,?,?,?,?,0)',
	array($wid, $wh, 'Kho test file thật', 'branch', 'active', date('Y-m-d H:i:s'), date('Y-m-d H:i:s'))
);

echo "=== Import file thật ===\n";
$res = Warehouse_StockExcelImport_Helper::import($adb, $wh, $tmp, true, (int) $current_user->id, basename($src));
$st = $res['stats'];
echo "  stats: " . json_encode($st, JSON_UNESCAPED_UNICODE) . "\n";
ok((int) $st['excel'] === 104, 'Đọc 104 dòng Excel');
ok((int) $st['matched'] === 86, 'Khớp 86 hàng hoá');
ok((int) $st['skipped_unknown_sku'] === 18, 'Bỏ qua 18 mã lạ');
ok((int) $st['created_sku'] === 0, 'KHÔNG tạo hàng hoá mới');
ok(count($res['unknown_sku']) === 18, 'Danh sách 18 mã lạ trả về');
foreach ($res['unknown_sku'] as $u) {
	if (trim((string) $u['sku']) === '' || !isset($u['rows'])) {
		ok(false, 'Mã lạ thiếu sku/rows', json_encode($u));
		break;
	}
}
ok(true, 'Mọi mã lạ đều có sku + số dòng');

// Không SKU lạ nào lọt vào tồn kho
$rs = $adb->pquery(
	'SELECT COUNT(*) AS c FROM vtiger_warehouse_stock WHERE warehouse_id = ?',
	array($wh)
);
$stockCount = (int) $adb->query_result($rs, 0, 'c');
ok($stockCount === 86, 'Tồn kho chỉ có 86 dòng (không SKU lạ)', (string) $stockCount);

$unknownSkus = array();
foreach ($res['unknown_sku'] as $u) {
	$unknownSkus[] = $u['sku'];
}
$leak = 0;
foreach ($unknownSkus as $sku) {
	$rs = $adb->pquery(
		'SELECT COUNT(*) AS c FROM vtiger_warehouse_stock WHERE warehouse_id = ? AND product_key LIKE ?',
		array($wh, '%|' . $sku . '|%')
	);
	$leak += (int) $adb->query_result($rs, 0, 'c');
}
ok($leak === 0, 'Không SKU lạ nào lọt vào bảng tồn kho', (string) $leak);

echo "\n=== Đối soát ===\n";
$rec = Warehouse_StockReconcile_Helper::buildReconciliation($adb, $wh, 0);
ok($rec['success'] === true, 'Đối soát thành công');
echo "  rows=" . count($rec['rows']) . " hidden={$rec['hidden_count']}\n";
ok(count($rec['rows']) === 86, 'Bảng đối soát đủ 86 dòng', (string) count($rec['rows']));
ok((int) $rec['hidden_count'] === 0, 'Không ẩn dòng nào của SKU đã tồn tại trong Hàng hoá', (string) $rec['hidden_count']);

$bad = 0;
$sumIn = 0.0;
foreach ($rec['rows'] as $r) {
	if (abs((float) $r['qty_before'] + (float) $r['qty_in'] - (float) $r['qty_out'] - (float) $r['qty_after']) > 0.001) {
		$bad++;
	}
	$sumIn += (float) $r['qty_in'];
}
ok($bad === 0, 'Mọi dòng cân bằng: đầu + nhập − xuất = cuối', (string) $bad);
ok(abs($sumIn - (float) $rec['summary']['qty_after']) < 0.001, 'Tổng nhập = tổng tồn cuối');

echo "\n=== Dọn dẹp ===\n";
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch_item WHERE batchid IN (SELECT batchid FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?)', array($wh));
$adb->pquery('DELETE FROM vtiger_warehouse_stock_batch WHERE warehouse_id = ?', array($wh));
$adb->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($wh));
$adb->pquery('DELETE FROM vtiger_warehouse WHERE code = ?', array($wh));
@unlink($tmp);
echo "  OK\n";

echo "\n========================================\n";
echo "  PASS: $pass | FAIL: $fail\n";
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
