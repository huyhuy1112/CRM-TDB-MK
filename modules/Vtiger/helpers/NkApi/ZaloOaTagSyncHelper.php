<?php
/*+***********************************************************************************
 * Đồng bộ nhãn CRM (Leads / Contacts / Potentials) → nhãn follower Zalo OA.
 *
 * Nguyên tắc:
 *  - Luôn dùng ĐÚNG tên nhãn khách đã tạo sẵn trên OA (đọc qua API
 *    GET /v2.0/oa/tag/gettagsofoa) — không tự đặt tên mới trên OA.
 *  - Chỉ gỡ nhãn mà CRM từng gắn (bảng bace_zalo_oa_tag_sync) — không đụng
 *    nhãn khách tự gắn tay trên OA.
 *  - Lỗi Zalo (token, rate limit, mạng) không được làm hỏng luồng lưu tag CRM.
 *
 * Cấu hình nằm trong extra của connection 'zalo_oa' (Settings → Tích hợp):
 *  tag_sync_enabled, tag_sync_modules, tag_sync_whitelist,
 *  tag_sync_exclusive_groups, tag_sync_alias, tag_sync_cache_ttl
 *************************************************************************************/

require_once 'modules/Vtiger/helpers/NkApiConnection.php';

class NkApi_ZaloOaTagSyncHelper {

	const CODE = 'zalo_oa';
	const STATE_TABLE = 'bace_zalo_oa_tag_sync';

	const DEFAULT_MODULES = 'Leads,Contacts,Potentials';
	const DEFAULT_WHITELIST = 'da_990k,chua_990k,gd14_moi_dang_ky,gd14_chua_xep_buoi,'
		. 'gd14_da_xac_nhan_lich,gd14_khong_tham_gia,gd14_da_tham_gia';
	const DEFAULT_EXCLUSIVE = '990k:da_990k,chua_990k;'
		. 'gd14:gd14_moi_dang_ky,gd14_chua_xep_buoi,gd14_da_xac_nhan_lich,'
		. 'gd14_khong_tham_gia,gd14_da_tham_gia';
	const DEFAULT_ALIAS = 'da_990k=da_990k,990k;'
		. 'chua_990k=chua_990k;'
		. 'gd14_moi_dang_ky=990k_moi_dang_ky;'
		. 'gd14_chua_xep_buoi=990k_chua_xep_buoi;'
		. 'gd14_da_xac_nhan_lich=990k_da_xac_nhan_lich;'
		. 'gd14_khong_tham_gia=990k_khong_tham_gia;'
		. 'gd14_da_tham_gia=990k_da_tham_gia';
	const DEFAULT_TTL = 3600;

	/**
	 * Tạo bảng nhớ trạng thái nhãn đã sync lên OA.
	 */
	protected static $schemaReady = false;

