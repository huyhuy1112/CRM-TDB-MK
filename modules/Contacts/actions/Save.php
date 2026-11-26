<?php

/* +***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * *********************************************************************************** */

class Contacts_Save_Action extends Vtiger_Save_Action {

	public function process(Vtiger_Request $request) {
		//To stop saveing the value of salutation as '--None--'
		$salutationType = $request->get('salutationtype');
		if ($salutationType === '--None--') {
			$request->set('salutationtype', '');
		}
		require_once 'modules/Contacts/helpers/PhoneField.php';
		Contacts_PhoneField_Helper::sanitizeRequest($request);
		Contacts_PhoneField_Helper::validateRequest($request);
		// Mã khách hàng nhập tay: kiểm tra TRƯỚC khi lưu để chặn record lỗi.
		$codeError = $this->validateManualCustomerCode($request);
		if ($codeError !== '') {
			$this->redirectBackWithCodeError($request, $codeError);
			return;
		}
		if (!$request->get('returntab_label')
			&& !$request->get('relationOperation')
			&& !($request->get('returnmodule') && $request->get('returnview'))
		) {
			$request->set('returnToList', '1');
		}
		parent::process($request);
	}

	/**
	 * Validate mã khách hàng do người dùng nhập tay.
	 * - Chỉ Admin + Sales + Kế toán được đặt mã.
	 * - Định dạng hợp lệ (1–100 ký tự).
	 * - Không trùng với khách hàng khác.
	 *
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
		if ($recordId > 0) {
			// Mã không đổi so với bản ghi hiện tại → giữ nguyên, không validate lại.
			// (Mã cũ có thể chứa ký tự ngoài định dạng chuẩn → không nên chặn lưu.)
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

	/**
	 * Quay lại form Tạo/Sửa kèm thông báo lỗi (không mất dữ liệu đã nhập).
	 */
	protected function redirectBackWithCodeError($request, $message, $recordId = 0) {
		$requestData = $request->getAllPurified();
		unset($requestData['action']);
		unset($requestData['__vtrftk']);
		// Mã người dùng gõ được giữ trong session (mk_ct_code_input) → bỏ khỏi form.
		unset($requestData['mk_customer_code']);

		if (session_status() !== PHP_SESSION_ACTIVE) {
			@session_start();
		}
		$_SESSION['mk_ct_code_error'] = (string) $message;
		// Giữ lại mã người dùng vừa gõ để không mất dữ liệu khi quay lại form.
		$_SESSION['mk_ct_code_input'] = trim((string) $request->get('mk_customer_code'));

		$moduleModel = Vtiger_Module_Model::getInstance('Contacts');
		if (ob_get_level() > 0) {
			@ob_clean();
		}
		$viewer = new Vtiger_Viewer();
		$targetRecordId = (int) $recordId > 0 ? (int) $recordId : (int) $request->get('record');
		if ($targetRecordId > 0) {
			// Sửa bản ghi cũ → record id nằm trong URL, không cần gửi lại trong form.
			unset($requestData['record']);
		}
		$viewer->assign('REQUEST_DATA', $requestData);
		$url = $moduleModel->getCreateRecordUrl();
		if ($targetRecordId > 0) {
			$url .= '&record=' . $targetRecordId;
		}
		$app = trim((string) $request->get('app'));
		if ($app !== '') {
			$url .= '&app=' . urlencode($app);
		}
		$viewer->assign('REQUEST_URL', $url);
		$viewer->view('RedirectToEditView.tpl', 'Vtiger');
		exit;
	}

	public function saveRecord($request) {
		$recordModel = parent::saveRecord($request);
		$this->applyModernListExtras($request, $recordModel);
		$this->applyCustomerCode($request, $recordModel);
		return $recordModel;
	}

	/**
	 * Mã khách hàng:
	 *  - Sales nhập tay trong form → dùng mã đó (validate + chặn trùng).
	 *  - Để trống + tạo mới → CRM tự sinh KL_{tên}_{4 số ĐT} / MIUTEA_{...}.
	 *  - Để trống + sửa bản ghi cũ → giữ nguyên mã đang có.
	 */
	protected function applyCustomerCode($request, $recordModel) {
		if (!$recordModel) {
			return;
		}
		$recordId = (int) $recordModel->getId();
		if ($recordId <= 0) {
			return;
		}
		try {
			require_once 'modules/Contacts/helpers/CustomerCodeHelper.php';
			$isMiutea = false;
			$tagsRaw = $request->get('mk_tags');
			if (is_string($tagsRaw) && $tagsRaw !== '') {
				$decoded = json_decode($tagsRaw, true);
				$isMiutea = MkCustomerCode::isMiuteaSegment(is_array($decoded) ? $decoded : $tagsRaw);
			}
			// Bản ghi mới: auto-number (KH0001) cần được thay bằng mã chuẩn.
			$isNew = !$request->get('record');
			$manualCode = trim((string) $request->get('mk_customer_code'));
			if ($manualCode !== '') {
				// Chỉ Admin + Sales + Kế toán được tự đặt mã.
				require_once 'modules/Vtiger/helpers/CustomerCodeEditor.php';
				if (!Vtiger_CustomerCodeEditor_Helper::canEdit()) {
					$this->redirectBackWithCodeError($request, 'Bạn không có quyền đặt mã khách hàng.', $recordId);
				}
			}
			$res = Contacts_CustomerCodeHelper::applyCustomerCode(
				$recordId,
				$manualCode,
				$isMiutea,
				$isNew
			);
			if (empty($res['success']) && $manualCode !== '') {
				// Mã vừa lưu không hợp lệ/trùng → quay lại form kèm thông báo.
				$this->redirectBackWithCodeError($request, $res['message'], $recordId);
			}
		} catch (AppException $e) {
			// Lỗi mã khách hàng → ném ra để chặn lưu và hiện thông báo.
			throw $e;
		} catch (Exception $e) {
			global $log;
			if ($log) {
				$log->error('Contacts customer code: ' . $e->getMessage());
			}
		}
	}

	/**
	 * Persist list-parity extras from modern Create/Edit (tags).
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
				$log->error('Contacts mk extras save: ' . $e->getMessage());
			}
		}
	}
}
