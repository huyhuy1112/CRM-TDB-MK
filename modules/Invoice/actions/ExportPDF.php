<?php
/*+***********************************************************************************
 * Invoice PDF/print uses the same PHIẾU ĐẶT HÀNG helper as SalesOrder.
 *************************************************************************************/

require_once 'modules/SalesOrder/helpers/SaleInvoicePdf.php';

class Invoice_ExportPDF_Action extends Inventory_ExportPDF_Action {

	public function process(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		$recordId = $request->get('record');

		$focus = CRMEntity::getInstance($moduleName);
		$focus->retrieve_entity_info($recordId, $moduleName);
		$focus->apply_field_security();
		$focus->id = $recordId;

		$fileName = $moduleName . '_' . getModuleSequenceNumber($moduleName, $recordId) . '.pdf';
		$isPreview = $request->get('preview') === '1' || $request->get('mode') === 'inline';

		SalesOrder_SaleInvoicePdf_Helper::output($focus, $moduleName, $fileName, $isPreview ? 'I' : 'D');
		exit;
	}
}
