<?php
/*+***********************************************************************************
 * Invoice HTML print — PHIẾU ĐẶT HÀNG (browser print dialog).
 *************************************************************************************/

require_once 'modules/SalesOrder/helpers/SaleInvoicePdf.php';

class Invoice_Print_View extends Vtiger_Index_View {

	public function checkPermission(Vtiger_Request $request) {
		$recordId = $request->get('record');
		$ok = Users_Privileges_Model::isPermitted('Invoice', 'DetailView', $recordId)
			|| Users_Privileges_Model::isPermitted('SalesOrder', 'DetailView');
		if (!$ok) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
	}

	public function preProcess(Vtiger_Request $request, $display = true) {
		return;
	}

	public function postProcess(Vtiger_Request $request) {
		return;
	}

	public function process(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		$recordId = (int) $request->get('record');
		$focus = CRMEntity::getInstance($moduleName);
		$focus->retrieve_entity_info($recordId, $moduleName);
		$focus->apply_field_security();
		$focus->id = $recordId;

		$autoPrint = $request->get('autoprint') === '1' || $request->get('autoprint') === 1;
		SalesOrder_SaleInvoicePdf_Helper::outputHtml($focus, $moduleName, $autoPrint);
	}
}
