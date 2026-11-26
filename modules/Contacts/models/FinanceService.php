<?php
/*+***********************************************************************************
 * Contacts — Tài chính khách hàng (nợ cần thu / lịch sử đặt hàng).
 *
 * - getOrders()   : danh sách đơn hàng (SalesOrder) của khách + công nợ từng đơn.
 * - getSummary()  : tổng nợ cần thu (còn phải thu) + lịch sử điều chỉnh nợ.
 * - applyPaymentDiscount() : chiết khấu thanh toán (cộng thêm vào chiết khấu tổng của đơn).
 * - adjustDebt()  : điều chỉnh nợ (tăng/giảm) kèm ngày + mô tả.
 *
 * Dữ liệu lưu ở 2 bảng phụ:
 *   vtiger_mk_contact_payment_discount : lịch sử chiết khấu thanh toán theo đơn.
 *   vtiger_mk_contact_debt_adjust      : lịch sử điều chỉnh nợ của khách.
 *************************************************************************************/

class Contacts_FinanceService {

	/** Đơn hàng của khách (mỗi đơn 1 dòng) */
	public static function getOrders($contactId) {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			return array();
		}
		$db = PearDatabase::getInstance();
		require_once 'modules/SalesOrder/helpers/OrderMoney.php';
		SalesOrder_OrderMoney_Helper::ensureSchema();
		$res = self::queryOrders($db, $contactId);
		if ($res === null) {
			return array();
		}
		$rows = array();
		for ($i = 0; $i < $db->num_rows($res); $i++) {
			$soId = (int)$db->query_result($res, $i, 'salesorderid');
			$total = (float)$db->query_result($res, $i, 'total');
			$soReceived = (float)$db->query_result($res, $i, 'received');
			if ($soReceived < 0) {
				$soReceived = 0;
			}
			// Prefer max(SO.received, Invoice.received) — Invoice was historically the only
			// place PaymentFollowUp could write when SO lacked a `balance` column.
			$invReceived = 0.0;
			try {
				$invReceived = (float)$db->query_result($res, $i, 'inv_received');
			} catch (Exception $e) {
				$invReceived = 0.0;
			}
			if ($invReceived < 0) {
				$invReceived = 0;
			}
			$received = max($soReceived, $invReceived);
			$remaining = $total - $received;
			if ($remaining < 0) {
				$remaining = 0;
			}
			$paymentDiscount = self::paymentDiscountForOrder($soId);
			$baseDiscount = self::baseDiscount(
				(float)$db->query_result($res, $i, 'subtotal'),
				(float)$db->query_result($res, $i, 'discount_amount'),
				(float)$db->query_result($res, $i, 'discount_percent'),
				$paymentDiscount
			);
			// Chiết khấu đang lưu trên đơn = chiết khấu gốc + chiết khấu thanh toán đã áp dụng.
			$totalDiscount = $baseDiscount + $paymentDiscount;
			$misa = SalesOrder_OrderMoney_Helper::misaLockInfo($soId);
			// Tiền khách chuyển dư (trả nhiều hơn tổng tiền đơn) — lưu riêng trong sổ cái.
			$surplus = SalesOrder_OrderMoney_Helper::currentSurplus($soId);
			$rows[] = array(
				'id' => $soId,
				'order_no' => trim(decode_html((string)$db->query_result($res, $i, 'salesorder_no'))),
				'subject' => trim(decode_html((string)$db->query_result($res, $i, 'subject'))),
				'status' => trim(decode_html((string)$db->query_result($res, $i, 'sostatus'))),
				'date' => self::formatDate((string)$db->query_result($res, $i, 'createdtime')),
				'due_date' => self::formatDate((string)$db->query_result($res, $i, 'mk_due_date')),
				'total' => $total,
				'paid' => $received,
				'remaining' => $remaining,
				'surplus' => $surplus,
				'base_discount' => $baseDiscount,
				'payment_discount' => $paymentDiscount,
				'total_discount' => $totalDiscount,
				'misa_locked' => !empty($misa['locked']),
				'misa_lock_reason' => isset($misa['reason']) ? (string)$misa['reason'] : '',
				'misa_status' => isset($misa['status']) ? (string)$misa['status'] : '',
				'editable' => empty($misa['locked']),
				'total_display' => CurrencyField::convertToUserFormat($total, null, true),
				'paid_display' => CurrencyField::convertToUserFormat($received, null, true),
				'remaining_display' => CurrencyField::convertToUserFormat($remaining, null, true),
				'surplus_display' => CurrencyField::convertToUserFormat($surplus, null, true),
				'base_discount_display' => CurrencyField::convertToUserFormat($baseDiscount, null, true),
				'payment_discount_display' => CurrencyField::convertToUserFormat($paymentDiscount, null, true),
				'total_discount_display' => CurrencyField::convertToUserFormat($totalDiscount, null, true),
				'payments' => self::paymentsForOrder($soId),
			);
		}
		return $rows;
	}

	/**
	 * Query đơn hàng của khách.
	 * Tự động bỏ cột mk_due_date nếu schema chưa có (môi trường cũ).
	 */
	protected static function queryOrders($db, $contactId) {
		$contactId = (int)$contactId;
		$hasDueDate = self::hasColumn($db, 'vtiger_salesorder', 'mk_due_date');
		$dueSelect = $hasDueDate ? 'so.mk_due_date,' : "'' AS mk_due_date,";
		// Latest non-deleted Invoice.received per SO (subquery) — heal stale SO.received in UI.
		$sql =
			'SELECT so.salesorderid, so.salesorder_no, so.subject, so.total, so.subtotal,
					so.received, so.discount_amount, so.discount_percent, so.sostatus,
					' . $dueSelect . ' so.contactid, ce.createdtime,
					COALESCE((
						SELECT inv.received FROM vtiger_invoice inv
							INNER JOIN vtiger_crmentity ice ON ice.crmid = inv.invoiceid AND ice.deleted = 0
						 WHERE inv.salesorderid = so.salesorderid
						 ORDER BY inv.invoiceid DESC LIMIT 1
					), 0) AS inv_received
			 FROM vtiger_salesorder so
				INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE so.contactid = ?
				 OR so.salesorderid IN (
					SELECT relcrmid FROM vtiger_crmentityrel
					 WHERE crmid = ? AND relmodule = \'SalesOrder\' AND module = \'Contacts\'
				 )
				 OR so.salesorderid IN (
					SELECT crmid FROM vtiger_crmentityrel
					 WHERE relcrmid = ? AND relmodule = \'Contacts\' AND module = \'SalesOrder\'
				 )
			 ORDER BY ce.createdtime DESC, so.salesorderid DESC';
		try {
			return $db->pquery($sql, array($contactId, $contactId, $contactId));
		} catch (Exception $e) {
			return null;
		}
	}

	protected static function hasColumn($db, $table, $column) {
		static $cache = array();
		$key = $table . '.' . $column;
		if (isset($cache[$key])) {
			return $cache[$key];
		}
		$has = false;
		try {
			$res = $db->pquery('SHOW COLUMNS FROM ' . $table . ' LIKE ?', array($column));
			$has = ($res && $db->num_rows($res) > 0);
		} catch (Exception $e) {
			$has = false;
		}
		$cache[$key] = $has;
		return $has;
	}

	/** Chi tiết 1 đơn (để popup từ trang khách hàng). */
	public static function getOrderDetail($contactId, $salesOrderId) {
		$contactId = (int)$contactId;
		$salesOrderId = (int)$salesOrderId;
		if ($salesOrderId <= 0) {
			return null;
		}
		$orders = self::getOrders($contactId);
		$order = null;
		foreach ($orders as $o) {
			if ($o['id'] === $salesOrderId) {
				$order = $o;
				break;
			}
		}
		if ($order === null) {
			return null;
		}
		$order['lines'] = self::orderLines($salesOrderId);
		return $order;
	}

	protected static function orderLines($salesOrderId) {
		$salesOrderId = (int)$salesOrderId;
		if ($salesOrderId <= 0) {
			return array();
		}
		$db = PearDatabase::getInstance();
		$res = $db->pquery(
			"SELECT ipr.quantity, ipr.listprice, ipr.discount_amount, ipr.discount_percent,
				COALESCE(p.productname, s.servicename, CONCAT('SP #', ipr.productid)) AS productname
			 FROM vtiger_inventoryproductrel ipr
				LEFT JOIN vtiger_products p ON p.productid = ipr.productid
				LEFT JOIN vtiger_service s ON s.serviceid = ipr.productid
			 WHERE ipr.id = ? ORDER BY ipr.sequence_no ASC, ipr.lineitem_id ASC",
			array($salesOrderId)
		);
		$out = array();
		for ($i = 0; $i < $db->num_rows($res); $i++) {
			$qty = (float)$db->query_result($res, $i, 'quantity');
			$listPrice = (float)$db->query_result($res, $i, 'listprice');
			$discount = (float)$db->query_result($res, $i, 'discount_amount');
			$percent = (float)$db->query_result($res, $i, 'discount_percent');
			$lineDiscount = $discount > 0 ? $discount : (($percent > 0) ? ($qty * $listPrice * $percent / 100.0) : 0.0);
			$out[] = array(
				'product' => trim(decode_html((string)$db->query_result($res, $i, 'productname'))),
				'qty' => (int)round($qty),
				'list_price' => $listPrice,
				'discount' => $lineDiscount,
				'value' => max(0.0, ($qty * $listPrice) - $lineDiscount),
				'value_display' => CurrencyField::convertToUserFormat(max(0.0, ($qty * $listPrice) - $lineDiscount), null, true),
			);
		}
		return $out;
	}

	/** Tổng nợ cần thu + lịch sử điều chỉnh nợ */
	public static function getSummary($contactId) {
		$contactId = (int)$contactId;
		$orders = self::getOrders($contactId);
		$sumTotal = 0.0;
		$sumPaid = 0.0;
		$sumRemaining = 0.0;
		$sumDiscount = 0.0;
		$sumSurplus = 0.0;
		foreach ($orders as $o) {
			$sumTotal += $o['total'];
			$sumPaid += $o['paid'];
			$sumRemaining += $o['remaining'];
			$sumDiscount += $o['total_discount'];
			$sumSurplus += isset($o['surplus']) ? (float) $o['surplus'] : 0.0;
		}
		$adjustments = self::listAdjustments($contactId);
		$adjustSum = 0.0;
		foreach ($adjustments as $a) {
			$adjustSum += $a['amount'];
		}
		$receivable = $sumRemaining + $adjustSum;
		if ($receivable < 0) {
			$receivable = 0;
		}
		return array(
			'contact_id' => $contactId,
			'orders' => $orders,
			'order_count' => count($orders),
			'total' => $sumTotal,
			'paid' => $sumPaid,
			'remaining' => $sumRemaining,
			'surplus' => $sumSurplus,
			'discount_total' => $sumDiscount,
			'adjustments' => $adjustments,
			'adjustment_total' => $adjustSum,
			'receivable' => $receivable,
			'has_debt' => $receivable > 0,
			'total_display' => CurrencyField::convertToUserFormat($sumTotal, null, true),
			'paid_display' => CurrencyField::convertToUserFormat($sumPaid, null, true),
			'remaining_display' => CurrencyField::convertToUserFormat($sumRemaining, null, true),
			'receivable_display' => CurrencyField::convertToUserFormat($receivable, null, true),
			'adjustment_display' => CurrencyField::convertToUserFormat($adjustSum, null, true),
			'surplus_display' => CurrencyField::convertToUserFormat($sumSurplus, null, true),
		);
	}

	/**
	 * Chiết khấu thanh toán: chọn đơn + số tiền chiết khấu thêm cho từng đơn.
	 * Chiết khấu tổng của đơn = chiết khấu gốc + chiết khấu thanh toán.
	 * Đồng bộ xuống Invoice qua OrderMoney.
	 */
	public static function applyPaymentDiscount($contactId, array $items, $note = '') {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			throw new Exception('Thiếu khách hàng.');
		}
		if (empty($items)) {
			throw new Exception('Chưa chọn đơn hàng nào.');
		}
		$validIds = array();
		foreach (self::getOrders($contactId) as $o) {
			$validIds[$o['id']] = $o;
		}
		require_once 'modules/SalesOrder/helpers/OrderMoney.php';
		self::ensureTables();
		$applied = array();
		$note = trim(decode_html((string)$note));
		foreach ($items as $item) {
			$soId = isset($item['order_id']) ? (int)$item['order_id'] : 0;
			$amount = isset($item['amount']) ? (float)$item['amount'] : 0.0;
			if ($soId <= 0 || !isset($validIds[$soId])) {
				continue;
			}
			if ($amount <= 0) {
				continue;
			}
			$lock = SalesOrder_OrderMoney_Helper::misaLockInfo($soId);
			if (!empty($lock['locked'])) {
				throw new Exception($lock['reason']);
			}
			$orderSnap = $validIds[$soId];
			$base = (float)$orderSnap['base_discount'];
			$currentDiscount = (float)$orderSnap['total_discount'];
			try {
				$result = SalesOrder_OrderMoney_Helper::applyPaymentDiscountDelta($soId, $amount);
			} catch (Exception $e) {
				continue;
			}
			$amountApplied = isset($result['delta']) ? (float)$result['delta'] : $amount;
			if ($amountApplied <= 0) {
				continue;
			}
			self::insertPaymentDiscount($contactId, $soId, $amountApplied, $note);
			$applied[] = array(
				'order_id' => $soId,
				'amount' => $amountApplied,
				'discount_before' => $currentDiscount,
				'discount_after' => isset($result['discount_after']) ? (float)$result['discount_after'] : ($currentDiscount + $amountApplied),
				'base_discount' => $base,
			);
		}
		if (empty($applied)) {
			throw new Exception('Không có đơn hàng hợp lệ để cộng chiết khấu.');
		}
		return $applied;
	}

	/**
	 * Absolute set of Đã trả on a contact's SalesOrder (+ linked Invoice + ledger).
	 *
	 * @param string $method Hình thức thanh toán: ''|cash|transfer
	 * @throws Exception
	 */
	public static function updateOrderPaid($contactId, $salesOrderId, $paidAmount, $method = '') {
		$contactId = (int)$contactId;
		$salesOrderId = (int)$salesOrderId;
		$paidAmount = max(0.0, (float)$paidAmount);
		if ($contactId <= 0 || $salesOrderId <= 0) {
			throw new Exception('Thiếu khách hàng hoặc đơn hàng.');
		}
		self::assertOrderBelongsToContact($contactId, $salesOrderId);
		require_once 'modules/SalesOrder/helpers/OrderMoney.php';
		return SalesOrder_OrderMoney_Helper::setPaid($salesOrderId, $paidAmount, array(
			'method' => (string)$method,
		));
	}

	/**
	 * Absolute set of Chiết khấu thanh toán (payment_only).
	 * Base discount stays intact; SO.discount_amount = base + paymentDiscount.
	 * @throws Exception
	 */
	public static function updateOrderDiscount($contactId, $salesOrderId, $paymentDiscountAbsolute) {
		$contactId = (int)$contactId;
		$salesOrderId = (int)$salesOrderId;
		$paymentDiscountAbsolute = max(0.0, (float)$paymentDiscountAbsolute);
		if ($contactId <= 0 || $salesOrderId <= 0) {
			throw new Exception('Thiếu khách hàng hoặc đơn hàng.');
		}
		$order = self::assertOrderBelongsToContact($contactId, $salesOrderId);
		require_once 'modules/SalesOrder/helpers/OrderMoney.php';
		$currentPayment = (float)$order['payment_discount'];
		$delta = $paymentDiscountAbsolute - $currentPayment;
		if (abs($delta) < 0.5) {
			return array(
				'salesorderid' => $salesOrderId,
				'payment_discount' => $currentPayment,
				'unchanged' => true,
			);
		}
		$result = SalesOrder_OrderMoney_Helper::applyPaymentDiscountDelta($salesOrderId, $delta);
		$appliedDelta = isset($result['delta']) ? (float)$result['delta'] : $delta;
		if (abs($appliedDelta) >= 0.5) {
			self::ensureTables();
			self::insertPaymentDiscount(
				$contactId,
				$salesOrderId,
				$appliedDelta,
				'Chỉnh CK thanh toán từ tab Tài chính'
			);
		}
		return array(
			'salesorderid' => $salesOrderId,
			'payment_discount_before' => $currentPayment,
			'payment_discount_after' => $currentPayment + $appliedDelta,
			'delta' => $appliedDelta,
			'discount_after' => isset($result['discount_after']) ? (float)$result['discount_after'] : null,
			'total_after' => isset($result['total_after']) ? (float)$result['total_after'] : null,
		);
	}

	/**
	 * @return array order row from getOrders
	 * @throws Exception
	 */
	protected static function assertOrderBelongsToContact($contactId, $salesOrderId) {
		$contactId = (int)$contactId;
		$salesOrderId = (int)$salesOrderId;
		foreach (self::getOrders($contactId) as $o) {
			if ((int)$o['id'] === $salesOrderId) {
				return $o;
			}
		}
		throw new Exception('Đơn hàng không thuộc khách hàng này.');
	}

	/** Điều chỉnh nợ: amount > 0 = tăng nợ, amount < 0 = giảm nợ. */
	public static function adjustDebt($contactId, $amount, $date = '', $description = '') {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			throw new Exception('Thiếu khách hàng.');
		}
		$amount = (float)$amount;
		if (abs($amount) < 0.5) {
			throw new Exception('Số tiền điều chỉnh không hợp lệ.');
		}
		self::ensureTables();
		$db = PearDatabase::getInstance();
		global $current_user;
		$userId = (!empty($current_user) && !empty($current_user->id)) ? (int)$current_user->id : 0;
		$date = trim((string)$date);
		if ($date === '') {
			$date = date('Y-m-d');
		}
		$description = trim(decode_html((string)$description));
		$db->pquery(
			'INSERT INTO vtiger_mk_contact_debt_adjust (contactid, amount, adj_date, description, createdtime, userid)
			 VALUES (?, ?, ?, ?, ?, ?)',
			array($contactId, $amount, $date, $description, date('Y-m-d H:i:s'), $userId)
		);
		return true;
	}

	public static function listAdjustments($contactId) {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			return array();
		}
		self::ensureTables();
		$db = PearDatabase::getInstance();
		$res = null;
		try {
			$res = $db->pquery(
				'SELECT adjustid, amount, adj_date, description, createdtime FROM vtiger_mk_contact_debt_adjust
				 WHERE contactid = ? ORDER BY adjustid DESC',
				array($contactId)
			);
		} catch (Exception $e) {
			return array();
		}
		if (!$res) {
			return array();
		}
		$out = array();
		for ($i = 0; $i < $db->num_rows($res); $i++) {
			$amount = (float)$db->query_result($res, $i, 'amount');
			$out[] = array(
				'id' => (int)$db->query_result($res, $i, 'adjustid'),
				'amount' => $amount,
				'amount_display' => CurrencyField::convertToUserFormat($amount, null, true),
				'direction' => $amount >= 0 ? 'increase' : 'decrease',
				'date' => self::formatDate((string)$db->query_result($res, $i, 'adj_date')),
				'description' => trim(decode_html((string)$db->query_result($res, $i, 'description'))),
				'created' => self::formatDate((string)$db->query_result($res, $i, 'createdtime')),
			);
		}
		return $out;
	}

	public static function ensureTables() {
		static $done = false;
		if ($done) {
			return;
		}
		$db = PearDatabase::getInstance();
		try {
			$db->pquery(
				'CREATE TABLE IF NOT EXISTS vtiger_mk_contact_payment_discount (
					discountid INT NOT NULL AUTO_INCREMENT,
					contactid INT NOT NULL,
					salesorderid INT NOT NULL,
					amount DECIMAL(25,8) NOT NULL DEFAULT 0,
					note TEXT NULL,
					createdtime DATETIME NOT NULL,
					userid INT NOT NULL DEFAULT 0,
					PRIMARY KEY (discountid),
					KEY mk_contact_discount_contact (contactid, discountid),
					KEY mk_contact_discount_so (salesorderid)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				array()
			);
			$db->pquery(
				'CREATE TABLE IF NOT EXISTS vtiger_mk_contact_debt_adjust (
					adjustid INT NOT NULL AUTO_INCREMENT,
					contactid INT NOT NULL,
					amount DECIMAL(25,8) NOT NULL DEFAULT 0,
					adj_date DATE NULL,
					description TEXT NULL,
					createdtime DATETIME NOT NULL,
					userid INT NOT NULL DEFAULT 0,
					PRIMARY KEY (adjustid),
					KEY mk_contact_debt_contact (contactid, adjustid)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				array()
			);
		} catch (Exception $e) {
			// Thiếu quyền tạo bảng hoặc bảng đã tồn tại ở schema khác -> bỏ qua, các lệnh gọi sau sẽ báo lỗi rõ ràng.
			$done = false;
			return;
		}
		$done = true;
	}

	protected static function paymentDiscountForOrder($salesOrderId) {
		$salesOrderId = (int)$salesOrderId;
		if ($salesOrderId <= 0) {
			return 0.0;
		}
		self::ensureTables();
		$db = PearDatabase::getInstance();
		$res = null;
		try {
			$res = $db->pquery(
				'SELECT COALESCE(SUM(amount), 0) AS total FROM vtiger_mk_contact_payment_discount WHERE salesorderid = ?',
				array($salesOrderId)
			);
		} catch (Exception $e) {
			return 0.0;
		}
		if (!$res || $db->num_rows($res) < 1) {
			return 0.0;
		}
		return (float)$db->query_result($res, 0, 'total');
	}

	protected static function insertPaymentDiscount($contactId, $salesOrderId, $amount, $note) {
		global $current_user;
		$userId = (!empty($current_user) && !empty($current_user->id)) ? (int)$current_user->id : 0;
		$db = PearDatabase::getInstance();
		$db->pquery(
			'INSERT INTO vtiger_mk_contact_payment_discount (contactid, salesorderid, amount, note, createdtime, userid)
			 VALUES (?, ?, ?, ?, ?, ?)',
			array((int)$contactId, (int)$salesOrderId, (float)$amount, $note, date('Y-m-d H:i:s'), $userId)
		);
	}

	protected static function paymentsForOrder($salesOrderId) {
		$salesOrderId = (int)$salesOrderId;
		if ($salesOrderId <= 0) {
			return array();
		}
		try {
			require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
			$ledger = SalesOrder_PaymentLedger_Helper::listForOrder($salesOrderId);
			return isset($ledger['rows']) && is_array($ledger['rows']) ? $ledger['rows'] : array();
		} catch (Exception $e) {
			return array();
		}
	}

	/**
	 * Nhận danh sách chiết khấu theo nhiều định dạng:
	 *   - "12:200000|15:150000" (định dạng gửi từ JS)
	 *   - JSON array: [{"order_id":12,"amount":200000}]
	 *   - Mảng PHP: [['order_id' => 12, 'amount' => 200000]]
	 */
	public static function parseItems($raw) {
		$out = array();
		if (is_string($raw)) {
			$raw = trim($raw);
			if ($raw === '') {
				return $out;
			}
			if ($raw[0] === '[' || $raw[0] === '{') {
				$decoded = json_decode($raw, true);
				$raw = is_array($decoded) ? $decoded : array();
			} else {
				$raw = explode('|', $raw);
			}
		}
		if (!is_array($raw)) {
			return $out;
		}
		foreach ($raw as $item) {
			if (is_array($item)) {
				$orderId = isset($item['order_id']) ? (int)$item['order_id'] : 0;
				$amount = isset($item['amount']) ? (float)$item['amount'] : 0.0;
			} else {
				$parts = explode(':', (string)$item);
				$orderId = isset($parts[0]) ? (int)$parts[0] : 0;
				$amount = isset($parts[1]) ? (float)$parts[1] : 0.0;
			}
			if ($orderId > 0 && $amount > 0) {
				$out[] = array('order_id' => $orderId, 'amount' => $amount);
			}
		}
		return $out;
	}

	/**
	 * Chiết khấu hiện đang ghi trên đơn (số tiền, quy đổi từ % nếu cần).
	 * Đây là giá trị đã bao gồm cả chiết khấu thanh toán đã áp dụng.
	 */
	protected static function currentDiscount($subtotal, $discountAmount, $discountPercent) {
		$subtotal = (float)$subtotal;
		$discountAmount = (float)$discountAmount;
		$discountPercent = (float)$discountPercent;
		if ($discountAmount > 0) {
			return $discountAmount;
		}
		if ($discountPercent > 0 && $subtotal > 0) {
			return $subtotal * $discountPercent / 100.0;
		}
		return 0.0;
	}

	/**
	 * Chiết khấu gốc của đơn (số tiền, quy đổi từ % nếu cần).
	 *
	 * Lưu ý: sau khi áp dụng chiết khấu thanh toán, cột `discount_amount` của đơn
	 * đã bao gồm số tiền chiết khấu thanh toán. Vì vậy phải trừ lại phần đã áp dụng
	 * để không tính trùng 2 lần.
	 */
	protected static function baseDiscount($subtotal, $discountAmount, $discountPercent, $appliedPaymentDiscount = 0.0) {
		$subtotal = (float)$subtotal;
		$discountAmount = (float)$discountAmount;
		$discountPercent = (float)$discountPercent;
		$appliedPaymentDiscount = (float)$appliedPaymentDiscount;
		if ($discountAmount > 0) {
			$base = $discountAmount - $appliedPaymentDiscount;
			return $base > 0 ? $base : 0.0;
		}
		if ($discountPercent > 0 && $subtotal > 0) {
			return $subtotal * $discountPercent / 100.0;
		}
		return 0.0;
	}

	protected static function formatDate($raw) {
		$raw = trim((string)$raw);
		if ($raw === '' || $raw === '0000-00-00 00:00:00' || $raw === '0000-00-00') {
			return '';
		}
		$time = strtotime($raw);
		if ($time === false) {
			return $raw;
		}
		return date('d/m/Y', $time);
	}
}
