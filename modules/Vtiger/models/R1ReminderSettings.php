<?php
/*+***********************************************************************************
 * Company-wide Offline reminder settings (admin-only) — R1 / R2 / R3 / R4.
 * Defaults: 08:00–16:30, gap 3h, max 3 attempts, Mon–Sun.
 * Legacy key "company" = R1.
 *************************************************************************************/

class Vtiger_R1ReminderSettings {

	const TABLE = 'bace_r1_reminder_settings';
	/** @deprecated use STAGE_R1 — kept for callers of get()/save() without stage */
	const SETTINGS_KEY = 'company';

	const STAGE_R1 = 'r1';
	const STAGE_R2 = 'r2';
	const STAGE_R3 = 'r3';
	const STAGE_R4 = 'r4';

	public static function stageKeys() {
		return array(self::STAGE_R1, self::STAGE_R2, self::STAGE_R3, self::STAGE_R4);
	}

	public static function stageMeta() {
		return array(
			self::STAGE_R1 => array(
				'title' => 'Nhắc R1 / Hẹn gọi lại',
				'desc' => 'Chuông nhắc khi khách hẹn gọi lại / liên hệ lỗi (Offline bước 1). Ngoài khung giờ, nhắc dồn sang giờ mở cửa ngày làm việc tiếp theo.',
				'save_label' => 'Lưu lịch R1',
			),
			self::STAGE_R2 => array(
				'title' => 'Nhắc R2 / Chưa chốt lịch',
				'desc' => 'Khung nhắc khi khách chưa xác nhận / hẹn lịch lại Offline (bước 2). Số lần tối đa áp dụng khi đếm R2.',
				'save_label' => 'Lưu lịch R2',
			),
			self::STAGE_R3 => array(
				'title' => 'Nhắc R3 / Không đến lớp',
				'desc' => 'Khung nhắc sau no-show / điểm danh Offline (bước 3). Số lần tối đa: “Không gọi được” trước khi Dừng CSKH tạm.',
				'save_label' => 'Lưu lịch R3',
			),
			self::STAGE_R4 => array(
				'title' => 'Nhắc R4 / Không đủ điều kiện',
				'desc' => 'Khung nhắc khi chuyển chương trình / không đủ ĐK Offline (bước 4).',
				'save_label' => 'Lưu lịch R4',
			),
		);
	}

	public static function defaults($stage = self::STAGE_R1) {
		$stage = self::normalizeStage($stage);
		$base = array(
			'work_start' => '08:00',
			'work_end' => '16:30',
			'gap_hours' => 3,
			'max_attempts' => 3,
			'work_days' => '1,2,3,4,5,6,7', // 1=Mon … 7=Sun
		);
		// R2–R4: mặc định cùng khung; có thể chỉnh riêng trên UI.
		return $base;
	}

	public static function normalizeStage($stage) {
		$stage = strtolower(trim((string) $stage));
		if ($stage === '' || $stage === 'company' || $stage === 'callback') {
			return self::STAGE_R1;
		}
		if (!in_array($stage, self::stageKeys(), true)) {
			return self::STAGE_R1;
		}
		return $stage;
	}

	/** DB row key for a stage (r1 stored as legacy "company"). */
	public static function storageKey($stage) {
		$stage = self::normalizeStage($stage);
		return $stage === self::STAGE_R1 ? self::SETTINGS_KEY : $stage;
	}

	public static function ensureSchema($adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery(
			"CREATE TABLE IF NOT EXISTS " . self::TABLE . " (
				settings_key VARCHAR(32) NOT NULL PRIMARY KEY,
				work_start VARCHAR(8) NOT NULL DEFAULT '08:00',
				work_end VARCHAR(8) NOT NULL DEFAULT '16:30',
				gap_hours TINYINT UNSIGNED NOT NULL DEFAULT 3,
				max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
				work_days VARCHAR(32) NOT NULL DEFAULT '1,2,3,4,5,6,7',
				updated_at DATETIME NULL,
				updated_by INT UNSIGNED NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			array()
		);
		foreach (self::stageKeys() as $stage) {
			self::ensureStageRow($adb, $stage);
		}
		// Migrate old default 16:00 → 16:30 only if admin chưa từng lưu tay (R1/company).
		$res = $adb->pquery(
			'SELECT work_end, updated_by FROM ' . self::TABLE . ' WHERE settings_key = ?',
			array(self::SETTINGS_KEY)
		);
		if ($res && $adb->num_rows($res) > 0) {
			$curEnd = trim((string) $adb->query_result($res, 0, 'work_end'));
			$updBy = $adb->query_result($res, 0, 'updated_by');
			if ($curEnd === '16:00' && ($updBy === null || $updBy === '' || (int) $updBy <= 0)) {
				$adb->pquery(
					'UPDATE ' . self::TABLE . ' SET work_end = ?, updated_at = ? WHERE settings_key = ?',
					array('16:30', date('Y-m-d H:i:s'), self::SETTINGS_KEY)
				);
			}
		}
	}

