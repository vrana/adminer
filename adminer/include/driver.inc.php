<?php
namespace Adminer;

/** Add or overwrite a driver */
function add_driver(string $id, string $name): void {
	SqlDriver::$drivers[$id] = $name;
}

/** Get driver name */
function get_driver(string $id): ?string {
	return SqlDriver::$drivers[$id];
}

abstract class SqlDriver {
	/** @var ?Driver */ static $instance;
	/** @var string[] */ static $drivers = array(); // all available drivers
	/** @var list<string> */ static $extensions = array(); // possible extensions in the current driver
	/** @var string */ static $jush; // JUSH identifier
	/** @var bool */ static $passwords = true; // false in databases without passwords, they can be protected only by a plugin

	/** @var list<string> */ static $serverSchemes = array(); // URL schemes allowed in the server name
	/** @var list<int> */ static $serverPorts = array(); // privileged ports used by the protocol of the driver
	/** @var bool */ static $serverSocket = false; // the server name can specify a socket
	/** @var bool */ static $serverPath = false; // the server name can contain a path
	/** @var bool */ static $serverFile = false; // the server name is a path to a file, not an address

	/** @var Db */ protected $conn;
	/** @var int[][] */ protected $types = array(); // [$group => [$type => $maximum_unsigned_length, ...], ...]
	/** @var string */ public $delimiter = ";"; // string separating queries, it is used also as a regular expression
	/** @var string[] */ public $insertFunctions = array(); // ["$type|$type2" => "$function/$function2"] functions used in edit and insert
	/** @var string[] */ public $editFunctions = array(); // ["$type|$type2" => "$function/$function2"] functions used in edit only
	/** @var list<string> */ public $unsigned = array(); // number variants
	/** @var string */ public $fulltextOperator = "AGAINST"; // printed in the fulltext search box
	/** @var list<string> */ public $functions = array(); // functions used in select
	/** @var list<string> */ public $grouping = array(); // grouping functions used in select
	/** @var string */ public $onActions = "RESTRICT|NO ACTION|CASCADE|SET NULL|SET DEFAULT"; // used in foreign_keys()
	/** @var list<string> */ public $partitionBy = array(); // supported partitioning types
	/** @var string */ public $inout = "IN|OUT|INOUT"; // used in routines
	/** @var string */ public $enumLength = "'(?:''|[^'\\\\]|\\\\.)*'"; // regular expression for parsing enum lengths
	/** @var list<string> */ public $generated = array(); // allowed types of generated columns
	/** @var string */ public $primary = ""; // name of the field identifying a row in drivers without a schema, they compute the fields from the data
	/** @var string */ public $query = ""; // query executed by the last select(), the callers not printing it can print it later

	/** Get the JUSH module of the driver; plugin drivers are not compiled so they carry it inline
	* @return string JavaScript code, empty if the module is merged into jush.js
	*/
	static function jushModule(): string {
		return "";
	}

	/** Get JavaScript expression creating the autocompleter of the query <textarea>, empty if the driver has none
	* @param TableStatus[] $tables
	* @param list<string>|null $statements statements offered at the beginning of a query, null for all
	*/
	static function jushAutocomplete(array $tables, ?array $statements): string {
		$tablesColumns = array();
		foreach ($tables as $table => $status) {
			if (!$status["dependent"]) {
				$tablesColumns[$table] = array();
			}
		}
		foreach (driver()->allFields() as $table => $fields) {
			foreach ($fields as $field) {
				$tablesColumns[$table][] = $field["field"];
			}
		}
		return "jush.autocompleteSql('" . idf_escape("") . "', " . json_encode($tablesColumns) . ", " . json_encode($statements) . ")";
	}

	/** Connect to the database
	* @return Db|string string for error
	*/
	static function connect(string $server, string $username, #[\SensitiveParameter] string $password) {
		if (static::$serverFile) {
			$parts = server_parts(array("path" => $server)); // the driver verifies the file itself
		} else {
			$parts = parse_server($server);
			if (
				!$parts
				|| ($parts["scheme"] && !in_array($parts["scheme"], static::$serverSchemes))
				|| ($parts["socket"] && !static::$serverSocket)
				|| ($parts["path"] && !static::$serverPath)
				|| (substr($parts["host"], 0, 1) == "/" && !static::$serverSocket) // socket directory
			) {
				return lang('Invalid server.');
			}
			if (
				$parts["port"] != ""
				&& ($parts["port"] > 65535 || ($parts["port"] < 1024 && !in_array($parts["port"], static::$serverPorts)))
			) {
				return lang('Connecting to privileged ports is not allowed.');
			}
		}
		$connection = new Db;
		return ($connection->attach($parts, $username, $password) ?: $connection);
	}

