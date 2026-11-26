<?php
/*+***********************************************************************************
 * TDB CRM — seed log tích hợp giả lập.
 *
 * Ghi vào nk_api_connection (trạng thái "Đã kết nối") và nk_api_sync_log
 * (lịch sử đồng bộ mô phỏng) để màn "Tích hợp hệ thống" hiển thị đầy đủ
 * số liệu khi quay màn hình — KHÔNG gọi API thật.
 *************************************************************************************/

class DemoIntegrations {

	/** Cấu hình kết nối giả lập cho từng mã. */
	public static function connections() {
		return array(
			'misa' => array(
				'label' => 'MISA',
				'base_url' => 'https://amis.misa.com.vn',
				'creds' => array('app_id' => 'TDB-DEMO-APP', 'api_key' => 'demo-misa-key', 'username' => 'tdb-demo'),
				'extra' => array('org_company_code' => 'TDBDEMO'),
			),
			'zalo_oa' => array(
				'label' => 'Zalo OA',
				'base_url' => 'https://openapi.zalo.me/v2.0',
				'creds' => array('app_id' => 'TDB-DEMO-ZALO', 'oa_id' => '88888888', 'secret_key' => 'demo-secret', 'refresh_token' => 'demo-refresh'),
				'extra' => array('oa_name' => 'TDB Solution Zalo OA'),
			),
			'google_sheet' => array(
				'label' => 'Google Sheet',
				'base_url' => '1DemoSheetIdTDB000000000000000000',
				'creds' => array('api_key' => 'demo-sheet-key'),
				'extra' => array(),
			),
			'edubit' => array(
				'label' => 'Edubit',
				'base_url' => 'https://tdbsolution.com',
				'creds' => array('api_key' => 'demo-edubit-token'),
				'extra' => array(),
			),
			'ecommerce' => array(
				'label' => 'Website',
				'base_url' => 'https://shop.tdbsolution.com',
				'creds' => array('api_key' => 'demo-web-key'),
				'extra' => array(),
			),
			'shopee_express' => array(
				'label' => 'Shopee Express',
				'base_url' => 'https://partner.shopeexpress.vn',
				'creds' => array('api_key' => 'demo-shopee-key'),
				'extra' => array(),
			),
			'ghtk' => array(
				'label' => 'GHTK',
				'base_url' => 'https://api.ghtk.vn',
				'creds' => array('api_key' => 'demo-ghtk-token'),
				'extra' => array(),
			),
			'email_smtp' => array(
				'label' => 'Email / SMTP',
				'base_url' => 'smtp.tdbsolution.com:587',
				'creds' => array('username' => 'crm@tdbsolution.com', 'password' => 'demo-smtp-pass'),
				'extra' => array(),
			),
		);
	}

	/**
	 * Mẫu log đồng bộ: mã kết nối, loại event, tiêu đề, số bản ghi.
	 */
	public static function logTemplates() {
		return array(
			array('misa', 'sync', 'Đồng bộ danh mục vật tư lên MISA', 128),
			array('misa', 'sync', 'Gửi Đơn đặt hàng sang AMIS', 12),
			array('misa', 'sync', 'Cập nhật trạng thái hoá đơn', 34),
			array('misa', 'test', 'Kiểm tra kết nối MISA thành công', 0),
			array('zalo_oa', 'sync', 'Gửi tin nhắn chăm sóc qua Zalo OA', 87),
			array('zalo_oa', 'sync', 'Đồng bộ nhãn người theo dõi', 214),
			array('zalo_oa', 'webhook', 'Nhận biểu mẫu từ OA', 26),
			array('zalo_oa', 'token_refresh', 'Gia hạn access token OA', 1),
			array('google_sheet', 'sync', 'Import Lead từ Google Sheet', 63),
			array('google_sheet', 'sync', 'Import Account từ Google Sheet', 41),
			array('google_sheet', 'test', 'Kiểm tra kết nối Google Sheet', 0),
			array('edubit', 'sync', 'Kích hoạt khóa học cho học viên', 38),
			array('edubit', 'sync', 'Đồng bộ tiến độ học tập', 176),
			array('ecommerce', 'sync', 'Kéo đơn hàng từ website', 22),
			array('shopee_express', 'sync', 'Tạo vận đơn giao hàng', 47),
			array('ghtk', 'sync', 'Tra cứu trạng thái vận chuyển', 19),
			array('email_smtp', 'sync', 'Gửi email thông báo', 305),
		);
	}
}
