<?php
/*+***********************************************************************************
 * Verify thật: mô phỏng đúng 2 nút trong Cài đặt khác → Báo cáo Google Sheet
 *   1) "Test kết nối"   → mode=test
 *   2) "Đẩy thử kho này" → mode=pushNow
 * Request được gửi đúng như trình duyệt: mode + code (top-level) + payload JSON.
 *
 * Chạy: docker exec vtiger_web php modules/Settings/Vtiger/scripts/_verify_push_to_sheet1.php
 *************************************************************************************/

chdir(dirname(__DIR__, 4));
error_reporting(E_ALL);
ini_set('display_errors', '1');
require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig);
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');
require_once 'modules/Settings/Vtiger/models/SheetReportConfig.php';
require_once 'modules/Settings/Vtiger/models/SheetReportRegistry.php';
require_once 'modules/Warehouse/models/WhMgmtService.php';
require_once 'modules/Warehouse/helpers/StockSheetExportHelper.php';
require_once 'modules/Leads/models/SheetImportService.php';

global $current_user;
$current_user = Users::getActiveAdminUser();
$db = PearDatabase::getInstance();

$cfg = Settings_Vtiger_SheetReportConfig_Model::get('warehouse_stock');
$sheetId = $cfg['spreadsheet_id'];
$pattern = $cfg['tab_pattern'] !== '' ? $cfg['tab_pattern'] : 'TonKho_{NAME}';
$sa = trim((string)Leads_SheetImportService::getSetting('service_account_json', ''));

echo "spreadsheet_id = $sheetId\n";
echo "tab_pattern   = $pattern\n\n";

/** Mô phỏng payload JS gửi (collectPayload). */
function collectPayload($code, $spreadsheetId, $tabPattern, $whId) {
	return array(
		'code' => $code,
		'spreadsheet_id' => $spreadsheetId,
		'tab_pattern' => $tabPattern,
		'enabled' => 1,
		'whId' => $whId,
	);
}

/** Mô phỏng request của trình duyệt (mode + code top-level + payload JSON). */
function makeRequest($mode, array $payload) {
	$vals = array(
		'module' => 'Vtiger',
		'parent' => 'Settings',
		'action' => 'SheetReportsAjax',
		'mode' => $mode,
		'code' => $payload['code'],
		'payload' => json_encode($payload),
	);
	return new Vtiger_Request($vals, $vals);
}

/** Resolve giống hệt server (resolveCode). */
function resolveCode(Vtiger_Request $request) {
	$raw = $request->getRaw('payload');
	$decoded = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : null;
	if (!is_array($decoded)) { $decoded = array(); }
	$code = trim((string)($decoded['code'] ?? ''));
	if ($code === '') { $code = trim((string)$request->get('code')); }
	return array($code, $decoded);
}

$fail = 0;
function ok($cond, $label, $extra = '') {
	global $fail;
	if ($cond) {
		echo "  [PASS] $label\n";
	} else {
		$fail++;
		echo "  [FAIL] $label" . ($extra !== '' ? " :: $extra" : '') . "\n";
	}
}

echo "=== NÚT 1: 'Test kết nối' (mode=test) ===\n";
$req = makeRequest('test', collectPayload('warehouse_stock', '', '', 'WH-001'));
list($code, $payload) = resolveCode($req);
ok($code === 'warehouse_stock', 'code lấy được từ request', "code=[$code]");
$meta = Settings_Vtiger_SheetReportRegistry_Model::get($code);
ok($meta !== null, 'Registry tra được báo cáo (KHÔNG lỗi "Không tìm thấy báo cáo """)');
$sheetIdUsed = trim((string)($payload['spreadsheet_id'] ?? ''));
if ($sheetIdUsed === '') { $sheetIdUsed = $cfg['spreadsheet_id']; }
try {
	$testResult = Warehouse_StockSheetExport_Helper::testConnection($sheetIdUsed);
	ok($testResult['success'] === true, 'testConnection() thành công');
	echo "        " . $testResult['message'] . "\n";
} catch (Exception $e) {
	ok(false, 'testConnection() không lỗi', $e->getMessage());
}

