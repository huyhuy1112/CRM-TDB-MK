<?php
/*+***********************************************************************************
 * E2E — Trung tâm Cảnh báo / Thông báo / Lịch hẹn / Việc cần xử lý (P1+P2).
 *
 *   php scripts/_test_notice_center_e2e.php
 *
 * Kiểm tra:
 *   1. Taxonomy: 4 tab / 7 nhóm / 24 loại — liên kết type→group→sub hợp lệ
 *   2. Schema 2 bảng + seed ngưỡng
 *   3. Settings: đọc / ghi / validate / khôi phục
 *   4. Severity theo ngưỡng (nhắc nhở / cảnh báo / khẩn cấp)
 *   5. Upsert idempotent (source_key unique) — không nhân bản
 *   6. Scanner nạp dữ liệu thật (thu tiền / kho hạn / tồn thấp / task)
 *   7. Lọc theo tab / nhóm / loại / mức / trạng thái / từ khóa
 *   8. Transition: open → ack → done → open
 *   9. Badge đếm theo tab + theo nhóm con
 *   10. Tổng hợp theo nhân viên
 *   11. Dọn dẹp: xoá dữ liệu test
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
require_once 'modules/Vtiger/models/NoticeCenterService.php';
require_once 'modules/Vtiger/models/NoticeCenterScanner.php';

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

$TEST_KEY = 'test:notice:' . date('YmdHis') . ':' . mt_rand(1000, 9999);
$createdIds = array();
$originalSettings = null;

/* =====================================================================
 * 1. TAXONOMY
 * ===================================================================== */
section('1. Taxonomy (5 tab / 7 nhóm / 26 loại)');
$tabs = Vtiger_NoticeCenterService::tabs();
$subs = Vtiger_NoticeCenterService::subGroups();
$types = Vtiger_NoticeCenterService::types();

ok(count($tabs) === 5, 'Có đúng 5 tab cấp 1', 'thực tế: ' . count($tabs));
ok(count($subs) === 7, 'Có đúng 7 nhóm con', 'thực tế: ' . count($subs));
ok(count($types) === 26, 'Có đúng 26 loại cụ thể', 'thực tế: ' . count($types));

$tabKeys = array_keys($tabs);
$subKeys = array_keys($subs);
$badLink = array();
foreach ($types as $key => $meta) {
	if (!in_array($meta['tab'], $tabKeys, true)) { $badLink[] = "$key → tab '{$meta['tab']}'"; }
	if (!in_array($meta['sub'], $subKeys, true)) { $badLink[] = "$key → nhóm '{$meta['sub']}'"; }
	if (!in_array((int) $meta['severity'], array(1, 2, 3), true)) { $badLink[] = "$key → severity"; }
}
ok(empty($badLink), 'Mọi loại liên kết đúng tab/nhóm/mức độ', implode('; ', $badLink));

// Mỗi tab phải có ít nhất 1 loại (trừ tab "Đã xử lý" — tab theo trạng thái)
$emptyTab = array();
foreach ($tabKeys as $t) {
	if (Vtiger_NoticeCenterService::isStatusTab($t)) { continue; }
	if (count(Vtiger_NoticeCenterService::typesForTab($t)) === 0) { $emptyTab[] = $t; }
}
ok(empty($emptyTab), 'Mỗi tab nhóm đều có ít nhất 1 loại', implode(',', $emptyTab));

// Mỗi nhóm con phải có ít nhất 1 loại
$emptySub = array();
foreach ($subKeys as $s) {
	if (count(Vtiger_NoticeCenterService::typesForSubGroup($s)) === 0) { $emptySub[] = $s; }
}
ok(empty($emptySub), 'Mỗi nhóm con đều có ít nhất 1 loại', implode(',', $emptySub));

// Tổng số loại theo tab = 26
$sum = 0;
foreach ($tabKeys as $t) { $sum += count(Vtiger_NoticeCenterService::typesForTab($t)); }
ok($sum === 26, 'Tổng loại theo 5 tab = 26', 'thực tế: ' . $sum);

