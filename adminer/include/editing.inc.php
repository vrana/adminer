<?php
namespace Adminer;

// This file is not used in Adminer Editor.

/** Print select result
* @param Result $result
* @param string[] $orgtables
* @param int|numeric-string $limit
* @param-out int $limit the number of printed rows
* @param bool $edit allow modifying the values by Ctrl+click, the caller must print the result inside a form
* @param-out bool $edit whether at least one value can be modified
* @return string[] $orgtables
*/
function print_select_result($result, ?Db $connection2 = null, array $orgtables = array(), &$limit = 0, &$edit = false): array {
	// the same table can be joined more than once so everything is keyed by the alias, not by the original table
	$links = array(); // colno => alias - create links from these columns
	$indexes = array(); // alias => array(column => colno) - primary keys
	$columns = array(); // alias => array(column => ) - not selected columns in primary key
	$tables = array(); // alias => orgtable
	$primary = array(); // orgtable => array(column => ) - primary key of each table, the aliases share it
	$editable = array(); // colno => array(alias, orgname, is_text) - columns which can be modified
	$types = array(); // colno => type name - used to display the value
	$return = array(); // table => orgtable - mapping to use in EXPLAIN
	$modify = $edit; // $edit is used also for the output value
	$edit = false;
	for ($i=0; (!$limit || $i < $limit) && is_array($row = $result->fetch_row()); $i++) { // a row without columns is an empty array
		if (!$i) {
			echo "<div class='scrollable'>\n";
			echo "<table class='nowrap odds'" . ($modify
				? on('click', 'tableClick') . on('dblclick', 'tableClick') . on('keydown', 'editingKeydown')
				: ""
			) . ">\n";
			echo "<thead><tr>";
			for ($j=0; $j < count($row); $j++) {
				$field = $result->fetch_field();
				$name = $field->name;
				$table = (isset($field->table) ? $field->table : "");
				$orgtable = (isset($field->orgtable) ? $field->orgtable : "");
				$orgname = (isset($field->orgname) ? $field->orgname : $name);
				$type_name = driver()->typeName($field);
				if ($orgtables && JUSH == "sql") { // MySQL EXPLAIN
					$links[$j] = ($name == "table" ? "table=" : ($name == "possible_keys" ? "indexes=" : null));
				} elseif ($orgtable != "") {
					$alias = ($table != "" ? $table : $orgtable); // the drivers not reporting the alias can't tell the aliases apart
					if ($table != "") {
						$return[$table] = $orgtable;
					}
					if (!isset($indexes[$alias])) {
						if (!isset($primary[$orgtable])) {
							// find primary key in each table
							$primary[$orgtable] = array();
							foreach (indexes($orgtable, $connection2) as $index) {
								if ($index["type"] == "PRIMARY") {
									$primary[$orgtable] = array_flip($index["columns"]);
									break;
								}
							}
						}
						$tables[$alias] = $orgtable;
						$indexes[$alias] = $primary[$orgtable];
						$columns[$alias] = $primary[$orgtable];
					}
					if (isset($columns[$alias][$orgname])) {
						unset($columns[$alias][$orgname]);
						$indexes[$alias][$orgname] = $j;
						$links[$j] = $alias;
					} elseif ($modify && isset($field->orgname) && $field->db == DB && !is_blob(array("type" => $type_name))) {
						// the value can be identified only by the drivers reporting the original names, in practice only MySQLi
						$editable[$j] = array($alias, $orgname, preg_match('~text|json|lob~', $type_name));
					}
				}
				$types[$j] = $type_name;
				echo "<th title='" . h(trim(($orgtable != "" ? "$orgtable.$orgname" : ($field->name != $orgname ? $orgname : "")) . " " . $type_name)) . "'>" . h($name)
					. ($orgtables ? doc_link(array(
						'sql' => "explain-output.html#explain_" . strtolower($name),
						'mariadb' => "explain/#the-columns-in-explain-select",
					)) : "")
				;
			}
			foreach ($editable as $j => $cell) {
				if ($columns[$cell[0]]) { // the row is identifiable only if the whole primary key is selected
					unset($editable[$j]);
				}
			}
			echo "<tbody>\n";
		}
		$idfs = array(); // alias => identifier of the row in it, null if a key column is NULL
		foreach ($indexes as $alias => $index) {
			if ($index && !$columns[$alias]) {
				$idf = "";
				foreach ($index as $col => $j) {
					if ($row[$j] === null) { // NULL is ambiguous
						$idf = null;
						break;
					}
					$idf .= "&where[" . url_escape(bracket_escape($col)) . "]=" . url_escape($row[$j]);
				}
				$idfs[$alias] = $idf;
			}
		}
		echo "<tr>";
		foreach ($row as $key => $val) {
			$link = "";
			if (isset($links[$key])) {
				if ($orgtables && JUSH == "sql") { // MySQL EXPLAIN
					$table = $row[array_search("table=", $links)];
					$link = ME . $links[$key] . url_escape($orgtables[$table] != "" ? $orgtables[$table] : $table);
				} elseif (idx($idfs, $links[$key]) !== null) {
					$link = ME . "edit=" . url_escape($tables[$links[$key]]) . $idfs[$links[$key]];
				}
			}
			// the binary values are not converted to hexadecimal as in select
			$html = select_value($val, $link, array('type' => (preg_match('~binary~', $types[$key]) ? 'blob' : $types[$key])), null);
			$attrs = "";
			$cell = idx($editable, $key);
			if ($cell && idx($idfs, $cell[0]) !== null && is_utf8($val)) {
				$edit = true;
				// the same value can be displayed in more rows so it is identified by an attribute instead of by an ID
				$attrs = " data-name='" . h("val[" . bracket_escape($tables[$cell[0]]) . "][" . bracket_escape(substr($idfs[$cell[0]], 1)) . "][" . bracket_escape($cell[1]) . "]")
					. "' data-text='" . ($cell[2] ? 1 : 0) . "'"
					. (html_entity_decode(strip_tags($html), ENT_QUOTES, "UTF-8") !== $val ? " data-value='" . h($val) . "'" : "") // NULL or a text changed by a plugin in selectVal()
				;
			}
			echo "<td" . (preg_match(number_type(), $types[$key]) ? " class='number'" : "") . "$attrs>$html";
		}
	}
	$limit = $i;
	echo ($i ? "</table>\n</div>" : "<p class='message'>" . lang('No rows.')) . "\n";
	return $return;
}

