<?php
/*+***********************************************************************************
 * Trung tâm Cảnh báo / Thông báo / Lịch hẹn / Việc cần xử lý.
 *
 * URL: index.php?module=Home&view=NoticeCenter&app=MANAGEMENT
 *      index.php?module=Home&view=NoticeCenter&tab=canh_bao&ownerid=12
 *************************************************************************************/

require_once 'modules/Vtiger/models/NoticeCenterService.php';

class Home_NoticeCenter_View extends Vtiger_Index_View {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		return true;
	}

	protected function preProcessTplName(Vtiger_Request $request) {
		return 'NoticeCenterViewPreProcess.tpl';
	}

	public function preProcess(Vtiger_Request $request, $display = true) {
		$viewer = $this->getViewer($request);
		parent::preProcess($request, false);
		$moduleName = $request->getModule();
		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('MODULE_NAME', $moduleName);
		$viewer->assign('MODULE_MODEL', Vtiger_Module_Model::getInstance($moduleName));
		$viewer->assign('VIEW', 'NoticeCenter');
		// Trung tâm thuộc app MANAGEMENT (cùng khung với Main Page)
		$viewer->assign('SELECTED_MENU_CATEGORY', 'MANAGEMENT');
		$viewer->assign('MENU_SELECTED_MODULENAME', 'Home');
		if ($display) {
			$this->preProcessDisplay($request);
		}
	}

	public function postProcess(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$viewer->view('NoticeCenterViewPostProcess.tpl', $request->getModule());
		Vtiger_Basic_View::postProcess($request);
	}

	public function process(Vtiger_Request $request) {
		Vtiger_NoticeCenterService::ensureSchema();
		Vtiger_NoticeCenterService::reviveSnoozed();
		Vtiger_NoticeCenterService::promoteOverdueAppointments();

		$user = Users_Record_Model::getCurrentUserModel();
		$isAdmin = $user ? (bool) $user->isAdminUser() : false;
		$userId = $user ? (int) $user->getId() : 0;
		$scope = Vtiger_NoticeCenterService::scopeForUser($userId, $isAdmin);
		$seeAll = !empty($scope['see_all']);

		$viewer = $this->getViewer($request);
		$viewer->assign('NK_TAXONOMY', Vtiger_NoticeCenterService::taxonomyForTypes($scope['allowed_types']));
		$viewer->assign('NK_SEVERITIES', array(
			array('value' => 1, 'label' => 'Nhắc nhở'),
			array('value' => 2, 'label' => 'Cảnh báo'),
			array('value' => 3, 'label' => 'Khẩn cấp'),
		));
		$viewer->assign('NK_STATUSES', Vtiger_NoticeCenterService::statuses());
		$viewer->assign('NK_IS_ADMIN', $isAdmin ? 1 : 0);
		$viewer->assign('NK_SEE_ALL', $seeAll ? 1 : 0);
		$viewer->assign('NK_SCOPE', $scope);
		$viewer->assign('NK_SCOPE_LABEL', isset($scope['label']) ? $scope['label'] : '');
		$viewer->assign('NK_ROLE_NAME', isset($scope['role']) ? $scope['role'] : '');
		$viewer->assign('NK_CURRENT_USERID', $userId);
		$viewer->assign('NK_ACTIVE_TAB', trim((string) $request->get('tab')));
		$viewer->assign('NK_ACTIVE_OWNER', (int) $request->get('ownerid'));

		// Danh sách nhân viên: CEO/Admin thấy hết
		$users = array();
		if ($seeAll) {
			$db = PearDatabase::getInstance();
			$res = $db->pquery(
				"SELECT id, user_name, first_name, last_name FROM vtiger_users
				 WHERE status = 'Active' AND deleted = 0 ORDER BY last_name, first_name",
				array()
			);
			if ($res) {
				while ($row = $db->fetchByAssoc($res)) {
					$name = trim($row['first_name'] . ' ' . $row['last_name']);
					if ($name === '') {
						$name = (string) $row['user_name'];
					}
					$users[] = array('id' => (int) $row['id'], 'name' => $name);
				}
			}
		}
		$viewer->assign('NK_USERS', $users);

		$viewer->view('NoticeCenter.tpl', $request->getModule());
	}
}
