<?php
/**
 * Catalog động cho picklist Sales (Leads/Opp/Contact/Túi Bao).
 * field_key ví dụ: business_model, franchise_status, customer_type, data_source, contact_status
 */
class Vtiger_SalesFieldCatalog_Helper {

	const TABLE = 'mk_sales_field_catalog';

	public static function ensureSchema($adb = null) {
		static $done = false;
		if ($done) {
			return;
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$exists = $adb->pquery('SHOW TABLES LIKE ?', array(self::TABLE));
		if (!$exists || $adb->num_rows($exists) === 0) {
			$adb->pquery(
				'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
					`field_key` VARCHAR(64) NOT NULL,
					`code` VARCHAR(64) NOT NULL,
					`label` VARCHAR(191) NOT NULL,
					`sort_order` INT NOT NULL DEFAULT 0,
					`is_active` TINYINT(1) NOT NULL DEFAULT 1,
					`created_at` DATETIME NULL,
					`updated_at` DATETIME NULL,
					PRIMARY KEY (`field_key`, `code`),
					KEY `idx_mk_sfc_active` (`field_key`, `is_active`, `sort_order`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				array()
			);
		}
		self::seedDefaults($adb);
		$done = true;
	}

	protected static function defaultSeeds() {
		$biz = array(
			'TS Topping', 'Xe đẩy', 'Cà phê máy lạnh', 'Cà phê sân vườn',
			'TS Pha máy', 'Cà phê không gian mở',
		);
		$out = array('business_model' => $biz);
		try {
			require_once 'modules/ServiceContracts/models/ModernService.php';
			$fp = ServiceContracts_ModernService::franchisePicklists();
			foreach (array('franchise_status', 'data_source', 'contact_status') as $k) {
				if (!empty($fp[$k]) && is_array($fp[$k])) {
					$out[$k] = $fp[$k];
				}
			}
		} catch (Exception $e) {
			// ignore
		}
		$out['customer_type'] = array('Cá nhân', 'Công ty');
		$out['franchise_finance'] = array(
			'Dưới 470 triệu',
			'470 triệu - 520 triệu',
			'520 triệu đến 700 triệu',
			'Trên 700 triệu',
			'Trên 1 tỷ',
		);
		$out['franchise_area'] = array();
		return $out;
	}

	protected static function seedDefaults($adb) {
		foreach (self::defaultSeeds() as $fieldKey => $labels) {
			$cnt = $adb->pquery(
				'SELECT COUNT(*) AS c FROM `' . self::TABLE . '` WHERE field_key = ?',
				array($fieldKey)
			);
			$n = ($cnt && $adb->num_rows($cnt) > 0) ? (int) $adb->query_result($cnt, 0, 'c') : 0;
			if ($n > 0) {
				continue;
			}
			$now = date('Y-m-d H:i:s');
			$i = 0;
			foreach ($labels as $label) {
				$code = self::codeFromLabel($label);
				$adb->pquery(
					'INSERT INTO `' . self::TABLE . '` (field_key, code, label, sort_order, is_active, created_at, updated_at)
					 VALUES (?,?,?,?,1,?,?)
					 ON DUPLICATE KEY UPDATE label = VALUES(label)',
					array($fieldKey, $code, $label, $i++, $now, $now)
				);
			}
		}
	}

	public static function codeFromLabel($label) {
		$label = trim((string) $label);
		if ($label === '') {
			return '';
		}
		$code = strtolower($label);
		$code = preg_replace('/\s+/u', '_', $code);
		$code = preg_replace('/[^\p{L}\p{N}_-]+/u', '', $code);
		if ($code === '') {
			$code = 'v_' . substr(md5($label), 0, 10);
		}
		if (strlen($code) > 60) {
			$code = substr($code, 0, 60);
		}
		return $code;
	}

	public static function listLabels($fieldKey, $adb = null) {
		$fieldKey = trim((string) $fieldKey);
		if ($fieldKey === '') {
			return array();
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		try {
			self::ensureSchema($adb);
			// business_model: keep in sync with dedicated helper when available
			if ($fieldKey === 'business_model') {
				require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
				return Vtiger_BusinessModel_Helper::listLabels($adb);
			}
			$res = $adb->pquery(
				'SELECT label FROM `' . self::TABLE . '`
				 WHERE field_key = ? AND is_active = 1
				 ORDER BY sort_order ASC, label ASC',
				array($fieldKey)
			);
			$out = array();
			if ($res) {
				while ($row = $adb->fetchByAssoc($res)) {
					$label = trim((string) (isset($row['label']) ? $row['label'] : ''));
					if ($label !== '') {
						$out[] = $label;
					}
				}
			}
			if (!empty($out)) {
				return $out;
			}
		} catch (Exception $e) {
			// fall through
		}
		$seeds = self::defaultSeeds();
		return isset($seeds[$fieldKey]) ? $seeds[$fieldKey] : array();
	}

	public static function add($fieldKey, $label, $adb = null) {
		$fieldKey = trim((string) $fieldKey);
		$label = trim((string) $label);
		if ($fieldKey === '' || $label === '') {
			throw new Exception('Thiếu field hoặc nhãn');
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		if ($fieldKey === 'business_model') {
			require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
			return Vtiger_BusinessModel_Helper::add($label, $adb);
		}
		self::ensureSchema($adb);
		$code = self::codeFromLabel($label);
		$now = date('Y-m-d H:i:s');
		$max = $adb->pquery(
			'SELECT COALESCE(MAX(sort_order),0) AS m FROM `' . self::TABLE . '` WHERE field_key = ?',
			array($fieldKey)
		);
		$sort = ($max && $adb->num_rows($max) > 0) ? ((int) $adb->query_result($max, 0, 'm') + 1) : 0;
		$adb->pquery(
			'INSERT INTO `' . self::TABLE . '` (field_key, code, label, sort_order, is_active, created_at, updated_at)
			 VALUES (?,?,?,?,1,?,?)
			 ON DUPLICATE KEY UPDATE label = VALUES(label), is_active = 1, updated_at = VALUES(updated_at)',
			array($fieldKey, $code, $label, $sort, $now, $now)
		);
		return self::listLabels($fieldKey, $adb);
	}

	public static function delete($fieldKey, $codeOrLabel, $adb = null) {
		$fieldKey = trim((string) $fieldKey);
		$key = trim((string) $codeOrLabel);
		if ($fieldKey === '' || $key === '') {
			return self::listLabels($fieldKey, $adb);
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		if ($fieldKey === 'business_model') {
			require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
			return Vtiger_BusinessModel_Helper::delete($key, $adb);
		}
		self::ensureSchema($adb);
		$code = self::codeFromLabel($key);
		$adb->pquery(
			'UPDATE `' . self::TABLE . '` SET is_active = 0, updated_at = ?
			 WHERE field_key = ? AND (code = ? OR label = ?)',
			array(date('Y-m-d H:i:s'), $fieldKey, $code, $key)
		);
		return self::listLabels($fieldKey, $adb);
	}

	/** All catalogs useful for Sales UIs. */
	public static function dumpAll($adb = null) {
		$keys = array(
			'business_model',
			'franchise_status',
			'customer_type',
			'data_source',
			'contact_status',
			'franchise_finance',
			'franchise_area',
		);
		$out = array();
		foreach ($keys as $k) {
			$out[$k] = self::listLabels($k, $adb);
		}
		return $out;
	}
}
