<?php
/* Kiểm tra các module khác dùng chung MkSalesPosInlineDetail.tpl vẫn render OK. */
chdir(dirname(__DIR__, 3));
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
function check($l, $c, $x = '') { global $fail; if ($c) { echo "  [PASS] $l\n"; } else { $fail++; echo "  [FAIL] $l $x\n"; } }

$root = dirname(__DIR__, 3);
$viewer = new Vtiger_Viewer();
$viewer->setTemplateDir($root . '/layouts/v7');
$cd = sys_get_temp_dir() . '/smarty_mk_othermod';
if (!is_dir($cd)) { mkdir($cd, 0777, true); }
$viewer->setCompileDir($cd);
$viewer->setCacheDir($cd . '_cache');
require_once 'modules/Vtiger/helpers/MkSalesInlineDetailHelper.php';

$cases = array(
	array('Leads', 1),
	array('Contacts', 1),
	array('Potentials', 1),
	array('ServiceContracts', 1),
	array('Accounts', 1),
	array('ProductsServices', 4619),
);
foreach ($cases as $c) {
	list($mod, $id) = $c;
	try {
		$rec = Vtiger_Record_Model::getInstanceById($id, $mod);
		if (!$rec) { echo "  [SKIP] $mod #$id không tồn tại\n"; continue; }
		$mm = Vtiger_Module_Model::getInstance($mod);
		$fields = Vtiger_MkSalesInlineDetailHelper::buildFields($mm, $rec, array(array('description','D')));
		$viewer->assign('RECORD', $rec);
		$viewer->assign('MODULE', $mod);
		$viewer->assign('USER_MODEL', Users_Record_Model::getCurrentUserModel());
		$viewer->assign('INLINE_TITLE', 'Test');
		$viewer->assign('INLINE_SUBTITLE', '');
		$viewer->assign('INLINE_NOTES', '');
		$viewer->assign('INLINE_EDIT_URL', '#');
		$viewer->assign('INLINE_DETAIL_URL', '#');
		$viewer->assign('INLINE_INFO_FIELDS', $fields);
		$viewer->assign('INLINE_ASSIGNED_USERS', array());
		$viewer->assign('INLINE_TAGS', array());
		$viewer->assign('INLINE_HIDE_TAGS', true);
		$viewer->assign('INLINE_SHOW_NEXT_ACTION', false);
		$viewer->assign('PS_STOCK_CARD', array('rows'=>array(),'opening'=>0.0,'live_stock'=>0.0,'total_in'=>0.0,'total_out'=>0.0));
		$viewer->assign('PS_STOCK_BY_WH', array());
		$html = $viewer->view('partials/MkSalesPosInlineDetail.tpl', 'Vtiger', true);
		check("$mod render OK", is_string($html) && strlen($html) > 100, 'len=' . strlen((string)$html));
		if ($mod === 'ProductsServices') {
			check('  ProductsServices có 3 tab', substr_count($html, 'data-mk-tab=') === 3);
		} else {
			check('  ' . $mod . ' không có data-mk-tab', strpos($html, 'data-mk-tab=') === false);
			check('  ' . $mod . ' vẫn có action bar', strpos($html, 'mk-so-inline-detail__actions') !== false);
		}
	} catch (Exception $e) {
		check("$mod không lỗi", false, $e->getMessage());
	} catch (Error $e) {
		check("$mod không lỗi", false, $e->getMessage());
	}
}
echo "\n=== " . ($fail === 0 ? 'ALL PASS' : "FAILED: $fail") . " ===\n";
exit($fail === 0 ? 0 : 1);
