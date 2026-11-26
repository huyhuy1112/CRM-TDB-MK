<?php
/*+***********************************************************************************
 * Chạy THẬT action Settings_Vtiger_SheetReportsAjax_Action (save / test / pushNow)
 * qua đúng Vtiger_Request mà trình duyệt gửi lên.
 *
 * Chạy: docker exec vtiger_web php modules/Settings/Vtiger/scripts/_test_action_real.php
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
require_once 'modules/Settings/Vtiger/actions/SheetReportsAjax.php';
require_once 'modules/Settings/Vtiger/models/SheetReportConfig.php';
require_once 'modules/Settings/Vtiger/models/SheetReportRegistry.php';

global $current_user;
$current_user = Users::getActiveAdminUser();

/** Chạy action thật và bắt JSON mà action emit ra. */
function runAction($mode, array $payload, $withCodeTopLevel = true, $rawRequest = false) {
	if ($rawRequest) {
		$vals = $payload; // payload đã là mảng request đầy đủ
	} else {
		$vals = array(
			'module' => 'Vtiger',
			'parent' => 'Settings',
			'action' => 'SheetReportsAjax',
			'mode' => $mode,
		);
		if ($withCodeTopLevel) {
			$vals['code'] = $payload['code'];
		}
		$vals['payload'] = json_encode($payload);
	}
	$request = new Vtiger_Request($vals, $vals);

	$action = new Settings_Vtiger_SheetReportsAjax_Action();
	ob_start();
	try {
		$action->process($request);
	} catch (Throwable $e) {
		ob_end_clean();
		return array('success' => false, 'error' => array('message' => $e->getMessage()));
	}
	$out = ob_get_clean();
	$decoded = json_decode($out, true);
	return is_array($decoded) ? $decoded : array('success' => false, 'error' => array('message' => 'Không parse được JSON: ' . $out));
}

/** Lấy "result" (nếu thành công) hoặc "error.message" (nếu thất bại). */
function resultOf(array $res) {
	if (!empty($res['success']) && isset($res['result']) && is_array($res['result'])) {
		return $res['result'];
	}
	return array();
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

$sheetId = '14iks4xGMw6GfNoHISymy6iLOuo_jWyLkbqpFcDqwwIQ';

echo "=== A. mode=test — payload có code ===\n";
$res = runAction('test', array(
	'code' => 'warehouse_stock',
	'spreadsheet_id' => $sheetId,
	'tab_pattern' => 'Sheet1',
	'enabled' => 1,
	'whId' => 'WH-001',
));
$out = resultOf($res);
ok(!empty($out['success']), 'test() trả success=true', json_encode($res, JSON_UNESCAPED_UNICODE));
ok(!empty($out['message']), 'test() có message', $out['message'] ?? '');
ok(strpos(json_encode($res, JSON_UNESCAPED_UNICODE), 'Không tìm thấy báo cáo') === false,
	'KHÔNG còn lỗi "Không tìm thấy báo cáo"');

echo "\n=== B. mode=test — KHÔNG có code top-level (chỉ payload) ===\n";
$res = runAction('test', array(
	'code' => 'warehouse_stock',
	'spreadsheet_id' => $sheetId,
	'tab_pattern' => 'Sheet1',
	'enabled' => 1,
	'whId' => 'WH-001',
), false);
$out = resultOf($res);
ok(!empty($out['success']), 'test() vẫn success (code lấy từ payload)', json_encode($res, JSON_UNESCAPED_UNICODE));

echo "\n=== C. mode=save — lưu cấu hình ===\n";
$res = runAction('save', array(
	'code' => 'warehouse_stock',
	'spreadsheet_id' => $sheetId,
	'tab_pattern' => 'Sheet1',
	'enabled' => 1,
));
$out = resultOf($res);
ok(!empty($out['success']), 'save() trả success=true', json_encode($res, JSON_UNESCAPED_UNICODE));
$cfg = Settings_Vtiger_SheetReportConfig_Model::get('warehouse_stock');
ok($cfg['spreadsheet_id'] === $sheetId, 'DB lưu đúng spreadsheet_id', $cfg['spreadsheet_id']);
ok($cfg['tab_pattern'] === 'Sheet1', 'DB lưu đúng tab_pattern', $cfg['tab_pattern']);

echo "\n=== D. mode=pushNow — đẩy thật ===\n";
$res = runAction('pushNow', array(
	'code' => 'warehouse_stock',
	'spreadsheet_id' => $sheetId,
	'tab_pattern' => 'Sheet1',
	'enabled' => 1,
	'whId' => 'WH-001',
));
$out = resultOf($res);
ok(!empty($out['success']), 'pushNow() trả success=true', json_encode($res, JSON_UNESCAPED_UNICODE));
ok(!empty($out['message']), 'pushNow() có message', $out['message'] ?? '');
ok(isset($out['appended']) || isset($out['updated']), 'pushNow() có số liệu appended/updated');

$cfg2 = Settings_Vtiger_SheetReportConfig_Model::get('warehouse_stock');
ok(!empty($cfg2['last_push_at']), 'Ghi nhận last_push_at', $cfg2['last_push_at']);
ok(empty($cfg2['last_error']), 'Không có last_error', $cfg2['last_error'] ?? '');

echo "\n=== E. mode=test — KHÔNG có code và KHÔNG có payload (báo lỗi rõ) ===\n";
$res = runAction('test', array(
	'module' => 'Vtiger',
	'parent' => 'Settings',
	'action' => 'SheetReportsAjax',
	'mode' => 'test',
), false, true);
ok(empty($res['success']), 'Request rỗng → KHÔNG thành công (đúng)', json_encode($res, JSON_UNESCAPED_UNICODE));
ok(strpos(json_encode($res, JSON_UNESCAPED_UNICODE), 'Không tìm thấy báo cáo') !== false,
	'Báo lỗi rõ ràng thay vì crash');

echo "\n==================================\n";
if ($fail > 0) {
	echo "CÓ LỖI ($fail).\n";
	exit(1);
}
echo "TẤT CẢ PASS.\n";
exit(0);