/** Print SQL <textarea> tag
* @param string|list<array{string}> $value
* @param int $error_line line with an error counted from 1, printed in data-error-line for the syntax highlighters to mark it
*/
function textarea(string $name, $value, int $rows = 10, int $cols = 80, string $jush = JUSH, int $error_line = 0, string $labelled_by = ""): void {
	echo "<textarea name='" . h($name) . "' rows='$rows' cols='$cols' class='sqlarea jush-" . h($jush) . "' spellcheck='false' wrap='off'"
		. ($error_line ? " data-error-line='$error_line'" : "")
		. ($labelled_by ? " aria-labelledby='$labelled_by'" : "")
		. ">\n" // \n to preserve the leading newline
	;
	if (is_array($value)) {
		foreach ($value as $val) { // not implode() to save memory
			echo h($val[0]) . "\n\n\n"; // $val == array($query, $time, $elapsed)
		}
	} else {
		echo h($value);
	}
	echo "</textarea>";
}

/** Generate HTML <select> or <input> if $options are empty
* @param string[] $options
*/
function select_input(string $attrs, array $options, ?string $value = "", string $placeholder = ""): string {
	if ($options && $value != "" && !isset($options[$value])) {
		$options = array($value => $value) + $options; // e.g. ORDER BY COUNT(*)
	}
	$tag = ($options ? "select" : "input"); //! a change handler in $attrs fires only on blur for the input, it should use input
	return "<$tag$attrs" . ($options
		? "><option value=''>$placeholder" . optionlist($options, $value, true) . "</select>"
		: " size='10' value='" . h($value) . "' placeholder='$placeholder'>"
	);
}

/** Print one row in JSON object
* @param string $key or "" to close the object
* @param string|int $val
*/
function json_row(string $key, $val = null, bool $escape = true): void {
	static $first = true;
	if ($first) {
		echo "{";
	}
	if ($key != "") {
		echo ($first ? "" : ",") . "\n\t\"" . addcslashes($key, "\r\n\t\"\\/") . '": ' . ($val !== null ? ($escape ? '"' . addcslashes($val, "\r\n\"\\/") . '"' : $val) : 'null');
		$first = false;
	} else {
		echo "\n}\n";
		$first = true;
	}
}

/** Get the collations of all charsets in a single list
* @return list<string>
*/
function flat_collations(): array {
	$collations = collations();
	return (is_array(reset($collations)) ? call_user_func_array('array_merge', array_values($collations)) : $collations);
}

