<?php
/*+***********************************************************************************
 * SalesOrder — Nhắc thu tiền (Hẹn thu tiền).
 *
 * - Đơn đến hạn: mk_due_date <= hôm nay VÀ còn lại > 0 (total - received).
 * - Người chịu trách nhiệm: assigned_user_id (vtiger_crmentity.smownerid).
 *   Nếu đơn KHÔNG có người nhận đặt → báo cho các tài khoản admin (is_admin = on).
 * - Chống spam: bảng vtiger_mk_so_due_reminder (salesorderid + userid + due_date).
 * - Không gửi email. Admin chỉ nhận chuông; nhân viên nhận chuông + banner trong list.
 *************************************************************************************/

class SalesOrder_PaymentDueService {

	const REMINDER_TABLE = 'vtiger_mk_so_due_reminder';
	const NOTIF_TYPE = 'payment';
	const NOTIF_CHANNEL = 'salesorder_payment';

	/**
	 * @return PearDatabase
	 */
	protected static function db() {
		return PearDatabase::getInstance();
	}

	/**
	 * Đảm bảo cột mk_due_date + bảng tracking tồn tại.
	 */
	public static function ensureSchema() {
		try {
			require_once 'modules/SalesOrder/helpers/DueDateField.php';
			SalesOrder_DueDateField_Helper::ensure();
		} catch (Exception $e) {
			// ignore
		} catch (Error $e) {
			// ignore
		}
		try {
			self::db()->pquery(
				'CREATE TABLE IF NOT EXISTS ' . self::REMINDER_TABLE . ' (
					reminderid INT NOT NULL AUTO_INCREMENT,
					salesorderid INT NOT NULL,
					userid INT NOT NULL,
					remind_date DATE NOT NULL,
					created_at DATETIME NOT NULL,
					PRIMARY KEY (reminderid),
					UNIQUE KEY mk_so_due_uniq (salesorderid, userid, remind_date),
					KEY mk_so_due_user (userid, remind_date)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				array()
			);
		} catch (Exception $e) {
			// ignore
		} catch (Error $e) {
			// ignore
		}
	}

	/**
	 * Ngày hôm nay (theo múi giờ server).
	 * @return string Y-m-d
	 */
	public static function today() {
		return date('Y-m-d');
	}

	/**
	 * Tổng tiền của đơn (fallback khi total = 0 nhưng subtotal có giá trị).
	 *
	 * @param array $row
	 * @return float
	 */
	protected static function resolveTotal(array $row) {
		$total = isset($row['total']) ? (float) $row['total'] : 0.0;
		if ($total > 0) {
			return $total;
		}
		$subtotal = isset($row['subtotal']) ? (float) $row['subtotal'] : 0.0;
		if ($subtotal <= 0) {
			return 0.0;
		}
		$discount = isset($row['discount_amount']) ? (float) $row['discount_amount'] : 0.0;
		if ($discount <= 0 && !empty($row['discount_percent'])) {
			$discount = $subtotal * ((float) $row['discount_percent'] / 100.0);
		}
		$shipping = isset($row['s_h_amount']) ? (float) $row['s_h_amount'] : 0.0;
		$adjustment = isset($row['adjustment']) ? (float) $row['adjustment'] : 0.0;
		$total = $subtotal - $discount + $shipping + $adjustment;
		return $total > 0 ? $total : 0.0;
	}

	/**
	 * Số tiền còn lại phải thu.
	 *
	 * @param array $row
	 * @return float
	 */
	public static function remainingOf(array $row) {
		$total = self::resolveTotal($row);
		$received = isset($row['received']) ? (float) $row['received'] : 0.0;
		if ($received < 0) {
			$received = 0.0;
		}
		$remaining = $total - $received;
		return $remaining > 0 ? $remaining : 0.0;
	}

	/**
	 * Các đơn đến hạn (mk_due_date <= today, còn lại > 0).
	 *
	 * @param string $today Y-m-d
	 * @return array<int,array>
	 */
	public static function dueOrders($today = '') {
		self::ensureSchema();
		if ($today === '') {
			$today = self::today();
		}
		if (!SalesOrder_DueDateField_Helper::columnExists()) {
			return array();
		}
		$rows = array();
		try {
			$rs = self::db()->pquery(
				'SELECT so.salesorderid, so.salesorder_no, so.total, so.subtotal, so.discount_amount,
				        so.discount_percent, so.s_h_amount, so.adjustment, so.received, so.mk_due_date,
				        ce.smownerid, ce.label
				 FROM vtiger_salesorder so
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
				 WHERE so.mk_due_date IS NOT NULL AND so.mk_due_date <> \'0000-00-00\' AND so.mk_due_date <= ?
				 ORDER BY so.mk_due_date ASC, so.salesorderid ASC',
				array($today)
			);
		} catch (Exception $e) {
			return array();
		} catch (Error $e) {
			return array();
		}
		if (!$rs) {
			return array();
		}
		$n = self::db()->num_rows($rs);
		for ($i = 0; $i < $n; $i++) {
			$row = self::db()->fetchByAssoc($rs);
			$remaining = self::remainingOf($row);
			if ($remaining <= 0) {
				continue;
			}
			$dueDate = trim((string) $row['mk_due_date']);
			if (strlen($dueDate) > 10) {
				$dueDate = substr($dueDate, 0, 10);
			}
			$rows[] = array(
				'salesorderid' => (int) $row['salesorderid'],
				'salesorder_no' => trim(decode_html((string) $row['salesorder_no'])),
				'customer' => trim(decode_html((string) $row['label'])),
				'assigned_user_id' => (int) $row['smownerid'],
				'due_date' => $dueDate,
				'total' => self::resolveTotal($row),
				'received' => (float) $row['received'],
				'remaining' => $remaining,
				'overdue_days' => SalesOrder_DueDateField_Helper::overdueDays($dueDate, $today),
			);
		}
		return $rows;
	}