	/** Forget the logged user */
	static function disconnect(): void {
	}

	/** Create object for performing database operations */
	function __construct(Db $connection) {
		$this->conn = $connection;
	}

	/** Get all types
	* @return int[] [$type => $maximum_unsigned_length, ...]
	*/
	function types(): array {
		return call_user_func_array('array_merge', array_values($this->types));
	}

	/** Get structured types
	* @return array<list<string>|string> [$description => [$type, ...], ...], a value which is not an array is a type without a description
	*/
	function structuredTypes(): array {
		return array_map('array_keys', $this->types);
	}

	/** Get enum values
	* @param Field $field
	* @return string|void
	*/
	function enumLength(array $field) {
	}

	/** Function used to convert the value inputted by user
	* @param Field $field
	* @return string|void
	*/
	function unconvertFunction(array $field) {
	}

	/** Select data from table
	* @param list<string> $select result of adminer()->selectColumnsProcess()[0]
	* @param list<string> $where result of adminer()->selectSearchProcess()
	* @param list<string> $group result of adminer()->selectColumnsProcess()[1]
	* @param list<string> $order result of adminer()->selectOrderProcess()
	* @param int $limit result of adminer()->selectLimitProcess()
	* @param int $page index of page starting at zero
	* @param bool $print whether to print the query
	* @return Result|bool
	* @uses $_GET["next"] drivers with support("cursor") ignore $page, they get the cursor of the selected page here and set it to the cursor of the following page, "" if there is none
	*/
	function select(string $table, array $select, array $where, array $group, array $order = array(), int $limit = 1, ?int $page = 0, bool $print = false) {
		$is_group = (count($group) < count($select));
		$query = adminer()->selectQueryBuild($select, $where, $group, $order, $limit, $page);
		if (!$query) {
			$query = "SELECT" . limit(
				($_GET["page"] != "last" && $limit && $group && $is_group && JUSH == "sql" ? "SQL_CALC_FOUND_ROWS " : "") . implode(", ", $select) . "\nFROM " . table($table),
				($where ? "\nWHERE " . implode(" AND ", $where) : "") . ($group && $is_group ? "\nGROUP BY " . implode(", ", $group) : "") . ($order ? "\nORDER BY " . implode(", ", $order) : ""),
				$limit,
				($page ? $limit * $page : 0),
				"\n"
			);
		}
		$this->query = $query;
		$start = microtime(true);
		// export gets all rows and doesn't print the query so nothing runs another query (e.g. SHOW WARNINGS) before fetching them
		$return = $this->conn->query($query, (!$limit && !$print ? 1 : 0)); // 1 - MYSQLI_USE_RESULT, unbuffered
		if ($print) {
			echo adminer()->selectQuery($query, $start, !$return);
		}
		return $return;
	}

	/** Delete data from table
	* @param string $queryWhere " WHERE ..."
	* @param int $limit 0 or 1
	* @return Result|bool
	*/
	function delete(string $table, string $queryWhere, int $limit = 0) {
		$query = "FROM " . table($table);
		return queries("DELETE" . ($limit ? limit1($table, $query, $queryWhere) : " $query$queryWhere"));
	}

	/** Update data in table
	* @param string[] $set escaped columns in keys, quoted data in values
	* @param string $queryWhere " WHERE ..."
	* @param int $limit 0 or 1
	* @return Result|bool
	*/
	function update(string $table, array $set, string $queryWhere, int $limit = 0, string $separator = "\n") {
		$values = array();
		foreach ($set as $key => $val) {
			$values[] = "$key = $val";
		}
		$query = table($table) . " SET$separator" . implode(",$separator", $values);
		return queries("UPDATE" . ($limit ? limit1($table, $query, $queryWhere, $separator) : " $query$queryWhere"));
	}

	/** Insert data into table
	* @param string[] $set escaped columns in keys, quoted data in values
	* @return Result|bool
	*/
	function insert(string $table, array $set) {
		return queries("INSERT INTO " . table($table) . ($set
			? " (" . implode(", ", array_keys($set)) . ")\nVALUES (" . implode(", ", $set) . ")"
			: " DEFAULT VALUES"
		) . $this->insertReturning($table));
	}

	/** Get RETURNING clause for INSERT queries (PostgreSQL specific) */
	function insertReturning(string $table): string {
		return "";
	}

