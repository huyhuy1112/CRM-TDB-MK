<?php
/**
 * Thẻ kho (stock card) + Tồn kho theo kho (stock by warehouse) cho hàng hoá.
 *
 * Nguồn dữ liệu:
 *  - Nhập kho : vtiger_goodsreceipt + vtiger_goodsreceipt_items
 *  - Xuất kho : vtiger_goodsissue   + vtiger_goodsissue_items
 *  - Tồn hiện tại : vtiger_warehouse_stock
 *
 * Yêu cầu: số dư cuối của thẻ kho phải khớp đúng tồn thực tế đang có trong kho,
 * nên nếu biên chếp động (net movement) lệch với tồn thực tế thì chèn thêm dòng
 * "Tồn đầu kỳ" ở đầu bảng để cân bằng.
 */
class ProductsServices_StockCard_Helper {

	/**
	 * Chuẩn hóa tên hàng để so khớp dữ liệu cũ (không có productid).
	 */
	public static function normalizeName($name) {
		$name = (string) $name;
		if (function_exists('decode_html')) {
			$name = decode_html($name);
		}
		$name = html_entity_decode($name, ENT_QUOTES, 'UTF-8');
		$name = strip_tags($name);
		$name = preg_replace('/\s+/u', ' ', trim($name));
		if (function_exists('mb_strtolower')) {
			$name = mb_strtolower($name, 'UTF-8');
		} else {
			$name = strtolower($name);
		}
		return $name;
	}

	/**
	 * Tổng tồn hiện tại của một hàng hoá (tất cả kho).
	 * @return float
	 */
	public static function liveStock(PearDatabase $db, $productId) {
		$productId = (int) $productId;
		if ($productId <= 0) {
			return 0.0;
		}
		$rs = $db->pquery(
			"SELECT SUM(GREATEST(IFNULL(quantity,0) - IFNULL(shrinkage_qty,0), 0)) AS stock_qty
			 FROM vtiger_warehouse_stock
			 WHERE productid = ?",
			array($productId)
		);
		if (!$rs || $db->num_rows($rs) <= 0) {
			return 0.0;
		}
		$row = $db->fetchByAssoc($rs);
		return (float) $row['stock_qty'];
	}

