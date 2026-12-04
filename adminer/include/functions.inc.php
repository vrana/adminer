<?php
namespace Adminer;

// This file is used both in Adminer and Adminer Editor.

/** Get database connection
* @param ?Db $connection2 custom connection to use instead of the default
* @return Db
*/
function connection(?Db $connection2 = null) {
	// can be used in customization, Db::$instance is minified
	return ($connection2 ?: Db::$instance);
}

/** Get Adminer object
* @return Adminer|Plugins
*/
function adminer() {
	return Adminer::$instance;
}

/** Get Driver object */
function driver(): Driver {
	return Driver::$instance;
}

/** Connect to the database */
function connect(): ?Db {
	$credentials = adminer()->credentials();
	$return = Driver::connect($credentials[0], $credentials[1], $credentials[2]);
	return (is_object($return) ? $return : null);
}

/** Unescape database identifier
* @param string $idf text inside ``
*/
function idf_unescape(string $idf): string {
	if (!preg_match('~^[`\'"[]~', $idf)) {
		return $idf;
	}
	$last = substr($idf, -1);
	return str_replace($last . $last, $last, substr($idf, 1, -1));
}

/** Shortcut for connection()->quote($string) */
function q(string $string): string {
	return connection()->quote($string);
}

/** Get a possibly missing item from a possibly missing array
* idx($row, $key) is better than $row[$key] ?? null because PHP will report error for undefined $row
* @param ?mixed[] $array
* @param array-key $key
* @param mixed $default
* @return mixed
*/
function idx(?array $array, $key, $default = null) {
	return ($array && array_key_exists($key, $array) ? $array[$key] : $default);
}

/** Remove non-digits from a string; used instead of intval() to not corrupt big numbers
* @return numeric-string
*/
function number(string $val): string {
	return preg_replace('~[^0-9]+~', '', $val);
}

/** Get regular expression to match integer types */
function int_type(): string {
	// int2, int4, int8 are returned by pg_field_type()
	return '(tiny|small|medium|big)?int(eger|\d)?';
}

/** Get regular expression to match numeric types */
function number_type(): string {
	// the type names are listed instead of matching substrings so that e.g. int4range, interval and point are not treated as numbers
	// the outer parentheses are the delimiters if the expression is passed to preg_match() alone; the expression is used also by JavaScript
	return '(^(' . int_type() . '|decimal|numeric|number|real|(binary_|half_|scaled_)?float\d?|(binary_)?double( precision)?|(small)?money)$)';
}

/** Get regular expression to match text types */
function text_type(): string {
	// enum and set exist only in MySQL, elsewhere they can be the name of a user type
	return 'char|text' . (JUSH == "sql" ? '|enum|set' : '');
}

/** Get regular expression to match MySQL geometry types */
function geometry_type(): string {
	// anchored to not match a foreign key to e.g. table points; MySQL 8 reports geometrycollection as geomcollection
	return '^(geom|(multi)?(point|linestring|polygon))[a-z]*$';
}

/** Check whether the type is a user type, e.g. an enum in PostgreSQL */
function is_user_type(string $type): bool {
	return in_array($type, idx(driver()->structuredTypes(), lang('User types'), array()));
}

/** Get full type for SQL with a quoted user type
* @param Field $field
*/
function full_type_sql(array $field): string {
	$type = $field["type"];
	return (is_user_type($type) ? idf_escape($type) . substr($field["full_type"], strlen($type)) : $field["full_type"]);
}

/** Check whether it makes sense to search the field for the value when searching in all columns
* @param Field $field
* @param array{op: string, val: string} $val
*/
function is_searchable(array $field, array $val): bool {
	if (!isset($field["privileges"]["where"])) {
		return false;
	}
	if (preg_match('~NULL$~', $val["op"])) {
		return true; // the value is not used
	}
	$type = $field["type"];
	$search = $val["val"];
	// MySQL blobs are not listed, they are displayed as text; vector is anchored to not match the PostgreSQL tsvector
	// binary is anchored to not match the Oracle binary_float and binary_double
	$binary = 'binary$|bytea|raw|image|bfile|^vector$'
		. (JUSH == "mssql" ? '|^timestamp$' : '|^bit') // MS SQL timestamp is a row version, its bit is a boolean displayed as 0 and 1
		. (JUSH == "oracle" ? '|^blob|^long|rowid' : '') // Oracle can compare none of its binary LOBs with a string
	;
	if (preg_match("~$binary~", $type)) {
		return false; // the value is displayed encoded or it can't be compared with a string at all
	}
	if (JUSH == "pgsql" && !preg_match('~' . text_type() . '~', $type)) {
		$null = "CAST(NULL AS $type)";
		if (driver()->convertSearch($null, $val, $field) == $null) { // a column converted to text can be compared with anything
			if ($val["op"] == "SQL") {
				return false; // don't try the condition, it could have side effects
			}
			static $searchable = array();
			$query = "SELECT " . adminer()->selectSearchCondition($null, $val["op"] ?: "IN", $search); // Editor sends no operator for IN
			if (!isset($searchable[$query])) {
				$searchable[$query] = !!connection()->query($query); // comparing with an invalid value fails even for NULL
			}
			return $searchable[$query];
		}
	}
	if (preg_match(number_type(), $type)) {
		$number = '-?\d+(\.\d+)?';
		$more = '';
		if (preg_match('~IN$~', $val["op"])) {
			$search = preg_replace('~^\s*\(\s*(.*?)\s*\)\s*$~s', '\1', $search); // the parentheses are optional
			$more = "( *, *$number)*";
		} elseif ($val["op"] == "BETWEEN") {
			$more = "\\s+AND\\s+$number";
		}
		return preg_match('~^' . $number . $more . '$~i', $search);
	}
	if (preg_match('~^(small)?date|^timestamp~', $type)) {
		return preg_match('~^\d+-\d+-\d+~', $search);
	}
	if (preg_match('~^time~', $type)) {
		return preg_match('~^\d+:\d+~', $search);
	}
	if (preg_match('~^bool~', $type) || (JUSH == "mssql" && $type == "bit")) { // MS SQL has no boolean type, bit holds 0 and 1
		return preg_match('~^(t|f|true|false|[01])$~i', $search);
	}
	return true; // unknown types are searched, the driver converts them to text
}

