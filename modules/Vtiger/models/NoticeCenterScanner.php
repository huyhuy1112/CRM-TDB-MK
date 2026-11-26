<?php
/*+***********************************************************************************
 * NoticeCenterScanner — quét nguồn dữ liệu để nạp vào Trung tâm thông báo.
 *
 * Idempotent: mỗi notice dùng source_key duy nhất nên chạy lại không nhân bản.
 *
 * P3 — nguồn đã nối:
 *   C1/C2 Thu tiền · C3 Hẹn lại TT · C4 Hóa đơn/Báo giá
 *   D1/D2 Hàng hạn · E1 Tồn thấp · E2 Bán chậm · E3 Đối chiếu tồn
 *   A1 R1 gọi lại · A2 Lớp offline · A3 Lịch hẹn tag · A4 Calendar · A5 Task Lead
 *   A6 Next action HĐ · A7 Hẹn giờ
 *   B1 Cơ hội · B2 Dự án/Task · B3 SLA quá hạn · B4/B5 Việc
 *   F1 CSKH R01–R28 · F2 NL alert
 *   G1 Mention · G2 Assign · G3 Hệ thống (từ vtiger_notifications)
 *************************************************************************************/

class Vtiger_NoticeCenterScanner {

	/**
	 * @return PearDatabase
	 */
	protected static function db() {
		return PearDatabase::getInstance();
	}

	/**
	 * Quét toàn bộ nguồn đang hỗ trợ.
	 *
	 * @param array $opts ownerid (0 = tất cả), limit
	 * @return array thống kê theo loại
	 */
	public static function scan(array $opts = array()) {
		Vtiger_NoticeCenterService::ensureSchema();
		self::ensureCron();
		$stats = array();

		$stats = array_merge($stats, self::scanPaymentDue($opts));
		$stats = array_merge($stats, self::scanPaymentReschedule($opts));
		$stats = array_merge($stats, self::scanInvoiceQuoteDue($opts));
		$stats = array_merge($stats, self::scanWarehouseExpiry($opts));
		$stats = array_merge($stats, self::scanLowStock($opts));
		$stats = array_merge($stats, self::scanSlowMoving($opts));
		$stats = array_merge($stats, self::scanStockReconcile($opts));
		$stats = array_merge($stats, self::scanLeadTasks($opts));
		$stats = array_merge($stats, self::scanCalendarActivities($opts));
		$stats = array_merge($stats, self::scanPotentials($opts));
		$stats = array_merge($stats, self::scanProjects($opts));
		$stats = array_merge($stats, self::scanSlaOverdue($opts));
		$stats = array_merge($stats, self::scanOfflineR1($opts));
		$stats = array_merge($stats, self::scanOfflineClass($opts));
		$stats = array_merge($stats, self::scanCskhAlerts($opts));
		$stats = array_merge($stats, self::scanLifecycleAlerts($opts));
		$stats = array_merge($stats, self::scanNlAlerts($opts));
		$stats = array_merge($stats, self::scanServiceContractNextAction($opts));
		$stats = array_merge($stats, self::scanScheduledNotifications($opts));
		$stats = array_merge($stats, self::scanBellNotifications($opts));
		$stats = array_merge($stats, self::scanOpenTodos($opts));

		// Lịch hẹn đã quá ngưỡng phút → chuyển Cảnh báo (kể cả bản ghi cũ chưa quét lại).
		$promoted = Vtiger_NoticeCenterService::promoteOverdueAppointments();
		if ($promoted > 0) {
			$stats['_promoted_late'] = $promoted;
		}

		return $stats;
	}

	/**
	 * Đăng ký cron quét Notice Center (1 giờ/lần) nếu chưa có.
	 */
	public static function ensureCron() {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		try {
			if (!class_exists('Vtiger_Cron', false)) {
				require_once 'vtlib/Vtiger/Cron.php';
			}
			$existing = Vtiger_Cron::getInstance('NoticeCenterScan');
			if ($existing) {
				return;
			}
			Vtiger_Cron::register(
				'NoticeCenterScan',
				'cron/modules/Home/NoticeCenterScan.service',
				3600,
				'Home',
				1,
				0,
				'Quét Trung tâm cảnh báo / thông báo / lịch hẹn'
			);
		} catch (Exception $e) {
			// ignore
		} catch (Error $e) {
			// ignore
		}
	}

	/**
	 * Tạo notice và cộng thống kê.
	 */
	protected static function push(array &$stats, array $row) {
		$id = Vtiger_NoticeCenterService::upsert($row);
		$type = $row['type'];
		if (!isset($stats[$type])) {
			$stats[$type] = 0;
		}
		$stats[$type]++;
		return $id;
	}

