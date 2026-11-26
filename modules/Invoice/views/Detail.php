<?php
/*+***********************************************************************************
 * Invoice Detail — premium workspace + SALES list inline panel.
 *************************************************************************************/

class Invoice_Detail_View extends Inventory_Detail_View {

	function __construct() {
		parent::__construct();
		$this->exposeMethod('showListInlineDetail');
	}

	protected function isMkModernInvoiceDetail(Vtiger_Request $request) {
		$app = strtoupper((string) $request->get('app'));
		return $app === 'TOOLS' || $app === 'SUPPORT' || $app === 'SALES';
	}

	protected function isSalesListInlineContext(Vtiger_Request $request) {
		return strtoupper((string) $request->get('app')) === 'SALES';
	}

	public function preProcess(Vtiger_Request $request, $display = true) {
		if ($this->isMkModernInvoiceDetail($request)) {
			$viewer = $this->getViewer($request);
			$app = strtoupper((string) $request->get('app'));
			$viewer->assign('SELECTED_MENU_CATEGORY', $app);
			$viewer->assign('MK_INV_MK_DETAIL', true);
		}
		parent::preProcess($request, $display);
	}

	public function getHeaderCss(Vtiger_Request $request) {
		$headerCssInstances = parent::getHeaderCss($request);
		if (!$this->isMkModernInvoiceDetail($request)) {
			return $headerCssInstances;
		}
		$cssFileNames = array(
			'~layouts/v7/modules/Invoice/resources/InvoiceToolsDetail.css',
		);
		$cssInstances = $this->checkAndConvertCssStyles($cssFileNames);
		return array_merge($headerCssInstances, $cssInstances);
	}

	/**
	 * Inline panel for SALES Invoice list (order → invoice snapshot).
	 */
	public function showListInlineDetail(Vtiger_Request $request) {
		if (!$this->isSalesListInlineContext($request)) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}

		$recordId = $request->get('record');
		if (empty($recordId)) {
			return '';
		}

		$moduleName = 'Invoice';
		$moduleModel = Vtiger_Module_Model::getInstance($moduleName);
		$recordModel = Inventory_Record_Model::getInstanceById($recordId, $moduleName);
		$rawProducts = $recordModel->getProducts();

		$viewer = $this->getViewer($request);
		$viewer->assign('RECORD', $recordModel);
		$viewer->assign('MK_INLINE_RAW_PRODUCTS', unserialize(serialize($rawProducts)));
		$viewer->assign('MK_INLINE_RELATED_PRODUCTS', $rawProducts);

		$this->showLineItemDetails($request);
		$relatedProducts = $viewer->getTemplateVars('RELATED_PRODUCTS');
		if (!is_array($relatedProducts) || empty($relatedProducts)) {
			$relatedProducts = $rawProducts;
		}
		$relatedProducts = $this->enrichLineUsageUnits($relatedProducts, $rawProducts);
		$viewer->assign('RELATED_PRODUCTS', $relatedProducts);

		$viewer->assign('RECORD', $recordModel);
		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('MODULE_NAME', $moduleName);
		$viewer->assign('MODULE_MODEL', $moduleModel);
		$viewer->assign('USER_MODEL', Users_Record_Model::getCurrentUserModel());
		$viewer->assign('SELECTED_MENU_CATEGORY', 'SALES');

