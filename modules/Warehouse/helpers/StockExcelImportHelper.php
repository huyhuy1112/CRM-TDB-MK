<?php
/**
 * Import warehouse stock from Kiot/excel stock reports.
 *
 * Supports:
 *   - Xuất–Nhập–Tồn chi tiết (header dòng 1, cột "Tồn cuối kì")
 *   - Tổng hợp tồn kho (title + header "Mã hàng"/"Cuối kỳ", subheader "Số lượng")
 *
 * Map:
 *   Mã hàng              → catalog sku
 *   Tồn cuối kì|Cuối kỳ|Số lượng → quantity
 *   SKU chưa có          → BỎ QUA (không tạo Hàng hoá, không nhập tồn), ghi cảnh báo.
 */
class Warehouse_StockExcelImport_Helper {

	const DEFAULT_LOT = '—';

	/**
	 * Tải file mẫu import tồn kho (.xlsx) — 7 cột, khớp 1-1 với các hàm pick*().
	 *
	 * Import tồn kho CHỈ nhận .xlsx (WhMgmtApi::import_stock_excel) nên không
	 * dùng được helper CSV của các module khác.
	 */
	public static function streamSampleXlsx() {
		$phpExcel = 'libraries/PHPExcel/PHPExcel.php';
		if (!is_file($phpExcel) || !class_exists('ZipArchive')) {
			throw new Exception('Máy chủ chưa có ZipArchive / PHPExcel để tạo file mẫu .xlsx.');
		}
		require_once $phpExcel;

		// Dọn output buffer (index.php + csrf-magic ob_start) trước khi set header.
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}

		$headers = array('Mã hàng', 'Tên hàng', 'Lô', 'Hạn dùng', 'Vị trí', 'Tồn cuối kì', 'Giá');
		$rows = array(
			array('HH_TRANCHAUDEN1KG', 'Trân châu đen TDB (1kg)', 'LOT-2605A', '31/12/2027', 'KHO-A-01', '2518', '88000'),
			array('CCDC_TUIGIUNHIET', 'Túi giữ nhiệt in Tuibao', '', '', 'KHO-B-12', '33500', ''),
		);

