<?php
/*+***********************************************************************************
 * SalesOrder Edit — premium Create workspace (SALES, new record). Stock Inventory Save + line items.
 * TOOLS app keeps custom Tools Orders editor.
 *************************************************************************************/

class SalesOrder_Edit_View extends Inventory_Edit_View {

	protected function isToolsOrdersContext(Vtiger_Request $request) {
		return strtoupper((string) $request->get('app')) === 'TOOLS';
	}

	protected function isMkModernSalesOrderCreate(Vtiger_Request $request) {
		if ($this->isToolsOrdersContext($request)) {
			return false;
		}
		if ($request->get('displayMode') === 'overlay') {
			return false;
		}
		$app = strtoupper((string) $request->get('app'));
		return $app === 'SALES' || $app === '';
	}

	protected function assignModernContext(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$moduleName = $request->getModule();
		require_once 'include/utils/MkEntityNumbering.php';
		MkEntityNumbering::ensureModuleSequence('SalesOrder');
		require_once 'modules/SalesOrder/helpers/ListNoteField.php';
		SalesOrder_ListNoteField_Helper::ensure();
		$viewer->assign('MK_SO_NEXT_NO', MkEntityNumbering::previewNextNumber('SalesOrder'));
		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('MODULE_NAME', $moduleName);
		$viewer->assign('MODULE_MODEL', Vtiger_Module_Model::getInstance($moduleName));
		$viewer->assign('SELECTED_MENU_CATEGORY', 'SALES');
		$viewer->assign('VIEW', 'Edit');
		$viewer->assign('MENU_SELECTED_MODULENAME', 'SalesOrder');
		$viewer->assign('MK_MODERN_SALES_ORDER_CREATE', true);
		$viewer->assign('IS_DUPLICATE', $this->isDuplicateRequest($request));
		require_once 'modules/Inventory/helpers/ProductCatalog.php';
		Inventory_ProductCatalog_Helper::assignToViewer($viewer);

		$priceChannel = 'retail';
		$recordId = (int) $request->get('record');
		$accountId = 0;
		if ($recordId > 0) {
			try {
				$rec = Vtiger_Record_Model::getInstanceById($recordId, 'SalesOrder');
				$accountId = (int) $rec->get('account_id');
			} catch (Exception $e) {
				$accountId = 0;
			}
		}
		if ($accountId > 0 && is_file('modules/ProductsServices/models/PricingEngine.php')) {
			require_once 'modules/ProductsServices/models/PricingEngine.php';
			if (ProductsServices_PricingEngine_Model::isTuibaoAccount($accountId)) {
				$priceChannel = 'tuibao';
			}
		}
		if ($priceChannel !== 'tuibao' && $recordId > 0) {
			try {
				if (!isset($rec) || !$rec) {
					$rec = Vtiger_Record_Model::getInstanceById($recordId, 'SalesOrder');
				}
				$contactId = (int) $rec->get('contact_id');
				if ($contactId > 0) {
					$db = PearDatabase::getInstance();
					$cRs = $db->pquery(
						'SELECT contact_no FROM vtiger_contactdetails WHERE contactid = ? LIMIT 1',
						array($contactId)
					);
					if ($cRs && $db->num_rows($cRs)) {
						$contactNo = trim(decode_html((string) $db->query_result($cRs, 0, 'contact_no')));
						if (preg_match('/^MIUTEA_/i', $contactNo)) {
							$priceChannel = 'miutea';
						}
					}
				}
			} catch (Exception $e) {
			}
		}
		$viewer->assign('MK_PRICE_CHANNEL', $priceChannel);
		$viewer->assign('MK_ORDER_CUSTOMER_BOOT_JSON', Zend_Json::encode($this->resolveCustomerBoot($request)));
	}

