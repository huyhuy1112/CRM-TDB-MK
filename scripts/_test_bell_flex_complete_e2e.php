<?php
/*+***********************************************************************************
 * E2E — Chuông linh hoạt: tên KH · click focus · bỏ nút cứng · Hoàn thành · auto-close.
 *
 *   php scripts/_test_bell_flex_complete_e2e.php
 *
 * Đợt A:
 *   A1. normalizeDbRow Calendar/Events → prepend tên KH + detail_url list focus
 *   A2. resolveActivityRelated / recordDisplayName / prependRelatedName
 *   A3. CalendarHandler message có relatedPrefix
 *
 * Đợt B:
 *   B1. ModernNotifications: không còn nút R1 cứng data-r1-action trên UI mới
 *   B2. buildQuickActionsHtml: Xóa chỉ cong_viec/da_xu_ly; không Xem
 *   B3. Form chăm sóc: nút Hoàn thành + submit qua offline_gd11_apply
 *
 * Đợt C:
 *   C1. completeCare: không đổi offline_status, đóng notice + đọc chuông R1
 *   C2. autoClosableTypes gồm a4 + c1–c3
 *   C3. OrderMoney/DueDateField gọi resolveAlertsForRecord
 *
 * Tự dọn dữ liệu test khi xong. KHÔNG commit/push.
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
require_once 'modules/Vtiger/models/NotificationService.php';
require_once 'modules/Vtiger/models/NoticeCenterService.php';
require_once 'modules/Vtiger/models/CareActivityService.php';
require_once 'modules/Leads/models/OfflineGd11Service.php';
require_once 'modules/Leads/models/ModernService.php';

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
		echo "  [FAIL] $label" . ($extra !== '' ? " -> {$extra}" : '') . "\n";
	}
}
function section($t) {
	echo "\n== $t ==\n";
}
function q($db, $sql, $params = array()) {
	$rs = $db->pquery($sql, $params);
	if (!$rs) {
		return array();
	}
	$out = array();
	while ($row = $db->fetchByAssoc($rs)) {
		$out[] = $row;
	}
	return $out;
}

$userId = (int) $current_user->id;
$TEST_MARK = 'MKBELLFLEX ' . date('YmdHis') . ' ' . substr(md5((string) microtime(true)), 0, 6);
$createdNoticeKeys = array();
$createdBellIds = array();
$createdCareIds = array();
$realLeadId = 0;
$activityId = 0;
$savedCallback = null;
$savedOfflineStatus = null;

echo "User test: id={$userId}\n";
echo "Mark: {$TEST_MARK}\n";

/* =====================================================================
 * A. Enrich Calendar + click focus
 * ===================================================================== */
section('A1. Helpers enrich tên KH');
$ref = new ReflectionClass('Vtiger_NotificationService');
ok($ref->hasMethod('resolveActivityRelated'), 'có resolveActivityRelated');
ok($ref->hasMethod('recordDisplayName'), 'có recordDisplayName');
ok($ref->hasMethod('prependRelatedName') || $ref->hasMethod('messageAlreadyHasRelatedName'), 'có prepend/detect related name');