/** Print table columns for type edit
* @param Field $field
* @param list<string> $collations
* @param string[] $foreign_keys
* @param list<string> $extra_types extra types to prepend
*/
function edit_type(string $key, array $field, array $collations, array $foreign_keys = array(), array $extra_types = array()): void {
	$type = (string) $field["type"]; // the type is not set when creating a function
	echo "<td><select name='" . h($key) . "[type]' class='type' aria-labelledby='label-type'" . on_help_value() . ">";
	if ($type && !array_key_exists($type, driver()->types()) && !isset($foreign_keys[$type]) && !in_array($type, $extra_types)) {
		$extra_types[] = $type;
	}
	$structured_types = driver()->structuredTypes();
	if ($foreign_keys) {
		$structured_types[lang('Foreign keys')] = $foreign_keys;
	}
	echo optionlist(array_merge($extra_types, $structured_types), $type);
	echo "</select><td>";
	echo "<input name='" . h($key) . "[length]' value='" . h($field["length"]) . "' size='3'"
		. (!$field["length"] && preg_match('~var(char|binary)$~', $type) ? " class='required'" : "") //! type="number" with enabled JavaScript
		. " aria-labelledby='label-length'>";
	echo "<td class='options'>";
	echo ($collations
		? "<input list='collations' name='" . h($key) . "[collation]'" . option_types($type, '(' . text_type() . ')$')
			. " value='" . h($field["collation"]) . "' placeholder='(" . lang('collation') . ")'>"
		: ''
	);
	echo (driver()->unsigned
		? "<select name='" . h($key) . "[unsigned]'" . option_types($type, '^$|' . number_type()) . '><option>' // ^$ - the type is not known yet
			. optionlist(driver()->unsigned, $field["unsigned"]) . '</select>'
		: ''
	);
	echo (isset($field['on_update']) ? "<select name='" . h($key) . "[on_update]'" . option_types($type, 'timestamp|datetime') . '>' // MySQL supports datetime since 5.6.5
		. optionlist(array("" => "(" . lang('ON UPDATE') . ")", "CURRENT_TIMESTAMP"), (preg_match('~^CURRENT_TIMESTAMP~i', $field["on_update"]) ? "CURRENT_TIMESTAMP" : $field["on_update"]))
		. '</select>' : ''
	);
	echo ($foreign_keys
		? "<select name='" . h($key) . "[on_delete]'" . option_types($type, '`') . "><option value=''>(" . lang('ON DELETE') . ")"
			. optionlist(explode("|", driver()->onActions), $field["on_delete"]) . "</select>"
		: ""
	);
}

/** Get attributes of an option displayed only for some column types
* @param string $type current column type
* @param string $types regular expression matching the column types displaying the option
* @return string HTML attributes including the leading space
*/
function option_types(string $type, string $types): string {
	// the expression is printed for editingTypeChange() which re-evaluates it after changing the type
	return " data-types='" . h($types) . "'" . (preg_match("~$types~", $type) ? "" : " class='hidden'");
}

/** Filter length value including enums */
function process_length(?string $length): string {
	if (JUSH == "mssql" && preg_match('~^\s*\(?\s*max\s*\)?\s*$~i', $length)) {
		return "(max)"; // the maximum length of varchar, nvarchar and varbinary
	}
	if (JUSH == "oracle" && preg_match('~^\s*\(?\s*(\d+)\s+(CHAR|BYTE)\s*\)?\s*$~i', $length, $match)) {
		return "($match[1] " . strtoupper($match[2]) . ")"; // the length semantics of varchar2 and char
	}
	if (JUSH == "oracle" && preg_match('~^\s*\(?\s*\*\s*,\s*(-?\d+)\s*\)?\s*$~', $length, $match)) {
		return "(*,$match[1])"; // the maximum precision of number, e.g. INTEGER is NUMBER(*,0)
	}
	$enum_length = driver()->enumLength;
	return (preg_match("~^\\s*\\(?\\s*$enum_length(?:\\s*,\\s*$enum_length)*+\\s*\\)?\\s*\$~", $length) && preg_match_all("~$enum_length~", $length, $matches)
		? "(" . implode(",", $matches[0]) . ")"
		: preg_replace('~^[0-9].*~', '(\0)', preg_replace('~[^-0-9,+()[\]]~', '', $length))
	);
}

/** Create the list of values of the IN operator in select
* @return string SQL expression in parentheses
*/
function process_in(string $val): string {
	$val = preg_replace('~^\s*\(\s*(.*?)\s*\)\s*$~s', '\1', $val); // the parentheses are optional
	// quoted values can contain a comma; they are unquoted and quoted again because backslash escapes a quote only in some databases
	$quoted = "'(?:[^']|'')*+'";
	$items = (preg_match("~^\\s*$quoted(?:\\s*,\\s*$quoted)*+\\s*\$~", $val) && preg_match_all("~$quoted~", $val, $matches)
		? array_map('Adminer\idf_unescape', $matches[0])
		: array_map('trim', explode(",", $val))
	);
	// the values are quoted also if they are numbers, an unquoted number can't be compared with a text column
	return "(" . implode(", ", array_map('Adminer\q', $items)) . ")";
}

