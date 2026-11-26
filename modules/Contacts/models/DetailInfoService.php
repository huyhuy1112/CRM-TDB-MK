<?php
/*+***********************************************************************************
 * Contacts — Thông tin chi tiết khách hàng (gộp trường từ danh sách vào trang chi tiết).
 *************************************************************************************/

class Contacts_DetailInfoService {

	/**
	 * Trả về danh sách field (label => value) cho panel "Thông tin chi tiết khách hàng".
	 */
	public static function getFields($contactId) {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			return array();
		}
		$adb = PearDatabase::getInstance();
		// Bảng/cột profile có thể khác nhau giữa môi trường → chỉ SELECT cột thật sự có.
		$hasProfile = self::tableExists($adb, 'bace_contact_profile');
		$hasBusinessModel = $hasProfile && self::columnExists($adb, 'bace_contact_profile', 'business_model');
		$hasNextAction = $hasProfile && self::columnExists($adb, 'bace_contact_profile', 'next_action');
		$profileJoin = $hasProfile
			? 'LEFT JOIN bace_contact_profile cp ON cp.contactid = cd.contactid'
			: '';
		$businessCol = $hasBusinessModel ? 'cp.business_model AS contact_business_model,' : "'' AS contact_business_model,";
		$nextActionCol = $hasNextAction ? 'cp.next_action AS contact_next_action,' : "'' AS contact_next_action,";
		$res = null;
		try {
			$res = $adb->pquery(
				'SELECT cd.contactid, cd.contact_no, cd.firstname, cd.lastname, cd.title, cd.email,
						cd.phone, cd.mobile, cd.accountid,
						ce.smownerid, ce.createdtime, ce.modifiedtime, ce.description,
						ca.mailingstreet, ca.mailingcity, ca.mailingstate, ca.mailingcountry,
						cf.thoigian_dangky, cf.da_cap_bang, cf.da_cap_tai_khoan,
						cf.edubit_progress_pct, cf.edubit_activated_at, cf.edubit_expires_at, cf.online_status,
						' . $businessCol . ' ' . $nextActionCol . '
						acc.accountname
				 FROM vtiger_contactdetails cd
					INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0
					LEFT JOIN vtiger_contactaddress ca ON ca.contactaddressid = cd.contactid
					LEFT JOIN vtiger_contactscf cf ON cf.contactid = cd.contactid
					' . $profileJoin . '
					LEFT JOIN vtiger_account acc ON acc.accountid = cd.accountid
				 WHERE cd.contactid = ? LIMIT 1',
				array($contactId)
			);
		} catch (Exception $e) {
			$res = null;
		}
		if (!$res || $adb->num_rows($res) < 1) {
			return array();
		}
		// ADODB: sau num_rows() con trỏ có thể đang ở EOF → MoveFirst trước khi đọc.
		if (is_object($res) && method_exists($res, 'MoveFirst')) {
			$res->MoveFirst();
		}
		$row = $adb->fetchByAssoc($res, -1, false);
		if (!is_array($row) || empty($row)) {
			// Fallback: đọc từng cột bằng query_result (ổn định hơn trên một số driver).
			$row = array(
				'contactid' => $adb->query_result($res, 0, 'contactid'),
				'contact_no' => $adb->query_result($res, 0, 'contact_no'),
				'firstname' => $adb->query_result($res, 0, 'firstname'),
				'lastname' => $adb->query_result($res, 0, 'lastname'),
				'title' => $adb->query_result($res, 0, 'title'),
				'email' => $adb->query_result($res, 0, 'email'),
				'phone' => $adb->query_result($res, 0, 'phone'),
				'mobile' => $adb->query_result($res, 0, 'mobile'),
				'accountid' => $adb->query_result($res, 0, 'accountid'),
				'smownerid' => $adb->query_result($res, 0, 'smownerid'),
				'createdtime' => $adb->query_result($res, 0, 'createdtime'),
				'modifiedtime' => $adb->query_result($res, 0, 'modifiedtime'),
				'description' => $adb->query_result($res, 0, 'description'),
				'mailingstreet' => $adb->query_result($res, 0, 'mailingstreet'),
				'mailingcity' => $adb->query_result($res, 0, 'mailingcity'),
				'mailingstate' => $adb->query_result($res, 0, 'mailingstate'),
				'mailingcountry' => $adb->query_result($res, 0, 'mailingcountry'),
				'thoigian_dangky' => $adb->query_result($res, 0, 'thoigian_dangky'),
				'da_cap_bang' => $adb->query_result($res, 0, 'da_cap_bang'),
				'da_cap_tai_khoan' => $adb->query_result($res, 0, 'da_cap_tai_khoan'),
				'edubit_progress_pct' => $adb->query_result($res, 0, 'edubit_progress_pct'),
				'edubit_activated_at' => $adb->query_result($res, 0, 'edubit_activated_at'),
				'edubit_expires_at' => $adb->query_result($res, 0, 'edubit_expires_at'),
				'online_status' => $adb->query_result($res, 0, 'online_status'),
				'contact_business_model' => $adb->query_result($res, 0, 'contact_business_model'),
				'contact_next_action' => $adb->query_result($res, 0, 'contact_next_action'),
				'accountname' => $adb->query_result($res, 0, 'accountname'),
			);
		}

