<?php
/*+***********************************************************************************
 * Quản lý vòng đời khách hàng — SERVICE NGHIỆP VỤ.
 *
 * Gom dữ liệu về 1 nơi: khách là ai · mô hình kinh doanh · giai đoạn vòng đời
 * · chăm sóc ra sao · hẹn khi nào · cần nhắc gì (cảnh báo).
 *
 * Phân quyền:
 *   - Sale: chỉ khách của mình (lọc smownerid)
 *   - Leader / CEO / Admin: thấy tất cả
 *
 * @date 2026-11-24
 *************************************************************************************/

require_once 'modules/Vtiger/models/LifecycleStageService.php';
require_once 'modules/Reports/helpers/ProductBucketHelper.php';

class Vtiger_LifecycleCustomerService {

	const MODULE = 'Contacts';

	/* ------------------------------------------------------------------
	 * PHÂN QUYỀN
	 * ------------------------------------------------------------------ */

	/**
	 * Người dùng có xem được tất cả khách không (Admin / CEO / Sale Manager).
	 *
	 * @param Users_Record_Model|null $user
	 * @return bool
	 */
	public static function canSeeAll($user = null) {
		if ($user === null) {
			try {
				$user = Users_Record_Model::getCurrentUserModel();
			} catch (Exception $e) {
				$user = null;
			}
		}
		if (!$user) {
			return false;
		}
		try {
			if (method_exists($user, 'isAdminUser') && $user->isAdminUser()) {
				return true;
			}
		} catch (Exception $e) {
			// ignore
		}
		$role = self::roleName($user);
		if ($role === '') {
			return false;
		}
		$lower = function_exists('mb_strtolower') ? mb_strtolower($role, 'UTF-8') : strtolower($role);
		/* CEO / Sale Manager / Supervisor — cấp quản lý → thấy tất cả. */
		if (strpos($lower, 'ceo') !== false) {
			return true;
		}
		if (strpos($lower, 'manager') !== false) {
			return true;
		}
		if (strpos($lower, 'supervisor') !== false) {
			return true;
		}
		if (strpos($lower, 'ktt') !== false || strpos($lower, 'giám') !== false) {
			return true;
		}
		return false;
	}

	/**
	 * Tên role của user (đọc thẳng DB cho chắc chắn).
	 *
	 * @param Users_Record_Model $user
	 * @return string
	 */
	public static function roleName($user) {
		$userId = 0;
		try {
			if (is_object($user) && method_exists($user, 'getId')) {
				$userId = (int) $user->getId();
			}
		} catch (Exception $e) {
			$userId = 0;
		}
		if ($userId > 0) {
			try {
				if (is_object($user) && method_exists($user, 'getRole')) {
					$roleId = $user->getRole();
					if (!empty($roleId)) {
						$db = PearDatabase::getInstance();
						$res = $db->pquery('SELECT rolename FROM vtiger_role WHERE roleid = ? LIMIT 1', array($roleId));
						if ($res && $db->num_rows($res) > 0) {
							$name = trim((string) $db->query_result($res, 0, 'rolename'));
							if ($name !== '') {
								return $name;
							}
						}
					}
				}
			} catch (Exception $e) {
				// ignore
			}
			try {
				$db = PearDatabase::getInstance();
				$res = $db->pquery(
					"SELECT r.rolename FROM vtiger_users u
					 LEFT JOIN vtiger_userrole ur ON ur.userid = u.id
					 LEFT JOIN vtiger_role r ON r.roleid = ur.roleid
					 WHERE u.id = ? LIMIT 1",
					array($userId)
				);
				if ($res && $db->num_rows($res) > 0) {
					$name = trim((string) $db->query_result($res, 0, 'rolename'));
					if ($name !== '') {
						return $name;
					}
				}
			} catch (Exception $e) {
				// ignore
			}
		}
		try {
			if (is_object($user) && method_exists($user, 'getUserRoleName')) {
				return trim((string) $user->getUserRoleName());
			}
		} catch (Exception $e) {
			// ignore
		}
		return '';
	}