/** Escape or unescape string to use inside form [] */
function bracket_escape(string $idf, bool $back = false): string {
	// escape brackets inside name="x[]"; = would be treated as the end of the parameter name
	static $trans = array(':' => ':1', ']' => ':2', '[' => ':3', '"' => ':4', '=' => ':5');
	return strtr($idf, ($back ? array_flip($trans) : $trans));
}

/** Escape string to use in a query string */
function url_escape(?string $string): string {
	// unlike urlencode(), escapes only the characters misinterpreted by PHP or by the URL syntax and those rewritten by the browser
	/** @var string[] */ static $trans = array();
	if (!$trans) {
		$trans = array(' ' => '+');
		// "'<> are rewritten by the browser, #%&+=? are significant in the URL or in PHP
		foreach (str_split("\"'<>#%&+=?" . ini_get("arg_separator.input")) as $char) {
			$trans[$char] = sprintf('%%%02X', ord($char));
		}
		for ($i = 0; $i < 256; $i++) {
			if ($i < 32 || $i > 126) { // control characters are removed by the browser, the rest is not ASCII
				$trans[chr($i)] = sprintf('%%%02X', $i);
			}
		}
	}
	return strtr((string) $string, $trans);
}

/** Check if connection has at least the given version
* @param string|float $version required version
* @param string|float $maria_db required MariaDB version
*/
function min_version($version, $maria_db = "", ?Db $connection2 = null): bool {
	$connection2 = connection($connection2);
	$server_info = $connection2->server_info;
	if ($maria_db && preg_match('~([\d.]+)-MariaDB~', $server_info, $match)) {
		$server_info = $match[1];
		$version = $maria_db;
	}
	return $version && version_compare($server_info, $version) >= 0;
}

/** Get connection charset */
function charset(Db $connection): string {
	return (min_version("5.5.3", 0, $connection) ? "utf8mb4" : "utf8"); // SHOW CHARSET would require an extra query
}

/** Set PHP ini value if ini_set() is not disabled
* @param string|int|float|bool|null $value
* @return string|false false on failure
*/
function ini_set(string $option, $value) {
	return (function_exists('ini_set') ? \ini_set($option, $value) : false);
}

/** Get INI boolean value */
function ini_bool(string $ini): bool {
	$val = ini_get($ini);
	return (preg_match('~^(on|true|yes)$~i', $val) || (int) $val); // boolean values set by php_value are strings
}

/** Get INI bytes value */
function ini_bytes(string $ini): int {
	$val = ini_get($ini);
	switch (strtolower(substr($val, -1))) {
		case 'g':
			$val = (int) $val * 1024; // no break
		case 'm':
			$val = (int) $val * 1024; // no break
		case 'k':
			$val = (int) $val * 1024;
	}
	return $val;
}

/** Get the maximum number of rows that a form can send
* @param int $row number of inputs in one row
* @param int $other number of the other inputs
* @return int 0 if the number of fields is not limited
*/
function max_input_vars(int $row, int $other): int {
	$max = (int) ini_get("max_input_vars");
	return ($max ? (int) floor(($max - $other) / $row) : 0);
}

/** Get an error message about exceeding max_input_vars */
function max_input_vars_error(): string {
	$ini = "max_input_vars";
	return lang('Maximum number of allowed fields exceeded. Please increase %s.', "<b>$ini = " . ini_get($ini) . "</b>");
}

/** Check if SID is necessary */
function sid(): bool {
	static $return;
	if ($return === null) { // restart_session() defines SID
		$return = (SID && !($_COOKIE && ini_bool("session.use_cookies"))); // $_COOKIE - don't pass SID with permanent login
	}
	return $return;
}

/** Set password to session */
function set_password(string $vendor, ?string $server, string $username, ?string $password): void {
	if (is_string($password) && !$_COOKIE["adminer_key"]) { // the login form wasn't displayed in this browser session (permanent login, external login form)
		$params = session_get_cookie_params();
		$_COOKIE["adminer_key"] = rand_string();
		cookie("adminer_key", $_COOKIE["adminer_key"], $params["lifetime"]);
	}
	$_SESSION["pwds"][$vendor][$server][$username] = (is_string($password) ? array(encrypt_string($password, $_COOKIE["adminer_key"])) : $password);
}

/** Get password from session
* @return string|false|null null for missing password, false for expired password
*/
function get_password() {
	$return = get_session("pwds");
	if (is_array($return)) {
		$return = ($_COOKIE["adminer_key"]
			? decrypt_string($return[0], $_COOKIE["adminer_key"])
			: false
		);
	}
	return $return;
}

/** Get single value from database
* @return string|false|null false if error, null if the value is NULL
*/
function get_val(string $query, int $field = 0, ?Db $conn = null) {
	$conn = connection($conn);
	$result = $conn->query($query);
	if (!is_object($result)) {
		return false;
	}
	$row = $result->fetch_row();
	return ($row ? $row[$field] : false);
}

/** Get list of values from database
* @param array-key $column
* @return list<string>
*/
function get_vals(string $query, $column = 0): array {
	$return = array();
	$result = connection()->query($query);
	if (is_object($result)) {
		while ($row = $result->fetch_row()) {
			$return[] = $row[$column];
		}
	}
	return $return;
}

/** Get keys from first column and values from second
* @return string[]
*/
function get_key_vals(string $query, ?Db $connection2 = null, bool $set_keys = true): array {
	$connection2 = connection($connection2);
	$return = array();
	$result = $connection2->query($query);
	if (is_object($result)) {
		while ($row = $result->fetch_row()) {
			if ($set_keys) {
				$return[$row[0]] = $row[1];
			} else {
				$return[] = $row[0];
			}
		}
	}
	return $return;
}

