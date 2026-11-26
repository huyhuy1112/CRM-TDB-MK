<?php
/*+***********************************************************************************
 * Báo cáo công nợ khách hàng theo hạn → tab CongNoKhachHang
 *
 * Nguồn: vtiger_invoice (balance, duedate, received) + khách
 * Khoá upsert: Mã KH | Mã hoá đơn
 *
 * @date 2026-11-20
 *************************************************************************************/

require_once 'modules/Reports/models/SalesReportData.php';

class Reports_ReceivableAging_Helper {

	const CODE = 'receivable_aging';
	const TAB = 'CongNoKhachHang';

	/** Các nhóm tuổi nợ (số ngày trễ hạn). */
	public static function buckets() {
		return array(
			array('label' => 'Chưa đến hạn', 'max' => -1),
			array('label' => '1-30 ngày', 'min' => 0, 'max' => 30),
			array('label' => '31-60 ngày', 'min' => 31, 'max' => 60),
			array('label' => '61-90 ngày', 'min' => 61, 'max' => 90),
			array('label' => 'Trên 90 ngày', 'min' => 91, 'max' => PHP_INT_MAX),
		);
	}

	public static function headers() {
		return array(
			'Mã KH', 'Khách hàng', 'Số điện thoại', 'Nhóm khách hàng',
			'Mã hoá đơn', 'Ngày hoá đơn', 'Hạn thanh toán', 'Tổng tiền', 'Đã thanh toán', 'Còn nợ',
			'Số ngày trễ', 'Nhóm tuổi nợ', 'Trạng thái',
			'Số hoá đơn của KH', 'Tổng nợ của KH',
		);
	}

	public static function build(PearDatabase $db, $from = '', $to = '') {
		$range = Reports_SalesReportData_Model::resolveRange($from, $to);
		$invoices = Reports_SalesReportData_Model::fetchInvoices($db, $range['from'], $range['to']);
		if (!$invoices) {
			return array('headers' => self::headers(), 'rows' => array(), 'keyColumns' => array(0, 4));
		}

		$accountIds = array();
		$contactIds = array();
		foreach ($invoices as $inv) {
			if ((int)$inv['accountid'] > 0) {
				$accountIds[] = (int)$inv['accountid'];
			}
			if ((int)$inv['contactid'] > 0) {
				$contactIds[] = (int)$inv['contactid'];
			}
		}
		$customers = Reports_SalesReportData_Model::fetchCustomers(
			$db,
			array_values(array_unique($accountIds)),
			array_values(array_unique($contactIds))
		);

		// Tổng nợ toàn bộ theo khách (tính trên tất cả hoá đơn còn nợ, không lọc ngày).
		$debtByCustomer = array();
		$countByCustomer = array();
		$allRs = $db->pquery(
			'SELECT i.invoiceid, i.invoice_no, i.accountid, i.contactid, i.customerno,
					i.total, i.received, i.balance, i.buyer_name, i.mk_customer_phone
			 FROM vtiger_invoice i
				INNER JOIN vtiger_crmentity ce ON ce.crmid = i.invoiceid AND ce.deleted = 0
			 WHERE IFNULL(i.balance, 0) > 0'
		);
		if ($allRs) {
			$count = $db->num_rows($allRs);
			for ($i = 0; $i < $count; $i++) {
				$row = $db->fetchByAssoc($allRs);
				$cust = Reports_SalesReportData_Model::customerOf($row, $customers);
				$code = $cust['code'];
				$debtByCustomer[$code] = round((float)($debtByCustomer[$code] ?? 0) + (float)$row['balance'], 2);
				$countByCustomer[$code] = (int)($countByCustomer[$code] ?? 0) + 1;
			}
		}

		$today = time();
		$rows = array();
		foreach ($invoices as $inv) {
			$balance = round((float)($inv['balance'] ?? 0), 2);
			$total = round((float)($inv['total'] ?? 0), 2);
			$received = round((float)($inv['received'] ?? 0), 2);
			if ($balance <= 0) {
				continue; // đã trả hết → không nằm trong báo cáo công nợ
			}
			$cust = Reports_SalesReportData_Model::customerOf($inv, $customers);
			$invNo = trim((string)$inv['invoice_no']);
			if ($invNo === '') {
				$invNo = 'DH' . (int)$inv['invoiceid'];
			}
			$docDate = trim((string)$inv['invoicedate']);
			$dueDate = trim((string)$inv['duedate']);
			$lateDays = 0;
			if ($dueDate !== '') {
				$dueTs = strtotime($dueDate . ' 23:59:59');
				if ($dueTs && $dueTs < $today) {
					$lateDays = (int)floor(($today - $dueTs) / 86400);
				}
			}
			$bucket = self::bucketOf($lateDays, $dueDate);
			$status = $balance > 0 ? 'Còn nợ' : 'Đã trả';

			$rows[] = array(
				$cust['code'],
				$cust['name'],
				$cust['phone'],
				$cust['group'],
				$invNo,
				$docDate,
				$dueDate,
				$total,
				$received,
				$balance,
				$lateDays,
				$bucket,
				$status,
				(int)($countByCustomer[$cust['code']] ?? 0),
				(float)($debtByCustomer[$cust['code']] ?? 0),
			);
		}

		return array(
			'headers' => self::headers(),
			'rows' => $rows,
			'keyColumns' => array(0, 4),
		);
	}

	/** Xác định nhóm tuổi nợ. */
	protected static function bucketOf($lateDays, $dueDate) {
		if ($dueDate === '') {
			return 'Chưa đến hạn';
		}
		foreach (self::buckets() as $b) {
			if (!isset($b['min'])) {
				continue;
			}
			if ($lateDays >= $b['min'] && $lateDays <= $b['max']) {
				return $b['label'];
			}
		}
		return 'Chưa đến hạn';
	}
}
