<?php
/*+***********************************************************************************
 * Zalo OA — Gắn tag CRM khi khách quét mã QR / gửi biểu mẫu OA.
 *
 * Chiều ngược lại của NkApi_ZaloOaTagSyncHelper (đó là CRM → OA).
 * Chiều này là OA → CRM: khi khách quét mã Zalo OA (5 link QR lớp học hoặc
 * OA form GĐ 1.2), thông tin vào CRM sẽ được gắn thêm các tag CRM đã có sẵn.
 *
 * Cấu hình nằm trong extra của connection 'zalo_oa':
 *   qr_scan_tags    — danh sách tag áp cho MỌI lần quét (phân cách bằng dấu phẩy)
 *   qr_scan_targets — module áp dụng: Leads,Contacts,Potentials
 *   class_qr_links[slot_N].tags — tag riêng theo từng mã QR lớp (ghi đè chung)
 *
 * Nguyên tắc:
 *  - Chỉ dùng tag ĐÃ CÓ trong mk_tag_catalog (bộ tag HelpDesk Rules).
 *  - Gắn theo kiểu MERGE — không xoá tag sẵn có (zalo, xac_nhan_tham_gia,
 *    Offline_{Lớp}…).
 *  - Tag đã cấu hình được tự thêm vào tag_sync_whitelist để đẩy lên nhãn OA.
 *  - Mọi lỗi đều best-effort — không được làm hỏng luồng ingest.
 *************************************************************************************/

class NkApi_ZaloOaQrScanTagHelper {

	const CODE = 'zalo_oa';

	const DEFAULT_TARGETS = 'Leads,Contacts,Potentials';

	/**
	 * Đọc cấu hình gắn tag khi quét mã.
	 * @return array{enabled:string,tags:array,targets:array,slot_tags:array}
	 */
	public static function getConfig() {
		$extra = array();
		try {
			require_once 'modules/Vtiger/helpers/NkApiConnection.php';
			$row = NkApiConnection::getRow(self::CODE);
			if (isset($row['extra']) && is_array($row['extra'])) {
				$extra = $row['extra'];
			}
		} catch (Exception $e) {
			$extra = array();
		}

		$enabled = '1';
		if (isset($extra['qr_scan_enabled']) && trim((string) $extra['qr_scan_enabled']) !== '') {
			$enabled = trim((string) $extra['qr_scan_enabled']);
		}

		$rawTags = isset($extra['qr_scan_tags']) ? (string) $extra['qr_scan_tags'] : '';
		$tags = self::splitList($rawTags);

		$rawTargets = isset($extra['qr_scan_targets']) ? trim((string) $extra['qr_scan_targets']) : '';
		$targets = self::splitList($rawTargets !== '' ? $rawTargets : self::DEFAULT_TARGETS);

		// Tag riêng theo slot — đọc từ class_qr_links.
		$slotTags = array();
		$slots = isset($extra['class_qr_links']) ? $extra['class_qr_links'] : array();
		if (is_string($slots)) {
			$decoded = json_decode($slots, true);
			$slots = is_array($decoded) ? $decoded : array();
		}
		if (is_array($slots)) {
			foreach ($slots as $key => $row) {
				if (!is_array($row)) {
					continue;
				}
				$slotKey = '';
				if (isset($row['key']) && trim((string) $row['key']) !== '') {
					$slotKey = trim((string) $row['key']);
				} elseif (is_string($key) && preg_match('/^slot_[1-5]$/', $key)) {
					$slotKey = $key;
				}
				if ($slotKey === '' || !isset($row['tags'])) {
					continue;
				}
				$list = self::splitList((string) $row['tags']);
				if (!empty($list)) {
					$slotTags[$slotKey] = $list;
				}
			}
		}

		return array(
			'enabled' => $enabled,
			'tags' => $tags,
			'targets' => $targets,
			'slot_tags' => $slotTags,
		);
	}

	/**
	 * Tách danh sách theo dấu phẩy / dấu xuống dòng / dấu chấm phẩy.
	 */
	public static function splitList($raw) {
		$raw = (string) $raw;
		$parts = preg_split('/[\r\n,;]+/', $raw);
		$out = array();
		foreach ((array) $parts as $part) {
			$part = trim((string) $part);
			if ($part === '') {
				continue;
			}
			$out[] = $part;
		}
		return array_values(array_unique($out));
	}

	/**
	 * Danh sách tag sẽ gắn cho 1 lần quét (chung + riêng slot).
	 *
	 * @param string $slotKey
	 * @return array
	 */
	public static function tagsForSlot($slotKey = '') {
		$cfg = self::getConfig();
		if ($cfg['enabled'] === '0') {
			return array();
		}
		$out = $cfg['tags'];
		$slotKey = trim((string) $slotKey);
		if ($slotKey !== '' && isset($cfg['slot_tags'][$slotKey])) {
			// Tag riêng của slot được GHI ĐÈ danh sách chung.
			$out = $cfg['slot_tags'][$slotKey];
		}
		return array_values(array_unique($out));
	}

