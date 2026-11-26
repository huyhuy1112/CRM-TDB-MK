<?php
/**
 * Lịch sử tác động chăm sóc. Thông báo chỉ nên tắt sau khi đã ghi một dòng ở đây.
 */
class Vtiger_CareActivityService {

	public static function install() {
		static $done = false;
		if ($done) {
			return;
		}
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_care_activity (
				id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				module VARCHAR(32) NOT NULL,
				record_id INT UNSIGNED NOT NULL,
				step_code VARCHAR(32) NOT NULL,
				result_label VARCHAR(255) NOT NULL,
				note TEXT NULL,
				user_id INT UNSIGNED NULL,
				user_name VARCHAR(128) NULL,
				created_at DATETIME NOT NULL,
				KEY idx_care_record (module, record_id, created_at)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			array()
		);
		$done = true;
	}

	public static function log($module, $recordId, $stepCode, $resultLabel, $note = '', $userId = null) {
		$recordId = (int) $recordId;
		$module = trim((string) $module);
		$resultLabel = trim((string) $resultLabel);
		if ($recordId <= 0 || $module === '' || $resultLabel === '') {
			return 0;
		}
		global $current_user;
		if ($userId === null || (int) $userId <= 0) {
			$userId = (!empty($current_user) && !empty($current_user->id)) ? (int) $current_user->id : 0;
		}
		self::install();
		$adb = PearDatabase::getInstance();
		$userName = '';
		if ((int) $userId > 0) {
			$res = $adb->pquery('SELECT first_name, last_name, user_name FROM vtiger_users WHERE id = ?', array((int) $userId));
			if ($res && $adb->num_rows($res) > 0) {
				$userName = trim($adb->query_result($res, 0, 'first_name') . ' ' . $adb->query_result($res, 0, 'last_name'));
				if ($userName === '') {
					$userName = (string) $adb->query_result($res, 0, 'user_name');
				}
			}
		}
		$now = date('Y-m-d H:i:s');
		$adb->pquery(
			'INSERT INTO mk_care_activity (module, record_id, step_code, result_label, note, user_id, user_name, created_at)
			 VALUES (?,?,?,?,?,?,?,?)',
			array($module, $recordId, substr((string) $stepCode, 0, 32), $resultLabel, trim((string) $note), (int) $userId, $userName, $now)
		);
		$logId = (int) $adb->getLastInsertID();
		/* Đợt 2 — Tự động đóng cảnh báo R1/CSKH khi sale đã ghi hành động tiếp theo.
		   (Gọi lần 1 → có cảnh báo; bấm lần 2 + ghi chú → cảnh báo tắt, sang Đã xử lý.) */
		self::autoResolveAlerts($module, $recordId, $resultLabel, $note, $userId, $stepCode);
		return $logId;
	}

	/**
	 * Tự động chuyển cảnh báo gắn với hồ sơ sang "Đã xử lý" sau khi ghi hành động.
	 *
	 * Best-effort: lỗi cảnh báo không được làm hỏng thao tác chăm sóc.
	 */
	protected static function autoResolveAlerts($module, $recordId, $resultLabel, $note, $userId, $stepCode = '') {
		try {
			if (!class_exists('Vtiger_NoticeCenterService', false)) {
				require_once 'modules/Vtiger/models/NoticeCenterService.php';
			}
			if (!class_exists('Vtiger_NoticeCenterService')) {
				return;
			}
			$label = trim((string) $resultLabel);
			if ($label === '') {
				return;
			}
			/* Chỉ hành động "tiếp theo" — không tự đóng khi hệ thống ghi log kỹ thuật. */
			$skipSteps = array('system', 'auto', 'sync', 'import');
			$step = strtolower(trim((string) $stepCode));
			if (in_array($step, $skipSteps, true)) {
				return;
			}
			$parts = array();
			$parts[] = 'Tự động đóng — đã ghi nhận hành động: ' . $label;
			$extra = trim((string) $note);
			if ($extra !== '') {
				if (function_exists('mb_substr')) {
					$extra = mb_substr($extra, 0, 500);
				} else {
					$extra = substr($extra, 0, 500);
				}
				$parts[] = $extra;
			}
			$autoNote = implode(' — ', $parts);
			Vtiger_NoticeCenterService::autoResolveForRecord(
				$module,
				$recordId,
				$autoNote,
				(int) $userId
			);
			/* Thông báo R1 + nhắc Calendar gắn hồ sơ trong chuông cũng tắt theo. */
			self::markRelatedBellNotificationsRead($module, $recordId, (int) $userId);
		} catch (Exception $e) {
			// ignore — auto-close không được chặn thao tác chăm sóc
		} catch (Error $e) {
			// ignore
		}
	}

