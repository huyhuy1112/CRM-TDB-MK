<?php
/*+***********************************************************************************
 * TDB CRM — cấu hình tính năng (FEATURE FLAGS) cho bản marketing / demo.
 *
 * Đặt 'demo_mode' = false và 'mock_integrations' = false khi triển khai thật
 * cho khách hàng — lúc đó CRM gọi API thật (MISA / Zalo OA / Google Sheet / Edubit).
 *************************************************************************************/

$GLOBALS['TD_FEATURES'] = array(
	// --- Bản demo/marketing ---
	'demo_mode'          => true,

	// --- Tích hợp bên ngoài ---
	// true  → adapter trả dữ liệu giả lập, KHÔNG gọi mạng (dùng để quay màn hình).
	// false → adapter gọi API thật.
	'mock_integrations'  => true,

	// Cho phép hiển thị nút "Kết nối OAuth" (Zalo OA) trong bản demo.
	'allow_real_oauth'   => false,

	// --- Module ---
	'hide_apps'          => array(),

	// --- Dữ liệu ---
	'seed_demo_data'     => true,
);
