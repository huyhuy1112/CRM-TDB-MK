<?php
/*+***********************************************************************************
 * Mk_Features — đọc feature flags từ config_features.php.
 *
 * Bản marketing/demo: bật mock để các adapter tích hợp (MISA, Zalo OA,
 * Google Sheet, Edubit, Website) trả dữ liệu giả lập mà KHÔNG gọi mạng.
 *************************************************************************************/

class Mk_Features {

	/** @var array|null */
	protected static $features = null;

	public static function all()
	{
		if (self::$features === null) {
			$features = array(
				'demo_mode'         => false,
				'mock_integrations' => false,
				'allow_real_oauth'  => false,
				'hide_apps'         => array(),
				'seed_demo_data'    => false,
			);
			if (file_exists('config_features.php')) {
				include_once 'config_features.php';
				if (isset($GLOBALS['TD_FEATURES']) && is_array($GLOBALS['TD_FEATURES'])) {
					$features = array_merge($features, $GLOBALS['TD_FEATURES']);
				}
			}
			self::$features = $features;
		}
		return self::$features;
	}

	/**
	 * @param string $key
	 * @param bool $default
	 * @return bool
	 */
	public static function is($key, $default = false)
	{
		$features = self::all();
		if (!array_key_exists($key, $features)) {
			return $default;
		}
		return (bool) $features[$key];
	}

	/**
	 * Bản demo / marketing đang chạy?
	 * @return bool
	 */
	public static function isDemo()
	{
		return self::is('demo_mode', false);
	}

	/**
	 * Adapter tích hợp có được phép gọi API thật không?
	 * @return bool
	 */
	public static function allowRealApi()
	{
		return !self::is('mock_integrations', false);
	}
}
