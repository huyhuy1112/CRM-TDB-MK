<?php
/*+***********************************************************************************
 * Kiểm tra logic đồng bộ nhãn CRM → Zalo OA (không gọi API ghi).
 *
 * Chạy từ thư mục gốc vtiger:
 *   php -f modules/Vtiger/scripts/TestZaloOaTagSync.php
 *
 * Chế độ:
 *   --tags-only   : chỉ chạy unit test normalize/alias (không cần DB mạng)
 *   --live        : đọc danh sách nhãn thật trên OA qua API
 *   --dry-run=ID  : mô phỏng đồng bộ cho Lead ID (không gọi API ghi)
 *************************************************************************************/

chdir(dirname(__DIR__, 3));

$args = array_slice($argv, 1);
$tagsOnly = in_array('--tags-only', $args, true);
$live = in_array('--live', $args, true);
$dryRun = null;
foreach ($args as $arg) {
	if (strpos($arg, '--dry-run=') === 0) {
		$dryRun = (int) substr($arg, strlen('--dry-run='));
	}
}

require_once 'config.inc.php';
require_once 'include/utils/utils.php';
require_once 'include/database/PearDatabase.php';
require_once 'modules/Vtiger/helpers/NkApi/ZaloOaTagSyncHelper.php';

$failed = 0;
$passed = 0;

function check($label, $actual, $expected) {
	global $failed, $passed;
	$ok = ($actual === $expected);
	if ($ok) {
		$passed++;
		echo "  OK   {$label}" . ($actual === '' ? ' (rỗng)' : " → {$actual}") . "\n";
	} else {
		$failed++;
		echo "  FAIL {$label}: nhận '" . var_export($actual, true) . "', cần '" . var_export($expected, true) . "'\n";
	}
}

echo "== 1. Chuẩn hoá key ==\n";
$normalizeCases = array(
	'da_990k' => 'da_990k',
	'Đã 990k' => 'da_990k',
	'990k' => '990k',
	'Chưa 990k' => 'chua_990k',
	'990k — Mới đăng ký' => '990k_moi_dang_ky',
	'gd14_moi_dang_ky' => 'gd14_moi_dang_ky',
	'  ĐÃ 990K  ' => 'da_990k',
);
foreach ($normalizeCases as $input => $expected) {
	check("normalizeKey('{$input}')", NkApi_ZaloOaTagSyncHelper::normalizeKey($input), $expected);
}

if ($tagsOnly) {
	echo "\nTổng: {$passed} pass, {$failed} fail\n";
	exit($failed > 0 ? 1 : 0);
}

/* ------------------------------------------------------------------ */

echo "\n== 2. Cấu hình đồng bộ ==\n";
$cfg = NkApi_ZaloOaTagSyncHelper::getConfig();
echo '  modules: ' . implode(',', $cfg['modules']) . "\n";
echo '  whitelist: ' . implode(',', $cfg['whitelist']) . "\n";
echo '  exclusive_groups: ' . $cfg['exclusive_groups'] . "\n";
echo '  alias: ' . $cfg['alias'] . "\n";

echo "\n== 3. Danh sách nhãn thật trên OA ==\n";
$oaIndex = NkApi_ZaloOaTagSyncHelper::getOaTagIndex(0);
if (empty($oaIndex)) {
	echo "  (không đọc được danh sách nhãn OA — kiểm tra token/permission)\n";
} else {
	foreach ($oaIndex as $key => $name) {
		echo "  {$key}  →  '{$name}'\n";
	}
}

echo "\n== 4. Ánh xạ tag CRM → tên nhãn OA ==\n";
$probe = array('da_990k', 'chua_990k', '990k', 'gd14_moi_dang_ky', 'gd14_chua_xep_buoi',
	'gd14_da_xac_nhan_lich', 'gd14_khong_tham_gia', 'gd14_da_tham_gia');
foreach ($probe as $tag) {
	$resolved = NkApi_ZaloOaTagSyncHelper::resolveOaTag($tag, $oaIndex, $cfg);
	$label = $resolved['name'] !== '' ? $resolved['name'] : '(KHÔNG KHỚP)';
	echo "  {$tag}  →  {$label}\n";
}

if ($live) {
	echo "\n== 5. API thật: gettagsofoa ==\n";
	$adapter = NkApiConnection::adapter('zalo_oa');
	$res = $adapter->getFollowerTags(0);
	echo '  success: ' . (!empty($res['success']) ? 'yes' : 'no') . "\n";
	if (empty($res['success'])) {
		echo '  error: ' . (isset($res['error']) ? $res['error'] : '?') . "\n";
	} else {
		echo '  số nhãn: ' . count($res['tags']) . "\n";
	}
}

if ($dryRun) {
	echo "\n== 6. Dry-run Lead #{$dryRun} ==\n";
	$oaUserId = NkApi_ZaloOaTagSyncHelper::resolveOaUserId('Leads', $dryRun);
	echo '  zalo_user_id: ' . ($oaUserId !== '' ? $oaUserId : '(không có)') . "\n";
}

echo "\nTổng: {$passed} pass, {$failed} fail\n";
exit($failed > 0 ? 1 : 0);
