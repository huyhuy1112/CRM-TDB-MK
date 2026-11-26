<?php
/**
 * Goods list export as .xlsx with full catalog fields + warehouse on-hand.
 */
class ProductsServices_ExportData_Action extends Vtiger_ExportData_Action {

	public function ExportData(Vtiger_Request $request) {
		try {
			$this->exportGoodsCatalog($request);
		} catch (Exception $e) {
			$this->outputCsv(array('Ma hang', 'Ten hang'), array());
		} catch (Error $e) {
			$this->outputCsv(array('Ma hang', 'Ten hang'), array());
		}
	}

	protected function exportGoodsCatalog(Vtiger_Request $request) {
		$db = PearDatabase::getInstance();
		if (method_exists($db, 'setDieOnError')) {
			$db->setDieOnError(false);
		}

		$fieldInstances = array();
		$moduleModel = Vtiger_Module_Model::getInstance('ProductsServices');
		if ($moduleModel && method_exists($moduleModel, 'getFields')) {
			$fields = $moduleModel->getFields();
			if (is_array($fields)) {
				$fieldInstances = $fields;
			}
		}

		$ids = array();
		$mode = $request->getMode();
		if ($mode === 'ExportSelectedRecords') {
			$rawIds = $this->getRecordsListFromRequest($request);
			if (is_array($rawIds)) {
				foreach ($rawIds as $id) {
					$id = (int) $id;
					if ($id > 0) {
						$ids[] = $id;
					}
				}
			}
		}

		$stockExpr = '0';
		if ($this->tableExists($db, 'vtiger_warehouse_stock') && $this->columnExists($db, 'vtiger_warehouse_stock', 'quantity')) {
			$qtySql = 'IFNULL(quantity,0)';
			if ($this->columnExists($db, 'vtiger_warehouse_stock', 'shrinkage_qty')) {
				$qtySql = 'GREATEST(IFNULL(quantity,0) - IFNULL(shrinkage_qty,0), 0)';
			}
			$stockExpr = '(SELECT SUM(' . $qtySql . ') FROM vtiger_warehouse_stock stk WHERE stk.productid = ps.productsservicesid)';
		}

		$sql = 'SELECT ps.*, ce.createdtime, ce.modifiedtime, ce.description AS crm_description, ce.smownerid,
				IFNULL(' . $stockExpr . ', 0) AS warehouse_qty
			FROM vtiger_productsservices ps
			INNER JOIN vtiger_crmentity ce ON ce.crmid = ps.productsservicesid AND ce.deleted = 0';
		if (!empty($ids)) {
			$sql .= ' WHERE ps.productsservicesid IN (' . implode(',', $ids) . ')';
		}
		$sql .= ' ORDER BY ps.productsservicesid DESC';
		$res = $db->pquery($sql, array());
		if (!$res) {
			$sql = 'SELECT ps.*, ce.createdtime, ce.modifiedtime, ce.description AS crm_description, ce.smownerid,
					0 AS warehouse_qty
				FROM vtiger_productsservices ps
				INNER JOIN vtiger_crmentity ce ON ce.crmid = ps.productsservicesid AND ce.deleted = 0';
			if (!empty($ids)) {
				$sql .= ' WHERE ps.productsservicesid IN (' . implode(',', $ids) . ')';
			}
			$sql .= ' ORDER BY ps.productsservicesid DESC';
			$res = $db->pquery($sql, array());
		}

		$preferred = array(
			'sku' => 'Mã hàng',
			'productsservicesname' => 'Tên hàng',
			'unit' => 'ĐVT',
			'product_group' => 'Nhóm',
			'item_type' => 'Loại',
			'price' => 'Giá bán',
			'price_lt_1m' => 'Giá < 1 triệu',
			'price_gte_1m' => 'Giá ≥ 1 triệu',
			'price_gte_3m' => 'Giá ≥ 3 triệu',
			'price_gte_5m' => 'Giá ≥ 5 triệu',
			'price_gte_7m' => 'Giá ≥ 7 triệu',
			'price_tuibao' => 'Giá Tuibao',
			'price_miutea' => 'Giá Miutea',
			'warehouse_qty' => 'Tồn kho',
			'stock' => 'Tồn (hàng hoá)',
			'specification' => 'Quy cách',
			'needs_qc' => 'Cần QC',
			'expiry_warn_days' => 'Cảnh báo HSD (ngày)',
			'crm_description' => 'Mô tả',
			'createdtime' => 'Ngày tạo',
			'modifiedtime' => 'Ngày cập nhật',
			'smownerid' => 'Người phụ trách',
			'productsservicesid' => 'ID',
		);
		$skip = array(
			'used_projects' => true,
			'tags' => true,
			'starred' => true,
			'kl_qty_rules' => true,
			'mk_no_discount' => true,
		);

		$headers = array();
		$keys = array();
		foreach ($preferred as $key => $label) {
			$headers[] = $label;
			$keys[] = $key;
		}

		$sample = ($res && $db->num_rows($res) > 0) ? $db->query_result_rowdata($res, 0) : array();
		if (is_array($sample)) {
			foreach ($sample as $col => $unused) {
				if (is_int($col) || isset($preferred[$col]) || isset($skip[$col])) {
					continue;
				}
				$field = isset($fieldInstances[$col]) ? $fieldInstances[$col] : null;
				$label = $col;
				if ($field && is_object($field) && method_exists($field, 'get')) {
					$label = vtranslate($field->get('label'), 'ProductsServices');
				}
				$headers[] = $label;
				$keys[] = $col;
			}
		}

		$entries = array();
		$n = ($res && is_object($res)) ? (int) $db->num_rows($res) : 0;
		for ($i = 0; $i < $n; $i++) {
			$row = $db->query_result_rowdata($res, $i);
			if (!is_array($row)) {
				continue;
			}
			$whQty = isset($row['warehouse_qty']) ? $row['warehouse_qty'] : '';
			if ($whQty === '' || $whQty === null) {
				$whQty = isset($row['stock']) ? $row['stock'] : 0;
			}
			$row['warehouse_qty'] = $whQty;
			if (isset($row['smownerid']) && (int) $row['smownerid'] > 0) {
				$row['smownerid'] = Vtiger_Util_Helper::getOwnerName($row['smownerid']);
			}
			$line = array();
			foreach ($keys as $key) {
				$val = isset($row[$key]) ? $row[$key] : '';
				if ($val === null) {
					$val = '';
				}
				$line[] = html_entity_decode(strip_tags((string) $val), ENT_QUOTES, 'UTF-8');
			}
			$entries[] = $line;
		}

		$this->output($request, $headers, $entries);
	}

