<?php
/*+***********************************************************************************
 * Xuất Excel cho 4 báo cáo CRM mới (BC1–BC4).
 *************************************************************************************/

require_once 'modules/Reports/models/CrmReportData.php';
require_once 'modules/Reports/models/Bc1AovService.php';
require_once 'modules/Reports/models/Bc2RepurchaseService.php';
require_once 'modules/Reports/models/Bc3CasesService.php';
require_once 'modules/Reports/models/Bc4ResponseService.php';

class Reports_CrmReportExport_Action extends Vtiger_Action_Controller {

	public function checkPermission(Vtiger_Request $request) {
		if (!Users_Privileges_Model::isPermitted('Reports', 'DetailView')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
		}
	}

	public function process(Vtiger_Request $request) {
		@ini_set('display_errors', '0');
		@ini_set('zlib.output_compression', '0');

		$report = strtolower(trim((string)$request->get('report')));
		$filters = Reports_CrmReportData_Model::applyPeriod(array(
			'date_from' => (string)$request->get('date_from'),
			'date_to' => (string)$request->get('date_to'),
			'report_period' => (string)$request->get('report_period'),
			'owner_id' => (int)$request->get('owner_id'),
			'board' => (string)$request->get('board'),
		));

		switch ($report) {
			case 'bc1':
				$this->exportBc1(Reports_Bc1AovService_Model::build($filters));
				break;
			case 'bc2':
				$this->exportBc2(Reports_Bc2RepurchaseService_Model::build($filters));
				break;
			case 'bc3':
				$this->exportBc3(Reports_Bc3CasesService_Model::build($filters));
				break;
			case 'bc4':
				$this->exportBc4(Reports_Bc4ResponseService_Model::build($filters));
				break;
			default:
				throw new AppException('Không xác định được báo cáo cần xuất.');
		}
	}

	protected function sheet() {
		require_once 'libraries/PHPExcel/PHPExcel.php';
		$objPHPExcel = new PHPExcel();
		$objPHPExcel->getProperties()->setCreator('TDB CRM');
		$objPHPExcel->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
		$sheet = $objPHPExcel->setActiveSheetIndex(0);
		$sheet->setTitle('Bao cao');
		return array($objPHPExcel, $sheet);
	}

	protected function writeTable($sheet, &$row, $title, array $headers, array $rows) {
		$lastCol = PHPExcel_Cell::stringFromColumnIndex(count($headers) - 1);
		$sheet->mergeCells('A' . $row . ':' . $lastCol . $row);
		$sheet->setCellValue('A' . $row, $title);
		$sheet->getStyle('A' . $row . ':' . $lastCol . $row)->applyFromArray(array(
			'font' => array('bold' => true, 'size' => 12, 'color' => array('rgb' => '0B3FB0')),
			'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => 'ECFDF3')),
		));
		$row++;
		$col = 0;
		foreach ($headers as $header) {
			$sheet->setCellValueByColumnAndRow($col, $row, $header);
			$col++;
		}
		$sheet->getStyle('A' . $row . ':' . $lastCol . $row)->applyFromArray(array(
			'font' => array('bold' => true, 'size' => 10, 'color' => array('rgb' => 'FFFFFF')),
			'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => '0B3FB0')),
			'alignment' => array('horizontal' => 'CENTER', 'wrap' => true),
			'borders' => array('allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN, 'color' => array('rgb' => 'CBD5E1'))),
		));
		$row++;
		foreach ($rows as $item) {
			$col = 0;
			foreach ($item as $cell) {
				$sheet->setCellValueByColumnAndRow($col, $row, $cell);
				$col++;
			}
			$row++;
		}
		$row++;
	}

	protected function send($objPHPExcel, $filename) {
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}
		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Pragma: public');
		header('Cache-Control: max-age=0, must-revalidate');
		$objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
		$objWriter->save('php://output');
		exit;
	}

	protected function widths($sheet, array $widths) {
		foreach ($widths as $col => $width) {
			$sheet->getColumnDimension($col)->setWidth($width);
		}
	}

