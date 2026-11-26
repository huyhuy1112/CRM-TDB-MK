<?php
/*+***********************************************************************************
 * Settings → Cài đặt khác → Báo cáo Google Sheet.
 *
 * Cấu hình đẩy dữ liệu CRM lên Google Sheets (Spreadsheet đích, mẫu tên tab, bật/tắt).
 * Danh mục báo cáo lấy từ Settings_Vtiger_SheetReportRegistry (thêm báo cáo mới không cần sửa UI).
 *
 * @date 2026-11-19
 *************************************************************************************/

require_once 'modules/Settings/Vtiger/models/SheetReportRegistry.php';
require_once 'modules/Settings/Vtiger/models/SheetReportConfig.php';
require_once 'modules/Settings/Vtiger/models/SheetReportsMenu.php';

class Settings_Vtiger_SheetReports_View extends Settings_Vtiger_Index_View {

	const MENU_NAME = 'LBL_NK_SHEET_REPORTS';
	const MENU_LINK = 'index.php?module=Vtiger&parent=Settings&view=SheetReports';

	public function preProcessSettings(Vtiger_Request $request, $display = true) {
		try {
			Settings_Vtiger_SheetReportsMenu_Model::ensureInstalled();
			Settings_Vtiger_SheetReportConfig_Model::ensureSchema();
		} catch (Exception $e) {
			// ignore
		}
		parent::preProcessSettings($request, $display);
	}

	/**
	 * Đăng ký mục "Báo cáo Google Sheet" trong Cài đặt (Cài đặt khác).
	 */
	public static function ensureSettingsMenu() {
		Settings_Vtiger_SheetReportsMenu_Model::ensureInstalled();
	}

	public function process(Vtiger_Request $request) {
		Settings_Vtiger_SheetReportsMenu_Model::ensureInstalled();
		Settings_Vtiger_SheetReportConfig_Model::ensureSchema();

		$qualifiedName = $request->getModule(false);
		$catalog = Settings_Vtiger_SheetReportRegistry_Model::catalogWithConfig();
		$sa = Settings_Vtiger_SheetReportRegistry_Model::serviceAccountInfo();

		// Danh sách kho (để user chọn kho khi "Đẩy thử" từ trang cài đặt).
		$warehouses = array();
		try {
			require_once 'modules/Warehouse/models/WhMgmtService.php';
			foreach (Warehouse_WhMgmtService::listWarehouses() as $w) {
				$warehouses[] = array(
					'id' => (string)$w['id'],
					'name' => (string)$w['name'],
					'code' => (string)$w['code'],
					'status' => (string)$w['status'],
				);
			}
		} catch (Exception $e) {
			$warehouses = array();
		}

		$viewer = $this->getViewer($request);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedName);
		$viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
		$viewer->assign('SHEET_REPORTS', $catalog);
		$viewer->assign('SHEET_REPORT_SA', $sa);
		$viewer->assign('SHEET_REPORT_WAREHOUSES', $warehouses);
		$viewer->assign('SHEET_REPORTS_MENU_LINK', self::MENU_LINK);

		// Mặc định khoảng ngày = tháng hiện tại (dùng cho báo cáo bán hàng).
		$defaultRange = self::defaultDateRange();
		foreach ($catalog as $k => $item) {
			if (empty($catalog[$k]['date_from'])) {
				$catalog[$k]['date_from'] = $defaultRange['from'];
			}
			if (empty($catalog[$k]['date_to'])) {
				$catalog[$k]['date_to'] = $defaultRange['to'];
			}
			// Chỉ báo cáo tồn kho mới cần chọn kho khi đẩy thử.
			$catalog[$k]['needs_warehouse'] = ($catalog[$k]['code'] === 'warehouse_stock');
		}
		$viewer->assign('SHEET_REPORTS', $catalog);

		$viewer->view('SheetReports.tpl', $qualifiedName);
	}

	/**
	 * Khoảng ngày mặc định = tháng hiện tại.
	 * @return array{from:string,to:string}
	 */
	public static function defaultDateRange() {
		return array(
			'from' => date('Y-m-01'),
			'to' => date('Y-m-t'),
		);
	}

	function getPageTitle(Vtiger_Request $request) {
		return vtranslate('LBL_NK_SHEET_REPORTS', $request->getModule(false));
	}

	function getHeaderScripts(Vtiger_Request $request) {
		$headerScriptInstances = parent::getHeaderScripts($request);
		$jsFileNames = array(
			'~layouts/v7/modules/Settings/Vtiger/resources/SheetReports.js',
		);
		$headerScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		if (method_exists($this, 'appendAssetCacheVer')) {
			self::appendAssetCacheVer($headerScriptInstances, 'src', '20261119_sheetrep1');
		}
		return array_merge($headerScriptInstances, $headerScriptInstances);
	}

	public function getHeaderCss(Vtiger_Request $request) {
		$headerCssInstances = parent::getHeaderCss($request);
		$cssFileNames = array(
			'~layouts/v7/modules/Settings/Vtiger/resources/SheetReports.css',
		);
		$cssInstances = $this->checkAndConvertCssStyles($cssFileNames);
		if (method_exists($this, 'appendAssetCacheVer')) {
			self::appendAssetCacheVer($cssInstances, 'href', '20261119_sheetrep1');
		}
		return array_merge($headerCssInstances, $cssInstances);
	}
}
