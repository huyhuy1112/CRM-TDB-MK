<?php
/*+***********************************************************************************
 * Sửa mã khách cũ (auto-number KH0001…) thành mã chuẩn KL_/MIUTEA_.
 *
 * Dry-run:
 *   php -f modules/Contacts/scripts/FixLegacyCustomerCodes.php
 * Execute:
 *   php -f modules/Contacts/scripts/FixLegacyCustomerCodes.php -- --execute
 *************************************************************************************/

chdir(dirname(__DIR__, 3));

require_once 'vendor/autoload.php';
require_once 'config.php';

// CLI outside Docker: host "db" is not resolvable on Mac — use published port
if (isset($dbconfig) && is_array($dbconfig)) {
	$host = isset($dbconfig['db_server']) ? (string) $dbconfig['db_server'] : '';
	if ($host === 'db' || $host === 'mysql') {
		$dbconfig['db_server'] = '127.0.0.1';
		$dbconfig['db_port'] = ':3307';
		$dbconfig['db_hostname'] = '127.0.0.1:3307';
	}
}

include_once 'vtlib/Vtiger/Cron.php';
vimport('includes.runtime.EntryPoint');
require_once 'modules/Users/Users.php';
require_once 'modules/Contacts/helpers/CustomerCodeHelper.php';

global $current_user, $adb;
$current_user = Users::getActiveAdminUser();
$adb = PearDatabase::getInstance();

$execute = in_array('--execute', $argv, true);

echo "=== Fix legacy customer codes (KH0001 → KL_/MIUTEA_) ===\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n\n";

$res = $adb->pquery(
	"SELECT cd.contactid, cd.contact_no, cd.firstname, cd.lastname, cd.phone, cd.mobile
	 FROM vtiger_contactdetails cd
	 INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0
	 WHERE cd.contact_no IS NULL OR TRIM(cd.contact_no) = ''
	    OR UPPER(cd.contact_no) REGEXP '^KH[0-9]+$'
	 ORDER BY cd.contactid"
);

$fixed = 0;
$skipped = 0;
if ($res && $adb->num_rows($res) > 0) {
	for ($i = 0; $i < $adb->num_rows($res); $i++) {
		$contactId = (int) $adb->query_result($res, $i, 'contactid');
		$old = trim((string) $adb->query_result($res, $i, 'contact_no'));
		$firstName = trim(decode_html((string) $adb->query_result($res, $i, 'firstname')));
		$lastName = trim(decode_html((string) $adb->query_result($res, $i, 'lastname')));
		$phone = trim(decode_html((string) $adb->query_result($res, $i, 'phone')));
		$mobile = trim(decode_html((string) $adb->query_result($res, $i, 'mobile')));

		$displayName = $lastName !== '' ? $lastName : $firstName;
		if ($displayName === '') {
			echo "  skip #{$contactId} (không có tên)\n";
			$skipped++;
			continue;
		}
		$phoneForCode = $phone !== '' ? $phone : $mobile;
		$isMiutea = Contacts_CustomerCodeHelper::hasMiuteaTag($contactId);
		$new = MkCustomerCode::uniqueContactCode($displayName, $phoneForCode, $isMiutea, $contactId);

		if ($execute) {
			$adb->pquery(
				'UPDATE vtiger_contactdetails SET contact_no = ? WHERE contactid = ?',
				array($new, $contactId)
			);
		}
		echo "  #{$contactId}: '{$old}' → '{$new}'\n";
		$fixed++;
	}
}

echo "\n" . ($execute ? 'Đã cập nhật ' : 'Sẽ cập nhật ') . $fixed . ' mã khách';
echo $skipped > 0 ? " (bỏ qua {$skipped})\n" : "\n";