	/** Insert or update data in table
	* @param list<string[]> $rows of arrays with escaped columns in keys and quoted data in values
	* @param int[] $primary column names in keys
	* @return Result|bool
	*/
	function insertUpdate(string $table, array $rows, array $primary) {
		// drivers supporting an atomic upsert override this, the others update the row and insert it if nothing was updated
		foreach ($rows as $set) {
			$where = array();
			foreach ($set as $key => $val) {
				if (isset($primary[idf_unescape($key)])) {
					$where[] = "$key = $val";
				}
			}
			if (
				!($where && $this->update($table, $set, " WHERE " . implode(" AND ", $where)) && $this->conn->affected_rows)
				&& !$this->insert($table, $set)
			) {
				return false;
			}
		}
		return true;
	}

	/** Begin transaction
	* @return bool
	*/
	function begin() {
		remember_query("BEGIN");
		return $this->conn->begin();
	}

	/** Commit transaction
	* @return bool
	*/
	function commit() {
		remember_query("COMMIT");
		return $this->conn->commit();
	}

	/** Rollback transaction
	* @return bool
	*/
	function rollback() {
		remember_query("ROLLBACK");
		return $this->conn->rollback();
	}

	/** Return query with a timeout
	* @param int $timeout seconds
	* @return string|void null if the driver doesn't support query timeouts
	*/
	function slowQuery(string $query, int $timeout) {
	}

	/** Get operators usable in select
	* @param ?TableStatus $tableStatus null in the search through all tables
	* @return list<string> a list for a single table must be a superset of the general one
	*/
	function operators(?array $tableStatus): array {
		return array();
	}

	/** Convert column to be searchable
	* @param string $idf escaped column name
	* @param array{op:string, val:string} $val
	* @param Field $field
	*/
	function convertSearch(string $idf, array $val, array $field): string {
		return $idf;
	}

	/** Convert value returned by database to actual value
	* @param array{type: string} $field
	*/
	function value(?string $val, array $field): ?string {
		return (method_exists($this->conn, 'value') ? $this->conn->value($val, $field) : $val);
	}

	/** Quote binary string */
	function quoteBinary(string $s): string {
		return q($s);
	}

	/** Get SQL computing the hexadecimal MD5 of a column, used to identify a row by a value too long for the URL
	* @param Field $field
	* @return string|void null if the column can't be hashed
	*/
	function md5(string $column, array $field) {
	}

	/** Get type name of a result column in the same vocabulary as Field::type
	* @param ResultField $field result of Result::fetch_field()
	* @return string "" if unknown
	*/
	function typeName(\stdClass $field): string {
		// the drivers whose extensions report something else override this method
		return (isset($field->native_type) ? $field->native_type : "");
	}

	/** Get warnings about the last command
	* @return string|void HTML
	*/
	function warnings() {
	}

	/** Get the line of the last error in the query
	* @return int counted from 1, 0 if unknown
	*/
	function errorLine(string $query): int {
		return 0;
	}

	/** Get help link for table
	* @return string|void relative URL
	*/
	function tableHelp(string $name, bool $is_view = false) {
	}

	/** Get tables this table inherits from
	* @return list<array{table: string, ns: string}>
	*/
	function inheritsFrom(string $table): array {
		return array();
	}

	/** Get inherited tables
	* @return list<array{table: string, ns: string}>
	*/
	function inheritedTables(string $table): array {
		return array();
	}

	/** Get partitions info
	* @return Partitions
	*/
	function partitionsInfo(string $table): array {
		return array();
	}

	/** Check if C-style escapes are supported */
	function hasCStyleEscapes(): bool {
		return false;
	}

	/** Check whether found_rows() is only an estimate which should be recounted in small tables */
	function hasEstimatedRows(): bool {
		return false;
	}

	/** Check whether a database or schema belongs to the system */
	function isSystem(string $db, string $schema = ""): bool {
		return information_schema($db, $schema);
	}

	/** Get regular expression matching the start of a line comment; must not match an empty string */
	function lineComment(): string {
		return "--";
	}

	/** Get regular expression matching the start of a block comment ignored by the server */
	function blockComment(): string {
		return '/\*';
	}

	/** Get regular expression matching the start of a comment or a quoted string or identifier */
	function quoteStart(): string {
		return "['\"]|" . $this->blockComment() . "|" . $this->lineComment();
	}

	/** Get regular expression matching the end of what quoteStart() found, with escape sequences in the first group */
	function quoteEnd(string $start): string {
		return ($start == '/*' ? '\*/'
			: (preg_match("(^" . $this->lineComment() . ")", $start) ? "\n"
			: preg_quote($start) . ($this->hasCStyleEscapes() ? '|(\\\\.)' : '')))
		;
	}

	/** Get supported engines
	* @return list<string>
	*/
	function engines(): array {
		return array();
	}

