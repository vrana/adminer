<?php
namespace Adminer;

$PROCEDURE = ($_GET["name"] ?: $_GET["call"]);
$routine_type = (isset($_GET["callf"]) ? "FUNCTION" : "PROCEDURE");
$routine = routine($_GET["call"], $routine_type);
$is_trigger = (idx($routine["returns"], "type") == "trigger"); // PostgreSQL calls a trigger function only from a trigger

page_header(($is_trigger ? lang('Triggers') : lang('Call')) . ": " . h($PROCEDURE), $error, "#routines", "", !$routine, (isset($_GET["callf"]) ? "" : doc_link(array( // a function is called by SELECT
	'sql' => "call.html",
	'pgsql' => "sql-call.html",
	'cockroach' => "call",
	'mssql' => "t-sql/language-elements/execute-transact-sql",
))));

$in = array();
$out = array();
foreach ($routine["fields"] as $i => $field) {
	if (substr($field["inout"], -3) == "OUT" && JUSH == 'sql') {
		$out[$i] = "@" . idf_escape($field["field"]) . " AS " . idf_escape($field["field"]);
	}
	if (!$field["inout"] || preg_match('~^(IN|OUTPUT)~', $field["inout"])) { // T-SQL accepts a constant for an OUTPUT parameter, it only doesn't return the value
		$in[] = $i;
	}
}

if (!$error && $_POST) {
	$call = array();
	foreach ($routine["fields"] as $key => $field) {
		$val = "";
		if (in_array($key, $in)) {
			$val = process_input($field);
			if ($val === false) {
				$val = "''";
			}
			if (isset($out[$key])) {
				connection()->query("SET @" . idf_escape($field["field"]) . " = $val");
			}
		}
		if (isset($out[$key])) {
			$call[] = "@" . idf_escape($field["field"]);
		} elseif (in_array($key, $in)) {
			$call[] = $val;
		}
	}

	$args = implode(", ", $call);
	$query = (isset($_GET["callf"]) || JUSH != "mssql"
		? (isset($_GET["callf"]) ? "SELECT " : "CALL ") . (idx($routine["returns"], "type") == "record" ? "* FROM " : "") . table($PROCEDURE) . "($args)"
		: "EXEC " . table($PROCEDURE) . ($args != "" ? " $args" : "") // T-SQL calls a procedure by EXEC without parentheses
	);
	$start = microtime(true);
	$result = connection()->multi_query($query);
	$affected = connection()->affected_rows; // getting warnings overwrites this
	echo adminer()->selectQuery($query, $start, !$result);

	if (!$result) {
		echo "<p class='error'>" . adminer()->error() . "\n";
	} else {
		$connection2 = connect();
		if ($connection2) {
			$connection2->select_db(DB);
		}

		do {
			$result = connection()->store_result();
			if (is_object($result)) {
				print_select_result($result, $connection2);
			} elseif (connection()->error) {
				echo "<p class='error'>" . adminer()->error() . "\n";
			} else {
				echo "<p class='message'>" . lang('Routine has been called, %d row(s) affected.', $affected)
					. " <span class='time'>" . @date("H:i:s") . "</span>\n" // @ - time zone may be not set
				;
			}
		} while (connection()->next_result());

		if ($out) {
			print_select_result(connection()->query("SELECT " . implode(", ", $out)));
		}
	}
}

if ($is_trigger) {
	$triggers = driver()->routineTriggers($_GET["call"]);
	if ($triggers) {
		echo "<table>\n";
		foreach ($triggers as $i => $row) {
			$id = "trigger-$i";
			$link = preg_replace('~&ns=[^&]*~', "&ns=" . url_escape($row["ns"]), ME);
			echo "<tr><th id='$id'>" . h($row["trigger"])
				. "<td><a href='" . h($link . "table=" . url_escape($row["table"]) . "#triggers") . "'>"
				. ($row["ns"] != $_GET["ns"] ? "<b>" . h($row["ns"]) . "</b>." : "") . h($row["table"]) . "</a>"
				. "<td class='hover'><a href='" . h($link . "trigger=" . url_escape($row["table"]) . "&name=" . url_escape($row["trigger"])) . "'"
				. " id='$id-alter' aria-labelledby='$id-alter $id'>" . lang('Alter') . "</a>\n"
			;
		}
		echo "</table>\n";
	}

} else {
?>
<form method="post">
<?php
if ($in) {
	echo "<table class='layout'>\n";
	foreach ($in as $key) {
		$field = $routine["fields"][$key];
		$name = $field["field"];
		echo "<tr><th id='label-field-$key'>" . adminer()->fieldName($field);
		$value = idx($_POST["fields"], $name);
		$function = idx($_POST["function"], $name, "");
		if ($value != "") {
			if ($field["type"] == "set") {
				$value = implode(",", $value);
			}
		}
		$default = $field["default"];
		if (!$_POST && $default != "") { // the default is an SQL expression, a literal is offered as a value
			$cast = '(:::?[\w ]+)?'; // ::type - PostgreSQL, :::type - CockroachDB
			if (preg_match("~^N?('(?:[^'\\\\]|'')*')$cast\$~", $default, $match)) { // a backslash may escape in MySQL
				$value = idf_unescape($match[1]);
			} elseif (preg_match("~^([-+]?[\\d.]+)$cast\$~", $default, $match)) {
				$value = $match[1];
			} elseif (preg_match("~^NULL$cast\$~i", $default)) {
				$function = "NULL";
			} else {
				$value = $default;
				$function = "SQL";
			}
		}
		input($field, $value, $function, false, false, "label-field-$key"); // param name can be empty
		echo "\n";
	}
	echo "</table>\n";
}
?>
<p>
<input type='submit' value='<?php echo lang('Call'); ?>'>
<?php echo input_token(); ?>
</form>
<?php } ?>

<?php echo adminer()->commentValue($routine_type, $routine['comment']); ?>
