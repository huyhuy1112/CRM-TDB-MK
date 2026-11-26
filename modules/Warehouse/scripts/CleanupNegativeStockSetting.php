<?php
/**
 * Dọn cấu hình "cho phép tồn kho âm" cũ + báo cáo tồn âm.
 *
 * Chạy: php modules/Warehouse/scripts/CleanupNegativeStockSetting.php
 *
 * - Xoá row cấu hình wh_allow_negative_stock (đã bỏ toggle, kho chặn cứng).
 * - Liệt kê các dòng tồn đang âm để nhập kho bù trước khi deploy.
 */

require_once __DIR__ . '/../../../config.inc.php';
require_once 'include/utils/PearDatabase.php';
require_once 'modules/Warehouse/helpers/SettingsHelper.php';

$db = PearDatabase::getInstance();

Warehouse_Settings_Helper::ensureTable($db);

echo "== 1. Xoá cấu hình cũ ==\n";
$db->pquery('DELETE FROM vtiger_wh_settings WHERE setting_key = ?', array('wh_allow_negative_stock'));
echo "Đã xoá wh_allow_negative_stock.\n";

echo "\n== 2. Các dòng tồn đang âm (cần nhập kho bù) ==\n";
$rs = $db->pquery(
	'SELECT stockid, warehouse_name, productid, product_name, product_key, quantity, shrinkage_qty
	 FROM vtiger_warehouse_stock
	 WHERE (quantity - COALESCE(shrinkage_qty, 0)) < 0
	 ORDER BY warehouse_name, product_name'
);
$count = 0;
if ($rs && $db->num_rows($rs) > 0) {
	while ($row = $db->fetchByAssoc($rs)) {
		$count++;
		printf(
			"- [%s] %s (pid=%s, key=%s) tồn = %s\n",
			$row['warehouse_name'],
			$row['product_name'],
			$row['productid'],
			$row['product_key'],
			(float) $row['quantity'] - (float) $row['shrinkage_qty']
		);
	}
}
if ($count === 0) {
	echo "(không có dòng tồn âm — sẵn sàng deploy)\n";
} else {
	printf("Tổng: %d dòng tồn âm. Cần nhập kho bù trước khi các phiếu này được xuất lại.\n", $count);
}

echo "\n== 3. Thiết lập hiện tại ==\n";
$rs = $db->pquery('SELECT setting_key, setting_value FROM vtiger_wh_settings ORDER BY setting_key');
while ($rs && ($row = $db->fetchByAssoc($rs))) {
	printf("- %s = %s\n", $row['setting_key'], $row['setting_value']);
}