		$first = decode_html((string)$row['firstname']);
		$last = decode_html((string)$row['lastname']);
		$name = trim($last . ' ' . $first);
		if ($name === '' || $name === '.') {
			$name = $last !== '' ? $last : ($first !== '' ? $first : '—');
		}
		$phone = decode_html((string)$row['phone']);
		if ($phone === '' || $phone === '--') {
			$phone = decode_html((string)$row['mobile']);
		}
		$addressParts = array();
		foreach (array('mailingstreet', 'mailingcity', 'mailingstate', 'mailingcountry') as $key) {
			$part = decode_html(trim((string)(isset($row[$key]) ? $row[$key] : '')));
			if ($part !== '' && $part !== '-' && $part !== '--') {
				$addressParts[] = $part;
			}
		}

		$ownerId = (int)$row['smownerid'];
		$ownerLabel = self::ownerLabel($ownerId);

		$businessModel = trim(decode_html((string)(isset($row['contact_business_model']) ? $row['contact_business_model'] : '')));
		if ($businessModel === '') {
			$businessModel = self::businessModelFromLead($contactId);
		}
		if ($businessModel !== '') {
			require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
			$businessModel = Vtiger_BusinessModel_Helper::normalize($businessModel);
		}

		$tags = array();
		try {
			$tags = self::contactTags($contactId);
		} catch (Exception $e) {
			$tags = array();
		} catch (Error $e) {
			$tags = array();
		}
		$groups = self::tagLabels($tags, 'customerType');
		$segments = self::tagLabels($tags, 'nvlSegment');
		$statuses = self::tagLabels($tags, 'customerStatus');
		$tiers = self::tagLabels($tags, 'tier');
		$classTagList = self::tagLabelList($tags, 'classTag');
		$classTags = implode(', ', $classTagList);
		$materialTags = self::tagLabels($tags, 'material');
		$franchiseTags = self::tagLabels($tags, 'franchise');

		$courseCount = count($classTagList);
		$allTagsLabel = implode(', ', $tags);

