<?php
/*+***********************************************************************************
 * Đăng ký mục "Tài liệu API" trong Cài đặt (Cài đặt khác).
 *
 * Mục này nằm ngay dưới "Tích hợp hệ thống" / "Integration Hub" để đối tác
 * tích hợp tìm thấy ngay trong khu vực tích hợp.
 *************************************************************************************/

class Settings_Vtiger_ApiDocsMenu_Model {

	const MENU_NAME = 'LBL_NK_API_DOCS';
	const MENU_DESC = 'LBL_NK_API_DOCS_MENU_DESC';
	const MENU_LINK = 'index.php?module=Vtiger&parent=Settings&view=ApiDocs';

	/**
	 * Đảm bảo mục tồn tại trong vtiger_settings_field.
	 */
	public static function ensureInstalled() {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;

		try {
			$adb = PearDatabase::getInstance();

			$exists = $adb->pquery(
				'SELECT fieldid FROM vtiger_settings_field WHERE name = ? LIMIT 1',
				array(self::MENU_NAME)
			);
			if ($exists && $adb->num_rows($exists) > 0) {
				return;
			}

			$blockid = self::resolveBlockId($adb);
			if ($blockid <= 0) {
				return;
			}

			$sequence = self::resolveSequence($adb, $blockid);

			$fieldid = $adb->getUniqueID('vtiger_settings_field');
			$adb->pquery(
				'INSERT INTO vtiger_settings_field (fieldid, blockid, name, iconpath, description, linkto, sequence, active)
				 VALUES (?,?,?,?,?,?,?,?)',
				array(
					$fieldid,
					$blockid,
					self::MENU_NAME,
					'',
					self::MENU_DESC,
					self::MENU_LINK,
					$sequence,
					0,
				)
			);
		} catch (Exception $e) {
			// Không chặn trang Cài đặt nếu lỗi DB.
		}
	}

	/**
	 * Block chứa "Tích hợp hệ thống" (Cài đặt khác) — ưu tiên block của mục cha.
	 */
	protected static function resolveBlockId(PearDatabase $adb) {
		$res = $adb->pquery(
			'SELECT fieldid, blockid FROM vtiger_settings_field WHERE name IN (?,?) ORDER BY sequence ASC LIMIT 1',
			array('LBL_NK_SYSTEM_INTEGRATIONS', 'LBL_NK_INTEGRATION_HUB')
		);
		if ($res && $adb->num_rows($res) > 0) {
			return (int) $adb->query_result($res, 0, 'blockid');
		}

		foreach (array('LBL_OTHER_SETTINGS', 'LBL_INTEGRATION', 'LBL_CONFIGURATION') as $label) {
			if (function_exists('getSettingsBlockId')) {
				$blockid = (int) getSettingsBlockId($label);
			} else {
				$blockid = 0;
			}
			if ($blockid > 0) {
				return $blockid;
			}
		}

		$blockRes = $adb->pquery('SELECT blockid FROM vtiger_settings_blocks ORDER BY sequence ASC LIMIT 1', array());
		if ($blockRes && $adb->num_rows($blockRes) > 0) {
			return (int) $adb->query_result($blockRes, 0, 'blockid');
		}
		return 0;
	}

	/**
	 * Đặt sequence ngay sau "Tích hợp hệ thống"/"Integration Hub" và đẩy các mục sau xuống 1.
	 */
	protected static function resolveSequence(PearDatabase $adb, $blockid) {
		$res = $adb->pquery(
			'SELECT sequence FROM vtiger_settings_field WHERE blockid = ? AND name IN (?,?) ORDER BY sequence DESC LIMIT 1',
			array($blockid, 'LBL_NK_SYSTEM_INTEGRATIONS', 'LBL_NK_INTEGRATION_HUB')
		);
		if ($res && $adb->num_rows($res) > 0) {
			$after = (int) $adb->query_result($res, 0, 'sequence');
			$adb->pquery(
				'UPDATE vtiger_settings_field SET sequence = sequence + 1 WHERE blockid = ? AND sequence > ?',
				array($blockid, $after)
			);
			return $after + 1;
		}

		$seqRes = $adb->pquery('SELECT MAX(sequence) AS max_seq FROM vtiger_settings_field WHERE blockid = ?', array($blockid));
		if ($seqRes && $adb->num_rows($seqRes) > 0) {
			return (int) $adb->query_result($seqRes, 0, 'max_seq') + 1;
		}
		return 1;
	}
}
