<?php
/*+***********************************************************************************
 * File mẫu import Hàng hoá — cột khớp CatalogSimpleImport.
 *************************************************************************************/

class ProductsServices_DownloadImportSample_Action extends Vtiger_Action_Controller {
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
		if ($request->getModule() !== 'ProductsServices') {
			throw new AppException('Invalid module');
		}
		require_once 'modules/Vtiger/helpers/MkImportSample.php';
		$headers = array(
			'SKU',
			'Tên',
			'Đơn vị',
			'Nhóm',
			'Giá',
			'Giá < 1 triệu',
			'Giá từ 1 triệu',
			'Giá từ 3 triệu',
			'Giá từ 5 triệu',
			'Giá từ 7 triệu',
			'Giá Tuibao',
			'Giá Miutea',
			'Tồn kho',
		);
		$row1 = array('SKU001', 'Sản phẩm mẫu 1', 'Cái', 'Nhóm A', '100000', '100000', '95000', '90000', '85000', '80000', '70000', '75000', '10');
		$row2 = array('SKU002', 'Sản phẩm mẫu 2', 'Hộp', 'Nhóm B', '50000', '50000', '48000', '45000', '42000', '40000', '35000', '38000', '5');
		Vtiger_MkImportSample_Helper::streamCsv(
			'ProductsServices_Import_Sample.csv',
			$headers,
			array($row1, $row2)
		);
	}
}