	/**
	 * Gắn tag lên 1 record (Lead / Contact / Opportunity) — kiểu MERGE.
	 *
	 * @param string $module Leads|Contacts|Potentials
	 * @param int $recordId
	 * @param array $tagNames
	 * @param int $userId
	 * @return array{success:bool,applied:array,error:string}
	 */
	public static function applyTags($module, $recordId, array $tagNames, $userId = 0) {
		$out = array('success' => true, 'applied' => array(), 'error' => '');
		$recordId = (int) $recordId;
		if ($recordId <= 0 || empty($tagNames)) {
			return $out;
		}
		try {
			switch ($module) {
				case 'Leads':
					$current = self::currentLeadTags($recordId, $userId);
					$merged = array_values(array_unique(array_merge($current, $tagNames)));
					Leads_ModernService::syncTagsPublic($recordId, $merged, $userId);
					break;
				case 'Contacts':
					$current = self::currentContactTags($recordId, $userId);
					// Contacts chuẩn hoá tên tag về key (vd "Khách quét mã" → "khach_quet_ma").
					$merged = self::mergeNormalized($current, $tagNames, 'Contacts');
					Contacts_ModernService::saveTags($recordId, $merged, $userId);
					break;
				case 'Potentials':
					$current = self::currentPotentialTags($recordId, $userId);
					$merged = self::mergeNormalized($current, $tagNames, 'Potentials');
					Potentials_ModernService::saveTags($recordId, $merged, $userId);
					break;
				default:
					return $out;
			}
			$out['applied'] = array_values($tagNames);
		} catch (Exception $e) {
			$out['success'] = false;
			$out['error'] = $e->getMessage();
		}
		return $out;
	}

	/**
	 * Gắn tag quét mã lên nhiều record (Lead + Contact + Opportunity).
	 *
	 * @param array $records array{Leads:int,Contacts:int,Potentials:int}
	 * @param array $tagNames
	 * @param int $userId
	 * @return array
	 */
	public static function applyToRecords(array $records, array $tagNames, $userId = 0) {
		$out = array('success' => true, 'applied' => array(), 'records' => 0, 'error' => '');
		if (empty($tagNames)) {
			return $out;
		}
		$cfg = self::getConfig();
		foreach ($records as $module => $recordId) {
			$recordId = (int) $recordId;
			if ($recordId <= 0) {
				continue;
			}
			if (!in_array($module, $cfg['targets'], true)) {
				continue;
			}
			$res = self::applyTags($module, $recordId, $tagNames, $userId);
			if (empty($res['success'])) {
				$out['success'] = false;
				$out['error'] = $res['error'];
				continue;
			}
			$out['records']++;
			$out['applied'] = array_merge($out['applied'], $res['applied']);
		}
		$out['applied'] = array_values(array_unique($out['applied']));
		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Tag hiện tại của record
	 * ------------------------------------------------------------------ */

	/**
	 * Hợp nhất danh sách tag theo key chuẩn hoá của module.
	 *
	 * Contacts / Potentials chuẩn hoá tên tag về key (vd "Khách quét mã" →
	 * "khach_quet_ma"). Nếu merge thẳng tên gốc, tag mới sẽ bị tạo 2 bản ghi
	 * (tên gốc + key) trong vtiger_freetags. Hàm này chuẩn hoá cả 2 vế trước
	 * khi hợp nhất.
	 *
	 * @param array $current
	 * @param array $incoming
	 * @param string $module Contacts|Potentials
	 * @return array
	 */
	protected static function mergeNormalized(array $current, array $incoming, $module) {
		$normalizer = null;
		if ($module === 'Contacts') {
			require_once 'modules/Contacts/helpers/ContactTagCatalog.php';
			$normalizer = array('Contacts_ContactTagCatalog', 'normalizeKey');
		} elseif ($module === 'Potentials') {
			require_once 'modules/Potentials/helpers/OppTagCatalog.php';
			$normalizer = array('Potentials_OppTagCatalog', 'normalizeKey');
		}
		if (!$normalizer) {
			return array_values(array_unique(array_merge($current, $incoming)));
		}
		$out = array();
		$seen = array();
		foreach (array_merge($current, $incoming) as $name) {
			$name = trim((string) $name);
			if ($name === '') {
				continue;
			}
			$key = call_user_func($normalizer, $name);
			if ($key === '') {
				continue;
			}
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$out[] = $name;
		}
		return $out;
	}

	protected static function currentLeadTags($leadId, $userId) {
		try {
			require_once 'modules/Leads/models/ModernService.php';
			$map = Leads_ModernService::getTagsForLeadIdsPublic(array((int) $leadId), $userId);
			return isset($map[$leadId]) ? array_values($map[$leadId]) : array();
		} catch (Exception $e) {
			return array();
		}
	}

	protected static function currentContactTags($contactId, $userId) {
		try {
			require_once 'modules/Contacts/models/ModernService.php';
			$map = Contacts_ModernService::getTagsForContactIdsPublic(array((int) $contactId), $userId);
			return isset($map[$contactId]) ? array_values($map[$contactId]) : array();
		} catch (Exception $e) {
			return array();
		}
	}

	protected static function currentPotentialTags($potentialId, $userId) {
		try {
			require_once 'modules/Potentials/models/ModernService.php';
			$map = Potentials_ModernService::getTagsForPotentialIdsPublic(array((int) $potentialId), $userId);
			return isset($map[$potentialId]) ? array_values($map[$potentialId]) : array();
		} catch (Exception $e) {
			return array();
		}
	}

	/* ------------------------------------------------------------------ *
	 * Danh mục tag (mk_tag_catalog)
	 * ------------------------------------------------------------------ */

	/**
	 * Danh sách tag CRM có sẵn (mk_tag_catalog) — nguồn cho UI chọn tag.
	 *
	 * @return array list of {id,name,category,color,scope_lead,scope_opp,scope_contact}
	 */
	public static function catalogTags() {
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			return HelpDesk_TagRuleEngineService::getInstance()->getTags();
		} catch (Exception $e) {
			return array();
		}
	}

