<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/
class Quotes_Save_Action extends Inventory_Save_Action {
	/**
	 * Resolve customer display name for quote subject from Opportunity.
	 * Prefer Account (related_to), then Contact.
	 */
	protected function resolveCustomerNameFromPotentialId($potentialId) {
		$potentialId = (int) $potentialId;
		if ($potentialId <= 0) {
			return '';
		}
		try {
			$potential = Vtiger_Record_Model::getInstanceById($potentialId, 'Potentials');
			if (!$potential) {
				return '';
			}
			$accountId = (int) $potential->get('related_to');
			if ($accountId > 0) {
				$account = Vtiger_Record_Model::getInstanceById($accountId, 'Accounts');
				if ($account) {
					$name = trim((string) $account->get('accountname'));
					if ($name === '') {
						$name = trim((string) $account->getName());
					}
					if ($name !== '') {
						return $name;
					}
				}
			}
			require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
			$contactId = (int) $potential->get('contact_id');
			if ($contactId <= 0) {
				$contactId = Vtiger_MkSalesCustomerName_Helper::resolveContactIdFromPotentialId($potentialId);
			}
			if ($contactId > 0) {
				return trim((string) Vtiger_MkSalesCustomerName_Helper::readContactNameById($contactId));
			}
		} catch (Exception $e) {
			return '';
		}
		return '';
	}

	protected function getRecordModelFromRequest(Vtiger_Request $request) {
		$recordModel = parent::getRecordModelFromRequest($request);
		require_once 'modules/Quotes/helpers/QuoteBaService.php';
		$mode = strtolower(trim((string) $request->get('mk_quote_save_mode')));
		$recordId = (int) $request->get('record');
		if ($mode === 'confirm' || ($mode === '' && $recordId <= 0)) {
			// Create / confirm: always "Báo giá" — no draft stage on new quotes.
			$recordModel->set('quotestage', Quotes_QuoteBaService_Helper::resolveConfirmedQuoteStage());
		} elseif ($mode === 'draft') {
			$recordModel->set('quotestage', Quotes_QuoteBaService_Helper::resolveDraftQuoteStage());
		}
		// Always assign to the user who is saving (no UI to pick another owner).
		$currentUser = Users_Record_Model::getCurrentUserModel();
		if ($currentUser) {
			$recordModel->set('assigned_user_id', $currentUser->getId());
		}
		return $recordModel;
	}

	public function saveRecord($request) {
		$potentialId = (int) $request->get('potential_id');
		$contactId = (int) $request->get('contact_id');
		$subject = trim((string) $request->get('subject'));

		if ($potentialId <= 0 && $contactId <= 0 && $subject === '') {
			throw new AppException('Vui lòng chọn Khách hàng trước khi lưu báo giá.');
		}

		// Auto-fill subject from Opportunity / Contact when empty.
		try {
			if ($subject === '' && $potentialId > 0) {
				$customerName = $this->resolveCustomerNameFromPotentialId($potentialId);
				if ($customerName !== '') {
					$request->set('subject', $customerName);
					$subject = $customerName;
				}
			}
			if ($subject === '' && $contactId > 0) {
				require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
				$customerName = trim((string) Vtiger_MkSalesCustomerName_Helper::readContactNameById($contactId));
				if ($customerName !== '') {
					$request->set('subject', $customerName);
				}
			}
		} catch (Exception $e) {
			// If anything goes wrong, fall back to default save behavior.
		}

		try {
			$contactId = (int) $request->get('contact_id');
			if ($contactId <= 0 && $potentialId > 0) {
				require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
				$potContactId = Vtiger_MkSalesCustomerName_Helper::resolveContactIdFromPotentialId($potentialId);
				if ($potContactId > 0) {
					$request->set('contact_id', $potContactId);
					$request->set('contact_id_display', Vtiger_MkSalesCustomerName_Helper::readContactNameById($potContactId));
				}
			}
		} catch (Exception $e) {
			// keep default save behavior
		}

		require_once 'modules/Quotes/helpers/QuoteBaService.php';
		Quotes_QuoteBaService_Helper::applySaveDefaults($request);

		require_once 'include/utils/MkEntityNumbering.php';
		MkEntityNumbering::ensureModuleSequence('Quotes');

		$recordModel = parent::saveRecord($request);
		if ($recordModel) {
			$this->persistQuoteCustomerContact($request, (int) $recordModel->getId());
			$this->pushNoteDownstream($request, $recordModel);
		}

		// Tag quotes created from ServiceContracts (Khách hàng nhượng quyền).
		if ($recordModel) {
			$scId = Quotes_QuoteBaService_Helper::resolveServiceContractIdFromRequest($request);
			if ($scId <= 0
				&& $request->get('relationOperation')
				&& strcasecmp((string) $request->get('sourceModule'), 'ServiceContracts') === 0
			) {
				$scId = (int) $request->get('sourceRecord');
			}
			if ($scId > 0) {
				Quotes_QuoteBaService_Helper::persistServiceContractLink((int) $recordModel->getId(), $scId);
			}
		}

		return $recordModel;
	}

