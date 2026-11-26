<?php
/*+***********************************************************************************
 * E2E — Chuông: điều hướng + sáng dòng · Hẹn gọi lại (lịch) · Auto-close cảnh báo.
 *
 *   php scripts/_test_bell_focus_schedule_e2e.php
 *
 * Đợt 1:
 *   A. "Đã xác nhận" → detail_url = Leads List + mk_focus (không phải Detail)
 *   B. "Hẹn gọi lại" → nhận callback_at → lưu offline_callback_at + ghi lịch sử
 *      chăm sóc + sinh lịch nhắc chuông đúng giờ → trả focus_url
 *   C. recordListUrl: Leads → mk_focus, Quotes → mk_focus, SalesOrder → mk_open_record
 *      + detailUrlForModule cho Quotes
 *   D. JS: modal lịch, ẩn nút "Đã xử lý" cho R1/CSKH, mk_focus trong Quotes list
 *
 * Đợt 2:
 *   E. autoResolveForRecord: đóng notice R1 gắn record khi ghi hành động
 *   F. KHÔNG đóng notice hệ thống (g3/b4/g1)
 *   G. CareActivityService::log → tự đóng + đánh dấu đọc thông báo R1 trong chuông
 *   H. Setting bật/tắt
 *
 * Tự dọn dẹp dữ liệu test khi xong.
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
	if (!$rs) { return array(); }
	$out = array();
	while ($row = $db->fetchByAssoc($rs)) { $out[] = $row; }
	return $out;
}

$userId = (int) $current_user->id;
$TEST_MARK = 'MKBELLFOCUS ' . date('YmdHis') . ' ' . substr(md5((string) microtime(true)), 0, 6);
$recId = 987654;          // recordId giả (không cần tồn tại thật cho các case URL)
$realLeadId = 0;          // dùng cho case DB thật (nếu tìm được lead)
$createdNoticeKeys = array();
$createdBellIds = array();

echo "User test: id={$userId}\n";

/* =====================================================================
 * 0. Chuẩn bị — cột offline_callback_at
 * ===================================================================== */
section('0. Schema offline_callback_at');
Leads_OfflineGd11Service::installSchema();
$col = q($db, "SHOW COLUMNS FROM bace_lead_profile LIKE 'offline_callback_at'");
ok(count($col) === 1, 'cột bace_lead_profile.offline_callback_at tồn tại', 'n=' . count($col));

/* =====================================================================
 * A. URL action từ chuông → List + mk_focus
 * ===================================================================== */
section('A. Đã xác nhận → List + mk_focus');
$url = Leads_OfflineGd11Service::bellListUrl('Leads', 12345);
ok(strpos($url, 'module=Leads') !== false, 'URL trỏ module Leads', $url);
ok(strpos($url, 'view=List') !== false, 'URL dùng view=List (không vào Detail)', $url);
ok(strpos($url, 'mk_focus=12345') !== false, 'URL có mk_focus=12345', $url);
ok(strpos($url, 'app=SALES') !== false, 'URL có app=SALES', $url);
ok(strpos($url, 'view=Detail') === false, 'URL KHÔNG còn view=Detail', $url);

$urlC = Leads_OfflineGd11Service::bellListUrl('Contacts', 777);
ok(strpos($urlC, 'module=Contacts') !== false, 'Contacts → module Contacts', $urlC);
ok(strpos($urlC, 'mk_open_record=777') !== false, 'Contacts → mk_open_record', $urlC);

/* =====================================================================
 * C. recordListUrl / detailUrlForModule
 * ===================================================================== */