	protected function exportBc1(array $payload) {
		list($objPHPExcel, $sheet) = $this->sheet();
		$row = 1;
		$sheet->mergeCells('A1:F1');
		$sheet->setCellValue('A1', 'BC1 · GIÁ TRỊ ĐƠN HÀNG TRUNG BÌNH MỖI SALE');
		$sheet->getStyle('A1:F1')->applyFromArray(array(
			'font' => array('bold' => true, 'size' => 14, 'color' => array('rgb' => 'FFFFFF')),
			'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => '0F62FE')),
		));
		$row = 2;
		$sheet->setCellValue('A2', 'Từ ngày');
		$sheet->setCellValue('B2', $payload['date_from'] ?: 'Toàn bộ');
		$sheet->setCellValue('C2', 'Đến ngày');
		$sheet->setCellValue('D2', $payload['date_to'] ?: 'Toàn bộ');
		$row = 4;

		$labels = array('course' => 'KHÓA HỌC', 'ingredient' => 'NGUYÊN LIỆU', 'franchise' => 'NHƯỢNG QUYỀN');
		foreach (array('course', 'ingredient', 'franchise') as $key) {
			$g = isset($payload['groups'][$key]) ? $payload['groups'][$key] : array();
			$this->writeTable($sheet, $row, $labels[$key] . ' — Tổng: ' . $g['total_amount'] . ' | Số đơn: ' . $g['total_orders'] . ' | AOV: ' . $g['aov'], array(
				'Nhân viên', 'Giá trị đơn TB', 'Số đơn', 'Số khách', 'Tổng giá trị',
			), array_map(function ($r) {
				return array($r['name'], $r['aov'], $r['orders'], $r['customers'], $r['amount']);
			}, $g['sales']));
			$this->writeTable($sheet, $row, $labels[$key] . ' — TOP 100 KHÁCH HÀNG', array(
				'Mã KH', 'Khách hàng', 'Tổng giá trị', 'Số đơn', 'Giá trị đơn TB',
			), array_map(function ($r) {
				return array($r['code'], $r['name'], $r['amount'], $r['orders'], $r['aov']);
			}, $g['customers']));
		}

		$this->widths($sheet, array('A' => 34, 'B' => 20, 'C' => 14, 'D' => 16, 'E' => 20, 'F' => 18));
		$this->send($objPHPExcel, 'bc1_aov_' . date('Ymd_His') . '.xlsx');
	}

	protected function exportBc2(array $payload) {
		list($objPHPExcel, $sheet) = $this->sheet();
		$row = 1;
		$sheet->mergeCells('A1:F1');
		$sheet->setCellValue('A1', 'BC2 · TỶ LỆ TÁI MUA HÀNG (NGUYÊN LIỆU)');
		$sheet->getStyle('A1:F1')->applyFromArray(array(
			'font' => array('bold' => true, 'size' => 14, 'color' => array('rgb' => 'FFFFFF')),
			'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => '0F62FE')),
		));
		$row = 2;
		$s = $payload['summary'];
		$sheet->setCellValue('A2', 'Khách từng mua (mẫu số)');
		$sheet->setCellValue('B2', $s['customers']);
		$sheet->setCellValue('C2', 'Khách mua lại (tử số)');
		$sheet->setCellValue('D2', $s['repurchased']);
		$sheet->setCellValue('E2', 'Tỷ lệ tái mua');
		$sheet->setCellValue('F2', $s['rate'] . '%');
		$row = 4;

		$stm = $payload['study_to_material'];
		$this->writeTable($sheet, $row, 'HỌC VIÊN HỌC XONG → MUA NGUYÊN LIỆU', array(
			'Học viên hoàn thành', 'Đã mua nguyên liệu', 'Tỷ lệ', 'Giá trị đơn TB nhóm học viên',
		), array(array($stm['students'], $stm['converted'], $stm['rate'] . '%', $stm['aov'])));

		$stale = $payload['stale'];
		foreach (array(30, 45, 60) as $days) {
			$rows = array();
			foreach ($stale[$days] as $row2) {
				$rows[] = array($row2['code'], $row2['name'], $row2['last_order_date'], $row2['days_since'], $row2['orders'], $row2['amount']);
			}
			$this->writeTable($sheet, $row, 'KHÁCH CHƯA MUA ≥ ' . $days . ' NGÀY', array(
				'Mã KH', 'Khách hàng', 'Ngày mua gần nhất', 'Số ngày', 'Số đơn', 'Tổng giá trị',
			), $rows);
		}

		$this->widths($sheet, array('A' => 20, 'B' => 34, 'C' => 20, 'D' => 12, 'E' => 12, 'F' => 18));
		$this->send($objPHPExcel, 'bc2_repurchase_' . date('Ymd_His') . '.xlsx');
	}