/** Get all rows of result
* @return list<string[]> of associative arrays
*/
function get_rows(string $query, ?Db $connection2 = null, string $error = "<p class='error'>"): array {
	$conn = connection($connection2);
	$return = array();
	$result = $conn->query($query);
	if (is_object($result)) { // can return true
		while ($row = $result->fetch_assoc()) {
			$return[] = $row;
		}
	} elseif (!$result && !$connection2 && $error && (defined('Adminer\PAGE_HEADER') || $error == "-- ")) {
		echo $error . adminer()->error() . "\n";
	}
	return $return;
}

/** Find unique identifier of a row
* @param string[] $row
* @param Index[] $indexes
* @return string[]|void null if there is no unique identifier
*/
function unique_array(?array $row, array $indexes) {
	foreach ($indexes as $index) {
		if (preg_match("~^(PRIMARY|UNIQUE)$~", $index["type"]) && !$index["partial"] && !$index["invalid"]) {
			$return = array();
			foreach ($index["columns"] as $key) {
				if (!isset($row[$key])) { // NULL is ambiguous
					continue 2;
				}
				$return[$key] = $row[$key];
			}
			return $return;
		}
	}
}

/** Apply a function sent in the URL to a column identifier, ignore an unsupported function
* @param string $column escaped column identifier
* @param Field $field
*/
function where_function(?string $fun, string $column, array $field): string {
	if ($fun == "md5") { // used for values too long for the URL
		return driver()->md5($column, $field) ?: $column; // $column as for the other unknown functions
	}
	return (in_array($fun, driver()->functions) || in_array($fun, driver()->grouping) ? apply_sql_function($fun, $column) : $column);
}

/** Create SQL condition from parsed query string
* @param array{where:string[], null:list<string>, fun:string[], col:string[], val:string[]} $where parsed query string
* @param Field[] $fields
*/
function where(array $where, array $fields = array()): string {
	$return = array();
	foreach ((array) $where["where"] as $key => $val) {
		$key = bracket_escape($key, true); // true - back
		$column = idf_escape($key);
		$field = idx($fields, $key, array());
		$field_type = $field["type"];
		$is_binary = $field && (is_blob($field) || preg_match('~binary~', $field_type));
		$return[] = $column
			. ($is_binary && !is_utf8($val) ? " = " . driver()->quoteBinary($val) // the value is not converted to hexadecimal
				: (JUSH == "sql" && $field_type == "json" ? " = CAST(" . q($val) . " AS JSON)"
				: (JUSH == "pgsql" && preg_match('~^jsonb?$~', $field["full_type"]) ? "::jsonb = " . q($val) . "::jsonb"
				: (JUSH == "pgsql" && preg_match('~\.~', $field_type) ? "::text = " . q($val) // a type outside search_path, e.g. public.hstore, has its = operator outside it too
				: (JUSH == "sql" && is_numeric($val) && preg_match('~\.~', $val) ? " LIKE " . q($val) // LIKE because of floats but slow with ints
				: (JUSH == "mssql" && strpos($field_type, "datetime") === false ? " LIKE " . q(preg_replace('~[_%[]~', '[\0]', $val)) // LIKE because of text but it does not work with datetime
				: " = " . unconvert_field($field, q($val))))))))
		; //! enum and set
		if (JUSH == "sql" && preg_match('~char|text~', $field_type) && preg_match("~[^ -@]~", $val)) { // not just [a-z] to catch non-ASCII characters
			$return[] = "$column = " . q($val) . " COLLATE " . charset(connection()) . "_bin";
		}
	}
	foreach ((array) $where["null"] as $key) {
		$return[] = idf_escape($key) . " IS NULL";
	}
	// a condition with a function is indexed, the same column can be selected with two functions
	foreach ((array) $where["col"] as $i => $col) {
		$val = idx($where["val"], $i); // null if the value is NULL, the function is applied to the column in both cases
		$return[] = where_function(idx($where["fun"], $i), idf_escape($col), idx($fields, $col, array()))
			. ($val !== null ? " = " . q($val) : " IS NULL")
		;
	}
	return implode(" AND ", $return);
}

/** Get names of columns used in the WHERE condition in the URL
* @param Field[] $fields
* @return array<string, bool> keys are column names
* @uses $_GET["where"]
* @uses $_GET["null"]
* @uses $_GET["col"]
*/
function where_columns(array $fields): array {
	$return = array();
	foreach ((array) $_GET["null"] as $key) {
		$return[$key] = true;
	}
	foreach (array_keys((array) $_GET["where"]) as $key) {
		$return[bracket_escape($key, true)] = true; // true - back
	}
	foreach ((array) $_GET["col"] as $col) {
		$return[$col] = true;
	}
	return array_intersect_key($return, $fields); // the URL can contain a non-existent column
}

/** Create SQL condition from query string
* @param Field[] $fields
*/
function where_check(string $val, array $fields = array()): string {
	parse_str($val, $check);
	return where($check, $fields);
}

/** Create query string where condition from value
* @param int $i condition order
* @param string $column column identifier
*/
function where_link(int $i, string $column, ?string $value, string $operator = "="): string {
	$op = ($value !== null ? $operator : "IS NULL");
	return "&where[$i][col]=" . url_escape($column)
		// the first operator doesn't have to be sent, selectSearchProcess() uses it for a missing one
		. ($op != first(adminer()->operators()) ? "&where[$i][op]=" . url_escape($op) : "")
		. "&where[$i][val]=" . url_escape($value)
	;
}

/** Get select clause for convertible fields
* @param mixed[] $columns only keys are used
* @param Field[] $fields
* @param list<string> $select
*/
function convert_fields(array $columns, array $fields, array $select = array()): string {
	$return = "";
	foreach ($columns as $key => $val) {
		if ($select && !in_array(idf_escape($key), $select)) {
			continue;
		}
		$as = convert_field($fields[$key]);
		if ($as) {
			$return .= ", $as AS " . idf_escape($key);
		}
	}
	return $return;
}

