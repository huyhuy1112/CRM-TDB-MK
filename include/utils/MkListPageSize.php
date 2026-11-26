<?php
/**
 * Allowed CRM list page sizes: 20 / 50 / 100.
 */
class MkListPageSize {
	public static function allowed() {
		return array(20, 50, 100);
	}

	public static function defaultSize() {
		return 20;
	}

	public static function fromRequest($request, $default = 20) {
		if (!$request || !is_object($request) || !method_exists($request, 'get')) {
			return intval($default);
		}
		$n = intval($request->get('pageLimit'));
		if ($n === 20 || $n === 50 || $n === 100) {
			return $n;
		}
		return intval($default) ? intval($default) : self::defaultSize();
	}

	public static function applyToPaging($pagingModel, $request, $default = 20) {
		if (!$pagingModel || !is_object($pagingModel) || !method_exists($pagingModel, 'set')) {
			return self::fromRequest($request, $default);
		}
		$limit = self::fromRequest($request, $default);
		$pagingModel->set('limit', $limit);
		return $limit;
	}
}
