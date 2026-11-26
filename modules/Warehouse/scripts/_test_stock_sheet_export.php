<?php
/**
 * Test: Đẩy báo cáo tồn kho lên Google Sheet (upsert).
 *
 * Kiểm tra:
 *   1. Service account đã cấu hình + scope ghi OK (lấy token thành công).
 *   2. tabNameFor() bỏ dấu tiếng Việt đúng.
 *   3. rowKey() ổn định + phân biệt lô/HSD.
 *   4. buildRows() dựng đúng 14 cột, Nhập/Xuất lấy realtime.
 *   5. Push thật lên spreadsheet test (nếu có SPREADSHEET_ID env) → chạy 2 lần,
 *      lần 2 phải updated=N, appended=0, tổng số dòng trong sheet KHÔNG tăng.
 *
 * Chạy: php modules/Warehouse/scripts/_test_stock_sheet_export.php
 * Tuỳ chọn: MK_TEST_SHEET_ID=... php modules/Warehouse/scripts/_test_stock_sheet_export.php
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
require_once 'modules/Warehouse/helpers/StockSheetExportHelper.php';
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

echo "=== 1. Cấu hình Service Account ===\n";
require_once 'modules/Leads/models/SheetImportService.php';
$sa = trim((string)Leads_SheetImportService::getSetting('service_account_json', ''));
ok($sa !== '', 'Đã có service_account_json', 'rỗng');
$admin = Leads_SheetImportService::getSettingsForAdmin();
echo "  email: " . (isset($admin['service_account_email']) ? $admin['service_account_email'] : '?') . "\n";
ok(!empty($admin['service_account_configured']), 'Service account hợp lệ');

echo "\n=== 2. tabNameFor() — bỏ dấu tiếng Việt ===\n";
$cases = array(
	array('Kho Chính', 'TonKho_KhoChinh'),
	array('Kho Miền Nam - Q.7', 'TonKho_KhoMienNamQ7'),
	array('KHO HÀ NỘI', 'TonKho_KhoHaNoi'),
	array('Kho 2026', 'TonKho_Kho2026'),
	array('Kho Hải Dương', 'TonKho_KhoHaiDuong'),
);
foreach ($cases as $c) {
	$got = Warehouse_StockSheetExport_Helper::tabNameFor(array('name' => $c[0]));
	ok($got === $c[1], "tabNameFor('{$c[0]}') = {$c[1]}", 'got=' . $got);
}
// Không có tên → fallback mã kho
$got = Warehouse_StockSheetExport_Helper::tabNameFor(array('name' => '', 'code' => 'K01'));
ok($got === 'TonKho_K01', 'Fallback sang mã kho', 'got=' . $got);

// Mẫu cố định (không chứa {NAME}) → dùng NGUYÊN VĂN, không gắn hậu tố tên kho
$got = Warehouse_StockSheetExport_Helper::tabNameFor(array('name' => 'Kho trung tâm'), 'Sheet1');
ok($got === 'Sheet1', 'Mẫu cố định "Sheet1" → tab đúng tên "Sheet1"', 'got=' . $got);
$got = Warehouse_StockSheetExport_Helper::tabNameFor(array('name' => 'Kho Hà Nội'), 'Sheet1');
ok($got === 'Sheet1', 'Mọi kho dùng mẫu cố định → cùng 1 tab "Sheet1"', 'got=' . $got);

// isSharedTabPattern
ok(Warehouse_StockSheetExport_Helper::isSharedTabPattern('Sheet1') === true,
	'Mẫu cố định → tab dùng chung nhiều kho');
ok(Warehouse_StockSheetExport_Helper::isSharedTabPattern('TonKho_{NAME}') === false,
	'Mẫu có {NAME} → mỗi kho 1 tab riêng');
ok(Warehouse_StockSheetExport_Helper::isSharedTabPattern('') === true,
	'Mẫu rỗng → coi như cố định');

// rowKeyWithWarehouse: khoá có kèm tên kho khi tab dùng chung
$kNoWh = Warehouse_StockSheetExport_Helper::rowKey(array('sku' => 'A', 'lot' => 'L', 'expiry' => 'D'));
$kWh = Warehouse_StockSheetExport_Helper::rowKeyWithWarehouse(
	array('sku' => 'A', 'lot' => 'L', 'expiry' => 'D'),
	array('name' => 'Kho trung tâm')
);
ok($kWh === $kNoWh . '|KHO TRUNG TÂM', 'rowKeyWithWarehouse kèm tên kho', 'got=' . $kWh);
$kWh2 = Warehouse_StockSheetExport_Helper::rowKeyWithWarehouse(
	array('sku' => 'A', 'lot' => 'L', 'expiry' => 'D'),
	array('name' => 'Kho Hà Nội')
);
ok($kWh !== $kWh2, 'Hai kho khác nhau → khoá khác nhau (không đè dữ liệu)');

// Container production KHÔNG có extension intl → slug phải vẫn đúng.
echo "  Normalizer có sẵn: " . (class_exists('Normalizer') ? 'YES' : 'NO (dùng fallback bảng tra)') . "\n";
ok(Warehouse_StockSheetExport_Helper::slugName('Kho Chính') === 'KhoChinh',
	'slugName bỏ dấu đúng khi KHÔNG có intl', 'got=' . Warehouse_StockSheetExport_Helper::slugName('Kho Chính'));
ok(Warehouse_StockSheetExport_Helper::slugName('Kho Hải Dương') === 'KhoHaiDuong',
	'slugName "Kho Hải Dương" đúng', 'got=' . Warehouse_StockSheetExport_Helper::slugName('Kho Hải Dương'));
ok(Warehouse_StockSheetExport_Helper::slugName('Kho Miền Nam - Q.7') === 'KhoMienNamQ7',
	'slugName "Kho Miền Nam - Q.7" đúng', 'got=' . Warehouse_StockSheetExport_Helper::slugName('Kho Miền Nam - Q.7'));
ok(Warehouse_StockSheetExport_Helper::slugName('Kho Trung Tâm') === 'KhoTrungTam',
	'slugName "Kho Trung Tâm" đúng', 'got=' . Warehouse_StockSheetExport_Helper::slugName('Kho Trung Tâm'));
ok(Warehouse_StockSheetExport_Helper::slugName('Kho Đà Nẵng') === 'KhoDaNang',
	'slugName "Kho Đà Nẵng" đúng', 'got=' . Warehouse_StockSheetExport_Helper::slugName('Kho Đà Nẵng'));
ok(Warehouse_StockSheetExport_Helper::slugName('Kho Thái Bình') === 'KhoThaiBinh',
	'slugName "Kho Thái Bình" đúng', 'got=' . Warehouse_StockSheetExport_Helper::slugName('Kho Thái Bình'));

echo "\n=== 3. rowKey() ===\n";
$k1 = Warehouse_StockSheetExport_Helper::rowKey(array('sku' => 'abc', 'lot' => 'L1', 'expiry' => '2026-12-31'));
$k2 = Warehouse_StockSheetExport_Helper::rowKey(array('sku' => 'ABC', 'lot' => 'l1', 'expiry' => '2026-12-31'));
$k3 = Warehouse_StockSheetExport_Helper::rowKey(array('sku' => 'ABC', 'lot' => 'L2', 'expiry' => '2026-12-31'));
ok($k1 === $k2, 'rowKey không phân biệt hoa/thường', "$k1 vs $k2");
ok($k1 !== $k3, 'rowKey phân biệt lô khác', "$k1 vs $k3");
echo "  key: $k1\n";

echo "\n=== 4. buildRows() — 14 cột ===\n";
$rows = array(
	array(
		'sku' => 'HH_BOTTSDUALUOI', 'name' => 'Bột sữa', 'lot' => 'LOT1', 'expiry' => '2026-12-31',
		'price' => 1234.5, 'location' => 'A1', 'unit' => 'Hộp',
		'reconBefore' => 10.0, 'reconIn' => 50.0, 'reconOut' => 30.0, 'qty' => 30.0,
	),
);
$built = Warehouse_StockSheetExport_Helper::buildRows($rows, array('name' => 'Kho Chính'));
ok(count($built) === 1, 'Trả về 1 dòng');
ok(count($built[0]) === 14, 'Mỗi dòng có 14 cột', 'got=' . count($built[0]));
ok($built[0][0] === 'HH_BOTTSDUALUOI', 'Cột SKU đúng');
ok((float)$built[0][9] === 50.0, 'Cột Nhập = reconIn', 'got=' . $built[0][9]);
ok((float)$built[0][10] === 30.0, 'Cột Xuất = reconOut', 'got=' . $built[0][10]);
ok((float)$built[0][11] === 30.0, 'Cột Tồn cuối = qty', 'got=' . $built[0][11]);
ok($built[0][12] === 'Kho Chính', 'Cột Kho = tên kho');
echo "  headers: " . implode(' | ', Warehouse_StockSheetExport_Helper::headers()) . "\n";

echo "\n=== 4b. normalizeRows() — nhận cả assoc lẫn matrix ===\n";
$normAssoc = Warehouse_StockSheetExport_Helper::normalizeRows($rows);
ok(count($normAssoc) === 1, 'normalizeRows giữ 1 dòng từ assoc');
ok(isset($normAssoc[0]['sku']) && $normAssoc[0]['sku'] === 'HH_BOTTSDUALUOI', 'assoc → giữ key sku');
$normMatrix = Warehouse_StockSheetExport_Helper::normalizeRows($built);
ok(count($normMatrix) === 1, 'normalizeRows giữ 1 dòng từ matrix');
ok(isset($normMatrix[0]['sku']) && $normMatrix[0]['sku'] === 'HH_BOTTSDUALUOI', 'matrix → map về key sku');
ok((float)$normMatrix[0]['reconOut'] === 30.0, 'matrix → map về reconOut', 'got=' . $normMatrix[0]['reconOut']);
// Round-trip: matrix → assoc → matrix phải cho kết quả giống nhau
$rebuilt = Warehouse_StockSheetExport_Helper::buildRows($normMatrix, array('name' => 'Kho Chính'));
ok($rebuilt[0][0] === $built[0][0] && $rebuilt[0][10] == $built[0][10], 'Round-trip matrix ↔ assoc giữ nguyên dữ liệu');
// Mọi dòng phải có đúng 14 phần tử, không có assoc lọt vào sheet
$allMatrix = array();
foreach (Warehouse_StockSheetExport_Helper::normalizeRows($rows) as $r) {
	$allMatrix[] = Warehouse_StockSheetExport_Helper::buildRows(array($r), array('name' => 'Kho Chính'))[0];
}
ok(is_array($allMatrix[0]) && count($allMatrix[0]) === 14 && !isset($allMatrix[0]['sku']),
	'Dữ liệu ghi ra sheet là mảng 14 phần tử tuần tự (không phải assoc)');

echo "\n=== 5. Dữ liệu tồn thật từ DB ===\n";
$warehouses = Warehouse_WhMgmtService::listWarehouses($adb);
ok(count($warehouses) > 0, 'Có kho trong hệ thống', 'count=' . count($warehouses));
$wh = $warehouses[0];
echo "  kho đầu tiên: {$wh['id']} — {$wh['name']}\n";
$data = Warehouse_WhMgmtService::getWarehouseData($adb, $wh['id']);
$stock = isset($data['stock']) ? $data['stock'] : array();
ok(count($stock) > 0, 'Kho có tồn', 'count=' . count($stock));
$real = array();
foreach ($stock as $s) {
	$real[] = array(
		'sku' => $s['sku'], 'name' => $s['name'], 'lot' => $s['lot'], 'expiry' => $s['expiry'],
		'price' => $s['price'], 'location' => $s['location'], 'unit' => $s['unit'],
		'reconBefore' => $s['reconBefore'], 'reconIn' => $s['reconIn'], 'reconOut' => $s['reconOut'],
		'qty' => $s['qty'],
	);
}
$realBuilt = Warehouse_StockSheetExport_Helper::buildRows($real, $wh);
ok(count($realBuilt) === count($real), 'buildRows giữ đủ số dòng');
// Nhập/Xuất phải khớp với UI
$sumIn = 0.0;
$sumOut = 0.0;
foreach ($real as $s) {
	$sumIn += (float)$s['reconIn'];
	$sumOut += (float)$s['reconOut'];
}
echo "  Tổng Nhập=" . $sumIn . "  Tổng Xuất=" . $sumOut . "\n";
ok($sumOut > 0, 'Có số liệu Xuất realtime (> 0)', 'out=' . $sumOut);

echo "\n=== 6. Push thật lên Google Sheet ===\n";
$sheetId = trim((string)getenv('MK_TEST_SHEET_ID'));
if ($sheetId === '') {
	echo "  [SKIP] Chưa set MK_TEST_SHEET_ID — bỏ qua phần push thật.\n";
	echo "  Hướng dẫn: MK_TEST_SHEET_ID=<spreadsheet_id> php " . basename(__FILE__) . "\n";
} else {
	// Dùng tab RIÊNG cho test rồi XOÁ sau khi test → không đụng dữ liệu thật.
	$tab = 'MKTEST_' . date('Ymd_His');
	echo "  spreadsheet=$sheetId tab=$tab rows=" . count($realBuilt) . "\n";

	$cleanup = function () use ($sheetId, $tab, $sa) {
		try {
			$sheets = Leads_SheetImportService::fetchSpreadsheetSheets($sheetId, $sa);
			if (isset($sheets[$tab])) {
				Leads_SheetImportService::sheetsBatchUpdate($sheetId, array(array(
					'deleteSheet' => array('sheetId' => (int)$sheets[$tab]['sheetId']),
				)), $sa);
			}
		} catch (Throwable $e) {
			echo "  [WARN] Không xoá được tab test: " . $e->getMessage() . "\n";
		}
	};

	try {
		// --- Lần 1: tạo tab + ghi header + append dòng mới ---
		$r1 = Warehouse_StockSheetExport_Helper::push($adb, array(
			'spreadsheet_id' => $sheetId,
			'tab' => $tab,
			'rows' => $real,
			'warehouse' => $wh,
		));
		echo "  Lần 1: " . $r1['message'] . "\n";
		ok($r1['success'] === true, 'Push lần 1 thành công');
		ok(($r1['appended'] + $r1['updated']) === count($realBuilt), 'Tổng dòng ghi = số dòng gửi',
			($r1['appended'] + $r1['updated']) . ' vs ' . count($realBuilt));

		$after1 = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
		echo "  Sheet sau lần 1: $after1 dòng (gồm header)\n";
		ok($after1 === count($realBuilt) + 1, 'Sheet có đúng N dòng + 1 header', "$after1 vs " . (count($realBuilt) + 1));

		// --- Lần 2: phải update, KHÔNG append ---
		$r2 = Warehouse_StockSheetExport_Helper::push($adb, array(
			'spreadsheet_id' => $sheetId,
			'tab' => $tab,
			'rows' => $real,
			'warehouse' => $wh,
		));
		echo "  Lần 2: " . $r2['message'] . "\n";
		ok($r2['success'] === true, 'Push lần 2 thành công');
		ok($r2['appended'] === 0, 'Lần 2 KHÔNG append dòng mới (upsert đúng)', 'appended=' . $r2['appended']);
		ok($r2['updated'] === count($realBuilt), 'Lần 2 update đủ số dòng', 'updated=' . $r2['updated']);

		$after2 = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
		echo "  Sheet sau lần 2: $after2 dòng\n";
		ok($after2 === $after1, 'Số dòng trong sheet KHÔNG tăng sau lần 2', "$after1 → $after2");

		// --- Lần 3: chạy thêm 1 lần nữa cho chắc ---
		$r3 = Warehouse_StockSheetExport_Helper::push($adb, array(
			'spreadsheet_id' => $sheetId,
			'tab' => $tab,
			'rows' => $real,
			'warehouse' => $wh,
		));
		$after3 = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
		echo "  Lần 3: " . $r3['message'] . " → sheet $after3 dòng\n";
		ok($after3 === $after1, 'Số dòng vẫn không đổi sau lần 3', "$after1 → $after3");

		// --- Kiểm tra nội dung: header đúng thứ tự cột ---
		$values = Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa);
		$hdrExpect = Warehouse_StockSheetExport_Helper::headers();
		ok(isset($values[0]) && count($values[0]) === 14, 'Sheet có header 14 cột', isset($values[0]) ? count($values[0]) : 0);
		ok(isset($values[0][0]) && $values[0][0] === 'SKU', 'Header đúng: cột đầu là SKU', isset($values[0][0]) ? $values[0][0] : '?');
		ok(isset($values[0][8]) && $values[0][8] === 'Tồn đầu', 'Header cột 9 = Tồn đầu');
		ok(isset($values[0][9]) && $values[0][9] === 'Nhập', 'Header cột 10 = Nhập');
		ok(isset($values[0][10]) && $values[0][10] === 'Xuất', 'Header cột 11 = Xuất');
		ok(isset($values[0][11]) && $values[0][11] === 'Tồn cuối', 'Header cột 12 = Tồn cuối');
		ok(isset($values[0][12]) && $values[0][12] === 'Kho', 'Header cột 13 = "Kho"',
			isset($values[0][12]) ? $values[0][12] : '?');
		ok(isset($values[0][13]) && $values[0][13] === 'Cập nhật lúc', 'Header cột 14 = "Cập nhật lúc"');

		// --- Đối chiếu dữ liệu thực tế ---
		$first = $real[0];
		$found = null;
		foreach ($values as $i => $row) {
			if ($i === 0) continue;
			if (isset($row[0]) && trim((string)$row[0]) === trim((string)$first['sku'])
				&& trim((string)($row[2] ?? '')) === trim((string)$first['lot'])) {
				$found = $row;
				break;
			}
		}
		ok($found !== null, 'Tìm thấy dòng của SKU đầu tiên trong sheet');
		if ($found !== null) {
			ok(count($found) === 14, 'Dòng trong sheet có đúng 14 cột (không phải assoc)', 'got=' . count($found));
			ok((float)$found[10] == (float)$first['reconOut'], 'Cột Xuất trong sheet khớp CRM',
				'sheet=' . $found[10] . ' crm=' . $first['reconOut']);
			ok((float)$found[9] == (float)$first['reconIn'], 'Cột Nhập trong sheet khớp CRM',
				'sheet=' . $found[9] . ' crm=' . $first['reconIn']);
			ok((float)$found[11] == (float)$first['qty'], 'Cột Tồn cuối trong sheet khớp CRM',
				'sheet=' . $found[11] . ' crm=' . $first['qty']);
			ok((string)$found[12] === (string)$wh['name'], 'Cột Kho trong sheet khớp tên kho',
				'sheet=' . $found[12] . ' crm=' . $wh['name']);
		}

		// --- Test upsert với dữ liệu THAY ĐỔI (giá trị khác) → phải update đúng dòng cũ ---
		$mutated = $real;
		$mutated[0]['reconOut'] = 9999.0;
		$mutated[0]['qty'] = 12345.0;
		$r4 = Warehouse_StockSheetExport_Helper::push($adb, array(
			'spreadsheet_id' => $sheetId,
			'tab' => $tab,
			'rows' => $mutated,
			'warehouse' => $wh,
		));
		$after4 = count(Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa));
		echo "  Lần 4 (dữ liệu đổi): " . $r4['message'] . " → sheet $after4 dòng\n";
		ok($r4['updated'] === count($realBuilt) && $r4['appended'] === 0, 'Lần 4 update đúng, không append');
		ok($after4 === $after1, 'Số dòng không đổi sau khi dữ liệu thay đổi');
		$values2 = Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa);
		$found2 = null;
		foreach ($values2 as $i => $row) {
			if ($i === 0) continue;
			if (isset($row[0]) && trim((string)$row[0]) === trim((string)$first['sku'])
				&& trim((string)($row[2] ?? '')) === trim((string)$first['lot'])) {
				$found2 = $row;
				break;
			}
		}
		ok($found2 !== null && (float)$found2[10] == 9999.0, 'Giá trị mới đã ghi đè đúng dòng cũ (Xuất=9999)',
			$found2 ? $found2[10] : '?');
	} catch (Throwable $e) {
		ok(false, 'Push thật không lỗi: ' . $e->getMessage());
	} finally {
		$cleanup();
		echo "  Đã xoá tab test '$tab'\n";
	}
}

echo "\n=== 7. Kiểm tra file đã tạo ===\n";
$files = array(
	'modules/Leads/models/SheetImportService.php',
	'modules/Warehouse/helpers/StockSheetExportHelper.php',
	'modules/Warehouse/actions/WhMgmtApi.php',
	'layouts/v7/modules/Warehouse/WhDetail.tpl',
	'layouts/v7/modules/Warehouse/resources/WarehouseWhDetailPrototype.js',
	'modules/Settings/Vtiger/models/SheetReportRegistry.php',
	'modules/Settings/Vtiger/models/SheetReportConfig.php',
	'modules/Settings/Vtiger/models/SheetReportsMenu.php',
	'modules/Settings/Vtiger/views/SheetReports.php',
	'modules/Settings/Vtiger/actions/SheetReportsAjax.php',
	'layouts/v7/modules/Settings/Vtiger/SheetReports.tpl',
	'layouts/v7/modules/Settings/Vtiger/resources/SheetReports.js',
	'layouts/v7/modules/Settings/Vtiger/resources/SheetReports.css',
);
foreach ($files as $f) {
	ok(is_file($f), "Tồn tại: $f");
}

// Nút push trong tpl + js
$tpl = file_get_contents('layouts/v7/modules/Warehouse/WhDetail.tpl');
ok(strpos($tpl, 'mkWhProtoPushSheet') !== false, 'WhDetail.tpl có nút Đẩy lên Google Sheet');
$js = file_get_contents('layouts/v7/modules/Warehouse/resources/WarehouseWhDetailPrototype.js');
ok(strpos($js, 'function pushStockToSheet') !== false, 'JS có hàm pushStockToSheet()');
ok(strpos($js, "mode: 'push_stock_sheet'") !== false, 'JS gọi mode push_stock_sheet');
$api = file_get_contents('modules/Warehouse/actions/WhMgmtApi.php');
ok(strpos($api, "case 'push_stock_sheet':") !== false, 'API có case push_stock_sheet');

echo "\n=== 8. Payload đúng chuẩn Google Sheets API ===\n";
$sis = file_get_contents('modules/Leads/models/SheetImportService.php');
// FIX 1: spreadsheets.batchUpdate KHÔNG được gửi valueInputOption ở top-level
$batchMethod = '';
$batchPos = strpos($sis, 'public static function sheetsBatchUpdate');
if ($batchPos !== false) {
	$batchMethod = substr($sis, $batchPos, 1200);
}
ok($batchMethod !== '' && strpos($batchMethod, "'valueInputOption'") === false,
	'sheetsBatchUpdate KHÔNG gửi valueInputOption (tránh 400 Unknown name)');
ok($batchMethod !== '' && strpos($batchMethod, "'requests' => $requests") !== false,
	'sheetsBatchUpdate gửi đúng field requests');
// FIX 2: values:batchUpdate phải là /values:batchUpdate với data[]
ok(strpos($sis, "'/values:batchUpdate'") !== false, 'sheetsUpdateValues dùng endpoint /values:batchUpdate');
ok(strpos($sis, "'/values/' . rawurlencode($range) . ':batchUpdate'") === false,
	'sheetsUpdateValues KHÔNG còn nhét range vào path');
ok(strpos($sis, "'data' => array(array(") !== false, 'sheetsUpdateValues gửi range nằm trong data[]');
ok(strpos($sis, "'valueInputOption' => 'USER_ENTERED',") !== false, 'sheetsUpdateValues có valueInputOption ở top-level (đúng cho values:batchUpdate)');
// FIX 3: push() phải build 14 cột trước khi ghi
$helper = file_get_contents('modules/Warehouse/helpers/StockSheetExportHelper.php');
ok(strpos($helper, 'normalizeRows') !== false, 'Helper có hàm normalizeRows()');
ok(strpos($helper, '$matrixRows = self::buildRows($assocRows, $warehouse);') !== false,
	'push() gọi buildRows() để chuẩn hoá 14 cột trước khi ghi');
ok(strpos($helper, '$appends[] = $matrixRows[$idx];') !== false,
	'push() append bằng dữ liệu đã build 14 cột');
ok(strpos($helper, "'values' => $matrixRows[$idx]") !== false,
	'push() update bằng dữ liệu đã build 14 cột');

echo "\n==================================\n";
echo "PASS: $pass   FAIL: $fail\n";
if ($fail > 0) {
	echo "CÓ LỖI — cần sửa.\n";
	exit(1);
}
echo "TẤT CẢ PASS.\n";
exit(0);
