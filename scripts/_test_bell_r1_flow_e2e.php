<?php
/*+***********************************************************************************
 * E2E — Luồng thật từ chuông: "Hẹn gọi lại" & "Đã xác nhận" (backend end-to-end).
 *
 *   php scripts/_test_bell_r1_flow_e2e.php
 *
 * Dùng 1 Lead thật (bace_lead_profile) làm fixture:
 *   1. Hẹn gọi lại kèm callback_at → lưu offline_callback_at
 *      + ghi lịch sử chăm sóc (có "Hẹn gọi lại: dd/mm/yyyy HH:ii")
 *      + tạo lịch nhắc chuông đúng giờ (bace_notification_schedule)
 *      + trả focus_url (List + mk_focus)
 *   2. Đã xác nhận → trả focus_url (List + mk_focus), huỷ lịch R1
 *   3. Auto-close: sau khi hẹn gọi lại, notice R1 của lead → done
 *
 * Tự khôi phục dữ liệu lead về trạng thái ban đầu.
 *************************************************************************************/
chdir(dirname(__DIR__));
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
require_once 'modules/Vtiger/models/NoticeCenterService.php';
require_once 'modules/Leads/models/OfflineGd11Service.php';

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
function q($db, $sql, $params = array()) {
	$rs = $db->pquery($sql, $params);
	if (!$rs) { return array(); }
	$out = array();
	while ($row = $db->fetchByAssoc($rs)) { $out[] = $row; }
	return $out;
}

$userId = (int) $current_user->id;
$TEST_MARK = 'MKR1FLOW ' . date('YmdHis') . ' ' . substr(md5((string) microtime(true)), 0, 6);

echo "User test: id={$userId}\n";

/* ---------------------------------------------------------------------
 * Chọn 1 lead thật làm fixture + lưu trạng thái gốc
 * ------------------------------------------------------------------ */
section('0. Fixture');
$rows = q($db, "SELECT leadid FROM bace_lead_profile WHERE is_modern = 1 ORDER BY leadid DESC LIMIT 5");
if (empty($rows)) {
	echo "  [FATAL] Không có lead thật trong bace_lead_profile.\n";
	exit(1);
}
$leadId = (int) $rows[0]['leadid'];
$orig = q($db, 'SELECT offline_status, offline_r1_hen_goi, offline_r1_khong_nghe, offline_r1_sai_tt, offline_callback_at, next_action FROM bace_lead_profile WHERE leadid = ?', array($leadId));
$origRow = $orig[0];
echo "  Fixture leadId={$leadId}\n";

/* Dọn lịch R1 cũ + notice test trước khi test */
$db->pquery("DELETE FROM bace_notification_schedule WHERE recordid = ? AND module = 'Leads' AND delivered_at IS NULL AND source_key LIKE ?", array($leadId, 'r1_lead_' . $leadId . '%'));
$noticeKeys = array('mkflow_' . $leadId);
$db->pquery('DELETE FROM vtiger_mk_notice WHERE source_key IN (?)', array('mkflow_' . $leadId));

/* ---------------------------------------------------------------------
 * 1. Hẹn gọi lại kèm callback_at
 * ------------------------------------------------------------------ */
section('1. Hẹn gọi lại (có callback_at)');
$callbackAt = date('Y-m-d H:i:s', strtotime('+2 days 10:30'));
$out = Leads_OfflineGd11Service::handleR1NotifAction(
	$leadId,
	'hen_goi_lai',
	$userId,
	'Leads',
	array(
		'flow' => 'offline',
		'callback_at' => $callbackAt,
		'note' => $TEST_MARK . ' Khách bận sáng, hẹn gọi lại chiều.',
	)
);
ok(is_array($out) && !empty($out['success']), 'handleR1NotifAction(hen_goi_lai) thành công', isset($out['error']) ? $out['error'] : '');
ok(isset($out['detail_url']) && strpos($out['detail_url'], 'mk_focus=' . $leadId) !== false, 'trả detail_url có mk_focus', isset($out['detail_url']) ? $out['detail_url'] : '');
ok(isset($out['focus_url']) && strpos($out['focus_url'], 'view=List') !== false, 'trả focus_url trỏ List', isset($out['focus_url']) ? $out['focus_url'] : '');
ok(isset($out['callback_at']) && $out['callback_at'] === $callbackAt, 'trả callback_at', isset($out['callback_at']) ? $out['callback_at'] : '');
ok(isset($out['callback_at_label']) && !empty($out['callback_at_label']), 'trả callback_at_label', isset($out['callback_at_label']) ? $out['callback_at_label'] : '');

