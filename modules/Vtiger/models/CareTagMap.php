<?php
/*+***********************************************************************************
 * Map nút Chăm sóc → tag gắn trên thẻ (Leads / Contacts / Opp / SC / Accounts).
 * Admin đổi được trong Settings → Quản lý thông báo.
 *************************************************************************************/

class Vtiger_CareTagMap {

	const TABLE = 'bace_care_tag_map';

	/** @var array|null */
	protected static $cache = null;

	/**
	 * Catalog nút chăm sóc theo module (key ổn định; tag mặc định = hiện trạng hard-code).
	 * @return array module => list{key,label,default_tag,group}
	 */
	public static function actionCatalog() {
		return array(
			'Leads' => array(
				array('key' => 'hen_goi_lai', 'label' => 'R1 · Hẹn gọi lại', 'default_tag' => 'offline_hen_goi_lai', 'group' => 'R1'),
				array('key' => 'khong_nghe_may', 'label' => 'R1 · Không nghe máy', 'default_tag' => 'offline_khong_nghe_may', 'group' => 'R1'),
				array('key' => 'sai_thong_tin', 'label' => 'R1 · Sai thông tin', 'default_tag' => 'offline_sai_thong_tin', 'group' => 'R1'),
				array('key' => 'khong_chot_lich', 'label' => 'R2 · Không chốt được lịch', 'default_tag' => 'offline_chua_xac_nhan_lich', 'group' => 'R2'),
				array('key' => 'chua_xac_nhan_lich', 'label' => 'R2 · Chưa xác nhận lịch', 'default_tag' => 'offline_chua_xac_nhan_lich', 'group' => 'R2'),
				array('key' => 'hen_lich_lai', 'label' => 'R2 · Hẹn lịch lại', 'default_tag' => 'offline_hen_lich_lai', 'group' => 'R2'),
				array('key' => 'khong_tham_gia', 'label' => 'R3 · Không có mặt', 'default_tag' => 'offline_khong_tham_gia', 'group' => 'R3'),
				array('key' => 'chuyen_chuong_trinh', 'label' => 'R4 · Chuyển chương trình', 'default_tag' => 'offline_chuyen_chuong_trinh', 'group' => 'R4'),
				array('key' => 'ngung_cskh', 'label' => 'Ngưng chăm sóc', 'default_tag' => 'offline_ngung_cskh', 'group' => 'Stop'),
			),
			'Contacts' => array(
				array('key' => 'hen_goi_lai', 'label' => 'R1 · Hẹn gọi lại', 'default_tag' => 'offline_hen_goi_lai', 'group' => 'R1'),
				array('key' => 'khong_nghe_may', 'label' => 'R1 · Không nghe máy', 'default_tag' => 'offline_khong_nghe_may', 'group' => 'R1'),
				array('key' => 'sai_thong_tin', 'label' => 'R1 · Sai thông tin', 'default_tag' => 'offline_sai_thong_tin', 'group' => 'R1'),
				array('key' => 'hen_lich_lai', 'label' => 'R2 · Hẹn lịch lại', 'default_tag' => 'offline_hen_lich_lai', 'group' => 'R2'),
				array('key' => 'khong_chot_lich', 'label' => 'R2 · Không chốt được lịch', 'default_tag' => 'offline_chua_xac_nhan_lich', 'group' => 'R2'),
				array('key' => 'khong_tham_gia', 'label' => 'R3 · Không có mặt', 'default_tag' => 'offline_khong_tham_gia', 'group' => 'R3'),
				array('key' => 'chuyen_chuong_trinh', 'label' => 'R4 · Chuyển chương trình', 'default_tag' => 'offline_chuyen_chuong_trinh', 'group' => 'R4'),
				array('key' => 'ngung_cskh', 'label' => 'Ngưng chăm sóc', 'default_tag' => 'offline_ngung_cskh', 'group' => 'Stop'),
			),
			'Potentials' => array(
				array('key' => 'khong_chot_lich', 'label' => 'R2 · Không chốt được lịch học', 'default_tag' => 'offline_chua_xac_nhan_lich', 'group' => 'R2'),
				array('key' => 'khong_tham_gia', 'label' => 'R3 · Đã xếp lớp nhưng không có mặt', 'default_tag' => 'offline_khong_tham_gia', 'group' => 'R3'),
				array('key' => 'chuyen_chuong_trinh', 'label' => 'R4 · Chuyển chương trình', 'default_tag' => 'offline_chuyen_chuong_trinh', 'group' => 'R4'),
				array('key' => 'ngung_cskh', 'label' => 'Ngưng chăm sóc', 'default_tag' => 'offline_ngung_cskh', 'group' => 'Stop'),
			),
			'ServiceContracts' => array(
				array('key' => 'khong_nghe_may', 'label' => 'R1 · Không nghe máy', 'default_tag' => 'khong_nghe_may', 'group' => 'R1'),
				array('key' => 'thue_bao', 'label' => 'R1 · Thuê bao/Sai số', 'default_tag' => 'thue_bao', 'group' => 'R1'),
				array('key' => 'goi_lai_sau', 'label' => 'R1 · Gọi lại sau', 'default_tag' => 'goi_lan_1', 'group' => 'R1'),
				array('key' => 'nghe_may', 'label' => 'Nghe máy · Đã gọi/Đã tư vấn', 'default_tag' => 'dang_tu_van', 'group' => 'OK'),
				array('key' => 'ngung_cskh', 'label' => 'Ngưng chăm sóc (hết lượt)', 'default_tag' => 'ngung_mua', 'group' => 'Stop'),
			),
			'Accounts' => array(
				array('key' => 'khong_nghe_may', 'label' => 'Không nghe máy', 'default_tag' => 'dang_cham_soc', 'group' => 'R1'),
				array('key' => 'khong_goi_duoc', 'label' => 'Không gọi được', 'default_tag' => 'dang_cham_soc', 'group' => 'R1'),
				array('key' => 'nghe_may', 'label' => 'Nghe máy', 'default_tag' => 'dang_tu_van', 'group' => 'OK'),
			),
		);
	}

