<?php
/*+***********************************************************************************
 * Trạng thái đơn hàng — Lịch sử chi trả (Invoice).
 *
 * Lịch sử chi trả được lưu theo ĐƠN HÀNG (vtiger_mk_so_payment.salesorderid),
 * nên Invoice chỉ cần resolve về đơn hàng gốc rồi trả lại danh sách lần trả
 * kèm hình thức thanh toán (Tiền mặt / Chuyển khoản).
 *************************************************************************************/

class Invoice_PaymentHistory_Action extends Vtiger_Action_Controller {

	public function checkPermission(Vtiger_Request $request) {
		$recordId = (int) $request->get('record');
		if ($recordId <= 0) {
			throw new AppException(vtranslate('LBL_RECORD_NOT_FOUND'));
		}
		if (!Users_Privileges_Model::isPermitted('Invoice', 'DetailView', $recordId)) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
	}

	public function process(Vtiger_Request $request) {
		$recordId = (int) $request->get('record');
		$response = new Vtiger_Response();
		try {
			if (getSalesEntityType($recordId) !== 'Invoice') {
				throw new Exception('Bản ghi không phải trạng thái đơn hàng.');
			}
			$soId = (int) $request->get('so_id');
			if ($soId <= 0) {
				$soId = $this->resolveSalesOrderId($recordId);
			}
			if ($soId <= 0) {
				$response->setResult(array(
					'success' => true,
					'order_no' => '',
					'total' => '',
					'paid' => '',
					'surplus' => 0,
					'surplus_display' => '',
					'rows' => array(),
				));
				$response->emit();
				return;
			}

			require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
			$history = SalesOrder_PaymentLedger_Helper::listForOrder($soId);
			$response->setResult(array(
				'success' => true,
				'order_no' => $history['order_no'],
				'total' => isset($history['total_display']) ? $history['total_display'] : '',
				'paid' => isset($history['paid_display']) ? $history['paid_display'] : '',
				'surplus' => isset($history['surplus']) ? $history['surplus'] : 0,
				'surplus_display' => isset($history['surplus_display']) ? $history['surplus_display'] : '',
				'rows' => $history['rows'],
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	protected function resolveSalesOrderId($invoiceId) {
		$db = PearDatabase::getInstance();
		$rs = $db->pquery(
			'SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?',
			array((int) $invoiceId)
		);
		if ($rs && $db->num_rows($rs) > 0) {
			return (int) $db->query_result($rs, 0, 'salesorderid');
		}
		return 0;
	}
}
