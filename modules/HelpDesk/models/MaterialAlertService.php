<?php
/**
 * Cảnh báo nguyên liệu — lớp 1.
 * Ngưỡng để trống thì không bắn cảnh báo định lượng.
 */
class HelpDesk_MaterialAlertService {

	public static function install() {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_nl_settings (
				setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
				setting_value VARCHAR(64) NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			array()
		);
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS mk_nl_alerts (
				id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				code VARCHAR(8) NOT NULL,
				contact_id INT UNSIGNED NOT NULL DEFAULT 0,
				title VARCHAR(255) NOT NULL,
				detail TEXT NULL,
				status VARCHAR(16) NOT NULL DEFAULT \'new\',
				result_note TEXT NULL,
				evidence_ref VARCHAR(255) NULL,
				next_task VARCHAR(255) NULL,
				next_owner VARCHAR(128) NULL,
				next_due DATE NULL,
				snooze_until DATE NULL,
				opened_at DATETIME NOT NULL,
				closed_at DATETIME NULL,
				KEY idx_nl_open (code, contact_id, status)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			array()
		);
		$ownerCol = $adb->pquery("SHOW COLUMNS FROM mk_nl_alerts LIKE 'next_owner'", array());
		if (!$ownerCol || $adb->num_rows($ownerCol) < 1) {
			$adb->pquery('ALTER TABLE mk_nl_alerts ADD COLUMN next_owner VARCHAR(128) NULL AFTER next_task', array());
		}
	}

	/**
	 * Mỗi mã NL = một thẻ cấu hình (bật/tắt + ngưỡng nếu có).
	 * Chỉ mã CRM đã có dữ liệu để quét.
	 */
	public static function setupCards() {
		return array(
			array(
				'code' => 'NL01', 'group' => 'Tiếp nhận & mua lần đầu',
				'label' => 'Khách mới chưa liên hệ',
				'from' => 'Contacts + cuộc gọi',
				'hint' => 'Bật rồi điền số giờ SLA. Để trống ngưỡng thì không báo dù đã bật.',
				'fields' => array(
					array('key' => 'sla_first_contact_hours', 'label' => 'SLA liên hệ đầu', 'placeholder' => 'Ví dụ 24', 'suffix' => 'giờ'),
				),
			),
			array(
				'code' => 'NL02', 'group' => 'Tiếp nhận & mua lần đầu',
				'label' => 'Đã học nhưng chưa mua nguyên liệu',
				'from' => 'Tag đã học + Sales Order',
				'hint' => 'Bật rồi điền số ngày sau buổi học mà chưa có đơn giao.',
				'fields' => array(
					array('key' => 'follow_after_class_days', 'label' => 'Ngày theo dõi sau học', 'placeholder' => 'Ví dụ 14', 'suffix' => 'ngày'),
				),
			),
			array(
				'code' => 'NL03', 'group' => 'Tiếp nhận & mua lần đầu',
				'label' => 'Nhiệm vụ quá hạn',
				'from' => 'Nhiệm vụ / lịch Activity',
				'hint' => 'Bật thì báo khi nhiệm vụ quá hạn chưa hoàn thành. Không cần ngưỡng số.',
				'fields' => array(),
			),
			array(
				'code' => 'NL04', 'group' => 'Tiếp nhận & mua lần đầu',
				'label' => 'Cơ hội mở thiếu bước tiếp theo',
				'from' => 'Cơ hội (Potential)',
				'hint' => 'Bật thì báo khi opp còn mở mà chưa có nhiệm vụ/lịch kế tiếp.',
				'fields' => array(),
			),
			array(
				'code' => 'NL05', 'group' => 'Tiếp nhận & mua lần đầu',
				'label' => 'Báo giá sắp/quá hạn',
				'from' => 'Quotes',
				'hint' => 'Bật thì luôn báo báo giá đã quá hạn. Điền số ngày để nhắc trước hạn.',
				'fields' => array(
					array('key' => 'quote_remind_days', 'label' => 'Nhắc trước hết hạn', 'placeholder' => 'Ví dụ 3', 'suffix' => 'ngày'),
				),
			),
			array(
				'code' => 'NL06', 'group' => 'Tiếp nhận & mua lần đầu',
				'label' => 'Chờ thanh toán quá hẹn',
				'from' => 'Sales Order chờ thanh toán',
				'hint' => 'Bật thì báo đơn quá hạn thanh toán (theo due date).',
				'fields' => array(),
			),
			array(
				'code' => 'NL07', 'group' => 'Tiếp nhận & mua lần đầu',
				'label' => 'Mua lần đầu chưa mua lần hai',
				'from' => 'Sales Order đã giao',
				'hint' => 'Bật rồi điền số ngày sau đơn đầu mà chưa có đơn thứ hai.',
				'fields' => array(
					array('key' => 'second_purchase_days', 'label' => 'Ngày chờ mua lần hai', 'placeholder' => 'Ví dụ 30', 'suffix' => 'ngày'),
				),
			),
			array(
				'code' => 'NL08', 'group' => 'Mua lại & giảm mua',
				'label' => 'Sắp đến kỳ mua lại',
				'from' => 'Lịch sử đơn + khoảng cách mua',
				'hint' => 'Bật rồi điền số ngày nhắc trước kỳ mua điển hình của khách.',
				'fields' => array(
					array('key' => 'reorder_lead_days', 'label' => 'Nhắc trước kỳ mua', 'placeholder' => 'Ví dụ 5', 'suffix' => 'ngày'),
				),
			),
			array(
				'code' => 'NL09', 'group' => 'Mua lại & giảm mua',
				'label' => 'Quá kỳ mua lại',
				'from' => 'Lịch sử đơn + dung sai',
				'hint' => 'Bật rồi điền số ngày dung sai sau kỳ mua điển hình.',
				'fields' => array(
					array('key' => 'reorder_grace_days', 'label' => 'Dung sai quá kỳ', 'placeholder' => 'Ví dụ 7', 'suffix' => 'ngày'),
				),
			),
			array(
				'code' => 'NL10', 'group' => 'Mua lại & giảm mua',
				'label' => 'Tổng sản lượng/doanh thu giảm',
				'from' => 'Doanh thu 90 ngày SO',
				'hint' => 'Bật rồi điền % giảm so với 90 ngày trước (cùng ngưỡng dùng cho NL11).',
				'fields' => array(
					array('key' => 'drop_ratio', 'label' => 'Ngưỡng giảm', 'placeholder' => 'Ví dụ 30', 'suffix' => '%'),
				),
			),
			array(
				'code' => 'NL11', 'group' => 'Mua lại & giảm mua',
				'label' => 'Một SKU/nhóm hàng giảm',
				'from' => 'Dòng hàng SO (SKU)',
				'hint' => 'Dùng chung % giảm với NL10. Bật NL11 riêng nếu muốn báo theo mặt hàng.',
				'fields' => array(
					array('key' => 'drop_ratio', 'label' => 'Ngưỡng giảm (chung NL10)', 'placeholder' => 'Ví dụ 30', 'suffix' => '%', 'shared' => 1),
				),
			),
			array(
				'code' => 'NL12', 'group' => 'Mua lại & giảm mua',
				'label' => 'Khách lớn có rủi ro',
				'from' => 'Hạng Bạc/Vàng + NL09–11',
				'hint' => 'Bật rồi điền ngưỡng doanh thu 90 ngày để xếp Bạc/Vàng. Chỉ báo khi khách lớn đang có NL09–11.',
				'fields' => array(
					array('key' => 'tier_silver', 'label' => 'Hạng Bạc từ', 'placeholder' => 'Ví dụ 20000000', 'suffix' => 'đ / 90 ngày'),
					array('key' => 'tier_gold', 'label' => 'Hạng Vàng từ', 'placeholder' => 'Ví dụ 50000000', 'suffix' => 'đ / 90 ngày'),
				),
			),
			array(
				'code' => 'NL16', 'group' => 'Giao hàng & khiếu nại',
				'label' => 'Giao trễ',
				'from' => 'Sales Order / phiếu xuất quá hạn giao',
				'hint' => 'Bật thì báo đơn giao trễ (khi CRM có dữ liệu xuất kho).',
				'fields' => array(),
			),
			array(
				'code' => 'NL17', 'group' => 'Giao hàng & khiếu nại',
				'label' => 'Giao thiếu/sai/hư/trả',
				'from' => 'HelpDesk sự cố giao',
				'hint' => 'Bật thì báo phiếu sự cố hàng/giao đang mở.',
				'fields' => array(),
			),
			array(
				'code' => 'NL18', 'group' => 'Giao hàng & khiếu nại',
				'label' => 'Sự cố giao hàng lặp lại',
				'from' => 'NL16 lặp theo khách',
				'hint' => 'Bật rồi điền số đơn giao trễ tối thiểu để gom thành việc lặp lại.',
				'fields' => array(
					array('key' => 'repeat_incident_count', 'label' => 'Số đơn trễ tối thiểu', 'placeholder' => 'Ví dụ 3', 'suffix' => 'đơn'),
				),
			),
			array(
				'code' => 'NL19', 'group' => 'Giao hàng & khiếu nại',
				'label' => 'Khiếu nại quá hạn',
				'from' => 'HelpDesk khiếu nại',
				'hint' => 'Bật rồi điền số giờ chưa phản hồi thì báo.',
				'fields' => array(
					array('key' => 'complaint_reply_hours', 'label' => 'SLA phản hồi khiếu nại', 'placeholder' => 'Ví dụ 24', 'suffix' => 'giờ'),
				),
			),
		);
	}

