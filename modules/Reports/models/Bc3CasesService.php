<?php
/*+***********************************************************************************
 * BC3 — Cảnh báo / việc chưa xử lý theo bảng điều khiển bộ phận.
 *
 * Nguồn: vtiger_mk_notice (Trung tâm Cảnh báo) — KHÔNG dùng ticket HelpDesk (TCK).
 * Case từ ticket / source_module = HelpDesk bị loại hoàn toàn.
 *
 * Chưa xử lý: status IN ('open','ack','snoozed')
 * Quá hạn: due_at < NOW()
 *
 * Bộ phận xác định từ owner (vtiger_users.department) + gợi ý từ sub_group/module.
 *
 * @date 2026-11-23
 *************************************************************************************/

require_once 'modules/Reports/models/CrmReportData.php';

class Reports_Bc3CasesService_Model {

	/** Bảng điều khiển theo vai trò. */
	public static function boards() {
		return array(
			'ceo' => 'CEO / BGD',
			'support' => 'CSKH / Hỗ trợ',
			'sale' => 'Sale',
			'warehouse' => 'Kho',
		);
	}

	/**
	 * Phân loại user theo bộ phận.
	 * @return array userid => board key
	 */
	public static function userBoardMap(PearDatabase $db) {
		$out = array();
		$rs = $db->pquery("SELECT id, department, user_name, first_name, last_name, title, is_admin FROM vtiger_users");
		while ($rs && $row = $db->fetchByAssoc($rs)) {
			$out[(int)$row['id']] = array(
				'board' => self::boardOf(
					$row['department'],
					$row['user_name'],
					$row['first_name'],
					$row['last_name'],
					$row['title'],
					$row['is_admin']
				),
				'name' => self::userName($row),
			);
		}
		return $out;
	}

	public static function userName(array $row) {
		$full = trim((string)$row['first_name'] . ' ' . (string)$row['last_name']);
		if ($full === '') {
			$full = (string)$row['user_name'];
		}
		return $full;
	}

	/**
	 * Xác định board theo department.
	 * Thứ tự ưu tiên: department → chức danh (title) → tên/username → admin.
	 */
	public static function boardOf($department, $userName = '', $firstName = '', $lastName = '', $title = '', $isAdmin = 0) {
		$dep = strtolower(trim((string)$department));
		if ($dep !== '') {
			$byDep = self::matchBoard($dep);
			if ($byDep !== '') {
				return $byDep;
			}
		}
		$job = strtolower(trim((string)$title));
		if ($job !== '') {
			$byJob = self::matchBoard($job);
			if ($byJob !== '') {
				return $byJob;
			}
		}
		$blob = strtolower($userName . ' ' . $firstName . ' ' . $lastName);
		$byName = self::matchBoard($blob);
		if ($byName !== '') {
			return $byName;
		}
		if ((int)$isAdmin === 1) {
			return 'ceo';
		}
		return 'sale';
	}

	/**
	 * Khớp blob text với bảng điều khiển.
	 * @return string '' nếu không khớp
	 */
	protected static function matchBoard($blob) {
		$blob = strtolower(trim((string)$blob));
		if ($blob === '') {
			return '';
		}
		if (preg_match('/ceo|bgd|giám đốc|giám doc|tổng giám|tgđ|director|admin|chủ tịch/', $blob)) {
			return 'ceo';
		}
		if (preg_match('/cskh|support|hỗ trợ|hotro|tư vấn|tu van|care|customer|khách hàng|hd|chăm sóc|cham soc/', $blob)) {
			return 'support';
		}
		if (preg_match('/kho|warehouse|vận chuyển|van chuyen|xuat kho|giao hàng|giao hang|logistic|ship/', $blob)) {
			return 'warehouse';
		}
		if (preg_match('/sale|bán hàng|ban hang|kinh doanh|account|trưởng phòng kinh/', $blob)) {
			return 'sale';
		}
		return '';
	}

