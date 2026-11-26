<?php
/*+***********************************************************************************
 * Chuẩn hoá text tiếng Việt trước khi gửi ra hệ thống ngoài (MISA, Zalo OA, Google
 * Sheet...). Tập trung xử lý đúng những lỗi "font chữ" hay gặp:
 *
 * 1) HTML entity do vtiger sinh ra khi đọc DB (dữ liệu cũ / bản chưa vá lõi):
 *      PearDatabase::fetchByAssoc() / query_result_rowdata() gọi to_html().
 *      Bản cũ dùng htmlentities() → "Hà Nội" thành "H&agrave; Nội", "í" → "&iacute;".
 *      Lõi đã đổi sang htmlspecialchars() (chỉ escape <>&"'); hàm này vẫn decode
 *      entity cũ còn trong DB. Nhiều khi bị encode 2 lần → "&amp;ocirc;".
 * 2) Mojibake (mã hoá kép): "TÃ¢m Bảo" — UTF-8 bị đọc như Windows-1252 rồi
 *      encode lại UTF-8. Chuỗi này vẫn là UTF-8 hợp lệ nên phải nhận diện theo
 *      dấu hiệu, không dựa vào mb_check_encoding.
 * 3) Unicode NFD (dạng tách dấu): "Nguyễn" → "Nguye" + U+0303 + "n".
 *      macOS / iOS / Zalo OA hay nhập theo dạng này.
 * 4) Byte không hợp lệ UTF-8 (làm json_encode() trả về false → mất trọn body).
 *
 * Luôn trả về chuỗi UTF-8 sạch đã chuẩn hoá NFC.
 *************************************************************************************/

class NkApi_TextHelper {

