<?php
/**
 * Google Sheet → Khách hàng nhượng quyền tiềm năng (ServiceContracts).
 */
require_once 'modules/ServiceContracts/models/ModernService.php';

class ServiceContracts_SheetIngestService_Helper {

	const TABLE_IMPORT = 'bace_sc_sheet_import';

	public static function installSchema(PearDatabase $adb = null) {
		if (!$adb) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS ' . self::TABLE_IMPORT . ' (
				id INT NOT NULL AUTO_INCREMENT,
				sheet_row_key VARCHAR(191) NOT NULL,
				servicecontractsid INT NOT NULL DEFAULT 0,
				source_id INT NULL,
				raw_json MEDIUMTEXT NULL,
				imported_at DATETIME NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uniq_sheet_row (sheet_row_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
	}

	public static function defaultColumnMap() {
		// Headers mặc định theo sheet TikTok Tuibao.
		// Tài chính → cột list finance_band (không vào bộ câu hỏi xác minh).
		// Mặt bằng → câu 1 xác minh; câu 2–5 tuỳ chỉnh / cột Sheet sau này.
		return array(
			'full_name' => 'HỌ VÀ TÊN',
			'phone' => 'SĐT',
			'area' => 'KHU VỰC',
			'finance' => 'TÀI CHÍNH ĐẦU TƯ',
			'q1' => 'MẶT BẰNG',
			'q2' => '',
			'q3' => '',
			'q4' => '',
			'q5' => '',
			'received_date' => 'THỜI GIAN',
			'email' => 'Email',
			'business_note' => 'Ghi chú',
			'franchise_status' => 'Trạng thái',
			'data_source' => 'Camp',
			'referrer' => 'Người giới thiệu',
		);
	}

	public static function pollSource(
		array $source,
		$serviceAccountJsonOrPath,
		$fetchSheetValues,
		$makeRowKey,
		$updatePollMeta
	) {
		global $current_user;
		if (empty($current_user) || empty($current_user->id)) {
			$current_user = Users::getActiveAdminUser();
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		ServiceContracts_ModernService::installSchema($adb);

		$sourceId = (int) $source['id'];
		$spreadsheetId = trim((string) $source['spreadsheet_id']);
		$range = trim((string) $source['sheet_range']);
		if ($range === '') {
			$range = 'Sheet1';
		}
		$colMap = isset($source['column_map']) && is_array($source['column_map'])
			? $source['column_map']
			: self::defaultColumnMap();

		try {
			$rows = call_user_func($fetchSheetValues, $spreadsheetId, $range, $serviceAccountJsonOrPath);
		} catch (Throwable $e) {
			$msg = $e->getMessage();
			if ($msg === '') {
				$msg = get_class($e);
			}
			call_user_func($updatePollMeta, $sourceId, $msg, '');
			return array('success' => false, 'error' => $msg, 'imported' => 0, 'source_id' => $sourceId);
		}

		if (!is_array($rows) || count($rows) < 2) {
			$summary = '0 rows (header only or empty)';
			call_user_func($updatePollMeta, $sourceId, '', $summary);
			return array(
				'success' => true,
				'imported' => 0,
				'skipped_existing' => 0,
				'errors' => array(),
				'summary' => $summary,
				'source_id' => $sourceId,
			);
		}

		$header = array();
		foreach ($rows[0] as $i => $h) {
			$header[$i] = trim((string) $h);
		}

		$imported = 0;
		$skippedExisting = 0;
		$pending = 0;
		$errors = array();
		// Giới hạn lượng import mỗi lần (nhánh leads) để không timeout / hết RAM
		// khi sheet có nhiều dòng. Phần còn lại sẽ vào ở lần Đồng bộ sau.
		$batchMax = self::importBatchMax();
		$deadline = self::importDeadline();
		for ($i = 1; $i < count($rows); $i++) {
			$row = $rows[$i];
			if (!is_array($row)) {
				continue;
			}
			$sheetRowNum = $i + 1;
			$rowKey = call_user_func($makeRowKey, $spreadsheetId, $range, $sheetRowNum);
			if (self::importKeyExists($rowKey)) {
				$skippedExisting++;
				continue;
			}
			$assoc = array();
			foreach ($header as $hi => $h) {
				if ($h === '') {
					continue;
				}
				$assoc[$h] = isset($row[$hi]) ? trim((string) $row[$hi]) : '';
			}
			if (!array_filter($assoc, function ($v) { return trim((string) $v) !== ''; })) {
				continue;
			}
			if ($imported >= $batchMax || ($deadline > 0 && microtime(true) >= $deadline)) {
				$pending++;
				continue;
			}
			try {
				$payload = self::mapRow($assoc, $colMap, $source);
				if ($payload['full_name'] === '') {
					$errors[] = "Row {$sheetRowNum}: thiếu họ tên";
					continue;
				}
				if ($payload['phone'] === '') {
					$errors[] = "Row {$sheetRowNum}: thiếu số điện thoại";
					continue;
				}
				$dup = ServiceContracts_ModernService::checkDuplicateByPhone($payload['phone']);
				if (!empty($dup['match']['id'])) {
					self::recordImport($rowKey, (int) $dup['match']['id'], $assoc, $sourceId);
					$skippedExisting++;
					continue;
				}
				$saved = ServiceContracts_ModernService::saveFranchise($payload);
				$scId = 0;
				if (is_array($saved)) {
					$scId = (int) (isset($saved['id']) ? $saved['id'] : (isset($saved['servicecontractsid']) ? $saved['servicecontractsid'] : 0));
				}
				if ($scId <= 0) {
					$errors[] = "Row {$sheetRowNum}: không tạo được hồ sơ";
					continue;
				}
				self::recordImport($rowKey, $scId, $assoc, $sourceId);
				$imported++;
			} catch (Throwable $ex) {
				$errors[] = "Row {$sheetRowNum}: " . $ex->getMessage();
			}
		}

		$summary = "nq imported={$imported}; skipped_existing={$skippedExisting}; pending={$pending}; errors=" . count($errors);
		if ($pending > 0) {
			$summary .= '. Còn ' . $pending . ' dòng chưa vào. Bấm Đồng bộ lần nữa.';
		}
		$errText = count($errors) ? implode(' | ', array_slice($errors, 0, 5)) : '';
		call_user_func($updatePollMeta, $sourceId, $errText, $summary);
		return array(
			'success' => true,
			'imported' => $imported,
			'skipped_existing' => $skippedExisting,
			'pending' => $pending,
			'errors' => $errors,
			'summary' => $summary,
			'source_id' => $sourceId,
			'target_module' => 'servicecontracts',
		);
	}

	/** Số dòng tối đa cho 1 lần đồng bộ (dùng chung với nhánh leads). */
	protected static function importBatchMax() {
		require_once 'modules/Leads/models/SheetImportService.php';
		$max = Leads_SheetImportService::getImportBatchMax();
		return $max > 0 ? $max : 40;
	}

	/** Mốc thời gian hết hạn cho 1 lần đồng bộ (0 = không giới hạn). */
	protected static function importDeadline() {
		require_once 'modules/Leads/models/SheetImportService.php';
		return Leads_SheetImportService::getImportDeadline();
	}

	protected static function mapRow(array $assoc, array $colMap, array $source = array()) {
		require_once 'modules/Leads/models/SalesVerifyService.php';
		require_once 'modules/Leads/models/SheetImportService.php';
		$phone = preg_replace('/\D+/', '', self::cell($assoc, $colMap, 'phone'));
		if (strlen($phone) === 11 && strpos($phone, '84') === 0) {
			$phone = '0' . substr($phone, 2);
		}
		if (strlen($phone) === 9 && preg_match('/^[3-9]/', $phone)) {
			$phone = '0' . $phone;
		}
		$receivedRaw = self::cell($assoc, $colMap, 'received_date');
		$financeRaw = self::cell($assoc, $colMap, 'finance');
		$legacyFinanceAsQ1 = self::headerLooksLikeFinance(isset($colMap['q1']) ? $colMap['q1'] : '');
		if ($financeRaw === '' && $legacyFinanceAsQ1) {
			// Column map cũ còn gắn q1 = TÀI CHÍNH ĐẦU TƯ.
			$financeRaw = self::cell($assoc, $colMap, 'q1');
		}
		$formRaw = array();
		if ($legacyFinanceAsQ1) {
			// Sheet cũ: q1=tài chính, q2=mặt bằng… → form xác minh bắt đầu từ mặt bằng.
			for ($i = 1; $i <= 5; $i++) {
				$sheetKey = 'q' . ($i + 1);
				$val = self::cell($assoc, $colMap, $sheetKey);
				if ($val !== '') {
					$formRaw['q' . $i] = $val;
				}
			}
		} else {
			foreach (array('q1', 'q2', 'q3', 'q4', 'q5') as $qid) {
				$val = self::cell($assoc, $colMap, $qid);
				if ($val !== '') {
					$formRaw[$qid] = $val;
				}
			}
		}
		$bankCode = Leads_SheetImportService::normalizeLeadStage(
			isset($source['lead_stage']) ? $source['lead_stage'] : 'tuibao'
		);
		if ($bankCode === 'gd11' || $bankCode === 'gd14') {
			// Nguồn NQ lưu nhầm stage leads → fallback Tuibao.
			$bankCode = 'tuibao';
		}
		$formAnswers = Leads_SalesVerifyService::matchFormAnswersForBank($formRaw, $bankCode);
		// Lưu kèm khoá 'finance' trong raw để đánh dấu bản ghi theo định dạng mới
		// (q1 = mặt bằng). Nhờ vậy lúc đọc không bị nhầm với dữ liệu cũ (q1 = tài chính).
		$formRawStored = $formRaw;
		if ($financeRaw !== '') {
			$formRawStored['finance'] = $financeRaw;
		}
		$tags = Leads_SheetImportService::normalizeImportTagsList(
			isset($source['import_tags']) ? $source['import_tags'] : array()
		);
		$area = self::cell($assoc, $colMap, 'area');
		$note = self::cell($assoc, $colMap, 'business_note');
		$out = array(
			'full_name' => self::cell($assoc, $colMap, 'full_name'),
			'phone' => $phone,
			'email' => self::cell($assoc, $colMap, 'email'),
			'area' => $area,
			'finance_band' => ServiceContracts_ModernService::mapFinanceBandFromSheet($financeRaw),
			'business_note' => $note,
			'description' => $note,
			'franchise_status' => self::cell($assoc, $colMap, 'franchise_status'),
			'data_source' => self::cell($assoc, $colMap, 'data_source'),
			'referrer' => self::cell($assoc, $colMap, 'referrer'),
			'received_date' => self::normalizeSheetDate($receivedRaw),
			'nq_form_answers' => $formAnswers,
			'nq_form_raw' => $formRawStored,
			'lead_stage' => $bankCode,
		);
		$childTags = array();
		foreach ($tags as $t) {
			if (strpos($t, 'parent__') === 0) {
				continue;
			}
			$childTags[] = $t;
		}
		if (!empty($childTags)) {
			$out['tags'] = $childTags;
			$out['tags_custom'] = true;
		}
		return $out;
	}

	protected static function normalizeSheetDate($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}
		if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $m)) {
			return $m[1];
		}
		if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', $raw, $m)) {
			return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
		}
		$ts = strtotime($raw);
		return $ts ? date('Y-m-d', $ts) : '';
	}

	protected static function cell(array $assoc, array $colMap, $field) {
		require_once 'modules/Leads/models/SheetImportService.php';
		$header = isset($colMap[$field]) ? $colMap[$field] : '';
		if (!is_array($header) && $header !== '' && $header !== null) {
			if (isset($assoc[$header])) {
				return trim((string) $assoc[$header]);
			}
			$want = Leads_SheetImportService::fold($header);
			foreach ($assoc as $k => $v) {
				if (Leads_SheetImportService::fold($k) === $want) {
					return trim((string) $v);
				}
			}
		}
		$aliases = array(
			'full_name' => array('Họ tên', 'Họ và tên', 'HỌ VÀ TÊN', 'Tên', 'name', 'full_name'),
			'phone' => array('Số điện thoại', 'SĐT', 'SDT', 'Điện thoại', 'phone', 'mobile'),
			'email' => array('Email', 'email'),
			'area' => array('Khu vực', 'KHU VỰC', 'Khu vuc', 'area', 'region'),
			'finance' => array('TÀI CHÍNH ĐẦU TƯ', 'Tài chính đầu tư', 'Tài chính', 'Tai chinh dau tu', 'finance', 'finance_band'),
			'q1' => array('MẶT BẰNG', 'Mặt bằng', 'Mat bang', 'Câu 1', 'Cau 1', 'q1'),
			'q2' => array('Câu 2', 'Cau 2', 'q2'),
			'q3' => array('Câu 3', 'Cau 3', 'q3'),
			'q4' => array('Câu 4', 'Cau 4', 'q4'),
			'q5' => array('Câu 5', 'Cau 5', 'q5'),
			'business_note' => array('Ghi chú', 'Ghi chú mô hình', 'Mô hình', 'business_note'),
			'franchise_status' => array('Trạng thái', 'Trạng thái nhượng quyền', 'franchise_status'),
			'data_source' => array('Nguồn', 'Nguồn dữ liệu', 'Camp', 'data_source'),
			'referrer' => array('Người giới thiệu', 'Giới thiệu', 'referrer'),
			'received_date' => array('THỜI GIAN', 'Thời gian', 'Ngày tiếp nhận', 'Ngày nhận', 'received_date'),
		);
		$list = isset($aliases[$field]) ? $aliases[$field] : array($field);
		foreach ($assoc as $k => $v) {
			$fk = Leads_SheetImportService::fold($k);
			foreach ($list as $alias) {
				if ($fk === Leads_SheetImportService::fold($alias)) {
					return trim((string) $v);
				}
			}
		}
		return '';
	}

	/** Header cột Sheet có phải trường Tài chính không (map cũ gắn vào q1). */
	protected static function headerLooksLikeFinance($header) {
		$header = trim((string) $header);
		if ($header === '') {
			return false;
		}
		require_once 'modules/Leads/models/SheetImportService.php';
		$fold = Leads_SheetImportService::fold($header);
		return strpos($fold, 'tai chinh') !== false || $fold === 'finance' || $fold === 'finance_band';
	}

	protected static function forgetImportKey($rowKey) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'DELETE FROM ' . self::TABLE_IMPORT . ' WHERE sheet_row_key = ?',
			array($rowKey)
		);
	}

	protected static function importKeyExists($rowKey) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT i.servicecontractsid, ce.crmid
			 FROM ' . self::TABLE_IMPORT . ' i
			 LEFT JOIN vtiger_crmentity ce ON ce.crmid = i.servicecontractsid AND ce.deleted = 0
			 WHERE i.sheet_row_key = ? LIMIT 1',
			array($rowKey)
		);
		if (!$res || $adb->num_rows($res) === 0) {
			return false;
		}
		$liveId = (int) $adb->query_result($res, 0, 'crmid');
		if ($liveId > 0) {
			return true;
		}
		// Key còn trong bảng import nhưng hồ sơ đã xoá — cho phép Sync lại.
		self::forgetImportKey($rowKey);
		return false;
	}

	protected static function recordImport($rowKey, $scId, array $assoc, $sourceId) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'INSERT INTO ' . self::TABLE_IMPORT . ' (sheet_row_key, servicecontractsid, source_id, raw_json, imported_at)
			 VALUES (?,?,?,?,?)
			 ON DUPLICATE KEY UPDATE
				servicecontractsid = VALUES(servicecontractsid),
				source_id = VALUES(source_id),
				raw_json = VALUES(raw_json),
				imported_at = VALUES(imported_at)',
			array($rowKey, (int) $scId, (int) $sourceId, json_encode($assoc), date('Y-m-d H:i:s'))
		);
	}
}