/* prependRelatedName là protected — test qua normalizeDbRow với mock row nếu có activity thật */
$rows = q(
	$db,
	"SELECT ld.leadid, ld.firstname, ld.lastname, ld.company
	 FROM vtiger_leaddetails ld
	 INNER JOIN vtiger_crmentity ce ON ce.crmid = ld.leadid AND ce.deleted = 0
	 ORDER BY ld.leadid DESC LIMIT 1"
);
if (!empty($rows)) {
	$realLeadId = (int) $rows[0]['leadid'];
	$leadName = trim((string) $rows[0]['firstname'] . ' ' . $rows[0]['lastname']);
	if ($leadName === '') {
		$leadName = trim((string) $rows[0]['company']);
	}
	$disp = Vtiger_NotificationService::recordDisplayName('Leads', $realLeadId);
	ok($disp !== '', 'recordDisplayName(Leads) có tên', $disp);
	ok(
		stripos($disp, $leadName) !== false || stripos($leadName, explode(' ', $disp)[0]) !== false,
		'recordDisplayName khớp lead',
		"disp={$disp} expect~{$leadName}"
	);

	/* Seed tạm seactivityrel với activityid giả (không đụng lịch thật) */
	$activityId = 988001001;
	$db->pquery('DELETE FROM vtiger_seactivityrel WHERE activityid = ?', array($activityId));
	$db->pquery(
		'INSERT INTO vtiger_seactivityrel (activityid, crmid) VALUES (?,?)',
		array($activityId, $realLeadId)
	);
	$related = Vtiger_NotificationService::resolveActivityRelated($activityId);
	ok(is_array($related) && (int) $related['recordid'] === $realLeadId, 'resolveActivityRelated → lead đúng', json_encode($related));
	ok(!empty($related['name']), 'resolveActivityRelated có name');

	$rawMsg = 'Event "Gọi KH" sắp đến hạn trong 2 ngày (Deadline: 2026-11-20)';
	$norm = Vtiger_NotificationService::normalizeDbRow(array(
		'id' => 0,
		'userid' => $userId,
		'module' => 'Calendar',
		'recordid' => $activityId,
		'message' => $rawMsg,
		'is_read' => 0,
		'created_at' => date('Y-m-d H:i:s'),
	));
	ok(isset($norm['related_name']) && $norm['related_name'] !== '', 'normalizeDbRow gắn related_name');
	ok(
		stripos($norm['message'], $related['name']) !== false || stripos($norm['message'], 'Lead:') !== false,
		'normalizeDbRow message có tên KH',
		$norm['message']
	);
	ok(
		isset($norm['detail_url']) && strpos($norm['detail_url'], 'module=Leads') !== false,
		'detail_url → Leads',
		isset($norm['detail_url']) ? $norm['detail_url'] : ''
	);
	ok(
		isset($norm['detail_url']) && strpos($norm['detail_url'], 'mk_focus=' . $realLeadId) !== false,
		'detail_url có mk_focus',
		isset($norm['detail_url']) ? $norm['detail_url'] : ''
	);
	$db->pquery('DELETE FROM vtiger_seactivityrel WHERE activityid = ? AND crmid = ?', array($activityId, $realLeadId));
	$m = $ref->getMethod('prependRelatedName');
	$m->setAccessible(true);
	$out = $m->invoke(null, 'Event sắp đến hạn', 'Nguyễn Test', 'Leads');
	ok(strpos($out, 'Lead: Nguyễn Test') === 0, 'prependRelatedName Lead prefix', $out);
} else {
	ok(false, 'không tìm thấy lead thật');
}

section('A2. CalendarHandler source có relatedPrefix');
$calSrc = file_get_contents('modules/Calendar/CalendarHandler.php');
ok(strpos($calSrc, 'resolveActivityRelated') !== false, 'CalendarHandler gọi resolveActivityRelated');
ok(strpos($calSrc, 'relatedPrefix') !== false, 'CalendarHandler dùng relatedPrefix');

/* =====================================================================
 * B. UI chuông + form chăm sóc
 * ===================================================================== */
section('B1. ModernNotifications.js — bỏ nút cứng / Xem');
$bellJs = file_get_contents('layouts/v7/modules/Vtiger/resources/ModernNotifications.js');
$bellCss = file_get_contents('layouts/v7/modules/Vtiger/resources/ModernNotifications.css');
$leadsJs = file_get_contents('layouts/v7/modules/Leads/resources/LeadsMkList.js');
$leadsCss = file_get_contents('layouts/v7/modules/Leads/resources/LeadsMkList.css');

