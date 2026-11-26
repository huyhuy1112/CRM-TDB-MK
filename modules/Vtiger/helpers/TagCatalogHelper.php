<?php
/*+***********************************************************************************
 * Registry tag đã bị xoá — popover "Sửa thẻ" ẩn chip của các tag này.
 * Nguồn: bảng mk_tag_deleted_tags (ghi khi xoá tag trong Quản lý rule).
 *************************************************************************************/

class Vtiger_TagCatalog_Helper {

	/**
	 * Danh sách id tag đã bị xoá.
	 */
	public static function deletedTagIds() {
		static $cache = null;
		if ($cache !== null) {
			return $cache;
		}
		$cache = array();
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$svc = HelpDesk_TagRuleEngineService::getInstance();
			foreach ($svc->getDeletedTagIds() as $id) {
				$id = trim((string) $id);
				if ($id !== '') {
					$cache[$id] = true;
				}
			}
		} catch (Exception $e) {
			$cache = array();
		}
		return $cache;
	}

	/**
	 * Map slug => tên cho toàn bộ tag đang tồn tại trong DB.
	 */
	public static function activeTagMap() {
		static $cache = null;
		if ($cache !== null) {
			return $cache;
		}
		$cache = array();
		try {
			require_once 'modules/HelpDesk/models/TagRuleEngineService.php';
			$svc = HelpDesk_TagRuleEngineService::getInstance();
			foreach ($svc->getTags() as $tag) {
				$id = isset($tag['id']) ? trim((string) $tag['id']) : '';
				if ($id === '') {
					continue;
				}
				$cache[$id] = isset($tag['name']) ? (string) $tag['name'] : $id;
			}
		} catch (Exception $e) {
			$cache = array();
		}
		return $cache;
	}

	public static function activeTags() {
		$out = array();
		foreach (self::activeTagMap() as $id => $name) {
			$out[] = array('id' => $id, 'name' => $name);
		}
		return $out;
	}

	/**
	 * JSON danh sách tag đã xoá — inject vào page để ẩn chip ngay (không chờ AJAX).
	 */
	public static function deletedTagsJson() {
		$ids = array_keys(self::deletedTagIds());
		return json_encode(
			$ids,
			JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);
	}
}
