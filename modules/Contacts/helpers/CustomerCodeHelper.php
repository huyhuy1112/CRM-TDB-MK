<?php
/*+***********************************************************************************
 * Gán mã khách chuẩn cho Contact: KL_{tên}_{4 số ĐT} / MIUTEA_{tên}_{4 số ĐT}.
 * Mã cũ KH0001 (auto-number uitype 4) sẽ được thay khi tạo mới.
 ***********************************************************************************/

require_once 'include/utils/MkCustomerCode.php';

class Contacts_CustomerCodeHelper {

	/**
	 * Đảm bảo Contact có mã khách chuẩn.
	 * - Nếu contact_no đã là KL_/MIUTEA_ → giữ nguyên.
	 * - Nếu rỗng, hoặc (force) là mã auto KH0001 → sinh mới (MIUTEA nếu tag "miutea").
	 * @param int $contactId
	 * @param bool $isMiuteaHint
	 * @param bool $force true khi record vừa tạo (mã auto cần bị thay)
	 * @return string mã sau khi áp dụng ('' nếu không áp dụng được)
	 */
	public static function ensureContactCode($contactId, $isMiuteaHint = false, $force = false) {
		global $adb;
		$contactId = (int) $contactId;
		if ($contactId <= 0) {
			return '';
		}

		try {
			$res = $adb->pquery(
				'SELECT cd.contact_no, cd.firstname, cd.lastname, cd.phone, cd.mobile
				 FROM vtiger_contactdetails cd
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0
				 WHERE cd.contactid = ? LIMIT 1',
				array($contactId)
			);
		} catch (Exception $e) {
			return '';
		} catch (Throwable $e) {
			return '';
		}
		if (!$res || $adb->num_rows($res) === 0) {
			return '';
		}

		$currentCode = trim(decode_html((string) $adb->query_result($res, 0, 'contact_no')));
		if (!$force && MkCustomerCode::isCustomerCode($currentCode)) {
			return $currentCode;
		}
		if (!$force && $currentCode !== '' && !self::isLegacyAutoCode($currentCode)) {
			// Mã nhập tay (không phải auto-number) → giữ nguyên.
			return $currentCode;
		}

		$firstName = trim(decode_html((string) $adb->query_result($res, 0, 'firstname')));
		$lastName = trim(decode_html((string) $adb->query_result($res, 0, 'lastname')));
		$phone = trim(decode_html((string) $adb->query_result($res, 0, 'phone')));
		$mobile = trim(decode_html((string) $adb->query_result($res, 0, 'mobile')));

		$displayName = $lastName !== '' ? $lastName : $firstName;
		if ($displayName === '') {
			return $currentCode;
		}
		$phoneForCode = $phone !== '' ? $phone : $mobile;

		$isMiutea = (bool) $isMiuteaHint || self::hasMiuteaTag($contactId) || stripos($currentCode, 'MIUTEA') === 0;
		$code = MkCustomerCode::uniqueContactCode($displayName, $phoneForCode, $isMiutea, $contactId);
		if ($code === '') {
			return $currentCode;
		}

		try {
			$adb->pquery(
				'UPDATE vtiger_contactdetails SET contact_no = ? WHERE contactid = ?',
				array($code, $contactId)
			);
		} catch (Exception $e) {
			return $currentCode;
		} catch (Throwable $e) {
			return $currentCode;
		}
		return $code;
	}

	/**
	 * Mã khách do Sales nhập tay trong form Tạo/Sửa Contact.
	 *
	 * Quy tắc:
	 *  - Có nhập → dùng mã nhập tay (validate + check trùng + đồng bộ đơn hàng).
	 *  - Để trống + tạo mới → CRM tự sinh KL_{tên}_{4 số ĐT} / MIUTEA_{...}.
	 *  - Để trống + sửa bản ghi cũ → giữ nguyên mã đang có.
	 *
	 * @param int $contactId
	 * @param string $manualCode mã nhập tay (đã trim)
	 * @param bool $isMiutea
	 * @param bool $isNew
	 * @return array{success:bool, code:string, message:string}
	 */
	public static function applyCustomerCode($contactId, $manualCode = '', $isMiutea = false, $isNew = false) {
		$contactId = (int) $contactId;
		if ($contactId <= 0) {
			return array('success' => false, 'code' => '', 'message' => 'Không tìm thấy khách hàng.');
		}

		$manualCode = trim((string) $manualCode);
		if ($manualCode !== '') {
			require_once 'modules/Vtiger/helpers/CustomerCodeEditor.php';
			$res = Vtiger_CustomerCodeEditor_Helper::applyCode('Contacts', $contactId, $manualCode);
			return array(
				'success' => !empty($res['success']),
				'code' => isset($res['code']) ? (string) $res['code'] : '',
				'message' => isset($res['message']) ? (string) $res['message'] : '',
			);
		}

		// Để trống + sửa bản ghi cũ → giữ nguyên mã đang có (không sinh lại).
		if (!$isNew) {
			$current = self::readContactCode($contactId);
			if ($current !== '' && !self::isLegacyAutoCode($current)) {
				return array(
					'success' => true,
					'code' => $current,
					'message' => '',
				);
			}
			// Mã auto-number cũ (KH0001) → đổi sang mã chuẩn KL_/MIUTEA_.
			$code = self::ensureContactCode($contactId, $isMiutea, true);
			return array('success' => true, 'code' => (string) $code, 'message' => '');
		}

		// Để trống + tạo mới → CRM tự sinh KL_{tên}_{4 số ĐT} / MIUTEA_{...}.
		$code = self::ensureContactCode($contactId, $isMiutea, true);
		return array('success' => true, 'code' => (string) $code, 'message' => '');
	}

	/** Mã khách hiện tại của contact ('' nếu chưa có). */
	public static function readContactCode($contactId) {
		global $adb;
		$contactId = (int) $contactId;
		if ($contactId <= 0) {
			return '';
		}
		try {
			$res = $adb->pquery(
				'SELECT contact_no FROM vtiger_contactdetails WHERE contactid = ? LIMIT 1',
				array($contactId)
			);
			if ($res && $adb->num_rows($res) > 0) {
				return trim(decode_html((string) $adb->query_result($res, 0, 'contact_no')));
			}
		} catch (Exception $e) {
			return '';
		} catch (Throwable $e) {
			return '';
		}
		return '';
	}

	/** Mã auto-number cũ (KH0001 / KH00013 …) — cần thay bằng mã chuẩn. */
	public static function isLegacyAutoCode($code) {
		return (bool) preg_match('/^KH\d+$/i', trim((string) $code));
	}

	/** Contact có tag "miutea" không? */
	public static function hasMiuteaTag($contactId) {
		global $adb;
		$contactId = (int) $contactId;
		if ($contactId <= 0) {
			return false;
		}
		try {
			$res = $adb->pquery(
				"SELECT t.name
				 FROM vtiger_freetags t
				 INNER JOIN vtiger_freetagged_objects o ON o.tag_id = t.id
				 WHERE o.object_id = ? AND o.module = 'Contacts'",
				array($contactId)
			);
			if ($res) {
				for ($i = 0; $i < $adb->num_rows($res); $i++) {
					$name = strtolower(trim(decode_html((string) $adb->query_result($res, $i, 'name'))));
					if (strpos($name, 'miutea') !== false) {
						return true;
					}
				}
			}
		} catch (Exception $e) {
			return false;
		} catch (Throwable $e) {
			return false;
		}
		return false;
	}
}
