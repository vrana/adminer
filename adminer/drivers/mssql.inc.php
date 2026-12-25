<?php
/**
* @author Jakub Cernohuby
* @author Vladimir Stastka
* @author Jakub Vrana
*/

namespace Adminer;

add_driver("mssql", "MS SQL");

if (isset($_GET["mssql"])) {
	define('Adminer\DRIVER', "mssql");

	if (extension_loaded("sqlsrv") && $_GET["ext"] != "pdo") {
		class Db extends SqlDb {
			public $extension = "SQLSRV";
			public $timeout = 0; // seconds, limits the next query only
			private $link, $result, $warnings, $transaction = false;
			private $query_timeout = 0; // seconds set by timeout(), limits all queries

			private function get_error(): void {
				$this->error = "";
				foreach (sqlsrv_errors() as $error) {
					$this->errno = $error["code"];
					$this->error .= "$error[message]\n";
				}
				$this->error = rtrim($this->error);
			}

			function attach(array $server, string $username, #[\SensitiveParameter] string $password): string {
				sqlsrv_configure("WarningsReturnAsErrors", 0); // a message from the server would stop sqlsrv_next_result(), e.g. between the result sets of sp_helpdb
				$connection_info = array("UID" => $username, "PWD" => $password, "CharacterSet" => "UTF-8", "ReturnDatesAsStrings" => true); // DateTime would lose fractional seconds and the offset
				if (isset($_GET["sql"]) && !self::$instance) {
					$connection_info["MultipleActiveResultSets"] = false; // MARS rolls back BEGIN TRANSACTION after each command, other pages and explain() need it
				}
				$ssl = adminer()->connectSsl();
				if (isset($ssl["Encrypt"])) {
					$connection_info["Encrypt"] = $ssl["Encrypt"];
				}
				if (isset($ssl["TrustServerCertificate"])) {
					$connection_info["TrustServerCertificate"] = $ssl["TrustServerCertificate"];
				}
				$db = adminer()->database();
				if ($db != "") {
					$connection_info["Database"] = $db;
				}
				$port = $server["port"];
				$this->link = @sqlsrv_connect($server["host"] . ($port ? ",$port" : ""), $connection_info);
				if ($this->link) {
					$info = sqlsrv_server_info($this->link);
					$this->server_info = $info['SQLServerVersion'];
				} else {
					$this->get_error();
				}
				return ($this->link ? '' : $this->error);
			}

			function quote(string $string): string {
				return unicode_prefix($string) . "'" . str_replace("'", "''", $string) . "'";
			}

			function select_db(string $database) {
				return $this->query(use_sql($database));
			}

			function query(string $query, bool $unbuffered = false) {
				$result = $this->execute($query); //! "Scrollable" => "keyset" unless $unbuffered
				$this->error = "";
				if (!$result) {
					$this->get_error();
					return false;
				}
				return $this->store_result($result);
			}

			function multi_query(string $query) {
				$this->result = $this->execute($query);
				$this->error = "";
				if (!$this->result) {
					$this->get_error();
					return false;
				}
				return true;
			}

			/** Send a query
			* @return resource|false
			*/
			private function execute(string $query) {
				return adminer()->executeQuery($query, function () use ($query) {
					return sqlsrv_query($this->link, $query, array(), $this->options());
				});
			}

			/** Get the options of sqlsrv_query() limiting the execution time
			* @return array{QueryTimeout: int}
			*/
			private function options(): array {
				$return = array("QueryTimeout" => ($this->timeout ?: $this->query_timeout)); // 0 - no limit
				$this->timeout = 0;
				return $return;
			}

			function timeout(int $ms): bool {
				$this->query_timeout = (int) ceil($ms / 1000); // QueryTimeout rejects a float
				return true;
			}

			function store_result($result = null) {
				if (!$result) {
					$result = $this->result;
				}
				if (!$result) {
					return false;
				}
				$this->warnings = sqlsrv_errors(SQLSRV_ERR_WARNINGS); // sqlsrv_field_metadata() discards them
				if (sqlsrv_field_metadata($result)) {
					return new Result($result);
				}
				$this->affected_rows = sqlsrv_rows_affected($result);
				return true;
			}

			function next_result(): bool {
				if (!$this->result) {
					return false;
				}
				$return = sqlsrv_next_result($this->result);
				if ($return === false) { // null is the end of the result sets, false is an error
					$this->get_error();
					$this->result = null; // report the error in the next iteration and stop there
					return true;
				}
				return !!$return;
			}

			/** Get the messages printed by the current result set
			* @return list<string>
			*/
			function warnings(): array {
				$return = array();
				foreach ((array) $this->warnings as $warning) {
					$return[] = $warning["message"];
				}
				return $return;
			}

			function inTransaction(): bool {
				return $this->transaction || (isset($_GET["sql"]) && get_val("SELECT @@TRANCOUNT", 0, $this)); // the extension doesn't know about BEGIN TRANSACTION typed in SQL command
			}

			/** Send a transaction command by the API
			* @param callable(resource): bool $function
			*/
			private function transaction_command(string $query, callable $function): bool {
				return adminer()->executeQuery($query, function () use ($function) {
					return $function($this->link);
				});
			}

			function begin(): bool {
				// BEGIN TRANSACTION sent as a separate query is rolled back at the end of its batch under MARS enabled by default
				$this->transaction = $this->transaction_command("BEGIN", 'sqlsrv_begin_transaction');
				if (!$this->transaction) {
					$this->get_error();
				}
				return $this->transaction;
			}

			function commit(): bool {
				if ($this->transaction && !$this->transaction_command("COMMIT", 'sqlsrv_commit')) { // the API refuses to commit a transaction not started by it
					$this->get_error();
					return false;
				}
				$this->transaction = false;
				return true;
			}

			function rollback(): bool {
				if (!$this->transaction && isset($_GET["sql"])) {
					return !!$this->query("IF @@TRANCOUNT > 0 ROLLBACK"); // BEGIN TRANSACTION typed in SQL command
				}
				if ($this->transaction && !$this->transaction_command("ROLLBACK", 'sqlsrv_rollback')) {
					$this->get_error();
					return false;
				}
				$this->transaction = false;
				return true;
			}
		}

		class Result {
			public $num_rows;
			private $result, $offset = 0, $fields;

			function __construct($result) {
				$this->result = $result;
				// $this->num_rows = sqlsrv_num_rows($result); // available only in scrollable results
			}

			function fetch_assoc() {
				return sqlsrv_fetch_array($this->result, SQLSRV_FETCH_ASSOC);
			}

			function fetch_row() {
				return sqlsrv_fetch_array($this->result, SQLSRV_FETCH_NUMERIC);
			}

			function fetch_field(): \stdClass {
				if (!$this->fields) {
					$this->fields = sqlsrv_field_metadata($this->result);
				}
				// ODBC type codes, https://learn.microsoft.com/sql/odbc/reference/appendixes/sql-data-types
				$types = array(
					-155 => "datetimeoffset", "time",
					-152 => "xml", "varbinary", "sql_variant", // -151 - geometry, geography and hierarchyid are returned as binary
					-11 => "uniqueidentifier", "ntext", "nvarchar", "nchar", "bit", "tinyint", "bigint", "image", "varbinary", "binary", "text",
					1 => "char", "numeric", "decimal", "int", "smallint", "float", "real", "float",
					12 => "varchar",
					91 => "date", "time", "datetime",
				);
				$field = $this->fields[$this->offset++];
				$return = new \stdClass;
				$return->name = $field["Name"];
				$return->native_type = idx($types, $field["Type"], "");
				return $return;
			}
		}

		function last_id($result): string {
			return (string) get_val("SELECT SCOPE_IDENTITY()"); // @@IDENTITY can return trigger INSERT; SCOPE_IDENTITY() is NULL if the table has no IDENTITY column
		}

		function explain(Db $connection, string $query) {
			$connection->query("SET SHOWPLAN_ALL ON");
			$return = $connection->query($query);
			$connection->query("SET SHOWPLAN_ALL OFF"); // connection is used also for indexes
			return $return;
		}

	} else {
		abstract class MssqlDb extends PdoDb {
			function quote(string $string): string {
				return unicode_prefix($string) . parent::quote($string);
			}

			function select_db(string $database) {
				// database selection is separated from the connection so dbname in DSN can't be used
				return $this->query(use_sql($database));
			}

			function lastInsertId() {
				return $this->pdo->lastInsertId();
			}

			function inTransaction(): bool {
				// PDO knows only the transactions started by it, not BEGIN TRANSACTION typed in SQL command
				return parent::inTransaction() || (isset($_GET["sql"]) && get_val("SELECT @@TRANCOUNT"));
			}

			function rollback(): bool {
				return (parent::inTransaction() || !isset($_GET["sql"]) ? parent::rollback() : !!$this->query("IF @@TRANCOUNT > 0 ROLLBACK"));
			}

			/** Get the messages printed by the current result set
			* @return list<string>
			*/
			function warnings(): array {
				/** @var PdoResult|bool */
				$result = $this->multi;
				if (!is_object($result)) {
					return array();
				}
				$error = $result->errorInfo(); // the messages are reported as a warning of the statement
				return array((string) $error[2]);
			}
		}

		function last_id($result): string {
			return connection()->lastInsertId();
		}

		function explain(Db $connection, string $query) {
		}

		if (extension_loaded("pdo_sqlsrv")) {
			class Db extends MssqlDb {
				public $extension = "PDO_SQLSRV";
				public $timeout = 0; // seconds, limits the next query only
				private $query_timeout = 0; // seconds set by timeout(), limits all queries

				function attach(array $server, string $username, #[\SensitiveParameter] string $password): string {
					$port = $server["port"];
					$dsn = "sqlsrv:Server=$server[host]" . ($port ? ",$port" : "")
						. (isset($_GET["sql"]) && !self::$instance ? ";MultipleActiveResultSets=0" : ""); // the same as in SQLSRV
					$ssl = adminer()->connectSsl();
					foreach (array("Encrypt", "TrustServerCertificate") as $key) {
						if (isset($ssl[$key])) {
							$dsn .= ";$key=" . ($ssl[$key] ? 1 : 0); // the DSN accepts only 1 and 0
						}
					}
					// without SQLSRV_ATTR_DIRECT_QUERY, the queries run through sp_prepexec, which reverts SET IDENTITY_INSERT after each of them
					return $this->dsn($dsn, $username, $password, array(\PDO::SQLSRV_ATTR_DIRECT_QUERY => true));
				}

				function query(string $query, bool $unbuffered = false) {
					if (!$this->timeout) {
						return parent::query($query, $unbuffered);
					}
					$this->pdo->setAttribute(\PDO::SQLSRV_ATTR_QUERY_TIMEOUT, $this->timeout);
					$this->timeout = 0;
					$return = parent::query($query, $unbuffered);
					$this->pdo->setAttribute(\PDO::SQLSRV_ATTR_QUERY_TIMEOUT, $this->query_timeout);
					return $return;
				}

				function timeout(int $ms): bool {
					$this->query_timeout = (int) ceil($ms / 1000); // the attribute rejects a float
					return $this->pdo->setAttribute(\PDO::SQLSRV_ATTR_QUERY_TIMEOUT, $this->query_timeout);
				}
			}

		} elseif (extension_loaded("pdo_dblib")) {
			class Db extends MssqlDb {
				public $extension = "PDO_DBLIB";

				function attach(array $server, string $username, #[\SensitiveParameter] string $password): string {
					$port = $server["port"];
					$socket = $server["socket"];
					$options = array(
						1001 => 0, // PDO::DBLIB_ATTR_QUERY_TIMEOUT, any driver option limits queries to PDO::ATTR_TIMEOUT defaulting to 30 seconds and a timeout closes the connection
						1002 => true, // PDO::DBLIB_ATTR_STRINGIFY_UNIQUEIDENTIFIER available since PHP 7.0, without it uniqueidentifier is returned as 16 raw bytes
					);
					$return = $this->dsn("dblib:charset=utf8;host=$server[host]" . ($port != "" ? ";port=$port" : ($socket != "" ? ";unix_socket=$socket" : "")), $username, $password, $options);
					if (!$return) {
						// DB-Library turns these options off, a generated column or an indexed view can't be created without them
						$this->query("SET ANSI_NULLS, QUOTED_IDENTIFIER, CONCAT_NULL_YIELDS_NULL, ANSI_WARNINGS, ANSI_PADDING ON");
						// the extension doesn't support PDO::ATTR_SERVER_VERSION; SERVERPROPERTY() returns sql_variant, which it reads as an empty string
						$this->server_info = get_val("SELECT CAST(SERVERPROPERTY('ProductVersion') AS varchar(20))", 0, $this);
					}
					return $return;
				}
			}
		}
	}


	class Driver extends SqlDriver {
		static $extensions = array("SQLSRV", "PDO_SQLSRV", "PDO_DBLIB");
		static $jush = "mssql";

		static $serverSocket = true; // PDO_DBLIB

		public $insertFunctions = array("date|time" => "getdate");
		public $editFunctions = array(
			"int|decimal|real|float|money|datetime" => "+/-",
			"char|text" => "+",
		);

		public $functions = array("len", "lower", "round", "upper");
		public $grouping = array("avg", "count", "count distinct", "max", "min", "sum");
		public $generated = array("PERSISTED", "VIRTUAL");
		public $onActions = "NO ACTION|CASCADE|SET NULL|SET DEFAULT";
		public $inout = "|OUTPUT"; // T-SQL has no keyword for an input parameter

		function operators(?array $tableStatus): array {
			return array("=", "<", ">", "<=", ">=", "!=", "LIKE", "LIKE %%", "IN", "BETWEEN", "IS NULL", "NOT LIKE", "NOT IN", "IS NOT NULL");
		}

		static function connect(string $server, string $username, #[\SensitiveParameter] string $password) {
			if ($server == "") {
				$server = "localhost:1433";
			}
			return parent::connect($server, $username, $password);
		}

		function select(string $table, array $select, array $where, array $group, array $order = array(), int $limit = 1, ?int $page = 0, bool $print = false) {
			if ($page && !$order) {
				$order = array("(SELECT NULL)"); // OFFSET added by limit() requires ORDER BY
			}
			return parent::select($table, $select, $where, $group, $order, $limit, $page, $print);
		}

		function __construct(Db $connection) {
			parent::__construct($connection);
			$this->types = array(
				lang('Numbers') => array(
					"tinyint" => 3, "smallint" => 5, "int" => 10, "bigint" => 20, "bit" => 1, "decimal" => 0, "numeric" => 0,
					"real" => 12, "float" => 53, "smallmoney" => 10, "money" => 20, "vector" => 0,
				),
				lang('Date and time') => array("date" => 10, "smalldatetime" => 19, "datetime" => 23, "datetime2" => 19, "time" => 8, "datetimeoffset" => 26),
				lang('Strings') => array(
					"char" => 8000, "varchar" => 8000, "text" => 2147483647, "nchar" => 4000, "nvarchar" => 4000, "ntext" => 1073741823,
					"uniqueidentifier" => 36, "xml" => 2147483647, "json" => 2147483647, "sql_variant" => 8000, "hierarchyid" => 892,
				),
				lang('Binary') => array("binary" => 8000, "varbinary" => 8000, "image" => 2147483647),
				lang('Geometry') => array("geometry" => 0, "geography" => 0),
			);
		}

		function types(): array {
			$unknown = $this->unknownTypes(); // before parent::types() which reads the filtered types
			return parent::types() + array_fill_keys($unknown, 0);
		}

		function structuredTypes(): array {
			$unknown = $this->unknownTypes();
			return array_merge(parent::structuredTypes(), $unknown);
		}

		/** Get the types of the server which Adminer doesn't know; drop the known types which the server doesn't have
		* @return list<string>
		*/
		private function unknownTypes(): array {
			static $return;
			if ($return === null) {
				$return = array();
				$types = array_flip(get_vals("SELECT name FROM sys.types WHERE is_user_defined = 0 ORDER BY name"));
				if ($types) {
					foreach ($this->types as $group => $group_types) {
						foreach ($group_types as $type => $length) {
							if (isset($types[$type])) {
								unset($types[$type]);
							} else {
								unset($this->types[$group][$type]);
							}
						}
						if (!$this->types[$group]) {
							unset($this->types[$group]);
						}
					}
					$return = array_keys($types);
				}
			}
			return $return;
		}

		function typeName(\stdClass $field): string {
			// PDO_SQLSRV reports the MS SQL type in sqlsrv:decl_type, its native_type is always "string"
			return idx((array) $field, 'sqlsrv:decl_type', parent::typeName($field));
		}

		function insertUpdate(string $table, array $rows, array $primary) {
			$fields = fields($table);
			$update = array();
			$where = array();
			$set = reset($rows);
			$columns = "c" . implode(", c", range(1, count($set)));
			$c = 0;
			$insert = array();
			foreach ($set as $key => $val) {
				$c++;
				$name = idf_unescape($key);
				if (!$fields[$name]["auto_increment"]) {
					$insert[$key] = "c$c";
				}
				if (isset($primary[$name])) {
					$where[] = "$key = c$c";
				} else {
					$update[] = "$key = c$c";
				}
			}
			$values = array();
			foreach ($rows as $set) {
				$values[] = "(" . implode(", ", $set) . ")";
			}
			if ($where) {
				$identity = queries("SET IDENTITY_INSERT " . table($table) . " ON");
				$return = queries(
					"MERGE " . table($table) . " USING (VALUES\n\t" . implode(",\n\t", $values) . "\n) AS source ($columns) ON " . implode(" AND ", $where) //! source, c1 - possible conflict
					. ($update ? "\nWHEN MATCHED THEN UPDATE SET " . implode(", ", $update) : "")
					// ; is mandatory
					. "\nWHEN NOT MATCHED THEN INSERT (" . implode(", ", array_keys($identity ? $set : $insert)) . ") VALUES (" . ($identity ? $columns : implode(", ", $insert)) . ");"
				);
				if ($identity) {
					queries("SET IDENTITY_INSERT " . table($table) . " OFF");
				}
			} else {
				$return = queries("INSERT INTO " . table($table) . " (" . implode(", ", array_keys($set)) . ") VALUES\n" . implode(",\n", $values));
			}
			return $return;
		}

		function begin() {
			remember_query("BEGIN TRANSACTION");
			return $this->conn->begin();
		}

		function slowQuery(string $query, int $timeout) {
			// the server has no execution time limit, LOCK_TIMEOUT limits only waiting for locks
			if ($this->conn->extension != "PDO_DBLIB") { // DB-Library closes the connection after a timeout, the following queries would fail
				$this->conn->timeout = $timeout;
				return $query;
			}
		}

		function convertSearch(string $idf, array $val, array $field): string {
			// these types support no comparison operator, not even LIKE, or accept no text value; the other types are converted implicitly
			// rowversion is compared with the value displayed in select
			return convert_field($field) ?: (preg_match('~^(bit|n?text|xml|json|vector|uniqueidentifier|sql_variant|hierarchyid|geography|geometry)$~', $field["type"])
				? "CAST($idf AS nvarchar(max))"
				: $idf
			);
		}

		function quoteBinary(string $s): string {
			return "0x" . bin2hex($s);
		}

		function warnings() {
			$return = array();
			foreach ($this->conn->warnings() as $message) {
				$message = trim(preg_replace('~^(\[[^]]+])+~', '', $message)); // the messages are prefixed by [Microsoft][ODBC Driver][SQL Server], sp_helpdb prints an empty one
				if ($message != "") {
					$return[] = $message;
				}
			}
			return nl_br(h(implode("\n", $return)));
		}

		function tableHelp(string $name, bool $is_view = false) {
			$links = array(
				"sys" => "catalog-views/sys-",
				"INFORMATION_SCHEMA" => "information-schema-views/",
			);
			$link = $links[get_schema()];
			if ($link) {
				return "relational-databases/system-$link" . preg_replace('~_~', '-', strtolower($name)) . "-transact-sql";
			}
		}

		function quoteStart(): string {
			return '\[|' . parent::quoteStart();
		}

		function quoteEnd(string $start): string {
			return ($start == '[' ? '(]])|](?!\z)' : parent::quoteEnd($start)); // \z - the second ] can be in the next chunk of the file
		}

		function isSystem(string $db, string $schema = ""): bool {
			return ($schema != ""
				// the fixed schemas present in every database, dbo is the default user schema
				? information_schema($db, $schema) || preg_match('~^(guest|db_(owner|accessadmin|securityadmin|ddladmin|backupoperator|(deny)?data(reader|writer)))$~', $schema)
				: in_array($db, array("master", "tempdb", "model", "msdb"))
			);
		}
	}



	/** Get the N prefix of a string literal holding a non-ASCII character */
	function unicode_prefix(string $string): string {
		return (strlen($string) != utf8_length($string) ? "N" : ""); // the prefix is not used always because comparing a varchar column with an nvarchar value prevents using an index
	}

	function idf_escape(string $idf): string {
		return "[" . str_replace("]", "]]", $idf) . "]";
	}

	function table(string $idf): string {
		return ($_GET["ns"] != "" ? idf_escape($_GET["ns"]) . "." : "") . idf_escape($idf);
	}

	function get_databases(bool $flush): array {
		return get_vals("SELECT name FROM sys.databases WHERE name NOT IN ('master', 'tempdb', 'model', 'msdb')");
	}

	function limit(string $query, string $where, int $limit, int $offset = 0, string $separator = " "): string {
		return ($offset
			? " $query$where$separator" . "OFFSET $offset ROWS FETCH NEXT $limit ROWS ONLY"
			: ($limit ? " TOP ($limit)" : "") . " $query$where" // OFFSET doesn't work in DELETE and UPDATE
		);
	}

	function limit1(string $table, string $query, string $where, string $separator = "\n"): string {
		return limit($query, $where, 1, 0, $separator);
	}

	function db_collation(string $db, array $collations): ?string {
		static $return; // the database list asks for each database
		if ($return === null) {
			$return = get_key_vals("SELECT name, collation_name FROM sys.databases");
		}
		return $return[$db];
	}

	function logged_user(): string {
		return get_val("SELECT SUSER_NAME()");
	}

	function tables_list(): array {
		return get_key_vals("SELECT name, type_desc FROM sys.all_objects WHERE schema_id = SCHEMA_ID(" . q(get_schema()) . ") AND type IN ('S', 'U', 'V') ORDER BY name");
	}

	function count_tables(array $databases): array {
		$return = array();
		foreach ($databases as $db) {
			connection()->select_db($db);
			$return[$db] = get_val("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES");
		}
		return $return;
	}

	function table_status(string $name = "", bool $fast = false): array {
		$return = array();
		$sizes = array();
		// a page is 8 KB; sys.dm_db_partition_stats requires the VIEW DATABASE STATE permission so sizes are optional
		foreach (
			($fast ? array() : get_rows("SELECT object_id, SUM(CASE WHEN index_id < 2 THEN row_count ELSE 0 END) AS [Rows],
SUM(CASE WHEN index_id < 2 THEN used_page_count ELSE 0 END) * 8192 AS Data_length,
SUM(CASE WHEN index_id > 1 THEN used_page_count ELSE 0 END) * 8192 AS Index_length,
SUM(reserved_page_count - used_page_count) * 8192 AS Data_free
FROM sys.dm_db_partition_stats" . ($name != "" ? "
WHERE object_id = OBJECT_ID(" . q(table($name)) . ")" : "") . "
GROUP BY object_id", null, "")) as $row
		) {
			$object_id = $row["object_id"];
			unset($row["object_id"]);
			$sizes[$object_id] = $row;
		}
		foreach (
			get_rows("SELECT ao.object_id, ao.name AS Name, ao.type_desc AS Engine,
	(SELECT cast(value as varchar(max)) FROM fn_listextendedproperty('MS_Description', 'SCHEMA', schema_name(schema_id), 'TABLE', ao.name, null, null)) AS Comment,
	CASE WHEN EXISTS (SELECT 1 FROM sys.indexes i WHERE i.object_id = ao.object_id AND i.is_disabled = 1) THEN 1 END AS invalid_index
FROM sys.all_objects AS ao
WHERE schema_id = SCHEMA_ID(" . q(get_schema()) . ") AND type IN ('S', 'U', 'V') " . ($name != "" ? "AND name = " . q($name) : "ORDER BY name")) as $row
		) {
			$object_id = $row["object_id"];
			unset($row["object_id"]);
			$return[$row["Name"]] = $row + idx($sizes, $object_id, array());
		}
		return $return;
	}

	function is_view(array $table_status): bool {
		return $table_status["Engine"] == "VIEW";
	}

	function fk_support(array $table_status): bool {
		return true;
	}

	/** Get the length of a column or of a routine parameter */
	function type_length(string $type, array $row): string {
		return (preg_match("~char|binary~", $type)
			? ($row["max_length"] == -1 ? "max" : intval($row["max_length"]) / ($type[0] == 'n' ? 2 : 1)) // -1 - varchar(max), the other types report it too
			: ($type == "decimal"
				? "$row[precision],$row[scale]"
				: (preg_match('~^(datetime2|datetimeoffset|time)$~', $type)
					? $row["scale"] // the number of fractional seconds digits, 7 by default
					: ($type == "vector" ? (intval($row["max_length"]) - 8) / 4 : "") // a dimension takes 4 bytes, the header 8
				)
			)
		);
	}

	function fields(string $table): array {
		$comments = get_key_vals("SELECT objname, cast(value as varchar(max)) FROM fn_listextendedproperty('MS_DESCRIPTION', 'schema', " . q(get_schema())
			. ", 'table', " . q($table) . ", 'column', NULL)");
		$return = array();
		$table_id = get_val("SELECT object_id FROM sys.all_objects WHERE schema_id = SCHEMA_ID(" . q(get_schema()) . ") AND type IN ('S', 'U', 'V') AND name = " . q($table));
		// only a user-defined type is replaced by its base type, a system type is stored under the id of another one, e.g. vector under varbinary
		foreach (
			get_rows("SELECT c.max_length, c.precision, c.scale, c.name, c.is_nullable, c.is_identity, c.collation_name,
	COALESCE(bt.name, t.name) type, d.definition [default], d.name default_constraint, i.is_primary_key
FROM sys.all_columns c
JOIN sys.types t ON c.user_type_id = t.user_type_id
LEFT JOIN sys.types bt ON t.system_type_id = bt.user_type_id AND t.is_user_defined = 1
LEFT JOIN sys.default_constraints d ON c.default_object_id = d.object_id
LEFT JOIN sys.index_columns ic ON c.object_id = ic.object_id AND c.column_id = ic.column_id
LEFT JOIN sys.indexes i ON ic.object_id = i.object_id AND ic.index_id = i.index_id
WHERE c.object_id = " . q($table_id)) as $row
		) {
			$type = $row["type"];
			$length = type_length($type, $row);
			// the definition is wrapped in (), a number in (())
			$default = $row["default"];
			$default_sql = false;
			if (preg_match("~^\\(N?('(?:[^']|'')*')\\)$~s", $default, $match)) {
				$default = idf_unescape($match[1]);
			} elseif (preg_match('~^\(\(([-+]?[\d.]+)\)\)$~', $default, $match)) {
				$default = $match[1];
			} elseif ($default !== null) {
				$default = preg_replace('~^\((.*)\)$~s', '\1', $default);
				$default_sql = true;
			}
			$return[$row["name"]] = array(
				"field" => $row["name"],
				"full_type" => $type . ($length != "" ? "($length)" : ""),
				"type" => $type,
				"length" => $length,
				"default" => $default,
				"default_sql" => $default_sql,
				"default_constraint" => $row["default_constraint"],
				"null" => $row["is_nullable"],
				"auto_increment" => $row["is_identity"],
				"collation" => $row["collation_name"],
				"privileges" => ($type == "timestamp" // rowversion can't be inserted or updated
					? array("select" => 1, "where" => 1, "order" => 1)
					: array("insert" => 1, "select" => 1, "update" => 1, "where" => 1, "order" => 1)
				),
				"primary" => $row["is_primary_key"],
				"comment" => $comments[$row["name"]],
			);
		}
		foreach (get_rows("SELECT * FROM sys.computed_columns WHERE object_id = " . q($table_id)) as $row) {
			$return[$row["name"]]["generated"] = ($row["is_persisted"] ? "PERSISTED" : "VIRTUAL");
			$return[$row["name"]]["default"] = $row["definition"];
		}
		return $return;
	}

	function indexes(string $table, ?Db $connection2 = null): array {
		$return = array();
		// sp_statistics doesn't return information about primary key
		foreach (
			get_rows("SELECT i.name, key_ordinal, is_unique, is_primary_key, is_disabled, c.name AS column_name, is_descending_key
FROM sys.indexes i
INNER JOIN sys.index_columns ic ON i.object_id = ic.object_id AND i.index_id = ic.index_id
INNER JOIN sys.columns c ON ic.object_id = c.object_id AND ic.column_id = c.column_id
WHERE OBJECT_NAME(i.object_id) = " . q($table), $connection2) as $row
		) {
			$name = $row["name"];
			$return[$name]["type"] = ($row["is_primary_key"] ? "PRIMARY" : ($row["is_unique"] ? "UNIQUE" : "INDEX"));
			$return[$name]["lengths"] = array();
			$return[$name]["invalid"] = !!$row["is_disabled"]; // ALTER INDEX ... DISABLE, a unique one doesn't enforce uniqueness
			$return[$name]["columns"][$row["key_ordinal"]] = $row["column_name"];
			$return[$name]["descs"][$row["key_ordinal"]] = ($row["is_descending_key"] ? '1' : null);
		}
		return $return;
	}

	function view(string $name): array {
		return array("select" => preg_replace(
			'~^(?:[^[]|\[[^]]*])*\s+AS\s+~isU',
			'',
			get_val("SELECT VIEW_DEFINITION FROM INFORMATION_SCHEMA.VIEWS WHERE TABLE_SCHEMA = SCHEMA_NAME() AND TABLE_NAME = " . q($name))
		));
	}

	function collations(): array {
		$return = array();
		foreach (get_vals("SELECT name FROM fn_helpcollations()") as $collation) {
			$return[preg_replace('~_.*~', '', $collation)][] = $collation;
		}
		return $return;
	}

	function information_schema(string $db, string $schema = ""): bool {
		return in_array($schema != "" ? $schema : get_schema(), array("INFORMATION_SCHEMA", "sys"));
	}

	function error(): string {
		return nl_br(h(preg_replace('~^(\[[^]]*])+~m', '', connection()->error)));
	}

	function create_database(string $db, string $collation) {
		return queries("CREATE DATABASE " . idf_escape($db) . (preg_match('~^[a-z0-9_]+$~i', $collation) ? " COLLATE $collation" : ""));
	}

	function drop_databases(array $databases): bool {
		return !!queries("DROP DATABASE " . implode(", ", array_map('Adminer\idf_escape', $databases)));
	}

	function rename_database(string $name, string $collation): bool {
		if (preg_match('~^[a-z0-9_]+$~i', $collation)) {
			queries("ALTER DATABASE " . idf_escape(DB) . " COLLATE $collation");
		}
		queries("ALTER DATABASE " . idf_escape(DB) . " MODIFY NAME = " . idf_escape($name));
		return true; //! false negative "The database name 'test2' has been set."
	}

	function auto_increment(): string {
		return " IDENTITY" . ($_POST["Auto_increment"] != "" ? "(" . number($_POST["Auto_increment"]) . ",1)" : "") . " PRIMARY KEY";
	}

	function alter_table(string $table, string $name, array $fields, array $foreign, ?string $comment, string $engine, string $collation, string $auto_increment, ?array $partitioning) {
		$alter = array();
		$comments = array();
		$orig_fields = fields($table);
		foreach ($fields as $field) {
			$column = idf_escape($field[0]);
			$val = $field[1];
			if (!$val) {
				$alter["DROP"][] = " COLUMN $column";
			} else {
				$orig_comment = idx($orig_fields[$field[0]], "comment");
				if ($val[5] != ($orig_comment != "" ? " COMMENT " . q($orig_comment) : "")) {
					$comments[idf_unescape($val[0])] = array($orig_comment != "", substr($val[5], 9)); // 9 - strlen(" COMMENT ")
				}
				unset($val[5]);
				if (preg_match('~ AS ~', $val[3])) {
					unset($val[1], $val[2]);
				}
				if ($field[0] == "") {
					$alter["ADD"][] = "\n  " . implode("", $val) . ($table == "" ? str_replace(" FOREIGN KEY ($val[0])", "", $foreign[$val[0]]) : ""); // the column constraint can't list the columns
				} else {
					$default = $val[3];
					unset($val[3]); // default values are set separately
					unset($val[6]); //! identity can't be removed
					if ($column != $val[0]) {
						queries("EXEC sp_rename " . q(table($table) . ".$column") . ", " . q(idf_unescape($val[0])) . ", 'COLUMN'");
					}
					$alter["ALTER COLUMN " . implode("", $val)][] = "";
					$orig_field = $orig_fields[$field[0]];
					if (default_value($orig_field) != $default) {
						if ($orig_field["default"] !== null) {
							$alter["DROP"][] = " " . idf_escape($orig_field["default_constraint"]);
						}
						if ($default) {
							$alter["ADD"][] = "\n $default FOR $column";
						}
					}
				}
			}
		}
		if ($table == "") {
			$add = (array) $alter["ADD"];
			foreach ($foreign as $key => $val) {
				if (!is_string($key)) { // string keys hold the foreign keys of a column, appended to it above
					$add[] = "\n$val";
				}
			}
			if (!queries("CREATE TABLE " . table($name) . " (" . implode(",", $add) . "\n)")) {
				return false;
			}
		} else {
			if ($table != $name) {
				queries("EXEC sp_rename " . q(table($table)) . ", " . q($name));
			}
			if ($foreign) {
				$alter[""] = $foreign;
			}
			foreach ($alter as $key => $val) {
				if (!queries("ALTER TABLE " . table($name) . " $key" . implode(",", $val))) {
					return false;
				}
			}
		}
		$property = "@name = N'MS_Description', @level0type = N'Schema', @level0name = " . q(get_schema()) . ", @level1type = N'Table', @level1name = " . q($name);
		foreach ($comments as $key => $val) {
			list($drop, $comment2) = $val;
			$property2 = "$property, @level2type = N'Column', @level2name = " . q($key);
			if ($drop) {
				queries("EXEC sp_dropextendedproperty $property2");
			}
			if ($comment2 != "") {
				queries("EXEC sp_addextendedproperty $property2, @value = $comment2");
			}
		}
		if ($comment !== null) {
			if (idx(table_status1($name), "Comment") != "") {
				queries("EXEC sp_dropextendedproperty $property");
			}
			if ($comment != "") {
				queries("EXEC sp_addextendedproperty $property, @value = " . q($comment));
			}
		}
		return true;
	}

	function alter_indexes(string $table, $alter) {
		$index = array();
		$drop = array();
		$queries = array();
		foreach ($alter as $val) {
			if ($val[2] == "DROP") {
				if (
					$val[0] == "PRIMARY"
					|| ($val[0] == "UNIQUE" && get_val("SELECT is_unique_constraint FROM sys.indexes WHERE object_id = OBJECT_ID(" . q(table($table)) . ") AND name = " . q($val[1])))
				) {
					$drop[] = idf_escape($val[1]);
				} else {
					$index[] = idf_escape($val[1]) . " ON " . table($table);
				}
			} else {
				$queries[] = ($val[0] != "PRIMARY"
					? "CREATE $val[0] " . ($val[0] != "INDEX" ? "INDEX " : "") . idf_escape($val[1] != "" ? $val[1] : uniqid($table . "_")) . " ON " . table($table)
					: "ALTER TABLE " . table($table) . " ADD PRIMARY KEY"
				) . " (" . implode(", ", $val[2]) . ")";
			}
		}
		// drop first, a changed index keeps its name
		if ($drop) {
			array_unshift($queries, "ALTER TABLE " . table($table) . " DROP " . implode(", ", $drop));
		}
		if ($index) {
			array_unshift($queries, "DROP INDEX " . implode(", ", $index));
		}
		foreach ($queries as $query) {
			if (!queries($query)) {
				return false;
			}
		}
		return true;
	}

	function found_rows(array $table_status, array $where) {
	}

	function foreign_keys(string $table): array {
		$return = array();
		$on_actions = array("CASCADE", "NO ACTION", "SET NULL", "SET DEFAULT");
		$schema = get_schema();
		foreach (get_rows("EXEC sp_fkeys @fktable_name = " . q($table) . ", @fktable_owner = " . q($schema)) as $row) {
			$foreign_key = &$return[$row["FK_NAME"]];
			// sp_fkeys always returns the database and the schema, the other drivers leave them empty for the current ones
			$foreign_key["db"] = ($row["PKTABLE_QUALIFIER"] == DB ? "" : $row["PKTABLE_QUALIFIER"]);
			$foreign_key["ns"] = ($row["PKTABLE_OWNER"] == $schema ? "" : $row["PKTABLE_OWNER"]);
			$foreign_key["table"] = $row["PKTABLE_NAME"];
			$foreign_key["on_update"] = $on_actions[$row["UPDATE_RULE"]];
			$foreign_key["on_delete"] = $on_actions[$row["DELETE_RULE"]];
			$foreign_key["source"][] = $row["FKCOLUMN_NAME"];
			$foreign_key["target"][] = $row["PKCOLUMN_NAME"];
		}
		return $return;
	}

	function truncate_tables(array $tables): bool {
		return apply_queries("TRUNCATE TABLE", $tables);
	}

	function drop_views(array $views) {
		return queries("DROP VIEW " . implode(", ", array_map('Adminer\table', $views)));
	}

	function drop_tables(array $tables) {
		return queries("DROP TABLE " . implode(", ", array_map('Adminer\table', $tables)));
	}

	function move_tables(array $tables, array $views, string $target): bool {
		return apply_queries("ALTER SCHEMA " . idf_escape($target) . " TRANSFER", array_merge($tables, $views));
	}

	function trigger(string $name, string $table): array {
		if ($name == "") {
			return array();
		}
		$rows = get_rows(
			"SELECT s.name [Trigger],
CASE WHEN OBJECTPROPERTY(s.id, 'ExecIsInsertTrigger') = 1 THEN 'INSERT'
	WHEN OBJECTPROPERTY(s.id, 'ExecIsUpdateTrigger') = 1 THEN 'UPDATE'
	WHEN OBJECTPROPERTY(s.id, 'ExecIsDeleteTrigger') = 1 THEN 'DELETE' END [Event],
CASE WHEN OBJECTPROPERTY(s.id, 'ExecIsInsteadOfTrigger') = 1 THEN 'INSTEAD OF' ELSE 'AFTER' END [Timing],
c.text
FROM sysobjects s
JOIN syscomments c ON s.id = c.id
WHERE s.xtype = 'TR' AND s.name = " . q($name)
		); // triggers are not schema-scoped
		$return = reset($rows);
		if ($return) {
			$return["Statement"] = preg_replace('~^.+\s+AS\s+~isU', '', $return["text"]); //! identifiers, comments
		}
		return ($return ?: array());
	}

	function triggers(string $table): array {
		$return = array();
		foreach (
			get_rows("SELECT sys1.name,
CASE WHEN OBJECTPROPERTY(sys1.id, 'ExecIsInsertTrigger') = 1 THEN 'INSERT'
	WHEN OBJECTPROPERTY(sys1.id, 'ExecIsUpdateTrigger') = 1 THEN 'UPDATE'
	WHEN OBJECTPROPERTY(sys1.id, 'ExecIsDeleteTrigger') = 1 THEN 'DELETE' END [Event],
CASE WHEN OBJECTPROPERTY(sys1.id, 'ExecIsInsteadOfTrigger') = 1 THEN 'INSTEAD OF' ELSE 'AFTER' END [Timing]
FROM sysobjects sys1
JOIN sysobjects sys2 ON sys1.parent_obj = sys2.id
WHERE sys1.xtype = 'TR' AND sys2.name = " . q($table)) as $row
		) { // triggers are not schema-scoped
			$return[$row["name"]] = array($row["Timing"], $row["Event"]);
		}
		return $return;
	}

	function trigger_options(): array {
		return array(
			"Timing" => array("AFTER", "INSTEAD OF"),
			"Event" => array("INSERT", "UPDATE", "DELETE"),
			"Type" => array("AS"),
		);
	}

	function routine(string $name, string $type): array {
		// sys.sql_modules holds the whole definition, syscomments and INFORMATION_SCHEMA.ROUTINES truncate it to 4000 characters
		$definition = get_val("SELECT m.definition
FROM sys.objects o
JOIN sys.sql_modules m ON m.object_id = o.object_id
WHERE o.schema_id = SCHEMA_ID(" . q(get_schema()) . ") AND o.name = " . q($name) . " AND o.type = " . q($type == "PROCEDURE" ? "P" : "FN"));
		if (!$definition) { // the definition is NULL if the routine is created WITH ENCRYPTION
			return array();
		}
		preg_match('~^((?:[^[]|\[[^]]*])*\s+AS\s+)(?=\S)(.*)\z~isU', $definition, $match); //! comments; (?=\S) - all whitespace with U
		$header = $match[1];
		$return = array("definition" => $match[2], "fields" => array());
		foreach (
			get_rows("SELECT p.name, TYPE_NAME(p.user_type_id) [type], p.max_length, p.precision, p.scale, p.is_output
FROM sys.parameters p
JOIN sys.objects o ON p.object_id = o.object_id
WHERE o.schema_id = SCHEMA_ID(" . q(get_schema()) . ") AND o.name = " . q($name) . "
ORDER BY p.parameter_id") as $row
		) {
			$field_type = $row["type"];
			$length = type_length($field_type, $row);
			$field = array(
				"field" => preg_replace('~^@~', '', $row["name"]), // the parameters are prefixed by @
				"type" => $field_type,
				"length" => $length,
				"full_type" => $field_type . ($length != "" ? "($length)" : ""),
				"null" => true,
				"inout" => ($row["is_output"] ? "OUTPUT" : ""),
				// sys.parameters has the default only for CLR routines, T-SQL allows only a constant or NULL
				"default" => ($row["name"] != "" && preg_match('~' . preg_quote($row["name"], "~") . '\s(?:[^=,(\'@]|\([^)]*\))*=\s*(N?\'(?:[^\']|\'\')*+\'|[-+]?[\w.]+)~i', $header, $match)
					? $match[1]
					: null
				),
			);
			if ($field["field"] == "") {
				$return["returns"] = $field; // the return value of a function has no name
			} else {
				$return["fields"][] = $field;
			}
		}
		return $return;
	}

	function routines(): array {
		// the other routines, e.g. table-valued functions, can't be expressed by the form
		return get_rows("SELECT o.name SPECIFIC_NAME, o.name ROUTINE_NAME,
	CASE o.type WHEN 'P' THEN 'PROCEDURE' ELSE 'FUNCTION' END ROUTINE_TYPE, TYPE_NAME(p.user_type_id) DTD_IDENTIFIER
FROM sys.objects o
LEFT JOIN sys.parameters p ON o.object_id = p.object_id AND p.parameter_id = 0
WHERE o.schema_id = SCHEMA_ID(" . q(get_schema()) . ") AND o.type IN ('P', 'FN')
ORDER BY o.name");
	}

	function routine_languages(): array {
		return array(); // T-SQL routines have no LANGUAGE clause
	}

	function routine_options(string $routine): array {
		return array(); // the characteristics are a part of the header stripped by routine()
	}

	function routine_id(string $name, array $row): string {
		return table($name); // routines are not overloaded
	}

	function schemas(): array {
		return get_vals("SELECT name FROM sys.schemas");
	}

	function get_schema(): string {
		if ($_GET["ns"] != "") {
			return $_GET["ns"];
		}
		return get_val("SELECT SCHEMA_NAME()");
	}

	function set_schema(string $schema, ?Db $connection2 = null): bool {
		$_GET["ns"] = $schema;
		// the default schema is not changed because ALTER USER is permanent, the schema is only checked
		return !!get_val("SELECT 1 FROM sys.schemas WHERE name = " . q($schema), 0, $connection2);
	}

	function schema_comment(string $schema): string {
		return (string) get_val("SELECT CAST(value AS nvarchar(max)) FROM fn_listextendedproperty('MS_Description', 'SCHEMA', " . q($schema) . ", NULL, NULL, NULL, NULL)");
	}

	function set_schema_comment(string $schema, string $comment): bool {
		$property = "@name = N'MS_Description', @level0type = N'Schema', @level0name = " . q($schema);
		return (schema_comment($schema) == "" || queries("EXEC sp_dropextendedproperty $property"))
			&& ($comment == "" || queries("EXEC sp_addextendedproperty $property, @value = " . q($comment)))
		;
	}

	function create_sql(string $table, ?bool $auto_increment, string $style): string {
		$status = table_status1($table);
		if (is_view($status)) {
			$view = view($table);
			return "CREATE VIEW " . table($table) . " AS $view[select]";
		}
		$property = "EXEC sp_addextendedproperty @name = N'MS_Description', @level0type = N'Schema', @level0name = " . q(get_schema()) . ", @level1type = N'Table', @level1name = " . q($table);
		$comments = ($status["Comment"] != "" ? ";\n\n$property, @value = " . q($status["Comment"]) : "");
		$fields = array();
		$primary = false;
		foreach (fields($table) as $name => $field) {
			$val = process_field($field, $field);
			if ($val[6]) {
				$primary = true;
			}
			unset($val[5]); // comments are set separately
			if ($field["generated"]) {
				unset($val[1], $val[2]); // a computed column has no type and nullability
			}
			$fields[] = implode("", $val);
			if ($field["comment"] != "") {
				$comments .= ";\n\n$property, @level2type = N'Column', @level2name = " . q($name) . ", @value = " . q($field["comment"]);
			}
		}
		foreach (indexes($table) as $name => $index) {
			if (!$primary || $index["type"] != "PRIMARY") {
				$columns = array();
				foreach ($index["columns"] as $key => $val) {
					$columns[] = idf_escape($val) . ($index["descs"][$key] ? " DESC" : "");
				}
				$name = idf_escape($name);
				$fields[] = ($index["type"] == "INDEX" ? "INDEX $name" : "CONSTRAINT $name " . ($index["type"] == "UNIQUE" ? "UNIQUE" : "PRIMARY KEY")) . " (" . implode(", ", $columns) . ")";
			}
		}
		foreach (driver()->checkConstraints($table) as $name => $check) {
			$fields[] = "CONSTRAINT " . idf_escape($name) . " CHECK ($check)";
		}
		return "CREATE TABLE " . table($table) . " (\n\t" . implode(",\n\t", $fields) . "\n)$comments";
	}

	function foreign_keys_sql(string $table): string {
		$fields = array();
		foreach (foreign_keys($table) as $foreign) {
			$fields[] = ltrim(format_foreign_key($foreign));
		}
		return ($fields ? "ALTER TABLE " . table($table) . " ADD\n\t" . implode(",\n\t", $fields) . ";\n\n" : "");
	}

	function truncate_sql(string $table): string {
		return "TRUNCATE TABLE " . table($table);
	}

	function use_sql(string $database, string $style = ""): string {
		return "USE " . idf_escape($database);
	}

	/** Get SQL commands creating the exported schema
	* @param 'DROP+CREATE'|'CREATE' $style
	*/
	function use_schema_sql(string $schema, string $style): string {
		// there is nothing like search_path to select the schema, the names are qualified
		// CREATE SCHEMA must be the only command in a batch and it has no IF NOT EXISTS, dbo exists always
		$name = idf_escape($schema);
		$create = "EXEC(" . q("CREATE SCHEMA $name") . ")";
		$comment = schema_comment($schema);
		if ($comment != "") {
			// sp_addextendedproperty fails if the comment exists so it is set only in a new schema; no semicolons inside the block which the import would split
			$create = "BEGIN\n$create\nEXEC sp_addextendedproperty @name = N'MS_Description', @level0type = N'Schema', @level0name = " . q($schema) . ", @value = " . q($comment) . "\nEND";
		}
		return ($style == "DROP+CREATE" ? "DROP SCHEMA IF EXISTS $name;\n" : "") . "IF SCHEMA_ID(" . q($schema) . ") IS NULL $create";
	}

	function trigger_sql(string $table): string {
		$return = "";
		foreach (triggers($table) as $name => $trigger) {
			$return .= create_trigger(" ON " . table($table), trigger($name, $table)) . ";";
		}
		return $return;
	}

	function convert_field(array $field) {
		if ($field["type"] == "timestamp") {
			// rowversion as 0x and 16 hexadecimal digits, style 1 is ignored without converting to binary first
			return "CONVERT(varchar(18), CONVERT(binary(8), " . idf_escape($field["field"]) . "), 1)";
		}
	}

	function unconvert_field(array $field, string $return): string {
		return ($field["type"] == "timestamp" ? "CONVERT(binary(8), $return, 1)" : $return);
	}

	function support(string $feature): bool {
		return preg_match(
			'~^(check|comment|columns|database|drop_col|dump|fast_status|indexes|descidx|procedure|routine|routine_default|scheme|sql|table|transaction_ddl|trigger|view|view_trigger)$~',
			$feature
		);
	}
}
