<?php
/*+***********************************************************************************
 * Truy vấn nguồn dữ liệu dùng chung cho các báo cáo bán hàng đẩy lên Google Sheets.
 *
 * Nguồn: vtiger_invoice (hoá đơn) + vtiger_inventoryproductrel (dòng hoá đơn)
 *       + vtiger_productsservices / vtiger_products (catalog)
 *       + vtiger_contactdetails / vtiger_account (khách)
 *       + vtiger_users (nhân viên)
 *
 * @date 2026-11-20
 *************************************************************************************/

class Reports_SalesReportData_Model {

	/**
	 * Chuẩn hoá khoảng ngày (yyyy-mm-dd). Rỗng → không lọc.
	 */
	public static function normDate($value) {
		$raw = trim((string)$value);
		if ($raw === '') {
			return '';
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
			return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
		}
		if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $raw, $m)) {
			return sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
		}
		return '';
	}

	/**
	 * Khoảng ngày mặc định = tháng hiện tại.
	 * @return array{from:string,to:string}
	 */
	public static function defaultRange() {
		$from = date('Y-m-01');
		$to = date('Y-m-t');
		return array('from' => $from, 'to' => $to);
	}

	/**
	 * Chuẩn hoá khoảng ngày đầu vào (fallback về tháng hiện tại nếu thiếu/sai).
	 * @return array{from:string,to:string}
	 */
	public static function resolveRange($from, $to) {
		$f = self::normDate($from);
		$t = self::normDate($to);
		$def = self::defaultRange();
		if ($f === '') {
			$f = $def['from'];
		}
		if ($t === '') {
			$t = $def['to'];
		}
		if ($f > $t) {
			$swap = $f;
			$f = $t;
			$t = $swap;
		}
		return array('from' => $f, 'to' => $t);
	}

	/**
	 * Lấy danh sách hoá đơn (chỉ bản ghi chưa xoá) trong khoảng ngày.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function fetchInvoices(PearDatabase $db, $from, $to) {
		$params = array();
		$sql = 'SELECT i.invoiceid, i.invoice_no, i.invoicedate, i.duedate, i.subtotal, i.total,
					i.discount_amount, i.received, i.balance, i.accountid, i.contactid,
					i.customerno, i.salesorderid, i.invoicestatus, i.buyer_name, i.mk_customer_phone,
					IFNULL(NULLIF(ce.smcreatorid, 0), ce.smownerid) AS owner_id, ce.createdtime
				FROM vtiger_invoice i
				INNER JOIN vtiger_crmentity ce ON ce.crmid = i.invoiceid AND ce.deleted = 0
				WHERE 1 = 1';
		if ($from !== '') {
			$sql .= ' AND IFNULL(NULLIF(TRIM(i.invoicedate), \'\'), DATE(ce.createdtime)) >= ?';
			$params[] = $from;
		}
		if ($to !== '') {
			$sql .= ' AND IFNULL(NULLIF(TRIM(i.invoicedate), \'\'), DATE(ce.createdtime)) <= ?';
			$params[] = $to;
		}
		$sql .= ' ORDER BY i.invoicedate ASC, i.invoiceid ASC';

		$rs = $db->pquery($sql, $params);
		$out = array();
		if (!$rs) {
			return $out;
		}
		$count = $db->num_rows($rs);
		for ($i = 0; $i < $count; $i++) {
			$row = $db->fetchByAssoc($rs);
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Map invoiceid → các dòng hoá đơn (assoc).
	 *
	 * @param array $invoiceIds
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	public static function fetchInvoiceLines(PearDatabase $db, array $invoiceIds) {
		$out = array();
		if (!$invoiceIds) {
			return $out;
		}
		$in = implode(',', array_map('intval', $invoiceIds));
		$sql = 'SELECT r.id AS invoiceid, r.productid, r.quantity, r.listprice,
					r.discount_percent, r.discount_amount, r.comment, r.lineitem_id
			 FROM vtiger_inventoryproductrel r
				WHERE r.id IN (' . $in . ')
				ORDER BY r.id ASC, r.sequence_no ASC';
		$rs = $db->pquery($sql);
		if (!$rs) {
			return $out;
		}
		$count = $db->num_rows($rs);
		for ($i = 0; $i < $count; $i++) {
			$row = $db->fetchByAssoc($rs);
			$id = (int)$row['invoiceid'];
			if (!isset($out[$id])) {
				$out[$id] = array();
			}
			$out[$id][] = $row;
		}
		return $out;
	}

	/**
	 * Map productid → thông tin catalog (sku, tên, nhóm hàng, thương hiệu, ĐVT).
	 *
	 * @param array $productIds
	 * @return array<int,array<string,mixed>>
	 */
	public static function fetchProducts(PearDatabase $db, array $productIds) {
		$out = array();
		if (!$productIds) {
			return $out;
		}
		$in = implode(',', array_map('intval', $productIds));
		// productsservices (catalog chính của CRM này)
		$sql = 'SELECT productsservicesid AS pid, sku, productsservicesname AS name,
					product_group, brand, unit, item_type
			 FROM vtiger_productsservices
				WHERE productsservicesid IN (' . $in . ')';
		$rs = $db->pquery($sql);
		if ($rs) {
			$count = $db->num_rows($rs);
			for ($i = 0; $i < $count; $i++) {
				$row = $db->fetchByAssoc($rs);
				$out[(int)$row['pid']] = array(
					'sku' => (string)($row['sku'] ?? ''),
					'name' => (string)($row['name'] ?? ''),
					'group' => (string)($row['product_group'] ?? ''),
					'brand' => (string)($row['brand'] ?? ''),
					'unit' => (string)($row['unit'] ?? ''),
					'type' => (string)($row['item_type'] ?? ''),
				);
			}
		}
		// products (catalog cũ) — chỉ dùng cho pid chưa có trong productsservices
		$missing = array();
		foreach ($productIds as $pid) {
			if (!isset($out[(int)$pid])) {
				$missing[] = (int)$pid;
			}
		}
		if ($missing) {
			$in2 = implode(',', $missing);
			$sql2 = 'SELECT productid AS pid, productcode AS sku, productname AS name,
						productcategory AS group_name, manufacturer AS brand, qty_per_unit AS unit,
						\'Product\' AS item_type
					FROM vtiger_products
					WHERE productid IN (' . $in2 . ')';
			$rs2 = $db->pquery($sql2);
			if ($rs2) {
				$count = $db->num_rows($rs2);
				for ($i = 0; $i < $count; $i++) {
					$row = $db->fetchByAssoc($rs2);
					$out[(int)$row['pid']] = array(
						'sku' => (string)($row['sku'] ?? ''),
						'name' => (string)($row['name'] ?? ''),
						'group' => (string)($row['group_name'] ?? ''),
						'brand' => (string)($row['brand'] ?? ''),
						'unit' => (string)($row['unit'] ?? ''),
						'type' => (string)($row['item_type'] ?? ''),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Map id → thông tin khách (account / contact).
	 *
	 * @param array $accountIds
	 * @param array $contactIds
	 * @return array
	 */
	public static function fetchCustomers(PearDatabase $db, array $accountIds, array $contactIds) {
		$out = array('accounts' => array(), 'contacts' => array());
		if ($accountIds) {
			$in = implode(',', array_map('intval', $accountIds));
			$sql = 'SELECT accountid AS id, account_no, accountname, phone, email1
					FROM vtiger_account WHERE accountid IN (' . $in . ')';
			$rs = $db->pquery($sql);
			if ($rs) {
				$count = $db->num_rows($rs);
				for ($i = 0; $i < $count; $i++) {
					$row = $db->fetchByAssoc($rs);
					$out['accounts'][(int)$row['id']] = array(
						'code' => (string)($row['account_no'] ?? ''),
						'name' => (string)($row['accountname'] ?? ''),
						'phone' => (string)($row['phone'] ?? ''),
						'email' => (string)($row['email1'] ?? ''),
					);
				}
			}
		}
		if ($contactIds) {
			$in = implode(',', array_map('intval', $contactIds));
			$sql = 'SELECT cd.contactid AS id, cd.contact_no, cd.accountid, cd.firstname, cd.lastname,
						cd.phone, cd.mobile, cd.email1
					FROM vtiger_contactdetails cd
					WHERE cd.contactid IN (' . $in . ')';
			$rs = $db->pquery($sql);
			if ($rs) {
				$count = $db->num_rows($rs);
				for ($i = 0; $i < $count; $i++) {
					$row = $db->fetchByAssoc($rs);
					$full = trim((string)($row['firstname'] ?? '') . ' ' . (string)($row['lastname'] ?? ''));
					$out['contacts'][(int)$row['id']] = array(
						'code' => (string)($row['contact_no'] ?? ''),
						'name' => $full,
						'accountid' => (int)($row['accountid'] ?? 0),
						'phone' => (string)($row['phone'] ?? ($row['mobile'] ?? '')),
						'email' => (string)($row['email1'] ?? ''),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Map userid → tên nhân viên.
	 * @param array $userIds
	 * @return array<int,string>
	 */
	public static function fetchUsers(PearDatabase $db, array $userIds) {
		$out = array();
		if (!$userIds) {
			return $out;
		}
		$in = implode(',', array_map('intval', $userIds));
		$sql = 'SELECT id, user_name, first_name, last_name FROM vtiger_users
				WHERE id IN (' . $in . ')';
		$rs = $db->pquery($sql);
		if (!$rs) {
			return $out;
		}
		$count = $db->num_rows($rs);
		for ($i = 0; $i < $count; $i++) {
			$row = $db->fetchByAssoc($rs);
			$full = trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''));
			if ($full === '') {
				$full = (string)($row['user_name'] ?? '');
			}
			$out[(int)$row['id']] = $full;
		}
		return $out;
	}

	/**
	 * Tên kho (warehouse) theo mã.
	 * @return array<string,string>
	 */
	public static function fetchWarehouses(PearDatabase $db) {
		$out = array();
		$rs = $db->pquery('SELECT code, name FROM vtiger_warehouse WHERE deleted = 0');
		if (!$rs) {
			return $out;
		}
		$count = $db->num_rows($rs);
		for ($i = 0; $i < $count; $i++) {
			$row = $db->fetchByAssoc($rs);
			$out[(string)$row['code']] = (string)$row['name'];
		}
		return $out;
	}

	/**
	 * Thông tin khách của 1 hoá đơn (fallback account → contact → buyer_name).
	 *
	 * @param array $invoice
	 * @param array $customers kết quả fetchCustomers()
	 * @return array{code:string,name:string,phone:string,group:string}
	 */
	public static function customerOf(array $invoice, array $customers) {
		$contactId = (int)($invoice['contactid'] ?? 0);
		$accountId = (int)($invoice['accountid'] ?? 0);
		$code = trim((string)($invoice['customerno'] ?? ''));
		$name = '';
		$phone = '';
		$group = '';

		if ($contactId > 0 && isset($customers['contacts'][$contactId])) {
			$c = $customers['contacts'][$contactId];
			if ($code === '') {
				$code = $c['code'];
			}
			if ($name === '') {
				$name = $c['name'];
			}
			if ($phone === '') {
				$phone = $c['phone'];
			}
			if ($accountId <= 0 && $c['accountid'] > 0) {
				$accountId = $c['accountid'];
			}
		}
		if ($accountId > 0 && isset($customers['accounts'][$accountId])) {
			$a = $customers['accounts'][$accountId];
			if ($code === '') {
				$code = $a['code'];
			}
			if ($name === '') {
				$name = $a['name'];
			}
			if ($phone === '') {
				$phone = $a['phone'];
			}
			$group = 'Doanh nghiệp';
		} else {
			$group = 'Cá nhân';
		}
		if ($name === '') {
			$name = trim((string)($invoice['buyer_name'] ?? ''));
		}
		if ($phone === '') {
			$phone = trim((string)($invoice['mk_customer_phone'] ?? ''));
		}
		if ($name === '') {
			$name = 'Khách lẻ';
		}
		if ($code === '') {
			$code = 'KH_' . (int)($invoice['invoiceid'] ?? 0);
		}
		return array('code' => $code, 'name' => $name, 'phone' => $phone, 'group' => $group);
	}

	/**
	 * Doanh thu 1 dòng hoá đơn = SL × giá niêm yết − giảm giá.
	 *
	 * @param array $line dòng từ fetchInvoiceLines()
	 * @return float
	 */
	public static function lineRevenue(array $line) {
		$qty = (float)($line['quantity'] ?? 0);
		$price = (float)($line['listprice'] ?? 0);
		$disc = (float)($line['discount_amount'] ?? 0);
		return round($qty * $price - $disc, 2);
	}

	/**
	 * Giảm giá 1 dòng (nếu chưa có discount_amount thì tính theo %).
	 * @return float
	 */
	public static function lineDiscount(array $line) {
		$disc = $line['discount_amount'] ?? null;
		if ($disc !== null && $disc !== '' && (float)$disc != 0.0) {
			return round((float)$disc, 2);
		}
		$pct = (float)($line['discount_percent'] ?? 0);
		if ($pct == 0.0) {
			return 0.0;
		}
		$gross = (float)($line['quantity'] ?? 0) * (float)($line['listprice'] ?? 0);
		return round($gross * $pct / 100.0, 2);
	}
}