		$fields = array();
		$fields[] = self::field('Mã khách hàng', trim(decode_html((string)$row['contact_no'])));
		$fields[] = self::field('Họ và tên', $name);
		$fields[] = self::field('Chức danh', trim(decode_html((string)$row['title'])));
		$fields[] = self::field('Số điện thoại', $phone);
		$fields[] = self::field('Email', trim(decode_html((string)$row['email'])));
		$fields[] = self::field('Địa chỉ', implode(', ', $addressParts));
		$fields[] = self::field('Khu vực', trim(decode_html((string)$row['mailingcity'])));
		$fields[] = self::field('Công ty', trim(decode_html((string)$row['accountname'])));
		$fields[] = self::field('Loại khách hàng', $groups);
		$fields[] = self::field('Nhóm NVL / Kênh', $segments);
		$fields[] = self::field('Tình trạng khách hàng', $statuses);
		$fields[] = self::field('Hạng khách hàng', $tiers);
		$fields[] = self::field('Tag lớp học', $classTags);
		$fields[] = self::field('Tag nguyên liệu', $materialTags);
		$fields[] = self::field('Tag nhượng quyền', $franchiseTags);
		$fields[] = self::field('Toàn bộ tag', $allTagsLabel);
		$fields[] = self::field('Mô hình kinh doanh', $businessModel);
		$fields[] = self::field('Phụ trách', $ownerLabel);
		$fields[] = self::field('Ngày tạo', self::formatDate((string)$row['createdtime']));
		$fields[] = self::field('Ngày chuyển đổi', self::formatDate((string)$row['modifiedtime']));
		$fields[] = self::field('Thời gian đăng ký', self::formatDate((string)$row['thoigian_dangky']));
		$fields[] = self::field('Số khóa học', $courseCount > 0 ? (string)$courseCount : '');
		$fields[] = self::field('Đã cấp bằng', trim(decode_html((string)$row['da_cap_bang'])));
		$fields[] = self::field('Đã cấp tài khoản', trim(decode_html((string)$row['da_cap_tai_khoan'])));
		$fields[] = self::field('Tiến độ Edubit', self::edubitProgress($row));
		$fields[] = self::field('Trạng thái online', trim(decode_html((string)$row['online_status'])));
		$fields[] = self::field('Hành động tiếp theo', trim(decode_html((string)$row['contact_next_action'])));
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

