<?php
/*+***********************************************************************************
 * API cho Cài đặt khác → Báo cáo Google Sheet.
 *
 * mode: save | test | push_now
 *
 * @date 2026-11-19
 *************************************************************************************/

require_once 'modules/Settings/Vtiger/models/SheetReportConfig.php';
require_once 'modules/Settings/Vtiger/models/SheetReportRegistry.php';

class Settings_Vtiger_SheetReportsAjax_Action extends Settings_Vtiger_Basic_Action {

	function __construct() {
		parent::__construct();
		$this->exposeMethod('save');
		$this->exposeMethod('test');
		$this->exposeMethod('pushNow');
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

	/** Lưu cấu hình (spreadsheet_id, tab_pattern, enabled). */
	public function save(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			Settings_Vtiger_SheetReportConfig_Model::ensureSchema();
			$payload = $this->decodePayload($request);
			$code = $this->resolveCode($request, $payload);
			$meta = Settings_Vtiger_SheetReportRegistry_Model::get($code);
			if (!$meta) {
				throw new Exception('Không tìm thấy báo cáo "' . $code . '".');
			}
			$cfg = Settings_Vtiger_SheetReportConfig_Model::save($code, array(
				'spreadsheet_id' => (string)($payload['spreadsheet_id'] ?? ''),
				'tab_pattern' => (string)($payload['tab_pattern'] ?? ''),
				'enabled' => !empty($payload['enabled']),
			));
			$response->setResult(array(
				'success' => true,
				'message' => 'Đã lưu cấu hình.',
				'config' => $cfg,
			));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Lấy mã báo cáo từ payload, fallback về field `code` gửi kèm ở top-level.
	 * (Hidden input trong form + data.code trong JS đảm bảo luôn có giá trị.)
	 */
	protected function resolveCode(Vtiger_Request $request, array $payload) {
		$code = trim((string)($payload['code'] ?? ''));
		if ($code === '') {
			$code = trim((string)$request->get('code'));
		}
		return $code;
	}

	/** Test kết nối: đọc metadata spreadsheet. */
	public function test(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			$payload = $this->decodePayload($request);
			$code = $this->resolveCode($request, $payload);
			$meta = Settings_Vtiger_SheetReportRegistry_Model::get($code);
			if (!$meta) {
				throw new Exception('Không tìm thấy báo cáo "' . $code . '".');
			}
			$cfg = Settings_Vtiger_SheetReportConfig_Model::get($code);
			$sheetId = trim((string)($payload['spreadsheet_id'] ?? ''));
			if ($sheetId === '') {
				$sheetId = $cfg['spreadsheet_id'];
			}
			$handler = (string)$meta['handler'];
			if ($handler === 'Warehouse_StockSheetExport_Helper') {
				require_once 'modules/Warehouse/helpers/StockSheetExportHelper.php';
				$result = Warehouse_StockSheetExport_Helper::testConnection($sheetId);
			} elseif ($handler !== '') {
				require_once 'modules/Reports/helpers/SheetReportPushHelper.php';
				$result = Reports_SheetReportPush_Helper::testConnection($sheetId);
			} else {
				throw new Exception('Báo cáo chưa có handler.');
			}
			$response->setResult(array_merge(array('success' => true), $result));
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Đẩy thử 1 báo cáo ngay từ trang cài đặt.
	 *
	 * Báo cáo "warehouse_stock" (tồn kho) dùng helper riêng (theo kho).
	 * Các báo cáo còn lại dùng chung handler trong registry:
	 *   handler::build($db, $from, $to) → ['headers','rows','keyColumns']
	 * rồi đẩy qua Reports_SheetReportPush_Helper (upsert theo khoá).
	 */
	public function pushNow(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			Settings_Vtiger_SheetReportConfig_Model::ensureSchema();
			$payload = $this->decodePayload($request);
			$code = $this->resolveCode($request, $payload);
			$meta = Settings_Vtiger_SheetReportRegistry_Model::get($code);
			if (!$meta) {
				throw new Exception('Không tìm thấy báo cáo "' . $code . '".');
			}
			$cfg = Settings_Vtiger_SheetReportConfig_Model::get($code);
			$sheetId = trim((string)($payload['spreadsheet_id'] ?? ''));
			if ($sheetId === '') {
				$sheetId = $cfg['spreadsheet_id'];
			}
			if ($sheetId === '') {
				throw new Exception('Chưa cấu hình Spreadsheet ID đích.');
			}

			$db = PearDatabase::getInstance();
			$pattern = $cfg['tab_pattern'] !== '' ? $cfg['tab_pattern'] : $meta['tab_pattern'];

			if ($code === 'warehouse_stock') {
				$result = $this->pushWarehouseStock($db, $request, $payload, $sheetId, $pattern);
			} else {
				$result = $this->pushGenericReport($db, $meta, $request, $payload, $sheetId, $pattern);
			}

			Settings_Vtiger_SheetReportConfig_Model::recordPush($code, $result, '');
			$response->setResult(array_merge(array('success' => true), $result));
		} catch (Exception $e) {
			try {
				$code = trim((string)($this->decodePayload($request)['code'] ?? ''));
				if ($code !== '') {
					Settings_Vtiger_SheetReportConfig_Model::recordPush($code, array(), $e->getMessage());
				}
			} catch (Exception $ignore) {
				// ignore
			}
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/**
	 * Đẩy báo cáo tồn kho (theo kho) — dùng helper riêng của module Warehouse.
	 */
	protected function pushWarehouseStock(PearDatabase $db, Vtiger_Request $request, array $payload, $sheetId, $pattern) {
		$whId = trim((string)($payload['whId'] ?? $request->get('whId')));
		if ($whId === '') {
			throw new Exception('Chưa chọn kho để đẩy.');
		}
		require_once 'modules/Warehouse/models/WhMgmtService.php';
		require_once 'modules/Warehouse/helpers/StockSheetExportHelper.php';

		$warehouse = null;
		foreach (Warehouse_WhMgmtService::listWarehouses($db) as $w) {
			if ((string)$w['id'] === (string)$whId) {
				$warehouse = $w;
				break;
			}
		}
		if (!$warehouse) {
			throw new Exception('Không tìm thấy kho "' . $whId . '".');
		}
		$rows = self::stockRowsForWarehouse($db, $whId);
		return Warehouse_StockSheetExport_Helper::push($db, array(
			'spreadsheet_id' => $sheetId,
			'tab' => Warehouse_StockSheetExport_Helper::tabNameFor($warehouse, $pattern),
			'rows' => $rows,
			'warehouse' => $warehouse,
			'keyPattern' => $pattern,
		));
	}

	/**
	 * Đẩy báo cáo dùng chung (gọi handler trong registry).
	 */
	protected function pushGenericReport(PearDatabase $db, array $meta, Vtiger_Request $request, array $payload, $sheetId, $pattern) {
		$handler = (string)($meta['handler'] ?? '');
		if ($handler === '') {
			throw new Exception('Báo cáo "' . $meta['code'] . '" chưa có handler.');
		}
		require_once 'modules/Reports/helpers/SheetReportPushHelper.php';
		$file = 'modules/Reports/helpers/' . self::handlerFile($handler);
		if (is_file($file)) {
			require_once $file;
		}
		if (!class_exists($handler)) {
			throw new Exception('Không nạp được handler "' . $handler . '".');
		}
		$from = trim((string)($payload['date_from'] ?? ''));
		$to = trim((string)($payload['date_to'] ?? ''));
		$built = call_user_func(array($handler, 'build'), $db, $from, $to);
		$headers = is_array($built) && isset($built['headers']) ? (array)$built['headers'] : array();
		$rows = is_array($built) && isset($built['rows']) ? (array)$built['rows'] : array();
		$keyColumns = is_array($built) && isset($built['keyColumns']) ? (array)$built['keyColumns'] : array();
		return Reports_SheetReportPush_Helper::push(
			$sheetId,
			$pattern,
			$headers,
			$rows,
			$keyColumns
		);
	}

	/**
	 * Tên class handler → tên file trong modules/Reports/helpers/.
	 * Reports_SalesByProduct_Helper → SalesByProductHelper.php
	 */
	protected static function handlerFile($handler) {
		$short = $handler;
		if (strpos($short, '_Helper') !== false) {
			$short = substr($short, 0, strrpos($short, '_Helper'));
		}
		$parts = explode('_', $short);
		// Bỏ tiền tố module (Reports_ / Warehouse_)
		if (count($parts) > 1) {
			array_shift($parts);
		}
		return implode('', $parts) . 'Helper.php';
	}

	/**
	 * Lấy toàn bộ dòng tồn của kho (không lọc) → mảng dạng assoc cho helper.
	 */
	protected static function stockRowsForWarehouse(PearDatabase $db, $whId) {
		require_once 'modules/Warehouse/models/WhMgmtService.php';
		$data = Warehouse_WhMgmtService::getWarehouseData($db, $whId);
		$stock = isset($data['stock']) && is_array($data['stock']) ? $data['stock'] : array();
		$out = array();
		foreach ($stock as $s) {
			$out[] = array(
				'sku' => (string)($s['sku'] ?? ''),
				'name' => (string)($s['name'] ?? ''),
				'lot' => (string)($s['lot'] ?? ''),
				'expiry' => (string)($s['expiry'] ?? ''),
				'price' => (float)($s['price'] ?? 0),
				'location' => (string)($s['location'] ?? ''),
				'unit' => (string)($s['unit'] ?? ''),
				'reconBefore' => (float)($s['reconBefore'] ?? 0),
				'reconIn' => (float)($s['reconIn'] ?? 0),
				'reconOut' => (float)($s['reconOut'] ?? 0),
				'qty' => (float)($s['qty'] ?? 0),
			);
		}
		return $out;
	}

	protected function decodePayload(Vtiger_Request $request) {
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
		foreach (array('code', 'spreadsheet_id', 'tab_pattern', 'whId', 'enabled') as $key) {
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
