<?php
/*+***********************************************************************************
 * Script cài đặt / đăng ký cron nhắc thu tiền cho SalesOrder.
 *
 * Chạy:  php modules/SalesOrder/scripts/InstallPaymentDueCron.php
 *  - Tạo cột vtiger_salesorder.mk_due_date + field Vtiger (uitype 23).
 *  - Tạo bảng theo dõi chống spam vtiger_mk_so_due_reminder.
 *  - Đăng ký cron task "SalesOrderPaymentDueReminder" (1 ngày / 86400s).
 *************************************************************************************/

chdir(dirname(__DIR__, 3)); // modules/SalesOrder/scripts -> vtiger root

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

// Local (không chạy trong docker network) -> trỏ về port MySQL publish.
if (isset($dbconfig) && is_array($dbconfig)) {
	$host = isset($dbconfig['db_server']) ? (string) $dbconfig['db_server'] : '';
	if ($host === 'db' || $host === 'mysql') {
		$dbconfig['db_server'] = '127.0.0.1';
		$dbconfig['db_port'] = ':3307';
		$dbconfig['db_hostname'] = '127.0.0.1:3307';
	}
}

require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');
require_once 'modules/Users/Users.php';

global $current_user, $adb, $VTIGER_BULK_SAVE_MODE;
$current_user = Users::getActiveAdminUser();
$adb = PearDatabase::getInstance();

require_once 'modules/SalesOrder/helpers/DueDateField.php';
require_once 'modules/SalesOrder/helpers/PaymentDueService.php';

$fieldName = SalesOrder_DueDateField_Helper::ensure();
echo 'Field: ' . $fieldName . ' — column exists: ' . (SalesOrder_DueDateField_Helper::columnExists() ? 'yes' : 'no') . "\n";

SalesOrder_PaymentDueService::ensureSchema();
echo 'Table ' . SalesOrder_PaymentDueService::REMINDER_TABLE . ": ok\n";

require_once 'vtlib/Vtiger/Cron.php';
$cronName = 'SalesOrderPaymentDueReminder';
$handler = 'cron/modules/SalesOrder/PaymentDueReminder.service';
$desc = 'SalesOrder — Nhắc thu tiền (đơn đến hạn / quá hạn, còn lại > 0)';
$existing = Vtiger_Cron::getInstance($cronName);
if ($existing) {
	echo 'Cron "' . $cronName . '" đã tồn tại (id=' . $existing->getId() . '), status=' . $existing->getStatus() . "\n";
} else {
	Vtiger_Cron::register($cronName, $handler, 86400, 'SalesOrder', 1, 0, $desc);
	echo 'Cron "' . $cronName . '" đã đăng ký.' . "\n";
}

echo "DONE\n";
