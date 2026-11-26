<?php
/*+**********************************************************************************
 * Báo cáo lớp Offline (giai đoạn 1.1) và lớp 990k (giai đoạn 1.4)
 * cho Sales và Quản lý. Chỉ dùng trường CRM đang lưu.
 ************************************************************************************/

class Reports_ClassRoleReportService {

	public static function payload(PearDatabase $db, $from, $to, $ownerId, $role) {
		$role = $role === 'manager' ? 'manager' : 'sale';
		$ownerId = (int) $ownerId;
		$rows = self::loadRows($db, $from, $to, $role === 'sale' ? $ownerId : 0);
		$ids = array();
		foreach ($rows as $row) {
			$ids[] = $row['id'];
		}
		$tags = self::loadTags($db, $ids);
		$calls = self::loadFirstCalls($db, $ids);
		$online = self::loadOnlineSources($db);
		$work = self::workConfig();
		$offline = array();
		$k990 = array();
		foreach ($rows as $row) {
			$row['tags'] = isset($tags[$row['id']]) ? $tags[$row['id']] : array();
			$call = isset($calls[$row['id']]) ? $calls[$row['id']] : array('at' => '', 'answered' => false);
			$row['first_call'] = $call['at'];
			$row['answered'] = !empty($call['answered']);
			$row['on_time'] = self::calledOnTime($row['created'], $row['first_call'], $work);
			$row['online'] = $online['ok'] && isset($online['ids'][$row['id']]);
			if (self::isOffline($row)) {
				$offline[] = $row;
			}
			if (self::isK990($row)) {
				$k990[] = $row;
			}
		}
		return array(
			'offline' => self::offlineReport($offline, $role, $db, $from, $to, $online['ok']),
			'k990' => self::k990Report($k990, $role, $db, $from, $to),
		);
	}

