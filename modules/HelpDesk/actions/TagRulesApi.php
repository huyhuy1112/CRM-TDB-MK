<?php
/*+***********************************************************************************
 * HelpDesk Tag Rule Engine API (DB-backed).
 * URL: index.php?module=HelpDesk&action=TagRulesApi&mode=...
 *************************************************************************************/

require_once 'modules/HelpDesk/models/TagRuleEngineService.php';

class HelpDesk_TagRulesApi_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array(
			array('module_parameter' => 'module', 'action' => 'index'),
		);
	}

	public function checkPermission(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		if (!Users_Privileges_Model::isPermitted($moduleName, 'index')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return true;
	}

	public function validateRequest(Vtiger_Request $request) {
		$mode = strtolower((string)$request->get('mode'));
		$write = array(
			'save_tag', 'delete_tag', 'save_group', 'delete_group', 'save_rule_folder', 'delete_rule_folder',
			'save_rule', 'delete_rule', 'set_rule_active',
			'save_scenario', 'delete_scenario', 'reseed', 'dismiss', 'apply_lead',
			'save_affiliate_tier', 'delete_affiliate_tier', 'set_affiliate_tier_active',
			'save_sheet_scoring', 'reset_sheet_scoring', 'save_screening_bank', 'save_gd14_questions',
			'save_tuibao_questions', 'import_question_bank', 'sync_question_bank_sheet', 'save_qbank_sheet_link',
			'create_question_bank', 'save_custom_question_bank',
			'save_care_tag_map',
		);
		if (in_array($mode, $write, true)) {
			$request->validateWriteAccess();
		}
	}

	public function process(Vtiger_Request $request) {
		global $current_user;
		$response = new Vtiger_Response();
		$mode = strtolower((string)$request->get('mode'));
		$svc = HelpDesk_TagRuleEngineService::getInstance();

		try {
			switch ($mode) {
				case 'bootstrap':
				case 'state':
					$state = $svc->bootstrap((int)$current_user->id);
					$response->setResult(array(
						'success' => true,
						'state' => $state,
						'alerts' => isset($state['alerts']) ? $state['alerts'] : array(),
					));
					break;

				case 'alerts':
					$alerts = $svc->getAlerts((int)$current_user->id, 200);
					$response->setResult(array(
						'success' => true,
						'alerts' => $alerts,
						'state' => $svc->bootstrap(),
					));
					break;

				case 'match':
					$tags = $request->get('tags');
					if (!is_array($tags)) {
						$payload = $this->decodePayload($request);
						$tags = isset($payload['tags']) && is_array($payload['tags']) ? $payload['tags'] : array();
					}
					$leadId = (int)$request->get('lead_id');
					if ($leadId > 0 && empty($tags)) {
						$tags = $svc->getLeadTagLabels($leadId);
					}
					$response->setResult(array(
						'success' => true,
						'match' => $svc->matchRules($tags, true),
					));
					break;

				case 'save_tag':
					$payload = $this->decodePayload($request);
					$id = $request->get('id');
					if ($id && empty($payload['id'])) {
						$payload['id'] = $id;
					}
					$tag = $svc->upsertTag($payload, true);
					// Tag được tạo lại từ UI → bỏ đánh dấu "đã xoá".
					if (!empty($tag['id'])) {
						$svc->unmarkTagDeleted($tag['id']);
					}
					$response->setResult(array('success' => true, 'tag' => $tag, 'state' => $svc->bootstrap()));
					break;

				case 'save_care_tag_map':
					require_once 'modules/Vtiger/models/CareTagMap.php';
					$payload = $this->decodePayload($request);
					$maps = array();
					if (!empty($payload['maps']) && is_array($payload['maps'])) {
						$maps = $payload['maps'];
					} else {
						$raw = $request->get('maps');
						if (is_string($raw)) {
							$decoded = json_decode($raw, true);
							$maps = is_array($decoded) ? $decoded : array();
						} elseif (is_array($raw)) {
							$maps = $raw;
						}
					}
					$saved = Vtiger_CareTagMap::saveMaps($maps, (int) $current_user->id);
					$response->setResult(array(
						'success' => true,
						'saved' => isset($saved['saved']) ? $saved['saved'] : 0,
						'care_tag_map' => isset($saved['config']) ? $saved['config'] : Vtiger_CareTagMap::getConfigForUi(),
						'state' => $svc->bootstrap(),
						'message' => 'Đã lưu map nút Chăm sóc → tag',
					));
					break;

				case 'save_group':
					$payload = $this->decodePayload($request);
					$id = $request->get('id');
					if ($id && empty($payload['id'])) {
						$payload['id'] = $id;
					}
					// Creating a parent tag for Lead create form by default when from UI "tag cha"
					if (!isset($payload['show_on_create'])) {
						$payload['show_on_create'] = 1;
					}
					$group = $svc->upsertGroup($payload, true);
					$response->setResult(array('success' => true, 'group' => $group, 'state' => $svc->bootstrap()));
					break;

				case 'delete_group':
					$svc->deleteGroup((string)$request->get('id'));
					$response->setResult(array('success' => true, 'state' => $svc->bootstrap()));
					break;

				case 'save_rule_folder':
					$payload = $this->decodePayload($request);
					$id = $request->get('id');
					if ($id && empty($payload['id'])) {
						$payload['id'] = $id;
					}
					$folder = $svc->upsertRuleFolder($payload, true);
					$response->setResult(array('success' => true, 'folder' => $folder, 'state' => $svc->bootstrap()));
					break;

				case 'delete_rule_folder':
					$svc->deleteRuleFolder((string)$request->get('id'));
					$response->setResult(array('success' => true, 'state' => $svc->bootstrap()));
					break;

				case 'delete_tag':
					$svc->deleteTag((string)$request->get('id'));
					$response->setResult(array('success' => true, 'state' => $svc->bootstrap()));
					break;

				case 'save_rule':
					$payload = $this->decodePayload($request);
					$id = $request->get('id');
					if ($id && empty($payload['id'])) {
						$payload['id'] = $id;
					}
					$rule = $svc->upsertRule($payload, true);
					$response->setResult(array('success' => true, 'rule' => $rule, 'state' => $svc->bootstrap()));
					break;

				case 'set_rule_active':
					$id = (string)$request->get('id');
					$active = $request->get('is_active');
					$activeBool = ($active === true || $active === 1 || $active === '1' || $active === 'true');
					$rule = $svc->setRuleActive($id, $activeBool);
					$response->setResult(array('success' => true, 'rule' => $rule, 'state' => $svc->bootstrap()));
					break;

				case 'delete_rule':
					$svc->deleteRule((string)$request->get('id'));
					$response->setResult(array('success' => true, 'state' => $svc->bootstrap()));
					break;

				case 'save_scenario':
					$payload = $this->decodePayload($request);
					$id = $request->get('id');
					if ($id && empty($payload['id'])) {
						$payload['id'] = $id;
					}
					$sc = $svc->upsertScenario($payload, true);
					$response->setResult(array('success' => true, 'scenario' => $sc, 'state' => $svc->bootstrap()));
					break;

				case 'delete_scenario':
					$svc->deleteScenario((string)$request->get('id'));
					$response->setResult(array('success' => true, 'state' => $svc->bootstrap()));
					break;

				case 'save_affiliate_tier':
					$payload = $this->decodePayload($request);
					$id = $request->get('id');
					if ($id && empty($payload['id'])) {
						$payload['id'] = $id;
					}
					$tier = $svc->upsertAffiliateTier($payload, true);
					$response->setResult(array('success' => true, 'tier' => $tier, 'state' => $svc->bootstrap()));
					break;

				case 'set_affiliate_tier_active':
					$id = (string)$request->get('id');
					$active = $request->get('is_active');
					$activeBool = ($active === true || $active === 1 || $active === '1' || $active === 'true');
					$tier = $svc->setAffiliateTierActive($id, $activeBool);
					$response->setResult(array('success' => true, 'tier' => $tier, 'state' => $svc->bootstrap()));
					break;

				case 'delete_affiliate_tier':
					$svc->deleteAffiliateTier((string)$request->get('id'));
					$response->setResult(array('success' => true, 'state' => $svc->bootstrap()));
					break;

				case 'resolve_affiliate':
					$code = (string)$request->get('code');
					if ($code === '') {
						$payload = $this->decodePayload($request);
						$code = isset($payload['code']) ? (string)$payload['code'] : '';
					}
					$asOf = $request->get('as_of');
					$response->setResult(array(
						'success' => true,
						'tier' => $svc->resolveAffiliateReward($code, $asOf ? (string)$asOf : null),
					));
					break;

				case 'get_sheet_scoring':
					$response->setResult(array(
						'success' => true,
						'sheet_scoring' => $svc->getSheetScoringConfig(),
						'state' => $svc->bootstrap(),
					));
					break;

				case 'save_sheet_scoring':
					$payload = $this->decodePayload($request);
					$cfg = $svc->saveSheetScoringConfig(is_array($payload) ? $payload : array());
					$response->setResult(array(
						'success' => true,
						'sheet_scoring' => $cfg,
						'state' => $svc->bootstrap(),
					));
					break;

				case 'reset_sheet_scoring':
					$cfg = $svc->resetSheetScoringConfig();
					$response->setResult(array(
						'success' => true,
						'sheet_scoring' => $cfg,
						'state' => $svc->bootstrap(),
					));
					break;

				case 'save_gd14_questions':
					require_once 'modules/Leads/models/SalesVerifyService.php';
					$payload = json_decode((string)$request->get('payload'), true);
					if (!is_array($payload)) {
						$payload = array();
					}
					$bank = Leads_SalesVerifyService::saveGd14QuestionBank($payload);
					$response->setResult(array(
						'success' => true,
						'gd14_questions' => $bank,
					));
					break;

				case 'save_tuibao_questions':
					require_once 'modules/Leads/models/SalesVerifyService.php';
					$payload = json_decode((string)$request->get('payload'), true);
					if (!is_array($payload)) {
						$payload = array();
					}
					$bank = Leads_SalesVerifyService::saveTuibaoQuestionBank($payload);
					$response->setResult(array(
						'success' => true,
						'tuibao_questions' => $bank,
					));
					break;

				case 'create_question_bank':
					require_once 'modules/Leads/models/SalesVerifyService.php';
					$payload = json_decode((string)$request->get('payload'), true);
					if (!is_array($payload)) {
						$payload = array();
					}
					$created = Leads_SalesVerifyService::createQuestionBank(
						isset($payload['name']) ? $payload['name'] : '',
						isset($payload['code']) ? $payload['code'] : '',
						isset($payload['target']) ? $payload['target'] : 'leads'
					);
					$response->setResult(array(
						'success' => true,
						'bank' => $created,
						'question_banks' => Leads_SalesVerifyService::listQuestionBanks(),
						'state' => $svc->bootstrap(),
					));
					break;

				case 'save_custom_question_bank':
					require_once 'modules/Leads/models/SalesVerifyService.php';
					$payload = json_decode((string)$request->get('payload'), true);
					if (!is_array($payload)) {
						$payload = array();
					}
					$id = isset($payload['id']) ? (int) $payload['id'] : (int) $request->get('id');
					$saved = Leads_SalesVerifyService::saveCustomQuestionBank($id, $payload);
					$response->setResult(array(
						'success' => true,
						'bank' => $saved,
						'question_banks' => Leads_SalesVerifyService::listQuestionBanks(),
						'state' => $svc->bootstrap(),
					));
					break;

				case 'save_screening_bank':
					require_once 'modules/Leads/models/SalesVerifyService.php';
					$payload = json_decode((string)$request->get('payload'), true);
					if (!is_array($payload)) {
						$payload = array();
					}
					$bank = Leads_SalesVerifyService::saveScreeningBank($payload);
					$response->setResult(array(
						'success' => true,
						'screening_bank' => $bank,
					));
					break;

				case 'import_question_bank':
					require_once 'modules/Leads/models/QuestionBankExcelImportService.php';
					if (empty($_FILES['import_file']) || empty($_FILES['import_file']['tmp_name'])) {
						throw new Exception('Chưa chọn file Excel (.xlsx).');
					}
					$tmp = (string) $_FILES['import_file']['tmp_name'];
					$name = isset($_FILES['import_file']['name']) ? (string) $_FILES['import_file']['name'] : '';
					$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
					if ($ext !== 'xlsx') {
						throw new Exception('Chỉ hỗ trợ .xlsx');
					}
					$forced = trim((string) $request->get('bank_type'));
					$applyRaw = $request->get('apply');
					$apply = !($applyRaw === '0' || $applyRaw === 0 || $applyRaw === false || $applyRaw === 'false');
					$result = Leads_QuestionBankExcelImportService::importFromUpload($tmp, $forced, $apply);
					if (!empty($result['applied'])) {
						$result['state'] = $svc->bootstrap((int) $current_user->id);
					}
					$response->setResult($result);
					break;

				case 'sync_question_bank_sheet':
					require_once 'modules/Leads/models/QuestionBankExcelImportService.php';
					$urlOrId = trim((string) $request->get('spreadsheet_url'));
					if ($urlOrId === '') {
						$urlOrId = trim((string) $request->get('spreadsheet_id'));
					}
					if ($urlOrId === '') {
						$meta = Leads_QuestionBankExcelImportService::getLinkedSheetMeta();
						$urlOrId = !empty($meta['spreadsheet_url']) ? $meta['spreadsheet_url'] : (string) $meta['spreadsheet_id'];
					}
					if ($urlOrId === '') {
						throw new Exception('Nhập URL / ID Google Sheet bộ câu hỏi (cấu trúc giống file Excel tiêu chuẩn).');
					}
					$forced = trim((string) $request->get('bank_type'));
					$applyRaw = $request->get('apply');
					$apply = !($applyRaw === '0' || $applyRaw === 0 || $applyRaw === false || $applyRaw === 'false');
					$result = Leads_QuestionBankExcelImportService::importFromGoogleSheet($urlOrId, $forced, $apply);
					if (!empty($result['applied'])) {
						$result['state'] = $svc->bootstrap((int) $current_user->id);
					}
					$result['qbank_sheet'] = Leads_QuestionBankExcelImportService::getLinkedSheetMeta();
					$response->setResult($result);
					break;

				case 'save_qbank_sheet_link':
					require_once 'modules/Leads/models/QuestionBankExcelImportService.php';
					require_once 'modules/Leads/models/SheetImportService.php';
					$urlOrId = trim((string) $request->get('spreadsheet_url'));
					if ($urlOrId === '') {
						$urlOrId = trim((string) $request->get('spreadsheet_id'));
					}
					$id = Leads_SheetImportService::parseSpreadsheetId($urlOrId);
					if ($id === '') {
						throw new Exception('URL / ID Google Sheet không hợp lệ.');
					}
					Leads_SheetImportService::setSetting('qbank_sheet_id', $id, (int) $current_user->id);
					Leads_SheetImportService::setSetting('qbank_sheet_url', 'https://docs.google.com/spreadsheets/d/' . $id, (int) $current_user->id);
					$autoRaw = $request->get('auto_sync');
					if ($autoRaw !== null && $autoRaw !== '') {
						$autoOn = !($autoRaw === '0' || $autoRaw === 0 || $autoRaw === false || $autoRaw === 'false');
						Leads_SheetImportService::setSetting('qbank_auto_sync', $autoOn ? '1' : '0', (int) $current_user->id);
					}
					Leads_QuestionBankExcelImportService::registerCron();
					$response->setResult(array(
						'success' => true,
						'message' => 'Đã lưu liên kết Google Sheet bộ câu hỏi.',
						'qbank_sheet' => Leads_QuestionBankExcelImportService::getLinkedSheetMeta(),
					));
					break;

				case 'reseed':
					$svc->seedIfEmpty(true);
					$svc->seedAffiliateTiersIfEmpty(true);
					$response->setResult(array('success' => true, 'state' => $svc->bootstrap()));
					break;

				case 'dismiss':
					$leadId = (int)$request->get('lead_id');
					$ruleId = (string)$request->get('rule_id');
					$days = $request->get('days');
					$until = null;
					if ($days === null || $days === '' || $days === 'done') {
						$until = date('Y-m-d H:i:s', time() + 3650 * 86400);
					} else {
						$until = date('Y-m-d H:i:s', time() + ((int)$days) * 86400);
					}
					$svc->upsertDismissal((int)$current_user->id, $leadId, $ruleId, $until);
					$response->setResult(array(
						'success' => true,
						'alerts' => $svc->getAlerts((int)$current_user->id, 200),
					));
					break;

				case 'apply_lead':
					$leadId = (int)$request->get('lead_id');
					if ($leadId <= 0) {
						$leadId = (int)$request->get('record');
					}
					$action = $svc->applyNextActionToLead($leadId);
					$response->setResult(array(
						'success' => true,
						'next_action' => $action,
						'match' => $svc->matchRules($svc->getLeadTagLabels($leadId), true, $svc->loadLeadFacts($leadId)),
					));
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
		$json = $request->getRaw('payload');
		if (is_string($json) && $json !== '') {
			$decoded = json_decode($json, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}
		return array();
	}
}
