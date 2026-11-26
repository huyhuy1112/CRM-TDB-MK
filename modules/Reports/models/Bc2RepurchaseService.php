<?php
/*+***********************************************************************************
 * BC2 — Tỷ lệ tái mua hàng (Repurchase rate).
 *
 * Phương án A (khách chốt): trọn đời.
 *   - Mẫu số: tất cả khách từng có ≥ 1 đơn NGUYÊN LIỆU đã xuất kho.
 *   - Tử số: khách có ≥ 2 đơn nguyên liệu đã xuất kho.
 *   - Khóa học KHÔNG tính là đơn nguyên liệu.
 *
 * Mốc "chưa mua ≥ 30/45/60 ngày" tính từ thời điểm đơn chuyển xuống kho
 * (vtiger_goodsissue.createdtime) của đơn nguyên liệu gần nhất.
 *
 * Thêm: % học viên học xong mua nguyên liệu + AOV của nhóm học viên đó.
 *
 * @date 2026-11-23
 *************************************************************************************/

require_once 'modules/Reports/models/CrmReportData.php';
require_once 'modules/Reports/helpers/ProductBucketHelper.php';

class Reports_Bc2RepurchaseService_Model {

	/** Ngưỡng "chưa mua" (ngày). */
	public static function thresholds() {
		return array(30, 45, 60);
	}

	/**
	 * Gom đơn nguyên liệu đã xuất kho theo khách hàng.
	 *
	 * @return array {
	 *   'byCustomer' => [contactKey => ['contactid','accountid','orders'=>[],'amount','last_at','last_day']],
	 *   'lineCount'  => int
	 * }
	 */
	protected static function ingredientOrders(PearDatabase $db, $from = '', $to = '') {
		$shipped = Reports_CrmReportData_Model::fetchShippedOrders($db);

		$rs = $db->pquery(
			"SELECT so.salesorderid, so.contactid, so.accountid, so.customerno,
					ip.productid, ip.quantity, ip.listprice, ip.discount_percent, ip.discount_amount,
					COALESCE(ps.productsservicesname, pr.productname, sv.servicename, '') AS pname,
					COALESCE(ps.product_group, '') AS pgroup,
					COALESCE(ps.service_category, '') AS scat2,
					COALESCE(ps.item_type, '') AS itype,
					COALESCE(pr.productcategory, '') AS pcat,
					COALESCE(sv.servicecategory, '') AS scat
			 FROM vtiger_inventoryproductrel ip
			 INNER JOIN vtiger_salesorder so ON so.salesorderid = ip.id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 LEFT JOIN vtiger_productsservices ps ON ps.productsservicesid = ip.productid
			 LEFT JOIN vtiger_products pr ON pr.productid = ip.productid
			 LEFT JOIN vtiger_service sv ON sv.serviceid = ip.productid
			 WHERE LOWER(COALESCE(so.sostatus,'')) NOT IN ('cancelled','canceled')"
		);

		$byCustomer = array();
		while ($rs && $row = $db->fetchByAssoc($rs)) {
			$soId = (int)$row['salesorderid'];
			if (!isset($shipped[$soId])) {
				continue;
			}
			$bucket = Reports_ProductBucket_Helper::classify(
				(string)$row['pname'],
				(string)$row['pcat'],
				(string)$row['scat'],
				(string)$row['pgroup'],
				(string)$row['scat2'],
				(string)$row['itype']
			);
			if ($bucket !== 'ingredient') {
				continue;
			}
			$when = $shipped[$soId]['createdtime'];
			$day = substr($when, 0, 10);
			if ($from !== '' && $day < $from) {
				continue;
			}
			if ($to !== '' && $day > $to) {
				continue;
			}

			$qty = (float)$row['quantity'];
			$price = (float)$row['listprice'];
			$disc = (float)$row['discount_amount'];
			if ($disc == 0.0) {
				$disc = $qty * $price * (float)$row['discount_percent'] / 100.0;
			}
			$amount = round($qty * $price - $disc, 2);

			$contactId = (int)$row['contactid'];
			$accountId = (int)$row['accountid'];
			$key = $contactId > 0 ? 'c' . $contactId : ('a' . $accountId);

			if (!isset($byCustomer[$key])) {
				$byCustomer[$key] = array(
					'key' => $key,
					'contactid' => $contactId,
					'accountid' => $accountId,
					'customerno' => (string)$row['customerno'],
					'orders' => array(),
					'amount' => 0.0,
					'last_at' => '',
					'last_day' => '',
				);
			}
			$byCustomer[$key]['orders'][$soId] = $when;
			$byCustomer[$key]['amount'] += $amount;
			if ($when !== '' && ($byCustomer[$key]['last_at'] === '' || $when > $byCustomer[$key]['last_at'])) {
				$byCustomer[$key]['last_at'] = $when;
				$byCustomer[$key]['last_day'] = $day;
			}
		}
		return $byCustomer;
	}

