<?php
/*+***********************************************************************************
 * File mẫu import Đơn hàng (Kiot / lịch sử đơn) — cột khớp KiotSimpleImport.
 *************************************************************************************/

class SalesOrder_DownloadImportSample_Action extends Vtiger_Action_Controller {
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
		if ($request->getModule() !== 'SalesOrder') {
			throw new AppException('Invalid module');
		}
		require_once 'modules/Vtiger/helpers/MkImportSample.php';
		$headers = array(
			'Mã đặt hàng',
			'Mã hóa đơn',
			'Thời gian',
			'Mã khách hàng',
			'Tên khách hàng',
			'Điện thoại',
			'Địa chỉ',
			'Ghi chú',
			'Mã hàng',
			'Tên hàng',
			'Số lượng',
			'Đơn giá',
			'Giảm giá',
			'DVT',
			'Trạng thái',
		);
		$row1 = array(
			'DH-0001', 'HD-0001', '2026-01-15 10:00:00', 'KH001', 'Nguyễn Văn A',
			'0901234567', 'Hà Nội', '', 'SKU001', 'Sản phẩm mẫu 1', '2', '100000', '0', 'Cái', 'Hoàn thành',
		);
		$row2 = array(
			'DH-0001', 'HD-0001', '2026-01-15 10:00:00', 'KH001', 'Nguyễn Văn A',
			'0901234567', 'Hà Nội', '', 'SKU002', 'Sản phẩm mẫu 2', '1', '50000', '0', 'Cái', 'Hoàn thành',
		);
		Vtiger_MkImportSample_Helper::streamCsv(
			'SalesOrder_Import_Sample.csv',
			$headers,
			array($row1, $row2)
		);
	}
}
