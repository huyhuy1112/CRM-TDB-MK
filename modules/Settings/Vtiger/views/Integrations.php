<?php
/*+***********************************************************************************
 * Settings → Tích hợp hệ thống (admin only via Settings_Vtiger_Index_View).
 *************************************************************************************/

require_once 'modules/Vtiger/helpers/NkApiConnection.php';

class Settings_Vtiger_Integrations_View extends Settings_Vtiger_Index_View {

	/**
	 * After Zalo OAuth, browser Referer is oauth.zaloapp.com.
	 * Default validateReferer would throw "Illegal request" → ACCESS_DENIED page.
	 */
	public function validateRequest(Vtiger_Request $request) {
		$zaloOauth = $request->get('zalo_oauth');
		if ($zaloOauth !== null && $zaloOauth !== '') {
			return true;
		}
		$ref = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
		if ($ref !== '' && (stripos($ref, 'oauth.zaloapp.com') !== false || stripos($ref, 'zaloapp.com') !== false)) {
			return true;
		}
		return parent::validateRequest($request);
	}

	public function process(Vtiger_Request $request) {
		NkApiConnection::ensureInstalled();
		$qualifiedName = $request->getModule(false);
		$viewer = $this->getViewer($request);
		$connections = NkApiConnection::catalogForAdmin();
		// Danh mục tag CRM (mk_tag_catalog) — nguồn chọn tag khi quét mã Zalo OA.
		$qrScanTags = array();
		$qrScanPicked = array();
		try {
			require_once 'modules/Vtiger/helpers/NkApi/ZaloOaQrScanTagHelper.php';
			$qrScanTags = NkApi_ZaloOaQrScanTagHelper::catalogTags();
		} catch (Exception $e) {
			$qrScanTags = array();
		}
		// Tag đang được cấu hình (để tick sẵn trong multi-select).
		$slotTagLists = array();
		foreach ($connections as $conn) {
			if (!isset($conn['code']) || $conn['code'] !== 'zalo_oa') {
				continue;
			}
			$extra = isset($conn['extra']) && is_array($conn['extra']) ? $conn['extra'] : array();
			$qr = isset($extra['qr_scan']) && is_array($extra['qr_scan']) ? $extra['qr_scan'] : array();
			if (isset($qr['tag_list']) && is_array($qr['tag_list'])) {
				$qrScanPicked = $qr['tag_list'];
			}
			// Tách tag của từng slot QR thành danh sách để render chip (Smarty không có explode).
			$slots = isset($extra['class_qr_links']) && is_array($extra['class_qr_links']) ? $extra['class_qr_links'] : array();
			foreach ($slots as $slotKey => $slotRow) {
				if (!is_array($slotRow) || empty($slotRow['tags'])) {
					continue;
				}
				$list = array();
				foreach (preg_split('/[\r\n,;]+/', (string) $slotRow['tags']) as $t) {
					$t = trim($t);
					if ($t !== '' && !in_array($t, $list, true)) {
						$list[] = $t;
					}
				}
				if (!empty($list)) {
					$slotTagLists[$slotKey] = $list;
				}
			}
		}
		$viewer->assign('CONNECTIONS', $connections);
		$viewer->assign('QR_SCAN_TAGS', $qrScanTags);
		$viewer->assign('QR_SCAN_PICKED', $qrScanPicked);
		$viewer->assign('SLOT_TAG_LISTS', $slotTagLists);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedName);
		$viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
		$viewer->view('Integrations.tpl', $qualifiedName);
	}

	function getPageTitle(Vtiger_Request $request) {
		$qualifiedModuleName = $request->getModule(false);
		return vtranslate('LBL_NK_SYSTEM_INTEGRATIONS', $qualifiedModuleName);
	}

	function getHeaderScripts(Vtiger_Request $request) {
		$headerScriptInstances = parent::getHeaderScripts($request);
		$jsFileNames = array(
			'~layouts/v7/modules/Settings/Vtiger/resources/Integrations.js',
		);
		$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		self::appendAssetCacheVer($jsScriptInstances, 'src', '20261108_slottag1');
		return array_merge($headerScriptInstances, $jsScriptInstances);
	}

	public function getHeaderCss(Vtiger_Request $request) {
		$headerCssInstances = parent::getHeaderCss($request);
		$cssFileNames = array(
			'~layouts/v7/modules/Settings/Vtiger/resources/Integrations.css',
		);
		$cssInstances = $this->checkAndConvertCssStyles($cssFileNames);
		self::appendAssetCacheVer($cssInstances, 'href', '20261108_slottag1');
		return array_merge($headerCssInstances, $cssInstances);
	}
}
