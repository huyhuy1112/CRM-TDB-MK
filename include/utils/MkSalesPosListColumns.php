<?php
/**
 * Curated SALES POS list columns for Quotes / SalesOrder (max 10).
 */
class MkSalesPosListColumns {

	const MAX = 10;

	/**
	 * Native phone/email/address fields rendered via injected SĐT / Email / Địa chỉ cells.
	 */
	public static function injectedContactFields() {
		return array(
			'mk_customer_phone' => true,
			'phone' => true,
			'bill_phone' => true,
			'mk_customer_email' => true,
			'email' => true,
			'bill_email' => true,
			'bill_street' => true,
		);
	}

	public static function isInjectedContactField($fieldName) {
		$map = self::injectedContactFields();
		return isset($map[(string) $fieldName]);
	}

	protected static function withoutInjectedContactFields(array $fieldNames) {
		$out = array();
		foreach ($fieldNames as $fieldName) {
			if (self::isInjectedContactField($fieldName)) {
				continue;
			}
			$out[] = $fieldName;
		}
		return $out;
	}

	/**
	 * Ordered column groups. First available field in each group is used.
	 *
	 * @param string $moduleName
	 * @return array
	 */
	public static function columnGroups($moduleName) {
		if ($moduleName === 'SalesOrder') {
			return array(
				array('key' => 'code', 'fields' => array('salesorder_no'), 'label' => 'Mã đặt hàng'),
				array('key' => 'time', 'fields' => array('createdtime'), 'label' => 'Thời gian'),
				array('key' => 'modified', 'fields' => array('modifiedtime'), 'label' => 'Ngày cập nhật'),
				array('key' => 'delivery', 'fields' => array('duedate'), 'label' => 'Thời gian giao hàng'),
				array('key' => 'customer', 'fields' => array('account_id', 'contact_id'), 'label' => 'Khách hàng'),
				array('key' => 'phone', 'fields' => array('mk_customer_phone', 'phone', 'bill_phone'), 'label' => 'SĐT'),
				array('key' => 'email', 'fields' => array('mk_customer_email', 'email', 'bill_email'), 'label' => 'Email'),
				array('key' => 'address', 'fields' => array('bill_street'), 'label' => 'Địa chỉ'),
				array('key' => 'contact', 'fields' => array('contact_id'), 'label' => 'Người nhận đặt'),
				array('key' => 'owner', 'fields' => array('assigned_user_id', 'created_user_id'), 'label' => 'Người tạo'),
				array('key' => 'note', 'fields' => array('mk_list_note', 'description'), 'label' => 'Ghi chú'),
				array('key' => 'subtotal', 'fields' => array('hdnSubTotal', 'subtotal'), 'label' => 'Tổng tiền hàng'),
				array('key' => 'total', 'fields' => array('hdnGrandTotal', 'total'), 'label' => 'Tổng tiền hàng sau thuế'),
				array('key' => 'discount', 'fields' => array('discount_amount', 'discount'), 'label' => 'Giảm giá'),
				array('key' => 'paid', 'fields' => array('received', 'paid', 'mk_customer_paid'), 'label' => 'Khách đã trả'),
				array('key' => 'status', 'fields' => array('sostatus', 'salesorder_status'), 'label' => 'Trạng thái'),
			);
		}
		return array(
			array('key' => 'code', 'fields' => array('quote_no'), 'label' => 'Mã báo giá'),
			array('key' => 'time', 'fields' => array('createdtime'), 'label' => 'Thời gian'),
			array('key' => 'modified', 'fields' => array('modifiedtime'), 'label' => 'Ngày cập nhật'),
			array('key' => 'customer', 'fields' => array('account_id', 'contact_id'), 'label' => 'Khách hàng'),
			array('key' => 'phone', 'fields' => array('mk_customer_phone', 'phone'), 'label' => 'SĐT'),
			array('key' => 'email', 'fields' => array('mk_customer_email', 'email'), 'label' => 'Email'),
			array('key' => 'address', 'fields' => array('bill_street'), 'label' => 'Địa chỉ'),
			array('key' => 'contact', 'fields' => array('contact_id'), 'label' => 'Người nhận đặt'),
			array('key' => 'owner', 'fields' => array('assigned_user_id', 'created_user_id'), 'label' => 'Người tạo'),
			array('key' => 'note', 'fields' => array('description'), 'label' => 'Ghi chú'),
			array('key' => 'subtotal', 'fields' => array('hdnSubTotal', 'subtotal'), 'label' => 'Tổng tiền hàng'),
			array('key' => 'total', 'fields' => array('hdnGrandTotal', 'total'), 'label' => 'Tổng tiền hàng sau thuế'),
			array('key' => 'status', 'fields' => array('quotestage'), 'label' => 'Trạng thái'),
		);
	}

	public static function isFieldAvailable(Vtiger_Module_Model $moduleModel, $fieldName) {
		if (!$moduleModel || $fieldName === '') {
			return false;
		}
		$fields = $moduleModel->getFields();
		if (is_array($fields) && isset($fields[$fieldName])) {
			return true;
		}
		$fieldModel = Vtiger_Field_Model::getInstance($fieldName, $moduleModel);
		return ($fieldModel && $fieldModel->isViewable());
	}

