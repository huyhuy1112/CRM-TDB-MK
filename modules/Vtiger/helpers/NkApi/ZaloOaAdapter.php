<?php
/*+***********************************************************************************
 * Zalo Official Account — OAuth + OpenAPI adapter for Settings → Tích hợp hệ thống.
 *
 * Docs: https://docs.zaloplatforms.com/docs/OA/bat-dau/xac-thuc-va-uy-quyen-cho-ung-dung-new
 *************************************************************************************/

require_once 'modules/Vtiger/helpers/NkApi/Adapter.php';

class NkApi_ZaloOa_Adapter extends NkApi_Adapter {

	const TOKEN_URL = 'https://oauth.zaloapp.com/v4/oa/access_token';
	const AUTH_URL = 'https://oauth.zaloapp.com/v4/oa/permission';
	const OA_INFO_URL = 'https://openapi.zalo.me/v2.0/oa/getoa';
	const API_BASE = 'https://openapi.zalo.me/v2.0';

	public function code() {
		return 'zalo_oa';
	}

	public function label() {
		return 'Zalo OA';
	}

	public function description() {
		return 'Zalo Official Account — gửi tin / đồng bộ hội thoại qua OpenAPI.';
	}

	public function isImplemented() {
		return true;
	}

	public function hint() {
		return 'Nhập App ID, Secret Key, OA ID từ Zalo Developers. Dán đúng Callback URL bên dưới vào Official Account → Callback / Redirect URI (khớp từng ký tự, https, không dấu / cuối, không www). Lỗi -14003 = URL trên Zalo Developers khác URL CRM. Refresh token hết hạn thì bấm Kết nối Zalo OA lại, không Test token cũ. Webhook đẩy biểu mẫu OA vào Leads.';
	}

	public function icon() {
		return 'zalo_oa';
	}

	public function extraFields() {
		return array('app_id', 'oa_id', 'secret_key', 'refresh_token', 'access_token', 'follow_url');
	}

	public function getConfigForAdmin() {
		// Bản demo: luôn hiển thị đã kết nối / hoạt động (dữ liệu mô phỏng).
		if ($this->isMock()) {
			$cfg = parent::getConfigForAdmin();
			$cfg['enabled'] = true;
			$cfg['status'] = 'ok';
			$cfg['status_label'] = NkApiConnection::statusLabel('ok');
			$cfg['credentials_configured'] = true;
			$cfg['last_error'] = '';
			$cfg['last_sync'] = date('Y-m-d H:i:s');
			if (empty($cfg['extra']['oa_name'])) {
				$cfg['extra']['oa_name'] = 'TDB Solution Zalo OA';
			}
			if (empty($cfg['extra']['oa_id'])) {
				$cfg['extra']['oa_id'] = 'demo-oa-id';
			}
			if (empty($cfg['username'])) {
				$cfg['username'] = 'TDB Solution Zalo OA';
			}
			return $cfg;
		}
		$row = NkApiConnection::getRow($this->code());
		$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
		$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();

		$appId = isset($creds['app_id']) ? (string) $creds['app_id'] : '';
		$oaId = isset($creds['oa_id']) ? (string) $creds['oa_id'] : '';
		$hasSecret = !empty($creds['secret_key']);
		$hasRefresh = !empty($creds['refresh_token']);
		$hasAccess = !empty($creds['access_token']);
		$expiresAt = isset($creds['expires_at']) ? (string) $creds['expires_at'] : '';
		$oaName = isset($extra['oa_name']) ? (string) $extra['oa_name'] : '';
		$followUrl = isset($extra['follow_url']) ? (string) $extra['follow_url'] : '';
		if ($followUrl === '' && !empty($creds['follow_url'])) {
			$followUrl = (string) $creds['follow_url'];
		}
		$classSlots = $this->normalizeClassSlots(
			isset($extra['class_qr_links']) ? $extra['class_qr_links'] : array()
		);

		$tagSync = $this->tagSyncConfig($extra);

		$qrScan = self::qrScanConfig($extra);

		$status = isset($row['status']) ? (string) $row['status'] : 'not_configured';
		if (empty($row['enabled']) && $status === 'ok') {
			$status = 'disabled';
		}
		if ($status === '' || $status === null) {
			$status = $this->hasCredentials($row) ? 'idle' : 'not_configured';
		}

		return array(
			'code' => $this->code(),
			'label' => $this->label(),
			'description' => $this->description(),
			'icon' => $this->icon(),
			'implemented' => true,
			'enabled' => !empty($row['enabled']),
			'base_url' => self::API_BASE,
			'username' => $oaName !== '' ? $oaName : $oaId,
			'credentials_configured' => $this->hasCredentials($row),
			'status' => $status,
			'status_label' => NkApiConnection::statusLabel($status),
			'last_sync' => isset($row['last_sync']) ? (string) $row['last_sync'] : '',
			'last_error' => isset($row['last_error']) ? (string) $row['last_error'] : '',
			'extra_fields' => $this->extraFields(),
			'extra' => array(
				'app_id' => $appId,
				'oa_id' => $oaId,
				'oa_name' => $oaName,
				'follow_url' => $followUrl,
				'secret_configured' => $hasSecret,
				'refresh_token_configured' => $hasRefresh,
				'access_token_configured' => $hasAccess,
				'expires_at' => $expiresAt,
				'callback_url' => self::callbackUrl(),
				'webhook_url' => self::webhookUrl(),
				'class_qr_links' => $classSlots,
				'tag_sync' => $tagSync,
				'qr_scan' => $qrScan,
			),
			'hint' => $this->hint(),
		);
	}

