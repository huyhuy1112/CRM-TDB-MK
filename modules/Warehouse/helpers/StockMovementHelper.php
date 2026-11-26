<?php
/**
 * Realtime Nhập/Xuất movements for WhDetail stock table.
 *
 * Nhập  = tổng SL phiếu nhập kho (không gồm MH-, không cancelled)
 * Xuất  = tổng SL mọi phiếu xuất làm giảm tồn (bán / nội bộ / chuyển kho / huỷ…)
 *         miễn chưa cancelled
 */
class Warehouse_StockMovement_Helper {

	/**
	 * Tổng Nhập / Xuất realtime theo SKU (+ productId) cho 1 kho.
	 *
	 * @return array{
	 *   by_sku: array<string,array{in:float,out:float}>,
	 *   by_product_id: array<int,array{in:float,out:float}>
	 * }
	 */
	public static function liveTotalsByWarehouse(PearDatabase $db, $warehouseId) {
		$warehouseId = trim((string) $warehouseId);
		$bySku = array();
		$byPid = array();
		if ($warehouseId === '') {
			return array('by_sku' => $bySku, 'by_product_id' => $byPid);
		}

		self::accumulateInboundTotals($db, $warehouseId, $bySku, $byPid);
		self::accumulateOutboundTotals($db, $warehouseId, $bySku, $byPid);

		return array('by_sku' => $bySku, 'by_product_id' => $byPid);
	}

	/**
	 * Resolve totals for one stock row (prefer productId, fallback SKU).
	 *
	 * @param array $totals from liveTotalsByWarehouse
	 * @return array{in:float,out:float}
	 */
	public static function totalsForStockRow(array $totals, $productId, $sku) {
		$productId = (int) $productId;
		$skuKey = self::skuKey($sku);
		// Ưu tiên SKU (line_note trên phiếu) — nhiều phiếu xuất gắn SKU nhưng productid=0.
		// Khớp với popup: (productId OR SKU).
		if ($skuKey !== '' && !preg_match('/^ps-\d+$/i', $skuKey) && isset($totals['by_sku'][$skuKey])) {
			return array(
				'in' => round((float) $totals['by_sku'][$skuKey]['in'], 3),
				'out' => round((float) $totals['by_sku'][$skuKey]['out'], 3),
			);
		}
		if ($productId > 0 && isset($totals['by_product_id'][$productId])) {
			return array(
				'in' => round((float) $totals['by_product_id'][$productId]['in'], 3),
				'out' => round((float) $totals['by_product_id'][$productId]['out'], 3),
			);
		}
		return array('in' => 0.0, 'out' => 0.0);
	}

