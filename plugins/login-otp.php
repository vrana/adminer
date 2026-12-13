<?php

/** Require One-Time Password (TOTP, RFC 6238) at login
* Supports a single shared secret (backwards-compatible), multiple TOTP devices per user,
* per-user or per-driver secret maps, a JSON secrets file, or a dynamic callback.
* List this plugin after AdminerLoginServers so the driver is resolved from the selected server.
* Note: Replay protection tracks the last used time slot per PHP session; preventing
* cross-session replay within the time window requires external state (e.g. via a callable).
* Examples:
*   new AdminerLoginOtp(base64_decode("SECRET")) // single shared secret
*   new AdminerLoginOtp(array(base64_decode("PHONE"), base64_decode("BACKUP"))) // multiple devices
*   new AdminerLoginOtp(array('alice' => array('base32:JBSWY3DPEHPK3PXP', 'base32:GEZDGNBVGY3TQOJQ'))) // per-user devices
*   new AdminerLoginOtp(array('pgsql' => array('alice' => array($secret1, $secret2)))) // per-driver, per-user
*   new AdminerLoginOtp('/var/lib/adminer/totp_secrets.json') // JSON file with flat or driver-scoped map
*   new AdminerLoginOtp(function ($driver, $server, $username) { return array($secret); }) // dynamic lookup
* @link https://www.adminer.org/plugins/otp/
* @author Jakub Vrana, https://www.vrana.cz/
* @license https://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
* @license https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License, version 2 (one or other)
*/
class AdminerLoginOtp extends Adminer\Plugin {
	protected $secret;
	protected $requireAll;
	protected $digits;
	protected $period;
	protected $window;

	/** Configure TOTP secrets and verification parameters
	* @param string|array|callable $secret raw/Base32 secret, .json path, device list, user/driver map, or callable($driver, $server, $username)
	* @param bool|null $requireAll require OTP for users missing from a per-user map/file/callable (defaults to true for a single secret or device list)
	* @param int $digits number of OTP digits (default 6)
	* @param int $period TOTP time step in seconds (default 30)
	* @param int $window allowed +/- time-step skew (default 1)
	*/
	function __construct(
		#[\SensitiveParameter]
		$secret,
		$requireAll = null,
		$digits = 6,
		$period = 30,
		$window = 1
	) {
		$this->secret = $secret;
		$isGlobal = (is_string($secret) && !$this->isJsonFilePath($secret)) || (!is_callable($secret) && $this->isSecretList($secret));
		$this->requireAll = ($requireAll !== null ? (bool) $requireAll : $isGlobal);
		$this->digits = max(6, (int) $digits);
		$this->period = max(1, (int) $period);
		$this->window = max(0, (int) $window);

		if (!empty($_POST["logout"])) {
			unset($_SESSION["otp"], $_SESSION["otp_verified"]);
		}

		if (!empty($_POST["auth"])) {
			$otp = (isset($_POST["auth"]["otp"]) ? trim((string) $_POST["auth"]["otp"]) : "");
			$_SESSION["otp"] = $otp;
			$driver = $this->resolveDriver();
			$server = $this->resolveServer();
			$username = (isset($_POST["auth"]["username"]) ? (string) $_POST["auth"]["username"] : "");
			$slotKey = $this->sessionKey($driver, $server, $username);
			if (isset($_SESSION["otp_verified"]) && is_array($_SESSION["otp_verified"])) {
				unset($_SESSION["otp_verified"][$slotKey]);
			}
			$map = $this->loadSecretMap();
			$mustStripPermanent = ($map === false)
				|| ($this->userRequiresOtp($driver, $server, $username) && !$this->otpValid($driver, $server, $username, $otp, false));
			if ($mustStripPermanent) {
				unset($_POST["auth"]["permanent"]); // the permanent login is created before verifying the OTP and it would skip it forever
			}
		}
	}

	function loginFormField($name, $heading, $value) {
		if ($name == 'password') {
			return $heading . $value . "\n"
				. "<tr><th><abbr title='" . $this->lang('One Time Password') . "'>OTP</abbr>"
				. "<td><input type='text' name='auth[otp]' value=''"
				. " size='" . $this->digits . "' autocomplete='one-time-code' inputmode='numeric'"
				. " maxlength='" . $this->digits . "' pattern='\\d{" . $this->digits . "}'>\n"
			;
		}
	}

