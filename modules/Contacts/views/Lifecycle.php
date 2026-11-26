<?php
/*+***********************************************************************************
 * Quản lý vòng đời khách hàng — VIEW.
 *
 * URL: index.php?module=Contacts&view=Lifecycle&app=SALES
 *
 * - Sale: chỉ thấy khách của mình.
 * - Leader / CEO / Admin: thấy tất cả + tổng quan theo giai đoạn.
 *************************************************************************************/

require_once 'modules/Vtiger/models/LifecycleStageService.php';
require_once 'modules/Vtiger/models/LifecycleCustomerService.php';

class Contacts_Lifecycle_View extends Vtiger_Index_View {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		return true;
	}

	protected function preProcessTplName(Vtiger_Request $request) {
		return 'LifecycleViewPreProcess.tpl';
	}

	public function preProcess(Vtiger_Request $request, $display = true) {
		$viewer = $this->getViewer($request);
		parent::preProcess($request, false);
		$moduleName = $request->getModule();
		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('MODULE_NAME', $moduleName);
		$viewer->assign('MODULE_MODEL', Vtiger_Module_Model::getInstance($moduleName));
		$viewer->assign('VIEW', 'Lifecycle');
		$appName = (string) $request->get('app');
		$viewer->assign('SELECTED_MENU_CATEGORY', $appName !== '' ? $appName : 'SALES');
		$viewer->assign('MENU_SELECTED_MODULENAME', 'Contacts');
		if ($display) {
			$this->preProcessDisplay($request);
		}
	}

	public function postProcess(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$viewer->view('LifecycleViewPostProcess.tpl', $request->getModule());
		Vtiger_Basic_View::postProcess($request);
	}

	public function getHeaderScripts(Vtiger_Request $request) {
		$headerScriptInstances = parent::getHeaderScripts($request);
		/* JS/CSS của màn này được nạp trực tiếp trong LifecycleViewPreProcess.tpl (kèm cache-bust). */
		return $headerScriptInstances;
	}

	public function getHeaderCss(Vtiger_Request $request) {
		$headerCssInstances = parent::getHeaderCss($request);
		/* CSS của màn này được nạp trực tiếp trong LifecycleViewPreProcess.tpl (kèm cache-bust). */
		return $headerCssInstances;
	}

	public function process(Vtiger_Request $request) {
		Vtiger_LifecycleStageService::ensureSchema();
		$viewer = $this->getViewer($request);

		$user = Users_Record_Model::getCurrentUserModel();
		$isAdmin = $user ? (bool) $user->isAdminUser() : false;
		$seeAll = Vtiger_LifecycleCustomerService::canSeeAll($user);

		$viewer->assign('LC_IS_ADMIN', $isAdmin ? 1 : 0);
		$viewer->assign('LC_SEE_ALL', $seeAll ? 1 : 0);
		$viewer->assign('LC_STAGES', Vtiger_LifecycleStageService::stages());
		$viewer->assign('LC_MODELS', Vtiger_LifecycleCustomerService::listUsers());
		$viewer->assign('LC_BUSINESS_MODELS', Vtiger_LifecycleStageService::businessModels());
		$viewer->assign('LC_CURRENT_USERID', $user ? (int) $user->getId() : 0);

		$viewer->view('Lifecycle.tpl', $request->getModule());
	}
}
