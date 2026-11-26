<?php
/*+***********************************************************************************
 * Accounts (Danh sách chủ quán) — Thông tin chi tiết (gộp trường vào trang chi tiết).
 * Port từ modules/Contacts/models/DetailInfoService.php.
 *************************************************************************************/

class Accounts_DetailInfoService {

	/**
	 * Trả về danh sách field (label => value) cho panel "Thông tin chi tiết chủ quán".
	 */
	public static function getFields($accountId) {
		$accountId = (int)$accountId;
		if ($accountId <= 0) {
			return array();
		}
		$adb = PearDatabase::getInstance();

		$hasProfile = self::tableExists($adb, 'bace_acc_profile');
		$hasCf = self::tableExists($adb, 'vtiger_accountscf');
		$hasBillAds = self::tableExists($adb, 'vtiger_accountbillads');

		$profileJoin = $hasProfile
			? 'LEFT JOIN bace_acc_profile ap ON ap.accountid = a.accountid'
			: '';
		$billJoin = $hasBillAds
			? 'LEFT JOIN vtiger_accountbillads ba ON ba.accountaddressid = a.accountid'
			: '';
		$cfCols = $hasCf
			? 'cf.tb_store_address, cf.tb_party_b_name, cf.tb_party_b_phone, cf.tb_party_b_cccd,
				cf.tb_contract_no, cf.tb_sign_date, cf.tb_term_years, cf.tb_party_b_email,'
			: "'' AS tb_store_address, '' AS tb_party_b_name, '' AS tb_party_b_phone, '' AS tb_party_b_cccd,
				'' AS tb_contract_no, '' AS tb_sign_date, '' AS tb_term_years, '' AS tb_party_b_email,";
		$profileCols = $hasProfile
			? 'ap.received_date, ap.business_note, ap.franchise_status, ap.customer_type,
				ap.data_source, ap.referrer, ap.contact_status, ap.interaction_materials,
				ap.next_action, ap.last_touch,'
			: "'' AS received_date, '' AS business_note, '' AS franchise_status, '' AS customer_type,
				'' AS data_source, '' AS referrer, '' AS contact_status, '' AS interaction_materials,
				'' AS next_action, '' AS last_touch,";
		$billCols = $hasBillAds
			? 'ba.bill_street, ba.bill_city, ba.bill_state, ba.bill_country,'
			: "'' AS bill_street, '' AS bill_city, '' AS bill_state, '' AS bill_country,";

		$res = null;
		try {
			$res = $adb->pquery(
				'SELECT a.accountid, a.account_no, a.accountname, a.account_type, a.phone, a.otherphone,
						a.email1, a.email2, a.website, a.fax, a.employees, a.industry, a.annualrevenue,
						a.rating, a.ownership, a.parentid,
						ce.smownerid, ce.createdtime, ce.modifiedtime, ce.description,
						' . $profileCols . ' ' . $cfCols . ' ' . $billCols . '
						parent.accountname AS parent_name
				 FROM vtiger_account a
					INNER JOIN vtiger_crmentity ce ON ce.crmid = a.accountid AND ce.deleted = 0
					' . $profileJoin . '
					' . ($hasCf ? 'LEFT JOIN vtiger_accountscf cf ON cf.accountid = a.accountid' : '') . '
					' . $billJoin . '
					LEFT JOIN vtiger_account parent ON parent.accountid = a.parentid
				 WHERE a.accountid = ? LIMIT 1',
				array($accountId)
			);
		} catch (Exception $e) {
			$res = null;
		}
		if (!$res || $adb->num_rows($res) < 1) {
			return array();
		}
		if (is_object($res) && method_exists($res, 'MoveFirst')) {
			$res->MoveFirst();
		}
		$row = $adb->fetchByAssoc($res, -1, false);
		if (!is_array($row) || empty($row)) {
			$row = array();
			foreach (array(
				'accountid', 'account_no', 'accountname', 'account_type', 'phone', 'otherphone',
				'email1', 'email2', 'website', 'fax', 'employees', 'industry', 'annualrevenue',
				'rating', 'ownership', 'parentid',
				'smownerid', 'createdtime', 'modifiedtime', 'description',
				'received_date', 'business_note', 'franchise_status', 'customer_type',
				'data_source', 'referrer', 'contact_status', 'interaction_materials',
				'next_action', 'last_touch',
				'tb_store_address', 'tb_party_b_name', 'tb_party_b_phone', 'tb_party_b_cccd',
				'tb_contract_no', 'tb_sign_date', 'tb_term_years', 'tb_party_b_email',
				'bill_street', 'bill_city', 'bill_state', 'bill_country',
				'parent_name',
			) as $col) {
				$row[$col] = $adb->query_result($res, 0, $col);
			}
		}

		$name = trim(decode_html((string)$row['accountname']));
		$phone = trim(decode_html((string)$row['phone']));
		if ($phone === '' || $phone === '--') {
			$phone = trim(decode_html((string)$row['otherphone']));
		}

		$addressParts = array();
		foreach (array('bill_street', 'bill_city', 'bill_state', 'bill_country') as $key) {
			$part = trim(decode_html((string)(isset($row[$key]) ? $row[$key] : '')));
			if ($part !== '' && $part !== '-' && $part !== '--') {
				$addressParts[] = $part;
			}
		}

		$ownerId = (int)$row['smownerid'];
		$ownerLabel = self::ownerLabel($ownerId);

		$tags = array();
		try {
			$tags = self::accountTags($accountId);
		} catch (Exception $e) {
			$tags = array();
		} catch (Error $e) {
			$tags = array();
		}

		$fields = array();
		$fields[] = self::field('Mã khách hàng', trim(decode_html((string)$row['account_no'])));
		$fields[] = self::field('Tên chủ quán', $name);
		$fields[] = self::field('Loại hình', trim(decode_html((string)$row['account_type'])));
		$fields[] = self::field('Số điện thoại', $phone);
		$fields[] = self::field('Email', trim(decode_html((string)$row['email1'])));
		$fields[] = self::field('Website', trim(decode_html((string)$row['website'])));
		$fields[] = self::field('Địa chỉ', implode(', ', $addressParts));
		$fields[] = self::field('Địa chỉ cửa hàng', trim(decode_html((string)$row['tb_store_address'])));
		// Bỏ field hợp đồng (Chủ HĐ / SĐT / Email / CCCD / Số HĐ / Ngày ký / Thời hạn) — phần HĐ đã gỡ khỏi UI.
		$fields[] = self::field('Loại khách hàng', trim(decode_html((string)$row['customer_type'])));
		$fields[] = self::field('Nguồn khách hàng', trim(decode_html((string)$row['data_source'])));
		$fields[] = self::field('Người giới thiệu', trim(decode_html((string)$row['referrer'])));
		$fields[] = self::field('Tình trạng liên hệ', trim(decode_html((string)$row['contact_status'])));
		$fields[] = self::field('Tình trạng nhượng quyền', trim(decode_html((string)$row['franchise_status'])));
		$fields[] = self::field('Nguyên liệu tương tác', trim(decode_html((string)$row['interaction_materials'])));
		$fields[] = self::field('Hành động tiếp theo', trim(decode_html((string)$row['next_action'])));
		$fields[] = self::field('Ngày nhận', self::formatDate((string)$row['received_date']));
		$fields[] = self::field('Tag', implode(', ', $tags));
		$fields[] = self::field('Phụ trách', $ownerLabel);
		$fields[] = self::field('Ngày tạo', self::formatDate((string)$row['createdtime']));
		$fields[] = self::field('Ngày cập nhật', self::formatDate((string)$row['modifiedtime']));
		$fields[] = self::field('Last Touch', self::formatDateTime((string)$row['last_touch']));
		$fields[] = self::field('Ghi chú kinh doanh', trim(decode_html((string)$row['business_note'])));
		$fields[] = self::field('Ghi chú', trim(decode_html((string)$row['description'])));

		return $fields;
	}