	protected static function ensureStageRow($adb, $stage) {
		$key = self::storageKey($stage);
		$exists = $adb->pquery(
			'SELECT settings_key FROM ' . self::TABLE . ' WHERE settings_key = ?',
			array($key)
		);
		if ($exists && $adb->num_rows($exists) > 0) {
			return;
		}
		// Seed R2–R4 from current R1/company if present.
		$seed = self::defaults($stage);
		if ($stage !== self::STAGE_R1) {
			$r1Res = $adb->pquery(
				'SELECT work_start, work_end, gap_hours, max_attempts, work_days FROM ' . self::TABLE . ' WHERE settings_key = ?',
				array(self::SETTINGS_KEY)
			);
			if ($r1Res && $adb->num_rows($r1Res) > 0) {
				$row = $adb->query_result_rowdata($r1Res, 0);
				$seed = array(
					'work_start' => self::normalizeTime(isset($row['work_start']) ? $row['work_start'] : $seed['work_start']),
					'work_end' => self::normalizeTime(isset($row['work_end']) ? $row['work_end'] : $seed['work_end']),
					'gap_hours' => max(1, min(24, (int) (isset($row['gap_hours']) ? $row['gap_hours'] : $seed['gap_hours']))),
					'max_attempts' => max(1, min(20, (int) (isset($row['max_attempts']) ? $row['max_attempts'] : $seed['max_attempts']))),
					'work_days' => self::normalizeDays(isset($row['work_days']) ? $row['work_days'] : $seed['work_days']),
				);
			}
		}
		$adb->pquery(
			'INSERT INTO ' . self::TABLE . '
				(settings_key, work_start, work_end, gap_hours, max_attempts, work_days, updated_at)
			 VALUES (?,?,?,?,?,?,?)',
			array(
				$key,
				$seed['work_start'],
				$seed['work_end'],
				$seed['gap_hours'],
				$seed['max_attempts'],
				$seed['work_days'],
				date('Y-m-d H:i:s'),
			)
		);
	}

