<?php
/*+***********************************************************************************
 * Render thật template SheetReports.tpl với dữ liệu registry + config để kiểm tra
 * HTML sinh ra (date input, needs_warehouse, tab pattern) mà không cần đăng nhập UI.
 *
 * Chạy: docker exec vtiger_web php modules/Settings/Vtiger/scripts/_test_sheet_reports_tpl.php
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

$catalog = Settings_Vtiger_SheetReportRegistry_Model::catalogWithConfig();
$defaultRange = array('from' => date('Y-m-01'), 'to' => date('Y-m-t'));
foreach ($catalog as $k => $item) {
	if (empty($catalog[$k]['date_from'])) {
		$catalog[$k]['date_from'] = $defaultRange['from'];
	}
	if (empty($catalog[$k]['date_to'])) {
		$catalog[$k]['date_to'] = $defaultRange['to'];
	}
	$catalog[$k]['needs_warehouse'] = ($catalog[$k]['code'] === 'warehouse_stock');
}

$warehouses = array(array('id' => '1', 'name' => 'Kho trung tâm', 'code' => 'WH-001', 'status' => 'active'));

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

// Compile + render template bằng Smarty (nhanh hơn gọi HTTP, không cần login).
$modifiers = array('vtranslate', 'vimage_path', 'vtemplate_path', 'vresource_url', 'html_entity_decode',
	'decode_html', 'vtlib_purify', 'php7_count', 'getUserFullName', 'php7_trim', 'php7_htmlentities',
	'getCurrencySymbolandCRate', 'isPermitted', 'getOwnerName', 'getEntityName', 'getTranslatedCurrencyString',
	'getTranslatedString', 'getCurrencyDecimalPlaces', 'getProductBaseCurrency', 'php7_sizeof', 'isRecordExists');

$smarty = new Smarty();
$smarty->setTemplateDir(dirname(__DIR__, 4) . '/layouts/v7/modules/Settings/Vtiger');
$compileDir = '/tmp/_tplcache_sheetrep/';
if (!is_dir($compileDir)) {
	@mkdir($compileDir, 0777, true);
}
$smarty->setCompileDir($compileDir);
$smarty->setCacheDir($compileDir);
$smarty->setForceCompile(true);
$smarty->caching = 0;
foreach ($modifiers as $m) {
	$smarty->registerPlugin('modifier', $m, $m);
}
$smarty->assign('QUALIFIED_MODULE', 'Settings');
$smarty->assign('CURRENT_USER_MODEL', $current_user);
$smarty->assign('SHEET_REPORTS', $catalog);
$smarty->assign('SHEET_REPORT_SA', array('email' => 'sa@example.com', 'configured' => true));
$smarty->assign('SHEET_REPORT_WAREHOUSES', $warehouses);
$smarty->assign('SHEET_REPORTS_MENU_LINK', 'index.php?module=Vtiger&parent=Settings&view=SheetReports');

$html = $smarty->fetch('SheetReports.tpl');

echo "=== Render template: " . strlen($html) . " bytes ===\n";

// 1) Có 9 thẻ card.
ok(substr_count($html, 'nk-sheetrep__card') >= 9, 'Render đủ 9 card báo cáo',
	'found=' . substr_count($html, 'nk-sheetrep__card"'));

// 2) Mỗi card có input date_from / date_to.
ok(substr_count($html, 'name="date_from"') === 9, 'Mỗi card có input date_from',
	'found=' . substr_count($html, 'name="date_from"'));
ok(substr_count($html, 'name="date_to"') === 9, 'Mỗi card có input date_to',
	'found=' . substr_count($html, 'name="date_to"'));

// 3) Giá trị mặc định = tháng hiện tại.
ok(strpos($html, 'value="' . date('Y-m-01') . '"') !== false, 'date_from mặc định = tháng đầu');
ok(strpos($html, 'value="' . date('Y-m-t') . '"') !== false, 'date_to mặc định = tháng cuối');

// 4) Chỉ 1 select whId (báo cáo tồn kho).
ok(substr_count($html, 'name="whId"') === 1, 'Chỉ báo cáo tồn kho mới hiện dropdown kho',
	'found=' . substr_count($html, 'name="whId"'));

// 5) Mỗi card có hidden input code.
ok(substr_count($html, 'name="code"') === 9, 'Mỗi card có hidden input code',
	'found=' . substr_count($html, 'name="code"'));

// 6) Có tên tab đúng cho từng báo cáo.
foreach (array('BCBH_HangHoa', 'BCBH_KhachHang', 'BCBH_Ngay', 'BCBH_NhanVien',
	'BCBH_Kho', 'BCBH_NhomHang', 'CongNoKhachHang', 'HangTra') as $tab) {
	ok(strpos($html, $tab) !== false, "Có tab pattern '$tab' trong UI");
}

// 7) Các label tiếng Việt có mặt (vtranslate bị stub → rỗng, nên kiểm tra key tĩnh).
ok(strpos($html, 'LBL_NK_SHEET_REPORTS_DATE_FROM') !== false
	|| strpos($html, 'Từ ngày') !== false, 'Có label "Từ ngày"');

echo "\n=== Kiểm tra file ngôn ngữ ===\n";
$lang = file_get_contents(dirname(__DIR__, 4) . '/languages/vi_vn/Settings/Vtiger.php');
foreach (array('LBL_NK_SHEET_REPORTS_DATE_FROM', 'LBL_NK_SHEET_REPORTS_DATE_TO',
	'LBL_NK_SHEET_REPORTS_DATE_HINT') as $key) {
	ok(strpos($lang, $key) !== false, "Ngôn ngữ có key $key");
}

echo "\n==================================\n";
echo "PASS: $pass   FAIL: $fail\n";
exit($fail > 0 ? 1 : 0);
