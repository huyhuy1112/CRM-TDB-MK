<?php
/*+***********************************************************************************
 * Quản lý vòng đời khách hàng — LIFECYCLE STAGE.
 *
 * Mục tiêu: 1 nơi duy nhất để Leader/CEO theo dõi và Sale CSKH —
 *   khách là ai · đang ở giai đoạn vòng đời nào · đang làm mô hình kinh doanh gì
 *   · chăm sóc ra sao · hẹn khi nào · cần nhắc gì.
 *
 * Nguồn giai đoạn (ưu tiên từ cao xuống):
 *   1. Ghi đè tay của sale   : bace_contact_profile.lifecycle_stage_manual
 *   2. Theo rule quản lý tag : admin map tag → giai đoạn (mk_lifecycle_stage_map)
 *                              Tag lấy từ catalog tag của Quản lý rule — KHÔNG hardcode.
 *   3. Tự tính từ lịch sử mua nguyên liệu (auto) — để không bỏ sót khách nào.
 *
 * Bảng:
 *   mk_lifecycle_stage_catalog — bộ giai đoạn (admin thêm/xoá/thứ tự)
 *   mk_lifecycle_stage_map     — map tag → giai đoạn (khai trong Quản lý rule)
 *   bace_contact_profile.lifecycle_stage / lifecycle_stage_manual
 *
 * Ngưỡng (số ngày) do admin chỉnh trong bảng vtiger_mk_notice_settings:
 *   th_lc_<stage_code>   — số ngày mặc định theo giai đoạn
 *   th_lc_mo_<model_code> — ghi đè theo mô hình kinh doanh
 *
 * @date 2026-11-24
 *************************************************************************************/

require_once 'modules/Vtiger/models/NoticeCenterService.php';

class Vtiger_LifecycleStageService {

	const TABLE_CATALOG = 'mk_lifecycle_stage_catalog';
	const TABLE_MAP     = 'mk_lifecycle_stage_map';

	/** Nguồn giai đoạn: lấy theo tag trong Quản lý rule. */
	const SOURCE_RULE = 'rule';
	/** Nguồn giai đoạn: hệ thống tự tính từ lịch sử mua nguyên liệu. */
	const SOURCE_AUTO = 'auto';

	/** @var array|null cache catalog */
	protected static $catalogCache = null;
	/** @var array|null cache map */
	protected static $mapCache = null;

	/* ------------------------------------------------------------------
	 * SCHEMA
	 * ------------------------------------------------------------------ */

	/**
	 * Tạo bảng + seed bộ giai đoạn mặc định (idempotent).
	 */
	public static function ensureSchema() {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		$db = PearDatabase::getInstance();
		try {
			$db->pquery(
				'CREATE TABLE IF NOT EXISTS ' . self::TABLE_CATALOG . ' (
					code VARCHAR(64) NOT NULL,
					label VARCHAR(191) NOT NULL,
					sort_order INT NOT NULL DEFAULT 0,
					source VARCHAR(16) NOT NULL DEFAULT \'auto\',
					is_active TINYINT(1) NOT NULL DEFAULT 1,
					created_at DATETIME NULL,
					updated_at DATETIME NULL,
					PRIMARY KEY (code),
					KEY idx_lc_active_sort (is_active, sort_order)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				array()
			);
		} catch (Exception $e) {
			// ignore
		}
		try {
			$db->pquery(
				'CREATE TABLE IF NOT EXISTS ' . self::TABLE_MAP . ' (
					module_name VARCHAR(64) NOT NULL DEFAULT \'Contacts\',
					tag_id VARCHAR(128) NOT NULL,
					stage_code VARCHAR(64) NOT NULL,
					updated_at DATETIME NULL,
					updated_by INT UNSIGNED NULL,
					PRIMARY KEY (module_name, tag_id),
					KEY idx_lc_map_stage (stage_code)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				array()
			);
		} catch (Exception $e) {
			// ignore
		}
		self::ensureContactColumns($db);
		self::seedCatalog($db);
		self::$catalogCache = null;
		self::$mapCache = null;
	}

