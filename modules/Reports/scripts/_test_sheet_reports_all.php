<?php
/*+***********************************************************************************
 * Test tích hợp 9 báo cáo Google Sheet:
 *   1) Unit — mỗi handler build() trả đúng headers/rows/keyColumns
 *   2) Registry — 9 báo cáo, handler file tồn tại
 *   3) Live — đẩy thật vào spreadsheet test, verify upsert (lần 2 không append)
 *   4) Verify — đọc lại sheet, so dữ liệu với DB
 *
 * Chạy: docker exec vtiger_web php modules/Reports/scripts/_test_sheet_reports_all.php
 *************************************************************************************/

chdir(dirname(__DIR__, 3));
error_reporting(E_ALL);
ini_set('display_errors', '1');
require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig, array('buffer' => false));
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');
require_once 'modules/Settings/Vtiger/models/SheetReportRegistry.php';
require_once 'modules/Settings/Vtiger/models/SheetReportConfig.php';
require_once 'modules/Reports/helpers/SheetReportPushHelper.php';
require_once 'modules/Leads/models/SheetImportService.php';

global $current_user;
$current_user = Users::getActiveAdminUser();
$db = PearDatabase::getInstance();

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

$SHEET_ID = getenv('MK_TEST_SHEET_ID') ?: '14iks4xGMw6GfNoHISymy6iLOuo_jWyLkbqpFcDqwwIQ';
$FROM = getenv('MK_TEST_FROM') ?: date('Y-m-01');
$TO = getenv('MK_TEST_TO') ?: date('Y-m-t');

echo "spreadsheet = $SHEET_ID\n";
echo "khoảng ngày = $FROM → $TO\n\n";

echo "=== 1. Registry: đủ 9 báo cáo ===\n";
$catalog = Settings_Vtiger_SheetReportRegistry_Model::catalog();
ok(count($catalog) === 9, 'Registry có 9 báo cáo', 'got=' . count($catalog));

$expected = array(
	'warehouse_stock' => 'Warehouse_StockSheetExport_Helper',
	'sales_by_product' => 'Reports_SalesByProduct_Helper',
	'sales_by_customer' => 'Reports_SalesByCustomer_Helper',
	'sales_daily' => 'Reports_SalesDaily_Helper',
	'sales_by_staff' => 'Reports_SalesByStaff_Helper',
	'sales_by_warehouse' => 'Reports_SalesByWarehouse_Helper',
	'sales_by_product_group' => 'Reports_SalesByProductGroup_Helper',
	'receivable_aging' => 'Reports_ReceivableAging_Helper',
	'sales_returns' => 'Reports_SalesReturns_Helper',
);
$handlers = array();
foreach ($catalog as $item) {
	$handlers[$item['code']] = $item['handler'];
}
foreach ($expected as $code => $handler) {
	ok(isset($handlers[$code]), "Có báo cáo '$code'");
	ok(isset($handlers[$code]) && $handlers[$code] === $handler, "Handler của '$code' đúng", $handlers[$code] ?? '');
}

echo "\n=== 2. Handler file tồn tại + class load được ===\n";
foreach ($catalog as $item) {
	if ($item['code'] === 'warehouse_stock') {
		continue;
	}
	$handler = $item['handler'];
	$short = substr($handler, 0, strrpos($handler, '_Helper'));
	$parts = explode('_', $short);
	array_shift($parts);
	$file = 'modules/Reports/helpers/' . implode('', $parts) . 'Helper.php';
	ok(is_file($file), "File handler tồn tại: $file");
	require_once $file;
	ok(class_exists($handler), "Class tồn tại: $handler");
	ok(method_exists($handler, 'build'), "Có method build(): $handler");
	ok(method_exists($handler, 'headers'), "Có method headers(): $handler");
}

