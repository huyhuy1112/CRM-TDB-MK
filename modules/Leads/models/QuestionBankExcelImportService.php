<?php
/*+***********************************************************************************
 * Import Excel bộ tiêu chuẩn câu hỏi (GD11 / GD14 / GD12) → CRM question banks.
 * File mẫu: "GD* - Tieu chuan*.xlsx" (sheets 02_Bo_* + 03_Quy_tac).
 *************************************************************************************/

require_once 'modules/Leads/models/SalesVerifyService.php';

class Leads_QuestionBankExcelImportService {

	/** Sheet chuẩn GD14 (Phần 1 bộ câu + Phần 2 ma trận 80) — khách hàng dùng live. */
	const DEFAULT_QBANK_SHEET_URL = 'https://docs.google.com/spreadsheets/d/1FkLbIORvPR2OkamWxILgVK0ASqeW7B60iLnV7NLpO54/edit?gid=2029675099';
	const DEFAULT_QBANK_SHEET_ID = '1FkLbIORvPR2OkamWxILgVK0ASqeW7B60iLnV7NLpO54';
	/** Auto-sync tối thiểu mỗi 5 phút. */
	const AUTO_SYNC_MIN_SECONDS = 300;

	/**
	 * @param string $filePath uploaded tmp path (.xlsx)
	 * @param string $forcedType ''|screening|gd14|gd12
	 * @param bool $apply write to DB
	 * @return array
	 */
	public static function importFromUpload($filePath, $forcedType = '', $apply = true) {
		$filePath = (string) $filePath;
		if ($filePath === '' || !is_file($filePath)) {
			throw new Exception('Không tìm thấy file Excel.');
		}
		$ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
		if ($ext !== 'xlsx') {
			throw new Exception('Chỉ hỗ trợ file .xlsx (bộ tiêu chuẩn giai đoạn).');
		}
		$wb = self::openWorkbook($filePath);
		$out = self::importFromWorkbook($wb, $forcedType, $apply);
		$out['source'] = 'excel';
		return $out;
	}

	/**
	 * Đọc live Google Sheet (cùng cấu trúc workbook Excel GD* - Tiêu chuẩn).
	 * Sheet phải share Viewer với service account trong config Sheets.
	 *
	 * @param string $spreadsheetUrlOrId URL hoặc ID
	 * @param string $forcedType ''|screening|gd14|gd12
	 * @param bool $apply
	 * @return array
	 */
	public static function importFromGoogleSheet($spreadsheetUrlOrId, $forcedType = '', $apply = true) {
		require_once 'modules/Leads/models/SheetImportService.php';
		$id = Leads_SheetImportService::parseSpreadsheetId($spreadsheetUrlOrId);
		if ($id === '') {
			throw new Exception('Thiếu URL / ID Google Sheet bộ câu hỏi.');
		}
		$wb = self::fetchWorkbookFromGoogleSheet($id);
		$out = self::importFromWorkbook($wb, $forcedType, $apply);
		$out['source'] = 'google_sheet';
		$out['spreadsheet_id'] = $id;
		if (!empty($out['success'])) {
			Leads_SheetImportService::setSetting('qbank_sheet_id', $id);
			Leads_SheetImportService::setSetting('qbank_sheet_url', 'https://docs.google.com/spreadsheets/d/' . $id);
			Leads_SheetImportService::setSetting('qbank_last_sync_at', date('Y-m-d H:i:s'));
			Leads_SheetImportService::setSetting('qbank_last_bank_type', (string) (isset($out['bank_type']) ? $out['bank_type'] : ''));
			$out['linked'] = self::getLinkedSheetMeta();
		}
		return $out;
	}

	/**
	 * @return array{spreadsheet_id:string,spreadsheet_url:string,last_sync_at:string,last_bank_type:string,auto_sync:bool,last_error:string}
	 */
	public static function getLinkedSheetMeta() {
		require_once 'modules/Leads/models/SheetImportService.php';
		self::ensureDefaultSheetLink();
		$id = trim((string) Leads_SheetImportService::getSetting('qbank_sheet_id', ''));
		$url = trim((string) Leads_SheetImportService::getSetting('qbank_sheet_url', ''));
		if ($url === '' && $id !== '') {
			$url = 'https://docs.google.com/spreadsheets/d/' . $id;
		}
		$autoRaw = Leads_SheetImportService::getSetting('qbank_auto_sync', '1');
		return array(
			'spreadsheet_id' => $id,
			'spreadsheet_url' => $url,
			'last_sync_at' => trim((string) Leads_SheetImportService::getSetting('qbank_last_sync_at', '')),
			'last_bank_type' => trim((string) Leads_SheetImportService::getSetting('qbank_last_bank_type', '')),
			'auto_sync' => !($autoRaw === '0' || $autoRaw === 0 || $autoRaw === false || $autoRaw === 'false'),
			'last_error' => trim((string) Leads_SheetImportService::getSetting('qbank_last_error', '')),
		);
	}