	/**
	 * C1 / C2 — Hẹn thu tiền & thu tiền quá hạn.
	 *
	 * @param array $opts
	 * @return array
	 */
	protected static function scanPaymentDue(array $opts) {
		$stats = array();
		try {
			require_once 'modules/SalesOrder/helpers/PaymentDueService.php';
		} catch (Exception $e) {
			return $stats;
		}
		if (!class_exists('SalesOrder_PaymentDueService')) {
			return $stats;
		}
		try {
			$today = date('Y-m-d');
			$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_thu_tien_toi_han_ngay', 3);
			$overdueDays = (int) Vtiger_NoticeCenterService::numSetting('th_thu_tien_qua_han_ngay', 0);
			$orders = SalesOrder_PaymentDueService::dueOrders($today);
		} catch (Exception $e) {
			return $stats;
		} catch (Error $e) {
			return $stats;
		}
		foreach ($orders as $order) {
			$ownerId = (int) $order['assigned_user_id'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$dueDate = (string) $order['due_date'];
			$overdue = (int) $order['overdue_days'];
			$remaining = (float) $order['remaining'];
			$isOverdue = ($overdue > 0);
			$type = $isOverdue ? 'c2_qua_han_thu_tien' : 'c1_hen_thu_tien';
			if ($isOverdue && $overdue < $overdueDays) {
				// chưa đủ ngưỡng khẩn cấp → vẫn ghi nhưng mức cảnh báo
				$severity = Vtiger_NoticeCenterService::SEV_CANH_BAO;
			} elseif ($isOverdue) {
				$severity = Vtiger_NoticeCenterService::SEV_KHANH_CAP;
			} else {
				$severity = Vtiger_NoticeCenterService::severityByDays($dueDate, $warnDays, $warnDays);
			}
			$title = 'Hẹn thu tiền #' . $order['salesorder_no'];
			if ($isOverdue) {
				$title = 'Quá hạn thu tiền #' . $order['salesorder_no'] . ' (' . $overdue . ' ngày)';
			}
			$body = 'Khách: ' . $order['customer']
				. ' · Còn lại: ' . number_format($remaining, 0, ',', '.')
				. ' · Hẹn thu: ' . date('d/m/Y', strtotime($dueDate));
			$url = Vtiger_NoticeCenterService::recordListUrl('SalesOrder', (int) $order['salesorderid'], 'SALES');
			self::push($stats, array(
				'ownerid'      => $ownerId,
				'type'         => $type,
				'severity'     => $severity,
				'source_module' => 'SalesOrder',
				'source_id'    => (int) $order['salesorderid'],
				'title'        => $title,
				'body'         => $body,
				'url'          => $url,
				'due_at'       => $dueDate,
				'source_key'   => 'so:' . (int) $order['salesorderid'] . ':' . $type . ':' . $dueDate,
			));
		}
		return $stats;
	}

	/**
	 * C3 — Hẹn lại thanh toán (đơn đã đổi ngày hẹn ≥ 2 lần, còn nợ).
	 *
	 * Nguồn: SalesOrder.mk_due_date + mk_due_appoint_count (Invoice PaymentFollowUp → reschedule).
	 *
	 * @param array $opts
	 * @return array
	 */
	protected static function scanPaymentReschedule(array $opts) {
		$stats = array();
		try {
			require_once 'modules/SalesOrder/helpers/DueDateField.php';
			require_once 'modules/SalesOrder/helpers/PaymentDueService.php';
			SalesOrder_DueDateField_Helper::ensure();
			SalesOrder_PaymentDueService::ensureSchema();
		} catch (Exception $e) {
			return $stats;
		} catch (Error $e) {
			return $stats;
		}
		if (!class_exists('SalesOrder_DueDateField_Helper') || !class_exists('SalesOrder_PaymentDueService')) {
			return $stats;
		}
		$db = self::db();
		$today = date('Y-m-d');
		$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_thu_tien_toi_han_ngay', 3);
		$countCol = SalesOrder_DueDateField_Helper::APPOINT_COUNT_COLUMN;
		try {
			$colRes = $db->pquery('SHOW COLUMNS FROM vtiger_salesorder LIKE ?', array($countCol));
			if (!$colRes || $db->num_rows($colRes) === 0) {
				return $stats;
			}
			$res = $db->pquery(
				'SELECT so.salesorderid, so.salesorder_no, so.total, so.subtotal, so.discount_amount,
				        so.discount_percent, so.s_h_amount, so.adjustment, so.received, so.mk_due_date,
				        so.' . $countCol . ' AS appoint_count,
				        ce.smownerid, ce.label
				 FROM vtiger_salesorder so
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
				 WHERE so.mk_due_date IS NOT NULL AND so.mk_due_date <> \'0000-00-00\'
				   AND so.' . $countCol . ' >= 2
				 ORDER BY so.mk_due_date ASC, so.salesorderid ASC
				 LIMIT 400',
				array()
			);
		} catch (Exception $e) {
			return $stats;
		} catch (Error $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$remaining = SalesOrder_PaymentDueService::remainingOf($row);
			if ($remaining <= 0) {
				continue;
			}
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$dueDate = substr(trim((string) $row['mk_due_date']), 0, 10);
			if ($dueDate === '') {
				continue;
			}
			$appointCount = (int) $row['appoint_count'];
			$soId = (int) $row['salesorderid'];
			$soNo = trim(function_exists('decode_html') ? decode_html((string) $row['salesorder_no']) : (string) $row['salesorder_no']);
			$customer = trim(function_exists('decode_html') ? decode_html((string) $row['label']) : (string) $row['label']);
			$severity = Vtiger_NoticeCenterService::severityByDays($dueDate, $warnDays, $warnDays, $today);
			$title = 'Hẹn lại thanh toán #' . ($soNo !== '' ? $soNo : $soId)
				. ' (' . $appointCount . '/' . SalesOrder_DueDateField_Helper::MAX_APPOINTMENTS . ')';
			$body = 'Khách: ' . ($customer !== '' ? $customer : '—')
				. ' · Còn lại: ' . number_format($remaining, 0, ',', '.')
				. ' · Ngày hẹn mới: ' . date('d/m/Y', strtotime($dueDate));
			$url = self::paymentFollowUpUrl($soId);
			self::push($stats, array(
				'ownerid'       => $ownerId,
				'type'          => 'c3_hen_lai_tt',
				'severity'      => $severity,
				'source_module' => 'SalesOrder',
				'source_id'     => $soId,
				'title'         => $title,
				'body'          => $body,
				'url'           => $url,
				'due_at'        => $dueDate,
				'source_key'    => 'so:' . $soId . ':c3:' . $dueDate . ':' . $appointCount,
			));
		}
		return $stats;
	}

	/**
	 * URL mở đơn / hóa đơn liên quan để theo dõi hẹn thu.
	 *
	 * @param int $soId
	 * @return string
	 */
	protected static function paymentFollowUpUrl($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return 'index.php?module=SalesOrder&view=List&app=SALES';
		}
		try {
			$db = self::db();
			$rs = $db->pquery(
				'SELECT i.invoiceid
				 FROM vtiger_invoice i
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = i.invoiceid AND ce.deleted = 0
				 WHERE i.salesorderid = ?
				 ORDER BY i.invoiceid DESC
				 LIMIT 1',
				array($soId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$invId = (int) $db->query_result($rs, 0, 'invoiceid');
				if ($invId > 0) {
					return Vtiger_NoticeCenterService::recordListUrl('Invoice', $invId, 'SALES');
				}
			}
		} catch (Exception $e) {
			// fall through
		} catch (Error $e) {
			// fall through
		}
		return Vtiger_NoticeCenterService::recordListUrl('SalesOrder', $soId, 'SALES');
	}

	/**
	 * D1 / D2 — Hàng sắp hết hạn / đã hết hạn.
	 *
	 * @param array $opts
	 * @return array
	 */
	protected static function scanWarehouseExpiry(array $opts) {
		$stats = array();
		try {
			$db = self::db();
			$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_hang_sap_het_han_ngay', 90);
			$critDays = (int) Vtiger_NoticeCenterService::numSetting('th_hang_ngay_khanh_cap', 30);
			$today = date('Y-m-d');
			$limitDate = date('Y-m-d', strtotime('+' . max(0, $warnDays) . ' days'));
			$res = $db->pquery(
				'SELECT stockid, product_name, expired_date, quantity, warehouse_name
				 FROM vtiger_warehouse_stock
				 WHERE expired_date IS NOT NULL AND expired_date <> \'\'
				   AND expired_date <= ?
				 LIMIT 500',
				array($limitDate)
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$stockId = (int) $row['stockid'];
			$expired = trim((string) $row['expired_date']);
			if (strlen($expired) > 10) {
				$expired = substr($expired, 0, 10);
			}
			$isExpired = ($expired < $today);
			$type = $isExpired ? 'd2_da_het_han' : 'd1_sap_het_han';
			$severity = Vtiger_NoticeCenterService::severityForExpiry($expired, $warnDays, $critDays, $today);
			$title = ($isExpired ? 'Đã hết hạn: ' : 'Sắp hết hạn: ') . $row['product_name'];
			$body = 'Hạn: ' . date('d/m/Y', strtotime($expired))
				. ' · Tồn: ' . rtrim(rtrim(number_format((float) $row['quantity'], 2, ',', '.'), '0'), ',');
			if (!empty($row['warehouse_name'])) {
				$body .= ' · Kho: ' . $row['warehouse_name'];
			}
			self::push($stats, array(
				'ownerid'      => self::warehouseOwnerId(),
				'type'         => $type,
				'severity'     => $severity,
				'source_module' => 'Warehouse',
				'source_id'    => $stockId,
				'title'        => $title,
				'body'         => $body,
				'url'          => 'index.php?module=Warehouse&view=List&app=INVENTORY&stockid=' . $stockId,
				'due_at'       => $expired,
				'source_key'   => 'wh:' . $stockId . ':' . $type . ':' . $expired,
			));
		}
		return $stats;
	}

	/**
	 * E1 — Tồn kho thấp.
	 *
	 * @param array $opts
	 * @return array
	 */
	protected static function scanLowStock(array $opts) {
		$stats = array();
		try {
			$db = self::db();
			$warn = (int) Vtiger_NoticeCenterService::numSetting('th_ton_thap', 5);
			$crit = (int) Vtiger_NoticeCenterService::numSetting('th_ton_cuc_thap', 2);
			if ($warn <= 0) {
				return $stats;
			}
			$res = $db->pquery(
				'SELECT stockid, product_name, quantity, warehouse_name
				 FROM vtiger_warehouse_stock
				 WHERE quantity > 0 AND quantity < ?
				 LIMIT 300',
				array($warn)
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$stockId = (int) $row['stockid'];
			$qty = (float) $row['quantity'];
			$severity = ($qty <= $crit && $crit > 0)
				? Vtiger_NoticeCenterService::SEV_KHANH_CAP
				: Vtiger_NoticeCenterService::SEV_CANH_BAO;
			$title = 'Tồn kho thấp: ' . $row['product_name'];
			$body = 'Còn ' . rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',') . ' (ngưỡng cảnh báo: ' . $warn . ')';
			if (!empty($row['warehouse_name'])) {
				$body .= ' · Kho: ' . $row['warehouse_name'];
			}
			self::push($stats, array(
				'ownerid'      => self::warehouseOwnerId(),
				'type'         => 'e1_ton_thap',
				'severity'     => $severity,
				'source_module' => 'Warehouse',
				'source_id'    => $stockId,
				'title'        => $title,
				'body'         => $body,
				'url'          => 'index.php?module=Warehouse&view=List&app=INVENTORY&stockid=' . $stockId,
				'due_at'       => null,
				'source_key'   => 'wh:' . $stockId . ':low',
			));
		}
		return $stats;
	}

	/**
	 * A5 — Task của Lead.
	 *
	 * @param array $opts
	 * @return array
	 */
	protected static function scanLeadTasks(array $opts) {
		$stats = array();
		try {
			$db = self::db();
			$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_task_sap_het_han_ngay', 1);
			$res = $db->pquery(
				'SELECT t.id, t.leadid, t.subject, t.status, t.due_at, t.due_label, ce.smownerid,
				        ld.firstname, ld.lastname
				 FROM bace_lead_calendar_tasks t
				 LEFT JOIN vtiger_crmentity ce ON ce.crmid = t.leadid AND ce.deleted = 0
				 LEFT JOIN vtiger_leaddetails ld ON ld.leadid = t.leadid
				 WHERE t.due_at IS NOT NULL AND t.status NOT IN (\'done\',\'closed\',\'completed\')
				 LIMIT 300'
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$dueAt = (string) $row['due_at'];
			$severity = Vtiger_NoticeCenterService::severityByDays($dueAt, $warnDays, $warnDays);
			$leadName = trim($row['firstname'] . ' ' . $row['lastname']);
			$subject = trim((string) $row['subject']);
			$title = $subject !== '' ? $subject : ('Task #' . (int) $row['id']);
			$body = 'Lead: ' . ($leadName !== '' ? $leadName : ('#' . (int) $row['leadid']));
			if (!empty($row['due_label'])) {
				$body .= ' · ' . $row['due_label'];
			}
			self::push($stats, array(
				'ownerid'      => $ownerId,
				'type'         => 'a5_task_lead',
				'severity'     => $severity,
				'source_module' => 'Leads',
				'source_id'    => (int) $row['leadid'],
				'title'        => $title,
				'body'         => $body,
				'url'          => Vtiger_NoticeCenterService::recordListUrl('Leads', (int) $row['leadid'], 'SALES'),
				'due_at'       => $dueAt,
				'source_key'   => 'leadtask:' . (int) $row['id'] . ':' . substr($dueAt, 0, 10),
			));
		}
		return $stats;
	}

	/**
	 * A4 — Lịch sự kiện / Task (Calendar).
	 *
	 * @param array $opts
	 * @return array
	 */
	protected static function scanCalendarActivities(array $opts) {
		$stats = array();
		try {
			$db = self::db();
			$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_task_sap_het_han_ngay', 1);
			$res = $db->pquery(
				'SELECT a.activityid, a.subject, a.activitytype, a.status, a.due_date, a.date_start,
				        ce.smownerid
				 FROM vtiger_activity a
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = a.activityid AND ce.deleted = 0
				 WHERE a.activitytype <> \'Emails\'
				   AND (a.status IS NULL OR a.status NOT IN (\'Completed\',\'Deferred\',\'Cancelled\'))
				   AND ((a.due_date IS NOT NULL AND a.due_date <> \'\') OR (a.date_start IS NOT NULL AND a.date_start <> \'\'))
				 LIMIT 300'
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$dueRaw = trim((string) $row['due_date']);
			if ($dueRaw === '') {
				$dueRaw = trim((string) $row['date_start']);
			}
			if ($dueRaw === '') {
				continue;
			}
			$severity = Vtiger_NoticeCenterService::severityByDays($dueRaw, $warnDays, $warnDays);
			$typeLabel = trim((string) $row['activitytype']);
			$title = trim((string) $row['subject']);
			if ($title === '') {
				$title = $typeLabel . ' #' . (int) $row['activityid'];
			}
			$body = 'Loại: ' . ($typeLabel !== '' ? $typeLabel : 'Task');
			self::push($stats, array(
				'ownerid'      => $ownerId,
				'type'         => 'a4_lich_su_kien',
				'severity'     => $severity,
				'source_module' => 'Calendar',
				'source_id'    => (int) $row['activityid'],
				'title'        => $title,
				'body'         => $body,
				'url'          => Vtiger_NoticeCenterService::recordListUrl('Calendar', (int) $row['activityid'], 'MANAGEMENT'),
				'due_at'       => $dueRaw,
				'source_key'   => 'cal:' . (int) $row['activityid'] . ':' . substr($dueRaw, 0, 10),
			));
		}
		return $stats;
	}

	/**
	 * B1 — Cơ hội sắp đến hạn.
	 *
	 * @param array $opts
	 * @return array
	 */
	protected static function scanPotentials(array $opts) {
		$stats = array();
		try {
			$db = self::db();
			$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_co_hoi_den_han_ngay', 3);
			$res = $db->pquery(
				'SELECT p.potentialid, p.potentialname, p.duedate, p.potentialstatus, ce.smownerid
				 FROM vtiger_potential p
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.potentialid AND ce.deleted = 0
				 WHERE p.duedate IS NOT NULL AND p.duedate <> \'\'
				   AND (p.potentialstatus IS NULL OR LOWER(p.potentialstatus) NOT IN (\'closed won\',\'closed lost\',\'lost\',\'won\'))
				 LIMIT 300'
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$due = trim((string) $row['duedate']);
			if (strlen($due) > 10) {
				$due = substr($due, 0, 10);
			}
			$severity = Vtiger_NoticeCenterService::severityByDays($due, $warnDays, $warnDays);
			$title = trim((string) $row['potentialname']);
			if ($title === '') {
				$title = 'Cơ hội #' . (int) $row['potentialid'];
			}
			self::push($stats, array(
				'ownerid'      => $ownerId,
				'type'         => 'b1_co_hoi_den_han',
				'severity'     => $severity,
				'source_module' => 'Potentials',
				'source_id'    => (int) $row['potentialid'],
				'title'        => $title,
				'body'         => 'Đến hạn: ' . date('d/m/Y', strtotime($due)),
				'url'          => Vtiger_NoticeCenterService::recordListUrl('Potentials', (int) $row['potentialid'], 'SALES'),
				'due_at'       => $due,
				'source_key'   => 'opp:' . (int) $row['potentialid'] . ':' . $due,
			));
		}
		return $stats;
	}

	/**
	 * C4 — Hóa đơn / báo giá đến hạn.
	 */
	protected static function scanInvoiceQuoteDue(array $opts) {
		$stats = array();
		$db = self::db();
		$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_thu_tien_toi_han_ngay', 3);
		$horizon = date('Y-m-d', strtotime('+' . max(1, $warnDays * 5) . ' days'));
		try {
			$res = $db->pquery(
				"SELECT i.invoiceid AS rid, i.subject, i.invoicestatus, i.duedate, ce.smownerid, 'Invoice' AS modname
				 FROM vtiger_invoice i
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = i.invoiceid AND ce.deleted = 0
				 WHERE i.duedate IS NOT NULL AND i.duedate <= ?
				   AND (i.invoicestatus IS NULL OR i.invoicestatus NOT IN ('Paid','Cancel','Cancelled'))
				 LIMIT 200",
				array($horizon)
			);
			if ($res) {
				while ($row = $db->fetchByAssoc($res)) {
					self::pushDueDoc($stats, $opts, $row, 'c4_hoa_don_bao_gia', $warnDays);
				}
			}
			$res2 = $db->pquery(
				"SELECT q.quoteid AS rid, q.subject, q.quotestage AS invoicestatus, q.validtill AS duedate, ce.smownerid, 'Quotes' AS modname
				 FROM vtiger_quotes q
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = q.quoteid AND ce.deleted = 0
				 WHERE q.validtill IS NOT NULL AND q.validtill <= ?
				   AND (q.quotestage IS NULL OR LOWER(q.quotestage) NOT IN ('accepted','rejected','cancelled','lost'))
				 LIMIT 200",
				array($horizon)
			);
			if ($res2) {
				while ($row = $db->fetchByAssoc($res2)) {
					self::pushDueDoc($stats, $opts, $row, 'c4_hoa_don_bao_gia', $warnDays);
				}
			}
		} catch (Exception $e) {
			return $stats;
		}
		return $stats;
	}

	protected static function pushDueDoc(array &$stats, array $opts, array $row, $type, $warnDays) {
		$ownerId = (int) $row['smownerid'];
		if ($ownerId <= 0) {
			return;
		}
		if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
			return;
		}
		$due = substr(trim((string) $row['duedate']), 0, 10);
		if ($due === '') {
			return;
		}
		$mod = (string) $row['modname'];
		$rid = (int) $row['rid'];
		$title = trim((string) $row['subject']);
		if ($title === '') {
			$title = $mod . ' #' . $rid;
		}
		self::push($stats, array(
			'ownerid' => $ownerId,
			'type' => $type,
			'severity' => Vtiger_NoticeCenterService::severityByDays($due, $warnDays, $warnDays),
			'source_module' => $mod,
			'source_id' => $rid,
			'title' => ($due < date('Y-m-d') ? 'Quá hạn: ' : 'Đến hạn: ') . $title,
			'body' => 'Hạn: ' . date('d/m/Y', strtotime($due)),
			'url' => Vtiger_NoticeCenterService::recordListUrl($mod, $rid, 'SALES'),
			'due_at' => $due,
			'source_key' => strtolower($mod) . ':' . $rid . ':c4:' . $due,
		));
	}

	/**
	 * E2 — Hàng bán chậm.
	 */
	protected static function scanSlowMoving(array $opts) {
		$stats = array();
		try {
			require_once 'modules/Warehouse/helpers/SlowMovingHelper.php';
			if (!class_exists('Warehouse_SlowMoving_Helper')) {
				return $stats;
			}
			$minRisk = 1.0;
			$result = Warehouse_SlowMoving_Helper::compute('', $minRisk);
			$items = isset($result['items']) && is_array($result['items']) ? $result['items'] : array();
			$owner = self::warehouseOwnerId();
			if ($owner <= 0) {
				return $stats;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $owner) {
				return $stats;
			}
			$n = 0;
			foreach ($items as $item) {
				if ($n >= 200) {
					break;
				}
				$risk = isset($item['risk_score']) ? (float) $item['risk_score'] : 0;
				if ($risk < $minRisk) {
					continue;
				}
				$pid = isset($item['productid']) ? (int) $item['productid'] : 0;
				$name = isset($item['product_name']) ? (string) $item['product_name'] : ('SP #' . $pid);
				$wh = isset($item['warehouse_id']) ? (string) $item['warehouse_id'] : '';
				$doi = isset($item['doi']) ? $item['doi'] : null;
				$dsi = isset($item['dsi']) ? $item['dsi'] : null;
				$body = 'Risk: ' . round($risk, 1);
				if ($doi !== null) {
					$body .= ' · DOI: ' . round((float) $doi, 1);
				}
				if ($dsi !== null) {
					$body .= ' · DSI: ' . (int) $dsi . ' ngày';
				}
				if ($wh !== '') {
					$body .= ' · Kho: ' . $wh;
				}
				$sev = ($risk >= 3)
					? Vtiger_NoticeCenterService::SEV_KHANH_CAP
					: Vtiger_NoticeCenterService::SEV_CANH_BAO;
				self::push($stats, array(
					'ownerid' => $owner,
					'type' => 'e2_ban_cham',
					'severity' => $sev,
					'source_module' => 'Warehouse',
					'source_id' => $pid,
					'title' => 'Bán chậm: ' . $name,
					'body' => $body,
					'url' => 'index.php?module=Warehouse&view=List&app=INVENTORY',
					'due_at' => null,
					'source_key' => 'slow:' . $wh . ':' . $pid,
				));
				$n++;
			}
		} catch (Exception $e) {
			return $stats;
		} catch (Error $e) {
			return $stats;
		}
		return $stats;
	}

	/**
	 * E3 — Đối chiếu tồn kho.
	 *
	 * Báo khi:
	 *  - Kho đang mở phiên kiểm kê (stock_fill_open = 1), hoặc
	 *  - Kho chưa có đợt import/đối soát trong N ngày (th_doi_chieu_ngay).
	 *
	 * @param array $opts
	 * @return array
	 */
	protected static function scanStockReconcile(array $opts) {
		$stats = array();
		$owner = self::warehouseOwnerId();
		if ($owner <= 0) {
			return $stats;
		}
		if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $owner) {
			return $stats;
		}
		$maxDays = (int) Vtiger_NoticeCenterService::numSetting('th_doi_chieu_ngay', 30);
		if ($maxDays <= 0) {
			$maxDays = 30;
		}
		$db = self::db();
		$today = date('Y-m-d');
		try {
			require_once 'modules/Warehouse/helpers/StockReconcileHelper.php';
			if (class_exists('Warehouse_StockReconcile_Helper')) {
				Warehouse_StockReconcile_Helper::ensureSchema($db);
			}
		} catch (Exception $e) {
			// continue with warehouse list only
		} catch (Error $e) {
			// continue
		}

		$hasFillCol = false;
		try {
			$col = $db->pquery('SHOW COLUMNS FROM vtiger_warehouse LIKE ?', array('stock_fill_open'));
			$hasFillCol = ($col && $db->num_rows($col) > 0);
		} catch (Exception $e) {
			$hasFillCol = false;
		}

		$select = 'warehouseid, code, name, status';
		if ($hasFillCol) {
			$select .= ', stock_fill_open';
		}
		try {
			$res = $db->pquery(
				'SELECT ' . $select . '
				 FROM vtiger_warehouse
				 WHERE deleted = 0
				 ORDER BY warehouseid ASC
				 LIMIT 100',
				array()
			);
		} catch (Exception $e) {
			return $stats;
		} catch (Error $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}

		while ($row = $db->fetchByAssoc($res)) {
			$status = strtolower(trim((string) (isset($row['status']) ? $row['status'] : '')));
			if (in_array($status, array('inactive', 'archived', 'disabled', 'ngưng', 'ngung', 'đóng', 'dong'), true)) {
				continue;
			}
			$code = trim((string) $row['code']);
			if ($code === '') {
				continue;
			}
			$name = trim(function_exists('decode_html') ? decode_html((string) $row['name']) : (string) $row['name']);
			if ($name === '') {
				$name = $code;
			}
			$fillOpen = $hasFillCol ? ((int) $row['stock_fill_open'] === 1) : false;
			$lastBatchAt = '';
			$daysSince = null;
			try {
				$br = $db->pquery(
					'SELECT createdtime FROM vtiger_warehouse_stock_batch
					 WHERE warehouse_id = ?
					 ORDER BY createdtime DESC
					 LIMIT 1',
					array($code)
				);
				if ($br && $db->num_rows($br) > 0) {
					$lastBatchAt = substr(trim((string) $db->query_result($br, 0, 'createdtime')), 0, 10);
					if ($lastBatchAt !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $lastBatchAt)) {
						$daysSince = (int) floor((strtotime($today) - strtotime($lastBatchAt)) / 86400);
					}
				}
			} catch (Exception $e) {
				$lastBatchAt = '';
			}

			$needs = false;
			$reason = '';
			$severity = Vtiger_NoticeCenterService::SEV_CANH_BAO;
			$dueAt = $today;

			if ($fillOpen) {
				$needs = true;
				$reason = 'Đang mở phiên kiểm kê / đối chiếu tồn';
				$severity = Vtiger_NoticeCenterService::SEV_KHANH_CAP;
			} elseif ($lastBatchAt === '') {
				$needs = true;
				$reason = 'Chưa có đợt import tồn để đối soát';
				$severity = Vtiger_NoticeCenterService::SEV_CANH_BAO;
			} elseif ($daysSince !== null && $daysSince >= $maxDays) {
				$needs = true;
				$reason = 'Lần đối soát gần nhất: ' . date('d/m/Y', strtotime($lastBatchAt))
					. ' (' . $daysSince . ' ngày trước, ngưỡng ' . $maxDays . ' ngày)';
				$severity = ($daysSince >= ($maxDays * 2))
					? Vtiger_NoticeCenterService::SEV_KHANH_CAP
					: Vtiger_NoticeCenterService::SEV_CANH_BAO;
				$dueAt = date('Y-m-d', strtotime($lastBatchAt . ' +' . $maxDays . ' days'));
			}

			if (!$needs) {
				continue;
			}

			self::push($stats, array(
				'ownerid'       => $owner,
				'type'          => 'e3_doi_chieu',
				'severity'      => $severity,
				'source_module' => 'Warehouse',
				'source_id'     => (int) $row['warehouseid'],
				'title'         => 'Đối chiếu tồn kho: ' . $name,
				'body'          => $reason . ' · Mã kho: ' . $code,
				'url'           => Vtiger_NoticeCenterService::recordListUrl('Warehouse', $code, 'INVENTORY'),
				'due_at'        => $dueAt,
				'source_key'    => 'wh:reconcile:' . $code . ':' . ($fillOpen ? 'fill' : ($lastBatchAt !== '' ? $lastBatchAt : 'none')),
			));
		}
		return $stats;
	}

	/**
	 * B2 — Dự án / ProjectTask sắp hết hạn.
	 */
	protected static function scanProjects(array $opts) {
		$stats = array();
		$db = self::db();
		$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_task_sap_het_han_ngay', 1);
		$horizon = date('Y-m-d', strtotime('+' . max(7, $warnDays * 14) . ' days'));
		try {
			$res = $db->pquery(
				"SELECT p.projectid AS rid, p.projectname AS title, p.enddate AS due_at, ce.smownerid, 'Project' AS modname
				 FROM vtiger_project p
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.projectid AND ce.deleted = 0
				 WHERE p.enddate IS NOT NULL AND p.enddate <= ?
				   AND (p.projectstatus IS NULL OR LOWER(p.projectstatus) NOT IN ('completed','cancelled','archived'))
				 LIMIT 200",
				array($horizon)
			);
			if ($res) {
				while ($row = $db->fetchByAssoc($res)) {
					self::pushProjectRow($stats, $opts, $row, $warnDays);
				}
			}
			$res2 = $db->pquery(
				"SELECT t.projecttaskid AS rid, t.projecttaskname AS title, t.enddate AS due_at, ce.smownerid, 'ProjectTask' AS modname
				 FROM vtiger_projecttask t
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = t.projecttaskid AND ce.deleted = 0
				 WHERE t.enddate IS NOT NULL AND t.enddate <= ?
				   AND (t.projecttaskstatus IS NULL OR LOWER(t.projecttaskstatus) NOT IN ('completed','canceled','cancelled'))
				 LIMIT 200",
				array($horizon)
			);
			if ($res2) {
				while ($row = $db->fetchByAssoc($res2)) {
					self::pushProjectRow($stats, $opts, $row, $warnDays);
				}
			}
		} catch (Exception $e) {
			return $stats;
		}
		return $stats;
	}

	protected static function pushProjectRow(array &$stats, array $opts, array $row, $warnDays) {
		$ownerId = (int) $row['smownerid'];
		if ($ownerId <= 0) {
			return;
		}
		if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
			return;
		}
		$due = substr(trim((string) $row['due_at']), 0, 10);
		$mod = (string) $row['modname'];
		$rid = (int) $row['rid'];
		$title = trim((string) $row['title']);
		if ($title === '') {
			$title = $mod . ' #' . $rid;
		}
		self::push($stats, array(
			'ownerid' => $ownerId,
			'type' => 'b2_du_an_task_het_han',
			'severity' => Vtiger_NoticeCenterService::severityByDays($due, $warnDays, $warnDays),
			'source_module' => $mod,
			'source_id' => $rid,
			'title' => $title,
			'body' => 'Hạn: ' . date('d/m/Y', strtotime($due)),
			'url' => Vtiger_NoticeCenterService::recordListUrl($mod, $rid),
			'due_at' => $due,
			'source_key' => strtolower($mod) . ':' . $rid . ':end:' . $due,
		));
	}

	/**
	 * B3 — Ticket SLA quá hạn.
	 */
	protected static function scanSlaOverdue(array $opts) {
		$stats = array();
		$db = self::db();
		try {
			$res = $db->pquery(
				"SELECT s.id, s.ticket_id, s.deadline_at, s.status, ce.smownerid, t.title
				 FROM ticket_sla s
				 INNER JOIN vtiger_troubletickets t ON t.ticketid = s.ticket_id
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = s.ticket_id AND ce.deleted = 0
				 WHERE s.status = 'overdue'
				    OR (s.status = 'pending' AND s.deadline_at < NOW())
				 LIMIT 200",
				array()
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$tid = (int) $row['ticket_id'];
			$due = (string) $row['deadline_at'];
			$title = trim((string) $row['title']);
			if ($title === '') {
				$title = 'Ticket #' . $tid;
			}
			self::push($stats, array(
				'ownerid' => $ownerId,
				'type' => 'b3_sla_qua_han',
				'severity' => Vtiger_NoticeCenterService::SEV_KHANH_CAP,
				'source_module' => 'HelpDesk',
				'source_id' => $tid,
				'title' => 'SLA quá hạn: ' . $title,
				'body' => 'Deadline: ' . date('d/m/Y H:i', strtotime($due)),
				'url' => Vtiger_NoticeCenterService::recordListUrl('HelpDesk', $tid, 'SUPPORT'),
				'due_at' => $due,
				'source_key' => 'sla:' . (int) $row['id'] . ':' . substr($due, 0, 10),
			));
		}
		return $stats;
	}

	/**
	 * A1 — Lịch gọi lại R1 (offline_hen_goi_lai).
	 */
	protected static function scanOfflineR1(array $opts) {
		$stats = array();
		$db = self::db();
		try {
			$res = $db->pquery(
				"SELECT p.leadid, p.offline_status, p.offline_class_date, p.offline_class_time,
				        ce.smownerid, ld.firstname, ld.lastname
				 FROM bace_lead_profile p
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.leadid AND ce.deleted = 0
				 LEFT JOIN vtiger_leaddetails ld ON ld.leadid = p.leadid
				 WHERE p.offline_status = 'offline_hen_goi_lai'
				 LIMIT 200",
				array()
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$lid = (int) $row['leadid'];
			$name = trim($row['firstname'] . ' ' . $row['lastname']);
			if ($name === '') {
				$name = 'Lead #' . $lid;
			}
			$due = date('Y-m-d H:i:s');
			self::push($stats, array(
				'ownerid' => $ownerId,
				'type' => 'a1_goi_lai_r1',
				'severity' => Vtiger_NoticeCenterService::SEV_CANH_BAO,
				'source_module' => 'Leads',
				'source_id' => $lid,
				'title' => 'Hẹn gọi lại R1: ' . $name,
				'body' => 'Trạng thái: Chờ gọi lại (offline_hen_goi_lai)',
				'url' => Vtiger_NoticeCenterService::recordListUrl('Leads', $lid, 'SALES'),
				'due_at' => $due,
				'source_key' => 'r1_lead_' . $lid,
			));
		}
		return $stats;
	}

	/**
	 * A2 — Lớp offline / lịch học sắp tới.
	 */
	protected static function scanOfflineClass(array $opts) {
		$stats = array();
		$db = self::db();
		$warnDays = (int) Vtiger_NoticeCenterService::numSetting('th_lich_lop_truoc_ngay', 1);
		$from = date('Y-m-d');
		$to = date('Y-m-d', strtotime('+' . max(0, $warnDays) . ' days'));
		try {
			$res = $db->pquery(
				"SELECT p.leadid, p.offline_class_date, p.offline_class_time, p.offline_class_place, p.offline_class_code,
				        ce.smownerid, ld.firstname, ld.lastname
				 FROM bace_lead_profile p
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.leadid AND ce.deleted = 0
				 LEFT JOIN vtiger_leaddetails ld ON ld.leadid = p.leadid
				 WHERE p.offline_class_date IS NOT NULL
				   AND p.offline_class_date BETWEEN ? AND ?
				 LIMIT 300",
				array($from, $to)
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$lid = (int) $row['leadid'];
			$name = trim($row['firstname'] . ' ' . $row['lastname']);
			$date = substr((string) $row['offline_class_date'], 0, 10);
			$time = trim((string) $row['offline_class_time']);
			if ($time === '') {
				$time = '09:00';
			}
			$due = $date . ' ' . (strlen($time) === 5 ? $time . ':00' : $time);
			$code = trim((string) $row['offline_class_code']);
			$title = 'Lớp offline' . ($code !== '' ? ' ' . $code : '') . ': ' . ($name !== '' ? $name : ('#' . $lid));
			$body = 'Ngày: ' . date('d/m/Y', strtotime($date)) . ' ' . $time;
			if (!empty($row['offline_class_place'])) {
				$body .= ' · ' . $row['offline_class_place'];
			}
			self::push($stats, array(
				'ownerid' => $ownerId,
				'type' => 'a2_lop_offline',
				'severity' => Vtiger_NoticeCenterService::severityByDays($date, $warnDays, 0),
				'source_module' => 'Leads',
				'source_id' => $lid,
				'title' => $title,
				'body' => $body,
				'url' => Vtiger_NoticeCenterService::recordListUrl('Leads', $lid, 'SALES'),
				'due_at' => $due,
				'source_key' => 'offline_class:' . $lid . ':' . $date,
			));
		}
		return $stats;
	}

	/**
	 * F1 + A3 — CSKH rule alerts (R01–R28) và lịch hẹn tag.
	 * Dùng admin (sees all) rồi gán owner theo lead smownerid.
	 */
	protected static function scanCskhAlerts(array $opts) {
		$stats = array();
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			if (!class_exists('HelpDesk_TagRuleEngineService')) {
				return $stats;
			}
			$svc = HelpDesk_TagRuleEngineService::getInstance();
			$adminId = self::warehouseOwnerId();
			if ($adminId <= 0) {
				$adminId = 1;
			}
			$alerts = $svc->getAlerts($adminId, 200);
			if (!is_array($alerts) || empty($alerts)) {
				return $stats;
			}
			$db = self::db();
			$leadIds = array();
			foreach ($alerts as $a) {
				$lid = (int) (isset($a['lead_id']) ? $a['lead_id'] : 0);
				if ($lid > 0) {
					$leadIds[$lid] = true;
				}
			}
			$owners = array();
			if (!empty($leadIds)) {
				$ids = array_keys($leadIds);
				$ph = implode(',', array_fill(0, count($ids), '?'));
				$ores = $db->pquery(
					"SELECT crmid, smownerid FROM vtiger_crmentity WHERE deleted = 0 AND crmid IN ($ph)",
					$ids
				);
				if ($ores) {
					while ($or = $db->fetchByAssoc($ores)) {
						$owners[(int) $or['crmid']] = (int) $or['smownerid'];
					}
				}
			}
			$idleThresh = (int) Vtiger_NoticeCenterService::numSetting('th_cskh_idle_ngay', 7);
			foreach ($alerts as $a) {
				$lid = (int) (isset($a['lead_id']) ? $a['lead_id'] : 0);
				if ($lid <= 0) {
					continue;
				}
				$ownerId = isset($owners[$lid]) ? (int) $owners[$lid] : 0;
				if ($ownerId <= 0) {
					continue;
				}
				if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
					continue;
				}
				$rule = isset($a['rule']) && is_array($a['rule']) ? $a['rule'] : array();
				$folder = isset($rule['folder_id']) ? (string) $rule['folder_id'] : '';
				$ruleId = isset($rule['id']) ? (string) $rule['id'] : 'cskh';
				$ruleName = isset($rule['name']) ? (string) $rule['name'] : 'CSKH';
				$name = isset($a['name']) ? (string) $a['name'] : ('Lead #' . $lid);
				$days = isset($a['days_idle']) ? (int) $a['days_idle'] : 0;
				$alertAt = isset($a['alert_at']) ? trim((string) $a['alert_at']) : '';
				$next = isset($a['next_action']) ? trim((string) $a['next_action']) : '';
				$isSchedule = ($folder === 'rf_lead_schedule');
				$type = $isSchedule ? 'a3_lich_hen_tag' : 'f1_r01_r28';
				if (!$isSchedule && $idleThresh > 0 && $days < $idleThresh && $alertAt === '') {
					continue;
				}
				$due = $alertAt !== '' ? $alertAt : date('Y-m-d H:i:s', time() - max(0, $days) * 86400);
				$sev = $isSchedule
					? Vtiger_NoticeCenterService::severityByDays($due, 1, 0)
					: (($days >= max(14, $idleThresh * 2))
						? Vtiger_NoticeCenterService::SEV_KHANH_CAP
						: Vtiger_NoticeCenterService::SEV_CANH_BAO);
				$body = $isSchedule
					? ($next !== '' ? $next : 'Có lịch hẹn CSKH')
					: ('Không tương tác ~' . $days . ' ngày' . ($next !== '' ? ' · ' . $next : ''));
				// Luôn Lead list + mk_focus — bỏ detail_url lạ (tránh nhảy Quotes)
				$url = Vtiger_NoticeCenterService::recordListUrl('Leads', $lid, 'SALES');
				self::push($stats, array(
					'ownerid' => $ownerId,
					'type' => $type,
					'severity' => $sev,
					'source_module' => 'Leads',
					'source_id' => $lid,
					'title' => $ruleName . ' · ' . $name,
					'body' => $body,
					'url' => $url,
					'due_at' => $due,
					'source_key' => ($isSchedule ? 'sched:' : 'cskh:') . $lid . ':' . $ruleId,
				));
			}
		} catch (Exception $e) {
			return $stats;
		} catch (Error $e) {
			return $stats;
		}
		return $stats;
	}

	/**
	 * F3 — Cảnh báo vòng đời khách.
	 *
	 * Khách ở giai đoạn vòng đời mà lâu không mua nguyên liệu vượt ngưỡng
	 * (ngưỡng chỉnh được trong Quản lý vòng đời khách) → nhắc sale CSKH.
	 */
	protected static function scanLifecycleAlerts(array $opts) {
		$stats = array();
		try {
			require_once 'modules/Vtiger/models/LifecycleStageService.php';
			require_once 'modules/Vtiger/models/LifecycleCustomerService.php';
			if (!class_exists('Vtiger_LifecycleStageService')) {
				return $stats;
			}
			Vtiger_LifecycleStageService::ensureSchema();
			$db = self::db();
			$scanLimit = isset($opts['limit']) ? (int) $opts['limit'] : 2000;
			if ($scanLimit <= 0 || $scanLimit > 20000) {
				$scanLimit = 2000;
			}
			$res = $db->pquery(
				"SELECT cd.contactid, cd.contact_no, cd.firstname, cd.lastname, ce.smownerid, ce.createdtime,
				        COALESCE(cp.business_model, '') AS business_model,
				        COALESCE(cp.lifecycle_stage, '') AS stage_current,
				        COALESCE(cp.lifecycle_stage_manual, '') AS stage_manual
				 FROM vtiger_contactdetails cd
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0
				 LEFT JOIN bace_contact_profile cp ON cp.contactid = cd.contactid
				 ORDER BY cd.contactid DESC
				 LIMIT " . (int) $scanLimit
			);
			if (!$res) {
				return $stats;
			}
			$rows = array();
			$ids = array();
			while ($row = $db->fetchByAssoc($res)) {
				$rows[] = $row;
				$ids[] = (int) $row['contactid'];
			}
			if (empty($ids)) {
				return $stats;
			}
			$purchases = Vtiger_LifecycleCustomerService::purchaseStats($ids);
			$tags = Vtiger_LifecycleCustomerService::tagsForContacts($ids);
			foreach ($rows as $row) {
				$cid = (int) $row['contactid'];
				$ownerId = (int) $row['smownerid'];
				if ($ownerId <= 0) {
					continue;
				}
				if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
					continue;
				}
				$pur = isset($purchases[$cid])
					? $purchases[$cid]
					: array('orders' => 0, 'days_since' => null, 'last_day' => '');
				$model = (string) $row['business_model'];
				/* Cờ: chỉ cảnh báo "chưa mua" cho khách đã có mô hình kinh doanh. */
				$onlyModel = ((int) Vtiger_NoticeCenterService::numSetting('th_lc_lead_chi_mo_hinh', 1) === 1);
				if ($onlyModel && $model === '' && (int) $pur['orders'] <= 0) {
					continue;
				}
				$stage = Vtiger_LifecycleStageService::resolveStage(array(
					'orders' => $pur['orders'],
					'days_since' => $pur['days_since'],
					'tags' => isset($tags[$cid]) ? $tags[$cid] : array(),
					'business_model' => $model,
					'stage_manual' => (string) $row['stage_manual'],
					'stage_current' => (string) $row['stage_current'],
				));
				$threshold = Vtiger_LifecycleStageService::thresholdDays($stage['code'], $model);
				if ($threshold <= 0) {
					continue;
				}
				/* Khách chưa từng mua (lead) → đo từ ngày tạo khách.
				   Khách đã mua → đo từ lần mua gần nhất. */
				$days = Vtiger_LifecycleStageService::idleDays(
					$pur['orders'],
					$pur['days_since'],
					isset($row['createdtime']) ? (string) $row['createdtime'] : ''
				);
				if ((int) $days < $threshold) {
					continue;
				}
				$first = decode_html((string) $row['firstname']);
				$last = decode_html((string) $row['lastname']);
				$name = trim($last . ' ' . $first);
				if ($name === '' || $name === '.') {
					$name = (string) $row['contact_no'];
				}
				$stageLabel = $stage['label'] !== '' ? $stage['label'] : $stage['code'];
				$due = date('Y-m-d H:i:s', strtotime('-' . (int) $threshold . ' days'));
				$body = 'Giai đoạn: ' . $stageLabel;
				if ($model !== '') {
					$body .= ' · Mô hình: ' . $model;
				}
				if ((int) $pur['orders'] <= 0) {
					$body .= ' · Chưa mua nguyên liệu nào (' . (int) $days . ' ngày từ khi tạo khách, ngưỡng ' . (int) $threshold . ' ngày)';
				} else {
					$body .= ' · Không mua nguyên liệu ' . (int) $days . ' ngày (ngưỡng ' . (int) $threshold . ' ngày)';
				}
				$isLead = ((int) $pur['orders'] <= 0);
				self::push($stats, array(
					'ownerid' => $ownerId,
					'type' => 'f3_vong_doi_khach',
					/* Khách chưa từng mua → mức Cảnh báo (không phải Khẩn cấp),
					   tránh bão cảnh báo. Khách đã mua rồi ngưng → khẩn cấp khi gấp đôi ngưỡng. */
					'severity' => (!$isLead && (int) $days >= $threshold * 2)
						? Vtiger_NoticeCenterService::SEV_KHANH_CAP
						: Vtiger_NoticeCenterService::SEV_CANH_BAO,
					'source_module' => 'Contacts',
					'source_id' => $cid,
					'title' => 'Vòng đời khách: ' . $name,
					'body' => $body,
					'url' => 'index.php?module=Contacts&view=Lifecycle&app=SALES',
					'due_at' => $due,
					'source_key' => 'lc:' . $cid . ':' . $stage['code'],
				));
			}
		} catch (Exception $e) {
			return $stats;
		} catch (Error $e) {
			return $stats;
		}
		return $stats;
	}

	/**
	 * F2 — Cảnh báo nguyên liệu (NL).
	 */
	protected static function scanNlAlerts(array $opts) {
		$stats = array();
		$db = self::db();
		try {
			$res = $db->pquery(
				"SELECT a.id, a.code, a.contact_id, a.title, a.detail, a.next_due, a.status, ce.smownerid,
				        cd.firstname, cd.lastname
				 FROM mk_nl_alerts a
				 INNER JOIN vtiger_contactdetails cd ON cd.contactid = a.contact_id
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = a.contact_id AND ce.deleted = 0
				 WHERE a.status NOT IN ('done','na')
				 LIMIT 200",
				array()
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$cid = (int) $row['contact_id'];
			$name = trim($row['firstname'] . ' ' . $row['lastname']);
			$due = !empty($row['next_due']) ? (string) $row['next_due'] : null;
			$code = (string) $row['code'];
			$title = trim((string) $row['title']);
			if ($title === '') {
				$title = $code . ' · ' . ($name !== '' ? $name : ('KH #' . $cid));
			}
			$sev = Vtiger_NoticeCenterService::SEV_CANH_BAO;
			if ($due) {
				$sev = Vtiger_NoticeCenterService::severityByDays($due, 3, 0);
			}
			self::push($stats, array(
				'ownerid' => $ownerId,
				'type' => 'f2_nl_alert',
				'severity' => $sev,
				'source_module' => 'Contacts',
				'source_id' => $cid,
				'title' => $title,
				'body' => trim((string) $row['detail']),
				'url' => 'index.php?module=HelpDesk&view=MaterialAlerts&app=SUPPORT',
				'due_at' => $due,
				'source_key' => 'nl:' . (int) $row['id'],
			));
		}
		return $stats;
	}

	/**
	 * A6 — Next action hợp đồng dịch vụ.
	 */
	protected static function scanServiceContractNextAction(array $opts) {
		$stats = array();
		$db = self::db();
		try {
			$res = $db->pquery(
				"SELECT sc.servicecontractsid, sc.subject, p.next_action, p.nq_callback_at, p.last_touch, ce.smownerid
				 FROM bace_sc_profile p
				 INNER JOIN vtiger_servicecontracts sc ON sc.servicecontractsid = p.servicecontractsid
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.servicecontractsid AND ce.deleted = 0
				 WHERE (p.next_action IS NOT NULL AND p.next_action <> '')
				    OR p.nq_callback_at IS NOT NULL
				 LIMIT 200",
				array()
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$sid = (int) $row['servicecontractsid'];
			$next = trim((string) $row['next_action']);
			$due = !empty($row['nq_callback_at']) ? (string) $row['nq_callback_at'] : null;
			if ($due === null && preg_match('/(\d{4}-\d{2}-\d{2})/', $next, $m)) {
				$due = $m[1];
			}
			if ($due === null) {
				$due = date('Y-m-d');
			}
			$subject = trim((string) $row['subject']);
			$title = 'Next action HĐ' . ($subject !== '' ? ': ' . $subject : ' #' . $sid);
			self::push($stats, array(
				'ownerid' => $ownerId,
				'type' => 'a6_next_action_hd',
				'severity' => Vtiger_NoticeCenterService::severityByDays($due, 3, 0),
				'source_module' => 'ServiceContracts',
				'source_id' => $sid,
				'title' => $title,
				'body' => $next !== '' ? $next : 'Có hành động tiếp theo',
				'url' => Vtiger_NoticeCenterService::recordListUrl('ServiceContracts', $sid, 'SALES'),
				'due_at' => $due,
				'source_key' => 'sc_na:' . $sid . ':' . substr($due, 0, 10),
			));
		}
		return $stats;
	}

	/**
	 * A7 — Thông báo hẹn giờ (bace_notification_schedule, trừ R1).
	 */
	protected static function scanScheduledNotifications(array $opts) {
		$stats = array();
		$db = self::db();
		try {
			$res = $db->pquery(
				"SELECT id, userid, module, recordid, message, deliver_at, source_key
				 FROM bace_notification_schedule
				 WHERE delivered_at IS NULL
				   AND deliver_at <= DATE_ADD(NOW(), INTERVAL 2 DAY)
				   AND (source_key IS NULL OR source_key NOT LIKE 'r1_%')
				 LIMIT 200",
				array()
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['userid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$due = (string) $row['deliver_at'];
			$msg = trim((string) $row['message']);
			$mod = trim((string) $row['module']);
			$rid = (int) $row['recordid'];
			$sk = trim((string) $row['source_key']);
			if ($sk === '') {
				$sk = 'schednotif:' . (int) $row['id'];
			}
			$url = ($mod !== '' && $rid > 0)
				? Vtiger_NoticeCenterService::recordListUrl($mod, $rid)
				: 'index.php?module=Home&view=NoticeCenter&app=MANAGEMENT';
			self::push($stats, array(
				'ownerid' => $ownerId,
				'type' => 'a7_hen_gio',
				'severity' => Vtiger_NoticeCenterService::severityByDays($due, 1, 0),
				'source_module' => $mod !== '' ? $mod : 'Vtiger',
				'source_id' => $rid,
				'title' => mb_substr($msg !== '' ? $msg : 'Thông báo hẹn giờ', 0, 120),
				'body' => 'Giao lúc: ' . date('d/m/Y H:i', strtotime($due)),
				'url' => $url,
				'due_at' => $due,
				'source_key' => 'a7:' . $sk,
			));
		}
		return $stats;
	}

	/**
	 * G1/G2/G3 — Đồng bộ thông báo chuông chưa đọc vào trung tâm.
	 */
	protected static function scanBellNotifications(array $opts) {
		$stats = array();
		$db = self::db();
		try {
			$params = array();
			$sql = "SELECT id, userid, module, recordid, message, created_at
					FROM vtiger_notifications
					WHERE is_read = 0
					  AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
			if (!empty($opts['ownerid'])) {
				$sql .= ' AND userid = ?';
				$params[] = (int) $opts['ownerid'];
			}
			$sql .= ' ORDER BY created_at DESC LIMIT 300';
			$res = $db->pquery($sql, $params);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['userid'];
			if ($ownerId <= 0) {
				continue;
			}
			$msg = (string) $row['message'];
			$typeCode = 'other';
			if (preg_match('/^\[t:([a-z_]+)\]/i', $msg, $m)) {
				$typeCode = strtolower($m[1]);
				$msg = trim(preg_replace('/^\[t:[a-z_]+\]/i', '', $msg));
			} elseif (stripos($msg, 'đã nhắc đến bạn') !== false || stripos($msg, 'mention') !== false) {
				$typeCode = 'mention';
			} elseif (stripos($msg, 'giao') !== false || stripos($msg, 'assign') !== false) {
				$typeCode = 'assign';
			}
			if ($typeCode === 'mention') {
				$nType = 'g1_mention';
			} elseif ($typeCode === 'assign') {
				$nType = 'g2_assign';
			} elseif (in_array($typeCode, array('cskh', 'payment'), true)) {
				// CSKH/payment đã có nguồn riêng — bỏ qua để tránh trùng
				continue;
			} else {
				$nType = 'g3_he_thong';
			}
			$mod = trim((string) $row['module']);
			$rid = (int) $row['recordid'];
			$url = ($mod !== '' && $rid > 0)
				? Vtiger_NoticeCenterService::recordListUrl($mod, $rid)
				: 'index.php?module=Home&view=NoticeCenter&app=MANAGEMENT';
			$title = mb_substr($msg !== '' ? $msg : 'Thông báo', 0, 120);
			$nid = (int) $row['id'];
			self::push($stats, array(
				'ownerid' => $ownerId,
				'type' => $nType,
				'severity' => Vtiger_NoticeCenterService::SEV_NHAC_NHO,
				'source_module' => $mod !== '' ? $mod : 'Vtiger',
				'source_id' => $rid,
				'title' => $title,
				'body' => '',
				'url' => $url,
				'due_at' => (string) $row['created_at'],
				'source_key' => 'bell:' . $nid,
			));
			/* B4 — Việc được giao (cùng nguồn assign, tab Việc cần xử lý) */
			if ($typeCode === 'assign') {
				self::push($stats, array(
					'ownerid' => $ownerId,
					'type' => 'b4_viec_duoc_giao',
					'severity' => Vtiger_NoticeCenterService::SEV_NHAC_NHO,
					'source_module' => $mod !== '' ? $mod : 'Vtiger',
					'source_id' => $rid,
					'title' => $title,
					'body' => 'Việc mới được giao — cần xử lý',
					'url' => $url,
					'due_at' => (string) $row['created_at'],
					'source_key' => 'bell:b4:' . $nid,
				));
			}
		}
		return $stats;
	}

	/**
	 * B5 — Việc chưa xử lý (Calendar Task còn mở).
	 */
	protected static function scanOpenTodos(array $opts) {
		$stats = array();
		$db = self::db();
		try {
			$res = $db->pquery(
				"SELECT a.activityid, a.subject, a.status, a.due_date, a.date_start, ce.smownerid
				 FROM vtiger_activity a
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = a.activityid AND ce.deleted = 0
				 WHERE a.activitytype = 'Task'
				   AND (a.status IS NULL OR a.status NOT IN ('Completed','Deferred','Cancelled'))
				 LIMIT 200",
				array()
			);
		} catch (Exception $e) {
			return $stats;
		}
		if (!$res) {
			return $stats;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$ownerId = (int) $row['smownerid'];
			if ($ownerId <= 0) {
				continue;
			}
			if (!empty($opts['ownerid']) && (int) $opts['ownerid'] !== $ownerId) {
				continue;
			}
			$aid = (int) $row['activityid'];
			$due = trim((string) $row['due_date']);
			if ($due === '') {
				$due = trim((string) $row['date_start']);
			}
			$title = trim((string) $row['subject']);
			if ($title === '') {
				$title = 'Task #' . $aid;
			}
			$sev = $due !== ''
				? Vtiger_NoticeCenterService::severityByDays($due, 1, 0)
				: Vtiger_NoticeCenterService::SEV_NHAC_NHO;
			self::push($stats, array(
				'ownerid' => $ownerId,
				'type' => 'b5_todo_chua_xu_ly',
				'severity' => $sev,
				'source_module' => 'Calendar',
				'source_id' => $aid,
				'title' => $title,
				'body' => 'Task chưa hoàn thành' . ($due !== '' ? ' · Hạn: ' . date('d/m/Y', strtotime($due)) : ''),
				'url' => Vtiger_NoticeCenterService::recordListUrl('Calendar', $aid, 'MANAGEMENT'),
				'due_at' => $due !== '' ? $due : null,
				'source_key' => 'todo:' . $aid,
			));
		}
		return $stats;
	}

	/**
	 * Người chịu trách nhiệm cho cảnh báo kho (admin hoặc user đầu tiên).
	 *
	 * @return int
	 */
	protected static function warehouseOwnerId() {
		try {
			$db = self::db();
			$res = $db->pquery(
				"SELECT id FROM vtiger_users WHERE status = 'Active' AND deleted = 0 AND is_admin = 'on' ORDER BY id ASC LIMIT 1",
				array()
			);
			if ($res && $db->num_rows($res) > 0) {
				return (int) $db->query_result($res, 0, 'id');
			}
		} catch (Exception $e) {
			// ignore
		}
		return 0;
	}
}