echo "\n=== NÚT 2: 'Đẩy thử kho này' (mode=pushNow) ===\n";
$whId = 'WH-001';
$warehouse = null;
foreach (Warehouse_WhMgmtService::listWarehouses($db) as $w) {
	if ((string)$w['id'] === (string)$whId) { $warehouse = $w; break; }
}
ok($warehouse !== null, 'Tìm thấy kho', $whId);

$tab = Warehouse_StockSheetExport_Helper::tabNameFor($warehouse, $pattern);
echo "  tab đích = $tab\n";
ok($tab === 'Sheet1', 'Tab đích đúng "Sheet1" (dùng đúng tên người dùng nhập)', "got=$tab");

// Lấy dữ liệu tồn (giống stockRowsForWarehouse)
$data = Warehouse_WhMgmtService::getWarehouseData($db, $whId);
$stock = isset($data['stock']) && is_array($data['stock']) ? $data['stock'] : array();
$rows = array();
foreach ($stock as $s) {
	$rows[] = array(
		'sku' => (string)($s['sku'] ?? ''), 'name' => (string)($s['name'] ?? ''),
		'lot' => (string)($s['lot'] ?? ''), 'expiry' => (string)($s['expiry'] ?? ''),
		'price' => (float)($s['price'] ?? 0), 'location' => (string)($s['location'] ?? ''),
		'unit' => (string)($s['unit'] ?? ''), 'reconBefore' => (float)($s['reconBefore'] ?? 0),
		'reconIn' => (float)($s['reconIn'] ?? 0), 'reconOut' => (float)($s['reconOut'] ?? 0),
		'qty' => (float)($s['qty'] ?? 0),
	);
}
echo "  số dòng tồn = " . count($rows) . "\n";

$before = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
echo "  Sheet '$tab' TRƯỚC khi push: $before dòng\n";

// Reset tab về trống để test chạy lặp lại được (idempotent).
if (getenv('MK_KEEP_SHEET') !== '1') {
	Leads_SheetImportService::clearSheetRange($sheetId, $tab . '!A1:Z2000', $sa);
	$before = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
	echo "  Đã reset tab '$tab' về trống: còn $before dòng\n";
	ok($before === 0, 'Reset tab sạch trước khi test', "còn $before dòng");
}

$push = function () use ($db, $sheetId, $tab, $rows, $warehouse, $pattern) {
	return Warehouse_StockSheetExport_Helper::push($db, array(
		'spreadsheet_id' => $sheetId,
		'tab' => $tab,
		'rows' => $rows,
		'warehouse' => $warehouse,
		'keyPattern' => $pattern,
	));
};

// --- Push lần 1 ---
try {
	$r1 = $push();
} catch (Throwable $e) {
	echo "  LỖI khi push lần 1: " . $e->getMessage() . "\n";
	echo "  tại: " . $e->getFile() . ':' . $e->getLine() . "\n";
	echo $e->getTraceAsString() . "\n";
	exit(1);
}
echo "  Lần 1: " . $r1['message'] . "\n";
ok($r1['success'] === true, 'Push lần 1 thành công');
$after1 = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
echo "  Sheet sau lần 1: $after1 dòng\n";
ok($after1 === count($rows) + 1, 'Sheet có N dòng + 1 header', "$after1 vs " . (count($rows) + 1));

// --- Push lần 2 (upsert) ---
$r2 = $push();
echo "  Lần 2: " . $r2['message'] . "\n";
ok($r2['appended'] === 0, 'Lần 2 KHÔNG append (upsert đúng)', 'appended=' . $r2['appended']);
ok($r2['updated'] === count($rows), 'Lần 2 update đủ số dòng', 'updated=' . $r2['updated']);
$after2 = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
ok($after2 === $after1, 'Số dòng KHÔNG tăng sau lần 2', "$after1 → $after2");

// --- Kiểm tra nội dung ---
$values = Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa);
ok(isset($values[0][0]) && $values[0][0] === 'SKU', 'Header cột A = SKU');
ok(isset($values[0][9]) && $values[0][9] === 'Nhập', 'Header cột J = Nhập');
ok(isset($values[0][10]) && $values[0][10] === 'Xuất', 'Header cột K = Xuất');
ok(isset($values[0][11]) && $values[0][11] === 'Tồn cuối', 'Header cột L = Tồn cuối');
ok(isset($values[0][12]) && $values[0][12] === 'Kho', 'Header cột M = Kho');

