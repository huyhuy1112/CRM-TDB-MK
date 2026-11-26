<?php
/*+***********************************************************************************
 * Mk_Branding — helper đọc cấu hình thương hiệu TDB.
 *
 * Dùng ở PHP (view, PDF, export, script CLI) và expose sang Smarty qua
 * Vtiger_Viewer::assign() (biến MK_BRAND_*).
 *************************************************************************************/

class Mk_Branding {

	/** @var array|null */
	protected static $brand = null;
	/** @var array|null */
	protected static $features = null;

	public static function brand()
	{
		if (self::$brand === null) {
			$brand = array();
			if (file_exists('config_branding.php')) {
				include_once 'config_branding.php';
				if (isset($GLOBALS['TD_BRAND']) && is_array($GLOBALS['TD_BRAND'])) {
					$brand = $GLOBALS['TD_BRAND'];
				}
			}
			self::$brand = $brand;
		}
		return self::$brand;
	}

	public static function features()
	{
		if (self::$features === null) {
			$features = array('hide_apps' => array(), 'hide_settings' => array());
			if (file_exists('config_branding.php')) {
				include_once 'config_branding.php';
				if (isset($GLOBALS['TD_BRAND_FEATURES']) && is_array($GLOBALS['TD_BRAND_FEATURES'])) {
					$features = array_merge($features, $GLOBALS['TD_BRAND_FEATURES']);
				}
			}
			self::$features = $features;
		}
		return self::$features;
	}

	/** @return string */
	public static function name()
	{
		$brand = self::brand();
		return isset($brand['name']) ? $brand['name'] : 'TDB';
	}

	/** @return string */
	public static function fullName()
	{
		$brand = self::brand();
		return isset($brand['full_name']) ? $brand['full_name'] : 'TDB Solution';
	}

	/** @return string */
	public static function legalName()
	{
		$brand = self::brand();
		return isset($brand['legal_name']) ? $brand['legal_name'] : 'CÔNG TY TNHH TDB SOLUTION';
	}

	/** @return string */
	public static function productName()
	{
		$brand = self::brand();
		return isset($brand['product_name']) ? $brand['product_name'] : 'TDB CRM';
	}

	/** @return string */
	public static function crmLabel()
	{
		$brand = self::brand();
		return isset($brand['crm_label']) ? $brand['crm_label'] : 'TDB CRM';
	}

	/** @return string */
	public static function tagline()
	{
		$brand = self::brand();
		return isset($brand['tagline']) ? $brand['tagline'] : '';
	}

	/** @return string */
	public static function shortTagline()
	{
		$brand = self::brand();
		return isset($brand['short_tagline']) ? $brand['short_tagline'] : '';
	}

	/** @return string */
	public static function supportEmail()
	{
		$brand = self::brand();
		return isset($brand['support_email']) ? $brand['support_email'] : 'support@tdbsolution.com';
	}

	/** @return string */
	public static function helpdeskName()
	{
		$brand = self::brand();
		return isset($brand['helpdesk_name']) ? $brand['helpdesk_name'] : 'TDB Solution Support';
	}

	/** @return string */
	public static function siteUrl()
	{
		$brand = self::brand();
		return isset($brand['site_url']) ? $brand['site_url'] : 'https://crm.tdbsolution.com';
	}

	/**
	 * Logo chính (đường dẫn tương đối). Trả về chuỗi rỗng nếu không có file.
	 * @return string
	 */
	public static function logo()
	{
		$brand = self::brand();
		$path = isset($brand['logo']) ? $brand['logo'] : '';
		if ($path !== '' && file_exists($path)) {
			return $path;
		}
		return '';
	}

	/**
	 * Tìm logo tồn tại đầu tiên trong danh sách ưu tiên.
	 * @param array $candidates
	 * @return string
	 */
	public static function firstExistingLogo(array $candidates)
	{
		foreach ($candidates as $path) {
			if (!empty($path) && file_exists($path)) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * Màu chính.
	 * @return string
	 */
	public static function primaryColor()
	{
		$brand = self::brand();
		if (isset($brand['colors']['primary'])) {
			return $brand['colors']['primary'];
		}
		return '#0F62FE';
	}

	/**
	 * Danh sách app bị ẩn trên domain hiện tại.
	 * @return array
	 */
	public static function hiddenApps()
	{
		$features = self::features();
		return isset($features['hide_apps']) && is_array($features['hide_apps']) ? $features['hide_apps'] : array();
	}

	/**
	 * Domain hiện tại (lowercase), dùng để feature-flag.
	 * @return string
	 */
	public static function currentHost()
	{
		$host = '';
		if (isset($_SERVER['HTTP_HOST'])) {
			$host = $_SERVER['HTTP_HOST'];
		} elseif (isset($_SERVER['SERVER_NAME'])) {
			$host = $_SERVER['SERVER_NAME'];
		}
		return strtolower($host);
	}
}