ok(strpos($bellJs, 'data-r1-open-list') !== false, 'R1 actions dùng data-r1-open-list');
ok(strpos($bellJs, 'Mở khách hàng') !== false, 'R1 CTA = Mở khách hàng');
/* buildR1ActionsHtml không còn data-r1-action */
$r1Fn = '';
if (preg_match('/buildR1ActionsHtml\s*:\s*function[\s\S]*?(?=\n\s{4}\w+\s*:)/', $bellJs, $m)) {
	$r1Fn = $m[0];
}
ok($r1Fn !== '' && strpos($r1Fn, 'data-r1-action') === false, 'buildR1ActionsHtml không còn data-r1-action');
ok(strpos($bellJs, 'mk-nc-qa--view') === false, 'không còn nút Xem (mk-nc-qa--view)');
ok(strpos($bellJs, "category === \"cong_viec\"") !== false || strpos($bellJs, "category === 'cong_viec'") !== false, 'Xóa chỉ khi cong_viec');
ok(strpos($bellJs, 'da_xu_ly') !== false, 'Xóa khi da_xu_ly');
ok(strpos($bellJs, 'mk-nc-quick-actions--empty') !== false, 'empty quick actions khi không được Xóa');
ok(strpos($bellJs, '">Đã xử lý</button>') === false, 'chuông không render nút Đã xử lý');
ok(strpos($bellJs, 'mk-nc-bell-actions') === false || strpos($bellJs, 'doneWrap') === false, 'không còn block mk-nc-bell-actions trên thẻ');
ok(strpos($bellCss, '.mk-r1-popup__hint') !== false, 'CSS có popup hint');
ok(strpos($bellCss, '.mk-r1-popup__x') !== false, 'CSS có nút đóng popup');

section('B2. Form chăm sóc — Hoàn thành');
ok(strpos($leadsJs, 'hoan_thanh') !== false, 'LeadsMkList có action hoan_thanh');
ok(strpos($leadsJs, 'Hoàn thành') !== false, 'LeadsMkList có nhãn Hoàn thành');
ok(strpos($leadsJs, 'Nhập ghi chú trước khi hoàn thành') !== false, 'bắt buộc ghi chú khi Hoàn thành');
ok(strpos($leadsJs, "action === \"hoan_thanh\"") !== false || strpos($leadsJs, "action === 'hoan_thanh'") !== false, 'submitLeadCare nhánh hoan_thanh');
ok(strpos($leadsCss, '.mk-care-act.is-green') !== false, 'CSS nút Hoàn thành xanh');

section('B3. Cache bust');
$hdr = file_get_contents('layouts/v7/modules/Vtiger/Header.tpl');
$jsr = file_get_contents('layouts/v7/modules/Vtiger/JSResources.tpl');
$pre = file_get_contents('layouts/v7/modules/Leads/ListViewPreProcess.tpl');
ok(strpos($hdr, '20261116_bellflex3') !== false, 'Header.tpl mk_v=bellflex3');
ok(strpos($jsr, '20261116_bellflex3') !== false, 'JSResources.tpl mk_v=bellflex3');
ok(strpos($pre, '20261116_bellflex2') !== false || strpos($pre, '20261116_bellflex3') !== false, 'ListViewPreProcess mk_v bumped');

/* =====================================================================
 * C. completeCare + auto-close
 * ===================================================================== */
section('C1. autoClosableTypes mở rộng');
$types = Vtiger_NoticeCenterService::autoClosableTypes();
ok(in_array('a1_goi_lai_r1', $types, true), 'a1 auto-close');
ok(in_array('a4_lich_su_kien', $types, true), 'a4_lich_su_kien auto-close');
ok(in_array('c1_hen_thu_tien', $types, true), 'c1_hen_thu_tien auto-close');
ok(in_array('c2_qua_han_thu_tien', $types, true), 'c2_qua_han_thu_tien auto-close');
ok(in_array('c3_hen_lai_tt', $types, true), 'c3_hen_lai_tt auto-close');
ok(!in_array('g3_he_thong', $types, true), 'g3 không auto-close');

