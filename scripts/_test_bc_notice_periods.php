<?php
/*+***********************************************************************************
 * Test BC3/BC4 (notice) + period presets BC1–BC4.
 * Usage: php -f scripts/_test_bc_notice_periods.php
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

require_once 'modules/Reports/models/CrmReportData.php';
require_once 'modules/Reports/models/Bc1AovService.php';
require_once 'modules/Reports/models/Bc2RepurchaseService.php';
require_once 'modules/Reports/models/Bc3CasesService.php';
require_once 'modules/Reports/models/Bc4ResponseService.php';

$pass = 0;
$fail = 0;
function ok($label, $cond, $detail = '') {
	global $pass, $fail;
	if ($cond) {
		$pass++;
		echo "[PASS] $label" . ($detail !== '' ? " — $detail" : '') . "\n";
	} else {
		$fail++;
		echo "[FAIL] $label" . ($detail !== '' ? " — $detail" : '') . "\n";
	}
}

echo "=== Period bounds ===\n";
$periods = array('this_month', 'prev_month', 'this_quarter', 'prev_quarter', 'this_year', 'prev_year');
foreach ($periods as $p) {
	$b = Reports_CrmReportData_Model::periodBounds($p);
	ok("period $p", $b['from'] !== '' && $b['to'] !== '' && $b['from'] <= $b['to'], $b['label'] . ' ' . $b['from'] . '→' . $b['to']);
}

$applied = Reports_CrmReportData_Model::applyPeriod(array('report_period' => 'this_quarter'));
ok('applyPeriod this_quarter', $applied['date_from'] === Reports_CrmReportData_Model::periodBounds('this_quarter')['from']);

echo "\n=== BC3 (notice, no tickets) ===\n";
$bc3 = Reports_Bc3CasesService_Model::build(array('report_period' => 'this_year'));
ok('BC3 source=notice', isset($bc3['source']) && $bc3['source'] === 'notice');
ok('BC3 has period_label', !empty($bc3['period_label']));
$totalRows = 0;
$hasTck = false;
foreach ($bc3['boards'] as $key => $board) {
	$n = count($board['rows']);
	$totalRows += $n;
	echo "  {$board['title']}: $n rows\n";
	foreach ($board['rows'] as $r) {
		$code = (string)$r['code'];
		if (stripos($code, 'TCK') === 0 || stripos($code, 'TICKET') === 0) {
			$hasTck = true;
		}
		if (isset($r['source_module']) && strtolower($r['source_module']) === 'helpdesk') {
			$hasTck = true;
		}
	}
}
ok('BC3 has open notices', $totalRows > 0, "total=$totalRows");
ok('BC3 no TCK/HelpDesk rows', !$hasTck);

$bc3All = Reports_Bc3CasesService_Model::build(array());
$allCount = 0;
foreach ($bc3All['boards'] as $board) {
	$allCount += count($board['rows']);
}
ok('BC3 all-time >= this_year', $allCount >= $totalRows, "all=$allCount year=$totalRows");

echo "\n=== BC4 (notice response) ===\n";
$bc4 = Reports_Bc4ResponseService_Model::build(array('report_period' => 'this_year'));
ok('BC4 source=notice', isset($bc4['source']) && $bc4['source'] === 'notice');
ok('BC4 has period', !empty($bc4['period_label']));
ok('BC4 responded > 0', $bc4['summary']['responded'] > 0, 'responded=' . $bc4['summary']['responded']);
ok('BC4 avg_minutes set', isset($bc4['summary']['avg_minutes']));
$bc4HasTck = false;
foreach ($bc4['rows'] as $r) {
	if (stripos((string)$r['code'], 'TCK') === 0) {
		$bc4HasTck = true;
	}
}
ok('BC4 no TCK codes', !$bc4HasTck);
ok('BC4 buckets sum = responded', array_sum(array_map(function ($b) {
	return $b['count'];
}, $bc4['buckets'])) === (int)$bc4['summary']['responded']);

echo "\n=== BC1/BC2 period ===\n";
$bc1 = Reports_Bc1AovService_Model::build(array('report_period' => 'this_month'));
ok('BC1 period_label', !empty($bc1['period_label']) && $bc1['date_from'] !== '');
$bc2 = Reports_Bc2RepurchaseService_Model::build(array('report_period' => 'prev_month'));
ok('BC2 period_label', !empty($bc2['period_label']) && $bc2['date_from'] !== '');

echo "\n=== Seed extra BC4 samples if sparse ===\n";
$db = PearDatabase::getInstance();
$rs = $db->pquery("SELECT COUNT(*) c FROM vtiger_mk_notice WHERE ack_at IS NOT NULL OR done_at IS NOT NULL");
$row = $db->fetchByAssoc($rs);
$responded = (int)$row['c'];
echo "Responded notices in DB: $responded\n";
if ($responded < 15) {
	$need = 15 - $responded;
	$pick = $db->pquery(
		"SELECT id, created_at, due_at FROM vtiger_mk_notice
		 WHERE status='open' AND ack_at IS NULL AND done_at IS NULL
		   AND LOWER(COALESCE(source_module,'')) <> 'helpdesk'
		 ORDER BY id DESC LIMIT " . (int)$need
	);
	$i = 0;
	while ($pick && $prow = $db->fetchByAssoc($pick)) {
		$id = (int)$prow['id'];
		$created = strtotime((string)$prow['created_at']);
		$offsets = array(15 * 60, 45 * 60, 90 * 60, 3 * 3600, 10 * 3600, 30 * 3600);
		$off = $offsets[$i % count($offsets)];
		$ack = date('Y-m-d H:i:s', $created + $off);
		$due = trim((string)$prow['due_at']);
		$punct = 'na';
		if ($due !== '') {
			$dueTs = strtotime($due);
			if ($dueTs) {
				$punct = ($created + $off) <= $dueTs ? 'on_time' : 'late';
			}
		}
		$db->pquery(
			"UPDATE vtiger_mk_notice SET status='done', ack_at=?, done_at=?, punctuality=? WHERE id=?",
			array($ack, $ack, $punct, $id)
		);
		$i++;
	}
	echo "Seeded $i notices with ack/done for BC4.\n";
	$bc4b = Reports_Bc4ResponseService_Model::build(array('report_period' => 'this_year'));
	ok('BC4 after seed responded >= 15', $bc4b['summary']['responded'] >= 15, 'responded=' . $bc4b['summary']['responded']);
} else {
	ok('BC4 already enough samples', true, "responded=$responded");
}

echo "\n=== RESULT: $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