	/**
	 * Thêm cột lifecycle_stage + lifecycle_stage_manual vào bace_contact_profile.
	 */
	protected static function ensureContactColumns($db) {
		$cols = array(
			'lifecycle_stage' => "VARCHAR(64) DEFAULT NULL COMMENT 'mã giai đoạn vòng đời'",
			'lifecycle_stage_manual' => "VARCHAR(64) DEFAULT NULL COMMENT 'ghi đè tay của sale'",
		);
		foreach ($cols as $name => $ddl) {
			try {
				$res = $db->pquery("SHOW COLUMNS FROM bace_contact_profile LIKE ?", array($name));
				if ($res && $db->num_rows($res) > 0) {
					continue;
				}
				$db->pquery('ALTER TABLE bace_contact_profile ADD COLUMN `' . $name . '` ' . $ddl, array());
			} catch (Exception $e) {
				// ignore
			} catch (Error $e) {
				// ignore
			}
		}
	}

	/**
	 * Bộ giai đoạn mặc định (admin đổi được trong màn Quản lý vòng đời khách).
	 *
	 * - auto: hệ thống tự tính từ lịch sử mua nguyên liệu
	 * - rule: lấy theo tag do admin map trong Quản lý rule
	 */
	public static function defaultStages() {
		return array(
			array('code' => 'lead', 'label' => 'Tiềm năng', 'source' => self::SOURCE_AUTO, 'sort_order' => 1),
			array('code' => 'first_buy', 'label' => 'Mua lần đầu', 'source' => self::SOURCE_AUTO, 'sort_order' => 2),
			array('code' => 'repeat', 'label' => 'Tái mua', 'source' => self::SOURCE_AUTO, 'sort_order' => 3),
			array('code' => 'stable', 'label' => 'Mua ổn định', 'source' => self::SOURCE_AUTO, 'sort_order' => 4),
			array('code' => 'dormant', 'label' => 'Ngủ dong', 'source' => self::SOURCE_AUTO, 'sort_order' => 5),
			array('code' => 'at_risk', 'label' => 'Cần kích hoạt', 'source' => self::SOURCE_AUTO, 'sort_order' => 6),
		);
	}

	/**
	 * Seed bộ giai đoạn mặc định (chỉ khi bảng còn trống).
	 */
	protected static function seedCatalog($db) {
		try {
			$res = $db->pquery('SELECT COUNT(*) AS c FROM `' . self::TABLE_CATALOG . '`', array());
			$n = ($res && $db->num_rows($res) > 0) ? (int) $db->query_result($res, 0, 'c') : 0;
			if ($n > 0) {
				return;
			}
			$now = date('Y-m-d H:i:s');
			foreach (self::defaultStages() as $stage) {
				$db->pquery(
					'INSERT INTO `' . self::TABLE_CATALOG . '` (code, label, sort_order, source, is_active, created_at, updated_at)
					 VALUES (?,?,?,?,1,?,?)
					 ON DUPLICATE KEY UPDATE label = VALUES(label)',
					array(
						$stage['code'],
						$stage['label'],
						$stage['sort_order'],
						$stage['source'],
						$now,
						$now,
					)
				);
			}
		} catch (Exception $e) {
			// ignore
		}
	}

	/* ------------------------------------------------------------------
	 * CATALOG
	 * ------------------------------------------------------------------ */

	/**
	 * Danh sách giai đoạn (đang bật).
	 *
	 * @param bool $includeInactive
	 * @return array list{code,label,sort_order,source,is_active}
	 */
	public static function stages($includeInactive = false) {
		self::ensureSchema();
		$db = PearDatabase::getInstance();
		$sql = 'SELECT code, label, sort_order, source, is_active FROM `' . self::TABLE_CATALOG . '`';
		if (!$includeInactive) {
			$sql .= ' WHERE is_active = 1';
		}
		$sql .= ' ORDER BY sort_order ASC, label ASC';
		$out = array();
		try {
			$res = $db->pquery($sql, array());
			while ($row = $db->fetchByAssoc($res)) {
				$out[] = array(
					'code' => (string) $row['code'],
					'label' => (string) $row['label'],
					'sort_order' => (int) $row['sort_order'],
					'source' => (string) $row['source'],
					'is_active' => (int) $row['is_active'] ? 1 : 0,
				);
			}
		} catch (Exception $e) {
			// ignore
		}
		return $out;
	}

