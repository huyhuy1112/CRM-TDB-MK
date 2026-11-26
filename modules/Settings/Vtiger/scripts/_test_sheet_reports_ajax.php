<?php
/*+***********************************************************************************
 * Test AJAX action Settings_Vtiger_SheetReportsAjax_Action
 *   - mode=test    : kiểm tra kết nối (mọi báo cáo)
 *   - mode=pushNow : đẩy thật (mọi báo cáo), verify upsert + dữ liệu trong sheet
 *
 * Chạy: docker exec vtiger_web php modules/Settings/Vtiger/scripts/_test_sheet_reports_ajax.php
 *************************************************************************************/

chdir(dirname(__DIR__, 4));
require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig, array('buffer' => false));
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');

global $current_user;
$current_user = Users::getActiveAdminUser();

require_once 'modules/Settings/Vtiger/models/SheetReportRegistry.php';
require_once 'modules/Settings/Vtiger/models/SheetReportConfig.php';
require_once 'modules/Settings/Vtiger/actions/SheetReportsAjax.php';
require_once 'modules/Leads/models/SheetImportService.php';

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
$FROM = getenv('MK_TEST_FROM') ?: '2026-01-01';
$TO = getenv('MK_TEST_TO') ?: '2026-12-31';

/**
 * Gọi action và bắt JSON trả về (dùng output buffer vì action tự emit ra stdout).
 */
function callAction($mode, array $payload) {
	$request = new Vtiger_Request(array(
		'module' => 'Vtiger',
		'parent' => 'Settings',
		'action' => 'SheetReportsAjax',
		'mode' => $mode,
		'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
	));
	$action = new Settings_Vtiger_SheetReportsAjax_Action();
	ob_start();
	try {
		if ($mode === 'test') {
			$action->test($request);
		} else {
			$action->pushNow($request);
		}
	} catch (Throwable $e) {
		ob_end_clean();
		return array('error' => $e->getMessage());
	}
	$out = ob_get_clean();
	$json = json_decode($out, true);
	return is_array($json) ? $json : array('raw' => $out);
}

echo "spreadsheet = $SHEET_ID\nkhoảng ngày = $FROM → $TO\n\n";

echo "=== 1. mode=test cho mọi báo cáo ===\n";
$catalog = Settings_Vtiger_SheetReportRegistry_Model::catalog();
foreach ($catalog as $item) {
	$res = callAction('test', array(
		'code' => $item['code'],
		'spreadsheet_id' => $SHEET_ID,
	));
	ok(!empty($res['success']), $item['code'] . ': test kết nối thành công',
		json_encode($res, JSON_UNESCAPED_UNICODE));
}

echo "\n=== 2. mode=pushNow cho mọi báo cáo ===\n";
$sa = Leads_SheetImportService::getSetting('service_account_json', '');
foreach ($catalog as $item) {
	$code = $item['code'];
	$payload = array(
		'code' => $code,
		'spreadsheet_id' => $SHEET_ID,
		'date_from' => $FROM,
		'date_to' => $TO,
	);
	if ($code === 'warehouse_stock') {
		$payload['whId'] = 'WH-001';
	}
	$res = callAction('pushNow', $payload);
	ok(!empty($res['success']), $code . ': pushNow thành công',
		json_encode($res, JSON_UNESCAPED_UNICODE));
	if (!empty($res['success'])) {
		echo "        " . (string)($res['message'] ?? '') . "\n";
	}
}

echo "\n=== 3. Verify dữ liệu trong từng tab ===\n";
$tabs = array(
	'sales_by_product' => 'BCBH_HangHoa',
	'sales_by_customer' => 'BCBH_KhachHang',
	'sales_daily' => 'BCBH_Ngay',
	'sales_by_staff' => 'BCBH_NhanVien',
	'sales_by_warehouse' => 'BCBH_Kho',
	'sales_by_product_group' => 'BCBH_NhomHang',
	'receivable_aging' => 'CongNoKhachHang',
	'sales_returns' => 'HangTra',
);
foreach ($tabs as $code => $tab) {
	$vals = Leads_SheetImportService::fetchSheetValues($SHEET_ID, $tab, $sa);
	ok(count($vals) >= 1, $code . ": tab '$tab' có header");
	ok(count($vals) > 1, $code . ": tab '$tab' có dữ liệu", 'rows=' . count($vals));
}

echo "\n=== 4. Upsert: push lần 2 không tạo dòng trùng ===\n";
$before = array();
foreach ($tabs as $tab) {
	$before[$tab] = count(Leads_SheetImportService::fetchSheetValues($SHEET_ID, $tab, $sa));
}
foreach ($catalog as $item) {
	if ($item['code'] === 'warehouse_stock') {
		continue;
	}
	$payload = array(
		'code' => $item['code'],
		'spreadsheet_id' => $SHEET_ID,
		'date_from' => $FROM,
		'date_to' => $TO,
	);
	callAction('pushNow', $payload);
}
foreach ($tabs as $code => $tab) {
	$after = count(Leads_SheetImportService::fetchSheetValues($SHEET_ID, $tab, $sa));
	ok($after === $before[$tab], $code . ": số dòng không đổi sau push lần 2",
		"{$before[$tab]} → {$after}");
}

echo "\n=== 5. Kiểm tra config lưu lại (recordPush) ===\n";
foreach ($catalog as $item) {
	$cfg = Settings_Vtiger_SheetReportConfig_Model::get($item['code']);
	ok(!empty($cfg['last_push_at']), $item['code'] . ': đã ghi nhận thời điểm push',
		$cfg['last_push_at'] ?? '');
	ok(empty($cfg['last_error']), $item['code'] . ': không có lỗi lưu lại',
		$cfg['last_error'] ?? '');
}

echo "\n==================================\n";
echo "PASS: $pass   FAIL: $fail\n";
exit($fail > 0 ? 1 : 0);