/** Get path for a cookie */
function cookie_path(): string {
	return strtr(preg_replace('~\?.*~', '', $_SERVER["REQUEST_URI"]), array(";" => "%3B", "," => "%2C"));
}

/** Set cookie valid on current path
* @param int $lifetime number of seconds, 0 for session cookie, 2592000 - 30 days
*/
function cookie(string $name, ?string $value, int $lifetime = 2592000): void {
	header(
		"Set-Cookie: $name=" . rawurlencode($value)
			. ($lifetime ? "; expires=" . gmdate("D, d M Y H:i:s", time() + $lifetime) . " GMT" : "")
			. "; path=" . cookie_path()
			. (HTTPS ? "; secure" : "")
			. ($name == "adminer_import" ? "" : "; HttpOnly")
			. "; SameSite=lax",
		false
	);
}

/** Get plain text of a PHP error message */
function php_error_text(string $error): string {
	return (ini_bool("html_errors") ? html_entity_decode(strip_tags($error)) : $error); // docref_root adds a link after the function
}

/** Call a function and get the warnings and notices it raised instead of printing them
* @param callable(): void $callback
* @return list<string> plain text without the function name
*/
function php_errors(callable $callback): array {
	$errors = array();
	set_error_handler(function ($errno, $error) use (&$errors) {
		$errors[] = preg_replace('~^\w+\([^)]*\)( \[[^]]*])?:\s*~', '', php_error_text($error)); // the arguments can contain a password, e.g. the URL
		return true;
	}, E_WARNING | E_NOTICE);
	$callback();
	restore_error_handler();
	return $errors;
}

/** Get contents from URL
* @param resource $context
* @return array{0: string, 1: string, 2: list<string>, 3: string} [$contents, $status, $headers, $error]
*/
function get_url(string $url, $context): array {
	$errors = php_errors(function () use ($url, $context, &$return, &$headers) {
		$http_response_header = null; // assigning it avoids deprecating the predefined locally scoped variable in PHP 8.4, file_get_contents() overwrites it in older versions
		$return = file_get_contents($url, false, $context);
		$headers = (function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header);
	});
	return array(
		$return,
		(preg_match('~^HTTP/[\d.]+ (\d+)~', idx($headers, 0, ''), $match) ? $match[1] : ''),
		(array) $headers,
		($return === false ? implode("\n", $errors) : ''),
	);
}

/** Decode JSON like json_decode() but keep the text of the numbers which a float would round
* @return mixed pass a scalar to json_scalar() and the rest to json_encode_exact()
*/
function json_decode_exact(string $json) {
	// equivalent escapes of \ and " make a string "[^"]*" which doesn't exceed pcre.backtrack_limit without JIT
	$json = str_replace(array('\\\\', '\\"'), array('\\u005c', '\\u0022'), $json);
	// a number is decoded as a string beginning with U+0001, a string beginning with U+0001 gets another one
	$json = preg_replace('~"(\\\\u0001[^"]*+")|"[^"]*+"(*SKIP)(*FAIL)~', '"\\\\u0001$1', $json);
	return json_decode(preg_replace('~"[^"]*+"(*SKIP)(*FAIL)|-?\d[-+.\deE]*+~', '"\\\\u0001$0"', $json));
}

/** Get a scalar decoded by json_decode_exact(), a number as a string
* @param scalar|null $val
* @return scalar|null
*/
function json_scalar($val) {
	return (is_string($val) && substr($val, 0, 1) == "\1" ? substr($val, 1) : $val);
}

/** Encode a value decoded by json_decode_exact() with the original text of the numbers
* @param mixed $val
*/
function json_encode_exact($val, int $flags = 0): string {
	// json_encode() escapes control characters so they can temporarily replace the escapes of \ and ", see json_decode_exact()
	$json = str_replace(array('\\\\', '\\"'), array("\2", "\3"), json_encode($val, $flags));
	// the string U+0001 + "1.5" is the number 1.5, U+0001 + U+0001 + "x" is the string U+0001 + "x"
	$json = preg_replace('~"\\\\u0001(-?\d[^"\\\\]*)"|(")\\\\u0001(\\\\u0001[^"]*+")|"[^"]*+"(*SKIP)(*FAIL)~', '$1$2$3', $json);
	return str_replace(array("\2", "\3"), array('\\\\', '\\"'), $json);
}

/** Get settings stored in a cookie
* @return mixed[]
*/
function get_settings(string $cookie): array {
	parse_str($_COOKIE[$cookie], $settings);
	return $settings;
}

/** Get setting stored in a cookie
* @param mixed $default
* @return mixed
*/
function get_setting(string $key, string $cookie = "adminer_settings", $default = null) {
	return idx(get_settings($cookie), $key, $default);
}

/** Store settings to a cookie
* @param mixed[] $settings
*/
function save_settings(array $settings, string $cookie = "adminer_settings"): void {
	$value = http_build_query($settings + get_settings($cookie));
	cookie($cookie, $value);
	$_COOKIE[$cookie] = $value;
}

/** Restart stopped session */
function restart_session(): void {
	if (!ini_bool("session.use_cookies") && session_status() == PHP_SESSION_NONE) {
		session_start();
	}
}

/** Stop session if possible */
function stop_session(bool $force = false): void {
	$use_cookies = ini_bool("session.use_cookies");
	if (!$use_cookies || $force) {
		session_write_close(); // improves concurrency if a user opens several pages at once, may be restarted later
		if ($use_cookies && ini_set("session.use_cookies", '0') === false) {
			session_start();
		}
	}
}

/** Get session variable for current server
* @return mixed
*/
function &get_session(string $key) {
	return $_SESSION[$key][DRIVER][SERVER][$_GET["username"]];
}

