<?php
/*+***********************************************************************************
 * TDB CRM — dữ liệu mẫu cho bản demo (danh mục sản phẩm/dịch vụ).
 *
 * product_group quyết định bucket trong BC1:
 *   'Khóa học'    → bucket course      (yêu cầu Invoice đã thanh toán)
 *   'Nguyên liệu' → bucket ingredient  (yêu cầu GoodsIssue đã xuất kho)
 *   'Nhượng quyền'→ bucket franchise
 *************************************************************************************/

class DemoCatalog {

	/** Khóa học — item_type='Service', product_group='Khóa học' */
	public static function courses() {
		return array(
			array('KH_DEMO_01', 'Khóa học Quản trị bán hàng F&B - Cơ bản', 'Khóa học', 4900000),
			array('KH_DEMO_02', 'Khóa học Quản trị bán hàng F&B - Nâng cao', 'Khóa học', 7900000),
			array('KH_DEMO_03', 'Khóa học Vận hành kho & chuỗi cửa hàng', 'Khóa học', 5900000),
			array('KH_DEMO_04', 'Khóa học Xây dựng thương hiệu F&B', 'Khóa học', 8900000),
			array('KH_DEMO_05', 'Khóa học Quản trị nhân sự trong nhà hàng', 'Khóa học', 3900000),
			array('KH_DEMO_06', 'Lớp Phụ trách cửa hàng - Chuyên sâu', 'Khóa học', 2990000),
			array('KH_DEMO_07', 'Khóa học Quản trị dữ liệu khách hàng CRM', 'Khóa học', 6900000),
			array('KH_DEMO_08', 'Khóa học Quản trị chuỗi nhượng quyền', 'Khóa học', 11900000),
		);
	}

	/** Nguyên liệu — item_type='Inventory' */
	public static function ingredients() {
		return array(
			array('NL_DEMO_01', 'Cà phê hạt Arabica Đắc Lạt - 1kg', 'Nguyên liệu', 385000),
			array('NL_DEMO_02', 'Sữa tươi UHT - 1L', 'Nguyên liệu', 32000),
			array('NL_DEMO_03', 'Trân châu đen TDB - 1kg', 'Nguyên liệu', 88000),
			array('NL_DEMO_04', 'Syrup caramel - 1L', 'Nguyên liệu', 125000),
			array('NL_DEMO_05', 'Bột trà sữa TDB Premium - 1kg', 'Nguyên liệu', 96000),
			array('NL_DEMO_06', 'Topping dứa xanh - 1kg', 'Nguyên liệu', 74000),
			array('NL_DEMO_07', 'Đá tạm khuê - 5kg', 'Nguyên liệu', 45000),
			array('NL_DEMO_08', 'Cốc giấy 12oz - 500 chiếc', 'Nguyên liệu', 210000),
			array('NL_DEMO_09', 'Ống hút inox - 1.000 chiếc', 'Nguyên liệu', 89000),
			array('NL_DEMO_10', 'Hạt pha mè đenrang xay - 500g', 'Nguyên liệu', 112000),
			array('NL_DEMO_11', 'Kem béo dẫn đầu sữa - 1L', 'Nguyên liệu', 68000),
			array('NL_DEMO_12', 'Thạch rau câu mix - 2kg', 'Nguyên liệu', 58000),
		);
	}

	/** Gói nhượng quyền */
	public static function franchises() {
		return array(
			array('NQ_DEMO_01', 'Gói nhượng quyền cửa hàng TDB - Basic', 'Nhượng quyền', 35000000),
			array('NQ_DEMO_02', 'Gói nhượng quyền cửa hàng TDB - Standard', 'Nhượng quyền', 58000000),
			array('NQ_DEMO_03', 'Gói nhượng quyền TDB - Premium', 'Nhượng quyền', 89000000),
			array('NQ_DEMO_04', 'Gói nhượng quyền khu vực miền Bắc', 'Nhượng quyền', 120000000),
		);
	}
}
