<?php
/*+***********************************************************************************
 * Contacts Finance API — nợ cần thu / chiết khấu thanh toán / điều chỉnh nợ.
 *************************************************************************************/

require_once 'modules/Contacts/models/FinanceService.php';

class Contacts_FinanceApi_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array(
			array('module_parameter' => 'module', 'action' => 'DetailView'),
			array('module_parameter' => 'module', 'action' => 'index'),
		);
	}

	public function checkPermission(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		if (!Users_Privileges_Model::isPermitted($moduleName, 'DetailView')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return true;
	}

	public function validateRequest(Vtiger_Request $request) {
		$mode = strtolower((string)$request->get('mode'));
		if (in_array($mode, array('apply_discount', 'adjust_debt', 'update_order_paid', 'update_order_discount'), true)) {
			$request->validateWriteAccess();
		}
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		$mode = strtolower((string)$request->get('mode'));

		try {
			switch ($mode) {
				case 'summary':
				case 'get':
					$id = $this->resolveContactId($request);
					$response->setResult(array(
						'success' => true,
						'summary' => Contacts_FinanceService::getSummary($id),
					));
					break;

				case 'order_detail':
					$id = $this->resolveContactId($request);
					$orderId = (int)$request->get('salesorder_id');
					if ($orderId <= 0) {
						$orderId = (int)$request->get('order_id');
					}
					$order = Contacts_FinanceService::getOrderDetail($id, $orderId);
					if ($order === null) {
						throw new Exception('Không tìm thấy đơn hàng của khách này.');
					}
					$response->setResult(array(
						'success' => true,
						'order' => $order,
					));
					break;

				case 'apply_discount':
					$id = $this->resolveContactId($request);
					$items = $this->parseItems($request->get('items'));
					$applied = Contacts_FinanceService::applyPaymentDiscount(
						$id,
						$items,
						(string)$request->get('note', '')
					);
					$response->setResult(array(
						'success' => true,
						'applied' => $applied,
						'summary' => Contacts_FinanceService::getSummary($id),
					));
					break;

				case 'adjust_debt':
					$id = $this->resolveContactId($request);
					Contacts_FinanceService::adjustDebt(
						$id,
						(float)$request->get('amount', 0),
						(string)$request->get('date', ''),
						(string)$request->get('description', '')
					);
					$response->setResult(array(
						'success' => true,
						'summary' => Contacts_FinanceService::getSummary($id),
					));
					break;

				case 'update_order_paid':
					$id = $this->resolveContactId($request);
					$orderId = (int)$request->get('salesorder_id');
					if ($orderId <= 0) {
						$orderId = (int)$request->get('order_id');
					}
					$paidRaw = $request->get('paid');
					if ($paidRaw === null || $paidRaw === '') {
						$paidRaw = $request->get('received', 0);
					}
					$method = $request->get('payment_method');
					if ($method === null || $method === '') {
						$method = $request->get('method');
					}
					$updated = Contacts_FinanceService::updateOrderPaid($id, $orderId, (float)$paidRaw, (string)$method);
					$response->setResult(array(
						'success' => true,
						'updated' => $updated,
						'summary' => Contacts_FinanceService::getSummary($id),
					));
					break;

				case 'update_order_discount':
					$id = $this->resolveContactId($request);
					$orderId = (int)$request->get('salesorder_id');
					if ($orderId <= 0) {
						$orderId = (int)$request->get('order_id');
					}
					$discountRaw = $request->get('payment_discount');
					if ($discountRaw === null || $discountRaw === '') {
						$discountRaw = $request->get('discount', 0);
					}
					$updated = Contacts_FinanceService::updateOrderDiscount($id, $orderId, (float)$discountRaw);
					$response->setResult(array(
						'success' => true,
						'updated' => $updated,
						'summary' => Contacts_FinanceService::getSummary($id),
					));
					break;

				default:
					throw new Exception('Unknown mode: ' . $mode);
			}
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}

		$response->emit();
	}

	/**
	 * Nhận danh sách chiết khấu theo nhiều định dạng:
	 *   - "12:200000|15:150000" (định dạng gửi từ JS)
	 *   - JSON array: [{"order_id":12,"amount":200000}]
	 *   - Mảng PHP: [['order_id' => 12, 'amount' => 200000]]
	 */
	protected function parseItems($raw) {
		return Contacts_FinanceService::parseItems($raw);
	}

	protected function resolveContactId(Vtiger_Request $request) {
		$id = (int)$request->get('record');
		if ($id <= 0) {
			$id = (int)$request->get('id');
		}
		if ($id <= 0) {
			throw new Exception('Thiếu khách hàng.');
		}
		if (!Users_Privileges_Model::isPermitted('Contacts', 'DetailView', $id)) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return $id;
	}
}
