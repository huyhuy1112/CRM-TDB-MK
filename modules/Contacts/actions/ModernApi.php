<?php
/*+***********************************************************************************
 * Modern Contacts API — list for SALES Lovable-style UI.
 *************************************************************************************/

require_once 'modules/Contacts/models/ModernService.php';

class Contacts_ModernApi_Action extends Vtiger_Action_Controller {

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
		if (in_array($mode, array('delete', 'class_reg_add', 'credential_save', 'save_tags', 'save_inline_fields', 'save_offline_attend', 'save_next_action', 'last_touch_call_log', 'edubit_renew', 'edubit_sync_progress', 'edubit_sync_all', 'edubit_provision', 'offline_class_add', 'offline_class_delete', 'business_model_add', 'business_model_delete', 'gd14_class', 'gd14_answers', 'offline_gd11_apply', 'zalo_oa_open', 'save_customer_code', 'check_customer_code', 'class_session_activate', 'class_session_deactivate'), true)) {
			$request->validateWriteAccess();
		}
	}

	public function process(Vtiger_Request $request) {
		global $current_user;
		if (session_status() === PHP_SESSION_ACTIVE) {
			@session_write_close();
		}
		$response = new Vtiger_Response();
		$mode = strtolower((string)$request->get('mode'));
		$userId = (int)$current_user->id;

		try {
			switch ($mode) {
				case 'list':
					$preview = (int) $request->get('preview') === 1;
					$contacts = Contacts_ModernService::listContacts(
						$userId,
						$preview ? array('limit' => 30) : array()
					);
					$result = array(
						'success' => true,
						'contacts' => $contacts,
						'total' => $preview ? Contacts_ModernService::lastListTotal() : count($contacts),
						'preview' => $preview ? 1 : 0,
						'is_admin' => Users_Record_Model::getCurrentUserModel()->isAdminUser() ? 1 : 0,
					);
					require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
					$result['business_models'] = Vtiger_BusinessModel_Helper::listLabels();
					if (!$preview) {
						require_once 'modules/Leads/models/SalesVerifyService.php';
						$bank = Leads_SalesVerifyService::getGd14QuestionBank();
						$screen = Leads_SalesVerifyService::optionsCatalog();
						$courses = array();
						foreach (Leads_SalesVerifyService::gd14CourseCatalog() as $code => $spec) {
							$courses[] = array('code' => $code, 'label' => $spec['label']);
						}
						$result['assignable_users'] = Contacts_ModernService::listAssignableUsers();
						$result['offline_classes'] = Contacts_ModernService::listOfflineClasses();
						$result['gd14_questions'] = isset($bank['questions']) ? $bank['questions'] : array();
						$result['gd14_courses'] = $courses;
						$result['screening_questions'] = isset($screen['questions']) ? $screen['questions'] : array();
						$result['screening_options'] = $screen;
					}
					$response->setResult($result);
					break;
				case 'class_slots':
					require_once 'modules/Leads/models/OfflineClassSessionService.php';
					$response->setResult(array(
						'success' => true,
						'slots' => Leads_OfflineClassSessionService::slotsWithSession(),
						'pending_deactivate' => Leads_OfflineClassSessionService::pendingDeactivateCount(),
						'today' => date('Y-m-d'),
					));
					break;
				case 'class_session_activate':
					require_once 'modules/Leads/models/OfflineClassSessionService.php';
					$activated = Leads_OfflineClassSessionService::activate(
						(string) $request->get('slot_key'),
						$userId
					);
					if (empty($activated['success'])) {
						throw new Exception(isset($activated['error']) ? $activated['error'] : 'Không kích hoạt được lớp.');
					}
					$activated['slots'] = Leads_OfflineClassSessionService::slotsWithSession();
					$activated['pending_deactivate'] = Leads_OfflineClassSessionService::pendingDeactivateCount();
					$response->setResult($activated);
					break;
				case 'class_session_deactivate':
					require_once 'modules/Leads/models/OfflineClassSessionService.php';
					$deactivated = Leads_OfflineClassSessionService::deactivate(
						(string) $request->get('slot_key'),
						$userId
					);
					if (empty($deactivated['success'])) {
						throw new Exception(isset($deactivated['error']) ? $deactivated['error'] : 'Không huỷ được lớp.');
					}
					$deactivated['slots'] = Leads_OfflineClassSessionService::slotsWithSession();
					$deactivated['pending_deactivate'] = Leads_OfflineClassSessionService::pendingDeactivateCount();
					$response->setResult($deactivated);
					break;
				case 'class_session_feed':
					require_once 'modules/Leads/models/OfflineClassSessionService.php';
					$slotKey = (string) $request->get('slot_key');
					$sessionDate = (string) $request->get('session_date');
					if ($sessionDate === '') {
						// Ưu tiên phiên của chính slot này (đang mở, hoặc gần nhất nếu đã
						// huỷ kích hoạt) → ngày dữ liệu điểm danh luôn khớp.
						// Nếu slot chưa từng mở thì lấy lớp đang chạy, nếu không thì hôm nay.
						$session = Leads_OfflineClassSessionService::activeSessionAnyDate($slotKey);
						if (!$session) {
							$session = Leads_OfflineClassSessionService::latestSession($slotKey);
						}
						if (!$session) {
							$session = Leads_OfflineClassSessionService::singleActiveSession();
						}
						$sessionDate = $session
							? Leads_OfflineClassSessionService::sessionDateFor($session)
							: date('Y-m-d');
					}
					// Contact hiện TẤT CẢ SĐT đã điểm danh kể cả dòng chưa khớp hồ sơ,
					// để sales không bị mất dấu SĐT khách vừa nhập ở QR.
					$feed = Leads_OfflineClassSessionService::sessionFeed($slotKey, $sessionDate, false, true);
					$matched = 0;
					$pending = 0;
					foreach ($feed as $row) {
						if (isset($row['result']) && $row['result'] === 'matched') {
							$matched++;
						} else {
							$pending++;
						}
					}
					$response->setResult(array(
						'success' => true,
						'slot_key' => $slotKey,
						'session_date' => $sessionDate,
						'rows' => $feed,
						'counts' => array(
							'total' => count($feed),
							'matched' => $matched,
							'pending' => $pending,
						),
					));
					break;
				case 'class_session_history':
					require_once 'modules/Leads/models/OfflineClassSessionService.php';
					$slotKey = (string) $request->get('slot_key');
					$history = Leads_OfflineClassSessionService::history($slotKey);
					$response->setResult(array(
						'success' => true,
						'slot_key' => $slotKey,
						'sessions' => $history,
					));
					break;
				case 'gd14_answers':
					require_once 'modules/Leads/models/SalesVerifyService.php';
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$raw = $request->get('payload');
					$payload = is_array($raw) ? $raw : json_decode((string) $raw, true);
					if (!is_array($payload)) {
						$payload = array();
					}
					$response->setResult(Leads_SalesVerifyService::saveContactVerifyAnswers($recordId, $payload, $userId));
					break;
				case 'gd14_class':
					require_once 'modules/Leads/models/SalesVerifyService.php';
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$payload = array(
						'class_date' => $request->get('class_date'),
						'class_time' => $request->get('class_time'),
						'class_place' => $request->get('class_place'),
					);
					$response->setResult(Leads_SalesVerifyService::applyGd14ContactStep(
						$recordId,
						(string) $request->get('step'),
						$payload,
						$userId
					));
					break;
				case 'class_reg_list':
					$recordId = (int)$request->get('record');
					if ($recordId <= 0) {
						$recordId = (int)$request->get('id');
					}
					$response->setResult(array(
						'success' => true,
						'class_reg' => Contacts_ModernService::getClassRegSummary($recordId),
					));
					break;
				case 'class_reg_add':
					$recordId = (int)$request->get('record');
					if ($recordId <= 0) {
						$recordId = (int)$request->get('id');
					}
					$date = $request->get('registered_on');
					if ($date === null || $date === '') {
						$date = $request->get('date');
					}
					$kind = $request->get('entry_kind');
					if ($kind === null || $kind === '') {
						$kind = $request->get('kind');
					}
					if ($kind === null || $kind === '') {
						$kind = 'register';
					}
					$classCode = $request->get('class_code');
					if ($classCode === null || $classCode === '') {
						$classCode = $request->get('class');
					}
					// Combo MQBB+PCTH: ghi 2 lần đăng ký + tặng 2 khóa online.
					if (strtolower(trim((string) $classCode)) === 'combo_mqbb_pcth') {
						$summary = Contacts_ModernService::addClassRegLog($recordId, $date, $userId, $kind, 'mqbb');
						$summaryPcth = Contacts_ModernService::addClassRegLog($recordId, $date, $userId, $kind, 'pcth');
						$response->setResult(array(
							'success' => true,
							'class_reg' => $summaryPcth,
							'combo' => true,
							'gift' => array(
								'gift_online' => true,
								'course_ids' => array('29403', '29218'),
								'hint' => 'Combo: đã ghi MQBB + PCTH và tặng online cùng khóa.',
							),
						));
						break;
					}
					$summary = Contacts_ModernService::addClassRegLog($recordId, $date, $userId, $kind, $classCode);
					$response->setResult(array(
						'success' => true,
						'class_reg' => $summary,
						'gift' => isset($summary['gift']) ? $summary['gift'] : null,
					));
					break;
				case 'credential_get':
					$recordId = (int)$request->get('record');
					if ($recordId <= 0) {
						$recordId = (int)$request->get('id');
					}
					$response->setResult(array(
						'success' => true,
						'credentials' => Contacts_ModernService::getCredentialState($recordId),
					));
					break;
				case 'credential_save':
					$recordId = (int)$request->get('record');
					if ($recordId <= 0) {
						$recordId = (int)$request->get('id');
					}
					$response->setResult(array(
						'success' => true,
						'credentials' => Contacts_ModernService::saveCredentialFields(
							$recordId,
							$request->get('da_cap_bang'),
							$request->get('da_cap_tai_khoan')
						),
					));
					break;
				case 'save_tags':
					$recordId = $request->get('record');
					if ($recordId === null || $recordId === '') {
						$recordId = $request->get('id');
					}
					$tagsRaw = $request->get('tags');
					if (is_string($tagsRaw)) {
						$decoded = json_decode($tagsRaw, true);
						$tagsRaw = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $tagsRaw);
					}
					if (!is_array($tagsRaw)) {
						$tagsRaw = array();
					}
					$response->setResult(Contacts_ModernService::saveTags($recordId, $tagsRaw, $userId));
					break;
				case 'save_inline_fields':
					$recordId = $request->get('record');
					if ($recordId === null || $recordId === '') {
						$recordId = $request->get('id');
					}
					$all = method_exists($request, 'getAll') ? $request->getAll() : $_REQUEST;
					$phoneArg = array_key_exists('phone', $all) ? $request->get('phone') : null;
					$addressArg = null;
					if (array_key_exists('address', $all)) {
						$addressArg = $request->get('address');
					} elseif (array_key_exists('mailingstreet', $all)) {
						$addressArg = $request->get('mailingstreet');
					}
					$bizArg = array_key_exists('business_model', $all) ? $request->get('business_model') : null;
					$response->setResult(Contacts_ModernService::saveInlineFields($recordId, $phoneArg, $addressArg, $bizArg));
					break;
				case 'save_customer_code':
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					require_once 'modules/Vtiger/helpers/CustomerCodeEditor.php';
					$response->setResult(Vtiger_CustomerCodeEditor_Helper::update(
						'Contacts',
						$recordId,
						$request->get('customer_code')
					));
					break;
				case 'check_customer_code':
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					require_once 'modules/Vtiger/helpers/CustomerCodeEditor.php';
					$raw = trim((string) $request->get('customer_code'));
					if ($raw === '') {
						$response->setResult(array('success' => true, 'message' => '', 'code' => ''));
						break;
					}
					if (!Vtiger_CustomerCodeEditor_Helper::canEdit()) {
						$response->setResult(array(
							'success' => false,
							'message' => 'Bạn không có quyền đặt mã khách hàng.',
							'code' => $raw,
						));
						break;
					}
					$code = Vtiger_CustomerCodeEditor_Helper::normalizeCode($raw);
					if (!Vtiger_CustomerCodeEditor_Helper::isValidCode($code)) {
						$response->setResult(array(
							'success' => false,
							'message' => 'Mã khách hàng không hợp lệ (1–100 ký tự, chữ/số/_-.).',
							'code' => $code,
						));
						break;
					}
					if (Vtiger_CustomerCodeEditor_Helper::codeExists('Contacts', $code, $recordId)) {
						$response->setResult(array(
							'success' => false,
							'message' => 'Mã khách hàng đã tồn tại.',
							'code' => $code,
						));
						break;
					}
					$response->setResult(array('success' => true, 'message' => '', 'code' => $code));
					break;
				case 'save_offline_attend':
					$recordId = $request->get('record');
					if ($recordId === null || $recordId === '') {
						$recordId = $request->get('id');
					}
					$response->setResult(Contacts_ModernService::saveOfflineAttend(
						$recordId,
						$request->get('class_code'),
						$request->get('datetime')
					));
					break;
				case 'save_next_action':
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$saved = Contacts_ModernService::saveNextAction($recordId, (string) $request->get('next_action'));
					$response->setResult(array(
						'success' => true,
						'next_action' => $saved,
					));
					break;
				case 'offline_class_add':
					$response->setResult(array(
						'success' => true,
						'offline_classes' => Contacts_ModernService::addOfflineClass($request->get('label')),
					));
					break;
				case 'offline_class_delete':
					$response->setResult(array(
						'success' => true,
						'offline_classes' => Contacts_ModernService::deleteOfflineClass($request->get('code')),
					));
					break;
				case 'business_model_add':
					require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
					$response->setResult(array(
						'success' => true,
						'business_models' => Vtiger_BusinessModel_Helper::add($request->get('label')),
					));
					break;
				case 'business_model_delete':
					require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
					$response->setResult(array(
						'success' => true,
						'business_models' => Vtiger_BusinessModel_Helper::delete($request->get('code')),
					));
					break;
				case 'delete':
					$recordId = $request->get('record');
					if ($recordId === null || $recordId === '') {
						$recordId = $request->get('id');
					}
					Contacts_ModernService::deleteContact($recordId);
					$response->setResult(array('success' => true));
					break;
				case 'last_touch_call_list':
					require_once 'modules/Contacts/models/LastTouchCallService.php';
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$response->setResult(array(
						'success' => true,
						'lastTouchCalls' => Contacts_LastTouchCallService::getSummary($recordId),
					));
					break;
				case 'last_touch_call_log':
					require_once 'modules/Contacts/models/LastTouchCallService.php';
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$result = $request->get('call_result');
					if ($result === null || $result === '') {
						$result = $request->get('result');
					}
					$note = $request->get('note');
					if ($note === null) {
						$note = '';
					}
					$logged = Contacts_LastTouchCallService::logCall($recordId, $result, $note, $userId);
					$response->setResult(array(
						'success' => true,
						'lastTouchCalls' => $logged,
						'logged' => isset($logged['logged']) ? $logged['logged'] : null,
					));
					break;
				case 'edubit_renew':
					require_once 'modules/Leads/models/OnlineGd12Service.php';
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$payloadRaw = $request->get('payload');
					$payload = array();
					if (is_string($payloadRaw) && $payloadRaw !== '') {
						$decoded = json_decode($payloadRaw, true);
						if (is_array($decoded)) {
							$payload = $decoded;
						}
					} elseif (is_array($payloadRaw)) {
						$payload = $payloadRaw;
					}
					if ($request->get('reason') !== null && $request->get('reason') !== '') {
						$payload['reason'] = $request->get('reason');
					}
					$saved = Leads_OnlineGd12Service::renewEdubitAccessForContact($recordId, $payload, $userId);
					$response->setResult($saved);
					break;
				case 'edubit_sync_progress':
					require_once 'modules/Leads/models/OnlineGd12Service.php';
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$saved = Leads_OnlineGd12Service::syncEdubitProgressForContact($recordId, $userId);
					$response->setResult($saved);
					break;
				case 'edubit_sync_all':
					require_once 'modules/Leads/models/OnlineGd12Service.php';
					$limit = (int) $request->get('limit');
					if ($limit <= 0) {
						$limit = 150;
					}
					$saved = Leads_OnlineGd12Service::syncEdubitProgressForAllContacts($limit, $userId);
					$response->setResult($saved);
					break;
				case 'product_catalog':
					require_once 'modules/Contacts/helpers/ProductCatalog.php';
					$response->setResult(array(
						'success' => true,
						'catalog' => Contacts_ProductCatalog::catalogPayload(),
					));
					break;
				case 'edubit_provision':
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$payload = array();
					$raw = $request->getRaw('payload');
					if (is_array($raw)) {
						$payload = $raw;
					} elseif (is_string($raw) && $raw !== '') {
						$decoded = json_decode($raw, true);
						if (is_array($decoded)) {
							$payload = $decoded;
						}
					}
					if (empty($payload['course_id']) && $request->get('course_id') !== '') {
						$payload['course_id'] = $request->get('course_id');
					}
					if (empty($payload['course_ids']) && $request->get('course_ids') !== '') {
						$payload['course_ids'] = $request->get('course_ids');
					}
					if (empty($payload['email']) && $request->get('email') !== '') {
						$payload['email'] = $request->get('email');
					}
					if (empty($payload['name']) && $request->get('name') !== '') {
						$payload['name'] = $request->get('name');
					}
					if (empty($payload['phone']) && $request->get('phone') !== '') {
						$payload['phone'] = $request->get('phone');
					}
					$saved = Contacts_ModernService::provisionEdubitForContact($recordId, $payload, $userId);
					$response->setResult($saved);
					break;
				case 'care_history':
					require_once 'modules/Vtiger/models/CareActivityService.php';
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$response->setResult(array(
						'success' => true,
						'care_history' => $recordId > 0 ? Vtiger_CareActivityService::listFor('Contacts', $recordId, 6) : array(),
					));
					break;
				case 'offline_gd11_apply':
					require_once 'modules/Leads/models/OfflineGd11Service.php';
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$payloadRaw = $request->get('payload');
					$payload = array();
					if (is_string($payloadRaw) && $payloadRaw !== '') {
						$decoded = json_decode($payloadRaw, true);
						if (is_array($decoded)) {
							$payload = $decoded;
						}
					} elseif (is_array($payloadRaw)) {
						$payload = $payloadRaw;
					}
					$action = isset($payload['action']) ? $payload['action'] : $request->get('offline_action');
					$saved = Leads_OfflineGd11Service::applyFromContact($recordId, $action, $payload, $userId);
					$response->setResult($saved);
					break;
				case 'create_meta':
					require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
					require_once 'modules/Vtiger/helpers/CustomerCodeEditor.php';
					$creds = Contacts_ModernService::getCredentialState(0);
					$response->setResult(array(
						'success' => true,
						'business_models' => Vtiger_BusinessModel_Helper::listLabels(),
						'assignable_users' => Contacts_ModernService::listAssignableUsers(),
						'can_edit_code' => Vtiger_CustomerCodeEditor_Helper::canEdit() ? 1 : 0,
						'credentials' => array(
							'bang_options' => $creds['bang_options'],
							'tk_options' => $creds['tk_options'],
						),
					));
					break;
				case 'contact_summary':
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					if ($recordId <= 0) {
						throw new Exception('Không tìm thấy khách hàng vừa tạo.');
					}
					if (!Users_Privileges_Model::isPermitted('Contacts', 'DetailView', $recordId)
						&& !Users_Privileges_Model::isPermitted('Contacts', 'EditView', $recordId)) {
						throw new Exception(vtranslate('LBL_PERMISSION_DENIED'));
					}
					$adb = PearDatabase::getInstance();
					$res = $adb->pquery(
						'SELECT cd.contactid, cd.contact_no, cd.firstname, cd.lastname, cd.phone, cd.mobile,
								cd.email, cd.accountid,
								ca.mailingstreet,
								acc.accountname
						 FROM vtiger_contactdetails cd
						 LEFT JOIN vtiger_contactaddress ca ON ca.contactaddressid = cd.contactid
						 LEFT JOIN vtiger_account acc ON acc.accountid = cd.accountid
						 WHERE cd.contactid = ? LIMIT 1',
						array($recordId)
					);
					if (!$res || $adb->num_rows($res) === 0) {
						throw new Exception('Không tìm thấy khách hàng vừa tạo.');
					}
					$first = decode_html((string) $adb->query_result($res, 0, 'firstname'));
					$last = decode_html((string) $adb->query_result($res, 0, 'lastname'));
					$name = trim($first . ' ' . $last);
					if ($name === '') {
						$name = $last !== '' ? $last : $first;
					}
					$phone = decode_html((string) $adb->query_result($res, 0, 'phone'));
					if ($phone === '') {
						$phone = decode_html((string) $adb->query_result($res, 0, 'mobile'));
					}
					$response->setResult(array(
						'success' => true,
						'contact_id' => $recordId,
						'customer_code' => decode_html((string) $adb->query_result($res, 0, 'contact_no')),
						'label' => $name !== '' ? $name : ('#' . $recordId),
						'firstname' => $first,
						'lastname' => $last,
						'phone' => $phone,
						'email' => decode_html((string) $adb->query_result($res, 0, 'email')),
						'address' => decode_html((string) $adb->query_result($res, 0, 'mailingstreet')),
						'account_id' => (int) $adb->query_result($res, 0, 'accountid'),
						'account_name' => decode_html((string) $adb->query_result($res, 0, 'accountname')),
					));
					break;
				case 'zalo_oa_open':
					$recordId = (int) $request->get('record');
					if ($recordId <= 0) {
						$recordId = (int) $request->get('id');
					}
					$response->setResult(Contacts_ModernService::openZaloOaChat($recordId));
					break;
				default:
					throw new Exception('Unsupported mode.');
			}
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}
}
