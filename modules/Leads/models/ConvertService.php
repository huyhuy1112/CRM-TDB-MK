<?php
/*+***********************************************************************************
 * Modern Leads — auto Opportunity + Convert Lead (Contact / Account / Potential).
 *************************************************************************************/

vimport('~~/include/Webservices/ConvertLead.php');

class Leads_ConvertService {

	const MODULE = 'Leads';

	public static function isAutoOpportunityEnabled() {
		global $MK_LEADS_AUTO_OPPORTUNITY;
		return isset($MK_LEADS_AUTO_OPPORTUNITY) && (bool)$MK_LEADS_AUTO_OPPORTUNITY;
	}

	public static function ensurePotentialForLead($leadId, array $payload, $ownerId) {
		$leadId = (int)$leadId;
		if ($leadId <= 0 || !self::isAutoOpportunityEnabled()) {
			return null;
		}
		$existing = self::getLinkedPotentialId($leadId);
		if ($existing) {
			return $existing;
		}

		$name = trim((string)(isset($payload['name']) ? $payload['name'] : ''));
		if ($name === '') {
			$name = 'Lead #' . $leadId;
		}
		$amount = isset($payload['value']) ? (float)$payload['value'] : 0;
		$ownerId = (int)$ownerId;
		if ($ownerId <= 0) {
			global $current_user;
			$ownerId = (int)$current_user->id;
		}

		$potential = Vtiger_Record_Model::getCleanInstance('Potentials');
		$potential->set('potentialname', $name);
		$potential->set('amount', $amount);
		$potential->set('assigned_user_id', $ownerId);
		$potential->set('sales_stage', 'Prospecting');
		$potential->set('closingdate', date('Y-m-d', strtotime('+30 days')));
		$potential->set('order_category', self::resolveOrderCategory(isset($payload['order_category']) ? $payload['order_category'] : ''));
		if (!empty($payload['tags']) && is_array($payload['tags'])) {
			$potential->set('leadsource', Leads_ModernService::mapLeadsourcePublic($payload['tags']));
		}
		$potential->save();
		$potentialId = (int)$potential->getId();
		if ($potentialId > 0) {
			self::transferLeadTags($leadId, array('Potentials' => $potentialId), $ownerId);
			try {
				require_once 'modules/Leads/models/LeadProductsService.php';
				Leads_LeadProductsService::linkPotential($leadId, $potentialId);
			} catch (Exception $e) {
				// best-effort
			}
		}
		if ($potentialId <= 0) {
			return null;
		}

		self::relateRecords($leadId, self::MODULE, $potentialId, 'Potentials');
		self::storePotentialId($leadId, $potentialId);
		self::copyVerifyBestEffort($leadId, 'Potentials', $potentialId);
		return $potentialId;
	}

	/**
	 * Create an Opportunity linked to a Lead without marking the Lead converted
	 * (used when one product line is won while others stay open).
	 */
	public static function createRelatedPotential($leadId, $name, $ownerId) {
		$leadId = (int) $leadId;
		$ownerId = (int) $ownerId;
		if ($leadId <= 0) {
			return null;
		}
		$name = trim((string) $name);
		if ($name === '') {
			$name = 'Lead #' . $leadId;
		}
		if ($ownerId <= 0) {
			global $current_user;
			$ownerId = (int) $current_user->id;
		}
		$potential = Vtiger_Record_Model::getCleanInstance('Potentials');
		$potential->set('potentialname', $name);
		$potential->set('amount', 0);
		$potential->set('assigned_user_id', $ownerId);
		$potential->set('sales_stage', 'Closed Won');
		$potential->set('closingdate', date('Y-m-d'));
		$potential->set('order_category', self::defaultOrderCategory());
		$potential->save();
		$potentialId = (int) $potential->getId();
		if ($potentialId <= 0) {
			return null;
		}
		self::relateRecords($leadId, self::MODULE, $potentialId, 'Potentials');
		self::transferLeadTags($leadId, array('Potentials' => $potentialId), $ownerId);
		return $potentialId;
	}

