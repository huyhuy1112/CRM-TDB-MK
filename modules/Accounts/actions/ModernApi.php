<?php
/*+***********************************************************************************
 * Modern Accounts API — Leads-like list + tags for KH NQ tiềm năng.
 *************************************************************************************/

require_once 'modules/Accounts/models/ModernService.php';

class Accounts_ModernApi_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array(
			array('module_parameter' => 'module', 'action' => 'index'),
		);
	}

	public function checkPermission(Vtiger_Request $request) {
		if (!Users_Privileges_Model::isPermitted($request->getModule(), 'index')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return true;
	}

	public function validateRequest(Vtiger_Request $request) {
		$mode = strtolower((string) $request->get('mode'));
		if (in_array($mode, array('save_tags', 'save_inline', 'save_next_action', 'save_customer_code', 'last_touch_call_log'), true)) {
			$request->validateWriteAccess();
		}
	}

	public function process(Vtiger_Request $request) {
		global $current_user;
		if (session_status() === PHP_SESSION_ACTIVE) {
			@session_write_close();
		}
		$response = new Vtiger_Response();
		$mode = strtolower((string) $request->get('mode'));
		$userId = (int) $current_user->id;

		try {
			switch ($mode) {
				case 'list':
					try {
						$accounts = Accounts_ModernService::listAccounts($userId);
					} catch (Exception $listErr) {
						$accounts = array();
						$meta = Accounts_ModernService::getLastListMeta();
						if (!is_array($meta)) {
							$meta = array();
						}
						$meta['query_errors'] = array(array(
							'ok' => false,
							'error' => $listErr->getMessage(),
						));
						$response->setResult(array(
							'success' => true,
							'accounts' => $accounts,
							'meta' => $meta,
							'assignable_users' => array(),
						));
						break;
					}
					$response->setResult(array(
						'success' => true,
						'accounts' => $accounts,
						'meta' => Accounts_ModernService::getLastListMeta(),
						'assignable_users' => Accounts_ModernService::listAssignableUsers(),
					));
					break;

				case 'get':
					$id = $request->get('id');
					if ($id === null || $id === '') {
						$id = $request->get('record');
					}
					$account = Accounts_ModernService::getAccount($id, $userId);
					if (!$account) {
						throw new Exception('Account not found.');
					}
					$response->setResult(array('success' => true, 'account' => $account));
					break;

				case 'save_tags':
					$id = $request->get('id');
					if ($id === null || $id === '') {
						$id = $request->get('record');
					}
					$payload = $this->decodePayload($request);
					$tags = array();
					if (isset($payload['tags']) && is_array($payload['tags'])) {
						$tags = $payload['tags'];
					} elseif ($request->get('tags')) {
						$raw = $request->get('tags');
						$tags = is_array($raw) ? $raw : array();
					}
					$result = Accounts_ModernService::saveTags((int) $id, $tags, $userId);
					$response->setResult($result);
					break;

				case 'save_inline':
					$id = $request->get('id');
					if ($id === null || $id === '') {
						$id = $request->get('record');
					}
					$payload = $this->decodePayload($request);
					if (empty($payload) && $request->get('payload')) {
						$raw = $request->get('payload');
						if (is_string($raw)) {
							$decoded = json_decode($raw, true);
							if (is_array($decoded)) {
								$payload = $decoded;
							}
						}
					}
					$result = Accounts_ModernService::saveInline((int) $id, is_array($payload) ? $payload : array(), $userId);
					$response->setResult($result);
					break;

				case 'save_customer_code':
					$id = $request->get('id');
					if ($id === null || $id === '') {
						$id = $request->get('record');
					}
					require_once 'modules/Vtiger/helpers/CustomerCodeEditor.php';
					$response->setResult(Vtiger_CustomerCodeEditor_Helper::update(
						'Accounts',
						(int) $id,
						$request->get('customer_code')
					));
					break;

				case 'save_next_action':
					$id = $request->get('id');
					if ($id === null || $id === '') {
						$id = $request->get('record');
					}
					$nextAction = $request->get('next_action');
					$saved = Accounts_ModernService::saveNextAction((int) $id, $nextAction);
					$response->setResult(array('success' => true, 'next_action' => $saved));
					break;

				case 'last_touch_call_log':
					require_once 'modules/Accounts/models/LastTouchCallService.php';
					$id = $request->get('id');
					if ($id === null || $id === '') {
						$id = $request->get('record');
					}
					$result = $request->get('call_result');
					if ($result === null || $result === '') {
						$result = $request->get('result');
					}
					$note = $request->get('note');
					$logged = Accounts_LastTouchCallService::logCall((int) $id, $result, $note, $userId);
					$logged['success'] = true;
					$logged['lastTouchCalls'] = Accounts_LastTouchCallService::getSummary((int) $id);
					$response->setResult($logged);
					break;

				default:
					throw new Exception('Unknown mode: ' . $mode);
			}
		} catch (Exception $e) {
			$response->setError(500, $e->getMessage());
		}
		$response->emit();
	}

	protected function decodePayload(Vtiger_Request $request) {
		$raw = $request->get('payload');
		if (is_array($raw)) {
			return $raw;
		}
		if (is_string($raw) && $raw !== '') {
			$decoded = json_decode($raw, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}
		return array();
	}
}
