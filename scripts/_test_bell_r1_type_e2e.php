<?php
/*+***********************************************************************************
 * Test E2E — Chuông: nhận diện thông báo R1 (loại "r1") + nhóm Lịch hẹn + ưu tiên.
 *
 *   php scripts/_test_bell_r1_type_e2e.php
 *************************************************************************************/
chdir(dirname(__DIR__));
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once 'vendor/autoload.php';
require_once 'config.php';
if (isset($dbconfig) && is_array($dbconfig)) {
	$host = (string) $dbconfig['db_server'];
	if ($host === 'db' || $host === 'mysql') {
		$dbconfig['db_server'] = '127.0.0.1';
		$dbconfig['db_port'] = ':3307';
		$dbconfig['db_hostname'] = '127.0.0.1:3307';
	}
}
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');
require_once 'modules/Users/Users.php';
require_once 'modules/Vtiger/models/NotificationService.php';

global $current_user;
$current_user = Users::getActiveAdminUser();
$db = PearDatabase::getInstance();

$pass = 0;
$fail = 0;
function ok($cond, $label, $extra = '') {
	global $pass, $fail;
	if ($cond) { $pass++; echo "  [PASS] $label\n"; }
	else { $fail++; echo "  [FAIL] $label" . ($extra !== '' ? " -> {$extra}" : '') . "\n"; }
}
function section($t) { echo "\n== $t ==\n"; }

$userId = (int)$current_user->id;
echo "User test: id={$userId}\n";

/* =====================================================================
 * 1. decodeMessage — nhận diện marker R1
 * ===================================================================== */
section('1. decodeMessage nhận diện R1');
$marker = '[[mk_r1:leadId=5009;status=offline_hen_goi_lai;module=Leads;flow=offline]]';
$msgR1 = "R1 · Offline · Hẹn gọi lại\nNguyễn Văn A\n" . $marker;
$dec = Vtiger_NotificationService::decodeMessage($msgR1);
ok($dec['type'] === 'r1', 'message có marker [[mk_r1:]] → type = r1', 'type=' . $dec['type']);
ok(strpos($dec['message'], '[[mk_r1:') !== false, 'marker vẫn còn trong message (JS mới strip)', '');

$dec2 = Vtiger_NotificationService::decodeMessage('Khách hàng Nguyễn A được assign cho bạn');
ok($dec2['type'] === 'assign', 'không có marker → vẫn assign', 'type=' . $dec2['type']);

$dec3 = Vtiger_NotificationService::decodeMessage('Báo giá sắp đến hạn');
ok($dec3['type'] === 'reminder', 'không có marker → vẫn reminder', 'type=' . $dec3['type']);

$dec4 = Vtiger_NotificationService::decodeMessage('Cần CSKH gọi lại R01');
ok($dec4['type'] === 'cskh', 'CSKH thật (không marker R1) vẫn là cskh', 'type=' . $dec4['type']);

$dec5 = Vtiger_NotificationService::decodeMessage('[t:r1]' . $msgR1);
ok($dec5['type'] === 'r1', 'token [t:r1] vẫn ra r1', 'type=' . $dec5['type']);

ok(Vtiger_NotificationService::hasR1Marker($msgR1) === true, 'hasR1Marker() true khi có marker');
ok(Vtiger_NotificationService::hasR1Marker('xin chào') === false, 'hasR1Marker() false khi không có marker');

/* =====================================================================
 * 2. categoryFromType — r1 → Lịch hẹn
 * ===================================================================== */
section('2. Phân nhóm');
ok(Vtiger_NotificationService::categoryFromType('r1') === 'lich_hen', 'r1 → nhóm Lịch hẹn', Vtiger_NotificationService::categoryFromType('r1'));
ok(Vtiger_NotificationService::categoryFromType('reminder') === 'lich_hen', 'reminder → Lịch hẹn');
ok(Vtiger_NotificationService::categoryFromType('cskh') === 'canh_bao', 'cskh → Cảnh báo');
ok(Vtiger_NotificationService::categoryFromType('assign') === 'cong_viec', 'assign → Việc cần xử lý');

/* =====================================================================
 * 3. Ưu tiên sắp xếp — r1 luôn đầu
 * ===================================================================== */
