<?php
/*+***********************************************************************************
 * Zalo OA contact form -> Leads (Giai đoạn 1.2 — Online miễn phí).
 * Parses OA form: Họ Tên, SĐT, Địa chỉ, Tình trạng, Thời gian, Mô hình, Ngân sách.
 * Chấm GD 1.2 tức thì (không Sales xác minh 1.1). Tag Online + product mien_phi_online.
 *************************************************************************************/

require_once 'modules/Leads/models/ModernService.php';
require_once 'modules/Leads/models/OnlineGd12Service.php';

class Leads_ZaloOaLeadIngestService {

	const STATE_TABLE = 'bace_zalo_oa_state';

	public static function ensureSchema() {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'CREATE TABLE IF NOT EXISTS ' . self::STATE_TABLE . ' (
				oa_user_id VARCHAR(128) NOT NULL,
				oa_id VARCHAR(128) DEFAULT NULL,
				full_name VARCHAR(255) DEFAULT NULL,
				phone VARCHAR(64) DEFAULT NULL,
				email VARCHAR(255) DEFAULT NULL,
				address VARCHAR(500) DEFAULT NULL,
				business_model VARCHAR(255) DEFAULT NULL,
				sales_channel VARCHAR(64) DEFAULT NULL,
				answers_json MEDIUMTEXT,
				last_payload MEDIUMTEXT,
				leadid INT(19) DEFAULT NULL,
				is_completed TINYINT(1) NOT NULL DEFAULT 0,
				created_at DATETIME DEFAULT NULL,
				updated_at DATETIME DEFAULT NULL,
				PRIMARY KEY (oa_user_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8',
			array()
		);
		try {
			$cols = $adb->pquery("SHOW COLUMNS FROM " . self::STATE_TABLE . " LIKE 'address'", array());
			if (!$cols || $adb->num_rows($cols) === 0) {
				$adb->pquery(
					'ALTER TABLE ' . self::STATE_TABLE . ' ADD COLUMN address VARCHAR(500) DEFAULT NULL AFTER email',
					array()
				);
			}
		} catch (Exception $e) {
			// column may already exist
		}
		Leads_OnlineGd12Service::installSchema($adb);
	}

	public static function ingestWebhook(array $payload) {
	    	self::ensureCurrentUser();   // THÊM DÒNG NÀY, phải chạy trước mọi thứ khác
		self::ensureSchema();
		$ev = self::extractEvent($payload);
		if (!$ev['oa_user_id']) {
			self::logWebhookRaw($payload, $ev, 'missing_oa_user_id');
			return array('success' => true, 'ignored' => true, 'reason' => 'missing_oa_user_id');
		}

		// Event "follow": lưu map follower.id → ref code để biết khách quét link lớp nào.
		if (!empty($ev['ref'])) {
			try {
				require_once 'modules/Leads/models/OfflineClassSessionService.php';
				Leads_OfflineClassSessionService::rememberRef($ev['oa_user_id'], $ev['ref']);
			} catch (Exception $e) {
				// best-effort — không chặn ingest
			}
		}

		// Khách nhắn tin (không phải form) → badge trên nút Zalo OA Contacts.
		if (!empty($ev['is_user_message']) && empty($ev['contact_form_raw'])) {
			try {
				require_once 'modules/Contacts/models/ModernService.php';
				Contacts_ModernService::bumpZaloOaUnreadByUserId($ev['oa_user_id']);
			} catch (Exception $e) {
				// best-effort — không chặn ingest
			}
		}

		if (!empty($ev['contact_form_raw']) && self::isOfflineDeskCheckinForm($ev)) {
			require_once 'modules/Leads/models/OfflineGd11Service.php';
			$checkin = Leads_OfflineGd11Service::processDeskCheckinByPhone(
				isset($ev['phone']) ? $ev['phone'] : '',
				$ev['oa_user_id'],
				array(
					'ref_code' => isset($ev['ref']) ? $ev['ref'] : '',
				)
			);
			$result = array(
				'success' => true,
				'offline_checkin' => true,
				'oa_user_id' => $ev['oa_user_id'],
			) + (is_array($checkin) ? $checkin : array());
			self::logWebhookRaw($payload, $ev, isset($result['result']) ? $result['result'] : 'offline_checkin');
			return $result;
		}

		// Khách gửi form điểm danh nhưng chưa có lớp nào kích hoạt → ghi log chờ,
		// KHÔNG tạo lead Online (tránh rác hồ sơ GD 1.2).
		if (!empty($ev['contact_form_raw']) && self::hasDeskCheckinShape($ev)) {
			try {
				require_once 'modules/Leads/models/OfflineClassSessionService.php';
				Leads_OfflineClassSessionService::writeCheckinLog(
					isset($ev['phone']) ? $ev['phone'] : '',
					$ev['oa_user_id'],
					'no_active_class',
					0,
					0,
					'',
					'Không có lớp nào đang kích hoạt — khách chưa được điểm danh',
					array(
						'slot_key' => '',
						'class_name' => '',
						'session_date' => date('Y-m-d'),
					)
				);
			} catch (Exception $e) {
				// best-effort
			}
			self::logWebhookRaw($payload, $ev, 'no_active_class');
			return array(
				'success' => true,
				'offline_checkin' => true,
				'no_active_class' => true,
				'oa_user_id' => $ev['oa_user_id'],
				'message' => 'Chưa kích hoạt lớp nào hôm nay — chưa ghi nhận điểm danh.',
			);
		}

		// Mốc 1: vào OA / follow — tạo hồ sơ Chưa điền form + gửi KB-01 từ CRM.
		if (!empty($ev['is_entry']) && empty($ev['contact_form_raw'])) {
			$stubId = Leads_OnlineGd12Service::ensureStubLead(
				$ev['oa_user_id'],
				isset($ev['oa_id']) ? $ev['oa_id'] : '',
				isset($ev['full_name']) ? $ev['full_name'] : ''
			);
			$state = self::loadState($ev['oa_user_id']);
			$merged = self::mergeState($state, $ev, $payload);
			if ($stubId) {
				$merged['leadid'] = $stubId;
			}
			$merged['is_completed'] = 0;
			self::saveState($ev['oa_user_id'], $merged);
			$linked = self::tryLinkOfflineZaloByPhone($merged, $ev['oa_user_id'], $stubId);
			// Khách quét mã QR (follow OA kèm ref) → gắn tag quét mã lên hồ sơ.
			self::applyQrScanTagsToStub($stubId, $ev);
			return array(
				'success' => true,
				'entry' => true,
				'leadid' => $stubId,
				'oa_user_id' => $ev['oa_user_id'],
				'offline_zalo_linked' => $linked,
			);
		}

		$state = self::loadState($ev['oa_user_id']);
		$merged = self::mergeState($state, $ev, $payload);

		if (!$merged['is_completed']) {
			// Still create/keep stub so D0 can run even without form yet.
			if (empty($merged['leadid'])) {
				$stubId = Leads_OnlineGd12Service::ensureStubLead(
					$ev['oa_user_id'],
					isset($merged['oa_id']) ? $merged['oa_id'] : '',
					isset($merged['full_name']) ? $merged['full_name'] : ''
				);
				if ($stubId) {
					$merged['leadid'] = $stubId;
				}
			}
			$merged['is_completed'] = 0;
			self::saveState($ev['oa_user_id'], $merged);
			$linked = self::tryLinkOfflineZaloByPhone(
				$merged,
				$ev['oa_user_id'],
				isset($merged['leadid']) ? (int) $merged['leadid'] : null
			);
			return array(
				'success' => true,
				'pending' => true,
				'oa_user_id' => $ev['oa_user_id'],
				'missing' => self::missingFields($merged),
				'leadid' => isset($merged['leadid']) ? (int) $merged['leadid'] : 0,
				'offline_zalo_linked' => $linked,
			);
		}

		$fromForm = !empty($ev['contact_form_raw']);
		$existingStubId = !empty($merged['leadid']) ? (int) $merged['leadid'] : 0;
		$merged['_oa_user_id'] = $ev['oa_user_id'];
		if ($fromForm) {
			// Update stub if present; else force-create.
			$lead = self::upsertLeadFromState($merged, $existingStubId > 0 ? $existingStubId : null, $existingStubId <= 0);
			$existingLeadId = $existingStubId;
		} else {
			$existingLeadId = self::resolveTargetLeadId($merged, $state);
			$lead = self::upsertLeadFromState($merged, $existingLeadId > 0 ? $existingLeadId : null, false);
		}
		$newLeadId = isset($lead['crmid']) ? (int) $lead['crmid'] : (isset($lead['id']) ? (int) $lead['id'] : 0);
		if ($newLeadId <= 0) {
			throw new Exception('Không tạo được Lead từ Zalo OA.');
		}
		$merged['leadid'] = $newLeadId;
		$merged['is_completed'] = 1;
		self::saveState($ev['oa_user_id'], $merged);
		$linked = self::tryLinkOfflineZaloByPhone($merged, $ev['oa_user_id'], $newLeadId);

		return array(
			'success' => true,
			'created' => $fromForm || $existingLeadId <= 0,
			'updated' => !$fromForm && $existingLeadId > 0,
			'lead' => $lead,
			'oa_user_id' => $ev['oa_user_id'],
			'offline_zalo_linked' => $linked,
		);
	}