	/**
	 * @param PearDatabase $db
	 * @param array{
	 *   warehouse_id?:string,
	 *   sku?:string,
	 *   name?:string,
	 *   product_id?:int,
	 *   direction?:string,
	 *   offset?:int,
	 *   limit?:int,
	 *   date_from?:string,
	 *   date_to?:string
	 * } $opts
	 * @return array{rows:array,total:int,offset:int,limit:int,has_more:bool,direction:string,sum_qty:float}
	 */
	public static function listMovements(PearDatabase $db, array $opts) {
		$warehouseId = trim((string) (isset($opts['warehouse_id']) ? $opts['warehouse_id'] : ''));
		$sku = trim((string) (isset($opts['sku']) ? $opts['sku'] : ''));
		$name = trim((string) (isset($opts['name']) ? $opts['name'] : ''));
		$productId = (int) (isset($opts['product_id']) ? $opts['product_id'] : 0);
		$direction = strtolower(trim((string) (isset($opts['direction']) ? $opts['direction'] : 'in')));
		if ($direction !== 'out') {
			$direction = 'in';
		}
		$offset = max(0, (int) (isset($opts['offset']) ? $opts['offset'] : 0));
		$limit = (int) (isset($opts['limit']) ? $opts['limit'] : 10);
		if ($limit < 1) {
			$limit = 10;
		}
		if ($limit > 50) {
			$limit = 50;
		}
		$dateFrom = self::normalizeDate(isset($opts['date_from']) ? $opts['date_from'] : '');
		$dateTo = self::normalizeDate(isset($opts['date_to']) ? $opts['date_to'] : '');

		if ($sku === '' && $name === '' && $productId <= 0) {
			return array(
				'rows' => array(),
				'total' => 0,
				'offset' => $offset,
				'limit' => $limit,
				'has_more' => false,
				'direction' => $direction,
				'sum_qty' => 0.0,
			);
		}

		$entries = ($direction === 'out')
			? self::loadOutbound($db, $warehouseId, $sku, $name, $productId, $dateFrom, $dateTo)
			: self::loadInbound($db, $warehouseId, $sku, $name, $productId, $dateFrom, $dateTo);

		usort($entries, function ($a, $b) {
			if ($a['sorttime'] === $b['sorttime']) {
				return $b['docid'] - $a['docid'];
			}
			return ($a['sorttime'] > $b['sorttime']) ? -1 : 1;
		});

		$sumQty = 0.0;
		foreach ($entries as $e) {
			$sumQty += (float) $e['qty'];
		}

		$total = count($entries);
		$slice = array_slice($entries, $offset, $limit);
		$rows = array();
		foreach ($slice as $e) {
			unset($e['sorttime']);
			$rows[] = $e;
		}

		return array(
			'rows' => $rows,
			'total' => $total,
			'offset' => $offset,
			'limit' => $limit,
			'has_more' => ($offset + count($rows)) < $total,
			'direction' => $direction,
			'sum_qty' => round($sumQty, 3),
		);
	}

	protected static function skuKey($sku) {
		return mb_strtolower(trim((string) $sku), 'UTF-8');
	}

	protected static function bumpTotal(array &$bySku, array &$byPid, $sku, $productId, $qty, $field) {
		$qty = abs((float) $qty);
		if ($qty == 0.0) {
			return;
		}
		$skuKey = self::skuKey($sku);
		if ($skuKey !== '' && !preg_match('/^ps-\d+$/i', $skuKey)) {
			if (!isset($bySku[$skuKey])) {
				$bySku[$skuKey] = array('in' => 0.0, 'out' => 0.0);
			}
			$bySku[$skuKey][$field] += $qty;
		}
		$productId = (int) $productId;
		if ($productId > 0) {
			if (!isset($byPid[$productId])) {
				$byPid[$productId] = array('in' => 0.0, 'out' => 0.0);
			}
			$byPid[$productId][$field] += $qty;
		}
	}

	protected static function resolveSkuFallback(PearDatabase $db, $productId, $lineNote) {
		$sku = trim((string) $lineNote);
		if ($sku !== '') {
			return $sku;
		}
		$productId = (int) $productId;
		if ($productId <= 0) {
			return '';
		}
		static $cache = array();
		if (isset($cache[$productId])) {
			return $cache[$productId];
		}
		$rs = $db->pquery(
			'SELECT sku FROM vtiger_productsservices WHERE productsservicesid = ? LIMIT 1',
			array($productId)
		);
		$sku = '';
		if ($rs && $db->num_rows($rs) > 0) {
			$sku = trim((string) $db->query_result($rs, 0, 'sku'));
		}
		$cache[$productId] = $sku;
		return $sku;
	}

