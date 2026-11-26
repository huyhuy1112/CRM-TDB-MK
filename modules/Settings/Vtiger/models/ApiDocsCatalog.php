<?php
/*+***********************************************************************************
 * Tài liệu API CRM — catalog (single source of truth).
 *
 * Mô tả các endpoint API đang tồn tại trong CRM, phục vụ trang
 * Cài đặt → Tích hợp hệ thống → Tài liệu API.
 *
 * Cấu trúc mỗi API:
 *   code      : mã duy nhất
 *   group     : nhóm hiển thị trong sidebar
 *   title     : tiêu đề
 *   desc      : mô tả ngắn
 *   method    : HTTP method (POST/GET)
 *   url       : đường dẫn (không kèm domain)
 *   auth      : 'session' | 'public'
 *   perm      : quyền cần có trong Vtiger
 *   csrf      : true nếu mode ghi cần CSRF token
 *   notes     : ghi chú chung
 *   modes     : danh sách mode
 *       mode     : tên mode
 *       title    : tiêu đề
 *       desc     : mô tả
 *       write    : true = thao tác ghi
 *       params   : array array('name','type','required','desc')
 *       returns  : mô tả response
 *       example  : mảng tham số mẫu cho curl
 *
 * Senior: chỉ cần sửa file này khi API đổi — không đụng UI.
 *************************************************************************************/

class Settings_Vtiger_ApiDocsCatalog {

	public static function groups() {
		return array(
			'Khách hàng' => 'contact',
			'Lead & Cơ hội' => 'lead',
			'Kho & Vật tư' => 'warehouse',
			'Webhook' => 'webhook',
		);
	}

	public static function baseUrl() {
		$siteUrl = '';
		if (function_exists('vglobal')) {
			$siteUrl = (string) vglobal('site_URL');
		}
		if ($siteUrl === '') {
			global $site_URL;
			$siteUrl = (string) $site_URL;
		}
		if (trim($siteUrl) === '') {
			$host = isset($_SERVER['HTTP_HOST']) ? trim((string) $_SERVER['HTTP_HOST']) : '';
			$scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
			$siteUrl = $host !== '' ? ($scheme . '://' . $host) : 'https://crm.tdbsolution.com';
		}
		return rtrim($siteUrl, '/');
	}

	/**
	 * @return array danh sách API đầy đủ
	 */
	public static function apis() {
		$apis = array();
		foreach (array(
			self::contactsModernApi(),
			self::contactsFinanceApi(),
			self::contactsCommerceApi(),
			self::potentialsCommerceApi(),
			self::leadsModernApi(),
			self::warehouseApi(),
			self::zaloOaWebhook(),
		) as $api) {
			$apis[$api['code']] = $api;
		}
		return $apis;
	}

	/** Thống kê nhanh cho header */
	public static function stats() {
		$apis = self::apis();
		$endpoints = 0;
		$writes = 0;
		$public = 0;
		foreach ($apis as $api) {
			foreach ($api['modes'] as $m) {
				$endpoints++;
				if (!empty($m['write'])) {
					$writes++;
				}
			}
			if ($api['auth'] === 'public') {
				$public++;
			}
		}
		return array(
			'apis' => count($apis),
			'endpoints' => $endpoints,
			'writes' => $writes,
			'public' => $public,
		);
	}

	// ------------------------------------------------------------------
	// Khách hàng
	// ------------------------------------------------------------------