	protected function tableExists($db, $table) {
		static $cache = array();
		if (isset($cache[$table])) {
			return $cache[$table];
		}
		$res = $db->pquery('SHOW TABLES LIKE ?', array($table));
		$cache[$table] = ($res && $db->num_rows($res) > 0);
		return $cache[$table];
	}

	protected function columnExists($db, $table, $column) {
		static $cache = array();
		$key = $table . '.' . $column;
		if (isset($cache[$key])) {
			return $cache[$key];
		}
		$res = $db->pquery('SHOW COLUMNS FROM `' . $table . '` LIKE ?', array($column));
		$cache[$key] = ($res && $db->num_rows($res) > 0);
		return $cache[$key];
	}

	protected function outputCsv($headers, $entries) {
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		header('Content-Type: text/csv; charset=UTF-8');
		header('Content-Disposition: attachment; filename="Bao_cao_hang_hoa.csv"');
		header('Cache-Control: max-age=0');
		echo "\xEF\xBB\xBF";
		$fp = fopen('php://output', 'w');
		fputcsv($fp, $headers);
		foreach ((array) $entries as $row) {
			fputcsv($fp, $row);
		}
		fclose($fp);
		exit;
	}

	public function output($request, $headers, $entries) {
		$phpExcel = 'libraries/PHPExcel/PHPExcel.php';
		if (!is_file($phpExcel) || !class_exists('ZipArchive')) {
			$this->outputCsv($headers, $entries);
			return;
		}

		try {
			require_once $phpExcel;

			while (ob_get_level() > 0) {
				ob_end_clean();
			}

			$book = new PHPExcel();
			$book->getProperties()
				->setCreator('TDB CRM')
				->setTitle('Bao cao hang hoa');
			$book->getDefaultStyle()->getFont()->setName('Arial')->setSize(11);
			$sheet = $book->setActiveSheetIndex(0);
			$sheet->setTitle('Hang hoa');

			$col = 0;
			foreach ((array) $headers as $header) {
				$cell = function_exists('decode_html') ? decode_html((string) $header) : (string) $header;
				$sheet->setCellValueByColumnAndRow($col, 1, $cell);
				$sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
				$col++;
			}
			if ($col > 0) {
				$lastCol = PHPExcel_Cell::stringFromColumnIndex($col - 1);
				$sheet->getStyle('A1:' . $lastCol . '1')->getFont()->setBold(true);
			}

			$rowNum = 2;
			foreach ((array) $entries as $row) {
				$col = 0;
				foreach ((array) $row as $cell) {
					$text = strip_tags((string) $cell);
					$text = function_exists('decode_html') ? decode_html($text) : $text;
					$sheet->setCellValueByColumnAndRow($col, $rowNum, $text);
					$col++;
				}
				$rowNum++;
			}

			$fileName = 'Bao_cao_hang_hoa.xlsx';
			header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
			header('Content-Disposition: attachment; filename="' . $fileName . '"');
			header('Cache-Control: max-age=0');
			header('Expires: Mon, 31 Dec 2000 00:00:00 GMT');

			$writer = PHPExcel_IOFactory::createWriter($book, 'Excel2007');
			$writer->save('php://output');
			exit;
		} catch (Exception $e) {
			$this->outputCsv($headers, $entries);
		} catch (Error $e) {
			$this->outputCsv($headers, $entries);
		}
	}
}
