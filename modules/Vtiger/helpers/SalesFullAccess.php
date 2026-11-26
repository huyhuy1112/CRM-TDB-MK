<?php
/*+***********************************************************************************
 * Sales + Kế toán: xem full list Đơn hàng / Báo giá (không chia theo owner sharing).
 *************************************************************************************/

class Vtiger_SalesFullAccess_Helper {

	/**
	 * Admin, Sales*, Kế toán / Accounting — list/search không lọc theo smowner.
	 */
	public static function currentUserSeesFullSalesDocs() {
		global $current_user;
		if (empty($current_user) || empty($current_user->id)) {
			return false;
		}
		if (!empty($current_user->is_admin) && ($current_user->is_admin === true || $current_user->is_admin === 'on')) {
			return true;
		}
		$roleName = '';
		if (!empty($current_user->roleid) && function_exists('getRoleName')) {
			$roleName = (string) getRoleName($current_user->roleid);
		}
		if ($roleName === '' && class_exists('Users_Record_Model')) {
			try {
				$userModel = Users_Record_Model::getCurrentUserModel();
				if ($userModel && method_exists($userModel, 'getUserRoleName')) {
					$roleName = (string) $userModel->getUserRoleName();
				}
			} catch (Exception $e) {
				$roleName = '';
			}
		}
		return self::roleSeesFull($roleName);
	}

	public static function roleSeesFull($roleName) {
		$raw = trim((string) $roleName);
		if ($raw === '') {
			return false;
		}
		if (stripos($raw, 'sale') !== false) {
			return true;
		}
		$fold = self::fold($raw);
		if (strpos($fold, 'ke toan') !== false || strpos($fold, 'ketoan') !== false) {
			return true;
		}
		if (strpos($fold, 'accounting') !== false || strpos($fold, 'accountant') !== false) {
			return true;
		}
		return false;
	}

	/**
	 * Bypass owner-sharing JOIN for list/search when role is Sales/Kế toán.
	 * @return string empty = no sharing filter; otherwise parent query fragment
	 */
	public static function nonAdminAccessControlQueryOrBypass($module, $user, $scope, $parentQuery) {
		if (self::currentUserSeesFullSalesDocs()) {
			return ' ';
		}
		return $parentQuery;
	}

	protected static function fold($value) {
		$value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
		$map = array(
			'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
			'ă' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
			'â' => 'a', 'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
			'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
			'ê' => 'e', 'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
			'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
			'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
			'ô' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
			'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
			'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
			'ư' => 'u', 'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
			'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
			'đ' => 'd',
		);
		return strtr($value, $map);
	}
}
