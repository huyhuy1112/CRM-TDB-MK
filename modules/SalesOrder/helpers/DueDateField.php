<?php
/*+***********************************************************************************
 * SalesOrder — trường "Hẹn thu tiền" (mk_due_date).
 *
 * Ngày khách hàng hứa trả. Dùng cho:
 *  - Cảnh báo nhân viên phụ trách khi đến hạn / quá hạn (cron PaymentDueReminder).
 *  - Badge trạng thái trong panel chi tiết đơn hàng.
 *
 * Idempotent: gọi ensure() nhiều lần chỉ tạo cột + field 1 lần.
 *************************************************************************************/

class SalesOrder_DueDateField_Helper {

	const FIELD_NAME = 'mk_due_date';
	const FIELD_LABEL = 'Hẹn thu tiền';
	const APPOINT_COUNT_COLUMN = 'mk_due_appoint_count';
	const MAX_APPOINTMENTS = 3;

	/**
	 * Đảm bảo bảng + field tồn tại. Trả về tên field.
	 */
	public static function ensure() {
		static $done = false;
		if ($done) {
			return self::FIELD_NAME;
		}
		$done = true;

		try {
			$adb = PearDatabase::getInstance();
			$module = Vtiger_Module::getInstance('SalesOrder');
			if (!$module) {
				return self::FIELD_NAME;
			}

			$colRes = $adb->pquery('SHOW COLUMNS FROM vtiger_salesorder LIKE ?', array(self::FIELD_NAME));
			if (!$adb->num_rows($colRes)) {
				$adb->pquery(
					'ALTER TABLE vtiger_salesorder ADD COLUMN ' . self::FIELD_NAME . ' DATE NULL',
					array()
				);
			}

			$countRes = $adb->pquery('SHOW COLUMNS FROM vtiger_salesorder LIKE ?', array(self::APPOINT_COUNT_COLUMN));
			if (!$adb->num_rows($countRes)) {
				$adb->pquery(
					'ALTER TABLE vtiger_salesorder ADD COLUMN ' . self::APPOINT_COUNT_COLUMN . ' INT NOT NULL DEFAULT 0',
					array()
				);
			}

			$field = Vtiger_Field::getInstance(self::FIELD_NAME, $module);
			if (!$field) {
				$block = Vtiger_Block::getInstance('LBL_SO_INFORMATION', $module);
				if (!$block) {
					$blocks = Vtiger_Block::getAllForModule($module);
					$block = !empty($blocks) ? $blocks[0] : null;
				}
				if ($block) {
					$field = new Vtiger_Field();
					$field->name = self::FIELD_NAME;
					$field->label = self::FIELD_LABEL;
					$field->table = 'vtiger_salesorder';
					$field->column = self::FIELD_NAME;
					$field->columntype = 'DATE';
					$field->uitype = 23;
					$field->typeofdata = 'D~';
					$field->displaytype = 2;
					$field->quickcreate = 1;
					$field->summaryfield = 0;
					$block->addField($field);
				}
			}

			self::refreshFieldCaches($module);
		} catch (Exception $e) {
			// ignore — UI vẫn dùng được (đọc/ghi trực tiếp DB)
		} catch (Error $e) {
			// ignore
		}

		return self::FIELD_NAME;
	}

	/**
	 * Xoá cache field của module để mk_due_date được nhận diện ngay trong request.
	 */
	protected static function refreshFieldCaches($module) {
		try {
			$tabid = (int) $module->id;
			Vtiger_Cache::delete('ModuleFieldInfo', $module->name);
			Vtiger_Cache::delete('ModuleFieldInfo', $tabid);
			Vtiger_Cache::delete('ModuleFields', $tabid);
			Vtiger_Cache::delete('ModuleFields', $module->name);
			Vtiger_Cache::delete('fieldInfo', $tabid);
			Vtiger_Cache::delete('fieldInfo', $module->name);
			if (class_exists('VTCacheUtils')) {
				unset(VTCacheUtils::$lookupModuleFieldInfo[$tabid]);
				unset(VTCacheUtils::$_fieldinfo_cache[$tabid]);
			}
		} catch (Exception $e) {
			// best-effort
		} catch (Error $e) {
			// best-effort
		}
	}