section('C. URL sinh từ Trung tâm cảnh báo / chuông');
$uLeads = Vtiger_NoticeCenterService::recordListUrl('Leads', 321);
ok(strpos($uLeads, 'mk_focus=321') !== false, 'Leads → mk_focus', $uLeads);
$uQuotes = Vtiger_NoticeCenterService::recordListUrl('Quotes', 654);
ok(strpos($uQuotes, 'module=Quotes') !== false, 'Quotes → module Quotes', $uQuotes);
ok(strpos($uQuotes, 'mk_focus=654') !== false, 'Quotes → mk_focus (sáng dòng)', $uQuotes);
$uSo = Vtiger_NoticeCenterService::recordListUrl('SalesOrder', 987);
ok(strpos($uSo, 'mk_open_record=987') !== false, 'SalesOrder → mk_open_record', $uSo);
ok(strpos($uSo, 'app=SALES') !== false, 'SalesOrder → app=SALES', $uSo);
$uNone = Vtiger_NoticeCenterService::recordListUrl('Leads', '');
ok(strpos($uNone, 'mk_focus') === false, 'recordId rỗng → không có mk_focus', $uNone);

$dQ = Vtiger_NotificationService::detailUrlForModule('Quotes', 654);
ok(strpos($dQ, 'mk_focus=654') !== false, 'detailUrlForModule(Quotes) → mk_focus', $dQ);
$dL = Vtiger_NotificationService::detailUrlForModule('Leads', 321);
ok(strpos($dL, 'mk_focus=321') !== false, 'detailUrlForModule(Leads) → mk_focus', $dL);
$dC = Vtiger_NotificationService::detailUrlForModule('Leads', 321, '', 'cskh');
ok(strpos($dC, 'mk_focus=321') !== false, 'detailUrlForModule CSKH → mk_focus', $dC);

/* =====================================================================
 * B. Hẹn gọi lại — callback_at chuẩn hoá
 * ===================================================================== */
section('B. Chuẩn hoá giờ hẹn gọi lại');
ok(Leads_OfflineGd11Service::normalizeCallbackDateTime('2026-12-01T09:30') === '2026-12-01 09:30:00', 'datetime-local → Y-m-d H:i:s');
ok(Leads_OfflineGd11Service::normalizeCallbackDateTime('2026-12-01 09:30:00') === '2026-12-01 09:30:00', 'Y-m-d H:i:s giữ nguyên');
ok(Leads_OfflineGd11Service::normalizeCallbackDateTime('') === '', 'rỗng → rỗng');
ok(Leads_OfflineGd11Service::normalizeCallbackDateTime('abc') === '', 'sai định dạng → rỗng');

/* =====================================================================
 * B2. DB thật — setCallbackAt + profileBlock
 * ===================================================================== */
section('B2. Lưu & đọc giờ hẹn gọi lại (DB thật)');
$rows = q($db, "SELECT leadid FROM bace_lead_profile WHERE is_modern = 1 ORDER BY leadid DESC LIMIT 1");
if (!empty($rows)) {
	$realLeadId = (int) $rows[0]['leadid'];
	$when = date('Y-m-d H:i:s', time() + 86400);
	Leads_OfflineGd11Service::setCallbackAt($realLeadId, $when);
	$got = q($db, 'SELECT offline_callback_at FROM bace_lead_profile WHERE leadid = ?', array($realLeadId));
	ok(!empty($got) && (string) $got[0]['offline_callback_at'] === $when, 'setCallbackAt lưu đúng giờ', 'got=' . (isset($got[0]['offline_callback_at']) ? $got[0]['offline_callback_at'] : 'NULL'));

	$prof = q($db, 'SELECT offline_callback_at FROM bace_lead_profile WHERE leadid = ?', array($realLeadId));
	$block = Leads_OfflineGd11Service::profileBlock($prof[0], false);
	ok(!empty($block['offline_callback_at']), 'profileBlock trả offline_callback_at');
	ok($block['offline_next_due'] === $block['offline_callback_at'], 'profileBlock trả alias offline_next_due');

	$lead = Leads_ModernService::getLead((string) $realLeadId, $userId);
	ok(is_array($lead) && !empty($lead['offline_callback_at']), 'getLead trả offline_callback_at');
	ok(is_array($lead) && $lead['offline_callback_at'] === $when, 'getLead giá trị khớp DB');

	/* Xoá lại để không ảnh hưởng dữ liệu thật */
	Leads_OfflineGd11Service::setCallbackAt($realLeadId, '');
	$after = q($db, 'SELECT offline_callback_at FROM bace_lead_profile WHERE leadid = ?', array($realLeadId));
	ok(empty($after[0]['offline_callback_at']) || $after[0]['offline_callback_at'] === '0000-00-00 00:00:00', 'setCallbackAt("") xoá lịch');
} else {
	ok(false, 'không tìm thấy lead thật để test DB');
}

