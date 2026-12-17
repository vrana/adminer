<?php
namespace Adminer;

$TABLE = $_GET["select"];
$table_status = table_status1($TABLE);
$indexes = indexes($TABLE);
$fields = fields($TABLE);
$foreign_keys = column_foreign_keys($TABLE);
$oid = $table_status["Oid"];

$rights = array(); // privilege => 0
$columns = array(); // selectable columns
$search_columns = array(); // searchable columns
$order_columns = array(); // sortable columns
$text_length = null; // null - no column can be shortened
foreach ($fields as $key => $field) {
	$name = adminer()->fieldName($field);
	$name_plain = html_entity_decode(strip_tags($name), ENT_QUOTES);
	if (isset($field["privileges"]["select"]) && $name != "") {
		$columns[$key] = $name_plain;
		if (is_shortable($field)) {
			$text_length = adminer()->selectLengthProcess();
		}
	}
	if (isset($field["privileges"]["where"]) && $name != "") {
		$search_columns[$key] = $name_plain;
	}
	if (isset($field["privileges"]["order"]) && $name != "") {
		$order_columns[$key] = $name_plain;
	}
	$rights += $field["privileges"];
}

list($select, $group) = adminer()->selectColumnsProcess($columns, $indexes);
$select = array_unique($select);
$group = array_unique($group);
$is_group = count($group) < count($select);
$where = adminer()->selectSearchProcess($fields, $indexes, $table_status);
$order = adminer()->selectOrderProcess($fields, $indexes);
if ($is_group) {
	// sorting by a column neither grouped nor aggregated is an error or sorts by a random row of the group
	$order = array_values(array_filter($order, function ($val) use ($select) {
		return in_array(preg_replace('~ DESC( NULLS LAST)?$~', '', $val), $select);
	}));
}
$limit = adminer()->selectLimitProcess();

if ($_GET["val"] && is_ajax()) {
	header("Content-Type: text/plain; charset=utf-8");
	foreach ($_GET["val"] as $unique_idf => $row) {
		$col = bracket_escape(key($row), true); // true - back
		$as = convert_field($fields[$col]);
		$select = array($as ?: idf_escape($col));
		$where[] = where_check(bracket_escape($unique_idf, true), $fields); // true - back
		$return = driver()->select($TABLE, $select, $where, $select);
		if ($return) {
			echo first($return->fetch_row());
		}
	}
	exit;
}

$primary = $unselected = array();
foreach ($indexes as $index) {
	if ($index["type"] == "PRIMARY") {
		$primary = array_flip($index["columns"]);
		$unselected = ($select ? $primary : array());
		foreach ($unselected as $key => $val) {
			if (in_array(idf_escape($key), $select)) {
				unset($unselected[$key]);
			}
		}
		break;
	}
}
if ($oid && !$primary) {
	$primary = $unselected = array($oid => 0);
	$indexes[] = array("type" => "PRIMARY", "columns" => array($oid));
}

