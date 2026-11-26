<?php
/*+***********************************************************************************
 * ServiceContracts_Referrers_View – "Người giới thiệu" (Tuibao).
 * URL: index.php?module=ServiceContracts&view=Referrers&app=SALES
 * Quản lý hồ sơ người giới thiệu: ngày / tên / nguồn / SĐT / mã hoa hồng /
 * bật-tắt mã / hoạt động từ ngày … đến ngày … .
 * ************************************************************************************/

require_once 'modules/ServiceContracts/models/ReferrerService.php';

class ServiceContracts_Referrers_View extends Vtiger_Index_View {

	protected function preProcessTplName(Vtiger_Request $request) {
		return 'ReferrersViewPreProcess.tpl';
	}

	protected function assignSalesContext(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$moduleName = $request->getModule();
		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('MODULE_NAME', $moduleName);
		$viewer->assign('MODULE_MODEL', Vtiger_Module_Model::getInstance($moduleName));
		$appName = $request->get('app');
		$viewer->assign('SELECTED_MENU_CATEGORY', !empty($appName) ? $appName : 'SALES');
		$viewer->assign('VIEW', 'Referrers');
	}

	public function preProcess(Vtiger_Request $request, $display = true) {
		$this->assignSalesContext($request);
		parent::preProcess($request, false);
		$this->getViewer($request)->assign('MENU_SELECTED_MODULENAME', 'ServiceContracts');
		if ($display) {
			$this->preProcessDisplay($request);
		}
	}

	public function postProcess(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$viewer->view('ReferrersViewPostProcess.tpl', $request->getModule());
		Vtiger_Basic_View::postProcess($request);
	}

	public function getHeaderScripts(Vtiger_Request $request) {
		// JS load trong ReferrersViewPreProcess.tpl (tránh ?mk_v= làm file_exists fail).
		return parent::getHeaderScripts($request);
	}

	public function getHeaderCss(Vtiger_Request $request) {
		// CSS load trong ReferrersViewPreProcess.tpl.
		return parent::getHeaderCss($request);
	}

	public function process(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$referrers = array();
		$sources = array();
		$tiers = array();
		try {
			ServiceContracts_ReferrerService::installSchema();
			$referrers = ServiceContracts_ReferrerService::listReferrers();
			$sources = ServiceContracts_ReferrerService::listSourceOptions();
		} catch (Exception $e) {
			$referrers = array();
			$sources = ServiceContracts_ReferrerService::defaultSources();
		}
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$tiers = HelpDesk_TagRuleEngineService::getInstance()->getAffiliateTiers();
		} catch (Exception $e) {
			$tiers = array();
		}
		$viewer->assign('MK_REFERRERS_JSON', json_encode(
			$referrers,
			JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		));
		$viewer->assign('MK_REFERRER_SOURCES_JSON', json_encode(
			$sources,
			JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		));
		$viewer->assign('MK_REFERRER_TIERS_JSON', json_encode(
			$tiers,
			JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		));
		$viewer->view('Referrers.tpl', $request->getModule());
	}
}
