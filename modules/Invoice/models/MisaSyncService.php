<?php
/*+***********************************************************************************
 * Đơn hàng CRM → Đơn đặt hàng (sa_order) trên AMIS (voucher_type 20).
 * Quy trình: xác nhận SO → kho + module Trạng thái đơn hàng (Invoice).
 * Khi kho = Đã giao (shipped) → tự đẩy MISA Đơn đặt hàng.
 * Phát hành MISA thành công → trạng thái Hoàn thành.
 *************************************************************************************/

class Invoice_MisaSyncService {

	const STATUS_WAIT = 'Chờ kế toán';
	const STATUS_OK = 'Kế toán đã duyệt';
	const STATUS_NO = 'Kế toán từ chối';
	const STATUS_DONE = 'Hoàn thành';
	const STATUS_WH_WAIT = 'Chờ soạn';
	const STATUS_WH_PICK = 'Đang soạn';
	const STATUS_WH_PACK = 'Đã soạn';
	const STATUS_WH_SHIP = 'Đã giao';
	/** CRM unit prices are VAT-inclusive (8%). MISA receives net (÷ 1.08) plus VAT 8%. */
	const VAT_GROSS_DIVISOR = 1.08;
	const VAT_RATE_PERCENT = 8;

	/** Chứng từ chuyển kho MISA: voucher_type 9 (in_transfer). */
	const TRANSFER_VOUCHER_TYPE = 9;
	/** reftype 2032 = Xuất chuyển kho nội bộ. */
	const TRANSFER_REFTYPE = 2032;
	/** Đơn vị nhận mặc định khi chuyển kho (Phòng Đào Tạo). */
	const TRANSFER_RECEIVER_CODE = 'DAOTAO';
	const TRANSFER_RECEIVER_NAME = 'PhongDaoTao';
	/** TK Nợ / TK Có cho dòng chi tiết chuyển kho nội bộ. */
	const TRANSFER_DEBIT_ACCOUNT = '153';
	const TRANSFER_CREDIT_ACCOUNT = '156';
	/** Phiếu xuất kho MISA: voucher_type 8 (in_outward). */
	const OUTWARD_VOUCHER_TYPE = 8;
	/** reftype 2022 = Xuất kho khác (dùng cho xuất nội bộ / xuất huỷ). */
	const OUTWARD_REFTYPE = 2022;
	const OUTWARD_REFTYPE_NAME = 'Xuất kho khác';
	/** TK giá vốn / TK kho — khớp phiếu Xuất kho trên AMIS (632 / 1561). */
	const OUTWARD_DEBIT_ACCOUNT = '632';
	const OUTWARD_CREDIT_ACCOUNT = '1561';
	/** Thử tải lại danh mục kho sau khi không tìm thấy (giây). */
	const STOCK_RETRY_AFTER = 300;

	public static function install(PearDatabase $adb = null) {
		if (!$adb) {
			$adb = PearDatabase::getInstance();
		}
		// Chỉ tạo bảng 1 lần mỗi request (install() được gọi rất nhiều lần khi đọc trạng thái).
		static $installed = false;
		if ($installed) {
			return;
		}
		$installed = true;
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_misa_voucher (
				salesorderid INT NOT NULL,
				invoiceid INT NOT NULL,
				org_refid VARCHAR(64) NOT NULL,
				status VARCHAR(32) NOT NULL,
				message TEXT NULL,
				misa_refno VARCHAR(64) NULL,
				misa_invoice_refid VARCHAR(64) NULL,
				misa_invoice_no VARCHAR(64) NULL,
				updated_at DATETIME NULL,
				PRIMARY KEY (salesorderid),
				KEY mk_misa_invoice (invoiceid),
				KEY mk_misa_org (org_refid)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_misa_callback_log (
				id INT NOT NULL AUTO_INCREMENT,
				source VARCHAR(32) NOT NULL,
				ref_key VARCHAR(128) NULL,
				payload MEDIUMTEXT NULL,
				created_at DATETIME NULL,
				PRIMARY KEY (id),
				KEY mk_misa_cb_ref (ref_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_misa_purchase (
				receiptid INT NOT NULL,
				code VARCHAR(64) NULL,
				org_refid VARCHAR(64) NOT NULL,
				status VARCHAR(32) NOT NULL,
				message TEXT NULL,
				misa_refno VARCHAR(128) NULL,
				updated_at DATETIME NULL,
				PRIMARY KEY (receiptid),
				KEY mk_misa_po_org (org_refid)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		// Phiếu xuất chuyển kho → Chứng từ chuyển kho MISA (voucher_type 9, reftype 2032).
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_misa_transfer (
				issueid INT NOT NULL,
				code VARCHAR(64) NULL,
				org_refid VARCHAR(64) NOT NULL,
				status VARCHAR(32) NOT NULL,
				message TEXT NULL,
				misa_refno VARCHAR(128) NULL,
				updated_at DATETIME NULL,
				PRIMARY KEY (issueid),
				KEY mk_misa_tr_org (org_refid)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		// Phiếu xuất nội bộ / xuất huỷ → Xuất kho MISA (voucher_type 8, reftype 2022).
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_misa_outward (
				issueid INT NOT NULL,
				code VARCHAR(64) NULL,
				org_refid VARCHAR(64) NOT NULL,
				status VARCHAR(32) NOT NULL,
				message TEXT NULL,
				misa_refno VARCHAR(128) NULL,
				updated_at DATETIME NULL,
				PRIMARY KEY (issueid),
				KEY mk_misa_ow_org (org_refid)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		// Map kho CRM (WH-001) ↔ kho MISA (KHOCHINH) — mã kho 2 hệ thống khác nhau.
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_misa_wh_map (
				wh_code VARCHAR(64) NOT NULL,
				misa_stock_code VARCHAR(64) NOT NULL,
				stock_name VARCHAR(191) NULL,
				updated_at DATETIME NULL,
				PRIMARY KEY (wh_code)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		// Map mặc định: kho trung tâm → KHOCHINH, kho Hà Nội (đơn vị Đào Tạo) → KHODAOTAO.
		// Chỉ nạp 1 lần (sau khi tạo bảng), tránh query lặp mỗi request.
		self::seedWarehouseMap($adb);
		// Danh mục MISA (đối tượng / vật tư / đơn vị tính / kho / chi nhánh) + GUID thật.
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
		// Thêm cột mới cho bảng đã tạo từ trước.
		try {
			$names = $adb->getColumnNames('mk_misa_catalog');
			if (is_array($names)) {
				foreach (array('cbranch' => 'VARCHAR(64)', 'cunit' => 'VARCHAR(64)', 'cuname' => 'VARCHAR(191)') as $col => $def) {
					if (!in_array($col, $names, true)) {
						$adb->pquery('ALTER TABLE mk_misa_catalog ADD COLUMN ' . $col . ' ' . $def . ' NULL', array());
					}
				}
			}
		} catch (Exception $e) {
			// Bảng mới tạo đã có sẵn cột.
		}
		try {
			$names = $adb->getColumnNames('mk_misa_voucher');
			if (is_array($names)) {
				foreach (array('misa_invoice_refid' => 'VARCHAR(64)', 'misa_invoice_no' => 'VARCHAR(64)') as $col => $def) {
					if (!in_array($col, $names, true)) {
						$adb->pquery('ALTER TABLE mk_misa_voucher ADD COLUMN ' . $col . ' ' . $def . ' NULL', array());
					}
				}
			}
		} catch (Exception $e) {
			// Bảng mới tạo đã có sẵn cột.
		}
	}

	/**
	 * Nạp map kho CRM → kho MISA mặc định (chỉ khi chưa có trong bảng).
	 * Mã kho CRM (WH-001) khác mã kho MISA (KHOCHINH) nên cần map thủ công.
	 *
	 * Lưu ý: KHÔNG được "bảng có 1 dòng là bỏ qua toàn bộ" — nếu bảng trên
	 * production chỉ có WH-001 thì WH-002 (kho phụ) sẽ không bao giờ được map
	 * → kho phụ không đẩy được sang MISA mà không báo lỗi rõ ràng.
	 * @param PearDatabase|null $adb
	 */
	protected static function seedWarehouseMap(PearDatabase $adb = null) {
		if (!$adb) {
			$adb = PearDatabase::getInstance();
		}
		// Đã có map rồi thì không nạp lại (tránh query mỗi request).
		$any = $adb->pquery('SELECT wh_code FROM mk_misa_wh_map LIMIT 1', array());
		if ($any && $adb->num_rows($any) > 0) {
			self::repairWarehouseMap($adb);
			return;
		}
		self::repairWarehouseMap($adb);
	}

	/**
	 * Bổ sung các dòng map kho CRM → kho MISA còn thiếu (upsert từng dòng).
	 * Không ghi đè dòng do người dùng khai, và không cho 2 kho CRM trỏ cùng
	 * một mã kho MISA (nếu không, cả 2 kho sẽ ra kho chính trên AMIS).
	 *
	 * WH-003 (Kho Bình Dương) không seed cứng vì mã kho trên MISA chưa biết chắc
	 * → dùng autoMapUnmappedWarehouses() để khớp theo tên sau khi đồng bộ danh mục.
	 *
	 * @param PearDatabase $adb
	 */
	protected static function repairWarehouseMap(PearDatabase $adb) {
		static $checked = false;
		if ($checked) {
			return;
		}
		$checked = true;
		$defaults = array(
			array('WH-001', 'KHOCHINH', 'Kho trung tâm'),
			array('WH-002', 'KHODAOTAO', 'Kho Hà Nội (Phòng Đào Tạo)'),
		);
		foreach ($defaults as $row) {
			$found = $adb->pquery('SELECT wh_code FROM mk_misa_wh_map WHERE wh_code = ? LIMIT 1', array($row[0]));
			if ($found && $adb->num_rows($found) > 0) {
				continue;
			}
			$dup = $adb->pquery(
				'SELECT wh_code FROM mk_misa_wh_map WHERE misa_stock_code = ? LIMIT 1',
				array($row[1])
			);
			if ($dup && $adb->num_rows($dup) > 0) {
				continue;
			}
			$adb->pquery(
				'INSERT INTO mk_misa_wh_map (wh_code, misa_stock_code, stock_name, updated_at) VALUES (?,?,?,?)',
				array($row[0], $row[1], $row[2], date('Y-m-d H:i:s'))
			);
		}
	}

	/**
	 * Tự ánh xạ kho CRM chưa map sang kho MISA theo tên (chuẩn hoá).
	 * Chỉ map khi khớp đúng 1 kho trên MISA và mã kho đó chưa gán cho kho CRM khác.
	 *
	 * @return array {mapped: [...], skipped: [...], message}
	 */
	public static function autoMapUnmappedWarehouses() {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		require_once 'modules/Invoice/models/MisaCatalog.php';

		$mapped = array();
		$skipped = array();

		$res = $adb->pquery(
			'SELECT code, name FROM vtiger_warehouse WHERE deleted = 0 ORDER BY code ASC',
			array()
		);
		if (!$res) {
			return array('mapped' => array(), 'skipped' => array(), 'message' => 'Không đọc được danh sách kho CRM.');
		}
		while ($row = $adb->fetchByAssoc($res)) {
			$whCode = trim((string) $row['code']);
			$whName = self::plainText($row['name']);
			if ($whCode === '') {
				continue;
			}
			$existing = self::warehouseMap($whCode);
			if (!empty($existing['mapped']) && $existing['code'] !== '') {
				$skipped[] = array('wh_code' => $whCode, 'reason' => 'Đã có map → ' . $existing['code']);
				continue;
			}
			if ($whName === '') {
				$skipped[] = array('wh_code' => $whCode, 'reason' => 'Kho CRM không có tên để khớp.');
				continue;
			}
			$stock = Invoice_MisaCatalog::findStock('', $whName);
			if (!$stock) {
				$skipped[] = array(
					'wh_code' => $whCode,
					'reason' => 'Không tìm thấy kho MISA trùng tên "' . $whName . '". Hãy đồng bộ danh mục hoặc map tay.',
				);
				continue;
			}
			$stockCode = self::plainText($stock['ccode']);
			$stockName = self::plainText($stock['cname']);
			$result = self::saveWarehouseMap($whCode, $stockCode, $stockName);
			if (empty($result['success'])) {
				$skipped[] = array(
					'wh_code' => $whCode,
					'reason' => isset($result['error']) ? $result['error'] : 'Không lưu được map.',
				);
				continue;
			}
			$mapped[] = array(
				'wh_code' => $whCode,
				'misa_stock_code' => $stockCode,
				'stock_name' => $stockName,
			);
		}

		$msg = count($mapped) > 0
			? ('Đã tự ánh xạ ' . count($mapped) . ' kho theo tên.')
			: 'Không có kho nào mới được ánh xạ (đã map hết hoặc chưa khớp tên trên MISA).';
		return array(
			'mapped' => $mapped,
			'skipped' => $skipped,
			'message' => $msg,
			'success' => true,
		);
	}

	/**
	 * Danh sách kho CRM kèm map kho MISA + trạng thái khớp với danh mục MISA.
	 * Dùng cho màn hình quản lý trong Tích hợp hệ thống.
	 *
	 * @return array
	 */
	public static function warehouseMapList() {
		$adb = PearDatabase::getInstance();
		self::install($adb);

		// Kho CRM (vtiger_warehouse)
		$crm = array();
		$res = $adb->pquery(
			'SELECT code, name, type, status FROM vtiger_warehouse WHERE deleted = 0 ORDER BY code ASC',
			array()
		);
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$code = trim((string) $row['code']);
				$crm[$code] = array(
					'code' => $code,
					'name' => self::plainText($row['name']),
					'type' => trim((string) $row['type']),
					'status' => trim((string) $row['status']),
				);
			}
		}

		// Map đã khai
		$mapped = array();
		$res = $adb->pquery('SELECT wh_code, misa_stock_code, stock_name, updated_at FROM mk_misa_wh_map', array());
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$mapped[trim((string) $row['wh_code'])] = array(
					'code' => trim((string) $row['misa_stock_code']),
					'name' => self::plainText($row['stock_name']),
					'updated_at' => trim((string) $row['updated_at']),
				);
			}
		}

		// Danh mục kho MISA đã cache
		$stocks = array();
		try {
			require_once 'modules/Invoice/models/MisaCatalog.php';
			$res = $adb->pquery(
				"SELECT ccode, cguid, cname FROM mk_misa_catalog WHERE ctype = 'stock' ORDER BY ccode ASC",
				array()
			);
			if ($res) {
				while ($row = $adb->fetchByAssoc($res)) {
					$stocks[] = array(
						'code' => self::plainText($row['ccode']),
						'guid' => trim((string) $row['cguid']),
						'name' => self::plainText($row['cname']),
					);
				}
			}
		} catch (Exception $e) {
			$stocks = array();
		}
		$stockCodes = array();
		foreach ($stocks as $s) {
			$stockCodes[strtoupper($s['code'])] = true;
		}

		// Gộp: kho CRM + kho chỉ có trong map (đã xoá trong CRM) + kho chỉ có trên MISA
		$codes = array_unique(array_merge(array_keys($crm), array_keys($mapped)));
		sort($codes);

		$list = array();
		foreach ($codes as $code) {
			$map = isset($mapped[$code]) ? $mapped[$code] : array('code' => '', 'name' => '', 'updated_at' => '');
			$misaCode = $map['code'];
			$hasMap = $misaCode !== '';
			$onMisa = $hasMap && isset($stockCodes[strtoupper($misaCode)]);
			$list[] = array(
				'wh_code' => $code,
				'wh_name' => isset($crm[$code]) ? $crm[$code]['name'] : '',
				'wh_type' => isset($crm[$code]) ? $crm[$code]['type'] : '',
				'wh_status' => isset($crm[$code]) ? $crm[$code]['status'] : '',
				'misa_stock_code' => $misaCode,
				'stock_name' => $map['name'],
				'updated_at' => $map['updated_at'],
				'mapped' => $hasMap,
				'on_misa' => $onMisa,
				// Chưa map / có map nhưng MISA chưa có mã kho đó → phiếu sẽ ra kho chính.
				'warning' => !$hasMap
					? 'Chưa ánh xạ sang kho trên MISA — phiếu xuất từ kho này sẽ mặc định về kho chính.'
					: ($onMisa ? '' : 'Mã kho chưa có trên MISA — hãy đồng bộ danh mục hoặc sửa mã kho.'),
			);
		}
		return array(
			'warehouses' => $list,
			'misa_stocks' => $stocks,
		);
	}

	/**
	 * Lưu map kho CRM → kho MISA.
	 *
	 * @param string $whCode mã kho CRM
	 * @param string $misaStockCode mã kho MISA
	 * @param string $stockName tên kho MISA (tuỳ chọn)
	 * @return array {success, message, ...}
	 */
	public static function saveWarehouseMap($whCode, $misaStockCode, $stockName = '') {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$whCode = trim((string) $whCode);
		$misaStockCode = trim((string) $misaStockCode);
		$stockName = trim((string) $stockName);

		if ($whCode === '') {
			return array('success' => false, 'error' => 'Thiếu mã kho CRM.');
		}
		if ($misaStockCode === '') {
			return array('success' => false, 'error' => 'Thiếu mã kho MISA.');
		}

		// Kho CRM có thật không
		$crm = self::queryOneRow(
			$adb,
			'SELECT code, name FROM vtiger_warehouse WHERE code = ? AND deleted = 0 LIMIT 1',
			array($whCode)
		);
		if (!$crm) {
			return array('success' => false, 'error' => 'Không tìm thấy kho CRM "' . $whCode . '".');
		}

		// Không cho 2 kho CRM trỏ cùng 1 mã kho MISA (sẽ làm mọi phiếu ra kho chính).
		$dup = self::queryOneRow(
			$adb,
			'SELECT wh_code FROM mk_misa_wh_map WHERE misa_stock_code = ? AND wh_code <> ? LIMIT 1',
			array($misaStockCode, $whCode)
		);
		if ($dup) {
			return array(
				'success' => false,
				'error' => 'Mã kho MISA "' . $misaStockCode . '" đang được gán cho kho CRM "' . $dup['wh_code'] . '". '
					. 'Mỗi mã kho MISA chỉ được dùng cho 1 kho CRM.',
			);
		}

		if ($stockName === '') {
			$stockName = self::plainText($crm['name']);
		}
		$now = date('Y-m-d H:i:s');
		$found = $adb->pquery('SELECT wh_code FROM mk_misa_wh_map WHERE wh_code = ? LIMIT 1', array($whCode));
		if ($found && $adb->num_rows($found) > 0) {
			$adb->pquery(
				'UPDATE mk_misa_wh_map SET misa_stock_code = ?, stock_name = ?, updated_at = ? WHERE wh_code = ?',
				array($misaStockCode, $stockName, $now, $whCode)
			);
		} else {
			$adb->pquery(
				'INSERT INTO mk_misa_wh_map (wh_code, misa_stock_code, stock_name, updated_at) VALUES (?,?,?,?)',
				array($whCode, $misaStockCode, $stockName, $now)
			);
		}
		return array(
			'success' => true,
			'message' => 'Đã lưu map kho ' . $whCode . ' → ' . $misaStockCode . '.',
			'wh_code' => $whCode,
			'misa_stock_code' => $misaStockCode,
		);
	}

	/**
	 * Xoá map kho CRM → kho MISA.
	 * @param string $whCode
	 * @return array
	 */
	public static function deleteWarehouseMap($whCode) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$whCode = trim((string) $whCode);
		if ($whCode === '') {
			return array('success' => false, 'error' => 'Thiếu mã kho CRM.');
		}
		$found = self::queryOneRow(
			$adb,
			'SELECT wh_code FROM mk_misa_wh_map WHERE wh_code = ? LIMIT 1',
			array($whCode)
		);
		if (!$found) {
			return array('success' => false, 'error' => 'Kho "' . $whCode . '" chưa có bản ghi ánh xạ.');
		}
		$adb->pquery('DELETE FROM mk_misa_wh_map WHERE wh_code = ?', array($whCode));
		return array('success' => true, 'message' => 'Đã xoá map kho ' . $whCode . '.');
	}

	/**
	 * Lấy mã kho MISA tương ứng với kho CRM.
	 * @param string $whCode mã kho CRM (WH-001)
	 * @return array mã kho MISA + tên + trạng thái
	 */
	public static function warehouseMap($whCode) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$whCode = trim((string) $whCode);
		if ($whCode === '') {
			return array('code' => '', 'name' => '', 'mapped' => false);
		}
		$row = self::queryOneRow($adb, 'SELECT * FROM mk_misa_wh_map WHERE wh_code = ? LIMIT 1', array($whCode));
		if (!$row) {
			return array('code' => '', 'name' => '', 'mapped' => false);
		}
		return array(
			'code' => trim((string) $row['misa_stock_code']),
			'name' => trim((string) $row['stock_name']),
			'mapped' => true,
		);
	}

	/**
	 * Kho xuất của đơn hàng (theo phiếu xuất kho gắn với đơn).
	 *
	 * vtiger_salesorder không lưu kho; nguồn duy nhất là phiếu xuất kho
	 * (vtiger_goodsissue.warehouse_id). Lấy phiếu mới nhất của đơn.
	 *
	 * @param int $soId
	 * @return string mã kho CRM (WH-xxx), rỗng nếu chưa có
	 */
	protected static function salesOrderWarehouseCode($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return '';
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT warehouse_id FROM vtiger_goodsissue
			 WHERE deleted = 0 AND salesorder_id = ?
			 AND warehouse_id IS NOT NULL AND warehouse_id <> \'\'
			 ORDER BY issueid DESC LIMIT 1',
			array($soId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return '';
		}
		return trim((string) $adb->query_result($res, 0, 'warehouse_id'));
	}

	/**
	 * Kho CRM (WH-xxx) → kho MISA (guid/code/name) qua bảng mk_misa_wh_map.
	 *
	 * Quan trọng: nếu không truyền kho lên MISA thì MISA tự dùng kho mặc định
	 * của công ty (kho chính) → mọi đơn xuất từ kho phụ đều hiện kho chính.
	 *
	 * @param object $api
	 * @param string $whCode
	 * @param bool $forceResync
	 * @return array guid/code/name (rỗng nếu kho chưa ánh xạ hoặc MISA chưa có)
	 */
	protected static function resolveStock($api, $whCode, $forceResync = false) {
		$empty = array('guid' => '', 'code' => '', 'name' => '');
		$whCode = trim((string) $whCode);
		if ($whCode === '') {
			return $empty;
		}
		$map = self::warehouseMap($whCode);
		try {
			require_once 'modules/Invoice/models/MisaCatalog.php';
			// Đồng bộ danh mục kho khi: chưa từng sync, cache kho rỗng (bị xoá /
			// sync hỏng) hoặc bị ép đồng bộ.
			$needSync = $forceResync
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_STOCK)
				|| Invoice_MisaCatalog::countOfType(Invoice_MisaCatalog::TYPE_STOCK) === 0;
			if ($needSync) {
				// Cache kho rỗng → buộc tải lại (mốc sync có thể còn nhưng dữ liệu đã mất).
				Invoice_MisaCatalog::sync($api, Invoice_MisaCatalog::TYPE_STOCK, true);
			}
			if (!empty($map['mapped']) && $map['code'] !== '') {
				$row = Invoice_MisaCatalog::findStock($map['code'], $map['name']);
				if ($row) {
					$code = self::plainText($row['ccode']);
					$name = self::plainText($row['cname']);
					// Mã kho trong map có thể khác mã thật trên MISA (vd: map tay
					// KHODAOTAO nhưng MISA đặt là KHONOI) → tự cập nhật lại map.
					if ($code !== '' && strcasecmp($code, $map['code']) !== 0) {
						self::updateWarehouseMapCode($whCode, $code, $name);
					}
					return array('guid' => (string) $row['cguid'], 'code' => $code, 'name' => $name);
				}
			}
			// Chưa có map (hoặc map sai) → thử tìm kho trên MISA theo tên kho trong CRM.
			$crmName = self::crmWarehouseName($whCode);
			if ($crmName !== '') {
				$row = Invoice_MisaCatalog::findStock('', $crmName);
				if ($row) {
					$code = self::plainText($row['ccode']);
					$name = self::plainText($row['cname']);
					self::updateWarehouseMapCode($whCode, $code, $name);
					return array('guid' => (string) $row['cguid'], 'code' => $code, 'name' => $name);
				}
			}
			// Vẫn chưa tìm thấy → thử tải lại danh mục kho 1 lần (MISA có thể vừa
			// thêm kho mới). Có throttle để không gọi MISA liên tục.
			if (!$forceResync) {
				self::resyncStockThrottled($api);
				$row = Invoice_MisaCatalog::findStock($map['code'], $map['name']);
				if ($row) {
					return array(
						'guid' => (string) $row['cguid'],
						'code' => self::plainText($row['ccode']),
						'name' => self::plainText($row['cname']),
					);
				}
			}
		} catch (Exception $e) {
			return $empty;
		}
		return $empty;
	}

