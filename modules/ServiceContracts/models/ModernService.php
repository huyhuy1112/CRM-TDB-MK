<?php
/*+***********************************************************************************
 * Modern ServiceContracts (Khách chuyển nhượng) — list + affiliate AFF-xxxxxx.
 *************************************************************************************/

class ServiceContracts_ModernService {

	const MODULE = 'ServiceContracts';

	/** Whitelist tag keys (same BA buckets as Contacts / Leads list). */
	protected static $allowedTags = array(
		'moi_quen', 'da_co_quan_he', 'co_quan', 'chuan_bi_mo', 'gia_dinh',
		'chua_mqbh', 'da_tg_free', 'da_tg_fb1', 'thu_3', 'pcth', 'van_hanh', 'mkt', 'lop_khac',
		'tiem_nang', 'mua_lan_dau', 'mua_lai', 'mua_on_dinh', 'dang_cham_soc',
		'dang_tu_van', 'kh_can_nhac', 'khong_mua', 'ngung_mua',
		'nhuong_quyen', 'da_ky_quy',
		'vang', 'bac', 'dong',
	);

	public static function defaultFinanceBands() {
		return array(
			'Dưới 470 triệu',
			'470 triệu - 520 triệu',
			'520 triệu đến 700 triệu',
			'Trên 700 triệu',
			'Trên 1 tỷ',
		);
	}

	/**
	 * Map Google Sheet "TÀI CHÍNH ĐẦU TƯ" (e.g. "300 Triệu => 400 Triệu") to the 5 CRM bands.
	 * Range uses the higher number. 1 tỷ = 1000 triệu.
	 */
	public static function mapFinanceBandFromSheet($raw) {
		$raw = trim(self::decodeText($raw));
		if ($raw === '') {
			return '';
		}
		$folded = self::foldFinanceText($raw);
		foreach (self::defaultFinanceBands() as $label) {
			if (self::foldFinanceText($label) === $folded) {
				return $label;
			}
		}
		$million = self::parseFinanceMillion($raw);
		if ($million === null) {
			return '';
		}
		if ($million < 470) {
			return 'Dưới 470 triệu';
		}
		if ($million <= 520) {
			return '470 triệu - 520 triệu';
		}
		if ($million <= 700) {
			return '520 triệu đến 700 triệu';
		}
		if ($million < 1000) {
			return 'Trên 700 triệu';
		}
		return 'Trên 1 tỷ';
	}

	protected static function foldFinanceText($s) {
		$s = mb_strtolower(trim((string) $s), 'UTF-8');
		$s = strtr($s, array(
			'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
			'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
			'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
			'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
			'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
			'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
			'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
			'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
			'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
			'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
			'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
			'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
			'đ' => 'd',
		));
		$s = preg_replace('/\s+/u', ' ', $s);
		return trim((string) $s);
	}