	/**
	 * Chuẩn hoá 1 giá trị bất kỳ thành chuỗi UTF-8 sạch.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public static function sanitize($value) {
		if (is_array($value)) {
			$out = array();
			foreach ($value as $key => $item) {
				$out[$key] = self::sanitize($item);
			}
			return $out;
		}
		if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
			return $value;
		}
		$text = trim((string) $value);
		if ($text === '') {
			return '';
		}
		$text = self::decodeEntities($text);
		$text = self::repairOrphanEntities($text);
		$text = self::decodeEntities($text);
		$text = self::fixMojibake($text);
		$text = self::repairLostVietnamese($text);
		$text = self::normalizeUnicode($text);
		$text = self::stripInvisible($text);
		return trim($text);
	}

	/**
	 * Sửa các từ tiếng Việt bị mất ký tự khi export/import (ký tự thành "?").
	 *
	 * Nguyên nhân: khi export sang charset không hỗ trợ đủ chữ tiếng Việt
	 * (Windows-1252, ISO-8859-1…) thì những ký tự ngoài bảng mã bị thay bằng
	 * "?". Ví dụ "CÔNG NGHỆ" → "CÔNG NGH?", "THIẾT BỊ" → "THI?T B?".
	 *
	 * Không thể khôi phục bằng thuật toán (ký tự đã mất), nên dùng bảng quy tắc
	 * cho các cụm từ tiếng Việt phổ biến trong tên công ty / địa chỉ.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function repairLostVietnamese($text) {
		if (!is_string($text) || $text === '' || strpos($text, '?') === false) {
			return $text;
		}
		static $rules = null;
		if ($rules === null) {
			$rules = array(
				// --- Cụm từ kỹ thuật / pháp lý ---
				'TH??NG M?I' => 'THƯƠNG MẠI',
				'TH??NG' => 'THƯƠNG',
				'S?N XU??T' => 'SẢN XUẤT',
				'S?N XU?T' => 'SẢN XUẤT',
				'XU??T' => 'XUẤT',
				'XU?T' => 'XUẤT',
				'K? THU??T' => 'KỸ THUẬT',
				'K? THU?T' => 'KỸ THUẬT',
				'C??NG NGH??' => 'CÔNG NGHỆ',
				'C?NG NGH?' => 'CÔNG NGHỆ',
				'CÔNG NGH?' => 'CÔNG NGHỆ',
				'C? PH??N' => 'CỔ PHẦN',
				'C? PH?N' => 'CỔ PHẦN',
				'GI??I PHÁP' => 'GIẢI PHÁP',
				'GI?I PHÁP' => 'GIẢI PHÁP',
				'??U T??' => 'ĐẦU TƯ',
				'??U T?' => 'ĐẦU TƯ',
				'?NG D?NG' => 'ỨNG DỤNG',
				'VÀ D?NG' => 'VÀ DỤNG',
				'XÂY D?NG' => 'XÂY DỰNG',
				' D?NG' => ' DỰNG',
				'NGHI??P' => 'NGHIỆP',
				'NGHI?P' => 'NGHIỆP',
				'CH??NG' => 'CHỐNG',
				'CH?NG' => 'CHỐNG',
				'LIÊN K?T' => 'LIÊN KẾT',
				'LIÊN K??T' => 'LIÊN KẾT',
				'TO??N C???U' => 'TOÀN CẦU',
				'TO?N C?U' => 'TOÀN CẦU',
				'??I H???NG' => 'ĐẠI HỒNG',
				'??I H?NG' => 'ĐẠI HỒNG',
				'??I H?NG PHÁT' => 'ĐẠI HỒNG PHÁT',
				'C? KHÍ' => 'CƠ KHÍ',
				'LO?I' => 'LOẠI',
				'MI?N' => 'MIỀN',
				'D?CH V?' => 'DỊCH VỤ',
				'VÀ D?CH V?' => 'VÀ DỊCH VỤ',
				'D? ÁN' => 'DỰ ÁN',
				'D? án' => 'Dự án',
				'C?A' => 'CỦA',
				'C?A PH?P' => 'CỦA PHÁP',
				'PH?P' => 'PHÁP',
				'M?T THÀNH VIÊN' => 'MỘT THÀNH VIÊN',
				'TR??NG ??I H?C' => 'TRƯỜNG ĐẠI HỌC',
				'??I H?C' => 'ĐẠI HỌC',
				'QU?C T?' => 'QUỐC TẾ',
				'QU?C' => 'QUỐC',
				'THI?T B?' => 'THIẾT BỊ',
				'T?P ?OÀN' => 'TẬP ĐOÀN',
				'NHI?T ?I?N' => 'NHIỆT ĐIỆN',
				'C? NHI?T' => 'CƠ NHIỆT',
				'L?NH H?NG' => 'LẠNH HÀNG',
				'CH? T?O MÁY' => 'CHẾ TẠO MÁY',
				'D??C PH?M' => 'DƯỢC PHẨM',
				'D? LI?U' => 'DỮ LIỆU',
				'H?I S?N' => 'HÀI SẢN',
				'THÔNG SÁNG T?O' => 'THÔNG SÁNG TẠO',
				'THU?N PHONG' => 'THUẬN PHONG',
				'T? ??NG HÓA' => 'TỰ ĐỘNG HÓA',
				'VÀ V?T LÍ TR? LI?U' => 'VÀ VẬT LÍ TRỊ LIỆU',
				'RƯỢU NAM B?' => 'RƯỢU NAM BỘ',

				// --- Tên riêng / chức danh ---
				'S? LOBI' => 'SÀ LOBI',
				'MR. QU?' => 'MR. QUÍ',
				'TOÀN C?U' => 'TOÀN CẦU',
				'T?NG QUỐC B?O' => 'TĂNG QUỐC BẢO',
				'A Tuy?n' => 'A Tuyến',
				'Th?y Tu?n' => 'Thầy Tuấn',
				'A ??c' => 'A Đức',
				'LÊ TH? CHINH' => 'LÊ THỊ CHINH',
				'NGUY?N V?N V??NG' => 'NGUYỄN VĂN VƯƠNG',
				'TR?N LÂM' => 'TRẦN LÂM',
				'LÊ TU?N DỰNG' => 'LÊ TUẤN DỰNG',
				'??NG TH? QUÍNH' => 'ĐẶNG THỊ QUÍNH',
				'PH??NG' => 'PHƯƠNG',
				'Mr. Vi?t' => 'Mr. Việt',
				'Mr Vi?t' => 'Mr Việt',
				'Mr. H?i S?n' => 'Mr. Hải Sơn',
				'Mr. H?i' => 'Mr. Hải',
				'Mr. Thu?n' => 'Mr. Thuận',
				'Mr. D?ng' => 'Mr. Đăng',
				'Mr Anh Tu?n' => 'Mr Anh Tuấn',
				'Mr. Th?ng' => 'Mr. Thắng',
				'Mr Thi?n' => 'Mr Thiện',
				'Mr. Tu?n' => 'Mr. Tuấn',
				'David Tr?n (Mr)' => 'David Trần (Mr)',

				// --- Địa chỉ ---
				'Vi??t Nam' => 'Việt Nam',
				'Vi?t Nam' => 'Việt Nam',
				'Ph??ng ??c Nhu?n' => 'Phường Đốc Nhuận',
				'Phan ??ng L?u' => 'Phan Đăng Lưu',
				'??ng L?u' => 'Đăng Lưu',
				'Ph??ng' => 'Phường',
				'??c Nhu?n' => 'Đốc Nhuận',
				'Thành ph? H? Chí Minh' => 'Thành phố Hồ Chí Minh',
				'Th??nh ph?' => 'Thành phố',
				'Thành ph?' => 'Thành phố',
				'H? Chí Minh' => 'Hồ Chí Minh',
				'H? Chí' => 'Hồ Chí',
				'??i?n Bi?n' => 'Điện Biên',
				'??i?n' => 'Điện',
				'???ng s?' => 'Đường số',
				'???ng' => 'Đường',
				'H?? N?I' => 'HÀ NỘI',
				'H? N?I' => 'HÀ NỘI',
				'HÀ N?I' => 'HÀ NỘI',
				'R??U' => 'RƯỢU',
				'VI?N' => 'VIỆN',
				'VI?T NAM' => 'VIỆT NAM',
				'V? TR?' => 'VŨ TRỤ',
				'?p Trung' => 'Ấp Trung',
				'Bà ?i?m' => 'Bà Điểm',
				'B?? ?i?m' => 'Bà Điểm',

				// --- Địa chỉ (phổ biến ở TP.HCM / Hà Nội) ---
				'Hà N?i' => 'Hà Nội',
				'?à N?ng' => 'Đà Nẵng',
				'C?n Th?' => 'Cần Thơ',
				'T?nh' => 'Tỉnh',
				'Nguy?n' => 'Nguyễn',
				'Ph? Xuân Qu?nh' => 'Phố Xuân Quỳnh',
				'S? ' => 'Số ',
				's? ' => 'số ',
				'?T 743' => 'ĐT 743',
				'L?u ' => 'Lầu ',
				'?p ' => 'Ấp ',
				'?? Xuân H?p' => 'Ấp Xuân Hiệp',
				'T?ng ' => 'Tầng ',
				'Khu ph? ' => 'Khu phố ',
				'Khu Ph? ' => 'Khu Phố ',
				'Khu dân c?' => 'Khu dân cư',
				'ngh? cao' => 'nghệ cao',
				'Th? ??c' => 'Thủ Đức',
				'Th?nh M? Tây' => 'Thạnh Mỹ Tây',
				'Long Tr??ng' => 'Long Trường',
				'B?n Thành' => 'Bến Thành',
				'??ng ?a' => 'Đống Đa',
				'Th?t N?t' => 'Thốt Nốt',
				'Bình Tr?ng' => 'Bình Trưng',
				'Bình H?ng Hòa' => 'Bình Hưng Hòa',
				'An Phú ?ông' => 'An Phú Đông',
				'Phú Th?' => 'Phú Thọ',
				'Bình Th?i' => 'Bình Thới',
				'Ph?m Ng? Lão' => 'Phạm Ngọc Lão',
				'Ph?m Huy Thông' => 'Phạm Huy Thông',
				'Hu?nh' => 'Huỳnh',
				'Gia ??nh' => 'Gia Định',
				'C?u Ông Lãnh' => 'Cầu Ông Lãnh',
				'?i?n Biên Ph?' => 'Điện Biên Phủ',
				'V??n Lài' => 'Vườn Lài',
				'Gi?ng Võ' => 'Giảng Võ',
				'Gi?ng V?' => 'Giảng Võ',
				'ph?n m?m' => 'phần mềm',
				'Trung M? Tây' => 'Trung Mỹ Tây',
				'Tân M?' => 'Tân Mỹ',
				'Tân ??nh' => 'Tân Định',
				'Nguy?n ?ình Chi?u' => 'Nguyễn Đình Chiểu',
				'Nguy?n C? Th?ch' => 'Nguyễn Cư Thạch',
				'T? Liêm' => 'Từ Liêm',
				'Nguy?n H?u Th?' => 'Nguyễn Hữu Thọ',
				'??nh Công' => 'Định Công',
				'Hòa L?c' => 'Hòa Lạc',
				'Nguy?n V?n Linh' => 'Nguyễn Văn Linh',
				'Phúc L?i' => 'Phúc Lợi',
				'Ph??c Long' => 'Phước Long',
				'Qu?c L?' => 'Quốc Lộ',
				'Qu?c l? ' => 'Quốc lộ ',
				'Tr?n H?ng ??o' => 'Trần Hưng Đạo',
				'Nguy?n L??ng B?ng' => 'Nguyễn Lương Bằng',
				'Nam K? Kh?i Ngh?a' => 'Nam Kỳ Khởi Nghĩa',
				'Xã Bà ?i?m' => 'Xã Bà Điểm',
				'Ph?m Ng?' => 'Phạm Ngọc',
				'?i?n Biên' => 'Điện Biên',
				'Khu v?n phòng' => 'Khu văn phòng',
				'Khu V?n Phòng' => 'Khu Văn Phòng',
				'v?n phòng' => 'văn phòng',
				'N?i dài' => 'Nội dài',
				'??c Chính' => 'Đức Chính',
				'Bình ??c' => 'Bình Đức',
				'Phú ??nh' => 'Phú Định',
				'Duyên H?i' => 'Duyên Hải',
				'V?nh Long' => 'Vĩnh Long',
				'T? 10' => 'Tổ 10',
				'S?n Th?y' => 'Sơn Thủy',
				'Ng? H?nh S?n' => 'Ngũ Hành Sơn',
				'Tr?n ?ình Xu' => 'Trần Đình Xu',
				'Ô Ch? D?a' => 'Ô Chợ Dưa',
				'Ng?c Khánh Plaza' => 'Ngọc Khánh Plaza',
				'Ng?c Khánh' => 'Ngọc Khánh',
				't?ng 22' => 'tầng 22',
				'T?NG 22' => 'TẦNG 22',
				'Ng? Hành S?n' => 'Ngũ Hành Sơn',
				'Ng? Hành' => 'Ngũ Hành',
				'NGÔ V?N S?' => 'NGÔ VĂN Sỹ',
				'VI?N HÀNG' => 'VIỆN HÀNG',
				'DUYÊN H?I' => 'DUYÊN HẢI',
				'H?NG NH?T' => 'HÀNG NHẬT',
				'H?I S?N' => 'HẢI SẢN',
				'TI?N PHÁT' => 'TIẾN PHÁT',
				'HÀNG NH?T' => 'HÀNG NHẬT',
				'NAM B?' => 'NAM BỘ',
				'TI?N TU?N' => 'TIẾN TUẤN',
				'TP H? Chí Minh' => 'TP Hồ Chí Minh',
				'TP H? Chí' => 'TP Hồ Chí',
				'1/4? Ấp' => '1/4B Ấp',
				'Phường Ng? H' => 'Phường Ngũ Hành Sơn',
				'Ng? Hành Sơn' => 'Ngũ Hành Sơn',
			);
			// Quy tắc dài phải được thử trước (vd "C?NG NGH?" trước "C?NG").
			uksort($rules, function ($a, $b) {
				return strlen($b) - strlen($a);
			});
		}
		// Chạy 2 vòng: quy tắc dài có thể tạo ra chuỗi mà quy tắc ngắn hơn
		// vừa được bỏ qua (vd "L?NH H?NG" → "LẠNH HÀNG" rồi "HÀNG NH?T").
		for ($pass = 0; $pass < 2; $pass++) {
			$changed = false;
			foreach ($rules as $broken => $fixed) {
				if (strpos($text, $broken) !== false) {
					$text = str_replace($broken, $fixed, $text);
					$changed = true;
				}
			}
			if (!$changed) {
				break;
			}
		}
		return $text;
	}

	/**
	 * Kiểm tra chuỗi còn dấu hiệu "lỗi font" sau khi sanitize hay không.
	 *
	 * Dùng để ghi log cảnh báo khi gửi MISA, giúp kế toán biết chính xác field
	 * nào còn vướng lỗi encoding thay vì phải đoán.
	 *
	 * @param string $text
	 * @return array danh sách lỗi tìm được (rỗng = sạch)
	 */
	public static function detectIssues($text) {
		$text = (string) $text;
		$issues = array();
		if ($text === '') {
			return $issues;
		}
		// 1) Entity còn sót: "&agrave;" hoặc entity mồ côi "grave;".
		if (preg_match('/&[a-zA-Z]{2,10};/', $text)) {
			$issues[] = 'entity_con_nguyen';
		}
		if (preg_match('/[a-zA-Z]{4,10};/', $text) && !preg_match('/^[\x20-\x7E]*$/', $text)) {
			$issues[] = 'entity_mat_dau_am';
		}
		// 2) Mojibake: 2 ký tự Latin-1 đứng liền nhau (vd "Ã¡", "á»").
		$chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
		if (is_array($chars)) {
			$run = 0;
			$maxRun = 0;
			foreach ($chars as $ch) {
				$cp = mb_ord($ch, 'UTF-8');
				if ($cp >= 0x80 && $cp <= 0xFF) {
					$run++;
					if ($run > $maxRun) {
						$maxRun = $run;
					}
				} else {
					$run = 0;
				}
			}
			if ($maxRun >= 2) {
				$issues[] = 'mojibake';
			}
		}
		// 3) Byte không hợp lệ UTF-8.
		if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
			$issues[] = 'byte_khong_hop_le';
		}
		// 4) Dấu "?" thay ký tự (dữ liệu đã mất vĩnh viễn khi bị encode sai).
		if (strpos($text, '?') !== false && preg_match('/[\xC2-\xFF]/', $text)) {
			$issues[] = 'ky_tu_bi_thay_bang_dau_hoi';
		}
		return $issues;
	}

	/**
	 * Giải mã HTML entity nhiều vòng (vtiger có thể encode 2 lần).
	 *
	 * @param string $text
	 * @return string
	 */
	public static function decodeEntities($text) {
		$text = (string) $text;
		if (strpos($text, '&') === false) {
			return $text;
		}
		if (function_exists('decode_html')) {
			$decoded = decode_html($text);
			if (is_string($decoded) && $decoded !== '') {
				$text = $decoded;
			}
		}
		$flags = ENT_QUOTES;
		if (defined('ENT_HTML5')) {
			$flags |= ENT_HTML5;
		}
		for ($i = 0; $i < 5; $i++) {
			$prev = $text;
			$decoded = html_entity_decode($text, $flags, 'UTF-8');
			if (!is_string($decoded) || $decoded === $prev) {
				break;
			}
			$text = $decoded;
			if (strpos($text, '&') === false) {
				break;
			}
		}
		return $text;
	}

	/**
	 * Chữa lành entity HTML BỊ CẮT/MẤT dấu "&" (hoặc bị cắt tiền tố).
	 *
	 * Dạng hỏng quan sát được trên MISA (từ dữ liệu thật):
	 *   "Ho&agrave;ng Gia Nghi"  →  "Hoàgrave;ng Gia Nghi"
	 *   "Xu&acirc;n Hiệp"        →  "Xuâc;n Hiệp"
	 *   "Xu&acirc;n Lộc"        →  "Xuâc;irc;n Lộc"
	 *   "Ho&agrave;ng Gia Nghi" →  "Hoagrave;ng Gia Nghi"
	 *
	 * Cơ chế: entity bị mất một phần tên ("&agrave;" → "àgrave;"), hoặc mất
	 * luôn dấu "&" ("&agrave;" → "agrave;"). html_entity_decode() không giải
	 * được vì không còn dấu "&".
	 *
	 * Cách chữa:
	 *   - Dò mọi đoạn "chữ + ;" (vd "grave;", "c;irc;").
	 *   - Bỏ dấu ";" trong đoạn để lấy phần chữ: "grave", "circ".
	 *   - Nếu phần chữ TRÙNG tên entity → thay cả đoạn bằng ký tự giải mã
	 *     (vd "agrave;" → "à").
	 *   - Nếu phần chữ là HẬU TỐ của một entity có dấu (vd "grave" ⊂ "agrave")
	 *     và ký tự đứng trước đoạn ĐÚNG BẰNG ký tự entity đó giải ra
	 *     (vd prev "à" == decode("agrave")) → xoá hẳn đoạn đó.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function repairOrphanEntities($text) {
		$text = (string) $text;
		if ($text === '' || strpos($text, ';') === false) {
			return $text;
		}
		// Chỉ xử lý khi có mẫu "chữ + ;" — không đụng chuỗi không có entity.
		if (!preg_match('/[a-zA-Z]{1,12};/', $text)) {
			return $text;
		}
		$entities = self::accentEntities();
		if (!$entities) {
			return $text;
		}
		$out = $text;
		// Duyệt từ CUỐI về đầu để offset của các đoạn phía trước không bị đổi.
		if (!preg_match_all('/[a-zA-Z;]+;/', $out, $matches, PREG_OFFSET_CAPTURE)) {
			return $text;
		}
		$total = count($matches[0]);
		for ($i = $total - 1; $i >= 0; $i--) {
			$frag = $matches[0][$i][0];
			$pos = $matches[0][$i][1];
			$letters = str_replace(';', '', $frag);
			if ($letters === '') {
				continue;
			}
			$lower = strtolower($letters);
			// Ký tự đứng ngay trước đoạn.
			$before = substr($out, 0, $pos);
			$prev = ($before === '') ? '' : mb_substr($before, -1, 1, 'UTF-8');
			// 1) Đoạn là TÊN ĐẦY ĐỦ của entity → thay bằng ký tự giải mã.
			if (isset($entities[$lower])) {
				$out = substr($out, 0, $pos) . $entities[$lower] . substr($out, $pos + strlen($frag));
				continue;
			}
			// 2) Đoạn là HẬU TỐ của entity, ký tự trước khớp ký tự giải mã → xoá.
			foreach ($entities as $name => $char) {
				if ($name === $lower) {
					continue;
				}
				if (substr($name, -strlen($lower)) !== $lower) {
					continue;
				}
				if ($char !== $prev) {
					continue;
				}
				$out = substr($out, 0, $pos) . substr($out, $pos + strlen($frag));
				break;
			}
		}
		if ($out === $text) {
			return $text;
		}
		if (function_exists('mb_check_encoding') && !mb_check_encoding($out, 'UTF-8')) {
			return $text;
		}
		return $out;
	}

	/**
	 * Bảng entity HTML có dấu: tên entity → ký tự sau khi giải mã.
	 *
	 * @return array
	 */
	protected static function accentEntities() {
		static $map = null;
		if ($map !== null) {
			return $map;
		}
		$map = array();
		$pairs = array(
			'agrave' => 'à', 'aacute' => 'á', 'acirc' => 'â', 'atilde' => 'ã', 'auml' => 'ä', 'aring' => 'å',
			'ccedil' => 'ç', 'egrave' => 'è', 'eacute' => 'é', 'ecirc' => 'ê', 'euml' => 'ë',
			'igrave' => 'ì', 'iacute' => 'í', 'icirc' => 'î', 'iuml' => 'ï',
			'ograve' => 'ò', 'oacute' => 'ó', 'ocirc' => 'ô', 'otilde' => 'õ', 'ouml' => 'ö', 'oslash' => 'ø',
			'ugrave' => 'ù', 'uacute' => 'ú', 'ucirc' => 'û', 'uuml' => 'ü',
			'yacute' => 'ý', 'yuml' => 'ÿ',
		);
		foreach ($pairs as $name => $char) {
			$map[$name] = $char;
			$map[ucfirst($name)] = self::upperAccent($char);
		}
		return $map;
	}

	/**
	 * Viết hoa ký tự tiếng Việt (dùng mb_strtoupper để giữ đúng dấu).
	 *
	 * @param string $char
	 * @return string
	 */
	protected static function upperAccent($char) {
		if (function_exists('mb_strtoupper')) {
			return mb_strtoupper($char, 'UTF-8');
		}
		return $char;
	}
	/**
	 * Sửa chuỗi bị mã hoá kép (mojibake) hoặc byte không hợp lệ UTF-8.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function fixMojibake($text) {
		$text = (string) $text;
		if ($text === '') {
			return '';
		}

		// 1) Byte không hợp lệ UTF-8 → chuyển từ charset Latin về UTF-8.
		//    LƯU Ý: không được truyền danh sách charset không tồn tại (vd "WINDOWS-1258")
		//    vì PHP 8 ném ValueError → fatal, làm sập cả luồng gửi MISA.
		if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
			if (function_exists('mb_convert_encoding')) {
				foreach (self::latinCharsets() as $from) {
					$converted = null;
					try {
						$converted = @mb_convert_encoding($text, 'UTF-8', $from);
					} catch (Throwable $e) {
						$converted = null;
					}
					if (is_string($converted) && $converted !== '') {
						$text = $converted;
						break;
					}
				}
			}
		}

		// 2) UTF-8 hợp lệ nhưng bị mã hoá kép: "TÃ¢m Bảo" → "Tâm Bảo".
		//    Đảo ngược bằng cách đưa về charset Latin (giữ nguyên byte) rồi đọc lại.
		//    Chỉ chấp nhận nếu bản sau rõ ràng "tiếng Việt hơn" bản trước.
		$guard = 0;
		while ($guard < 3) {
			$guard++;
			$fixed = self::tryUndouble($text);
			if ($fixed === null) {
				break;
			}
			$text = $fixed;
		}

		// 2b) Mojibake HỖN HỢP: một phần hỏng, một phần sạch (ví dụ "TÃ¢m Bảo").
		//     Chuỗi kiểu này không thể đảo ngược cả chuỗi → phải sửa TỪNG ĐOẠN.
		$text = self::fixMixedMojibake($text);

		// 3) Loại bỏ byte rác còn sót.
		if (function_exists('iconv')) {
			$clean = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
			if (is_string($clean) && $clean !== '' && $clean === $text) {
				// Giữ nguyên nếu iconv không làm hỏng thêm.
			} elseif (is_string($clean) && $clean !== '') {
				$text = $clean;
			}
		}
		return $text;
	}

	/**
	 * Danh sách charset Latin mà chắc chắn tồn tại trong PHP.
	 * Bỏ "WINDOWS-1258": PHP 8 ném ValueError khi truyền charset không có.
	 *
	 * @return array
	 */
	protected static function latinCharsets() {
		return array('ISO-8859-1', 'Windows-1252', 'ISO-8859-15');
	}

	/**
	 * Thử đảo ngược mã hoá kép một lần (áp dụng cho CẢ chuỗi).
	 *
	 * Cơ chế: chuỗi mojibake = "ký tự cp1252/latin1" được lưu lại dạng UTF-8.
	 * Đảo ngược = chuyển chuỗi UTF-8 về charset Latin: mỗi ký tự Unicode
	 * (vd "Ã" + "¢") trở lại thành đúng 2 byte gốc (C3 A2) → đọc lại là "â".
	 *
	 * Chỉ chấp nhận khi:
	 *   - không có ký tự thay thế '?' (nghĩa là mọi ký tự đều mã được)
	 *   - kết quả là UTF-8 hợp lệ
	 *   - chất lượng tiếng Việt tốt hơn bản gốc
	 *
	 * @param string $text
	 * @return string|null
	 */
	protected static function tryUndouble($text) {
		if (!is_string($text) || $text === '' || !function_exists('mb_convert_encoding')) {
			return null;
		}
		foreach (self::latinCharsets() as $charset) {
			$raw = self::decodeDoubleEncoded($text, $charset);
			if ($raw === null || $raw === $text) {
				continue;
			}
			if (self::quality($raw) > self::quality($text)) {
				return $raw;
			}
		}
		return null;
	}

	/**
	 * Giải mã mojibake: chuỗi UTF-8 → charset Latin (bytes gốc).
	 *
	 * Byte trả về chính là UTF-8 gốc, nên chỉ cần kiểm tra hợp lệ.
	 *
	 * @param string $text
	 * @param string $charset
	 * @return string|null null nếu không giải mã được
	 */
	protected static function decodeDoubleEncoded($text, $charset) {
		try {
			$raw = @mb_convert_encoding($text, $charset, 'UTF-8');
		} catch (Throwable $e) {
			return null;
		}
		if (!is_string($raw) || $raw === '' || $raw === $text) {
			return null;
		}
		// Có '?' nghĩa là có ký tự không mã được trong charset → mất dữ liệu, bỏ.
		if (strpos($raw, '?') !== false) {
			return null;
		}
		if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8')) {
			return null;
		}
		return $raw;
	}

	/**
	 * Sửa mojibake HỖN HỢP: chuỗi vừa có đoạn hỏng vừa có đoạn sạch.
	 *
	 * Ví dụ: "TÃ¢m Bảo" — "TÃ¢m" bị mã hoá kép, " Bảo" vẫn sạch. Không thể đảo
	 * ngược cả chuỗi (sẽ mất ký tự 3 byte của "ả"), nên phải đi từng ký tự:
	 *
	 *   1) Duyệt chuỗi theo ký tự Unicode.
	 *   2) Ký tự nằm trong 0x80-0xFF là ứng viên "byte gốc" của mojibake →
	 *      gom vào bộ đệm (chạy liền nhau).
	 *   3) Khi gặp ký tự khác hoặc hết chuỗi → thử giải mã cả bộ đệm thành
	 *      UTF-8. Nếu hợp lệ thì dùng, nếu không thì giữ nguyên bộ đệm.
	 *
	 * @param string $text
	 * @return string
	 */
	protected static function fixMixedMojibake($text) {
		$text = (string) $text;
		if ($text === '' || !function_exists('mb_convert_encoding')) {
			return $text;
		}
		// Không có ký tự Latin-1 nào → không thể là mojibake, giữ nguyên.
		if (!preg_match('/[\xC2-\xDF][\x80-\xBF]/', $text)) {
			return $text;
		}
		$chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
		if (!is_array($chars)) {
			return $text;
		}
		$out = '';
		$buffer = '';
		foreach ($chars as $ch) {
			$cp = self::codepoint($ch);
			if ($cp !== null && $cp >= 0x80 && $cp <= 0xFF) {
				$buffer .= $ch;
				continue;
			}
			$out .= self::flushMojibakeBuffer($buffer);
			$buffer = '';
			$out .= $ch;
		}
		$out .= self::flushMojibakeBuffer($buffer);
		return $out;
	}

	/**
	 * Giải mã bộ đệm ký tự Latin-1 tích luỹ, trả về chuỗi đã sửa (hoặc nguyên bộ đệm).
	 *
	 * @param string $buffer
	 * @return string
	 */
	protected static function flushMojibakeBuffer($buffer) {
		if ($buffer === '') {
			return '';
		}
		foreach (self::latinCharsets() as $charset) {
			$decoded = self::decodeDoubleEncoded($buffer, $charset);
			if ($decoded !== null) {
				return $decoded;
			}
		}
		return $buffer;
	}

	/**
	 * Mã điểm Unicode của 1 ký tự.
	 *
	 * @param string $char
	 * @return int|null
	 */
	protected static function codepoint($char) {
		if (function_exists('mb_ord')) {
			$cp = @mb_ord($char, 'UTF-8');
			if (is_int($cp)) {
				return $cp;
			}
		}
		$bytes = @unpack('N', @mb_convert_encoding($char, 'UCS-4BE', 'UTF-8'));
		if (is_array($bytes) && isset($bytes[1])) {
			return (int) $bytes[1];
		}
		return null;
	}

	/**
	 * Điểm "chất lượng" của chuỗi: nhiều chữ tiếng Việt hợp lệ + ít dấu hiệu
	 * mojibake = tốt. Dùng để quyết định có nên đảo ngược mã hoá hay không.
	 *
	 * @param string $text
	 * @return int
	 */
	protected static function quality($text) {
		$text = (string) $text;
		$score = 0;
		// Chữ tiếng Việt hợp lệ 2 byte: à-ÿ (c3a0-c3bf), Ă-đ (c4xx-c6xx).
		$valid = preg_match_all('/[\xC3][\xA0-\xBF]|[\xC4-\xC6][\x80-\xBF]/', $text);
		$score += $valid ? $valid : 0;
		// Chữ tiếng Việt 3 byte: ệ ộ ị ầ ằ ẵ ữ ự …
		$valid3 = preg_match_all('/\xE1[\x80-\xBF][\x80-\xBF]/', $text);
		$score += $valid3 ? $valid3 : 0;
		// Dấu hiệu mojibake: "Ã¢" / "Ã¡" / "Ã¨" (c383/c382 + c2xx).
		$bad = preg_match_all('/[\xC3][\x82-\xBF]\xC2[\x80-\xBF]/', $text);
		$score -= ($bad ? $bad : 0) * 3;
		return (int) $score;
	}

	/**
	 * Chuẩn hoá Unicode về NFC (dạng dấu gộp) — MISA hiển thị đúng.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function normalizeUnicode($text) {
		$text = (string) $text;
		if ($text === '') {
			return '';
		}
		if (class_exists('Normalizer') && method_exists('Normalizer', 'normalize')) {
			$normalized = @Normalizer::normalize($text, Normalizer::FORM_C);
			if (is_string($normalized) && $normalized !== '') {
				return $normalized;
			}
		}
		return $text;
	}

	/**
	 * Bỏ ký tự điều khiển / zero-width mà MISA hay render thành ô vuông.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function stripInvisible($text) {
		$text = (string) $text;
		if ($text === '') {
			return '';
		}
		$clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
		if (!is_string($clean)) {
			$clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
		}
		if (!is_string($clean)) {
			return $text;
		}
		$clean = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $clean);
		return is_string($clean) ? $clean : $text;
	}
}