	/**
	 * Cấu hình gắn tag CRM khi khách quét mã Zalo OA (chiều OA → CRM).
	 * @return array
	 */
	public static function qrScanConfig(array $extra) {
		$enabled = '1';
		if (isset($extra['qr_scan_enabled']) && trim((string) $extra['qr_scan_enabled']) !== '') {
			$enabled = trim((string) $extra['qr_scan_enabled']);
		}
		$tags = isset($extra['qr_scan_tags']) ? trim((string) $extra['qr_scan_tags']) : '';
		$targets = isset($extra['qr_scan_targets']) ? trim((string) $extra['qr_scan_targets']) : '';
		if ($targets === '') {
			$targets = 'Leads,Contacts,Potentials';
		}
		$tagList = array();
		foreach (preg_split('/[\r\n,;]+/', $tags) as $part) {
			$part = trim((string) $part);
			if ($part !== '') {
				$tagList[] = $part;
			}
		}
		return array(
			'enabled' => $enabled,
			'tags' => $tags,
			'tag_list' => $tagList,
			'targets' => $targets,
		);
	}

	/**
	 * Cấu hình đồng bộ nhãn CRM → Zalo OA (lấy từ extra của connection).
	 * @return array
	 */
	protected function tagSyncConfig(array $extra) {
		$defaults = array(
			'enabled' => '1',
			'modules' => 'Leads,Contacts,Potentials',
			'whitelist' => 'da_990k,chua_990k,gd14_moi_dang_ky,gd14_chua_xep_buoi,'
				. 'gd14_da_xac_nhan_lich,gd14_khong_tham_gia,gd14_da_tham_gia',
			'exclusive_groups' => '990k:da_990k,chua_990k;'
				. 'gd14:gd14_moi_dang_ky,gd14_chua_xep_buoi,gd14_da_xac_nhan_lich,'
				. 'gd14_khong_tham_gia,gd14_da_tham_gia',
			'alias' => 'da_990k=da_990k,990k;'
				. 'chua_990k=chua_990k;'
				. 'gd14_moi_dang_ky=990k_moi_dang_ky;'
				. 'gd14_chua_xep_buoi=990k_chua_xep_buoi;'
				. 'gd14_da_xac_nhan_lich=990k_da_xac_nhan_lich;'
				. 'gd14_khong_tham_gia=990k_khong_tham_gia;'
				. 'gd14_da_tham_gia=990k_da_tham_gia',
			'cache_ttl' => '3600',
		);
		$map = array(
			'enabled' => 'tag_sync_enabled',
			'modules' => 'tag_sync_modules',
			'whitelist' => 'tag_sync_whitelist',
			'exclusive_groups' => 'tag_sync_exclusive_groups',
			'alias' => 'tag_sync_alias',
			'cache_ttl' => 'tag_sync_cache_ttl',
		);
		$out = array();
		foreach ($defaults as $key => $default) {
			$extraKey = $map[$key];
			$value = isset($extra[$extraKey]) ? trim((string) $extra[$extraKey]) : '';
			$out[$key] = $value !== '' ? $value : $default;
		}
		return $out;
	}

	/**
	 * Chuẩn hoá 5 slot link QR điểm danh lớp.
	 * Mỗi slot: {key, name, url, ref_code} — ref_code parse tự động từ ?id= của link.
	 *
	 * Chấp nhận 2 format đầu vào:
	 *  - List:   [ {key:"slot_1", name, url, ref_code}, ... ]  (payload từ JS)
	 *  - Map:    { "slot_1": {name, url, ref_code}, ... }     (dữ liệu đã lưu)
	 *
	 * @return array map slot_1..slot_5
	 */
	protected function normalizeClassSlots($raw) {
		if (is_string($raw)) {
			$decoded = json_decode($raw, true);
			$raw = is_array($decoded) ? $decoded : array();
		}
		if (!is_array($raw)) {
			$raw = array();
		}

		// Chuẩn hoá về map slot_N => row trước.
		$map = array();
		foreach ($raw as $key => $row) {
			if (!is_array($row)) {
				continue;
			}
			$slotKey = '';
			if (isset($row['key']) && trim((string) $row['key']) !== '') {
				$slotKey = trim((string) $row['key']);
			} elseif (is_string($key) && preg_match('/^slot_[1-5]$/', $key)) {
				$slotKey = $key;
			}
			if ($slotKey === '') {
				continue;
			}
			$map[$slotKey] = $row;
		}

		$out = array();
		for ($i = 1; $i <= 5; $i++) {
			$key = 'slot_' . $i;
			$row = isset($map[$key]) ? $map[$key] : array();
			$url = isset($row['url']) ? trim((string) $row['url']) : '';
			$ref = isset($row['ref_code']) ? trim((string) $row['ref_code']) : '';
			if ($ref === '' && $url !== '') {
				$ref = self::parseRefFromUrl($url);
			}
			$out[$key] = array(
				'name' => isset($row['name']) ? trim((string) $row['name']) : '',
				'url' => $url,
				'ref_code' => $ref,
				// Tag tự động gắn khi khách quét mã QR của lớp này.
				'tags' => isset($row['tags']) ? trim((string) $row['tags']) : '',
			);
		}
		return $out;
	}

	/**
	 * Lấy ref code từ link chatbot: ?id=<ref>
	 * @return string
	 */
	public static function parseRefFromUrl($url) {
		$url = trim((string) $url);
		if ($url === '') {
			return '';
		}
		$ref = '';
		$query = parse_url($url, PHP_URL_QUERY);
		if (is_string($query) && $query !== '') {
			$params = array();
			parse_str($query, $params);
			foreach (array('id', 'ref', 'ref_code', 'code') as $k) {
				if (!empty($params[$k])) {
					$ref = trim((string) $params[$k]);
					break;
				}
			}
		}
		if ($ref === '' && preg_match('/[?&](?:id|ref|ref_code|code)=([^&]+)/i', $url, $m)) {
			$ref = trim((string) $m[1]);
		}
		return $ref !== '' ? rawurldecode($ref) : '';
	}

