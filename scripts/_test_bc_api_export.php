<?php
/*+***********************************************************************************
 * Smoke CrmReportApi (process) + CrmReportExport file write for BC1–4.
 * Usage: php -f scripts/_test_bc_api_export.php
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

$current_user = CRMEntity::getInstance('Users');
$current_user->retrieveCurrentUserInfoFromFile(1);
$GLOBALS['current_user'] = $current_user;
global $current_user;

require_once 'modules/Reports/models/CrmReportData.php';
require_once 'modules/Reports/models/Bc1AovService.php';
require_once 'modules/Reports/models/Bc2RepurchaseService.php';
require_once 'modules/Reports/models/Bc3CasesService.php';
require_once 'modules/Reports/models/Bc4ResponseService.php';
require_once 'modules/Reports/actions/CrmReportExport.php';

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

$periods = array('this_month', 'this_quarter', 'this_year', 'prev_month');
$reports = array('bc1', 'bc2', 'bc3', 'bc4');

echo "=== API-equivalent builds ===\n";
foreach ($reports as $report) {
	foreach ($periods as $period) {
		$filters = Reports_CrmReportData_Model::applyPeriod(array('report_period' => $period));
		try {
			switch ($report) {
				case 'bc1':
					$payload = Reports_Bc1AovService_Model::build($filters);
					$ok = isset($payload['groups']);
					break;
				case 'bc2':
					$payload = Reports_Bc2RepurchaseService_Model::build($filters);
					$ok = isset($payload['summary']);
					break;
				case 'bc3':
					$payload = Reports_Bc3CasesService_Model::build($filters);
					$ok = isset($payload['boards']) && ($payload['source'] ?? '') === 'notice';
					break;
				case 'bc4':
					$payload = Reports_Bc4ResponseService_Model::build($filters);
					$ok = isset($payload['summary']) && ($payload['source'] ?? '') === 'notice';
					break;
				default:
					$ok = false;
					$payload = array();
			}
			ok("$report × $period", $ok, isset($payload['period_label']) ? $payload['period_label'] : '');
		} catch (Exception $e) {
			ok("$report × $period", false, $e->getMessage());
		}
	}
}

echo "\n=== Real Excel via export helpers ===\n";
$outDir = 'cache/bc_export_test';
if (!is_dir($outDir)) {
	mkdir($outDir, 0777, true);
}

/**
 * Subclass to capture Excel to disk instead of streaming headers.
 */
class Reports_CrmReportExport_TestStub extends Reports_CrmReportExport_Action {
	public $lastPath = '';
	public $outDir = '';

	protected function send($objPHPExcel, $filename) {
		$path = rtrim($this->outDir, '/') . '/' . $filename;
		$writer = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
		$writer->save($path);
		$this->lastPath = $path;
	}

	public function runExport($report, array $filters) {
		switch ($report) {
			case 'bc1':
				$this->exportBc1(Reports_Bc1AovService_Model::build($filters));
				break;
			case 'bc2':
				$this->exportBc2(Reports_Bc2RepurchaseService_Model::build($filters));
				break;
			case 'bc3':
				$this->exportBc3(Reports_Bc3CasesService_Model::build($filters));
				break;
			case 'bc4':
				$this->exportBc4(Reports_Bc4ResponseService_Model::build($filters));
				break;
			default:
				throw new Exception('bad report');
		}
	}
}

$stub = new Reports_CrmReportExport_TestStub();
$stub->outDir = $outDir;
$filters = Reports_CrmReportData_Model::applyPeriod(array('report_period' => 'this_month'));

foreach ($reports as $report) {
	try {
		$stub->lastPath = '';
		$stub->runExport($report, $filters);
		$path = $stub->lastPath;
		$size = ($path && file_exists($path)) ? filesize($path) : 0;
		$sig = '';
		if ($size >= 2) {
			$fh = fopen($path, 'rb');
			$sig = fread($fh, 2);
			fclose($fh);
		}
		ok("real export $report", $size > 2000 && $sig === 'PK', "bytes=$size file=" . basename((string)$path));
	} catch (Exception $e) {
		ok("real export $report", false, $e->getMessage());
	} catch (Error $e) {
		ok("real export $report", false, $e->getMessage());
	}
}

echo "\n=== RESULT: $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
