<?php
/*+***********************************************************************************
 * Save / test adapters for Settings → Tích hợp hệ thống.
 *************************************************************************************/

require_once 'modules/Vtiger/helpers/NkApiConnection.php';

class Settings_Vtiger_IntegrationsAjax_Action extends Settings_Vtiger_Basic_Action {

	function __construct() {
		parent::__construct();
		$this->exposeMethod('save');
		$this->exposeMethod('test');
		$this->exposeMethod('zaloOAuthStart');
		$this->exposeMethod('zaloOaTags');
		$this->exposeMethod('syncMisaCatalog');
		$this->exposeMethod('misaWarehouseMap');
		$this->exposeMethod('misaWarehouseMapSave');
		$this->exposeMethod('misaWarehouseMapDelete');
		$this->exposeMethod('misaStockCatalog');
		$this->exposeMethod('misaWarehouseMapAuto');
	}

	public function process(Vtiger_Request $request) {
		$mode = $request->getMode();
		if (!empty($mode)) {
			$this->invokeExposedMethod($mode, $request);
			return;
		}
		$response = new Vtiger_Response();
		$response->setError('Missing mode');
		$response->emit();
	}

	public function save(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			NkApiConnection::ensureInstalled();
			$code = trim((string) $request->get('code'));
			$adapter = NkApiConnection::adapter($code);
			$payload = $this->decodePayload($request);
			$userId = 0;
			$currentUser = Users_Record_Model::getCurrentUserModel();
			if ($currentUser) {
				$userId = (int) $currentUser->getId();
			}
			$config = $adapter->save($payload, $userId);
			$response->setResult(array(
				'success' => true,
				'message' => vtranslate('LBL_NK_INTEG_SAVED', $request->getModule(false)),
				'connection' => $config,
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	public function test(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			NkApiConnection::ensureInstalled();
			$code = trim((string) $request->get('code'));
			$adapter = NkApiConnection::adapter($code);
			$options = array();
			$sourceId = (int) $request->get('source_id');
			if ($sourceId <= 0) {
				$payload = $this->decodePayload($request);
				if (isset($payload['source_id'])) {
					$sourceId = (int) $payload['source_id'];
				}
				if (!empty($payload['test_all'])) {
					$options['test_all'] = 1;
				}
			}
			if ($sourceId > 0) {
				$options['source_id'] = $sourceId;
			}
			if ((int) $request->get('test_all') === 1) {
				$options['test_all'] = 1;
			}
			if (method_exists($adapter, 'test')) {
				$ref = new ReflectionMethod($adapter, 'test');
				if ($ref->getNumberOfParameters() > 0) {
					$result = $adapter->test($options);
				} else {
					$result = $adapter->test();
				}
			} else {
				$result = array('success' => false, 'message' => 'Adapter không hỗ trợ test.');
			}
			$result['connection'] = $adapter->getConfigForAdmin();
			$response->setResult($result);
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Đọc danh sách nhãn follower hiện có trên Zalo OA (GET /oa/tag/gettagsofoa).
	 * Admin dùng để đối chiếu tên nhãn CRM với tên nhãn khách đã tạo sẵn.
	 */
	public function zaloOaTags(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			require_once 'modules/Vtiger/helpers/NkApi/ZaloOaTagSyncHelper.php';
			$userId = 0;
			$currentUser = Users_Record_Model::getCurrentUserModel();
			if ($currentUser) {
				$userId = (int) $currentUser->getId();
			}
			$adapter = NkApiConnection::adapter('zalo_oa');
			$res = $adapter->getFollowerTags($userId);
			if (empty($res['success'])) {
				$response->setError(!empty($res['error']) ? $res['error'] : 'Không đọc được danh sách nhãn OA.');
				$response->emit();
				return;
			}
			$tags = isset($res['tags']) && is_array($res['tags']) ? array_values($res['tags']) : array();
			// Xoá cache để lần sync sau dùng đúng danh sách vừa đọc.
			NkApi_ZaloOaTagSyncHelper::clearTagCache();
			$response->setResult(array(
				'success' => true,
				'tags' => $tags,
				'message' => 'Đã tải ' . count($tags) . ' nhãn từ Zalo OA.',
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Đồng bộ danh mục MISA (khách hàng, vật tư, đơn vị tính, kho, chi nhánh) — lấy GUID thật.
	 * Dùng khi MISA báo lỗi trùng mã danh mục hoặc sau khi kế toán thêm mã mới trên AMIS.
	 */
	public function syncMisaCatalog(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			require_once 'modules/Invoice/models/MisaCatalog.php';
			require_once 'modules/Vtiger/helpers/NkApiConnection.php';
			$api = NkApiConnection::adapter('misa');
			if (!$api) {
				$response->setError('Không tìm thấy adapter MISA.');
				$response->emit();
				return;
			}
			$api->prepareConnection();
			$result = Invoice_MisaCatalog::syncAll($api, true);
			$stats = Invoice_MisaCatalog::stats();
			$total = 0;
			foreach ($result as $count) {
				$total += (int) $count;
			}
			$response->setResult(array(
				'success' => true,
				'message' => 'Đã đồng bộ ' . $total . ' bản ghi danh mục MISA.',
				'total' => $total,
				'stats' => $stats,
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Danh sách kho CRM + map kho MISA (màn hình quản lý kho trong Tích hợp).
	 */
	public function misaWarehouseMap(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			require_once 'modules/Invoice/models/MisaSyncService.php';
			$data = Invoice_MisaSyncService::warehouseMapList();
			$response->setResult(array(
				'success' => true,
				'warehouses' => $data['warehouses'],
				'misa_stocks' => $data['misa_stocks'],
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Lưu map kho CRM → kho MISA.
	 */
	public function misaWarehouseMapSave(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			require_once 'modules/Invoice/models/MisaSyncService.php';
			$payload = $this->decodePayload($request);
			$whCode = isset($payload['wh_code']) ? $payload['wh_code'] : $request->get('wh_code');
			$stockCode = isset($payload['misa_stock_code']) ? $payload['misa_stock_code'] : $request->get('misa_stock_code');
			$stockName = isset($payload['stock_name']) ? $payload['stock_name'] : $request->get('stock_name');
			$result = Invoice_MisaSyncService::saveWarehouseMap($whCode, $stockCode, $stockName);
			if (empty($result['success'])) {
				$response->setError(isset($result['error']) ? $result['error'] : 'Không lưu được map kho.');
				$response->emit();
				return;
			}
			$data = Invoice_MisaSyncService::warehouseMapList();
			$result['warehouses'] = $data['warehouses'];
			$result['misa_stocks'] = $data['misa_stocks'];
			$response->setResult($result);
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Xoá map kho CRM → kho MISA.
	 */
	public function misaWarehouseMapDelete(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			require_once 'modules/Invoice/models/MisaSyncService.php';
			$payload = $this->decodePayload($request);
			$whCode = isset($payload['wh_code']) ? $payload['wh_code'] : $request->get('wh_code');
			$result = Invoice_MisaSyncService::deleteWarehouseMap($whCode);
			if (empty($result['success'])) {
				$response->setError(isset($result['error']) ? $result['error'] : 'Không xoá được map kho.');
				$response->emit();
				return;
			}
			$data = Invoice_MisaSyncService::warehouseMapList();
			$result['warehouses'] = $data['warehouses'];
			$result['misa_stocks'] = $data['misa_stocks'];
			$response->setResult($result);
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Đồng bộ riêng danh mục KHO từ MISA (nhanh hơn syncAll, đủ để đối chiếu map kho).
	 * Sau khi sync, thử tự ánh xạ kho CRM chưa map theo tên.
	 */
	public function misaStockCatalog(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			require_once 'modules/Invoice/models/MisaCatalog.php';
			require_once 'modules/Invoice/models/MisaSyncService.php';
			require_once 'modules/Vtiger/helpers/NkApiConnection.php';
			$api = NkApiConnection::adapter('misa');
			if (!$api) {
				$response->setError('Không tìm thấy adapter MISA.');
				$response->emit();
				return;
			}
			$api->prepareConnection();
			$count = (int) Invoice_MisaCatalog::sync($api, Invoice_MisaCatalog::TYPE_STOCK, true);
			$auto = Invoice_MisaSyncService::autoMapUnmappedWarehouses();
			$data = Invoice_MisaSyncService::warehouseMapList();
			$response->setResult(array(
				'success' => true,
				'message' => 'Đã đồng bộ ' . $count . ' kho từ MISA. ' . (isset($auto['message']) ? $auto['message'] : ''),
				'total' => $count,
				'auto_mapped' => isset($auto['mapped']) ? $auto['mapped'] : array(),
				'warehouses' => $data['warehouses'],
				'misa_stocks' => $data['misa_stocks'],
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Tự ánh xạ kho CRM chưa map → kho MISA theo tên (sau khi đã có danh mục kho).
	 */
	public function misaWarehouseMapAuto(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			require_once 'modules/Invoice/models/MisaSyncService.php';
			$result = Invoice_MisaSyncService::autoMapUnmappedWarehouses();
			$data = Invoice_MisaSyncService::warehouseMapList();
			$result['warehouses'] = $data['warehouses'];
			$result['misa_stocks'] = $data['misa_stocks'];
			$response->setResult($result);
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	public function zaloOAuthStart(Vtiger_Request $request) {		$response = new Vtiger_Response();
		try {
			NkApiConnection::ensureInstalled();
			$payload = $this->decodePayload($request);
			$userId = 0;
			$currentUser = Users_Record_Model::getCurrentUserModel();
			if ($currentUser) {
				$userId = (int) $currentUser->getId();
			}
			/** @var NkApi_ZaloOa_Adapter $adapter */
			$adapter = NkApiConnection::adapter('zalo_oa');
			$result = $adapter->beginOAuth($payload, $userId);
			$result['success'] = true;
			$result['connection'] = $adapter->getConfigForAdmin();
			$response->setResult($result);
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	protected function decodePayload(Vtiger_Request $request) {
		// Prefer raw JSON so SA PEM / secrets are not corrupted by vtlib_purify.
		$raw = $request->getRaw('payload');
		if (is_string($raw) && $raw !== '') {
			$decoded = json_decode($raw, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}
		$maybe = $request->get('payload');
		if (is_array($maybe)) {
			return $maybe;
		}
		$payload = array();
		$keys = array(
			'enabled', 'base_url', 'api_key', 'username', 'password',
			'spreadsheet_id', 'sheet_range', 'service_account_json', 'column_map', 'sources_json', 'source_name', 'source_tag', 'source_id',
			'app_id', 'oa_id', 'secret_key', 'refresh_token', 'access_token', 'follow_url', 'class_qr_links',
			'qr_scan_enabled', 'qr_scan_tags', 'qr_scan_targets',
			'wh_code', 'misa_stock_code', 'stock_name',
		);
		foreach ($keys as $key) {
			$val = $request->getRaw($key);
			if ($val !== '' && $val !== null) {
				$payload[$key] = $val;
			}
		}
		return $payload;
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateWriteAccess();
	}
}