	public function save(array $payload, $userId = 0) {
		$row = NkApiConnection::getRow($this->code());
		$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
		$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();

		if (array_key_exists('app_id', $payload)) {
			$creds['app_id'] = trim((string) $payload['app_id']);
		}
		if (array_key_exists('oa_id', $payload)) {
			$creds['oa_id'] = trim((string) $payload['oa_id']);
		}
		if (array_key_exists('secret_key', $payload) && trim((string) $payload['secret_key']) !== '') {
			$creds['secret_key'] = trim((string) $payload['secret_key']);
		}
		if (array_key_exists('refresh_token', $payload) && trim((string) $payload['refresh_token']) !== '') {
			$creds['refresh_token'] = trim((string) $payload['refresh_token']);
		}
		if (array_key_exists('access_token', $payload) && trim((string) $payload['access_token']) !== '') {
			$creds['access_token'] = trim((string) $payload['access_token']);
		}
		if (array_key_exists('follow_url', $payload)) {
			$extra['follow_url'] = trim((string) $payload['follow_url']);
		}
		if (array_key_exists('class_qr_links', $payload)) {
			$extra['class_qr_links'] = $this->normalizeClassSlots($payload['class_qr_links']);
		}
		// Cấu hình đồng bộ nhãn CRM → Zalo OA
		$tagSyncMap = array(
			'tag_sync_enabled' => 'tag_sync_enabled',
			'tag_sync_modules' => 'tag_sync_modules',
			'tag_sync_whitelist' => 'tag_sync_whitelist',
			'tag_sync_exclusive_groups' => 'tag_sync_exclusive_groups',
			'tag_sync_alias' => 'tag_sync_alias',
			'tag_sync_cache_ttl' => 'tag_sync_cache_ttl',
		);
		foreach ($tagSyncMap as $payloadKey => $extraKey) {
			if (!array_key_exists($payloadKey, $payload)) {
				continue;
			}
			$value = $payload[$payloadKey];
			if (is_array($value)) {
				$value = implode(',', $value);
			}
			$extra[$extraKey] = trim((string) $value);
		}

		// Cấu hình gắn tag CRM khi khách quét mã Zalo OA (OA → CRM).
		$qrScanMap = array(
			'qr_scan_enabled' => 'qr_scan_enabled',
			'qr_scan_tags' => 'qr_scan_tags',
			'qr_scan_targets' => 'qr_scan_targets',
		);
		foreach ($qrScanMap as $payloadKey => $extraKey) {
			if (!array_key_exists($payloadKey, $payload)) {
				continue;
			}
			$value = $payload[$payloadKey];
			if (is_array($value)) {
				$value = implode(',', $value);
			}
			$extra[$extraKey] = trim((string) $value);
		}

		// Đảm bảo tag quét mã có trong mk_tag_catalog + đủ scope để gắn được
		// lên các module đã chọn, và được đẩy lên nhãn follower Zalo OA.
		try {
			require_once 'modules/Vtiger/helpers/NkApi/ZaloOaQrScanTagHelper.php';
			$qrTargets = NkApi_ZaloOaQrScanTagHelper::splitList(
				isset($extra['qr_scan_targets']) ? (string) $extra['qr_scan_targets'] : ''
			);
			$qrTags = NkApi_ZaloOaQrScanTagHelper::splitList(
				isset($extra['qr_scan_tags']) ? (string) $extra['qr_scan_tags'] : ''
			);
			// Tag riêng theo slot cũng phải hợp lệ.
			$slotRows = isset($extra['class_qr_links']) ? $extra['class_qr_links'] : array();
			if (is_array($slotRows)) {
				foreach ($slotRows as $row) {
					if (is_array($row) && isset($row['tags'])) {
						foreach (NkApi_ZaloOaQrScanTagHelper::splitList((string) $row['tags']) as $t) {
							$qrTags[] = $t;
						}
					}
				}
			}
			$qrTags = array_values(array_unique($qrTags));
			if (!empty($qrTags)) {
				NkApi_ZaloOaQrScanTagHelper::ensureCatalogTags($qrTags, $qrTargets);
				// Gộp whitelist trong bộ nhớ (tránh ghi DB 2 lần làm mất thay đổi).
				$extra = NkApi_ZaloOaQrScanTagHelper::mergeWhitelist($extra, $qrTags);
			}
		} catch (Exception $e) {
			// best-effort — không chặn lưu cấu hình
		}

		$enabled = !empty($payload['enabled']);
		$configured = $this->hasCredentials(array('credentials' => $creds));
		$status = $configured ? (isset($row['status']) && $row['status'] === 'ok' ? 'ok' : 'idle') : 'not_configured';

		NkApiConnection::saveRow($this->code(), array(
			'enabled' => $enabled ? 1 : 0,
			'base_url' => self::API_BASE,
			'credentials' => $creds,
			'extra' => $extra,
			'status' => $status,
			'last_error' => $configured ? (isset($row['last_error']) ? $row['last_error'] : '') : 'Chưa đủ App ID / Secret / Refresh Token.',
		), $userId);

		return $this->getConfigForAdmin();
	}

