<?php
/*+***********************************************************************************
 * Accounts Finance API — công nợ / chiết khấu thanh toán / điều chỉnh nợ.
 * Port từ modules/Contacts/actions/FinanceApi.php.
 *************************************************************************************/

require_once 'modules/Accounts/models/FinanceService.php';

class Accounts_FinanceApi_Action extends Vtiger_Action_Controller {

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
					$id = $this->resolveAccountId($request);
					$response->setResult(array(
						'success' => true,
						'summary' => Accounts_FinanceService::getSummary($id),
					));
					break;

				case 'order_detail':
					$id = $this->resolveAccountId($request);
					$orderId = (int)$request->get('salesorder_id');
					if ($orderId <= 0) {
						$orderId = (int)$request->get('order_id');
					}
					$order = Accounts_FinanceService::getOrderDetail($id, $orderId);
					if ($order === null) {
						throw new Exception('Không tìm thấy đơn hàng của chủ quán này.');
					}
					$response->setResult(array(
						'success' => true,
						'order' => $order,
					));
					break;

				case 'apply_discount':
					$id = $this->resolveAccountId($request);
					$items = $this->parseItems($request->get('items'));
					$applied = Accounts_FinanceService::applyPaymentDiscount(
						$id,
						$items,
						(string)$request->get('note', '')
					);
					$response->setResult(array(
						'success' => true,
						'applied' => $applied,
						'summary' => Accounts_FinanceService::getSummary($id),
					));
					break;

				case 'adjust_debt':
					$id = $this->resolveAccountId($request);
					Accounts_FinanceService::adjustDebt(
						$id,
						(float)$request->get('amount', 0),
						(string)$request->get('date', ''),
						(string)$request->get('description', '')
					);
					$response->setResult(array(
						'success' => true,
						'summary' => Accounts_FinanceService::getSummary($id),
					));
					break;

				case 'update_order_paid':
					$id = $this->resolveAccountId($request);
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
					$updated = Accounts_FinanceService::updateOrderPaid($id, $orderId, (float)$paidRaw, (string)$method);
					$response->setResult(array(
						'success' => true,
						'updated' => $updated,
						'summary' => Accounts_FinanceService::getSummary($id),
					));
					break;

				case 'update_order_discount':
					$id = $this->resolveAccountId($request);
					$orderId = (int)$request->get('salesorder_id');
					if ($orderId <= 0) {
						$orderId = (int)$request->get('order_id');
					}
					$discountRaw = $request->get('payment_discount');
					if ($discountRaw === null || $discountRaw === '') {
						$discountRaw = $request->get('discount', 0);
					}
					$updated = Accounts_FinanceService::updateOrderDiscount($id, $orderId, (float)$discountRaw);
					$response->setResult(array(
						'success' => true,
						'updated' => $updated,
						'summary' => Accounts_FinanceService::getSummary($id),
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
		return Accounts_FinanceService::parseItems($raw);
	}

	protected function resolveAccountId(Vtiger_Request $request) {
		$id = (int)$request->get('record');
		if ($id <= 0) {
			$id = (int)$request->get('id');
		}
		if ($id <= 0) {
			throw new Exception('Thiếu chủ quán.');
		}
		if (!Users_Privileges_Model::isPermitted('Accounts', 'DetailView', $id)) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return $id;
	}
}
