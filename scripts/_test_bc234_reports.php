<?php
/*+***********************************************************************************
 * Test nhanh BC2/BC3/BC4 — chạy CLI.
 *
 * Usage: php -f scripts/_test_bc234_reports.php
 *************************************************************************************/

chdir(dirname(__DIR__));
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig, array('buffer' => false));
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');

require_once 'modules/Reports/models/Bc2RepurchaseService.php';
require_once 'modules/Reports/models/Bc3CasesService.php';
require_once 'modules/Reports/models/Bc4ResponseService.php';

$bc2 = Reports_Bc2RepurchaseService_Model::build(array());
echo "=== BC2 ===\n";
echo "Khách từng mua NL: " . $bc2['summary']['customers']
    . " | Tái mua: " . $bc2['summary']['repurchased']
    . " | Tỷ lệ: " . $bc2['summary']['rate'] . "%\n";
foreach ($bc2['stale'] as $days => $rows) {
    echo "  Chưa mua >= $days ngày: " . count($rows) . " khách\n";
}
$st = $bc2['study_to_material'];
echo "Học viên hoàn thành: " . $st['students'] . " | Đã mua NL: " . $st['converted']
    . " | Tỷ lệ: " . $st['rate'] . "% | AOV: " . $st['aov'] . "\n\n";

$bc3 = Reports_Bc3CasesService_Model::build(array());
echo "=== BC3 ===\n";
foreach ($bc3['boards'] as $key => $board) {
    $cards = array();
    foreach ($board['cards'] as $c) {
        $cards[] = $c['label'] . '=' . $c['value'];
    }
    echo "  " . $board['title'] . ": " . count($board['rows']) . " case (" . implode(', ', $cards) . ")\n";
}
echo "\n";

$bc4 = Reports_Bc4ResponseService_Model::build(array());
echo "=== BC4 (source=" . (isset($bc4['source']) ? $bc4['source'] : '?') . ") ===\n";
echo "Số thông báo đã phản hồi: " . $bc4['summary']['responded'] . "\n";
echo "TB phản hồi (phút): " . $bc4['summary']['avg_minutes'] . "\n";
echo "Đúng hạn: " . $bc4['summary']['on_time_rate'] . "% (" . $bc4['summary']['on_time'] . "/" . $bc4['summary']['responded'] . ")\n";
foreach ($bc4['buckets'] as $b) {
    echo "  " . $b['label'] . ": " . $b['count'] . " (" . $b['percent'] . "%)\n";
}
echo "Top nhân viên nhanh:\n";
foreach (array_slice($bc4['staff'], 0, 5) as $s) {
    echo "  " . $s['name'] . " | " . $s['avg_minutes'] . " phút | " . $s['count'] . " ca\n";
}