if ($_POST && !$error) {
	$where_check = $where;
	if (!$_POST["all"] && is_array($_POST["check"])) {
		$checks = array();
		foreach ($_POST["check"] as $check) {
			$checks[] = where_check($check, $fields);
		}
		$where_check[] = "((" . implode(") OR (", $checks) . "))";
	}
	$where_export = $where_check; // the drivers unable to parse the query get the conditions in this array
	$where_check = ($where_check ? "\nWHERE " . implode(" AND ", $where_check) : "");
	if ($_POST["export"]) {
		save_settings(array("output" => $_POST["output"], "format" => $_POST["format"]), "adminer_import");
		dump_headers($TABLE);
		adminer()->dumpTable($TABLE, "");
		$select_export = ($select ?: array("*"));
		$convert_fields = convert_fields($columns, $fields, $select);
		if ($convert_fields) {
			$select_export[] = substr($convert_fields, 2); // 2 - strlen(", ")
		}
		$query = ""; // empty query - the driver selects the rows from the parts
		if (is_array($_POST["check"]) && !$primary) {
			$from = implode(", ", $select_export) . "\nFROM " . table($TABLE);
			$group_by = ($group && $is_group ? "\nGROUP BY " . implode(", ", $group) : "") . ($order ? "\nORDER BY " . implode(", ", $order) : "");
			$union = array();
			foreach ($_POST["check"] as $val) {
				// where is not unique so OR can't be used
				$union[] = "(SELECT" . limit($from, "\nWHERE " . ($where ? implode(" AND ", $where) . " AND " : "") . where_check($val, $fields) . $group_by, 1) . ")";
			}
			$query = implode(" UNION ALL ", $union);
		}
		adminer()->dumpData($TABLE, "table", $query, $select_export, $where_export, ($is_group ? $group : array()), $order);
		adminer()->dumpFooter();
		exit;
	}

	if (!adminer()->selectEmailProcess($where, $foreign_keys)) {
		if ($_POST["save"] || $_POST["delete"]) { // edit
			$result = true;
			$affected = 0;
			$begin = false;
			$set = array();
			if (!$_POST["delete"]) {
				foreach ($fields as $name => $val) {
					$idf = bracket_escape($name);
					if (isset($_POST["fields"][$idf]) || $_FILES["fields-$idf"]) {
						$val = process_input($fields[$name]);
						if ($val !== null && ($_POST["clone"] || $val !== false)) {
							$set[idf_escape($name)] = ($val !== false ? $val : idf_escape($name));
						}
					}
				}
			}
			if ($_POST["delete"] || $set) {
				$query = ($_POST["clone"] ? "INTO " . table($TABLE) . " (" . implode(", ", array_keys($set)) . ")\nSELECT " . implode(", ", $set) . "\nFROM " . table($TABLE) : "");
				if ($_POST["all"] || ($primary && is_array($_POST["check"])) || $is_group) {
					$result = ($_POST["delete"]
						? driver()->delete($TABLE, $where_check)
						: ($_POST["clone"]
							? queries("INSERT $query$where_check" . driver()->insertReturning($TABLE))
							: driver()->update($TABLE, $set, $where_check)
						)
					);
					$affected = connection()->affected_rows;
					if (is_object($result)) { // PostgreSQL with RETURNING fills num_rows
						$affected += $result->num_rows;
					}
				} else {
					$begin = count((array) $_POST["check"]) > 1 && driver()->begin();
					foreach ((array) $_POST["check"] as $val) {
						// where is not unique so OR can't be used
						$where2 = "\nWHERE " . ($where ? implode(" AND ", $where) . " AND " : "") . where_check($val, $fields);
						$result = ($_POST["delete"]
							? driver()->delete($TABLE, $where2, 1)
							: ($_POST["clone"]
								? queries("INSERT" . limit1($TABLE, $query, $where2))
								: driver()->update($TABLE, $set, $where2, 1)
							)
						);
						if (!$result) {
							break;
						}
						$affected += connection()->affected_rows;
					}
					if ($begin && $result && !driver()->commit()) { // $result is not overwritten to keep the Result object for last_id()
						$result = false;
					}
				}
			}
			$message = lang('%d item(s) have been affected.', $affected);
			if ($_POST["clone"] && $result && $affected == 1) {
				$last_id = last_id($result);
				if ($last_id) {
					$message = lang('Item%s has been inserted.', " $last_id");
				}
			}
			queries_redirect(remove_from_uri($_POST["all"] && $_POST["delete"] ? "page|next" : ""), $message, $result);
			if ($begin) {
				driver()->rollback(); // after queries_redirect() to not overwrite error
			}
			if (!$_POST["delete"]) {
				$post_fields = (array) $_POST["fields"];
				edit_form($TABLE, array_intersect_key($fields, $post_fields), $post_fields, !$_POST["clone"], $error);
				page_footer();
				exit;
			}

		} elseif (!$_POST["import"]) { // modify
			$result = true;
			$affected = 0;
			$begin = count((array) $_POST["val"]) > 1 && driver()->begin();
			foreach ((array) $_POST["val"] as $unique_idf => $row) {
				$set = array();
				foreach ($row as $key => $val) {
					$key = bracket_escape($key, true); // true - back
					$set[idf_escape($key)] = (preg_match('~char|text|string~', $fields[$key]["type"]) || $val != "" ? adminer()->processInput($fields[$key], $val) : "NULL");
				}
				$result = driver()->update(
					$TABLE,
					$set,
					// true - back
					" WHERE " . ($where ? implode(" AND ", $where) . " AND " : "") . where_check(bracket_escape($unique_idf, true), $fields),
					($is_group || $primary ? 0 : 1),
					" "
				);
				if (!$result) {
					break;
				}
				$affected += connection()->affected_rows;
			}
			if ($begin) {
				$result = $result && driver()->commit();
			}
			queries_redirect(remove_from_uri(), lang('%d item(s) have been affected.', $affected), $result);
			if ($begin) {
				driver()->rollback(); // after queries_redirect() to not overwrite error
			}

		} else { // import
			save_settings(array("format" => $_POST["separator"]), "adminer_import");
			$file = get_file("csv_file", true);
			if (!is_string($file)) {
				$error = upload_error($file);
			} elseif (!preg_match('~~u', $file)) {
				$error = lang('File must be in UTF-8 encoding.');
			} else {
				$cols = array_keys($fields);
				$separator = ($_POST["separator"] == "csv" ? "," : ($_POST["separator"] == "tsv" ? "\t" : ";"));
				$csv = parse_csv($file, $separator);
				$affected = count($csv);
				driver()->begin();
				$rows = array();
				foreach ($csv as $key => $values) {
					if (!$key && (driver()->primary != "" || !array_diff($values, $cols))) { //! doesn't work with column names containing ",\n
						// first row corresponds to column names - use it for table structure; the drivers without a schema don't know all columns and their order
						$cols = $values;
						$affected--;
					} else {
						$set = array();
						foreach ($values as $i => $col) {
							$field = idx($fields, $cols[$i], array("null" => true)); // unknown in the drivers without a schema
							$set[idf_escape($cols[$i])] = ($col == "" && $field["null"] ? "NULL" : q(csv_value($col)));
						}
						$rows[] = $set;
					}
				}
				$result = (!$rows || driver()->insertUpdate($TABLE, $rows, $primary));
				if ($result) {
					driver()->commit();
				}
				queries_redirect(remove_from_uri("page|next"), lang('%d row(s) have been imported.', $affected), $result);
				driver()->rollback(); // after queries_redirect() to not overwrite error
			}
		}
	}
}

