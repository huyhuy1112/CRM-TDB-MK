<?php
/*+***********************************************************************************
 * Invoice SaveNote — Ghi chú (print) + Lưu ý (kho) without full inventory SaveAjax.
 *************************************************************************************/

require_once 'modules/Invoice/helpers/OrderNotes.php';

class Invoice_SaveNote_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		$invoiceId = (int) $request->get('record');
		$soId = (int) $request->get('so_id');
		if ($invoiceId <= 0) {
			throw new AppException(vtranslate('LBL_RECORD_NOT_FOUND'));
		}
		$ok = Users_Privileges_Model::isPermitted('Invoice', 'DetailView', $invoiceId);
		if (!$ok && $soId > 0) {
			$ok = Users_Privileges_Model::isPermitted('SalesOrder', 'DetailView', $soId);
		}
		if (!$ok) {
			$ok = Users_Privileges_Model::isPermitted('SalesOrder', 'DetailView');
		}
		if (!$ok) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateWriteAccess();
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			$invoiceId = (int) $request->get('record');
			$soId = (int) $request->get('so_id');
			$printNote = $request->has('description') ? $request->get('description') : '';
			$whNote = $request->has('mk_wh_note') ? $request->get('mk_wh_note') : '';
			$saved = Invoice_OrderNotes_Helper::saveNotes($invoiceId, $printNote, $whNote, $soId);
			$response->setResult(array(
				'success' => true,
				'description' => array(
					'value' => $saved['description'],
					'display_value' => $saved['description'],
				),
				'mk_wh_note' => array(
					'value' => $saved['mk_wh_note'],
					'display_value' => $saved['mk_wh_note'],
				),
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}
}
