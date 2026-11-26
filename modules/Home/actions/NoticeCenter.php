<?php
/*+***********************************************************************************
 * API cho Trung tâm Cảnh báo / Thông báo / Lịch hẹn / Việc cần xử lý.
 *
 * mode:
 *   list             — danh sách notice (lọc theo tab/nhóm/loại/trạng thái/mức/từ khóa)
 *   counts           — badge đếm theo 4 tab + 7 nhóm con
 *   transition       — đổi trạng thái (open|ack|done|ignored|snoozed) 1 hoặc nhiều
 *   settings         — đọc/ghi ngưỡng (chỉ admin mới ghi được)
 *   owner_summary    — bảng tổng hợp theo nhân viên (quản lý)
 *   refresh          — quét nguồn dữ liệu để nạp notice
 *   taxonomy         — cây tab/nhóm/loại + danh sách nhân viên
 *************************************************************************************/

require_once 'modules/Vtiger/models/NoticeCenterService.php';

class Home_NoticeCenter_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		return true;
	}

	/**
	 * Mode ghi dữ liệu bắt buộc POST + CSRF + referer hợp lệ.
	 * Mode đọc cho phép GET (tránh trang lỗi HTML của csrf-magic).
	 */
	public function validateRequest(Vtiger_Request $request) {
		$mode = strtolower((string) $request->get('mode'));
		$isWrite = in_array($mode, array('transition', 'refresh'), true)
			|| ($mode === 'settings' && trim((string) $request->get('save')) !== '');
		if ($isWrite) {
			$request->validateWriteAccess();
			return;
		}
		$request->validateReadAccess();
	}

	/**
	 * Chỉ admin được chỉnh ngưỡng.
	 */
	protected function isAdmin() {
		try {
			$user = Users_Record_Model::getCurrentUserModel();
			return $user ? (bool) $user->isAdminUser() : false;
		} catch (Exception $e) {
			return false;
		}
	}

	/**
	 * Scope theo role (Sale / Kế toán / Kho / CEO-Admin).
	 *
	 * @param int $currentUserId
	 * @return array
	 */
	protected function roleScope($currentUserId) {
		return Vtiger_NoticeCenterService::scopeForUser($currentUserId, $this->isAdmin());
	}

	/**
	 * CEO / Admin / Expert → xem mọi owner; còn lại theo quyền accessible.
	 */
	protected function canSeeAllOwners($currentUserId) {
		$scope = $this->roleScope($currentUserId);
		return !empty($scope['see_all']);
	}

	/**
	 * Danh sách user mà user hiện tại được phép xem (quản lý xem của từng bạn).
	 *
	 * @param int $currentUserId
	 * @return int[]
	 */
	protected function visibleOwnerIds($currentUserId) {
		$currentUserId = (int) $currentUserId;
		try {
			if ($this->canSeeAllOwners($currentUserId)) {
				$db = PearDatabase::getInstance();
				$res = $db->pquery("SELECT id FROM vtiger_users WHERE status = 'Active' AND deleted = 0", array());
				$ids = array();
				if ($res) {
					while ($row = $db->fetchByAssoc($res)) {
						$ids[] = (int) $row['id'];
					}
				}
				return $ids;
			}
			$user = Users_Record_Model::getCurrentUserModel();
			if ($user) {
				$accessible = $user->getAccessibleUsers();
				$ids = array($currentUserId);
				if (is_array($accessible)) {
					foreach (array_keys($accessible) as $k) {
						$ids[] = (int) $k;
					}
				}
				return array_values(array_unique($ids));
			}
		} catch (Exception $e) {
			// ignore
		}
		return array($currentUserId);
	}

	public function process(Vtiger_Request $request) {
		$mode = (string) $request->get('mode');
		$response = new Vtiger_Response();
		try {
			Vtiger_NoticeCenterService::ensureSchema();
			Vtiger_NoticeCenterService::reviveSnoozed();
			Vtiger_NoticeCenterService::promoteOverdueAppointments();

			$user = Users_Record_Model::getCurrentUserModel();
			$currentUserId = $user ? (int) $user->getId() : 0;

			switch ($mode) {
				case 'list':
					$response->setResult(array('success' => true) + $this->handleList($request, $currentUserId));
					break;

				case 'counts':
					$response->setResult(array('success' => true) + $this->handleCounts($request, $currentUserId));
					break;

				case 'transition':
					$response->setResult(array('success' => true) + $this->handleTransition($request, $currentUserId));
					break;

				case 'settings':
					$response->setResult(array('success' => true) + $this->handleSettings($request));
					break;

				case 'owner_summary':
					$response->setResult(array('success' => true) + $this->handleOwnerSummary($request, $currentUserId));
					break;

				case 'refresh':
					$response->setResult(array('success' => true) + $this->handleRefresh($request, $currentUserId));
					break;

				case 'taxonomy':
					$response->setResult(array('success' => true) + $this->handleTaxonomy($request, $currentUserId));
					break;

				default:
					throw new Exception('Mode không hợp lệ.');
			}
		} catch (Exception $e) {
			$response->setError($e->getMessage());
		}
		$response->emit();
	}

	/* ------------------------------------------------------------------ */

	protected function resolveOwnerId(Vtiger_Request $request, $currentUserId) {
		$ownerFilter = (int) $request->get('ownerid');
		if ($ownerFilter > 0) {
			$allowed = $this->visibleOwnerIds($currentUserId);
			if (!in_array($ownerFilter, $allowed, true)) {
				throw new Exception('Bạn không có quyền xem công việc của nhân viên này.');
			}
			return $ownerFilter;
		}
		if ($this->canSeeAllOwners($currentUserId)) {
			return 0;
		}
		return (int) $currentUserId;
	}

	protected function handleList(Vtiger_Request $request, $currentUserId) {
		$scope = $this->roleScope($currentUserId);
		$opts = array(
			'ownerid' => $this->resolveOwnerId($request, $currentUserId),
			'tab'     => trim((string) $request->get('tab')),
			'sub'     => trim((string) $request->get('sub')),
			'type'    => trim((string) $request->get('type')),
			'status'  => trim((string) $request->get('status')),
			'severity' => (int) $request->get('severity'),
			'keyword' => trim((string) $request->get('keyword')),
			'limit'   => (int) $request->get('limit'),
			'offset'  => (int) $request->get('offset'),
			'allowed_types' => $scope['allowed_types'],
		);
		if ($opts['limit'] <= 0) {
			$opts['limit'] = 100;
		}
		if ($opts['status'] === '') {
			$opts['status'] = 'open_all';
		}
		// Nếu chọn type ngoài phạm vi role → trả rỗng
		if ($opts['type'] !== '' && is_array($scope['allowed_types'])
			&& !in_array($opts['type'], $scope['allowed_types'], true)) {
			return array('notices' => array(), 'count' => 0, 'total' => 0, 'scope' => $scope);
		}
		$rows = Vtiger_NoticeCenterService::listNotices($opts);
		$total = Vtiger_NoticeCenterService::countNotices($opts);
		return array(
			'notices' => $rows,
			'count'   => count($rows),
			'total'   => $total,
			'scope'   => $scope,
		);
	}

	protected function handleCounts(Vtiger_Request $request, $currentUserId) {
		$scope = $this->roleScope($currentUserId);
		$ownerId = $this->resolveOwnerId($request, $currentUserId);
		$tab = trim((string) $request->get('tab'));
		return array(
			'tabs'  => Vtiger_NoticeCenterService::countByTab($ownerId, 'open_all', $scope['allowed_types']),
			'subs'  => Vtiger_NoticeCenterService::countBySubGroup($ownerId, $scope['allowed_types'], $tab),
			'scope' => $scope,
		);
	}

	protected function handleTransition(Vtiger_Request $request, $currentUserId) {
		$next = trim((string) $request->get('next'));
		$ids = $request->get('ids');
		if (!is_array($ids)) {
			$ids = array();
		}
		$single = (int) $request->get('id');
		if ($single > 0) {
			$ids[] = $single;
		}
		$bellId = (int) $request->get('bell_id');
		if ($bellId > 0 && empty($ids)) {
			$fromBell = Vtiger_NoticeCenterService::findOpenForBell($bellId, $currentUserId);
			if (!$fromBell) {
				throw new Exception('Không tìm thấy cảnh báo đang mở gắn với thông báo chuông này. Mở Trung tâm cảnh báo để xem.');
			}
			$ids[] = (int) $fromBell['id'];
		}
		$ids = array_values(array_unique(array_map('intval', $ids)));
		if (empty($ids)) {
			throw new Exception('Chưa chọn mục nào.');
		}
		// Feedback KH: chỉ Đã xử lý (+ mở lại). Các trạng thái cũ vẫn nhận để tương thích.
		if (!in_array($next, array('open', 'ack', 'done', 'ignored', 'snoozed'), true)) {
			throw new Exception('Trạng thái không hợp lệ.');
		}
		$note = trim((string) $request->get('note'));
		if ($next === 'done' && $note === '') {
			throw new Exception('Vui lòng nhập ghi chú khi đánh dấu Đã xử lý.');
		}
		$scope = $this->roleScope($currentUserId);
		$seeAll = $this->canSeeAllOwners($currentUserId);
		foreach ($ids as $id) {
			$notice = Vtiger_NoticeCenterService::getNotice($id);
			if (!$notice) {
				continue;
			}
			if (!$seeAll && (int) $notice['ownerid'] !== (int) $currentUserId) {
				throw new Exception('Bạn không có quyền xử lý mục này.');
			}
			if (is_array($scope['allowed_types']) && !in_array($notice['type'], $scope['allowed_types'], true)) {
				throw new Exception('Loại cảnh báo này không thuộc phạm vi role của bạn.');
			}
		}
		$n = Vtiger_NoticeCenterService::transitionMany($ids, $next, array('note' => $note));
		if ($next === 'done' && $n < 1) {
			throw new Exception('Không cập nhật được. Kiểm tra ghi chú và quyền xử lý.');
		}
		if ($bellId > 0) {
			try {
				require_once 'modules/Vtiger/models/NotificationService.php';
				if (class_exists('Vtiger_NotificationService')) {
					Vtiger_NotificationService::markRead($currentUserId, $bellId);
				}
			} catch (Exception $e) {
				// ignore — notice đã done
			}
		}
		$ownerId = $seeAll ? 0 : $currentUserId;
		return array(
			'updated' => $n,
			'tabs'    => Vtiger_NoticeCenterService::countByTab($ownerId, 'open_all', $scope['allowed_types']),
			'subs'    => Vtiger_NoticeCenterService::countBySubGroup($ownerId, $scope['allowed_types']),
		);
	}

	protected function handleSettings(Vtiger_Request $request) {
		if ($request->get('save') !== null && trim((string) $request->get('save')) !== '') {
			if (!$this->isAdmin()) {
				throw new Exception('Chỉ quản trị viên được chỉnh ngưỡng cảnh báo.');
			}
			$payload = $request->get('payload');
			if (is_string($payload)) {
				$decoded = json_decode($payload, true);
				$payload = is_array($decoded) ? $decoded : array();
			}
			if (!is_array($payload)) {
				$payload = array();
			}
			$settings = Vtiger_NoticeCenterService::saveSettings($payload);
		} else {
			$settings = Vtiger_NoticeCenterService::getSettings();
		}
		return array(
			'settings' => $settings,
			'catalog'  => Vtiger_NoticeCenterService::settingCatalog(),
			'is_admin' => $this->isAdmin() ? 1 : 0,
		);
	}

	protected function handleOwnerSummary(Vtiger_Request $request, $currentUserId) {
		if (!$this->canSeeAllOwners($currentUserId)) {
			throw new Exception('Chỉ quản trị / CEO được xem bảng tổng hợp theo nhân viên.');
		}
		$rows = Vtiger_NoticeCenterService::summaryByOwner(array());
		return array('rows' => $rows);
	}

	protected function handleRefresh(Vtiger_Request $request, $currentUserId) {
		require_once 'modules/Vtiger/models/NoticeCenterScanner.php';
		$scope = $this->roleScope($currentUserId);
		$seeAll = $this->canSeeAllOwners($currentUserId);
		$stats = Vtiger_NoticeCenterScanner::scan(array(
			'ownerid' => $seeAll ? 0 : $currentUserId,
			'limit'   => 200,
		));
		$ownerId = $seeAll ? 0 : $currentUserId;
		return array(
			'stats' => $stats,
			'tabs'  => Vtiger_NoticeCenterService::countByTab($ownerId, 'open_all', $scope['allowed_types']),
			'subs'  => Vtiger_NoticeCenterService::countBySubGroup($ownerId, $scope['allowed_types']),
			'scope' => $scope,
		);
	}

	protected function handleTaxonomy(Vtiger_Request $request, $currentUserId) {
		$scope = $this->roleScope($currentUserId);
		$ownerIds = $this->visibleOwnerIds($currentUserId);
		$users = array();
		foreach ($ownerIds as $oid) {
			$oid = (int) $oid;
			if ($oid <= 0) {
				continue;
			}
			$users[] = array('id' => $oid);
		}
		$names = Vtiger_NoticeCenterService::userNames($ownerIds);
		foreach ($users as $k => $u) {
			$users[$k]['name'] = isset($names[$u['id']]) ? $names[$u['id']] : ('#' . $u['id']);
			if ((int) $u['id'] === (int) $currentUserId) {
				$users[$k]['name'] .= ' (bạn)';
			}
		}
		return array(
			'taxonomy'  => Vtiger_NoticeCenterService::taxonomyForTypes($scope['allowed_types']),
			'severities' => array(
				array('value' => 1, 'label' => 'Nhắc nhở'),
				array('value' => 2, 'label' => 'Cảnh báo'),
				array('value' => 3, 'label' => 'Khẩn cấp'),
			),
			'statuses'  => Vtiger_NoticeCenterService::statuses(),
			'users'     => $users,
			'is_admin'  => $this->isAdmin() ? 1 : 0,
			'current_userid' => (int) $currentUserId,
			'scope'     => $scope,
		);
	}
}