// Tab "Đã xử lý" là tab theo trạng thái
ok(isset($tabs['da_xu_ly']), 'Có tab "Đã xử lý" (da_xu_ly)');
ok(Vtiger_NoticeCenterService::isStatusTab('da_xu_ly'), 'da_xu_ly được đánh dấu là tab theo trạng thái');
ok(!Vtiger_NoticeCenterService::isStatusTab('canh_bao'), 'canh_bao không phải tab theo trạng thái');
ok(count(Vtiger_NoticeCenterService::typesForTab('da_xu_ly')) === 0,
	'Tab Đã xử lý không gắn loại riêng (gom theo trạng thái)');

// Nhóm Kho phải tách riêng (theo yêu cầu khách)
ok(isset($subs['e_ton_kho']) && isset($subs['d_hang_han']),
	'Kho có 2 nhóm riêng: Hàng hạn + Tồn kho & vận hành');
$whTypes = Vtiger_NoticeCenterService::typesForSubGroup('e_ton_kho');
ok(count($whTypes) === 3, 'Nhóm "Tồn kho & vận hành" có 3 loại (tồn thấp / bán chậm / đối chiếu)', 'thực tế: ' . count($whTypes));
$expTypes = Vtiger_NoticeCenterService::typesForSubGroup('d_hang_han');
ok(count($expTypes) === 2, 'Nhóm "Hàng hạn" có 2 loại (sắp hết hạn / đã hết hạn)', 'thực tế: ' . count($expTypes));

/* =====================================================================
 * 2. SCHEMA
 * ===================================================================== */
section('2. Schema + seed ngưỡng');
Vtiger_NoticeCenterService::ensureSchema();
$tables = q($db, "SHOW TABLES LIKE 'vtiger_mk_notice%'");
$tableNames = array_map(function ($r) { return current($r); }, $tables);
ok(in_array('vtiger_mk_notice', $tableNames, true), 'Bảng vtiger_mk_notice đã tạo');
ok(in_array('vtiger_mk_notice_settings', $tableNames, true), 'Bảng vtiger_mk_notice_settings đã tạo');

$cols = array();
foreach (q($db, "SHOW COLUMNS FROM vtiger_mk_notice") as $r) { $cols[] = $r['field']; }
$needCols = array('ownerid', 'notice_group', 'notice_type', 'sub_group', 'severity', 'source_module',
	'source_id', 'title', 'body', 'url', 'due_at', 'status', 'snooze_until', 'ack_at', 'done_at',
	'source_key', 'created_at', 'done_note', 'punctuality');
$missing = array_values(array_diff($needCols, $cols));
ok(empty($missing), 'Đủ cột bắt buộc (gồm done_note/punctuality)', implode(',', $missing));

$settings = Vtiger_NoticeCenterService::getSettings();
$catalog = Vtiger_NoticeCenterService::settingCatalog();
ok(count($settings) === count($catalog), 'Seed đủ ' . count($catalog) . ' ngưỡng', 'thực tế: ' . count($settings));
ok(isset($settings['th_ton_thap']) && (float) $settings['th_ton_thap'] === 5.0, 'Ngưỡng mặc định tồn thấp = 5');
ok(isset($settings['th_hang_sap_het_han_ngay']) && (float) $settings['th_hang_sap_het_han_ngay'] === 90.0,
	'Ngưỡng mặc định hàng sắp hết hạn = 90 ngày');

/* =====================================================================
 * 3. SEVERITY THEO NGƯỠNG
 * ===================================================================== */
section('3. Mức độ theo ngưỡng');
$today = date('Y-m-d');
$future90 = date('Y-m-d', strtotime('+90 days'));
$future10 = date('Y-m-d', strtotime('+10 days'));
$future5 = date('Y-m-d', strtotime('+5 days'));
$past3 = date('Y-m-d', strtotime('-3 days'));

ok(Vtiger_NoticeCenterService::severityByDays($future90, 30, 10, $today) === 1,
	'Xa hạn (90 ngày) → Nhắc nhở');
$future20 = date('Y-m-d', strtotime('+20 days'));
ok(Vtiger_NoticeCenterService::severityByDays($future20, 30, 10, $today) === 2,
	'Trong ngưỡng cảnh báo (20 ngày) → Cảnh báo', 'thực tế: ' . Vtiger_NoticeCenterService::severityByDays($future20, 30, 10, $today));