	function login(
		$login,
		#[\SensitiveParameter]
		$password
	) {
		$driver = $this->resolveDriver();
		$server = $this->resolveServer();
		$username = (string) $login;

		$map = $this->loadSecretMap();
		if ($map === false) {
			return $this->lang('2FA configuration error.');
		}

		if (!$this->userRequiresOtp($driver, $server, $username)) {
			return;
		}

		$slotKey = $this->sessionKey($driver, $server, $username);
		if (!isset($_SESSION["otp"]) && !empty($_SESSION["otp_verified"][$slotKey])) {
			return;
		}

		$otp = (isset($_SESSION["otp"]) ? trim((string) $_SESSION["otp"]) : "");
		if ($otp === "") {
			return $this->lang('One-Time Password required.');
		}

		$matchedSlot = $this->matchOtpSlot($driver, $server, $username, $otp);
		if ($matchedSlot !== null) {
			Adminer\restart_session();
			unset($_SESSION["otp"]);
			if (!isset($_SESSION["otp_last_slot"]) || !is_array($_SESSION["otp_last_slot"])) {
				$_SESSION["otp_last_slot"] = array();
			}
			$_SESSION["otp_last_slot"][$slotKey] = $matchedSlot;
			if (!isset($_SESSION["otp_verified"]) || !is_array($_SESSION["otp_verified"])) {
				$_SESSION["otp_verified"] = array();
			}
			$_SESSION["otp_verified"][$slotKey] = true;
			Adminer\stop_session();
			return;
		}

		Adminer\restart_session();
		unset($_SESSION["otp"]);
		if (isset($_SESSION["otp_verified"]) && is_array($_SESSION["otp_verified"])) {
			unset($_SESSION["otp_verified"][$slotKey]);
		}
		Adminer\stop_session();
		return $this->lang('Invalid OTP.');
	}

	/** Check whether the given user requires OTP authentication
	* @param string $driver
	* @param string $server
	* @param string $username
	* @return bool
	*/
	function userRequiresOtp($driver, $server, $username) {
		$userSecrets = $this->resolveUserSecrets($driver, $server, $username);
		return !empty($userSecrets) || $this->requireAll;
	}

	/** Check the OTP against all configured device secrets for the user
	* @param string $driver
	* @param string $server
	* @param string $username
	* @param string|null $otp
	* @param bool $consume record matched time slot in session to prevent replay
	* @param int|null $now unix timestamp override for testing
	* @return bool
	*/
	function otpValid($driver = '', $server = '', $username = '', $otp = null, $consume = true, $now = null) {
		$code = ($otp !== null ? trim((string) $otp) : (isset($_SESSION["otp"]) ? trim((string) $_SESSION["otp"]) : ""));
		$matchedSlot = $this->matchOtpSlot($driver, $server, $username, $code, $now);
		if ($matchedSlot === null) {
			return false;
		}
		if ($consume) {
			$slotKey = $this->sessionKey($driver, $server, $username);
			if (!isset($_SESSION["otp_last_slot"]) || !is_array($_SESSION["otp_last_slot"])) {
				$_SESSION["otp_last_slot"] = array();
			}
			$_SESSION["otp_last_slot"][$slotKey] = $matchedSlot;
		}
		return true;
	}

	/** Compute zero-padded TOTP code for a given time slot
	* @param int $timeSlot
	* @param string|null $secret raw binary secret (defaults to legacy single secret)
	* @return string
	*/
	function getOtp(
		$timeSlot,
		#[\SensitiveParameter]
		$secret = null
	) {
		if ($secret === null) {
			$secret = (is_string($this->secret) ? $this->decodeSecret($this->secret) : '');
		}
		$high = ($timeSlot >> 32) & 0xFFFFFFFF;
		$low = $timeSlot & 0xFFFFFFFF;
		$data = pack('NN', $high, $low);
		$hash = hash_hmac('sha1', $data, $secret, true);
		$offset = ord(substr($hash, -1)) & 0xF;
		$unpacked = unpack('N', substr($hash, $offset, 4));
		$code = ($unpacked[1] & 0x7FFFFFFF) % (int) pow(10, $this->digits);
		return str_pad((string) $code, $this->digits, '0', STR_PAD_LEFT);
	}

	/** Decode a Base32 (RFC 4648), Base64, or raw binary secret into raw bytes
	* @param string $secret
	* @return string
	*/
	function decodeSecret(
		#[\SensitiveParameter]
		$secret
	) {
		if (!is_string($secret) || $secret === '') {
			return '';
		}
		if (strncmp($secret, 'base32:', 7) === 0) {
			return self::base32Decode(substr($secret, 7));
		}
		if (strncmp($secret, 'base64:', 7) === 0) {
			$decoded = base64_decode(substr($secret, 7), true);
			return ($decoded === false ? '' : $decoded);
		}
		$cleaned = strtoupper(preg_replace('/[\s-]+/', '', $secret));
		if (strlen($cleaned) >= 16 && preg_match('/^[A-Z2-7]+=*$/', $cleaned)) {
			$decoded = self::base32Decode($cleaned);
			if ($decoded !== '') {
				return $decoded;
			}
		}
		return $secret;
	}

