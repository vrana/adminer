<?php
namespace Adminer;

/** Return <script> element */
function script(string $source, string $trailing = "\n"): string {
	return "<script" . nonce() . ">$source</script>$trailing";
}

/** Return <script src> element */
function script_src(string $url, bool $defer = false): string {
	return "<script src='" . h($url) . "'" . nonce() . ($defer ? " defer" : "") . "></script>\n";
}

/** Get a nonce="" attribute with CSP nonce */
function nonce(): string {
	return ' nonce="' . get_nonce() . '"';
}

/** Get an attribute registering a JS event handler
* @param string $event event name without "on"
* @param string $handler name of a JavaScript function defined by Adminer or by a plugin
* @param mixed $arg argument passed to the handler before the event object
* @return string HTML attribute including the leading space
*/
function on(string $event, string $handler, $arg = null): string {
	$args = array();
	foreach (array_slice(func_get_args(), 2) as $val) { // not ...$args - variadics are available since PHP 5.6
		$args[] = json_encode($val, JSON_UNESCAPED_UNICODE);
	}
	return " data-on$event='" . str_replace( // h() would escape " to &quot; but the value is printed in a single-quoted attribute so only ' matters
		array('&', '<', "'"),
		array('&amp;', '&lt;', '&#039;'),
		"$handler(" . implode(", ", $args) . ")"
	) . "'";
}

/** Get <input type="hidden">
* @param string|int $value
* @return string HTML
*/
function input_hidden(string $name, $value = ""): string {
	return "<input type='hidden' name='" . h($name) . "' value='" . h($value) . "'>\n";
}

/** Get CSRF <input type="hidden" name="token">
* @return string HTML
*/
function input_token(): string {
	return input_hidden("token", get_token());
}

/** Get a target="_blank" attribute, announced by screen readers through the description printed by page_header() */
function target_blank(): string {
	return ' target="_blank" rel="noreferrer noopener" aria-describedby="new-window"';
}

/** Escape for HTML */
function h(?string $string): string {
	return str_replace( // this is 50× faster than htmlspecialchars()
		array('&', '<', '"', "'", "\0"),
		array('&amp;', '&lt;', '&quot;', '&#039;', '&#0;'),
		$string
	);
}

/** Convert \n to <br> */
function nl_br(string $string): string {
	return str_replace("\n", "<br>", $string); // nl2br() uses XHTML by default
}

/** Generate HTML checkbox
* @param string|int $value
* @param string $attrs additional attributes, e.g. an event handler from on()
* @param string $class class of the label, of the input if there's no label
*/
function checkbox(string $name, $value, ?bool $checked, string $label = "", string $attrs = "", string $class = "", string $labelled_by = ""): string {
	$return = "<input type='checkbox' name='" . h($name) . "' value='" . h($value) . "'"
		. ($checked ? " checked" : "")
		. ($label == "" && $class ? " class='$class'" : "")
		. ($labelled_by ? " aria-labelledby='$labelled_by'" : "")
		. $attrs
		. ">"
	;
	return ($label != "" ? "<label" . ($class ? " class='$class'" : "") . ">$return" . h($label) . "</label>" : $return);
}

/** Generate list of HTML options
* @param string[]|string[][] $options array of strings or arrays (creates optgroup)
* @param mixed $selected
* @param bool $use_keys always use array keys for value="", otherwise only string keys are used
*/
function optionlist($options, $selected = null, bool $use_keys = false): string {
	$return = "";
	foreach ($options as $k => $v) {
		$opts = array($k => $v);
		if (is_array($v)) {
			$return .= '<optgroup label="' . h($k) . '">';
			$opts = $v;
		}
		foreach ($opts as $key => $val) {
			$return .= '<option'
				. ($use_keys || is_string($key) ? ' value="' . h($key) . '"' : '')
				. ($selected !== null && ($use_keys || is_string($key) ? (string) $key : $val) === $selected ? ' selected' : '')
				. '>' . h($val)
			;
		}
		if (is_array($v)) {
			$return .= '</optgroup>';
		}
	}
	return $return;
}