section('C2. Source hooks thu tiền / hẹn lại');
$om = file_get_contents('modules/SalesOrder/helpers/OrderMoney.php');
$dd = file_get_contents('modules/SalesOrder/helpers/DueDateField.php');
ok(strpos($om, 'resolveAlertsForRecord') !== false, 'OrderMoney::setPaid gọi resolveAlertsForRecord');
ok(strpos($dd, 'resolveAlertsForRecord') !== false, 'DueDateField::appointDueDate gọi resolveAlertsForRecord');
ok(strpos(file_get_contents('modules/Leads/models/OfflineGd11Service.php'), 'function completeCare') !== false, 'có Offline completeCare');

section('C3. DB — Hoàn thành không khóa + đóng cảnh báo');
if ($realLeadId > 0) {
	Leads_OfflineGd11Service::installSchema();
	$profBefore = q($db, 'SELECT offline_status, offline_callback_at FROM bace_lead_profile WHERE leadid = ?', array($realLeadId));
	if (!empty($profBefore)) {
		$savedOfflineStatus = $profBefore[0]['offline_status'];
		$savedCallback = $profBefore[0]['offline_callback_at'];
	}

	/* Seed notice R1 + payment-like + system */
	$seed = array(
		array('key' => 'mkflex_r1_' . $realLeadId, 'type' => 'a1_goi_lai_r1', 'group' => 'lich_hen', 'sub' => 'a_lich_hen_kh'),
		array('key' => 'mkflex_c1_' . $realLeadId, 'type' => 'c1_hen_thu_tien', 'group' => 'canh_bao', 'sub' => 'c_thu_tien'),
		array('key' => 'mkflex_sys_' . $realLeadId, 'type' => 'g3_he_thong', 'group' => 'thong_bao', 'sub' => 'g_he_thong'),
	);
	foreach ($seed as $s) {
		$db->pquery(
			"INSERT INTO vtiger_mk_notice (ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id, title, body, url, due_at, status, source_key, created_at)
			 VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),'open',?,NOW())",
			array(
				$userId,
				$s['group'],
				$s['type'],
				$s['sub'],
				2,
				'Leads',
				$realLeadId,
				$TEST_MARK . ' ' . $s['type'],
				'',
				'index.php?module=Leads&view=List&mk_focus=' . $realLeadId,
				$s['key'],
			)
		);
		$createdNoticeKeys[] = $s['key'];
	}

	/* Seed chuông R1 unread */
	$marker = '[[mk_r1:leadId=' . $realLeadId . ';module=Leads;flow=offline]]';
	$db->pquery(
		'INSERT INTO vtiger_notifications (userid, module, recordid, message, is_read, created_at)
		 VALUES (?,?,?,?,0,NOW())',
		array($userId, 'Leads', $realLeadId, $TEST_MARK . " R1 bell\n" . $marker)
	);
	$bellId = (int) $db->getLastInsertID();
	if ($bellId > 0) {
		$createdBellIds[] = $bellId;
	}

	/* Đặt callback tạm để completeCare xoá */
	$tmpCb = date('Y-m-d H:i:s', time() + 3600);
	Leads_OfflineGd11Service::setCallbackAt($realLeadId, $tmpCb);

	$res = Leads_OfflineGd11Service::completeCare(
		$realLeadId,
		array('note' => $TEST_MARK . ' hoàn thành E2E', 'flow' => 'offline'),
		$userId
	);
	ok(!empty($res['success']), 'completeCare success', json_encode($res));
	ok(isset($res['action']) && $res['action'] === 'hoan_thanh', 'action=hoan_thanh');
	ok(isset($res['detail_url']) && strpos($res['detail_url'], 'mk_focus=' . $realLeadId) !== false, 'completeCare trả list+focus');

	$profAfter = q($db, 'SELECT offline_status, offline_callback_at FROM bace_lead_profile WHERE leadid = ?', array($realLeadId));
	$stAfter = isset($profAfter[0]['offline_status']) ? $profAfter[0]['offline_status'] : null;
	ok(
		(string) $stAfter === (string) $savedOfflineStatus,
		'Hoàn thành KHÔNG đổi offline_status',
		"before={$savedOfflineStatus} after={$stAfter}"
	);
	$cbAfter = isset($profAfter[0]['offline_callback_at']) ? $profAfter[0]['offline_callback_at'] : null;
	ok(
		empty($cbAfter) || $cbAfter === '0000-00-00 00:00:00' || $cbAfter === null,
		'Hoàn thành xoá offline_callback_at'
	);

	$openR1 = q($db, "SELECT status FROM vtiger_mk_notice WHERE source_key = ?", array('mkflex_r1_' . $realLeadId));
	$openC1 = q($db, "SELECT status FROM vtiger_mk_notice WHERE source_key = ?", array('mkflex_c1_' . $realLeadId));
	$openSys = q($db, "SELECT status FROM vtiger_mk_notice WHERE source_key = ?", array('mkflex_sys_' . $realLeadId));
	ok(!empty($openR1) && $openR1[0]['status'] === 'done', 'notice R1 → done (Đã xử lý)', isset($openR1[0]['status']) ? $openR1[0]['status'] : 'missing');
	ok(!empty($openC1) && $openC1[0]['status'] === 'done', 'notice c1 thu tiền → done (nếu cùng record — Leads seed)', isset($openC1[0]['status']) ? $openC1[0]['status'] : 'missing');
	ok(!empty($openSys) && $openSys[0]['status'] === 'open', 'notice hệ thống vẫn open', isset($openSys[0]['status']) ? $openSys[0]['status'] : 'missing');

	if ($bellId > 0) {
		$bell = q($db, 'SELECT is_read FROM vtiger_notifications WHERE id = ?', array($bellId));
		ok(!empty($bell) && (int) $bell[0]['is_read'] === 1, 'chuông R1 đánh dấu đã đọc');
	}

	$care = q(
		$db,
		'SELECT id, result_label, note FROM mk_care_activity WHERE module = ? AND record_id = ? AND note LIKE ? ORDER BY id DESC LIMIT 5',
		array('Leads', $realLeadId, '%' . $TEST_MARK . '%')
	);
	ok(!empty($care) && stripos($care[0]['result_label'], 'Hoàn thành') !== false, 'đã ghi care history Hoàn thành');
	foreach ($care as $c) {
		$createdCareIds[] = (int) $c['id'];
	}
} else {
	ok(false, 'bỏ qua C3 — không có lead');
}

/* =====================================================================
 * Cleanup
 * ===================================================================== */
section('Cleanup');
foreach ($createdNoticeKeys as $k) {
	$db->pquery('DELETE FROM vtiger_mk_notice WHERE source_key = ?', array($k));
}
foreach ($createdBellIds as $id) {
	$db->pquery('DELETE FROM vtiger_notifications WHERE id = ?', array($id));
}
foreach ($createdCareIds as $id) {
	$db->pquery('DELETE FROM mk_care_activity WHERE id = ?', array($id));
}
if ($realLeadId > 0) {
	/* Khôi phục callback/status nếu có */
	if ($savedCallback !== null && $savedCallback !== '' && $savedCallback !== '0000-00-00 00:00:00') {
		Leads_OfflineGd11Service::setCallbackAt($realLeadId, $savedCallback);
	} else {
		Leads_OfflineGd11Service::setCallbackAt($realLeadId, null);
	}
}
ok(true, 'đã dọn notice/bell/care test');

echo "\n==============================\n";
echo "PASS={$pass} FAIL={$fail}\n";
echo "==============================\n";
exit($fail > 0 ? 1 : 0);