	/** Decode an RFC 4648 Base32 string
	* @param string $input
	* @return string
	*/
	static function base32Decode(
		#[\SensitiveParameter]
		$input
	) {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$input = rtrim(strtoupper(preg_replace('/[\s-]+/', '', (string) $input)), '=');
		if ($input === '') {
			return '';
		}
		$buffer = 0;
		$bitsLeft = 0;
		$output = '';
		$len = strlen($input);
		for ($i = 0; $i < $len; $i++) {
			$val = strpos($alphabet, $input[$i]);
			if ($val === false) {
				return '';
			}
			$buffer = ($buffer << 5) | $val;
			$bitsLeft += 5;
			if ($bitsLeft >= 8) {
				$bitsLeft -= 8;
				$output .= chr(($buffer >> $bitsLeft) & 0xFF);
			}
		}
		return $output;
	}

	/** Find the first matching non-replayed TOTP time slot across all configured device secrets
	* @param string $driver
	* @param string $server
	* @param string $username
	* @param string $otp
	* @param int|null $now
	* @return int|null
	*/
	private function matchOtpSlot($driver, $server, $username, $otp, $now = null) {
		$otp = preg_replace('/\s+/', '', trim((string) $otp));
		if (!preg_match('/^\d{' . $this->digits . '}$/', $otp)) {
			return null;
		}

		$userSecrets = $this->resolveUserSecrets($driver, $server, $username);
		if (empty($userSecrets)) {
			return null;
		}

		$timeSlot = (int) floor(($now !== null ? (int) $now : time()) / $this->period);
		$slotKey = $this->sessionKey($driver, $server, $username);
		$lastSlot = (isset($_SESSION["otp_last_slot"][$slotKey]) ? (int) $_SESSION["otp_last_slot"][$slotKey] : null);

		$skews = array(0);
		for ($i = 1; $i <= $this->window; $i++) {
			$skews[] = -$i;
			$skews[] = $i;
		}

		foreach ($userSecrets as $rawSecret) {
			$binarySecret = $this->decodeSecret($rawSecret);
			if ($binarySecret === '') {
				continue;
			}
			foreach ($skews as $skew) {
				$candidateSlot = $timeSlot + $skew;
				if ($lastSlot !== null && $candidateSlot <= $lastSlot) {
					continue;
				}
				$expected = $this->getOtp($candidateSlot, $binarySecret);
				$matches = (function_exists('hash_equals') ? hash_equals($expected, $otp) : ($expected === $otp));
				if ($matches) {
					return $candidateSlot;
				}
			}
		}
		return null;
	}

	private function resolveDriver() {
		if (!empty($_POST["auth"]["driver"])) {
			return (string) $_POST["auth"]["driver"];
		}
		if (defined('Adminer\\DRIVER')) {
			return (string) constant('Adminer\\DRIVER');
		}
		if (defined('DRIVER')) {
			return (string) constant('DRIVER');
		}
		foreach (array('pgsql', 'server', 'sqlite', 'sqlite2', 'oracle', 'mssql', 'firebird', 'mongo', 'elastic', 'clickhouse') as $drv) {
			if (isset($_GET[$drv])) {
				return $drv;
			}
		}
		if (!empty($_POST["auth"]["server"])) {
			$srv = strtolower(trim((string) $_POST["auth"]["server"]));
			if (strpos($srv, 'postgres') !== false || strpos($srv, 'pgsql') !== false || strpos($srv, ':5432') !== false) {
				return 'pgsql';
			}
			if (strpos($srv, 'mysql') !== false || strpos($srv, 'mariadb') !== false || strpos($srv, ':3306') !== false) {
				return 'server';
			}
		}
		return '';
	}

	private function resolveServer() {
		if (isset($_POST["auth"]["server"])) {
			return (string) $_POST["auth"]["server"];
		}
		if (defined('Adminer\\SERVER')) {
			return (string) constant('Adminer\\SERVER');
		}
		if (defined('SERVER')) {
			return (string) constant('SERVER');
		}
		return '';
	}

	private function sessionKey($driver, $server, $username) {
		return $this->normalizeDriver($driver) . "\0" . (string) $server . "\0" . (string) $username;
	}

	private function isJsonFilePath($value) {
		return is_string($value)
			&& strlen($value) > 5
			&& substr($value, -5) === '.json'
			&& strpos($value, "\0") === false
			&& (strpos($value, '/') !== false || strpos($value, '\\') !== false);
	}

	/** Check whether $value is a sequential list of raw/Base32 secret strings (global multi-device mode) */
	private function isSecretList($value) {
		if (!is_array($value) || empty($value)) {
			return false;
		}
		if (array_values($value) !== $value) {
			return false;
		}
		foreach ($value as $item) {
			if (!is_string($item) || $item === '') {
				return false;
			}
		}
		return true;
	}