	protected static function field($label, $value) {
		$value = trim((string)$value);
		// DB đôi khi lưu chữ "NULL" / placeholder — coi như rỗng để template không render.
		if ($value === '' || strcasecmp($value, 'null') === 0 || $value === '-' || $value === '--') {
			$value = '';
		}
		return array(
			'label' => $label,
			'value' => $value,
		);
	}

	protected static function tableExists($adb, $table) {
		static $cache = array();
		if (isset($cache[$table])) {
			return $cache[$table];
		}
		$exists = false;
		try {
			$res = $adb->pquery('SHOW TABLES LIKE ?', array($table));
			$exists = ($res && $adb->num_rows($res) > 0);
		} catch (Exception $e) {
			$exists = false;
		}
		$cache[$table] = $exists;
		return $exists;
	}

	protected static function ownerLabel($ownerId) {
		$ownerId = (int)$ownerId;
		if ($ownerId <= 0) {
			return '';
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT userlabel, first_name, last_name FROM vtiger_users WHERE id = ? LIMIT 1',
			array($ownerId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return '';
		}
		$label = trim((string)$adb->query_result($res, 0, 'userlabel'));
		if ($label === '') {
			$label = trim((string)$adb->query_result($res, 0, 'first_name') . ' ' . (string)$adb->query_result($res, 0, 'last_name'));
		}
		return $label;
	}

	/** Tag của chủ quán (module = 'Accounts'). */
	protected static function accountTags($accountId) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			"SELECT t.tag FROM vtiger_freetagged_objects fo
			 INNER JOIN vtiger_freetags t ON t.id = fo.tag_id
			 WHERE fo.module = 'Accounts' AND fo.object_id = ?",
			array((int)$accountId)
		);
		$out = array();
		for ($i = 0; $i < $adb->num_rows($res); $i++) {
			$tag = trim(decode_html((string)$adb->query_result($res, $i, 'tag')));
			if ($tag !== '') {
				$out[] = $tag;
			}
		}
		return array_values(array_unique($out));
	}

	protected static function formatDate($raw) {
		$raw = trim((string)$raw);
		if ($raw === '' || $raw === '0000-00-00 00:00:00' || $raw === '0000-00-00') {
			return '';
		}
		$time = strtotime($raw);
		if ($time === false) {
			return $raw;
		}
		return date('d/m/Y', $time);
	}

	protected static function formatDateTime($raw) {
		$raw = trim((string)$raw);
		if ($raw === '' || $raw === '0000-00-00 00:00:00' || $raw === '0000-00-00') {
			return '';
		}
		$time = strtotime($raw);
		if ($time === false) {
			return $raw;
		}
		return date('d/m/Y H:i', $time);
	}
}