	/**
	 * Đảm bảo các tag dùng cho quét mã tồn tại trong mk_tag_catalog và có đủ
	 * scope cho các module được chọn. Trả về danh sách tag KHÔNG hợp lệ.
	 *
	 * @param array $tagNames
	 * @param array $targets
	 * @return array list of tag bị loại
	 */
	public static function ensureCatalogTags(array $tagNames, array $targets = array()) {
		$invalid = array();
		if (empty($tagNames)) {
			return $invalid;
		}
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$engine = HelpDesk_TagRuleEngineService::getInstance();
		} catch (Exception $e) {
			return $invalid;
		}
		$wantLead = in_array('Leads', $targets, true);
		$wantOpp = in_array('Potentials', $targets, true);
		$wantContact = in_array('Contacts', $targets, true);
		foreach ($tagNames as $name) {
			$name = trim((string) $name);
			if ($name === '') {
				continue;
			}
			$row = $engine->resolveTagInCatalog($name);
			if (!$row) {
				// Chưa có trong catalog → tạo mới với scope đầy đủ.
				try {
					$engine->upsertTag(array(
						'name' => $name,
						'category' => 'Quét mã Zalo OA',
						'description' => 'Tự động gắn khi khách quét mã Zalo OA.',
						'scope_lead' => $wantLead ? 1 : 0,
						'scope_opp' => $wantOpp ? 1 : 0,
						'scope_contact' => $wantContact ? 1 : 0,
					), true);
				} catch (Exception $e) {
					$invalid[] = $name;
				}
				continue;
			}
			// Đã có → bật scope cho các module đang chọn (nếu đang tắt).
			// upsertTag mặc định scope còn lại = 1 nên phải truyền đủ 3 scope.
			$scopeLead = (!empty($row['scope_lead']) || $wantLead) ? 1 : 0;
			$scopeOpp = (!empty($row['scope_opp']) || $wantOpp) ? 1 : 0;
			$scopeContact = (!empty($row['scope_contact']) || $wantContact) ? 1 : 0;
			$changed = ($scopeLead !== (int) $row['scope_lead'])
				|| ($scopeOpp !== (int) $row['scope_opp'])
				|| ($scopeContact !== (int) $row['scope_contact']);
			if ($changed) {
				try {
					$engine->upsertTag(array(
						'id' => $row['id'],
						'name' => $row['name'],
						'category' => isset($row['category']) ? $row['category'] : null,
						'description' => isset($row['description']) ? $row['description'] : null,
						// Giữ nguyên group để không mất liên kết nhóm tag.
						'group_id' => isset($row['group_id']) ? $row['group_id'] : null,
						'scope_lead' => $scopeLead,
						'scope_opp' => $scopeOpp,
						'scope_contact' => $scopeContact,
					), false);
				} catch (Exception $e) {
					// best-effort — tag vẫn gắn được ở Lead
				}
			}
		}
		return $invalid;
	}

	/* ------------------------------------------------------------------ *
	 * Whitelist đẩy nhãn lên OA
	 * ------------------------------------------------------------------ */

	/**
	 * Gộp thêm tag quét mã vào tag_sync_whitelist (để được đẩy lên nhãn OA).
	 *
	 * Thao tác trên bộ nhớ — caller tự lưu extra. Dùng khi adapter lưu cấu hình.
	 *
	 * @param array $extra
	 * @param array $tagNames
	 * @return array extra sau khi gộp
	 */
	public static function mergeWhitelist(array $extra, array $tagNames) {
		if (empty($tagNames)) {
			return $extra;
		}
		$current = isset($extra['tag_sync_whitelist'])
			? self::splitList((string) $extra['tag_sync_whitelist'])
			: array();
		$merged = array_values(array_unique(array_merge($current, $tagNames)));
		$extra['tag_sync_whitelist'] = implode(',', $merged);
		return $extra;
	}
}