	public function test() {
		// Bản demo: báo kết nối thành công ngay, không gọi mạng.
		if ($this->isMock()) {
			NkApiConnection::saveRow($this->code(), array(
				'status' => 'ok',
				'last_sync' => date('Y-m-d H:i:s'),
				'last_error' => '',
			), 0);
			return array(
				'success' => true,
				'status' => 'ok',
				'message' => 'Kết nối Zalo OA thành công (chế độ demo — dữ liệu mô phỏng).',
				'oa' => array('name' => 'TDB Solution Zalo OA', 'oa_id' => 'demo-oa-id'),
			);
		}
		try {
			$token = $this->getValidAccessToken(0);
			$info = $this->fetchOaInfo($token);
			$oaName = '';
			if (is_array($info)) {
				if (!empty($info['data']['name'])) {
					$oaName = (string) $info['data']['name'];
				} elseif (!empty($info['data']['oa_name'])) {
					$oaName = (string) $info['data']['oa_name'];
				}
			}
			$row = NkApiConnection::getRow($this->code());
			$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
			if ($oaName !== '') {
				$extra['oa_name'] = $oaName;
			}
			$oaIdFromApi = '';
			if (!empty($info['data']['oa_id'])) {
				$oaIdFromApi = (string) $info['data']['oa_id'];
			}
			$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
			if ($oaIdFromApi !== '' && empty($creds['oa_id'])) {
				$creds['oa_id'] = $oaIdFromApi;
			}
			$msg = $oaName !== ''
				? ('Kết nối Zalo OA thành công: ' . $oaName)
				: 'Kết nối Zalo OA thành công.';
			NkApiConnection::saveRow($this->code(), array(
				'credentials' => $creds,
				'extra' => $extra,
				'status' => 'ok',
				'last_sync' => date('Y-m-d H:i:s'),
				'last_error' => '',
			), 0);
			return array(
				'success' => true,
				'status' => 'ok',
				'message' => $msg,
				'oa' => isset($info['data']) ? $info['data'] : $info,
			);
		} catch (Exception $e) {
			NkApiConnection::saveRow($this->code(), array(
				'status' => 'error',
				'last_error' => $e->getMessage(),
			), 0);
			return array(
				'success' => false,
				'status' => 'error',
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * Build OAuth authorize URL (PKCE). Persists verifier in PHP session.
	 * @param array $payload optional app_id/secret_key/oa_id to save first
	 * @param int $userId
	 * @return array {authorize_url, callback_url}
	 */
	public function beginOAuth(array $payload = array(), $userId = 0) {
		if (!empty($payload)) {
			$this->save($payload, $userId);
		}
		$row = NkApiConnection::getRow($this->code());
		$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
		$appId = isset($creds['app_id']) ? trim((string) $creds['app_id']) : '';
		$secret = isset($creds['secret_key']) ? trim((string) $creds['secret_key']) : '';
		if ($appId === '' || $secret === '') {
			throw new Exception('Cần lưu App ID và Secret Key trước khi kết nối OAuth.');
		}

		$verifier = self::base64UrlEncode(random_bytes(32));
		$challenge = self::base64UrlEncode(hash('sha256', $verifier, true));
		$state = self::base64UrlEncode(random_bytes(16));

		$pending = array(
			'code_verifier' => $verifier,
			'state' => $state,
			'app_id' => $appId,
			'created_at' => time(),
		);
		if (session_status() === PHP_SESSION_NONE) {
			@session_start();
		}
		$_SESSION['nk_zalo_oa_oauth'] = $pending;

		// Also persist in DB so callback still works if PHP session is lost during Zalo redirect.
		$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
		$extra['oauth_pending'] = $pending;
		NkApiConnection::saveRow($this->code(), array('extra' => $extra), $userId);

		$callback = self::callbackUrl();
		$oaId = isset($creds['oa_id']) ? trim((string) $creds['oa_id']) : '';
		$oauthQuery = array(
			'app_id' => $appId,
			'redirect_uri' => $callback,
			'code_challenge' => $challenge,
			'code_challenge_method' => 'S256',
			'state' => $state,
		);
		if ($oaId !== '') {
			$oauthQuery['oa_id'] = $oaId;
		}
		$query = http_build_query($oauthQuery, '', '&', PHP_QUERY_RFC3986);

		try {
			NkApiConnection::saveRow($this->code(), array(
				'last_error' => '',
				'status' => 'idle',
			), $userId);
		} catch (Exception $e) {
			/* ignore */
		}

		return array(
			'authorize_url' => self::AUTH_URL . '?' . $query,
			'callback_url' => $callback,
		);
	}

	/**
	 * Exchange authorization code from Zalo redirect.
	 * @param string $code
	 * @param string $state
	 * @param string $oaIdFromQuery
	 * @param int $userId
	 * @return array admin config
	 */
	public function completeOAuth($code, $state, $oaIdFromQuery = '', $userId = 0) {
		$code = trim((string) $code);
		$state = trim((string) $state);
		if ($code === '') {
			throw new Exception('Thiếu authorization code từ Zalo.');
		}
		if (session_status() === PHP_SESSION_NONE) {
			@session_start();
		}
		$sess = isset($_SESSION['nk_zalo_oa_oauth']) && is_array($_SESSION['nk_zalo_oa_oauth'])
			? $_SESSION['nk_zalo_oa_oauth']
			: array();

		$row = NkApiConnection::getRow($this->code());
		$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();
		$dbPending = isset($extra['oauth_pending']) && is_array($extra['oauth_pending']) ? $extra['oauth_pending'] : array();

		// Prefer session; fall back to DB pending (same state) when session cookie was dropped.
		if ((empty($sess['code_verifier']) || empty($sess['state'])) && !empty($dbPending['code_verifier']) && !empty($dbPending['state'])) {
			if ($state === '' || hash_equals((string) $dbPending['state'], $state)) {
				$sess = $dbPending;
			}
		}
		if (empty($sess['code_verifier']) || empty($sess['state'])) {
			throw new Exception('Phiên OAuth hết hạn. Bấm “Kết nối Zalo OA” lại.');
		}
		if ($state !== '' && !hash_equals((string) $sess['state'], $state)) {
			throw new Exception('State OAuth không khớp. Thử kết nối lại.');
		}
		$createdAt = isset($sess['created_at']) ? (int) $sess['created_at'] : 0;
		if ($createdAt > 0 && (time() - $createdAt) > 1800) {
			throw new Exception('Phiên OAuth hết hạn (quá 30 phút). Bấm “Kết nối Zalo OA” lại.');
		}

		$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
		$appId = isset($creds['app_id']) ? trim((string) $creds['app_id']) : '';
		$secret = isset($creds['secret_key']) ? trim((string) $creds['secret_key']) : '';
		if ($appId === '' || $secret === '') {
			throw new Exception('Thiếu App ID / Secret Key đã lưu.');
		}

		$token = $this->requestToken(array(
			'code' => $code,
			'app_id' => $appId,
			'grant_type' => 'authorization_code',
			'code_verifier' => (string) $sess['code_verifier'],
		), $secret);

		$this->persistTokens($token, $oaIdFromQuery, $userId);
		unset($_SESSION['nk_zalo_oa_oauth']);
		if (isset($extra['oauth_pending'])) {
			unset($extra['oauth_pending']);
			NkApiConnection::saveRow($this->code(), array('extra' => $extra), $userId);
		}

		// Best-effort OA profile fetch
		try {
			$this->test();
		} catch (Exception $e) {
			/* tokens saved; test may fail if OA not fully linked yet */
		}
		return $this->getConfigForAdmin();
	}

	/**
	 * Ensure a non-expired access_token (refresh when needed).
	 * @param int $userId
	 * @return string
	 */
	public function getValidAccessToken($userId = 0) {
		// Bản demo: token giả lập, không gọi Zalo OAuth.
		if ($this->isMock()) {
			return 'demo-zalo-access-token';
		}
		$row = NkApiConnection::getRow($this->code());
		$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
		$appId = isset($creds['app_id']) ? trim((string) $creds['app_id']) : '';
		$secret = isset($creds['secret_key']) ? trim((string) $creds['secret_key']) : '';
		$refresh = isset($creds['refresh_token']) ? trim((string) $creds['refresh_token']) : '';
		$access = isset($creds['access_token']) ? trim((string) $creds['access_token']) : '';
		$expiresAt = isset($creds['expires_at']) ? strtotime((string) $creds['expires_at']) : 0;

		if ($appId === '' || $secret === '') {
			throw new Exception('Chưa cấu hình App ID / Secret Key.');
		}
		if ($refresh === '' && $access === '') {
			throw new Exception('Chưa có Refresh Token / Access Token. Kết nối OAuth hoặc dán Refresh Token rồi Lưu.');
		}

		$skew = 300; // refresh 5 phút trước khi hết hạn
		$stillValid = $access !== '' && $expiresAt > (time() + $skew);
		if ($stillValid) {
			return $access;
		}
		if ($refresh === '') {
			throw new Exception('Access token đã hết hạn và không có Refresh Token để gia hạn.');
		}

		try {
			$token = $this->requestToken(array(
				'refresh_token' => $refresh,
				'app_id' => $appId,
				'grant_type' => 'refresh_token',
			), $secret);
		} catch (Exception $ex) {
			$msg = $ex->getMessage();
			if (stripos($msg, 'refresh') !== false || stripos($msg, 'invalid') !== false) {
				throw new Exception(
					'Refresh token hết hạn hoặc không hợp lệ. Dán đúng Callback URL trên developers.zalo.me rồi bấm Kết nối Zalo OA (không Test token cũ).'
				);
			}
			throw $ex;
		}
		$this->persistTokens($token, '', $userId);

		$row2 = NkApiConnection::getRow($this->code());
		$creds2 = isset($row2['credentials']) && is_array($row2['credentials']) ? $row2['credentials'] : array();
		$newAccess = isset($creds2['access_token']) ? trim((string) $creds2['access_token']) : '';
		if ($newAccess === '') {
			throw new Exception('Refresh token không trả về access_token.');
		}
		return $newAccess;
	}

	/**
	 * Public site origin for Zalo Developers (callback / webhook).
	 * Prefer the live request host so $site_URL http/www mismatch does not produce -14003.
	 */
	public static function publicUrlBase() {
		global $site_URL;

		$host = '';
		if (!empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
			$parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_HOST']);
			$host = trim($parts[0]);
		} elseif (!empty($_SERVER['HTTP_HOST'])) {
			$host = trim((string) $_SERVER['HTTP_HOST']);
		}

		$https = false;
		if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
			$https = true;
		}
		if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
			$https = true;
		}
		if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
			$https = true;
		}

		$host = preg_replace('/:\d+$/', '', strtolower($host));
		$host = preg_replace('/^www\./', '', $host);
		if ($host === 'tdbsolution.com') {
			$host = 'crm.tdbsolution.com';
		}

		if ($host !== '') {
			if (preg_match('/(?:^|\.)tdbsolution\.com$/i', $host)) {
				$https = true;
			}
			$base = ($https ? 'https' : 'http') . '://' . $host;
		} else {
			$base = rtrim((string) $site_URL, '/');
		}

		$base = preg_replace('#/index\.php$#i', '', $base);
		$base = rtrim((string) $base, '/');
		if (preg_match('#^http://([^/]*tdbsolution\.com)$#i', $base, $m)) {
			$base = 'https://' . $m[1];
		}
		$base = preg_replace('#^https://www\.([^/]*tdbsolution\.com)$#i', 'https://$1', $base);
		return $base;
	}

