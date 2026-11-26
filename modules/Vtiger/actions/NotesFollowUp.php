<?php
/**
 * API ghi chú list + lịch CS tiếp theo + cảnh báo chuông.
 * mode: save | batch
 */
require_once 'modules/Vtiger/helpers/NotesFollowUpHelper.php';

class Vtiger_NotesFollowUp_Action extends Vtiger_Action_Controller {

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
		if ($mode === 'save') {
			$request->validateWriteAccess();
		}
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		$mode = strtolower((string) $request->get('mode'));
		try {
			switch ($mode) {
				case 'save':
					$module = $request->get('src_module');
					if ($module === null || $module === '') {
						$module = $request->get('record_module');
					}
					if ($module === null || $module === '') {
						$module = $request->get('module_name');
					}
					$recordId = $request->get('record');
					if ($recordId === null || $recordId === '') {
						$recordId = $request->get('id');
					}
					$result = Vtiger_NotesFollowUp_Helper::save(
						$module,
						$recordId,
						$request->get('notes'),
						$request->get('follow_up_at'),
						array(
							'notes_field' => $request->get('notes_field'),
							'name' => $request->get('name'),
						)
					);
					$response->setResult($result);
					break;

				case 'batch':
					$module = $request->get('src_module');
					if ($module === null || $module === '') {
						$module = $request->get('record_module');
					}
					if ($module === null || $module === '') {
						$module = $request->get('module_name');
					}
					$idsRaw = $request->get('ids');
					$ids = array();
					if (is_array($idsRaw)) {
						$ids = $idsRaw;
					} elseif (is_string($idsRaw) && $idsRaw !== '') {
						$decoded = json_decode($idsRaw, true);
						if (is_array($decoded)) {
							$ids = $decoded;
						} else {
							$ids = preg_split('/\s*,\s*/', $idsRaw);
						}
					}
					$map = Vtiger_NotesFollowUp_Helper::mapForModule($module, $ids);
					$response->setResult(array(
						'success' => true,
						'module' => Vtiger_NotesFollowUp_Helper::normalizeModule($module),
						'items' => $map,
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
