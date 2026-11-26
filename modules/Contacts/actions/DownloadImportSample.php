<?php
/*+***********************************************************************************
 * File mẫu import Contacts (Khách lẻ / Miutea) — cột khớp KiotSimpleImport.
 *************************************************************************************/

class Contacts_DownloadImportSample_Action extends Vtiger_Action_Controller {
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
		if ($request->getModule() !== 'Contacts') {
			throw new AppException('Invalid module');
		}
		require_once 'modules/Vtiger/helpers/MkImportSample.php';
		$headers = array(
			'Mã khách hàng',
			'Tên khách hàng',
			'Điện thoại',
			'Email',
			'Địa chỉ',
			'Ghi chú',
			'Nhóm',
		);
		$row1 = array('KH001', 'Nguyễn Văn A', '0901234567', 'a@example.com', 'Hà Nội', '', 'Khách lẻ');
		$row2 = array('KH002', 'Trần Thị B', '0912345678', 'b@example.com', 'TP Hồ Chí Minh', '', 'Miutea');
		Vtiger_MkImportSample_Helper::streamCsv(
			'Contacts_Import_Sample.csv',
			$headers,
			array($row1, $row2)
		);
	}
}