	public function process(Vtiger_Request $request) {
		$isAjaxSave = trim((string) $request->get('mk_quote_ajax')) === '1';
		if ($isAjaxSave) {
			try {
				$recordModel = $this->saveRecord($request);
				$recordId = $recordModel ? (int) $recordModel->getId() : 0;
				$response = new Vtiger_Response();
				$response->setResult(array(
					'success' => true,
					'record' => $recordId,
					'quotestage' => $recordModel ? (string) $recordModel->get('quotestage') : '',
					'mode' => (string) $request->get('mk_quote_save_mode'),
				));
				$response->emit();
			} catch (Exception $e) {
				$response = new Vtiger_Response();
				$response->setError('Error', $e->getMessage(), $e->getMessage());
				$response->emit();
			}
			return;
		}

		$openPrint = trim((string) $request->get('mk_open_print')) === '1';
		if (!$openPrint) {
			$request->set('returnToList', '1');
			if (!$request->get('appName')) {
				$request->set('appName', '&app=SALES');
			}
			parent::process($request);
			return;
		}
		try {
			$recordModel = $this->saveRecord($request);
			$recordId = $recordModel ? (int) $recordModel->getId() : 0;
			if ($recordId <= 0) {
				parent::process($request);
				return;
			}
			$loadUrl = 'index.php?module=Quotes&view=Edit&record=' . $recordId . '&app=SALES&mk_show_print=1';
			if (ob_get_level() > 0) {
				ob_clean();
			}
			header('Location: ' . $loadUrl);
			exit;
		} catch (DuplicateException $e) {
			$requestData = $request->getAll();
			$moduleName = $request->getModule();
			unset($requestData['action']);
			unset($requestData['__vtrftk']);
			unset($requestData['mk_open_print']);
			if ($request->isAjax()) {
				$response = new Vtiger_Response();
				$response->setError($e->getMessage(), $e->getDuplicationMessage(), $e->getMessage());
				$response->emit();
				return;
			}
			$requestData['view'] = 'Edit';
			$requestData['duplicateRecords'] = $e->getDuplicateRecordIds();
			$moduleModel = Vtiger_Module_Model::getInstance($moduleName);
			$viewer = new Vtiger_Viewer();
			$viewer->assign('REQUEST_DATA', $requestData);
			$viewer->assign('REQUEST_URL', $moduleModel->getCreateRecordUrl() . '&record=' . $request->get('record'));
			$viewer->view('RedirectToEditView.tpl', 'Vtiger');
		} catch (Exception $e) {
			global $log;
			if ($log) {
				$log->error('Quotes print-preview save error: ' . $e->getMessage());
			}
			if ($request->isAjax()) {
				$response = new Vtiger_Response();
				$response->setError('Error', $e->getMessage(), $e->getMessage());
				$response->emit();
				return;
			}
			$viewer = new Vtiger_Viewer();
			$viewer->assign('MESSAGE', $e->getMessage());
			$viewer->assign('ERROR_MESSAGE', $e->getMessage());
			$viewer->view('OperationNotPermitted.tpl', 'Vtiger');
		}
	}

	/**
	 * Ghi chú báo giá → đơn hàng đã tạo (nếu có) để ghi chú không bị mất.
	 */
	protected function pushNoteDownstream(Vtiger_Request $request, Vtiger_Record_Model $recordModel) {
		$note = $this->resolveRequestNote($request);
		if ($note === null) {
			return;
		}
		$quoteId = (int) $recordModel->getId();
		if ($quoteId <= 0) {
			return;
		}
		try {
			$soId = (int) $recordModel->get('salesorder_id');
			if ($soId <= 0) {
				// Liên kết 1 báo giá : 1 đơn hàng nằm ở vtiger_salesorder.quoteid.
				$db = PearDatabase::getInstance();
				$rs = $db->pquery(
					'SELECT salesorderid FROM vtiger_salesorder WHERE quoteid = ? ORDER BY salesorderid DESC LIMIT 1',
					array($quoteId)
				);
				if ($rs && $db->num_rows($rs) > 0) {
					$soId = (int) $db->query_result($rs, 0, 'salesorderid');
				}
			}
			if ($soId <= 0) {
				return;
			}
			require_once 'modules/Invoice/helpers/OrderNotes.php';
			Invoice_OrderNotes_Helper::saveSalesOrderNote($soId, $note);
		} catch (Exception $e) {
			global $log;
			if ($log) {
				$log->error('Quotes pushNoteDownstream: ' . $e->getMessage());
			}
		} catch (Error $e) {
			// ignore — vẫn lưu được báo giá
		}
	}