/** Move system databases or schemas to an optgroup
* @param list<string> $names
* @return array<string|list<string>>
*/
function group_system(array $names, bool $schemas = false): array {
	$return = array();
	$system = array();
	foreach ($names as $name) {
		if ($schemas ? driver()->isSystem(DB, $name) : driver()->isSystem($name)) {
			$system[] = $name;
		} else {
			$return[] = $name;
		}
	}
	if ($system) {
		$return[lang('System%s', '')] = $system; // %s only distinguishes the key from 'System' in the login form
	}
	return $return;
}

/** Generate HTML <select>
* @param string[]|string[][] $options
*/
function html_select(string $name, array $options, ?string $value = "", string $attrs = "", string $labelled_by = ""): string {
	static $label = 0;
	$label_option = "";
	if (!$labelled_by && substr($options[""], 0, 1) == "(") {
		$label++;
		$labelled_by = "label-$label";
		$label_option = "<option value='' id='$labelled_by'>" . h($options[""]);
		unset($options[""]);
	}
	return "<select name='" . h($name) . "'"
		. ($labelled_by ? " aria-labelledby='$labelled_by'" : "")
		. "$attrs>" . $label_option . optionlist($options, $value) . "</select>"
	;
}

/** Generate HTML radio list
* @param string[] $options
*/
function html_radios(string $name, array $options, ?string $value = "", string $separator = ""): string {
	$return = "";
	foreach ($options as $key => $val) {
		$return .= "<label><input type='radio' name='" . h($name) . "' value='" . h($key) . "'" . ($key == $value ? " checked" : "") . ">" . h($val) . "</label>$separator";
	}
	return $return;
}

/** Get an attribute asking for confirmation before submit */
function confirm(string $message = ""): string {
	return on('click', 'confirmClick', $message ?: lang('Are you sure?'));
}

/** Print header for hidden fieldset (close by </div></fieldset>)
* @param bool $visible
*/
function print_fieldset(string $id, string $legend, $visible = false): void {
	echo "<fieldset><legend>";
	echo "<a href='#fieldset-$id' class='toggle' aria-controls='fieldset-$id' aria-expanded='" . ($visible ? "true" : "false") . "'>$legend</a>";
	echo "</legend>";
	echo "<div id='fieldset-$id'" . ($visible ? "" : " class='hidden'") . ">\n";
}

/** Return class='active' if $bold is true */
function bold(bool $bold, string $class = ""): string {
	return ($bold ? " class='active $class' aria-current='page'" : ($class ? " class='$class'" : ""));
}

/** Describe a row by its unique key, e.g. "id = 1", to tell apart the controls repeated in each row
* @param array<?string> $unique_array result of unique_array()
* @return string plain text
*/
function row_label(array $unique_array): string {
	$return = array();
	foreach (array_slice($unique_array, 0, 3, true) as $key => $val) {
		$val = ($val === null ? "NULL" : (is_bool($val) ? ($val ? "t" : "f") : (is_utf8("$val") ? preg_replace('~^(.{40}).+~su', '\1…', "$val") : lang('%d byte(s)', strlen($val)))));
		$return[] = "$key = $val";
	}
	return implode(", ", $return) . (count($unique_array) > 3 ? ", …" : "");
}

/** Get the accessible name of a control, e.g. of a link repeated in each row
* @param string $label visible text of the control, plain text
* @param string $object name of the object the control acts on, plain text
* @return string HTML attribute including the leading space
*/
function aria_label(string $label, string $object = ""): string {
	return " aria-label='" . h($object != "" ? "$label: $object" : $label) . "'";
}

/** Get the accessible name of a control and the same tooltip, a title differing from the name would be read again as its description
* @param string $label plain text
* @param string $object plain text
* @return string HTML attributes including the leading space
*/
function title_label(string $label, string $object = ""): string {
	$text = h($object != "" ? "$label: $object" : $label);
	return " title='$text' aria-label='$text'";
}

/** Escape string for JavaScript apostrophes */
function js_escape(string $string): string {
	// the HTML parser doesn't understand JS escaping so < must not stay in the string at all,
	// otherwise <!-- would start the script data escaped state and the following </script> wouldn't end the element
	return str_replace("<", "\\x3C", addcslashes($string, "\r\n'\\"));
}

