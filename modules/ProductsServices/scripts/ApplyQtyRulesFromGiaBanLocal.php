<?php
/*+***********************************************************************************
 * Fill Hàng hoá kl_qty_rules from sheet 3 "Giá chiết khấu theo số lượng".
 * Does not touch invoice-tier prices, Tuibao/Miutea, or stock.
 *
 * Dry-run:
 *   php -f modules/ProductsServices/scripts/ApplyQtyRulesFromGiaBanLocal.php
 * Execute:
 *   php -f modules/ProductsServices/scripts/ApplyQtyRulesFromGiaBanLocal.php -- --execute
 *************************************************************************************/

chdir(dirname(__DIR__, 3));

$host = getenv('MK_DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('MK_DB_PORT') ?: 3307);
$user = getenv('MK_DB_USER') ?: 'root';
$pass = getenv('MK_DB_PASS');
if ($pass === false || $pass === null || $pass === '') {
	require_once 'config.inc.php';
	$pass = isset($dbconfig['db_password']) ? $dbconfig['db_password'] : '';
	if (isset($dbconfig['db_name'])) {
		$dbname = $dbconfig['db_name'];
	}
}
$dbname = isset($dbname) ? $dbname : (getenv('MK_DB_NAME') ?: 'TDB1');
$execute = in_array('--execute', $argv, true);
$jsonPath = 'modules/ProductsServices/helpers/data/gia_ban_sale_nl_qty.json';
$applyKey = 'gia_ban_qty_20261028';

function mkFold($value) {
	$value = html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
	$value = mb_strtolower(trim($value), 'UTF-8');
	static $map = null;
	if ($map === null) {
		$map = array(
			'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
			'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
			'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
			'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
			'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
			'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
			'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
			'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
			'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
			'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
			'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
			'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
			'đ' => 'd',
		);
	}
	$value = strtr($value, $map);
	$value = preg_replace('/[^a-z0-9]+/', '', $value);
	return (string) $value;
}

function mkLoose($value) {
	$value = preg_replace('/\([^)]*\)/u', ' ', (string) $value);
	return mkFold($value);
}

echo "=== Apply qty discount rules from Giá bán Sale NL ===\n";
echo "Mode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "MySQL: $host:$port / $dbname as $user\n";

if (!is_file($jsonPath)) {
	fwrite(STDERR, "ERROR: missing $jsonPath\n");
	exit(1);
}
$sheet = json_decode(file_get_contents($jsonPath), true);
if (!is_array($sheet) || !$sheet) {
	fwrite(STDERR, "ERROR: empty JSON\n");
	exit(1);
}

function mkConnect($host, $user, $pass, $dbname, $port) {
	mysqli_report(MYSQLI_REPORT_OFF);
	$mysqli = @new mysqli($host, $user, $pass, $dbname, $port);
	if ($mysqli && !$mysqli->connect_errno) {
		return $mysqli;
	}
	return null;
}

$mysqli = null;
try {
	$mysqli = mkConnect($host, $user, $pass, $dbname, $port);
	if (!$mysqli) {
		foreach (array(3307, 3306) as $tryPort) {
			if ($tryPort === (int) $port) {
				continue;
			}
			$mysqli = mkConnect($host, $user, $pass, $dbname, $tryPort);
			if ($mysqli) {
				$port = $tryPort;
				echo "  connected via fallback port $port\n";
				break;
			}
		}
	}
} catch (Throwable $e) {
	$mysqli = null;
	fwrite(STDERR, "ERROR connect: " . $e->getMessage() . "\n");
}
if (!$mysqli) {
	fwrite(STDERR, "ERROR connect: cannot reach MySQL at $host (tried 3307/3306). Will still ship apply-on-load for production.\n");
	exit(1);
}
$mysqli->set_charset('utf8mb4');

$col = $mysqli->query("SHOW COLUMNS FROM vtiger_productsservices LIKE 'kl_qty_rules'");
if (!$col || $col->num_rows < 1) {
	$mysqli->query('ALTER TABLE vtiger_productsservices ADD COLUMN kl_qty_rules TEXT NULL');
	echo "  ALTER vtiger_productsservices.kl_qty_rules\n";
}

$rs = $mysqli->query(
	'SELECT ps.productsservicesid AS id, ps.productsservicesname AS name, ps.sku AS sku
	 FROM vtiger_productsservices ps
	 INNER JOIN vtiger_crmentity ce ON ce.crmid = ps.productsservicesid AND ce.deleted = 0'
);
$products = array();
$bySku = array();
$byExact = array();
$byLoose = array();
while ($rs && ($row = $rs->fetch_assoc())) {
	$name = html_entity_decode(trim((string) $row['name']), ENT_QUOTES, 'UTF-8');
	$sku = html_entity_decode(trim((string) $row['sku']), ENT_QUOTES, 'UTF-8');
	$product = array('id' => (int) $row['id'], 'name' => $name, 'sku' => $sku);
	$products[] = $product;
	$skuKey = mkFold($sku);
	if ($skuKey !== '') {
		$bySku[$skuKey][] = $product;
	}
	$exact = mkFold($name);
	if ($exact !== '') {
		$byExact[$exact][] = $product;
	}
	$loose = mkLoose($name);
	if ($loose !== '') {
		$byLoose[$loose][] = $product;
	}
}

$updates = array();
$unmatched = array();
$seenId = array();
foreach ($sheet as $row) {
	if (!is_array($row) || empty($row['name'])) {
		continue;
	}
	$hits = array();
	$skus = array();
	if (!empty($row['skus']) && is_array($row['skus'])) {
		$skus = $row['skus'];
	}
	foreach ($skus as $sku) {
		$key = mkFold($sku);
		if ($key === '' || empty($bySku[$key])) {
			continue;
		}
		foreach ($bySku[$key] as $product) {
			$hits[$product['id']] = $product;
		}
	}
	if (!$hits) {
		$exact = mkFold($row['name']);
		if ($exact !== '' && !empty($byExact[$exact]) && count($byExact[$exact]) === 1) {
			$product = $byExact[$exact][0];
			$hits[$product['id']] = $product;
		}
	}
	if (!$hits) {
		$loose = mkLoose($row['name']);
		if ($loose !== '' && !empty($byLoose[$loose]) && count($byLoose[$loose]) === 1) {
			$product = $byLoose[$loose][0];
			$hits[$product['id']] = $product;
		}
	}
	if (!$hits) {
		$unmatched[] = $row['name'] . (empty($skus) ? '' : ' [' . implode(', ', $skus) . ']');
		continue;
	}
	foreach ($hits as $product) {
		if (isset($seenId[$product['id']])) {
			continue;
		}
		$seenId[$product['id']] = true;
		$updates[] = array($product, $row);
	}
}

echo "Sheet rows: " . count($sheet) . "\n";
echo "Matched products: " . count($updates) . "\n";
echo "Unmatched sheet rows: " . count($unmatched) . "\n";
foreach ($updates as $item) {
	$product = $item[0];
	$row = $item[1];
	$n = isset($row['rules']) && is_array($row['rules']) ? count($row['rules']) : 0;
	echo "  + " . $product['sku'] . " | " . $product['name'] . " | " . $n . " mốc\n";
}
if ($unmatched) {
	echo "Unmatched:\n";
	foreach ($unmatched as $name) {
		echo "  - $name\n";
	}
}

if (!$execute) {
	echo "Dry-run only. Pass --execute to write kl_qty_rules.\n";
	exit(0);
}

$stmt = $mysqli->prepare('UPDATE vtiger_productsservices SET kl_qty_rules = ? WHERE productsservicesid = ?');
if (!$stmt) {
	fwrite(STDERR, "ERROR prepare: {$mysqli->error}\n");
	exit(1);
}
$written = 0;
foreach ($updates as $item) {
	$product = $item[0];
	$row = $item[1];
	$payload = json_encode(array(
		'sell_unit' => isset($row['sell_unit']) ? $row['sell_unit'] : '',
		'per_thung' => isset($row['per_thung']) ? (int) $row['per_thung'] : 0,
		'rules' => isset($row['rules']) && is_array($row['rules']) ? $row['rules'] : array(),
	), JSON_UNESCAPED_UNICODE);
	$id = (int) $product['id'];
	$stmt->bind_param('si', $payload, $id);
	if ($stmt->execute()) {
		$written++;
	}
}
$stmt->close();

$mysqli->query(
	'CREATE TABLE IF NOT EXISTS vtiger_mk_sale_price_apply (
		apply_key VARCHAR(64) NOT NULL,
		updated_rows INT NOT NULL DEFAULT 0,
		unmatched_count INT NOT NULL DEFAULT 0,
		unmatched_names TEXT NULL,
		applied_at DATETIME NOT NULL,
		PRIMARY KEY (apply_key)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci'
);
$note = implode("\n", $unmatched);
if (function_exists('mb_substr')) {
	$note = mb_substr($note, 0, 4000, 'UTF-8');
}
$upd = $mysqli->prepare(
	'INSERT INTO vtiger_mk_sale_price_apply (apply_key, updated_rows, unmatched_count, unmatched_names, applied_at)
	 VALUES (?, ?, ?, ?, NOW())
	 ON DUPLICATE KEY UPDATE updated_rows = VALUES(updated_rows), unmatched_count = VALUES(unmatched_count),
	 unmatched_names = VALUES(unmatched_names), applied_at = VALUES(applied_at)'
);
$unmatchedCount = count($unmatched);
$upd->bind_param('siis', $applyKey, $written, $unmatchedCount, $note);
$upd->execute();
$upd->close();

echo "Wrote kl_qty_rules for $written products. apply_key=$applyKey\n";