	/**
	 * Gắn sẵn sheet GD14 chuẩn nếu admin chưa lưu link nào.
	 */
	public static function ensureDefaultSheetLink() {
		require_once 'modules/Leads/models/SheetImportService.php';
		$id = trim((string) Leads_SheetImportService::getSetting('qbank_sheet_id', ''));
		$url = trim((string) Leads_SheetImportService::getSetting('qbank_sheet_url', ''));
		if ($id !== '' || $url !== '') {
			return;
		}
		Leads_SheetImportService::setSetting('qbank_sheet_id', self::DEFAULT_QBANK_SHEET_ID);
		Leads_SheetImportService::setSetting('qbank_sheet_url', self::DEFAULT_QBANK_SHEET_URL);
		Leads_SheetImportService::setSetting('qbank_auto_sync', '1');
	}

	/**
	 * Cron: tự đồng bộ Sheet → CRM khi auto_sync bật.
	 * @return array
	 */
	public static function pollOnce() {
		self::registerCron();
		self::ensureDefaultSheetLink();
		require_once 'modules/Leads/models/SheetImportService.php';
		$meta = self::getLinkedSheetMeta();
		if (empty($meta['auto_sync'])) {
			return array('skipped' => true, 'reason' => 'auto_sync_off', 'message' => 'Auto-sync bộ câu hỏi đang tắt.');
		}
		$id = trim((string) $meta['spreadsheet_id']);
		if ($id === '') {
			return array('skipped' => true, 'reason' => 'no_sheet', 'message' => 'Chưa có Google Sheet bộ câu hỏi.');
		}
		$last = trim((string) $meta['last_sync_at']);
		if ($last !== '') {
			$ts = strtotime($last);
			if ($ts && (time() - $ts) < self::AUTO_SYNC_MIN_SECONDS) {
				return array(
					'skipped' => true,
					'reason' => 'throttle',
					'message' => 'Vừa sync gần đây — bỏ qua (tối thiểu ' . self::AUTO_SYNC_MIN_SECONDS . 's).',
					'last_sync_at' => $last,
				);
			}
		}
		try {
			$result = self::importFromGoogleSheet($id, 'gd14', true);
			Leads_SheetImportService::setSetting('qbank_last_error', '');
			$result['polled'] = true;
			return $result;
		} catch (Exception $e) {
			Leads_SheetImportService::setSetting('qbank_last_error', $e->getMessage());
			return array(
				'success' => false,
				'error' => $e->getMessage(),
				'message' => 'Auto-sync bộ câu hỏi lỗi: ' . $e->getMessage(),
			);
		}
	}

	/**
	 * Đăng ký cron 5 phút (idempotent).
	 */
	public static function registerCron() {
		try {
			$name = 'QuestionBankSheetPoll';
			$handler = 'cron/modules/HelpDesk/QuestionBankSheetPoll.service';
			$desc = 'Auto-sync bộ câu hỏi GD14 từ Google Sheet vào CRM';
			$existing = Vtiger_Cron::getInstance($name);
			if ($existing) {
				if ((int) $existing->getFrequency() !== self::AUTO_SYNC_MIN_SECONDS) {
					$existing->updateFrequency(self::AUTO_SYNC_MIN_SECONDS);
				}
				return;
			}
			Vtiger_Cron::register($name, $handler, self::AUTO_SYNC_MIN_SECONDS, 'HelpDesk', 1, 0, $desc);
		} catch (Exception $e) {
			// Cron chưa sẵn sàng trên môi trường CLI tối giản — bỏ qua.
		}
	}

	/**
	 * @param array $wb
	 * @param string $forcedType
	 * @param bool $apply
	 * @return array
	 */
	public static function importFromWorkbook(array $wb, $forcedType = '', $apply = true) {
		$type = $forcedType !== '' ? strtolower(trim($forcedType)) : self::detectBankType($wb);
		if (!in_array($type, array('screening', 'gd14', 'gd12'), true)) {
			throw new Exception('Không nhận diện được loại workbook. Cần sheet 02_Bo_3_cau_hoi / 02_Bo_4_cau_hoi và (tuỳ chọn) 03_Quy_tac / 04_Ma_tran_*.');
		}

		if ($type === 'screening') {
			$bank = self::parseScreeningBank($wb);
			$out = array(
				'success' => true,
				'bank_type' => 'screening',
				'label' => 'GD11 — Sàng lọc 3 câu',
				'questions_count' => count($bank['questions']),
				'levels_count' => count($bank['levels']),
				'preview' => $bank,
			);
			if ($apply) {
				$saved = Leads_SalesVerifyService::saveScreeningBank($bank);
				$out['applied'] = true;
				$out['screening_bank'] = $saved;
				$out['message'] = 'Đã nạp bộ sàng lọc GD11 vào CRM (' . count($saved['questions']) . ' câu, '
					. count($saved['levels']) . ' mức).';
			} else {
				$out['applied'] = false;
				$out['message'] = 'Đã đọc bộ GD11 (chưa lưu).';
			}
			return $out;
		}

		if ($type === 'gd14') {
			$bank = self::parseGd14Bank($wb);
			$matrixCount = isset($bank['matrix']['rows']) ? count($bank['matrix']['rows']) : 0;
			$out = array(
				'success' => true,
				'bank_type' => 'gd14',
				'label' => 'GD14 — Câu hỏi 990k',
				'questions_count' => count($bank['questions']),
				'results_count' => count($bank['results']),
				'matrix_count' => $matrixCount,
				'preview' => $bank,
			);
			if ($apply) {
				$saved = Leads_SalesVerifyService::saveGd14QuestionBank($bank);
				$out['applied'] = true;
				$out['gd14_questions'] = $saved;
				$out['message'] = 'Đã nạp bộ câu 990k (GD14) vào CRM (' . count($saved['questions']) . ' câu, '
					. count($saved['results']) . ' dòng kết quả'
					. ($matrixCount > 0 ? (', ' . $matrixCount . ' tổ hợp ma trận') : '')
					. ').';
			} else {
				$out['applied'] = false;
				$out['message'] = 'Đã đọc bộ GD14 (chưa lưu).';
			}
			return $out;
		}

		// GD12 — đọc preview; logic chấm Online vẫn trong OnlineGd12Service (không dump ma trận 700).
		$questions = self::parseGenericQuestions($wb, true);
		$out = array(
			'success' => true,
			'bank_type' => 'gd12',
			'label' => 'GD12 — Bộ 4 câu Online',
			'questions_count' => count($questions),
			'preview' => array('questions' => $questions),
			'applied' => false,
			'message' => 'Đã đọc bộ 4 câu GD12 (' . count($questions) . ' câu). '
				. 'CRM Online hiện chấm theo công thức trong code (không nạp nguyên ma trận 700). '
				. 'Dùng sheet này để đối chiếu / cập nhật tay nếu cần.',
		);
		return $out;
	}

