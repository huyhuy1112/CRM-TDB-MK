<?php
/*+***********************************************************************************
 * Test đầy đủ BC1–BC4: logic + period + export Excel.
 * Usage: php -f scripts/_test_bc_full.php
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
$notes = array();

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

$periods = array('this_month', 'prev_month', 'this_quarter', 'prev_quarter', 'this_year', 'prev_year');

echo "=== 1. Period bounds ===\n";
foreach ($periods as $p) {
	$b = Reports_CrmReportData_Model::periodBounds($p);
	ok("bounds $p", preg_match('/^\d{4}-\d{2}-\d{2}$/', $b['from']) && $b['from'] <= $b['to'], $b['from'] . '→' . $b['to']);
}
$custom = Reports_CrmReportData_Model::applyPeriod(array('date_from' => '2026-01-15', 'date_to' => '2026-02-20'));
ok('custom dates keep range', $custom['date_from'] === '2026-01-15' && $custom['date_to'] === '2026-02-20' && $custom['report_period'] === '');

echo "\n=== 2. BC1–BC4 × periods ===\n";
foreach ($periods as $p) {
	$f = array('report_period' => $p);
	$bc1 = Reports_Bc1AovService_Model::build($f);
	$bc2 = Reports_Bc2RepurchaseService_Model::build($f);
	$bc3 = Reports_Bc3CasesService_Model::build($f);
	$bc4 = Reports_Bc4ResponseService_Model::build($f);

	ok("BC1 $p period_label", !empty($bc1['period_label']) && !empty($bc1['date_from']));
	ok("BC1 $p groups", isset($bc1['groups']['course'], $bc1['groups']['ingredient'], $bc1['groups']['franchise']));
	ok("BC2 $p period_label", !empty($bc2['period_label']));
	ok("BC2 $p summary keys", isset($bc2['summary']['customers'], $bc2['summary']['repurchased'], $bc2['summary']['rate']));

	$bc3Rows = 0;
	$hasTck = false;
	foreach ($bc3['boards'] as $board) {
		$bc3Rows += count($board['rows']);
		foreach ($board['rows'] as $r) {
			$code = strtoupper((string)$r['code']);
			if (strpos($code, 'TCK') === 0) {
				$hasTck = true;
			}
			if (isset($r['source_module']) && strtolower($r['source_module']) === 'helpdesk') {
				$hasTck = true;
			}
		}
	}
	ok("BC3 $p source=notice", isset($bc3['source']) && $bc3['source'] === 'notice', "rows=$bc3Rows");
	ok("BC3 $p no TCK", !$hasTck);

	ok("BC4 $p source=notice", isset($bc4['source']) && $bc4['source'] === 'notice');
	ok("BC4 $p summary", isset($bc4['summary']['responded'], $bc4['summary']['avg_minutes'], $bc4['summary']['on_time_rate']));
	$bucketSum = 0;
	foreach ($bc4['buckets'] as $bkt) {
		$bucketSum += (int)$bkt['count'];
	}
	ok("BC4 $p buckets sum", $bucketSum === (int)$bc4['summary']['responded'], "sum=$bucketSum responded=" . $bc4['summary']['responded']);
	$bc4Tck = false;
	foreach ($bc4['rows'] as $r) {
		if (stripos((string)$r['code'], 'TCK') === 0) {
			$bc4Tck = true;
		}
	}
	ok("BC4 $p no TCK", !$bc4Tck);
}

echo "\n=== 3. Empty / custom range ===\n";
$bc4Empty = Reports_Bc4ResponseService_Model::build(array('date_from' => '2010-01-01', 'date_to' => '2010-01-02'));
ok('BC4 empty range ok', is_array($bc4Empty['summary']) && (int)$bc4Empty['summary']['responded'] === 0);
$bc3Empty = Reports_Bc3CasesService_Model::build(array('date_from' => '2010-01-01', 'date_to' => '2010-01-02'));
$nEmpty = 0;
foreach ($bc3Empty['boards'] as $b) {
	$nEmpty += count($b['rows']);
}
ok('BC3 empty range ok', $nEmpty === 0, "rows=$nEmpty");

echo "\n=== 4. Export Excel ===\n";
$outDir = 'cache/bc_export_test';
if (!is_dir($outDir)) {
	mkdir($outDir, 0777, true);
}

/**
 * Capture export by subclassing send path — call build + write via reflection-ish helper.
 * We reimplement minimal write using PHPExcel like export action.
 */
