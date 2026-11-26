<?php
/**
 * Ensure Quotes has mk_customer_phone / mk_customer_email for POS picker + list.
 */
class Quotes_CustomerContactFields_Helper {

	public static function ensure() {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;

		try {
			$adb = PearDatabase::getInstance();
			$module = Vtiger_Module::getInstance('Quotes');
			if (!$module) {
				return;
			}
			$specs = array(
				'mk_customer_phone' => array(
					'label' => 'SĐT',
					'uitype' => 11,
					'columntype' => 'VARCHAR(50)',
					'typeofdata' => 'V~O',
				),
				'mk_customer_email' => array(
					'label' => 'Email',
					'uitype' => 13,
					'columntype' => 'VARCHAR(100)',
					'typeofdata' => 'E~O',
				),
			);
			foreach ($specs as $name => $spec) {
				$colRes = $adb->pquery('SHOW COLUMNS FROM vtiger_quotes LIKE ?', array($name));
				if (!$colRes || $adb->num_rows($colRes) === 0) {
					$adb->pquery(
						'ALTER TABLE vtiger_quotes ADD COLUMN `' . $name . '` ' . $spec['columntype'] . ' DEFAULT NULL',
						array()
					);
				}
				$field = Vtiger_Field::getInstance($name, $module);
				if ($field) {
					$adb->pquery(
						'UPDATE vtiger_field SET fieldlabel = ? WHERE tabid = ? AND fieldname = ?',
						array($spec['label'], $module->id, $name)
					);
					continue;
				}
				$block = Vtiger_Block::getInstance('LBL_QUOTE_INFORMATION', $module);
				if (!$block) {
					$blocks = Vtiger_Block::getAllForModule($module);
					$block = !empty($blocks) ? $blocks[0] : null;
				}
				if (!$block) {
					continue;
				}
				$field = new Vtiger_Field();
				$field->name = $name;
				$field->label = $spec['label'];
				$field->table = 'vtiger_quotes';
				$field->column = $name;
				$field->columntype = $spec['columntype'];
				$field->uitype = $spec['uitype'];
				$field->typeofdata = $spec['typeofdata'];
				$field->displaytype = 1;
				$field->quickcreate = 1;
				$field->summaryfield = 0;
				$block->addField($field);
			}
		} catch (Exception $e) {
			/* picker still works next request if ALTER succeeded */
		}
	}
}
