<?php
/*+***********************************************************************************
 * Zalo OA OAuth callback — clean path (no query string in redirect_uri).
 * Zalo returns -14003 Invalid redirect uri when callback is index.php?module=...&action=...
 *
 * Register on Zalo Developers exactly:
 *   https://{host}/zalo_oa_oauth_callback.php
 *
 * Zalo redirects here with: ?code=...&state=...&oa_id=...
 *************************************************************************************/

chdir(__DIR__);

function nk_zalo_oauth_goto($ok, $errMsg = '') {
	global $site_URL;
	$base = '';
	if (class_exists('NkApi_ZaloOa_Adapter')) {
		$base = NkApi_ZaloOa_Adapter::publicUrlBase();
	} else {
		$host = !empty($_SERVER['HTTP_HOST']) ? trim((string) $_SERVER['HTTP_HOST']) : '';
		$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
			|| (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
		if ($host !== '' && preg_match('/tdbsolution\.com/i', $host)) {
			$https = true;
		}
		$base = $host !== ''
			? (($https ? 'https' : 'http') . '://' . $host)
			: rtrim((string) (isset($site_URL) ? $site_URL : ''), '/');
	}
	$path = 'index.php?module=Vtiger&parent=Settings&view=Integrations';
	if ($ok) {
		$target = $path . '&zalo_oauth=1#code=zalo_oa';
	} else {
		$target = $path . '&zalo_oauth=0&zalo_err=' . rawurlencode((string) $errMsg) . '#code=zalo_oa';
	}
	$url = ($base !== '' ? $base . '/' : '/') . $target;
	header('Location: ' . $url, true, 302);
	exit;
}

try {
	if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
		throw new Exception('Thiếu vendor CRM.');
	}
	include_once __DIR__ . '/config.php';
	require_once __DIR__ . '/vendor/autoload.php';
	if (file_exists(__DIR__ . '/includes/runtime/Globals.php')) {
		require_once __DIR__ . '/includes/runtime/Globals.php';
	}
	include_once __DIR__ . '/include/Webservices/Relation.php';
	include_once __DIR__ . '/vtlib/Vtiger/Module.php';
	require_once __DIR__ . '/includes/http/Session.php';

	Vtiger_Session::init();

	$error = isset($_GET['error']) ? trim((string) $_GET['error']) : '';
	if ($error !== '') {
		$desc = isset($_GET['error_description']) ? trim((string) $_GET['error_description']) : '';
		throw new Exception($desc !== '' ? $desc : ('Zalo OAuth lỗi: ' . $error));
	}

	$code = isset($_GET['code']) ? trim((string) $_GET['code']) : '';
	$state = isset($_GET['state']) ? trim((string) $_GET['state']) : '';
	$oaId = isset($_GET['oa_id']) ? trim((string) $_GET['oa_id']) : '';
	if ($code === '') {
		throw new Exception('Thiếu authorization code từ Zalo.');
	}

	$userId = 0;
	try {
		if (!empty($_SESSION['authenticated_user_id'])) {
			global $application_unique_key;
			$appKey = function_exists('vglobal')
				? vglobal('application_unique_key')
				: (isset($application_unique_key) ? $application_unique_key : '');
			$sessionKey = isset($_SESSION['app_unique_key']) ? $_SESSION['app_unique_key'] : '';
			if ($appKey && $sessionKey && (string) $appKey === (string) $sessionKey) {
				$userId = (int) Vtiger_Session::get('AUTHUSERID', $_SESSION['authenticated_user_id']);
			}
		}
	} catch (Exception $e) {
		$userId = 0;
	} catch (Throwable $e) {
		$userId = 0;
	}

	require_once 'modules/Vtiger/helpers/NkApiConnection.php';
	/** @var NkApi_ZaloOa_Adapter $adapter */
	$adapter = NkApiConnection::adapter('zalo_oa');
	$adapter->completeOAuth($code, $state, $oaId, $userId);
	nk_zalo_oauth_goto(true);
} catch (Exception $e) {
	nk_zalo_oauth_goto(false, $e->getMessage());
} catch (Throwable $e) {
	nk_zalo_oauth_goto(false, $e->getMessage());
}