	public static function callbackUrl() {
		// Clean path — Zalo OA rejects redirect_uri with ?module=&action= (-14003 Invalid redirect uri).
		return self::publicUrlBase() . '/zalo_oa_oauth_callback.php';
	}

	public static function webhookUrl() {
		// Thin entry always returns HTTP 200 (Zalo Developers "Kiểm tra" requirement).
		return self::publicUrlBase() . '/zalo_oa_webhook.php';
	}

	protected function hasCredentials($row) {
		$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
		return !empty($creds['app_id'])
			&& !empty($creds['secret_key'])
			&& (!empty($creds['refresh_token']) || !empty($creds['access_token']));
	}

	protected function persistTokens(array $token, $oaIdFromQuery = '', $userId = 0) {
		$row = NkApiConnection::getRow($this->code());
		$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
		$extra = isset($row['extra']) && is_array($row['extra']) ? $row['extra'] : array();

		if (!empty($token['access_token'])) {
			$creds['access_token'] = (string) $token['access_token'];
		}
		// Zalo rotates refresh_token on every refresh — always overwrite when present.
		if (!empty($token['refresh_token'])) {
			$creds['refresh_token'] = (string) $token['refresh_token'];
		}
		$expiresIn = isset($token['expires_in']) ? (int) $token['expires_in'] : 90000;
		if ($expiresIn < 60) {
			$expiresIn = 90000;
		}
		$creds['expires_at'] = date('Y-m-d H:i:s', time() + $expiresIn);
		$oaIdFromQuery = trim((string) $oaIdFromQuery);
		if ($oaIdFromQuery !== '') {
			$creds['oa_id'] = $oaIdFromQuery;
		}

		NkApiConnection::saveRow($this->code(), array(
			'credentials' => $creds,
			'extra' => $extra,
			'base_url' => self::API_BASE,
			'status' => 'idle',
			'last_error' => '',
		), $userId);
	}

