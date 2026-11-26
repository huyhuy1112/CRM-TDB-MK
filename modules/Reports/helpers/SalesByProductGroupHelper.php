<?php
/*+***********************************************************************************
 * Báo cáo doanh thu theo nhóm hàng → tab BCBH_NhomHang
 *
 * Nhóm hàng lấy từ vtiger_productsservices.product_group
 * Khoá upsert: Nhóm hàng | Ngày
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Reports/models/SalesReportData.php';

class Reports_SalesByProductGroup_Helper {

	const CODE = 'sales_by_product_group';
	const TAB = 'BCBH_NhomHang';

	public static function headers() {
		return array(
			'Nhóm hàng', 'Ngày', 'Tháng', 'Tuần',
			'SL bán', 'Giá trị niêm yết', 'Doanh thu', 'Doanh thu thuần',
			'Số mã hàng', 'Số hoá đơn', 'Số khách',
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

		// Gom productid theo toàn bộ invoice.
		$productIds = array();
		foreach ($lines as $ls) {
			foreach ($ls as $ln) {
				$productIds[] = (int)$ln['productid'];
			}
		}
		$products = Reports_SalesReportData_Model::fetchProducts($db, array_values(array_unique($productIds)));

		$byGroupDay = array();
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
			$invLines = isset($lines[$invId]) ? $lines[$invId] : array();
			$customer = Reports_SalesReportData_Model::customerOf($inv, $customers);
			$invRevenue = 0.0;
			$invQty = 0.0;
			$invValue = 0.0;
			foreach ($invLines as $ln) {
				$pid = (int)$ln['productid'];
				$prod = isset($products[$pid]) ? $products[$pid] : array('group' => '');
				$group = trim((string)$prod['group']);
				if ($group === '') {
					$group = 'Chưa phân nhóm';
				}
				$key = $group . '|' . $docDate;
				if (!isset($byGroupDay[$key])) {
					$byGroupDay[$key] = array(
						'group' => $group,
						'date' => $docDate,
						'qty' => 0.0, 'listValue' => 0.0, 'revenue' => 0.0,
						'products' => array(), 'invoices' => array(), 'customers' => array(),
					);
					$order[] = $key;
				}
				$qty = (float)($ln['quantity'] ?? 0);
				$revenue = Reports_SalesReportData_Model::lineRevenue($ln);
				$byGroupDay[$key]['qty'] += $qty;
				$byGroupDay[$key]['listValue'] += $qty * (float)($ln['listprice'] ?? 0);
				$byGroupDay[$key]['revenue'] += $revenue;
				$byGroupDay[$key]['products'][$pid] = 1;
				$byGroupDay[$key]['invoices'][$invId] = 1;
				$byGroupDay[$key]['customers'][$customer['code']] = 1;
				$invRevenue += $revenue;
				$invQty += $qty;
				$invValue += $qty * (float)($ln['listprice'] ?? 0);
			}
			if (!$invLines) {
				// Hoá đơn không có dòng → gán vào nhóm "Chưa phân nhóm".
				$group = 'Chưa phân nhóm';
				$key = $group . '|' . $docDate;
				if (!isset($byGroupDay[$key])) {
					$byGroupDay[$key] = array(
						'group' => $group, 'date' => $docDate,
						'qty' => 0.0, 'listValue' => 0.0, 'revenue' => 0.0,
						'products' => array(), 'invoices' => array(), 'customers' => array(),
					);
					$order[] = $key;
				}
				$revenue = (float)($inv['total'] ?? 0);
				$byGroupDay[$key]['qty'] += 1;
				$byGroupDay[$key]['listValue'] += (float)($inv['subtotal'] ?? $revenue);
				$byGroupDay[$key]['revenue'] += $revenue;
				$byGroupDay[$key]['invoices'][$invId] = 1;
				$byGroupDay[$key]['customers'][$customer['code']] = 1;
			}
		}

		$rows = array();
		foreach ($order as $key) {
			$d = $byGroupDay[$key];
			$ts = strtotime($d['date'] . ' 12:00:00');
			$rows[] = array(
				$d['group'],
				$d['date'],
				$ts ? date('m/Y', $ts) : '',
				$ts ? ('Tuần ' . date('W', $ts)) : '',
				$d['qty'],
				$d['listValue'],
				$d['revenue'],
				$d['revenue'],
				count($d['products']),
				count($d['invoices']),
				count($d['customers']),
			);
		}

		return array(
			'headers' => self::headers(),
			'rows' => $rows,
			'keyColumns' => array(0, 1),
		);
	}
}
