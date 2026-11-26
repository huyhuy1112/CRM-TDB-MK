<?php
/*+***********************************************************************************
 * Per-order customer payment installments.
 * Khách đã trả stays the running total. Each increase is one history row.
 *
 * Mỗi lần khách trả có thể kèm "hình thức thanh toán":
 *   - ''         : chưa xác định (các lần trả tạo trước khi có tính năng)
 *   - 'cash'     : Tiền mặt
 *   - 'transfer' : Chuyển khoản
 *
 * Loại dòng (row_type):
 *   - 'payment' : tiền khách trả cho đơn (mặc định).
 *   - 'surplus' : phần khách CHUYỂN DƯ (trả nhiều hơn tổng tiền đơn).
 *                 SO.received vẫn được cap ở tổng tiền để không lệch số MISA/Invoice,
 *                 phần dư được ghi riêng ở đây để kế toán theo dõi được.
 *
 * Mỗi dòng lưu userid = người đã nhập / chỉnh sửa số tiền đó.
 *************************************************************************************/

class SalesOrder_PaymentLedger_Helper {

	/** Hình thức thanh toán hợp lệ. */
	const METHOD_CASH = 'cash';
	const METHOD_TRANSFER = 'transfer';

	/** Loại dòng sổ cái. */
	const ROW_PAYMENT = 'payment';
	const ROW_SURPLUS = 'surplus';

	public static function ensureTable() {
		$db = PearDatabase::getInstance();
		$db->pquery(
			'CREATE TABLE IF NOT EXISTS vtiger_mk_so_payment (
				paymentid INT NOT NULL AUTO_INCREMENT,
				salesorderid INT NOT NULL,
				amount DECIMAL(25,8) NOT NULL DEFAULT 0,
				createdtime DATETIME NOT NULL,
				userid INT NOT NULL DEFAULT 0,
				PRIMARY KEY (paymentid),
				KEY mk_so_payment_so (salesorderid, paymentid)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			array()
		);
		self::ensureMethodColumn($db);
		self::ensureRowTypeColumn($db);
	}

	/**
	 * Thêm cột row_type (idempotent) — môi trường cũ chưa có cột này.
	 * Dữ liệu cũ mặc định là 'payment' (chưa có khái niệm tiền dư).
	 */
	public static function ensureRowTypeColumn($db = null) {
		if ($db === null) {
			$db = PearDatabase::getInstance();
		}
		try {
			$res = $db->pquery("SHOW COLUMNS FROM vtiger_mk_so_payment LIKE 'row_type'", array());
			if ($res && $db->num_rows($res) > 0) {
				return true;
			}
		} catch (Exception $e) {
			return false;
		}
		try {
			$db->pquery(
				"ALTER TABLE vtiger_mk_so_payment ADD COLUMN row_type VARCHAR(20) NOT NULL DEFAULT 'payment'",
				array()
			);
			return true;
		} catch (Exception $e) {
			return false;
		}
	}

	/**
	 * Thêm cột payment_method (idempotent) — môi trường cũ chưa có cột này.
	 */
	public static function ensureMethodColumn($db = null) {
		if ($db === null) {
			$db = PearDatabase::getInstance();
		}
		try {
			$res = $db->pquery("SHOW COLUMNS FROM vtiger_mk_so_payment LIKE 'payment_method'", array());
			if ($res && $db->num_rows($res) > 0) {
				return true;
			}
		} catch (Exception $e) {
			return false;
		}
		try {
			$db->pquery(
				'ALTER TABLE vtiger_mk_so_payment ADD COLUMN payment_method VARCHAR(20) NOT NULL DEFAULT \'\'',
				array()
			);
			return true;
		} catch (Exception $e) {
			return false;
		}
	}

	/**
	 * Chuẩn hóa hình thức thanh toán.
	 * @return string ''|cash|transfer
	 */
	public static function normalizeMethod($raw) {
		$raw = strtolower(trim((string)$raw));
		if ($raw === '') {
			return '';
		}
		// Cho phép gửi label tiếng Việt.
		if (in_array($raw, array(self::METHOD_CASH, 'tien mat', 'tiền mặt', 'cash'), true)) {
			return self::METHOD_CASH;
		}
		if (in_array($raw, array(self::METHOD_TRANSFER, 'chuyen khoan', 'chuyển khoản', 'transfer', 'bank transfer', 'ck'), true)) {
			return self::METHOD_TRANSFER;
		}
		return '';
	}