/* =====================================================================
 * D. JS — hỗ trợ các thay đổi chuông
 * ===================================================================== */
section('D. Kiểm tra mã nguồn JS/CSS/TPL');
$bellJs = file_get_contents('layouts/v7/modules/Vtiger/resources/ModernNotifications.js');
$bellCss = file_get_contents('layouts/v7/modules/Vtiger/resources/ModernNotifications.css');
$quotesJs = file_get_contents('layouts/v7/modules/Quotes/resources/List.js');
$soJs = file_get_contents('layouts/v7/modules/SalesOrder/resources/List.js');
$mkCss = file_get_contents('layouts/v7/modules/Vtiger/resources/MkSalesListTable.css');
$qtCss = file_get_contents('layouts/v7/modules/Quotes/resources/QuoteList.css');

ok(strpos($bellJs, 'openScheduleCallbackModal') !== false, 'JS có hàm mở modal hẹn gọi lại');
ok(strpos($bellJs, 'submitScheduleCallback') !== false, 'JS có hàm lưu lịch hẹn');
ok(strpos($bellJs, 'mk-nc-cb-when') !== false, 'JS có input chọn thời gian (datetime-local)');
ok(strpos($bellJs, 'callback_at') !== false, 'JS gửi callback_at lên API');
ok(strpos($bellJs, 'schedule_callback') !== false, 'JS có mode schedule_callback');
ok(strpos($bellJs, 'result.focus_url') !== false, 'JS dùng focus_url để mở list sáng dòng');
ok(strpos($bellJs, '">Đã xử lý</button>') === false, 'chuông không render nút Đã xử lý');
ok(strpos($bellJs, 'doneWrap') === false, 'không còn block doneWrap trên thẻ chuông');
ok(strpos($bellCss, '.mk-nc-calllog--schedule') !== false, 'CSS có biến thể modal hẹn gọi lại');
ok(strpos($bellCss, '.mk-nc-calllog__input') !== false, 'CSS có style input');
ok(strpos($quotesJs, '"mk_focus"') !== false, 'Quotes list hỗ trợ mk_focus');
ok(strpos($quotesJs, 'mk-sales-row-focused') !== false, 'Quotes list thêm class sáng dòng');
ok(strpos($soJs, 'mk-sales-row-focused') !== false, 'SalesOrder list thêm class sáng dòng');
ok(strpos($mkCss, 'mk-sales-row-focused') !== false, 'CSS SALES có style dòng sáng');
ok(strpos($qtCss, 'mk-sales-row-focused') !== false, 'CSS Quotes có style dòng sáng');

/* Không còn window.prompt / window.alert trong chuông (bỏ qua comment) */
$bellJsCode = preg_replace('#/\*.*?\*/#s', '', $bellJs);
$bellJsCode = preg_replace('#//[^\n]*#', '', $bellJsCode);
ok(stripos($bellJsCode, 'window.prompt(') === false, 'chuông không dùng window.prompt');
ok(stripos($bellJsCode, 'window.alert(') === false, 'chuông không dùng window.alert');
ok(stripos($bellJsCode, 'alert(') === false, 'chuông không dùng alert()');

