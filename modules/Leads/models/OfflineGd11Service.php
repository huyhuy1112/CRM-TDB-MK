<?php
/*+***********************************************************************************
 * Giai đoạn 1.1 — lớp offline miễn phí.
 * Tag Offline — [trạng thái] + 4 bộ đếm R1–R4 (không trùng Last Touch goi_lan_*).
 * Last Touch vẫn là nhật ký gọi; service này gắn trạng thái Offline / điểm rơi.
 *************************************************************************************/

class Leads_OfflineGd11Service {

	const STATUS_HEN_GOI_LAI = 'offline_hen_goi_lai';
	const STATUS_KHONG_NGHE_MAY = 'offline_khong_nghe_may';
	const STATUS_SAI_THONG_TIN = 'offline_sai_thong_tin';
	const STATUS_CHUYEN_CT = 'offline_chuyen_chuong_trinh';
	const STATUS_CHUA_XN_LICH = 'offline_chua_xac_nhan_lich';
	const STATUS_DA_XN_LICH = 'offline_da_xac_nhan_lich';
	const STATUS_HEN_LICH_LAI = 'offline_hen_lich_lai';
	const STATUS_KHONG_THAM_GIA = 'offline_khong_tham_gia';
	const STATUS_DA_THAM_GIA = 'offline_da_tham_gia';
	const STATUS_NGUNG_CSKH = 'offline_ngung_cskh';
	const STATUS_NGUNG_CSKH_TAM = 'offline_ngung_cskh_tam';

	const STATUS_TAGS = array(
		self::STATUS_HEN_GOI_LAI,
		self::STATUS_KHONG_NGHE_MAY,
		self::STATUS_SAI_THONG_TIN,
		self::STATUS_CHUYEN_CT,
		self::STATUS_CHUA_XN_LICH,
		self::STATUS_DA_XN_LICH,
		self::STATUS_HEN_LICH_LAI,
		self::STATUS_KHONG_THAM_GIA,
		self::STATUS_DA_THAM_GIA,
		self::STATUS_NGUNG_CSKH,
		self::STATUS_NGUNG_CSKH_TAM,
	);

	const R1_TAGS = array(
		self::STATUS_HEN_GOI_LAI,
		self::STATUS_KHONG_NGHE_MAY,
		self::STATUS_SAI_THONG_TIN,
	);

	/** Fallback nếu chưa đọc được settings công ty. */
	const COUNTER_MAX = 3;

	/** Rank bước Offline: R1 liên hệ → R2 lịch → R3 lớp → R4 chuyển CT. */
	const STEP_R1 = 1;
	const STEP_R2 = 2;
	const STEP_R3 = 3;
	const STEP_R4 = 4;

	/**
	 * Số lần tối đa theo giai đoạn (admin: Cài đặt → Quản lý thông báo).
	 * @param string $stage r1|r2|r3|r4
	 * @return int
	 */
	public static function counterMaxFor($stage = 'r1') {
		try {
			require_once 'modules/Vtiger/models/R1ReminderSettings.php';
			return Vtiger_R1ReminderSettings::getMaxAttempts($stage);
		} catch (Exception $e) {
			return self::COUNTER_MAX;
		}
	}

	/**
	 * Map action/status → bước. 0 = thoát (Ngưng CSKH) — luôn cho phép.
	 * @param string $actionOrStatus
	 * @return int
	 */
	public static function stepRankOf($actionOrStatus) {
		$key = strtolower(trim((string) $actionOrStatus));
		$map = array(
			'hen_goi_lai' => self::STEP_R1,
			self::STATUS_HEN_GOI_LAI => self::STEP_R1,
			'khong_nghe_may' => self::STEP_R1,
			self::STATUS_KHONG_NGHE_MAY => self::STEP_R1,
			'sai_thong_tin' => self::STEP_R1,
			self::STATUS_SAI_THONG_TIN => self::STEP_R1,
			'chua_xac_nhan_lich' => self::STEP_R2,
			'khong_chot_lich' => self::STEP_R2,
			self::STATUS_CHUA_XN_LICH => self::STEP_R2,
			'da_xac_nhan_lich' => self::STEP_R2,
			self::STATUS_DA_XN_LICH => self::STEP_R2,
			'hen_lich_lai' => self::STEP_R2,
			self::STATUS_HEN_LICH_LAI => self::STEP_R2,
			'khong_tham_gia' => self::STEP_R3,
			self::STATUS_KHONG_THAM_GIA => self::STEP_R3,
			'da_tham_gia' => self::STEP_R3,
			self::STATUS_DA_THAM_GIA => self::STEP_R3,
			self::STATUS_NGUNG_CSKH_TAM => self::STEP_R3,
			'chuyen_chuong_trinh' => self::STEP_R4,
			self::STATUS_CHUYEN_CT => self::STEP_R4,
			'ngung_cskh' => 0,
			self::STATUS_NGUNG_CSKH => 0,
		);
		return isset($map[$key]) ? (int) $map[$key] : 0;
	}

	/**
	 * Bước cao nhất đã tới (theo status + bộ đếm R1–R4).
	 * @param array $row bace_lead_profile fields
	 * @return int
	 */
	public static function highestReachedStepFromRow(array $row) {
		$status = isset($row['offline_status']) ? trim((string) $row['offline_status']) : '';
		$rank = self::stepRankOf($status);
		$r1 = 0;
		$r1 += isset($row['offline_r1_hen_goi']) ? (int) $row['offline_r1_hen_goi'] : 0;
		$r1 += isset($row['offline_r1_khong_nghe']) ? (int) $row['offline_r1_khong_nghe'] : 0;
		$r1 += isset($row['offline_r1_sai_tt']) ? (int) $row['offline_r1_sai_tt'] : 0;
		if ($r1 <= 0 && !empty($row['offline_r1_contact'])) {
			$r1 = (int) $row['offline_r1_contact'];
		}
		if ($r1 > 0) {
			$rank = max($rank, self::STEP_R1);
		}
		if (!empty($row['offline_r2_schedule']) && (int) $row['offline_r2_schedule'] > 0) {
			$rank = max($rank, self::STEP_R2);
		}
		if (!empty($row['offline_r3_class']) && (int) $row['offline_r3_class'] > 0) {
			$rank = max($rank, self::STEP_R3);
		}
		if (!empty($row['offline_r4_transfer']) && (int) $row['offline_r4_transfer'] > 0) {
			$rank = max($rank, self::STEP_R4);
		}
		return (int) $rank;
	}

	/**
	 * Cho phép xếp lịch lại sau no-show / điểm danh (R3 → R2).
	 */
	public static function isRescheduleException($prevStatus, $action) {
		$prev = strtolower(trim((string) $prevStatus));
		$act = strtolower(trim((string) $action));
		$from = array(
			self::STATUS_KHONG_THAM_GIA,
			self::STATUS_DA_THAM_GIA,
			self::STATUS_NGUNG_CSKH_TAM,
		);
		$to = array('hen_lich_lai', 'da_xac_nhan_lich', self::STATUS_HEN_LICH_LAI, self::STATUS_DA_XN_LICH);
		return in_array($prev, $from, true) && in_array($act, $to, true);
	}

	/**
	 * @return array{allowed:bool,error?:string,highest:int,target:int}
	 */
	public static function canApplyStepAction($prevStatus, $action, array $row = array()) {
		$action = strtolower(trim((string) $action));
		$target = self::stepRankOf($action);
		if ($target === 0 && ($action === 'ngung_cskh' || $action === self::STATUS_NGUNG_CSKH)) {
			return array('allowed' => true, 'highest' => self::highestReachedStepFromRow($row), 'target' => 0);
		}
		$rowWithStatus = $row;
		if (!isset($rowWithStatus['offline_status']) || $rowWithStatus['offline_status'] === '') {
			$rowWithStatus['offline_status'] = $prevStatus;
		}
		$highest = self::highestReachedStepFromRow($rowWithStatus);
		if ($target > 0 && $target < $highest && !self::isRescheduleException($prevStatus, $action)) {
			$names = array(
				1 => 'R1 (Hẹn gọi / Không nghe / Sai TT)',
				2 => 'R2 (Lịch học)',
				3 => 'R3 (Lớp / điểm danh)',
				4 => 'R4 (Chuyển CT)',
			);
			$hi = isset($names[$highest]) ? $names[$highest] : ('bước ' . $highest);
			$tg = isset($names[$target]) ? $names[$target] : ('bước ' . $target);
			return array(
				'allowed' => false,
				'error' => 'Đã ở ' . $hi . ' — không được bấm điểm hẹn ' . $tg . ' (bước trước).',
				'highest' => $highest,
				'target' => $target,
			);
		}
		return array('allowed' => true, 'highest' => $highest, 'target' => $target);
	}

	public static function statusLabels() {
		return array(
			self::STATUS_HEN_GOI_LAI => 'Hẹn gọi lại',
			self::STATUS_KHONG_NGHE_MAY => 'Không nghe máy',
			self::STATUS_SAI_THONG_TIN => 'Sai thông tin',
			self::STATUS_CHUYEN_CT => 'Chuyển chương trình',
			self::STATUS_CHUA_XN_LICH => 'Không chốt được lịch học',
			self::STATUS_DA_XN_LICH => 'Đã xác nhận lịch',
			self::STATUS_HEN_LICH_LAI => 'Hẹn lịch lại',
			self::STATUS_KHONG_THAM_GIA => 'Đã xếp lớp nhưng không có mặt',
			self::STATUS_DA_THAM_GIA => 'Đã tham gia',
			self::STATUS_NGUNG_CSKH => 'Ngưng chăm sóc',
			self::STATUS_NGUNG_CSKH_TAM => 'Dừng CSKH tạm thời',
		);
	}

	public static function installSchema(PearDatabase $adb = null) {
		static $done = false;
		if ($done) {
			return;
		}
		require_once 'modules/Leads/models/ModernService.php';
		if (!$adb) {
			$adb = PearDatabase::getInstance();
		}
		$prof = $adb->pquery("SHOW TABLES LIKE 'bace_lead_profile'", array());
		if (!$prof || $adb->num_rows($prof) < 1) {
			return;
		}
		// Always ensure unread col (warm mark may skip older installSchema body).
		$colUnread = $adb->pquery("SHOW COLUMNS FROM bace_lead_profile LIKE 'zalo_oa_unread'", array());
		if (!$colUnread || $adb->num_rows($colUnread) < 1) {
			$adb->pquery(
				"ALTER TABLE bace_lead_profile ADD COLUMN zalo_oa_unread TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
				array()
			);
		}
		// Always ensure callback col (warm mark may skip older installSchema body).
		$colCb = $adb->pquery("SHOW COLUMNS FROM bace_lead_profile LIKE 'offline_callback_at'", array());
		if (!$colCb || $adb->num_rows($colCb) < 1) {
			$adb->pquery(
				"ALTER TABLE bace_lead_profile ADD COLUMN offline_callback_at DATETIME NULL",
				array()
			);
		}
		if (Leads_ModernService::schemaWarm('offline_gd11_cols1')) {
			$done = true;
			return;
		}
		$cols = array(
			'offline_status' => "VARCHAR(48) DEFAULT NULL",
			'offline_r1_contact' => "TINYINT(1) NOT NULL DEFAULT 0",
			// R1 trần kép: 3 lượt / tag (Hẹn gọi · Không nghe · Sai TT), tối đa 9.
			'offline_r1_hen_goi' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r1_khong_nghe' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r1_sai_tt' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r2_schedule' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r3_class' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r4_transfer' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_preclass_confirm' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_class_date' => "DATE DEFAULT NULL",
			'offline_checked_in_at' => "DATETIME NULL",
			'offline_post_noshow_miss' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_class_code' => "VARCHAR(16) DEFAULT NULL",
			'offline_classes_json' => "TEXT DEFAULT NULL",
			// Giờ hẹn gọi lại (sale chọn trong chuông / modal chăm sóc) — DATETIME.
			'offline_callback_at' => "DATETIME NULL",
			'offline_oa_scanned_at' => "DATETIME NULL",
			'offline_oa_scan_note' => "VARCHAR(255) DEFAULT NULL",
			// Contacts list — badge tin nhắn Zalo OA chưa đọc (UI hiển thị tối đa 3).
			'zalo_oa_unread' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
		);
		foreach ($cols as $name => $def) {
			$res = $adb->pquery("SHOW COLUMNS FROM bace_lead_profile LIKE ?", array($name));
			if (!$res || $adb->num_rows($res) < 1) {
				$adb->pquery("ALTER TABLE bace_lead_profile ADD COLUMN {$name} {$def}", array());
			}
		}
		Leads_ModernService::markSchemaWarm('offline_gd11_cols1');
		$done = true;
	}

