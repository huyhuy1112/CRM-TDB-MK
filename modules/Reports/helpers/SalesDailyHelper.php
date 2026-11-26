<?php
/*+***********************************************************************************
 * Báo cáo doanh thu theo ngày → tab BCBH_Ngay
 *
 * Khoá upsert: Ngày
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Reports/models/SalesReportData.php';

class Reports_SalesDaily_Helper {

	const CODE = 'sales_daily';
	const TAB = 'BCBH_Ngay';

	public static function headers() {
		return array(
			'Ngày', 'Thứ', 'Tuần', 'Tháng',
			'SL hoá đơn', 'Tổng tiền', 'Giảm giá', 'Doanh thu', 'Doanh thu thuần',
			'SL trả', 'Giá trị trả',
			'Số khách', 'Số mã hàng',
		);
	}

	public static function build(PearDatabase $db, $from = '', $to = '') {
		$range = Reports_SalesReportData_Model::resolveRange($from, $to);
		$invoices = Reports_SalesReportData_Model::fetchInvoices($db, $range['from'], $range['to']);
		if (!$invoices) {
			return array('headers' => self::headers(), 'rows' => array(), 'keyColumns' => array(0));
		}

		$invoiceIds = array();
		$accountIds = array();
		$contactIds = array();
		foreach ($invoices as $inv) {
			$invoiceIds[] = (int)$inv['invoiceid'];
			if ((int)$inv['accountid'] > 0) {
				$accountIds[] = (int)$inv['accountid'];
			}
			if ((int)$inv['contactid'] > 0) {
				$contactIds[] = (int)$inv['contactid'];
			}
		}
		$lines = Reports_SalesReportData_Model::fetchInvoiceLines($db, $invoiceIds);
		$customers = Reports_SalesReportData_Model::fetchCustomers(
			$db,
			array_values(array_unique($accountIds)),
			array_values(array_unique($contactIds))
		);

		$byDay = array();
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
			if (!isset($byDay[$docDate])) {
				$byDay[$docDate] = array(
					'count' => 0, 'totalMoney' => 0.0, 'discount' => 0.0, 'revenue' => 0.0,
					'customers' => array(), 'products' => array(),
				);
				$order[] = $docDate;
			}
			$invLines = isset($lines[$invId]) ? $lines[$invId] : array();
			$lineRevenue = 0.0;
			$lineDiscount = 0.0;
			foreach ($invLines as $ln) {
				$lineRevenue += Reports_SalesReportData_Model::lineRevenue($ln);
				$lineDiscount += Reports_SalesReportData_Model::lineDiscount($ln);
				$byDay[$docDate]['products'][(int)$ln['productid']] = 1;
			}
			if (!$invLines) {
				$lineRevenue = (float)($inv['total'] ?? 0);
				$lineDiscount = abs((float)($inv['discount_amount'] ?? 0));
			}
			$customer = Reports_SalesReportData_Model::customerOf($inv, $customers);
			$byDay[$docDate]['customers'][$customer['code']] = 1;
			$byDay[$docDate]['count']++;
			$byDay[$docDate]['totalMoney'] += (float)($inv['subtotal'] ?? $lineRevenue);
			$byDay[$docDate]['discount'] += $lineDiscount;
			$byDay[$docDate]['revenue'] += $lineRevenue;
		}

		$weekdays = array(
			'1' => 'Thứ 2', '2' => 'Thứ 3', '3' => 'Thứ 4', '4' => 'Thứ 5',
			'5' => 'Thứ 6', '6' => 'Thứ 7', '7' => 'Chủ nhật',
		);
		$rows = array();
		foreach ($order as $docDate) {
			$d = $byDay[$docDate];
			$ts = strtotime($docDate . ' 12:00:00');
			$weekday = $ts ? (isset($weekdays[(string)date('N', $ts)]) ? $weekdays[(string)date('N', $ts)] : '') : '';
			$week = $ts ? ('Tuần ' . date('W', $ts)) : '';
			$month = $ts ? date('m/Y', $ts) : '';
			$rows[] = array(
				$docDate,
				$weekday,
				$week,
				$month,
				$d['count'],
				$d['totalMoney'],
				-$d['discount'],
				$d['revenue'],
				$d['revenue'],
				0,
				0,
				count($d['customers']),
				count($d['products']),
			);
		}

		return array(
			'headers' => self::headers(),
			'rows' => $rows,
			'keyColumns' => array(0),
		);
	}
}