ok(Vtiger_NoticeCenterService::severityByDays($future5, 30, 10, $today) === 3,
	'Trong ngưỡng khẩn cấp → Khẩn cấp');
ok(Vtiger_NoticeCenterService::severityByDays($past3, 30, 10, $today) === 3,
	'Quá hạn → Khẩn cấp');
ok(Vtiger_NoticeCenterService::severityForExpiry($past3, 90, 30, $today) === 3,
	'Hàng đã hết hạn → Khẩn cấp');
ok(Vtiger_NoticeCenterService::severityForExpiry($future90, 90, 30, $today) === 2,
	'Hàng sắp hết hạn (90 ngày) → Cảnh báo');

/* =====================================================================
 * 4. SETTINGS GHI / ĐỌC / VALIDATE
 * ===================================================================== */
section('4. Settings (admin chỉnh ngưỡng)');
$originalSettings = $settings;
$saved = Vtiger_NoticeCenterService::saveSettings(array('th_ton_thap' => '7'));
ok(abs((float) $saved['th_ton_thap'] - 7.0) < 0.0001, 'Lưu ngưỡng mới = 7', 'đọc lại: ' . $saved['th_ton_thap']);
$re = Vtiger_NoticeCenterService::getSettings();
ok(abs((float) $re['th_ton_thap'] - 7.0) < 0.0001, 'Ngưỡng lưu bền trong DB');
$threw = false;
try {
	Vtiger_NoticeCenterService::saveSettings(array('th_ton_thap' => 'abc'));
} catch (Exception $e) {
	$threw = true;
}
ok($threw, 'Ngưỡng không phải số → báo lỗi');
$threw2 = false;
try {
	Vtiger_NoticeCenterService::saveSettings(array('khong_ton_tai' => '5'));
} catch (Exception $e) {
	$threw2 = true;
}
ok(!$threw2, 'Key lạ bị bỏ qua (không ghi vào DB)');
$after = Vtiger_NoticeCenterService::getSettings();
ok(!isset($after['khong_ton_tai']), 'Key lạ không sinh trong settings');
// Khôi phục
Vtiger_NoticeCenterService::saveSettings(array('th_ton_thap' => (string) $originalSettings['th_ton_thap']));
$restored = Vtiger_NoticeCenterService::getSettings();
ok(abs((float) $restored['th_ton_thap'] - (float) $originalSettings['th_ton_thap']) < 0.0001,
	'Khôi phục ngưỡng gốc');

/* =====================================================================
 * 5. UPSERT + IDEMPOTENT
 * ===================================================================== */
section('5. Upsert + idempotent (source_key)');
$adminId = (int) $current_user->id;
$id1 = Vtiger_NoticeCenterService::upsert(array(
	'ownerid' => $adminId,
	'type' => 'c1_hen_thu_tien',
	'severity' => 2,
	'source_module' => 'SalesOrder',
	'source_id' => 999999,
	'title' => '[TEST] Hẹn thu tiền',
	'body' => 'Dữ liệu kiểm thử',
	'due_at' => $today,
	'source_key' => $TEST_KEY . ':c1',
));
ok($id1 > 0, 'Tạo notice thành công', 'id=' . $id1);
$createdIds[] = $id1;

$id2 = Vtiger_NoticeCenterService::upsert(array(
	'ownerid' => $adminId,
	'type' => 'c1_hen_thu_tien',
	'severity' => 3,
	'source_module' => 'SalesOrder',
	'source_id' => 999999,
	'title' => '[TEST] Hẹn thu tiền (cập nhật)',
	'body' => 'Dữ liệu kiểm thử',
	'due_at' => $today,
	'source_key' => $TEST_KEY . ':c1',
));
ok($id2 === $id1, 'Upsert lại cùng source_key → không tạo dòng mới', "id1=$id1 id2=$id2");
$dup = q($db, "SELECT COUNT(*) AS c FROM vtiger_mk_notice WHERE source_key = ?", array($TEST_KEY . ':c1'));
ok((int) $dup[0]['c'] === 1, 'DB chỉ có 1 dòng cho source_key', 'thực tế: ' . $dup[0]['c']);

