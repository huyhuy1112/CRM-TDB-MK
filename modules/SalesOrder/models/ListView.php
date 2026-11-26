<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class SalesOrder_ListView_Model extends Inventory_ListView_Model {
	/** Set to true temporarily to log team mapping to storage/logs/tools_orders_debug.log */
	const TOOLS_ORDERS_DEBUG_LOG = true;

	public function getListViewEntries($pagingModel) {
		$listViewRecordModels = parent::getListViewEntries($pagingModel);
		if (empty($listViewRecordModels)) {
			return $listViewRecordModels;
		}
		if (strtoupper((string) ($_REQUEST['app'] ?? '')) === 'SALES') {
			require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
			foreach ($listViewRecordModels as $recordId => $recordModel) {
				$figures = $this->resolveDisplayAmounts($recordModel);
				if ($figures !== null) {
					$formatted = CurrencyField::convertToUserFormat($figures['grand'], null, true);
					$recordModel->set('hdnGrandTotal', $formatted);
					$recordModel->set('total', $formatted);
					$recordModel->set('mk_remaining', CurrencyField::convertToUserFormat($figures['remaining'], null, true));
				} else {
					$recordModel->set('mk_remaining', CurrencyField::convertToUserFormat(0, null, true));
				}
				$listViewRecordModels[$recordId] = Vtiger_MkSalesCustomerName_Helper::applyListCustomerColumn($recordModel);
			}
			$this->applyListPhoneEmailColumns($listViewRecordModels);
		}
		return $listViewRecordModels;
	}

	protected function soTableHasColumn(PearDatabase $db, $column) {
		static $cache = array();
		$column = (string) $column;
		if (isset($cache[$column])) {
			return $cache[$column];
		}
		$rs = $db->pquery('SHOW COLUMNS FROM vtiger_salesorder LIKE ?', array($column));
		$cache[$column] = ($rs && $db->num_rows($rs) > 0);
		return $cache[$column];
	}

	/**
	 * Fill mk_customer_phone / mk_customer_email from SO → contact → account.
	 *
	 * @param array $listViewRecordModels
	 */
	protected function applyListPhoneEmailColumns(array &$listViewRecordModels) {
		$ids = array();
		foreach (array_keys($listViewRecordModels) as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[] = $id;
			}
		}
		$ids = array_values(array_unique($ids));
		if (empty($ids)) {
			return;
		}
		$db = PearDatabase::getInstance();
		$hasPhone = $this->soTableHasColumn($db, 'mk_customer_phone');
		$hasEmail = $this->soTableHasColumn($db, 'mk_customer_email');
		$selectExtra = '';
		if ($hasPhone) {
			$selectExtra .= ', so.mk_customer_phone';
		}
		if ($hasEmail) {
			$selectExtra .= ', so.mk_customer_email';
		}
		$placeholders = generateQuestionMarks($ids);
		$rs = $db->pquery(
			"SELECT so.salesorderid, so.contactid, so.accountid {$selectExtra}
			 FROM vtiger_salesorder so
			 WHERE so.salesorderid IN ({$placeholders})",
			$ids
		);
		if (!$rs) {
			return;
		}
		$meta = array();
		$contactIds = array();
		$accountIds = array();
		while ($row = $db->fetchByAssoc($rs)) {
			$soId = (int) (isset($row['salesorderid']) ? $row['salesorderid'] : 0);
			if ($soId <= 0) {
				continue;
			}
			$contactId = (int) (isset($row['contactid']) ? $row['contactid'] : 0);
			$accountId = (int) (isset($row['accountid']) ? $row['accountid'] : 0);
			$model = isset($listViewRecordModels[$soId]) ? $listViewRecordModels[$soId] : null;
			if ($model) {
				$modelContact = (int) $model->get('contact_id');
				if ($modelContact > 0) {
					$contactId = $modelContact;
				}
				$modelAccount = (int) $model->get('account_id');
				if ($modelAccount > 0) {
					$accountId = $modelAccount;
				}
			}
			$meta[$soId] = array(
				'contact_id' => $contactId,
				'account_id' => $accountId,
				'phone' => $hasPhone ? trim(decode_html((string) (isset($row['mk_customer_phone']) ? $row['mk_customer_phone'] : ''))) : '',
				'email' => $hasEmail ? trim(decode_html((string) (isset($row['mk_customer_email']) ? $row['mk_customer_email'] : ''))) : '',
			);
			if ($contactId > 0) {
				$contactIds[] = $contactId;
			}
			if ($accountId > 0) {
				$accountIds[] = $accountId;
			}
		}
		$contactIds = array_values(array_unique(array_filter($contactIds)));
		$accountIds = array_values(array_unique(array_filter($accountIds)));
		$contactMap = array();
		if (!empty($contactIds)) {
			$crs = $db->pquery(
				'SELECT contactid, mobile, phone, email FROM vtiger_contactdetails WHERE contactid IN (' . generateQuestionMarks($contactIds) . ')',
				$contactIds
			);
			if ($crs) {
				while ($crow = $db->fetchByAssoc($crs)) {
					$cid = (int) (isset($crow['contactid']) ? $crow['contactid'] : 0);
					if ($cid <= 0) {
						continue;
					}
					$mobile = trim(decode_html((string) (isset($crow['mobile']) ? $crow['mobile'] : '')));
					$phone = trim(decode_html((string) (isset($crow['phone']) ? $crow['phone'] : '')));
					$email = trim(decode_html((string) (isset($crow['email']) ? $crow['email'] : '')));
					$contactMap[$cid] = array(
						'phone' => $mobile !== '' ? $mobile : $phone,
						'email' => $email,
					);
				}
			}
		}
		$accountMap = array();
		$accountAddrMap = array();
		if (!empty($accountIds)) {
			$ars = $db->pquery(
				'SELECT accountid, phone, email1, email2 FROM vtiger_account WHERE accountid IN (' . generateQuestionMarks($accountIds) . ')',
				$accountIds
			);
			if ($ars) {
				while ($arow = $db->fetchByAssoc($ars)) {
					$aid = (int) (isset($arow['accountid']) ? $arow['accountid'] : 0);
					if ($aid <= 0) {
						continue;
					}
					$phone = trim(decode_html((string) (isset($arow['phone']) ? $arow['phone'] : '')));
					$email1 = trim(decode_html((string) (isset($arow['email1']) ? $arow['email1'] : '')));
					$email2 = trim(decode_html((string) (isset($arow['email2']) ? $arow['email2'] : '')));
					$accountMap[$aid] = array(
						'phone' => $phone,
						'email' => $email1 !== '' ? $email1 : $email2,
					);
				}
			}
			try {
				$aAddr = $db->pquery(
					'SELECT accountaddressid, bill_street FROM vtiger_accountbillads WHERE accountaddressid IN (' . generateQuestionMarks($accountIds) . ')',
					$accountIds
				);
				if ($aAddr) {
					while ($arow = $db->fetchByAssoc($aAddr)) {
						$aid = (int) (isset($arow['accountaddressid']) ? $arow['accountaddressid'] : 0);
						$street = trim(decode_html((string) (isset($arow['bill_street']) ? $arow['bill_street'] : '')));
						if ($aid > 0 && $street !== '' && $street !== '-' && $street !== '--') {
							$accountAddrMap[$aid] = $street;
						}
					}
				}
			} catch (Exception $e) {
				$accountAddrMap = array();
			}
		}
		$addressMap = array();
		try {
			$billRes = $db->pquery(
				'SELECT sobilladdressid, bill_street FROM vtiger_sobillads WHERE sobilladdressid IN (' . $placeholders . ')',
				$ids
			);
			if ($billRes) {
				while ($brow = $db->fetchByAssoc($billRes)) {
					$billId = (int) (isset($brow['sobilladdressid']) ? $brow['sobilladdressid'] : 0);
					$street = trim(decode_html((string) (isset($brow['bill_street']) ? $brow['bill_street'] : '')));
					if ($billId > 0 && $street !== '' && $street !== '-' && $street !== '--') {
						$addressMap[$billId] = $street;
					}
				}
			}
		} catch (Exception $e) {
			$addressMap = array();
		}
		require_once 'modules/Vtiger/helpers/MkPhoneFormat.php';
		foreach ($listViewRecordModels as $recordId => $recordModel) {
			$info = isset($meta[(int) $recordId]) ? $meta[(int) $recordId] : array();
			$phone = isset($info['phone']) ? $info['phone'] : '';
			$email = isset($info['email']) ? $info['email'] : '';
			if ($phone === '' && !empty($info['contact_id']) && isset($contactMap[$info['contact_id']])) {
				$phone = $contactMap[$info['contact_id']]['phone'];
			}
			if ($email === '' && !empty($info['contact_id']) && isset($contactMap[$info['contact_id']])) {
				$email = $contactMap[$info['contact_id']]['email'];
			}
			if ($phone === '' && !empty($info['account_id']) && isset($accountMap[$info['account_id']])) {
				$phone = $accountMap[$info['account_id']]['phone'];
			}
			if ($email === '' && !empty($info['account_id']) && isset($accountMap[$info['account_id']])) {
				$email = $accountMap[$info['account_id']]['email'];
			}
			$address = isset($addressMap[(int) $recordId]) ? $addressMap[(int) $recordId] : '';
			if ($address === '' && !empty($info['account_id']) && isset($accountAddrMap[$info['account_id']])) {
				$address = $accountAddrMap[$info['account_id']];
			}
			if ($phone !== '') {
				$phone = Vtiger_MkPhoneFormat_Helper::formatDisplay($phone);
				$recordModel->set('mk_customer_phone', $phone);
			}
			if ($email !== '') {
				$recordModel->set('mk_customer_email', $email);
			}
			$recordModel->set('mk_list_phone', $phone !== '' ? $phone : '—');
			$recordModel->set('mk_list_email', $email !== '' ? $email : '—');
			$recordModel->set('mk_list_address', $address !== '' ? $address : '—');
			$listViewRecordModels[$recordId] = $recordModel;
		}
	}

	/**
	 * Map salesorderid => warehouse display name (from linked goods issue).
	 *
	 * @param array $salesOrderIds
	 * @return array
	 */
	protected function loadWarehouseNamesBySalesOrderIds(array $salesOrderIds) {
		$ids = array();
		foreach ($salesOrderIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[] = $id;
			}
		}
		$ids = array_values(array_unique($ids));
		if (empty($ids)) {
			return array();
		}
		$db = PearDatabase::getInstance();
		$rs = $db->pquery(
			'SELECT gi.salesorder_id, gi.warehouse_id, gi.storage_location
			 FROM vtiger_goodsissue gi
			 WHERE gi.deleted = 0 AND gi.salesorder_id IN (' . generateQuestionMarks($ids) . ')
			 ORDER BY gi.issueid DESC',
			$ids
		);
		$map = array();
		require_once 'modules/Warehouse/helpers/WarehouseRegistry.php';
		if ($rs) {
			while ($row = $db->fetchByAssoc($rs)) {
				$soId = (int) (isset($row['salesorder_id']) ? $row['salesorder_id'] : 0);
				if ($soId <= 0 || isset($map[$soId])) {
					continue;
				}
				$whId = trim((string) (isset($row['warehouse_id']) ? $row['warehouse_id'] : ''));
				$name = $whId !== '' ? Warehouse_Registry::getName($whId) : '';
				if ($name === '') {
					$name = trim(decode_html((string) (isset($row['storage_location']) ? $row['storage_location'] : '')));
				}
				if ($name !== '') {
					$map[$soId] = $name;
				}
			}
		}
		return $map;
	}

	/**
	 * List money for SALES BA.
	 * Tổng cộng is the order total. Còn lại is that total minus Khách đã trả.
	 * Unit prices already include VAT — do not invent +8% tax.
	 *
	 * @return array{grand:float,remaining:float}|null
	 */
	protected function resolveDisplayAmounts(Vtiger_Record_Model $recordModel) {
		$recordId = (int) $recordModel->getId();
		if ($recordId <= 0) {
			return null;
		}

		$db = PearDatabase::getInstance();
		$headerResult = $db->pquery(
			'SELECT subtotal, total, pre_tax_total, discount_amount, discount_percent,
			        s_h_amount, adjustment, received
			 FROM vtiger_salesorder WHERE salesorderid = ?',
			array($recordId)
		);
		if (!$headerResult || $db->num_rows($headerResult) === 0) {
			return null;
		}

		$headerSubTotal = (float) $db->query_result($headerResult, 0, 'subtotal');
		$headerTotal = (float) $db->query_result($headerResult, 0, 'total');
		$discount = (float) $db->query_result($headerResult, 0, 'discount_amount');
		$discountPct = (float) $db->query_result($headerResult, 0, 'discount_percent');
		$shipping = (float) $db->query_result($headerResult, 0, 's_h_amount');
		$adjustment = (float) $db->query_result($headerResult, 0, 'adjustment');
		$paid = (float) $db->query_result($headerResult, 0, 'received');
		if ($paid < 0) {
			$paid = 0;
		}

		$lineResult = $db->pquery(
			'SELECT COALESCE(SUM(quantity * listprice), 0) AS line_subtotal FROM vtiger_inventoryproductrel WHERE id = ?',
			array($recordId)
		);
		$lineSubTotal = (float) $db->query_result($lineResult, 0, 'line_subtotal');

		$subTotal = $headerSubTotal > 0 ? $headerSubTotal : $lineSubTotal;
		if ($lineSubTotal > 0) {
			if ($headerSubTotal <= 0) {
				$subTotal = $lineSubTotal;
			} elseif ($lineSubTotal > ($headerSubTotal * 50) || $headerSubTotal > ($lineSubTotal * 50)) {
				// Prefer the more coherent of the two
				$subTotal = min($headerSubTotal, $lineSubTotal);
				if ($subTotal <= 0) {
					$subTotal = max($headerSubTotal, $lineSubTotal);
				}
			} else {
				// Line sum is BA source of truth for goods value
				$subTotal = $lineSubTotal;
			}
		}

		if ($discount <= 0 && $discountPct > 0 && $subTotal > 0) {
			$discount = $subTotal * $discountPct / 100;
		}

		$netFromLines = max(0.0, $subTotal - $discount + $shipping + $adjustment);

		// Prefer stored header total (quote→SO writes total after chiết khấu).
		// Do NOT force grand back to full line sum when header already reflects discount.
		$grand = $netFromLines;
		if ($headerTotal > 0) {
			// Infer %/amount discount missing on old rows: header < goods
			if ($discount <= 0 && $discountPct <= 0 && $subTotal > 0 && $headerTotal + 0.5 < $subTotal) {
				$discount = max(0.0, $subTotal + $shipping + $adjustment - $headerTotal);
				$netFromLines = max(0.0, $subTotal - $discount + $shipping + $adjustment);
			}
			$ratio = $headerTotal / max($netFromLines > 0 ? $netFromLines : $subTotal, 1);
			// Strip invented ~8% VAT on header
			if ($ratio > 1.05 && $ratio < 1.12 && abs($headerTotal - $netFromLines * 1.08) < max(100, $netFromLines * 0.02)) {
				$grand = $netFromLines;
			} elseif ($headerTotal > 0 && ($subTotal <= 0 || $headerTotal <= $subTotal * 1.05 + max(100, $subTotal * 0.02))) {
				// Accept discounted header even when ratio < 0.85 (e.g. 30% chiết khấu)
				$grand = $headerTotal;
			} elseif ($netFromLines > 0) {
				$grand = $netFromLines;
			} else {
				$grand = $headerTotal;
			}
		}

		if ($grand <= 0 && $headerTotal > 0) {
			$grand = $headerTotal;
		}
		if ($grand <= 0 && $paid <= 0) {
			return null;
		}
		$remaining = $grand - $paid;
		if ($remaining < 0) {
			$remaining = 0;
		}
		return array(
			'grand' => $grand,
			'remaining' => $remaining,
		);
	}

	protected function isToolsOrdersContext() {
		return strtoupper((string) ($_REQUEST['app'] ?? '')) === 'TOOLS';
	}

	/**
	 * Picklist values for team_group (must match DB exactly).
	 * @return array
	 */
	protected function getTeamGroupPicklistValues() {
		return array('MKT', 'Sale', 'Support', 'Other');
	}

	/**
	 * Map user groups + role text to a team_group picklist value.
	 *
	 * Priority rules (strongest first):
	 * 1) Role-based mapping (exact first, then keyword inference).
	 * 2) Group-based mapping (exact first, then keyword inference).
	 * 3) Keyword fallback on combined text.
	 *
	 * Returned value is canonical: MKT|Sale|Support|Other.
	 */
	public function getUserTeam() {
		$currentUser = Users_Record_Model::getCurrentUserModel();
		if ($currentUser->isAdminUser()) {
			$this->toolsOrdersDebugLog('getUserTeam: admin -> null (see all)');
			return null;
		}

		$db = PearDatabase::getInstance();
		$groupSignals = array();
		$roleSignals = array();
		$groupIds = Vtiger_Util_Helper::getGroupsIdsForUsers($currentUser->getId());

		if (!empty($groupIds)) {
			$placeholders = generateQuestionMarks($groupIds);
			$result = $db->pquery("SELECT groupname FROM vtiger_groups WHERE groupid IN ($placeholders)", $groupIds);
			$count = $db->num_rows($result);
			for ($i = 0; $i < $count; $i++) {
				$groupSignals[] = (string) $db->query_result($result, $i, 'groupname');
			}
		}

		$roleId = $currentUser->get('roleid');
		if (!empty($roleId)) {
			$roleResult = $db->pquery('SELECT rolename FROM vtiger_role WHERE roleid = ?', array($roleId));
			if ($db->num_rows($roleResult)) {
				$roleSignals[] = (string) $db->query_result($roleResult, 0, 'rolename');
			}
		}

		$joined = trim(implode(' ', array_merge($roleSignals, $groupSignals)));
		if ($this->isExecutiveVisibilityRole($joined)) {
			$this->toolsOrdersDebugLog(
				'getUserTeam: executive role detected -> null (see all). user=' . $currentUser->getId()
				. ' roleSignals=' . json_encode($roleSignals)
				. ' groupSignals=' . json_encode($groupSignals)
			);
			return null;
		}

		$allowed = $this->getTeamGroupPicklistValues();
		$userId = $currentUser->getId();

		// 1) ROLE mapping
		$roleText = trim(implode(' ', $roleSignals));
		foreach ($roleSignals as $raw) {
			$t = trim($raw);
			if ($t !== '' && in_array($t, $allowed, true)) {
				$this->toolsOrdersDebugLog('getUserTeam: ROLE exact match user=' . $userId . ' role="' . $t . '" -> ' . $t . ' matched=ROLE_EXACT');
				return $t;
			}
		}
		if ($roleText !== '') {
			$roleTeam = $this->inferTeamFromRoleText($roleText);
			$this->toolsOrdersDebugLog('getUserTeam: ROLE inferred user=' . $userId . ' roleText="' . $roleText . '" -> ' . $roleTeam . ' matched=ROLE_INFER roleSignals=' . json_encode($roleSignals) . ' groupSignals=' . json_encode($groupSignals));
			if (in_array($roleTeam, $allowed, true)) {
				return $roleTeam;
			}
		}

		// 2) GROUP mapping
		foreach ($groupSignals as $raw) {
			$t = trim($raw);
			if ($t !== '' && in_array($t, $allowed, true)) {
				$this->toolsOrdersDebugLog('getUserTeam: GROUP exact match user=' . $userId . ' group="' . $t . '" -> ' . $t . ' matched=GROUP_EXACT roleSignals=' . json_encode($roleSignals));
				return $t;
			}
		}

		if (!empty($groupSignals)) {
			$groupJoined = trim(implode(' ', $groupSignals));
			$groupTeam = $this->inferTeamFromText($groupJoined);
			$this->toolsOrdersDebugLog('getUserTeam: GROUP inferred user=' . $userId . ' groupJoined="' . $groupJoined . '" -> ' . $groupTeam . ' matched=GROUP_INFER roleSignals=' . json_encode($roleSignals) . ' groupSignals=' . json_encode($groupSignals));
			if (in_array($groupTeam, $allowed, true)) {
				return $groupTeam;
			}
		}

		// 3) Keyword fallback
		$team = $this->inferTeamFromText($joined);
		$this->toolsOrdersDebugLog('getUserTeam: FALLBACK inferred user=' . $userId . ' text="' . $joined . '" -> ' . $team . ' matched=FALLBACK');
		return $team;
	}

	protected function isExecutiveVisibilityRole($text) {
		return (bool) preg_match('/\b(ceo|chief executive|vice president|organization|administrator)\b|giám đốc|tổng giám đốc/iu', (string) $text);
	}

	/**
	 * @param string $text
	 * @return string one of MKT|Sale|Support|Other
	 */
	protected function inferTeamFromText($text) {
		$t = $text;
		// MKT / marketing (before generic "sale" to reduce overlap with mixed titles)
		if (preg_match('/\b(mkt|marketing)\b/iu', $t)) {
			return 'MKT';
		}
		// Sale / Sales — word boundaries avoid matching "...sale" inside unrelated tokens
		if (preg_match('/\b(sales|sale)\b/iu', $t)) {
			return 'Sale';
		}
		if (preg_match('/\b(support)\b/iu', $t)) {
			return 'Support';
		}
		return 'Other';
	}

	/**
	 * Role inference: must prefer Sale over MKT so that Sales roles are not overridden
	 * by Marketing groups.
	 */
	protected function inferTeamFromRoleText($text) {
		$t = (string) $text;
		if (preg_match('/\b(sales|sale)\b/iu', $t)) {
			return 'Sale';
		}
		if (preg_match('/\b(mkt|marketing)\b/iu', $t)) {
			return 'MKT';
		}
		if (preg_match('/\b(support)\b/iu', $t)) {
			return 'Support';
		}
		return 'Other';
	}

	protected function toolsOrdersDebugLog($message) {
		if (!self::TOOLS_ORDERS_DEBUG_LOG) {
			return;
		}
		$dir = dirname(dirname(dirname(dirname(__FILE__)))) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		$line = date('Y-m-d H:i:s') . ' [ListView] ' . $message . "\n";
		@file_put_contents($dir . DIRECTORY_SEPARATOR . 'tools_orders_debug.log', $line, FILE_APPEND);
	}

	public function getQuery() {
		$listQuery = parent::getQuery();
		if ($this->isToolsOrdersContext()) {
			$userTeam = $this->getUserTeam();
			if ($userTeam === null) {
				return $listQuery;
			}

			$this->toolsOrdersDebugLog('getQuery: userTeam=' . $userTeam);
			$escapedTeam = PearDatabase::getInstance()->sql_escape_string($userTeam);
			// Custom internal-order fields were created on vtiger_salesorder table (not vtiger_salesordercf).
			$sqlClause = " AND vtiger_salesorder.team_group = '" . $escapedTeam . "'";
			$this->toolsOrdersDebugLog('getQuery: sqlClause=' . $sqlClause);
			return $listQuery . $sqlClause;
		}

		// Mở từ chuông thu tiền (?mk_open_record=<id>) → bỏ qua các filter
		// danh sách (đơn đã rời list / scope franchise-retail) để chắc chắn
		// đơn cần xem vẫn xuất hiện và panel drop-down mở được ngay.
		if ($this->hasOpenRecordRequest()) {
			return $this->appendOpenRecordFilter($listQuery);
		}

		$listQuery = $this->appendLeftSalesOrderListFilter($listQuery);

		$listQuery = $this->appendOpenRecordFilter($listQuery);

		$scope = $this->resolveSalesOrderListScope();
		if ($scope === 'franchise') {
			return $this->appendBalanceModeFilter($this->appendSalesOrderScopeFilter($listQuery, 'franchise'));
		}
		if ($scope === 'retail') {
			return $this->appendBalanceModeFilter($this->appendSalesOrderScopeFilter($listQuery, 'retail'));
		}
		return $this->appendBalanceModeFilter($listQuery);
	}

	/**
	 * Request hiện tại có mk_open_record hợp lệ không.
	 */
	protected function hasOpenRecordRequest() {
		$raw = isset($_REQUEST['mk_open_record']) ? trim((string) $_REQUEST['mk_open_record']) : '';
		return ($raw !== '' && preg_match('/^\d+$/', $raw));
	}

	/**
	 * SALES list: after xác nhận xuất kho, đơn rời list Đơn hàng → theo dõi ở Trạng thái đơn hàng.
	 * Keep only Phiếu tạm / Đã xác nhận / Đã hủy (and unknown early statuses).
	 *
	 * @param string $listQuery
	 * @return string
	 */
	protected function appendLeftSalesOrderListFilter($listQuery) {
		$listQuery = (string) $listQuery;
		if ($listQuery === '') {
			return $listQuery;
		}
		if (strtoupper(trim((string) (isset($_REQUEST['app']) ? $_REQUEST['app'] : ''))) !== 'SALES') {
			return $listQuery;
		}
		if ($this->isToolsOrdersContext()) {
			return $listQuery;
		}
		if (stripos($listQuery, 'mk_so_left_list_filter') !== false) {
			return $listQuery;
		}
		$left = array(
			'Delivered', 'waiting_print', 'picking', 'packed', 'shipped', 'rejected',
			'Đã giao', 'Hoàn thành', 'Đã hoàn thành', 'Đang sử dụng',
			'Chờ soạn', 'Chờ in phiếu', 'Đang soạn', 'Đã soạn', 'Đang giao hàng', 'Từ chối',
		);
		$escaped = array();
		$db = PearDatabase::getInstance();
		foreach ($left as $status) {
			$escaped[] = "'" . $db->sql_escape_string($status) . "'";
		}
		return $listQuery . ' AND vtiger_salesorder.sostatus NOT IN (' . implode(',', $escaped) . ') /* mk_so_left_list_filter */';
	}

	/**
	 * Khi mở list bằng ?mk_open_record=<id> (link từ chuông thu tiền),
	 * chỉ hiển thị đúng đơn đó để panel drop-down mở được ngay.
	 */
	protected function appendOpenRecordFilter($listQuery) {
		$listQuery = (string) $listQuery;
		$raw = isset($_REQUEST['mk_open_record']) ? trim((string) $_REQUEST['mk_open_record']) : '';
		if ($raw === '' || !preg_match('/^\d+$/', $raw)) {
			return $listQuery;
		}
		if (stripos($listQuery, 'mk_open_record_filter') !== false) {
			return $listQuery;
		}
		return $listQuery . ' AND vtiger_salesorder.salesorderid = ' . (int) $raw . ' /* mk_open_record_filter */';
	}

	/**
	 * Filter Còn lại: due = still unpaid, settled = paid in full.
	 */
	protected function appendBalanceModeFilter($listQuery) {
		$listQuery = (string) $listQuery;
		$mode = isset($_REQUEST['mk_balance_mode']) ? trim((string) $_REQUEST['mk_balance_mode']) : '';
		if ($listQuery === '' || ($mode !== 'due' && $mode !== 'settled')) {
			return $listQuery;
		}
		if (stripos($listQuery, 'mk_balance_mode_filter') !== false) {
			return $listQuery;
		}
		$remain = '(IFNULL(vtiger_salesorder.total,0) - IFNULL(vtiger_salesorder.received,0))';
		if ($mode === 'due') {
			return $listQuery . ' AND ' . $remain . ' > 0.5 /* mk_balance_mode_filter */';
		}
		return $listQuery . ' AND IFNULL(vtiger_salesorder.total,0) > 0 AND ' . $remain . ' <= 0.5 /* mk_balance_mode_filter */';
	}

	/**
	 * Sales list tabs: franchise = customer code TUIBAO, retail = KL or MIUTEA.
	 * Prefer vtiger_salesorder.customerno. If that is empty, fall back to the linked account/contact code.
	 *
	 * @return string all|franchise|retail
	 */
	protected function resolveSalesOrderListScope() {
		$raw = strtolower(trim((string) $this->get('mk_so_scope')));
		if ($raw === '' && isset($_REQUEST['mk_so_scope'])) {
			$raw = strtolower(trim((string) $_REQUEST['mk_so_scope']));
		}
		if ($raw === 'franchise' || $raw === 'nhuong_quyen' || $raw === 'nq') {
			return 'franchise';
		}
		if ($raw === 'retail' || $raw === 'ban_le') {
			return 'retail';
		}
		return 'all';
	}

	/**
	 * @param string $listQuery
	 * @param string $scope franchise|retail
	 * @return string
	 */
	protected function appendSalesOrderScopeFilter($listQuery, $scope) {
		$listQuery = (string) $listQuery;
		$marker = $scope === 'franchise' ? 'mk_so_scope_franchise' : 'mk_so_scope_retail';
		if ($listQuery === '' || stripos($listQuery, $marker) !== false) {
			return $listQuery;
		}

		$code = "UPPER(TRIM(IFNULL(vtiger_salesorder.customerno,'')))";
		if ($scope === 'franchise') {
			$codeMatch = $code . " LIKE 'TUIBAO%'";
			$accountMatch = "UPPER(TRIM(IFNULL(soa.account_no,''))) LIKE 'TUIBAO%'";
			$contactMatch = "UPPER(TRIM(IFNULL(soc.contact_no,''))) LIKE 'TUIBAO%'";
		} else {
			$codeMatch = "(" . $code . " LIKE 'KL%' OR " . $code . " LIKE 'MIUTEA%')";
			$accountMatch = "(UPPER(TRIM(IFNULL(soa.account_no,''))) LIKE 'KL%' OR UPPER(TRIM(IFNULL(soa.account_no,''))) LIKE 'MIUTEA%')";
			$contactMatch = "(UPPER(TRIM(IFNULL(soc.contact_no,''))) LIKE 'KL%' OR UPPER(TRIM(IFNULL(soc.contact_no,''))) LIKE 'MIUTEA%')";
		}

		$fragment = " AND (
			/* " . $marker . " */
			(
				TRIM(IFNULL(vtiger_salesorder.customerno,'')) <> ''
				AND " . $codeMatch . "
			)
			OR (
				TRIM(IFNULL(vtiger_salesorder.customerno,'')) = ''
				AND (
					EXISTS (
						SELECT 1 FROM vtiger_account soa
						INNER JOIN vtiger_crmentity soae
							ON soae.crmid = soa.accountid AND soae.deleted = 0
						WHERE soa.accountid = vtiger_salesorder.accountid
							AND " . $accountMatch . "
					)
					OR EXISTS (
						SELECT 1 FROM vtiger_contactdetails soc
						INNER JOIN vtiger_crmentity soce
							ON soce.crmid = soc.contactid AND soce.deleted = 0
						WHERE soc.contactid = vtiger_salesorder.contactid
							AND " . $contactMatch . "
					)
				)
			)
		) ";

		if (preg_match('/\sORDER\s+BY\s/i', $listQuery)) {
			return preg_replace('/\sORDER\s+BY\s/i', $fragment . ' ORDER BY ', $listQuery, 1);
		}
		if (preg_match('/\sGROUP\s+BY\s/i', $listQuery)) {
			return preg_replace('/\sGROUP\s+BY\s/i', $fragment . ' GROUP BY ', $listQuery, 1);
		}
		if (preg_match('/\sLIMIT\s+/i', $listQuery)) {
			return preg_replace('/\sLIMIT\s+/i', $fragment . ' LIMIT ', $listQuery, 1);
		}
		return $listQuery . $fragment;
	}
}