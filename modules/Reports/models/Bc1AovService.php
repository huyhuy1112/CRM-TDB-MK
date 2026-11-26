<?php
/*+***********************************************************************************
 * BC1 — Giá trị trung bình đơn hàng mỗi sale.
 *
 * - Tách riêng 3 khối: Khóa học / Nguyên liệu / Nhượng quyền (theo dòng hàng).
 * - Nguyên liệu: đơn đã xuất kho (vtiger_goodsissue shipped/completed).
 * - Khóa học: đơn dịch vụ đã thanh toán (invoice paid hoặc SO paid).
 * - Đơn hỗn hợp xuất hiện ở cả hai khối (tính theo từng dòng hàng).
 * - Khách mã chứa "TUIBAO" (contact_no / account_no / customerno) → luôn vào Nhượng quyền.
 * - Lọc theo khoảng ngày tuỳ chỉnh (date_from / date_to).
 *
 * @date 2026-11-23
 *************************************************************************************/

require_once 'modules/Reports/models/CrmReportData.php';
require_once 'modules/Reports/helpers/ProductBucketHelper.php';

class Reports_Bc1AovService_Model {

	/**
	 * Khoảng ngày của đơn đã hoàn tất theo từng khối.
	 * Nguyên liệu dùng thời điểm chuyển xuống kho; Khóa học dùng thời điểm thanh toán.
	 */
	protected static function loadCompletedOrders(PearDatabase $db) {
		return array(
			'shipped' => Reports_CrmReportData_Model::fetchShippedOrders($db),
			'paid' => Reports_CrmReportData_Model::fetchPaidOrders($db),
		);
	}

	/**
	 * Dòng hàng hoàn tất theo bucket.
	 *
	 * @return array bucket => list of line rows
	 */
	public static function completedLines(PearDatabase $db, $from = '', $to = '') {
		$completed = self::loadCompletedOrders($db);
		$shipped = $completed['shipped'];
		$paid = $completed['paid'];

		$rs = $db->pquery(
			"SELECT so.salesorderid, so.salesorder_no, so.contactid, so.accountid, so.customerno,
					ce.smownerid, ce.createdtime AS so_created,
					ip.productid, ip.quantity, ip.listprice, ip.discount_percent, ip.discount_amount,
					COALESCE(ps.productsservicesname, pr.productname, sv.servicename, '') AS pname,
					COALESCE(ps.product_group, '') AS pgroup,
					COALESCE(ps.service_category, '') AS scat2,
					COALESCE(ps.item_type, '') AS itype,
					COALESCE(pr.productcategory, '') AS pcat,
					COALESCE(sv.servicecategory, '') AS scat,
					COALESCE(cd.contact_no, '') AS contact_no,
					COALESCE(acc.account_no, '') AS account_no,
					COALESCE(acc2.account_no, '') AS contact_account_no
			 FROM vtiger_inventoryproductrel ip
			 INNER JOIN vtiger_salesorder so ON so.salesorderid = ip.id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 LEFT JOIN vtiger_productsservices ps ON ps.productsservicesid = ip.productid
			 LEFT JOIN vtiger_products pr ON pr.productid = ip.productid
			 LEFT JOIN vtiger_service sv ON sv.serviceid = ip.productid
			 LEFT JOIN vtiger_contactdetails cd ON cd.contactid = so.contactid
			 LEFT JOIN vtiger_account acc ON acc.accountid = so.accountid
			 LEFT JOIN vtiger_account acc2 ON acc2.accountid = cd.accountid
			 WHERE LOWER(COALESCE(so.sostatus,'')) NOT IN ('cancelled','canceled')"
		);

		$out = array('course' => array(), 'ingredient' => array(), 'franchise' => array());
		while ($rs && $row = $db->fetchByAssoc($rs)) {
			$soId = (int)$row['salesorderid'];
			$bucket = Reports_ProductBucket_Helper::classify(
				(string)$row['pname'],
				(string)$row['pcat'],
				(string)$row['scat'],
				(string)$row['pgroup'],
				(string)$row['scat2'],
				(string)$row['itype']
			);
			// Khách nhượng quyền TuiBao: mã KH chứa TUIBAO → luôn tính vào Nhượng quyền.
			if (self::isTuibaoCustomer(
				(string)$row['customerno'],
				(string)$row['contact_no'],
				(string)$row['account_no'] . ' ' . (string)$row['contact_account_no']
			)) {
				$bucket = 'franchise';
			}
			if (!isset($out[$bucket])) {
				continue;
			}

			$when = '';
			if ($bucket === 'ingredient') {
				// Nguyên liệu: chỉ tính khi đã xuất kho.
				if (!isset($shipped[$soId])) {
					continue;
				}
				$when = $shipped[$soId]['createdtime'];
			} else {
				// Khóa học / Nhượng quyền: dịch vụ không qua kho → đơn đã thanh toán.
				// Nhượng quyền cũng chấp nhận đơn đã xuất kho (nếu có giao hàng kèm).
				if (isset($paid[$soId])) {
					$when = $paid[$soId];
				} elseif ($bucket === 'franchise' && isset($shipped[$soId])) {
					$when = $shipped[$soId]['createdtime'];
				} else {
					continue;
				}
			}
			if ($when === '') {
				$when = (string)$row['so_created'];
			}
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
			if ($amount <= 0) {
				continue;
			}

			$out[$bucket][] = array(
				'salesorderid' => $soId,
				'no' => (string)$row['salesorder_no'],
				'contactid' => (int)$row['contactid'],
				'accountid' => (int)$row['accountid'],
				'customerno' => (string)$row['customerno'],
				'ownerid' => (int)$row['smownerid'],
				'date' => $day,
				'amount' => $amount,
			);
		}
		return $out;
	}

