<?php
/*+***********************************************************************************
 * API cho 4 báo cáo CRM mới (BC1–BC4): AOV, tái mua hàng, case chưa xử lý, thời gian phản hồi.
 *************************************************************************************/

require_once 'modules/Reports/models/CrmReportData.php';
require_once 'modules/Reports/models/Bc1AovService.php';
require_once 'modules/Reports/models/Bc2RepurchaseService.php';
require_once 'modules/Reports/models/Bc3CasesService.php';
require_once 'modules/Reports/models/Bc4ResponseService.php';

class Reports_CrmReportApi_Action extends Vtiger_Action_Controller {

	public function checkPermission(Vtiger_Request $request) {
		if (!Users_Privileges_Model::isPermitted('Reports', 'DetailView')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
		}
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateReadAccess();
	}

	public function process(Vtiger_Request $request) {
		@ini_set('display_errors', '0');
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}
		ob_start();
		$response = new Vtiger_Response();
		$response->setEmitType(Vtiger_Response::$EMIT_JSON);

		$report = strtolower(trim((string)$request->get('report')));
		$filters = Reports_CrmReportData_Model::applyPeriod(array(
			'date_from' => (string)$request->get('date_from'),
			'date_to' => (string)$request->get('date_to'),
			'report_period' => (string)$request->get('report_period'),
			'owner_id' => (int)$request->get('owner_id'),
			'board' => (string)$request->get('board'),
			'status' => (string)$request->get('status'),
			'priority' => (string)$request->get('priority'),
		));

		try {
			switch ($report) {
				case 'bc1':
					$payload = Reports_Bc1AovService_Model::build($filters);
					break;
				case 'bc2':
					$payload = Reports_Bc2RepurchaseService_Model::build($filters);
					break;
				case 'bc3':
					$payload = Reports_Bc3CasesService_Model::build($filters);
					break;
				case 'bc4':
					$payload = Reports_Bc4ResponseService_Model::build($filters);
					break;
				default:
					throw new Exception('Unknown report');
			}
			$response->setResult(array('success' => true, 'report' => $report, 'payload' => $payload));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}

		@ob_end_clean();
		$response->emit();
	}
}