/* 1b. Lưu offline_callback_at */
$cb = q($db, 'SELECT offline_callback_at FROM bace_lead_profile WHERE leadid = ?', array($leadId));
ok(!empty($cb) && (string)$cb[0]['offline_callback_at'] === $callbackAt, 'DB lưu offline_callback_at đúng giờ', isset($cb[0]['offline_callback_at']) ? $cb[0]['offline_callback_at'] : 'NULL');

/* 1c. Lịch sử chăm sóc có dòng "Hẹn gọi lại: dd/mm/yyyy HH:ii" */
$care = q($db, 'SELECT result_label, note FROM mk_care_activity WHERE module = ? AND record_id = ? ORDER BY id DESC LIMIT 5', array('Leads', $leadId));
$foundCare = false;
$careNote = '';
foreach ($care as $c) {
	if (strpos((string)$c['note'], 'Hẹn gọi lại:') !== false) {
		$foundCare = true;
		$careNote = (string)$c['note'];
		break;
	}
}
ok($foundCare, 'lịch sử chăm sóc có dòng "Hẹn gọi lại:"', 'note=' . $careNote);
if ($foundCare) {
	$expectLabel = 'Hẹn gọi lại: ' . date('d/m/Y H:i', strtotime($callbackAt));
	ok(strpos($careNote, $expectLabel) !== false, 'ghi chú chăm sóc đúng giờ đã chọn', $careNote);
}
$foundSaleNote = false;
foreach ($care as $c) {
	if (strpos((string)$c['note'], $TEST_MARK) !== false) { $foundSaleNote = true; break; }
}
ok($foundSaleNote, 'ghi chú của sale được giữ trong lịch sử chăm sóc');

/* 1d. Lịch nhắc chuông đúng giờ */
$sched = q($db, "SELECT deliver_at, source_key FROM bace_notification_schedule WHERE recordid = ? AND module = 'Leads' AND delivered_at IS NULL AND source_key LIKE ?", array($leadId, 'r1_lead_' . $leadId . '%'));
ok(!empty($sched), 'đã tạo lịch nhắc chuông (bace_notification_schedule)', 'n=' . count($sched));
if (!empty($sched)) {
	ok((string)$sched[0]['deliver_at'] === $callbackAt, 'lịch nhắc đúng giờ đã chọn', 'got=' . $sched[0]['deliver_at'] . ' want=' . $callbackAt);
}

/* 1e. Auto-close notice R1 của lead */
$db->pquery(
	"INSERT INTO vtiger_mk_notice (ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id, title, body, url, due_at, status, source_key, created_at)
	 VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),'open',?,NOW())",
	array($userId, 'lich_hen', 'a1_goi_lai_r1', 'a_lich_hen_kh', 2, 'Leads', $leadId, $TEST_MARK . ' R1 flow', '', 'x', 'mkflow_' . $leadId)
);
$noticeKeys = array('mkflow_' . $leadId);
$db->pquery(
	"INSERT INTO vtiger_mk_notice (ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id, title, body, url, due_at, status, source_key, created_at)
	 VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),'open',?,NOW())",
	array($userId, 'thong_bao', 'g3_he_thong', 'g_he_thong', 1, 'Leads', $leadId, $TEST_MARK . ' Hệ thống', '', 'x', 'mkflow_sys_' . $leadId)
);
$noticeKeys[] = 'mkflow_sys_' . $leadId;

/* Ghi hành động (như sale gọi lần 2 + ghi chú) */
Vtiger_CareActivityService::log('Leads', $leadId, 'R1', 'Hẹn gọi lại · lần 2', $TEST_MARK . ' Gọi lần 2', $userId);
$nr = q($db, "SELECT source_key, status FROM vtiger_mk_notice WHERE source_key IN ('mkflow_?', 'mkflow_sys_?')", array($leadId, $leadId));
$st = array();
foreach ($nr as $r) { $st[$r['source_key']] = $r['status']; }
ok(isset($st['mkflow_' . $leadId]) && $st['mkflow_' . $leadId] === 'done', 'ghi hành động → cảnh báo R1 tự đóng');
ok(isset($st['mkflow_sys_' . $leadId]) && $st['mkflow_sys_' . $leadId] === 'open', 'cảnh báo hệ thống KHÔNG bị đóng');

/* ---------------------------------------------------------------------
 * 2. Đã xác nhận
 * ------------------------------------------------------------------ */