	/**
	 * Khách hàng đã học xong (offline đã tham gia hoặc online 100%).
	 * @return array contactid => true
	 */
	protected static function studentsCompleted(PearDatabase $db) {
		$out = array();
		try {
			$rs = $db->pquery(
				"SELECT DISTINCT contact_id FROM bace_lead_profile
				 WHERE contact_id > 0
				   AND (offline_status = 'offline_da_tham_gia'
				     OR (online_status IS NOT NULL AND online_status <> '' AND COALESCE(edubit_progress_pct,0) >= 100))"
			);
			while ($rs && $row = $db->fetchByAssoc($rs)) {
				$out[(int)$row['contact_id']] = true;
			}
		} catch (Exception $e) {
			return array();
		}
		return $out;
	}

	/**
	 * Build payload BC2.
	 *
	 * @param array $filters {date_from, date_to}
	 */
	public static function build(array $filters = array()) {
		$db = PearDatabase::getInstance();
		$filters = Reports_CrmReportData_Model::applyPeriod($filters);
		$range = Reports_CrmReportData_Model::resolveRange(
			isset($filters['date_from']) ? $filters['date_from'] : '',
			isset($filters['date_to']) ? $filters['date_to'] : ''
		);

		// Tổng thể trọn đời (mẫu số/tử số) — không lọc ngày.
		$lifetime = self::ingredientOrders($db, '', '');

		// Trong khoảng ngày (để so sánh).
		$ranged = ($range['from'] !== '' || $range['to'] !== '')
			? self::ingredientOrders($db, $range['from'], $range['to'])
			: $lifetime;

		$names = self::customerNames($db, array_merge(array_values($lifetime), array_values($ranged)));

		$summary = self::summarize($lifetime);
		$rangedSummary = self::summarize($ranged);

		// Danh sách khách chưa mua ≥ 30/45/60 ngày (tính trên dữ liệu trọn đời).
		$stale = self::staleCustomers($lifetime, $names);

		// % học viên học xong mua nguyên liệu + AOV nhóm đó.
		$students = self::studentsCompleted($db);
		$studyToMaterial = self::studyToMaterial($db, $lifetime, $students, $names);

		return array(
			'date_from' => $range['from'],
			'date_to' => $range['to'],
			'report_period' => isset($filters['report_period']) ? $filters['report_period'] : '',
			'period_label' => isset($filters['period_label']) ? $filters['period_label'] : '',
			'summary' => $summary,
			'ranged_summary' => $rangedSummary,
			'stale' => $stale,
			'study_to_material' => $studyToMaterial,
		);
	}

	/**
	 * Tổng hợp tỷ lệ tái mua.
	 */
	protected static function summarize(array $byCustomer) {
		$total = count($byCustomer);
		$repurchased = 0;
		foreach ($byCustomer as $item) {
			if (count($item['orders']) >= 2) {
				$repurchased++;
			}
		}
		return array(
			'customers' => $total,
			'repurchased' => $repurchased,
			'rate' => $total > 0 ? round($repurchased * 100 / $total, 1) : 0.0,
		);
	}

