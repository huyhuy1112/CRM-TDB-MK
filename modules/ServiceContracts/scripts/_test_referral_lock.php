<?php
/**
 * Test E2E: Người giới thiệu — gán mã, đổi trong 7 ngày, khoá sau 7 ngày, lịch sử.
 *
 * Chạy: php modules/ServiceContracts/scripts/_test_referral_lock.php
 */
chdir(dirname(__DIR__, 3));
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
require_once 'modules/ServiceContracts/models/ModernService.php';

global $current_user;
$current_user = Users::getActiveAdminUser();
if (!$current_user || empty($current_user->id)) {
	fwrite(STDERR, "FATAL: không lấy được admin user\n");
	exit(2);
}
echo "Admin user id=" . $current_user->id . "\n";

$adb = PearDatabase::getInstance();
ServiceContracts_ModernService::installSchema($adb);

$pass = 0;
$fail = 0;
function ok($cond, $label, $extra = '') {
	global $pass, $fail;
	if ($cond) {
		$pass++;
		echo "  [PASS] $label\n";
	} else {
		$fail++;
		echo "  [FAIL] $label" . ($extra !== '' ? " :: $extra" : "") . "\n";
	}
}

echo "=== 0. Schema ===\n";
$cols = array();
$res = $adb->pquery("SHOW COLUMNS FROM bace_sc_profile");
for ($i = 0; $i < $adb->num_rows($res); $i++) {
	$r = $adb->query_result_rowdata($res, $i);
	// PearDatabase lowercases keys: field/type (không phải Field/Type).
	$name = isset($r['field']) ? $r['field'] : (isset($r['Field']) ? $r['Field'] : '');
	$type = isset($r['type']) ? $r['type'] : (isset($r['Type']) ? $r['Type'] : '');
	if ($name !== '') {
		$cols[$name] = $type;
	}
}
ok(isset($cols['referral_assigned_at']), 'Cột referral_assigned_at tồn tại');
ok(isset($cols['referral_updated_at']), 'Cột referral_updated_at tồn tại');
$res = $adb->pquery("SHOW TABLES LIKE 'bace_sc_referral_history'");
ok($res && $adb->num_rows($res) > 0, 'Bảng bace_sc_referral_history tồn tại');

echo "\n=== 1. Chuẩn bị dữ liệu ===\n";
$ids = array();
for ($k = 0; $k < 2; $k++) {
	$name = 'TEST REF LOCK ' . $k . ' ' . date('His');
	$phone = '9' . str_pad((string) (random_int(100000000, 999999999)), 9, '0');
	$rm = Vtiger_Record_Model::getCleanInstance('ServiceContracts');
	$rm->set('subject', $name);
	$rm->set('assigned_user_id', (int) $current_user->id);
	$rm->set('contract_status', 'In Progress');
	$rm->set('contract_type', 'Support');
	$rm->save();
	$id = (int) $rm->getId();
	ServiceContracts_ModernService::ensureProfileRow($id);
	$adb->pquery(
		'UPDATE bace_sc_profile SET phone = ?, modified_at = NOW() WHERE servicecontractsid = ?',
		array($phone, $id)
	);
	$ids[] = $id;
	echo "  Tạo khách #$id ($name / $phone)\n";
}
$idA = $ids[0];
$idB = $ids[1];

// Lấy 2 mã AFF từ đúng nguồn dropdown (listReferrerOptions), tránh mã legacy không còn hiện.
$affOpts = ServiceContracts_ModernService::listReferrerOptions($idA);
$affRows = array();
foreach ($affOpts as $opt) {
	$code = isset($opt['affiliate_code']) ? strtoupper(trim((string) $opt['affiliate_code'])) : '';
	if ($code === '') {
		continue;
	}
	$affRows[] = array(
		'affiliate_code' => $code,
		'full_name' => isset($opt['full_name']) ? $opt['full_name'] : '',
	);
	if (count($affRows) >= 2) {
		break;
	}
}
echo "  listReferrerOptions usable = " . count($affRows) . " / total " . count($affOpts) . "\n";

