<?php
/*+**********************************************************************************
 * Báo cáo lớp Online giai đoạn 1.2 cho Sales và Quản lý.
 * Phễu chỉ tính hồ sơ vào Zalo OA. Hồ sơ chuyển từ Offline đếm riêng.
 * Chỉ dùng trường CRM đang lưu.
 ************************************************************************************/

class Reports_OnlineRoleReportService {

	public static function payload(PearDatabase $db, $from, $to, $ownerId, $role) {
		$role = $role === 'manager' ? 'manager' : 'sale';
		$ownerId = $role === 'sale' ? (int) $ownerId : 0;
		$leads = self::loadRows($db, $from, $to, $ownerId);
		return self::report($leads, $role, $db, $from, $to);
	}

	protected static function loadRows(PearDatabase $db, $from, $to, $ownerId) {
		$sql = "SELECT p.leadid, ce.createdtime, ld.leadsource, p.district, p.area,
				p.online_status, p.online_path, p.online_entered_at, p.online_q1, p.online_q2, p.online_q3, p.online_q4,
				p.eligibility_result, p.potential_level,
				p.edubit_activated_at, p.edubit_expires_at, p.edubit_renew_count, p.edubit_expiry_reason, p.edubit_progress_pct,
				u.first_name, u.last_name
			FROM bace_lead_profile p
			INNER JOIN vtiger_leaddetails ld ON ld.leadid = p.leadid
			INNER JOIN vtiger_crmentity ce ON ce.crmid = p.leadid AND ce.deleted = 0
			LEFT JOIN vtiger_users u ON u.id = ce.smownerid
			WHERE (p.online_status IS NOT NULL AND p.online_status <> '')
			  AND (
				(p.online_entered_at IS NOT NULL AND p.online_entered_at <> '0000-00-00 00:00:00'
					AND p.online_entered_at >= ? AND p.online_entered_at <= ?)
				OR ((p.online_entered_at IS NULL OR p.online_entered_at = '' OR p.online_entered_at = '0000-00-00 00:00:00')
					AND ce.createdtime >= ? AND ce.createdtime <= ?)
			  )";
		$params = array($from, $to, $from, $to);
		if ($ownerId > 0) {
			$sql .= ' AND ce.smownerid = ?';
			$params[] = $ownerId;
		}
		$rs = $db->pquery($sql, $params);
		$rows = array();
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$id = (int) $row['leadid'];
			if ($id <= 0) {
				continue;
			}
			$entered = self::cleanDateTime($row['online_entered_at']);
			if ($entered === '') {
				$entered = (string) $row['createdtime'];
			}
			$progress = $row['edubit_progress_pct'];
			$progress = ($progress === null || $progress === '') ? null : (int) $progress;
			$rows[] = array(
				'id' => $id,
				'entered' => $entered,
				'path' => strtolower(trim((string) $row['online_path'])),
				'status' => strtolower(trim((string) $row['online_status'])),
				'source' => trim(decode_html((string) $row['leadsource'])),
				'region' => trim(decode_html((string) (($row['district'] !== '' && $row['district'] !== null) ? $row['district'] : $row['area']))),
				'owner' => trim(decode_html(trim((string) $row['first_name'] . ' ' . (string) $row['last_name']))),
				'filled' => self::filled($row),
				'eligibility' => strtolower(trim((string) $row['eligibility_result'])),
				'level' => strtolower(trim((string) $row['potential_level'])),
				'activated' => self::cleanDateTime($row['edubit_activated_at']),
				'expires' => self::cleanDateTime($row['edubit_expires_at']),
				'renew' => (int) $row['edubit_renew_count'],
				'reason' => trim(decode_html((string) $row['edubit_expiry_reason'])),
				'progress' => $progress,
			);
		}
		return $rows;
	}

	protected static function report(array $leads, $role, PearDatabase $db, $from, $to) {
		$oa = array();
		$transferred = 0;
		foreach ($leads as $lead) {
			if ($lead['path'] === 'gd11') {
				$transferred++;
				continue;
			}
			$oa[] = $lead;
		}
		$received = count($oa);
		$filled = 0;
		$eligible = 0;
		$activated = 0;
		$reached = 0;
		$finished = 0;
		$closed = 0;
		$expiredOpen = 0;
		$renewed = 0;
		$renewSaved = array(1 => array('n' => 0, 'saved' => 0), 2 => array('n' => 0, 'saved' => 0), 3 => array('n' => 0, 'saved' => 0));
		$reasons = array();
		$drops = array('D0' => 0, 'D1' => 0, 'D2' => 0, 'D3' => 0);
		$levels = array(
			'sieu_tiem_nang' => array('label' => 'Siêu tiềm năng', 'eligible' => 0, 'activated' => 0, 'reached' => 0),
			'tiem_nang' => array('label' => 'Tiềm năng', 'eligible' => 0, 'activated' => 0, 'reached' => 0),
			'binh_thuong' => array('label' => 'Bình thường', 'eligible' => 0, 'activated' => 0, 'reached' => 0),
		);
		$regions = array();
		$now = time();
		$cohortOpen = false;
		foreach ($oa as $lead) {
			$isFilled = $lead['filled'];
			$isEligible = $lead['eligibility'] === 'du_dk';
			$isActivated = $lead['activated'] !== '' || self::isLearningStatus($lead['status']);
			$isReached = ($lead['progress'] !== null && $lead['progress'] >= 80)
				|| $lead['status'] === 'online_dat_80' || $lead['status'] === 'online_hoan_thanh';
			$isFinished = ($lead['progress'] !== null && $lead['progress'] >= 100) || $lead['status'] === 'online_hoan_thanh';
			$isClosed = $isReached || $lead['status'] === 'online_ngung_cskh';
			$isExpired = self::isExpiredOpen($lead, $now);
			if ($isFilled) {
				$filled++;
			}
			if ($isEligible) {
				$eligible++;
			}
			if ($isActivated) {
				$activated++;
			}
			if ($isReached) {
				$reached++;
			}
			if ($isFinished) {
				$finished++;
			}
			if ($isClosed) {
				$closed++;
			} else {
				$cohortOpen = true;
			}
			if ($isExpired || $lead['renew'] > 0) {
				$expiredOpen++;
			}
			if ($lead['renew'] > 0) {
				$renewed++;
				if (isset($renewSaved[$lead['renew']])) {
					$renewSaved[$lead['renew']]['n']++;
					if ($isReached) {
						$renewSaved[$lead['renew']]['saved']++;
					}
				}
			}
			if ($lead['reason'] !== '') {
				if (!isset($reasons[$lead['reason']])) {
					$reasons[$lead['reason']] = 0;
				}
				$reasons[$lead['reason']]++;
			}
			if ($lead['status'] === 'online_ngung_cskh') {
				$drop = self::dropPoint($lead, $isActivated, $isReached);
				if ($drop !== '') {
					$drops[$drop]++;
				}
			}
			if (isset($levels[$lead['level']]) && $isEligible) {
				$levels[$lead['level']]['eligible']++;
				if ($isActivated) {
					$levels[$lead['level']]['activated']++;
				}
				if ($isReached) {
					$levels[$lead['level']]['reached']++;
				}
			}
			$region = $lead['region'] !== '' ? $lead['region'] : 'Chưa xác định';
			if (!isset($regions[$region])) {
				$regions[$region] = array($region, 0, 0, 0, 0);
			}
			$regions[$region][1]++;
			if ($isFilled) {
				$regions[$region][2]++;
			}
			if ($isActivated) {
				$regions[$region][3]++;
			}
			if ($isReached) {
				$regions[$region][4]++;
			}
		}
		$rates = array(
			self::rate('Tỷ lệ điền form', $filled, $received, 'Đã rời trạng thái Chưa điền form, chia cho hồ sơ vào Zalo OA'),
			self::rate('Tỷ lệ kích hoạt tài khoản', $activated, $eligible, 'Đã có ngày kích hoạt, chia cho hồ sơ Đủ điều kiện'),
			self::rate('Tỷ lệ đạt ngưỡng bàn giao', $reached, $activated, 'Tiến độ từ 80% trở lên, chia cho hồ sơ đã kích hoạt'),
			self::rate('Tỷ lệ hoàn thành trọn khoá', $finished, $activated, 'Tiến độ 100%, chia cho hồ sơ đã kích hoạt'),
			self::rate('Hồ sơ đã đóng', $closed, $received, 'Đạt 80%, hoàn thành hoặc ngưng chăm sóc, chia cho hồ sơ vào Zalo OA'),
			self::rate('Xin gia hạn', $renewed, $expiredOpen, 'Có ít nhất một lần gia hạn, chia cho hồ sơ hết hạn chưa đạt 80% hoặc đã gia hạn'),
		);
		foreach (array(1, 2, 3) as $n) {
			$rates[] = self::rate(
				'Cứu được sau gia hạn lần ' . $n,
				$renewSaved[$n]['saved'],
				$renewSaved[$n]['n'],
				'Đạt 80% sau đúng ' . $n . ' lần gia hạn'
			);
		}
		$report = array(
			'title' => $role === 'manager' ? 'Lớp Online — Quản lý' : 'Lớp Online của tôi',
			'intro' => 'Hồ sơ vào Zalo OA trong kỳ: ' . $received . '. Hồ sơ chuyển từ Offline: ' . $transferred . '.',
			'received' => $received,
			'rates' => $rates,
			'counts' => array(
				array('label' => 'Hồ sơ vào Zalo OA', 'value' => (string) $received),
				array('label' => 'Đã điền form', 'value' => (string) $filled),
				array('label' => 'Đã kích hoạt', 'value' => (string) $activated),
				array('label' => 'Đạt 80%', 'value' => (string) $reached),
				array('label' => 'Chuyển từ Offline', 'value' => (string) $transferred, 'hint' => 'Không tính vào phễu Zalo OA'),
			),
			'dropoffs' => array(
				array('label' => 'D0', 'value' => (string) $drops['D0'], 'hint' => 'Ngưng khi chưa điền form'),
				array('label' => 'D1', 'value' => (string) $drops['D1'], 'hint' => 'Ngưng khi đủ điều kiện nhưng chưa kích hoạt'),
				array('label' => 'D2', 'value' => (string) $drops['D2'], 'hint' => 'Ngưng khi đã học nhưng dưới 80%'),
				array('label' => 'D3', 'value' => (string) $drops['D3'], 'hint' => 'Ngưng khi không đủ điều kiện'),
			),
			'skip_daily' => true,
			'tables' => array(),
			'notes' => array(
				'Phễu chỉ tính hồ sơ vào Zalo OA. Hồ sơ chuyển từ lớp Offline nằm ở dòng riêng.',
				'Tiến độ lấy từ Edubit đã lưu trên hồ sơ.',
				'Điểm rơi đọc từ trạng thái Ngưng chăm sóc và các trường còn lại trên hồ sơ.',
			),
		);
		$reasonRows = self::reasonRows($reasons);
		if (!empty($reasonRows)) {
			$report['tables'][] = self::table('Lý do hết hạn', array('Lý do', 'Số hồ sơ'), $reasonRows);
		}
		if ($role === 'sale') {
			return $report;
		}
		$rates[] = self::rate('Tỷ lệ đủ điều kiện', $eligible, $filled, 'Đủ điều kiện sau khi chấm, chia cho hồ sơ đã điền form');
		$rates[] = self::rate('Đạt ngưỡng trên tổng hồ sơ vào OA', $reached, $received, 'Đạt 80%, chia cho hồ sơ vào Zalo OA');
		$report['rates'] = $rates;
		$levelRows = array();
		foreach ($levels as $level) {
			$levelRows[] = array(
				$level['label'],
				$level['eligible'],
				$level['activated'],
				self::pair($level['activated'], $level['eligible']),
				$level['reached'],
				self::pair($level['reached'], $level['activated']),
			);
		}
		$regionRows = array_values($regions);
		usort($regionRows, function ($a, $b) {
			return $b[1] - $a[1];
		});
		$report['tables'][] = self::table('Theo mức tiềm năng', array('Mức', 'Đủ điều kiện', 'Đã kích hoạt', 'Tỷ lệ kích hoạt', 'Đạt 80%', 'Tỷ lệ đạt 80%'), $levelRows);
		$report['tables'][] = self::table('Theo địa chỉ đang lưu', array('Địa chỉ', 'Vào OA', 'Đã điền form', 'Đã kích hoạt', 'Đạt 80%'), $regionRows, 'Số lượng, không tính tỷ lệ giữa các địa chỉ');
		$report['costs'] = self::costRows($db, $from, $to, $received, $filled, $activated, $reached, $cohortOpen);
		$report['cost_title'] = 'Chi phí quảng cáo Online';
		return $report;
	}

	protected static function filled(array $row) {
		$status = strtolower(trim((string) $row['online_status']));
		if ($status !== '' && $status !== 'online_chua_dien_form') {
			return true;
		}
		foreach (array('online_q1', 'online_q2', 'online_q3', 'online_q4') as $key) {
			if (trim((string) $row[$key]) !== '') {
				return true;
			}
		}
		return false;
	}

	protected static function isLearningStatus($status) {
		return in_array($status, array(
			'online_dang_hoc', 'online_dat_50', 'online_sap_het_han', 'online_het_han', 'online_dat_80', 'online_hoan_thanh',
		), true);
	}

	protected static function isExpiredOpen(array $lead, $now) {
		if ($lead['progress'] !== null && $lead['progress'] >= 80) {
			return false;
		}
		if ($lead['status'] === 'online_het_han') {
			return true;
		}
		$exp = $lead['expires'] !== '' ? strtotime($lead['expires']) : false;
		return $exp && $exp < $now && $lead['activated'] !== '';
	}

	protected static function dropPoint(array $lead, $activated, $reached) {
		if (!$lead['filled']) {
			return 'D0';
		}
		if ($lead['eligibility'] === 'khong_du_dk') {
			return 'D3';
		}
		if (!$activated) {
			return 'D1';
		}
		if (!$reached) {
			return 'D2';
		}
		return '';
	}

	protected static function costRows(PearDatabase $db, $from, $to, $received, $filled, $activated, $reached, $temporary) {
		$spend = 0;
		$rs = $db->pquery(
			"SELECT COALESCE(SUM(amount), 0) AS c
			 FROM vtiger_mk_ad_spend
			 WHERE campaign = ? AND spend_date >= ? AND spend_date <= ?",
			array('online', substr((string) $from, 0, 10), substr((string) $to, 0, 10))
		);
		if ($rs) {
			$spend = (float) $db->query_result($rs, 0, 'c');
		}
		$money = function ($count) use ($spend) {
			return $count > 0 ? number_format($spend / $count, 0, ',', '.') . ' đ' : 'Chưa có hồ sơ';
		};
		$activatedValue = $money($activated);
		$reachedValue = $money($reached);
		if ($temporary && $activated > 0) {
			$activatedValue .= ' · Số tạm';
		}
		if ($temporary && $reached > 0) {
			$reachedValue .= ' · Số tạm';
		}
		return array(
			array('label' => 'Chi phí đã nhập', 'value' => number_format($spend, 0, ',', '.') . ' đ', 'hint' => 'Tab Online, chỉ chia cho hồ sơ Đường 1'),
			array('label' => 'Chi phí trên mỗi hồ sơ vào OA', 'value' => $money($received)),
			array('label' => 'Chi phí trên mỗi hồ sơ đã điền form', 'value' => $money($filled)),
			array('label' => 'Chi phí trên mỗi hồ sơ đã kích hoạt', 'value' => $activatedValue),
			array('label' => 'Chi phí trên mỗi hồ sơ đạt 80%', 'value' => $reachedValue),
		);
	}

	protected static function reasonRows(array $counts) {
		$rows = array();
		foreach ($counts as $label => $count) {
			$count = (int) $count;
			if ($count <= 0) {
				continue;
			}
			$rows[] = array($label, $count);
		}
		return $rows;
	}

	protected static function table($title, array $headers, array $rows, $hint = '') {
		return array('title' => $title, 'headers' => $headers, 'rows' => $rows, 'hint' => $hint);
	}

	protected static function rate($label, $num, $den, $hint) {
		return array('label' => $label, 'value' => self::pair($num, $den), 'hint' => $hint);
	}

	protected static function pair($num, $den) {
		$num = (int) $num;
		$den = (int) $den;
		if ($den <= 0) {
			return '0/0';
		}
		return $num . '/' . $den . ' · ' . (int) round(100 * $num / $den) . '%';
	}

	protected static function cleanDateTime($value) {
		$value = trim((string) $value);
		if ($value === '' || strpos($value, '0000-00-00') === 0) {
			return '';
		}
		return $value;
	}
}