	/**
	 * Ghi raw payload webhook vào bảng log để chẩn đoán.
	 * @param array $payload
	 * @param array $ev
	 * @param string $result
	 */
	protected static function logWebhookRaw(array $payload, array $ev, $result = '') {
		try {
			require_once 'modules/Leads/models/OfflineClassSessionService.php';
			$eventName = '';
			$flat = self::flatten($payload);
			foreach (array('event_name', 'event', 'eventName') as $k) {
				if (!empty($flat[$k])) {
					$eventName = (string) $flat[$k];
					break;
				}
			}
			Leads_OfflineClassSessionService::logWebhook($payload, array(
				'event_name' => $eventName,
				'oa_user_id' => isset($ev['oa_user_id']) ? $ev['oa_user_id'] : '',
				'ref_code' => isset($ev['ref']) ? $ev['ref'] : '',
				'phone' => isset($ev['phone']) ? $ev['phone'] : '',
				'result' => $result,
			));
		} catch (Exception $e) {
			// best-effort — không được chặn luồng điểm danh
		}
	}

	/**
	 * Push OA user id sang lead Offline cùng SĐT (Sheet / offline_status).
	 * @return array{updated:int,lead_ids:int[]}
	 */
	protected static function tryLinkOfflineZaloByPhone(array $merged, $oaUserId, $excludeLeadId = null) {
		$phone = isset($merged['phone']) ? $merged['phone'] : '';
		if (trim((string) $phone) === '' || trim((string) $oaUserId) === '') {
			return array('updated' => 0, 'lead_ids' => array());
		}
		try {
			require_once 'modules/Leads/models/OfflineGd11Service.php';
			return Leads_OfflineGd11Service::linkZaloUserIdByPhone($phone, $oaUserId, $excludeLeadId);
		} catch (Exception $e) {
			return array('updated' => 0, 'lead_ids' => array(), 'error' => $e->getMessage());
		}
	}

	/**
	 * Pick update target; drop stale/deleted leadid and create new when phone changes on form submit.
	 */
	protected static function resolveTargetLeadId(array $merged, array $previousState) {
		$leadId = !empty($merged['leadid']) ? (int) $merged['leadid'] : 0;
		if ($leadId > 0 && !self::leadRecordExists($leadId)) {
			$leadId = 0;
		}

		$phone = self::normalizeVnMobile(isset($merged['phone']) ? $merged['phone'] : '');
		if ($leadId > 0 && $phone !== '') {
			$adb = PearDatabase::getInstance();
			$res = $adb->pquery(
				"SELECT REPLACE(REPLACE(REPLACE(IFNULL(la.phone,''),' ',''),'-',''),'.','') AS p
				 FROM vtiger_leadaddress la
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = la.leadaddressid AND ce.deleted = 0
				 WHERE la.leadaddressid = ?",
				array($leadId)
			);
			$storedPhone = '';
			if ($res && $adb->num_rows($res) > 0) {
				$storedPhone = self::normalizeVnMobile((string) $adb->query_result($res, 0, 'p'));
			}
			if ($storedPhone !== '' && $storedPhone !== $phone) {
				$leadId = 0;
			}
		}

		if ($leadId <= 0 && $phone !== '') {
			$found = Leads_ModernService::findExistingLeadIdByPhoneOrEmail($phone, '');
			if ($found && self::leadRecordExists((int) $found)) {
				$leadId = (int) $found;
			}
		}

		return $leadId;
	}