	/**
	 * Tên kho trong CRM (vtiger_warehouse).
	 * @param string $whCode
	 * @return string
	 */
	protected static function crmWarehouseName($whCode) {
		try {
			$adb = PearDatabase::getInstance();
			$row = self::queryOneRow(
				$adb,
				'SELECT name FROM vtiger_warehouse WHERE code = ? AND deleted = 0 LIMIT 1',
				array($whCode)
			);
			return $row ? trim((string) $row['name']) : '';
		} catch (Exception $e) {
			return '';
		}
	}

	/**
	 * Cập nhật mã kho MISA thực tế cho 1 kho CRM.
	 * @param string $whCode
	 * @param string $stockCode
	 * @param string $stockName
	 */
	protected static function updateWarehouseMapCode($whCode, $stockCode, $stockName) {
		try {
			$adb = PearDatabase::getInstance();
			$now = date('Y-m-d H:i:s');
			$found = $adb->pquery('SELECT wh_code FROM mk_misa_wh_map WHERE wh_code = ? LIMIT 1', array($whCode));
			if ($found && $adb->num_rows($found) > 0) {
				$adb->pquery(
					'UPDATE mk_misa_wh_map SET misa_stock_code = ?, stock_name = ?, updated_at = ? WHERE wh_code = ?',
					array($stockCode, $stockName, $now, $whCode)
				);
				return;
			}
			// Kho CRM chưa có trong bảng map → thêm mới (tránh trùng mã kho MISA).
			$dup = $adb->pquery(
				'SELECT wh_code FROM mk_misa_wh_map WHERE misa_stock_code = ? LIMIT 1',
				array($stockCode)
			);
			if ($dup && $adb->num_rows($dup) > 0) {
				return;
			}
			$adb->pquery(
				'INSERT INTO mk_misa_wh_map (wh_code, misa_stock_code, stock_name, updated_at) VALUES (?,?,?,?)',
				array($whCode, $stockCode, $stockName, $now)
			);
		} catch (Exception $e) {
			// Bỏ qua: không ghi được map vẫn đẩy được phiếu.
		}
	}

	/**
	 * Tải lại danh mục kho khi cache đang rỗng hoặc vừa bị bổ sung kho mới
	 * trên MISA — nhưng có throttle để không gọi MISA liên tục.
	 *
	 * @param object $api
	 * @return bool đã gọi đồng bộ hay không
	 */
	protected static function resyncStockThrottled($api) {
		try {
			require_once 'modules/Invoice/models/MisaCatalog.php';
			$adb = PearDatabase::getInstance();
			$res = $adb->pquery('SELECT last_sync FROM mk_misa_catalog_sync WHERE ctype = ? LIMIT 1', array(Invoice_MisaCatalog::TYPE_STOCK));
			if ($res && $adb->num_rows($res) > 0) {
				$ts = strtotime(trim((string) $adb->query_result($res, 0, 'last_sync')));
				// Vừa tải xong mà vẫn không thấy kho → MISA thật sự không có kho đó.
				if ($ts && ($ts + self::STOCK_RETRY_AFTER) > time()) {
					return false;
				}
			}
			Invoice_MisaCatalog::sync($api, Invoice_MisaCatalog::TYPE_STOCK, true);
			return true;
		} catch (Exception $e) {
			return false;
		}
	}

	/**
	 * @param PearDatabase $adb
	 * @param string $sql
	 * @param array $params
	 * @return array|null
	 */
	protected static function queryOneRow(PearDatabase $adb, $sql, array $params) {
		$res = $adb->pquery($sql, $params);
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return $adb->query_result_rowdata($res, 0);
	}

	/**
	 * @param NkApi_Misa_Adapter $api
	 * @param Vtiger_Record_Model $soModel
	 * @return array
	 */
	public static function push($api, $soModel) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		self::ensureStatuses();

		$soId = (int) $soModel->getId();
		if ($soId <= 0) {
			return array('error' => 'Không có đơn hàng.');
		}
		$orderNo = trim((string) $soModel->get('salesorder_no'));
		if ($orderNo === '') {
			$orderNo = 'SO' . $soId;
		}

		$existing = self::findBySalesOrder($soId);
		if ($existing) {
			$issuedLabel = self::invoiceStatusOf((int) $existing['invoiceid']);
			if ($existing['status'] === 'published' || $issuedLabel === 'Đã phát hành'
				|| $issuedLabel === self::STATUS_DONE || $existing['status'] === 'approved') {
				return array(
					'error' => 'Đơn hàng này đã hoàn thành trên MISA. Vui lòng kiểm tra Trạng thái đơn hàng.',
					'invoiceid' => (int) $existing['invoiceid'],
				);
			}
		}

		$lines = self::linesFor($soId);
		if (!$lines) {
			return array('error' => 'Đơn ' . $orderNo . ' chưa có dòng hàng để gửi Đơn đặt hàng.');
		}

