<?php
/**
 * Shared Sales picklist catalog API — Leads / Opp / Contact / Túi Bao.
 * mode: list | add | delete
 * field: business_model | franchise_status | customer_type | data_source | contact_status | franchise_finance | franchise_area
 */
require_once 'modules/Vtiger/helpers/SalesFieldCatalogHelper.php';

class Vtiger_SalesFieldCatalog_Action extends Vtiger_Action_Controller {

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
		$mode = strtolower((string) $request->get('mode'));
		if (in_array($mode, array('add', 'delete'), true)) {
			$request->validateWriteAccess();
		}
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		$mode = strtolower((string) $request->get('mode'));
		$field = trim((string) $request->get('field'));
		if ($field === '') {
			$field = trim((string) $request->get('field_key'));
		}
		try {
			switch ($mode) {
				case 'list':
				case 'dump':
					if ($field !== '') {
						$response->setResult(array(
							'success' => true,
							'field' => $field,
							'values' => Vtiger_SalesFieldCatalog_Helper::listLabels($field),
						));
					} else {
						$response->setResult(array(
							'success' => true,
							'catalogs' => Vtiger_SalesFieldCatalog_Helper::dumpAll(),
						));
					}
					break;
				case 'add':
					$values = Vtiger_SalesFieldCatalog_Helper::add($field, $request->get('label'));
					$response->setResult(array(
						'success' => true,
						'field' => $field,
						'values' => $values,
					));
					break;
				case 'delete':
					$code = $request->get('code');
					if ($code === null || $code === '') {
						$code = $request->get('label');
					}
					$values = Vtiger_SalesFieldCatalog_Helper::delete($field, $code);
					$response->setResult(array(
						'success' => true,
						'field' => $field,
						'values' => $values,
					));
					break;
				default:
					throw new Exception('Unknown mode: ' . $mode);
			}
		} catch (Exception $e) {
			$response->setError(500, $e->getMessage());
		}
		$response->emit();
	}
}