	protected static function leadRecordExists($leadId) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return false;
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			"SELECT 1 FROM vtiger_crmentity ce
			 INNER JOIN vtiger_leaddetails ld ON ld.leadid = ce.crmid
			 WHERE ce.crmid = ? AND ce.deleted = 0 AND ce.setype = 'Leads'",
			array($leadId)
		);
		return ($res && $adb->num_rows($res) > 0);
	}

	protected static function upsertLeadFromState(array $state, $existingLeadId = null, $forceCreate = false) {
		self::ensureCurrentUser();
		$name = trim((string) $state['full_name']);
		if ($name === '' || self::isPlaceholderName($name)) {
			$name = 'Khách Zalo OA';
		}

		require_once 'modules/Leads/models/OnlineGd12Service.php';

		$formAnswers = self::resolveFormAnswersFromState($state);
		$q1 = $formAnswers['q1'];
		$q2 = $formAnswers['q2'];
		$q3 = $formAnswers['q3'];
		$q4 = $formAnswers['q4'];
		$gd = array('success' => false);
		if ($q1 !== '' && $q4 !== '') {
			$gd = Leads_OnlineGd12Service::compute($q1, $q2, $q3, $q4);
		}

		$statusTag = Leads_OnlineGd12Service::STATUS_CHUA_DK_TK;
		if (!empty($gd['status_tag'])) {
			$statusTag = $gd['status_tag'];
		} elseif ($q1 === '' || $q4 === '') {
			$statusTag = Leads_OnlineGd12Service::STATUS_CHUA_DIEN_FORM;
		}

		$tags = array('zalo', 'mien_phi_online', $statusTag);
		// Gắn thêm tag quét mã Zalo OA (nếu admin cấu hình) — MERGE, không xoá tag cũ.
		$tags = self::mergeQrScanTags($tags, $state, $existingLeadId);
		$qaRaw = self::buildQaRaw($state, $formAnswers, $gd);

		$payload = array(
			'name' => $name,
			'phone' => (string) $state['phone'],
			'email' => (string) $state['email'],
			'address' => (string) $state['address'],
			'companyName' => '-',
			'tags' => $tags,
			'business_model' => !empty($gd['business_model'])
				? Leads_OnlineGd12Service::businessModelKey($gd['business_model'])
				: '',
			'qa_raw' => $qaRaw,
			'screening_result' => '',
			'skip_potential' => 1,
			// Online 1.2 — không đưa vào Sales xác minh 1.1
			'sheet_source' => 0,
			'force_create' => $forceCreate ? 1 : 0,
		);

		$recordId = null;
		if (!$forceCreate) {
			$recordId = ($existingLeadId !== null && (int) $existingLeadId > 0) ? (int) $existingLeadId : null;
			if ($recordId !== null && !self::leadRecordExists($recordId)) {
				$recordId = null;
			}
		}
		try {
			$lead = Leads_ModernService::saveLead($payload, $recordId);
		} catch (Exception $e) {
			if ($recordId !== null && !$forceCreate) {
				$lead = Leads_ModernService::saveLead($payload, null);
			} else {
				throw $e;
			}
		}

		$leadId = 0;
		if (is_array($lead)) {
			$leadId = isset($lead['crmid']) ? (int) $lead['crmid'] : (isset($lead['id']) ? (int) $lead['id'] : 0);
		}
		$oaUid = isset($state['_oa_user_id']) ? trim((string) $state['_oa_user_id']) : '';
		if ($leadId > 0) {
			if (!empty($gd['success'])) {
				Leads_OnlineGd12Service::applyToLead($leadId, $gd, $oaUid);
			}
			if ($oaUid !== '') {
				Leads_OnlineGd12Service::attachZaloUserIdToLead($leadId, $oaUid);
				try {
					self::tryLinkOfflineZaloByPhone($state, $oaUid, $leadId);
				} catch (Exception $e) {
					// best-effort
				}
			}
			// Gắn tag quét mã lên Khách hàng / Cơ hội liên kết (nếu có).
			self::applyQrScanTagsToRelated($leadId, $state);
			$lead = Leads_ModernService::getLead((string) $leadId);
		}
		return $lead;
	}

	/**
	 * Gắn tag quét mã Zalo OA lên hồ sơ stub (khách vừa quét mã / follow OA).
	 *
	 * @param int $leadId
	 * @param array $ev event đã extract (có 'ref' = mã lớp)
	 */
	protected static function applyQrScanTagsToStub($leadId, array $ev) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return;
		}
		try {
			require_once 'modules/Vtiger/helpers/NkApi/ZaloOaQrScanTagHelper.php';
			$ref = isset($ev['ref']) ? trim((string) $ev['ref']) : '';
			$qrTags = NkApi_ZaloOaQrScanTagHelper::tagsForSlot(self::slotKeyForRef($ref));
			if (empty($qrTags)) {
				return;
			}
			global $current_user;
			$userId = (!empty($current_user) && !empty($current_user->id)) ? (int) $current_user->id : 1;
			NkApi_ZaloOaQrScanTagHelper::applyToRecords(array(
				'Leads' => $leadId,
			), $qrTags, $userId);
		} catch (Exception $e) {
			// best-effort
		}
	}

	/**
	 * Gắn tag quét mã Zalo OA lên Khách hàng + Cơ hội đã liên kết với lead.
	 * Best-effort — không ảnh hưởng luồng ingest.
	 *
	 * @param int $leadId
	 * @param array $state
	 */
	protected static function applyQrScanTagsToRelated($leadId, array $state) {
		try {
			require_once 'modules/Vtiger/helpers/NkApi/ZaloOaQrScanTagHelper.php';
			$qrTags = NkApi_ZaloOaQrScanTagHelper::tagsForSlot(self::resolveQrScanSlotKey($state));
			if (empty($qrTags)) {
				return;
			}
			require_once 'modules/Leads/models/ConvertService.php';
			$contactId = (int) Leads_ConvertService::getLinkedContactId($leadId);
			$potentialId = (int) Leads_ConvertService::getLinkedPotentialId($leadId);
			if ($contactId <= 0 && $potentialId <= 0) {
				return;
			}
			global $current_user;
			$userId = (!empty($current_user) && !empty($current_user->id)) ? (int) $current_user->id : 1;
			NkApi_ZaloOaQrScanTagHelper::applyToRecords(array(
				'Contacts' => $contactId,
				'Potentials' => $potentialId,
			), $qrTags, $userId);
		} catch (Exception $e) {
			// best-effort
		}
	}

	/**
	 * Merge tag quét mã Zalo OA vào danh sách tag của lead.
	 *
	 * - Đọc cấu hình (tag chung + tag riêng theo slot lớp nếu có ref).
	 * - Nếu lead đã tồn tại: hợp nhất với tag đang có để KHÔNG mất tag cũ
	 *   (Leads_ModernService::syncTags ghi đè toàn bộ theo list truyền vào).
	 *
	 * @param array $tags tag chuẩn bị lưu
	 * @param array $state trạng thái OA
	 * @param int|null $existingLeadId
	 * @return array
	 */
	protected static function mergeQrScanTags(array $tags, array $state, $existingLeadId = null) {
		try {
			require_once 'modules/Vtiger/helpers/NkApi/ZaloOaQrScanTagHelper.php';
			$slotKey = self::resolveQrScanSlotKey($state);
			$qrTags = NkApi_ZaloOaQrScanTagHelper::tagsForSlot($slotKey);
			if (empty($qrTags)) {
				return $tags;
			}
			if ($existingLeadId > 0) {
				try {
					$existing = Leads_ModernService::getTagsForLeadIdsPublic(array((int) $existingLeadId));
					if (isset($existing[(int) $existingLeadId]) && is_array($existing[(int) $existingLeadId])) {
						$tags = array_merge($tags, $existing[(int) $existingLeadId]);
					}
				} catch (Exception $e) {
					// best-effort — vẫn merge tag mới
				}
			}
			return array_values(array_unique(array_merge($tags, $qrTags)));
		} catch (Exception $e) {
			return $tags;
		}
	}

	/**
	 * Map ref code → slot lớp (slot_1..slot_5).
	 *
	 * @param string $ref
	 * @return string
	 */
	protected static function slotKeyForRef($ref) {
		$ref = trim((string) $ref);
		if ($ref === '') {
			return '';
		}
		try {
			require_once 'modules/Leads/models/OfflineClassSessionService.php';
			$slot = Leads_OfflineClassSessionService::slotByRef($ref);
			if ($slot && !empty($slot['key'])) {
				return (string) $slot['key'];
			}
		} catch (Exception $e) {
			// best-effort
		}
		return '';
	}

	/**
	 * Xác định slot lớp (slot_1..slot_5) từ ref code của payload OA.
	 *
	 * Nguồn ref: field ref/ref_code trong state, trong answers_json, hoặc
	 * bảng map follower → ref (nhớ lúc khách bấm "theo dõi" OA).
	 *
	 * @param array $state
	 * @return string
	 */
	protected static function resolveQrScanSlotKey(array $state) {
		$ref = '';
		foreach (array('ref', 'ref_code') as $k) {
			if (!empty($state[$k])) {
				$ref = trim((string) $state[$k]);
				break;
			}
		}
		if ($ref === '' && !empty($state['answers_json'])) {
			$decoded = json_decode((string) $state['answers_json'], true);
			if (is_array($decoded)) {
				foreach (array('ref', 'ref_code') as $k) {
					if (!empty($decoded[$k])) {
						$ref = trim((string) $decoded[$k]);
						break;
					}
				}
			}
		}
		$oaUserId = trim((string) (isset($state['_oa_user_id']) ? $state['_oa_user_id'] : ''));
		try {
			require_once 'modules/Leads/models/OfflineClassSessionService.php';
			// Ưu tiên map trực tiếp theo ref — không phụ thuộc lớp đang active.
			if ($ref === '' && $oaUserId !== '') {
				$ref = Leads_OfflineClassSessionService::refForUser($oaUserId);
			}
			if ($ref !== '') {
				$slot = Leads_OfflineClassSessionService::slotByRef($ref);
				if ($slot && !empty($slot['key'])) {
					return (string) $slot['key'];
				}
			}
			// Không có ref → dùng lớp đang chạy (nếu chỉ 1 lớp active).
			$resolved = Leads_OfflineClassSessionService::resolveClassForEvent($ref, $oaUserId);
			return isset($resolved['slot_key']) ? (string) $resolved['slot_key'] : '';
		} catch (Exception $e) {
			return '';
		}
	}

	/**
	 * Map Zalo form free-text → GD 1.2 Q1–Q4 codes.
	 * @return array{q1:string,q2:string,q3:string,q4:string,q1_raw:string,q2_raw:string,q3_raw:string,q4_raw:string}
	 */
	protected static function resolveFormAnswersFromState(array $state) {
		require_once 'modules/Leads/models/OnlineGd12Service.php';
		$q1 = trim((string) (isset($state['tinh_trang']) ? $state['tinh_trang'] : ''));
		$q2 = trim((string) (isset($state['thoi_gian']) ? $state['thoi_gian'] : ''));
		$q3 = trim((string) (isset($state['ngan_sach']) ? $state['ngan_sach'] : ''));
		$q4 = trim((string) (isset($state['business_model']) ? $state['business_model'] : ''));

		if (($q1 === '' || $q2 === '' || $q3 === '' || $q4 === '') && !empty($state['answers_json'])) {
			$decoded = json_decode($state['answers_json'], true);
			if (is_array($decoded)) {
				if ($q1 === '' && !empty($decoded['tinh_trang'])) {
					$q1 = trim((string) $decoded['tinh_trang']);
				}
				if ($q2 === '' && !empty($decoded['thoi_gian'])) {
					$q2 = trim((string) $decoded['thoi_gian']);
				}
				if ($q3 === '' && !empty($decoded['ngan_sach'])) {
					$q3 = trim((string) $decoded['ngan_sach']);
				}
				if ($q4 === '' && !empty($decoded['business_model'])) {
					$q4 = trim((string) $decoded['business_model']);
				}
				if (($q1 === '' || $q2 === '' || $q3 === '' || $q4 === '') && !empty($decoded['contact_form_raw'])) {
					$form = self::extractZaloOaContactForm($decoded['contact_form_raw']);
					if ($q1 === '' && !empty($form['tinh_trang'])) {
						$q1 = $form['tinh_trang'];
					}
					if ($q2 === '' && !empty($form['thoi_gian'])) {
						$q2 = $form['thoi_gian'];
					}
					if ($q3 === '' && !empty($form['ngan_sach'])) {
						$q3 = $form['ngan_sach'];
					}
					if ($q4 === '' && !empty($form['business_model'])) {
						$q4 = $form['business_model'];
					}
				}
			}
		}

		return array(
			'q1' => Leads_OnlineGd12Service::parseQ1($q1),
			'q2' => Leads_OnlineGd12Service::parseQ2($q2),
			'q3' => Leads_OnlineGd12Service::parseQ3($q3),
			'q4' => Leads_OnlineGd12Service::parseQ4($q4),
			'q1_raw' => $q1,
			'q2_raw' => $q2,
			'q3_raw' => $q3,
			'q4_raw' => $q4,
		);
	}

	protected static function buildQaRaw(array $state, array $formAnswers, array $gd = array()) {
		$qa = array('source' => 'zalo_oa_form', 'pipeline' => 'gd12_online');
		if (!empty($state['answers_json'])) {
			$decoded = json_decode($state['answers_json'], true);
			if (is_array($decoded)) {
				$qa = array_merge($decoded, $qa);
			}
		}
		if ($formAnswers['q1_raw'] !== '') {
			$qa['Câu 1 – Tình trạng'] = $formAnswers['q1_raw'];
			$qa['tinh_trang'] = $formAnswers['q1_raw'];
		}
		if ($formAnswers['q2_raw'] !== '') {
			$qa['Câu 2 – Thời gian triển khai'] = $formAnswers['q2_raw'];
			$qa['thoi_gian'] = $formAnswers['q2_raw'];
		}
		if ($formAnswers['q3_raw'] !== '') {
			$qa['Câu 3 – Ngân sách'] = $formAnswers['q3_raw'];
			$qa['ngan_sach'] = $formAnswers['q3_raw'];
		}
		if ($formAnswers['q4_raw'] !== '') {
			$qa['Câu 4 – Mô hình'] = $formAnswers['q4_raw'];
		}
		foreach (array('q1', 'q2', 'q3', 'q4') as $k) {
			if (!empty($formAnswers[$k])) {
				$qa['online_' . $k] = $formAnswers[$k];
			}
		}
		if (!empty($gd['eligibility_label'])) {
			$qa['Kết luận điều kiện'] = $gd['eligibility_label'];
		}
		if (!empty($gd['potential_label'])) {
			$qa['Mức độ tiềm năng'] = $gd['potential_label'];
		}
		if (!empty($gd['customer_group_label'])) {
			$qa['Loại khách'] = $gd['customer_group_label'];
		}
		return $qa;
	}

	protected static function isPlaceholderName($name) {
		$n = trim((string) $name);
		if ($n === '') {
			return true;
		}
		$f = self::fold($n);
		return ($f === 'khach zalo oa' || $f === 'khach zalo');
	}