	protected static function detectBankType(array $wb) {
		$names = array();
		foreach ($wb['sheets'] as $sh) {
			$names[] = self::fold(isset($sh['name']) ? $sh['name'] : '');
		}
		$joined = implode(' | ', $names);
		if (strpos($joined, 'ma_tran_80') !== false || strpos($joined, 'ma tran 80') !== false
			|| strpos($joined, 'gd14') !== false || strpos($joined, 'tieu chuan 3') !== false) {
			return 'gd14';
		}
		if (strpos($joined, 'ma_tran_36') !== false || strpos($joined, 'ma tran 36') !== false) {
			return 'screening';
		}
		if (strpos($joined, 'ma_tran_700') !== false || strpos($joined, 'bo_4_cau') !== false || strpos($joined, 'bo 4 cau') !== false) {
			return 'gd12';
		}
		// Fallback: inspect guide / question sheet title (kể cả layout Phần 1 | Phần 2 cạnh nhau)
		foreach ($wb['sheets'] as $sh) {
			$rows = self::sheetRows($sh, $wb['shared']);
			$blob = '';
			foreach ($rows as $r => $cells) {
				if ($r > 8) {
					break;
				}
				foreach ($cells as $v) {
					$blob .= ' ' . self::fold($v);
				}
			}
			$title = isset($rows[1][1]) ? self::fold($rows[1][1]) : '';
			if (strpos($blob, 'phan 1') !== false && (strpos($blob, 'ma tran') !== false || strpos($blob, 'phan 2') !== false)) {
				return 'gd14';
			}
			if (strpos($title, '990') !== false || strpos($title, 'giai doan 1.4') !== false
				|| strpos($title, 'chan combo') !== false || strpos($blob, 'chan combo') !== false
				|| strpos($blob, 'bo 3 cau hoi') !== false) {
				return 'gd14';
			}
			if (strpos($title, 'sang loc') !== false || strpos($title, 'giai doan 1.1') !== false || strpos($title, 'phan nhom') !== false) {
				return 'screening';
			}
			if (strpos($title, 'bon cau') !== false || strpos($title, '4 cau') !== false || strpos($title, 'giai doan 1.2') !== false) {
				return 'gd12';
			}
		}
		// Sheet name Bo_3 + uppercase codes A/B → screening; lowercase a/b → gd14
		$bo = self::findSheet($wb, array('02_bo_3', 'bo_3_cau', 'bo 3 cau'));
		if ($bo) {
			$rows = self::sheetRows($bo, $wb['shared']);
			foreach ($rows as $cells) {
				$code = isset($cells[1]) ? trim((string) $cells[1]) : '';
				if ($code === 'a' || $code === 'b') {
					return 'gd14';
				}
				if ($code === 'A' || $code === 'B') {
					return 'screening';
				}
			}
			return 'screening';
		}
		if (self::findSheet($wb, array('02_bo_4', 'bo_4_cau', 'bo 4 cau'))) {
			return 'gd12';
		}
		return '';
	}

	protected static function parseScreeningBank(array $wb) {
		$questions = self::parseGenericQuestions($wb, false);
		if (count($questions) < 3) {
			throw new Exception('File GD11 thiếu bộ 3 câu (sheet 02_Bo_3_cau_hoi).');
		}
		// Normalize ids c1..c3
		$mapped = array();
		foreach (array_values($questions) as $i => $q) {
			$id = 'c' . ($i + 1);
			$mapped[] = array(
				'id' => $id,
				'label' => $q['label'],
				'required' => true,
				'active' => true,
				'core' => $i < 3,
				'options' => $q['options'],
			);
		}
		$levels = self::parseScreeningLevels($wb);
		if (empty($levels)) {
			$levels = Leads_SalesVerifyService::defaultScreeningBank();
			$levels = $levels['levels'];
		}
		return array('questions' => $mapped, 'levels' => $levels);
	}

