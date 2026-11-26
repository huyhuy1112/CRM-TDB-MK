<?php
/*+***********************************************************************************
 * API — Quản lý vòng đời khách hàng.
 *
 * URL: index.php?module=Contacts&action=LifecycleApi&mode=...
 *
 * mode:
 *   list        — danh sách khách + giai đoạn vòng đời (lọc + phân trang)
 *   stages      — đọc bộ giai đoạn + mapping tag
 *   save_stage  — thêm/sửa giai đoạn (admin)
 *   delete_stage— xoá giai đoạn (admin)
 *   save_map    — lưu mapping tag → giai đoạn (admin)
 *   delete_map  — xoá mapping tag → giai đoạn (admin)
 *   save_manual — sale ghi đè giai đoạn cho khách của mình
 *   thresholds  — đọc ngưỡng
 *   save_thresholds — ghi ngưỡng (admin)
 *
 * Phân quyền:
 *   - list: sale chỉ thấy khách của mình; leader/CEO/admin thấy tất cả
 *   - ghi cấu hình: chỉ admin
 *************************************************************************************/

require_once 'modules/Vtiger/models/LifecycleStageService.php';
require_once 'modules/Vtiger/models/LifecycleCustomerService.php';

class Contacts_LifecycleApi_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		return true;
	}

	/**
	 * Mode ghi dữ liệu bắt buộc POST + CSRF.
	 */
	public function validateRequest(Vtiger_Request $request) {
		$mode = strtolower((string) $request->get('mode'));
		$write = array('save_stage', 'delete_stage', 'save_map', 'delete_map', 'save_manual', 'save_thresholds');
		if (in_array($mode, $write, true)) {
			$request->validateWriteAccess();
			return;
		}
		$request->validateReadAccess();
	}

	/**
	 * Chỉ admin được sửa cấu hình vòng đời.
	 */
	protected function isAdmin() {
		try {
			$user = Users_Record_Model::getCurrentUserModel();
			return $user ? (bool) $user->isAdminUser() : false;
		} catch (Exception $e) {
			return false;
		}
	}

	protected function currentUserId() {
		try {
			$user = Users_Record_Model::getCurrentUserModel();
			return $user ? (int) $user->getId() : 0;
		} catch (Exception $e) {
			return 0;
		}
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		$mode = strtolower((string) $request->get('mode'));
		if ($mode === '') {
			$mode = 'list';
		}
		try {
			switch ($mode) {
				case 'list':
					$this->modeList($request, $response);
					break;
				case 'stages':
					$this->modeStages($request, $response);
					break;
				case 'save_stage':
					$this->modeSaveStage($request, $response);
					break;
				case 'delete_stage':
					$this->modeDeleteStage($request, $response);
					break;
				case 'save_map':
					$this->modeSaveMap($request, $response);
					break;
				case 'delete_map':
					$this->modeDeleteMap($request, $response);
					break;
				case 'save_manual':
					$this->modeSaveManual($request, $response);
					break;
				case 'thresholds':
					$this->modeThresholds($request, $response);
					break;
				case 'save_thresholds':
					$this->modeSaveThresholds($request, $response);
					break;
				default:
					$response->setResult(array('success' => false, 'error' => 'Mode không hợp lệ: ' . $mode));
					break;
			}
		} catch (Exception $e) {
			$response->setResult(array('success' => false, 'error' => $e->getMessage()));
		} catch (Error $e) {
			$response->setResult(array('success' => false, 'error' => $e->getMessage()));
		}
		$response->emit();
	}

	/* ------------------------------------------------------------------ */

	protected function modeList(Vtiger_Request $request, Vtiger_Response $response) {
		$userId = $this->currentUserId();
		$seeAll = Vtiger_LifecycleCustomerService::canSeeAll();

		$filters = array(
			'stage' => (string) $request->get('stage'),
			'business_model' => (string) $request->get('business_model'),
			'keyword' => (string) $request->get('keyword'),
			'idle_days' => (int) $request->get('idle_days'),
			'care_state' => (string) $request->get('care_state'),
			'alert' => (string) $request->get('alert'),
			'limit' => (int) $request->get('limit'),
			'offset' => (int) $request->get('offset'),
		);

		$ownerId = (int) $request->get('owner_id');
		if ($ownerId > 0 && $seeAll) {
			$filters['owner_id'] = $ownerId;
		} else {
			/* Sale: chỉ khách của mình. */
			$filters['owner_id'] = $userId;
		}

		$data = Vtiger_LifecycleCustomerService::listCustomers($filters);
		$response->setResult(array(
			'success' => true,
			'rows' => $data['rows'],
			'total' => $data['total'],
			'stage_counts' => $data['stage_counts'],
			'stats' => isset($data['stats']) ? $data['stats'] : array(),
			'see_all' => $seeAll ? 1 : 0,
			'stages' => Vtiger_LifecycleStageService::stages(),
			'models' => Vtiger_LifecycleCustomerService::listUsers(),
			'business_models' => Vtiger_LifecycleStageService::businessModels(),
		));
	}

	protected function modeStages(Vtiger_Request $request, Vtiger_Response $response) {
		$rows = Vtiger_LifecycleStageService::mapRows('Contacts');
		$tags = array();
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$svc = HelpDesk_TagRuleEngineService::getInstance();
			foreach ($svc->getTags() as $tag) {
				if (empty($tag['scope_contact'])) {
					continue;
				}
				$tags[] = array(
					'id' => (string) $tag['id'],
					'name' => (string) $tag['name'],
					'category' => (string) $tag['category'],
				);
			}
		} catch (Exception $e) {
			$tags = array();
		}
		$response->setResult(array(
			'success' => true,
			'stages' => Vtiger_LifecycleStageService::stages(true),
			'map' => $rows,
			'tags' => $tags,
			'thresholds' => Vtiger_LifecycleStageService::thresholds(),
			'threshold_catalog' => array_merge(
				Vtiger_LifecycleStageService::thresholdCatalog(),
				Vtiger_LifecycleStageService::modelThresholdCatalog()
			),
			'is_admin' => $this->isAdmin() ? 1 : 0,
		));
	}

	protected function modeSaveStage(Vtiger_Request $request, Vtiger_Response $response) {
		if (!$this->isAdmin()) {
			$response->setResult(array('success' => false, 'error' => 'Chỉ Admin được chỉnh bộ giai đoạn.'));
			return;
		}
		$res = Vtiger_LifecycleStageService::saveStage(array(
			'code' => (string) $request->get('code'),
			'label' => (string) $request->get('label'),
			'sort_order' => $request->get('sort_order'),
			'source' => (string) $request->get('source'),
			'is_active' => $request->get('is_active'),
		));
		$response->setResult($res);
	}

	protected function modeDeleteStage(Vtiger_Request $request, Vtiger_Response $response) {
		if (!$this->isAdmin()) {
			$response->setResult(array('success' => false, 'error' => 'Chỉ Admin được xoá giai đoạn.'));
			return;
		}
		$response->setResult(Vtiger_LifecycleStageService::deleteStage((string) $request->get('code')));
	}

	protected function modeSaveMap(Vtiger_Request $request, Vtiger_Response $response) {
		if (!$this->isAdmin()) {
			$response->setResult(array('success' => false, 'error' => 'Chỉ Admin được khai báo mapping.'));
			return;
		}
		$response->setResult(Vtiger_LifecycleStageService::saveMap(
			(string) $request->get('tag_id'),
			(string) $request->get('stage_code')
		));
	}

	protected function modeDeleteMap(Vtiger_Request $request, Vtiger_Response $response) {
		if (!$this->isAdmin()) {
			$response->setResult(array('success' => false, 'error' => 'Chỉ Admin được xoá mapping.'));
			return;
		}
		$response->setResult(Vtiger_LifecycleStageService::deleteMap((string) $request->get('tag_id')));
	}

	protected function modeSaveManual(Vtiger_Request $request, Vtiger_Response $response) {
		$contactId = (int) $request->get('contact_id');
		$userId = $this->currentUserId();
		$seeAll = Vtiger_LifecycleCustomerService::canSeeAll();
		/* Sale chỉ được sửa khách của mình. */
		if (!$seeAll) {
			$db = PearDatabase::getInstance();
			$res = $db->pquery(
				'SELECT smownerid FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0 LIMIT 1',
				array($contactId)
			);
			$owner = ($res && $db->num_rows($res) > 0) ? (int) $db->query_result($res, 0, 'smownerid') : 0;
			if ($owner !== $userId) {
				$response->setResult(array('success' => false, 'error' => 'Chỉ được cập nhật khách của mình.'));
				return;
			}
		}
		$response->setResult(Vtiger_LifecycleCustomerService::saveManualStage(
			$contactId,
			(string) $request->get('stage_code')
		));
	}

	protected function modeThresholds(Vtiger_Request $request, Vtiger_Response $response) {
		$response->setResult(array(
			'success' => true,
			'thresholds' => Vtiger_LifecycleStageService::thresholds(),
			'threshold_catalog' => array_merge(
				Vtiger_LifecycleStageService::thresholdCatalog(),
				Vtiger_LifecycleStageService::modelThresholdCatalog()
			),
			'is_admin' => $this->isAdmin() ? 1 : 0,
		));
	}

	protected function modeSaveThresholds(Vtiger_Request $request, Vtiger_Response $response) {
		if (!$this->isAdmin()) {
			$response->setResult(array('success' => false, 'error' => 'Chỉ Admin được chỉnh ngưỡng.'));
			return;
		}
		$payload = array();
		$raw = $request->get('thresholds');
		if (is_array($raw)) {
			$payload = $raw;
		} else {
			$json = (string) $request->get('thresholds_json');
			if ($json !== '') {
				$decoded = json_decode($json, true);
				if (is_array($decoded)) {
					$payload = $decoded;
				}
			}
		}
		$response->setResult(Vtiger_LifecycleStageService::saveThresholds($payload));
	}
}
