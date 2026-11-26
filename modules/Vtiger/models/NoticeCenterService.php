<?php
/*+***********************************************************************************
 * Trung tâm Cảnh báo / Thông báo / Lịch hẹn / Việc cần xử lý.
 *
 * Kiến trúc 3 tầng taxonomy:
 *   Tầng 1 — Tab cấp cao (5):  canh_bao | thong_bao | lich_hen | cong_viec | da_xu_ly
 *            (da_xu_ly là tab theo TRẠNG THÁI: gom mọi notice status = 'done')
 *   Tầng 2 — Nhóm con (7):     A Lịch hẹn KH · B Công việc · C Thu tiền · D Hàng hạn
 *                               E Tồn kho & Vận hành · F CSKH · G Hệ thống
 *   Tầng 3 — Loại cụ thể (26): notice_type = a1_goi_lai_r1, c1_hen_thu_tien, ...
 *
 * Mức độ (severity): 1 = Nhắc nhở · 2 = Cảnh báo · 3 = Khẩn cấp
 *
 * Ngưỡng (settings) do admin chỉnh trong bảng vtiger_mk_notice_settings.
 *
 * Bảng:
 *   vtiger_mk_notice          — dữ liệu trung tâm (mỗi dòng = 1 việc cần theo dõi)
 *   vtiger_mk_notice_settings — ngưỡng cảnh báo (key/value do admin quản lý)
 *
 * Lưu ý: bảng này độc lập với vtiger_notifications (chuông cũ) — không đụng tới.
 *************************************************************************************/

class Vtiger_NoticeCenterService {

	/* ------------------------------------------------------------------
	 * TẦNG 1 — TAB
	 * ------------------------------------------------------------------ */

	const GROUP_CANH_BAO  = 'canh_bao';
	const GROUP_THONG_BAO = 'thong_bao';
	const GROUP_LICH_HEN  = 'lich_hen';
	const GROUP_CONG_VIEC = 'cong_viec';

	/**
	 * Tab đặc biệt theo TRẠNG THÁI (không theo nhóm cảnh báo):
	 * gom tất cả notice đã đánh dấu "Đã xử lý" (status = 'done').
	 */
	const GROUP_DONE = 'da_xu_ly';

	/* ------------------------------------------------------------------
	 * TẦNG 2 — NHÓM CON
	 * ------------------------------------------------------------------ */

	const SUB_A_LICH_HEN_KH = 'a_lich_hen_kh';
	const SUB_B_CONG_VIEC   = 'b_cong_viec';
	const SUB_C_THU_TIEN    = 'c_thu_tien';
	const SUB_D_HANG_HAN    = 'd_hang_han';
	const SUB_E_TON_KHO     = 'e_ton_kho';
	const SUB_F_CSKH        = 'f_cskh';
	const SUB_G_HE_THONG    = 'g_he_thong';

	/* ------------------------------------------------------------------
	 * MỨC ĐỘ
	 * ------------------------------------------------------------------ */

	const SEV_NHAC_NHO  = 1;
	const SEV_CANH_BAO  = 2;
	const SEV_KHANH_CAP = 3;

	const TABLE_NOTICE   = 'vtiger_mk_notice';
	const TABLE_SETTINGS = 'vtiger_mk_notice_settings';

	/** Trạng thái vòng đời của một notice. */
	public static function statuses() {
		return array(
			'open'     => 'Chưa xử lý',
			'ack'      => 'Đã tiếp nhận',
			'done'     => 'Đã xử lý',
			'ignored'  => 'Bỏ qua',
			'snoozed'  => 'Đã ẩn tạm',
		);
	}

	/** Trạng thái được xem là "đang mở" (tính vào badge). */
	public static function openStatuses() {
		return array('open', 'ack', 'snoozed');
	}

	/* ------------------------------------------------------------------
	 * TAXONOMY
	 * ------------------------------------------------------------------ */

	/**
	 * Tab cấp cao.
	 *
	 * @return array<string,array{label:string,icon:string,color:string,order:int}>
	 */
	public static function tabs() {
		return array(
			self::GROUP_CANH_BAO  => array(
				'label' => 'Cảnh báo',
				'icon'  => 'fa-exclamation-triangle',
				'color' => '#e5484d',
				'order' => 1,
			),
			self::GROUP_THONG_BAO => array(
				'label' => 'Thông báo',
				'icon'  => 'fa-bell',
				'color' => '#3b82f6',
				'order' => 2,
			),
			self::GROUP_LICH_HEN  => array(
				'label' => 'Lịch hẹn',
				'icon'  => 'fa-calendar-check-o',
				'color' => '#10b981',
				'order' => 3,
			),
			self::GROUP_CONG_VIEC => array(
				'label' => 'Việc cần xử lý',
				'icon'  => 'fa-tasks',
				'color' => '#f59e0b',
				'order' => 4,
			),
			self::GROUP_DONE => array(
				'label' => 'Đã xử lý',
				'icon'  => 'fa-check-circle',
				'color' => '#22c55e',
				'order' => 5,
			),
		);
	}

	/**
	 * Tab nào là tab theo trạng thái (không theo nhóm cảnh báo).
	 *
	 * @return bool
	 */
	public static function isStatusTab($tab) {
		return (string) $tab === self::GROUP_DONE;
	}

	/**
	 * Nhóm con (tầng 2).
	 *
	 * @return array<string,array{label:string,order:int}>
	 */
	public static function subGroups() {
		return array(
			self::SUB_A_LICH_HEN_KH => array('label' => 'Lịch hẹn khách hàng', 'order' => 1),
			self::SUB_B_CONG_VIEC   => array('label' => 'Công việc nội bộ', 'order' => 2),
			self::SUB_C_THU_TIEN    => array('label' => 'Thu tiền & công nợ', 'order' => 3),
			self::SUB_D_HANG_HAN    => array('label' => 'Hàng hạn', 'order' => 4),
			self::SUB_E_TON_KHO     => array('label' => 'Tồn kho & vận hành', 'order' => 5),
			self::SUB_F_CSKH        => array('label' => 'CSKH', 'order' => 6),
			self::SUB_G_HE_THONG    => array('label' => 'Hệ thống', 'order' => 7),
		);
	}

	/**
	 * Nhãn của tab (tầng 1) theo key.
	 *
	 * @param string $key
	 * @return string
	 */
	public static function groupLabel($key) {
		$tabs = self::tabs();
		return isset($tabs[$key]) ? $tabs[$key]['label'] : '';
	}

	/**
	 * Nhãn của nhóm con (tầng 2) theo key.
	 *
	 * @param string $key
	 * @return string
	 */
	public static function subGroupLabel($key) {
		$subs = self::subGroups();
		return isset($subs[$key]) ? $subs[$key]['label'] : '';
	}

