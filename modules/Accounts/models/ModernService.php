<?php
/*+***********************************************************************************
 * Modern Accounts (Danh sách chủ quán) — SC-like list + tags for SALES UI.
 *************************************************************************************/

require_once 'modules/ServiceContracts/models/ModernService.php';

class Accounts_ModernService {

	const MODULE = 'Accounts';

	protected static $lastListMeta = array();

	public static function getLastListMeta() {
		return self::$lastListMeta;
	}

	protected static function runAccountListQuery(PearDatabase $adb, $sql, array &$tried) {
		$err = '';
		$res = $adb->pquery($sql, array());
		if (!$res) {
			if (isset($adb->database) && method_exists($adb->database, 'ErrorMsg')) {
				$err = (string) $adb->database->ErrorMsg();
			}
			$tried[] = array('ok' => false, 'error' => $err !== '' ? $err : 'query_failed');
			return array('res' => null, 'n' => 0);
		}
		try {
			$n = (int) $adb->num_rows($res);
		} catch (Exception $e) {
			$tried[] = array('ok' => false, 'error' => $e->getMessage());
			return array('res' => null, 'n' => 0);
		}
		$tried[] = array('ok' => true, 'n' => $n);
		return array('res' => $res, 'n' => $n);
	}

	protected static function accountIdFromRow(array $row) {
		foreach (array('acc_id', 'accountid', 'a.accountid') as $key) {
			if (isset($row[$key]) && (int) $row[$key] > 0) {
				return (int) $row[$key];
			}
		}
		foreach ($row as $key => $value) {
			if (is_string($key) && strtolower($key) === 'accountid' && (int) $value > 0) {
				return (int) $value;
			}
		}
		if (isset($row[0]) && (int) $row[0] > 0) {
			return (int) $row[0];
		}
		return 0;
	}

	protected static $allowedTags = array(
		'ca_nhan', 'cong_ty',
		'moi_quen', 'da_co_quan_he', 'co_quan', 'chuan_bi_mo', 'gia_dinh',
		'chua_mqbh', 'da_tg_free', 'da_tg_fb1', 'thu_3', 'pcth', 'van_hanh', 'mkt', 'lop_khac',
		'tiem_nang', 'mua_lan_dau', 'mua_lai', 'mua_on_dinh', 'dang_cham_soc',
		'dang_tu_van', 'kh_can_nhac', 'khong_mua', 'ngung_mua',
		'nhuong_quyen', 'da_ky_quy',
		'vang', 'bac', 'dong',
		'facebook', 'tiktok', 'website', 'zalo', 'other', 'other_source',
		// Care / Last Touch (CareTagMap)
		'khong_nghe_may', 'thue_bao', 'goi_lan_1', 'goi_lan_2', 'goi_lan_3',
		'offline_hen_goi_lai', 'offline_khong_nghe_may', 'offline_sai_thong_tin',
		'offline_ngung_cskh',
	);

	protected static function ensureAccountCfColumns() {
		require_once 'modules/Accounts/helpers/FranchiseContractService.php';
		Accounts_FranchiseContractService_Helper::ensureFranchiseFields();
	}

	protected static function accountTableHasColumn($name) {
		static $cols = null;
		if ($cols === null) {
			$cols = array();
			try {
				$adb = PearDatabase::getInstance();
				$names = $adb->getColumnNames('vtiger_account');
				if (is_array($names)) {
					foreach ($names as $c) {
						$cols[strtolower((string) $c)] = true;
					}
				}
			} catch (Exception $e) {
				$cols = array();
			}
		}
		return !empty($cols[strtolower((string) $name)]);
	}

	protected static function accountSelectHead() {
		$parts = array(
			'a.accountid AS acc_id',
			'a.accountid',
			'a.accountname',
			'a.phone',
			'a.email1',
			'a.account_no',
		);
		if (self::accountTableHasColumn('accounttype')) {
			$parts[] = 'a.accounttype';
		} else {
			$parts[] = "'' AS accounttype";
		}
		return 'SELECT ' . implode(', ', $parts);
	}