	/**
	 * Tên khách hàng theo contact/account id.
	 */
	protected static function customerNames(PearDatabase $db, array $lines) {
		$contacts = array();
		$accounts = array();
		foreach ($lines as $rows) {
			foreach ($rows as $line) {
				if ($line['contactid'] > 0) {
					$contacts[$line['contactid']] = true;
				}
				if ($line['accountid'] > 0) {
					$accounts[$line['accountid']] = true;
				}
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
				$out['c' . (int)$row['contactid']] = array(
					'id' => (int)$row['contactid'],
					'code' => (string)$row['contact_no'],
					'name' => $name,
				);
			}
		}
		if ($accounts) {
			$in = implode(',', array_map('intval', array_keys($accounts)));
			$rs = $db->pquery(
				"SELECT accountid, account_no, accountname FROM vtiger_account WHERE accountid IN ($in)"
			);
			while ($rs && $row = $db->fetchByAssoc($rs)) {
				$out['a' . (int)$row['accountid']] = array(
					'id' => (int)$row['accountid'],
					'code' => (string)$row['account_no'],
					'name' => (string)$row['accountname'],
				);
			}
		}
		return $out;
	}

	/**
	 * Build payload BC1.
	 *
	 * @param array $filters {date_from, date_to, owner_id}
	 * @return array
	 */
	public static function build(array $filters = array()) {
		$db = PearDatabase::getInstance();
		$filters = Reports_CrmReportData_Model::applyPeriod($filters);
		$range = Reports_CrmReportData_Model::resolveRange(
			isset($filters['date_from']) ? $filters['date_from'] : '',
			isset($filters['date_to']) ? $filters['date_to'] : ''
		);
		$ownerFilter = isset($filters['owner_id']) ? (int)$filters['owner_id'] : 0;

		$lines = self::completedLines($db, $range['from'], $range['to']);
		$names = self::customerNames($db, $lines);

		$userNames = array();
		$userIds = array();
		foreach ($lines as $rows) {
			foreach ($rows as $line) {
				if ($line['ownerid'] > 0) {
					$userIds[$line['ownerid']] = true;
				}
			}
		}
		if ($userIds) {
			$in = implode(',', array_map('intval', array_keys($userIds)));
			$rs = $db->pquery("SELECT id, first_name, last_name, user_name FROM vtiger_users WHERE id IN ($in)");
			while ($rs && $row = $db->fetchByAssoc($rs)) {
				$full = trim((string)$row['first_name'] . ' ' . (string)$row['last_name']);
				if ($full === '') {
					$full = (string)$row['user_name'];
				}
				$userNames[(int)$row['id']] = $full;
			}
		}

		$groups = array();
		foreach (Reports_ProductBucket_Helper::buckets() as $bucket) {
			$groups[$bucket] = self::aggregateBucket($lines[$bucket], $ownerFilter, $userNames, $names);
		}

		return array(
			'date_from' => $range['from'],
			'date_to' => $range['to'],
			'report_period' => isset($filters['report_period']) ? $filters['report_period'] : '',
			'period_label' => isset($filters['period_label']) ? $filters['period_label'] : '',
			'owner_id' => $ownerFilter,
			'groups' => $groups,
		);
	}