$table_name = adminer()->tableName($table_status);
if (is_ajax()) {
	page_headers();
	ob_start();
} else {
	page_header(
		lang('Select') . ": $table_name",
		$error,
		array(),
		"",
		(!$fields && support("table")),
		($fields ? doc_link(array(JUSH => driver()->tableHelp($TABLE, is_view($table_status)))) : "")
	);
}

$set = null;
if (isset($rights["insert"]) || !support("table")) {
	$set = "";
	foreach ((array) $_GET["where"] as $val) {
		$value = $val["val"];
		if (is_array($value)) { // enum checkboxes in Editor send the values prefixed by "val-"
			$value = (count($value) == 1 && preg_match('~^val-(.*)~s', reset($value), $match) ? $match[1] : "");
		}
		if (
			$val["col"] != "" && $value != ""
			&& ($val["op"] == "=" || (!$val["op"] && (is_array($val["val"]) || !preg_match('~[_%]~', $value)))) // an empty operator means LIKE in Editor
		) {
			$set .= "&set[" . url_escape(bracket_escape($val["col"])) . "]=" . url_escape($value);
		}
	}
}
adminer()->selectLinks($table_status, $set);

if (!$columns && support("table")) {
	echo "<p class='error'>" . lang('Unable to select the table.') . "\n";
} else {
	echo "<form id='form'>\n";
	echo "<div hidden>";
	hidden_fields_get();
	echo (DB != "" ? input_hidden("db", DB) . (isset($_GET["ns"]) ? input_hidden("ns", $_GET["ns"]) : "") : ""); // not used in Editor
	echo input_hidden("select", $TABLE);
	echo "</div>\n";
	adminer()->selectColumnsPrint($select, $columns);
	adminer()->selectSearchPrint($where, $search_columns, $indexes, $table_status);
	adminer()->selectOrderPrint($order, $order_columns, $indexes);
	adminer()->selectLimitPrint($limit);
	if ($text_length !== null) {
		adminer()->selectLengthPrint($text_length);
	}
	adminer()->selectActionPrint($indexes);

	// the form carries a signature of the conditions, sending the form again confirms them also without Sec-Fetch-Site (old browsers, HTTP)
	$sql_conditions = array();
	foreach ((array) $_GET["where"] as $val) {
		if ($val["op"] == "SQL") {
			$sql_conditions[] = $val["val"];
		}
	}
	$sql_sig = ($sql_conditions && $_SERVER["HTTP_SEC_FETCH_SITE"] != "same-origin" ? hash_hmac('sha256', json_encode(array($TABLE, $sql_conditions)), $_SESSION["token"]) : "");
	echo ($sql_sig ? input_hidden("sql_sig", $sql_sig) : "");

	echo "</form>\n";

	if ($sql_sig && $_GET["sql_sig"] !== $sql_sig) {
		echo "<p class='error'>" . lang('Invalid CSRF token. Submit the form again.') . ' ' . lang('If you did not send this request from Adminer, close this page.') . "\n";
		page_footer();
		exit;
	}

	$page = $_GET["page"];
	$found_rows = null;
	if ($page == "last") {
		$found_rows = get_val(count_rows($TABLE, $where, $is_group, $group));
		$page = floor(max(0, intval($found_rows) - 1) / $limit);
	}

	$select2 = $select;
	$group2 = $group;
	if (!$select2) {
		$select2[] = "*";
		$convert_fields = convert_fields($columns, $fields, $select);
		if ($convert_fields) {
			$select2[] = substr($convert_fields, 2);
		}
	}
	foreach ($select as $key => $val) {
		$field = $fields[idf_unescape($val)];
		if ($field && ($as = convert_field($field))) {
			$select2[$key] = "$as AS $val";
		}
	}
	if (JUSH == "pgsql" || JUSH == "mssql") {
		// alias functions so that e.g. COUNT(DISTINCT a) and COUNT(*) don't collapse into a single 'count' column in fetch_assoc()
		foreach ((array) $_GET["columns"] as $key => $val) {
			if (isset($select2[$key]) && $val["fun"]) {
				$select2[$key] .= " AS " . idf_escape(apply_sql_function($val["fun"], ($val["col"] != "" ? $val["col"] : "*")));
			}
		}
	}
	if (!$is_group && $unselected) {
		foreach ($unselected as $key => $val) {
			$select2[] = idf_escape($key);
			if ($group2) {
				$group2[] = idf_escape($key);
			}
		}
	}
	$result = driver()->select($TABLE, $select2, $where, $group2, $order, $limit, $page, true);

	if (!is_object($result)) { // a query returning no result set can succeed, e.g. a multi-statement query in PostgreSQL
		echo "<p class='error'>" . (adminer()->error() ?: lang('Unknown error.')) . "\n";
	} else {
		$email_fields = array();
		$rows = array();
		while ($row = $result->fetch_assoc()) {
			if ($page && JUSH == "oracle") {
				unset($row["RNUM"]);
			}
			$rows[] = $row;
		}

		// after Driver::select(), $_GET["next"] holds the cursor of the following page, "" if there is none
		$has_next = ($limit && (support("cursor") ? $_GET["next"] != "" : count($rows) >= $limit));
		if (is_ajax() && $has_next) {
			header("X-Next-Page: " . pagination_href($page + 1)); // the AJAX response contains only the rows so the link is not printed
		}

		if ($_GET["modify"] && $rows) { // without modify, the values are printed as links, only the checked checkboxes are sent
			$max_rows = max_input_vars(count($rows[0]) + 1, 20); // 1 - the checkbox of each row, 20 - the other inputs
			echo ($max_rows && count($rows) > $max_rows ? "<p class='error'>" . max_input_vars_error() . "\n" : "");
		}
		echo "<form method='post' enctype='multipart/form-data'" . on_upload_progress($upload_progress) . ">\n";

		// use count($rows) without LIMIT, COUNT(*) without grouping, FOUND_ROWS otherwise (slowest)
		if ($_GET["page"] != "last" && $limit && $group && $is_group && JUSH == "sql") {
			$found_rows = get_val(" SELECT FOUND_ROWS()"); // space to allow mysql.trace_mode
		}

		if (!$rows) {
			echo "<p class='message'>" . lang('No rows.') . "\n";
		} else {
			$backward_keys = adminer()->backwardKeys($TABLE, $table_name);

			$result_columns = array(); // result column key => ["fun" => applied function, "col" => column the function is applied to]
			reset($select);
			foreach ($rows[0] as $key => $val) {
				if (!isset($unselected[$key])) {
					/** @var array{fun?:string, col?:string} */
					$val = idx($_GET["columns"], key($select)) ?: array();
					// $select is empty for SELECT * - the result column key is the column name
					$result_columns[$key] = array("fun" => $val["fun"], "col" => ($select ? $val["col"] : $key));
					next($select);
				}
			}

			echo "<div class='scrollable'>";
			echo "<table id='table' class='nowrap checkable odds'"
				. on('click', 'tableClick') . on('dblclick', 'tableClick') . on('keydown', 'editingKeydown') . ">\n";
			echo "<thead><tr>" . (!$group && $select
				? ""
				: "<td class='hover check sticky'><input type='checkbox' id='all-page' class='jsonly' title='" . lang('All rows on this page') . "'" . on('click', 'formCheck', '^check') . ">");
			$names = array();
			$rank = 1;
			foreach ($result_columns as $key => $val) {
				$field = $fields[$val["col"]];
				$name = ($field ? adminer()->fieldName($field, $rank) : ($val["fun"] ? ($val["col"] != "" ? h($val["col"]) : "*") : h($key)));
				if ($name != "") {
					$rank++;
					$names[$key] = $name;
					$column = idf_escape($key);
					$href = remove_from_uri('(order|desc)[^=]*|page|next') . '&order[0]=' . url_escape($key); // next - the cursor is bound to the previous order
					$desc = "&desc[0]=1";
					$sort_column = preg_replace('~ DESC( NULLS LAST)?$~', '', $order[0]);
					$sorted = ($sort_column == $column || $sort_column == $key); // $sort_column == $key - COUNT(*)
					echo "<th id='th[" . h(bracket_escape($key)) . "]'" . ($sorted ? " aria-sort='" . ($sort_column == $order[0] ? "ascending" : "descending") . "'" : "") . ">";
					$fun = apply_sql_function(h($val["fun"]), $name);
					$sortable = isset($field["privileges"]["order"]) || $val["fun"];
					echo ($sortable ? "<a href='" . h($href . ($sorted && $sort_column == $order[0] ? $desc : '')) . "'>$fun</a>" : $fun);
					echo doc_link(array(JUSH => idx($field, "doc")));
					$menu = ($sortable ? "<a href='" . h($href . $desc) . "' title='" . lang('descending') . "' class='text'> ↓</a>" : '');
					if (!$val["fun"] && isset($field["privileges"]["where"])) {
						$menu .= "<a href='#fieldset-search' title='" . lang('Search') . "' class='text jsonly'" . on('click', 'selectSearch', $key) . "> =</a>";
					}
					echo ($menu ? "<span class='column'>$menu</span>" : "");
				}
			}

			$lengths = array();
			if ($_GET["modify"]) {
				foreach ($rows as $row) {
					foreach ($row as $key => $val) {
						$lengths[$key] = max($lengths[$key], min(40, utf8_length((string) $val)));
					}
				}
			}

			$highlights = array(); // column => regular expressions matching the searched values
			$highlight_nulls = array(); // column => true
			foreach ((array) $_GET["where"] as $val) {
				$val += array("col" => "", "op" => "", "val" => "");
				$col = $val["col"];
				$search = $val["val"];
				if (
					!is_array($search) // $search is an array in Editor for enum
					&& ($search != "" || preg_match('~NULL$~', $val["op"]))
					&& (!$val["op"] || in_array($val["op"], adminer()->operators($table_status)))
				) {
					$like = strtr(preg_quote($search), array("%" => ".*?", "_" => "."));
					$patterns = array("LIKE %%" => $like, "ILIKE %%" => $like, "REGEXP" => $search)
						+ (JUSH == "pgsql" ? array("~" => $search, "~*" => $search) : array()) // ~ in IGDB is not a regular expression
						+ ($col != "" ? array() : array( // the other operators would highlight the whole column
							"=" => '^' . preg_quote($search) . '\z',
							"IN" => '^(?:' . implode("|", array_map('preg_quote', array_map('trim', explode(",", $search)))) . ')\z',
							"LIKE" => "^$like\\z",
							"ILIKE" => "^$like\\z",
							"FIND_IN_SET" => '(?<=^|,)' . preg_quote($search) . '(?=,|\z)',
						));
					foreach (($col != "" ? array($col => $fields[$col]) : $fields) as $name => $field) {
						if ($col != "" || is_searchable($field, $val)) {
							$op = $val["op"] ?: (!preg_match('~' . text_type() . '~', $field["type"]) ? "IN" : (preg_match('~%~', $search) ? "LIKE" : "LIKE %%")); // Editor
							if (isset($patterns[$op])) {
								$ci = preg_match('~^ILIKE|\*$~', $op) || ($op != "~" && preg_match('~^(sql|mssql|sqlite)$~', JUSH)); // ~* is case-insensitive in PostgreSQL
								$highlights[$name][] = "(?" . ($ci ? "i" : "") . ":$patterns[$op])";
							} elseif ($op == "IS NULL" && $col == "") {
								$highlight_nulls[$name] = true;
							}
						}
					}
				}
			}

			echo ($backward_keys ? "<th>" . lang('Relations') : "") . "<tbody>\n";
			$text_href = h(remove_from_uri("text_length") . "&text_length=");
			if (is_ajax()) {
				ob_end_clean();
			}

			foreach (adminer()->rowDescriptions($rows, $foreign_keys) as $n => $row) {
				$unique_array = unique_array($rows[$n], $indexes);
				$has_key = ($unique_array || $is_group); // the grouped columns identify the row
				if (!$unique_array) {
					$unique_array = array();
					foreach ($rows[$n] as $key => $val) {
						// the columns added to identify the row are not in $result_columns, they never have a function
						if (!in_array(idx(idx($result_columns, $key, array()), "fun"), driver()->grouping)) {
							$unique_array[$key] = $val;
						}
					}
				}
				$unique_idf = "";
				$i = 0;
				foreach ($unique_array as $key => $val) {
					$result_column = idx($result_columns, $key, array()); // the columns added to identify the row are not selected
					if ($select && $result_column && !isset($fields[$result_column["col"]])) {
						continue; // an expression typed by a plugin can't identify the row
					}
					$fun = idx($result_column, "fun", "");
					$col = ($fun ? $result_column["col"] : $key);
					$field = (array) $fields[$col];
					$is_binary = is_blob($field); // binary and varbinary are converted to hexadecimal so they are not shortened
					if (!$fun && strlen($val) > 64 && driver()->md5(idf_escape($col), $field)) {
						$fun = "md5"; // the value is too long for the URL
						$val = md5($is_binary ? (string) driver()->value($val, $field) : $val); // value() decodes bytea in PostgreSQL
					}
					if ($fun) {
						// indexed, the same column can be selected with two functions; the value is omitted if it is NULL
						$unique_idf .= "&fun[$i]=" . url_escape($fun) . "&col[$i]=" . url_escape($col) . ($val !== null ? "&val[$i]=" . url_escape($val === false ? "f" : $val) : "");
						$i++;
					} else {
						$unique_idf .= "&" . ($val !== null
							? "where[" . url_escape(bracket_escape($col)) . "]=" . url_escape($val === false ? "f" : $val)
							: "null[]=" . url_escape($col)
						);
					}
				}

				// the row is named by its displayed key cells or by its first cell
				$idf = bracket_escape($unique_idf);
				$label_id = function ($key) use ($idf) {
					$id = "val[$idf][" . bracket_escape($key) . "]";
					return (preg_match('~\s~', $id) ? "" : h($id)); // whitespace would separate the ids in aria-labelledby
				};
				$label_ids = array_filter(array_map($label_id, ($has_key ? array_keys(array_intersect_key($unique_array, $names)) : array())));
				if (!$label_ids && $names) {
					$label_ids = array_filter(array($label_id(key($names))));
				}
				$label_ids = implode(" ", $label_ids);

				echo "<tr>" . (!$group && $select ? "" : "<td class='hover check sticky'>"
					. ($is_group || information_schema(DB) ? "" : "<a href='" . h(ME . "edit=" . url_escape($TABLE) . $unique_idf) . "' class='edit'"
						. ($label_ids ? " id='edit-$n' aria-labelledby='edit-$n $label_ids'" : "") . ">" . lang('edit') . "</a> ")
					. checkbox("check[]", substr($unique_idf, 1), in_array(substr($unique_idf, 1), (array) $_POST["check"]), "", "", "", $label_ids)
				);

				foreach ($row as $key => $val) {
					if (isset($names[$key])) {
						$fun = $result_columns[$key]["fun"];
						$col = $result_columns[$key]["col"];
						$field = (array) $fields[$key];
						if ($val != "" && (!isset($email_fields[$key]) || $email_fields[$key] != "")) {
							$email_fields[$key] = (is_mail($val) ? $names[$key] : ""); //! filled e-mails can be contained on other pages
						}

						$link = "";
						if (is_blob($field) && $val != "") {
							$link = ME . 'download=' . url_escape($TABLE) . '&field=' . url_escape($key) . $unique_idf;
						}
						if (!$link && $val !== null) { // link related items
							foreach ((array) $foreign_keys[$key] as $foreign_key) {
								if (count($foreign_keys[$key]) == 1 || end($foreign_key["source"]) == $key) {
									$link = "";
									foreach ($foreign_key["source"] as $i => $source) {
										$link .= where_link($i, $foreign_key["target"][$i], $rows[$n][$source]);
									}
									// InnoDB supports non-UNIQUE keys
									$link = ($foreign_key["db"] != "" ? preg_replace('~&db=[^&]*~', "&db=" . url_escape($foreign_key["db"]), ME) : ME)
										. 'select=' . url_escape($foreign_key["table"]) . $link;
									if ($foreign_key["ns"] != "") {
										$link = preg_replace('~&ns=[^&]*~', "&ns=" . url_escape($foreign_key["ns"]), $link);
									}
									if (count($foreign_key["source"]) == 1) {
										break;
									}
								}
							}
						}
						if ($fun == "count" && $col == "") { // COUNT(*)
							$link = ME . "select=" . url_escape($TABLE);
							$i = 0;
							foreach ((array) $_GET["where"] as $v) {
								if (!array_key_exists($v["col"], $unique_array)) {
									$link .= where_link($i++, $v["col"], $v["val"], $v["op"]);
								}
							}
							foreach ($unique_array as $k => $v) {
								if (idx(idx($result_columns, $k, array()), "fun")) {
									$link = ""; // a search condition can't apply a function so the rows of the group can't be found
									break;
								}
								$link .= where_link($i++, $k, $v);
							}
						}

						$html = select_value($val, $link, $field, $text_length, ($fun ? array() : idx($highlights, $key, array())));
						if ($val === null && !$fun && isset($highlight_nulls[$key])) {
							$html = "<mark>$html</mark>";
						}
						// PHP decodes the parameter name once and then parses the brackets, the identifier must not contain any
						$idf = bracket_escape($unique_idf);
						$id = h("val[$idf][" . bracket_escape($key) . "]");
						$posted = idx(idx($_POST["val"], $idf), bracket_escape($key));
						$update = idx($field["privileges"], "update") && !is_identity_always($field);
						$edit_val = $rows[$n][$key]; // $val can be replaced by rowDescriptions()
						$editable = !is_array($row[$key]) && !is_blob($field) && is_utf8($edit_val) && !$fun && !$field["generated"] && $update;
						$type = ($fun == "min" || $fun == "max" ? $fields[$col]["type"] : $field["type"]);
						$text = preg_match('~text|json|lob~', $type);
						$is_number = preg_match(number_type(), $type) || preg_match('~^(avg|ceil|char_length|count|count distinct|floor|len|length|round|sum|time_to_sec)$~', $fun);
						echo "<td id='$id'" . ($is_number && ($val === null || is_numeric(strip_tags($html)) || $type == "money") ? " class='number'" : "");
						if (($_GET["modify"] && $editable && $edit_val !== null) || $posted !== null) {
							$h_value = h($posted !== null ? $posted : $edit_val);
							echo ">" . ($text
								? "<textarea name='$id' cols='30' rows='" . (substr_count($edit_val, "\n") + 1) . "'>\n$h_value</textarea>" // \n to preserve the leading newline
								: "<input name='$id' value='$h_value' size='$lengths[$key]'>"
							);
						} else {
							$long = (strpos($html, "<i>…</i>") !== false); // at 0 with text_length=0
							if ($long && !$fun && $field && $val === $edit_val) {
								// out of the wrapping elements - a link can't be nested in the link to a related item, syntax highlighting rewrites <code>
								$html = preg_replace('~<i>…</i>((</\w+>)*)$~', "\\1<a href='" . addcslashes($text_href, '\\$') . "'" . on('click', 'selectLoadText') . ">…</a>", $html);
							}
							$edit_text = adminer()->editVal($edit_val, $field); // processInput() converts it back
							echo ($update
								? " data-text='" . ($long ? 2 : ($text ? 1 : 0)) . "'"
									. ($editable ? "" : " data-warning='" . lang('Use the edit link to modify this value.') . "'")
									// the displayed text differs from the value if it is NULL, a description or if a plugin changes it in selectVal(), long text is loaded by AJAX
									. ($editable && !$long && html_entity_decode(strip_tags($html), ENT_QUOTES, "UTF-8") !== $edit_text
										? " data-value='" . h($edit_text) . "'"
										: ""
									)
								: ""
							) . ">$html";
						}
					}
				}

				if ($backward_keys) {
					echo "<td>";
				}
				adminer()->backwardKeysPrint($backward_keys, $rows[$n]);
				echo "</tr>\n"; // close to allow white-space: pre
			}

			if (is_ajax()) {
				exit;
			}
			echo "</table>\n";
			echo "</div>\n";
		}

		if (!is_ajax()) {
			$adminer_import = get_settings("adminer_import");

			if ($rows || $page || $has_next) { // $has_next - a cursor driver can return no rows on the first page
				$exact_count = true;
				if ($_GET["page"] != "last") {
					if (!$limit || (count($rows) < $limit && ($rows || !$page))) {
						$found_rows = ($page ? $page * $limit : 0) + count($rows);
					} elseif (JUSH != "sql" || !$is_group) {
						$found_rows = ($is_group ? null : found_rows($table_status, $where));
						$exact_count = !driver()->hasEstimatedRows();
						if ($found_rows === null || (!$exact_count && $found_rows < max(1e4, 2 * ($page + 1) * $limit))) {
							// slow with big tables
							$found_rows = first(slow_query(count_rows($TABLE, $where, $is_group, $group)));
							$exact_count = true;
						}
					}
				}

				if (!support("cursor")) { // the number of the following rows is known
					$has_next = (($found_rows === false ? count($rows) + 1 : $found_rows - $page * $limit) > $limit);
				}

				$pagination = ($limit && ($has_next || $page));
				if ($pagination) {
					echo ($has_next
						? '<p><a href="' . h(pagination_href($page + 1)) . '" class="loadmore"'
							. on('click', 'selectLoadMore', lang('Loading…')) . '>'
							. lang('Load more data') . '</a>'
						: ''
					);
					echo "\n";
				}

				echo "<div class='footer'><div>\n";
				if ($pagination) {
					// display first, previous 4, next 4 and last page
					$max_page = ($found_rows === false
						? $page + ($rows ? (count($rows) >= $limit ? 2 : 1) : 0)
						: floor(($found_rows - 1) / $limit)
					);
					echo "<fieldset><legend>" . lang('Page') . "</legend>";
					if (!support("cursor")) {
						echo pagination(0, $page) . ($page > 5 ? " …" : "");
						for ($i = max(1, $page - 4); $i < min($max_page, $page + 5); $i++) {
							echo pagination($i, $page);
						}
						if ($max_page > 0) {
							echo ($page + 5 < $max_page ? " …" : "");
							echo ($exact_count && $found_rows !== false
								? pagination($max_page, $page)
								: " <a href='" . h(remove_from_uri("page") . "&page=last") . "' title='~$max_page'>" . lang('last') . "</a>"
							);
						}
					} else { // only the existence of the following page is known
						echo pagination(0, $page) . ($page > 1 ? " …" : "");
						echo ($page ? pagination($page, $page) : "");
						echo ($has_next ? pagination($page + 1, $page) . " …" : "");
					}
					echo "</fieldset>\n";
				}

				echo "<fieldset>";
				echo "<legend>" . lang('Whole result') . "</legend>";
				$display_rows = ($exact_count ? "" : "~ ") . $found_rows;
				$label = ($found_rows !== false ? ($exact_count ? "" : "~ ") . lang('%d row(s)', $found_rows) : "");
				echo checkbox("all", 1, 0, $label, on('click', 'countRows', $display_rows)) . "\n";
				echo "</fieldset>\n";

				if (adminer()->selectCommandPrint()) {
					?>
<fieldset<?php echo ($_GET["modify"] ? '' : " title='" . lang('Ctrl+click on a value to modify it.') . "'"); ?>>
<legend><a href='<?php echo h($_GET["modify"] ? remove_from_uri("modify") : relative_uri() . "&modify=1"); ?>'><?php echo lang('Modify'); ?></a></legend><div>
<input type='submit' id='save' value='<?php echo lang('Save'); ?>'<?php echo ($_GET["modify"] || $_POST["val"] ? '' : " class='jsonly' disabled"); ?>>
</div></fieldset>

<fieldset><legend><?php echo lang('Selected'); ?> <span id="selected"></span></legend><div>
<input type='submit' name='edit' value='<?php echo lang('Edit'); ?>'>
<?php echo (support("sql") ? "<input type='submit' name='clone' value='" . lang('Clone') . "'>\n" : ""); // uses INSERT SELECT ?>
<input type='submit' name='delete' value='<?php echo lang('Delete'); ?>'<?php echo confirm(); ?>>
</div></fieldset>
<?php
				}

				$format = adminer()->dumpFormat();
				foreach ((array) $_GET["columns"] as $column) {
					if ($column["fun"] || ($column["col"] != "" && !isset($fields[$column["col"]]))) { // an expression typed by a plugin has no column to insert into
						unset($format['sql']);
						break;
					}
				}
				if ($format) {
					print_fieldset("export", lang('Export') . " <span id='selected2'></span>");
					$output = adminer()->dumpOutput();
					echo ($output ? html_select("output", $output, $adminer_import["output"]) . " " : "");
					echo html_select("format", $format, $adminer_import["format"]);
					echo " <input type='submit' name='export' value='" . lang('Export') . "'>\n";
					echo "</div></fieldset>\n";
				}

				adminer()->selectEmailPrint(array_filter($email_fields, 'strlen'), $columns);
				echo "</div></div>\n";
			}

			if (adminer()->selectImportPrint()) {
				echo "<p>";
				echo "<a href='#import' class='toggle'>" . lang('Import') . "</a>";
				echo "<span id='import'" . ($_POST["import"] ? "" : " class='hidden'") . ">: ";
				echo ($upload_progress ? input_hidden(ini_get("session.upload_progress.name"), $upload_progress) : "");
				echo file_input(" name='csv_file'", " "
					. html_select("separator", array("csv" => "CSV,", "csv;" => "CSV;", "tsv" => "TSV"), $adminer_import["format"])
					. " <input type='submit' name='import' value='" . lang('Import') . "'>"
					. ($upload_progress ? " <progress class='jsonly hidden' max='1' value='0'></progress>" : ""))
				;
				echo "</span>";
			}

			echo input_token();
			echo "</form>\n";
			echo (!$group && $select ? "" : script("tableCheck();"));
		}
	}
}

if (is_ajax()) {
	ob_end_clean();
	exit;
}
