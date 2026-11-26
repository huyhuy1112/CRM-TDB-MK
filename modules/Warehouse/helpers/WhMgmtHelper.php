<?php
/**
 * Shared helpers for Warehouse Management UI (localStorage prototype, no DB).
 */
class Warehouse_WhMgmt_Helper {

	/** Request-level cache — WhList/WhDetail call this in both preProcess + process. */
	protected static $cachedStateJson = null;
	protected static $cachedCatalogJson = null;
	protected static $accessFlagsAssigned = false;

	public static function isInventoryApp(Vtiger_Request $request) {
		$appName = $request->get('app');
		return ($appName === 'INVENTORY' || $appName === '');
	}

	public static function assignInventoryContext(Vtiger_Index_View $view, Vtiger_Request $request, $viewName, $menuKey) {
		$viewer = $view->getViewer($request);
		$moduleName = $request->getModule();
		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('MODULE_NAME', $moduleName);
		$viewer->assign('MODULE_MODEL', Vtiger_Module_Model::getInstance($moduleName));
		$appName = $request->get('app');
		$viewer->assign('SELECTED_MENU_CATEGORY', !empty($appName) ? $appName : 'INVENTORY');
		$viewer->assign('VIEW', $viewName);
		$viewer->assign('MENU_SELECTED_MODULENAME', $menuKey);

		require_once 'modules/Warehouse/models/WhMgmtService.php';
		try {
			if (self::$cachedStateJson === null || self::$cachedCatalogJson === null) {
				Warehouse_WhMgmtService::ensureInstalled();
				$state = Warehouse_WhMgmtService::getFullState();
				$catalog = Warehouse_WhMgmtService::listProductCatalog();
				self::$cachedStateJson = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
				self::$cachedCatalogJson = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
			}
			$viewer->assign('MK_WH_DB_STATE_JSON', self::$cachedStateJson);
			$viewer->assign('MK_WH_PRODUCT_CATALOG_JSON', self::$cachedCatalogJson);
		} catch (Exception $e) {
			$viewer->assign('MK_WH_DB_STATE_JSON', '');
			$viewer->assign('MK_WH_PRODUCT_CATALOG_JSON', '[]');
		}

		if (!self::$accessFlagsAssigned) {
			self::assignUserAccessFlags($viewer);
			self::$accessFlagsAssigned = true;
		} else {
			// Viewer is new each call in some paths — re-assign flags without re-querying when possible.
			self::assignUserAccessFlags($viewer);
		}
	}

	/**
	 * Real CRM permissions for WhDetail UI (replaces prototype role picker).
	 */
	public static function assignUserAccessFlags($viewer) {
		$canWrite = false;
		try {
			$canWrite = Users_Privileges_Model::isPermitted('GoodsReceipt', 'CreateView')
				|| Users_Privileges_Model::isPermitted('GoodsIssue', 'CreateView')
				|| Users_Privileges_Model::isPermitted('Warehouse', 'CreateView')
				|| Users_Privileges_Model::isPermitted('Warehouse', 'EditView');
		} catch (Exception $e) {
			$canWrite = false;
		}
		$userName = '';
		try {
			$user = Users_Record_Model::getCurrentUserModel();
			if ($user) {
				$userName = trim((string) $user->getName());
				if ($userName === '') {
					$userName = trim((string) $user->get('user_name'));
				}
			}
		} catch (Exception $e) {
			$userName = '';
		}
		$canAdmin = false;
		try {
			$canAdmin = Warehouse_WhMgmtService::isStockFillAdmin();
		} catch (Exception $e) {
			$canAdmin = false;
		}
		$canPrint = $canWrite || self::userCanPrintWarehouseDocs();
		$viewer->assign('MK_WH_CAN_WRITE', $canWrite ? 1 : 0);
		// No separate QC profile yet — warehouse write roles also handle QC.
		$viewer->assign('MK_WH_CAN_QC', $canWrite ? 1 : 0);
		$viewer->assign('MK_WH_CAN_PRINT', $canPrint ? 1 : 0);
		$viewer->assign('MK_WH_CAN_ADMIN', $canAdmin ? 1 : 0);
		$viewer->assign('MK_WH_USER_NAME', $userName);
	}

	public static function userCanPrintWarehouseDocs() {
		try {
			return Users_Privileges_Model::isPermitted('Warehouse', 'index')
				|| Users_Privileges_Model::isPermitted('Warehouse', 'DetailView')
				|| Users_Privileges_Model::isPermitted('GoodsIssue', 'index')
				|| Users_Privileges_Model::isPermitted('GoodsIssue', 'DetailView')
				|| Users_Privileges_Model::isPermitted('GoodsIssue', 'CreateView')
				|| Users_Privileges_Model::isPermitted('GoodsReceipt', 'index')
				|| Users_Privileges_Model::isPermitted('GoodsReceipt', 'DetailView')
				|| Users_Privileges_Model::isPermitted('GoodsReceipt', 'CreateView');
		} catch (Exception $e) {
			return false;
		}
	}

	public static function preProcessTplName(Vtiger_Request $request) {
		if (self::isInventoryApp($request)) {
			return 'WhMgmtViewPreProcess.tpl';
		}
		return 'IndexViewPreProcess.tpl';
	}

	public static function postProcessInventory(Vtiger_Index_View $view, Vtiger_Request $request) {
		$viewer = $view->getViewer($request);
		$viewer->view('WhMgmtViewPostProcess.tpl', $request->getModule());
		Vtiger_Basic_View::postProcess($request);
		$viewer->view('WhMgmtViewScripts.tpl', $request->getModule());
	}
}
