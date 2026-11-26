<?php
/*+***********************************************************************************
 * Single source of truth for order money (Đã trả / Chiết khấu) across
 * SalesOrder ↔ Invoice. Used by Contacts Finance, PaymentFollowUp, InvoiceHandler.
 *
 * - setPaid($soId, $absolutePaid): absolute overwrite of received on SO + Invoice.
 * - applyPaymentDiscountDelta($soId, $delta): add/remove payment-discount portion.
 * - syncPaidFromInvoice / syncMoneyToInvoices: keep both modules aligned.
 * - isMisaLocked($soId): block edits when mk_misa_voucher.status = published.
 *************************************************************************************/

class SalesOrder_OrderMoney_Helper {

	const MISA_LOCKED_STATUSES = array('published');

	/** @var array<string,bool> */
	protected static $columnCache = array();

	/** @var bool|null */
	protected static $schemaReady = null;

	public static function ensureSchema() {
		if (self::$schemaReady === true) {
			return;
		}
		$db = PearDatabase::getInstance();
		// vtiger_salesorder historically lacked `balance` — PaymentFollowUp wrote it and the
		// whole UPDATE failed, so SO.received never got updated. Add the column idempotently.
		if (!self::hasColumn('vtiger_salesorder', 'balance')) {
			try {
				$db->pquery(
					'ALTER TABLE vtiger_salesorder ADD COLUMN balance DECIMAL(25,8) DEFAULT NULL',
					array()
				);
				self::$columnCache['vtiger_salesorder.balance'] = true;
			} catch (Exception $e) {
				/* ignore — later writes fall back to received-only */
			}
		}
		self::$schemaReady = true;
	}

	public static function hasColumn($table, $column) {
		$key = $table . '.' . $column;
		if (isset(self::$columnCache[$key])) {
			return self::$columnCache[$key];
		}
		$has = false;
		try {
			$db = PearDatabase::getInstance();
			$res = $db->pquery('SHOW COLUMNS FROM ' . $table . ' LIKE ?', array($column));
			$has = ($res && $db->num_rows($res) > 0);
		} catch (Exception $e) {
			$has = false;
		}
		self::$columnCache[$key] = $has;
		return $has;
	}

	public static function isMisaLocked($salesOrderId) {
		$info = self::misaLockInfo($salesOrderId);
		return !empty($info['locked']);
	}

	/**
	 * @return array{locked:bool,reason:string,status:string}
	 */
	public static function misaLockInfo($salesOrderId) {
		$out = array('locked' => false, 'reason' => '', 'status' => '');
		$salesOrderId = (int) $salesOrderId;
		if ($salesOrderId <= 0) {
			return $out;
		}
		try {
			$db = PearDatabase::getInstance();
			$tbl = $db->pquery("SHOW TABLES LIKE 'mk_misa_voucher'", array());
			if (!$tbl || $db->num_rows($tbl) < 1) {
				return $out;
			}
			$res = $db->pquery(
				'SELECT status, message, misa_refno FROM mk_misa_voucher WHERE salesorderid = ? LIMIT 1',
				array($salesOrderId)
			);
			if (!$res || $db->num_rows($res) < 1) {
				return $out;
			}
			$status = trim((string) $db->query_result($res, 0, 'status'));
			$out['status'] = $status;
			if (in_array($status, self::MISA_LOCKED_STATUSES, true)) {
				$ref = trim((string) $db->query_result($res, 0, 'misa_refno'));
				$out['locked'] = true;
				$out['reason'] = 'Đơn đã đồng bộ MISA'
					. ($ref !== '' ? (' (' . $ref . ')') : '')
					. ' — không được sửa Đã trả / Chiết khấu.';
			}
		} catch (Exception $e) {
			return $out;
		}
		return $out;
	}