	/**
	 * Build payload BC3 từ notices (không ticket).
	 *
	 * @param array $filters {board, status, priority/severity, owner_id, date_from, date_to, report_period}
	 */
	public static function build(array $filters = array()) {
		$db = PearDatabase::getInstance();
		$filters = Reports_CrmReportData_Model::applyPeriod($filters);

		$board = strtolower(trim((string)(isset($filters['board']) ? $filters['board'] : '')));
		$status = strtolower(trim((string)(isset($filters['status']) ? $filters['status'] : '')));
		$priority = trim((string)(isset($filters['priority']) ? $filters['priority'] : ''));
		$ownerId = isset($filters['owner_id']) ? (int)$filters['owner_id'] : 0;
		$from = Reports_CrmReportData_Model::normDate(isset($filters['date_from']) ? $filters['date_from'] : '');
		$to = Reports_CrmReportData_Model::normDate(isset($filters['date_to']) ? $filters['date_to'] : '');

		$users = self::userBoardMap($db);
		$rows = self::fetchOpenNotices($db, $status, $priority, $ownerId, $from, $to);

		$buckets = array('ceo' => array(), 'support' => array(), 'sale' => array(), 'warehouse' => array());
		foreach ($rows as $row) {
			$boardKey = self::resolveNoticeBoard($row, $users);
			if ($board !== '' && $board !== $boardKey) {
				continue;
			}
			$item = self::mapNoticeRow($row, $users);
			$buckets[$boardKey][] = $item;
		}

		$payload = array(
			'source' => 'notice',
			'date_from' => $from,
			'date_to' => $to,
			'report_period' => isset($filters['report_period']) ? $filters['report_period'] : '',
			'period_label' => isset($filters['period_label']) ? $filters['period_label'] : '',
			'boards' => array(),
			'filters' => array(
				'board' => $board,
				'status' => $status,
				'priority' => $priority,
				'owner_id' => $ownerId,
			),
			'statuses' => array('open', 'ack', 'snoozed'),
			'priorities' => array('1', '2', '3'),
		);

		foreach (self::boards() as $key => $title) {
			$list = $buckets[$key];
			$payload['boards'][$key] = array(
				'title' => $title,
				'cards' => self::summaryCards($list),
				'rows' => $list,
			);
		}
		return $payload;
	}

	/**
	 * @return array
	 */
	protected static function fetchOpenNotices(PearDatabase $db, $status, $priority, $ownerId, $from, $to) {
		$sql = "SELECT n.id, n.title, n.status, n.severity, n.notice_group, n.notice_type,
					n.sub_group, n.source_module, n.source_id, n.url,
					n.created_at, n.due_at, n.ack_at, n.ownerid
			 FROM vtiger_mk_notice n
			 WHERE n.status IN ('open','ack','snoozed')
			   AND LOWER(COALESCE(n.source_module,'')) <> 'helpdesk'
			   AND LOWER(COALESCE(n.notice_type,'')) NOT LIKE 'ticket%'
			   AND LOWER(COALESCE(n.source_key,'')) NOT LIKE 'tck-%'
			   AND LOWER(COALESCE(n.source_key,'')) NOT LIKE 'ticket%'";
		$params = array();
		if ($status !== '' && in_array($status, array('open', 'ack', 'snoozed'), true)) {
			$sql .= ' AND n.status = ?';
			$params[] = $status;
		}
		if ($priority !== '') {
			$sev = self::priorityToSeverity($priority);
			if ($sev > 0) {
				$sql .= ' AND n.severity = ?';
				$params[] = $sev;
			}
		}
		if ($ownerId > 0) {
			$sql .= ' AND n.ownerid = ?';
			$params[] = $ownerId;
		}
		if ($from !== '') {
			$sql .= ' AND n.created_at >= ?';
			$params[] = $from . ' 00:00:00';
		}
		if ($to !== '') {
			$sql .= ' AND n.created_at <= ?';
			$params[] = $to . ' 23:59:59';
		}
		$sql .= ' ORDER BY n.severity DESC, (n.due_at IS NULL), n.due_at ASC, n.id DESC LIMIT 2000';

		$rs = $db->pquery($sql, $params);
		$out = array();
		while ($rs && $row = $db->fetchByAssoc($rs)) {
			$out[] = $row;
		}
		return $out;
	}

	protected static function priorityToSeverity($priority) {
		$p = strtolower(trim((string)$priority));
		if ($p === '3' || $p === 'critical' || $p === 'high' || $p === 'khẩn cấp' || $p === 'khan cap') {
			return 3;
		}
		if ($p === '2' || $p === 'medium' || $p === 'cảnh báo' || $p === 'canh bao') {
			return 2;
		}
		if ($p === '1' || $p === 'low' || $p === 'nhắc nhở' || $p === 'nhac nho') {
			return 1;
		}
		if (ctype_digit($p)) {
			return (int)$p;
		}
		return 0;
	}