	public static function installSchema(PearDatabase $adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery("CREATE TABLE IF NOT EXISTS bace_acc_profile (
			accountid INT(19) NOT NULL,
			received_date DATE DEFAULT NULL,
			business_note TEXT,
			franchise_status VARCHAR(128) DEFAULT NULL,
			customer_type VARCHAR(128) DEFAULT NULL,
			data_source VARCHAR(128) DEFAULT NULL,
			referrer VARCHAR(255) DEFAULT NULL,
			contact_status VARCHAR(128) DEFAULT NULL,
			interaction_materials TEXT,
			next_action VARCHAR(255) DEFAULT NULL,
			last_touch DATETIME DEFAULT NULL,
			created_at DATETIME DEFAULT NULL,
			modified_at DATETIME DEFAULT NULL,
			PRIMARY KEY (accountid),
			KEY idx_last_touch (last_touch)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8", array());
		self::ensureProfileColumns($adb);
	}

	protected static function ensureProfileColumns(PearDatabase $adb) {
		$cols = array();
		try {
			$rs = $adb->getColumnNames('bace_acc_profile');
			if (is_array($rs)) {
				foreach ($rs as $c) {
					$cols[strtolower((string) $c)] = true;
				}
			}
		} catch (Exception $e) {
			$cols = array();
		}
		$need = array(
			'customer_type' => 'VARCHAR(128) DEFAULT NULL',
			'next_action' => 'VARCHAR(255) DEFAULT NULL',
		);
		foreach ($need as $name => $def) {
			if (empty($cols[$name])) {
				$adb->pquery('ALTER TABLE bace_acc_profile ADD COLUMN `' . $name . '` ' . $def, array());
			}
		}
	}

	public static function ensureProfileRow($accountId) {
		$accountId = (int) $accountId;
		if ($accountId <= 0) {
			return false;
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$res = $adb->pquery(
			'SELECT accountid FROM bace_acc_profile WHERE accountid = ?',
			array($accountId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			return true;
		}
		$now = date('Y-m-d H:i:s');
		$adb->pquery(
			'INSERT INTO bace_acc_profile (accountid, last_touch, created_at, modified_at) VALUES (?, ?, ?, ?)',
			array($accountId, $now, $now, $now)
		);
		return true;
	}

	public static function franchisePicklists() {
		return ServiceContracts_ModernService::franchisePicklists();
	}

	public static function listAccounts($userId = null) {
		global $current_user;
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		$adb = PearDatabase::getInstance();
		if (method_exists($adb, 'setDieOnError')) {
			$adb->setDieOnError(false);
		}
		try {
			self::installSchema($adb);
		} catch (Exception $e) {
			/* continue — profile table may already exist */
		}
		try {
			self::ensureAccountCfColumns();
		} catch (Exception $e) {
			/* CF columns may already exist */
		}

		$tuibaoWhere = " AND UPPER(TRIM(IFNULL(a.account_no,''))) LIKE 'TUIBAO%'";
		$liveWhere = " AND (ce.crmid IS NULL OR ce.deleted = 0)";
		$orderLive = " ORDER BY ce.createdtime DESC, a.accountid DESC";
		$selectHead = self::accountSelectHead();
		$sqlFull = $selectHead . ",
				cf.tb_store_address, cf.tb_party_b_name, cf.tb_party_b_phone,
				p.received_date, p.business_note, p.franchise_status, p.customer_type, p.data_source,
				p.referrer, p.contact_status, p.interaction_materials, p.next_action, p.last_touch AS profile_last_touch,
				ce.smownerid, ce.createdtime, ce.modifiedtime, ce.description
			FROM vtiger_account a
			LEFT JOIN vtiger_crmentity ce ON ce.crmid = a.accountid
			LEFT JOIN vtiger_accountscf cf ON cf.accountid = a.accountid
			LEFT JOIN bace_acc_profile p ON p.accountid = a.accountid
			WHERE 1=1" . $liveWhere . $tuibaoWhere . $orderLive;
		$sqlSafe = $selectHead . ",
				'' AS tb_store_address, '' AS tb_party_b_name, '' AS tb_party_b_phone,
				p.received_date, p.business_note, p.franchise_status, p.customer_type, p.data_source,
				p.referrer, p.contact_status, p.interaction_materials, p.next_action, p.last_touch AS profile_last_touch,
				ce.smownerid, ce.createdtime, ce.modifiedtime, ce.description
			FROM vtiger_account a
			LEFT JOIN vtiger_crmentity ce ON ce.crmid = a.accountid
			LEFT JOIN bace_acc_profile p ON p.accountid = a.accountid
			WHERE 1=1" . $liveWhere . $tuibaoWhere . $orderLive;
		$sqlBare = $selectHead . ",
				'' AS tb_store_address, '' AS tb_party_b_name, '' AS tb_party_b_phone,
				NULL AS received_date, NULL AS business_note, NULL AS franchise_status, NULL AS customer_type,
				NULL AS data_source, NULL AS referrer, NULL AS contact_status, NULL AS interaction_materials,
				NULL AS next_action, NULL AS profile_last_touch,
				ce.smownerid, ce.createdtime, ce.modifiedtime, ce.description
			FROM vtiger_account a
			LEFT JOIN vtiger_crmentity ce ON ce.crmid = a.accountid
			WHERE 1=1" . $liveWhere . $tuibaoWhere . $orderLive;
		$sqlLiveAll = $selectHead . ",
				'' AS tb_store_address, '' AS tb_party_b_name, '' AS tb_party_b_phone,
				NULL AS received_date, NULL AS business_note, NULL AS franchise_status, NULL AS customer_type,
				NULL AS data_source, NULL AS referrer, NULL AS contact_status, NULL AS interaction_materials,
				NULL AS next_action, NULL AS profile_last_touch,
				ce.smownerid, ce.createdtime, ce.modifiedtime, ce.description
			FROM vtiger_account a
			LEFT JOIN vtiger_crmentity ce ON ce.crmid = a.accountid
			WHERE 1=1" . $liveWhere . $orderLive;
		$sqlAllTuibao = $selectHead . ",
				'' AS tb_store_address, '' AS tb_party_b_name, '' AS tb_party_b_phone,
				NULL AS received_date, NULL AS business_note, NULL AS franchise_status, NULL AS customer_type,
				NULL AS data_source, NULL AS referrer, NULL AS contact_status, NULL AS interaction_materials,
				NULL AS next_action, NULL AS profile_last_touch,
				NULL AS smownerid, NULL AS createdtime, NULL AS modifiedtime, NULL AS description
			FROM vtiger_account a
			WHERE UPPER(TRIM(IFNULL(a.account_no,''))) LIKE 'TUIBAO%'
			ORDER BY a.accountid DESC";
		$sqlAllAny = $selectHead . ",
				'' AS tb_store_address, '' AS tb_party_b_name, '' AS tb_party_b_phone,
				NULL AS received_date, NULL AS business_note, NULL AS franchise_status, NULL AS customer_type,
				NULL AS data_source, NULL AS referrer, NULL AS contact_status, NULL AS interaction_materials,
				NULL AS next_action, NULL AS profile_last_touch,
				NULL AS smownerid, NULL AS createdtime, NULL AS modifiedtime, NULL AS description
			FROM vtiger_account a
			ORDER BY a.accountid DESC";
		$sqlMinimal = $selectHead . "
			FROM vtiger_account a
			ORDER BY a.accountid DESC";

		$tried = array();
		$includedDeleted = false;
		$unfiltered = false;
		$run = self::runAccountListQuery($adb, $sqlFull, $tried);
		if ($run['n'] === 0) {
			$next = self::runAccountListQuery($adb, $sqlSafe, $tried);
			if ($next['n'] > 0 || (!$run['res'] && $next['res'])) {
				$run = $next;
			}
		}
		if ($run['n'] === 0) {
			$next = self::runAccountListQuery($adb, $sqlBare, $tried);
			if ($next['n'] > 0 || (!$run['res'] && $next['res'])) {
				$run = $next;
			}
		}
		if ($run['n'] === 0) {
			$liveAll = self::runAccountListQuery($adb, $sqlLiveAll, $tried);
			if ($liveAll['n'] > 0) {
				$run = $liveAll;
				$unfiltered = true;
			} elseif (!$run['res'] && $liveAll['res']) {
				$run = $liveAll;
				$unfiltered = true;
			}
		}
		if ($run['n'] === 0) {
			$allTuibao = self::runAccountListQuery($adb, $sqlAllTuibao, $tried);
			if ($allTuibao['n'] > 0) {
				$run = $allTuibao;
				$includedDeleted = true;
			} elseif (!$run['res'] && $allTuibao['res']) {
				$run = $allTuibao;
				$includedDeleted = true;
			}
		}
		if ($run['n'] === 0) {
			$allAny = self::runAccountListQuery($adb, $sqlAllAny, $tried);
			if ($allAny['n'] > 0) {
				$run = $allAny;
				$includedDeleted = true;
				$unfiltered = true;
			} elseif (!$run['res'] && $allAny['res']) {
				$run = $allAny;
				$includedDeleted = true;
				$unfiltered = true;
			}
		}
		if ($run['n'] === 0) {
			$min = self::runAccountListQuery($adb, $sqlMinimal, $tried);
			if ($min['n'] > 0 || (!$run['res'] && $min['res'])) {
				$run = $min;
				$includedDeleted = true;
				$unfiltered = true;
			}
		}
		$res = $run['res'];
		$n = (int) $run['n'];
		$queryErrors = array();
		foreach ($tried as $attempt) {
			if (empty($attempt['ok'])) {
				$queryErrors[] = $attempt;
			}
		}
		$note = '';
		if ($includedDeleted) {
			$note = 'Đang hiện cả chủ quán đã xóa mềm (crmentity.deleted=1) vì list sống đang trống.';
		} elseif ($unfiltered) {
			$note = 'Không lọc theo mã TUIBAO vì danh sách mã đó đang trống.';
		}
		self::$lastListMeta = array(
			'count' => $n,
			'included_deleted' => $includedDeleted,
			'unfiltered' => $unfiltered,
			'note' => $note,
			'query_errors' => (!$res) ? (count($queryErrors) ? $queryErrors : array(array('ok' => false, 'error' => 'query_failed'))) : array(),
		);
		if (!$res) {
			self::$lastListMeta['attempts'] = $tried;
			return array();
		}
		if (is_object($res) && method_exists($res, 'MoveFirst')) {
			try {
				$res->MoveFirst();
			} catch (Exception $e) {
				/* ignore */
			}
		}
		$rows = array();
		$ids = array();
		$fetched = 0;
		while (true) {
			try {
				$row = $adb->fetchByAssoc($res);
			} catch (Exception $e) {
				break;
			}
			if (!$row || !is_array($row)) {
				if ($fetched >= $n) {
					break;
				}
				try {
					$row = $adb->query_result_rowdata($res, $fetched);
				} catch (Exception $e) {
					break;
				}
				if (!is_array($row)) {
					break;
				}
			}
			$fetched++;
			$id = self::accountIdFromRow($row);
			if ($id <= 0) {
				if ($fetched > $n + 5) {
					break;
				}
				continue;
			}
			$row['accountid'] = $id;
			if (empty($row['profile_last_touch'])) {
				try {
					self::ensureProfileRow($id);
				} catch (Exception $e) {
					/* ignore */
				}
			}
			$ids[] = $id;
			$rows[] = $row;
			if ($n > 0 && $fetched >= $n) {
				break;
			}
			if ($fetched > 20000) {
				break;
			}
		}
		$tagsById = array();
		try {
			$tagsById = self::getTagsForIds($ids, $userId);
		} catch (Exception $e) {
			$tagsById = array();
		}
		$out = array();
		foreach ($rows as $row) {
			$id = (int) $row['accountid'];
			$tags = isset($tagsById[$id]) ? $tagsById[$id] : array();
			try {
				$out[] = self::composeRow($row, $tags);
			} catch (Exception $e) {
				continue;
			}
		}
		self::$lastListMeta['returned'] = count($out);
		self::$lastListMeta['attempts'] = $tried;
		if (count($out) === 0 && $n > 0) {
			self::$lastListMeta['query_errors'] = array(array(
				'ok' => false,
				'error' => 'Không parse được dòng chủ quán (0/' . $n . ').',
			));
		}
		return $out;
	}

	public static function getAccount($accountId, $userId = null) {
		global $current_user;
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		$accountId = (int) $accountId;
		if ($accountId <= 0) {
			return null;
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureAccountCfColumns();
		$accountTypeSql = self::accountTableHasColumn('accounttype') ? 'a.accounttype' : "'' AS accounttype";
		$res = $adb->pquery(
			"SELECT a.accountid, a.accountname, a.phone, a.email1, a.account_no, $accountTypeSql,
				cf.tb_store_address, cf.tb_party_b_name, cf.tb_party_b_phone,
				p.received_date, p.business_note, p.franchise_status, p.customer_type, p.data_source,
				p.referrer, p.contact_status, p.interaction_materials, p.next_action, p.last_touch AS profile_last_touch,
				ce.smownerid, ce.createdtime, ce.modifiedtime, ce.description
			FROM vtiger_account a
			INNER JOIN vtiger_crmentity ce ON ce.crmid = a.accountid AND ce.deleted = 0
			LEFT JOIN vtiger_accountscf cf ON cf.accountid = a.accountid
			LEFT JOIN bace_acc_profile p ON p.accountid = a.accountid
			WHERE a.accountid = ?",
			array($accountId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		$row = $adb->query_result_rowdata($res, 0);
		$tagsMap = self::getTagsForIds(array($accountId), $userId);
		$tags = isset($tagsMap[$accountId]) ? $tagsMap[$accountId] : array();
		return self::composeRow($row, $tags);
	}

	public static function saveTags($accountId, array $tagNames, $userId = null) {
		global $current_user;
		$accountId = (int) $accountId;
		if ($accountId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $accountId)
			&& !Users_Privileges_Model::isPermitted(self::MODULE, 'DetailView', $accountId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		require_once 'modules/Vtiger/models/Tag.php';

		$clean = array();
		$allowed = array_flip(self::$allowedTags);
		try {
			require_once 'modules/Vtiger/models/CareTagMap.php';
			foreach (Vtiger_CareTagMap::managedTags('Accounts') as $careTag) {
				$allowed[strtolower(trim((string) $careTag))] = true;
			}
		} catch (Exception $e) {
			// ignore
		}
		foreach ($tagNames as $name) {
			$key = self::normalizeTagKey($name);
			if ($key === '' || !isset($allowed[$key])) {
				continue;
			}
			$clean[] = $key;
		}
		$clean = array_values(array_unique($clean));

		$existing = Vtiger_Tag_Model::getAllAccessible($userId, self::MODULE, $accountId);
		$existingByName = array();
		$existingIds = array();
		foreach ($existing as $tagModel) {
			$name = decode_html((string) $tagModel->getName());
			$existingByName[strtolower($name)] = (int) $tagModel->getId();
			$existingIds[] = (int) $tagModel->getId();
		}
		$targetIds = array();
		foreach ($clean as $name) {
			$lk = strtolower($name);
			if (isset($existingByName[$lk])) {
				$targetIds[] = $existingByName[$lk];
				continue;
			}
			$tagModel = Vtiger_Tag_Model::getInstanceByName($name, $userId);
			if ($tagModel) {
				$targetIds[] = (int) $tagModel->getId();
				continue;
			}
			$newTag = new Vtiger_Tag_Model();
			$newTag->setName($name)->setType(Vtiger_Tag_Model::PUBLIC_TYPE);
			$targetIds[] = (int) $newTag->create();
		}
		$targetIds = array_values(array_unique(array_filter($targetIds)));
		$toAdd = array_diff($targetIds, $existingIds);
		$toRemove = array_diff($existingIds, $targetIds);
		if (!empty($toAdd)) {
			Vtiger_Tag_Model::saveForRecord($accountId, $toAdd, $userId, self::MODULE);
		}
		if (!empty($toRemove)) {
			Vtiger_Tag_Model::deleteForRecord($accountId, $toRemove, $userId, self::MODULE);
		}
		$tagsMap = self::getTagsForIds(array($accountId), $userId);
		$raw = isset($tagsMap[$accountId]) ? array_values($tagsMap[$accountId]) : array();
		return array(
			'success' => true,
			'tags' => $raw,
			'account' => self::getAccount($accountId, $userId),
		);
	}

	public static function listAssignableUsers() {
		$userModel = Users_Record_Model::getCurrentUserModel();
		$assignable = $userModel->getAccessibleUsersForModule(self::MODULE);
		if (!is_array($assignable)) {
			return array();
		}
		$out = array();
		foreach ($assignable as $userId => $label) {
			$userId = (int) $userId;
			if ($userId <= 0) {
				continue;
			}
			$out[] = array(
				'id' => $userId,
				'label' => decode_html($label),
			);
		}
		return $out;
	}

	public static function saveInline($accountId, array $payload, $userId = null) {
		global $current_user;
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		$accountId = (int) $accountId;
		if ($accountId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $accountId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($accountId);

		$account = self::getAccount($accountId, $userId);
		if (!$account) {
			throw new Exception('Account not found.');
		}
		$picklists = self::franchisePicklists();
		try {
			require_once 'modules/Vtiger/helpers/SalesFieldCatalogHelper.php';
			foreach (array('franchise_status', 'data_source', 'contact_status') as $pk) {
				$dyn = Vtiger_SalesFieldCatalog_Helper::listLabels($pk);
				if (!empty($dyn)) {
					$picklists[$pk] = $dyn;
				}
			}
		} catch (Exception $e) {
			// keep static seeds
		}
		$now = date('Y-m-d H:i:s');

		if (array_key_exists('phone', $payload)) {
			$phone = preg_replace('/\D+/', '', trim(self::decodeText($payload['phone'])));
			if ($phone !== '' && strlen($phone) !== 10) {
				throw new Exception('Số điện thoại phải đủ 10 số.');
			}
			if ($phone !== '') {
				$record = Vtiger_Record_Model::getInstanceById($accountId, self::MODULE);
				$record->set('mode', 'edit');
				$record->set('phone', $phone);
				$record->set('tb_party_b_phone', $phone);
				$record->save();
			}
		}

		$sets = array();
		$params = array();
		$profileFields = array(
			'business_note' => 'business_note',
			'franchise_status' => 'franchise_status',
			'customer_type' => 'customer_type',
			'data_source' => 'data_source',
			'referrer' => 'referrer',
			'contact_status' => 'contact_status',
			'interaction_materials' => 'interaction_materials',
			'next_action' => 'next_action',
		);
		foreach ($profileFields as $key => $col) {
			if (!array_key_exists($key, $payload)) {
				continue;
			}
			$val = self::decodeText($payload[$key]);
			if ($key === 'franchise_status') {
				$val = self::normalizePick($val, $picklists['franchise_status']);
			} elseif ($key === 'contact_status') {
				$val = self::normalizePick($val, $picklists['contact_status']);
			} elseif ($key === 'data_source') {
				$val = self::normalizePick($val, $picklists['data_source']);
			} elseif ($key === 'customer_type') {
				$val = self::normalizeCustomerType($val);
			}
			$sets[] = $col . ' = ?';
			$params[] = $val;
		}
		if (!empty($sets)) {
			$sets[] = 'last_touch = ?';
			$params[] = $now;
			$sets[] = 'modified_at = ?';
			$params[] = $now;
			$params[] = $accountId;
			$adb->pquery(
				'UPDATE bace_acc_profile SET ' . implode(', ', $sets) . ' WHERE accountid = ?',
				$params
			);
		}

		return array(
			'success' => true,
			'account' => self::getAccount($accountId, $userId),
		);
	}

	protected static function normalizePick($value, array $allowed) {
		$value = trim(self::decodeText($value));
		if ($value === '') {
			return '';
		}
		foreach ($allowed as $opt) {
			if (strcasecmp($value, $opt) === 0) {
				return $opt;
			}
		}
		return $value;
	}

	public static function customerTypeOptions() {
		try {
			require_once 'modules/Vtiger/helpers/SalesFieldCatalogHelper.php';
			$labels = Vtiger_SalesFieldCatalog_Helper::listLabels('customer_type');
			if (!empty($labels)) {
				return $labels;
			}
		} catch (Exception $e) {
			// fall through
		}
		return array('Cá nhân', 'Công ty');
	}

	public static function normalizeCustomerType($value) {
		$value = trim(self::decodeText($value));
		if ($value === '') {
			return '';
		}
		$key = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
		$key = str_replace(array('đ', 'Đ'), 'd', $key);
		if (function_exists('iconv')) {
			$ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $key);
			if (is_string($ascii) && $ascii !== '') {
				$key = strtolower($ascii);
			}
		}
		$key = preg_replace('/[^a-z0-9]+/', '_', $key);
		$key = trim((string) $key, '_');
		$aliases = array(
			'ca_nhan' => 'Cá nhân',
			'canhan' => 'Cá nhân',
			'individual' => 'Cá nhân',
			'personal' => 'Cá nhân',
			'cong_ty' => 'Công ty',
			'congty' => 'Công ty',
			'company' => 'Công ty',
			'to_chuc' => 'Công ty',
		);
		if (isset($aliases[$key])) {
			return $aliases[$key];
		}
		return self::normalizePick($value, self::customerTypeOptions());
	}

	public static function saveNextAction($accountId, $nextAction) {
		$accountId = (int) $accountId;
		if ($accountId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $accountId)
			&& !Users_Privileges_Model::isPermitted(self::MODULE, 'DetailView', $accountId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($accountId);
		$text = trim(decode_html((string) $nextAction));
		$now = date('Y-m-d H:i:s');
		$adb->pquery(
			'UPDATE bace_acc_profile SET next_action = ?, modified_at = ? WHERE accountid = ?',
			array($text, $now, $accountId)
		);
		return $text;
	}

	public static function upsertProfileFields($accountId, array $fields) {
		$accountId = (int) $accountId;
		if ($accountId <= 0 || empty($fields)) {
			return;
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($accountId);
		$allowed = array(
			'received_date', 'business_note', 'franchise_status', 'customer_type',
			'data_source', 'referrer', 'contact_status', 'interaction_materials', 'next_action',
		);
		$sets = array();
		$params = array();
		foreach ($allowed as $col) {
			if (!array_key_exists($col, $fields)) {
				continue;
			}
			$val = self::decodeText($fields[$col]);
			if ($col === 'customer_type') {
				$val = self::normalizeCustomerType($val);
			}
			$sets[] = $col . ' = ?';
			$params[] = $val;
		}
		if (empty($sets)) {
			return;
		}
		$now = date('Y-m-d H:i:s');
		$sets[] = 'modified_at = ?';
		$params[] = $now;
		$params[] = $accountId;
		$adb->pquery(
			'UPDATE bace_acc_profile SET ' . implode(', ', $sets) . ' WHERE accountid = ?',
			$params
		);
	}

	protected static function resolveRuleNextActionMeta(array $tags, $lastTouchRaw, $manualNextAction) {
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			return HelpDesk_TagRuleEngineService::getInstance()->resolveNextActionMeta(
				$tags,
				$lastTouchRaw,
				$manualNextAction
			);
		} catch (Exception $e) {
			return array(
				'next_action' => (string) $manualNextAction,
				'rule_id' => null,
				'rule_name' => null,
				'rule_alert_days' => null,
				'rule_alert_hours' => null,
				'rule_alert_at' => null,
				'next_action_due_at' => null,
				'next_action_overdue' => false,
				'next_action_days_remaining' => null,
				'next_action_days_overdue' => null,
				'timeframe_label' => '',
			);
		}
	}

	protected static function composeRow(array $row, array $tags) {
		$id = (int) $row['accountid'];
		$name = self::decodeText(isset($row['accountname']) ? $row['accountname'] : '');
		$phone = self::decodeText(isset($row['phone']) ? $row['phone'] : '');
		if ($phone === '' && !empty($row['tb_party_b_phone'])) {
			$phone = self::decodeText($row['tb_party_b_phone']);
		}
		$address = self::decodeText(isset($row['tb_store_address']) ? $row['tb_store_address'] : '');
		$businessNote = self::decodeText(isset($row['business_note']) ? $row['business_note'] : '');
		if ($businessNote === '') {
			$businessNote = $address;
		}
		$created = '';
		if (!empty($row['createdtime'])) {
			$ts = strtotime($row['createdtime']);
			if ($ts) {
				$created = date('c', $ts);
			}
		}
		$modified = '';
		if (!empty($row['modifiedtime'])) {
			$ts = strtotime($row['modifiedtime']);
			if ($ts) {
				$modified = date('c', $ts);
			}
		}
		$profileTouch = '';
		$lastRaw = '';
		if (!empty($row['profile_last_touch'])) {
			$lastRaw = $row['profile_last_touch'];
			$ts = strtotime($row['profile_last_touch']);
			if ($ts) {
				$profileTouch = date('c', $ts);
			}
		}
		if ($lastRaw === '' && !empty($row['modifiedtime'])) {
			$lastRaw = $row['modifiedtime'];
		}
		$receivedDate = '';
		if (!empty($row['received_date']) && $row['received_date'] !== '0000-00-00') {
			$receivedDate = (string) $row['received_date'];
		} elseif ($created !== '') {
			$receivedDate = substr($created, 0, 10);
		}
		$customerType = self::normalizeCustomerType(isset($row['customer_type']) ? $row['customer_type'] : '');
		if ($customerType === '' && !empty($row['accounttype'])) {
			$customerType = self::normalizeCustomerType($row['accounttype']);
		}
		$storedNext = self::decodeText(isset($row['next_action']) ? $row['next_action'] : '');
		$ruleMeta = self::resolveRuleNextActionMeta($tags, $lastRaw, $storedNext);
		return array(
			'id' => (string) $id,
			'crmid' => $id,
			'name' => $name,
			'phone' => $phone,
			'email' => self::decodeText(isset($row['email1']) ? $row['email1'] : ''),
			'account_no' => self::decodeText(isset($row['account_no']) ? $row['account_no'] : ''),
			'address' => $address,
			'business_note' => $businessNote,
			'franchise_status' => self::decodeText(isset($row['franchise_status']) ? $row['franchise_status'] : ''),
			'customer_type' => $customerType,
			'data_source' => self::decodeText(isset($row['data_source']) ? $row['data_source'] : ''),
			'referrer' => self::decodeText(isset($row['referrer']) ? $row['referrer'] : ''),
			'contact_status' => self::decodeText(isset($row['contact_status']) ? $row['contact_status'] : ''),
			'interaction_materials' => self::decodeText(isset($row['interaction_materials']) ? $row['interaction_materials'] : ''),
			'received_date' => $receivedDate,
			'area' => '',
			'owner' => self::getOwnerLabel(isset($row['smownerid']) ? (int) $row['smownerid'] : 0),
			'owner_id' => isset($row['smownerid']) ? (int) $row['smownerid'] : 0,
			'tags' => array_values($tags),
			'createdtime' => $created,
			'last_touch' => $profileTouch ?: ($modified ?: $created),
			'lastTouchCalls' => array(
				'calls' => array(),
				'count' => 0,
				'next_n' => 1,
				'can_add' => false,
				'max_calls' => 3,
				'hint' => '',
			),
			'next_action' => $ruleMeta['next_action'],
			'rule_id' => $ruleMeta['rule_id'],
			'rule_name' => $ruleMeta['rule_name'],
			'rule_alert_days' => isset($ruleMeta['rule_alert_days']) ? $ruleMeta['rule_alert_days'] : null,
			'rule_alert_hours' => isset($ruleMeta['rule_alert_hours']) ? $ruleMeta['rule_alert_hours'] : null,
			'rule_alert_at' => isset($ruleMeta['rule_alert_at']) ? $ruleMeta['rule_alert_at'] : null,
			'next_action_due_at' => $ruleMeta['next_action_due_at'],
			'next_action_overdue' => $ruleMeta['next_action_overdue'],
			'next_action_days_remaining' => $ruleMeta['next_action_days_remaining'],
			'next_action_days_overdue' => $ruleMeta['next_action_days_overdue'],
			'next_action_timeframe' => isset($ruleMeta['timeframe_label']) ? $ruleMeta['timeframe_label'] : '',
			'notes' => self::decodeText(isset($row['description']) ? $row['description'] : ''),
		);
	}

	protected static function getTagsForIds(array $ids, $userId = null) {
		if (empty($ids)) {
			return array();
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			"SELECT fo.object_id, t.tag
			 FROM vtiger_freetagged_objects fo
			 INNER JOIN vtiger_freetags t ON t.id = fo.tag_id
			 WHERE fo.module = ? AND fo.object_id IN (" . generateQuestionMarks($ids) . ")
			 ORDER BY fo.tagged_on ASC",
			array_merge(array(self::MODULE), $ids)
		);
		$map = array();
		if (!$res) {
			return array();
		}
		$n = $adb->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			$oid = (int) $adb->query_result($res, $i, 'object_id');
			$tag = decode_html($adb->query_result($res, $i, 'tag'));
			if (!isset($map[$oid])) {
				$map[$oid] = array();
			}
			$map[$oid][] = $tag;
		}
		return $map;
	}

	protected static function normalizeTagKey($name) {
		$name = trim(decode_html((string) $name));
		if ($name === '') {
			return '';
		}
		if (isset($name[0]) && $name[0] === '#') {
			$name = substr($name, 1);
		}
		$key = strtolower($name);
		$key = preg_replace('/[^a-z0-9_]+/', '_', $key);
		$key = trim($key, '_');
		$aliases = array(
			'gold' => 'vang',
			'silver' => 'bac',
			'bronze' => 'dong',
			'da_co_quan' => 'co_quan',
			'chua_co_quan' => 'chuan_bi_mo',
			'individual' => 'ca_nhan',
			'company' => 'cong_ty',
		);
		if (isset($aliases[$key])) {
			return $aliases[$key];
		}
		return $key;
	}

	protected static function getOwnerLabel($userId) {
		$userId = (int) $userId;
		if ($userId <= 0) {
			return '';
		}
		try {
			$user = Users_Record_Model::getInstanceById($userId, 'Users');
			$label = trim((string) $user->get('first_name') . ' ' . (string) $user->get('last_name'));
			if ($label === '') {
				$label = (string) $user->get('userlabel');
			}
			if ($label === '') {
				$label = (string) $user->get('user_name');
			}
			return decode_html($label);
		} catch (Exception $e) {
			return '';
		}
	}

	protected static function decodeText($raw) {
		$s = decode_html(trim((string) $raw));
		if ($s === '') {
			return '';
		}
		if (function_exists('mb_check_encoding') && !mb_check_encoding($s, 'UTF-8')) {
			if (function_exists('mb_convert_encoding')) {
				$converted = @mb_convert_encoding($s, 'UTF-8', 'UTF-8,ISO-8859-1,WINDOWS-1258,WINDOWS-1252');
				if (is_string($converted) && $converted !== '') {
					$s = $converted;
				}
			} else {
				$s = utf8_encode($s);
			}
		}
		if (function_exists('iconv')) {
			$clean = @iconv('UTF-8', 'UTF-8//IGNORE', $s);
			if (is_string($clean)) {
				$s = $clean;
			}
		}
		return $s;
	}
}