	public static function installSchema(PearDatabase $adb = null) {
		if (self::$schemaReady) {
			return;
		}
		if (!$adb) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS ' . self::STATE_TABLE . ' (
				id INT(19) NOT NULL AUTO_INCREMENT,
				oa_user_id VARCHAR(128) NOT NULL,
				crm_module VARCHAR(32) NOT NULL,
				crm_id INT(19) NOT NULL,
				tag_key VARCHAR(96) NOT NULL,
				tag_name VARCHAR(191) NOT NULL,
				synced_at DATETIME DEFAULT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uniq_oa_crm_tag (oa_user_id, crm_module, crm_id, tag_key),
			 KEY idx_oa_user (oa_user_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			array()
		);
		self::$schemaReady = true;
	}

	/* ------------------------------------------------------------------ *
	 * Cấu hình
	 * ------------------------------------------------------------------ */

	/**
	 * Đọc cấu hình đồng bộ nhãn (kèm giá trị mặc định).
	 * @return array
	 */
	public static function getConfig() {
		$extra = array();
		try {
			$row = NkApiConnection::getRow(self::CODE);
			if (isset($row['extra']) && is_array($row['extra'])) {
				$extra = $row['extra'];
			}
		} catch (Exception $e) {
			$extra = array();
		}
		$cfg = array(
			'enabled' => '1',
			'modules' => self::DEFAULT_MODULES,
			'whitelist' => self::DEFAULT_WHITELIST,
			'exclusive_groups' => self::DEFAULT_EXCLUSIVE,
			'alias' => self::DEFAULT_ALIAS,
			'cache_ttl' => (string) self::DEFAULT_TTL,
		);
		$map = array(
			'enabled' => 'tag_sync_enabled',
			'modules' => 'tag_sync_modules',
			'whitelist' => 'tag_sync_whitelist',
			'exclusive_groups' => 'tag_sync_exclusive_groups',
			'alias' => 'tag_sync_alias',
			'cache_ttl' => 'tag_sync_cache_ttl',
		);
		foreach ($map as $key => $extraKey) {
			if (isset($extra[$extraKey]) && trim((string) $extra[$extraKey]) !== '') {
				$cfg[$key] = trim((string) $extra[$extraKey]);
			}
		}
		$cfg['modules'] = self::splitList($cfg['modules']);
		$cfg['whitelist'] = self::splitList($cfg['whitelist']);
		return $cfg;
	}

	/**
	 * Lưu cấu hình đồng bộ nhãn vào extra của connection.
	 */
	public static function saveConfig(array $values) {
		$row = NkApiConnection::getRow(self::CODE);
		$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
		$map = array(
			'enabled' => 'tag_sync_enabled',
			'modules' => 'tag_sync_modules',
			'whitelist' => 'tag_sync_whitelist',
			'exclusive_groups' => 'tag_sync_exclusive_groups',
			'alias' => 'tag_sync_alias',
			'cache_ttl' => 'tag_sync_cache_ttl',
		);
		foreach ($map as $key => $extraKey) {
			if (!array_key_exists($key, $values)) {
				continue;
			}
			$value = $values[$key];
			if (is_array($value)) {
				$value = implode(',', $value);
			}
			$extra[$extraKey] = trim((string) $value);
		}
		NkApiConnection::saveRow(self::CODE, array('extra' => $extra), 0);
	}

	/**
	 * Tách danh sách theo dấu phẩy / dấu xuống dòng.
	 */
	protected static function splitList($raw) {
		$raw = (string) $raw;
		$parts = preg_split('/[\r\n,;]+/', $raw);
		$out = array();
		foreach ((array) $parts as $part) {
			$part = trim((string) $part);
			if ($part === '') {
				continue;
			}
			$out[] = $part;
		}
		return array_values(array_unique($out));
	}

	/* ------------------------------------------------------------------ *
	 * Chuẩn hoá key
	 * ------------------------------------------------------------------ */

	/**
	 * Chuẩn hoá tên tag về key (giống ContactTagCatalog::normalizeKey nhưng
	 * không áp bảng alias của CRM — dùng chung cho cả tên CRM lẫn tên OA).
	 *
	 * @param string $name
	 * @return string
	 */
	public static function normalizeKey($name) {
		$s = trim(decode_html((string) $name));
		if ($s === '') {
			return '';
		}
		if ($s[0] === '#') {
			$s = substr($s, 1);
		}
		$s = mb_strtolower($s, 'UTF-8');
		$s = str_replace(array('đ', 'Đ'), array('d', 'd'), $s);
		if (function_exists('transliterator_transliterate')) {
			$converted = @transliterator_transliterate('Any-Latin; Latin-ASCII', $s);
			if (is_string($converted) && $converted !== '') {
				$s = $converted;
			}
		}
		$s = preg_replace('/[^a-z0-9]+/', '_', $s);
		$s = trim((string) $s, '_');
		return $s;
	}

	/**
	 * Parse bảng alias: "key1=alias1,alias2;key2=alias3" → array key => list.
	 */
	protected static function parseAlias($raw) {
		$out = array();
		foreach (explode(';', (string) $raw) as $chunk) {
			$chunk = trim($chunk);
			if ($chunk === '' || strpos($chunk, '=') === false) {
				continue;
			}
			list($key, $list) = explode('=', $chunk, 2);
			$key = self::normalizeKey($key);
			if ($key === '') {
				continue;
			}
			$aliases = array();
			foreach (explode(',', $list) as $alias) {
				$aliasKey = self::normalizeKey($alias);
				if ($aliasKey !== '') {
					$aliases[] = $aliasKey;
				}
			}
			if (!empty($aliases)) {
				$out[$key] = $aliases;
			}
		}
		return $out;
	}

	/**
	 * Parse nhóm loại trừ: "g1:a,b;g2:c" → array group => list key.
	 */
	protected static function parseExclusiveGroups($raw) {
		$out = array();
		foreach (explode(';', (string) $raw) as $chunk) {
			$chunk = trim($chunk);
			if ($chunk === '' || strpos($chunk, ':') === false) {
				continue;
			}
			list($group, $list) = explode(':', $chunk, 2);
			$group = trim($group);
			$keys = array();
			foreach (explode(',', $list) as $key) {
				$key = self::normalizeKey($key);
				if ($key !== '') {
					$keys[] = $key;
				}
			}
			if ($group !== '' && !empty($keys)) {
				$out[$group] = $keys;
			}
		}
		return $out;
	}

	/**
	 * Các tag cùng nhóm loại trừ với $crmKey (trừ chính nó).
	 */
	protected static function exclusivePeers($crmKey, array $cfg) {
		$groups = self::parseExclusiveGroups($cfg['exclusive_groups']);
		$peers = array();
		foreach ($groups as $keys) {
			if (in_array($crmKey, $keys, true)) {
				foreach ($keys as $key) {
					if ($key !== $crmKey && !in_array($key, $peers, true)) {
						$peers[] = $key;
					}
				}
			}
		}
		return $peers;
	}

	/* ------------------------------------------------------------------ *
	 * Danh sách nhãn OA (có cache)
	 * ------------------------------------------------------------------ */

	/**
	 * Lấy danh sách nhãn của OA dạng index: oaKey => tên nhãn gốc.
	 * @return array
	 */
	public static function getOaTagIndex($userId = 0) {
		$cfg = self::getConfig();
		$ttl = max(60, (int) $cfg['cache_ttl']);
		$cached = self::readTagCache($ttl);
		if ($cached !== null) {
			return $cached;
		}
		$tags = array();
		try {
			$adapter = NkApiConnection::adapter(self::CODE);
			$res = $adapter->getFollowerTags($userId);
			if (!empty($res['success']) && isset($res['tags']) && is_array($res['tags'])) {
				$tags = $res['tags'];
			}
		} catch (Exception $e) {
			$tags = array();
		}
		$index = array();
		foreach ($tags as $name) {
			$name = trim((string) $name);
			if ($name === '') {
				continue;
			}
			$key = self::normalizeKey($name);
			if ($key === '') {
				continue;
			}
			if (!isset($index[$key])) {
				$index[$key] = $name;
			}
		}
		self::writeTagCache($index);
		return $index;
	}

	/**
	 * Danh sách nhãn OA dạng thô (dùng cho màn hình cấu hình).
	 */
	public static function listOaTags($userId = 0) {
		try {
			$adapter = NkApiConnection::adapter(self::CODE);
			$res = $adapter->getFollowerTags($userId);
			if (!empty($res['success']) && isset($res['tags'])) {
				return array_values($res['tags']);
			}
		} catch (Exception $e) {
			// ignore
		}
		return array();
	}

	protected static function readTagCache($ttl) {
		try {
			$row = NkApiConnection::getRow(self::CODE);
			$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
			if (empty($extra['oa_tag_index_cache']) || !is_array($extra['oa_tag_index_cache'])) {
				return null;
			}
			$cache = $extra['oa_tag_index_cache'];
			$ts = isset($cache['ts']) ? (int) $cache['ts'] : 0;
			if ($ts <= 0 || (time() - $ts) > $ttl) {
				return null;
			}
			$index = isset($cache['index']) && is_array($cache['index']) ? $cache['index'] : array();
			return $index;
		} catch (Exception $e) {
			return null;
		}
	}

	protected static function writeTagCache(array $index) {
		try {
			$row = NkApiConnection::getRow(self::CODE);
			$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
			$extra['oa_tag_index_cache'] = array('ts' => time(), 'index' => $index);
			NkApiConnection::saveRow(self::CODE, array('extra' => $extra), 0);
		} catch (Exception $e) {
			// cache là best-effort
		}
	}

	/**
	 * Xoá cache danh sách nhãn OA (dùng sau khi admin bấm "Tải lại").
	 */
	public static function clearTagCache() {
		try {
			$row = NkApiConnection::getRow(self::CODE);
			$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
			unset($extra['oa_tag_index_cache']);
			NkApiConnection::saveRow(self::CODE, array('extra' => $extra), 0);
		} catch (Exception $e) {
			// ignore
		}
	}

	/* ------------------------------------------------------------------ *
	 * Ánh xạ tag CRM → tên nhãn OA
	 * ------------------------------------------------------------------ */

	/**
	 * Tìm tên nhãn OA tương ứng với tag CRM.
	 *
	 * @param string $crmTagName
	 * @param array $oaIndex oaKey => oaName
	 * @param array $cfg
	 * @return array{key:string,name:string} name = '' nếu không khớp
	 */
	public static function resolveOaTag($crmTagName, array $oaIndex, array $cfg) {
		$crmKey = self::normalizeKey($crmTagName);
		if ($crmKey === '') {
			return array('key' => '', 'name' => '');
		}
		$candidates = array($crmKey);
		$alias = self::parseAlias($cfg['alias']);
		if (isset($alias[$crmKey])) {
			foreach ($alias[$crmKey] as $aliasKey) {
				if (!in_array($aliasKey, $candidates, true)) {
					$candidates[] = $aliasKey;
				}
			}
		}
		// Gd14 dùng tiền tố "gd14_" trong CRM nhưng tên hiển thị có "990k ...".
		if (strpos($crmKey, 'gd14_') === 0) {
			$generic = '990k_' . substr($crmKey, 5);
			if (!in_array($generic, $candidates, true)) {
				$candidates[] = $generic;
			}
		}
		foreach ($candidates as $candidate) {
			if (isset($oaIndex[$candidate])) {
				return array('key' => $crmKey, 'name' => $oaIndex[$candidate]);
			}
		}
		return array('key' => $crmKey, 'name' => '');
	}

	/* ------------------------------------------------------------------ *
	 * Trạng thái nhãn đã sync
	 * ------------------------------------------------------------------ */

	protected static function getState($oaUserId, $module, $recordId, $tagKey) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT id, tag_name FROM ' . self::STATE_TABLE . '
			 WHERE oa_user_id = ? AND crm_module = ? AND crm_id = ? AND tag_key = ? LIMIT 1',
			array($oaUserId, $module, (int) $recordId, $tagKey)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return array(
			'id' => (int) $adb->query_result($res, 0, 'id'),
			'tag_name' => (string) $adb->query_result($res, 0, 'tag_name'),
		);
	}

