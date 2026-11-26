<?php
/*+***********************************************************************************
 * Bootstrap dùng chung cho các script CLI (test / seed / import) của CRM.
 *
 * Vấn đề giải quyết:
 *   1. config.inc.php khai báo DB server = 'db' (Docker Compose service name).
 *      - Chạy TRONG container `vtiger_web` → 'db:3306' đúng.
 *      - Chạy TRÊN host Mac → hostname 'db' không resolve được, phải dùng
 *        port MySQL được publish ra host (127.0.0.1:3307).
 *      Trước đây mỗi script tự hardcode một trong hai đường dẫn → chạy sai
 *      chỗ là fail kết nối DB. Helper này TỰ DÒ được endpoint nào đang sống.
 *
 *   2. Script CLI gọi Vtiger_Action_Controller::process() → emit() gọi header().
 *      Nếu trước đó đã có output (ví dụ warning E_DEPRECATED của thư viện antlr
 *      khi error_reporting = E_ALL), PHP báo "headers already sent" và JSON
 *      không được emit ra → test fail giả. Giải pháp: hạ E_DEPRECATED + giữ
 *      output trong buffer đến khi script kết thúc.
 *
 * Cách dùng (đặt ngay sau require 'config.php'):
 *      require_once 'include/utils/MkCliBootstrap.php';
 *      Mk_CliBootstrap_Helper::prepare($dbconfig);
 *
 * Ghi đè thủ công (nếu cần): đặt env MK_DB_HOST / MK_DB_PORT trước khi chạy.
 *************************************************************************************/

class Mk_CliBootstrap_Helper {

	/** @var array các endpoint đã thử, để debug. */
	protected static $tried = array();

	/** @var bool đã bật output buffer chưa. */
	protected static $buffered = false;

	/**
	 * Chuẩn bị môi trường cho script CLI.
	 *
	 * @param array|null $dbconfig (tham chiếu) nếu truyền vào, sẽ tự dò endpoint
	 *                              MySQL đang sống và ghi đè config cho khớp.
	 * @param array $opts {keep_deprecations?:bool, buffer?:bool}
	 * @return array thông tin endpoint: {ok:bool, host:string, port:int, tried:array}
	 */
	public static function prepare(&$dbconfig = null, $opts = array()) {
		// 1) Hạ E_DEPRECATED: thư viện cũ (antlr) sinh warning lúc compile,
		//    warning này in ra stdout và làm hỏng header() của Vtiger_Response.
		if (empty($opts['keep_deprecations'])) {
			self::silenceDeprecations();
		}

		// 2) Giữ output trong buffer → header() của Vtiger_Response không bị
		//    "headers already sent" dù script đã echo nhiều trước đó.
		if (!isset($opts['buffer']) || $opts['buffer']) {
			self::bufferOutput();
		}

		// 3) Chuẩn hoá + tự dò endpoint DB.
		$result = array('ok' => false, 'host' => '', 'port' => 0, 'tried' => array());
		if (is_array($dbconfig)) {
			self::normalizeConfig($dbconfig);
			$result = self::resolveDatabase($dbconfig);
		}
		return $result;
	}

	/**
	 * Hạ mức báo deprecated (E_DEPRECATED) nhưng giữ E_WARNING/E_ERROR.
	 * Gọi càng sớm càng tốt — trước khi include thư viện antlr.
	 */
	public static function silenceDeprecations() {
		$cur = error_reporting();
		error_reporting($cur & ~E_DEPRECATED);
	}

	/**
	 * Bật output buffering cho tới cuối script.
	 *
	 * Khi đó `headers_sent()` vẫn false → header() của Vtiger_Response::emit()
	 * không báo warning, JSON được emit đúng.
	 */
	public static function bufferOutput() {
		if (self::$buffered) {
			return;
		}
		if (ob_get_level() === 0) {
			ob_start();
		}
		self::$buffered = true;
		register_shutdown_function(array(__CLASS__, 'flushOutput'));
	}

	/**
	 * Đẩy nốt buffer còn lại ra stdout khi script kết thúc.
	 */
	public static function flushOutput() {
		while (ob_get_level() > 0) {
			@ob_end_flush();
		}
	}

	/**
	 * Bổ sung các key config còn thiếu (PearDatabase đọc trực tiếp, thiếu key
	 * sẽ sinh warning "Undefined array key").
	 */
	public static function normalizeConfig(array &$dbconfig) {
		if (!isset($dbconfig['db_type']) || $dbconfig['db_type'] === '') {
			$dbconfig['db_type'] = 'mysqli';
		}
		if (!isset($dbconfig['db_status'])) {
			$dbconfig['db_status'] = 'true';
		}
		if (!isset($dbconfig['log_sql'])) {
			$dbconfig['log_sql'] = false;
		}
		if (!isset($dbconfig['db_username'])) {
			$dbconfig['db_username'] = 'root';
		}
		if (!isset($dbconfig['db_name'])) {
			$dbconfig['db_name'] = 'TDB1';
		}
		if (!isset($dbconfig['db_port']) || $dbconfig['db_port'] === '') {
			$dbconfig['db_port'] = ':3306';
		}
		if (!isset($dbconfig['db_hostname']) || $dbconfig['db_hostname'] === '') {
			$dbconfig['db_hostname'] = $dbconfig['db_server'] . $dbconfig['db_port'];
		}
	}

