<?php
/*+***********************************************************************************
 * Export PHIẾU THU HỒI / TRẢ HÀNG — HTML preview in iframe, PDF download separately.
 *************************************************************************************/

require_once 'modules/Warehouse/models/WhMgmtService.php';
require_once 'modules/Warehouse/helpers/ReturnHelper.php';
require_once 'modules/Warehouse/helpers/ReturnPdf.php';

if (!class_exists('TCPDF')) {
	$__whAppRoot = dirname(__DIR__, 3);
	$__whTcpdfCandidates = array(
		$__whAppRoot . '/vendor/tecnickcom/tcpdf/tcpdf.php',
		$__whAppRoot . '/vendor/autoload.php',
		$__whAppRoot . '/vtiger-prod/tecnickcom/tcpdf/tcpdf.php',
		'vendor/tecnickcom/tcpdf/tcpdf.php',
		'vendor/autoload.php',
	);
	foreach ($__whTcpdfCandidates as $__whTcpdfPath) {
		if (!is_readable($__whTcpdfPath)) {
			continue;
		}
		require_once $__whTcpdfPath;
		if (class_exists('TCPDF')) {
			break;
		}
	}
	unset($__whAppRoot, $__whTcpdfCandidates, $__whTcpdfPath);
}

class Warehouse_ExportReturnPDF_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		require_once 'modules/Warehouse/helpers/WhMgmtHelper.php';
		if (!Warehouse_WhMgmt_Helper::userCanPrintWarehouseDocs()) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return true;
	}

	public function process(Vtiger_Request $request) {
		$warehouseCode = trim((string) $request->get('warehouse'));
		if ($warehouseCode === '') {
			$warehouseCode = trim((string) $request->get('wh'));
		}
		$code = trim((string) $request->get('record'));
		if ($code === '') {
			$code = trim((string) $request->get('code'));
		}

		try {
			if ($warehouseCode === '' || $code === '') {
				throw new Exception('Thiếu mã kho hoặc mã phiếu thu hồi.');
			}
			Warehouse_WhMgmtService::ensureInstalled();
			$payload = Warehouse_Return_Helper::printPayload($warehouseCode, $code);
			$isPreview = $request->get('preview') === '1' || $request->get('mode') === 'inline';
			$format = strtolower((string) $request->get('format'));

			if ($isPreview || $format === 'html') {
				Warehouse_ReturnPdf_Helper::renderHtmlPreview($payload);
			}

			if (!class_exists('TCPDF')) {
				throw new Exception('TCPDF không khả dụng — không tạo được PDF. Kiểm tra vendor/tecnickcom/tcpdf.');
			}

			$fileName = 'PhieuThuHoi_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $code) . '.pdf';
			Warehouse_ReturnPdf_Helper::output($payload, $fileName, 'D');
			exit;
		} catch (Exception $e) {
			while (ob_get_level() > 0) {
				@ob_end_clean();
			}
			header('Content-Type: text/html; charset=UTF-8');
			$status = method_exists($e, 'getCode') && (int) $e->getCode() >= 400 ? (int) $e->getCode() : 500;
			if ($status < 400 || $status > 599) {
				$status = 500;
			}
			http_response_code($status);
			echo '<!DOCTYPE html><html><head><meta charset="utf-8"/><title>Lỗi in phiếu</title></head><body style="font-family:sans-serif;padding:24px;color:#b91c1c">'
				. '<h3>Không tải được phiếu thu hồi / trả hàng</h3><p>'
				. htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
				. '</p></body></html>';
			exit;
		}
	}
}
