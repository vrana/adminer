<?php
namespace Adminer;

SqlDriver::$drivers = array("server" => "MySQL / MariaDB") + SqlDriver::$drivers;

if (!defined('Adminer\DRIVER')) {
	define('Adminer\DRIVER', "server"); // server - backwards compatibility

	// MySQLi supports everything, MySQL doesn't support multiple result sets, PDO_MySQL doesn't support orgtable
	if (extension_loaded("mysqli") && $_GET["ext"] != "pdo") {
		class Db extends \mysqli {
			/** @var ?Db */ static $instance;
			public $extension = "MySQLi", $flavor = '';

			function __construct() {
				parent::init();
			}

			function attach(array $server, string $username, #[\SensitiveParameter] string $password): string {
				mysqli_report(MYSQLI_REPORT_OFF); // stays between requests, required since PHP 8.1
				$port = $server["port"];
				$empty = ("$server[host]$port$server[socket]" == ""); // use the settings from php.ini
				$ssl = adminer()->connectSsl();
				$use_ssl = ($ssl && ($ssl['key'] || $ssl['cert'] || $ssl['ca'] || isset($ssl['verify']))); // the array can hold options for other drivers only
				if ($use_ssl) {
					$this->ssl_set($ssl['key'], $ssl['cert'], $ssl['ca'], '', '');
				}
				$return = @$this->real_connect(
					(!$empty ? $server["host"] : ini_get("mysqli.default_host")),
					(!$empty || $username != "" ? $username : ini_get("mysqli.default_user")),
					(!$empty || $username . $password != "" ? $password : ini_get("mysqli.default_pw")),
					null,
					($port != "" ? intval($port) : ini_get("mysqli.default_port")),
					($port != "" ? null : $server["socket"]),
					($use_ssl ? ($ssl['verify'] !== false ? MYSQLI_CLIENT_SSL : 64) : 0) // 64 - MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT available since PHP 5.6.16
				);
				$this->options(MYSQLI_OPT_LOCAL_INFILE, 0);
				return ($return ? '' : $this->error);
			}

			function set_charset($charset) {
				if ($this->send_charset($charset)) {
					return true;
				}
				// the client library may not support utf8mb4
				$this->send_charset('utf8');
				return $this->query("SET NAMES $charset");
			}

			/** Set the client character set by the API which sends SET NAMES */
			private function send_charset(string $charset): bool {
				return adminer()->executeQuery("SET NAMES $charset", function () use ($charset) {
					return parent::set_charset($charset);
				});
			}

			function select_db($database) {
				// the API sends COM_INIT_DB
				return adminer()->executeQuery("USE " . idf_escape($database), function () use ($database) {
					return parent::select_db($database);
				});
			}

			function query($query, int $result_mode = MYSQLI_STORE_RESULT) {
				// Adminer passes bool $unbuffered, true is MYSQLI_USE_RESULT
				return adminer()->executeQuery($query, function () use ($query, $result_mode) {
					return parent::query($query, $result_mode);
				});
			}

			function multi_query($query) {
				return adminer()->executeQuery($query, function () use ($query) {
					return parent::multi_query($query);
				});
			}

			function next_result() {
				// more_results() - triggers E_STRICT on PHP < 7.4 otherwise; errno - report the error in the next iteration and stop there
				return self::more_results() && (parent::next_result() || $this->errno);
			}

			function quote(string $string): string {
				return "'" . $this->escape_string($string) . "'";
			}

			function inTransaction(): bool {
				return false; // MySQLi exposes no API for it and this class can't extend SqlDb to inherit the default
			}

			function begin(): bool {
				return (method_exists($this, 'begin_transaction') // available since PHP 5.5
					? adminer()->executeQuery("BEGIN", function () {
						return $this->begin_transaction();
					})
					: !!$this->query("BEGIN")
				);
			}

			function commit($flags = 0, $name = null) {
				// the parameters are ignored, MySQLi accepts them only since PHP 5.5
				return adminer()->executeQuery("COMMIT", function () {
					return parent::commit();
				});
			}

			function rollback($flags = 0, $name = null) {
				return adminer()->executeQuery("ROLLBACK", function () {
					return parent::rollback();
				});
			}
		}

	} elseif (extension_loaded("mysql") && !((ini_bool("sql.safe_mode") || ini_bool("mysql.allow_local_infile")) && extension_loaded("pdo_mysql"))) {
		class Db extends SqlDb {
			/** @var resource */ private $link;

			function attach(array $server, string $username, #[\SensitiveParameter] string $password): string {
				if (ini_bool("mysql.allow_local_infile")) {
					return lang('Disable %s or enable the %s or %s extension.', "'mysql.allow_local_infile'", "MySQLi", "PDO_MySQL");
				}
				$port = "$server[port]$server[socket]";
				$name = $server["host"] . ($port != "" ? ":$port" : ""); // host:port | host:/tmp/mysql.sock
				$this->link = @mysql_connect(
					($name != "" ? $name : ini_get("mysql.default_host")),
					($name . $username != "" ? $username : ini_get("mysql.default_user")),
					($name . $username . $password != "" ? $password : ini_get("mysql.default_password")),
					true,
					131072 // CLIENT_MULTI_RESULTS for CALL
				);
				if (!$this->link) {
					return mysql_error();
				}
				$this->server_info = mysql_get_server_info($this->link);
				return '';
			}

			/** Set the client character set */
			function set_charset(string $charset): bool {
				return $this->send_charset($charset) || $this->send_charset('utf8'); // the client library may not support utf8mb4
			}

			/** Set the client character set by the API which sends SET NAMES */
			private function send_charset(string $charset): bool {
				return adminer()->executeQuery("SET NAMES $charset", function () use ($charset) {
					return mysql_set_charset($charset, $this->link);
				});
			}

			function quote(string $string): string {
				return "'" . mysql_real_escape_string($string, $this->link) . "'";
			}

			function select_db(string $database) {
				// the API sends COM_INIT_DB
				return adminer()->executeQuery("USE " . idf_escape($database), function () use ($database) {
					return mysql_select_db($database, $this->link);
				});
			}

			function query(string $query, bool $unbuffered = false) {
				$result = adminer()->executeQuery($query, function () use ($query, $unbuffered) {
					return @($unbuffered ? mysql_unbuffered_query($query, $this->link) : mysql_query($query, $this->link)); // @ - mute mysql.trace_mode
				});
				$this->error = "";
				if (!$result) {
					$this->errno = mysql_errno($this->link);
					$this->error = mysql_error($this->link);
					return false;
				}
				if ($result === true) {
					$this->affected_rows = mysql_affected_rows($this->link);
					$this->info = mysql_info($this->link);
					return true;
				}
				return new Result($result);
			}
		}

		class Result {
			public $num_rows; // number of rows in the result
			/** @var resource */ private $result;
			private int $offset = 0;

			/** @param resource $result */
			function __construct($result) {
				$this->result = $result;
				$this->num_rows = mysql_num_rows($result);
			}

			/** Fetch next row as associative array
			* @return array<?string>|false
			*/
			function fetch_assoc() {
				return mysql_fetch_assoc($this->result);
			}

			/** Fetch next row as numbered array
			* @return list<?string>|false
			*/
			function fetch_row() {
				return mysql_fetch_row($this->result);
			}

			/** Fetch next field
			* @return ResultField native_type is the type name used by the database
			*/
			function fetch_field(): \stdClass {
				$return = mysql_fetch_field($this->result, $this->offset++); // offset required under certain conditions
				$return->orgtable = $return->table;
				$return->native_type = idx(array("string" => "varchar", "real" => "double"), $return->type, $return->type); // the other names match the MySQL types
				return $return;
			}
		}

	} elseif (extension_loaded("pdo_mysql")) {
		class Db extends PdoDb {
			public $extension = "PDO_MySQL";

			function attach(array $server, string $username, #[\SensitiveParameter] string $password): string {
				$options = array(\PDO::MYSQL_ATTR_LOCAL_INFILE => false);
				if (isset($_GET["select"])) { // we don't have SqlDb::$untrusted here yet
					$options[1012] = false; // 1012 - PDO::MYSQL_ATTR_MULTI_STATEMENTS available since PHP 5.5.21, can be set only when connecting
				}
				$ssl = adminer()->connectSsl();
				if ($ssl) {
					if ($ssl['key']) {
						$options[\PDO::MYSQL_ATTR_SSL_KEY] = $ssl['key'];
					}
					if ($ssl['cert']) {
						$options[\PDO::MYSQL_ATTR_SSL_CERT] = $ssl['cert'];
					}
					if ($ssl['ca']) {
						$options[\PDO::MYSQL_ATTR_SSL_CA] = $ssl['ca'];
					}
					if (isset($ssl['verify'])) {
						$options[\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = $ssl['verify'];
					}
				}
				$host = $server["host"];
				$port = $server["port"];
				$socket = $server["socket"];
				return $this->dsn(
					"mysql:charset=utf8" . ($host != "" ? ";host=$host" : '') . ($port != "" ? ";port=$port" : ($socket != "" ? ";unix_socket=$socket" : "")),
					$username,
					$password,
					$options
				);
			}

			function set_charset($charset) {
				return $this->query("SET NAMES $charset"); // the DSN sets utf8 accepted by any server, utf8mb4 needs MySQL 5.5.3
			}

			function select_db(string $database) {
				// database selection is separated from the connection so dbname in DSN can't be used
				return $this->query("USE " . idf_escape($database));
			}

			function query(string $query, bool $unbuffered = false) {
				$this->pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, !$unbuffered);
				return parent::query($query, $unbuffered);
			}
		}

	}



	class Driver extends SqlDriver {
		static $extensions = array("MySQLi", "MySQL", "PDO_MySQL");
		static $jush = "sql"; // JUSH identifier

		static $serverSocket = true;

		public $unsigned = array("unsigned", "zerofill", "unsigned zerofill");
		public $functions = array("char_length", "date", "from_unixtime", "lower", "round", "floor", "ceil", "sec_to_time", "time_to_sec", "upper");
		public $grouping = array("avg", "count", "count distinct", "group_concat", "max", "min", "sum");
		public $partitionBy = array("HASH", "LINEAR HASH", "KEY", "LINEAR KEY", "RANGE", "LIST");

		function operators(?array $tableStatus): array {
			return array("=", "<", ">", "<=", ">=", "!=", "&", "LIKE", "LIKE %%", "REGEXP", "IN", "BETWEEN", "FIND_IN_SET", "IS NULL", "NOT LIKE", "NOT REGEXP", "NOT IN", "IS NOT NULL", "SQL");
		}

		static function connect(string $server, string $username, #[\SensitiveParameter] string $password) {
			$connection = parent::connect($server, $username, $password);
			if (is_string($connection)) {
				// windows-1252 - the same as MySQL latin1
				if (function_exists('iconv') && !is_utf8($connection) && strlen($s = iconv("windows-1252", "utf-8//IGNORE", $connection)) > strlen($connection)) {
					$connection = $s;
				}
				return $connection;
			}
			$connection->set_charset(charset($connection));
			$connection->query("SET sql_quote_show_create = 1, autocommit = 1");
			$connection->flavor = (preg_match('~MariaDB~', $connection->server_info) ? 'maria' : 'mysql');
			add_driver(DRIVER, ($connection->flavor == 'maria' ? "MariaDB" : "MySQL"));
			return $connection;
		}

		function __construct(Db $connection) {
			parent::__construct($connection);
			$this->types = array(
				lang('Numbers') => array("tinyint" => 3, "smallint" => 5, "mediumint" => 8, "int" => 10, "bigint" => 20, "decimal" => 66, "float" => 12, "double" => 21),
				lang('Date and time') => array("date" => 10, "datetime" => 19, "timestamp" => 19, "time" => 10, "year" => 4),
				lang('Strings') => array("char" => 255, "varchar" => 65535, "tinytext" => 255, "text" => 65535, "mediumtext" => 16777215, "longtext" => 4294967295),
				lang('Lists') => array("enum" => 65535, "set" => 64),
				lang('Binary') => array("bit" => 20, "binary" => 255, "varbinary" => 65535, "tinyblob" => 255, "blob" => 65535, "mediumblob" => 16777215, "longblob" => 4294967295),
				lang('Geometry') => array("geometry" => 0, "point" => 0, "linestring" => 0, "polygon" => 0, "multipoint" => 0, "multilinestring" => 0, "multipolygon" => 0, "geometrycollection" => 0),
			);
			$this->insertFunctions = array(
				"char" => "md5/sha1/password/encrypt/uuid",
				"binary" => "md5/sha1",
				"date|time" => "now",
			);
			$this->editFunctions = array(
				number_type() => "+/-",
				"date" => "+ interval/- interval",
				"time" => "addtime/subtime",
				"char|text" => "concat",
			);
			if (min_version('5.7.8', 10.2, $connection)) {
				$this->types[lang('Strings')]["json"] = 4294967295;
			}
			if (min_version('', 10.7, $connection)) {
				$this->types[lang('Strings')]["uuid"] = 128;
				$this->insertFunctions['uuid'] = 'uuid';
			}
			if (min_version('', 10.5, $connection)) {
				$this->types[lang('Network')]["inet6"] = 39;
				if (min_version('', '10.10', $connection)) {
					$this->types[lang('Network')]["inet4"] = 15;
				}
			}
			if (min_version(9, 11.7, $connection)) {
				$this->types[lang('Numbers')]["vector"] = 16383;
			}
			if (min_version(5.7, 10.2, $connection)) {
				$this->generated = array("STORED", "VIRTUAL");
			}
		}

		function unconvertFunction(array $field) {
			return (preg_match("~binary~", $field["type"]) ? "<code class='jush-sql'>UNHEX</code>"
				: ($field["type"] == "bit" ? doc_link(array('sql' => 'bit-value-literals.html'), "<code>b''</code>")
				: ($field["type"] == "vector" ? "<code class='jush-sql'>" . ($this->conn->flavor == 'maria' ? "VEC_FromText" : "STRING_TO_VECTOR") . "</code>"
				: (preg_match("~geom|point|linestring|polygon~", $field["type"]) ? "<code class='jush-sql' title='SRID=4326;POINT(1 2)'>" . (min_version(8) ? "ST_" : "") . "GeomFromText</code>"
				: ""))));
		}

		function insert(string $table, array $set) {
			return ($set ? parent::insert($table, $set) : queries("INSERT INTO " . table($table) . " ()\nVALUES ()"));
		}

		function insertUpdate(string $table, array $rows, array $primary) {
			$columns = array_keys(reset($rows));
			$prefix = "INSERT INTO " . table($table) . " (" . implode(", ", $columns) . ") VALUES\n";
			$values = array();
			foreach ($columns as $key) {
				$values[$key] = "$key = VALUES($key)";
			}
			$suffix = "\nON DUPLICATE KEY UPDATE " . implode(", ", $values);
			$values = array();
			$length = 0;
			foreach ($rows as $set) {
				$value = "(" . implode(", ", $set) . ")";
				if ($values && (strlen($prefix) + $length + strlen($value) + strlen($suffix) > 1e6)) { // 1e6 - default max_allowed_packet
					if (!queries($prefix . implode(",\n", $values) . $suffix)) {
						return false;
					}
					$values = array();
					$length = 0;
				}
				$values[] = $value;
				$length += strlen($value) + 2; // 2 - strlen(",\n")
			}
			return queries($prefix . implode(",\n", $values) . $suffix);
		}

		function slowQuery(string $query, int $timeout) {
			if (min_version('5.7.8', '10.1.2')) {
				if ($this->conn->flavor == 'maria') {
					return "SET STATEMENT max_statement_time=$timeout FOR $query";
				} elseif (preg_match('~^(SELECT\b)(.+)~is', $query, $match)) {
					return "$match[1] /*+ MAX_EXECUTION_TIME(" . ($timeout * 1000) . ") */ $match[2]";
				}
			}
		}

		/** Convert column to the value displayed in select
		* @param string $idf escaped column name
		* @param Field $field
		* @return string empty if the value is displayed as it is stored
		*/
		function convertColumn(string $idf, array $field): string {
			if (preg_match("~binary~", $field["type"])) {
				return "HEX($idf)";
			}
			if ($field["type"] == "bit") {
				return "BIN($idf + 0)"; // + 0 is required outside MySQLnd
			}
			if ($field["type"] == "vector") {
				return ($this->conn->flavor == 'maria' ? "VEC_ToText" : "VECTOR_TO_STRING") . "($idf)";
			}
			if (preg_match("~geom|point|linestring|polygon~", $field["type"])) {
				$prefix = (min_version(8) ? "ST_" : "");
				$srid = $prefix . "SRID($idf)";
				return "CONCAT(IF($srid, CONCAT('SRID=', $srid, ';'), ''), $prefix" . "AsWKT($idf))"; // EWKT, WKT doesn't contain SRID
			}
			return "";
		}

		function convertSearch(string $idf, array $val, array $field): string {
			// the searched value is compared with the value displayed in select
			return ($this->convertColumn($idf, $field)
				?: (preg_match('~' . text_type() . '~', $field["type"]) && !preg_match("~^utf8~", $field["collation"]) && preg_match('~[\x80-\xFF]~', $val['val'])
					? "CONVERT($idf USING " . charset($this->conn) . ")"
					: $idf
				)
			);
		}

		function typeName(\stdClass $field): string {
			$name = parent::typeName($field);
			if ($name != "") {
				// PDO_MySQL reports the internal names in upper case, it can't tell text from blob, varchar from varbinary and char from binary
				$types = array(
					"TINY" => "tinyint", "SHORT" => "smallint", "LONG" => "int", "INT24" => "mediumint", "LONGLONG" => "bigint",
					"NEWDECIMAL" => "decimal", "VAR_STRING" => "varchar", "STRING" => "char",
				);
				return idx($types, $name, strtolower($name));
			}
			// MySQLi reports the numbers used in the protocol, https://dev.mysql.com/doc/dev/mysql-server/latest/field__types_8h.html
			$types = array(
				"decimal", "tinyint", "smallint", "int", "float", "double",
				7 => "timestamp", "bigint", "mediumint", "date", "time", "datetime", "year",
				15 => "varchar", "bit",
				242 => "vector",
				245 => "json", "decimal", "enum", "set", "tinytext", "mediumtext", "longtext", "text", "varchar", "char", "geometry",
			);
			$return = idx($types, $field->type, "");
			return ($field->charsetnr == 63 // 63 - binary
				? str_replace(array("text", "varchar", "char"), array("blob", "varbinary", "binary"), $return)
				: $return
			);
		}

		function quoteBinary(string $s): string {
			return "X" . q(bin2hex($s));
		}

		function md5(string $column, array $field) {
			if (is_blob($field) || preg_match('~' . text_type() . '~', $field["type"])) {
				// PHP hashes the value in the connection charset
				return "MD5(" . (is_blob($field) || preg_match("~^utf8~", $field["collation"]) ? $column : "CONVERT($column USING " . charset($this->conn) . ")") . ")";
			}
		}

		function warnings() {
			$result = $this->conn->query("SHOW WARNINGS");
			if ($result && $result->num_rows) {
				ob_start();
				print_select_result($result); // print_select_result() usually needs to print a big table progressively
				return ob_get_clean();
			}
		}

		function errorLine(string $query): int {
			return (preg_match('~ at line (\d+)$~', $this->conn->error, $match) ? (int) $match[1] : 0); // syntax errors end by "near '...' at line 1"
		}

		function tableHelp(string $name, bool $is_view = false) {
			$maria = ($this->conn->flavor == 'maria');
			if (information_schema(DB)) {
				return strtolower(str_replace("_", "-", DB) . "-" . ($maria ? "$name-table/" : str_replace("_", "-", $name) . "-table.html"));
			}
			if (DB == "sys") {
				// x$ views are documented together with the view they are based on
				return ($maria ? "sys-schema/" : strtolower("sys-" . str_replace("_", "-", preg_replace('~^x\$~', '', $name)) . ".html")); //! MariaDB documents each view but the URL is not derivable
			}
			if (DB == "mysql") {
				return ($maria ? "mysql$name-table/" : "system-schema.html"); //! more precise link
			}
		}

		function partitionsInfo(string $table): array {
			$from = "FROM information_schema.PARTITIONS WHERE TABLE_SCHEMA = " . q(DB) . " AND TABLE_NAME = " . q($table);
			$result = $this->conn->query("SELECT PARTITION_METHOD, PARTITION_EXPRESSION, PARTITION_ORDINAL_POSITION $from ORDER BY PARTITION_ORDINAL_POSITION DESC LIMIT 1");
			$row = ($result ? $result->fetch_row() : null);
			if (!$row) { // the table doesn't exist
				return array();
			}
			$return = array();
			list($return["partition_by"], $return["partition"], $return["partitions"]) = $row;
			$partitions = get_key_vals("SELECT PARTITION_NAME, PARTITION_DESCRIPTION $from AND PARTITION_NAME != '' ORDER BY PARTITION_ORDINAL_POSITION");
			$return["partition_names"] = array_keys($partitions);
			$return["partition_values"] = array_values($partitions);
			return $return;
		}

		/** @return string[] */
		function checkConstraints(string $table): array {
			$return = parent::checkConstraints($table);
			return ($this->conn->flavor == 'maria' ? $return : array_map('stripslashes', $return)); // MySQL escapes the clause in information_schema once more than SHOW CREATE TABLE, MariaDB doesn't
		}

		function hasCStyleEscapes(): bool {
			static $c_style;
			if ($c_style === null) {
				$sql_mode = get_val("SHOW VARIABLES LIKE 'sql_mode'", 1, $this->conn);
				$c_style = (strpos($sql_mode, 'NO_BACKSLASH_ESCAPES') === false);
			}
			return $c_style;
		}

		function hasEstimatedRows(): bool {
			return true; // InnoDB
		}

		function isSystem(string $db, string $schema = ""): bool {
			return information_schema($db, $schema) || in_array($db, array("mysql", "sys"));
		}

		function lineComment(): string {
			return "#|-- "; // MySQL requires a space after --
		}

		function blockComment(): string {
			// the server executes the content of /*! */, only MariaDB of /*M! */; \z - the rest can be in the next chunk of the file
			return '/\*(?!' . ($this->conn->flavor == 'maria' ? 'M?' : '') . '(?:!|\z))';
		}

		function quoteStart(): string {
			return "`|" . parent::quoteStart();
		}

		function quoteEnd(string $start): string {
			return ($start == '`' ? '`' : parent::quoteEnd($start)); // \ is an ordinary character in ``
		}

		function engines(): array {
			$return = array();
			foreach (get_rows("SHOW ENGINES") as $row) {
				if (preg_match("~YES|DEFAULT~", $row["Support"])) {
					$return[] = $row["Engine"];
				}
			}
			return $return;
		}

		function indexAlgorithms(array $tableStatus): array {
			return (preg_match('~^(MEMORY|NDB)$~', $tableStatus["Engine"]) ? array("HASH", "BTREE") : array());
		}
	}



	/** Escape database identifier */
	function idf_escape(string $idf): string {
		return "`" . str_replace("`", "``", $idf) . "`";
	}

	/** Get escaped table name */
	function table(string $idf): string {
		return idf_escape($idf);
	}

	/** Get list of databases, cached if getting it is slow
	* @return list<string>
	*/
	function get_databases(bool $flush): array {
		$return = get_session("dbs");
		if ($return === null) {
			$query = "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA ORDER BY SCHEMA_NAME"; // SHOW DATABASES can be disabled by skip_show_database
			$start = microtime(true);
			$return = ($flush ? slow_query($query) : get_vals($query));
			if (microtime(true) - $start > 0.1) { // cache only a slow list, otherwise it would just get stale
				restart_session();
				set_session("dbs", $return);
				stop_session();
			}
		}
		return $return;
	}

	/** Formulate SQL query with limit
	* @param string $query everything after SELECT
	* @param string $where including WHERE
	*/
	function limit(string $query, string $where, int $limit, int $offset = 0, string $separator = " "): string {
		return " $query$where" . ($limit ? $separator . "LIMIT $limit" . ($offset ? " OFFSET $offset" : "") : "");
	}

	/** Formulate SQL modification query with limit 1
	* @param string $query everything after UPDATE or DELETE
	*/
	function limit1(string $table, string $query, string $where, string $separator = "\n"): string {
		return limit($query, $where, 1, 0, $separator);
	}

	/** Get database collation
	* @param string[][] $collations result of collations()
	*/
	function db_collation(string $db, array $collations): ?string {
		static $return; // the database list asks for each database
		if ($return === null) {
			$return = get_key_vals("SELECT SCHEMA_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA");
		}
		return $return[$db];
	}

	/** Get logged user */
	function logged_user(): string {
		return get_val("SELECT CURRENT_USER()"); // the account matched by the connection, it is used in DEFINER if the clause is omitted
	}

	/** Get tables list
	* @return string[] [$name => $type]
	*/
	function tables_list(): array {
		return get_key_vals("SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME");
	}

	/** Count tables in all databases
	* @param list<string> $databases
	* @return int[] [$db => $tables]
	*/
	function count_tables(array $databases): array {
		$return = array();
		foreach ($databases as $db) {
			$return[$db] = count(get_vals("SHOW TABLES IN " . idf_escape($db)));
		}
		return $return;
	}

	/** Get table status
	* @param bool $fast return only "Name", "Engine" and "Comment" fields
	* @return array<string, TableStatus>
	*/
	function table_status(string $name = "", bool $fast = false): array {
		$return = array();
		$query = "SELECT ENGINE AS Engine, TABLE_NAME AS Name, TABLE_COMMENT AS Comment FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() "
			. ($name != "" ? "AND TABLE_NAME = " . q($name) : "ORDER BY Name");
		// the servers return an error instead of the Comment of a table which cannot be opened, MySQL repeats it also in all the following tables
		$schema = array();
		foreach (($fast ? array() : get_rows($query)) as $row) {
			$schema[$row["Name"]] = $row;
		}
		$previous = null;
		foreach (get_rows($fast ? $query : "SHOW TABLE STATUS" . ($name != "" ? " LIKE " . q(addcslashes($name, "%_\\")) : "")) as $row) {
			$original = idx($schema, $row["Name"]);
			if ($original) {
				if ($row["Comment"] !== $original["Comment"] && $row["Comment"] !== $previous) { // an error instead of the comment, the following tables only repeat it
					$row["Error"] = $row["Comment"];
				}
				$previous = $row["Comment"];
				$row["Comment"] = $original["Comment"];
				$row["Engine"] = $original["Engine"]; // MariaDB returns NULL for a table which cannot be opened, unlike information_schema
			}
			if ($row["Engine"] == "InnoDB") {
				// ignore internal comment, unnecessary since MySQL 5.1.21
				$row["Comment"] = preg_replace('~(?:(.+); )?InnoDB free: .*~', '\1', $row["Comment"]);
			}
			if (!isset($row["Engine"])) {
				$row["Comment"] = "";
			}
			if ($name != "") {
				// MariaDB: Table name is returned as lowercase on macOS, so we fix it here.
				$row["Name"] = $name;
			}
			$return[$row["Name"]] = $row;
		}
		return $return;
	}

	/** Find out whether the identifier is view
	* @param TableStatus $table_status
	*/
	function is_view(array $table_status): bool {
		return $table_status["Engine"] === null;
	}

	/** Check if table supports foreign keys
	* @param TableStatus $table_status
	*/
	function fk_support(array $table_status): bool {
		return preg_match('~InnoDB|IBMDB2I' . (min_version(5.6) ? '|NDB' : '') . '~i', $table_status["Engine"]);
	}

	/** Parse type declaration
	* @return array{string, string, string} [type, length, unsigned]
	*/
	function parse_type(string $full_type): array {
		preg_match('~^([^( ]+)(?:\((.+)\))?( unsigned)?( zerofill)?$~', $full_type, $match);
		return array($match[1], $match[2], ltrim($match[3] . $match[4]));
	}

	/** Get information about fields
	* @return Field[]
	*/
	function fields(string $table): array {
		$maria = (connection()->flavor == 'maria');
		$return = array();
		foreach (get_rows("SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . q($table) . " ORDER BY ORDINAL_POSITION") as $row) {
			$field = $row["COLUMN_NAME"];
			$type = $row["COLUMN_TYPE"];
			$generation = $row["GENERATION_EXPRESSION"];
			$extra = $row["EXTRA"];
			// https://mariadb.com/kb/en/library/show-columns/, https://github.com/vrana/adminer/pull/359#pullrequestreview-276677186
			preg_match('~^(VIRTUAL|PERSISTENT|STORED)~', $extra, $generated);
			list($type_name, $length, $unsigned) = parse_type($type);
			$default = $row["COLUMN_DEFAULT"];
			$default_sql = false;
			if ($default != "") {
				$quoted = $maria;
				if ($maria) {
					$default_sql = !preg_match("~^('(?:[^'\\\\]|\\\\.|'')*'|NULL|[-+]?[\\d.]+)$~s", $default); // MariaDB quotes strings
				} elseif (preg_match('~text|json~', $type_name) || preg_match('~\bDEFAULT_GENERATED\b~', $extra)) {
					// default value a'b of text column is stored as _utf8mb4\'a\\\'b\' in MySQL, other expressions escape the quotes too
					$default = stripslashes($default);
					$quoted = preg_match("~^(_\\w+)?('(?:[^'\\\\]|\\\\.|'')*')$~s", $default, $match);
					if ($quoted) {
						$default = $match[2];
					} else {
						$default_sql = true;
					}
				} elseif (preg_match("~^[bx]'[\\da-f]*'$~i", $default)) {
					$default_sql = true; // a bit or hex literal can't be quoted
				}
				if ($quoted) {
					$default = ($default == "NULL" ? null : (preg_match("~^'.*'$~s", $default) ? stripslashes(idf_unescape($default)) : $default));
				}
				if (preg_match('~binary~', $type_name) && preg_match("~^(?:0x(\\w*)|x'(\\w*)')$~", $default, $match)) {
					$default = pack("H*", $match[1] . idx($match, 2)); // MySQL reports 0x6162, MariaDB x'6162'
					$default_sql = false;
				}
			}
			$return[$field] = array(
				"field" => $field,
				"full_type" => $type,
				"type" => $type_name,
				"length" => $length,
				"unsigned" => $unsigned,
				"default" => ($generated
					? ($maria ? $generation : stripslashes($generation))
					: $default
				),
				"default_sql" => (!$generated && $default_sql),
				"null" => ($row["IS_NULLABLE"] == "YES"),
				"auto_increment" => ($extra == "auto_increment"),
				// MariaDB reports current_timestamp(), the precision is the length
				"on_update" => (preg_match('~\bon update current_timestamp\b~i', $extra) ? "CURRENT_TIMESTAMP" : ""), //! available since MySQL 5.1.23
				"collation" => $row["COLLATION_NAME"],
				"privileges" => array_flip(explode(",", "$row[PRIVILEGES],where,order")),
				"comment" => $row["COLUMN_COMMENT"],
				"primary" => ($row["COLUMN_KEY"] == "PRI"),
				"generated" => ($generated[1] == "PERSISTENT" ? "STORED" : $generated[1]),
				"srid" => $row["SRS_ID"], // MySQL 8
			);
		}
		return $return;
	}

	/** Get table indexes
	* @return Index[]
	*/
	function indexes(string $table, ?Db $connection2 = null): array {
		$return = array();
		foreach (get_rows("SHOW INDEX FROM " . table($table), $connection2) as $row) {
			$name = $row["Key_name"];
			$return[$name]["type"] = ($name == "PRIMARY" ? "PRIMARY"
				: ($row["Index_type"] == "FULLTEXT" ? "FULLTEXT"
				: ($row["Non_unique"] ? (preg_match('~^(SPATIAL|VECTOR)$~', $row["Index_type"]) ? $row["Index_type"] : "INDEX")
				: "UNIQUE")));
			$return[$name]["columns"][] = $row["Column_name"];
			$return[$name]["lengths"][] = ($row["Index_type"] == "SPATIAL" ? null : $row["Sub_part"]);
			$return[$name]["descs"][] = null;
			$return[$name]["algorithm"] = $row["Index_type"];
		}
		return $return;
	}

	/** Get foreign keys in table
	* @return ForeignKey[]
	*/
	function foreign_keys(string $table): array {
		static $pattern = '(?:`(?:[^`]|``)+`|"(?:[^"]|"")+")';
		$return = array();
		$create_table = get_val("SHOW CREATE TABLE " . table($table), 1);
		if ($create_table) {
			preg_match_all(
				"~CONSTRAINT ($pattern) FOREIGN KEY ?\\(((?:$pattern,? ?)+)\\) REFERENCES ($pattern)(?:\\.($pattern))? \\(((?:$pattern,? ?)+)\\)(?: ON DELETE ("
					. driver()->onActions . "))?(?: ON UPDATE (" . driver()->onActions . "))?~",
				$create_table,
				$matches,
				PREG_SET_ORDER
			);
			foreach ($matches as $match) {
				preg_match_all("~$pattern~", $match[2], $source);
				preg_match_all("~$pattern~", $match[5], $target);
				$return[idf_unescape($match[1])] = array(
					"db" => idf_unescape($match[4] != "" ? $match[3] : $match[4]),
					"table" => idf_unescape($match[4] != "" ? $match[4] : $match[3]),
					"source" => array_map('Adminer\idf_unescape', $source[0]),
					"target" => array_map('Adminer\idf_unescape', $target[0]),
					"on_delete" => ($match[6] ?: "RESTRICT"),
					"on_update" => ($match[7] ?: "RESTRICT"),
				);
			}
		}
		return $return;
	}

	/** Get view SELECT
	* @return array{select:string}
	*/
	function view(string $name): array {
		return array("select" => preg_replace('~^(?:[^`]|`[^`]*`)*\s+AS\s+~isU', '', get_val("SHOW CREATE VIEW " . table($name), 1)));
	}

	/** Get sorted grouped list of collations
	* @return string[][]
	*/
	function collations(): array {
		$return = array();
		foreach (get_rows("SHOW COLLATION") as $row) {
			$return[$row["Charset"]][] = $row["Collation"];
		}
		ksort($return);
		foreach ($return as $key => $val) {
			sort($return[$key]);
		}
		return $return;
	}

	/** Find out if the database or schema is a read-only system catalog */
	function information_schema(string $db, string $schema = ""): bool {
		return ($db == "information_schema")
			|| (min_version(5.5) && $db == "performance_schema");
	}

	/** Get escaped error message */
	function error(): string {
		return h(preg_replace('~^You have an error.*syntax to use~U', "Syntax error", connection()->error));
	}

	/** Create database
	* @return Result
	*/
	function create_database(string $db, string $collation) {
		return queries("CREATE DATABASE " . idf_escape($db) . ($collation ? " COLLATE " . q($collation) : ""));
	}

	/** Drop databases
	* @param list<string> $databases
	*/
	function drop_databases(array $databases): bool {
		$return = apply_queries("DROP DATABASE", $databases, 'Adminer\idf_escape');
		restart_session();
		set_session("dbs", null);
		return $return;
	}

	/** Rename database from DB
	* @param string $name new name
	*/
	function rename_database(string $name, string $collation): bool {
		$return = false;
		if (create_database($name, $collation)) {
			$tables = array();
			$views = array();
			foreach (tables_list() as $table => $type) {
				if ($type == 'VIEW') {
					$views[] = $table;
				} else {
					$tables[] = $table;
				}
			}
			$return = (!$tables && !$views) || move_tables($tables, $views, $name);
			drop_databases($return ? array(DB) : array());
		}
		return $return;
	}

	/** Generate modifier for auto increment column */
	function auto_increment(): string {
		$auto_increment_index = " PRIMARY KEY";
		// don't overwrite primary key by auto_increment
		if ($_GET["create"] != "" && $_POST["auto_increment_col"]) {
			foreach (indexes($_GET["create"]) as $index) {
				if (in_array($_POST["fields"][$_POST["auto_increment_col"]]["orig"], $index["columns"], true)) {
					$auto_increment_index = "";
					break;
				}
				if ($index["type"] == "PRIMARY") {
					$auto_increment_index = " UNIQUE";
				}
			}
		}
		return " AUTO_INCREMENT$auto_increment_index";
	}

	/** Run commands to create or alter table
	* @param string $table "" to create
	* @param string $name new name
	* @param list<array{string, list<string>, string}> $fields of [$orig, $process_field, $after]
	* @param string[] $foreign
	* @param numeric-string|'' $auto_increment
	* @param ?Partitions $partitioning null means remove partitioning
	* @return Result|bool
	*/
	function alter_table(string $table, string $name, array $fields, array $foreign, ?string $comment, string $engine, string $collation, string $auto_increment, ?array $partitioning) {
		$alter = array();
		foreach ($fields as $field) {
			if ($field[1]) {
				$default = $field[1][3];
				if (preg_match('~ GENERATED~', $default)) {
					// swap default and null
					$field[1][3] = (connection()->flavor == 'maria' ? "" : $field[1][2]); // MariaDB doesn't support NULL on virtual columns
					$field[1][2] = $default;
				}
				$alter[] = ($table != "" ? ($field[0] != "" ? "CHANGE " . idf_escape($field[0]) : "ADD") : " ") . " " . implode($field[1]) . ($table != "" ? $field[2] : "");
			} else {
				$alter[] = "DROP " . idf_escape($field[0]);
			}
		}
		$alter = array_merge($alter, $foreign);
		$status = ($comment !== null ? " COMMENT=" . q($comment) : "")
			. ($engine ? " ENGINE=" . q($engine) : "")
			. ($collation ? " COLLATE " . q($collation) : "")
			. ($auto_increment != "" ? " AUTO_INCREMENT=$auto_increment" : "")
		;

		if ($partitioning) {
			$partitions = array();
			if ($partitioning["partition_by"] == 'RANGE' || $partitioning["partition_by"] == 'LIST') {
				foreach ($partitioning["partition_names"] as $key => $val) {
					$value = $partitioning["partition_values"][$key];
					//! SQL injection
					$partitions[] = "\n  PARTITION " . idf_escape($val) . " VALUES " . ($partitioning["partition_by"] == 'RANGE' ? "LESS THAN" : "IN") . ($value != "" ? " ($value)" : " MAXVALUE");
				}
			}
			// $partitioning["partition"] can be expression, not only column
			$status .= "\nPARTITION BY $partitioning[partition_by]($partitioning[partition])";
			if ($partitions) {
				$status .= " (" . implode(",", $partitions) . "\n)";
			} elseif ($partitioning["partitions"]) {
				$status .= " PARTITIONS " . (+$partitioning["partitions"]);
			}
		} elseif ($partitioning === null) {
			$status .= "\nREMOVE PARTITIONING";
		}

		if ($table == "") {
			return queries("CREATE TABLE " . table($name) . " (\n" . implode(",\n", $alter) . "\n)$status");
		}
		if ($table != $name) {
			$alter[] = "RENAME TO " . table($name);
		}
		if ($status) {
			$alter[] = ltrim($status);
		}
		return ($alter ? queries("ALTER TABLE " . table($table) . "\n" . implode(",\n", $alter)) : true);
	}

	/** Run commands to alter indexes
	* @param string $table escaped table name
	* @param list<array{string, string, 'DROP'|list<string>, 3?: string, 4?: string}> $alter
	*	of ["index type", "name", ["column definition", ...], "algorithm", "condition"] or ["index type", "name", "DROP"]
	* @return Result|bool
	*/
	function alter_indexes(string $table, $alter) {
		$changes = array();
		foreach ($alter as $val) {
			$changes[] = ($val[2] == "DROP"
				? "\nDROP INDEX " . idf_escape($val[1])
				: "\nADD $val[0] " . ($val[0] == "PRIMARY" ? "KEY " : "") . ($val[1] != "" ? idf_escape($val[1]) . " " : "") . "(" . implode(", ", $val[2]) . ")"
			);
		}
		return queries("ALTER TABLE " . table($table) . implode(",", $changes));
	}

	/** Run commands to truncate tables
	* @param list<string> $tables
	*/
	function truncate_tables(array $tables): bool {
		return apply_queries("TRUNCATE TABLE", $tables);
	}

	/** Drop views
	* @param list<string> $views
	* @return Result|bool
	*/
	function drop_views(array $views) {
		return queries("DROP VIEW " . implode(", ", array_map('Adminer\table', $views)));
	}

	/** Drop tables
	* @param list<string> $tables
	* @return Result|bool
	*/
	function drop_tables(array $tables) {
		return queries("DROP TABLE " . implode(", ", array_map('Adminer\table', $tables)));
	}

	/** Move tables to other schema
	* @param list<string> $tables
	* @param list<string> $views
	*/
	function move_tables(array $tables, array $views, string $target): bool {
		$rename = array();
		foreach ($tables as $table) {
			$rename[] = table($table) . " TO " . idf_escape($target) . "." . table($table);
		}
		if (!$rename || queries("RENAME TABLE " . implode(", ", $rename))) {
			$definitions = array();
			foreach ($views as $table) {
				$definitions[table($table)] = view($table);
			}
			connection()->select_db($target);
			$db = idf_escape(DB);
			foreach ($definitions as $name => $view) {
				if (!queries("CREATE VIEW $name AS " . str_replace(" $db.", " ", $view["select"])) || !queries("DROP VIEW $db.$name")) {
					return false;
				}
			}
			return true;
		}
		//! move triggers
		return false;
	}

	/** Copy tables to other schema
	* @param list<string> $tables
	* @param list<string> $views
	*/
	function copy_tables(array $tables, array $views, string $target): bool {
		queries("SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");
		foreach ($tables as $table) {
			$name = ($target == DB ? table("copy_$table") : idf_escape($target) . "." . table($table));
			if (
				($_POST["overwrite"] && !queries("\nDROP TABLE IF EXISTS $name"))
				|| !queries("CREATE TABLE $name LIKE " . table($table))
				|| !queries("INSERT INTO $name SELECT * FROM " . table($table))
			) {
				return false;
			}
			foreach (get_rows("SHOW TRIGGERS LIKE " . q(addcslashes($table, "%_\\"))) as $row) {
				$trigger = $row["Trigger"];
				list($event, $of) = trigger_event($row);
				if (
					!queries("CREATE TRIGGER " . ($target == DB ? idf_escape("copy_$trigger") : idf_escape($target) . "." . idf_escape($trigger))
						. " $row[Timing] $event" . ($of != "" ? " $of" : "") . " ON $name FOR EACH ROW\n$row[Statement];")
				) {
					return false;
				}
			}
		}
		foreach ($views as $table) {
			$name = ($target == DB ? table("copy_$table") : idf_escape($target) . "." . table($table));
			$view = view($table);
			if (
				($_POST["overwrite"] && !queries("DROP VIEW IF EXISTS $name"))
				|| !queries("CREATE VIEW $name AS $view[select]") //! USE to avoid db.table
			) {
				return false;
			}
		}
		return true;
	}

	/** Get the trigger events in the Adminer format
	* @param string[] $row row of SHOW TRIGGERS
	* @return array{string, string} [events, columns of UPDATE OF]
	*/
	function trigger_event(array $row): array {
		$events = explode(",", $row["Event"]); // MariaDB 12 returns a comma separated list
		$return = array();
		foreach (array("DELETE", "INSERT", "UPDATE") as $event) { // UPDATE is the last one, only it can be followed by OF
			if (in_array($event, $events)) {
				$return[] = $event;
			}
		}
		$return = implode(" OR ", $return);
		// SHOW TRIGGERS doesn't return the columns of UPDATE OF, SHOW CREATE TRIGGER returns the original statement
		if (
			in_array("UPDATE", $events) && min_version('', '12.0.1')
			&& preg_match('~\s(?:BEFORE|AFTER)\s+(.+?)\s+ON\s~is', get_val("SHOW CREATE TRIGGER " . idf_escape($row["Trigger"]), 2), $match)
			&& preg_match('~\bOF\s+(.+)~is', $match[1], $of)
		) {
			return array("$return OF", $of[1]);
		}
		return array($return, "");
	}

	/** Get information about trigger
	* @param string $name trigger name
	* @return Trigger empty if the trigger doesn't exist
	*/
	function trigger(string $name, string $table): array {
		if ($name == "") {
			return array();
		}
		$rows = get_rows("SHOW TRIGGERS WHERE `Trigger` = " . q($name));
		$return = reset($rows);
		if ($return) {
			list($return["Event"], $return["Of"]) = trigger_event($return);
		}
		return ($return ?: array());
	}

	/** Get defined triggers
	* @return array{0: string, 1: string, 2?: array{ns: string, function: string, name: string}}[] [$timing, $event, $routine]
	*/
	function triggers(string $table): array {
		$return = array();
		foreach (get_rows("SHOW TRIGGERS LIKE " . q(addcslashes($table, "%_\\"))) as $row) {
			list($event) = trigger_event($row);
			$return[$row["Trigger"]] = array($row["Timing"], $event);
		}
		return $return;
	}

	/** Get trigger options
	* @return array{Timing: list<string>, Event: list<string>, Type: list<string>}
	*/
	function trigger_options(): array {
		return array(
			"Timing" => array("BEFORE", "AFTER"),
			"Event" => (min_version('', '12.0.1')
				? array(
					"INSERT", "UPDATE", "UPDATE OF", "DELETE",
					"INSERT OR UPDATE", "INSERT OR UPDATE OF", "DELETE OR INSERT", "DELETE OR UPDATE", "DELETE OR UPDATE OF",
					"DELETE OR INSERT OR UPDATE", "DELETE OR INSERT OR UPDATE OF",
				)
				: array("INSERT", "UPDATE", "DELETE")
			),
			"Type" => array("FOR EACH ROW"),
		);
	}

	/** Get information about stored routine
	* @param 'FUNCTION'|'PROCEDURE' $type
	* @return Routine|array{} empty if the routine doesn't exist
	*/
	function routine(string $name, string $type): array {
		$rows = get_rows("SELECT PARAMETER_NAME, DTD_IDENTIFIER, PARAMETER_MODE, COLLATION_NAME" . (support("routine_default") ? ", PARAMETER_DEFAULT" : "") . "
FROM information_schema.PARAMETERS
WHERE SPECIFIC_SCHEMA = DATABASE() AND ROUTINE_TYPE = '$type' AND SPECIFIC_NAME = " . q($name) . "
ORDER BY ORDINAL_POSITION");
		$fields = array();
		foreach ($rows as $row) {
			$full_type = $row["DTD_IDENTIFIER"];
			list($type_name, $length, $unsigned) = parse_type($full_type);
			$fields[] = array(
				"field" => $row["PARAMETER_NAME"],
				"type" => $type_name,
				"length" => $length,
				"unsigned" => $unsigned,
				"null" => true,
				"full_type" => $full_type,
				"inout" => ($type == "FUNCTION" ? "" : $row["PARAMETER_MODE"]), // FUNCTION parameters are always IN
				"collation" => $row["COLLATION_NAME"],
				"default" => $row["PARAMETER_DEFAULT"],
			);
		}
		$return = connection()->query("SELECT
	ROUTINE_COMMENT comment,
	ROUTINE_DEFINITION definition,
	LOWER(EXTERNAL_LANGUAGE) language,
	IF(DEFINER = CURRENT_USER(), '', DEFINER) definer,
	IF(IS_DETERMINISTIC = 'YES', 'DETERMINISTIC', 'NOT DETERMINISTIC') is_deterministic,
	SQL_DATA_ACCESS data_access,
	CONCAT('SQL SECURITY ', SECURITY_TYPE) security
FROM information_schema.ROUTINES
WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = '$type' AND ROUTINE_NAME = " . q($name))->fetch_assoc(); // the aliases must not be reserved words, e.g. DETERMINISTIC is
		if (!$return) {
			return array();
		}
		// ROUTINE_DEFINITION has the string literals unescaped ('\\' becomes '\'), SHOW CREATE has the original body starting on a new line
		if ($return['language'] != 'javascript' && preg_match('~^[^\'"]+(?=[\'"])~', $return['definition'], $match)) {
			$create = get_val("SHOW CREATE $type " . idf_escape($name), 2);
			$pos = strpos($create, "\n$match[0]");
			if ($pos) {
				$return['definition'] = substr($create, $pos + 1);
			}
		}
		$return['options'] = array(
			"DEFINER" => $return['definer'], // empty for the logged user so that the routine can be created by anyone
			"DETERMINISTIC" => $return['is_deterministic'],
			"SQL_DATA_ACCESS" => $return['data_access'],
			"SQL_SECURITY" => $return['security'],
			"COMMENT" => $return['comment'],
		);
		if ($fields && $fields[0]['field'] == '') {
			$return['returns'] = array_shift($fields);
		}
		$return['fields'] = $fields;
		/** @phpstan-var Routine */
		return $return;
	}

	/** Get list of routines
	* @return list<string[]> ["SPECIFIC_NAME" => , "ROUTINE_NAME" => , "ROUTINE_TYPE" => , "DTD_IDENTIFIER" => ]
	*/
	function routines(): array {
		return get_rows("SELECT SPECIFIC_NAME, ROUTINE_NAME, ROUTINE_TYPE, DTD_IDENTIFIER FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()");
	}

	/** Get available routine languages
	* @return string[] language => syntax highlighting language of the definition
	*/
	function routine_languages(): array {
		return (min_version(9, 99) // JavaScript requires the MLE component available in MySQL Enterprise Edition and HeatWave, there's no way to detect it
			? array("sql" => "sql", "javascript" => "js") // js - the module is not shipped so the definition stays unhighlighted
			: array() // "SQL" is not required
		);
	}

	/** Get available routine characteristics
	* @param 'FUNCTION'|'PROCEDURE' $routine
	* @return array<string, list<string>> SQL keyword => allowed clauses, the first one is the default; an empty list means a free text
	*/
	function routine_options(string $routine): array {
		return array(
			"DEFINER" => array(),
			"DETERMINISTIC" => array("NOT DETERMINISTIC", "DETERMINISTIC"),
			"SQL_DATA_ACCESS" => array("CONTAINS SQL", "NO SQL", "READS SQL DATA", "MODIFIES SQL DATA"),
			"SQL_SECURITY" => array("SQL SECURITY DEFINER", "SQL SECURITY INVOKER"),
			"COMMENT" => array(),
		);
	}

	/** Get routine signature
	* @param Routine $row
	*/
	function routine_id(string $name, array $row): string {
		return idf_escape($name);
	}

	/** Get last auto increment ID
	* @param Result|bool $result
	*/
	function last_id($result): string {
		return get_val("SELECT LAST_INSERT_ID()"); // mysql_insert_id() truncates bigint
	}

	/** Explain select
	* @return Result
	*/
	function explain(Db $connection, string $query) {
		return $connection->query("EXPLAIN " . (min_version(5.7) ? "" : "PARTITIONS ") . $query);
	}

	/** Get approximate number of rows
	* @param TableStatus $table_status
	* @param list<string> $where
	* @return numeric-string|null null if approximate number can't be retrieved
	*/
	function found_rows(array $table_status, array $where) {
		return ($where || $table_status["Engine"] != "InnoDB" ? null : $table_status["Rows"]);
	}

	/** Get SQL command to create table */
	function create_sql(string $table, ?bool $auto_increment, string $style): string {
		$return = get_val("SHOW CREATE TABLE " . table($table), 1);
		// lower_case_table_names=1 lowercases the name here, the other statements in the export use $table
		$return = preg_replace('~(?<=^CREATE TABLE )`(?:[^`]|``)+`~', addcslashes(table($table), '\\$'), $return);
		if (!$auto_increment) {
			$return = preg_replace('~(\n\)[^\n]*?) AUTO_INCREMENT=\d+~', '\1', $return); // \n) - the table options, not a comment
		}
		return $return;
	}

	/** Get SQL command to truncate table */
	function truncate_sql(string $table): string {
		return "TRUNCATE " . table($table);
	}

	/** Get SQL command to change database */
	function use_sql(string $database, string $style = ""): string {
		$name = idf_escape($database);
		$return = "";
		if (preg_match('~CREATE~', $style) && ($create = get_val("SHOW CREATE DATABASE $name", 1))) {
			set_utf8mb4($create);
			if ($style == "DROP+CREATE") {
				$return = "DROP DATABASE IF EXISTS $name;\n";
			}
			$return .= "$create;\n";
		}
		return $return . "USE $name";
	}

	/** Get SQL commands to create triggers */
	function trigger_sql(string $table): string {
		$return = "";
		foreach (get_rows("SHOW TRIGGERS LIKE " . q(addcslashes($table, "%_\\")), null, "-- ") as $row) {
			list($row["Event"], $row["Of"]) = trigger_event($row);
			$return .= "\n" . create_trigger(" ON " . table($row["Table"]), $row + array("Type" => "FOR EACH ROW")) . ";\n"; // the second ; is the delimiter
		}
		return $return;
	}

	/** Get server variables
	* @return list<string[]> [[$name, $value]]
	*/
	function show_variables(): array {
		return get_rows("SHOW VARIABLES");
	}

	/** Get status variables
	* @return list<string[]> [[$name, $value]]
	*/
	function show_status(): array {
		return get_rows("SHOW STATUS");
	}

	/** Get process list
	* @return list<string[]> [$row]
	*/
	function process_list(): array {
		return get_rows("SHOW FULL PROCESSLIST");
	}

	/** Convert field in select and edit
	* @param Field $field
	* @return string empty if the value is displayed as it is stored
	*/
	function convert_field(array $field): string {
		return driver()->convertColumn(idf_escape($field["field"]), $field);
	}

	/** Convert value in edit after applying functions back
	* @param Field $field
	* @param string $return SQL expression
	*/
	function unconvert_field(array $field, string $return): string {
		if (preg_match("~binary~", $field["type"])) {
			$return = "UNHEX($return)";
		}
		if ($field["type"] == "bit") {
			$return = "CONVERT(b$return, UNSIGNED)";
		}
		if ($field["type"] == "vector") {
			$return = (connection()->flavor == 'maria' ? "VEC_FromText" : "STRING_TO_VECTOR") . "($return)";
		}
		if (preg_match("~geom|point|linestring|polygon~", $field["type"])) {
			$srid = +$field["srid"]; // the stored value can't be used because the column is empty in INSERT
			if (preg_match("~^'SRID=(\\d+);(.*)~is", $return, $match)) {
				$srid = $match[1];
				$return = "'$match[2]";
			}
			$return = (min_version(8) ? "ST_" : "") . "GeomFromText($return, $srid)";
		}
		return $return;
	}

	/** Check whether a feature is supported, the features are listed in docs/developing.md#driver-capabilities
	* @param literal-string $feature
	*/
	function support(string $feature): bool {
		return preg_match(
			'~^(comment|columns|copy|database|drop_col|dump|event|indexes|kill|privileges|move_col|procedure|processlist|routine|sql|status|table|trigger|variables|view'
				. (min_version(8) ? '|descidx' : '')
				. (min_version('8.0.16', '10.2.1') ? '|check' : '')
				. (min_version(8, 99) ? '|fast_status' : '') // MySQL 8 reads table stats from the data dictionary; MariaDB still opens all tables
				. (min_version(99, '11.8') ? '|routine_default' : '')
				. ')$~',
			$feature
		);
	}

	/** Kill a process
	* @param numeric-string $id
	* @return Result|bool
	*/
	function kill_process(string $id) {
		return queries("KILL " . number($id));
	}

	/** Get maximum number of connections
	* @return numeric-string
	*/
	function max_connections(): string {
		return get_val("SELECT @@max_connections");
	}

	// Not used is MySQL but checked in compile.php:

	/** Get user defined types
	* @param bool $extensions include types created by extensions
	* @return string[] [$id => $name]
	*/
	function types(bool $extensions = false): array {
		return array();
	}

	/** Get values of user defined type */
	function type_values(int $id): string {
		return "";
	}

	/** Get definition of user defined type
	* @param int $id type ID
	* @return array{kind:string, definition:string}
	*/
	function type_definition(int $id): array {
		// kind is 'b' base, 'c' composite, 'd' domain, 'e' enum, 'r' range
		// definition is the part of CREATE TYPE or CREATE DOMAIN after the name, empty if the type can't be expressed
		return array("kind" => "", "definition" => "");
	}

	/** Get existing schemas
	* @return list<string>
	*/
	function schemas(): array {
		return array();
	}

	/** Get current schema */
	function get_schema(): string {
		return "";
	}

	/** Set current schema
	* @phpstan-impure other drivers have side effects
	*/
	function set_schema(string $schema, ?Db $connection2 = null): bool {
		return true;
	}

	/** Get comment of a schema */
	function schema_comment(string $schema): string {
		return "";
	}

	/** Set comment of a schema, empty to remove it */
	function set_schema_comment(string $schema, string $comment): bool {
		return true;
	}
}
