<?php
/*+***********************************************************************************
 * Nguồn dữ liệu dùng chung cho 4 báo cáo CRM mới (BC1–BC4).
 *
 * Quy tắc nghiệp vụ:
 *  - "Đơn hoàn tất" = đã xuất kho:
 *      + Nguyên liệu : vtiger_goodsissue.status IN ('shipped','completed')
 *      + Khóa học     : đơn dịch vụ không qua kho → dùng hoá đơn đã thanh toán
 *                       (vtiger_invoice.invoicestatus = 'paid' / 'Hoàn thành')
 *                       hoặc salesorder.sostatus = 'paid'
 *  - Mốc "chuyển xuống kho" = vtiger_goodsissue.createdtime
 *  - Đơn hỗn hợp (khóa học + nguyên liệu) được tính theo từng dòng hàng.
 *
 * @date 2026-11-23
 *************************************************************************************/

class Reports_CrmReportData_Model {

	/** Trạng thái GoodsIssue coi là đã xuất kho. */
	const COMPLETED_STATUSES = array('shipped', 'completed');

	/** Trạng thái hoá đơn coi là đã thanh toán. */
	const PAID_INVOICE_STATUSES = array('paid', 'hoan thanh toan', 'đã thanh toán', 'hoàn thành', 'completed');

	/**
	 * Chuẩn hoá ngày yyyy-mm-dd, rỗng nghĩa là không lọc.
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
	 * Chuẩn hoá khoảng ngày; rỗng → toàn bộ thời gian.
	 * @return array{from:string,to:string}
	 */
	public static function resolveRange($from, $to) {
		return array(
			'from' => self::normDate($from),
			'to' => self::normDate($to),
		);
	}