	/**
	 * Read SO money snapshot (+ latest linked invoice).
	 * @return array|null
	 */
	public static function readOrder($salesOrderId) {
		$salesOrderId = (int) $salesOrderId;
		if ($salesOrderId <= 0) {
			return null;
		}
		self::ensureSchema();
		$db = PearDatabase::getInstance();
		$res = $db->pquery(
			'SELECT salesorderid, salesorder_no, contactid, total, subtotal, received,
				discount_amount, discount_percent, s_h_amount, adjustment, pre_tax_total
			 FROM vtiger_salesorder WHERE salesorderid = ?',
			array($salesOrderId)
		);
		if (!$res || $db->num_rows($res) < 1) {
			return null;
		}
		$row = $db->fetchByAssoc($res);
		$total = (float) $row['total'];
		$received = max(0.0, (float) $row['received']);
		$invoice = self::latestInvoice($salesOrderId);
		$invReceived = $invoice ? max(0.0, (float) $invoice['received']) : 0.0;
		$effectivePaid = max($received, $invReceived);
		$balance = max(0.0, $total - $effectivePaid);
		return array(
			'salesorderid' => $salesOrderId,
			'salesorder_no' => isset($row['salesorder_no']) ? (string) $row['salesorder_no'] : '',
			'contactid' => (int) $row['contactid'],
			'total' => $total,
			'subtotal' => (float) $row['subtotal'],
			'received' => $received,
			'discount_amount' => (float) $row['discount_amount'],
			'discount_percent' => (float) $row['discount_percent'],
			's_h_amount' => (float) $row['s_h_amount'],
			'adjustment' => (float) $row['adjustment'],
			'pre_tax_total' => (float) $row['pre_tax_total'],
			'invoice_id' => $invoice ? (int) $invoice['invoiceid'] : 0,
			'invoice_received' => $invReceived,
			'invoice_total' => $invoice ? (float) $invoice['total'] : 0.0,
			'invoice_discount' => $invoice ? (float) $invoice['discount_amount'] : 0.0,
			'effective_paid' => $effectivePaid,
			'balance' => $balance,
		);
	}

	/**
	 * Latest non-deleted invoice linked to the sales order.
	 * @return array|null
	 */
	public static function latestInvoice($salesOrderId) {
		$salesOrderId = (int) $salesOrderId;
		if ($salesOrderId <= 0) {
			return null;
		}
		$db = PearDatabase::getInstance();
		$res = $db->pquery(
			'SELECT inv.invoiceid, inv.total, inv.subtotal, inv.received, inv.balance,
				inv.discount_amount, inv.discount_percent, inv.pre_tax_total,
				inv.s_h_amount, inv.adjustment
			 FROM vtiger_invoice inv
				INNER JOIN vtiger_crmentity ce ON ce.crmid = inv.invoiceid AND ce.deleted = 0
			 WHERE inv.salesorderid = ?
			 ORDER BY inv.invoiceid DESC LIMIT 1',
			array($salesOrderId)
		);
		if (!$res || $db->num_rows($res) < 1) {
			return null;
		}
		return $db->fetchByAssoc($res);
	}