section('2. Đã xác nhận');
$out2 = Leads_OfflineGd11Service::handleR1NotifAction(
	$leadId,
	'da_xac_nhan',
	$userId,
	'Leads',
	array('flow' => 'offline')
);
ok(is_array($out2) && !empty($out2['success']), 'handleR1NotifAction(da_xac_nhan) thành công', isset($out2['error']) ? $out2['error'] : '');
ok(isset($out2['detail_url']) && strpos($out2['detail_url'], 'view=List') !== false, 'detail_url trỏ List', isset($out2['detail_url']) ? $out2['detail_url'] : '');
ok(isset($out2['detail_url']) && strpos($out2['detail_url'], 'mk_focus=' . $leadId) !== false, 'detail_url có mk_focus');
ok(isset($out2['detail_url']) && strpos($out2['detail_url'], 'view=Detail') === false, 'KHÔNG còn view=Detail');
ok(isset($out2['lead']) && is_array($out2['lead']), 'trả lead để JS dùng');

/* Lịch R1 cũ bị huỷ */
$sched2 = q($db, "SELECT id FROM bace_notification_schedule WHERE recordid = ? AND module = 'Leads' AND delivered_at IS NULL AND source_key LIKE ?", array($leadId, 'r1_lead_' . $leadId . '%'));
ok(count($sched2) === 0, 'đã xác nhận → huỷ lịch nhắc R1 còn treo', 'n=' . count($sched2));

/* Lịch sử chăm sóc có "Đã xác nhận" */
$care2 = q($db, 'SELECT result_label FROM mk_care_activity WHERE module = ? AND record_id = ? ORDER BY id DESC LIMIT 3', array('Leads', $leadId));
$hasConfirm = false;
foreach ($care2 as $c) {
	if (strpos((string)$c['result_label'], 'Đã xác nhận') !== false) { $hasConfirm = true; break; }
}
ok($hasConfirm, 'lịch sử chăm sóc có dòng "Đã xác nhận"');

/* ---------------------------------------------------------------------
 * 3. Khôi phục dữ liệu
 * ------------------------------------------------------------------ */
section('3. Khôi phục fixture');
$db->pquery(
	'UPDATE bace_lead_profile SET offline_status = ?, offline_r1_hen_goi = ?, offline_r1_khong_nghe = ?, offline_r1_sai_tt = ?, offline_callback_at = ?, next_action = ? WHERE leadid = ?',
	array(
		$origRow['offline_status'],
		$origRow['offline_r1_hen_goi'],
		$origRow['offline_r1_khong_nghe'],
		$origRow['offline_r1_sai_tt'],
		$origRow['offline_callback_at'],
		$origRow['next_action'],
		$leadId,
	)
);
$db->pquery('DELETE FROM bace_notification_schedule WHERE recordid = ? AND module = ? AND delivered_at IS NULL AND source_key LIKE ?', array($leadId, 'Leads', 'r1_lead_' . $leadId . '%'));
$db->pquery('DELETE FROM vtiger_mk_notice WHERE source_key IN (?)', array('mkflow_' . $leadId));
$db->pquery('DELETE FROM vtiger_mk_notice WHERE source_key IN (?)', array('mkflow_sys_' . $leadId));
$db->pquery('DELETE FROM mk_care_activity WHERE module = ? AND record_id = ? AND note LIKE ?', array('Leads', $leadId, '%' . $TEST_MARK . '%'));
$db->pquery('DELETE FROM mk_care_activity WHERE module = ? AND record_id = ? AND (note LIKE ? OR note LIKE ?)', array('Leads', $leadId, 'Hẹn gọi lại:%', 'Hẹn gọi lại:%'));

$restore = q($db, 'SELECT offline_status, offline_callback_at FROM bace_lead_profile WHERE leadid = ?', array($leadId));
ok((string)$restore[0]['offline_status'] === (string)$origRow['offline_status'], 'offline_status đã khôi phục');
ok((string)$restore[0]['offline_callback_at'] === (string)$origRow['offline_callback_at'], 'offline_callback_at đã khôi phục');

$leftS = q($db, 'SELECT id FROM bace_notification_schedule WHERE recordid = ? AND delivered_at IS NULL AND source_key LIKE ?', array($leadId, 'r1_lead_' . $leadId . '%'));
ok(count($leftS) === 0, 'không còn lịch nhắc test');
$leftN = q($db, 'SELECT id FROM vtiger_mk_notice WHERE title LIKE ?', array('%' . $TEST_MARK . '%'));
ok(count($leftN) === 0, 'không còn notice test');

echo "\n================================\n";
echo "  PASS: $pass   FAIL: $fail\n";
echo "================================\n";
exit($fail > 0 ? 1 : 0);