	public static function moduleLabels() {
		return array(
			'Leads' => 'Leads',
			'Contacts' => 'Khách hàng (Contacts)',
			'Potentials' => 'Cơ hội (Opp)',
			'ServiceContracts' => 'Hợp đồng dịch vụ (SC)',
			'Accounts' => 'Danh sách chủ quán (Accounts)',
		);
	}

	public static function ensureSchema($adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
				module_name VARCHAR(64) NOT NULL,
				action_key VARCHAR(64) NOT NULL,
				tag_id VARCHAR(128) NOT NULL,
				updated_at DATETIME NULL,
				updated_by INT UNSIGNED NULL,
				PRIMARY KEY (module_name, action_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			array()
		);
		// Seed defaults nếu chưa có row.
		$catalog = self::actionCatalog();
		foreach ($catalog as $module => $actions) {
			foreach ($actions as $act) {
				$exists = $adb->pquery(
					'SELECT action_key FROM ' . self::TABLE . ' WHERE module_name = ? AND action_key = ?',
					array($module, $act['key'])
				);
				if ($exists && $adb->num_rows($exists) > 0) {
					continue;
				}
				$adb->pquery(
					'INSERT INTO ' . self::TABLE . ' (module_name, action_key, tag_id, updated_at) VALUES (?,?,?,?)',
					array($module, $act['key'], $act['default_tag'], date('Y-m-d H:i:s'))
				);
			}
		}
		self::$cache = null;
	}

