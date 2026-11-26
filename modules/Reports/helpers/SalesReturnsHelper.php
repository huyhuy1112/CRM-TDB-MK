<?php
/*+***********************************************************************************
 * Báo cáo hàng trả / phiếu huỷ → tab HangTra
 *
 * Nguồn: vtiger_goodsissue (status = cancelled) + vtiger_goodsissue_items
 *       + phiếu xuất nội bộ loại "scrap" (xuất huỷ)
 * Khoá upsert: Phiếu | Mã hàng
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Reports/models/SalesReportData.php';

class Reports_SalesReturns_Helper {

	const CODE = 'sales_returns';
	const TAB = 'HangTra';

	public static function headers() {
		return array(
			'Mã phiếu', 'Loại', 'Ngày', 'Kho', 'Trạng thái',
			'Mã hàng', 'Tên hàng', 'Đơn vị tính', 'SL', 'Giá trị',
			'Mã hoá đơn/đơn', 'Khách hàng', 'Nhân viên', 'Lý do', 'Ghi chú',
		);
	}

	public static function build(PearDatabase $db, $from = '', $to = '') {
		$range = Reports_SalesReportData_Model::resolveRange($from, $to);
		$warehouses = Reports_SalesReportData_Model::fetchWarehouses($db);

		$params = array();
		// LƯU Ý: phiếu xuất bị huỷ bị đánh dấu deleted = 1 ở vtiger_crmentity
		// (giữ lại lịch sử để đối chiếu) → phải LEFT JOIN crmentity, không lọc deleted.
		$sql = 'SELECT gi.issueid, gi.code, gi.issued_date, gi.createdtime, gi.status,
					gi.warehouse_id, gi.salesorder_id, gi.destination, gi.note, gi.mk_meta_json,
					IFNULL(so.salesorder_no, \'\') AS so_no,
					IFNULL(so.accountid, 0) AS accountid,
					IFNULL(so.contactid, 0) AS contactid,
					IFNULL(so.customerno, \'\') AS customerno,
					IFNULL(acc.accountname, \'\') AS account_name,
					IFNULL(cd.firstname, \'\') AS contact_first,
					IFNULL(cd.lastname, \'\') AS contact_last,
					IFNULL(NULLIF(ce.smcreatorid, 0), ce.smownerid) AS owner_id
				FROM vtiger_goodsissue gi
				LEFT JOIN vtiger_crmentity ce ON ce.crmid = gi.issueid
				LEFT JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
				LEFT JOIN vtiger_account acc ON acc.accountid = so.accountid
				LEFT JOIN vtiger_contactdetails cd ON cd.contactid = so.contactid
				WHERE gi.deleted = 0
				  AND (gi.status IN (\'cancelled\', \'canceled\')
				       OR gi.mk_meta_json LIKE \'%scrap%\')';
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
			return array('headers' => self::headers(), 'rows' => array(), 'keyColumns' => array(0, 5));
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
			$docNo = trim((string)$gi['code']);
			if ($docNo === '') {
				$docNo = 'GIN-' . $issueId;
			}
			$status = trim((string)$gi['status']);
			$outboundType = self::outboundType($gi);
			$isCancelled = in_array(strtolower($status), array('cancelled', 'canceled'), true);
			$typeLabel = $isCancelled
				? 'Phiếu xuất bị huỷ'
				: 'Xuất huỷ (' . $outboundType . ')';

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
			$refNo = trim((string)$gi['so_no']);
			if ($refNo === '') {
				$refNo = '';
			}
			$reason = $isCancelled ? 'Huỷ phiếu xuất' : 'Xuất huỷ ' . $outboundType;

			foreach ($issueItems as $ln) {
				$pid = (int)$ln['productid'];
				$prod = isset($products[$pid]) ? $products[$pid] : array(
					'sku' => '', 'name' => '', 'group' => '', 'brand' => '', 'unit' => '', 'type' => '',
				);
				$sku = trim($prod['sku']);
				if ($sku === '') {
					// line_note chính là mã hàng khi phiếu xuất không gắn productid.
					$note = trim((string)($ln['line_note'] ?? ''));
					if ($note !== '' && $note !== '0') {
						$sku = $note;
					}
				}
				if ($sku === '') {
					$sku = 'PID-' . $pid;
				}
				$name = trim($prod['name']);
				if ($name === '') {
					$name = trim((string)($ln['product_name'] ?? ''));
				}
				$qty = (float)($ln['quantity'] ?? 0);
				$value = $qty * (float)($ln['unit_price'] ?? 0);

				$rows[] = array(
					$docNo,
					$typeLabel,
					$docDate,
					$whName,
					$status,
					$sku,
					$name,
					$prod['unit'],
					$qty,
					$value,
					$refNo,
					$customerName,
					$staff,
					$reason,
					trim((string)$gi['note']),
				);
			}
		}

		return array(
			'headers' => self::headers(),
			'rows' => $rows,
			'keyColumns' => array(0, 5),
		);
	}

	protected static function fetchIssueItems(PearDatabase $db, array $issueIds) {
		$out = array();
		if (!$issueIds) {
			return $out;
		}
		$in = implode(',', array_map('intval', $issueIds));
		$sql = 'SELECT itemid, issueid, productid, product_name, product_type, quantity, unit_price,
					line_note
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
		return 'internal';
	}
}
