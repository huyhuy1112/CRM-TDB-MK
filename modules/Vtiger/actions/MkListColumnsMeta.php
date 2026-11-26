<?php
/**
 * JSON meta for SALES column picker (Quotes / SalesOrder).
 * Curated Kiot-style checkboxes, max 10, nothing locked.
 */
require_once 'include/utils/MkSalesPosListColumns.php';

class Vtiger_MkListColumnsMeta_Action extends Vtiger_Action_Controller {

	public function checkPermission(Vtiger_Request $request) {
		$moduleName = $this->resolveSourceModule($request);
		if (!Users_Privileges_Model::isPermitted($moduleName, 'DetailView')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			$moduleName = $this->resolveSourceModule($request);
			if ($moduleName === 'SalesOrder') {
				require_once 'modules/SalesOrder/helpers/CustomerContactFields.php';
				SalesOrder_CustomerContactFields_Helper::ensure();
			}
			if ($moduleName === 'Quotes') {
				require_once 'modules/Quotes/helpers/CustomerContactFields.php';
				Quotes_CustomerContactFields_Helper::ensure();
			}
			$cvId = (int) $request->get('cvid');
			if ($cvId <= 0) {
				$cvId = (int) $request->get('viewname');
			}
			if ($cvId <= 0) {
				$response->setError(400, 'missing_cvid');
				$response->emit();
				return;
			}

			$cvModel = CustomView_Record_Model::getInstanceById($cvId);
			if (!$cvModel) {
				$response->setError(404, 'filter_not_found');
				$response->emit();
				return;
			}

			$moduleModel = Vtiger_Module_Model::getInstance($moduleName);
			if (!$moduleModel) {
				$response->setError(404, 'module_not_found');
				$response->emit();
				return;
			}

			$cvNames = $cvModel->getSelectedFields();
			if (!is_array($cvNames)) {
				$cvNames = array();
			}
			$preferred = $this->preferredHeaders($moduleName, $moduleModel);
			$visible = MkSalesPosListColumns::resolveHeaders($moduleName, $moduleModel, $cvNames, $preferred);

			$editable = true;
			if (method_exists($cvModel, 'isCvEditable')) {
				$editable = (bool) $cvModel->isCvEditable();
			}

			$response->setResult(array(
				'success' => true,
				'module' => $moduleName,
				'cvid' => $cvId,
				'viewname' => (string) $cvModel->get('viewname'),
				'max' => MkSalesPosListColumns::MAX,
				'editable' => $editable,
				'fields' => MkSalesPosListColumns::pickerFields($moduleName, $moduleModel, $visible),
			));
		} catch (Exception $e) {
			$response->setError(500, $e->getMessage());
		}
		$response->emit();
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateReadAccess();
	}

	protected function resolveSourceModule(Vtiger_Request $request) {
		$moduleName = trim((string) $request->get('source_module'));
		if ($moduleName === '') {
			$moduleName = trim((string) $request->getModule());
		}
		if (!in_array($moduleName, array('Quotes', 'SalesOrder'), true)) {
			$moduleName = 'Quotes';
		}
		return $moduleName;
	}

	protected function preferredHeaders($moduleName, Vtiger_Module_Model $moduleModel) {
		if ($moduleName === 'SalesOrder') {
			$paid = '';
			foreach (array('received', 'paid', 'mk_customer_paid') as $fieldName) {
				if (MkSalesPosListColumns::isFieldAvailable($moduleModel, $fieldName)) {
					$paid = $fieldName;
					break;
				}
			}
			$status = '';
			foreach (array('sostatus', 'salesorder_status') as $fieldName) {
				if (MkSalesPosListColumns::isFieldAvailable($moduleModel, $fieldName)) {
					$status = $fieldName;
					break;
				}
			}
			$headers = array('salesorder_no', 'createdtime', 'account_id', 'mk_customer_phone', 'mk_customer_email', 'bill_street');
			if ($paid !== '') {
				$headers[] = $paid;
			}
			if ($status !== '') {
				$headers[] = $status;
			}
			$headers[] = 'total';
			$headers[] = 'hdnGrandTotal';
			return $headers;
		}
		return array(
			'quote_no',
			'account_id',
			'mk_customer_phone',
			'mk_customer_email',
			'bill_street',
			'assigned_user_id',
			'total',
			'hdnGrandTotal',
			'quotestage',
		);
	}
}