if (count($affRows) < 2) {
	echo "  Tạo mã AFF tạm trên 2 khách seed...\n";
	foreach ($ids as $idx => $id) {
		$phone = '8' . str_pad((string) random_int(100000000, 999999999), 9, '0');
		$adb->pquery(
			'UPDATE bace_sc_profile SET phone = ?, affiliate_tier_prefix = ?, affiliate_visible = 1 WHERE servicecontractsid = ?',
			array($phone, 'D', $id)
		);
		$gen = ServiceContracts_ModernService::generateAffiliateCode($id);
		$code = is_array($gen) && !empty($gen['affiliate_code'])
			? $gen['affiliate_code']
			: '';
		if ($code === '') {
			$res = $adb->pquery(
				'SELECT affiliate_code FROM bace_sc_profile WHERE servicecontractsid = ?',
				array($id)
			);
			$code = $adb->query_result($res, 0, 'affiliate_code');
		}
		$affRows[] = array(
			'affiliate_code' => $code,
			'full_name' => 'synthetic',
		);
		echo "    AFF seed #$id = $code\n";
	}
	// Tạo thêm 2 khách riêng để gán mã (không dùng chính người có AFF).
	$ids2 = array();
	for ($k = 0; $k < 2; $k++) {
		$name = 'TEST REF TARGET ' . $k . ' ' . date('His');
		$rm = Vtiger_Record_Model::getCleanInstance('ServiceContracts');
		$rm->set('subject', $name);
		$rm->set('assigned_user_id', (int) $current_user->id);
		$rm->set('contract_status', 'In Progress');
		$rm->set('contract_type', 'Support');
		$rm->save();
		$id = (int) $rm->getId();
		ServiceContracts_ModernService::ensureProfileRow($id);
		$ids2[] = $id;
		echo "  Tạo target #$id\n";
	}
	$idA = $ids2[0];
	$idB = $ids2[1];
	$ids = array_merge($ids, $ids2);
}

$codeA = strtoupper(trim((string) $affRows[0]['affiliate_code']));
$codeB = strtoupper(trim((string) $affRows[1]['affiliate_code']));
echo "  Mã A = $codeA | Mã B = $codeB\n";
ok($codeA !== '' && $codeB !== '' && $codeA !== $codeB, 'Có 2 mã AFF khác nhau để test');

echo "\n=== 2. Trạng thái khoá khi CHƯA có mã ===\n";
$lock = ServiceContracts_ModernService::referralLockState($idA);
ok($lock['has_code'] === false, 'Chưa có mã → has_code = false');
ok($lock['locked'] === false, 'Chưa có mã → không khoá');
ok($lock['editable'] === true, 'Chưa có mã → editable = true');
ok((int) $lock['days_left'] === 7, 'Chưa có mã → days_left = 7', json_encode($lock));

echo "\n=== 3. Gán mã lần đầu ===\n";
$adb->pquery(
	'UPDATE bace_sc_profile SET referral_code = NULL, referrer = NULL,
	 referral_assigned_at = NULL, referral_updated_at = NULL WHERE servicecontractsid = ?',
	array($idA)
);
ServiceContracts_ModernService::saveInlineFranchise($idA, array(
	'referrer' => 'Tên Gõ Tay Test',
	'referral_code' => $codeA,
), (int) $current_user->id);
$res = $adb->pquery(
	'SELECT referral_code, referrer, referral_assigned_at, referral_updated_at, data_source
	 FROM bace_sc_profile WHERE servicecontractsid = ?',
	array($idA)
);
$row = $adb->query_result_rowdata($res, 0);
echo "  -> " . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
ok(strtoupper((string) $row['referral_code']) === $codeA, 'referral_code được lưu');
ok(trim((string) $row['referrer']) !== '', 'referrer được resolve từ mã AFF', (string) $row['referrer']);
ok(!empty($row['referral_assigned_at']), 'referral_assigned_at được set');
ok(!empty($row['referral_updated_at']), 'referral_updated_at được set');

$assignedAt = (string) $row['referral_assigned_at'];
$lock = ServiceContracts_ModernService::referralLockState($idA);
ok($lock['has_code'] === true, 'Sau khi gán → has_code = true');
ok($lock['locked'] === false, 'Sau khi gán → chưa khoá');
ok((int) $lock['days_left'] === 7, 'Sau khi gán → days_left = 7', json_encode($lock));
ok($lock['assigned_at'] === $assignedAt, 'assigned_at khớp DB');

$hist = ServiceContracts_ModernService::listReferralHistory($idA);
ok(count($hist) === 1, 'Gán đầu tiên ghi 1 dòng lịch sử', 'count=' . count($hist));
if ($hist) {
	ok($hist[0]['new_code'] === $codeA, 'Lịch sử: new_code = mã mới');
	ok($hist[0]['old_code'] === '', 'Lịch sử: old_code rỗng (gán đầu)');
}

echo "\n=== 4. Đổi mã TRONG 7 ngày (được phép) ===\n";
$res = $adb->pquery(
	'SELECT referral_code, referrer FROM bace_sc_profile WHERE servicecontractsid = ?',
	array($idA)
);
$before = $adb->query_result_rowdata($res, 0);
$oldCode = (string) $before['referral_code'];
$oldName = (string) $before['referrer'];