	/**
	 * Lấy ghi chú báo giá từ request.
	 * Form Sửa báo giá gửi terms_conditions; dropdown list gửi description.
	 * Trả về null nếu request không có trường ghi chú nào hoặc ghi chú rỗng
	 * (để không xoá nhầm ghi chú đã có ở đơn hàng).
	 */
	protected function resolveRequestNote(Vtiger_Request $request) {
		$hasDescription = $request->has('description');
		$hasTerms = $request->has('terms_conditions');
		if (!$hasDescription && !$hasTerms) {
			return null;
		}
		try {
			require_once 'modules/Invoice/helpers/OrderNotes.php';
			// Form Sửa báo giá sửa terms_conditions → ưu tiên nguồn này.
			// Dropdown list sửa description → dùng nguồn này.
			$note = '';
			if ($hasTerms) {
				$note = Invoice_OrderNotes_Helper::htmlToNoteText($request->get('terms_conditions'));
			}
			if (trim($note) === '' && $hasDescription) {
				$note = Invoice_OrderNotes_Helper::htmlToNoteText($request->get('description'));
			}
			$note = trim($note);
			if ($note === '') {
				// Không ghi đè ghi chú đơn hàng bằng giá trị rỗng.
				return null;
			}
			return $note;
		} catch (Exception $e) {
			// fall back
		} catch (Error $e) {
			// fall back
		}
		$raw = $hasTerms ? (string) $request->get('terms_conditions') : '';
		if (trim($raw) === '' && $hasDescription) {
			$raw = (string) $request->get('description');
		}
		$raw = trim(strip_tags(decode_html($raw)));
		return $raw !== '' ? $raw : null;
	}

	/**
	 * Ghi SĐT, email, địa chỉ vào báo giá để danh sách đọc được.
	 */
	protected function persistQuoteCustomerContact(Vtiger_Request $request, $quoteId) {
		$quoteId = (int) $quoteId;
		if ($quoteId <= 0) {
			return;
		}
		$phone = trim((string) $request->get('mk_customer_phone'));
		$email = trim((string) $request->get('mk_customer_email'));
		$address = trim((string) $request->get('bill_street'));
		$adb = PearDatabase::getInstance();
		$contactId = (int) $request->get('contact_id');
		$potentialId = (int) $request->get('potential_id');
		if ($phone === '' || $email === '' || $address === '') {
			$fromContact = $this->lookupContactContact($adb, $contactId);
			if ($phone === '') {
				$phone = $fromContact['phone'];
			}
			if ($email === '') {
				$email = $fromContact['email'];
			}
			if ($address === '') {
				$address = $fromContact['address'];
			}
		}
		if ($phone === '' || $email === '' || $address === '') {
			$fromOpp = $this->lookupPotentialContact($adb, $potentialId);
			if ($phone === '') {
				$phone = $fromOpp['phone'];
			}
			if ($email === '') {
				$email = $fromOpp['email'];
			}
			if ($address === '') {
				$address = $fromOpp['address'];
			}
		}
		$this->ensureQuoteContactColumns($adb);
		if ($phone !== '') {
			$adb->pquery('UPDATE vtiger_quotes SET mk_customer_phone = ? WHERE quoteid = ?', array($phone, $quoteId));
		}
		if ($email !== '') {
			$adb->pquery('UPDATE vtiger_quotes SET mk_customer_email = ? WHERE quoteid = ?', array($email, $quoteId));
		}
		if ($address === '' || $address === '-' || $address === '--') {
			return;
		}
		$exists = $adb->pquery('SELECT quotebilladdressid FROM vtiger_quotesbillads WHERE quotebilladdressid = ?', array($quoteId));
		if ($exists && $adb->num_rows($exists) > 0) {
			$adb->pquery('UPDATE vtiger_quotesbillads SET bill_street = ? WHERE quotebilladdressid = ?', array($address, $quoteId));
		}
	}