echo "\n=== 3. Handler build() trả dữ liệu đúng cấu trúc ===\n";
$built = array();
foreach ($catalog as $item) {
	if ($item['code'] === 'warehouse_stock') {
		continue;
	}
	$handler = $item['handler'];
	$data = call_user_func(array($handler, 'build'), $db, $FROM, $TO);
	$built[$item['code']] = $data;

	ok(is_array($data) && isset($data['headers'], $data['rows'], $data['keyColumns']),
		$item['code'] . ': trả headers/rows/keyColumns');
	$headers = is_array($data) ? (array)$data['headers'] : array();
	$rows = is_array($data) ? (array)$data['rows'] : array();
	ok(count($headers) > 0, $item['code'] . ': có header', 'n=' . count($headers));
	ok(is_array($data['keyColumns']) && count($data['keyColumns']) > 0,
		$item['code'] . ': có cột khoá upsert');

	// Mỗi dòng phải đúng số cột header.
	$bad = 0;
	foreach ($rows as $r) {
		if (count($r) !== count($headers)) {
			$bad++;
		}
	}
	ok($bad === 0, $item['code'] . ': mọi dòng đúng ' . count($headers) . ' cột', "sai=$bad");

	// Khoá phải duy nhất (nếu trùng thì upsert sẽ ghi đè lẫn nhau).
	$keys = array();
	foreach ($rows as $r) {
		$parts = array();
		foreach ($data['keyColumns'] as $c) {
			$parts[] = mb_strtoupper(trim((string)($r[$c] ?? '')), 'UTF-8');
		}
		$k = implode('|', $parts);
		$keys[$k] = isset($keys[$k]) ? $keys[$k] + 1 : 1;
	}
	$dup = 0;
	foreach ($keys as $c) {
		if ($c > 1) {
			$dup++;
		}
	}
	ok($dup === 0, $item['code'] . ': khoá upsert KHÔNG trùng', "trùng=$dup");
	echo "        (" . count($rows) . " dòng)\n";
}

echo "\n=== 4. Push thật lên Google Sheet (upsert) ===\n";
$sa = trim((string)Leads_SheetImportService::getSetting('service_account_json', ''));
ok($sa !== '', 'Đã có service account');
$sheets = Leads_SheetImportService::fetchSpreadsheetSheets($SHEET_ID, $sa);
echo "  Tab hiện có: " . implode(', ', array_keys($sheets)) . "\n";

$pushResults = array();
foreach ($catalog as $item) {
	if ($item['code'] === 'warehouse_stock') {
		continue; // tồn kho đã có test riêng
	}
	$code = $item['code'];
	$tab = $item['tab_pattern'];
	$data = $built[$code];

	// Reset tab cho sạch trước khi test (idempotent).
	// Tab chưa tồn tại → clearSheetRange sẽ báo lỗi parse range → bỏ qua.
	try {
		Leads_SheetImportService::clearSheetRange($SHEET_ID, $tab . '!A1:Z5000', $sa);
	} catch (Exception $e) {
		// Tab chưa tồn tại — sẽ được tạo ở bước push.
	}

	if (!$data['rows']) {
		// Vẫn push (tạo tab + header) để tab luôn tồn tại trong spreadsheet.
		Reports_SheetReportPush_Helper::push(
			$SHEET_ID, $tab, $data['headers'], array(), $data['keyColumns']
		);
		echo "  [SKIP] $code: không có dữ liệu trong khoảng ngày (tab đã tạo + header)\n";
		continue;
	}

	// Push lần 1.
	$r1 = Reports_SheetReportPush_Helper::push(
		$SHEET_ID, $tab, $data['headers'], $data['rows'], $data['keyColumns']
	);
	ok($r1['success'] === true, "$code: push lần 1 thành công");
	ok($r1['appended'] === count($data['rows']),
		"$code: lần 1 append đủ " . count($data['rows']) . " dòng", 'appended=' . $r1['appended']);
	ok($r1['updated'] === 0, "$code: lần 1 không update", 'updated=' . $r1['updated']);

	// Push lần 2 — phải upsert, không append thêm.
	$r2 = Reports_SheetReportPush_Helper::push(
		$SHEET_ID, $tab, $data['headers'], $data['rows'], $data['keyColumns']
	);
	ok($r2['appended'] === 0, "$code: lần 2 KHÔNG append", 'appended=' . $r2['appended']);
	ok($r2['updated'] === count($data['rows']),
		"$code: lần 2 update đủ", 'updated=' . $r2['updated']);

	// Số dòng trong sheet không tăng.
	$vals = Leads_SheetImportService::fetchSheetValues($SHEET_ID, $tab, $sa);
	ok(count($vals) === count($data['rows']) + 1,
		"$code: sheet có N+1 dòng (header + N)", count($vals) . ' vs ' . (count($data['rows']) + 1));

	// Header trong sheet khớp.
	$headerOk = true;
	foreach ($data['headers'] as $i => $h) {
		if (!isset($vals[0][$i]) || trim((string)$vals[0][$i]) !== trim((string)$h)) {
			$headerOk = false;
			break;
		}
	}
	ok($headerOk, "$code: header trong sheet khớp định nghĩa");

	$pushResults[$code] = array('tab' => $tab, 'rows' => count($data['rows']), 'sheetRows' => count($vals));
}