$notice = Vtiger_NoticeCenterService::getNotice($id1);
ok($notice && (int) $notice['severity'] === 3, 'Cập nhật severity khi upsert lại', $notice ? 'sev=' . $notice['severity'] : 'null');
ok($notice && $notice['group'] === 'lich_hen', 'Notice được gán đúng tab (c1_hen_thu_tien → lich_hen)', $notice ? $notice['group'] : '');
ok($notice && $notice['sub_group'] === 'c_thu_tien', 'Notice được gán đúng nhóm con');
ok($notice && $notice['type_label'] === 'Hẹn thu tiền', 'Có nhãn loại tiếng Việt');
ok($notice && $notice['severity_label'] === 'Khẩn cấp', 'Có nhãn mức độ tiếng Việt');

// Loại không hợp lệ
$badId = Vtiger_NoticeCenterService::upsert(array(
	'ownerid' => $adminId, 'type' => 'khong_ton_tai', 'title' => 'x',
));
ok($badId === 0, 'Loại không hợp lệ → từ chối (id=0)');

// ownerid = 0
$badOwner = Vtiger_NoticeCenterService::upsert(array(
	'ownerid' => 0, 'type' => 'c1_hen_thu_tien', 'title' => 'x',
));
ok($badOwner === 0, 'ownerid = 0 → từ chối');

/* =====================================================================
 * 6. TRANSITION
 * ===================================================================== */
section('6. Vòng đời trạng thái');
ok(!Vtiger_NoticeCenterService::transition($id1, 'done'), 'done không ghi chú → từ chối');
ok(Vtiger_NoticeCenterService::transition($id1, 'done', array('note' => 'Đã gọi khách xác nhận')), 'open → done (+ ghi chú)');
$n = Vtiger_NoticeCenterService::getNotice($id1);
ok($n && $n['status'] === 'done', 'Trạng thái = done');
ok($n && !empty($n['done_at']), 'Ghi nhận done_at');
ok($n && $n['done_note'] === 'Đã gọi khách xác nhận', 'Lưu done_note');
ok($n && in_array($n['punctuality'], array('on_time', 'late', 'na'), true), 'Có punctuality');
ok(Vtiger_NoticeCenterService::computePunctuality(date('Y-m-d', strtotime('+2 days')), date('Y-m-d H:i:s')) === 'on_time',
	'Sớm hơn hạn → Đúng giờ');
ok(Vtiger_NoticeCenterService::computePunctuality(date('Y-m-d', strtotime('-2 days')), date('Y-m-d H:i:s')) === 'late',
	'Sau hạn → Trễ');
ok(Vtiger_NoticeCenterService::transition($id1, 'open'), 'done → open (mở lại)');
$n = Vtiger_NoticeCenterService::getNotice($id1);
ok($n && $n['status'] === 'open', 'Trạng thái = open sau khi mở lại');
ok($n && $n['done_note'] === '', 'Mở lại xoá done_note');
ok(!Vtiger_NoticeCenterService::transition($id1, 'khong_hop_le'), 'Trạng thái không hợp lệ → từ chối');
// Giữ open cho bước lọc

/* =====================================================================
 * 7. LỌC
 * ===================================================================== */
section('7. Lọc theo tab / nhóm / loại / mức / trạng thái / từ khoá');
$byTab = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'tab' => 'lich_hen'));
ok(count($byTab) >= 1, 'Lọc theo tab lich_hen trả về >= 1', 'thực tế: ' . count($byTab));
$byWrongTab = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'tab' => 'cong_viec', 'keyword' => '[TEST]'));
ok(count($byWrongTab) === 0, 'Lọc theo tab cong_viec không có dòng test');
$bySub = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'sub' => 'c_thu_tien'));
ok(count($bySub) >= 1, 'Lọc theo nhóm con c_thu_tien');
$byType = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'type' => 'c1_hen_thu_tien'));
ok(count($byType) >= 1, 'Lọc theo loại c1_hen_thu_tien');
$bySev = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'severity' => 3));
$allSev3 = true;
foreach ($bySev as $r) { if ((int) $r['severity'] !== 3) { $allSev3 = false; } }
ok($allSev3, 'Lọc theo mức độ chỉ trả về đúng mức');
$byKw = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'keyword' => 'Hẹn thu tiền'));
ok(count($byKw) >= 1, 'Lọc theo từ khoá tiếng Việt (không dấu-sensitive)');
$byStatus = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'status' => 'done'));
$allDone = true;
foreach ($byStatus as $r) { if ($r['status'] !== 'done') { $allDone = false; } }
ok($allDone, 'Lọc theo trạng thái done');