/** Set session variable for current server
* @param mixed $val
*/
function set_session(string $key, $val): void {
	$_SESSION[$key][DRIVER][SERVER][$_GET["username"]] = $val; // used also in auth.inc.php
}

/** Get authenticated URL */
function auth_url(string $vendor, ?string $server, string $username, ?string $db = null): string {
	$uri = remove_from_uri(implode("|", array_keys(SqlDriver::$drivers))
		. "|username|ext|"
		. ($db !== null ? "db|" : "")
		. ($vendor == 'mssql' || $vendor == 'pgsql' ? "" : "ns|") // we don't have access to support() here
		. session_name())
	;
	preg_match('~([^?]*)\??(.*)~', $uri, $match);
	return "$match[1]?"
		. (sid() ? SID . "&" : "")
		. ($_GET["ext"] ? "ext=" . url_escape($_GET["ext"]) . "&" : "")
		. ($vendor != "server" || $server != "" ? url_escape($vendor) . "=" . url_escape($server) . "&" : "")
		. "username=" . url_escape($username)
		. ($db != "" ? "&db=" . url_escape($db) : "")
		. ($match[2] ? "&$match[2]" : "")
	;
}

/** Find whether it is an AJAX request */
function is_ajax(): bool {
	return ($_SERVER["HTTP_X_REQUESTED_WITH"] == "XMLHttpRequest");
}

/** Send Location header and exit
* @param ?string $location null to only set a message
* @return ($location is null ? void : never)
*/
function redirect(?string $location, ?string $message = null, int $status = 303): void {
	if ($message !== null) {
		restart_session();
		$_SESSION["messages"][preg_replace('~^[^?]*~', '', ($location !== null ? $location : $_SERVER["REQUEST_URI"]))][] = $message;
	}
	if ($location !== null) {
		if ($location == "") {
			$location = ".";
		}
		header("Location: $location", true, $status);
		exit;
	}
}

/** Execute query and redirect if successful
* @param bool $redirect
*/
function query_redirect(string $query, ?string $location, string $message, $redirect = true, bool $execute = true, bool $failed = false, string $time = ""): bool {
	if ($execute) {
		$start = microtime(true);
		$failed = !connection()->query($query);
		$time = format_time($start);
	}
	$sql = ($query ? adminer()->messageQuery($query, $time, $failed) : "");
	if ($failed) {
		adminer()->error .= adminer()->error() . $sql . script("messagesPrint();") . "<br>";
		return false;
	}
	if ($redirect) {
		redirect($location, $message . $sql);
	}
	return true;
}

class Queries {
	/** @var string[] */ static array $queries = array();
	static float $start = 0;
}

/** Remember query to print it by queries_redirect()
* @param string $query end with ';' to use DELIMITER
*/
function remember_query(string $query): void {
	if (!Queries::$start) {
		Queries::$start = microtime(true);
	}
	Queries::$queries[] = (driver()->delimiter != ';' ? $query : (preg_match('~;$~', $query) ? "DELIMITER ;;\n$query;\nDELIMITER " : $query) . ";");
}

/** Execute and remember query
* @param string $query end with ';' to use DELIMITER
* @return Result|bool
*/
function queries(string $query) {
	remember_query($query);
	return connection()->query($query);
}

/** Apply command to all array items
* @param list<string> $tables
* @param callable(string):string $escape
*/
function apply_queries(string $query, array $tables, $escape = 'Adminer\table'): bool {
	foreach ($tables as $table) {
		if (!queries("$query " . $escape($table))) {
			return false;
		}
	}
	return true;
}

/** Redirect by remembered queries
* @param bool $redirect
*/
function queries_redirect(?string $location, string $message, $redirect): bool {
	$queries = implode("\n", Queries::$queries);
	$time = format_time(Queries::$start);
	return query_redirect($queries, $location, $message, $redirect, false, !$redirect, $time);
}

/** Format elapsed time
* @param float $start output of microtime(true)
* @return string HTML code
*/
function format_time(float $start): string {
	return lang('%.3f s', max(0, microtime(true) - $start));
}

/** Get URI relative to the current directory, REQUEST_URI by default */
function relative_uri(string $uri = ''): string {
	return preg_replace_callback('~^[^?]*~', function ($match) {
		// ':' in the filename would make the relative URI look like an absolute one; not in the query string which may contain it verbatim
		return str_replace(":", "%3A", $match[0]);
	}, preg_replace('~^[^?]*/([^?]*)~', '\1', ($uri ?: $_SERVER["REQUEST_URI"])));
}

/** Remove parameter from query string */
function remove_from_uri(string $param = ""): string {
	return substr(preg_replace("~(?<=[?&])($param" . (SID ? "" : "|" . session_name()) . ")=[^&]*&~", '', relative_uri() . "&"), 0, -1);
}

/** Get contents of all files sent in one field
* @return int|list<array{string, string}>|null null if the file was not sent at all, int for error, [$filename, $content] pairs otherwise
*/
function get_files(string $name, bool $decompress = false) {
	$file = $_FILES[$name];
	if (!$file) {
		return null;
	}
	foreach ($file as $key => $val) {
		$file[$key] = (array) $val;
	}
	$return = array();
	foreach ($file["error"] as $key => $error) {
		if ($error) {
			return $error;
		}
		$filename = $file["name"][$key];
		$tmp_name = $file["tmp_name"][$key];
		$content = file_get_contents(
			$decompress && preg_match('~\.gz$~', $filename)
			? "compress.zlib://$tmp_name"
			: $tmp_name
		); //! may not be reachable because of open_basedir
		if ($decompress) {
			$start = substr($content, 0, 3);
			if (function_exists("iconv") && preg_match("~^\xFE\xFF|^\xFF\xFE~", $start)) { // not ternary operator to save memory
				$content = iconv("utf-16", "utf-8", $content);
			} elseif ($start == "\xEF\xBB\xBF") { // UTF-8 BOM
				$content = substr($content, 3);
			}
		}
		$return[] = array($filename, $content);
	}
	return $return;
}

