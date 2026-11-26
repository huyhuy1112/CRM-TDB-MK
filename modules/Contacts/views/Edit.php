<?php
/*+***********************************************************************************
 * Contacts Edit — premium Create workspace (SALES, new record). Stock Save + all fields.
 *************************************************************************************/

class Contacts_Edit_View extends Vtiger_Edit_View {

	protected $mkCodeError = null;
	protected $mkCodeInput = null;

	protected function isMkModernContactCreate(Vtiger_Request $request) {
		if ($request->get('displayMode') === 'overlay') {
			return false;
		}
		$app = strtoupper((string) $request->get('app'));
		// Enable modern Create UI for SALES + MARKETING (same shell/padding),
		// without affecting Edit (record exists).
		return $app === 'SALES' || $app === 'MARKETING' || $app === '';
	}

	protected function assignModernContext(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$moduleName = $request->getModule();
		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('MODULE_NAME', $moduleName);
		$viewer->assign('MODULE_MODEL', Vtiger_Module_Model::getInstance($moduleName));
		$app = strtoupper((string) $request->get('app'));
		$viewer->assign('SELECTED_MENU_CATEGORY', $app ? $app : 'SALES');
		$viewer->assign('VIEW', 'Edit');
		$viewer->assign('MENU_SELECTED_MODULENAME', 'Contacts');
		$viewer->assign('MK_MODERN_CONTACT_CREATE', true);
		$viewer->assign('IS_DUPLICATE', $request->get('isDuplicate'));

		$tags = array();
		$recordId = (int) $request->get('record');
		if ($recordId > 0 && !$request->get('isDuplicate')) {
			try {
				global $current_user;
				require_once 'modules/Vtiger/models/Tag.php';
				$userId = (int) $current_user->id;
				$tagModels = Vtiger_Tag_Model::getAllAccessible($userId, 'Contacts', $recordId);
				foreach ($tagModels as $tagModel) {
					$name = trim(decode_html((string) $tagModel->getName()));
					if ($name !== '') {
						$tags[] = $name;
					}
				}
			} catch (Exception $e) {
				$tags = array();
			}
		}
		$viewer->assign(
			'MK_CONTACT_EDIT_TAGS_JSON',
			json_encode(array_values($tags), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
		);

		$businessModel = '';
		$businessModels = array();
		try {
			require_once 'modules/Vtiger/helpers/BusinessModelHelper.php';
			$businessModels = Vtiger_BusinessModel_Helper::listLabels();
			if ($recordId > 0 && !$request->get('isDuplicate')) {
				require_once 'modules/Contacts/models/ModernService.php';
				Contacts_ModernService::ensureBusinessModelSchema();
				$adb = PearDatabase::getInstance();
				$bizRes = $adb->pquery(
					'SELECT business_model FROM bace_contact_profile WHERE contactid = ?',
					array($recordId)
				);
				if ($bizRes && $adb->num_rows($bizRes) > 0) {
					$businessModel = Vtiger_BusinessModel_Helper::normalize(
						$adb->query_result($bizRes, 0, 'business_model')
					);
				}
			}
		} catch (Exception $e) {
			$businessModels = array();
		}
		$viewer->assign(
			'MK_CONTACT_BUSINESS_MODEL',
			json_encode((string) $businessModel, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
		);
		$viewer->assign(
			'MK_CONTACT_BUSINESS_MODELS_JSON',
			json_encode(array_values($businessModels), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
		);

		// Ô "Mã khách hàng" — Admin + Sales + Kế toán được đặt/sửa.
		$customerCode = '';
		$canEditCode = false;
		try {
			require_once 'modules/Vtiger/helpers/CustomerCodeEditor.php';
			$canEditCode = Vtiger_CustomerCodeEditor_Helper::canEdit();
			if ($recordId > 0 && !$request->get('isDuplicate')) {
				$customerCode = Vtiger_CustomerCodeEditor_Helper::readCode('Contacts', $recordId);
			}
		} catch (Exception $e) {
			$customerCode = '';
			$canEditCode = false;
		}
		// Mã người dùng vừa gõ (khi lưu bị lỗi) → giữ lại trên form.
		$typedCode = $this->readSessionValueOnce('mk_ct_code_input', 'mkCodeInput');
		if ($typedCode !== '') {
			$customerCode = $typedCode;
		} elseif ($recordId > 0 && !$request->get('isDuplicate')) {
			// Mã auto-number cũ (KH0001) → để trống trên form để CRM sinh mã KL_ khi lưu.
			try {
				require_once 'modules/Contacts/helpers/CustomerCodeHelper.php';
				if (Contacts_CustomerCodeHelper::isLegacyAutoCode($customerCode)) {
					$customerCode = '';
				}
			} catch (Exception $e) {
				// giữ nguyên mã hiện tại
			}
		}
		$viewer->assign(
			'MK_CONTACT_CODE_JSON',
			json_encode(
				array(
					'code' => (string) $customerCode,
					'canEdit' => $canEditCode ? 1 : 0,
				),
				JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			)
		);

		// Thông báo lỗi mã khách hàng (đọc 1 lần rồi xoá).
		$codeError = $this->readCodeError();
		$viewer->assign('MK_CONTACT_CODE_ERROR', $codeError);
	}

	/** Đọc (và xoá) thông báo lỗi mã khách hàng trong session. */
	protected function readCodeError() {
		if ($this->mkCodeError !== null) {
			return $this->mkCodeError;
		}
		$this->mkCodeError = $this->readSessionValueOnce('mk_ct_code_error', 'mkCodeError');
		return $this->mkCodeError;
	}

	/** Đọc (và xoá) 1 giá trị trong session. */
	protected function readSessionValueOnce($key, $cacheProp = '') {
		$prop = $cacheProp !== '' ? $cacheProp : ('mkSession_' . preg_replace('/[^a-z0-9_]/i', '', $key));
		if (property_exists($this, $prop) && $this->{$prop} !== null) {
			return $this->{$prop};
		}
		$value = '';
		try {
			if (session_status() !== PHP_SESSION_ACTIVE) {
				@session_start();
			}
			if (!empty($_SESSION[$key])) {
				$value = (string) $_SESSION[$key];
				unset($_SESSION[$key]);
			}
		} catch (Exception $e) {
			$value = '';
		}
		$this->{$prop} = $value;
		return $value;
	}

	protected function redirectMarketingToSales(Vtiger_Request $request) {
		// No-op: keep app context; modern create supports MARKETING directly now.
	}

	protected function assignSalutationField(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		$recordId = $request->get('record');
		$recordModel = $this->record;
		if (!$recordModel) {
			if (!empty($recordId)) {
				$recordModel = Vtiger_Record_Model::getInstanceById($recordId, $moduleName);
			} else {
				$recordModel = Vtiger_Record_Model::getCleanInstance($moduleName);
			}
			$this->record = $recordModel;
		}

		$viewer = $this->getViewer($request);
		$salutationFieldModel = Vtiger_Field_Model::getInstance('salutationtype', $recordModel->getModule());
		if (!$salutationFieldModel) {
			return;
		}
		$salutationType = $request->get('salutationtype');
		if (!empty($salutationType)) {
			$salutationFieldModel->set('fieldvalue', $salutationType);
		} else {
			$salutationFieldModel->set('fieldvalue', $recordModel->get('salutationtype'));
		}
		$viewer->assign('SALUTATION_FIELD_MODEL', $salutationFieldModel);
	}

	public function preProcess(Vtiger_Request $request, $display = true) {
		if ($this->isMkModernContactCreate($request)) {
			$this->redirectMarketingToSales($request);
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
		if ($this->isMkModernContactCreate($request)) {
			return 'EditViewPreProcess.tpl';
		}
		return parent::preProcessTplName($request);
	}

	public function postProcess(Vtiger_Request $request) {
		if ($this->isMkModernContactCreate($request)) {
			$viewer = $this->getViewer($request);
			$viewer->view('EditViewPostProcess.tpl', $request->getModule());
			Vtiger_Basic_View::postProcess($request);
			return;
		}
		parent::postProcess($request);
	}

	public function process(Vtiger_Request $request) {
		try {
			require_once 'modules/Contacts/models/ModernService.php';
			Contacts_ModernService::ensureEventTimeColumns();
			Contacts_ModernService::ensureCredentialFields();
		} catch (Exception $e) {
			// best-effort schema ensure for Create fields
		}
		if ($this->isMkModernContactCreate($request)) {
			$this->assignModernContext($request);
		}
		$this->assignSalutationField($request);
		parent::process($request);
	}

	public function getHeaderCss(Vtiger_Request $request) {
		$headerCssInstances = parent::getHeaderCss($request);
		// ContactMkEdit.css loads once in EditViewPreProcess.tpl (after SalesMkEditShell)
		return $headerCssInstances;
	}

	public function getHeaderScripts(Vtiger_Request $request) {
		$headerScriptInstances = parent::getHeaderScripts($request);
		// ContactMkEdit.js + ContactsLovableRef.js load in EditViewPreProcess.tpl
		return $headerScriptInstances;
	}
}