	/** @deprecated dùng setupCards — giữ để tương thích chỗ cũ */
	public static function settingFields() {
		$out = array();
		foreach (self::setupCards() as $card) {
			foreach ($card['fields'] as $field) {
				if (!empty($field['shared'])) {
					continue;
				}
				$out[] = array(
					'group' => $card['group'],
					'key' => $field['key'],
					'label' => $field['label'],
					'hint' => $card['hint'],
					'placeholder' => $field['placeholder'],
				);
			}
		}
		return $out;
	}

	public static function getSettings() {
		self::install();
		$adb = PearDatabase::getInstance();
		$out = array();
		foreach (self::setupCards() as $card) {
			$out['nl_on_' . $card['code']] = '';
			foreach ($card['fields'] as $field) {
				$out[$field['key']] = '';
			}
		}
		$res = $adb->pquery('SELECT setting_key, setting_value FROM mk_nl_settings', array());
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$out[$row['setting_key']] = (string) $row['setting_value'];
			}
		}
		return $out;
	}

	public static function saveSettings(array $payload) {
		self::install();
		$adb = PearDatabase::getInstance();
		$allowed = array();
		foreach (self::setupCards() as $card) {
			$allowed['nl_on_' . $card['code']] = 'flag';
			foreach ($card['fields'] as $field) {
				$allowed[$field['key']] = 'num';
			}
		}
		foreach ($payload as $key => $value) {
			if (!isset($allowed[$key])) {
				continue;
			}
			$value = trim((string) $value);
			if ($allowed[$key] === 'flag') {
				$value = ($value === '1' || $value === 'true' || $value === 'on') ? '1' : '0';
			} else {
				if ($value !== '' && !is_numeric(str_replace(',', '.', $value))) {
					throw new Exception('Mỗi ô ngưỡng phải là số hoặc để trống.');
				}
				if ($key === 'drop_ratio' && $value !== '') {
					$percent = (float) str_replace(',', '.', $value);
					if ($percent < 0 || $percent > 100) {
						throw new Exception('Phần trăm giảm phải từ 0 đến 100.');
					}
					$value = rtrim(rtrim(number_format($percent / 100, 4, '.', ''), '0'), '.');
					if ($value === '') {
						$value = '0';
					}
				}
			}
			$adb->pquery(
				'INSERT INTO mk_nl_settings (setting_key, setting_value) VALUES (?,?)
				 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
				array($key, $value === '' ? null : $value)
			);
		}
		return self::formSettings();
	}

	public static function formSettings() {
		$settings = self::getSettings();
		if (isset($settings['drop_ratio']) && $settings['drop_ratio'] !== '') {
			$percent = ((float) str_replace(',', '.', $settings['drop_ratio'])) * 100;
			$settings['drop_ratio'] = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
		}
		foreach (self::setupCards() as $card) {
			$onKey = 'nl_on_' . $card['code'];
			$settings[$onKey] = self::isCodeEnabled($settings, $card['code'], $card) ? '1' : '0';
		}
		return $settings;
	}

	protected static function numSetting(array $settings, $key) {
		if (!isset($settings[$key]) || $settings[$key] === '') {
			return null;
		}
		return (float) str_replace(',', '.', $settings[$key]);
	}

	/**
	 * Mã NL có đang bật không. Chưa từng lưu → giữ hành vi cũ (toggle-only = bật; có ngưỡng thì phụ thuộc ngưỡng ở bước scan).
	 */
	protected static function isCodeEnabled(array $settings, $code, $card = null) {
		$onKey = 'nl_on_' . $code;
		if (array_key_exists($onKey, $settings) && $settings[$onKey] !== '' && $settings[$onKey] !== null) {
			return $settings[$onKey] === '1' || $settings[$onKey] === 'true' || $settings[$onKey] === 'on';
		}
		if ($card === null) {
			foreach (self::setupCards() as $c) {
				if ($c['code'] === $code) {
					$card = $c;
					break;
				}
			}
		}
		if ($card && empty($card['fields'])) {
			return true;
		}
		if ($card) {
			foreach ($card['fields'] as $field) {
				if (!empty($settings[$field['key']])) {
					return true;
				}
			}
			return false;
		}
		return true;
	}

	public static function contactMetrics($contactId) {
		$contactId = (int) $contactId;
		$orders = self::ordersForContact($contactId);
		$valid = array();
		$waitingPay = 0;
		foreach ($orders as $order) {
			$status = strtolower($order['status']);
			if (strpos($status, 'cancel') !== false || strpos($status, 'hủy') !== false || strpos($status, 'huy') !== false) {
				continue;
			}
			if (self::isDelivered($status)) {
				$valid[] = $order;
			} else {
				$waitingPay += (float) $order['total'];
			}
		}
		$gap = self::medianGap($valid);
		$periodValue = self::sumSince($valid, strtotime('-90 days'));
		$tier = self::tierLabel($periodValue);
		return array(
			'contact_id' => $contactId,
			'valid_orders' => count($valid),
			'ct01' => self::money(self::sumAll($valid)),
			'ct02' => count($valid) ? self::money($periodValue) : 'chưa đủ dữ liệu',
			'ct03' => count($valid) ? (string) count($valid) : 'chưa đủ dữ liệu',
			'ct04' => count($valid) ? self::money(self::sumAll($valid) / count($valid)) : 'chưa đủ dữ liệu',
			'ct05' => count($valid) ? $valid[0]['day'] : 'chưa đủ dữ liệu',
			'ct07' => $gap === null ? 'chưa đủ dữ liệu' : ($gap . ' ngày'),
			'ct08' => self::money($waitingPay),
			'ct09_life' => self::lifeLabel(count($valid), $gap, $valid),
			'ct09_tier' => $tier,
			'enough' => count($valid) >= 3,
		);
	}

	public static function refresh() {
		self::install();
		$adb = PearDatabase::getInstance();
		$settings = self::getSettings();
		self::autoResolve($adb, $settings);
		$opened = 0;
		if (self::isCodeEnabled($settings, 'NL05')) {
			$quotes = $adb->pquery(
				"SELECT q.quoteid, q.contactid, q.quote_no, q.validtill, q.quotestage
				 FROM vtiger_quotes q
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = q.quoteid AND ce.deleted = 0
				 WHERE q.contactid > 0 AND q.validtill IS NOT NULL AND q.validtill <> ''
				   AND q.quotestage NOT IN ('Accepted','Rejected')
				 ORDER BY q.validtill ASC
				 LIMIT 80",
				array()
			);
			$remind = self::numSetting($settings, 'quote_remind_days');
			if ($quotes) {
				while ($row = $adb->fetchByAssoc($quotes)) {
					$till = strtotime((string) $row['validtill']);
					if (!$till) {
						continue;
					}
					$days = (int) floor(($till - time()) / 86400);
					$due = $days < 0 || ($remind !== null && $days <= $remind);
					if (!$due) {
						continue;
					}
					if (self::openAlert((int) $row['contactid'], 'NL05', 'Báo giá ' . $row['quote_no'] . ' sắp hoặc đã quá hạn', 'Hết hạn ' . $row['validtill'])) {
						$opened++;
					}
				}
			}
		}
		if (self::isCodeEnabled($settings, 'NL06')) {
			$orders = $adb->pquery(
				"SELECT so.salesorderid, so.contactid, so.salesorder_no, so.sostatus, so.duedate
				 FROM vtiger_salesorder so
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
				 WHERE so.contactid > 0 AND so.duedate IS NOT NULL AND so.duedate <> '' AND so.duedate < CURDATE()
				   AND so.sostatus NOT IN ('Delivered','Cancelled','Cancel')
				 ORDER BY so.duedate ASC
				 LIMIT 80",
				array()
			);
			if ($orders) {
				while ($row = $adb->fetchByAssoc($orders)) {
					if (self::openAlert((int) $row['contactid'], 'NL06', 'Đơn ' . $row['salesorder_no'] . ' chờ thanh toán quá hẹn', 'Hạn ' . $row['duedate'] . ' · ' . $row['sostatus'])) {
						$opened++;
					}
				}
			}
		}
		$secondDays = self::numSetting($settings, 'second_purchase_days');
		if (self::isCodeEnabled($settings, 'NL07') && $secondDays !== null) {
			$contacts = $adb->pquery(
				"SELECT so.contactid
				 FROM vtiger_salesorder so
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
				 WHERE so.contactid > 0 AND so.sostatus IN ('Delivered')
				 GROUP BY so.contactid
				 HAVING COUNT(*) = 1
				 LIMIT 80",
				array()
			);
			if ($contacts) {
				while ($row = $adb->fetchByAssoc($contacts)) {
					$metrics = self::contactMetrics((int) $row['contactid']);
					if ($metrics['ct05'] === 'chưa đủ dữ liệu') {
						continue;
					}
					$age = (int) floor((time() - strtotime($metrics['ct05'])) / 86400);
					if ($age <= $secondDays) {
						continue;
					}
					if (self::openAlert((int) $row['contactid'], 'NL07', 'Mua lần đầu chưa mua lần hai', 'Đơn gần nhất ' . $metrics['ct05'])) {
						$opened++;
					}
				}
			}
		}
		$opened += self::scanTasksAndOpps($adb, $settings);
		$opened += self::scanFirstContact($adb, $settings);
		$opened += self::scanStudiedNotBought($adb, $settings);
		$opened += self::scanReorderAndDrop($adb, $settings);
		$opened += self::scanLateDelivery($adb, $settings);
		$opened += self::scanLargeCustomerRisk($adb, $settings);
		$opened += self::scanIncidentTickets($adb, $settings);
		return array('opened' => $opened);
	}

	protected static function scanTasksAndOpps($adb, array $settings = array()) {
		$opened = 0;
		if (self::isCodeEnabled($settings, 'NL03')) {
			try {
				$tasks = $adb->pquery(
					"SELECT rel.contactid, act.subject, act.date_start
					 FROM vtiger_activity act
					 INNER JOIN vtiger_crmentity ce ON ce.crmid = act.activityid AND ce.deleted = 0
					 INNER JOIN vtiger_cntactivityrel rel ON rel.activityid = act.activityid
					 WHERE rel.contactid > 0 AND act.date_start < CURDATE()
					   AND (act.eventstatus IS NULL OR act.eventstatus NOT IN ('Held','Cancelled'))
					   AND (act.status IS NULL OR act.status NOT IN ('Completed','Cancelled'))
					 LIMIT 60",
					array()
				);
				if ($tasks) {
					while ($row = $adb->fetchByAssoc($tasks)) {
						if (self::openAlert((int) $row['contactid'], 'NL03', 'Nhiệm vụ quá hạn', $row['subject'] . ' · ' . $row['date_start'])) {
							$opened++;
						}
					}
				}
			} catch (Exception $e) {
				// bảng lịch chưa đủ
			}
		}
		if (self::isCodeEnabled($settings, 'NL04')) {
			try {
				$opps = $adb->pquery(
					"SELECT p.potentialid, p.potentialname, p.contact_id
					 FROM vtiger_potential p
					 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.potentialid AND ce.deleted = 0
					 WHERE p.contact_id > 0
					   AND p.sales_stage NOT IN ('Closed Won','Closed Lost')
					   AND NOT EXISTS (
							SELECT 1 FROM vtiger_seactivityrel sr
							INNER JOIN vtiger_activity a ON a.activityid = sr.activityid
							INNER JOIN vtiger_crmentity ace ON ace.crmid = a.activityid AND ace.deleted = 0
							WHERE sr.crmid = p.potentialid
							  AND (a.eventstatus IS NULL OR a.eventstatus NOT IN ('Held','Cancelled'))
							  AND (a.status IS NULL OR a.status NOT IN ('Completed','Cancelled'))
					   )
					 LIMIT 40",
					array()
				);
				if ($opps) {
					while ($row = $adb->fetchByAssoc($opps)) {
						if (self::openAlert((int) $row['contact_id'], 'NL04', 'Cơ hội đang mở, chưa có bước tiếp', $row['potentialname'])) {
							$opened++;
						}
					}
				}
			} catch (Exception $e) {
				// cơ hội chưa đủ bảng
			}
		}
		return $opened;
	}

	protected static function scanFirstContact($adb, array $settings) {
		if (!self::isCodeEnabled($settings, 'NL01')) {
			return 0;
		}
		$hours = self::numSetting($settings, 'sla_first_contact_hours');
		if ($hours === null) {
			return 0;
		}
		$opened = 0;
		$res = $adb->pquery(
			"SELECT cd.contactid, ce.createdtime
			 FROM vtiger_contactdetails cd
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0 AND ce.setype = 'Contacts'
			 WHERE ce.createdtime < DATE_SUB(NOW(), INTERVAL " . (int) $hours . " HOUR)
			   AND NOT EXISTS (
					SELECT 1 FROM vtiger_cntactivityrel rel
					INNER JOIN vtiger_activity act ON act.activityid = rel.activityid
					INNER JOIN vtiger_crmentity ace ON ace.crmid = act.activityid AND ace.deleted = 0
					WHERE rel.contactid = cd.contactid AND act.activitytype = 'Call'
			   )
			 ORDER BY ce.createdtime DESC
			 LIMIT 40",
			array()
		);
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				if (self::openAlert((int) $row['contactid'], 'NL01', 'Khách mới chưa được liên hệ', 'Tạo hồ sơ ' . $row['createdtime'])) {
					$opened++;
				}
			}
		}
		return $opened;
	}

	protected static function scanStudiedNotBought($adb, array $settings) {
		if (!self::isCodeEnabled($settings, 'NL02')) {
			return 0;
		}
		$days = self::numSetting($settings, 'follow_after_class_days');
		if ($days === null) {
			return 0;
		}
		$opened = 0;
		$res = $adb->pquery(
			"SELECT fo.object_id AS contactid, ce.createdtime
			 FROM vtiger_freetagged_objects fo
			 INNER JOIN vtiger_freetags t ON t.id = fo.tag_id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = fo.object_id AND ce.deleted = 0 AND ce.setype = 'Contacts'
			 WHERE LOWER(t.tag) IN ('da_tham_gia','mien_phi_offline','mien_phi_online','offline_da_tham_gia','gd14_da_tham_gia')
			   AND ce.createdtime < DATE_SUB(NOW(), INTERVAL " . (int) $days . " DAY)
			 LIMIT 40",
			array()
		);
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$metrics = self::contactMetrics((int) $row['contactid']);
				if ((int) $metrics['valid_orders'] > 0) {
					continue;
				}
				if (self::openAlert((int) $row['contactid'], 'NL02', 'Đã học nhưng chưa mua nguyên liệu', 'Chưa có đơn giao xong')) {
					$opened++;
				}
			}
		}
		return $opened;
	}

	protected static function scanReorderAndDrop($adb, array $settings) {
		$on08 = self::isCodeEnabled($settings, 'NL08');
		$on09 = self::isCodeEnabled($settings, 'NL09');
		$on10 = self::isCodeEnabled($settings, 'NL10');
		$on11 = self::isCodeEnabled($settings, 'NL11');
		$lead = $on08 ? self::numSetting($settings, 'reorder_lead_days') : null;
		$grace = $on09 ? self::numSetting($settings, 'reorder_grace_days') : null;
		$drop = ($on10 || $on11) ? self::numSetting($settings, 'drop_ratio') : null;
		if ($lead === null && $grace === null && $drop === null) {
			return 0;
		}
		$opened = 0;
		$res = $adb->pquery(
			"SELECT so.contactid, COUNT(*) AS n
			 FROM vtiger_salesorder so
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE so.contactid > 0 AND so.sostatus = 'Delivered'
			 GROUP BY so.contactid
			 HAVING n >= 2
			 LIMIT 40",
			array()
		);
		if (!$res) {
			return 0;
		}
		while ($row = $adb->fetchByAssoc($res)) {
			$contactId = (int) $row['contactid'];
			$orders = self::ordersForContact($contactId);
			$valid = array();
			foreach ($orders as $order) {
				if (self::isDelivered(strtolower($order['status']))) {
					$valid[] = $order;
				}
			}
			if (count($valid) >= 4) {
				$older = array_slice($valid, 1);
				$olderGap = self::medianGap($older);
				$returnGap = (int) floor(($valid[0]['ts'] - $valid[1]['ts']) / 86400);
				if ($olderGap !== null && $returnGap > ($olderGap * 2)) {
					self::logOnce('Contacts', $contactId, 'KD02', 'Mua trở lại', 'Khoảng cách trước đơn mới ' . $returnGap . ' ngày, kỳ trước đó ' . $olderGap . ' ngày');
				}
			}
			if (count($valid) === 2) {
				self::logOnce('Contacts', $contactId, 'KD01', 'Mua lần hai', 'Đã có đơn giao xong thứ hai');
			}
			$gap = self::medianGap($valid);
			if ($gap !== null && !empty($valid)) {
				$age = (int) floor((time() - $valid[0]['ts']) / 86400);
				if ($grace !== null && $age > $gap + $grace) {
					if (self::openAlert($contactId, 'NL09', 'Quá kỳ mua lại', 'Cách lần mua trước ' . $age . ' ngày, kỳ điển hình ' . $gap . ' ngày')) {
						$opened++;
					}
				} elseif ($lead !== null && $age >= max(0, $gap - $lead)) {
					if (self::openAlert($contactId, 'NL08', 'Sắp đến kỳ mua lại', 'Cách lần mua trước ' . $age . ' ngày, kỳ điển hình ' . $gap . ' ngày')) {
						$opened++;
					}
				}
			}
			if ($drop !== null && count($valid) >= 4) {
				$now = time();
				$recent = self::sumSince($valid, $now - 90 * 86400);
				$prior = 0;
				foreach ($valid as $order) {
					if ($order['ts'] < $now - 90 * 86400 && $order['ts'] >= $now - 180 * 86400) {
						$prior += $order['total'];
					}
				}
				if ($on10 && $prior > 0 && ($prior - $recent) / $prior >= $drop) {
					if (self::openAlert($contactId, 'NL10', 'Doanh thu mua giảm bất thường', '90 ngày này ' . self::money($recent) . ', 90 ngày trước ' . self::money($prior))) {
						$opened++;
					}
				}
				if ($on11) {
					$opened += self::scanSkuDrop($adb, $contactId, $drop);
				}
			}
		}
		return $opened;
	}

	protected static function scanSkuDrop($adb, $contactId, $drop) {
		$res = $adb->pquery(
			"SELECT ipr.productid, ipr.quantity, ce.createdtime
			 FROM vtiger_inventoryproductrel ipr
			 INNER JOIN vtiger_salesorder so ON so.salesorderid = ipr.id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE so.contactid = ? AND so.sostatus = 'Delivered'",
			array($contactId)
		);
		if (!$res) {
			return 0;
		}
		$now = time();
		$recent = array();
		$prior = array();
		while ($row = $adb->fetchByAssoc($res)) {
			$ts = strtotime((string) $row['createdtime']);
			$pid = (int) $row['productid'];
			$qty = (float) $row['quantity'];
			if ($ts >= $now - 90 * 86400) {
				$recent[$pid] = (isset($recent[$pid]) ? $recent[$pid] : 0) + $qty;
			} elseif ($ts >= $now - 180 * 86400) {
				$prior[$pid] = (isset($prior[$pid]) ? $prior[$pid] : 0) + $qty;
			}
		}
		foreach ($prior as $pid => $oldQty) {
			if ($oldQty <= 0) {
				continue;
			}
			$newQty = isset($recent[$pid]) ? $recent[$pid] : 0;
			if (($oldQty - $newQty) / $oldQty >= $drop) {
				if (self::openAlert($contactId, 'NL11', 'Một mặt hàng mua ít đi', 'Sản phẩm #' . $pid)) {
					return 1;
				}
			}
		}
		return 0;
	}

	protected static function logOnce($module, $recordId, $step, $result, $note) {
		require_once 'modules/Vtiger/models/CareActivityService.php';
		Vtiger_CareActivityService::install();
		$adb = PearDatabase::getInstance();
		$exists = $adb->pquery(
			'SELECT id FROM mk_care_activity WHERE module = ? AND record_id = ? AND step_code = ? LIMIT 1',
			array($module, (int) $recordId, $step)
		);
		if ($exists && $adb->num_rows($exists) > 0) {
			return;
		}
		Vtiger_CareActivityService::log($module, $recordId, $step, $result, $note);
	}

	public static function listAlerts($status = '') {
		self::install();
		self::liftSnoozes();
		$adb = PearDatabase::getInstance();
		self::closeStaleWork($adb);
		$sql = 'SELECT a.*, cd.firstname, cd.lastname
			FROM mk_nl_alerts a
			INNER JOIN vtiger_contactdetails cd ON cd.contactid = a.contact_id
			INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0 AND ce.setype = \'Contacts\'
			WHERE 1=1';
		$params = array();
		if ($status !== '' && $status !== 'all') {
			$sql .= ' AND a.status = ?';
			$params[] = $status;
		} else {
			$sql .= " AND a.status NOT IN ('done','na')";
		}
		$sql .= ' ORDER BY a.opened_at DESC LIMIT 200';
		$res = $adb->pquery($sql, $params);
		$rows = array();
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$name = trim($row['firstname'] . ' ' . $row['lastname']);
				$rows[] = array(
					'id' => (int) $row['id'],
					'code' => $row['code'],
					'contact_id' => (int) $row['contact_id'],
					'name' => $name !== '' ? $name : 'Khách #' . $row['contact_id'],
					'title' => $row['title'],
					'detail' => $row['detail'],
					'status' => $row['status'],
					'snooze_until' => $row['snooze_until'],
					'opened_at' => isset($row['opened_at']) ? (string) $row['opened_at'] : '',
				);
			}
		}
		return $rows;
	}

	public static function transition($id, $next, array $payload) {
		self::install();
		$adb = PearDatabase::getInstance();
		$id = (int) $id;
		$allowed = array('accepted', 'working', 'done', 'snoozed', 'na');
		if (!in_array($next, $allowed, true)) {
			throw new Exception('Trạng thái không hợp lệ.');
		}
		$note = trim((string) (isset($payload['result_note']) ? $payload['result_note'] : ''));
		$evidence = trim((string) (isset($payload['evidence_ref']) ? $payload['evidence_ref'] : ''));
		$task = trim((string) (isset($payload['next_task']) ? $payload['next_task'] : ''));
		$owner = trim((string) (isset($payload['next_owner']) ? $payload['next_owner'] : ''));
		$due = trim((string) (isset($payload['next_due']) ? $payload['next_due'] : ''));
		$snooze = trim((string) (isset($payload['snooze_until']) ? $payload['snooze_until'] : ''));
		$row = $adb->pquery('SELECT code, contact_id, title FROM mk_nl_alerts WHERE id = ?', array($id));
		$code = ($row && $adb->num_rows($row) > 0) ? (string) $adb->query_result($row, 0, 'code') : '';
		if ($next === 'done' && ($note === '' || $evidence === '')) {
			throw new Exception('Hoàn thành cần kết quả và bằng chứng (đơn, cuộc gọi, chứng từ).');
		}
		if ($next === 'done' && self::needsFollowUp($code) && ($task === '' || $owner === '' || $due === '')) {
			throw new Exception('Khách còn cần theo dõi. Hoàn thành phải có việc tiếp theo, người phụ trách và hạn.');
		}
		if ($next === 'snoozed' && ($note === '' || $snooze === '')) {
			throw new Exception('Tạm hoãn cần lý do và ngày kiểm tra lại.');
		}
		if ($next === 'na' && $note === '') {
			throw new Exception('Không áp dụng cần lý do.');
		}
		$closed = in_array($next, array('done', 'na'), true) ? date('Y-m-d H:i:s') : null;
		$adb->pquery(
			'UPDATE mk_nl_alerts
			 SET status = ?, result_note = ?, evidence_ref = ?, next_task = ?, next_owner = ?, next_due = ?, snooze_until = ?, closed_at = ?
			 WHERE id = ?',
			array($next, $note, $evidence, $task, $owner, $due !== '' ? $due : null, $snooze !== '' ? $snooze : null, $closed, $id)
		);
		if ($row && $adb->num_rows($row) > 0) {
			require_once 'modules/Vtiger/models/CareActivityService.php';
			$labels = array(
				'accepted' => 'Đã nhận việc',
				'working' => 'Đang xử lý',
				'done' => 'Hoàn thành',
				'snoozed' => 'Tạm hoãn',
				'na' => 'Không áp dụng',
			);
			Vtiger_CareActivityService::log(
				'Contacts',
				(int) $adb->query_result($row, 0, 'contact_id'),
				(string) $adb->query_result($row, 0, 'code'),
				isset($labels[$next]) ? $labels[$next] : $next,
				trim($note . ($evidence !== '' ? ' · ' . $evidence : ''))
			);
		}
		return true;
	}

	public static function summary() {
		self::install();
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			"SELECT code, COUNT(*) AS n FROM mk_nl_alerts WHERE status NOT IN ('done','na') GROUP BY code",
			array()
		);
		$by = array();
		$total = 0;
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$by[$row['code']] = (int) $row['n'];
				$total += (int) $row['n'];
			}
		}
		return array('total' => $total, 'by_code' => $by);
	}

	/**
	 * Các mã NL CRM thực sự quét được (Contacts / SO / Quotes / Activity / Potential / Ticket).
	 * Không liệt kê mã Word AI mà CRM chưa có dữ liệu (NL13–15, NL20–23…).
	 */
	public static function supportedNlCodes() {
		return array(
			'NL01', 'NL02', 'NL03', 'NL04', 'NL05', 'NL06', 'NL07',
			'NL08', 'NL09', 'NL10', 'NL11', 'NL12',
			'NL16', 'NL17', 'NL18', 'NL19',
		);
	}

	/** @deprecated alias — UI dùng setupCards() */
	public static function setupCatalog() {
		return self::setupCards();
	}

	/**
	 * Board Admin KPI — chỉ mã NL CRM đang quét + QL suy ra từ chúng.
	 * @return array
	 */
	public static function dashboardBoard() {
		$summary = self::summary();
		$by = isset($summary['by_code']) && is_array($summary['by_code']) ? $summary['by_code'] : array();
		$total = (int) (isset($summary['total']) ? $summary['total'] : 0);
		$catalog = self::alertCatalog();
		$groupsDef = array(
			array(
				'key' => 'A',
				'title' => 'Tiếp nhận & mua lần đầu',
				'codes' => array('NL01', 'NL02', 'NL03', 'NL04', 'NL05', 'NL06', 'NL07'),
				'color' => '#2563eb',
			),
			array(
				'key' => 'B',
				'title' => 'Mua lại & giảm mua',
				'codes' => array('NL08', 'NL09', 'NL10', 'NL11', 'NL12'),
				'color' => '#b45309',
			),
			array(
				'key' => 'C',
				'title' => 'Giao hàng & khiếu nại',
				'codes' => array('NL16', 'NL17', 'NL18', 'NL19'),
				'color' => '#0f766e',
			),
		);
		$groups = array();
		$donut = array();
		foreach ($groupsDef as $def) {
			$open = array();
			$sum = 0;
			foreach ($def['codes'] as $code) {
				$n = isset($by[$code]) ? (int) $by[$code] : 0;
				$sum += $n;
				$label = isset($catalog['nl'][$code]) ? $catalog['nl'][$code] : $code;
				$open[] = array(
					'code' => $code,
					'label' => $label,
					'count' => $n,
					'color' => $n > 0 ? $def['color'] : '#94a3b8',
					'muted' => $n <= 0,
				);
			}
			usort($open, function ($a, $b) {
				if ($a['count'] === $b['count']) {
					return strcmp($a['code'], $b['code']);
				}
				return $b['count'] - $a['count'];
			});
			$groups[] = array(
				'key' => $def['key'],
				'title' => $def['title'],
				'total' => $sum,
				'color' => $def['color'],
				'open' => $open,
				'zero_count' => 0,
				'zero_codes' => array(),
			);
			$donut[] = array(
				'label' => $def['key'] . ' · ' . $def['title'],
				'count' => $sum,
				'color' => $def['color'],
			);
		}
		$careOpen = $groups[0]['total'];
		$reorderOpen = $groups[1]['total'];
		$fulfillOpen = $groups[2]['total'];
		$rates = array(
			array(
				'label' => 'Việc đang mở',
				'value' => (string) $total,
				'count' => $total,
				'color' => '#047857',
				'nodrill' => true,
			),
			self::boardRate('Nhóm A · tiếp nhận', $careOpen, max($total, 1)),
			self::boardRate('Nhóm B · mua lại', $reorderOpen, max($total, 1)),
			self::boardRate('Nhóm C · đơn/giao', $fulfillOpen, max($total, 1)),
		);
		$qlHot = array();
		$qlCold = array();
		foreach ($catalog['ql'] as $code => $label) {
			$derived = self::qlDerivedCount($code, $by, $total);
			$row = array(
				'code' => $code,
				'label' => $label,
				'count' => (int) $derived['count'],
				'color' => $derived['color'],
				'hint' => isset($derived['hint']) ? $derived['hint'] : '',
				'muted' => ((int) $derived['count']) <= 0,
			);
			if ($row['count'] > 0) {
				$qlHot[] = $row;
			} else {
				$qlCold[] = $row;
			}
		}
		return array(
			'layout' => 'materials',
			'period_label' => 'Việc NL đang mở (CRM)',
			'rates' => $rates,
			'groups' => $groups,
			'donut' => $donut,
			'ql' => array(
				'title' => 'QL — suy từ việc đang mở',
				'hot' => array_merge($qlHot, $qlCold),
				'cold' => array(),
			),
			'stages' => array(),
			'splits' => array(),
			'soon' => array(),
			'total' => $total,
		);
	}

	protected static function alertCatalog() {
		return array(
			'nl' => array(
				'NL01' => 'Khách mới chưa liên hệ',
				'NL02' => 'Đã học nhưng chưa mua nguyên liệu',
				'NL03' => 'Nhiệm vụ quá hạn',
				'NL04' => 'Cơ hội mở thiếu bước tiếp theo',
				'NL05' => 'Báo giá sắp/quá hạn',
				'NL06' => 'Chờ thanh toán quá hẹn',
				'NL07' => 'Mua lần đầu chưa mua lần hai',
				'NL08' => 'Sắp đến kỳ mua lại',
				'NL09' => 'Quá kỳ mua lại',
				'NL10' => 'Tổng sản lượng/doanh thu giảm',
				'NL11' => 'Một SKU/nhóm hàng giảm',
				'NL12' => 'Khách lớn có rủi ro',
				'NL16' => 'Giao trễ',
				'NL17' => 'Giao thiếu/sai/hư/trả',
				'NL18' => 'Sự cố giao hàng lặp lại',
				'NL19' => 'Khiếu nại quá hạn',
			),
			'ql' => array(
				'QL01' => 'Chưa phân công (từ NL01)',
				'QL02' => 'Việc nhân viên quá hạn (từ NL03)',
				'QL03' => 'Khách lớn rủi ro (từ NL12)',
				'QL11' => 'Chất lượng giao hàng/khiếu nại',
			),
		);
	}

	protected static function qlDerivedCount($code, array $by, $total) {
		$map = array(
			'QL01' => array('codes' => array('NL01'), 'color' => '#b45309'),
			'QL02' => array('codes' => array('NL03'), 'color' => '#e11d48'),
			'QL03' => array('codes' => array('NL12'), 'color' => '#7c3aed'),
			'QL11' => array('codes' => array('NL16', 'NL17', 'NL18', 'NL19'), 'color' => '#b45309'),
		);
		if (isset($map[$code])) {
			$n = 0;
			foreach ($map[$code]['codes'] as $nl) {
				$n += isset($by[$nl]) ? (int) $by[$nl] : 0;
			}
			return array('count' => $n, 'color' => $map[$code]['color'], 'hint' => '');
		}
		return array('count' => 0, 'color' => '#94a3b8', 'hint' => '');
	}

	protected static function boardCount($label, $count, $color, $hint = '') {
		$card = array(
			'label' => $label,
			'value' => (string) (int) $count,
			'count' => (int) $count,
			'color' => $color,
			'nodrill' => true,
		);
		if ($hint !== '') {
			$card['hint'] = $hint;
		}
		return $card;
	}

	protected static function boardRate($label, $num, $den) {
		$num = (int) $num;
		$den = (int) $den;
		$pct = $den > 0 ? round(($num / $den) * 100, 1) : 0;
		return array(
			'label' => $label . ' · ' . $num . '/' . $den,
			'value' => $pct . '%',
			'count' => $num,
			'color' => '#047857',
			'nodrill' => true,
		);
	}

	protected static function needsFollowUp($code) {
		return in_array($code, array('NL01', 'NL02', 'NL07', 'NL08', 'NL09', 'NL10', 'NL11', 'NL12', 'NL16', 'NL18'), true);
	}

	protected static function closeStaleWork($adb) {
		$open = $adb->pquery(
			"SELECT code, contact_id FROM mk_nl_alerts WHERE status NOT IN ('done','na')",
			array()
		);
		if (!$open) {
			return;
		}
		$seen = array();
		while ($row = $adb->fetchByAssoc($open)) {
			$contactId = (int) $row['contact_id'];
			$code = (string) $row['code'];
			$key = $code . ':' . $contactId;
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			if (!self::contactStillExists($adb, $contactId)) {
				self::closeOpen($code, $contactId, 'Khách không còn trong CRM.');
				continue;
			}
			if ($code === 'NL04') {
				try {
					if (!self::oppStillNeedsStep($adb, $contactId)) {
						self::closeOpen($code, $contactId, 'Cơ hội đã đóng, đã xóa hoặc đã có bước tiếp.');
					}
				} catch (Exception $e) {
					// giữ việc nếu bảng cơ hội chưa đọc được
				}
			} elseif ($code === 'NL03') {
				try {
					if (!self::taskStillOverdue($adb, $contactId)) {
						self::closeOpen($code, $contactId, 'Nhiệm vụ quá hạn đã xong hoặc không còn.');
					}
				} catch (Exception $e) {
					// giữ việc nếu bảng lịch chưa đọc được
				}
			}
		}
	}

	protected static function contactStillExists($adb, $contactId) {
		if ($contactId <= 0) {
			return false;
		}
		$res = $adb->pquery(
			"SELECT cd.contactid
			 FROM vtiger_contactdetails cd
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0 AND ce.setype = 'Contacts'
			 WHERE cd.contactid = ?
			 LIMIT 1",
			array($contactId)
		);
		return $res && $adb->num_rows($res) > 0;
	}

	protected static function oppStillNeedsStep($adb, $contactId) {
		$res = $adb->pquery(
			"SELECT p.potentialid
			 FROM vtiger_potential p
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.potentialid AND ce.deleted = 0
			 WHERE p.contact_id = ?
			   AND p.sales_stage NOT IN ('Closed Won','Closed Lost')
			   AND NOT EXISTS (
					SELECT 1 FROM vtiger_seactivityrel sr
					INNER JOIN vtiger_activity a ON a.activityid = sr.activityid
					INNER JOIN vtiger_crmentity ace ON ace.crmid = a.activityid AND ace.deleted = 0
					WHERE sr.crmid = p.potentialid
					  AND (a.eventstatus IS NULL OR a.eventstatus NOT IN ('Held','Cancelled'))
					  AND (a.status IS NULL OR a.status NOT IN ('Completed','Cancelled'))
			   )
			 LIMIT 1",
			array($contactId)
		);
		return $res && $adb->num_rows($res) > 0;
	}

	protected static function taskStillOverdue($adb, $contactId) {
		$res = $adb->pquery(
			"SELECT act.activityid
			 FROM vtiger_activity act
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = act.activityid AND ce.deleted = 0
			 INNER JOIN vtiger_cntactivityrel rel ON rel.activityid = act.activityid
			 WHERE rel.contactid = ? AND act.date_start < CURDATE()
			   AND (act.eventstatus IS NULL OR act.eventstatus NOT IN ('Held','Cancelled'))
			   AND (act.status IS NULL OR act.status NOT IN ('Completed','Cancelled'))
			 LIMIT 1",
			array($contactId)
		);
		return $res && $adb->num_rows($res) > 0;
	}

	protected static function closeOpen($code, $contactId, $note) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			"UPDATE mk_nl_alerts
			 SET status = 'done', result_note = ?, evidence_ref = 'CRM', closed_at = ?
			 WHERE code = ? AND contact_id = ? AND status NOT IN ('done','na')",
			array($note, date('Y-m-d H:i:s'), $code, (int) $contactId)
		);
	}

	protected static function hasTable($table) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SHOW TABLES LIKE ?', array($table));
		return $res && $adb->num_rows($res) > 0;
	}

	protected static function hasColumn($table, $column) {
		if (!self::hasTable($table)) {
			return false;
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery('SHOW COLUMNS FROM ' . $table . ' LIKE ?', array($column));
		return $res && $adb->num_rows($res) > 0;
	}

	/**
	 * Tắt việc khi CRM đã chứng minh vấn đề hết: báo giá xong, đơn đã thu/hủy, hoặc có đơn giao mới.
	 */
	protected static function autoResolve($adb, array $settings) {
		self::closeStaleWork($adb);
		$remind = self::numSetting($settings, 'quote_remind_days');
		$open = $adb->pquery(
			"SELECT id, code, contact_id, opened_at FROM mk_nl_alerts WHERE status NOT IN ('done','na') AND code IN ('NL05','NL06','NL08','NL09','NL16')",
			array()
		);
		if (!$open) {
			return;
		}
		while ($row = $adb->fetchByAssoc($open)) {
			$contactId = (int) $row['contact_id'];
			$code = (string) $row['code'];
			if ($code === 'NL05' && !self::quoteStillDue($adb, $contactId, $remind)) {
				self::closeOpen($code, $contactId, 'Báo giá đã được chấp nhận, từ chối hoặc không còn quá hạn.');
			} elseif ($code === 'NL06' && !self::paymentStillOverdue($adb, $contactId)) {
				self::closeOpen($code, $contactId, 'Đơn đã thu tiền, đã giao hoặc đã hủy.');
			} elseif (($code === 'NL08' || $code === 'NL09') && self::deliveredAfter($adb, $contactId, (string) $row['opened_at'])) {
				self::closeOpen($code, $contactId, 'Đã có đơn giao xong sau khi mở việc.');
			} elseif ($code === 'NL16' && !self::deliveryStillLate($adb, $contactId)) {
				self::closeOpen($code, $contactId, 'Đơn giao trễ đã hoàn tất đúng việc hoặc không còn quá hạn.');
			}
		}
	}

	protected static function quoteStillDue($adb, $contactId, $remind) {
		$res = $adb->pquery(
			"SELECT validtill FROM vtiger_quotes q
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = q.quoteid AND ce.deleted = 0
			 WHERE q.contactid = ? AND q.quotestage NOT IN ('Accepted','Rejected')
			   AND q.validtill IS NOT NULL AND q.validtill <> ''",
			array($contactId)
		);
		if (!$res) {
			return false;
		}
		while ($row = $adb->fetchByAssoc($res)) {
			$till = strtotime((string) $row['validtill']);
			if (!$till) {
				continue;
			}
			$days = (int) floor(($till - time()) / 86400);
			if ($days < 0 || ($remind !== null && $days <= $remind)) {
				return true;
			}
		}
		return false;
	}

	protected static function paymentStillOverdue($adb, $contactId) {
		$res = $adb->pquery(
			"SELECT salesorderid FROM vtiger_salesorder so
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE so.contactid = ? AND so.duedate IS NOT NULL AND so.duedate <> '' AND so.duedate < CURDATE()
			   AND so.sostatus NOT IN ('Delivered','Cancelled','Cancel')
			 LIMIT 1",
			array($contactId)
		);
		return $res && $adb->num_rows($res) > 0;
	}

	protected static function deliveredAfter($adb, $contactId, $openedAt) {
		$opened = strtotime($openedAt);
		if (!$opened) {
			return false;
		}
		$res = $adb->pquery(
			"SELECT ce.createdtime FROM vtiger_salesorder so
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE so.contactid = ? AND so.sostatus = 'Delivered'
			 ORDER BY ce.createdtime DESC LIMIT 1",
			array($contactId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return false;
		}
		$ts = strtotime((string) $adb->query_result($res, 0, 'createdtime'));
		return $ts && $ts > $opened;
	}

	protected static function lateDeliverySqlReady($adb) {
		return self::hasTable('vtiger_goodsissue')
			&& self::hasColumn('vtiger_goodsissue', 'salesorder_id')
			&& self::hasColumn('vtiger_goodsissue', 'status')
			&& self::hasColumn('vtiger_goodsissue', 'issued_date')
			&& self::hasColumn('vtiger_goodsissue', 'deleted')
			&& self::hasColumn('vtiger_salesorder', 'duedate');
	}

	protected static function deliveryStillLate($adb, $contactId) {
		if (!self::lateDeliverySqlReady($adb)) {
			return false;
		}
		$res = $adb->pquery(
			"SELECT so.salesorderid
			 FROM vtiger_goodsissue gi
			 INNER JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE gi.deleted = 0 AND so.contactid = ?
			   AND so.duedate IS NOT NULL AND so.duedate <> '' AND so.duedate <> '0000-00-00' AND so.duedate < CURDATE()
			   AND NOT (gi.status = 'completed' AND gi.issued_date IS NOT NULL AND gi.issued_date <= so.duedate)
			 LIMIT 1",
			array($contactId)
		);
		return $res && $adb->num_rows($res) > 0;
	}

	protected static function scanLateDelivery($adb, array $settings) {
		if (!self::lateDeliverySqlReady($adb)) {
			return 0;
		}
		$opened = 0;
		if (self::isCodeEnabled($settings, 'NL16')) {
			$res = $adb->pquery(
				"SELECT so.contactid, so.salesorder_no, so.duedate
				 FROM vtiger_goodsissue gi
				 INNER JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
				 WHERE gi.deleted = 0 AND so.contactid > 0
				   AND so.duedate IS NOT NULL AND so.duedate <> '' AND so.duedate <> '0000-00-00' AND so.duedate < CURDATE()
				   AND NOT (gi.status = 'completed' AND gi.issued_date IS NOT NULL AND gi.issued_date <= so.duedate)
				 ORDER BY so.duedate ASC
				 LIMIT 80",
				array()
			);
			$seen = array();
			if ($res) {
				while ($row = $adb->fetchByAssoc($res)) {
					$contactId = (int) $row['contactid'];
					if (isset($seen[$contactId])) {
						continue;
					}
					$seen[$contactId] = true;
					if (self::openAlert($contactId, 'NL16', 'Đơn ' . $row['salesorder_no'] . ' giao trễ', 'Hạn giao ' . $row['duedate'])) {
						$opened++;
					}
				}
			}
		}
		$repeat = self::isCodeEnabled($settings, 'NL18')
			? self::numSetting($settings, 'repeat_incident_count')
			: null;
		if ($repeat === null || $repeat < 1) {
			return $opened;
		}
		$counts = $adb->pquery(
			"SELECT so.contactid, COUNT(DISTINCT so.salesorderid) AS n
			 FROM vtiger_goodsissue gi
			 INNER JOIN vtiger_salesorder so ON so.salesorderid = gi.salesorder_id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE gi.deleted = 0 AND so.contactid > 0
			   AND so.duedate IS NOT NULL AND so.duedate <> '' AND so.duedate <> '0000-00-00'
			   AND (
					(gi.status = 'completed' AND gi.issued_date IS NOT NULL AND gi.issued_date > so.duedate)
					OR (so.duedate < CURDATE() AND NOT (gi.status = 'completed' AND gi.issued_date IS NOT NULL AND gi.issued_date <= so.duedate))
			   )
			 GROUP BY so.contactid
			 HAVING n >= ?
			 LIMIT 40",
			array((int) $repeat)
		);
		if ($counts) {
			while ($row = $adb->fetchByAssoc($counts)) {
				if (self::openAlert((int) $row['contactid'], 'NL18', 'Sự cố giao lặp lại', (int) $row['n'] . ' đơn giao trễ')) {
					$opened++;
				}
			}
		}
		return $opened;
	}

	protected static function scanIncidentTickets($adb, array $settings) {
		if (!self::hasTable('tickets') || !self::hasColumn('tickets', 'issue_type')) {
			return 0;
		}
		$opened = 0;
		if (self::isCodeEnabled($settings, 'NL17')) {
			$incidents = $adb->pquery(
				"SELECT customer_id, subject, issue_type
				 FROM tickets
				 WHERE issue_type IN ('hang_loi','giao_thieu','giao_sai','hang_hu','tra_hang')
				   AND status NOT IN ('Closed')
				   AND customer_id > 0
				 LIMIT 80",
				array()
			);
			$seen = array();
			if ($incidents) {
				while ($row = $adb->fetchByAssoc($incidents)) {
					$contactId = (int) $row['customer_id'];
					if (isset($seen[$contactId])) {
						continue;
					}
					$seen[$contactId] = true;
					if (self::openAlert($contactId, 'NL17', 'Có sự cố hàng hoặc giao hàng', (string) $row['subject'])) {
						$opened++;
					}
				}
			}
		}
		$openIncidents = $adb->pquery(
			"SELECT DISTINCT contact_id FROM mk_nl_alerts WHERE code = 'NL17' AND status NOT IN ('done','na')",
			array()
		);
		if ($openIncidents) {
			while ($row = $adb->fetchByAssoc($openIncidents)) {
				$contactId = (int) $row['contact_id'];
				$still = $adb->pquery(
					"SELECT id FROM tickets
					 WHERE customer_id = ? AND issue_type IN ('hang_loi','giao_thieu','giao_sai','hang_hu','tra_hang')
					   AND status NOT IN ('Closed')
					 LIMIT 1",
					array($contactId)
				);
				if ($still && $adb->num_rows($still) > 0) {
					continue;
				}
				$done = $adb->pquery(
					"SELECT id FROM tickets
					 WHERE customer_id = ? AND issue_type IN ('hang_loi','giao_thieu','giao_sai','hang_hu','tra_hang')
					   AND status = 'Closed' AND resolution IN ('giao_bu','doi_hang','hoan_tien')
					 LIMIT 1",
					array($contactId)
				);
				if ($done && $adb->num_rows($done) > 0) {
					self::closeOpen('NL17', $contactId, 'Phiếu đã đóng: giao bù, đổi hàng hoặc hoàn tiền.');
				}
			}
		}
		$hours = self::isCodeEnabled($settings, 'NL19')
			? self::numSetting($settings, 'complaint_reply_hours')
			: null;
		if ($hours === null || $hours <= 0) {
			return $opened;
		}
		$complaints = $adb->pquery(
			"SELECT customer_id, subject, created_at
			 FROM tickets
			 WHERE issue_type = 'khieu_nai' AND status NOT IN ('Closed') AND customer_id > 0
			 LIMIT 80",
			array()
		);
		if ($complaints) {
			while ($row = $adb->fetchByAssoc($complaints)) {
				$created = strtotime((string) $row['created_at']);
				if (!$created || (time() - $created) < ($hours * 3600)) {
					continue;
				}
				if (self::openAlert((int) $row['customer_id'], 'NL19', 'Khiếu nại quá hạn phản hồi', (string) $row['subject'])) {
					$opened++;
				}
			}
		}
		$openComplaints = $adb->pquery(
			"SELECT DISTINCT contact_id FROM mk_nl_alerts WHERE code = 'NL19' AND status NOT IN ('done','na')",
			array()
		);
		if ($openComplaints) {
			while ($row = $adb->fetchByAssoc($openComplaints)) {
				$contactId = (int) $row['contact_id'];
				$replied = $adb->pquery(
					"SELECT id FROM tickets
					 WHERE customer_id = ? AND issue_type = 'khieu_nai' AND status = 'Closed' AND resolution = 'da_phan_hoi'
					 LIMIT 1",
					array($contactId)
				);
				$waiting = $adb->pquery(
					"SELECT id FROM tickets WHERE customer_id = ? AND issue_type = 'khieu_nai' AND status NOT IN ('Closed') LIMIT 1",
					array($contactId)
				);
				if ($replied && $adb->num_rows($replied) > 0 && (!$waiting || $adb->num_rows($waiting) < 1)) {
					self::closeOpen('NL19', $contactId, 'Phiếu khiếu nại đã đóng và đã phản hồi khách.');
				}
			}
		}
		return $opened;
	}

	protected static function scanLargeCustomerRisk($adb, array $settings) {
		if (!self::isCodeEnabled($settings, 'NL12')) {
			return 0;
		}
		$silver = self::numSetting($settings, 'tier_silver');
		$gold = self::numSetting($settings, 'tier_gold');
		if ($silver === null && $gold === null) {
			return 0;
		}
		$res = $adb->pquery(
			"SELECT DISTINCT contact_id FROM mk_nl_alerts
			 WHERE code IN ('NL09','NL10','NL11') AND status NOT IN ('done','na') AND contact_id > 0
			 LIMIT 40",
			array()
		);
		if (!$res) {
			return 0;
		}
		$opened = 0;
		while ($row = $adb->fetchByAssoc($res)) {
			$contactId = (int) $row['contact_id'];
			$orders = self::ordersForContact($contactId);
			$valid = array();
			foreach ($orders as $order) {
				if (self::isDelivered(strtolower($order['status']))) {
					$valid[] = $order;
				}
			}
			$period = self::sumSince($valid, strtotime('-90 days'));
			$tier = self::tierFromValue($period, $silver, $gold);
			if ($tier !== 'Bạc' && $tier !== 'Vàng') {
				continue;
			}
			self::logOnce('Contacts', $contactId, 'KD03', 'Khách lớn mất giá trị', 'Hạng ' . $tier . ' đang có việc quá kỳ, giảm mua hoặc mất mặt hàng');
			if (self::openAlert($contactId, 'NL12', 'Khách lớn đang rủi ro', 'Hạng ' . $tier . ' · dùng chung hồ sơ với việc mua lại hoặc giảm mua')) {
				$opened++;
			}
		}
		return $opened;
	}

	protected static function tierFromValue($periodValue, $silver, $gold) {
		if ($gold === null && $silver === null) {
			return '';
		}
		if ($gold !== null && $periodValue >= $gold) {
			return 'Vàng';
		}
		if ($silver !== null && $periodValue >= $silver) {
			return 'Bạc';
		}
		return '';
	}

	protected static function openAlert($contactId, $code, $title, $detail) {
		if ($contactId <= 0) {
			return false;
		}
		$adb = PearDatabase::getInstance();
		$exists = $adb->pquery(
			"SELECT id FROM mk_nl_alerts WHERE code = ? AND contact_id = ? AND status NOT IN ('done','na') LIMIT 1",
			array($code, $contactId)
		);
		if ($exists && $adb->num_rows($exists) > 0) {
			return false;
		}
		$adb->pquery(
			'INSERT INTO mk_nl_alerts (code, contact_id, title, detail, status, opened_at) VALUES (?,?,?,?,?,?)',
			array($code, $contactId, $title, $detail, 'new', date('Y-m-d H:i:s'))
		);
		return true;
	}

	protected static function liftSnoozes() {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			"UPDATE mk_nl_alerts SET status = 'working' WHERE status = 'snoozed' AND snooze_until IS NOT NULL AND snooze_until <= CURDATE()",
			array()
		);
	}

	protected static function ordersForContact($contactId) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT so.salesorderid, so.total, so.sostatus, ce.createdtime
			 FROM vtiger_salesorder so
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
			 WHERE so.contactid = ?
			 ORDER BY ce.createdtime DESC',
			array((int) $contactId)
		);
		$rows = array();
		if ($res) {
			while ($row = $adb->fetchByAssoc($res)) {
				$rows[] = array(
					'total' => (float) $row['total'],
					'status' => (string) $row['sostatus'],
					'day' => substr((string) $row['createdtime'], 0, 10),
					'ts' => strtotime((string) $row['createdtime']),
				);
			}
		}
		return $rows;
	}

	protected static function isDelivered($status) {
		return strpos($status, 'deliver') !== false || strpos($status, 'giao') !== false || $status === 'paid';
	}

	protected static function sumAll(array $orders) {
		$sum = 0;
		foreach ($orders as $order) {
			$sum += $order['total'];
		}
		return $sum;
	}

	protected static function sumSince(array $orders, $fromTs) {
		$sum = 0;
		foreach ($orders as $order) {
			if ($order['ts'] >= $fromTs) {
				$sum += $order['total'];
			}
		}
		return $sum;
	}

	protected static function medianGap(array $orders) {
		if (count($orders) < 3) {
			return null;
		}
		$times = array();
		foreach ($orders as $order) {
			$times[] = $order['ts'];
		}
		sort($times);
		$gaps = array();
		for ($i = 1; $i < count($times); $i++) {
			$gaps[] = (int) floor(($times[$i] - $times[$i - 1]) / 86400);
		}
		sort($gaps);
		$mid = (int) floor(count($gaps) / 2);
		return $gaps[$mid];
	}

	protected static function lifeLabel($count, $gap, array $valid) {
		if ($count <= 0) {
			return 'Chưa mua';
		}
		if ($count === 1) {
			return 'Mua lần đầu';
		}
		if ($gap === null || empty($valid)) {
			return 'Mua lặp lại';
		}
		$age = (int) floor((time() - $valid[0]['ts']) / 86400);
		if ($age > $gap * 2) {
			return 'Ngưng mua';
		}
		if ($age > $gap) {
			return 'Giảm mua/Quá kỳ mua';
		}
		return 'Mua lặp lại';
	}

	protected static function tierLabel($periodValue) {
		$settings = self::getSettings();
		$gold = self::numSetting($settings, 'tier_gold');
		$silver = self::numSetting($settings, 'tier_silver');
		if ($gold === null && $silver === null) {
			return 'chưa đủ dữ liệu';
		}
		if ($gold !== null && $periodValue >= $gold) {
			return 'Vàng';
		}
		if ($silver !== null && $periodValue >= $silver) {
			return 'Bạc';
		}
		if ($silver === null) {
			return 'chưa đủ dữ liệu';
		}
		return 'Đồng';
	}

	protected static function money($amount) {
		return number_format((float) $amount, 0, ',', '.') . ' đ';
	}
}
