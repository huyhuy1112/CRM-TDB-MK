<?php
/*+**********************************************************************************
 * Customer codes: KL_ / MIUTEA_ (Contacts), TUIBAO_ (Accounts).
 ***********************************************************************************/

class MkCustomerCode {

	protected static function decodeText($raw) {
		$raw = (string) $raw;
		if (function_exists('decode_html')) {
			return trim(decode_html($raw));
		}
		return trim($raw);
	}

	public static function foldSlug($name) {
		$name = self::decodeText($name);
		if ($name === '') {
			return 'kh';
		}
		$name = mb_strtolower($name, 'UTF-8');
		$name = str_replace(array('đ', 'Đ'), array('d', 'd'), $name);
		if (function_exists('transliterator_transliterate')) {
			$name = transliterator_transliterate('Any-Latin; Latin-ASCII', $name);
		}
		$name = preg_replace('/[^a-z0-9]+/', '_', $name);
		$name = trim($name, '_');
		if ($name === '') {
			return 'kh';
		}
		if (strlen($name) > 48) {
			$name = substr($name, 0, 48);
			$name = rtrim($name, '_');
		}
		return $name;
	}

	public static function phoneLast4($phone) {
		$digits = preg_replace('/\D+/', '', (string) $phone);
		if (strlen($digits) >= 4) {
			return substr($digits, -4);
		}
		if ($digits !== '') {
			return str_pad($digits, 4, '0', STR_PAD_LEFT);
		}
		return '0000';
	}

	/**
	 * Contacts: keep Excel code only when it starts with MIUTEA_ (any case); else KL_{name}_{last4}.
	 */
	public static function contactCode($excelCode, $displayName, $phone) {
		$excelCode = self::decodeText($excelCode);
		if ($excelCode !== '' && preg_match('/^MIUTEA_/i', $excelCode)) {
			return $excelCode;
		}
		$slug = self::foldSlug($displayName);
		$last4 = self::phoneLast4($phone);
		return 'KL_' . $slug . '_' . $last4;
	}

	/** Accounts (chủ quán): TUIBAO_{name}_{last4}. */
	public static function accountCode($displayName, $phone) {
		$slug = self::foldSlug($displayName);
		$last4 = self::phoneLast4($phone);
		return 'TUIBAO_' . $slug . '_' . $last4;
	}

	/**
	 * Nhóm khách "miutea" trong tag list → mã MIUTEA_, còn lại KL_.
	 * $tags: array|string (mảng tag hoặc JSON string do form gửi lên).
	 */
	public static function isMiuteaSegment($tags) {
		if (is_string($tags)) {
			$trimmed = trim($tags);
			if ($trimmed === '') {
				return false;
			}
			$decoded = json_decode($trimmed, true);
			if (is_array($decoded)) {
				$tags = $decoded;
			} else {
				$tags = preg_split('/\s*,\s*/', $trimmed);
			}
		}
		if (!is_array($tags)) {
			return false;
		}
		foreach ($tags as $tag) {
			if (is_array($tag)) {
				continue;
			}
			$name = strtolower(self::decodeText($tag));
			if ($name === '') {
				continue;
			}
			if (strpos($name, 'miutea') !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Mã khách cho Contact mới: MIUTEA_{slug}_{last4} hoặc KL_{slug}_{last4}.
	 */
	public static function newContactCode($displayName, $phone, $isMiutea = false) {
		$slug = self::foldSlug($displayName);
		$last4 = self::phoneLast4($phone);
		$prefix = $isMiutea ? 'MIUTEA' : 'KL';
		return $prefix . '_' . $slug . '_' . $last4;
	}

	/** Mã đã tồn tại trong danh sách khách hàng chưa? */
	public static function contactNoExists($code, $excludeContactId = 0) {
		global $adb;
		$code = trim((string) $code);
		if ($code === '') {
			return false;
		}
		try {
			$res = $adb->pquery(
				'SELECT cd.contactid FROM vtiger_contactdetails cd
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0
				 WHERE cd.contact_no = ? LIMIT 1',
				array($code)
			);
			if ($res && $adb->num_rows($res) > 0) {
				return (int) $adb->query_result($res, 0, 'contactid') !== (int) $excludeContactId;
			}
		} catch (Exception $e) {
			return false;
		} catch (Throwable $e) {
			return false;
		}
		return false;
	}

	/**
	 * Sinh mã khách không trùng (thêm hậu tố _2, _3… nếu đã có).
	 */
	public static function uniqueContactCode($displayName, $phone, $isMiutea = false, $excludeContactId = 0) {
		$base = self::newContactCode($displayName, $phone, $isMiutea);
		$code = $base;
		$suffix = 1;
		while (self::contactNoExists($code, $excludeContactId)) {
			$suffix++;
			$code = $base . '_' . $suffix;
			if ($suffix > 999) {
				break;
			}
		}
		return $code;
	}

	/**
	 * Gán mã khách chuẩn cho 1 Contact đã tạo (dùng sau khi save hoặc khi convert Lead).
	 * Trả về mã đã gán, hoặc '' nếu không gán được.
	 */
	public static function applyContactCode($contactId, $displayName, $phone, $isMiutea = false) {
		global $adb;
		$contactId = (int) $contactId;
		if ($contactId <= 0) {
			return '';
		}
		$code = self::uniqueContactCode($displayName, $phone, $isMiutea, $contactId);
		if ($code === '') {
			return '';
		}
		try {
			$adb->pquery(
				'UPDATE vtiger_contactdetails SET contact_no = ? WHERE contactid = ?',
				array($code, $contactId)
			);
		} catch (Exception $e) {
			return '';
		} catch (Throwable $e) {
			return '';
		}
		return $code;
	}

	/**
	 * Mã khách có đúng chuẩn KL_/MIUTEA_ hay không.
	 */
	public static function isCustomerCode($value) {
		return (bool) preg_match('/^(KL_|MIUTEA_)/i', trim((string) $value));
	}
}
