<?php
/*+***********************************************************************************
 * Lớp học Offline — phiên điểm danh theo link QR Zalo OA.
 *
 * Mỗi "slot" là 1 ô cấu hình: Tên lớp + Link QR (kèm ref code lấy từ ?id=).
 * Admin bấm "Kích hoạt lớp" → tạo 1 phiên (session) cho hôm nay, duy nhất cho slot đó.
 * Webhook OA đọc SĐT → tra ref → biết lớp nào → khớp hồ sơ có lớp học hôm nay
 * → auto điểm danh + gắn tag Offline_{Tên lớp}.
 *
 * Cron 15': quá 3h chưa huỷ → nhắc; 22:00 → auto huỷ + archive sang Lịch sử.
 *************************************************************************************/

class Leads_OfflineClassSessionService {

	const SESSION_TABLE = 'bace_offline_class_session';
	const REF_MAP_TABLE = 'bace_zalo_oa_ref_map';
	const WEBHOOK_LOG_TABLE = 'bace_zalo_oa_webhook_log';
	const SLOT_COUNT = 5;

	/** Giờ (0-23) tự huỷ kích hoạt lớp. */
	const AUTO_DEACTIVATE_HOUR = 22;

	/** Số giờ được kích hoạt trước khi nhắc huỷ. */
	const REMIND_AFTER_HOURS = 3;

	/* ————————————————————————————————————————————————
	 * Schema
	 * ———————————————————————————————————————————————— */

	public static function ensureSchema($adb = null) {
		static $done = false;
		if ($done) {
			return;
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$adb->query(
			'CREATE TABLE IF NOT EXISTS ' . self::SESSION_TABLE . ' (
				id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				slot_key VARCHAR(32) NOT NULL DEFAULT "",
				class_name VARCHAR(191) NOT NULL DEFAULT "",
				ref_code VARCHAR(191) NOT NULL DEFAULT "",
				session_date DATE NOT NULL,
				activated_at DATETIME NULL,
				deactivated_at DATETIME NULL,
				status VARCHAR(16) NOT NULL DEFAULT "active",
				activated_by INT UNSIGNED NULL,
				remind_sent TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				KEY idx_slot_date (slot_key, session_date),
				KEY idx_status (status),
				KEY idx_ref (ref_code)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
		);
		$adb->query(
			'CREATE TABLE IF NOT EXISTS ' . self::REF_MAP_TABLE . ' (
				id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				oa_user_id VARCHAR(64) NOT NULL,
				ref_code VARCHAR(191) NOT NULL DEFAULT "",
				followed_at DATETIME NOT NULL,
				created_at DATETIME NOT NULL,
				UNIQUE KEY uq_oa_user (oa_user_id),
				KEY idx_ref (ref_code)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
		);
		self::ensureCheckinLogColumns($adb);
		self::ensureWebhookLogTable($adb);
		$done = true;
	}

	/**
	 * Bảng lưu raw payload webhook Zalo OA — để chẩn đoán khi SĐT không lên CRM.
	 */
	protected static function ensureWebhookLogTable($adb) {
		try {
			$adb->query(
				'CREATE TABLE IF NOT EXISTS ' . self::WEBHOOK_LOG_TABLE . ' (
					id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
					event_name VARCHAR(191) NULL,
					oa_user_id VARCHAR(64) NULL,
					ref_code VARCHAR(191) NULL,
					phone VARCHAR(32) NULL,
					result VARCHAR(64) NULL,
					payload MEDIUMTEXT NULL,
					created_at DATETIME NOT NULL,
					KEY idx_wh_created (created_at),
					KEY idx_wh_phone (phone),
					KEY idx_wh_oa (oa_user_id)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
			);
		} catch (Exception $e) {
			// best-effort — log webhook không được chặn luồng điểm danh.
		}
	}

	/**
	 * Ghi 1 dòng log webhook (raw payload) để sau này tra cứu.
	 * @param array $payload
	 * @param array $info event_name / oa_user_id / ref_code / phone / result
	 */
	public static function logWebhook(array $payload, array $info = array()) {
		try {
			self::ensureSchema();
			$adb = PearDatabase::getInstance();
			$json = json_encode($payload, JSON_UNESCAPED_UNICODE);
			if (!is_string($json)) {
				$json = '';
			}
			$adb->pquery(
				'INSERT INTO ' . self::WEBHOOK_LOG_TABLE . '
				 (event_name, oa_user_id, ref_code, phone, result, payload, created_at)
				 VALUES (?,?,?,?,?,?,?)',
				array(
					isset($info['event_name']) ? substr((string) $info['event_name'], 0, 191) : null,
					isset($info['oa_user_id']) && $info['oa_user_id'] !== '' ? substr((string) $info['oa_user_id'], 0, 64) : null,
					isset($info['ref_code']) && $info['ref_code'] !== '' ? substr((string) $info['ref_code'], 0, 191) : null,
					isset($info['phone']) && $info['phone'] !== '' ? substr(preg_replace('/\D+/', '', (string) $info['phone']), 0, 32) : null,
					isset($info['result']) ? substr((string) $info['result'], 0, 64) : null,
					$json,
					date('Y-m-d H:i:s'),
				)
			);
		} catch (Exception $e) {
			// best-effort
		}
	}

	/**
	 * Log quầy: thêm cột slot_key / class_name / session_date / contact_id.
	 */
	protected static function ensureCheckinLogColumns($adb) {
		$wanted = array(
			'slot_key' => 'VARCHAR(32) NOT NULL DEFAULT ""',
			'class_name' => 'VARCHAR(191) NOT NULL DEFAULT ""',
			'session_date' => 'DATE NULL',
			'contact_id' => 'INT UNSIGNED NULL',
		);
		try {
			$res = $adb->pquery('SHOW COLUMNS FROM bace_opp_oa_desk_checkin', array());
		} catch (Exception $e) {
			$res = null;
		}
		if (!$res) {
			// Bảng chưa tồn tại — OfflineGd11Service sẽ tạo (đã kèm cột mới).
			try {
				require_once 'modules/Leads/models/OfflineGd11Service.php';
				Leads_OfflineGd11Service::ensureOppDeskCheckinLogSchema($adb);
			} catch (Exception $e) {
				// best-effort
			}
			return;
		}
		$have = array();
		$n = $adb->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			$have[strtolower((string) $adb->query_result($res, $i, 'Field'))] = true;
		}
		foreach ($wanted as $col => $def) {
			if (isset($have[$col])) {
				continue;
			}
			try {
				$adb->query('ALTER TABLE bace_opp_oa_desk_checkin ADD COLUMN ' . $col . ' ' . $def);
			} catch (Exception $e) {
				// best-effort
			}
		}
	}

