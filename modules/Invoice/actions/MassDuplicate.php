<?php
/**
 * Mass-duplicate Invoice → Quote (Phiếu tạm).
 */
require_once 'modules/SalesOrder/actions/MassDuplicate.php';

class Invoice_MassDuplicate_Action extends SalesOrder_MassDuplicate_Action {

	public function checkPermission(Vtiger_Request $request) {
		if (!Users_Privileges_Model::isPermitted('Invoice', 'DetailView')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		if (!Users_Privileges_Model::isPermitted('Quotes', 'CreateView')) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
	}

	public function process(Vtiger_Request $request) {
		$selectedIds = $request->get('selected_ids');
		if (is_string($selectedIds)) {
			$decoded = json_decode($selectedIds, true);
			if (is_array($decoded)) {
				$selectedIds = $decoded;
			} elseif ($selectedIds !== '' && strtolower($selectedIds) !== 'all') {
				$selectedIds = array_filter(array_map('trim', explode(',', $selectedIds)));
			}
		}

		$recordIds = array();
		if (is_array($selectedIds) && !empty($selectedIds) && !(count($selectedIds) === 1 && strtolower((string) $selectedIds[0]) === 'all')) {
			$recordIds = array_values(array_unique(array_filter(array_map('intval', $selectedIds))));
		} else {
			$fromRequest = $this->getRecordsListFromRequest($request);
			if (is_array($fromRequest)) {
				$recordIds = $fromRequest;
			}
		}

		$created = array();
		$errors = array();

		foreach ($recordIds as $recordId) {
			$recordId = (int) $recordId;
			if ($recordId <= 0) {
				continue;
			}
			if (!Users_Privileges_Model::isPermitted('Invoice', 'DetailView', $recordId)) {
				$errors[] = 'Không có quyền đọc hóa đơn #' . $recordId;
				continue;
			}
			try {
				$newId = $this->duplicateInvoiceToQuote($recordId);
				if ($newId > 0) {
					$created[] = $newId;
				} else {
					$errors[] = 'Không tạo được Báo giá từ hóa đơn #' . $recordId;
				}
			} catch (Exception $e) {
				$errors[] = $e->getMessage() ? $e->getMessage() : ('Lỗi nhân bản #' . $recordId);
			} catch (Error $e) {
				$errors[] = $e->getMessage() ? $e->getMessage() : ('Lỗi nhân bản #' . $recordId);
			}
		}

		$response = new Vtiger_Response();
		$response->setResult(array(
			'success' => count($created) > 0,
			'created' => $created,
			'created_count' => count($created),
			'target_module' => 'Quotes',
			'errors' => $errors,
			'message' => count($created) > 0
				? ('Đã tạo ' . count($created) . ' Báo giá (Phiếu tạm) từ hóa đơn.')
				: 'Không tạo được Báo giá nào.',
		));
		$response->emit();
	}

	/**
	 * @param int $sourceId
	 * @return int new Invoice id
	 */
	protected function duplicateInvoice($sourceId) {
		$sourceId = (int) $sourceId;
		$source = Inventory_Record_Model::getInstanceById($sourceId, 'Invoice');
		if (!$source) {
			throw new Exception('Không tìm thấy hóa đơn #' . $sourceId);
		}

		$sourceSubject = trim((string) $source->get('subject'));
		require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
		$accountId = (int) Vtiger_MkSalesCustomerName_Helper::extractRawIdPublic($source, array('account_id', 'accountid'));
		$contactId = (int) Vtiger_MkSalesCustomerName_Helper::extractRawIdPublic($source, array('contact_id', 'contactid'));
		$soId = (int) Vtiger_MkSalesCustomerName_Helper::extractRawIdPublic($source, array('salesorder_id', 'salesorderid'));

		$newModel = Vtiger_Record_Model::getCleanInstance('Invoice');
		$copyFields = array(
			'subject', 'currency_id',
			'description', 'terms_conditions',
			'bill_street', 'bill_city', 'bill_state', 'bill_code', 'bill_country', 'bill_pobox',
			'ship_street', 'ship_city', 'ship_state', 'ship_code', 'ship_country', 'ship_pobox',
			'assigned_user_id', 'taxtype', 'invoicedate', 'duedate',
		);
		foreach ($copyFields as $fieldName) {
			$value = $source->get($fieldName);
			if ($value !== null && $value !== '') {
				$newModel->set($fieldName, $value);
			}
		}
		if ($accountId > 0) {
			$newModel->set('account_id', $accountId);
		}
		if ($contactId > 0) {
			$newModel->set('contact_id', $contactId);
		}
		if ($soId > 0) {
			$newModel->set('salesorder_id', $soId);
		}

		$newModel->set('mode', '');
		$newModel->set('id', '');
		$newModel->set('record', '');
		$newModel->set('invoice_no', '');
		$newModel->set('invoicestatus', 'Hóa đơn mới');
		if (trim((string) $newModel->get('invoicedate')) === '') {
			$newModel->set('invoicedate', date('Y-m-d'));
		}

		$rate = $this->sanitizeConversionRate($source->get('conversion_rate'));
		$newModel->set('conversion_rate', $rate);
		foreach (array(
			'hdnGrandTotal', 'hdnSubTotal', 'total', 'subtotal', 'pre_tax_total',
			'discount_amount', 'discount_percent', 's_h_amount', 'adjustment',
			'txtAdjustment', 'shipping_handling_charge', 'received', 'balance',
		) as $moneyField) {
			$newModel->set($moneyField, 0);
		}

		if ($sourceSubject !== '') {
			$cleanSubject = trim(preg_replace('/\s*\(copy(?:\s+\d+)?\)\s*$/i', '', $sourceSubject));
			if ($cleanSubject !== '') {
				$newModel->set('subject', $cleanSubject . ' (copy)');
			}
		}

		$currentUser = Users_Record_Model::getCurrentUserModel();
		if ($newModel->get('assigned_user_id') === '' || $newModel->get('assigned_user_id') === null) {
			$newModel->set('assigned_user_id', $currentUser->getId());
		}

		$entity = method_exists($newModel, 'getEntity') ? $newModel->getEntity() : null;
		if ($entity) {
			$entity->isLineItemUpdate = false;
			if (isset($entity->column_fields) && is_array($entity->column_fields)) {
				$entity->column_fields['conversion_rate'] = $rate;
				$entity->column_fields['subject'] = (string) $newModel->get('subject');
				$entity->column_fields['invoicestatus'] = 'Hóa đơn mới';
				$entity->column_fields['invoice_no'] = '';
				if ($accountId > 0) {
					$entity->column_fields['account_id'] = $accountId;
					$entity->column_fields['accountid'] = $accountId;
				}
				if ($contactId > 0) {
					$entity->column_fields['contact_id'] = $contactId;
					$entity->column_fields['contactid'] = $contactId;
				}
				if ($soId > 0) {
					$entity->column_fields['salesorder_id'] = $soId;
					$entity->column_fields['salesorderid'] = $soId;
				}
				foreach (array('total', 'subtotal', 'pre_tax_total', 'discount_amount', 's_h_amount', 'adjustment', 'received', 'balance') as $fieldName) {
					$entity->column_fields[$fieldName] = 0;
				}
			}
		}

		$requestBackup = $_REQUEST;
		$_REQUEST['totalProductCount'] = 0;
		$_REQUEST['action'] = 'SaveAjax';
		$_REQUEST['module'] = 'Invoice';
		foreach (array_keys($_REQUEST) as $reqKey) {
			if (preg_match('/^(listPrice|qty|hdnProductId|productName|comment|purchaseCost|margin|discount)\d+$/', $reqKey)) {
				unset($_REQUEST[$reqKey]);
			}
		}

		try {
			$newModel->save();
		} finally {
			$_REQUEST = $requestBackup;
		}
		$newId = (int) $newModel->getId();
		if ($newId <= 0) {
			throw new Exception('Không lưu được hóa đơn nhân bản.');
		}

		$this->copyInventoryLines($sourceId, $newId);
		try {
			$this->syncLinePricesFromSource($sourceId, $newId);
			$this->copyInvoiceTotals($sourceId, $newId);
		} catch (Exception $e) {
			$this->copyInvoiceTotals($sourceId, $newId);
		} catch (Error $e) {
			$this->copyInvoiceTotals($sourceId, $newId);
		}

		return $newId;
	}

	protected function copyInvoiceTotals($sourceId, $newId) {
		$db = PearDatabase::getInstance();
		$rs = $db->pquery(
			'SELECT subtotal, total, taxtype, discount_percent, discount_amount, s_h_amount, adjustment, pre_tax_total,
			        currency_id, conversion_rate, accountid, contactid
			 FROM vtiger_invoice WHERE invoiceid = ?',
			array($sourceId)
		);
		if (!$rs || $db->num_rows($rs) <= 0) {
			return;
		}
		$subtotal = $this->toPlainMoney($db->query_result($rs, 0, 'subtotal'));
		$total = $this->toPlainMoney($db->query_result($rs, 0, 'total'));
		$preTax = $this->toPlainMoney($db->query_result($rs, 0, 'pre_tax_total'));
		$discountAmount = $this->toPlainMoney($db->query_result($rs, 0, 'discount_amount'));
		$discountPercent = $this->toPlainMoney($db->query_result($rs, 0, 'discount_percent'));
		$shipping = $this->toPlainMoney($db->query_result($rs, 0, 's_h_amount'));
		$adjustment = $this->toPlainMoney($db->query_result($rs, 0, 'adjustment'));
		$rate = $this->sanitizeConversionRate($db->query_result($rs, 0, 'conversion_rate'));
		if ($preTax <= 0) {
			$preTax = $subtotal;
		}

		$db->pquery(
			'UPDATE vtiger_invoice SET
				subtotal = ?, total = ?, taxtype = ?, discount_percent = ?, discount_amount = ?,
				s_h_amount = ?, adjustment = ?, pre_tax_total = ?,
				currency_id = ?, conversion_rate = ?, received = 0, balance = ?,
				accountid = IF(? > 0, ?, accountid),
				contactid = IF(? > 0, ?, contactid)
			 WHERE invoiceid = ?',
			array(
				$subtotal,
				$total,
				$db->query_result($rs, 0, 'taxtype'),
				$discountPercent,
				$discountAmount,
				$shipping,
				$adjustment,
				$preTax > 0 ? $preTax : $subtotal,
				(int) $db->query_result($rs, 0, 'currency_id'),
				$rate,
				$total,
				(int) $db->query_result($rs, 0, 'accountid'), (int) $db->query_result($rs, 0, 'accountid'),
				(int) $db->query_result($rs, 0, 'contactid'), (int) $db->query_result($rs, 0, 'contactid'),
				$newId,
			)
		);
	}

	/**
	 * Prefer linked SalesOrder → Quote; otherwise Invoice → Quote.
	 * @param int $invoiceId
	 * @return int new Quote id
	 */
	protected function duplicateInvoiceToQuote($invoiceId) {
		$invoiceId = (int) $invoiceId;
		$soId = $this->resolveSalesOrderId($invoiceId);
		if ($soId > 0 && Users_Privileges_Model::isPermitted('SalesOrder', 'DetailView', $soId)) {
			return $this->duplicateSalesOrder($soId);
		}
		return $this->duplicateInventorySourceToQuote($invoiceId, 'Invoice');
	}

	protected function resolveSalesOrderId($invoiceId) {
		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			return 0;
		}
		try {
			$inv = Vtiger_Record_Model::getInstanceById($invoiceId, 'Invoice');
			$soId = (int) $inv->get('salesorder_id');
			if ($soId > 0) {
				return $soId;
			}
		} catch (Exception $e) {
			/* fall through */
		}
		$db = PearDatabase::getInstance();
		$rs = $db->pquery('SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?', array($invoiceId));
		if ($rs && $db->num_rows($rs)) {
			return (int) $db->query_result($rs, 0, 'salesorderid');
		}
		return 0;
	}