	protected static function parseScreeningLevels(array $wb) {
		$sh = self::findSheet($wb, array('03_quy_tac', 'quy_tac', 'quy tac'));
		if (!$sh) {
			return array();
		}
		$rows = self::sheetRows($sh, $wb['shared']);
		$levels = array();
		$prio = 10;
		foreach ($rows as $r => $cells) {
			// Sheet 03: A=Bước B=Điều kiện C=Kết luận D=Mức độ tiềm năng
			$b = isset($cells[2]) ? trim((string) $cells[2]) : '';
			$c = isset($cells[3]) ? trim((string) $cells[3]) : '';
			$d = isset($cells[4]) ? trim((string) $cells[4]) : '';
			if ($b === '' || $d === '') {
				continue;
			}
			$fb = self::fold($b);
			$fc = self::fold($c);
			$fd = self::fold($d);
			if ($fb === 'dieu kien' || $fb === 'buoc' || $fd === 'muc do tiem nang' || strpos($fb, 'truong hop') !== false) {
				continue;
			}
			$code = '';
			$label = $d;
			$when = array();
			// Prefer cột D (mức độ) — tránh "dưới 500" trong điều kiện bị nhầm Siêu
			if ($fd === 'khong du dieu kien' || strpos($fd, 'khong du') !== false
				|| strpos($fc, 'khong du') !== false || (strpos($fb, 'loai') !== false && strpos($fd, 'binh') === false)) {
				$code = 'khong_du_dk';
				$label = 'Không đủ điều kiện';
				$when = array(array('q' => 'c1', 'op' => 'eq', 'value' => 'C'));
			} elseif (strpos($fd, 'sieu') !== false) {
				$code = 'sieu_tiem_nang';
				$label = 'Siêu tiềm năng';
				$when = array(
					array('q' => 'c1', 'op' => 'in', 'value' => 'A,B'),
					array('q' => 'c3', 'op' => 'eq', 'value' => 'F'),
				);
			} elseif (strpos($fd, 'tiem nang') !== false) {
				$code = 'tiem_nang';
				$label = 'Tiềm năng';
				$when = array(
					array('q' => 'c1', 'op' => 'in', 'value' => 'A,B'),
					array('q' => 'c2', 'op' => 'eq', 'value' => 'A'),
				);
			} elseif (strpos($fd, 'binh thuong') !== false || strpos($fb, 'con lai') !== false) {
				$code = 'binh_thuong';
				$label = 'Bình thường';
				$when = array(array('q' => 'c1', 'op' => 'in', 'value' => 'A,B'));
			} else {
				continue;
			}
			$exists = false;
			foreach ($levels as $lv) {
				if ($lv['code'] === $code) {
					$exists = true;
					break;
				}
			}
			if ($exists) {
				continue;
			}
			$levels[] = array(
				'code' => $code,
				'label' => $label,
				'priority' => $prio,
				'when' => $when,
			);
			$prio += 10;
		}
		return $levels;
	}

	protected static function parseGd14Bank(array $wb) {
		$questions = self::parseGenericQuestions($wb, false);
		if (count($questions) < 3) {
			throw new Exception('File GD14 thiếu bộ 3 câu (sheet 02_Bo_3_cau_hoi hoặc layout Phần 1 · Bộ 3 câu hỏi).');
		}
		$mapped = array();
		foreach (array_values($questions) as $i => $q) {
			$opts = array();
			foreach ($q['options'] as $opt) {
				$row = array(
					'code' => strtolower($opt['code']),
					'label' => $opt['label'],
				);
				if (!empty($opt['block'])) {
					$row['block'] = $opt['block'];
				}
				if (!empty($opt['variant'])) {
					$row['variant'] = $opt['variant'];
				}
				if (!empty($opt['group_label'])) {
					$row['group_label'] = $opt['group_label'];
				}
				$opts[] = $row;
			}
			$mapped[] = array(
				'id' => 'c' . ($i + 1),
				'label' => $q['label'],
				'options' => $opts,
			);
		}
		$results = self::parseGd14Results($wb, $questions);
		if (empty($results)) {
			$def = Leads_SalesVerifyService::defaultGd14QuestionBank();
			$results = $def['results'];
		}
		$matrix = self::parseGd14Matrix($wb);
		return array(
			'questions' => $mapped,
			'results' => $results,
			'matrix' => $matrix,
		);
	}

