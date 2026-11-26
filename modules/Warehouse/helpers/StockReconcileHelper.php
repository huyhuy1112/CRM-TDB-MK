<?php
/**
 * Đối soát tồn kho sau khi import Excel.
 *
 * Mỗi lần import tạo 1 "batch" (đợt) ghi lại tồn trước/sau của từng SKU.
 * Bảng đối soát dựng trên snapshot đó:
 *
 *   Tồn đầu  = tồn hệ thống TRƯỚC đợt import
 *   Nhập     = lượng nhập cần có để cân bằng (= Tồn cuối − Tồn đầu + Xuất)
 *   Xuất     = số lượng xuất theo đơn bán ĐÃ GIAO (Delivered) trong kỳ
 *   Tồn cuối = tồn hệ thống SAU đợt import
 *
 * Luôn đảm bảo: Tồn đầu + Nhập − Xuất = Tồn cuối
 *
 * Kỳ tính xuất: từ batch ngay trước đợt đang xem → hiện tại.
 * Nếu chưa có batch nào trước → lấy 30 ngày gần nhất.
 */
class Warehouse_StockReconcile_Helper {

	const DEFAULT_PERIOD_DAYS = 30;

	/** Trạng thái đơn bán được coi là "đã giao". */
	const DELIVERED_STATUSES = array('Delivered', 'Đã giao', 'Hoàn thành', 'đã giao', 'hoàn thành');

	/* ------------------------------------------------------------------
	 * Schema
	 * ---------------------------------------------------------------- */

	public static function ensureSchema(PearDatabase $db) {
		$db->pquery(
			"CREATE TABLE IF NOT EXISTS vtiger_warehouse_stock_batch (
				batchid INT(19) NOT NULL,
				warehouse_id VARCHAR(20) NOT NULL,
				file_name VARCHAR(255) DEFAULT NULL,
				note VARCHAR(255) DEFAULT NULL,
				createdby INT(19) DEFAULT NULL,
				createdtime DATETIME DEFAULT NULL,
				PRIMARY KEY (batchid),
				KEY wh_stock_batch_idx (warehouse_id, createdtime)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			array()
		);
		$db->pquery(
			"CREATE TABLE IF NOT EXISTS vtiger_warehouse_stock_batch_item (
				itemid INT(19) NOT NULL AUTO_INCREMENT,
				batchid INT(19) NOT NULL,
				sku VARCHAR(64) DEFAULT NULL,
				product_name VARCHAR(255) DEFAULT NULL,
				productid INT(19) DEFAULT NULL,
				qty_before DECIMAL(25,8) NOT NULL DEFAULT 0,
				qty_after DECIMAL(25,8) NOT NULL DEFAULT 0,
				PRIMARY KEY (itemid),
				KEY wh_batch_item_idx (batchid),
				KEY wh_batch_item_sku_idx (sku)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			array()
		);
	}

	/* ------------------------------------------------------------------
	 * Batch
	 * ---------------------------------------------------------------- */

	protected static function allocateBatchId(PearDatabase $db) {
		$max = 0;
		$rs = $db->pquery('SELECT IFNULL(MAX(batchid), 0) AS m FROM vtiger_warehouse_stock_batch', array());
		if ($rs && $db->num_rows($rs) > 0) {
			$max = (int) $db->query_result($rs, 0, 'm');
		}
		$id = 0;
		try {
			$id = (int) $db->getUniqueID('vtiger_warehouse_stock_batch');
		} catch (Exception $ex) {
			$id = 0;
		}
		if ($id <= $max) {
			$id = $max + 1;
		}
		if ($id <= 0) {
			$id = 1;
		}
		return $id;
	}

	/**
	 * Tạo batch mới (đợt import).
	 * @return int batchid
	 */
	public static function createBatch(PearDatabase $db, $warehouseCode, $fileName = '', $note = '', $userId = 0) {
		self::ensureSchema($db);
		$batchId = self::allocateBatchId($db);
		$now = date('Y-m-d H:i:s');
		$db->pquery(
			'INSERT INTO vtiger_warehouse_stock_batch
			 (batchid, warehouse_id, file_name, note, createdby, createdtime)
			 VALUES (?,?,?,?,?,?)',
			array(
				$batchId,
				trim((string) $warehouseCode),
				trim((string) $fileName),
				trim((string) $note),
				(int) $userId,
				$now,
			)
		);
		return $batchId;
	}