ServiceContracts_ModernService::saveInlineFranchise($idA, array(
	'referral_code' => $codeB,
), (int) $current_user->id);
$res = $adb->pquery(
	'SELECT referral_code, referrer, referral_assigned_at, referral_updated_at
	 FROM bace_sc_profile WHERE servicecontractsid = ?',
	array($idA)
);
$row = $adb->query_result_rowdata($res, 0);
echo "  -> " . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
ok(strtoupper((string) $row['referral_code']) === $codeB, 'Đổi mã trong hạn → mã mới được lưu');
ok((string) $row['referrer'] !== $oldName, 'Đổi mã → tên người giới thiệu được cập nhật');
ok((string) $row['referral_assigned_at'] === $assignedAt, 'referral_assigned_at KHÔNG bị reset khi đổi mã');
ok(!empty($row['referral_updated_at']), 'referral_updated_at được cập nhật');

$hist = ServiceContracts_ModernService::listReferralHistory($idA);
ok(count($hist) === 2, 'Đổi mã ghi thêm 1 dòng lịch sử (tổng 2)', 'count=' . count($hist));
if (count($hist) >= 2) {
	ok($hist[0]['old_code'] === $oldCode, 'Lịch sử mới nhất: old_code = mã cũ');
	ok($hist[0]['new_code'] === $codeB, 'Lịch sử mới nhất: new_code = mã mới');
}

echo "\n=== 5. Gõ tay KHÔNG có mã + mã sai vẫn giữ tên ===\n";
$adb->pquery(
	'UPDATE bace_sc_profile SET referral_code = NULL, referrer = NULL,
	 referral_assigned_at = NULL, referral_updated_at = NULL WHERE servicecontractsid = ?',
	array($idB)
);
ServiceContracts_ModernService::saveInlineFranchise($idB, array(
	'referrer' => 'Người Giới Thiệu Gõ Tay XYZ',
), (int) $current_user->id);
$res = $adb->pquery(
	'SELECT referral_code, referrer, data_source FROM bace_sc_profile WHERE servicecontractsid = ?',
	array($idB)
);
$row = $adb->query_result_rowdata($res, 0);
ok(($row['referral_code'] === null || $row['referral_code'] === ''), 'Gõ tay → không tự sinh referral_code');
ok((string) $row['referrer'] === 'Người Giới Thiệu Gõ Tay XYZ', 'Gõ tay → lưu đúng tên');

// Mã sai + tên gõ tay → vẫn lưu tên, không lưu mã giả
ServiceContracts_ModernService::saveInlineFranchise($idB, array(
	'referrer' => 'Tên Khi Mã Sai',
	'referral_code' => 'ZZZ-INVALID-999',
), (int) $current_user->id);
$res = $adb->pquery(
	'SELECT referral_code, referrer FROM bace_sc_profile WHERE servicecontractsid = ?',
	array($idB)
);
$row = $adb->query_result_rowdata($res, 0);
ok(($row['referral_code'] === null || $row['referral_code'] === ''), 'Mã sai → không lưu mã giả');
ok((string) $row['referrer'] === 'Tên Khi Mã Sai', 'Mã sai + tên gõ tay → vẫn lưu tên');

echo "\n=== 6. KHOÁ sau 7 ngày ===\n";
$oldTs = date('Y-m-d H:i:s', time() - (8 * 86400));
$adb->pquery(
	'UPDATE bace_sc_profile SET referral_assigned_at = ?, referral_code = ?, referrer = ?
	 WHERE servicecontractsid = ?',
	array($oldTs, $codeA, 'Tên Cũ', $idA)
);
$lock = ServiceContracts_ModernService::referralLockState($idA);
echo "  -> " . json_encode($lock) . "\n";
ok($lock['locked'] === true, 'Quá 7 ngày → locked = true');
ok($lock['editable'] === false, 'Quá 7 ngày → editable = false');
ok((int) $lock['days_left'] === 0, 'Quá 7 ngày → days_left = 0');

$err = '';
try {
	ServiceContracts_ModernService::saveInlineFranchise($idA, array('referral_code' => $codeB), (int) $current_user->id);
} catch (Exception $ex) {
	$err = $ex->getMessage();
}
ok($err !== '', 'saveInlineFranchise BỊ TỪ CHỐI khi đã khoá', 'err=' . $err);
$res = $adb->pquery(
	'SELECT referral_code FROM bace_sc_profile WHERE servicecontractsid = ?',
	array($idA)
);
$row = $adb->query_result_rowdata($res, 0);
ok(strtoupper((string) $row['referral_code']) === $codeA, 'Mã cũ vẫn giữ sau khi bị từ chối');

