<?php
/**
 * Ghi chú list + lịch liên hệ/CS tiếp theo + chuông nhắc (kiểu R1).
 * Table: bace_notes_follow_up
 */
class Vtiger_NotesFollowUp_Helper {

	const TABLE = 'bace_notes_follow_up';

	/** @var array */
	protected static $allowedModules = array(
		'Leads',
		'Contacts',
		'Potentials',
		'Accounts',
		'ServiceContracts',
	);

	public static function ensureSchema($adb = null) {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
				`module` VARCHAR(64) NOT NULL,
				`recordid` INT UNSIGNED NOT NULL,
				`follow_up_at` DATETIME NULL,
				`modified_at` DATETIME NOT NULL,
				PRIMARY KEY (`module`, `recordid`),
				KEY `idx_nfu_due` (`follow_up_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			array()
		);
	}

	public static function normalizeModule($module) {
		$module = trim((string) $module);
		if (in_array($module, self::$allowedModules, true)) {
			return $module;
		}
		return '';
	}

	/**
	 * @param string $raw datetime-local or Y-m-d H:i:s
	 * @return string '' or Y-m-d H:i:s
	 */
	public static function normalizeDateTime($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}
		$raw = str_replace('T', ' ', $raw);
		if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw)) {
			$raw .= ':00';
		}
		$ts = strtotime($raw);
		if ($ts === false) {
			return '';
		}
		return date('Y-m-d H:i:s', $ts);
	}

	/**
	 * @return array{follow_up_at:string,follow_up_label:string,follow_up_overdue:bool,follow_up_due_soon:bool}
	 */
	public static function metaFromAt($followUpAt) {
		$followUpAt = self::normalizeDateTime($followUpAt);
		$meta = array(
			'follow_up_at' => $followUpAt,
			'follow_up_label' => '',
			'follow_up_overdue' => false,
			'follow_up_due_soon' => false,
		);
		if ($followUpAt === '') {
			return $meta;
		}
		$ts = strtotime($followUpAt);
		if ($ts === false) {
			$meta['follow_up_at'] = '';
			return $meta;
		}
		$meta['follow_up_label'] = date('d/m/Y H:i', $ts);
		$now = time();
		if ($ts <= $now) {
			$meta['follow_up_overdue'] = true;
		} elseif ($ts <= $now + 86400) {
			$meta['follow_up_due_soon'] = true;
		}
		return $meta;
	}

	/**
	 * @param int[] $recordIds
	 * @return array<int,array>
	 */
	public static function mapForModule($module, array $recordIds) {
		$module = self::normalizeModule($module);
		$ids = array();
		foreach ($recordIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		if ($module === '' || empty($ids)) {
			return array();
		}
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$ids = array_values($ids);
		$ph = implode(',', array_fill(0, count($ids), '?'));
		$params = array_merge(array($module), $ids);
		$res = $adb->pquery(
			'SELECT recordid, follow_up_at FROM `' . self::TABLE . '`
			 WHERE module = ? AND recordid IN (' . $ph . ')',
			$params
		);
		$out = array();
		if (!$res) {
			return $out;
		}
		while ($row = $adb->fetchByAssoc($res)) {
			$rid = (int) $row['recordid'];
			$meta = self::metaFromAt(isset($row['follow_up_at']) ? $row['follow_up_at'] : '');
			$out[$rid] = $meta;
		}
		return $out;
	}

	/**
	 * Attach notes_follow_up_* onto list rows (mutates).
	 * @param array $records
	 * @return array
	 */
	public static function enrichRecords($module, array $records) {
		$module = self::normalizeModule($module);
		if ($module === '' || empty($records)) {
			return $records;
		}
		$ids = array();
		foreach ($records as $r) {
			$id = 0;
			if (isset($r['crmid'])) {
				$id = (int) $r['crmid'];
			} elseif (isset($r['id']) && is_numeric($r['id'])) {
				$id = (int) $r['id'];
			}
			if ($id > 0) {
				$ids[] = $id;
			}
		}
		$map = self::mapForModule($module, $ids);
		foreach ($records as &$r) {
			$id = 0;
			if (isset($r['crmid'])) {
				$id = (int) $r['crmid'];
			} elseif (isset($r['id']) && is_numeric($r['id'])) {
				$id = (int) $r['id'];
			}
			$meta = isset($map[$id]) ? $map[$id] : self::metaFromAt('');
			$r['notes_follow_up_at'] = $meta['follow_up_at'];
			$r['notes_follow_up_label'] = $meta['follow_up_label'];
			$r['notes_follow_up_overdue'] = !empty($meta['follow_up_overdue']);
			$r['notes_follow_up_due_soon'] = !empty($meta['follow_up_due_soon']);
		}
		unset($r);
		return $records;
	}

	public static function saveFollowUpAt($module, $recordId, $followUpAt) {
		$module = self::normalizeModule($module);
		$recordId = (int) $recordId;
		if ($module === '' || $recordId <= 0) {
			throw new Exception('Record không hợp lệ.');
		}
		$followUpAt = self::normalizeDateTime($followUpAt);
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$now = date('Y-m-d H:i:s');
		if ($followUpAt === '') {
			$adb->pquery(
				'DELETE FROM `' . self::TABLE . '` WHERE module = ? AND recordid = ?',
				array($module, $recordId)
			);
		} else {
			$adb->pquery(
				'INSERT INTO `' . self::TABLE . '` (module, recordid, follow_up_at, modified_at)
				 VALUES (?,?,?,?)
				 ON DUPLICATE KEY UPDATE follow_up_at = VALUES(follow_up_at), modified_at = VALUES(modified_at)',
				array($module, $recordId, $followUpAt, $now)
			);
		}
		return self::metaFromAt($followUpAt);
	}

	/**
	 * Lưu description (notes) trên crmentity.
	 */
	public static function saveDescription($module, $recordId, $notes) {
		$module = self::normalizeModule($module);
		$recordId = (int) $recordId;
		if ($module === '' || $recordId <= 0) {
			throw new Exception('Record không hợp lệ.');
		}
		if (!Users_Privileges_Model::isPermitted($module, 'EditView', $recordId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$notes = trim((string) $notes);
		$record = Vtiger_Record_Model::getInstanceById($recordId, $module);
		$record->set('mode', 'edit');
		$record->set('description', $notes);
		$record->save();
		return $notes;
	}

	protected static function cancelScheduledAlert($sourceKey) {
		$sourceKey = trim((string) $sourceKey);
		if ($sourceKey === '') {
			return;
		}
		require_once 'modules/Vtiger/models/NotificationSchedule.php';
		Vtiger_NotificationSchedule::ensureSchema();
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'DELETE FROM bace_notification_schedule
			 WHERE delivered_at IS NULL AND source_key = ?',
			array($sourceKey)
		);
	}

	/**
	 * Lên lịch chuông Modern Notifications (giống R1).
	 */
	public static function scheduleAlert($module, $recordId, $followUpAt, $displayName = '', $userId = null) {
		global $current_user;
		$module = self::normalizeModule($module);
		$recordId = (int) $recordId;
		$followUpAt = self::normalizeDateTime($followUpAt);
		require_once 'modules/Vtiger/models/NotificationSchedule.php';
		$sourceKey = 'notes_fu_' . $module . '_' . $recordId;
		// Exact key only — prefix cancel would wipe sibling ids (e.g. 12 vs 123).
		self::cancelScheduledAlert($sourceKey);
		if ($module === '' || $recordId <= 0 || $followUpAt === '') {
			return array('scheduled' => false);
		}
		$userId = (int) $userId;
		if ($userId <= 0 && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		if ($userId <= 0) {
			$adb = PearDatabase::getInstance();
			$res = $adb->pquery(
				'SELECT smownerid FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
				array($recordId)
			);
			if ($res && $adb->num_rows($res) > 0) {
				$userId = (int) $adb->query_result($res, 0, 'smownerid');
			}
		}
		if ($userId <= 0) {
			return array('scheduled' => false, 'error' => 'no_user');
		}
		$displayName = trim((string) $displayName);
		if ($displayName === '') {
			$displayName = '#' . $recordId;
		}
		$modLabel = $module;
		if ($module === 'Contacts') {
			$modLabel = 'KH';
		} elseif ($module === 'Leads') {
			$modLabel = 'Lead';
		} elseif ($module === 'Potentials') {
			$modLabel = 'Opp';
		} elseif ($module === 'Accounts') {
			$modLabel = 'Túi Bao';
		} elseif ($module === 'ServiceContracts') {
			$modLabel = 'Chủ quán';
		}
		$whenLabel = date('d/m/Y H:i', strtotime($followUpAt));
		$message = '[' . $modLabel . '] Nhắc liên hệ/CS: ' . $displayName . ' · ' . $whenLabel;
		$id = Vtiger_NotificationSchedule::schedule(
			$userId,
			$module,
			$recordId,
			$message,
			$followUpAt,
			$sourceKey
		);
		return array('scheduled' => $id > 0, 'schedule_id' => $id, 'deliver_at' => $followUpAt);
	}

	/**
	 * Save notes + follow-up + alert in one shot.
	 * @param array $opts notes_field=description|business_note, name=, userId=
	 * @return array
	 */
	public static function save($module, $recordId, $notes, $followUpAt, array $opts = array()) {
		$module = self::normalizeModule($module);
		$recordId = (int) $recordId;
		if ($module === '' || $recordId <= 0) {
			throw new Exception('Record không hợp lệ.');
		}
		$notesField = isset($opts['notes_field']) ? trim((string) $opts['notes_field']) : 'description';
		if ($notesField === '') {
			$notesField = 'description';
		}
		$savedNotes = '';
		if ($notesField === 'business_note' && ($module === 'Accounts' || $module === 'ServiceContracts')) {
			if ($module === 'Accounts') {
				require_once 'modules/Accounts/models/ModernService.php';
				Accounts_ModernService::saveInline($recordId, array('business_note' => $notes));
			} else {
				require_once 'modules/ServiceContracts/models/ModernService.php';
				ServiceContracts_ModernService::saveInlineFranchise($recordId, array('business_note' => $notes));
			}
			$savedNotes = trim((string) $notes);
		} else {
			$savedNotes = self::saveDescription($module, $recordId, $notes);
		}
		$meta = self::saveFollowUpAt($module, $recordId, $followUpAt);
		$name = isset($opts['name']) ? (string) $opts['name'] : '';
		$userId = isset($opts['userId']) ? (int) $opts['userId'] : null;
		$alert = self::scheduleAlert($module, $recordId, $meta['follow_up_at'], $name, $userId);
		return array(
			'success' => true,
			'notes' => $savedNotes,
			'notes_field' => $notesField,
			'notes_follow_up_at' => $meta['follow_up_at'],
			'notes_follow_up_label' => $meta['follow_up_label'],
			'notes_follow_up_overdue' => !empty($meta['follow_up_overdue']),
			'notes_follow_up_due_soon' => !empty($meta['follow_up_due_soon']),
			'alert' => $alert,
		);
	}
}