	/**
	 * Đọc Phần 2 · Ma trận 80 tổ hợp (cột STT → Khoá tra cứu).
	 * @return array{headers:string[],rows:array[]}
	 */
	protected static function parseGd14Matrix(array $wb) {
		$empty = array('headers' => array(), 'rows' => array());
		$sh = self::findGd14QuestionSheet($wb);
		if (!$sh) {
			return $empty;
		}
		$rows = self::sheetRows($sh, $wb['shared']);
		$headerRow = 0;
		$sttCol = 0;
		foreach ($rows as $r => $cells) {
			foreach ($cells as $c => $val) {
				if (self::fold($val) === 'stt') {
					$headerRow = (int) $r;
					$sttCol = (int) $c;
					break 2;
				}
			}
		}
		if ($headerRow <= 0 || $sttCol <= 0) {
			return $empty;
		}
		$headerMap = array();
		$headers = array();
		$maxCol = $sttCol;
		foreach ($rows[$headerRow] as $c => $val) {
			$c = (int) $c;
			if ($c < $sttCol) {
				continue;
			}
			$label = trim((string) $val);
			if ($label === '') {
				continue;
			}
			$key = self::matrixHeaderKey($label);
			if ($key === '') {
				continue;
			}
			$headerMap[$c] = $key;
			$headers[$key] = $label;
			if ($c > $maxCol) {
				$maxCol = $c;
			}
		}
		if (!isset($headerMap[$sttCol])) {
			$headerMap[$sttCol] = 'stt';
			$headers['stt'] = 'STT';
		}
		$outRows = array();
		foreach ($rows as $r => $cells) {
			if ((int) $r <= $headerRow) {
				continue;
			}
			$sttRaw = isset($cells[$sttCol]) ? trim((string) $cells[$sttCol]) : '';
			if ($sttRaw === '' || !preg_match('/^\d+$/', $sttRaw)) {
				continue;
			}
			$item = array('stt' => (int) $sttRaw);
			foreach ($headerMap as $c => $key) {
				if ($key === 'stt') {
					continue;
				}
				$item[$key] = isset($cells[$c]) ? trim((string) $cells[$c]) : '';
			}
			if (empty($item['key']) && !empty($item['c1']) && !empty($item['c2']) && !empty($item['c3'])) {
				$item['key'] = strtolower($item['c1'] . $item['c2'] . $item['c3']);
			}
			$outRows[] = $item;
			if (count($outRows) >= 200) {
				break;
			}
		}
		return array(
			'headers' => array_values($headers),
			'header_keys' => array_keys($headers),
			'rows' => $outRows,
		);
	}

	protected static function matrixHeaderKey($label) {
		$f = self::fold($label);
		if ($f === 'stt') {
			return 'stt';
		}
		if ($f === 'cau 1' || $f === 'c1') {
			return 'c1';
		}
		if ($f === 'cau 2' || $f === 'c2') {
			return 'c2';
		}
		if ($f === 'cau 3' || $f === 'c3') {
			return 'c3';
		}
		if (strpos($f, 'nhom khach') !== false) {
			return 'group';
		}
		if (strpos($f, 'mo hinh') !== false) {
			return 'model';
		}
		if (strpos($f, 'chan') !== false && strpos($f, 'cau 1') !== false) {
			return 'block1';
		}
		if (strpos($f, 'chan') !== false && strpos($f, 'cau 2') !== false) {
			return 'block2';
		}
		if (strpos($f, 'chan') !== false && strpos($f, 'cau 3') !== false) {
			return 'block3';
		}
		if (strpos($f, 'duoc moi') !== false || strpos($f, 'combo') !== false) {
			return 'invite';
		}
		if (strpos($f, 'bien the') !== false || strpos($f, 'loi kb') !== false) {
			return 'variant';
		}
		if (strpos($f, 'mau thuan') !== false) {
			return 'conflict';
		}
		if (strpos($f, 'khoa') !== false || strpos($f, 'tra cuu') !== false) {
			return 'key';
		}
		return '';
	}

	/**
	 * Sheet chứa bộ câu GD14 (02_Bo_* hoặc tab live "GD14 - Tieu chuan...").
	 */
	protected static function findGd14QuestionSheet(array $wb) {
		$sh = self::findSheet($wb, array(
			'02_bo_3', 'bo_3_cau', 'bo 3 cau', 'gd14', 'tieu chuan 3', 'tieu chuan',
		));
		if ($sh) {
			return $sh;
		}
		foreach ($wb['sheets'] as $candidate) {
			$rows = self::sheetRows($candidate, $wb['shared']);
			foreach ($rows as $r => $cells) {
				if ($r > 12) {
					break;
				}
				foreach ($cells as $val) {
					$f = self::fold($val);
					if (strpos($f, 'cau 1') !== false || strpos($f, 'phan 1') !== false) {
						return $candidate;
					}
				}
			}
		}
		return !empty($wb['sheets'][0]) ? $wb['sheets'][0] : null;
	}

