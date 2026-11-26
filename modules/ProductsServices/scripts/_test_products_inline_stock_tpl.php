<?php
/* Render thử panel inline chi tiết hàng hoá (3 tab) + kiểm tra markup. */
chdir(dirname(__DIR__, 3));
ini_set('display_errors', '1');
error_reporting(E_ALL);
register_shutdown_function(function () {
	$e = error_get_last();
	if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) {
		echo "\n[FATAL] {$e['message']} @ {$e['file']}:{$e['line']}\n";
	}
});
require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig);
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');
require_once 'modules/Users/Users.php';
global $current_user, $adb;
$current_user = Users::getActiveAdminUser();
$adb = PearDatabase::getInstance();

$fail = 0;
function check($label, $cond, $extra = '') {
	global $fail;
	if ($cond) { echo "  [PASS] $label\n"; }
	else { $fail++; echo "  [FAIL] $label $extra\n"; }
}

require_once 'modules/ProductsServices/helpers/StockCardHelper.php';

// Chọn 1 hàng hoá có tồn
$rs = $adb->pquery("SELECT productid FROM vtiger_warehouse_stock WHERE productid > 0 GROUP BY productid ORDER BY SUM(quantity) DESC LIMIT 1", array());
$pid = (int)$adb->query_result($rs, 0, 'productid');
$rec = Vtiger_Record_Model::getInstanceById($pid, 'ProductsServices');
$name = trim(decode_html((string)$rec->get('productsservicesname')));
echo "== Render panel cho hàng hoá #$pid ($name)\n";

// Dựng viewer
$viewer = new Vtiger_Viewer();
$viewer->setTemplateDir(dirname(__DIR__, 3) . '/layouts/v7');
$compileDir = sys_get_temp_dir() . '/smarty_mk_pstock';
if (!is_dir($compileDir)) { mkdir($compileDir, 0777, true); }
$viewer->setCompileDir($compileDir);
$viewer->setCacheDir($compileDir . '_cache');

require_once 'modules/Vtiger/helpers/MkSalesInlineDetailHelper.php';
$moduleModel = Vtiger_Module_Model::getInstance('ProductsServices');
$infoFields = Vtiger_MkSalesInlineDetailHelper::buildFields($moduleModel, $rec, array(
	array('sku', 'SKU'),
	array('item_type', 'Loại'),
	array('price', 'Giá'),
	array('needs_qc', 'Cần QC'),
	array('unit', 'Đơn vị'),
));
Vtiger_MkSalesInlineDetailHelper::assignCommon($viewer, $rec, 'ProductsServices', 'INVENTORY', $infoFields, $name, '');
$viewer->assign('INLINE_HIDE_TAGS', true);
$viewer->assign('INLINE_SHOW_NEXT_ACTION', false);

$stockData = ProductsServices_StockCard_Helper::build($adb, $pid, $name);
$viewer->assign('PS_STOCK_CARD', $stockData['card']);
$viewer->assign('PS_STOCK_BY_WH', $stockData['by_warehouse']);
$viewer->assign('PS_STOCK_BY_WH_TOTAL', ProductsServices_StockCard_Helper::sumStockByWarehouse($stockData['by_warehouse']));

try {
	$html = $viewer->view('partials/MkSalesPosInlineDetail.tpl', 'Vtiger', true);
} catch (Exception $e) {
	echo "  [FAIL] Render lỗi: " . $e->getMessage() . "\n";
	exit(1);
} catch (Error $e) {
	echo "  [FAIL] Render lỗi: " . $e->getMessage() . "\n";
	exit(1);
}
check('Render thành công (không fatal)', is_string($html) && strlen($html) > 100);

echo "\n-- Kiểm tra tab --\n";
check('Có 3 tab', substr_count($html, 'data-mk-tab=') === 3, 'count=' . substr_count($html, 'data-mk-tab='));
check('Tab "Thông tin chung"', strpos($html, 'data-mk-tab="general"') !== false && strpos($html, 'Thông tin chung') !== false);
check('Tab "Thẻ kho"', strpos($html, 'data-mk-tab="stockcard"') !== false && strpos($html, 'Thẻ kho') !== false);
check('Tab "Tồn kho"', strpos($html, 'data-mk-tab="stockbywh"') !== false && strpos($html, '>Tồn kho<') !== false);
check('3 panel tương ứng', substr_count($html, 'data-mk-panel=') === 3, 'count=' . substr_count($html, 'data-mk-panel='));
check('Panel general', strpos($html, 'data-mk-panel="general"') !== false);
check('Panel stockcard', strpos($html, 'data-mk-panel="stockcard"') !== false);
check('Panel stockbywh', strpos($html, 'data-mk-panel="stockbywh"') !== false);

