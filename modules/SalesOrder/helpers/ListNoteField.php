<?php
/**
 * Ensure SalesOrder has mk_list_note (Ghi chú list) separate from description (Điều khoản hợp đồng).
 */
class SalesOrder_ListNoteField_Helper {

	const FIELD_NAME = 'mk_list_note';
	const FIELD_LABEL = 'Ghi chú';

	public static function ensure() {
		static $done = false;
		if ($done) {
			return self::FIELD_NAME;
		}
		$done = true;

		try {
			$adb = PearDatabase::getInstance();
			$module = Vtiger_Module::getInstance('SalesOrder');
			if (!$module) {
				return self::FIELD_NAME;
			}

			$colRes = $adb->pquery("SHOW COLUMNS FROM vtiger_salesorder LIKE ?", array(self::FIELD_NAME));
			if (!$adb->num_rows($colRes)) {
				$adb->pquery(
					'ALTER TABLE vtiger_salesorder ADD COLUMN ' . self::FIELD_NAME . ' TEXT NULL',
					array()
				);
			}

			$field = Vtiger_Field::getInstance(self::FIELD_NAME, $module);
			if (!$field) {
				$block = Vtiger_Block::getInstance('LBL_SO_INFORMATION', $module);
				if (!$block) {
					$blocks = Vtiger_Block::getAllForModule($module);
					$block = !empty($blocks) ? $blocks[0] : null;
				}
				if ($block) {
					$field = new Vtiger_Field();
					$field->name = self::FIELD_NAME;
					$field->label = self::FIELD_LABEL;
					$field->table = 'vtiger_salesorder';
					$field->column = self::FIELD_NAME;
					$field->columntype = 'TEXT';
					$field->uitype = 19;
					$field->typeofdata = 'V~O';
					$field->displaytype = 1;
					$field->quickcreate = 1;
					$field->summaryfield = 0;
					$block->addField($field);
				}
			}

			// Đồng bộ cache field để ORM (getColumnFields / VTCacheUtils) nhận biết
			// mk_list_note ngay trong request hiện tại — nếu không, save() sẽ bỏ qua field.
			self::refreshFieldCaches($module);
		} catch (Exception $e) {
			// ignore — UI still injects a client-side field when missing
		} catch (Error $e) {
			// ignore
		}

		return self::FIELD_NAME;
	}

	/**
	 * Xoá cache field của module để mk_list_note được nhận diện ngay.
	 */
	protected static function refreshFieldCaches($module) {
		try {
			$tabid = (int) $module->id;
			Vtiger_Cache::delete('ModuleFieldInfo', $module->name);
			Vtiger_Cache::delete('ModuleFieldInfo', $tabid);
			Vtiger_Cache::delete('ModuleFields', $tabid);
			Vtiger_Cache::delete('ModuleFields', $module->name);
			Vtiger_Cache::delete('fieldInfo', $tabid);
			Vtiger_Cache::delete('fieldInfo', $module->name);
			// Reset cache tĩnh của VTCacheUtils để lookupFieldInfo_Module() đọc lại DB.
			if (class_exists('VTCacheUtils')) {
				unset(VTCacheUtils::$lookupModuleFieldInfo[$tabid]);
				unset(VTCacheUtils::$_fieldinfo_cache[$tabid]);
			}
		} catch (Exception $e) {
			// best-effort
		} catch (Error $e) {
			// best-effort
		}
	}

	/**
	 * Đọc ghi chú chuẩn của đơn hàng từ DB (không phụ thuộc ORM cache).
	 * Ưu tiên mk_list_note, fallback sang description của vtiger_crmentity.
	 *
	 * @param int $soId
	 * @return string
	 */
	public static function readNote($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return '';
		}
		try {
			$adb = PearDatabase::getInstance();
			$colRes = $adb->pquery('SHOW COLUMNS FROM vtiger_salesorder LIKE ?', array(self::FIELD_NAME));
			if ($colRes && $adb->num_rows($colRes) > 0) {
				$rs = $adb->pquery(
					'SELECT ' . self::FIELD_NAME . ' FROM vtiger_salesorder WHERE salesorderid = ?',
					array($soId)
				);
				if ($rs && $adb->num_rows($rs) > 0) {
					$note = trim(decode_html((string) $adb->query_result($rs, 0, self::FIELD_NAME)));
					if ($note !== '') {
						return $note;
					}
				}
			}
			$rs2 = $adb->pquery(
				'SELECT description FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
				array($soId)
			);
			if ($rs2 && $adb->num_rows($rs2) > 0) {
				$note = trim(decode_html((string) $adb->query_result($rs2, 0, 'description')));
				if ($note !== '') {
					return $note;
				}
			}
			// Fallback: ghi chú của báo giá gốc (terms_conditions) khi đơn hàng
			// chưa được đồng bộ ghi chú từ báo giá.
			try {
				require_once 'modules/Invoice/helpers/OrderNotes.php';
				$note = Invoice_OrderNotes_Helper::loadQuoteNoteFromSalesOrder($soId);
				if ($note !== '') {
					return $note;
				}
			} catch (Exception $e) {
				// best-effort
			} catch (Error $e) {
				// best-effort
			}
		} catch (Exception $e) {
			// best-effort
		} catch (Error $e) {
			// best-effort
		}
		return '';
	}

	/**
	 * Ghi ghi chú vào cả mk_list_note (list) và description (phiếu in) của đơn hàng.
	 * Dùng SQL trực tiếp để chắc chắn ghi được dù ORM có bỏ field hay không.
	 *
	 * @param int $soId
	 * @param string $note
	 * @return string ghi chú đã ghi
	 */
	public static function writeNote($soId, $note) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return '';
		}
		$note = trim(decode_html((string) $note));
		try {
			$adb = PearDatabase::getInstance();
			$adb->pquery(
				'UPDATE vtiger_crmentity SET description = ?, modifiedtime = ? WHERE crmid = ? AND deleted = 0',
				array($note, date('Y-m-d H:i:s'), $soId)
			);
			$colRes = $adb->pquery('SHOW COLUMNS FROM vtiger_salesorder LIKE ?', array(self::FIELD_NAME));
			if ($colRes && $adb->num_rows($colRes) > 0) {
				$adb->pquery(
					'UPDATE vtiger_salesorder SET ' . self::FIELD_NAME . ' = ? WHERE salesorderid = ?',
					array($note, $soId)
				);
			}
		} catch (Exception $e) {
			// best-effort
		} catch (Error $e) {
			// best-effort
		}
		return $note;
	}
}
