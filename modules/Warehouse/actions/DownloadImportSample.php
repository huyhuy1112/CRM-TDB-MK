<?php
/*+***********************************************************************************
 * File mẫu import tồn kho (Kho → Tồn kho → Import Excel).
 *
 * Khác các module khác: import tồn kho CHỈ nhận file .xlsx
 * (WhMgmtApi::import_stock_excel → Warehouse_StockExcelImport_Helper)
 * nên file mẫu phải là .xlsx, không dùng được
 * Vtiger_MkImportSample_Helper::streamCsv() (CSV).
 *
 * Cột trong mẫu khớp 1-1 với các hàm pick*() của helper:
 *   Mã hàng     → pickSku()       (bắt buộc — dòng thiếu SKU sẽ bị bỏ qua)
 *   Tên hàng    → pickName()      (SKU chưa có trong Hàng hoá sẽ được tạo kèm tên này)
 *   Lô          → pickLot()
 *   Hạn dùng    → pickExpiry()    (dd/mm/yyyy hoặc yyyy-mm-dd)
 *   Vị trí      → pickLocation()
 *   Tồn cuối kì → pickQty()      (bắt buộc — số lượng tồn)
 *   Giá         → pickPrice()     (để trống = lấy giá trong Hàng hoá)
 *************************************************************************************/

class Warehouse_DownloadImportSample_Action extends Vtiger_Action_Controller {
	/**
	 * Tải file mẫu là thao tác chỉ đọc ⇒ chỉ cần quyền xem module (index),
	 * không bắt buộc quyền Import (thường profile Sales/Kế toán không có).
	 */
	public function requiresPermission(Vtiger_Request $request) {
		return array(
			array('module_parameter' => 'module', 'action' => 'index'),
		);
	}

	public function process(Vtiger_Request $request) {
		if ($request->getModule() !== 'Warehouse') {
			throw new AppException('Invalid module');
		}
		require_once 'modules/Warehouse/helpers/StockExcelImportHelper.php';
		Warehouse_StockExcelImport_Helper::streamSampleXlsx();
	}
}

?>