	/**
	 * Dựng thẻ kho (ledger) cho một hàng hoá.
	 *
	 * @return array {
	 *   rows: array<int, array{
	 *      doc:string, date:string, date_label:string, type:string, type_key:string,
	 *      qty:float, qty_label:string, balance:float, balance_label:string,
	 *      partner:string, is_opening:bool, url:string
	 *   }>,
	 *   opening: float,
	 *   live_stock: float,
	 *   total_in: float,
	 *   total_out: float
	 * }
	 */
	public static function buildStockCard(PearDatabase $db, $productId, $productName = '') {
		$productId = (int) $productId;
		$productName = trim((string) $productName);
		$out = array(
			'rows' => array(),
			'opening' => 0.0,
			'live_stock' => 0.0,
			'total_in' => 0.0,
			'total_out' => 0.0,
		);
		if ($productId <= 0) {
			return $out;
		}

		$entries = array();

		// --- Nhập kho ---
		$sqlIn = "SELECT gr.receiptid AS docid, gr.code AS doc_code, gr.received_date AS doc_date,
					gr.source_name AS partner, gr.status AS doc_status,
					gri.productid AS item_productid, gri.product_name AS item_name,
					gri.quantity AS qty
			 FROM vtiger_goodsreceipt gr
				INNER JOIN vtiger_goodsreceipt_items gri ON gri.receiptid = gr.receiptid
			 WHERE gr.deleted = 0
				  AND (gri.productid = ? OR (IFNULL(gri.productid,0) = 0 AND ? <> '' AND LOWER(TRIM(gri.product_name)) = ?))
				ORDER BY gr.received_date ASC, gr.receiptid ASC";
		$rsIn = $db->pquery($sqlIn, array($productId, $productName, $productName));
		if ($rsIn) {
			while ($row = $db->fetchByAssoc($rsIn)) {
				$qty = (float) $row['qty'];
				if ($qty == 0.0) {
					continue;
				}
				$status = strtolower(trim((string) $row['doc_status']));
				if ($status === 'cancelled' || $status === 'canceled') {
					continue;
				}
				$entries[] = array(
					'sorttime' => self::sortTime($row['doc_date'], $row['docid'], 'in'),
					'docid' => (int) $row['docid'],
					'doc_code' => trim((string) $row['doc_code']),
					'doc_date' => trim((string) $row['doc_date']),
					'type_key' => 'in',
					'type' => 'Nhập kho',
					'qty' => abs($qty),
					'partner' => trim((string) $row['partner']),
					'url' => 'index.php?module=GoodsReceipt&view=Detail&record=' . (int) $row['docid'] . '&app=INVENTORY',
				);
			}
		}

		// --- Xuất kho ---
		$sqlOut = "SELECT gi.issueid AS docid, gi.code AS doc_code, gi.issued_date AS doc_date,
					IFNULL(NULLIF(TRIM(gi.destination),''), IFNULL(so.salesorder_no,'')) AS partner,
					gi.status AS doc_status, gi.salesorder_id AS salesorder_id,
					gii.productid AS item_productid, gii.product_name AS item_name,
					gii.quantity AS qty
			 FROM vtiger_goodsissue gi
				INNER JOIN vtiger_goodsissue_items gii ON gii.issueid = gi.issueid
				LEFT JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
				WHERE gi.deleted = 0
				  AND (gii.productid = ? OR (IFNULL(gii.productid,0) = 0 AND ? <> '' AND LOWER(TRIM(gii.product_name)) = ?))
				ORDER BY gi.issued_date ASC, gi.issueid ASC";
		$rsOut = $db->pquery($sqlOut, array($productId, $productName, $productName));
		if ($rsOut) {
			while ($row = $db->fetchByAssoc($rsOut)) {
				$qty = (float) $row['qty'];
				if ($qty == 0.0) {
					continue;
				}
				$status = strtolower(trim((string) $row['doc_status']));
				if ($status === 'cancelled' || $status === 'canceled') {
					continue;
				}
				$partner = trim((string) $row['partner']);
				$partner = self::resolvePartner($db, $partner, $row['salesorder_id']);
				$entries[] = array(
					'sorttime' => self::sortTime($row['doc_date'], $row['docid'], 'out'),
					'docid' => (int) $row['docid'],
					'doc_code' => trim((string) $row['doc_code']),
					'doc_date' => trim((string) $row['doc_date']),
					'type_key' => 'out',
					'type' => self::issueTypeLabel($status),
					'qty' => -abs($qty),
					'partner' => $partner,
					'url' => 'index.php?module=GoodsIssue&view=Detail&record=' . (int) $row['docid'] . '&app=INVENTORY',
				);
			}
		}

		usort($entries, function ($a, $b) {
			if ($a['sorttime'] == $b['sorttime']) {
				return $a['docid'] <=> $b['docid'];
			}
			return ($a['sorttime'] < $b['sorttime']) ? -1 : 1;
		});

		$live = self::liveStock($db, $productId);

		$rows = array();
		$balance = 0.0;
		$totalIn = 0.0;
		$totalOut = 0.0;
		foreach ($entries as $entry) {
			$balance += $entry['qty'];
			if ($entry['qty'] >= 0) {
				$totalIn += $entry['qty'];
			} else {
				$totalOut += abs($entry['qty']);
			}
			$rows[] = self::formatRow($entry, $balance);
		}

		// Cân bằng với tồn thực tế: chèn dòng "Tồn đầu kỳ" nếu lệch.
		$net = $totalIn - $totalOut;
		$opening = 0.0;
		if (abs($live - $net) > 0.0000001) {
			$opening = $live - $net;
			$rows = array_merge(array(self::formatRow(array(
				'docid' => 0,
				'doc_code' => '',
				'doc_date' => '',
				'type_key' => 'opening',
				'type' => 'Tồn đầu kỳ',
				'qty' => $opening,
				'partner' => '',
				'url' => '',
			), $opening, true)), $rows);
		}

		$out['rows'] = $rows;
		$out['opening'] = $opening;
		$out['live_stock'] = $live;
		$out['total_in'] = $totalIn;
		$out['total_out'] = $totalOut;
		return $out;
	}