protected static function ensureCurrentUser() {
	global $current_user;
	if ($current_user && !empty($current_user->id)) {
		return;
	}
	require_once 'modules/Users/Users.php';
	$admin = Users::getActiveAdminUser();
	if (!$admin || empty($admin->id)) {
		throw new Exception('Không tìm thấy admin user để tạo Lead từ Zalo OA.');
	}
	$current_user = $admin;
	vglobal('current_user', $admin);
}

	/**
	 * Complete when we have name + valid VN mobile (email optional).
	 */
	protected static function missingFields(array $state) {
		$missing = array();
		$name = trim((string) $state['full_name']);
		if ($name === '' || self::isPlaceholderName($name)) {
			$missing[] = 'full_name';
		}
		$phone = trim((string) $state['phone']);
		if ($phone === '' || !self::isValidVnMobile($phone)) {
			$missing[] = 'phone';
		}
		return $missing;
	}

	protected static function mergeState(array $state, array $ev, array $payload) {
		$out = $state;
		if (!$out) {
			$out = self::emptyState();
		}
		if (!empty($out['phone']) && !self::isValidVnMobile($out['phone'])) {
			$out['phone'] = '';
		}

		$fromForm = !empty($ev['contact_form_raw']);
		if (!empty($ev['oa_id'])) {
			$out['oa_id'] = $ev['oa_id'];
		}

		$incomingName = trim((string) (isset($ev['full_name']) ? $ev['full_name'] : ''));
		if ($incomingName !== '' && !self::isPlaceholderName($incomingName)) {
			if ($fromForm || trim((string) $out['full_name']) === '' || self::isPlaceholderName($out['full_name'])) {
				$out['full_name'] = $incomingName;
			}
		}

		$incomingPhone = trim((string) (isset($ev['phone']) ? $ev['phone'] : ''));
		if ($incomingPhone !== '' && self::isValidVnMobile($incomingPhone)) {
			if ($fromForm || trim((string) $out['phone']) === '' || !self::isValidVnMobile($out['phone'])) {
				$out['phone'] = $incomingPhone;
			}
		}

		if (!empty($ev['email'])) {
			$out['email'] = $ev['email'];
		}
		if (!empty($ev['address'])) {
			$out['address'] = $ev['address'];
		}
		if (!empty($ev['business_model'])) {
			$out['business_model'] = $ev['business_model'];
		}
		if (!empty($ev['tinh_trang'])) {
			$out['tinh_trang'] = $ev['tinh_trang'];
		}
		if (!empty($ev['thoi_gian'])) {
			$out['thoi_gian'] = $ev['thoi_gian'];
		}
		if (!empty($ev['ngan_sach'])) {
			$out['ngan_sach'] = $ev['ngan_sach'];
		}

		if ($fromForm) {
			$out['leadid'] = !empty($out['leadid']) ? $out['leadid'] : 0;
		}
		if (!empty($out['leadid']) && !self::leadRecordExists((int) $out['leadid'])) {
			$out['leadid'] = 0;
		}

		$answers = array('source' => 'zalo_oa_form');
		if (!empty($out['answers_json'])) {
			$decoded = json_decode($out['answers_json'], true);
			if (is_array($decoded)) {
				$answers = array_merge($decoded, $answers);
			}
		}
		foreach (array('full_name', 'phone', 'email', 'address', 'business_model', 'tinh_trang', 'thoi_gian', 'ngan_sach') as $k) {
			if (!empty($out[$k])) {
				$answers[$k] = $out[$k];
			}
		}
		if ($fromForm) {
			$answers['contact_form_raw'] = $ev['contact_form_raw'];
		}
		$out['answers_json'] = json_encode($answers, JSON_UNESCAPED_UNICODE);
		$out['last_payload'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
		$out['is_completed'] = empty(self::missingFields($out)) ? 1 : 0;
		return $out;
	}

	protected static function emptyState() {
		return array(
			'oa_id' => '',
			'full_name' => '',
			'phone' => '',
			'email' => '',
			'address' => '',
			'business_model' => '',
			'tinh_trang' => '',
			'thoi_gian' => '',
			'ngan_sach' => '',
			'sales_channel' => '',
			'answers_json' => '',
			'last_payload' => '',
			'leadid' => 0,
			'is_completed' => 0,
		);
	}

	protected static function extractEvent(array $payload) {
		$ev = array(
			'oa_user_id' => '',
			'oa_id' => '',
			'full_name' => '',
			'phone' => '',
			'email' => '',
			'address' => '',
			'business_model' => '',
			'tinh_trang' => '',
			'thoi_gian' => '',
			'ngan_sach' => '',
			'contact_form_raw' => '',
			'is_entry' => false,
			'is_user_message' => false,
			'ref' => '',
		);

		$flat = self::flatten($payload);
		$eventName = '';
		foreach (array('event_name', 'event', 'eventName') as $ek) {
			if (!empty($flat[$ek])) {
				$eventName = strtolower(trim((string) $flat[$ek]));
				break;
			}
		}

		// OA entry / follow / open chat (Mốc 1)
		$entryHints = array(
			'follow', 'user_follow_oa', 'oa_follow', 'follow_oa',
			'user_click_button', 'user_click_chatnow',
			'user_received_message', 'open_chat',
		);
		if ($eventName !== '') {
			foreach ($entryHints as $h) {
				if ($eventName === $h || strpos($eventName, $h) !== false) {
					$ev['is_entry'] = true;
					break;
				}
			}
		}
		// Tin inbound từ khách (badge Contacts).
		$userMsgHints = array(
			'user_send_text', 'user_send_image', 'user_send_sticker', 'user_send_file',
			'user_send_link', 'user_send_gif', 'user_send_audio', 'user_send_video',
			'user_send_location', 'user_send_business_card',
		);
		if ($eventName !== '') {
			foreach ($userMsgHints as $h) {
				if ($eventName === $h || strpos($eventName, 'user_send') === 0) {
					$ev['is_user_message'] = true;
					break;
				}
			}
		}

		$senderId = !empty($flat['sender.id']) ? trim((string) $flat['sender.id']) : '';
		$recipientId = !empty($flat['recipient.id']) ? trim((string) $flat['recipient.id']) : '';

		// Event "follow" mang ref code của link QR (định danh lớp học).
		foreach (array('ref', 'ref_code', 'param.ref', 'follow.ref', 'shared_info.ref', 'message.ref', 'source.ref', 'data.ref', 'event.ref', 'user.ref') as $key) {
			if (!empty($flat[$key]) && is_scalar($flat[$key])) {
				$ev['ref'] = trim((string) $flat[$key]);
				break;
			}
		}
		// Zalo có thể gửi ref là URL đầy đủ — rút ra mã ?id=.
		if ($ev['ref'] !== '' && strpos($ev['ref'], '?') !== false) {
			try {
				require_once 'modules/Leads/models/OfflineClassSessionService.php';
				$parsed = Leads_OfflineClassSessionService::extractRefFromUrl($ev['ref']);
				if ($parsed !== '') {
					$ev['ref'] = $parsed;
				}
			} catch (Exception $e) {
				// best-effort
			}
		}

		$isOaOutbound = ($eventName !== '' && strpos($eventName, 'oa_send') === 0);
		if ($isOaOutbound && $recipientId !== '') {
			$ev['oa_user_id'] = $recipientId;
			if ($senderId !== '') {
				$ev['oa_id'] = $senderId;
			}
		} else {
			foreach (array('sender.id', 'follower.id', 'source.uid', 'from.id', 'user_id_by_app', 'user_id', 'uid') as $key) {
				if (!empty($flat[$key])) {
					$ev['oa_user_id'] = trim((string) $flat[$key]);
					break;
				}
			}
			if ($ev['oa_user_id'] === '' && $recipientId !== '') {
				$ev['oa_user_id'] = $recipientId;
			}
			if ($senderId !== '' && $recipientId !== '' && $ev['oa_user_id'] === $senderId) {
				$ev['oa_id'] = $recipientId;
			}
		}

		foreach (array('oa_id', 'oa.id', 'app.oa_id', 'recipient.oa_id') as $key) {
			if ($ev['oa_id'] === '' && !empty($flat[$key])) {
				$ev['oa_id'] = trim((string) $flat[$key]);
			}
		}

		$messageText = '';
		if (!empty($flat['message.text'])) {
			$messageText = trim((string) $flat['message.text']);
		} elseif (!empty($flat['text'])) {
			$messageText = trim((string) $flat['text']);
		}

		$form = self::extractZaloOaContactForm($messageText);
		if (!empty($form['matched'])) {
			if (!empty($form['full_name'])) {
				$ev['full_name'] = $form['full_name'];
			}
			if (!empty($form['phone'])) {
				$ev['phone'] = $form['phone'];
			}
			if (!empty($form['address'])) {
				$ev['address'] = $form['address'];
			}
			if (!empty($form['business_model'])) {
				$ev['business_model'] = $form['business_model'];
			}
			if (!empty($form['tinh_trang'])) {
				$ev['tinh_trang'] = $form['tinh_trang'];
			}
			if (!empty($form['thoi_gian'])) {
				$ev['thoi_gian'] = $form['thoi_gian'];
			}
			if (!empty($form['ngan_sach'])) {
				$ev['ngan_sach'] = $form['ngan_sach'];
			}
			$ev['contact_form_raw'] = $messageText;
			$ev['is_entry'] = false;
			// OA confirmation (oa_send*): user is recipient. Do not swap on user_send_text.
			if ($isOaOutbound && $recipientId !== '' && $senderId !== '') {
				$ev['oa_user_id'] = $recipientId;
				$ev['oa_id'] = $senderId;
			}
		}

		if ($ev['full_name'] === '') {
			foreach (array('sender.name', 'sender.display_name', 'follower.name', 'follower.display_name', 'contact.name', 'shared_info.name', 'user.name') as $key) {
				if (!empty($flat[$key])) {
					$ev['full_name'] = trim((string) $flat[$key]);
					break;
				}
			}
		}

		if ($ev['phone'] === '' && $messageText !== '') {
			$phone = self::extractPhone($messageText);
			if ($phone !== '') {
				$ev['phone'] = $phone;
			}
		}

		return $ev;
	}

	/**
	 * Parse Zalo OA contact form confirmation.
	 * Example:
	 * Bạn đã gửi thông tin cho OA ... với nội dung:
	 * Họ Tên: Đặng Quốc Huy
	 * Số điện thoại: 0906345551
	 * Địa chỉ: 213 LTT, Phường Phước Long, Thành phố Hồ Chí Minh
	 * Tình trạng: Chuẩn bị mở quán
	 * Mô hình kinh doanh: cà phê sân vườn
	 * Ngân sách: 300–500 triệu
	 */
	protected static function extractZaloOaContactForm($text) {
		$out = array(
			'matched' => false,
			'full_name' => '',
			'phone' => '',
			'address' => '',
			'business_model' => '',
			'tinh_trang' => '',
			'thoi_gian' => '',
			'ngan_sach' => '',
		);
		$text = self::normalizeMessageText($text);
		if ($text === '') {
			return $out;
		}

		$fold = self::fold($text);
		$looksLikeForm = (strpos($fold, 'ban da gui thong tin cho oa') !== false)
			|| (strpos($fold, 'chia se thong tin') !== false)
			|| (strpos($fold, 'xin duoc nhan thong tin') !== false)
			|| (strpos($fold, 'ho ten') !== false && strpos($fold, 'so dien thoai') !== false)
			|| (strpos($fold, 'nguoi dang ky') !== false && strpos($fold, 'so dien thoai') !== false);
		if (!$looksLikeForm) {
			return $out;
		}

		$out['matched'] = true;
		$out['full_name'] = self::extractLabeledValue($text, array(
			'họ\s*tên',
			'ho\s*ten',
			'người\s*đăng\s*ký',
			'nguoi\s*dang\s*ky',
		));
		$phoneRaw = self::extractLabeledValue($text, array(
			'số\s*điện\s*thoại',
			'so\s*dien\s*thoai',
		));
		$out['phone'] = self::extractPhone($phoneRaw !== '' ? $phoneRaw : $text);
		$out['address'] = self::extractLabeledValue($text, array(
			'địa\s*chỉ',
			'dia\s*chi',
		));
		$out['tinh_trang'] = self::extractLabeledValue($text, array(
			'tình\s*trạng',
			'tinh\s*trang',
		));
		$out['thoi_gian'] = self::extractLabeledValue($text, array(
			'thời\s*gian\s*triển\s*khai',
			'thoi\s*gian\s*trien\s*khai',
			'thời\s*gian',
			'thoi\s*gian',
			'dự\s*định\s*triển\s*khai',
			'du\s*dinh\s*trien\s*khai',
		));
		$out['business_model'] = self::extractLabeledValue($text, array(
			'mô\s*hình\s*kinh\s*doanh',
			'mo\s*hinh\s*kinh\s*doanh',
			'mô\s*hình',
			'mo\s*hinh',
		));
		$out['ngan_sach'] = self::extractLabeledValue($text, array(
			'ngân\s*sách',
			'ngan\s*sach',
		));

		return $out;
	}

	/**
	 * Điểm danh lớp offline: chỉ họ tên + SĐT, hoặc kịch bản nhap-thong-tin-lop-offline.
	 * Form giai đoạn 1.2 còn tình trạng / mô hình / ngân sách / địa chỉ.
	 *
	 * Chỉ coi là điểm danh lớp khi đang có ít nhất 1 lớp được KÍCH HOẠT hôm nay —
	 * tránh điểm danh nhầm khi admin chưa mở lớp.
	 */
	protected static function isOfflineDeskCheckinForm(array $ev) {
		if (!self::hasDeskCheckinShape($ev)) {
			return false;
		}
		// Cần ít nhất 1 lớp đang kích hoạt (hôm nay, hoặc lớp kéo dài qua nửa đêm).
		try {
			require_once 'modules/Leads/models/OfflineClassSessionService.php';
			$active = Leads_OfflineClassSessionService::activeSessionsToday();
			if (empty($active)) {
				$active = Leads_OfflineClassSessionService::activeSessions();
			}
			if (empty($active)) {
				return false;
			}
		} catch (Exception $e) {
			// Không xác định được → cho qua để không mất điểm danh.
		}
		return true;
	}

	/**
	 * Hình dạng form điểm danh lớp (không phụ thuộc lớp có active hay không).
	 * Dùng để biết "khách đang cố điểm danh" dù chưa mở lớp.
	 */
	protected static function hasDeskCheckinShape(array $ev) {
		$raw = isset($ev['contact_form_raw']) ? (string) $ev['contact_form_raw'] : '';
		$fold = self::fold($raw);
		$hasPhone = trim((string) (isset($ev['phone']) ? $ev['phone'] : '')) !== '';
		if (!$hasPhone) {
			return false;
		}
		if (strpos($fold, 'nhap thong tin lop offline') !== false
			|| strpos($fold, 'diem danh lop') !== false
			|| strpos($fold, 'xin duoc nhan thong tin') !== false
			|| strpos($fold, 'nguoi dang ky') !== false) {
			return true;
		}
		// Form giai đoạn 1.2 (có tình trạng / mô hình / ngân sách / địa chỉ) không phải điểm danh.
		$extra = array('tinh_trang', 'business_model', 'ngan_sach', 'address', 'thoi_gian');
		foreach ($extra as $key) {
			if (!empty($ev[$key]) && trim((string) $ev[$key]) !== '') {
				return false;
			}
		}
		return true;
	}

	protected static function normalizeMessageText($text) {
		$text = trim((string) $text);
		if ($text === '') {
			return '';
		}
		$text = str_replace(array("\\r\\n", "\\n", "\\r"), array("\n", "\n", "\n"), $text);
		return html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
	}

	/**
	 * @param string $text
	 * @param string[] $labelPatterns regex fragments (unicode), without trailing colon
	 */
	protected static function extractLabeledValue($text, array $labelPatterns) {
		$text = self::normalizeMessageText($text);
		foreach ($labelPatterns as $label) {
			$pattern = '/(?:\*\*)?\s*' . $label . '\s*(?:\*\*)?\s*[:：]\s*([^\r\n]+)/iu';
			if (preg_match($pattern, $text, $m)) {
				$value = trim((string) $m[1]);
				$value = preg_replace('/\*+/u', '', $value);
				$value = trim($value, " \t\"'“”");
				$value = preg_replace('/\s+/u', ' ', $value);
				if ($value !== '') {
					return $value;
				}
			}
		}
		return '';
	}

	protected static function extractPhone($text) {
		if (!is_string($text) || $text === '') {
			return '';
		}
		preg_match_all('/(\+?\d[\d\s\.\-]{7,}\d)/', $text, $m);
		if (empty($m[1])) {
			return '';
		}
		foreach ($m[1] as $raw) {
			$normalized = self::normalizeVnMobile($raw);
			if ($normalized !== '') {
				return $normalized;
			}
		}
		return '';
	}

	protected static function normalizeVnMobile($raw) {
		$digits = preg_replace('/\D+/', '', (string) $raw);
		if ($digits === '') {
			return '';
		}
		if (strpos($digits, '84') === 0 && strlen($digits) >= 11) {
			$digits = '0' . substr($digits, 2);
		}
		if (!self::isValidVnMobile($digits)) {
			return '';
		}
		return $digits;
	}

	protected static function isValidVnMobile($phone) {
		$digits = preg_replace('/\D+/', '', (string) $phone);
		if ($digits === '') {
			return false;
		}
		if (strpos($digits, '84') === 0 && strlen($digits) >= 11) {
			$digits = '0' . substr($digits, 2);
		}
		return (bool) preg_match('/^0[35789]\d{8}$/', $digits);
	}

	protected static function flatten($data, $prefix = '') {
		$out = array();
		if (!is_array($data)) {
			return $out;
		}
		foreach ($data as $k => $v) {
			$key = $prefix === '' ? (string) $k : ($prefix . '.' . $k);
			if (is_array($v)) {
				$out = array_merge($out, self::flatten($v, $key));
			} else {
				$out[$key] = $v;
			}
		}
		return $out;
	}

	protected static function fold($s) {
		$s = trim(mb_strtolower((string) $s, 'UTF-8'));
		$map = array(
			'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
			'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
			'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
			'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
			'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
			'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y',
			'đ'=>'d',
		);
		$s = strtr($s, $map);
		$s = preg_replace('/[^a-z0-9\+\@\.\-\s]+/u', ' ', $s);
		return trim(preg_replace('/\s+/', ' ', $s));
	}

	protected static function loadState($oaUserId) {
		$adb = PearDatabase::getInstance();
		$rs = $adb->pquery(
			'SELECT * FROM ' . self::STATE_TABLE . ' WHERE oa_user_id = ? LIMIT 1',
			array((string) $oaUserId)
		);
		if (!$rs || $adb->num_rows($rs) < 1) {
			return array();
		}
		return array(
			'oa_id' => (string) $adb->query_result($rs, 0, 'oa_id'),
			'full_name' => (string) $adb->query_result($rs, 0, 'full_name'),
			'phone' => (string) $adb->query_result($rs, 0, 'phone'),
			'email' => (string) $adb->query_result($rs, 0, 'email'),
			'address' => self::columnValue($adb, $rs, 'address'),
			'business_model' => (string) $adb->query_result($rs, 0, 'business_model'),
			'sales_channel' => (string) $adb->query_result($rs, 0, 'sales_channel'),
			'answers_json' => (string) $adb->query_result($rs, 0, 'answers_json'),
			'last_payload' => (string) $adb->query_result($rs, 0, 'last_payload'),
			'leadid' => (int) $adb->query_result($rs, 0, 'leadid'),
			'is_completed' => (int) $adb->query_result($rs, 0, 'is_completed'),
		);
	}

	protected static function columnValue($adb, $rs, $column) {
		$val = $adb->query_result($rs, 0, $column);
		return $val !== null && $val !== '' ? (string) $val : '';
	}

	protected static function saveState($oaUserId, array $state) {
		$adb = PearDatabase::getInstance();
		$now = date('Y-m-d H:i:s');
		$exists = $adb->pquery('SELECT oa_user_id FROM ' . self::STATE_TABLE . ' WHERE oa_user_id = ? LIMIT 1', array($oaUserId));
		$params = array(
			(string) $state['oa_id'],
			(string) $state['full_name'],
			(string) $state['phone'],
			(string) $state['email'],
			(string) $state['address'],
			(string) $state['business_model'],
			(string) $state['sales_channel'],
			(string) $state['answers_json'],
			(string) $state['last_payload'],
			(int) $state['leadid'],
			(int) $state['is_completed'],
			$now,
		);
		if ($exists && $adb->num_rows($exists) > 0) {
			$adb->pquery(
				'UPDATE ' . self::STATE_TABLE . '
				 SET oa_id = ?, full_name = ?, phone = ?, email = ?, address = ?, business_model = ?, sales_channel = ?,
					 answers_json = ?, last_payload = ?, leadid = ?, is_completed = ?, updated_at = ?
				 WHERE oa_user_id = ?',
				array_merge($params, array((string) $oaUserId))
			);
			return;
		}
		$adb->pquery(
			'INSERT INTO ' . self::STATE_TABLE . '
			 (oa_user_id, oa_id, full_name, phone, email, address, business_model, sales_channel, answers_json, last_payload, leadid, is_completed, created_at, updated_at)
			 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
			array_merge(array((string) $oaUserId), $params, array($now))
		);
	}
}
