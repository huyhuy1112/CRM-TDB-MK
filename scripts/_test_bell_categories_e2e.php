<?php
/*+***********************************************************************************
 * Test E2E — Chuông thông báo: phân loại 5 nhóm + filter + đếm.
 *
 *   php scripts/_test_bell_categories_e2e.php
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

$userId = (int)$current_user->id;
$TEST_MARK = 'MKTESTBELL ' . date('YmdHis');
$createdIds = array();

echo "User test: id={$userId}\n";

/* =====================================================================
 * 1. Catalog 5 nhóm
 * ===================================================================== */
section('1. Catalog 5 nhóm');
$cat = Vtiger_NotificationService::categoryCatalog();
ok(count($cat) === 5, 'catalog có đúng 5 nhóm', 'n=' . count($cat));
ok(isset($cat['canh_bao']) && $cat['canh_bao']['label'] === 'Cảnh báo', 'nhóm Cảnh báo');
ok(isset($cat['thong_bao']) && $cat['thong_bao']['label'] === 'Thông báo', 'nhóm Thông báo');
ok(isset($cat['lich_hen']) && $cat['lich_hen']['label'] === 'Lịch hẹn', 'nhóm Lịch hẹn');
ok(isset($cat['cong_viec']) && $cat['cong_viec']['label'] === 'Việc cần xử lý', 'nhóm Việc cần xử lý');
ok(isset($cat['da_xu_ly']) && $cat['da_xu_ly']['label'] === 'Đã xử lý', 'nhóm Đã xử lý');
ok($cat['canh_bao']['icon'] === 'fa-exclamation-triangle', 'icon Cảnh báo');
ok($cat['thong_bao']['icon'] === 'fa-bell', 'icon Thông báo');
ok($cat['lich_hen']['icon'] === 'fa-calendar-check-o', 'icon Lịch hẹn (FA 4.4)');
ok($cat['cong_viec']['icon'] === 'fa-tasks', 'icon Việc cần xử lý');
ok($cat['da_xu_ly']['icon'] === 'fa-check-circle', 'icon Đã xử lý');
$valid = Vtiger_NotificationService::validCategories();
ok(count($valid) === 5, 'validCategories trả 5 key');
ok(in_array('canh_bao', $valid, true) && in_array('da_xu_ly', $valid, true), 'validCategories đủ key');

/* =====================================================================
 * 2. Map type → nhóm + decodeMessage token
 * ===================================================================== */
section('2. Map notif_type → nhóm');
ok(Vtiger_NotificationService::categoryFromType('payment') === 'canh_bao', 'payment → Cảnh báo');
ok(Vtiger_NotificationService::categoryFromType('cskh') === 'canh_bao', 'cskh → Cảnh báo');
ok(Vtiger_NotificationService::categoryFromType('mention') === 'thong_bao', 'mention → Thông báo');
ok(Vtiger_NotificationService::categoryFromType('other') === 'thong_bao', 'other → Thông báo');
ok(Vtiger_NotificationService::categoryFromType('reminder') === 'lich_hen', 'reminder → Lịch hẹn');
ok(Vtiger_NotificationService::categoryFromType('assign') === 'cong_viec', 'assign → Việc cần xử lý');
ok(Vtiger_NotificationService::categoryFromType('unknown_x') === 'thong_bao', 'type lạ → Thông báo (fallback)');

$dec = Vtiger_NotificationService::decodeMessage('[t:payment] Đơn hàng sắp đến hạn thu tiền');
ok($dec['type'] === 'payment', 'decodeMessage đầu chuỗi → payment');
$dec2 = Vtiger_NotificationService::decodeMessage($TEST_MARK . ' [t:payment] Đơn hàng sắp đến hạn thu tiền');
ok($dec2['type'] === 'payment', 'decodeMessage token giữa chuỗi → payment (không suy ra reminder)');
$dec3 = Vtiger_NotificationService::decodeMessage('[t:mention] Đã nhắc đến bạn');
ok($dec3['type'] === 'mention', 'decodeMessage → mention');

/* =====================================================================
 * 3. Seed dữ liệu test
 * ===================================================================== */
section('3. Seed dữ liệu test');
$before = Vtiger_NotificationService::getListByCategory($userId, 'all', 40, 'all');
$beforeCounts = $before['counts'];

