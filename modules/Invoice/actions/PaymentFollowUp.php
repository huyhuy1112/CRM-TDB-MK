<?php
/*+***********************************************************************************
 * Trạng thái đơn hàng — Lịch sử chi trả:
 *  - settle (Hoàn thành): khách đã trả hết → received = total trên Đơn hàng (+ sync Invoice).
 *  - pay (Số tiền lần này): cộng dồn received trên SO + Invoice.
 *  - reschedule (Hẹn lại): đổi mk_due_date, tối đa 3 lần hẹn; trả về đã trả / còn thiếu.
 *************************************************************************************/

class Invoice_PaymentFollowUp_Action extends Vtiger_Action_Controller {

	public function checkPermission(Vtiger_Request $request) {
		$recordId = (int) $request->get('record');
		if ($recordId <= 0) {
			throw new AppException(vtranslate('LBL_RECORD_NOT_FOUND'));
		}
		if (!Users_Privileges_Model::isPermitted('Invoice', 'DetailView', $recordId)) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateWriteAccess();
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			$invoiceId = (int) $request->get('record');
			$mode = trim((string) $request->get('mode'));
			if (getSalesEntityType($invoiceId) !== 'Invoice') {
				throw new Exception('Bản ghi không phải hóa đơn.');
			}
			$soId = (int) $request->get('so_id');
			if ($soId <= 0) {
				$soId = $this->resolveSalesOrderId($invoiceId);
			}
			if ($soId <= 0) {
				throw new Exception('Không tìm thấy Đơn hàng gắn với hóa đơn này.');
			}

			if ($mode === 'settle') {
				$method = $request->get('method');
				if ($method === null || $method === '') {
					$method = $request->get('payment_method');
				}
				$result = $this->settlePayment($invoiceId, $soId, $method);
			} elseif ($mode === 'pay') {
				$amountRaw = $request->get('amount');
				if ($amountRaw === '' || $amountRaw === null) {
					$amountRaw = $request->get('received');
				}
				$method = $request->get('method');
				if ($method === null || $method === '') {
					$method = $request->get('payment_method');
				}
				$result = $this->addPayment($invoiceId, $soId, $amountRaw, $method);
			} elseif ($mode === 'reschedule') {
				$dueDate = trim((string) $request->get('mk_due_date'));
				$result = $this->rescheduleDue($invoiceId, $soId, $dueDate);
			} else {
				throw new Exception('Chế độ không hợp lệ.');
			}

			$response->setResult($result);
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	protected function resolveSalesOrderId($invoiceId) {
		$db = PearDatabase::getInstance();
		$rs = $db->pquery(
			'SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?',
			array((int) $invoiceId)
		);
		if ($rs && $db->num_rows($rs) > 0) {
			return (int) $db->query_result($rs, 0, 'salesorderid');
		}
		return 0;
	}

	protected function readSoMoney($soId) {
		$db = PearDatabase::getInstance();
		$rs = $db->pquery(
			'SELECT total, subtotal, received, discount_amount, discount_percent, s_h_amount, adjustment
			 FROM vtiger_salesorder WHERE salesorderid = ?',
			array((int) $soId)
		);
		$row = array('total' => 0.0, 'received' => 0.0);
		if ($rs && $db->num_rows($rs) > 0) {
			$row = $db->fetchByAssoc($rs);
		}
		$total = isset($row['total']) ? (float) $row['total'] : 0.0;
		if ($total <= 0) {
			$subtotal = isset($row['subtotal']) ? (float) $row['subtotal'] : 0.0;
			$discount = isset($row['discount_amount']) ? (float) $row['discount_amount'] : 0.0;
			if ($discount <= 0 && !empty($row['discount_percent'])) {
				$discount = $subtotal * ((float) $row['discount_percent'] / 100.0);
			}
			$shipping = isset($row['s_h_amount']) ? (float) $row['s_h_amount'] : 0.0;
			$adjustment = isset($row['adjustment']) ? (float) $row['adjustment'] : 0.0;
			$total = $subtotal - $discount + $shipping + $adjustment;
		}
		$received = isset($row['received']) ? (float) $row['received'] : 0.0;
		if ($received < 0) {
			$received = 0.0;
		}
		if ($total < 0) {
			$total = 0.0;
		}
		return array('total' => $total, 'received' => $received);
	}

	protected function formatMoney($value) {
		return Vtiger_Currency_UIType::transformDisplayValue($value, null, true);
	}

	protected function parseAmount($raw) {
		if (class_exists('CurrencyField')) {
			$amount = (float) CurrencyField::convertToDBFormat($raw, null, true);
		} else {
			$clean = preg_replace('/[^\d,.\-]/', '', (string) $raw);
			if (strpos($clean, ',') !== false && strpos($clean, '.') !== false) {
				$clean = str_replace('.', '', $clean);
				$clean = str_replace(',', '.', $clean);
			} elseif (strpos($clean, ',') !== false) {
				$clean = str_replace(',', '.', $clean);
			}
			$amount = (float) $clean;
		}
		return $amount > 0 ? $amount : 0.0;
	}

	protected function writeReceived($invoiceId, $soId, $paid, $total) {
		$paid = max(0.0, (float) $paid);
		$total = max(0.0, (float) $total);
		// Route through OrderMoney so SO.received is written even when vtiger_salesorder
		// historically lacked a `balance` column (old SQL failed the whole UPDATE).
		require_once 'modules/SalesOrder/helpers/OrderMoney.php';
		$result = SalesOrder_OrderMoney_Helper::setPaid((int) $soId, $paid, array(
			'skip_misa_check' => true,
			'skip_ledger' => true,
		));
		// Ensure the specific invoice (caller) is updated even if link lookup missed it.
		$balance = isset($result['balance']) ? (float) $result['balance'] : max(0.0, $total - $paid);
		$db = PearDatabase::getInstance();
		$db->pquery(
			'UPDATE vtiger_invoice SET received = ?, balance = ? WHERE invoiceid = ?',
			array($paid, $balance, (int) $invoiceId)
		);
		return $balance;
	}

	protected function moneySnapshot($total, $paid) {
		$remaining = max(0.0, (float) $total - (float) $paid);
		return array(
			'paid_raw' => (float) $paid,
			'paid_display' => $this->formatMoney($paid),
			'remaining_raw' => $remaining,
			'remaining_display' => $this->formatMoney($remaining),
			'total_raw' => (float) $total,
			'total_display' => $this->formatMoney($total),
			'payment_settled' => $remaining <= 0 ? 1 : 0,
		);
	}

	protected function addPayment($invoiceId, $soId, $amountRaw, $method = '') {
		$increment = $this->parseAmount($amountRaw);
		if ($increment <= 0) {
			throw new Exception('Vui lòng nhập số tiền khách trả lần này.');
		}
		$money = $this->readSoMoney($soId);
		$total = $money['total'];
		$previous = $money['received'];
		// Tổng tiền khách thực sự đã đưa = đã ghi nhận trên đơn + phần dư đang có.
		require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
		require_once 'modules/SalesOrder/helpers/OrderMoney.php';
		SalesOrder_PaymentLedger_Helper::ensureTable();
		$previousSurplus = SalesOrder_OrderMoney_Helper::currentSurplus($soId);
		$actualPaid = $previous + $previousSurplus + $increment;
		// Khách trả nhiều hơn tổng tiền đơn → phần dư được ghi riêng (row_type='surplus'),
		// còn SO/Invoice vẫn chỉ nhận tối đa = tổng tiền để số MISA không lệch.
		$paid = ($total > 0 && $actualPaid > $total) ? $total : $actualPaid;
		$surplus = ($total > 0 && $actualPaid > $total) ? ($actualPaid - $total) : 0.0;

		$this->writeReceived($invoiceId, $soId, $paid, $total);
		SalesOrder_PaymentLedger_Helper::recordIncrease($soId, $previous, $method);
		$surplusDelta = $surplus - $previousSurplus;
		if (abs($surplusDelta) >= 0.5) {
			SalesOrder_PaymentLedger_Helper::insertSurplus($soId, $surplusDelta, null, $method);
		}

		$snap = $this->moneySnapshot($total, $paid);
		$snap['surplus_raw'] = $surplus;
		$snap['surplus_display'] = $this->formatMoney($surplus);
		return array_merge(array(
			'success' => true,
			'mode' => 'pay',
			'message' => 'Đã ghi nhận khách trả ' . $this->formatMoney($increment) . '.'
				. ($surplus > 0.5 ? (' (Khách chuyển dư ' . $this->formatMoney($surplus) . ')') : '.'),
			'due_status' => !empty($snap['payment_settled']) ? 'settled' : '',
			'payment_method' => SalesOrder_PaymentLedger_Helper::normalizeMethod($method),
			'payment_method_label' => SalesOrder_PaymentLedger_Helper::methodLabel($method),
		), $snap);
	}

	protected function settlePayment($invoiceId, $soId, $method = '') {
		$money = $this->readSoMoney($soId);
		$total = $money['total'];
		$previous = $money['received'];

		require_once 'modules/SalesOrder/helpers/PaymentLedger.php';
		SalesOrder_PaymentLedger_Helper::ensureTable();
		$this->writeReceived($invoiceId, $soId, $total, $total);

		$delta = $total - $previous;
		if ($delta > 0.5) {
			SalesOrder_PaymentLedger_Helper::recordIncrease($soId, $previous, $method);
		}

		$snap = $this->moneySnapshot($total, $total);
		return array_merge(array(
			'success' => true,
			'mode' => 'settle',
			'message' => 'Đã đánh dấu khách trả hết tiền.',
			'due_status' => 'settled',
			'payment_method' => SalesOrder_PaymentLedger_Helper::normalizeMethod($method),
			'payment_method_label' => SalesOrder_PaymentLedger_Helper::methodLabel($method),
		), $snap);
	}

	protected function rescheduleDue($invoiceId, $soId, $dueDate) {
		require_once 'modules/SalesOrder/helpers/DueDateField.php';
		SalesOrder_DueDateField_Helper::ensure();

		$normalized = '';
		$raw = trim((string) $dueDate);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
			$normalized = $raw;
		} elseif (preg_match('#^(\d{1,2})[/\.\-](\d{1,2})[/\.\-](\d{4})$#', $raw, $m)) {
			$normalized = $m[3] . '-' . str_pad($m[2], 2, '0', STR_PAD_LEFT) . '-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
		} elseif ($raw !== '') {
			$ts = strtotime($raw);
			if ($ts !== false) {
				$normalized = date('Y-m-d', $ts);
			}
		}
		if ($normalized === '') {
			throw new Exception('Vui lòng chọn ngày hẹn thu tiền.');
		}

		$result = SalesOrder_DueDateField_Helper::appointDueDate($soId, $normalized, true);
		if (empty($result['ok'])) {
			throw new Exception(!empty($result['message']) ? $result['message'] : 'Không hẹn lại được.');
		}

		$parts = explode('-', $normalized);
		$display = count($parts) === 3
			? ($parts[2] . '/' . $parts[1] . '/' . $parts[0])
			: $normalized;

		$money = $this->readSoMoney($soId);
		$snap = $this->moneySnapshot($money['total'], $money['received']);
		$remaining = (float) $snap['remaining_raw'];
		$today = date('Y-m-d');
		$status = 'upcoming';
		if ($remaining <= 0) {
			$status = 'settled';
		} elseif (strcmp($normalized, $today) < 0) {
			$status = 'overdue';
		} elseif (strcmp($normalized, $today) <= 0) {
			$status = 'due';
		}

		$message = $result['message']
			. ' Đã trả ' . $snap['paid_display']
			. ', còn thiếu ' . $snap['remaining_display'] . '.';

		return array_merge(array(
			'success' => true,
			'mode' => 'reschedule',
			'message' => $message,
			'due_date' => $normalized,
			'due_date_display' => $display,
			'appoint_count' => (int) $result['count'],
			'appoint_max' => (int) $result['max'],
			'can_reschedule' => ((int) $result['count'] < (int) $result['max']),
			'due_status' => $status,
			'invoiceid' => (int) $invoiceId,
			'salesorderid' => (int) $soId,
		), $snap);
	}
}