	/**
	 * Nhãn hiển thị của hình thức thanh toán.
	 * @return string
	 */
	public static function methodLabel($method) {
		$method = self::normalizeMethod($method);
		if ($method === self::METHOD_CASH) {
			return 'Tiền mặt';
		}
		if ($method === self::METHOD_TRANSFER) {
			return 'Chuyển khoản';
		}
		return '—';
	}

	public static function readReceived($salesorderId) {
		$salesorderId = (int)$salesorderId;
		if ($salesorderId <= 0) {
			return 0.0;
		}
		$db = PearDatabase::getInstance();
		$rs = $db->pquery(
			'SELECT received, total FROM vtiger_salesorder WHERE salesorderid = ?',
			array($salesorderId)
		);
		if (!$rs || $db->num_rows($rs) < 1) {
			return 0.0;
		}
		$paid = (float) $db->query_result($rs, 0, 'received');
		return $paid > 0 ? $paid : 0.0;
	}

	/**
	 * Log a new installment when the stored paid total goes up.
	 * Existing paid amounts with no rows are kept as the first installment.
	 *
	 * @param string $method ''|cash|transfer
	 */
	public static function recordIncrease($salesorderId, $previousPaid, $method = '') {
		$salesorderId = (int)$salesorderId;
		if ($salesorderId <= 0) {
			return;
		}
		self::ensureTable();
		$previousPaid = max(0.0, (float) $previousPaid);
		$current = self::readReceived($salesorderId);
		self::backfillIfEmpty($salesorderId, $previousPaid);
		$delta = $current - $previousPaid;
		if ($delta > 0.5) {
			self::insertRow($salesorderId, $delta, date('Y-m-d H:i:s'), $method);
		}
	}

	public static function listForOrder($salesorderId) {
		$salesorderId = (int)$salesorderId;
		$out = array(
			'order_no' => '',
			'total' => 0.0,
			'rows' => array(),
			'surplus' => 0.0,
			'surplus_display' => CurrencyField::convertToUserFormat(0, null, true),
		);
		if ($salesorderId <= 0) {
			return $out;
		}
		self::ensureTable();
		$db = PearDatabase::getInstance();
		$head = $db->pquery(
			'SELECT salesorder_no, total, received FROM vtiger_salesorder WHERE salesorderid = ?',
			array($salesorderId)
		);
		if (!$head || $db->num_rows($head) < 1) {
			return $out;
		}
		$total = (float) $db->query_result($head, 0, 'total');
		$received = (float) $db->query_result($head, 0, 'received');
		if ($received < 0) {
			$received = 0;
		}
		$out['order_no'] = decode_html((string) $db->query_result($head, 0, 'salesorder_no'));
		$out['total'] = $total;
		$out['total_display'] = CurrencyField::convertToUserFormat($total, null, true);
		$out['paid_display'] = CurrencyField::convertToUserFormat($received, null, true);
		self::backfillIfEmpty($salesorderId, $received);

		$hasMethod = self::hasMethodColumn($db);
		$methodSelect = $hasMethod ? 'payment_method' : "'' AS payment_method";
		$hasRowType = self::hasRowTypeColumn($db);
		$rowTypeSelect = $hasRowType ? 'row_type' : "'" . self::ROW_PAYMENT . "' AS row_type";
		$rs = $db->pquery(
			'SELECT amount, createdtime, ' . $methodSelect . ', ' . $rowTypeSelect . ', userid
			 FROM vtiger_mk_so_payment WHERE salesorderid = ? ORDER BY paymentid ASC',
			array($salesorderId)
		);
		$userMap = self::userMap($db, $rs);
		$running = 0.0;
		$surplusRunning = 0.0;
		$n = $rs ? $db->num_rows($rs) : 0;
		for ($i = 0; $i < $n; $i++) {
			$amount = (float) $db->query_result($rs, $i, 'amount');
			$rowType = self::normalizeRowType($db->query_result($rs, $i, 'row_type'));
			$isSurplus = ($rowType === self::ROW_SURPLUS);
			// Allow negative rows (absolute paid decrease from Contacts Finance / OrderMoney).
			if ($isSurplus) {
				// Dòng dư không tính vào "đã trả của đơn" — nó là tiền nằm ngoài giá trị đơn.
				$surplusRunning += $amount;
			} else {
				$running += $amount;
			}
			$remaining = $total - $running;
			if ($remaining < 0) {
				$remaining = 0;
			}
			$created = (string) $db->query_result($rs, $i, 'createdtime');
			$when = $created;
			if ($created !== '') {
				$when = (new DateTimeField($created))->getDisplayDateTimeValue();
			}
			$method = self::normalizeMethod($db->query_result($rs, $i, 'payment_method'));
			$amountDisplay = CurrencyField::convertToUserFormat($amount, null, true);
			$totalDisplay = CurrencyField::convertToUserFormat($total, null, true);
			$userId = (int) $db->query_result($rs, $i, 'userid');
			$editor = isset($userMap[$userId]) ? $userMap[$userId] : self::emptyEditor();

			$out['rows'][] = array(
				'seq' => $i + 1,
				'no' => $out['order_no'],
				'when' => $when,
				'total' => $totalDisplay,
				'amount' => $amountDisplay,
				'amount_raw' => $amount,
				'paid' => $amountDisplay,
				'remaining' => CurrencyField::convertToUserFormat($remaining, null, true),
				'remaining_raw' => $remaining,
				'method' => $method,
				'method_label' => self::methodLabel($method),
				'row_type' => $rowType,
				'is_surplus' => $isSurplus ? 1 : 0,
				'editor_id' => $userId,
				'editor' => $editor['name'],
				'editor_initial' => $editor['initial'],
				'editor_title' => $editor['title'],
			);
		}
		$out['surplus'] = $surplusRunning;
		$out['surplus_display'] = CurrencyField::convertToUserFormat($surplusRunning, null, true);
		return $out;
	}

