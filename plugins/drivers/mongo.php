<?php
namespace Adminer;

add_driver("mongo", "MongoDB alpha");

if (isset($_GET["mongo"])) {
	define('Adminer\DRIVER', "mongo");

	if (class_exists('MongoDB\Driver\Manager')) {
		class Db extends SqlDb {
			public $extension = "MongoDB", $server_info = MONGODB_VERSION, $last_id;
			/** @var \MongoDB\Driver\Manager */ public $_link;
			public $_db_name;

			function attach(array $server, string $username, #[\SensitiveParameter] string $password): string {
				$options = array();
				if ($username . $password != "") {
					$options["username"] = $username;
					$options["password"] = $password;
				}
				$db = adminer()->database();
				if ($db != "") {
					$options["db"] = $db;
				}
				$auth_source = getenv("MONGO_AUTH_SOURCE");
				if (!$auth_source) {
					// users are often allowed to authenticate only against the database they can access
					$auth_source = key((array) $_SESSION["db"][DRIVER][SERVER][$username]);
				}
				if ($auth_source != "") {
					$options["authSource"] = $auth_source;
				}
				$ssl = adminer()->connectSsl();
				if ($ssl && ($ssl['cert'] || $ssl['ca'] || isset($ssl['verify']))) { // the array can hold options for other drivers only
					$options["tls"] = true;
					if ($ssl['ca']) {
						$options["tlsCAFile"] = $ssl['ca'];
					}
					if ($ssl['cert']) {
						$options["tlsCertificateKeyFile"] = $ssl['cert']; // the private key is read from the same file
					}
					if (isset($ssl['verify']) && !$ssl['verify']) {
						$options["tlsInsecure"] = true;
					}
				}
				$this->_link = new \MongoDB\Driver\Manager("mongodb://" . url_host($server["host"]) . ($server["port"] != "" ? ":$server[port]" : ""), $options);
				$result = ($options["username"]
					? $this->executeDbCommand($options["db"] ?: "admin", array('ping' => 1)) // the connection is authenticated before running the command
					: $this->executeDbCommand("admin", array('listDatabases' => 1)) // ping doesn't require authentication so it would pass even on a server requiring it
				);
				return ($result ? '' : $this->error);
			}

			function executeCommand(array $command) {
				return $this->executeDbCommand($this->_db_name, $command);
			}

			function executeDbCommand(string $db, array $command) {
				try {
					return adminer()->executeQuery("$db.runCommand(" . json_encode($command) . ")", function () use ($db, $command) {
						return $this->_link->executeCommand($db, new \MongoDB\Driver\Command($command));
					});
				} catch (\Exception $e) {
					$this->error = $e->getMessage();
					return array();
				}
			}

			/** Find documents
			* @param mixed[] $where
			* @param mixed[] $options
			* @return \MongoDB\Driver\Cursor
			* @throws \Exception
			*/
			function find(string $table, array $where, array $options) {
				if ($table == "") {
					throw new \InvalidArgumentException("Invalid collection name."); // libmongoc would abort the whole PHP process
				}
				$namespace = "$this->_db_name.$table";
				return adminer()->executeQuery("$namespace.find(" . json_encode($where) . ", " . json_encode($options) . ")", function () use ($namespace, $where, $options) {
					return $this->_link->executeQuery($namespace, new \MongoDB\Driver\Query($where, $options));
				});
			}

			function executeBulkWrite(string $namespace, \MongoDB\Driver\BulkWrite $bulk, string $counter): bool {
				try {
					$results = adminer()->executeQuery("$namespace.bulkWrite(" . $bulk->count() . " operations)", function () use ($namespace, $bulk) {
						return $this->_link->executeBulkWrite($namespace, $bulk);
					});
					$this->affected_rows = $results->$counter();
					return true;
				} catch (\Exception $e) {
					$this->error = $e->getMessage();
					return false;
				}
			}

			function query(string $query, bool $unbuffered = false) {
				return false;
			}

			function select_db(string $database): bool {
				$this->_db_name = $database;
				return true;
			}

			function quote(string $string): string {
				return json_encode($string, JSON_UNESCAPED_UNICODE);
			}
		}

		class Result {
			public $num_rows;
			private $rows = array(), $offset = 0, $types = array();

			function __construct($result) {
				foreach ($result as $item) {
					$row = array();
					foreach ($item as $key => $val) {
						if (is_a($val, 'MongoDB\BSON\Binary')) {
							$this->types[$key] = 'blob'; // 'binary' is not recognized by is_blob()
						}
						$row[$key] = ($key === '_id' ? format_id($val) : format_value($val));
					}
					$this->rows[] = $row;
					foreach ($row as $key => $val) {
						if (!isset($this->rows[0][$key])) {
							$this->rows[0][$key] = null;
						}
					}
				}
				$this->num_rows = count($this->rows);
			}

			function fetch_assoc() {
				$row = current($this->rows);
				if ($row === false) { // the row is empty if the document has none of the selected fields
					return false;
				}
				$return = array();
				foreach ($this->rows[0] as $key => $val) {
					$return[$key] = $row[$key];
				}
				next($this->rows);
				return $return;
			}

			function fetch_row() {
				$return = $this->fetch_assoc();
				if (!$return) {
					return $return;
				}
				return array_values($return);
			}

			function fetch_field(): \stdClass {
				$keys = array_keys($this->rows[0]);
				$name = $keys[$this->offset++];
				return (object) array(
					'name' => $name,
					'native_type' => $this->types[$name],
				);
			}
		}



		/** Get the displayed value
		* @param mixed $val
		* @return mixed scalar or null
		*/
		function format_value($val) {
			return (is_a($val, 'MongoDB\BSON\ObjectID') ? 'MongoDB\BSON\ObjectID("' . "$val\")" :
				(is_a($val, 'MongoDB\BSON\UTCDatetime') ? $val->toDateTime()->format('Y-m-d H:i:s') :
				(is_a($val, 'MongoDB\BSON\Binary') ? $val->getData() : //! allow downloading
				(is_a($val, 'MongoDB\BSON\Regex') ? "$val" :
				(is_object($val) || is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE | 1024) : // 1024 - JSON_PRESERVE_ZERO_FRACTION available since PHP 5.6.6
				$val))))) // MongoMinKey, MongoMaxKey
			;
		}

		/** Get the displayed _id, every value is displayed differently because it identifies the document
		* @param mixed $val
		*/
		function format_id($val): string {
			if (is_a($val, 'MongoDB\BSON\ObjectID')) {
				return format_value($val);
			}
			if (is_string($val)) {
				json_decode($val);
				if (json_last_error() && !preg_match('~^MongoDB\\\\BSON\\\\ObjectID\(~', $val)) {
					return $val;
				}
				// a string which looks like another type is quoted
			}
			return json_encode($val, JSON_UNESCAPED_UNICODE | 1024); // 1024 - JSON_PRESERVE_ZERO_FRACTION
		}

		/** Get _id from the displayed value, inverse function to format_id()
		* @return mixed
		* @throws \Exception
		*/
		function decode_id(string $val) {
			if (preg_match('~^MongoDB\\\\BSON\\\\ObjectID\("([0-9a-f]{24})"\)$~i', $val, $match)) {
				return new \MongoDB\BSON\ObjectID($match[1]);
			}
			json_decode($val);
			return (json_last_error() ? $val : decode_json($val));
		}

		/** Convert the edited value to the type of the original one, inverse function to format_value()
		* @param mixed $original
		* @return mixed
		*/
		function convert_value(string $value, $original) {
			if (is_int($original) && $value === (string) (int) $value) {
				return (int) $value;
			}
			if ((is_int($original) || is_float($original)) && is_numeric($value)) {
				return (float) $value;
			}
			if (is_bool($original) && preg_match('~^(0|1|false|true)$~', $value)) {
				return ($value == "1" || $value == "true");
			}
			if (!is_object($original) && !is_array($original)) {
				return $value;
			}
			if (is_a($original, 'MongoDB\BSON\Binary')) {
				return new \MongoDB\BSON\Binary($value, $original->getType());
			}
			if (is_a($original, 'MongoDB\BSON\ObjectID') && preg_match('~^MongoDB\\\\BSON\\\\ObjectID\("([0-9a-f]{24})"\)$~i', $value, $match)) {
				return new \MongoDB\BSON\ObjectID($match[1]);
			}
			if (is_a($original, 'MongoDB\BSON\UTCDatetime') && preg_match('~^\d+-\d+-\d+~', $value)) {
				$dateTime = new \DateTime($value, new \DateTimeZone('UTC'));
				return new \MongoDB\BSON\UTCDatetime($dateTime->getTimestamp() * 1000);
			}
			if (is_a($original, 'MongoDB\BSON\Regex') && preg_match('~^/(.*)/(\w*)$~s', $value, $match)) {
				return new \MongoDB\BSON\Regex($match[1], $match[2]);
			}
			if (is_a($original, 'MongoDB\BSON\Decimal128') && is_numeric($value)) {
				return new \MongoDB\BSON\Decimal128($value);
			}
			return decode_json($value);
		}

		/** Decode Extended JSON, e.g. {"$date": {"$numberLong": "0"}}
		* @return mixed
		* @throws \InvalidArgumentException
		*/
		function decode_json(string $json) {
			json_decode($json);
			if (json_last_error()) {
				throw new \InvalidArgumentException("Invalid value: $json");
			}
			$json = "{\"value\": $json}"; // only objects can be decoded
			$return = (class_exists('MongoDB\BSON\Document') // the functions were removed in MongoDB extension 2.0
				? \MongoDB\BSON\Document::fromJSON($json)->toPHP()
				: \MongoDB\BSON\toPHP(\MongoDB\BSON\fromJSON($json))
			);
			return $return->value;
		}

		function get_databases(bool $flush): array {
			$return = array();
			foreach (connection()->executeDbCommand("admin", array('listDatabases' => 1)) as $dbs) { // other databases refuse this command
				foreach ($dbs->databases as $db) {
					$return[] = $db->name;
				}
			}
			return $return;
		}

		function count_tables(array $databases): array {
			return array();
		}

		function tables_list(): array {
			$collections = array();
			foreach (connection()->executeCommand(array('listCollections' => 1)) as $result) {
				$collections[$result->name] = 'table';
			}
			uksort($collections, function ($a, $b) {
				// the prefix system. is reserved for MongoDB, e.g. system.views with the definitions of views
				return (preg_match('~^system\.~', $a) - preg_match('~^system\.~', $b)) ?: strcmp($a, $b);
			});
			return $collections;
		}

		function drop_databases(array $databases): bool {
			foreach (array_filter($databases, array(driver(), 'isSystem')) as $db) { // MongoDB itself refuses only admin
				connection()->error = "System database can't be dropped: $db";
				return false;
			}
			foreach ($databases as $db) {
				if (!connection()->executeDbCommand($db, array('dropDatabase' => 1))) {
					return false;
				}
			}
			return true;
		}

		function indexes(string $table, ?Db $connection2 = null): array {
			$return = array();
			foreach (connection()->executeCommand(array('listIndexes' => $table)) as $index) {
				$descs = array();
				$columns = array();
				foreach (get_object_vars($index->key) as $column => $type) {
					$descs[] = ($type == -1 ? '1' : null);
					$columns[] = $column;
				}
				$return[$index->name] = array(
					"type" => ($index->name == "_id_" ? "PRIMARY" : (isset($index->unique) ? "UNIQUE" : "INDEX")),
					"columns" => $columns,
					"lengths" => array(),
					"descs" => $descs,
				);
			}
			if (!$return) {
				// views have no indexes, without this the documents would be identified by all fields but their types are not known
				foreach (connection()->executeCommand(array('listCollections' => 1, 'filter' => array('name' => $table, 'type' => 'view'))) as $view) {
					$return["_id_"] = array("type" => "PRIMARY", "columns" => array("_id"), "lengths" => array(), "descs" => array(null));
				}
			}
			return $return;
		}

		function fields(string $table): array {
			$driver = driver();
			$fields = fields_from_edit();
			if (!$fields) {
				$result = $driver->select($table, array("*"), array(), array(), array(), 10);
				if ($result) {
					while ($row = $result->fetch_assoc()) {
						foreach ($row as $key => $val) {
							$row[$key] = null;
							$fields[$key] = array(
								"field" => $key,
								"type" => "string",
								"null" => ($key != $driver->primary),
								"auto_increment" => ($key == $driver->primary),
								"privileges" => array(
									"insert" => 1,
									"select" => 1,
									"update" => 1,
									"where" => 1,
									"order" => 1,
								),
							);
						}
					}
				}
			}
			return $fields;
		}

		function found_rows(array $table_status, array $where) {
			$where = where_to_query($where);
			$result = ($where !== null ? connection()->executeCommand(array('count' => $table_status['Name'], 'query' => (object) $where)) : null);
			return ($result ? $result->toArray()[0]->n : null);
		}

		/** Convert the condition created by where() and selectSearchProcess() to a filter
		* @return mixed[]|null null if the condition is not understood
		*/
		function sql_query_where_parser(string $queryWhere): ?array {
			if ($queryWhere == "") { // whole result without a search; WHERE without a condition is refused
				return array();
			}
			$queryWhere = preg_replace('~^\s*WHERE\s+~', "", $queryWhere);
			$offset = 0;
			$return = where_parse($queryWhere, $offset);
			return ($offset == strlen($queryWhere) ? $return : null);
		}

		/** Parse conditions joined by AND or OR, the values are JSON strings which can contain the operators and parentheses
		* @return mixed[]|null
		*/
		function where_parse(string $query, int &$offset): ?array {
			$type = "";
			$parts = array();
			do {
				if (substr($query, $offset, 1) == "(") {
					$offset++;
					$part = where_parse($query, $offset);
					if (substr($query, $offset, 1) != ")") {
						return null;
					}
					$offset++;
				} else {
					if (!preg_match('~(?:[^"()]|\(\w+\)|"(?:[^"\\\\]|\\\\.)*+")+?(?=\s+(?:AND|OR)\s|\)|\z)~A', $query, $match, 0, $offset)) { // \(\w+\) - operators like (f)=
						return null;
					}
					$offset += strlen($match[0]);
					$part = where_condition(trim($match[0]));
				}
				if ($part === null) {
					return null;
				}
				$parts[] = $part;
				if (!preg_match('~\s+(AND|OR)\s+~A', $query, $match, 0, $offset)) {
					break;
				}
				if ($type && $type != $match[1]) { // mixed AND and OR without parentheses
					return null;
				}
				$type = $match[1];
				$offset += strlen($match[0]);
			} while (true);
			return (count($parts) == 1 ? $parts[0] : array('$' . strtolower($type) => $parts));
		}

		/** Get value from an expression created by Db::quote()
		* @param string|mixed[]|\stdClass $expression array or object from the json function
		* @return mixed null for expressions which are not values, e.g. NULL
		* @throws \Exception
		*/
		function unquote($expression) {
			if (!is_string($expression)) {
				return decode_json(json_encode($expression, 1024)); // 1024 - JSON_PRESERVE_ZERO_FRACTION; format_value() displays Extended JSON
			}
			$return = json_decode($expression, true);
			return (json_last_error() ? null : $return);
		}

		/** Convert conditions joined by AND to a filter
		* @param list<string> $where
		* @return mixed[]|null null if a condition is not understood
		*/
		function where_to_query(array $where): ?array {
			$return = array();
			foreach ($where as $expression) {
				$condition = sql_query_where_parser($expression);
				if ($condition === null) { // ignoring it would return other documents
					connection()->error = "Unsupported condition: $expression";
					return null;
				}
				$return['$and'][] = $condition;
			}
			return $return;
		}

		/** Convert one condition "column operator value" to a filter
		* @return mixed[]|null null if the condition is not understood
		*/
		function where_condition(string $expression): ?array {
			if ($expression == "1 = 0") { // created by selectSearchProcess()
				return array('_id' => array('$in' => array()));
			}
			if (preg_match('~^(.+) IS NULL$~s', $expression, $match)) { // created by where(), matches also documents without the field
				return array($match[1] => null);
			}
			$operators = implode("|", array_map('preg_quote', adminer()->operators()));
			if (!preg_match("~^(.+?) ($operators) (\"(?:[^\"\\\\]|\\\\.)*+\")\$~s", $expression, $match)) {
				return null;
			}
			list(, $col, $op, $val) = $match;
			$val = unquote($val);
			if (!is_string($val)) {
				return null;
			}
			if ($col == "_id" && preg_match('~^[!<=>]+$~', $op)) {
				try {
					$val = decode_id($val);
				} catch (\Exception $e) { // e.g. {"$oid": ""}
					return null;
				}
			} elseif (preg_match('~^\(f\)(.+)~', $op, $match)) {
				$val = (float) $val;
				$op = $match[1];
			} elseif (preg_match('~^\(date\)(.+)~', $op, $match)) {
				$dateTime = date_create($val, new \DateTimeZone('UTC')); // format_value() displays UTC
				if (!$dateTime) {
					return null;
				}
				$val = new \MongoDB\BSON\UTCDatetime($dateTime->getTimestamp() * 1000);
				$op = $match[1];
			}
			$ops = array('=' => '$eq', '!=' => '$ne', '>' => '$gt', '<' => '$lt', '>=' => '$gte', '<=' => '$lte', 'regex' => '$regex');
			return (isset($ops[$op]) ? array($col => array($ops[$op] => $val)) : null);
		}
	}



	class Driver extends SqlDriver {
		static $extensions = array("MongoDB");
		static $jush = "mongo";

		public $insertFunctions = array("json");

		public $primary = "_id";

		function operators(?array $tableStatus): array {
			return array(
				"=",
				"!=",
				">",
				"<",
				">=",
				"<=",
				"regex",
				"(f)=",
				"(f)!=",
				"(f)>",
				"(f)<",
				"(f)>=",
				"(f)<=",
				"(date)=",
				"(date)!=",
				"(date)>",
				"(date)<",
				"(date)>=",
				"(date)<=",
			);
		}

		static function connect(string $server, string $username, #[\SensitiveParameter] string $password) {
			if ($server == "") {
				$server = "localhost:27017";
			}
			return parent::connect($server, $username, $password);
		}

		function select(string $table, array $select, array $where, array $group, array $order = array(), int $limit = 1, ?int $page = 0, bool $print = false) {
			$select = ($select == array("*")
				? array()
				: array_fill_keys($select, 1)
			);
			if (count($select) && !isset($select['_id'])) {
				$select['_id'] = 0;
			}
			$where = where_to_query($where);
			if ($where === null) {
				return false;
			}
			$sort = array();
			foreach ($order as $val) {
				$val = preg_replace('~ DESC$~', '', $val, 1, $count);
				$sort[$val] = ($count ? -1 : 1);
			}
			$options = array('projection' => $select, 'sort' => $sort);
			if ($limit) { // 0 - all rows, used by export
				$options['limit'] = $limit;
				$options['skip'] = $page * $limit;
			}
			try {
				return new Result($this->conn->find($table, $where, $options));
			} catch (\Exception $e) {
				$this->conn->error = $e->getMessage();
				return false;
			}
		}

		function update(string $table, array $set, string $queryWhere, int $limit = 0, string $separator = "\n") {
			$where = sql_query_where_parser($queryWhere);
			if ($where === null) { // ignoring a part of the condition would modify other documents
				$this->conn->error = "Unsupported condition: $queryWhere";
				return false;
			}
			$bulk = new \MongoDB\Driver\BulkWrite(array());
			if (isset($set['_id'])) {
				unset($set['_id']);
			}
			$affected = 0;
			try {
				$documents = $this->conn->find($table, $where, array('limit' => $limit));
				$documents->setTypeMap(array('root' => 'array'));
				foreach ($documents as $document) {
					// the form sends all fields as strings, save only the changed ones and preserve their types
					$update = $this->getChanges($document, $set);
					if ($update) {
						$bulk->update(array('_id' => $document['_id']), $update);
					}
					$affected++;
				}
			} catch (\Exception $e) {
				$this->conn->error = $e->getMessage();
				return false;
			}
			$return = (!count($bulk) || $this->conn->executeBulkWrite($this->conn->_db_name . ".$table", $bulk, 'getMatchedCount'));
			$this->conn->affected_rows = $affected; // including the unchanged documents, insertUpdate() inserts the row if nothing was affected
			return $return;
		}

		/** Get update operators
		* @param mixed[] $document
		* @param mixed[] $set
		* @return mixed[]
		*/
		private function getChanges(array $document, array $set): array {
			$return = array();
			foreach ($set as $key => $value) {
				$value = unquote($value);
				$original = idx($document, $key);
				$operator = '$set';
				if ($value === null) { // NULL and other expressions
					if ($original === null) {
						continue;
					}
					$operator = '$unset';
					$value = 1;
				} elseif (is_string($value) && $original !== null) {
					$text = format_value($original);
					$text = (string) (is_bool($text) ? +$text : $text);
					if (!is_utf8($text)) { // binary data can't be displayed in the form so it sends an empty string
						continue;
					}
					if (strpos($text, "\r") === false) {
						$value = str_replace("\r\n", "\n", $value); // browsers send \r\n
					}
					if ($value === $text || ($original === false && $value == "")) { // false is displayed as 0 in edit and as an empty string in select
						continue;
					}
					$value = convert_value($value, $original);
				}
				if (preg_match('~^\$|\.~', $key)) { // would be treated as an operator or a path to a nested field
					throw new \InvalidArgumentException("Unsupported field name: $key");
				}
				$return[$operator][$key] = $value;
			}
			return $return;
		}

		function delete(string $table, string $queryWhere, int $limit = 0) {
			$db = $this->conn->_db_name;
			$where = sql_query_where_parser($queryWhere);
			if ($where === null) {
				$this->conn->error = "Unsupported condition: $queryWhere";
				return false;
			}
			$bulk = new \MongoDB\Driver\BulkWrite(array());
			$bulk->delete($where, array('limit' => $limit));
			return $this->conn->executeBulkWrite("$db.$table", $bulk, 'getDeletedCount');
		}

		function insert(string $table, array $set) {
			$db = $this->conn->_db_name;
			$bulk = new \MongoDB\Driver\BulkWrite(array());
			try {
				foreach ($set as $key => $value) {
					$value = unquote($value);
					if ($value === null) { // NULL and other expressions
						unset($set[$key]); // the field is not created at all
					} else {
						$set[$key] = $value;
					}
				}
				if ($set['_id'] === '') {
					unset($set['_id']);
				} elseif (is_string($set['_id'])) {
					$set['_id'] = decode_id($set['_id']);
				}
				$bulk->insert($set);
			} catch (\Exception $e) {
				$this->conn->error = $e->getMessage();
				return false;
			}
			return $this->conn->executeBulkWrite("$db.$table", $bulk, 'getInsertedCount');
		}

		function isSystem(string $db, string $schema = ""): bool {
			return in_array($db, array("admin", "config", "local"));
		}
	}



	function table(string $idf): string {
		return $idf;
	}

	function idf_escape(string $idf): string {
		return $idf;
	}

	function limit(string $query, string $where, int $limit, int $offset = 0, string $separator = " "): string {
		return " $query$where" . ($limit ? $separator . "LIMIT $limit" . ($offset ? " OFFSET $offset" : "") : "");
	}

	function limit1(string $table, string $query, string $where, string $separator = "\n"): string {
		return limit($query, $where, 1, 0, $separator);
	}

	function table_status(string $name = "", bool $fast = false): array {
		$return = array();
		foreach (($name != "" ? array($name => 1) : tables_list()) as $table => $type) {
			$return[$table] = array("Name" => $table, "Engine" => "");
		}
		return $return;
	}

	function create_database(string $db, string $collation) {
		return true;
	}

	function rename_database(string $name, string $collation): bool {
		connection()->error = "MongoDB can't rename a database.";
		return false;
	}

	function last_id($result) {
		return connection()->last_id;
	}

	function error(): string {
		return h(connection()->error);
	}

	function collations(): array {
		return array();
	}

	function logged_user(): string {
		$credentials = adminer()->credentials();
		return $credentials[1];
	}

	function alter_indexes(string $table, $alter) {
		foreach (array_reverse($alter) as $val) { // drop first, a changed index keeps its name
			list($type, $name, $set) = $val;
			if ($set == "DROP") {
				$command = array('dropIndexes' => $table, 'index' => $name);
			} else {
				$columns = array();
				foreach ($set as $column) {
					$column = preg_replace('~ DESC$~', '', $column, 1, $count);
					$columns[$column] = ($count ? -1 : 1);
				}
				$command = array('createIndexes' => $table, 'indexes' => array(array(
					'key' => $columns,
					'name' => ($name != "" ? $name : uniqid($table . "_")),
					'unique' => ($type == "UNIQUE"),
					//! sparse
				)));
			}
			if (!connection()->executeCommand($command)) {
				return false;
			}
		}
		return true;
	}

	function support(string $feature): bool {
		return preg_match("~database|indexes|descidx~", $feature);
	}

	function db_collation(string $db, array $collations) {
	}

	function information_schema(string $db) {
	}

	function is_view(array $table_status): bool {
		return false;
	}

	function convert_field(array $field) {
	}

	function unconvert_field(array $field, string $return): string {
		return $return;
	}

	function foreign_keys(string $table): array {
		return array();
	}

	function fk_support(array $table_status) {
	}

	function alter_table(string $table, string $name, array $fields, array $foreign, ?string $comment, string $engine, string $collation, string $auto_increment, ?array $partitioning) {
		if ($table == "") {
			return connection()->executeCommand(array('create' => $name));
		}
	}

	function drop_tables(array $tables) {
		foreach ($tables as $table) {
			if (!connection()->executeCommand(array('drop' => $table))) {
				return false;
			}
		}
		return true;
	}

	function truncate_tables(array $tables): bool {
		foreach ($tables as $table) {
			$bulk = new \MongoDB\Driver\BulkWrite(array());
			$bulk->delete(array());
			if (!connection()->executeBulkWrite(connection()->_db_name . ".$table", $bulk, 'getDeletedCount')) {
				return false;
			}
		}
		return true;
	}
}