	protected static function accumulateInboundTotals(PearDatabase $db, $warehouseId, array &$bySku, array &$byPid) {
		$rs = $db->pquery(
			'SELECT gri.productid, gri.line_note, gri.quantity, gr.code, gr.status
			 FROM vtiger_goodsreceipt_items gri
			 INNER JOIN vtiger_goodsreceipt gr ON gr.receiptid = gri.receiptid AND gr.deleted = 0
			 WHERE gr.warehouse_id = ?',
			array($warehouseId)
		);
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$status = strtolower(trim((string) $row['status']));
			if ($status === 'cancelled' || $status === 'canceled') {
				continue;
			}
			$code = trim((string) $row['code']);
			if (stripos($code, 'MH-') === 0) {
				continue;
			}
			$pid = (int) (isset($row['productid']) ? $row['productid'] : 0);
			$sku = self::resolveSkuFallback($db, $pid, isset($row['line_note']) ? $row['line_note'] : '');
			self::bumpTotal($bySku, $byPid, $sku, $pid, $row['quantity'], 'in');
		}
	}

	protected static function accumulateOutboundTotals(PearDatabase $db, $warehouseId, array &$bySku, array &$byPid) {
		$rs = $db->pquery(
			'SELECT gii.productid, gii.line_note, gii.quantity, gi.status
			 FROM vtiger_goodsissue_items gii
			 INNER JOIN vtiger_goodsissue gi ON gi.issueid = gii.issueid AND gi.deleted = 0
			 WHERE gi.warehouse_id = ?',
			array($warehouseId)
		);
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$status = strtolower(trim((string) $row['status']));
			if ($status === 'cancelled' || $status === 'canceled' || $status === 'cancelled_by_user' || $status === 'rejected') {
				continue;
			}
			$pid = (int) (isset($row['productid']) ? $row['productid'] : 0);
			$sku = self::resolveSkuFallback($db, $pid, isset($row['line_note']) ? $row['line_note'] : '');
			self::bumpTotal($bySku, $byPid, $sku, $pid, $row['quantity'], 'out');
		}
	}

	protected static function normalizeDate($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
			return $raw;
		}
		$ts = strtotime($raw);
		return $ts ? date('Y-m-d', $ts) : '';
	}

	/**
	 * Khớp 1 mặt hàng — cùng quy tắc với totalsForStockRow / click popup:
	 * - Có productId + SKU → (productid = ?) OR (line_note = SKU)
	 *   (phiếu xuất thường có line_note SKU nhưng productid = 0)
	 * - Chỉ productId / chỉ SKU / chỉ tên → một điều kiện
	 */
	protected static function skuMatchSql($alias, $productId, $sku, $name) {
		$productId = (int) $productId;
		$sku = trim((string) $sku);
		$name = trim((string) $name);
		$skuOk = ($sku !== '' && !preg_match('/^PS-\d+$/i', $sku));
		if ($productId > 0 && $skuOk) {
			return '(' . $alias . '.productid = ? OR LOWER(TRIM(IFNULL(' . $alias . '.line_note, \'\'))) = ?)';
		}
		if ($productId > 0) {
			return $alias . '.productid = ?';
		}
		if ($skuOk) {
			return 'LOWER(TRIM(IFNULL(' . $alias . '.line_note, \'\'))) = ?';
		}
		if ($name !== '') {
			return 'LOWER(TRIM(IFNULL(' . $alias . '.product_name, \'\'))) = ?';
		}
		return '1=0';
	}

	protected static function skuMatchParams($productId, $sku, $name) {
		$productId = (int) $productId;
		$sku = trim((string) $sku);
		$name = trim((string) $name);
		$skuOk = ($sku !== '' && !preg_match('/^PS-\d+$/i', $sku));
		if ($productId > 0 && $skuOk) {
			return array($productId, mb_strtolower($sku, 'UTF-8'));
		}
		if ($productId > 0) {
			return array($productId);
		}
		if ($skuOk) {
			return array(mb_strtolower($sku, 'UTF-8'));
		}
		if ($name !== '') {
			return array(mb_strtolower($name, 'UTF-8'));
		}
		return array();
	}

	protected static function loadInbound(PearDatabase $db, $warehouseId, $sku, $name, $productId, $dateFrom, $dateTo) {
		$params = array();
		$sql = 'SELECT gr.receiptid AS docid, gr.code AS doc_code,
					COALESCE(NULLIF(TRIM(gr.received_date), \'\'), DATE(gr.createdtime)) AS doc_date,
					gr.source_name AS partner, gr.status AS doc_status,
					gr.warehouse_id AS warehouse_id,
					gri.quantity AS qty, gri.line_note AS sku, gri.product_name AS product_name
			 FROM vtiger_goodsreceipt gr
			 INNER JOIN vtiger_goodsreceipt_items gri ON gri.receiptid = gr.receiptid
			 WHERE gr.deleted = 0
			   AND ' . self::skuMatchSql('gri', $productId, $sku, $name);
		$params = array_merge($params, self::skuMatchParams($productId, $sku, $name));
		if ($warehouseId !== '') {
			$sql .= ' AND gr.warehouse_id = ?';
			$params[] = $warehouseId;
		}
		if ($dateFrom !== '') {
			$sql .= ' AND COALESCE(NULLIF(TRIM(gr.received_date), \'\'), DATE(gr.createdtime)) >= ?';
			$params[] = $dateFrom;
		}
		if ($dateTo !== '') {
			$sql .= ' AND COALESCE(NULLIF(TRIM(gr.received_date), \'\'), DATE(gr.createdtime)) <= ?';
			$params[] = $dateTo;
		}
		$sql .= ' ORDER BY doc_date DESC, gr.receiptid DESC';

		$rs = $db->pquery($sql, $params);
		$out = array();
		if (!$rs) {
			return $out;
		}
		while ($row = $db->fetchByAssoc($rs)) {
			$status = strtolower(trim((string) $row['doc_status']));
			if ($status === 'cancelled' || $status === 'canceled') {
				continue;
			}
			$code = trim((string) $row['doc_code']);
			if (stripos($code, 'MH-') === 0) {
				continue;
			}
			$qty = (float) $row['qty'];
			if ($qty == 0.0) {
				continue;
			}
			$docDate = trim((string) $row['doc_date']);
			$out[] = array(
				'sorttime' => self::sortTime($docDate, (int) $row['docid']),
				'docid' => (int) $row['docid'],
				'doc_code' => $code,
				'doc_date' => $docDate,
				'direction' => 'in',
				'qty' => abs($qty),
				'partner' => self::decode((string) $row['partner']),
				'so_ref' => '',
				'so_status' => '',
				'outbound_type' => '',
				'outbound_label' => 'Nhập kho',
				'warehouse_id' => trim((string) $row['warehouse_id']),
				'url' => 'index.php?module=GoodsReceipt&view=Detail&record=' . (int) $row['docid'] . '&app=INVENTORY',
			);
		}
		return $out;
	}

	protected static function loadOutbound(PearDatabase $db, $warehouseId, $sku, $name, $productId, $dateFrom, $dateTo) {
		$params = array();
		$sql = 'SELECT gi.issueid AS docid, gi.code AS doc_code,
					COALESCE(NULLIF(TRIM(gi.issued_date), \'\'), DATE(gi.createdtime)) AS doc_date,
					gi.destination AS destination, gi.status AS doc_status,
					gi.warehouse_id AS warehouse_id, gi.salesorder_id AS salesorder_id,
					gi.mk_meta_json AS mk_meta_json,
					IFNULL(so.salesorder_no, \'\') AS so_ref,
					IFNULL(so.sostatus, \'\') AS so_status,
					IFNULL(acc.accountname, \'\') AS account_name,
					gii.quantity AS qty, gii.line_note AS sku, gii.product_name AS product_name
			 FROM vtiger_goodsissue gi
			 INNER JOIN vtiger_goodsissue_items gii ON gii.issueid = gi.issueid
			 LEFT JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
			 LEFT JOIN vtiger_account acc ON acc.accountid = so.accountid
			 WHERE gi.deleted = 0
			   AND ' . self::skuMatchSql('gii', $productId, $sku, $name);
		$params = array_merge($params, self::skuMatchParams($productId, $sku, $name));
		if ($warehouseId !== '') {
			$sql .= ' AND gi.warehouse_id = ?';
			$params[] = $warehouseId;
		}
		if ($dateFrom !== '') {
			$sql .= ' AND COALESCE(NULLIF(TRIM(gi.issued_date), \'\'), DATE(gi.createdtime)) >= ?';
			$params[] = $dateFrom;
		}
		if ($dateTo !== '') {
			$sql .= ' AND COALESCE(NULLIF(TRIM(gi.issued_date), \'\'), DATE(gi.createdtime)) <= ?';
			$params[] = $dateTo;
		}
		$sql .= ' ORDER BY doc_date DESC, gi.issueid DESC';

		$rs = $db->pquery($sql, $params);
		$out = array();
		if (!$rs) {
			return $out;
		}
		while ($row = $db->fetchByAssoc($rs)) {
			$status = strtolower(trim((string) $row['doc_status']));
			if ($status === 'cancelled' || $status === 'canceled' || $status === 'cancelled_by_user' || $status === 'rejected') {
				continue;
			}
			$qty = (float) $row['qty'];
			if ($qty == 0.0) {
				continue;
			}
			$meta = self::decodeMeta(isset($row['mk_meta_json']) ? $row['mk_meta_json'] : '');
			$typeInfo = self::outboundTypeInfo($meta, (int) (isset($row['salesorder_id']) ? $row['salesorder_id'] : 0));
			$partner = self::decode((string) $row['destination']);
			if ($partner === '') {
				$partner = self::decode((string) $row['account_name']);
			}
			if ($partner === '' && !empty($meta['toWarehouseId'])) {
				$partner = 'Kho ' . trim((string) $meta['toWarehouseId']);
			}
			$docDate = trim((string) $row['doc_date']);
			$out[] = array(
				'sorttime' => self::sortTime($docDate, (int) $row['docid']),
				'docid' => (int) $row['docid'],
				'doc_code' => trim((string) $row['doc_code']),
				'doc_date' => $docDate,
				'direction' => 'out',
				'qty' => abs($qty),
				'partner' => $partner,
				'so_ref' => self::decode((string) $row['so_ref']),
				'so_status' => self::decode((string) $row['so_status']),
				'outbound_type' => $typeInfo['type'],
				'outbound_label' => $typeInfo['label'],
				'warehouse_id' => trim((string) $row['warehouse_id']),
				'url' => 'index.php?module=GoodsIssue&view=Detail&record=' . (int) $row['docid'] . '&app=INVENTORY',
			);
		}
		return $out;
	}

	protected static function decodeMeta($json) {
		$raw = trim((string) $json);
		if ($raw === '') {
			return array();
		}
		if (strpos($raw, '&') !== false) {
			$raw = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
		$decoded = json_decode($raw, true);
		return is_array($decoded) ? $decoded : array();
	}

	/**
	 * @return array{type:string,label:string}
	 */
	protected static function outboundTypeInfo(array $meta, $salesOrderId) {
		$type = isset($meta['outboundType']) ? strtolower(trim((string) $meta['outboundType'])) : '';
		$toWh = isset($meta['toWarehouseId']) ? trim((string) $meta['toWarehouseId']) : '';
		if ($type === '' || $type === 'internal') {
			if ($salesOrderId > 0) {
				$type = 'sale';
			} elseif ($toWh !== '') {
				$type = 'transfer';
			} else {
				$type = 'internal';
			}
		}
		$labels = array(
			'sale' => 'Xuất bán',
			'internal' => 'Xuất nội bộ',
			'transfer' => 'Chuyển kho',
			'scrap' => 'Xuất huỷ',
		);
		$label = isset($labels[$type]) ? $labels[$type] : 'Xuất kho';
		if ($type === 'transfer' && $toWh !== '') {
			$label .= ' → ' . $toWh;
		}
		return array('type' => $type, 'label' => $label);
	}

	protected static function sortTime($docDate, $docId) {
		$ts = $docDate !== '' ? strtotime($docDate) : 0;
		if (!$ts) {
			$ts = 0;
		}
		return sprintf('%014d-%010d', $ts, (int) $docId);
	}

	protected static function decode($value) {
		$value = trim((string) $value);
		if ($value === '') {
			return '';
		}
		return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}
