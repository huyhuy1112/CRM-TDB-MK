<?php
/*+***********************************************************************************
 * Danh mục MISA (đối tượng / vật tư / đơn vị tính / kho / chi nhánh) kèm GUID thật.
 *
 * Vì sao cần: MISA không chấp nhận GUID do CRM tự bịa. Nếu gửi account_object_id
 * không tồn tại trong danh mục AMIS, MISA thử tự tạo mới khách hàng theo mã → nếu mã
 * đã tồn tại (do lần push trước hoặc do kế toán tự tạo) thì MISA trả:
 *   "Tự động thêm mới danh mục Khách hàng ... không thành công: Mã danh mục đã tồn tại
 *    trên AMIS Kế toán" và "Đối tượng không tồn tại trong danh mục".
 *
 * => Trước khi dựng voucher, phải tra danh mục thật (get_dictionary) để lấy GUID
 *    chính thức và dùng luôn Tên / Mã số thuế / Địa chỉ của MISA (khớp bộ 3).
 *
 * Bảng cache: mk_misa_catalog (mã → GUID + thông tin) và mk_misa_catalog_sync (mốc sync).
 *************************************************************************************/

class Invoice_MisaCatalog {

	const TYPE_OBJECT = 'object';
	const TYPE_ITEM = 'item';
	const TYPE_UNIT = 'unit';
	const TYPE_STOCK = 'stock';
	const TYPE_BRANCH = 'branch';

	/** data_type theo EnumOpenGetDictionaryType (ACT Open API). */
	const DATA_TYPES = array(
		self::TYPE_OBJECT => 1,
		self::TYPE_ITEM => 2,
		self::TYPE_STOCK => 3,
		self::TYPE_UNIT => 4,
		self::TYPE_BRANCH => 6,
	);

	const PAGE_SIZE = 100;
	const MAX_PAGES = 60;
	/** Đồng bộ lại toàn bộ sau 12 giờ. */
	const RESYNC_AFTER = 43200;
	/** Cache rỗng: thử tải lại sau 5 phút (tránh gọi MISA liên tục). */
	const EMPTY_RESYNC_AFTER = 300;

