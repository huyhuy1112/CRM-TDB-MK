<?php
/*+***********************************************************************************
 * Chuông Modern Notifications: mention, gộp CSKH, preference âm thanh (mọi máy).
 *
 * Phân loại 5 nhóm trên chuông (khớp Trung tâm cảnh báo):
 *   Cảnh báo · Thông báo · Lịch hẹn · Việc cần xử lý · Đã xử lý
 *************************************************************************************/

class Vtiger_NotificationService {

	const CSKH_ID_PREFIX = 'cskh:';
	const CSKH_CACHE_TTL = 45;

	/* ---- 5 nhóm hiển thị trên chuông (thứ tự như ảnh mẫu của khách) ---- */
	const CAT_CANH_BAO  = 'canh_bao';
	const CAT_THONG_BAO = 'thong_bao';
	const CAT_LICH_HEN  = 'lich_hen';
	const CAT_CONG_VIEC = 'cong_viec';
	const CAT_DA_XU_LY  = 'da_xu_ly';

	/**
	 * @return PearDatabase
	 */
	protected static function db() {
		return PearDatabase::getInstance();
	}

	public static function ensurePrefSchema() {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		self::db()->pquery(
			"CREATE TABLE IF NOT EXISTS bace_user_notification_pref (
				userid INT UNSIGNED NOT NULL PRIMARY KEY,
				sound_enabled TINYINT(1) NOT NULL DEFAULT 1,
				volume DECIMAL(3,2) NOT NULL DEFAULT 0.70,
				updated_at DATETIME NOT NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			array()
		);
		// Per-user channel toggles (JSON object of channel => 0|1)
		try {
			$cols = self::db()->pquery("SHOW COLUMNS FROM bace_user_notification_pref LIKE 'channels_json'", array());
			if (!$cols || self::db()->num_rows($cols) === 0) {
				self::db()->pquery(
					'ALTER TABLE bace_user_notification_pref ADD COLUMN channels_json TEXT NULL',
					array()
				);
			}
		} catch (Exception $e) {
			// ignore — column may already exist
		}
	}

	/**
	 * Channel keys users can toggle in Settings.
	 * @return array<string,array{label:string,group:string,default:bool}>
	 */
	public static function channelCatalog() {
		return array(
			'leads_assign' => array('label' => 'Lead mới / được giao', 'group' => 'Bán hàng', 'default' => true),
			'potentials_assign' => array('label' => 'Cơ hội mới / được giao', 'group' => 'Bán hàng', 'default' => true),
			'potentials_reminder' => array('label' => 'Cơ hội sắp đến hạn', 'group' => 'Bán hàng', 'default' => true),
			'accounts_assign' => array('label' => 'Khách hàng (Tổ chức) mới / được giao', 'group' => 'Bán hàng', 'default' => true),
			'contacts_assign' => array('label' => 'Liên hệ mới / được giao', 'group' => 'Bán hàng', 'default' => true),
			'quotes_assign' => array('label' => 'Báo giá mới / được giao', 'group' => 'Bán hàng', 'default' => true),
			'salesorder_assign' => array('label' => 'Đơn hàng mới / được giao', 'group' => 'Bán hàng', 'default' => true),
			'helpdesk_assign' => array('label' => 'Ticket hỗ trợ mới / được giao', 'group' => 'Hỗ trợ', 'default' => true),
			'cskh' => array('label' => 'Cảnh báo CSKH / chăm sóc', 'group' => 'Hỗ trợ', 'default' => true),
			'mention' => array('label' => 'Được @mention trong ghi chú', 'group' => 'Chung', 'default' => true),
			'calendar_reminder' => array('label' => 'Nhắc lịch / sự kiện', 'group' => 'Chung', 'default' => true),
			'project_assign' => array('label' => 'Dự án / task được giao', 'group' => 'Quản lý', 'default' => true),
			'project_reminder' => array('label' => 'Dự án / task sắp hết hạn', 'group' => 'Quản lý', 'default' => true),
			'warehouse_expiry' => array('label' => 'Kho — cảnh báo hết hạn', 'group' => 'Kho', 'default' => true),
			'salesorder_payment' => array('label' => 'Đơn hàng — nhắc thu tiền', 'group' => 'Bán hàng', 'default' => true),
		);
	}

	/**
	 * Map CRM module + notif type → preference channel.
	 */
	public static function channelForModule($module, $notifType = 'assign') {
		$module = (string) $module;
		$notifType = (string) $notifType;
		if ($notifType === 'mention') {
			return 'mention';
		}
		if ($notifType === 'cskh') {
			return 'cskh';
		}
		if ($notifType === 'payment') {
			return 'salesorder_payment';
		}
		$map = array(
			'Leads' => array('assign' => 'leads_assign'),
			'Potentials' => array('assign' => 'potentials_assign', 'reminder' => 'potentials_reminder'),
			'Accounts' => array('assign' => 'accounts_assign'),
			'Contacts' => array('assign' => 'contacts_assign'),
			'Quotes' => array('assign' => 'quotes_assign'),
			'SalesOrder' => array('assign' => 'salesorder_assign', 'payment' => 'salesorder_payment'),
			'HelpDesk' => array('assign' => 'helpdesk_assign'),
			'Calendar' => array('assign' => 'calendar_reminder', 'reminder' => 'calendar_reminder'),
			'Events' => array('assign' => 'calendar_reminder', 'reminder' => 'calendar_reminder'),
			'Project' => array('assign' => 'project_assign', 'reminder' => 'project_reminder'),
			'ProjectTask' => array('assign' => 'project_assign', 'reminder' => 'project_reminder'),
			'Warehouse' => array('assign' => 'warehouse_expiry', 'reminder' => 'warehouse_expiry', 'other' => 'warehouse_expiry'),
		);
		if (isset($map[$module][$notifType])) {
			return $map[$module][$notifType];
		}
		if (isset($map[$module]['assign'])) {
			return $map[$module]['assign'];
		}
		return '';
	}

	/**
	 * @param int $userId
	 * @return array<string,bool> all catalog keys
	 */
	public static function getChannelPrefs($userId) {
		$userId = (int) $userId;
		$catalog = self::channelCatalog();
		$prefs = array();
		foreach ($catalog as $key => $meta) {
			$prefs[$key] = !empty($meta['default']);
		}
		if ($userId <= 0) {
			return $prefs;
		}
		self::ensurePrefSchema();
		$res = self::db()->pquery(
			'SELECT channels_json FROM bace_user_notification_pref WHERE userid = ?',
			array($userId)
		);
		if ($res && self::db()->num_rows($res) > 0) {
			$raw = self::db()->query_result($res, 0, 'channels_json');
			$decoded = $raw ? json_decode((string) $raw, true) : null;
			if (is_array($decoded)) {
				foreach ($catalog as $key => $meta) {
					if (array_key_exists($key, $decoded)) {
						$prefs[$key] = !empty($decoded[$key]) && $decoded[$key] !== '0' && $decoded[$key] !== 0;
					}
				}
			}
		}
		return $prefs;
	}