	/**
	 * Lưu snapshot tồn trước/sau cho từng SKU của 1 batch.
	 * @param array $items list ['sku','name','productid','qty_before','qty_after']
	 */
	public static function saveBatchItems(PearDatabase $db, $batchId, array $items) {
		self::ensureSchema($db);
		if (!$items) {
			return 0;
		}
		$n = 0;
		foreach ($items as $item) {
			$sku = trim((string) (isset($item['sku']) ? $item['sku'] : ''));
			if ($sku === '') {
				continue;
			}
			$db->pquery(
				'INSERT INTO vtiger_warehouse_stock_batch_item
				 (batchid, sku, product_name, productid, qty_before, qty_after)
				 VALUES (?,?,?,?,?,?)',
				array(
					(int) $batchId,
					$sku,
					isset($item['name']) ? (string) $item['name'] : '',
					isset($item['productid']) ? (int) $item['productid'] : 0,
					isset($item['qty_before']) ? (float) $item['qty_before'] : 0.0,
					isset($item['qty_after']) ? (float) $item['qty_after'] : 0.0,
				)
			);
			$n++;
		}
		return $n;
	}

	/**
	 * Danh sách batch của 1 kho (mới nhất trước).
	 *
	 * Mỗi batch = 1 lần import file Excel tồn kho. Bổ sung số liệu tổng hợp
	 * (số mã hàng, tổng tồn trước/sau) + tên người import để hiển thị
	 * "Lịch sử import" trong modal Đối soát.
	 *
	 * @return array
	 */
	public static function listBatches(PearDatabase $db, $warehouseCode, $limit = 20) {
		self::ensureSchema($db);
		$rs = $db->pquery(
			'SELECT b.batchid, b.warehouse_id, b.file_name, b.note, b.createdby, b.createdtime,
					COUNT(i.itemid) AS rows_count,
					IFNULL(SUM(i.qty_before), 0) AS qty_before_total,
					IFNULL(SUM(i.qty_after), 0) AS qty_after_total
			 FROM vtiger_warehouse_stock_batch b
			 LEFT JOIN vtiger_warehouse_stock_batch_item i ON i.batchid = b.batchid
			 WHERE b.warehouse_id = ?
			 GROUP BY b.batchid, b.warehouse_id, b.file_name, b.note, b.createdby, b.createdtime
			 ORDER BY b.createdtime DESC, b.batchid DESC
			 LIMIT ' . max(1, (int) $limit),
			array(trim((string) $warehouseCode))
		);
		$out = array();
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$out[] = array(
				'batchid' => (int) $row['batchid'],
				'warehouse_id' => (string) $row['warehouse_id'],
				'file_name' => (string) $row['file_name'],
				'note' => (string) $row['note'],
				'createdby' => (int) $row['createdby'],
				'created_by_name' => self::userDisplayName($db, (int) $row['createdby']),
				'created_at' => (string) $row['createdtime'],
				'rows_count' => (int) $row['rows_count'],
				'qty_before_total' => round((float) $row['qty_before_total'], 3),
				'qty_after_total' => round((float) $row['qty_after_total'], 3),
			);
		}
		return $out;
	}

	/**
	 * Tên hiển thị của user (First + Last), fallback về user_name.
	 */
	protected static function userDisplayName(PearDatabase $db, $userId) {
		$uid = (int) $userId;
		if ($uid <= 0) {
			return '';
		}
		static $cache = array();
		if (isset($cache[$uid])) {
			return $cache[$uid];
		}
		$name = '';
		try {
			$rs = $db->pquery(
				'SELECT first_name, last_name, user_name FROM vtiger_users WHERE id = ? LIMIT 1',
				array($uid)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$row = $db->query_result_rowdata($rs, 0);
				$parts = array();
				if (trim((string) $row['first_name']) !== '') {
					$parts[] = trim((string) $row['first_name']);
				}
				if (trim((string) $row['last_name']) !== '') {
					$parts[] = trim((string) $row['last_name']);
				}
				$name = $parts ? implode(' ', $parts) : trim((string) $row['user_name']);
			}
		} catch (Exception $ex) {
			$name = '';
		}
		$cache[$uid] = $name;
		return $name;
	}

	/**
	 * Batch ngay trước batchId (dùng làm mốc thời gian kỳ đối soát).
	 * @return array|null
	 */
	public static function findPreviousBatch(PearDatabase $db, $warehouseCode, $batchId) {
		self::ensureSchema($db);
		$rs = $db->pquery(
			'SELECT batchid, createdtime FROM vtiger_warehouse_stock_batch
			 WHERE warehouse_id = ? AND batchid <> ?
			 ORDER BY createdtime DESC, batchid DESC
			 LIMIT 1',
			array(trim((string) $warehouseCode), (int) $batchId)
		);
		if ($rs && $db->num_rows($rs) > 0) {
			$row = $db->query_result_rowdata($rs, 0);
			return array(
				'batchid' => (int) $row['batchid'],
				'created_at' => (string) $row['createdtime'],
			);
		}
		return null;
	}

	/* ------------------------------------------------------------------
	 * Snapshot tồn theo SKU
	 * ---------------------------------------------------------------- */

	/**
	 * Tổng tồn theo SKU của 1 kho (key = SKU viết thường).
	 * @return array<string,array{qty:float,name:string,productid:int}>
	 */
	public static function snapshotBySku(PearDatabase $db, $warehouseCode) {
		$rs = $db->pquery(
			'SELECT product_key, productid, product_name, quantity
			 FROM vtiger_warehouse_stock
			 WHERE warehouse_id = ?',
			array(trim((string) $warehouseCode))
		);
		$out = array();
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$sku = self::skuFromProductKey(isset($row['product_key']) ? $row['product_key'] : '');
			if ($sku === '') {
				continue;
			}
			$pid = (int) (isset($row['productid']) ? $row['productid'] : 0);
			$qty = (float) (isset($row['quantity']) ? $row['quantity'] : 0);
			if (!isset($out[$sku])) {
				$out[$sku] = array(
					'qty' => 0.0,
					'name' => (string) (isset($row['product_name']) ? $row['product_name'] : ''),
					'productid' => $pid,
				);
			}
			$out[$sku]['qty'] += $qty;
			if ($out[$sku]['productid'] <= 0 && $pid > 0) {
				$out[$sku]['productid'] = $pid;
			}
		}
		return $out;
	}

	/**
	 * SKU nằm ở phần "warehouse|sku|lot" của product_key.
	 */
	public static function skuFromProductKey($productKey) {
		$key = trim((string) $productKey);
		if ($key === '') {
			return '';
		}
		if (strpos($key, '|') !== false) {
			$parts = explode('|', $key);
			return isset($parts[1]) ? trim((string) $parts[1]) : '';
		}
		return '';
	}

	/* ------------------------------------------------------------------
	 * Xuất theo đơn bán đã giao
	 * ---------------------------------------------------------------- */

	/**
	 * Số lượng xuất theo SKU từ đơn bán đã giao trong khoảng [from, to].
	 * @param string $from 'Y-m-d'
	 * @param string $to   'Y-m-d'
	 * @return array<string,float> key = SKU
	 */
	public static function deliveredOutboundBySku(PearDatabase $db, $warehouseCode, $from, $to) {
		$out = array();
		$sql =
			'SELECT gii.productid, gii.product_name, SUM(gii.quantity) AS qty
			 FROM vtiger_goodsissue_items gii
			 INNER JOIN vtiger_goodsissue gi ON gi.issueid = gii.issueid AND gi.deleted = 0
			 INNER JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE gi.salesorder_id IS NOT NULL AND gi.salesorder_id > 0
			   AND gi.issued_date >= ? AND gi.issued_date <= ?
			   AND (gi.warehouse_id = ? OR gi.warehouse_id IS NULL OR gi.warehouse_id = \'\')
			   AND LOWER(TRIM(IFNULL(so.sostatus, \'\'))) IN (?, ?, ?, ?, ?)';
		$params = array(
			$from,
			$to,
			trim((string) $warehouseCode),
		);
		foreach (self::DELIVERED_STATUSES as $st) {
			$params[] = mb_strtolower((string) $st);
		}
		$rs = $db->pquery($sql, $params);
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$pid = (int) (isset($row['productid']) ? $row['productid'] : 0);
			if ($pid <= 0) {
				continue;
			}
			$sku = self::skuForProductId($db, $pid);
			if ($sku === '') {
				continue;
			}
			$qty = (float) (isset($row['qty']) ? $row['qty'] : 0);
			if (!isset($out[$sku])) {
				$out[$sku] = 0.0;
			}
			$out[$sku] += $qty;
		}
		return $out;
	}

	/** SKU của 1 product id (cache trong request). */
	protected static $skuCache = array();

	public static function skuForProductId(PearDatabase $db, $productId) {
		$pid = (int) $productId;
		if ($pid <= 0) {
			return '';
		}
		if (isset(self::$skuCache[$pid])) {
			return self::$skuCache[$pid];
		}
		$rs = $db->pquery(
			'SELECT sku FROM vtiger_productsservices WHERE productsservicesid = ? LIMIT 1',
			array($pid)
		);
		$sku = '';
		if ($rs && $db->num_rows($rs) > 0) {
			$sku = trim((string) $db->query_result($rs, 0, 'sku'));
		}
		self::$skuCache[$pid] = $sku;
		return $sku;
	}

	/* ------------------------------------------------------------------
	 * Bảng đối soát
	 * ---------------------------------------------------------------- */

	/**
	 * Map 4 số đối soát theo SKU cho 1 kho (dùng để đưa cột ra bảng tồn).
	 *
	 * Key = SKU viết thường (mb_strtolower, giữ đúng chữ tiếng Việt).
	 * Value = array('qty_before','qty_in','qty_out','qty_after').
	 *
	 * @param PearDatabase $db
	 * @param string $warehouseCode
	 * @param int $batchId (0 = đợt import mới nhất)
	 * @return array<string,array>
	 */
	public static function reconBySku(PearDatabase $db, $warehouseCode, $batchId = 0) {
		$recon = self::buildReconciliation($db, $warehouseCode, $batchId);
		$out = array();
		if (empty($recon['rows']) || !is_array($recon['rows'])) {
			return $out;
		}
		foreach ($recon['rows'] as $row) {
			$key = self::skuKey(isset($row['sku']) ? $row['sku'] : '');
			if ($key === '') {
				continue;
			}
			$out[$key] = array(
				'qty_before' => (float) $row['qty_before'],
				'qty_in' => (float) $row['qty_in'],
				'qty_out' => (float) $row['qty_out'],
				'qty_after' => (float) $row['qty_after'],
			);
		}
		return $out;
	}

	/**
	 * Dựng bảng đối soát cho 1 batch.
	 *
	 * @param string $warehouseCode
	 * @param int $batchId  (0 = batch mới nhất)
	 * @return array
	 */
	public static function buildReconciliation(PearDatabase $db, $warehouseCode, $batchId = 0) {
		self::ensureSchema($db);
		$warehouseCode = trim((string) $warehouseCode);

		$batches = self::listBatches($db, $warehouseCode, 50);
		if (!$batches) {
			return array(
				'success' => true,
				'message' => 'Kho này chưa có đợt import nào để đối soát. Hãy import tồn kho trước.',
				'rows' => array(),
				'batches' => array(),
			);
		}

		$batch = null;
		if ((int) $batchId > 0) {
			foreach ($batches as $b) {
				if ((int) $b['batchid'] === (int) $batchId) {
					$batch = $b;
					break;
				}
			}
		}
		if ($batch === null) {
			$batch = $batches[0];
		}

		// Kỳ: batch ngay trước → hiện tại (batch đầu → 30 ngày trước).
		$prev = self::findPreviousBatch($db, $warehouseCode, $batch['batchid']);
		if ($prev && $prev['created_at'] !== '') {
			$periodFrom = substr($prev['created_at'], 0, 10);
		} else {
			$periodFrom = date('Y-m-d', strtotime('-' . self::DEFAULT_PERIOD_DAYS . ' days'));
		}
		$periodTo = date('Y-m-d');

		// Items của batch.
		$rs = $db->pquery(
			'SELECT sku, product_name, productid, qty_before, qty_after
			 FROM vtiger_warehouse_stock_batch_item
			 WHERE batchid = ?
			 ORDER BY sku ASC',
			array((int) $batch['batchid'])
		);
		$items = array();
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$sku = trim((string) (isset($row['sku']) ? $row['sku'] : ''));
			if ($sku === '') {
				continue;
			}
			$items[] = array(
				'sku' => $sku,
				'name' => (string) (isset($row['product_name']) ? $row['product_name'] : ''),
				'productid' => (int) (isset($row['productid']) ? $row['productid'] : 0),
				'qty_before' => (float) (isset($row['qty_before']) ? $row['qty_before'] : 0),
				'qty_after' => (float) (isset($row['qty_after']) ? $row['qty_after'] : 0),
			);
		}

		$outbound = self::deliveredOutboundBySku($db, $warehouseCode, $periodFrom, $periodTo);

		$rows = array();
		foreach ($items as $item) {
			$sku = $item['sku'];
			$out = isset($outbound[$sku]) ? (float) $outbound[$sku] : 0.0;
			$qtyBefore = $item['qty_before'];
			$qtyAfter = $item['qty_after'];
			// Nhập = lượng cần thêm để Tồn đầu + Nhập − Xuất = Tồn cuối.
			$inbound = $qtyAfter - $qtyBefore + $out;
			$rows[] = array(
				'sku' => $sku,
				'name' => $item['name'],
				'qty_before' => round($qtyBefore, 3),
				'qty_in' => round($inbound, 3),
				'qty_out' => round($out, 3),
				'qty_after' => round($qtyAfter, 3),
				'diff' => round($qtyAfter - $qtyBefore, 3),
			);
		}

		// SKU bị bỏ qua (không có trong Hàng hoá) → ẩn khỏi bảng đối soát.
		$knownSkus = self::catalogSkus($db);
		$hidden = array();
		$visible = array();
		foreach ($rows as $row) {
			if (isset($knownSkus[self::skuKey($row['sku'])])) {
				$visible[] = $row;
			} else {
				$hidden[] = $row;
			}
		}

		return array(
			'success' => true,
			'warehouse_id' => $warehouseCode,
			'batchid' => (int) $batch['batchid'],
			'batch_at' => $batch['created_at'],
			'batch_file' => $batch['file_name'],
			'period_from' => $periodFrom,
			'period_to' => $periodTo,
			'rows' => $visible,
			'hidden_count' => count($hidden),
			'batches' => $batches,
			'summary' => array(
				'rows' => count($visible),
				'qty_before' => round(self::sumField($visible, 'qty_before'), 3),
				'qty_in' => round(self::sumField($visible, 'qty_in'), 3),
				'qty_out' => round(self::sumField($visible, 'qty_out'), 3),
				'qty_after' => round(self::sumField($visible, 'qty_after'), 3),
			),
		);
	}

	protected static function sumField(array $rows, $field) {
		$sum = 0.0;
		foreach ($rows as $row) {
			$sum += isset($row[$field]) ? (float) $row[$field] : 0.0;
		}
		return $sum;
	}

	/**
	 * Danh sách SKU đang tồn tại trong Hàng hoá (key = SKU viết thường).
	 * @return array<string,bool>
	 */
	public static function catalogSkus(PearDatabase $db) {
		$out = array();
		$rs = $db->pquery(
			'SELECT ps.sku FROM vtiger_productsservices ps
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = ps.productsservicesid AND ce.deleted = 0
			 WHERE IFNULL(ps.sku, \'\') <> \'\'',
			array()
		);
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$sku = trim((string) (isset($row['sku']) ? $row['sku'] : ''));
			if ($sku === '') {
				continue;
			}
			$out[self::skuKey($sku)] = true;
		}
		return $out;
	}

	/**
	 * Key so khớp SKU (không phân biệt hoa/thường, giữ đúng chữ tiếng Việt).
	 * Dùng mb_strtolower để hạ được chữ Đ/đ (strtolower không xử lý UTF-8).
	 */
	public static function skuKey($sku) {
		return mb_strtolower(trim((string) $sku), 'UTF-8');
	}
}