	/**
	 * @param string $code
	 * @return array|null
	 */
	public static function stage($code) {
		$code = trim((string) $code);
		if ($code === '') {
			return null;
		}
		foreach (self::stages(true) as $stage) {
			if (strcasecmp($stage['code'], $code) === 0) {
				return $stage;
			}
		}
		return null;
	}

	/**
	 * @param string $code
	 * @return string nhãn (rỗng nếu không có)
	 */
	public static function stageLabel($code) {
		$stage = self::stage($code);
		return $stage ? $stage['label'] : '';
	}

	/**
	 * Thêm / cập nhật giai đoạn.
	 *
	 * @param array $payload {code?, label, sort_order?, source?, is_active?}
	 * @return array{success:bool,error?:string,stages?:array}
	 */
	public static function saveStage(array $payload) {
		self::ensureSchema();
		$label = trim((string) (isset($payload['label']) ? $payload['label'] : ''));
		if ($label === '') {
			return array('success' => false, 'error' => 'Thiếu tên giai đoạn.');
		}
		$code = trim((string) (isset($payload['code']) ? $payload['code'] : ''));
		if ($code === '') {
			$code = self::codeFromLabel($label);
		}
		if ($code === '') {
			return array('success' => false, 'error' => 'Không tạo được mã giai đoạn.');
		}
		$source = (string) (isset($payload['source']) ? $payload['source'] : self::SOURCE_AUTO);
		if (!in_array($source, array(self::SOURCE_RULE, self::SOURCE_AUTO), true)) {
			$source = self::SOURCE_AUTO;
		}
		$db = PearDatabase::getInstance();
		$now = date('Y-m-d H:i:s');
		$existing = self::stage($code);
		if ($existing) {
			$sort = isset($payload['sort_order']) ? (int) $payload['sort_order'] : (int) $existing['sort_order'];
			$active = isset($payload['is_active']) ? (int) ($payload['is_active'] ? 1 : 0) : (int) $existing['is_active'];
			$db->pquery(
				'UPDATE `' . self::TABLE_CATALOG . '` SET label = ?, sort_order = ?, source = ?, is_active = ?, updated_at = ?
				 WHERE code = ?',
				array($label, $sort, $source, $active, $now, $code)
			);
		} else {
			$max = $db->pquery('SELECT COALESCE(MAX(sort_order),0) AS m FROM `' . self::TABLE_CATALOG . '`', array());
			$sort = isset($payload['sort_order']) ? (int) $payload['sort_order']
				: (($max && $db->num_rows($max) > 0) ? ((int) $db->query_result($max, 0, 'm') + 1) : 0);
			$active = isset($payload['is_active']) ? (int) ($payload['is_active'] ? 1 : 0) : 1;
			$db->pquery(
				'INSERT INTO `' . self::TABLE_CATALOG . '` (code, label, sort_order, source, is_active, created_at, updated_at)
				 VALUES (?,?,?,?,?,?,?)
				 ON DUPLICATE KEY UPDATE label = VALUES(label), sort_order = VALUES(sort_order),
				 source = VALUES(source), is_active = VALUES(is_active), updated_at = VALUES(updated_at)',
				array($code, $label, $sort, $source, $active, $now, $now)
			);
		}
		self::$catalogCache = null;
		return array('success' => true, 'stages' => self::stages(true));
	}

	/**
	 * Xoá (ngừng dùng) giai đoạn.
	 *
	 * @param string $code
	 */
	public static function deleteStage($code) {
		self::ensureSchema();
		$code = trim((string) $code);
		if ($code === '') {
			return array('success' => false, 'error' => 'Thiếu mã giai đoạn.');
		}
		$db = PearDatabase::getInstance();
		$db->pquery('UPDATE `' . self::TABLE_CATALOG . '` SET is_active = 0, updated_at = ? WHERE code = ?', array(date('Y-m-d H:i:s'), $code));
		$db->pquery('DELETE FROM `' . self::TABLE_MAP . '` WHERE stage_code = ?', array($code));
		self::$catalogCache = null;
		self::$mapCache = null;
		return array('success' => true, 'stages' => self::stages(true));
	}

