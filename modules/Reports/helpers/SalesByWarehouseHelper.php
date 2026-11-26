<?php
/*+***********************************************************************************
 * Báo cáo doanh thu theo kho xuất → tab BCBH_Kho
 *
 * Nguồn: vtiger_goodsissue (phiếu xuất) + vtiger_goodsissue_items (dòng hàng)
 *       + vtiger_salesorder (đơn bán) + vtiger_account (khách)
 * Chỉ tính phiếu xuất bán (outboundType = sale) hoặc có salesorder_id.
 *
 * Khoá upsert: Kho | Ngày | Mã hàng
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Reports/models/SalesReportData.php';

class Reports_SalesByWarehouse_Helper {

	const CODE = 'sales_by_warehouse';
	const TAB = 'BCBH_Kho';

	public static function headers() {
		return array(
			'Kho', 'Mã kho', 'Ngày', 'Tháng',
			'SL bán', 'Giá trị niêm yết', 'Doanh thu', 'Doanh thu thuần',
			'Số hoá đơn', 'Số khách',
			'Mã hoá đơn', 'Mã hàng', 'Tên hàng', 'Đơn vị tính',
			'SL chi tiết', 'Giá trị chi tiết', 'Doanh thu chi tiết',
			'Nhân viên', 'Khách hàng', 'Loại xuất',
		);
	}

	public static function build(PearDatabase $db, $from = '', $to = '') {
		$range = Reports_SalesReportData_Model::resolveRange($from, $to);
		$warehouses = Reports_SalesReportData_Model::fetchWarehouses($db);

		$params = array();
		$sql = 'SELECT gi.issueid, gi.code, gi.issued_date, gi.createdtime, gi.status,
					gi.warehouse_id, gi.salesorder_id, gi.destination, gi.mk_meta_json,
					IFNULL(so.salesorder_no, \'\') AS so_no,
					IFNULL(so.accountid, 0) AS accountid,
					IFNULL(so.contactid, 0) AS contactid,
					IFNULL(so.customerno, \'\') AS customerno,
					IFNULL(so.sostatus, \'\') AS so_status,
					IFNULL(acc.accountname, \'\') AS account_name,
					IFNULL(acc.account_no, \'\') AS account_no,
					IFNULL(cd.firstname, \'\') AS contact_first,
					IFNULL(cd.lastname, \'\') AS contact_last,
					IFNULL(NULLIF(ce.smcreatorid, 0), ce.smownerid) AS owner_id
				FROM vtiger_goodsissue gi
				INNER JOIN vtiger_crmentity ce ON ce.crmid = gi.issueid AND ce.deleted = 0
				LEFT JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
				LEFT JOIN vtiger_account acc ON acc.accountid = so.accountid
				LEFT JOIN vtiger_contactdetails cd ON cd.contactid = so.contactid
				WHERE gi.deleted = 0
				  AND gi.status NOT IN (\'cancelled\', \'canceled\', \'rejected\')';
		if ($range['from'] !== '') {
			$sql .= ' AND IFNULL(NULLIF(TRIM(gi.issued_date), \'\'), DATE(gi.createdtime)) >= ?';
			$params[] = $range['from'];
		}
		if ($range['to'] !== '') {
			$sql .= ' AND IFNULL(NULLIF(TRIM(gi.issued_date), \'\'), DATE(gi.createdtime)) <= ?';
			$params[] = $range['to'];
		}
		$sql .= ' ORDER BY gi.issued_date ASC, gi.issueid ASC';

		$rs = $db->pquery($sql, $params);
		$issues = array();
		if ($rs) {
			$count = $db->num_rows($rs);
			for ($i = 0; $i < $count; $i++) {
				$issues[] = $db->fetchByAssoc($rs);
			}
		}
		if (!$issues) {
			return array('headers' => self::headers(), 'rows' => array(), 'keyColumns' => array(0, 2, 11));
		}

		$issueIds = array();
		$accountIds = array();
		$contactIds = array();
		$userIds = array();
		foreach ($issues as $gi) {
			$issueIds[] = (int)$gi['issueid'];
			if ((int)$gi['accountid'] > 0) {
				$accountIds[] = (int)$gi['accountid'];
			}
			if ((int)$gi['contactid'] > 0) {
				$contactIds[] = (int)$gi['contactid'];
			}
			if ((int)$gi['owner_id'] > 0) {
				$userIds[] = (int)$gi['owner_id'];
			}
		}
		$items = self::fetchIssueItems($db, $issueIds);
		$productIds = array();
		foreach ($items as $ls) {
			foreach ($ls as $ln) {
				$productIds[] = (int)$ln['productid'];
			}
		}
		$products = Reports_SalesReportData_Model::fetchProducts($db, array_values(array_unique($productIds)));
		$customers = Reports_SalesReportData_Model::fetchCustomers(
			$db,
			array_values(array_unique($accountIds)),
			array_values(array_unique($contactIds))
		);
		$users = Reports_SalesReportData_Model::fetchUsers($db, array_values(array_unique($userIds)));

		$rows = array();
		foreach ($issues as $gi) {
			$issueId = (int)$gi['issueid'];
			$issueItems = isset($items[$issueId]) ? $items[$issueId] : array();
			if (!$issueItems) {
				continue;
			}
			$whCode = trim((string)$gi['warehouse_id']);
			$whName = isset($warehouses[$whCode]) ? $warehouses[$whCode] : $whCode;
			$docDate = trim((string)$gi['issued_date']);
			if ($docDate === '') {
				$docDate = substr((string)$gi['createdtime'], 0, 10);
			}
			$outboundType = self::outboundType($gi);
			$customerName = trim((string)$gi['account_name']);
			if ($customerName === '') {
				$customerName = trim((string)$gi['contact_first'] . ' ' . (string)$gi['contact_last']);
			}
			if ($customerName === '') {
				$customerName = trim((string)$gi['destination']);
			}
			if ($customerName === '') {
				$customerName = 'Khách lẻ';
			}
			$staff = isset($users[(int)$gi['owner_id']]) ? $users[(int)$gi['owner_id']] : '';
			$docNo = trim((string)$gi['code']);
			if ($docNo === '') {
				$docNo = 'GIN-' . $issueId;
			}

			// Gom theo mã hàng trong 1 phiếu xuất.
			$byProduct = array();
			$order = array();
			foreach ($issueItems as $ln) {
				$pid = (int)$ln['productid'];
				$sku = self::skuOf($ln, $products);
				// Khoá theo SKU (không phải productid) vì nhiều dòng có productid rỗng.
				$key = $sku !== '' ? $sku : ('ROW-' . (int)$ln['itemid']);
				if (!isset($byProduct[$key])) {
					$byProduct[$key] = array(
						'pid' => $pid,
						'sku' => $sku,
						'itemName' => trim((string)($ln['product_name'] ?? '')),
						'qty' => 0.0, 'listValue' => 0.0, 'revenue' => 0.0,
					);
					$order[] = $key;
				}
				$qty = (float)($ln['quantity'] ?? 0);
				$price = (float)($ln['unit_price'] ?? 0);
				$byProduct[$key]['qty'] += $qty;
				$byProduct[$key]['listValue'] += $qty * $price;
				$byProduct[$key]['revenue'] += $qty * $price;
			}

			$dayQty = 0.0;
			$dayValue = 0.0;
			$dayRevenue = 0.0;
			foreach ($byProduct as $agg) {
				$dayQty += $agg['qty'];
				$dayValue += $agg['listValue'];
				$dayRevenue += $agg['revenue'];
			}

			foreach ($order as $key) {
				$agg = $byProduct[$key];
				$pid = $agg['pid'];
				$prod = isset($products[$pid]) ? $products[$pid] : array(
					'sku' => '', 'name' => '', 'group' => '', 'brand' => '', 'unit' => '', 'type' => '',
				);
				$sku = $agg['sku'];
				if ($sku === '') {
					$sku = 'PID-' . $pid;
				}
				$name = trim((string)$prod['name']);
				if ($name === '') {
					$name = trim((string)$agg['itemName']);
				}
				$ts = strtotime($docDate . ' 12:00:00');
				$rows[] = array(
					$whName,
					$whCode,
					$docDate,
					$ts ? date('m/Y', $ts) : '',
					$dayQty,
					$dayValue,
					$dayRevenue,
					$dayRevenue,
					1,
					1,
					$docNo,
					$sku,
					$prod['name'],
					$prod['unit'],
					$agg['qty'],
					$agg['listValue'],
					$agg['revenue'],
					$staff,
					$customerName,
					$outboundType,
				);
			}
		}

		return array(
			'headers' => self::headers(),
			'rows' => $rows,
			// Khoá = Mã kho | Ngày | Mã hàng (dùng mã kho để 2 kho trùng tên không đụng nhau).
			'keyColumns' => array(1, 2, 11),
		);
	}

	protected static function fetchIssueItems(PearDatabase $db, array $issueIds) {
		$out = array();
		if (!$issueIds) {
			return $out;
		}
		$in = implode(',', array_map('intval', $issueIds));
		$sql = 'SELECT itemid, issueid, productid, product_name, product_type, quantity, unit_price,
					discount_percent, line_note
				FROM vtiger_goodsissue_items WHERE issueid IN (' . $in . ')';
		$rs = $db->pquery($sql);
		if (!$rs) {
			return $out;
		}
		$count = $db->num_rows($rs);
		for ($i = 0; $i < $count; $i++) {
			$row = $db->fetchByAssoc($rs);
			$id = (int)$row['issueid'];
			if (!isset($out[$id])) {
				$out[$id] = array();
			}
			$out[$id][] = $row;
		}
		return $out;
	}

	/**
	 * Mã hàng của 1 dòng phiếu xuất.
	 * Ưu tiên: SKU trong catalog → line_note (mã hàng nhập tay) → tên hàng.
	 */
	protected static function skuOf(array $ln, array $products) {
		$pid = (int)($ln['productid'] ?? 0);
		if ($pid > 0 && isset($products[$pid])) {
			$sku = trim($products[$pid]['sku']);
			if ($sku !== '') {
				return $sku;
			}
		}
		$note = trim((string)($ln['line_note'] ?? ''));
		if ($note !== '' && $note !== '0') {
			return $note;
		}
		$name = trim((string)($ln['product_name'] ?? ''));
		if ($name !== '') {
			return 'NAME-' . $name;
		}
		return '';
	}

	/** Loại xuất (sale / internal / transfer / scrap). */
	protected static function outboundType(array $gi) {
		$raw = (string)($gi['mk_meta_json'] ?? '');
		if ($raw !== '') {
			if (strpos($raw, '&') !== false) {
				$raw = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			}
			$meta = json_decode($raw, true);
			if (is_array($meta) && !empty($meta['outboundType'])) {
				return (string)$meta['outboundType'];
			}
		}
		if ((int)$gi['salesorder_id'] > 0) {
			return 'sale';
		}
		return 'internal';
	}
}
