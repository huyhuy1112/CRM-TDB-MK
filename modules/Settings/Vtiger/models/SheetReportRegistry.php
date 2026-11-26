<?php
/*+***********************************************************************************
 * Danh mục báo cáo có thể xuất ra Google Sheets.
 *
 * SINGLE SOURCE OF TRUTH: muốn thêm báo cáo mới chỉ cần thêm 1 mảc ở đây
 * + 1 handler class. UI (Cài đặt khác → Báo cáo Google Sheet) tự hiện.
 *
 * @date 2026-11-19
 *************************************************************************************/

class Settings_Vtiger_SheetReportRegistry_Model {

	/**
	 * @return array<int,array>
	 */
	public static function catalog() {
		return array(
			array(
				'code' => 'warehouse_stock',
				'label' => 'Báo cáo tồn kho (Xuất – Nhập – Tồn)',
				'desc' => 'Đẩy bảng tồn kho của từng kho lên tab riêng trong Google Sheet. '
					. 'Nhập / Xuất lấy realtime từ phiếu nhập & phiếu xuất (bán, nội bộ, chuyển kho, huỷ).',
				'module' => 'Warehouse',
				'icon' => 'fa-archive',
				'tab_pattern' => 'TonKho_{NAME}',
				'handler' => 'Warehouse_StockSheetExport_Helper',
				'status' => 'ready',
			),
			array(
				'code' => 'sales_by_product',
				'label' => 'Báo cáo bán hàng theo hàng hoá',
				'desc' => 'Doanh thu theo từng mã hàng: SL bán, giá trị niêm yết, doanh thu, chênh lệch. '
					. 'Kèm chi tiết từng hoá đơn (mã hoá đơn, chi nhánh, nhân viên, khách hàng).',
				'module' => 'Reports',
				'icon' => 'fa-cubes',
				'tab_pattern' => 'BCBH_HangHoa',
				'handler' => 'Reports_SalesByProduct_Helper',
				'status' => 'ready',
			),
			array(
				'code' => 'sales_by_customer',
				'label' => 'Báo cáo bán hàng theo khách hàng',
				'desc' => 'Tổng hợp doanh thu theo khách (SL đơn bán, giảm giá, doanh thu thuần) '
					. 'kèm chi tiết từng giao dịch (mã giao dịch, thời gian, nhân viên).',
				'module' => 'Reports',
				'icon' => 'fa-users',
				'tab_pattern' => 'BCBH_KhachHang',
				'handler' => 'Reports_SalesByCustomer_Helper',
				'status' => 'ready',
			),
			array(
				'code' => 'sales_daily',
				'label' => 'Báo cáo doanh thu theo ngày',
				'desc' => 'Doanh thu theo từng ngày: số hoá đơn, tổng tiền, giảm giá, doanh thu, '
					. 'số khách và số mã hàng bán ra.',
				'module' => 'Reports',
				'icon' => 'fa-calendar',
				'tab_pattern' => 'BCBH_Ngay',
				'handler' => 'Reports_SalesDaily_Helper',
				'status' => 'ready',
			),
			array(
				'code' => 'sales_by_staff',
				'label' => 'Báo cáo doanh thu theo nhân viên',
				'desc' => 'Doanh thu từng nhân viên theo ngày: số hoá đơn, doanh thu, số khách, '
					. 'số mã hàng. Dùng để tính KPI mỗi sale.',
				'module' => 'Reports',
				'icon' => 'fa-user-tag',
				'tab_pattern' => 'BCBH_NhanVien',
				'handler' => 'Reports_SalesByStaff_Helper',
				'status' => 'ready',
			),
			array(
				'code' => 'sales_by_warehouse',
				'label' => 'Báo cáo doanh thu theo kho xuất',
				'desc' => 'Theo dõi hàng xuất bán từng kho: SL bán, giá trị, doanh thu, '
					. 'kèm chi tiết từng mã hàng và phiếu xuất.',
				'module' => 'Reports',
				'icon' => 'fa-truck',
				'tab_pattern' => 'BCBH_Kho',
				'handler' => 'Reports_SalesByWarehouse_Helper',
				'status' => 'ready',
			),
			array(
				'code' => 'sales_by_product_group',
				'label' => 'Báo cáo doanh thu theo nhóm hàng',
				'desc' => 'Doanh thu theo nhóm hàng (CCDC, MAY, Trà, Thạch hạt...) theo ngày: '
					. 'SL bán, doanh thu, số mã hàng, số hoá đơn, số khách.',
				'module' => 'Reports',
				'icon' => 'fa-layer-group',
				'tab_pattern' => 'BCBH_NhomHang',
				'handler' => 'Reports_SalesByProductGroup_Helper',
				'status' => 'ready',
			),
			array(
				'code' => 'receivable_aging',
				'label' => 'Báo cáo công nợ khách hàng',
				'desc' => 'Danh sách hoá đơn còn nợ của từng khách: tổng tiền, đã thanh toán, '
					. 'còn nợ, số ngày trễ và nhóm tuổi nợ (1-30, 31-60, 61-90, trên 90 ngày).',
				'module' => 'Reports',
				'icon' => 'fa-money-bill-wave',
				'tab_pattern' => 'CongNoKhachHang',
				'handler' => 'Reports_ReceivableAging_Helper',
				'status' => 'ready',
			),
			array(
				'code' => 'sales_returns',
				'label' => 'Báo cáo hàng trả / phiếu huỷ',
				'desc' => 'Các phiếu xuất bị huỷ và các phiếu xuất huỷ nội bộ: '
					. 'mã phiếu, kho, mã hàng, SL, giá trị, lý do.',
				'module' => 'Reports',
				'icon' => 'fa-undo',
				'tab_pattern' => 'HangTra',
				'handler' => 'Reports_SalesReturns_Helper',
				'status' => 'ready',
			),
		);
	}