	protected static function parseGd14Results(array $wb, array $questions) {
		$results = array();
		$prio = array('chan_moi' => 10, 'loi_tu_van' => 10, 'mau_thuan' => 10);

		// From question options: column meta if parsed
		foreach ($questions as $qi => $q) {
			$qid = 'c' . ($qi + 1);
			foreach ($q['options'] as $opt) {
				$code = strtolower($opt['code']);
				if (!empty($opt['block'])) {
					$results[] = array(
						'group' => 'chan_moi',
						'label' => 'Không mời Combo và Mở quán bài bản — ' . $opt['block'],
						'priority' => $prio['chan_moi'],
						'when' => array(array('q' => $qid, 'op' => 'eq', 'value' => $code)),
					);
					$prio['chan_moi'] += 10;
				}
				if (!empty($opt['variant'])) {
					$results[] = array(
						'group' => 'loi_tu_van',
						'label' => 'Lời tư vấn: ' . $opt['variant'],
						'priority' => $prio['loi_tu_van'],
						'when' => array(array('q' => $qid, 'op' => 'eq', 'value' => $code)),
					);
					$prio['loi_tu_van'] += 10;
				}
			}
		}

		// Quy tac sheet — explicit block conditions
		$sh = self::findSheet($wb, array('03_quy_tac', 'quy_tac'));
		if ($sh) {
			$rows = self::sheetRows($sh, $wb['shared']);
			foreach ($rows as $cells) {
				$cond = isset($cells[3]) ? trim((string) $cells[3]) : ''; // Căn cứ
				$label = isset($cells[2]) ? trim((string) $cells[2]) : '';
				if ($cond === '' || $label === '') {
					continue;
				}
				$when = self::parseGd14ConditionText($cond);
				if (empty($when)) {
					continue;
				}
				$results[] = array(
					'group' => 'chan_moi',
					'label' => 'Không mời Combo và Mở quán bài bản — ' . $label,
					'priority' => $prio['chan_moi'],
					'when' => $when,
				);
				$prio['chan_moi'] += 10;
			}
		}

		// Conflict rules (C1 hobby vs C2 not hobby)
		$results[] = array(
			'group' => 'mau_thuan',
			'label' => 'Hỏi lại câu 1 và câu 2 vì một bên là sở thích, bên kia không phải',
			'priority' => 10,
			'when' => array(
				array('q' => 'c1', 'op' => 'eq', 'value' => 'd'),
				array('q' => 'c2', 'op' => 'neq', 'value' => 'e'),
			),
		);
		$results[] = array(
			'group' => 'mau_thuan',
			'label' => 'Hỏi lại câu 1 và câu 2 vì một bên là sở thích, bên kia không phải',
			'priority' => 20,
			'when' => array(
				array('q' => 'c1', 'op' => 'neq', 'value' => 'd'),
				array('q' => 'c2', 'op' => 'eq', 'value' => 'e'),
			),
		);

		return $results;
	}

	/**
	 * Parse "Câu 2 = a" / "Câu 1 = d, hoặc Câu 2 = e"
	 */
	protected static function parseGd14ConditionText($text) {
		$text = trim((string) $text);
		if ($text === '') {
			return array();
		}
		// Only handle single equality for quay tac rows (compound OR split separately)
		if (preg_match_all('/c[aâ]u\s*(\d)\s*=\s*([a-z])/iu', $text, $m, PREG_SET_ORDER)) {
			$when = array();
			foreach ($m as $match) {
				$when[] = array(
					'q' => 'c' . $match[1],
					'op' => 'eq',
					'value' => strtolower($match[2]),
				);
			}
			// "hoặc" → for chan_moi we emit separate rules; here if multiple with hoặc, use first only
			// Caller creates one row per condition line typically "Câu 2 = a"
			if (count($when) === 1) {
				return $when;
			}
			if (preg_match('/ho[aặ]c/iu', $text) && count($when) >= 2) {
				// Return first; second handled if another row exists. Also add as 'in' if same q.
				$byQ = array();
				foreach ($when as $w) {
					$byQ[$w['q']][] = $w['value'];
				}
				$out = array();
				foreach ($byQ as $q => $vals) {
					$vals = array_values(array_unique($vals));
					if (count($vals) === 1) {
						$out[] = array('q' => $q, 'op' => 'eq', 'value' => $vals[0]);
					} else {
						$out[] = array('q' => $q, 'op' => 'in', 'value' => implode(',', $vals));
					}
				}
				// OR across different questions can't be one when-AND group — pick first clause only
				if (count($byQ) > 1) {
					$first = $when[0];
					return array($first);
				}
				return $out;
			}
			return $when;
		}
		return array();
	}