	/* ————————————————————————————————————————————————
	 * Slots (cấu hình 5 ô link QR)
	 * ———————————————————————————————————————————————— */

	/**
	 * Đọc 5 slot từ nk_api_connection.extra.class_qr_links.
	 * @return array list of {key, name, url, ref_code, has_url}
	 */
	public static function slots() {
		$raw = self::readSlotsRaw();
		// Chuẩn hoá về map slot_N => row (hỗ trợ cả list lẫn map).
		$map = array();
		foreach ($raw as $k => $row) {
			if (!is_array($row)) {
				continue;
			}
			$slotKey = '';
			if (isset($row['key']) && trim((string) $row['key']) !== '') {
				$slotKey = trim((string) $row['key']);
			} elseif (is_string($k) && preg_match('/^slot_[1-5]$/', $k)) {
				$slotKey = $k;
			}
			if ($slotKey === '') {
				continue;
			}
			$map[$slotKey] = $row;
		}
		$out = array();
		for ($i = 1; $i <= self::SLOT_COUNT; $i++) {
			$key = 'slot_' . $i;
			$row = isset($map[$key]) ? $map[$key] : array();
			$name = isset($row['name']) ? trim((string) $row['name']) : '';
			$url = isset($row['url']) ? trim((string) $row['url']) : '';
			$ref = isset($row['ref_code']) ? trim((string) $row['ref_code']) : '';
			if ($ref === '' && $url !== '') {
				$ref = self::extractRefFromUrl($url);
			}
			$out[] = array(
				'key' => $key,
				'index' => $i,
				'name' => $name,
				'url' => $url,
				'ref_code' => $ref,
				'has_url' => ($url !== '' ? 1 : 0),
				// Tag tự động gắn khi khách quét mã QR của lớp này.
				'tags' => isset($row['tags']) ? trim((string) $row['tags']) : '',
			);
		}
		return $out;
	}

	/**
	 * Slot có tên + link (dùng để hiện tab).
	 */
	public static function usableSlots() {
		$out = array();
		foreach (self::slots() as $s) {
			if ($s['name'] !== '' && $s['url'] !== '') {
				$out[] = $s;
			}
		}
		return $out;
	}

	protected static function readSlotsRaw() {
		try {
			require_once 'modules/Vtiger/helpers/NkApiConnection.php';
			$row = NkApiConnection::getRow('zalo_oa');
			$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
			$slots = isset($extra['class_qr_links']) ? $extra['class_qr_links'] : array();
			if (is_string($slots)) {
				$decoded = json_decode($slots, true);
				$slots = is_array($decoded) ? $decoded : array();
			}
			return is_array($slots) ? $slots : array();
		} catch (Exception $e) {
			return array();
		}
	}