	/**
	 * @param string $code
	 * @return array|null
	 */
	public static function get($code) {
		$code = trim((string)$code);
		if ($code === '') {
			return null;
		}
		foreach (self::catalog() as $item) {
			if (isset($item['code']) && $item['code'] === $code) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Danh mục + cấu hình đã lưu, sẵn sàng render lên UI.
	 * @return array<int,array>
	 */
	public static function catalogWithConfig() {
		require_once 'modules/Settings/Vtiger/models/SheetReportConfig.php';
		$out = array();
		foreach (self::catalog() as $item) {
			$cfg = Settings_Vtiger_SheetReportConfig_Model::get($item['code']);
			$item['spreadsheet_id'] = $cfg['spreadsheet_id'];
			$item['tab_pattern_cfg'] = $cfg['tab_pattern'];
			$item['enabled'] = $cfg['enabled'];
			$item['last_push_at'] = $cfg['last_push_at'];
			$item['last_result'] = $cfg['last_result'];
			$item['last_error'] = $cfg['last_error'];
			$item['tab_pattern_effective'] = $cfg['tab_pattern'] !== ''
				? $cfg['tab_pattern']
				: $item['tab_pattern'];
			$item['configured'] = $cfg['spreadsheet_id'] !== '';
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * Service account đang dùng (để hiển thị hướng dẫn share quyền).
	 * @return array{email:string,configured:bool}
	 */
	public static function serviceAccountInfo() {
		$email = '';
		$configured = false;
		try {
			require_once 'modules/Leads/models/SheetImportService.php';
			$admin = Leads_SheetImportService::getSettingsForAdmin();
			$email = isset($admin['service_account_email']) ? (string)$admin['service_account_email'] : '';
			$configured = !empty($admin['service_account_configured']);
		} catch (Exception $e) {
			$email = '';
			$configured = false;
		}
		return array('email' => $email, 'configured' => $configured);
	}
}