/* =====================================================================
 * 7a. TAB "ĐÃ XỬ LÝ"
 * ===================================================================== */
section('7a. Tab "Đã xử lý" (gom theo trạng thái)');
// Đưa 1 notice của nhóm "lich_hen" sang done
ok(Vtiger_NoticeCenterService::transition($id1, 'done', array('note' => 'Ghi chú kiểm thử tab Đã xử lý')), 'Chuyển sang done để test');
$doneRows = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'tab' => 'da_xu_ly', 'keyword' => '[TEST]'));
ok(count($doneRows) >= 1, 'Tab da_xu_ly trả về mục đã xử lý', 'thực tế: ' . count($doneRows));
$onlyDone = true;
foreach ($doneRows as $r) { if ($r['status'] !== 'done') { $onlyDone = false; } }
ok($onlyDone, 'Tab da_xu_ly chỉ chứa status = done');
ok($doneRows[0]['group'] !== 'da_xu_ly', 'Mục đã xử lý giữ nguyên nhóm gốc (không ghi đè notice_group)');
ok(!empty($doneRows[0]['done_note']), 'Mục trong tab Đã xử lý có ghi chú');
ok(in_array($doneRows[0]['punctuality'], array('on_time', 'late', 'na'), true), 'Mục trong tab Đã xử lý có trạng thái đúng giờ/trễ');
ok(!empty($doneRows[0]['done_display']), 'Mục trong tab Đã xử lý có thời điểm xử lý hiển thị');
// Nhóm con / loại vẫn lọc được tuỳ chọn trong tab Đã xử lý
$doneNoSub = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'tab' => 'da_xu_ly', 'sub' => 'c_thu_tien', 'keyword' => '[TEST]'));
ok(count($doneNoSub) >= 1, 'Tab Đã xử lý vẫn lọc được theo nhóm con', 'thực tế: ' . count($doneNoSub));
// Badge đếm
$countsDone = Vtiger_NoticeCenterService::countByTab($adminId);
ok(isset($countsDone['da_xu_ly']), 'Badge có key da_xu_ly');
ok($countsDone['da_xu_ly'] >= 1, 'Badge tab Đã xử lý >= 1', 'thực tế: ' . $countsDone['da_xu_ly']);
// Sắp xếp theo done_at DESC
$doneAll = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'tab' => 'da_xu_ly'));
$times = array();
foreach ($doneAll as $r) { $times[] = (string) $r['done_at']; }
$sortedDesc = $times;
rsort($sortedDesc);
ok($times === $sortedDesc, 'Tab Đã xử lý sắp xếp done_at DESC', 'thực tế: ' . implode(',', array_slice($times, 0, 5)));
// Taxonomy mọi role đều thấy tab Đã xử lý
foreach (array('sale', 'ketoan', 'kho', 'all') as $_bucket) {
	$_tax = Vtiger_NoticeCenterService::taxonomyForTypes(Vtiger_NoticeCenterService::allowedTypesForBucket($_bucket));
	ok(isset($_tax['tabs']['da_xu_ly']), "Taxonomy bucket {$_bucket} vẫn có tab Đã xử lý");
}
// Mở lại → mất khỏi tab Đã xử lý
ok(Vtiger_NoticeCenterService::transition($id1, 'open'), 'Mở lại mục test');
$doneAfter = Vtiger_NoticeCenterService::listNotices(array('ownerid' => $adminId, 'tab' => 'da_xu_ly', 'keyword' => '[TEST]'));
ok(count($doneAfter) === 0, 'Mở lại → mục biến khỏi tab Đã xử lý', 'thực tế: ' . count($doneAfter));

/* =====================================================================
 * 8. BADGE / TỔNG HỢP
 * ===================================================================== */
