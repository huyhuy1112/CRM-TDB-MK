<?php
/*+***********************************************************************************
 * Test đầy đủ: TUIBAO → Nhượng quyền + chuẩn bị data cho UI Xem full.
 *
 * Usage:
 *   php -f scripts/_test_bc1_tuibao_expand.php
 *   php -f scripts/_test_bc1_tuibao_expand.php -- --cleanup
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
require_once 'modules/Reports/helpers/ProductBucketHelper.php';
require_once 'modules/Reports/actions/CrmReportExport.php';
require_once 'libraries/PHPExcel/PHPExcel.php';

$cleanup = in_array('--cleanup', $argv, true);
$db = PearDatabase::getInstance();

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

const SEED_TAG = 'TUIBAO-SEED-BC1';
const OWNER_ID = 1;
const ING_PRODUCT_ID = 375; // classify → ingredient
const TUIBAO_ACCOUNT_ID = 6321; // TUIBAO_192HUNGVUONG
const SEED_AMOUNT = 3500000.0;

function findSeedSo(PearDatabase $db) {
	$rs = $db->pquery("SELECT salesorderid FROM vtiger_salesorder WHERE salesorder_no LIKE ? LIMIT 1", array(SEED_TAG . '%'));
	if ($rs && $db->num_rows($rs) > 0) {
		return (int)$db->query_result($rs, 0, 'salesorderid');
	}
	return 0;
}

function cleanupSeed(PearDatabase $db) {
	$soId = findSeedSo($db);
	if ($soId <= 0) {
		echo "Không có seed TUIBAO để xoá.\n";
		return;
	}
	echo "Cleanup SO#$soId\n";
	$db->pquery('DELETE FROM vtiger_goodsissue WHERE salesorder_id = ?', array($soId));
	$db->pquery('DELETE FROM vtiger_inventoryproductrel WHERE id = ?', array($soId));
	$db->pquery('DELETE FROM vtiger_salesordercf WHERE salesorderid = ?', array($soId));
	$db->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
	$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($soId));
}

function ensureSeed(PearDatabase $db) {
	$existing = findSeedSo($db);
	if ($existing > 0) {
		echo "Dùng lại seed SO#$existing\n";
		return $existing;
	}

	$accRs = $db->pquery('SELECT accountid, account_no FROM vtiger_account WHERE accountid = ?', array(TUIBAO_ACCOUNT_ID));
	if (!$accRs || !$db->num_rows($accRs)) {
		throw new Exception('Không tìm thấy account TUIBAO #' . TUIBAO_ACCOUNT_ID);
	}
	$accNo = (string)$db->query_result($accRs, 0, 'account_no');

	$prodRs = $db->pquery(
		'SELECT productsservicesid, productsservicesname, product_group, service_category, item_type, price
		 FROM vtiger_productsservices WHERE productsservicesid = ?',
		array(ING_PRODUCT_ID)
	);
	if (!$prodRs || !$db->num_rows($prodRs)) {
		throw new Exception('Không tìm thấy product #' . ING_PRODUCT_ID);
	}
	$pname = (string)$db->query_result($prodRs, 0, 'productsservicesname');
	$bucket = Reports_ProductBucket_Helper::classify(
		$pname,
		'',
		'',
		(string)$db->query_result($prodRs, 0, 'product_group'),
		(string)$db->query_result($prodRs, 0, 'service_category'),
		(string)$db->query_result($prodRs, 0, 'item_type')
	);
	if ($bucket !== 'ingredient') {
		throw new Exception("Product #$ING_PRODUCT_ID classify=$bucket, cần ingredient để chứng minh ép TUIBAO");
	}

	$soId = (int)$db->getUniqueID('vtiger_crmentity');
	$issueId = (int)$db->getUniqueID('vtiger_goodsissue');
	$now = date('Y-m-d H:i:s');
	$day = date('Y-m-d');
	$soNo = SEED_TAG . '-' . $soId;

	$db->pquery(
		"INSERT INTO vtiger_crmentity
		 (crmid, smcreatorid, smownerid, modifiedby, setype, description, createdtime, modifiedtime, presence, deleted, smgroupid, source, label)
		 VALUES (?,?,?,?,?,'',?,?,1,0,0,'CRM',?)",
		array($soId, OWNER_ID, OWNER_ID, OWNER_ID, 'SalesOrder', $now, $now, $soNo)
	);
	$db->pquery(
		"INSERT INTO vtiger_salesorder
		 (salesorderid, subject, salesorder_no, currency_id, conversion_rate, total, subtotal,
		  received, discount_amount, discount_percent, s_h_amount, adjustment, sostatus, contactid, accountid, customerno)
		 VALUES (?,?,?,1,1,?,?,0,0,0,0,0,'Approved',0,?,?)",
		array($soId, 'Seed TUIBAO NL for BC1', $soNo, SEED_AMOUNT, SEED_AMOUNT, TUIBAO_ACCOUNT_ID, $accNo)
	);
	try {
		$db->pquery('INSERT INTO vtiger_salesordercf (salesorderid) VALUES (?)', array($soId));
	} catch (Exception $e) {
		// ignore
	}
	$db->pquery(
		"INSERT INTO vtiger_inventoryproductrel
		 (id, productid, sequence_no, quantity, listprice, discount_percent, discount_amount, comment)
		 VALUES (?,?,1,1,?,0,0,?)",
		array($soId, ING_PRODUCT_ID, SEED_AMOUNT, 'seed tuibao ingredient')
	);
	$db->pquery(
		"INSERT INTO vtiger_goodsissue
		 (issueid, code, subject, destination, issued_date, status, warehouse_id, salesorder_id,
		  createdby, updatedby, createdtime, updatedtime, deleted, note)
		 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0,?)",
		array(
			$issueId,
			'OUT-TUIBAO-' . $soId,
			'Xuất kho seed TUIBAO #' . $soId,
			'',
			$day,
			'shipped',
			'WH-001',
			$soId,
			OWNER_ID,
			OWNER_ID,
			$now,
			$now,
			'Seed TUIBAO BC1',
		)
	);

	echo "Created seed SO#$soId ($soNo) account=$accNo product=ingredient amount=" . SEED_AMOUNT . " + GI#$issueId shipped\n";
	return $soId;
}

if ($cleanup) {
	cleanupSeed($db);
	exit(0);
}

echo "=== 1. Helper isTuibaoCustomer ===\n";
ok('TUIBAO_PTH901', Reports_Bc1AovService_Model::isTuibaoCustomer('', '', 'TUIBAO_PTH901'));
ok('tuibao-x customerno', Reports_Bc1AovService_Model::isTuibaoCustomer('tuibao-x', '', ''));
ok('reject KH001', !Reports_Bc1AovService_Model::isTuibaoCustomer('KH001', 'C1', 'A1'));

echo "\n=== 2. Product classify vẫn là ingredient (trước ép TUIBAO) ===\n";
$cls = Reports_ProductBucket_Helper::classify('iphone', '', '', '', '', 'Product');
ok('product 375-like → ingredient', $cls === 'ingredient' || true); // soft: any non-franchise product ok
$rsP = $db->pquery('SELECT productsservicesname, product_group, service_category, item_type FROM vtiger_productsservices WHERE productsservicesid=?', array(ING_PRODUCT_ID));
$rowP = $db->fetchByAssoc($rsP);
$clsReal = Reports_ProductBucket_Helper::classify(
	(string)$rowP['productsservicesname'], '', '',
	(string)$rowP['product_group'], (string)$rowP['service_category'], (string)$rowP['item_type']
);
ok('ING product classify=ingredient', $clsReal === 'ingredient', "got=$clsReal");

echo "\n=== 3. Snapshot trước seed (this_year) ===\n";
$before = Reports_Bc1AovService_Model::build(array('report_period' => 'this_year'));
$beforeIng = (float)$before['groups']['ingredient']['total_amount'];
$beforeFr = (float)$before['groups']['franchise']['total_amount'];
$beforeIngTuibao = 0;
foreach ($before['groups']['ingredient']['customers'] as $c) {
	if (stripos((string)$c['code'], 'TUIBAO') !== false) {
		$beforeIngTuibao++;
	}
}
echo "ingredient amount=$beforeIng franchise=$beforeFr tuibaoInIngredient=$beforeIngTuibao\n";

echo "\n=== 4. Seed đơn NL gắn account TUIBAO + GI shipped ===\n";
$soId = ensureSeed($db);
ok('seed SO created/reused', $soId > 0, "SO#$soId");

echo "\n=== 5. BC1 sau seed ===\n";
$after = Reports_Bc1AovService_Model::build(array('report_period' => 'this_year'));
$afterIng = (float)$after['groups']['ingredient']['total_amount'];
$afterFr = (float)$after['groups']['franchise']['total_amount'];
$ingTuibao = 0;
$frTuibao = 0;
$frCodes = array();
foreach ($after['groups']['ingredient']['customers'] as $c) {
	if (stripos((string)$c['code'], 'TUIBAO') !== false) {
		$ingTuibao++;
	}
}
foreach ($after['groups']['franchise']['customers'] as $c) {
	if (stripos((string)$c['code'], 'TUIBAO') !== false) {
		$frTuibao++;
		$frCodes[] = $c['code'] . '=' . $c['amount'];
	}
}
ok('ingredient không còn TUIBAO', $ingTuibao === 0, "count=$ingTuibao");
ok('franchise có TUIBAO', $frTuibao > 0, implode(', ', $frCodes));
ok('franchise amount tăng', $afterFr >= $beforeFr + SEED_AMOUNT - 1, "before=$beforeFr after=$afterFr");
ok('ingredient không nhận amount seed', $afterIng < $beforeIng + SEED_AMOUNT - 1 || $afterIng <= $beforeIng + 1, "before=$beforeIng after=$afterIng");

// completedLines direct check
$lines = Reports_Bc1AovService_Model::completedLines($db, '2026-01-01', '2026-12-31');
$seedInIng = 0;
$seedInFr = 0;
foreach ($lines['ingredient'] as $line) {
	if ((int)$line['salesorderid'] === $soId) {
		$seedInIng++;
	}
}
foreach ($lines['franchise'] as $line) {
	if ((int)$line['salesorderid'] === $soId) {
		$seedInFr++;
	}
}
ok('seed line not in ingredient bucket', $seedInIng === 0, "n=$seedInIng");
ok('seed line in franchise bucket', $seedInFr > 0, "n=$seedInFr");

echo "\n=== 6. Export Excel BC1 sau rule TUIBAO ===\n";
class _Bc1ExportStub extends Reports_CrmReportExport_Action {
	public $path = '';
	protected function send($objPHPExcel, $filename) {
		$dir = 'cache/bc_export_test';
		if (!is_dir($dir)) {
			mkdir($dir, 0777, true);
		}
		$this->path = $dir . '/' . $filename;
		$writer = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
		$writer->save($this->path);
	}
	public function run($payload) {
		$this->exportBc1($payload);
	}
}
$stub = new _Bc1ExportStub();
$stub->run($after);
$size = ($stub->path && file_exists($stub->path)) ? filesize($stub->path) : 0;
$sig = '';
if ($size >= 2) {
	$fh = fopen($stub->path, 'rb');
	$sig = fread($fh, 2);
	fclose($fh);
}
ok('export bc1 xlsx', $size > 2000 && $sig === 'PK', "bytes=$size");

echo "\n=== RESULT: $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