	/**
	 * Prefill KH name/phone/email for Edit rail — avoid waiting on GetData AJAX.
	 * @return array{name:string,phone:string,email:string,address:string}
	 */
	protected function resolveCustomerBoot(Vtiger_Request $request) {
		$boot = array('name' => '', 'phone' => '', 'email' => '', 'address' => '');
		$recordId = (int) $request->get('record');
		$accountId = 0;
		$contactId = 0;
		$record = null;
		try {
			if ($recordId > 0) {
				$record = Vtiger_Record_Model::getInstanceById($recordId, 'SalesOrder');
			}
		} catch (Exception $e) {
			$record = null;
		}
		if ($record) {
			$accountId = (int) $record->get('account_id');
			$contactId = (int) $record->get('contact_id');
			foreach (array('mk_customer_phone', 'phone', 'mobile', 'bill_phone') as $fn) {
				$v = trim(decode_html((string) $record->get($fn)));
				if ($v !== '') {
					$boot['phone'] = $v;
					break;
				}
			}
			foreach (array('mk_customer_email', 'email', 'email1', 'bill_email') as $fn) {
				$v = trim(decode_html((string) $record->get($fn)));
				if ($v !== '') {
					$boot['email'] = $v;
					break;
				}
			}
			$addr = trim(decode_html((string) $record->get('bill_street')));
			if ($addr !== '') {
				$boot['address'] = $addr;
			}
			require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
			$name = Vtiger_MkSalesCustomerName_Helper::resolveListStyleName($record);
			if ($name !== '') {
				$boot['name'] = $name;
			}
		}
		if ($accountId <= 0) {
			$accountId = (int) $request->get('account_id');
		}
		if ($contactId <= 0) {
			$contactId = (int) $request->get('contact_id');
		}
		if (($boot['phone'] === '' || $boot['email'] === '' || $boot['name'] === '' || $boot['address'] === '') && $contactId > 0) {
			try {
				$contact = Vtiger_Record_Model::getInstanceById($contactId, 'Contacts');
				if ($contact) {
					if ($boot['name'] === '') {
						$boot['name'] = trim(decode_html(trim($contact->get('firstname') . ' ' . $contact->get('lastname'))));
					}
					if ($boot['phone'] === '') {
						$boot['phone'] = trim(decode_html((string) ($contact->get('mobile') ?: $contact->get('phone'))));
					}
					if ($boot['email'] === '') {
						$boot['email'] = trim(decode_html((string) $contact->get('email')));
					}
					if ($boot['address'] === '') {
						$boot['address'] = trim(decode_html((string) $contact->get('mailingstreet')));
					}
				}
			} catch (Exception $e) {
				/* ignore */
			}
		}
		if (($boot['phone'] === '' || $boot['email'] === '' || $boot['name'] === '' || $boot['address'] === '') && $accountId > 0) {
			try {
				$account = Vtiger_Record_Model::getInstanceById($accountId, 'Accounts');
				if ($account) {
					if ($boot['name'] === '') {
						$boot['name'] = trim(decode_html((string) $account->get('accountname')));
					}
					if ($boot['phone'] === '') {
						$boot['phone'] = trim(decode_html((string) ($account->get('phone') ?: $account->get('otherphone'))));
					}
					if ($boot['email'] === '') {
						$boot['email'] = trim(decode_html((string) ($account->get('email1') ?: $account->get('email2'))));
					}
					if ($boot['address'] === '') {
						$boot['address'] = trim(decode_html((string) $account->get('bill_street')));
					}
				}
			} catch (Exception $e) {
				/* ignore */
			}
		}
		return $boot;
	}

	protected function redirectInventoryToSales(Vtiger_Request $request) {
		$app = strtoupper((string) $request->get('app'));
		if ($app === 'INVENTORY' && empty($request->get('record'))) {
			header('Location: index.php?module=SalesOrder&view=Edit&app=SALES');
			exit;
		}
	}

	protected function getToolsOrderFieldModels($moduleModel) {
		$fieldNames = array(
			'subject',
			'team_group',
			'purpose',
			'internal_cost',
			'needed_time',
			'internal_order_status',
			'approved_by',
			'approval_note',
			'created_user_id',
		);
		$result = array();
		foreach ($fieldNames as $fieldName) {
			$fieldModel = $moduleModel->getField($fieldName);
			if ($fieldModel) {
				$result[$fieldName] = $fieldModel;
			}
		}
		return $result;
	}

	public function preProcess(Vtiger_Request $request, $display = true) {
		if ($this->isToolsOrdersContext($request)) {
			parent::preProcess($request, false);
			$viewer = $this->getViewer($request);
			$viewer->assign('SELECTED_MENU_CATEGORY', 'TOOLS');
			$viewer->assign('VIEW', 'Edit');
			$viewer->assign('MENU_SELECTED_MODULENAME', 'SalesOrder');
			if ($display) {
				$this->preProcessDisplay($request);
			}
			return;
		}
		if ($this->isMkModernSalesOrderCreate($request)) {
			$this->redirectInventoryToSales($request);
			parent::preProcess($request, false);
			$this->assignModernContext($request);
			if ($display) {
				$this->preProcessDisplay($request);
			}
			return;
		}
		parent::preProcess($request, $display);
	}

	public function preProcessTplName(Vtiger_Request $request) {
		if ($this->isToolsOrdersContext($request)) {
			return 'ToolsOrdersEditPreProcess.tpl';
		}
		if ($this->isMkModernSalesOrderCreate($request)) {
			return 'EditViewPreProcess.tpl';
		}
		return parent::preProcessTplName($request);
	}

	public function postProcess(Vtiger_Request $request) {
		if ($this->isToolsOrdersContext($request)) {
			$viewer = $this->getViewer($request);
			$viewer->view('ToolsOrdersEditPostProcess.tpl', $request->getModule());
			Vtiger_Basic_View::postProcess($request);
			return;
		}
		if ($this->isMkModernSalesOrderCreate($request)) {
			$viewer = $this->getViewer($request);
			$viewer->view('EditViewPostProcess.tpl', $request->getModule());
			Vtiger_Basic_View::postProcess($request);
			return;
		}
		parent::postProcess($request);
	}

