<?php
/*+***********************************************************************************
 * Settings → Tích hợp hệ thống → Tài liệu API.
 *
 * Trang tài liệu API tương tác cho đối tác tích hợp bên ngoài.
 * Dữ liệu lấy từ Settings_Vtiger_ApiDocsCatalog (single source of truth).
 *************************************************************************************/

require_once 'modules/Settings/Vtiger/models/ApiDocsCatalog.php';
require_once 'modules/Settings/Vtiger/models/ApiDocsMenu.php';

class Settings_Vtiger_ApiDocs_View extends Settings_Vtiger_Index_View {

	const MENU_NAME = 'LBL_NK_API_DOCS';
	const MENU_LINK = 'index.php?module=Vtiger&parent=Settings&view=ApiDocs';

	public function preProcessSettings(Vtiger_Request $request, $display = true) {
		try {
			Settings_Vtiger_ApiDocsMenu_Model::ensureInstalled();
		} catch (Exception $e) {
			// ignore — menu may already exist
		}
		parent::preProcessSettings($request, $display);
	}

	/**
	 * Đăng ký mục "Tài liệu API" trong Cài đặt (Cài đặt khác).
	 */
	public static function ensureSettingsMenu() {
		Settings_Vtiger_ApiDocsMenu_Model::ensureInstalled();
	}

	public function process(Vtiger_Request $request) {
		$qualifiedName = $request->getModule(false);

		$apis = Settings_Vtiger_ApiDocsCatalog::apis();
		$stats = Settings_Vtiger_ApiDocsCatalog::stats();
		$baseUrl = Settings_Vtiger_ApiDocsCatalog::baseUrl();

		// Chuẩn hoá để template dùng trực tiếp.
		$list = array();
		foreach ($apis as $api) {
			$modes = isset($api['modes']) ? $api['modes'] : array();
			$api['modeCount'] = count($modes);
			$api['writeCount'] = 0;
			foreach ($modes as $m) {
				if (!empty($m['write'])) {
					$api['writeCount']++;
				}
			}
			$api['fullUrl'] = rtrim($baseUrl, '/') . '/' . ltrim($api['url'], '/');
			$list[] = $api;
		}

		$viewer = $this->getViewer($request);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedName);
		$viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
		$viewer->assign('API_DOCS', $list);
		$viewer->assign('API_DOCS_STATS', $stats);
		$viewer->assign('API_DOCS_BASE_URL', $baseUrl);
		$viewer->assign('API_DOCS_MENU_LINK', self::MENU_LINK);
		$viewer->view('ApiDocs.tpl', $qualifiedName);
	}

	function getPageTitle(Vtiger_Request $request) {
		return vtranslate('LBL_NK_API_DOCS', $request->getModule(false));
	}

	function getHeaderScripts(Vtiger_Request $request) {
		$headerScriptInstances = parent::getHeaderScripts($request);
		$jsFileNames = array(
			'~layouts/v7/modules/Settings/Vtiger/resources/ApiDocs.js',
		);
		$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		if (method_exists($this, 'appendAssetCacheVer')) {
			self::appendAssetCacheVer($jsScriptInstances, 'src', '20261111_apidocs1');
		}
		return array_merge($headerScriptInstances, $jsScriptInstances);
	}

	public function getHeaderCss(Vtiger_Request $request) {
		$headerCssInstances = parent::getHeaderCss($request);
		$cssFileNames = array(
			'~layouts/v7/modules/Settings/Vtiger/resources/ApiDocs.css',
		);
		$cssInstances = $this->checkAndConvertCssStyles($cssFileNames);
		if (method_exists($this, 'appendAssetCacheVer')) {
			self::appendAssetCacheVer($cssInstances, 'href', '20261111_apidocs1');
		}
		return array_merge($headerCssInstances, $cssInstances);
	}
}
