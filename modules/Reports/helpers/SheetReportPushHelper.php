<?php
/*+***********************************************************************************
 * Helper push báo cáo tổng quát lên Google Sheets (Cài đặt khác → Báo cáo Google Sheet).
 *
 * Mỗi báo cáo trong registry có 1 handler class, handler trả về:
 *   array(
 *     'headers'    => array('Cột A', 'Cột B', ...),
 *     'rows'       => array(array(...), ...),          // mỗi dòng là 1 mảng tuần tự
 *     'keyColumns' => array(0, 3),                    // các cột tạo khoá upsert
 *   )
 *
 * Cơ chế upsert: đọc tab hiện tại → map khoá => rowIndex → chia dòng cần
 * update (batchUpdate) và dòng mới (append). Đẩy lại nhiều lần KHÔNG tạo dòng trùng.
 *
 * GHI CHÚ QUAN TRỌNG VỀ KIỂU DỮ LIỆU:
 *   Không dùng values:append / values:batchUpdate với USER_ENTERED vì Google
 *   Sheets tự parse chuỗi "2026-11-08" thành serial number (46334) → khoá upsert
 *   không khớp khi đọc lại → mỗi lần đẩy lại tạo dòng trùng.
 *   Thay vào đó dùng spreadsheets.batchUpdate + updateCells với userEnteredValue
 *   tường minh:
 *     - số         → numberValue (giữ dạng số, cộng/tổng được)
 *     - ngày       → numberValue (serial) + numberFormat 'yyyy-mm-dd' (sắp xếp/lọc được)
 *     - chuỗi khác → stringValue (giữ nguyên, ví dụ 'Tháng' = '11/2026')
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Leads/models/SheetImportService.php';

class Reports_SheetReportPush_Helper {

	/** Epoch của Google Sheets (serial 0 = 1899-12-30). */
	const GOOGLE_EPOCH = '1899-12-30';

	/**
	 * Đẩy 1 báo cáo lên 1 tab.
	 *
	 * @param string $spreadsheetId
	 * @param string $tab           tên tab đích (sẽ tạo nếu chưa có)
	 * @param array  $headers       mảng header (tuần tự)
	 * @param array  $rows          mảng dòng (mỗi dòng tuần tự)
	 * @param array  $keyColumns    các chỉ số cột tạo khoá upsert
	 * @return array{success:bool,updated:int,appended:int,total:int,tab:string,message:string}
	 */
	public static function push($spreadsheetId, $tab, array $headers, array $rows, array $keyColumns = array()) {
		$sa = trim((string)Leads_SheetImportService::getSetting('service_account_json', ''));
		if ($sa === '') {
			throw new Exception('Chưa cấu hình Service Account Google Sheets (Cài đặt khác → Tích hợp hệ thống → Google Sheet).');
		}
		$spreadsheetId = trim((string)$spreadsheetId);
		if ($spreadsheetId === '') {
			throw new Exception('Chưa cấu hình Spreadsheet ID đích cho báo cáo.');
		}
		$tab = trim((string)$tab);
		if ($tab === '') {
			throw new Exception('Chưa xác định tên tab đích.');
		}

		// 1) Chuẩn hoá dòng về đúng số cột header (thiếu → '', thừa → cắt bỏ).
		$nCols = count($headers);
		$matrix = array();
		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$vals = array_slice(array_values($row), 0, $nCols);
			while (count($vals) < $nCols) {
				$vals[] = '';
			}
			$matrix[] = $vals;
		}

		// 2) Tạo tab nếu chưa tồn tại (kể cả khi không có dòng nào — để tab luôn hiện diện).
		$sheets = Leads_SheetImportService::fetchSpreadsheetSheets($spreadsheetId, $sa);
		if (!isset($sheets[$tab])) {
			Leads_SheetImportService::sheetsBatchUpdate($spreadsheetId, array(array(
				'addSheet' => array('properties' => array('title' => $tab)),
			)), $sa);
			$sheets = Leads_SheetImportService::fetchSpreadsheetSheets($spreadsheetId, $sa);
		}
		if (!isset($sheets[$tab])) {
			throw new Exception('Không tạo được tab "' . $tab . '".');
		}
		// LƯU Ý: tab đầu tiên của 1 spreadsheet có sheetId = 0 (hợp lệ!).
		$sheetIdNum = (int)$sheets[$tab]['sheetId'];

		// 3) Đọc tab hiện tại → map khoá => rowIndex (0-based).
		$existing = self::readExisting($spreadsheetId, $tab, $sa, $headers, $keyColumns);

		// 4) Ghi header nếu tab chưa có header đúng chuẩn.
		if (empty($existing['hasHeader'])) {
			self::writeRows($spreadsheetId, $sheetIdNum, array(
				array('rowIndex' => 0, 'values' => array_values($headers)),
			), $sa);
		}

		if (!$matrix) {
			return array(
				'success' => true,
				'updated' => 0,
				'appended' => 0,
				'total' => 0,
				'tab' => $tab,
				'message' => 'Không có dòng nào để đẩy (tab "' . $tab . '" đã được tạo kèm header).',
			);
		}

		// 5) Tách dòng update / dòng mới.
		$updates = array();
		$appends = array();
		$nextIndex = max(1, (int)$existing['lastRowIndex'] + 1);
		foreach ($matrix as $row) {
			$key = self::rowKey($row, $keyColumns);
			if ($key !== '' && isset($existing['byKey'][$key])) {
				$updates[] = array('rowIndex' => (int)$existing['byKey'][$key], 'values' => $row);
			} else {
				$appends[] = array('rowIndex' => $nextIndex, 'values' => $row);
				$nextIndex++;
			}
		}

		// 6) Ghi dòng cần sửa + dòng mới (batchUpdate).
		self::writeRows($spreadsheetId, $sheetIdNum, array_merge($updates, $appends), $sa);

		return array(
			'success' => true,
			'updated' => count($updates),
			'appended' => count($appends),
			'total' => count($matrix),
			'tab' => $tab,
			'message' => sprintf(
				'Đã đẩy %d dòng lên tab "%s" (thêm %d, cập nhật %d).',
				count($matrix), $tab, count($appends), count($updates)
			),
		);
	}

	/**
	 * Khoá upsert của 1 dòng (chuẩn hoá hoa/thường + bỏ khoảng trắng thừa).
	 *
	 * @param array $row
	 * @param array $keyColumns các chỉ số cột tạo khoá (rỗng → dùng toàn bộ dòng)
	 * @return string
	 */
	public static function rowKey(array $row, array $keyColumns = array()) {
		$cols = $keyColumns ? $keyColumns : array_keys($row);
		$parts = array();
		foreach ($cols as $c) {
			$parts[] = self::norm(self::keyValue($row, $c));
		}
		$key = implode('|', $parts);
		return (trim($key, '|') === '') ? '' : $key;
	}

	/**
	 * Giá trị 1 ô dùng để tạo khoá — chuẩn hoá ngày về yyyy-mm-dd để khoá
	 * ổn định dù Sheets hiển thị theo nhiều kiểu.
	 */
	protected static function keyValue(array $row, $c) {
		$raw = isset($row[$c]) ? $row[$c] : '';
		if (is_numeric($raw) && !is_string($raw)) {
			return (string)$raw;
		}
		$raw = trim((string)$raw);
		if ($raw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
			return $raw;
		}
		return $raw;
	}

	protected static function norm($value) {
		$raw = trim((string)$value);
		if ($raw === '') {
			return '';
		}
		if (function_exists('mb_strtoupper')) {
			$up = mb_strtoupper($raw, 'UTF-8');
			if (is_string($up)) {
				return $up;
			}
		}
		return strtoupper($raw);
	}

	/**
	 * Đọc nội dung tab → ['hasHeader' => bool, 'byKey' => [key => rowIndex 0-based],
	 * 'lastRowIndex' => int]
	 *
	 * @param array $headers    header chuẩn để so khớp
	 * @param array $keyColumns các cột tạo khoá (rỗng → khoá toàn bộ dòng)
	 */
	protected static function readExisting($spreadsheetId, $tab, $sa, array $headers, array $keyColumns = array()) {
		$values = Leads_SheetImportService::fetchSheetValues($spreadsheetId, $tab, $sa);
		$out = array('hasHeader' => false, 'byKey' => array(), 'lastRowIndex' => 0);
		if (!is_array($values) || !$values) {
			return $out;
		}
		$header = array();
		foreach (array_values((array)$values[0]) as $cell) {
			$header[] = trim((string)$cell);
		}
		// Header khớp chính xác (theo tên cột) → mới coi là tab đã có dữ liệu.
		$expect = array();
		foreach ($headers as $h) {
			$expect[] = trim((string)$h);
		}
		if ($header !== $expect) {
			return $out;
		}
		$out['hasHeader'] = true;

		$nCols = count($expect);
		foreach ($values as $i => $row) {
			if ($i === 0) {
				continue;
			}
			$vals = array_values((array)$row);
			while (count($vals) < $nCols) {
				$vals[] = '';
			}
			$key = self::rowKey($vals, $keyColumns);
			if ($key !== '') {
				if (!isset($out['byKey'][$key])) {
					$out['byKey'][$key] = $i;
				}
			}
			$out['lastRowIndex'] = $i;
		}
		return $out;
	}

	/**
	 * Ghi các dòng bằng spreadsheets.batchUpdate + updateCells (kiểu dữ liệu tường minh).
	 *
	 * @param array $writeRows [{rowIndex, values}]
	 */
	protected static function writeRows($spreadsheetId, $sheetIdNum, array $writeRows, $sa) {
		if (!$writeRows) {
			return;
		}
		// Chia nhỏ để body request không quá lớn (mỗi dòng = 1 request).
		$chunks = array_chunk($writeRows, 400);
		foreach ($chunks as $chunk) {
			$requests = array();
			foreach ($chunk as $w) {
				$cells = array();
				foreach ($w['values'] as $v) {
					$cells[] = self::cellValue($v);
				}
				$requests[] = array(
					'updateCells' => array(
						'start' => array(
							'sheetId' => $sheetIdNum,
							'rowIndex' => (int)$w['rowIndex'],
							'columnIndex' => 0,
						),
						'rows' => array(array('values' => $cells)),
						'fields' => 'userEnteredValue,userEnteredFormat.numberFormat',
					),
				);
			}
			Leads_SheetImportService::sheetsBatchUpdate($spreadsheetId, $requests, $sa);
		}
	}

	/**
	 * Dựng ô có kiểu dữ liệu tường minh.
	 *
	 * @param mixed $v
	 * @return array
	 */
	protected static function cellValue($v) {
		// null / rỗng → chuỗi rỗng
		if ($v === null || $v === '') {
			return array('userEnteredValue' => array('stringValue' => ''));
		}
		// Số thực (int/float) → numberValue
		if (is_int($v) || is_float($v)) {
			return array('userEnteredValue' => array('numberValue' => (float)$v));
		}
		$raw = trim((string)$v);
		// Chuỗi ngày yyyy-mm-dd → numberValue + format ngày (sắp xếp/lọc được trong Sheets)
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
			$serial = self::dateToSerial((int)$m[1], (int)$m[2], (int)$m[3]);
			if ($serial !== null) {
				return array(
					'userEnteredValue' => array('numberValue' => $serial),
					'userEnteredFormat' => array(
						'numberFormat' => array('type' => 'DATE', 'pattern' => 'yyyy-mm-dd'),
					),
				);
			}
		}
		// Chuỗi toàn số → numberValue (giữ dạng số để cộng/tổng được)
		if (is_numeric($raw) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
			return array('userEnteredValue' => array('numberValue' => (float)$raw));
		}
		// Còn lại → chuỗi
		return array('userEnteredValue' => array('stringValue' => (string)$v));
	}

	/**
	 * Ngày (y-m-d) → serial của Google Sheets.
	 * @return float|null
	 */
	protected static function dateToSerial($y, $m, $d) {
		if (!checkdate($m, $d, $y)) {
			return null;
		}
		$utc = gmmktime(0, 0, 0, $m, $d, $y);
		if ($utc === false) {
			return null;
		}
		$epoch = gmmktime(0, 0, 0, 12, 30, 1899);
		return (int)round(($utc - $epoch) / 86400);
	}

	/**
	 * Kiểm tra kết nối (dùng cho nút "Test kết nối").
	 * @return array
	 */
	public static function testConnection($spreadsheetId) {
		$sa = trim((string)Leads_SheetImportService::getSetting('service_account_json', ''));
		if ($sa === '') {
			throw new Exception('Chưa cấu hình Service Account Google Sheets.');
		}
		$spreadsheetId = trim((string)$spreadsheetId);
		if ($spreadsheetId === '') {
			throw new Exception('Chưa nhập Spreadsheet ID.');
		}
		$sheets = Leads_SheetImportService::fetchSpreadsheetSheets($spreadsheetId, $sa);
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