		try {
			$book = new PHPExcel();
			$book->getProperties()
				->setCreator('TDB CRM')
				->setTitle('Mau import ton kho');
			$book->getDefaultStyle()->getFont()->setName('Arial')->setSize(11);
			$sheet = $book->setActiveSheetIndex(0);
			$sheet->setTitle('Ton kho');

			$col = 0;
			foreach ($headers as $header) {
				$sheet->setCellValueByColumnAndRow($col, 1, $header);
				$sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
				$col++;
			}
			if ($col > 0) {
				$lastCol = PHPExcel_Cell::stringFromColumnIndex($col - 1);
				$sheet->getStyle('A1:' . $lastCol . '1')->getFont()->setBold(true);
			}

			$rowNum = 2;
			foreach ($rows as $row) {
				$col = 0;
				foreach ($row as $cell) {
					$sheet->setCellValueByColumnAndRow($col, $rowNum, (string) $cell);
					$col++;
				}
				$rowNum++;
			}

			$fileName = 'Warehouse_Stock_Import_Sample.xlsx';
			header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
			header('Content-Disposition: attachment; filename="' . $fileName . '"');
			header('Cache-Control: private, max-age=0, must-revalidate');
			header('Pragma: public');
			header('Expires: Mon, 31 Dec 2000 00:00:00 GMT');

			$writer = PHPExcel_IOFactory::createWriter($book, 'Excel2007');
			$writer->save('php://output');
			exit;
		} catch (Exception $e) {
			// Rơi về CSV để người dùng vẫn có mẫu (nhưng import tồn cần .xlsx).
			require_once 'modules/Vtiger/helpers/MkImportSample.php';
			Vtiger_MkImportSample_Helper::streamCsv(
				'Warehouse_Stock_Import_Sample.csv',
				$headers,
				$rows
			);
		}
	}

	/**
	 * @param string $path
	 * @return array[]
	 */
	public static function parseAssocRows($path) {
		if (!is_file($path)) {
			throw new Exception('File Excel không tồn tại.');
		}
		$zip = new ZipArchive();
		if ($zip->open($path) !== true) {
			throw new Exception('Không mở được file Excel (.xlsx).');
		}
		$shared = array();
		if (($idx = $zip->locateName('xl/sharedStrings.xml')) !== false) {
			$xml = simplexml_load_string($zip->getFromIndex($idx));
			foreach ($xml->xpath('//*[local-name()="si"]') as $si) {
				$s = '';
				foreach ($si->xpath('.//*[local-name()="t"]') as $t) {
					$s .= (string) $t;
				}
				$shared[] = $s;
			}
		}
		$target = 'xl/worksheets/sheet1.xml';
		if ($zip->locateName($target) === false) {
			for ($i = 1; $i <= 5; $i++) {
				$cand = "xl/worksheets/sheet{$i}.xml";
				if ($zip->locateName($cand) !== false) {
					$target = $cand;
					break;
				}
			}
		}
		$sheetXml = $zip->getFromName($target);
		$zip->close();
		if ($sheetXml === false) {
			throw new Exception('Không đọc được sheet Excel.');
		}
		$sx = simplexml_load_string($sheetXml);
		$sx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
		$grid = array();
		$maxRow = 0;
		$maxCol = 0;
		foreach ($sx->xpath('//m:c') as $c) {
			$ref = (string) $c['r'];
			if ($ref === '' || !preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
				continue;
			}
			$col = 0;
			foreach (str_split($m[1]) as $ch) {
				$col = $col * 26 + (ord($ch) - 64);
			}
			$row = (int) $m[2];
			$maxRow = max($maxRow, $row);
			$maxCol = max($maxCol, $col);
			$t = (string) $c['t'];
			$raw = (string) $c->v;
			if ($t === 's') {
				$i = (int) $raw;
				$val = isset($shared[$i]) ? $shared[$i] : $raw;
			} else {
				$val = $raw;
			}
			$grid[$row][$col] = $val;
		}

		$headerRow = self::detectHeaderRow($grid, $maxRow, $maxCol);
		$headers = array();
		for ($c = 1; $c <= $maxCol; $c++) {
			$headers[$c] = isset($grid[$headerRow][$c]) ? trim((string) $grid[$headerRow][$c]) : '';
		}
		// Sub-header row (vd. "Số lượng" / "Giá trị" dưới "Cuối kỳ") → bỏ qua nếu không có Mã hàng.
		$dataStart = $headerRow + 1;
		if ($dataStart <= $maxRow && self::looksLikeSubHeaderRow($grid, $dataStart, $maxCol, $headers)) {
			$dataStart++;
		}

		$out = array();
		for ($r = $dataStart; $r <= $maxRow; $r++) {
			$assoc = array();
			$any = false;
			for ($c = 1; $c <= $maxCol; $c++) {
				$h = $headers[$c];
				if ($h === '') {
					continue;
				}
				$v = isset($grid[$r][$c]) ? trim((string) $grid[$r][$c]) : '';
				if ($v !== '') {
					$any = true;
				}
				$assoc[$h] = $v;
			}
			if ($any) {
				$out[] = $assoc;
			}
		}
		return $out;
	}

	/**
	 * Tìm dòng header có cột "Mã hàng" (bỏ qua title "TỔNG HỢP TỒN KHO"...).
	 */
	protected static function detectHeaderRow(array $grid, $maxRow, $maxCol) {
		$limit = min((int) $maxRow, 25);
		for ($r = 1; $r <= $limit; $r++) {
			for ($c = 1; $c <= $maxCol; $c++) {
				$v = isset($grid[$r][$c]) ? trim((string) $grid[$r][$c]) : '';
				if ($v === '') {
					continue;
				}
				$fold = self::foldHeader($v);
				if ($fold === 'ma_hang' || $fold === 'sku' || $fold === 'ma_san_pham') {
					return $r;
				}
			}
		}
		return 1;
	}

	protected static function looksLikeSubHeaderRow(array $grid, $row, $maxCol, array $headers) {
		$skuCol = 0;
		foreach ($headers as $c => $h) {
			if (self::foldHeader($h) === 'ma_hang') {
				$skuCol = (int) $c;
				break;
			}
		}
		if ($skuCol > 0) {
			$skuVal = isset($grid[$row][$skuCol]) ? trim((string) $grid[$row][$skuCol]) : '';
			if ($skuVal !== '') {
				return false;
			}
		}
		$joined = '';
		for ($c = 1; $c <= $maxCol; $c++) {
			$joined .= ' ' . (isset($grid[$row][$c]) ? trim((string) $grid[$row][$c]) : '');
		}
		$fold = self::foldHeader($joined);
		return (strpos($fold, 'so_luong') !== false || strpos($fold, 'gia_tri') !== false);
	}

	protected static function foldHeader($s) {
		$s = mb_strtolower(trim((string) $s), 'UTF-8');
		$s = strtr($s, array(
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
		));
		$s = preg_replace('/[^a-z0-9]+/', '_', $s);
		return trim($s, '_');
	}

	/**
	 * Qty từ các tên cột phổ biến của báo cáo tồn.
	 */
	protected static function pickQty(array $row) {
		$preferred = array(
			'Tồn Kho', 'Tồn kho', 'Ton Kho', 'Ton kho',
			'Tồn cuối kì', 'Tồn cuối kỳ', 'Ton cuoi ki', 'Cuối kỳ', 'Cuối kì',
			'Số lượng', 'So luong', 'Tồn', 'Qty', 'Quantity',
		);
		foreach ($preferred as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				return self::num($row[$key]);
			}
		}
		foreach ($row as $key => $val) {
			$fold = self::foldHeader($key);
			if (in_array($fold, array(
				'ton_kho', 'tonkho', 'ton_cuoi_ki', 'ton_cuoi_ky', 'cuoi_ky', 'cuoi_ki',
				'so_luong', 'ton', 'qty', 'quantity',
			), true) && trim((string) $val) !== '') {
				return self::num($val);
			}
		}
		return 0.0;
	}

	/**
	 * Lô hàng (serial / lot) — cột "Lô", "Số lô", "Serial", "Lot".
	 */
	protected static function pickLot(array $row) {
		foreach (array('Lô', 'Lo', 'Lô hàng', 'Số lô', 'Serial', 'Lot', 'Mã lô') as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				return self::cleanText($row[$key]);
			}
		}
		foreach ($row as $key => $val) {
			$fold = self::foldHeader($key);
			if (in_array($fold, array('lo', 'lo_hang', 'so_lo', 'serial', 'lot', 'ma_lo'), true)
				&& trim((string) $val) !== '') {
				return self::cleanText($val);
			}
		}
		return '';
	}

	/**
	 * Hạn dùng (HSD) — chấp nhận dd/mm/yyyy, d-m-yyyy, yyyy-mm-dd.
	 * Trả về chuẩn yyyy-mm-dd (rỗng nếu không đọc được).
	 */
	protected static function pickExpiry(array $row) {
		$raw = '';
		foreach (array('Hạn dùng', 'Han dung', 'HSD', 'Hạn sử dụng', 'Ngày hết hạn', 'Expiry', 'Hết hạn') as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				$raw = trim((string) $row[$key]);
				break;
			}
		}
		if ($raw === '') {
			foreach ($row as $key => $val) {
				$fold = self::foldHeader($key);
				if (in_array($fold, array('han_dung', 'hsd', 'han_su_dung', 'ngay_het_han', 'expiry', 'het_han'), true)
					&& trim((string) $val) !== '') {
					$raw = trim((string) $val);
					break;
				}
			}
		}
		return self::normalizeDate($raw);
	}

	/**
	 * Vị trí lưu kho — cột "Vị trí", "Location", "Khu vực", "Kệ".
	 */
	protected static function pickLocation(array $row) {
		foreach (array('Vị trí', 'Vi tri', 'Vị trí lưu kho', 'Location', 'Khu vực', 'Kệ') as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				return self::cleanText($row[$key]);
			}
		}
		foreach ($row as $key => $val) {
			$fold = self::foldHeader($key);
			if (in_array($fold, array('vi_tri', 'vitri', 'vi_tri_luu_kho', 'location', 'khu_vuc', 'ke'), true)
				&& trim((string) $val) !== '') {
				return self::cleanText($val);
			}
		}
		return '';
	}

	/**
	 * Giá — cột "Giá", "Giá vốn", "Đơn giá", "Price".
	 * Để trống = 0 ⇒ giữ nguyên giá trong Hàng hoá.
	 */
	protected static function pickPrice(array $row) {
		foreach (array('Giá', 'Gia', 'Giá vốn', 'Đơn giá', 'Giá nhập', 'Price') as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				return self::num($row[$key]);
			}
		}
		foreach ($row as $key => $val) {
			$fold = self::foldHeader($key);
			if (in_array($fold, array('gia', 'gia_von', 'don_gia', 'gia_nhap', 'price'), true)
				&& trim((string) $val) !== '') {
				return self::num($val);
			}
		}
		return 0.0;
	}

	/**
	 * Đơn vị tính — cột "Đơn vị tính", "ĐVT", "Đơn vị".
	 */
	protected static function pickUnit(array $row) {
		foreach (array('Đơn vị tính', 'Don vi tinh', 'ĐVT', 'Đơn vị', 'Unit') as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				return self::cleanText($row[$key]);
			}
		}
		foreach ($row as $key => $val) {
			$fold = self::foldHeader($key);
			if (in_array($fold, array('don_vi_tinh', 'dvt', 'don_vi', 'unit'), true)
				&& trim((string) $val) !== '') {
				return self::cleanText($val);
			}
		}
		return '';
	}

	/**
	 * Chuẩn hoá text: bỏ khoảng trắng thừa, bỏ dấu "—" (giá trị rỗng của hệ thống).
	 */
	protected static function cleanText($value) {
		$text = trim((string) $value);
		if ($text === '—' || $text === '-' || $text === '--') {
			return '';
		}
		return $text;
	}

	/**
	 * Chuẩn hoá ngày về yyyy-mm-dd. Hỗ trợ dd/mm/yyyy, d-m-yyyy, yyyy-mm-dd.
	 */
	protected static function normalizeDate($value) {
		$s = trim((string) $value);
		if ($s === '' || $s === '—' || $s === '-' || $s === '0000-00-00') {
			return '';
		}
		// Excel serial (số) → chuyển qua strtotime.
		if (preg_match('/^\d{1,6}(\.\d+)?$/', $s)) {
			$serial = (float) $s;
			if ($serial > 20000 && $serial < 80000) {
				$ts = strtotime('1899-12-30 +' . (int) $serial . ' days');
				if ($ts) {
					return date('Y-m-d', $ts);
				}
			}
		}
		if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $s, $m)) {
			return self::ymd($m[1], $m[2], $m[3]);
		}
		if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})/', $s, $m)) {
			return self::ymd($m[3], $m[2], $m[1]);
		}
		$ts = strtotime($s);
		if ($ts) {
			return date('Y-m-d', $ts);
		}
		return '';
	}

	protected static function ymd($year, $month, $day) {
		$year = (int) $year;
		$month = (int) $month;
		$day = (int) $day;
		if ($year < 1900 || $year > 2200 || $month < 1 || $month > 12 || $day < 1 || $day > 31) {
			return '';
		}
		return sprintf('%04d-%02d-%02d', $year, $month, $day);
	}

	protected static function pickSku(array $row) {
		foreach (array('Mã hàng', 'Ma hang', 'SKU', 'Mã sản phẩm') as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				return trim((string) $row[$key]);
			}
		}
		foreach ($row as $key => $val) {
			$fold = self::foldHeader($key);
			if (in_array($fold, array('ma_hang', 'sku', 'ma_san_pham'), true) && trim((string) $val) !== '') {
				return trim((string) $val);
			}
		}
		return '';
	}

	protected static function pickName(array $row) {
		foreach (array('Tên hàng', 'Ten hang', 'Tên sản phẩm', 'Product') as $key) {
			if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
				return trim((string) $row[$key]);
			}
		}
		foreach ($row as $key => $val) {
			$fold = self::foldHeader($key);
			if (in_array($fold, array('ten_hang', 'ten_san_pham', 'product_name', 'name'), true)
				&& trim((string) $val) !== '') {
				return trim((string) $val);
			}
		}
		return '';
	}

	protected static function num($v) {
		$v = trim((string) $v);
		if ($v === '') {
			return 0.0;
		}
		$v = str_replace(array(' ', "\xc2\xa0"), '', $v);
		$hasComma = strpos($v, ',') !== false;
		$hasDot = strpos($v, '.') !== false;
		if ($hasComma && $hasDot) {
			if (strrpos($v, ',') > strrpos($v, '.')) {
				$v = str_replace('.', '', $v);
				$v = str_replace(',', '.', $v);
			} else {
				$v = str_replace(',', '', $v);
			}
		} elseif ($hasDot && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $v)) {
			$v = str_replace('.', '', $v);
		} elseif ($hasComma && preg_match('/^-?\d{1,3}(,\d{3})+$/', $v)) {
			$v = str_replace(',', '', $v);
		} elseif ($hasComma && !$hasDot) {
			$v = str_replace(',', '.', $v);
		}
		return (float) $v;
	}

	protected static function decodeName($s) {
		$s = html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		return trim($s);
	}

	/**
	 * @param PearDatabase $db
	 * @param string $warehouseCode
	 * @param string $filePath
	 * @param bool $wipe
	 * @param int $userId
	 * @return array
	 */
	public static function import(PearDatabase $db, $warehouseCode, $filePath, $wipe = true, $userId = 0, $fileName = '') {
		$warehouseCode = trim((string) $warehouseCode);
		if ($warehouseCode === '') {
			throw new Exception('Thiếu mã kho.');
		}
		require_once 'modules/Warehouse/helpers/StockReconcileHelper.php';
		Warehouse_StockReconcile_Helper::ensureSchema($db);
		$whRs = $db->pquery(
			'SELECT code, name FROM vtiger_warehouse WHERE code = ? AND deleted = 0 LIMIT 1',
			array($warehouseCode)
		);
		if (!$whRs || $db->num_rows($whRs) === 0) {
			throw new Exception('Không tìm thấy kho: ' . $warehouseCode);
		}
		$whName = self::decodeName($db->query_result($whRs, 0, 'name'));

		$rows = self::parseAssocRows($filePath);
		if (empty($rows)) {
			throw new Exception('File Excel không có dòng dữ liệu.');
		}

		// Catalog: key = SKU không phân biệt hoa/thường (mb_strtolower hạ được chữ Đ/đ).
		$catalog = array();
		$catalogExact = array();
		$crs = $db->pquery(
			'SELECT ps.productsservicesid AS id, ps.sku, ps.productsservicesname AS name, IFNULL(ps.price, 0) AS price
			 FROM vtiger_productsservices ps
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = ps.productsservicesid AND ce.deleted = 0
			 WHERE IFNULL(ps.sku, \'\') <> \'\'',
			array()
		);
		while ($crs && ($row = $db->fetchByAssoc($crs))) {
			$sku = trim((string) $row['sku']);
			if ($sku === '') {
				continue;
			}
			$catalogExact[$sku] = array(
				'id' => (int) $row['id'],
				'name' => self::decodeName($row['name']),
				'price' => (float) $row['price'],
			);
			$key = mb_strtolower($sku, 'UTF-8');
			if (!isset($catalog[$key])) {
				$catalog[$key] = $catalogExact[$sku];
			}
			// Lưu SKU chuẩn của Hàng hoá (đúng casing) để ghi tồn & đối soát khớp.
			$catalog[$key]['sku'] = $sku;
		}

		// Batch (đợt import) + snapshot tồn TRƯỚC để dựng bảng đối soát.
		$batchId = Warehouse_StockReconcile_Helper::createBatch(
			$db,
			$warehouseCode,
			(string) $fileName,
			'',
			(int) $userId
		);
		$qtyBefore = Warehouse_StockReconcile_Helper::snapshotBySku($db, $warehouseCode);

		if ($wipe) {
			$db->pquery('DELETE FROM vtiger_warehouse_stock WHERE warehouse_id = ?', array($warehouseCode));
		}

		$stats = array(
			'excel' => 0,
			'matched' => 0,
			'created_sku' => 0,
			'missing_sku' => 0,
			'skipped_unknown_sku' => 0,
			'updated' => 0,
			'inserted' => 0,
			'merged' => 0,
			'skipped_empty_sku' => 0,
		);
		$missing = array();
		$unknown = array();
		$now = date('Y-m-d H:i:s');

		// Gom dòng theo SKU + Lô: 2 dòng cùng SKU + cùng Lô trong file
		// ⇒ cộng dồn thành 1 dòng tồn (tránh ghi đè nhau ở DB).
		$groups = array();
		$groupOrder = array();
		foreach ($rows as $row) {
			$stats['excel']++;
			$sku = self::pickSku($row);
			if ($sku === '') {
				$stats['skipped_empty_sku']++;
				continue;
			}
			$lineLot = self::pickLot($row);
			if ($lineLot === '') {
				$lineLot = self::DEFAULT_LOT;
			}
			$lineExpiry = self::pickExpiry($row);
			$lineLocation = self::pickLocation($row);
			$linePrice = self::pickPrice($row);
			$lineUnit = self::pickUnit($row);
			$lineName = self::pickName($row);
			$lineQty = self::pickQty($row);

			$groupKey = $sku . "\x01" . $lineLot;
			if (!isset($groups[$groupKey])) {
				$groups[$groupKey] = array(
					'sku' => $sku,
					'lot' => $lineLot,
					'qty' => 0.0,
					'name' => '',
					'expiry' => '',
					'location' => '',
					'price' => 0.0,
					'unit' => '',
					'rows' => 0,
				);
				$groupOrder[] = $groupKey;
			}
			$groups[$groupKey]['qty'] += $lineQty;
			$groups[$groupKey]['rows']++;
			if ($groups[$groupKey]['name'] === '') {
				$groups[$groupKey]['name'] = $lineName;
			}
			if ($groups[$groupKey]['expiry'] === '') {
				$groups[$groupKey]['expiry'] = $lineExpiry;
			}
			if ($groups[$groupKey]['location'] === '') {
				$groups[$groupKey]['location'] = $lineLocation;
			}
			if ($groups[$groupKey]['price'] <= 0) {
				$groups[$groupKey]['price'] = $linePrice;
			}
			if ($groups[$groupKey]['unit'] === '') {
				$groups[$groupKey]['unit'] = $lineUnit;
			}
		}

		foreach ($groupOrder as $groupKey) {
			$line = $groups[$groupKey];
			$sku = $line['sku'];
			$qty = $line['qty'];
			$excelName = $line['name'];
			$rowLot = $line['lot'];
			$rowExpiry = $line['expiry'];
			$rowLocation = $line['location'];
			$rowPrice = $line['price'];
			$rowUnit = $line['unit'];
			if ($line['rows'] > 1) {
				$stats['merged']++;
			}

			$skuKey = mb_strtolower($sku, 'UTF-8');
			if (!isset($catalog[$skuKey])) {
				// SKU chưa có trong Hàng hoá → KHÔNG tạo mới, KHÔNG nhập tồn.
				// Chỉ ghi cảnh báo để người dùng xử lý (tạo hàng hoá trước rồi import lại).
				$stats['skipped_unknown_sku']++;
				if (!isset($unknown[$sku])) {
					$unknown[$sku] = array(
						'sku' => $sku,
						'name' => $excelName,
						'rows' => 0,
					);
				}
				$unknown[$sku]['rows']++;
				continue;
			}

			$stats['matched']++;
			$catItem = $catalog[$skuKey];
			$pid = $catItem['id'];
			$name = $catItem['name'] !== '' ? $catItem['name'] : $excelName;
			$price = $rowPrice > 0 ? $rowPrice : $catItem['price'];
			// Ghi tồn theo SKU chuẩn của Hàng hoá để đối soát khớp.
			$stockSku = $catItem['sku'] !== '' ? $catItem['sku'] : $sku;
			$key = $warehouseCode . '|' . $stockSku . '|' . $rowLot;

			if (!$wipe) {
				self::deleteConflictingStockRows($db, $warehouseCode, $key, $stockSku, $pid);
			}

			$wrote = self::writeStockRow(
				$db,
				$key,
				$pid,
				$stockSku,
				$name,
				$qty,
				$price,
				$warehouseCode,
				$whName,
				$now,
				(int) $userId,
				$rowExpiry,
				$rowLocation
			);
			if ($wrote === 'updated') {
				$stats['updated']++;
			} else {
				$stats['inserted']++;
			}
		}

		self::syncProductOnHand($db);

		// Snapshot SAU import → lưu vào batch để dựng bảng đối soát.
		$qtyAfter = Warehouse_StockReconcile_Helper::snapshotBySku($db, $warehouseCode);
		$batchItems = array();
		$skus = array_keys($qtyAfter);
		foreach ($qtyBefore as $sku => $before) {
			if (!in_array($sku, $skus, true)) {
				$skus[] = $sku;
			}
		}
		foreach ($skus as $sku) {
			$before = isset($qtyBefore[$sku]) ? $qtyBefore[$sku] : null;
			$after = isset($qtyAfter[$sku]) ? $qtyAfter[$sku] : null;
			if ($before === null && $after === null) {
				continue;
			}
			$src = $before !== null ? $before : $after;
			$batchItems[] = array(
				'sku' => $sku,
				'name' => $src['name'],
				'productid' => $src['productid'],
				'qty_before' => $before !== null ? $before['qty'] : 0.0,
				'qty_after' => $after !== null ? $after['qty'] : 0.0,
			);
		}
		Warehouse_StockReconcile_Helper::saveBatchItems($db, $batchId, $batchItems);

		$unknownList = array_values($unknown);

		return array(
			'stats' => $stats,
			'missing' => $missing,
			'unknown_sku' => $unknownList,
			'unknown_sku_count' => count($unknownList),
			'batchid' => (int) $batchId,
			'warehouse' => $warehouseCode,
			'warehouse_name' => $whName,
			'wipe' => (bool) $wipe,
		);
	}

	protected static function tableColumnExists(PearDatabase $db, $table, $column) {
		$rs = $db->pquery('SHOW COLUMNS FROM `' . $table . '` LIKE ?', array($column));
		return ($rs && $db->num_rows($rs) > 0);
	}

	/**
	 * Copy SUM tồn kho lên hàng hoá (stock / qtyinstock) để list + xuất file trùng kho.
	 */
	public static function syncCatalogOnHand(PearDatabase $db = null) {
		if (!$db) {
			$db = PearDatabase::getInstance();
		}
		self::syncProductOnHand($db);
	}

	/**
	 * Ensure Kho trung tâm exists (code WH-001).
	 * @return array{code:string,name:string}
	 */
	public static function ensureCentralWarehouse(PearDatabase $db = null) {
		if (!$db) {
			$db = PearDatabase::getInstance();
		}
		require_once 'modules/GoodsReceipt/helpers/WorkflowSetup.php';
		require_once 'modules/Warehouse/helpers/WorkflowSetup.php';
		GoodsReceipt_WorkflowSetup_Helper::ensureSchema($db);
		Warehouse_WorkflowSetup_Helper::runAll();

		$code = 'WH-001';
		$rs = $db->pquery(
			'SELECT code, name FROM vtiger_warehouse WHERE code = ? AND deleted = 0 LIMIT 1',
			array($code)
		);
		if ($rs && $db->num_rows($rs) > 0) {
			return array(
				'code' => (string) $db->query_result($rs, 0, 'code'),
				'name' => self::decodeName($db->query_result($rs, 0, 'name')),
			);
		}

		require_once 'modules/Warehouse/data/WhMgmtSeedData.php';
		$row = null;
		foreach (Warehouse_WhMgmtSeedData::warehouses() as $w) {
			if (isset($w['code']) && $w['code'] === $code) {
				$row = $w;
				break;
			}
		}
		if (!$row) {
			$row = array(
				'code' => $code,
				'name' => 'Kho trung tâm',
				'type' => 'central',
				'address' => '',
				'manager' => '',
				'status' => 'active',
				'created_at' => date('Y-m-d H:i:s'),
			);
		}
		$id = (int) $db->getUniqueID('vtiger_warehouse');
		$now = date('Y-m-d H:i:s');
		$db->pquery(
			'INSERT INTO vtiger_warehouse
			 (warehouseid, code, name, type, address, manager, status, createdtime, updatedtime, deleted)
			 VALUES (?,?,?,?,?,?,?,?,?,0)',
			array(
				$id,
				$row['code'],
				$row['name'],
				isset($row['type']) ? $row['type'] : 'central',
				isset($row['address']) ? $row['address'] : '',
				isset($row['manager']) ? $row['manager'] : '',
				isset($row['status']) ? $row['status'] : 'active',
				isset($row['created_at']) ? $row['created_at'] : $now,
				$now,
			)
		);
		return array('code' => $code, 'name' => (string) $row['name']);
	}

	/**
	 * Upsert on-hand qty for one SKU on a warehouse (canonical lot —).
	 */
	public static function upsertSkuQty(
		PearDatabase $db,
		$warehouseCode,
		$productId,
		$sku,
		$name,
		$qty,
		$price,
		$userId = 0
	) {
		$warehouseCode = trim((string) $warehouseCode);
		$sku = trim((string) $sku);
		$productId = (int) $productId;
		if ($warehouseCode === '' || $sku === '' || $productId <= 0) {
			return false;
		}
		require_once 'modules/Warehouse/helpers/WorkflowSetup.php';
		require_once 'modules/GoodsReceipt/helpers/WorkflowSetup.php';
		GoodsReceipt_WorkflowSetup_Helper::ensureWarehouseStockExtendedColumns($db);
		Warehouse_WorkflowSetup_Helper::ensureLinkedColumns($db);
		$wh = $db->pquery(
			'SELECT name FROM vtiger_warehouse WHERE code = ? AND deleted = 0 LIMIT 1',
			array($warehouseCode)
		);
		$whName = ($wh && $db->num_rows($wh) > 0)
			? self::decodeName($db->query_result($wh, 0, 'name'))
			: $warehouseCode;
		$lot = self::DEFAULT_LOT;
		$key = $warehouseCode . '|' . $sku . '|' . $lot;
		$now = date('Y-m-d H:i:s');
		$qty = (float) $qty;
		$price = (float) $price;
		$name = trim((string) $name);
		if ($name === '') {
			$name = $sku;
		}

		self::deleteConflictingStockRows($db, $warehouseCode, $key, $sku, $productId);
		self::writeStockRow(
			$db,
			$key,
			$productId,
			$sku,
			$name,
			$qty,
			$price,
			$warehouseCode,
			$whName,
			$now,
			(int) $userId
		);
		return true;
	}

	protected static function likeLiteral($value) {
		return str_replace(
			array('!', '%', '_'),
			array('!!', '!%', '!_'),
			(string) $value
		);
	}

	protected static function deleteConflictingStockRows(PearDatabase $db, $warehouseCode, $key, $sku, $productId) {
		// Chỉ xoá dòng trùng đúng SKU + LÔ (product_key khác format cũ).
		// Không xoá các lô khác của cùng SKU — mỗi lô là 1 dòng tồn riêng.
		$lot = '';
		$parts = explode('|', (string) $key);
		if (count($parts) >= 3) {
			$lot = trim((string) $parts[2]);
		}
		$likeKey = $warehouseCode . '|' . self::likeLiteral($sku) . '|' . self::likeLiteral($lot);
		$db->pquery(
			'DELETE FROM vtiger_warehouse_stock
			 WHERE warehouse_id = ? AND product_key <> ?
			   AND product_key LIKE ? ESCAPE \'!\'',
			array(
				$warehouseCode,
				$key,
				$likeKey,
			)
		);
	}

	/**
	 * Next stockid that is not already used. getUniqueID can return 0 / a reused id
	 * when vtiger_warehouse_stock_seq is empty or behind MAX(stockid).
	 */
	protected static function allocateStockId(PearDatabase $db) {
		$max = 0;
		$rs = $db->pquery('SELECT IFNULL(MAX(stockid), 0) AS m FROM vtiger_warehouse_stock', array());
		if ($rs && $db->num_rows($rs) > 0) {
			$max = (int) $db->query_result($rs, 0, 'm');
		}
		$sid = 0;
		try {
			$sid = (int) $db->getUniqueID('vtiger_warehouse_stock');
		} catch (Exception $ex) {
			$sid = 0;
		}
		if ($sid <= $max) {
			$sid = $max + 1;
		}
		if ($sid <= 0) {
			$sid = 1;
		}
		$db->pquery(
			'CREATE TABLE IF NOT EXISTS vtiger_warehouse_stock_seq (id INT NOT NULL) ENGINE=InnoDB',
			array()
		);
		$seq = $db->pquery('SELECT id FROM vtiger_warehouse_stock_seq LIMIT 1', array());
		if (!$seq || $db->num_rows($seq) === 0) {
			$db->pquery('INSERT INTO vtiger_warehouse_stock_seq (id) VALUES (?)', array($sid));
		} else {
			$cur = (int) $db->query_result($seq, 0, 'id');
			if ($cur < $sid) {
				$db->pquery('UPDATE vtiger_warehouse_stock_seq SET id = ?', array($sid));
			}
		}
		return $sid;
	}

	protected static function uniqueStockCode(PearDatabase $db, $stockId) {
		$code = 'STK-' . str_pad((string) $stockId, 4, '0', STR_PAD_LEFT);
		for ($n = 0; $n < 8; $n++) {
			$clash = $db->pquery(
				'SELECT stockid FROM vtiger_warehouse_stock WHERE code = ? LIMIT 1',
				array($code)
			);
			if (!$clash || $db->num_rows($clash) === 0) {
				return $code;
			}
			$code = 'STK-' . $stockId . ($n + 1);
		}
		return 'STK-' . $stockId . '-' . str_replace('.', '', uniqid('', true));
	}

	/**
	 * @return string updated|inserted
	 */
	protected static function writeStockRow(
		PearDatabase $db,
		$key,
		$productId,
		$sku,
		$name,
		$qty,
		$price,
		$warehouseCode,
		$whName,
		$now,
		$userId,
		$expiry = '',
		$location = ''
	) {
		$expiry = trim((string) $expiry);
		$location = trim((string) $location);
		$find = $db->pquery(
			'SELECT stockid FROM vtiger_warehouse_stock WHERE product_key = ? LIMIT 1',
			array($key)
		);
		if ($find && $db->num_rows($find) > 0) {
			$sid = (int) $db->query_result($find, 0, 'stockid');
			$ok = $db->pquery(
				'UPDATE vtiger_warehouse_stock
				 SET productid = ?, product_name = ?, quantity = ?,
				     last_price = CASE WHEN ? > 0 THEN ? ELSE last_price END,
				     warehouse_name = ?,
				     expired_date = CASE WHEN ? <> \'\' THEN ? ELSE expired_date END,
				     storage_location = CASE WHEN ? <> \'\' THEN ? ELSE storage_location END,
				     updatedtime = ?, updatedby = ?
				 WHERE stockid = ?',
				array(
					$productId,
					$name,
					$qty,
					(float) $price,
					(float) $price,
					$whName,
					$expiry,
					$expiry,
					$location,
					$location,
					$now,
					(int) $userId,
					$sid,
				)
			);
			if (!$ok) {
				throw new Exception('Không cập nhật được tồn kho ' . $sku);
			}
			return 'updated';
		}

		$lastError = '';
		for ($attempt = 0; $attempt < 5; $attempt++) {
			$sid = self::allocateStockId($db);
			$code = self::uniqueStockCode($db, $sid);
			$ok = $db->pquery(
				'INSERT INTO vtiger_warehouse_stock
				 (stockid, code, product_key, productid, product_name, quantity, last_price,
				  warehouse_id, warehouse_name, shrinkage_qty, expired_date, storage_location,
				  createdtime, updatedtime, updatedby)
				 VALUES (?,?,?,?,?,?,?,?,?,0,?,?,?,?,?)',
				array(
					$sid,
					$code,
					$key,
					$productId,
					$name,
					$qty,
					$price,
					$warehouseCode,
					$whName,
					$expiry !== '' ? $expiry : null,
					$location !== '' ? $location : null,
					$now,
					$now,
					(int) $userId,
				)
			);
			if ($ok) {
				return 'inserted';
			}
			$lastError = '';
			if (isset($db->database) && is_object($db->database) && method_exists($db->database, 'ErrorMsg')) {
				$lastError = (string) $db->database->ErrorMsg();
			}
			$again = $db->pquery(
				'SELECT stockid FROM vtiger_warehouse_stock WHERE product_key = ? LIMIT 1',
				array($key)
			);
			if ($again && $db->num_rows($again) > 0) {
				$sid = (int) $db->query_result($again, 0, 'stockid');
				$upd = $db->pquery(
					'UPDATE vtiger_warehouse_stock
					 SET productid = ?, product_name = ?, quantity = ?,
					     last_price = CASE WHEN ? > 0 THEN ? ELSE last_price END,
					     warehouse_name = ?,
					     expired_date = CASE WHEN ? <> \'\' THEN ? ELSE expired_date END,
					     storage_location = CASE WHEN ? <> \'\' THEN ? ELSE storage_location END,
					     updatedtime = ?, updatedby = ?
					 WHERE stockid = ?',
					array(
						$productId,
						$name,
						$qty,
						(float) $price,
						(float) $price,
						$whName,
						$expiry,
						$expiry,
						$location,
						$location,
						$now,
						(int) $userId,
						$sid,
					)
				);
				if ($upd) {
					return 'updated';
				}
			}
		}
		$suffix = $lastError !== '' ? ': ' . $lastError : '';
		throw new Exception('Không ghi được tồn kho ' . $sku . $suffix);
	}

	protected static function syncProductOnHand(PearDatabase $db) {
		$hasStock = self::tableColumnExists($db, 'vtiger_productsservices', 'stock');
		$hasQty = self::tableColumnExists($db, 'vtiger_productsservices', 'qtyinstock');
		if (!$hasStock && !$hasQty) {
			return;
		}
		$sets = array();
		if ($hasStock) {
			$sets[] = 'ps.stock = IFNULL(s.qty, 0)';
		}
		if ($hasQty) {
			$sets[] = 'ps.qtyinstock = IFNULL(s.qty, 0)';
		}
		$db->pquery(
			'UPDATE vtiger_productsservices ps
			 LEFT JOIN (
				SELECT productid,
					SUM(GREATEST(IFNULL(quantity,0) - IFNULL(shrinkage_qty,0), 0)) AS qty
				FROM vtiger_warehouse_stock
				GROUP BY productid
			 ) s ON s.productid = ps.productsservicesid
			 SET ' . implode(', ', $sets),
			array()
		);
	}
}