	protected static function parseFinanceMillion($raw) {
		$s = self::foldFinanceText($raw);
		if ($s === '') {
			return null;
		}
		$values = array();
		if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*(ty|trieu|tr|ti)?/u', $s, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $hit) {
				$n = (float) str_replace(',', '.', $hit[1]);
				$unit = isset($hit[2]) ? $hit[2] : '';
				if ($unit === 'ty' || $unit === 'ti') {
					$n *= 1000;
				}
				$values[] = $n;
			}
		}
		if (empty($values)) {
			return null;
		}
		return max($values);
	}

	protected static function resolveFinanceBandFromRow(array $row) {
		$band = self::decodeText(isset($row['finance_band']) ? $row['finance_band'] : '');
		if ($band !== '') {
			return $band;
		}
		$rawForm = self::decodeJsonMap(isset($row['nq_form_raw_json']) ? $row['nq_form_raw_json'] : '');
		if (!empty($rawForm['finance'])) {
			// Bản ghi định dạng mới: Tài chính lưu riêng trong raw.
			return self::mapFinanceBandFromSheet($rawForm['finance']);
		}
		// Bản ghi cũ (chưa có khoá 'finance'): q1 từng là cột Tài chính, q2 là Mặt bằng.
		// Chỉ suy ra khi có đủ cả q1 và q2 để tránh đọc nhầm câu Mặt bằng thành tài chính.
		$q1 = isset($rawForm['q1']) ? trim((string) $rawForm['q1']) : '';
		$q2 = isset($rawForm['q2']) ? trim((string) $rawForm['q2']) : '';
		if ($q1 !== '' && $q2 !== '') {
			return self::mapFinanceBandFromSheet($q1);
		}
		return '';
	}

	/**
	 * Dữ liệu import cũ: form raw q1 = tài chính, q2 = mặt bằng.
	 * Bank mới: câu hỏi bắt đầu từ mặt bằng -> dịch form answers/raw lên 1 bậc khi đọc.
	 * Bản ghi định dạng mới (raw có khoá 'finance') giữ nguyên, không dịch.
	 *
	 * @param array $formAnswers
	 * @param array $formRaw
	 * @return array{0:array,1:array}
	 */
	public static function normalizeTuibaoFormForVerify(array $formAnswers, array $formRaw) {
		if (isset($formRaw['finance']) && trim((string) $formRaw['finance']) !== '') {
			return array($formAnswers, $formRaw);
		}
		$q1Raw = isset($formRaw['q1']) ? trim((string) $formRaw['q1']) : '';
		$q2Raw = isset($formRaw['q2']) ? trim((string) $formRaw['q2']) : '';
		if ($q1Raw === '' || $q2Raw === '') {
			return array($formAnswers, $formRaw);
		}
		if (self::mapFinanceBandFromSheet($q1Raw) === '') {
			return array($formAnswers, $formRaw);
		}
		// q1 raw parse được thành band tài chính -> bản ghi legacy.
		$shiftedRaw = array(
			'q1' => $q2Raw,
			'q2' => isset($formRaw['q3']) ? (string) $formRaw['q3'] : '',
			'q3' => isset($formRaw['q4']) ? (string) $formRaw['q4'] : '',
			'q4' => isset($formRaw['q5']) ? (string) $formRaw['q5'] : '',
			'q5' => '',
			'finance' => $q1Raw,
		);
		foreach ($shiftedRaw as $k => $v) {
			if ($v === '' && $k !== 'finance') {
				unset($shiftedRaw[$k]);
			}
		}
		$shiftedAnswers = array(
			'q1' => isset($formAnswers['q2']) ? $formAnswers['q2'] : '',
			'q2' => isset($formAnswers['q3']) ? $formAnswers['q3'] : '',
			'q3' => isset($formAnswers['q4']) ? $formAnswers['q4'] : '',
			'q4' => isset($formAnswers['q5']) ? $formAnswers['q5'] : '',
			'q5' => '',
		);
		foreach ($shiftedAnswers as $k => $v) {
			if ($v === '') {
				unset($shiftedAnswers[$k]);
			}
		}
		// Rematch theo bank mới nếu thiếu code sau khi dịch.
		if (empty($shiftedAnswers['q1']) && !empty($shiftedRaw['q1'])) {
			try {
				require_once 'modules/Leads/models/SalesVerifyService.php';
				$shiftedAnswers = Leads_SalesVerifyService::matchFormAnswersForBank($shiftedRaw, 'tuibao');
			} catch (Exception $ignore) {
				// keep shifted answers
			}
		}
		return array($shiftedAnswers, $shiftedRaw);
	}

	public static function rememberCatalogLabel($fieldKey, $label) {
		$label = trim((string) $label);
		if ($label === '' || $fieldKey === '') {
			return;
		}
		try {
			require_once 'modules/Vtiger/helpers/SalesFieldCatalogHelper.php';
			Vtiger_SalesFieldCatalog_Helper::add($fieldKey, $label);
		} catch (Exception $ignore) {
			// catalog is best-effort
		}
	}

	/** Picklists — DATA KHÁCH HÀNG NHƯỢNG QUYỀN spreadsheet. */
	public static function franchisePicklists() {
		return array(
			'franchise_status' => array(
				'Quan Tâm/Tham Khảo',
				'Không đủ tài chính',
				'Đã Kí Quỹ',
				'Đang chăm sóc',
				'Chuyển sang TDB',
			),
			'data_source' => array(
				// BA: nguồn = kênh (Website/Zalo/Facebook/TikTok) hoặc tự động "Được giới thiệu" khi nhập mã.
				'Website',
				'Zalo',
				'Facebook',
				'TikTok',
				'Được giới thiệu',
				'KiotViet Túi Bao',
			),
			'contact_status' => array(
				'Chưa gọi',
				'Đã gọi/Đã tư vấn',
				'Đã gửi tư vấn',
				'Chưa liên hệ được',
				'Thuê bao/Sai số',
				'Thuê bao',
				'Gọi lại sau',
				'Ngưng chăm sóc',
				'Ko nghe Máy Lần 1',
				'Ko nghe Máy Lần 2',
				'Ko nghe Máy Lần 3',
			),
			'interaction' => array(
				'Chưa liên hệ',
				'Đang liên hệ',
				'Đã liên hệ',
				'Không nghe máy',
				'Thuê bao',
				'Hẹn gọi lại',
				'Đã chốt',
			),
		);
	}

	public static function installSchema(PearDatabase $adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery("CREATE TABLE IF NOT EXISTS bace_sc_profile (
			servicecontractsid INT(19) NOT NULL,
			affiliate_code VARCHAR(32) DEFAULT NULL,
			phone VARCHAR(64) DEFAULT NULL,
			email VARCHAR(128) DEFAULT NULL,
			cccd VARCHAR(32) DEFAULT NULL,
			segment VARCHAR(64) DEFAULT NULL,
			district VARCHAR(128) DEFAULT NULL,
			address_line VARCHAR(255) DEFAULT NULL,
			area VARCHAR(255) DEFAULT NULL,
			sc_value DECIMAL(18,2) DEFAULT 0,
			last_touch DATETIME DEFAULT NULL,
			next_action VARCHAR(255) DEFAULT NULL,
			customer_type VARCHAR(32) DEFAULT NULL,
			received_date DATE DEFAULT NULL,
			business_note TEXT,
			franchise_status VARCHAR(128) DEFAULT NULL,
			fanpage VARCHAR(128) DEFAULT NULL,
			data_source VARCHAR(128) DEFAULT NULL,
			referrer VARCHAR(255) DEFAULT NULL,
			contact_status VARCHAR(128) DEFAULT NULL,
			interaction_1 TEXT,
			interaction_2 TEXT,
			interaction_3 TEXT,
			interaction_materials TEXT,
			is_modern TINYINT(1) DEFAULT 1,
			created_at DATETIME DEFAULT NULL,
			modified_at DATETIME DEFAULT NULL,
			PRIMARY KEY (servicecontractsid),
			UNIQUE KEY uniq_affiliate_code (affiliate_code),
			KEY idx_last_touch (last_touch)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8", array());

		self::ensureFranchiseColumns($adb);

		// Lịch sử thay đổi người giới thiệu (mỗi lần đổi mã trong 7 ngày ghi 1 dòng).
		$adb->pquery("CREATE TABLE IF NOT EXISTS bace_sc_referral_history (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			servicecontractsid INT UNSIGNED NOT NULL,
			old_code VARCHAR(64) DEFAULT NULL,
			old_name VARCHAR(255) DEFAULT NULL,
			new_code VARCHAR(64) DEFAULT NULL,
			new_name VARCHAR(255) DEFAULT NULL,
			changed_by INT UNSIGNED NOT NULL DEFAULT 0,
			changed_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY idx_sc (servicecontractsid)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", array());

		self::migrateReferralAssignedAt($adb);

		$adb->pquery("CREATE TABLE IF NOT EXISTS bace_sc_segments (
			id INT(11) NOT NULL AUTO_INCREMENT,
			userid INT(11) NOT NULL,
			name VARCHAR(128) NOT NULL,
			filters_json TEXT NOT NULL,
			created_at DATETIME DEFAULT NULL,
			PRIMARY KEY (id),
			KEY idx_user (userid)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8", array());
	}

	/** ALTER existing installs to add franchise spreadsheet columns. */
	protected static function ensureFranchiseColumns(PearDatabase $adb) {
		$cols = array(
			'received_date' => 'DATE DEFAULT NULL',
			'business_note' => 'TEXT',
			'franchise_status' => 'VARCHAR(128) DEFAULT NULL',
			'fanpage' => 'VARCHAR(128) DEFAULT NULL',
			'data_source' => 'VARCHAR(128) DEFAULT NULL',
			'referrer' => 'VARCHAR(255) DEFAULT NULL',
			'contact_status' => 'VARCHAR(128) DEFAULT NULL',
			'interaction_1' => 'TEXT',
			'interaction_2' => 'TEXT',
			'interaction_3' => 'TEXT',
			'interaction_materials' => 'TEXT',
			'referral_code' => 'VARCHAR(64) DEFAULT NULL',
			'referral_tier_name' => 'VARCHAR(100) DEFAULT NULL',
			'referral_reward_amount' => 'DECIMAL(18,2) DEFAULT NULL',
			/** Mốc bắt đầu chạy thời hạn 7 ngày cho phép đổi người giới thiệu. */
			'referral_assigned_at' => 'DATETIME DEFAULT NULL',
			/** Lần đổi người giới thiệu gần nhất. */
			'referral_updated_at' => 'DATETIME DEFAULT NULL',
			'registration_date' => 'DATE DEFAULT NULL',
			'duplicate_check_result' => 'VARCHAR(64) DEFAULT NULL',
			'retention_expires_at' => 'DATE DEFAULT NULL',
			'sale_owner' => 'VARCHAR(255) DEFAULT NULL',
			'customer_status' => 'VARCHAR(128) DEFAULT NULL',
			'contract_signed_date' => 'DATE DEFAULT NULL',
			'store_count' => 'INT(11) DEFAULT NULL',
			'payment_condition' => 'VARCHAR(255) DEFAULT NULL',
			'payment_date' => 'DATE DEFAULT NULL',
			/** Hạng A/B/C/D của chính khách này — dùng khi người khác nhập mã AFF của họ. */
			'affiliate_tier_prefix' => "CHAR(1) DEFAULT 'D'",
			'affiliate_visible' => 'TINYINT(1) NOT NULL DEFAULT 1',
			'nq_r1_miss' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
			'nq_r1_bad' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
			'nq_r1_callback' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
			'nq_r1_stopped' => 'TINYINT(1) NOT NULL DEFAULT 0',
			'nq_callback_at' => 'DATETIME DEFAULT NULL',
			'nq_form_json' => 'TEXT NULL',
			'nq_form_raw_json' => 'TEXT NULL',
			'nq_verify_json' => 'TEXT NULL',
			'nq_verified_at' => 'DATETIME NULL',
			'nq_verified_by' => 'INT(19) NULL',
			'finance_band' => 'VARCHAR(191) DEFAULT NULL',
		);
		foreach ($cols as $name => $def) {
			$check = $adb->pquery("SHOW COLUMNS FROM bace_sc_profile LIKE ?", array($name));
			if ($check && $adb->num_rows($check) > 0) {
				continue;
			}
			$adb->pquery("ALTER TABLE bace_sc_profile ADD COLUMN `{$name}` {$def}", array());
		}
		// Backfill hạng AFF mặc định Standard (D).
		try {
			$adb->pquery(
				"UPDATE bace_sc_profile SET affiliate_tier_prefix = 'D'
				 WHERE affiliate_tier_prefix IS NULL OR affiliate_tier_prefix = ''",
				array()
			);
		} catch (Exception $e) {
			// column may not exist yet on older DB mid-migration
		}
	}

	/**
	 * Migrate 1 lần: ghim mốc "gán người giới thiệu" cho các khách đã có mã từ trước.
	 *
	 * Vì sao ghim cố định (không fallback động):
	 *  - `modified_at` bị đổi mỗi lần lưu bất kỳ field nào → nếu đọc động thì timer
	 *    7 ngày sẽ reset liên tục và ô không bao giờ khoá.
	 *  - Dùng COALESCE(modified_at, created_at, NOW()) → khách cũ đã có mã thì mốc là
	 *    lần sửa cuối → sau 7 ngày sẽ khoá (an toàn cho tranh chấp tiền thưởng).
	 *
	 * Query này idempotent: chỉ set cho row có mã mà referral_assigned_at IS NULL.
	 */
	protected static function migrateReferralAssignedAt(PearDatabase $adb) {
		try {
			$adb->pquery(
				"UPDATE bace_sc_profile
				 SET referral_assigned_at = COALESCE(modified_at, created_at, NOW())
				 WHERE referral_code IS NOT NULL AND referral_code <> ''
				   AND referral_assigned_at IS NULL"
			);
		} catch (Exception $e) {
			// column may not exist yet on older DB mid-migration
		}
	}

	public static function isInstalled(PearDatabase $adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$res = $adb->pquery("SHOW TABLES LIKE ?", array('bace_sc_profile'));
		return ($res && $adb->num_rows($res) > 0);
	}

	/**
	 * Ensure profile row exists WITHOUT auto-generating affiliate code.
	 * AFF code is created only via generateAffiliateCode() (explicit button).
	 */
	public static function ensureProfileRow($contractId) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			return false;
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);

		$res = $adb->pquery(
			'SELECT servicecontractsid FROM bace_sc_profile WHERE servicecontractsid = ?',
			array($contractId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			return true;
		}

		$now = date('Y-m-d H:i:s');
		$adb->pquery(
			'INSERT INTO bace_sc_profile (servicecontractsid, affiliate_code, affiliate_tier_prefix, last_touch, is_modern, created_at, modified_at)
			 VALUES (?, NULL, ?, ?, 1, ?, ?)',
			array($contractId, 'D', $now, $now, $now)
		);
		return true;
	}

	/**
	 * Read existing affiliate code (empty if not created yet). Does NOT auto-generate.
	 * @return string
	 */
	public static function getAffiliateCode($contractId) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			return '';
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$res = $adb->pquery(
			'SELECT affiliate_code FROM bace_sc_profile WHERE servicecontractsid = ?',
			array($contractId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			return trim((string) $adb->query_result($res, 0, 'affiliate_code'));
		}
		return '';
	}

	/**
	 * Build affiliate/referral code (mã giới thiệu) for a customer.
	 * Format: [TierLetter][10-digit-phone] e.g. A0906345551
	 * @return string empty if phone/tier invalid
	 */
	protected static function buildAffiliateCode($tierPrefix, $phone) {
		$tierPrefix = strtoupper(trim((string) $tierPrefix));
		if ($tierPrefix === '' || !preg_match('/^[A-D]$/', $tierPrefix)) {
			return '';
		}
		$digits = self::normalizePhoneDigits($phone);
		if ($digits === '') {
			return '';
		}
		$digits = substr($digits, 0, 10);
		if (strlen($digits) !== 10) {
			return '';
		}
		return $tierPrefix . $digits;
	}

	/**
	 * Explicitly generate/store affiliate code for a customer (lazy minting).
	 * If code already exists and matches current phone, return it.
	 * @return string affiliate code
	 */
	public static function generateAffiliateCode($contractId) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)
			&& !Users_Privileges_Model::isPermitted(self::MODULE, 'CreateView')) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		// DetailView alone is not enough to mint codes
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}

		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($contractId);

		$now = date('Y-m-d H:i:s');
		$res = $adb->pquery(
			'SELECT affiliate_code, affiliate_tier_prefix, phone FROM bace_sc_profile WHERE servicecontractsid = ?',
			array($contractId)
		);
		if (!$res || $adb->num_rows($res) <= 0) {
			throw new Exception('Record not found.');
		}
		$existing = trim((string) $adb->query_result($res, 0, 'affiliate_code'));
		$tierPrefix = strtoupper(trim((string) $adb->query_result($res, 0, 'affiliate_tier_prefix')));
		if ($tierPrefix === '' || !preg_match('/^[A-D]$/', $tierPrefix)) {
			$tierPrefix = 'D';
		}
		$phone = (string) $adb->query_result($res, 0, 'phone');
		$computed = self::buildAffiliateCode($tierPrefix, $phone);
		if ($computed === '') {
			throw new Exception('Thiếu SĐT 10 số hợp lệ để tạo mã giới thiệu.');
		}

		if ($existing !== '' && strcasecmp($existing, $computed) === 0) {
			return strtoupper($computed);
		}

		$adb->pquery(
			'UPDATE bace_sc_profile SET affiliate_code = ?, modified_at = ? WHERE servicecontractsid = ?',
			array($computed, $now, $contractId)
		);

		return strtoupper($computed);
	}

	/**
	 * Toggle AFF: ON = tạo/hiện mã; OFF = xóa mã khỏi DB (mint lại khi bật).
	 */
	public static function setAffiliateVisible($contractId, $visible) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($contractId);
		$flag = $visible ? 1 : 0;
		$now = date('Y-m-d H:i:s');
		$code = '';

		if ($flag === 1) {
			$code = self::generateAffiliateCode($contractId);
			$adb->pquery(
				'UPDATE bace_sc_profile SET affiliate_visible = 1, modified_at = ? WHERE servicecontractsid = ?',
				array($now, $contractId)
			);
		} else {
			$adb->pquery(
				'UPDATE bace_sc_profile SET affiliate_code = NULL, affiliate_visible = 0, modified_at = ? WHERE servicecontractsid = ?',
				array($now, $contractId)
			);
			$code = '';
		}

		$contract = self::getFranchise($contractId);
		return array(
			'success' => true,
			'affiliate_code' => $code,
			'affiliate_visible' => $flag,
			'contract' => $contract,
		);
	}

	public static function isAffiliateVisible($contractId) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			return false;
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$res = $adb->pquery(
			'SELECT affiliate_visible, affiliate_code FROM bace_sc_profile WHERE servicecontractsid = ?',
			array($contractId)
		);
		if (!$res || $adb->num_rows($res) <= 0) {
			return false;
		}
		$code = trim((string) $adb->query_result($res, 0, 'affiliate_code'));
		$vis = $adb->query_result($res, 0, 'affiliate_visible');
		if ($vis === null || $vis === '') {
			$vis = 1;
		}
		return $code !== '' && (int) $vis !== 0;
	}

	/**
	 * @deprecated Prefer ensureProfileRow + generateAffiliateCode.
	 * Kept for safety: only creates profile row, never auto-mints AFF codes.
	 * @return string existing code or empty
	 */
	public static function ensureAffiliateCode($contractId) {
		self::ensureProfileRow($contractId);
		return self::getAffiliateCode($contractId);
	}

	/**
	 * @param PearDatabase $adb
	 * @param int $offset skip codes already claimed in this run
	 */
	protected static function nextAffiliateCode(PearDatabase $adb, $offset = 0) {
		$max = 0;
		$res = $adb->pquery(
			"SELECT affiliate_code FROM bace_sc_profile WHERE affiliate_code LIKE 'AFF-%'",
			array()
		);
		if ($res) {
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$code = (string) $adb->query_result($res, $i, 'affiliate_code');
				if (preg_match('/^AFF-(\d+)$/i', $code, $m)) {
					$num = (int) $m[1];
					if ($num > $max) {
						$max = $num;
					}
				}
			}
		}
		$next = $max + 1 + max(0, (int) $offset);
		return 'AFF-' . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
	}

	/** Backfill empty profile rows for alive ServiceContracts (no AFF auto-mint). */
	public static function ensureProfilesForAlive() {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$res = $adb->pquery(
			"SELECT sc.servicecontractsid
			 FROM vtiger_servicecontracts sc
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = sc.servicecontractsid AND ce.deleted = 0
			 LEFT JOIN bace_sc_profile p ON p.servicecontractsid = sc.servicecontractsid
			 WHERE p.servicecontractsid IS NULL",
			array()
		);
		if (!$res) {
			return;
		}
		$n = $adb->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			self::ensureProfileRow((int) $adb->query_result($res, $i, 'servicecontractsid'));
		}
	}

	public static function listContracts($userId = null) {
		global $current_user;
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfilesForAlive();

		$sql = "SELECT sc.servicecontractsid, sc.subject, sc.contract_no, sc.contract_status, sc.contract_type,
				sc.priority, sc.sc_related_to, sc.start_date, sc.end_date,
				p.affiliate_code, p.affiliate_visible, p.phone, p.email, p.cccd, p.segment, p.district, p.address_line, p.area,
				p.sc_value, p.last_touch, p.next_action, p.customer_type, p.finance_band,
				p.received_date, p.business_note, p.franchise_status, p.fanpage, p.data_source, p.referrer,
				p.referral_code, p.contact_status, p.interaction_1, p.interaction_2, p.interaction_3, p.interaction_materials,
				p.nq_form_json, p.nq_form_raw_json, p.nq_verify_json, p.nq_verified_at,
				ce.smownerid, ce.createdtime, ce.modifiedtime, ce.description,
				acc.accountname
			FROM vtiger_servicecontracts sc
			INNER JOIN vtiger_crmentity ce ON ce.crmid = sc.servicecontractsid AND ce.deleted = 0
			LEFT JOIN bace_sc_profile p ON p.servicecontractsid = sc.servicecontractsid
			LEFT JOIN vtiger_account acc ON acc.accountid = sc.sc_related_to
			ORDER BY ce.createdtime DESC, sc.servicecontractsid DESC";
		$res = $adb->pquery($sql, array());
		$rows = array();
		$ids = array();
		for ($i = 0; $i < $adb->num_rows($res); $i++) {
			$row = $adb->query_result_rowdata($res, $i);
			$ids[] = (int) $row['servicecontractsid'];
			$rows[] = $row;
		}
		$tagsById = self::getTagsForIds($ids, $userId);
		$ltById = self::getLastTouchSummariesForIds($ids);
		$lockById = self::referralLockStates($ids);
		$out = array();
		foreach ($rows as $row) {
			$id = (int) $row['servicecontractsid'];
			$tags = isset($tagsById[$id]) ? $tagsById[$id] : array();
			$item = self::composeCacheRow($row, $tags);
			$item['referral_lock'] = isset($lockById[$id]) ? $lockById[$id] : array(
				'has_code' => false,
				'assigned_at' => '',
				'updated_at' => '',
				'editable' => true,
				'locked' => false,
				'days_left' => self::REFERRAL_EDIT_DAYS,
				'days_total' => self::REFERRAL_EDIT_DAYS,
				'deadline' => '',
			);
			$item['lastTouchCalls'] = isset($ltById[$id]) ? $ltById[$id] : array(
				'calls' => array(),
				'count' => 0,
				'next_n' => 1,
				'can_add' => true,
				'max_calls' => 3,
				'hint' => '',
			);
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * @param int[] $ids
	 * @return array<int,array>
	 */
	protected static function getLastTouchSummariesForIds(array $ids) {
		$out = array();
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (!$ids) {
			return $out;
		}
		try {
			require_once 'modules/ServiceContracts/models/LastTouchCallService.php';
			ServiceContracts_LastTouchCallService::ensureSchema();
		} catch (Exception $e) {
			return $out;
		}
		$adb = PearDatabase::getInstance();
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$res = $adb->pquery(
			"SELECT servicecontractsid, call_n, called_at, result_label, note
			 FROM bace_sc_last_touch_call
			 WHERE servicecontractsid IN ($placeholders)
			 ORDER BY servicecontractsid ASC, call_n ASC",
			$ids
		);
		$r1ById = array();
		$r1res = $adb->pquery(
			"SELECT servicecontractsid, nq_r1_miss AS miss, nq_r1_bad AS bad, nq_r1_callback AS callback, nq_r1_stopped AS stopped
			 FROM bace_sc_profile WHERE servicecontractsid IN ($placeholders)",
			$ids
		);
		$byId = array();
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$id = (int) $row['servicecontractsid'];
				if (!isset($byId[$id])) {
					$byId[$id] = array();
				}
				$n = (int) $row['call_n'];
				$calledAt = (string) $row['called_at'];
				$result = decode_html((string) $row['result_label']);
				$note = trim(decode_html((string) $row['note']));
				$byId[$id][] = array(
					'n' => $n,
					'called_at' => $calledAt,
					'called_at_label' => ServiceContracts_LastTouchCallService::formatStamp($calledAt),
					'result' => $result,
					'note' => $note,
					'label' => ServiceContracts_LastTouchCallService::formatLogLine($n, $calledAt, $result, $note),
				);
			}
		}
		if ($r1res) {
			while ($row = $adb->fetchByAssoc($r1res)) {
				$r1ById[(int) $row['servicecontractsid']] = array(
					'miss' => (int) $row['miss'],
					'bad' => (int) $row['bad'],
					'callback' => (int) $row['callback'],
					'stopped' => (int) $row['stopped'],
				);
			}
		}
		foreach ($ids as $id) {
			$calls = isset($byId[$id]) ? $byId[$id] : array();
			$stored = isset($r1ById[$id]) ? $r1ById[$id] : array('miss' => 0, 'bad' => 0, 'callback' => 0, 'stopped' => 0);
			$out[$id] = ServiceContracts_LastTouchCallService::summaryFromCalls($calls, $stored);
		}
		return $out;
	}

	protected static function composeCacheRow(array $row, array $tags) {
		$id = (int) $row['servicecontractsid'];
		$name = self::decodeText(isset($row['subject']) ? $row['subject'] : '');
		if ($name === '' || $name === '--') {
			$contractNo = self::decodeText(isset($row['contract_no']) ? $row['contract_no'] : '');
			$name = $contractNo !== '' ? $contractNo : ('#' . $id);
		}
		$ownerName = self::getOwnerLabel((int) $row['smownerid']);
		$lastRaw = !empty($row['last_touch']) ? $row['last_touch'] : (isset($row['modifiedtime']) ? $row['modifiedtime'] : '');
		$lastTouch = $lastRaw ? date('c', strtotime($lastRaw)) : date('c');
		$createdTime = '';
		if (!empty($row['createdtime'])) {
			$ts = strtotime($row['createdtime']);
			if ($ts) {
				$createdTime = date('c', $ts);
			}
		}
		$storedNext = self::decodeText(isset($row['next_action']) ? $row['next_action'] : '');
		$ruleMeta = self::resolveRuleNextActionMeta($tags, $lastRaw, $storedNext);
		$affiliate = self::decodeText(isset($row['affiliate_code']) ? $row['affiliate_code'] : '');
		$account = self::decodeText(isset($row['accountname']) ? $row['accountname'] : '');
		if ($account === '-' || $account === '--') {
			$account = '';
		}
		$phone = self::decodeText(isset($row['phone']) ? $row['phone'] : '');
		$email = self::decodeText(isset($row['email']) ? $row['email'] : '');
		$businessNote = self::decodeText(isset($row['business_note']) ? $row['business_note'] : '');
		if ($businessNote === '') {
			$businessNote = self::decodeText(isset($row['address_line']) ? $row['address_line'] : '');
		}
		$notes = self::decodeText(isset($row['description']) ? $row['description'] : '');
		if ($notes === '') {
			$notes = $businessNote;
		}
		$financeBand = self::resolveFinanceBandFromRow($row);
		$formAnswers = self::decodeJsonMap(isset($row['nq_form_json']) ? $row['nq_form_json'] : '');
		$formRaw = self::decodeJsonMap(isset($row['nq_form_raw_json']) ? $row['nq_form_raw_json'] : '');
		list($formAnswers, $formRaw) = self::normalizeTuibaoFormForVerify($formAnswers, $formRaw);
		$receivedDate = '';
		if (!empty($row['received_date']) && $row['received_date'] !== '0000-00-00') {
			$receivedDate = (string) $row['received_date'];
		}

		return array(
			'id' => (string) $id,
			'crmid' => $id,
			'name' => $name,
			'contract_no' => self::decodeText(isset($row['contract_no']) ? $row['contract_no'] : ''),
			'affiliate_code' => $affiliate,
			'affiliate_visible' => ($affiliate !== '' && (isset($row['affiliate_visible']) ? (int) $row['affiliate_visible'] : 1) !== 0) ? 1 : 0,
			'phone' => ($phone === '' || $phone === '--') ? '' : $phone,
			'email' => ($email === '' || $email === '--') ? '' : $email,
			'cccd' => self::decodeText(isset($row['cccd']) ? $row['cccd'] : ''),
			'account' => $account,
			'accountId' => !empty($row['sc_related_to']) ? (int) $row['sc_related_to'] : 0,
			'sc_related_to' => !empty($row['sc_related_to']) ? (int) $row['sc_related_to'] : 0,
			'canPromoteToAccount' => empty($row['sc_related_to']),
			'tags' => array_values($tags),
			'owner' => $ownerName,
			'value' => (float) (isset($row['sc_value']) ? $row['sc_value'] : 0),
			'last_touch' => $lastTouch,
			'createdtime' => $createdTime,
			'received_date' => $receivedDate,
			'business_note' => $businessNote,
			'finance_band' => $financeBand,
			'franchise_status' => self::decodeText(isset($row['franchise_status']) ? $row['franchise_status'] : ''),
			'data_source' => self::resolveDataSourceDisplay($row),
			'referrer' => self::decodeText(isset($row['referrer']) ? $row['referrer'] : ''),
			'referral_code' => self::decodeText(isset($row['referral_code']) ? $row['referral_code'] : ''),
			'contact_status' => self::decodeText(isset($row['contact_status']) ? $row['contact_status'] : ''),
			'interaction_1' => self::decodeText(isset($row['interaction_1']) ? $row['interaction_1'] : ''),
			'interaction_2' => self::decodeText(isset($row['interaction_2']) ? $row['interaction_2'] : ''),
			'interaction_3' => self::decodeText(isset($row['interaction_3']) ? $row['interaction_3'] : ''),
			'interaction_materials' => self::decodeText(isset($row['interaction_materials']) ? $row['interaction_materials'] : ''),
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
			'segment' => self::decodeText(isset($row['segment']) ? $row['segment'] : ''),
			'district' => self::decodeText(isset($row['district']) ? $row['district'] : ''),
			'address' => self::decodeText(isset($row['address_line']) ? $row['address_line'] : ''),
			'area' => self::decodeText(isset($row['area']) ? $row['area'] : ''),
			'customer_type' => self::decodeText(isset($row['customer_type']) ? $row['customer_type'] : ''),
			'contract_status' => self::decodeText(isset($row['contract_status']) ? $row['contract_status'] : ''),
			'contract_type' => self::decodeText(isset($row['contract_type']) ? $row['contract_type'] : ''),
			'notes' => $notes,
			'description' => $notes,
			'nq_form_answers' => $formAnswers,
			'nq_form_raw' => $formRaw,
			'nq_verify_answers' => self::decodeJsonMap(isset($row['nq_verify_json']) ? $row['nq_verify_json'] : ''),
			'nq_verified' => !empty($row['nq_verified_at']) ? 1 : 0,
		);
	}

	protected static function decodeJsonMap($raw) {
		if (is_array($raw)) {
			return $raw;
		}
		$raw = trim((string) $raw);
		if ($raw === '') {
			return array();
		}
		$data = json_decode($raw, true);
		return is_array($data) ? $data : array();
	}

	/**
	 * True when customer was introduced via Affiliate (mã GT / người giới thiệu).
	 *
	 * Lưu ý: "người giới thiệu" gõ tay KHÔNG tự động ép nguồn data thành
	 * "Được giới thiệu" — user vẫn được chọn nguồn data riêng.
	 * Chỉ khi record chưa có nguồn data nào mới coi là giới thiệu (dữ liệu cũ).
	 */
	protected static function hasAffiliateIntroduction(array $row) {
		$referralCode = self::decodeText(isset($row['referral_code']) ? $row['referral_code'] : '');
		if ($referralCode !== '' && $referralCode !== '—') {
			return true;
		}
		$dataSource = self::decodeText(isset($row['data_source']) ? $row['data_source'] : '');
		if ($dataSource !== '') {
			$dsLower = function_exists('mb_strtolower')
				? mb_strtolower($dataSource, 'UTF-8')
				: strtolower($dataSource);
			if (
				strpos($dsLower, 'giới thiệu') !== false
				|| strpos($dsLower, 'gioi thieu') !== false
				|| strpos($dsLower, 'affiliate') !== false
			) {
				return true;
			}
			// Đã có nguồn data cụ thể (Website/Zalo/Facebook/…) → giữ nguyên.
			return false;
		}
		// Chưa có nguồn data: nếu có người giới thiệu (record cũ) → coi như giới thiệu.
		$referrer = self::decodeText(isset($row['referrer']) ? $row['referrer'] : '');
		if ($referrer !== '' && $referrer !== '—' && $referrer !== '-') {
			return true;
		}
		// Legacy fanpage labels for referrals
		$fanpage = self::decodeText(isset($row['fanpage']) ? $row['fanpage'] : '');
		if ($fanpage !== '') {
			$fpLower = function_exists('mb_strtolower')
				? mb_strtolower($fanpage, 'UTF-8')
				: strtolower($fanpage);
			if (strpos($fpLower, 'giới thiệu') !== false || strpos($fpLower, 'gioi thieu') !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Nguồn data (BA):
	 * - Affiliate → "Được giới thiệu"
	 * - Không giới thiệu → giữ giá trị channel đã lưu (Website/Zalo/Facebook/TikTok)
	 */
	protected static function resolveDataSourceDisplay(array $row) {
		if (self::hasAffiliateIntroduction($row)) {
			return 'Được giới thiệu';
		}
		$ds = self::decodeText(isset($row['data_source']) ? $row['data_source'] : '');
		if ($ds === '-' || $ds === '--') {
			$ds = '';
		}
		return $ds;
	}

	/**
	 * Persist data_source from referral / explicit picklist (BA).
	 * - Có mã giới thiệu (AFF) → nguồn luôn là "Được giới thiệu".
	 * - Không có mã → lấy đúng lựa chọn của user; nếu user chưa chọn mà có gõ tay
	 *   người giới thiệu thì mặc định "Được giới thiệu" (giữ hành vi cũ).
	 */
	protected static function resolveDataSourceForSave($referralCode, $referrer, $picked) {
		$referralCode = strtoupper(trim((string) $referralCode));
		$referrer = trim((string) $referrer);
		$picked = trim((string) $picked);
		if ($referralCode !== '') {
			return 'Được giới thiệu';
		}
		$normalized = self::normalizeCatalogPick($picked, 'data_source');
		if ($normalized !== '') {
			return $normalized;
		}
		if ($referrer !== '' && $referrer !== '—' && $referrer !== '-') {
			return 'Được giới thiệu';
		}
		return '';
	}

	/**
	 * Danh sách giá trị hợp lệ của 1 picklist = picklist mặc định ∪ catalog dùng chung.
	 * Cần phần catalog để giá trị mới thêm từ dropdown ("+ Thêm giá trị") không bị mất khi lưu.
	 */
	public static function picklistAllowed($fieldKey) {
		$picklists = self::franchisePicklists();
		$out = array();
		if (isset($picklists[$fieldKey]) && is_array($picklists[$fieldKey])) {
			foreach ($picklists[$fieldKey] as $opt) {
				$out[] = $opt;
			}
		}
		foreach (self::catalogLabels($fieldKey) as $opt) {
			if (!in_array($opt, $out, true)) {
				$out[] = $opt;
			}
		}
		return $out;
	}

	/** Danh sách nhãn trong catalog dùng chung (mk_sales_field_catalog). */
	public static function catalogLabels($fieldKey) {
		$fieldKey = trim((string) $fieldKey);
		if ($fieldKey === '') {
			return array();
		}
		try {
			require_once 'modules/Vtiger/helpers/SalesFieldCatalogHelper.php';
			$out = Vtiger_SalesFieldCatalog_Helper::listLabels($fieldKey);
			return is_array($out) ? $out : array();
		} catch (Exception $e) {
			return array();
		}
	}

	/**
	 * Toàn bộ picklist của module, đã merge với catalog dùng chung.
	 * Dùng cho API "meta"/"picklists" để form Edit cũng thấy giá trị mới thêm.
	 */
	public static function picklistsWithCatalog() {
		$picklists = self::franchisePicklists();
		foreach (array_keys($picklists) as $key) {
			$merged = self::picklistAllowed($key);
			if (!empty($merged)) {
				$picklists[$key] = $merged;
			}
		}
		return $picklists;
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

	/**
	 * Load franchise Create/Edit payload (13 spreadsheet fields + AFF).
	 */
	public static function getFranchise($contractId) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'DetailView', $contractId)
			&& !Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($contractId);

		$res = $adb->pquery(
			"SELECT sc.subject, p.affiliate_code, p.affiliate_visible, p.affiliate_tier_prefix, p.phone, p.email, p.received_date, p.business_note,
				p.area, p.finance_band, p.franchise_status, p.fanpage, p.data_source, p.referrer, p.contact_status,
				p.interaction_1, p.interaction_2, p.interaction_3, p.interaction_materials,
				p.referral_code, p.referral_tier_name, p.referral_reward_amount,
				p.registration_date, p.duplicate_check_result, p.retention_expires_at,
				p.sale_owner, p.customer_status, p.contract_signed_date, p.store_count,
				p.payment_condition, p.payment_date, p.nq_form_json, p.nq_form_raw_json, p.nq_verify_json, p.nq_verified_at,
				ce.description
			 FROM vtiger_servicecontracts sc
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = sc.servicecontractsid AND ce.deleted = 0
			 LEFT JOIN bace_sc_profile p ON p.servicecontractsid = sc.servicecontractsid
			 WHERE sc.servicecontractsid = ?",
			array($contractId)
		);
		if (!$res || $adb->num_rows($res) <= 0) {
			throw new Exception('Record not found.');
		}
		$row = $adb->query_result_rowdata($res, 0);
		$received = isset($row['received_date']) ? (string) $row['received_date'] : '';
		if ($received === '0000-00-00') {
			$received = '';
		}
		$regDate = isset($row['registration_date']) ? (string) $row['registration_date'] : '';
		if ($regDate === '0000-00-00') {
			$regDate = '';
		}
		$retExp = isset($row['retention_expires_at']) ? (string) $row['retention_expires_at'] : '';
		if ($retExp === '0000-00-00') {
			$retExp = '';
		}
		$signed = isset($row['contract_signed_date']) ? (string) $row['contract_signed_date'] : '';
		if ($signed === '0000-00-00') {
			$signed = '';
		}
		$paid = isset($row['payment_date']) ? (string) $row['payment_date'] : '';
		if ($paid === '0000-00-00') {
			$paid = '';
		}
		$ownerId = 0;
		$ownerRes = $adb->pquery(
			'SELECT smownerid FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
			array($contractId)
		);
		if ($ownerRes && $adb->num_rows($ownerRes) > 0) {
			$ownerId = (int) $adb->query_result($ownerRes, 0, 'smownerid');
		}
		$tagsMap = self::getTagsForIds(array($contractId));
		$tags = isset($tagsMap[$contractId]) ? $tagsMap[$contractId] : array();
		$ownTierPrefix = isset($row['affiliate_tier_prefix']) ? strtoupper(trim((string) $row['affiliate_tier_prefix'])) : 'D';
		if ($ownTierPrefix === '' || !preg_match('/^[A-D]$/', $ownTierPrefix)) {
			$ownTierPrefix = 'D';
		}
		$ownTier = self::resolveTierByPrefix($ownTierPrefix);
		$referralCode = self::decodeText(isset($row['referral_code']) ? $row['referral_code'] : '');
		$notes = self::decodeText(isset($row['description']) ? $row['description'] : '');
		if ($notes === '') {
			$notes = self::decodeText(isset($row['business_note']) ? $row['business_note'] : '');
		}
		$nqFormAnswers = self::decodeJsonMap(isset($row['nq_form_json']) ? $row['nq_form_json'] : '');
		$nqFormRaw = self::decodeJsonMap(isset($row['nq_form_raw_json']) ? $row['nq_form_raw_json'] : '');
		list($nqFormAnswers, $nqFormRaw) = self::normalizeTuibaoFormForVerify($nqFormAnswers, $nqFormRaw);
		$affiliateCode = self::decodeText(isset($row['affiliate_code']) ? $row['affiliate_code'] : '');
		$lastTouchCalls = array(
			'calls' => array(),
			'count' => 0,
			'next_n' => 1,
			'can_add' => true,
			'max_calls' => 3,
			'hint' => '',
		);
		try {
			require_once 'modules/ServiceContracts/models/LastTouchCallService.php';
			$lastTouchCalls = ServiceContracts_LastTouchCallService::getSummary($contractId);
		} catch (Exception $e) {
			// keep defaults
		}
		return array(
			'id' => (string) $contractId,
			'crmid' => $contractId,
			'affiliate_code' => $affiliateCode,
			'affiliate_visible' => ($affiliateCode !== '' && (isset($row['affiliate_visible']) ? (int) $row['affiliate_visible'] : 1) !== 0) ? 1 : 0,
			'affiliate_tier_prefix' => $ownTierPrefix,
			'affiliate_tier_name' => $ownTier ? $ownTier['tier_name'] : '',
			'affiliate_reward_amount' => $ownTier ? (float) $ownTier['reward_amount'] : null,
			'full_name' => self::decodeText(isset($row['subject']) ? $row['subject'] : ''),
			'phone' => self::decodeText(isset($row['phone']) ? $row['phone'] : ''),
			'email' => self::decodeText(isset($row['email']) ? $row['email'] : ''),
			'received_date' => $received,
			'business_note' => self::decodeText(isset($row['business_note']) ? $row['business_note'] : ''),
			'area' => self::decodeText(isset($row['area']) ? $row['area'] : ''),
			'finance_band' => self::resolveFinanceBandFromRow($row),
			'franchise_status' => self::decodeText(isset($row['franchise_status']) ? $row['franchise_status'] : ''),
			'data_source' => self::resolveDataSourceDisplay($row),
			'referrer' => self::decodeText(isset($row['referrer']) ? $row['referrer'] : ''),
			'contact_status' => self::decodeText(isset($row['contact_status']) ? $row['contact_status'] : ''),
			'interaction_1' => self::decodeText(isset($row['interaction_1']) ? $row['interaction_1'] : ''),
			'interaction_2' => self::decodeText(isset($row['interaction_2']) ? $row['interaction_2'] : ''),
			'interaction_3' => self::decodeText(isset($row['interaction_3']) ? $row['interaction_3'] : ''),
			'interaction_materials' => self::decodeText(isset($row['interaction_materials']) ? $row['interaction_materials'] : ''),
			'referral_code' => $referralCode !== '' ? $referralCode : '',
			'referral_lock' => self::referralLockState($contractId),
			'referral_tier_name' => self::decodeText(isset($row['referral_tier_name']) ? $row['referral_tier_name'] : ''),
			'referral_reward_amount' => isset($row['referral_reward_amount']) && $row['referral_reward_amount'] !== null
				? (float) $row['referral_reward_amount'] : null,
			'registration_date' => $regDate,
			'duplicate_check_result' => self::decodeText(isset($row['duplicate_check_result']) ? $row['duplicate_check_result'] : ''),
			'retention_expires_at' => $retExp,
			'sale_owner' => self::decodeText(isset($row['sale_owner']) ? $row['sale_owner'] : ''),
			'sale_owner_id' => $ownerId > 0 ? (string) $ownerId : '',
			'contract_signed_date' => $signed,
			'store_count' => isset($row['store_count']) && $row['store_count'] !== null && $row['store_count'] !== ''
				? (int) $row['store_count'] : null,
			'payment_condition' => self::decodeText(isset($row['payment_condition']) ? $row['payment_condition'] : ''),
			'payment_date' => $paid,
			'notes' => $notes,
			'description' => $notes,
			'tags' => array_values($tags),
			'lastTouchCalls' => $lastTouchCalls,
			'nq_form_answers' => $nqFormAnswers,
			'nq_form_raw' => $nqFormRaw,
			'nq_verify_answers' => self::decodeJsonMap(isset($row['nq_verify_json']) ? $row['nq_verify_json'] : ''),
			'nq_verified' => !empty($row['nq_verified_at']) && $row['nq_verified_at'] !== '0000-00-00 00:00:00' ? 1 : 0,
			'picklists' => self::franchisePicklists(),
		);
	}

	/**
	 * Lưu đáp án xác minh Tuibao (sau cuộc gọi). Form sheet giữ nguyên.
	 */
	public static function saveTuibaoVerify($contractId, array $payload, $userId = 0) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Thiếu hồ sơ nhượng quyền.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		require_once 'modules/Leads/models/SalesVerifyService.php';
		$bank = Leads_SalesVerifyService::getTuibaoQuestionBank();
		$allowed = array();
		foreach ($bank['questions'] as $q) {
			$codes = array();
			foreach ($q['options'] as $opt) {
				$codes[$opt['code']] = true;
			}
			$allowed[$q['id']] = $codes;
		}
		$answers = array();
		$src = isset($payload['answers']) && is_array($payload['answers']) ? $payload['answers'] : $payload;
		foreach ($allowed as $qid => $codes) {
			$code = strtolower(trim((string) (isset($src[$qid]) ? $src[$qid] : '')));
			if ($code === '' || empty($codes[$code])) {
				continue;
			}
			$answers[$qid] = $code;
		}
		if (!$answers) {
			throw new Exception('Chọn ít nhất một đáp án xác minh.');
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($contractId);
		$now = date('Y-m-d H:i:s');
		$adb->pquery(
			'UPDATE bace_sc_profile SET nq_verify_json = ?, nq_verified_at = ?, nq_verified_by = ?, modified_at = ? WHERE servicecontractsid = ?',
			array(json_encode($answers, JSON_UNESCAPED_UNICODE), $now, (int) $userId, $now, $contractId)
		);
		$franchise = self::getFranchise($contractId);
		return array(
			'success' => true,
			'contract' => $franchise,
			'message' => 'Đã lưu xác minh Tuibao.',
		);
	}

	/**
	 * Create or update franchise customer from spreadsheet form.
	 * @param array $payload
	 * @param int|null $userId
	 * @return array getFranchise()-shaped result
	 */
	public static function saveFranchise(array $payload, $userId = null) {
		global $current_user;
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);

		$contractId = isset($payload['id']) ? (int) $payload['id'] : 0;
		if ($contractId <= 0 && isset($payload['record'])) {
			$contractId = (int) $payload['record'];
		}

		// Khoá người giới thiệu: đã gán mã → chỉ được ĐỔI trong REFERRAL_EDIT_DAYS ngày.
		$referralLock = self::referralLockState($contractId);
		$existingReferralCode = '';
		$existingReferrerName = '';
		$referralAssignedAt = isset($referralLock['assigned_at']) ? $referralLock['assigned_at'] : '';
		$referralUpdatedAt = isset($referralLock['updated_at']) ? $referralLock['updated_at'] : '';
		if ($contractId > 0) {
			try {
				$existing = self::getFranchise($contractId);
				$existingReferralCode = isset($existing['referral_code'])
					? strtoupper(trim((string) $existing['referral_code']))
					: '';
				$existingReferrerName = isset($existing['referrer']) ? trim((string) $existing['referrer']) : '';
			} catch (Exception $e) {
				// Khách mới hoặc chưa đọc được → coi như chưa gán mã.
			}
		}
		$incomingReferralCode = strtoupper(trim(self::decodeText(
			isset($payload['referral_code']) ? $payload['referral_code'] : ''
		)));
		// Đã khoá (quá 7 ngày): không được đổi mã, cũng không được xoá mã.
		if ($existingReferralCode !== '' && !$referralLock['editable']) {
			if ($incomingReferralCode !== '' && $incomingReferralCode !== $existingReferralCode) {
				throw new Exception('Đã quá ' . self::REFERRAL_EDIT_DAYS
					. ' ngày gán người giới thiệu — không thể thay đổi nữa.');
			}
			// Form gửi rỗng / thiếu mã → giữ nguyên mã + tên cũ (không clear).
			$payload['referral_code'] = $existingReferralCode;
			if (!isset($payload['referrer']) || trim((string) $payload['referrer']) === '') {
				$payload['referrer'] = $existingReferrerName;
			} else {
				// Tên cũng không được đổi khi đã khoá.
				$payload['referrer'] = $existingReferrerName;
			}
			$incomingReferralCode = $existingReferralCode;
		}

		$fullName = trim(self::decodeText(isset($payload['full_name']) ? $payload['full_name'] : ''));
		$phone = trim(self::decodeText(isset($payload['phone']) ? $payload['phone'] : ''));
		if ($fullName === '' || $phone === '') {
			throw new Exception('Họ tên và SĐT là bắt buộc.');
		}

		$franchiseStatus = self::normalizeCatalogPick(
			isset($payload['franchise_status']) ? $payload['franchise_status'] : '',
			'franchise_status'
		);
		// Fanpage retired — keep column cleared; Nguồn data is the channel field.
		$fanpage = '';
		$contactStatus = self::normalizeCatalogPick(
			isset($payload['contact_status']) ? $payload['contact_status'] : '',
			'contact_status'
		);
		$receivedDate = self::normalizeDate(isset($payload['received_date']) ? $payload['received_date'] : '');
		$businessNote = trim(self::decodeText(isset($payload['business_note']) ? $payload['business_note'] : ''));
		$area = trim(self::decodeText(isset($payload['area']) ? $payload['area'] : ''));
		$financeBand = trim(self::decodeText(isset($payload['finance_band']) ? $payload['finance_band'] : ''));
		if ($financeBand === '' && !empty($payload['nq_form_raw']['finance'])) {
			$financeBand = self::mapFinanceBandFromSheet($payload['nq_form_raw']['finance']);
		}
		if ($financeBand === '' && !isset($payload['nq_form_raw']['finance'])
			&& !empty($payload['nq_form_raw']['q1']) && !empty($payload['nq_form_raw']['q2'])) {
			// Legacy raw: q1 từng chứa tài chính Sheet (có kèm q2 = mặt bằng).
			$financeBand = self::mapFinanceBandFromSheet($payload['nq_form_raw']['q1']);
		}
		$description = '';
		if (array_key_exists('description', $payload)) {
			$description = trim(self::decodeText($payload['description']));
		} elseif (array_key_exists('notes', $payload)) {
			$description = trim(self::decodeText($payload['notes']));
		} elseif ($businessNote !== '') {
			$description = $businessNote;
		}
		$nqFormAnswers = array();
		if (isset($payload['nq_form_answers']) && is_array($payload['nq_form_answers'])) {
			$nqFormAnswers = $payload['nq_form_answers'];
		}
		$nqFormRaw = array();
		if (isset($payload['nq_form_raw']) && is_array($payload['nq_form_raw'])) {
			$nqFormRaw = $payload['nq_form_raw'];
		}
		$referrer = trim(self::decodeText(isset($payload['referrer']) ? $payload['referrer'] : ''));
		$interaction1 = self::normalizeInteraction(
			isset($payload['interaction_1']) ? $payload['interaction_1'] : ''
		);
		$interaction2 = self::normalizeInteraction(
			isset($payload['interaction_2']) ? $payload['interaction_2'] : ''
		);
		$interaction3 = self::normalizeInteraction(
			isset($payload['interaction_3']) ? $payload['interaction_3'] : ''
		);
		$interactionMaterials = self::normalizeInteraction(
			isset($payload['interaction_materials']) ? $payload['interaction_materials'] : ''
		);

		$email = trim(self::decodeText(isset($payload['email']) ? $payload['email'] : ''));

		$referralCode = strtoupper(trim(self::decodeText(isset($payload['referral_code']) ? $payload['referral_code'] : '')));
		$pickedDataSource = isset($payload['data_source']) ? $payload['data_source'] : '';
		// Nguồn data: có giới thiệu Affiliate → "Được giới thiệu"; không → giữ channel đã chọn
		$dataSource = self::resolveDataSourceForSave(
			$referralCode,
			$referrer,
			$pickedDataSource
		);
		$affiliateTierPrefix = strtoupper(trim(self::decodeText(
			isset($payload['affiliate_tier_prefix']) ? $payload['affiliate_tier_prefix'] : 'D'
		)));
		if ($affiliateTierPrefix === '' || !preg_match('/^[A-D]$/', $affiliateTierPrefix)) {
			$affiliateTierPrefix = 'D';
		}
		$registrationDate = self::normalizeDate(isset($payload['registration_date']) ? $payload['registration_date'] : '');
		if ($registrationDate === '') {
			$registrationDate = $receivedDate !== '' ? $receivedDate : date('Y-m-d');
		}
		$saleOwner = trim(self::decodeText(isset($payload['sale_owner']) ? $payload['sale_owner'] : ''));
		$saleOwnerId = isset($payload['sale_owner_id']) ? (int) $payload['sale_owner_id'] : 0;
		if ($saleOwnerId > 0) {
			foreach (self::listAssignableUsers() as $u) {
				if ((int) $u['id'] === $saleOwnerId) {
					$saleOwner = isset($u['label']) ? (string) $u['label'] : $saleOwner;
					break;
				}
			}
		}
		// Mirror franchise_status into customer_status column for legacy storage only.
		$customerStatus = $franchiseStatus;
		$contractSignedDate = self::normalizeDate(isset($payload['contract_signed_date']) ? $payload['contract_signed_date'] : '');
		$storeCountRaw = isset($payload['store_count']) ? $payload['store_count'] : '';
		$storeCount = ($storeCountRaw === '' || $storeCountRaw === null) ? null : (int) $storeCountRaw;
		$paymentAllowed = array('Chuyển khoản', 'Tiền mặt', 'Thẻ', 'Ví');
		$paymentCondition = self::normalizePick(
			isset($payload['payment_condition']) ? $payload['payment_condition'] : 'Chuyển khoản',
			$paymentAllowed
		);
		if ($paymentCondition === '') {
			$paymentCondition = 'Chuyển khoản';
		}
		$paymentDate = self::normalizeDate(isset($payload['payment_date']) ? $payload['payment_date'] : '');

		$resolved = self::resolveReferralTier($referralCode, $registrationDate);
		// If referral code is invalid / unmapped: do not persist referral_code/referrer and keep chosen data_source.
		// Ngoại lệ: đã khoá 7 ngày → giữ nguyên mã/tên cũ, không clear.
		if (!$resolved && $referralCode !== '') {
			if ($existingReferralCode !== '' && !$referralLock['editable']) {
				$referralCode = $existingReferralCode;
				$referrer = $existingReferrerName;
				$dataSource = self::resolveDataSourceForSave($referralCode, $referrer, $pickedDataSource);
			} else {
				// Mã thuộc module "Người giới thiệu" nhưng không hợp lệ (đã tắt / hết hạn / chưa tới hạn)
				// → báo rõ lý do thay vì xoá âm thầm, để user biết cần xử lý gì.
				$referrerCheck = self::referrerModuleStatus($referralCode, $registrationDate);
				if ($referrerCheck && $referrerCheck['status'] !== 'ok' && $referrerCheck['status'] !== 'not_found') {
					throw new Exception($referrerCheck['message'] . ' (mã ' . $referralCode . ')');
				}
				$referralCode = '';
				$referrer = '';
				$dataSource = self::resolveDataSourceForSave('', '', $pickedDataSource);
			}
		}
		$referralTierName = $resolved ? $resolved['tier_name'] : '';
		$referralReward = $resolved ? (float) $resolved['reward_amount'] : null;
		$retentionDays = $resolved ? (int) $resolved['retention_days'] : 180;
		$retentionExpires = '';
		if ($registrationDate !== '') {
			$retentionExpires = date('Y-m-d', strtotime($registrationDate . ' +' . $retentionDays . ' days'));
		}

		// Mốc 7 ngày + lịch sử đổi người giới thiệu.
		$referralChanged = false;
		if ($referralCode !== '' && $existingReferralCode !== $referralCode) {
			$referralChanged = true;
			if ($referralAssignedAt === '') {
				$referralAssignedAt = self::nowString();
			}
			$referralUpdatedAt = self::nowString();
		} elseif ($referralCode !== ''
			&& $existingReferrerName !== ''
			&& $existingReferrerName !== $referrer
		) {
			$referralChanged = true;
			$referralUpdatedAt = self::nowString();
		}

		$dupCheck = self::checkDuplicateByPhone($phone, $contractId > 0 ? $contractId : null);
		$duplicateResult = $dupCheck['result'];
		// BA: trùng còn hiệu lực bảo lưu → không cho lưu (tránh tranh chấp quyền GT / tiền thưởng).
		if (!empty($dupCheck['in_retention'])) {
			$match = isset($dupCheck['match']) ? $dupCheck['match'] : array();
			$msg = 'Trùng còn hiệu lực. Không được lưu khách mới.';
			if (!empty($match['referral_code']) || !empty($match['referrer'])) {
				$msg .= ' Người giới thiệu hiện tại: ' . (!empty($match['referral_code']) ? $match['referral_code'] : $match['referrer']) . '.';
			}
			if (!empty($match['sale_owner'])) {
				$msg .= ' Sale phụ trách: ' . $match['sale_owner'] . '.';
			}
			throw new Exception($msg);
		}

		if ($contractId > 0) {
			if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)) {
				throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
			}
			$recordModel = Vtiger_Record_Model::getInstanceById($contractId, self::MODULE);
			$recordModel->set('id', $contractId);
			$recordModel->set('mode', 'edit');
		} else {
			if (!Users_Privileges_Model::isPermitted(self::MODULE, 'CreateView')) {
				throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
			}
			$recordModel = Vtiger_Record_Model::getCleanInstance(self::MODULE);
			$recordModel->set('assigned_user_id', $saleOwnerId > 0 ? $saleOwnerId : $userId);
			$recordModel->set('contract_status', 'In Progress');
			$recordModel->set('contract_type', 'Support');
		}

		$recordModel->set('subject', $fullName);
		if ($saleOwnerId > 0) {
			$recordModel->set('assigned_user_id', $saleOwnerId);
		}
		if ($description !== '' || array_key_exists('description', $payload) || array_key_exists('notes', $payload)) {
			$recordModel->set('description', $description);
		}
		$recordModel->save();
		$contractId = (int) $recordModel->getId();
		if ($contractId <= 0) {
			throw new Exception('Không lưu được khách chuyển nhượng.');
		}

		self::ensureProfileRow($contractId);
		$now = date('Y-m-d H:i:s');

		// If affiliate_code has been minted before: keep it in sync with phone/tier changes.
		// (Lazy minting: we do NOT auto-create affiliate_code for all customers.)
		$existingAffiliateCode = self::getAffiliateCode($contractId);
		$computedAffiliateCode = self::buildAffiliateCode($affiliateTierPrefix, $phone);
		if ($existingAffiliateCode !== '' && strcasecmp($existingAffiliateCode, $computedAffiliateCode) !== 0) {
			$adb->pquery(
				'UPDATE bace_sc_profile SET affiliate_code = ?, modified_at = ? WHERE servicecontractsid = ?',
				array($computedAffiliateCode !== '' ? $computedAffiliateCode : null, $now, $contractId)
			);
		}

		$receivedSql = $receivedDate !== '' ? $receivedDate : null;
		$regSql = $registrationDate !== '' ? $registrationDate : null;
		$retSql = $retentionExpires !== '' ? $retentionExpires : null;
		$signedSql = $contractSignedDate !== '' ? $contractSignedDate : null;
		$paidSql = $paymentDate !== '' ? $paymentDate : null;
		$nqFormJson = $nqFormAnswers ? json_encode($nqFormAnswers, JSON_UNESCAPED_UNICODE) : null;
		$nqFormRawJson = $nqFormRaw ? json_encode($nqFormRaw, JSON_UNESCAPED_UNICODE) : null;
		$adb->pquery(
			'UPDATE bace_sc_profile SET
				phone = ?,
				email = ?,
				received_date = ?,
				business_note = ?,
				area = ?,
				finance_band = ?,
				franchise_status = ?,
				fanpage = ?,
				data_source = ?,
				referrer = ?,
				contact_status = ?,
				interaction_1 = ?,
				interaction_2 = ?,
				interaction_3 = ?,
				interaction_materials = ?,
				address_line = ?,
				referral_code = ?,
				referral_tier_name = ?,
				referral_reward_amount = ?,
				referral_assigned_at = ?,
				referral_updated_at = ?,
				registration_date = ?,
				duplicate_check_result = ?,
				retention_expires_at = ?,
				sale_owner = ?,
				customer_status = ?,
				contract_signed_date = ?,
				store_count = ?,
				payment_condition = ?,
				payment_date = ?,
				affiliate_tier_prefix = ?,
				nq_form_json = COALESCE(?, nq_form_json),
				nq_form_raw_json = COALESCE(?, nq_form_raw_json),
				last_touch = COALESCE(last_touch, ?),
				modified_at = ?,
				is_modern = 1
			 WHERE servicecontractsid = ?',
			array(
				$phone,
				$email !== '' ? $email : null,
				$receivedSql,
				$businessNote,
				$area !== '' ? $area : null,
				$financeBand !== '' ? $financeBand : null,
				$franchiseStatus,
				$fanpage,
				$dataSource,
				$referrer,
				$contactStatus,
				$interaction1,
				$interaction2,
				$interaction3,
				$interactionMaterials,
				$businessNote,
				$referralCode !== '' ? $referralCode : null,
				$referralTierName !== '' ? $referralTierName : null,
				$referralReward,
				$referralAssignedAt !== '' ? $referralAssignedAt : null,
				$referralUpdatedAt !== '' ? $referralUpdatedAt : null,
				$regSql,
				$duplicateResult,
				$retSql,
				$saleOwner !== '' ? $saleOwner : null,
				$customerStatus !== '' ? $customerStatus : null,
				$signedSql,
				$storeCount,
				$paymentCondition !== '' ? $paymentCondition : null,
				$paidSql,
				$affiliateTierPrefix,
				$nqFormJson,
				$nqFormRawJson,
				$now,
				$now,
				$contractId,
			)
		);

		if (isset($payload['tags']) && is_array($payload['tags'])) {
						self::saveTags($contractId, $payload['tags'], $userId, !empty($payload['tags_custom']));
		}
		if ($referralChanged) {
			self::logReferralChange(
				$contractId,
				$existingReferralCode,
				$existingReferrerName,
				$referralCode,
				$referrer,
				$userId
			);
		}
		if ($area !== '') {
			self::rememberCatalogLabel('franchise_area', $area);
		}
		if ($franchiseStatus !== '') {
			self::rememberCatalogLabel('franchise_status', $franchiseStatus);
		}
		if ($dataSource !== '') {
			self::rememberCatalogLabel('data_source', $dataSource);
		}

		return self::getFranchise($contractId);
	}

	/**
	 * Resolve referral code via Tag Rule Engine (AFF-###### → hạng của khách đó).
	 * @return array|null
	 */
	public static function resolveReferralTier($code, $asOfDate = null) {
		$code = trim((string) $code);
		if ($code === '') {
			return null;
		}
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$svc = HelpDesk_TagRuleEngineService::getInstance();
			return $svc->resolveAffiliateReward($code, $asOfDate);
		} catch (Exception $e) {
			return null;
		}
	}

	/**
	 * Trạng thái mã trong module "Người giới thiệu" (mk_referrers).
	 * Dùng để báo lý do cụ thể khi mã bị từ chối (đã tắt / chưa tới hạn / hết hạn).
	 * @return array|null array{row,status,message} hoặc null nếu mã không thuộc module này
	 */
	public static function referrerModuleStatus($code, $asOfDate = null) {
		$code = strtoupper(trim((string) $code));
		if ($code === '') {
			return null;
		}
		try {
			require_once 'modules/ServiceContracts/models/ReferrerService.php';
			return ServiceContracts_ReferrerService::checkCode($code, $asOfDate);
		} catch (Exception $e) {
			return null;
		}
	}

	/** Resolve Rule tier by single-letter prefix A–D. */
	public static function resolveTierByPrefix($prefix, $asOfDate = null) {
		$prefix = strtoupper(trim((string) $prefix));
		if ($prefix === '' || !preg_match('/^[A-D]$/', $prefix)) {
			return null;
		}
		$asOf = $asOfDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $asOfDate) ? (string) $asOfDate : date('Y-m-d');
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			// Ensure mk_affiliate_reward_tiers exists + seeded (best-effort).
			HelpDesk_TagRuleEngineService::getInstance();
		} catch (Exception $e) {
			return null;
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$res = $adb->pquery(
			'SELECT tier_name, reward_amount, retention_days
			 FROM mk_affiliate_reward_tiers
			 WHERE prefix = ? AND status = ? AND effective_from <= ?
			 ORDER BY effective_from DESC
			 LIMIT 1',
			array($prefix, 'active', $asOf)
		);
		if (!$res || $adb->num_rows($res) <= 0) {
			return null;
		}
		$row = $adb->fetchByAssoc($res);
		if (!$row) {
			return null;
		}
		return array(
			'tier_name' => isset($row['tier_name']) ? decode_html((string) $row['tier_name']) : '',
			'reward_amount' => isset($row['reward_amount']) ? (float) $row['reward_amount'] : 0,
			'retention_days' => isset($row['retention_days']) ? (int) $row['retention_days'] : 180,
		);
	}

	/**
	 * Danh sách mã AFF có thể chọn làm người giới thiệu (+ hạng/tiền thưởng theo Rule).
	 * @param int|null $excludeId
	 * @return array
	 */
	public static function listReferrerOptions($excludeId = null) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$sql = "SELECT p.servicecontractsid, p.affiliate_code, p.affiliate_tier_prefix, p.phone, p.email, p.sale_owner, sc.subject
			FROM bace_sc_profile p
			INNER JOIN vtiger_crmentity ce ON ce.crmid = p.servicecontractsid AND ce.deleted = 0
			INNER JOIN vtiger_servicecontracts sc ON sc.servicecontractsid = p.servicecontractsid
			WHERE p.phone IS NOT NULL AND p.phone <> ''";
		$params = array();
		if ($excludeId) {
			$sql .= ' AND p.servicecontractsid <> ?';
			$params[] = (int) $excludeId;
		}
		$sql .= ' ORDER BY p.affiliate_tier_prefix ASC, p.phone ASC';
		$res = $adb->pquery($sql, $params);
		$out = array();
		if (!$res) {
			return $out;
		}
		$n = $adb->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			$row = $adb->query_result_rowdata($res, $i);
			$prefix = isset($row['affiliate_tier_prefix']) ? strtoupper(trim((string) $row['affiliate_tier_prefix'])) : 'D';
			if ($prefix === '' || !preg_match('/^[A-D]$/', $prefix)) {
				$prefix = 'D';
			}
			$phoneDigits = self::normalizePhoneDigits(isset($row['phone']) ? $row['phone'] : '');
			$phoneDigits = substr($phoneDigits, 0, 10);
			if (strlen($phoneDigits) !== 10) {
				continue;
			}
			$code = self::buildAffiliateCode($prefix, $phoneDigits);
			if ($code === '') {
				continue;
			}
			$tier = self::resolveTierByPrefix($prefix);
			$out[] = array(
				'id' => (string) ((int) $row['servicecontractsid']),
				'affiliate_code' => $code,
				'full_name' => self::decodeText(isset($row['subject']) ? $row['subject'] : ''),
				'phone' => self::decodeText(isset($row['phone']) ? $row['phone'] : ''),
				'email' => self::decodeText(isset($row['email']) ? $row['email'] : ''),
				'sale_owner' => self::decodeText(isset($row['sale_owner']) ? $row['sale_owner'] : ''),
				'affiliate_tier_prefix' => $prefix,
				'tier_name' => $tier ? $tier['tier_name'] : '',
				'reward_amount' => $tier ? (float) $tier['reward_amount'] : null,
				'retention_days' => $tier ? (int) $tier['retention_days'] : 180,
				// Spec: filter người giới thiệu ưu tiên hiển thị tên (không ép luôn phải kèm mã).
				'label' => self::decodeText(isset($row['subject']) ? $row['subject'] : '') ?: $code,
			);
		}
		// Gộp thêm nhóm "Người giới thiệu" (module mk_referrers) — chỉ mã đang bật và trong hạn.
		try {
			require_once 'modules/ServiceContracts/models/ReferrerService.php';
			$referrerOptions = ServiceContracts_ReferrerService::listActiveOptions();
			foreach ((array) $referrerOptions as $opt) {
				$out[] = $opt;
			}
		} catch (Exception $e) {
			// module chưa cài đặt → bỏ qua, không ảnh hưởng luồng cũ
		}
		return $out;
	}

	/* ------------------------------------------------- Người giới thiệu: tìm kiếm / khoá / lịch sử */

	/** Số ngày được phép đổi người giới thiệu sau khi gán mã đầu tiên. */
	const REFERRAL_EDIT_DAYS = 7;

	/**
	 * Tìm người giới thiệu theo tên / mã AFF / SĐT (dùng cho dropdown gợi ý).
	 *
	 * Nguồn dữ liệu giống hệt listReferrerOptions(): mã AFF của khách hàng đã có
	 * + hồ sơ trong module "Người giới thiệu" (chỉ mã đang bật và còn hạn).
	 *
	 * @param string $q từ khoá (rỗng → trả về danh sách đầu tiên)
	 * @param int|null $excludeId loại trừ chính khách đang sửa
	 * @param int $limit số kết quả tối đa
	 * @return array
	 */
	public static function searchReferrerOptions($q, $excludeId = null, $limit = 20) {
		$all = self::listReferrerOptions($excludeId);
		$needle = self::lowerText(trim((string) $q));
		$out = array();
		foreach ($all as $opt) {
			if ($needle === '') {
				$out[] = $opt;
				continue;
			}
			$hay = self::lowerText(trim(
				(isset($opt['full_name']) ? $opt['full_name'] : '') . ' ' .
				(isset($opt['affiliate_code']) ? $opt['affiliate_code'] : '') . ' ' .
				(isset($opt['phone']) ? $opt['phone'] : '') . ' ' .
				(isset($opt['source']) ? $opt['source'] : '')
			));
			if ($hay !== '' && strpos($hay, $needle) !== false) {
				$out[] = $opt;
			}
		}
		$limit = (int) $limit;
		if ($limit > 0 && count($out) > $limit) {
			$out = array_slice($out, 0, $limit);
		}
		return $out;
	}

	/**
	 * Trạng thái khoá ô "Người giới thiệu" cho nhiều khách (1 query, tránh N+1).
	 * @param int[] $contractIds
	 * @return array<int,array>
	 */
	public static function referralLockStates(array $contractIds) {
		$out = array();
		$ids = array_values(array_filter(array_map('intval', $contractIds)));
		if (!$ids) {
			return $out;
		}
		$map = array();
		try {
			$adb = PearDatabase::getInstance();
			self::installSchema($adb);
			$placeholders = implode(',', array_fill(0, count($ids), '?'));
			$res = $adb->pquery(
				'SELECT servicecontractsid, referral_code, referral_assigned_at, referral_updated_at
				 FROM bace_sc_profile WHERE servicecontractsid IN (' . $placeholders . ')',
				$ids
			);
			if ($res) {
				for ($i = 0; $i < $adb->num_rows($res); $i++) {
					$row = $adb->query_result_rowdata($res, $i);
					$map[(int) $row['servicecontractsid']] = $row;
				}
			}
		} catch (Exception $e) {
			$map = array();
		}
		$now = time();
		foreach ($ids as $id) {
			$state = array(
				'has_code' => false,
				'assigned_at' => '',
				'updated_at' => '',
				'editable' => true,
				'locked' => false,
				'days_left' => self::REFERRAL_EDIT_DAYS,
				'days_total' => self::REFERRAL_EDIT_DAYS,
				'deadline' => '',
			);
			$row = isset($map[$id]) ? $map[$id] : null;
			if ($row) {
				$code = isset($row['referral_code']) ? strtoupper(trim((string) $row['referral_code'])) : '';
				$assignedAt = isset($row['referral_assigned_at']) ? trim((string) $row['referral_assigned_at']) : '';
				if ($assignedAt === '0000-00-00 00:00:00') {
					$assignedAt = '';
				}
				$updatedAt = isset($row['referral_updated_at']) ? trim((string) $row['referral_updated_at']) : '';
				if ($updatedAt === '0000-00-00 00:00:00') {
					$updatedAt = '';
				}
				if ($code !== '') {
					$state['has_code'] = true;
					$state['assigned_at'] = $assignedAt;
					$state['updated_at'] = $updatedAt;
					$baseTs = $assignedAt !== '' ? strtotime($assignedAt) : $now;
					if ($baseTs === false) {
						$baseTs = $now;
					}
					$deadlineTs = $baseTs + (self::REFERRAL_EDIT_DAYS * 86400);
					$state['deadline'] = date('Y-m-d H:i:s', $deadlineTs);
					if ($now > $deadlineTs) {
						$state['editable'] = false;
						$state['locked'] = true;
						$state['days_left'] = 0;
					} else {
						$state['days_left'] = (int) ceil(($deadlineTs - $now) / 86400);
					}
				}
			}
			$out[$id] = $state;
		}
		return $out;
	}

	/**
	 * Trạng thái khoá ô "Người giới thiệu" của 1 khách hàng tiềm năng.
	 *
	 * Quy tắc: sau khi gán mã giới thiệu lần đầu, khách có REFERRAL_EDIT_DAYS ngày
	 * để đổi người giới thiệu. Hết hạn → khoá cứng.
	 *
	 * @param int $contractId
	 * @return array{has_code:bool,assigned_at:string,updated_at:string,editable:bool,locked:bool,days_left:int,days_total:int,deadline:string}
	 */
	public static function referralLockState($contractId) {
		$contractId = (int) $contractId;
		$state = array(
			'has_code' => false,
			'assigned_at' => '',
			'updated_at' => '',
			'editable' => true,
			'locked' => false,
			'days_left' => self::REFERRAL_EDIT_DAYS,
			'days_total' => self::REFERRAL_EDIT_DAYS,
			'deadline' => '',
		);
		if ($contractId <= 0) {
			return $state;
		}
		try {
			$adb = PearDatabase::getInstance();
			self::installSchema($adb);
			$res = $adb->pquery(
				'SELECT referral_code, referral_assigned_at, referral_updated_at
				 FROM bace_sc_profile WHERE servicecontractsid = ?',
				array($contractId)
			);
			if (!$res || $adb->num_rows($res) === 0) {
				return $state;
			}
			$row = $adb->query_result_rowdata($res, 0);
		} catch (Exception $e) {
			return $state;
		}
		$code = isset($row['referral_code']) ? strtoupper(trim((string) $row['referral_code'])) : '';
		$assignedAt = isset($row['referral_assigned_at']) ? trim((string) $row['referral_assigned_at']) : '';
		if ($assignedAt === '0000-00-00 00:00:00') {
			$assignedAt = '';
		}
		$updatedAt = isset($row['referral_updated_at']) ? trim((string) $row['referral_updated_at']) : '';
		if ($updatedAt === '0000-00-00 00:00:00') {
			$updatedAt = '';
		}
		if ($code === '') {
			// Chưa gán mã → luôn sửa được.
			return $state;
		}
		$state['has_code'] = true;
		$state['assigned_at'] = $assignedAt;
		$state['updated_at'] = $updatedAt;
		// Mốc chạy timer: referral_assigned_at; nếu rỗng (dữ liệu cũ chưa migrate) → dùng created_at.
		$base = $assignedAt !== '' ? $assignedAt : '';
		if ($base === '') {
			$base = self::nowString();
		}
		$baseTs = strtotime($base);
		if ($baseTs === false) {
			$baseTs = time();
		}
		$deadlineTs = $baseTs + (self::REFERRAL_EDIT_DAYS * 86400);
		$now = time();
		$state['deadline'] = date('Y-m-d H:i:s', $deadlineTs);
		if ($now > $deadlineTs) {
			$state['editable'] = false;
			$state['locked'] = true;
			$state['days_left'] = 0;
		} else {
			$state['editable'] = true;
			$state['locked'] = false;
			$state['days_left'] = (int) ceil(($deadlineTs - $now) / 86400);
		}
		return $state;
	}

	/**
	 * Ghi 1 dòng lịch sử thay đổi người giới thiệu.
	 */
	public static function logReferralChange($contractId, $oldCode, $oldName, $newCode, $newName, $userId = null) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			return false;
		}
		global $current_user;
		if ($userId === null) {
			$userId = isset($current_user->id) ? (int) $current_user->id : 0;
		}
		try {
			$adb = PearDatabase::getInstance();
			self::installSchema($adb);
			$adb->pquery(
				'INSERT INTO bace_sc_referral_history
				 (servicecontractsid, old_code, old_name, new_code, new_name, changed_by, changed_at)
				 VALUES (?, ?, ?, ?, ?, ?, ?)',
				array(
					$contractId,
					$oldCode !== '' ? $oldCode : null,
					$oldName !== '' ? $oldName : null,
					$newCode !== '' ? $newCode : null,
					$newName !== '' ? $newName : null,
					(int) $userId,
					self::nowString(),
				)
			);
			return true;
		} catch (Exception $e) {
			return false;
		}
	}

	/**
	 * Lịch sử thay đổi người giới thiệu (mới nhất trước).
	 * @return array
	 */
	public static function listReferralHistory($contractId) {
		$contractId = (int) $contractId;
		$out = array();
		if ($contractId <= 0) {
			return $out;
		}
		try {
			$adb = PearDatabase::getInstance();
			self::installSchema($adb);
			$res = $adb->pquery(
				'SELECT id, old_code, old_name, new_code, new_name, changed_by, changed_at
				 FROM bace_sc_referral_history
				 WHERE servicecontractsid = ?
				 ORDER BY changed_at DESC, id DESC',
				array($contractId)
			);
			if (!$res) {
				return $out;
			}
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$row = $adb->query_result_rowdata($res, $i);
				$changedBy = (int) $row['changed_by'];
				$changedByName = '';
				if ($changedBy > 0) {
					try {
						$uRes = $adb->pquery(
							'SELECT first_name, last_name FROM vtiger_users WHERE id = ?',
							array($changedBy)
						);
						if ($uRes && $adb->num_rows($uRes) > 0) {
							$uRow = $adb->query_result_rowdata($uRes, 0);
							$changedByName = trim(
								self::decodeText(isset($uRow['first_name']) ? $uRow['first_name'] : '') . ' ' .
								self::decodeText(isset($uRow['last_name']) ? $uRow['last_name'] : '')
							);
						}
					} catch (Exception $e) {
						$changedByName = '';
					}
				}
				$out[] = array(
					'id' => (int) $row['id'],
					'old_code' => self::decodeText(isset($row['old_code']) ? $row['old_code'] : ''),
					'old_name' => self::decodeText(isset($row['old_name']) ? $row['old_name'] : ''),
					'new_code' => self::decodeText(isset($row['new_code']) ? $row['new_code'] : ''),
					'new_name' => self::decodeText(isset($row['new_name']) ? $row['new_name'] : ''),
					'changed_by' => $changedBy,
					'changed_by_name' => $changedByName,
					'changed_at' => (string) $row['changed_at'],
				);
			}
		} catch (Exception $e) {
			return $out;
		}
		return $out;
	}

	/**
	 * Timestamp hiện tại (giữ 1 nguồn để test có thể override).
	 * @return string
	 */
	protected static function nowString() {
		return date('Y-m-d H:i:s');
	}

	/**
	 * Lowercase hỗ trợ UTF-8 (tiếng Việt có dấu).
	 * @param string $s
	 * @return string
	 */
	protected static function lowerText($s) {
		$s = (string) $s;
		if (function_exists('mb_strtolower')) {
			return mb_strtolower($s, 'UTF-8');
		}
		return strtolower($s);
	}

	/**
	 * Danh sách hạng A/B/C/D từ Rule Engine (để chọn hạng cho khách này).
	 * @return array
	 */
	public static function listAffiliateTiers() {
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$svc = HelpDesk_TagRuleEngineService::getInstance();
			$tiers = $svc->getAffiliateTiers();
			$out = array();
			foreach ($tiers as $t) {
				if (isset($t['status']) && $t['status'] !== 'active') {
					continue;
				}
				$out[] = array(
					'prefix' => isset($t['prefix']) ? $t['prefix'] : '',
					'tier_name' => isset($t['tier_name']) ? $t['tier_name'] : '',
					'reward_amount' => isset($t['reward_amount']) ? (float) $t['reward_amount'] : 0,
					'retention_days' => isset($t['retention_days']) ? (int) $t['retention_days'] : 180,
				);
			}
			return $out;
		} catch (Exception $e) {
			return array(
				array('prefix' => 'A', 'tier_name' => 'Diamond', 'reward_amount' => 30000000, 'retention_days' => 180),
				array('prefix' => 'B', 'tier_name' => 'Gold', 'reward_amount' => 20000000, 'retention_days' => 180),
				array('prefix' => 'C', 'tier_name' => 'Silver', 'reward_amount' => 10000000, 'retention_days' => 180),
				array('prefix' => 'D', 'tier_name' => 'Standard', 'reward_amount' => 5000000, 'retention_days' => 180),
			);
		}
	}

	/**
	 * Patch nhẹ từ panel list "Thông tin".
	 * @param int $contractId
	 * @param array $payload
	 * @param int|null $userId
	 * @return array
	 */
	public static function saveInlineFranchise($contractId, array $payload, $userId = null) {
		global $current_user;
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($contractId);

		$franchise = self::getFranchise($contractId);
		$franchiseStatus = array_key_exists('franchise_status', $payload)
			? self::normalizeCatalogPick($payload['franchise_status'], 'franchise_status')
			: $franchise['franchise_status'];
		$contactStatus = array_key_exists('contact_status', $payload)
			? self::normalizeCatalogPick($payload['contact_status'], 'contact_status')
			: $franchise['contact_status'];

		// Người giới thiệu:
		//  - Chưa có mã  → gán mã mới (1 lần), server tự resolve tên + hạng + nguồn data.
		//  - Đã có mã   → được ĐỔI trong REFERRAL_EDIT_DAYS ngày kể từ lúc gán đầu tiên.
		//                 Hết hạn → khoá cứng (server từ chối, UI khoá ô).
		$existingReferral = isset($franchise['referral_code'])
			? strtoupper(trim((string) $franchise['referral_code']))
			: '';
		$referralCode = $existingReferral;
		$referralLock = self::referralLockState($contractId);
		$oldReferrerName = isset($franchise['referrer']) ? trim((string) $franchise['referrer']) : '';
		$referrer = $oldReferrerName;
		$dataSource = isset($franchise['data_source']) ? trim((string) $franchise['data_source']) : '';
		$referralAssignedAt = isset($referralLock['assigned_at']) ? $referralLock['assigned_at'] : '';
		$referralUpdatedAt = isset($referralLock['updated_at']) ? $referralLock['updated_at'] : '';
		$referralChanged = false;

		$payloadReferralCode = array_key_exists('referral_code', $payload)
			? strtoupper(trim(self::decodeText($payload['referral_code'])))
			: '';
		$manualReferrer = array_key_exists('referrer', $payload)
			? trim(self::decodeText($payload['referrer']))
			: '';
		$hasManualDataSource = false;
		$manualDataSource = '';
		if (array_key_exists('data_source', $payload)) {
			$hasManualDataSource = true;
			$manualDataSource = self::normalizeCatalogPick($payload['data_source'], 'data_source');
		}

		$isNewReferral = ($existingReferral === '');
		$isReplaceReferral = (!$isNewReferral
			&& $payloadReferralCode !== ''
			&& $payloadReferralCode !== $existingReferral);

		$referralResolvedOk = false;
		if (($isNewReferral || $isReplaceReferral) && $payloadReferralCode !== '') {
			if ($isReplaceReferral && !$referralLock['editable']) {
				throw new Exception('Đã quá ' . self::REFERRAL_EDIT_DAYS
					. ' ngày gán người giới thiệu — không thể thay đổi nữa.');
			}
			$resolved = self::resolveReferralTier($payloadReferralCode);
			if ($resolved && !empty($resolved['referrer_name'])) {
				$referralCode = $payloadReferralCode;
				$referrer = trim((string) $resolved['referrer_name']);
				$dataSource = 'Được giới thiệu';
				$referralResolvedOk = true;
				$referralChanged = ($existingReferral !== $referralCode) || ($oldReferrerName !== $referrer);
				if ($referralChanged) {
					if ($isNewReferral || $referralAssignedAt === '') {
						$referralAssignedAt = self::nowString();
					}
					$referralUpdatedAt = self::nowString();
				}
			} else {
				// Mã thuộc module "Người giới thiệu" nhưng không hợp lệ → báo rõ lý do.
				$referrerCheck = self::referrerModuleStatus($payloadReferralCode);
				if ($referrerCheck && $referrerCheck['status'] !== 'ok' && $referrerCheck['status'] !== 'not_found') {
					throw new Exception($referrerCheck['message'] . ' (mã ' . $payloadReferralCode . ')');
				}
				// Invalid / unknown AFF code — không lưu mã giả, giữ mã cũ.
				$referralCode = $existingReferral;
			}
		}

		if ($existingReferral !== '' && !$isReplaceReferral) {
			// Giữ mã cũ. Tên người giới thiệu gõ tay chỉ được áp dụng khi còn trong hạn.
			if ($manualReferrer !== '' && $referralLock['editable'] && $manualReferrer !== $oldReferrerName) {
				$referrer = $manualReferrer;
				$referralChanged = true;
				$referralUpdatedAt = self::nowString();
			}
			$dataSource = self::resolveDataSourceForSave($existingReferral, $referrer, $dataSource);
		} elseif ($existingReferral === '' && !$referralResolvedOk) {
			// Chưa có mã (hoặc mã gửi lên không hợp lệ): áp dụng người giới thiệu + nguồn data gõ tay.
			if ($manualReferrer !== '') {
				$referrer = $manualReferrer;
			}
			if ($hasManualDataSource) {
				if ($manualDataSource !== '' || trim((string) $payload['data_source']) === '') {
					$dataSource = $manualDataSource;
				}
			}
			if (!$hasManualDataSource
				&& $dataSource === ''
				&& $referrer !== ''
				&& $referrer !== '—'
				&& $referrer !== '-'
			) {
				// Gõ tay người giới thiệu mà chưa chọn nguồn data → mặc định "Được giới thiệu".
				$dataSource = 'Được giới thiệu';
			}
		}

		$phone = array_key_exists('phone', $payload)
			? trim(self::decodeText($payload['phone']))
			: $franchise['phone'];
		$phoneDigits = self::normalizePhoneDigits($phone);
		if ($phoneDigits !== '') {
			$phoneDigits = substr($phoneDigits, 0, 10);
			$phone = $phoneDigits;
		}

		// Keep minted affiliate_code in sync with phone changes (lazy: only update if already minted).
		$existingAffiliateCode = self::getAffiliateCode($contractId);
		$ownTierPrefix = strtoupper(trim(isset($franchise['affiliate_tier_prefix']) ? (string) $franchise['affiliate_tier_prefix'] : 'D'));
		if ($ownTierPrefix === '' || !preg_match('/^[A-D]$/', $ownTierPrefix)) {
			$ownTierPrefix = 'D';
		}
		$computedAffiliateCode = self::buildAffiliateCode($ownTierPrefix, $phone);
		if ($existingAffiliateCode !== '' && strcasecmp($existingAffiliateCode, $computedAffiliateCode) !== 0) {
			$adb->pquery(
				'UPDATE bace_sc_profile SET affiliate_code = ?, modified_at = ? WHERE servicecontractsid = ?',
				array($computedAffiliateCode !== '' ? $computedAffiliateCode : null, date('Y-m-d H:i:s'), $contractId)
			);
		}

		$businessNote = array_key_exists('business_note', $payload)
			? trim(self::decodeText($payload['business_note']))
			: $franchise['business_note'];
		$area = array_key_exists('area', $payload)
			? trim(self::decodeText($payload['area']))
			: (isset($franchise['area']) ? $franchise['area'] : '');
		$financeBand = array_key_exists('finance_band', $payload)
			? trim(self::decodeText($payload['finance_band']))
			: (isset($franchise['finance_band']) ? $franchise['finance_band'] : '');
		$interaction1 = array_key_exists('interaction_1', $payload)
			? self::normalizeInteraction($payload['interaction_1'])
			: $franchise['interaction_1'];
		$interaction2 = array_key_exists('interaction_2', $payload)
			? self::normalizeInteraction($payload['interaction_2'])
			: $franchise['interaction_2'];
		$interaction3 = array_key_exists('interaction_3', $payload)
			? self::normalizeInteraction($payload['interaction_3'])
			: $franchise['interaction_3'];
		$interactionMaterials = array_key_exists('interaction_materials', $payload)
			? self::normalizeInteraction($payload['interaction_materials'])
			: $franchise['interaction_materials'];

		$adb->pquery(
			'UPDATE bace_sc_profile SET franchise_status = ?, contact_status = ?, data_source = ?,
				phone = ?, business_note = ?, address_line = ?, area = ?, finance_band = ?,
				referral_code = ?, referrer = ?,
				referral_assigned_at = ?, referral_updated_at = ?,
				interaction_1 = ?, interaction_2 = ?, interaction_3 = ?, interaction_materials = ?,
				customer_status = ?, modified_at = ? WHERE servicecontractsid = ?',
			array(
				$franchiseStatus !== '' ? $franchiseStatus : null,
				$contactStatus !== '' ? $contactStatus : null,
				$dataSource !== '' ? $dataSource : null,
				$phone !== '' ? $phone : null,
				$businessNote !== '' ? $businessNote : null,
				$businessNote !== '' ? $businessNote : null,
				$area !== '' ? $area : null,
				$financeBand !== '' ? $financeBand : null,
				$referralCode !== '' ? $referralCode : null,
				$referrer !== '' ? $referrer : null,
				$referralAssignedAt !== '' ? $referralAssignedAt : null,
				$referralUpdatedAt !== '' ? $referralUpdatedAt : null,
				$interaction1 !== '' ? $interaction1 : null,
				$interaction2 !== '' ? $interaction2 : null,
				$interaction3 !== '' ? $interaction3 : null,
				$interactionMaterials !== '' ? $interactionMaterials : null,
				$franchiseStatus !== '' ? $franchiseStatus : null,
				date('Y-m-d H:i:s'),
				$contractId,
			)
		);
		if ($referralChanged) {
			self::logReferralChange(
				$contractId,
				$existingReferral,
				$oldReferrerName,
				$referralCode,
				$referrer,
				$userId
			);
		}
		if ($area !== '') {
			self::rememberCatalogLabel('franchise_area', $area);
		}
		// Ghi nhớ giá trị mới của Trạng thái / Nguồn data vào catalog dùng chung
		// (để lần sau dropdown list vẫn hiện được, kể cả khi user gõ tay).
		if ($franchiseStatus !== '') {
			self::rememberCatalogLabel('franchise_status', $franchiseStatus);
		}
		if ($dataSource !== '') {
			self::rememberCatalogLabel('data_source', $dataSource);
		}

		$recordModel = Vtiger_Record_Model::getInstanceById($contractId, self::MODULE);
		$recordModel->set('id', $contractId);
		$recordModel->set('mode', 'edit');
		if (array_key_exists('assigned_user_id', $payload) && (int) $payload['assigned_user_id'] > 0) {
			$recordModel->set('assigned_user_id', (int) $payload['assigned_user_id']);
		}
		if (array_key_exists('description', $payload)) {
			$recordModel->set('description', $payload['description']);
		}
		if (array_key_exists('start_date', $payload)) {
			$sd = self::normalizeDate($payload['start_date']);
			if ($sd !== '') {
				$recordModel->set('start_date', $sd);
			}
		}
		$recordModel->save();

		return self::getFranchise($contractId);
	}

	protected static function normalizePhoneDigits($phone) {
		return preg_replace('/\D+/', '', (string) $phone);
	}

	/**
	 * Duplicate / retention check by phone (default BA criterion).
	 * Results: Không trùng | Trùng còn hiệu lực | Trùng nhưng đã hết hạn
	 *
	 * @param string $phone
	 * @param int|null $excludeId
	 * @return array{result:string,in_retention:bool,match:?array}
	 */
	public static function checkDuplicateByPhone($phone, $excludeId = null) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$digits = self::normalizePhoneDigits($phone);
		$empty = array(
			'result' => 'Không trùng',
			'in_retention' => false,
			'match' => null,
		);
		if ($digits === '' || strlen($digits) < 8) {
			return $empty;
		}

		$sql = "SELECT p.servicecontractsid, p.phone, p.referrer, p.referral_code, p.referral_tier_name,
				p.referral_reward_amount, p.registration_date, p.retention_expires_at, p.sale_owner, sc.subject
			FROM bace_sc_profile p
			INNER JOIN vtiger_crmentity ce ON ce.crmid = p.servicecontractsid AND ce.deleted = 0
			INNER JOIN vtiger_servicecontracts sc ON sc.servicecontractsid = p.servicecontractsid
			WHERE p.phone IS NOT NULL AND p.phone <> ''";
		$params = array();
		if ($excludeId) {
			$sql .= ' AND p.servicecontractsid <> ?';
			$params[] = (int) $excludeId;
		}
		$sql .= ' ORDER BY COALESCE(p.registration_date, p.received_date, ce.createdtime) DESC';
		$res = $adb->pquery($sql, $params);
		if (!$res) {
			return $empty;
		}
		$today = date('Y-m-d');
		$n = $adb->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			$row = $adb->query_result_rowdata($res, $i);
			$rowDigits = self::normalizePhoneDigits(isset($row['phone']) ? $row['phone'] : '');
			if ($rowDigits === '' || $rowDigits !== $digits) {
				continue;
			}
			$expires = isset($row['retention_expires_at']) ? (string) $row['retention_expires_at'] : '';
			if ($expires === '0000-00-00') {
				$expires = '';
			}
			// Fallback: registration + 180 if expires missing but registration exists.
			if ($expires === '' && !empty($row['registration_date']) && $row['registration_date'] !== '0000-00-00') {
				$expires = date('Y-m-d', strtotime($row['registration_date'] . ' +180 days'));
			}
			$match = array(
				'id' => (int) $row['servicecontractsid'],
				'full_name' => self::decodeText(isset($row['subject']) ? $row['subject'] : ''),
				'referrer' => self::decodeText(isset($row['referrer']) ? $row['referrer'] : ''),
				'referral_code' => self::decodeText(isset($row['referral_code']) ? $row['referral_code'] : ''),
				'referral_tier_name' => self::decodeText(isset($row['referral_tier_name']) ? $row['referral_tier_name'] : ''),
				'referral_reward_amount' => isset($row['referral_reward_amount']) && $row['referral_reward_amount'] !== null
					? (float) $row['referral_reward_amount'] : null,
				'registration_date' => isset($row['registration_date']) && $row['registration_date'] !== '0000-00-00'
					? (string) $row['registration_date'] : '',
				'retention_expires_at' => $expires,
				'sale_owner' => self::decodeText(isset($row['sale_owner']) ? $row['sale_owner'] : ''),
			);
			if ($expires !== '' && $expires >= $today) {
				return array(
					'result' => 'Trùng còn hiệu lực',
					'in_retention' => true,
					'match' => $match,
				);
			}
			return array(
				'result' => 'Trùng nhưng đã hết hạn',
				'in_retention' => false,
				'match' => $match,
			);
		}
		return $empty;
	}

	protected static function normalizePick($value, array $allowed) {
		$value = trim(self::decodeText($value));
		if ($value === '') {
			return '';
		}
		foreach ($allowed as $opt) {
			if (strcasecmp($opt, $value) === 0) {
				return $opt;
			}
		}
		return '';
	}

	/**
	 * Picklist dùng chung (franchise_status / data_source / contact_status):
	 * giữ cả giá trị vừa thêm từ dropdown "+ Thêm giá trị" (có thể chưa kịp
	 * đồng bộ catalog) và tự đăng ký vào catalog để lần sau hiện lại.
	 */
	protected static function normalizeCatalogPick($value, $fieldKey) {
		$value = trim(self::decodeText($value));
		if ($value === '') {
			return '';
		}
		$matched = self::normalizePick($value, self::picklistAllowed($fieldKey));
		if ($matched !== '') {
			return $matched;
		}
		// Giá trị lạ → vẫn giữ, và ghi nhớ vào catalog dùng chung.
		self::rememberCatalogLabel($fieldKey, $value);
		return $value;
	}

	/** Interaction: map to preset when possible, else keep free text (legacy). */
	protected static function normalizeInteraction($value) {
		$value = trim(self::decodeText($value));
		if ($value === '') {
			return '';
		}
		$pick = self::franchisePicklists();
		$allowed = isset($pick['interaction']) ? $pick['interaction'] : array();
		foreach ($allowed as $opt) {
			if (strcasecmp($opt, $value) === 0) {
				return $opt;
			}
		}
		return $value;
	}

	protected static function normalizeDate($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $raw, $m)) {
			return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
		}
		$ts = strtotime($raw);
		if ($ts) {
			return date('Y-m-d', $ts);
		}
		return '';
	}

	public static function saveNextAction($contractId, $nextAction) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)
			&& !Users_Privileges_Model::isPermitted(self::MODULE, 'DetailView', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($contractId);
		$text = trim(decode_html((string) $nextAction));
		$now = date('Y-m-d H:i:s');
		$adb->pquery(
			'UPDATE bace_sc_profile SET next_action = ?, modified_at = ? WHERE servicecontractsid = ?',
			array($text, $now, $contractId)
		);
		return $text;
	}

	public static function listAssignableUsers() {
		$userModel = Users_Record_Model::getCurrentUserModel();
		$assignableUsers = $userModel->getAccessibleUsersForModule(self::MODULE);
		if (!is_array($assignableUsers)) {
			$assignableUsers = array();
		}
		$userOptions = array();
		foreach ($assignableUsers as $id => $label) {
			$userOptions[] = array(
				'id' => (string) $id,
				'label' => decode_html((string) $label),
			);
		}
		return $userOptions;
	}
    	/** Mã tag con trong catalog DB (cùng nguồn Leads) — được phép lưu thêm ngoài danh sách cố định. */
	protected static function catalogTagKeys() {
		static $keys = null;
		if ($keys !== null) {
			return $keys;
		}
		$keys = array();
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$groups = HelpDesk_TagRuleEngineService::getInstance()->getCreateTagGroups('sc');
			foreach ((array) $groups as $g) {
				$children = isset($g['children']) ? (array) $g['children'] : array();
				foreach ($children as $c) {
					$k = self::normalizeTagKey(isset($c['id']) ? $c['id'] : '');
					if ($k !== '') {
						$keys[$k] = true;
					}
				}
			}
		} catch (Throwable $e) {
			$keys = array();
		}
		return $keys;
	}
	public static function saveTags($contractId, array $tagNames, $userId = null, $allowCustom = false) {
	    global $current_user;
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)
			&& !Users_Privileges_Model::isPermitted(self::MODULE, 'DetailView', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		require_once 'modules/Vtiger/models/Tag.php';

		$clean = array();
		$allowed = array_flip(self::$allowedTags) + self::catalogTagKeys();
		foreach ($tagNames as $name) {
			$key = self::normalizeTagKey($name);
						if ($key === '' || (!$allowCustom && !isset($allowed[$key]))) {
				continue;
			}
			$clean[] = $key;
		}
		$clean = array_values(array_unique($clean));

		$existing = Vtiger_Tag_Model::getAllAccessible($userId, self::MODULE, $contractId);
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
			Vtiger_Tag_Model::saveForRecord($contractId, $toAdd, $userId, self::MODULE);
		}
		if (!empty($toRemove)) {
			Vtiger_Tag_Model::deleteForRecord($contractId, $toRemove, $userId, self::MODULE);
		}
		$tagsMap = self::getTagsForIds(array($contractId), $userId);
		$raw = isset($tagsMap[$contractId]) ? array_values($tagsMap[$contractId]) : array();
		return array(
			'success' => true,
			'tags' => $raw,
		);
	}

	public static function deleteContract($contractId) {
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Record not found.');
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'Delete', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$recordModel = Vtiger_Record_Model::getInstanceById($contractId, self::MODULE);
		$recordModel->delete();
		return true;
	}

	protected static function getTagsForIds(array $ids, $userId = null) {
		if (empty($ids)) {
			return array();
		}
		global $current_user;
		if ($userId === null) {
			$userId = (int) $current_user->id;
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
		for ($i = 0; $i < $adb->num_rows($res); $i++) {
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
			return decode_html($label);
		} catch (Exception $e) {
			return '';
		}
	}

	protected static function decodeText($raw) {
		return decode_html(trim((string) $raw));
	}

	/**
	 * KH nhượng quyền tiềm năng → Danh sách chủ quán (Accounts). Không cần xác minh.
	 * Links SC.sc_related_to to the new/existing Account.
	 */
	public static function promoteToAccount($contractId, $userId = null) {
		global $current_user;
		$contractId = (int) $contractId;
		if ($contractId <= 0) {
			throw new Exception('Record not found.');
		}
		if ($userId === null) {
			$userId = (int) $current_user->id;
		}
		if (!Users_Privileges_Model::isPermitted(self::MODULE, 'EditView', $contractId)
			&& !Users_Privileges_Model::isPermitted(self::MODULE, 'DetailView', $contractId)) {
			throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
		}
		if (!Users_Privileges_Model::isPermitted('Accounts', 'CreateView')) {
			throw new Exception('Không có quyền tạo Chủ quán.');
		}

		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		self::ensureProfileRow($contractId);

		$linked = 0;
		$resLink = $adb->pquery(
			'SELECT sc_related_to FROM vtiger_servicecontracts WHERE servicecontractsid = ?',
			array($contractId)
		);
		if ($resLink && $adb->num_rows($resLink) > 0) {
			$linked = (int) $adb->query_result($resLink, 0, 'sc_related_to');
		}
		if ($linked > 0) {
			$alive = $adb->pquery(
				'SELECT crmid FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
				array($linked)
			);
			if ($alive && $adb->num_rows($alive) > 0) {
				return array(
					'success' => true,
					'accountId' => $linked,
					'already' => true,
					'redirect' => 'index.php?module=Accounts&view=List&app=SALES',
				);
			}
		}

		$franchise = self::getFranchise($contractId);
		$name = trim((string) (isset($franchise['full_name']) ? $franchise['full_name'] : ''));
		if ($name === '' || $name === '--') {
			$name = 'Chủ quán #' . $contractId;
		}
		$phone = preg_replace('/\D+/', '', (string) (isset($franchise['phone']) ? $franchise['phone'] : ''));
		$email = trim((string) (isset($franchise['email']) ? $franchise['email'] : ''));
		$address = trim((string) (isset($franchise['business_note']) ? $franchise['business_note'] : ''));
		if ($address === '' && !empty($franchise['area'])) {
			$address = trim((string) $franchise['area']);
		}

		$existing = 0;
		if ($phone !== '') {
			$find = $adb->pquery(
				"SELECT a.accountid FROM vtiger_account a
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = a.accountid AND ce.deleted = 0
				 WHERE REPLACE(REPLACE(REPLACE(IFNULL(a.phone,''), ' ', ''), '-', ''), '.', '') = ?
				 LIMIT 1",
				array($phone)
			);
			if ($find && $adb->num_rows($find) > 0) {
				$existing = (int) $adb->query_result($find, 0, 'accountid');
			}
		}

		$ownerId = (int) $userId;
		$ownerRes = $adb->pquery(
			'SELECT smownerid FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
			array($contractId)
		);
		if ($ownerRes && $adb->num_rows($ownerRes) > 0) {
			$oid = (int) $adb->query_result($ownerRes, 0, 'smownerid');
			if ($oid > 0) {
				$ownerId = $oid;
			}
		}

		if ($existing > 0) {
			$accountId = $existing;
		} else {
			$account = Vtiger_Record_Model::getCleanInstance('Accounts');
			$account->set('mode', '');
			$account->set('accountname', $name);
			$account->set('assigned_user_id', $ownerId);
			if ($phone !== '') {
				$account->set('phone', $phone);
				$account->set('tb_party_b_phone', $phone);
			}
			if ($email !== '') {
				$account->set('email1', $email);
			}
			if ($address !== '') {
				$account->set('bill_street', $address);
				$account->set('tb_store_address', $address);
			}
			$account->set('tb_party_b_name', $name);
			$account->save();
			$accountId = (int) $account->getId();
			if ($accountId <= 0) {
				throw new Exception('Không tạo được Chủ quán.');
			}
		}

		require_once 'modules/Accounts/models/ModernService.php';
		$profile = array(
			'franchise_status' => !empty($franchise['franchise_status'])
				? $franchise['franchise_status']
				: 'Đang chăm sóc',
			'customer_type' => isset($franchise['customer_type']) ? $franchise['customer_type'] : '',
			'data_source' => isset($franchise['data_source']) ? $franchise['data_source'] : '',
			'referrer' => isset($franchise['referrer']) ? $franchise['referrer'] : '',
			'contact_status' => isset($franchise['contact_status']) ? $franchise['contact_status'] : '',
			'business_note' => $address,
			'interaction_materials' => isset($franchise['interaction_materials']) ? $franchise['interaction_materials'] : '',
			'next_action' => isset($franchise['next_action']) ? $franchise['next_action'] : '',
		);
		if (!empty($franchise['received_date'])) {
			$profile['received_date'] = $franchise['received_date'];
		}
		Accounts_ModernService::upsertProfileFields($accountId, $profile);

		$adb->pquery(
			'UPDATE vtiger_servicecontracts SET sc_related_to = ? WHERE servicecontractsid = ?',
			array($accountId, $contractId)
		);

		try {
			$tagsMap = self::getTagsForIds(array($contractId), $userId);
			$tags = isset($tagsMap[$contractId]) ? $tagsMap[$contractId] : array();
			if (!empty($tags)) {
				Accounts_ModernService::saveTags($accountId, $tags, $userId);
			}
		} catch (Exception $e) {
			// best-effort
		}

		return array(
			'success' => true,
			'accountId' => $accountId,
			'already' => $existing > 0,
			'redirect' => 'index.php?module=Accounts&view=List&app=SALES',
			'contract' => self::getFranchise($contractId),
		);
	}
}