	/**
	 * @param array $wb
	 * @param bool $allowFour
	 * @return array list of {label, options:[{code,label,block?,variant?}]}
	 */
	protected static function parseGenericQuestions(array $wb, $allowFour) {
		$sh = $allowFour
			? self::findSheet($wb, array('02_bo_4', 'bo_4_cau', 'bo 4 cau'))
			: self::findGd14QuestionSheet($wb);
		if (!$sh && $allowFour) {
			$sh = self::findSheet($wb, array('02_bo_3', 'bo_3_cau', 'bo 3 cau'));
		}
		if (!$sh) {
			throw new Exception('Không tìm thấy sheet bộ câu hỏi (02_Bo_*_cau_hoi hoặc GD14 Phần 1).');
		}
		$rows = self::sheetRows($sh, $wb['shared']);
		$questions = array();
		$current = null;
		$maxQ = $allowFour ? 4 : 3;

		foreach ($rows as $r => $cells) {
			$a = isset($cells[1]) ? trim((string) $cells[1]) : '';
			$b = isset($cells[2]) ? trim((string) $cells[2]) : '';
			$c = isset($cells[3]) ? trim((string) $cells[3]) : '';
			$d = isset($cells[4]) ? trim((string) $cells[4]) : '';
			$e = isset($cells[5]) ? trim((string) $cells[5]) : '';
			$fa = self::fold($a);

			// Bỏ qua hàng tiêu đề Phần 2 / STT nếu dính cột A.
			if ($fa === 'stt' || strpos($fa, 'phan 2') === 0 || strpos($fa, 'ma tran') === 0) {
				continue;
			}

			if (preg_match('/^cau\s*(\d)/u', $fa, $m) || preg_match('/^câu\s*(\d)/u', mb_strtolower($a, 'UTF-8'), $m2)) {
				if ($current && !empty($current['options'])) {
					$questions[] = $current;
				}
				$num = isset($m[1]) ? (int) $m[1] : (isset($m2[1]) ? (int) $m2[1] : 0);
				if ($num > $maxQ) {
					$current = null;
					continue;
				}
				$label = $a;
				// Strip "CÂU N." / "CÂU N —" prefix
				$label = preg_replace('/^CÂU\s*\d+\s*[.\—\-–:]+\s*/u', '', $label);
				$label = preg_replace('/^Cau\s*\d+\s*[.\—\-–:]+\s*/iu', '', $label);
				$label = trim($label);
				$current = array(
					'label' => $label !== '' ? $label : ('Câu ' . $num),
					'options' => array(),
				);
				continue;
			}

			if (!$current) {
				continue;
			}
			// Option row: code in col A
			if (preg_match('/^[A-Za-z]$/', $a) && $b !== '') {
				$opt = array(
					'code' => $a,
					'label' => $b,
				);
				$fc = self::fold($c);
				if ($c !== '' && $fc !== 'nhom khach hang' && $fc !== 'mo hinh kinh doanh' && $fc !== 'nhom ngan sach' && $fc !== 'ma') {
					$opt['group_label'] = $c;
				}
				$fd = self::fold($d);
				if ($d !== '' && $fd !== 'chan combo / mo quan' && $fd !== 'chan' && $fd !== 'noi dung dap an') {
					$opt['block'] = $d;
				}
				$fe = self::fold($e);
				if ($e !== '' && $fe !== 'bien the loi tu van' && $fe !== 'ghi chu') {
					$opt['variant'] = $e;
				}
				// Clear block if header-like
				if (!empty($opt['block']) && (self::fold($opt['block']) === 'nhom khach hang' || self::fold($opt['block']) === 'mo hinh kinh doanh')) {
					unset($opt['block']);
				}
				$current['options'][] = $opt;
			}
		}
		if ($current && !empty($current['options'])) {
			$questions[] = $current;
		}
		return $questions;
	}

	protected static function findSheet(array $wb, array $needles) {
		foreach ($wb['sheets'] as $sh) {
			$n = self::fold(isset($sh['name']) ? $sh['name'] : '');
			foreach ($needles as $needle) {
				if (strpos($n, self::fold($needle)) !== false) {
					return $sh;
				}
			}
		}
		return null;
	}

	protected static function fold($s) {
		$s = trim(mb_strtolower((string) $s, 'UTF-8'));
		$map = array(
			'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
			'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
			'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
			'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
			'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
			'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y',
			'đ'=>'d',
		);
		$s = strtr($s, $map);
		$s = preg_replace('/[^a-z0-9]+/u', ' ', $s);
		return trim(preg_replace('/\s+/', ' ', $s));
	}

	protected static function openWorkbook($path) {
		$zip = new ZipArchive();
		if ($zip->open($path) !== true) {
			throw new Exception('Không mở được file xlsx.');
		}
		$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$shared = array();
		$ssXml = $zip->getFromName('xl/sharedStrings.xml');
		if ($ssXml !== false) {
			$sx = @simplexml_load_string($ssXml);
			if ($sx) {
				$sx->registerXPathNamespace('m', $ns);
				foreach ($sx->xpath('//m:si') as $si) {
					$shared[] = self::xmlText($si);
				}
			}
		}
		$wbXml = $zip->getFromName('xl/workbook.xml');
		$relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
		if ($wbXml === false || $relsXml === false) {
			$zip->close();
			throw new Exception('File xlsx không hợp lệ.');
		}
		$wb = simplexml_load_string($wbXml);
		$rels = simplexml_load_string($relsXml);
		$wb->registerXPathNamespace('m', $ns);
		$ridMap = array();
		foreach ($rels->Relationship as $rel) {
			$ridMap[(string) $rel['Id']] = (string) $rel['Target'];
		}
		$sheets = array();
		foreach ($wb->xpath('//m:sheets/m:sheet') as $s) {
			$name = (string) $s['name'];
			$rid = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
			if ($rid === '') {
				$rid = (string) $s['id'];
			}
			$target = isset($ridMap[$rid]) ? $ridMap[$rid] : '';
			if ($target === '') {
				continue;
			}
			// OOXML may use absolute package paths: "/xl/worksheets/sheet1.xml"
			$target = ltrim(str_replace('\\', '/', $target), '/');
			if (strpos($target, 'xl/') !== 0) {
				$target = 'xl/' . $target;
			}
			$xml = $zip->getFromName($target);
			$sheets[] = array('name' => $name, 'xml' => $xml !== false ? $xml : '');
		}
		$zip->close();
		return array('shared' => $shared, 'sheets' => $sheets);
	}