	/**
	 * Mã giai đoạn chuẩn hoá từ nhãn (bỏ dấu tiếng Việt, chỉ giữ a-z0-9_).
	 */
	public static function codeFromLabel($label) {
		$label = trim((string) $label);
		if ($label === '') {
			return '';
		}
		/* Bỏ dấu */
		if (function_exists('remove_accents')) {
			$label = remove_accents($label);
		} else {
			$patterns = array(
				'/[áàảãạăắằẳẵặâấầẩẫậ]/u' => 'a',
				'/[éèẻẽẹêếềểễệ]/u' => 'e',
				'/[íìỉĩị]/u' => 'i',
				'/[óòỏõọôốồổỗộơớờởỡợ]/u' => 'o',
				'/[úùủũụưứừửữự]/u' => 'u',
				'/[ýỳỷỹỵ]/u' => 'y',
				'/[đ]/u' => 'd',
			);
			$label = preg_replace(array_keys($patterns), array_values($patterns), $label);
		}
		$code = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
		$code = preg_replace('/[^a-z0-9]+/', '_', $code);
		$code = trim($code, '_');
		if ($code === '') {
			$code = 'lc_' . substr(md5($label), 0, 8);
		}
		return substr($code, 0, 60);
	}

	/* ------------------------------------------------------------------
	 * MAP TAG → GIAI ĐOẠN (khai trong Quản lý rule)
	 * ------------------------------------------------------------------ */

	/**
	 * Danh sách mapping.
	 *
	 * @param string $module
	 * @return array list{module_name,tag_id,stage_code}
	 */
	public static function mapRows($module = 'Contacts') {
		self::ensureSchema();
		if (self::$mapCache !== null) {
			return self::$mapCache;
		}
		$db = PearDatabase::getInstance();
		$out = array();
		try {
			$res = $db->pquery(
				'SELECT module_name, tag_id, stage_code FROM `' . self::TABLE_MAP . '` WHERE module_name = ? ORDER BY tag_id ASC',
				array((string) $module)
			);
			while ($row = $db->fetchByAssoc($res)) {
				$out[] = array(
					'module_name' => (string) $row['module_name'],
					'tag_id' => (string) $row['tag_id'],
					'stage_code' => (string) $row['stage_code'],
				);
			}
		} catch (Exception $e) {
			// ignore
		}
		self::$mapCache = $out;
		return $out;
	}

