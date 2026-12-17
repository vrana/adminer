<?php
namespace Adminer;

$TABLE = $_GET["table"];
$fields = fields($TABLE);
if (!$fields) {
	$error = adminer()->error();
}
$table_status = table_status1($TABLE);
$name = adminer()->tableName($table_status);
$error = $error ?: h($table_status["Error"]); // the servers return an error instead of the comment of a table which cannot be opened

page_header(
	($fields && is_view($table_status) ? $table_status['Engine'] == 'materialized view' ? lang('Materialized view') : lang('View') : lang('Table')) . ": " . ($name != "" ? $name : h($TABLE)),
	$error,
	array(),
	"",
	(!$fields && driver()->primary == ""), // an empty table has no fields in the drivers without a schema
	($fields ? doc_link(array(JUSH => driver()->tableHelp($TABLE, is_view($table_status)))) : "")
);

$rights = array();
foreach ($fields as $key => $field) {
	$rights += $field["privileges"];
}
adminer()->selectLinks($table_status, (isset($rights["insert"]) || !support("table") ? "" : null));

$comment = $table_status["Comment"];
if ($comment != "") {
	echo "<p class='nowrap'>" . lang('Comment') . ": " . adminer()->commentValue('TABLE', $comment) . "\n";
}

if ($fields) {
	adminer()->tableStructurePrint($fields, $table_status);
}

/** Print links to tables
* @param list<array{table: string, ns: string}> $tables
*/
function tables_links(array $tables): void {
	echo "<ul>\n";
	foreach ($tables as $row) {
		$link = preg_replace('~&ns=[^&]*~', "&ns=" . url_escape($row["ns"]), ME);
		echo "<li><a href='" . h($link . "table=" . url_escape($row["table"])) . "'>" . ($row["ns"] != $_GET["ns"] ? "<b>" . h($row["ns"]) . "</b>." : "") . h($row["table"]) . "</a>";
	}
	echo "</ul>\n";
}

$inherits = driver()->inheritsFrom($TABLE);
if ($inherits) {
	echo "<h3>" . lang('Inherits from') . "</h3>\n";
	tables_links($inherits);
}

if (support("indexes") && driver()->supportsIndex($table_status)) {
	echo "<div>\n";
	echo "<h3 id='indexes'>" . lang('Indexes') . "</h3>\n";
	$indexes = indexes($TABLE);
	if ($indexes) {
		adminer()->tableIndexesPrint($indexes, $table_status);
	}
	if (driver()->supportsAlterIndex($table_status)) {
		echo '<p class="links hover"><a href="' . h(ME) . 'indexes=' . url_escape($TABLE) . '">' . lang('Alter indexes') . "</a>\n";
	}
	echo "</div>\n";
}