	/**
	 * Chi tiết tồn kho theo từng kho.
	 *
	 * @return array<int, array{
	 *   warehouse_id:string, warehouse_name:string, stock:float, stock_label:string,
	 *   location:string, cost:float, cost_label:string
	 * }>
	 */
	public static function buildStockByWarehouse(PearDatabase $db, $productId, $productName = '') {
		$productId = (int) $productId;
		$rows = array();
		if ($productId <= 0) {
			return $rows;
		}

		$nameMap = array();
		try {
			require_once 'modules/Warehouse/helpers/WarehouseRegistry.php';
			foreach (Warehouse_Registry::getAll() as $wh) {
				$code = isset($wh['code']) ? trim((string) $wh['code']) : (isset($wh['id']) ? trim((string) $wh['id']) : '');
				$label = isset($wh['name']) ? trim((string) $wh['name']) : $code;
				if ($code !== '') {
					$nameMap[$code] = $label !== '' ? $label : $code;
				}
			}
		} catch (Exception $e) {
			$nameMap = array();
		}

		$rs = $db->pquery(
			"SELECT warehouse_id,
					MAX(IFNULL(warehouse_name,'')) AS stock_warehouse_name,
					SUM(GREATEST(IFNULL(quantity,0) - IFNULL(shrinkage_qty,0), 0)) AS stock_qty,
					GROUP_CONCAT(DISTINCT IFNULL(NULLIF(TRIM(storage_location),''), NULL)) AS locations,
					MAX(IFNULL(last_price,0)) AS last_price,
					MAX(IFNULL(updatedtime,'')) AS updated_time
			 FROM vtiger_warehouse_stock
			 WHERE productid = ?
			 GROUP BY warehouse_id
			 ORDER BY warehouse_id ASC",
			array($productId)
		);
		if (!$rs) {
			return $rows;
		}
		while ($row = $db->fetchByAssoc($rs)) {
			$code = trim((string) $row['warehouse_id']);
			if ($code === '') {
				continue;
			}
			$label = isset($nameMap[$code]) ? $nameMap[$code] : trim((string) $row['stock_warehouse_name']);
			if ($label === '') {
				$label = $code;
			}
			$locations = trim((string) $row['locations']);
			if ($locations === '' || $locations === 'NULL') {
				$locations = '';
			}
			$stock = (float) $row['stock_qty'];
			$cost = (float) $row['last_price'];
			$rows[] = array(
				'warehouse_id' => $code,
				'warehouse_name' => $label,
				'stock' => $stock,
				'stock_label' => self::qtyLabel($stock),
				'location' => $locations,
				'cost' => $cost,
				'cost_label' => $cost > 0 ? number_format($cost, 0, ',', '.') . ' ₫' : '—',
			);
		}

		// Sắp xếp theo tên kho cho dễ đọc
		usort($rows, function ($a, $b) {
			return strcasecmp($a['warehouse_name'], $b['warehouse_name']);
		});

		return $rows;
	}

	/**
	 * Tổng hợp thông tin thẻ kho + tồn kho (dùng cho view).
	 */
	public static function build(PearDatabase $db, $productId, $productName = '') {
		$card = self::buildStockCard($db, $productId, $productName);
		$byWh = self::buildStockByWarehouse($db, $productId, $productName);
		return array('card' => $card, 'by_warehouse' => $byWh);
	}

	/**
	 * Tổng tồn của một danh sách kho (dùng cho header card "Tồn theo kho").
	 *
	 * @param array<int, array> $rows
	 * @return array{stock:float, stock_label:string}
	 */
	public static function sumStockByWarehouse($rows) {
		$total = 0.0;
		if (is_array($rows)) {
			foreach ($rows as $row) {
				if (isset($row['stock'])) {
					$total += (float) $row['stock'];
				}
			}
		}
		return array('stock' => $total, 'stock_label' => self::qtyLabel($total));
	}

	/* ------------------------------------------------------------------ */