	/**
	 * Tạo bảng cache nếu chưa có (an toàn gọi nhiều lần).
	 * @param PearDatabase|null $adb
	 */
	public static function install(PearDatabase $adb = null) {
		if (!$adb) {
			$adb = PearDatabase::getInstance();
		}
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_misa_catalog (
				ctype VARCHAR(32) NOT NULL,
				ccode VARCHAR(191) NOT NULL,
				cguid VARCHAR(64) NOT NULL,
				cname TEXT NULL,
				cnamekey VARCHAR(191) NULL,
				cnorm VARCHAR(191) NOT NULL,
				ctax VARCHAR(128) NULL,
				caddress TEXT NULL,
				cflag VARCHAR(32) NULL,
				cbranch VARCHAR(64) NULL,
				cunit VARCHAR(64) NULL,
				cuname VARCHAR(191) NULL,
				updated_at DATETIME NULL,
				PRIMARY KEY (ctype, ccode),
				KEY mk_misa_cat_norm (ctype, cnorm),
				KEY mk_misa_cat_name (ctype, cnamekey),
				KEY mk_misa_cat_guid (ctype, cguid)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_misa_catalog_sync (
				ctype VARCHAR(32) NOT NULL,
				last_sync DATETIME NULL,
				PRIMARY KEY (ctype)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		// Thêm cột cbranch cho bản cũ đã tạo trước đó.
		try {
			$names = $adb->getColumnNames('mk_misa_catalog');
			if (is_array($names)) {
				if (!in_array('cbranch', $names, true)) {
					$adb->pquery('ALTER TABLE mk_misa_catalog ADD COLUMN cbranch VARCHAR(64) NULL', array());
				}
				if (!in_array('cunit', $names, true)) {
					$adb->pquery('ALTER TABLE mk_misa_catalog ADD COLUMN cunit VARCHAR(64) NULL', array());
				}
				if (!in_array('cuname', $names, true)) {
					$adb->pquery('ALTER TABLE mk_misa_catalog ADD COLUMN cuname VARCHAR(191) NULL', array());
				}
			}
		} catch (Exception $e) {
			// Bảng mới tạo đã có sẵn cột.
		}
	}

	/**
	 * Đồng bộ một loại danh mục từ MISA (có cache theo mốc thời gian).
	 * @param object $api NkApi_Misa_Adapter
	 * @param string $type
	 * @param bool $force
	 * @return int số bản ghi đã nạp
	 */
	public static function sync($api, $type, $force = false) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		if (!isset(self::DATA_TYPES[$type])) {
			return 0;
		}
		if (!$api || !method_exists($api, 'getDictionary')) {
			return 0;
		}
		$dataType = self::DATA_TYPES[$type];
		if (!$force && !self::needsSync($adb, $type)) {
			return 0;
		}
		$skip = 0;
		$total = 0;
		$page = 0;
		$completed = false;
		$seen = 0;
		$lastSync = null;
		while ($page < self::MAX_PAGES) {
			try {
				$rows = $api->getDictionary($dataType, $skip, self::PAGE_SIZE, $lastSync);
			} catch (Exception $e) {
				break;
			}
			if (!is_array($rows)) {
				break;
			}
			if (!$rows) {
				// Hết dữ liệu → đã lấy trọn.
				$completed = true;
				break;
			}
			$count = 0;
			foreach ($rows as $row) {
				if (!is_array($row)) {
					continue;
				}
				$seen++;
				if (self::store($adb, $type, $row)) {
					$count++;
				}
			}
			$total += $count;
			if (count($rows) < self::PAGE_SIZE) {
				$completed = true;
				break;
			}
			$skip += self::PAGE_SIZE;
			$page++;
		}
		// Nếu MISA trả về dữ liệu nhưng không map được field nào (đổi tên cột),
		// coi như đồng bộ thất bại → không được tin là "MISA chưa có mã này".
		if ($seen > 0 && $total === 0) {
			$completed = false;
		}
		// Chỉ đánh dấu đã đồng bộ khi lấy trọn danh mục — nếu không thì danh mục có thể thiếu
		// và CRM sẽ tưởng MISA chưa có mã → tự tạo trùng.
		if ($completed) {
			self::touchSync($adb, $type);
		}
		return $total;
	}

	/**
	 * Đồng bộ toàn bộ các loại danh mục cần cho voucher.
	 * @param object $api
	 * @param bool $force
	 * @return array
	 */
	public static function syncAll($api, $force = false) {
		$result = array();
		foreach (array_keys(self::DATA_TYPES) as $type) {
			$result[$type] = self::sync($api, $type, $force);
		}
		return $result;
	}

	/**
	 * Xoá mốc đồng bộ để lần sau buộc tải lại danh mục từ MISA.
	 * Dùng khi MISA báo "Mã danh mục đã tồn tại" → cache có thể đã cũ.
	 * @param string|null $type chỉ xoá 1 loại, null = xoá tất cả
	 */
	public static function clearSync($type = null) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		if ($type !== null && isset(self::DATA_TYPES[$type])) {
			$adb->pquery('DELETE FROM mk_misa_catalog_sync WHERE ctype = ?', array($type));
			return;
		}
		$adb->pquery('DELETE FROM mk_misa_catalog_sync', array());
	}

	/**
	 * Thống kê trạng thái danh mục trong cache (để hiển thị/kiểm tra).
	 * @return array
	 */
	public static function stats() {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$out = array();
		foreach (array_keys(self::DATA_TYPES) as $type) {
			$count = 0;
			$res = $adb->pquery('SELECT COUNT(*) AS cnt FROM mk_misa_catalog WHERE ctype = ?', array($type));
			if ($res && $adb->num_rows($res) > 0) {
				$count = (int) $adb->query_result($res, 0, 'cnt');
			}
			$out[$type] = array(
				'count' => $count,
				'synced' => self::isSynced($type),
			);
		}
		return $out;
	}

