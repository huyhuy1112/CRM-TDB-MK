<?php
/*+***********************************************************************************
 * ServiceContracts_ReferrerService — "Người giới thiệu" (referrer master data).
 *
 * Bảng mk_referrers: hồ sơ người giới thiệu độc lập (không bắt buộc phải là khách
 * nhượng quyền đã có). Mỗi hồ sơ có 1 mã hoa hồng (mã giới thiệu) duy nhất, bật/tắt
 * được, và có thể đặt hạn hiệu lực (từ ngày … đến ngày …).
 *
 * Mã này được nhập vào ô "Người giới thiệu" của Khách hàng nhượng quyền tiềm năng
 * (bace_sc_profile.referral_code) để ăn hoa hồng. Tiền thưởng lấy theo hạng A/B/C/D
 * trong mk_affiliate_reward_tiers (dùng chung với mã AFF của khách).
 *************************************************************************************/

class ServiceContracts_ReferrerService {

	const TABLE = 'mk_referrers';

	/** field_key của catalog dùng chung cho dropdown "Nguồn". */
	const SOURCE_CATALOG_KEY = 'referrer_source';

	/** Mã hoa hồng sinh tự động: AFF- + 6 số. */
	const CODE_PREFIX = 'AFF-';

	/** Hạng mặc định khi không chọn. */
	const DEFAULT_TIER = 'D';

	/** Nguồn mặc định của dropdown. */
	public static function defaultSources() {
		return array(
			'Facebook',
			'Zalo',
			'TikTok',
			'Bạn bè',
			'Cửa hàng Tuibao',
			'Google Maps',
			'Khác',
		);
	}

	/* ------------------------------------------------------------------ schema */

	public static function installSchema(PearDatabase $adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery("CREATE TABLE IF NOT EXISTS " . self::TABLE . " (
			id INT(11) NOT NULL AUTO_INCREMENT,
			created_date DATE NOT NULL,
			full_name VARCHAR(128) NOT NULL,
			source VARCHAR(64) DEFAULT NULL,
			phone VARCHAR(64) DEFAULT NULL,
			referral_code VARCHAR(32) NOT NULL,
			tier_prefix CHAR(1) NOT NULL DEFAULT 'D',
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			valid_from DATE DEFAULT NULL,
			valid_to DATE DEFAULT NULL,
			note TEXT DEFAULT NULL,
			created_at DATETIME DEFAULT NULL,
			modified_at DATETIME DEFAULT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY uniq_referral_code (referral_code),
			KEY idx_referrer_active (is_active, valid_from, valid_to),
			KEY idx_referrer_phone (phone)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", array());

		self::seedSources($adb);
	}

	/** Nạp nguồn mặc định vào catalog dùng chung (mk_sales_field_catalog). */
	protected static function seedSources(PearDatabase $adb) {
		try {
			require_once 'modules/Vtiger/helpers/SalesFieldCatalogHelper.php';
			Vtiger_SalesFieldCatalog_Helper::ensureSchema($adb);
			$existing = Vtiger_SalesFieldCatalog_Helper::listLabels(self::SOURCE_CATALOG_KEY, $adb);
			$have = array();
			foreach ((array) $existing as $label) {
				$have[$label] = true;
			}
			foreach (self::defaultSources() as $label) {
				if (!isset($have[$label])) {
					Vtiger_SalesFieldCatalog_Helper::add(self::SOURCE_CATALOG_KEY, $label, $adb);
				}
			}
		} catch (Exception $e) {
			// catalog là best-effort — dropdown vẫn có danh sách mặc định
		}
	}

	/** Danh sách nguồn cho dropdown. */
	public static function listSourceOptions() {
		$out = array();
		try {
			require_once 'modules/Vtiger/helpers/SalesFieldCatalogHelper.php';
			$labels = Vtiger_SalesFieldCatalog_Helper::listLabels(self::SOURCE_CATALOG_KEY);
			if (!empty($labels) && is_array($labels)) {
				$out = $labels;
			}
		} catch (Exception $e) {
			$out = array();
		}
		if (empty($out)) {
			$out = self::defaultSources();
		}
		return $out;
	}

	/* ------------------------------------------------------------------ helpers */

	protected static function decodeText($raw) {
		return decode_html(trim((string) $raw));
	}

	protected static function normalizeDate($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
			return $raw;
		}
		$ts = strtotime($raw);
		if ($ts === false) {
			return '';
		}
		return date('Y-m-d', $ts);
	}