/* Cache bust */
$hdr = file_get_contents('layouts/v7/modules/Vtiger/Header.tpl');
$jsr = file_get_contents('layouts/v7/modules/Vtiger/JSResources.tpl');
ok(
	strpos($hdr, '20261116_bellflex3') !== false
		|| strpos($hdr, '20261116_bellflex2') !== false
		|| strpos($hdr, '20261116_bellfocus1') !== false,
	'Header.tpl bump cache CSS'
);
ok(
	strpos($jsr, '20261116_bellflex3') !== false
		|| strpos($jsr, '20261116_bellflex2') !== false
		|| strpos($jsr, '20261116_bellfocus1') !== false,
	'JSResources.tpl bump cache JS'
);

/* =====================================================================
 * E. autoResolveForRecord — cơ chế đóng cảnh báo
 * ===================================================================== */
section('E. Auto-close cảnh báo theo hồ sơ');
$types = Vtiger_NoticeCenterService::autoClosableTypes();
ok(in_array('a1_goi_lai_r1', $types, true), 'a1_goi_lai_r1 được auto-close');
ok(in_array('f1_r01_r28', $types, true), 'f1_r01_r28 (CSKH idle) được auto-close');
ok(!in_array('g3_he_thong', $types, true), 'g3_he_thong KHÔNG auto-close');
ok(!in_array('b4_viec_duoc_giao', $types, true), 'b4_viec_duoc_giao KHÔNG auto-close');
ok(!in_array('g1_mention', $types, true), 'g1_mention KHÔNG auto-close');

/* Seed 3 notice: R1 (auto), hệ thống (không auto), CSKH (auto) */
$seedNotices = array(
	array('key' => 'mkbellr1_' . $recId, 'type' => 'a1_goi_lai_r1', 'module' => 'Leads', 'rid' => $recId, 'title' => $TEST_MARK . ' R1'),
	array('key' => 'mkbellsys_' . $recId, 'type' => 'g3_he_thong', 'module' => 'Leads', 'rid' => $recId, 'title' => $TEST_MARK . ' Hệ thống'),
	array('key' => 'mkbellcskh_' . $recId, 'type' => 'f1_r01_r28', 'module' => 'Leads', 'rid' => $recId, 'title' => $TEST_MARK . ' CSKH'),
);
$noticeIds = array();
foreach ($seedNotices as $s) {
	$db->pquery(
		"INSERT INTO vtiger_mk_notice (ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id, title, body, url, due_at, status, source_key, created_at)
		 VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),'open',?,NOW())",
		array($userId, 'lich_hen', $s['type'], 'a_lich_hen_kh', 2, $s['module'], $s['rid'], $s['title'], '', 'index.php?module=Leads&view=List', $s['key'])
	);
	$noticeIds[$s['key']] = (int) $db->getLastInsertID();
	$createdNoticeKeys[] = $s['key'];
}
ok(count($noticeIds) === 3, 'đã tạo 3 notice test', 'n=' . count($noticeIds));

/* Note rỗng → KHÔNG đóng (transition bắt buộc note) */
$res = Vtiger_NoticeCenterService::autoResolveForRecord('Leads', $recId, '', $userId);
ok((int)$res['closed'] === 0, 'note rỗng → không đóng cảnh báo nào', 'closed=' . $res['closed']);
$stillOpen = q($db, "SELECT COUNT(*) c FROM vtiger_mk_notice WHERE source_key = ? AND status = 'open'", array('mkbellr1_' . $recId));
ok((int)$stillOpen[0]['c'] === 1, 'notice R1 vẫn open khi note rỗng');

/* Có note → đóng nhóm auto-close, giữ nhóm hệ thống */
$res = Vtiger_NoticeCenterService::autoResolveForRecord('Leads', $recId, 'Tự động đóng — đã gọi lần 2', $userId);
ok((int)$res['closed'] === 2, 'đóng đúng 2 cảnh báo R1 + CSKH', 'closed=' . $res['closed'] . ' types=' . implode(',', $res['types']));
ok(in_array('a1_goi_lai_r1', $res['types'], true), 'có a1_goi_lai_r1 trong kết quả');
ok(in_array('f1_r01_r28', $res['types'], true), 'có f1_r01_r28 trong kết quả');
ok(!in_array('g3_he_thong', $res['types'], true), 'KHÔNG đóng g3_he_thong');