/** Escape string to use inside a JavaScript regular expression literal
*/
function js_escape_re(string $string): string {
	return addcslashes(preg_quote($string, "/"), "\r\n"); // preg_quote() escapes also < ! - so the HTML parser doesn't see <!-- or </script>
}

/** Get URL of a page in select
* @param int $page 0-based page number
* @uses $_GET["next"] cursor of the following page in drivers with support("cursor")
*/
function pagination_href(int $page): string {
	// the first page restarts the iteration so it doesn't use the cursor
	return remove_from_uri("page|next") . ($page ? "&page=$page" . ($_GET["next"] != "" ? "&next=" . url_escape($_GET["next"]) : "") : "");
}

/** Generate page number for pagination */
function pagination(int $page, ?int $current): string {
	return " " . ($page == $current
		? ($page ? "<b>" . ($page + 1) . "</b>" : $page + 1) // the first page is not highlighted
		: '<a href="' . h(pagination_href($page)) . '">' . ($page + 1) . "</a>"
	);
}

/** Print hidden fields
* @param mixed[] $process
* @param list<string> $ignore
*/
function hidden_fields(array $process, array $ignore = array(), string $prefix = ''): bool {
	$return = false;
	foreach ($process as $key => $val) {
		if (!in_array($key, $ignore)) {
			if (is_array($val)) {
				hidden_fields($val, array(), $key);
			} else {
				$return = true;
				echo input_hidden(($prefix ? $prefix . "[$key]" : $key), $val);
			}
		}
	}
	return $return;
}

/** Print hidden fields for GET forms */
function hidden_fields_get(): void {
	echo (sid() ? input_hidden(session_name(), session_id()) : '');
	echo ($_GET["ext"] ? input_hidden("ext", $_GET["ext"]) : "");
	echo (isset($_GET[DRIVER]) ? input_hidden(DRIVER, SERVER) : ""); // no parameter means the default driver at the default server
	echo input_hidden("username", $_GET["username"]);
}

/** Get an attribute displaying the progress of the file upload
* @param string $upload_progress set to the key which the form must send in a field named by session.upload_progress.name before the file field, "" if the progress is not available
*/
function on_upload_progress(&$upload_progress): string {
	$upload_progress = (ini_bool("session.upload_progress.enabled") && ini_get("session.upload_progress.name") ? rand_string() : "");
	// PHP stores the progress in a session named by php.ini so uploadProgress() creates its cookie
	return ($upload_progress ? on('submit', 'uploadProgress', ME . "upload=$upload_progress", SESSION_NAME . "=$upload_progress") : "");
}

/** Get <input type='file'>
* @param string $attrs attributes including the leading space
* @param string $rest HTML printed after the input, dropped together with it if the uploads are disabled
*/
function file_input(string $attrs, string $rest = ""): string {
	$max_file_uploads = "max_file_uploads";
	$max_file_uploads_value = ini_get($max_file_uploads);
	$max_size = "upload_max_filesize";
	$max_size_bytes = ini_bytes($max_size);
	// post_max_size is for all form fields together but the file is usually by far the biggest one
	$post_max_size = ini_bytes("post_max_size");
	if ($post_max_size && $post_max_size < $max_size_bytes) { // 0 means unlimited
		$max_size = "post_max_size";
		$max_size_bytes = $post_max_size;
	}
	$max_size_value = ini_get($max_size);
	return (ini_bool("file_uploads")
		? "<input type='file'$attrs" . on(
			'change',
			'fileChange',
			(int) $max_file_uploads_value,
			lang('Increase %s.', "$max_file_uploads = $max_file_uploads_value"),
			$max_size_bytes,
			lang('Increase %s.', "$max_size = $max_size_value")
		) . ">$rest"
		: lang('File uploads are disabled.')
	);
}