	/**
	 * All non-deleted invoice ids linked to the sales order.
	 * @return int[]
	 */
	public static function linkedInvoiceIds($salesOrderId) {
		$salesOrderId = (int) $salesOrderId;
		$out = array();
		if ($salesOrderId <= 0) {
			return $out;
		}
		$db = PearDatabase::getInstance();
		$res = $db->pquery(
			'SELECT inv.invoiceid
			 FROM vtiger_invoice inv
				INNER JOIN vtiger_crmentity ce ON ce.crmid = inv.invoiceid AND ce.deleted = 0
			 WHERE inv.salesorderid = ?
			 ORDER BY inv.invoiceid ASC',
			array($salesOrderId)
		);
		if (!$res) {
			return $out;
		}
		$n = $db->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			$out[] = (int) $db->query_result($res, $i, 'invoiceid');
		}
		return $out;
	}

	/**
	 * Absolute set of paid amount on SO + all linked invoices + payment ledger.
	 *
	 * Nếu số tiền khách đưa VƯỢT tổng tiền đơn → phần vượt được ghi riêng vào
	 * sổ cái với row_type='surplus' (tiền chuyển dư). SO.received vẫn cap ở
	 * tổng tiền để số liệu MISA / Invoice không bị lệch.
	 *
	 * @param array $opts {skip_misa_check?:bool, skip_ledger?:bool, note?:string, method?:string}
	 * @return array
	 * @throws Exception
	 */
	public static function setPaid($salesOrderId, $paidAbsolute, array $opts = array()) {
		$salesOrderId = (int) $salesOrderId;
		$paidAbsolute = max(0.0, (float) $paidAbsolute);
		$order = self::readOrder($salesOrderId);
		if ($order === null) {
			throw new Exception('Không tìm thấy đơn hàng.');
		}
		if (empty($opts['skip_misa_check'])) {
			$lock = self::misaLockInfo($salesOrderId);
			if (!empty($lock['locked'])) {
				throw new Exception($lock['reason']);
			}
		}
		$total = (float) $order['total'];
		$previous = (float) $order['effective_paid'];
		$previousSurplus = self::currentSurplus($salesOrderId);
		// Số tiền áp vào đơn (không vượt tổng tiền) + phần khách chuyển dư.
		$applied = ($total > 0 && $paidAbsolute > $total) ? $total : $paidAbsolute;
		$surplus = ($total > 0 && $paidAbsolute > $total) ? ($paidAbsolute - $total) : 0.0;
		$balance = max(0.0, $total - $applied);
		self::writeSoReceived($salesOrderId, $applied, $balance);
		self::writeInvoicesReceived($salesOrderId, $applied, $total);
		if (empty($opts['skip_ledger'])) {
			$method = isset($opts['method']) ? (string)$opts['method'] : '';
			self::recordLedgerChange($salesOrderId, $previous, $method);
			self::recordSurplusChange($salesOrderId, $surplus - $previousSurplus, $method);
		}
		/* Thu tiền / trả đủ → tự đóng cảnh báo hẹn thu tiền (đồng bộ chuông + Trung tâm). */
		try {
			require_once 'modules/Vtiger/models/CareActivityService.php';
			$delta = $applied - $previous;
			$label = ($balance <= 0.5)
				? 'Thu tiền · Trả đủ'
				: ('Thu tiền · +' . number_format(max(0, $delta), 0, ',', '.') . 'đ');
			$methodLabel = isset($opts['method']) ? trim((string) $opts['method']) : '';
			Vtiger_CareActivityService::resolveAlertsForRecord(
				'SalesOrder',
				$salesOrderId,
				$label,
				$methodLabel !== '' ? ('Hình thức: ' . $methodLabel) : '',
				0
			);
		} catch (Exception $e) {
			// ignore — không chặn thu tiền
		} catch (Error $e) {
			// ignore
		}
		return array(
			'salesorderid' => $salesOrderId,
			'received' => $applied,
			'balance' => $balance,
			'total' => $total,
			'previous' => $previous,
			'surplus' => $surplus,
			'surplus_previous' => $previousSurplus,
		);
	}

	/**
	 * Apply a signed payment-discount delta to SO + invoices.
	 * Positive delta = add CK thanh toán; negative = reduce.
	 *
	 * @param array $opts {skip_misa_check?:bool}
	 * @return array
	 * @throws Exception
	 */
	public static function applyPaymentDiscountDelta($salesOrderId, $delta, array $opts = array()) {
		$salesOrderId = (int) $salesOrderId;
		$delta = (float) $delta;
		if (abs($delta) < 0.5) {
			throw new Exception('Số tiền chiết khấu không hợp lệ.');
		}
		$order = self::readOrder($salesOrderId);
		if ($order === null) {
			throw new Exception('Không tìm thấy đơn hàng.');
		}
		if (empty($opts['skip_misa_check'])) {
			$lock = self::misaLockInfo($salesOrderId);
			if (!empty($lock['locked'])) {
				throw new Exception($lock['reason']);
			}
		}
		$total = (float) $order['total'];
		$received = max(0.0, (float) $order['effective_paid']);
		$discountAmount = (float) $order['discount_amount'];
		$discountPercent = (float) $order['discount_percent'];
		$subtotal = (float) $order['subtotal'];
		$preTax = (float) $order['pre_tax_total'];

		// Current total discount (amount form).
		$currentDiscount = $discountAmount;
		if ($currentDiscount <= 0 && $discountPercent > 0 && $subtotal > 0) {
			$currentDiscount = $subtotal * $discountPercent / 100.0;
		}

		if ($delta > 0) {
			$maxDelta = max(0.0, $total - $received);
			if ($delta > $maxDelta) {
				$delta = $maxDelta;
			}
		} else {
			// Cannot reduce payment discount below 0 (caller should pass applied amount).
			$maxReduce = $currentDiscount;
			if (abs($delta) > $maxReduce) {
				$delta = -$maxReduce;
			}
		}
		if (abs($delta) < 0.5) {
			throw new Exception('Không còn room để điều chỉnh chiết khấu.');
		}

		$newDiscount = $currentDiscount + $delta;
		if ($newDiscount < 0) {
			$newDiscount = 0.0;
		}
		$newTotal = $total - $delta;
		if ($newTotal < $received) {
			$newTotal = $received;
		}
		if ($newTotal < 0) {
			$newTotal = 0.0;
		}
		$newPreTax = $preTax - $delta;
		if ($newPreTax < 0) {
			$newPreTax = 0.0;
		}
		$newBalance = max(0.0, $newTotal - $received);

		$db = PearDatabase::getInstance();
		$db->pquery(
			'UPDATE vtiger_salesorder SET discount_amount = ?, discount_percent = 0, total = ? WHERE salesorderid = ?',
			array($newDiscount, $newTotal, $salesOrderId)
		);
		if (self::hasColumn('vtiger_salesorder', 'pre_tax_total')) {
			$db->pquery(
				'UPDATE vtiger_salesorder SET pre_tax_total = ? WHERE salesorderid = ?',
				array($newPreTax, $salesOrderId)
			);
		}
		if (self::hasColumn('vtiger_salesorder', 'balance')) {
			$db->pquery(
				'UPDATE vtiger_salesorder SET balance = ? WHERE salesorderid = ?',
				array($newBalance, $salesOrderId)
			);
		}
		self::syncMoneyToInvoices($salesOrderId, $delta);

		return array(
			'salesorderid' => $salesOrderId,
			'delta' => $delta,
			'discount_before' => $currentDiscount,
			'discount_after' => $newDiscount,
			'total_before' => $total,
			'total_after' => $newTotal,
		);
	}

	/**
	 * Push SO money fields down to all linked invoices (absolute overwrite of money headers).
	 * When $delta is provided, also apply the same delta to invoice.total / pre_tax_total.
	 */
	public static function syncMoneyToInvoices($salesOrderId, $delta = null) {
		$salesOrderId = (int) $salesOrderId;
		$order = self::readOrder($salesOrderId);
		if ($order === null) {
			return;
		}
		$ids = self::linkedInvoiceIds($salesOrderId);
		if (empty($ids)) {
			return;
		}
		$db = PearDatabase::getInstance();
		$soDiscount = (float) $order['discount_amount'];
		$soPercent = (float) $order['discount_percent'];
		$soReceived = max(0.0, (float) $order['effective_paid']);
		$soTotal = (float) $order['total'];
		$soSubtotal = (float) $order['subtotal'];
		$soPreTax = (float) $order['pre_tax_total'];
		$soShip = (float) $order['s_h_amount'];
		$soAdj = (float) $order['adjustment'];

		foreach ($ids as $invoiceId) {
			$inv = $db->pquery(
				'SELECT total, received, pre_tax_total FROM vtiger_invoice WHERE invoiceid = ?',
				array($invoiceId)
			);
			if (!$inv || $db->num_rows($inv) < 1) {
				continue;
			}
			$invTotal = (float) $db->query_result($inv, 0, 'total');
			$invReceived = max(0.0, (float) $db->query_result($inv, 0, 'received'));
			$invPreTax = (float) $db->query_result($inv, 0, 'pre_tax_total');

			// Prefer SO totals as source of truth after discount change.
			$newTotal = $soTotal;
			if ($delta !== null && abs((float) $delta) >= 0.5) {
				// Keep invoice total coherent with the same delta if SO total was already written.
				$newTotal = $soTotal;
			}
			$newPreTax = $soPreTax > 0 ? $soPreTax : max(0.0, $invPreTax - (float) $delta);
			$paid = max($soReceived, $invReceived);
			$newBalance = max(0.0, $newTotal - $paid);

			$set = array(
				'discount_amount = ?',
				'discount_percent = ?',
				'total = ?',
				'received = ?',
				'balance = ?',
			);
			$params = array($soDiscount, $soPercent, $newTotal, $paid, $newBalance);
			if (self::hasColumn('vtiger_invoice', 'subtotal')) {
				$set[] = 'subtotal = ?';
				$params[] = $soSubtotal;
			}
			if (self::hasColumn('vtiger_invoice', 'pre_tax_total')) {
				$set[] = 'pre_tax_total = ?';
				$params[] = $newPreTax;
			}
			if (self::hasColumn('vtiger_invoice', 's_h_amount')) {
				$set[] = 's_h_amount = ?';
				$params[] = $soShip;
			}
			if (self::hasColumn('vtiger_invoice', 'adjustment')) {
				$set[] = 'adjustment = ?';
				$params[] = $soAdj;
			}
			$params[] = $invoiceId;
			$db->pquery(
				'UPDATE vtiger_invoice SET ' . implode(', ', $set) . ' WHERE invoiceid = ?',
				$params
			);
		}
	}

	/**
	 * Pull invoice.received up to linked SalesOrder (and sibling invoices).
	 * Used after Invoice edit / InvoiceHandler aftersave.
	 */
	public static function syncPaidFromInvoice($invoiceId) {
		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			return null;
		}
		self::ensureSchema();
		$db = PearDatabase::getInstance();
		$res = $db->pquery(
			'SELECT salesorderid, received, total FROM vtiger_invoice WHERE invoiceid = ?',
			array($invoiceId)
		);
		if (!$res || $db->num_rows($res) < 1) {
			return null;
		}
		$soId = (int) $db->query_result($res, 0, 'salesorderid');
		if ($soId <= 0) {
			return null;
		}
		$paid = max(0.0, (float) $db->query_result($res, 0, 'received'));
		$order = self::readOrder($soId);
		if ($order === null) {
			return null;
		}
		$total = (float) $order['total'];
		$previous = (float) $order['received'];
		if (abs($paid - $previous) < 0.5 && abs($paid - (float) $order['invoice_received']) < 0.5) {
			return array('salesorderid' => $soId, 'received' => $paid, 'unchanged' => true);
		}
		$balance = max(0.0, $total - $paid);
		self::writeSoReceived($soId, $paid, $balance);
		// Keep sibling invoices aligned too.
		self::writeInvoicesReceived($soId, $paid, $total);
		self::recordLedgerChange($soId, $previous);
		return array(
			'salesorderid' => $soId,
			'received' => $paid,
			'balance' => $balance,
			'previous' => $previous,
		);
	}

	/**
	 * After SO paid/discount change (SaveAjax), push money down to invoices.
	 */
	public static function syncPaidFromSalesOrder($salesOrderId) {
		$salesOrderId = (int) $salesOrderId;
		$order = self::readOrder($salesOrderId);
		if ($order === null) {
			return null;
		}
		$paid = max(0.0, (float) $order['received']);
		$total = (float) $order['total'];
		self::writeInvoicesReceived($salesOrderId, $paid, $total);
		return array('salesorderid' => $salesOrderId, 'received' => $paid);
	}

	protected static function writeSoReceived($salesOrderId, $paid, $balance) {
		self::ensureSchema();
		$db = PearDatabase::getInstance();
		if (self::hasColumn('vtiger_salesorder', 'balance')) {
			$db->pquery(
				'UPDATE vtiger_salesorder SET received = ?, balance = ? WHERE salesorderid = ?',
				array($paid, $balance, (int) $salesOrderId)
			);
		} else {
			$db->pquery(
				'UPDATE vtiger_salesorder SET received = ? WHERE salesorderid = ?',
				array($paid, (int) $salesOrderId)
			);
		}
	}

	protected static function writeInvoicesReceived($salesOrderId, $paid, $total) {
		$ids = self::linkedInvoiceIds($salesOrderId);
		if (empty($ids)) {
			return;
		}
		$db = PearDatabase::getInstance();
		foreach ($ids as $invoiceId) {
			$inv = $db->pquery(
				'SELECT total FROM vtiger_invoice WHERE invoiceid = ?',
				array($invoiceId)
			);
			$invTotal = ($inv && $db->num_rows($inv) > 0)
				? (float) $db->query_result($inv, 0, 'total')
				: (float) $total;
			if ($invTotal <= 0) {
				$invTotal = (float) $total;
			}
			$balance = max(0.0, $invTotal - $paid);
			$db->pquery(
				'UPDATE vtiger_invoice SET received = ?, balance = ? WHERE invoiceid = ?',
				array($paid, $balance, $invoiceId)
			);
		}
	}

	protected static function recordLedgerChange($salesOrderId, $previousPaid, $method = '') {
		try {
			require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
			SalesOrder_PaymentLedger_Helper::ensureTable();
			SalesOrder_PaymentLedger_Helper::recordIncrease((int) $salesOrderId, (float) $previousPaid, $method);
			// Absolute decrease: insert a signed delta row so ledger sum stays consistent.
			$current = SalesOrder_PaymentLedger_Helper::readReceived((int) $salesOrderId);
			$delta = $current - max(0.0, (float) $previousPaid);
			if ($delta < -0.5) {
				self::insertLedgerDelta((int) $salesOrderId, $delta);
			}
		} catch (Exception $e) {
			/* ledger is best-effort */
		}
	}

	/**
	 * Tổng tiền khách đã chuyển dư (sum các dòng row_type='surplus') của đơn.
	 * @return float
	 */
	public static function currentSurplus($salesOrderId) {
		$salesOrderId = (int) $salesOrderId;
		if ($salesOrderId <= 0) {
			return 0.0;
		}
		try {
			require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
			SalesOrder_PaymentLedger_Helper::ensureTable();
			$db = PearDatabase::getInstance();
			if (!SalesOrder_PaymentLedger_Helper::hasRowTypeColumn($db)) {
				return 0.0;
			}
			$res = $db->pquery(
				"SELECT COALESCE(SUM(amount), 0) AS total FROM vtiger_mk_so_payment
				 WHERE salesorderid = ? AND row_type = ?",
				array($salesOrderId, SalesOrder_PaymentLedger_Helper::ROW_SURPLUS)
			);
			if (!$res || $db->num_rows($res) < 1) {
				return 0.0;
			}
			return (float) $db->query_result($res, 0, 'total');
		} catch (Exception $e) {
			return 0.0;
		}
	}

	/**
	 * Ghi/thu dòng sổ cái "chuyển dư" theo delta (âm = đã bù lại phần dư cũ).
	 * @param string $method ''|cash|transfer
	 */
	protected static function recordSurplusChange($salesOrderId, $delta, $method = '') {
		$delta = (float) $delta;
		if (abs($delta) < 0.5) {
			return;
		}
		try {
			require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
			SalesOrder_PaymentLedger_Helper::ensureTable();
			SalesOrder_PaymentLedger_Helper::insertSurplus((int) $salesOrderId, $delta, null, $method);
		} catch (Exception $e) {
			/* ledger is best-effort */
		}
	}

	protected static function insertLedgerDelta($salesOrderId, $delta, $method = '') {
		try {
			require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
			SalesOrder_PaymentLedger_Helper::ensureTable();
			SalesOrder_PaymentLedger_Helper::insert((int) $salesOrderId, (float) $delta, null, $method);
		} catch (Exception $e) {
			/* ledger is best-effort */
		}
	}
}
