<?php
/*+***********************************************************************************
 * Public webhook endpoint for Zalo OA contact form -> Leads.
 * URL: index.php?module=Leads&action=ZaloOaWebhook
 * Prefer /zalo_oa_webhook.php for Zalo Developers (always HTTP 200).
 *************************************************************************************/

class Leads_ZaloOaWebhook_Action extends Vtiger_Action_Controller {

	/**
	 * Zalo calls this URL without a CRM session — must stay public.
	 */
	public function loginRequired() {
		return false;
	}

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		return true;
	}

	public function validateRequest(Vtiger_Request $request) {
		// External webhook — no CSRF / referer checks.
	}

	public function process(Vtiger_Request $request) {
		// Zalo Developers rejects anything other than HTTP 200 on "Kiểm tra".
		if (function_exists('http_response_code')) {
			http_response_code(200);
		}
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: no-store, no-cache, must-revalidate');

		$emit = function ($data) {
			if (!is_array($data)) {
				$data = array('ok' => true);
			}
			echo json_encode($data);
			exit;
		};

		try {
			$raw = file_get_contents('php://input');
			$payload = array();
			if (is_string($raw) && trim($raw) !== '') {
				$decoded = json_decode($raw, true);
				if (is_array($decoded)) {
					$payload = $decoded;
				}
			}
			if (empty($payload)) {
				$all = $request->getAll();
				if (is_array($all)) {
					$payload = $all;
				}
			}
			foreach (array('module', 'action', 'parent', 'view', 'mode') as $k) {
				if (isset($payload[$k])) {
					unset($payload[$k]);
				}
			}

			$hasEvent = false;
			foreach (array('event_name', 'event', 'eventName', 'sender', 'message', 'follower', 'user_id', 'uid', 'recipient') as $k) {
				if (array_key_exists($k, $payload) && $payload[$k] !== '' && $payload[$k] !== null) {
					$hasEvent = true;
					break;
				}
			}
			if (!$hasEvent) {
				$emit(array('success' => true, 'result' => array('ok' => true, 'ping' => true)));
			}

			require_once 'modules/Leads/models/ZaloOaLeadIngestService.php';
			$result = Leads_ZaloOaLeadIngestService::ingestWebhook($payload);
			if (!is_array($result)) {
				$result = array();
			}
			$emit(array('success' => true, 'result' => array('ok' => true) + $result));
		} catch (Exception $e) {
			@error_log('ZaloOaWebhook: ' . $e->getMessage());
			$emit(array(
				'success' => true,
				'result' => array('ok' => true, 'ingested' => false, 'error' => $e->getMessage()),
			));
		} catch (Throwable $e) {
			@error_log('ZaloOaWebhook: ' . $e->getMessage());
			$emit(array(
				'success' => true,
				'result' => array('ok' => true, 'ingested' => false, 'error' => $e->getMessage()),
			));
		}
	}
}