/** Print enum or set input field
* @param 'radio'|'checkbox' $type
* @param Field $field
* @param string|string[]|false|null $value false means original value
*/
function enum_input(string $type, string $attrs, array $field, $value, string $empty = ""): string {
	preg_match_all("~" . driver()->enumLength . "~", $field["length"], $matches);
	$prefix = ($field["type"] == "enum" ? "val-" : "");
	$checked = (is_array($value) ? in_array("null", $value) : $value === null);
	$return = ($field["null"] && $prefix ? "<label><input type='$type'$attrs value='null'" . ($checked ? " checked" : "") . "><i>$empty</i></label>" : "");
	foreach ($matches[0] as $val) {
		$val = stripcslashes(idf_unescape($val));
		$checked = (is_array($value) ? in_array($prefix . $val, $value) : $value === $val);
		$return .= " <label><input type='$type'$attrs value='" . h($prefix . $val) . "'" . ($checked ? ' checked' : '') . '>' . h(adminer()->editVal($val, $field)) . '</label>';
	}
	return $return;
}

/** Print edit input field
* @param Field|RoutineField $field
* @param mixed $value
*/
function input(array $field, $value, ?string $function, ?bool $autofocus = false, ?bool $update = false): void {
	$name = h(bracket_escape($field["field"]));
	echo "<td class='function'>";
	$enums = driver()->enumLength($field);
	if ($enums) {
		$field["type"] = "enum";
		$field["length"] = $enums;
	}
	$options = ($field["type"] == "enum" || $field["type"] == "set"); // the value is an array of the selected options
	if (is_array($value) && !$function && !$options) {
		$function = "json";
	}
	$json = ($function == "json" || preg_match('~^jsonb?$~', $field["full_type"]));
	// don't re-format the string sent by the user, it would discard the invalid value when re-printing the form after an error
	if ($json && $value != '' && (JUSH != "pgsql" || $field["type"] != "json") && (is_array($value) || !$_POST["save"])) {
		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
		$value = (is_array($value) ? json_encode($value, $flags) : json_encode_exact(json_decode_exact($value), $flags)); // json_decode() would round e.g. big integers
	}
	$reset = ($update && is_identity_always($field));
	if ($reset && !$_POST["save"]) {
		$function = null;
	}
	// the form from Select can affect more rows so it must be possible to keep the original value of each of them
	$functions = (isset($_GET["select"]) || $reset ? array("orig" => lang('original')) : array()) + adminer()->editFunctions($field);
	$attrs = " name='fields[$name]" . ($options ? "[]" : "") . "'" . ($autofocus ? " autofocus" : "");
	if (!$options) { // the options of enum and set have their own labels
		$attrs .= aria_label($field["field"]);
	}
	echo driver()->unconvertFunction($field) . " ";
	$table = $_GET["edit"] ?: $_GET["select"]; // $_GET["edit"] is not set when re-printing the form after a failed save from Select
	if ($field["type"] == "enum") {
		echo h($functions[""]) . "<td>" . adminer()->editInput($table, $field, $attrs, $value);
	} else {
		$has_function = (in_array($function, $functions) || isset($functions[$function]));
		// skip 'original'
		$first = 0;
		foreach ($functions as $key => $val) {
			if ($key === "" || !$val) {
				break;
			}
			$first++;
		}
		echo (count($functions) > 1
			? "<select name='function[$name]'" . aria_label(lang('Functions'), $field["field"]) . on('change', 'functionChange') . on_help_value('^SQL$') . ">"
				. optionlist($functions, $function === null || $has_function ? $function : "") . "</select>"
			: h(reset($functions))
		) . "<td" . ($first && count($functions) > 1 ? on('input', 'skipOriginal', $first) : "") . ">";
		$input = adminer()->editInput($table, $field, $attrs, $value); // usage in call is without a table
		if ($input != "") {
			echo $input;
		} elseif (preg_match('~bool~', $field["type"])) {
			echo "<input type='hidden'$attrs value='0'>"
				. "<input type='checkbox'" . (preg_match('~^(1|t|true|y|yes|on)$~i', $value) ? " checked" : "") . "$attrs value='1'>";
		} elseif ($field["type"] == "set") {
			echo enum_input("checkbox", $attrs, $field, (is_string($value) ? explode(",", $value) : $value));
		} elseif (is_blob($field) && ini_bool("file_uploads")) {
			echo "<input type='file' name='fields-$name'" . aria_label($field["field"]) . ">";
		} elseif ($json) {
			echo "<textarea$attrs cols='50' rows='12' class='jush-json'>\n" . h($value) . '</textarea>'; // \n to preserve the leading newline
		} elseif (($text = preg_match('~text|lob|memo~i', $field["type"])) || preg_match("~\n~", $value)) {
			if ($text && JUSH != "sqlite") {
				$attrs .= " cols='50' rows='12'";
			} else {
				$rows = min(12, substr_count($value, "\n") + 1);
				$attrs .= " cols='30' rows='$rows'";
			}
			echo "<textarea$attrs>\n" . h($value) . '</textarea>'; // \n to preserve the leading newline
		} else {
			$types = driver()->types();
			$type_length = $types[$field["type"]];
			$array = preg_match('~\[]~', $field["full_type"]);
			if ($array) {
				$maxlength = 0; // an array value is not limited by the length of its elements
			} elseif (preg_match('~date|time|year~', $field["type"])) {
				// the length of a temporal type is the number of fractional seconds digits, not of characters
				$precision = ($field["length"] == "" && JUSH == "pgsql" ? 6 : $field["length"]); // PostgreSQL stores microseconds by default
				$fraction = (preg_match('~time~', $field["type"]) && preg_match('~^[1-9]\d*$~', $precision) ? $precision + 1 : 0); // 1 - decimal point
				$maxlength = ($type_length ? $type_length + $fraction : 0);
			} elseif (!preg_match('~int|vector~', $field["type"]) && preg_match('~^(\d+)(,(\d+))?$~', $field["length"], $match)) { // int(3) and vector(3) don't limit the length of the value
				$maxlength = (preg_match("~binary~", $field["type"]) ? 2 : 1) * $match[1] + ($match[3] ? 1 : 0) + ($match[2] && !$field["unsigned"] ? 1 : 0);
			} else {
				$maxlength = ($type_length ? $type_length + ($field["unsigned"] ? 0 : 1) : 0); // 1 - minus sign
			}
			// type='date' and type='time' display localized value which may be confusing, type='datetime' uses 'T' as date and time separator
			echo "<input"
				. ((!$has_function || $function === "") && preg_match('~^' . int_type() . '$~', $field["type"]) && !$array ? " type='number'" : "")
				. " value='" . h($value) . "'" . ($maxlength ? " data-maxlength='$maxlength'" : "")
				. (preg_match('~char|binary~', $field["type"]) && $maxlength > 20 ? " size='" . ($maxlength > 99 ? 60 : 40) . "'" : "")
				. "$attrs>"
			;
		}
		echo adminer()->editHint($table, $field, $value);
		echo (count($functions) > 1 ? script("fire(qs('select', qsl('td').previousSibling), 'change');", "") : ""); // apply the initially selected function (e.g. hide the input for now())
	}
}