	/**
	 * Danh mục đã đồng bộ thành công chưa (để biết có thể tin "MISA chưa có" hay không).
	 * @param string $type
	 * @return bool
	 */
	public static function isSynced($type) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery('SELECT last_sync FROM mk_misa_catalog_sync WHERE ctype = ? LIMIT 1', array($type));
		if (!$res || $adb->num_rows($res) < 1) {
			return false;
		}
		return trim((string) $adb->query_result($res, 0, 'last_sync')) !== '';
	}

	/**
	 * Số bản ghi đang cache của 1 loại danh mục.
	 * Dùng để biết cache có thực sự chứa dữ liệu hay không (mốc sync có thể
	 * tồn tại nhưng bảng bị xoá/sync hỏng).
	 *
	 * @param string $type
	 * @return int
	 */
	public static function countOfType($type) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery('SELECT COUNT(*) AS cnt FROM mk_misa_catalog WHERE ctype = ?', array($type));
		if (!$res || $adb->num_rows($res) < 1) {
			return 0;
		}
		return (int) $adb->query_result($res, 0, 'cnt');
	}

	/**
	 * Tìm đối tượng trong danh mục: ưu tiên khớp mã, sau đó khớp mã đã chuẩn hoá,
	 * rồi khớp tên (+ mã số thuế).
	 * @param string $type
	 * @param string $code
	 * @param string $name
	 * @param string $tax
	 * @return array|null
	 */
	public static function find($type, $code = '', $name = '', $tax = '') {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$code = trim((string) $code);
		$name = trim((string) $name);
		$tax = trim((string) $tax);

		if ($code !== '') {
			$row = self::queryOne($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ? AND ccode = ? LIMIT 1', array($type, $code));
			if ($row) {
				return $row;
			}
			$norm = self::normCode($code);
			if ($norm !== '') {
				// cnorm KHÔNG phải unique key (PK là ctype+ccode) → nhiều dòng khớp
				// thì không đoán, tránh map nhầm sang kho khác (ví dụ kho chính).
				$rows = self::queryAll($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ? AND cnorm = ?', array($type, $norm));
				if (count($rows) === 1) {
					return $rows[0];
				}
			}
		}
		$nameKey = self::normName($name);
		if ($nameKey !== '') {
			$rows = self::queryAll($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ? AND cnamekey = ?', array($type, $nameKey));
			if ($tax !== '') {
				foreach ($rows as $row) {
					if (self::sameText(isset($row['ctax']) ? $row['ctax'] : '', $tax)) {
						return $row;
					}
				}
			}
			// Chỉ nhận khi tên khớp duy nhất — tránh map nhầm sang danh mục khác.
			if (count($rows) === 1) {
				return $rows[0];
			}
		}
		return null;
	}

	/**
	 * Tra vật tư linh hoạt: MISA hay ghi mã kèm hậu tố (HH_BOTMATCHA500g.08,
	 * HH_TRACOPHONG.2026) trong khi CRM lưu mã gốc (HH_BOTMATCHA500g).
	 * Thử theo thứ tự: mã chính xác → mã đã chuẩn hoá → mã bỏ hậu tố → tên.
	 *
	 * @param string $code mã vật tư CRM
	 * @param string $name tên vật tư CRM
	 * @return array|null
	 */
	public static function findItem($code = '', $name = '') {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$code = trim((string) $code);
		$name = trim((string) $name);

		$row = self::find(self::TYPE_ITEM, $code, $name, '');
		if ($row) {
			return $row;
		}

		// Bỏ hậu tố dạng .08 / .2026 / _2026 rồi thử lại.
		foreach (self::codeVariants($code) as $variant) {
			if ($variant === $code) {
				continue;
			}
			$row = self::queryOne($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ? AND ccode = ? LIMIT 1', array(self::TYPE_ITEM, $variant));
			if ($row) {
				return $row;
			}
			$norm = self::normCode($variant);
			if ($norm !== '') {
				$row = self::queryOne($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ? AND cnorm = ? LIMIT 1', array(self::TYPE_ITEM, $norm));
				if ($row) {
					return $row;
				}
			}
		}

		// Chiều ngược lại: CRM mã gốc, MISA mã kèm hậu tố (HH_BOTMATCHA500g.08).
		$norm = self::normCode($code);
		if ($norm !== '') {
			$rows = self::queryAll(
				$adb,
				'SELECT * FROM mk_misa_catalog WHERE ctype = ? AND cnorm LIKE ?',
				array(self::TYPE_ITEM, $norm . '%')
			);
			$hits = array();
			foreach ($rows as $row) {
				$rowNorm = isset($row['cnorm']) ? (string) $row['cnorm'] : '';
				// Chỉ chấp nhận khi phần hậu tố là số (08, 2026) — tránh map nhầm mã khác.
				if ($rowNorm !== $norm && preg_match('/^[0-9]{1,4}$/', substr($rowNorm, strlen($norm)))) {
					$hits[] = $row;
				}
			}
			if (count($hits) === 1) {
				return $hits[0];
			}
		}

		// So tên bỏ dấu / bỏ phần ngoặc & ký tự đặc biệt.
		$nameKey = self::normLooseName($name);
		if ($nameKey !== '') {
			$rows = self::queryAll($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ?', array(self::TYPE_ITEM));
			$hits = array();
			foreach ($rows as $row) {
				if (self::normLooseName(isset($row['cname']) ? $row['cname'] : '') === $nameKey) {
					$hits[] = $row;
				}
			}
			if (count($hits) === 1) {
				return $hits[0];
			}
		}
		return null;
	}

	/**
	 * Tra kho trong danh mục MISA theo mã kho (ví dụ KHOCHINH, KHODAOTAO).
	 * @param string $code
	 * @return array|null
	 */
	public static function findStock($code = '', $name = '') {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$code = trim((string) $code);
		$name = trim((string) $name);
		if ($code === '' && $name === '') {
			return null;
		}
		$row = self::find(self::TYPE_STOCK, $code, $name, '');
		if ($row) {
			return $row;
		}
		$nameKey = self::normLooseName($name);
		if ($nameKey !== '') {
			$rows = self::queryAll($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ?', array(self::TYPE_STOCK));
			$hits = array();
			foreach ($rows as $row) {
				if (self::normLooseName(isset($row['cname']) ? $row['cname'] : '') === $nameKey) {
					$hits[] = $row;
				}
			}
			if (count($hits) === 1) {
				return $hits[0];
			}
		}
		return null;
	}

	/**
	 * Các biến thể mã: bỏ hậu tố .08 / .2026 / _2026, bỏ khoảng trắng.
	 * @param string $code
	 * @return array
	 */
	public static function codeVariants($code) {
		$code = trim((string) $code);
		$out = array();
		if ($code === '') {
			return $out;
		}
		$out[] = $code;
		// Bỏ phần sau dấu chấm cuối (HH_BOTMATCHA500g.08 → HH_BOTMATCHA500g).
		if (strpos($code, '.') !== false) {
			$base = substr($code, 0, strrpos($code, '.'));
			if ($base !== '') {
				$out[] = $base;
			}
		}
		// Bỏ hậu tố dạng _2026.
		if (preg_match('/^(.*?)_\d{2,4}$/u', $code, $m)) {
			$out[] = $m[1];
		}
		// Bỏ hậu tố số chỉ hoa (KH_BOTMATCHA500g08 → KH_BOTMATCHA500g).
		if (preg_match('/^(.*?)[0-9]{1,4}$/u', $code, $m) && strlen($m[1]) >= 4) {
			$out[] = $m[1];
		}
		return array_values(array_unique($out));
	}

	/**
	 * Chuẩn hoá tên "lỏng" để so khớp giữa CRM và MISA:
	 * bỏ dấu, bỏ ký tự đặc biệt, gộp khoảng trắng.
	 * @param string $value
	 * @return string
	 */
	public static function normLooseName($value) {
		$text = self::normName($value);
		if ($text === '') {
			return '';
		}
		$text = preg_replace('/[^A-Z0-9 ]+/', ' ', $text);
		$text = preg_replace('/\s+/', ' ', $text);
		return trim((string) $text);
	}

	/**
	 * Tra đơn vị tính theo tên.
	 * @param string $unitName
	 * @return array|null
	 */
	public static function findUnit($unitName) {
		$name = trim((string) $unitName);
		if ($name === '') {
			return null;
		}
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$row = self::queryOne($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ? AND ccode = ? LIMIT 1', array(self::TYPE_UNIT, $name));
		if ($row) {
			return $row;
		}
		$key = self::normName($name);
		if ($key === '') {
			return null;
		}
		return self::queryOne($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ? AND cnamekey = ? LIMIT 1', array(self::TYPE_UNIT, $key));
	}

	/**
	 * Chi nhánh dùng để lập chứng từ (loại 2 = Chi nhánh/Công ty con).
	 * @return array|null
	 */
	public static function defaultBranch() {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$rows = self::queryAll($adb, 'SELECT * FROM mk_misa_catalog WHERE ctype = ?', array(self::TYPE_BRANCH));
		if (!$rows) {
			return null;
		}
		foreach ($rows as $row) {
			if (isset($row['cflag']) && (string) $row['cflag'] === '2') {
				return $row;
			}
		}
		foreach ($rows as $row) {
			if (isset($row['cflag']) && (string) $row['cflag'] === '1') {
				return $row;
			}
		}
		return $rows[0];
	}

	/**
	 * Chuẩn hoá mã để so khớp bỏ qua hoa/thường và khoảng trắng.
	 * @param string $value
	 * @return string
	 */
	public static function normCode($value) {
		$text = self::stripAccents(trim((string) $value));
		$text = strtoupper($text);
		$text = preg_replace('/[^A-Z0-9]+/', '', $text);
		return $text === null ? '' : trim($text);
	}

	/**
	 * Chuẩn hoá tên để so khớp.
	 * @param string $value
	 * @return string
	 */
	public static function normName($value) {
		$text = self::stripAccents(trim((string) $value));
		$text = strtoupper($text);
		$text = preg_replace('/[^A-Z0-9]+/', ' ', $text);
		return $text === null ? '' : trim($text);
	}

	/**
	 * Bỏ dấu tiếng Việt.
	 * @param string $value
	 * @return string
	 */
	public static function stripAccents($value) {
		$text = trim((string) $value);
		if ($text === '') {
			return '';
		}
		// Chuẩn hoá NFC trước để bảng tra dấu khớp với dạng dấu gộp.
		if (class_exists('Normalizer') && method_exists('Normalizer', 'normalize')) {
			$normalized = @Normalizer::normalize($text, Normalizer::FORM_C);
			if (is_string($normalized) && $normalized !== '') {
				$text = $normalized;
			}
		}
		// Tra tay từng chữ có dấu (iconv ASCII//TRANSLIT hay bỏ mất ký tự).
		$map = array(
			'đ' => 'd', 'Đ' => 'D',
			'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
			'Á' => 'A', 'À' => 'A', 'Ả' => 'A', 'Ã' => 'A', 'Ạ' => 'A',
			'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
			'Ấ' => 'A', 'Ầ' => 'A', 'Ẩ' => 'A', 'Ẫ' => 'A', 'Ậ' => 'A',
			'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
			'Ắ' => 'A', 'Ằ' => 'A', 'Ẳ' => 'A', 'Ẵ' => 'A', 'Ặ' => 'A',
			'ă' => 'a', 'Ă' => 'A',
			'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
			'É' => 'E', 'È' => 'E', 'Ẻ' => 'E', 'Ẽ' => 'E', 'Ẹ' => 'E',
			'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
			'Ế' => 'E', 'Ề' => 'E', 'Ể' => 'E', 'Ễ' => 'E', 'Ệ' => 'E',
			'ê' => 'e', 'Ê' => 'E',
			'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
			'Í' => 'I', 'Ì' => 'I', 'Ỉ' => 'I', 'Ĩ' => 'I', 'Ị' => 'I',
			'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
			'Ó' => 'O', 'Ò' => 'O', 'Ỏ' => 'O', 'Õ' => 'O', 'Ọ' => 'O',
			'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
			'Ố' => 'O', 'Ồ' => 'O', 'Ổ' => 'O', 'Ỗ' => 'O', 'Ộ' => 'O',
			'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
			'Ớ' => 'O', 'Ờ' => 'O', 'Ở' => 'O', 'Ỡ' => 'O', 'Ợ' => 'O',
			'ô' => 'o', 'Ô' => 'O',
			'ơ' => 'o', 'Ơ' => 'O',
			'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
			'Ú' => 'U', 'Ù' => 'U', 'Ủ' => 'U', 'Ũ' => 'U', 'Ụ' => 'U',
			'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
			'Ứ' => 'U', 'Ừ' => 'U', 'Ử' => 'U', 'Ữ' => 'U', 'Ự' => 'U',
			'ư' => 'u', 'Ư' => 'U',
			'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
			'Ý' => 'Y', 'Ỳ' => 'Y', 'Ỷ' => 'Y', 'Ỹ' => 'Y', 'Ỵ' => 'Y',
		);
		$text = strtr($text, $map);
		// Dấu tách rời (NFD) — bỏ nốt dấu còn sót.
		if (preg_match('//u', $text)) {
			$stripped = preg_replace('/\p{Mn}/u', '', $text);
			if (is_string($stripped) && $stripped !== '') {
				$text = $stripped;
			}
		}
		return preg_replace('/[^\x20-\x7E]/', '', $text);
	}

	/**
	 * So sánh mã số thuế bỏ qua khoảng trắng và dấu.
	 * @param string $a
	 * @param string $b
	 * @return bool
	 */
	protected static function sameText($a, $b) {
		$left = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', trim((string) $a)));
		$right = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', trim((string) $b)));
		return $left !== '' && $left === $right;
	}

	/**
	 * Nạp một bản ghi danh mục vào cache.
	 * @param PearDatabase $adb
	 * @param string $type
	 * @param array $row dữ liệu MISA
	 * @return bool
	 */
	protected static function store(PearDatabase $adb, $type, array $row) {
		$code = '';
		$guid = '';
		$name = '';
		$tax = '';
		$address = '';
		$flag = '';
		$branch = '';
		$unit = '';
		$unitName = '';
		if ($type === self::TYPE_OBJECT) {
			$code = self::pick($row, array('account_object_code', 'object_code', 'code'));
			$guid = self::pick($row, array('account_object_id', 'object_id', 'id'));
			$name = self::pick($row, array('account_object_name', 'object_name', 'name'));
			$tax = self::pick($row, array('company_tax_code', 'tax_code', 'tax'));
			$address = self::pick($row, array('address', 'account_object_address'));
			$branch = self::pick($row, array('branch_id', 'organization_unit_id'));
			if (isset($row['is_customer']) && !$row['is_customer'] && isset($row['is_vendor']) && !$row['is_vendor']) {
				return false;
			}
		} elseif ($type === self::TYPE_ITEM) {
			$code = self::pick($row, array('inventory_item_code', 'item_code', 'code'));
			$guid = self::pick($row, array('inventory_item_id', 'item_id', 'id'));
			$name = self::pick($row, array('inventory_item_name', 'item_name', 'name'));
			$branch = self::pick($row, array('branch_id', 'organization_unit_id'));
			// Đơn vị tính chính của vật tư (MISA dùng để map dòng chi tiết).
			$unit = self::pick($row, array('unit_id', 'main_unit_id'));
			$unitName = self::pick($row, array('unit_name', 'main_unit_name'));
		} elseif ($type === self::TYPE_UNIT) {
			$code = self::pick($row, array('unit_name', 'unit_code', 'name', 'code'));
			$guid = self::pick($row, array('unit_id', 'id'));
			$name = $code;
		} elseif ($type === self::TYPE_STOCK) {
			$code = self::pick($row, array('stock_code', 'code'));
			$guid = self::pick($row, array('stock_id', 'id'));
			$name = self::pick($row, array('stock_name', 'name'));
			$branch = self::pick($row, array('branch_id', 'organization_unit_id'));
		} elseif ($type === self::TYPE_BRANCH) {
			$code = self::pick($row, array('organization_unit_code', 'branch_code', 'code'));
			$guid = self::pick($row, array('organization_unit_id', 'branch_id', 'id'));
			$name = self::pick($row, array('organization_unit_name', 'branch_name', 'name'));
			$flag = self::pick($row, array('organization_unit_type_id', 'organization_unit_type', 'type_id'));
			if ($code === '') {
				$code = $name;
			}
		}
		if ($code === '' || $guid === '') {
			return false;
		}
		// Dữ liệu từ MISA về đã là JSON decode, nhưng để chắc chắn lưu đúng text
		// tiếng Việt (NFC, không entity, không mojibake) vào DB.
		require_once 'modules/Vtiger/helpers/NkApi/TextHelper.php';
		$code = NkApi_TextHelper::sanitize($code);
		$name = NkApi_TextHelper::sanitize($name);
		$tax = NkApi_TextHelper::sanitize($tax);
		$address = NkApi_TextHelper::sanitize($address);
		$unitName = NkApi_TextHelper::sanitize($unitName);
		$norm = self::normCode($code);
		if ($norm === '') {
			$norm = self::normName($code);
		}
		$nameKey = self::normName($name);
		if (strlen($nameKey) > 180) {
			$nameKey = substr($nameKey, 0, 180);
		}
		if (strlen($norm) > 180) {
			$norm = substr($norm, 0, 180);
		}
		$adb->pquery(
			'INSERT INTO mk_misa_catalog (ctype, ccode, cguid, cname, cnamekey, cnorm, ctax, caddress, cflag, cbranch, cunit, cuname, updated_at)
			 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
			 ON DUPLICATE KEY UPDATE cguid = VALUES(cguid), cname = VALUES(cname), cnamekey = VALUES(cnamekey),
				cnorm = VALUES(cnorm), ctax = VALUES(ctax), caddress = VALUES(caddress), cflag = VALUES(cflag),
				cbranch = VALUES(cbranch), cunit = VALUES(cunit), cuname = VALUES(cuname), updated_at = VALUES(updated_at)',
			array($type, $code, $guid, $name, $nameKey, $norm, $tax, $address, $flag, $branch, $unit, $unitName, date('Y-m-d H:i:s'))
		);
		return true;
	}

	/**
	 * @param PearDatabase $adb
	 * @param string $type
	 * @return bool
	 */
	protected static function needsSync(PearDatabase $adb, $type) {
		$res = $adb->pquery('SELECT last_sync FROM mk_misa_catalog_sync WHERE ctype = ? LIMIT 1', array($type));
		if (!$res || $adb->num_rows($res) < 1) {
			return true;
		}
		$last = trim((string) $adb->query_result($res, 0, 'last_sync'));
		if ($last === '') {
			return true;
		}
		$ts = strtotime($last);
		if (!$ts) {
			return true;
		}
		// Cache danh mục rỗng dù đã có mốc sync → danh mục đó bị mất (bị xoá
		// tay, sync hỏng, đổi cấu trúc cột…). Phải tải lại, nhưng giới hạn
		// tần suất để không gọi MISA liên tục khi MISA thật sự không có mục nào.
		if (self::countOfType($type) === 0) {
			return ($ts + self::EMPTY_RESYNC_AFTER) < time();
		}
		return ($ts + self::RESYNC_AFTER) < time();
	}

	/**
	 * @param PearDatabase $adb
	 * @param string $type
	 */
	protected static function touchSync(PearDatabase $adb, $type) {
		$adb->pquery(
			'INSERT INTO mk_misa_catalog_sync (ctype, last_sync) VALUES (?, ?)
			 ON DUPLICATE KEY UPDATE last_sync = VALUES(last_sync)',
			array($type, date('Y-m-d H:i:s'))
		);
	}

	/**
	 * Lấy giá trị đầu tiên có mặt trong mảng tên field (MISA đổi tên cột giữa các bản).
	 * @param array $row
	 * @param array $keys
	 * @return string
	 */
	protected static function pick(array $row, array $keys) {
		foreach ($keys as $key) {
			if (isset($row[$key]) && $row[$key] !== null && trim((string) $row[$key]) !== '') {
				return trim((string) $row[$key]);
			}
		}
		return '';
	}

	/**
	 * @param PearDatabase $adb
	 * @param string $sql
	 * @param array $params
	 * @return array|null
	 */
	protected static function queryOne(PearDatabase $adb, $sql, array $params) {
		$rows = self::queryAll($adb, $sql, $params);
		return $rows ? $rows[0] : null;
	}

	/**
	 * Đọc danh mục MISA từ DB.
	 *
	 * LƯU Ý: dữ liệu cũ có thể còn HTML entity (to_html() cũ dùng htmlentities).
	 * Nếu đẩy nguyên xi lên MISA thì MISA hiện chuỗi entity → lỗi font.
	 * Vì vậy ta sanitize lại toàn bộ giá trị chuỗi của mỗi dòng.
	 *
	 * @param PearDatabase $adb
	 * @param string $sql
	 * @param array $params
	 * @return array
	 */
	protected static function queryAll(PearDatabase $adb, $sql, array $params) {
		$res = $adb->pquery($sql, $params);
		if (!$res || $adb->num_rows($res) < 1) {
			return array();
		}
		require_once 'modules/Vtiger/helpers/NkApi/TextHelper.php';
		$rows = array();
		$count = $adb->num_rows($res);
		for ($i = 0; $i < $count; $i++) {
			$row = $adb->query_result_rowdata($res, $i);
			if (!is_array($row)) {
				continue;
			}
			foreach ($row as $col => $val) {
				if (is_string($val)) {
					$row[$col] = NkApi_TextHelper::sanitize($val);
				}
			}
			$rows[] = $row;
		}
		return $rows;
	}
}
