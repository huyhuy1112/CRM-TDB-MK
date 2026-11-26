<?php
/* E2E: gọi thật ProductsServices_Detail_View::showListInlineDetail (giống request AJAX của dropdown). */
chdir(dirname(__DIR__, 3));
ini_set('display_errors', '1');
error_reporting(E_ALL);
register_shutdown_function(function () {
	$e = error_get_last();
	if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) {
		echo "\n[FATAL] {$e['message']} @ {$e['file']}:{$e['line']}\n";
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
global $current_user, $adb;
$current_user = Users::getActiveAdminUser();
$adb = PearDatabase::getInstance();

$fail = 0;
function check($label, $cond, $extra = '') {
	global $fail;
	if ($cond) { echo "  [PASS] $label\n"; }
	else { $fail++; echo "  [FAIL] $label $extra\n"; }
}

$rs = $adb->pquery("SELECT productid FROM vtiger_warehouse_stock WHERE productid > 0 GROUP BY productid ORDER BY SUM(quantity) DESC LIMIT 1", array());
$pid = (int)$adb->query_result($rs, 0, 'productid');

echo "== Gọi showListInlineDetail cho record #$pid\n";
$request = new Vtiger_Request(array(
	'module' => 'ProductsServices',
	'view' => 'Detail',
	'mode' => 'showListInlineDetail',
	'record' => $pid,
	'app' => 'INVENTORY',
), false);
$request->set('module', 'ProductsServices');

$view = new ProductsServices_Detail_View();
try {
	$html = $view->showListInlineDetail($request);
} catch (Exception $e) {
	echo "  [FAIL] Exception: " . $e->getMessage() . "\n";
	exit(1);
} catch (Error $e) {
	echo "  [FAIL] Error: " . $e->getMessage() . "\n";
	exit(1);
}
check('Trả về HTML', is_string($html) && strlen($html) > 500, 'len=' . strlen((string)$html));
check('Có 3 tab', substr_count($html, 'data-mk-tab=') === 3);
check('Có bảng thẻ kho', strpos($html, 'mk-ps-stockcard-table') !== false);
check('Có bảng tồn kho', strpos($html, 'mk-ps-stockwh-table') !== false);
check('Có data-record-id', strpos($html, 'data-record-id="' . $pid . '"') !== false);
check('Không có lỗi PHP lọt ra', stripos($html, 'Warning:') === false && stripos($html, 'Fatal error') === false);

// Dump HTML để test JS (jsdom) dùng lại
$dump = getenv('MK_DUMP_HTML');
if ($dump) {
	file_put_contents($dump, $html);
	echo "  [INFO] Đã dump HTML: $dump (" . strlen($html) . " bytes)\n";
}

echo "\n-- Gọi với app không hợp lệ (phải bị chặn)\n";
$req2 = new Vtiger_Request(array('record' => $pid, 'app' => 'BOGUS'), false);
$blocked = false;
try {
	$view2 = new ProductsServices_Detail_View();
	$view2->showListInlineDetail($req2);
} catch (Exception $e) {
	$blocked = true;
}
check('Bị chặn đúng (AppException)', $blocked);

echo "\n=== " . ($fail === 0 ? "ALL PASS" : "FAILED: $fail") . " ===\n";
exit($fail === 0 ? 0 : 1);