if (!is_view($table_status) && driver()->supportsAlterTable($table_status)) {
	if (fk_support($table_status)) {
		echo "<div>\n";
		echo "<h3 id='foreign-keys'>" . lang('Foreign keys') . "</h3>\n";
		$foreign_keys = foreign_keys($TABLE);
		$alterable = function_exists('Adminer\alter_table'); // IGDB only reads foreign keys
		if ($foreign_keys) {
			echo "<table>\n";
			echo "<thead><tr><th>" . lang('Source') . "<th>" . lang('Target') . "<th>" . lang('ON DELETE') . "<th>" . lang('ON UPDATE') . ($alterable ? "<td class='hover'>" : "") . "<tbody>\n";
			$i = 0;
			foreach ($foreign_keys as $name => $foreign_key) {
				$id = "fk-" . ($i++);
				echo "<tr" . (!is_int($name) ? " title='" . h($name) . "'" : "") . ">"; // SQLite and IGDB identify foreign keys by their position
				echo "<th id='$id'><i>" . implode("</i>, <i>", array_map('Adminer\h', $foreign_key["source"])) . "</i>";
				$link = ($foreign_key["db"] != ""
					? preg_replace('~&db=[^&]*~', "&db=" . url_escape($foreign_key["db"]), ME)
					: ($foreign_key["ns"] != "" ? preg_replace('~&ns=[^&]*~', "&ns=" . url_escape($foreign_key["ns"]), ME) : ME)
				);
				echo "<td><a href='" . h($link . "table=" . url_escape($foreign_key["table"])) . "'>"
					. ($foreign_key["db"] != "" && $foreign_key["db"] != DB ? "<b>" . h($foreign_key["db"]) . "</b>." : "")
					. ($foreign_key["ns"] != "" && $foreign_key["ns"] != $_GET["ns"] ? "<b>" . h($foreign_key["ns"]) . "</b>." : "")
					. h($foreign_key["table"])
					. "</a>"
				;
				echo "(<i>" . implode("</i>, <i>", array_map('Adminer\h', $foreign_key["target"])) . "</i>)";
				echo "<td>" . h($foreign_key["on_delete"]);
				echo "<td>" . h($foreign_key["on_update"]);
				echo ($alterable
					? '<td class="hover"><a href="' . h(ME . 'foreign=' . url_escape($TABLE) . '&name=' . url_escape($name)) . '"'
						. " id='$id-alter' aria-labelledby='$id-alter $id'>" . lang('Alter') . '</a>'
					: ''
				);
				echo "\n";
			}
			echo "</table>\n";
		}
		echo ($alterable ? '<p class="links hover"><a href="' . h(ME) . 'foreign=' . url_escape($TABLE) . '">' . lang('Create foreign key') . "</a>\n" : '');
		echo "</div>\n";
	}

	if (support("check")) {
		echo "<div>\n";
		echo "<h3 id='checks'>" . lang('Checks') . "</h3>\n";
		$check_constraints = driver()->checkConstraints($TABLE);
		if ($check_constraints) {
			echo "<table>\n";
			$i = 0;
			foreach ($check_constraints as $key => $val) {
				$id = "check-" . ($i++);
				echo "<tr" . ($key != $val ? " title='" . h($key) . "'" : "") . ">"; // SQLite identifies unnamed checks by their clause
				echo "<td id='$id'><code class='sql jush-" . JUSH . "'>" . shorten_utf8(preg_replace('~\s+~', ' ', ltrim($val)), 80, "</code>");
				echo "<td class='hover'><a href='" . h(ME . 'check=' . url_escape($TABLE) . '&name=' . url_escape($key)) . "' id='$id-alter' aria-labelledby='$id-alter $id'>"
					. lang('Alter') . "</a>";
				echo "\n";
			}
			echo "</table>\n";
		}
		echo '<p class="links hover"><a href="' . h(ME) . 'check=' . url_escape($TABLE) . '">' . lang('Create check') . "</a>\n";
		echo "</div>\n";
	}
}

if (support(is_view($table_status) ? "view_trigger" : "trigger") && driver()->supportsAlterTable($table_status)) {
	echo "<div>\n";
	echo "<h3 id='triggers'>" . lang('Triggers') . "</h3>\n";
	$triggers = triggers($TABLE);
	if ($triggers) {
		echo "<table>\n";
		$i = 0;
		foreach ($triggers as $key => $val) {
			$id = "trigger-" . ($i++);
			echo "<tr valign='top'><td>" . h($val[0]) . "<td>" . h($val[1]) . "<th id='$id'>" . h($key)
				. "<td class='hover'><a href='" . h(ME . 'trigger=' . url_escape($TABLE) . '&name=' . url_escape($key)) . "' id='$id-alter' aria-labelledby='$id-alter $id'>"
				. lang('Alter') . "</a>";
			$routine = $val[2];
			if ($routine) { // PostgreSQL triggers only call a function which is what users usually want to alter
				$routine_link = preg_replace('~&ns=[^&]*~', "&ns=" . url_escape($routine["ns"]), ME) . 'function=' . url_escape($routine["function"]) . '&name=' . url_escape($routine["name"]);
				echo ", <a href='" . h($routine_link) . "' title='" . h($routine["name"]) . "' id='$id-function' aria-labelledby='$id-function $id'>" . lang('Alter function') . "</a>";
			}
			echo "\n";
		}
		echo "</table>\n";
	}
	echo '<p class="links hover"><a href="' . h(ME) . 'trigger=' . url_escape($TABLE) . '">' . lang('Create trigger') . "</a>\n";
	echo "</div>\n";
}

$shadow = driver()->shadowTables($TABLE);
if ($shadow) {
	echo "<h3 id='shadow-tables'>" . lang('Shadow tables') . "</h3>\n";
	tables_links($shadow);
}

$inherited = driver()->inheritedTables($TABLE);
if ($inherited) {
	echo "<h3 id='partitions'>" . lang('Inherited by') . "</h3>\n";
	$partition = driver()->partitionsInfo($TABLE);
	if ($partition) {
		echo "<p><code class='sql jush-" . JUSH . "'>BY " . h("$partition[partition_by]($partition[partition])") . "</code>\n";
	}
	tables_links($inherited);
}