/** Process edit input field
* @param Field|RoutineField $field
* @return mixed false to leave the original value
*/
function process_input(array $field) {
	$idf = bracket_escape($field["field"]);
	$function = idx($_POST["function"], $idf);
	if ($function == "orig") {
		return (preg_match('~^CURRENT_TIMESTAMP~i', $field["on_update"]) ? idf_escape($field["field"]) : false);
	}
	if ($function == "NULL") {
		return "NULL";
	}
	if (is_blob($field) && ini_bool("file_uploads")) {
		$file = get_file("fields-$idf");
		if (!is_string($file)) {
			return false; //! report errors
		}
		return (JUSH == "sql" // hexadecimal would halve the size allowed by max_allowed_packet
			? "_binary" . q($file) //! mysqli_stmt_send_long_data() to send more big files at once
			: driver()->quoteBinary($file)
		);
	}
	$value = idx($_POST["fields"], $idf);
	if ($value === null) {
		if (!isset($_FILES["fields"]["name"][$idf])) {
			return false;
		}
		$value = ""; // <input type="file"> from a plugin's editInput()
	}
	if ($field["type"] == "enum" || driver()->enumLength($field)) {
		$value = idx($value, 0);
		if ($value == "orig" || !$value) {
			return false;
		}
		if ($value == "null") {
			return "NULL";
		}
		$value = substr($value, 4); // 4 - strlen("val-")
	}
	if ($field["auto_increment"] && $value == "") {
		return null;
	}
	if ($field["type"] == "set") {
		$value = implode(",", (array) $value);
	}
	if ($function == "json") {
		$value = json_decode($value); // not an associative array, {} would become []
		if (!is_array($value) && !is_object($value)) {
			return false; //! report errors
		}
		return $value;
	}
	return adminer()->processInput($field, $value, $function);
}