	protected static function columnExists($adb, $table, $column) {
		static $cache = array();
		$key = $table . '.' . $column;
		if (isset($cache[$key])) {
			return $cache[$key];
		}
		$exists = false;
		try {
			$res = $adb->pquery('SHOW COLUMNS FROM ' . $table . ' LIKE ?', array($column));
			$exists = ($res && $adb->num_rows($res) > 0);
		} catch (Exception $e) {
			$exists = false;
		}
		$cache[$key] = $exists;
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

	protected static function businessModelFromLead($contactId) {
		$adb = PearDatabase::getInstance();
		if (!self::tableExists($adb, 'bace_lead_profile')) {
			return '';
		}
		$res = $adb->pquery(
			"SELECT business_model FROM bace_lead_profile
			 WHERE contact_id = ? AND business_model IS NOT NULL AND TRIM(business_model) <> ''
			 ORDER BY leadid DESC LIMIT 1",
			array((int)$contactId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return '';
		}
		return trim(decode_html((string)$adb->query_result($res, 0, 'business_model')));
	}

	protected static function contactTags($contactId) {
		require_once 'modules/Contacts/helpers/ContactTagCatalog.php';
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			"SELECT t.tag FROM vtiger_freetagged_objects fo
			 INNER JOIN vtiger_freetags t ON t.id = fo.tag_id
			 WHERE fo.module = 'Contacts' AND fo.object_id = ?",
			array((int)$contactId)
		);
		$out = array();
		for ($i = 0; $i < $adb->num_rows($res); $i++) {
			$tag = trim(decode_html((string)$adb->query_result($res, $i, 'tag')));
			if ($tag !== '' && Contacts_ContactTagCatalog::isAllowed($tag)) {
				$out[] = $tag;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * Gom label các tag theo nhóm (giống cột trên danh sách khách hàng).
	 */
	protected static function tagLabelList(array $tags, $category) {
		$map = self::tagCatalog();
		$out = array();
		foreach ($tags as $tag) {
			$key = Contacts_ContactTagCatalog::normalizeKey($tag);
			if ($key === '' || !isset($map[$key])) {
				continue;
			}
			if (!isset($map[$key]['cat']) || $map[$key]['cat'] !== $category) {
				continue;
			}
			$out[] = $map[$key]['vi'];
		}
		return array_values(array_unique($out));
	}

	protected static function tagLabels(array $tags, $category) {
		return implode(', ', self::tagLabelList($tags, $category));
	}

	/** Nhãn tiếng Việt của các tag + nhóm (nhóm theo danh sách khách hàng). */
	protected static function tagCatalog() {
		return array(
			'ca_nhan' => array('vi' => 'Cá nhân', 'cat' => 'customerType'),
			'cong_ty' => array('vi' => 'Công ty', 'cat' => 'customerType'),
			'miutea' => array('vi' => 'Miutea', 'cat' => 'nvlSegment'),
			'khach_le' => array('vi' => 'Khách lẻ', 'cat' => 'nvlSegment'),
			'moi_quen' => array('vi' => 'CH - Mới quen', 'cat' => 'customerStatus'),
			'da_co_quan_he' => array('vi' => 'Đã có quan hệ', 'cat' => 'customerStatus'),
			'co_quan' => array('vi' => 'Đã có quán', 'cat' => 'customerStatus'),
			'chuan_bi_mo' => array('vi' => 'Chưa có quán', 'cat' => 'customerStatus'),
			'gia_dinh' => array('vi' => 'Gia đình', 'cat' => 'customerStatus'),
			'chua_mqbh' => array('vi' => 'Chưa MQBH', 'cat' => 'classTag'),
			'da_tg_free' => array('vi' => 'Đã TG FREE', 'cat' => 'classTag'),
			'da_tg_fb1' => array('vi' => 'Đã TG F&B1', 'cat' => 'classTag'),
			'thu_3' => array('vi' => 'THỨ 3', 'cat' => 'classTag'),
			'pcth' => array('vi' => 'PCTH', 'cat' => 'classTag'),
			'da_pcth' => array('vi' => 'Đã PCTH', 'cat' => 'classTag'),
			'da_pcthcb' => array('vi' => 'Đã PCTHCB', 'cat' => 'classTag'),
			'da_mqbb' => array('vi' => 'Đã MQBB', 'cat' => 'classTag'),
			'da_990k' => array('vi' => 'Đã 990k', 'cat' => 'classTag'),
			'gd14_moi_dang_ky' => array('vi' => '990k — Mới đăng ký', 'cat' => 'classTag'),
			'gd14_chua_xep_buoi' => array('vi' => '990k — Chưa xếp buổi học', 'cat' => 'classTag'),
			'gd14_da_xac_nhan_lich' => array('vi' => '990k — Đã xác nhận lịch học', 'cat' => 'classTag'),
			'gd14_khong_tham_gia' => array('vi' => '990k — Không tham gia lớp học', 'cat' => 'classTag'),
			'gd14_da_tham_gia' => array('vi' => '990k — Đã tham gia lớp học', 'cat' => 'classTag'),
			'combo_mo_quan' => array('vi' => 'Combo giải pháp mở quán', 'cat' => 'classTag'),
			'mien_phi_offline' => array('vi' => 'Miễn phí Offline', 'cat' => 'classTag'),
			'mien_phi_online' => array('vi' => 'Miễn phí Online', 'cat' => 'classTag'),
			'van_hanh' => array('vi' => 'Vận hành', 'cat' => 'classTag'),
			'mkt' => array('vi' => 'MKT', 'cat' => 'classTag'),
			'lop_khac' => array('vi' => 'Lớp khác', 'cat' => 'classTag'),
			'tiem_nang' => array('vi' => 'Tiềm năng', 'cat' => 'material'),
			'mua_lan_dau' => array('vi' => 'Mua lần đầu', 'cat' => 'material'),
			'mua_lai' => array('vi' => 'Mua lại', 'cat' => 'material'),
			'mua_on_dinh' => array('vi' => 'Mua ổn định', 'cat' => 'material'),
			'dang_cham_soc' => array('vi' => 'Đang chăm sóc', 'cat' => 'material'),
			'dang_tu_van' => array('vi' => 'Đang tư vấn', 'cat' => 'franchise'),
			'nhuong_quyen' => array('vi' => 'Nhượng quyền', 'cat' => 'franchise'),
			'da_ky_quy' => array('vi' => 'Đã Ký Quỹ', 'cat' => 'franchise'),
			'vang' => array('vi' => 'Vàng', 'cat' => 'tier'),
			'bac' => array('vi' => 'Bạc', 'cat' => 'tier'),
			'dong' => array('vi' => 'Đồng', 'cat' => 'tier'),
		);
	}

	protected static function edubitProgress(array $row) {
		$pct = isset($row['edubit_progress_pct']) ? (int)$row['edubit_progress_pct'] : 0;
		if ($pct <= 0) {
			return '';
		}
		return $pct . '%';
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
}