/** Get file contents from $_FILES
* @return int|string|null null if the file was not sent at all, int for error, string otherwise
*/
function get_file(string $key, bool $decompress = false, string $delimiter = "") {
	$files = get_files($key, $decompress);
	if (!is_array($files)) {
		return $files;
	}
	$return = '';
	foreach ($files as $file) {
		$content = $file[1];
		$return .= $content;
		if ($delimiter) {
			$return .= (preg_match("($delimiter\\s*\$)", $content) ? "" : $delimiter) . "\n\n";
		}
	}
	return $return;
}

/** Determine upload error */
function upload_error(?int $error): string {
	$max_size = ($error == UPLOAD_ERR_INI_SIZE ? ini_get("upload_max_filesize") : 0); // post_max_size is checked in index.php
	return ($error ? lang('Unable to upload a file.') . ($max_size ? " " . lang('Maximum allowed file size is %sB.', $max_size) : "") : lang('File does not exist.'));
}

/** Check whether the string is in UTF-8 */
function is_utf8(?string $val): bool {
	// don't print control chars except \t\r\n
	return (preg_match('~~u', $val) && !preg_match('~[\0-\x8\xB\xC\xE-\x1F]~', $val));
}

/** Get the number of characters in a UTF-8 string */
function utf8_length(string $val): int {
	return strlen(preg_replace('~[\x80-\xBF]~', '', $val)); // the continuation bytes of a multi-byte character
}

/** Format decimal number
* @param float|numeric-string $val
*/
function format_number($val): string {
	preg_match('~^#+([^#0]+)(?:(#+)\1)?(#*0)$~u', lang('#,##0'), $match); // CLDR pattern: separator, group repeated to the left, rightmost group
	$size = strlen($match[3]);
	$return = number_format($val, 0, ".", "");
	$return = preg_replace('~\B(?=(\d{' . (strlen($match[2]) ?: $size) . '})*\d{' . $size . '}$)~', $match[1], $return); // \B doesn't match after the sign
	return strtr($return, preg_split('~~u', lang('0123456789'), -1, PREG_SPLIT_NO_EMPTY));
}

/** Format a numeric value of table status
* @param TableStatus $table_status
* @return string HTML code
*/
function format_status(array $table_status, string $key): string {
	$val = idx($table_status, $key, '?'); // "?" if the value is not known yet, null if it doesn't apply to the table
	if ($val === '?' || (is_numeric($val) && $val < 0)) { // PostgreSQL returns -1 for a table which was never analyzed
		return sr_symbol('?', lang('unknown'));
	}
	if (!is_numeric($val)) {
		return h($val);
	}
	// these engines estimate the number of rows, even 0 can be reported for a non-empty table
	$approximate = ($key == "Rows" && (JUSH == "sqlite" || $table_status["Engine"] == (JUSH == "pgsql" ? "table" : "InnoDB")));
	$val = in_array($key, array("Data_length", "Index_length", "Data_free")) ? adminer()->formatSizeValue($val) : format_number($val);
	return ($approximate ? sr_symbol('~', lang('approximately')) . " " : "") . $val;
}

/** Get a symbol shown to sighted users with its meaning for screen readers
* @param string $symbol HTML
* @param string $meaning plain text
*/
function sr_symbol(string $symbol, string $meaning): string {
	return "<span aria-hidden='true'>$symbol</span><span class='sr-only'>" . h($meaning) . "</span>";
}

/** Generate friendly URL */
function friendly_url(string $val): string {
	// used for blobs and export
	return preg_replace('~\W~i', '-', $val);
}

/** Get status of a single table and fall back to name on error
* @return TableStatus one element from table_status()
*/
function table_status1(string $table, bool $fast = false): array {
	$return = table_status($table, $fast);
	return ($return ? reset($return) : array("Name" => $table));
}

/** Find out foreign keys for each column
* @return list<ForeignKey>[] [$col => []]
*/
function column_foreign_keys(string $table): array {
	$return = array();
	foreach (adminer()->foreignKeys($table) as $foreign_key) {
		foreach ($foreign_key["source"] as $val) {
			$return[$val][] = $foreign_key;
		}
	}
	return $return;
}

/** Compute fields() from $_POST edit data in drivers without a schema
* @return Field[] same as fields()
*/
function fields_from_edit(): array {
	$return = array();
	foreach ((array) $_POST["field_keys"] as $key => $val) {
		if ($val != "") {
			$val = bracket_escape($val);
			$_POST["function"][$val] = $_POST["field_funs"][$key];
			$_POST["fields"][$val] = $_POST["field_vals"][$key];
		}
	}
	foreach ((array) $_POST["fields"] as $key => $val) {
		$name = bracket_escape($key, true); // true - back
		$return[$name] = array(
			"field" => $name,
			"full_type" => "",
			"type" => "",
			"privileges" => array("insert" => 1, "update" => 1, "where" => 1, "order" => 1),
			"null" => true,
			"auto_increment" => ($name == driver()->primary),
		);
	}
	return $return;
}

/** Send headers for export
* @return string extension
*/
function dump_headers(string $identifier, bool $multi_table = false): string {
	$return = adminer()->dumpHeaders($identifier, $multi_table);
	$output = $_POST["output"];
	if ($output != "text" || $return == "tar") { // the browser can't display a TAR archive, without the header it would save it as download.tar
		$compression = ($output != "text" && $output != "file" && preg_match('~^[0-9a-z]+$~', $output) ? ".$output" : "");
		header("Content-Disposition: attachment; filename=" . adminer()->dumpFilename($identifier) . ".$return$compression");
	}
	session_write_close();
	if (!ob_get_level()) {
		ob_start(null, 4096);
	}
	ob_flush();
	flush();
	return $return;
}