	public function process(Vtiger_Request $request) {
		if ($this->isToolsOrdersContext($request)) {
			$viewer = $this->getViewer($request);
			$moduleName = $request->getModule();
			$recordId = $request->get('record');
			if (!empty($recordId)) {
				$recordModel = Vtiger_Record_Model::getInstanceById($recordId, $moduleName);
				$viewer->assign('MODE', 'edit');
				$viewer->assign('RECORD_ID', $recordId);
			} else {
				$recordModel = Vtiger_Record_Model::getCleanInstance($moduleName);
				$viewer->assign('MODE', '');
			}

			$moduleModel = $recordModel->getModule();
			$fieldList = $moduleModel->getFields();
			$requestFieldList = array_intersect_key($request->getAllPurified(), $fieldList);
			foreach ($requestFieldList as $fieldName => $fieldValue) {
				$fieldModel = $fieldList[$fieldName];
				if ($fieldModel->isEditable()) {
					$recordModel->set($fieldName, $fieldModel->getDBInsertValue($fieldValue));
				}
			}

			$viewer->assign('MODULE', $moduleName);
			$viewer->assign('RECORD', $recordModel);
			$viewer->assign('USER_MODEL', Users_Record_Model::getCurrentUserModel());
			$viewer->assign('CURRENTDATE', date('Y-n-j'));
			$viewer->assign('SELECTED_MENU_CATEGORY', $request->get('app'));
			$viewer->assign('TOOLS_ORDERS_MODE', true);
			$fieldsMap = $this->getToolsOrderFieldModels($moduleModel);
			foreach ($fieldsMap as $fieldName => $fieldModel) {
				$fieldModel->set('fieldvalue', $recordModel->get($fieldName));
			}
			$viewer->assign('FIELDS_MAP', $fieldsMap);
			$viewer->assign('IS_RELATION_OPERATION', $request->get('relationOperation'));
			$viewer->assign('SOURCE_MODULE', $request->get('sourceModule'));
			$viewer->assign('SOURCE_RECORD', $request->get('sourceRecord'));
			$viewer->assign('TOOLS_VALIDATION_ERROR', $request->get('validation_error'));

			if ($request->get('returnview')) {
				$request->setViewerReturnValues($viewer);
			}

			$viewer->view('ToolsOrdersEditView.tpl', $moduleName);
			return;
		}

		if ($this->isMkModernSalesOrderCreate($request)) {
			$this->redirectIfQuoteAlreadyHasSalesOrder($request);
			$this->assignModernContext($request);
		}
		parent::process($request);
	}

	protected function redirectIfQuoteAlreadyHasSalesOrder(Vtiger_Request $request) {
		if (!empty($request->get('record'))) {
			return;
		}
		$quoteId = (int) $request->get('quote_id');
		if ($quoteId <= 0) {
			return;
		}
		$quoteModel = Vtiger_Record_Model::getInstanceById($quoteId, 'Quotes');
		if (!$quoteModel instanceof Quotes_Record_Model || !$quoteModel->hasLinkedSalesOrder()) {
			return;
		}
		$redirectUrl = 'index.php?module=SalesOrder&view=List&app=SALES';
		header('Location: ' . $redirectUrl);
		exit;
	}

	public function getHeaderCss(Vtiger_Request $request) {
		$headerCssInstances = parent::getHeaderCss($request);
		if ($this->isToolsOrdersContext($request)) {
			$cssFileNames = array(
				'~layouts/v7/modules/SalesOrder/resources/SalesOrderToolsEdit.css',
			);
			$cssInstances = $this->checkAndConvertCssStyles($cssFileNames);
			return array_merge($headerCssInstances, $cssInstances);
		}
		if (!$this->isMkModernSalesOrderCreate($request)) {
			return $headerCssInstances;
		}
		// Odoo + SalesOrderMkEdit CSS loaded once in EditViewPreProcess.tpl
		return $headerCssInstances;
	}

	public function getHeaderScripts(Vtiger_Request $request) {
		$headerScriptInstances = parent::getHeaderScripts($request);
		if ($this->isToolsOrdersContext($request)) {
			$jsFileNames = array(
				'~layouts/v7/modules/SalesOrder/resources/SalesOrderToolsEdit.js',
			);
			$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
			return array_merge($headerScriptInstances, $jsScriptInstances);
		}
		if (!$this->isMkModernSalesOrderCreate($request)) {
			return $headerScriptInstances;
		}
		// SalesOrderMkEdit + MkInventoryOdooEdit loaded in EditViewPreProcess.tpl
		return $headerScriptInstances;
	}
}