	/**
	 * Lấy ref code từ link chatbot: https://chatbot.zalo.me/ref/<oa>?id=<ref>
	 * @return string
	 */
	public static function extractRefFromUrl($url) {
		$url = trim((string) $url);
		if ($url === '') {
			return '';
		}
		$ref = '';
		$query = parse_url($url, PHP_URL_QUERY);
		if (is_string($query) && $query !== '') {
			$params = array();
			parse_str($query, $params);
			foreach (array('id', 'ref', 'ref_code', 'code', 'utm_source') as $k) {
				if (!empty($params[$k])) {
					$ref = trim((string) $params[$k]);
					break;
				}
			}
		}
		if ($ref === '') {
			if (preg_match('/[?&](?:id|ref|ref_code|code)=([^&]+)/i', $url, $m)) {
				$ref = trim((string) $m[1]);
			}
		}
		return $ref !== '' ? rawurldecode($ref) : '';
	}

	/**
	 * Lưu 5 slot xuống nk_api_connection.extra.class_qr_links.
	 * @param array $slots list of {key,name,url,ref_code,tags}
	 */
	public static function saveSlots(array $slots) {
		require_once 'modules/Vtiger/helpers/NkApiConnection.php';
		$row = NkApiConnection::getRow('zalo_oa');
		$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
		$clean = array();
		foreach ($slots as $s) {
			if (!is_array($s)) {
				continue;
			}
			$key = isset($s['key']) ? trim((string) $s['key']) : '';
			if (!preg_match('/^slot_[1-5]$/', $key)) {
				continue;
			}
			$url = isset($s['url']) ? trim((string) $s['url']) : '';
			$ref = isset($s['ref_code']) ? trim((string) $s['ref_code']) : '';
			if ($ref === '' && $url !== '') {
				$ref = self::extractRefFromUrl($url);
			}
			$clean[$key] = array(
				'name' => isset($s['name']) ? trim((string) $s['name']) : '',
				'url' => $url,
				'ref_code' => $ref,
				// Tag tự động gắn khi khách quét mã QR của lớp này.
				'tags' => isset($s['tags']) ? trim((string) $s['tags']) : '',
			);
		}
		$extra['class_qr_links'] = $clean;
		NkApiConnection::saveRow('zalo_oa', array('extra' => $extra), self::currentUserId());
		return $clean;
	}

	public static function currentUserId() {
		global $current_user;
		return (!empty($current_user) && !empty($current_user->id)) ? (int) $current_user->id : 1;
	}

	/* ————————————————————————————————————————————————
	 * Session (kích hoạt / huỷ)
	 * ———————————————————————————————————————————————— */

	/**
	 * Phiên đang active của 1 slot (hôm nay).
	 * @return array|null
	 */
	public static function activeSession($slotKey) {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT * FROM ' . self::SESSION_TABLE . '
			 WHERE slot_key = ? AND session_date = ? AND status = "active"
			 ORDER BY id DESC LIMIT 1',
			array((string) $slotKey, date('Y-m-d'))
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return self::hydrateSession($adb->query_result_rowdata($res, 0));
	}

	/**
	 * Phiên đang active của 1 slot — bất kể ngày.
	 *
	 * Lớp kích hoạt lúc 23:00 hôm qua vẫn còn "đang chạy" khi khách tới sau 00:00.
	 * Khi đó session_date = hôm qua nên activeSession() (lọc theo ngày hôm nay)
	 * không tìm thấy → nút "Huỷ kích hoạt" báo lỗi dù lớp đang mở.
	 *
	 * @return array|null
	 */
	public static function activeSessionAnyDate($slotKey) {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT * FROM ' . self::SESSION_TABLE . '
			 WHERE slot_key = ? AND status = "active"
			 ORDER BY id DESC LIMIT 1',
			array((string) $slotKey)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return self::hydrateSession($adb->query_result_rowdata($res, 0));
	}

	/**
	 * Phiên gần nhất của 1 slot — bất kể trạng thái (active hay đã archive).
	 *
	 * Dùng để biết "ngày dữ liệu điểm danh" của lớp sau khi đã huỷ kích hoạt,
	 * tránh mất danh sách SĐT trong tab Lịch sử / feed.
	 *
	 * @return array|null
	 */
	public static function latestSession($slotKey) {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT * FROM ' . self::SESSION_TABLE . '
			 WHERE slot_key = ?
			 ORDER BY id DESC LIMIT 1',
			array((string) $slotKey)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return self::hydrateSession($adb->query_result_rowdata($res, 0));
	}