	protected function ensureQuoteContactColumns($adb) {
		$columns = array(
			'mk_customer_phone' => 'VARCHAR(50) DEFAULT NULL',
			'mk_customer_email' => 'VARCHAR(100) DEFAULT NULL',
		);
		foreach ($columns as $name => $def) {
			$res = $adb->pquery('SHOW COLUMNS FROM vtiger_quotes LIKE ?', array($name));
			if ($res && $adb->num_rows($res) > 0) {
				continue;
			}
			$adb->pquery('ALTER TABLE vtiger_quotes ADD COLUMN ' . $name . ' ' . $def, array());
		}
	}

	protected function lookupContactContact($adb, $contactId) {
		$out = array('phone' => '', 'email' => '', 'address' => '');
		$contactId = (int) $contactId;
		if ($contactId <= 0) {
			return $out;
		}
		$res = $adb->pquery(
			'SELECT cd.phone, cd.mobile, cd.email, ca.mailingstreet, ca.mailingcity
			 FROM vtiger_contactdetails cd
			 LEFT JOIN vtiger_contactaddress ca ON ca.contactaddressid = cd.contactid
			 WHERE cd.contactid = ?',
			array($contactId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return $out;
		}
		$mobile = trim(decode_html((string) $adb->query_result($res, 0, 'mobile')));
		$phone = trim(decode_html((string) $adb->query_result($res, 0, 'phone')));
		$out['phone'] = $mobile !== '' ? $mobile : $phone;
		$out['email'] = trim(decode_html((string) $adb->query_result($res, 0, 'email')));
		$street = trim(decode_html((string) $adb->query_result($res, 0, 'mailingstreet')));
		$city = trim(decode_html((string) $adb->query_result($res, 0, 'mailingcity')));
		if ($street !== '' && $city !== '' && stripos($street, $city) === false) {
			$street .= ', ' . $city;
		} elseif ($street === '') {
			$street = $city;
		}
		$out['address'] = $street;
		return $out;
	}

	protected function lookupPotentialContact($adb, $potentialId) {
		$out = array('phone' => '', 'email' => '', 'address' => '');
		$potentialId = (int) $potentialId;
		if ($potentialId <= 0) {
			return $out;
		}
		$res = $adb->pquery(
			'SELECT pp.phone AS pot_phone, pp.address_line AS pot_address, pp.district AS pot_district,
				la.phone AS lead_phone, la.mobile AS lead_mobile, la.lane AS lead_lane,
				lp.address_line AS lead_address, lp.district AS lead_district, ld.email AS lead_email,
				cd.phone AS contact_phone, cd.mobile AS contact_mobile, cd.email AS contact_email
			 FROM vtiger_potential p
			 LEFT JOIN bace_potential_profile pp ON pp.potentialid = p.potentialid
			 LEFT JOIN bace_lead_profile lp ON lp.potential_id = p.potentialid
			 LEFT JOIN vtiger_leaddetails ld ON ld.leadid = lp.leadid
			 LEFT JOIN vtiger_leadaddress la ON la.leadaddressid = lp.leadid
			 LEFT JOIN vtiger_contactdetails cd ON cd.contactid = p.contact_id
			 WHERE p.potentialid = ?',
			array($potentialId)
		);
		if (!$res || $adb->num_rows($res) < 1) {
			return $out;
		}
		foreach (array('pot_phone', 'contact_mobile', 'contact_phone', 'lead_mobile', 'lead_phone') as $col) {
			$value = trim(decode_html((string) $adb->query_result($res, 0, $col)));
			if ($value !== '' && $value !== '-' && $value !== '--') {
				$out['phone'] = $value;
				break;
			}
		}
		$email = trim(decode_html((string) $adb->query_result($res, 0, 'contact_email')));
		if ($email === '') {
			$email = trim(decode_html((string) $adb->query_result($res, 0, 'lead_email')));
		}
		$out['email'] = $email;
		$street = '';
		foreach (array('pot_address', 'lead_address', 'lead_lane') as $col) {
			$value = trim(decode_html((string) $adb->query_result($res, 0, $col)));
			if ($value !== '' && $value !== '-' && $value !== '--') {
				$street = $value;
				break;
			}
		}
		$district = trim(decode_html((string) $adb->query_result($res, 0, 'pot_district')));
		if ($district === '' || $district === '-') {
			$district = trim(decode_html((string) $adb->query_result($res, 0, 'lead_district')));
		}
		if ($district === '-' || $district === '--') {
			$district = '';
		}
		if ($street !== '' && $district !== '' && stripos($street, $district) === false) {
			$street .= ', ' . $district;
		} elseif ($street === '') {
			$street = $district;
		}
		$out['address'] = $street;
		return $out;
	}
}
