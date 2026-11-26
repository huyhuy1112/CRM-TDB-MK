<?php
/*+***********************************************************************************
 * Đẩy báo cáo Tồn kho (Xuất – Nhập – Tồn) lên Google Sheets.
 *
 * Chiến lược: UPSERT theo khoá "SKU|LÔ|HSD" → chạy nhiều lần không sinh dòng trùng.
 * Mỗi kho 1 tab riêng, tên tab lấy theo TÊN kho (bỏ dấu tiếng Việt).
 *
 * Dùng chung Service Account với tính năng import Google Sheet (chỉ cần share
 * sheet đích quyền Editor).
 *
 * @date 2026-11-19
 *************************************************************************************/

require_once 'modules/Leads/models/SheetImportService.php';

class Warehouse_StockSheetExport_Helper {

	/** Header cố định của báo cáo (14 cột). */
	public static function headers() {
		return array(
			'SKU', 'Tên hàng', 'Lô', 'HSD', 'Dự kiến hết', 'Giá', 'Vị trí', 'ĐVT',
			'Tồn đầu', 'Nhập', 'Xuất', 'Tồn cuối', 'Kho', 'Cập nhật lúc',
		);
	}

	/** Khoá upsert: SKU|LÔ|HSD (chuẩn hoá) — ổn định giữa các lần chạy. */
	public static function rowKey(array $row) {
		return self::normKey($row['sku'] ?? '') . '|'
			. self::normKey($row['lot'] ?? '') . '|'
			. trim((string)($row['expiry'] ?? ''));
	}

	protected static function normKey($value) {
		$raw = trim((string)$value);
		// mb_strtoupper xử lý đúng ký tự tiếng Việt ("Kho trung tâm" → "KHO TRUNG TÂM");
		// strtoupper của PHP chỉ upper ASCII nên "â" bị giữ nguyên → khoá lệch.
		if (function_exists('mb_strtoupper')) {
			$up = mb_strtoupper($raw, 'UTF-8');
			if (is_string($up)) {
				return $up;
			}
		}
		return strtoupper($raw);
	}

	/**
	 * Khoá upsert có kèm tên kho: SKU|LÔ|HSD|KHO.
	 *
	 * Dùng khi nhiều kho dùng CHUNG 1 tab (mẫu tên cố định không chứa {NAME}).
	 * Nếu không có phần kho, dữ liệu của kho A sẽ đè lên kho B.
	 */
	public static function rowKeyWithWarehouse(array $row, array $warehouse) {
		$wh = trim((string)($warehouse['name'] ?? ''));
		if ($wh === '') {
			$wh = trim((string)($warehouse['code'] ?? ($warehouse['id'] ?? '')));
		}
		return self::rowKey($row) . '|' . self::normKey($wh);
	}

	/**
	 * Tên tab theo TÊN kho: "Kho Chính" → TonKho_KhoChinh
	 *
	 * Quy tắc mẫu tên (pattern):
	 *   - Có "{NAME}"  → thay bằng tên kho đã bỏ dấu  (vd TonKho_{NAME})
	 *   - Không có     → dùng NGUYÊN VĂN mẫu, KHÔNG gắn hậu tố
	 *     (vd "Sheet1" → đúng tab "Sheet1" của bạn, không phải "Sheet1_KhoChinh")
	 *
	 * @param array $warehouse row từ Warehouse_WhMgmtService::listWarehouses()
	 * @param string $pattern   mẫu tab, {NAME} = tên kho đã bỏ dấu
	 */
	public static function tabNameFor(array $warehouse, $pattern = 'TonKho_{NAME}') {
		$pattern = trim((string)$pattern);
		if ($pattern === '') {
			$pattern = 'TonKho_{NAME}';
		}
		$name = trim((string)($warehouse['name'] ?? ''));
		if ($name === '') {
			$name = trim((string)($warehouse['code'] ?? ($warehouse['id'] ?? 'KHO')));
		}
		$slug = self::slugName($name);
		if ($slug === '') {
			$slug = 'Kho';
		}
		if (strpos($pattern, '{NAME}') === false) {
			// Mẫu cố định → dùng đúng tên người dùng nhập. Nếu nhiều kho dùng
			// chung 1 tab thì khoá upsert sẽ kèm cả tên kho (xem rowKeyWithWarehouse).
			return $pattern;
		}
		return str_replace('{NAME}', $slug, $pattern);
	}