	/**
	 * Preset kỳ báo cáo (giống RoleBoards / Admin KPI).
	 *
	 * @param string $key this_month|prev_month|this_quarter|prev_quarter|this_year|prev_year
	 * @return array{key:string,from:string,to:string,label:string}
	 */
	public static function periodBounds($key) {
		$key = strtolower(trim((string)$key));
		$allowed = array('this_month', 'prev_month', 'this_quarter', 'prev_quarter', 'this_year', 'prev_year');
		if (!in_array($key, $allowed, true)) {
			$key = 'this_month';
		}
		$year = (int)date('Y');
		$month = (int)date('n');
		$quarter = (int)ceil($month / 3);
		if ($key === 'this_month' || $key === 'prev_month') {
			$shift = $key === 'prev_month' ? 1 : 0;
			$ts = strtotime(date('Y-m-01') . ' -' . $shift . ' months');
			return array(
				'key' => $key,
				'from' => date('Y-m-01', $ts),
				'to' => date('Y-m-t', $ts),
				'label' => 'Tháng ' . date('m/Y', $ts),
			);
		}
		if ($key === 'this_quarter' || $key === 'prev_quarter') {
			$idx = ($year * 4 + $quarter - 1) - ($key === 'prev_quarter' ? 1 : 0);
			$yy = (int)floor($idx / 4);
			$qq = ($idx % 4) + 1;
			$start = ($qq - 1) * 3 + 1;
			return array(
				'key' => $key,
				'from' => sprintf('%04d-%02d-01', $yy, $start),
				'to' => date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $yy, $start + 2))),
				'label' => 'Quý ' . $qq . '/' . $yy,
			);
		}
		$yy = $year - ($key === 'prev_year' ? 1 : 0);
		return array(
			'key' => $key,
			'from' => $yy . '-01-01',
			'to' => $yy . '-12-31',
			'label' => 'Năm ' . $yy,
		);
	}

	/**
	 * Áp dụng report_period vào filters; nếu có period thì ghi đè date_from/date_to.
	 * Không có period → giữ date_from/date_to tuỳ chỉnh.
	 *
	 * @param array $filters
	 * @return array
	 */
	public static function applyPeriod(array $filters) {
		$period = isset($filters['report_period']) ? strtolower(trim((string)$filters['report_period'])) : '';
		$allowed = array('this_month', 'prev_month', 'this_quarter', 'prev_quarter', 'this_year', 'prev_year');
		if ($period !== '' && in_array($period, $allowed, true)) {
			$bounds = self::periodBounds($period);
			$filters['report_period'] = $bounds['key'];
			$filters['period_label'] = $bounds['label'];
			$filters['date_from'] = $bounds['from'];
			$filters['date_to'] = $bounds['to'];
			return $filters;
		}
		$filters['report_period'] = '';
		$filters['period_label'] = '';
		$filters['date_from'] = self::normDate(isset($filters['date_from']) ? $filters['date_from'] : '');
		$filters['date_to'] = self::normDate(isset($filters['date_to']) ? $filters['date_to'] : '');
		return $filters;
	}

	/**
	 * Điều kiện SQL "đơn chưa huỷ".
	 */
	public static function notCancelledSql($alias = 'so') {
		return "LOWER(COALESCE($alias.sostatus,'')) NOT IN ('cancelled','canceled')";
	}

	/**
	 * Lấy metadata catalog cho danh sách product id.
	 * @return array<int,array<string,string>>
	 */
	public static function fetchCatalog(PearDatabase $db, array $productIds) {
		$out = array();
		if (!$productIds) {
			return $out;
		}
		$in = implode(',', array_map('intval', $productIds));
		$rs = $db->pquery(
			"SELECT productsservicesid, productsservicesname, item_type, sku,
					product_group, service_category
			 FROM vtiger_productsservices WHERE productsservicesid IN ($in)"
		);
		while ($rs && $row = $db->fetchByAssoc($rs)) {
			$out[(int)$row['productsservicesid']] = array(
				'name' => (string)$row['productsservicesname'],
				'item_type' => (string)$row['item_type'],
				'sku' => (string)$row['sku'],
				'product_group' => (string)$row['product_group'],
				'service_category' => (string)$row['service_category'],
			);
		}
		return $out;
	}

	/**
	 * Danh sách salesorder id đã xuất kho (GoodsIssue shipped/completed).
	 * @return array<int,array<string,mixed>> salesorderid => {createdtime, status, issueid}
	 */
	public static function fetchShippedOrders(PearDatabase $db) {
		$out = array();
		$rs = $db->pquery(
			"SELECT gi.salesorder_id, gi.issueid, gi.status, gi.createdtime, gi.issued_date
			 FROM vtiger_goodsissue gi
			 WHERE gi.deleted = 0 AND gi.salesorder_id > 0
			   AND gi.status IN ('shipped','completed')"
		);
		while ($rs && $row = $db->fetchByAssoc($rs)) {
			$soId = (int)$row['salesorder_id'];
			$when = trim((string)$row['createdtime']);
			if (isset($out[$soId])) {
				if ($when !== '' && $when < $out[$soId]['createdtime']) {
					$out[$soId]['createdtime'] = $when;
				}
				continue;
			}
			$out[$soId] = array(
				'createdtime' => $when,
				'status' => (string)$row['status'],
				'issueid' => (int)$row['issueid'],
				'issued_date' => (string)$row['issued_date'],
			);
		}
		return $out;
	}

	/**
	 * Salesorder id đã thanh toán (qua hoá đơn hoặc trạng thái đơn).
	 * @return array<int,string> salesorderid => thời điểm thanh toán
	 */
	public static function fetchPaidOrders(PearDatabase $db) {
		$out = array();
		$rs = $db->pquery(
			"SELECT i.salesorderid, i.invoicedate, ce.createdtime
			 FROM vtiger_invoice i
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = i.invoiceid AND ce.deleted = 0
			 WHERE i.salesorderid > 0
			   AND (LOWER(COALESCE(i.invoicestatus,'')) IN ('paid','hoan thanh toan','đã thanh toán','hoàn thành','completed')
				OR COALESCE(i.received,0) > 0)"
		);
		while ($rs && $row = $db->fetchByAssoc($rs)) {
			$soId = (int)$row['salesorderid'];
			$when = trim((string)$row['invoicedate']);
			if ($when === '') {
				$when = trim((string)$row['createdtime']);
			}
			if (!isset($out[$soId]) || ($when !== '' && $when < $out[$soId])) {
				$out[$soId] = $when;
			}
		}
		return $out;
	}
}