section('7b. Phân quyền theo role');
ok(Vtiger_NoticeCenterService::roleBucket('CEO', false) === 'all', 'CEO → all');
ok(Vtiger_NoticeCenterService::roleBucket('Ke toan', false) === 'ketoan', 'Ke toan → ketoan');
ok(Vtiger_NoticeCenterService::roleBucket('Sale', false) === 'sale', 'Sale → sale');
ok(Vtiger_NoticeCenterService::roleBucket('Kho', false) === 'kho', 'Kho → kho');
$ktTypes = Vtiger_NoticeCenterService::allowedTypesForBucket('ketoan');
ok(is_array($ktTypes) && in_array('c2_qua_han_thu_tien', $ktTypes, true) && !in_array('f1_r01_r28', $ktTypes, true),
	'Kế toán chỉ thấy thu tiền, không thấy CSKH');
$saleTax = Vtiger_NoticeCenterService::taxonomyForTypes(Vtiger_NoticeCenterService::allowedTypesForBucket('sale'));
ok(isset($saleTax['types']['a5_task_lead']) && !isset($saleTax['types']['e1_ton_thap']),
	'Taxonomy Sales có task lead, không có tồn kho');

section('8. Badge đếm & tổng hợp theo nhân viên');
$counts = Vtiger_NoticeCenterService::countByTab($adminId);
ok(isset($counts['lich_hen']) && $counts['lich_hen'] >= 1, 'Badge tab lich_hen >= 1');
ok(count($counts) === 5, 'Badge trả về đúng 5 tab');
$subCounts = Vtiger_NoticeCenterService::countBySubGroup($adminId);
ok(count($subCounts) === 7, 'Badge trả về đúng 7 nhóm con');
$summary = Vtiger_NoticeCenterService::summaryByOwner(array());
ok(is_array($summary), 'Tổng hợp theo nhân viên trả về mảng');
$meRow = null;
foreach ($summary as $r) { if ((int) $r['ownerid'] === $adminId) { $meRow = $r; } }
ok($meRow !== null, 'Tìm thấy dòng của user hiện tại trong bảng tổng hợp');
ok($meRow && !empty($meRow['owner_name']), 'Dòng tổng hợp có tên nhân viên');
ok($meRow && isset($meRow['tabs']) && count($meRow['tabs']) >= 1, 'Dòng tổng hợp có số theo từng tab');

/* =====================================================================
 * 9. SCANNER — nạp dữ liệu thật
 * ===================================================================== */
section('9. Scanner nạp dữ liệu thật');
$before = (int) $db->query_result($db->pquery("SELECT COUNT(*) AS c FROM vtiger_mk_notice", array()), 0, 'c');
$stats = Vtiger_NoticeCenterScanner::scan(array('ownerid' => 0, 'limit' => 200));
$scanned = 0;
foreach ($stats as $k => $v) { $scanned += (int) $v; }
$after = (int) $db->query_result($db->pquery("SELECT COUNT(*) AS c FROM vtiger_mk_notice", array()), 0, 'c');
ok($scanned > 0, 'Scanner quét được ít nhất 1 mục', 'thực tế: ' . $scanned);
ok($after >= $before, 'Số dòng trong DB không giảm sau khi quét', "trước=$before sau=$after");
ok(array_key_exists('c1_hen_thu_tien', $stats) || array_key_exists('c2_qua_han_thu_tien', $stats)
	|| array_key_exists('d1_sap_het_han', $stats) || array_key_exists('d2_da_het_han', $stats)
	|| array_key_exists('e1_ton_thap', $stats) || array_key_exists('a5_task_lead', $stats)
	|| array_key_exists('a4_lich_su_kien', $stats) || array_key_exists('b1_co_hoi_den_han', $stats),
	'Có ít nhất 1 trong các nguồn trọng yếu được nạp', implode(',', array_keys($stats)));

// P3: scanner phải cover nhiều nhóm hơn P2-min
$p3Keys = array('f1_r01_r28','a1_goi_lai_r1','a3_lich_hen_tag','b3_sla_qua_han','c4_hoa_don_bao_gia','e2_ban_cham','g1_mention','g2_assign','g3_he_thong','a6_next_action_hd','c3_hen_lai_tt','e3_doi_chieu');
$p3Hit = 0;
foreach ($p3Keys as $k) {
	if (array_key_exists($k, $stats) && (int) $stats[$k] > 0) {
		$p3Hit++;
	}
}
ok($p3Hit >= 2, 'P3 nạp được >= 2 nguồn mở rộng', 'hit=' . $p3Hit . ' keys=' . implode(',', array_keys($stats)));

