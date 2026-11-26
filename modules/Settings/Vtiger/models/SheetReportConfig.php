<?php
/*+***********************************************************************************
 * Cấu hình báo cáo xuất ra Google Sheets (Cài đặt khác → Báo cáo Google Sheet).
 *
 * Mỗi báo cáo (code) 1 dòng cấu hình: spreadsheet đích, mẫu tên tab, bật/tắt,
 * lịch sử đẩy gần nhất.
 *
 * @date 2026-11-19
 *************************************************************************************/

class Settings_Vtiger_SheetReportConfig_Model {

	const TABLE = 'mk_sheet_report_config';

	/**
	 * Tạo bảng nếu chưa có (idempotent).
	 */
	public static function ensureSchema(PearDatabase $db = null) {
		if ($db === null) {
			$db = PearDatabase::getInstance();
		}
		$db->pquery(
			'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
				id INT(11) NOT NULL AUTO_INCREMENT,
				code VARCHAR(64) NOT NULL DEFAULT \'\',
				spreadsheet_id VARCHAR(128) NOT NULL DEFAULT \'\',
				tab_pattern VARCHAR(128) NOT NULL DEFAULT \'\',
				enabled TINYINT(1) NOT NULL DEFAULT 1,
				last_push_at DATETIME DEFAULT NULL,
				last_result VARCHAR(512) DEFAULT NULL,
				last_error TEXT,
				created_at DATETIME DEFAULT NULL,
				modified_at DATETIME DEFAULT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uniq_code (code)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
	}

	/**
	 * Lấy cấu hình của 1 mã báo cáo (tự tạo nếu chưa có).
	 * @return array
	 */
	public static function get($code, PearDatabase $db = null) {
		if ($db === null) {
			$db = PearDatabase::getInstance();
		}
		self::ensureSchema($db);
		$code = trim((string)$code);
		$rs = $db->pquery(
			'SELECT * FROM ' . self::TABLE . ' WHERE code = ? LIMIT 1',
			array($code)
		);
		if ($rs && $db->num_rows($rs) > 0) {
			$row = $db->fetchByAssoc($rs);
			return self::hydrate($row);
		}
		return array(
			'id' => 0,
			'code' => $code,
			'spreadsheet_id' => '',
			'tab_pattern' => '',
			'enabled' => 1,
			'last_push_at' => '',
			'last_result' => '',
			'last_error' => '',
		);
	}

	protected static function hydrate(array $row) {
		return array(
			'id' => (int)(isset($row['id']) ? $row['id'] : 0),
			'code' => (string)(isset($row['code']) ? $row['code'] : ''),
			'spreadsheet_id' => (string)(isset($row['spreadsheet_id']) ? $row['spreadsheet_id'] : ''),
			'tab_pattern' => (string)(isset($row['tab_pattern']) ? $row['tab_pattern'] : ''),
			'enabled' => (int)(isset($row['enabled']) ? $row['enabled'] : 1) ? 1 : 0,
			'last_push_at' => (string)(isset($row['last_push_at']) ? $row['last_push_at'] : ''),
			'last_result' => (string)(isset($row['last_result']) ? $row['last_result'] : ''),
			'last_error' => (string)(isset($row['last_error']) ? $row['last_error'] : ''),
		);
	}

	/**
	 * Lưu cấu hình.
	 * @param array $data spreadsheet_id, tab_pattern, enabled
	 */
	public static function save($code, array $data, PearDatabase $db = null) {
		if ($db === null) {
			$db = PearDatabase::getInstance();
		}
		self::ensureSchema($db);
		$code = trim((string)$code);
		if ($code === '') {
			throw new Exception('Thiếu mã báo cáo.');
		}
		$spreadsheetId = trim((string)(isset($data['spreadsheet_id']) ? $data['spreadsheet_id'] : ''));
		if ($spreadsheetId !== '') {
			$spreadsheetId = self::parseSpreadsheetId($spreadsheetId);
		}
		$tabPattern = trim((string)(isset($data['tab_pattern']) ? $data['tab_pattern'] : ''));
		$enabled = !empty($data['enabled']) ? 1 : 0;
		$now = date('Y-m-d H:i:s');

		$existing = self::get($code, $db);
		if (!empty($existing['id'])) {
			$db->pquery(
				'UPDATE ' . self::TABLE . ' SET spreadsheet_id = ?, tab_pattern = ?, enabled = ?, modified_at = ? WHERE id = ?',
				array($spreadsheetId, $tabPattern, $enabled, $now, (int)$existing['id'])
			);
			return self::get($code, $db);
		}
		$db->pquery(
			'INSERT INTO ' . self::TABLE . ' (code, spreadsheet_id, tab_pattern, enabled, created_at, modified_at)
			 VALUES (?,?,?,?,?,?)',
			array($code, $spreadsheetId, $tabPattern, $enabled, $now, $now)
		);
		return self::get($code, $db);
	}

	/** Ghi lại kết quả lần đẩy gần nhất. */
	public static function recordPush($code, $result, $error = '', PearDatabase $db = null) {
		if ($db === null) {
			$db = PearDatabase::getInstance();
		}
		self::ensureSchema($db);
		$code = trim((string)$code);
		$existing = self::get($code, $db);
		$now = date('Y-m-d H:i:s');
		$summary = is_array($result) && isset($result['message']) ? (string)$result['message'] : '';
		if (empty($existing['id'])) {
			$db->pquery(
				'INSERT INTO ' . self::TABLE . ' (code, enabled, last_push_at, last_result, last_error, created_at, modified_at)
				 VALUES (?,?,?,?,?,?,?)',
				array($code, 1, $now, mb_substr($summary, 0, 500), (string)$error, $now, $now)
			);
			return;
		}
		$db->pquery(
			'UPDATE ' . self::TABLE . ' SET last_push_at = ?, last_result = ?, last_error = ?, modified_at = ? WHERE id = ?',
			array($now, mb_substr($summary, 0, 500), (string)$error, $now, (int)$existing['id'])
		);
	}

	/** Parse link Google Sheets → ID. */
	public static function parseSpreadsheetId($input) {
		$raw = trim((string)$input);
		if ($raw === '') {
			return '';
		}
		if (preg_match('#/spreadsheets/d/([a-zA-Z0-9-_]+)#', $raw, $m)) {
			return $m[1];
		}
		if (preg_match('#^([a-zA-Z0-9-_]{20,})$#', $raw)) {
			return $raw;
		}
		return $raw;
	}
}
