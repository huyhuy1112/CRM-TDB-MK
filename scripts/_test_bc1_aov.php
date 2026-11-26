<?php
/*+***********************************************************************************
 * Test nhanh BC1 (AOV theo sale) — chạy CLI.
 *
 * Usage: php -f scripts/_test_bc1_aov.php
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

require_once 'modules/Reports/models/Bc1AovService.php';

$payload = Reports_Bc1AovService_Model::build(array(
	'date_from' => '',
	'date_to' => '',
	'owner_id' => 0,
));

echo "=== BC1 AOV ===\n";
echo "Khoảng: " . ($payload['date_from'] ?: 'toàn bộ') . " → " . ($payload['date_to'] ?: 'toàn bộ') . "\n";
foreach ($payload['groups'] as $key => $group) {
	echo "\n--- $key ---\n";
	echo "Tổng: " . number_format($group['total_amount']) . " | Số đơn: {$group['total_orders']} | AOV: " . number_format($group['aov']) . "\n";
	echo "Top sale:\n";
	foreach (array_slice($group['sales'], 0, 5) as $s) {
		echo "  {$s['name']} | AOV " . number_format($s['aov']) . " | đơn {$s['orders']} | tổng " . number_format($s['amount']) . "\n";
	}
	echo "Top khách:\n";
	foreach (array_slice($group['customers'], 0, 5) as $c) {
		echo "  {$c['name']} ({$c['code']}) | " . number_format($c['amount']) . " | {$c['orders']} đơn | AOV " . number_format($c['aov']) . "\n";
	}
}