/** Get the box searching tables, schemas and databases by name, opened by Ctrl+K
* @return string HTML
*/
function jump_input(): string {
	$labels = array(
		'select' => lang('select'),
		'insert' => lang('insert'),
		'search' => (support("table") ? lang('Search data in tables') : ''),
		'schema' => lang('Schema'),
		'database' => lang('Database'),
	);
	$return = "<span id='jump'><input type='search' form='jump-form' name='filter' value='" . h($_GET["filter"]) . "'"
		. " placeholder='" . lang('Search') . "' aria-label='" . lang('Search') . "' autocomplete='off' autocapitalize='off'"
		. " role='combobox' aria-expanded='false' aria-autocomplete='list' aria-controls='jump-list'"
		. on('input', 'jumpInput') . on('keydown', 'jumpKeydown')
	;
	foreach ($labels as $key => $val) {
		$return .= ($val != "" ? " data-$key='" . h($val) . "'" : "");
	}
	return "$return><input type='submit' form='jump-form' value='" . lang('Search') . "' class='hidden'></span> ";
}

/** Print results of search in all tables
* @uses $_POST["tables"]
*/
function search_tables(string $query, string $op = ""): void {
	$_GET["where"] = array(array("op" => $op, "val" => $query)); // discard the conditions from the URL, they could contain the SQL operator
	$sep = "<ul>\n";
	foreach (table_status('', true) as $table => $table_status) {
		$name = adminer()->tableName($table_status);
		if (isset($table_status["Engine"]) && $name != "" && (!$_POST["tables"] || in_array($table, $_POST["tables"]))) {
			$result = connection()->query("SELECT" . limit("1 FROM " . table($table), " WHERE " . implode(" AND ", adminer()->selectSearchProcess(fields($table), array(), $table_status)), 1));
			if (!$result || $result->fetch_row()) {
				$print = "<a href='" . h(ME . "select=" . url_escape($table)
					. "&where[0][op]=" . url_escape($_GET["where"][0]["op"])
					. "&where[0][val]=" . url_escape($_GET["where"][0]["val"])) . "'>$name</a>";
				echo "$sep<li>" . ($result ? $print : "<p class='error'>$print: " . adminer()->error()) . "\n";
				$sep = "";
			}
		}
	}
	echo ($sep ? "<p class='message'>" . lang('No tables.') : "</ul>") . "\n";
}

/** Get attributes to display help on mouse over
* @param string $text SQL command
* @param int $side 0 top, 1 left
* @return string HTML attributes including the leading space
*/
function on_help(string $text, int $side = 0): string {
	return on('mouseover', 'helpMouseover', $text, $side) . on('mouseout', 'helpMouseout');
}

/** Get attributes to display help with the hovered value on mouse over
* @param string $regexp regular expression transforming the value, empty to display the value itself
* @param string $replacement can use $& and $1
* @return string HTML attributes including the leading space
*/
function on_help_value(string $regexp = "", string $replacement = ""): string {
	return on('mouseover', 'helpValueMouseover', $regexp, $replacement) . on('mouseout', 'helpMouseout');
}