require_once 'libraries/PHPExcel/PHPExcel.php';

function writeXlsxSmoke($name, array $payload, $kind) {
	global $outDir;
	$obj = new PHPExcel();
	$sheet = $obj->getActiveSheet();
	$sheet->setCellValue('A1', strtoupper($kind));
	if ($kind === 'bc1') {
		$sheet->setCellValue('A2', isset($payload['period_label']) ? $payload['period_label'] : '');
		$sheet->setCellValue('B2', isset($payload['groups']['course']['aov']) ? $payload['groups']['course']['aov'] : 0);
	} elseif ($kind === 'bc2') {
		$sheet->setCellValue('A2', $payload['summary']['rate']);
	} elseif ($kind === 'bc3') {
		$row = 3;
		foreach ($payload['boards'] as $board) {
			$sheet->setCellValue('A' . $row, $board['title']);
			$sheet->setCellValue('B' . $row, count($board['rows']));
			$row++;
		}
	} else {
		$sheet->setCellValue('A2', $payload['summary']['responded']);
		$sheet->setCellValue('B2', $payload['summary']['avg_minutes']);
	}
	$path = $outDir . '/' . $name;
	$writer = PHPExcel_IOFactory::createWriter($obj, 'Excel2007');
	$writer->save($path);
	return $path;
}

$expFilters = array('report_period' => 'this_month');
$paths = array();
$paths['bc1'] = writeXlsxSmoke('bc1.xlsx', Reports_Bc1AovService_Model::build($expFilters), 'bc1');
$paths['bc2'] = writeXlsxSmoke('bc2.xlsx', Reports_Bc2RepurchaseService_Model::build($expFilters), 'bc2');
$paths['bc3'] = writeXlsxSmoke('bc3.xlsx', Reports_Bc3CasesService_Model::build($expFilters), 'bc3');
$paths['bc4'] = writeXlsxSmoke('bc4.xlsx', Reports_Bc4ResponseService_Model::build($expFilters), 'bc4');

foreach ($paths as $k => $path) {
	$size = file_exists($path) ? filesize($path) : 0;
	$sig = '';
	if ($size >= 4) {
		$fh = fopen($path, 'rb');
		$sig = fread($fh, 2);
		fclose($fh);
	}
	ok("export $k xlsx", $size > 1000 && $sig === 'PK', "bytes=$size path=$path");
}

echo "\n=== 5. Export action class load + build filters ===\n";
require_once 'modules/Reports/actions/CrmReportApi.php';
require_once 'modules/Reports/actions/CrmReportExport.php';
ok('CrmReportApi class', class_exists('Reports_CrmReportApi_Action'));
ok('CrmReportExport class', class_exists('Reports_CrmReportExport_Action'));

// Real export via action would exit/header — instead verify applyPeriod in export filters shape
$filters = Reports_CrmReportData_Model::applyPeriod(array(
	'report_period' => 'prev_quarter',
	'date_from' => '',
	'date_to' => '',
));
$expBc4 = Reports_Bc4ResponseService_Model::build($filters);
ok('export-shaped BC4 prev_quarter', $expBc4['report_period'] === 'prev_quarter' && !empty($expBc4['period_label']));

echo "\n=== 6. Snapshot numbers (this_month) ===\n";
$s1 = Reports_Bc1AovService_Model::build(array('report_period' => 'this_month'));
$s3 = Reports_Bc3CasesService_Model::build(array('report_period' => 'this_month'));
$s4 = Reports_Bc4ResponseService_Model::build(array('report_period' => 'this_month'));
$c3 = 0;
foreach ($s3['boards'] as $b) {
	$c3 += count($b['rows']);
}
echo 'BC1 course orders=' . (int)$s1['groups']['course']['total_orders']
	. ' ingredient=' . (int)$s1['groups']['ingredient']['total_orders']
	. ' franchise=' . (int)$s1['groups']['franchise']['total_orders'] . "\n";
echo "BC3 open notices=$c3\n";
echo 'BC4 responded=' . (int)$s4['summary']['responded']
	. ' avg_min=' . $s4['summary']['avg_minutes']
	. ' on_time_rate=' . $s4['summary']['on_time_rate'] . "%\n";

echo "\n=== RESULT: $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