	protected static function normalizePhone($raw) {
		$digits = preg_replace('/\D+/', '', (string) $raw);
		return $digits;
	}

	protected static function normalizeTier($raw) {
		$tier = strtoupper(trim((string) $raw));
		if ($tier === '' || !preg_match('/^[A-D]$/', $tier)) {
			return self::DEFAULT_TIER;
		}
		return $tier;
	}

	protected static function normalizeCode($raw) {
		$code = strtoupper(trim((string) $raw));
		$code = preg_replace('/\s+/', '', $code);
		return $code;
	}

	/* ------------------------------------------------------------------ codes */

	/**
	 * Sinh mã hoa hồng kế tiếp: AFF-000001…
	 *
	 * Mã phải duy nhất TOÀN HỆ THỐNG: không trùng với
	 *  - mã trong module Người giới thiệu (mk_referrers),
	 *  - mã AFF của khách hàng (bace_sc_profile.affiliate_code),
	 *  - mã giới thiệu đã gán cho hợp đồng (bace_sc_profile.referral_code).
	 * @return string
	 */
	public static function generateCode(PearDatabase $adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		self::installSchema($adb);
		$res = $adb->pquery(
			'SELECT referral_code FROM ' . self::TABLE . " WHERE referral_code LIKE ? ORDER BY referral_code DESC LIMIT 1",
			array(self::CODE_PREFIX . '%')
		);
		$max = 0;
		if ($res && $adb->num_rows($res) > 0) {
			$code = (string) $adb->query_result($res, 0, 'referral_code');
			if (preg_match('/^AFF-(\d+)$/', $code, $m)) {
				$max = (int) $m[1];
			}
		}
		// Mã AFF của khách hàng cũng dùng định dạng AFF-###### → phải bỏ qua khi sinh.
		$max = max($max, self::maxCustomerAffiliateNumber($adb));
		for ($i = $max + 1; $i < $max + 100000; $i++) {
			$candidate = self::CODE_PREFIX . str_pad((string) $i, 6, '0', STR_PAD_LEFT);
			if (!self::codeExists($candidate) && !self::codeConflictsWithCustomer($candidate, $adb)) {
				return $candidate;
			}
		}
		throw new Exception('Không sinh được mã giới thiệu mới. Hãy thử lại.');
	}