	protected static function saveState($oaUserId, $module, $recordId, $tagKey, $tagName) {
		$adb = PearDatabase::getInstance();
		$now = date('Y-m-d H:i:s');
		$adb->pquery(
			'INSERT INTO ' . self::STATE_TABLE . '
			 (oa_user_id, crm_module, crm_id, tag_key, tag_name, synced_at)
			 VALUES (?,?,?,?,?,?)
			 ON DUPLICATE KEY UPDATE tag_name = VALUES(tag_name), synced_at = VALUES(synced_at)',
			array($oaUserId, $module, (int) $recordId, $tagKey, $tagName, $now)
		);
	}

	protected static function deleteState($id) {
		$adb = PearDatabase::getInstance();
		$adb->pquery('DELETE FROM ' . self::STATE_TABLE . ' WHERE id = ?', array((int) $id));
	}

	/**
	 * Lấy toàn bộ nhãn CRM đang gắn trên 1 record (tên thô trong DB).
	 *
	 * @param string $module
	 * @param int $recordId
	 * @return array
	 */
	public static function getRecordTagNames($module, $recordId) {
		$recordId = (int) $recordId;
		if ($recordId <= 0) {
			return array();
		}
		try {
			$adb = PearDatabase::getInstance();
			$res = $adb->pquery(
				'SELECT DISTINCT t.tag
				 FROM vtiger_freetagged_objects fo
				 INNER JOIN vtiger_freetags t ON t.id = fo.tag_id
				 WHERE fo.module = ? AND fo.object_id = ?',
				array($module, $recordId)
			);
			$names = array();
			if ($res) {
				while ($row = $adb->fetchByAssoc($res)) {
					$name = decode_html((string) $row['tag']);
					if (trim($name) !== '') {
						$names[] = $name;
					}
				}
			}
			return $names;
		} catch (Exception $e) {
			return array();
		}
	}

