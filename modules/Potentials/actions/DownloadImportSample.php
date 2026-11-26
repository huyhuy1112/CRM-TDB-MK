<?php
/*+***********************************************************************************
 * Potentials (Orders) import sample — BA template (Khách hàng + Thứ tự dự án + Project).
 *************************************************************************************/

class Potentials_DownloadImportSample_Action extends Vtiger_Action_Controller {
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
		if ($request->getModule() !== 'Potentials') {
			throw new AppException('Invalid module');
		}
		require_once 'modules/Vtiger/helpers/MkImportSample.php';
		$headers = array(
			'Khách hàng',
			'Thứ tự dự án',
			'Project Name',
			'Project Code',
			'Description',
			'Opportunity Name',
			'Opportunity No',
			'Organization Name',
			'Contact Name',
			'Amount',
			'Type',
			'Model',
			'Close Date',
			'Source',
			'Next Step',
			'Assigned To',
			'Sales Stage',
			'Campaign Source',
			'Probability',
			'Modified Time',
			'Created Time',
			'Modified By',
			'Created By',
			'Source',
			'Order Category',
		);

		$row1 = array(
			'13',
			'01',
			'Triển khai ERP',
			'',
			'',
			'',
			'',
			'CÔNG TY TNHH GIẢI PHÁP VÀ DỊCH VỤ SSPACE',
			'Xuân Phúc',
			'',
			'',
			'',
			'',
			'',
			'',
			'Prospecting',
			'',
			'',
			'',
			'',
			'',
			'',
			'',
			'Project',
		);

		Vtiger_MkImportSample_Helper::streamCsv(
			'Opportunities_Import_Mau.csv',
			$headers,
			array($row1)
		);
	}
}