/** Print CSV row
* @param string[] $row
*/
function dump_csv(array $row): void {
	$tsv = $_POST["format"] == "tsv";
	foreach ($row as $key => $val) {
		if (preg_match('~["\n]|^0[^.]|\.\d*0$|' . ($tsv ? '\t' : '[,;]|^$') . '~', $val)) {
			$row[$key] = '"' . str_replace('"', '""', $val) . '"';
		}
	}
	echo implode(($_POST["format"] == "csv" ? "," : ($tsv ? "\t" : ";")), $row) . "\r\n";
}

/** Split CSV data to rows and values
* @return list<list<string>> values as they are in the file, quoted values keep the quotes
*/
function parse_csv(string $csv, string $separator): array {
	$return = array();
	preg_match_all('~(?>"[^"]*"|[^"\r\n]+)+~', $csv, $matches); // a quoted value can contain a newline
	foreach ($matches[0] as $row) {
		preg_match_all("~((?>\"[^\"]*\")+|[^$separator]*)$separator~", $row . $separator, $matches2);
		$return[] = $matches2[1];
	}
	return $return;
}

/** Get value of a CSV field */
function csv_value(string $val): string {
	return (preg_match('~^".*"$~s', $val) ? idf_unescape($val) : $val);
}

/** Apply SQL function
* @param string $column escaped column identifier
*/
function apply_sql_function(?string $function, string $column): string {
	return ($function ? ($function == "unixepoch" ? "DATETIME($column, '$function')" : ($function == "count distinct" ? "COUNT(DISTINCT " : strtoupper("$function(")) . "$column)") : $column);
}

/** Get path of the temporary directory */
function get_temp_dir(): string {
	return ini_get("upload_tmp_dir") ?: sys_get_temp_dir(); // session_save_path() may contain other storage path
}

/** Open and exclusively lock a file
* @return resource|void null for error
*/
function file_open_lock(string $filename) {
	if (is_link($filename)) {
		return; // https://cwe.mitre.org/data/definitions/61.html
	}
	$fp = @fopen($filename, "c+"); // @ - may not be writable
	if (!$fp) {
		return;
	}
	@chmod($filename, 0660); // @ - may not be permitted
	if (!flock($fp, LOCK_EX)) {
		fclose($fp);
		return;
	}
	return $fp;
}

/** Write and unlock a file
* @param resource $fp
*/
function file_write_unlock($fp, string $data): void {
	rewind($fp);
	fwrite($fp, $data);
	ftruncate($fp, strlen($data));
	file_unlock($fp);
}

/** Unlock and close a file
* @param resource $fp
*/
function file_unlock($fp): void {
	flock($fp, LOCK_UN);
	fclose($fp);
}

/** Get first element of an array
* @param mixed[] $array
* @return mixed false if not found
*/
function first(array $array) {
	// reset(f()) triggers a notice
	return reset($array);
}

/** Read password from file adminer.key in temporary directory or create one
* @return string '' if the file can not be created
*/
function password_file(bool $create): string {
	$filename = get_temp_dir() . "/adminer.key";
	if (!$create && !file_exists($filename)) {
		return '';
	}
	$fp = file_open_lock($filename);
	if (!$fp) {
		return '';
	}
	$return = stream_get_contents($fp);
	if (!$return) {
		$return = rand_string();
		file_write_unlock($fp, $return);
	} else {
		file_unlock($fp);
	}
	return $return;
}

/** Get a random string
* @return string 32 hexadecimal characters
*/
function rand_string(): string {
	return (function_exists('random_bytes') ? bin2hex(random_bytes(16)) : md5(uniqid(strval(mt_rand()), true)));
}

/** Format value to use in select
* @param string|string[]|list<string[]> $val
* @param array{type: string, full_type?: string} $field
* @param ?numeric-string $text_length
* @param list<string> $patterns regular expressions to highlight
* @return string HTML
*/
function select_value($val, string $link, array $field, ?string $text_length, array $patterns = array()): string {
	if (is_array($val)) {
		$return = "";
		if (array_filter($val, 'is_array') == array_values($val)) { // list of arrays
			$keys = array();
			foreach ($val as $v) {
				$keys += array_fill_keys(array_keys($v), null);
			}
			foreach (array_keys($keys) as $k) {
				$return .= "<th>" . h($k);
			}
			foreach ($val as $v) {
				$return .= "<tr>";
				foreach (array_merge($keys, $v) as $v2) {
					$return .= "<td>" . select_value($v2, $link, $field, $text_length, $patterns);
				}
			}
		} else {
			foreach ($val as $k => $v) {
				$return .= "<tr>"
					. ($val != array_values($val) ? "<th>" . h($k) : "")
					. "<td>" . select_value($v, $link, $field, $text_length, $patterns)
				;
			}
		}
		return "<table>$return</table>";
	}
	if (!$link) {
		$link = adminer()->selectLink($val, $field);
	}
	if ($link === null) {
		if (is_mail($val)) {
			$link = "mailto:$val";
		}
		if (is_url($val)) {
			$link = $val; // IE 11 and all modern browsers hide referrer
		}
	}
	$val = driver()->value($val, $field);
	$return = adminer()->editVal($val, $field);
	if ($return !== null) {
		if (!is_utf8($return)) {
			$return = "\0"; // htmlspecialchars of binary data returns an empty string
		} elseif ($text_length != "" && is_shortable($field)) {
			// usage of LEFT() would reduce traffic but complicate query - expected average speedup: .001 s VS .01 s on local network
			$return = shorten_utf8($return, max(0, +$text_length), "", $patterns);
		} else {
			$return = highlight_matches($return, $patterns);
		}
	}
	return adminer()->selectVal($return, $link, $field, $val);
}

/** Check whether the field type is blob or equivalent
* @param array{type: string} $field
*/
function is_blob(array $field): bool {
	return preg_match('~blob|bytea|raw|file' . (JUSH == "mssql" ? '|binary|image' : '') . '~', $field["type"])
		&& !in_array($field["type"], idx(driver()->structuredTypes(), lang('User types'), array()));
}