	/**
	 * Dò endpoint MySQL đang sống và ghi đè $dbconfig nếu tìm được.
	 *
	 * Thứ tự ưu tiên:
	 *   1. Env MK_DB_HOST / MK_DB_PORT (ghi đè thủ công — luôn thắng).
	 *   2. Endpoint đang khai báo trong config.inc.php ('db':3306) — đúng khi
	 *      chạy trong container.
	 *   3. 127.0.0.1:3307 — port MySQL được publish ra host (đúng khi chạy
	 *      trên Mac/Herd ngoài Docker).
	 *   4. 127.0.0.1:3306 — MySQL native trên máy.
	 *
	 * @return array {ok:bool, host:string, port:int, tried:array}
	 */
	public static function resolveDatabase(array &$dbconfig) {
		$user = (string) $dbconfig['db_username'];
		$pass = (string) (isset($dbconfig['db_password']) ? $dbconfig['db_password'] : '');
		$name = (string) $dbconfig['db_name'];

		$candidates = array();
		$envHost = getenv('MK_DB_HOST');
		$envPort = getenv('MK_DB_PORT');
		if ($envHost !== false && trim((string) $envHost) !== '') {
			$candidates[] = array(
				trim((string) $envHost),
				($envPort !== false && trim((string) $envPort) !== '') ? (int) $envPort : 3306,
				'env',
			);
		}
		$candidates[] = array(
			(string) $dbconfig['db_server'],
			self::portNumber($dbconfig['db_port']),
			'config',
		);
		$candidates[] = array('127.0.0.1', 3307, 'host-published');
		$candidates[] = array('127.0.0.1', 3306, 'host-native');

		$tried = array();
		foreach ($candidates as $c) {
			list($host, $port, $origin) = $c;
			$key = $host . ':' . $port;
			if (isset($tried[$key])) {
				continue;
			}
			$tried[$key] = $origin;
			if (!self::canConnect($host, $port, $user, $pass, $name)) {
				continue;
			}
			$dbconfig['db_server'] = $host;
			$dbconfig['db_port'] = ':' . $port;
			$dbconfig['db_hostname'] = $host . ':' . $port;
			self::$tried = $tried;
			return array('ok' => true, 'host' => $host, 'port' => $port, 'tried' => $tried);
		}
		self::$tried = $tried;
		return array(
			'ok' => false,
			'host' => (string) $dbconfig['db_server'],
			'port' => self::portNumber($dbconfig['db_port']),
			'tried' => $tried,
		);
	}

	/**
	 * Thử kết nối MySQL (timeout ngắn) để kiểm tra endpoint còn sống không.
	 */
	public static function canConnect($host, $port, $user, $pass, $name) {
		if (!function_exists('mysqli_init')) {
			return false;
		}
		$mysqli = @mysqli_init();
		if (!$mysqli) {
			return false;
		}
		@mysqli_options($mysqli, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
		try {
			$ok = @mysqli_real_connect($mysqli, $host, $user, $pass, $name, (int) $port);
		} catch (Throwable $e) {
			$ok = false;
		}
		if ($ok) {
			@mysqli_close($mysqli);
			return true;
		}
		return false;
	}

	/**
	 * Dò endpoint MySQL đang sống và trả về {host, port, ok, tried}.
	 *
	 * Dùng cho script tự kết nối bằng mysqli trực tiếp (không qua PearDatabase).
	 * Thứ tự ưu tiên:
	 *   1. Env (tên biến do $envHostName/$envPortName chỉ định) — luôn thắng.
	 *   2. 'db':3306 — Docker Compose service (đúng khi chạy trong container).
	 *   3. 127.0.0.1:3307 — port MySQL publish ra host (đúng khi chạy ngoài Docker).
	 *   4. 127.0.0.1:3306 — MySQL native trên máy.
	 *
	 * @param string $envHostName tên env chứa host (ví dụ 'MK_DB_HOST'), có thể rỗng.
	 * @param string $envPortName tên env chứa port (ví dụ 'MK_DB_PORT'), có thể rỗng.
	 * @return array {host:string, port:int, ok:bool, tried:array}
	 */
	public static function resolveEndpoint($user, $pass, $name, $envHostName = '', $envPortName = '') {
		$candidates = array();
		if ($envHostName !== '') {
			$envHost = getenv($envHostName);
			$envPort = ($envPortName !== '') ? getenv($envPortName) : false;
			if ($envHost !== false && trim((string) $envHost) !== '') {
				$candidates[] = array(
					trim((string) $envHost),
					($envPort !== false && trim((string) $envPort) !== '') ? (int) $envPort : 3306,
					'env',
				);
			}
		}
		$candidates[] = array('db', 3306, 'docker-service');
		$candidates[] = array('127.0.0.1', 3307, 'host-published');
		$candidates[] = array('127.0.0.1', 3306, 'host-native');
		$candidates[] = array('localhost', 3306, 'host-localhost');

		$tried = array();
		foreach ($candidates as $c) {
			list($host, $port, $origin) = $c;
			$key = $host . ':' . $port;
			if (isset($tried[$key])) {
				continue;
			}
			$tried[$key] = $origin;
			if (!self::canConnect($host, $port, $user, $pass, $name)) {
				continue;
			}
			self::$tried = $tried;
			return array('host' => $host, 'port' => $port, 'ok' => true, 'tried' => $tried);
		}
		self::$tried = $tried;
		// Không kết nối được endpoint nào → trả endpoint đầu tiên để báo lỗi rõ ràng.
		return array('host' => $candidates[0][0], 'port' => $candidates[0][1], 'ok' => false, 'tried' => $tried);
	}

	/**
	 * Lấy số port từ chuỗi dạng ':3306' hoặc '3306'.
	 */
	public static function portNumber($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return 3306;
		}
		$raw = ltrim($raw, ':');
		return (int) $raw > 0 ? (int) $raw : 3306;
	}

	/**
	 * Danh sách endpoint đã thử (để debug).
	 */
	public static function getTriedEndpoints() {
		return self::$tried;
	}
}
