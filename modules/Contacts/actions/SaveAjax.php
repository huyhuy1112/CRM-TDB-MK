<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is: vtiger CRM Open Source
 * The Initial Developer of the Product: vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Contacts_SaveAjax_Action extends Vtiger_SaveAjax_Action {

	public function process(Vtiger_Request $request) {
		require_once 'modules/Contacts/helpers/PhoneField.php';
		Contacts_PhoneField_Helper::sanitizeRequest($request);
		Contacts_PhoneField_Helper::validateRequest($request);
		parent::process($request);
	}

	/**
	 * Validate mã khách hàng nhập tay (Admin + Sales + Kế toán, không trùng).
	 * @return string thông báo lỗi ('' nếu hợp lệ)
	 */
	protected function validateManualCustomerCode($request) {
		$manualCode = trim((string) $request->get('mk_customer_code'));
		if ($manualCode === '') {
			return '';
		}
		require_once 'modules/Vtiger/helpers/CustomerCodeEditor.php';
		if (!Vtiger_CustomerCodeEditor_Helper::canEdit()) {
			return 'Bạn không có quyền đặt mã khách hàng.';
		}
		$code = Vtiger_CustomerCodeEditor_Helper::normalizeCode($manualCode);
		if (!Vtiger_CustomerCodeEditor_Helper::isValidCode($code)) {
			return 'Mã khách hàng không hợp lệ (1–100 ký tự, chữ/số/_-.).';
		}
		$recordId = (int) $request->get('record');
		if (!$recordId) {
			$recordId = (int) $request->get('id');
		}
		if ($recordId > 0) {
			// Mã không đổi so với bản ghi hiện tại → giữ nguyên, không validate lại.
			$current = Vtiger_CustomerCodeEditor_Helper::readCode('Contacts', $recordId);
			if ($current !== '' && strcasecmp($current, $code) === 0) {
				return '';
			}
		}
		if (Vtiger_CustomerCodeEditor_Helper::codeExists('Contacts', $code, $recordId)) {
			return 'Mã khách hàng đã tồn tại.';
		}
		return '';
	}

	public function saveRecord($request) {
		$codeError = $this->validateManualCustomerCode($request);
		if ($codeError !== '') {
			// Ném trong try/catch của Vtiger_SaveAjax_Action → trả về JSON lỗi.
			throw new AppException($codeError);
		}
		$recordModel = parent::saveRecord($request);
		$this->applyModernListExtras($request, $recordModel);
		$this->applyCustomerCode($request, $recordModel);
		return $recordModel;
	}

	/**
	 * Lưu các trường "list parity" khi tạo/sửa Contact qua AJAX:
	 *  - mk_business_model → bảng bace_contact_profile
	 *  - mk_tags → freetags (dùng để sinh mã MIUTEA_ khi tag "miutea")
	 */
	protected function applyModernListExtras(Vtiger_Request $request, $recordModel) {
		if (!$recordModel) {
			return;
		}
		$recordId = (int) $recordModel->getId();
		if ($recordId <= 0) {
			return;
		}
		try {
			require_once 'modules/Contacts/models/ModernService.php';
			$all = method_exists($request, 'getAll') ? $request->getAll() : $_REQUEST;
			if (array_key_exists('mk_business_model', $all) || array_key_exists('business_model', $all)) {
				$biz = array_key_exists('mk_business_model', $all)
					? $request->get('mk_business_model')
					: $request->get('business_model');
				Contacts_ModernService::upsertBusinessModel($recordId, $biz);
			}
			$tagsRaw = $request->get('mk_tags');
			if ($tagsRaw === null || $tagsRaw === '') {
				return;
			}
			if (is_string($tagsRaw)) {
				$decoded = json_decode($tagsRaw, true);
				$tagsRaw = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $tagsRaw);
			}
			if (!is_array($tagsRaw)) {
				$tagsRaw = array();
			}
			Contacts_ModernService::saveTags($recordId, $tagsRaw);
		} catch (Exception $e) {
			global $log;
			if ($log) {
				$log->error('Contacts SaveAjax mk extras: ' . $e->getMessage());
			}
		}
	}

	/**
	 * Mã khách hàng:
	 *  - Nhập tay → dùng mã đó.
	 *  - Để trống + tạo mới → CRM tự sinh KL_{tên}_{4 số ĐT} / MIUTEA_{...}.
	 *  - Để trống + sửa bản ghi cũ → giữ nguyên mã đang có.
	 */
	protected function applyCustomerCode(Vtiger_Request $request, $recordModel = null) {
		try {
			require_once 'modules/Contacts/helpers/CustomerCodeHelper.php';
			$recordId = 0;
			if ($recordModel) {
				$recordId = (int) $recordModel->getId();
			}
			if ($recordId <= 0) {
				$recordId = (int) $request->get('record');
			}
			if ($recordId <= 0) {
				$recordId = (int) $request->get('id');
			}
			if ($recordId <= 0) {
				return;
			}
			$isMiutea = false;
			$tagsRaw = $request->get('mk_tags');
			if (is_string($tagsRaw) && $tagsRaw !== '') {
				$decoded = json_decode($tagsRaw, true);
				$isMiutea = MkCustomerCode::isMiuteaSegment(is_array($decoded) ? $decoded : $tagsRaw);
			}
			$isNew = !$request->get('record') && !$request->get('id');
			$manualCode = trim((string) $request->get('mk_customer_code'));
			$res = Contacts_CustomerCodeHelper::applyCustomerCode(
				$recordId,
				$manualCode,
				$isMiutea,
				$isNew
			);
			if (empty($res['success']) && $manualCode !== '') {
				throw new AppException($res['message']);
			}
		} catch (AppException $e) {
			throw $e;
		} catch (Exception $e) {
			global $log;
			if ($log) {
				$log->error('Contacts customer code (ajax): ' . $e->getMessage());
			}
		}
	}
}