/** Create the range of the BETWEEN operator in select
* @return string SQL expression "min AND max", "NULL AND NULL" matching nothing if $val isn't two values separated by AND
*/
function process_between(string $val): string {
	// quoted values can contain AND; they are unquoted and quoted again because backslash escapes a quote only in some databases
	$quoted = "('(?:[^']|'')*+')";
	$range = (preg_match("~^\\s*$quoted\\s+AND\\s+$quoted\\s*\$~i", $val, $match)
		? array(idf_unescape($match[1]), idf_unescape($match[2]))
		: preg_split('~\s+AND\s+~i', trim($val))
	);
	// the values are quoted also if they are numbers, an unquoted number can't be compared with a text column
	return (count($range) == 2 ? q($range[0]) . " AND " . q($range[1]) : "NULL AND NULL");
}

/** Create SQL string from field type
* @param FieldType $field
*/
function process_type(array $field, string $collate = "COLLATE"): string {
	return " " . (is_user_type($field["type"]) ? idf_escape($field["type"]) : $field["type"])
		. process_length($field["length"])
		. (preg_match(number_type(), $field["type"]) && in_array($field["unsigned"], driver()->unsigned) ? " $field[unsigned]" : "")
		. (preg_match('~' . text_type() . '~', $field["type"]) && $field["collation"]
			? " $collate " . (JUSH == "mssql" && preg_match('~^\w+$~', $field["collation"]) ? $field["collation"] : q($field["collation"]))
			: ""
		)
	;
}

/** Create SQL string from field
* @param Field $field basic field information
* @param Field $type_field information about field type
* @return list<string> ["field", "type", "NULL", "DEFAULT", "ON UPDATE" or "SRID", "COMMENT", "AUTO_INCREMENT"]
*/
function process_field(array $field, array $type_field): array {
	return array(
		idf_escape(trim($field["field"])),
		process_type($type_field),
		($field["null"] ? " NULL" : " NOT NULL"), // NULL for timestamp
		default_value($field),
		// MySQL requires the same precision as the column
		(preg_match('~timestamp|datetime~', $field["type"]) && $field["on_update"] ? " ON UPDATE $field[on_update]" . process_length($field["length"])
			: (preg_match('~' . geometry_type() . '~', $field["type"]) && $field["srid"] != "" ? " SRID " . number($field["srid"])
			: "")),
		(support("comment") && $field["comment"] != "" ? " COMMENT " . q($field["comment"]) : ""),
		($field["auto_increment"] ? auto_increment() : null),
	);
}

/** Get default value clause
* @param Field $field
*/
function default_value(array $field): string {
	if ($field["default"] === null) {
		return "";
	}
	$default = str_replace("\r", "", $field["default"]);
	$generated = $field["generated"];
	$string = !preg_match('~]$~', $field["length"]) // a PostgreSQL array literal is quoted by starting with {, ARRAY[] is an expression
		&& (preg_match('~char|binary|text|clob|json|enum|set|String~', $field["type"]) || driver()->enumLength($field)); // String - ClickHouse
	// MySQL requires () around expressions except CURRENT_TIMESTAMP, literals like b'1' don't need them
	$parentheses = (JUSH == "sqlite" || (JUSH == "sql" && $field["default_sql"] && !preg_match("~^(current_timestamp(\\(\\d*\\))?|[bx]'[\\da-f]*')$~i", $default)));
	return (in_array($generated, driver()->generated)
		? (JUSH == "mssql" ? " AS ($default)" . ($generated == "VIRTUAL" ? "" : " $generated") : " GENERATED ALWAYS AS ($default) $generated")
		: (preg_match('~^GENERATED ~i', $default)
			? " $default"
			: " DEFAULT " . (!$field["default_sql"] && ($string || preg_match('~^(?![a-z])~i', $default))
				? (JUSH == "sql" && preg_match('~text|json~', $field["type"]) ? "(" . q($default) . ")" : q($default)) // MySQL requires () around default value of text column
				: ($parentheses ? "($default)" : $default)
			)
		)
	);
}

