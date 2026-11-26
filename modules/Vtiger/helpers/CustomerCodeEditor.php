<?php
/*+***********************************************************************************
 * Sửa mã khách hàng (Contacts.contact_no / Accounts.account_no).
 *
 * - Chỉ Admin + role Sales + Kế toán được sửa.
 * - Sau khi sửa, mã mới được đồng bộ sang mọi nơi đang lưu snapshot mã khách:
 *   vtiger_salesorder.customerno, vtiger_invoice.customerno (theo contact_id / account_id).
 *************************************************************************************/

class Vtiger_CustomerCodeEditor_Helper {

	/** Module → cột lưu mã khách. */
	protected static $columnMap = array(
		'Contacts' => array('table' => 'vtiger_contactdetails', 'column' => 'contact_no', 'idColumn' => 'contactid'),
		'Accounts' => array('table' => 'vtiger_account', 'column' => 'account_no', 'idColumn' => 'accountid'),
	);

	/**
	 * Admin + Sales + Kế toán được quyền sửa mã khách hàng.
	 * @return bool
	 */
	public static function canEdit() {
		global $current_user;
		if (empty($current_user) || empty($current_user->id)) {
			return false;
		}
		if (!empty($current_user->is_admin)
			&& ($current_user->is_admin === true || $current_user->is_admin === 'on')) {
			return true;
		}

		// Thu thập role + profile hiện tại để so khớp.
		$names = array();
		$roleName = '';
		if (!empty($current_user->roleid) && function_exists('getRoleName')) {
			$roleName = (string) getRoleName($current_user->roleid);
		}
		if (class_exists('Users_Record_Model')) {
			try {
				$userModel = Users_Record_Model::getCurrentUserModel();
				if ($userModel) {
					if ($roleName === '' && method_exists($userModel, 'getUserRoleName')) {
						$roleName = (string) $userModel->getUserRoleName();
					}
					if (method_exists($userModel, 'getProfileName')) {
						$names[] = (string) $userModel->getProfileName();
					}
				}
			} catch (Exception $e) {
				// ignore
			} catch (Error $e) {
				// ignore
			}
		}
		if ($roleName !== '') {
			$names[] = $roleName;
		}
		// Profile (NK Sale, NK KTT…) — fallback khi role không khớp.
		$profileName = self::currentProfileName();
		if ($profileName !== '') {
			$names[] = $profileName;
		}

		foreach ($names as $name) {
			if (self::roleCanEditCustomerCode($name)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Tên profile (NK Sale, NK KTT…) của user hiện tại.
	 * @return string
	 */
	protected static function currentProfileName() {
		global $adb, $current_user;
		if (empty($current_user) || empty($current_user->id)) {
			return '';
		}
		try {
			$res = $adb->pquery(
				'SELECT p.profilename
				 FROM vtiger_users u
				 INNER JOIN vtiger_profiles2gn p2g ON p2g.userid = u.id
				 INNER JOIN vtiger_profile p ON p.profileid = p2g.profileid
				 WHERE u.id = ? LIMIT 1',
				array((int) $current_user->id)
			);
			if ($res && $adb->num_rows($res) > 0) {
				return trim(decode_html((string) $adb->query_result($res, 0, 'profilename')));
			}
		} catch (Exception $e) {
			return '';
		} catch (Error $e) {
			return '';
		}
		return '';
	}

	/**
	 * Role / profile nào được sửa mã khách hàng.
	 *  - Sale, Sale Manager (NK Sale / NK Sale Manager)
	 *  - Ke toan (NK Ke toan), KTT (NK KTT - kế toán trưởng)
	 * @param string $name
	 * @return bool
	 */
	public static function roleCanEditCustomerCode($name) {
		$raw = trim((string) $name);
		if ($raw === '') {
			return false;
		}
		if (stripos($raw, 'sale') !== false) {
			return true;
		}
		$fold = self::foldName($raw);
		foreach (array('ke toan', 'ketoan', 'ktt', 'accounting', 'accountant') as $needle) {
			if (strpos($fold, $needle) !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inject cấu hình sửa mã khách hàng cho Detail view (Contacts / Accounts).
	 * @param Vtiger_Viewer $viewer
	 * @param string $module Contacts|Accounts
	 * @param int $recordId
	 */
	public static function assignToViewer($viewer, $module, $recordId) {
		$recordId = (int) $recordId;
		$code = '';
		if ($recordId > 0) {
			$code = self::readCode($module, $recordId);
		}
		$config = array(
			'module' => (string) $module,
			'id' => $recordId,
			'code' => $code,
			'canEdit' => self::canEdit() ? 1 : 0,
		);
		$viewer->assign('MK_CUSTOMER_CODE_EDIT_JSON', json_encode($config));
		return $config;
	}

	/**
	 * Bỏ dấu tiếng Việt + lowercase để so khớp role.
	 * @return string
	 */
	protected static function foldName($value) {
		$value = (string) $value;
		// "Đ"/"đ" là 1 codepoint riêng, không phải dấu thanh.
		$value = str_replace(array("\u{0110}", "\u{0111}"), 'd', $value);
		if (class_exists('Normalizer')) {
			$normalized = @Normalizer::normalize($value, Normalizer::FORM_D);
			if ($normalized !== false && $normalized !== null) {
				$value = $normalized;
			}
		}
		// Bỏ toàn bộ dấu thanh (dấu là các combining mark).
		$value = preg_replace('/\p{Mn}+/u', '', $value);
		return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
	}

	/**
	 * Chuẩn hóa mã nhập: bỏ khoảng trắng thừa, giữ chữ/số/_/-/. và dấu chấm.
	 * @return string
	 */
	public static function normalizeCode($raw) {
		$code = trim(decode_html((string) $raw));
		$code = preg_replace('/\s+/', ' ', $code);
		return trim((string) $code);
	}

	/**
	 * Mã hợp lệ: 1–100 ký tự, không chứa ký tự điều khiển / dấu ngoặc.
	 * @return bool
	 */
	public static function isValidCode($code) {
		$code = (string) $code;
		if ($code === '' || $code === '—' || $code === '--') {
			return false;
		}
		$length = function_exists('mb_strlen') ? mb_strlen($code, 'UTF-8') : strlen($code);
		if ($length <= 0 || $length > 100) {
			return false;
		}
		// Cho phép chữ (kể cả tiếng Việt), số và _ - . / (khoảng trắng).
		return (bool) preg_match('/^[\p{L}\p{N}_\-\.\/ ]+$/u', $code);
	}

	/**
	 * Mã đã tồn tại ở module khác chưa?
	 * @return bool
	 */
	public static function codeExists($module, $code, $excludeRecordId = 0) {
		global $adb;
		$spec = self::$columnMap[$module];
		if (!$spec) {
			return false;
		}
		$code = trim((string) $code);
		if ($code === '') {
			return false;
		}
		try {
			$res = $adb->pquery(
				'SELECT ' . $spec['idColumn'] . ' FROM ' . $spec['table'] . '
				 WHERE UPPER(TRIM(IFNULL(' . $spec['column'] . ', \'\'))) = ?
				 LIMIT 1',
				array(strtoupper($code))
			);
			if ($res && $adb->num_rows($res) > 0) {
				return (int) $adb->query_result($res, 0, $spec['idColumn']) !== (int) $excludeRecordId;
			}
		} catch (Exception $e) {
			return false;
		} catch (Error $e) {
			return false;
		}
		return false;
	}

	/**
	 * Đọc mã khách hiện tại.
	 * @return string
	 */
	public static function readCode($module, $recordId) {
		global $adb;
		$spec = self::$columnMap[$module];
		$recordId = (int) $recordId;
		if (!$spec || $recordId <= 0) {
			return '';
		}
		try {
			$res = $adb->pquery(
				'SELECT ' . $spec['column'] . ' FROM ' . $spec['table'] . '
				 WHERE ' . $spec['idColumn'] . ' = ? LIMIT 1',
				array($recordId)
			);
			if ($res && $adb->num_rows($res) > 0) {
				return trim(decode_html((string) $adb->query_result($res, 0, $spec['column'])));
			}
		} catch (Exception $e) {
			return '';
		} catch (Error $e) {
			return '';
		}
		return '';
	}

	/**
	 * Sửa mã khách + đồng bộ xuống Đơn hàng / Trạng thái đơn hàng.
	 *
	 * @param string $module Contacts|Accounts
	 * @param int $recordId
	 * @param string $newCode
	 * @return array{success:bool, code:string, synced:int, message:string}
	 */
	public static function update($module, $recordId, $newCode) {
		if (!self::canEdit()) {
			return array('success' => false, 'code' => '', 'synced' => 0, 'message' => vtranslate('LBL_PERMISSION_DENIED'));
		}
		if (!Users_Privileges_Model::isPermitted($module, 'EditView', $recordId)) {
			return array('success' => false, 'code' => '', 'synced' => 0, 'message' => vtranslate('LBL_PERMISSION_DENIED'));
		}
		return self::applyCode($module, $recordId, $newCode);
	}

	/**
	 * Ghi mã khách + đồng bộ xuống Đơn hàng / Trạng thái đơn hàng.
	 * Không kiểm tra quyền (caller đã tự kiểm tra) — dùng cho luồng Tạo/Sửa Contact.
	 *
	 * @param string $module Contacts|Accounts
	 * @param int $recordId
	 * @param string $newCode
	 * @return array{success:bool, code:string, old_code:string, synced:int, message:string}
	 */
	public static function applyCode($module, $recordId, $newCode) {
		global $adb;
		$module = (string) $module;
		$recordId = (int) $recordId;
		$spec = self::$columnMap[$module];
		if (!$spec) {
			return array('success' => false, 'code' => '', 'synced' => 0, 'message' => 'Module không hỗ trợ sửa mã khách.');
		}
		if ($recordId <= 0) {
			return array('success' => false, 'code' => '', 'synced' => 0, 'message' => 'Không tìm thấy khách hàng.');
		}

		$code = self::normalizeCode($newCode);
		$oldCode = self::readCode($module, $recordId);
		if ($code !== '' && $oldCode !== '' && strcasecmp($code, $oldCode) === 0) {
			// Mã không đổi → giữ nguyên (không validate lại để tôn trọng mã cũ).
			return array(
				'success' => true,
				'code' => $oldCode,
				'old_code' => $oldCode,
				'synced' => 0,
				'message' => '',
			);
		}
		if (!self::isValidCode($code)) {
			return array('success' => false, 'code' => '', 'synced' => 0, 'message' => 'Mã khách hàng không hợp lệ (1–100 ký tự, chữ/số/_/-).');
		}
		if (self::codeExists($module, $code, $recordId)) {
			return array('success' => false, 'code' => '', 'synced' => 0, 'message' => 'Mã khách hàng đã tồn tại.');
		}

		try {
			$adb->pquery(
				'UPDATE ' . $spec['table'] . ' SET ' . $spec['column'] . ' = ? WHERE ' . $spec['idColumn'] . ' = ?',
				array($code, $recordId)
			);
		} catch (Exception $e) {
			return array('success' => false, 'code' => $oldCode, 'synced' => 0, 'message' => 'Không lưu được mã khách hàng.');
		} catch (Error $e) {
			return array('success' => false, 'code' => $oldCode, 'synced' => 0, 'message' => 'Không lưu được mã khách hàng.');
		}

		$synced = self::syncDownstream($module, $recordId, $code, $oldCode);

		return array(
			'success' => true,
			'code' => $code,
			'old_code' => $oldCode,
			'synced' => $synced,
			'message' => 'Đã cập nhật mã khách hàng.',
		);
	}

	/**
	 * Ghi mã khách hiện tại của khách hàng vào bản ghi Đơn hàng / Trạng thái đơn hàng.
	 * Dùng khi tạo mới VÀ khi lưu lại — đảm bảo mã luôn khớp với khách hàng
	 * (kể cả khách vừa được sửa mã).
	 *
	 * @param string $table vtiger_salesorder|vtiger_invoice
	 * @param string $idColumn salesorderid|invoiceid
	 * @param int $recordId
	 * @return string mã đã ghi ('' nếu không ghi được)
	 */
	public static function applyCodeToOrder($table, $idColumn, $recordId) {
		global $adb;
		$recordId = (int) $recordId;
		if ($recordId <= 0) {
			return '';
		}
		try {
			$res = $adb->pquery(
				'SELECT contactid, accountid, customerno FROM ' . $table . ' WHERE ' . $idColumn . ' = ? LIMIT 1',
				array($recordId)
			);
			if (!$res || $adb->num_rows($res) === 0) {
				return '';
			}
			$contactId = (int) $adb->query_result($res, 0, 'contactid');
			$accountId = (int) $adb->query_result($res, 0, 'accountid');
			$current = trim(decode_html((string) $adb->query_result($res, 0, 'customerno')));
			$code = '';
			if ($contactId > 0) {
				$code = self::readCode('Contacts', $contactId);
			}
			if ($code === '' && $accountId > 0) {
				$code = self::readCode('Accounts', $accountId);
			}
			if ($code === '') {
				// Khách chưa có mã → giữ nguyên mã đang lưu.
				return $current;
			}
			if ($code === $current) {
				return $current;
			}
			$adb->pquery(
				'UPDATE ' . $table . ' SET customerno = ? WHERE ' . $idColumn . ' = ?',
				array($code, $recordId)
			);
			return $code;
		} catch (Exception $e) {
			return '';
		} catch (Error $e) {
			return '';
		}
	}

	/**
	 * Đồng bộ mã mới sang mọi bản ghi đang lưu snapshot mã khách.
	 *
	 * Yêu cầu: "ở đâu có mặt khách hàng này thì đều dùng mã đã thay đổi" → ghi đè mọi
	 * đơn hàng / trạng thái đơn hàng đang trỏ về khách này (kể cả bản ghi cũ đã lưu mã cũ).
	 *
	 * Chỉ ghi đè bản ghi có mã CŨ của chính khách này (hoặc mã rỗng) — tránh ghi đè
	 * mã của khách khác (ví dụ đơn hàng của Contact thuộc Account vẫn giữ mã KL_ của Contact).
	 *
	 * @return int số bản ghi đã cập nhật
	 */
	protected static function syncDownstream($module, $recordId, $newCode, $oldCode) {
		global $adb;
		$recordId = (int) $recordId;
		$newCode = trim((string) $newCode);
		if ($recordId <= 0 || $newCode === '') {
			return 0;
		}
		$oldCode = trim((string) $oldCode);

		$linkSql = '';
		$linkParams = array();
		if ($module === 'Contacts') {
			$linkSql = ' AND contactid = ?';
			$linkParams[] = $recordId;
		} elseif ($module === 'Accounts') {
			$linkSql = ' AND accountid = ?';
			$linkParams[] = $recordId;
		} else {
			return 0;
		}

		$updated = 0;
		$targets = array(
			array('table' => 'vtiger_salesorder', 'id' => 'salesorderid'),
			array('table' => 'vtiger_invoice', 'id' => 'invoiceid'),
		);
		foreach ($targets as $target) {
			try {
				$hasColumn = $adb->pquery('SHOW COLUMNS FROM ' . $target['table'] . ' LIKE \'customerno\'');
				if (!$hasColumn || $adb->num_rows($hasColumn) === 0) {
					continue;
				}
				// Ghi đè bản ghi đang lưu mã cũ của khách này, hoặc mã rỗng (chưa có mã).
				$sql = 'UPDATE ' . $target['table'] . ' SET customerno = ? WHERE 1 = 1' . $linkSql
					. ' AND (customerno IS NULL OR customerno = \'\''
					. ($oldCode !== '' ? ' OR customerno = ?' : '') . ')';
				$params = array($newCode);
				$params = array_merge($params, $linkParams);
				if ($oldCode !== '') {
					$params[] = $oldCode;
				}
				$adb->pquery($sql, $params);
				$updated++;
			} catch (Exception $e) {
				// bỏ qua — không chặn việc lưu mã khách
			} catch (Error $e) {
				// bỏ qua
			}
		}
		return $updated;
	}
}