	protected static function loadMap() {
		if (self::$cache !== null) {
			return self::$cache;
		}
		self::ensureSchema();
		$adb = PearDatabase::getInstance();
		$map = array();
		$res = $adb->pquery('SELECT module_name, action_key, tag_id FROM ' . self::TABLE, array());
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$mod = (string) $row['module_name'];
				$key = (string) $row['action_key'];
				if (!isset($map[$mod])) {
					$map[$mod] = array();
				}
				$map[$mod][$key] = strtolower(trim((string) $row['tag_id']));
			}
		}
		self::$cache = $map;
		return $map;
	}

	public static function clearCache() {
		self::$cache = null;
	}

	/**
	 * @return string tag id (slug)
	 */
	public static function resolve($module, $actionKey, $fallbackTag = '') {
		$module = trim((string) $module);
		$actionKey = strtolower(trim((string) $actionKey));
		$fallbackTag = strtolower(trim((string) $fallbackTag));
		$map = self::loadMap();
		if (isset($map[$module][$actionKey]) && $map[$module][$actionKey] !== '') {
			return $map[$module][$actionKey];
		}
		$catalog = self::actionCatalog();
		if (isset($catalog[$module])) {
			foreach ($catalog[$module] as $act) {
				if ($act['key'] === $actionKey) {
					return strtolower(trim((string) $act['default_tag']));
				}
			}
		}
		return $fallbackTag;
	}

	/**
	 * Tập tag đang / từng dùng cho chăm sóc (để swap khi đổi nút).
	 * @return array lowercase tag ids
	 */
	public static function managedTags($module) {
		$module = trim((string) $module);
		$out = array();
		$catalog = self::actionCatalog();
		if (isset($catalog[$module])) {
			foreach ($catalog[$module] as $act) {
				$out[] = strtolower(trim((string) $act['default_tag']));
			}
		}
		$map = self::loadMap();
		if (isset($map[$module]) && is_array($map[$module])) {
			foreach ($map[$module] as $tag) {
				$tag = strtolower(trim((string) $tag));
				if ($tag !== '') {
					$out[] = $tag;
				}
			}
		}
		// Legacy offline status tags (Leads/Opp/Contact).
		if (in_array($module, array('Leads', 'Contacts', 'Potentials'), true)) {
			$out = array_merge($out, array(
				'offline_hen_goi_lai', 'offline_khong_nghe_may', 'offline_sai_thong_tin',
				'offline_chuyen_chuong_trinh', 'offline_chua_xac_nhan_lich', 'offline_da_xac_nhan_lich',
				'offline_hen_lich_lai', 'offline_khong_tham_gia', 'offline_da_tham_gia',
				'offline_ngung_cskh', 'offline_ngung_cskh_tam',
			));
		}
		return array_values(array_unique(array_filter($out)));
	}

	/**
	 * Snapshot UI + API.
	 */
	public static function getConfigForUi() {
		self::ensureSchema();
		$map = self::loadMap();
		$catalog = self::actionCatalog();
		$modules = array();
		foreach ($catalog as $module => $actions) {
			$rows = array();
			foreach ($actions as $act) {
				$cur = isset($map[$module][$act['key']]) ? $map[$module][$act['key']] : $act['default_tag'];
				$rows[] = array(
					'key' => $act['key'],
					'label' => $act['label'],
					'group' => $act['group'],
					'default_tag' => $act['default_tag'],
					'tag_id' => $cur,
				);
			}
			$modules[] = array(
				'module' => $module,
				'label' => isset(self::moduleLabels()[$module]) ? self::moduleLabels()[$module] : $module,
				'actions' => $rows,
			);
		}
		$tagOptions = self::tagOptions();
		return array(
			'modules' => $modules,
			'tag_options' => $tagOptions,
		);
	}

	/**
	 * Options chọn tag (catalog Tag Rule + defaults).
	 */
	public static function tagOptions() {
		$opts = array();
		$seen = array();
		foreach (self::actionCatalog() as $actions) {
			foreach ($actions as $act) {
				$id = strtolower(trim((string) $act['default_tag']));
				if ($id === '' || isset($seen[$id])) {
					continue;
				}
				$seen[$id] = true;
				$opts[] = array('id' => $id, 'name' => $id);
			}
		}
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$tags = HelpDesk_TagRuleEngineService::getInstance()->getTags();
			foreach ((array) $tags as $t) {
				$id = isset($t['id']) ? strtolower(trim((string) $t['id'])) : '';
				if ($id === '' || isset($seen[$id])) {
					continue;
				}
				$seen[$id] = true;
				$opts[] = array(
					'id' => $id,
					'name' => isset($t['name']) && $t['name'] !== '' ? (string) $t['name'] : $id,
				);
			}
		} catch (Exception $e) {
			// ignore
		} catch (Throwable $e) {
			// ignore
		}
		usort($opts, function ($a, $b) {
			return strcmp($a['id'], $b['id']);
		});
		return $opts;
	}

	/**
	 * @param array $items list{module, action_key|key, tag_id}
	 */
	public static function saveMaps(array $items, $userId = null) {
		global $current_user;
		self::ensureSchema();
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		$adb = PearDatabase::getInstance();
		$catalog = self::actionCatalog();
		$valid = array();
		foreach ($catalog as $module => $actions) {
			foreach ($actions as $act) {
				$valid[$module . '|' . $act['key']] = $act['default_tag'];
			}
		}
		$now = date('Y-m-d H:i:s');
		$saved = 0;
		foreach ($items as $row) {
			if (!is_array($row)) {
				continue;
			}
			$module = isset($row['module']) ? trim((string) $row['module']) : '';
			$key = isset($row['action_key']) ? $row['action_key'] : (isset($row['key']) ? $row['key'] : '');
			$key = strtolower(trim((string) $key));
			$tag = isset($row['tag_id']) ? strtolower(trim((string) $row['tag_id'])) : '';
			$vk = $module . '|' . $key;
			if (!isset($valid[$vk]) || $tag === '') {
				continue;
			}
			$exists = $adb->pquery(
				'SELECT action_key FROM ' . self::TABLE . ' WHERE module_name = ? AND action_key = ?',
				array($module, $key)
			);
			if ($exists && $adb->num_rows($exists) > 0) {
				$adb->pquery(
					'UPDATE ' . self::TABLE . ' SET tag_id = ?, updated_at = ?, updated_by = ? WHERE module_name = ? AND action_key = ?',
					array($tag, $now, $userId, $module, $key)
				);
			} else {
				$adb->pquery(
					'INSERT INTO ' . self::TABLE . ' (module_name, action_key, tag_id, updated_at, updated_by) VALUES (?,?,?,?,?)',
					array($module, $key, $tag, $now, $userId)
				);
			}
			$saved++;
		}
		self::$cache = null;
		return array('success' => true, 'saved' => $saved, 'config' => self::getConfigForUi());
	}

	/**
	 * Map kết quả Last Touch (SC / Accounts) → action_key.
	 */
	public static function actionKeyFromCallResult($module, $resultLabel, $stopped = false) {
		if ($stopped) {
			return 'ngung_cskh';
		}
		$result = trim((string) $resultLabel);
		$sc = array(
			'Không nghe máy' => 'khong_nghe_may',
			'Thuê bao/Sai số' => 'thue_bao',
			'Gọi lại sau' => 'goi_lai_sau',
			'Nghe máy' => 'nghe_may',
		);
		$acc = array(
			'Không nghe máy' => 'khong_nghe_may',
			'Không gọi được' => 'khong_goi_duoc',
			'Nghe máy' => 'nghe_may',
		);
		if ($module === 'ServiceContracts' && isset($sc[$result])) {
			return $sc[$result];
		}
		if ($module === 'Accounts' && isset($acc[$result])) {
			return $acc[$result];
		}
		return strtolower(preg_replace('/[^a-z0-9_]+/i', '_', $result));
	}

	/**
	 * Gắn tag chăm sóc lên bản ghi (swap các tag care đang quản lý).
	 * @return array{success:bool,tags:array,tag:string}
	 */
	public static function attachCareTag($module, $recordId, $actionKey, $userId = null, $fallbackTag = '') {
		global $current_user;
		$module = trim((string) $module);
		$recordId = (int) $recordId;
		$actionKey = strtolower(trim((string) $actionKey));
		if ($recordId <= 0 || $module === '' || $actionKey === '') {
			return array('success' => false, 'tags' => array(), 'tag' => '');
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		$tag = self::resolve($module, $actionKey, $fallbackTag);
		if ($tag === '') {
			return array('success' => false, 'tags' => array(), 'tag' => '');
		}
		$managed = self::managedTags($module);
		try {
			$current = self::getRecordTags($module, $recordId, $userId);
			$kept = array();
			foreach ($current as $t) {
				$key = strtolower(trim((string) $t));
				if ($key === '' || in_array($key, $managed, true)) {
					continue;
				}
				$kept[] = $t;
			}
			$kept[] = $tag;
			$kept = array_values(array_unique($kept));
			$saved = self::saveRecordTags($module, $recordId, $kept, $userId);
			$outTags = isset($saved['tags']) ? $saved['tags'] : $kept;
			return array('success' => !empty($saved['success']), 'tags' => $outTags, 'tag' => $tag);
		} catch (Exception $e) {
			return array('success' => false, 'tags' => array(), 'tag' => $tag, 'error' => $e->getMessage());
		} catch (Throwable $e) {
			return array('success' => false, 'tags' => array(), 'tag' => $tag, 'error' => $e->getMessage());
		}
	}

	protected static function getRecordTags($module, $recordId, $userId) {
		$recordId = (int) $recordId;
		if ($module === 'Leads') {
			require_once 'modules/Leads/models/ModernService.php';
			$lead = Leads_ModernService::getLead((string) $recordId, $userId);
			return isset($lead['tags']) && is_array($lead['tags']) ? $lead['tags'] : array();
		}
		if ($module === 'Contacts') {
			require_once 'modules/Contacts/models/ModernService.php';
			if (method_exists('Contacts_ModernService', 'getTagsForContactIdsPublic')) {
				$map = Contacts_ModernService::getTagsForContactIdsPublic(array($recordId), $userId);
				return isset($map[$recordId]) ? $map[$recordId] : array();
			}
			require_once 'modules/Vtiger/models/Tag.php';
			$models = Vtiger_Tag_Model::getAllAccessible($userId, 'Contacts', $recordId);
			$out = array();
			foreach ($models as $m) {
				$out[] = decode_html((string) $m->getName());
			}
			return $out;
		}
		if ($module === 'Potentials') {
			require_once 'modules/Potentials/models/ModernService.php';
			$map = Potentials_ModernService::getTagsForPotentialIdsPublic(array($recordId), $userId);
			return isset($map[$recordId]) ? $map[$recordId] : array();
		}
		if ($module === 'ServiceContracts') {
			require_once 'modules/ServiceContracts/models/ModernService.php';
			require_once 'modules/Vtiger/models/Tag.php';
			$models = Vtiger_Tag_Model::getAllAccessible($userId, 'ServiceContracts', $recordId);
			$out = array();
			foreach ($models as $m) {
				$out[] = decode_html((string) $m->getName());
			}
			return $out;
		}
		if ($module === 'Accounts') {
			require_once 'modules/Accounts/models/ModernService.php';
			$acc = Accounts_ModernService::getAccount($recordId, $userId);
			return ($acc && isset($acc['tags']) && is_array($acc['tags'])) ? $acc['tags'] : array();
		}
		return array();
	}

	protected static function saveRecordTags($module, $recordId, array $tags, $userId) {
		if ($module === 'Leads') {
			require_once 'modules/Leads/models/ModernService.php';
			$ref = new ReflectionClass('Leads_ModernService');
			$m = $ref->getMethod('syncTags');
			$m->setAccessible(true);
			$m->invoke(null, $recordId, $tags, $userId);
			return array('success' => true, 'tags' => $tags);
		}
		if ($module === 'Contacts') {
			require_once 'modules/Contacts/models/ModernService.php';
			return Contacts_ModernService::saveTags($recordId, $tags, $userId);
		}
		if ($module === 'Potentials') {
			require_once 'modules/Potentials/models/ModernService.php';
			return Potentials_ModernService::saveTags($recordId, $tags, $userId);
		}
		if ($module === 'ServiceContracts') {
			require_once 'modules/ServiceContracts/models/ModernService.php';
			return ServiceContracts_ModernService::saveTags($recordId, $tags, $userId, true);
		}
		if ($module === 'Accounts') {
			require_once 'modules/Accounts/models/ModernService.php';
			return Accounts_ModernService::saveTags($recordId, $tags, $userId);
		}
		return array('success' => false, 'tags' => array());
	}
}