$after = q($db, "SELECT source_key, status, done_note, done_at FROM vtiger_mk_notice WHERE source_key IN (?,?,?)", array_values($noticeIds ? array_combine(array_keys($noticeIds), array_keys($noticeIds)) : array()));
$st = array();
foreach ($after as $r) { $st[$r['source_key']] = $r; }
ok(isset($st['mkbellr1_' . $recId]) && $st['mkbellr1_' . $recId]['status'] === 'done', 'notice R1 → done');
ok(isset($st['mkbellcskh_' . $recId]) && $st['mkbellcskh_' . $recId]['status'] === 'done', 'notice CSKH → done');
ok(isset($st['mkbellsys_' . $recId]) && $st['mkbellsys_' . $recId]['status'] === 'open', 'notice hệ thống vẫn open');
ok(isset($st['mkbellr1_' . $recId]) && strpos((string)$st['mkbellr1_' . $recId]['done_note'], 'Tự động đóng') !== false, 'lưu ghi chú xử lý');
ok(isset($st['mkbellr1_' . $recId]) && !empty($st['mkbellr1_' . $recId]['done_at']), 'ghi done_at');

/* Không đóng lại notice đã done (idempotent) */
$res2 = Vtiger_NoticeCenterService::autoResolveForRecord('Leads', $recId, 'lần 2', $userId);
ok((int)$res2['closed'] === 0, 'gọi lần 2 → không đóng lại notice đã done', 'closed=' . $res2['closed']);

/* Module khác → không đóng nhầm */
$res3 = Vtiger_NoticeCenterService::autoResolveForRecord('SalesOrder', $recId, 'x', $userId);
ok((int)$res3['closed'] === 0, 'module khác → không đóng', 'closed=' . $res3['closed']);

/* =====================================================================
 * F. Setting bật/tắt
 * ===================================================================== */
section('F. Setting tự động đóng');
ok(Vtiger_NoticeCenterService::autoResolveEnabled() === true, 'mặc định BẬT auto-close');
$saved = Vtiger_NoticeCenterService::numSetting('th_tu_dong_dong_canh_bao', 1);
Vtiger_NoticeCenterService::saveSettings(array('th_tu_dong_dong_canh_bao' => '0'));
ok(Vtiger_NoticeCenterService::autoResolveEnabled() === false, 'tắt được qua settings');
/* Khi tắt → không đóng */
$db->pquery(
	"INSERT INTO vtiger_mk_notice (ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id, title, body, url, due_at, status, source_key, created_at)
	 VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),'open',?,NOW())",
	array($userId, 'lich_hen', 'a1_goi_lai_r1', 'a_lich_hen_kh', 2, 'Leads', $recId, $TEST_MARK . ' R1 off', '', 'index.php?module=Leads&view=List', 'mkbelloff_' . $recId)
);
$createdNoticeKeys[] = 'mkbelloff_' . $recId;
$resOff = Vtiger_NoticeCenterService::autoResolveForRecord('Leads', $recId, 'nên không đóng', $userId);
ok((int)$resOff['closed'] === 0, 'khi TẮT setting → không đóng', 'closed=' . $resOff['closed']);
/* Bật lại */
Vtiger_NoticeCenterService::saveSettings(array('th_tu_dong_dong_canh_bao' => (string)($saved > 0 ? 1 : 0)));
ok(Vtiger_NoticeCenterService::autoResolveEnabled() === true, 'bật lại setting');

/* =====================================================================
 * G. Hook trong CareActivityService::log
 * ===================================================================== */
