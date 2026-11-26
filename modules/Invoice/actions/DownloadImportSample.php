<?php
/*+***********************************************************************************
 * File mẫu import Invoice / tình trạng đơn hàng (cột chuẩn Vtiger Invoice).
 *************************************************************************************/

class Invoice_DownloadImportSample_Action extends Vtiger_Action_Controller {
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
		if ($request->getModule() !== 'Invoice') {
			throw new AppException('Invalid module');
		}
		require_once 'modules/Vtiger/helpers/MkImportSample.php';
		$headers = array(
			'Subject',
			'Invoice Date',
			'Due Date',
			'Contact Name',
			'Organization Name',
			'Status',
			'Assigned To',
			'Description',
		);
		$row1 = array('INV-0001', '2026-01-15', '2026-01-22', 'Nguyễn Văn A', 'Công ty ABC', 'Created', 'Administrator', '');
		Vtiger_MkImportSample_Helper::streamCsv(
			'Invoice_Import_Sample.csv',
			$headers,
			array($row1)
		);
	}
}
