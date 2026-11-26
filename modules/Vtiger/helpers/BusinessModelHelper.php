<?php
/**
 * Mô hình kinh doanh — catalog động (bảng mk_business_model_catalog).
 * Seed mặc định giữ tương thích dữ liệu cũ; user thêm/xoá qua ModernApi.
 */
class Vtiger_BusinessModel_Helper {

	const TABLE = 'mk_business_model_catalog';

	/** Fallback seed khi DB chưa có catalog. */
	public static function labels() {
		return array(
			'TS Topping',
			'Xe đẩy',
			'Cà phê máy lạnh',
			'Cà phê sân vườn',
			'TS Pha máy',
			'Cà phê không gian mở',
		);
	}

	public static function ensureCatalogSchema($adb = null) {
		static $done = false;
		if ($done) {
			return;
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$exists = $adb->pquery("SHOW TABLES LIKE ?", array(self::TABLE));
		if (!$exists || $adb->num_rows($exists) === 0) {
			$adb->pquery(
				"CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
					`code` VARCHAR(64) NOT NULL,
					`label` VARCHAR(191) NOT NULL,
					`sort_order` INT NOT NULL DEFAULT 0,
					`is_active` TINYINT(1) NOT NULL DEFAULT 1,
					`created_at` DATETIME NULL,
					`updated_at` DATETIME NULL,
					PRIMARY KEY (`code`),
					KEY `idx_mk_bm_active_sort` (`is_active`, `sort_order`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
				array()
			);
		}
		self::seedDefaults($adb);
		$done = true;
	}

	protected static function seedDefaults($adb) {
		$cnt = $adb->pquery('SELECT COUNT(*) AS c FROM `' . self::TABLE . '`', array());
		$n = ($cnt && $adb->num_rows($cnt) > 0) ? (int) $adb->query_result($cnt, 0, 'c') : 0;
		if ($n > 0) {
			return;
		}
		$now = date('Y-m-d H:i:s');
		$i = 0;
		foreach (self::labels() as $label) {
			$code = self::codeFromLabel($label);
			$adb->pquery(
				'INSERT INTO `' . self::TABLE . '` (code, label, sort_order, is_active, created_at, updated_at)
				 VALUES (?,?,?,1,?,?)
				 ON DUPLICATE KEY UPDATE label = VALUES(label)',
				array($code, $label, $i++, $now, $now)
			);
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
			$code = 'bm_' . substr(md5($label), 0, 10);
		}
		if (strlen($code) > 60) {
			$code = substr($code, 0, 60);
		}
		return $code;
	}

	/**
	 * @return array list of label strings (active only)
	 */
	public static function listLabels($adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		try {
			self::ensureCatalogSchema($adb);
			$res = $adb->pquery(
				'SELECT label FROM `' . self::TABLE . '` WHERE is_active = 1 ORDER BY sort_order ASC, label ASC',
				array()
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
		return self::labels();
	}

	/**
	 * @return array list of {code,label}
	 */
	public static function listItems($adb = null) {
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$labels = self::listLabels($adb);
		$items = array();
		foreach ($labels as $label) {
			$items[] = array(
				'code' => self::codeFromLabel($label),
				'label' => $label,
			);
		}
		return $items;
	}

	public static function add($label, $adb = null) {
		$label = trim((string) $label);
		if ($label === '') {
			throw new Exception('Nhãn mô hình kinh doanh trống');
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		self::ensureCatalogSchema($adb);
		$code = self::codeFromLabel($label);
		$now = date('Y-m-d H:i:s');
		$max = $adb->pquery('SELECT COALESCE(MAX(sort_order),0) AS m FROM `' . self::TABLE . '`', array());
		$sort = ($max && $adb->num_rows($max) > 0) ? ((int) $adb->query_result($max, 0, 'm') + 1) : 0;
		$adb->pquery(
			'INSERT INTO `' . self::TABLE . '` (code, label, sort_order, is_active, created_at, updated_at)
			 VALUES (?,?,?,1,?,?)
			 ON DUPLICATE KEY UPDATE label = VALUES(label), is_active = 1, updated_at = VALUES(updated_at)',
			array($code, $label, $sort, $now, $now)
		);
		return self::listLabels($adb);
	}

	public static function delete($codeOrLabel, $adb = null) {
		$key = trim((string) $codeOrLabel);
		if ($key === '') {
			return self::listLabels($adb);
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		self::ensureCatalogSchema($adb);
		$code = self::codeFromLabel($key);
		$adb->pquery(
			'UPDATE `' . self::TABLE . '` SET is_active = 0, updated_at = ? WHERE code = ? OR label = ?',
			array(date('Y-m-d H:i:s'), $code, $key)
		);
		return self::listLabels($adb);
	}

	/**
	 * Normalize for display/save: match catalog label (case-insensitive);
	 * keep unknown non-empty values as-is (legacy rows). Empty clears.
	 */
	public static function normalize($value) {
		$value = trim((string) $value);
		if ($value === '') {
			return '';
		}
		foreach (self::listLabels() as $label) {
			if (strcasecmp($label, $value) === 0) {
				return $label;
			}
		}
		return $value;
	}

	/** Ensure value is in catalog when saving from UI (add if missing). */
	public static function ensureInCatalog($value) {
		$value = self::normalize($value);
		if ($value === '') {
			return '';
		}
		foreach (self::listLabels() as $label) {
			if (strcasecmp($label, $value) === 0) {
				return $label;
			}
		}
		try {
			self::add($value);
		} catch (Exception $e) {
			// ignore
		}
		return $value;
	}
}