section('G. Ghi hành động → tự đóng cảnh báo');
$bellMsg = '[t:cskh] ' . $TEST_MARK . ' R1 · Offline · Hẹn gọi lại [[mk_r1:leadId=' . $recId . ';status=offline_hen_goi_lai;module=Leads;flow=offline]]';
$db->pquery(
	'INSERT INTO vtiger_notifications (userid, module, recordid, message, is_read, created_at) VALUES (?,?,?,?,0,NOW())',
	array($userId, 'Leads', $recId, $bellMsg)
);
$bellId = (int) $db->getLastInsertID();
$createdBellIds[] = $bellId;

$db->pquery(
	"INSERT INTO vtiger_mk_notice (ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id, title, body, url, due_at, status, source_key, created_at)
	 VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),'open',?,NOW())",
	array($userId, 'lich_hen', 'a1_goi_lai_r1', 'a_lich_hen_kh', 2, 'Leads', $recId, $TEST_MARK . ' R1 hook', '', 'index.php?module=Leads&view=List', 'mkbellhook_' . $recId)
);
$createdNoticeKeys[] = 'mkbellhook_' . $recId;

Vtiger_CareActivityService::log('Leads', $recId, 'R1', 'Hẹn gọi lại · lần 2', 'Khách hẹn gọi lại chiều mai', $userId);

$hookRow = q($db, "SELECT status, done_note FROM vtiger_mk_notice WHERE source_key = ? LIMIT 1", array('mkbellhook_' . $recId));
ok(!empty($hookRow) && $hookRow[0]['status'] === 'done', 'ghi hành động → cảnh báo tự đóng (done)');
ok(!empty($hookRow) && strpos((string)$hookRow[0]['done_note'], 'Hẹn gọi lại') !== false, 'ghi chú auto-close chứa hành động');
ok(!empty($hookRow) && strpos((string)$hookRow[0]['done_note'], 'Khách hẹn gọi lại chiều mai') !== false, 'ghi chú auto-close chứa note sale');

$bellRow = q($db, 'SELECT is_read FROM vtiger_notifications WHERE id = ?', array($bellId));
ok(!empty($bellRow) && (int)$bellRow[0]['is_read'] === 1, 'thông báo R1 trong chuông được đánh dấu đã đọc');

/* Care activity được ghi */
$care = q($db, 'SELECT COUNT(*) c FROM mk_care_activity WHERE module = ? AND record_id = ?', array('Leads', $recId));
ok((int)$care[0]['c'] >= 1, 'lịch sử chăm sóc có dòng mới', 'c=' . $care[0]['c']);

/* =====================================================================
 * H. Dọn dẹp
 * ===================================================================== */
section('H. Dọn dẹp');
if (!empty($createdNoticeKeys)) {
	$in = generateQuestionMarks($createdNoticeKeys);
	$db->pquery('DELETE FROM vtiger_mk_notice WHERE source_key IN (' . $in . ')', $createdNoticeKeys);
}
if (!empty($createdBellIds)) {
	$in2 = generateQuestionMarks($createdBellIds);
	$db->pquery('DELETE FROM vtiger_notifications WHERE id IN (' . $in2 . ')', $createdBellIds);
}
$db->pquery('DELETE FROM mk_care_activity WHERE module = ? AND record_id = ?', array('Leads', $recId));
$leftN = q($db, 'SELECT id FROM vtiger_mk_notice WHERE title LIKE ?', array('%' . $TEST_MARK . '%'));
ok(count($leftN) === 0, 'đã xoá hết notice test', 'n=' . count($leftN));
$leftB = q($db, 'SELECT id FROM vtiger_notifications WHERE message LIKE ?', array('%' . $TEST_MARK . '%'));
ok(count($leftB) === 0, 'đã xoá hết thông báo test', 'n=' . count($leftB));
$leftC = q($db, 'SELECT id FROM mk_care_activity WHERE module = ? AND record_id = ?', array('Leads', $recId));
ok(count($leftC) === 0, 'đã xoá hết lịch sử chăm sóc test');

echo "\n================================\n";
echo "  PASS: $pass   FAIL: $fail\n";
echo "================================\n";
exit($fail > 0 ? 1 : 0);
