<?php
/*+***********************************************************************************
 * Accounts (chủ quán) Last Touch — Call (max 3) + gắn tag chăm sóc theo CareTagMap.
 *************************************************************************************/

require_once 'modules/Vtiger/helpers/MkLastTouchCallHelper.php';
require_once 'modules/Accounts/models/ModernService.php';

class Accounts_LastTouchCallService {

	const MODULE = 'Accounts';

	protected static function cfg() {
		return array(
			'module' => self::MODULE,
			'table' => 'bace_account_last_touch_call',
			'record_col' => 'accountid',
			'notif_prefix' => 'acc_lt_call_',
			'label_short' => 'Chủ quán',
			'flow_hint' => Vtiger_MkLastTouchCallHelper::defaultFlowHint('Nghe máy → dừng chuỗi gọi.'),
			'answered_hint' => 'Đã nghe máy — kết thúc chuỗi Last Touch Call.',
			'on_bump' => array('Accounts_LastTouchCallService', 'bumpLastTouch'),
			'display_name' => array('Accounts_LastTouchCallService', 'recordDisplayName'),
		);
	}

	public static function ensureSchema($adb = null) {
		Vtiger_MkLastTouchCallHelper::ensureSchema(self::cfg());
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		if (method_exists('Accounts_ModernService', 'installSchema')) {
			Accounts_ModernService::installSchema($adb);
		}
	}

	public static function bumpLastTouch($recordId, $now) {
		$recordId = (int) $recordId;
		if ($recordId <= 0) {
			return;
		}
		$now = $now ? (string) $now : date('Y-m-d H:i:s');
		try {
			Accounts_ModernService::ensureProfileRow($recordId);
			$adb = PearDatabase::getInstance();
			$adb->pquery(
				'UPDATE bace_acc_profile SET last_touch = ?, modified_at = ? WHERE accountid = ?',
				array($now, $now, $recordId)
			);
		} catch (Exception $e) {
			// best-effort
		}
	}

	public static function recordDisplayName($recordId) {
		try {
			$acc = Accounts_ModernService::getAccount((int) $recordId, null);
			if ($acc && !empty($acc['name'])) {
				return (string) $acc['name'];
			}
		} catch (Exception $e) {
			// ignore
		}
		return 'Account #' . (int) $recordId;
	}

	public static function getCalls($recordId) {
		self::ensureSchema();
		return Vtiger_MkLastTouchCallHelper::getCalls(self::cfg(), $recordId);
	}

	public static function getSummary($recordId) {
		self::ensureSchema();
		return Vtiger_MkLastTouchCallHelper::getSummary(self::cfg(), $recordId);
	}

	public static function getSummariesForIds(array $ids) {
		self::ensureSchema();
		return Vtiger_MkLastTouchCallHelper::getSummariesForIds(self::cfg(), $ids);
	}

	public static function logCall($recordId, $result, $note = '', $userId = null) {
		self::ensureSchema();
		$out = Vtiger_MkLastTouchCallHelper::logCall(self::cfg(), $recordId, $result, $note, $userId);
		try {
			require_once 'modules/Vtiger/models/CareTagMap.php';
			$actionKey = Vtiger_CareTagMap::actionKeyFromCallResult(self::MODULE, $result, false);
			$careTagMeta = Vtiger_CareTagMap::attachCareTag(self::MODULE, (int) $recordId, $actionKey, $userId);
			if (!empty($careTagMeta)) {
				$out['care_tag'] = isset($careTagMeta['tag']) ? $careTagMeta['tag'] : '';
				$out['tags'] = isset($careTagMeta['tags']) ? $careTagMeta['tags'] : array();
			}
		} catch (Exception $e) {
			// best-effort
		} catch (Throwable $e) {
			// best-effort
		}
		try {
			$out['account'] = Accounts_ModernService::getAccount((int) $recordId, $userId);
		} catch (Exception $e) {
			$out['account'] = null;
		}
		return $out;
	}
}
