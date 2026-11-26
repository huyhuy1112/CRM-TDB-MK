<?php
/**
 * Warehouse management API — state / CRUD (mirrors Leads ModernApi pattern).
 */
require_once 'modules/Warehouse/models/WhMgmtService.php';

class Warehouse_WhMgmtApi_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array(
			array('module_parameter' => 'module', 'action' => 'index'),
		);
	}

	public function checkPermission(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		if (Users_Privileges_Model::isPermitted($moduleName, 'index')) {
			return true;
		}
		$mode = strtolower((string) $request->get('mode'));
		if (in_array($mode, array('list_vendors', 'save_vendor', 'import_vendors'), true)) {
			require_once 'modules/Vendors/helpers/CatalogAccess.php';
			if (Vendors_CatalogAccess_Helper::currentUserCanManage()) {
				return true;
			}
		}
		throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
	}

	public function validateRequest(Vtiger_Request $request) {
		$mode = strtolower((string) $request->get('mode'));
		if (in_array($mode, array('save', 'delete', 'archive', 'seed', 'save_receipt', 'save_purchase', 'complete_purchase', 'cancel_purchase', 'transfer_purchase_misa', 'transfer_issue_misa', 'outward_issue_misa', 'save_issue', 'receipt_action', 'issue_action', 'save_return', 'return_action', 'set_settings', 'qc_upload_image', 'qc_delete_image', 'qc_update', 'import_stock_excel', 'stock_reconcile', 'set_stock_fill', 'save_stock_fill', 'save_vendor', 'import_vendors', 'push_stock_sheet'), true)) {
			$request->validateWriteAccess();
		}
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		$mode = strtolower((string) $request->get('mode'));

		try {
			Warehouse_WhMgmtService::ensureInstalled();

			switch ($mode) {
				case 'state':
					$response->setResult(array(
						'success' => true,
						'state' => Warehouse_WhMgmtService::getFullState(),
					));
					break;

				case 'list':
					$response->setResult(array(
						'success' => true,
						'warehouses' => Warehouse_WhMgmtService::listWarehouses(),
					));
					break;

				case 'get':
					$code = trim((string) $request->get('id'));
					if ($code === '') {
						$code = trim((string) $request->get('whId'));
					}
					$db = PearDatabase::getInstance();
					$warehouses = Warehouse_WhMgmtService::listWarehouses($db);
					$found = null;
					foreach ($warehouses as $w) {
						if ($w['id'] === $code) {
							$found = $w;
							break;
						}
					}
					if (!$found) {
						throw new Exception('Không tìm thấy kho.');
					}
					$response->setResult(array(
						'success' => true,
						'warehouse' => $found,
						'canStockFillAdmin' => Warehouse_WhMgmtService::isStockFillAdmin() ? 1 : 0,
						'data' => Warehouse_WhMgmtService::getWarehouseData($db, $code),
					));
					break;

				case 'save':
					$payload = $this->decodePayload($request);
					$id = isset($payload['id']) ? $payload['id'] : $request->get('id');
					$warehouse = Warehouse_WhMgmtService::saveWarehouse($payload, $id);
					$response->setResult(array('success' => true, 'warehouse' => $warehouse));
					break;

				case 'delete':
					$id = trim((string) $request->get('id'));
					Warehouse_WhMgmtService::deleteWarehouse($id);
					$response->setResult(array('success' => true));
					break;

				case 'archive':
					$id = trim((string) $request->get('id'));
					$warehouse = Warehouse_WhMgmtService::archiveWarehouse($id);
					$response->setResult(array('success' => true, 'warehouse' => $warehouse));
					break;

				case 'seed':
					Warehouse_WhMgmtService::seedAll();
					$response->setResult(array(
						'success' => true,
						'state' => Warehouse_WhMgmtService::getFullState(),
					));
					break;

				case 'product_catalog':
					$response->setResult(array(
						'success' => true,
						'products' => Warehouse_WhMgmtService::listProductCatalog(),
					));
					break;

				case 'stock_movements':
					require_once 'modules/Warehouse/helpers/StockMovementHelper.php';
					$db = PearDatabase::getInstance();
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$payload = $this->decodePayload($request);
					if ($whId === '' && isset($payload['whId'])) {
						$whId = trim((string) $payload['whId']);
					}
					$sku = trim((string) $request->get('sku'));
					$name = trim((string) $request->get('name'));
					$productId = (int) $request->get('productId');
					$direction = trim((string) $request->get('direction'));
					$offset = (int) $request->get('offset');
					$limit = (int) $request->get('limit');
					$dateFrom = trim((string) $request->get('dateFrom'));
					$dateTo = trim((string) $request->get('dateTo'));
					if ($sku === '' && isset($payload['sku'])) {
						$sku = trim((string) $payload['sku']);
					}
					if ($name === '' && isset($payload['name'])) {
						$name = trim((string) $payload['name']);
					}
					if ($productId <= 0 && isset($payload['productId'])) {
						$productId = (int) $payload['productId'];
					}
					if ($direction === '' && isset($payload['direction'])) {
						$direction = trim((string) $payload['direction']);
					}
					if ($offset <= 0 && isset($payload['offset'])) {
						$offset = (int) $payload['offset'];
					}
					if ($limit <= 0 && isset($payload['limit'])) {
						$limit = (int) $payload['limit'];
					}
					if ($dateFrom === '' && isset($payload['dateFrom'])) {
						$dateFrom = trim((string) $payload['dateFrom']);
					}
					if ($dateTo === '' && isset($payload['dateTo'])) {
						$dateTo = trim((string) $payload['dateTo']);
					}
					if ($limit <= 0) {
						$limit = 10;
					}
					$result = Warehouse_StockMovement_Helper::listMovements($db, array(
						'warehouse_id' => $whId,
						'sku' => $sku,
						'name' => $name,
						'product_id' => $productId,
						'direction' => $direction,
						'offset' => $offset,
						'limit' => $limit,
						'date_from' => $dateFrom,
						'date_to' => $dateTo,
					));
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'push_stock_sheet':
					require_once 'modules/Warehouse/helpers/StockSheetExportHelper.php';
					require_once 'modules/Settings/Vtiger/models/SheetReportConfig.php';
					require_once 'modules/Settings/Vtiger/models/SheetReportRegistry.php';
					$db = PearDatabase::getInstance();
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$payload = $this->decodePayload($request);
					if ($whId === '' && isset($payload['whId'])) {
						$whId = trim((string) $payload['whId']);
					}
					$cfg = Settings_Vtiger_SheetReportConfig_Model::get('warehouse_stock');
					$sheetId = $cfg['spreadsheet_id'];
					if (isset($payload['spreadsheet_id']) && trim((string) $payload['spreadsheet_id']) !== '') {
						$sheetId = Settings_Vtiger_SheetReportConfig_Model::parseSpreadsheetId((string) $payload['spreadsheet_id']);
					}
					if ($sheetId === '') {
						throw new Exception('Chưa cấu hình Google Sheet đích. Vào Cài đặt khác → Báo cáo Google Sheet.');
					}
					$warehouse = null;
					foreach (Warehouse_WhMgmtService::listWarehouses($db) as $w) {
						if ((string) $w['id'] === (string) $whId) {
							$warehouse = $w;
							break;
						}
					}
					if (!$warehouse) {
						throw new Exception('Không tìm thấy kho "' . $whId . '".');
					}
					// Rows do UI gửi lên (đã lọc theo bộ lọc đang xem).
					$rows = array();
					if (isset($payload['rows']) && is_array($payload['rows'])) {
						$rows = $payload['rows'];
					} else {
						$rows = (array) $request->get('rows');
					}
					$pattern = $cfg['tab_pattern'] !== '' ? $cfg['tab_pattern'] : 'TonKho_{NAME}';
					$result = Warehouse_StockSheetExport_Helper::push($db, array(
						'spreadsheet_id' => $sheetId,
						'tab' => Warehouse_StockSheetExport_Helper::tabNameFor($warehouse, $pattern),
						'rows' => $rows,
						'warehouse' => $warehouse,
						'keyPattern' => $pattern,
					));
					Settings_Vtiger_SheetReportConfig_Model::recordPush('warehouse_stock', $result, '');
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'save_receipt':
				case 'save_purchase':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$payload = $this->decodePayload($request);
					if ($whId === '' && isset($payload['warehouse'])) {
						$whId = trim((string) $payload['warehouse']);
					}
					if ($whId === '' && isset($payload['whId'])) {
						$whId = trim((string) $payload['whId']);
					}
					$result = Warehouse_WhMgmtService::saveInboundReceipt($whId, $payload, $userId);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'complete_purchase':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$code = trim((string) $request->get('code'));
					$payload = $this->decodePayload($request);
					if ($whId === '' && isset($payload['warehouse'])) {
						$whId = trim((string) $payload['warehouse']);
					}
					if ($code === '' && isset($payload['code'])) {
						$code = trim((string) $payload['code']);
					}
					$result = Warehouse_WhMgmtService::completePurchaseDraft($whId, $code, $userId);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'cancel_purchase':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$code = trim((string) $request->get('code'));
					$payload = $this->decodePayload($request);
					if ($code === '' && isset($payload['code'])) {
						$code = trim((string) $payload['code']);
					}
					if ($code === '') {
						throw new Exception('Thiếu mã phiếu mua hàng.');
					}
					$cur = Warehouse_WhMgmtService::getPurchaseReceipt($code, '');
					$ps = isset($cur['purchaseStatus'])
						? Warehouse_WhMgmtService::normalizePurchaseStatus($cur['purchaseStatus'])
						: 'chua_thuc_hien';
					if ($ps === 'huy_bo') {
						throw new Exception('Phiếu đã ở trạng thái Hủy bỏ.');
					}
					if ($ps === 'hoan_thanh') {
						throw new Exception('Phiếu đã hoàn thành, không hủy được.');
					}
					$result = Warehouse_WhMgmtService::updatePurchaseStatus($code, 'huy_bo', $userId, 'Hủy bỏ phiếu mua hàng');
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'list_purchases':
					$q = trim((string) $request->get('q'));
					$status = trim((string) $request->get('status'));
					$vendorId = (int) $request->get('vendorId');
					$vendorName = trim((string) $request->get('vendorName'));
					$payload = $this->decodePayload($request);
					if ($q === '' && isset($payload['q'])) {
						$q = trim((string) $payload['q']);
					}
					if ($status === '' && isset($payload['status'])) {
						$status = trim((string) $payload['status']);
					}
					if ($vendorId <= 0 && isset($payload['vendorId'])) {
						$vendorId = (int) $payload['vendorId'];
					}
					if ($vendorName === '' && isset($payload['vendorName'])) {
						$vendorName = trim((string) $payload['vendorName']);
					}
					$response->setResult(array(
						'success' => true,
						'receipts' => Warehouse_WhMgmtService::listPurchaseReceipts($q, $status, 200, $vendorId, $vendorName),
					));
					break;

				case 'transfer_purchase_misa':
					$code = trim((string) $request->get('code'));
					$whId = trim((string) $request->get('whId'));
					$payload = $this->decodePayload($request);
					if ($code === '' && isset($payload['code'])) {
						$code = trim((string) $payload['code']);
					}
					if ($whId === '' && isset($payload['warehouse'])) {
						$whId = trim((string) $payload['warehouse']);
					}
					$receipt = Warehouse_WhMgmtService::getPurchaseReceipt($code, $whId);
					// Nhập kho (GRN) đẩy MISA: merge đủ data từ phiếu MH nếu có.
					$mhCode = '';
					if (!empty($receipt['mhCode'])) {
						$mhCode = trim((string) $receipt['mhCode']);
					} elseif (!empty($receipt['poRef']) && preg_match('/^MH-/i', (string) $receipt['poRef'])) {
						$mhCode = trim((string) $receipt['poRef']);
					}
					if ($mhCode !== '' && (!isset($receipt['docKind']) || $receipt['docKind'] !== 'purchase')) {
						try {
							$mh = Warehouse_WhMgmtService::getPurchaseReceipt($mhCode, '');
							if (is_array($mh)) {
								foreach (array(
									'supplier', 'vendorId', 'vendorCode', 'vendorTax', 'vendorAddress',
									'contactName', 'buyerName', 'paymentTerms', 'creditDays',
									'orderDate', 'deliveryDate', 'description', 'discount', 'paymentNote',
								) as $k) {
									if ((empty($receipt[$k]) || $receipt[$k] === '' || $receipt[$k] === 0)
										&& isset($mh[$k]) && $mh[$k] !== '' && $mh[$k] !== null) {
										$receipt[$k] = $mh[$k];
									}
								}
								if (!empty($mh['lines']) && is_array($mh['lines'])) {
									$bySku = array();
									foreach ($mh['lines'] as $ml) {
										$sk = isset($ml['sku']) ? (string) $ml['sku'] : '';
										if ($sk !== '') {
											$bySku[$sk] = $ml;
										}
									}
									if (!empty($receipt['lines']) && is_array($receipt['lines'])) {
										foreach ($receipt['lines'] as &$rl) {
											$sk = isset($rl['sku']) ? (string) $rl['sku'] : '';
											if ($sk !== '' && isset($bySku[$sk])) {
												if (empty($rl['unit_price']) && isset($bySku[$sk]['unit_price'])) {
													$rl['unit_price'] = $bySku[$sk]['unit_price'];
												}
												if (!isset($rl['vatRate']) && isset($bySku[$sk]['vatRate'])) {
													$rl['vatRate'] = $bySku[$sk]['vatRate'];
												}
												if (empty($rl['unit']) && !empty($bySku[$sk]['unit'])) {
													$rl['unit'] = $bySku[$sk]['unit'];
												}
												$rl['qtyOrdered'] = isset($bySku[$sk]['qty'])
													? (float) $bySku[$sk]['qty']
													: (isset($bySku[$sk]['qtyOrdered']) ? (float) $bySku[$sk]['qtyOrdered'] : 0);
											}
										}
										unset($rl);
									}
								}
								$receipt['mhCode'] = $mhCode;
								$receipt['org_refno_prefer'] = $mhCode;
							}
						} catch (Exception $e) {
							// keep GRN-only payload
						}
					}
					require_once 'modules/Vtiger/helpers/NkApiConnection.php';
					require_once 'modules/Invoice/models/MisaSyncService.php';
					$api = NkApiConnection::adapter('misa');
					if ($api && method_exists($api, 'prepareConnection')) {
						$api->prepareConnection();
					}
					if (!$api || !method_exists($api, 'isEnabled') || !$api->isEnabled()) {
						throw new Exception('Kết nối MISA đang tắt. Bật trong Cài đặt → Tích hợp hệ thống.');
					}
					$result = Invoice_MisaSyncService::pushGoodsReceipt($api, $receipt);
					if (!empty($result['error'])) {
						throw new Exception((string) $result['error']);
					}
					// Nhập kho (GRN) + MISA OK → hoàn thành phiếu MH liên kết.
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$completeMh = $mhCode;
					if ($completeMh === '' && isset($receipt['docKind']) && $receipt['docKind'] === 'purchase') {
						$completeMh = $code;
					}
					if ($completeMh !== '') {
						$marked = Warehouse_WhMgmtService::markPurchaseCompletedAfterMisa($completeMh, $userId);
						if (is_array($marked)) {
							$result['purchaseStatus'] = isset($marked['purchaseStatus']) ? $marked['purchaseStatus'] : 'hoan_thanh';
							$result['mhCode'] = $completeMh;
						}
					}
					$response->setResult($result);
					break;

				case 'get_purchase':
					$code = trim((string) $request->get('code'));
					$whId = trim((string) $request->get('whId'));
					$payload = $this->decodePayload($request);
					if ($code === '' && isset($payload['code'])) {
						$code = trim((string) $payload['code']);
					}
					if ($whId === '' && isset($payload['warehouse'])) {
						$whId = trim((string) $payload['warehouse']);
					}
					$response->setResult(array(
						'success' => true,
						'receipt' => Warehouse_WhMgmtService::getPurchaseReceipt($code, $whId),
					));
					break;

				case 'transfer_issue_misa':
					$code = trim((string) $request->get('code'));
					$whId = trim((string) $request->get('whId'));
					$payload = $this->decodePayload($request);
					if ($code === '' && isset($payload['code'])) {
						$code = trim((string) $payload['code']);
					}
					if ($whId === '' && isset($payload['warehouse'])) {
						$whId = trim((string) $payload['warehouse']);
					}
					if ($code === '') {
						throw new Exception('Thiếu mã phiếu xuất.');
					}
					$issue = Warehouse_WhMgmtService::getTransferIssueForMisa($code, $whId);
					require_once 'modules/Vtiger/helpers/NkApiConnection.php';
					require_once 'modules/Invoice/models/MisaSyncService.php';
					$api = NkApiConnection::adapter('misa');
					if ($api && method_exists($api, 'prepareConnection')) {
						$api->prepareConnection();
					}
					if (!$api || !method_exists($api, 'isEnabled') || !$api->isEnabled()) {
						throw new Exception('Kết nối MISA đang tắt. Bật trong Cài đặt → Tích hợp hệ thống.');
					}
					$result = Invoice_MisaSyncService::pushStockTransfer($api, $issue);
					if (!empty($result['error'])) {
						throw new Exception((string) $result['error']);
					}
					$response->setResult($result);
					break;

				case 'outward_issue_misa':
					$code = trim((string) $request->get('code'));
					$whId = trim((string) $request->get('whId'));
					$payload = $this->decodePayload($request);
					if ($code === '' && isset($payload['code'])) {
						$code = trim((string) $payload['code']);
					}
					if ($whId === '' && isset($payload['warehouse'])) {
						$whId = trim((string) $payload['warehouse']);
					}
					if ($whId === '' && isset($payload['whId'])) {
						$whId = trim((string) $payload['whId']);
					}
					if ($code === '') {
						throw new Exception('Thiếu mã phiếu xuất.');
					}
					$issue = Warehouse_WhMgmtService::getOutwardIssueForMisa($code, $whId);
					require_once 'modules/Vtiger/helpers/NkApiConnection.php';
					require_once 'modules/Invoice/models/MisaSyncService.php';
					$api = NkApiConnection::adapter('misa');
					if ($api && method_exists($api, 'prepareConnection')) {
						$api->prepareConnection();
					}
					if (!$api || !method_exists($api, 'isEnabled') || !$api->isEnabled()) {
						throw new Exception('Kết nối MISA đang tắt. Bật trong Cài đặt → Tích hợp hệ thống.');
					}
					$result = Invoice_MisaSyncService::pushGoodsOutward($api, $issue);
					if (!empty($result['error'])) {
						throw new Exception((string) $result['error']);
					}
					$response->setResult($result);
					break;

				case 'search_vendors':
					$q = trim((string) $request->get('q'));
					$payload = $this->decodePayload($request);
					if ($q === '' && isset($payload['q'])) {
						$q = trim((string) $payload['q']);
					}
					$response->setResult(array(
						'success' => true,
						'vendors' => Warehouse_WhMgmtService::searchVendors($q),
					));
					break;

				case 'list_vendors':
					$q = trim((string) $request->get('q'));
					$payload = $this->decodePayload($request);
					if ($q === '' && isset($payload['q'])) {
						$q = trim((string) $payload['q']);
					}
					$response->setResult(array(
						'success' => true,
						'vendors' => Warehouse_WhMgmtService::listVendorsDetailed($q),
					));
					break;

				case 'vendor_ledger':
					$payload = $this->decodePayload($request);
					$vendorId = (int) $request->get('vendorId');
					$vendorName = trim((string) $request->get('vendorName'));
					if ($vendorId <= 0 && isset($payload['vendorId'])) {
						$vendorId = (int) $payload['vendorId'];
					}
					if ($vendorName === '' && isset($payload['vendorName'])) {
						$vendorName = trim((string) $payload['vendorName']);
					}
					$ledger = Warehouse_WhMgmtService::getVendorLedger($vendorId, $vendorName);
					$response->setResult(array_merge(array('success' => true), $ledger));
					break;

				case 'save_vendor':
					$payload = $this->decodePayload($request);
					if (!is_array($payload)) {
						$payload = array();
					}
					foreach (array('id', 'name', 'code', 'phone', 'email', 'street', 'city', 'state', 'category', 'tax', 'company', 'identity', 'note') as $key) {
						if (!isset($payload[$key]) && $request->has($key)) {
							$payload[$key] = $request->get($key);
						}
					}
					$saved = Warehouse_WhMgmtService::saveVendor($payload);
					$response->setResult(array(
						'success' => true,
						'vendor' => $saved,
					));
					break;

				case 'import_vendors':
					if (!isset($_FILES['vendorExcel']) || !is_array($_FILES['vendorExcel'])) {
						throw new Exception('Chưa chọn file Excel.');
					}
					$stats = Warehouse_WhMgmtService::importVendorsFromExcel($_FILES['vendorExcel']);
					$response->setResult(array(
						'success' => true,
						'stats' => $stats,
					));
					break;

				case 'save_issue':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$payload = $this->decodePayload($request);
					$result = Warehouse_WhMgmtService::saveOutboundIssue($whId, $payload, $userId);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'receipt_action':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$code = trim((string) $request->get('code'));
					$action = trim((string) $request->get('actionKey'));
					$note = $this->readActionNote($request);
					$role = trim((string) $request->get('role'));
					$targetStatus = trim((string) $request->get('targetStatus'));
					$result = Warehouse_WhMgmtService::applyReceiptAction($whId, $code, $action, $role, $note, $userId, $targetStatus);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'issue_action':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$code = trim((string) $request->get('code'));
					$action = trim((string) $request->get('actionKey'));
					$note = $this->readActionNote($request);
					$role = trim((string) $request->get('role'));
					$targetStatus = trim((string) $request->get('targetStatus'));
					$result = Warehouse_WhMgmtService::applyIssueAction($whId, $code, $action, $role, $note, $userId, $targetStatus);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'get_settings':
					$response->setResult(array(
						'success' => true,
						'settings' => Warehouse_WhMgmtService::publicSettings(),
					));
					break;

				case 'get_slow_moving':
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$minRisk = $request->has('minRisk') ? (float) $request->get('minRisk') : 0.0;
					$report = Warehouse_WhMgmtService::getSlowMovingReport($whId, $minRisk);
					$response->setResult(array_merge(array('success' => true), $report));
					break;

				case 'set_settings':
					require_once 'modules/Warehouse/helpers/SettingsHelper.php';
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$payload = $this->decodePayload($request);
					$expiryDays = null;
					if (array_key_exists('wh_expiry_warn_days', $payload)) {
						$expiryDays = $payload['wh_expiry_warn_days'];
					} else if ($request->has('wh_expiry_warn_days')) {
						$expiryDays = $request->get('wh_expiry_warn_days');
					}
					$slowKeys = array(
						'wh_slow_window_days', 'wh_doi_threshold', 'wh_dsi_threshold', 'wh_age_max',
						'wh_risk_w1', 'wh_risk_w2', 'wh_risk_w3', 'wh_risk_w4',
					);
					$slowPartial = array();
					foreach ($slowKeys as $sk) {
						if (array_key_exists($sk, $payload)) {
							$slowPartial[$sk] = $payload[$sk];
						} else if ($request->has($sk)) {
							$slowPartial[$sk] = $request->get($sk);
						}
					}
					if ($expiryDays === null && empty($slowPartial)) {
						throw new Exception('Thiếu cấu hình kho.');
					}
					if ($expiryDays !== null && $expiryDays !== '') {
						Warehouse_Settings_Helper::setExpiryWarnDays((int) $expiryDays, $userId);
					}
					if (!empty($slowPartial)) {
						Warehouse_Settings_Helper::setSlowMovingConfig($slowPartial, $userId);
					}
					$response->setResult(array(
						'success' => true,
						'settings' => Warehouse_WhMgmtService::publicSettings(),
					));
					break;

				case 'search_return_sources':
					require_once 'modules/Warehouse/helpers/ReturnHelper.php';
					$q = trim((string) $request->get('q'));
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$payload = $this->decodePayload($request);
					if ($q === '' && isset($payload['q'])) {
						$q = trim((string) $payload['q']);
					}
					if ($whId === '' && isset($payload['whId'])) {
						$whId = trim((string) $payload['whId']);
					}
					$response->setResult(array(
						'success' => true,
						'issues' => Warehouse_Return_Helper::searchOutboundIssues($whId, $q),
						'sources' => array(),
					));
					break;

				case 'save_return':
					require_once 'modules/Warehouse/helpers/ReturnHelper.php';
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$payload = $this->decodePayload($request);
					$result = Warehouse_Return_Helper::save($whId, $payload, $userId);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'return_action':
					require_once 'modules/Warehouse/helpers/ReturnHelper.php';
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$code = trim((string) $request->get('code'));
					$action = strtolower(trim((string) $request->get('actionKey')));
					if ($action === 'confirm') {
						$result = Warehouse_Return_Helper::confirm($whId, $code, $userId);
					} else if ($action === 'cancel') {
						$result = Warehouse_Return_Helper::cancel($whId, $code);
					} else {
						throw new Exception('Hành động phiếu thu hồi không hợp lệ.');
					}
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'qc_upload_image':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$code = trim((string) $request->get('code'));
					$role = trim((string) $request->get('role'));
					if (!isset($_FILES['qcImage']) || !is_array($_FILES['qcImage'])) {
						throw new Exception('Không có file ảnh.');
					}
					$result = Warehouse_WhMgmtService::uploadQcImage($whId, $code, $_FILES['qcImage'], $userId, $role);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'qc_delete_image':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$code = trim((string) $request->get('code'));
					$imageId = trim((string) $request->get('imageId'));
					$result = Warehouse_WhMgmtService::deleteQcImage($whId, $code, $imageId, $userId);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'qc_update':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$code = trim((string) $request->get('code'));
					$role = trim((string) $request->get('role'));
					$note = $this->readActionNote($request);
					$result = Warehouse_WhMgmtService::updateQcRecord($whId, $code, $note, $userId, $role);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'set_stock_fill':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$openRaw = $request->get('open');
					$open = !($openRaw === '0' || $openRaw === 0 || $openRaw === false || $openRaw === 'false');
					$result = Warehouse_WhMgmtService::setStockFillOpen($whId, $open, $userId);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'save_stock_fill':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$productKey = trim((string) $request->get('stockKey'));
					$result = Warehouse_WhMgmtService::saveStockFill($whId, $productKey, array(
						'expiry' => $request->get('expiry'),
						'location' => $request->get('location'),
						'lot' => $request->get('lot'),
					), $userId);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'import_stock_excel':
					global $current_user;
					$userId = isset($current_user->id) ? (int) $current_user->id : 0;
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$wipeRaw = $request->get('wipe');
					$wipe = !($wipeRaw === '0' || $wipeRaw === 0 || $wipeRaw === false || $wipeRaw === 'false');
					if (!isset($_FILES['stockExcel']) || !is_array($_FILES['stockExcel'])) {
						throw new Exception('Chưa chọn file Excel.');
					}
					$result = Warehouse_WhMgmtService::importStockFromExcel($whId, $_FILES['stockExcel'], $wipe, $userId);
					$response->setResult(array_merge(array('success' => true), $result));
					break;

				case 'stock_reconcile':
					$whId = trim((string) $request->get('whId'));
					if ($whId === '') {
						$whId = trim((string) $request->get('id'));
					}
					$batchId = (int) $request->get('batchId');
					$response->setResult(array_merge(
						array('success' => true),
						Warehouse_WhMgmtService::getStockReconciliation($whId, $batchId)
					));
					break;

				default:
					throw new Exception('Unsupported mode: ' . $mode);
			}
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}

		$response->emit();
	}

	protected function decodePayload(Vtiger_Request $request) {
		$raw = $request->getRaw('payload');
		if ($raw === null || $raw === '') {
			$raw = $request->get('payload');
		}
		if (is_array($raw)) {
			return $raw;
		}
		if (is_string($raw) && $raw !== '') {
			$decoded = json_decode($raw, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}
		return array(
			'name' => $request->get('name'),
			'type' => $request->get('type'),
			'address' => $request->get('address'),
			'manager' => $request->get('manager'),
			'status' => $request->get('status'),
		);
	}

	/**
	 * Read QC / action note from payload + raw POST (avoids vtiger purify edge cases).
	 */
	protected function readActionNote(Vtiger_Request $request) {
		$payload = $this->decodePayload($request);
		$note = '';
		if (is_array($payload)) {
			if (isset($payload['qcNote'])) {
				$note = trim((string) $payload['qcNote']);
			} else if (isset($payload['note'])) {
				$note = trim((string) $payload['note']);
			}
		}
		if ($note === '') {
			$raw = $request->getRaw('qcNote');
			if ($raw !== null && $raw !== '') {
				$note = trim((string) $raw);
			}
		}
		if ($note === '') {
			$raw = $request->getRaw('note');
			if ($raw !== null && $raw !== '') {
				$note = trim((string) $raw);
			}
		}
		if ($note === '') {
			$note = trim((string) $request->get('qcNote'));
		}
		if ($note === '') {
			$note = trim((string) $request->get('note'));
		}
		return $note;
	}
}

?>