	protected static function contactsModernApi() {
		return array(
			'code' => 'contacts_modern',
			'group' => 'contact',
			'title' => 'Contacts Modern API',
			'desc' => 'Danh sách khách hàng, lớp học, bằng/tài khoản, tag, Edubit, chăm sóc.',
			'method' => 'POST',
			'url' => 'index.php?module=Contacts&action=ModernApi',
			'auth' => 'session',
			'perm' => 'Contacts → index (List)',
			'csrf' => true,
			'notes' => 'Mọi request cần cookie session CRM + header X-Requested-With: XMLHttpRequest. '
				. 'Mode ghi dữ liệu bắt buộc có token CSRF __vtrftk trong body.',
			'modes' => array(
				array(
					'mode' => 'list',
					'title' => 'Danh sách khách hàng',
					'desc' => 'Trả về danh sách khách kèm tag, mô hình kinh doanh, tiến độ Edubit, lịch sử chăm sóc.',
					'write' => false,
					'params' => array(
						array('name' => 'preview', 'type' => 'int', 'required' => false, 'desc' => '1 = chỉ lấy 30 bản ghi đầu (tải nhanh), mặc định lấy toàn bộ.'),
					),
					'returns' => 'contacts[] (id, name, phone, email, tags[], business_model, next_action, edubit_*, care_summary), total, preview, is_admin, business_models[].',
					'example' => array('preview' => 1),
				),
				array(
					'mode' => 'class_slots',
					'title' => 'Danh sách slot lớp offline',
					'desc' => 'Các slot QR điểm danh lớp offline kèm trạng thái kích hoạt.',
					'write' => false,
					'params' => array(),
					'returns' => 'slots[], pending_deactivate (int), today (Y-m-d).',
				),
				array(
					'mode' => 'class_session_activate',
					'title' => 'Kích hoạt phiên điểm danh',
					'desc' => 'Mở phiên điểm danh cho 1 slot lớp offline.',
					'write' => true,
					'params' => array(
						array('name' => 'slot_key', 'type' => 'string', 'required' => true, 'desc' => 'Khoá của slot lớp.'),
					),
					'returns' => 'success, slots[] (đã cập nhật).',
				),
				array(
					'mode' => 'class_session_deactivate',
					'title' => 'Huỷ phiên điểm danh',
					'desc' => 'Đóng phiên điểm danh hiện tại của slot.',
					'write' => true,
					'params' => array(
						array('name' => 'slot_key', 'type' => 'string', 'required' => true, 'desc' => 'Khoá của slot lớp.'),
					),
					'returns' => 'success, slots[] (đã cập nhật).',
				),
				array(
					'mode' => 'class_session_feed',
					'title' => 'Dữ liệu điểm danh 1 phiên',
					'desc' => 'Danh sách SĐT đã điểm danh trong phiên, kèm trạng thái khớp hồ sơ.',
					'write' => false,
					'params' => array(
						array('name' => 'slot_key', 'type' => 'string', 'required' => true, 'desc' => 'Khoá của slot lớp.'),
						array('name' => 'session_date', 'type' => 'date', 'required' => false, 'desc' => 'YYYY-MM-DD. Bỏ trống = phiên đang mở gần nhất.'),
					),
					'returns' => 'rows[], counts {total, matched, pending}, slot_key, session_date.',
				),
				array(
					'mode' => 'class_session_history',
					'title' => 'Lịch sử phiên điểm danh',
					'desc' => 'Các phiên đã mở trước đó của slot lớp.',
					'write' => false,
					'params' => array(
						array('name' => 'slot_key', 'type' => 'string', 'required' => true, 'desc' => 'Khoá của slot lớp.'),
					),
					'returns' => 'sessions[], slot_key.',
				),
				array(
					'mode' => 'gd14_answers',
					'title' => 'Lưu câu trả lời GD14 (khách hàng)',
					'desc' => 'Ghi bộ câu hỏi GD14 đã xác nhận cho 1 khách.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object chứa c1, c2, c3… hoặc JSON string.'),
					),
					'returns' => 'success, answers, gd14.',
				),
				array(
					'mode' => 'gd14_class',
					'title' => 'Cập nhật bước lớp GD14',
					'desc' => 'Ghi ngày/giờ/địa điểm lớp của khách theo bước GD14.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'step', 'type' => 'string', 'required' => true, 'desc' => 'Mã bước (vd: gd14_class).'),
						array('name' => 'class_date', 'type' => 'date', 'required' => false, 'desc' => 'YYYY-MM-DD.'),
						array('name' => 'class_time', 'type' => 'string', 'required' => false, 'desc' => 'Giờ lớp.'),
						array('name' => 'class_place', 'type' => 'string', 'required' => false, 'desc' => 'Địa điểm lớp.'),
					),
					'returns' => 'success, gd14, compare.',
				),
				array(
					'mode' => 'class_reg_list',
					'title' => 'Lịch sử đăng ký lớp',
					'desc' => 'Các lần đăng ký lớp (Lần 1, Lần 2, Học lại) của khách.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
					),
					'returns' => 'class_reg {logs[], by_class, rights_label, hint, class_options[]}.',
				),
				array(
					'mode' => 'class_reg_add',
					'title' => 'Thêm lần đăng ký lớp',
					'desc' => 'Ghi thêm 1 lần đăng ký lớp. class_code = combo_mqbb_pcth sẽ ghi cả MQBB và PCTH.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'registered_on', 'type' => 'date', 'required' => false, 'desc' => 'YYYY-MM-DD (alias: date).'),
						array('name' => 'entry_kind', 'type' => 'string', 'required' => false, 'desc' => 'register | retake | … (alias: kind). Mặc định register.'),
						array('name' => 'class_code', 'type' => 'string', 'required' => false, 'desc' => 'mqbb | pcth | pcth_cb | combo_mqbb_pcth (alias: class).'),
					),
					'returns' => 'success, class_reg, gift.',
				),
				array(
					'mode' => 'credential_get',
					'title' => 'Đọc trạng thái bằng/tài khoản',
					'desc' => 'Trạng thái "Đã cấp bằng" và "Đã cấp tài khoản" của khách.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
					),
					'returns' => 'credentials {da_cap_bang, da_cap_tai_khoan, bang_options[], tk_options[]}.',
				),
				array(
					'mode' => 'credential_save',
					'title' => 'Lưu trạng thái bằng/tài khoản',
					'desc' => 'Cập nhật trạng thái cấp bằng / cấp tài khoản.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'da_cap_bang', 'type' => 'string', 'required' => true, 'desc' => 'Chưa cấp | Đã cấp.'),
						array('name' => 'da_cap_tai_khoan', 'type' => 'string', 'required' => true, 'desc' => 'Chưa cấp | Đã cấp | Đã cấp tài khoản.'),
					),
					'returns' => 'credentials (đã lưu).',
				),
				array(
					'mode' => 'save_tags',
					'title' => 'Gắn tag cho khách',
					'desc' => 'Thay toàn bộ tag của khách bằng danh sách mới.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'tags', 'type' => 'array|string', 'required' => true, 'desc' => 'Mảng tên tag, JSON array, hoặc chuỗi phân tách bởi dấu phẩy.'),
					),
					'returns' => 'success, tags[].',
				),
				array(
					'mode' => 'save_inline_fields',
					'title' => 'Sửa nhanh SĐT / địa chỉ / mô hình',
					'desc' => 'Cập nhật inline một số trường ngay trên bảng danh sách.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'phone', 'type' => 'string', 'required' => false, 'desc' => 'Số điện thoại mới.'),
						array('name' => 'address', 'type' => 'string', 'required' => false, 'desc' => 'Địa chỉ mới (alias: mailingstreet).'),
						array('name' => 'business_model', 'type' => 'string', 'required' => false, 'desc' => 'Mô hình kinh doanh mới.'),
					),
					'returns' => 'success, contact.',
				),
				array(
					'mode' => 'save_customer_code',
					'title' => 'Đặt mã khách hàng',
					'desc' => 'Gán mã khách hàng (chỉ Admin / Sales / Kế toán).',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'customer_code', 'type' => 'string', 'required' => true, 'desc' => 'Mã khách (1–100 ký tự, chữ/số/_-.).'),
					),
					'returns' => 'success, code, message.',
				),
				array(
					'mode' => 'check_customer_code',
					'title' => 'Kiểm tra mã khách hàng',
					'desc' => 'Kiểm tra mã có hợp lệ và trùng hay không trước khi lưu.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => false, 'desc' => 'Contact ID (để loại trừ chính nó).'),
						array('name' => 'customer_code', 'type' => 'string', 'required' => true, 'desc' => 'Mã cần kiểm tra.'),
					),
					'returns' => 'success (bool), code, message.',
				),
				array(
					'mode' => 'save_offline_attend',
					'title' => 'Ghi điểm danh offline',
					'desc' => 'Ghi nhận khách có mặt tại một buổi lớp offline.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'class_code', 'type' => 'string', 'required' => true, 'desc' => 'Mã lớp (mqbb | pcth | pcth_cb).'),
						array('name' => 'datetime', 'type' => 'datetime', 'required' => true, 'desc' => 'Thời điểm điểm danh.'),
					),
					'returns' => 'success, offline_attend.',
				),
				array(
					'mode' => 'save_next_action',
					'title' => 'Lưu hành động tiếp theo',
					'desc' => 'Ghi chú hành động tiếp theo của khách (tối đa 255 ký tự).',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'next_action', 'type' => 'string', 'required' => true, 'desc' => 'Nội dung hành động.'),
					),
					'returns' => 'success, next_action.',
				),
				array(
					'mode' => 'offline_class_add',
					'title' => 'Thêm lớp offline',
					'desc' => 'Thêm 1 lớp vào danh mục lớp offline.',
					'write' => true,
					'params' => array(
						array('name' => 'label', 'type' => 'string', 'required' => true, 'desc' => 'Tên lớp.'),
					),
					'returns' => 'success, offline_classes[].',
				),
				array(
					'mode' => 'offline_class_delete',
					'title' => 'Xoá lớp offline',
					'desc' => 'Xoá 1 lớp khỏi danh mục lớp offline.',
					'write' => true,
					'params' => array(
						array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã lớp.'),
					),
					'returns' => 'success, offline_classes[].',
				),
				array(
					'mode' => 'business_model_add',
					'title' => 'Thêm mô hình kinh doanh',
					'desc' => 'Thêm 1 mô hình kinh doanh vào catalog.',
					'write' => true,
					'params' => array(
						array('name' => 'label', 'type' => 'string', 'required' => true, 'desc' => 'Tên mô hình.'),
					),
					'returns' => 'success, business_models[].',
				),
				array(
					'mode' => 'business_model_delete',
					'title' => 'Xoá mô hình kinh doanh',
					'desc' => 'Xoá 1 mô hình kinh doanh khỏi catalog.',
					'write' => true,
					'params' => array(
						array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã mô hình.'),
					),
					'returns' => 'success, business_models[].',
				),
				array(
					'mode' => 'delete',
					'title' => 'Xoá khách hàng',
					'desc' => 'Xoá khách hàng (soft delete trong CRM).',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
					),
					'returns' => 'success.',
				),
				array(
					'mode' => 'last_touch_call_list',
					'title' => 'Lịch sử gọi gần nhất',
					'desc' => 'Các lần gọi gần nhất của khách + trạng thái quy tắc 3 lần gọi.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
					),
					'returns' => 'lastTouchCalls {calls[], count, next_n, max_calls, hint}.',
				),
				array(
					'mode' => 'last_touch_call_log',
					'title' => 'Ghi nhận 1 lần gọi',
					'desc' => 'Ghi 1 lần gọi vào lịch sử chăm sóc khách hàng.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'call_result', 'type' => 'string', 'required' => true, 'desc' => 'Kết quả gọi (alias: result).'),
						array('name' => 'note', 'type' => 'string', 'required' => false, 'desc' => 'Ghi chú cuộc gọi.'),
					),
					'returns' => 'success, lastTouchCalls, logged.',
				),
				array(
					'mode' => 'edubit_renew',
					'title' => 'Gia hạn quyền Edubit',
					'desc' => 'Gia hạn quyền truy cập Edubit cho khách.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object tuỳ chọn (course_id, reason…).'),
					),
					'returns' => 'success, contact.',
				),
				array(
					'mode' => 'edubit_sync_progress',
					'title' => 'Đồng bộ tiến độ Edubit (1 khách)',
					'desc' => 'Lấy tiến độ học mới nhất từ Edubit về 1 khách.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
					),
					'returns' => 'success, contact.',
				),
				array(
					'mode' => 'edubit_sync_all',
					'title' => 'Đồng bộ tiến độ Edubit (hàng loạt)',
					'desc' => 'Đồng bộ tiến độ Edubit cho nhiều khách.',
					'write' => true,
					'params' => array(
						array('name' => 'limit', 'type' => 'int', 'required' => false, 'desc' => 'Số khách tối đa, mặc định 150.'),
					),
					'returns' => 'success, synced, message.',
				),
				array(
					'mode' => 'product_catalog',
					'title' => 'Catalog sản phẩm',
					'desc' => 'Danh sách sản phẩm dùng cho bán kèm.',
					'write' => false,
					'params' => array(),
					'returns' => 'catalog[] (id, label, price…).',
				),
				array(
					'mode' => 'edubit_provision',
					'title' => 'Cấp tài khoản Edubit',
					'desc' => 'Tạo/cấp tài khoản Edubit cho khách và ghi khóa học đã mua.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object (course_id | course_ids, email, name, phone).'),
					),
					'returns' => 'success, contact, courses[].',
				),
				array(
					'mode' => 'care_history',
					'title' => 'Lịch sử chăm sóc khách hàng',
					'desc' => 'Các hoạt động chăm sóc gần nhất của khách.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
					),
					'returns' => 'care_history[] (6 bản ghi gần nhất).',
				),
				array(
					'mode' => 'offline_gd11_apply',
					'title' => 'Áp dụng quy trình GD11',
					'desc' => 'Ghi kết quả một bước GD11 (offline) cho khách.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object gồm action và dữ liệu bước.'),
					),
					'returns' => 'success, contact.',
				),
				array(
					'mode' => 'create_meta',
					'title' => 'Metadata form tạo khách',
					'desc' => 'Các lựa chọn dùng cho form tạo khách mới (mô hình KD, NV phụ trách, trạng thái bằng).',
					'write' => false,
					'params' => array(),
					'returns' => 'business_models[], assignable_users[], can_edit_code, credentials.',
				),
				array(
					'mode' => 'contact_summary',
					'title' => 'Tóm tắt khách vừa tạo',
					'desc' => 'Thông tin tối thiểu của khách (dùng sau khi tạo để chuyển sang trang chi tiết).',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
					),
					'returns' => 'contact_id, customer_code, label, firstname, lastname, phone, email, address.',
				),
				array(
					'mode' => 'zalo_oa_open',
					'title' => 'Mở chat Zalo OA của khách',
					'desc' => 'Trả về link mở chat Zalo OA gắn với khách.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
					),
					'returns' => 'success, chat_url, zalo_user_id.',
				),
			),
		);
	}

	protected static function contactsFinanceApi() {
		return array(
			'code' => 'contacts_finance',
			'group' => 'contact',
			'title' => 'Contacts Finance API',
			'desc' => 'Công nợ, chiết khấu thanh toán, điều chỉnh nợ của khách hàng.',
			'method' => 'POST',
			'url' => 'index.php?module=Contacts&action=FinanceApi',
			'auth' => 'session',
			'perm' => 'Contacts → DetailView + index',
			'csrf' => true,
			'notes' => 'Mọi mode kiểm tra quyền DetailView theo từng record. '
				. 'Chiết khấu thanh toán tự động bị chặn nếu vượt quá phần còn phải thu của đơn.',
			'modes' => array(
				array(
					'mode' => 'summary',
					'title' => 'Tổng quan công nợ',
					'desc' => 'Tổng đơn, đã trả, còn phải thu, tổng chiết khấu và lịch sử điều chỉnh nợ.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID (alias: id).'),
					),
					'returns' => 'summary {contact_id, orders[], order_count, total, paid, remaining, discount_total, adjustments[], receivable, has_debt, *_display}.',
					'example' => array('record' => 106915),
				),
				array(
					'mode' => 'get',
					'title' => 'Tổng quan công nợ (alias)',
					'desc' => 'Giống mode summary.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID (alias: id).'),
					),
					'returns' => 'summary (như mode summary).',
				),
				array(
					'mode' => 'order_detail',
					'title' => 'Chi tiết 1 đơn hàng',
					'desc' => 'Chi tiết đơn + các dòng sản phẩm + lịch sử chi trả.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'salesorder_id', 'type' => 'int', 'required' => true, 'desc' => 'SalesOrder ID (alias: order_id).'),
					),
					'returns' => 'order {id, order_no, subject, total, paid, remaining, base_discount, payment_discount, total_discount, payments[], lines[]}.',
				),
				array(
					'mode' => 'apply_discount',
					'title' => 'Áp dụng chiết khấu thanh toán',
					'desc' => 'Cộng thêm chiết khấu thanh toán vào chiết khấu của đơn và giảm tổng tiền đơn.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'items', 'type' => 'string|json', 'required' => true, 'desc' => 'Danh sách CK: "12:200000|15:150000" hoặc [{"order_id":12,"amount":200000}].'),
						array('name' => 'note', 'type' => 'string', 'required' => false, 'desc' => 'Ghi chú lưu lịch sử.'),
					),
					'returns' => 'success, applied[] {order_id, amount, discount_before, discount_after, base_discount}, summary (cập nhật).',
					'example' => array('record' => 106915, 'items' => '12:200000', 'note' => 'Khách thân thiết'),
				),
				array(
					'mode' => 'adjust_debt',
					'title' => 'Điều chỉnh nợ',
					'desc' => 'Tăng (>0) hoặc giảm (<0) công nợ của khách kèm ngày và mô tả.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'amount', 'type' => 'number', 'required' => true, 'desc' => 'Số tiền điều chỉnh. Dương = tăng nợ, âm = giảm nợ.'),
						array('name' => 'date', 'type' => 'date', 'required' => false, 'desc' => 'YYYY-MM-DD, mặc định hôm nay.'),
						array('name' => 'description', 'type' => 'string', 'required' => false, 'desc' => 'Mô tả điều chỉnh.'),
					),
					'returns' => 'success, summary (cập nhật).',
					'example' => array('record' => 106915, 'amount' => -100000, 'description' => 'Hoàn 1 phần nợ do đổi hàng'),
				),
			),
		);
	}

	protected static function contactsCommerceApi() {
		return array(
			'code' => 'contacts_commerce',
			'group' => 'contact',
			'title' => 'Contacts Commerce API',
			'desc' => 'Lịch sử mua hàng và liên kết đơn hàng cho khách hàng.',
			'method' => 'POST',
			'url' => 'index.php?module=Contacts&action=CommerceApi',
			'auth' => 'session',
			'perm' => 'Contacts → DetailView + index',
			'csrf' => true,
			'notes' => 'Nguồn dữ liệu là SalesOrder (kể cả đơn chỉ liên kết qua quan hệ với Contact).',
			'modes' => array(
				array(
					'mode' => 'get',
					'title' => 'Lịch sử mua hàng',
					'desc' => 'Các đơn hàng của khách kèm sản phẩm đã mua.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID (alias: id).'),
					),
					'returns' => 'purchases[] (orders, products, totals…).',
				),
				array(
					'mode' => 'link_order',
					'title' => 'Liên kết đơn hàng',
					'desc' => 'Gắn 1 SalesOrder vào khách hàng (dùng cho đơn tạo ở nơi khác).',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Contact ID.'),
						array('name' => 'salesorder_id', 'type' => 'int', 'required' => true, 'desc' => 'SalesOrder ID (alias: salesorderid).'),
					),
					'returns' => 'success, purchases[] (đã cập nhật).',
				),
				array(
					'mode' => 'search_orders',
					'title' => 'Tìm đơn hàng',
					'desc' => 'Tìm đơn hàng theo số đơn / khách / SĐT.',
					'write' => false,
					'params' => array(
						array('name' => 'q', 'type' => 'string', 'required' => true, 'desc' => 'Từ khoá tìm kiếm.'),
					),
					'returns' => 'orders[] (id, order_no, subject, total…).',
				),
			),
		);
	}

	protected static function potentialsCommerceApi() {
		return array(
			'code' => 'potentials_commerce',
			'group' => 'lead',
			'title' => 'Potentials Commerce API',
			'desc' => 'Lịch sử mua hàng, hợp đồng dịch vụ và nhật ký tương tác của cơ hội.',
			'method' => 'POST',
			'url' => 'index.php?module=Potentials&action=CommerceApi',
			'auth' => 'session',
			'perm' => 'Potentials → DetailView + index',
			'csrf' => true,
			'notes' => 'Tương tự Contacts Commerce API nhưng trên đối tượng Cơ hội.',
			'modes' => array(
				array(
					'mode' => 'get',
					'title' => 'Lịch sử mua hàng của cơ hội',
					'desc' => 'Các đơn hàng gắn với cơ hội.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Potentials ID (alias: id).'),
					),
					'returns' => 'purchases[].',
				),
				array(
					'mode' => 'link_order',
					'title' => 'Liên kết đơn hàng cho cơ hội',
					'desc' => 'Gắn SalesOrder vào cơ hội.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Potentials ID.'),
						array('name' => 'salesorder_id', 'type' => 'int', 'required' => true, 'desc' => 'SalesOrder ID.'),
					),
					'returns' => 'success, purchases[].',
				),
				array(
					'mode' => 'search_orders',
					'title' => 'Tìm đơn hàng',
					'desc' => 'Tìm đơn hàng theo từ khoá.',
					'write' => false,
					'params' => array(
						array('name' => 'q', 'type' => 'string', 'required' => true, 'desc' => 'Từ khoá.'),
					),
					'returns' => 'orders[].',
				),
				array(
					'mode' => 'get_service_contracts',
					'title' => 'Hợp đồng dịch vụ',
					'desc' => 'Các hợp đồng dịch vụ gắn với cơ hội.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Potentials ID.'),
					),
					'returns' => 'contracts[].',
				),
				array(
					'mode' => 'interaction_log',
					'title' => 'Nhật ký tương tác',
					'desc' => 'Nhật ký các lần tương tác/gọi với khách của cơ hội.',
					'write' => false,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Potentials ID.'),
					),
					'returns' => 'log {entries[], count}.',
				),
				array(
					'mode' => 'log_call',
					'title' => 'Ghi 1 lần gọi',
					'desc' => 'Ghi nhận 1 lần gọi vào nhật ký tương tác.',
					'write' => true,
					'params' => array(
						array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Potentials ID.'),
						array('name' => 'result', 'type' => 'string', 'required' => true, 'desc' => 'Kết quả gọi.'),
						array('name' => 'note', 'type' => 'string', 'required' => false, 'desc' => 'Ghi chú.'),
					),
					'returns' => 'success, log.',
				),
			),
		);
	}

	protected static function leadsModernApi() {
		return array(
			'code' => 'leads_modern',
			'group' => 'lead',
			'title' => 'Leads Modern API',
			'desc' => 'Toàn bộ nghiệp vụ Lead: danh sách, lưu, GD11/GD12/GD14, Google Sheet, sản phẩm, chuyển đổi.',
			'method' => 'POST',
			'url' => 'index.php?module=Leads&action=ModernApi',
			'auth' => 'session',
			'perm' => 'Leads → index',
			'csrf' => true,
			'notes' => 'API lớn nhất của CRM. Tất cả mode ghi dữ liệu đều yêu cầu token CSRF __vtrftk.',
			'modes' => array(
				array('mode' => 'list', 'title' => 'Danh sách Lead', 'desc' => 'Danh sách lead kèm phân khúc, tag, xác minh, hàng đợi follow-up.', 'write' => false, 'params' => array(array('name' => 'preview', 'type' => 'int', 'required' => false, 'desc' => '1 = tải bản xem trước giới hạn nhỏ.')), 'returns' => 'leads[], total, segments, options.'),
				array('mode' => 'get', 'title' => 'Chi tiết Lead', 'desc' => 'Toàn bộ dữ liệu 1 lead kèm lịch sử cập nhật và bình luận.', 'write' => false, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'lead, updates[], comments[], care_history[].'),
				array('mode' => 'updates', 'title' => 'Lịch sử cập nhật', 'desc' => 'Các cập nhật gần nhất của lead.', 'write' => false, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'updates[].'),
				array('mode' => 'comments', 'title' => 'Bình luận', 'desc' => 'Danh sách bình luận của lead.', 'write' => false, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'comments[].'),
				array('mode' => 'care_history', 'title' => 'Lịch sử chăm sóc', 'desc' => 'Hoạt động chăm sóc của lead.', 'write' => false, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'care_history[].'),
				array('mode' => 'comment_save', 'title' => 'Thêm bình luận', 'desc' => 'Ghi 1 bình luận mới vào lead.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'comment', 'type' => 'string', 'required' => true, 'desc' => 'Nội dung bình luận.')), 'returns' => 'success, comment.'),
				array('mode' => 'bulk_assign_owner', 'title' => 'Gán phụ trách hàng loạt', 'desc' => 'Chuyển nhiều lead sang 1 nhân viên phụ trách.', 'write' => true, 'params' => array(array('name' => 'ids', 'type' => 'array|string', 'required' => true, 'desc' => 'Danh sách Lead ID.'), array('name' => 'owner_id', 'type' => 'int', 'required' => true, 'desc' => 'User ID mới.')), 'returns' => 'success, updated.'),
				array('mode' => 'dedupe_leads', 'title' => 'Gộp lead trùng', 'desc' => 'Tìm và gộp các lead trùng SĐT/tên.', 'write' => true, 'params' => array(), 'returns' => 'success, groups[], merged.'),
				array('mode' => 'save', 'title' => 'Tạo / cập nhật Lead', 'desc' => 'Lưu lead mới hoặc cập nhật lead hiện có.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => false, 'desc' => 'Lead ID khi cập nhật.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object dữ liệu lead.')), 'returns' => 'success, lead, record_id.'),
				array('mode' => 'save_next_action', 'title' => 'Lưu hành động tiếp theo', 'desc' => 'Ghi hành động tiếp theo của lead.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'next_action', 'type' => 'string', 'required' => true, 'desc' => 'Nội dung.')), 'returns' => 'success, next_action.'),
				array('mode' => 'save_inline_category_tags', 'title' => 'Lưu tag phân loại inline', 'desc' => 'Gắn nhanh tag nhóm / phân khúc / trạng thái trên bảng.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'tags', 'type' => 'array|string', 'required' => true, 'desc' => 'Danh sách tag.')), 'returns' => 'success, tags[].'),
				array('mode' => 'delete', 'title' => 'Xoá Lead', 'desc' => 'Xoá lead.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success.'),
				array('mode' => 'soft_delete', 'title' => 'Chuyển lead vào thùng rác', 'desc' => 'Xoá mềm, có thể khôi phục lại.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success.'),
				array('mode' => 'restore_lead', 'title' => 'Khôi phục lead', 'desc' => 'Đưa lead từ thùng rác về lại danh sách.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success.'),
				array('mode' => 'purge_lead', 'title' => 'Xoá vĩnh viễn lead', 'desc' => 'Xoá hẳn khỏi database. Không thể hoàn tác.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success.'),
				array('mode' => 'list_trash', 'title' => 'Danh sách thùng rác', 'desc' => 'Các lead đã xoá mềm.', 'write' => false, 'params' => array(), 'returns' => 'leads[].'),
				array('mode' => 'merge_leads', 'title' => 'Gộp lead', 'desc' => 'Gộp 1 lead vào lead khác (giữ dữ liệu đầy đủ nhất).', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead chính.'), array('name' => 'merge_ids', 'type' => 'array|string', 'required' => true, 'desc' => 'Các Lead ID cần gộp vào.')), 'returns' => 'success, merged.'),
				array('mode' => 'sheet_settings_get', 'title' => 'Đọc cấu hình Google Sheet', 'desc' => 'Cấu hình nguồn Google Sheet hiện tại.', 'write' => false, 'params' => array(), 'returns' => 'settings, sources[].'),
				array('mode' => 'sheet_settings_save', 'title' => 'Lưu cấu hình Google Sheet', 'desc' => 'Lưu cấu hình sheet + service account.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object cấu hình.')), 'returns' => 'success, settings.'),
				array('mode' => 'sheet_source_save', 'title' => 'Thêm nguồn sheet', 'desc' => 'Thêm 1 nguồn sheet và ánh xạ cột.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object nguồn.')), 'returns' => 'success, source.'),
				array('mode' => 'sheet_source_delete', 'title' => 'Xoá nguồn sheet', 'desc' => 'Xoá 1 nguồn sheet.', 'write' => true, 'params' => array(array('name' => 'source_id', 'type' => 'string', 'required' => true, 'desc' => 'ID nguồn.')), 'returns' => 'success.'),
				array('mode' => 'sheet_source_test', 'title' => 'Test nguồn sheet', 'desc' => 'Kết nối thử 1 nguồn sheet, đọc vài dòng để kiểm tra ánh xạ cột.', 'write' => true, 'params' => array(array('name' => 'source_id', 'type' => 'string', 'required' => true, 'desc' => 'ID nguồn.')), 'returns' => 'success, preview[], error.'),
				array('mode' => 'sheet_poll_now', 'title' => 'Kéo dữ liệu ngay', 'desc' => 'Kích hoạt poll sheet ngay lập tức thay vì chờ cron.', 'write' => true, 'params' => array(array('name' => 'source_id', 'type' => 'string', 'required' => false, 'desc' => 'ID nguồn. Bỏ trống = tất cả.')), 'returns' => 'success, imported, error.'),
				array('mode' => 'sheet_poll_status', 'title' => 'Trạng thái poll sheet', 'desc' => 'Trạng thái lần poll gần nhất của các nguồn.', 'write' => false, 'params' => array(), 'returns' => 'sources[] {status, last_poll_at, imported, error}.'),
				array('mode' => 'sales_verify_options', 'title' => 'Bộ câu hỏi bán hàng', 'desc' => 'Các bộ câu hỏi xác minh (GD14, sàng lọc…).', 'write' => false, 'params' => array(), 'returns' => 'questions[], courses[], options.'),
				array('mode' => 'sales_verify_preview', 'title' => 'Xem trước câu trả lời', 'desc' => 'Tạo bản xem trước câu hỏi cho 1 lead (không lưu).', 'write' => false, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'questions[], answers.'),
				array('mode' => 'gd14_verify_save', 'title' => 'Lưu xác minh GD14', 'desc' => 'Lưu kết quả xác minh GD14 của lead.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object trả lời.')), 'returns' => 'success, gd14.'),
				array('mode' => 'gd14_payment_confirm', 'title' => 'Xác nhận thanh toán GD14', 'desc' => 'Đánh dấu lead đã thanh toán bước GD14.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object tuỳ chọn.')), 'returns' => 'success, lead.'),
				array('mode' => 'sales_verify_save', 'title' => 'Lưu xác minh bán hàng', 'desc' => 'Lưu kết quả xác minh bán hàng của lead.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object trả lời.')), 'returns' => 'success, gd14.'),
				array('mode' => 'revise_screening', 'title' => 'Sàng lọc lại', 'desc' => 'Tính lại kết quả sàng lọc khi thay đổi tiêu chí.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success, screening.'),
				array('mode' => 'online_verify_preview', 'title' => 'Xem trước xác minh online', 'desc' => 'Bản xem trước bộ câu hỏi online (GD12).', 'write' => false, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'questions[], answers.'),
				array('mode' => 'online_verify_save', 'title' => 'Lưu xác minh online', 'desc' => 'Lưu kết quả xác minh online (GD12).', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object trả lời.')), 'returns' => 'success.'),
				array('mode' => 'online_gd12_transfer_from_offline', 'title' => 'Chuyển GD12 từ offline sang online', 'desc' => 'Chuyển lead đã học offline sang quy trình online.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success, lead.'),
				array('mode' => 'online_gd12_transfer_from_online', 'title' => 'Chuyển GD12 từ online sang offline', 'desc' => 'Chuyển ngược quy trình về offline.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success, lead.'),
				array('mode' => 'online_edubit_courses', 'title' => 'Khoá học Edubit', 'desc' => 'Catalog khoá học Edubit để chọn.', 'write' => false, 'params' => array(), 'returns' => 'courses[] {course_id, label, progress_pct}.'),
				array('mode' => 'online_edubit_provision', 'title' => 'Cấp tài khoản Edubit', 'desc' => 'Cấp tài khoản Edubit cho lead.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object (course_id, email…).')), 'returns' => 'success, lead, courses[].'),
				array('mode' => 'online_edubit_sync_progress', 'title' => 'Đồng bộ tiến độ Edubit', 'desc' => 'Lấy tiến độ mới nhất từ Edubit.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success, lead.'),
				array('mode' => 'online_edubit_renew', 'title' => 'Gia hạn Edubit', 'desc' => 'Gia hạn quyền truy cập Edubit.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object (reason…).')), 'returns' => 'success, lead.'),
				array('mode' => 'offline_gd11_apply', 'title' => 'Áp dụng GD11 offline', 'desc' => 'Ghi kết quả bước GD11 cho lead offline.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object (action + dữ liệu bước).')), 'returns' => 'success, lead.'),
				array('mode' => 'offline_gd11_step2', 'title' => 'GD11 bước 2', 'desc' => 'Ghi dữ liệu bước 2 của quy trình GD11 offline.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object dữ liệu bước.')), 'returns' => 'success, lead.'),
				array('mode' => 'offline_gd11_step2_remind', 'title' => 'Nhắc GD11 bước 2', 'desc' => 'Đặt lịch nhắc lại cho bước 2.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'success, remind_at.'),
				array('mode' => 'r1_notif_action', 'title' => 'Hành động nhắc R1', 'desc' => 'Ghi nhận kết quả xử lý nhắc R1 (nhắc gọi lại / không nghe máy…).', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'action', 'type' => 'string', 'required' => true, 'desc' => 'Mã hành động: hen_goi_lai | khong_nghe_may | sai_thong_tin | chuyen_chuong_trinh | ngung_cskh.')), 'returns' => 'success, lead.'),
				array('mode' => 'segments_list', 'title' => 'Danh sách phân khúc', 'desc' => 'Các phân khúc lead đang dùng.', 'write' => false, 'params' => array(), 'returns' => 'segments[] {id, name, count}.'),
				array('mode' => 'segments_save', 'title' => 'Lưu phân khúc', 'desc' => 'Tạo / cập nhật phân khúc.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object phân khúc.')), 'returns' => 'success, segment.'),
				array('mode' => 'seed', 'title' => 'Nạp dữ liệu mẫu', 'desc' => 'Tạo dữ liệu mẫu cho môi trường demo. Chỉ dùng khi phát triển.', 'write' => true, 'params' => array(), 'returns' => 'success, created.'),
				array('mode' => 'link_order', 'title' => 'Liên kết đơn hàng', 'desc' => 'Gắn SalesOrder vào lead.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'salesorder_id', 'type' => 'int', 'required' => true, 'desc' => 'SalesOrder ID.')), 'returns' => 'success, purchases[].'),
				array('mode' => 'link_activity', 'title' => 'Liên kết hoạt động', 'desc' => 'Gắn hoạt động (task/call/event) vào lead.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'activity_id', 'type' => 'int', 'required' => true, 'desc' => 'Activity ID.')), 'returns' => 'success.'),
				array('mode' => 'last_touch_call_list', 'title' => 'Lịch sử gọi gần nhất', 'desc' => 'Các lần gọi gần nhất của lead.', 'write' => false, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.')), 'returns' => 'lastTouchCalls.'),
				array('mode' => 'last_touch_call_log', 'title' => 'Ghi nhận 1 lần gọi', 'desc' => 'Ghi 1 lần gọi vào lịch sử.', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'call_result', 'type' => 'string', 'required' => true, 'desc' => 'Kết quả gọi.'), array('name' => 'note', 'type' => 'string', 'required' => false, 'desc' => 'Ghi chú.')), 'returns' => 'success, lastTouchCalls, logged.'),
				array('mode' => 'calendar_tasks_sync', 'title' => 'Đồng bộ task lịch', 'desc' => 'Đồng bộ task giữa CRM và Google Calendar.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object tuỳ chọn.')), 'returns' => 'success, synced.'),
				array('mode' => 'search_orders', 'title' => 'Tìm đơn hàng', 'desc' => 'Tìm SalesOrder theo từ khoá.', 'write' => false, 'params' => array(array('name' => 'q', 'type' => 'string', 'required' => true, 'desc' => 'Từ khoá.')), 'returns' => 'orders[].'),
				array('mode' => 'product_catalog', 'title' => 'Catalog sản phẩm', 'desc' => 'Danh sách sản phẩm.', 'write' => false, 'params' => array(), 'returns' => 'catalog[].'),
				array('mode' => 'product_upsert', 'title' => 'Thêm / sửa sản phẩm', 'desc' => 'Tạo hoặc cập nhật 1 sản phẩm trong danh mục của lead.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object sản phẩm.')), 'returns' => 'success, product.'),
				array('mode' => 'product_remove', 'title' => 'Xoá sản phẩm', 'desc' => 'Gỡ sản phẩm khỏi danh mục của lead.', 'write' => true, 'params' => array(array('name' => 'product_id', 'type' => 'int', 'required' => true, 'desc' => 'ID sản phẩm.')), 'returns' => 'success.'),
				array('mode' => 'product_set_stage', 'title' => 'Đổi giai đoạn sản phẩm', 'desc' => 'Chuyển sản phẩm sang giai đoạn tiếp theo trong phễu.', 'write' => true, 'params' => array(array('name' => 'product_id', 'type' => 'int', 'required' => true, 'desc' => 'ID sản phẩm.'), array('name' => 'stage', 'type' => 'string', 'required' => true, 'desc' => 'Giai đoạn mới.')), 'returns' => 'success, product.'),
				array('mode' => 'convert', 'title' => 'Chuyển đổi Lead', 'desc' => 'Chuyển lead thành khách hàng (Contact).', 'write' => true, 'params' => array(array('name' => 'record', 'type' => 'int', 'required' => true, 'desc' => 'Lead ID.'), array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object dữ liệu bổ sung.')), 'returns' => 'success, contact_id, contact.'),
			),
		);
	}

	protected static function warehouseApi() {
		return array(
			'code' => 'warehouse',
			'group' => 'warehouse',
			'title' => 'Warehouse Management API',
			'desc' => 'Quản lý kho, phiếu nhập/xuất, nhà cung cấp, chuyển hàng MISA, QC ảnh.',
			'method' => 'POST',
			'url' => 'index.php?module=Warehouse&action=WhMgmtApi',
			'auth' => 'session',
			'perm' => 'Warehouse → index (một số mode NCC cần quyền quản lý NCC)',
			'csrf' => true,
			'notes' => 'Payload phức tạp được gửi dạng JSON trong tham số "payload" hoặc form field.',
			'modes' => array(
				array('mode' => 'state', 'title' => 'Toàn bộ trạng thái kho', 'desc' => 'Snapshot trạng thái hệ thống kho (kho, tồn, cấu hình).', 'write' => false, 'params' => array(), 'returns' => 'state {warehouses[], products[], settings}.'),
				array('mode' => 'list', 'title' => 'Danh sách kho', 'desc' => 'Các kho đang hoạt động.', 'write' => false, 'params' => array(), 'returns' => 'warehouses[] {id, name, address}.'),
				array('mode' => 'get', 'title' => 'Chi tiết 1 kho', 'desc' => 'Thông tin kho + dữ liệu tồn kho của kho đó.', 'write' => false, 'params' => array(array('name' => 'id', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho (alias: whId).')), 'returns' => 'warehouse, data, canStockFillAdmin.'),
				array('mode' => 'save', 'title' => 'Tạo / sửa kho', 'desc' => 'Lưu thông tin kho.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object kho.')), 'returns' => 'success, warehouse.'),
				array('mode' => 'delete', 'title' => 'Xoá kho', 'desc' => 'Xoá 1 kho.', 'write' => true, 'params' => array(array('name' => 'id', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.')), 'returns' => 'success.'),
				array('mode' => 'archive', 'title' => 'Lưu trữ kho', 'desc' => 'Chuyển kho sang trạng thái lưu trữ.', 'write' => true, 'params' => array(array('name' => 'id', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.')), 'returns' => 'success, warehouse.'),
				array('mode' => 'seed', 'title' => 'Nạp dữ liệu kho mẫu', 'desc' => 'Tạo kho / sản phẩm mẫu. Chỉ dùng khi phát triển.', 'write' => true, 'params' => array(), 'returns' => 'success, state.'),
				array('mode' => 'product_catalog', 'title' => 'Catalog sản phẩm kho', 'desc' => 'Danh sách hàng hoá trong kho.', 'write' => false, 'params' => array(), 'returns' => 'products[] {id, name, unit, stock}.'),
				array('mode' => 'save_receipt', 'title' => 'Lưu phiếu nhập kho', 'desc' => 'Tạo phiếu nhập (alias: save_purchase).', 'write' => true, 'params' => array(array('name' => 'whId', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object phiếu nhập.')), 'returns' => 'success, receipt, state.'),
				array('mode' => 'save_purchase', 'title' => 'Lưu phiếu nhập kho (alias)', 'desc' => 'Alias của mode save_receipt — cùng cách xử lý, dùng cho tương thích tên cũ.', 'write' => true, 'params' => array(array('name' => 'whId', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object phiếu nhập.')), 'returns' => 'success, receipt, state.'),
				array('mode' => 'complete_purchase', 'title' => 'Hoàn tất phiếu nhập', 'desc' => 'Chuyển phiếu nhập nháp thành phiếu hoàn chỉnh (ghi tồn kho).', 'write' => true, 'params' => array(array('name' => 'whId', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.'), array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã phiếu nháp.')), 'returns' => 'success, receipt, state.'),
				array('mode' => 'cancel_purchase', 'title' => 'Huỷ phiếu nhập', 'desc' => 'Huỷ phiếu nhập nháp.', 'write' => true, 'params' => array(array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã phiếu.')), 'returns' => 'success, state.'),
				array('mode' => 'list_purchases', 'title' => 'Danh sách phiếu nhập', 'desc' => 'Các phiếu nhập của 1 kho.', 'write' => false, 'params' => array(array('name' => 'whId', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.')), 'returns' => 'purchases[].'),
				array('mode' => 'get_purchase', 'title' => 'Chi tiết phiếu nhập', 'desc' => 'Chi tiết 1 phiếu nhập kèm các dòng hàng.', 'write' => false, 'params' => array(array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã phiếu.')), 'returns' => 'purchase, lines[].'),
				array('mode' => 'transfer_purchase_misa', 'title' => 'Chuyển phiếu nhập sang MISA', 'desc' => 'Đẩy phiếu nhập lên MISA (nếu đã cấu hình kết nối).', 'write' => true, 'params' => array(array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã phiếu.'), array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object tuỳ chọn.')), 'returns' => 'success, misa_doc_no, error.'),
				array('mode' => 'transfer_issue_misa', 'title' => 'Chuyển phiếu xuất sang MISA', 'desc' => 'Đẩy phiếu xuất lên MISA.', 'write' => true, 'params' => array(array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã phiếu.')), 'returns' => 'success, misa_doc_no, error.'),
				array('mode' => 'outward_issue_misa', 'title' => 'Xuất hàng + đẩy MISA', 'desc' => 'Ghi phiếu xuất kho kèm đẩy MISA trong 1 thao tác.', 'write' => true, 'params' => array(array('name' => 'whId', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object phiếu xuất.')), 'returns' => 'success, issue, misa_doc_no.'),
				array('mode' => 'save_issue', 'title' => 'Lưu phiếu xuất', 'desc' => 'Tạo phiếu xuất kho.', 'write' => true, 'params' => array(array('name' => 'whId', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object phiếu xuất.')), 'returns' => 'success, issue.'),
				array('mode' => 'receipt_action', 'title' => 'Thao tác trên phiếu nhập', 'desc' => 'Huỷ / duyệt / sửa phiếu nhập.', 'write' => true, 'params' => array(array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã phiếu.'), array('name' => 'action', 'type' => 'string', 'required' => true, 'desc' => 'Tên hành động.'), array('name' => 'payload', 'type' => 'json', 'required' => false, 'desc' => 'Object tuỳ chọn.')), 'returns' => 'success, state.'),
				array('mode' => 'issue_action', 'title' => 'Thao tác trên phiếu xuất', 'desc' => 'Huỷ / duyệt / sửa phiếu xuất.', 'write' => true, 'params' => array(array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã phiếu.'), array('name' => 'action', 'type' => 'string', 'required' => true, 'desc' => 'Tên hành động.')), 'returns' => 'success, state.'),
				array('mode' => 'search_vendors', 'title' => 'Tìm nhà cung cấp', 'desc' => 'Tìm NCC theo từ khoá.', 'write' => false, 'params' => array(array('name' => 'q', 'type' => 'string', 'required' => true, 'desc' => 'Từ khoá.')), 'returns' => 'vendors[].'),
				array('mode' => 'list_vendors', 'title' => 'Danh sách nhà cung cấp', 'desc' => 'Toàn bộ NCC trong hệ thống kho.', 'write' => false, 'params' => array(), 'returns' => 'vendors[].'),
				array('mode' => 'vendor_ledger', 'title' => 'Sổ cái NCC', 'desc' => 'Các giao dịch công nợ với 1 NCC.', 'write' => false, 'params' => array(array('name' => 'vendor_id', 'type' => 'int', 'required' => true, 'desc' => 'ID NCC.')), 'returns' => 'ledger[], total_in, total_out.'),
				array('mode' => 'save_vendor', 'title' => 'Lưu nhà cung cấp', 'desc' => 'Tạo / cập nhật NCC.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object NCC.')), 'returns' => 'success, vendor.'),
				array('mode' => 'import_vendors', 'title' => 'Nhập NCC từ file', 'desc' => 'Import danh sách NCC.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Dữ liệu NCC cần nhập.')), 'returns' => 'success, imported, errors[].'),
				array('mode' => 'get_settings', 'title' => 'Đọc cấu hình kho', 'desc' => 'Cấu hình hệ thống kho.', 'write' => false, 'params' => array(), 'returns' => 'settings {…}.'),
				array('mode' => 'set_settings', 'title' => 'Lưu cấu hình kho', 'desc' => 'Cập nhật cấu hình hệ thống kho.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object cấu hình.')), 'returns' => 'success, settings.'),
				array('mode' => 'get_slow_moving', 'title' => 'Hàng bán chậm', 'desc' => 'Danh sách hàng tồn lâu không bán.', 'write' => false, 'params' => array(array('name' => 'days', 'type' => 'int', 'required' => false, 'desc' => 'Số ngày tồn.')), 'returns' => 'products[] {id, name, stock, days_in_stock}.'),
				array('mode' => 'search_return_sources', 'title' => 'Nguồn trả hàng', 'desc' => 'Các phiếu có thể dùng làm nguồn cho đơn trả hàng.', 'write' => false, 'params' => array(array('name' => 'q', 'type' => 'string', 'required' => false, 'desc' => 'Từ khoá.')), 'returns' => 'sources[].'),
				array('mode' => 'save_return', 'title' => 'Lưu đơn trả hàng', 'desc' => 'Tạo đơn trả hàng (nhập lại kho).', 'write' => true, 'params' => array(array('name' => 'whId', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object đơn trả hàng.')), 'returns' => 'success, return_order.'),
				array('mode' => 'return_action', 'title' => 'Thao tác trên đơn trả hàng', 'desc' => 'Duyệt / huỷ đơn trả hàng.', 'write' => true, 'params' => array(array('name' => 'code', 'type' => 'string', 'required' => true, 'desc' => 'Mã đơn.'), array('name' => 'action', 'type' => 'string', 'required' => true, 'desc' => 'Tên hành động.')), 'returns' => 'success, state.'),
				array('mode' => 'qc_upload_image', 'title' => 'Tải ảnh QC', 'desc' => 'Đẩy ảnh kiểm tra chất lượng lên kho.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object gồm dữ liệu ảnh base64.')), 'returns' => 'success, url, image.'),
				array('mode' => 'qc_delete_image', 'title' => 'Xoá ảnh QC', 'desc' => 'Xoá ảnh QC đã tải.', 'write' => true, 'params' => array(array('name' => 'image_id', 'type' => 'int', 'required' => true, 'desc' => 'ID ảnh.')), 'returns' => 'success.'),
				array('mode' => 'qc_update', 'title' => 'Cập nhật QC', 'desc' => 'Cập nhật kết quả kiểm tra chất lượng.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object QC.')), 'returns' => 'success, qc.'),
				array('mode' => 'set_stock_fill', 'title' => 'Bật chế độ bổ sung tồn kho', 'desc' => 'Cấu hình cho phép nhập nhanh tồn kho (chỉ admin kho).', 'write' => true, 'params' => array(array('name' => 'enabled', 'type' => 'int', 'required' => true, 'desc' => '1 = bật.')), 'returns' => 'success, enabled.'),
				array('mode' => 'save_stock_fill', 'title' => 'Lưu phiếu bổ sung tồn kho', 'desc' => 'Ghi phiếu bổ sung tồn kho ngoài quy trình nhập.', 'write' => true, 'params' => array(array('name' => 'whId', 'type' => 'string', 'required' => true, 'desc' => 'Mã kho.'), array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Object phiếu.')), 'returns' => 'success, receipt, state.'),
				array('mode' => 'import_stock_excel', 'title' => 'Nhập tồn kho từ Excel', 'desc' => 'Import tồn kho theo file Excel.', 'write' => true, 'params' => array(array('name' => 'payload', 'type' => 'json', 'required' => true, 'desc' => 'Dữ liệu file Excel đã parse.')), 'returns' => 'success, imported, errors[].'),
			),
		);
	}

	protected static function zaloOaWebhook() {
		return array(
			'code' => 'zalo_oa_webhook',
			'group' => 'webhook',
			'title' => 'Zalo OA Webhook (public)',
			'desc' => 'Nhận dữ liệu khách từ Zalo Official Account và tạo Lead trong CRM.',
			'method' => 'POST',
			'url' => 'index.php?module=Leads&action=ZaloOaWebhook',
			'auth' => 'public',
			'perm' => 'Không cần đăng nhập (endpoint công khai cho Zalo gọi).',
			'csrf' => false,
			'notes' => 'Luôn trả HTTP 200 kể cả khi có lỗi (chuẩn Zalo Developers). '
				. 'Body JSON hoặc form-urlencoded. Khuyến nghị dùng file /zalo_oa_webhook.php nếu có.',
			'modes' => array(
				array(
					'mode' => '(mặc định)',
					'title' => 'Tiếp nhận sự kiện Zalo OA',
					'desc' => 'Tạo hoặc cập nhật Lead từ dữ liệu người dùng gửi qua Zalo OA.',
					'write' => false,
					'params' => array(
						array('name' => 'event_name', 'type' => 'string', 'required' => false, 'desc' => 'Tên sự kiện. Có 1 trong các khoá sự kiện = payload hợp lệ.'),
						array('name' => 'sender', 'type' => 'string', 'required' => false, 'desc' => 'ID người gửi trên Zalo.'),
						array('name' => 'message', 'type' => 'string', 'required' => false, 'desc' => 'Nội dung tin nhắn.'),
						array('name' => 'follower', 'type' => 'string', 'required' => false, 'desc' => 'ID follower / OA.'),
						array('name' => 'user_id', 'type' => 'string', 'required' => false, 'desc' => 'ID người dùng (alias: uid, recipient).'),
					),
					'returns' => '{success: true, result: {ok: true, ingested: bool, lead_id?, error?}} — luôn HTTP 200.',
					'example' => array('event_name' => 'follow', 'sender' => 'zalo_uid_123', 'message' => 'Tôi muốn mở quán'),
				),
			),
		);
	}
}