	/**
	 * @param int $userId
	 * @param string $channel
	 * @return bool
	 */
	public static function isChannelEnabled($userId, $channel) {
		$channel = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $channel));
		if ($channel === '') {
			return true;
		}
		$prefs = self::getChannelPrefs($userId);
		if (!array_key_exists($channel, $prefs)) {
			return true;
		}
		return !empty($prefs[$channel]);
	}

	/**
	 * @param int $userId
	 * @param array $channels channel => bool
	 * @return array<string,bool>
	 */
	public static function setChannelPrefs($userId, array $channels) {
		$userId = (int) $userId;
		if ($userId <= 0) {
			return self::getChannelPrefs(0);
		}
		self::ensurePrefSchema();
		$catalog = self::channelCatalog();
		$current = self::getChannelPrefs($userId);
		foreach ($channels as $key => $val) {
			$key = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $key));
			if (!isset($catalog[$key])) {
				continue;
			}
			$current[$key] = !($val === false || $val === 0 || $val === '0' || $val === 'false');
		}
		$store = array();
		foreach ($catalog as $key => $_meta) {
			$store[$key] = !empty($current[$key]) ? 1 : 0;
		}
		$json = json_encode($store);
		$sound = self::getSoundPref($userId);
		$now = date('Y-m-d H:i:s');
		self::db()->pquery(
			'INSERT INTO bace_user_notification_pref (userid, sound_enabled, volume, channels_json, updated_at)
			 VALUES (?,?,?,?,?)
			 ON DUPLICATE KEY UPDATE channels_json = VALUES(channels_json), updated_at = VALUES(updated_at)',
			array($userId, $sound['enabled'] ? 1 : 0, $sound['volume'], $json, $now)
		);
		return self::getChannelPrefs($userId);
	}

	/**
	 * Create notification only if user enabled the channel.
	 *
	 * @param int $userId
	 * @param string $module
	 * @param int $recordId
	 * @param string $message
	 * @param string $notifType
	 * @param string $channel empty → derive from module+type
	 * @return int
	 */
	public static function createIfEnabled($userId, $module, $recordId, $message, $notifType = 'other', $channel = '') {
		if ($channel === '') {
			$channel = self::channelForModule($module, $notifType);
		}
		if ($channel !== '' && !self::isChannelEnabled($userId, $channel)) {
			return 0;
		}
		return self::create($userId, $module, $recordId, $message, $notifType);
	}

	/**
	 * Register event handlers + Settings menu (idempotent).
	 */
	public static function ensureInstalled() {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		self::ensurePrefSchema();
		self::ensureHandlersRegistered();
		self::ensureSettingsMenu();
	}

	public static function ensureHandlersRegistered() {
		$adb = self::db();
		$handlers = array(
			array('AccountsHandler', 'modules/Accounts/AccountsHandler.php'),
			array('ContactsHandler', 'modules/Contacts/ContactsHandler.php'),
			array('PotentialsHandler', 'modules/Potentials/PotentialsHandler.php'),
			array('HelpDeskHandler', 'modules/HelpDesk/HelpDeskHandler.php'),
			array('LeadsAssignHandler', 'modules/Leads/handlers/LeadsAssignHandler.php'),
			array('QuotesAssignHandler', 'modules/Quotes/QuotesAssignHandler.php'),
			array('SalesOrderAssignHandler', 'modules/SalesOrder/SalesOrderAssignHandler.php'),
		);
		foreach ($handlers as $h) {
			$class = $h[0];
			$path = $h[1];
			$exists = $adb->pquery(
				'SELECT eventhandler_id, is_active FROM vtiger_eventhandlers WHERE handler_class = ? AND event_name = ? LIMIT 1',
				array($class, 'vtiger.entity.aftersave.final')
			);
			if ($exists && $adb->num_rows($exists) > 0) {
				$id = (int) $adb->query_result($exists, 0, 'eventhandler_id');
				$active = (int) $adb->query_result($exists, 0, 'is_active');
				if ($active !== 1) {
					$adb->pquery('UPDATE vtiger_eventhandlers SET is_active = 1, handler_path = ? WHERE eventhandler_id = ?', array($path, $id));
				}
				continue;
			}
			$handlerId = $adb->getUniqueId('vtiger_eventhandlers');
			$adb->pquery(
				'INSERT INTO vtiger_eventhandlers (eventhandler_id, event_name, handler_path, handler_class, cond, is_active, dependent_on)
				 VALUES (?,?,?,?,?,?,?)',
				array($handlerId, 'vtiger.entity.aftersave.final', $path, $class, '', 1, '[]')
			);
		}
	}

	public static function ensureSettingsMenu() {
		$adb = self::db();
		$name = 'LBL_NK_NOTIFICATION_PREFS';
		$exists = $adb->pquery('SELECT fieldid FROM vtiger_settings_field WHERE name = ? LIMIT 1', array($name));
		if ($exists && $adb->num_rows($exists) > 0) {
			return;
		}
		$blockid = 0;
		foreach (array('LBL_USER_MANAGEMENT', 'LBL_OTHER_SETTINGS', 'LBL_CONFIGURATION') as $label) {
			if (function_exists('getSettingsBlockId')) {
				$blockid = (int) getSettingsBlockId($label);
			}
			if ($blockid > 0) {
				break;
			}
		}
		if ($blockid <= 0) {
			$blockRes = $adb->pquery('SELECT blockid FROM vtiger_settings_blocks ORDER BY sequence ASC LIMIT 1', array());
			if ($blockRes && $adb->num_rows($blockRes) > 0) {
				$blockid = (int) $adb->query_result($blockRes, 0, 'blockid');
			}
		}
		if ($blockid <= 0) {
			return;
		}
		$seq = 1;
		$seqRes = $adb->pquery('SELECT MAX(sequence) AS max_seq FROM vtiger_settings_field WHERE blockid = ?', array($blockid));
		if ($seqRes && $adb->num_rows($seqRes) > 0) {
			$seq = (int) $adb->query_result($seqRes, 0, 'max_seq') + 1;
		}
		$fieldid = $adb->getUniqueID('vtiger_settings_field');
		$adb->pquery(
			'INSERT INTO vtiger_settings_field (fieldid, blockid, name, iconpath, description, linkto, sequence, active)
			 VALUES (?,?,?,?,?,?,?,?)',
			array(
				$fieldid,
				$blockid,
				$name,
				'',
				'LBL_NK_NOTIFICATION_PREFS_DESC',
				'index.php?module=Vtiger&parent=Settings&view=NotificationPrefs',
				$seq,
				0,
			)
		);
	}

	/**
	 * @param int $userId
	 * @return array{enabled:bool,volume:float}
	 */
	public static function getSoundPref($userId) {
		$userId = (int)$userId;
		if ($userId <= 0) {
			return array('enabled' => true, 'volume' => 0.7);
		}
		self::ensurePrefSchema();
		$res = self::db()->pquery(
			'SELECT sound_enabled, volume FROM bace_user_notification_pref WHERE userid = ?',
			array($userId)
		);
		if ($res && self::db()->num_rows($res) > 0) {
			return array(
				'enabled' => ((int)self::db()->query_result($res, 0, 'sound_enabled')) === 1,
				'volume' => max(0.0, min(1.0, (float)self::db()->query_result($res, 0, 'volume'))),
			);
		}
		return array('enabled' => true, 'volume' => 0.7);
	}

	/**
	 * @param int $userId
	 * @param bool $enabled
	 * @param float|null $volume
	 * @return array{enabled:bool,volume:float}
	 */
	public static function setSoundPref($userId, $enabled, $volume = null) {
		$userId = (int)$userId;
		if ($userId <= 0) {
			return self::getSoundPref(0);
		}
		self::ensurePrefSchema();
		$current = self::getSoundPref($userId);
		$vol = $volume === null ? $current['volume'] : max(0.0, min(1.0, (float)$volume));
		$en = $enabled ? 1 : 0;
		$now = date('Y-m-d H:i:s');
		self::db()->pquery(
			'INSERT INTO bace_user_notification_pref (userid, sound_enabled, volume, updated_at)
			 VALUES (?,?,?,?)
			 ON DUPLICATE KEY UPDATE sound_enabled = VALUES(sound_enabled),
			   volume = VALUES(volume), updated_at = VALUES(updated_at)',
			array($userId, $en, $vol, $now)
		);
		return array('enabled' => (bool)$en, 'volume' => $vol);
	}

	/**
	 * Nội dung assign rõ: ai giao + loại bản ghi + tên.
	 */
	public static function formatAssignMessage($recordLabel, $recordTitle, $actorUserId = null) {
		global $current_user;
		$recordLabel = trim((string) $recordLabel);
		$recordTitle = trim((string) $recordTitle);
		if ($recordLabel === '') {
			$recordLabel = 'bản ghi';
		}
		if ($recordTitle === '') {
			$recordTitle = '(không tên)';
		}
		$actorName = '';
		$uid = $actorUserId !== null ? (int) $actorUserId : 0;
		if ($uid <= 0 && !empty($current_user) && !empty($current_user->id)) {
			$uid = (int) $current_user->id;
		}
		if ($uid > 0) {
			try {
				$adb = self::db();
				$res = $adb->pquery(
					'SELECT first_name, last_name, user_name FROM vtiger_users WHERE id = ?',
					array($uid)
				);
				if ($res && $adb->num_rows($res) > 0) {
					$actorName = trim($adb->query_result($res, 0, 'first_name') . ' ' . $adb->query_result($res, 0, 'last_name'));
					if ($actorName === '') {
						$actorName = (string) $adb->query_result($res, 0, 'user_name');
					}
				}
			} catch (Exception $e) {
				$actorName = '';
			}
		}
		if ($actorName !== '') {
			return $actorName . ' đã giao ' . $recordLabel . ' cho bạn: ' . $recordTitle;
		}
		return 'Bạn được giao ' . $recordLabel . ': ' . $recordTitle;
	}

	/**
	 * @param int $userId
	 * @param string $module
	 * @param int $recordId
	 * @param string $message
	 * @param string $notifType mention|assign|cskh|reminder|other
	 * @return int insert id
	 */
	public static function create($userId, $module, $recordId, $message, $notifType = 'other') {
		$userId = (int)$userId;
		$recordId = (int)$recordId;
		$module = trim((string)$module);
		$message = trim((string)$message);
		if ($userId <= 0 || $module === '' || $message === '') {
			return 0;
		}
		if (function_exists('mb_substr')) {
			$message = mb_substr($message, 0, 800, 'UTF-8');
		} else {
			$message = substr($message, 0, 800);
		}
		// Type encoded as zero-width prefix so old UI still works; stripped on read.
		$message = self::encodeTypePrefix($notifType) . $message;
		self::db()->pquery(
			'INSERT INTO vtiger_notifications (userid, module, recordid, message, is_read, created_at)
			 VALUES (?,?,?,?,0,NOW())',
			array($userId, $module, $recordId, $message)
		);
		return (int)self::db()->getLastInsertID();
	}

	protected static function encodeTypePrefix($type) {
		$type = preg_replace('/[^a-z_]/', '', strtolower((string)$type));
		if ($type === '' || $type === 'other') {
			return '';
		}
		return '[t:' . $type . ']';
	}

	/**
	 * @param string $message
	 * @return array{type:string,message:string}
	 */
	public static function decodeMessage($message) {
		$message = (string)$message;
		$type = 'other';
		/* Ưu tiên token [t:type] — có thể đứng đầu hoặc sau prefix (vd. mark test). */
		if (preg_match('/\[t:([a-z_]+)\]/i', $message, $m, PREG_OFFSET_CAPTURE)) {
			$type = strtolower($m[1][0]);
			$start = (int) $m[0][1];
			$len = strlen($m[0][0]);
			$message = trim(substr($message, 0, $start) . substr($message, $start + $len));
		} elseif (self::hasR1Marker($message)) {
			/* Thông báo R1 (marker [[mk_r1:...]]) — loại riêng, KHÔNG rơi vào cskh/other.
			   Nhờ vậy nhóm "Lịch hẹn" đúng & luôn ở đầu danh sách chuông. */
			$type = 'r1';
		} else {
			$type = self::inferTypeFromText($message);
		}
		return array('type' => $type, 'message' => $message);
	}

	/**
	 * Message có marker R1 hay không ([[mk_r1:leadId=..;status=..;..]]).
	 *
	 * @param string $message
	 * @return bool
	 */
	public static function hasR1Marker($message) {
		return (bool)preg_match('/\[\[mk_r1:/i', (string)$message);
	}

	protected static function inferTypeFromText($message) {
		$m = (string)$message;
		if (stripos($m, 'được assign') !== false || stripos($m, 'assigned') !== false || stripos($m, 'được giao') !== false) {
			return 'assign';
		}
		if (stripos($m, 'nhắc đến bạn') !== false || stripos($m, 'mention') !== false || stripos($m, '@') === 0) {
			return 'mention';
		}
		// Chỉ CSKH thật — KHÔNG lấy "sắp đến hạn" (Báo giá/HĐ cũng dùng câu đó → nhảy nhầm sang Quotes)
		if (stripos($m, 'Cần CSKH') !== false || stripos($m, 'Cần chăm sóc') !== false
			|| stripos($m, 'Không tương tác') !== false
			|| preg_match('/\bR\d{1,2}\b/u', $m)) {
			return 'cskh';
		}
		if (stripos($m, 'sắp đến hạn') !== false || stripos($m, 'sắp hết hạn') !== false || stripos($m, 'deadline') !== false) {
			return 'reminder';
		}
		return 'other';
	}

	/**
	 * Parse @Name tokens and create mention notifications.
	 *
	 * @param string $commentContent
	 * @param int $commentId
	 * @param int $relatedToCrmId parent record
	 * @param int $authorUserId
	 * @return int number of notifications created
	 */
	public static function notifyMentionsFromComment($commentContent, $commentId, $relatedToCrmId, $authorUserId) {
		$commentContent = html_entity_decode(strip_tags((string)$commentContent), ENT_QUOTES, 'UTF-8');
		$commentId = (int)$commentId;
		$relatedToCrmId = (int)$relatedToCrmId;
		$authorUserId = (int)$authorUserId;
		if ($commentContent === '' || $relatedToCrmId <= 0) {
			return 0;
		}

		$mentionedIds = self::resolveMentionedUserIds($commentContent, $authorUserId);
		if (empty($mentionedIds)) {
			return 0;
		}

		$parentModule = 'Vtiger';
		try {
			$setype = getSalesEntityType($relatedToCrmId);
			if (!empty($setype)) {
				$parentModule = $setype;
			}
		} catch (Exception $e) {
			// keep default
		}

		$authorName = 'Ai đó';
		try {
			if (function_exists('getUserFullName')) {
				$n = getUserFullName($authorUserId);
				if ($n) {
					$authorName = $n;
				}
			}
		} catch (Exception $e) {
			// ignore
		}

		$preview = $commentContent;
		if (function_exists('mb_substr')) {
			$preview = mb_substr($preview, 0, 120, 'UTF-8');
			if (mb_strlen($commentContent, 'UTF-8') > 120) {
				$preview .= '…';
			}
		} else {
			$preview = substr($preview, 0, 120);
			if (strlen($commentContent) > 120) {
				$preview .= '…';
			}
		}

		$parentLabel = '';
		try {
			$names = getEntityName($parentModule, array($relatedToCrmId));
			if (is_array($names) && !empty($names[$relatedToCrmId])) {
				$parentLabel = $names[$relatedToCrmId];
			}
		} catch (Exception $e) {
			// ignore
		}

		$moduleLabel = $parentModule;
		$msgParts = array($authorName . ' đã nhắc đến bạn trong ghi chú');
		if ($parentLabel !== '') {
			$msgParts[] = $moduleLabel . ': ' . $parentLabel;
		}
		$msgParts[] = $preview;
		$message = implode("\n", $msgParts);

		$created = 0;
		foreach ($mentionedIds as $uid) {
			$dup = self::db()->pquery(
				"SELECT id FROM vtiger_notifications
				 WHERE userid = ? AND module = ? AND recordid = ?
				   AND message LIKE ?
				   AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
				 LIMIT 1",
				array($uid, $parentModule, $relatedToCrmId, '%[t:mention]%đã nhắc đến bạn%')
			);
			if ($dup && self::db()->num_rows($dup) > 0) {
				continue;
			}
			$id = self::createIfEnabled($uid, $parentModule, $relatedToCrmId, $message, 'mention', 'mention');
			if ($id > 0) {
				$created++;
			}
		}
		return $created;
	}

	/**
	 * @param string $text
	 * @param int $excludeUserId
	 * @return int[]
	 */
	public static function resolveMentionedUserIds($text, $excludeUserId = 0) {
		$excludeUserId = (int)$excludeUserId;
		$tokens = array();
		if (preg_match_all('/@([^\s@<>\[\]{}()]+)/u', $text, $matches)) {
			foreach ($matches[1] as $raw) {
				$token = trim($raw, ".,;:!?\"'`");
				if ($token !== '') {
					$tokens[] = $token;
				}
			}
		}
		if (empty($tokens)) {
			return array();
		}

		$adb = self::db();
		$res = $adb->pquery(
			"SELECT id, user_name, first_name, last_name
			 FROM vtiger_users
			 WHERE status = 'Active' AND deleted = 0",
			array()
		);
		if (!$res) {
			return array();
		}

		$userKeys = array(); // normalized key => id
		while ($row = $adb->fetchByAssoc($res)) {
			$uid = (int)$row['id'];
			if ($uid <= 0 || $uid === $excludeUserId) {
				continue;
			}
			$first = decode_html(isset($row['first_name']) ? $row['first_name'] : '');
			$last = decode_html(isset($row['last_name']) ? $row['last_name'] : '');
			$userName = decode_html(isset($row['user_name']) ? $row['user_name'] : '');
			$full = trim($first . ' ' . $last);
			$compact = preg_replace('/\s+/u', '', $full);
			$variants = array(
				self::normKey($userName),
				self::normKey($full),
				self::normKey($compact),
				self::normKey($first . $last),
				self::normKey($last . $first),
				self::normKey($last . ' ' . $first),
			);
			foreach ($variants as $k) {
				if ($k !== '') {
					$userKeys[$k] = $uid;
				}
			}
		}

		$found = array();
		foreach ($tokens as $token) {
			$k = self::normKey($token);
			if ($k !== '' && isset($userKeys[$k])) {
				$found[$userKeys[$k]] = true;
			}
		}
		return array_map('intval', array_keys($found));
	}

	protected static function normKey($s) {
		$s = decode_html((string)$s);
		$s = trim($s);
		if ($s === '') {
			return '';
		}
		// Vietnamese-friendly lowercase
		if (function_exists('mb_strtolower')) {
			$s = mb_strtolower($s, 'UTF-8');
		} else {
			$s = strtolower($s);
		}
		$s = preg_replace('/\s+/u', '', $s);
		return $s;
	}

	/**
	 * @param int $userId
	 * @return array[]
	 */
	public static function fetchCskhAlerts($userId) {
		$userId = (int)$userId;
		if ($userId <= 0) {
			return array();
		}
		if (!self::isChannelEnabled($userId, 'cskh')) {
			return array();
		}
		// Session cache — poll every ~3s would otherwise be heavy.
		if (session_status() === PHP_SESSION_ACTIVE) {
			$cache = isset($_SESSION['mk_cskh_notif_cache']) ? $_SESSION['mk_cskh_notif_cache'] : null;
			if (is_array($cache)
				&& isset($cache['uid'], $cache['t'], $cache['rows'])
				&& (int)$cache['uid'] === $userId
				&& (time() - (int)$cache['t']) < self::CSKH_CACHE_TTL
			) {
				return $cache['rows'];
			}
		}

		$rows = array();
		try {
			$path = 'modules/HelpDesk/models/TagRuleEngineService.php';
			if (!is_file($path)) {
				return array();
			}
			require_once $path;
			if (!class_exists('HelpDesk_TagRuleEngineService')) {
				return array();
			}
			$svc = HelpDesk_TagRuleEngineService::getInstance();
			if (!method_exists($svc, 'getAlerts')) {
				return array();
			}
			$alerts = $svc->getAlerts($userId, 40);
			foreach ($alerts as $a) {
				$leadId = (int)(isset($a['lead_id']) ? $a['lead_id'] : 0);
				$rule = isset($a['rule']) && is_array($a['rule']) ? $a['rule'] : array();
				$ruleId = isset($rule['id']) ? (string)$rule['id'] : 'rule-cskh';
				$name = isset($a['name']) ? $a['name'] : ('Lead #' . $leadId);
				$days = isset($a['days_idle']) ? (int)$a['days_idle'] : 0;
				$ruleName = isset($rule['name']) ? $rule['name'] : 'Cảnh báo';
				$next = isset($a['next_action']) ? $a['next_action'] : '';
				$alertAtLabel = isset($a['alert_at_label']) ? trim((string) $a['alert_at_label']) : '';
				$title = 'Gọi · ' . $name;
				if ($ruleName !== '') {
					$title = $ruleName . ' · ' . $name;
				}
				if ($alertAtLabel !== '') {
					$body = $next !== '' ? $next : ('Đến hạn chăm sóc ' . $alertAtLabel);
				} else {
					$body = 'Không tương tác ~' . $days . ' ngày';
					if ($next !== '') {
						$body .= "\n" . $next;
					}
				}
				$virtualId = self::CSKH_ID_PREFIX . $leadId . ':' . $ruleId;
				$alertAt = isset($a['alert_at']) ? trim((string) $a['alert_at']) : '';
				if ($alertAt !== '' && strtotime($alertAt)) {
					$createdAt = date('Y-m-d H:i:s', strtotime($alertAt));
				} else {
					// Stable timestamp (day grain) so poll doesn't re-render text/time every few seconds.
					$ts = time() - max(0, $days) * 86400;
					$createdAt = date('Y-m-d 12:00:00', $ts);
				}
				$listUrl = 'index.php?module=Leads&view=List&app=SALES&mk_focus=' . $leadId;
				$rows[] = array(
					'id' => $virtualId,
					'module' => 'Leads',
					'recordid' => $leadId,
					'message' => $title . "\n" . $body,
					'created_at' => $createdAt,
					'is_read' => 0,
					'notif_type' => 'cskh',
					// Luôn Lead list — không tin detail_url ngoài (tránh nhảy Quotes)
					'detail_url' => $listUrl,
					'cskh_rule_id' => $ruleId,
					'cskh_lead_id' => $leadId,
					'days_idle' => $days,
					'mk_focus' => $leadId,
				);
			}
		} catch (Exception $e) {
			$rows = array();
		}

		if (session_status() === PHP_SESSION_ACTIVE) {
			$_SESSION['mk_cskh_notif_cache'] = array(
				'uid' => $userId,
				't' => time(),
				'rows' => $rows,
			);
		}
		return $rows;
	}

	public static function bustCskhCache() {
		if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['mk_cskh_notif_cache'])) {
			unset($_SESSION['mk_cskh_notif_cache']);
		}
	}

	/**
	 * @param string $virtualId
	 * @return array{lead_id:int,rule_id:string}|null
	 */
	public static function parseCskhId($virtualId) {
		$virtualId = (string)$virtualId;
		if (strpos($virtualId, self::CSKH_ID_PREFIX) !== 0) {
			return null;
		}
		$rest = substr($virtualId, strlen(self::CSKH_ID_PREFIX));
		// leadId:ruleId — rule id may contain colons rarely; first numeric segment = lead
		if (!preg_match('/^(\d+):(.+)$/', $rest, $m)) {
			return null;
		}
		return array(
			'lead_id' => (int)$m[1],
			'rule_id' => $m[2],
		);
	}

	/**
	 * Mark CSKH alert as done for this user (hide from list).
	 */
	public static function dismissCskh($userId, $virtualId) {
		$parsed = self::parseCskhId($virtualId);
		if (!$parsed) {
			return false;
		}
		$path = 'modules/HelpDesk/models/TagRuleEngineService.php';
		if (!is_file($path)) {
			return false;
		}
		require_once $path;
		if (!class_exists('HelpDesk_TagRuleEngineService')) {
			return false;
		}
		$svc = HelpDesk_TagRuleEngineService::getInstance();
		if (method_exists($svc, 'upsertDismissal')) {
			$svc->upsertDismissal((int)$userId, $parsed['lead_id'], $parsed['rule_id'], null);
			try {
				require_once 'modules/Vtiger/models/CareActivityService.php';
				Vtiger_CareActivityService::log(
					'Leads',
					$parsed['lead_id'],
					'CSKH',
					'Xác nhận đã xử lý thông báo',
					(string) $parsed['rule_id'],
					$userId
				);
			} catch (Exception $e) {
				// ignore
			}
			self::bustCskhCache();
			return true;
		}
		return false;
	}

	/**
	 * Dismiss all CSKH currently visible to the user.
	 */
	public static function dismissAllCskh($userId) {
		$alerts = self::fetchCskhAlerts($userId);
		foreach ($alerts as $row) {
			if (!empty($row['id'])) {
				self::dismissCskh($userId, $row['id']);
			}
		}
		self::bustCskhCache();
	}

	/**
	 * Enrich DB row for API.
	 */
	public static function normalizeDbRow(array $row) {
		$decoded = self::decodeMessage(isset($row['message']) ? decode_html($row['message']) : '');
		$row['message'] = $decoded['message'];
		$row['notif_type'] = $decoded['type'];
		$row['is_read'] = isset($row['is_read']) ? (int)$row['is_read'] : 0;
		$mod = isset($row['module']) ? $row['module'] : 'Vtiger';
		$rid = isset($row['recordid']) ? (int)$row['recordid'] : 0;

		/* Calendar / Events: gắn khách liên quan (Lead/Contact/…) để chuông đủ thông tin
		   và click ra list + sáng dòng đúng hồ sơ. */
		$related = null;
		if (in_array($mod, array('Calendar', 'Events'), true) && $rid > 0) {
			$related = self::resolveActivityRelated($rid);
			if ($related && !empty($related['name'])) {
				$row['related_module'] = $related['module'];
				$row['related_recordid'] = (int) $related['recordid'];
				$row['related_name'] = $related['name'];
				if (!self::messageAlreadyHasRelatedName($row['message'], $related['name'])) {
					$row['message'] = self::prependRelatedName($row['message'], $related['name'], $related['module']);
				}
				$row['detail_url'] = self::detailUrlForModule(
					$related['module'],
					(int) $related['recordid'],
					'',
					$row['notif_type']
				);
				return $row;
			}
		}

		$row['detail_url'] = self::detailUrlForModule(
			$mod,
			$rid,
			isset($row['detail_url']) ? $row['detail_url'] : '',
			$row['notif_type']
		);
		return $row;
	}

	/**
	 * Resolve hồ sơ liên quan của 1 Activity (parent_id / contact).
	 *
	 * @param int $activityId
	 * @return array{module:string,recordid:int,name:string}|null
	 */
	public static function resolveActivityRelated($activityId) {
		$activityId = (int) $activityId;
		if ($activityId <= 0) {
			return null;
		}
		static $cache = array();
		if (isset($cache[$activityId])) {
			return $cache[$activityId];
		}
		$adb = self::db();
		$crmId = 0;
		try {
			$res = $adb->pquery(
				'SELECT crmid FROM vtiger_seactivityrel WHERE activityid = ? LIMIT 1',
				array($activityId)
			);
			if ($res && $adb->num_rows($res) > 0) {
				$crmId = (int) $adb->query_result($res, 0, 'crmid');
			}
		} catch (Exception $e) {
			$crmId = 0;
		}
		if ($crmId <= 0) {
			try {
				$res = $adb->pquery(
					'SELECT contactid FROM vtiger_cntactivityrel WHERE activityid = ? LIMIT 1',
					array($activityId)
				);
				if ($res && $adb->num_rows($res) > 0) {
					$crmId = (int) $adb->query_result($res, 0, 'contactid');
				}
			} catch (Exception $e) {
				$crmId = 0;
			}
		}
		if ($crmId <= 0) {
			$cache[$activityId] = null;
			return null;
		}
		$module = '';
		try {
			if (function_exists('getSalesEntityType')) {
				$module = (string) getSalesEntityType($crmId);
			}
		} catch (Exception $e) {
			$module = '';
		}
		if ($module === '') {
			$cache[$activityId] = null;
			return null;
		}
		$name = self::recordDisplayName($module, $crmId);
		$out = array(
			'module' => $module,
			'recordid' => $crmId,
			'name' => $name !== '' ? $name : ($module . ' #' . $crmId),
		);
		$cache[$activityId] = $out;
		return $out;
	}

	/**
	 * Tên hiển thị ngắn của hồ sơ (Lead / Contact / Opp / Account…).
	 *
	 * @param string $module
	 * @param int $recordId
	 * @return string
	 */
	public static function recordDisplayName($module, $recordId) {
		$module = preg_replace('/[^A-Za-z0-9_]/', '', (string) $module);
		$recordId = (int) $recordId;
		if ($module === '' || $recordId <= 0) {
			return '';
		}
		$adb = self::db();
		try {
			if ($module === 'Leads') {
				$res = $adb->pquery(
					'SELECT firstname, lastname, company FROM vtiger_leaddetails WHERE leadid = ?',
					array($recordId)
				);
				if ($res && $adb->num_rows($res) > 0) {
					$fn = trim((string) $adb->query_result($res, 0, 'firstname'));
					$ln = trim((string) $adb->query_result($res, 0, 'lastname'));
					$co = trim((string) $adb->query_result($res, 0, 'company'));
					$name = trim($fn . ' ' . $ln);
					if ($name === '') {
						$name = $co;
					} elseif ($co !== '' && stripos($name, $co) === false) {
						$name .= ' · ' . $co;
					}
					return $name;
				}
			}
			if ($module === 'Contacts') {
				$res = $adb->pquery(
					'SELECT firstname, lastname FROM vtiger_contactdetails WHERE contactid = ?',
					array($recordId)
				);
				if ($res && $adb->num_rows($res) > 0) {
					return trim((string) $adb->query_result($res, 0, 'firstname') . ' ' . $adb->query_result($res, 0, 'lastname'));
				}
			}
			if ($module === 'Accounts') {
				$res = $adb->pquery('SELECT accountname FROM vtiger_account WHERE accountid = ?', array($recordId));
				if ($res && $adb->num_rows($res) > 0) {
					return trim((string) $adb->query_result($res, 0, 'accountname'));
				}
			}
			if ($module === 'Potentials') {
				$res = $adb->pquery('SELECT potentialname FROM vtiger_potential WHERE potentialid = ?', array($recordId));
				if ($res && $adb->num_rows($res) > 0) {
					return trim((string) $adb->query_result($res, 0, 'potentialname'));
				}
			}
		} catch (Exception $e) {
			return '';
		}
		return '';
	}

	/**
	 * @param string $message
	 * @param string $name
	 * @return bool
	 */
	protected static function messageAlreadyHasRelatedName($message, $name) {
		$message = (string) $message;
		$name = trim((string) $name);
		if ($name === '' || $message === '') {
			return false;
		}
		if (stripos($message, $name) !== false) {
			return true;
		}
		/* Tên có dạng "A · B" — đủ 1 phần cũng coi như đã có. */
		$parts = preg_split('/\s*·\s*/u', $name);
		if (is_array($parts)) {
			foreach ($parts as $p) {
				$p = trim((string) $p);
				if ($p !== '' && mb_strlen($p) >= 2 && stripos($message, $p) !== false) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Chèn dòng "Khách: …" vào đầu message.
	 *
	 * @param string $message
	 * @param string $name
	 * @param string $module
	 * @return string
	 */
	protected static function prependRelatedName($message, $name, $module = '') {
		$name = trim((string) $name);
		$message = trim((string) $message);
		if ($name === '') {
			return $message;
		}
		$modLabel = '';
		switch ($module) {
			case 'Leads':
				$modLabel = 'Lead';
				break;
			case 'Contacts':
				$modLabel = 'KH';
				break;
			case 'Accounts':
				$modLabel = 'Chủ quán';
				break;
			case 'Potentials':
				$modLabel = 'Cơ hội';
				break;
			default:
				$modLabel = '';
		}
		$prefix = $modLabel !== '' ? ($modLabel . ': ' . $name) : ('Khách: ' . $name);
		if ($message === '') {
			return $prefix;
		}
		return $prefix . "\n" . $message;
	}

	/* ------------------------------------------------------------------
	 * PHÂN LOẠI 5 NHÓM CHO CHUÔNG
	 * ------------------------------------------------------------------ */

	/**
	 * Metadata 5 nhóm (icon + màu) — dùng cho cả backend lẫn UI.
	 *
	 * @return array<string,array{label:string,icon:string,color:string}>
	 */
	public static function categoryCatalog() {
		return array(
			self::CAT_CANH_BAO  => array('label' => 'Cảnh báo', 'icon' => 'fa-exclamation-triangle', 'color' => '#e5484d'),
			self::CAT_THONG_BAO => array('label' => 'Thông báo', 'icon' => 'fa-bell', 'color' => '#3b82f6'),
			self::CAT_LICH_HEN  => array('label' => 'Lịch hẹn', 'icon' => 'fa-calendar-check-o', 'color' => '#10b981'),
			self::CAT_CONG_VIEC => array('label' => 'Việc cần xử lý', 'icon' => 'fa-tasks', 'color' => '#f59e0b'),
			self::CAT_DA_XU_LY  => array('label' => 'Đã xử lý', 'icon' => 'fa-check-circle', 'color' => '#22c55e'),
		);
	}

	/**
	 * Danh sách key hợp lệ của filter theo nhóm.
	 *
	 * @return string[]
	 */
	public static function validCategories() {
		return array_keys(self::categoryCatalog());
	}

	/**
	 * Suy ra nhóm từ notif_type (fallback khi không khớp được notice).
	 *
	 * @param string $notifType
	 * @return string
	 */
	public static function categoryFromType($notifType) {
		switch (strtolower(trim((string) $notifType))) {
			case 'payment':
			case 'cskh':
				return self::CAT_CANH_BAO;
			case 'mention':
			case 'other':
				return self::CAT_THONG_BAO;
			case 'reminder':
			case 'r1':
				return self::CAT_LICH_HEN;
			case 'assign':
				return self::CAT_CONG_VIEC;
			default:
				return self::CAT_THONG_BAO;
		}
	}

	/**
	 * Gắn nhóm cho 1 dòng thông báo.
	 *
	 * Ưu tiên tra ngược qua bảng notice (source_key = bell:<id> / bell:b4:<id>)
	 * để nhóm khớp chính xác với Trung tâm; không khớp thì suy ra từ notif_type.
	 *
	 * @param array $row (đã normalize)
	 * @param array $noticeMap map id => array(group, status)
	 * @return string
	 */
	public static function categoryForRow(array $row, array $noticeMap = array()) {
		$id = isset($row['id']) ? (string) $row['id'] : '';
		if ($id !== '' && isset($noticeMap[$id])) {
			$info = $noticeMap[$id];
			if (is_array($info)) {
				$status = isset($info['status']) ? (string) $info['status'] : '';
				if ($status === 'done') {
					return self::CAT_DA_XU_LY;
				}
				$group = isset($info['group']) ? (string) $info['group'] : '';
				if ($group !== '') {
					return $group;
				}
			} else {
				return (string) $info;
			}
		}
		return self::categoryFromType(isset($row['notif_type']) ? $row['notif_type'] : 'other');
	}

	/**
	 * Lấy map id(chuông) => array(group, status) cho các thông báo đã quét sang Trung tâm.
	 *
	 * @param string[] $ids
	 * @return array<string,array{group:string,status:string}>
	 */
	protected static function noticeGroupMap(array $ids) {
		$map = array();
		if (empty($ids)) {
			return $map;
		}
		$numeric = array();
		foreach ($ids as $id) {
			if (ctype_digit((string) $id)) {
				$numeric[] = (int) $id;
			}
		}
		if (empty($numeric)) {
			return $map;
		}
		/* source_key lưu dạng 'bell:123' / 'bell:b4:123' */
		$keys = array();
		foreach ($numeric as $nid) {
			$keys[] = 'bell:' . $nid;
			$keys[] = 'bell:b4:' . $nid;
		}
		try {
			$in = generateQuestionMarks($keys);
			$res = self::db()->pquery(
				'SELECT source_key, notice_group, status FROM vtiger_mk_notice
				 WHERE source_key IN (' . $in . ')',
				$keys
			);
		} catch (Exception $e) {
			return $map;
		}
		if (!$res) {
			return $map;
		}
		$db = self::db();
		while ($row = $db->fetchByAssoc($res)) {
			$sk = (string) $row['source_key'];
			if (!preg_match('/^bell:(?:b4:)?(\d+)$/', $sk, $m)) {
				continue;
			}
			$bellId = (string) $m[1];
			$group = (string) $row['notice_group'];
			$status = (string) $row['status'];
			/* Ưu tiên bản ghi 'cong_viec' (bell:b4) hơn bản ghi chung (bell:) */
			if (!isset($map[$bellId])) {
				$map[$bellId] = array('group' => $group, 'status' => $status);
			} else {
				if ($status === 'done') {
					$map[$bellId]['status'] = 'done';
				}
				if ($group === self::CAT_CONG_VIEC) {
					$map[$bellId]['group'] = $group;
				}
			}
		}
		return $map;
	}

	/**
	 * Lấy các dòng chuông đã được đánh dấu "Đã xử lý" ở Trung tâm.
	 *
	 * Truy vấn riêng (JOIN) nên nhóm "Đã xử lý" luôn có dữ liệu đúng,
	 * kể cả các id cũ nằm ngoài 500 dòng mới nhất.
	 *
	 * @param int $userId
	 * @param string $type all|read|unread
	 * @param int $limit
	 * @return array
	 */
	protected static function fetchDoneBellRows($userId, $type = 'all', $limit = 100) {
		$userId = (int) $userId;
		if ($userId <= 0) {
			return array();
		}
		$params = array($userId, $userId);
		$readClause = '';
		if ($type === 'read') {
			$readClause = ' AND n.is_read = 1';
		} elseif ($type === 'unread') {
			$readClause = ' AND n.is_read = 0';
		}
		try {
			$res = self::db()->pquery(
				'SELECT DISTINCT n.id, n.module, n.recordid, n.message, n.created_at, n.is_read
				 FROM vtiger_mk_notice m
				 INNER JOIN vtiger_notifications n
					 ON m.source_key IN (CONCAT(\'bell:\', n.id), CONCAT(\'bell:b4:\', n.id))
				 WHERE m.ownerid = ? AND m.status = \'done\' AND n.userid = ?' . $readClause . '
				 ORDER BY n.created_at DESC
				 LIMIT ' . (int) $limit,
				$params
			);
		} catch (Exception $e) {
			return array();
		}
		$out = array();
		if (!$res) {
			return array();
		}
		$db = self::db();
		while ($row = $db->fetchByAssoc($res)) {
			$out[] = self::normalizeDbRow($row);
		}
		return $out;
	}

	/**
	 * Chuông → nhóm (dùng cho filter + đếm).
	 *
	 * @param int $userId
	 * @param string $type all|read|unread
	 * @param int $limit
	 * @param string $filter all|<category>
	 * @return array{list:array,counts:array<string,int>,unread:array<string,int>}
	 */
	public static function getListByCategory($userId, $type = 'all', $limit = 40, $filter = 'all') {
		$userId = (int) $userId;
		$limit = max(5, min(200, (int) $limit));
		$type = in_array($type, array('all', 'read', 'unread'), true) ? $type : 'all';
		$categories = self::validCategories();
		$filter = in_array($filter, $categories, true) ? $filter : 'all';

		$adb = self::db();
		$params = array($userId);
		$where = 'userid = ?';
		if ($type === 'read') {
			$where .= ' AND is_read = 1';
		} elseif ($type === 'unread') {
			$where .= ' AND is_read = 0';
		}

		$sql = "SELECT id, module, recordid, message, created_at, is_read
				FROM vtiger_notifications
				WHERE $where
				ORDER BY created_at DESC
				LIMIT 500";
		$result = $adb->pquery($sql, $params);
		$rows = array();
		$ids = array();
		if ($result) {
			while ($row = $adb->fetchByAssoc($result)) {
				$rows[] = self::normalizeDbRow($row);
				$ids[] = (string) $row['id'];
			}
		}

		/* CSKH ảo (không có trong vtiger_notifications) */
		$cskh = array();
		if ($type === 'all' || $type === 'unread') {
			$cskh = self::fetchCskhAlerts($userId);
		}

		$noticeMap = self::noticeGroupMap($ids);
		foreach ($cskh as $c) {
			$noticeMap[(string) $c['id']] = array('group' => self::CAT_CANH_BAO, 'status' => 'open');
		}

		/* Các dòng đã xử lý ở Trung tâm (truy vấn riêng — kể cả id cũ) */
		$doneRows = self::fetchDoneBellRows($userId, $type, 200);
		$doneSeen = array();
		foreach ($doneRows as $i => $d) {
			$doneRows[$i]['category'] = self::CAT_DA_XU_LY;
			$doneSeen[(string) $d['id']] = true;
		}

		/* Gắn category cho từng dòng */
		foreach ($rows as $i => $row) {
			if (isset($doneSeen[(string) $row['id']])) {
				$rows[$i]['category'] = self::CAT_DA_XU_LY;
			} else {
				$rows[$i]['category'] = self::categoryForRow($row, $noticeMap);
			}
		}
		foreach ($cskh as $i => $row) {
			$cskh[$i]['category'] = self::CAT_CANH_BAO;
		}

		/* Đếm theo nhóm (chưa lọc) */
		$counts = array();
		$unreadCounts = array();
		foreach ($categories as $c) {
			$counts[$c] = 0;
			$unreadCounts[$c] = 0;
		}
		foreach ($rows as $row) {
			$cat = $row['category'];
			$counts[$cat] = isset($counts[$cat]) ? $counts[$cat] + 1 : 1;
			if ((int) $row['is_read'] === 0) {
				$unreadCounts[$cat] = isset($unreadCounts[$cat]) ? $unreadCounts[$cat] + 1 : 1;
			}
		}
		foreach ($cskh as $row) {
			$cat = $row['category'];
			$counts[$cat] = isset($counts[$cat]) ? $counts[$cat] + 1 : 1;
			$unreadCounts[$cat] = isset($unreadCounts[$cat]) ? $unreadCounts[$cat] + 1 : 1;
		}
		/* Dòng "Đã xử lý" nằm ngoài 500 dòng mới nhất — cộng thêm (tránh đếm trùng) */
		$rowIds = array();
		foreach ($rows as $row) {
			$rowIds[(string) $row['id']] = true;
		}
		foreach ($doneRows as $row) {
			$rid = (string) $row['id'];
			if (!isset($rowIds[$rid])) {
				$counts[self::CAT_DA_XU_LY] = $counts[self::CAT_DA_XU_LY] + 1;
				if ((int) $row['is_read'] === 0) {
					$unreadCounts[self::CAT_DA_XU_LY] = $unreadCounts[self::CAT_DA_XU_LY] + 1;
				}
			}
		}

		/* Lọc theo nhóm */
		if ($filter !== 'all') {
			$filtered = array();
			foreach ($rows as $row) {
				if ($row['category'] === $filter) {
					$filtered[] = $row;
				}
			}
			foreach ($cskh as $row) {
				if ($row['category'] === $filter) {
					$filtered[] = $row;
				}
			}
			/* Dòng "Đã xử lý" cũ chưa nằm trong $rows — chỉ khi lọc nhóm đó */
			if ($filter === self::CAT_DA_XU_LY) {
				foreach ($doneRows as $row) {
					$rid = (string) $row['id'];
					if (!isset($rowIds[$rid])) {
						$filtered[] = $row;
					}
				}
			}
			$rows = $filtered;
		}

		/* Sắp xếp: chưa đọc trước → ưu tiên → thời gian */
		usort($rows, function ($a, $b) {
			$ra = (int) (isset($a['is_read']) ? $a['is_read'] : 0);
			$rb = (int) (isset($b['is_read']) ? $b['is_read'] : 0);
			if ($ra !== $rb) {
				return $ra - $rb;
			}
			$pa = self::notifSortPriority(isset($a['notif_type']) ? $a['notif_type'] : 'other');
			$pb = self::notifSortPriority(isset($b['notif_type']) ? $b['notif_type'] : 'other');
			if ($pa !== $pb) {
				return $pb - $pa;
			}
			$ca = isset($a['created_at']) ? strtotime($a['created_at']) : 0;
			$cb = isset($b['created_at']) ? strtotime($b['created_at']) : 0;
			return $cb - $ca;
		});

		return array(
			'list' => array_slice($rows, 0, $limit),
			'counts' => $counts,
			'unread' => $unreadCounts,
			'total' => count($rows),
		);
	}

	/**
	 * Link từ chuông → luôn mở List + focus record (không vào Detail).
	 * Giữ tên detailUrlForModule để tương thích API cũ.
	 *
	 * @param string $module
	 * @param int $recordId
	 * @param string $existing
	 * @param string $notifType
	 * @return string
	 */
	public static function detailUrlForModule($module, $recordId, $existing = '', $notifType = '') {
		$module = preg_replace('/[^A-Za-z0-9_]/', '', (string) $module);
		$recordId = (int) $recordId;
		$url = trim((string) $existing);
		$notifType = strtolower(trim((string) $notifType));

		// CSKH thật → luôn Lead list + mk_focus (tránh nhầm Quotes/Invoice)
		if ($notifType === 'cskh') {
			if ($recordId > 0) {
				return 'index.php?module=Leads&view=List&app=SALES&mk_focus=' . $recordId;
			}
			if ($url !== '' && preg_match('/module=Leads/i', $url) && preg_match('/view=List/i', $url)) {
				return $url;
			}
			return 'index.php?module=Leads&view=List&app=SALES';
		}

		// List URL đúng module — giữ nếu đã là List
		if ($url !== '' && preg_match('/(?:^|[?&])view=List(?:&|$)/', $url)) {
			return $url;
		}
		// Kho: WhList / WhDetail (không dùng Warehouse List cũ — trang trống)
		if ($url !== '' && preg_match('/module=Warehouse/i', $url)
			&& preg_match('/view=(WhList|WhDetail)/i', $url)) {
			return $url;
		}

		// Ưu tiên helper Trung tâm cảnh báo (List + mk_focus / mk_open_record)
		try {
			if (!class_exists('Vtiger_NoticeCenterService', false)) {
				require_once 'modules/Vtiger/models/NoticeCenterService.php';
			}
			if (class_exists('Vtiger_NoticeCenterService')) {
				return Vtiger_NoticeCenterService::recordListUrl($module, $recordId);
			}
		} catch (Exception $e) {
			// fall through
		} catch (Error $e) {
			// fall through
		}

		// Fallback cục bộ (không phụ thuộc NoticeCenter)
		if ($notifType === 'payment' && $module === 'SalesOrder' && $recordId > 0) {
			return 'index.php?module=SalesOrder&view=List&app=SALES&mk_open_record=' . $recordId;
		}
		if ($module === 'Warehouse') {
			return 'index.php?module=Warehouse&view=WhList&app=INVENTORY';
		}
		if ($module === 'Leads' && $recordId > 0) {
			return 'index.php?module=Leads&view=List&app=SALES&mk_focus=' . $recordId;
		}
		if ($module === 'Quotes' && $recordId > 0) {
			return 'index.php?module=Quotes&view=List&app=SALES&mk_focus=' . $recordId;
		}
		if ($recordId > 0 && $module !== '') {
			$needsSalesApp = array(
				'ServiceContracts' => true,
				'Contacts' => true,
				'Accounts' => true,
				'Quotes' => true,
				'SalesOrder' => true,
				'Invoice' => true,
				'Potentials' => true,
			);
			$url = 'index.php?module=' . $module . '&view=List&mk_open_record=' . $recordId;
			if (isset($needsSalesApp[$module])) {
				$url .= '&app=SALES';
			}
			return $url;
		}
		return $url;
	}

	/**
	 * Merged list: DB notifications + capped CSKH (CSKH must not crowd out new alerts).
	 *
	 * @param int $userId
	 * @param string $type all|read|unread
	 * @param int $limit
	 * @param string $filter all|cskh|new|payment  (new = non-CSKH, payment = nhắc thu tiền)
	 * @return array
	 */
	public static function getMergedList($userId, $type = 'all', $limit = 30, $filter = 'all') {
		$userId = (int)$userId;
		$limit = max(5, min(80, (int)$limit));
		$type = in_array($type, array('all', 'read', 'unread'), true) ? $type : 'unread';
		$filter = in_array($filter, array('all', 'cskh', 'new', 'payment'), true) ? $filter : 'all';

		$adb = self::db();
		$params = array($userId);
		$where = 'userid = ?';
		if ($type === 'read') {
			$where .= ' AND is_read = 1';
		} elseif ($type === 'unread') {
			$where .= ' AND is_read = 0';
		}

		$sql = "SELECT id, module, recordid, message, created_at, is_read
				FROM vtiger_notifications
				WHERE $where
				ORDER BY created_at DESC
				LIMIT " . (int)$limit;
		$result = $adb->pquery($sql, $params);
		$dbList = array();
		if ($result) {
			while ($row = $adb->fetchByAssoc($result)) {
				$dbList[] = self::normalizeDbRow($row);
			}
		}

		$cskh = array();
		if (($type === 'all' || $type === 'unread') && $filter !== 'new') {
			$cskh = self::fetchCskhAlerts($userId);
		}

		if ($filter === 'cskh') {
			return array_slice($cskh, 0, $limit);
		}
		if ($filter === 'payment') {
			$paymentOnly = array();
			foreach ($dbList as $row) {
				if (isset($row['notif_type']) && $row['notif_type'] === 'payment') {
					$paymentOnly[] = $row;
				}
			}
			usort($paymentOnly, function ($a, $b) {
				$ra = (int)(isset($a['is_read']) ? $a['is_read'] : 0);
				$rb = (int)(isset($b['is_read']) ? $b['is_read'] : 0);
				if ($ra !== $rb) {
					return $ra - $rb;
				}
				$ca = isset($a['created_at']) ? strtotime($a['created_at']) : 0;
				$cb = isset($b['created_at']) ? strtotime($b['created_at']) : 0;
				return $cb - $ca;
			});
			return array_slice($paymentOnly, 0, $limit);
		}
		if ($filter === 'new') {
			$newOnly = array();
			foreach ($dbList as $row) {
				if (isset($row['notif_type']) && $row['notif_type'] === 'payment') {
					continue;
				}
				$newOnly[] = $row;
			}
			return array_slice($newOnly, 0, $limit);
		}

		// Cap CSKH so assign/mention/new rows always have room in the panel.
		$cskhCap = (int) max(5, min(10, floor($limit * 0.3)));
		$dbCap = (int) max(8, $limit - min($cskhCap, count($cskh)));
		$dbTake = array_slice($dbList, 0, $dbCap);
		$cskhTake = array_slice($cskh, 0, min($cskhCap, max(0, $limit - count($dbTake))));

		$list = array_merge($dbTake, $cskhTake);

		// Unread first, then priority (assign/mention > reminder > other > cskh), then time.
		usort($list, function ($a, $b) {
			$ra = (int)(isset($a['is_read']) ? $a['is_read'] : 0);
			$rb = (int)(isset($b['is_read']) ? $b['is_read'] : 0);
			if ($ra !== $rb) {
				return $ra - $rb;
			}
			$pa = self::notifSortPriority(isset($a['notif_type']) ? $a['notif_type'] : 'other');
			$pb = self::notifSortPriority(isset($b['notif_type']) ? $b['notif_type'] : 'other');
			if ($pa !== $pb) {
				return $pb - $pa;
			}
			$ca = isset($a['created_at']) ? strtotime($a['created_at']) : 0;
			$cb = isset($b['created_at']) ? strtotime($b['created_at']) : 0;
			return $cb - $ca;
		});

		return array_slice($list, 0, $limit);
	}

	/**
	 * Higher = show earlier among same read-state.
	 */
	protected static function notifSortPriority($type) {
		$type = strtolower((string) $type);
		$map = array(
			'r1' => 45,
			'assign' => 40,
			'mention' => 35,
			'payment' => 30,
			'reminder' => 20,
			'other' => 15,
			'cskh' => 5,
		);
		return isset($map[$type]) ? $map[$type] : 10;
	}

	/**
	 * Unread = DB unread + open CSKH alerts.
	 */
	public static function countUnread($userId) {
		$userId = (int)$userId;
		$adb = self::db();
		$count = 0;
		$res = $adb->pquery(
			'SELECT COUNT(*) AS c FROM vtiger_notifications WHERE userid = ? AND is_read = 0',
			array($userId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			$count = (int)$adb->query_result($res, 0, 'c');
		}
		$count += count(self::fetchCskhAlerts($userId));
		return $count;
	}

	/**
	 * Mark one notification read (DB id or CSKH virtual).
	 */
	public static function markRead($userId, $notificationId) {
		$userId = (int)$userId;
		$id = (string)$notificationId;
		if (strpos($id, self::CSKH_ID_PREFIX) === 0) {
			return self::dismissCskh($userId, $id);
		}
		if (!ctype_digit($id) && !is_numeric($id)) {
			return false;
		}
		self::db()->pquery(
			'UPDATE vtiger_notifications SET is_read = 1, read_at = NOW()
			 WHERE id = ? AND userid = ? AND is_read = 0',
			array((int)$id, $userId)
		);
		return true;
	}

	public static function markAllRead($userId) {
		$userId = (int)$userId;
		self::db()->pquery(
			'UPDATE vtiger_notifications SET is_read = 1, read_at = NOW()
			 WHERE userid = ? AND is_read = 0',
			array($userId)
		);
		self::dismissAllCskh($userId);
		return true;
	}

	/**
	 * @param int $userId
	 * @param array $ids mixed numeric + cskh virtual
	 */
	public static function deleteIds($userId, array $ids) {
		$userId = (int)$userId;
		$numeric = array();
		foreach ($ids as $id) {
			$id = (string)$id;
			if (strpos($id, self::CSKH_ID_PREFIX) === 0) {
				self::dismissCskh($userId, $id);
			} elseif (is_numeric($id)) {
				$numeric[] = (int)$id;
			}
		}
		if (!empty($numeric)) {
			$placeholders = implode(',', array_fill(0, count($numeric), '?'));
			$params = $numeric;
			$params[] = $userId;
			self::db()->pquery(
				"DELETE FROM vtiger_notifications WHERE id IN ($placeholders) AND userid = ?",
				$params
			);
		}
		return true;
	}

	public static function deleteAll($userId) {
		$userId = (int)$userId;
		self::db()->pquery('DELETE FROM vtiger_notifications WHERE userid = ?', array($userId));
		self::dismissAllCskh($userId);
		return true;
	}
}