$first = $rows[0];
$found = null;
foreach ($values as $i => $row) {
	if ($i === 0) { continue; }
	if (isset($row[0]) && trim((string)$row[0]) === trim((string)$first['sku'])
		&& trim((string)($row[2] ?? '')) === trim((string)$first['lot'])) {
		$found = $row;
		break;
	}
}
ok($found !== null, 'Tìm thấy dòng SKU đầu tiên trong Sheet1');
if ($found !== null) {
	ok(count($found) === 14, 'Dòng có đúng 14 cột', 'got=' . count($found));
	ok((float)$found[10] == (float)$first['reconOut'], 'Cột Xuất khớp CRM',
		'sheet=' . $found[10] . ' crm=' . $first['reconOut']);
	ok((float)$found[9] == (float)$first['reconIn'], 'Cột Nhập khớp CRM',
		'sheet=' . $found[9] . ' crm=' . $first['reconIn']);
	ok((float)$found[11] == (float)$first['qty'], 'Cột Tồn cuối khớp CRM',
		'sheet=' . $found[11] . ' crm=' . $first['qty']);
	ok((string)$found[12] === (string)$warehouse['name'], 'Cột Kho khớp tên kho',
		'sheet=' . $found[12] . ' crm=' . $warehouse['name']);
}

// --- Push kho khác vào CÙNG tab (kiểm tra không đè dữ liệu) ---
$wh2 = null;
foreach (Warehouse_WhMgmtService::listWarehouses($db) as $w) {
	if ((string)$w['id'] !== (string)$whId) { $wh2 = $w; break; }
}
if ($wh2) {
	$d2 = Warehouse_WhMgmtService::getWarehouseData($db, $wh2['id']);
	$stock2 = isset($d2['stock']) && is_array($d2['stock']) ? $d2['stock'] : array();
	$rows2 = array();
	foreach ($stock2 as $s) {
		$rows2[] = array(
			'sku' => (string)($s['sku'] ?? ''), 'name' => (string)($s['name'] ?? ''),
			'lot' => (string)($s['lot'] ?? ''), 'expiry' => (string)($s['expiry'] ?? ''),
			'price' => (float)($s['price'] ?? 0), 'location' => (string)($s['location'] ?? ''),
			'unit' => (string)($s['unit'] ?? ''), 'reconBefore' => (float)($s['reconBefore'] ?? 0),
			'reconIn' => (float)($s['reconIn'] ?? 0), 'reconOut' => (float)($s['reconOut'] ?? 0),
			'qty' => (float)($s['qty'] ?? 0),
		);
	}
	if ($rows2) {
		$r3 = Warehouse_StockSheetExport_Helper::push($db, array(
			'spreadsheet_id' => $sheetId, 'tab' => $tab, 'rows' => $rows2,
			'warehouse' => $wh2, 'keyPattern' => $pattern,
		));
		echo "\n  Push kho thứ 2 ({$wh2['name']}) vào CÙNG tab '$tab': " . $r3['message'] . "\n";
		$after3 = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
		echo "  Sheet sau khi push kho 2: $after3 dòng\n";
		ok($after3 === $after1 + count($rows2), 'Kho 2 thêm dòng mới (không đè dòng kho 1)',
			"$after1 + " . count($rows2) . " = $after3");
		// Dòng của kho 1 vẫn còn nguyên?
		$values3 = Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa);
		$stillThere = false;
		foreach ($values3 as $i => $row) {
			if ($i === 0) { continue; }
			if (isset($row[0]) && trim((string)$row[0]) === trim((string)$first['sku'])
				&& trim((string)($row[2] ?? '')) === trim((string)$first['lot'])) {
				$stillThere = ((float)$row[10] == (float)$first['reconOut']);
				break;
			}
		}
		ok($stillThere, 'Dữ liệu kho 1 KHÔNG bị kho 2 đè lên');
	}
}

echo "\n==================================\n";
if ($fail > 0) {
	echo "CÓ LỖI ($fail) — cần sửa.\n";
	exit(1);
}
echo "TẤT CẢ PASS — đã push thật vào Sheet1.\n";
exit(0);