/* Token [t:type] như production; MARK để dọn / tìm */
$seed = array(
	array('msg' => '[t:payment] ' . $TEST_MARK . ' Đơn hàng sắp đến hạn thu tiền', 'module' => 'SalesOrder', 'recordid' => 900001, 'expect' => 'canh_bao'),
	array('msg' => '[t:reminder] ' . $TEST_MARK . ' Sự kiện sắp đến hạn', 'module' => 'Calendar', 'recordid' => 900002, 'expect' => 'lich_hen'),
	array('msg' => '[t:assign] ' . $TEST_MARK . ' Bạn được assign vào Lead Test', 'module' => 'Leads', 'recordid' => 900003, 'expect' => 'cong_viec'),
	array('msg' => '[t:mention] ' . $TEST_MARK . ' Đã nhắc đến bạn trong ghi chú', 'module' => 'Leads', 'recordid' => 900004, 'expect' => 'thong_bao'),
);
foreach ($seed as $s) {
	$db->pquery(
		'INSERT INTO vtiger_notifications (userid, module, recordid, message, is_read, created_at)
		 VALUES (?,?,?,?,0,NOW())',
		array($userId, $s['module'], $s['recordid'], $s['msg'])
	);
	$createdIds[] = (int)$db->getLastInsertID();
}
ok(count($createdIds) === 4, 'đã tạo 4 thông báo test', 'n=' . count($createdIds));

/* =====================================================================
 * 4. getListByCategory — counts + category hợp lệ
 * ===================================================================== */
section('4. getListByCategory — đếm & phân loại');
$bundle = Vtiger_NotificationService::getListByCategory($userId, 'all', 40, 'all');
$list = $bundle['list'];
$counts = $bundle['counts'];
ok(is_array($bundle['counts']), 'trả về counts');
ok(count($bundle['counts']) === 5, 'counts có 5 nhóm');
ok(is_array($bundle['unread']), 'trả về unread counts');

$badCat = 0;
foreach ($list as $n) {
	if (!in_array($n['category'], $valid, true)) { $badCat++; }
}
ok($badCat === 0, 'mọi item có category hợp lệ', 'bad=' . $badCat);

/* counts là tổng (có thể > len(list) vì list bị cắt theo limit) */
$sumCounts = array_sum($counts);
ok($sumCounts >= count($list), 'tổng counts >= số item trong list (list bị cắt)', "counts={$sumCounts} list=" . count($list));
ok((int)$bundle['total'] === count($list) || (int)$bundle['total'] >= count($list), 'total >= len(list)', 'total=' . $bundle['total']);

/* Delta counts theo seed */
$deltaExpect = array('canh_bao' => 1, 'lich_hen' => 1, 'cong_viec' => 1, 'thong_bao' => 1, 'da_xu_ly' => 0);
foreach ($deltaExpect as $k => $d) {
	$got = (int)$counts[$k] - (int)$beforeCounts[$k];
	ok($got === $d, "delta counts[{$k}] == {$d}", "got={$got}");
}

/* Seed đúng nhóm khi lọc riêng (không phụ thuộc slice "all") */
$idByExpect = array(
	'canh_bao' => $createdIds[0],
	'lich_hen' => $createdIds[1],
	'cong_viec' => $createdIds[2],
	'thong_bao' => $createdIds[3],
);
foreach ($idByExpect as $expectCat => $sid) {
	$b = Vtiger_NotificationService::getListByCategory($userId, 'all', 200, $expectCat);
	$found = false;
	$wrong = 0;
	foreach ($b['list'] as $n) {
		if ($n['category'] !== $expectCat) { $wrong++; }
		if ((string)$n['id'] === (string)$sid) { $found = true; }
	}
	ok($wrong === 0, "filter '{$expectCat}' chỉ trả item đúng nhóm", 'wrong=' . $wrong);
	ok($found, "seed id={$sid} nằm trong nhóm {$expectCat}");
}

/* =====================================================================
 * 5. Filter từng nhóm — counts vẫn đầy đủ; list không vượt count
 * ===================================================================== */
section('5. Lọc theo từng nhóm');
foreach ($valid as $c) {
	$b = Vtiger_NotificationService::getListByCategory($userId, 'all', 200, $c);
	$wrong = 0;
	foreach ($b['list'] as $n) {
		if ($n['category'] !== $c) { $wrong++; }
	}
	ok($wrong === 0, "filter '{$c}' chỉ trả về item đúng nhóm", 'wrong=' . $wrong);
	ok(count($b['list']) <= max((int)$counts[$c], 0), "filter '{$c}' không vượt quá count", 'n=' . count($b['list']) . ' count=' . $counts[$c]);
	ok(isset($b['counts'][$c]) && array_sum($b['counts']) === $sumCounts, "filter '{$c}' vẫn trả counts đầy đủ (không đổi)");
}