	/**
	 * Ghi một dòng lịch sử chi trả (dùng cho cả delta âm khi giảm số đã trả).
	 * @param string $method ''|cash|transfer
	 */
	public static function insert($salesorderId, $amount, $when = null, $method = '') {
		if ($when === null || $when === '') {
			$when = date('Y-m-d H:i:s');
		}
		self::insertRow((int) $salesorderId, (float) $amount, $when, $method, self::ROW_PAYMENT);
	}

	/**
	 * Ghi dòng "khách chuyển dư" (trả nhiều hơn tổng tiền đơn).
	 * @param string $method ''|cash|transfer
	 */
	public static function insertSurplus($salesorderId, $amount, $when = null, $method = '') {
		if ($when === null || $when === '') {
			$when = date('Y-m-d H:i:s');
		}
		self::insertRow((int) $salesorderId, (float) $amount, $when, $method, self::ROW_SURPLUS);
	}

	/**
	 * Chuẩn hóa loại dòng sổ cái.
	 * @return string 'payment'|'surplus'
	 */
	public static function normalizeRowType($raw) {
		$raw = strtolower(trim((string)$raw));
		if ($raw === self::ROW_SURPLUS) {
			return self::ROW_SURPLUS;
		}
		return self::ROW_PAYMENT;
	}

	/**
	 * Bảng đã có cột payment_method hay chưa.
	 */
	public static function hasMethodColumn($db = null) {
		static $has = null;
		if ($has !== null) {
			return $has;
		}
		if ($db === null) {
			$db = PearDatabase::getInstance();
		}
		$has = false;
		try {
			$res = $db->pquery("SHOW COLUMNS FROM vtiger_mk_so_payment LIKE 'payment_method'", array());
			$has = ($res && $db->num_rows($res) > 0);
		} catch (Exception $e) {
			$has = false;
		}
		return $has;
	}

	/**
	 * Bảng đã có cột row_type hay chưa.
	 */
	public static function hasRowTypeColumn($db = null) {
		static $has = null;
		if ($has !== null) {
			return $has;
		}
		if ($db === null) {
			$db = PearDatabase::getInstance();
		}
		$has = false;
		try {
			$res = $db->pquery("SHOW COLUMNS FROM vtiger_mk_so_payment LIKE 'row_type'", array());
			$has = ($res && $db->num_rows($res) > 0);
		} catch (Exception $e) {
			$has = false;
		}
		return $has;
	}