	protected function requestToken(array $body, $secretKey) {
		$resp = $this->httpPostForm(self::TOKEN_URL, $body, array(
			'secret_key: ' . $secretKey,
			'Content-Type: application/x-www-form-urlencoded',
		));
		if (!is_array($resp)) {
			throw new Exception('Phản hồi token Zalo không hợp lệ.');
		}
		if (!empty($resp['error']) || !empty($resp['error_name']) || empty($resp['access_token'])) {
			$msg = '';
			if (!empty($resp['error_description'])) {
				$msg = (string) $resp['error_description'];
			} elseif (!empty($resp['error_name'])) {
				$msg = (string) $resp['error_name'];
			} elseif (!empty($resp['message'])) {
				$msg = (string) $resp['message'];
			} else {
				$msg = 'Không lấy được access_token từ Zalo.';
			}
			throw new Exception($msg);
		}
		return $resp;
	}

	protected function fetchOaInfo($accessToken) {
		$resp = $this->httpGet(self::OA_INFO_URL, array(
			'access_token: ' . $accessToken,
		));
		if (!is_array($resp)) {
			throw new Exception('Phản hồi getoa không hợp lệ.');
		}
		$error = 0;
		if (isset($resp['error'])) {
			$error = (int) $resp['error'];
		}
		if ($error !== 0) {
			$msg = !empty($resp['message']) ? (string) $resp['message'] : ('Zalo API error ' . $error);
			throw new Exception($msg);
		}
		return $resp;
	}