	protected static function xmlText($node) {
		$buf = '';
		if (!$node instanceof SimpleXMLElement) {
			return '';
		}
		foreach ($node->xpath('.//*[local-name()="t"]') as $t) {
			$buf .= (string) $t;
		}
		if ($buf === '' && isset($node->t)) {
			$buf = (string) $node->t;
		}
		return $buf;
	}

	/**
	 * Fetch workbook from Google Sheets API (same sheet names as Excel tiêu chuẩn).
	 * @param string $spreadsheetId
	 * @return array{shared:array,sheets:array}
	 */
	protected static function fetchWorkbookFromGoogleSheet($spreadsheetId) {
		require_once 'modules/Leads/models/SheetImportService.php';
		$sa = Leads_SheetImportService::getSetting('service_account_json', '');
		if (trim((string) $sa) === '') {
			throw new Exception('Chưa cấu hình Service Account Google Sheets (Tích hợp hệ thống → Google Sheet).');
		}
		$titles = Leads_SheetImportService::fetchSpreadsheetSheetTitles($spreadsheetId, $sa);
		if (empty($titles)) {
			throw new Exception('Spreadsheet không có sheet nào (hoặc SA chưa được share Viewer).');
		}
		$sheets = array();
		foreach ($titles as $title) {
			$title = trim((string) $title);
			if ($title === '') {
				continue;
			}
			// Quote sheet name for A1 notation when needed
			$quoted = preg_match('/[^A-Za-z0-9_]/', $title) ? ("'" . str_replace("'", "''", $title) . "'") : $title;
			// Phần 1 (A–E) + Phần 2 ma trận (tới ~AE) + tổng hợp.
			$range = $quoted . '!A1:AE500';
			try {
				$values = Leads_SheetImportService::fetchSheetValues($spreadsheetId, $range, $sa);
			} catch (Exception $e) {
				// Skip unreadable tabs; parsers only need 02_* / 03_* / 04_*
				continue;
			}
			$rows = array();
			foreach ($values as $i => $row) {
				if (!is_array($row)) {
					continue;
				}
				$r = $i + 1;
				foreach ($row as $j => $val) {
					if ($val === null || $val === '') {
						continue;
					}
					$rows[$r][$j + 1] = (string) $val;
				}
			}
			$sheets[] = array(
				'name' => $title,
				'xml' => '',
				'rows' => $rows,
			);
		}
		if (empty($sheets)) {
			throw new Exception('Không đọc được nội dung sheet nào từ Google Spreadsheet.');
		}
		return array('shared' => array(), 'sheets' => $sheets);
	}

	/**
	 * @return array<int,array<int,string>> row => 1-based col => value
	 */
	protected static function sheetRows(array $sheet, array $shared) {
		if (isset($sheet['rows']) && is_array($sheet['rows'])) {
			return $sheet['rows'];
		}
		$xml = isset($sheet['xml']) ? $sheet['xml'] : '';
		if ($xml === '') {
			return array();
		}
		$sx = @simplexml_load_string($xml);
		if (!$sx) {
			return array();
		}
		$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$sx->registerXPathNamespace('m', $ns);
		$out = array();
		// Use children($ns) for cells — nested xpath('./m:c') fails (undefined ns).
		// Attrs on namespaced children: use attributes(), not $c['r'].
		foreach ($sx->xpath('//m:sheetData/m:row') as $row) {
			$rowAttrs = $row->attributes();
			$r = $rowAttrs && isset($rowAttrs['r']) ? (int) $rowAttrs['r'] : (int) $row['r'];
			if ($r <= 0) {
				continue;
			}
			$cells = $row->children($ns)->c;
			if (!$cells) {
				continue;
			}
			foreach ($cells as $c) {
				$attrs = $c->attributes();
				$ref = $attrs && isset($attrs['r']) ? (string) $attrs['r'] : '';
				if (!preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
					continue;
				}
				$col = self::colToIndex($m[1]);
				$t = $attrs && isset($attrs['t']) ? (string) $attrs['t'] : '';
				$val = '';
				if ($t === 'inlineStr') {
					$val = self::xmlText($c);
				} elseif ($t === 's') {
					$v = isset($c->v) ? (string) $c->v : '';
					if ($v !== '' && isset($shared[(int) $v])) {
						$val = $shared[(int) $v];
					}
				} else {
					$val = isset($c->v) ? (string) $c->v : '';
					if ($val === '') {
						$val = self::xmlText($c);
					}
				}
				if ($val === '') {
					continue;
				}
				$out[$r][$col] = $val;
			}
		}
		ksort($out);
		return $out;
	}

	protected static function colToIndex($letters) {
		$n = 0;
		$letters = strtoupper($letters);
		$len = strlen($letters);
		for ($i = 0; $i < $len; $i++) {
			$n = $n * 26 + (ord($letters[$i]) - 64);
		}
		return $n;
	}
}