	/**
	 * Số thứ tự lớn nhất đang dùng trong mã AFF của khách hàng (bace_sc_profile).
	 * @return int
	 */
	protected static function maxCustomerAffiliateNumber(PearDatabase $adb) {
		$max = 0;
		try {
			require_once 'modules/ServiceContracts/models/ModernService.php';
			ServiceContracts_ModernService::installSchema($adb);
		} catch (Exception $e) {
			return 0;
		}
		$res = $adb->pquery(
			"SELECT affiliate_code, referral_code FROM bace_sc_profile
			 WHERE (affiliate_code LIKE 'AFF-%' OR referral_code LIKE 'AFF-%')"
		);
		if (!$res) {
			return 0;
		}
		$n = $adb->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			$row = $adb->query_result_rowdata($res, $i);
			foreach (array('affiliate_code', 'referral_code') as $key) {
				$code = isset($row[$key]) ? strtoupper(trim((string) $row[$key])) : '';
				if (preg_match('/^AFF-(\d+)$/', $code, $m)) {
					$max = max($max, (int) $m[1]);
				}
			}
		}
		return $max;
	}

	/** Mã đã tồn tại ở module Người giới thiệu chưa. */
	public static function codeExists($code, $excludeId = null, PearDatabase $adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		self::installSchema($adb);
		$sql = 'SELECT id FROM ' . self::TABLE . ' WHERE UPPER(referral_code) = ?';
		$params = array(strtoupper(trim((string) $code)));
		if ($excludeId) {
			$sql .= ' AND id <> ?';
			$params[] = (int) $excludeId;
		}
		$res = $adb->pquery($sql, $params);
		return ($res && $adb->num_rows($res) > 0);
	}

	/**
	 * Mã đã dùng cho khách AFF hiện có chưa (để tránh trùng toàn hệ thống).
	 * Kiểm tra cả mã AFF của khách (affiliate_code) và mã giới thiệu đã gán cho hợp đồng (referral_code).
	 * @return bool
	 */
	public static function codeConflictsWithCustomer($code, PearDatabase $adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$code = strtoupper(trim((string) $code));
		if ($code === '') {
			return false;
		}
		try {
			require_once 'modules/ServiceContracts/models/ModernService.php';
			ServiceContracts_ModernService::installSchema($adb);
		} catch (Exception $e) {
			return false;
		}
		$res = $adb->pquery(
			'SELECT servicecontractsid FROM bace_sc_profile
			 WHERE UPPER(affiliate_code) = ? OR UPPER(referral_code) = ? LIMIT 1',
			array($code, $code)
		);
		return ($res && $adb->num_rows($res) > 0);
	}

	/* ------------------------------------------------------------------ CRUD */

	/**
	 * Lưu (tạo mới / cập nhật) một người giới thiệu.
	 * @param array $payload
	 * @return array hồ sơ sau khi lưu
	 */
	public static function saveReferrer(array $payload) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);

		$id = isset($payload['id']) ? (int) $payload['id'] : 0;
		$name = self::decodeText(isset($payload['full_name']) ? $payload['full_name'] : '');
		if ($name === '') {
			throw new Exception('Tên người giới thiệu là bắt buộc.');
		}

		$source = self::decodeText(isset($payload['source']) ? $payload['source'] : '');
		if ($source !== '') {
			$allowed = self::listSourceOptions();
			$matched = '';
			foreach ($allowed as $opt) {
				if (strcasecmp($opt, $source) === 0) {
					$matched = $opt;
					break;
				}
			}
			if ($matched === '') {
				// Ghi nhớ nguồn mới vào catalog dùng chung cho lần sau.
				try {
					require_once 'modules/Vtiger/helpers/SalesFieldCatalogHelper.php';
					Vtiger_SalesFieldCatalog_Helper::add(self::SOURCE_CATALOG_KEY, $source);
				} catch (Exception $e) {
					// ignore
				}
				$matched = $source;
			}
			$source = $matched;
		}

		$phone = self::normalizePhone(isset($payload['phone']) ? $payload['phone'] : '');
		$tier = self::normalizeTier(isset($payload['tier_prefix']) ? $payload['tier_prefix'] : self::DEFAULT_TIER);

		$createdDate = self::normalizeDate(isset($payload['created_date']) ? $payload['created_date'] : '');
		if ($createdDate === '') {
			$createdDate = date('Y-m-d');
		}

		$validFrom = self::normalizeDate(isset($payload['valid_from']) ? $payload['valid_from'] : '');
		$validTo = self::normalizeDate(isset($payload['valid_to']) ? $payload['valid_to'] : '');
		if ($validFrom !== '' && $validTo !== '' && $validTo < $validFrom) {
			throw new Exception('Ngày hết hạn phải sau ngày bắt đầu hiệu lực.');
		}

		$isActive = true;
		if (array_key_exists('is_active', $payload)) {
			$raw = $payload['is_active'];
			$isActive = !($raw === false || $raw === 0 || $raw === '0' || $raw === 'false');
		}

		$note = self::decodeText(isset($payload['note']) ? $payload['note'] : '');

		// --- Mã hoa hồng ------------------------------------------------------
		$code = self::normalizeCode(isset($payload['referral_code']) ? $payload['referral_code'] : '');
		// Lớp phòng thủ: vtlib_purify dùng cache key md5($input ?: '') nên md5('0') == md5(''),
		// khiến chuỗi rỗng trong payload bị đổi thành '0'. '0' không phải mã hợp lệ →
		// coi như "chưa nhập mã" để hệ thống tự sinh mã.
		if ($code === '0') {
			$code = '';
		}
		$current = $id > 0 ? self::getById($id) : null;
		if ($code === '') {
			$code = self::generateCode($adb);
		} else {
			if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{2,31}$/', $code)) {
				throw new Exception('Mã giới thiệu chỉ gồm chữ in hoa, số và dấu gạch ngang (3–32 ký tự).');
			}
			if (self::codeExists($code, $id, $adb)) {
				throw new Exception('Mã giới thiệu "' . $code . '" đã tồn tại trong danh sách Người giới thiệu.');
			}
			if (self::codeConflictsWithCustomer($code, $adb)) {
				throw new Exception('Mã giới thiệu "' . $code . '" đang được dùng làm mã AFF của một khách hàng.');
			}
		}
		$now = date('Y-m-d H:i:s');
		if ($id > 0 && $current) {
			$codeChanged = (strtoupper((string) $current['referral_code']) !== $code);
			$adb->pquery(
				'UPDATE ' . self::TABLE . ' SET created_date = ?, full_name = ?, source = ?, phone = ?,
					referral_code = ?, tier_prefix = ?, is_active = ?, valid_from = ?, valid_to = ?, note = ?, modified_at = ?
				 WHERE id = ?',
				array(
					$createdDate, $name, $source, $phone, $code, $tier,
					$isActive ? 1 : 0, $validFrom !== '' ? $validFrom : null,
					$validTo !== '' ? $validTo : null, $note !== '' ? $note : null, $now, $id,
				)
			);
			if ($codeChanged) {
				self::backfillReferralCode($current['referral_code'], $code, $name, $tier);
			}
		} else {
			$adb->pquery(
				'INSERT INTO ' . self::TABLE . ' (created_date, full_name, source, phone, referral_code,
					tier_prefix, is_active, valid_from, valid_to, note, created_at, modified_at)
				 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
				array(
					$createdDate, $name, $source, $phone, $code, $tier,
					$isActive ? 1 : 0, $validFrom !== '' ? $validFrom : null,
					$validTo !== '' ? $validTo : null, $note !== '' ? $note : null, $now, $now,
				)
			);
			$id = (int) $adb->getLastInsertID();
		}

		return self::getById($id);	}

	/**
	 * Xoá hồ sơ người giới thiệu (chỉ xoá hồ sơ, các hợp đồng đã dùng mã giữ nguyên lịch sử).
	 * @param int $id
	 * @return array
	 */
	public static function deleteReferrer($id) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$id = (int) $id;
		$row = self::getById($id);
		if (!$row) {
			throw new Exception('Không tìm thấy người giới thiệu.');
		}
		$adb->pquery('DELETE FROM ' . self::TABLE . ' WHERE id = ?', array($id));
		return $row;
	}

	/**
	 * Bật/tắt mã của một người giới thiệu.
	 * @param int $id
	 * @param bool $active
	 * @return array
	 */
	public static function setActive($id, $active) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$id = (int) $id;
		$row = self::getById($id);
		if (!$row) {
			throw new Exception('Không tìm thấy người giới thiệu.');
		}
		$adb->pquery(
			'UPDATE ' . self::TABLE . ' SET is_active = ?, modified_at = ? WHERE id = ?',
			array($active ? 1 : 0, date('Y-m-d H:i:s'), $id)
		);
		return self::getById($id);
	}

	/**
	 * Đổi mã giới thiệu + backfill các hợp đồng đang dùng mã cũ.
	 * @param int $id
	 * @param string $newCode
	 * @return array
	 */
	public static function changeCode($id, $newCode) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$id = (int) $id;
		$row = self::getById($id);
		if (!$row) {
			throw new Exception('Không tìm thấy người giới thiệu.');
		}
		$newCode = self::normalizeCode($newCode);
		if ($newCode === '') {
			throw new Exception('Mã giới thiệu mới không được để trống.');
		}
		if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{2,31}$/', $newCode)) {
			throw new Exception('Mã giới thiệu chỉ gồm chữ in hoa, số và dấu gạch ngang (3–32 ký tự).');
		}
		if (self::codeExists($newCode, $id, $adb)) {
			throw new Exception('Mã giới thiệu "' . $newCode . '" đã tồn tại trong danh sách Người giới thiệu.');
		}
		if (self::codeConflictsWithCustomer($newCode, $adb)) {
			throw new Exception('Mã giới thiệu "' . $newCode . '" đang được dùng làm mã AFF của một khách hàng.');
		}
		$oldCode = (string) $row['referral_code'];
		if ($oldCode === $newCode) {
			return self::getById($id);
		}
		$adb->pquery(
			'UPDATE ' . self::TABLE . ' SET referral_code = ?, modified_at = ? WHERE id = ?',
			array($newCode, date('Y-m-d H:i:s'), $id)
		);
		$backfilled = self::backfillReferralCode($oldCode, $newCode, $row['full_name'], $row['tier_prefix']);
		$out = self::getById($id);
		$out['backfilled_count'] = $backfilled;
		return $out;
	}

	/**
	 * Backfill mã cũ → mã mới cho toàn bộ hợp đồng đang tham chiếu mã cũ.
	 * @return int số bản ghi đã cập nhật
	 */
	public static function backfillReferralCode($oldCode, $newCode, $referrerName = '', $tierPrefix = '') {
		$adb = PearDatabase::getInstance();
		$oldCode = strtoupper(trim((string) $oldCode));
		$newCode = strtoupper(trim((string) $newCode));
		if ($oldCode === '' || $newCode === '' || $oldCode === $newCode) {
			return 0;
		}
		try {
			require_once 'modules/ServiceContracts/models/ModernService.php';
			ServiceContracts_ModernService::installSchema($adb);
		} catch (Exception $e) {
			return 0;
		}
		// Đồng bộ tên + hạng + tiền thưởng của các hợp đồng bị ảnh hưởng.
		$tier = self::resolveTierMeta($tierPrefix);
		$name = trim((string) $referrerName);
		$reward = $tier ? (float) $tier['reward_amount'] : null;
		$tierName = $tier ? (string) $tier['tier_name'] : '';

		$adb->pquery(
			'UPDATE bace_sc_profile SET referral_code = ?, referrer = ?,
				referral_tier_name = ?, referral_reward_amount = ?, modified_at = ?
			 WHERE UPPER(referral_code) = ?',
			array(
				$newCode,
				$name !== '' ? $name : null,
				$tierName !== '' ? $tierName : null,
				$reward,
				date('Y-m-d H:i:s'),
				$oldCode,
			)
		);
		$res = $adb->pquery(
			'SELECT COUNT(*) AS c FROM bace_sc_profile WHERE UPPER(referral_code) = ?',
			array($newCode)
		);
		return ($res && $adb->num_rows($res) > 0) ? (int) $adb->query_result($res, 0, 'c') : 0;
	}

	/**
	 * Lấy metadata hạng (tên hạng, tiền thưởng, bảo lưu) theo prefix.
	 * @return array|null
	 */
	public static function resolveTierMeta($prefix, $asOfDate = null) {
		$prefix = strtoupper(trim((string) $prefix));
		if ($prefix === '' || !preg_match('/^[A-D]$/', $prefix)) {
			return null;
		}
		$asOf = ($asOfDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $asOfDate))
			? (string) $asOfDate
			: date('Y-m-d');
		$adb = PearDatabase::getInstance();
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			HelpDesk_TagRuleEngineService::getInstance();
		} catch (Exception $e) {
			return null;
		}
		$res = $adb->pquery(
			'SELECT id, prefix, tier_name, reward_amount, retention_days, effective_from, status
			 FROM mk_affiliate_reward_tiers
			 WHERE prefix = ? AND status = ? AND effective_from <= ?
			 ORDER BY effective_from DESC LIMIT 1',
			array($prefix, 'active', $asOf)
		);
		if (!$res || $adb->num_rows($res) === 0) {
			return null;
		}
		$row = $adb->fetchByAssoc($res);
		return array(
			'id' => (string) $row['id'],
			'prefix' => strtoupper((string) $row['prefix']),
			'tier_name' => decode_html((string) $row['tier_name']),
			'reward_amount' => (float) $row['reward_amount'],
			'retention_days' => (int) $row['retention_days'],
			'effective_from' => (string) $row['effective_from'],
			'status' => (string) $row['status'],
		);
	}

	/* ------------------------------------------------------------------ query */

	/**
	 * Lấy 1 hồ sơ theo id.
	 * @return array|null
	 */
	public static function getById($id) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$id = (int) $id;
		if ($id <= 0) {
			return null;
		}
		$res = $adb->pquery(
			'SELECT id, created_date, full_name, source, phone, referral_code, tier_prefix,
				is_active, valid_from, valid_to, note, created_at, modified_at
			 FROM ' . self::TABLE . ' WHERE id = ?',
			array($id)
		);
		if (!$res || $adb->num_rows($res) === 0) {
			return null;
		}
		return self::mapRow($adb->fetchByAssoc($res));
	}

	/**
	 * Danh sách người giới thiệu (cho list view + dropdown).
	 * @param array $opts activeOnly, search, limit
	 * @return array
	 */
	public static function listReferrers(array $opts = array()) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$sql = 'SELECT id, created_date, full_name, source, phone, referral_code, tier_prefix,
			is_active, valid_from, valid_to, note, created_at, modified_at
			FROM ' . self::TABLE;
		$params = array();
		$where = array();
		if (!empty($opts['active_only'])) {
			$where[] = 'is_active = 1';
		}
		$search = isset($opts['search']) ? trim((string) $opts['search']) : '';
		if ($search !== '') {
			$where[] = '(full_name LIKE ? OR referral_code LIKE ? OR phone LIKE ? OR source LIKE ?)';
			$like = '%' . $search . '%';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if (!empty($where)) {
			$sql .= ' WHERE ' . implode(' AND ', $where);
		}
		$sql .= ' ORDER BY is_active DESC, created_date DESC, id DESC';
		if (!empty($opts['limit'])) {
			$sql .= ' LIMIT ' . (int) $opts['limit'];
		}
		$res = $adb->pquery($sql, $params);
		$out = array();
		if (!$res) {
			return $out;
		}
		while ($row = $adb->fetchByAssoc($res)) {
			$out[] = self::mapRow($row);
		}
		return $out;
	}

	/**
	 * Tra mã giới thiệu trong module Người giới thiệu.
	 * @param string $code
	 * @return array|null
	 */
	public static function findByCode($code) {
		$adb = PearDatabase::getInstance();
		self::installSchema($adb);
		$code = self::normalizeCode($code);
		if ($code === '') {
			return null;
		}
		$res = $adb->pquery(
			'SELECT id, created_date, full_name, source, phone, referral_code, tier_prefix,
				is_active, valid_from, valid_to, note, created_at, modified_at
			 FROM ' . self::TABLE . ' WHERE UPPER(referral_code) = ? LIMIT 1',
			array($code)
		);
		if (!$res || $adb->num_rows($res) === 0) {
			return null;
		}
		return self::mapRow($adb->fetchByAssoc($res));
	}

	/**
	 * Tra mã giới thiệu + kiểm tra bật/tắt và hạn hiệu lực.
	 * @param string $code
	 * @param string|null $asOfDate Y-m-d
	 * @return array{row:?array,status:string,message:string}
	 *   status: ok | not_found | inactive | not_yet | expired
	 */
	public static function checkCode($code, $asOfDate = null) {
		$row = self::findByCode($code);
		if (!$row) {
			return array('row' => null, 'status' => 'not_found', 'message' => 'Mã giới thiệu không tồn tại.');
		}
		$asOf = ($asOfDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $asOfDate))
			? (string) $asOfDate
			: date('Y-m-d');
		if ((int) $row['is_active'] !== 1) {
			return array('row' => $row, 'status' => 'inactive', 'message' => 'Mã giới thiệu đã tắt.');
		}
		$validFrom = trim((string) $row['valid_from']);
		$validTo = trim((string) $row['valid_to']);
		if ($validFrom !== '' && $asOf < $validFrom) {
			return array(
				'row' => $row,
				'status' => 'not_yet',
				'message' => 'Mã giới thiệu chỉ hoạt động từ ngày ' . $validFrom . '.',
			);
		}
		if ($validTo !== '' && $asOf > $validTo) {
			return array(
				'row' => $row,
				'status' => 'expired',
				'message' => 'Mã giới thiệu đã hết hạn (hết hiệu lực ngày ' . $validTo . ').',
			);
		}
		return array('row' => $row, 'status' => 'ok', 'message' => '');
	}

	/* ------------------------------------------------------------------ mapping */

	protected static function mapRow(array $row) {
		$prefix = self::normalizeTier(isset($row['tier_prefix']) ? $row['tier_prefix'] : self::DEFAULT_TIER);
		$tier = self::resolveTierMeta($prefix);
		return array(
			'id' => (int) $row['id'],
			'created_date' => (string) $row['created_date'],
			'full_name' => self::decodeText(isset($row['full_name']) ? $row['full_name'] : ''),
			'source' => self::decodeText(isset($row['source']) ? $row['source'] : ''),
			'phone' => self::decodeText(isset($row['phone']) ? $row['phone'] : ''),
			'referral_code' => strtoupper(trim((string) $row['referral_code'])),
			'tier_prefix' => $prefix,
			'tier_name' => $tier ? $tier['tier_name'] : '',
			'reward_amount' => $tier ? (float) $tier['reward_amount'] : null,
			'retention_days' => $tier ? (int) $tier['retention_days'] : 180,
			'is_active' => ((int) $row['is_active'] === 1),
			'valid_from' => trim((string) $row['valid_from']),
			'valid_to' => trim((string) $row['valid_to']),
			'note' => self::decodeText(isset($row['note']) ? $row['note'] : ''),
			'created_at' => (string) $row['created_at'],
			'modified_at' => (string) $row['modified_at'],
		);
	}

	/**
	 * Chuyển hồ sơ người giới thiệu sang định dạng option của dropdown "Người giới thiệu"
	 * (giống cấu trúc option của listReferrerOptions() bên ModernService).
	 * @return array
	 */
	public static function toReferrerOption(array $row) {
		return array(
			'id' => 'referrer-' . (int) $row['id'],
			'origin' => 'referrer',
			'affiliate_code' => strtoupper(trim((string) $row['referral_code'])),
			'full_name' => self::decodeText(isset($row['full_name']) ? $row['full_name'] : ''),
			'phone' => self::decodeText(isset($row['phone']) ? $row['phone'] : ''),
			'email' => '',
			'sale_owner' => '',
			'source' => self::decodeText(isset($row['source']) ? $row['source'] : ''),
			'affiliate_tier_prefix' => self::normalizeTier(isset($row['tier_prefix']) ? $row['tier_prefix'] : self::DEFAULT_TIER),
			'tier_name' => isset($row['tier_name']) ? (string) $row['tier_name'] : '',
			'reward_amount' => isset($row['reward_amount']) && $row['reward_amount'] !== null
				? (float) $row['reward_amount']
				: null,
			'retention_days' => isset($row['retention_days']) ? (int) $row['retention_days'] : 180,
			'is_active' => !empty($row['is_active']),
			'valid_from' => isset($row['valid_from']) ? (string) $row['valid_from'] : '',
			'valid_to' => isset($row['valid_to']) ? (string) $row['valid_to'] : '',
			'label' => self::decodeText(isset($row['full_name']) ? $row['full_name'] : '')
				?: strtoupper(trim((string) $row['referral_code'])),
		);
	}

	/**
	 * Option của mọi người giới thiệu (chỉ những mã đang bật và trong hạn).
	 * @param string|null $asOfDate
	 * @return array
	 */
	public static function listActiveOptions($asOfDate = null) {
		$asOf = ($asOfDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $asOfDate))
			? (string) $asOfDate
			: date('Y-m-d');
		$out = array();
		foreach (self::listReferrers(array('active_only' => true)) as $row) {
			$check = self::checkCode($row['referral_code'], $asOf);
			if ($check['status'] !== 'ok') {
				continue;
			}
			$out[] = self::toReferrerOption($row);
		}
		return $out;
	}
}
