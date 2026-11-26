<?php
/**
 * Keep the current menu app (SALES, KHO, …) in session so the address bar
 * can drop ?app= without the next refresh loading the wrong menu.
 */
class Vtiger_MkHiddenAppUrl_Helper {

	const SESSION_KEY = 'mk_selected_app';

	/**
	 * @var string[]
	 */
	private static $allowed = array(
		'SALES',
		'MARKETING',
		'INVENTORY',
		'SUPPORT',
		'TOOLS',
		'MANAGEMENT',
	);

	/**
	 * @param mixed $app
	 * @return string
	 */
	public static function normalize($app) {
		$app = strtoupper(trim((string) $app));
		if ($app !== '' && in_array($app, self::$allowed, true)) {
			return $app;
		}
		return '';
	}

	/**
	 * Persist a valid app from the request, or restore the last one when missing.
	 *
	 * @param Vtiger_Request $request
	 * @return string
	 */
	public static function apply(Vtiger_Request $request) {
		if (self::shouldSkip($request)) {
			return self::normalize($request->get('app'));
		}

		$app = self::normalize($request->get('app'));
		if ($app !== '') {
			self::store($app);
			return $app;
		}

		$fromSession = self::fromSession();
		if ($fromSession === '') {
			return '';
		}

		$request->set('app', $fromSession);
		if (method_exists($request, 'setGlobal')) {
			$request->setGlobal('app', $fromSession);
		} else {
			$_REQUEST['app'] = $fromSession;
		}
		if (!isset($_GET['app']) || trim((string) $_GET['app']) === '') {
			$_GET['app'] = $fromSession;
		}
		return $fromSession;
	}

	/**
	 * @param Vtiger_Request $request
	 * @return bool
	 */
	private static function shouldSkip(Vtiger_Request $request) {
		$module = (string) $request->getModule();
		$view = (string) $request->get('view');
		$action = (string) $request->get('action');
		if ($module === 'Install') {
			return true;
		}
		if ($module === 'Users' && ($view === 'Login' || $action === 'Login' || $action === 'Logout' || $action === 'ForgotPassword')) {
			return true;
		}
		return false;
	}

	/**
	 * @param string $app
	 * @return void
	 */
	private static function store($app) {
		if (class_exists('Vtiger_Session')) {
			Vtiger_Session::set(self::SESSION_KEY, $app);
		}
		$_SESSION[self::SESSION_KEY] = $app;
	}

	/**
	 * @return string
	 */
	private static function fromSession() {
		$app = '';
		if (class_exists('Vtiger_Session')) {
			$app = self::normalize(Vtiger_Session::get(self::SESSION_KEY, ''));
		}
		if ($app === '' && !empty($_SESSION[self::SESSION_KEY])) {
			$app = self::normalize($_SESSION[self::SESSION_KEY]);
		}
		return $app;
	}
}