	private function normalizeDriver($driver) {
		$d = strtolower(trim((string) $driver));
		if ($d === 'mysql' || $d === 'mariadb' || $d === '') {
			return 'server';
		}
		if ($d === 'psql' || $d === 'postgres' || $d === 'postgresql') {
			return 'pgsql';
		}
		return $d;
	}

	/** Load per-user secret map; returns array (map), null (global secret/list or callable), or false (unreadable/corrupt JSON file) */
	private function loadSecretMap() {
		if (is_callable($this->secret) || $this->isSecretList($this->secret)) {
			return null;
		}
		if (is_array($this->secret)) {
			return $this->secret;
		}
		if ($this->isJsonFilePath($this->secret)) {
			if (!file_exists($this->secret)) {
				return array();
			}
			if (!is_readable($this->secret)) {
				return false;
			}
			$raw = @file_get_contents($this->secret);
			if ($raw === false) {
				return false;
			}
			$rawTrimmed = trim($raw);
			if ($rawTrimmed === '') {
				return array();
			}
			$decoded = json_decode($rawTrimmed, true);
			if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
				return false;
			}
			return $decoded;
		}
		return null;
	}

	/** Resolve all active TOTP secrets for the given (driver, server, username)
	* @param string $driver
	* @param string $server
	* @param string $username
	* @return list<string>
	*/
	private function resolveUserSecrets($driver, $server, $username) {
		if (is_callable($this->secret)) {
			$res = call_user_func($this->secret, (string) $driver, (string) $server, (string) $username);
			if (is_array($res)) {
				return array_values($res);
			}
			return (is_string($res) && $res !== '' ? array($res) : array());
		}

		if ($this->isSecretList($this->secret)) {
			return $this->secret;
		}

		$map = $this->loadSecretMap();
		if ($map === false) {
			return array();
		}
		if ($map === null) {
			return (is_string($this->secret) && $this->secret !== '' ? array($this->secret) : array());
		}

		$normDriver = $this->normalizeDriver($driver);
		$driverAliases = array($normDriver, strtolower((string) $driver));
		if ($normDriver === 'server') {
			$driverAliases[] = 'mysql';
		} elseif ($normDriver === 'pgsql') {
			$driverAliases[] = 'psql';
		}
		foreach (array_unique($driverAliases) as $dKey) {
			if ($dKey !== '' && isset($map[$dKey]) && is_array($map[$dKey]) && isset($map[$dKey][$username])) {
				$entry = $map[$dKey][$username];
				return (is_array($entry) ? array_values($entry) : array($entry));
			}
		}

		if (isset($map[$username])) {
			$entry = $map[$username];
			if (is_array($entry) && array_values($entry) === $entry) {
				return $entry;
			}
			if (is_string($entry) && $entry !== '') {
				return array($entry);
			}
		}
		return array();
	}

	function screenshot() {
		return "https://www.adminer.org/static/plugins/login-otp.webp";
	}

	protected $translations = array(
		'cs' => array(
			'' => 'Při přihlášení požaduje jednorázové heslo',
			'One Time Password' => 'Jednorázové heslo',
			'One-Time Password required.' => 'Je vyžadováno jednorázové heslo.',
			'Invalid OTP.' => 'Neplatné jednorázové heslo.',
			'2FA configuration error.' => 'Chyba konfigurace 2FA.',
		),
		'de' => array(
			'' => 'Bei der Anmeldung ist ein Einmalpasswort (Zwei-Faktor-Authentifizierung) erforderlich',
			'One Time Password' => 'Einmal-Passwort',
			'One-Time Password required.' => 'Einmal-Passwort erforderlich.',
			'Invalid OTP.' => 'Ungültiger OTP.',
			'2FA configuration error.' => '2FA-Konfigurationsfehler.',
		),
		'hr' => array(
			'' => 'Jednokratna lozinka (dvofaktorska autentifikacija) potrebna pri prijavi',
			'One Time Password' => 'Jednokratna lozinka',
			'Invalid OTP.' => 'Nevažeća jednokratna lozinka.',
		),
		'ja' => array(
			'' => 'ログイン時にワンタイムパスワード (二要素認証) が必要',
		),
		'pl' => array(
			'' => 'Wymagaj jednorazowego hasła przy logowaniu',
		),
		'ro' => array(
			'' => 'Cereți o parolă unică la autentificare',
		),
		'sk' => array(
			'' => 'Pri prihlásení vyžaduje jednorázové heslo', // Claude Opus 5
		),
		'zh' => array(
			'' => '登录时要求一次性密码', // Claude Opus 5
			'One Time Password' => '一次性密码', // Claude Opus 5
			'One-Time Password required.' => '需要一次性密码。', // Claude Opus 5
			'Invalid OTP.' => '一次性密码无效。', // Claude Opus 5
			'2FA configuration error.' => '2FA 配置错误。', // Claude Opus 5
		),
	);
}