	/**
	 * 24 loại cụ thể (tầng 3).
	 *
	 * Mỗi loại: tab (tầng 1), nhóm (tầng 2), nhãn, icon, module nguồn, mức mặc định.
	 *
	 * @return array<string,array>
	 */
	public static function types() {
		static $types = null;
		if ($types !== null) {
			return $types;
		}
		$types = array(
			/* ---- A. Lịch hẹn khách hàng ---- */
			'a1_goi_lai_r1' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_A_LICH_HEN_KH,
				'label' => 'Lịch gọi lại (R1–R4)', 'icon' => 'fa-phone',
				'module' => 'Leads', 'severity' => self::SEV_NHAC_NHO, 'has_due' => true,
			),
			'a2_lop_offline' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_A_LICH_HEN_KH,
				'label' => 'Lớp offline / lịch học', 'icon' => 'fa-graduation-cap',
				'module' => 'Contacts', 'severity' => self::SEV_NHAC_NHO, 'has_due' => true,
			),
			'a3_lich_hen_tag' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_A_LICH_HEN_KH,
				'label' => 'Lịch hẹn (tag CSKH)', 'icon' => 'fa-handshake',
				'module' => 'Leads', 'severity' => self::SEV_NHAC_NHO, 'has_due' => true,
			),
			'a4_lich_su_kien' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_A_LICH_HEN_KH,
				'label' => 'Lịch sự kiện / Task', 'icon' => 'fa-calendar',
				'module' => 'Calendar', 'severity' => self::SEV_NHAC_NHO, 'has_due' => true,
			),
			'a5_task_lead' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_A_LICH_HEN_KH,
				'label' => 'Task của Lead', 'icon' => 'fa-tasks',
				'module' => 'Leads', 'severity' => self::SEV_NHAC_NHO, 'has_due' => true,
			),
			'a6_next_action_hd' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_A_LICH_HEN_KH,
				'label' => 'Next action hợp đồng dịch vụ', 'icon' => 'fa-file-contract',
				'module' => 'ServiceContracts', 'severity' => self::SEV_NHAC_NHO, 'has_due' => true,
			),
			'a7_hen_gio' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_A_LICH_HEN_KH,
				'label' => 'Thông báo hẹn giờ', 'icon' => 'fa-hourglass-half',
				'module' => 'Vtiger', 'severity' => self::SEV_NHAC_NHO, 'has_due' => true,
			),

			/* ---- B. Công việc nội bộ ---- */
			'b1_co_hoi_den_han' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_B_CONG_VIEC,
				'label' => 'Cơ hội sắp đến hạn', 'icon' => 'fa-briefcase',
				'module' => 'Potentials', 'severity' => self::SEV_CANH_BAO, 'has_due' => true,
			),
			'b2_du_an_task_het_han' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_B_CONG_VIEC,
				'label' => 'Dự án / Task sắp hết hạn', 'icon' => 'fa-project-diagram',
				'module' => 'Project', 'severity' => self::SEV_CANH_BAO, 'has_due' => true,
			),
			'b3_sla_qua_han' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_B_CONG_VIEC,
				'label' => 'Ticket SLA quá hạn', 'icon' => 'fa-headset',
				'module' => 'HelpDesk', 'severity' => self::SEV_KHANH_CAP, 'has_due' => true,
			),
			'b4_viec_duoc_giao' => array(
				'tab' => self::GROUP_CONG_VIEC, 'sub' => self::SUB_B_CONG_VIEC,
				'label' => 'Việc được giao', 'icon' => 'fa-user-plus',
				'module' => '', 'severity' => self::SEV_NHAC_NHO, 'has_due' => false,
			),
			'b5_todo_chua_xu_ly' => array(
				'tab' => self::GROUP_CONG_VIEC, 'sub' => self::SUB_B_CONG_VIEC,
				'label' => 'Việc chưa xử lý', 'icon' => 'fa-list-alt',
				'module' => '', 'severity' => self::SEV_NHAC_NHO, 'has_due' => false,
			),

			/* ---- C. Thu tiền & công nợ ---- */
			'c1_hen_thu_tien' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_C_THU_TIEN,
				'label' => 'Hẹn thu tiền', 'icon' => 'fa-calendar-check-o',
				'module' => 'SalesOrder', 'severity' => self::SEV_CANH_BAO, 'has_due' => true,
			),
			'c2_qua_han_thu_tien' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_C_THU_TIEN,
				'label' => 'Thu tiền quá hạn', 'icon' => 'fa-money',
				'module' => 'SalesOrder', 'severity' => self::SEV_KHANH_CAP, 'has_due' => true,
			),
			'c3_hen_lai_tt' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_C_THU_TIEN,
				'label' => 'Hẹn lại thanh toán', 'icon' => 'fa-repeat',
				'module' => 'Invoice', 'severity' => self::SEV_NHAC_NHO, 'has_due' => true,
			),
			'c4_hoa_don_bao_gia' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_C_THU_TIEN,
				'label' => 'Hóa đơn / báo giá đến hạn', 'icon' => 'fa-file-invoice',
				'module' => 'Invoice', 'severity' => self::SEV_CANH_BAO, 'has_due' => true,
			),

			/* ---- D. Hàng hạn ---- */
			'd1_sap_het_han' => array(
				'tab' => self::GROUP_LICH_HEN, 'sub' => self::SUB_D_HANG_HAN,
				'label' => 'Hàng sắp hết hạn', 'icon' => 'fa-hourglass-half',
				'module' => 'Warehouse', 'severity' => self::SEV_CANH_BAO, 'has_due' => true,
			),
			'd2_da_het_han' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_D_HANG_HAN,
				'label' => 'Hàng đã hết hạn', 'icon' => 'fa-ban',
				'module' => 'Warehouse', 'severity' => self::SEV_KHANH_CAP, 'has_due' => true,
			),

			/* ---- E. Tồn kho & vận hành ---- */
			'e1_ton_thap' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_E_TON_KHO,
				'label' => 'Tồn kho thấp', 'icon' => 'fa-cubes',
				'module' => 'Warehouse', 'severity' => self::SEV_CANH_BAO, 'has_due' => false,
			),
			'e2_ban_cham' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_E_TON_KHO,
				'label' => 'Hàng bán chậm', 'icon' => 'fa-chart-line',
				'module' => 'Warehouse', 'severity' => self::SEV_CANH_BAO, 'has_due' => false,
			),
			'e3_doi_chieu' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_E_TON_KHO,
				'label' => 'Đối chiếu tồn kho', 'icon' => 'fa-balance-scale',
				'module' => 'Warehouse', 'severity' => self::SEV_CANH_BAO, 'has_due' => true,
			),

			/* ---- F. CSKH ---- */
			'f1_r01_r28' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_F_CSKH,
				'label' => 'CSKH idle (R01–R28)', 'icon' => 'fa-heartbeat',
				'module' => 'Leads', 'severity' => self::SEV_KHANH_CAP, 'has_due' => false,
			),
			'f2_nl_alert' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_F_CSKH,
				'label' => 'Cảnh báo nguyên liệu (NL)', 'icon' => 'fa-flask',
				'module' => 'HelpDesk', 'severity' => self::SEV_CANH_BAO, 'has_due' => true,
			),
			'f3_vong_doi_khach' => array(
				'tab' => self::GROUP_CANH_BAO, 'sub' => self::SUB_F_CSKH,
				'label' => 'Vòng đời khách — cần CSKH', 'icon' => 'fa-heartbeat',
				'module' => 'Contacts', 'severity' => self::SEV_CANH_BAO, 'has_due' => true,
			),

			/* ---- G. Hệ thống ---- */
			'g1_mention' => array(
				'tab' => self::GROUP_THONG_BAO, 'sub' => self::SUB_G_HE_THONG,
				'label' => 'Được @mention', 'icon' => 'fa-at',
				'module' => '', 'severity' => self::SEV_NHAC_NHO, 'has_due' => false,
			),
			'g2_assign' => array(
				'tab' => self::GROUP_THONG_BAO, 'sub' => self::SUB_G_HE_THONG,
				'label' => 'Được giao việc', 'icon' => 'fa-user-plus',
				'module' => '', 'severity' => self::SEV_NHAC_NHO, 'has_due' => false,
			),
			'g3_he_thong' => array(
				'tab' => self::GROUP_THONG_BAO, 'sub' => self::SUB_G_HE_THONG,
				'label' => 'Thông báo hệ thống', 'icon' => 'fa-bell-o',
				'module' => '', 'severity' => self::SEV_NHAC_NHO, 'has_due' => false,
			),
		);
		return $types;
	}

	/**
	 * @param string $type
	 * @return array|null
	 */
	public static function typeMeta($type) {
		$types = self::types();
		return isset($types[$type]) ? $types[$type] : null;
	}

	/**
	 * @param string $type
	 * @return string notice_group (tab) của loại, rỗng nếu loại không hợp lệ
	 */
	public static function groupForType($type) {
		$meta = self::typeMeta($type);
		return $meta ? $meta['tab'] : '';
	}

	/**
	 * @param string $type
	 * @return string nhóm con của loại
	 */
	public static function subGroupForType($type) {
		$meta = self::typeMeta($type);
		return $meta ? $meta['sub'] : '';
	}

	/**
	 * Danh sách loại thuộc 1 tab.
	 *
	 * @param string $tab
	 * @return string[]
	 */
	public static function typesForTab($tab) {
		$out = array();
		foreach (self::types() as $key => $meta) {
			if ($meta['tab'] === $tab) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Danh sách loại thuộc 1 nhóm con.
	 *
	 * @param string $sub
	 * @return string[]
	 */
	public static function typesForSubGroup($sub) {
		$out = array();
		foreach (self::types() as $key => $meta) {
			if ($meta['sub'] === $sub) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * PHÂN QUYỀN THEO ROLE
	 *  - CEO / Expert / Admin  → thấy hết
	 *  - Sale / Sale Manager   → lịch hẹn, CSKH, việc, thu tiền của sales
	 *  - Ke toan / KTT         → thu tiền, hóa đơn, công nợ
	 *  - Kho / Cung ung        → hàng hạn, tồn kho
	 * ------------------------------------------------------------------ */

	/**
	 * Chuẩn hoá tên role (bỏ dấu, lower).
	 */
	public static function normalizeRoleName($name) {
		$name = mb_strtolower(trim((string) $name), 'UTF-8');
		$map = array(
			'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
			'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
			'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
			'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
			'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
			'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y','đ'=>'d',
		);
		return strtr($name, $map);
	}

	/**
	 * Lấy tên role của user.
	 *
	 * @param int $userId
	 * @return string
	 */
	public static function roleNameOf($userId) {
		$userId = (int) $userId;
		if ($userId <= 0) {
			return '';
		}
		try {
			$db = self::db();
			$res = $db->pquery(
				'SELECT r.rolename FROM vtiger_user2role ur
				 INNER JOIN vtiger_role r ON r.roleid = ur.roleid
				 WHERE ur.userid = ? LIMIT 1',
				array($userId)
			);
			if ($res && $db->num_rows($res) > 0) {
				return (string) $db->query_result($res, 0, 'rolename');
			}
		} catch (Exception $e) {
			// ignore
		}
		return '';
	}

	/**
	 * Bucket quyền: all | sale | ketoan | kho
	 *
	 * @param string $roleName
	 * @param bool $isAdmin
	 * @return string
	 */
	public static function roleBucket($roleName, $isAdmin = false) {
		if ($isAdmin) {
			return 'all';
		}
		$n = self::normalizeRoleName($roleName);
		if ($n === '' || $n === 'ceo' || $n === 'expert' || strpos($n, 'ceo') !== false) {
			return 'all';
		}
		if ($n === 'ktt' || $n === 'ke toan' || strpos($n, 'ke toan') !== false || strpos($n, 'ketoan') !== false || strpos($n, 'accounting') !== false) {
			return 'ketoan';
		}
		if ($n === 'kho' || strpos($n, 'kho') !== false || strpos($n, 'cung ung') !== false || strpos($n, 'warehouse') !== false) {
			return 'kho';
		}
		if (strpos($n, 'sale') !== false) {
			return 'sale';
		}
		// Assistant / mặc định: theo sales
		return 'sale';
	}

	/**
	 * Danh sách notice_type được phép theo bucket. null = tất cả.
	 *
	 * @param string $bucket
	 * @return string[]|null
	 */
	public static function allowedTypesForBucket($bucket) {
		$bucket = (string) $bucket;
		if ($bucket === 'all' || $bucket === '') {
			return null;
		}
		if ($bucket === 'ketoan') {
			return array(
				'c1_hen_thu_tien', 'c2_qua_han_thu_tien', 'c3_hen_lai_tt', 'c4_hoa_don_bao_gia',
				'g3_he_thong',
			);
		}
		if ($bucket === 'kho') {
			return array(
				'd1_sap_het_han', 'd2_da_het_han',
				'e1_ton_thap', 'e2_ban_cham', 'e3_doi_chieu',
				'g3_he_thong',
			);
		}
		// sale (+ sale manager, assistant…)
		return array(
			'a1_goi_lai_r1', 'a2_lop_offline', 'a3_lich_hen_tag', 'a4_lich_su_kien',
			'a5_task_lead', 'a6_next_action_hd', 'a7_hen_gio',
			'b1_co_hoi_den_han', 'b2_du_an_task_het_han', 'b3_sla_qua_han',
			'b4_viec_duoc_giao', 'b5_todo_chua_xu_ly',
			'c1_hen_thu_tien', 'c2_qua_han_thu_tien', 'c3_hen_lai_tt',
			'f1_r01_r28', 'f2_nl_alert',
			'g1_mention', 'g2_assign', 'g3_he_thong',
		);
	}

	/**
	 * Scope đầy đủ cho user hiện tại.
	 *
	 * @param int $userId
	 * @param bool $isAdmin
	 * @return array{bucket:string,role:string,see_all:int,allowed_types:?string[],label:string}
	 */
	public static function scopeForUser($userId, $isAdmin = false) {
		$role = self::roleNameOf($userId);
		$bucket = self::roleBucket($role, $isAdmin);
		$labels = array(
			'all' => 'Toàn hệ thống',
			'sale' => 'Sales',
			'ketoan' => 'Kế toán',
			'kho' => 'Kho',
		);
		return array(
			'bucket' => $bucket,
			'role' => $role,
			'see_all' => ($bucket === 'all') ? 1 : 0,
			'allowed_types' => self::allowedTypesForBucket($bucket),
			'label' => isset($labels[$bucket]) ? $labels[$bucket] : $bucket,
		);
	}

	/**
	 * Taxonomy đã lọc theo allowed types (ẩn tab/nhóm trống).
	 *
	 * @param string[]|null $allowedTypes
	 * @return array
	 */
	public static function taxonomyForTypes($allowedTypes = null) {
		$full = self::taxonomy();
		if ($allowedTypes === null) {
			return $full;
		}
		$allowed = array_fill_keys($allowedTypes, true);
		$types = array();
		foreach ($full['types'] as $k => $meta) {
			if (isset($allowed[$k])) {
				$types[$k] = $meta;
			}
		}
		$subsUsed = array();
		$tabsUsed = array();
		foreach ($types as $meta) {
			$subsUsed[$meta['sub']] = true;
			$tabsUsed[$meta['tab']] = true;
		}
		$subs = array();
		foreach ($full['subs'] as $k => $meta) {
			if (isset($subsUsed[$k])) {
				$subs[$k] = $meta;
			}
		}
		$tabs = array();
		foreach ($full['tabs'] as $k => $meta) {
			/* Tab theo trạng thái (Đã xử lý) luôn hiện với mọi vai trò */
			if (isset($tabsUsed[$k]) || self::isStatusTab($k)) {
				$tabs[$k] = $meta;
			}
		}
		return array('tabs' => $tabs, 'subs' => $subs, 'types' => $types);
	}

	/* ------------------------------------------------------------------
	 * DB
	 * ------------------------------------------------------------------ */

	/**
	 * @return PearDatabase
	 */
	protected static function db() {
		return PearDatabase::getInstance();
	}

	/**
	 * Tạo bảng + seed ngưỡng mặc định nếu chưa có.
	 */
	public static function ensureSchema() {
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		$db = self::db();
		try {
			$db->pquery(
				'CREATE TABLE IF NOT EXISTS ' . self::TABLE_NOTICE . ' (
					id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
					ownerid INT UNSIGNED NOT NULL,
					notice_group VARCHAR(32) NOT NULL,
					notice_type VARCHAR(48) NOT NULL,
					sub_group VARCHAR(32) NOT NULL DEFAULT \'\',
					severity TINYINT NOT NULL DEFAULT 1,
					source_module VARCHAR(64) NOT NULL DEFAULT \'\',
					source_id INT UNSIGNED NOT NULL DEFAULT 0,
					title VARCHAR(255) NOT NULL,
					body TEXT NULL,
					url VARCHAR(255) NULL,
					due_at DATETIME NULL,
					status VARCHAR(16) NOT NULL DEFAULT \'open\',
					snooze_until DATETIME NULL,
					ack_at DATETIME NULL,
					done_at DATETIME NULL,
					source_key VARCHAR(160) DEFAULT NULL,
					created_at DATETIME NOT NULL,
					UNIQUE KEY uniq_source (source_key),
					KEY idx_owner_group (ownerid, notice_group, status),
					KEY idx_owner_due (ownerid, due_at),
					KEY idx_type (notice_type),
					KEY idx_owner_sub (ownerid, sub_group)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				array()
			);
		} catch (Exception $e) {
			// ignore — bảng có thể đã tồn tại
		}
		try {
			$db->pquery(
				'CREATE TABLE IF NOT EXISTS ' . self::TABLE_SETTINGS . ' (
					setting_key VARCHAR(64) NOT NULL,
					setting_value TEXT NULL,
					updatedtime DATETIME DEFAULT NULL,
					updatedby INT(19) DEFAULT NULL,
					PRIMARY KEY (setting_key)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
				array()
			);
		} catch (Exception $e) {
			// ignore
		}
		self::ensureNoticeColumns();
		self::seedSettings();
	}

	/**
	 * Bổ sung cột mới (idempotent) cho ghi chú xử lý + đúng giờ/trễ.
	 */
	protected static function ensureNoticeColumns() {
		$db = self::db();
		$cols = array(
			'done_note' => 'TEXT NULL',
			'punctuality' => "VARCHAR(16) NULL DEFAULT NULL COMMENT 'on_time|late|na'",
		);
		foreach ($cols as $name => $ddl) {
			try {
				$res = $db->pquery('SHOW COLUMNS FROM ' . self::TABLE_NOTICE . ' LIKE ?', array($name));
				if ($res && $db->num_rows($res) > 0) {
					continue;
				}
				$db->pquery('ALTER TABLE ' . self::TABLE_NOTICE . ' ADD COLUMN `' . $name . '` ' . $ddl, array());
			} catch (Exception $e) {
				// ignore
			} catch (Error $e) {
				// ignore
			}
		}
	}

	/**
	 * So sánh thời điểm xử lý với hạn hẹn.
	 * Đúng giờ = sớm hơn hoặc đúng hạn; Trễ = sau hạn.
	 * Ngày không có giờ → lấy cuối ngày hạn (23:59:59).
	 *
	 * @param string $dueAt
	 * @param string $doneAt
	 * @return string on_time|late|na
	 */
	public static function computePunctuality($dueAt, $doneAt = '') {
		$dueAt = trim((string) $dueAt);
		$doneAt = trim((string) $doneAt);
		if ($doneAt === '') {
			$doneAt = date('Y-m-d H:i:s');
		}
		if ($dueAt === '' || $dueAt === '0000-00-00' || $dueAt === '0000-00-00 00:00:00') {
			return 'na';
		}
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueAt)) {
			$dueAt .= ' 23:59:59';
		} elseif (preg_match('/^\d{4}-\d{2}-\d{2} 00:00:00$/', $dueAt)) {
			$dueAt = substr($dueAt, 0, 10) . ' 23:59:59';
		}
		$tsDue = strtotime($dueAt);
		$tsDone = strtotime($doneAt);
		if ($tsDue === false || $tsDone === false) {
			return 'na';
		}
		return ($tsDone <= $tsDue) ? 'on_time' : 'late';
	}

	/**
	 * @param string $code on_time|late|na
	 * @return string
	 */
	public static function punctualityLabel($code) {
		$code = (string) $code;
		if ($code === 'on_time') {
			return 'Đúng giờ';
		}
		if ($code === 'late') {
			return 'Trễ';
		}
		return '';
	}

	/* ------------------------------------------------------------------
	 * SETTINGS (ngưỡng do admin chỉnh)
	 * ------------------------------------------------------------------ */

	/**
	 * Danh sách ngưỡng: key => [label, hint, default, type]
	 *
	 * type: num | flag
	 *
	 * @return array
	 */
	public static function settingCatalog() {
		return array(
			'th_ton_thap' => array(
				'label' => 'Tồn kho thấp — cảnh báo khi còn dưới',
				'hint'  => 'Số lượng tồn (đơn vị) dưới ngưỡng này sẽ báo cảnh báo.',
				'def'   => '5', 'type' => 'num',
			),
			'th_ton_cuc_thap' => array(
				'label' => 'Tồn kho thấp — khẩn cấp khi còn dưới',
				'hint'  => 'Ngưỡng nhỏ hơn ngưỡng cảnh báo.',
				'def'   => '2', 'type' => 'num',
			),
			'th_hang_sap_het_han_ngay' => array(
				'label' => 'Hàng sắp hết hạn — trước ngày hạn (cảnh báo)',
				'hint'  => 'Còn ≤ số ngày này tới ngày hết hạn → mức Cảnh báo.',
				'def'   => '90', 'type' => 'num',
			),
			'th_hang_ngay_khanh_cap' => array(
				'label' => 'Hàng sắp hết hạn — trước ngày hạn (khẩn cấp)',
				'hint'  => 'Còn ≤ số ngày này tới ngày hết hạn → mức Khẩn cấp.',
				'def'   => '30', 'type' => 'num',
			),
			'th_ban_cham_doi_ngay' => array(
				'label' => 'Hàng bán chậm — DOI (ngày)',
				'hint'  => 'Số ngày tồn kho bình quân vượt ngưỡng → cảnh báo bán chậm.',
				'def'   => '60', 'type' => 'num',
			),
			'th_ban_cham_dsi_ngay' => array(
				'label' => 'Hàng bán chậm — DSI (ngày)',
				'hint'  => 'Số ngày bán được hết lượng tồn hiện có vượt ngưỡng → cảnh báo.',
				'def'   => '30', 'type' => 'num',
			),
			'th_thu_tien_toi_han_ngay' => array(
				'label' => 'Thu tiền — tới hạn trong (ngày) → Cảnh báo',
				'hint'  => 'Đơn còn nợ, ngày hẹn còn ≤ số ngày này → Cảnh báo.',
				'def'   => '3', 'type' => 'num',
			),
			'th_thu_tien_qua_han_ngay' => array(
				'label' => 'Thu tiền — quá hạn từ (ngày) → Khẩn cấp',
				'hint'  => 'Đơn quá hạn ≥ số ngày này → Khẩn cấp. 0 = báo ngay khi quá hạn.',
				'def'   => '0', 'type' => 'num',
			),
			'th_hen_thu_tien_truoc_ngay' => array(
				'label' => 'Nhắc trước ngày hẹn thu tiền (ngày)',
				'hint'  => 'Sinh lịch hẹn thu tiền khi còn ≤ số ngày này tới hạn.',
				'def'   => '7', 'type' => 'num',
			),
			'th_task_sap_het_han_ngay' => array(
				'label' => 'Task sắp hết hạn trong (ngày) → Cảnh báo',
				'hint'  => 'Áp dụng cho task lịch hẹn và task của Lead.',
				'def'   => '1', 'type' => 'num',
			),
			'th_co_hoi_den_han_ngay' => array(
				'label' => 'Cơ hội sắp đến hạn trong (ngày) → Cảnh báo',
				'hint'  => 'Áp dụng cho cơ hội (Potentials) sắp tới hạn.',
				'def'   => '3', 'type' => 'num',
			),
			'th_cskh_idle_ngay' => array(
				'label' => 'CSKH — lead idle từ (ngày) → Khẩn cấp',
				'hint'  => 'Lead không liên hệ ≥ số ngày này sẽ báo cảnh báo CSKH.',
				'def'   => '3', 'type' => 'num',
			),
			'th_lich_lop_truoc_ngay' => array(
				'label' => 'Lịch lớp — nhắc trước (ngày)',
				'hint'  => 'Sinh lịch hẹn lớp khi còn ≤ số ngày này tới buổi học.',
				'def'   => '1', 'type' => 'num',
			),
			'th_sla_qua_han_giay' => array(
				'label' => 'Ticket SLA — quá hạn từ (giờ) → Khẩn cấp',
				'hint'  => 'Ticket vượt SLA ≥ số giờ này sẽ báo khẩn cấp. 0 = báo ngay.',
				'def'   => '0', 'type' => 'num',
			),
			'th_hd_renewal_ngay' => array(
				'label' => 'Hợp đồng dịch vụ — sắp hết hạn trong (ngày)',
				'hint'  => 'Áp dụng cho next action hợp đồng dịch vụ.',
				'def'   => '30', 'type' => 'num',
			),
			'th_doi_chieu_ngay' => array(
				'label' => 'Đối chiếu tồn kho — nhắc sau (ngày) không import',
				'hint'  => 'Kho không có đợt import/đối soát trong số ngày này → cảnh báo đối chiếu.',
				'def'   => '30', 'type' => 'num',
			),
			'th_tu_dong_dong_canh_bao' => array(
				'label' => 'Tự động đóng cảnh báo khi có hành động (0 = tắt)',
				'hint'  => 'Khi sale ghi hành động tiếp theo (gọi lại / ghi chú / hẹn lịch) thì cảnh báo R1-CSKH của hồ sơ đó tự chuyển sang Đã xử lý.',
				'def'   => '1', 'type' => 'num',
			),

			/* ---- Trễ N phút → chuyển từ Lịch hẹn sang Cảnh báo (chỉ loại có giờ hẹn) ---- */
			'th_tre_phut_a1_goi_lai_r1' => array(
				'label' => 'Lịch gọi lại (R1–R4) — trễ (phút) → Cảnh báo',
				'hint'  => 'Quá giờ hẹn ≥ số phút này thì chuyển từ tab Lịch hẹn sang Cảnh báo.',
				'def'   => '30', 'type' => 'num',
			),
			'th_tre_phut_a2_lop_offline' => array(
				'label' => 'Lớp offline / lịch học — trễ (phút) → Cảnh báo',
				'hint'  => 'Quá giờ bắt đầu lớp ≥ số phút này → Cảnh báo.',
				'def'   => '30', 'type' => 'num',
			),
			'th_tre_phut_a3_lich_hen_tag' => array(
				'label' => 'Lịch hẹn (tag CSKH) — trễ (phút) → Cảnh báo',
				'hint'  => 'Quá giờ hẹn tag CSKH ≥ số phút này → Cảnh báo.',
				'def'   => '30', 'type' => 'num',
			),
			'th_tre_phut_a4_lich_su_kien' => array(
				'label' => 'Lịch sự kiện / Task — trễ (phút) → Cảnh báo',
				'hint'  => 'Quá hạn sự kiện/task ≥ số phút này → Cảnh báo.',
				'def'   => '30', 'type' => 'num',
			),
			'th_tre_phut_a5_task_lead' => array(
				'label' => 'Task của Lead — trễ (phút) → Cảnh báo',
				'hint'  => 'Quá hạn task Lead ≥ số phút này → Cảnh báo.',
				'def'   => '30', 'type' => 'num',
			),
			'th_tre_phut_a6_next_action_hd' => array(
				'label' => 'Next action HĐ dịch vụ — trễ (phút) → Cảnh báo',
				'hint'  => 'Quá hạn next action hợp đồng ≥ số phút này → Cảnh báo.',
				'def'   => '30', 'type' => 'num',
			),
			'th_tre_phut_a7_hen_gio' => array(
				'label' => 'Ghi chú / lịch CS có giờ — trễ (phút) → Cảnh báo',
				'hint'  => 'Ghi chú gắn thời gian / thông báo hẹn giờ: quá giờ ≥ số phút này → Cảnh báo. Để trống giờ khi ghi chú thì không tính.',
				'def'   => '30', 'type' => 'num',
			),
			'th_tre_phut_c1_hen_thu_tien' => array(
				'label' => 'Hẹn thu tiền — trễ (phút) → Cảnh báo',
				'hint'  => 'Quá ngày/giờ hẹn thu ≥ số phút này → Cảnh báo (trước khi thành quá hạn thu tiền riêng).',
				'def'   => '30', 'type' => 'num',
			),
			'th_tre_phut_c3_hen_lai_tt' => array(
				'label' => 'Hẹn lại thanh toán — trễ (phút) → Cảnh báo',
				'hint'  => 'Quá ngày hẹn lại ≥ số phút này → Cảnh báo.',
				'def'   => '30', 'type' => 'num',
			),
		);
	}

	/**
	 * Các loại lịch/hẹn có giờ — cho phép cấu hình “trễ N phút → Cảnh báo”.
	 *
	 * @return array<string,string> notice_type => setting_key
	 */
	public static function lateMinuteSettingMap() {
		return array(
			'a1_goi_lai_r1' => 'th_tre_phut_a1_goi_lai_r1',
			'a2_lop_offline' => 'th_tre_phut_a2_lop_offline',
			'a3_lich_hen_tag' => 'th_tre_phut_a3_lich_hen_tag',
			'a4_lich_su_kien' => 'th_tre_phut_a4_lich_su_kien',
			'a5_task_lead' => 'th_tre_phut_a5_task_lead',
			'a6_next_action_hd' => 'th_tre_phut_a6_next_action_hd',
			'a7_hen_gio' => 'th_tre_phut_a7_hen_gio',
			'c1_hen_thu_tien' => 'th_tre_phut_c1_hen_thu_tien',
			'c3_hen_lai_tt' => 'th_tre_phut_c3_hen_lai_tt',
		);
	}

	/**
	 * Ngưỡng phút trễ để chuyển Cảnh báo (0 = chuyển ngay khi quá hạn).
	 *
	 * @param string $type
	 * @return int|null null = loại không áp dụng quy tắc này
	 */
	public static function lateMinutesForType($type) {
		$map = self::lateMinuteSettingMap();
		$type = trim((string) $type);
		if ($type === '' || !isset($map[$type])) {
			return null;
		}
		return (int) self::numSetting($map[$type], 30);
	}

	/**
	 * Quyết định tab + mức độ: quá hạn ≥ N phút → Cảnh báo (tối thiểu mức Cảnh báo).
	 *
	 * @param string $type
	 * @param string|null $dueAt
	 * @param int $severity
	 * @return array{0:string,1:int} [notice_group, severity]
	 */
	public static function resolveGroupAndSeverity($type, $dueAt, $severity) {
		$meta = self::typeMeta($type);
		$group = $meta ? $meta['tab'] : self::GROUP_THONG_BAO;
		$severity = (int) $severity;
		if ($severity < 1) {
			$severity = 1;
		}
		if ($severity > 3) {
			$severity = 3;
		}
		$lateMin = self::lateMinutesForType($type);
		if ($lateMin === null) {
			return array($group, $severity);
		}
		// Chỉ áp dụng khi loại đang thuộc Lịch hẹn (không đụng loại đã là Cảnh báo sẵn).
		if ($group !== self::GROUP_LICH_HEN) {
			return array($group, $severity);
		}
		$dueAt = trim((string) $dueAt);
		if ($dueAt === '' || $dueAt === '0000-00-00' || $dueAt === '0000-00-00 00:00:00') {
			return array($group, $severity);
		}
		// Chỉ ngày (hoặc ngày + 00:00:00 từ upsert) → tính hết ngày đó rồi mới bắt đầu đếm trễ.
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueAt)) {
			$dueAt .= ' 23:59:59';
		} elseif (preg_match('/^\d{4}-\d{2}-\d{2} 00:00:00$/', $dueAt)) {
			$dueAt = substr($dueAt, 0, 10) . ' 23:59:59';
		}
		$tsDue = strtotime($dueAt);
		if ($tsDue === false) {
			return array($group, $severity);
		}
		$lateBy = time() - $tsDue;
		if ($lateBy < 0) {
			return array($group, $severity);
		}
		$thresholdSec = max(0, (int) $lateMin) * 60;
		if ($lateBy >= $thresholdSec) {
			$group = self::GROUP_CANH_BAO;
			if ($severity < self::SEV_CANH_BAO) {
				$severity = self::SEV_CANH_BAO;
			}
		}
		return array($group, $severity);
	}

	/**
	 * Quét lại các notice Lịch hẹn đang mở — quá ngưỡng phút thì chuyển Cảnh báo.
	 *
	 * @return int số bản ghi đã đổi
	 */
	public static function promoteOverdueAppointments() {
		self::ensureSchema();
		$map = self::lateMinuteSettingMap();
		if (empty($map)) {
			return 0;
		}
		$types = array_keys($map);
		$db = self::db();
		$n = 0;
		try {
			// Không so sánh DATETIME với '' — MySQL strict mode báo Incorrect DATETIME value.
			$res = $db->pquery(
				'SELECT id, notice_type, due_at, severity, notice_group FROM ' . self::TABLE_NOTICE . '
				 WHERE notice_group = ?
				   AND status IN (\'open\',\'ack\',\'snoozed\')
				   AND notice_type IN (' . generateQuestionMarks($types) . ')
				   AND due_at IS NOT NULL
				   AND due_at > \'1970-01-01 00:00:00\'
				 ORDER BY due_at ASC
				 LIMIT 500',
				array_merge(array(self::GROUP_LICH_HEN), $types)
			);
		} catch (Exception $e) {
			return 0;
		}
		if (!$res) {
			return 0;
		}
		while ($row = $db->fetchByAssoc($res)) {
			list($group, $sev) = self::resolveGroupAndSeverity(
				(string) $row['notice_type'],
				isset($row['due_at']) ? (string) $row['due_at'] : '',
				(int) $row['severity']
			);
			if ($group !== self::GROUP_CANH_BAO) {
				continue;
			}
			$id = (int) $row['id'];
			if ($id <= 0) {
				continue;
			}
			try {
				$db->pquery(
					'UPDATE ' . self::TABLE_NOTICE . '
					 SET notice_group = ?, severity = ?
					 WHERE id = ? AND notice_group = ?',
					array(self::GROUP_CANH_BAO, $sev, $id, self::GROUP_LICH_HEN)
				);
				$n++;
			} catch (Exception $e) {
				// ignore single row
			}
		}
		return $n;
	}

	/**
	 * @param string $key
	 * @return float
	 */
	public static function numSetting($key, $default = null) {
		$catalog = self::settingCatalog();
		if ($default === null) {
			$default = isset($catalog[$key]) ? (float) $catalog[$key]['def'] : 0.0;
		}
		try {
			$db = self::db();
			$res = $db->pquery(
				'SELECT setting_value FROM ' . self::TABLE_SETTINGS . ' WHERE setting_key = ? LIMIT 1',
				array($key)
			);
			if ($res && $db->num_rows($res) > 0) {
				$raw = trim((string) $db->query_result($res, 0, 'setting_value'));
				if ($raw !== '' && is_numeric(str_replace(',', '.', $raw))) {
					return (float) str_replace(',', '.', $raw);
				}
			}
		} catch (Exception $e) {
			// ignore
		}
		return (float) $default;
	}

	/**
	 * Toàn bộ ngưỡng dạng key => value (số).
	 *
	 * @return array<string,float>
	 */
	public static function getSettings() {
		$out = array();
		foreach (self::settingCatalog() as $key => $meta) {
			$out[$key] = self::numSetting($key, (float) $meta['def']);
		}
		return $out;
	}

	/**
	 * Lưu ngưỡng (chỉ key có trong catalog).
	 *
	 * @param array $payload
	 * @return array<string,float>
	 */
	public static function saveSettings(array $payload) {
		self::ensureSchema();
		$db = self::db();
		$catalog = self::settingCatalog();
		$userId = 0;
		try {
			$user = Users_Record_Model::getCurrentUserModel();
			if ($user) {
				$userId = (int) $user->getId();
			}
		} catch (Exception $e) {
			// ignore
		}
		foreach ($payload as $key => $value) {
			$key = trim((string) $key);
			if (!isset($catalog[$key])) {
				continue;
			}
			$value = trim((string) $value);
			if ($value === '') {
				continue;
			}
			if (!is_numeric(str_replace(',', '.', $value))) {
				throw new Exception('Ngưỡng "' . $catalog[$key]['label'] . '" phải là số.');
			}
			$value = rtrim(rtrim(number_format((float) str_replace(',', '.', $value), 4, '.', ''), '0'), '.');
			$db->pquery(
				'INSERT INTO ' . self::TABLE_SETTINGS . ' (setting_key, setting_value, updatedtime, updatedby)
				 VALUES (?,?,?,?)
				 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updatedtime = VALUES(updatedtime), updatedby = VALUES(updatedby)',
				array($key, $value, date('Y-m-d H:i:s'), $userId > 0 ? $userId : null)
			);
		}
		return self::getSettings();
	}

	/**
	 * Seed các ngưỡng mặc định (chỉ khi chưa có).
	 */
	protected static function seedSettings() {
		try {
			$db = self::db();
			foreach (self::settingCatalog() as $key => $meta) {
				$res = $db->pquery(
					'SELECT setting_key FROM ' . self::TABLE_SETTINGS . ' WHERE setting_key = ? LIMIT 1',
					array($key)
				);
				if (!$res || $db->num_rows($res) < 1) {
					$db->pquery(
						'INSERT INTO ' . self::TABLE_SETTINGS . ' (setting_key, setting_value, updatedtime) VALUES (?,?,?)',
						array($key, $meta['def'], date('Y-m-d H:i:s'))
					);
				}
			}
		} catch (Exception $e) {
			// ignore
		}
	}

	/* ------------------------------------------------------------------
	 * TÍNH MỨC ĐỘ (SEVERITY)
	 * ------------------------------------------------------------------ */

	/**
	 * Tính mức độ theo khoảng cách tới deadline.
	 *
	 * @param string $dueDate Y-m-d hoặc Y-m-d H:i:s
	 * @param int $warnDays   ngưỡng cảnh báo
	 * @param int $critDays   ngưỡng khẩn cấp
	 * @param string $today    Y-m-d
	 * @return int 1|2|3
	 */
	public static function severityByDays($dueDate, $warnDays, $critDays, $today = '') {
		if ($today === '') {
			$today = date('Y-m-d');
		}
		$due = trim((string) $dueDate);
		if ($due === '') {
			return self::SEV_NHAC_NHO;
		}
		if (strlen($due) > 10) {
			$due = substr($due, 0, 10);
		}
		$tsDue = strtotime($due . ' 00:00:00');
		$tsToday = strtotime($today . ' 00:00:00');
		if ($tsDue === false || $tsToday === false) {
			return self::SEV_NHAC_NHO;
		}
		$days = (int) floor(($tsDue - $tsToday) / 86400);
		if ($days < 0) {
			// đã quá hạn
			return self::SEV_KHANH_CAP;
		}
		if ((int) $critDays >= 0 && $days <= (int) $critDays) {
			return self::SEV_KHANH_CAP;
		}
		if ((int) $warnDays >= 0 && $days <= (int) $warnDays) {
			return self::SEV_CANH_BAO;
		}
		return self::SEV_NHAC_NHO;
	}

	/**
	 * Tính mức độ cho "hàng hạn" (đã quá hạn = khẩn cấp tuyệt đối).
	 *
	 * @param string $expiredDate
	 * @param int $warnDays
	 * @param int $critDays
	 * @param string $today
	 * @return int
	 */
	public static function severityForExpiry($expiredDate, $warnDays, $critDays, $today = '') {
		if ($today === '') {
			$today = date('Y-m-d');
		}
		$exp = trim((string) $expiredDate);
		if ($exp === '') {
			return self::SEV_NHAC_NHO;
		}
		if (strlen($exp) > 10) {
			$exp = substr($exp, 0, 10);
		}
		if ($exp < $today) {
			return self::SEV_KHANH_CAP;
		}
		return self::severityByDays($exp, $warnDays, $critDays, $today);
	}

	/* ------------------------------------------------------------------
	 * GHI NOTICE
	 * ------------------------------------------------------------------ */

	/**
	 * Tạo (hoặc cập nhật) một notice. Idempotent theo source_key.
	 *
	 * @param array $data [
	 *   ownerid, type, severity, source_module, source_id, title, body, url, due_at, source_key
	 * ]
	 * @return int id của notice (0 nếu lỗi)
	 */
	public static function upsert(array $data) {
		self::ensureSchema();
		$type = trim((string) (isset($data['type']) ? $data['type'] : ''));
		$meta = self::typeMeta($type);
		if (!$meta) {
			return 0;
		}
		$ownerId = (int) (isset($data['ownerid']) ? $data['ownerid'] : 0);
		if ($ownerId <= 0) {
			return 0;
		}
		$title = trim((string) (isset($data['title']) ? $data['title'] : ''));
		if ($title === '') {
			return 0;
		}
		if (function_exists('mb_substr')) {
			$title = mb_substr($title, 0, 250, 'UTF-8');
			$body = isset($data['body']) && $data['body'] !== null
				? mb_substr((string) $data['body'], 0, 2000, 'UTF-8')
				: null;
		} else {
			$title = substr($title, 0, 250);
			$body = isset($data['body']) ? substr((string) $data['body'], 0, 2000) : null;
		}
		$severity = isset($data['severity']) ? (int) $data['severity'] : (int) $meta['severity'];
		if ($severity < 1) {
			$severity = 1;
		}
		if ($severity > 3) {
			$severity = 3;
		}
		$dueAt = isset($data['due_at']) && $data['due_at'] !== '' ? (string) $data['due_at'] : null;
		if ($dueAt !== null && strlen($dueAt) === 10) {
			$dueAt .= ' 00:00:00';
		}
		list($noticeGroup, $severity) = self::resolveGroupAndSeverity($type, $dueAt, $severity);
		$sourceKey = isset($data['source_key']) && $data['source_key'] !== ''
			? substr((string) $data['source_key'], 0, 160)
			: null;
		$db = self::db();
		$now = date('Y-m-d H:i:s');
		$params = array(
			$ownerId,
			$noticeGroup,
			$type,
			$meta['sub'],
			$severity,
			isset($data['source_module']) ? substr((string) $data['source_module'], 0, 64) : $meta['module'],
			(int) (isset($data['source_id']) ? $data['source_id'] : 0),
			$title,
			$body,
			isset($data['url']) && $data['url'] !== '' ? substr((string) $data['url'], 0, 255) : null,
			$dueAt,
			$sourceKey,
			$now,
		);
		try {
			if ($sourceKey !== null) {
				$db->pquery(
					'INSERT INTO ' . self::TABLE_NOTICE . '
						(ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id,
						 title, body, url, due_at, status, source_key, created_at)
					 VALUES (?,?,?,?,?,?,?,?,?,?,?,\'open\',?,?)
					 ON DUPLICATE KEY UPDATE
						severity = VALUES(severity), title = VALUES(title), body = VALUES(body),
						url = VALUES(url), due_at = VALUES(due_at), notice_group = VALUES(notice_group),
						sub_group = VALUES(sub_group)',
					$params
				);
			} else {
				$db->pquery(
					'INSERT INTO ' . self::TABLE_NOTICE . '
						(ownerid, notice_group, notice_type, sub_group, severity, source_module, source_id,
						 title, body, url, due_at, status, source_key, created_at)
					 VALUES (?,?,?,?,?,?,?,?,?,?,?,\'open\',NULL,?)',
					$params
				);
			}
		} catch (Exception $e) {
			return 0;
		}
		if ($sourceKey !== null) {
			$res = $db->pquery(
				'SELECT id FROM ' . self::TABLE_NOTICE . ' WHERE source_key = ? LIMIT 1',
				array($sourceKey)
			);
			if ($res && $db->num_rows($res) > 0) {
				return (int) $db->query_result($res, 0, 'id');
			}
			return 0;
		}
		return (int) $db->getLastInsertID();
	}

	/* ------------------------------------------------------------------
	 * ĐỌC NOTICE
	 * ------------------------------------------------------------------ */

	/**
	 * Lấy danh sách notice.
	 *
	 * @param array $opts [
	 *   ownerid (int|0 = không lọc), tab, sub, type, status, severity, keyword, limit, offset
	 * ]
	 * @return array
	 */
	public static function listNotices(array $opts = array()) {
		self::ensureSchema();
		$db = self::db();
		list($where, $params) = self::buildNoticeWhere($opts);
		$limit = isset($opts['limit']) ? max(1, min(500, (int) $opts['limit'])) : 100;
		$offset = isset($opts['offset']) ? max(0, (int) $opts['offset']) : 0;
		if (self::isStatusTab(isset($opts['tab']) ? $opts['tab'] : '')) {
			/* Tab Đã xử lý: mới nhất xử lý lên đầu */
			$orderBy = 'n.done_at DESC, n.id DESC';
		} else {
			$orderBy = 'n.severity DESC, (n.due_at IS NULL), n.due_at ASC, n.id DESC';
		}
		$sql = 'SELECT n.* FROM ' . self::TABLE_NOTICE . ' n WHERE ' . implode(' AND ', $where) . '
				ORDER BY ' . $orderBy . '
				LIMIT ' . $limit . ' OFFSET ' . $offset;
		$res = $db->pquery($sql, $params);
		$rows = array();
		if ($res) {
			while ($row = $db->fetchByAssoc($res)) {
				$rows[] = self::formatRow($row);
			}
		}
		return $rows;
	}

	/**
	 * Đếm notice theo cùng filter với listNotices (không limit).
	 *
	 * @param array $opts
	 * @return int
	 */
	public static function countNotices(array $opts = array()) {
		self::ensureSchema();
		$db = self::db();
		list($where, $params) = self::buildNoticeWhere($opts);
		$res = $db->pquery(
			'SELECT COUNT(*) AS c FROM ' . self::TABLE_NOTICE . ' n WHERE ' . implode(' AND ', $where),
			$params
		);
		return $res ? (int) $db->query_result($res, 0, 'c') : 0;
	}

	/**
	 * @param array $opts
	 * @return array{0:string[],1:array}
	 */
	protected static function buildNoticeWhere(array $opts) {
		$where = array('1=1');
		$params = array();
		$tab = !empty($opts['tab']) ? (string) $opts['tab'] : '';
		$isDoneTab = self::isStatusTab($tab);
		if (!empty($opts['ownerid'])) {
			$where[] = 'n.ownerid = ?';
			$params[] = (int) $opts['ownerid'];
		}
		if (!$isDoneTab && $tab !== '' && isset(self::tabs()[$tab])) {
			$where[] = 'n.notice_group = ?';
			$params[] = $tab;
		}
		if (!empty($opts['sub'])) {
			$where[] = 'n.sub_group = ?';
			$params[] = (string) $opts['sub'];
		}
		if (!empty($opts['type'])) {
			$where[] = 'n.notice_type = ?';
			$params[] = (string) $opts['type'];
		} elseif (!empty($opts['allowed_types']) && is_array($opts['allowed_types'])) {
			$types = array_values(array_filter(array_map('strval', $opts['allowed_types'])));
			if (!empty($types)) {
				$where[] = 'n.notice_type IN (' . generateQuestionMarks($types) . ')';
				$params = array_merge($params, $types);
			} else {
				$where[] = '1=0';
			}
		}
		if ($isDoneTab) {
			/* Tab "Đã xử lý" luôn lọc theo trạng thái done, bỏ qua bộ lọc trạng thái */
			$where[] = 'n.status = \'done\'';
		} elseif (!empty($opts['status'])) {
			if ($opts['status'] === 'open_all') {
				$where[] = 'n.status IN (\'open\',\'ack\',\'snoozed\')';
			} else {
				$where[] = 'n.status = ?';
				$params[] = (string) $opts['status'];
			}
		}
		if (!empty($opts['severity'])) {
			$where[] = 'n.severity = ?';
			$params[] = (int) $opts['severity'];
		}
		if (!empty($opts['keyword'])) {
			$where[] = '(n.title LIKE ? OR n.body LIKE ?)';
			$like = '%' . str_replace(array('%', '_'), array('\%', '\_'), (string) $opts['keyword']) . '%';
			$params[] = $like;
			$params[] = $like;
		}
		return array($where, $params);
	}

	/**
	 * Đếm notice theo nhóm (dùng cho badge tab).
	 *
	 * @param int $ownerId 0 = không lọc
	 * @param string $statusFilter open_all | open | all
	 * @return array<string,int> key = tab
	 */
	public static function countByTab($ownerId = 0, $statusFilter = 'open_all', $allowedTypes = null) {
		self::ensureSchema();
		$db = self::db();
		$where = array('1=1');
		$params = array();
		if ((int) $ownerId > 0) {
			$where[] = 'ownerid = ?';
			$params[] = (int) $ownerId;
		}
		if ($statusFilter === 'open_all') {
			$where[] = 'status IN (\'open\',\'ack\',\'snoozed\')';
		} elseif ($statusFilter === 'open') {
			$where[] = 'status = \'open\'';
		}
		if (is_array($allowedTypes)) {
			$types = array_values(array_filter(array_map('strval', $allowedTypes)));
			if (!empty($types)) {
				$where[] = 'notice_type IN (' . generateQuestionMarks($types) . ')';
				$params = array_merge($params, $types);
			} else {
				$where[] = '1=0';
			}
		}
		$sql = 'SELECT notice_group, COUNT(*) AS c FROM ' . self::TABLE_NOTICE . '
				WHERE ' . implode(' AND ', $where) . ' GROUP BY notice_group';
		$out = array();
		foreach (array_keys(self::tabs()) as $tab) {
			$out[$tab] = 0;
		}
		$res = $db->pquery($sql, $params);
		if ($res) {
			while ($row = $db->fetchByAssoc($res)) {
				$out[(string) $row['notice_group']] = (int) $row['c'];
			}
		}
		/* Tab "Đã xử lý" đếm theo trạng thái done (không theo nhóm cảnh báo) */
		$out[self::GROUP_DONE] = self::countDone($ownerId, $allowedTypes);
		return $out;
	}

	/**
	 * Đếm số notice đã xử lý (status = 'done').
	 *
	 * @param int $ownerId 0 = không lọc
	 * @param string[]|null $allowedTypes
	 * @return int
	 */
	public static function countDone($ownerId = 0, $allowedTypes = null) {
		self::ensureSchema();
		$db = self::db();
		$where = array("status = 'done'");
		$params = array();
		if ((int) $ownerId > 0) {
			$where[] = 'ownerid = ?';
			$params[] = (int) $ownerId;
		}
		if (is_array($allowedTypes)) {
			$types = array_values(array_filter(array_map('strval', $allowedTypes)));
			if (!empty($types)) {
				$where[] = 'notice_type IN (' . generateQuestionMarks($types) . ')';
				$params = array_merge($params, $types);
			} else {
				$where[] = '1=0';
			}
		}
		$res = $db->pquery(
			'SELECT COUNT(*) AS c FROM ' . self::TABLE_NOTICE . ' WHERE ' . implode(' AND ', $where),
			$params
		);
		return $res ? (int) $db->query_result($res, 0, 'c') : 0;
	}

	/**
	 * Đếm notice theo nhóm con.
	 *
	 * @param int $ownerId
	 * @return array<string,int>
	 */
	public static function countBySubGroup($ownerId = 0, $allowedTypes = null, $tab = '') {
		self::ensureSchema();
		$db = self::db();
		$where = array();
		$params = array();
		if ((int) $ownerId > 0) {
			$where[] = 'ownerid = ?';
			$params[] = (int) $ownerId;
		}
		if (self::isStatusTab($tab)) {
			/* Tab Đã xử lý: nhóm con = nhóm của các mục đã xử lý */
			$where[] = 'status = \'done\'';
		} else {
			$where[] = 'status IN (\'open\',\'ack\',\'snoozed\')';
			if ($tab !== '' && isset(self::tabs()[$tab])) {
				$where[] = 'notice_group = ?';
				$params[] = $tab;
			}
		}
		if (!$where) {
			$where[] = '1=1';
		}
		if (is_array($allowedTypes)) {
			$types = array_values(array_filter(array_map('strval', $allowedTypes)));
			if (!empty($types)) {
				$where[] = 'notice_type IN (' . generateQuestionMarks($types) . ')';
				$params = array_merge($params, $types);
			} else {
				$where[] = '1=0';
			}
		}
		$sql = 'SELECT sub_group, COUNT(*) AS c FROM ' . self::TABLE_NOTICE . '
				WHERE ' . implode(' AND ', $where) . ' GROUP BY sub_group';
		$out = array();
		foreach (array_keys(self::subGroups()) as $sub) {
			$out[$sub] = 0;
		}
		$res = $db->pquery($sql, $params);
		if ($res) {
			while ($row = $db->fetchByAssoc($res)) {
				$out[(string) $row['sub_group']] = (int) $row['c'];
			}
		}
		return $out;
	}

	/**
	 * Tổng hợp theo nhân viên (dành cho quản lý).
	 *
	 * @param array $ownerIds danh sách user id (rỗng = tất cả)
	 * @return array<int,array>
	 */
	public static function summaryByOwner(array $ownerIds = array()) {
		self::ensureSchema();
		$db = self::db();
		$where = array("status IN ('open','ack','snoozed')");
		$params = array();
		if (!empty($ownerIds)) {
			$ids = array_map('intval', $ownerIds);
			$where[] = 'ownerid IN (' . generateQuestionMarks($ids) . ')';
			$params = array_merge($params, $ids);
		}
		$sql = 'SELECT ownerid, notice_group, severity, COUNT(*) AS c FROM ' . self::TABLE_NOTICE . '
				WHERE ' . implode(' AND ', $where) . '
				GROUP BY ownerid, notice_group, severity';
		$rows = array();
		$res = $db->pquery($sql, $params);
		if ($res) {
			while ($row = $db->fetchByAssoc($res)) {
				$ownerId = (int) $row['ownerid'];
				if (!isset($rows[$ownerId])) {
					$rows[$ownerId] = array('ownerid' => $ownerId, 'tabs' => array(), 'total' => 0, 'critical' => 0, 'done' => 0);
				}
				$tab = (string) $row['notice_group'];
				$c = (int) $row['c'];
				$rows[$ownerId]['tabs'][$tab] = isset($rows[$ownerId]['tabs'][$tab]) ? $rows[$ownerId]['tabs'][$tab] + $c : $c;
				$rows[$ownerId]['total'] += $c;
				if ((int) $row['severity'] === self::SEV_KHANH_CAP) {
					$rows[$ownerId]['critical'] += $c;
				}
			}
		}
		/* Đếm riêng số mục đã xử lý theo nhân viên (tab Đã xử lý) */
		$doneWhere = array("status = 'done'");
		$doneParams = array();
		if (!empty($ownerIds)) {
			$ids = array_map('intval', $ownerIds);
			$doneWhere[] = 'ownerid IN (' . generateQuestionMarks($ids) . ')';
			$doneParams = array_merge($doneParams, $ids);
		}
		$resDone = $db->pquery(
			'SELECT ownerid, COUNT(*) AS c FROM ' . self::TABLE_NOTICE . '
				WHERE ' . implode(' AND ', $doneWhere) . ' GROUP BY ownerid',
			$doneParams
		);
		if ($resDone) {
			while ($row = $db->fetchByAssoc($resDone)) {
				$ownerId = (int) $row['ownerid'];
				$c = (int) $row['c'];
				if (!isset($rows[$ownerId])) {
					$rows[$ownerId] = array('ownerid' => $ownerId, 'tabs' => array(), 'total' => 0, 'critical' => 0, 'done' => 0);
				}
				$rows[$ownerId]['done'] += $c;
				$rows[$ownerId]['tabs'][self::GROUP_DONE] = $c;
			}
		}
		// Gắn tên nhân viên
		$names = self::userNames(array_keys($rows));
		foreach ($rows as $ownerId => $_row) {
			$rows[$ownerId]['owner_name'] = isset($names[$ownerId]) ? $names[$ownerId] : ('#' . $ownerId);
		}
		uasort($rows, function ($a, $b) {
			if ($a['total'] !== $b['total']) {
				return $b['total'] - $a['total'];
			}
			return $a['owner_name'] < $b['owner_name'] ? -1 : 1;
		});
		return array_values($rows);
	}

	/**
	 * Tên hiển thị của user theo id.
	 *
	 * @param array $userIds
	 * @return array<int,string>
	 */
	public static function userNames(array $userIds) {
		$out = array();
		$ids = array();
		foreach ($userIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[] = $id;
			}
		}
		if (empty($ids)) {
			return $out;
		}
		try {
			$db = self::db();
			$res = $db->pquery(
				'SELECT id, user_name, first_name, last_name FROM vtiger_users WHERE id IN (' . generateQuestionMarks($ids) . ')',
				$ids
			);
			if ($res) {
				while ($row = $db->fetchByAssoc($res)) {
					$name = trim($row['first_name'] . ' ' . $row['last_name']);
					if ($name === '') {
						$name = (string) $row['user_name'];
					}
					$out[(int) $row['id']] = $name;
				}
			}
		} catch (Exception $e) {
			// ignore
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * CHUYỂN TRẠNG THÁI
	 * ------------------------------------------------------------------ */

	/**
	 * Chuyển trạng thái một notice.
	 *
	 * Feedback KH: thao tác chính là Đã xử lý (+ ghi chú bắt buộc).
	 * ack/snoozed/ignored vẫn hỗ trợ API cũ nhưng UI không dùng.
	 *
	 * @param int $id
	 * @param string $next open|ack|done|ignored|snoozed
	 * @param array $opts snooze_until, note (bắt buộc khi done)
	 * @return bool
	 */
	public static function transition($id, $next, array $opts = array()) {
		self::ensureSchema();
		$id = (int) $id;
		if ($id <= 0) {
			return false;
		}
		$statuses = self::statuses();
		if (!isset($statuses[$next])) {
			return false;
		}
		$db = self::db();
		$now = date('Y-m-d H:i:s');
		if ($next === 'snoozed') {
			$until = isset($opts['snooze_until']) ? trim((string) $opts['snooze_until']) : '';
			if ($until === '') {
				$until = date('Y-m-d H:i:s', strtotime('+1 day'));
			}
			if (strlen($until) === 10) {
				$until .= ' 00:00:00';
			}
			$db->pquery(
				'UPDATE ' . self::TABLE_NOTICE . ' SET status = ?, snooze_until = ?, ack_at = NULL WHERE id = ?',
				array('snoozed', $until, $id)
			);
			return true;
		}
		if ($next === 'ack') {
			$db->pquery(
				'UPDATE ' . self::TABLE_NOTICE . ' SET status = ?, ack_at = ? WHERE id = ?',
				array('ack', $now, $id)
			);
			return true;
		}
		if ($next === 'done') {
			$note = isset($opts['note']) ? trim((string) $opts['note']) : '';
			if ($note === '') {
				return false;
			}
			if (function_exists('mb_substr')) {
				$note = mb_substr($note, 0, 2000);
			} else {
				$note = substr($note, 0, 2000);
			}
			$notice = self::getNotice($id);
			$dueAt = $notice ? (string) $notice['due_at'] : '';
			$punct = self::computePunctuality($dueAt, $now);
			$db->pquery(
				'UPDATE ' . self::TABLE_NOTICE . '
				 SET status = ?, done_at = ?, done_note = ?, punctuality = ?,
				     ack_at = COALESCE(ack_at, ?), snooze_until = NULL
				 WHERE id = ?',
				array('done', $now, $note, $punct, $now, $id)
			);
			if ($notice) {
				$notice['done_at'] = $now;
				$notice['done_note'] = $note;
				$notice['punctuality'] = $punct;
				self::syncBellOnDone($notice);
			}
			return true;
		}
		if ($next === 'open') {
			$db->pquery(
				'UPDATE ' . self::TABLE_NOTICE . '
				 SET status = ?, snooze_until = NULL, ack_at = NULL, done_at = NULL,
				     done_note = NULL, punctuality = NULL
				 WHERE id = ?',
				array('open', $id)
			);
			return true;
		}
		// ignored — giữ tương thích, không yêu cầu ghi chú
		$db->pquery(
			'UPDATE ' . self::TABLE_NOTICE . ' SET status = ?, done_at = ? WHERE id = ?',
			array('ignored', $now, $id)
		);
		return true;
	}

	/**
	 * Chuyển trạng thái hàng loạt.
	 *
	 * @param int[] $ids
	 * @param string $next
	 * @param array $opts
	 * @return int số bản ghi đã đổi
	 */
	public static function transitionMany(array $ids, $next, array $opts = array()) {
		$n = 0;
		foreach ($ids as $id) {
			if (self::transition((int) $id, $next, $opts)) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Khi Đã xử lý → đánh dấu chuông liên quan đã đọc (để sale thao tác 1 lần).
	 *
	 * @param array $notice formatRow
	 */
	public static function syncBellOnDone(array $notice) {
		$db = self::db();
		$ownerId = isset($notice['ownerid']) ? (int) $notice['ownerid'] : 0;
		$keys = array();
		// source_key từ scanBell: bell:123 / bell:b4:123
		$sk = '';
		try {
			$res = $db->pquery(
				'SELECT source_key FROM ' . self::TABLE_NOTICE . ' WHERE id = ? LIMIT 1',
				array((int) $notice['id'])
			);
			if ($res && $db->num_rows($res) > 0) {
				$sk = (string) $db->query_result($res, 0, 'source_key');
			}
		} catch (Exception $e) {
			$sk = '';
		}
		if (preg_match('/^bell:(?:b4:)?(\d+)$/', $sk, $m)) {
			$keys[] = (int) $m[1];
		}
		foreach ($keys as $nid) {
			try {
				$db->pquery(
					'UPDATE vtiger_notifications SET is_read = 1, read_at = NOW()
					 WHERE id = ? AND userid = ? AND is_read = 0',
					array($nid, $ownerId)
				);
			} catch (Exception $e) {
				// ignore
			}
		}
		$mod = isset($notice['module']) ? trim((string) $notice['module']) : '';
		$rid = isset($notice['source_id']) ? (int) $notice['source_id'] : 0;
		if ($ownerId > 0 && $mod !== '' && $rid > 0) {
			try {
				$db->pquery(
					'UPDATE vtiger_notifications SET is_read = 1, read_at = NOW()
					 WHERE userid = ? AND module = ? AND recordid = ? AND is_read = 0',
					array($ownerId, $mod, $rid)
				);
			} catch (Exception $e) {
				// ignore
			}
		}
	}

	/**
	 * Tìm notice đang mở gắn với 1 dòng chuông (để Đã xử lý từ chuông).
	 *
	 * @param int $bellId
	 * @param int $userId
	 * @return array|null
	 */
	public static function findOpenForBell($bellId, $userId = 0) {
		self::ensureSchema();
		$bellId = (int) $bellId;
		$userId = (int) $userId;
		if ($bellId <= 0) {
			return null;
		}
		$db = self::db();
		$keys = array('bell:' . $bellId, 'bell:b4:' . $bellId);
		foreach ($keys as $key) {
			$res = $db->pquery(
				'SELECT * FROM ' . self::TABLE_NOTICE . '
				 WHERE source_key = ? AND status IN (\'open\',\'ack\',\'snoozed\')
				 LIMIT 1',
				array($key)
			);
			if ($res && $db->num_rows($res) > 0) {
				$row = self::formatRow($db->fetchByAssoc($res));
				if ($userId <= 0 || (int) $row['ownerid'] === $userId) {
					return $row;
				}
			}
		}
		try {
			$bres = $db->pquery(
				'SELECT id, userid, module, recordid FROM vtiger_notifications WHERE id = ? LIMIT 1',
				array($bellId)
			);
		} catch (Exception $e) {
			return null;
		}
		if (!$bres || $db->num_rows($bres) < 1) {
			return null;
		}
		$b = $db->fetchByAssoc($bres);
		$owner = (int) $b['userid'];
		$mod = trim((string) $b['module']);
		$rid = (int) $b['recordid'];
		if ($userId > 0 && $owner !== $userId) {
			return null;
		}
		if ($mod === '' || $rid <= 0) {
			return null;
		}
		$res2 = $db->pquery(
			'SELECT * FROM ' . self::TABLE_NOTICE . '
			 WHERE ownerid = ? AND source_module = ? AND source_id = ?
			   AND status IN (\'open\',\'ack\',\'snoozed\')
			 ORDER BY severity DESC, id DESC
			 LIMIT 1',
			array($owner, $mod, $rid)
		);
		if ($res2 && $db->num_rows($res2) > 0) {
			return self::formatRow($db->fetchByAssoc($res2));
		}
		return null;
	}

	/**
	 * Loại cảnh báo được phép tự động đóng khi có hành động tiếp theo.
	 *
	 * Chỉ nhóm gắn với 1 hồ sơ cụ thể (R1 / CSKH / lịch hẹn của lead).
	 * KHÔNG đóng: thông báo hệ thống, mention, việc được giao (g3/b4) — vì
	 * không gắn với 1 hành động cụ thể, cần người dùng bấm "Đã xử lý".
	 *
	 * @return string[]
	 */
	public static function autoClosableTypes() {
		return array(
			'a1_goi_lai_r1',   // Lịch gọi lại (R1–R4)
			'a3_lich_hen_tag', // Lịch hẹn (tag CSKH)
			'a4_lich_su_kien', // Lịch sự kiện / Task
			'a5_task_lead',    // Task của Lead
			'a7_hen_gio',      // Thông báo hẹn giờ
			'c1_hen_thu_tien', // Hẹn thu tiền
			'c2_qua_han_thu_tien', // Quá hạn thu tiền
			'c3_hen_lai_tt',   // Hẹn lại thu tiền
			'f1_r01_r28',     // CSKH idle (R01–R28)
		);
	}

	/**
	 * Tự động đóng cảnh báo gắn với hồ sơ khi sale đã ghi hành động tiếp theo.
	 *
	 * Ví dụ: gọi lần 1 → có cảnh báo; sale gọi lần 2 + ghi chú → cảnh báo tắt,
	 * chuyển sang "Đã xử lý" (kèm ghi chú + đánh dấu đúng giờ / trễ).
	 *
	 * @param string $module  Module nguồn (Leads / Contacts / Potentials…)
	 * @param int    $recordId Id hồ sơ
	 * @param string $note    Ghi chú xử lý (bắt buộc — transition chặn note rỗng)
	 * @param int    $userId  Người thao tác (0 = không lọc owner)
	 * @param array  $opts    ['types' => string[]]
	 * @return array{closed:int,ids:int[],types:string[]}
	 */
	public static function autoResolveForRecord($module, $recordId, $note = '', $userId = 0, array $opts = array()) {
		$module = trim((string) $module);
		$recordId = (int) $recordId;
		$note = trim((string) $note);
		$out = array('closed' => 0, 'ids' => array(), 'types' => array());
		if ($module === '' || $recordId <= 0) {
			return $out;
		}
		// transition() bắt buộc note — không có note thì không tự đóng.
		if ($note === '') {
			return $out;
		}
		if (!self::autoResolveEnabled()) {
			return $out;
		}
		$types = isset($opts['types']) && is_array($opts['types']) && $opts['types']
			? array_values($opts['types'])
			: self::autoClosableTypes();
		if (!$types) {
			return $out;
		}
		self::ensureSchema();
		$db = self::db();
		try {
			$params = array($module, $recordId);
			$sql = 'SELECT id, ownerid, notice_type, source_key FROM ' . self::TABLE_NOTICE . '
				 WHERE source_module = ? AND source_id = ?
				   AND status IN (\'open\',\'ack\',\'snoozed\')
				   AND notice_type IN (' . generateQuestionMarks($types) . ')';
			$params = array_merge($params, $types);
			if ((int) $userId > 0) {
				$sql .= ' AND ownerid = ?';
				$params[] = (int) $userId;
			}
			$sql .= ' ORDER BY id DESC LIMIT 50';
			$res = $db->pquery($sql, $params);
		} catch (Exception $e) {
			return $out;
		} catch (Error $e) {
			return $out;
		}
		if (!$res) {
			return $out;
		}
		while ($row = $db->fetchByAssoc($res)) {
			$id = (int) $row['id'];
			if ($id <= 0) {
				continue;
			}
			if (self::transition($id, 'done', array('note' => $note))) {
				$out['closed']++;
				$out['ids'][] = $id;
				$out['types'][] = (string) $row['notice_type'];
			}
		}
		return $out;
	}

	/**
	 * Cờ bật/tắt tự động đóng cảnh báo (đọc từ settings; mặc định bật).
	 */
	public static function autoResolveEnabled() {
		return self::numSetting('th_tu_dong_dong_canh_bao', 1) != 0;
	}

	/**
	 * Trả các notice đã ẩn tạm về trạng thái open khi tới hạn.
	 *
	 * @return int
	 */
	public static function reviveSnoozed() {
		self::ensureSchema();
		try {
			$db = self::db();
			$db->pquery(
				'UPDATE ' . self::TABLE_NOTICE . ' SET status = \'open\', snooze_until = NULL
				 WHERE status = \'snoozed\' AND snooze_until IS NOT NULL AND snooze_until <= ?',
				array(date('Y-m-d H:i:s'))
			);
		} catch (Exception $e) {
			// ignore
		}
		return 0;
	}

	/**
	 * Lấy 1 notice theo id.
	 *
	 * @param int $id
	 * @return array|null
	 */
	public static function getNotice($id) {
		self::ensureSchema();
		$id = (int) $id;
		if ($id <= 0) {
			return null;
		}
		$db = self::db();
		$res = $db->pquery(
			'SELECT * FROM ' . self::TABLE_NOTICE . ' WHERE id = ? LIMIT 1',
			array($id)
		);
		if (!$res || $db->num_rows($res) < 1) {
			return null;
		}
		return self::formatRow($db->fetchByAssoc($res));
	}

	/* ------------------------------------------------------------------
	 * URL — luôn mở List + focus record (không vào Detail)
	 * ------------------------------------------------------------------ */

	/**
	 * Link danh sách module, kèm tham số focus/open record để sale thao tác nhanh.
	 * - Leads: mk_focus
	 * - SalesOrder / còn lại: mk_open_record
	 *
	 * @param string $module
	 * @param int|string $recordId
	 * @param string $appHint SALES|INVENTORY|SUPPORT|MANAGEMENT|MARKETING (tuỳ chọn)
	 * @return string
	 */
	public static function recordListUrl($module, $recordId, $appHint = '') {
		$module = preg_replace('/[^A-Za-z0-9_]/', '', (string) $module);
		if ($module === '') {
			return 'index.php?module=Home&view=NoticeCenter&app=MANAGEMENT';
		}
		$ridRaw = is_numeric($recordId) ? (string) ((int) $recordId) : trim((string) $recordId);

		// Kho: dùng WhList / WhDetail — Warehouse&view=List (Storage cũ) đang trống trên prod
		if ($module === 'Warehouse') {
			if ($ridRaw === '' || $ridRaw === '0' || ctype_digit($ridRaw)) {
				$url = 'index.php?module=Warehouse&view=WhList&app=INVENTORY';
				if (ctype_digit($ridRaw) && $ridRaw !== '0') {
					$url .= '&stockid=' . $ridRaw;
				}
				return $url;
			}
			return 'index.php?module=Warehouse&view=WhDetail&app=INVENTORY&whId=' . rawurlencode($ridRaw);
		}

		if ($ridRaw === '' || $ridRaw === '0') {
			$app = self::defaultAppForModule($module, $appHint);
			$url = 'index.php?module=' . $module . '&view=List';
			if ($app !== '') {
				$url .= '&app=' . $app;
			}
			return $url;
		}

		$app = self::defaultAppForModule($module, $appHint);
		$url = 'index.php?module=' . $module . '&view=List';
		if ($app !== '') {
			$url .= '&app=' . $app;
		}

		// Leads / CSKH: mk_focus (list đã hỗ trợ)
		if ($module === 'Leads') {
			$url .= '&mk_focus=' . rawurlencode($ridRaw);
			return $url;
		}

		// Báo giá: mk_focus (list Quotes hỗ trợ tô sáng dòng)
		if ($module === 'Quotes') {
			$url .= '&mk_focus=' . rawurlencode($ridRaw);
			return $url;
		}

		// Đơn hàng & các module SALES khác: mk_open_record
		$url .= '&mk_open_record=' . rawurlencode($ridRaw);
		return $url;
	}

	/**
	 * @param string $module
	 * @param string $appHint
	 * @return string
	 */
	public static function defaultAppForModule($module, $appHint = '') {
		$hint = strtoupper(trim((string) $appHint));
		if (in_array($hint, array('SALES', 'INVENTORY', 'SUPPORT', 'MANAGEMENT', 'MARKETING'), true)) {
			return $hint;
		}
		$map = array(
			'Leads' => 'SALES',
			'Contacts' => 'SALES',
			'Accounts' => 'SALES',
			'Quotes' => 'SALES',
			'SalesOrder' => 'SALES',
			'Invoice' => 'SALES',
			'Potentials' => 'SALES',
			'ServiceContracts' => 'SALES',
			'ProductsServices' => 'SALES',
			'Warehouse' => 'INVENTORY',
			'HelpDesk' => 'SUPPORT',
			'Calendar' => 'MANAGEMENT',
			'Project' => 'SUPPORT',
			'ProjectTask' => 'SUPPORT',
		);
		return isset($map[$module]) ? $map[$module] : '';
	}

	/* ------------------------------------------------------------------
	 * FORMAT
	 * ------------------------------------------------------------------ */

	/**
	 * Chuẩn hoá 1 dòng DB thành dữ liệu cho UI.
	 *
	 * @param array $row
	 * @return array
	 */
	protected static function formatRow(array $row) {
		$type = (string) $row['notice_type'];
		$meta = self::typeMeta($type);
		$severity = (int) $row['severity'];
		$dueAt = isset($row['due_at']) ? (string) $row['due_at'] : '';
		$mod = (string) $row['source_module'];
		$sid = (int) $row['source_id'];
		$url = (string) $row['url'];
		// CSKH / lịch hẹn tag → luôn Lead list
		if (in_array($type, array('f1_r01_r28', 'a3_lich_hen_tag', 'a1_goi_lai_r1', 'a2_lop_offline'), true)) {
			$url = self::recordListUrl('Leads', $sid > 0 ? $sid : '', 'SALES');
			$mod = 'Leads';
		} elseif ($mod === 'Warehouse' || preg_match('/module=Warehouse/i', $url)) {
			// Kho: WhList/WhDetail (không dùng Storage List cũ)
			$url = self::recordListUrl('Warehouse', ($sid > 0 ? $sid : (preg_match('/whId=([^&]+)/', $url, $wm) ? rawurldecode($wm[1]) : '')), 'INVENTORY');
			$mod = 'Warehouse';
		} elseif ($url !== '' && preg_match('/(?:^|[?&])view=Detail(?:&|$)/', $url) && ($mod !== '' || $sid > 0)) {
			// Notice cũ còn link Detail → đổi sang List + focus khi đọc
			$url = self::recordListUrl($mod !== '' ? $mod : 'Home', $sid > 0 ? $sid : '');
		} elseif ($url === '' && $mod !== '' && $sid > 0) {
			$url = self::recordListUrl($mod, $sid);
		}
		$out = array(
			'id'         => (int) $row['id'],
			'ownerid'    => (int) $row['ownerid'],
			'group'      => (string) $row['notice_group'],
			'group_label' => self::groupLabel((string) $row['notice_group']),
			'type'       => $type,
			'sub_group'  => (string) $row['sub_group'],
			'sub_label'  => self::subGroupLabel((string) $row['sub_group']),
			'severity'   => $severity,
			'severity_label' => self::severityLabel($severity),
			'module'     => $mod,
			'source_id'  => $sid,
			'title'      => (string) $row['title'],
			'body'       => (string) $row['body'],
			'url'        => $url,
			'due_at'     => $dueAt,
			'due_display' => self::formatDue($dueAt),
			'status'     => (string) $row['status'],
			'status_label' => isset(self::statuses()[$row['status']]) ? self::statuses()[$row['status']] : (string) $row['status'],
			'ack_at'     => isset($row['ack_at']) ? (string) $row['ack_at'] : '',
			'done_at'    => isset($row['done_at']) ? (string) $row['done_at'] : '',
			'done_display' => self::formatDue(isset($row['done_at']) ? (string) $row['done_at'] : ''),
			'done_note'  => isset($row['done_note']) ? (string) $row['done_note'] : '',
			'punctuality' => isset($row['punctuality']) ? (string) $row['punctuality'] : '',
			'punctuality_label' => self::punctualityLabel(isset($row['punctuality']) ? (string) $row['punctuality'] : ''),
			'snooze_until' => isset($row['snooze_until']) ? (string) $row['snooze_until'] : '',
			'created_at' => (string) $row['created_at'],
			'created_display' => self::formatDue((string) $row['created_at']),
			'type_label' => $meta ? $meta['label'] : $type,
			'icon'       => $meta ? $meta['icon'] : 'fa-bell',
			'is_overdue' => false,
			'days_left'  => null,
		);
		if ($dueAt !== '' && $dueAt !== '0000-00-00 00:00:00') {
			$tsDue = strtotime($dueAt);
			$tsToday = strtotime(date('Y-m-d') . ' 00:00:00');
			if ($tsDue !== false && $tsToday !== false) {
				$out['days_left'] = (int) floor(($tsDue - $tsToday) / 86400);
				$out['is_overdue'] = ($tsDue < $tsToday);
			}
		}
		return $out;
	}

	/**
	 * @param int $severity
	 * @return string
	 */
	public static function severityLabel($severity) {
		$severity = (int) $severity;
		if ($severity === self::SEV_KHANH_CAP) {
			return 'Khẩn cấp';
		}
		if ($severity === self::SEV_CANH_BAO) {
			return 'Cảnh báo';
		}
		return 'Nhắc nhở';
	}

	/**
	 * Format ngày giờ cho UI.
	 *
	 * @param string $dt
	 * @return string
	 */
	public static function formatDue($dt) {
		$dt = trim((string) $dt);
		if ($dt === '' || $dt === '0000-00-00 00:00:00') {
			return '';
		}
		$ts = strtotime($dt);
		if ($ts === false) {
			return '';
		}
		return date('d/m/Y H:i', $ts);
	}

	/**
	 * Dữ liệu taxonomy đầy đủ cho UI (tab + nhóm + loại + nhãn).
	 *
	 * @return array
	 */
	public static function taxonomy() {
		$tabs = self::tabs();
		uksort($tabs, function ($a, $b) {
			return $tabs[$a]['order'] - $tabs[$b]['order'];
		});
		$subs = self::subGroups();
		uksort($subs, function ($a, $b) {
			return $subs[$a]['order'] - $subs[$b]['order'];
		});
		$types = self::types();
		$out = array(
			'tabs'  => array(),
			'subs'  => array(),
			'types' => array(),
		);
		foreach ($tabs as $key => $meta) {
			$out['tabs'][$key] = $meta;
		}
		foreach ($subs as $key => $meta) {
			$out['subs'][$key] = $meta;
		}
		foreach ($types as $key => $meta) {
			$out['types'][$key] = $meta;
		}
		return $out;
	}
}
