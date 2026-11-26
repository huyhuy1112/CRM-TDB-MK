<?php
/*+***********************************************************************************
 * Invoice SaveAjax — keep inventory save; notes split via OrderNotes helper.
 *************************************************************************************/

require_once 'modules/Invoice/helpers/OrderNotes.php';

class Invoice_SaveAjax_Action extends Inventory_SaveAjax_Action {

	public function process(Vtiger_Request $request) {
		$recordId = $request->get('record');

		if ($recordId && isset($_REQUEST['action']) && $_REQUEST['action'] == 'SaveAjax') {
			// While saving Invoice record Line items quantities should not get updated
			$_REQUEST['action'] = 'InvoiceAjax';
		}

		if ($request->has('description')) {
			$request->set('description', Invoice_OrderNotes_Helper::sanitizePrintHeaderNotes($request->get('description')));
		}

		return parent::process($request);
	}

	public function saveRecord($request) {
		$whNoteFromRequest = null;
		if ($request->has('mk_wh_note')) {
			$whNoteFromRequest = Invoice_OrderNotes_Helper::cleanPlainText($request->get('mk_wh_note'));
		}
		$recordModel = parent::saveRecord($request);
		try {
			$invoiceId = (int) $recordModel->getId();
			$printNote = $request->has('description')
				? $request->get('description')
				: (string) $recordModel->get('description');
			$whNote = ($whNoteFromRequest !== null)
				? $whNoteFromRequest
				: Invoice_OrderNotes_Helper::loadWhNote($invoiceId, (int) $recordModel->get('salesorder_id'));
			Invoice_OrderNotes_Helper::saveNotes(
				$invoiceId,
				$printNote,
				$whNote,
				(int) $recordModel->get('salesorder_id')
			);
		} catch (Exception $e) {
			/* keep invoice save even if warehouse sync fails */
		} catch (Error $e) {
			/* ignore */
		}
		return $recordModel;
	}
}