/** Print table interior for fields editing
* @param (Field|RoutineField)[] $fields
* @param list<string> $collations
* @param 'TABLE'|'PROCEDURE'|'FUNCTION' $type
* @param string[] $foreign_keys
*/
function edit_fields(array $fields, array $collations, $type = "TABLE", array $foreign_keys = array()): void {
	$fields = array_values($fields);
	$default_class = (($_POST ? $_POST["defaults"] : get_setting("defaults")) ? "" : " class='hidden'");
	$comment_class = (($_POST ? $_POST["comments"] : get_setting("comments")) ? "" : " class='hidden'");
	echo "<thead><tr>\n";
	echo ($type == "PROCEDURE" ? "<td>" : "");
	echo "<th id='label-name'>" . ($type == "TABLE" ? lang('Column name') : lang('Parameter name'));
	echo "<th id='label-type'>" . lang('Type') . "<textarea id='enum-edit' rows='4' cols='12' wrap='off' hidden></textarea>" . script("qs('#enum-edit').onblur = editingLengthBlur;");
	echo "<th id='label-length'>" . lang('Length');
	echo "<th>" . lang('Options'); // no label required, options have their own label
	if ($type != "TABLE" && support("routine_default")) {
		echo "<th id='label-default'>" . lang('Default value');
	}
	if ($type == "TABLE") {
		echo "<th id='label-null'>NULL\n";
		echo "<th><input type='radio' name='auto_increment_col' value=''><abbr id='label-ai' title='" . lang('Auto Increment') . "'>A_I</abbr>";
		echo doc_link(array(
			'sql' => "example-auto-increment.html",
			'mariadb' => "auto_increment/",
			'sqlite' => "autoinc.html",
			'pgsql' => "datatype-numeric.html#DATATYPE-SERIAL",
			'cockroach' => "serial",
			'mssql' => "t-sql/statements/create-table-transact-sql-identity-property",
		));
		echo "<th id='label-default'$default_class>" . lang('Default value');
		echo (support("comment") ? "<th id='label-comment'$comment_class>" . lang('Comment') : "");
	}
	$last_col = !support("move_col"); // the column can be added only to the end
	echo "<td>" . icon("plus", "add[" . ($last_col ? count($fields) : 0) . "]", "+", lang('Add next'), ($last_col ? on('click', 'editingAddLastRow') : ""));
	echo "<tbody" . on('click', 'editingClick') . on('input', 'editingInput') . on('keydown', 'editingKeydown') . ">\n";
	foreach ($fields as $i => $field) {
		$i++;
		$orig = $field[($_POST ? "orig" : "field")];
		$display = (isset($_POST["add"][$i-1]) || (isset($field["field"]) && !idx($_POST["drop_col"], $i))) && (support("drop_col") || $orig == "");
		echo "<tr" . ($display ? "" : " hidden") . ">\n";
		echo ($type == "PROCEDURE" ? "<td>" . html_select("fields[$i][inout]", explode("|", driver()->inout), $field["inout"]) : "") . "<th>";
		echo (support("move_col") ? icon("move", "", "↕", lang('Move')) . " " : "");
		if ($display) {
			echo "<input name='fields[$i][field]' value='" . h($field["field"]) . "' data-maxlength='64' autocapitalize='off' aria-labelledby='label-name'"
				. (isset($_POST["add"][$i-1]) ? " autofocus" : "") . ">";
		}
		echo input_hidden("fields[$i][orig]", $orig);
		edit_type("fields[$i]", $field, $collations, $foreign_keys);
		if ($type != "TABLE" && support("routine_default")) {
			echo "<td><input name='fields[$i][default]' value='" . h($field["default"]) . "' aria-labelledby='label-default'>";
		}
		if ($type == "TABLE") {
			echo (JUSH == "sql" && min_version(8, 99)
				? "<input type='number' name='fields[$i][srid]'" . option_types((string) $field["type"], geometry_type())
					. " value='" . h($field["srid"]) . "' min='0' placeholder='(SRID)' title='SRID'>"
				: ""
			);
			echo "<td><label class='block'>" . checkbox("fields[$i][null]", 1, $field["null"], "", "", "", "label-null") . "</label>";
			echo "<td><label class='block'><input type='radio' name='auto_increment_col' value='$i'" . ($field["auto_increment"] ? " checked" : "") . " aria-labelledby='label-ai'></label>";
			echo "<td$default_class>" . html_select("fields[$i][generated]", array_merge(array("", "DEFAULT", "DEFAULT SQL"), driver()->generated), $field["generated"], "", "label-default") . " ";
			$attrs = " name='fields[$i][default]' aria-labelledby='label-default'";
			$value = h($field["default"]);
			// \n to preserve the leading newline
			echo (preg_match('~\n~', $field["default"]) ? "<textarea$attrs rows='2' cols='30' style='vertical-align: bottom;'>\n$value</textarea>" : "<input$attrs value='$value'>");
			if (support("comment")) {
				$attrs = " name='fields[$i][comment]' data-maxlength='" . (min_version(5.5) ? 1024 : 255) . "' aria-labelledby='label-comment'";
				echo "<td$comment_class>" . adminer()->commentInput('COLUMN', $attrs, $field["comment"]);
			}
		}
		echo "<td>";
		echo (support("move_col") ? icon("plus", "add[$i]", "+", lang('Add next')) . " " : "");
		echo ($orig == "" || support("drop_col") ? icon("cross", "drop_col[$i]", "x", lang('Remove')) : "");
	}
}