	/**
	 * Lấy toàn bộ nhãn CRM đã do CRM gắn lên OA cho 1 record.
	 *
	 * @param string $oaUserId
	 * @param string $module
	 * @param int $recordId
	 * @return array tagKey => array(id, tag_name)
	 */
	protected static function getStates($oaUserId, $module, $recordId) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT id, tag_key, tag_name FROM ' . self::STATE_TABLE . '
			 WHERE oa_user_id = ? AND crm_module = ? AND crm_id = ?',
			array($oaUserId, $module, (int) $recordId)
		);
		$out = array();
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$out[(string) $row['tag_key']] = array(
					'id' => (int) $row['id'],
					'tag_name' => (string) $row['tag_name'],
				);
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Resolve zalo user id
	 * ------------------------------------------------------------------ */

	/**
	 * Tìm zalo_user_id theo module + record id.
	 * @return string
	 */
	public static function resolveOaUserId($module, $recordId) {
		$recordId = (int) $recordId;
		if ($recordId <= 0) {
			return '';
		}
		try {
			switch ($module) {
				case 'Leads':
					return self::leadOaUserId($recordId);
				case 'Contacts':
					return self::contactOaUserId($recordId);
				case 'Potentials':
					return self::potentialOaUserId($recordId);
			}
		} catch (Exception $e) {
			return '';
		}
		return '';
	}

	protected static function leadOaUserId($leadId) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT zalo_user_id FROM bace_lead_profile
			 WHERE leadid = ? AND zalo_user_id IS NOT NULL AND TRIM(zalo_user_id) <> \'\'
			 ORDER BY leadid DESC LIMIT 1',
			array((int) $leadId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			return trim((string) $adb->query_result($res, 0, 'zalo_user_id'));
		}
		return '';
	}

	protected static function contactOaUserId($contactId) {
		try {
			require_once 'modules/Contacts/models/ModernService.php';
			$map = Contacts_ModernService::getZaloOaMetaForContactIds(array((int) $contactId));
			if (isset($map[$contactId]['zalo_user_id'])) {
				return trim((string) $map[$contactId]['zalo_user_id']);
			}
		} catch (Exception $e) {
			// fallback bên dưới
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT zalo_user_id FROM bace_lead_profile
			 WHERE contact_id = ? AND zalo_user_id IS NOT NULL AND TRIM(zalo_user_id) <> \'\'
			 ORDER BY leadid DESC LIMIT 1',
			array((int) $contactId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			return trim((string) $adb->query_result($res, 0, 'zalo_user_id'));
		}
		return '';
	}

	protected static function potentialOaUserId($potentialId) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT zalo_user_id FROM bace_lead_profile
			 WHERE potential_id = ? AND zalo_user_id IS NOT NULL AND TRIM(zalo_user_id) <> \'\'
			 ORDER BY leadid DESC LIMIT 1',
			array((int) $potentialId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			$uid = trim((string) $adb->query_result($res, 0, 'zalo_user_id'));
			if ($uid !== '') {
				return $uid;
			}
		}
		// Fallback: qua contact của cơ hội.
		$res2 = $adb->pquery('SELECT contact_id FROM vtiger_potential WHERE potentialid = ?', array((int) $potentialId));
		if ($res2 && $adb->num_rows($res2) > 0) {
			$contactId = (int) $adb->query_result($res2, 0, 'contact_id');
			if ($contactId > 0) {
				return self::contactOaUserId($contactId);
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ *
	 * Đồng bộ
	 * ------------------------------------------------------------------ */

	/**
	 * Đồng bộ nhãn của 1 Lead.
	 * @param int $leadId
	 * @param array $addedTagNames tên tag vừa thêm trên CRM
	 * @param array $removedTagNames tên tag vừa gỡ trên CRM
	 * @param int $userId
	 * @return array
	 */
	public static function syncForLead($leadId, array $addedTagNames, array $removedTagNames, $userId = 0) {
		return self::syncTags('Leads', (int) $leadId, $addedTagNames, $removedTagNames, $userId);
	}

	/**
	 * Đồng bộ nhãn của 1 Contact.
	 */
	public static function syncForContact($contactId, array $addedTagNames, array $removedTagNames, $userId = 0) {
		return self::syncTags('Contacts', (int) $contactId, $addedTagNames, $removedTagNames, $userId);
	}

	/**
	 * Đồng bộ nhãn của 1 Opportunity.
	 */
	public static function syncForPotential($potentialId, array $addedTagNames, array $removedTagNames, $userId = 0) {
		return self::syncTags('Potentials', (int) $potentialId, $addedTagNames, $removedTagNames, $userId);
	}

	/**
	 * Đồng bộ theo trạng thái THỰC TẾ của record (reconcile).
	 *
	 * Không cần biết tag nào vừa thêm/gỡ — chỉ cần đọc tập tag CRM hiện tại
	 * rồi so với tập nhãn đã đồng bộ lên OA. Dùng cho các đường ghi tag không
	 * đi qua ModernService (rule engine, thao tác gắn tag tay trên UI).
	 *
	 * @param string $module
	 * @param int $recordId
	 * @param int $userId
	 * @return array
	 */
	public static function reconcileRecord($module, $recordId, $userId = 0) {
		$out = array('success' => true, 'added' => array(), 'removed' => array());
		try {
			self::installSchema();
			$cfg = self::getConfig();
			if (empty($cfg['enabled']) || $cfg['enabled'] === '0') {
				$out['skipped'] = true;
				$out['reason'] = 'disabled';
				return $out;
			}
			if (!in_array($module, $cfg['modules'], true)) {
				$out['skipped'] = true;
				$out['reason'] = 'module_disabled';
				return $out;
			}
			$recordId = (int) $recordId;
			if ($recordId <= 0) {
				$out['skipped'] = true;
				$out['reason'] = 'invalid_record';
				return $out;
			}

			$oaUserId = self::resolveOaUserId($module, $recordId);
			if ($oaUserId === '') {
				$out['skipped'] = true;
				$out['reason'] = 'missing_zalo_user_id';
				return $out;
			}

			// Tập tag CRM hiện tại (đã lọc whitelist) và tập nhãn đã gắn lên OA.
			$currentNames = self::filterByWhitelist(
				self::getRecordTagNames($module, $recordId),
				$cfg['whitelist']
			);
			$currentKeys = array();
			foreach ($currentNames as $name) {
				$key = self::normalizeKey($name);
				if ($key !== '' && !isset($currentKeys[$key])) {
					$currentKeys[$key] = $name;
				}
			}
			$states = self::getStates($oaUserId, $module, $recordId);

			// Không có gì thay đổi → không gọi API.
			$toAddKeys = array_diff_key($currentKeys, $states);
			$toRemoveKeys = array_diff_key($states, $currentKeys);
			if (empty($toAddKeys) && empty($toRemoveKeys)) {
				$out['skipped'] = true;
				$out['reason'] = 'no_change';
				return $out;
			}

			$oaIndex = self::getOaTagIndex($userId);
			if (empty($oaIndex)) {
				$out['skipped'] = true;
				$out['reason'] = 'oa_tag_list_unavailable';
				return $out;
			}

			$adapter = NkApiConnection::adapter(self::CODE);
			$actorId = (int) $userId;
			$unmatched = array();

			// --- Gỡ nhãn CRM không còn dùng (chỉ gỡ nhãn do CRM đã gắn) ---
			foreach ($toRemoveKeys as $tagKey => $state) {
				$res = $adapter->removeFollowerTag($oaUserId, $state['tag_name'], $actorId);
				if (!empty($res['success'])) {
					self::deleteState($state['id']);
					$out['removed'][] = $state['tag_name'];
				}
			}

			// --- Gắn nhãn mới ---
			foreach ($toAddKeys as $tagKey => $tagName) {
				$resolved = self::resolveOaTag($tagName, $oaIndex, $cfg);
				$crmKey = $resolved['key'];
				$oaName = $resolved['name'];
				if ($crmKey === '') {
					continue;
				}
				if ($oaName === '') {
					$unmatched[] = $tagName;
					continue;
				}
				// Loại trừ: gắn tag này thì gỡ các tag cùng nhóm đã do CRM gắn.
				foreach (self::exclusivePeers($crmKey, $cfg) as $peerKey) {
					if (isset($toAddKeys[$peerKey])) {
						continue;
					}
					$peerState = self::getState($oaUserId, $module, $recordId, $peerKey);
					if (!$peerState) {
						continue;
					}
					$peerRes = $adapter->removeFollowerTag($oaUserId, $peerState['tag_name'], $actorId);
					if (!empty($peerRes['success'])) {
						self::deleteState($peerState['id']);
						$out['removed'][] = $peerState['tag_name'];
					}
				}
				$state = self::getState($oaUserId, $module, $recordId, $crmKey);
				if ($state && $state['tag_name'] === $oaName) {
					continue;
				}
				if ($state && $state['tag_name'] !== $oaName) {
					$old = $adapter->removeFollowerTag($oaUserId, $state['tag_name'], $actorId);
					if (empty($old['success'])) {
						continue;
					}
				}
				$res = $adapter->addFollowerTag($oaUserId, $oaName, $actorId);
				if (!empty($res['success'])) {
					self::saveState($oaUserId, $module, $recordId, $crmKey, $oaName);
					$out['added'][] = $oaName;
				}
			}

			if (!empty($unmatched)) {
				self::log(
					'warning',
					'Zalo OA — nhãn CRM chưa có trên OA',
					'Các nhãn sau không tìm thấy trong danh sách nhãn của OA nên chưa được đồng bộ: '
					. implode(', ', $unmatched),
					array(
						'oa_user_id' => $oaUserId,
						'crm_module' => $module,
						'crm_id' => $recordId,
					)
				);
			}
			if (!empty($out['added']) || !empty($out['removed'])) {
				self::log(
					'success',
					'Zalo OA — đồng bộ nhãn',
					ucfirst($module) . ' #' . $recordId
					. ' · gắn: ' . (empty($out['added']) ? '—' : implode(', ', $out['added']))
					. ' · gỡ: ' . (empty($out['removed']) ? '—' : implode(', ', $out['removed'])),
					array(
						'oa_user_id' => $oaUserId,
						'crm_module' => $module,
						'crm_id' => $recordId,
						'records_count' => count($out['added']) + count($out['removed']),
					)
				);
			}
		} catch (Exception $e) {
			self::log(
				'error',
				'Zalo OA — lỗi đồng bộ nhãn',
				$e->getMessage(),
				array('crm_module' => $module, 'crm_id' => (int) $recordId)
			);
			$out['success'] = false;
			$out['error'] = $e->getMessage();
		}
		return $out;
	}

	/**
	 * Reconcile cho nhiều record (dùng cho thao tác mass gắn tag).
	 * @param string $module
	 * @param array $recordIds
	 * @param int $userId
	 * @return array
	 */
	public static function reconcileRecords($module, array $recordIds, $userId = 0) {
		$out = array('success' => true, 'added' => array(), 'removed' => array(), 'records' => 0);
		foreach ($recordIds as $recordId) {
			$recordId = (int) $recordId;
			if ($recordId <= 0) {
				continue;
			}
			$res = self::reconcileRecord($module, $recordId, $userId);
			if (empty($res['success'])) {
				$out['success'] = false;
			}
			$out['records']++;
			$out['added'] = array_merge($out['added'], isset($res['added']) ? $res['added'] : array());
			$out['removed'] = array_merge($out['removed'], isset($res['removed']) ? $res['removed'] : array());
		}
		return $out;
	}

	/**
	 * Hàm lõi — không bao giờ throw.
	 * @return array{success:bool,skipped?:bool,reason?:string,added?:array,removed?:array}
	 */
	public static function syncTags($module, $recordId, array $addedTagNames, array $removedTagNames, $userId = 0) {
		$out = array('success' => true, 'added' => array(), 'removed' => array());
		try {
			self::installSchema();
			$cfg = self::getConfig();
			if (empty($cfg['enabled']) || $cfg['enabled'] === '0') {
				$out['skipped'] = true;
				$out['reason'] = 'disabled';
				return $out;
			}
			if (!in_array($module, $cfg['modules'], true)) {
				$out['skipped'] = true;
				$out['reason'] = 'module_disabled';
				return $out;
			}
			$recordId = (int) $recordId;
			if ($recordId <= 0) {
				$out['skipped'] = true;
				$out['reason'] = 'invalid_record';
				return $out;
			}

			$whitelist = $cfg['whitelist'];
			$added = self::filterByWhitelist($addedTagNames, $whitelist);
			$removed = self::filterByWhitelist($removedTagNames, $whitelist);
			if (empty($added) && empty($removed)) {
				$out['skipped'] = true;
				$out['reason'] = 'no_whitelisted_tag';
				return $out;
			}

			$oaUserId = self::resolveOaUserId($module, $recordId);
			if ($oaUserId === '') {
				$out['skipped'] = true;
				$out['reason'] = 'missing_zalo_user_id';
				return $out;
			}

			$oaIndex = self::getOaTagIndex($userId);
			if (empty($oaIndex)) {
				$out['skipped'] = true;
				$out['reason'] = 'oa_tag_list_unavailable';
				return $out;
			}

			$adapter = NkApiConnection::adapter(self::CODE);
			$actorId = (int) $userId;

			// --- Gỡ nhãn CRM không còn dùng (chỉ gỡ nhãn do CRM đã gắn) ---
			foreach ($removed as $tagName) {
				$tagKey = self::normalizeKey($tagName);
				if ($tagKey === '') {
					continue;
				}
				$state = self::getState($oaUserId, $module, $recordId, $tagKey);
				if (!$state) {
					// Không phải nhãn CRM tự gắn → không đụng nhãn khách tự tay.
					continue;
				}
				$res = $adapter->removeFollowerTag($oaUserId, $state['tag_name'], $actorId);
				if (!empty($res['success'])) {
					self::deleteState($state['id']);
					$out['removed'][] = $state['tag_name'];
				}
			}

			// --- Gắn nhãn mới ---
			$addedKeys = array();
			foreach ($added as $tagName) {
				$addedKeys[] = self::normalizeKey($tagName);
			}
			$unmatched = array();
			foreach ($added as $tagName) {
				$resolved = self::resolveOaTag($tagName, $oaIndex, $cfg);
				$crmKey = $resolved['key'];
				$oaName = $resolved['name'];
				if ($crmKey === '') {
					continue;
				}
				if ($oaName === '') {
					$unmatched[] = $tagName;
					continue;
				}
				// Loại trừ: gắn tag này thì gỡ các tag cùng nhóm đã do CRM gắn.
				foreach (self::exclusivePeers($crmKey, $cfg) as $peerKey) {
					if (in_array($peerKey, $addedKeys, true)) {
						continue;
					}
					$peerState = self::getState($oaUserId, $module, $recordId, $peerKey);
					if (!$peerState) {
						continue;
					}
					$peerRes = $adapter->removeFollowerTag($oaUserId, $peerState['tag_name'], $actorId);
					if (!empty($peerRes['success'])) {
						self::deleteState($peerState['id']);
						$out['removed'][] = $peerState['tag_name'];
					}
				}
				$state = self::getState($oaUserId, $module, $recordId, $crmKey);
				if ($state && $state['tag_name'] === $oaName) {
					// Đã đồng bộ rồi → idempotent, không gọi API lần nữa.
					continue;
				}
				if ($state && $state['tag_name'] !== $oaName) {
					// Khách đã đổi tên nhãn trên OA → gỡ tên cũ rồi gắn tên mới.
					$old = $adapter->removeFollowerTag($oaUserId, $state['tag_name'], $actorId);
					if (empty($old['success'])) {
						continue;
					}
				}
				$res = $adapter->addFollowerTag($oaUserId, $oaName, $actorId);
				if (!empty($res['success'])) {
					self::saveState($oaUserId, $module, $recordId, $crmKey, $oaName);
					$out['added'][] = $oaName;
				}
			}

			if (!empty($unmatched)) {
				self::log(
					'warning',
					'Zalo OA — nhãn CRM chưa có trên OA',
					'Các nhãn sau không tìm thấy trong danh sách nhãn của OA nên chưa được đồng bộ: '
					. implode(', ', $unmatched),
					array(
						'oa_user_id' => $oaUserId,
						'crm_module' => $module,
						'crm_id' => $recordId,
					)
				);
			}
			if (!empty($out['added']) || !empty($out['removed'])) {
				self::log(
					'success',
					'Zalo OA — đồng bộ nhãn',
					ucfirst($module) . ' #' . $recordId
					. ' · gắn: ' . (empty($out['added']) ? '—' : implode(', ', $out['added']))
					. ' · gỡ: ' . (empty($out['removed']) ? '—' : implode(', ', $out['removed'])),
					array(
						'oa_user_id' => $oaUserId,
						'crm_module' => $module,
						'crm_id' => $recordId,
						'records_count' => count($out['added']) + count($out['removed']),
					)
				);
			}
		} catch (Exception $e) {
			// Không để lỗi Zalo làm hỏng luồng lưu tag của CRM.
			self::log(
				'error',
				'Zalo OA — lỗi đồng bộ nhãn',
				$e->getMessage(),
				array('crm_module' => $module, 'crm_id' => (int) $recordId)
			);
			$out['success'] = false;
			$out['error'] = $e->getMessage();
		}
		return $out;
	}

	/**
	 * Lọc danh sách tên tag theo whitelist (so sánh bằng key đã chuẩn hoá).
	 */
	protected static function filterByWhitelist(array $tagNames, array $whitelist) {
		if (empty($whitelist)) {
			return array_values(array_filter(array_map('trim', array_map('strval', $tagNames))));
		}
		$allowed = array();
		foreach ($whitelist as $item) {
			$key = self::normalizeKey($item);
			if ($key !== '') {
				$allowed[] = $key;
			}
		}
		$out = array();
		foreach ($tagNames as $name) {
			$name = trim((string) $name);
			if ($name === '') {
				continue;
			}
			if (in_array(self::normalizeKey($name), $allowed, true)) {
				$out[] = $name;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * Ghi log hoạt động (best-effort, không throw).
	 */
	protected static function log($status, $title, $detail = '', array $extra = array()) {
		try {
			NkApiConnection::logActivity(self::CODE, 'tag', $status, $title, $detail, $extra);
		} catch (Exception $e) {
			// ignore
		}
	}
}