	/**
	 * Gom nhóm 1 bucket: theo sale + top khách hàng.
	 */
	protected static function aggregateBucket(array $rows, $ownerFilter, array $userNames, array $names) {
		$bySale = array();
		$byCustomer = array();
		foreach ($rows as $line) {
			if ($ownerFilter > 0 && $line['ownerid'] !== $ownerFilter) {
				continue;
			}
			$ownerId = $line['ownerid'];
			if (!isset($bySale[$ownerId])) {
				$bySale[$ownerId] = array(
					'id' => $ownerId,
					'name' => $ownerId > 0 && isset($userNames[$ownerId]) ? $userNames[$ownerId] : 'Chưa gán',
					'amount' => 0.0,
					'orders' => array(),
					'customers' => array(),
				);
			}
			$bySale[$ownerId]['amount'] += $line['amount'];
			$bySale[$ownerId]['orders'][$line['salesorderid']] = true;
			$bySale[$ownerId]['customers'][$line['contactid'] . ':' . $line['accountid']] = true;

			$key = '';
			if ($line['contactid'] > 0) {
				$key = 'c' . $line['contactid'];
			} elseif ($line['accountid'] > 0) {
				$key = 'a' . $line['accountid'];
			} else {
				$key = 'no';
			}
			if (!isset($byCustomer[$key])) {
				$meta = self::customerMeta($key, $line, $names);
				$byCustomer[$key] = array(
					'id' => $key,
					'code' => $meta['code'],
					'name' => $meta['name'],
					'amount' => 0.0,
					'orders' => array(),
				);
			}
			$byCustomer[$key]['amount'] += $line['amount'];
			$byCustomer[$key]['orders'][$line['salesorderid']] = true;
		}

		$sales = array();
		foreach ($bySale as $item) {
			$orderCount = count($item['orders']);
			$sales[] = array(
				'id' => $item['id'],
				'name' => $item['name'],
				'amount' => round($item['amount'], 2),
				'orders' => $orderCount,
				'customers' => count($item['customers']),
				'aov' => $orderCount > 0 ? round($item['amount'] / $orderCount, 2) : 0.0,
			);
		}
		usort($sales, function ($a, $b) {
			if ($a['aov'] == $b['aov']) {
				return $b['amount'] <=> $a['amount'];
			}
			return $b['aov'] <=> $a['aov'];
		});

		$customers = array();
		foreach ($byCustomer as $item) {
			$orderCount = count($item['orders']);
			$customers[] = array(
				'id' => $item['id'],
				'code' => $item['code'],
				'name' => $item['name'],
				'amount' => round($item['amount'], 2),
				'orders' => $orderCount,
				'aov' => $orderCount > 0 ? round($item['amount'] / $orderCount, 2) : 0.0,
			);
		}
		usort($customers, function ($a, $b) {
			if ($a['amount'] == $b['amount']) {
				return $b['aov'] <=> $a['aov'];
			}
			return $b['amount'] <=> $a['amount'];
		});
		$customers = array_slice($customers, 0, 100);

		$totalAmount = 0.0;
		$totalOrders = array();
		foreach ($bySale as $item) {
			$totalAmount += $item['amount'];
			foreach ($item['orders'] as $o => $x) {
				$totalOrders[$o] = true;
			}
		}
		$totalOrderCount = count($totalOrders);

		return array(
			'total_amount' => round($totalAmount, 2),
			'total_orders' => $totalOrderCount,
			'aov' => $totalOrderCount > 0 ? round($totalAmount / $totalOrderCount, 2) : 0.0,
			'sales' => $sales,
			'customers' => $customers,
		);
	}

	/**
	 * Mã khách chứa TUIBAO (không phân biệt hoa thường / dấu gạch).
	 */
	public static function isTuibaoCustomer($customerno, $contactNo = '', $accountNo = '') {
		$blob = strtoupper(trim((string)$customerno . ' ' . (string)$contactNo . ' ' . (string)$accountNo));
		$blob = str_replace(array(' ', "\t"), '', $blob);
		return $blob !== '' && strpos($blob, 'TUIBAO') !== false;
	}

	/**
	 * Thông tin hiển thị của khách hàng.
	 */
	protected static function customerMeta($key, array $line, array $names) {
		if ($key === 'no') {
			return array(
				'code' => $line['customerno'] !== '' ? $line['customerno'] : 'KH_' . $line['salesorderid'],
				'name' => 'Khách lẻ',
			);
		}
		if (isset($names[$key])) {
			return array('code' => $names[$key]['code'], 'name' => $names[$key]['name']);
		}
		return array('code' => '', 'name' => '—');
	}
}