// saveFranchise đổi mã → từ chối
$err2 = '';
try {
	$resPhone = $adb->pquery(
		'SELECT phone FROM bace_sc_profile WHERE servicecontractsid = ?',
		array($idA)
	);
	$phoneA = (string) $adb->query_result($resPhone, 0, 'phone');
	if ($phoneA === '') {
		$phoneA = '0912345678';
	}
	ServiceContracts_ModernService::saveFranchise(array(
		'id' => $idA,
		'full_name' => 'TEST REF LOCK 0',
		'phone' => $phoneA,
		'referral_code' => $codeB,
	), (int) $current_user->id);
} catch (Exception $ex) {
	$err2 = $ex->getMessage();
}
ok($err2 !== '', 'saveFranchise đổi mã BỊ TỪ CHỐI khi đã khoá', 'err=' . $err2);

// saveFranchise gửi mã RỖNG khi đã khoá → phải GIỮ mã cũ (không clear)
$resPhone = $adb->pquery(
	'SELECT phone FROM bace_sc_profile WHERE servicecontractsid = ?',
	array($idA)
);
$phoneA = (string) $adb->query_result($resPhone, 0, 'phone');
if ($phoneA === '') {
	$phoneA = '0912345678';
}
ServiceContracts_ModernService::saveFranchise(array(
	'id' => $idA,
	'full_name' => 'TEST REF LOCK 0',
	'phone' => $phoneA,
	'referral_code' => '',
	'referrer' => '',
), (int) $current_user->id);
$res = $adb->pquery(
	'SELECT referral_code, referrer FROM bace_sc_profile WHERE servicecontractsid = ?',
	array($idA)
);
$row = $adb->query_result_rowdata($res, 0);
ok(strtoupper((string) $row['referral_code']) === $codeA, 'saveFranchise gửi rỗng khi khoá → vẫn giữ mã cũ');
ok((string) $row['referrer'] === 'Tên Cũ', 'saveFranchise gửi rỗng khi khoá → vẫn giữ tên cũ');

echo "\n=== 7. Đúng mốc 7 ngày ===\n";
$exactTs = date('Y-m-d H:i:s', time() - (7 * 86400) + 60);
$adb->pquery(
	'UPDATE bace_sc_profile SET referral_assigned_at = ? WHERE servicecontractsid = ?',
	array($exactTs, $idA)
);
$lock = ServiceContracts_ModernService::referralLockState($idA);
ok($lock['locked'] === false, 'Còn 1 phút trong hạn → chưa khoá', json_encode($lock));
ok((int) $lock['days_left'] >= 1, 'days_left >= 1 khi còn trong hạn', 'days_left=' . $lock['days_left']);

echo "\n=== 8. Batch + search + list/get ===\n";
$states = ServiceContracts_ModernService::referralLockStates(array($idA, $idB, 999999));
ok(count($states) === 3, 'Batch trả về đúng số phần tử');
ok(isset($states[$idA]) && isset($states[$idB]) && isset($states[999999]), 'Batch có key theo id');
ok($states[999999]['locked'] === false, 'ID không tồn tại → mặc định không khoá');

$opts = ServiceContracts_ModernService::searchReferrerOptions($codeA);
$found = false;
foreach ($opts as $o) {
	if (isset($o['affiliate_code']) && strtoupper($o['affiliate_code']) === $codeA) {
		$found = true;
		break;
	}
}
ok($found, 'searchReferrerOptions tìm thấy mã ' . $codeA);
$opts2 = ServiceContracts_ModernService::searchReferrerOptions('zzzzzz-khong-co');
ok(count($opts2) === 0, 'searchReferrerOptions từ khoá không tồn tại → rỗng');

$list = ServiceContracts_ModernService::listContracts((int) $current_user->id);
$hasLock = false;
foreach ((array) $list as $row) {
	if (isset($row['referral_lock']) && is_array($row['referral_lock'])) {
		$hasLock = true;
		break;
	}
}
ok($hasLock, 'listContracts trả kèm referral_lock');

$fr = ServiceContracts_ModernService::getFranchise($idA);
ok(isset($fr['referral_lock']) && is_array($fr['referral_lock']), 'getFranchise trả referral_lock');

echo "\n=== 9. Dọn dẹp ===\n";
foreach ($ids as $id) {
	$adb->pquery('DELETE FROM bace_sc_referral_history WHERE servicecontractsid = ?', array($id));
	$adb->pquery('DELETE FROM bace_sc_profile WHERE servicecontractsid = ?', array($id));
	$adb->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($id));
	$adb->pquery('DELETE FROM vtiger_servicecontracts WHERE servicecontractsid = ?', array($id));
}
echo "  Đã xoá dữ liệu test\n";

echo "\n========================================\n";
echo "  PASS: $pass | FAIL: $fail\n";
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
