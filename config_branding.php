<?php
/*+***********************************************************************************
 * TDB CRM — cấu hình thương hiệu (BRANDING).
 *
 * Đây là nguồn sự thật duy nhất cho tên thương hiệu, màu sắc, logo, thông tin
 * liên hệ và các feature-flag hiển thị theo domain.
 *
 *  - Dùng trong PHP:      require_once 'config_branding.php'; $GLOBALS['TD_BRAND'] ...
 *  - Dùng trong Smarty:   {$MK_BRAND_NAME} | {$MK_BRAND_TAGLINE} | {$MK_BRAND_LOGO}
 *  - Dùng trong CLI:      Mk_Branding::name(), Mk_Branding::logo(), ...
 *
 * Bản marketing/demo của TDB Solution — không chứa dữ liệu khách hàng thật.
 *************************************************************************************/

/*+***********************************************************************************
 * TDB SOLUTION — thương hiệu chính
 *************************************************************************************/
$GLOBALS['TD_BRAND'] = array(
	// --- Danh tính ---
	'name'          => 'TDB',
	'full_name'     => 'TDB Solution',
	'legal_name'    => 'CÔNG TY TNHH TDB SOLUTION',
	'tagline'       => 'Giải pháp quản trị bán hàng & vận hành khách hàng',
	'short_tagline' => 'Tối ưu hóa quy trình kinh doanh với hệ thống CRM được thiết kế riêng cho sự tăng trưởng của thương hiệu.',
	'product_name'  => 'TDB CRM',
	'crm_label'     => 'TDB CRM',

	// --- Logo (đường dẫn tương đối từ thư mục gốc) ---
	'logo'            => 'layouts/v7/resources/Images/tdb-logo.png',
	'logo_skins'      => 'layouts/v7/skins/images/tdb-logo.png',
	'logo_excel'      => 'layouts/v7/modules/Quotes/resources/images/tdb-excel-logo.png',
	'logo_print'      => 'layouts/v7/modules/Warehouse/resources/images/tdb-print-logo.png',
	'logo_login'      => 'layouts/v7/resources/Images/tdb-login-logo.png',
	'logo_login_left' => 'layouts/v7/resources/Images/tdb-login-left.png',

	// --- Màu thương hiệu (đồng bộ với tdb-brand.css) ---
	'colors' => array(
		'primary'   => '#0F62FE',
		'primary_d' => '#0B3FB0',
		'primary_l' => '#4C8DFF',
		'pale'      => '#EEF4FF',
		'deep'      => '#071A3D',
		'accent'    => '#00C2A8',
	),

	// --- Liên hệ ---
	'site_url'    => 'https://crm.tdbsolution.com',
	'docs_url'    => 'https://crm.tdbsolution.com',
	'support_email' => 'support@tdbsolution.com',
	'helpdesk_name' => 'TDB Solution Support',
	'phone'       => '1900 2026',
	'address'     => 'TP. Hồ Chí Minh, Việt Nam',
	'company_code_prefix' => 'TDB',

	// --- Domain dùng cho kiểm tra nội bộ ---
	'domains' => array(
		'crm.tdbsolution.com',
		'tdbsolution.com',
		'localhost',
	),
);

/*+***********************************************************************************
 * FEATURE FLAG theo domain — thay cho các điều kiện hardcode theo tên client cũ.
 *   'hide_apps' => danh sách app bị ẩn trong sidebar (Marketing / Tools).
 *************************************************************************************/
$GLOBALS['TD_BRAND_FEATURES'] = array(
	'hide_apps'      => array(),
	'hide_settings'  => array(),
	'show_demo_badge'=> true,
	'demo_mode'      => true,
);