	/**
	 * Đơn đến hạn mà 1 nhân viên phụ trách.
	 *
	 * @param int $userId
	 * @param string $today
	 * @return array<int,array>
	 */
	public static function dueOrdersForUser($userId, $today = '') {
		$userId = (int) $userId;
		$out = array();
		if ($userId <= 0) {
			return $out;
		}
		foreach (self::dueOrders($today) as $order) {
			if ((int) $order['assigned_user_id'] === $userId) {
				$out[] = $order;
			}
		}
		return $out;
	}

	/**
	 * Tổng hợp nhanh cho 1 user.
	 *
	 * @param int $userId
	 * @return array{count:int,amount:float,orders:array}
	 */
	public static function dueSummary($userId) {
		$orders = self::dueOrdersForUser($userId);
		$amount = 0.0;
		foreach ($orders as $order) {
			$amount += (float) $order['remaining'];
		}
		return array(
			'count' => count($orders),
			'amount' => $amount,
			'orders' => $orders,
		);
	}

	/**
	 * Danh sách user id đang là admin (is_admin = on, status = Active).
	 *
	 * @return int[]
	 */
	public static function adminUserIds() {
		$ids = array();
		try {
			$rs = self::db()->pquery(
				"SELECT id FROM vtiger_users WHERE status = 'Active' AND deleted = 0 AND is_admin = 'on'",
				array()
			);
			if ($rs) {
				$n = self::db()->num_rows($rs);
				for ($i = 0; $i < $n; $i++) {
					$ids[] = (int) self::db()->query_result($rs, $i, 'id');
				}
			}
		} catch (Exception $e) {
			return array();
		} catch (Error $e) {
			return array();
		}
		return $ids;
	}

	/**
	 * User này có phải admin không.
	 *
	 * @param int $userId
	 * @return bool
	 */
	public static function isAdmin($userId) {
		$userId = (int) $userId;
		if ($userId <= 0) {
			return false;
		}
		try {
			$rs = self::db()->pquery(
				"SELECT is_admin FROM vtiger_users WHERE id = ? AND deleted = 0 LIMIT 1",
				array($userId)
			);
			if ($rs && self::db()->num_rows($rs) > 0) {
				$flag = strtolower(trim((string) self::db()->query_result($rs, 0, 'is_admin')));
				return ($flag === 'on' || $flag === '1');
			}
		} catch (Exception $e) {
			return false;
		} catch (Error $e) {
			return false;
		}
		return false;
	}

	/**
	 * Đã gửi nhắc cho (đơn, user, ngày hẹn) này chưa?
	 *
	 * @param int $salesorderId
	 * @param int $userId
	 * @param string $dueDate Y-m-d
	 * @return bool
	 */
	public static function alreadyNotified($salesorderId, $userId, $dueDate) {
		$salesorderId = (int) $salesorderId;
		$userId = (int) $userId;
		if ($salesorderId <= 0 || $userId <= 0) {
			return false;
		}
		try {
			$rs = self::db()->pquery(
				'SELECT reminderid FROM ' . self::REMINDER_TABLE . '
				 WHERE salesorderid = ? AND userid = ? AND remind_date = ? LIMIT 1',
				array($salesorderId, $userId, $dueDate)
			);
			return ($rs && self::db()->num_rows($rs) > 0);
		} catch (Exception $e) {
			return false;
		} catch (Error $e) {
			return false;
		}
	}

	/**
	 * Ghi nhận đã gửi (idempotent).
	 *
	 * @param int $salesorderId
	 * @param int $userId
	 * @param string $dueDate
	 * @return bool
	 */
	protected static function markNotified($salesorderId, $userId, $dueDate) {
		try {
			self::db()->pquery(
				'INSERT INTO ' . self::REMINDER_TABLE . ' (salesorderid, userid, remind_date, created_at)
				 VALUES (?,?,?,?)
				 ON DUPLICATE KEY UPDATE created_at = VALUES(created_at)',
				array((int) $salesorderId, (int) $userId, $dueDate, date('Y-m-d H:i:s'))
			);
			return true;
		} catch (Exception $e) {
			return false;
		} catch (Error $e) {
			return false;
		}
	}