	/**
	 * Tất cả phiên đang active hôm nay.
	 * @return array
	 */
	public static function activeSessionsToday() {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT * FROM ' . self::SESSION_TABLE . '
			 WHERE session_date = ? AND status = "active"
			 ORDER BY activated_at DESC',
			array(date('Y-m-d'))
		);
		$out = array();
		if ($res) {
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$out[] = self::hydrateSession($adb->query_result_rowdata($res, $i));
			}
		}
		return $out;
	}

	/**
	 * Phiên đang active bất kể ngày.
	 *
	 * Lớp thường được kích hoạt lúc 20-21h và khách check-in tới 22h, nhưng có
	 * khi lớp kéo dài qua nửa đêm (kích hoạt 23:00 hôm qua, khách tới 00:30 hôm nay).
	 * Khi đó session_date = hôm qua → tầng fallback "chỉ 1 lớp active" sẽ trượt
	 * và SĐT không gắn được lớp. Vì vậy phần dùng cho điểm danh lấy theo status.
	 *
	 * @return array
	 */
	public static function activeSessions() {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT * FROM ' . self::SESSION_TABLE . '
			 WHERE status = "active"
			 ORDER BY activated_at DESC'
		);
		$out = array();
		if ($res) {
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$out[] = self::hydrateSession($adb->query_result_rowdata($res, $i));
			}
		}
		return $out;
	}

	/**
	 * Ngày dữ liệu điểm danh nên ghi cho 1 phiên: hôm nay nếu phiên mở hôm nay,
	 * nếu không thì lấy ngày của phiên (lớp kéo dài qua nửa đêm).
	 * @param array|null $session
	 * @return string Y-m-d
	 */
	public static function sessionDateFor($session) {
		$today = date('Y-m-d');
		if (is_array($session) && !empty($session['session_date'])) {
			$sessDate = trim((string) $session['session_date']);
			if ($sessDate !== '' && strpos($sessDate, '0000-00-00') !== 0) {
				return $sessDate;
			}
		}
		return $today;
	}

	/**
	 * Phiên đang mở duy nhất (bất kể ngày) — dùng làm fallback khi không resolve được lớp.
	 * @return array|null
	 */
	public static function singleActiveSession() {
		$active = self::activeSessionsToday();
		if (count($active) === 1) {
			return $active[0];
		}
		if (count($active) > 1) {
			// Dữ liệu cũ có thể còn nhiều phiên active cùng lúc → lấy phiên mới nhất.
			return $active[0];
		}
		// Lớp kéo dài qua nửa đêm (kích hoạt hôm qua, khách tới sau 00:00).
		$all = self::activeSessions();
		if (count($all) === 1) {
			return $all[0];
		}
		if (count($all) > 1) {
			return $all[0];
		}
		return null;
	}

	protected static function hydrateSession(array $row) {
		$row['id'] = (int) $row['id'];
		$row['slot_key'] = (string) $row['slot_key'];
		$row['class_name'] = (string) $row['class_name'];
		$row['ref_code'] = (string) $row['ref_code'];
		$row['session_date'] = (string) $row['session_date'];
		$row['activated_at'] = (string) $row['activated_at'];
		$row['deactivated_at'] = (string) $row['deactivated_at'];
		$row['status'] = (string) $row['status'];
		$row['activated_by'] = (int) $row['activated_by'];
		$row['remind_sent'] = (int) $row['remind_sent'];
		return $row;
	}

	/**
	 * Kích hoạt lớp (slot) cho hôm nay.
	 * @return array
	 */
	public static function activate($slotKey, $userId = null) {
		self::ensureSchema();
		$slotKey = trim((string) $slotKey);
		$slot = null;
		foreach (self::slots() as $s) {
			if ($s['key'] === $slotKey) {
				$slot = $s;
				break;
			}
		}
		if (!$slot) {
			return array('success' => false, 'error' => 'Slot lớp không hợp lệ.');
		}
		if ($slot['name'] === '' || $slot['url'] === '') {
			return array('success' => false, 'error' => 'Slot chưa có Tên lớp / Link QR.');
		}
		if ($userId === null) {
			$userId = self::currentUserId();
		}
		$adb = PearDatabase::getInstance();
		$today = date('Y-m-d');

		// Huỷ mọi phiên active khác (chỉ 1 lớp chạy tại 1 thời điểm).
		// Bao gồm cả phiên kéo dài qua nửa đêm (session_date = hôm qua), nếu không
		// sẽ có 2 phiên active cùng lúc và singleActiveSession() trả null.
		$adb->pquery(
			'UPDATE ' . self::SESSION_TABLE . '
			 SET status = "archived", deactivated_at = ?
			 WHERE status = "active"',
			array(date('Y-m-d H:i:s'))
		);

		$adb->pquery(
			'INSERT INTO ' . self::SESSION_TABLE . '
			 (slot_key, class_name, ref_code, session_date, activated_at, status, activated_by, remind_sent, created_at)
			 VALUES (?,?,?,?,?,"active",?,0,?)',
			array(
				$slotKey,
				$slot['name'],
				$slot['ref_code'],
				$today,
				date('Y-m-d H:i:s'),
				(int) $userId,
				date('Y-m-d H:i:s'),
			)
		);
		$sessionId = (int) $adb->getLastInsertID();

		return array(
			'success' => true,
			'message' => 'Đã kích hoạt lớp "' . $slot['name'] . '" cho hôm nay.',
			'session' => self::sessionById($sessionId),
		);
	}

	/**
	 * Huỷ kích hoạt lớp (thủ công) — phiên chuyển sang lịch sử.
	 * @return array
	 */
	public static function deactivate($slotKey, $userId = null) {
		self::ensureSchema();
		$slotKey = trim((string) $slotKey);
		// Ưu tiên phiên hôm nay; nếu không có (lớp kích hoạt tối hôm qua, kéo dài
		// qua nửa đêm) thì lấy phiên active mới nhất bất kể ngày.
		$session = self::activeSession($slotKey);
		if (!$session) {
			$session = self::activeSessionAnyDate($slotKey);
		}
		if (!$session) {
			return array('success' => false, 'error' => 'Lớp này hiện không kích hoạt.');
		}
		self::archiveSession((int) $session['id']);
		return array(
			'success' => true,
			'message' => 'Đã huỷ kích hoạt lớp "' . $session['class_name'] . '".',
			'session' => self::sessionById((int) $session['id']),
		);
	}

	protected static function archiveSession($sessionId) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'UPDATE ' . self::SESSION_TABLE . '
			 SET status = "archived", deactivated_at = ?
			 WHERE id = ?',
			array(date('Y-m-d H:i:s'), (int) $sessionId)
		);
	}

	public static function sessionById($id) {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SELECT * FROM ' . self::SESSION_TABLE . ' WHERE id = ? LIMIT 1', array((int) $id));
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return self::hydrateSession($adb->query_result_rowdata($res, 0));
	}

	/**
	 * Slots + trạng thái phiên hôm nay (cho UI tab).
	 * @return array
	 */
	public static function slotsWithSession() {
		$sessions = array();
		foreach (self::activeSessionsToday() as $s) {
			$sessions[$s['slot_key']] = $s;
		}
		// Lớp kéo dài qua nửa đêm (kích hoạt hôm qua) → vẫn phải hiện "đang hoạt động"
		// để nút "Huỷ kích hoạt" hiện ra và bấm được.
		foreach (self::activeSessions() as $s) {
			if (!isset($sessions[$s['slot_key']])) {
				$sessions[$s['slot_key']] = $s;
			}
		}
		$out = array();
		foreach (self::slots() as $slot) {
			$session = isset($sessions[$slot['key']]) ? $sessions[$slot['key']] : null;
			$slot['session'] = $session;
			$slot['is_active'] = $session ? 1 : 0;
			$slot['activated_at'] = $session ? $session['activated_at'] : '';
			$slot['elapsed_hours'] = 0;
			$slot['need_deactivate'] = 0;
			if ($session && $session['activated_at'] !== '') {
				$ts = strtotime($session['activated_at']);
				if ($ts) {
					$slot['elapsed_hours'] = round((time() - $ts) / 3600, 2);
					if ($slot['elapsed_hours'] >= self::REMIND_AFTER_HOURS) {
						$slot['need_deactivate'] = 1;
					}
				}
			}
			$out[] = $slot;
		}
		return $out;
	}

	/**
	 * Số phiên active quá 3h (badge nhắc huỷ).
	 */
	public static function pendingDeactivateCount() {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$cutoff = date('Y-m-d H:i:s', time() - self::REMIND_AFTER_HOURS * 3600);
		$res = $adb->pquery(
			'SELECT COUNT(*) FROM ' . self::SESSION_TABLE . '
			 WHERE status = "active" AND activated_at IS NOT NULL AND activated_at <= ?',
			array($cutoff)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return 0;
		}
		return (int) $adb->query_result($res, 0, 0);
	}

	/* ————————————————————————————————————————————————
	 * Ref map (follower → ref code)
	 * ———————————————————————————————————————————————— */

	/**
	 * Lưu map follower.id → ref code (event "follow").
	 */
	public static function rememberRef($oaUserId, $refCode) {
		$oaUserId = trim((string) $oaUserId);
		$refCode = trim((string) $refCode);
		if ($oaUserId === '' || $refCode === '') {
			return false;
		}
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		try {
			$adb->pquery(
				'INSERT INTO ' . self::REF_MAP_TABLE . ' (oa_user_id, ref_code, followed_at, created_at)
				 VALUES (?,?,?,?)
				 ON DUPLICATE KEY UPDATE ref_code = VALUES(ref_code), followed_at = VALUES(followed_at)',
				array($oaUserId, $refCode, date('Y-m-d H:i:s'), date('Y-m-d H:i:s'))
			);
		} catch (Exception $e) {
			return false;
		}
		return true;
	}

	/**
	 * Tra ref code từ follower id.
	 */
	public static function refForUser($oaUserId) {
		$oaUserId = trim((string) $oaUserId);
		if ($oaUserId === '') {
			return '';
		}
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT ref_code FROM ' . self::REF_MAP_TABLE . ' WHERE oa_user_id = ? LIMIT 1',
			array($oaUserId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return '';
		}
		return trim((string) $adb->query_result($res, 0, 'ref_code'));
	}

	/**
	 * Map ref code → slot (chỉ slot có tên + link).
	 * @return array|null
	 */
	public static function slotByRef($refCode) {
		$refCode = trim((string) $refCode);
		if ($refCode === '') {
			return null;
		}
		foreach (self::slots() as $slot) {
			if ($slot['ref_code'] !== '' && strcasecmp($slot['ref_code'], $refCode) === 0) {
				return $slot;
			}
		}
		return null;
	}

	/**
	 * Xác định lớp đang chạy cho 1 payload webhook.
	 *
	 * Fallback 3 tầng:
	 *  1. ref có trong payload
	 *  2. oa_user_id đã có trong ref_map
	 *  3. chỉ 1 lớp đang active hôm nay → gán lớp đó
	 *
	 * @return array {slot_key, class_name, ref_code, session, resolved_by}
	 */
	public static function resolveClassForEvent($refCode, $oaUserId) {
		self::ensureSchema();

		$ref = trim((string) $refCode);
		if ($ref === '') {
			$ref = self::refForUser($oaUserId);
		}

		// Tầng 1/2: map theo ref.
		if ($ref !== '') {
			$slot = self::slotByRef($ref);
			if ($slot) {
				// Lấy phiên active bất kể ngày — lớp kích hoạt tối hôm qua vẫn
				// đang chạy khi khách quét mã sau nửa đêm.
				$session = self::activeSession($slot['key']);
				if (!$session) {
					$session = self::activeSessionAnyDate($slot['key']);
				}
				if ($session) {
					return array(
						'slot_key' => $slot['key'],
						'class_name' => $session['class_name'],
						'ref_code' => $ref,
						'session' => $session,
						'resolved_by' => 'ref',
					);
				}
			}
		}

		// Tầng 3: chỉ 1 lớp đang active hôm nay.
		$active = self::activeSessionsToday();
		if (count($active) === 1) {
			$session = $active[0];
			return array(
				'slot_key' => $session['slot_key'],
				'class_name' => $session['class_name'],
				'ref_code' => $session['ref_code'],
				'session' => $session,
				'resolved_by' => 'single_active',
			);
		}
		if (count($active) > 1) {
			// Dữ liệu cũ còn nhiều phiên active cùng lúc → lấy phiên mới nhất.
			$session = $active[0];
			return array(
				'slot_key' => $session['slot_key'],
				'class_name' => $session['class_name'],
				'ref_code' => $session['ref_code'],
				'session' => $session,
				'resolved_by' => 'latest_active',
			);
		}

		// Tầng 4: lớp kéo dài qua nửa đêm — kích hoạt hôm qua nhưng khách tới hôm nay.
		if (empty($active)) {
			$allActive = self::activeSessions();
			if (count($allActive) >= 1) {
				$session = $allActive[0];
				return array(
					'slot_key' => $session['slot_key'],
					'class_name' => $session['class_name'],
					'ref_code' => $session['ref_code'],
					'session' => $session,
					'resolved_by' => 'single_active_overnight',
				);
			}
		}

		return array(
			'slot_key' => '',
			'class_name' => '',
			'ref_code' => $ref,
			'session' => null,
			'resolved_by' => 'none',
		);
	}

	/* ————————————————————————————————————————————————
	 * Feed (danh sách SĐT trong phiên)
	 * ———————————————————————————————————————————————— */

	/**
	 * Danh sách SĐT đã quét / điểm danh trong 1 phiên lớp.
	 * @param string $slotKey
	 * @param string $sessionDate Y-m-d (mặc định = ngày của phiên đang mở)
	 * @param bool $onlyMatched chỉ lấy dòng đã khớp
	 * @param bool $includeUnattributed lấy thêm dòng chưa gán được lớp (slot_key rỗng)
	 * @return array
	 */
	public static function sessionFeed($slotKey, $sessionDate = '', $onlyMatched = false, $includeUnattributed = false) {
		self::ensureSchema();
		$slotKey = trim((string) $slotKey);
		if ($slotKey === '') {
			return array();
		}
		if ($sessionDate === '') {
			// Ngày dữ liệu = ngày của phiên đang mở của chính slot này
			// (lớp kéo dài qua nửa đêm sẽ ra đúng ngày kích hoạt).
			$session = self::activeSessionAnyDate($slotKey);
			if (!$session) {
				$session = self::singleActiveSession();
			}
			$sessionDate = $session ? self::sessionDateFor($session) : date('Y-m-d');
		}
		// Lớp kéo dài qua nửa đêm: khách quét mã lúc 00:30 hôm nay có thể được
		// ghi với ngày hôm nay, trong khi phiên gốc thuộc hôm qua → lấy cả 2 ngày
		// để không bỏ sót SĐT nào (kể cả sau khi đã huỷ kích hoạt).
		$includeToday = ($sessionDate !== date('Y-m-d'));
		$adb = PearDatabase::getInstance();
		$select = 'SELECT id, phone, oa_user_id, result, potential_id, lead_id, contact_id, opp_name, message, class_name, created_at
			 FROM bace_opp_oa_desk_checkin
			 WHERE ';
		if ($includeToday) {
			$sql = $select . '(session_date = ? OR session_date = ?)';
			$params = array($sessionDate, date('Y-m-d'));
		} else {
			$sql = $select . 'session_date = ?';
			$params = array($sessionDate);
		}
		if ($includeUnattributed) {
			// Dòng chưa gán được lớp (slot_key rỗng) vẫn thuộc phiên đang mở.
			$sql .= ' AND (slot_key = ? OR slot_key = "")';
			$params[] = $slotKey;
		} else {
			$sql .= ' AND slot_key = ?';
			$params[] = $slotKey;
		}
		if ($onlyMatched) {
			$sql .= ' AND result = "matched"';
		}
		$sql .= ' ORDER BY created_at ASC, id ASC LIMIT 500';
		$res = $adb->pquery($sql, $params);
		$out = array();
		if ($res) {
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$row = $adb->query_result_rowdata($res, $i);
				$out[] = array(
					'id' => (int) $row['id'],
					'phone' => (string) $row['phone'],
					'oa_user_id' => (string) $row['oa_user_id'],
					'result' => (string) $row['result'],
					'potential_id' => (int) $row['potential_id'],
					'lead_id' => (int) $row['lead_id'],
					'contact_id' => (int) $row['contact_id'],
					'name' => decode_html((string) $row['opp_name']),
					'message' => decode_html((string) $row['message']),
					'class_name' => (string) $row['class_name'],
					'created_at' => (string) $row['created_at'],
				);
			}
		}
		return $out;
	}

	/**
	 * Lịch sử các phiên đã archive (theo slot + ngày).
	 * @return array list of {slot_key, class_name, session_date, activated_at, deactivated_at, count}
	 */
	public static function history($slotKey = '', $limit = 60) {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		// Đếm SĐT của phiên: gồm cả ngày kế tiếp (lớp kéo dài qua nửa đêm,
		// khách quét mã lúc 00:30 hôm nay sẽ được ghi với ngày hôm nay).
		$sql = 'SELECT s.*, (SELECT COUNT(*) FROM bace_opp_oa_desk_checkin c
					WHERE c.slot_key = s.slot_key
					  AND (c.session_date = s.session_date
					       OR c.session_date = DATE_ADD(s.session_date, INTERVAL 1 DAY))) AS checkin_count
			 FROM ' . self::SESSION_TABLE . ' s
			 WHERE s.status = "archived"';
		$params = array();
		if ($slotKey !== '') {
			$sql .= ' AND s.slot_key = ?';
			$params[] = (string) $slotKey;
		}
		$sql .= ' ORDER BY s.session_date DESC, s.activated_at DESC LIMIT ' . (int) $limit;
		$res = $adb->pquery($sql, $params);
		$out = array();
		if ($res) {
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$row = self::hydrateSession($adb->query_result_rowdata($res, $i));
				$row['checkin_count'] = (int) $adb->query_result($res, $i, 'checkin_count');
				$out[] = $row;
			}
		}
		return $out;
	}

	/* ————————————————————————————————————————————————
	 * Cron: nhắc 3h + auto huỷ 22h
	 * ———————————————————————————————————————————————— */

	/**
	 * Chạy mỗi 15 phút.
	 * @return array thống kê
	 */
	public static function cronTick() {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$now = time();
		$hour = (int) date('G', $now);

		$stats = array('reminded' => 0, 'archived' => 0, 'auto_deactivated' => 0);

		// 1) Auto huỷ lúc 22:00 — mọi phiên active vào lịch sử.
		// Bao gồm cả phiên kéo dài qua nửa đêm, nếu không sẽ treo lớp mở vô hạn.
		if ($hour >= self::AUTO_DEACTIVATE_HOUR) {
			$res = $adb->pquery(
				'SELECT id FROM ' . self::SESSION_TABLE . '
				 WHERE status = "active"'
			);
			if ($res) {
				$n = $adb->num_rows($res);
				for ($i = 0; $i < $n; $i++) {
					$id = (int) $adb->query_result($res, $i, 'id');
					self::archiveSession($id);
					$stats['archived']++;
					$stats['auto_deactivated']++;
				}
			}
			return $stats;
		}

		// 2) Nhắc huỷ kích hoạt sau 3 tiếng.
		$cutoff = date('Y-m-d H:i:s', $now - self::REMIND_AFTER_HOURS * 3600);
		$res = $adb->pquery(
			'SELECT id, slot_key, class_name, activated_at, activated_by, remind_sent
			 FROM ' . self::SESSION_TABLE . '
			 WHERE status = "active" AND activated_at IS NOT NULL AND activated_at <= ? AND remind_sent = 0',
			array($cutoff)
		);
		if ($res) {
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$row = $adb->query_result_rowdata($res, $i);
				$sessionId = (int) $row['id'];
				$className = (string) $row['class_name'];
				$userId = (int) $row['activated_by'];
				if ($userId <= 0) {
					$userId = 1;
				}
				self::sendRemindNotification($userId, $className, (int) $row['activated_at']);
				$adb->pquery(
					'UPDATE ' . self::SESSION_TABLE . ' SET remind_sent = 1 WHERE id = ?',
					array($sessionId)
				);
				$stats['reminded']++;
			}
		}
		return $stats;
	}

	/**
	 * Nhắc trong app (bell) — dùng cơ chế Notification có sẵn.
	 */
	protected static function sendRemindNotification($userId, $className, $activatedAt) {
		try {
			require_once 'modules/Vtiger/models/NotificationService.php';
			$hours = 3;
			if ($activatedAt > 0) {
				$hours = max(1, (int) ceil((time() - $activatedAt) / 3600));
			}
			$msg = 'Lớp "' . $className . '" đã kích hoạt ' . $hours . ' giờ — hãy huỷ kích hoạt lớp nếu đã xong.';
			Vtiger_NotificationService::create((int) $userId, 'Potentials', 0, $msg, 'reminder');
		} catch (Exception $e) {
			// best-effort — không được chặn cron
		} catch (Throwable $e) {
			// best-effort
		}
	}

	/* ————————————————————————————————————————————————
	 * Ghi log check-in (kèm lớp)
	 * ———————————————————————————————————————————————— */

	/**
	 * Tìm contact theo SĐT (để gắn contact_id vào log điểm danh).
	 * @return int 0 nếu không tìm thấy
	 */
	public static function resolveContactId($phone) {
		$digits = preg_replace('/\D+/', '', (string) $phone);
		if ($digits === '') {
			return 0;
		}
		$variants = array($digits);
		if (strlen($digits) > 9) {
			$variants[] = substr($digits, -9);
			$variants[] = '0' . substr($digits, -9);
		}
		$variants = array_values(array_unique(array_filter($variants, 'strlen')));
		if (!$variants) {
			return 0;
		}
		$adb = PearDatabase::getInstance();
		$marks = generateQuestionMarks($variants);
		$res = $adb->pquery(
			'SELECT contactid, phone, mobile FROM vtiger_contactdetails
			 WHERE phone IN (' . $marks . ') OR mobile IN (' . $marks . ')
			 LIMIT 5',
			array_merge($variants, $variants)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return 0;
		}
		// Ưu tiên khớp chính xác toàn bộ số.
		$fallback = 0;
		$n = $adb->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			$row = $adb->query_result_rowdata($res, $i);
			$cid = (int) $row['contactid'];
			if ($cid <= 0) {
				continue;
			}
			foreach (array('phone', 'mobile') as $f) {
				$raw = preg_replace('/\D+/', '', (string) $row[$f]);
				if ($raw !== '' && $raw === $digits) {
					return $cid;
				}
			}
			if ($fallback === 0) {
				$fallback = $cid;
			}
		}
		return $fallback;
	}

	/**
	 * Ghi 1 dòng log quầy kèm thông tin lớp.
	 */
	public static function writeCheckinLog($phone, $oaUserId, $result, $potentialId, $leadId, $oppName, $message, $context = array()) {
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$context = is_array($context) ? $context : array();
		$slotKey = isset($context['slot_key']) ? (string) $context['slot_key'] : '';
		$className = isset($context['class_name']) ? (string) $context['class_name'] : '';
		$sessionDate = isset($context['session_date']) ? (string) $context['session_date'] : date('Y-m-d');
		$contactId = isset($context['contact_id']) ? (int) $context['contact_id'] : 0;
		if ($contactId <= 0) {
			$contactId = self::resolveContactId($phone);
		}
		// Chưa gán được lớp (ref rỗng / oa_user_id rỗng) → nếu chỉ có 1 lớp đang mở
		// thì gán luôn lớp đó, để SĐT vẫn xuất hiện đúng ở feed của lớp.
		if ($slotKey === '') {
			$fallback = self::singleActiveSession();
			if ($fallback) {
				$slotKey = $fallback['slot_key'];
				if ($className === '') {
					$className = $fallback['class_name'];
				}
				if ($sessionDate === '' || $sessionDate === '0000-00-00') {
					$sessionDate = self::sessionDateFor($fallback);
				}
			}
		}
		try {
			$adb->pquery(
				'INSERT INTO bace_opp_oa_desk_checkin
				 (phone, oa_user_id, result, potential_id, lead_id, contact_id, opp_name, message, slot_key, class_name, session_date, created_at)
				 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
				array(
					substr(preg_replace('/\D+/', '', (string) $phone), 0, 32),
					substr(trim((string) $oaUserId), 0, 64),
					substr((string) $result, 0, 32),
					(int) $potentialId,
					(int) $leadId,
					$contactId > 0 ? $contactId : null,
					$oppName !== '' ? substr((string) $oppName, 0, 255) : null,
					$message !== '' ? substr((string) $message, 0, 255) : null,
					substr($slotKey, 0, 32),
					substr($className, 0, 191),
					$sessionDate !== '' ? $sessionDate : null,
					date('Y-m-d H:i:s'),
				)
			);
		} catch (Exception $e) {
			// best-effort
		}
	}
}