	protected static function formatRow($entry, $balance, $isOpening = false) {
		$qty = (float) $entry['qty'];
		$dateRaw = trim((string) $entry['doc_date']);
		$docCode = trim((string) $entry['doc_code']);
		if ($docCode === '') {
			$docCode = ($entry['type_key'] === 'opening')
				? '—'
				: ((strtoupper($entry['type_key']) === 'IN' ? 'NK' : 'XK') . '-' . (int) $entry['docid']);
		}
		return array(
			'doc' => $docCode,
			'date' => $dateRaw,
			'date_label' => $dateRaw !== '' ? self::dateLabel($dateRaw) : '—',
			'type' => $entry['type'],
			'type_key' => $entry['type_key'],
			'qty' => $qty,
			'qty_label' => self::qtyLabel($qty, true),
			'balance' => $balance,
			'balance_label' => self::qtyLabel($balance),
			'partner' => trim((string) $entry['partner']) !== '' ? trim((string) $entry['partner']) : '—',
			'is_opening' => (bool) $isOpening,
			'url' => $entry['url'],
		);
	}

	protected static function qtyLabel($qty, $signed = false) {
		$qty = (float) $qty;
		$abs = abs($qty);
		$text = number_format($abs, 2, ',', '.');
		$text = rtrim(rtrim($text, '0'), ',');
		if ($text === '' || $text === '-') {
			$text = '0';
		}
		if ($signed) {
			if ($qty > 0) {
				return '+' . $text;
			}
			if ($qty < 0) {
				return '-' . $text;
			}
		}
		return $text;
	}

	protected static function dateLabel($dateRaw) {
		$ts = strtotime($dateRaw);
		if ($ts === false) {
			return $dateRaw;
		}
		return date('d/m/Y', $ts);
	}

	protected static function sortTime($dateRaw, $docId, $typeKey) {
		$ts = strtotime((string) $dateRaw);
		if ($ts === false) {
			$ts = 0;
		}
		// Nhập kho trước xuất kho cùng ngày (để số dư chạy hợp lý)
		$sub = ($typeKey === 'in') ? 0 : 1;
		return sprintf('%011d', $ts) . sprintf('%02d', $sub) . sprintf('%06d', (int) $docId);
	}

	protected static function issueTypeLabel($status) {
		switch ($status) {
			case 'shipped':
				return 'Xuất kho (giao hàng)';
			case 'waiting_print':
				return 'Xuất kho (chờ in)';
			case 'packed':
				return 'Xuất kho (đã đóng gói)';
			case 'completed':
				return 'Xuất kho';
			case '':
				return 'Xuất kho';
			default:
				return 'Xuất kho (' . ucfirst($status) . ')';
		}
	}

	/**
	 * Tìm tên khách hàng/đối tác từ phiếu xuất.
	 */
	protected static function resolvePartner(PearDatabase $db, $partner, $salesorderId) {
		$partner = trim((string) $partner);
		$salesorderId = (int) $salesorderId;
		if ($salesorderId > 0) {
			try {
				$rs = $db->pquery(
					"SELECT IFNULL(NULLIF(TRIM(acct.accountname),''), IFNULL(NULLIF(TRIM(cont.firstname),'') , ''), '') AS partner_name,
							IFNULL(NULLIF(TRIM(cont.lastname),''), '') AS partner_last
					 FROM vtiger_salesorder so
					 LEFT JOIN vtiger_contact cont ON cont.contactid = so.contactid
					 LEFT JOIN vtiger_account acct ON acct.accountid = so.accountid
					 WHERE so.salesorderid = ?",
					array($salesorderId)
				);
				if ($rs && $db->num_rows($rs) > 0) {
					$row = $db->fetchByAssoc($rs);
					$name = trim((string) $row['partner_name']);
					$last = trim((string) $row['partner_last']);
					if ($name !== '' && $last !== '' && strcasecmp($name, $last) !== 0) {
						$name = $name . ' ' . $last;
					}
					if ($name !== '') {
						return $name;
					}
				}
			} catch (Exception $e) {
				/* ignore */
			}
		}
		return $partner !== '' ? $partner : '—';
	}
}
?>