	/**
	 * Mẫu tên có dùng chung 1 tab cho nhiều kho hay không?
	 * (Không chứa {NAME} → tất cả kho dùng chung tab → khoá upsert phải kèm tên kho)
	 */
	public static function isSharedTabPattern($pattern) {
		return strpos(trim((string)$pattern), '{NAME}') === false;
	}

	/** Bỏ dấu tiếng Việt + gộp chữ cái đầu mừi từ: "kho miền nam" → "KhoMienNam".
	 *
	 * QUAN TRỌNG: container production KHÔNG có extension intl (Normalizer không tồn tại),
	 * nên phải có bảng tra dấu thủ công làm fallback — nếu không, các ký tự có dấu
	 * sẽ bị xoá mất (ví dụ "Kho Chính" → "KhoChNh").
	 */
	public static function slugName($raw) {
		$raw = trim((string)$raw);
		if ($raw === '') {
			return '';
		}
		// 1) Tách dấu: Unicode NFD → bỏ dấu kết hợp (chỉ khi có intl).
		$hasNormalizer = class_exists('Normalizer') && method_exists('Normalizer', 'normalize');
		if ($hasNormalizer) {
			try {
				$normalized = Normalizer::normalize($raw, Normalizer::FORM_D);
				if ($normalized !== false && is_string($normalized)) {
					$raw = $normalized;
				}
			} catch (Throwable $e) {
				$hasNormalizer = false;
			}
		}
		if ($hasNormalizer) {
			$raw = preg_replace('/\p{Mn}/u', '', $raw);
		} else {
			// Fallback: tra bảng dấu tiếng Việt thủ công.
			$raw = strtr($raw, self::vietnameseAccentMap());
		}
		// 2) Ký tự đặc biệt của tiếng Việt.
		$raw = str_replace(array('đ', 'Đ'), 'd', $raw);
		// 3) Chỉ giữ chữ/số (ASCII sau khi bỏ dấu), tách từ bằng dấu cách.
		$raw = preg_replace('/[^A-Za-z0-9]+/u', ' ', $raw);
		$raw = trim(preg_replace('/\s+/u', ' ', (string)$raw));
		if ($raw === '') {
			return '';
		}
		// 4) CamelCase: viết hoa chữ cái đầu mỗi từ.
		$parts = explode(' ', $raw);
		$out = '';
		foreach ($parts as $p) {
			$out .= ucfirst(strtolower($p));
		}
		return $out;
	}

	/**
	 * Bảng tra dấu tiếng Việt (dùng khi không có extension intl).
	 * @return array<string,string>
	 */
	protected static function vietnameseAccentMap() {
		static $map = null;
		if ($map !== null) {
			return $map;
		}
		$lower = array(
			'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
			'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
			'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
			'â' => 'a', 'ă' => 'a',
			'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
			'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
			'ê' => 'e',
			'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
			'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
			'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
			'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
			'ô' => 'o', 'ơ' => 'o',
			'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
			'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
			'ư' => 'u',
			'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
			'đ' => 'd',
		);
		$map = array();
		foreach ($lower as $ch => $plain) {
			$map[$ch] = $plain;
			$map[mb_strtoupper($ch, 'UTF-8')] = strtoupper($plain);
		}
		return $map;
	}