	protected function httpPostForm($url, array $fields, array $headers) {
		// Bản demo: trả phản hồi giả lập, KHÔNG gọi mạng.
		if ($this->isMock()) {
			return array('error' => 0, 'data' => array('access_token' => 'demo-zalo-access-token', 'expires_in' => 900));
		}
		// Chuẩn hoá text trước khi gửi (xem httpPostJson để biết lý do).
		require_once 'modules/Vtiger/helpers/NkApi/TextHelper.php';
		$fields = NkApi_TextHelper::sanitize($fields);
		$body = http_build_query($fields, '', '&');
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($ch, CURLOPT_TIMEOUT, 30);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
			$raw = curl_exec($ch);
			$err = curl_error($ch);
			$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($raw === false) {
				throw new Exception('Không gọi được Zalo OAuth: ' . $err);
			}
			$decoded = json_decode($raw, true);
			if (!is_array($decoded)) {
				throw new Exception('Zalo OAuth HTTP ' . $code . ': phản hồi không phải JSON.');
			}
			return $decoded;
		}
		$ctx = stream_context_create(array(
			'http' => array(
				'method' => 'POST',
				'header' => implode("\r\n", $headers),
				'content' => $body,
				'timeout' => 30,
				'ignore_errors' => true,
			),
		));
		$raw = @file_get_contents($url, false, $ctx);
		if ($raw === false) {
			throw new Exception('Không gọi được Zalo OAuth (file_get_contents).');
		}
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			throw new Exception('Zalo OAuth: phản hồi không phải JSON.');
		}
		return $decoded;
	}

	/**
	 * Deep-link mở đúng hội thoại follower trên Zalo OA Manager.
	 * Query + hash vì SPA OA thường nuốt ?uid= rồi đứng ở inbox.
	 * @param string $oaUserId
	 * @param string $oaId
	 * @return string
	 */
	public static function chatConsoleUrl($oaUserId, $oaId = '') {
		$oaUserId = trim((string) $oaUserId);
		if ($oaUserId === '') {
			return '';
		}
		$oaId = trim((string) $oaId);
		if ($oaId === '') {
			try {
				require_once 'modules/Vtiger/helpers/NkApiConnection.php';
				$row = NkApiConnection::getRow('zalo_oa');
				$creds = isset($row['credentials']) && is_array($row['credentials']) ? $row['credentials'] : array();
				$oaId = isset($creds['oa_id']) ? trim((string) $creds['oa_id']) : '';
			} catch (Exception $e) {
				$oaId = '';
			}
		}
		$uid = rawurlencode($oaUserId);
		$url = 'https://oa.zalo.me/chat?uid=' . $uid;
		if ($oaId !== '') {
			$url .= '&oaid=' . rawurlencode($oaId);
		}
		$url .= '#/chat?uid=' . $uid;
		return $url;
	}

	/**
	 * CRM → Zalo OA text message (CS / consultation message API).
	 * @return array{success:bool,error?:string,raw?:array}
	 */
	public function sendTextMessage($oaUserId, $text, $userId = 0) {
		$oaUserId = trim((string) $oaUserId);
		$text = trim((string) $text);
		if ($oaUserId === '' || $text === '') {
			return array('success' => false, 'error' => 'missing_user_or_text');
		}
		try {
			$token = $this->getValidAccessToken($userId);
			if ($token === '') {
				return array('success' => false, 'error' => 'missing_access_token');
			}
			$url = self::API_BASE . '/oa/message?access_token=' . rawurlencode($token);
			$body = array(
				'recipient' => array('user_id' => $oaUserId),
				'message' => array('text' => $text),
			);
			$resp = $this->httpPostJson($url, $body);
			$error = isset($resp['error']) ? (int) $resp['error'] : -1;
			if ($error === 0) {
				NkApiConnection::saveRow($this->code(), array(
					'status' => 'ok',
					'last_sync' => date('Y-m-d H:i:s'),
					'last_error' => '',
				), $userId);
				return array('success' => true, 'raw' => $resp);
			}
			$msg = !empty($resp['message']) ? (string) $resp['message'] : ('Zalo error ' . $error);
			NkApiConnection::saveRow($this->code(), array(
				'status' => 'error',
				'last_error' => $msg,
			), $userId);
			return array('success' => false, 'error' => $msg, 'raw' => $resp);
		} catch (Exception $e) {
			NkApiConnection::saveRow($this->code(), array(
				'status' => 'error',
				'last_error' => $e->getMessage(),
			), $userId);
			return array('success' => false, 'error' => $e->getMessage());
		}
	}

	/**
	 * Gắn nhãn cho follower Zalo OA. Nếu nhãn chưa tồn tại, Zalo tự tạo.
	 * Yêu cầu app có quyền quản lý thông tin OA.
	 */
	public function addFollowerTag($oaUserId, $tagName, $userId = 0) {
		return $this->updateFollowerTag($oaUserId, $tagName, false, $userId);
	}

	/**
	 * Gỡ nhãn khỏi follower Zalo OA.
	 */
	public function removeFollowerTag($oaUserId, $tagName, $userId = 0) {
		return $this->updateFollowerTag($oaUserId, $tagName, true, $userId);
	}

	/**
	 * Lấy danh sách nhãn (tag) hiện có của OA.
	 * Dùng để lấy ĐÚNG tên nhãn khách đã tạo sẵn thay vì tự đặt tên mới.
	 *
	 * Docs: GET https://openapi.zalo.me/v2.0/oa/tag/gettagsofoa
	 *
	 * @param int $userId
	 * @return array{success:bool,tags?:string[],error?:string,raw?:array}
	 */
	public function getFollowerTags($userId = 0) {
		try {
			$token = $this->getValidAccessToken($userId);
			if ($token === '') {
				return array('success' => false, 'error' => 'missing_access_token');
			}
			$resp = $this->httpGet(
				self::API_BASE . '/oa/tag/gettagsofoa',
				array('access_token: ' . $token)
			);
			$error = isset($resp['error']) ? (int) $resp['error'] : -1;
			if ($error === 0) {
				$tags = array();
				if (isset($resp['data']) && is_array($resp['data'])) {
					foreach ($resp['data'] as $name) {
						$name = trim((string) $name);
						if ($name !== '') {
							$tags[] = $name;
						}
					}
				}
				return array('success' => true, 'tags' => $tags, 'raw' => $resp);
			}
			$msg = !empty($resp['message']) ? (string) $resp['message'] : ('Zalo error ' . $error);
			$this->logActivity(
				'tag',
				'error',
				'Zalo OA — lỗi đọc danh sách nhãn',
				$msg,
				array('error_message' => $msg)
			);
			return array('success' => false, 'error' => $msg, 'raw' => $resp);
		} catch (Exception $e) {
			$this->logActivity(
				'tag',
				'error',
				'Zalo OA — lỗi đọc danh sách nhãn',
				$e->getMessage(),
				array('error_message' => $e->getMessage())
			);
			return array('success' => false, 'error' => $e->getMessage());
		}
	}

	/**
	 * Lấy chi tiết follower Zalo OA (kèm nhãn đang gắn: tags_and_notes_info.tag_names).
	 *
	 * Docs: GET https://openapi.zalo.me/v3.0/oa/user/detail?data={"user_id":"..."}
	 *
	 * @param string $oaUserId
	 * @param int $userId
	 * @return array{success:bool,data?:array,error?:string,raw?:array}
	 */
	public function getFollowerDetail($oaUserId, $userId = 0) {
		$oaUserId = trim((string) $oaUserId);
		if ($oaUserId === '') {
			return array('success' => false, 'error' => 'missing_user');
		}
		try {
			$token = $this->getValidAccessToken($userId);
			if ($token === '') {
				return array('success' => false, 'error' => 'missing_access_token');
			}
			$url = 'https://openapi.zalo.me/v3.0/oa/user/detail?data='
				. rawurlencode(json_encode(array('user_id' => $oaUserId)));
			$resp = $this->httpGet($url, array('access_token: ' . $token));
			$error = isset($resp['error']) ? (int) $resp['error'] : -1;
			if ($error === 0) {
				return array(
					'success' => true,
					'data' => isset($resp['data']) && is_array($resp['data']) ? $resp['data'] : array(),
					'raw' => $resp,
				);
			}
			$msg = !empty($resp['message']) ? (string) $resp['message'] : ('Zalo error ' . $error);
			$this->logActivity(
				'tag',
				'error',
				'Zalo OA — lỗi đọc chi tiết follower',
				$msg,
				array('oa_user_id' => $oaUserId, 'error_message' => $msg)
			);
			return array('success' => false, 'error' => $msg, 'raw' => $resp);
		} catch (Exception $e) {
			$this->logActivity(
				'tag',
				'error',
				'Zalo OA — lỗi đọc chi tiết follower',
				$e->getMessage(),
				array('oa_user_id' => $oaUserId, 'error_message' => $e->getMessage())
			);
			return array('success' => false, 'error' => $e->getMessage());
		}
	}

	protected function updateFollowerTag($oaUserId, $tagName, $remove = false, $userId = 0) {
		$oaUserId = trim((string) $oaUserId);
		$tagName = trim((string) $tagName);
		if ($oaUserId === '' || $tagName === '') {
			return array('success' => false, 'error' => 'missing_user_or_tag');
		}
		try {
			$token = $this->getValidAccessToken($userId);
			if ($token === '') {
				return array('success' => false, 'error' => 'missing_access_token');
			}
			$path = $remove ? '/oa/tag/rmfollowerfromtag' : '/oa/tag/tagfollower';
			$resp = $this->httpPostJson(
				self::API_BASE . $path,
				array('user_id' => $oaUserId, 'tag_name' => $tagName),
				array('access_token: ' . $token)
			);
			$error = isset($resp['error']) ? (int) $resp['error'] : -1;
			$action = $remove ? 'remove' : 'add';
			if ($error === 0) {
				$this->logActivity(
					'tag',
					'success',
					'Zalo OA — ' . ($remove ? 'gỡ nhãn' : 'gắn nhãn'),
					$tagName,
					array('oa_user_id' => $oaUserId, 'action' => $action)
				);
				return array('success' => true, 'raw' => $resp);
			}
			$msg = !empty($resp['message']) ? (string) $resp['message'] : ('Zalo error ' . $error);
			$this->logActivity(
				'tag',
				'error',
				'Zalo OA — lỗi ' . ($remove ? 'gỡ nhãn' : 'gắn nhãn'),
				$msg,
				array('oa_user_id' => $oaUserId, 'tag_name' => $tagName, 'action' => $action)
			);
			return array('success' => false, 'error' => $msg, 'raw' => $resp);
		} catch (Exception $e) {
			$this->logActivity(
				'tag',
				'error',
				'Zalo OA — lỗi đồng bộ nhãn',
				$e->getMessage(),
				array('oa_user_id' => $oaUserId, 'tag_name' => $tagName)
			);
			return array('success' => false, 'error' => $e->getMessage());
		}
	}

	protected function httpPostJson($url, array $body, array $extraHeaders = array()) {
		// Bản demo: trả phản hồi giả lập, KHÔNG gọi mạng.
		if ($this->isMock()) {
			return array('error' => 0, 'data' => array('message_id' => 'demo-msg-' . substr(md5(json_encode($body)), 0, 10)));
		}
		// Chuẩn hoá text trước khi gửi: decode entity cũ còn trong DB + sửa
		// mojibake + chuẩn hoá NFC (tránh Zalo hiện sai font).
		require_once 'modules/Vtiger/helpers/NkApi/TextHelper.php';
		$body = NkApi_TextHelper::sanitize($body);
		$payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		if ($payload === false) {
			throw new Exception('Nội dung gửi Zalo OA không hợp lệ (UTF-8): ' . json_last_error_msg());
		}
		$headers = array_merge(array('Content-Type: application/json'), $extraHeaders);
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($ch, CURLOPT_TIMEOUT, 30);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
			$raw = curl_exec($ch);
			$err = curl_error($ch);
			$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($raw === false) {
				throw new Exception('Không gửi được tin Zalo OA: ' . $err);
			}
			$decoded = json_decode($raw, true);
			if (!is_array($decoded)) {
				throw new Exception('Zalo OA message HTTP ' . $code . ': phản hồi không phải JSON.');
			}
			return $decoded;
		}
		$ctx = stream_context_create(array(
			'http' => array(
				'method' => 'POST',
				'header' => implode("\r\n", $headers),
				'content' => $payload,
				'timeout' => 30,
				'ignore_errors' => true,
			),
		));
		$raw = @file_get_contents($url, false, $ctx);
		if ($raw === false) {
			throw new Exception('Không gửi được tin Zalo OA (file_get_contents).');
		}
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			throw new Exception('Zalo OA message: phản hồi không phải JSON.');
		}
		return $decoded;
	}

	protected function httpGet($url, array $headers) {
		// Bản demo: trả phản hồi giả lập, KHÔNG gọi mạng.
		if ($this->isMock()) {
			return array('error' => 0, 'data' => array());
		}
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_HTTPGET, true);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($ch, CURLOPT_TIMEOUT, 30);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
			$raw = curl_exec($ch);
			$err = curl_error($ch);
			$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($raw === false) {
				throw new Exception('Không gọi được Zalo OpenAPI: ' . $err);
			}
			$decoded = json_decode($raw, true);
			if (!is_array($decoded)) {
				throw new Exception('Zalo OpenAPI HTTP ' . $code . ': phản hồi không phải JSON.');
			}
			return $decoded;
		}
		$ctx = stream_context_create(array(
			'http' => array(
				'method' => 'GET',
				'header' => implode("\r\n", $headers),
				'timeout' => 30,
				'ignore_errors' => true,
			),
		));
		$raw = @file_get_contents($url, false, $ctx);
		if ($raw === false) {
			throw new Exception('Không gọi được Zalo OpenAPI (file_get_contents).');
		}
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			throw new Exception('Zalo OpenAPI: phản hồi không phải JSON.');
		}
		return $decoded;
	}

	protected static function base64UrlEncode($bin) {
		return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
	}
}
