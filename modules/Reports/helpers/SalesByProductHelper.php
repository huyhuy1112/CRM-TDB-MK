<?php
/*+***********************************************************************************
 * Báo cáo bán hàng theo hàng hoá → tab BCBH_HangHoa
 *
 * Cấu trúc giống file Excel "BaoCaoBanHangTheoHangHoa":
 *   - Mỗi dòng = 1 dòng hoá đơn của 1 mã hàng
 *   - Cột tổng hợp (SL bán, doanh thu...) lặp lại theo mã hàng như file gốc
 *   - Khoá upsert: Mã hàng | Mã hoá đơn
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Reports/models/SalesReportData.php';

class Reports_SalesByProduct_Helper {

	const CODE = 'sales_by_product';
	const TAB = 'BCBH_HangHoa';

	public static function headers() {
		return array(
			'Nhóm hàng', 'Mã hàng', 'Mã vạch', 'Tên hàng', 'Thương hiệu', 'Đơn vị tính',
			'SL Bán', 'Giá trị niêm yết', 'Doanh thu', 'Chênh lệch',
			'SL trả', 'Giá trị trả', 'Doanh thu thuần',
			'Mã hoá đơn', 'Chi nhánh', 'Thời gian', 'Nhân viên', 'Khách hàng',
			'SL chi tiết', 'Giá trị niêm yết chi tiết', 'Doanh thu chi tiết', 'Chênh lệch chi tiết',
		);
	}

	/**
	 * @return array{headers:array,rows:array,keyColumns:array}
	 */
	public static function build(PearDatabase $db, $from = '', $to = '') {
		$range = Reports_SalesReportData_Model::resolveRange($from, $to);
		$invoices = Reports_SalesReportData_Model::fetchInvoices($db, $range['from'], $range['to']);
		if (!$invoices) {
			return array('headers' => self::headers(), 'rows' => array(), 'keyColumns' => array(1, 13));
		}

		$invoiceIds = array();
		foreach ($invoices as $inv) {
			$invoiceIds[] = (int)$inv['invoiceid'];
		}
		$lines = Reports_SalesReportData_Model::fetchInvoiceLines($db, $invoiceIds);

		// Gom productid + customer + user để tra 1 lần.
		$productIds = array();
		foreach ($lines as $ls) {
			foreach ($ls as $ln) {
				$productIds[] = (int)$ln['productid'];
			}
		}
		$productIds = array_values(array_unique($productIds));
		$products = Reports_SalesReportData_Model::fetchProducts($db, $productIds);

		$accountIds = array();
		$contactIds = array();
		$userIds = array();
		foreach ($invoices as $inv) {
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
		$customers = Reports_SalesReportData_Model::fetchCustomers(
			$db,
			array_values(array_unique($accountIds)),
			array_values(array_unique($contactIds))
		);
		$users = Reports_SalesReportData_Model::fetchUsers($db, array_values(array_unique($userIds)));
		$warehouses = Reports_SalesReportData_Model::fetchWarehouses($db);

		$rows = array();
		foreach ($invoices as $inv) {
			$invId = (int)$inv['invoiceid'];
			$invLines = isset($lines[$invId]) ? $lines[$invId] : array();
			if (!$invLines) {
				continue;
			}
			$customer = Reports_SalesReportData_Model::customerOf($inv, $customers);
			$staff = isset($users[(int)$inv['owner_id']]) ? $users[(int)$inv['owner_id']] : '';
			$invoiceNo = trim((string)$inv['invoice_no']);
			if ($invoiceNo === '') {
				$invoiceNo = 'DH' . $invId;
			}
			$docDate = trim((string)$inv['invoicedate']);
			if ($docDate === '') {
				$docDate = substr((string)$inv['createdtime'], 0, 10);
			}
			$branch = 'Chi nhánh trung tâm';

			// Gom theo mã hàng trong 1 hoá đơn (1 SKU có thể nhiều dòng).
			$byProduct = array();
			$order = array();
			foreach ($invLines as $ln) {
				$pid = (int)$ln['productid'];
				if (!isset($byProduct[$pid])) {
					$byProduct[$pid] = array(
						'qty' => 0.0, 'listValue' => 0.0, 'revenue' => 0.0, 'discount' => 0.0,
					);
					$order[] = $pid;
				}
				$qty = (float)$ln['quantity'];
				$listPrice = (float)$ln['listprice'];
				$disc = Reports_SalesReportData_Model::lineDiscount($ln);
				$byProduct[$pid]['qty'] += $qty;
				$byProduct[$pid]['listValue'] += $qty * $listPrice;
				$byProduct[$pid]['revenue'] += Reports_SalesReportData_Model::lineRevenue($ln);
				$byProduct[$pid]['discount'] += $disc;
			}

			foreach ($order as $pid) {
				$agg = $byProduct[$pid];
				$prod = isset($products[$pid]) ? $products[$pid] : array(
					'sku' => '', 'name' => '', 'group' => '', 'brand' => '', 'unit' => '', 'type' => '',
				);
				$sku = trim($prod['sku']);
				if ($sku === '') {
					$sku = 'PID-' . $pid;
				}
				$revenue = round($agg['revenue'], 2);
				$listValue = round($agg['listValue'], 2);
				// Chênh lệch = giá trị niêm yết − doanh thu (sau giảm giá).
				$diff = round($listValue - $revenue, 2);

				$rows[] = array(
					$prod['group'],
					$sku,
					'', // Mã vạch — CRM chưa có trường barcode đáng tin cậy
					$prod['name'],
					$prod['brand'],
					$prod['unit'],
					$agg['qty'],
					$listValue,
					$revenue,
					$diff,
					0, // SL trả — CRM chưa tách bảng hàng trả
					0, // Giá trị trả
					$revenue, // Doanh thu thuần (chưa có hàng trả)
					$invoiceNo,
					$branch,
					$docDate,
					$staff,
					$customer['name'],
					$agg['qty'],
					$listValue,
					$revenue,
					$diff,
				);
			}
		}

		return array(
			'headers' => self::headers(),
			'rows' => $rows,
			'keyColumns' => array(1, 13),
		);
	}
}
