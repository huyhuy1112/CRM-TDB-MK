<?php
/*+***********************************************************************************
 * Sửa dữ liệu tiếng Việt bị hỏng trong DB: giải mã HTML entity (do vtiger sinh
 * khi đọc/ghi qua to_html()), chuẩn hoá Unicode NFC, sửa mojibake.
 *
 * Chạy:  php scripts/FixVietnameseText.php [--dry]
 *        (không tham số = sửa thật; --dry = chỉ xem báo cáo)
 *
 * Dùng mysqli trực tiếp để chạy được cả ngoài Docker (host "db" không resolve
 * trên Mac → dùng 127.0.0.1:3307).
 *************************************************************************************/

chdir(dirname(__FILE__) . '/..');
require_once 'modules/Vtiger/helpers/NkApi/TextHelper.php';

global $default_charset, $inUTF8, $doconvert;
$default_charset = 'UTF-8';
$inUTF8 = true;
$doconvert = true;

$dry = in_array('--dry', array_slice($argv, 1), true);

// --- Kết nối DB ---
$host = getenv('VT_DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('VT_DB_PORT') ?: 3307);
$user = getenv('VT_DB_USER') ?: 'root';
$pass = getenv('VT_DB_PASS') ?: '132120';
$name = getenv('VT_DB_NAME') ?: 'TDB1';

$mysqli = @new mysqli($host, $user, $pass, $name, $port);
if ($mysqli->connect_error) {
	fwrite(STDERR, "Không kết nối được DB ($host:$port/$name): " . $mysqli->connect_error . "\n");
	exit(1);
}
$mysqli->set_charset('utf8mb4');

/**
 * Các bảng + cột cần quét. Mỗi mục: table => [cột cần sửa].
 * Nếu bảng không có cột 'id', khai báo khóa qua 'pk' => [cột...].
 */
$targets = array(
	'vtiger_account' => array('accountname'),
	'vtiger_vendor' => array('vendorname', 'street', 'city', 'state', 'description'),
	'vtiger_productsservices' => array('productsservicesname'),
	'vtiger_products' => array('productname', 'productcode'),
	'vtiger_service' => array('servicename'),
	'vtiger_goodsreceipt' => array('source_name', 'note', 'subject'),
	'vtiger_goodsreceipt_items' => array('product_name', 'line_note', 'storage_location'),
	'vtiger_inventoryproductrel' => array('comment', 'description'),
	'vtiger_contactdetails' => array('firstname', 'lastname'),
	'vtiger_contactaddress' => array('mailingstreet', 'otherstreet', 'city', 'state'),
	'vtiger_accountbillads' => array('bill_street', 'bill_city', 'bill_state'),
	'vtiger_accountaddress' => array('billingstreet', 'otherstreet', 'city', 'state'),
	'vtiger_salesorder' => array('subject', 'description'),
	'vtiger_invoice' => array('subject'),
	// Kho / xuất hàng — tên sản phẩm, kho, serial đẩy sang MISA.
	'vtiger_goodsissue_items' => array('product_name', 'line_note', 'storage_location', 'serial_number', 'description'),
	'vtiger_warehouse_stock' => array('product_name', 'storage_location', 'warehouse_name', 'warehouse_note', 'inbound_note'),
	'vtiger_goodsissue' => array('source_name', 'note', 'subject', 'storage_location', 'destination'),
	// Liên hệ (thẻ bảo hiểm / tài khoản ngân hàng).
	'vtiger_contactscf' => array('da_cap_bang', 'da_cap_tai_khoan'),
	// Thông báo trong hệ thống.
	'vtiger_notifications' => array('message'),
	// Mẫu tài liệu.
	'vtiger_documenttemplate_history' => array('snapshot_name', 'snapshot_description'),
	// Nhật ký thay đổi (modtracker) — hiển thị trong lịch sử record.
	'vtiger_modtracker_detail' => array('prevalue', 'postvalue'),
	// Danh mục MISA cache: nếu tên ở đây bị hỏng thì mọi đơn đẩy lên MISA
	// đều mang tên hỏng theo → phải sửa luôn.
	'mk_misa_catalog' => array(
		'cols' => array('cname', 'caddress', 'ctax', 'cuname'),
		'pk' => array('ctype', 'ccode'),
	),
);

$totalFixed = 0;
$totalScanned = 0;
$details = array();
$unfixable = array();

echo "=== Quét dữ liệu tiếng Việt " . ($dry ? '(DRY RUN — không ghi)' : '(sẽ ghi)') . " ===\n\n";

foreach ($targets as $table => $spec) {
	$explicitPk = null;
	if (isset($spec['pk'])) {
		$explicitPk = $spec['pk'];
		$columns = isset($spec['cols']) ? $spec['cols'] : array();
	} else {
		$columns = $spec;
	}
	if (empty($columns)) {
		continue;
	}
	// Kiểm tra bảng tồn tại + lấy cột thật.
	$stmt = $mysqli->prepare(
		'SELECT COLUMN_NAME FROM information_schema.COLUMNS
		 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?'
	);
	$stmt->bind_param('ss', $name, $table);
	$stmt->execute();
	$names = array();
	$res = $stmt->get_result();
	while ($r = $res->fetch_assoc()) {
		$names[] = $r['COLUMN_NAME'];
	}
	$stmt->close();
	if (empty($names)) {
		echo "[skip] $table — không tồn tại\n";
		continue;
	}
	$cols = array();
	foreach ($columns as $col) {
		if (in_array($col, $names, true)) {
			$cols[] = $col;
		}
	}
	if (empty($cols)) {
		echo "[skip] $table — không có cột cần sửa\n";
		continue;
	}

	// Cột khóa chính: ưu tiên khai báo tường minh, sau đó 'id', nếu không có thì
	// lấy các cột kiểu int (hỗ trợ khóa hợp thành).
	$pks = array();
	if (is_array($explicitPk)) {
		$pks = $explicitPk;
	} elseif (in_array('id', $names, true)) {
		$pks = array('id');
	} else {
		foreach ($names as $n) {
			$chk = $mysqli->prepare(
				'SELECT DATA_TYPE FROM information_schema.COLUMNS
				 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?'
			);
			$chk->bind_param('sss', $name, $table, $n);
			$chk->execute();
			$r = $chk->get_result()->fetch_assoc();
			$chk->close();
			if ($r && strtolower($r['DATA_TYPE']) === 'int') {
				$pks[] = $n;
			}
		}
	}
	if (empty($pks)) {
		echo "[skip] $table — không tìm thấy cột khóa\n";
		continue;
	}
	$pk = $pks[0];

	$colList = implode(', ', $cols);
	$pkList = implode(', ', array_map(function ($c) { return "`$c`"; }, $pks));
	$res = $mysqli->query("SELECT $pkList, $colList FROM `$table`");
	if (!$res) {
		echo "[skip] $table — lỗi đọc: " . $mysqli->error . "\n";
		continue;
	}
	$count = $res->num_rows;
	$fixedHere = 0;
	$samples = array();
	while ($row = $res->fetch_assoc()) {
		$totalScanned++;
		$updates = array();
		foreach ($cols as $col) {
			if (!isset($row[$col]) || !is_string($row[$col])) {
				continue;
			}
			$raw = $row[$col];
			if (trim($raw) === '') {
				continue;
			}
			$clean = NkApi_TextHelper::sanitize($raw);
			if ($clean !== $raw) {
				$updates[$col] = $clean;
				if (count($samples) < 3) {
					$samples[] = "$col: \"$raw\" → \"$clean\"";
				}
			}
			// Vẫn còn dấu hiệu lỗi font sau khi sửa → báo để xử lý tay.
			$issues = NkApi_TextHelper::detectIssues($clean);
			if ($issues && count($unfixable) < 20) {
				$unfixable[] = "$table.$col: \"$clean\" (" . implode(', ', $issues) . ')';
			}
		}
		if (empty($updates)) {
			continue;
		}
		$fixedHere++;
		$totalFixed++;
		if (!$dry) {
			$setParts = array();
			foreach ($updates as $col => $val) {
				$setParts[] = "`$col` = ?";
			}
			$where = array();
			foreach ($pks as $c) {
				$where[] = "`$c` = ?";
			}
			$sql = "UPDATE `$table` SET " . implode(', ', $setParts) . " WHERE " . implode(' AND ', $where);
			$stmt = $mysqli->prepare($sql);
			$vals = array_values($updates);
			$types = str_repeat('s', count($vals));
			$params = $vals;
			foreach ($pks as $c) {
				$types .= 's';
				$params[] = $row[$c];
			}
			$stmt->bind_param($types, ...$params);
			$stmt->execute();
			$stmt->close();
		}
	}
	$res->free();
	echo sprintf("[%s] %-30s dòng: %-6d sửa: %d\n", $dry ? 'DRY' : 'FIX', $table, $count, $fixedHere);
	foreach ($samples as $s) {
		echo "        $s\n";
	}
}

echo "\nTổng: quét $totalScanned dòng, sửa $totalFixed dòng.\n";
if ($unfixable) {
	echo "\n=== VẪN CÒN LỖI FONT (cần sửa tay / import lại) ===\n";
	foreach ($unfixable as $u) {
		echo "  - $u\n";
	}
	echo "  (dạng '?' nghĩa là ký tự đã mất vĩnh viễn — cần nhập lại từ nguồn gốc)\n";
}
if ($dry) {
	echo "Chạy lại KHÔNG có --dry để ghi vào DB.\n";
} else {
	echo "Đã ghi xong.\n";
}
$mysqli->close();