	/**
	 * Danh sách nhân viên (chỉ khi xem được tất cả).
	 *
	 * @return array list{id,name}
	 */
	public static function listUsers() {
		$db = PearDatabase::getInstance();
		$out = array();
		try {
			$res = $db->pquery(
				"SELECT id, user_name, first_name, last_name FROM vtiger_users
				 WHERE status = 'Active' AND deleted = 0 ORDER BY last_name, first_name",
				array()
			);
			while ($row = $db->fetchByAssoc($res)) {
				$name = trim((string) $row['first_name'] . ' ' . (string) $row['last_name']);
				if ($name === '') {
					$name = (string) $row['user_name'];
				}
				$out[] = array('id' => (int) $row['id'], 'name' => $name);
			}
		} catch (Exception $e) {
			// ignore
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * LỊCH SỬ MUA NGUYÊN LIỆU
	 * ------------------------------------------------------------------ */

	/**
	 * Thống kê mua nguyên liệu theo contact.
	 *
	 * Tính theo đơn NGUYÊN LIỆU đã xuất kho (goodsissue shipped/completed) —
	 * đúng yêu cầu "đã mua = từng mua nguyên liệu bất kỳ lần nào".
	 *
	 * @param array $contactIds
	 * @return array contactid => array{orders,amount,last_day,days_since}
	 */
	public static function purchaseStats(array $contactIds) {
		$out = array();
		$ids = array_values(array_unique(array_filter(array_map('intval', $contactIds))));
		if (empty($ids)) {
			return $out;
		}
		$db = PearDatabase::getInstance();
		$in = implode(',', $ids);

		$shipped = array();
		try {
			$res = $db->pquery(
				"SELECT salesorder_id, MIN(createdtime) AS createdtime
				 FROM vtiger_goodsissue
				 WHERE deleted = 0 AND salesorder_id > 0 AND status IN ('shipped','completed')
				 GROUP BY salesorder_id"
			);
			while ($row = $db->fetchByAssoc($res)) {
				$shipped[(int) $row['salesorder_id']] = trim((string) $row['createdtime']);
			}
		} catch (Exception $e) {
			return $out;
		}
		if (empty($shipped)) {
			return $out;
		}

		$agg = array();
		try {
			$res = $db->pquery(
				"SELECT so.salesorderid, so.contactid,
						ip.quantity, ip.listprice, ip.discount_percent, ip.discount_amount,
						COALESCE(ps.productsservicesname, pr.productname, sv.servicename, '') AS pname,
						COALESCE(ps.product_group, '') AS pgroup,
						COALESCE(ps.service_category, '') AS scat2,
						COALESCE(ps.item_type, '') AS itype,
						COALESCE(pr.productcategory, '') AS pcat,
						COALESCE(sv.servicecategory, '') AS scat
				 FROM vtiger_inventoryproductrel ip
				 INNER JOIN vtiger_salesorder so ON so.salesorderid = ip.id
				 INNER JOIN vtiger_crmentity ce ON ce.crmid = so.salesorderid AND ce.deleted = 0
				 LEFT JOIN vtiger_productsservices ps ON ps.productsservicesid = ip.productid
				 LEFT JOIN vtiger_products pr ON pr.productid = ip.productid
				 LEFT JOIN vtiger_service sv ON sv.serviceid = ip.productid
				 WHERE so.contactid IN ($in)
					  AND LOWER(COALESCE(so.sostatus,'')) NOT IN ('cancelled','canceled')"
			);
			while ($row = $db->fetchByAssoc($res)) {
				$soId = (int) $row['salesorderid'];
				if (!isset($shipped[$soId])) {
					continue;
				}
				$bucket = Reports_ProductBucket_Helper::classify(
					(string) $row['pname'],
					(string) $row['pcat'],
					(string) $row['scat'],
					(string) $row['pgroup'],
					(string) $row['scat2'],
					(string) $row['itype']
				);
				if ($bucket !== Reports_ProductBucket_Helper::INGREDIENT) {
					continue;
				}
				$cid = (int) $row['contactid'];
				if ($cid <= 0) {
					continue;
				}
				$qty = (float) $row['quantity'];
				$price = (float) $row['listprice'];
				$disc = (float) $row['discount_amount'];
				if ($disc == 0.0) {
					$disc = $qty * $price * (float) $row['discount_percent'] / 100.0;
				}
				$amount = round($qty * $price - $disc, 2);
				if (!isset($agg[$cid])) {
					$agg[$cid] = array('amount' => 0.0, 'orders' => 0, 'last_day' => '', 'seen' => array());
				}
				if (!isset($agg[$cid]['seen'][$soId])) {
					$agg[$cid]['seen'][$soId] = true;
					$agg[$cid]['orders']++;
				}
				$agg[$cid]['amount'] += $amount;
				$when = substr($shipped[$soId], 0, 10);
				if ($when !== '' && ($agg[$cid]['last_day'] === '' || $when > $agg[$cid]['last_day'])) {
					$agg[$cid]['last_day'] = $when;
				}
			}
		} catch (Exception $e) {
			return $out;
		}

		$today = strtotime(date('Y-m-d 00:00:00'));
		foreach ($agg as $cid => $data) {
			$days = null;
			if ($data['last_day'] !== '') {
				$ts = strtotime($data['last_day'] . ' 00:00:00');
				if ($ts) {
					$days = (int) floor(($today - $ts) / 86400);
				}
			}
			$out[$cid] = array(
				'orders' => (int) $data['orders'],
				'amount' => round((float) $data['amount'], 2),
				'last_day' => (string) $data['last_day'],
				'days_since' => $days,
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * CHĂM SÓC & HẸN LỊCH
	 * ------------------------------------------------------------------ */

	/**
	 * Lần chăm sóc gần nhất + việc cần làm của khách.
	 *
	 * @param array $contactIds
	 * @return array contactid => array{last_care_at, last_care_label, care_count, next_action}
	 */
	public static function careStats(array $contactIds) {
		$out = array();
		$ids = array_values(array_unique(array_filter(array_map('intval', $contactIds))));
		if (empty($ids)) {
			return $out;
		}
		$db = PearDatabase::getInstance();
		$in = implode(',', $ids);
		try {
			$res = $db->pquery(
				"SELECT record_id, MAX(created_at) AS last_at, COUNT(*) AS c
				 FROM mk_care_activity
				 WHERE module = 'Contacts' AND record_id IN ($in)
				 GROUP BY record_id"
			);
			while ($row = $db->fetchByAssoc($res)) {
				$cid = (int) $row['record_id'];
				$out[$cid] = array(
					'last_care_at' => trim((string) $row['last_at']),
					'care_count' => (int) $row['c'],
					'last_care_label' => '',
					'next_action' => '',
				);
			}
		} catch (Exception $e) {
			// ignore
		}
		/* Nhãn lần chăm sóc gần nhất */
		try {
			$res = $db->pquery(
				"SELECT ca.record_id, ca.result_label
				 FROM mk_care_activity ca
				 INNER JOIN (
						SELECT record_id, MAX(created_at) AS mx
						FROM mk_care_activity WHERE module = 'Contacts' AND record_id IN ($in)
						GROUP BY record_id
				 ) t ON t.record_id = ca.record_id AND t.mx = ca.created_at
				 WHERE ca.module = 'Contacts'"
			);
			while ($row = $db->fetchByAssoc($res)) {
				$cid = (int) $row['record_id'];
				if (!isset($out[$cid])) {
					$out[$cid] = array('last_care_at' => '', 'care_count' => 0, 'last_care_label' => '', 'next_action' => '');
				}
				$out[$cid]['last_care_label'] = trim((string) $row['result_label']);
			}
		} catch (Exception $e) {
			// ignore
		}
		/* Việc cần làm (next_action) */
		try {
			$res = $db->pquery(
				"SELECT contactid, next_action FROM bace_contact_profile WHERE contactid IN ($in)"
			);
			while ($row = $db->fetchByAssoc($res)) {
				$cid = (int) $row['contactid'];
				if (!isset($out[$cid])) {
					$out[$cid] = array('last_care_at' => '', 'care_count' => 0, 'last_care_label' => '', 'next_action' => '');
				}
				$out[$cid]['next_action'] = trim((string) $row['next_action']);
			}
		} catch (Exception $e) {
			// ignore
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * TAG
	 * ------------------------------------------------------------------ */

	/**
	 * Tag của các khách.
	 *
	 * @param array $contactIds
	 * @return array contactid => array(tag)
	 */
	public static function tagsForContacts(array $contactIds) {
		$out = array();
		$ids = array_values(array_unique(array_filter(array_map('intval', $contactIds))));
		if (empty($ids)) {
			return $out;
		}
		$db = PearDatabase::getInstance();
		$in = implode(',', $ids);
		try {
			$res = $db->pquery(
				"SELECT fo.object_id, t.tag
				 FROM vtiger_freetagged_objects fo
				 INNER JOIN vtiger_freetags t ON t.id = fo.tag_id
				 WHERE fo.module = 'Contacts' AND fo.object_id IN ($in)
				 ORDER BY fo.tagged_on ASC"
			);
			while ($row = $db->fetchByAssoc($res)) {
				$cid = (int) $row['object_id'];
				if (!isset($out[$cid])) {
					$out[$cid] = array();
				}
				$out[$cid][] = decode_html((string) $row['tag']);
			}
		} catch (Exception $e) {
			// ignore
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * DANH SÁCH KHÁCH
	 * ------------------------------------------------------------------ */

	/**
	 * Danh sách khách + giai đoạn vòng đời.
	 *
	 * @param array $filters {
	 *   stage, business_model, owner_id, keyword, idle_days, care_state,
	 *   limit, offset
	 * }
	 * @return array{rows,total,filters}
	 */
	public static function listCustomers(array $filters = array()) {
		Vtiger_LifecycleStageService::ensureSchema();
		$db = PearDatabase::getInstance();

		$limit = isset($filters['limit']) ? (int) $filters['limit'] : 50;
		if ($limit <= 0) {
			$limit = 50;
		}
		if ($limit > 500) {
			$limit = 500;
		}
		$offset = isset($filters['offset']) ? (int) $filters['offset'] : 0;
		if ($offset < 0) {
			$offset = 0;
		}

		$where = array('ce.deleted = 0');
		$params = array();

		$ownerId = isset($filters['owner_id']) ? (int) $filters['owner_id'] : 0;
		if ($ownerId > 0) {
			$where[] = 'ce.smownerid = ?';
			$params[] = $ownerId;
		}
		$model = trim((string) (isset($filters['business_model']) ? $filters['business_model'] : ''));
		if ($model !== '') {
			$where[] = 'cp.business_model = ?';
			$params[] = $model;
		}
		$keyword = trim((string) (isset($filters['keyword']) ? $filters['keyword'] : ''));
		if ($keyword !== '') {
			$like = '%' . $keyword . '%';
			$where[] = '(cd.firstname LIKE ? OR cd.lastname LIKE ? OR cd.contact_no LIKE ? OR cd.phone LIKE ? OR cd.mobile LIKE ?)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql = "SELECT cd.contactid, cd.contact_no, cd.firstname, cd.lastname, cd.phone, cd.mobile,
					ce.smownerid, ce.modifiedtime, ce.createdtime,
					COALESCE(cp.business_model, '') AS business_model,
					COALESCE(cp.next_action, '') AS next_action,
					COALESCE(cp.lifecycle_stage, '') AS stage_current,
					COALESCE(cp.lifecycle_stage_manual, '') AS stage_manual,
					COALESCE(acc.accountname, '') AS accountname
			 FROM vtiger_contactdetails cd
			 INNER JOIN vtiger_crmentity ce ON ce.crmid = cd.contactid AND ce.deleted = 0
			 LEFT JOIN bace_contact_profile cp ON cp.contactid = cd.contactid
			 LEFT JOIN vtiger_account acc ON acc.accountid = cd.accountid
			 WHERE " . implode(' AND ', $where) . "
			 ORDER BY ce.modifiedtime DESC, cd.contactid DESC";

		try {
			$res = $db->pquery($sql, $params);
		} catch (Exception $e) {
			return array('rows' => array(), 'total' => 0, 'error' => $e->getMessage());
		}
		$all = array();
		while ($row = $db->fetchByAssoc($res)) {
			$all[] = $row;
		}
		$totalAll = count($all);

		$ids = array();
		foreach ($all as $row) {
			$ids[] = (int) $row['contactid'];
		}
		$purchases = self::purchaseStats($ids);
		$cares = self::careStats($ids);
		$tags = self::tagsForContacts($ids);

		$rows = array();
		$stageCounts = array();
		foreach ($all as $row) {
			$cid = (int) $row['contactid'];
			$tagsFor = isset($tags[$cid]) ? $tags[$cid] : array();
			$pur = isset($purchases[$cid])
				? $purchases[$cid]
				: array('orders' => 0, 'amount' => 0.0, 'last_day' => '', 'days_since' => null);
			$care = isset($cares[$cid])
				? $cares[$cid]
				: array('last_care_at' => '', 'care_count' => 0, 'last_care_label' => '', 'next_action' => '');

			$stage = Vtiger_LifecycleStageService::resolveStage(array(
				'orders' => $pur['orders'],
				'days_since' => $pur['days_since'],
				'tags' => $tagsFor,
				'business_model' => (string) $row['business_model'],
				'stage_manual' => (string) $row['stage_manual'],
				'stage_current' => (string) $row['stage_current'],
			));

			$model = trim((string) $row['business_model']);
			$threshold = Vtiger_LifecycleStageService::thresholdDays($stage['code'], $model);

			$alerts = array();
			if ($pur['orders'] <= 0) {
				$alerts[] = array(
					'code' => 'chua_mua_gi',
					'label' => 'Chưa mua nguyên liệu nào',
					'level' => 'warn',
				);
			} elseif ($threshold > 0 && $pur['days_since'] !== null && (int) $pur['days_since'] >= $threshold) {
				$alerts[] = array(
					'code' => 'lau_khong_mua',
					'label' => 'Lâu không mua (' . (int) $pur['days_since'] . ' ngày)',
					'level' => 'danger',
				);
			}			$careIdle = self::daysSince($care['last_care_at']);
			$idleLimit = (int) Vtiger_NoticeCenterService::numSetting('th_cskh_idle_ngay', 7);
			if ($careIdle !== null && $idleLimit > 0 && $careIdle >= $idleLimit) {
				$alerts[] = array(
					'code' => 'cham_soc_lau',
					'label' => 'Chăm sóc lâu (' . $careIdle . ' ngày)',
					'level' => 'warn',
				);
			}
			if (trim((string) $care['next_action']) === '' && trim((string) $row['next_action']) === '') {
				$alerts[] = array(
					'code' => 'chua_co_viec',
					'label' => 'Chưa có việc cần làm',
					'level' => 'muted',
				);
			}

			$first = decode_html((string) $row['firstname']);
			$last = decode_html((string) $row['lastname']);
			$name = trim($last . ' ' . $first);
			if ($name === '' || $name === '.') {
				$name = (string) $row['contact_no'];
			}
			$phone = decode_html((string) $row['phone']);
			if ($phone === '' || $phone === '--') {
				$phone = decode_html((string) $row['mobile']);
			}

			$rows[] = array(
				'contactid' => $cid,
				'code' => (string) $row['contact_no'],
				'name' => $name,
				'phone' => $phone,
				'ownerid' => (int) $row['smownerid'],
				'business_model' => $model,
				'stage' => $stage['code'],
				'stage_label' => $stage['label'],
				'stage_source' => $stage['source'],
				'stage_auto' => $stage['auto_code'],
				'stage_auto_label' => Vtiger_LifecycleStageService::stageLabel($stage['auto_code']),
				'stage_rule' => $stage['rule_code'],
				'stage_manual' => $stage['manual'],
				'orders' => (int) $pur['orders'],
				'amount' => (float) $pur['amount'],
				'last_buy_day' => (string) $pur['last_day'],
				'days_since_buy' => $pur['days_since'],
				'idle_days' => Vtiger_LifecycleStageService::idleDays(
					$pur['orders'],
					$pur['days_since'],
					isset($row['createdtime']) ? (string) $row['createdtime'] : ''
				),
				'threshold_days' => $threshold,
				'last_care_at' => (string) $care['last_care_at'],
				'last_care_label' => (string) $care['last_care_label'],
				'care_count' => (int) $care['care_count'],
				'days_since_care' => $careIdle,
				'next_action' => trim((string) $care['next_action']) !== '' ? trim((string) $care['next_action']) : trim((string) $row['next_action']),
				'tags' => $tagsFor,
				'alerts' => $alerts,
				'url' => 'index.php?module=Contacts&view=List&app=SALES&mk_focus=' . $cid,
			);

			$stageCounts[$stage['code']] = isset($stageCounts[$stage['code']]) ? $stageCounts[$stage['code']] + 1 : 1;
		}

		/* Lọc theo giai đoạn */
		$stageFilter = trim((string) (isset($filters['stage']) ? $filters['stage'] : ''));
		if ($stageFilter !== '') {
			$rows = array_values(array_filter($rows, function ($r) use ($stageFilter) {
				return $r['stage'] === $stageFilter;
			}));
		}
		/* Lọc theo số ngày không mua (khách chưa mua: đo từ ngày tạo khách). */
		$idleDays = isset($filters['idle_days']) ? (int) $filters['idle_days'] : 0;
		if ($idleDays > 0) {
			$rows = array_values(array_filter($rows, function ($r) use ($idleDays) {
				if ($r['orders'] <= 0) {
					return true;
				}
				return (int) $r['idle_days'] >= $idleDays;
			}));
		}
		/* Lọc theo tình trạng chăm sóc */
		$careState = trim((string) (isset($filters['care_state']) ? $filters['care_state'] : ''));
		if ($careState === 'idle') {
			$idleLimit = (int) Vtiger_NoticeCenterService::numSetting('th_cskh_idle_ngay', 7);
			$rows = array_values(array_filter($rows, function ($r) use ($idleLimit) {
				return $r['days_since_care'] !== null && (int) $r['days_since_care'] >= $idleLimit;
			}));
		} elseif ($careState === 'has_next') {
			$rows = array_values(array_filter($rows, function ($r) {
				return trim((string) $r['next_action']) !== '';
			}));
		} elseif ($careState === 'no_next') {
			$rows = array_values(array_filter($rows, function ($r) {
				return trim((string) $r['next_action']) === '';
			}));
		}

		/* Lọc theo loại cảnh báo (dùng cho thẻ số liệu ở đầu trang) */
		$alertFilter = trim((string) (isset($filters['alert']) ? $filters['alert'] : ''));
		if ($alertFilter !== '') {
			$rows = array_values(array_filter($rows, function ($r) use ($alertFilter) {
				$codes = array();
				foreach ($r['alerts'] as $a) {
					$codes[] = $a['code'];
				}
				return in_array($alertFilter, $codes, true);
			}));
		}

		$total = count($rows);
		$page = array_slice($rows, $offset, $limit);

		return array(
			'rows' => $page,
			'total' => $total,
			'total_all' => $totalAll,
			'stage_counts' => $stageCounts,
			'stats' => self::summaryStats($rows),
			'offset' => $offset,
			'limit' => $limit,
		);
	}

	/**
	 * Thống kê tổng quan theo tập khách đã lọc (trước khi phân trang).
	 *
	 * @param array $rows
	 * @return array
	 */
	public static function summaryStats($rows) {
		$stats = array(
			'total' => 0,
			'chua_mua_gi' => 0,
			'lau_khong_mua' => 0,
			'cham_soc_lau' => 0,
			'chua_co_viec' => 0,
		);
		if (!is_array($rows)) {
			return $stats;
		}
		$stats['total'] = count($rows);
		foreach ($rows as $r) {
			$codes = array();
			if (isset($r['alerts']) && is_array($r['alerts'])) {
				foreach ($r['alerts'] as $a) {
					if (isset($a['code'])) {
						$codes[] = $a['code'];
					}
				}
			}
			foreach ($codes as $code) {
				if (isset($stats[$code])) {
					$stats[$code]++;
				}
			}
		}
		return $stats;
	}

	/**
	 * Số ngày kể từ 1 mốc thời gian.
	 *
	 * @param string $stamp
	 * @return int|null null nếu chưa có dữ liệu
	 */
	public static function daysSince($stamp) {
		$stamp = trim((string) $stamp);
		if ($stamp === '' || $stamp === '0000-00-00 00:00:00' || $stamp === '0000-00-00') {
			return null;
		}
		$ts = strtotime($stamp);
		if (!$ts) {
			return null;
		}
		$today = strtotime(date('Y-m-d 00:00:00'));
		return (int) floor(($today - $ts) / 86400);
	}

	/* ------------------------------------------------------------------
	 * GHI ĐÈ GIAI ĐOẠN TAY
	 * ------------------------------------------------------------------ */

	/**
	 * Sale ghi đè giai đoạn tay (ưu tiên cao nhất) hoặc xoá để hệ thống tự tính.
	 *
	 * @param int $contactId
	 * @param string $stageCode  rỗng = xoá ghi đè
	 * @return array{success:bool,error?:string}
	 */
	public static function saveManualStage($contactId, $stageCode) {
		Vtiger_LifecycleStageService::ensureSchema();
		$contactId = (int) $contactId;
		if ($contactId <= 0) {
			return array('success' => false, 'error' => 'Khách hàng không hợp lệ.');
		}
		$stageCode = trim((string) $stageCode);
		if ($stageCode !== '') {
			$stage = Vtiger_LifecycleStageService::stage($stageCode);
			if (!$stage) {
				return array('success' => false, 'error' => 'Giai đoạn không tồn tại.');
			}
		}
		$db = PearDatabase::getInstance();
		$exists = $db->pquery('SELECT contactid FROM bace_contact_profile WHERE contactid = ? LIMIT 1', array($contactId));
		if ($exists && $db->num_rows($exists) > 0) {
			$db->pquery(
				'UPDATE bace_contact_profile SET lifecycle_stage_manual = ?, modified_at = ? WHERE contactid = ?',
				array($stageCode === '' ? null : $stageCode, date('Y-m-d H:i:s'), $contactId)
			);
		} else {
			$db->pquery(
				'INSERT INTO bace_contact_profile (contactid, lifecycle_stage_manual, modified_at) VALUES (?,?,?)',
				array($contactId, $stageCode === '' ? null : $stageCode, date('Y-m-d H:i:s'))
			);
		}
		return array('success' => true, 'stage' => $stageCode);
	}
}
