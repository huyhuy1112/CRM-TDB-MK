<?php
/*+***********************************************************************************
 * Settings → Quản lý thông báo (mỗi user tự bật/tắt loại thông báo của mình).
 *************************************************************************************/

require_once 'modules/Vtiger/models/NotificationService.php';

class Settings_Vtiger_NotificationPrefs_View extends Settings_Vtiger_Index_View {

	/**
	 * Any logged-in user may manage their own notification channels.
	 */
	function checkPermission(Vtiger_Request $request) {
		$currentUserModel = Users_Record_Model::getCurrentUserModel();
		if (!$currentUserModel || !$currentUserModel->getId()) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
		}
		return true;
	}

	public function preProcessSettings(Vtiger_Request $request, $display = true) {
		try {
			Vtiger_NotificationService::ensureInstalled();
		} catch (Exception $e) {
			// ignore
		}
		parent::preProcessSettings($request, $display);
	}

	public function process(Vtiger_Request $request) {
		Vtiger_NotificationService::ensureInstalled();
		require_once 'modules/Vtiger/models/R1ReminderSettings.php';
		Vtiger_R1ReminderSettings::ensureSchema();
		$qualifiedName = $request->getModule(false);
		$user = Users_Record_Model::getCurrentUserModel();
		$userId = (int) $user->getId();
		$catalog = Vtiger_NotificationService::channelCatalog();
		$prefs = Vtiger_NotificationService::getChannelPrefs($userId);
		$sound = Vtiger_NotificationService::getSoundPref($userId);
		$isAdmin = Vtiger_R1ReminderSettings::isAdminUser($user);
		$r1Settings = Vtiger_R1ReminderSettings::get('r1');
		$stageSettings = Vtiger_R1ReminderSettings::getAll();
		$stageMeta = Vtiger_R1ReminderSettings::stageMeta();

		$groups = array();
		foreach ($catalog as $key => $meta) {
			$g = isset($meta['group']) ? $meta['group'] : 'Khác';
			if (!isset($groups[$g])) {
				$groups[$g] = array();
			}
			$groups[$g][] = array(
				'key' => $key,
				'label' => $meta['label'],
				'enabled' => !empty($prefs[$key]),
			);
		}

		$viewer = $this->getViewer($request);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedName);
		$viewer->assign('CURRENT_USER_MODEL', $user);
		$viewer->assign('NK_NOTIF_GROUPS', $groups);
		$viewer->assign('NK_NOTIF_SOUND', $sound);
		$viewer->assign('NK_R1_IS_ADMIN', $isAdmin ? 1 : 0);
		$viewer->assign('NK_R1_SETTINGS', $r1Settings);
		$viewer->assign('NK_RX_SETTINGS', $stageSettings);
		$viewer->assign('NK_RX_META', $stageMeta);
		$viewer->assign('NK_RX_STAGES', Vtiger_R1ReminderSettings::stageKeys());
		$viewer->assign('NK_R1_DAY_LABELS', array(
			'1' => 'T2',
			'2' => 'T3',
			'3' => 'T4',
			'4' => 'T5',
			'5' => 'T6',
			'6' => 'T7',
			'7' => 'CN',
		));
		$viewer->view('NotificationPrefs.tpl', $qualifiedName);
	}

	function getPageTitle(Vtiger_Request $request) {
		return vtranslate('LBL_NK_NOTIFICATION_PREFS', $request->getModule(false));
	}

	function getHeaderScripts(Vtiger_Request $request) {
		$headerScriptInstances = parent::getHeaderScripts($request);
		$jsFileNames = array(
			'~layouts/v7/modules/Settings/Vtiger/resources/NotificationPrefs.js',
		);
		$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		if (method_exists($this, 'appendAssetCacheVer')) {
			self::appendAssetCacheVer($jsScriptInstances, 'src', '20261112_caretag1');
		}
		return array_merge($headerScriptInstances, $jsScriptInstances);
	}

	public function getHeaderCss(Vtiger_Request $request) {
		$headerCssInstances = parent::getHeaderCss($request);
		$cssFileNames = array(
			'~layouts/v7/modules/Settings/Vtiger/resources/NotificationPrefs.css',
		);
		$cssInstances = $this->checkAndConvertCssStyles($cssFileNames);
		if (method_exists($this, 'appendAssetCacheVer')) {
			self::appendAssetCacheVer($cssInstances, 'href', '20261112_caretag1');
		}
		return array_merge($headerCssInstances, $cssInstances);
	}
}