echo "\n-- Kiểm tra bảng thẻ kho --\n";
check('Có bảng thẻ kho', strpos($html, 'mk-ps-stockcard-table') !== false);
foreach (array('Chứng từ', 'Thời gian', 'Loại giao dịch', 'Số lượng', 'Tồn cuối', 'Khách hàng / Đối tác') as $col) {
	check('  Cột "' . $col . '"', strpos($html, $col) !== false);
}
check('Có bảng tồn kho theo kho', strpos($html, 'mk-ps-stockwh-table') !== false);
check('  Cột "Kho"', strpos($html, '<th>Kho</th>') !== false);
check('  Cột "Tồn hiện tại"', strpos($html, 'Tồn hiện tại') !== false);
check('  Cột "Vị trí lưu kho"', strpos($html, 'Vị trí lưu kho') !== false);
check('  Cột "Giá vốn"', strpos($html, 'Giá vốn') !== false);
// Thứ tự cột trong bảng tồn kho: Kho → Tồn hiện tại → Giá vốn → Vị trí lưu kho
$posKho = strpos($html, '<th>Kho</th>');
$posTonHienTai = strpos($html, '<th class="is-num">Tồn hiện tại</th>');
$posGiaVon = strpos($html, '<th class="is-num">Giá vốn</th>');
$posViTri = strpos($html, '<th>Vị trí lưu kho</th>');
check('  Thứ tự cột: Kho', $posKho !== false);
check('  Thứ tự cột: Tồn hiện tại', $posTonHienTai !== false);
check('  Thứ tự cột: Giá vốn', $posGiaVon !== false);
check('  Thứ tự cột: Vị trí lưu kho', $posViTri !== false);
check('  Giá vốn nằm ngay sau Tồn hiện tại (được đưa lại gần)', $posTonHienTai !== false && $posGiaVon !== false && $posTonHienTai < $posGiaVon);
check('  Giá vốn nằm trước Vị trí lưu kho', $posGiaVon !== false && $posViTri !== false && $posGiaVon < $posViTri);
check('  Ô giá vốn dùng pill', strpos($html, 'mk-ps-stock-table__cost') !== false);
check('  Bọc trong card "Tồn theo kho"', strpos($html, 'mk-ps-stock-card') !== false);
check('  Có header tổng tồn', strpos($html, 'mk-ps-stock-card__total') !== false);
check('  Tổng tồn đúng số liệu', strpos($html, ProductsServices_StockCard_Helper::sumStockByWarehouse($stockData['by_warehouse'])['stock_label']) !== false);
check('  Cột kho có mã kho', strpos($html, 'mk-ps-stock-table__wh-code') !== false);

echo "\n-- Kiểm tra nội dung thẻ kho render đúng --\n";
$rows = $stockData['card']['rows'];
check('Số dòng thẻ kho khớp dữ liệu', substr_count($html, '<tr class="') >= count($rows), 'rows=' . count($rows));
if (!empty($rows)) {
	$first = $rows[0];
	check('  Dòng đầu có mã chứng từ "' . $first['doc'] . '"', strpos($html, htmlspecialchars($first['doc'], ENT_QUOTES)) !== false);
	$lastBal = $rows[count($rows) - 1]['balance_label'];
	check('  Số dư cuối "' . $lastBal . '" xuất hiện', strpos($html, htmlspecialchars($lastBal, ENT_QUOTES)) !== false);
}

echo "\n-- Không rò rỉ sang module khác --\n";
// Render lại với MODULE = Accounts để chắc chắn không có 3 tab
$viewer2 = new Vtiger_Viewer();
$viewer2->setTemplateDir(dirname(__DIR__, 3) . '/layouts/v7');
$viewer2->setCompileDir($compileDir . '2');
$viewer2->setCacheDir($compileDir . '2_cache');
$acct = Vtiger_Record_Model::getInstanceById(1, 'Accounts');
if ($acct) {
	$af = Vtiger_MkSalesInlineDetailHelper::buildFields($moduleModel, $rec, array(array('sku', 'SKU')));
	Vtiger_MkSalesInlineDetailHelper::assignCommon($viewer2, $acct, 'Accounts', 'SALES', array(), 'Test Acc', '');
	$html2 = $viewer2->view('partials/MkSalesPosInlineDetail.tpl', 'Vtiger', true);
	check('Module khác không có data-mk-tab', strpos($html2, 'data-mk-tab=') === false);
	check('Module khác không có bảng thẻ kho', strpos($html2, 'mk-ps-stockcard-table') === false);
	check('Module khác vẫn có tab "Thông tin"', strpos($html2, '>Thông tin</button>') !== false);
} else {
	echo "  (bỏ qua — không có bản ghi Accounts)\n";
}

echo "\n=== " . ($fail === 0 ? "ALL PASS" : "FAILED: $fail") . " ===\n";
exit($fail === 0 ? 0 : 1);