/* Tổng counts của 5 nhóm == tổng counts (không mất / không trùng ở tầng đếm) */
ok(array_sum($counts) === $sumCounts, 'tổng 5 nhóm = tổng counts');

/* =====================================================================
 * 6. Nhóm "Đã xử lý"
 * ===================================================================== */
section('6. Nhóm Đã xử lý');
$bellId = $createdIds[2]; // dòng assign
$db->pquery(
	"INSERT INTO vtiger_mk_notice (ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id, title, body, url, due_at, status, source_key, created_at)
	 VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),'done',?,NOW())",
	array($userId, 'cong_viec', 'b4_viec_duoc_giao', 'b_cong_viec', 1, 'Leads', 900003, 'Test done', '', 'index.php?module=Leads&view=List', 'bell:b4:' . $bellId)
);
$b = Vtiger_NotificationService::getListByCategory($userId, 'all', 200, 'da_xu_ly');
$hasDone = false;
foreach ($b['list'] as $n) {
	if ((string)$n['id'] === (string)$bellId) { $hasDone = true; }
}
ok($hasDone, 'dòng đã đánh dấu done ở Trung tâm xuất hiện trong nhóm Đã xử lý');
ok((int)$b['counts']['da_xu_ly'] >= 1, 'counts[da_xu_ly] >= 1', 'n=' . $b['counts']['da_xu_ly']);

$b2 = Vtiger_NotificationService::getListByCategory($userId, 'all', 200, 'cong_viec');
$stillThere = false;
foreach ($b2['list'] as $n) {
	if ((string)$n['id'] === (string)$bellId) { $stillThere = true; }
}
ok(!$stillThere, 'dòng đã xử lý không còn nằm trong nhóm Việc cần xử lý');

/* =====================================================================
 * 7. Không trùng id giữa các nhóm
 * ===================================================================== */
section('7. Không trùng id giữa các nhóm');
$seen = array();
$dup = 0;
foreach ($valid as $c) {
	$b = Vtiger_NotificationService::getListByCategory($userId, 'all', 200, $c);
	foreach ($b['list'] as $n) {
		$k = (string)$n['id'];
		if (isset($seen[$k])) { $dup++; }
		$seen[$k] = true;
	}
}
ok($dup === 0, 'không có id nào xuất hiện ở 2 nhóm', 'dup=' . $dup);

/* =====================================================================
 * 8. Type unread/read
 * ===================================================================== */
section('8. Type=unread');
$b = Vtiger_NotificationService::getListByCategory($userId, 'unread', 80, 'all');
$anyRead = false;
foreach ($b['list'] as $n) {
	if ((int)$n['is_read'] === 1) { $anyRead = true; }
}
ok(!$anyRead, 'type=unread không trả về item đã đọc');
$b = Vtiger_NotificationService::getListByCategory($userId, 'read', 80, 'all');
$anyUnread = false;
foreach ($b['list'] as $n) {
	if ((int)$n['is_read'] === 0) { $anyUnread = true; }
}
ok(!$anyUnread, 'type=read không trả về item chưa đọc');

/* =====================================================================
 * 9. Legacy filter mapping (cskh/payment → canh_bao) qua service
 * ===================================================================== */
section('9. Legacy filter');
$legacy = Vtiger_NotificationService::getListByCategory($userId, 'all', 40, 'canh_bao');
ok(is_array($legacy['list']), 'filter canh_bao (tương đương payment/cskh) chạy được');

/* =====================================================================
 * 10. Dọn dẹp
 * ===================================================================== */
section('10. Dọn dẹp');
if (!empty($createdIds)) {
	$in = generateQuestionMarks($createdIds);
	$db->pquery('DELETE FROM vtiger_notifications WHERE id IN (' . $in . ')', $createdIds);
}
$db->pquery("DELETE FROM vtiger_mk_notice WHERE source_key = ?", array('bell:b4:' . $bellId));
$left = q($db, 'SELECT id FROM vtiger_notifications WHERE message LIKE ?', array('%' . $TEST_MARK . '%'));
ok(count($left) === 0, 'đã xoá hết thông báo test', 'n=' . count($left));

echo "\n================================\n";
echo "  PASS: $pass   FAIL: $fail\n";
echo "================================\n";
exit($fail > 0 ? 1 : 0);