/** Add or remove field
* @param Field[] $fields
* @param-out (Field|array{})[] $fields
*/
function process_fields(array &$fields): bool {
	if ($_POST["add"]) {
		$fields = array_values($fields);
		array_splice($fields, key($_POST["add"]), 0, array(array()));
	}
	return $_POST["add"] || $_POST["drop_col"];
}

/** Drop old object and create a new one
* @param string $drop drop old object query
* @param string $create create new object query
* @param string $drop_created drop new object query, used if DDL is not transactional
* @param string $test create test object query, used if DDL is not transactional
* @param string $drop_test drop test object query, used if DDL is not transactional
* @return void redirect on success
*/
function drop_create(
	string $drop,
	string $create,
	string $drop_created,
	string $test,
	string $drop_test,
	string $location,
	string $message_drop,
	string $message_alter,
	string $message_create,
	string $old_name,
	string $new_name
): void {
	if ($_POST["drop"]) {
		query_redirect($drop, $location, $message_drop);
	} elseif ($old_name == "") {
		query_redirect($create, $location, $message_create);
	} elseif (support("transaction_ddl")) {
		driver()->begin();
		queries_redirect($location, $message_alter, queries($drop) && queries($create) && driver()->commit());
		driver()->rollback(); // after queries_redirect() to not overwrite error
	} elseif ($old_name != $new_name) {
		$created = queries($create);
		queries_redirect($location, $message_alter, $created && queries($drop));
		if ($created && $drop_created) { // the name of the new object may be generated by the server
			queries($drop_created);
		}
	} else {
		queries_redirect(
			$location,
			$message_alter,
			queries($test) && queries($drop_test) && queries($drop) && queries($create)
		);
	}
}

/** Generate SQL query for creating trigger
* @param Trigger $row
*/
function create_trigger(string $on, array $row): string {
	$timing_event = " $row[Timing] $row[Event]" . (preg_match('~ OF~', $row["Event"]) ? " $row[Of]" : ""); // SQL injection
	return "CREATE TRIGGER "
		. idf_escape($row["Trigger"])
		. (JUSH == "mssql" ? $on . $timing_event : $timing_event . $on)
		. preg_replace('~[\s;]+$~', '', " $row[Type]\n$row[Statement]")
		. ";"
	;
}

/** Quote string by dollar quoting which doesn't escape anything, e.g. $$string$$ */
function q_dollar(string $string): string {
	$delimiter = '$$';
	while (strpos($string . $delimiter, $delimiter) != strlen($string)) { // the delimiter must not be inside the string nor overlap its end
		$delimiter = '$_' . substr($delimiter, 1);
	}
	return $delimiter . $string . $delimiter;
}

/** Get the SQL keywords preceding the collation of a routine parameter */
function routine_collate(?string $collation): string {
	static $charsets = array();
	if ($collation && !$charsets) {
		foreach (collations() as $charset => $vals) {
			// MariaDB collations usable with all charsets are grouped under an empty charset
			foreach ((array) $vals as $val) {
				$charsets[$val] = $charset;
			}
		}
	}
	// MySQL doesn't accept COLLATE alone in a routine parameter
	return ($charsets[$collation] ? "CHARACTER SET " . q($charsets[$collation]) . " " : "") . "COLLATE";
}