	public static function convertLead($leadId, array $options = array()) {
		global $current_user;
		$leadId = (int)$leadId;
		if ($leadId <= 0) {
			throw new Exception('Invalid lead id.');
		}

		$status = self::getConversionStatus($leadId);
		if (!$status['canConvert']) {
			return array(
				'already_converted' => true,
				'potentialId' => $status['potentialId'],
				'redirect' => $status['potentialUrl'],
			);
		}

		$recordModel = Vtiger_Record_Model::getInstanceById($leadId, self::MODULE);
		if (method_exists($recordModel, 'isLeadConverted') && $recordModel->isLeadConverted()) {
			self::resetConvertedFlagIfNeeded($leadId);
		}

		// BA default: Contact + Opportunity. Offline GD1.1: chỉ Opp (bypass vtws_convertlead).
		$createContact = !isset($options['create_contact']) || $options['create_contact'] !== false;
		if (!$createContact) {
			return self::convertLeadToPotentialOnly($leadId, $options);
		}
		$modules = isset($options['modules']) && is_array($options['modules'])
			? $options['modules']
			: array('Contacts', 'Potentials');
		if (!in_array('Potentials', $modules, true)) {
			$modules[] = 'Potentials';
		}
		if (!in_array('Contacts', $modules, true)) {
			$modules[] = 'Contacts';
		}
		$createAccount = !empty($options['create_account']);
		$orderCategory = self::resolveOrderCategory(isset($options['order_category']) ? $options['order_category'] : '');

		$assignId = isset($options['assigned_user_id']) ? (int)$options['assigned_user_id'] : 0;
		if ($assignId <= 0) {
			$assignId = (int) $recordModel->get('assigned_user_id');
		}
		if ($assignId <= 0 && !empty($current_user->id)) {
			$assignId = (int) $current_user->id;
		}
		$entityValues = array(
			'transferRelatedRecordsTo' => 'Contacts',
			'assignedTo' => vtws_getWebserviceEntityId(vtws_getOwnerType($assignId), $assignId),
			'leadId' => vtws_getWebserviceEntityId(self::MODULE, $leadId),
			'imageAttachmentId' => '',
			'entities' => array(),
		);

		$convertLeadFields = $recordModel->getConvertLeadFields();
		// Create modules explicitly requested (default: Contacts + Potentials; Accounts optional).
		foreach (array('Accounts', 'Contacts', 'Potentials') as $module) {
			if (!vtlib_isModuleActive($module) || !in_array($module, $modules, true)) {
				continue;
			}
			if ($module === 'Accounts' && !$createAccount) {
				continue;
			}
			$entityValues['entities'][$module] = array(
				'create' => true,
				'name' => $module,
				'source' => 'CRM',
			);
			if ($module === 'Accounts') {
				$company = trim((string)$recordModel->get('company'));
				$entityValues['entities'][$module]['accountname'] =
					($company === '' || $company === '-')
						? self::composeLeadFullName($recordModel)
						: $company;
			}
			if (empty($convertLeadFields[$module])) {
				if ($module === 'Potentials') {
					$entityValues['entities'][$module]['order_category'] = $orderCategory;
				}
				continue;
			}
			foreach ($convertLeadFields[$module] as $fieldModel) {
				$fieldName = $fieldModel->getName();
				if ($module === 'Potentials' && $fieldName === 'order_category') {
					continue;
				}
				$fieldValue = self::defaultConvertValue($recordModel, $fieldModel, $module, $orderCategory);
				if ($fieldValue === null || $fieldValue === '') {
					continue;
				}
				if ($fieldModel->getFieldDataType() === 'currency') {
					if ($fieldModel->get('uitype') == 72) {
						$fieldValue = Vtiger_Currency_UIType::convertToDBFormat($fieldValue, null, true);
					} else {
						$fieldValue = Vtiger_Currency_UIType::convertToDBFormat($fieldValue);
					}
				} elseif ($fieldModel->getFieldDataType() === 'date') {
					$fieldValue = DateTimeField::convertToDBFormat($fieldValue);
				} elseif ($fieldModel->getFieldDataType() === 'owner' && $fieldValue) {
					$ids = vtws_getIdComponents($fieldValue);
					if (php7_count($ids) === 1) {
						$fieldValue = vtws_getWebserviceEntityId(vtws_getOwnerType($fieldValue), $fieldValue);
					}
				} elseif ($fieldModel->getFieldDataType() === 'reference' && $fieldValue) {
					$ids = vtws_getIdComponents($fieldValue);
					if (php7_count($ids) === 1) {
						$fieldValue = vtws_getWebserviceEntityId(getSalesEntityType($fieldValue), $fieldValue);
					}
				}
				$entityValues['entities'][$module][$fieldName] = $fieldValue;
			}
			if ($module === 'Potentials') {
				$entityValues['entities'][$module]['order_category'] = $orderCategory;
			}
		}

		// Ensure Potentials has sane defaults for mandatory fields even if mapping is incomplete.
		if (!empty($entityValues['entities']['Potentials']) && is_array($entityValues['entities']['Potentials'])) {
			self::fillPotentialDefaults($entityValues['entities']['Potentials'], $recordModel, $orderCategory, $assignId);
		}

		try {
			$result = vtws_convertlead($entityValues, $current_user);
		} catch (Exception $e) {
			error_log('[MK_LEAD_CONVERT] vtws_convertlead exception: ' . $e->getMessage());
			error_log('[MK_LEAD_CONVERT] entities keys: ' . implode(',', array_keys($entityValues['entities'])));
			throw new Exception($e->getMessage());
		}
		if (empty($result) || !is_array($result)) {
			$missing = self::validatePotentialMandatory(isset($entityValues['entities']['Potentials']) ? $entityValues['entities']['Potentials'] : array());
			if (!empty($missing)) {
				throw new Exception('Thiếu field bắt buộc của Cơ hội: ' . implode(', ', $missing));
			}
			throw new Exception('Convert lead failed (empty result). Kiểm tra field bắt buộc Contact/Opportunity.');
		}
		if (empty($result['Contacts'])) {
			throw new Exception('Convert lead failed: Contact không được tạo.');
		}
		if (empty($result['Potentials'])) {
			$missing = self::validatePotentialMandatory(isset($entityValues['entities']['Potentials']) ? $entityValues['entities']['Potentials'] : array());
			if (!empty($missing)) {
				throw new Exception('Thiếu field bắt buộc của Cơ hội: ' . implode(', ', $missing));
			}
			throw new Exception('Convert lead failed: Opportunity không được tạo.');
		}
		$potentialId = null;
		$contactId = null;
		$accountId = null;
		if (!empty($result['Potentials'])) {
			$parts = vtws_getIdComponents($result['Potentials']);
			$potentialId = (int)$parts[1];
		}
		if (!empty($result['Contacts'])) {
			$parts = vtws_getIdComponents($result['Contacts']);
			$contactId = (int)$parts[1];
		}
		if (!empty($result['Accounts'])) {
			$parts = vtws_getIdComponents($result['Accounts']);
			$accountId = (int)$parts[1];
		}
		if ($potentialId) {
			self::storePotentialId($leadId, $potentialId);
			self::copyVerifyBestEffort($leadId, 'Potentials', $potentialId);
		}
		if ($contactId) {
			self::relateRecords($leadId, self::MODULE, $contactId, 'Contacts');
			self::storeContactId($leadId, $contactId);
			self::syncLeadSegmentTagToContact($leadId, $contactId, (int)$current_user->id);
			self::copyVerifyBestEffort($leadId, 'Contacts', $contactId);
		}
		self::transferLeadTags($leadId, array(
			'Potentials' => $potentialId,
			'Contacts' => $contactId,
			'Accounts' => $accountId,
		), (int)$current_user->id);
		if ($contactId) {
			self::ensureContactCustomerCode($contactId);
		}
		if ($potentialId) {
			try {
				require_once 'modules/Leads/models/LeadProductsService.php';
				Leads_LeadProductsService::linkPotential($leadId, $potentialId);
			} catch (Exception $e) {
				// best-effort
			}
		}

		return array(
			'success' => true,
			'potentialId' => $potentialId,
			'contactId' => $contactId,
			'accountId' => $accountId,
			'redirect' => self::potentialDetailUrl($potentialId),
		);
	}

	/**
	 * Offline GD1.1: Lead → Opportunity only (không tạo Contact).
	 * Vtiger vtws_convertlead bắt buộc Contact/Account — bypass bằng tạo Opp trực tiếp.
	 */
	public static function convertLeadToPotentialOnly($leadId, array $options = array()) {
		global $current_user;
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			throw new Exception('Invalid lead id.');
		}

		$status = self::getConversionStatus($leadId);
		if (!$status['canConvert']) {
			return array(
				'already_converted' => true,
				'success' => true,
				'potentialId' => $status['potentialId'],
				'contactId' => null,
				'redirect' => $status['potentialUrl'],
			);
		}

		if (!Users_Privileges_Model::isPermitted('Potentials', 'CreateView')) {
			throw new Exception('Không có quyền tạo Cơ hội.');
		}

		$lead = Vtiger_Record_Model::getInstanceById($leadId, self::MODULE);
		if (method_exists($lead, 'isLeadConverted') && $lead->isLeadConverted()) {
			self::resetConvertedFlagIfNeeded($leadId);
		}

		$assignId = isset($options['assigned_user_id']) ? (int) $options['assigned_user_id'] : 0;
		if ($assignId <= 0) {
			$assignId = (int) $lead->get('assigned_user_id');
		}
		if ($assignId <= 0 && !empty($current_user->id)) {
			$assignId = (int) $current_user->id;
		}
		$orderCategory = self::resolveOrderCategory(isset($options['order_category']) ? $options['order_category'] : '');

		$name = self::composeLeadFullName($lead);
		if ($name === '') {
			$name = 'Lead #' . $leadId;
		}

		$potential = Vtiger_Record_Model::getCleanInstance('Potentials');
		$potential->set('mode', '');
		$potential->set('potentialname', $name);
		$potential->set('amount', 0);
		$potential->set('assigned_user_id', $assignId);
		$potential->set('sales_stage', 'Prospecting');
		$potential->set('closingdate', date('Y-m-d', strtotime('+30 days')));
		$potential->set('order_category', $orderCategory);

		$company = trim((string) $lead->get('company'));
		if ($company !== '' && $company !== '-') {
			$accountId = self::lookupAccountIdByName($company);
			if ($accountId > 0) {
				$potential->set('related_to', $accountId);
			}
		}

		$potential->save();
		$potentialId = (int) $potential->getId();
		if ($potentialId <= 0) {
			throw new Exception('Không tạo được Cơ hội.');
		}

		self::relateRecords($leadId, self::MODULE, $potentialId, 'Potentials');
		self::storePotentialId($leadId, $potentialId);
		self::copyVerifyBestEffort($leadId, 'Potentials', $potentialId);
		self::transferLeadTags($leadId, array('Potentials' => $potentialId), $assignId > 0 ? $assignId : (int) $current_user->id);
		try {
			require_once 'modules/Leads/models/LeadProductsService.php';
			Leads_LeadProductsService::linkPotential($leadId, $potentialId);
		} catch (Exception $e) {
			// best-effort
		}
		try {
			if (function_exists('vtws_transferLeadRelatedRecords')) {
				vtws_transferLeadRelatedRecords($leadId, $potentialId, 'Potentials');
			}
		} catch (Exception $e) {
			// best-effort
		}