		$paidField = $this->resolveInlinePaidFieldName($moduleModel);
		$paidRaw = (float) $recordModel->get($paidField);
		if ($paidRaw < 0) {
			$paidRaw = 0;
		}
		// Luôn lấy số đã trả từ Đơn hàng gốc nếu có liên kết (đồng bộ 2 chiều).
		$soPaidPrefetch = $this->peekLinkedSalesOrderPaid((int) $recordId, $recordModel);
		if (!empty($soPaidPrefetch['found'])) {
			$paidRaw = (float) $soPaidPrefetch['paid'];
			if ($paidRaw < 0) {
				$paidRaw = 0;
			}
		}
		$grandRaw = 0.0;
		if (!empty($rawProducts[1]['final_details']['grandTotal']) && is_numeric($rawProducts[1]['final_details']['grandTotal'])) {
			$grandRaw = (float) $rawProducts[1]['final_details']['grandTotal'];
		}
		if ($grandRaw <= 0) {
			$grandRaw = (float) $recordModel->get('hdnGrandTotal');
		}
		if ($grandRaw <= 0) {
			$grandRaw = (float) $recordModel->get('total');
		}
		if ($grandRaw < 0) {
			$grandRaw = 0;
		}
		$remainingRaw = max(0.0, $grandRaw - $paidRaw);
		$formatMoney = function ($value) {
			return Vtiger_Currency_UIType::transformDisplayValue($value, null, true);
		};
        		// ---- Thành tiền từng dòng (đã trừ chiết khấu dòng) + Tổng tiền hàng / Chiết khấu tổng đơn / Tổng cộng ----
		// Số tổng lấy cùng nguồn với phiếu in (Invoice → Đơn hàng gốc) nên panel và phiếu in luôn khớp nhau.
		$lineNetSum = 0.0;
		$inlineLineCount = php7_count($relatedProducts);
		for ($li = 1; $li <= $inlineLineCount; $li++) {
			if (!isset($relatedProducts[$li]) || !isset($rawProducts[$li])) {
				continue;
			}
			$rawLine = $rawProducts[$li];
			$lineGross = (isset($rawLine['productTotal' . $li]) && is_numeric($rawLine['productTotal' . $li]))
				? (float) $rawLine['productTotal' . $li] : 0.0;
			$lineDisc = (isset($rawLine['discountTotal' . $li]) && is_numeric($rawLine['discountTotal' . $li]))
				? (float) $rawLine['discountTotal' . $li] : 0.0;
			if ($lineGross <= 0) {
				continue;
			}
			$lineNet = max(0.0, $lineGross - $lineDisc);
			$relatedProducts[$li]['productTotal' . $li] = $formatMoney($lineNet);
			$lineNetSum += $lineNet;
		}
		$subInline = $lineNetSum;
		$discInline = 0.0;
		try {
			require_once 'modules/SalesOrder/helpers/SaleInvoicePdf.php';
			$focusInv = CRMEntity::getInstance($moduleName);
			$focusInv->retrieve_entity_info((int) $recordId, $moduleName);
			$focusInv->id = (int) $recordId;
			$printData = SalesOrder_SaleInvoicePdf_Helper::prepareDocumentData($focusInv, $moduleName);
			if ((float) $printData['sub_total'] > 0) {
				$subInline = (float) $printData['sub_total'];
				$discInline = (float) $printData['discount'];
			}
		} catch (Exception $e) {
			// giữ tổng các dòng, chiết khấu = 0
		} catch (Throwable $e) {
			// giữ tổng các dòng, chiết khấu = 0
		}
		$payableInline = max(0.0, $subInline - $discInline);
		if (isset($relatedProducts[1])) {
			if (!isset($relatedProducts[1]['final_details']) || !is_array($relatedProducts[1]['final_details'])) {
				$relatedProducts[1]['final_details'] = array();
			}
			$relatedProducts[1]['final_details']['hdnSubTotal'] = $formatMoney($subInline);
			$relatedProducts[1]['final_details']['discountTotal_final'] = $discInline > 0 ? ('-' . $formatMoney($discInline)) : '0';
			$relatedProducts[1]['final_details']['grandTotal'] = $formatMoney($payableInline);
			$relatedProducts[1]['final_details']['grandTotal_raw'] = $payableInline;
			$viewer->assign('RELATED_PRODUCTS', $relatedProducts);
		}
		if ($payableInline > 0) {
			$grandRaw = $payableInline;
			$remainingRaw = max(0.0, $grandRaw - $paidRaw);
		}
		$soMeta = $this->resolveLinkedSalesOrderMeta($recordModel);
		$viewer->assign('INLINE_SO_ID', $soMeta['id']);
		$viewer->assign('INLINE_SO_NO', $soMeta['no']);
		$viewer->assign('INLINE_SO_URL', $soMeta['url']);
		$viewer->assign('INLINE_SO_STATUS', $soMeta['status']);
		$viewer->assign('INLINE_SO_NOTE', isset($soMeta['note']) ? $soMeta['note'] : '');
		// Ô "Ghi chú" của Trạng thái đơn hàng: nếu invoice chưa có description
		// thì lấy ghi chú của đơn hàng (ghi chú từ báo giá) để không bị mất.
		$inlineNote = trim(decode_html((string) $recordModel->get('description')));
		if ($inlineNote === '' && isset($soMeta['note']) && $soMeta['note'] !== '') {
			$inlineNote = $soMeta['note'];
			$recordModel->set('description', $inlineNote);
		}
		$viewer->assign('INLINE_NOTE_TEXT', $inlineNote);
		$inlineWhNote = '';
		try {
			require_once 'modules/Invoice/helpers/OrderNotes.php';
			$inlineWhNote = Invoice_OrderNotes_Helper::loadWhNote((int) $recordId, isset($soMeta['id']) ? (int) $soMeta['id'] : 0);
		} catch (Exception $e) {
			$inlineWhNote = '';
		}
		$viewer->assign('INLINE_WH_NOTE', $inlineWhNote);
		$customerContact = $this->resolveInlineCustomerContact($recordModel, $soMeta);
		$viewer->assign('INLINE_CUSTOMER_NAME', $this->resolveInlineCustomerName($recordModel, $soMeta));
		$viewer->assign('INLINE_CUSTOMER_PHONE', $customerContact['phone']);
		$viewer->assign('INLINE_CUSTOMER_EMAIL', $customerContact['email']);
		$viewer->assign('INLINE_CUSTOMER_ADDRESS', $customerContact['address']);
		$viewer->assign('INLINE_INFO_FIELDS', $this->getInlineInfoFields($moduleModel, $recordModel, $soMeta, $customerContact));
		$viewer->assign('INLINE_PAID_FIELD', $paidField);
		$viewer->assign('INLINE_PAID_RAW', $paidRaw);
		$viewer->assign('INLINE_PAID_DISPLAY', $formatMoney($paidRaw));
		$viewer->assign('INLINE_GRAND_RAW', $grandRaw);
		$viewer->assign('INLINE_REMAINING_DISPLAY', $formatMoney($remainingRaw));
		$viewer->assign('INLINE_DISC_DISPLAY', isset($relatedProducts[1]['final_details']['discountTotal_final'])
			? $relatedProducts[1]['final_details']['discountTotal_final']
			: '0');
		$viewer->assign('INLINE_EDIT_URL', $recordModel->getEditViewUrl() . '&app=SALES');
		$viewer->assign('INLINE_DETAIL_URL', $recordModel->getDetailViewUrl() . '&app=SALES');
		$viewer->assign('INLINE_PRINT_URL', '/index.php?module=Invoice&view=Print&record=' . (int) $recordId . '&app=SALES&autoprint=1');
		$viewer->assign('INLINE_CREATED_DATE', $this->formatInlineCreatedDateDmY($recordModel));
		$statusField = $this->resolveInvoiceStatusFieldName($moduleModel);
		$statusRaw = $statusField ? trim((string) $recordModel->get($statusField)) : '';
		$statusLabel = $statusField ? trim((string) $recordModel->getDisplayValue($statusField)) : '';
		$statusLabel = $this->resolveInvoiceStatusLabel($statusRaw, $statusLabel);
		$viewer->assign('INLINE_INVOICE_STATUS', $statusRaw);
		$viewer->assign('INLINE_INVOICE_STATUS_LABEL', $statusLabel);
		$this->assignInlinePaymentDueVars($viewer, $soMeta, $grandRaw, $paidRaw);