	/**
	 * Board ưu tiên theo ngữ cảnh notice, sau đó theo owner.
	 */
	protected static function resolveNoticeBoard(array $row, array $users) {
		$sub = strtolower(trim((string)$row['sub_group']));
		$mod = strtolower(trim((string)$row['source_module']));
		$group = strtolower(trim((string)$row['notice_group']));

		if ($sub === 'e_ton_kho' || $mod === 'warehouse') {
			return 'warehouse';
		}
		if ($sub === 'f_cskh' || $mod === 'helpdesk') {
			return 'support';
		}
		if ($sub === 'c_thu_tien' || in_array($mod, array('salesorder', 'invoice', 'quotes', 'potentials'), true)) {
			return 'sale';
		}
		if ($group === 'canh_bao' && in_array($mod, array('leads', 'contacts', 'accounts', 'calendar'), true)) {
			// cảnh báo sale/CS — ưu tiên owner
		}

		$ownerId = (int)$row['ownerid'];
		if ($ownerId > 0 && isset($users[$ownerId])) {
			return $users[$ownerId]['board'];
		}
		return 'ceo';
	}

	protected static function mapNoticeRow(array $row, array $users) {
		$ownerId = (int)$row['ownerid'];
		$dueAt = trim((string)$row['due_at']);
		$isOverdue = 0;
		$overdueMinutes = 0;
		if ($dueAt !== '') {
			$due = strtotime($dueAt);
			if ($due && $due < time()) {
				$isOverdue = 1;
				$overdueMinutes = (int)floor((time() - $due) / 60);
			}
		}
		$ownerName = '';
		if ($ownerId > 0 && isset($users[$ownerId])) {
			$ownerName = $users[$ownerId]['name'];
		}
		$status = (string)$row['status'];
		$statusLabels = array(
			'open' => 'Chưa xử lý',
			'ack' => 'Đã tiếp nhận',
			'snoozed' => 'Đã ẩn tạm',
			'done' => 'Đã xử lý',
		);
		$sev = (int)$row['severity'];
		$priorityLabel = $sev >= 3 ? 'Khẩn cấp' : ($sev === 2 ? 'Cảnh báo' : 'Nhắc nhở');

		return array(
			'id' => (int)$row['id'],
			'code' => 'NTC-' . (int)$row['id'],
			'subject' => (string)$row['title'],
			'status' => isset($statusLabels[$status]) ? $statusLabels[$status] : $status,
			'status_raw' => $status,
			'priority' => $priorityLabel,
			'severity' => $sev,
			'issue_type' => (string)$row['notice_type'],
			'notice_group' => (string)$row['notice_group'],
			'source_module' => (string)$row['source_module'],
			'url' => (string)$row['url'],
			'created_at' => (string)$row['created_at'],
			'sla_due_at' => $dueAt,
			'is_overdue' => $isOverdue,
			'overdue_minutes' => $overdueMinutes,
			'assignees' => $ownerName !== '' ? array($ownerName) : array(),
			'owner_name' => $ownerName,
			'board' => '',
		);
	}

	/**
	 * Card tổng quan cho 1 board.
	 */
	protected static function summaryCards(array $list) {
		$total = count($list);
		$overdue = 0;
		$critical = 0;
		$open = 0;
		$ack = 0;
		$noAssignee = 0;
		foreach ($list as $item) {
			if (!empty($item['is_overdue']) || (int)$item['overdue_minutes'] > 0) {
				$overdue++;
			}
			if ((int)$item['severity'] >= 3 || $item['priority'] === 'Khẩn cấp') {
				$critical++;
			}
			$statusRaw = isset($item['status_raw']) ? (string)$item['status_raw'] : '';
			if ($statusRaw === 'open' || $item['status'] === 'Chưa xử lý') {
				$open++;
			} elseif ($statusRaw === 'ack' || $item['status'] === 'Đã tiếp nhận') {
				$ack++;
			}
			if (empty($item['assignees']) && trim((string)$item['owner_name']) === '') {
				$noAssignee++;
			}
		}
		return array(
			array('label' => 'Cảnh báo chưa xử lý', 'value' => (string)$total, 'tone' => 'blue'),
			array('label' => 'Quá hạn', 'value' => (string)$overdue, 'tone' => 'rose'),
			array('label' => 'Khẩn cấp', 'value' => (string)$critical, 'tone' => 'amber'),
			array('label' => 'Chưa tiếp nhận', 'value' => (string)$open, 'tone' => 'cyan'),
			array('label' => 'Đã tiếp nhận', 'value' => (string)$ack, 'tone' => 'violet'),
			array('label' => 'Chưa gán người', 'value' => (string)$noAssignee, 'tone' => 'amber'),
		);
	}
}