/** Generate SQL query for creating routine
* @param 'PROCEDURE'|'FUNCTION' $routine
* @param Routine $row
*/
function create_routine($routine, array $row): string {
	$set = array();
	$fields = $row["fields"];
	ksort($fields); // enforce fields order
	foreach ($fields as $field) {
		if ($field["field"] != "") {
			$inout = (preg_match("~^(" . driver()->inout . ")\$~", $field["inout"]) ? $field["inout"] : "");
			$default = (support("routine_default") && $field["default"] != "" ? (JUSH == "mssql" ? " = " : " DEFAULT ") . $field["default"] : ""); // an SQL expression
			// T-SQL prefixes the parameters by @ which can't be escaped (SQL injection), it puts OUTPUT after the type and accepts no COLLATE
			$set[] = "\n  " . (JUSH == "mssql"
				? "@$field[field]" . process_type($field) . $default . ($inout ? " $inout" : "")
				: ($inout ? "$inout " : "") . idf_escape($field["field"]) . process_type($field, routine_collate($field["collation"])) . $default
			);
		}
	}
	$definer = "";
	$options = array();
	foreach (routine_options($routine) as $key => $values) {
		$value = idx($row["options"], $key, "");
		if ($key == "DEFINER") { // DEFINER precedes the routine type, it is not a characteristic
			$definer = ($value ? " $key=" . implode("@", array_map('Adminer\q', explode("@", $value, 2))) : "");
		} elseif (!$values) {
			if ($value != "") {
				$options[] = "$key " . q($value);
			}
		} elseif ($value != reset($values) && in_array($value, $values)) { // print only the non-default characteristics, the value must be verified because it's not escaped
			$options[] = $value;
		}
	}
	$language = $row["language"];
	$definition = preg_replace('~[\s;]+$~', '', $row["definition"]);
	$dollar_quote = (JUSH == "pgsql" || ($language && $language != "sql")); // PostgreSQL quotes the body in all languages, MySQL only in the external ones
	$parameters = ($set ? implode(",", $set) . "\n" : "");
	return "CREATE$definer $routine "
		. table(trim($row["name"]))
		// T-SQL doesn't accept empty parentheses in a procedure, a function requires them even if it has no parameter
		. (JUSH == "mssql" && $routine == "PROCEDURE" ? rtrim($parameters) : " ($parameters)")
		. ($routine == "FUNCTION" ? "\nRETURNS" . process_type($row["returns"], routine_collate($row["returns"]["collation"])) : "")
		. ($language ? " LANGUAGE $language" : "")
		. ($options ? "\n" . implode(" ", $options) : "")
		. ($dollar_quote ? " AS " . q_dollar("\n" . trim($definition) . "\n") : (JUSH == "mssql" ? "\nAS" : "") . "\n$definition;")
	;
}

/** Remove the definer of the logged user from a CREATE command */
function remove_definer(string $query): string {
	$definer = implode("@", array_map('Adminer\idf_escape', explode("@", logged_user(), 2))); // the same rule as in routine(), the definer of another account must be preserved
	return preg_replace('(^([A-Z =]+) DEFINER=' . preg_quote($definer) . ')', '\1', $query);
}

/** Get the name of a new object by Adminer::namePattern()
* @param 'PRIMARY'|'UNIQUE'|'INDEX'|'FULLTEXT'|'SPATIAL'|'VECTOR'|'FOREIGN'|'CHECK'|'TRIGGER' $type
* @param list<string> $columns
*/
function object_name(string $type, string $table, array $columns): string {
	return str_replace(array("{table}", "{columns}"), array($table, implode("_", $columns)), adminer()->namePattern($type));
}

/** Format foreign key to use in SQL query
* @param ForeignKey $foreign_key
* @param string $name empty to let the database choose it
*/
function format_foreign_key(array $foreign_key, string $name = ""): string {
	$db = $foreign_key["db"];
	$ns = $foreign_key["ns"];
	return ($name != "" ? " CONSTRAINT " . idf_escape($name) : "") . " FOREIGN KEY (" . implode(", ", array_map('Adminer\idf_escape', $foreign_key["source"])) . ") REFERENCES "
		. ($db != "" && $db != $_GET["db"] ? idf_escape($db) . "." : "")
		. ($ns != "" && $ns != $_GET["ns"] ? idf_escape($ns) . "." : "")
		. idf_escape($foreign_key["table"])
		. " (" . implode(", ", array_map('Adminer\idf_escape', $foreign_key["target"])) . ")" //! reuse $name - check in older MySQL versions
		. (preg_match("~^(" . driver()->onActions . ")\$~", $foreign_key["on_delete"]) ? " ON DELETE $foreign_key[on_delete]" : "")
		. (preg_match("~^(" . driver()->onActions . ")\$~", $foreign_key["on_update"]) ? " ON UPDATE $foreign_key[on_update]" : "")
		. ($foreign_key["deferrable"] ? " $foreign_key[deferrable]" : "")
	;
}