        $inlineUnits = array();
for ($li = 1; $li <= $inlineLineCount; $li++) {
	$inlineUnits[] = isset($relatedProducts[$li]['usageunit' . $li]) ? (string) $relatedProducts[$li]['usageunit' . $li] : '';
}
$html = $viewer->view('partials/ListInlineDetail.tpl', $moduleName, true);
$attr = ' data-mk-line-units="' . htmlspecialchars(json_encode($inlineUnits), ENT_QUOTES, 'UTF-8') . '"';
$injected = preg_replace('/<div\b(?=[^>]*\bmk-so-inline-detail\b)/', '<div' . $attr, $html, 1);
return $injected !== null ? $injected : $html;
	}

	protected function resolveInvoiceStatusFieldName(Vtiger_Module_Model $moduleModel) {
		foreach (array('invoicestatus', 'status') as $fieldName) {
			$fieldModel = Vtiger_Field_Model::getInstance($fieldName, $moduleModel);
			if ($fieldModel && $fieldModel->isViewable()) {
				return $fieldName;
			}
		}
		return '';
	}

	protected function resolveInlinePaidFieldName(Vtiger_Module_Model $moduleModel) {
		foreach (array('received', 'paid', 'mk_customer_paid', 'paid_amount') as $fieldName) {
			$fieldModel = Vtiger_Field_Model::getInstance($fieldName, $moduleModel);
			if ($fieldModel) {
				return $fieldName;
			}
		}
		return 'received';
	}

	protected function formatInlineCreatedDateDmY(Vtiger_Record_Model $recordModel) {
		$raw = trim((string) $recordModel->get('createdtime'));
		if ($raw === '') {
			return date('d/m/Y');
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
			return $m[3] . '/' . $m[2] . '/' . $m[1];
		}
		$ts = strtotime($raw);
		return $ts ? date('d/m/Y', $ts) : date('d/m/Y');
	}

	/**
	 * Đọc nhanh received của Đơn hàng gắn Invoice (nếu có).
	 * @return array{found:bool,paid:float,so_id:int}
	 */
	protected function peekLinkedSalesOrderPaid($invoiceId, Vtiger_Record_Model $recordModel) {
		$out = array('found' => false, 'paid' => 0.0, 'so_id' => 0);
		$soId = (int) $recordModel->get('salesorder_id');
		if ($soId <= 0) {
			$db = PearDatabase::getInstance();
			$rs = $db->pquery('SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?', array((int) $invoiceId));
			if ($rs && $db->num_rows($rs) > 0) {
				$soId = (int) $db->query_result($rs, 0, 'salesorderid');
			}
		}
		if ($soId <= 0) {
			return $out;
		}
		$db = PearDatabase::getInstance();
		$rs = $db->pquery('SELECT received FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
		if ($rs && $db->num_rows($rs) > 0) {
			$paid = (float) $db->query_result($rs, 0, 'received');
			$out['found'] = true;
			$out['paid'] = $paid > 0 ? $paid : 0.0;
			$out['so_id'] = $soId;
		}
		return $out;
	}

	/**
	 * Hẹn thu tiền + số lần hẹn (lấy từ Đơn hàng gốc).
	 */
	protected function assignInlinePaymentDueVars(Vtiger_Viewer $viewer, array $soMeta, $grandRaw, $paidRaw) {
		$soId = isset($soMeta['id']) ? (int) $soMeta['id'] : 0;
		$dueDate = '';
		$appointCount = 0;
		$canReschedule = false;
		try {
			require_once 'modules/SalesOrder/helpers/DueDateField.php';
			if ($soId > 0) {
				SalesOrder_DueDateField_Helper::ensure();
				$dueDate = SalesOrder_DueDateField_Helper::readDueDate($soId);
				$appointCount = SalesOrder_DueDateField_Helper::readAppointCount($soId);
				if ($dueDate !== '' && $appointCount <= 0) {
					$appointCount = 1;
				}
				$canReschedule = SalesOrder_DueDateField_Helper::canReschedule($soId);
			}
		} catch (Exception $e) {
			$dueDate = '';
		} catch (Error $e) {
			$dueDate = '';
		}

		$dueDisplay = '—';
		if ($dueDate !== '') {
			$parts = explode('-', $dueDate);
			if (count($parts) === 3) {
				$dueDisplay = $parts[2] . '/' . $parts[1] . '/' . $parts[0];
			} else {
				$dueDisplay = $dueDate;
			}
		}

		$remaining = (float) $grandRaw - (float) $paidRaw;
		if ($remaining < 0) {
			$remaining = 0;
		}
		$today = date('Y-m-d');
		$status = 'none';
		$overdueDays = 0;
		if ($dueDate === '') {
			$status = 'none';
		} elseif ($remaining <= 0) {
			$status = 'settled';
		} elseif (strcmp($dueDate, $today) < 0) {
			$status = 'overdue';
			try {
				$overdueDays = SalesOrder_DueDateField_Helper::overdueDays($dueDate, $today);
			} catch (Exception $e) {
				$overdueDays = 0;
			}
		} elseif (strcmp($dueDate, $today) <= 0) {
			$status = 'due';
		} else {
			$status = 'upcoming';
		}

		$viewer->assign('INLINE_DUE_DATE', $dueDate);
		$viewer->assign('INLINE_DUE_DATE_DISPLAY', $dueDisplay);
		$viewer->assign('INLINE_DUE_STATUS', $status);
		$viewer->assign('INLINE_DUE_OVERDUE_DAYS', $overdueDays);
		$viewer->assign('INLINE_DUE_REMAINING', $remaining);
		$viewer->assign('INLINE_APPOINT_COUNT', $appointCount);
		$viewer->assign('INLINE_APPOINT_MAX', 3);
		$viewer->assign('INLINE_CAN_RESCHEDULE', $canReschedule ? 1 : 0);
		$viewer->assign('INLINE_PAYMENT_SETTLED', $remaining <= 0 ? 1 : 0);
	}

	protected function resolveLinkedSalesOrderMeta(Vtiger_Record_Model $recordModel) {
		$meta = array('id' => 0, 'no' => '', 'url' => '', 'status' => '', 'note' => '', 'model' => null);
		$soId = (int) $recordModel->get('salesorder_id');
		if ($soId <= 0) {
			$db = PearDatabase::getInstance();
			$rs = $db->pquery('SELECT salesorderid FROM vtiger_invoice WHERE invoiceid = ?', array((int) $recordModel->getId()));
			if ($rs && $db->num_rows($rs) > 0) {
				$soId = (int) $db->query_result($rs, 0, 'salesorderid');
			}
		}
		if ($soId <= 0) {
			return $meta;
		}
		try {
			$soModel = Vtiger_Record_Model::getInstanceById($soId, 'SalesOrder');
		} catch (Exception $e) {
			return $meta;
		}
		if (!$soModel) {
			return $meta;
		}
		$meta['id'] = $soId;
		$meta['model'] = $soModel;
		$meta['no'] = trim((string) $soModel->getDisplayValue('salesorder_no'));
		if ($meta['no'] === '') {
			$meta['no'] = trim((string) $soModel->get('salesorder_no'));
		}
		$meta['status'] = trim((string) $soModel->getDisplayValue('sostatus'));
		if ($meta['status'] === '' || $meta['status'] === trim((string) $soModel->get('sostatus'))) {
			$soRaw = trim((string) $soModel->get('sostatus'));
			$soTranslated = $soRaw !== '' ? trim((string) vtranslate($soRaw, 'SalesOrder')) : '';
			if ($soTranslated !== '' && $soTranslated !== $soRaw) {
				$meta['status'] = $soTranslated;
			} elseif ($soRaw !== '') {
				$meta['status'] = $soRaw;
			}
		}
		// Ghi chú đơn hàng: ưu tiên mk_list_note (ô "Ghi chú" ngoài list), fallback description.
		$soNote = '';
		try {
			require_once 'modules/SalesOrder/helpers/ListNoteField.php';
			SalesOrder_ListNoteField_Helper::ensure();
			$soNote = SalesOrder_ListNoteField_Helper::readNote($soId);
		} catch (Exception $e) {
			$soNote = '';
		} catch (Error $e) {
			$soNote = '';
		}
		if ($soNote === '') {
			$soNote = trim(decode_html((string) $soModel->get('description')));
		}
		$meta['note'] = $soNote;
		$meta['url'] = $soModel->getDetailViewUrl() . '&app=SALES';
		return $meta;
	}

	protected function resolveInlineCustomerName(Vtiger_Record_Model $recordModel, array $soMeta) {
		require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
		$name = Vtiger_MkSalesCustomerName_Helper::resolveListStyleName($recordModel);
		if ($name === '' && !empty($soMeta['model'])) {
			$name = Vtiger_MkSalesCustomerName_Helper::resolveListStyleName($soMeta['model']);
		}
		return $name !== '' ? $name : '—';
	}

	/**
	 * Phone / email / address from Invoice, linked SO, or Account/Contact.
	 * @return array{phone:string,email:string,address:string}
	 */
	protected function resolveInlineCustomerContact(Vtiger_Record_Model $recordModel, array $soMeta) {
		$out = array('phone' => '', 'email' => '', 'address' => '');
		$sources = array($recordModel);
		if (!empty($soMeta['model']) && $soMeta['model'] instanceof Vtiger_Record_Model) {
			$sources[] = $soMeta['model'];
		}

		foreach ($sources as $src) {
			if ($out['phone'] === '') {
				foreach (array('mk_customer_phone', 'phone', 'mobile', 'bill_phone', 'ship_phone') as $fn) {
					$v = trim(decode_html((string) $src->get($fn)));
					if ($v !== '') {
						$out['phone'] = $v;
						break;
					}
				}
			}
			if ($out['email'] === '') {
				foreach (array('mk_customer_email', 'email', 'email1', 'bill_email', 'ship_email') as $fn) {
					$v = trim(decode_html((string) $src->get($fn)));
					if ($v !== '') {
						$out['email'] = $v;
						break;
					}
				}
			}
			if ($out['address'] === '') {
				foreach (array('bill_street', 'ship_street', 'mailingstreet') as $fn) {
					$v = trim(decode_html((string) $src->get($fn)));
					if ($v !== '') {
						$out['address'] = $v;
						break;
					}
				}
			}
		}

		$accountId = (int) $recordModel->get('account_id');
		if ($accountId <= 0 && !empty($soMeta['model'])) {
			$accountId = (int) $soMeta['model']->get('account_id');
		}
		$contactId = (int) $recordModel->get('contact_id');
		if ($contactId <= 0 && !empty($soMeta['model'])) {
			$contactId = (int) $soMeta['model']->get('contact_id');
		}

		if (($out['phone'] === '' || $out['email'] === '' || $out['address'] === '') && $contactId > 0) {
			try {
				$contact = Vtiger_Record_Model::getInstanceById($contactId, 'Contacts');
				if ($contact) {
					if ($out['phone'] === '') {
						$out['phone'] = trim(decode_html((string) ($contact->get('mobile') ?: $contact->get('phone'))));
					}
					if ($out['email'] === '') {
						$out['email'] = trim(decode_html((string) $contact->get('email')));
					}
					if ($out['address'] === '') {
						$out['address'] = trim(decode_html((string) ($contact->get('mailingstreet') ?: $contact->get('otherstreet'))));
					}
				}
			} catch (Exception $e) {
				/* ignore */
			}
		}

		if (($out['phone'] === '' || $out['email'] === '' || $out['address'] === '') && $accountId > 0) {
			try {
				$account = Vtiger_Record_Model::getInstanceById($accountId, 'Accounts');
				if ($account) {
					if ($out['phone'] === '') {
						$out['phone'] = trim(decode_html((string) ($account->get('phone') ?: $account->get('otherphone'))));
					}
					if ($out['email'] === '') {
						$out['email'] = trim(decode_html((string) ($account->get('email1') ?: $account->get('email2'))));
					}
					if ($out['address'] === '') {
						$out['address'] = trim(decode_html((string) ($account->get('bill_street') ?: $account->get('ship_street'))));
					}
				}
			} catch (Exception $e) {
				/* ignore */
			}
		}

		return $out;
	}

	protected function resolveInvoiceStatusLabel($raw, $display = '') {
		$raw = trim((string) $raw);
		$display = trim((string) $display);
		$map = array(
			'Created' => 'Hóa đơn mới',
			'AutoCreated' => 'Tạo tự động',
			'Sent' => 'Đã gửi',
			'Paid' => 'Đã thanh toán',
			'Credit Invoice' => 'Phải thu',
			'Cancel' => 'Hủy bỏ',
			'Cancelled' => 'Đã hủy',
			'Approved' => 'Đã xác nhận',
			'Pending' => 'Đang chờ',
			'Rejected' => 'Từ chối',
			'Delivered' => 'Đã giao',
			'waiting_print' => 'Chờ soạn',
			'picking' => 'Đang soạn',
			'packed' => 'Đã soạn',
			'shipped' => 'Đã giao',
			'Chờ in phiếu' => 'Chờ soạn',
			'Đã phát hành' => 'Hoàn thành',
		);
		if ($display !== '' && $display !== $raw && !isset($map[$display])) {
			return $display;
		}
		if ($raw !== '' && isset($map[$raw])) {
			return $map[$raw];
		}
		if ($raw !== '') {
			$translated = trim((string) vtranslate($raw, 'Invoice'));
			if ($translated !== '' && $translated !== $raw) {
				return $translated;
			}
		}
		return $display !== '' ? $display : $raw;
	}

	/**
	 * @param array $products Display line items (may already be user-formatted)
	 * @param array|null $rawProducts Raw numeric products from getProducts() — preferred for money
	 */
	protected function enrichLineUsageUnits(array $products, array $rawProducts = null) {
		$db = PearDatabase::getInstance();
		$formatMoney = function ($value) {
			return Vtiger_Currency_UIType::transformDisplayValue((float) $value, null, true);
		};
		$formatQty = function ($value) {
			$q = (float) preg_replace('/[^\d.-]/', '', (string) $value);
			if (abs($q - round($q)) < 0.0001) {
				return (string) (int) round($q);
			}
			return rtrim(rtrim(number_format($q, 3, '.', ''), '0'), '.');
		};
		$moneySource = (is_array($rawProducts) && !empty($rawProducts)) ? $rawProducts : $products;

		$count = php7_count($products);
		for ($i = 1; $i <= $count; $i++) {
			if (!isset($products[$i])) {
				continue;
			}
			$productId = (int) (isset($products[$i]['hdnProductId' . $i]) ? $products[$i]['hdnProductId' . $i] : 0);
			$existingName = trim(decode_html(isset($products[$i]['productName' . $i]) ? (string) $products[$i]['productName' . $i] : ''));
			$existingCode = trim(decode_html(isset($products[$i]['hdnProductcode' . $i]) ? (string) $products[$i]['hdnProductcode' . $i] : ''));
			$comment = isset($products[$i]['comment' . $i]) ? (string) $products[$i]['comment' . $i] : '';
			$desc = trim(decode_html(isset($products[$i]['productDescription' . $i]) ? (string) $products[$i]['productDescription' . $i] : ''));

			if ($productId <= 0) {
				$sku = '';
				if (preg_match('/^\[([^\]]+)\]/u', trim(decode_html($comment)), $m)) {
					$sku = trim($m[1]);
				}
				if ($sku === '') {
					$sku = $existingCode;
				}
				if ($existingName === '' && $desc !== '') {
					$products[$i]['productName' . $i] = $desc;
					$existingName = $desc;
				}
				$products[$i]['usageunit' . $i] = '';
				$products[$i]['lineSku' . $i] = $sku !== '' ? $sku : '—';
				if ($sku !== '') {
					$products[$i]['hdnProductcode' . $i] = $sku;
				}
			} else {
			$unit = '';
			$sku = '';
			$catalogName = '';
			$rs = $db->pquery(
				'SELECT unit, sku, productsservicesname FROM vtiger_productsservices WHERE productsservicesid = ?',
				array($productId)
			);
			if ($rs && $db->num_rows($rs) > 0) {
				$unit = (string) $db->query_result($rs, 0, 'unit');
				$sku = (string) $db->query_result($rs, 0, 'sku');
				$catalogName = (string) $db->query_result($rs, 0, 'productsservicesname');
			}
			if ($catalogName === '') {
				$prod = $db->pquery('SELECT productname, productcode FROM vtiger_products WHERE productid = ?', array($productId));
				if ($prod && $db->num_rows($prod) > 0) {
					$catalogName = (string) $db->query_result($prod, 0, 'productname');
					if ($sku === '') {
						$sku = (string) $db->query_result($prod, 0, 'productcode');
					}
				} else {
					$svc = $db->pquery('SELECT servicename, service_no FROM vtiger_service WHERE serviceid = ?', array($productId));
					if ($svc && $db->num_rows($svc) > 0) {
						$catalogName = (string) $db->query_result($svc, 0, 'servicename');
						if ($sku === '') {
							$sku = (string) $db->query_result($svc, 0, 'service_no');
						}
					}
				}
			}

			$sku = trim(decode_html($sku));
			$catalogName = trim(decode_html($catalogName));

			$products[$i]['usageunit' . $i] = trim(decode_html($unit));
			$products[$i]['lineSku' . $i] = $sku !== '' ? $sku : ($existingCode !== '' ? $existingCode : '—');

			// Prefer catalog name when stored productName is empty or is just the SKU/code.
			$nameLooksLikeCode = ($existingName !== '' && (
				strcasecmp($existingName, $sku) === 0
				|| strcasecmp($existingName, $existingCode) === 0
			));
			if ($catalogName !== '' && ($existingName === '' || $nameLooksLikeCode)) {
				$products[$i]['productName' . $i] = $catalogName;
			} elseif ($existingName === '' && $sku !== '') {
				$products[$i]['productName' . $i] = $sku;
			}
			}

			$src = isset($moneySource[$i]) ? $moneySource[$i] : $products[$i];
			if (isset($src['qty' . $i])) {
				$products[$i]['qty' . $i] = $formatQty($src['qty' . $i]);
			}
			/* Always format from raw numeric values — never re-parse "10.860.000" via float(). */
			foreach (array('listPrice', 'unitPrice', 'productTotal', 'netPrice', 'totalAfterDiscount', 'discountTotal', 'discount_amount') as $moneyKey) {
				$key = $moneyKey . $i;
				if (!isset($src[$key]) || $src[$key] === '') {
					continue;
				}
				$num = $src[$key];
				if (!is_numeric($num)) {
					continue;
				}
				$products[$i][$key] = $formatMoney($num);
			}
		}

		if (isset($products[1]['final_details']) && is_array($products[1]['final_details'])) {
			$rawFinal = (isset($moneySource[1]['final_details']) && is_array($moneySource[1]['final_details']))
				? $moneySource[1]['final_details']
				: $products[1]['final_details'];
			foreach (array('hdnSubTotal', 'grandTotal', 'discountTotal_final', 'tax_totalamount', 'shipping_handling_charge', 'adjustment') as $finalKey) {
				if (!isset($rawFinal[$finalKey]) || $rawFinal[$finalKey] === '') {
					continue;
				}
				if (!is_numeric($rawFinal[$finalKey])) {
					continue;
				}
				$products[1]['final_details'][$finalKey] = $formatMoney($rawFinal[$finalKey]);
			}
		}

		return $products;
	}

	protected function getInlineInfoFields(Vtiger_Module_Model $moduleModel, Vtiger_Record_Model $recordModel, array $soMeta, array $customerContact = array()) {
		$fields = array();
		$statusField = $this->resolveInvoiceStatusFieldName($moduleModel);
		$candidates = array(
			array('names' => array($statusField), 'label' => 'Trạng thái'),
			array('names' => array('invoicedate', 'duedate'), 'label' => 'Ngày hóa đơn'),
			array('names' => array('createdtime'), 'label' => 'Thời gian'),
			array('names' => array('assigned_user_id'), 'label' => 'Người phụ trách'),
		);
		$seen = array('salesorder_id' => true);
		foreach ($candidates as $candidate) {
			foreach ($candidate['names'] as $fieldName) {
				if ($fieldName === '' || isset($seen[$fieldName])) {
					continue;
				}
				$fieldModel = Vtiger_Field_Model::getInstance($fieldName, $moduleModel);
				if (!$fieldModel || !$fieldModel->isViewable()) {
					continue;
				}
				$seen[$fieldName] = true;
				$rawValue = (string) $recordModel->get($fieldName);
				$value = trim((string) $recordModel->getDisplayValue($fieldName));
				if ($fieldName === $statusField) {
					$value = $this->resolveInvoiceStatusLabel($rawValue, $value);
				} elseif ($fieldName === 'assigned_user_id') {
					$value = $this->plainOwnerName($recordModel);
				}
				if ($value === '') {
					$value = '—';
				}
				$fields[] = array(
					'name' => $fieldName,
					'label' => $candidate['label'],
					'value' => $value,
					'raw_value' => $rawValue,
					'data_type' => $fieldModel->getFieldDataType(),
					'editable' => false,
					'is_html' => false,
					'picklist_values' => array(),
				);
				break;
			}
		}

		$phone = isset($customerContact['phone']) ? trim((string) $customerContact['phone']) : '';
		$email = isset($customerContact['email']) ? trim((string) $customerContact['email']) : '';
		$address = isset($customerContact['address']) ? trim((string) $customerContact['address']) : '';
		$extra = array(
			array('name' => 'mk_customer_phone', 'label' => 'SĐT', 'value' => $phone !== '' ? $phone : '—'),
			array('name' => 'mk_customer_email', 'label' => 'Email', 'value' => $email !== '' ? $email : '—'),
			array('name' => 'bill_street', 'label' => 'Địa chỉ', 'value' => $address !== '' ? $address : '—'),
		);
		if (!empty($soMeta['no'])) {
			array_unshift($extra, array(
				'name' => 'salesorder_no',
				'label' => 'Mã đơn hàng',
				'value' => $soMeta['no'],
			));
		}
		foreach ($extra as $row) {
			$fields[] = array(
				'name' => $row['name'],
				'label' => $row['label'],
				'value' => $row['value'],
				'raw_value' => $row['value'],
				'data_type' => 'string',
				'editable' => false,
				'is_html' => false,
				'picklist_values' => array(),
			);
		}
		return $fields;
	}

	protected function plainOwnerName(Vtiger_Record_Model $recordModel) {
		$ownerId = (int) $recordModel->get('assigned_user_id');
		$name = '';
		if ($ownerId > 0 && function_exists('getOwnerName')) {
			$name = trim(decode_html((string) getOwnerName($ownerId)));
		}
		if ($name === '') {
			$name = trim(strip_tags(decode_html((string) $recordModel->getDisplayValue('assigned_user_id'))));
		}
		return $name;
	}
}