// Scanner đã có hàm cho 2 loại còn thiếu
ok(is_callable(array('Vtiger_NoticeCenterScanner', 'scan')) , 'Scanner::scan callable');
$scannerRef = new ReflectionClass('Vtiger_NoticeCenterScanner');
ok($scannerRef->hasMethod('scanPaymentReschedule'), 'Có scanPaymentReschedule (c3)');
ok($scannerRef->hasMethod('scanStockReconcile'), 'Có scanStockReconcile (e3)');
ok(isset(Vtiger_NoticeCenterService::settingCatalog()['th_doi_chieu_ngay']), 'Có ngưỡng th_doi_chieu_ngay');

$distinctTypes = q($db, "SELECT COUNT(DISTINCT notice_type) AS c FROM vtiger_mk_notice");
ok((int) $distinctTypes[0]['c'] >= 6, 'DB có >= 6 loại notice khác nhau sau scan', 'thực tế: ' . $distinctTypes[0]['c']);

// Cron đăng ký
$cronRow = q($db, "SELECT COUNT(*) AS c FROM vtiger_cron_task WHERE name = 'NoticeCenterScan'");
ok((int) $cronRow[0]['c'] === 1, 'Cron NoticeCenterScan đã đăng ký');

// Chạy lần 2 → idempotent (không nhân bản)
$stats2 = Vtiger_NoticeCenterScanner::scan(array('ownerid' => 0, 'limit' => 200));
$after2 = (int) $db->query_result($db->pquery("SELECT COUNT(*) AS c FROM vtiger_mk_notice", array()), 0, 'c');
ok($after2 === $after, 'Quét lần 2 không nhân bản dòng', "sau1=$after sau2=$after2");

// Dữ liệu có thật: đơn quá hạn
$dueRows = q($db, "SELECT COUNT(*) AS c FROM vtiger_mk_notice WHERE notice_type = 'c1_hen_thu_tien' OR notice_type = 'c2_qua_han_thu_tien'");
ok((int) $dueRows[0]['c'] >= 1, 'Có notice thu tiền trong DB', 'thực tế: ' . $dueRows[0]['c']);

// Severity đúng quy tắc: quá hạn = khẩn cấp
$badSev = q($db, "SELECT id, due_at, severity FROM vtiger_mk_notice WHERE notice_type = 'c2_qua_han_thu_tien' AND severity <> 3");
ok(count($badSev) === 0, 'Mọi thu tiền quá hạn đều mức Khẩn cấp', 'sai: ' . count($badSev));

$badSev2 = q($db, "SELECT id FROM vtiger_mk_notice WHERE notice_type = 'd2_da_het_han' AND severity <> 3");
ok(count($badSev2) === 0, 'Mọi hàng đã hết hạn đều mức Khẩn cấp', 'sai: ' . count($badSev2));

/* =====================================================================
 * 10. DỌN DẸP
 * ===================================================================== */
section('10. Dọn dẹp dữ liệu test');
if (!empty($createdIds)) {
	$ph = implode(',', array_fill(0, count($createdIds), '?'));
	$db->pquery("DELETE FROM vtiger_mk_notice WHERE id IN ($ph)", $createdIds);
}
$db->pquery("DELETE FROM vtiger_mk_notice WHERE source_key LIKE ?", array($TEST_KEY . '%'));
$left = q($db, "SELECT COUNT(*) AS c FROM vtiger_mk_notice WHERE source_key LIKE ?", array($TEST_KEY . '%'));
ok((int) $left[0]['c'] === 0, 'Xoá hết dữ liệu test', 'còn lại: ' . $left[0]['c']);
// Khôi phục ngưỡng
if ($originalSettings) {
	Vtiger_NoticeCenterService::saveSettings(array('th_ton_thap' => (string) $originalSettings['th_ton_thap']));
}

echo "\n==========================================\n";
echo "  PASS: $pass   FAIL: $fail\n";
echo "==========================================\n";
if ($fail > 0) {
	exit(1);
}
exit(0);