	/**
	 * Thông tin người nhập cho các dòng trong $rs (dùng chung 1 câu query).
	 * @return array<int,array{name:string,initial:string,title:string}>
	 */
	protected static function userMap($db, $rs) {
		$ids = array();
		if ($rs) {
			$n = $db->num_rows($rs);
			for ($i = 0; $i < $n; $i++) {
				$uid = (int) $db->query_result($rs, $i, 'userid');
				if ($uid > 0 && !isset($ids[$uid])) {
					$ids[$uid] = $uid;
				}
			}
		}
		$map = array();
		if (empty($ids)) {
			return $map;
		}
		try {
			$list = array_values($ids);
			$marks = implode(',', array_fill(0, count($list), '?'));
			$res = $db->pquery(
				'SELECT id, userlabel, first_name, last_name FROM vtiger_users WHERE id IN (' . $marks . ')',
				$list
			);
			while ($res && ($row = $db->fetchByAssoc($res, -1, false))) {
				$id = (int) $row['id'];
				$label = trim((string) $row['userlabel']);
				if ($label === '') {
					$label = trim((string) $row['first_name'] . ' ' . (string) $row['last_name']);
				}
				if ($label === '') {
					$label = 'Người dùng #' . $id;
				}
				$initial = mb_substr($label, 0, 1, 'UTF-8');
				if ($initial === '') {
					$initial = '?';
				}
				$map[$id] = array(
					'name' => $label,
					'initial' => mb_strtoupper($initial, 'UTF-8'),
					'title' => 'Người nhập: ' . $label,
				);
			}
		} catch (Exception $e) {
			return $map;
		}
		return $map;
	}

	/**
	 * Dòng không rõ người nhập (dữ liệu cũ trước khi có tính năng).
	 */
	protected static function emptyEditor() {
		return array(
			'name' => '—',
			'initial' => '?',
			'title' => 'Không rõ người nhập',
		);
	}

	protected static function backfillIfEmpty($salesorderId, $amount) {
		$amount = (float) $amount;
		if ($amount <= 0.5) {
			return;
		}
		$db = PearDatabase::getInstance();
		$cnt = $db->pquery(
			'SELECT COUNT(*) AS n FROM vtiger_mk_so_payment WHERE salesorderid = ?',
			array((int) $salesorderId)
		);
		$n = ($cnt && $db->num_rows($cnt) > 0) ? (int) $db->query_result($cnt, 0, 'n') : 0;
		if ($n > 0) {
			return;
		}
		$when = date('Y-m-d H:i:s');
		$timeRs = $db->pquery(
			'SELECT createdtime FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
			array((int) $salesorderId)
		);
		if ($timeRs && $db->num_rows($timeRs) > 0) {
			$created = trim((string) $db->query_result($timeRs, 0, 'createdtime'));
			if ($created !== '' && $created !== '0000-00-00 00:00:00') {
				$when = $created;
			}
		}
		// Lần trả tạo trước khi có tính năng hình thức → để trống.
		// userid = 0 vì không biết ai thực sự nhập (không gán nhầm user đang mở màn hình).
		self::insertRow($salesorderId, $amount, $when, '', self::ROW_PAYMENT, 0);
	}

	/**
	 * @param string $rowType 'payment'|'surplus'
	 * @param int|null $userId Ép user id (dùng cho backfill = 0).
	 */
	protected static function insertRow($salesorderId, $amount, $when, $method = '', $rowType = self::ROW_PAYMENT, $userId = null) {
		global $current_user;
		if ($userId === null) {
			$userId = (!empty($current_user) && !empty($current_user->id)) ? (int)$current_user->id : 0;
		} else {
			$userId = (int) $userId;
		}
		$method = self::normalizeMethod($method);
		$rowType = self::normalizeRowType($rowType);
		$db = PearDatabase::getInstance();
		$hasMethod = self::hasMethodColumn($db);
		$hasRowType = self::hasRowTypeColumn($db);
		if ($hasMethod && $hasRowType) {
			$db->pquery(
				'INSERT INTO vtiger_mk_so_payment (salesorderid, amount, createdtime, userid, payment_method, row_type)
				 VALUES (?, ?, ?, ?, ?, ?)',
				array((int) $salesorderId, (float) $amount, $when, $userId, $method, $rowType)
			);
			return;
		}
		if ($hasMethod) {
			$db->pquery(
				'INSERT INTO vtiger_mk_so_payment (salesorderid, amount, createdtime, userid, payment_method) VALUES (?, ?, ?, ?, ?)',
				array((int) $salesorderId, (float) $amount, $when, $userId, $method)
			);
			return;
		}
		$db->pquery(
			'INSERT INTO vtiger_mk_so_payment (salesorderid, amount, createdtime, userid) VALUES (?, ?, ?, ?)',
			array((int) $salesorderId, (float) $amount, $when, $userId)
		);
	}
}
