<?php
/*+***********************************************************************************
 * TDB CRM — dữ liệu mẫu cho bản demo (tên người / công ty giả lập).
 * Tất cả đều là dữ liệu NGẪU NHIÊN, không trùng khách hàng thật.
 *************************************************************************************/

class DemoPeople {

	public static function firstNames() {
		return array('Minh Anh','Thu Hà','Quốc Bảo','Ngọc Lan','Hữu Phong','Khánh Vy','Trí Dũng','Bảo Châu','Gia Huy','Mỹ Duyên','Tuấn Kiệt','Thùy Dung','Đức Thắng','Phương Linh','Đăng Khoa','Hải Yến','Việt Hoàng','Thanh Thảo','Hoàng Nam','Quỳnh Nga','Long Việt','Diệu Linh','Tấn Phát','Kim Ngân','Anh Tuấn','Hồng Nhung','Quốc Bình','Ngọc Ánh','Trung Hiếu','Mỹ Duyên');
	}

	public static function lastNames() {
		return array('Nguyễn','Trần','Lê','Phạm','Hoàng','Huỳnh','Phan','Vũ','Võ','Đặng','Bùi','Đỗ','Hồ','Ngô','Dương','Lý');
	}

	public static function companyPrefix() {
		return array('Công ty TNHH','Công ty CP','Doanh nghiệp','Chuỗi cà phê','Nhà hàng','Quán ăn','Cửa hàng','Công ty TNHH MTV','Xí nghiệp','Hợp tác xôn');
	}

	public static function companyName() {
		return array('Phương Minh','Hải Đăng','Thiên Phú','An Khang','Đại Dương','Hoàng Gia','Tân Tiến','Bình Minh','Phúc Hưng','Kim Long','Ngọc Bích','Trường Sơn','Vạn Xuân','Song Ngư','Hồng Phát','Tân Phát','Mậu Lân','Ánh Dương','Thành Đạt','Quốc Việt','Thiên Long','Mỹ Thanh','Thanh Bình','Hải Đăng Vina');
	}

	public static function companySuffix() {
		return array('Trading','Foods','F&B','Beverage','Hospitality','Group','Retail','Services','Investment','Supply Chain');
	}

	public static function cities() {
		return array('Hồ Chí Minh','Hà Nội','Đà Nẵng','Hải Phòng','Cần Thơ','Biên Hòa','Nha Trang','Huế','Vũng Tàu','Bình Dương','Đồng Nai','Quảng Ninh');
	}

	public static function streets() {
		return array('Nguyễn Huệ','Lê Lợi','Trần Hưng Đạo','Hai Bà Trưng','Nguyễn Văn Linh','Phan Văn Trị','Cách Mạng Tháng 8','Điện Biên Phủ','Võ Văn Tần','Lê Duẩn','Hoàng Văn Thụ','Nguyễn Thị Minh Khai');
	}

	public static function jobTitles() {
		return array('Chủ cửa hàng','Giám đốc điều hành','Quản lý nhà hàng','Trưởng ca','Nhân viên pha chế','Chuyên viên kinh doanh','Quản lý kho','Kế toán trưởng','Trưởng phòng kinh doanh','Nhân viên bán hàng');
	}

	public static function industries() {
		return array('Nhà hàng','Café & Trà','Chuỗi F&B','Thực phẩm & Đồ uống','Bán lẻ','Khách sạn - Du lịch','Sản xuất thực phẩm','Dịch vụ ăn uống');
	}

	public static function leadSources() {
		return array('Web','Facebook','Zalo','Google Ads','Giới thiệu','Sự kiện','TikTok','Đối tác');
	}

	public static function provinces() {
		return array('Hồ Chí Minh','Hà Nội','Đà Nẵng','Bình Dương','Đồng Nai','Hải Phòng','Cần Thơ','Nha Trang');
	}
}