	/**
	 * Lưu mapping 1 dòng (tag → giai đoạn). Stage rỗng → xoá mapping.
	 */
	public static function saveMap($tagId, $stageCode, $module = 'Contacts') {
		self::ensureSchema();
		$tagId = trim((string) $tagId);
		$stageCode = trim((string) $stageCode);
		if ($tagId === '') {
			return array('success' => false, 'error' => 'Thiếu tag.');
		}
		$db = PearDatabase::getInstance();
		if ($stageCode === '') {
			$db->pquery('DELETE FROM `' . self::TABLE_MAP . '` WHERE module_name = ? AND tag_id = ?', array((string) $module, $tagId));
			self::$mapCache = null;
			return array('success' => true, 'rows' => self::mapRows($module));
		}
		$stage = self::stage($stageCode);
		if (!$stage) {
			return array('success' => false, 'error' => 'Giai đoạn không tồn tại: ' . $stageCode);
		}
		$userId = 0;
		try {
			$user = Users_Record_Model::getCurrentUserModel();
			if ($user) {
				$userId = (int) $user->getId();
			}
		} catch (Exception $e) {
			// ignore
		}
		$db->pquery(
			'INSERT INTO `' . self::TABLE_MAP . '` (module_name, tag_id, stage_code, updated_at, updated_by)
			 VALUES (?,?,?,?,?)
			 ON DUPLICATE KEY UPDATE stage_code = VALUES(stage_code), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)',
			array((string) $module, $tagId, $stageCode, date('Y-m-d H:i:s'), $userId > 0 ? $userId : null)
		);
		self::$mapCache = null;
		return array('success' => true, 'rows' => self::mapRows($module));
	}

	/**
	 * Xoá mapping.
	 */
	public static function deleteMap($tagId, $module = 'Contacts') {
		return self::saveMap($tagId, '', $module);
	}

	/**
	 * Map tag → stage code (module Contacts).
	 *
	 * @return array<string,string>
	 */
	public static function tagStageMap($module = 'Contacts') {
		$out = array();
		foreach (self::mapRows($module) as $row) {
			$out[$row['tag_id']] = $row['stage_code'];
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * NGƯỠNG (settings)
	 * ------------------------------------------------------------------ */

	/**
	 * Ngưỡng cảnh báo theo giai đoạn + mô hình.
	 *
	 * @return array
	 */
	public static function thresholdCatalog() {
		$out = array();
		foreach (self::stages() as $stage) {
			$key = 'th_lc_' . $stage['code'];
			$hint = 'Khách ở giai đoạn này mà lâu không mua nguyên liệu quá số ngày này sẽ được cảnh báo.';
			if ($stage['code'] === 'lead') {
				$hint = 'Khách CHƯA MUA nguyên liệu nào quá số ngày này (đo từ ngày tạo khách) sẽ được cảnh báo. 0 = tắt.';
			}
			$out[$key] = array(
				'label' => 'Giai đoạn "' . $stage['label'] . '" — cảnh báo khi không mua ≥ (ngày)',
				'hint' => $hint,
				'def' => self::defaultThresholdFor($stage['code']),
				'type' => 'num',
				'kind' => 'stage',
				'code' => $stage['code'],
			);
		}
		/* Cờ: chỉ cảnh báo "chưa mua" cho khách ĐÃ có mô hình kinh doanh. */
		$out['th_lc_lead_chi_mo_hinh'] = array(
			'label' => 'Cảnh báo "chưa mua nguyên liệu" — chỉ khách đã có mô hình kinh doanh',
			'hint' => '1 = chỉ cảnh báo khách đã được gán mô hình kinh doanh (tránh bão cảnh báo). 0 = cảnh báo tất cả.',
			'def' => 1,
			'type' => 'num',
			'kind' => 'flag',
			'code' => 'lead_chi_mo_hinh',
		);
		return $out;
	}

	/**
	 * Ngưỡng mặc định theo giai đoạn (ngày).
	 *
	 * - lead: số ngày tính từ ngày TẠO khách mà vẫn chưa mua nguyên liệu nào
	 *         (0 = tắt cảnh báo "chưa mua").
	 * - Giai đoạn còn lại: số ngày tính từ lần mua nguyên liệu gần nhất.
	 */
	public static function defaultThresholdFor($stageCode) {
		$map = array(
			'lead' => 30,
			'first_buy' => 30,
			'repeat' => 45,
			'stable' => 60,
			'dormant' => 90,
			'at_risk' => 120,
		);
		return isset($map[$stageCode]) ? $map[$stageCode] : 45;
	}

	/**
	 * Ngưỡng ghi đè theo mô hình kinh doanh.
	 *
	 * @return array key => meta
	 */
	public static function modelThresholdCatalog() {
		$out = array();
		$models = self::businessModels();
		foreach ($models as $code => $label) {
			$key = 'th_lc_mo_' . $code;
			$out[$key] = array(
				'label' => 'Mô hình "' . $label . '" — ghi đè số ngày (0 = dùng mặc định)',
				'hint' => 'Ghi đè ngưỡng theo giai đoạn cho riêng mô hình kinh doanh này. 0 = dùng ngưỡng mặc định.',
				'def' => '0',
				'type' => 'num',
				'kind' => 'model',
				'code' => $code,
			);
		}
		return $out;
	}

	/**
	 * Toàn bộ ngưỡng liên quan vòng đời (giai đoạn + mô hình).
	 *
	 * @return array<string,float>
	 */
	public static function thresholds() {
		$catalog = array_merge(self::thresholdCatalog(), self::modelThresholdCatalog());
		$out = array();
		foreach ($catalog as $key => $meta) {
			$out[$key] = Vtiger_NoticeCenterService::numSetting($key, (float) $meta['def']);
		}
		return $out;
	}

	/**
	 * Lưu ngưỡng vòng đời.
	 *
	 * @param array $payload
	 * @return array{success:bool,error?:string,thresholds?:array}
	 */
	public static function saveThresholds(array $payload) {
		self::ensureSchema();
		$catalog = array_merge(self::thresholdCatalog(), self::modelThresholdCatalog());
		$db = PearDatabase::getInstance();
		$userId = 0;
		try {
			$user = Users_Record_Model::getCurrentUserModel();
			if ($user) {
				$userId = (int) $user->getId();
			}
		} catch (Exception $e) {
			// ignore
		}
		$saved = array();
		foreach ($payload as $key => $value) {
			$key = trim((string) $key);
			if (!isset($catalog[$key])) {
				continue;
			}
			$value = trim((string) $value);
			if ($value === '') {
				continue;
			}
			if (!is_numeric(str_replace(',', '.', $value))) {
				return array('success' => false, 'error' => 'Ngưỡng "' . $catalog[$key]['label'] . '" phải là số.');
			}
			$value = rtrim(rtrim(number_format((float) str_replace(',', '.', $value), 4, '.', ''), '0'), '.');
			$db->pquery(
				'INSERT INTO vtiger_mk_notice_settings (setting_key, setting_value, updatedtime, updatedby)
				 VALUES (?,?,?,?)
				 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updatedtime = VALUES(updatedtime), updatedby = VALUES(updatedby)',
				array($key, $value, date('Y-m-d H:i:s'), $userId > 0 ? $userId : null)
			);
			$saved[$key] = $value;
		}
		return array('success' => true, 'thresholds' => self::thresholds());
	}

	/**
	 * Số ngày cảnh báo áp dụng cho 1 khách.
	 *
	 * Ưu tiên: ghi đè theo mô hình → ngưỡng theo giai đoạn → mặc định.
	 *
	 * @param string $stageCode
	 * @param string $businessModel
	 * @return int số ngày (0 = không cảnh báo)
	 */
	public static function thresholdDays($stageCode, $businessModel = '') {
		$stageCode = trim((string) $stageCode);
		$modelKey = self::modelCode($businessModel);
		if ($modelKey !== '') {
			$override = Vtiger_NoticeCenterService::numSetting('th_lc_mo_' . $modelKey, 0);
			if ($override > 0) {
				return (int) $override;
			}
		}
		if ($stageCode === '') {
			return 0;
		}
		$days = Vtiger_NoticeCenterService::numSetting('th_lc_' . $stageCode, (float) self::defaultThresholdFor($stageCode));
		return (int) $days;
	}

	/**
	 * Số ngày khách chưa mua nguyên liệu nào (dùng cho giai đoạn 'lead').
	 *
	 * Với khách chưa từng mua: tính từ ngày TẠO khách (vòng đời bắt đầu từ đó).
	 * Với khách đã mua: dùng số ngày từ lần mua gần nhất.
	 *
	 * @param int $orders       số đơn nguyên liệu đã xuất kho
	 * @param int|null $daysSince số ngày từ lần mua gần nhất (null = chưa từng mua)
	 * @param string $createdAt  ngày tạo khách (Y-m-d H:i:s)
	 * @return int số ngày (0 = mới tạo, chưa đủ điều kiện cảnh báo)
	 */
	public static function idleDays($orders, $daysSince = null, $createdAt = '') {
		$orders = (int) $orders;
		if ($orders > 0) {
			return ($daysSince === null) ? 0 : (int) $daysSince;
		}
		/* Chưa từng mua → tính từ ngày tạo khách. */
		$createdAt = trim((string) $createdAt);
		if ($createdAt === '' || $createdAt === '0000-00-00 00:00:00') {
			return 0;
		}
		$ts = strtotime($createdAt);
		if (!$ts) {
			return 0;
		}
		$today = strtotime(date('Y-m-d 00:00:00'));
		$days = (int) floor(($today - $ts) / 86400);
		return $days > 0 ? $days : 0;
	}

	/* ------------------------------------------------------------------
	 * MÔ HÌNH KINH DOANH
	 * ------------------------------------------------------------------ */

	/**
	 * Catalog mô hình kinh doanh (code => label).
	 *
	 * @return array
	 */
	public static function businessModels() {
		$out = array();
		try {
			require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
			foreach (Vtiger_BusinessModel_Helper::listItems() as $item) {
				$out[$item['code']] = $item['label'];
			}
		} catch (Exception $e) {
			// ignore
		}
		return $out;
	}

	/**
	 * Mã mô hình từ nhãn.
	 */
	public static function modelCode($label) {
		$label = trim((string) $label);
		if ($label === '') {
			return '';
		}
		try {
			require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
			return Vtiger_BusinessModel_Helper::codeFromLabel($label);
		} catch (Exception $e) {
			return self::codeFromLabel($label);
		}
	}

	/* ------------------------------------------------------------------
	 * TÍNH GIAI ĐOẠN
	 * ------------------------------------------------------------------ */

	/**
	 * Giai đoạn theo lịch sử mua nguyên liệu (auto).
	 *
	 * @param int $orders       số đơn nguyên liệu đã xuất kho
	 * @param int $daysSince     số ngày kể từ lần mua gần nhất (null = chưa từng mua)
	 * @param string $stageCode  giai đoạn hiện tại (để áp ngưỡng)
	 * @param string $model      mô hình kinh doanh
	 * @return string mã giai đoạn
	 */
	public static function autoStage($orders, $daysSince = null, $stageCode = '', $model = '') {
		$orders = (int) $orders;
		if ($orders <= 0) {
			return 'lead';
		}
		$days = ($daysSince === null) ? null : (int) $daysSince;
		$threshold = self::thresholdDays($stageCode, $model);
		if ($threshold <= 0) {
			$threshold = self::defaultThresholdFor('dormant');
		}
		if ($days !== null && $days >= $threshold) {
			// Từng mua nhưng lâu không mua → cần kích hoạt / ngủ dong
			return 'at_risk';
		}
		if ($orders >= 3) {
			return 'stable';
		}
		if ($orders >= 2) {
			return 'repeat';
		}
		return 'first_buy';
	}

	/**
	 * Giai đoạn cuối cùng của 1 khách.
	 *
	 * @param array $row {
	 *   contactid, orders, days_since, tags (array), business_model,
	 *   stage_manual, stage_current
	 * }
	 * @return array{code,label,source,auto_code,rule_code,manual}
	 */
	public static function resolveStage(array $row) {
		$manual = trim((string) (isset($row['stage_manual']) ? $row['stage_manual'] : ''));
		$ruleCode = '';
		$map = self::tagStageMap('Contacts');
		if (!empty($map) && !empty($row['tags']) && is_array($row['tags'])) {
			$ruleStage = '';
			foreach ($row['tags'] as $tag) {
				$tag = trim((string) $tag);
				if ($tag === '') {
					continue;
				}
				$key = self::tagKey($tag);
				if (isset($map[$key]) && $map[$key] !== '') {
					$ruleStage = $map[$key];
					break;
				}
				if (isset($map[$tag]) && $map[$tag] !== '') {
					$ruleStage = $map[$tag];
					break;
				}
			}
			if ($ruleStage !== '') {
				$ruleCode = $ruleStage;
			}
		}
		$model = (string) (isset($row['business_model']) ? $row['business_model'] : '');
		$autoCode = self::autoStage(
			isset($row['orders']) ? (int) $row['orders'] : 0,
			isset($row['days_since']) ? $row['days_since'] : null,
			isset($row['stage_current']) ? (string) $row['stage_current'] : '',
			$model
		);
		if ($manual !== '' && self::stage($manual)) {
			return array(
				'code' => $manual,
				'label' => self::stageLabel($manual),
				'source' => 'manual',
				'auto_code' => $autoCode,
				'rule_code' => $ruleCode,
				'manual' => $manual,
			);
		}
		if ($ruleCode !== '') {
			return array(
				'code' => $ruleCode,
				'label' => self::stageLabel($ruleCode),
				'source' => 'rule',
				'auto_code' => $autoCode,
				'rule_code' => $ruleCode,
				'manual' => '',
			);
		}
		return array(
			'code' => $autoCode,
			'label' => self::stageLabel($autoCode),
			'source' => 'auto',
			'auto_code' => $autoCode,
			'rule_code' => '',
			'manual' => '',
		);
	}

	/**
	 * Chuẩn hoá tag về khoá so khớp (slug như tag catalog).
	 */
	public static function tagKey($tag) {
		$tag = trim(decode_html((string) $tag));
		if ($tag === '') {
			return '';
		}
		$lower = function_exists('mb_strtolower') ? mb_strtolower($tag, 'UTF-8') : strtolower($tag);
		return $lower;
	}
}
