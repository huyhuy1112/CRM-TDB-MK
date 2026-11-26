<?php
/*+***********************************************************************************
 * Báo cáo doanh thu theo nhân viên → tab BCBH_NhanVien
 *
 * Khoá upsert: Nhân viên | Ngày
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Reports/models/SalesReportData.php';

class Reports_SalesByStaff_Helper {

	const CODE = 'sales_by_staff';
	const TAB = 'BCBH_NhanVien';

	public static function headers() {
		return array(
			'Nhân viên', 'Ngày', 'Tháng', 'Tuần',
			'SL hoá đơn', 'Tổng tiền', 'Giảm giá', 'Doanh thu', 'Doanh thu thuần',
			'Số khách', 'Số mã hàng',
			'Cửa hàng/CN', 'Kênh bán',
		);
	}

	public static function build(PearDatabase $db, $from = '', $to = '') {
		$range = Reports_SalesReportData_Model::resolveRange($from, $to);
		$invoices = Reports_SalesReportData_Model::fetchInvoices($db, $range['from'], $range['to']);
		if (!$invoices) {
			return array('headers' => self::headers(), 'rows' => array(), 'keyColumns' => array(0, 1));
		}

		$invoiceIds = array();
		$accountIds = array();
		$contactIds = array();
		$userIds = array();
		foreach ($invoices as $inv) {
			$invoiceIds[] = (int)$inv['invoiceid'];
			if ((int)$inv['accountid'] > 0) {
				$accountIds[] = (int)$inv['accountid'];
			}
			if ((int)$inv['contactid'] > 0) {
				$contactIds[] = (int)$inv['contactid'];
			}
			if ((int)$inv['owner_id'] > 0) {
				$userIds[] = (int)$inv['owner_id'];
			}
		}
		$lines = Reports_SalesReportData_Model::fetchInvoiceLines($db, $invoiceIds);
		$customers = Reports_SalesReportData_Model::fetchCustomers(
			$db,
			array_values(array_unique($accountIds)),
			array_values(array_unique($contactIds))
		);
		$users = Reports_SalesReportData_Model::fetchUsers($db, array_values(array_unique($userIds)));

		$byStaffDay = array();
		$order = array();
		foreach ($invoices as $inv) {
			$invId = (int)$inv['invoiceid'];
			$docDate = trim((string)$inv['invoicedate']);
			if ($docDate === '') {
				$docDate = substr((string)$inv['createdtime'], 0, 10);
			}
			if ($docDate === '') {
				continue;
			}
			$staff = isset($users[(int)$inv['owner_id']]) ? $users[(int)$inv['owner_id']] : 'Chưa gán';
			$key = $staff . '|' . $docDate;
			if (!isset($byStaffDay[$key])) {
				$byStaffDay[$key] = array(
					'staff' => $staff,
					'date' => $docDate,
					'count' => 0, 'totalMoney' => 0.0, 'discount' => 0.0, 'revenue' => 0.0,
					'customers' => array(), 'products' => array(),
				);
				$order[] = $key;
			}
			$invLines = isset($lines[$invId]) ? $lines[$invId] : array();
			$lineRevenue = 0.0;
			$lineDiscount = 0.0;
			foreach ($invLines as $ln) {
				$lineRevenue += Reports_SalesReportData_Model::lineRevenue($ln);
				$lineDiscount += Reports_SalesReportData_Model::lineDiscount($ln);
				$byStaffDay[$key]['products'][(int)$ln['productid']] = 1;
			}
			if (!$invLines) {
				$lineRevenue = (float)($inv['total'] ?? 0);
				$lineDiscount = abs((float)($inv['discount_amount'] ?? 0));
			}
			$customer = Reports_SalesReportData_Model::customerOf($inv, $customers);
			$byStaffDay[$key]['customers'][$customer['code']] = 1;
			$byStaffDay[$key]['count']++;
			$byStaffDay[$key]['totalMoney'] += (float)($inv['subtotal'] ?? $lineRevenue);
			$byStaffDay[$key]['discount'] += $lineDiscount;
			$byStaffDay[$key]['revenue'] += $lineRevenue;
		}

		$rows = array();
		foreach ($order as $key) {
			$d = $byStaffDay[$key];
			$ts = strtotime($d['date'] . ' 12:00:00');
			$rows[] = array(
				$d['staff'],
				$d['date'],
				$ts ? date('m/Y', $ts) : '',
				$ts ? ('Tuần ' . date('W', $ts)) : '',
				$d['count'],
				$d['totalMoney'],
				-$d['discount'],
				$d['revenue'],
				$d['revenue'],
				count($d['customers']),
				count($d['products']),
				'Chi nhánh trung tâm',
				'',
			);
		}

		return array(
			'headers' => self::headers(),
			'rows' => $rows,
			'keyColumns' => array(0, 1),
		);
	}
}