/** Check whether the field is an identity column which the database doesn't allow to update
* @param Field $field
*/
function is_identity_always(array $field): bool {
	return $field["auto_increment"] && (JUSH == "mssql" || $field["default"] == "GENERATED ALWAYS AS IDENTITY");
}

/** Check whether the string is e-mail address */
function is_mail(?string $email): bool {
	$atom = '[-a-z0-9!#$%&\'*+/=?^_`{|}~]'; // characters of local-name
	$domain = '[a-z0-9]([-a-z0-9]{0,61}[a-z0-9])'; // one domain component
	$pattern = "$atom+(\\.$atom+)*@($domain?\\.)+$domain";
	return is_string($email) && preg_match("(^$pattern(,\\s*$pattern)*\$)i", $email);
}

/** Check whether the string is URL address */
function is_url(?string $string): bool {
	$domain = '[a-z0-9]([-a-z0-9]{0,61}[a-z0-9])'; // one domain component //! IDN
	return preg_match("~^((https?):)?//($domain?\\.)+$domain(:\\d+)?(/\\S*)?(\\?\\S*)?(#\\S*)?\$~iD", $string); //! restrict path, query and fragment characters
}

/** Check whether the string is an IPv6 address */
function is_ipv6(string $address): bool {
	$group = '[\da-f]{1,4}';
	$ipv4 = '\d{1,3}(\.\d{1,3}){3}'; // the last group can be written as IPv4
	// some too long compressed forms are accepted, the point is to reject an address which a client could split to a host and a port
	return preg_match("~^(($group:){7}$group|($group:){6}$ipv4|(($group:)*$group)?::(($group:)*($group|$ipv4))?)$~iD", $address);
}

/** Check if field should be shortened
* @param array{type: string} $field
*/
function is_shortable(array $field): bool {
	return !preg_match('~' . number_type() . '|date|time|year~', $field["type"]);
}

/** Get the host to be used in a URL, an IPv6 address is put in brackets */
function url_host(string $host): string {
	return (strpos($host, ":") !== false ? "[$host]" : $host);
}

/** Fill the missing parts of a server name
* @param array<string, ?string> $parts
* @return Server
*/
function server_parts(array $parts): array {
	return array(
		"scheme" => (string) $parts["scheme"],
		"host" => (string) $parts["host"],
		"port" => (string) $parts["port"],
		"socket" => (string) $parts["socket"],
		"path" => (string) $parts["path"],
	);
}

/** Split server into scheme, host, port, socket and path
* @return Server|null null for an invalid server
*/
function parse_server(string $server): ?array {
	if ($server == "") {
		return server_parts(array());
	}
	if ($server[0] == ":" && !is_ipv6($server)) { // :3307 | :/tmp/mysql.sock
		$rest = substr($server, 1);
		if (preg_match('~^\d+$~D', $rest)) {
			return server_parts(array("port" => $rest));
		}
		return (preg_match('~^/[-\w.:/]*$~D', $rest) ? server_parts(array("socket" => $rest)) : null); // the socket can contain : e.g. /cloudsql/project:region:instance
	}
	$scheme = "";
	if (preg_match('~^([-+.\w]+)://~', $server, $match)) {
		$scheme = strtolower($match[1]);
		$server = substr($server, strlen($match[0]));
	}
	if (preg_match('~^\[(.+)](:(\d+))?(/[-\w./]*)?$~D', $server, $match)) { // [IPv6]
		return (is_ipv6($match[1])
			? server_parts(array("scheme" => $scheme, "host" => $match[1], "port" => $match[3], "path" => $match[4]))
			: null
		);
	}
	if (is_ipv6($server)) { // ::1 | ssl://::1
		return server_parts(array("scheme" => $scheme, "host" => $server));
	}
	if (preg_match('~^(/[-\w./]*)(:(\d+))?$~D', $server, $match)) { // /tmp - PostgreSQL socket directory
		return server_parts(array("scheme" => $scheme, "host" => $match[1], "port" => $match[3]));
	}
	return (preg_match('~^([-\w.]*)(:(\d+))?(/[-\w./]*)?$~D', $server, $match) // host:port/path
		? server_parts(array("scheme" => $scheme, "host" => $match[1], "port" => $match[3], "path" => $match[4]))
		: null
	);
}

/** Get query to compute number of found rows
* @param list<string> $where
* @param list<string> $group
*/
function count_rows(string $table, array $where, bool $is_group, array $group): string {
	$query = " FROM " . table($table) . ($where ? " WHERE " . implode(" AND ", $where) : "");
	return ($is_group && (JUSH == "sql" || count($group) == 1)
		? "SELECT COUNT(DISTINCT " . implode(", ", $group) . ")$query"
		: "SELECT COUNT(*)" . ($is_group ? " FROM (SELECT 1$query GROUP BY " . implode(", ", $group) . ") x" : $query)
	);
}

/** Run query with the execution time limited by the driver if it supports it
* @return string[]
*/
function slow_query(string $query): array {
	$slow_query = driver()->slowQuery($query, adminer()->queryTimeout());
	ob_flush();
	flush();
	return @get_key_vals(($slow_query ?: $query), null, false); // @ - may time out
}

/** Generate BREACH resistant CSRF token */
function get_token(): string {
	$rand = rand_string();
	return bin2hex($rand ^ "$_SESSION[token]") . ":$rand"; // string ^ null or int is a TypeError, verify_token() rejects such tokens
}

/** Verify if supplied CSRF token is valid */
function verify_token(): bool {
	list($token, $rand) = explode(":", $_POST["token"]);
	$secret = $_SESSION["token"]; // not set before login, an integer in sessions from Adminer 6.3.0 and older
	// string ^ string is as long as the shorter operand, a short $rand would compare only a part of the secret
	return is_string($secret) && strlen($rand) == strlen($secret) && bin2hex($rand ^ $secret) === $token && in_array($_SERVER["HTTP_SEC_FETCH_SITE"], array("", "same-origin"));
}