	/**
	 * Đánh dấu đã đọc các thông báo chuông gắn hồ sơ:
	 *  - R1 marker [[mk_r1:leadId=…]]
	 *  - Calendar/Events có parent = hồ sơ (Call #N sắp đến hạn…)
	 */
	protected static function markRelatedBellNotificationsRead($module, $recordId, $userId = 0) {
		$module = trim((string) $module);
		$recordId = (int) $recordId;
		if ($module === '' || $recordId <= 0) {
			return 0;
		}
		if ((int) $userId <= 0) {
			global $current_user;
			$userId = (!empty($current_user) && !empty($current_user->id)) ? (int) $current_user->id : 0;
		}
		if ((int) $userId <= 0) {
			return 0;
		}
		try {
			$adb = PearDatabase::getInstance();
			/* 1) Thông báo R1 của chính hồ sơ */
			$marker = '%[[mk_r1:leadId=' . $recordId . ';%';
			$adb->pquery(
				"UPDATE vtiger_notifications
				 SET is_read = 1, read_at = NOW()
				 WHERE userid = ? AND module = ? AND recordid = ?
				   AND is_read = 0 AND message LIKE ?",
				array((int) $userId, $module, $recordId, $marker)
			);
			/* 2) Nhắc lịch Calendar/Events liên quan hồ sơ (qua seactivityrel) */
			$actIds = array();
			$res = $adb->pquery(
				'SELECT activityid FROM vtiger_seactivityrel WHERE crmid = ? LIMIT 100',
				array($recordId)
			);
			if ($res) {
				while ($row = $adb->fetchByAssoc($res)) {
					$aid = (int) $row['activityid'];
					if ($aid > 0) {
						$actIds[$aid] = $aid;
					}
				}
			}
			if ($module === 'Contacts') {
				$res2 = $adb->pquery(
					'SELECT activityid FROM vtiger_cntactivityrel WHERE contactid = ? LIMIT 100',
					array($recordId)
				);
				if ($res2) {
					while ($row = $adb->fetchByAssoc($res2)) {
						$aid = (int) $row['activityid'];
						if ($aid > 0) {
							$actIds[$aid] = $aid;
						}
					}
				}
			}
			if ($actIds) {
				$ids = array_values($actIds);
				$adb->pquery(
					'UPDATE vtiger_notifications
					 SET is_read = 1, read_at = NOW()
					 WHERE userid = ? AND module IN (\'Calendar\',\'Events\')
					   AND is_read = 0 AND recordid IN (' . generateQuestionMarks($ids) . ')',
					array_merge(array((int) $userId), $ids)
				);
			}
		} catch (Exception $e) {
			// ignore
		} catch (Error $e) {
			// ignore
		}
		return 1;
	}

	/**
	 * Public wrapper — thu tiền / hẹn lại cũng tự đóng cảnh báo gắn đơn.
	 *
	 * @param string $module
	 * @param int $recordId
	 * @param string $label
	 * @param string $note
	 * @param int $userId
	 * @return void
	 */
	public static function resolveAlertsForRecord($module, $recordId, $label, $note = '', $userId = 0) {
		self::autoResolveAlerts($module, $recordId, $label, $note, $userId, 'care');
	}

	/**
	 * Tone CSS cho timeline (rose/amber/blue/slate/violet/stop/default).
	 */
	public static function toneFor($stepCode, $label) {
		$hay = trim((string) $stepCode . ' ' . $label);
		if (function_exists('mb_strtolower')) {
			$hay = mb_strtolower($hay, 'UTF-8');
		} else {
			$hay = strtolower($hay);
		}
		if ($hay === '') {
			return 'default';
		}
		if (strpos($hay, 'sai') !== false || strpos($hay, 'sai_thong') !== false) {
			return 'rose';
		}
		if (strpos($hay, 'hoàn thành') !== false || strpos($hay, 'hoan_thanh') !== false) {
			return 'green';
		}
		if (strpos($hay, 'hẹn gọi') !== false || strpos($hay, 'hen_goi') !== false) {
			return 'amber';
		}
		if (strpos($hay, 'không nghe') !== false || strpos($hay, 'khong_nghe') !== false) {
			return 'slate';
		}
		if (strpos($hay, 'hẹn lịch') !== false || strpos($hay, 'hen_lich') !== false) {
			return 'blue';
		}
		if (strpos($hay, 'chuyển') !== false || strpos($hay, 'chuyen_chuong') !== false) {
			return 'violet';
		}
		if (
			strpos($hay, 'ngưng') !== false
			|| strpos($hay, 'dừng') !== false
			|| strpos($hay, 'dung_cskh') !== false
			|| strpos($hay, 'không tham gia') !== false
		) {
			return 'stop';
		}
		return 'default';
	}

	public static function listFor($module, $recordId, $limit = 30) {
		$recordId = (int) $recordId;
		if ($recordId <= 0) {
			return array();
		}
		self::install();
		$adb = PearDatabase::getInstance();
		$limit = max(1, min(80, (int) $limit));
		$res = $adb->pquery(
			'SELECT step_code, result_label, note, user_name, created_at
			 FROM mk_care_activity
			 WHERE module = ? AND record_id = ?
			 ORDER BY created_at DESC, id DESC
			 LIMIT ' . $limit,
			array($module, $recordId)
		);
		$rows = array();
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$result = decode_html((string) $row['result_label']);
				$label = trim(preg_replace('/\s·\s·/', ' · ', preg_replace('/offline_[a-z0-9_]+/i', '', $result)));
				if ($label === '') {
					$label = 'Chăm sóc';
				}
				$at = (string) $row['created_at'];
				$when = $at;
				if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}:\d{2})/', $at, $m)) {
					$when = $m[4] . ' · ' . $m[3] . '/' . $m[2];
				}
				$step = (string) $row['step_code'];
				$rows[] = array(
					'step' => $step,
					'result' => $result,
					'label' => $label,
					'tone' => self::toneFor($step, $label),
					'note' => decode_html((string) $row['note']),
					'user' => decode_html((string) $row['user_name']),
					'at' => $at,
					'when' => $when,
				);
			}
		}
		return $rows;
	}

	/**
	 * Tóm tắt lịch sử chăm sóc mới nhất cho nhiều bản ghi (cột list).
	 * @return array<int,array{count:int,result:string,label:string,note:string,at:string,when:string}>
	 */
	public static function summariesForIds($module, array $recordIds) {
		$module = trim((string) $module);
		$recordIds = array_values(array_unique(array_filter(array_map('intval', $recordIds))));
		$out = array();
		if ($module === '' || empty($recordIds)) {
			return $out;
		}
		self::install();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT record_id, COUNT(*) AS care_count, MAX(id) AS max_id
			 FROM mk_care_activity
			 WHERE module = ? AND record_id IN (' . generateQuestionMarks($recordIds) . ')
			 GROUP BY record_id',
			array_merge(array($module), $recordIds)
		);
		$maxIds = array();
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$rid = (int) $row['record_id'];
				$out[$rid] = array(
					'count' => (int) $row['care_count'],
					'result' => '',
					'label' => '',
					'note' => '',
					'at' => '',
					'when' => '',
				);
				$maxIds[(int) $row['max_id']] = $rid;
			}
		}
		if (empty($maxIds)) {
			return $out;
		}
		$idList = array_keys($maxIds);
		$res2 = $adb->pquery(
			'SELECT id, result_label, note, created_at
			 FROM mk_care_activity
			 WHERE id IN (' . generateQuestionMarks($idList) . ')',
			$idList
		);
		if ($res2) {
			while ($row = $adb->fetchByAssoc($res2)) {
				$rid = isset($maxIds[(int) $row['id']]) ? $maxIds[(int) $row['id']] : 0;
				if ($rid <= 0 || !isset($out[$rid])) {
					continue;
				}
				$result = decode_html((string) $row['result_label']);
				$label = trim(preg_replace('/\s·\s·/', ' · ', preg_replace('/offline_[a-z0-9_]+/i', '', $result)));
				if ($label === '') {
					$label = 'Chăm sóc';
				}
				$at = (string) $row['created_at'];
				$when = $at;
				if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}:\d{2})/', $at, $m)) {
					$when = $m[4] . ' · ' . $m[3] . '/' . $m[2];
				}
				$out[$rid]['result'] = $result;
				$out[$rid]['label'] = $label;
				$out[$rid]['note'] = decode_html((string) $row['note']);
				$out[$rid]['at'] = $at;
				$out[$rid]['when'] = $when;
			}
		}
		return $out;
	}
}
