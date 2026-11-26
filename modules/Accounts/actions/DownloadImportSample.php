<?php
/*+***********************************************************************************
 * Accounts (Tổ chức) import sample — BA template (Customer Code + Organization Name).
 *************************************************************************************/

class Accounts_DownloadImportSample_Action extends Vtiger_Action_Controller {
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
		if ($request->getModule() !== 'Accounts') {
			throw new AppException('Invalid module');
		}
		require_once 'modules/Vtiger/helpers/MkImportSample.php';
		$headers = array(
			'Customer Code',
			'Organization Name',
			'Website',
			'Ticker Symbol',
			'Primary Phone',
			'Fax',
			'Member Of',
			'Industry',
			'Employees',
			'Annual Revenue',
			'Secondary Email',
			'Ownership',
			'Rating',
			'Type',
			'SIC Code',
			'Email Opt Out',
			'Assigned To',
			'Utility Owner',
			'Created Time',
			'Modified Time',
			'Modified By',
			'Source',
			'Company Code',
			'Description',
			'Billing Address',
			'Shipping Address',
		);

		$row1 = array(
			'13',
			'CÔNG TY TNHH GIẢI PHÁP VÀ DỊCH VỤ SSPACE',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'sspace',
			'',
			'123 Đường ABC, Quận 1, TP.HCM',
			'',
		);

		Vtiger_MkImportSample_Helper::streamCsv(
			'Organizations_Import_Mau.csv',
			$headers,
			array($row1)
		);
	}
}
