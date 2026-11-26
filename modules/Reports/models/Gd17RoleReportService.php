<?php
/*+**********************************************************************************
 * Báo cáo nhượng quyền giai đoạn 1.7 cho Sales và Quản lý.
 * Đếm hồ sơ nhượng quyền theo tag đang gắn. Chỉ số cần ngày hẹn, ngày ký hoặc
 * ngưỡng tài chính được ghi rõ là chưa có dữ liệu, không tự đặt số.
 ************************************************************************************/

class Reports_Gd17RoleReportService {

	public static function payload(PearDatabase $db, $from, $to, $ownerId, $role) {
		$role = $role === 'manager' ? 'manager' : 'sale';
		$ownerId = (int) $ownerId;
		$from = (string) $from;
		$to = (string) $to;
		$leads = self::loadFranchiseLeads($db, $from, $to, $role === 'sale' ? $ownerId : 0);
		$agg = self::aggregate($leads);
		$out = array(
			'role' => $role,
			'title' => $role === 'manager' ? 'Báo cáo nhượng quyền cho Quản lý' : 'Báo cáo nhượng quyền của tôi',
			'received' => $agg['received'],
			'rates' => self::rateRows($agg),
			'counts' => self::countRows($agg),
			'dropoffs' => self::dropoffRows($agg),
			'daily' => $agg['daily'],
			'notes' => self::notes(),
		);
		if ($role === 'sale') {
			$out['contact_tags'] = self::shareRows($agg['contact_tags'], $agg['received']);
			$out['outcomes'] = self::shareRows($agg['outcomes'], $agg['with_outcome']);
			$out['stop_reasons'] = self::shareRows($agg['stop_reasons'], $agg['stopped']);
		} else {
			$out['outcomes'] = self::shareRows($agg['outcomes'], $agg['with_outcome']);
			$out['stop_reasons'] = self::shareRows($agg['stop_reasons'], $agg['stopped']);
			$out['sources'] = self::sourceRows($agg['by_source']);
			$out['regions'] = self::regionRows($agg['by_region']);
			$out['referrals'] = self::referralRows($agg);
			$out['months'] = self::monthRows($db, $agg['by_month']);
			$out['costs'] = self::costRows($db, $from, $to, $agg);
		}
		return $out;
	}