	/**
	 * Cột đã tồn tại trong bảng chưa?
	 */
	public static function columnExists() {
		try {
			$adb = PearDatabase::getInstance();
			$res = $adb->pquery('SHOW COLUMNS FROM vtiger_salesorder LIKE ?', array(self::FIELD_NAME));
			return $adb->num_rows($res) > 0;
		} catch (Exception $e) {
			return false;
		} catch (Error $e) {
			return false;
		}
	}

	/**
	 * Đọc ngày hẹn thu tiền của đơn (YYYY-MM-DD hoặc rỗng).
	 * Đọc trực tiếp DB, không phụ thuộc ORM cache.
	 *
	 * @param int $soId
	 * @return string
	 */
	public static function readDueDate($soId) {
		$soId = (int) $soId;
		if ($soId <= 0 || !self::columnExists()) {
			return '';
		}
		try {
			$adb = PearDatabase::getInstance();
			$rs = $adb->pquery(
				'SELECT ' . self::FIELD_NAME . ' FROM vtiger_salesorder WHERE salesorderid = ?',
				array($soId)
			);
			if ($rs && $adb->num_rows($rs) > 0) {
				$raw = trim((string) $adb->query_result($rs, 0, self::FIELD_NAME));
				if ($raw !== '' && strpos($raw, '0000-00-00') !== 0) {
					return substr($raw, 0, 10);
				}
			}
		} catch (Exception $e) {
			// ignore
		} catch (Error $e) {
			// ignore
		}
		return '';
	}

