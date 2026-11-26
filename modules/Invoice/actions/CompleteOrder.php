<?php
/*+***********************************************************************************
 * Kế toán đánh dấu đơn hàng "Hoàn thành" từ danh sách Trạng thái đơn hàng.
 * Chỉ Kế toán / KTT / Admin (BGĐ) được bấm. Sales chỉ xem trạng thái.
 *************************************************************************************/

class Invoice_CompleteOrder_Action extends Vtiger_Action_Controller {

	public function checkPermission(Vtiger_Request $request) {
		$recordId = (int) $request->get('record');
		if ($recordId <= 0) {
			throw new AppException(vtranslate('LBL_RECORD_NOT_FOUND'));
		}
		if (!Users_Privileges_Model::isPermitted('Invoice', 'DetailView', $recordId)) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		if (!self::currentUserCanComplete()) {
			throw new AppException('Chỉ kế toán hoặc quản lý mới được đánh dấu Hoàn thành.');
		}
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateWriteAccess();
	}

	/**
	 * Kế toán / KTT / Admin (BGĐ) được phép đánh dấu Hoàn thành.
	 * @return bool
	 */
	public static function currentUserCanComplete() {
		$userModel = Users_Record_Model::getCurrentUserModel();
		if (!$userModel) {
			return false;
		}
		if (method_exists($userModel, 'isAdminUser') && $userModel->isAdminUser()) {
			return true;
		}
		require_once 'modules/Home/helpers/RbacMatrix.php';
		$persona = Home_RbacMatrix_Helper::resolvePersona($userModel);
		return in_array($persona, array(
			Home_RbacMatrix_Helper::PERSONA_ACCOUNTANT,
			Home_RbacMatrix_Helper::PERSONA_CHIEF_ACCOUNTANT,
			Home_RbacMatrix_Helper::PERSONA_BGD,
			Home_RbacMatrix_Helper::PERSONA_CEO,
		), true);
	}

	public function process(Vtiger_Request $request) {
		$recordId = (int) $request->get('record');
		$response = new Vtiger_Response();

		try {
			if (getSalesEntityType($recordId) !== 'Invoice') {
				throw new Exception('Bản ghi không phải hóa đơn.');
			}
			require_once 'modules/Invoice/models/MisaSyncService.php';
			$result = Invoice_MisaSyncService::markCompletedByAccounting($recordId);
			if (empty($result['success'])) {
				throw new Exception(!empty($result['message']) ? (string) $result['message'] : 'Không cập nhật được trạng thái.');
			}
			$response->setResult(array(
				'success' => true,
				'invoiceid' => $recordId,
				'invoicestatus' => isset($result['invoicestatus']) ? (string) $result['invoicestatus'] : 'Hoàn thành',
				'message' => isset($result['message']) ? (string) $result['message'] : 'Đã đánh dấu Hoàn thành.',
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}

		$response->emit();
	}
}