	protected static function loadFranchiseLeads(PearDatabase $db, $from, $to, $ownerId) {
		$sql = "SELECT p.leadid, ce.createdtime, ld.leadsource, p.district, p.area, p.sheet_source, p.sheet_source_name
			FROM bace_lead_profile p
			INNER JOIN vtiger_leaddetails ld ON ld.leadid = p.leadid
			INNER JOIN vtiger_crmentity ce ON ce.crmid = p.leadid AND ce.deleted = 0
			WHERE ce.createdtime >= ? AND ce.createdtime <= ?";
		$params = array($from, $to);
		if ($ownerId > 0) {
			$sql .= ' AND ce.smownerid = ?';
			$params[] = $ownerId;
		}
		$rs = $db->pquery($sql, $params);
		$rows = array();
		$ids = array();
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$id = (int) $row['leadid'];
			if ($id <= 0) {
				continue;
			}
			$ids[] = $id;
			$rows[$id] = array(
				'id' => $id,
				'created' => (string) $row['createdtime'],
				'source' => trim(decode_html((string) $row['leadsource'])),
				'sheet' => trim(decode_html((string) $row['sheet_source'] . ' ' . (string) $row['sheet_source_name'])),
				'region' => trim(decode_html((string) ($row['district'] !== '' ? $row['district'] : $row['area']))),
			);
		}
		$tags = self::loadTags($db, $ids);
		$out = array();
		foreach ($rows as $id => $row) {
			$tagList = isset($tags[$id]) ? $tags[$id] : array();
			if (!self::isFranchise($tagList)) {
				continue;
			}
			$row['tags'] = $tagList;
			$row['flags'] = self::flags($tagList, $row['source'], $row['sheet']);
			$out[] = $row;
		}
		return $out;
	}

	protected static function loadTags(PearDatabase $db, array $ids) {
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		$map = array();
		if (empty($ids)) {
			return $map;
		}
		$chunkSize = 400;
		for ($i = 0; $i < count($ids); $i += $chunkSize) {
			$chunk = array_slice($ids, $i, $chunkSize);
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

	protected static function aggregate(array $leads) {
		$agg = array(
			'received' => 0,
			'processed' => 0,
			'straight' => 0,
			'contacted' => 0,
			'potential' => 0,
			'interest' => 0,
			'deposit' => 0,
			'contract' => 0,
			'deposit_abandoned' => 0,
			'stopped' => 0,
			'with_outcome' => 0,
			'callback' => 0,
			'ad' => 0,
			'referral' => 0,
			'referral_contract' => 0,
			'r1' => 0,
			'r2' => 0,
			'contact_tags' => array(
				'Mới tiếp nhận' => 0,
				'Đã gọi/Đã tư vấn' => 0,
				'Chưa liên hệ được' => 0,
				'Thuê bao/Sai số' => 0,
				'Gọi lại sau' => 0,
			),
			'outcomes' => array(
				'Tiềm năng' => 0,
				'Quan tâm/Tham khảo' => 0,
				'Đã ký quỹ' => 0,
				'Đã ký hợp đồng' => 0,
				'Ngưng chăm sóc' => 0,
			),
			'stop_reasons' => array(
				'Không đủ tài chính' => 0,
				'Đối thủ khảo giá' => 0,
				'Hết lượt liên hệ' => 0,
				'Hết lượt chăm sóc' => 0,
				'Không có nhu cầu' => 0,
				'Khách từ chối' => 0,
				'Đăng ký nhầm' => 0,
				'Ký quỹ rồi bỏ' => 0,
				'Chưa ghi lý do' => 0,
			),
			'by_source' => array(),
			'by_region' => array(),
			'by_month' => array(),
			'daily' => array(),
		);
		$daily = array();
		foreach ($leads as $lead) {
			$f = $lead['flags'];
			$agg['received']++;
			if ($f['processed']) {
				$agg['processed']++;
			}
			if ($f['straight']) {
				$agg['straight']++;
			}
			if ($f['contacted']) {
				$agg['contacted']++;
			}
			if ($f['potential']) {
				$agg['potential']++;
			}
			if ($f['interest']) {
				$agg['interest']++;
			}
			if ($f['deposit']) {
				$agg['deposit']++;
			}
			if ($f['contract']) {
				$agg['contract']++;
			}
			if ($f['deposit_abandoned']) {
				$agg['deposit_abandoned']++;
			}
			if ($f['stopped']) {
				$agg['stopped']++;
			}
			if ($f['outcome']) {
				$agg['with_outcome']++;
			}
			if ($f['callback']) {
				$agg['callback']++;
			}
			if ($f['ad']) {
				$agg['ad']++;
			}
			if ($f['referral']) {
				$agg['referral']++;
				if ($f['contract']) {
					$agg['referral_contract']++;
				}
			}
			if ($f['r1']) {
				$agg['r1']++;
			}
			if ($f['r2']) {
				$agg['r2']++;
			}
			foreach ($f['contact_labels'] as $label) {
				if (isset($agg['contact_tags'][$label])) {
					$agg['contact_tags'][$label]++;
				}
			}
			foreach ($f['outcome_labels'] as $label) {
				if (isset($agg['outcomes'][$label])) {
					$agg['outcomes'][$label]++;
				}
			}
			if ($f['stopped']) {
				$reason = $f['stop_reason'] !== '' ? $f['stop_reason'] : 'Chưa ghi lý do';
				if (!isset($agg['stop_reasons'][$reason])) {
					$agg['stop_reasons'][$reason] = 0;
				}
				$agg['stop_reasons'][$reason]++;
			}
			$source = $lead['source'] !== '' ? $lead['source'] : 'Chưa ghi nguồn';
			$region = $lead['region'] !== '' ? $lead['region'] : 'Chưa ghi khu vực';
			$day = substr($lead['created'], 0, 10);
			$month = substr($lead['created'], 0, 7);
			self::bumpBucket($agg['by_source'], $source, $f);
			self::bumpBucket($agg['by_region'], $region, $f);
			self::bumpBucket($agg['by_month'], $month, $f);
			if (!isset($daily[$day])) {
				$daily[$day] = array('date' => $day, 'new' => 0, 'done' => 0, 'open' => 0, 'callback' => 0);
			}
			$daily[$day]['new']++;
			if ($f['processed']) {
				$daily[$day]['done']++;
			} else {
				$daily[$day]['open']++;
			}
			if ($f['callback']) {
				$daily[$day]['callback']++;
			}
		}
		krsort($daily);
		$dailyRows = array_values($daily);
		if (count($dailyRows) > 62) {
			$dailyRows = array_slice($dailyRows, 0, 62);
		}
		$agg['daily'] = $dailyRows;
		return $agg;
	}

	protected static function bumpBucket(array &$map, $key, array $flags) {
		if (!isset($map[$key])) {
			$map[$key] = array(
				'label' => $key,
				'received' => 0,
				'processed' => 0,
				'open' => 0,
				'good' => 0,
				'contacted' => 0,
				'potential' => 0,
				'interest' => 0,
				'deposit' => 0,
				'contract' => 0,
				'transfer' => 0,
				'straight' => 0,
			);
		}
		$map[$key]['received']++;
		if ($flags['processed']) {
			$map[$key]['processed']++;
		} else {
			$map[$key]['open']++;
		}
		if ($flags['good']) {
			$map[$key]['good']++;
		}
		if ($flags['contacted']) {
			$map[$key]['contacted']++;
		}
		if ($flags['potential']) {
			$map[$key]['potential']++;
		}
		if ($flags['interest']) {
			$map[$key]['interest']++;
		}
		if ($flags['deposit']) {
			$map[$key]['deposit']++;
		}
		if ($flags['contract']) {
			$map[$key]['contract']++;
		}
		if ($flags['transfer']) {
			$map[$key]['transfer']++;
		}
		if ($flags['straight']) {
			$map[$key]['straight']++;
		}
	}

	protected static function flags(array $tags, $source, $sheet) {
		$called = self::hasAny($tags, array('da_goi', 'da_tu_van', 'dang_tu_van', 'nq_da_goi', 'nq_da_goi_da_tu_van'));
		$missed = self::hasAny($tags, array('khong_nghe_may', 'chua_lien_he', 'nq_chua_lien_he'));
		$wrong = self::hasAny($tags, array('thue_bao', 'sai_so', 'sai_thong_tin', 'nq_thue_bao'));
		$callback = self::hasAny($tags, array('goi_lai', 'hen_goi_lai', 'goi_lai_sau', 'nq_goi_lai'));
		$potential = self::hasAny($tags, array('tiem_nang', 'nq_tiem_nang'));
		$interest = self::hasAny($tags, array('tham_khao', 'quan_tam', 'nq_quan_tam'));
		$deposit = self::hasAny($tags, array('da_ky_quy', 'nq_da_ky_quy'));
		$contract = self::hasAny($tags, array('da_ky_hop_dong', 'ky_hop_dong', 'hop_dong', 'nq_da_ky_hop_dong'));
		$stopped = self::hasAny($tags, array('dung_cham_soc', 'ngung_cham_soc', 'ngung_cskh', 'nq_ngung'));
		$transfer = self::hasAny($tags, array('mien_bac', 'mien_trung', 'chuyen_tdb', 'chuyen_sang_tdb', 'chuyen_mien', 'nq_chuyen'));
		$depositAbandoned = self::hasAny($tags, array('ky_quy_roi_bo', 'bo_ky_quy', 'ky_quy_bo'));
		$customer = $potential || $interest || $deposit || $contract;
		$contactWork = $called || $missed || $wrong || $callback || $customer || $stopped;
		$straight = $transfer && !$called && !$customer;
		$processed = $contactWork || $transfer || $stopped;
		$contacted = ($called || $customer) && !$straight;
		$good = $potential || $interest || $deposit || $contract;
		$r1 = ($missed || $wrong || $callback) && !$customer && !$contract;
		$r2 = ($potential || $interest) && !$deposit && !$contract;
		$contactLabels = array();
		if (!$processed) {
			$contactLabels[] = 'Mới tiếp nhận';
		}
		if ($called || $customer) {
			$contactLabels[] = 'Đã gọi/Đã tư vấn';
		}
		if ($missed) {
			$contactLabels[] = 'Chưa liên hệ được';
		}
		if ($wrong) {
			$contactLabels[] = 'Thuê bao/Sai số';
		}
		if ($callback) {
			$contactLabels[] = 'Gọi lại sau';
		}
		$outcomeLabels = array();
		if ($potential) {
			$outcomeLabels[] = 'Tiềm năng';
		}
		if ($interest) {
			$outcomeLabels[] = 'Quan tâm/Tham khảo';
		}
		if ($deposit) {
			$outcomeLabels[] = 'Đã ký quỹ';
		}
		if ($contract) {
			$outcomeLabels[] = 'Đã ký hợp đồng';
		}
		if ($stopped) {
			$outcomeLabels[] = 'Ngưng chăm sóc';
		}
		$blob = self::normalizeTag($source . ' ' . $sheet);
		return array(
			'processed' => $processed,
			'straight' => $straight,
			'contacted' => $contacted,
			'potential' => $potential,
			'interest' => $interest,
			'deposit' => $deposit,
			'contract' => $contract,
			'deposit_abandoned' => $depositAbandoned,
			'stopped' => $stopped,
			'outcome' => !empty($outcomeLabels),
			'callback' => $callback && !$customer && !$stopped,
			'good' => $good,
			'transfer' => $transfer,
			'ad' => self::containsAny($blob, array('facebook', 'landing', 'quang_cao', 'ads', 'website', 'web_site', 'messenger', 'zalo_oa')),
			'referral' => strpos($blob, 'gioi_thieu') !== false,
			'r1' => $r1,
			'r2' => $r2,
			'contact_labels' => $contactLabels,
			'outcome_labels' => $outcomeLabels,
			'stop_reason' => self::stopReason($tags),
		);
	}

	protected static function stopReason(array $tags) {
		$map = array(
			'Không đủ tài chính' => array('khong_du_tai_chinh'),
			'Đối thủ khảo giá' => array('doi_thu', 'khao_gia'),
			'Hết lượt liên hệ' => array('het_luot_lien_he'),
			'Hết lượt chăm sóc' => array('het_luot_cham_soc'),
			'Không có nhu cầu' => array('khong_co_nhu_cau', 'khong_nhu_cau'),
			'Khách từ chối' => array('khach_tu_choi', 'tu_choi'),
			'Đăng ký nhầm' => array('dang_ky_nham'),
			'Ký quỹ rồi bỏ' => array('ky_quy_roi_bo', 'bo_ky_quy', 'ky_quy_bo'),
		);
		foreach ($map as $label => $needles) {
			if (self::hasAny($tags, $needles)) {
				return $label;
			}
		}
		return '';
	}

	protected static function isFranchise(array $tags) {
		if (self::hasAny($tags, array(
			'nhuong_quyen', 'da_ky_quy', 'mien_bac', 'mien_trung', 'khong_du_tai_chinh',
			'chuyen_tdb', 'ky_quy',
		))) {
			return true;
		}
		foreach ($tags as $tag) {
			if (strpos($tag, 'nq_') === 0) {
				return true;
			}
		}
		return false;
	}

	protected static function hasAny(array $tags, array $needles) {
		foreach ($tags as $tag) {
			foreach ($needles as $needle) {
				if ($tag === $needle || strpos($tag, $needle) !== false) {
					return true;
				}
			}
		}
		return false;
	}

	protected static function containsAny($text, array $needles) {
		foreach ($needles as $needle) {
			if ($needle !== '' && strpos($text, $needle) !== false) {
				return true;
			}
		}
		return false;
	}

	protected static function rateRows(array $agg) {
		$received = (int) $agg['received'];
		$contactBase = max(0, $received - (int) $agg['straight']);
		$pending = 'Chưa có dữ liệu ngày trên hồ sơ';
		return array(
			self::rate('Tỷ lệ xử lý', (int) $agg['processed'], $received, 'Đã rời Mới tiếp nhận hoặc đã chuyển, chia cho hồ sơ tiếp nhận'),
			self::rate('Tỷ lệ liên hệ được', (int) $agg['contacted'], $contactBase, 'Đã gọi hoặc đã có tag khách hàng, trừ hồ sơ chuyển thẳng'),
			self::rate('Tỷ lệ Tiềm năng', (int) $agg['potential'], (int) $agg['contacted'], 'Tag Tiềm năng chia cho hồ sơ liên hệ được'),
			self::rate('Tỷ lệ Quan tâm/Tham khảo', (int) $agg['interest'], (int) $agg['contacted'], 'Tag Quan tâm/Tham khảo chia cho hồ sơ liên hệ được'),
			array('label' => 'Tỷ lệ hẹn gặp', 'value' => $pending, 'hint' => 'Cần trường Ngày hẹn gặp'),
			array('label' => 'Tỷ lệ đã gặp', 'value' => $pending, 'hint' => 'Cần trường Đã gặp và Ngày hẹn gặp'),
			array('label' => 'Tỷ lệ ký quỹ', 'value' => $pending, 'hint' => 'Cần Ngày ký quỹ xác nhận và Đã gặp'),
			array('label' => 'Tỷ lệ ký hợp đồng', 'value' => $pending, 'hint' => 'Cần Ngày ký đủ hai bên và Ngày ký quỹ xác nhận'),
			array('label' => 'Liên hệ lần đầu trong 30 phút', 'value' => 'Chưa có thời điểm liên hệ lần đầu', 'hint' => 'Hồ sơ mở lại sẽ tính riêng khi có thời điểm mở lại'),
			array('label' => 'Thời gian giữa các bước', 'value' => $pending, 'hint' => 'Tiếp nhận, hẹn gặp, ký quỹ, ký hợp đồng'),
			array('label' => 'Hồ sơ quá hạn chưa xử lý', 'value' => 'Chưa gắn mốc cảnh báo', 'hint' => 'Chờ mốc mục 3.6, không tính hồ sơ đã chuyển'),
		);
	}

	protected static function countRows(array $agg) {
		return array(
			array('label' => 'Hồ sơ tiếp nhận', 'value' => (string) $agg['received']),
			array('label' => 'Số ký quỹ', 'value' => (string) $agg['deposit']),
			array('label' => 'Số ký quỹ không hoàn', 'value' => (string) $agg['deposit_abandoned'], 'hint' => 'Tag lý do Ký quỹ rồi bỏ'),
			array('label' => 'Số hợp đồng', 'value' => (string) $agg['contract']),
		);
	}

	protected static function dropoffRows(array $agg) {
		return array(
			array('label' => 'R1', 'value' => (string) $agg['r1'], 'hint' => 'Đứng ở chưa liên hệ được, thuê bao hoặc gọi lại, chưa sang tag khách hàng'),
			array('label' => 'R2', 'value' => (string) $agg['r2'], 'hint' => 'Đứng ở Tiềm năng hoặc Quan tâm/Tham khảo, chưa ký quỹ'),
			array('label' => 'R3', 'value' => 'Chưa có ngày hẹn gặp', 'hint' => 'Điểm rơi sau hẹn gặp cần trường ngày'),
		);
	}

	protected static function rate($label, $num, $den, $hint) {
		$den = (int) $den;
		$num = (int) $num;
		if ($den <= 0) {
			$value = '0/0';
		} else {
			$value = $num . '/' . $den . ' · ' . (int) round(100 * $num / $den) . '%';
		}
		return array('label' => $label, 'value' => $value, 'hint' => $hint);
	}

	protected static function shareRows(array $counts, $den) {
		$rows = array();
		$den = (int) $den;
		foreach ($counts as $label => $count) {
			$count = (int) $count;
			$share = $den > 0 ? ((int) round(100 * $count / $den) . '%') : '0%';
			$rows[] = array('label' => $label, 'count' => $count, 'share' => $share);
		}
		return $rows;
	}

	protected static function sourceRows(array $buckets) {
		$rows = array();
		foreach ($buckets as $bucket) {
			$rows[] = array(
				'label' => $bucket['label'],
				'received' => $bucket['received'],
				'processed' => $bucket['processed'],
				'open' => $bucket['open'],
				'good' => self::pair($bucket['good'], $bucket['received']),
				'contacted' => self::pair($bucket['contacted'], max(0, $bucket['received'] - (int) $bucket['straight'])),
				'potential' => self::pair($bucket['potential'], $bucket['contacted']),
				'interest' => self::pair($bucket['interest'], $bucket['contacted']),
				'deposit' => (string) $bucket['deposit'],
				'contract' => (string) $bucket['contract'],
			);
		}
		usort($rows, function ($a, $b) {
			return $b['received'] - $a['received'];
		});
		return $rows;
	}

	protected static function regionRows(array $buckets) {
		$rows = array();
		foreach ($buckets as $bucket) {
			$rows[] = array(
				'label' => $bucket['label'],
				'received' => $bucket['received'],
				'contacted' => self::pair($bucket['contacted'], $bucket['received']),
				'potential' => self::pair($bucket['potential'], $bucket['contacted']),
				'deposit' => (string) $bucket['deposit'],
				'contract' => (string) $bucket['contract'],
				'transfer' => (string) $bucket['transfer'],
			);
		}
		usort($rows, function ($a, $b) {
			return $b['received'] - $a['received'];
		});
		return $rows;
	}

	protected static function referralRows(array $agg) {
		return array(
			array('label' => 'Hồ sơ nguồn Giới thiệu', 'value' => (string) $agg['referral']),
			array('label' => 'Hợp đồng từ Giới thiệu', 'value' => (string) $agg['referral_contract']),
			array('label' => 'Theo từng người giới thiệu', 'value' => 'Chưa có tên người giới thiệu trên hồ sơ', 'hint' => 'Phục vụ tính hoa hồng khi có trường này'),
		);
	}

	protected static function monthRows(PearDatabase $db, array $buckets) {
		$spend = self::spendByMonth($db);
		$rows = array();
		foreach ($buckets as $month => $bucket) {
			$cost = isset($spend[$month]) ? $spend[$month] : 0;
			$rows[] = array(
				'label' => $month,
				'received' => $bucket['received'],
				'processed' => $bucket['processed'],
				'good' => self::pair($bucket['good'], $bucket['received']),
				'deposit' => (string) $bucket['deposit'],
				'contract' => (string) $bucket['contract'],
				'spend' => self::money($cost),
			);
		}
		usort($rows, function ($a, $b) {
			return strcmp($b['label'], $a['label']);
		});
		return $rows;
	}

	protected static function costRows(PearDatabase $db, $from, $to, array $agg) {
		$spend = self::spendBetween($db, $from, $to);
		$days = self::dayCount($from, $to);
		$ad = (int) $agg['ad'];
		$deposit = (int) $agg['deposit'];
		$contract = (int) $agg['contract'];
		return array(
			array('label' => 'Hồ sơ từ quảng cáo', 'value' => (string) $ad, 'hint' => 'Nguồn Facebook, landing, website, Messenger hoặc Zalo OA'),
			array('label' => 'Hồ sơ quảng cáo mỗi ngày', 'value' => $days > 0 ? (string) round($ad / $days, 1) : '0'),
			array('label' => 'Chi phí quảng cáo nhượng quyền', 'value' => self::money($spend), 'hint' => 'Số Marketing nhập ở tab Nhượng quyền'),
			array('label' => 'Chi phí mỗi hồ sơ quảng cáo', 'value' => $ad > 0 ? self::money($spend / $ad) : 'Chưa có hồ sơ quảng cáo'),
			array('label' => 'Chi phí mỗi hồ sơ đủ tài chính', 'value' => 'Chưa có ngưỡng mức tài chính', 'hint' => 'Ban điều hành chưa chốt ngưỡng'),
			array('label' => 'Chi phí mỗi ký quỹ', 'value' => $deposit > 0 ? self::money($spend / $deposit) : 'Chưa có ký quỹ'),
			array('label' => 'Chi phí mỗi hợp đồng', 'value' => $contract > 0 ? self::money($spend / $contract) : 'Chưa có hợp đồng'),
			array('label' => 'Hồ sơ quảng cáo trên 1 hợp đồng', 'value' => $contract > 0 ? (string) round($ad / $contract, 1) : 'Chưa có hợp đồng'),
		);
	}

	protected static function spendBetween(PearDatabase $db, $from, $to) {
		$rs = $db->pquery(
			"SELECT COALESCE(SUM(amount), 0) AS c
			 FROM vtiger_mk_ad_spend
			 WHERE campaign = ? AND spend_date >= ? AND spend_date <= ?",
			array('franchise', substr($from, 0, 10), substr($to, 0, 10))
		);
		if (!$rs) {
			return 0;
		}
		return (float) $db->query_result($rs, 0, 'c');
	}

	protected static function spendByMonth(PearDatabase $db) {
		$map = array();
		$rs = $db->pquery(
			"SELECT spend_date, amount FROM vtiger_mk_ad_spend WHERE campaign = ?",
			array('franchise')
		);
		while ($rs && ($row = $db->fetchByAssoc($rs))) {
			$month = substr((string) $row['spend_date'], 0, 7);
			if ($month === '') {
				continue;
			}
			if (!isset($map[$month])) {
				$map[$month] = 0;
			}
			$map[$month] += (float) $row['amount'];
		}
		return $map;
	}

	protected static function dayCount($from, $to) {
		$start = strtotime(substr($from, 0, 10));
		$end = strtotime(substr($to, 0, 10));
		if (!$start || !$end || $end < $start) {
			return 1;
		}
		return (int) floor(($end - $start) / 86400) + 1;
	}

	protected static function pair($num, $den) {
		$den = (int) $den;
		$num = (int) $num;
		if ($den <= 0) {
			return '0/0';
		}
		return $num . '/' . $den . ' · ' . (int) round(100 * $num / $den) . '%';
	}

	protected static function money($amount) {
		return number_format((float) $amount, 0, ',', '.') . ' đ';
	}

	protected static function notes() {
		return array(
			'Chỉ tính hồ sơ mang tag nhượng quyền hoặc tag NQ.',
			'Tỷ lệ dùng tag hiện tại. Hồ sơ đã gỡ tag cũ sẽ không còn trong tử số của bước đó.',
			'Hồ sơ chuyển thẳng không tính vào mẫu số của tỷ lệ liên hệ được.',
			'Mức tài chính và các mốc ngày chưa có trên hồ sơ nên những tỷ lệ đó để trống.',
		);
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
