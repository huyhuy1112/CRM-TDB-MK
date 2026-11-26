<?php
/*+***********************************************************************************
 * Compile check các template liên quan tới "hình thức thanh toán":
 *   - SalesOrder/partials/ListInlineDetail.tpl
 *   - Invoice/partials/ListInlineDetail.tpl
 *
 *   php modules/SalesOrder/scripts/_test_template_compile_payment_method.php
 *************************************************************************************/

chdir(dirname(__DIR__, 3));
ini_set('display_errors', '1');
error_reporting(E_ALL);
require_once 'vendor/autoload.php';
require_once 'config.php';
if (isset($dbconfig) && is_array($dbconfig)) {
	$host = (string)$dbconfig['db_server'];
	if ($host === 'db' || $host === 'mysql') {
		$dbconfig['db_server'] = '127.0.0.1';
		$dbconfig['db_port'] = ':3307';
		$dbconfig['db_hostname'] = '127.0.0.1:3307';
	}
}
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');

$root = dirname(__DIR__, 3);
$fail = 0;
$pass = 0;

$targets = array(
	array(
		'dir' => $root . '/layouts/v7/modules/SalesOrder/partials',
		'rel' => 'layouts/v7/modules/SalesOrder/partials/ListInlineDetail.tpl',
	),
	array(
		'dir' => $root . '/layouts/v7/modules/Invoice/partials',
		'rel' => 'layouts/v7/modules/Invoice/partials/ListInlineDetail.tpl',
	),
);

foreach ($targets as $t) {
	$abs = $t['dir'] . '/' . basename($t['rel']);
	$out = shell_exec('php -l ' . escapeshellarg($abs) . ' 2>&1');
	if (strpos((string) $out, 'No syntax errors') === false) {
		$fail++;
		echo "  [FAIL] php -l: {$t['rel']}\n$out\n";
		continue;
	}
	try {
		$viewer = new Vtiger_Viewer();
		$viewer->setTemplateDir($t['dir']);
		$compileDir = sys_get_temp_dir() . '/smarty_mk_paymethod_' . md5($t['rel']);
		if (!is_dir($compileDir)) {
			mkdir($compileDir, 0777, true);
		}
		$viewer->setCompileDir($compileDir);
		$viewer->setCacheDir($compileDir . '_cache');
		$viewer->compileAllTemplates($t['dir']);
		$pass++;
		echo "  [PASS] Compile OK: {$t['rel']}\n";
	} catch (Throwable $e) {
		$fail++;
		echo "  [FAIL] Compile lỗi {$t['rel']}: " . $e->getMessage() . "\n";
	}
}

echo "\n=== " . ($fail === 0 ? "ALL PASS ($pass)" : "FAILED: $fail") . " ===\n";
exit($fail === 0 ? 0 : 1);