	/**
	 * Lead thuộc luồng Offline 1.1 (Sheet / sản phẩm offline / đã có offline_status).
	 */
	public static function isOfflineLead(array $leadOrRow, array $tags = array()) {
		if (!empty($leadOrRow['sheet_source'])) {
			return true;
		}
		$status = isset($leadOrRow['offline_status']) ? trim((string) $leadOrRow['offline_status']) : '';
		if ($status !== '') {
			return true;
		}
		if (empty($tags) && isset($leadOrRow['tags']) && is_array($leadOrRow['tags'])) {
			$tags = $leadOrRow['tags'];
		}
		foreach ($tags as $tag) {
			$t = strtolower(trim((string) $tag));
			if ($t === 'mien_phi_offline' || strpos($t, 'offline_') === 0) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sheet ingest — gắn sản phẩm Offline.
	 */
	public static function ensureProgramTag(array $tags) {
		$out = array();
		$has = false;
		foreach ($tags as $tag) {
			$t = strtolower(trim((string) $tag));
			if ($t === '') {
				continue;
			}
			$out[] = $tag;
			if ($t === 'mien_phi_offline') {
				$has = true;
			}
		}
		if (!$has) {
			$out[] = 'mien_phi_offline';
		}
		return array_values(array_unique($out));
	}

	/**
	 * Gắn đúng 1 tag trạng thái Offline (+ giữ mien_phi_offline / khác).
	 */
	public static function applyStatus($leadId, $statusTag, $userId = null, $actionKey = null) {
		$leadId = (int) $leadId;
		$statusTag = strtolower(trim((string) $statusTag));
		if ($leadId <= 0 || !in_array($statusTag, self::STATUS_TAGS, true)) {
			return false;
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$now = date('Y-m-d H:i:s');
		$prev = '';
		$pr = $adb->pquery('SELECT offline_status FROM bace_lead_profile WHERE leadid = ?', array($leadId));
		if ($pr && $adb->num_rows($pr) > 0) {
			$prev = strtolower(trim((string) $adb->query_result($pr, 0, 'offline_status')));
		}
		$adb->pquery(
			"UPDATE bace_lead_profile SET offline_status = ?, modified_at = ? WHERE leadid = ?",
			array($statusTag, $now, $leadId)
		);
		$attachTag = $statusTag;
		$actionKey = $actionKey !== null ? strtolower(trim((string) $actionKey)) : '';
		if ($actionKey === '' && $statusTag === self::STATUS_NGUNG_CSKH) {
			$actionKey = 'ngung_cskh';
		}
		try {
			require_once 'modules/Vtiger/models/CareTagMap.php';
			if ($actionKey !== '') {
				$attachTag = Vtiger_CareTagMap::resolve('Leads', $actionKey, $statusTag);
			}
		} catch (Exception $e) {
			$attachTag = $statusTag;
		}
		self::syncStatusTags($leadId, $attachTag, $userId);
		try {
			require_once 'modules/Leads/models/ModernService.php';
			if ($statusTag === self::STATUS_NGUNG_CSKH) {
				Leads_ModernService::stampNgungCskhAt($leadId, $now);
			} elseif ($prev === self::STATUS_NGUNG_CSKH && $statusTag !== self::STATUS_NGUNG_CSKH) {
				Leads_ModernService::clearNgungCskhAt($leadId);
			}
		} catch (Exception $e) {
			// best-effort
		}
		return true;
	}

	/**
	 * @param string $counter r2|r3|r4 (R1 dùng bumpR1ForTag)
	 * @return array{count:int,stopped:bool}
	 */
	public static function bumpCounter($leadId, $counter) {
		$leadId = (int) $leadId;
		$map = array(
			'r2' => 'offline_r2_schedule',
			'r3' => 'offline_r3_class',
			'r4' => 'offline_r4_transfer',
		);
		$col = isset($map[$counter]) ? $map[$counter] : '';
		if ($leadId <= 0 || $col === '') {
			return array('count' => 0, 'stopped' => false);
		}
		self::installSchema();
		$max = self::counterMaxFor($counter);
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery("SELECT {$col} AS c FROM bace_lead_profile WHERE leadid = ?", array($leadId));
		$cur = ($res && $adb->num_rows($res) > 0) ? (int) $adb->query_result($res, 0, 'c') : 0;
		$next = min($max, $cur + 1);
		$adb->pquery(
			"UPDATE bace_lead_profile SET {$col} = ?, modified_at = ? WHERE leadid = ?",
			array($next, date('Y-m-d H:i:s'), $leadId)
		);
		return array('count' => $next, 'stopped' => $next >= $max);
	}

	/**
	 * R1 trần kép: mỗi tag 3 lượt; đổi tag đếm theo cột riêng; hết cả 3 tag → Ngưng.
	 * @return array{count:int,stopped:bool,tag_exhausted:bool,sum:int,per_tag:array}
	 */
	public static function bumpR1ForTag($leadId, $statusTag) {
		$leadId = (int) $leadId;
		$statusTag = strtolower(trim((string) $statusTag));
		$colMap = array(
			self::STATUS_HEN_GOI_LAI => 'offline_r1_hen_goi',
			self::STATUS_KHONG_NGHE_MAY => 'offline_r1_khong_nghe',
			self::STATUS_SAI_THONG_TIN => 'offline_r1_sai_tt',
		);
		if ($leadId <= 0 || !isset($colMap[$statusTag])) {
			return array('count' => 0, 'stopped' => false, 'tag_exhausted' => false, 'sum' => 0, 'per_tag' => array());
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT offline_r1_hen_goi AS h, offline_r1_khong_nghe AS k, offline_r1_sai_tt AS s
			 FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		$h = ($res && $adb->num_rows($res) > 0) ? (int) $adb->query_result($res, 0, 'h') : 0;
		$k = ($res && $adb->num_rows($res) > 0) ? (int) $adb->query_result($res, 0, 'k') : 0;
		$s = ($res && $adb->num_rows($res) > 0) ? (int) $adb->query_result($res, 0, 's') : 0;
		$per = array(
			self::STATUS_HEN_GOI_LAI => $h,
			self::STATUS_KHONG_NGHE_MAY => $k,
			self::STATUS_SAI_THONG_TIN => $s,
		);
		$col = $colMap[$statusTag];
		$cur = $per[$statusTag];
		$max = self::counterMaxFor('r1');
		if ($cur >= $max) {
			$allDone = ($h >= $max && $k >= $max && $s >= $max);
			return array(
				'count' => $cur,
				'stopped' => $allDone,
				'tag_exhausted' => true,
				'sum' => $h + $k + $s,
				'per_tag' => $per,
			);
		}
		$next = $cur + 1;
		$per[$statusTag] = $next;
		$sum = $per[self::STATUS_HEN_GOI_LAI] + $per[self::STATUS_KHONG_NGHE_MAY] + $per[self::STATUS_SAI_THONG_TIN];
		$adb->pquery(
			"UPDATE bace_lead_profile SET {$col} = ?, offline_r1_contact = ?, modified_at = ? WHERE leadid = ?",
			array($next, $sum, date('Y-m-d H:i:s'), $leadId)
		);
		$stopped = (
			$per[self::STATUS_HEN_GOI_LAI] >= $max
			&& $per[self::STATUS_KHONG_NGHE_MAY] >= $max
			&& $per[self::STATUS_SAI_THONG_TIN] >= $max
		);
		return array(
			'count' => $next,
			'stopped' => $stopped,
			'tag_exhausted' => false,
			'sum' => $sum,
			'per_tag' => $per,
		);
	}

	/**
	 * Last Touch — Không nghe máy trên lead Offline → R1.
	 * Calendar nhắc gọi đã do LastTouch tạo — không nhân đôi ở đây.
	 */
	public static function onLastTouchMissed($leadId, $userId = null) {
		$leadId = (int) $leadId;
		if ($leadId <= 0 || !self::leadIsOffline($leadId)) {
			return null;
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SELECT offline_status FROM bace_lead_profile WHERE leadid = ?', array($leadId));
		$cur = ($res && $adb->num_rows($res) > 0)
			? trim((string) $adb->query_result($res, 0, 'offline_status')) : '';

		// Đã XN lịch / Hẹn lại / Không tham gia: gọi không bắt máy 3 lần → Dừng CSKH tạm.
		$postNoshowStates = array(
			self::STATUS_KHONG_THAM_GIA,
			self::STATUS_HEN_LICH_LAI,
			self::STATUS_DA_XN_LICH,
		);
		if (in_array($cur, $postNoshowStates, true)) {
			return self::onPostNoshowCallMissed($leadId, $userId);
		}

		// Điểm danh / ngưng: không đụng R1 từ Opp Last Touch.
		$skipR1 = array(
			self::STATUS_DA_THAM_GIA,
			self::STATUS_NGUNG_CSKH,
			self::STATUS_NGUNG_CSKH_TAM,
			self::STATUS_CHUYEN_CT,
		);
		if (in_array($cur, $skipR1, true)) {
			return array(
				'status' => $cur,
				'skipped_r1' => true,
				'drop' => '',
			);
		}

		$bump = self::bumpR1ForTag($leadId, self::STATUS_KHONG_NGHE_MAY);
		if (!empty($bump['stopped'])) {
			self::applyStatus($leadId, self::STATUS_NGUNG_CSKH, $userId);
			self::setNextActionHint($leadId, self::STATUS_NGUNG_CSKH);
			return array(
				'status' => self::STATUS_NGUNG_CSKH,
				'r1' => $bump['count'],
				'r1_sum' => $bump['sum'],
				'drop' => 'R1',
			);
		}
		if (!empty($bump['tag_exhausted'])) {
			self::setNextActionHint($leadId, self::STATUS_KHONG_NGHE_MAY);
			return array(
				'status' => self::STATUS_KHONG_NGHE_MAY,
				'r1' => $bump['count'],
				'r1_sum' => $bump['sum'],
				'drop' => '',
				'tag_exhausted' => true,
			);
		}
		self::applyStatus($leadId, self::STATUS_KHONG_NGHE_MAY, $userId);
		self::setNextActionHint($leadId, self::STATUS_KHONG_NGHE_MAY);
		return array(
			'status' => self::STATUS_KHONG_NGHE_MAY,
			'r1' => $bump['count'],
			'r1_sum' => $bump['sum'],
			'drop' => '',
		);
	}

	/**
	 * Trạng thái được đếm “Không gọi được” (3 lần → Dừng CSKH tạm).
	 */
	public static function unreachableCallStatuses() {
		return array(
			self::STATUS_KHONG_THAM_GIA,
			self::STATUS_HEN_LICH_LAI,
			self::STATUS_DA_XN_LICH,
		);
	}

	/**
	 * Sau XN lịch / no-show: mỗi lần Không gọi được +1; đủ 3 → Dừng CSKH tạm thời và reset R3.
	 */
	public static function onPostNoshowCallMissed($leadId, $userId = null) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Thiếu lead');
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT offline_post_noshow_miss AS m, offline_status AS st FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		$curMiss = ($res && $adb->num_rows($res) > 0) ? (int) $adb->query_result($res, 0, 'm') : 0;
		$curStatus = ($res && $adb->num_rows($res) > 0)
			? trim((string) $adb->query_result($res, 0, 'st')) : '';
		if ($curStatus === '' || !in_array($curStatus, self::unreachableCallStatuses(), true)) {
			return array(
				'success' => false,
				'error' => 'Chỉ đếm “Không gọi được” khi Đã XN lịch / Hẹn lịch lại / Không tham gia.',
				'status' => $curStatus,
				'post_noshow_miss' => $curMiss,
			);
		}
		$max = self::counterMaxFor('r3');
		$next = min($max, $curMiss + 1);
		$adb->pquery(
			'UPDATE bace_lead_profile SET offline_post_noshow_miss = ?, modified_at = ? WHERE leadid = ?',
			array($next, date('Y-m-d H:i:s'), $leadId)
		);
		if ($next >= $max) {
			self::resetAttendanceCycleCounters($leadId);
			self::applyStatus($leadId, self::STATUS_NGUNG_CSKH_TAM, $userId);
			self::setNextActionHint($leadId, self::STATUS_NGUNG_CSKH_TAM);
			self::syncOfflineStatusToPotential($leadId, self::STATUS_NGUNG_CSKH_TAM, $userId);
			return array(
				'success' => true,
				'status' => self::STATUS_NGUNG_CSKH_TAM,
				'status_label' => 'Dừng CSKH tạm thời',
				'post_noshow_miss' => $next,
				'drop' => 'POST_NOSHOW_MISS',
				'cycle_reset' => true,
				'can_unreachable' => false,
				'message' => 'Không gọi được ' . $max . ' lần → Dừng CSKH tạm thời. Được đặt lịch lại theo cấu hình R3.',
			);
		}
		self::setNextActionHint($leadId, $curStatus !== '' ? $curStatus : self::STATUS_KHONG_THAM_GIA);
		$labels = self::statusLabels();
		return array(
			'success' => true,
			'status' => $curStatus,
			'status_label' => isset($labels[$curStatus]) ? $labels[$curStatus] : $curStatus,
			'post_noshow_miss' => $next,
			'drop' => '',
			'can_unreachable' => true,
			'message' => 'Không gọi được · ' . $next . '/3',
		);
	}

	/**
	 * Opp drawer — nút “Không gọi được”: đếm miss (+ ghi Last Touch nếu còn slot).
	 */
	public static function markUnreachableFromPotential($potentialId, $userId = null) {
		global $current_user;
		$potentialId = (int) $potentialId;
		if ($potentialId <= 0) {
			return array('success' => false, 'error' => 'Thiếu opportunity id');
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		require_once 'modules/Leads/models/ConvertService.php';
		$leadId = (int) Leads_ConvertService::getLinkedLeadIdByPotential($potentialId);
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Opp chưa gắn Lead Offline');
		}
		if (!self::leadIsOffline($leadId)) {
			return array('success' => false, 'error' => 'Lead không phải Offline');
		}

		$offline = self::onPostNoshowCallMissed($leadId, $userId);
		if (empty($offline['success'])) {
			return $offline;
		}

		$lastTouch = null;
		try {
			require_once 'modules/Potentials/models/LastTouchCallService.php';
			$summary = Potentials_LastTouchCallService::getSummary($potentialId);
			if (!empty($summary['can_add'])) {
				// Ghi log hiển thị; skip hook offline (đã đếm ở trên).
				$lastTouch = Potentials_LastTouchCallService::logCall(
					$potentialId,
					'Không gọi được',
					'',
					$userId,
					array('skip_offline' => true)
				);
			} else {
				$lastTouch = $summary;
			}
		} catch (Exception $e) {
			$lastTouch = null;
		}

		$listRow = null;
		try {
			require_once 'modules/Potentials/models/ModernService.php';
			$list = Potentials_ModernService::listPotentials($userId);
			foreach ($list as $row) {
				if ((int) $row['crmid'] === $potentialId || (string) $row['id'] === (string) $potentialId) {
					$listRow = $row;
					break;
				}
			}
		} catch (Exception $e) {
			$listRow = null;
		}

		return array(
			'success' => true,
			'status' => isset($offline['status']) ? $offline['status'] : '',
			'status_label' => isset($offline['status_label']) ? $offline['status_label'] : '',
			'post_noshow_miss' => isset($offline['post_noshow_miss']) ? (int) $offline['post_noshow_miss'] : 0,
			'drop' => isset($offline['drop']) ? $offline['drop'] : '',
			'cycle_reset' => !empty($offline['cycle_reset']),
			'can_unreachable' => !empty($offline['can_unreachable']),
			'message' => isset($offline['message']) ? $offline['message'] : 'Đã ghi Không gọi được',
			'lastTouchCalls' => $lastTouch,
			'opportunity' => $listRow,
		);
	}

	/** Reset R3 + đếm gọi miss sau no-show (chu kỳ mới). */
	public static function resetAttendanceCycleCounters($leadId) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return;
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'UPDATE bace_lead_profile SET offline_r3_class = 0, offline_post_noshow_miss = 0, modified_at = ? WHERE leadid = ?',
			array(date('Y-m-d H:i:s'), $leadId)
		);
	}

	public static function onLastTouchAnswered($leadId, $userId = null) {
		$leadId = (int) $leadId;
		if ($leadId <= 0 || !self::leadIsOffline($leadId)) {
			return null;
		}
		// Giữ trạng thái hiện tại; chỉ đánh dấu đang xử lý nếu chưa có offline_status.
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SELECT offline_status FROM bace_lead_profile WHERE leadid = ?', array($leadId));
		$cur = ($res && $adb->num_rows($res) > 0) ? trim((string) $adb->query_result($res, 0, 'offline_status')) : '';
		if ($cur === '' || in_array($cur, self::R1_TAGS, true)) {
			// Đã liên hệ được — chờ / đang xác minh; chưa gắn lịch.
			return array('status' => $cur, 'answered' => true);
		}
		return array('status' => $cur, 'answered' => true);
	}

	/**
	 * Sau Sales Bộ B lưu xác minh.
	 * @return array|null includes convert meta when đủ ĐK
	 */
	public static function onSalesVerified($leadId, array $result, $userId = null) {
		$leadId = (int) $leadId;
		if ($leadId <= 0 || !self::leadIsOffline($leadId)) {
			return null;
		}
		$elig = isset($result['eligibility_result']) ? $result['eligibility_result'] : '';
		$out = array();
		if ($elig === 'khong_du_dk') {
			$bump = self::bumpCounter($leadId, 'r4');
			if (!empty($bump['stopped'])) {
				self::applyStatus($leadId, self::STATUS_NGUNG_CSKH, $userId);
				self::setNextActionHint($leadId, self::STATUS_NGUNG_CSKH);
				$out['status'] = self::STATUS_NGUNG_CSKH;
				$out['drop'] = 'R4';
			} else {
				self::applyStatus($leadId, self::STATUS_CHUYEN_CT, $userId);
				self::setNextActionHint($leadId, self::STATUS_CHUYEN_CT);
				$out['status'] = self::STATUS_CHUYEN_CT;
				$out['calendar'] = self::createFollowUpTask($leadId, self::STATUS_CHUYEN_CT, array(), $userId);
			}
			return $out;
		}
		if ($elig === 'du_dk') {
			$schedule = isset($result['schedule_outcome']) ? $result['schedule_outcome'] : '';
			if ($schedule === 'da_xac_nhan_lich' || $schedule === self::STATUS_DA_XN_LICH) {
				self::applyStatus($leadId, self::STATUS_DA_XN_LICH, $userId);
				$classDate = isset($result['class_date']) ? trim((string) $result['class_date']) : '';
				if ($classDate !== '') {
					self::setClassDate($leadId, $classDate);
				}
				$classCode = isset($result['class_code']) ? $result['class_code'] : '';
				if (self::normalizeCourseCode($classCode) !== '') {
					self::setClassCode($leadId, $classCode);
				}
				self::setNextActionHint($leadId, self::STATUS_DA_XN_LICH, $classDate);
				$out['status'] = self::STATUS_DA_XN_LICH;
				$out['calendar'] = self::createFollowUpTask(
					$leadId,
					self::STATUS_DA_XN_LICH,
					array('class_date' => $classDate),
					$userId
				);
				try {
					require_once 'modules/Leads/models/OfflineGd11Step2Service.php';
					$out['step2'] = Leads_OfflineGd11Step2Service::onScheduleConfirmed(
						$leadId,
						array('class_date' => $classDate),
						$userId
					);
				} catch (Exception $e) {
					$out['step2'] = array('success' => false, 'error' => $e->getMessage());
				}
			} else {
				$bump = self::bumpCounter($leadId, 'r2');
				if (!empty($bump['stopped'])) {
					self::applyStatus($leadId, self::STATUS_NGUNG_CSKH, $userId);
					self::setNextActionHint($leadId, self::STATUS_NGUNG_CSKH);
					$out['status'] = self::STATUS_NGUNG_CSKH;
					$out['drop'] = 'R2';
				} else {
					self::applyStatus($leadId, self::STATUS_CHUA_XN_LICH, $userId);
					self::setNextActionHint($leadId, self::STATUS_CHUA_XN_LICH);
					$out['status'] = self::STATUS_CHUA_XN_LICH;
					$out['calendar'] = self::createFollowUpTask($leadId, self::STATUS_CHUA_XN_LICH, array(), $userId);
				}
			}
			// Không convert tại Lưu xác minh — đợi Bước 2 (giờ/địa điểm) rồi mới xuống Opp.
			$out['convert'] = array(
				'converted' => false,
				'skipped' => true,
				'reason' => 'await_step2',
			);
			return $out;
		}
		return null;
	}

	/**
	 * API / UI — áp dụng kết quả Bước 1 (và một phần Bước 2 tag).
	 * @param string $action hen_goi_lai|khong_nghe_may|sai_thong_tin|chua_xac_nhan_lich|da_xac_nhan_lich|hen_lich_lai|chuyen_chuong_trinh|ngung_cskh|khong_tham_gia|da_tham_gia
	 */
	public static function applyAction($leadId, $action, array $payload = array(), $userId = null) {
		$leadId = (int) $leadId;
		$action = strtolower(trim((string) $action));
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Thiếu lead id');
		}
		self::installSchema();
		require_once 'modules/Leads/models/ModernService.php';

		/* Hoàn thành: ghi chú + đóng cảnh báo, KHÔNG khóa / đổi trạng thái offline. */
		if ($action === 'hoan_thanh' || $action === 'complete' || $action === 'done') {
			return self::completeCare($leadId, $payload, $userId);
		}

		$map = array(
			'hen_goi_lai' => self::STATUS_HEN_GOI_LAI,
			'khong_nghe_may' => self::STATUS_KHONG_NGHE_MAY,
			'sai_thong_tin' => self::STATUS_SAI_THONG_TIN,
			'chua_xac_nhan_lich' => self::STATUS_CHUA_XN_LICH,
			'khong_chot_lich' => self::STATUS_CHUA_XN_LICH,
			'da_xac_nhan_lich' => self::STATUS_DA_XN_LICH,
			'hen_lich_lai' => self::STATUS_HEN_LICH_LAI,
			'chuyen_chuong_trinh' => self::STATUS_CHUYEN_CT,
			'ngung_cskh' => self::STATUS_NGUNG_CSKH,
			'khong_tham_gia' => self::STATUS_KHONG_THAM_GIA,
			'da_tham_gia' => self::STATUS_DA_THAM_GIA,
		);
		if (!isset($map[$action])) {
			return array('success' => false, 'error' => 'Action không hợp lệ');
		}
		$status = $map[$action];
		$drop = '';
		$classDate = isset($payload['class_date']) ? trim((string) $payload['class_date']) : '';
		$calendarMeta = null;

		$adbPrev = PearDatabase::getInstance();
		$prevRes = $adbPrev->pquery(
			'SELECT offline_status, offline_r1_contact, offline_r1_hen_goi, offline_r1_khong_nghe, offline_r1_sai_tt,
			        offline_r2_schedule, offline_r3_class, offline_r4_transfer
			 FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		$prevRow = array();
		if ($prevRes && $adbPrev->num_rows($prevRes) > 0) {
			$prevRow = $adbPrev->query_result_rowdata($prevRes, 0);
		}
		$prevStatus = isset($prevRow['offline_status']) ? trim((string) $prevRow['offline_status']) : '';

		$stepGate = self::canApplyStepAction($prevStatus, $action, $prevRow);
		if (empty($stepGate['allowed'])) {
			return array(
				'success' => false,
				'error' => isset($stepGate['error']) ? $stepGate['error'] : 'Không được quay lại bước trước.',
				'offline_step_rank' => isset($stepGate['highest']) ? $stepGate['highest'] : 0,
				'offline_target_step' => isset($stepGate['target']) ? $stepGate['target'] : 0,
			);
		}

		$bump = array();
		if (in_array($status, self::R1_TAGS, true)) {
			$bump = self::bumpR1ForTag($leadId, $status);
			if (!empty($bump['tag_exhausted']) && empty($bump['stopped'])) {
				$labels = self::statusLabels();
				$lab = isset($labels[$status]) ? $labels[$status] : $status;
				return array(
					'success' => false,
					'error' => $lab . ' đã hết 3 lượt R1. Chọn tag R1 khác hoặc Ngưng CSKH.',
					'r1' => $bump['count'],
					'r1_sum' => $bump['sum'],
					'per_tag' => $bump['per_tag'],
				);
			}
			if (!empty($bump['stopped'])) {
				$status = self::STATUS_NGUNG_CSKH;
				$drop = 'R1';
			}
		} elseif ($status === self::STATUS_CHUA_XN_LICH || $status === self::STATUS_HEN_LICH_LAI) {
			$bump = self::bumpCounter($leadId, 'r2');
			if (!empty($bump['stopped'])) {
				$status = self::STATUS_NGUNG_CSKH;
				$drop = 'R2';
			}
		} elseif ($status === self::STATUS_DA_XN_LICH) {
			// R3 chỉ đếm Không tham gia (no-show), không + khi chốt/xác nhận lịch.
		} elseif ($status === self::STATUS_KHONG_THAM_GIA) {
			$bump = self::bumpCounter($leadId, 'r3');
			if (!empty($bump['stopped'])) {
				$status = self::STATUS_NGUNG_CSKH;
				$drop = 'R3';
			}
		} elseif ($status === self::STATUS_CHUYEN_CT) {
			$bump = self::bumpCounter($leadId, 'r4');
			if (!empty($bump['stopped'])) {
				$status = self::STATUS_NGUNG_CSKH;
				$drop = 'R4';
			}
		}

		$tagAction = ($status === self::STATUS_NGUNG_CSKH) ? 'ngung_cskh' : $action;
		self::applyStatus($leadId, $status, $userId, $tagAction);
		if ($status === self::STATUS_DA_XN_LICH && $classDate !== '') {
			self::setClassDate($leadId, $classDate);
		}
		// Giờ hẹn gọi lại (sale chọn trong chuông / modal chăm sóc) → lưu để mở lại & hiển thị.
		$callbackAt = self::normalizeCallbackDateTime(
			isset($payload['callback_at']) ? $payload['callback_at'] : (isset($payload['due_at']) ? $payload['due_at'] : '')
		);
		if ($callbackAt !== '') {
			self::setCallbackAt($leadId, $callbackAt);
		}
		if ($status === self::STATUS_DA_XN_LICH && self::normalizeCourseCode(isset($payload['class_code']) ? $payload['class_code'] : '') !== '') {
			self::setClassCode($leadId, $payload['class_code']);
		}
		if ($status === self::STATUS_DA_THAM_GIA) {
			self::setCheckedInAt($leadId, date('Y-m-d H:i:s'));
		} elseif ($status === self::STATUS_KHONG_THAM_GIA) {
			self::setCheckedInAt($leadId, null);
		}

		// Không đến / đã điểm danh xong → xếp lịch lại: xóa Step 4 + mở lại điểm danh.
		if (
			($status === self::STATUS_HEN_LICH_LAI || $status === self::STATUS_DA_XN_LICH)
			&& in_array($prevStatus, array(self::STATUS_KHONG_THAM_GIA, self::STATUS_DA_THAM_GIA, self::STATUS_NGUNG_CSKH_TAM), true)
		) {
			$adbClear = PearDatabase::getInstance();
			$adbClear->pquery(
				'UPDATE bace_lead_profile SET offline_post_noshow_miss = 0, modified_at = ? WHERE leadid = ?',
				array(date('Y-m-d H:i:s'), $leadId)
			);
			try {
				require_once 'modules/Leads/models/OfflineGd11Step4Service.php';
				Leads_OfflineGd11Step4Service::clearForReschedule($leadId);
			} catch (Exception $e) {
				// ignore
			}
			self::syncOfflineStatusToPotential($leadId, $status, $userId);
		}

		self::setNextActionHint($leadId, $status, $classDate);

		// R1: lên lịch chuông Modern (popup) ngay — không phụ thuộc Calendar reminder.
		$calendarMeta = null;
		if (in_array($status, self::R1_TAGS, true) && $drop === '') {
			try {
				$calendarMeta = self::scheduleR1FollowUp($leadId, $status, $payload, $userId, 'Leads');
			} catch (Exception $e) {
				$calendarMeta = array('success' => false, 'error' => $e->getMessage());
			} catch (Throwable $e) {
				$calendarMeta = array('success' => false, 'error' => $e->getMessage());
			}
		} elseif ($status === self::STATUS_NGUNG_CSKH || $drop === 'R1') {
			try {
				require_once 'modules/Vtiger/models/NotificationSchedule.php';
				Vtiger_NotificationSchedule::cancelBySourcePrefix('r1_lead_' . $leadId);
				Vtiger_NotificationSchedule::cancelBySourcePrefix('r1_Leads_' . $leadId);
			} catch (Exception $e) {
				// ignore
			}
		}

		$step2Meta = null;
		if ($status === self::STATUS_DA_XN_LICH) {
			try {
				require_once 'modules/Leads/models/OfflineGd11Step2Service.php';
				$step2Meta = Leads_OfflineGd11Step2Service::onScheduleConfirmed($leadId, $payload, $userId);
			} catch (Exception $e) {
				$step2Meta = array('success' => false, 'error' => $e->getMessage());
			}
		}

		$labels = self::statusLabels();
		$attemptN = (isset($bump['count']) ? (int) $bump['count'] : 0);
		$historyLabel = isset($labels[$status]) ? $labels[$status] : $status;
		if ($attemptN > 0) {
			$historyLabel .= ' · lần ' . $attemptN . '/3';
		}
		$salesNote = isset($payload['note']) ? trim((string) $payload['note']) : '';
		if ($classDate !== '') {
			$salesNote = trim(($salesNote !== '' ? $salesNote . "\n" : '') . 'Lịch: ' . $classDate);
		}
		if ($callbackAt !== '') {
			$salesNote = trim(
				($salesNote !== '' ? $salesNote . "\n" : '')
				. 'Hẹn gọi lại: ' . date('d/m/Y H:i', strtotime($callbackAt))
			);
		}
		$history = array();
		try {
			require_once 'modules/Vtiger/models/CareActivityService.php';
			Vtiger_CareActivityService::log(
				'Leads',
				$leadId,
				$drop !== '' ? $drop : $status,
				$historyLabel,
				$salesNote,
				$userId
			);
			$history = Vtiger_CareActivityService::listFor('Leads', $leadId, 6);
		} catch (Exception $e) {
			// lịch sử không được chặn thao tác chăm sóc
		}
		$snap = $adbPrev->pquery(
			'SELECT offline_status, offline_r1_contact, offline_r1_hen_goi, offline_r1_khong_nghe, offline_r1_sai_tt,
			        offline_r2_schedule, offline_r3_class, offline_r4_transfer, offline_callback_at
			 FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		$snapRow = ($snap && $adbPrev->num_rows($snap) > 0) ? $adbPrev->query_result_rowdata($snap, 0) : array();
		$lead = array_merge(
			array('id' => (string) $leadId, 'crmid' => $leadId),
			self::profileBlock($snapRow, false)
		);
		// Trả tags thật sau syncStatusTags để list hiện thẻ ngay (không chỉ counter).
		try {
			$freshLead = Leads_ModernService::getLead((string) $leadId, $userId);
			if (is_array($freshLead) && isset($freshLead['tags']) && is_array($freshLead['tags'])) {
				$lead['tags'] = $freshLead['tags'];
			}
		} catch (Exception $e) {
			// ignore
		}
		$out = array(
			'success' => true,
			'status' => $status,
			'status_label' => isset($labels[$status]) ? $labels[$status] : $status,
			'drop' => $drop,
			'calendar' => $calendarMeta,
			'step2' => $step2Meta,
			'lead' => $lead,
			'tags' => isset($lead['tags']) ? $lead['tags'] : array(),
			'care_history' => $history,
		);
		if ($status === self::STATUS_DA_XN_LICH || $status === self::STATUS_HEN_LICH_LAI) {
			// Chỉ convert khi đã đủ Bước 2 (giờ + địa điểm); không tạo Contact.
			$out['convert'] = self::tryConvertEligible($leadId, $userId);
		}
		return $out;
	}

	/**
	 * @param array $row
	 * @param bool $detailed true = panel/getLead (KB + plan Bước 2); false = list (nhẹ)
	 */
	public static function profileBlock(array $row, $detailed = false) {
		$status = isset($row['offline_status']) ? trim((string) $row['offline_status']) : '';
		$labels = self::statusLabels();
		$r1h = isset($row['offline_r1_hen_goi']) ? (int) $row['offline_r1_hen_goi'] : 0;
		$r1k = isset($row['offline_r1_khong_nghe']) ? (int) $row['offline_r1_khong_nghe'] : 0;
		$r1s = isset($row['offline_r1_sai_tt']) ? (int) $row['offline_r1_sai_tt'] : 0;
		$r1Sum = $r1h + $r1k + $r1s;
		if ($r1Sum <= 0 && !empty($row['offline_r1_contact'])) {
			$r1Sum = (int) $row['offline_r1_contact'];
		}
		$stepRank = self::highestReachedStepFromRow($row);
		$out = array(
			'offline_status' => $status,
			'offline_status_label' => isset($labels[$status]) ? $labels[$status] : '',
			'offline_step_rank' => $stepRank,
			'offline_r1_contact' => $r1Sum,
			'offline_r1_hen_goi' => $r1h,
			'offline_r1_khong_nghe' => $r1k,
			'offline_r1_sai_tt' => $r1s,
			'offline_r2_schedule' => isset($row['offline_r2_schedule']) ? (int) $row['offline_r2_schedule'] : 0,
			'offline_r3_class' => isset($row['offline_r3_class']) ? (int) $row['offline_r3_class'] : 0,
			'offline_r4_transfer' => isset($row['offline_r4_transfer']) ? (int) $row['offline_r4_transfer'] : 0,
			'offline_post_noshow_miss' => isset($row['offline_post_noshow_miss']) ? (int) $row['offline_post_noshow_miss'] : 0,
			'offline_preclass_confirm' => !empty($row['offline_preclass_confirm']) ? 1 : 0,
			'offline_class_date' => (!empty($row['offline_class_date']) && $row['offline_class_date'] !== '0000-00-00')
				? (string) $row['offline_class_date'] : '',
			'offline_class_code' => self::normalizeCourseCode(isset($row['offline_class_code']) ? $row['offline_class_code'] : ''),
			'offline_class_label' => self::courseLabel(isset($row['offline_class_code']) ? $row['offline_class_code'] : ''),
			'offline_classes' => self::decodeClasses(isset($row['offline_classes_json']) ? $row['offline_classes_json'] : ''),
			'offline_callback_at' => (!empty($row['offline_callback_at']) && $row['offline_callback_at'] !== '0000-00-00 00:00:00')
				? (string) $row['offline_callback_at'] : '',
			'offline_checked_in_at' => (!empty($row['offline_checked_in_at']) && $row['offline_checked_in_at'] !== '0000-00-00 00:00:00')
				? date('c', strtotime((string) $row['offline_checked_in_at'])) : '',
			'zalo_user_id' => isset($row['zalo_user_id']) ? trim((string) $row['zalo_user_id']) : '',
			'offline_oa_scanned_at' => (!empty($row['offline_oa_scanned_at']) && $row['offline_oa_scanned_at'] !== '0000-00-00 00:00:00')
				? date('c', strtotime((string) $row['offline_oa_scanned_at'])) : '',
			'offline_oa_scan_note' => isset($row['offline_oa_scan_note'])
				? trim((string) $row['offline_oa_scan_note']) : '',
		);

		// Đường 2 — nút chuyển Offline → Online
		$elig = isset($row['eligibility_result']) ? trim((string) $row['eligibility_result']) : '';
		$pot = isset($row['potential_level']) ? trim((string) $row['potential_level']) : '';
		$onlineTransferId = 0;
		try {
			require_once 'modules/Leads/models/OnlineGd12Service.php';
			$srcId = isset($row['leadid']) ? (int) $row['leadid'] : 0;
			if ($srcId > 0) {
				$onlineTransferId = Leads_OnlineGd12Service::findChildLeadIdBySource($srcId);
			}
		} catch (Exception $e) {
			$onlineTransferId = 0;
		}
		$out['online_transfer_leadid'] = $onlineTransferId;
		$hasOnlineSelf = isset($row['online_status']) && trim((string) $row['online_status']) !== '';
		$out['can_transfer_online'] = ($elig === 'du_dk' && $pot !== '' && $onlineTransferId <= 0 && !$hasOnlineSelf) ? 1 : 0;

		if ($detailed) {
			$out['offline_status_options'] = $labels;
		}
		/* Alias cho frontend: mở modal chăm sóc → điền sẵn giờ hẹn gọi lại. */
		$out['offline_next_due'] = $out['offline_callback_at'];
		return $out + self::composeStep2Block($row, $detailed);
	}

	/**
	 * Opp list join chỉ theo potential_id. Nếu convert chỉ gắn vtiger_crmentityrel
	 * thì cột Tham gia trống — lấy lại hồ sơ Lead và ghi potential_id.
	 * @param array $rows
	 * @return array
	 */
	public static function fillMissingOfflineOnPotentialRows(array $rows) {
		if (!$rows) {
			return $rows;
		}
		$missing = array();
		foreach ($rows as $row) {
			$status = isset($row['offline_status']) ? trim((string) $row['offline_status']) : '';
			$date = isset($row['offline_class_date']) ? trim((string) $row['offline_class_date']) : '';
			$pid = isset($row['potentialid']) ? (int) $row['potentialid'] : 0;
			if ($pid > 0 && $status === '' && ($date === '' || $date === '0000-00-00')) {
				$missing[$pid] = true;
			}
		}
		if (!$missing) {
			return $rows;
		}
		$ids = array_keys($missing);
		$adb = PearDatabase::getInstance();
		$map = array();
		$queries = array(
			"SELECT rel.relcrmid AS potentialid, lp.leadid, lp.offline_status, lp.offline_r1_contact,
				lp.offline_r1_hen_goi, lp.offline_r1_khong_nghe, lp.offline_r1_sai_tt,
				lp.offline_r2_schedule, lp.offline_r3_class, lp.offline_r4_transfer,
				lp.offline_post_noshow_miss, lp.offline_preclass_confirm, lp.offline_class_date,
				lp.offline_class_code, lp.offline_classes_json,
				lp.offline_class_time, lp.offline_class_place, lp.offline_checked_in_at,
				lp.zalo_user_id, lp.offline_oa_scanned_at, lp.offline_oa_scan_note
			 FROM vtiger_crmentityrel rel
			 INNER JOIN bace_lead_profile lp ON lp.leadid = rel.crmid
			 WHERE rel.module = 'Leads' AND rel.relmodule = 'Potentials'
			   AND rel.relcrmid IN (" . generateQuestionMarks($ids) . ")",
			"SELECT rel.crmid AS potentialid, lp.leadid, lp.offline_status, lp.offline_r1_contact,
				lp.offline_r1_hen_goi, lp.offline_r1_khong_nghe, lp.offline_r1_sai_tt,
				lp.offline_r2_schedule, lp.offline_r3_class, lp.offline_r4_transfer,
				lp.offline_post_noshow_miss, lp.offline_preclass_confirm, lp.offline_class_date,
				lp.offline_class_code, lp.offline_classes_json,
				lp.offline_class_time, lp.offline_class_place, lp.offline_checked_in_at,
				lp.zalo_user_id, lp.offline_oa_scanned_at, lp.offline_oa_scan_note
			 FROM vtiger_crmentityrel rel
			 INNER JOIN bace_lead_profile lp ON lp.leadid = rel.relcrmid
			 WHERE rel.module = 'Potentials' AND rel.relmodule = 'Leads'
			   AND rel.crmid IN (" . generateQuestionMarks($ids) . ")",
		);
		foreach ($queries as $sql) {
			$res = $adb->pquery($sql, $ids);
			if (!$res) {
				continue;
			}
			for ($i = 0; $i < $adb->num_rows($res); $i++) {
				$pid = (int) $adb->query_result($res, $i, 'potentialid');
				if ($pid <= 0 || isset($map[$pid])) {
					continue;
				}
				$map[$pid] = array(
					'linked_leadid' => (int) $adb->query_result($res, $i, 'leadid'),
					'offline_status' => $adb->query_result($res, $i, 'offline_status'),
					'offline_r1_contact' => $adb->query_result($res, $i, 'offline_r1_contact'),
					'offline_r1_hen_goi' => $adb->query_result($res, $i, 'offline_r1_hen_goi'),
					'offline_r1_khong_nghe' => $adb->query_result($res, $i, 'offline_r1_khong_nghe'),
					'offline_r1_sai_tt' => $adb->query_result($res, $i, 'offline_r1_sai_tt'),
					'offline_r2_schedule' => $adb->query_result($res, $i, 'offline_r2_schedule'),
					'offline_r3_class' => $adb->query_result($res, $i, 'offline_r3_class'),
					'offline_r4_transfer' => $adb->query_result($res, $i, 'offline_r4_transfer'),
					'offline_post_noshow_miss' => $adb->query_result($res, $i, 'offline_post_noshow_miss'),
					'offline_preclass_confirm' => $adb->query_result($res, $i, 'offline_preclass_confirm'),
					'offline_class_date' => $adb->query_result($res, $i, 'offline_class_date'),
					'offline_class_code' => $adb->query_result($res, $i, 'offline_class_code'),
					'offline_classes_json' => $adb->query_result($res, $i, 'offline_classes_json'),
					'offline_class_time' => $adb->query_result($res, $i, 'offline_class_time'),
					'offline_class_place' => $adb->query_result($res, $i, 'offline_class_place'),
					'offline_checked_in_at' => $adb->query_result($res, $i, 'offline_checked_in_at'),
					'zalo_user_id' => $adb->query_result($res, $i, 'zalo_user_id'),
					'offline_oa_scanned_at' => $adb->query_result($res, $i, 'offline_oa_scanned_at'),
					'offline_oa_scan_note' => $adb->query_result($res, $i, 'offline_oa_scan_note'),
				);
				$leadId = (int) $map[$pid]['linked_leadid'];
				if ($leadId > 0) {
					$adb->pquery(
						'UPDATE bace_lead_profile SET potential_id = ? WHERE leadid = ? AND (potential_id IS NULL OR potential_id = 0 OR potential_id = ?)',
						array($pid, $leadId, $pid)
					);
				}
			}
		}
		if (!$map) {
			return $rows;
		}
		foreach ($rows as $i => $row) {
			$pid = isset($row['potentialid']) ? (int) $row['potentialid'] : 0;
			if ($pid <= 0 || empty($map[$pid])) {
				continue;
			}
			foreach ($map[$pid] as $key => $value) {
				if (!isset($rows[$i][$key]) || $rows[$i][$key] === '' || $rows[$i][$key] === null) {
					$rows[$i][$key] = $value;
				}
			}
		}
		return $rows;
	}

	protected static function composeStep2Block(array $row, $detailed = false) {
		$status = isset($row['offline_status']) ? trim((string) $row['offline_status']) : '';
		// List: chỉ trả field nhẹ nếu đã vào Offline; bỏ plan/config.
		$needsStep2 = ($status !== '' || !empty($row['offline_class_date']) || !empty($row['offline_step2_entered_at']));
		if (!$detailed && !$needsStep2) {
			return array();
		}
		try {
			require_once 'modules/Leads/models/OfflineGd11Step2Service.php';
			return Leads_OfflineGd11Step2Service::profileExtras($row, $detailed);
		} catch (Exception $e) {
			return array();
		}
	}

	public static function nextActionForStatus($status, $classDate = '') {
		$map = array(
			self::STATUS_HEN_GOI_LAI => 'Gọi lại theo lịch hẹn (R1)',
			self::STATUS_KHONG_NGHE_MAY => 'Gọi lại — không nghe máy (R1)',
			self::STATUS_SAI_THONG_TIN => 'Xác minh lại thông tin / nguồn (R1)',
			self::STATUS_CHUYEN_CT => 'Chuyển chương trình phù hợp (R4)',
			self::STATUS_CHUA_XN_LICH => 'Chốt & xác nhận lịch Offline (R2)',
			self::STATUS_DA_XN_LICH => $classDate !== ''
				? ('Nhắc lịch lớp Offline ' . $classDate)
				: 'Chuẩn bị lớp / nhắc lịch Offline (R2)',
			self::STATUS_HEN_LICH_LAI => 'Hẹn lịch lại với HV (R2)',
			self::STATUS_KHONG_THAM_GIA => 'Không tham gia lớp — điểm rơi R3 (max 3)',
			self::STATUS_DA_THAM_GIA => 'CSKH sau lớp Offline',
			self::STATUS_NGUNG_CSKH => 'Ngưng CSKH Offline (đã đủ điểm rơi R)',
			self::STATUS_NGUNG_CSKH_TAM => 'Dừng CSKH tạm thời — được đặt lịch lại (R3)',
		);
		return isset($map[$status]) ? $map[$status] : '';
	}

	public static function setNextActionHint($leadId, $status, $classDate = '') {
		$leadId = (int) $leadId;
		$text = self::nextActionForStatus($status, $classDate);
		if ($leadId <= 0 || $text === '') {
			return;
		}
		require_once 'modules/Leads/models/ModernService.php';
		try {
			Leads_ModernService::updateNextAction($leadId, $text);
		} catch (Exception $e) {
			// ignore
		}
	}

	/**
	 * Tạo Calendar Call (Planned) gắn Lead — assign owner Lead (Sales) hoặc user hiện tại.
	 * @return array
	 */
	public static function createFollowUpTask($leadId, $status, array $payload = array(), $userId = null) {
		global $current_user;
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'invalid_lead');
		}
		$assignId = self::resolveTaskAssignee($leadId, $userId);
		$when = self::resolveTaskDueAt($status, $payload);
		$labels = self::statusLabels();
		$statusLabel = isset($labels[$status]) ? $labels[$status] : $status;
		$subject = 'Offline 1.1 — ' . $statusLabel;
		$desc = self::nextActionForStatus(
			$status,
			isset($payload['class_date']) ? trim((string) $payload['class_date']) : ''
		);
		if ($desc === '') {
			$desc = $subject;
		}
		try {
			$record = Vtiger_Record_Model::getCleanInstance('Calendar');
			$record->set('mode', '');
			$record->set('subject', $subject);
			$record->set('activitytype', 'Call');
			$record->set('date_start', date('Y-m-d', strtotime($when)));
			$record->set('time_start', date('H:i:s', strtotime($when)));
			$endTs = strtotime($when) + 30 * 60;
			$record->set('due_date', date('Y-m-d', $endTs));
			$record->set('time_end', date('H:i:s', $endTs));
			$record->set('assigned_user_id', $assignId);
			$record->set('parent_id', $leadId);
			$record->set('visibility', 'Public');
			$record->set('description', $desc . "\n(GD 1.1 Bước 1)");
			$record->set('eventstatus', 'Planned');
			$record->set('taskstatus', 'Not Started');
			$record->set('taskpriority', 'High');
			// R1 ưu tiên popup Modern — không bật Calendar reminder (toast đỏ).
			$isR1 = in_array($status, self::R1_TAGS, true);
			if ($isR1) {
				$record->set('set_reminder', 'No');
			} else {
				$record->set('set_reminder', 'Yes');
				$record->set('remdays', '0');
				$record->set('remhrs', '0');
				$record->set('remmin', '15');
			}
			$record->save();
			$activityId = (int) $record->getId();
			if ($activityId <= 0) {
				return array('success' => false, 'error' => 'save_failed');
			}
			require_once 'modules/Leads/models/CommerceService.php';
			Leads_CommerceService::linkActivityToLead($leadId, $activityId);
			$notifMeta = null;
			if ($isR1) {
				$flow = isset($payload['flow']) ? (string) $payload['flow'] : 'offline';
				$notifUserId = (int) $userId > 0 ? (int) $userId : $assignId;
				$notifMeta = self::scheduleR1Notification(
					$leadId,
					$status,
					$when,
					$notifUserId,
					'Leads',
					array(
						'flow' => $flow,
						'label' => isset($payload['r1_label']) ? (string) $payload['r1_label'] : '',
					)
				);
			}
			return array(
				'success' => true,
				'activity_id' => $activityId,
				'due_at' => $when,
				'assigned_user_id' => $assignId,
				'r1_notification' => $notifMeta,
			);
		} catch (Exception $e) {
			return array('success' => false, 'error' => $e->getMessage());
		} catch (Throwable $e) {
			return array('success' => false, 'error' => $e->getMessage());
		}
	}

	/**
	 * Lên lịch R1 (due + chuông) từ care / popup — không tạo Calendar reminder.
	 */
	public static function scheduleR1FollowUp($recordId, $status, array $payload = array(), $userId = null, $module = 'Leads') {
		$recordId = (int) $recordId;
		$module = self::normalizeR1Module($module);
		if ($recordId <= 0 || !in_array($status, self::R1_TAGS, true)) {
			return array('success' => false, 'error' => 'invalid_r1');
		}
		$when = self::resolveTaskDueAt($status, $payload);
		// Chuông gửi user đang thao tác (sale hẹn gọi) — không chỉ owner lead.
		$assignId = (int) $userId;
		if ($assignId <= 0) {
			$assignId = $module === 'Leads'
				? self::resolveTaskAssignee($recordId, $userId)
				: self::resolveRecordAssignee($module, $recordId, $userId);
		}
		$flow = isset($payload['flow']) ? strtolower(trim((string) $payload['flow'])) : 'offline';
		$notifMeta = self::scheduleR1Notification(
			$recordId,
			$status,
			$when,
			$assignId,
			$module,
			array(
				'flow' => $flow,
				'label' => isset($payload['r1_label']) ? (string) $payload['r1_label'] : '',
			)
		);
		return array(
			'success' => !empty($notifMeta['success']),
			'due_at' => $when,
			'assigned_user_id' => $assignId,
			'r1_notification' => $notifMeta,
			'activity_id' => 0,
		);
	}

	protected static function normalizeR1Module($module) {
		$module = trim((string) $module);
		if ($module === 'Potentials' || $module === 'Contacts' || $module === 'Leads') {
			return $module;
		}
		return 'Leads';
	}

	protected static function resolveRecordAssignee($module, $recordId, $userId = null) {
		global $current_user;
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT smownerid FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
			array((int) $recordId)
		);
		$owner = ($res && $adb->num_rows($res) > 0) ? (int) $adb->query_result($res, 0, 'smownerid') : 0;
		if ($owner > 0) {
			return $owner;
		}
		if ($userId) {
			return (int) $userId;
		}
		return !empty($current_user->id) ? (int) $current_user->id : 1;
	}