section('3. Ưu tiên sắp xếp');
$rows = array(
	array('id' => '1', 'notif_type' => 'other', 'is_read' => 0, 'created_at' => '2026-01-02 10:00:00', 'message' => 'x'),
	array('id' => '2', 'notif_type' => 'assign', 'is_read' => 0, 'created_at' => '2026-01-01 10:00:00', 'message' => 'x'),
	array('id' => '3', 'notif_type' => 'r1', 'is_read' => 0, 'created_at' => '2026-01-01 09:00:00', 'message' => 'x'),
	array('id' => '4', 'notif_type' => 'cskh', 'is_read' => 0, 'created_at' => '2026-01-03 10:00:00', 'message' => 'x'),
);
$ref = new ReflectionMethod('Vtiger_NotificationService', 'notifSortPriority');
$ref->setAccessible(true);
$pR1 = $ref->invoke(null, 'r1');
$pAssign = $ref->invoke(null, 'assign');
$pCskh = $ref->invoke(null, 'cskh');
ok($pR1 > $pAssign, 'r1 ưu tiên cao hơn assign', "r1={$pR1} assign={$pAssign}");
ok($pR1 > $pCskh, 'r1 ưu tiên cao hơn cskh', "r1={$pR1} cskh={$pCskh}");

/* =====================================================================
 * 4. Chuông thật — chèn TB R1 → API trả type r1 + category lich_hen
 * ===================================================================== */
section('4. Chuông thật (DB)');
$TEST_MARK = 'MKTESTR1TYPE ' . date('YmdHis');
$leadId = 0;
try {
	$lead = Vtiger_Record_Model::getInstanceById(1, 'Leads');
	if ($lead) { $leadId = 1; }
} catch (Exception $e) { /* ignore */ }

$inserted = array();
foreach (array('r1', 'other') as $kind) {
	$msg = $kind === 'r1'
		? $TEST_MARK . "\nR1 · Offline · Hẹn gọi lại\nKH Test\n" . $marker
		: $TEST_MARK . "\nGhi chú thường";
	$db->pquery(
		'INSERT INTO vtiger_notifications (userid, module, recordid, message, is_read, created_at)
		 VALUES (?,?,?,?,0,NOW())',
		array($userId, 'Leads', $leadId, $msg)
	);
	$inserted[] = (int)$db->getLastInsertID();
}
ok(count($inserted) === 2, 'đã chèn 2 thông báo test');

$list = Vtiger_NotificationService::getListByCategory($userId, 'all', 200, 'all');
$found = array();
foreach ($list['list'] as $n) {
	if (strpos((string)$n['message'], $TEST_MARK) !== false) {
		$found[(string)$n['notif_type']] = $n;
	}
}
ok(isset($found['r1']), 'API trả về type = r1 cho TB có marker', 'types=' . implode(',', array_keys($found)));
if (isset($found['r1'])) {
	ok($found['r1']['category'] === 'lich_hen', 'category của TB R1 = lich_hen', $found['r1']['category']);
	ok(strpos((string)$found['r1']['detail_url'], 'mk_focus=') !== false
		|| strpos((string)$found['r1']['detail_url'], 'mk_open_record=') !== false
		|| strpos((string)$found['r1']['detail_url'], 'module=Leads') !== false,
		'detail_url của TB R1 trỏ về list Leads', $found['r1']['detail_url']);
}
ok(isset($found['other']), 'TB thường vẫn type = other');

/* R1 phải nằm trước TB "other" cùng trạng thái đọc (dựa vào sort) */
$idxR1 = -1; $idxOther = -1; $k = 0;
foreach ($list['list'] as $n) {
	if (strpos((string)$n['message'], $TEST_MARK) === false) { $k++; continue; }
	if ((string)$n['notif_type'] === 'r1' && $idxR1 < 0) { $idxR1 = $k; }
	if ((string)$n['notif_type'] === 'other' && $idxOther < 0) { $idxOther = $k; }
	$k++;
}
ok($idxR1 >= 0 && $idxOther >= 0 && $idxR1 < $idxOther, 'TB R1 đứng trước TB thường trong danh sách', "r1@{$idxR1} other@{$idxOther}");

/* Lọc theo nhóm Lịch hẹn phải thấy TB R1 */
$listLH = Vtiger_NotificationService::getListByCategory($userId, 'lich_hen', 200, 'all');
$inLH = false;
foreach ($listLH['list'] as $n) {
	if (strpos((string)$n['message'], $TEST_MARK) !== false && (string)$n['notif_type'] === 'r1') { $inLH = true; break; }
}
ok($inLH, 'lọc nhóm "Lịch hẹn" thấy TB R1');

/* =====================================================================
 * 5. Dọn dẹp
 * ===================================================================== */
section('5. Dọn dẹp');
foreach ($inserted as $id) {
	$db->pquery('DELETE FROM vtiger_notifications WHERE id = ?', array($id));
}
$chk = $db->pquery(
	'SELECT COUNT(*) AS c FROM vtiger_notifications WHERE message LIKE ?',
	array($TEST_MARK . '%')
);
$cnt = 0;
if ($chk && $db->num_rows($chk) > 0) { $cnt = (int)$db->query_result($chk, 0, 'c'); }
ok($cnt === 0, 'không còn thông báo test trong DB', 'c=' . $cnt);

echo "\n================================\n";
echo "  PASS: $pass   FAIL: $fail\n";
echo "================================\n";
exit($fail > 0 ? 1 : 0);