/** Print edit data form
* @param Field[] $fields
* @param mixed $row
* @param string $query query which got the row
* @param string $time output of format_time()
*/
function edit_form(string $table, array $fields, $row, ?bool $update, string $error = '', string $query = '', string $time = ''): void {
	$table_name = adminer()->tableName(table_status1($table, true));
	page_header(
		($update ? lang('Edit') : lang('Insert')),
		$error,
		array("select" => array($table, $table_name)),
		$table_name
	);
	adminer()->editRowPrint($table, $fields, $row, $update, $query, $time);
	if ($row === false) {
		echo "<p class='error'>" . lang('No rows.') . "\n";
		return;
	}
	echo "<form role='none' method='post' enctype='multipart/form-data' id='form'>\n";
	$editable = false;
	// the WHERE condition in the URL is not updated after saving so changing these values would break Save and continue editing
	$where_columns = ($update && !isset($_GET["select"]) ? where_columns($fields) : array());
	$continue_edit = (count($where_columns) != count($fields)); // without a unique key the condition uses all columns so the button would be always disabled
	if (!$continue_edit) {
		$where_columns = array();
	}
	if (!$fields) {
		echo "<p class='error'>" . lang('You have no privileges to update this table.') . "\n";
	} else {
		echo "<table class='layout nowrap'" . on('keydown', 'editingKeydown') . ">\n";
		$autofocus = !$_POST;
		foreach ($fields as $name => $field) {
			echo "<tr" . ($where_columns[$name] ? on('change', 'whereChange') : "") . "><th>" . adminer()->fieldName($field);
			$default = idx($_GET["set"], bracket_escape($name));
			if ($default === null) {
				$default = $field["default"];
				if ($field["type"] == "bit" && preg_match("~^b'([01]*)'\$~", $default, $regs)) {
					$default = $regs[1];
				}
				if (JUSH == "sql" && preg_match('~binary~', $field["type"])) {
					$default = bin2hex($default); // same as UNHEX
				}
			}
			// $row is null in Insert and in the form from Select if it affects other than exactly one row, false then keeps the original value of each of them
			$value = ($row !== null
				? ($field["type"] == "set" && is_array($row[$name]) // enum keeps the array, its values are prefixed by "val-"
					? implode(",", $row[$name])
					: (is_bool($row[$name]) ? +$row[$name] : $row[$name])
				)
				: (!$update && $field["auto_increment"]
					? ""
					: (isset($_GET["select"]) ? false : $default)
				)
			);
			if (!$_POST["save"] && is_string($value)) {
				$value = adminer()->editVal($value, $field);
			}
			if (($update && !isset($field["privileges"]["update"])) || $field["generated"]) {
				echo "<td class='function'><td>" . select_value($value, '', $field, null);
			} else {
				$editable = true;
				$function = ($_POST["save"]
					? idx($_POST["function"], bracket_escape($name), "")
					: ($update && preg_match('~^CURRENT_TIMESTAMP~i', $field["on_update"])
						? "now"
						: ($value === false ? null : ($value !== null ? '' : 'NULL'))
					)
				);
				if (!$_POST && !$update && $value == $field["default"] && ($field["default_sql"] || preg_match('~^[\w.]+\(~', $value))) {
					$function = "SQL";
				}
				if (preg_match("~time~", $field["type"]) && preg_match('~^CURRENT_TIMESTAMP~i', $value)) {
					$value = "";
					$function = (in_array("now", adminer()->editFunctions($field)) ? "now" : "current_timestamp"); // Oracle and Firebird have no now()
				}
				if (preg_match("~date~", $field["type"]) && preg_match('~^CURRENT_DATE~i', $value)) {
					$value = "";
					$function = (in_array("now", adminer()->editFunctions($field)) ? "now" : "current_date");
				}
				if ($field["type"] == "uuid" && $value == "uuid()") {
					$value = "";
					$function = "uuid";
				}
				if ($autofocus !== false) {
					$autofocus = ($field["auto_increment"] || $function == "now" || $function == "uuid" ? null : true); // null - don't autofocus this input but check the next one
				}
				input($field, $value, $function, $autofocus, $update);
				if ($autofocus) {
					$autofocus = false;
				}
			}
		}
		if (driver()->primary != "" && !fields($table)) {
			echo "<tr>"
				. "<th><input name='field_keys[]'" . aria_label(lang('Column name')) . on('input', 'fieldChange') . ">"
				. "<td class='function'>" . html_select("field_funs[]", adminer()->editFunctions(array("null" => isset($_GET["select"]))), "", aria_label(lang('Functions')))
				. "<td><input name='field_vals[]'" . aria_label(lang('Value')) . ">"
			;
		}
		echo "</table>\n";
	}
	echo "<p>\n";
	if ($editable) {
		echo "<input type='submit' value='" . lang('Save') . "'>\n";
		if (!isset($_GET["select"]) && $continue_edit) {
			// the printed values were not saved so they can differ from the WHERE condition in the URL and no change event fires for them
			$disabled = ($where_columns && ($error != "" || adminer()->error != "") ? " disabled" : "");
			echo "<input type='submit' name='insert' value='" . ($update
				? lang('Save and continue editing')
				: lang('Save and insert next')
			) . "' title='Ctrl+Shift+Enter'$disabled" . ($update ? on('click', 'ajaxForm', lang('Saving…')) : "") . ">\n";
		}
	}
	echo ($update ? "<input type='submit' name='delete' value='" . lang('Delete') . "'" . confirm() . ">\n" : "");
	if (isset($_GET["select"])) {
		hidden_fields(array("check" => (array) $_POST["check"], "clone" => $_POST["clone"], "all" => $_POST["all"]));
	}
	echo input_hidden("referer", (isset($_POST["referer"]) ? $_POST["referer"] : $_SERVER["HTTP_REFERER"]));
	echo input_hidden("save", 1);
	echo input_token();
	echo "</form>\n";
}

