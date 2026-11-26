<?php
/**
 * Stock breakdown for Quote/SO line ⓘ modal:
 * Tồn / Đặt NCC / Tổng KH đặt / Có thể bán — tổng + theo kho + link phiếu mua hàng.
 */
class ProductsServices_GetStockBreakdown_Action extends Vtiger_Action_Controller {

	public function checkPermission(Vtiger_Request $request) {
		$module = $request->getModule();
		if (!Users_Privileges_Model::isPermitted($module, 'DetailView')
			&& !Users_Privileges_Model::isPermitted('Quotes', 'CreateView')
			&& !Users_Privileges_Model::isPermitted('SalesOrder', 'CreateView')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			$productId = (int) $request->get('productid');
			if ($productId <= 0) {
				$productId = (int) $request->get('record');
			}
			if ($productId <= 0) {
				$response->setError(400, 'missing_product');
				$response->emit();
				return;
			}

			require_once 'modules/Inventory/helpers/ProductCatalog.php';
			$db = PearDatabase::getInstance();

			$name = '';
			$sku = '';
			$unit = '';
			try {
				$rec = Vtiger_Record_Model::getInstanceById($productId, 'ProductsServices');
				if ($rec) {
					$name = trim(decode_html((string) $rec->get('productsservicesname')));
					$sku = trim(decode_html((string) $rec->get('sku')));
					$unit = trim(decode_html((string) $rec->get('unit')));
				}
			} catch (Exception $e) {
				/* ignore */
			}

			$stockByWh = $this->mapStockByWarehouse($db, $productId);
			$qtyPo = 0.0;
			$qtySo = 0.0;
			$poMap = Inventory_ProductCatalog_Helper::mapOpenPurchaseDemandPublic($db, array($productId));
			$soMap = Inventory_ProductCatalog_Helper::mapOpenCustomerDemandPublic($db, array($productId));
			if (isset($poMap[$productId])) {
				$qtyPo = (float) $poMap[$productId];
			}
			if (isset($soMap[$productId])) {
				$qtySo = (float) $soMap[$productId];
			}

			$warehouses = array();
			try {
				if (is_file('modules/Warehouse/helpers/WarehouseRegistry.php')) {
					require_once 'modules/Warehouse/helpers/WarehouseRegistry.php';
					$warehouses = Warehouse_Registry::getAll();
				}
			} catch (Exception $e) {
				$warehouses = array();
			}

			$whNameMap = array();
			foreach ($warehouses as $wh) {
				$code = isset($wh['code']) ? trim((string) $wh['code']) : (isset($wh['id']) ? trim((string) $wh['id']) : '');
				$label = isset($wh['name']) ? trim((string) $wh['name']) : $code;
				if ($code !== '') {
					$whNameMap[$code] = $label !== '' ? $label : $code;
				}
			}

			$stockTotal = 0.0;
			$rows = array();
			foreach ($stockByWh as $whCode => $qty) {
				$stockTotal += (float) $qty;
			}
			// Include warehouses with zero stock if registry lists them and product has any stock elsewhere — only show non-zero or all with registry match.
			$seen = array();
			foreach ($stockByWh as $whCode => $qty) {
				$whCode = trim((string) $whCode);
				if ($whCode === '') {
					continue;
				}
				$seen[$whCode] = true;
				$label = isset($whNameMap[$whCode]) ? $whNameMap[$whCode] : $whCode;
				$rows[] = array(
					'warehouse_id' => $whCode,
					'warehouse_name' => $label,
					'stock' => (float) $qty,
					'qty_po' => 0.0,
					'qty_so' => 0.0,
					'available' => (float) $qty,
				);
			}
			// Sort by name
			usort($rows, function ($a, $b) {
				return strcasecmp($a['warehouse_name'], $b['warehouse_name']);
			});

			$purchaseOrders = $this->listOpenPurchaseOrders($db, $productId);

			$response->setResult(array(
				'product_id' => $productId,
				'name' => $name,
				'sku' => $sku,
				'unit' => $unit,
				'title' => $name . ($unit !== '' ? ' - (' . $unit . ')' : ''),
				'total' => array(
					'stock' => $stockTotal,
					'qty_po' => $qtyPo,
					'qty_so' => $qtySo,
					'available' => $stockTotal + $qtyPo - $qtySo,
				),
				'warehouses' => $rows,
				'purchase_orders' => $purchaseOrders,
			));
		} catch (Exception $e) {
			$response->setError(500, $e->getMessage());
		}
		$response->emit();
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateReadAccess();
	}

	protected function mapStockByWarehouse(PearDatabase $db, $productId) {
		$map = array();
		$productId = (int) $productId;
		if ($productId <= 0) {
			return $map;
		}
		$rsTable = $db->pquery('SHOW TABLES LIKE ?', array('vtiger_warehouse_stock'));
		if (!$rsTable || $db->num_rows($rsTable) <= 0) {
			return $map;
		}
		$cols = $db->pquery('SHOW COLUMNS FROM vtiger_warehouse_stock LIKE ?', array('warehouse_id'));
		if (!$cols || $db->num_rows($cols) <= 0) {
			return $map;
		}
		$rs = $db->pquery(
			"SELECT warehouse_id,
				SUM(GREATEST(IFNULL(quantity,0) - IFNULL(shrinkage_qty,0), 0)) AS stock_qty
			 FROM vtiger_warehouse_stock
			 WHERE productid = ?
			 GROUP BY warehouse_id",
			array($productId)
		);
		if (!$rs) {
			return $map;
		}
		while ($row = $db->fetchByAssoc($rs)) {
			$wh = trim((string) $row['warehouse_id']);
			if ($wh === '') {
				continue;
			}
			$map[$wh] = (float) $row['stock_qty'];
		}
		return $map;
	}

	/**
	 * @return array<int, array{id:int,no:string,qty:float,status:string,url:string}>
	 */
	protected function listOpenPurchaseOrders(PearDatabase $db, $productId) {
		$out = array();
		$productId = (int) $productId;
		if ($productId <= 0) {
			return $out;
		}
		$rsPo = $db->pquery('SHOW TABLES LIKE ?', array('vtiger_purchaseorder'));
		if (!$rsPo || $db->num_rows($rsPo) <= 0) {
			return $out;
		}
		$rs = $db->pquery(
			"SELECT po.purchaseorderid, po.purchaseorder_no, po.postatus, SUM(ip.quantity) AS qty
			 FROM vtiger_inventoryproductrel ip
			 INNER JOIN vtiger_purchaseorder po ON po.purchaseorderid = ip.id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = po.purchaseorderid AND ce.deleted = 0
			 WHERE ip.productid = ?
			   AND (po.postatus IS NULL OR po.postatus NOT IN ('Cancelled','Received Shipment','Completed','Rejected'))
			 GROUP BY po.purchaseorderid, po.purchaseorder_no, po.postatus
			 ORDER BY po.purchaseorderid DESC
			 LIMIT 20",
			array($productId)
		);
		if (!$rs) {
			return $out;
		}
		while ($row = $db->fetchByAssoc($rs)) {
			$id = (int) $row['purchaseorderid'];
			$no = trim(decode_html((string) $row['purchaseorder_no']));
			$out[] = array(
				'id' => $id,
				'no' => $no !== '' ? $no : ('PO#' . $id),
				'qty' => (float) $row['qty'],
				'status' => trim(decode_html((string) $row['postatus'])),
				'url' => 'index.php?module=PurchaseOrder&view=Detail&record=' . $id . '&app=INVENTORY',
			);
		}
		return $out;
	}
}