	protected static function r1SourceKey($module, $recordId) {
		$module = self::normalizeR1Module($module);
		$recordId = (int) $recordId;
		if ($module === 'Leads') {
			return 'r1_lead_' . $recordId;
		}
		return 'r1_' . $module . '_' . $recordId;
	}

	protected static function cancelR1Schedules($module, $recordId) {
		require_once 'modules/Vtiger/models/NotificationSchedule.php';
		$recordId = (int) $recordId;
		$module = self::normalizeR1Module($module);
		Vtiger_NotificationSchedule::cancelBySourcePrefix(self::r1SourceKey($module, $recordId));
		if ($module === 'Leads') {
			Vtiger_NotificationSchedule::cancelBySourcePrefix('r1_Leads_' . $recordId);
		}
	}

	/** Public wrapper — GD14 / Online huỷ lịch R1 khi ngưng CS. */
	public static function cancelR1SchedulesPublic($module, $recordId) {
		self::cancelR1Schedules($module, $recordId);
	}

	/** Đánh dấu đã đọc các TB R1 đã deliver (tránh popup hiện lại sau khi bấm action). */
	protected static function markDeliveredR1NotificationsRead($module, $recordId, $userId = null) {
		global $current_user;
		$module = self::normalizeR1Module($module);
		$recordId = (int) $recordId;
		$userId = (int) $userId;
		if ($userId <= 0 && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		if ($recordId <= 0 || $userId <= 0) {
			return;
		}
		$adb = PearDatabase::getInstance();
		$marker = '%[[mk_r1:leadId=' . $recordId . ';%';
		try {
			$adb->pquery(
				"UPDATE vtiger_notifications
				 SET is_read = 1, read_at = NOW()
				 WHERE userid = ? AND module = ? AND recordid = ?
				   AND is_read = 0 AND message LIKE ?",
				array($userId, $module, $recordId, $marker)
			);
		} catch (Exception $e) {
			// ignore
		}
	}

	/**
	 * Lên lịch chuông R1 (Modern Notifications) với marker action cho popup.
	 */
	/**
	 * @param array $opts flow=offline|gd14|online, label=override tiêu đề
	 */
	public static function scheduleR1Notification($leadId, $status, $deliverAt, $userId = null, $module = 'Leads', $opts = array()) {
		$leadId = (int) $leadId;
		$userId = (int) $userId;
		$module = self::normalizeR1Module($module);
		if (!is_array($opts)) {
			$opts = array();
		}
		$flow = isset($opts['flow']) ? strtolower(trim((string) $opts['flow'])) : 'offline';
		if (!in_array($flow, array('offline', 'gd14', 'online'), true)) {
			$flow = 'offline';
		}
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'invalid_lead');
		}
		if ($userId <= 0) {
			$userId = $module === 'Leads'
				? self::resolveTaskAssignee($leadId, null)
				: self::resolveRecordAssignee($module, $leadId, null);
		}
		$labels = self::statusLabels();
		$statusLabel = isset($opts['label']) && trim((string) $opts['label']) !== ''
			? trim((string) $opts['label'])
			: (isset($labels[$status]) ? $labels[$status] : 'Hẹn gọi lại');
		$flowBadge = $flow === 'gd14' ? '990k' : ($flow === 'online' ? 'Online' : 'Offline');
		$displayName = '';
		$phone = '';
		try {
			$record = Vtiger_Record_Model::getInstanceById($leadId, $module);
			if ($module === 'Contacts') {
				$displayName = trim((string) $record->get('lastname') . ' ' . $record->get('firstname'));
				$phone = trim((string) $record->get('phone'));
				if ($phone === '') {
					$phone = trim((string) $record->get('mobile'));
				}
			} elseif ($module === 'Potentials') {
				$displayName = trim((string) $record->get('potentialname'));
				$phone = trim((string) $record->get('phone'));
			} else {
				$displayName = trim((string) $record->get('lastname') . ' ' . $record->get('firstname'));
				if ($displayName === '') {
					$displayName = trim((string) $record->get('company'));
				}
				$phone = trim((string) $record->get('phone'));
				if ($phone === '') {
					$phone = trim((string) $record->get('mobile'));
				}
			}
		} catch (Exception $e) {
			$displayName = '';
			$phone = '';
		}
		$modLabel = $module === 'Contacts' ? 'KH' : ($module === 'Potentials' ? 'Opp' : 'Lead');
		$whenLabel = '';
		$ts = strtotime((string) $deliverAt);
		if ($ts) {
			$whenLabel = date('d/m/Y H:i', $ts);
		}
		$marker = '[[mk_r1:leadId=' . $leadId . ';status=' . $status . ';module=' . $module . ';flow=' . $flow . ']]';
		$who = ($displayName !== '' ? $displayName : ($modLabel . ' #' . $leadId));
		if ($phone !== '') {
			$who .= ' · ' . $phone;
		}
		$message = "R1 · {$flowBadge} · {$statusLabel}\n"
			. $who . "\n"
			. ($whenLabel !== '' ? "Giờ hẹn: {$whenLabel}\n" : '')
			. "Đến giờ gọi lại. Chưa gọi / cần xác nhận — chọn Hẹn gọi lại hoặc Đã xác nhận.\n"
			. $marker;
		require_once 'modules/Vtiger/models/NotificationSchedule.php';
		$sourceKey = self::r1SourceKey($module, $leadId);
		$schedId = Vtiger_NotificationSchedule::schedule(
			$userId,
			$module,
			$leadId,
			$message,
			$deliverAt,
			$sourceKey
		);
		return array(
			'success' => true,
			'schedule_id' => $schedId,
			'deliver_at' => $deliverAt,
			'userid' => $userId,
			'module' => $module,
			'flow' => $flow,
		);
	}

	/**
	 * Hoàn thành chăm sóc lần này — ghi lịch sử + đóng cảnh báo.
	 * KHÔNG đổi offline_status, KHÔNG khóa hồ sơ (sale vẫn thao tác tiếp được).
	 *
	 * @param int $leadId
	 * @param array $payload {note?:string, flow?:string}
	 * @param int|null $userId
	 * @return array
	 */
	public static function completeCare($leadId, array $payload = array(), $userId = null) {
		global $current_user;
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Thiếu lead id');
		}
		$userId = (int) $userId;
		if ($userId <= 0 && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		$note = isset($payload['note']) ? trim((string) $payload['note']) : '';
		$flow = isset($payload['flow']) ? strtolower(trim((string) $payload['flow'])) : 'offline';
		if (!in_array($flow, array('offline', 'gd14', 'online'), true)) {
			$flow = 'offline';
		}
		require_once 'modules/Vtiger/models/CareActivityService.php';
		require_once 'modules/Vtiger/models/NotificationSchedule.php';
		self::cancelR1Schedules('Leads', $leadId);
		self::markDeliveredR1NotificationsRead('Leads', $leadId, $userId);
		/* Xoá giờ hẹn cũ (đã hoàn thành) — không khóa trạng thái. */
		try {
			self::setCallbackAt($leadId, null);
		} catch (Exception $e) {
			// ignore
		}
		$logStep = $flow === 'gd14' ? '990k' : ($flow === 'online' ? 'Online' : 'R1');
		Vtiger_CareActivityService::log('Leads', $leadId, $logStep, 'Hoàn thành', $note, $userId);
		$lead = null;
		try {
			require_once 'modules/Leads/models/ModernService.php';
			$lead = Leads_ModernService::getLead((string) $leadId, $userId);
		} catch (Exception $e) {
			$lead = null;
		}
		return array(
			'success' => true,
			'action' => 'hoan_thanh',
			'message' => 'Đã hoàn thành — cảnh báo chuyển sang Đã xử lý.',
			'lead' => $lead,
			'detail_url' => self::bellListUrl('Leads', $leadId),
			'focus_url' => self::bellListUrl('Leads', $leadId),
		);
	}

	/**
	 * Action từ popup thông báo R1.
	 * hen_goi_lai → +1 R1 + nhắc tiếp
	 * da_xac_nhan → thoát R1 (không bump), sale sang form 3 câu / R2
	 */
	public static function handleR1NotifAction($leadId, $action, $userId = null, $module = 'Leads', array $payload = array()) {
		$leadId = (int) $leadId;
		$action = strtolower(trim((string) $action));
		$module = self::normalizeR1Module($module);
		$flow = isset($payload['flow']) ? strtolower(trim((string) $payload['flow'])) : 'offline';
		if (!in_array($flow, array('offline', 'gd14', 'online'), true)) {
			$flow = 'offline';
		}
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Thiếu lead id');
		}
		require_once 'modules/Vtiger/models/NotificationSchedule.php';
		require_once 'modules/Vtiger/models/CareActivityService.php';

		self::markDeliveredR1NotificationsRead($module, $leadId, $userId);

		if ($action === 'hen_goi_lai' || $action === 'callback') {
			// apply* / gd14 save sẽ schedule nhắc tiếp — không cancel sau đó.
			$callbackAt = self::normalizeCallbackDateTime(
				isset($payload['callback_at']) ? $payload['callback_at'] : (isset($payload['due_at']) ? $payload['due_at'] : '')
			);
			if ($flow === 'gd14' && $module === 'Leads') {
				require_once 'modules/Leads/models/SalesVerifyService.php';
				$gdPayload = array_merge($payload, array(
					'care_quick' => 1,
					'outcome' => 'hen_goi_lai',
				));
				$gdOut = Leads_SalesVerifyService::saveGd14ForLead($leadId, $gdPayload, $userId);
				return self::withBellListUrl($gdOut, $module, $leadId, $callbackAt);
			}
			if ($module === 'Leads') {
				$out = self::applyAction($leadId, 'hen_goi_lai', $payload, $userId);
				return self::withBellListUrl($out, $module, $leadId, $callbackAt);
			}
			$out = self::applyStageCare($module, $leadId, 'hen_goi_lai', $payload, $userId);
			return self::withBellListUrl($out, $module, $leadId, $callbackAt);
		}
		if ($action === 'da_xac_nhan' || $action === 'confirmed' || $action === 'answered') {
			self::cancelR1Schedules($module, $leadId);
			if ($module === 'Leads') {
				require_once 'modules/Leads/models/ModernService.php';
				$nextHint = $flow === 'gd14'
					? 'Đã nhận máy — tiếp tục xác minh / chăm sóc 990k'
					: ($flow === 'online'
						? 'Đã nhận máy — tiếp tục xác minh Online / Edubit'
						: 'Đã nhận máy — xác minh 3 câu / xếp lịch R2');
				try {
					Leads_ModernService::updateNextAction($leadId, $nextHint);
				} catch (Exception $e) {
					$adb = PearDatabase::getInstance();
					$adb->pquery(
						"UPDATE bace_lead_profile SET next_action = ?, modified_at = ? WHERE leadid = ?",
						array($nextHint, date('Y-m-d H:i:s'), $leadId)
					);
				}
				$logStep = $flow === 'gd14' ? '990k' : ($flow === 'online' ? 'Online' : 'R1');
				Vtiger_CareActivityService::log('Leads', $leadId, $logStep, 'Đã xác nhận đã gọi / nhận máy', '', $userId);
				$lead = Leads_ModernService::getLead((string) $leadId, $userId);
				return array(
					'success' => true,
					'action' => 'da_xac_nhan',
					'next' => 'verify_form',
					'flow' => $flow,
					'message' => $nextHint,
					'lead' => $lead,
					// Mở List Leads + sáng dòng (mk_focus) — đúng trải nghiệm khách yêu cầu.
					'detail_url' => self::bellListUrl($module, $leadId),
					'focus_url' => self::bellListUrl($module, $leadId),
				);
			}
			Vtiger_CareActivityService::log($module, $leadId, 'R1', 'Đã xác nhận đã gọi / nhận máy', '', $userId);
			return array(
				'success' => true,
				'action' => 'da_xac_nhan',
				'next' => 'done',
				'message' => 'Đã xác nhận đã gọi.',
				'detail_url' => self::bellListUrl($module, $leadId),
				'focus_url' => self::bellListUrl($module, $leadId),
			);
		}
		return array('success' => false, 'error' => 'Action không hợp lệ');
	}

	/**
	 * URL mở List + sáng dòng record (dùng cho action từ chuông).
	 * - Leads / Contacts / Potentials → mk_focus (list Leads hỗ trợ focus)
	 * - Module khác → mk_open_record
	 */
	public static function bellListUrl($module, $recordId) {
		$module = self::normalizeR1Module($module);
		$recordId = (int) $recordId;
		if ($recordId <= 0) {
			return 'index.php?module=Leads&view=List&app=SALES';
		}
		if ($module === 'Leads') {
			return 'index.php?module=Leads&view=List&app=SALES&mk_focus=' . $recordId;
		}
		return 'index.php?module=' . $module . '&view=List&app=SALES&mk_open_record=' . $recordId;
	}

	/**
	 * Gắn URL list + thông tin lịch hẹn vào kết quả action (chuông).
	 */
	protected static function withBellListUrl($out, $module, $recordId, $callbackAt = '') {
		if (!is_array($out)) {
			$out = array('success' => false, 'error' => 'Action không hợp lệ');
		}
		$out['detail_url'] = self::bellListUrl($module, $recordId);
		$out['focus_url'] = self::bellListUrl($module, $recordId);
		if ($callbackAt !== '') {
			$out['callback_at'] = $callbackAt;
			$out['callback_at_label'] = date('d/m/Y H:i', strtotime($callbackAt));
		}
		return $out;
	}

	protected static function resolveTaskAssignee($leadId, $userId = null) {
		global $current_user;
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT smownerid FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
			array((int) $leadId)
		);
		$owner = ($res && $adb->num_rows($res) > 0) ? (int) $adb->query_result($res, 0, 'smownerid') : 0;
		if ($owner > 0) {
			return $owner;
		}
		if ($userId) {
			return (int) $userId;
		}
		return !empty($current_user->id) ? (int) $current_user->id : 1;
	}

	/**
	 * Normalize datetime-local / ISO (2026-10-22T11:05) → Y-m-d H:i:s for strtotime.
	 */
	public static function normalizeCallbackDateTime($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}
		$raw = str_replace('T', ' ', $raw);
		if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw)) {
			$raw .= ':00';
		}
		$ts = strtotime($raw);
		if (!$ts) {
			return '';
		}
		return date('Y-m-d H:i:s', $ts);
	}

	protected static function resolveTaskDueAt($status, array $payload) {
		// Sale chọn giờ cụ thể → giữ nguyên, không snap khung 08:00–16:30.
		foreach (array('due_at', 'callback_at', 'follow_up_at') as $key) {
			if (!empty($payload[$key])) {
				$normalized = self::normalizeCallbackDateTime($payload[$key]);
				if ($normalized === '') {
					continue;
				}
				$ts = strtotime($normalized);
				if ($ts && $ts > time() - 3600) {
					return $normalized;
				}
			}
		}
		$classDate = isset($payload['class_date']) ? trim((string) $payload['class_date']) : '';
		if ($status === self::STATUS_DA_XN_LICH && $classDate !== '') {
			$ts = strtotime($classDate . ' 09:00:00');
			if ($ts && $ts > time()) {
				return date('Y-m-d H:i:s', $ts);
			}
		}
		// Không có giờ hẹn: dùng gap trong khung làm việc theo giai đoạn (admin settings).
		require_once 'modules/Vtiger/models/R1ReminderSettings.php';
		if (in_array($status, self::R1_TAGS, true)) {
			return Vtiger_R1ReminderSettings::addGapWithinBusinessHours(date('Y-m-d H:i:s'), null, 'r1');
		}
		if (in_array($status, array(self::STATUS_CHUA_XN_LICH, self::STATUS_HEN_LICH_LAI), true)) {
			return Vtiger_R1ReminderSettings::addGapWithinBusinessHours(date('Y-m-d H:i:s'), null, 'r2');
		}
		if ($status === self::STATUS_KHONG_THAM_GIA || $status === self::STATUS_NGUNG_CSKH_TAM) {
			return Vtiger_R1ReminderSettings::addGapWithinBusinessHours(date('Y-m-d H:i:s'), null, 'r3');
		}
		if ($status === self::STATUS_CHUYEN_CT) {
			return Vtiger_R1ReminderSettings::addGapWithinBusinessHours(date('Y-m-d H:i:s'), null, 'r4');
		}
		// Mặc định: ngày mai 09:00 (Sales/Admin chỉnh trên Calendar nếu cần).
		$tomorrow = strtotime('+1 day');
		return date('Y-m-d', $tomorrow) . ' 09:00:00';
	}

	/**
	 * Convert Lead → Opp khi đủ ĐK Offline + đã nhập Bước 2 (giờ/địa điểm).
	 * Chỉ tạo Opportunity, không tạo Contact.
	 */
	public static function tryConvertEligible($leadId, $userId = null) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return array('converted' => false, 'reason' => 'invalid');
		}
		if (!self::isOfflineStep2Ready($leadId)) {
			return array(
				'converted' => false,
				'skipped' => true,
				'reason' => 'await_step2',
			);
		}
		require_once 'modules/Leads/models/ConvertService.php';
		$status = Leads_ConvertService::getConversionStatus($leadId);
		if (empty($status['canConvert'])) {
			return array(
				'converted' => false,
				'reason' => 'already_opportunity',
				'skipped' => true,
				'potentialId' => isset($status['potentialId']) ? $status['potentialId'] : null,
			);
		}
		try {
			$opts = array(
				'create_account' => false,
				'create_contact' => false,
				'modules' => array('Potentials'),
				'order_category' => 'Internal',
			);
			if ($userId) {
				$opts['assigned_user_id'] = (int) $userId;
			}
			$res = Leads_ConvertService::convertLead($leadId, $opts);
			if (!empty($res['already_converted'])) {
				return array(
					'converted' => false,
					'reason' => 'already_opportunity',
					'skipped' => true,
					'potentialId' => isset($res['potentialId']) ? $res['potentialId'] : null,
				);
			}
			$ok = is_array($res) && !empty($res['success']);
			if ($ok) {
				try {
					$adb = PearDatabase::getInstance();
					$stRes = $adb->pquery(
						'SELECT offline_status FROM bace_lead_profile WHERE leadid = ?',
						array($leadId)
					);
					$st = ($stRes && $adb->num_rows($stRes) > 0)
						? trim((string) $adb->query_result($stRes, 0, 'offline_status'))
						: '';
					if ($st !== '') {
						self::syncOfflineStatusToPotential($leadId, $st, $userId);
					}
				} catch (Exception $eSync) {
					// best-effort
				}
			}
			return array(
				'converted' => $ok,
				'potentialId' => isset($res['potentialId']) ? $res['potentialId'] : null,
				'contactId' => isset($res['contactId']) ? $res['contactId'] : null,
				'redirect' => isset($res['redirect']) ? $res['redirect'] : '',
				'reason' => $ok ? 'ok' : 'convert_failed',
			);
		} catch (Exception $e) {
			return array('converted' => false, 'reason' => $e->getMessage());
		}
	}

	/**
	 * Bước 2 đủ để xuống Opp: đã XN lịch (hoặc hẹn lịch lại) + có giờ học.
	 */
	public static function isOfflineStep2Ready($leadId) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return false;
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT offline_status, offline_class_time
			 FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		if (!$res || $adb->num_rows($res) <= 0) {
			return false;
		}
		$st = trim((string) $adb->query_result($res, 0, 'offline_status'));
		if ($st !== self::STATUS_DA_XN_LICH && $st !== self::STATUS_HEN_LICH_LAI) {
			return false;
		}
		$time = trim((string) $adb->query_result($res, 0, 'offline_class_time'));
		return $time !== '';
	}

	protected static function leadIsOffline($leadId) {
		require_once 'modules/Leads/models/ModernService.php';
		$lead = Leads_ModernService::getLead((string) $leadId);
		if (!$lead || !is_array($lead)) {
			return false;
		}
		return self::isOfflineLead($lead, isset($lead['tags']) ? $lead['tags'] : array());
	}

	/**
	 * Chuẩn hoá SĐT VN → 0xxxxxxxxx (rỗng nếu không hợp lệ).
	 */
	public static function normalizeVnPhone($raw) {
		$digits = preg_replace('/\D+/', '', (string) $raw);
		if ($digits === '') {
			return '';
		}
		if (strpos($digits, '84') === 0 && strlen($digits) >= 11) {
			$digits = '0' . substr($digits, 2);
		}
		if (!preg_match('/^0[35789]\d{8}$/', $digits)) {
			return '';
		}
		return $digits;
	}

	/**
	 * Biến thể digits để so khớp cột phone (0… / 84… / không 0).
	 * @return string[]
	 */
	public static function phoneMatchVariants($phone) {
		$norm = self::normalizeVnPhone($phone);
		if ($norm === '') {
			$digits = preg_replace('/\D+/', '', (string) $phone);
			return $digits !== '' ? array($digits) : array();
		}
		$variants = array($norm, '84' . substr($norm, 1), substr($norm, 1));
		return array_values(array_unique($variants));
	}

	/**
	 * Gắn zalo_user_id lên lead Offline cùng SĐT (chỉ khi đang trống).
	 * Gọi từ OA webhook khi có phone + oa_user_id.
	 *
	 * @return array{updated:int,lead_ids:int[]}
	 */
	public static function linkZaloUserIdByPhone($phone, $oaUserId, $excludeLeadId = null) {
		self::installSchema();
		$oaUserId = trim((string) $oaUserId);
		$variants = self::phoneMatchVariants($phone);
		if ($oaUserId === '' || empty($variants)) {
			return array('updated' => 0, 'lead_ids' => array());
		}
		$adb = PearDatabase::getInstance();
		$ph = implode(',', array_fill(0, count($variants), '?'));
		$params = $variants;
		$sql = "SELECT p.leadid, p.zalo_user_id, p.offline_status, p.sheet_source
			FROM bace_lead_profile p
			INNER JOIN vtiger_crmentity ce ON ce.crmid = p.leadid AND ce.deleted = 0
			LEFT JOIN vtiger_leadaddress la ON la.leadaddressid = p.leadid
			WHERE p.is_modern = 1
			  AND REPLACE(REPLACE(REPLACE(REPLACE(IFNULL(la.phone,''),' ',''),'-',''),'.',''),'+','') IN ($ph)
			  AND (p.zalo_user_id IS NULL OR p.zalo_user_id = '')
			  AND (
				(p.offline_status IS NOT NULL AND p.offline_status <> '')
				OR IFNULL(p.sheet_source, 0) = 1
				OR EXISTS (
					SELECT 1 FROM vtiger_freetagged_objects fo
					INNER JOIN vtiger_freetags t ON t.id = fo.tag_id
					WHERE fo.object_id = p.leadid
					  AND (LOWER(t.tag) = 'mien_phi_offline' OR LOWER(t.tag) LIKE 'offline_%')
				)
			  )";
		if ($excludeLeadId) {
			$sql .= ' AND p.leadid != ?';
			$params[] = (int) $excludeLeadId;
		}
		$res = $adb->pquery($sql, $params);
		$updated = array();
		$now = date('Y-m-d H:i:s');
		if ($res) {
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$leadId = (int) $adb->query_result($res, $i, 'leadid');
				if ($leadId <= 0) {
					continue;
				}
				$adb->pquery(
					'UPDATE bace_lead_profile SET
						zalo_user_id = ?,
						offline_oa_scanned_at = COALESCE(NULLIF(offline_oa_scanned_at, \'0000-00-00 00:00:00\'), ?),
						modified_at = ?
					 WHERE leadid = ?
					 AND (zalo_user_id IS NULL OR zalo_user_id = \'\')',
					array($oaUserId, $now, $now, $leadId)
				);
				$updated[] = $leadId;
			}
		}
		return array('updated' => count($updated), 'lead_ids' => $updated);
	}

	/**
	 * Lazy: nếu lead thiếu OA id, copy từ lead khác cùng SĐT đã có id.
	 * @return string zalo_user_id (có thể rỗng)
	 */
	public static function ensureZaloUserId($leadId) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return '';
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT p.zalo_user_id, la.phone
			 FROM bace_lead_profile p
			 LEFT JOIN vtiger_leadaddress la ON la.leadaddressid = p.leadid
			 WHERE p.leadid = ? LIMIT 1',
			array($leadId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return '';
		}
		$cur = trim((string) $adb->query_result($res, 0, 'zalo_user_id'));
		if ($cur !== '') {
			return $cur;
		}
		$phone = (string) $adb->query_result($res, 0, 'phone');
		$variants = self::phoneMatchVariants($phone);
		if (empty($variants)) {
			return '';
		}
		$ph = implode(',', array_fill(0, count($variants), '?'));
		$params = $variants;
		$params[] = $leadId;
		$peer = $adb->pquery(
			"SELECT p.zalo_user_id
			 FROM bace_lead_profile p
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.leadid AND ce.deleted = 0
			 LEFT JOIN vtiger_leadaddress la ON la.leadaddressid = p.leadid
			 WHERE p.is_modern = 1
			   AND p.zalo_user_id IS NOT NULL AND p.zalo_user_id <> ''
			   AND REPLACE(REPLACE(REPLACE(REPLACE(IFNULL(la.phone,''),' ',''),'-',''),'.',''),'+','') IN ($ph)
			   AND p.leadid != ?
			 ORDER BY (CASE WHEN p.online_path = 'oa' THEN 0 ELSE 1 END), p.leadid DESC
			 LIMIT 1",
			$params
		);
		if (!$peer || $adb->num_rows($peer) < 1) {
			return '';
		}
		$uid = trim((string) $adb->query_result($peer, 0, 'zalo_user_id'));
		if ($uid === '') {
			return '';
		}
		$adb->pquery(
			'UPDATE bace_lead_profile SET zalo_user_id = ?, modified_at = ? WHERE leadid = ?
			 AND (zalo_user_id IS NULL OR zalo_user_id = \'\')',
			array($uid, date('Y-m-d H:i:s'), $leadId)
		);
		return $uid;
	}

	/**
	 * Đăng ký cron Step2 + Step4 (15 phút) vào vtiger_cron_task.
	 */
	public static function registerReminderCrons() {
		require_once 'vtlib/Vtiger/Cron.php';
		$jobs = array(
			array(
				'name' => 'OfflineGd11Step2Reminders',
				'handler' => 'cron/modules/Leads/OfflineGd11Step2Reminders.service',
				'desc' => 'GD 1.1 Bước 2 — nhắc trước lớp (OA/Calendar)',
			),
			array(
				'name' => 'OfflineGd11Step4Reminders',
				'handler' => 'cron/modules/Leads/OfflineGd11Step4Reminders.service',
				'desc' => 'GD 1.1 Bước 4 — CSKH sau lớp / no-show',
			),
			array(
				'name' => 'LeadRetentionLifecycle',
				'handler' => 'cron/modules/Leads/LeadRetentionLifecycle.service',
				'desc' => 'Leads — Ngưng CSKH 30 ngày → thùng rác; thùng rác 30 ngày → xóa vĩnh viễn',
				'freq' => 86400,
			),
			array(
				'name' => 'OfflineClassSessions',
				'handler' => 'cron/modules/Leads/OfflineClassSessions.service',
				'desc' => 'Lớp Offline — nhắc huỷ kích hoạt sau 3h; tự huỷ lúc 22:00',
				'freq' => 900,
			),
		);
		foreach ($jobs as $job) {
			$existing = Vtiger_Cron::getInstance($job['name']);
			if ($existing) {
				continue;
			}
			$freq = isset($job['freq']) ? (int) $job['freq'] : 900;
			Vtiger_Cron::register($job['name'], $job['handler'], $freq, 'Leads', 1, 0, $job['desc']);
		}
	}

	public static function setClassDatePublic($leadId, $classDate) {
		self::setClassDate($leadId, $classDate);
	}

	/**
	 * Bước 3 — Admin check-in tại máy điểm danh (Opp). Không gửi OA.
	 * @param string $action da_tham_gia|khong_tham_gia
	 * @param array $opts skip_admin_check=true khi webhook OA tự điểm danh
	 */
	public static function checkinFromPotential($potentialId, $action, $userId = null, array $opts = array()) {
		global $current_user;
		$potentialId = (int) $potentialId;
		$action = strtolower(trim((string) $action));
		if ($potentialId <= 0) {
			return array('success' => false, 'error' => 'Thiếu opportunity id');
		}
		if (!in_array($action, array('da_tham_gia', 'khong_tham_gia'), true)) {
			return array('success' => false, 'error' => 'Action check-in không hợp lệ');
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		$isAdmin = !empty($current_user->is_admin) && $current_user->is_admin === 'on';
		$skipAdmin = !empty($opts['skip_admin_check']);
		if (!$skipAdmin && !$isAdmin) {
			return array('success' => false, 'error' => 'Chỉ Admin được điểm danh lớp Offline (Bước 3).');
		}

		require_once 'modules/Leads/models/ConvertService.php';
		$leadId = (int) Leads_ConvertService::getLinkedLeadIdByPotential($potentialId);
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Opp chưa gắn Lead Offline');
		}

		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT offline_status FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		$cur = ($res && $adb->num_rows($res) > 0)
			? trim((string) $adb->query_result($res, 0, 'offline_status')) : '';
		$eligible = array(
			self::STATUS_DA_XN_LICH,
			self::STATUS_HEN_LICH_LAI,
		);
		if ($cur === self::STATUS_DA_THAM_GIA || $cur === self::STATUS_KHONG_THAM_GIA) {
			return array(
				'success' => false,
				'error' => 'Đã ghi nhận tham gia · không chọn lại.',
				'offline_status' => $cur,
				'locked' => true,
			);
		}
		if ($cur === '' || !in_array($cur, $eligible, true)) {
			return array(
				'success' => false,
				'error' => 'Chỉ điểm danh khi đã xác nhận lịch Offline.',
				'offline_status' => $cur,
			);
		}

		$out = self::applyAction($leadId, $action, array(), $userId);
		if (empty($out['success'])) {
			return $out;
		}
		$sync = self::syncOfflineStatusToPotential($leadId, isset($out['status']) ? $out['status'] : '', $userId);
		$step4 = null;
		try {
			require_once 'modules/Leads/models/OfflineGd11Step4Service.php';
			$step4Status = ($action === 'da_tham_gia')
				? self::STATUS_DA_THAM_GIA
				: self::STATUS_KHONG_THAM_GIA;
			$step4 = Leads_OfflineGd11Step4Service::onAttendanceRecorded(
				$leadId,
				$step4Status,
				$userId
			);
		} catch (Exception $e) {
			$step4 = array('success' => false, 'error' => $e->getMessage());
		}
		$out['potential_id'] = $potentialId;
		$out['lead_id'] = $leadId;
		$out['opp_tags'] = isset($sync['tags']) ? $sync['tags'] : array();
		$out['checked_in_at'] = ($action === 'da_tham_gia') ? date('c') : '';
		$out['step4'] = $step4;
		if ($action === 'da_tham_gia') {
			$out['oa_qr'] = self::getOaQrForLead($leadId);
		}
		return $out;
	}

	/**
	 * Cột điểm rơi theo giai đoạn (Lead / Opp / Contact độc lập, reset khi sang giai đoạn mới).
	 */
	protected static function stageCareColumns() {
		return array(
			'offline_status' => "VARCHAR(48) DEFAULT NULL",
			'offline_r1_contact' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r1_hen_goi' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r1_khong_nghe' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r1_sai_tt' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r2_schedule' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r3_class' => "TINYINT(1) NOT NULL DEFAULT 0",
			'offline_r4_transfer' => "TINYINT(1) NOT NULL DEFAULT 0",
		);
	}

	protected static function stageCareTable($module) {
		if ($module === 'Potentials') {
			return array('table' => 'bace_potential_profile', 'pk' => 'potentialid', 'warm' => 'pot_care_cols1');
		}
		if ($module === 'Contacts') {
			return array('table' => 'bace_contact_profile', 'pk' => 'contactid', 'warm' => 'contact_care_cols1');
		}
		return null;
	}

	public static function ensureStageCareSchema($module) {
		$meta = self::stageCareTable($module);
		if (!$meta) {
			return false;
		}
		require_once 'modules/Leads/models/ModernService.php';
		if (Leads_ModernService::schemaWarm($meta['warm'])) {
			return true;
		}
		$adb = PearDatabase::getInstance();
		if ($module === 'Potentials') {
			require_once 'modules/Potentials/models/ModernService.php';
			Potentials_ModernService::ensureProfileSchema($adb);
		} else {
			require_once 'modules/Contacts/models/ModernService.php';
			Contacts_ModernService::ensureBusinessModelSchema($adb);
		}
		foreach (self::stageCareColumns() as $name => $def) {
			$res = $adb->pquery("SHOW COLUMNS FROM {$meta['table']} LIKE ?", array($name));
			if (!$res || $adb->num_rows($res) < 1) {
				$adb->pquery("ALTER TABLE {$meta['table']} ADD COLUMN {$name} {$def}", array());
			}
		}
		Leads_ModernService::markSchemaWarm($meta['warm']);
		return true;
	}

	protected static function ensureStageCareRow($module, $recordId) {
		$meta = self::stageCareTable($module);
		$recordId = (int) $recordId;
		if (!$meta || $recordId <= 0) {
			return;
		}
		self::ensureStageCareSchema($module);
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery("SELECT {$meta['pk']} FROM {$meta['table']} WHERE {$meta['pk']} = ?", array($recordId));
		if ($res && $adb->num_rows($res) > 0) {
			return;
		}
		$adb->pquery(
			"INSERT INTO {$meta['table']} ({$meta['pk']}, modified_at) VALUES (?, ?)",
			array($recordId, date('Y-m-d H:i:s'))
		);
	}

	protected static function loadStageCareRow($module, $recordId) {
		$meta = self::stageCareTable($module);
		$recordId = (int) $recordId;
		if (!$meta || $recordId <= 0) {
			return array();
		}
		self::ensureStageCareRow($module, $recordId);
		$adb = PearDatabase::getInstance();
		$cols = array_keys(self::stageCareColumns());
		$res = $adb->pquery(
			'SELECT ' . implode(', ', $cols) . " FROM {$meta['table']} WHERE {$meta['pk']} = ?",
			array($recordId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return array();
		}
		return $adb->query_result_rowdata($res, 0);
	}

	/**
	 * Chăm sóc R1–R4 trên Opp/Contact — điểm rơi độc lập từng giai đoạn, không cần lead nguồn.
	 */
	public static function applyStageCare($module, $recordId, $action, array $payload = array(), $userId = null) {
		global $current_user;
		$module = trim((string) $module);
		$recordId = (int) $recordId;
		$action = strtolower(trim((string) $action));
		$meta = self::stageCareTable($module);
		if (!$meta || $recordId <= 0) {
			return array('success' => false, 'error' => 'Thiếu bản ghi chăm sóc');
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		$map = array(
			// Contacts vẫn dùng R1; Opp UI đã thay hẳn 4 nút R2–R4 + Ngưng.
			'hen_goi_lai' => self::STATUS_HEN_GOI_LAI,
			'khong_nghe_may' => self::STATUS_KHONG_NGHE_MAY,
			'sai_thong_tin' => self::STATUS_SAI_THONG_TIN,
			// R2 — Không chốt được lịch học
			'khong_chot_lich' => self::STATUS_CHUA_XN_LICH,
			'chua_xac_nhan_lich' => self::STATUS_CHUA_XN_LICH,
			'hen_lich_lai' => self::STATUS_HEN_LICH_LAI,
			// R3 — Đã xếp lớp nhưng không có mặt
			'khong_tham_gia' => self::STATUS_KHONG_THAM_GIA,
			// R4 + dừng
			'chuyen_chuong_trinh' => self::STATUS_CHUYEN_CT,
			'ngung_cskh' => self::STATUS_NGUNG_CSKH,
		);
		if (!isset($map[$action])) {
			return array('success' => false, 'error' => 'Action không hợp lệ');
		}
		$status = $map[$action];
		$drop = '';
		self::ensureStageCareRow($module, $recordId);
		$adb = PearDatabase::getInstance();
		$row = self::loadStageCareRow($module, $recordId);
		$r1Map = array(
			self::STATUS_HEN_GOI_LAI => 'offline_r1_hen_goi',
			self::STATUS_KHONG_NGHE_MAY => 'offline_r1_khong_nghe',
			self::STATUS_SAI_THONG_TIN => 'offline_r1_sai_tt',
		);
		$bumpCount = 0;
		$sets = array();
		$params = array();
		if (isset($r1Map[$status])) {
			$maxR1 = self::counterMaxFor('r1');
			$col = $r1Map[$status];
			$cur = isset($row[$col]) ? (int) $row[$col] : 0;
			if ($cur >= $maxR1) {
				$labels = self::statusLabels();
				$lab = isset($labels[$status]) ? $labels[$status] : $status;
				return array(
					'success' => false,
					'error' => $lab . ' đã hết ' . $maxR1 . ' lượt. Chọn điểm rơi khác hoặc Ngưng chăm sóc.',
				);
			}
			$bumpCount = $cur + 1;
			$h = isset($row['offline_r1_hen_goi']) ? (int) $row['offline_r1_hen_goi'] : 0;
			$k = isset($row['offline_r1_khong_nghe']) ? (int) $row['offline_r1_khong_nghe'] : 0;
			$s = isset($row['offline_r1_sai_tt']) ? (int) $row['offline_r1_sai_tt'] : 0;
			if ($col === 'offline_r1_hen_goi') {
				$h = $bumpCount;
			} elseif ($col === 'offline_r1_khong_nghe') {
				$k = $bumpCount;
			} else {
				$s = $bumpCount;
			}
			$sets[] = "{$col} = ?";
			$params[] = $bumpCount;
			$sets[] = 'offline_r1_contact = ?';
			$params[] = $h + $k + $s;
			if ($h >= $maxR1 && $k >= $maxR1 && $s >= $maxR1) {
				$status = self::STATUS_NGUNG_CSKH;
				$drop = 'R1';
			}
		} elseif ($status === self::STATUS_HEN_LICH_LAI || $status === self::STATUS_CHUA_XN_LICH) {
			$maxR2 = self::counterMaxFor('r2');
			$cur = isset($row['offline_r2_schedule']) ? (int) $row['offline_r2_schedule'] : 0;
			$bumpCount = min($maxR2, $cur + 1);
			$sets[] = 'offline_r2_schedule = ?';
			$params[] = $bumpCount;
			if ($bumpCount >= $maxR2) {
				$status = self::STATUS_NGUNG_CSKH;
				$drop = 'R2';
			}
		} elseif ($status === self::STATUS_KHONG_THAM_GIA) {
			$maxR3 = self::counterMaxFor('r3');
			$cur = isset($row['offline_r3_class']) ? (int) $row['offline_r3_class'] : 0;
			$bumpCount = min($maxR3, $cur + 1);
			$sets[] = 'offline_r3_class = ?';
			$params[] = $bumpCount;
			if ($bumpCount >= $maxR3) {
				$status = self::STATUS_NGUNG_CSKH;
				$drop = 'R3';
			}
		} elseif ($status === self::STATUS_CHUYEN_CT) {
			$maxR4 = self::counterMaxFor('r4');
			$cur = isset($row['offline_r4_transfer']) ? (int) $row['offline_r4_transfer'] : 0;
			$bumpCount = min($maxR4, $cur + 1);
			$sets[] = 'offline_r4_transfer = ?';
			$params[] = $bumpCount;
			if ($bumpCount >= $maxR4) {
				$status = self::STATUS_NGUNG_CSKH;
				$drop = 'R4';
			}
		}
		$sets[] = 'offline_status = ?';
		$params[] = $status;
		$sets[] = 'modified_at = ?';
		$params[] = date('Y-m-d H:i:s');
		$params[] = $recordId;
		$adb->pquery(
			"UPDATE {$meta['table']} SET " . implode(', ', $sets) . " WHERE {$meta['pk']} = ?",
			$params
		);

		$labels = self::statusLabels();
		$historyLabel = isset($labels[$status]) ? $labels[$status] : $status;
		if ($bumpCount > 0) {
			$historyLabel .= ' · lần ' . $bumpCount . '/3';
		}
		$salesNote = isset($payload['note']) ? trim((string) $payload['note']) : '';
		$history = array();
		try {
			require_once 'modules/Vtiger/models/CareActivityService.php';
			Vtiger_CareActivityService::log(
				$module,
				$recordId,
				$drop !== '' ? $drop : $status,
				$historyLabel,
				$salesNote,
				$userId
			);
			$history = Vtiger_CareActivityService::listFor($module, $recordId, 6);
		} catch (Exception $e) {
			// ignore
		}
		$calendarMeta = null;
		if (isset($r1Map[$status]) && $drop === '' && in_array($status, self::R1_TAGS, true)) {
			try {
				$calendarMeta = self::scheduleR1FollowUp($recordId, $status, $payload, $userId, $module);
			} catch (Exception $e) {
				$calendarMeta = array('success' => false, 'error' => $e->getMessage());
			} catch (Throwable $e) {
				$calendarMeta = array('success' => false, 'error' => $e->getMessage());
			}
		} elseif ($status === self::STATUS_NGUNG_CSKH || $drop === 'R1') {
			try {
				self::cancelR1Schedules($module, $recordId);
			} catch (Exception $e) {
				// ignore
			}
		}

		$snapRow = self::loadStageCareRow($module, $recordId);
		$lead = array_merge(
			array('id' => (string) $recordId, 'crmid' => $recordId),
			self::profileBlock($snapRow, false)
		);
		return array(
			'success' => true,
			'status' => $status,
			'status_label' => isset($labels[$status]) ? $labels[$status] : $status,
			'drop' => $drop,
			'calendar' => $calendarMeta,
			'lead' => $lead,
			'care_history' => $history,
		);
	}

	/**
	 * Opp — điểm rơi R1–R4 trên chính Opp (reset theo giai đoạn, không bắt buộc lead nguồn).
	 */
	public static function applyFromPotential($potentialId, $action, array $payload = array(), $userId = null) {
		global $current_user;
		$potentialId = (int) $potentialId;
		$action = strtolower(trim((string) $action));
		if ($potentialId <= 0) {
			return array('success' => false, 'error' => 'Thiếu opportunity id');
		}
		if ($action === '') {
			return array('success' => false, 'error' => 'Thiếu action Offline');
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}

		$out = self::applyStageCare('Potentials', $potentialId, $action, $payload, $userId);
		if (empty($out['success'])) {
			return $out;
		}
		$oppTags = array();
		try {
			require_once 'modules/Vtiger/models/CareTagMap.php';
			$statusTag = isset($out['status']) ? $out['status'] : '';
			$tagAction = ($statusTag === self::STATUS_NGUNG_CSKH) ? 'ngung_cskh' : $action;
			$attached = Vtiger_CareTagMap::attachCareTag(
				'Potentials',
				$potentialId,
				$tagAction,
				$userId,
				$statusTag
			);
			$oppTags = isset($attached['tags']) ? $attached['tags'] : array();
			if (!empty($attached['tag'])) {
				$out['care_tag'] = $attached['tag'];
			}
		} catch (Exception $e) {
			// tag sync best-effort
		}
		$out['potential_id'] = $potentialId;
		$out['lead_id'] = 0;
		$out['opp_tags'] = $oppTags;
		return $out;
	}

	/**
	 * Contact — điểm rơi R1–R4 trên chính Khách hàng (không cần lead nguồn).
	 */
	public static function applyFromContact($contactId, $action, array $payload = array(), $userId = null) {
		$contactId = (int) $contactId;
		$action = strtolower(trim((string) $action));
		$out = self::applyStageCare('Contacts', $contactId, $action, $payload, $userId);
		if (empty($out['success'])) {
			return $out;
		}
		try {
			require_once 'modules/Vtiger/models/CareTagMap.php';
			$statusTag = isset($out['status']) ? $out['status'] : '';
			$tagAction = ($statusTag === self::STATUS_NGUNG_CSKH) ? 'ngung_cskh' : $action;
			$attached = Vtiger_CareTagMap::attachCareTag(
				'Contacts',
				$contactId,
				$tagAction,
				$userId,
				$statusTag
			);
			$out['tags'] = isset($attached['tags']) ? $attached['tags'] : array();
			if (!empty($attached['tag'])) {
				$out['care_tag'] = $attached['tag'];
			}
		} catch (Exception $e) {
			// tag sync best-effort
		}
		return $out;
	}

	/**
	 * Link / QR Zalo OA cho quầy check-in (Bước 3).
	 * @return array
	 */
	public static function getOaQrForLead($leadId) {
		$leadId = (int) $leadId;
		$out = array(
			'lead_id' => $leadId,
			'phone' => '',
			'zalo_user_id' => '',
			'scanned' => false,
			'scanned_at' => '',
			'note' => '',
			'follow_url' => '',
			'qr_image_url' => '',
			'oa_id' => '',
			'oa_name' => '',
			'instructions' => array(
				'«Làm mới trạng thái»: kiểm tra lại xem khách đã quét QR / điền form chưa — nếu CRM đã khớp SĐT thì hiện OA id.',
				'«Không dùng Zalo»: ghi chú khách không có Zalo, vẫn cho vào lớp; liên hệ sau qua SĐT đăng ký.',
				'«Không chịu quét»: ghi chú khách từ chối quét QR form tại quầy (để Sales phụ trách xử lý tiếp).',
			),
		);
		if ($leadId <= 0) {
			return $out;
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT p.zalo_user_id, p.offline_oa_scanned_at, p.offline_oa_scan_note, la.phone
			 FROM bace_lead_profile p
			 LEFT JOIN vtiger_leadaddress la ON la.leadaddressid = p.leadid
			 WHERE p.leadid = ? LIMIT 1',
			array($leadId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			$uid = trim((string) $adb->query_result($res, 0, 'zalo_user_id'));
			$out['zalo_user_id'] = $uid;
			$out['scanned'] = ($uid !== '');
			$scannedAt = trim((string) $adb->query_result($res, 0, 'offline_oa_scanned_at'));
			if ($scannedAt !== '' && $scannedAt !== '0000-00-00 00:00:00') {
				$out['scanned_at'] = date('c', strtotime($scannedAt));
			} elseif ($uid !== '') {
				$out['scanned_at'] = date('c');
			}
			$out['note'] = trim((string) $adb->query_result($res, 0, 'offline_oa_scan_note'));
			$out['phone'] = trim((string) $adb->query_result($res, 0, 'phone'));
		}

		$follow = self::resolveOaFollowUrl();
		$out['follow_url'] = $follow['url'];
		$out['oa_id'] = $follow['oa_id'];
		$out['oa_name'] = $follow['oa_name'];
		// Ưu tiên QR form tĩnh (mở form điền thông tin), không generate từ follow OA.
		$out['qr_image_url'] = self::offlineOaFormQrImageUrl();
		if ($out['qr_image_url'] === '' && $out['follow_url'] !== '') {
			$out['qr_image_url'] = 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&data='
				. rawurlencode($out['follow_url']);
		}
		return $out;
	}

	/**
	 * QR form Offline tại quầy (asset trong layouts).
	 * @return string
	 */
	public static function offlineOaFormQrImageUrl() {
		global $site_URL;
		$rel = 'layouts/v7/modules/Potentials/resources/offline-oa-form-qr.png';
		$abs = $rel;
		if (defined('ROOT_DIRECTORY')) {
			$abs = rtrim(ROOT_DIRECTORY, '/\\') . '/' . $rel;
		} elseif (!empty($_SERVER['DOCUMENT_ROOT'])) {
			$candidate = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/' . $rel;
			if (is_file($candidate)) {
				$abs = $candidate;
			}
		}
		if (!is_file($abs) && is_file($rel)) {
			$abs = $rel;
		}
		if (!is_file($abs)) {
			return '';
		}
		$ver = (string) @filemtime($abs);
		$base = !empty($site_URL) ? rtrim((string) $site_URL, '/') : '';
		$path = '/' . ltrim($rel, '/') . ($ver !== '' ? ('?v=' . $ver) : '');
		return $base !== '' ? ($base . $path) : $path;
	}

	/**
	 * @return array{url:string,oa_id:string,oa_name:string}
	 */
	public static function resolveOaFollowUrl() {
		$out = array('url' => '', 'oa_id' => '', 'oa_name' => '');
		try {
			require_once 'modules/Vtiger/helpers/NkApiConnection.php';
			$row = NkApiConnection::getRow('zalo_oa');
			$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
			$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
			$oaId = isset($creds['oa_id']) ? trim((string) $creds['oa_id']) : '';
			if ($oaId === '' && isset($extra['oa_id'])) {
				$oaId = trim((string) $extra['oa_id']);
			}
			$out['oa_id'] = $oaId;
			$out['oa_name'] = isset($extra['oa_name']) ? trim((string) $extra['oa_name']) : '';
			$custom = '';
			if (!empty($extra['follow_url'])) {
				$custom = trim((string) $extra['follow_url']);
			} elseif (!empty($creds['follow_url'])) {
				$custom = trim((string) $creds['follow_url']);
			}
			if ($custom !== '') {
				$out['url'] = $custom;
			} elseif ($oaId !== '') {
				$out['url'] = 'https://zalo.me/' . rawurlencode($oaId);
			}
		} catch (Exception $e) {
			// ignore
		}
		return $out;
	}

	/**
	 * Opp list — lấy / làm mới trạng thái QR OA sau check-in.
	 */
	public static function getOaQrFromPotential($potentialId) {
		$potentialId = (int) $potentialId;
		if ($potentialId <= 0) {
			return array('success' => false, 'error' => 'Thiếu opportunity id');
		}
		require_once 'modules/Leads/models/ConvertService.php';
		$leadId = (int) Leads_ConvertService::getLinkedLeadIdByPotential($potentialId);
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Opp chưa gắn Lead Offline');
		}
		// Thử sync OA id từ lead Online cùng SĐT (nếu khách vừa quét).
		self::ensureZaloUserId($leadId);
		$qr = self::getOaQrForLead($leadId);
		$qr['success'] = true;
		$qr['potential_id'] = $potentialId;
		return $qr;
	}

	/**
	 * Ghi chú quầy: không dùng Zalo / không chịu quét / ghi chú khác.
	 * @param string $noteKind no_zalo|refused|custom
	 */
	public static function saveOaScanNoteFromPotential($potentialId, $noteKind, $customNote = '', $userId = null) {
		global $current_user;
		$potentialId = (int) $potentialId;
		$noteKind = strtolower(trim((string) $noteKind));
		if ($potentialId <= 0) {
			return array('success' => false, 'error' => 'Thiếu opportunity id');
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		require_once 'modules/Leads/models/ConvertService.php';
		$leadId = (int) Leads_ConvertService::getLinkedLeadIdByPotential($potentialId);
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Opp chưa gắn Lead Offline');
		}
		self::installSchema();
		$note = '';
		if ($noteKind === 'no_zalo') {
			$note = 'khách không dùng Zalo, liên hệ qua số điện thoại';
		} elseif ($noteKind === 'refused') {
			$note = 'khách có Zalo nhưng không chịu quét QR OA tại quầy';
		} else {
			$note = trim(decode_html((string) $customNote));
			if ($note === '') {
				return array('success' => false, 'error' => 'Thiếu ghi chú');
			}
			if (function_exists('mb_substr')) {
				$note = mb_substr($note, 0, 250);
			} else {
				$note = substr($note, 0, 250);
			}
		}
		$adb = PearDatabase::getInstance();
		$now = date('Y-m-d H:i:s');
		$adb->pquery(
			'UPDATE bace_lead_profile SET offline_oa_scan_note = ?, modified_at = ? WHERE leadid = ?',
			array($note, $now, $leadId)
		);
		// Append CRM description best-effort
		try {
			$lead = Vtiger_Record_Model::getInstanceById($leadId, 'Leads');
			$desc = trim(decode_html((string) $lead->get('description')));
			$line = '[Bước 3 OA] ' . $note . ' (' . $now . ')';
			$lead->set('mode', 'edit');
			$lead->set('description', $desc === '' ? $line : ($desc . "\n" . $line));
			$lead->save();
		} catch (Exception $e) {
			// ignore
		}
		$qr = self::getOaQrForLead($leadId);
		$qr['success'] = true;
		$qr['potential_id'] = $potentialId;
		$qr['saved_note'] = $note;
		return $qr;
	}

	/**
	 * Opp list — sau Không tham gia: Hẹn lịch lại / Chốt lịch mới.
	 * @param string $action hen_lich_lai|chot_lich_moi
	 */
	public static function rescheduleFromPotential($potentialId, $action, array $payload = array(), $userId = null) {
		global $current_user;
		$potentialId = (int) $potentialId;
		$action = strtolower(trim((string) $action));
		if ($potentialId <= 0) {
			return array('success' => false, 'error' => 'Thiếu opportunity id');
		}
		if (!in_array($action, array('hen_lich_lai', 'chot_lich_moi'), true)) {
			return array('success' => false, 'error' => 'Action xếp lịch lại không hợp lệ');
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}

		require_once 'modules/Leads/models/ConvertService.php';
		$leadId = (int) Leads_ConvertService::getLinkedLeadIdByPotential($potentialId);
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Opp chưa gắn Lead Offline');
		}

		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT offline_status FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		$cur = ($res && $adb->num_rows($res) > 0)
			? trim((string) $adb->query_result($res, 0, 'offline_status')) : '';
		$allowedFrom = array(
			self::STATUS_KHONG_THAM_GIA,
			self::STATUS_HEN_LICH_LAI,
			self::STATUS_DA_XN_LICH,
			self::STATUS_NGUNG_CSKH_TAM,
		);
		if ($cur === '' || !in_array($cur, $allowedFrom, true)) {
			return array(
				'success' => false,
				'error' => 'Chỉ xếp lịch lại khi Không tham gia / Đã XN lịch / Hẹn lịch lại.',
				'offline_status' => $cur,
			);
		}

		require_once 'modules/Leads/models/OfflineGd11Step2Service.php';
		$out = Leads_OfflineGd11Step2Service::applyAction($leadId, $action, $payload, $userId);
		if (empty($out['success'])) {
			return $out;
		}
		$status = isset($out['status']) ? $out['status'] : '';
		if ($status === '' && isset($out['lead']['offline_status'])) {
			$status = $out['lead']['offline_status'];
		}
		if ($status === '') {
			$res2 = $adb->pquery(
				'SELECT offline_status FROM bace_lead_profile WHERE leadid = ?',
				array($leadId)
			);
			$status = ($res2 && $adb->num_rows($res2) > 0)
				? trim((string) $adb->query_result($res2, 0, 'offline_status')) : '';
		}
		$sync = self::syncOfflineStatusToPotential($leadId, $status, $userId);
		$out['potential_id'] = $potentialId;
		$out['lead_id'] = $leadId;
		$out['opp_tags'] = isset($sync['tags']) ? $sync['tags'] : array();
		$out['checked_in_at'] = '';
		return $out;
	}

	/**
	 * Đồng bộ tag trạng thái Offline lên Opportunity (list Opp đọc tags trên Potentials).
	 */
	public static function syncOfflineStatusToPotential($leadId, $statusTag, $userId = null) {
		global $current_user;
		$leadId = (int) $leadId;
		$statusTag = strtolower(trim((string) $statusTag));
		if ($leadId <= 0 || $statusTag === '' || !in_array($statusTag, self::STATUS_TAGS, true)) {
			return array('success' => false, 'tags' => array());
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT potential_id FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		$potentialId = ($res && $adb->num_rows($res) > 0)
			? (int) $adb->query_result($res, 0, 'potential_id') : 0;
		if ($potentialId <= 0) {
			return array('success' => false, 'tags' => array());
		}
		try {
			require_once 'modules/Vtiger/models/CareTagMap.php';
			require_once 'modules/Potentials/models/ModernService.php';
			$statusToAction = array(
				self::STATUS_HEN_GOI_LAI => 'hen_goi_lai',
				self::STATUS_KHONG_NGHE_MAY => 'khong_nghe_may',
				self::STATUS_SAI_THONG_TIN => 'sai_thong_tin',
				self::STATUS_CHUA_XN_LICH => 'khong_chot_lich',
				self::STATUS_HEN_LICH_LAI => 'hen_lich_lai',
				self::STATUS_KHONG_THAM_GIA => 'khong_tham_gia',
				self::STATUS_CHUYEN_CT => 'chuyen_chuong_trinh',
				self::STATUS_NGUNG_CSKH => 'ngung_cskh',
			);
			$actionGuess = isset($statusToAction[$statusTag]) ? $statusToAction[$statusTag] : '';
			$attachTag = $actionGuess !== ''
				? Vtiger_CareTagMap::resolve('Potentials', $actionGuess, $statusTag)
				: $statusTag;
			$attached = Vtiger_CareTagMap::attachCareTag('Potentials', $potentialId, $actionGuess !== '' ? $actionGuess : 'ngung_cskh', $userId, $attachTag);
			$tags = isset($attached['tags']) ? $attached['tags'] : array();
			if ($statusTag === self::STATUS_DA_THAM_GIA && !in_array('da_tg_free', array_map('strtolower', $tags), true)) {
				$tags[] = 'da_tg_free';
				$saved = Potentials_ModernService::saveTags($potentialId, $tags, $userId);
				$tags = isset($saved['tags']) ? $saved['tags'] : $tags;
			}
			return array(
				'success' => !empty($attached['success']),
				'tags' => $tags,
				'potential_id' => $potentialId,
			);
		} catch (Exception $e) {
			return array('success' => false, 'tags' => array(), 'error' => $e->getMessage());
		}
	}

	protected static function setCheckedInAt($leadId, $datetimeOrNull) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return;
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'UPDATE bace_lead_profile SET offline_checked_in_at = ?, modified_at = ? WHERE leadid = ?',
			array($datetimeOrNull, date('Y-m-d H:i:s'), $leadId)
		);
	}

	protected static function setClassDate($leadId, $classDate) {
		$ts = strtotime($classDate);
		if (!$ts) {
			return;
		}
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'UPDATE bace_lead_profile SET offline_class_date = ?, modified_at = ? WHERE leadid = ?',
			array(date('Y-m-d', $ts), date('Y-m-d H:i:s'), (int) $leadId)
		);
	}

	/**
	 * Lưu giờ hẹn gọi lại (chuông / modal chăm sóc).
	 * Rỗng → xoá lịch.
	 */
	public static function setCallbackAt($leadId, $callbackAt) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return false;
		}
		self::installSchema();
		$normalized = self::normalizeCallbackDateTime($callbackAt);
		$adb = PearDatabase::getInstance();
		if ($normalized === '') {
			$adb->pquery(
				'UPDATE bace_lead_profile SET offline_callback_at = NULL, modified_at = ? WHERE leadid = ?',
				array(date('Y-m-d H:i:s'), $leadId)
			);
			return true;
		}
		$adb->pquery(
			'UPDATE bace_lead_profile SET offline_callback_at = ?, modified_at = ? WHERE leadid = ?',
			array($normalized, date('Y-m-d H:i:s'), $leadId)
		);
		return true;
	}

	/** PCTHCB, PCTH, MQBB — tối đa 4 lớp / khách. */
	public static function courseCatalog() {
		return array(
			'pcthcb' => 'PCTHCB',
			'pcth' => 'PCTH',
			'mqbb' => 'MQBB',
		);
	}

	public static function normalizeCourseCode($code) {
		$code = strtolower(trim((string) $code));
		$aliases = array(
			'pcthcb' => 'pcthcb',
			'pcth_cb' => 'pcthcb',
			'pcth-cb' => 'pcthcb',
			'pcth' => 'pcth',
			'mqbb' => 'mqbb',
		);
		return isset($aliases[$code]) ? $aliases[$code] : '';
	}

	public static function courseLabel($code) {
		$cat = self::courseCatalog();
		$code = self::normalizeCourseCode($code);
		return isset($cat[$code]) ? $cat[$code] : '';
	}

	public static function setClassCode($leadId, $code) {
		$code = self::normalizeCourseCode($code);
		if ((int) $leadId <= 0 || $code === '') {
			return;
		}
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'UPDATE bace_lead_profile SET offline_class_code = ?, modified_at = ? WHERE leadid = ?',
			array($code, date('Y-m-d H:i:s'), (int) $leadId)
		);
	}

	public static function decodeClasses($json) {
		if (is_array($json)) {
			$rows = $json;
		} else {
			$raw = trim((string) $json);
			$rows = $raw === '' ? array() : json_decode($raw, true);
		}
		if (!is_array($rows)) {
			return array();
		}
		$out = array();
		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$code = self::normalizeCourseCode(isset($row['code']) ? $row['code'] : '');
			if ($code === '') {
				continue;
			}
			$date = isset($row['date']) ? trim((string) $row['date']) : '';
			if ($date !== '' && $date !== '0000-00-00') {
				$ts = strtotime($date);
				$date = $ts ? date('Y-m-d', $ts) : '';
			} else {
				$date = '';
			}
			$slot = isset($row['id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $row['id']) : '';
			$out[] = array(
				'id' => substr($slot, 0, 16),
				'code' => $code,
				'label' => self::courseLabel($code),
				'date' => $date,
				'time' => isset($row['time']) ? substr(trim((string) $row['time']), 0, 8) : '',
				'place' => isset($row['place']) ? substr(trim((string) $row['place']), 0, 180) : '',
				'checked_in_at' => isset($row['checked_in_at']) ? trim((string) $row['checked_in_at']) : '',
				'miss' => isset($row['miss']) ? max(0, min(3, (int) $row['miss'])) : 0,
				'stopped' => !empty($row['stopped']) ? 1 : 0,
				'status' => isset($row['status']) ? trim((string) $row['status']) : '',
			);
			if (count($out) >= 4) {
				break;
			}
		}
		return $out;
	}

	protected static function writeClasses($leadId, array $classes) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'UPDATE bace_lead_profile SET offline_classes_json = ?, modified_at = ? WHERE leadid = ?',
			array(json_encode(array_values($classes), JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s'), (int) $leadId)
		);
	}

	protected static function loadClassRow($leadId) {
		self::installSchema();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT offline_class_code, offline_class_date, offline_class_time, offline_class_place,
			        offline_checked_in_at, offline_status, offline_classes_json, potential_id
			 FROM bace_lead_profile WHERE leadid = ?',
			array((int) $leadId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return array(
			'offline_class_code' => $adb->query_result($res, 0, 'offline_class_code'),
			'offline_class_date' => $adb->query_result($res, 0, 'offline_class_date'),
			'offline_class_time' => $adb->query_result($res, 0, 'offline_class_time'),
			'offline_class_place' => $adb->query_result($res, 0, 'offline_class_place'),
			'offline_checked_in_at' => $adb->query_result($res, 0, 'offline_checked_in_at'),
			'offline_status' => $adb->query_result($res, 0, 'offline_status'),
			'offline_classes_json' => $adb->query_result($res, 0, 'offline_classes_json'),
			'potential_id' => $adb->query_result($res, 0, 'potential_id'),
		);
	}

	public static function classesForLead($leadId) {
		$row = self::loadClassRow($leadId);
		if (!$row) {
			return array();
		}
		return self::classCardsFromRow($row);
	}

	protected static function classCardsFromRow(array $row) {
		$primaryDate = isset($row['offline_class_date']) ? trim((string) $row['offline_class_date']) : '';
		if ($primaryDate === '0000-00-00') {
			$primaryDate = '';
		}
		$primaryCode = self::normalizeCourseCode(isset($row['offline_class_code']) ? $row['offline_class_code'] : '');
		$cards = array();
		if ($primaryCode !== '' || $primaryDate !== '') {
			$label = self::courseLabel($primaryCode);
			$cards[] = array(
				'label' => $label !== '' ? $label : 'Lớp chính',
				'code' => $primaryCode,
				'date' => $primaryDate,
				'time' => isset($row['offline_class_time']) ? trim((string) $row['offline_class_time']) : '',
				'place' => isset($row['offline_class_place']) ? trim((string) $row['offline_class_place']) : '',
				'status' => isset($row['offline_status']) ? trim((string) $row['offline_status']) : '',
				'primary' => 1,
			);
		}
		foreach (self::decodeClasses(isset($row['offline_classes_json']) ? $row['offline_classes_json'] : '') as $c) {
			$cards[] = array(
				'id' => $c['id'],
				'label' => $c['label'],
				'code' => $c['code'],
				'date' => $c['date'],
				'time' => $c['time'],
				'place' => $c['place'],
				'status' => $c['status'],
				'miss' => $c['miss'],
				'stopped' => $c['stopped'],
				'checked_in_at' => $c['checked_in_at'],
				'primary' => 0,
			);
		}
		return $cards;
	}

	public static function addExtraClass($leadId, $code, $date, $time = '', $place = '') {
		$leadId = (int) $leadId;
		$code = self::normalizeCourseCode($code);
		if ($leadId <= 0 || $code === '') {
			return array('success' => false, 'error' => 'Chọn lớp PCTHCB, PCTH hoặc MQBB.');
		}
		$ts = strtotime((string) $date);
		if (!$ts) {
			return array('success' => false, 'error' => 'Chọn ngày học.');
		}
		$date = date('Y-m-d', $ts);
		$row = self::loadClassRow($leadId);
		if (!$row) {
			return array('success' => false, 'error' => 'Chưa có hồ sơ Offline.');
		}
		$primaryCode = self::normalizeCourseCode($row['offline_class_code']);
		$primaryDate = trim((string) $row['offline_class_date']);
		if ($primaryDate === '0000-00-00') {
			$primaryDate = '';
		}
		$hasPrimary = ($primaryCode !== '' || $primaryDate !== '');
		$classes = self::decodeClasses($row['offline_classes_json']);
		if (($hasPrimary ? 1 : 0) + count($classes) >= 4) {
			return array('success' => false, 'error' => 'Mỗi khách tối đa 4 lớp.');
		}
		foreach ($classes as $c) {
			if ($c['code'] === $code && $c['date'] === $date) {
				return array('success' => false, 'error' => 'Lớp này đã có trong danh sách.');
			}
		}
		if ($hasPrimary && $primaryCode === $code && $primaryDate === $date) {
			return array('success' => false, 'error' => 'Lớp này đã là lớp chính.');
		}
		$classes[] = array(
			'id' => substr(md5($leadId . '|' . $code . '|' . $date . '|' . microtime(true)), 0, 10),
			'code' => $code,
			'label' => self::courseLabel($code),
			'date' => $date,
			'time' => substr(trim((string) $time), 0, 8),
			'place' => substr(trim((string) $place), 0, 180),
			'checked_in_at' => '',
			'miss' => 0,
			'stopped' => 0,
			'status' => '',
		);
		self::writeClasses($leadId, $classes);
		return array(
			'success' => true,
			'offline_classes' => $classes,
			'message' => 'Đã thêm ' . self::courseLabel($code),
		);
	}

	public static function attendExtraClass($leadId, $slotId, $action) {
		$leadId = (int) $leadId;
		$slotId = trim((string) $slotId);
		$action = strtolower(trim((string) $action));
		if (!in_array($action, array('da_tham_gia', 'khong_tham_gia'), true)) {
			return array('success' => false, 'error' => 'Action không hợp lệ');
		}
		$row = self::loadClassRow($leadId);
		if (!$row) {
			return array('success' => false, 'error' => 'Chưa có hồ sơ Offline.');
		}
		$classes = self::decodeClasses($row['offline_classes_json']);
		$found = false;
		foreach ($classes as $i => $c) {
			if ((string) $c['id'] !== $slotId) {
				continue;
			}
			$found = true;
			if (!empty($c['stopped'])) {
				return array('success' => false, 'error' => 'Lớp này đã dừng vì 3 lần không gọi được.');
			}
			if ($c['status'] === 'da_tham_gia') {
				return array('success' => false, 'error' => 'Lớp này đã điểm danh · không chọn lại.');
			}
			$classes[$i]['status'] = $action;
			if ($action === 'da_tham_gia') {
				$classes[$i]['checked_in_at'] = date('Y-m-d H:i:s');
			}
			break;
		}
		if (!$found) {
			return array('success' => false, 'error' => 'Không thấy lớp.');
		}
		self::writeClasses($leadId, $classes);
		return array('success' => true, 'offline_classes' => $classes);
	}

	public static function missExtraClass($leadId, $slotId) {
		$leadId = (int) $leadId;
		$slotId = trim((string) $slotId);
		$row = self::loadClassRow($leadId);
		if (!$row) {
			return array('success' => false, 'error' => 'Chưa có hồ sơ Offline.');
		}
		$classes = self::decodeClasses($row['offline_classes_json']);
		$found = false;
		$message = '';
		foreach ($classes as $i => $c) {
			if ((string) $c['id'] !== $slotId) {
				continue;
			}
			$found = true;
			if (!empty($c['stopped'])) {
				return array('success' => false, 'error' => 'Lớp này đã dừng vì 3 lần không gọi được.');
			}
			if ($c['status'] === 'da_tham_gia') {
				return array('success' => false, 'error' => 'Lớp này đã điểm danh.');
			}
			$miss = min(3, (int) $c['miss'] + 1);
			$classes[$i]['miss'] = $miss;
			if ($miss >= 3) {
				$classes[$i]['stopped'] = 1;
				$message = 'Đủ 3 lần không gọi được — dừng riêng lớp ' . $c['label'] . '.';
			} else {
				$message = 'Không gọi được ' . $miss . '/3 · ' . $c['label'];
			}
			break;
		}
		if (!$found) {
			return array('success' => false, 'error' => 'Không thấy lớp.');
		}
		self::writeClasses($leadId, $classes);
		return array(
			'success' => true,
			'offline_classes' => $classes,
			'message' => $message,
		);
	}

	/**
	 * Quét QR / nhập SĐT: chỉ điểm danh lớp có ngày học là hôm nay.
	 * Lớp khác trên cùng hồ sơ giữ nguyên.
	 */
	public static function checkInRegisteredToday($leadId, $potentialId = 0, $userId = null) {
		$leadId = (int) $leadId;
		$potentialId = (int) $potentialId;
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Thiếu lead');
		}
		$row = self::loadClassRow($leadId);
		if (!$row) {
			return array('success' => false, 'error' => 'Không có hồ sơ');
		}
		if ($potentialId <= 0) {
			$potentialId = (int) $row['potential_id'];
		}
		$today = date('Y-m-d');
		$primaryDate = trim((string) $row['offline_class_date']);
		if ($primaryDate === '0000-00-00') {
			$primaryDate = '';
		}
		$primaryCode = self::normalizeCourseCode($row['offline_class_code']);
		$primaryLabel = self::courseLabel($primaryCode);
		if ($primaryLabel === '') {
			$primaryLabel = 'Lớp chính';
		}
		$status = trim((string) $row['offline_status']);
		$checked = trim((string) $row['offline_checked_in_at']);
		$classes = self::decodeClasses($row['offline_classes_json']);
		$checkedNow = array();
		$already = array();

		if ($primaryDate === $today) {
			$checkedDay = ($checked !== '' && strpos($checked, '0000-00-00') !== 0) ? substr($checked, 0, 10) : '';
			if ($status === self::STATUS_DA_THAM_GIA || $checkedDay === $today) {
				$already[] = $primaryLabel;
			} elseif ($potentialId > 0) {
				$hit = self::checkinFromPotential(
					$potentialId,
					'da_tham_gia',
					$userId ? $userId : 1,
					array('skip_admin_check' => true)
				);
				if (!empty($hit['success'])) {
					$checkedNow[] = $primaryLabel;
				} elseif (!empty($hit['locked'])) {
					$already[] = $primaryLabel;
				}
			}
		}

		$changed = false;
		foreach ($classes as $i => $c) {
			if ($c['date'] !== $today || !empty($c['stopped'])) {
				continue;
			}
			$label = $c['label'] !== '' ? $c['label'] : $c['code'];
			$day = $c['checked_in_at'] !== '' ? substr($c['checked_in_at'], 0, 10) : '';
			if ($c['status'] === 'da_tham_gia' || $day === $today) {
				$already[] = $label;
				continue;
			}
			$classes[$i]['status'] = 'da_tham_gia';
			$classes[$i]['checked_in_at'] = date('Y-m-d H:i:s');
			$checkedNow[] = $label;
			$changed = true;
		}
		if ($changed) {
			self::writeClasses($leadId, $classes);
			$row['offline_classes_json'] = json_encode($classes, JSON_UNESCAPED_UNICODE);
		}
		return array(
			'success' => true,
			'checked_now' => $checkedNow,
			'already' => $already,
			'classes' => self::classCardsFromRow($row),
			'no_class_today' => (!$checkedNow && !$already) ? 1 : 0,
		);
	}

	public static function mutateClassesFromPotential($potentialId, $op, array $payload, $userId = null) {
		global $current_user;
		$potentialId = (int) $potentialId;
		if ($potentialId <= 0) {
			return array('success' => false, 'error' => 'Thiếu opportunity id');
		}
		$isAdmin = !empty($current_user->is_admin) && $current_user->is_admin === 'on';
		if (!$isAdmin) {
			return array('success' => false, 'error' => 'Chỉ Admin được ghi nhận lớp.');
		}
		require_once 'modules/Leads/models/ConvertService.php';
		$leadId = (int) Leads_ConvertService::getLinkedLeadIdByPotential($potentialId);
		if ($leadId <= 0) {
			return array('success' => false, 'error' => 'Opp chưa gắn Lead Offline');
		}
		$op = strtolower(trim((string) $op));
		if ($op === 'add') {
			$saved = self::addExtraClass(
				$leadId,
				isset($payload['code']) ? $payload['code'] : '',
				isset($payload['date']) ? $payload['date'] : '',
				isset($payload['time']) ? $payload['time'] : '',
				isset($payload['place']) ? $payload['place'] : ''
			);
		} elseif ($op === 'attend') {
			$saved = self::attendExtraClass(
				$leadId,
				isset($payload['slot']) ? $payload['slot'] : '',
				isset($payload['action']) ? $payload['action'] : ''
			);
		} elseif ($op === 'miss') {
			$saved = self::missExtraClass($leadId, isset($payload['slot']) ? $payload['slot'] : '');
		} else {
			return array('success' => false, 'error' => 'Thao tác lớp không hợp lệ');
		}
		if (empty($saved['success'])) {
			return $saved;
		}
		$row = self::loadClassRow($leadId);
		$saved['offline_class_code'] = $row ? self::normalizeCourseCode($row['offline_class_code']) : '';
		$saved['offline_class_label'] = $row ? self::courseLabel($row['offline_class_code']) : '';
		$saved['offline_classes'] = isset($saved['offline_classes']) ? $saved['offline_classes'] : array();
		return $saved;
	}

	protected static function syncStatusTags($leadId, $statusTag, $userId = null) {
		global $current_user;
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		require_once 'modules/Leads/models/ModernService.php';
		$managed = self::STATUS_TAGS;
		try {
			require_once 'modules/Vtiger/models/CareTagMap.php';
			$managed = array_values(array_unique(array_merge($managed, Vtiger_CareTagMap::managedTags('Leads'))));
		} catch (Exception $e) {
			// keep STATUS_TAGS
		}
		$lead = Leads_ModernService::getLead((string) $leadId, $userId);
		$tags = isset($lead['tags']) && is_array($lead['tags']) ? $lead['tags'] : array();
		$kept = array();
		foreach ($tags as $t) {
			$key = strtolower(trim((string) $t));
			if (in_array($key, $managed, true)) {
				continue;
			}
			$kept[] = $t;
		}
		$kept = self::ensureProgramTag($kept);
		$kept[] = $statusTag;
		if (!empty($lead['potential_level']) && $lead['potential_level'] === 'sieu_tiem_nang') {
			$kept[] = 'sieu_tiem_nang';
		} elseif (!empty($lead['potential_level']) && $lead['potential_level'] === 'tiem_nang') {
			$kept[] = 'tiem_nang';
		}
		$merged = array_values(array_unique($kept));
		try {
			$ref = new ReflectionClass('Leads_ModernService');
			$m = $ref->getMethod('syncTags');
			$m->setAccessible(true);
			$m->invoke(null, $leadId, $merged, $userId);
			require_once 'modules/Leads/models/LeadProductsService.php';
			Leads_LeadProductsService::syncFromTags($leadId, $merged, $userId, true);
		} catch (Exception $e) {
			// best-effort
		}
	}

	/**
	 * Log quầy QR dùng chung — khớp / không khớp Opp theo SĐT.
	 */
	public static function ensureOppDeskCheckinLogSchema($adb = null) {
		static $done = false;
		if ($done) {
			return;
		}
		if ($adb === null) {
			$adb = PearDatabase::getInstance();
		}
		$adb->query(
				"CREATE TABLE IF NOT EXISTS bace_opp_oa_desk_checkin (
				id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				phone VARCHAR(32) NOT NULL DEFAULT '',
				oa_user_id VARCHAR(64) NULL,
				result VARCHAR(32) NOT NULL DEFAULT 'unmatched',
				potential_id INT UNSIGNED NULL,
				lead_id INT UNSIGNED NULL,
				contact_id INT UNSIGNED NULL,
				opp_name VARCHAR(255) NULL,
				message VARCHAR(255) NULL,
				slot_key VARCHAR(32) NOT NULL DEFAULT '',
				class_name VARCHAR(191) NOT NULL DEFAULT '',
				session_date DATE NULL,
				created_at DATETIME NOT NULL,
				KEY idx_desk_created (created_at),
				KEY idx_desk_result (result),
				KEY idx_desk_phone (phone),
				KEY idx_desk_slot (slot_key, session_date)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		$done = true;
	}

	/**
	 * QR form dùng chung tại quầy — deprecated (điểm danh chuyển sang tìm SĐT).
	 * @return array
	 */
	public static function getDeskOaQr() {
		$image = self::offlineOaFormQrImageUrl();
		return array(
			'success' => true,
			'shared' => true,
			'qr_image_url' => $image,
			'follow_url' => 'https://chatbot.zalo.me/ref/2080837349914896711?id=nhap-thong-tin-lop-offline',
			'instructions' => array(
				'Học viên quét mã, nhập họ tên và số điện thoại.',
				'CRM lấy SĐT để điểm danh lớp. Form giai đoạn 1.2 không đi vào luồng này.',
			),
		);
	}

	/**
	 * Quầy: tìm Opp theo SĐT (chưa điểm danh). Không tự Có tham gia.
	 * @return array
	 */
	public static function lookupDeskByPhone($phone, $logUnmatched = true) {
		$phone = trim((string) $phone);
		$norm = self::normalizeVnPhone($phone);
		$digits = preg_replace('/\D+/', '', $phone);
		if ($norm === '' && $digits === '') {
			return array(
				'success' => false,
				'result' => 'invalid_phone',
				'error' => 'SĐT không hợp lệ — nhập đủ số điện thoại.',
				'phone' => $phone,
				'matches' => array(),
			);
		}
		if ($norm !== '' && !preg_match('/^0\d{9}$/', $norm) && strlen($digits) < 9) {
			return array(
				'success' => false,
				'result' => 'invalid_phone',
				'error' => 'SĐT không hợp lệ — kiểm tra lại số khách đọc.',
				'phone' => $norm !== '' ? $norm : $phone,
				'matches' => array(),
			);
		}
		$matches = self::findEligibleOppsByPhone($phone);
		$labels = self::statusLabels();
		foreach ($matches as &$m) {
			$st = isset($m['offline_status']) ? $m['offline_status'] : '';
			$m['status_label'] = isset($labels[$st]) ? $labels[$st] : $st;
			$m['detail_url'] = 'index.php?module=Potentials&view=Detail&record='
				. (int) $m['potential_id'] . '&app=SALES';
			$m['classes'] = self::classesForLead(isset($m['lead_id']) ? (int) $m['lead_id'] : 0);
		}
		unset($m);

		$displayPhone = $norm !== '' ? $norm : $digits;
		if (count($matches) === 0) {
			if ($logUnmatched) {
				// Ghi kèm thông tin lớp đang mở (nếu có) để SĐT này vẫn xuất hiện
				// đúng ở feed của lớp — trước đây ghi slot_key rỗng nên CRM không hiện.
				$ctx = array();
				try {
					require_once 'modules/Leads/models/OfflineClassSessionService.php';
					$session = Leads_OfflineClassSessionService::singleActiveSession();
					if ($session) {
						$ctx = array(
							'slot_key' => $session['slot_key'],
							'class_name' => $session['class_name'],
							'session_date' => Leads_OfflineClassSessionService::sessionDateFor($session),
						);
					}
				} catch (Exception $e) {
					// best-effort
				}
				self::writeDeskCheckinLog(
					$displayPhone,
					'',
					'unmatched',
					0,
					0,
					'',
					'Không tìm thấy Opp với SĐT này (đã XN lịch)',
					$ctx
				);
			}
			return array(
				'success' => true,
				'result' => 'unmatched',
				'phone' => $displayPhone,
				'message' => 'Không tìm thấy Opp với SĐT này',
				'matches' => array(),
			);
		}
		if (count($matches) === 1) {
			$auto = self::checkInRegisteredToday(
				isset($matches[0]['lead_id']) ? (int) $matches[0]['lead_id'] : 0,
				isset($matches[0]['potential_id']) ? (int) $matches[0]['potential_id'] : 0
			);
			$name = isset($matches[0]['name']) ? $matches[0]['name'] : '';
			$checkedNow = isset($auto['checked_now']) && is_array($auto['checked_now']) ? $auto['checked_now'] : array();
			$already = isset($auto['already']) && is_array($auto['already']) ? $auto['already'] : array();
			if (!empty($auto['classes'])) {
				$matches[0]['classes'] = $auto['classes'];
			}
			if ($checkedNow) {
				$message = $name . ' · đã điểm danh ' . implode(', ', $checkedNow);
				$matches[0]['skip_confirm'] = 1;
			} elseif ($already) {
				$message = $name . ' · đã điểm danh hôm nay (' . implode(', ', $already) . ')';
				$matches[0]['skip_confirm'] = 1;
			} elseif (!empty($auto['no_class_today'])) {
				$message = $name . ' · hôm nay không có lớp đã đăng ký';
			} else {
				$message = 'Đã tìm thấy Opp — bấm Xác nhận tham gia';
			}
			$matches[0]['checkin_message'] = $message;
			return array(
				'success' => true,
				'result' => 'matched',
				'phone' => $displayPhone,
				'message' => $message,
				'matches' => $matches,
				'opportunity' => $matches[0],
			);
		}
		return array(
			'success' => true,
			'result' => 'ambiguous',
			'phone' => $displayPhone,
			'message' => 'SĐT khớp nhiều Opp — chọn đúng hồ sơ rồi xác nhận',
			'matches' => $matches,
		);
	}

	/**
	 * Quầy: xác nhận Có tham gia sau khi đã tìm thấy Opp.
	 * @return array
	 */
	public static function confirmDeskAttendance($potentialId, $userId = null) {
		global $current_user;
		$potentialId = (int) $potentialId;
		if ($potentialId <= 0) {
			return array('success' => false, 'error' => 'Thiếu opportunity id');
		}
		if ($userId === null && !empty($current_user->id)) {
			$userId = (int) $current_user->id;
		}
		$checkin = self::checkinFromPotential(
			$potentialId,
			'da_tham_gia',
			$userId,
			array('skip_admin_check' => true)
		);
		if (empty($checkin['success'])) {
			$err = isset($checkin['error']) ? $checkin['error'] : 'Không xác nhận tham gia được';
			self::writeDeskCheckinLog(
				'',
				'',
				'error',
				$potentialId,
				isset($checkin['lead_id']) ? (int) $checkin['lead_id'] : 0,
				'',
				$err
			);
			return $checkin;
		}
		$oppName = '';
		try {
			$rec = Vtiger_Record_Model::getInstanceById($potentialId, 'Potentials');
			$oppName = trim(decode_html((string) $rec->get('potentialname')));
		} catch (Exception $e) {
			$oppName = '';
		}
		$phone = '';
		try {
			$adb = PearDatabase::getInstance();
			$pr = $adb->pquery('SELECT phone FROM bace_potential_profile WHERE potentialid = ?', array($potentialId));
			if ($pr && $adb->num_rows($pr) > 0) {
				$phone = trim((string) $adb->query_result($pr, 0, 'phone'));
			}
		} catch (Exception $e) {
			$phone = '';
		}
		self::writeDeskCheckinLog(
			self::normalizeVnPhone($phone) !== '' ? self::normalizeVnPhone($phone) : $phone,
			'',
			'matched',
			$potentialId,
			isset($checkin['lead_id']) ? (int) $checkin['lead_id'] : 0,
			$oppName,
			'Quầy xác nhận · Có tham gia'
		);
		$checkin['result'] = 'matched';
		$checkin['message'] = 'Đã xác nhận tham gia';
		$checkin['opp_name'] = $oppName;
		return $checkin;
	}

	/**
	 * Tìm Opp Offline đủ điều kiện điểm danh theo SĐT.
	 * @return array list of {potential_id, lead_id, offline_status, name, phone}
	 */
	public static function findEligibleOppsByPhone($phone) {
		$fromList = self::findEligibleOppsFromListPhone($phone);
		if (!empty($fromList)) {
			return $fromList;
		}
		$want = array();
		foreach (self::phoneMatchVariants($phone) as $variant) {
			$want[$variant] = true;
		}
		$norm = self::normalizeVnPhone($phone);
		if ($norm !== '') {
			$want[$norm] = true;
		}
		if (!$want) {
			return array();
		}
		$adb = PearDatabase::getInstance();
		$sql = "SELECT p.potentialid, p.potentialname, lp.leadid, lp.offline_status,
				pp.phone AS pot_phone, cd.phone AS contact_phone, cd.mobile AS contact_mobile,
				la.phone AS lead_phone, la.mobile AS lead_mobile
			FROM vtiger_potential p
			INNER JOIN vtiger_crmentity ce ON ce.crmid = p.potentialid AND ce.deleted = 0
			LEFT JOIN bace_potential_profile pp ON pp.potentialid = p.potentialid
			LEFT JOIN vtiger_contactdetails cd ON cd.contactid = p.contact_id
			LEFT JOIN bace_lead_profile lp ON lp.potential_id = p.potentialid
			LEFT JOIN vtiger_leadaddress la ON la.leadaddressid = lp.leadid
			WHERE (pp.converted_to_customer_at IS NULL OR pp.converted_to_customer_at = '' OR pp.converted_to_customer_at = '0000-00-00 00:00:00')
			  AND lp.offline_status IN (?, ?)
			ORDER BY p.potentialid DESC";
		$res = $adb->pquery($sql, array(self::STATUS_DA_XN_LICH, self::STATUS_HEN_LICH_LAI));
		if (!$res) {
			error_log('[MK_DESK] findEligibleOppsByPhone query failed');
			return array();
		}
		$out = array();
		$seen = array();
		$n = $adb->num_rows($res);
		for ($i = 0; $i < $n; $i++) {
			$phones = array(
				$adb->query_result($res, $i, 'pot_phone'),
				$adb->query_result($res, $i, 'contact_phone'),
				$adb->query_result($res, $i, 'contact_mobile'),
				$adb->query_result($res, $i, 'lead_phone'),
				$adb->query_result($res, $i, 'lead_mobile'),
			);
			if (!self::phoneListMatches($phones, $want)) {
				continue;
			}
			$pid = (int) $adb->query_result($res, $i, 'potentialid');
			if ($pid <= 0 || isset($seen[$pid])) {
				continue;
			}
			$seen[$pid] = 1;
			$leadId = (int) $adb->query_result($res, $i, 'leadid');
			$display = '';
			foreach ($phones as $raw) {
				$display = trim((string) $raw);
				if ($display !== '') {
					break;
				}
			}
			$out[] = array(
				'potential_id' => $pid,
				'lead_id' => $leadId,
				'offline_status' => trim((string) $adb->query_result($res, $i, 'offline_status')),
				'name' => decode_html((string) $adb->query_result($res, $i, 'potentialname')),
				'phone' => $display,
			);
		}
		$relSql = "SELECT p.potentialid, p.potentialname, lp.leadid, lp.offline_status,
				pp.phone AS pot_phone, la.phone AS lead_phone, la.mobile AS lead_mobile
			FROM vtiger_potential p
			INNER JOIN vtiger_crmentity ce ON ce.crmid = p.potentialid AND ce.deleted = 0
			INNER JOIN vtiger_crmentityrel rel
				ON (rel.crmid = p.potentialid AND rel.module = 'Potentials' AND rel.relmodule = 'Leads')
				OR (rel.relcrmid = p.potentialid AND rel.relmodule = 'Potentials' AND rel.module = 'Leads')
			INNER JOIN bace_lead_profile lp ON lp.leadid = IF(rel.module = 'Leads', rel.crmid, rel.relcrmid)
			LEFT JOIN bace_potential_profile pp ON pp.potentialid = p.potentialid
			LEFT JOIN vtiger_leadaddress la ON la.leadaddressid = lp.leadid
			WHERE lp.offline_status IN (?, ?)
			  AND (pp.converted_to_customer_at IS NULL OR pp.converted_to_customer_at = '' OR pp.converted_to_customer_at = '0000-00-00 00:00:00')";
		$rel = $adb->pquery($relSql, array(self::STATUS_DA_XN_LICH, self::STATUS_HEN_LICH_LAI));
		if ($rel) {
			$n = $adb->num_rows($rel);
			for ($i = 0; $i < $n; $i++) {
				$pid = (int) $adb->query_result($rel, $i, 'potentialid');
				if ($pid <= 0 || isset($seen[$pid])) {
					continue;
				}
				$phones = array(
					$adb->query_result($rel, $i, 'pot_phone'),
					$adb->query_result($rel, $i, 'lead_phone'),
					$adb->query_result($rel, $i, 'lead_mobile'),
				);
				if (!self::phoneListMatches($phones, $want)) {
					continue;
				}
				$seen[$pid] = 1;
				$leadId = (int) $adb->query_result($rel, $i, 'leadid');
				if ($leadId > 0) {
					$adb->pquery(
						'UPDATE bace_lead_profile SET potential_id = ? WHERE leadid = ? AND (potential_id IS NULL OR potential_id = 0)',
						array($pid, $leadId)
					);
				}
				$display = '';
				foreach ($phones as $raw) {
					$display = trim((string) $raw);
					if ($display !== '') {
						break;
					}
				}
				$out[] = array(
					'potential_id' => $pid,
					'lead_id' => $leadId,
					'offline_status' => trim((string) $adb->query_result($rel, $i, 'offline_status')),
					'name' => decode_html((string) $adb->query_result($rel, $i, 'potentialname')),
					'phone' => $display,
				);
			}
		}
		return $out;
	}

	/**
	 * So đúng số đang hiện trên danh sách Cơ hội (cùng dữ liệu cột Điện thoại).
	 * Chỉ Opp đã xác nhận lịch hoặc hẹn lịch lại.
	 */
	protected static function findEligibleOppsFromListPhone($phone) {
		$want = array();
		foreach (self::phoneMatchVariants($phone) as $variant) {
			$want[$variant] = true;
		}
		$norm = self::normalizeVnPhone($phone);
		if ($norm !== '') {
			$want[$norm] = true;
		}
		if (!$want) {
			return array();
		}
		try {
			require_once 'modules/Potentials/models/ModernService.php';
			$rows = Potentials_ModernService::listPotentials();
		} catch (Exception $e) {
			return array();
		}
		if (!is_array($rows)) {
			return array();
		}
		$allowed = array(self::STATUS_DA_XN_LICH, self::STATUS_HEN_LICH_LAI);
		$out = array();
		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$status = isset($row['offline_status']) ? trim((string) $row['offline_status']) : '';
			if (!in_array($status, $allowed, true)) {
				continue;
			}
			if (!self::phoneListMatches(array(isset($row['phone']) ? $row['phone'] : ''), $want)) {
				continue;
			}
			$pid = isset($row['crmid']) ? (int) $row['crmid'] : (isset($row['id']) ? (int) $row['id'] : 0);
			if ($pid <= 0) {
				continue;
			}
			$out[] = array(
				'potential_id' => $pid,
				'lead_id' => isset($row['linked_leadid']) ? (int) $row['linked_leadid'] : 0,
				'offline_status' => $status,
				'name' => isset($row['name']) ? (string) $row['name'] : '',
				'phone' => isset($row['phone']) ? trim((string) $row['phone']) : '',
			);
		}
		return $out;
	}

	protected static function phoneListMatches(array $phones, array $want) {
		foreach ($phones as $raw) {
			$digits = preg_replace('/\D+/', '', (string) $raw);
			if ($digits !== '' && isset($want[$digits])) {
				return true;
			}
			$norm = self::normalizeVnPhone($digits);
			if ($norm !== '' && isset($want[$norm])) {
				return true;
			}
		}
		return false;
	}

	protected static function writeDeskCheckinLog($phone, $oaUserId, $result, $potentialId, $leadId, $oppName, $message, $context = array()) {
		require_once 'modules/Leads/models/OfflineClassSessionService.php';
		Leads_OfflineClassSessionService::writeCheckinLog(
			$phone,
			$oaUserId,
			$result,
			$potentialId,
			$leadId,
			$oppName,
			$message,
			$context
		);
	}

	/**
	 * Webhook OA form: đối chiếu SĐT → Opp Offline → tự Có tham gia nếu khớp đúng 1.
	 * @return array
	 */
	public static function processDeskCheckinByPhone($phone, $oaUserId = '', array $opts = array()) {
		$phone = trim((string) $phone);
		$oaUserId = trim((string) $oaUserId);
		$norm = self::normalizeVnPhone($phone);
		if ($norm === '' && preg_replace('/\D+/', '', $phone) === '') {
			return array('success' => false, 'result' => 'invalid_phone', 'error' => 'Thiếu SĐT');
		}

		// Xác định lớp đang chạy (ref → slot → session hôm nay).
		$classCtx = self::resolveDeskClassContext($oaUserId, $opts);
		$logCtx = array(
			'slot_key' => $classCtx['slot_key'],
			'class_name' => $classCtx['class_name'],
			'session_date' => $classCtx['session_date'],
		);

		$matches = self::findEligibleOppsByPhone($phone);
		if (count($matches) === 0) {
			self::writeDeskCheckinLog(
				$norm !== '' ? $norm : $phone,
				$oaUserId,
				'unmatched',
				null,
				null,
				'',
				'Không trùng khớp với SĐT Opp nào (đã XN lịch)',
				$logCtx
			);
			return array(
				'success' => true,
				'result' => 'unmatched',
				'message' => 'Không trùng khớp với SĐT Opp nào',
				'matches' => 0,
				'class' => $classCtx,
			);
		}
		if (count($matches) > 1) {
			$names = array();
			foreach ($matches as $m) {
				$names[] = $m['name'] . ' #' . $m['potential_id'];
			}
			self::writeDeskCheckinLog(
				$norm !== '' ? $norm : $phone,
				$oaUserId,
				'ambiguous',
				null,
				null,
				'',
				'Trùng ' . count($matches) . ' Opp: ' . implode(', ', $names),
				$logCtx
			);
			return array(
				'success' => true,
				'result' => 'ambiguous',
				'message' => 'SĐT khớp nhiều Opp — cần chọn thủ công',
				'matches' => count($matches),
				'opps' => $matches,
				'class' => $classCtx,
			);
		}
		$hit = $matches[0];
		if ($oaUserId !== '' && !empty($hit['lead_id'])) {
			try {
				self::linkZaloUserIdByPhone($phone, $oaUserId, null);
			} catch (Exception $e) {
				// best-effort
			}
		}
		$auto = self::checkInRegisteredToday((int) $hit['lead_id'], (int) $hit['potential_id'], 1);
		$checkedNow = isset($auto['checked_now']) && is_array($auto['checked_now']) ? $auto['checked_now'] : array();
		$already = isset($auto['already']) && is_array($auto['already']) ? $auto['already'] : array();
		$classes = isset($auto['classes']) ? $auto['classes'] : array();
		if (!empty($auto['no_class_today'])) {
			$note = $hit['name'] . ' — hôm nay không có lớp đã đăng ký';
			// Vẫn gắn tag quét mã (tag chung) vì khách đã được nhận diện.
			$contactIdEarly = 0;
			try {
				require_once 'modules/Leads/models/OfflineClassSessionService.php';
				$contactIdEarly = Leads_OfflineClassSessionService::resolveContactId($phone);
			} catch (Exception $e) {
				// best-effort
			}
			$scanNote = self::applyQrScanTags(
				(int) $hit['lead_id'],
				(int) $hit['potential_id'],
				$contactIdEarly,
				''
			);
			if ($scanNote !== '') {
				$note .= ' · ' . $scanNote;
			}
			self::writeDeskCheckinLog(
				$norm !== '' ? $norm : $phone,
				$oaUserId,
				'matched',
				(int) $hit['potential_id'],
				(int) $hit['lead_id'],
				$hit['name'],
				$note,
				$logCtx
			);
			return array(
				'success' => true,
				'result' => 'matched',
				'message' => $note,
				'potential_id' => (int) $hit['potential_id'],
				'lead_id' => (int) $hit['lead_id'],
				'opp_name' => $hit['name'],
				'classes' => $classes,
				'checked_in' => false,
				'class' => $classCtx,
			);
		}
		if ($checkedNow) {
			$note = 'Đã điểm danh ' . implode(', ', $checkedNow);
			$tagNote = self::markAttendedTags(
				(int) $hit['lead_id'],
				(int) $hit['potential_id'],
				$oaUserId,
				$classCtx['class_name']
			);
			if ($tagNote !== '') {
				$note .= ' · ' . $tagNote;
			}
		} else {
			$note = 'Đã điểm danh hôm nay' . ($already ? ': ' . implode(', ', $already) : '');
		}
		// Gắn tag Offline_{Tên lớp} cho hồ sơ Khách hàng tương ứng SĐT.
		$contactId = 0;
		try {
			require_once 'modules/Leads/models/OfflineClassSessionService.php';
			$contactId = Leads_OfflineClassSessionService::resolveContactId($phone);
			if ($contactId > 0 && $classCtx['class_name'] !== '') {
				$contactTag = self::markContactClassTag($contactId, $classCtx['class_name']);
				if ($contactTag !== '') {
					$note .= ' · ' . $contactTag;
				}
			}
		} catch (Exception $e) {
			// best-effort
		}
		// Gắn thêm tag quét mã Zalo OA (nếu admin cấu hình) lên Lead / KH / Cơ hội.
		$scanNote = self::applyQrScanTags(
			(int) $hit['lead_id'],
			(int) $hit['potential_id'],
			$contactId,
			$classCtx['slot_key']
		);
		if ($scanNote !== '') {
			$note .= ' · ' . $scanNote;
		}
		self::writeDeskCheckinLog(
			$norm !== '' ? $norm : $phone,
			$oaUserId,
			'matched',
			(int) $hit['potential_id'],
			(int) $hit['lead_id'],
			$hit['name'],
			$note,
			array_merge($logCtx, array('contact_id' => $contactId))
		);
		return array(
			'success' => true,
			'result' => 'matched',
			'message' => $note,
			'potential_id' => (int) $hit['potential_id'],
			'lead_id' => (int) $hit['lead_id'],
			'opp_name' => $hit['name'],
			'classes' => $classes,
			'checked_in' => $checkedNow ? true : false,
			'already' => $already,
			'class' => $classCtx,
		);
	}

	/**
	 * Xác định lớp đang chạy cho 1 sự kiện điểm danh.
	 * @return array {slot_key, class_name, ref_code, session_date, resolved_by}
	 */
	protected static function resolveDeskClassContext($oaUserId, array $opts = array()) {
		$ctx = array(
			'slot_key' => '',
			'class_name' => '',
			'ref_code' => '',
			'session_date' => date('Y-m-d'),
			'resolved_by' => 'none',
		);
		try {
			require_once 'modules/Leads/models/OfflineClassSessionService.php';
			$refCode = isset($opts['ref_code']) ? (string) $opts['ref_code'] : '';
			$resolved = Leads_OfflineClassSessionService::resolveClassForEvent($refCode, $oaUserId);
			$ctx['slot_key'] = $resolved['slot_key'];
			$ctx['class_name'] = $resolved['class_name'];
			$ctx['ref_code'] = $resolved['ref_code'];
			$ctx['resolved_by'] = $resolved['resolved_by'];
			if (!empty($resolved['session']['session_date'])) {
				$ctx['session_date'] = $resolved['session']['session_date'];
			}
			// Chưa gán được lớp → nếu chỉ có đúng 1 lớp đang mở thì gán lớp đó.
			// (Lớp kéo dài qua nửa đêm, hoặc payload thiếu ref / oa_user_id.)
			if ($ctx['slot_key'] === '') {
				$fallback = Leads_OfflineClassSessionService::singleActiveSession();
				if ($fallback) {
					$ctx['slot_key'] = $fallback['slot_key'];
					if ($ctx['class_name'] === '') {
						$ctx['class_name'] = $fallback['class_name'];
					}
					$ctx['session_date'] = Leads_OfflineClassSessionService::sessionDateFor($fallback);
					$ctx['resolved_by'] = 'single_active_fallback';
				}
			}
		} catch (Exception $e) {
			// best-effort
		}
		return $ctx;
	}

	/**
	 * Gắn tag quét mã Zalo OA (theo cấu hình Settings → Tích hợp) lên
	 * Lead / Khách hàng / Cơ hội. Gắn kiểu MERGE — không xoá tag sẵn có.
	 *
	 * @param int $leadId
	 * @param int $potentialId
	 * @param int $contactId
	 * @param string $slotKey
	 * @return string ghi chú để hiển thị trong feed điểm danh
	 */
	protected static function applyQrScanTags($leadId, $potentialId, $contactId, $slotKey = '') {
		try {
			require_once 'modules/Vtiger/helpers/NkApi/ZaloOaQrScanTagHelper.php';
			$qrTags = NkApi_ZaloOaQrScanTagHelper::tagsForSlot($slotKey);
			if (empty($qrTags)) {
				return '';
			}
			global $current_user;
			$userId = (!empty($current_user) && !empty($current_user->id)) ? (int) $current_user->id : 1;
			$res = NkApi_ZaloOaQrScanTagHelper::applyToRecords(array(
				'Leads' => (int) $leadId,
				'Contacts' => (int) $contactId,
				'Potentials' => (int) $potentialId,
			), $qrTags, $userId);
			if (empty($res['success'])) {
				return 'CRM tag quét mã lỗi';
			}
			if (empty($res['records'])) {
				return '';
			}
			return 'CRM: ' . implode(', ', $res['applied']);
		} catch (Exception $e) {
			return 'CRM tag quét mã lỗi';
		}
	}

	/**
	 * Điểm danh OA thành công: tag CRM "Xác nhận tham gia" và nhãn Zalo "Đã tham gia lớp".
	 */
	protected static function markAttendedTags($leadId, $potentialId, $oaUserId, $className = '') {
		global $current_user;
		$userId = (!empty($current_user) && !empty($current_user->id)) ? (int) $current_user->id : 1;
		$notes = array();
		try {
			$tagId = self::ensurePublicTagId('xac_nhan_tham_gia', $userId);
			if ($tagId > 0 && $leadId > 0) {
				Vtiger_Tag_Model::saveForRecord($leadId, array($tagId), $userId, 'Leads');
			}
			if ($tagId > 0 && $potentialId > 0) {
				Vtiger_Tag_Model::saveForRecord($potentialId, array($tagId), $userId, 'Potentials');
			}
			$notes[] = 'CRM: Xác nhận tham gia';
		} catch (Exception $e) {
			$notes[] = 'CRM tag lỗi';
		}

		// Tag động theo tên lớp: Offline_{Tên lớp}
		$className = trim((string) $className);
		if ($className !== '') {
			try {
				$classTagId = self::ensureClassTagId($className, $userId);
				if ($classTagId > 0) {
					if ($leadId > 0) {
						Vtiger_Tag_Model::saveForRecord($leadId, array($classTagId), $userId, 'Leads');
					}
					if ($potentialId > 0) {
						Vtiger_Tag_Model::saveForRecord($potentialId, array($classTagId), $userId, 'Potentials');
					}
					$notes[] = 'CRM: ' . self::classTagName($className);
				}
			} catch (Exception $e) {
				$notes[] = 'CRM tag lớp lỗi';
			}
		}

		$oaUserId = trim((string) $oaUserId);
		if ($oaUserId === '') {
			return implode(' · ', $notes);
		}
		try {
			require_once 'modules/Vtiger/helpers/NkApiConnection.php';
			$zalo = NkApiConnection::adapter('zalo_oa');
			if ($zalo && method_exists($zalo, 'addFollowerTag')) {
				$tagged = $zalo->addFollowerTag($oaUserId, 'Đã tham gia lớp', $userId);
				$notes[] = !empty($tagged['success']) ? 'Zalo: Đã tham gia lớp' : 'Zalo tag lỗi';
			}
		} catch (Exception $e) {
			$notes[] = 'Zalo tag lỗi';
		}
		return implode(' · ', $notes);
	}

	/**
	 * Tên tag động của lớp: Offline_{Tên lớp}
	 */
	public static function classTagName($className) {
		$name = trim((string) $className);
		$name = preg_replace('/\s+/u', ' ', $name);
		return 'Offline_' . trim($name);
	}

	/**
	 * Gắn tag Offline_{Tên lớp} cho hồ sơ Khách hàng.
	 * @return string ghi chú (rỗng nếu không làm được)
	 */
	protected static function markContactClassTag($contactId, $className) {
		$contactId = (int) $contactId;
		$className = trim((string) $className);
		if ($contactId <= 0 || $className === '') {
			return '';
		}
		global $current_user;
		$userId = (!empty($current_user) && !empty($current_user->id)) ? (int) $current_user->id : 1;
		try {
			$tagId = self::ensureClassTagId($className, $userId);
			if ($tagId <= 0) {
				return '';
			}
			Vtiger_Tag_Model::saveForRecord($contactId, array($tagId), $userId, 'Contacts');
			return 'KH: ' . self::classTagName($className);
		} catch (Exception $e) {
			return '';
		}
	}

	/**
	 * Tạo / lấy tag động Offline_{Tên lớp} + đồng bộ vào mk_tag_catalog
	 * để tag xuất hiện trong palette UI.
	 * @return int tag id (0 nếu lỗi)
	 */
	protected static function ensureClassTagId($className, $userId) {
		$tagName = self::classTagName($className);
		if ($tagName === 'Offline_') {
			return 0;
		}
		$tagId = self::ensurePublicTagId($tagName, $userId);
		if ($tagId <= 0) {
			return 0;
		}
		// Đồng bộ catalog (bỏ qua nếu đã có).
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$engine = HelpDesk_TagRuleEngineService::getInstance();
			$existing = $engine->resolveTagInCatalog($tagName);
			if (!$existing) {
				$engine->upsertTag(array(
					'name' => $tagName,
					'category' => 'Lớp học',
					'description' => 'Tự động gắn khi điểm danh lớp offline.',
					'scope_lead' => 1,
					'scope_opp' => 1,
					'scope_contact' => 1,
				), true);
			}
		} catch (Exception $e) {
			// best-effort — tag freetag đã tạo nên vẫn dùng được
		}
		return $tagId;
	}

	protected static function ensurePublicTagId($name, $userId) {
		$name = trim((string) $name);
		if ($name === '') {
			return 0;
		}
		$tagModel = Vtiger_Tag_Model::getInstanceByName($name, $userId);
		if ($tagModel) {
			return (int) $tagModel->getId();
		}
		$newTag = new Vtiger_Tag_Model();
		$newTag->setName($name)->setType(Vtiger_Tag_Model::PUBLIC_TYPE);
		return (int) $newTag->create();
	}

	/**
	 * Feed quầy: khớp / không khớp trong N giờ gần nhất.
	 * @return array
	 */
	public static function listDeskCheckinFeed($hours = 12) {
		self::ensureOppDeskCheckinLogSchema();
		$hours = max(1, min(72, (int) $hours));
		$adb = PearDatabase::getInstance();
		$since = date('Y-m-d H:i:s', time() - $hours * 3600);
		$res = $adb->pquery(
			'SELECT id, phone, oa_user_id, result, potential_id, lead_id, opp_name, message, created_at
			 FROM bace_opp_oa_desk_checkin
			 WHERE created_at >= ?
			 ORDER BY created_at DESC, id DESC
			 LIMIT 200',
			array($since)
		);
		$matched = array();
		$unmatched = array();
		$ambiguous = array();
		if ($res) {
			$n = $adb->num_rows($res);
			for ($i = 0; $i < $n; $i++) {
				$row = array(
					'id' => (int) $adb->query_result($res, $i, 'id'),
					'phone' => (string) $adb->query_result($res, $i, 'phone'),
					'oa_user_id' => (string) $adb->query_result($res, $i, 'oa_user_id'),
					'result' => (string) $adb->query_result($res, $i, 'result'),
					'potential_id' => (int) $adb->query_result($res, $i, 'potential_id'),
					'lead_id' => (int) $adb->query_result($res, $i, 'lead_id'),
					'opp_name' => decode_html((string) $adb->query_result($res, $i, 'opp_name')),
					'message' => decode_html((string) $adb->query_result($res, $i, 'message')),
					'created_at' => (string) $adb->query_result($res, $i, 'created_at'),
				);
				if ($row['result'] === 'matched') {
					$matched[] = $row;
				} elseif ($row['result'] === 'ambiguous') {
					$ambiguous[] = $row;
				} else {
					$unmatched[] = $row;
				}
			}
		}
		return array(
			'success' => true,
			'hours' => $hours,
			'matched' => $matched,
			'unmatched' => $unmatched,
			'ambiguous' => $ambiguous,
			'counts' => array(
				'matched' => count($matched),
				'unmatched' => count($unmatched),
				'ambiguous' => count($ambiguous),
			),
		);
	}
}