		$orgRefid = $existing ? $existing['org_refid'] : self::guidFrom('so-' . $soId);
		// Kho xuất của đơn (theo phiếu xuất kho). Thiếu kho → MISA tự dùng
		// kho mặc định (kho chính) → đơn từ kho phụ hiện sai kho trên AMIS.
		$whCode = self::salesOrderWarehouseCode($soId);
		$stock = self::resolveStock($api, $whCode);
		if ($stock['guid'] === '') {
			// Ghi log cảnh báo để tra được ngay vì sao đơn lại ra kho chính.
			self::logCallback('sales_stock_warning', $orgRefid, array(
				'warehouse_code' => $whCode,
				'message' => $whCode === ''
					? 'Đơn chưa có phiếu xuất kho → không truyền kho lên MISA, MISA sẽ dùng kho mặc định (kho chính).'
					: ('Kho ' . $whCode . ' chưa được ánh xạ sang kho trên MISA → MISA sẽ dùng kho mặc định (kho chính).'),
			));
		}
		$built = self::buildVoucher($api, $soModel, $lines, $orgRefid, $orderNo, false, false, $stock);
		if (!empty($built['catalog_error'])) {
			return array('error' => $built['catalog_error']);
		}
		self::logCallback('sales_request', $orgRefid, array(
			'voucher' => $built['voucher'],
			'dictionary' => $built['dictionary'],
		));
		$body = $api->saveVoucher($built['voucher'], $built['dictionary']);
		$immediateError = self::actSaveErrorText($api, $body);
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			// MISA báo trùng mã danh mục (đối tượng / vật tư đã có trên AMIS Kế toán).
			// Bước 1: đồng bộ lại danh mục từ MISA để lấy GUID thật, dựng lại phiếu rồi gửi lại.
			$built2 = self::buildVoucher($api, $soModel, $lines, $orgRefid, $orderNo, false, true, $stock);
			if (empty($built2['catalog_error'])) {
				$body = $api->saveVoucher($built2['voucher'], $built2['dictionary']);
				$immediateError = self::actSaveErrorText($api, $body);
			}
		}
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			// Bước 2: gửi lại không kèm dictionary — MISA sẽ tự map theo mã đối tượng / mã vật tư.
			$built3 = self::buildVoucher($api, $soModel, $lines, $orgRefid, $orderNo, true, false, $stock);
			if (empty($built3['catalog_error'])) {
				$body = $api->saveVoucher($built3['voucher'], array());
				$immediateError = self::actSaveErrorText($api, $body);
			}
		}
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			// Vẫn trùng → xoá cache danh mục để lần sau tải lại từ MISA (có thể kế toán vừa thêm mã).
			self::clearCatalogSync();
		}
		if ($immediateError !== '') {
			self::saveLink($soId, 0, $orgRefid, 'rejected', $immediateError, '');
			return array('error' => $immediateError);
		}

		$invoiceId = ($existing && (int) $existing['invoiceid'] > 0) ? (int) $existing['invoiceid'] : 0;
		if ($invoiceId <= 0) {
			$invoiceId = self::findInvoiceIdBySalesOrder($soId);
		}
		if ($invoiceId <= 0) {
			$invoiceId = self::createInvoice($soModel, $orderNo, self::STATUS_WAIT);
		}
		self::setInvoiceStatus($invoiceId, self::STATUS_WAIT);
		self::saveLink($soId, $invoiceId, $orgRefid, 'pending', 'Đã gửi Đơn đặt hàng sang MISA (tab Đơn đặt hàng).', '');

		$invoiceNo = self::invoiceNo($invoiceId);
		return array(
			'success' => true,
			'message' => 'Đã gửi Đơn đặt hàng ' . ($invoiceNo !== '' ? $invoiceNo : ('#' . $invoiceId))
				. ' sang MISA. Kiểm tra AMIS → Bán hàng → Đơn đặt hàng. Trạng thái CRM: Chờ kế toán.',
			'invoiceid' => $invoiceId,
			'misa_status' => self::STATUS_WAIT,
			'misa_refno' => '',
			'misa_state' => 'pending',
		);
	}

	/** @var bool Skip duplicate refreshPending work within one PHP request */
	protected static $refreshPendingRan = false;

	/**
	 * Call at most once per request (warehouse bulk load).
	 */
	public static function refreshPendingOnce($api = null) {
		if (self::$refreshPendingRan) {
			return;
		}
		self::$refreshPendingRan = true;
		self::refreshPending($api);
	}

	public static function refreshPending($api = null) {
		try {
			$adb = PearDatabase::getInstance();
			self::install($adb);
			if (!$api) {
				require_once 'modules/Vtiger/helpers/NkApiConnection.php';
				$api = NkApiConnection::adapter('misa');
			}
			if (!$api || !method_exists($api, 'prepareConnection')) {
				return;
			}
			$api->prepareConnection();
			if (!$api->isEnabled() || $api->accessCode() === '') {
				return;
			}
			$res = $adb->pquery(
				"SELECT salesorderid FROM mk_misa_voucher WHERE status IN ('pending','active') LIMIT 1",
				array()
			);
			$purchasePending = $adb->pquery(
				"SELECT receiptid FROM mk_misa_purchase WHERE status IN ('pending','active') LIMIT 1",
				array()
			);
			$hasSales = $res && $adb->num_rows($res) > 0;
			$hasPurchase = $purchasePending && $adb->num_rows($purchasePending) > 0;
			if (!$hasSales && !$hasPurchase) {
				return;
			}
			$row = NkApiConnection::getRow('misa');
			$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
			$last = isset($extra['last_status_poll']) ? (int) $extra['last_status_poll'] : 0;
			if ($last > time() - 45) {
				return;
			}
			$extra['last_status_poll'] = time();
			NkApiConnection::saveRow('misa', array('extra' => $extra), 0);

			$items = $api->fetchCallbackResults(date('Y-m-d', time() - 30 * 86400), date('Y-m-d'));
			foreach ($items as $item) {
				if (is_array($item)) {
					self::applyResult($item);
				}
			}
			self::fetchCallbackErrors($api);
		} catch (Exception $e) {
			// Danh sách hóa đơn vẫn mở được khi MISA không trả trạng thái.
		}
	}

	/**
	 * MISA lưu lại các callback không gửi được tới CRM → lấy về để xử lý bù.
	 */
	protected static function fetchCallbackErrors($api) {
		try {
			if (!$api || !method_exists($api, 'post')) {
				return;
			}
			$body = $api->post('/apir/sync/actopen/get_callback_error', array(
				'app_id' => $api->appId(),
				'from_date' => date('Y-m-d', time() - 30 * 86400),
				'to_date' => date('Y-m-d'),
				'skip' => '0',
				'take' => '100',
			), $api->accessToken(false));
			if (empty($body['Success'])) {
				return;
			}
			$data = $body['Data'];
			if (is_string($data) && method_exists($api, 'decodeData')) {
				$data = $api->decodeData($data);
			}
			if (!is_array($data)) {
				return;
			}
			foreach ($data as $item) {
				if (!is_array($item)) {
					continue;
				}
				self::logCallback('callback_error', self::refKeyFromPayload($item), $item);
				$payload = isset($item['data']) && is_array($item['data']) ? $item['data'] : $item;
				self::applyResult($payload);
			}
		} catch (Exception $e) {
			// Bỏ qua: không có lỗi callback thì vẫn dùng được.
		} catch (Error $e) {
			// ignore
		}
	}

	/**
	 * Payload callback MISA gọi vào CRM.
	 * @param array $payload
	 * @return array
	 */
	public static function applyCallback(array $payload) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		self::logCallback('callback', self::refKeyFromPayload($payload), $payload);
		require_once 'modules/Vtiger/helpers/NkApiConnection.php';
		$api = NkApiConnection::adapter('misa');
		if ($api && method_exists($api, 'prepareConnection')) {
			$api->prepareConnection();
		}
		$appId = isset($payload['app_id']) ? (string) $payload['app_id'] : '';
		if ($api && $appId !== '' && $appId !== $api->appId()) {
			return array('Success' => false, 'ErrorMessage' => 'Sai App ID.');
		}
		if (!self::signatureOk($payload, $api)) {
			return array('Success' => false, 'ErrorMessage' => 'Sai chữ ký.');
		}
		$data = isset($payload['data']) ? $payload['data'] : array();
		if (is_string($data) && $api && method_exists($api, 'decodeData')) {
			$decoded = $api->decodeData($data);
			$data = $decoded ? $decoded : $data;
		}
		if (isset($payload['org_refid']) || isset($payload['publish_status'])
			|| isset($payload['inv_no']) || isset($payload['refno_finance'])) {
			self::applyResult($payload);
		}
		if (is_array($data)) {
			self::walkResults($data);
		}
		return array('Success' => true, 'ErrorMessage' => '');
	}

	protected static function refKeyFromPayload(array $payload) {
		foreach (array('org_refid', 'org_refno', 'crm_id', 'inv_no', 'refno_finance') as $key) {
			if (!empty($payload[$key])) {
				return (string) $payload[$key];
			}
		}
		return '';
	}

	protected static function signatureOk(array $payload, $api) {
		if (empty($payload['signature']) || !$api) {
			return true;
		}
		$data = isset($payload['data']) ? $payload['data'] : '';
		if (is_array($data)) {
			$data = json_encode($data, JSON_UNESCAPED_UNICODE);
		}
		$given = strtolower(trim((string) $payload['signature']));
		$calc = hash_hmac('sha256', (string) $data, $api->appId());
		return function_exists('hash_equals') ? hash_equals($calc, $given) : ($calc === $given);
	}

	protected static function walkResults($node) {
		if (!is_array($node)) {
			return;
		}
		if (isset($node['org_refid']) || isset($node['success']) || isset($node['Success'])
			|| isset($node['publish_status']) || isset($node['inv_no']) || isset($node['refno_finance'])) {
			self::applyResult($node);
		}
		foreach ($node as $child) {
			if (is_array($child)) {
				self::walkResults($child);
			}
		}
	}

	public static function applyResult(array $item) {
		// Gộp thuộc tính của node con (sa_invoice, invoice, voucher...) vào item cha.
		$item = self::mergeNestedInvoiceProps($item);

		$orgRefid = isset($item['org_refid']) ? trim((string) $item['org_refid']) : '';
		if ($orgRefid === '' && isset($item['voucher']) && is_array($item['voucher'])) {
			foreach ($item['voucher'] as $voucher) {
				if (is_array($voucher)) {
					self::applyResult($voucher);
				}
			}
			return;
		}
		$link = null;
		if ($orgRefid !== '') {
			$link = self::findByOrgRefid($orgRefid);
		}
		if (!$link) {
			// Fallback: MISA có thể gửi org_refno / crm_id / inv_no / refno_finance thay cho org_refid.
			$link = self::findLinkByFallbackKeys($item);
			if ($link && $orgRefid === '') {
				$orgRefid = isset($link['org_refid']) ? trim((string) $link['org_refid']) : '';
			}
		}
		if (!$link) {
			if ($orgRefid !== '') {
				self::applyPurchaseResult($orgRefid, $item);
				self::applyTransferResult($orgRefid, $item);
				self::applyOutwardResult($orgRefid, $item);
			}
			if (!empty($item['publish_status']) || !empty($item['inv_no'])) {
				// Không khớp được đơn nào → ghi log để tra cứu.
				self::logCallback('unmatched', $orgRefid, $item);
			}
			return;
		}
		$errorCode = isset($item['error_code']) ? (string) $item['error_code'] : (isset($item['ErrorCode']) ? (string) $item['ErrorCode'] : '');
		$errorMessage = isset($item['error_message']) ? (string) $item['error_message'] : (isset($item['ErrorMessage']) ? (string) $item['ErrorMessage'] : '');
		$success = array_key_exists('success', $item) ? !empty($item['success']) : (array_key_exists('Success', $item) ? !empty($item['Success']) : true);

		if ($errorCode === '99' || stripos($errorMessage, 'callback') !== false) {
			return;
		}
		if (!$thisCreated = self::voucherWasCreated($item, $errorCode)) {
			if (!$success && $errorMessage !== '') {
				if (self::isDuplicateCatalogError($errorMessage)) {
					// MISA báo trùng mã danh mục (thường do callback bất đồng bộ).
					// Xoá cache danh mục để lần gửi sau nạp lại từ MISA và lấy GUID thật.
					self::clearCatalogSync();
				}
				self::mark((int) $link['salesorderid'], (int) $link['invoiceid'], $orgRefid, 'rejected', self::STATUS_NO, $errorMessage, '');
			}
			return;
		}
		$label = self::misaStatusLabel($item);
		$bucket = self::statusBucket($label);
		self::mark((int) $link['salesorderid'], (int) $link['invoiceid'], $orgRefid, $bucket, $label, $label, self::refnoFrom($item), self::invoiceRefIdFrom($item), self::invoiceNoFrom($item));
	}

	/**
	 * Gộp thuộc tính hóa đơn nằm trong node con (sa_invoice / invoice / sa_order...) vào item cha.
	 */
	protected static function mergeNestedInvoiceProps(array $item) {
		$nestedKeys = array('sa_invoice', 'invoice', 'sa_invoice_info', 'invoice_info', 'data');
		$props = array('publish_status', 'inv_no', 'is_invoice_deleted', 'is_invoice_cancel', 'refno_finance', 'org_refid', 'org_refno', 'crm_id', 'refid', 'guid');
		foreach ($nestedKeys as $nestedKey) {
			if (!isset($item[$nestedKey]) || !is_array($item[$nestedKey])) {
				continue;
			}
			$children = $item[$nestedKey];
			// Node con có thể là mảng các bản ghi (list) → lấy phần tử đầu tiên dạng mảng.
			if (isset($children[0]) && is_array($children[0])) {
				$children = $children[0];
			}
			foreach ($props as $prop) {
				if ((!isset($item[$prop]) || $item[$prop] === '' || $item[$prop] === null) && isset($children[$prop]) && $children[$prop] !== '' && $children[$prop] !== null) {
					$item[$prop] = $children[$prop];
				}
			}
			// GUID riêng của chứng từ MISA (hóa đơn) — dùng để fallback khớp lần sau.
			if (isset($children['org_refid']) && $children['org_refid'] !== '' && $children['org_refid'] !== null) {
				$item['mk_invoice_refid'] = trim((string) $children['org_refid']);
			}
		}
		return $item;
	}

	protected static function invoiceRefIdFrom(array $item) {
		if (!empty($item['mk_invoice_refid'])) {
			return trim((string) $item['mk_invoice_refid']);
		}
		foreach (array('invoice_refid', 'sa_invoice_refid', 'refid') as $key) {
			if (!empty($item[$key])) {
				return trim((string) $item[$key]);
			}
		}
		return '';
	}

	protected static function invoiceNoFrom(array $item) {
		foreach (array('inv_no', 'refno_finance') as $key) {
			if (!empty($item[$key])) {
				return trim((string) $item[$key]);
			}
		}
		return '';
	}

	/**
	 * Tìm liên kết MISA khi MISA không gửi org_refid (dùng org_refno / crm_id / inv_no / refno_finance).
	 */
	protected static function findLinkByFallbackKeys(array $item) {
		$adb = PearDatabase::getInstance();
		self::install($adb);

		$candidates = array();
		$orgRefno = isset($item['org_refno']) ? trim((string) $item['org_refno']) : '';
		if ($orgRefno !== '') {
			$candidates[] = array('org_refid', $orgRefno);
		}
		// org_refid có thể là GUID của chứng từ MISA (hóa đơn), không phải GUID đơn đặt hàng.
		if (isset($item['org_refid']) && trim((string) $item['org_refid']) !== '') {
			$candidates[] = array('misa_invoice_refid', trim((string) $item['org_refid']));
		}
		// org_refno / crm_id có thể là mã đơn hàng CRM (salesorder_no).
		foreach (array($orgRefno, isset($item['crm_id']) ? trim((string) $item['crm_id']) : '') as $orderNo) {
			if ($orderNo === '') {
				continue;
			}
			$row = self::findLinkByOrderNo($orderNo);
			if ($row) {
				return $row;
			}
		}
		$invoiceNo = isset($item['inv_no']) ? trim((string) $item['inv_no']) : '';
		if ($invoiceNo !== '') {
			$candidates[] = array('misa_invoice_no', $invoiceNo);
		}
		$refnoFinance = isset($item['refno_finance']) ? trim((string) $item['refno_finance']) : '';
		if ($refnoFinance !== '') {
			$candidates[] = array('misa_invoice_no', $refnoFinance);
		}

		foreach ($candidates as $candidate) {
			list($column, $value) = $candidate;
			if ($value === '') {
				continue;
			}
			$res = $adb->pquery('SELECT * FROM mk_misa_voucher WHERE ' . $column . ' = ? LIMIT 1', array($value));
			if ($res && $adb->num_rows($res) > 0) {
				return $adb->query_result_rowdata($res, 0);
			}
		}

		// Thử khớp theo mã đơn hàng CRM (invoice_no / salesorder_no).
		foreach (array($invoiceNo, $refnoFinance) as $orderNo) {
			if ($orderNo === '') {
				continue;
			}
			$row = self::findLinkByOrderNo($orderNo);
			if ($row) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Tìm liên kết MISA theo mã đơn hàng CRM (salesorder_no hoặc invoice_no).
	 */
	protected static function findLinkByOrderNo($orderNo) {
		$adb = PearDatabase::getInstance();
		$orderNo = trim((string) $orderNo);
		if ($orderNo === '') {
			return null;
		}
		$res = $adb->pquery(
			'SELECT v.* FROM mk_misa_voucher v
			 INNER JOIN vtiger_salesorder s ON s.salesorderid = v.salesorderid
			 WHERE s.salesorder_no = ? LIMIT 1',
			array($orderNo)
		);
		if ($res && $adb->num_rows($res) > 0) {
			return $adb->query_result_rowdata($res, 0);
		}
		$res = $adb->pquery(
			'SELECT v.* FROM mk_misa_voucher v
			 INNER JOIN vtiger_invoice i ON i.invoiceid = v.invoiceid
			 WHERE i.invoice_no = ? LIMIT 1',
			array($orderNo)
		);
		if ($res && $adb->num_rows($res) > 0) {
			return $adb->query_result_rowdata($res, 0);
		}
		return null;
	}

	protected static function voucherWasCreated(array $item, $errorCode) {
		if ($errorCode === 'IsCreatedVoucher') {
			return true;
		}
		if (!empty($item['is_created_savoucher'])) {
			return true;
		}
		if (self::refnoFrom($item) !== '') {
			return true;
		}
		if (isset($item['publish_status']) && $item['publish_status'] !== '' && $item['publish_status'] !== null && (int) $item['publish_status'] > 0) {
			return true;
		}
		return false;
	}

	protected static function misaStatusLabel(array $item) {
		if (!empty($item['is_invoice_deleted']) || !empty($item['is_invoice_cancel'])) {
			return 'Hóa đơn đã hủy';
		}
		$publish = null;
		if (isset($item['publish_status']) && $item['publish_status'] !== '' && $item['publish_status'] !== null) {
			$publish = (int) $item['publish_status'];
		}
		if ($publish === 4) {
			return 'Phát hành lỗi';
		}
		if ($publish === 3 || ($publish === null && self::refnoFrom($item) !== '' && !empty($item['inv_no']))) {
			return self::STATUS_DONE;
		}
		if ($publish === 2) {
			return 'Đang gửi';
		}
		if ($publish === 1) {
			return 'Đợi gửi';
		}
		return 'Hóa đơn mới';
	}

	protected static function statusBucket($label) {
		if ($label === 'Đã phát hành' || $label === self::STATUS_DONE) {
			return 'published';
		}
		if ($label === 'Hóa đơn đã hủy' || $label === 'Phát hành lỗi' || $label === self::STATUS_NO) {
			return 'rejected';
		}
		return 'active';
	}

	protected static function refnoFrom(array $item) {
		$finance = !empty($item['refno_finance']) ? trim((string) $item['refno_finance']) : '';
		$inv = !empty($item['inv_no']) ? trim((string) $item['inv_no']) : '';
		$parts = array();
		if ($finance !== '') {
			$parts[] = 'Số CT: ' . $finance;
		}
		if ($inv !== '' && $inv !== $finance) {
			$parts[] = 'Số HĐ: ' . $inv;
		}
		if (!$parts && !empty($item['misa_refno'])) {
			return trim((string) $item['misa_refno']);
		}
		return implode(' · ', $parts);
	}

	public static function salesViewForOrder($soId) {
		self::refreshPending();
		$row = self::findBySalesOrder((int) $soId);
		if (!$row) {
			return array('label' => '', 'refno' => '', 'updated' => '', 'state' => '', 'note' => '');
		}
		$state = isset($row['status']) ? (string) $row['status'] : '';
		$label = ($state === 'published')
			? self::STATUS_DONE
			: self::invoiceStatusOf((int) $row['invoiceid']);
		$message = isset($row['message']) ? trim((string) $row['message']) : '';
		if ($label === '' && $message !== '') {
			$label = $message;
		}
		$note = '';
		if ($state === 'rejected' && $message !== '' && $message !== $label) {
			$note = $message;
		}
		return array(
			'label' => $label,
			'refno' => isset($row['misa_refno']) ? (string) $row['misa_refno'] : '',
			'updated' => isset($row['updated_at']) ? (string) $row['updated_at'] : '',
			'state' => $state,
			'note' => $note,
		);
	}

	public static function purchaseView($receiptId) {
		self::refreshPendingOnce();
		$row = self::findPurchaseByReceipt((int) $receiptId);
		if (!$row) {
			return array('label' => '', 'refno' => '', 'state' => '', 'note' => '');
		}
		$state = isset($row['status']) ? (string) $row['status'] : '';
		$label = isset($row['message']) ? trim((string) $row['message']) : '';
		if ($state === 'published' && $label === '') {
			$label = 'Đã lập chứng từ';
		}
		if ($label === '') {
			$label = 'Chờ kế toán';
		}
		$note = '';
		if ($state === 'rejected' && $label !== '' && $label !== 'Kế toán từ chối') {
			$note = $label;
			$label = 'Kế toán từ chối';
		}
		return array(
			'label' => $label,
			'refno' => isset($row['misa_refno']) ? (string) $row['misa_refno'] : '',
			'state' => $state,
			'note' => $note,
		);
	}

	/**
	 * Phiếu xuất chuyển kho (CRM) → Chứng từ chuyển kho AMIS
	 * (voucher_type 9 = in_transfer, reftype 2032 = Xuất chuyển kho nội bộ).
	 *
	 * @param NkApi_Misa_Adapter $api
	 * @param array $issue
	 * @return array
	 */
	public static function pushStockTransfer($api, array $issue) {
		$adb = PearDatabase::getInstance();
		self::install($adb);

		$issueId = isset($issue['issueId']) ? (int) $issue['issueId'] : 0;
		$code = isset($issue['code']) ? trim((string) $issue['code']) : '';
		if ($issueId <= 0 || $code === '') {
			return array('error' => 'Không có phiếu xuất chuyển kho.');
		}
		$lines = isset($issue['lines']) && is_array($issue['lines']) ? $issue['lines'] : array();
		if (!$lines) {
			return array('error' => 'Phiếu ' . $code . ' chưa có dòng hàng để gửi chuyển kho.');
		}
		$fromWh = trim((string) (isset($issue['fromWarehouse']) ? $issue['fromWarehouse'] : ''));
		$toWh = trim((string) (isset($issue['toWarehouse']) ? $issue['toWarehouse'] : ''));
		if ($fromWh === '' || $toWh === '') {
			return array('error' => 'Phiếu ' . $code . ' thiếu kho xuất hoặc kho nhận.');
		}
		if ($fromWh === $toWh) {
			return array('error' => 'Kho xuất và kho nhận giống nhau (' . $fromWh . ').');
		}

		// Chống gửi trùng: đã lập chứng từ trên MISA thì không gửi lại.
		$existing = self::findTransferByIssue($issueId);
		$existingRef = $existing && isset($existing['misa_refno']) ? trim((string) $existing['misa_refno']) : '';
		if ($existing && ($existing['status'] === 'published' || $existingRef !== '')) {
			return array('error' => 'Phiếu này đã vào Chứng từ chuyển kho trên MISA'
				. ($existingRef !== '' ? (' (' . $existingRef . ')') : '') . '.');
		}

		$orgRefid = $existing ? $existing['org_refid'] : self::guidFrom('trf-' . $issueId);
		$built = self::buildStockTransferVoucher($api, $issue, $lines, $orgRefid);
		if (!empty($built['catalog_error'])) {
			self::saveTransferLink($issueId, $code, $orgRefid, 'rejected', $built['catalog_error'], '');
			return array('error' => $built['catalog_error']);
		}
		$voucher = $built['voucher'];
		$dictionary = $built['dictionary'];
		// Ghi log payload đầy đủ để tra lỗi khi MISA từ chối.
		self::logCallback('transfer_request', $orgRefid, array(
			'voucher' => $voucher,
			'dictionary' => $dictionary,
		));
		$body = $api->saveVoucher($voucher, $dictionary);
		self::logCallback('transfer_response', $orgRefid, $body);
		$immediateError = self::actSaveErrorText($api, $body);
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			// MISA báo trùng mã danh mục → đồng bộ lại danh mục rồi gửi lại.
			$built2 = self::buildStockTransferVoucher($api, $issue, $lines, $orgRefid, false, true);
			if (empty($built2['catalog_error'])) {
				$body = $api->saveVoucher($built2['voucher'], $built2['dictionary']);
				$immediateError = self::actSaveErrorText($api, $body);
			}
		}
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			// Gửi lại không kèm dictionary → MISA tự map theo mã kho / mã vật tư.
			$built3 = self::buildStockTransferVoucher($api, $issue, $lines, $orgRefid, true);
			if (empty($built3['catalog_error'])) {
				$body = $api->saveVoucher($built3['voucher'], array());
				$immediateError = self::actSaveErrorText($api, $body);
			}
		}
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			self::clearCatalogSync();
		}
		if ($immediateError !== '') {
			self::saveTransferLink($issueId, $code, $orgRefid, 'rejected', $immediateError, '');
			return array('error' => $immediateError);
		}
		self::saveTransferLink($issueId, $code, $orgRefid, 'pending', 'Chờ kế toán', '');
		return array(
			'success' => true,
			'message' => 'Đã gửi phiếu ' . $code . ' sang MISA thành Chứng từ chuyển kho.'
				. ' Xem AMIS → Kho → Chuyển kho. Trạng thái CRM: Chờ kế toán.',
			'misa_status' => 'Chờ kế toán',
			'misa_refno' => '',
			'misa_state' => 'pending',
		);
	}

	/**
	 * Dựng voucher Chuyển kho (voucher_type 9) từ phiếu xuất chuyển kho CRM.
	 *
	 * @param object $api
	 * @param array $issue
	 * @param array $lines
	 * @param string $orgRefid
	 * @param bool $skipDictionary
	 * @param bool $forceResync
	 * @return array
	 */
	protected static function buildStockTransferVoucher($api, array $issue, array $lines, $orgRefid, $skipDictionary = false, $forceResync = false) {
		require_once 'modules/Invoice/models/MisaCatalog.php';
		$issueId = isset($issue['issueId']) ? (int) $issue['issueId'] : 0;
		$code = isset($issue['code']) ? trim((string) $issue['code']) : '';
		$fromWh = trim((string) (isset($issue['fromWarehouse']) ? $issue['fromWarehouse'] : ''));
		$toWh = trim((string) (isset($issue['toWarehouse']) ? $issue['toWarehouse'] : ''));
		$refNo = isset($issue['soRef']) ? trim((string) $issue['soRef']) : '';
		$notes = isset($issue['notes']) ? trim((string) $issue['notes']) : '';
		$today = date('Y-m-d');
		$now = date('Y-m-d\TH:i:s.000P');
		$refDate = !empty($issue['createdAt']) ? substr((string) $issue['createdAt'], 0, 10) : $today;

		// Đồng bộ danh mục MISA (đối tượng / vật tư / đơn vị tính / kho).
		$catalog = self::resolveTransferCatalog($api, $fromWh, $toWh, $lines, $forceResync);
		if (!empty($catalog['error'])) {
			return array('catalog_error' => $catalog['error']);
		}

		$fromStock = $catalog['from_stock'];
		$toStock = $catalog['to_stock'];
		$receiver = $catalog['receiver'];
		$branch = $catalog['branch'];

		$dictionary = array();
		// Đối tượng nhận (Phòng Đào Tạo) — chỉ tạo mới khi MISA chưa có.
		if (!$skipDictionary && empty($receiver) && !empty($catalog['synced'])) {
			$receiverGuid = self::guidFrom('misa-object-' . self::TRANSFER_RECEIVER_CODE);
			$dictionary[] = array(
				'dictionary_type' => 1,
				'account_object_id' => $receiverGuid,
				'account_object_type' => 0,
				'is_customer' => true,
				'is_vendor' => false,
				'is_employee' => false,
				'inactive' => false,
				'account_object_code' => self::TRANSFER_RECEIVER_CODE,
				'account_object_name' => self::TRANSFER_RECEIVER_NAME,
				'country' => 'Việt Nam',
			);
		}

		$seq = 0;
		$details = array();
		foreach ($lines as $line) {
			$seq++;
			$qty = isset($line['qty']) ? (float) $line['qty'] : 0;
			if ($qty <= 0) {
				continue;
			}
			$sku = self::plainText(isset($line['sku']) ? $line['sku'] : '');
			$name = self::plainText(isset($line['name']) ? $line['name'] : '');
			if ($sku === '' || $sku === '—') {
				$sku = 'SP-' . $seq;
			}
			if ($name === '' || $name === '—') {
				$name = $sku;
			}
			$unit = self::plainText(isset($line['unit']) ? $line['unit'] : '');
			if ($unit === '') {
				$unit = 'Cái';
			}
			$lot = self::plainText(isset($line['lot']) ? $line['lot'] : '');

			$itemRow = isset($catalog['items'][$sku]) ? $catalog['items'][$sku] : null;
			if (!$itemRow) {
				return array('catalog_error' => 'Dòng ' . $seq . ': không tìm thấy vật tư "'
					. $sku . '"' . ($name !== '' ? (' (' . $name . ')') : '') . ' trong danh mục MISA.');
			}
			$itemId = (string) $itemRow['cguid'];
			$itemCode = self::plainText($itemRow['ccode']);
			$itemName = self::plainText($itemRow['cname']);
			if ($itemName === '') {
				$itemName = $name;
			}
			$unitRow = isset($catalog['units'][$unit]) ? $catalog['units'][$unit] : null;
			$unitId = $unitRow ? (string) $unitRow['cguid'] : '';
			if ($unitId === '' && trim((string) $itemRow['cunit']) !== '') {
				$unitId = (string) $itemRow['cunit'];
				if (trim((string) $itemRow['cuname']) !== '') {
					$unit = self::plainText($itemRow['cuname']);
				}
			}

			$detailId = self::guidFrom('trf-line-' . $issueId . '-' . $seq);
			$detail = array(
				'ref_detail_id' => $detailId,
				'refid' => $orgRefid,
				'sort_order' => $seq,
				'quantity' => $qty,
				'main_quantity' => $qty,
				'main_convert_rate' => 1,
				'description' => $itemName,
				'inventory_item_id' => $itemId,
				'inventory_item_code' => $itemCode,
				'inventory_item_name' => $itemName,
				'inventory_item_type' => 0,
				'unit_name' => $unit,
				'main_unit_name' => $unit,
				// Kho xuất / kho nhập (MISA: from_stock_id = từ kho, to_stock_id = đến kho).
				'stock_id' => $fromStock['guid'],
				'stock_code' => $fromStock['code'],
				'stock_name' => $fromStock['name'],
				'from_stock_id' => $fromStock['guid'],
				'from_stock_code' => $fromStock['code'],
				'from_stock_name' => $fromStock['name'],
				'to_stock_id' => $toStock['guid'],
				'to_stock_code' => $toStock['code'],
				'to_stock_name' => $toStock['name'],
				'exchange_rate_operator' => '*',
				'is_description' => false,
				'is_promotion' => false,
				'state' => 0,
			);
			// TK Nợ / TK Có (mặc định theo phiếu chuyển kho nội bộ: 153 → 156).
			if (self::TRANSFER_DEBIT_ACCOUNT !== '') {
				$detail['debit_account'] = self::TRANSFER_DEBIT_ACCOUNT;
			}
			if (self::TRANSFER_CREDIT_ACCOUNT !== '') {
				$detail['credit_account'] = self::TRANSFER_CREDIT_ACCOUNT;
			}
			if ($unitId !== '') {
				$detail['unit_id'] = $unitId;
				$detail['main_unit_id'] = $unitId;
			}
			if ($lot !== '') {
				$detail['lot_no'] = $lot;
			}
			$details[] = $detail;
		}
		if (!$details) {
			return array('catalog_error' => 'Phiếu ' . $code . ' không có dòng hàng hợp lệ để gửi.');
		}

		$memoBits = array('Chuyển kho từ CRM');
		if ($refNo !== '') {
			$memoBits[] = 'Tham chiếu ' . $refNo;
		}
		$memoBits[] = 'Phiếu ' . $code;
		if ($notes !== '') {
			$memoBits[] = $notes;
		}

		$voucher = array(
			'voucher_type' => self::TRANSFER_VOUCHER_TYPE,
			'org_refid' => $orgRefid,
			'org_refno' => $code,
			'org_reftype' => self::TRANSFER_REFTYPE,
			'org_reftype_name' => 'Chuyển kho',
			'reftype' => self::TRANSFER_REFTYPE,
			'reftype_name' => 'Xuất chuyển kho nội bộ',
			'refid' => $orgRefid,
			'refdate' => $refDate,
			'posted_date' => $refDate,
			'journal_memo' => implode(' · ', $memoBits),
			'status' => 1,
			'created_date' => $now,
			'modified_date' => $now,
			'detail' => $details,
		);
		if (!empty($receiver)) {
			$voucher['account_object_id'] = $receiver['guid'];
			$voucher['account_object_name'] = $receiver['name'];
		} elseif (!$skipDictionary && !empty($catalog['synced'])) {
			$voucher['account_object_id'] = self::guidFrom('misa-object-' . self::TRANSFER_RECEIVER_CODE);
			$voucher['account_object_name'] = self::TRANSFER_RECEIVER_NAME;
		}
		if (!empty($branch)) {
			$voucher['branch_id'] = $branch;
		}
		// Kho xuất / kho nhận ở cấp chứng từ: MISA đọc kho từ đầu chứng từ,
		// thiếu thì mặc định về kho chính (kể cả khi đã gửi ở cấp dòng chi tiết).
		$voucher['from_stock_id'] = $fromStock['guid'];
		$voucher['from_stock_code'] = $fromStock['code'];
		$voucher['from_stock_name'] = $fromStock['name'];
		$voucher['to_stock_id'] = $toStock['guid'];
		$voucher['to_stock_code'] = $toStock['code'];
		$voucher['to_stock_name'] = $toStock['name'];
		// Đơn giá vốn / thành tiền để MISA tự tính theo giá vốn kho xuất
		// (gửi 0 sẽ làm phiếu lên sai giá trị).

		$result = array('voucher' => $voucher, 'dictionary' => $dictionary);
		if (empty($catalog['synced'])) {
			$result['catalog_error'] = 'Chưa đồng bộ được danh mục MISA (kho, vật tư, đơn vị tính). '
				. 'Vui lòng kiểm tra kết nối MISA rồi thử lại.';
		}
		return $result;
	}

	/**
	 * Tra danh mục MISA cho phiếu chuyển kho: kho xuất, kho nhận, đơn vị nhận,
	 * vật tư và đơn vị tính.
	 *
	 * @param object $api
	 * @param string $fromWh mã kho CRM xuất
	 * @param string $toWh mã kho CRM nhận
	 * @param array $lines
	 * @param bool $forceResync
	 * @return array
	 */
	protected static function resolveTransferCatalog($api, $fromWh, $toWh, array $lines, $forceResync = false) {
		require_once 'modules/Invoice/models/MisaCatalog.php';
		$out = array(
			'from_stock' => array('guid' => '', 'code' => '', 'name' => ''),
			'to_stock' => array('guid' => '', 'code' => '', 'name' => ''),
			'receiver' => null,
			'items' => array(),
			'units' => array(),
			'branch' => '',
			'synced' => false,
			'error' => '',
		);
		try {
			Invoice_MisaCatalog::install();
			// Đồng bộ lại khi: chưa từng sync, cache danh mục rỗng (bị xoá / sync
			// hỏng nhưng mốc sync vẫn còn) hoặc bị ép đồng bộ.
			$needSync = $forceResync
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_STOCK)
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_ITEM)
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_OBJECT)
				|| Invoice_MisaCatalog::countOfType(Invoice_MisaCatalog::TYPE_STOCK) === 0
				|| Invoice_MisaCatalog::countOfType(Invoice_MisaCatalog::TYPE_ITEM) === 0;
			if ($needSync) {
				// Cache danh mục rỗng → buộc tải lại (mốc sync có thể còn nhưng dữ liệu đã mất).
				Invoice_MisaCatalog::syncAll($api, true);
			}
			$out['synced'] = Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_STOCK)
				&& Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_ITEM);

			// Kho xuất / kho nhận: dùng map kho CRM → mã kho MISA.
			$fromMap = self::warehouseMap($fromWh);
			if (empty($fromMap['mapped']) || $fromMap['code'] === '') {
				$out['error'] = 'Kho xuất ' . $fromWh . ' chưa được ánh xạ sang kho trên MISA. '
					. 'Vui lòng khai báo mã kho MISA tương ứng (bảng mk_misa_wh_map).';
				return $out;
			}
			$toMap = self::warehouseMap($toWh);
			if (empty($toMap['mapped']) || $toMap['code'] === '') {
				$out['error'] = 'Kho nhận ' . $toWh . ' chưa được ánh xạ sang kho trên MISA. '
					. 'Vui lòng khai báo mã kho MISA tương ứng (bảng mk_misa_wh_map).';
				return $out;
			}
			$fromRow = Invoice_MisaCatalog::findStock($fromMap['code'], $fromMap['name']);
			$toRow = $fromRow ? Invoice_MisaCatalog::findStock($toMap['code'], $toMap['name']) : null;
			if (!$fromRow || !$toRow) {
				// Chưa thấy kho trong cache → thử tải lại danh mục kho 1 lần
				// (MISA có thể vừa thêm kho mới).
				self::resyncStockThrottled($api);
				$fromRow = Invoice_MisaCatalog::findStock($fromMap['code'], $fromMap['name']);
				$toRow = $fromRow ? Invoice_MisaCatalog::findStock($toMap['code'], $toMap['name']) : null;
			}
			if (!$fromRow) {
				$out['error'] = 'Không tìm thấy kho "' . $fromMap['code'] . '" trong danh mục kho MISA.';
				return $out;
			}
			if (!$toRow) {
				$out['error'] = 'Không tìm thấy kho "' . $toMap['code'] . '" trong danh mục kho MISA.';
				return $out;
			}
			$out['from_stock'] = array(
				'guid' => (string) $fromRow['cguid'],
				'code' => self::plainText($fromRow['ccode']),
				'name' => self::plainText($fromRow['cname']),
			);
			$out['to_stock'] = array(
				'guid' => (string) $toRow['cguid'],
				'code' => self::plainText($toRow['ccode']),
				'name' => self::plainText($toRow['cname']),
			);

			// Đơn vị nhận (mặc định Phòng Đào Tạo).
			$receiverRow = Invoice_MisaCatalog::find(
				Invoice_MisaCatalog::TYPE_OBJECT,
				self::TRANSFER_RECEIVER_CODE,
				self::TRANSFER_RECEIVER_NAME,
				''
			);
			if ($receiverRow) {
				$out['receiver'] = array(
					'guid' => (string) $receiverRow['cguid'],
					'code' => self::plainText($receiverRow['ccode']),
					'name' => self::plainText($receiverRow['cname']),
				);
			}

			foreach ($lines as $line) {
				$code = self::plainText(isset($line['sku']) ? $line['sku'] : '');
				if ($code !== '' && !isset($out['items'][$code])) {
					$row = Invoice_MisaCatalog::findItem($code, self::plainText(isset($line['name']) ? $line['name'] : ''));
					if ($row) {
						$out['items'][$code] = $row;
					}
				}
				$unitName = self::plainText(isset($line['unit']) ? $line['unit'] : '');
				if ($unitName !== '' && !isset($out['units'][$unitName])) {
					$unitRow = Invoice_MisaCatalog::findUnit($unitName);
					if ($unitRow) {
						$out['units'][$unitName] = $unitRow;
					}
				}
			}
			$branchRow = Invoice_MisaCatalog::defaultBranch();
			$out['branch'] = $branchRow ? (string) $branchRow['cguid'] : '';
		} catch (Exception $e) {
			$out['error'] = 'Lỗi tra danh mục MISA: ' . $e->getMessage();
			return $out;
		}
		return $out;
	}

	/**
	 * Phiếu xuất nội bộ / xuất huỷ (CRM) → Xuất kho AMIS
	 * (voucher_type 8 = in_outward, reftype 2022 = Xuất kho khác).
	 *
	 * @param NkApi_Misa_Adapter $api
	 * @param array $issue
	 * @return array
	 */
	public static function pushGoodsOutward($api, array $issue) {
		$adb = PearDatabase::getInstance();
		self::install($adb);

		$issueId = isset($issue['issueId']) ? (int) $issue['issueId'] : 0;
		$code = isset($issue['code']) ? trim((string) $issue['code']) : '';
		$outboundType = isset($issue['outboundType']) ? trim((string) $issue['outboundType']) : '';
		if ($issueId <= 0 || $code === '') {
			return array('error' => 'Không có phiếu xuất kho.');
		}
		if ($outboundType !== 'internal' && $outboundType !== 'scrap') {
			return array('error' => 'Phiếu ' . $code . ' không phải xuất nội bộ / xuất huỷ.');
		}
		$lines = isset($issue['lines']) && is_array($issue['lines']) ? $issue['lines'] : array();
		if (!$lines) {
			return array('error' => 'Phiếu ' . $code . ' chưa có dòng hàng để gửi xuất kho.');
		}
		$fromWh = trim((string) (isset($issue['fromWarehouse']) ? $issue['fromWarehouse'] : ''));
		if ($fromWh === '') {
			return array('error' => 'Phiếu ' . $code . ' thiếu kho xuất.');
		}

		$existing = self::findOutwardByIssue($issueId);
		$existingRef = $existing && isset($existing['misa_refno']) ? trim((string) $existing['misa_refno']) : '';
		$existingStatus = $existing && isset($existing['status']) ? (string) $existing['status'] : '';
		if ($existing && ($existingStatus === 'published' || $existingRef !== '')) {
			return array('error' => 'Phiếu này đã vào Xuất kho trên MISA'
				. ($existingRef !== '' ? (' (' . $existingRef . ')') : '') . '.');
		}
		// Đã gửi (MISA đã nhận, đang chờ kế toán) → không gửi lại để tránh
		// tạo trùng chứng từ. Chỉ cho gửi lại khi MISA đã từ chối.
		if ($existing && $existingStatus === 'pending') {
			return array('error' => 'Phiếu này đã được gửi sang MISA và đang chờ kế toán. '
				. 'Vui lòng không gửi lại để tránh tạo trùng chứng từ.');
		}

		$orgRefid = $existing ? $existing['org_refid'] : self::guidFrom('ow-' . $issueId);
		$built = self::buildGoodsOutwardVoucher($api, $issue, $lines, $orgRefid);
		if (!empty($built['catalog_error'])) {
			self::saveOutwardLink($issueId, $code, $orgRefid, 'rejected', $built['catalog_error'], '');
			return array('error' => $built['catalog_error']);
		}
		$voucher = $built['voucher'];
		$dictionary = $built['dictionary'];
		self::logCallback('outward_request', $orgRefid, array(
			'voucher' => $voucher,
			'dictionary' => $dictionary,
		));
		$body = $api->saveVoucher($voucher, $dictionary);
		self::logCallback('outward_response', $orgRefid, $body);
		$immediateError = self::actSaveErrorText($api, $body);
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			$built2 = self::buildGoodsOutwardVoucher($api, $issue, $lines, $orgRefid, false, true);
			if (empty($built2['catalog_error'])) {
				$body = $api->saveVoucher($built2['voucher'], $built2['dictionary']);
				$immediateError = self::actSaveErrorText($api, $body);
			}
		}
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			$built3 = self::buildGoodsOutwardVoucher($api, $issue, $lines, $orgRefid, true);
			if (empty($built3['catalog_error'])) {
				$body = $api->saveVoucher($built3['voucher'], array());
				$immediateError = self::actSaveErrorText($api, $body);
			}
		}
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			self::clearCatalogSync();
		}
		if ($immediateError !== '') {
			self::saveOutwardLink($issueId, $code, $orgRefid, 'rejected', $immediateError, '');
			return array('error' => $immediateError);
		}
		$typeLabel = $outboundType === 'scrap' ? 'Xuất huỷ' : 'Xuất nội bộ';
		self::saveOutwardLink($issueId, $code, $orgRefid, 'pending', 'Chờ kế toán', '');
		return array(
			'success' => true,
			'message' => 'Đã gửi phiếu ' . $code . ' (' . $typeLabel . ') sang MISA thành Xuất kho.'
				. ' Xem AMIS → Kho → Xuất kho. Trạng thái CRM: Chờ kế toán.',
			'misa_status' => 'Chờ kế toán',
			'misa_refno' => '',
			'misa_state' => 'pending',
		);
	}

	/**
	 * Dựng voucher Xuất kho (voucher_type 8) từ phiếu xuất nội bộ / xuất huỷ CRM.
	 *
	 * @param object $api
	 * @param array $issue
	 * @param array $lines
	 * @param string $orgRefid
	 * @param bool $skipDictionary
	 * @param bool $forceResync
	 * @return array
	 */
	protected static function buildGoodsOutwardVoucher($api, array $issue, array $lines, $orgRefid, $skipDictionary = false, $forceResync = false) {
		require_once 'modules/Invoice/models/MisaCatalog.php';
		$issueId = isset($issue['issueId']) ? (int) $issue['issueId'] : 0;
		$code = isset($issue['code']) ? trim((string) $issue['code']) : '';
		$fromWh = trim((string) (isset($issue['fromWarehouse']) ? $issue['fromWarehouse'] : ''));
		$outboundType = isset($issue['outboundType']) ? trim((string) $issue['outboundType']) : 'internal';
		$customer = isset($issue['customer']) ? self::plainText($issue['customer']) : '';
		$refNo = isset($issue['soRef']) ? trim((string) $issue['soRef']) : '';
		$notes = isset($issue['notes']) ? trim((string) $issue['notes']) : '';
		$exportTypeLabel = isset($issue['exportTypeLabel']) ? trim((string) $issue['exportTypeLabel']) : '';
		$today = date('Y-m-d');
		$now = date('Y-m-d\TH:i:s.000P');
		$refDate = !empty($issue['createdAt']) ? substr((string) $issue['createdAt'], 0, 10) : $today;

		$catalog = self::resolveOutwardCatalog($api, $fromWh, $lines, $forceResync);
		if (!empty($catalog['error'])) {
			return array('catalog_error' => $catalog['error']);
		}
		$stock = $catalog['stock'];
		$branch = $catalog['branch'];
		$dictionary = array();

		$seq = 0;
		$details = array();
		foreach ($lines as $line) {
			$seq++;
			$qty = isset($line['qty']) ? (float) $line['qty'] : 0;
			if ($qty <= 0) {
				continue;
			}
			$sku = self::plainText(isset($line['sku']) ? $line['sku'] : '');
			$name = self::plainText(isset($line['name']) ? $line['name'] : '');
			if ($sku === '' || $sku === '—') {
				$sku = 'SP-' . $seq;
			}
			if ($name === '' || $name === '—') {
				$name = $sku;
			}
			$unit = self::plainText(isset($line['unit']) ? $line['unit'] : '');
			if ($unit === '') {
				$unit = 'Cái';
			}
			$lot = self::plainText(isset($line['lot']) ? $line['lot'] : '');

			$itemRow = isset($catalog['items'][$sku]) ? $catalog['items'][$sku] : null;
			if (!$itemRow) {
				return array('catalog_error' => 'Dòng ' . $seq . ': không tìm thấy vật tư "'
					. $sku . '"' . ($name !== '' ? (' (' . $name . ')') : '') . ' trong danh mục MISA.');
			}
			$itemId = (string) $itemRow['cguid'];
			$itemCode = self::plainText($itemRow['ccode']);
			$itemName = self::plainText($itemRow['cname']);
			if ($itemName === '') {
				$itemName = $name;
			}
			$unitRow = isset($catalog['units'][$unit]) ? $catalog['units'][$unit] : null;
			$unitId = $unitRow ? (string) $unitRow['cguid'] : '';
			if ($unitId === '' && trim((string) $itemRow['cunit']) !== '') {
				$unitId = (string) $itemRow['cunit'];
				if (trim((string) $itemRow['cuname']) !== '') {
					$unit = self::plainText($itemRow['cuname']);
				}
			}

			$detailId = self::guidFrom('ow-line-' . $issueId . '-' . $seq);
			$detail = array(
				'ref_detail_id' => $detailId,
				'refid' => $orgRefid,
				'sort_order' => $seq,
				'quantity' => $qty,
				'main_quantity' => $qty,
				'main_convert_rate' => 1,
				'description' => $itemName,
				'inventory_item_id' => $itemId,
				'inventory_item_code' => $itemCode,
				'inventory_item_name' => $itemName,
				'inventory_item_type' => 0,
				'unit_name' => $unit,
				'main_unit_name' => $unit,
				'stock_id' => $stock['guid'],
				'stock_code' => $stock['code'],
				'stock_name' => $stock['name'],
				'debit_account' => self::OUTWARD_DEBIT_ACCOUNT,
				'credit_account' => self::OUTWARD_CREDIT_ACCOUNT,
				'exchange_rate_operator' => '*',
				'is_description' => false,
				'is_promotion' => false,
				'state' => 0,
			);
			if ($unitId !== '') {
				$detail['unit_id'] = $unitId;
				$detail['main_unit_id'] = $unitId;
			}
			if ($lot !== '') {
				$detail['lot_no'] = $lot;
			}
			$details[] = $detail;
		}
		if (!$details) {
			return array('catalog_error' => 'Phiếu ' . $code . ' không có dòng hàng hợp lệ để gửi.');
		}

		$typeLabel = $outboundType === 'scrap' ? 'Xuất huỷ' : 'Xuất nội bộ';
		$memoBits = array($typeLabel . ' từ CRM');
		if ($customer !== '') {
			$memoBits[] = $customer;
		}
		if ($exportTypeLabel !== '') {
			$memoBits[] = $exportTypeLabel;
		}
		if ($refNo !== '') {
			$memoBits[] = 'Tham chiếu ' . $refNo;
		}
		$memoBits[] = 'Phiếu ' . $code;
		if ($notes !== '') {
			$memoBits[] = $notes;
		}

		$voucher = array(
			'voucher_type' => self::OUTWARD_VOUCHER_TYPE,
			'org_refid' => $orgRefid,
			'org_refno' => $code,
			'org_reftype' => self::OUTWARD_REFTYPE,
			'org_reftype_name' => self::OUTWARD_REFTYPE_NAME,
			'reftype' => self::OUTWARD_REFTYPE,
			'reftype_name' => self::OUTWARD_REFTYPE_NAME,
			'refid' => $orgRefid,
			'refdate' => $refDate,
			'posted_date' => $refDate,
			'journal_memo' => implode(' · ', $memoBits),
			'is_sale_with_outward' => false,
			'status' => 1,
			'created_date' => $now,
			'modified_date' => $now,
			'detail' => $details,
		);
		if (!empty($branch)) {
			$voucher['branch_id'] = $branch;
		}
		// Kho xuất ở cấp chứng từ + từng dòng — thiếu thì MISA mặc định kho chính.
		$voucher['stock_id'] = $stock['guid'];
		$voucher['stock_code'] = $stock['code'];
		$voucher['stock_name'] = $stock['name'];

		$result = array('voucher' => $voucher, 'dictionary' => $dictionary);
		if (empty($catalog['synced'])) {
			$result['catalog_error'] = 'Chưa đồng bộ được danh mục MISA (kho, vật tư, đơn vị tính). '
				. 'Vui lòng kiểm tra kết nối MISA rồi thử lại.';
		}
		return $result;
	}

	/**
	 * Tra danh mục MISA cho phiếu xuất kho: 1 kho xuất + vật tư + ĐVT.
	 *
	 * @param object $api
	 * @param string $fromWh
	 * @param array $lines
	 * @param bool $forceResync
	 * @return array
	 */
	protected static function resolveOutwardCatalog($api, $fromWh, array $lines, $forceResync = false) {
		require_once 'modules/Invoice/models/MisaCatalog.php';
		$out = array(
			'stock' => array('guid' => '', 'code' => '', 'name' => ''),
			'items' => array(),
			'units' => array(),
			'branch' => '',
			'synced' => false,
			'error' => '',
		);
		try {
			Invoice_MisaCatalog::install();
			$needSync = $forceResync
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_STOCK)
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_ITEM)
				|| Invoice_MisaCatalog::countOfType(Invoice_MisaCatalog::TYPE_STOCK) === 0
				|| Invoice_MisaCatalog::countOfType(Invoice_MisaCatalog::TYPE_ITEM) === 0;
			if ($needSync) {
				Invoice_MisaCatalog::syncAll($api, true);
			}
			$out['synced'] = Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_STOCK)
				&& Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_ITEM);

			$stock = self::resolveStock($api, $fromWh, $forceResync);
			if ($stock['guid'] === '' || $stock['code'] === '') {
				$map = self::warehouseMap($fromWh);
				$hint = !empty($map['mapped']) && $map['code'] !== ''
					? ('map MISA "' . $map['code'] . '"')
					: 'chưa ánh xạ mk_misa_wh_map';
				$out['error'] = 'Kho xuất ' . $fromWh . ' (' . $hint . ') không tìm thấy trên MISA. '
					. 'Vui lòng kiểm tra map kho CRM → mã kho MISA.';
				return $out;
			}
			$out['stock'] = $stock;

			foreach ($lines as $line) {
				$code = self::plainText(isset($line['sku']) ? $line['sku'] : '');
				if ($code !== '' && !isset($out['items'][$code])) {
					$row = Invoice_MisaCatalog::findItem($code, self::plainText(isset($line['name']) ? $line['name'] : ''));
					if ($row) {
						$out['items'][$code] = $row;
					}
				}
				$unitName = self::plainText(isset($line['unit']) ? $line['unit'] : '');
				if ($unitName !== '' && !isset($out['units'][$unitName])) {
					$unitRow = Invoice_MisaCatalog::findUnit($unitName);
					if ($unitRow) {
						$out['units'][$unitName] = $unitRow;
					}
				}
			}
			$branchRow = Invoice_MisaCatalog::defaultBranch();
			$out['branch'] = $branchRow ? (string) $branchRow['cguid'] : '';
		} catch (Exception $e) {
			$out['error'] = 'Lỗi tra danh mục MISA: ' . $e->getMessage();
			return $out;
		}
		return $out;
	}

	/**
	 * Phiếu nhập hàng → Đơn mua hàng AMIS (voucher_type 21, reftype 301).
	 * @param NkApi_Misa_Adapter $api
	 * @param array $receipt
	 * @return array
	 */
	public static function pushGoodsReceipt($api, array $receipt) {
		$receiptId = isset($receipt['receiptId']) ? (int) $receipt['receiptId'] : 0;
		$code = isset($receipt['code']) ? trim((string) $receipt['code']) : '';
		if ($receiptId <= 0 || $code === '') {
			return array('error' => 'Không có phiếu nhập.');
		}
		$lines = isset($receipt['lines']) && is_array($receipt['lines']) ? $receipt['lines'] : array();
		if (!$lines) {
			return array('error' => 'Phiếu ' . $code . ' chưa có dòng hàng để gửi Đơn mua hàng.');
		}
		$vendorName = self::plainText(isset($receipt['supplier']) ? $receipt['supplier'] : '');
		if ($vendorName === '') {
			return array('error' => 'Phiếu ' . $code . ' chưa có nhà cung cấp.');
		}
		$existing = self::findPurchaseByReceipt($receiptId);
		$existingRef = $existing && isset($existing['misa_refno']) ? trim((string) $existing['misa_refno']) : '';
		if ($existing && ($existing['status'] === 'published' || $existingRef !== '')) {
			return array('error' => 'Phiếu này đã vào Đơn mua hàng trên MISA' . ($existingRef !== '' ? (' (' . $existingRef . ')') : '') . '.');
		}

		$orgRefid = $existing ? $existing['org_refid'] : self::guidFrom('gr-' . $receiptId);
		// Kho nhập của phiếu: nếu không truyền kho, MISA sẽ dùng kho mặc định (kho chính).
		$whCode = isset($receipt['warehouse']) ? trim((string) $receipt['warehouse']) : '';
		$stock = self::resolveStock($api, $whCode);
		if ($stock['guid'] === '') {
			self::logCallback('purchase_stock_warning', $orgRefid, array(
				'warehouse_code' => $whCode,
				'message' => $whCode === ''
					? 'Phiếu nhập chưa gắn kho → không truyền kho lên MISA, MISA sẽ dùng kho mặc định (kho chính).'
					: ('Kho ' . $whCode . ' chưa được ánh xạ sang kho trên MISA → MISA sẽ dùng kho mặc định (kho chính).'),
			));
		}
		$built = self::buildPurchaseVoucher($api, $receipt, $lines, $orgRefid, false, false, $stock);
		if (!empty($built['catalog_error'])) {
			self::savePurchaseLink($receiptId, $code, $orgRefid, 'rejected', $built['catalog_error'], '');
			return array('error' => $built['catalog_error']);
		}
		$voucher = $built['voucher'];
		$dictionary = $built['dictionary'];
		$body = $api->saveVoucher($voucher, $dictionary);
		$immediateError = self::actSaveErrorText($api, $body);
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			// MISA báo trùng mã danh mục → đồng bộ lại danh mục, dựng lại phiếu rồi gửi lại.
			$built2 = self::buildPurchaseVoucher($api, $receipt, $lines, $orgRefid, false, true, $stock);
			if (empty($built2['catalog_error'])) {
				$body = $api->saveVoucher($built2['voucher'], $built2['dictionary']);
				$immediateError = self::actSaveErrorText($api, $body);
			}
		}
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			// Gửi lại không kèm dictionary → MISA tự map theo mã đối tượng / mã vật tư.
			$built3 = self::buildPurchaseVoucher($api, $receipt, $lines, $orgRefid, true, false, $stock);
			if (empty($built3['catalog_error'])) {
				$body = $api->saveVoucher($built3['voucher'], array());
				$immediateError = self::actSaveErrorText($api, $body);
			}
		}
		if ($immediateError !== '' && self::isDuplicateCatalogError($immediateError)) {
			// Vẫn trùng → xoá cache danh mục để lần sau tải lại từ MISA (có thể kế toán vừa thêm mã).
			self::clearCatalogSync();
		}
		if ($immediateError !== '') {
			self::savePurchaseLink($receiptId, $code, $orgRefid, 'rejected', $immediateError, '');
			return array('error' => $immediateError);
		}
		self::savePurchaseLink($receiptId, $code, $orgRefid, 'pending', 'Chờ kế toán', '');
		return array(
			'success' => true,
			'message' => 'Đã gửi phiếu ' . $code . ' sang MISA thành Đơn mua hàng. Xem AMIS → Mua hàng → Đơn mua hàng. Trạng thái CRM: Chờ kế toán.',
			'misa_status' => 'Chờ kế toán',
			'misa_refno' => '',
			'misa_state' => 'pending',
		);
	}

	/**
	 * Dựng voucher Đơn mua hàng (voucher_type 21) từ phiếu nhập kho.
	 * @param object $api
	 * @param array $receipt
	 * @param array $lines
	 * @param string $orgRefid
	 * @param bool $skipDictionary bỏ qua dictionary (đã có trong MISA → MISA tự map theo mã)
	 * @param bool $forceResync ép đồng bộ lại danh mục MISA
	 * @param array $stock kho nhập (guid/code/name) — để MISA không mặc định kho chính
	 * @return array
	 */
	protected static function buildPurchaseVoucher($api, array $receipt, array $lines, $orgRefid, $skipDictionary = false, $forceResync = false, $stock = null) {
		$receiptId = isset($receipt['receiptId']) ? (int) $receipt['receiptId'] : 0;
		$code = isset($receipt['code']) ? trim((string) $receipt['code']) : '';
		$vendorName = self::plainText(isset($receipt['supplier']) ? $receipt['supplier'] : '');
		$vendorId = isset($receipt['vendorId']) ? (int) $receipt['vendorId'] : 0;
		$vendorCode = self::plainText(isset($receipt['vendorCode']) ? $receipt['vendorCode'] : '');
		if ($vendorCode === '') {
			$vendorCode = $vendorId > 0 ? ('NCC' . $vendorId) : ('NCC' . $receiptId);
		}
		$vendorGuid = self::guidFrom('vendor-' . ($vendorId > 0 ? $vendorId : $code));
		$today = date('Y-m-d');
		$now = date('Y-m-d\TH:i:s.000P');
		$address = self::plainText(isset($receipt['vendorAddress']) ? $receipt['vendorAddress'] : '');
		$tax = self::plainText(isset($receipt['vendorTax']) ? $receipt['vendorTax'] : '');
		$sub = 0;
		$vatSum = 0;
		$details = array();
		$dictionary = array();
		// Kho nhập của phiếu (nếu có) — không truyền kho thì MISA mặc định kho chính.
		$hasStock = is_array($stock) && isset($stock['guid']) && trim((string) $stock['guid']) !== '';

		// Tra danh mục MISA để lấy GUID thật của nhà cung cấp / vật tư / đơn vị tính.
		$catalog = self::resolvePurchaseCatalog($api, $vendorCode, $vendorName, $tax, $lines, $forceResync);
		$vendorRow = $catalog['vendor'];
		$vendorInCatalog = !empty($vendorRow);
		$vendorBranch = '';
		if ($vendorInCatalog) {
			$vendorGuid = (string) $vendorRow['cguid'];
			$vendorCode = self::plainText($vendorRow['ccode']);
			// Danh mục đọc từ DB qua to_html() → có thể còn entity, phải giải mã.
			$vendorName = self::plainText($vendorRow['cname']);
			if (trim((string) $vendorRow['caddress']) !== '') {
				$address = self::plainText($vendorRow['caddress']);
			}
			$tax = self::plainText($vendorRow['ctax']);
			$vendorBranch = (string) $vendorRow['cbranch'];
		}
		$branchId = $vendorBranch !== '' ? $vendorBranch : '';
		if ($branchId === '' && !empty($catalog['branch'])) {
			$branchId = (string) $catalog['branch']['cguid'];
		}

		// Chỉ đẩy danh mục nhà cung cấp khi MISA thực sự chưa có.
		if (!$skipDictionary && !$vendorInCatalog && !empty($catalog['synced'])) {
			$dictionary[] = array(
				'dictionary_type' => 1,
				'account_object_id' => $vendorGuid,
				'account_object_type' => 0,
				'is_customer' => false,
				'is_vendor' => true,
				'is_employee' => false,
				'inactive' => false,
				'account_object_code' => $vendorCode,
				'account_object_name' => $vendorName,
				'address' => $address,
				'company_tax_code' => $tax,
				'country' => 'Việt Nam',
			);
		}

		$seq = 0;
		foreach ($lines as $line) {
			$seq++;
			$qty = isset($line['qty']) ? (float) $line['qty'] : 0;
			$price = isset($line['unit_price']) ? (float) $line['unit_price'] : 0;
			$amount = round($qty * $price, 2);
			$sub += $amount;
			$vatRate = isset($line['vatRate']) ? (float) $line['vatRate'] : (isset($line['vat_rate']) ? (float) $line['vat_rate'] : 0);
			$vatAmount = round($amount * $vatRate / 100, 2);
			$vatSum += $vatAmount;
			$productId = isset($line['productId']) ? (int) $line['productId'] : 0;
			$itemCode = self::plainText(isset($line['sku']) ? $line['sku'] : '');
			$itemName = self::plainText(isset($line['name']) ? $line['name'] : '');
			if ($itemCode === '' || $itemCode === '—') {
				$itemCode = $productId > 0 ? ('SP' . $productId) : ('SP' . $seq);
			}
			if ($itemName === '' || $itemName === '—') {
				$itemName = $itemCode;
			}
			$unit = self::plainText(isset($line['unit']) ? $line['unit'] : '');
			if ($unit === '') {
				$unit = 'Cái';
			}
			$itemId = self::guidFrom('po-item-' . ($productId > 0 ? $productId : $itemCode));
			$detailId = self::guidFrom('po-line-' . $receiptId . '-' . $seq);

			// Vật tư: có trong danh mục MISA → dùng GUID thật; chưa có → để MISA tạo.
			$itemRow = isset($catalog['items'][$itemCode]) ? $catalog['items'][$itemCode] : null;
			if ($itemRow) {
				$itemId = (string) $itemRow['cguid'];
				$itemCode = self::plainText($itemRow['ccode']);
				// Danh mục đọc từ DB qua to_html() → có thể còn entity, phải giải mã.
				if (trim((string) $itemRow['cname']) !== '') {
					$itemName = self::plainText($itemRow['cname']);
				}
			}
			$unitRow = isset($catalog['units'][$unit]) ? $catalog['units'][$unit] : null;
			$unitId = $unitRow ? (string) $unitRow['cguid'] : '';
			if ($unitId === '' && $itemRow && trim((string) $itemRow['cunit']) !== '') {
				$unitId = (string) $itemRow['cunit'];
				if (trim((string) $itemRow['cuname']) !== '') {
					$unit = self::plainText($itemRow['cuname']);
				}
			}

			$detail = array(
				'ref_detail_id' => $detailId,
				'refid' => $orgRefid,
				'sort_order' => $seq,
				'quantity' => $qty,
				'main_quantity' => $qty,
				'unit_price' => $price,
				'main_unit_price' => $price,
				'amount' => $amount,
				'amount_oc' => $amount,
				'discount_rate' => 0,
				'discount_amount' => 0,
				'discount_amount_oc' => 0,
				'main_convert_rate' => 1,
				'vat_rate' => $vatRate,
				'vat_amount' => $vatAmount,
				'vat_amount_oc' => $vatAmount,
				'exchange_rate_operator' => '*',
				'description' => $itemName,
				'inventory_item_id' => $itemId,
				'inventory_item_code' => $itemCode,
				'inventory_item_name' => $itemName,
				'inventory_item_type' => 0,
				'unit_name' => $unit,
				'main_unit_name' => $unit,
				'account_object_id' => $vendorGuid,
				'account_object_code' => $vendorCode,
				'account_object_name' => $vendorName,
				'account_object_address' => $address,
				'is_promotion' => false,
				'is_description' => false,
				'crm_id' => $productId > 0 ? (string) $productId : $itemCode,
				'state' => 0,
			);
			if ($unitId !== '') {
				$detail['unit_id'] = $unitId;
				$detail['main_unit_id'] = $unitId;
			}
			// Kho nhập của phiếu: ghi ở từng dòng chi tiết.
			if ($hasStock) {
				$detail['stock_id'] = $stock['guid'];
				$detail['stock_code'] = $stock['code'];
				$detail['stock_name'] = $stock['name'];
			}
			$details[] = $detail;

			// Chỉ đẩy danh mục vật tư khi MISA chưa có.
			// MISA yêu cầu bắt buộc unit_id + unit_name khi sinh danh mục vật tư.
			if (!$skipDictionary && !$itemRow && !empty($catalog['synced'])) {
				$itemDict = array(
					'dictionary_type' => 3,
					'inventory_item_id' => $itemId,
					'inventory_item_code' => $itemCode,
					'inventory_item_name' => $itemName,
					'inventory_item_type' => 0,
					'unit_name' => $unit,
					'inactive' => false,
				);
				if ($unitId !== '') {
					$itemDict['unit_id'] = $unitId;
				}
				$dictionary[] = $itemDict;
			}
		}

		$discount = isset($receipt['discount']) ? round((float) $receipt['discount'], 2) : 0;
		$grand = round(max(0, $sub + $vatSum - $discount), 2);
		$orgRefno = $code;
		if (!empty($receipt['org_refno_prefer'])) {
			$orgRefno = trim((string) $receipt['org_refno_prefer']);
		} elseif (!empty($receipt['mhCode'])) {
			$orgRefno = trim((string) $receipt['mhCode']);
		}
		$memoBits = array('Đơn mua hàng từ CRM');
		if (!empty($receipt['mhCode'])) {
			$memoBits[] = 'MH ' . $receipt['mhCode'];
		}
		$memoBits[] = 'GRN/phiếu ' . $code;
		if (!empty($receipt['description'])) {
			$memoBits[] = self::plainText($receipt['description']);
		}
		$voucher = array(
			'voucher_type' => 21,
			'org_refid' => $orgRefid,
			'org_refno' => $orgRefno !== '' ? $orgRefno : $code,
			'org_reftype' => 301,
			'org_reftype_name' => 'Đơn mua hàng',
			'reftype' => 301,
			'refdate' => !empty($receipt['orderDate']) ? substr((string) $receipt['orderDate'], 0, 10) : $today,
			'currency_id' => 'VND',
			'exchange_rate' => 1,
			'account_object_id' => $vendorGuid,
			'account_object_code' => $vendorCode,
			'account_object_name' => $vendorName,
			'account_object_address' => $address,
			'account_object_tax_code' => $tax,
			'journal_memo' => implode(' · ', $memoBits),
			'discount_type' => $discount > 0 ? 1 : 0,
			'discount_rate_voucher' => 0,
			'total_discount_amount_oc' => $discount,
			'total_discount_amount' => $discount,
			'total_amount_oc' => $grand,
			'total_amount' => $grand,
			'status' => 1,
			'created_date' => $now,
			'modified_date' => $now,
			'detail' => $details,
		);
		if ($branchId !== '') {
			$voucher['branch_id'] = $branchId;
		}
		// Kho nhập ở cấp chứng từ (MISA đọc kho từ đầu chứng từ).
		if ($hasStock) {
			$voucher['stock_id'] = $stock['guid'];
			$voucher['stock_code'] = $stock['code'];
			$voucher['stock_name'] = $stock['name'];
		}

		$result = array('voucher' => $voucher, 'dictionary' => $dictionary);
		if (empty($catalog['synced'])) {
			$result['catalog_error'] = 'Chưa đồng bộ được danh mục MISA (nhà cung cấp, vật tư, đơn vị tính). '
				. 'Vui lòng kiểm tra kết nối MISA rồi thử lại, để tránh tạo trùng mã danh mục trên AMIS Kế toán.';
		}
		return $result;
	}

	/**
	 * Xoá mốc đồng bộ danh mục MISA (buộc tải lại ở lần gửi kế tiếp).
	 */
	protected static function clearCatalogSync() {
		try {
			require_once 'modules/Invoice/models/MisaCatalog.php';
			Invoice_MisaCatalog::clearSync();
		} catch (Exception $e) {
			// Bỏ qua — không ảnh hưởng luồng gửi.
		}
	}

	/**
	 * MISA báo trùng mã danh mục (đối tượng / vật tư đã tồn tại trên AMIS Kế toán).
	 * @param string $message
	 * @return bool
	 */
	protected static function isDuplicateCatalogError($message) {
		$text = strtolower(trim((string) $message));
		if ($text === '') {
			return false;
		}
		$needles = array(
			'mã danh mục đã tồn tại',
			'đã tồn tại trên amis kế toán',
			'đối tượng không tồn tại trong danh mục',
			'trùng thông tin',
		);
		foreach ($needles as $needle) {
			if (strpos($text, $needle) !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lỗi ngay trong phản hồi save của ACT, khi MISA nhận gói tin nhưng từ chối phiếu.
	 * @param object|null $api
	 * @param mixed $body
	 * @return string
	 */
	protected static function actSaveErrorText($api, $body) {
		if (!is_array($body)) {
			return '';
		}
		$data = isset($body['Data']) ? $body['Data'] : null;
		if ($api && method_exists($api, 'decodeData')) {
			$data = $api->decodeData($data);
		}
		return self::firstVoucherError(is_array($data) ? $data : array());
	}

	/**
	 * @param mixed $node
	 * @return string
	 */
	protected static function firstVoucherError($node) {
		if (!is_array($node)) {
			return '';
		}
		$success = null;
		if (array_key_exists('success', $node)) {
			$success = !empty($node['success']);
		} elseif (array_key_exists('Success', $node)) {
			$success = !empty($node['Success']);
		}
		$msg = '';
		if (!empty($node['error_message'])) {
			$msg = trim((string) $node['error_message']);
		} elseif (!empty($node['ErrorMessage'])) {
			$msg = trim((string) $node['ErrorMessage']);
		}
		if ($success === false) {
			return $msg !== '' ? $msg : 'MISA không nhận Đơn mua hàng.';
		}
		foreach ($node as $child) {
			if (is_array($child)) {
				$nested = self::firstVoucherError($child);
				if ($nested !== '') {
					return $nested;
				}
			}
		}
		return '';
	}

	protected static function applyPurchaseResult($orgRefid, array $item) {
		if (isset($item['sa_invoice']) && is_array($item['sa_invoice'])) {
			foreach (array('publish_status', 'inv_no', 'is_invoice_deleted', 'is_invoice_cancel', 'refno_finance') as $key) {
				if ((!isset($item[$key]) || $item[$key] === '' || $item[$key] === null) && isset($item['sa_invoice'][$key])) {
					$item[$key] = $item['sa_invoice'][$key];
				}
			}
		}
		$link = self::findPurchaseByOrgRefid($orgRefid);
		if (!$link) {
			return;
		}
		$errorCode = isset($item['error_code']) ? (string) $item['error_code'] : (isset($item['ErrorCode']) ? (string) $item['ErrorCode'] : '');
		$errorMessage = isset($item['error_message']) ? (string) $item['error_message'] : (isset($item['ErrorMessage']) ? (string) $item['ErrorMessage'] : '');
		$success = array_key_exists('success', $item) ? !empty($item['success']) : (array_key_exists('Success', $item) ? !empty($item['Success']) : true);
		if ($errorCode === '99' || stripos($errorMessage, 'callback') !== false) {
			return;
		}
		if (!self::voucherWasCreated($item, $errorCode)) {
			if (!$success && $errorMessage !== '') {
				if (self::isDuplicateCatalogError($errorMessage)) {
					self::clearCatalogSync();
				}
				self::savePurchaseLink((int) $link['receiptid'], (string) $link['code'], $orgRefid, 'rejected', $errorMessage, '');
			}
			return;
		}
		$label = self::misaStatusLabel($item);
		if ($label === 'Hóa đơn mới') {
			$label = 'Đã vào Đơn mua hàng';
		}
		$bucket = self::statusBucket($label);
		if ($bucket === 'active' && self::refnoFrom($item) !== '') {
			$label = 'Đã vào Đơn mua hàng';
		}
		self::savePurchaseLink((int) $link['receiptid'], (string) $link['code'], $orgRefid, $bucket, $label, self::refnoFrom($item));
	}

	protected static function findPurchaseByReceipt($receiptId) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery('SELECT * FROM mk_misa_purchase WHERE receiptid = ?', array((int) $receiptId));
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return $adb->query_result_rowdata($res, 0);
	}

	/**
	 * Cập nhật trạng thái phiếu chuyển kho khi MISA callback trả kết quả.
	 * @param string $orgRefid
	 * @param array $item
	 */
	protected static function applyTransferResult($orgRefid, array $item) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery('SELECT * FROM mk_misa_transfer WHERE org_refid = ? LIMIT 1', array((string) $orgRefid));
		if (!$res || $adb->num_rows($res) < 1) {
			return;
		}
		$row = $adb->query_result_rowdata($res, 0);
		$errorCode = isset($item['error_code']) ? (string) $item['error_code'] : (isset($item['ErrorCode']) ? (string) $item['ErrorCode'] : '');
		$errorMessage = isset($item['error_message']) ? (string) $item['error_message'] : (isset($item['ErrorMessage']) ? (string) $item['ErrorMessage'] : '');
		$success = array_key_exists('success', $item) ? !empty($item['success']) : (array_key_exists('Success', $item) ? !empty($item['Success']) : true);
		if ($errorCode === '99' || stripos($errorMessage, 'callback') !== false) {
			return;
		}
		if (!self::voucherWasCreated($item, $errorCode)) {
			if (!$success && $errorMessage !== '') {
				self::saveTransferLink((int) $row['issueid'], (string) $row['code'], (string) $orgRefid, 'rejected', $errorMessage, '');
			}
			return;
		}
		$refno = self::refnoFrom($item);
		self::saveTransferLink((int) $row['issueid'], (string) $row['code'], (string) $orgRefid, 'published', 'Đã lập chứng từ', $refno);
	}

	protected static function findPurchaseByOrgRefid($orgRefid) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery('SELECT * FROM mk_misa_purchase WHERE org_refid = ? LIMIT 1', array($orgRefid));
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return $adb->query_result_rowdata($res, 0);
	}

	protected static function savePurchaseLink($receiptId, $code, $orgRefid, $status, $message, $refno) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$now = date('Y-m-d H:i:s');
		$found = $adb->pquery('SELECT receiptid FROM mk_misa_purchase WHERE receiptid = ?', array((int) $receiptId));
		if ($found && $adb->num_rows($found) > 0) {
			$adb->pquery(
				'UPDATE mk_misa_purchase SET code = ?, org_refid = ?, status = ?, message = ?, misa_refno = ?, updated_at = ? WHERE receiptid = ?',
				array($code, $orgRefid, $status, $message, $refno, $now, (int) $receiptId)
			);
			return;
		}
		$adb->pquery(
			'INSERT INTO mk_misa_purchase (receiptid, code, org_refid, status, message, misa_refno, updated_at) VALUES (?,?,?,?,?,?,?)',
			array((int) $receiptId, $code, $orgRefid, $status, $message, $refno, $now)
		);
	}

	/**
	 * Tìm bản ghi liên kết phiếu chuyển kho CRM ↔ chứng từ MISA.
	 * @param int $issueId
	 * @return array|null
	 */
	public static function findTransferByIssue($issueId) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery('SELECT * FROM mk_misa_transfer WHERE issueid = ? LIMIT 1', array((int) $issueId));
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return $adb->query_result_rowdata($res, 0);
	}

	/**
	 * @param int $issueId
	 * @param string $code
	 * @param string $orgRefid
	 * @param string $status
	 * @param string $message
	 * @param string $refno
	 */
	protected static function saveTransferLink($issueId, $code, $orgRefid, $status, $message, $refno) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$now = date('Y-m-d H:i:s');
		$found = $adb->pquery('SELECT issueid FROM mk_misa_transfer WHERE issueid = ?', array((int) $issueId));
		if ($found && $adb->num_rows($found) > 0) {
			$adb->pquery(
				'UPDATE mk_misa_transfer SET code = ?, org_refid = ?, status = ?, message = ?, misa_refno = ?, updated_at = ? WHERE issueid = ?',
				array($code, $orgRefid, $status, $message, $refno, $now, (int) $issueId)
			);
			return;
		}
		$adb->pquery(
			'INSERT INTO mk_misa_transfer (issueid, code, org_refid, status, message, misa_refno, updated_at) VALUES (?,?,?,?,?,?,?)',
			array((int) $issueId, $code, $orgRefid, $status, $message, $refno, $now)
		);
	}

	/**
	 * Trạng thái MISA của phiếu xuất chuyển kho (để hiển thị trên UI).
	 * @param int $issueId
	 * @return array
	 */
	public static function transferView($issueId) {
		$row = self::findTransferByIssue((int) $issueId);
		if (!$row) {
			return array('label' => '', 'refno' => '', 'state' => '', 'note' => '');
		}
		$state = isset($row['status']) ? (string) $row['status'] : '';
		$label = isset($row['message']) ? trim((string) $row['message']) : '';
		if ($state === 'published' && $label === '') {
			$label = 'Đã lập chứng từ';
		}
		if ($label === '') {
			$label = 'Chờ kế toán';
		}
		$note = '';
		if ($state === 'rejected' && $label !== '' && $label !== 'Kế toán từ chối') {
			$note = $label;
			$label = 'Kế toán từ chối';
		}
		return array(
			'label' => $label,
			'refno' => isset($row['misa_refno']) ? (string) $row['misa_refno'] : '',
			'state' => $state,
			'note' => $note,
		);
	}

	/**
	 * Cập nhật trạng thái phiếu xuất kho (nội bộ/huỷ) khi MISA callback trả kết quả.
	 * @param string $orgRefid
	 * @param array $item
	 */
	protected static function applyOutwardResult($orgRefid, array $item) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery('SELECT * FROM mk_misa_outward WHERE org_refid = ? LIMIT 1', array((string) $orgRefid));
		if (!$res || $adb->num_rows($res) < 1) {
			return;
		}
		$row = $adb->query_result_rowdata($res, 0);
		$errorCode = isset($item['error_code']) ? (string) $item['error_code'] : (isset($item['ErrorCode']) ? (string) $item['ErrorCode'] : '');
		$errorMessage = isset($item['error_message']) ? (string) $item['error_message'] : (isset($item['ErrorMessage']) ? (string) $item['ErrorMessage'] : '');
		$success = array_key_exists('success', $item) ? !empty($item['success']) : (array_key_exists('Success', $item) ? !empty($item['Success']) : true);
		if ($errorCode === '99' || stripos($errorMessage, 'callback') !== false) {
			return;
		}
		if (!self::voucherWasCreated($item, $errorCode)) {
			if (!$success && $errorMessage !== '') {
				self::saveOutwardLink((int) $row['issueid'], (string) $row['code'], (string) $orgRefid, 'rejected', $errorMessage, '');
			}
			return;
		}
		$refno = self::refnoFrom($item);
		self::saveOutwardLink((int) $row['issueid'], (string) $row['code'], (string) $orgRefid, 'published', 'Đã lập chứng từ', $refno);
	}

	/**
	 * @param int $issueId
	 * @return array|null
	 */
	public static function findOutwardByIssue($issueId) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery('SELECT * FROM mk_misa_outward WHERE issueid = ? LIMIT 1', array((int) $issueId));
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return $adb->query_result_rowdata($res, 0);
	}

	/**
	 * @param int $issueId
	 * @param string $code
	 * @param string $orgRefid
	 * @param string $status
	 * @param string $message
	 * @param string $refno
	 */
	protected static function saveOutwardLink($issueId, $code, $orgRefid, $status, $message, $refno) {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$now = date('Y-m-d H:i:s');
		$found = $adb->pquery('SELECT issueid FROM mk_misa_outward WHERE issueid = ?', array((int) $issueId));
		if ($found && $adb->num_rows($found) > 0) {
			$adb->pquery(
				'UPDATE mk_misa_outward SET code = ?, org_refid = ?, status = ?, message = ?, misa_refno = ?, updated_at = ? WHERE issueid = ?',
				array($code, $orgRefid, $status, $message, $refno, $now, (int) $issueId)
			);
			return;
		}
		$adb->pquery(
			'INSERT INTO mk_misa_outward (issueid, code, org_refid, status, message, misa_refno, updated_at) VALUES (?,?,?,?,?,?,?)',
			array((int) $issueId, $code, $orgRefid, $status, $message, $refno, $now)
		);
	}

	/**
	 * Trạng thái MISA của phiếu xuất nội bộ / xuất huỷ (UI).
	 * @param int $issueId
	 * @return array
	 */
	public static function outwardView($issueId) {
		$row = self::findOutwardByIssue((int) $issueId);
		if (!$row) {
			return array('label' => '', 'refno' => '', 'state' => '', 'note' => '');
		}
		$state = isset($row['status']) ? (string) $row['status'] : '';
		$label = isset($row['message']) ? trim((string) $row['message']) : '';
		if ($state === 'published' && $label === '') {
			$label = 'Đã lập chứng từ';
		}
		if ($label === '') {
			$label = 'Chờ kế toán';
		}
		$note = '';
		if ($state === 'rejected' && $label !== '' && $label !== 'Kế toán từ chối') {
			$note = $label;
			$label = 'Kế toán từ chối';
		}
		return array(
			'label' => $label,
			'refno' => isset($row['misa_refno']) ? (string) $row['misa_refno'] : '',
			'state' => $state,
			'note' => $note,
		);
	}

	protected static function mark($soId, $invoiceId, $orgRefid, $status, $invoiceStatus, $message, $refno, $invoiceRefId = '', $invoiceNo = '') {
		self::ensureStatuses();
		self::setInvoiceStatus($invoiceId, $invoiceStatus);
		self::saveLink($soId, $invoiceId, $orgRefid, $status, $message, $refno, $invoiceRefId, $invoiceNo);
	}

	/**
	 * Kế toán đánh dấu đơn hàng "Hoàn thành" thủ công (nút trên danh sách Trạng thái đơn hàng).
	 * @param int $invoiceId
	 * @return array
	 */
	public static function markCompletedByAccounting($invoiceId) {
		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			return array('success' => false, 'message' => 'Không xác định được hóa đơn.');
		}
		$adb = PearDatabase::getInstance();
		self::install($adb);
		self::ensureStatuses();

		$res = $adb->pquery('SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ? LIMIT 1', array($invoiceId));
		if (!$res || $adb->num_rows($res) < 1) {
			return array('success' => false, 'message' => 'Không tìm thấy hóa đơn.');
		}
		$row = $adb->query_result_rowdata($res, 0);
		$soId = (int) $row['salesorderid'];
		$orgRefid = '';

		self::setInvoiceStatus($invoiceId, self::STATUS_DONE);

		if ($soId > 0) {
			$link = self::findBySalesOrder($soId);
			if (!$link && $orgRefid !== '') {
				$link = self::findByOrgRefid($orgRefid);
			}
			if ($link) {
				if ($orgRefid === '') {
					$orgRefid = isset($link['org_refid']) ? trim((string) $link['org_refid']) : '';
				}
				self::saveLink($soId, $invoiceId, $orgRefid, 'published', 'Hoàn thành (kế toán đánh dấu)', '', '', '');
			}
		}
		// Ghi log thao tác để tra cứu.
		self::logCallback('manual', (string) $invoiceId, array(
			'action' => 'mark_completed',
			'invoiceid' => $invoiceId,
			'salesorderid' => $soId,
			'status' => self::STATUS_DONE,
		));

		return array(
			'success' => true,
			'invoiceid' => $invoiceId,
			'salesorderid' => $soId,
			'invoicestatus' => self::STATUS_DONE,
			'message' => 'Đã đánh dấu Hoàn thành.',
		);
	}

	/**
	 * Confirmed orders become tracking invoices (Trạng thái đơn hàng) and leave the SO list.
	 * Does not send anything to MISA (auto-push happens when warehouse = Đã giao).
	 */
	public static function ensureInvoiceForSalesOrder($soModel) {
		$soId = (int) $soModel->getId();
		if ($soId <= 0) {
			return 0;
		}
		$found = self::findInvoiceIdBySalesOrder($soId);
		if ($found > 0) {
			// Invoice đã tồn tại → đồng bộ ghi chú + mã đơn hàng của đơn hàng.
			self::syncNotesFromSalesOrder($soModel, $found);
			self::applySalesOrderNumberToInvoice($found, $soId);
			return $found;
		}
		self::ensureStatuses();
		$orderNo = trim((string) $soModel->get('salesorder_no'));
		if ($orderNo === '') {
			$orderNo = 'SO' . $soId;
		}
		return self::createInvoice($soModel, $orderNo, self::STATUS_WH_WAIT);
	}

	/**
	 * Copy 1 chiều: ghi chú của Đơn hàng → Trạng thái đơn hàng.
	 * Chỉ ghi khi đơn hàng thực sự có ghi chú (không xoá ghi chú đã có ở Trạng thái đơn hàng).
	 */
	protected static function syncNotesFromSalesOrder($soModel, $invoiceId) {
		$soId = (int) $soModel->getId();
		$invoiceId = (int) $invoiceId;
		if ($soId <= 0 || $invoiceId <= 0) {
			return;
		}
		try {
			require_once 'modules/Invoice/helpers/OrderNotes.php';
			Invoice_OrderNotes_Helper::ensureColumns();
			$note = '';
			// Đọc thẳng DB để không bỏ sót khi ORM chưa nạp field mk_list_note.
			try {
				require_once 'modules/SalesOrder/helpers/ListNoteField.php';
				SalesOrder_ListNoteField_Helper::ensure();
				$note = SalesOrder_ListNoteField_Helper::readNote($soId);
			} catch (Exception $ignoreNote) {
				$note = '';
			}
			if ($note === '') {
				$note = trim((string) $soModel->get('mk_list_note'));
			}
			if ($note === '') {
				$note = trim((string) $soModel->get('description'));
			}
			if ($note === '') {
				$note = Invoice_OrderNotes_Helper::loadSalesOrderNote($soId);
			}
			if ($note !== '') {
				$adb = PearDatabase::getInstance();
				$adb->pquery(
					'UPDATE vtiger_crmentity SET description = ?, modifiedtime = ? WHERE crmid = ? AND deleted = 0',
					array($note, date('Y-m-d H:i:s'), $invoiceId)
				);
				// Đồng bộ bản in của ghi chú xuống phiếu xuất kho.
				Invoice_OrderNotes_Helper::pushPrintNoteToGoodsIssues($soId, $note);
			}
			$whNote = trim((string) $soModel->get(Invoice_OrderNotes_Helper::WH_NOTE_FIELD));
			if ($whNote !== '') {
				$adb = PearDatabase::getInstance();
				$adb->pquery(
					'UPDATE vtiger_invoice SET ' . Invoice_OrderNotes_Helper::WH_NOTE_FIELD . ' = ? WHERE invoiceid = ?',
					array($whNote, $invoiceId)
				);
			}
		} catch (Exception $e) {
			// Đồng bộ ghi chú là best-effort — không chặn luồng xác nhận đơn.
		}
	}

	/**
	 * Import đơn đã hoàn thành: Invoice (Trạng thái đơn hàng) = Hoàn thành.
	 * Tạo mới hoặc cập nhật status nếu đã có.
	 *
	 * @param int $soId
	 * @return int invoice id
	 */
	public static function ensureCompletedInvoiceForSalesOrder($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return 0;
		}
		try {
			$soModel = Vtiger_Record_Model::getInstanceById($soId, 'SalesOrder');
		} catch (Exception $e) {
			return 0;
		}
		if (!$soModel) {
			return 0;
		}
		self::ensureStatuses();
		$found = self::findInvoiceIdBySalesOrder($soId);
		if ($found > 0) {
			self::setInvoiceStatus($found, self::STATUS_DONE);
			return $found;
		}
		$orderNo = trim((string) $soModel->get('salesorder_no'));
		if ($orderNo === '') {
			$orderNo = 'SO' . $soId;
		}
		return self::createInvoice($soModel, $orderNo, self::STATUS_DONE);
	}

	/**
	 * Map GoodsIssue DB status → Invoice invoicestatus label (warehouse phase).
	 *
	 * @param string $issueStatus
	 * @return string
	 */
	public static function mapWarehouseStatusLabel($issueStatus) {
		$s = strtolower(trim((string) $issueStatus));
		if (in_array($s, array('waiting_print', 'draft', 'pending_approval'), true)
			|| $issueStatus === 'Chờ soạn' || $issueStatus === 'Chờ in phiếu') {
			return self::STATUS_WH_WAIT;
		}
		if ($s === 'picking' || $issueStatus === 'Đang soạn') {
			return self::STATUS_WH_PICK;
		}
		if (in_array($s, array('packed', 'prepared', 'approved'), true) || $issueStatus === 'Đã soạn') {
			return self::STATUS_WH_PACK;
		}
		if (in_array($s, array('shipped', 'completed'), true) || $issueStatus === 'Đã giao') {
			return self::STATUS_WH_SHIP;
		}
		if (in_array($s, array('rejected'), true) || $issueStatus === 'Từ chối') {
			return 'Từ chối';
		}
		if (in_array($s, array('cancelled', 'canceled'), true)) {
			return 'Đã hủy';
		}
		return '';
	}

	/**
	 * True when invoice is already past warehouse tracking (in MISA flow or done).
	 *
	 * @param string $label
	 * @return bool
	 */
	protected static function isMisaOrDoneStatus($label) {
		$label = trim((string) $label);
		return in_array($label, array(
			self::STATUS_WAIT,
			self::STATUS_OK,
			self::STATUS_NO,
			self::STATUS_DONE,
			'Đã phát hành',
			'Đợi gửi',
			'Đang gửi',
			'Phát hành lỗi',
			'Hóa đơn đã hủy',
		), true);
	}

	/**
	 * Warehouse status change → update Trạng thái đơn hàng; auto-push MISA when Đã giao.
	 *
	 * @param int $salesOrderId
	 * @param string $issueStatus
	 */
	public static function onWarehouseStatusChange($salesOrderId, $issueStatus) {
		$salesOrderId = (int) $salesOrderId;
		if ($salesOrderId <= 0) {
			return;
		}
		try {
			self::syncWarehouseStatusToInvoice($salesOrderId, $issueStatus);
		} catch (Exception $ignore) {
		}
		$norm = strtolower(trim((string) $issueStatus));
		if (in_array($norm, array('shipped', 'completed'), true) || trim((string) $issueStatus) === 'Đã giao') {
			try {
				self::autoPushSalesOrderToMisa($salesOrderId);
			} catch (Exception $ignore) {
			}
		}
	}

	/**
	 * @param int $salesOrderId
	 * @param string $issueStatus
	 * @return bool
	 */
	public static function syncWarehouseStatusToInvoice($salesOrderId, $issueStatus) {
		$salesOrderId = (int) $salesOrderId;
		$label = self::mapWarehouseStatusLabel($issueStatus);
		if ($salesOrderId <= 0 || $label === '') {
			return false;
		}
		$invoiceId = self::findInvoiceIdBySalesOrder($salesOrderId);
		if ($invoiceId <= 0) {
			try {
				$soModel = Vtiger_Record_Model::getInstanceById($salesOrderId, 'SalesOrder');
				if ($soModel) {
					$invoiceId = (int) self::ensureInvoiceForSalesOrder($soModel);
				}
			} catch (Exception $ignore) {
				return false;
			}
		}
		if ($invoiceId <= 0) {
			return false;
		}
		$link = self::findBySalesOrder($salesOrderId);
		if ($link && in_array((string) $link['status'], array('pending', 'active', 'published', 'approved', 'rejected'), true)) {
			return false;
		}
		$current = self::invoiceStatusOf($invoiceId);
		if (self::isMisaOrDoneStatus($current)) {
			return false;
		}
		if ($current === $label) {
			return false;
		}
		self::ensureStatuses();
		self::setInvoiceStatus($invoiceId, $label);
		return true;
	}

	/**
	 * Auto transfer SO → MISA Đơn đặt hàng when warehouse shipped.
	 *
	 * @param int $salesOrderId
	 * @return array
	 */
	public static function autoPushSalesOrderToMisa($salesOrderId) {
		$salesOrderId = (int) $salesOrderId;
		if ($salesOrderId <= 0) {
			return array('error' => 'Thiếu đơn hàng.');
		}
		$existing = self::findBySalesOrder($salesOrderId);
		if ($existing) {
			$state = isset($existing['status']) ? (string) $existing['status'] : '';
			$issuedLabel = self::invoiceStatusOf((int) $existing['invoiceid']);
			if (in_array($state, array('pending', 'active', 'published', 'approved'), true)
				|| $issuedLabel === 'Đã phát hành'
				|| $issuedLabel === self::STATUS_DONE
				|| $issuedLabel === self::STATUS_WAIT) {
				return array(
					'success' => true,
					'skipped' => true,
					'message' => 'Đơn đã gửi / đang theo dõi MISA.',
					'misa_status' => $issuedLabel !== '' ? $issuedLabel : self::STATUS_WAIT,
				);
			}
		}
		if (getSalesEntityType($salesOrderId) !== 'SalesOrder') {
			return array('error' => 'Không phải đơn hàng.');
		}
		$soModel = Vtiger_Record_Model::getInstanceById($salesOrderId, 'SalesOrder');
		if (!$soModel) {
			return array('error' => 'Không tìm thấy đơn hàng.');
		}
		self::ensureInvoiceForSalesOrder($soModel);
		require_once 'modules/Vtiger/helpers/NkApiConnection.php';
		$api = NkApiConnection::adapter('misa');
		if (!$api || !method_exists($api, 'transfer')) {
			return array('error' => 'Không có kết nối MISA.');
		}
		$result = $api->transfer($soModel);
		return is_array($result) ? $result : array('error' => 'Không gửi được sang MISA.');
	}

	/**
	 * Retry auto MISA for invoices stuck at Đã giao (warehouse shipped, push failed / missed).
	 */
	public static function retryAutoPushForShippedOrders($limit = 20) {
		static $ran = false;
		if ($ran) {
			return;
		}
		$ran = true;
		$limit = (int) $limit;
		if ($limit <= 0) {
			$limit = 20;
		}
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$res = $adb->pquery(
			"SELECT DISTINCT inv.salesorderid
			 FROM vtiger_invoice inv
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = inv.invoiceid AND ce.deleted = 0
			 INNER JOIN vtiger_goodsissue gi ON gi.salesorder_id = inv.salesorderid AND gi.deleted = 0
			 WHERE inv.salesorderid > 0
			 AND inv.invoicestatus IN ('Đã giao', 'shipped')
			 AND gi.status IN ('shipped', 'completed')
			 AND NOT EXISTS (
				SELECT 1 FROM mk_misa_voucher mv
				WHERE mv.salesorderid = inv.salesorderid
				AND mv.status IN ('pending','active','published','approved')
			 )
			 ORDER BY inv.invoiceid ASC
			 LIMIT " . $limit,
			array()
		);
		if (!$res) {
			return;
		}
		$count = $adb->num_rows($res);
		for ($i = 0; $i < $count; $i++) {
			$soId = (int) $adb->query_result($res, $i, 'salesorderid');
			if ($soId <= 0) {
				continue;
			}
			try {
				self::autoPushSalesOrderToMisa($soId);
			} catch (Exception $ignore) {
			}
		}
	}

	/**
	 * Create invoices for completed orders that do not have one yet.
	 */
	public static function ensureInvoicesForCompletedOrders($limit = 40) {
		static $ran = false;
		if ($ran) {
			return;
		}
		$ran = true;
		$limit = (int) $limit;
		if ($limit <= 0) {
			$limit = 40;
		}
		$adb = PearDatabase::getInstance();
		self::ensureStatuses();
		$done = array(
			'Delivered', 'Hoàn thành', 'Đã hoàn thành', 'Đang sử dụng', 'shipped', 'Đã giao',
			'waiting_print', 'picking', 'packed', 'Chờ soạn', 'Đang soạn', 'Đã soạn', 'Đang giao hàng',
		);
		$res = $adb->pquery(
			'SELECT so.salesorderid
			 FROM vtiger_salesorder so
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE so.sostatus IN (' . generateQuestionMarks($done) . ')
			 AND NOT EXISTS (
				SELECT 1 FROM vtiger_invoice inv
				INNER JOIN vtiger_crmentity ice ON ice.crmid = inv.invoiceid AND ice.deleted = 0
				WHERE inv.salesorderid = so.salesorderid
			 )
			 ORDER BY so.salesorderid ASC
			 LIMIT ' . $limit,
			$done
		);
		if (!$res) {
			return;
		}
		$count = $adb->num_rows($res);
		$fullyDone = array(
			'Delivered', 'Hoàn thành', 'Đã hoàn thành', 'Đang sử dụng', 'shipped', 'Đã giao',
		);
		for ($i = 0; $i < $count; $i++) {
			$soId = (int) $adb->query_result($res, $i, 'salesorderid');
			if ($soId <= 0) {
				continue;
			}
			try {
				$soModel = Vtiger_Record_Model::getInstanceById($soId, 'SalesOrder');
				if (!$soModel) {
					continue;
				}
				$st = trim((string) $soModel->get('sostatus'));
				if (in_array($st, $fullyDone, true)) {
					// Đơn đã xong (import hoàn thành / đã giao) → Invoice = Hoàn thành
					self::ensureCompletedInvoiceForSalesOrder($soId);
				} else {
					self::ensureInvoiceForSalesOrder($soModel);
				}
			} catch (Exception $ignore) {
			}
		}
	}

	protected static function findInvoiceIdBySalesOrder($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return 0;
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT inv.invoiceid
			 FROM vtiger_invoice inv
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = inv.invoiceid AND ce.deleted = 0
			 WHERE inv.salesorderid = ?
			 ORDER BY inv.invoiceid DESC
			 LIMIT 1',
			array($soId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return 0;
		}
		return (int) $adb->query_result($res, 0, 'invoiceid');
	}

	protected static function createInvoice($soModel, $orderNo, $invoiceStatus = 'Hóa đơn mới') {
		require_once 'modules/Invoice/helpers/OrderNotes.php';
		Invoice_OrderNotes_Helper::ensureColumns();
		$soId = (int) $soModel->getId();
		$user = Users_Record_Model::getCurrentUserModel();
		$owner = $user ? (int) $user->getId() : (int) $soModel->get('assigned_user_id');
		if ($owner <= 0) {
			$owner = 1;
		}

		$invoiceId = 0;
		$prev = array(
			'action' => isset($_REQUEST['action']) ? $_REQUEST['action'] : '',
			'module' => isset($_REQUEST['module']) ? $_REQUEST['module'] : '',
			'ajxaction' => isset($_REQUEST['ajxaction']) ? $_REQUEST['ajxaction'] : '',
		);
		$_REQUEST['action'] = 'SaveAjax';
		$_REQUEST['module'] = 'Invoice';
		$_REQUEST['ajxaction'] = 'DETAILVIEW';

		try {
			$focus = CRMEntity::getInstance('Invoice');
			$focus->mode = '';
			try {
				require_once 'modules/Invoice/helpers/CustomerContactFields.php';
				Invoice_CustomerContactFields_Helper::ensure();
			} catch (Exception $ignorePhoneField) {
				// column may already exist
			}
			$copy = array(
				'subject', 'account_id', 'contact_id', 'currency_id', 'conversion_rate',
				'bill_street', 'bill_city', 'bill_state', 'bill_code', 'bill_country', 'bill_pobox',
				'ship_street', 'ship_city', 'ship_state', 'ship_code', 'ship_country', 'ship_pobox',
				'terms_conditions', 'description',
				'mk_customer_phone', 'mk_customer_email', 'phone', 'bill_phone', 'ship_phone',
			);
			foreach ($copy as $name) {
				$value = $soModel->get($name);
				if ($value !== null && $value !== '') {
					$focus->column_fields[$name] = $value;
				}
			}
			// Ghi chú của đơn hàng (mk_list_note) là nguồn mới nhất → ưu tiên cho description.
			$soListNote = '';
			try {
				require_once 'modules/SalesOrder/helpers/ListNoteField.php';
				SalesOrder_ListNoteField_Helper::ensure();
				$soListNote = SalesOrder_ListNoteField_Helper::readNote($soId);
			} catch (Exception $ignoreNote) {
				$soListNote = '';
			}
			if ($soListNote === '') {
				$soListNote = trim((string) $soModel->get('mk_list_note'));
			}
			if ($soListNote === '') {
				$soListNote = trim((string) $soModel->get('description'));
			}
			if ($soListNote !== '') {
				$focus->column_fields['description'] = $soListNote;
			}
			// "Lưu ý" cho kho — cần copy sang Invoice để không mất khi sang Trạng thái đơn hàng.
			$soWhNote = trim((string) $soModel->get(Invoice_OrderNotes_Helper::WH_NOTE_FIELD));
			if ($soWhNote !== '') {
				$focus->column_fields[Invoice_OrderNotes_Helper::WH_NOTE_FIELD] = $soWhNote;
			}
			$subject = trim((string) $soModel->get('subject'));
			$focus->column_fields['subject'] = $subject !== '' ? $subject : ('Hóa đơn ' . $orderNo);
			$focus->column_fields['salesorder_id'] = $soId;
			$focus->column_fields['invoicestatus'] = $invoiceStatus !== '' ? $invoiceStatus : 'Hóa đơn mới';
			$focus->column_fields['invoicedate'] = date('Y-m-d');
			$due = trim((string) $soModel->get('duedate'));
			$focus->column_fields['duedate'] = $due !== '' ? $due : date('Y-m-d');
			$focus->column_fields['assigned_user_id'] = $owner;
			if (empty($focus->column_fields['currency_id'])) {
				$focus->column_fields['currency_id'] = $soModel->get('currency_id');
			}
			if ($focus->column_fields['currency_id'] === '' || $focus->column_fields['currency_id'] === null) {
				$focus->column_fields['currency_id'] = 1;
			}
			if ($focus->column_fields['conversion_rate'] === '' || $focus->column_fields['conversion_rate'] === null) {
				$focus->column_fields['conversion_rate'] = 1;
			}
			$focus->save('Invoice');
			$invoiceId = (int) $focus->id;
			if ($invoiceId > 0) {
				// Trạng thái đơn hàng dùng chung MÃ ĐƠN HÀNG (không sinh mã riêng).
				self::applySalesOrderNumberToInvoice($invoiceId, $soId);
				// Ghi chú: ghi thẳng description (bản in) + đồng bộ xuống kho.
				if ($soListNote !== '') {
					$adb0 = PearDatabase::getInstance();
					$adb0->pquery(
						'UPDATE vtiger_crmentity SET description = ?, modifiedtime = ? WHERE crmid = ? AND deleted = 0',
						array($soListNote, date('Y-m-d H:i:s'), $invoiceId)
					);
					Invoice_OrderNotes_Helper::pushPrintNoteToGoodsIssues($soId, $soListNote);
				}
				$phone = trim((string) $soModel->get('mk_customer_phone'));
				if ($phone === '') {
					$phone = trim((string) $soModel->get('bill_phone'));
				}
				$email = trim((string) $soModel->get('mk_customer_email'));
				if ($phone !== '' || $email !== '') {
					$adb = PearDatabase::getInstance();
					$sets = array();
					$params = array();
					if ($phone !== '') {
						$chk = $adb->pquery('SHOW COLUMNS FROM vtiger_invoice LIKE ?', array('mk_customer_phone'));
						if ($chk && $adb->num_rows($chk) > 0) {
							$sets[] = '`mk_customer_phone` = ?';
							$params[] = $phone;
						}
					}
					if ($email !== '') {
						$chk = $adb->pquery('SHOW COLUMNS FROM vtiger_invoice LIKE ?', array('mk_customer_email'));
						if ($chk && $adb->num_rows($chk) > 0) {
							$sets[] = '`mk_customer_email` = ?';
							$params[] = $email;
						}
					}
					if (!empty($sets)) {
						$params[] = $invoiceId;
						$adb->pquery(
							'UPDATE vtiger_invoice SET ' . implode(', ', $sets) . ' WHERE invoiceid = ?',
							$params
						);
					}
				}
			}
		} finally {
			foreach ($prev as $key => $value) {
				$_REQUEST[$key] = $value;
			}
		}

		if ($invoiceId <= 0) {
			throw new Exception('CRM không tạo được hóa đơn cho đơn ' . $orderNo . '.');
		}
		self::copyLines($soId, $invoiceId);
		self::copyTotals($soModel, $invoiceId, $invoiceStatus);
		return $invoiceId;
	}

	/**
	 * Trạng thái đơn hàng (Invoice) dùng chung MÃ ĐƠN HÀNG.
	 * Yêu cầu khách hàng: xuống Tình trạng đơn hàng vẫn lấy mã đơn hàng,
	 * không dùng mã của Tình trạng đơn hàng.
	 */
	protected static function applySalesOrderNumberToInvoice($invoiceId, $soId) {
		$invoiceId = (int) $invoiceId;
		$soId = (int) $soId;
		if ($invoiceId <= 0 || $soId <= 0) {
			return;
		}
		try {
			$adb = PearDatabase::getInstance();
			$rs = $adb->pquery(
				'SELECT salesorder_no FROM vtiger_salesorder WHERE salesorderid = ?',
				array($soId)
			);
			if (!$rs || $adb->num_rows($rs) < 1) {
				return;
			}
			$soNo = trim((string) decode_html($adb->query_result($rs, 0, 'salesorder_no')));
			if ($soNo === '') {
				return;
			}
			$adb->pquery(
				'UPDATE vtiger_invoice SET invoice_no = ? WHERE invoiceid = ?',
				array($soNo, $invoiceId)
			);
		} catch (Exception $e) {
			// best-effort — không chặn luồng tạo Trạng thái đơn hàng
		}
	}

	protected static function copyLines($soId, $invoiceId) {
		$adb = PearDatabase::getInstance();
		$adb->pquery('DELETE FROM vtiger_inventoryproductrel WHERE id = ?', array($invoiceId));
		$res = $adb->pquery(
			'SELECT * FROM vtiger_inventoryproductrel WHERE id = ? ORDER BY sequence_no ASC',
			array($soId)
		);
		if (!$res) {
			return;
		}
		$count = $adb->num_rows($res);
		$fields = $adb->getFieldsArray($res);
		$used = array();
		$columns = array();
		foreach ($fields as $field) {
			$key = strtolower((string) $field);
			if ($key === 'lineitem_id' || isset($used[$key])) {
				continue;
			}
			$used[$key] = 1;
			$columns[] = $key;
		}
		for ($i = 0; $i < $count; $i++) {
			$vals = array();
			$names = array();
			foreach ($columns as $column) {
				$names[] = $column;
				$vals[] = ($column === 'id') ? $invoiceId : $adb->query_result($res, $i, $column);
			}
			if (!$names) {
				continue;
			}
			$sql = 'INSERT INTO vtiger_inventoryproductrel (' . implode(',', $names) . ') VALUES (' . generateQuestionMarks($vals) . ')';
			$adb->pquery($sql, $vals);
		}
	}

	protected static function copyTotals($soModel, $invoiceId, $invoiceStatus = 'Hóa đơn mới') {
		$adb = PearDatabase::getInstance();
		$total = self::money($soModel->get('hdnGrandTotal'));
		if ($total == 0.0) {
			$total = self::money($soModel->get('total'));
		}
		$sub = self::money($soModel->get('hdnSubTotal'));
		if ($sub == 0.0) {
			$sub = self::money($soModel->get('subtotal'));
		}
		$adb->pquery(
			'UPDATE vtiger_invoice SET subtotal = ?, total = ?, balance = ?, invoicestatus = ? WHERE invoiceid = ?',
			array($sub, $total, $total, ($invoiceStatus !== '' ? $invoiceStatus : 'Hóa đơn mới'), $invoiceId)
		);
	}

	protected static function linesFor($soId) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT r.sequence_no, r.quantity, r.listprice, r.discount_percent, r.discount_amount, r.comment, r.productid
			 FROM vtiger_inventoryproductrel r
			 WHERE r.id = ?
			 ORDER BY r.sequence_no ASC',
			array($soId)
		);
		$lines = array();
		if (!$res) {
			return $lines;
		}
		$count = $adb->num_rows($res);
		for ($i = 0; $i < $count; $i++) {
			$productId = (int) $adb->query_result($res, $i, 'productid');
			if ($productId <= 0) {
				continue;
			}
			$comment = self::plainText($adb->query_result($res, $i, 'comment'));
			$resolved = self::resolveProductLabel($productId, $comment);
			$code = self::plainText($resolved['code']);
			$name = self::plainText($resolved['name']);
			$qty = self::money($adb->query_result($res, $i, 'quantity'));
			$gross = self::money($adb->query_result($res, $i, 'listprice'));
			// CRM listprice already includes 8% VAT. Send net (÷ 1.08), no line discount, VAT 8%.
			$price = self::netPriceFromGross($gross);
			$amount = round($qty * $price, 2);
			$vatAmount = round($amount * (self::VAT_RATE_PERCENT / 100), 2);
			$lines[] = array(
				'seq' => (int) $adb->query_result($res, $i, 'sequence_no'),
				'product_id' => $productId,
				'code' => $code,
				'name' => $name,
				'unit' => $resolved['unit'],
				'qty' => $qty,
				'price' => $price,
				'amount' => $amount,
				// Giá trị dòng theo giá listprice của CRM (đã gồm VAT) — dùng làm
				// cơ sở phân bổ chiết khấu tổng của đơn.
				'gross' => round($qty * $gross, 2),
				'discount' => 0,
				'discount_rate' => 0,
				'vat_rate' => self::VAT_RATE_PERCENT,
				'vat' => $vatAmount,
				'comment' => $comment,
			);
		}
		if (!$lines) {
			return $lines;
		}
		// Chiết khấu tổng của đơn (header) được chia cho các dòng hàng theo
		// 1 tỷ lệ % thống nhất — đúng cách kế toán chia (mỗi dòng 1 % giống nhau,
		// tiền chiết khấu mỗi dòng khác nhau theo giá trị hàng).
		$header = self::orderTotals($soId);
		self::applyOrderDiscount($lines, $header['discount'], $header['subtotal']);
		return $lines;
	}

	/**
	 * Lấy chiết khấu tổng + tiền hàng của đơn (header) trong vtiger_salesorder.
	 */
	protected static function orderTotals($soId) {
		$totals = array('discount' => 0.0, 'subtotal' => 0.0);
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT subtotal, discount_amount, discount_percent FROM vtiger_salesorder WHERE salesorderid = ?',
			array((int) $soId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return $totals;
		}
		$subtotal = self::money($adb->query_result($res, 0, 'subtotal'));
		$discount = self::money($adb->query_result($res, 0, 'discount_amount'));
		$discountPercent = self::money($adb->query_result($res, 0, 'discount_percent'));
		if ($discount <= 0 && $discountPercent > 0 && $subtotal > 0) {
			$discount = round($subtotal * $discountPercent / 100.0, 2);
		}
		$totals['discount'] = round($discount, 2);
		$totals['subtotal'] = round($subtotal, 2);
		return $totals;
	}

	/**
	 * Phân bổ chiết khấu tổng của đơn cho các dòng hàng.
	 *
	 * - Tỷ lệ % thống nhất cho cả đơn: rate = CK_tổng / tổng giá trị hàng
	 *   (đúng cách kế toán chia: mỗi dòng một % giống nhau, tiền CK mỗi dòng
	 *   khác nhau theo giá trị hàng của dòng đó).
	 * - MISA nhận đơn giá/giá trị đã trừ VAT (÷ 1.08) nên tiền chiết khấu gửi sang
	 *   cũng phải quy đổi ÷ 1.08, còn tỷ lệ % thì không đổi (tỷ lệ trên giá trị
	 *   trước VAT và sau VAT là như nhau).
	 * - Tiền CK mỗi dòng = amount(dòng) × rate → khớp đúng với cách MISA tự tính
	 *   lại từ discount_rate, tránh MISA báo lỗi dữ liệu không nhất quán.
	 * - VAT tính trên giá trị đã trừ chiết khấu: (amount − discount) × 8%.
	 * - Tổng CK các dòng = CK_tổng ÷ 1.08 và tổng thanh toán MISA = tiền hàng − CK,
	 *   khớp với tổng tiền CRM (sai số chỉ do làm tròn đơn vị đồng).
	 */
	protected static function applyOrderDiscount(array $lines, $discountGross, $subtotalGross) {
		$discountGross = round((float) $discountGross, 2);
		if ($discountGross <= 0 || !$lines) {
			return $lines;
		}
		$grossTotal = 0.0;
		foreach ($lines as $line) {
			$grossTotal += $line['gross'];
		}
		$grossTotal = round($grossTotal, 2);
		// Cơ sở chia = tổng giá trị hàng của các dòng (giá listprice CRM đã gồm VAT).
		$base = $grossTotal > 0 ? $grossTotal : round((float) $subtotalGross, 2);
		if ($base <= 0) {
			return $lines;
		}
		if ($discountGross > $base) {
			$discountGross = $base;
		}
		// Tỷ lệ % thống nhất của đơn (MISA chỉ nhận 0-100).
		$rate = round($discountGross / $base * 100.0, 6);
		if ($rate > 100) {
			$rate = 100.0;
		}
		foreach ($lines as $i => $line) {
			if ($line['gross'] <= 0) {
				$lines[$i]['discount_rate'] = $rate;
				$lines[$i]['discount'] = 0;
				$lines[$i]['vat'] = 0;
				continue;
			}
			$ckNet = round($line['amount'] * $rate / 100.0, 2);
			if ($ckNet > $line['amount']) {
				$ckNet = $line['amount'];
			}
			$lines[$i]['discount_rate'] = $rate;
			$lines[$i]['discount'] = $ckNet;
			$lines[$i]['vat'] = round(max(0.0, $line['amount'] - $ckNet) * (self::VAT_RATE_PERCENT / 100), 2);
		}
		return $lines;
	}

	/**
	 * Resolve SKU + display name for MISA (name must not fall back to code when a real name exists).
	 * @return array{code:string,name:string,unit:string}
	 */
	protected static function resolveProductLabel($productId, $comment = '') {
		$adb = PearDatabase::getInstance();
		$name = '';
		$code = '';
		$unit = 'Cái';

		$prod = $adb->pquery('SELECT productname, productcode FROM vtiger_products WHERE productid = ?', array($productId));
		if ($prod && $adb->num_rows($prod) > 0) {
			$name = trim(decode_html($adb->query_result($prod, 0, 'productname')));
			$code = trim(decode_html($adb->query_result($prod, 0, 'productcode')));
		} else {
			$svc = $adb->pquery('SELECT servicename, service_no FROM vtiger_service WHERE serviceid = ?', array($productId));
			if ($svc && $adb->num_rows($svc) > 0) {
				$name = trim(decode_html($adb->query_result($svc, 0, 'servicename')));
				$code = trim(decode_html($adb->query_result($svc, 0, 'service_no')));
			}
		}

		// ProductsServices catalog (sku / productsservicesname) — preferred display name when CRM stores code as productname.
		$psName = '';
		$psSku = '';
		$psUnit = '';
		try {
			$ps = null;
			if ($code !== '') {
				$ps = @$adb->pquery(
					'SELECT productsservicesname, sku, unit FROM vtiger_productsservices WHERE sku = ? LIMIT 1',
					array($code)
				);
			}
			if (!$ps || $adb->num_rows($ps) < 1) {
				$ps = @$adb->pquery(
					'SELECT productsservicesname, sku, unit FROM vtiger_productsservices WHERE productsservicesid = ? LIMIT 1',
					array($productId)
				);
			}
			if ($ps && $adb->num_rows($ps) > 0) {
				$psName = trim(decode_html($adb->query_result($ps, 0, 'productsservicesname')));
				$psSku = trim(decode_html($adb->query_result($ps, 0, 'sku')));
				$psUnit = trim(decode_html($adb->query_result($ps, 0, 'unit')));
			}
		} catch (Exception $e) {
			// Table may not exist on some installs.
		}
		if ($code === '' && $psSku !== '') {
			$code = $psSku;
		}
		if ($psUnit !== '') {
			$unit = $psUnit;
		}

		$comment = trim((string) $comment);
		$nameLooksLikeCode = ($name === '' || ($code !== '' && strcasecmp($name, $code) === 0));
		if ($nameLooksLikeCode && $psName !== '' && strcasecmp($psName, $code) !== 0) {
			$name = $psName;
		}
		if (($name === '' || ($code !== '' && strcasecmp($name, $code) === 0)) && $comment !== '' && strcasecmp($comment, $code) !== 0) {
			$name = $comment;
		}
		if ($code === '') {
			$code = 'SP' . $productId;
		}
		if ($name === '') {
			$name = $psName !== '' ? $psName : ($comment !== '' ? $comment : $code);
		}

		return array(
			'code' => $code,
			'name' => $name,
			'unit' => $unit !== '' ? $unit : 'Cái',
		);
	}

	protected static function taxRate($soId, $productId, $sequence) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT * FROM vtiger_inventoryproductrel WHERE id = ? AND productid = ? AND sequence_no = ? LIMIT 1',
			array($soId, $productId, $sequence)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return 0;
		}
		$row = $adb->query_result_rowdata($res, 0);
		$rate = 0;
		$seen = array();
		foreach ($row as $key => $value) {
			if (!is_string($key)) {
				continue;
			}
			$lk = strtolower($key);
			if (isset($seen[$lk]) || !preg_match('/^tax\d+$/', $lk)) {
				continue;
			}
			$seen[$lk] = 1;
			$rate += (float) $value;
		}
		return $rate;
	}

	/**
	 * VAT percent stored on the order or its quote, only when a VAT amount was calculated.
	 */
	protected static function includedVatPercent($soId) {
		$soId = (int) $soId;
		if ($soId <= 0) {
			return 0;
		}
		$adb = PearDatabase::getInstance();
		$percent = self::readVatPercent($adb, 'vtiger_salesorder', 'salesorderid', $soId);
		if ($percent <= 0) {
			$percent = self::readVatPercent($adb, 'vtiger_salesordercf', 'salesorderid', $soId);
		}
		if ($percent <= 0) {
			$quoteRs = $adb->pquery('SELECT quoteid FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
			$quoteId = ($quoteRs && $adb->num_rows($quoteRs) > 0) ? (int) $adb->query_result($quoteRs, 0, 'quoteid') : 0;
			if ($quoteId > 0) {
				$percent = self::readVatPercent($adb, 'vtiger_quotes', 'quoteid', $quoteId);
				if ($percent <= 0) {
					$percent = self::readVatPercent($adb, 'vtiger_quotescf', 'quoteid', $quoteId);
				}
			}
		}
		if ($percent <= 0 || $percent > 100) {
			return 0;
		}
		return $percent;
	}

	protected static function readVatPercent(PearDatabase $adb, $table, $idCol, $id) {
		$names = array();
		try {
			$names = $adb->getColumnNames($table);
		} catch (Exception $ignore) {
			return 0;
		}
		if (!is_array($names)) {
			return 0;
		}
		$hasPercent = false;
		$hasAmount = false;
		foreach ($names as $name) {
			$lower = strtolower((string) $name);
			if ($lower === 'mk_vat_percent') {
				$hasPercent = true;
			}
			if ($lower === 'mk_vat_amount') {
				$hasAmount = true;
			}
		}
		if (!$hasPercent && !$hasAmount) {
			return 0;
		}
		$select = array();
		if ($hasPercent) {
			$select[] = 'mk_vat_percent';
		}
		if ($hasAmount) {
			$select[] = 'mk_vat_amount';
		}
		$res = $adb->pquery(
			'SELECT ' . implode(', ', $select) . ' FROM `' . $table . '` WHERE `' . $idCol . '` = ?',
			array((int) $id)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return 0;
		}
		$amount = $hasAmount ? self::money($adb->query_result($res, 0, 'mk_vat_amount')) : 0;
		if ($amount <= 0) {
			return 0;
		}
		$percent = $hasPercent ? self::money($adb->query_result($res, 0, 'mk_vat_percent')) : 0;
		if ($percent > 0 && $percent <= 100) {
			return $percent;
		}
		return 0;
	}

	/**
	 * Dựng voucher Đơn đặt hàng (voucher_type 20 = sa_order) từ đơn hàng CRM.
	 *
	 * @param object $api
	 * @param Vtiger_Record_Model $soModel
	 * @param array $lines
	 * @param string $orgRefid
	 * @param string $orderNo
	 * @param bool $skipDictionary bỏ qua dictionary (đã có trong MISA → MISA tự map theo mã)
	 * @param bool $forceResync ép đồng bộ lại danh mục MISA
	 * @param array $stock kho xuất (guid/code/name) — bắt buộc để MISA không tự
	 *                    dùng kho mặc định (kho chính) khi đơn đi từ kho phụ.
	 * @return array
	 */
	protected static function buildVoucher($api, $soModel, array $lines, $orgRefid, $orderNo, $skipDictionary = false, $forceResync = false, $stock = null) {
		$soId = (int) $soModel->getId();
		$party = self::party($soModel);
		$today = date('Y-m-d');
		$now = date('Y-m-d\TH:i:s.000P');
		$sub = 0;
		$vat = 0;
		$discount = 0;
		$details = array();
		$dictionary = array();

		// 1) Tra danh mục MISA để lấy GUID thật (tránh MISA tự tạo trùng mã).
		$catalog = self::resolveCatalog($api, $party, $lines, $forceResync);

		// 2) Khách hàng: có trong danh mục MISA → dùng GUID + thông tin gốc của MISA.
		//    Chưa có → để MISA tự tạo (đưa vào dictionary).
		$partyGuid = self::guidFrom('party-' . $party['key']);
		$partyCode = $party['code'];
		$partyName = $party['name'];
		$partyAddress = $party['address'];
		$partyTax = $party['tax'];
		$partyInCatalog = !empty($catalog['party']);
		$partyBranch = '';
		if ($partyInCatalog) {
			$partyGuid = (string) $catalog['party']['cguid'];
			$partyCode = self::plainText($catalog['party']['ccode']);
			// Danh mục đọc từ DB qua to_html() → có thể còn entity, phải giải mã.
			$partyName = self::plainText($catalog['party']['cname']);
			if (trim((string) $catalog['party']['caddress']) !== '') {
				$partyAddress = self::plainText($catalog['party']['caddress']);
			}
			$partyTax = self::plainText($catalog['party']['ctax']);
			$partyBranch = (string) $catalog['party']['cbranch'];
		}
		// Chỉ đẩy danh mục khách hàng khi MISA thực sự chưa có (đồng bộ thành công + không tìm thấy).
		// Nếu không đồng bộ được danh mục thì tuyệt đối không gửi dictionary để tránh
		// MISA tự tạo trùng mã → lỗi "Mã danh mục đã tồn tại trên AMIS Kế toán".
		if (!$skipDictionary && !$partyInCatalog && !empty($catalog['synced'])) {
			$dictionary[] = self::partyDictionary($partyGuid, $partyCode, $partyName, $partyAddress, $partyTax);
		}

		// 3) Chi nhánh lập chứng từ (MISA cần branch_id ở cấp voucher).
		$branchId = $partyBranch !== '' ? $partyBranch : '';
		if ($branchId === '' && !empty($catalog['branch'])) {
			$branchId = (string) $catalog['branch']['cguid'];
		}

		foreach ($lines as $line) {
			$sub += $line['amount'];
			$vat += $line['vat'];
			$discount += $line['discount'];
			$itemId = self::guidFrom('item-' . $line['product_id']);
			$detailId = self::guidFrom('line-' . $soId . '-' . $line['seq']);
			$unitName = !empty($line['unit']) ? self::plainText($line['unit']) : 'Cái';

			// Hàng hóa: có trong danh mục MISA → dùng GUID thật; chưa có → để MISA tạo.
			$itemRow = isset($catalog['items'][$line['code']]) ? $catalog['items'][$line['code']] : null;
			$itemCode = $line['code'];
			$itemName = $line['name'];
			if ($itemRow) {
				$itemId = (string) $itemRow['cguid'];
				$itemCode = self::plainText($itemRow['ccode']);
				// Danh mục đọc từ DB qua to_html() → có thể còn entity, phải giải mã.
				if (trim((string) $itemRow['cname']) !== '') {
					$itemName = self::plainText($itemRow['cname']);
				}
			}

			// Đơn vị tính: lấy unit_id thật nếu có trong danh mục.
			$unitRow = isset($catalog['units'][$unitName]) ? $catalog['units'][$unitName] : null;
			$unitId = $unitRow ? (string) $unitRow['cguid'] : '';
			if ($unitId === '' && $itemRow && trim((string) $itemRow['cunit']) !== '') {
				// Dùng đơn vị tính chính của chính vật tư trên MISA.
				$unitId = (string) $itemRow['cunit'];
				if (trim((string) $itemRow['cuname']) !== '') {
					$unitName = self::plainText($itemRow['cuname']);
				}
			}

			$detail = array(
				'ref_detail_id' => $detailId,
				'refid' => $orgRefid,
				'inventory_item_id' => $itemId,
				'inventory_item_code' => $itemCode,
				'inventory_item_name' => $itemName,
				'inventory_item_type' => 0,
				'description' => $line['name'],
				'sort_order' => $line['seq'] > 0 ? $line['seq'] : 1,
				'quantity' => $line['qty'],
				'main_quantity' => $line['qty'],
				'main_convert_rate' => 1,
				'unit_price' => $line['price'],
				'main_unit_price' => $line['price'],
				'unit_name' => $unitName,
				'main_unit_name' => $unitName,
				'amount_oc' => $line['amount'],
				'amount' => $line['amount'],
				'discount_rate' => $line['discount_rate'],
				'discount_amount_oc' => $line['discount'],
				'discount_amount' => $line['discount'],
				'vat_rate' => $line['vat_rate'],
				'vat_amount_oc' => $line['vat'],
				'vat_amount' => $line['vat'],
				'exchange_rate_operator' => '*',
				'account_object_id' => $partyGuid,
				'account_object_code' => $partyCode,
				'account_object_name' => $partyName,
				'account_object_address' => $partyAddress,
				'is_promotion' => false,
				'is_description' => false,
				'crm_id' => (string) $line['product_id'],
				'state' => 0,
			);
			if ($unitId !== '') {
				$detail['unit_id'] = $unitId;
				$detail['main_unit_id'] = $unitId;
			}
			$details[] = $detail;

			// Chỉ đẩy danh mục vật tư khi MISA chưa có (đẩy cả khi đã có sẽ gây trùng mã).
			// MISA yêu cầu bắt buộc unit_id + unit_name khi sinh danh mục vật tư.
			if (!$skipDictionary && !$itemRow && !empty($catalog['synced'])) {
				$itemDict = array(
					'dictionary_type' => 3,
					'inventory_item_id' => $itemId,
					'inventory_item_code' => $itemCode,
					'inventory_item_name' => $itemName,
					'inventory_item_type' => 0,
					'unit_name' => $unitName,
					'inactive' => false,
				);
				if ($unitId !== '') {
					$itemDict['unit_id'] = $unitId;
				}
				$dictionary[] = $itemDict;
			}
		}

		// Tổng thanh toán = tổng tiền hàng (net) − chiết khấu + VAT.
		$grand = round($sub - $discount + $vat, 2);
		// Kho xuất của đơn: gửi ở từng dòng chi tiết.
		// Nếu thiếu kho, MISA tự dùng kho mặc định của công ty (kho chính).
		$hasStock = is_array($stock) && isset($stock['guid']) && trim((string) $stock['guid']) !== '';
		if ($hasStock) {
			foreach ($details as $dk => $detailRow) {
				$details[$dk]['stock_id'] = $stock['guid'];
				$details[$dk]['stock_code'] = $stock['code'];
				$details[$dk]['stock_name'] = $stock['name'];
			}
		}
		// voucher_type 20 = Đơn đặt hàng (sa_order); reftype 3520 = Đơn đặt hàng AMIS.
		$voucher = array(
			'voucher_type' => 20,
			'org_refid' => $orgRefid,
			'org_refno' => $orderNo,
			'org_reftype' => 3520,
			'org_reftype_name' => 'Đơn đặt hàng',
			'reftype' => 3520,
			'refdate' => $today,
			'crm_id' => (string) $soId,
			'currency_id' => 'VND',
			'exchange_rate' => 1,
			'account_object_id' => $partyGuid,
			'account_object_code' => $partyCode,
			'account_object_name' => $partyName,
			'account_object_address' => $partyAddress,
			'account_object_tax_code' => $partyTax,
			'journal_memo' => 'Đơn đặt hàng từ CRM ' . $orderNo,
			'total_sale_amount_oc' => round($sub, 2),
			'total_sale_amount' => round($sub, 2),
			'total_discount_amount_oc' => round($discount, 2),
			'total_discount_amount' => round($discount, 2),
			'total_vat_amount_oc' => round($vat, 2),
			'total_vat_amount' => round($vat, 2),
			'total_amount_oc' => $grand,
			'total_amount' => $grand,
			// 0: Không chiết khấu, 1: Chiết khấu theo mặt hàng (mỗi dòng đã có discount_rate).
			'discount_type' => $discount > 0 ? 1 : 0,
			'discount_rate_voucher' => 0,
			'status' => 0,
			'delivered_status' => 0,
			'is_invoiced' => false,
			'due_day' => 0,
			'created_date' => $now,
			'modified_date' => $now,
			'detail' => $details,
		);
		if ($branchId !== '') {
			$voucher['branch_id'] = $branchId;
		}
		// Kho xuất ở cấp chứng từ: MISA đọc kho từ đầu chứng từ (nếu thiếu sẽ
		// mặc định về kho chính) → đơn từ kho phụ sẽ hiện đúng kho phụ.
		if ($hasStock) {
			$voucher['stock_id'] = $stock['guid'];
			$voucher['stock_code'] = $stock['code'];
			$voucher['stock_name'] = $stock['name'];
		}
		$result = array('voucher' => $voucher, 'dictionary' => $dictionary);
		if (empty($catalog['synced'])) {
			// Không lấy được danh mục MISA → không dám gửi GUID bịa + dictionary
			// (sẽ gây lỗi "Mã danh mục đã tồn tại trên AMIS Kế toán").
			$result['catalog_error'] = 'Chưa đồng bộ được danh mục MISA (khách hàng, vật tư, đơn vị tính). '
				. 'Vui lòng kiểm tra kết nối MISA rồi thử lại, để tránh tạo trùng mã danh mục trên AMIS Kế toán.';
		}
		return $result;
	}

	/**
	 * Đồng bộ danh mục MISA cho phiếu nhập hàng (nhà cung cấp / vật tư / đơn vị tính / chi nhánh).
	 *
	 * @param object $api
	 * @param string $vendorCode
	 * @param string $vendorName
	 * @param string $tax
	 * @param array $lines
	 * @return array
	 */
	protected static function resolvePurchaseCatalog($api, $vendorCode, $vendorName, $tax, array $lines, $forceResync = false) {
		require_once 'modules/Invoice/models/MisaCatalog.php';
		$out = array('vendor' => null, 'items' => array(), 'units' => array(), 'branch' => null, 'synced' => false);
		try {
			Invoice_MisaCatalog::install();
			$needSync = $forceResync
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_OBJECT)
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_ITEM);
			if ($needSync) {
				Invoice_MisaCatalog::syncAll($api, $forceResync);
			}
			$out['synced'] = Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_OBJECT);
			$out['vendor'] = Invoice_MisaCatalog::find(
				Invoice_MisaCatalog::TYPE_OBJECT,
				$vendorCode,
				$vendorName,
				$tax
			);
		foreach ($lines as $line) {
			$itemCode = self::plainText(isset($line['sku']) ? $line['sku'] : '');
			$itemName = self::plainText(isset($line['name']) ? $line['name'] : '');
			if ($itemCode !== '' && $itemCode !== '—' && !isset($out['items'][$itemCode])) {
				$row = Invoice_MisaCatalog::find(Invoice_MisaCatalog::TYPE_ITEM, $itemCode, $itemName, '');
				if ($row) {
					$out['items'][$itemCode] = $row;
				}
			}
			$unitName = self::plainText(isset($line['unit']) ? $line['unit'] : '');
			if ($unitName !== '' && !isset($out['units'][$unitName])) {
				$unitRow = Invoice_MisaCatalog::findUnit($unitName);
				if ($unitRow) {
					$out['units'][$unitName] = $unitRow;
				}
			}
		}
			$out['branch'] = Invoice_MisaCatalog::defaultBranch();
		} catch (Exception $e) {
			$out['vendor'] = null;
		}
		return $out;
	}

	/**
	 * Bản ghi danh mục đối tượng (đẩy lên MISA để MISA tự tạo mới khi CRM chưa có).
	 * @return array
	 */
	protected static function partyDictionary($guid, $code, $name, $address, $tax) {
		return array(
			'dictionary_type' => 1,
			'account_object_id' => $guid,
			'account_object_type' => 0,
			'is_customer' => true,
			'is_vendor' => false,
			'is_employee' => false,
			'inactive' => false,
			'account_object_code' => $code,
			'account_object_name' => $name,
			'address' => $address,
			'company_tax_code' => $tax,
			'country' => 'Việt Nam',
		);
	}

	/**
	 * Đồng bộ danh mục MISA (nếu cần) rồi tra ra: khách hàng, hàng hóa, đơn vị tính, chi nhánh.
	 *
	 * @param object $api
	 * @param array $party
	 * @param array $lines
	 * @return array
	 */
	protected static function resolveCatalog($api, array $party, array $lines, $forceResync = false) {
		require_once 'modules/Invoice/models/MisaCatalog.php';
		$out = array('party' => null, 'items' => array(), 'units' => array(), 'branch' => null, 'synced' => false);
		try {
			Invoice_MisaCatalog::install();
			// Đồng bộ khi chưa có cache danh mục (lần đầu), cache đã cũ, hoặc bị ép đồng bộ lại.
			$needSync = $forceResync
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_OBJECT)
				|| !Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_ITEM);
			if ($needSync) {
				Invoice_MisaCatalog::syncAll($api, $forceResync);
			}
			// Chỉ coi là "đã tra" khi danh mục đối tượng thực sự được đồng bộ thành công.
			// Nếu không, tuyệt đối không gửi dictionary (tránh MISA tự tạo trùng mã).
			$out['synced'] = Invoice_MisaCatalog::isSynced(Invoice_MisaCatalog::TYPE_OBJECT);
			$out['party'] = Invoice_MisaCatalog::find(
				Invoice_MisaCatalog::TYPE_OBJECT,
				$party['code'],
				$party['name'],
				$party['tax']
			);
			foreach ($lines as $line) {
				$code = trim((string) $line['code']);
				if ($code !== '' && !isset($out['items'][$code])) {
					$row = Invoice_MisaCatalog::find(Invoice_MisaCatalog::TYPE_ITEM, $code, $line['name'], '');
					if ($row) {
						$out['items'][$code] = $row;
					}
				}
				$unitName = trim((string) $line['unit']);
				if ($unitName !== '' && !isset($out['units'][$unitName])) {
					$unitRow = Invoice_MisaCatalog::findUnit($unitName);
					if ($unitRow) {
						$out['units'][$unitName] = $unitRow;
					}
				}
			}
			$out['branch'] = Invoice_MisaCatalog::defaultBranch();
		} catch (Exception $e) {
			// Danh mục không lấy được → vẫn gửi voucher (MISA sẽ tự map theo mã).
			$out['party'] = null;
		}
		return $out;
	}

	protected static function party($soModel) {
		$accountId = (int) $soModel->get('account_id');
		$contactId = (int) $soModel->get('contact_id');
		$name = '';
		$tax = '';
		$address = self::plainText(implode(', ', array_filter(array(
			trim((string) $soModel->get('bill_street')),
			trim((string) $soModel->get('bill_city')),
			trim((string) $soModel->get('bill_state')),
		))));
		if ($accountId > 0) {
			$account = Vtiger_Record_Model::getInstanceById($accountId, 'Accounts');
			if ($account) {
				$name = self::plainText($account->get('accountname'));
			}
			$adb = PearDatabase::getInstance();
			$res = $adb->pquery('SELECT siccode FROM vtiger_account WHERE accountid = ?', array($accountId));
			if ($res && $adb->num_rows($res) > 0) {
				$tax = self::plainText($adb->query_result($res, 0, 'siccode'));
			}
		}
		if ($name === '' && $contactId > 0) {
			$contact = Vtiger_Record_Model::getInstanceById($contactId, 'Contacts');
			if ($contact) {
				$name = self::plainText($contact->get('firstname') . ' ' . $contact->get('lastname'));
			}
		}
		if ($name === '') {
			$name = self::plainText($soModel->get('subject'));
		}
		if ($name === '') {
			$name = 'Khách hàng';
		}
		$key = $accountId > 0 ? ('a' . $accountId) : ('c' . $contactId);
		$code = '';
		$adb = PearDatabase::getInstance();
		if ($accountId > 0) {
			$accRs = $adb->pquery(
				'SELECT account_no, siccode FROM vtiger_account WHERE accountid = ? LIMIT 1',
				array($accountId)
			);
			if ($accRs && $adb->num_rows($accRs) > 0) {
				$code = self::plainText($adb->query_result($accRs, 0, 'account_no'));
				if ($tax === '') {
					$tax = self::plainText($adb->query_result($accRs, 0, 'siccode'));
				}
			}
		}
		if ($code === '' && $contactId > 0) {
			$ctRs = $adb->pquery(
				'SELECT contact_no FROM vtiger_contactdetails WHERE contactid = ? LIMIT 1',
				array($contactId)
			);
			if ($ctRs && $adb->num_rows($ctRs) > 0) {
				$code = self::plainText($adb->query_result($ctRs, 0, 'contact_no'));
			}
		}
		if ($code === '') {
			$code = $accountId > 0 ? ('KH' . $accountId) : ('KH' . ($contactId > 0 ? $contactId : $soModel->getId()));
		}
		return array(
			'key' => $key,
			'code' => $code,
			'name' => $name,
			'address' => $address,
			'tax' => $tax,
		);
	}

	/**
	 * Chuẩn hoá text tiếng Việt trước khi gửi MISA.
	 *
	 * Quan trọng: dữ liệu cũ / bản chưa vá lõi có thể còn HTML entity trong DB
	 * (to_html() cũ dùng htmlentities → "Hà Nội" thành "H&agrave; Nội"). Nếu đẩy
	 * thẳng lên MISA thì MISA hiện đúng chuỗi entity → lỗi font. Hàm này giải mã
	 * entity (nhiều vòng), sửa mojibake và chuẩn hoá Unicode NFC.
	 *
	 * @param mixed $value
	 * @return string
	 */
	protected static function plainText($value) {
		if (is_array($value)) {
			$out = array();
			foreach ($value as $key => $item) {
				$out[$key] = self::plainText($item);
			}
			return $out;
		}
		$text = trim((string) $value);
		if ($text === '') {
			return '';
		}
		require_once 'modules/Vtiger/helpers/NkApi/TextHelper.php';
		return NkApi_TextHelper::sanitize($text);
	}

	protected static function ensureStatuses() {
		$module = Vtiger_Module_Model::getInstance('Invoice');
		$field = $module ? Vtiger_Field_Model::getInstance('invoicestatus', $module) : null;
		if (!$field) {
			return;
		}
		$existing = $field->getPicklistValues();
		$need = array(
			self::STATUS_WAIT,
			self::STATUS_OK,
			self::STATUS_NO,
			self::STATUS_DONE,
			self::STATUS_WH_WAIT,
			self::STATUS_WH_PICK,
			self::STATUS_WH_PACK,
			self::STATUS_WH_SHIP,
			'Hóa đơn mới',
			'Đã phát hành',
			'Đợi gửi',
			'Đang gửi',
			'Phát hành lỗi',
			'Hóa đơn đã hủy',
			'Từ chối',
			'Đã hủy',
		);
		$missing = array();
		foreach ($need as $label) {
			$found = false;
			if (is_array($existing)) {
				foreach ($existing as $key => $value) {
					if ((string) $key === $label || (string) $value === $label) {
						$found = true;
						break;
					}
				}
			}
			if (!$found) {
				$missing[] = $label;
			}
		}
		if (!$missing) {
			return;
		}
		try {
			require_once 'modules/Settings/Picklist/models/Module.php';
			require_once 'modules/Settings/Picklist/models/Field.php';
			$settings = Settings_Picklist_Module_Model::getInstance('Invoice');
			$fieldModel = Settings_Picklist_Field_Model::getInstanceFromFieldObject($field);
			$roles = array();
			$adb = PearDatabase::getInstance();
			$res = $adb->pquery('SELECT roleid FROM vtiger_role', array());
			if ($res) {
				for ($i = 0; $i < $adb->num_rows($res); $i++) {
					$roles[] = $adb->query_result($res, $i, 'roleid');
				}
			}
			foreach ($missing as $label) {
				$settings->addPickListValues($fieldModel, $label, $roles, '');
			}
		} catch (Exception $e) {
			// Trạng thái vẫn được ghi trên hóa đơn nếu picklist chưa nhận giá trị mới.
		}
	}

	protected static function setInvoiceStatus($invoiceId, $status) {
		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			return;
		}
		PearDatabase::getInstance()->pquery(
			'UPDATE vtiger_invoice SET invoicestatus = ? WHERE invoiceid = ?',
			array($status, $invoiceId)
		);
	}

	protected static function saveLink($soId, $invoiceId, $orgRefid, $status, $message, $refno, $invoiceRefId = '', $invoiceNo = '') {
		$adb = PearDatabase::getInstance();
		self::install($adb);
		$now = date('Y-m-d H:i:s');
		$found = $adb->pquery('SELECT salesorderid FROM mk_misa_voucher WHERE salesorderid = ?', array($soId));
		if ($found && $adb->num_rows($found) > 0) {
			if ($orgRefid === '') {
				// Không ghi đè org_refid đã có; giữ luôn refid/số hóa đơn MISA nếu có.
				$adb->pquery(
					'UPDATE mk_misa_voucher SET invoiceid = ?, status = ?, message = ?, misa_refno = ?, misa_invoice_refid = COALESCE(NULLIF(?, \'\'), misa_invoice_refid), misa_invoice_no = COALESCE(NULLIF(?, \'\'), misa_invoice_no), updated_at = ? WHERE salesorderid = ?',
					array($invoiceId, $status, $message, $refno, $invoiceRefId, $invoiceNo, $now, $soId)
				);
				return;
			}
			$adb->pquery(
				'UPDATE mk_misa_voucher SET invoiceid = ?, org_refid = ?, status = ?, message = ?, misa_refno = ?, misa_invoice_refid = COALESCE(NULLIF(?, \'\'), misa_invoice_refid), misa_invoice_no = COALESCE(NULLIF(?, \'\'), misa_invoice_no), updated_at = ? WHERE salesorderid = ?',
				array($invoiceId, $orgRefid, $status, $message, $refno, $invoiceRefId, $invoiceNo, $now, $soId)
			);
			return;
		}
		$adb->pquery(
			'INSERT INTO mk_misa_voucher (salesorderid, invoiceid, org_refid, status, message, misa_refno, misa_invoice_refid, misa_invoice_no, updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
			array($soId, $invoiceId, $orgRefid, $status, $message, $refno, $invoiceRefId, $invoiceNo, $now)
		);
	}

	/**
	 * Ghi log callback / thao tác MISA để tra cứu khi trạng thái không đổi.
	 */
	public static function logCallback($source, $refKey, $payload) {
		try {
			$adb = PearDatabase::getInstance();
			self::install($adb);
			$json = is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
			if ($json === false) {
				$json = '';
			}
			if (strlen($json) > 60000) {
				$json = substr($json, 0, 60000);
			}
			$adb->pquery(
				'INSERT INTO mk_misa_callback_log (source, ref_key, payload, created_at) VALUES (?,?,?,?)',
				array((string) $source, substr((string) $refKey, 0, 128), $json, date('Y-m-d H:i:s'))
			);
		} catch (Exception $e) {
			// Log lỗi không được chặn luồng chính.
		} catch (Error $e) {
			// ignore
		}
	}

	public static function invoiceLabelForSalesOrder($soId) {
		self::install();
		$row = self::findBySalesOrder((int) $soId);
		if (!$row) {
			return '';
		}
		if ($row['status'] === 'published') {
			return self::STATUS_DONE;
		}
		return self::invoiceStatusOf((int) $row['invoiceid']);
	}

	protected static function findBySalesOrder($soId) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SELECT * FROM mk_misa_voucher WHERE salesorderid = ?', array($soId));
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return $adb->query_result_rowdata($res, 0);
	}

	protected static function invoiceStatusOf($invoiceId) {
		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			return '';
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SELECT invoicestatus FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
		if (!$res || $adb->num_rows($res) < 1) {
			return '';
		}
		return trim((string) decode_html($adb->query_result($res, 0, 'invoicestatus')));
	}

	protected static function findByOrgRefid($orgRefid) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SELECT * FROM mk_misa_voucher WHERE org_refid = ? LIMIT 1', array($orgRefid));
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		return $adb->query_result_rowdata($res, 0);
	}

	protected static function invoiceNo($invoiceId) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SELECT invoice_no FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
		if (!$res || $adb->num_rows($res) < 1) {
			return '';
		}
		return trim((string) decode_html($adb->query_result($res, 0, 'invoice_no')));
	}

	public static function guidFrom($seed) {
		$h = md5('nk-misa-act-' . $seed);
		$h[12] = '4';
		$variant = hexdec($h[16]);
		$h[16] = dechex(($variant & 0x3) | 0x8);
		return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12);
	}

	protected static function money($value) {
		if (is_string($value)) {
			$value = str_replace(array(' ', ','), array('', ''), $value);
		}
		return (float) $value;
	}

	/**
	 * CRM unit price is VAT-inclusive. MISA line is net (÷ 1.08) with VAT 8%.
	 */
	protected static function netPriceFromGross($gross) {
		$gross = (float) $gross;
		if ($gross == 0.0) {
			return 0.0;
		}
		return round($gross / self::VAT_GROSS_DIVISOR, 2);
	}
}