	/**
	 * Link mở thẳng đơn hàng (tự động drop-down panel chi tiết).
	 *
	 * @param int $salesorderId
	 * @return string
	 */
	public static function listUrlForOrder($salesorderId) {
		return 'index.php?module=SalesOrder&view=List&app=SALES&mk_open_record=' . (int) $salesorderId;
	}

	/**
	 * Nội dung thông báo.
	 *
	 * @param array $order
	 * @return string
	 */
	public static function buildMessage(array $order) {
		$no = isset($order['salesorder_no']) && $order['salesorder_no'] !== ''
			? $order['salesorder_no']
			: ('#' . (int) $order['salesorderid']);
		$remaining = (float) $order['remaining'];
		$display = class_exists('CurrencyField')
			? CurrencyField::convertToUserFormat($remaining, null, true)
			: number_format($remaining, 0, ',', '.');
		$dueDate = isset($order['due_date']) ? $order['due_date'] : '';
		$dueDisplay = '';
		if ($dueDate !== '') {
			$parts = explode('-', $dueDate);
			if (count($parts) === 3) {
				$dueDisplay = $parts[2] . '/' . $parts[1] . '/' . $parts[0];
			} else {
				$dueDisplay = $dueDate;
			}
		}
		$overdue = (int) $order['overdue_days'];
		$title = 'Thu tiền · Đơn ' . $no;
		$body = 'Còn lại ' . $display;
		if ($dueDisplay !== '') {
			$body .= ' — hẹn thu ' . $dueDisplay;
		}
		if ($overdue > 0) {
			$body .= ' (quá hạn ' . $overdue . ' ngày)';
		}
		return $title . "\n" . $body;
	}

	/**
	 * Tạo thông báo chuông cho 1 user (nếu channel bật và chưa gửi trùng).
	 *
	 * @param int $userId
	 * @param array $order
	 * @return bool true nếu đã tạo
	 */
	public static function notifyUser($userId, array $order) {
		$userId = (int) $userId;
		if ($userId <= 0) {
			return false;
		}
		$dueDate = isset($order['due_date']) ? $order['due_date'] : self::today();
		if (self::alreadyNotified((int) $order['salesorderid'], $userId, $dueDate)) {
			return false;
		}
		try {
			require_once 'modules/Vtiger/models/NotificationService.php';
			$id = Vtiger_NotificationService::createIfEnabled(
				$userId,
				'SalesOrder',
				(int) $order['salesorderid'],
				self::buildMessage($order),
				self::NOTIF_TYPE,
				self::NOTIF_CHANNEL
			);
		} catch (Exception $e) {
			return false;
		} catch (Error $e) {
			return false;
		}
		if ($id > 0) {
			self::markNotified((int) $order['salesorderid'], $userId, $dueDate);
			return true;
		}
		return false;
	}

	/**
	 * Chạy 1 lần nhắc thu tiền (cron hằng ngày).
	 *
	 * @param string $today Y-m-d
	 * @return array{scanned:int,notified:int,orders:int}
	 */
	public static function runReminder($today = '') {
		self::ensureSchema();
		if ($today === '') {
			$today = self::today();
		}
		$orders = self::dueOrders($today);
		$notified = 0;
		foreach ($orders as $order) {
			$assignee = (int) $order['assigned_user_id'];
			if ($assignee > 0) {
				if (self::notifyUser($assignee, $order)) {
					$notified++;
				}
				continue;
			}
			// Đơn không có người nhận đặt → báo cho admin.
			foreach (self::adminUserIds() as $adminId) {
				if (self::notifyUser($adminId, $order)) {
					$notified++;
				}
			}
		}
		return array(
			'scanned' => count($orders),
			'notified' => $notified,
			'orders' => count($orders),
		);
	}

	/**
	 * Dữ liệu cho banner "Đơn đến hạn thu tiền" (chỉ nhân viên, không phải admin).
	 *
	 * @param int $userId
	 * @return array
	 */
	public static function bannerData($userId) {
		$userId = (int) $userId;
		if ($userId <= 0 || self::isAdmin($userId)) {
			return array('count' => 0, 'amount' => 0, 'items' => array());
		}
		$summary = self::dueSummary($userId);
		$items = array();
		$limit = 5;
		foreach ($summary['orders'] as $order) {
			if (count($items) >= $limit) {
				break;
			}
			$remaining = (float) $order['remaining'];
			$items[] = array(
				'id' => (int) $order['salesorderid'],
				'no' => $order['salesorder_no'],
				'due_date' => $order['due_date'],
				'overdue_days' => (int) $order['overdue_days'],
				'remaining_display' => class_exists('CurrencyField')
					? CurrencyField::convertToUserFormat($remaining, null, true)
					: number_format($remaining, 0, ',', '.'),
				'url' => self::listUrlForOrder($order['salesorderid']),
			);
		}
		return array(
			'count' => $summary['count'],
			'amount' => $summary['amount'],
			'items' => $items,
		);
	}
}