/** Create repeat pattern for preg */
function repeat_pattern(string $pattern, int $length): string {
	// fix for Compilation failed: number too big in {} quantifier
	return str_repeat("$pattern{0,65535}", $length / 65535) . "$pattern{0," . ($length % 65535) . "}"; // can create {0,0} which is OK
}

/** Shorten UTF-8 string
* @param list<string> $patterns regular expressions to highlight in the shortened string
* @return string escaped string with appended ...
*/
function shorten_utf8(string $string, int $length = 80, string $suffix = "", array $patterns = array()): string {
	if (!preg_match("(^(" . repeat_pattern("[\t\r\n -\x{10FFFF}]", $length) . ")($)?)u", $string, $match)) { // ~s causes trash in $match[2] under some PHP versions, (.|\n) is slow
		preg_match("(^(" . repeat_pattern("[\t\r\n -~]", $length) . ")($)?)", $string, $match);
	}
	$length = strlen(isset($match[2]) ? $match[1] : preg_replace('~\n[^\n]*\z~', "\n", $match[1])); // in a multi-line text, the ellipsis stands for the whole last line
	return highlight_matches($string, $patterns, $length) . $suffix . (isset($match[2]) ? "" : "<i>…</i>");
}

/** Escape HTML and wrap the parts matching any of the regular expressions in <mark>
* @param list<string> $patterns regular expressions without delimiters, e.g. (?i:abc)
* @param ?int $length print only this many bytes, the matches crossing the end are highlighted up to it
*/
function highlight_matches(string $string, array $patterns, ?int $length = null): string {
	if ($length === null) {
		$length = strlen($string);
	}
	$return = "";
	$pos = 0;
	// (?| - the groups of each regular expression are numbered from 1 for its back-references; @ - the regular expression typed by the user can be invalid
	if ($patterns && @preg_match_all("((?|" . implode("|", $patterns) . "))su", $string, $matches, PREG_OFFSET_CAPTURE)) { //! highlights only the first overlapping pattern
		foreach ($matches[0] as $match) {
			list($text, $start) = $match;
			if ($text != "" && $start < $length) { // an empty match, e.g. of a*, is skipped
				$end = min($start + strlen($text), $length);
				$return .= h(substr($string, $pos, $start - $pos)) . "<mark>" . h(substr($string, $start, $end - $start)) . "</mark>";
				$pos = $end;
			}
		}
	}
	return $return . h(substr($string, $pos, $length - $pos));
}

/** Get button with icon */
function icon(string $icon, string $name, string $html, string $title, string $attrs = ""): string {
	// tabindex - a drag handle can't be used by keyboard so it would be just a dead stop in every row
	return "<button " . ($name ? "type='submit' name='$name'" : "draggable='true' tabindex='-1'")
		. " title='" . h($title) . "'" . aria_label($title) . " class='icon icon-$icon" . ($name ? "" : " jsonly") . "'$attrs><span aria-hidden='true'>$html</span></button>"
	;
}

/** Get link copying the adjacent <code> to clipboard */
function copy_icon(): string {
	$copy = lang('Copy');
	return "<a href='' class='jsonly icon-copy' title='$copy'><span>$copy</span></a>"; // not icon() - a submit button would send the surrounding form
}