	/**
	 * Tên khách hàng.
	 */
	protected static function customerNames(PearDatabase $db, array $items) {
		$contacts = array();
		$accounts = array();
		foreach ($items as $item) {
			if ($item['contactid'] > 0) {
				$contacts[$item['contactid']] = true;
			}
			if ($item['accountid'] > 0) {
				$accounts[$item['accountid']] = true;
			}
		}
		$out = array();
		if ($contacts) {
			$in = implode(',', array_map('intval', array_keys($contacts)));
			$rs = $db->pquery(
				"SELECT contactid, contact_no, TRIM(CONCAT(COALESCE(firstname,''),' ',COALESCE(lastname,''))) AS fullname
				 FROM vtiger_contactdetails WHERE contactid IN ($in)"
			);
			while ($rs && $row = $db->fetchByAssoc($rs)) {
				$name = trim((string)$row['fullname']);
				if ($name === '') {
					$name = (string)$row['contact_no'];
				}
				$out['c' . (int)$row['contactid']] = array('code' => (string)$row['contact_no'], 'name' => $name);
			}
		}
		if ($accounts) {
			$in = implode(',', array_map('intval', array_keys($accounts)));
			$rs = $db->pquery(
				"SELECT accountid, account_no, accountname FROM vtiger_account WHERE accountid IN ($in)"
			);
			while ($rs && $row = $db->fetchByAssoc($rs)) {
				$out['a' . (int)$row['accountid']] = array('code' => (string)$row['account_no'], 'name' => (string)$row['accountname']);
			}
		}
		return $out;
	}

	/**
	 * Khách chưa mua ≥ N ngày (tính từ đơn nguyên liệu gần nhất).
	 */
	protected static function staleCustomers(array $byCustomer, array $names) {
		$today = strtotime(date('Y-m-d 00:00:00'));
		$thresholds = self::thresholds();
		$out = array();
		foreach ($thresholds as $days) {
			$out[$days] = array();
		}
		foreach ($byCustomer as $item) {
			if ($item['last_day'] === '') {
				continue;
			}
			$lastTs = strtotime($item['last_day'] . ' 00:00:00');
			if (!$lastTs) {
				continue;
			}
			$diff = (int)floor(($today - $lastTs) / 86400);
			foreach ($thresholds as $days) {
				if ($diff >= $days) {
					$meta = isset($names[$item['key']]) ? $names[$item['key']] : array('code' => '', 'name' => '—');
					$out[$days][] = array(
						'key' => $item['key'],
						'code' => $meta['code'] !== '' ? $meta['code'] : $item['customerno'],
						'name' => $meta['name'],
						'last_order_date' => $item['last_day'],
						'days_since' => $diff,
						'orders' => count($item['orders']),
						'amount' => round($item['amount'], 2),
					);
				}
			}
		}
		foreach ($out as $days => $rows) {
			usort($rows, function ($a, $b) {
				return $b['days_since'] <=> $a['days_since'];
			});
			$out[$days] = $rows;
		}
		return $out;
	}

	/**
	 * % học viên học xong mua nguyên liệu + AOV nhóm học viên.
	 */
	protected static function studyToMaterial(PearDatabase $db, array $byCustomer, array $students, array $names) {
		$totalStudents = count($students);
		$converted = 0;
		$convertedAmount = 0.0;
		$convertedOrders = 0;
		foreach ($byCustomer as $item) {
			$contactId = $item['contactid'];
			if ($contactId <= 0 || !isset($students[$contactId])) {
				continue;
			}
			$converted++;
			$convertedAmount += $item['amount'];
			$convertedOrders += count($item['orders']);
		}
		return array(
			'students' => $totalStudents,
			'converted' => $converted,
			'rate' => $totalStudents > 0 ? round($converted * 100 / $totalStudents, 1) : 0.0,
			'aov' => $convertedOrders > 0 ? round($convertedAmount / $convertedOrders, 2) : 0.0,
			'amount' => round($convertedAmount, 2),
			'orders' => $convertedOrders,
		);
	}
}