	protected function exportBc3(array $payload) {
		list($objPHPExcel, $sheet) = $this->sheet();
		$row = 1;
		$sheet->mergeCells('A1:G1');
		$sheet->setCellValue('A1', 'BC3 · CẢNH BÁO / VIỆC CHƯA XỬ LÝ (NoticeCenter)');
		$sheet->getStyle('A1:G1')->applyFromArray(array(
			'font' => array('bold' => true, 'size' => 14, 'color' => array('rgb' => 'FFFFFF')),
			'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => '0F62FE')),
		));
		$row = 3;
		if (!empty($payload['period_label']) || !empty($payload['date_from'])) {
			$sheet->setCellValue('A2', 'Kỳ');
			$sheet->setCellValue('B2', !empty($payload['period_label'])
				? $payload['period_label']
				: (($payload['date_from'] ?: '—') . ' → ' . ($payload['date_to'] ?: '—')));
			$row = 4;
		}
		foreach ($payload['boards'] as $key => $board) {
			$rows = array();
			foreach ($board['rows'] as $r) {
				$rows[] = array(
					$r['code'], $r['subject'], $r['status'], $r['priority'],
					$r['owner_name'] ?: implode(', ', isset($r['assignees']) ? $r['assignees'] : array()),
					$r['created_at'], $r['overdue_minutes'],
				);
			}
			$this->writeTable($sheet, $row, strtoupper($board['title']), array(
				'Mã thông báo', 'Tiêu đề', 'Trạng thái', 'Mức độ', 'Phụ trách', 'Ngày tạo', 'Quá hạn (phút)',
			), $rows);
		}
		$this->widths($sheet, array('A' => 20, 'B' => 40, 'C' => 14, 'D' => 12, 'E' => 22, 'F' => 20, 'G' => 16));
		$this->send($objPHPExcel, 'bc3_notices_' . date('Ymd_His') . '.xlsx');
	}

	protected function exportBc4(array $payload) {
		list($objPHPExcel, $sheet) = $this->sheet();
		$row = 1;
		$sheet->mergeCells('A1:F1');
		$sheet->setCellValue('A1', 'BC4 · THỜI GIAN PHẢN HỒI CẢNH BÁO (NoticeCenter)');
		$sheet->getStyle('A1:F1')->applyFromArray(array(
			'font' => array('bold' => true, 'size' => 14, 'color' => array('rgb' => 'FFFFFF')),
			'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => '0F62FE')),
		));
		$row = 2;
		$s = $payload['summary'];
		$sheet->setCellValue('A2', 'Thông báo đã phản hồi');
		$sheet->setCellValue('B2', $s['responded']);
		$sheet->setCellValue('C2', 'TG phản hồi TB (phút)');
		$sheet->setCellValue('D2', $s['avg_minutes']);
		$sheet->setCellValue('E2', 'Quá hạn');
		$sheet->setCellValue('F2', $s['late']);
		if (!empty($payload['period_label']) || !empty($payload['date_from'])) {
			$sheet->setCellValue('A3', 'Kỳ');
			$sheet->setCellValue('B3', !empty($payload['period_label'])
				? $payload['period_label']
				: (($payload['date_from'] ?: '—') . ' → ' . ($payload['date_to'] ?: '—')));
			$row = 5;
		} else {
			$row = 4;
		}

		$this->writeTable($sheet, $row, 'PHÂN BỐ THỜI GIAN PHẢN HỒI', array(
			'Khoảng thời gian', 'Số thông báo', 'Tỷ lệ',
		), array_map(function ($r) {
			return array($r['label'], $r['count'], $r['percent'] . '%');
		}, $payload['buckets']));

		$this->writeTable($sheet, $row, 'XẾP HẠNG NHÂN VIÊN', array(
			'Nhân viên', 'Số thông báo', 'TG phản hồi TB (phút)', 'Quá hạn',
		), array_map(function ($r) {
			return array($r['name'], $r['count'], $r['avg_minutes'], $r['late']);
		}, $payload['staff']));

		$this->writeTable($sheet, $row, 'CHI TIẾT TỪNG THÔNG BÁO', array(
			'Mã', 'Tiêu đề', 'Ngày tạo', 'Phản hồi lúc', 'TG phản hồi (phút)', 'Quá hạn',
		), array_map(function ($r) {
			return array($r['code'], $r['subject'], $r['created_at'], $r['first_response_at'], $r['minutes'], $r['is_late'] ? 'Có' : 'Không');
		}, $payload['rows']));

		$this->widths($sheet, array('A' => 20, 'B' => 40, 'C' => 20, 'D' => 20, 'E' => 20, 'F' => 12));
		$this->send($objPHPExcel, 'bc4_notice_response_' . date('Ymd_His') . '.xlsx');
	}
}