	/**
	 * @param string $stage r1|r2|r3|r4 (default r1 / company)
	 */
	public static function get($stage = self::STAGE_R1) {
		self::ensureSchema();
		$stage = self::normalizeStage($stage);
		$key = self::storageKey($stage);
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT work_start, work_end, gap_hours, max_attempts, work_days
			 FROM ' . self::TABLE . ' WHERE settings_key = ?',
			array($key)
		);
		$d = self::defaults($stage);
		if (!$res || $adb->num_rows($res) < 1) {
			$d['stage'] = $stage;
			return $d;
		}
		$row = $adb->query_result_rowdata($res, 0);
		return array(
			'stage' => $stage,
			'work_start' => self::normalizeTime(isset($row['work_start']) ? $row['work_start'] : $d['work_start']),
			'work_end' => self::normalizeTime(isset($row['work_end']) ? $row['work_end'] : $d['work_end']),
			'gap_hours' => max(1, min(24, (int) (isset($row['gap_hours']) ? $row['gap_hours'] : $d['gap_hours']))),
			'max_attempts' => max(1, min(20, (int) (isset($row['max_attempts']) ? $row['max_attempts'] : $d['max_attempts']))),
			'work_days' => self::normalizeDays(isset($row['work_days']) ? $row['work_days'] : $d['work_days']),
		);
	}

	/** @return array stage => settings */
	public static function getAll() {
		$out = array();
		foreach (self::stageKeys() as $stage) {
			$out[$stage] = self::get($stage);
		}
		return $out;
	}

	public static function getMaxAttempts($stage = self::STAGE_R1) {
		$cfg = self::get($stage);
		return max(1, min(20, (int) $cfg['max_attempts']));
	}

	public static function getGapHours($stage = self::STAGE_R1) {
		$cfg = self::get($stage);
		return max(1, min(24, (int) $cfg['gap_hours']));
	}

	/**
	 * @param array $input
	 * @param int $userId
	 * @param string $stage
	 */
	public static function save(array $input, $userId = 0, $stage = self::STAGE_R1) {
		self::ensureSchema();
		$stage = self::normalizeStage(isset($input['stage']) ? $input['stage'] : $stage);
		$key = self::storageKey($stage);
		$cur = self::get($stage);
		$workStart = self::normalizeTime(isset($input['work_start']) ? $input['work_start'] : $cur['work_start']);
		$workEnd = self::normalizeTime(isset($input['work_end']) ? $input['work_end'] : $cur['work_end']);
		$gap = max(1, min(24, (int) (isset($input['gap_hours']) ? $input['gap_hours'] : $cur['gap_hours'])));
		$max = max(1, min(20, (int) (isset($input['max_attempts']) ? $input['max_attempts'] : $cur['max_attempts'])));
		$days = self::normalizeDays(isset($input['work_days']) ? $input['work_days'] : $cur['work_days']);
		if (strcmp($workStart, $workEnd) >= 0) {
			throw new Exception('Giờ kết thúc phải sau giờ bắt đầu.');
		}
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'UPDATE ' . self::TABLE . ' SET
				work_start=?, work_end=?, gap_hours=?, max_attempts=?, work_days=?,
				updated_at=?, updated_by=?
			 WHERE settings_key=?',
			array(
				$workStart,
				$workEnd,
				$gap,
				$max,
				$days,
				date('Y-m-d H:i:s'),
				(int) $userId > 0 ? (int) $userId : null,
				$key,
			)
		);
		return self::get($stage);
	}

	/**
	 * Add $hours from $fromYmdHis, then snap into next valid work window for $stage.
	 */
	public static function addGapWithinBusinessHours($fromYmdHis = null, $hours = null, $stage = self::STAGE_R1) {
		$cfg = self::get($stage);
		if ($hours === null) {
			$hours = (int) $cfg['gap_hours'];
		}
		$hours = max(0, (int) $hours);
		$from = $fromYmdHis ? strtotime($fromYmdHis) : time();
		if (!$from) {
			$from = time();
		}
		$candidate = $from + ($hours * 3600);
		return self::snapToBusinessHours(date('Y-m-d H:i:s', $candidate), $cfg);
	}

	public static function snapToBusinessHours($ymdHis, array $cfg = null) {
		if ($cfg === null) {
			$cfg = self::get();
		}
		$ts = strtotime($ymdHis);
		if (!$ts) {
			$ts = time();
		}
		$dayMap = self::workDaySet($cfg['work_days']);
		$startParts = explode(':', $cfg['work_start']);
		$endParts = explode(':', $cfg['work_end']);
		$startH = (int) $startParts[0];
		$startM = isset($startParts[1]) ? (int) $startParts[1] : 0;
		$endH = (int) $endParts[0];
		$endM = isset($endParts[1]) ? (int) $endParts[1] : 0;

		for ($i = 0; $i < 14; $i++) {
			$dow = (int) date('N', $ts); // 1–7
			$hm = ((int) date('H', $ts)) * 60 + (int) date('i', $ts);
			$startMin = $startH * 60 + $startM;
			$endMin = $endH * 60 + $endM;
			$isWorkDay = isset($dayMap[$dow]);

			if ($isWorkDay && $hm >= $startMin && $hm < $endMin) {
				return date('Y-m-d H:i:s', $ts);
			}
			if ($isWorkDay && $hm < $startMin) {
				return date('Y-m-d', $ts) . sprintf(' %02d:%02d:00', $startH, $startM);
			}
			$ts = strtotime(date('Y-m-d', $ts) . ' +1 day');
			$ts = strtotime(date('Y-m-d', $ts) . sprintf(' %02d:%02d:00', $startH, $startM));
		}
		return date('Y-m-d H:i:s', $ts);
	}

	protected static function normalizeTime($raw) {
		$raw = trim((string) $raw);
		if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $raw, $m)) {
			$h = max(0, min(23, (int) $m[1]));
			$min = max(0, min(59, (int) $m[2]));
			return sprintf('%02d:%02d', $h, $min);
		}
		return '08:00';
	}

	protected static function normalizeDays($raw) {
		if (is_array($raw)) {
			$parts = $raw;
		} else {
			$parts = preg_split('/\s*,\s*/', trim((string) $raw));
		}
		$out = array();
		foreach ($parts as $p) {
			$n = (int) $p;
			if ($n >= 1 && $n <= 7) {
				$out[$n] = $n;
			}
		}
		if (!$out) {
			return '1,2,3,4,5,6,7';
		}
		ksort($out);
		return implode(',', array_values($out));
	}

	protected static function workDaySet($daysCsv) {
		$set = array();
		foreach (explode(',', (string) $daysCsv) as $p) {
			$n = (int) $p;
			if ($n >= 1 && $n <= 7) {
				$set[$n] = true;
			}
		}
		if (!$set) {
			for ($i = 1; $i <= 7; $i++) {
				$set[$i] = true;
			}
		}
		return $set;
	}

	public static function isAdminUser($user = null) {
		if ($user === null) {
			$user = Users_Record_Model::getCurrentUserModel();
		}
		if (!$user) {
			return false;
		}
		if (method_exists($user, 'isAdminUser') && $user->isAdminUser()) {
			return true;
		}
		if (method_exists($user, 'is_admin') && $user->is_admin === 'on') {
			return true;
		}
		return false;
	}
}