/** Add a file to TAR
* @param TmpFile $tmp_file
* @return void prints the output
*/
function tar_file(string $filename, $tmp_file): void {
	$return = pack("a100a8a8a8a12a12", $filename, 644, 0, 0, decoct($tmp_file->size), decoct(time()));
	$checksum = 8*32; // space for checksum itself
	for ($i=0; $i < strlen($return); $i++) {
		$checksum += ord($return[$i]);
	}
	$return .= sprintf("%06o\0 ", $checksum);
	echo $return;
	echo str_repeat("\0", 512 - strlen($return));
	$tmp_file->send();
	echo str_repeat("\0", 511 - ($tmp_file->size + 511) % 512);
}

/** Get the version of the database system as used in its documentation URLs */
function doc_version(): string {
	$server_info = connection()->server_info;
	if (JUSH == 'oracle') {
		// the version is the major number of e.g. "Oracle Database 19c ... Version 19.3.0.0.0", PDO reports the version alone
		// Oracle names the releases by the year since 18 and publishes only those under it; 12.2 and older have a layout of their own, so they get the oldest documentation JUSH links
		preg_match('~(?:.* |^)(\d+)\.\d+\.\d+\.\d+\.\d+~s', $server_info, $match);
		return ($match[1] >= 18 ? $match[1] : "19");
	}
	// MySQL uses calendar versioning since 26.7 so the URL needs both the year and the month the two most significant digits give the documented version of PostgreSQL (18, 9.6) and MS SQL (16)
	// CockroachDB also documents each year and month (v25.4)
	$regexp = (JUSH == 'sql' || connection()->flavor == 'cockroach' ? '~^\d+\.\d+~' : '~^\d\.?\d~');
	$version = (preg_match($regexp, $server_info, $match) ? $match[0] : "");
	if (JUSH == 'mssql') {
		// MS SQL identifies the versions by monikers: https://learn.microsoft.com/en-us/sql/sql-server/versioning-system-monikers-ui-sql-server
		// Azure SQL Database reports the version of SQL Server 2014 which is not documented anymore, SQL Server 2017 is the oldest documented version
		//! SERVERPROPERTY('EngineEdition') would distinguish Managed Instance (azuresqldb-mi-current), Synapse (azure-sqldw-latest) and Fabric (fabric-sqldb) but it costs an extra query
		return ($version >= 15 ? "sql-server-ver$version" : ($version == 12 ? "azuresqldb-current" : "sql-server-2017"));
	}
	return $version;
}

/** Create link to database documentation
* @param string[] $paths JUSH => $path
* @param string $text HTML code (🕮 is not on Mac)
* @return string HTML code
*/
function doc_link(array $paths, string $text = "📖"): string {
	$version = doc_version();
	$urls = array(
		'sql' => "https://dev.mysql.com/doc/refman/$version/en/",
		'sqlite' => "https://www.sqlite.org/",
		'pgsql' => "https://www.postgresql.org/docs/" . (connection()->flavor == 'cockroach' ? "current" : $version) . "/",
		'mssql' => "https://learn.microsoft.com/en-us/sql/",
		'oracle' => "https://docs.oracle.com/en/database/oracle/oracle-database/$version/",
	);
	if (connection()->flavor == 'maria') {
		$urls['sql'] = "https://mariadb.com/kb/en/";
		$paths['sql'] = ($paths['mariadb'] ?: str_replace(".html", "/", $paths['sql']));
	}
	if (connection()->flavor == 'cockroach' && $paths['cockroach']) { // the others link the PostgreSQL documentation
		$urls['pgsql'] = "https://docs.cockroachlabs.com/docs/v$version/";
		$paths['pgsql'] = $paths['cockroach'];
	}
	return ($paths[JUSH]
		? " <a href='" . h($urls[JUSH] . $paths[JUSH] . (JUSH == 'mssql' ? "?view=$version" : "")) . "'" . target_blank() . " class='doc' title='" . lang('Documentation') . "'>$text</a>"
		: ""
	);
}

/** Compute size of database
* @return string formatted
*/
function db_size(string $db): string {
	if (!connection()->select_db($db)) {
		return "?";
	}
	$return = 0;
	foreach (table_status() as $table_status) {
		$return += $table_status["Data_length"] + $table_status["Index_length"];
	}
	return adminer()->formatSizeValue($return);
}

/** Print SET NAMES if utf8mb4 might be needed */
function set_utf8mb4(string $create): void {
	static $set = false;
	if (!$set && preg_match('~\butf8mb4~i', $create)) { // possible false positive
		$set = true;
		echo "SET NAMES " . charset(connection()) . ";\n\n";
	}
}