	protected static function loadRows(PearDatabase $db, $from, $to, $ownerId) {
		$sql = "SELECT p.leadid, ce.smownerid, ce.createdtime, ld.leadsource, p.district, p.area,
				p.offline_status, p.offline_class_date, p.offline_checked_in_at, p.offline_preclass_confirm,
				p.offline_r1_hen_goi, p.offline_r1_khong_nghe, p.offline_r1_sai_tt, p.offline_r1_contact,
				p.offline_r2_schedule, p.offline_r3_class, p.offline_r4_transfer, p.offline_post_noshow_miss,
				p.eligibility_result, p.potential_level,
				p.form_c1, p.form_c2, p.form_c3, p.verify_c1, p.verify_c2, p.verify_c3,
				p.verify_extra_json, u.first_name, u.last_name
			FROM bace_lead_profile p
			INNER JOIN vtiger_leaddetails ld ON ld.leadid = p.leadid
			INNER JOIN vtiger_crmentity ce ON ce.crmid = p.leadid AND ce.deleted = 0
			LEFT JOIN vtiger_users u ON u.id = ce.smownerid
			WHERE ce.createdtime >= ? AND ce.createdtime <= ?";
		$params = array($from, $to);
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
			$extraRaw = decode_html((string) $row['verify_extra_json']);
			$extra = json_decode($extraRaw, true);
			if (!is_array($extra)) {
				$extra = array();
			}
			$rows[] = array(
				'id' => $id,
				'created' => (string) $row['createdtime'],
				'source' => trim(decode_html((string) $row['leadsource'])),
				'region' => trim(decode_html((string) ($row['district'] !== '' && $row['district'] !== null ? $row['district'] : $row['area']))),
				'owner' => trim(decode_html(trim((string) $row['first_name'] . ' ' . (string) $row['last_name']))),
				'status' => strtolower(trim((string) $row['offline_status'])),
				'class_date' => self::cleanDate($row['offline_class_date']),
				'checked_in' => self::cleanDateTime($row['offline_checked_in_at']),
				'preclass' => !empty($row['offline_preclass_confirm']),
				'r1' => max((int) $row['offline_r1_hen_goi'], (int) $row['offline_r1_khong_nghe'], (int) $row['offline_r1_sai_tt'], (int) $row['offline_r1_contact'] >= 3 ? 3 : 0),
				'r2' => (int) $row['offline_r2_schedule'],
				'r3' => max((int) $row['offline_r3_class'], (int) $row['offline_post_noshow_miss']),
				'r4' => (int) $row['offline_r4_transfer'],
				'eligibility' => strtolower(trim((string) $row['eligibility_result'])),
				'level' => strtolower(trim((string) $row['potential_level'])),
				'form' => array(
					'c1' => strtoupper(trim((string) $row['form_c1'])),
					'c2' => strtoupper(trim((string) $row['form_c2'])),
					'c3' => strtoupper(trim((string) $row['form_c3'])),
				),
				'verify' => array(
					'c1' => strtoupper(trim((string) $row['verify_c1'])),
					'c2' => strtoupper(trim((string) $row['verify_c2'])),
					'c3' => strtoupper(trim((string) $row['verify_c3'])),
				),
				'extra' => $extra,
			);
		}
		return $rows;
	}

	protected static function offlineReport(array $leads, $role, PearDatabase $db, $from, $to, $onlineOk) {
		$received = count($leads);
		$contacted = 0;
		$eligible = 0;
		$dated = 0;
		$attended = 0;
		$preclass = 0;
		$onTime = 0;
		$online = 0;
		$formReady = 0;
		$formEligible = 0;
		$answerCompared = 0;
		$answerChanged = 0;
		$talked = self::offlineTalkedStatuses();
		$labels = self::offlineStatusLabels();
		$statusCounts = array();
		foreach ($labels as $code => $label) {
			$statusCounts[$label] = 0;
		}
		$drops = array('R1' => 0, 'R2' => 0, 'R3' => 0, 'R4' => 0);
		$levels = array(
			'sieu_tiem_nang' => array('label' => 'Siêu tiềm năng', 'dated' => 0, 'attended' => 0),
			'tiem_nang' => array('label' => 'Tiềm năng', 'dated' => 0, 'attended' => 0),
			'binh_thuong' => array('label' => 'Bình thường', 'dated' => 0, 'attended' => 0),
		);
		$daily = array();
		$sessions = array();
		$bySource = array();
		$byOwner = array();
		foreach ($leads as $lead) {
			$isContacted = isset($talked[$lead['status']]) || !empty($lead['answered']);
			$isEligible = $lead['eligibility'] === 'du_dk';
			$hasDate = $lead['class_date'] !== '';
			$isAttended = $lead['checked_in'] !== '' || $lead['status'] === 'offline_da_tham_gia';
			$isPre = $hasDate && $lead['preclass'];
			$processed = $lead['status'] !== '' || $lead['first_call'] !== '';
			if ($isContacted) {
				$contacted++;
			}
			if ($isEligible) {
				$eligible++;
			}
			if ($hasDate) {
				$dated++;
			}
			if ($isAttended) {
				$attended++;
			}
			if ($isPre) {
				$preclass++;
			}
			if ($lead['on_time']) {
				$onTime++;
			}
			if ($lead['online']) {
				$online++;
			}
			if ($lead['form']['c1'] !== '' && $lead['form']['c2'] !== '' && $lead['form']['c3'] !== '') {
				$formReady++;
				if (self::formEligible($lead['form'])) {
					$formEligible++;
				}
			}
			if (self::answersComparable($lead['form'], $lead['verify'])) {
				$answerCompared++;
				if (self::answersChanged($lead['form'], $lead['verify'])) {
					$answerChanged++;
				}
			}
			if (isset($labels[$lead['status']])) {
				$statusCounts[$labels[$lead['status']]]++;
			}
			$drop = self::offlineDrop($lead);
			if ($drop !== '') {
				$drops[$drop]++;
			}
			if (isset($levels[$lead['level']]) && $hasDate) {
				$levels[$lead['level']]['dated']++;
				if ($isAttended) {
					$levels[$lead['level']]['attended']++;
				}
			}
			self::bumpDay($daily, substr($lead['created'], 0, 10), $processed);
			if ($hasDate) {
				if (!isset($sessions[$lead['class_date']])) {
					$sessions[$lead['class_date']] = array($lead['class_date'], 0, 0, 0);
				}
				$sessions[$lead['class_date']][1]++;
				if ($lead['preclass']) {
					$sessions[$lead['class_date']][2]++;
				}
				if ($isAttended) {
					$sessions[$lead['class_date']][3]++;
				}
			}
			$source = $lead['source'] !== '' ? $lead['source'] : 'Chưa ghi nguồn';
			self::bumpFunnel($bySource, $source, $isContacted, $isEligible, $hasDate, $isAttended);
			$owner = $lead['owner'] !== '' ? $lead['owner'] : 'Chưa gán Sales';
			self::bumpFunnel($byOwner, $owner, $isContacted, $isEligible, $hasDate, $isAttended);
		}
		$rates = array(
			self::rate('Tỷ lệ liên hệ được', $contacted, $received, 'Đã nói chuyện được, chia cho hồ sơ Offline trong kỳ'),
			self::rate('Tỷ lệ chốt ngày học', $dated, $eligible, 'Có ngày học, chia cho hồ sơ Đủ điều kiện'),
			self::rate('Tỷ lệ có mặt', $attended, $dated, 'Đã check-in hoặc trạng thái Đã tham gia, chia cho hồ sơ đã chốt ngày'),
			self::rate('Xác nhận tham gia trước lớp', $preclass, $dated, 'Đã xác nhận trước lớp, chia cho hồ sơ đã chốt ngày'),
			self::rate('Liên hệ trong 30 phút', $onTime, $received, 'Cuộc gọi đầu nằm trong 30 phút theo giờ làm việc đã lưu'),
		);
		if ($onlineOk) {
			$rates[] = self::rate('Chuyển sang lớp online', $online, $eligible, 'Hồ sơ Online được tạo từ hồ sơ Offline này, chia cho hồ sơ Đủ điều kiện');
		}
		$report = array(
			'title' => $role === 'manager' ? 'Lớp Offline — Quản lý' : 'Lớp Offline của tôi',
			'intro' => 'Hồ sơ lớp Offline tiếp nhận trong kỳ: ' . $received,
			'received' => $received,
			'rates' => $rates,
			'counts' => array(
				array('label' => 'Hồ sơ tiếp nhận', 'value' => (string) $received),
				array('label' => 'Đã chốt ngày học', 'value' => (string) $dated),
				array('label' => 'Đã có mặt', 'value' => (string) $attended),
			),
			'dropoffs' => array(
				array('label' => 'R1', 'value' => (string) $drops['R1'], 'hint' => 'Bộ đếm gọi chạm 3'),
				array('label' => 'R2', 'value' => (string) $drops['R2'], 'hint' => 'Bộ đếm lịch học chạm 3'),
				array('label' => 'R3', 'value' => (string) $drops['R3'], 'hint' => 'Bộ đếm vắng lớp chạm 3'),
				array('label' => 'R4', 'value' => (string) $drops['R4'], 'hint' => 'Bộ đếm chuyển chương trình chạm 3'),
			),
			'skip_daily' => true,
			'tables' => array(
				self::table('Theo ngày', array('Ngày', 'Hồ sơ mới', 'Đã xử lý', 'Chưa xử lý'), self::dailyRows($daily)),
				self::table('Theo buổi học', array('Ngày học', 'Đã chốt ngày', 'Đã xác nhận', 'Có mặt'), self::sortedRows($sessions)),
			),
			'notes' => array(
				'Có mặt lấy từ check-in hoặc trạng thái Đã tham gia.',
				'Liên hệ 30 phút dùng cuộc gọi đã ghi và giờ làm việc trong CRM.',
			),
		);
		if ($role === 'sale') {
			$report['contact_title'] = 'Hồ sơ đang ở trạng thái';
			$report['contact_hint'] = 'Trạng thái Offline hiện tại, chia cho hồ sơ tiếp nhận';
			$report['contact_tags'] = self::shareRows($statusCounts, $received);
			return $report;
		}
		$rates[] = self::rate('Giữ kết luận Đủ điều kiện', $eligible, $contacted, 'Đủ điều kiện sau xác minh, chia cho hồ sơ đã liên hệ được');
		$rates[] = self::rate('Có mặt trên tổng hồ sơ', $attended, $received, 'Đã có mặt, chia cho hồ sơ tiếp nhận trong kỳ');
		$rates[] = self::rate('Đủ điều kiện ở lần chấm đầu', $formEligible, $formReady, 'Chấm từ đáp án form, chỉ hồ sơ đã có đủ ba đáp án form');
		$rates[] = self::rate('Đáp án sau xác minh khác form', $answerChanged, $answerCompared, 'Ít nhất một câu khác đáp án form');
		$report['rates'] = $rates;
		$levelRows = array();
		foreach ($levels as $level) {
			$levelRows[] = array($level['label'], $level['dated'], $level['attended'], self::pair($level['attended'], $level['dated']));
		}
		$report['tables'][] = self::table('Theo mức tiềm năng', array('Mức', 'Đã chốt ngày', 'Có mặt', 'Tỷ lệ có mặt'), $levelRows);
		$report['tables'][] = self::funnelTable('Theo nguồn', $bySource);
		$report['tables'][] = self::funnelTable('Theo từng Sales', $byOwner);
		$report['costs'] = self::costRows($db, $from, $to, 'offline', $received, $contacted, $dated, $attended, array(
			'Hồ sơ Offline',
			'Hồ sơ đã liên hệ được',
			'Hồ sơ đã chốt ngày',
			'Khách đã có mặt',
		));
		$report['cost_title'] = 'Chi phí quảng cáo Offline';
		return $report;
	}

	protected static function k990Report(array $leads, $role, PearDatabase $db, $from, $to) {
		$received = count($leads);
		$contacted = 0;
		$consulted = 0;
		$chosen = 0;
		$paid = 0;
		$paid990 = 0;
		$scheduled = 0;
		$attended = 0;
		$high = 0;
		$onTime = 0;
		$win = array(30 => 0, 60 => 0, 90 => 0);
		$openWin = array(30 => false, 60 => false, 90 => false);
		$now = time();
		$topics = array('Trà sữa' => 0, 'Cà phê' => 0, 'Chưa chọn' => 0);
		$stops = array();
		$drops = array('R1' => 0, 'R2' => 0, 'R3' => 0, 'R4' => 0);
		$tags = array();
		$answers = array();
		$compared = 0;
		$changed = 0;
		$contradictSeen = 0;
		$contradict = 0;
		$invitedPaid = 0;
		$invitedHigh = 0;
		$blockedPaid = 0;
		$blockedHigh = 0;
		$inviteKnown = false;
		$daily = array();
		$sessions = array();
		$bySource = array();
		$byRegion = array();
		$byOwner = array();
		$bank = self::gd14Bank();
		foreach ($leads as $lead) {
			$g = self::gd14Flags($lead);
			$processed = $g['processed'];
			if ($g['contacted']) {
				$contacted++;
			}
			if ($g['consulted']) {
				$consulted++;
			}
			if ($g['chosen']) {
				$chosen++;
			}
			if ($g['paid']) {
				$paid++;
			}
			if ($g['paid990']) {
				$paid990++;
			}
			if ($g['scheduled']) {
				$scheduled++;
			}
			if ($g['attended']) {
				$attended++;
			}
			if ($g['high']) {
				$high++;
			}
			if ($lead['on_time']) {
				$onTime++;
			}
			if ($g['paid990'] && $g['paid_ts']) {
				foreach (array(30, 60, 90) as $days) {
					if ($g['attended'] && $g['check_ts'] && ($g['check_ts'] - $g['paid_ts']) <= $days * 86400 && $g['check_ts'] >= $g['paid_ts']) {
						$win[$days]++;
					}
					if ($g['paid_ts'] + $days * 86400 > $now) {
						$openWin[$days] = true;
					}
				}
			}
			if (isset($topics[$g['topic']])) {
				$topics[$g['topic']]++;
			}
			if ($g['stop'] !== '') {
				if (!isset($stops[$g['stop']])) {
					$stops[$g['stop']] = 0;
				}
				$stops[$g['stop']]++;
			}
			if ($g['drop'] !== '') {
				$drops[$g['drop']]++;
			}
			foreach ($g['tag_labels'] as $label) {
				if (!isset($tags[$label])) {
					$tags[$label] = 0;
				}
				$tags[$label]++;
			}
			self::collectAnswers($answers, $bank, $g['verified'], $compared, $changed, $g['form_answers']);
			if ($g['has_result']) {
				$contradictSeen++;
				if ($g['contradict']) {
					$contradict++;
				}
			}
			if ($g['paid'] && $g['invite_known']) {
				$inviteKnown = true;
				if ($g['invited']) {
					$invitedPaid++;
					if ($g['high']) {
						$invitedHigh++;
					}
				} else {
					$blockedPaid++;
					if ($g['high']) {
						$blockedHigh++;
					}
				}
			}
			self::bumpDay($daily, substr($lead['created'], 0, 10), $processed);
			if ($g['class_date'] !== '') {
				if (!isset($sessions[$g['class_date']])) {
					$sessions[$g['class_date']] = array($g['class_date'], 0, 0, 0);
				}
				$sessions[$g['class_date']][1]++;
				if ($g['preclass']) {
					$sessions[$g['class_date']][2]++;
				}
				if ($g['attended']) {
					$sessions[$g['class_date']][3]++;
				}
			}
			$source = $lead['source'] !== '' ? $lead['source'] : 'Chưa ghi nguồn';
			$region = $lead['region'] !== '' ? $lead['region'] : 'Chưa ghi khu vực';
			$owner = $lead['owner'] !== '' ? $lead['owner'] : 'Chưa gán Sales';
			self::bumpK990($bySource, $source, $g);
			self::bumpK990($byRegion, $region, $g);
			self::bumpK990($byOwner, $owner, $g);
		}
		$rates = array(
			self::rate('Liên hệ trong 30 phút', $onTime, $received, 'Cuộc gọi đầu nằm trong 30 phút theo giờ làm việc đã lưu'),
			self::rate('Tỷ lệ liên hệ được', $contacted, $received, 'Đã qua bước gọi, không tính không nghe máy và sai số'),
			self::rate('Tỷ lệ tư vấn đủ', $consulted, $contacted, 'Đã có đáp án sau xác minh và mục tiêu khách nêu'),
			self::rate('Tỷ lệ chọn khoá', $chosen, $consulted, 'Đã lưu khoá khách chọn'),
			self::rate('Tỷ lệ chốt đơn', $paid, $chosen, 'Đã có ngày thanh toán, chia cho hồ sơ đã chọn khoá'),
			self::rate('Tỷ lệ xếp buổi', $scheduled, $paid990, 'Đã có ngày học, chia cho hồ sơ đã thanh toán lớp 990k'),
			self::windowRate('Tham gia lớp trong 30 ngày', $win[30], $paid990, $openWin[30]),
			self::windowRate('Tham gia lớp trong 60 ngày', $win[60], $paid990, $openWin[60]),
			self::windowRate('Tham gia lớp trong 90 ngày', $win[90], $paid990, $openWin[90]),
			self::rate('Chốt khoá cao', $high, $paid, 'Đã thanh toán Pha chế tổng hợp, Mở quán bài bản hoặc Combo'),
		);
		if ($inviteKnown) {
			$rates[] = self::rate('Khoá cao — nhóm được mời', $invitedHigh, $invitedPaid, 'Trong số đã thanh toán và được mời Combo / Mở quán');
			$rates[] = self::rate('Khoá cao — nhóm bị chặn', $blockedHigh, $blockedPaid, 'Trong số đã thanh toán và không được mời Combo / Mở quán');
		}
		$report = array(
			'title' => $role === 'manager' ? 'Lớp 990k — Quản lý' : 'Lớp 990k của tôi',
			'intro' => 'Hồ sơ lớp 990k tiếp nhận trong kỳ: ' . $received,
			'received' => $received,
			'rates' => $rates,
			'counts' => array(
				array('label' => 'Hồ sơ tiếp nhận', 'value' => (string) $received),
				array('label' => 'Đã thanh toán', 'value' => (string) $paid),
				array('label' => 'Đã có mặt', 'value' => (string) $attended),
				array('label' => 'Đã chốt khoá cao', 'value' => (string) $high),
			),
			'dropoffs' => array(
				array('label' => 'R1', 'value' => (string) $drops['R1']),
				array('label' => 'R2', 'value' => (string) $drops['R2']),
				array('label' => 'R3', 'value' => (string) $drops['R3']),
				array('label' => 'R4', 'value' => (string) $drops['R4'], 'hint' => 'Hết hạn bảo lưu hoặc bộ đếm chạm 3'),
			),
			'stop_reasons' => empty($stops) ? null : self::shareRows($stops, array_sum($stops)),
			'skip_daily' => true,
			'tables' => array(
				self::table('Theo chuyên đề', array('Chuyên đề', 'Số hồ sơ', 'Tỷ lệ'), self::shareTableRows($topics, $received)),
				self::table('Theo ngày', array('Ngày', 'Hồ sơ mới', 'Đã xử lý', 'Chưa xử lý'), self::dailyRows($daily)),
				self::table('Theo buổi học', array('Ngày học', 'Đã xếp', 'Đã xác nhận', 'Có mặt'), self::sortedRows($sessions)),
			),
			'notes' => array(
				'Chốt đơn lấy từ ngày thanh toán đã lưu trên hồ sơ.',
				'Tham gia lớp tính từ ngày thanh toán đến ngày check-in. Cửa sổ chưa khép thì ghi Số tạm.',
			),
		);
		if ($role === 'sale') {
			$report['contact_title'] = 'Tag 990k đang gắn';
			$report['contact_hint'] = 'Tag hiện tại, chia cho hồ sơ tiếp nhận';
			$report['contact_tags'] = self::shareRows($tags, $received);
			return $report;
		}
		$rates[] = self::rate('Đáp án sau xác minh khác form', $changed, $compared, 'Ít nhất một câu khác đáp án form');
		$rates[] = self::rate('Đáp án mâu thuẫn', $contradict, $contradictSeen, 'Hồ sơ có cờ mâu thuẫn sau khi chấm');
		$report['rates'] = $rates;
		$answerRows = array();
		foreach ($answers as $label => $count) {
			$answerRows[] = array($label, $count);
		}
		$report['tables'][] = self::table('Đáp án sau xác minh', array('Đáp án', 'Số hồ sơ'), $answerRows);
		$report['tables'][] = self::k990Table('Theo nguồn', $bySource);
		$report['tables'][] = self::k990Table('Theo tỉnh/thành', $byRegion);
		$report['tables'][] = self::k990Table('Theo từng Sales', $byOwner);
		$report['costs'] = self::costRows($db, $from, $to, 'k990', $received, $contacted, $paid, $attended, array(
			'Hồ sơ 990k',
			'Hồ sơ đã liên hệ được',
			'Hồ sơ đã thanh toán',
			'Hồ sơ đã có mặt',
		));
		$adPerOrder = $paid > 0 ? (string) round($received / $paid, 1) : 'Chưa có đơn';
		$report['costs'][] = array('label' => 'Hồ sơ trung bình để ra 1 đơn', 'value' => $adPerOrder);
		$report['cost_title'] = 'Chi phí quảng cáo 990k';
		return $report;
	}

	protected static function gd14Flags(array $lead) {
		$extra = $lead['extra'];
		$outcome = strtolower(trim((string) (isset($extra['gd14_outcome']) ? $extra['gd14_outcome'] : '')));
		$course = strtolower(trim((string) (isset($extra['gd14_course']) ? $extra['gd14_course'] : '')));
		$goal = trim((string) (isset($extra['gd14_goal']) ? $extra['gd14_goal'] : ''));
		$paidAt = self::cleanDateTime(isset($extra['gd14_paid_at']) ? $extra['gd14_paid_at'] : '');
		$classDate = self::cleanDate(isset($extra['gd14_class_date']) ? $extra['gd14_class_date'] : '');
		$checked = self::cleanDateTime(isset($extra['gd14_checked_in_at']) ? $extra['gd14_checked_in_at'] : '');
		$verified = isset($extra['gd14_answers']) && is_array($extra['gd14_answers']) ? $extra['gd14_answers'] : array();
		$formAnswers = isset($extra['gd14_form_answers']) && is_array($extra['gd14_form_answers']) ? $extra['gd14_form_answers'] : array();
		$result = isset($extra['gd14_result']) && is_array($extra['gd14_result']) ? $extra['gd14_result'] : array();
		$miss = $outcome === 'khong_nghe_may' || $outcome === 'sai_thong_tin';
		$contacted = ($outcome !== '' && !$miss) || !empty($verified);
		$highCourses = array('pcth' => true, 'mqbb' => true, 'combo' => true);
		$topicMap = array('tra_sua' => 'Trà sữa', 'cafe' => 'Cà phê', 'chua_chon' => 'Chưa chọn');
		$topicCode = strtolower(trim((string) (isset($extra['gd14_topic']) ? $extra['gd14_topic'] : '')));
		$drop = self::k990Drop($extra);
		$tagLabels = array();
		foreach ($lead['tags'] as $tag) {
			if (strpos($tag, 'gd14_') === 0 || $tag === 'da_990k' || $tag === '990k') {
				$tagLabels[] = self::gd14TagLabel($tag);
			}
		}
		return array(
			'processed' => $outcome !== '' || !empty($verified),
			'contacted' => $contacted,
			'consulted' => !empty($verified) && $goal !== '',
			'chosen' => $course !== '',
			'paid' => $paidAt !== '',
			'paid990' => $paidAt !== '' && $course === 'lop_990k',
			'paid_ts' => $paidAt !== '' ? strtotime($paidAt) : 0,
			'scheduled' => $classDate !== '',
			'class_date' => $classDate,
			'preclass' => !empty($extra['gd14_preclass_confirm']),
			'attended' => $checked !== '',
			'check_ts' => $checked !== '' ? strtotime($checked) : 0,
			'high' => $paidAt !== '' && isset($highCourses[$course]),
			'topic' => isset($topicMap[$topicCode]) ? $topicMap[$topicCode] : '',
			'stop' => trim((string) (isset($extra['gd14_drop_reason']) ? $extra['gd14_drop_reason'] : '')),
			'drop' => $drop,
			'tag_labels' => $tagLabels,
			'verified' => $verified,
			'form_answers' => $formAnswers,
			'has_result' => !empty($result),
			'contradict' => !empty($result['contradict']),
			'invite_known' => array_key_exists('invited', $result),
			'invited' => !empty($result['invited']),
		);
	}

	protected static function k990Drop(array $extra) {
		$drop = strtoupper(trim((string) (isset($extra['gd14_drop']) ? $extra['gd14_drop'] : '')));
		if (in_array($drop, array('R1', 'R2', 'R3', 'R4'), true)) {
			return $drop;
		}
		$r1 = max((int) (isset($extra['gd14_r1']) ? $extra['gd14_r1'] : 0), (int) (isset($extra['gd14_r1_hen_goi']) ? $extra['gd14_r1_hen_goi'] : 0), (int) (isset($extra['gd14_r1_khong_nghe']) ? $extra['gd14_r1_khong_nghe'] : 0), (int) (isset($extra['gd14_r1_sai_tt']) ? $extra['gd14_r1_sai_tt'] : 0));
		$r2 = (int) (isset($extra['gd14_r2']) ? $extra['gd14_r2'] : 0);
		$r3 = (int) (isset($extra['gd14_r3']) ? $extra['gd14_r3'] : 0);
		$r4 = (int) (isset($extra['gd14_r4']) ? $extra['gd14_r4'] : 0);
		if (!empty($extra['gd14_retention_expired'])) {
			return 'R4';
		}
		if ($r4 >= 3) {
			return 'R4';
		}
		if ($r3 >= 3) {
			return 'R3';
		}
		if ($r2 >= 3) {
			return 'R2';
		}
		if ($r1 >= 3) {
			return 'R1';
		}
		return '';
	}

	protected static function offlineDrop(array $lead) {
		if ((int) $lead['r4'] >= 3) {
			return 'R4';
		}
		if ((int) $lead['r3'] >= 3) {
			return 'R3';
		}
		if ((int) $lead['r2'] >= 3) {
			return 'R2';
		}
		if ((int) $lead['r1'] >= 3) {
			return 'R1';
		}
		return '';
	}

	protected static function isOffline(array $row) {
		if ($row['status'] !== '') {
			return true;
		}
		foreach ($row['tags'] as $tag) {
			if ($tag === 'mien_phi_offline' || strpos($tag, 'offline_') === 0) {
				return true;
			}
		}
		return false;
	}

	protected static function isK990(array $row) {
		$extra = $row['extra'];
		$markers = array('gd14_outcome', 'gd14_course', 'gd14_paid_at', 'gd14_verified', 'gd14_answers', 'gd14_class_date', 'gd14_drop');
		foreach ($markers as $key) {
			if (!empty($extra[$key])) {
				return true;
			}
		}
		foreach ($row['tags'] as $tag) {
			if (strpos($tag, 'gd14_') === 0 || $tag === 'da_990k' || $tag === '990k') {
				return true;
			}
		}
		return false;
	}

	protected static function offlineTalkedStatuses() {
		return array(
			'offline_hen_goi_lai' => true,
			'offline_chuyen_chuong_trinh' => true,
			'offline_chua_xac_nhan_lich' => true,
			'offline_da_xac_nhan_lich' => true,
			'offline_hen_lich_lai' => true,
			'offline_khong_tham_gia' => true,
			'offline_da_tham_gia' => true,
			'offline_ngung_cskh' => true,
			'offline_ngung_cskh_tam' => true,
		);
	}

	protected static function offlineStatusLabels() {
		return array(
			'offline_hen_goi_lai' => 'Hẹn gọi lại',
			'offline_khong_nghe_may' => 'Không nghe máy',
			'offline_sai_thong_tin' => 'Sai thông tin',
			'offline_chuyen_chuong_trinh' => 'Chuyển chương trình',
			'offline_chua_xac_nhan_lich' => 'Chưa xác nhận lịch',
			'offline_da_xac_nhan_lich' => 'Đã xác nhận lịch',
			'offline_hen_lich_lai' => 'Hẹn lịch lại',
			'offline_khong_tham_gia' => 'Không tham gia',
			'offline_da_tham_gia' => 'Đã tham gia',
			'offline_ngung_cskh' => 'Ngưng chăm sóc',
			'offline_ngung_cskh_tam' => 'Dừng chăm sóc tạm',
		);
	}

	protected static function gd14TagLabel($tag) {
		$map = array(
			'gd14_moi_dang_ky' => 'Mới đăng ký',
			'gd14_hen_goi_lai' => 'Hẹn gọi lại',
			'gd14_khong_nghe_may' => 'Không nghe máy',
			'gd14_sai_thong_tin' => 'Sai thông tin',
			'gd14_dang_can_nhac' => 'Đang cân nhắc',
			'gd14_cho_thanh_toan' => 'Chờ thanh toán',
			'gd14_chua_xep_buoi' => 'Chưa xếp buổi',
			'gd14_da_xac_nhan_lich' => 'Đã xác nhận lịch',
			'gd14_ngung_cham_soc' => 'Ngưng chăm sóc',
			'da_990k' => 'Đã 990k',
			'990k' => '990k',
		);
		return isset($map[$tag]) ? $map[$tag] : $tag;
	}

	protected static function loadFirstCalls(PearDatabase $db, array $ids) {
		$map = array();
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (empty($ids)) {
			return $map;
		}
		$exists = $db->pquery("SHOW TABLES LIKE 'bace_lead_last_touch_call'", array());
		if (!$exists || $db->num_rows($exists) < 1) {
			return $map;
		}
		for ($i = 0; $i < count($ids); $i += 400) {
			$chunk = array_slice($ids, $i, 400);
			$ph = implode(',', array_fill(0, count($chunk), '?'));
			$rs = $db->pquery(
				"SELECT leadid, MIN(called_at) AS first_at,
					MAX(CASE WHEN result_label = ? THEN 1 ELSE 0 END) AS answered
				 FROM bace_lead_last_touch_call
				 WHERE leadid IN ($ph)
				 GROUP BY leadid",
				array_merge(array('Nghe máy'), $chunk)
			);
			while ($rs && ($row = $db->fetchByAssoc($rs))) {
				$map[(int) $row['leadid']] = array(
					'at' => (string) $row['first_at'],
					'answered' => !empty($row['answered']),
				);
			}
		}
		return $map;
	}

	protected static function loadOnlineSources(PearDatabase $db) {
		$out = array('ok' => false, 'ids' => array());
		$col = $db->pquery("SHOW COLUMNS FROM bace_lead_profile LIKE 'online_source_leadid'", array());
		if (!$col || $db->num_rows($col) < 1) {
			return $out;
		}
		$rs = $db->pquery(
			"SELECT online_source_leadid AS src
			 FROM bace_lead_profile
			 WHERE online_path = ? AND online_source_leadid > 0",
			array('gd11')
		);
		if (!$rs) {
			return $out;
		}
		$out['ok'] = true;
		while ($row = $db->fetchByAssoc($rs)) {
			$out['ids'][(int) $row['src']] = true;
		}
		return $out;
	}

	protected static function loadTags(PearDatabase $db, array $ids) {
		$map = array();
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (empty($ids)) {
			return $map;
		}
		for ($i = 0; $i < count($ids); $i += 400) {
			$chunk = array_slice($ids, $i, 400);
			$ph = implode(',', array_fill(0, count($chunk), '?'));
			$params = $chunk;
			$params[] = 'Leads';
			$rs = $db->pquery(
				"SELECT fo.object_id, t.tag
				 FROM vtiger_freetagged_objects fo
				 INNER JOIN vtiger_freetags t ON t.id = fo.tag_id
				 WHERE fo.object_id IN ($ph) AND fo.module = ?",
				$params
			);
			while ($rs && ($row = $db->fetchByAssoc($rs))) {
				$id = (int) $row['object_id'];
				$tag = self::normalizeTag(decode_html((string) $row['tag']));
				if ($tag === '') {
					continue;
				}
				if (!isset($map[$id])) {
					$map[$id] = array();
				}
				$map[$id][$tag] = $tag;
			}
		}
		return $map;
	}

	protected static function workConfig() {
		try {
			require_once 'modules/Vtiger/models/R1ReminderSettings.php';
			return Vtiger_R1ReminderSettings::get();
		} catch (Exception $e) {
			return array('work_start' => '08:00', 'work_end' => '16:30', 'work_days' => '1,2,3,4,5,6,7');
		}
	}

	protected static function calledOnTime($created, $calledAt, array $work) {
		if ($calledAt === '' || $created === '') {
			return false;
		}
		$start = $created;
		if (class_exists('Vtiger_R1ReminderSettings')) {
			$start = Vtiger_R1ReminderSettings::snapToBusinessHours($created, $work);
		}
		$startTs = strtotime($start);
		$callTs = strtotime($calledAt);
		if (!$startTs || !$callTs) {
			return false;
		}
		return $callTs <= ($startTs + 1800);
	}

	protected static function formEligible(array $form) {
		try {
			require_once 'modules/Leads/models/SalesVerifyService.php';
			$result = Leads_SalesVerifyService::compute(array(
				'c1' => $form['c1'],
				'c2' => $form['c2'],
				'c3' => $form['c3'],
			));
			return !empty($result['success']) && isset($result['eligibility_result']) && $result['eligibility_result'] === 'du_dk';
		} catch (Exception $e) {
			return false;
		}
	}

	protected static function answersComparable(array $form, array $verify) {
		foreach (array('c1', 'c2', 'c3') as $key) {
			if ($form[$key] !== '' && $verify[$key] !== '') {
				return true;
			}
		}
		return false;
	}

	protected static function answersChanged(array $form, array $verify) {
		foreach (array('c1', 'c2', 'c3') as $key) {
			if ($form[$key] !== '' && $verify[$key] !== '' && $form[$key] !== $verify[$key]) {
				return true;
			}
		}
		return false;
	}

	protected static function gd14Bank() {
		try {
			require_once 'modules/Leads/models/SalesVerifyService.php';
			$bank = Leads_SalesVerifyService::getGd14QuestionBank();
			return is_array($bank) ? $bank : array();
		} catch (Exception $e) {
			return array();
		}
	}

	protected static function collectAnswers(array &$bucket, array $bank, array $verified, &$compared, &$changed, array $formAnswers) {
		$questions = isset($bank['questions']) && is_array($bank['questions']) ? $bank['questions'] : array();
		$byId = array();
		foreach ($questions as $question) {
			if (is_array($question) && !empty($question['id'])) {
				$byId[(string) $question['id']] = $question;
			}
		}
		$sawPair = false;
		$diff = false;
		foreach ($verified as $qid => $code) {
			$code = strtolower(trim((string) $code));
			if ($code === '') {
				continue;
			}
			$qLabel = isset($byId[$qid]['label']) ? (string) $byId[$qid]['label'] : strtoupper((string) $qid);
			$aLabel = $code;
			if (isset($byId[$qid]['options']) && is_array($byId[$qid]['options'])) {
				foreach ($byId[$qid]['options'] as $opt) {
					if (is_array($opt) && strtolower((string) $opt['code']) === $code) {
						$aLabel = (string) $opt['label'];
					}
				}
			}
			$key = $qLabel . ' — ' . $aLabel;
			if (!isset($bucket[$key])) {
				$bucket[$key] = 0;
			}
			$bucket[$key]++;
			$formCode = isset($formAnswers[$qid]) ? strtolower(trim((string) $formAnswers[$qid])) : '';
			if ($formCode !== '') {
				$sawPair = true;
				if ($formCode !== $code) {
					$diff = true;
				}
			}
		}
		if ($sawPair) {
			$compared++;
			if ($diff) {
				$changed++;
			}
		}
	}

	protected static function costRows(PearDatabase $db, $from, $to, $lane, $total, $second, $third, $fourth, array $labels) {
		$spend = self::spendBetween($db, $from, $to, $lane);
		$counts = array($total, $second, $third, $fourth);
		$rows = array(array('label' => 'Chi phí đã nhập', 'value' => self::money($spend)));
		foreach ($labels as $i => $label) {
			$count = (int) $counts[$i];
			$rows[] = array(
				'label' => 'Chi phí trên mỗi ' . $label,
				'value' => $count > 0 ? self::money($spend / $count) : 'Chưa có hồ sơ',
			);
		}
		return $rows;
	}

	protected static function spendBetween(PearDatabase $db, $from, $to, $lane) {
		$rs = $db->pquery(
			"SELECT COALESCE(SUM(amount), 0) AS c
			 FROM vtiger_mk_ad_spend
			 WHERE campaign = ? AND spend_date >= ? AND spend_date <= ?",
			array($lane, substr($from, 0, 10), substr($to, 0, 10))
		);
		if (!$rs) {
			return 0;
		}
		return (float) $db->query_result($rs, 0, 'c');
	}

	protected static function bumpDay(array &$daily, $day, $processed) {
		if ($day === '') {
			return;
		}
		if (!isset($daily[$day])) {
			$daily[$day] = array($day, 0, 0, 0);
		}
		$daily[$day][1]++;
		if ($processed) {
			$daily[$day][2]++;
		} else {
			$daily[$day][3]++;
		}
	}

	protected static function bumpFunnel(array &$map, $key, $contacted, $eligible, $dated, $attended) {
		if (!isset($map[$key])) {
			$map[$key] = array($key, 0, 0, 0, 0, 0);
		}
		$map[$key][1]++;
		if ($contacted) {
			$map[$key][2]++;
		}
		if ($eligible) {
			$map[$key][3]++;
		}
		if ($dated) {
			$map[$key][4]++;
		}
		if ($attended) {
			$map[$key][5]++;
		}
	}

	protected static function bumpK990(array &$map, $key, array $flags) {
		if (!isset($map[$key])) {
			$map[$key] = array($key, 0, 0, 0, 0, 0, 0, 0);
		}
		$map[$key][1]++;
		if ($flags['contacted']) {
			$map[$key][2]++;
		}
		if ($flags['consulted']) {
			$map[$key][3]++;
		}
		if ($flags['chosen']) {
			$map[$key][4]++;
		}
		if ($flags['paid']) {
			$map[$key][5]++;
		}
		if ($flags['attended']) {
			$map[$key][6]++;
		}
		if ($flags['high']) {
			$map[$key][7]++;
		}
	}

	protected static function funnelTable($title, array $map) {
		$rows = array_values($map);
		usort($rows, function ($a, $b) {
			return $b[1] - $a[1];
		});
		return self::table($title, array('Nhóm', 'Tiếp nhận', 'Liên hệ được', 'Đủ điều kiện', 'Chốt ngày', 'Có mặt'), $rows);
	}

	protected static function k990Table($title, array $map) {
		$rows = array_values($map);
		usort($rows, function ($a, $b) {
			return $b[1] - $a[1];
		});
		return self::table($title, array('Nhóm', 'Tiếp nhận', 'Liên hệ được', 'Tư vấn đủ', 'Chọn khoá', 'Đã thanh toán', 'Có mặt', 'Khoá cao'), $rows);
	}

	protected static function dailyRows(array $daily) {
		krsort($daily);
		$rows = array_values($daily);
		if (count($rows) > 62) {
			$rows = array_slice($rows, 0, 62);
		}
		return $rows;
	}

	protected static function sortedRows(array $rows) {
		krsort($rows);
		$list = array_values($rows);
		if (count($list) > 62) {
			$list = array_slice($list, 0, 62);
		}
		return $list;
	}

	protected static function shareRows(array $counts, $den) {
		$rows = array();
		$den = (int) $den;
		foreach ($counts as $label => $count) {
			$count = (int) $count;
			if ($count <= 0) {
				continue;
			}
			$rows[] = array(
				'label' => $label,
				'count' => $count,
				'share' => $den > 0 ? ((int) round(100 * $count / $den) . '%') : '0%',
			);
		}
		return $rows;
	}

	protected static function shareTableRows(array $counts, $den) {
		$rows = array();
		$den = (int) $den;
		foreach ($counts as $label => $count) {
			$count = (int) $count;
			if ($count <= 0) {
				continue;
			}
			$rows[] = array($label, $count, $den > 0 ? ((int) round(100 * $count / $den) . '%') : '0%');
		}
		return $rows;
	}

	protected static function table($title, array $headers, array $rows, $hint = '') {
		return array('title' => $title, 'headers' => $headers, 'rows' => $rows, 'hint' => $hint);
	}

	protected static function rate($label, $num, $den, $hint) {
		return array('label' => $label, 'value' => self::pair($num, $den), 'hint' => $hint);
	}

	protected static function windowRate($label, $num, $den, $temporary) {
		$value = self::pair($num, $den);
		if ($temporary && $den > 0) {
			$value .= ' · Số tạm';
		}
		return array('label' => $label, 'value' => $value, 'hint' => 'Có mặt trong cửa sổ kể từ ngày thanh toán lớp 990k');
	}

	protected static function pair($num, $den) {
		$num = (int) $num;
		$den = (int) $den;
		if ($den <= 0) {
			return '0/0';
		}
		return $num . '/' . $den . ' · ' . (int) round(100 * $num / $den) . '%';
	}

	protected static function money($amount) {
		return number_format((float) $amount, 0, ',', '.') . ' đ';
	}

	protected static function cleanDate($value) {
		$value = trim((string) $value);
		if ($value === '' || strpos($value, '0000-00-00') === 0) {
			return '';
		}
		return substr($value, 0, 10);
	}

	protected static function cleanDateTime($value) {
		$value = trim((string) $value);
		if ($value === '' || strpos($value, '0000-00-00') === 0) {
			return '';
		}
		return $value;
	}

	protected static function normalizeTag($tag) {
		$s = trim((string) $tag);
		if ($s === '') {
			return '';
		}
		if (isset($s[0]) && $s[0] === '#') {
			$s = substr($s, 1);
		}
		$s = mb_strtolower($s, 'UTF-8');
		$s = str_replace(array('đ', 'Đ'), array('d', 'd'), $s);
		if (function_exists('transliterator_transliterate')) {
			$folded = @transliterator_transliterate('Any-Latin; Latin-ASCII', $s);
			if (is_string($folded) && $folded !== '') {
				$s = $folded;
			}
		}
		$s = preg_replace('/[^a-z0-9]+/', '_', $s);
		return trim((string) $s, '_');
	}
}