	/**
	 * Chuẩn hoá rows đầu vào về dạng assoc (sku/name/lot/...).
	 *
	 * Chấp nhận 2 dạng:
	 *   - assoc  : array('sku'=>..,'name'=>..,'lot'=>..,...)  ← UI gửi lên
	 *   - matrix : array(0=>'SKU', 1=>'Tên hàng', ...)       ← đã build 14 cột
	 *
	 * @param array $rows
	 * @return array<int,array<string,mixed>>
	 */
	public static function normalizeRows(array $rows) {
		$assocKeys = array('sku', 'name', 'lot', 'expiry', 'price', 'location', 'unit',
			'reconBefore', 'reconIn', 'reconOut', 'qty', 'stockoutLabel');
		$out = array();
		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			// Đã là assoc?
			$isAssoc = false;
			foreach (array('sku', 'name', 'lot') as $k) {
				if (array_key_exists($k, $row)) {
					$isAssoc = true;
					break;
				}
			}
			if ($isAssoc) {
				$out[] = $row;
				continue;
			}
			// Dạng matrix 14 cột → chuyển ngược lại assoc.
			$out[] = array(
				'sku' => (string)($row[0] ?? ''),
				'name' => (string)($row[1] ?? ''),
				'lot' => (string)($row[2] ?? ''),
				'expiry' => (string)($row[3] ?? ''),
				'stockoutLabel' => (string)($row[4] ?? ''),
				'price' => (float)($row[5] ?? 0),
				'location' => (string)($row[6] ?? ''),
				'unit' => (string)($row[7] ?? ''),
				'reconBefore' => (float)($row[8] ?? 0),
				'reconIn' => (float)($row[9] ?? 0),
				'reconOut' => (float)($row[10] ?? 0),
				'qty' => (float)($row[11] ?? 0),
			);
		}
		return $out;
	}

	/**
	 * Dựng mảng 2 chiều từ stock rows (đã lọc ở UI).
	 * @param array $stockRows các dòng tồn (mảng assoc)
	 * @param array $warehouse  thông tin kho
	 * @return array<int,array<int,mixed>>
	 */
	public static function buildRows(array $stockRows, array $warehouse) {
		$whName = trim((string)($warehouse['name'] ?? ''));
		$now = date('d/m/Y H:i');
		$out = array();
		foreach ($stockRows as $s) {
			if (!is_array($s)) {
				continue;
			}
			$out[] = array(
				(string)($s['sku'] ?? ''),
				(string)($s['name'] ?? ''),
				(string)($s['lot'] ?? ''),
				(string)($s['expiry'] ?? ''),
				(string)($s['stockoutLabel'] ?? ''),
				(float)($s['price'] ?? 0),
				(string)($s['location'] ?? ''),
				(string)($s['unit'] ?? ''),
				(float)($s['reconBefore'] ?? 0),
				(float)($s['reconIn'] ?? 0),
				(float)($s['reconOut'] ?? 0),
				(float)($s['qty'] ?? 0),
				$whName,
				$now,
			);
		}
		return $out;
	}

	/**
	 * Đẩy báo cáo tồn kho lên 1 tab của spreadsheet (upsert).
	 *
	 * @param PearDatabase $db
	 * @param array $opts {
	 *   @string spreadsheet_id  Spreadsheet đích
	 *   @string tab             Tên tab đích
	 *   @array  rows            Mảng dòng dữ liệu (assoc) đã lọc
	 *   @string keyPattern      Mẫu tên tab (nếu tab rỗng)
	 *   @array  warehouse       Thông tin kho (dùng khi tự sinh tab)
	 * }
	 * @return array
	 */
	public static function push(PearDatabase $db, array $opts) {
		$sa = trim((string)Leads_SheetImportService::getSetting('service_account_json', ''));
		if ($sa === '') {
			throw new Exception('Chưa cấu hình Service Account Google Sheets (Cài đặt khác → Tích hợp hệ thống → Google Sheet).');
		}
		$sheetId = trim((string)($opts['spreadsheet_id'] ?? ''));
		if ($sheetId === '') {
			throw new Exception('Chưa cấu hình Spreadsheet ID đích cho báo cáo.');
		}
		$rows = isset($opts['rows']) && is_array($opts['rows']) ? $opts['rows'] : array();
		$warehouse = isset($opts['warehouse']) && is_array($opts['warehouse']) ? $opts['warehouse'] : array();
		$tab = trim((string)($opts['tab'] ?? ''));
		if ($tab === '') {
			$tab = self::tabNameFor(
				$warehouse,
				(string)($opts['keyPattern'] ?? 'TonKho_{NAME}')
			);
		}
		if (!$rows) {
			return array(
				'success' => true,
				'updated' => 0,
				'appended' => 0,
				'total' => 0,
				'tab' => $tab,
				'message' => 'Không có dòng nào để đẩy.',
			);
		}

		// 1) Chuẩn hoá rows về dạng assoc, rồi build thành 14 cột đúng thứ tự header.
		//    (UI gửi rows dạng assoc: sku/name/lot/expiry/... — KHÔNG được gửi thẳng
		//     lên Google Sheets vì sẽ ra lỗi "Unknown name sku".)
		$assocRows = self::normalizeRows($rows);
		$matrixRows = self::buildRows($assocRows, $warehouse);

		// 2) Metadata tab — tạo tab nếu chưa tồn tại
		$sheets = Leads_SheetImportService::fetchSpreadsheetSheets($sheetId, $sa);
		if (!isset($sheets[$tab])) {
			Leads_SheetImportService::sheetsBatchUpdate($sheetId, array(array(
				'addSheet' => array('properties' => array('title' => $tab)),
			)), $sa);
			$sheets = Leads_SheetImportService::fetchSpreadsheetSheets($sheetId, $sa);
		}
		$sheetIdNum = isset($sheets[$tab]['sheetId']) ? (int)$sheets[$tab]['sheetId'] : null;
		// LƯU Ý: tab đầu tiên của 1 spreadsheet có sheetId = 0 (hợp lệ!).
		// Vì vậy chỉ coi là lỗi khi KHÔNG tìm thấy tab trong danh sách.
		if ($sheetIdNum === null || !isset($sheets[$tab])) {
			throw new Exception('Không lấy được sheetId của tab "' . $tab . '".');
		}

		// 3) Đọc sheet hiện tại → map khoá => rowIndex (0-based)
		//    Nếu mẫu tên tab KHÔNG chứa {NAME} → nhiều kho dùng chung 1 tab,
		//    khoá upsert phải kèm tên kho để không đè dữ liệu lên nhau.
		$sharedTab = self::isSharedTabPattern($opts['keyPattern'] ?? 'TonKho_{NAME}');
		$existing = self::readExisting($sheetId, $tab, $sa, $sharedTab ? $warehouse : null);

		// 4) Tách dòng cần update / dòng mới
		$updates = array();
		$appends = array();
		foreach ($assocRows as $idx => $row) {
			$key = $sharedTab ? self::rowKeyWithWarehouse($row, $warehouse) : self::rowKey($row);
			// $existing có cấu trúc ['hasHeader'=>bool, 'byKey'=>[key=>rowIndex]]
			if (isset($existing['byKey'][$key])) {
				$updates[] = array('rowIndex' => (int)$existing['byKey'][$key], 'values' => $matrixRows[$idx]);
			} else {
				$appends[] = $matrixRows[$idx];
			}
		}

		// 5) Ghi header nếu sheet chưa có header chuẩn
		if (empty($existing['hasHeader'])) {
			self::writeHeader($sheetId, $tab, $sa);
		}

		// 6) batchUpdate cho các dòng đã tồn tại (1 request)
		$updated = 0;
		if ($updates) {
			self::batchUpdateRows($sheetId, $sheetIdNum, $updates, $sa);
			$updated = count($updates);
		}

		// 7) Append dòng mới (1 request)
		$appended = 0;
		if ($appends) {
			Leads_SheetImportService::sheetsAppendValues($sheetId, $tab, $appends, $sa);
			$appended = count($appends);
		}

		return array(
			'success' => true,
			'updated' => $updated,
			'appended' => $appended,
			'total' => count($rows),
			'tab' => $tab,
			'message' => sprintf(
				'Đã đẩy %d dòng lên tab "%s" (thêm %d, cập nhật %d).',
				count($rows), $tab, $appended, $updated
			),
		);
	}

	/**
	 * Đọc nội dung tab → ['hasHeader' => bool, 'byKey' => [key => rowIndex 0-based]]
	 *
	 * @param array|null $warehouse nếu khác null → khoá kèm tên kho (tab dùng chung nhiều kho)
	 */
	protected static function readExisting($sheetId, $tab, $sa, array $warehouse = null) {
		$values = Leads_SheetImportService::fetchSheetValues($sheetId, $tab, $sa);
		$out = array('hasHeader' => false, 'byKey' => array());
		if (!is_array($values) || !$values) {
			return $out;
		}
		$header = array();
		foreach (array_values($values[0]) as $cell) {
			$header[] = trim((string)$cell);
		}
		$iSku = array_search('SKU', $header, true);
		$iLot = array_search('Lô', $header, true);
		$iHsd = array_search('HSD', $header, true);
		$iWh = array_search('Kho', $header, true);
		if ($iSku === false) {
			// Chưa có header đúng chuẩn → coi như sheet trống (sẽ ghi header).
			return $out;
		}
		$out['hasHeader'] = true;
		foreach ($values as $i => $row) {
			if ($i === 0) {
				continue;
			}
			$get = function ($idx) use ($row) {
				return ($idx !== false && isset($row[$idx])) ? (string)$row[$idx] : '';
			};
			$key = self::normKey($get($iSku)) . '|' . self::normKey($get($iLot)) . '|' . trim($get($iHsd));
			if ($key === '||') {
				continue;
			}
			if ($warehouse !== null) {
				// Tab dùng chung nhiều kho → khoá kèm tên kho đọc từ cột "Kho".
				$key .= '|' . self::normKey($get($iWh));
			}
			if (!isset($out['byKey'][$key])) {
				$out['byKey'][$key] = $i;
			}
		}
		return $out;
	}

	/** Ghi header ở dòng 0. */
	protected static function writeHeader($sheetId, $tab, $sa) {
		$n = count(self::headers());
		$range = $tab . '!A1:' . self::colLetter($n) . '1';
		Leads_SheetImportService::sheetsUpdateValues($sheetId, $range, array(self::headers()), $sa);
	}

	/**
	 * 1 request batchUpdate cho toàn bộ dòng cần sửa.
	 * @param array $updates [{rowIndex, values}]
	 */
	protected static function batchUpdateRows($spreadsheetId, $sheetIdNum, array $updates, $sa) {
		$nCols = count(self::headers());
		$requests = array();
		foreach ($updates as $u) {
			$cells = array();
			$vals = array_slice($u['values'], 0, $nCols);
			foreach ($vals as $v) {
				$cells[] = array('userEnteredValue' => array('stringValue' => (string)$v));
			}
			$requests[] = array(
				'updateCells' => array(
					'start' => array(
						'sheetId' => $sheetIdNum,
						'rowIndex' => (int)$u['rowIndex'],
						'columnIndex' => 0,
					),
					'rows' => array(array('values' => $cells)),
					'fields' => 'userEnteredValue',
				),
			);
		}
		Leads_SheetImportService::sheetsBatchUpdate($spreadsheetId, $requests, $sa);
	}

	/** A → 1, Z → 26, AA → 27 */
	protected static function colLetter($n) {
		$s = '';
		$n = (int)$n;
		while ($n > 0) {
			$n--;
			$s = chr(65 + ($n % 26)) . $s;
			$n = (int)($n / 26);
		}
		return $s === '' ? 'A' : $s;
	}

	/**
	 * Kiểm tra kết nối (dùng cho nút "Test" trong Cài đặt khác).
	 * @return array
	 */
	public static function testConnection($spreadsheetId) {
		$sa = trim((string)Leads_SheetImportService::getSetting('service_account_json', ''));
		if ($sa === '') {
			throw new Exception('Chưa cấu hình Service Account Google Sheets.');
		}
		$sheetId = trim((string)$spreadsheetId);
		if ($sheetId === '') {
			throw new Exception('Chưa nhập Spreadsheet ID.');
		}
		$sheets = Leads_SheetImportService::fetchSpreadsheetSheets($sheetId, $sa);
		$tabs = array();
		foreach ($sheets as $title => $meta) {
			$tabs[] = $title;
		}
		return array(
			'success' => true,
			'tabs' => $tabs,
			'tab_count' => count($tabs),
			'message' => count($tabs)
				? ('Kết nối thành công. Sheet có ' . count($tabs) . ' tab: ' . implode(', ', $tabs) . '.')
				: 'Kết nối thành công nhưng sheet chưa có tab nào.',
		);
	}
}
