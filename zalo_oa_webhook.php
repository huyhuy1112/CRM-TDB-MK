<?php
/*+***********************************************************************************
 * Public Zalo OA webhook (always HTTP 200).
 * Zalo Developers "Kiểm tra" only accepts HTTP 200 — keep this entry thin so
 * CSRF / site_URL redirect / session bootstrap cannot turn a ping into 500.
 *
 * URL: https://{host}/zalo_oa_webhook.php
 *************************************************************************************/

http_response_code(200);
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function nk_zalo_wh_emit(array $data) {
	echo json_encode($data);
	exit;
}

$raw = '';
try {
	$raw = file_get_contents('php://input');
} catch (Exception $e) {
	$raw = '';
} catch (Throwable $e) {
	$raw = '';
}
if (!is_string($raw)) {
	$raw = '';
}

$payload = array();
if (trim($raw) !== '') {
	$decoded = json_decode($raw, true);
	if (is_array($decoded)) {
		$payload = $decoded;
	}
}
if (empty($payload) && !empty($_POST) && is_array($_POST)) {
	$payload = $_POST;
}
foreach (array('module', 'action', 'parent', 'view', 'mode') as $k) {
	if (isset($payload[$k])) {
		unset($payload[$k]);
	}
}

// Empty / verify ping — answer before loading CRM.
$hasEvent = false;
if (!empty($payload)) {
	foreach (array('event_name', 'event', 'eventName', 'sender', 'message', 'follower', 'user_id', 'uid', 'recipient') as $k) {
		if (array_key_exists($k, $payload) && $payload[$k] !== '' && $payload[$k] !== null) {
			$hasEvent = true;
			break;
		}
	}
}
if (!$hasEvent) {
	nk_zalo_wh_emit(array('ok' => true, 'ping' => true));
}

try {
	if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
		nk_zalo_wh_emit(array('ok' => true, 'ingested' => false, 'error' => 'missing_vendor'));
	}
	include_once __DIR__ . '/config.php';
	require_once __DIR__ . '/vendor/autoload.php';
	include_once __DIR__ . '/include/Webservices/Relation.php';
	include_once __DIR__ . '/vtlib/Vtiger/Module.php';
	require_once __DIR__ . '/modules/Leads/models/ZaloOaLeadIngestService.php';

	$result = Leads_ZaloOaLeadIngestService::ingestWebhook($payload);
	if (!is_array($result)) {
		$result = array();
	}
	nk_zalo_wh_emit(array('ok' => true) + $result);
} catch (Exception $e) {
	@error_log('Zalo OA webhook: ' . $e->getMessage());
	nk_zalo_wh_emit(array('ok' => true, 'ingested' => false, 'error' => $e->getMessage()));
} catch (Throwable $e) {
	@error_log('Zalo OA webhook: ' . $e->getMessage());
	nk_zalo_wh_emit(array('ok' => true, 'ingested' => false, 'error' => $e->getMessage()));
}