	public static function resolveGroupField(Vtiger_Module_Model $moduleModel, array $group) {
		foreach ($group['fields'] as $fieldName) {
			if (self::isFieldAvailable($moduleModel, $fieldName)) {
				return $fieldName;
			}
		}
		return '';
	}

	/**
	 * @return string[] fieldnames currently shown (max 10)
	 */
	public static function resolveHeaders($moduleName, Vtiger_Module_Model $moduleModel, array $cvColumnNames, array $preferredHeaders) {
		$available = array();
		foreach (self::columnGroups($moduleName) as $group) {
			$fieldName = self::resolveGroupField($moduleModel, $group);
			if ($fieldName !== '') {
				$available[$fieldName] = true;
			}
		}

		$cvFields = self::fieldNamesFromCvColumns($cvColumnNames);
		$fromCv = self::filterAvailable($cvFields, $available);
		$cvLooksCurated = count($cvFields) > 0 && count($cvFields) <= self::MAX && count($fromCv) === count($cvFields);
		if ($cvLooksCurated && count($fromCv) >= 1) {
			return array_slice($fromCv, 0, self::MAX);
		}

		$resolved = array();
		$seen = array();
		$hasTotal = false;
		foreach ($preferredHeaders as $fieldName) {
			if ($fieldName === '' || isset($seen[$fieldName])) {
				continue;
			}
			if (empty($available[$fieldName]) && !self::isFieldAvailable($moduleModel, $fieldName)) {
				continue;
			}
			if (($fieldName === 'total' || $fieldName === 'hdnGrandTotal') && $hasTotal) {
				continue;
			}
			$resolved[] = $fieldName;
			$seen[$fieldName] = true;
			if ($fieldName === 'total' || $fieldName === 'hdnGrandTotal') {
				$hasTotal = true;
			}
		}
		return array_slice($resolved, 0, self::MAX);
	}

	protected static function filterAvailable(array $fieldNames, array $available) {
		$out = array();
		$seen = array();
		foreach ($fieldNames as $fieldName) {
			if (empty($available[$fieldName]) || isset($seen[$fieldName])) {
				continue;
			}
			if (($fieldName === 'total' || $fieldName === 'hdnGrandTotal') && (isset($seen['total']) || isset($seen['hdnGrandTotal']))) {
				continue;
			}
			$out[] = $fieldName;
			$seen[$fieldName] = true;
		}
		return $out;
	}

	public static function fieldNamesFromCvColumns(array $cvColumnNames) {
		$out = array();
		foreach ($cvColumnNames as $cv) {
			$cv = trim((string) $cv);
			if ($cv === '') {
				continue;
			}
			if (strpos($cv, '; (') !== false || strpos($cv, ';(') !== false) {
				continue;
			}
			$parts = explode(':', $cv);
			$fieldName = isset($parts[2]) ? trim($parts[2]) : '';
			if ($fieldName === '' || $fieldName === 'id' || $fieldName === 'starred') {
				continue;
			}
			$out[] = $fieldName;
		}
		return $out;
	}

	public static function selectedCvId(Vtiger_Request $request, $moduleName) {
		$cvId = (int) $request->get('viewname');
		if ($cvId <= 0) {
			$cvId = (int) $request->get('cvid');
		}
		if ($cvId <= 0) {
			$customView = new CustomView();
			$cvId = (int) $customView->getViewId($moduleName);
		}
		return $cvId;
	}

	public static function loadCvColumnNames($cvId) {
		$cvId = (int) $cvId;
		if ($cvId <= 0) {
			return array();
		}
		try {
			$cvModel = CustomView_Record_Model::getInstanceById($cvId);
			if (!$cvModel) {
				return array();
			}
			$names = $cvModel->getSelectedFields();
			return is_array($names) ? $names : array();
		} catch (Exception $e) {
			return array();
		}
	}

	/**
	 * Picker rows: curated groups only, never locked.
	 *
	 * @return array
	 */
	public static function pickerFields($moduleName, Vtiger_Module_Model $moduleModel, array $selectedFieldNames) {
		$selectedMap = array();
		foreach ($selectedFieldNames as $name) {
			$selectedMap[(string) $name] = true;
		}
		$fields = array();
		$seenField = array();
		foreach (self::columnGroups($moduleName) as $group) {
			$fieldName = self::resolveGroupField($moduleModel, $group);
			if ($fieldName === '' || isset($seenField[$fieldName])) {
				continue;
			}
			$fieldModel = Vtiger_Field_Model::getInstance($fieldName, $moduleModel);
			if (!$fieldModel) {
				continue;
			}
			$cvCol = (string) $fieldModel->getCustomViewColumnName();
			if ($cvCol === '') {
				continue;
			}
			$seenField[$fieldName] = true;
			$fields[] = array(
				'cv_columnname' => $cvCol,
				'fieldname' => $fieldName,
				'column' => (string) $fieldModel->get('column'),
				'label' => $group['label'],
				'selected' => !empty($selectedMap[$fieldName]),
				'locked' => false,
			);
		}
		return $fields;
	}
}