	/**
	 * Create Quote from Invoice when no SalesOrder link exists.
	 * Mirrors SalesOrder_MassDuplicate_Action::duplicateSalesOrder.
	 */
	protected function duplicateInventorySourceToQuote($sourceId, $sourceModule) {
		$sourceId = (int) $sourceId;
		$sourceModule = (string) $sourceModule;
		$source = Inventory_Record_Model::getInstanceById($sourceId, $sourceModule);
		if (!$source) {
			throw new Exception('Không tìm thấy bản ghi #' . $sourceId);
		}
		if (!Users_Privileges_Model::isPermitted('Quotes', 'CreateView')) {
			throw new Exception('Không có quyền tạo Báo giá.');
		}

		$sourceSubject = trim((string) $source->get('subject'));
		require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
		$accountId = (int) Vtiger_MkSalesCustomerName_Helper::extractRawIdPublic($source, array('account_id', 'accountid'));
		$contactId = (int) Vtiger_MkSalesCustomerName_Helper::extractRawIdPublic($source, array('contact_id', 'contactid'));
		$potentialId = (int) Vtiger_MkSalesCustomerName_Helper::extractRawIdPublic($source, array('potential_id', 'potentialid'));
		$customerLabel = Vtiger_MkSalesCustomerName_Helper::resolveListStyleName($source);

		$newModel = Vtiger_Record_Model::getCleanInstance('Quotes');
		$copyFields = array(
			'subject', 'currency_id',
			'description', 'terms_conditions',
			'bill_street', 'bill_city', 'bill_state', 'bill_code', 'bill_country', 'bill_pobox',
			'ship_street', 'ship_city', 'ship_state', 'ship_code', 'ship_country', 'ship_pobox',
			'assigned_user_id', 'taxtype',
		);
		foreach ($copyFields as $fieldName) {
			$value = $source->get($fieldName);
			if ($value !== null && $value !== '') {
				$newModel->set($fieldName, $value);
			}
		}
		if ($accountId > 0) {
			$newModel->set('account_id', $accountId);
		}
		if ($contactId > 0) {
			$newModel->set('contact_id', $contactId);
		}
		if ($potentialId > 0) {
			$newModel->set('potential_id', $potentialId);
		}

		$newModel->set('mode', '');
		$newModel->set('id', '');
		$newModel->set('record', '');
		$newModel->set('quote_no', '');
		$draftStage = 'Created';
		$baHelper = 'modules/Quotes/helpers/QuoteBaService.php';
		if (file_exists($baHelper)) {
			require_once $baHelper;
			if (class_exists('Quotes_QuoteBaService_Helper') && method_exists('Quotes_QuoteBaService_Helper', 'resolveDraftQuoteStage')) {
				$draftStage = Quotes_QuoteBaService_Helper::resolveDraftQuoteStage();
			}
		}
		$newModel->set('quotestage', $draftStage);
		$newModel->set('validtill', date('Y-m-d', strtotime('+30 days')));

		$rate = $this->sanitizeConversionRate($source->get('conversion_rate'));
		$newModel->set('conversion_rate', $rate);
		foreach (array(
			'hdnGrandTotal', 'hdnSubTotal', 'total', 'subtotal', 'pre_tax_total',
			'discount_amount', 'discount_percent', 's_h_amount', 'adjustment',
			'txtAdjustment', 'shipping_handling_charge',
		) as $moneyField) {
			$newModel->set($moneyField, 0);
		}

		if ($sourceSubject !== '') {
			$cleanSubject = trim(preg_replace('/\s*\(copy(?:\s+\d+)?\)\s*$/i', '', $sourceSubject));
			if ($cleanSubject !== '') {
				$newModel->set('subject', $cleanSubject);
			}
		}
		if (trim((string) $newModel->get('subject')) === '') {
			if ($customerLabel !== '' && $customerLabel !== '--' && $customerLabel !== '—') {
				$fallbackSubject = $customerLabel;
			} else {
				$invNo = trim((string) $source->get('invoice_no'));
				$fallbackSubject = $invNo !== '' ? ('Báo giá từ ' . $invNo) : ('Báo giá từ HĐ #' . $sourceId);
			}
			$newModel->set('subject', $fallbackSubject);
		}

		$currentUser = Users_Record_Model::getCurrentUserModel();
		if ($newModel->get('assigned_user_id') === '' || $newModel->get('assigned_user_id') === null) {
			$newModel->set('assigned_user_id', $currentUser->getId());
		}

		$entity = method_exists($newModel, 'getEntity') ? $newModel->getEntity() : null;
		if ($entity) {
			$entity->isLineItemUpdate = false;
			if (isset($entity->column_fields) && is_array($entity->column_fields)) {
				$entity->column_fields['conversion_rate'] = $rate;
				$entity->column_fields['subject'] = (string) $newModel->get('subject');
				if ($accountId > 0) {
					$entity->column_fields['account_id'] = $accountId;
					$entity->column_fields['accountid'] = $accountId;
				}
				if ($contactId > 0) {
					$entity->column_fields['contact_id'] = $contactId;
					$entity->column_fields['contactid'] = $contactId;
				}
				if ($potentialId > 0) {
					$entity->column_fields['potential_id'] = $potentialId;
					$entity->column_fields['potentialid'] = $potentialId;
				}
				foreach (array('total', 'subtotal', 'pre_tax_total', 'discount_amount', 's_h_amount', 'adjustment', 'quote_no') as $fieldName) {
					$entity->column_fields[$fieldName] = ($fieldName === 'quote_no') ? '' : 0;
				}
			}
		}

		$requestBackup = $_REQUEST;
		$_REQUEST['totalProductCount'] = 0;
		$_REQUEST['action'] = 'SaveAjax';
		$_REQUEST['module'] = 'Quotes';
		foreach (array_keys($_REQUEST) as $reqKey) {
			if (preg_match('/^(listPrice|qty|hdnProductId|productName|comment|purchaseCost|margin|discount)\d+$/', $reqKey)) {
				unset($_REQUEST[$reqKey]);
			}
		}

		try {
			$newModel->save();
		} finally {
			$_REQUEST = $requestBackup;
		}
		$newId = (int) $newModel->getId();
		if ($newId <= 0) {
			throw new Exception('Không lưu được Báo giá.');
		}

		$this->copyInventoryLines($sourceId, $newId);
		try {
			$this->syncLinePricesFromSource($sourceId, $newId);
			$this->repairZeroLinePrices($newId, $sourceId);
			$this->copyQuoteTotalsFromSalesOrder($sourceId, $newId);
			$this->ensureQuoteTotalsFromLines($newId, $sourceId);
			$this->fixQuoteInflatedMoney($sourceId, $newId);
			$this->ensureQuoteDocNumber($newId);
			$this->persistQuoteIdentity($newId, $source, $accountId, $contactId, $potentialId);
			$this->clearFranchiseQuoteLink($newId);
			$this->touchQuoteModifiedTime($newId);
		} catch (Exception $e) {
			$this->ensureQuoteDocNumber($newId);
			$this->persistQuoteIdentity($newId, $source, $accountId, $contactId, $potentialId);
			$this->clearFranchiseQuoteLink($newId);
			$this->touchQuoteModifiedTime($newId);
		} catch (Error $e) {
			$this->ensureQuoteDocNumber($newId);
			$this->persistQuoteIdentity($newId, $source, $accountId, $contactId, $potentialId);
			$this->clearFranchiseQuoteLink($newId);
			$this->touchQuoteModifiedTime($newId);
		}
		$this->assertQuoteHasLines($newId, $sourceId);

		return $newId;
	}
}