	/**
	 * Ghi ngày hẹn thu tiền. Giá trị rỗng → NULL.
	 *
	 * @param int $soId
	 * @param string $date YYYY-MM-DD
	 * @return bool
	 */
	public static function writeDueDate($soId, $date) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return false;
		}
		$date = trim((string) $date);
		if ($date !== '') {
			if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
				$ts = strtotime($date);
				if ($ts === false) {
					return false;
				}
				$date = date('Y-m-d', $ts);
			}
		} else {
			$date = null;
		}
		try {
			self::ensure();
			if (!self::columnExists()) {
				return false;
			}
			$adb = PearDatabase::getInstance();
			$adb->pquery(
				'UPDATE vtiger_salesorder SET ' . self::FIELD_NAME . ' = ? WHERE salesorderid = ?',
				array($date, $soId)
			);
			return true;
		} catch (Exception $e) {
			return false;
		} catch (Error $e) {
			return false;
		}
	}

	/**
	 * Ngày hẹn còn hiệu lực không (đã qua chưa).
	 *
	 * @param string $dueDate YYYY-MM-DD
	 * @param string $today YYYY-MM-DD (mặc định hôm nay)
	 * @return bool
	 */
	public static function isOverdue($dueDate, $today = '') {
		$dueDate = trim((string) $dueDate);
		if ($dueDate === '') {
			return false;
		}
		if ($today === '') {
			$today = date('Y-m-d');
		}
		return strcmp($dueDate, $today) < 0;
	}

	/**
	 * Số ngày quá hạn (0 = chưa quá hạn).
	 *
	 * @param string $dueDate YYYY-MM-DD
	 * @param string $today YYYY-MM-DD
	 * @return int
	 */
	public static function overdueDays($dueDate, $today = '') {
		$dueDate = trim((string) $dueDate);
		if ($dueDate === '') {
			return 0;
		}
		if ($today === '') {
			$today = date('Y-m-d');
		}
		$a = strtotime($dueDate . ' 00:00:00');
		$b = strtotime($today . ' 00:00:00');
		if ($a === false || $b === false) {
			return 0;
		}
		$diff = (int) floor(($b - $a) / 86400);
		return $diff > 0 ? $diff : 0;
	}

	/**
	 * Số lần đã hẹn thu tiền (tối đa MAX_APPOINTMENTS = 3).
	 *
	 * @param int $soId
	 * @return int
	 */
	public static function readAppointCount($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return 0;
		}
		try {
			self::ensure();
			$adb = PearDatabase::getInstance();
			$rs = $adb->pquery(
				'SELECT ' . self::APPOINT_COUNT_COLUMN . ' FROM vtiger_salesorder WHERE salesorderid = ?',
				array($soId)
			);
			if ($rs && $adb->num_rows($rs) > 0) {
				$count = (int) $adb->query_result($rs, 0, self::APPOINT_COUNT_COLUMN);
				return $count > 0 ? $count : 0;
			}
		} catch (Exception $e) {
			return 0;
		} catch (Error $e) {
			return 0;
		}
		return 0;
	}

	/**
	 * Ghi số lần hẹn thu tiền.
	 *
	 * @param int $soId
	 * @param int $count
	 * @return bool
	 */
	public static function writeAppointCount($soId, $count) {
		$soId = (int) $soId;
		$count = (int) $count;
		if ($soId <= 0) {
			return false;
		}
		if ($count < 0) {
			$count = 0;
		}
		try {
			self::ensure();
			$adb = PearDatabase::getInstance();
			$adb->pquery(
				'UPDATE vtiger_salesorder SET ' . self::APPOINT_COUNT_COLUMN . ' = ? WHERE salesorderid = ?',
				array($count, $soId)
			);
			return true;
		} catch (Exception $e) {
			return false;
		} catch (Error $e) {
			return false;
		}
	}

	/**
	 * Khi lưu/hẹn lại ngày thu tiền: tăng bộ đếm nếu ngày đổi và còn slot.
	 * Trả về array {ok, count, message, due_date}.
	 *
	 * @param int $soId
	 * @param string $newDate YYYY-MM-DD
	 * @param bool $forceReschedule true = nút Hẹn lại (bắt buộc tăng count)
	 * @return array
	 */
	public static function appointDueDate($soId, $newDate, $forceReschedule = false) {
		$soId = (int) $soId;
		$newDate = trim((string) $newDate);
		$out = array(
			'ok' => false,
			'count' => 0,
			'due_date' => '',
			'message' => '',
			'max' => self::MAX_APPOINTMENTS,
		);
		if ($soId <= 0) {
			$out['message'] = 'Thiếu mã đơn hàng.';
			return $out;
		}
		if ($newDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
			$out['message'] = 'Ngày hẹn thu tiền không hợp lệ.';
			return $out;
		}
		self::ensure();
		$current = self::readDueDate($soId);
		$count = self::readAppointCount($soId);
		// Có ngày cũ rồi mà count = 0 (đơn cũ) → coi như đã dùng 1 lần.
		if ($current !== '' && $count <= 0) {
			$count = 1;
			self::writeAppointCount($soId, $count);
		}
		$out['count'] = $count;
		$sameDate = ($current !== '' && $current === $newDate);
		if ($forceReschedule || (!$sameDate && $newDate !== '')) {
			if ($sameDate && $forceReschedule) {
				$out['message'] = 'Chọn ngày hẹn mới khác ngày hiện tại.';
				return $out;
			}
			if ($current === '') {
				// Lần hẹn đầu tiên.
				if ($count <= 0) {
					$count = 1;
				}
			} else {
				if ($count >= self::MAX_APPOINTMENTS) {
					$out['message'] = 'Đã hết 3 lần hẹn thu tiền. Không thể hẹn lại thêm.';
					return $out;
				}
				$count = $count + 1;
			}
		}
		if (!self::writeDueDate($soId, $newDate)) {
			$out['message'] = 'Không lưu được ngày hẹn thu tiền.';
			return $out;
		}
		self::writeAppointCount($soId, $count);
		$out['ok'] = true;
		$out['count'] = $count;
		$out['due_date'] = $newDate;
		$out['message'] = 'Đã hẹn thu tiền (' . $count . '/' . self::MAX_APPOINTMENTS . ').';
		/* Hẹn lại thu tiền → đóng cảnh báo thu tiền hiện tại (cảnh báo mới sẽ tạo khi đến hạn). */
		try {
			require_once 'modules/Vtiger/models/CareActivityService.php';
			$label = 'Hẹn lại thu tiền · ' . date('d/m/Y', strtotime($newDate));
			Vtiger_CareActivityService::resolveAlertsForRecord(
				'SalesOrder',
				$soId,
				$label,
				'Lần hẹn ' . $count . '/' . self::MAX_APPOINTMENTS,
				0
			);
		} catch (Exception $e) {
			// ignore
		} catch (Error $e) {
			// ignore
		}
		return $out;
	}

	/**
	 * Còn được hẹn lại không?
	 *
	 * @param int $soId
	 * @return bool
	 */
	public static function canReschedule($soId) {
		$count = self::readAppointCount($soId);
		$current = self::readDueDate($soId);
		if ($current !== '' && $count <= 0) {
			$count = 1;
		}
		return $count < self::MAX_APPOINTMENTS;
	}
}