	/** Check whether table supports indexes
	* @param TableStatus $table_status
	*/
	function supportsIndex(array $table_status): bool {
		return !is_view($table_status);
	}

	/** Check whether table indexes can be altered
	* @param TableStatus $table_status
	*/
	function supportsAlterIndex(array $table_status): bool {
		return true;
	}

	/** Check whether the table definition can be altered
	* @param TableStatus $tableStatus
	*/
	function supportsAlterTable(array $tableStatus): bool {
		return true;
	}

	/** Return list of supported index algorithms, first one is default
	 * @param TableStatus $tableStatus
	 * @return list<string>
	 */
	function indexAlgorithms(array $tableStatus): array {
		return array();
	}

	/** Get operator classes usable in indexes
	* @return list<string>
	*/
	function indexOpclasses(): array {
		return array();
	}

	/** Get tables used internally by a table
	* @return list<array{table: string, ns: string}>
	*/
	function shadowTables(string $table): array {
		return array();
	}

	/** Get triggers executing a trigger function
	* @return list<array{ns: string, table: string, trigger: string}>
	*/
	function routineTriggers(string $name): array {
		return array();
	}

	/** Get a condition for a fulltext search
	* @param string $name index name
	* @param Index $index
	*/
	function fulltextSql(string $name, array $index, string $query, bool $boolean): string {
		return "MATCH (" . implode(", ", array_map('Adminer\idf_escape', $index["columns"])) . ") AGAINST ("
			. q($query) . ($boolean ? " IN BOOLEAN MODE" : "") . ")";
	}

	/** Get defined check constraints
	* @return string[] [$name => $clause]
	*/
	function checkConstraints(string $table): array {
		// MariaDB contains CHECK_CONSTRAINTS.TABLE_NAME, MySQL and PostrgreSQL not
		return get_key_vals("SELECT c.CONSTRAINT_NAME, CHECK_CLAUSE
FROM INFORMATION_SCHEMA.CHECK_CONSTRAINTS c
JOIN INFORMATION_SCHEMA.TABLE_CONSTRAINTS t
	ON c.CONSTRAINT_SCHEMA = t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME = t.CONSTRAINT_NAME" . ($this->conn->flavor == 'maria' ? " AND c.TABLE_NAME = " . q($table) : "") . "
WHERE c.CONSTRAINT_SCHEMA = " . q($_GET["ns"] != "" ? $_GET["ns"] : DB) . "
AND t.TABLE_NAME = " . q($table) . (JUSH == "pgsql" ? "
AND CHECK_CLAUSE NOT LIKE '% IS NOT NULL'" : ""), $this->conn); // ignore default IS NOT NULL checks in PostrgreSQL
	}

	/** Get all fields in the current schema
	* @return array<list<array{field:string, null:bool, type:string, length:?numeric-string}>> optionally also 'primary'
	*/
	function allFields(): array {
		$return = array();
		if (JUSH != 'sql' && JUSH != 'mssql') { // the other core drivers override it
			foreach (tables_list() as $table => $type) {
				$return[$table] = array_values(fields($table));
			}
		} elseif (DB != "") {
			// 'primary' is the column name or null because PostgreSQL returns booleans as 't' and 'f' (both truthy) and MS SQL doesn't support them in SELECT
			foreach (
				get_rows("SELECT c.TABLE_NAME AS tab, c.COLUMN_NAME AS field, c.IS_NULLABLE AS nullable,
	c.DATA_TYPE AS type, c.CHARACTER_MAXIMUM_LENGTH AS length,
	" . (JUSH == 'sql' ? "c.COLUMN_KEY = 'PRI'" : "k.COLUMN_NAME") . " AS " . idf_escape("primary") . "
FROM INFORMATION_SCHEMA.COLUMNS c" . (JUSH == 'sql' ? "" : "
LEFT JOIN INFORMATION_SCHEMA.TABLE_CONSTRAINTS t ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME AND t.CONSTRAINT_TYPE = 'PRIMARY KEY'
LEFT JOIN INFORMATION_SCHEMA.KEY_COLUMN_USAGE k
	ON t.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND t.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND c.TABLE_SCHEMA = k.TABLE_SCHEMA AND c.TABLE_NAME = k.TABLE_NAME AND c.COLUMN_NAME = k.COLUMN_NAME") . "
WHERE c.TABLE_SCHEMA = " . q($_GET["ns"] != "" ? $_GET["ns"] : DB) . "
ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION", $this->conn) as $row
			) {
				$row["null"] = ($row["nullable"] == "YES");
				$return[$row["tab"]][] = $row;
			}
		}
		return $return;
	}
}
