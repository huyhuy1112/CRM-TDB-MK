<?php
/**
 * API tag đã bị xoá (read-only) cho popover "Sửa thẻ".
 * Trả về danh sách id tag đã xoá trong Quản lý rule để client ẩn chip tương ứng.
 */
require_once 'modules/Vtiger/helpers/TagCatalogHelper.php';

class Vtiger_TagCatalog_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		$currentUser = Users_Record_Model::getCurrentUserModel();
		if (!$currentUser || !$currentUser->getId()) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return true;
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateReadAccess();
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			$deleted = array_keys(Vtiger_TagCatalog_Helper::deletedTagIds());
			$response->setResult(array(
				'success' => true,
				'deleted' => $deleted,
				'active' => Vtiger_TagCatalog_Helper::activeTags(),
			));
		} catch (Exception $e) {
			$response->setError(500, $e->getMessage());
		}
		$response->emit();
	}
}
