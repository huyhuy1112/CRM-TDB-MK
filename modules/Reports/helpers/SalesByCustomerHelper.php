<?php
/*+***********************************************************************************
 * Báo cáo bán hàng theo khách hàng → tab BCBH_KhachHang
 *
 * Cấu trúc giống file Excel "BaoCaoBanHangTheoKhach":
 *   - Cột tổng hợp khách (SL đơn bán, doanh thu, giảm giá HĐ, doanh thu thuần)
 *   - Cột chi tiết giao dịch (mã giao dịch, thời gian, nhân viên, doanh thu giao dịch)
 *   - Khoá upsert: Mã KH | Mã giao dịch
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Reports/models/SalesReportData.php';

class Reports_SalesByCustomer_Helper {

	const CODE = 'sales_by_customer';
	const TAB = 'BCBH_KhachHang';

	public static function headers() {
		return array(
			'Mã KH', 'Khách hàng', 'Số điện thoại', 'Nhóm khách hàng',
			'SL đơn bán', 'Tổng tiền', 'Giảm giá HĐ', 'Doanh thu',
			'SL đơn trả', 'Giá trị trả', 'Doanh thu thuần',
			'Mã giao dịch', 'Thời gian (theo giao dịch)', 'Nhân viên',
			'SL giao dịch (theo giao dịch)', 'Tổng tiền hàng (theo giao dịch)',
			'Giảm giá (theo giao dịch)', 'Doanh thu (theo giao dịch)',
		);
	}

	/**
	 * @return array{headers:array,rows:array,keyColumns:array}
	 */
	public static function build(PearDatabase $db, $from = '', $to = '') {
		$range = Reports_SalesReportData_Model::resolveRange($from, $to);
		$invoices = Reports_SalesReportData_Model::fetchInvoices($db, $range['from'], $range['to']);
		if (!$invoices) {
			return array('headers' => self::headers(), 'rows' => array(), 'keyColumns' => array(0, 11));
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

		// Gom theo mã khách → thông tin tổng hợp.
		$byCustomer = array();
		$order = array();
		foreach ($invoices as $inv) {
			$invId = (int)$inv['invoiceid'];
			$customer = Reports_SalesReportData_Model::customerOf($inv, $customers);
			$code = $customer['code'];
			if (!isset($byCustomer[$code])) {
				$byCustomer[$code] = array(
					'customer' => $customer,
					'orderCount' => 0,
					'totalMoney' => 0.0,
					'discount' => 0.0,
					'revenue' => 0.0,
				);
				$order[] = $code;
			}
			$invLines = isset($lines[$invId]) ? $lines[$invId] : array();

			// Doanh thu của hoá đơn = tổng doanh thu các dòng.
			$lineRevenue = 0.0;
			$lineDiscount = 0.0;
			$lineQty = 0.0;
			foreach ($invLines as $ln) {
				$lineRevenue += Reports_SalesReportData_Model::lineRevenue($ln);
				$lineDiscount += Reports_SalesReportData_Model::lineDiscount($ln);
				$lineQty += (float)($ln['quantity'] ?? 0);
			}
			// Nếu hoá đơn không có dòng → lấy từ header.
			if (!$invLines) {
				$lineRevenue = (float)($inv['total'] ?? 0);
				$lineDiscount = abs((float)($inv['discount_amount'] ?? 0));
				$lineQty = 1;
			}

			$byCustomer[$code]['orderCount']++;
			$byCustomer[$code]['totalMoney'] += (float)($inv['subtotal'] ?? $lineRevenue);
			$byCustomer[$code]['discount'] += $lineDiscount;
			$byCustomer[$code]['revenue'] += $lineRevenue;

			$invNo = trim((string)$inv['invoice_no']);
			if ($invNo === '') {
				$invNo = 'DH' . $invId;
			}
			$docDate = trim((string)$inv['invoicedate']);
			if ($docDate === '') {
				$docDate = substr((string)$inv['createdtime'], 0, 10);
			}
			$staff = isset($users[(int)$inv['owner_id']]) ? $users[(int)$inv['owner_id']] : '';

			$rows[] = array(
				$code,
				$customer['name'],
				$customer['phone'],
				$customer['group'],
				$byCustomer[$code]['orderCount'],   // SL đơn bán (tổng hợp tới thời điểm hiện tại)
				$byCustomer[$code]['totalMoney'],
				-$byCustomer[$code]['discount'],    // file gốc dùng số âm cho giảm giá
				$byCustomer[$code]['revenue'],
				0,                                   // SL đơn trả — CRM chưa tách bảng hàng trả
				0,                                   // Giá trị trả
				$byCustomer[$code]['revenue'],       // Doanh thu thuần
				$invNo,
				$docDate,
				$staff,
				$lineQty,
				$lineRevenue,
				-$lineDiscount,
				$lineRevenue,
			);
		}

		return array(
			'headers' => self::headers(),
			'rows' => $rows,
			'keyColumns' => array(0, 11),
		);
	}
}
