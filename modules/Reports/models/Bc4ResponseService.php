<?php
/*+***********************************************************************************
 * BC4 — Đo lường thời gian phản hồi theo Trung tâm Cảnh báo (vtiger_mk_notice).
 *
 * Thời điểm bắt đầu : notice.created_at (lúc cảnh báo / thông báo được tạo)
 * Thời điểm phản hồi: COALESCE(ack_at, done_at)
 *   - ack_at  = lần tiếp nhận đầu tiên
 *   - done_at = lần đánh dấu đã xử lý (dùng khi không có ack)
 * Notice chưa có ack_at và chưa có done_at → BỎ QUA (không hiện dòng thiếu dữ liệu).
 *
 * Đúng hạn / quá hạn:
 *   - ưu tiên punctuality (on_time|late)
 *   - nếu trống: so sánh thời điểm phản hồi với due_at (nếu có)
 *
 * @date 2026-11-23
 *************************************************************************************/

require_once 'modules/Reports/models/CrmReportData.php';

class Reports_Bc4ResponseService_Model {

	/**
	 * Build payload BC4.
	 *
	 * @param array $filters {date_from, date_to, report_period, owner_id, limit}
	 */
	public static function build(array $filters = array()) {
		$db = PearDatabase::getInstance();
		$filters = Reports_CrmReportData_Model::applyPeriod($filters);

		$from = Reports_CrmReportData_Model::normDate(isset($filters['date_from']) ? $filters['date_from'] : '');
		$to = Reports_CrmReportData_Model::normDate(isset($filters['date_to']) ? $filters['date_to'] : '');
		$ownerId = isset($filters['owner_id']) ? (int)$filters['owner_id'] : 0;
		$limit = isset($filters['limit']) ? (int)$filters['limit'] : 500;
		if ($limit <= 0) {
			$limit = 500;
		}

		$sql = "SELECT n.id, n.title, n.status, n.severity, n.notice_group, n.notice_type,
					n.sub_group, n.source_module, n.source_id, n.url,
					n.created_at, n.due_at, n.ack_at, n.done_at, n.punctuality, n.ownerid
			 FROM vtiger_mk_notice n
			 WHERE (n.ack_at IS NOT NULL OR n.done_at IS NOT NULL)
			   AND LOWER(COALESCE(n.source_module,'')) <> 'helpdesk'";
		$params = array();
		if ($from !== '') {
			$sql .= ' AND n.created_at >= ?';
			$params[] = $from . ' 00:00:00';
		}
		if ($to !== '') {
			$sql .= ' AND n.created_at <= ?';
			$params[] = $to . ' 23:59:59';
		}
		if ($ownerId > 0) {
			$sql .= ' AND n.ownerid = ?';
			$params[] = $ownerId;
		}
		$sql .= ' ORDER BY n.created_at DESC LIMIT ' . (int)$limit;

		$rs = $db->pquery($sql, $params);
		$rows = array();
		$totalMinutes = 0;
		$overdue = 0;
		$onTime = 0;
		$byStaff = array();
		$bucket = array(
			'0-30 phút' => 0,
			'30 phút-2 giờ' => 0,
			'2-8 giờ' => 0,
			'8-24 giờ' => 0,
			'Trên 24 giờ' => 0,
		);

		while ($rs && $row = $db->fetchByAssoc($rs)) {
			$created = strtotime((string)$row['created_at']);
			$ackAt = trim((string)$row['ack_at']);
			$doneAt = trim((string)$row['done_at']);
			$responseRaw = $ackAt !== '' ? $ackAt : $doneAt;
			$responded = strtotime($responseRaw);
			if (!$created || !$responded) {
				continue;
			}
			$minutes = max(0, (int)round(($responded - $created) / 60));
			$totalMinutes += $minutes;

			$isLate = self::isLate($row, $responded);
			if ($isLate) {
				$overdue++;
			} else {
				$onTime++;
			}

			if ($minutes <= 30) {
				$bucket['0-30 phút']++;
			} elseif ($minutes <= 120) {
				$bucket['30 phút-2 giờ']++;
			} elseif ($minutes <= 480) {
				$bucket['2-8 giờ']++;
			} elseif ($minutes <= 1440) {
				$bucket['8-24 giờ']++;
			} else {
				$bucket['Trên 24 giờ']++;
			}

			$uid = (int)$row['ownerid'];
			if (!isset($byStaff[$uid])) {
				$byStaff[$uid] = array('id' => $uid, 'name' => '', 'count' => 0, 'minutes' => 0, 'late' => 0);
			}
			$byStaff[$uid]['count']++;
			$byStaff[$uid]['minutes'] += $minutes;
			if ($isLate) {
				$byStaff[$uid]['late']++;
			}

			$rows[] = array(
				'id' => (int)$row['id'],
				'code' => 'NTC-' . (int)$row['id'],
				'subject' => (string)$row['title'],
				'status' => self::statusLabel((string)$row['status']),
				'priority' => self::severityLabel((int)$row['severity']),
				'notice_group' => (string)$row['notice_group'],
				'source_module' => (string)$row['source_module'],
				'url' => (string)$row['url'],
				'created_at' => (string)$row['created_at'],
				'first_response_at' => $responseRaw,
				'minutes' => $minutes,
				'is_late' => $isLate,
				'owner_id' => $uid,
			);
		}

		if ($byStaff) {
			$in = implode(',', array_map('intval', array_keys($byStaff)));
			$us = $db->pquery("SELECT id, first_name, last_name, user_name FROM vtiger_users WHERE id IN ($in)");
			while ($us && $urow = $db->fetchByAssoc($us)) {
				$full = trim((string)$urow['first_name'] . ' ' . (string)$urow['last_name']);
				if ($full === '') {
					$full = (string)$urow['user_name'];
				}
				$uid = (int)$urow['id'];
				if (isset($byStaff[$uid])) {
					$byStaff[$uid]['name'] = $full;
				}
			}
		}

		$staff = array_values($byStaff);
		foreach ($staff as &$item) {
			$item['avg_minutes'] = $item['count'] > 0 ? round($item['minutes'] / $item['count'], 1) : 0.0;
		}
		unset($item);
		usort($staff, function ($a, $b) {
			if ($a['avg_minutes'] == $b['avg_minutes']) {
				return $b['count'] - $a['count'];
			}
			return ($a['avg_minutes'] < $b['avg_minutes']) ? -1 : 1;
		});

		$count = count($rows);
		$buckets = array();
		foreach ($bucket as $label => $n) {
			$buckets[] = array(
				'label' => $label,
				'count' => $n,
				'percent' => $count > 0 ? round($n * 100 / $count, 1) : 0.0,
			);
		}

		return array(
			'date_from' => $from,
			'date_to' => $to,
			'report_period' => isset($filters['report_period']) ? $filters['report_period'] : '',
			'period_label' => isset($filters['period_label']) ? $filters['period_label'] : '',
			'source' => 'notice',
			'summary' => array(
				'responded' => $count,
				'avg_minutes' => $count > 0 ? round($totalMinutes / $count, 1) : 0.0,
				'avg_hours' => $count > 0 ? round($totalMinutes / $count / 60, 2) : 0.0,
				'on_time' => $onTime,
				'late' => $overdue,
				'on_time_rate' => $count > 0 ? round($onTime * 100 / $count, 1) : 0.0,
			),
			'buckets' => $buckets,
			'staff' => $staff,
			'rows' => $rows,
		);
	}

	/**
	 * @param array $row
	 * @param int $respondedTs
	 * @return int 1|0
	 */
	protected static function isLate(array $row, $respondedTs) {
		$p = strtolower(trim((string)$row['punctuality']));
		if ($p === 'late') {
			return 1;
		}
		if ($p === 'on_time') {
			return 0;
		}
		$dueRaw = trim((string)$row['due_at']);
		if ($dueRaw === '') {
			return 0;
		}
		$due = strtotime($dueRaw);
		if (!$due) {
			return 0;
		}
		return ($respondedTs > $due) ? 1 : 0;
	}

	protected static function statusLabel($status) {
		$map = array(
			'open' => 'Chưa xử lý',
			'ack' => 'Đã tiếp nhận',
			'done' => 'Đã xử lý',
			'ignored' => 'Bỏ qua',
			'snoozed' => 'Đã ẩn tạm',
		);
		$status = strtolower(trim((string)$status));
		return isset($map[$status]) ? $map[$status] : $status;
	}

	protected static function severityLabel($severity) {
		$severity = (int)$severity;
		if ($severity >= 3) {
			return 'Khẩn cấp';
		}
		if ($severity === 2) {
			return 'Cảnh báo';
		}
		return 'Nhắc nhở';
	}
}