		$adb = PearDatabase::getInstance();
		$adb->pquery('UPDATE vtiger_leaddetails SET converted = 1 WHERE leadid = ?', array($leadId));
		$adb->pquery('DELETE FROM vtiger_campaignleadrel WHERE leadid = ?', array($leadId));
		$adb->pquery('DELETE FROM vtiger_tracker WHERE item_id = ?', array($leadId));

		return array(
			'success' => true,
			'potentialId' => $potentialId,
			'contactId' => null,
			'accountId' => null,
			'redirect' => self::potentialDetailUrl($potentialId),
		);
	}

	/**
	 * GD 1.2 Online: Lead → Contact only (không tạo Opp).
	 * Idempotent nếu đã có contact_id trên profile.
	 */
	public static function convertLeadToContactOnly($leadId, array $options = array()) {
		global $current_user;
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			throw new Exception('Invalid lead id.');
		}

		$existing = self::getLinkedContactId($leadId, true);
		if ($existing) {
			$adb = PearDatabase::getInstance();
			$adb->pquery('UPDATE vtiger_leaddetails SET converted = 1 WHERE leadid = ?', array($leadId));
			self::syncLeadProfileExtrasToContact($leadId, (int) $existing);
			try {
				require_once 'modules/Leads/models/SalesVerifyService.php';
				Leads_SalesVerifyService::copyLeadVerifyOnto($leadId, 'Contacts', (int) $existing);
			} catch (Exception $e) {
				// best-effort
			}
			return array(
				'success' => true,
				'contactId' => $existing,
				'already' => true,
				'redirect' => 'index.php?module=Contacts&view=List&app=SALES',
			);
		}

		if (!Users_Privileges_Model::isPermitted('Contacts', 'CreateView')) {
			throw new Exception('Không có quyền tạo Khách hàng.');
		}

		$lead = Vtiger_Record_Model::getInstanceById($leadId, self::MODULE);
		$assignId = isset($options['assigned_user_id']) ? (int) $options['assigned_user_id'] : 0;
		if ($assignId <= 0) {
			$assignId = (int) $lead->get('assigned_user_id');
		}
		if ($assignId <= 0 && !empty($current_user->id)) {
			$assignId = (int) $current_user->id;
		}

		$firstname = self::decodeLeadField(trim((string) $lead->get('firstname')));
		$lastname = self::decodeLeadField(trim((string) $lead->get('lastname')));
		if ($lastname === '' && $firstname === '') {
			$lastname = 'Khách hàng #' . $leadId;
		} elseif ($lastname === '') {
			$lastname = $firstname;
			$firstname = '';
		}

		$contact = Vtiger_Record_Model::getCleanInstance('Contacts');
		$contact->set('mode', '');
		$contact->set('lastname', $lastname);
		if ($firstname !== '' && $firstname !== '.') {
			$contact->set('firstname', $firstname);
		}
		$contact->set('assigned_user_id', $assignId);

		$email = self::decodeLeadField(trim((string) $lead->get('email')));
		if ($email !== '') {
			$contact->set('email', $email);
		}
		$phone = self::decodeLeadField(trim((string) $lead->get('phone')));
		if ($phone !== '') {
			$contact->set('phone', $phone);
		}
		$mobile = self::decodeLeadField(trim((string) $lead->get('mobile')));
		if ($mobile !== '') {
			$contact->set('mobile', $mobile);
		}

		$addr = self::resolveLeadAddressFields($leadId, $lead);
		if ($addr['street'] !== '') {
			$contact->set('mailingstreet', $addr['street']);
		}
		if ($addr['city'] !== '') {
			$contact->set('mailingcity', $addr['city']);
		}

		$contact->save();
		$contactId = (int) $contact->getId();
		if ($contactId <= 0) {
			throw new Exception('Không tạo được Contact.');
		}

		self::relateRecords($leadId, self::MODULE, $contactId, 'Contacts');
		self::storeContactId($leadId, $contactId);
		self::syncLeadSegmentTagToContact($leadId, $contactId, $assignId > 0 ? $assignId : (int) $current_user->id);
		self::transferLeadTags($leadId, array('Contacts' => $contactId), $assignId > 0 ? $assignId : (int) $current_user->id);
		self::syncLeadProfileExtrasToContact($leadId, $contactId, $addr);
		self::ensureContactCustomerCode($contactId);
		try {
			require_once 'modules/Leads/models/SalesVerifyService.php';
			Leads_SalesVerifyService::copyLeadVerifyOnto($leadId, 'Contacts', $contactId);
		} catch (Exception $e) {
			// best-effort
		}

		$adb = PearDatabase::getInstance();
		$adb->pquery('UPDATE vtiger_leaddetails SET converted = 1 WHERE leadid = ?', array($leadId));

		return array(
			'success' => true,
			'contactId' => $contactId,
			'redirect' => 'index.php?module=Contacts&view=List&app=SALES',
		);
	}

	/**
	 * Lead → Accounts only (Danh sách chủ quán). Không cần xác minh sales.
	 */
	public static function convertLeadToAccountOnly($leadId, array $options = array()) {
		global $current_user;
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			throw new Exception('Invalid lead id.');
		}
		if (!Users_Privileges_Model::isPermitted('Accounts', 'CreateView')) {
			throw new Exception('Không có quyền tạo Chủ quán.');
		}

		$lead = Vtiger_Record_Model::getInstanceById($leadId, self::MODULE);
		$phone = preg_replace('/\D+/', '', self::decodeLeadField(trim((string) $lead->get('phone'))));
		if ($phone === '') {
			$phone = preg_replace('/\D+/', '', self::decodeLeadField(trim((string) $lead->get('mobile'))));
		}
		$existing = self::findAccountIdByPhone($phone);
		if ($existing > 0) {
			self::relateRecords($leadId, self::MODULE, $existing, 'Accounts');
			$adb = PearDatabase::getInstance();
			$adb->pquery('UPDATE vtiger_leaddetails SET converted = 1 WHERE leadid = ?', array($leadId));
			return array(
				'success' => true,
				'accountId' => $existing,
				'already' => true,
				'redirect' => 'index.php?module=Accounts&view=List&app=SALES',
			);
		}

		$assignId = isset($options['assigned_user_id']) ? (int) $options['assigned_user_id'] : 0;
		if ($assignId <= 0) {
			$assignId = (int) $lead->get('assigned_user_id');
		}
		if ($assignId <= 0 && !empty($current_user->id)) {
			$assignId = (int) $current_user->id;
		}

		$company = self::decodeLeadField(trim((string) $lead->get('company')));
		$name = self::composeLeadFullName($lead);
		$accountName = ($company !== '' && $company !== '-') ? $company : $name;
		if ($accountName === '') {
			$accountName = 'Chủ quán #' . $leadId;
		}

		$account = Vtiger_Record_Model::getCleanInstance('Accounts');
		$account->set('mode', '');
		$account->set('accountname', $accountName);
		$account->set('assigned_user_id', $assignId);
		$email = self::decodeLeadField(trim((string) $lead->get('email')));
		if ($email !== '') {
			$account->set('email1', $email);
		}
		if ($phone !== '') {
			$account->set('phone', $phone);
		}
		$addr = self::resolveLeadAddressFields($leadId, $lead);
		if ($addr['street'] !== '') {
			$account->set('bill_street', $addr['street']);
			$account->set('tb_store_address', $addr['street']);
		}
		$account->save();
		$accountId = (int) $account->getId();
		if ($accountId <= 0) {
			throw new Exception('Không tạo được Chủ quán.');
		}

		self::relateRecords($leadId, self::MODULE, $accountId, 'Accounts');
		self::transferLeadTags($leadId, array('Accounts' => $accountId), $assignId > 0 ? $assignId : (int) $current_user->id);

		try {
			require_once 'modules/Accounts/models/ModernService.php';
			$profile = array(
				'franchise_status' => 'Đang chăm sóc',
				'business_note' => $addr['street'],
			);
			if ($addr['business_model'] !== '') {
				$profile['customer_type'] = '';
			}
			Accounts_ModernService::upsertProfileFields($accountId, $profile);
		} catch (Exception $e) {
			// best-effort
		}

		$adb = PearDatabase::getInstance();
		$adb->pquery('UPDATE vtiger_leaddetails SET converted = 1 WHERE leadid = ?', array($leadId));

		return array(
			'success' => true,
			'accountId' => $accountId,
			'redirect' => 'index.php?module=Accounts&view=List&app=SALES',
		);
	}

	/** Find live Account by normalized phone digits. */
	protected static function findAccountIdByPhone($phone) {
		$phone = preg_replace('/\D+/', '', (string) $phone);
		if ($phone === '') {
			return 0;
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			"SELECT a.accountid FROM vtiger_account a
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = a.accountid AND ce.deleted = 0
			 WHERE REPLACE(REPLACE(REPLACE(IFNULL(a.phone,''), ' ', ''), '-', ''), '.', '') = ?
			 LIMIT 1",
			array($phone)
		);
		if ($res && $adb->num_rows($res) > 0) {
			return (int) $adb->query_result($res, 0, 'accountid');
		}
		return 0;
	}

	/**
	 * Địa chỉ Lead: profile.address_line → leadaddress.lane; quận/huyện → mailingcity.
	 * @return array{street:string,city:string,business_model:string}
	 */
	public static function resolveLeadAddressFields($leadId, $lead = null) {
		$leadId = (int) $leadId;
		$out = array('street' => '', 'city' => '', 'business_model' => '');
		$adb = PearDatabase::getInstance();
		try {
			$pr = $adb->pquery(
				'SELECT address_line, district, business_model FROM bace_lead_profile WHERE leadid = ?',
				array($leadId)
			);
			if ($pr && $adb->num_rows($pr) > 0) {
				$out['street'] = self::decodeLeadField(trim((string) $adb->query_result($pr, 0, 'address_line')));
				$out['city'] = self::decodeLeadField(trim((string) $adb->query_result($pr, 0, 'district')));
				$out['business_model'] = trim((string) $adb->query_result($pr, 0, 'business_model'));
			}
		} catch (Exception $e) {
			// schema cũ
		}
		if ($out['street'] === '') {
			$lane = '';
			if ($lead && method_exists($lead, 'get')) {
				$lane = self::decodeLeadField(trim((string) $lead->get('lane')));
			}
			if ($lane === '') {
				$lr = $adb->pquery('SELECT lane FROM vtiger_leadaddress WHERE leadaddressid = ?', array($leadId));
				if ($lr && $adb->num_rows($lr) > 0) {
					$lane = self::decodeLeadField(trim((string) $adb->query_result($lr, 0, 'lane')));
				}
			}
			$out['street'] = $lane;
		}
		return $out;
	}

	/**
	 * Backfill địa chỉ / mô hình KD lên Contact (kể cả khi Contact đã tồn tại).
	 */
	public static function syncLeadProfileExtrasToContact($leadId, $contactId, array $addr = null) {
		$leadId = (int) $leadId;
		$contactId = (int) $contactId;
		if ($leadId <= 0 || $contactId <= 0) {
			return;
		}
		if ($addr === null) {
			$addr = self::resolveLeadAddressFields($leadId);
		}
		try {
			$contact = Vtiger_Record_Model::getInstanceById($contactId, 'Contacts');
			$dirty = false;
			$curStreet = self::decodeLeadField(trim((string) $contact->get('mailingstreet')));
			if (($curStreet === '' || $curStreet === '-' || $curStreet === '--') && $addr['street'] !== '') {
				$contact->set('mailingstreet', $addr['street']);
				$dirty = true;
			}
			$curCity = self::decodeLeadField(trim((string) $contact->get('mailingcity')));
			if (($curCity === '' || $curCity === '-' || $curCity === '--') && $addr['city'] !== '') {
				$contact->set('mailingcity', $addr['city']);
				$dirty = true;
			}
			if ($dirty) {
				$contact->set('mode', 'edit');
				$contact->save();
			}
		} catch (Exception $e) {
			// ignore address sync failure
		}
		if (!empty($addr['business_model'])) {
			try {
				require_once 'modules/Contacts/models/ModernService.php';
				Contacts_ModernService::upsertBusinessModel($contactId, $addr['business_model']);
			} catch (Exception $e) {
				// ignore
			}
		}
	}

	protected static function decodeLeadField($value) {
		if ($value === null || $value === '') {
			return '';
		}
		$text = is_string($value) ? $value : (string)$value;
		$decoded = decode_html($text);
		if ($decoded !== $text && strpos($decoded, '&') !== false) {
			$decoded = decode_html($decoded);
		}
		return $decoded;
	}

	protected static function resolveOrderCategory($value) {
		$value = trim((string)$value);
		if (in_array($value, array('Internal', 'Project'), true)) {
			return $value;
		}
		return 'Internal';
	}

	/**
	 * Same order as Leads list display (lastname + firstname).
	 * Vtiger stores given name in firstname (last token) and family+middle in lastname.
	 */
	protected static function composeLeadFullName(Vtiger_Record_Model $lead) {
		$firstname = self::decodeLeadField(trim((string)$lead->get('firstname')));
		$lastname = self::decodeLeadField(trim((string)$lead->get('lastname')));
		if ($firstname === '' || $firstname === '.') {
			return $lastname;
		}
		if ($lastname === '' || $lastname === '.') {
			return $firstname;
		}
		return trim($lastname . ' ' . $firstname);
	}

	protected static function defaultOrderCategory() {
		return 'Internal';
	}

	protected static function defaultConvertValue(Vtiger_Record_Model $lead, Vtiger_Field_Model $fieldModel, $targetModule, $orderCategory = null) {
		$fieldName = $fieldModel->getName();
		if ($targetModule === 'Potentials') {
			if ($fieldName === 'potentialname') {
				return self::composeLeadFullName($lead);
			}
			if ($fieldName === 'order_category') {
				return self::resolveOrderCategory($orderCategory);
			}
			if ($fieldName === 'amount') {
				$adb = PearDatabase::getInstance();
				$res = $adb->pquery("SELECT lead_value FROM bace_lead_profile WHERE leadid = ?", array($lead->getId()));
				if ($res && $adb->num_rows($res) > 0) {
					return (float)$adb->query_result($res, 0, 'lead_value');
				}
			}
			if ($fieldName === 'closingdate') {
				return date('Y-m-d', strtotime('+30 days'));
			}
			if ($fieldName === 'sales_stage') {
				return 'Prospecting';
			}
			if ($fieldName === 'leadsource') {
				return $lead->get('leadsource');
			}
		}
		if ($targetModule === 'Contacts') {
			if ($fieldName === 'firstname') {
				return self::decodeLeadField($lead->get('firstname'));
			}
			if ($fieldName === 'lastname') {
				return self::decodeLeadField($lead->get('lastname'));
			}
			if ($fieldName === 'email') {
				return $lead->get('email');
			}
			if ($fieldName === 'phone' || $fieldName === 'mobile') {
				return $lead->get('phone');
			}
		}
		if ($targetModule === 'Accounts' && $fieldName === 'accountname') {
			$company = trim((string)$lead->get('company'));
			return ($company === '' || $company === '-') ? self::composeLeadFullName($lead) : $company;
		}
		return $lead->get($fieldName);
	}

	public static function getLinkedLeadIdByPotential($potentialId) {
		$potentialId = (int)$potentialId;
		if ($potentialId <= 0) {
			return null;
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			"SELECT leadid FROM bace_lead_profile WHERE potential_id = ? LIMIT 1",
			array($potentialId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			$leadId = (int)$adb->query_result($res, 0, 'leadid');
			if ($leadId > 0) {
				return $leadId;
			}
		}
		$res = $adb->pquery(
			"SELECT crmid FROM vtiger_crmentityrel
			 WHERE relcrmid = ? AND relmodule = ? AND module = ?
			 ORDER BY crmid DESC LIMIT 1",
			array($potentialId, 'Potentials', 'Leads')
		);
		if ($res && $adb->num_rows($res) > 0) {
			$leadId = (int)$adb->query_result($res, 0, 'crmid');
			if ($leadId > 0) {
				return $leadId;
			}
		}
		$res = $adb->pquery(
			"SELECT relcrmid FROM vtiger_crmentityrel
			 WHERE crmid = ? AND module = ? AND relmodule = ?
			 ORDER BY relcrmid DESC LIMIT 1",
			array($potentialId, 'Potentials', 'Leads')
		);
		if ($res && $adb->num_rows($res) > 0) {
			$leadId = (int)$adb->query_result($res, 0, 'relcrmid');
			return $leadId > 0 ? $leadId : null;
		}
		return null;
	}

	public static function getLinkedPotentialId($leadId, $verifyExists = true) {
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery("SELECT potential_id FROM bace_lead_profile WHERE leadid = ?", array((int)$leadId));
		if ($res && $adb->num_rows($res) > 0) {
			$potentialId = (int)$adb->query_result($res, 0, 'potential_id');
			if ($potentialId > 0) {
				if ($verifyExists && !self::potentialRecordExists($potentialId)) {
					self::clearPotentialId($leadId);
					self::resetConvertedFlagIfNeeded($leadId);
					return null;
				}
				return $potentialId;
			}
		}
		return null;
	}

	public static function getConversionStatus($leadId) {
		$leadId = (int)$leadId;
		$potentialId = self::getLinkedPotentialId($leadId, true);
		$canConvert = ($potentialId === null);
		return array(
			'converted' => !$canConvert,
			'canConvert' => $canConvert,
			'potentialId' => $potentialId,
			'potentialUrl' => self::potentialDetailUrl($potentialId),
		);
	}

	public static function potentialRecordExists($potentialId) {
		$potentialId = (int)$potentialId;
		if ($potentialId <= 0) {
			return false;
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			"SELECT 1 FROM vtiger_crmentity WHERE crmid = ? AND setype = 'Potentials' AND deleted = 0",
			array($potentialId)
		);
		return $res && $adb->num_rows($res) > 0;
	}

	public static function clearPotentialId($leadId) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			"UPDATE bace_lead_profile SET potential_id = NULL WHERE leadid = ?",
			array((int)$leadId)
		);
	}

	public static function resetConvertedFlagIfNeeded($leadId) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			"UPDATE vtiger_leaddetails SET converted = 0 WHERE leadid = ? AND converted = 1",
			array((int)$leadId)
		);
	}

	protected static function copyVerifyBestEffort($leadId, $module, $recordId) {
		try {
			require_once 'modules/Leads/models/SalesVerifyService.php';
			Leads_SalesVerifyService::copyLeadVerifyOnto($leadId, $module, $recordId);
		} catch (Exception $e) {
			// best-effort
		}
	}

	public static function storePotentialId($leadId, $potentialId) {
		$adb = PearDatabase::getInstance();
		$leadId = (int)$leadId;
		$potentialId = (int)$potentialId;
		$adb->pquery(
			"UPDATE bace_lead_profile SET potential_id = ? WHERE leadid = ?",
			array($potentialId, $leadId)
		);
		if ($leadId > 0 && $potentialId > 0) {
			self::syncLeadProfileExtrasToPotential($leadId, $potentialId);
		}
	}

	/**
	 * Copy địa chỉ / quận / mô hình KD từ Lead sang Opp khi link convert.
	 */
	public static function syncLeadProfileExtrasToPotential($leadId, $potentialId) {
		$leadId = (int) $leadId;
		$potentialId = (int) $potentialId;
		if ($leadId <= 0 || $potentialId <= 0) {
			return;
		}
		$addr = self::resolveLeadAddressFields($leadId);
		try {
			require_once 'modules/Potentials/models/ModernService.php';
			if (!empty($addr['business_model'])) {
				Potentials_ModernService::saveInlineBusinessModel($potentialId, $addr['business_model']);
			}
			$street = isset($addr['street']) ? trim((string) $addr['street']) : '';
			$district = isset($addr['city']) ? trim((string) $addr['city']) : '';
			if ($street !== '' || $district !== '') {
				Potentials_ModernService::upsertProfileAddress($potentialId, $district, $street);
			}
			$phone = '';
			$adb = PearDatabase::getInstance();
			$ph = $adb->pquery(
				'SELECT phone, mobile FROM vtiger_leadaddress WHERE leadaddressid = ?',
				array($leadId)
			);
			if ($ph && $adb->num_rows($ph) > 0) {
				$phone = self::decodeLeadField(trim((string) $adb->query_result($ph, 0, 'phone')));
				if ($phone === '' || $phone === '--') {
					$phone = self::decodeLeadField(trim((string) $adb->query_result($ph, 0, 'mobile')));
				}
			}
			if ($phone !== '' && $phone !== '--') {
				Potentials_ModernService::saveProfilePhone($potentialId, $phone);
			}
		} catch (Exception $e) {
			// best-effort copy
		}
	}

	public static function storeContactId($leadId, $contactId) {
		$leadId = (int)$leadId;
		$contactId = (int)$contactId;
		if ($leadId <= 0 || $contactId <= 0) {
			return;
		}
		$adb = PearDatabase::getInstance();
		require_once 'modules/Leads/models/ModernService.php';
		Leads_ModernService::installSchema($adb);
		$adb->pquery(
			"UPDATE bace_lead_profile SET contact_id = ? WHERE leadid = ?",
			array($contactId, $leadId)
		);
		try {
			$res = $adb->pquery('SELECT business_model FROM bace_lead_profile WHERE leadid = ?', array($leadId));
			$biz = ($res && $adb->num_rows($res) > 0) ? $adb->query_result($res, 0, 'business_model') : '';
			if ($biz !== '' && $biz !== null) {
				require_once 'modules/Contacts/models/ModernService.php';
				Contacts_ModernService::upsertBusinessModel($contactId, $biz);
			}
		} catch (Exception $e) {
			// best-effort copy
		}
	}

	public static function getLinkedPotentialIdsByContact($contactId) {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			return array();
		}
		$adb = PearDatabase::getInstance();
		$ids = array();

		$res = $adb->pquery(
			"SELECT p.potentialid FROM vtiger_potential p
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.potentialid AND ce.deleted = 0
			 WHERE p.contact_id = ?",
			array($contactId)
		);
		if ($res) {
			$count = $adb->num_rows($res);
			for ($i = 0; $i < $count; $i++) {
				$ids[] = (int)$adb->query_result($res, $i, 'potentialid');
			}
		}

		$res = $adb->pquery(
			"SELECT potentialid FROM vtiger_contpotentialrel WHERE contactid = ?",
			array($contactId)
		);
		if ($res) {
			$count = $adb->num_rows($res);
			for ($i = 0; $i < $count; $i++) {
				$ids[] = (int)$adb->query_result($res, $i, 'potentialid');
			}
		}

		return array_values(array_unique(array_filter($ids)));
	}

	public static function potentialsListUrl() {
		return 'index.php?module=Potentials&view=List&app=SALES';
	}

	/**
	 * Post-convert navigation target (Opp list — not detail).
	 * $potentialId kept for call-site compatibility.
	 */
	public static function potentialDetailUrl($potentialId) {
		return self::potentialsListUrl();
	}

	protected static function relateRecords($crmid, $module, $relcrmid, $relmodule) {
		$adb = PearDatabase::getInstance();
		$exists = $adb->pquery(
			"SELECT 1 FROM vtiger_crmentityrel WHERE crmid = ? AND module = ? AND relcrmid = ? AND relmodule = ?",
			array((int)$crmid, $module, (int)$relcrmid, $relmodule)
		);
		if ($exists && $adb->num_rows($exists) > 0) {
			return;
		}
		$adb->pquery(
			"INSERT INTO vtiger_crmentityrel(crmid, module, relcrmid, relmodule) VALUES(?,?,?,?)",
			array((int)$crmid, $module, (int)$relcrmid, $relmodule)
		);
	}

	protected static function fillPotentialDefaults(array &$potentialEntity, Vtiger_Record_Model $lead, $orderCategory, $assignId) {
		// Always use list display order (lastname + firstname), never firstname-first.
		$name = self::composeLeadFullName($lead);
		if ($name === '') {
			$name = 'Lead #' . (int)$lead->getId();
		}
		$potentialEntity['potentialname'] = $name;
		if (empty($potentialEntity['closingdate'])) {
			$potentialEntity['closingdate'] = date('Y-m-d', strtotime('+30 days'));
		}
		if (empty($potentialEntity['sales_stage'])) {
			$potentialEntity['sales_stage'] = 'Prospecting';
		}
		if (empty($potentialEntity['order_category'])) {
			$potentialEntity['order_category'] = self::resolveOrderCategory($orderCategory);
		}

		// Best-effort: if Opportunity requires Organization (related_to) but we don't want to create a new Account,
		// try to match an existing Account by Lead company name.
		if (empty($potentialEntity['related_to'])) {
			$company = trim((string)$lead->get('company'));
			if ($company !== '' && $company !== '-') {
				$accountId = self::lookupAccountIdByName($company);
				if ($accountId > 0) {
					$potentialEntity['related_to'] = vtws_getWebserviceEntityId('Accounts', $accountId);
				}
			}
		}

		// Fill any other mandatory fields with safe defaults if possible.
		try {
			$potentialModule = Vtiger_Module_Model::getInstance('Potentials');
			if ($potentialModule) {
				$fields = $potentialModule->getFields();
				foreach ($fields as $fname => $fmodel) {
					if (!$fmodel || !$fmodel->isMandatory()) {
						continue;
					}
					if (isset($potentialEntity[$fname]) && $potentialEntity[$fname] !== '' && $potentialEntity[$fname] !== null) {
						continue;
					}
					$type = $fmodel->getFieldDataType();
					if ($type === 'date') {
						$potentialEntity[$fname] = date('Y-m-d', strtotime('+30 days'));
						continue;
					}
					if ($type === 'owner') {
						$potentialEntity[$fname] = (int)$assignId;
						continue;
					}
					if ($type === 'picklist' || $type === 'multipicklist') {
						$vals = $fmodel->getPicklistValues();
						if (!empty($vals) && is_array($vals)) {
							foreach ($vals as $pv) {
								if ($pv !== '' && $pv !== null) {
									$potentialEntity[$fname] = $pv;
									break;
								}
							}
						}
						continue;
					}
					if ($type === 'currency' || $type === 'integer' || $type === 'double') {
						$potentialEntity[$fname] = 0;
						continue;
					}
					if ($type === 'string' || $type === 'text') {
						$potentialEntity[$fname] = $potentialEntity['potentialname'];
						continue;
					}
				}
			}
		} catch (Exception $e) {
			// ignore
		}
	}

	protected static function lookupAccountIdByName($accountName) {
		$accountName = trim((string)$accountName);
		if ($accountName === '') {
			return 0;
		}
		$db = PearDatabase::getInstance();
		$res = $db->pquery(
			'SELECT vtiger_account.accountid
			 FROM vtiger_account
			 INNER JOIN vtiger_crmentity ON vtiger_crmentity.crmid = vtiger_account.accountid
			 WHERE vtiger_crmentity.deleted = 0 AND vtiger_account.accountname = ?
			 LIMIT 1',
			array($accountName)
		);
		if ($res && $db->num_rows($res) > 0) {
			return (int)$db->query_result($res, 0, 'accountid');
		}
		return 0;
	}

	protected static function validatePotentialMandatory(array $potentialEntity) {
		$labels = array();
		try {
			$potentialModule = Vtiger_Module_Model::getInstance('Potentials');
			if (!$potentialModule) {
				return $labels;
			}
			$fields = $potentialModule->getFields();
			foreach ($fields as $fname => $fmodel) {
				if (!$fmodel || !$fmodel->isMandatory()) {
					continue;
				}
				if (!isset($potentialEntity[$fname]) || $potentialEntity[$fname] === null || $potentialEntity[$fname] === '') {
					$labels[] = vtranslate($fmodel->get('label'), 'Potentials');
				}
			}
		} catch (Exception $e) {
			// ignore
		}
		return $labels;
	}

	public static function getLinkedContactId($leadId, $verifyExists = true) {
		$leadId = (int)$leadId;
		if ($leadId <= 0) {
			return null;
		}
		$adb = PearDatabase::getInstance();
		require_once 'modules/Leads/models/ModernService.php';
		Leads_ModernService::installSchema($adb);
		$res = $adb->pquery(
			'SELECT contact_id FROM bace_lead_profile WHERE leadid = ? LIMIT 1',
			array($leadId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return null;
		}
		$contactId = (int)$adb->query_result($res, 0, 'contact_id');
		if ($contactId <= 0) {
			return null;
		}
		if ($verifyExists) {
			$check = $adb->pquery(
				"SELECT 1 FROM vtiger_crmentity WHERE crmid = ? AND setype = 'Contacts' AND deleted = 0",
				array($contactId)
			);
			if (!$check || $adb->num_rows($check) < 1) {
				return null;
			}
		}
		return $contactId;
	}

	/**
	 * Đồng bộ tag catalog từ Lead sang Opp + Contact liên kết (thêm + gỡ tag catalog).
	 */
	public static function syncRelatedTagsFromLead($leadId, $userId = null) {
		global $current_user;
		$leadId = (int)$leadId;
		if ($leadId <= 0) {
			return;
		}
		if ($userId === null || (int)$userId <= 0) {
			$userId = (int)$current_user->id;
		}
		require_once 'modules/Vtiger/models/Tag.php';
		require_once 'modules/Potentials/helpers/OppTagCatalog.php';
		require_once 'modules/Contacts/helpers/ContactTagCatalog.php';

		$leadTags = Vtiger_Tag_Model::getAllAccessible($userId, self::MODULE, $leadId);
		if (!is_array($leadTags)) {
			$leadTags = array();
		}

		$potentialId = self::getLinkedPotentialId($leadId, true);
		if ($potentialId) {
			self::replaceCatalogTagsOnModule($leadTags, $potentialId, 'Potentials', 'Potentials_OppTagCatalog', $userId);
		}

		$contactId = self::getLinkedContactId($leadId, true);
		if ($contactId) {
			self::replaceCatalogTagsOnModule($leadTags, $contactId, 'Contacts', 'Contacts_ContactTagCatalog', $userId);
			self::syncLeadSegmentTagToContact($leadId, $contactId, $userId);
		}
	}

	protected static function replaceCatalogTagsOnModule(array $leadTagModels, $recordId, $module, $catalogClass, $userId) {
		$recordId = (int)$recordId;
		if ($recordId <= 0) {
			return;
		}
		require_once 'modules/Vtiger/models/Tag.php';
		$targetIds = $catalogClass::filterTagModelIds($leadTagModels);
		$targetIds = array_values(array_unique(array_map('intval', $targetIds)));

		$existing = Vtiger_Tag_Model::getAllAccessible($userId, $module, $recordId);
		$existingIds = array_map('intval', array_keys($existing));

		$toRemove = array();
		foreach ($existing as $tagId => $tagModel) {
			$name = is_object($tagModel) && method_exists($tagModel, 'getName') ? $tagModel->getName() : '';
			if ($catalogClass::isAllowed($name) && !in_array((int)$tagId, $targetIds, true)) {
				$toRemove[] = (int)$tagId;
			}
		}
		$toAdd = array_values(array_diff($targetIds, $existingIds));

		if (!empty($toAdd)) {
			Vtiger_Tag_Model::saveForRecord($recordId, $toAdd, $userId, $module);
		}
		if (!empty($toRemove)) {
			Vtiger_Tag_Model::deleteForRecord($recordId, $toRemove, $userId, $module);
		}
	}

	/**
	 * Sheet lead → đảm bảo tag nguồn other (Khác) trước khi chuyển Opp/KH.
	 */
	protected static function ensureSheetSourceTagOnLead($leadId, $userId = null) {
		$leadId = (int) $leadId;
		if ($leadId <= 0) {
			return;
		}
		$adb = PearDatabase::getInstance();
		$res = $adb->pquery(
			'SELECT sheet_source FROM bace_lead_profile WHERE leadid = ?',
			array($leadId)
		);
		if (!$res || $adb->num_rows($res) < 1 || !(int) $adb->query_result($res, 0, 'sheet_source')) {
			return;
		}
		global $current_user;
		if ($userId === null || (int) $userId <= 0) {
			$userId = !empty($current_user->id) ? (int) $current_user->id : 0;
		}
		require_once 'modules/Vtiger/models/Tag.php';
		require_once 'modules/Leads/models/ModernService.php';
		$models = Vtiger_Tag_Model::getAllAccessible($userId, self::MODULE, $leadId);
		$names = array();
		if (is_array($models)) {
			foreach ($models as $m) {
				if (is_object($m) && method_exists($m, 'getName')) {
					$names[] = $m->getName();
				}
			}
		}
		$next = Leads_ModernService::ensureSourceTag($names, 'other');
		require_once 'modules/Leads/models/OfflineGd11Service.php';
		$next = Leads_OfflineGd11Service::ensureProgramTag($next);
		Leads_ModernService::syncTagsPublic($leadId, $next, $userId);
	}

	/**
	 * Mã khách chuẩn cho Contact sau khi convert Lead:
	 * KL_{tên}_{4 số ĐT} hoặc MIUTEA_{tên}_{4 số ĐT} (nếu khách thuộc nhóm miutea).
	 */
	public static function ensureContactCustomerCode($contactId) {
		$contactId = (int) $contactId;
		if ($contactId <= 0) {
			return '';
		}
		try {
			require_once 'modules/Contacts/helpers/CustomerCodeHelper.php';
			return Contacts_CustomerCodeHelper::ensureContactCode($contactId);
		} catch (Exception $e) {
			return '';
		} catch (Throwable $e) {
			return '';
		}
	}

	/**
	 * Copy freetags from Lead to converted entities (Opportunity, Contact, Account).
	 * Opportunity & Contact receive BA-filtered tags only (Excel categories).
	 */
	public static function transferLeadTags($leadId, array $targetsByModule, $userId = null) {
		$leadId = (int)$leadId;
		if ($leadId <= 0) {
			return;
		}
		global $current_user;
		if ($userId === null || (int)$userId <= 0) {
			$userId = (int)$current_user->id;
		}
		try {
			self::ensureSheetSourceTagOnLead($leadId, $userId);
		} catch (Exception $e) {
			// best-effort
		}
		require_once 'modules/Vtiger/models/Tag.php';
		$tagModels = Vtiger_Tag_Model::getAllAccessible($userId, self::MODULE, $leadId);
		if (empty($tagModels)) {
			return;
		}
		require_once 'modules/Potentials/helpers/OppTagCatalog.php';
		require_once 'modules/Contacts/helpers/ContactTagCatalog.php';
		$allTagIds = array_keys($tagModels);
		$oppTagIds = Potentials_OppTagCatalog::filterTagModelIds($tagModels);
		$contactTagIds = Contacts_ContactTagCatalog::filterTagModelIds($tagModels);

		foreach ($targetsByModule as $module => $recordId) {
			$recordId = (int)$recordId;
			if ($recordId <= 0 || empty($module)) {
				continue;
			}
			if ($module === 'Potentials') {
				$tagIds = $oppTagIds;
			} elseif ($module === 'Contacts') {
				$tagIds = $contactTagIds;
			} else {
				$tagIds = $allTagIds;
			}
			if (empty($tagIds)) {
				continue;
			}
			Vtiger_Tag_Model::saveForRecord($recordId, $tagIds, $userId, $module);
		}
	}

	/**
	 * Backfill BA-filtered tags from linked Lead onto Opportunity (detail view / repair).
	 */
	public static function syncFilteredTagsToPotential($leadId, $potentialId, $userId = null) {
		$leadId = (int)$leadId;
		$potentialId = (int)$potentialId;
		if ($leadId <= 0 || $potentialId <= 0) {
			return 0;
		}
		global $current_user;
		if ($userId === null || (int)$userId <= 0) {
			$userId = (int)$current_user->id;
		}
		require_once 'modules/Vtiger/models/Tag.php';
		require_once 'modules/Potentials/helpers/OppTagCatalog.php';

		$leadTags = Vtiger_Tag_Model::getAllAccessible($userId, self::MODULE, $leadId);
		if (empty($leadTags)) {
			return 0;
		}
		$filteredIds = Potentials_OppTagCatalog::filterTagModelIds($leadTags);
		if (empty($filteredIds)) {
			return 0;
		}

		$oppTags = Vtiger_Tag_Model::getAllAccessible($userId, 'Potentials', $potentialId);
		$existingOppIds = array_map('intval', array_keys($oppTags));
		$toAdd = array_values(array_diff($filteredIds, $existingOppIds));
		if (empty($toAdd)) {
			return 0;
		}
		Vtiger_Tag_Model::saveForRecord($potentialId, $toAdd, $userId, 'Potentials');
		return count($toAdd);
	}

	/**
	 * When viewing Opportunity detail, ensure tags from linked Lead are present.
	 */
	public static function ensurePotentialTagsFromLead($potentialId, $userId = null) {
		$potentialId = (int)$potentialId;
		if ($potentialId <= 0) {
			return 0;
		}
		$leadId = self::getLinkedLeadIdByPotential($potentialId);
		if (!$leadId) {
			return 0;
		}
		return self::syncFilteredTagsToPotential($leadId, $potentialId, $userId);
	}

	public static function getLinkedLeadIdByContact($contactId) {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			return null;
		}
		$adb = PearDatabase::getInstance();

		$res = $adb->pquery(
			"SELECT leadid FROM bace_lead_profile WHERE contact_id = ? AND leadid > 0 ORDER BY leadid DESC LIMIT 1",
			array($contactId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			$leadId = (int)$adb->query_result($res, 0, 'leadid');
			if ($leadId > 0) {
				return $leadId;
			}
		}

		$res = $adb->pquery(
			"SELECT crmid FROM vtiger_crmentityrel
			 WHERE relcrmid = ? AND relmodule = ? AND module = ?
			 ORDER BY crmid DESC LIMIT 1",
			array($contactId, 'Contacts', 'Leads')
		);
		if ($res && $adb->num_rows($res) > 0) {
			$leadId = (int)$adb->query_result($res, 0, 'crmid');
			if ($leadId > 0) {
				return $leadId;
			}
		}
		$res = $adb->pquery(
			"SELECT relcrmid FROM vtiger_crmentityrel
			 WHERE crmid = ? AND module = ? AND relmodule = ?
			 ORDER BY relcrmid DESC LIMIT 1",
			array($contactId, 'Contacts', 'Leads')
		);
		if ($res && $adb->num_rows($res) > 0) {
			$leadId = (int)$adb->query_result($res, 0, 'relcrmid');
			if ($leadId > 0) {
				return $leadId;
			}
		}

		$res = $adb->pquery(
			"SELECT lp.leadid FROM bace_lead_profile lp
			 INNER JOIN vtiger_potential p ON p.potentialid = lp.potential_id
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = p.potentialid AND ce.deleted = 0
			 WHERE p.contact_id = ? AND lp.leadid > 0
			 ORDER BY lp.leadid DESC LIMIT 1",
			array($contactId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			$leadId = (int)$adb->query_result($res, 0, 'leadid');
			if ($leadId > 0) {
				return $leadId;
			}
		}

		$res = $adb->pquery(
			"SELECT lp.leadid FROM bace_lead_profile lp
			 INNER JOIN vtiger_contpotentialrel cpr ON cpr.potentialid = lp.potential_id
			 WHERE cpr.contactid = ? AND lp.leadid > 0
			 ORDER BY lp.leadid DESC LIMIT 1",
			array($contactId)
		);
		if ($res && $adb->num_rows($res) > 0) {
			$leadId = (int)$adb->query_result($res, 0, 'leadid');
			return $leadId > 0 ? $leadId : null;
		}

		return null;
	}

	public static function syncContactTagsFromPotentials($contactId, $userId = null) {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			return 0;
		}
		global $current_user;
		if ($userId === null || (int)$userId <= 0) {
			$userId = (int)$current_user->id;
		}
		require_once 'modules/Vtiger/models/Tag.php';
		require_once 'modules/Contacts/helpers/ContactTagCatalog.php';

		$potentialIds = self::getLinkedPotentialIdsByContact($contactId);
		if (empty($potentialIds)) {
			return 0;
		}

		$contactTags = Vtiger_Tag_Model::getAllAccessible($userId, 'Contacts', $contactId);
		$existingIds = array_map('intval', array_keys($contactTags));
		$toAdd = array();

		foreach ($potentialIds as $potentialId) {
			$oppTags = Vtiger_Tag_Model::getAllAccessible($userId, 'Potentials', (int)$potentialId);
			if (empty($oppTags)) {
				continue;
			}
			$allowedIds = Contacts_ContactTagCatalog::filterTagModelIds($oppTags);
			foreach ($allowedIds as $tagId) {
				if (!in_array((int)$tagId, $existingIds, true) && !in_array((int)$tagId, $toAdd, true)) {
					$toAdd[] = (int)$tagId;
				}
			}
		}

		if (empty($toAdd)) {
			return 0;
		}
		Vtiger_Tag_Model::saveForRecord($contactId, $toAdd, $userId, 'Contacts');
		return count($toAdd);
	}

	/**
	 * Backfill BA-filtered Contact tags from linked Lead.
	 */
	public static function syncFilteredTagsToContact($leadId, $contactId, $userId = null) {
		$leadId = (int)$leadId;
		$contactId = (int)$contactId;
		if ($leadId <= 0 || $contactId <= 0) {
			return 0;
		}
		global $current_user;
		if ($userId === null || (int)$userId <= 0) {
			$userId = (int)$current_user->id;
		}
		require_once 'modules/Vtiger/models/Tag.php';
		require_once 'modules/Contacts/helpers/ContactTagCatalog.php';

		$leadTags = Vtiger_Tag_Model::getAllAccessible($userId, self::MODULE, $leadId);
		if (empty($leadTags)) {
			return 0;
		}
		$filteredIds = Contacts_ContactTagCatalog::filterTagModelIds($leadTags);
		if (empty($filteredIds)) {
			return 0;
		}

		$contactTags = Vtiger_Tag_Model::getAllAccessible($userId, 'Contacts', $contactId);
		$existingIds = array_map('intval', array_keys($contactTags));
		$toAdd = array_values(array_diff($filteredIds, $existingIds));
		if (empty($toAdd)) {
			return 0;
		}
		Vtiger_Tag_Model::saveForRecord($contactId, $toAdd, $userId, 'Contacts');
		return count($toAdd);
	}

	public static function ensureContactTagsFromLead($contactId, $userId = null) {
		$contactId = (int)$contactId;
		if ($contactId <= 0) {
			return 0;
		}
		require_once 'modules/Leads/models/ModernService.php';
		Leads_ModernService::installSchema(PearDatabase::getInstance());

		$added = 0;
		$leadId = self::getLinkedLeadIdByContact($contactId);
		if ($leadId) {
			self::storeContactId($leadId, $contactId);
			$added += self::syncFilteredTagsToContact($leadId, $contactId, $userId);
			$added += self::syncLeadSegmentTagToContact($leadId, $contactId, $userId);
		}
		$added += self::syncContactTagsFromPotentials($contactId, $userId);
		return $added;
	}

	/**
	 * Copy Lead Trạng thái khách (segment) onto Contact as a Loại khách tag.
	 */
	public static function syncLeadSegmentTagToContact($leadId, $contactId, $userId = null) {
		$leadId = (int)$leadId;
		$contactId = (int)$contactId;
		if ($leadId <= 0 || $contactId <= 0) {
			return 0;
		}
		global $current_user;
		if ($userId === null || (int)$userId <= 0) {
			$userId = (int)$current_user->id;
		}
		$adb = PearDatabase::getInstance();
		require_once 'modules/Leads/models/ModernService.php';
		Leads_ModernService::installSchema($adb);
		$res = $adb->pquery(
			"SELECT segment FROM bace_lead_profile WHERE leadid = ? LIMIT 1",
			array($leadId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return 0;
		}
		$segment = strtolower(trim((string)$adb->query_result($res, 0, 'segment')));
		if (!in_array($segment, array('co_quan', 'chuan_bi_mo', 'gia_dinh'), true)) {
			return 0;
		}
		require_once 'modules/Vtiger/models/Tag.php';
		require_once 'modules/Contacts/helpers/ContactTagCatalog.php';
		if (!Contacts_ContactTagCatalog::isAllowed($segment)) {
			return 0;
		}

		$tagModel = Vtiger_Tag_Model::getInstanceByName($segment, $userId);
		if (!$tagModel) {
			$tagModel = new Vtiger_Tag_Model();
			$tagModel->setName($segment)->setType(Vtiger_Tag_Model::PUBLIC_TYPE);
			$tagModel->create();
		}
		$tagId = (int)$tagModel->getId();
		if ($tagId <= 0) {
			return 0;
		}
		$contactTags = Vtiger_Tag_Model::getAllAccessible($userId, 'Contacts', $contactId);
		$existingIds = array_map('intval', array_keys($contactTags));
		if (in_array($tagId, $existingIds, true)) {
			return 0;
		}
		Vtiger_Tag_Model::saveForRecord($contactId, array($tagId), $userId, 'Contacts');
		return 1;
	}

}