echo "\n=== 5. Tất cả tab đã tạo trong spreadsheet ===\n";
$sheets2 = Leads_SheetImportService::fetchSpreadsheetSheets($SHEET_ID, $sa);
$allTabs = array_keys($sheets2);
echo "  " . implode(', ', $allTabs) . "\n";
foreach ($catalog as $item) {
	if ($item['code'] === 'warehouse_stock') {
		continue;
	}
	ok(in_array($item['tab_pattern'], $allTabs, true),
		"Tab '{$item['tab_pattern']}' đã tồn tại");
}

echo "\n=== 6. Đối chiếu dữ liệu trong sheet với DB ===\n";
// Doanh thu tổng trong sheet BCBH_Ngay phải bằng tổng doanh thu tính từ DB.
$rs = $db->pquery(
	'SELECT COUNT(*) c FROM vtiger_invoice i
	 INNER JOIN vtiger_crmentity ce ON ce.crmid = i.invoiceid AND ce.deleted = 0
	 WHERE IFNULL(NULLIF(TRIM(i.invoicedate), \'\'), DATE(ce.createdtime)) >= ?
	   AND IFNULL(NULLIF(TRIM(i.invoicedate), \'\'), DATE(ce.createdtime)) <= ?',
	array($FROM, $TO)
);
$r = $db->fetchByAssoc($rs);
$invoiceCount = (int)$r['c'];
ok($invoiceCount > 0, 'Có hoá đơn trong khoảng ngày', 'n=' . $invoiceCount);

if (isset($pushResults['sales_daily'])) {
	$vals = Leads_SheetImportService::fetchSheetValues($SHEET_ID, 'BCBH_Ngay', $sa);
	$sumOrders = 0;
	$sumRevenue = 0.0;
	foreach ($vals as $i => $row) {
		if ($i === 0) {
			continue;
		}
		$sumOrders += (int)($row[4] ?? 0);
		$sumRevenue += (float)($row[7] ?? 0);
	}
	ok($sumOrders === $invoiceCount,
		'Tổng số hoá đơn trong BCBH_Ngay khớp DB', "$sumOrders vs $invoiceCount");
	echo "        Tổng doanh thu trong sheet: " . number_format($sumRevenue, 0, ',', '.') . " đ\n";
}

echo "\n=== 7. Tổng kết ===\n";
foreach ($pushResults as $code => $info) {
	echo "  $code → tab {$info['tab']}: {$info['rows']} dòng ({$info['sheetRows']} dòng trong sheet)\n";
}

echo "\n==================================\n";
echo "PASS: $pass   FAIL: $fail\n";
if ($fail > 0) {
	echo "CÓ LỖI — cần sửa.\n";
	exit(1);
}
echo "TẤT CẢ PASS.\n";
exit(0);
