<?php
namespace Adminer;

$TABLE = $_GET["foreign"];
$name = $_GET["name"];
$row = $_POST;

if ($_POST && !$error && !$_POST["add"] && !$_POST["change"] && !$_POST["change-js"]) {
	if (!$_POST["drop"]) {
		$row["source"] = array_filter($row["source"], 'strlen');
		ksort($row["source"]); // enforce input order
		$target = array();
		foreach ($row["source"] as $key => $val) {
			$target[$key] = $row["target"][$key];
		}
		$row["target"] = $target;
	}

	$begin = false;
	if (JUSH == "sqlite") {
		$result = recreate_table($TABLE, $TABLE, array(), array(), array(" $name" => ($row["drop"] ? "" : " " . format_foreign_key($row))));
	} else {
		$constraint = $row["constraint"];
		$alter = "ALTER TABLE " . table($TABLE);
		$drop = "$alter DROP " . (JUSH == "sql" ? "FOREIGN KEY " : "CONSTRAINT ") . idf_escape($name ?: '');
		if ($row["drop"]) {
			$result = queries($drop);
		} else {
			$add = " ADD" . format_foreign_key($row, $constraint);
			if ($name == "") {
				$result = queries($alter . $add);
			} elseif (JUSH == "pgsql" || (JUSH == "sql" && $constraint != $name)) {
				// one statement keeps the original key if creating the new one fails; MySQL can't reuse its name in it
				$result = queries("$drop,$add");
			} else {
				$begin = support("transaction_ddl") && driver()->begin();
				// without a transaction, a failed attempt may have dropped the original key already
				$result = ($begin || idx(foreign_keys($TABLE), $name) ? queries($drop) : true)
					&& queries($alter . $add)
					&& (!$begin || driver()->commit())
				;
			}
		}
	}
	queries_redirect(
		ME . "table=" . url_escape($TABLE),
		($row["drop"] ? lang('Foreign key has been dropped.') : ($name != "" ? lang('Foreign key has been altered.') : lang('Foreign key has been created.'))),
		$result
	);
	if ($begin) {
		driver()->rollback(); // after queries_redirect() to not overwrite error
	}
	if (!$row["drop"]) {
		$error = lang('Source and target columns must have the same data type, there must be an index on the target columns and the referenced data must exist.'); //! no partitioning
	}
}

$not_found = false;
if (!$_POST && $name != "") {
	$foreign_keys = foreign_keys($TABLE);
	$row = idx($foreign_keys, $name, array());
	$not_found = !$row;
}
$name_pattern = str_replace("{table}", $TABLE, adminer()->namePattern("FOREIGN"));
$name_re = "^" . str_replace('\{columns\}', '.*', preg_quote($name_pattern)) . "$";

page_header(
	($name != "" ? lang('Alter foreign key') : lang('Create foreign key')),
	$error,
	array("table" => $TABLE),
	h($name != "" ? $name : $TABLE),
	$not_found,
	doc_link(array(
		'sql' => "innodb-foreign-key-constraints.html",
		'mariadb' => "foreign-keys/",
		'pgsql' => "sql-createtable.html#SQL-CREATETABLE-PARMS-REFERENCES",
		'cockroach' => "foreign-key",
		'mssql' => "t-sql/statements/create-table-transact-sql",
		'oracle' => "sqlrf/constraint.html",
	))
);

if ($_POST) {
	ksort($row["source"]);
	if ($_POST["change"] || $_POST["change-js"]) {
		$row["target"] = array();
	} else {
		$row["source"][] = "";
	}
} elseif ($name != "") {
	$row["source"][] = "";
	$row["constraint"] = $name;
} else {
	$row["table"] = $TABLE;
	$row["source"] = array("");
	$row["constraint"] = str_replace("{columns}", "", $name_pattern);
}
?>

<form role="none" method="post">
<?php
$source = array_keys(fields($TABLE)); //! no text and blob
if ($row["db"] != "") {
	connection()->select_db($row["db"]);
}
$orig_schema = null;
if ($row["ns"] != "") {
	$orig_schema = get_schema();
	set_schema($row["ns"]);
}
$referencable = array_keys(array_filter(table_status('', true), function (array $table_status): bool {
	return !$table_status["dependent"] && fk_support($table_status);
}));
$target = array_keys(fields(in_array($row["table"], $referencable) ? $row["table"] : reset($referencable)));
$attrs = on('change', 'foreignChange');
echo "<p><label>" . lang('Target table') . ": " . html_select("table", $referencable, $row["table"], $attrs) . "</label>\n";
if (support("scheme")) {
	$ns = ($row["ns"] != "" ? $row["ns"] : $_GET["ns"]);
	$schemas = array_filter(adminer()->schemas(), function ($schema) use ($ns) {
		return !driver()->isSystem(DB, $schema) || $schema == $ns || $schema == $_GET["ns"];
	});
	echo "<label>" . lang('Schema') . ": " . html_select("ns", $schemas, $ns, $attrs) . "</label>";
	if ($orig_schema !== null) {
		set_schema($orig_schema);
	}
} elseif (JUSH != "sqlite") {
	$selected = ($row["db"] != "" ? $row["db"] : DB);
	$dbs = array();
	foreach (adminer()->databases() as $db) {
		if (!driver()->isSystem($db) || $db == $selected || $db == DB) {
			$dbs[] = $db;
		}
	}
	echo "<label>" . lang('DB') . ": " . html_select("db", $dbs, $selected, $attrs) . "</label>";
}
if ($row["db"] != "") {
	connection()->select_db(DB);
}
echo input_hidden("change-js");
?>
<noscript><p><input type='submit' name='change' value='<?php echo lang('Change'); ?>'></noscript>
<table<?php echo on('change', 'foreignName', $name_re, $name_pattern); ?>>
<thead><tr><th id="label-source"><?php echo lang('Source'); ?><th id="label-target"><?php echo lang('Target'); ?><tbody>
<?php
$j = 0;
foreach ($row["source"] as $key => $val) {
	echo "<tr>";
	echo "<td>" . html_select("source[" . (+$key) . "]", array(-1 => "") + $source, $val, ($j == count($row["source"]) - 1 ? on('change', 'foreignAddRow') : ""), "label-source");
	echo "<td>" . html_select("target[" . (+$key) . "]", $target, idx($row["target"], $key), "", "label-target");
	$j++;
}
?>
</table>
<p>
<label><?php echo lang('ON DELETE'); ?>: <?php echo html_select("on_delete", array(-1 => "") + explode("|", driver()->onActions), $row["on_delete"]); ?></label>
<label><?php echo lang('ON UPDATE'); ?>: <?php echo html_select("on_update", array(-1 => "") + explode("|", driver()->onActions), $row["on_update"]); ?></label>
<?php echo (support("deferrable") ? html_select("deferrable", array('NOT DEFERRABLE', 'DEFERRABLE', 'DEFERRABLE INITIALLY DEFERRED'), $row["deferrable"]) : ''); ?>
<p>
<input type='submit' value='<?php echo lang('Save'); ?>'>
<noscript><p><input type='submit' name='add' value='<?php echo lang('Add column'); ?>'></noscript>
<?php if ($name != "") { ?>
<input type='submit' name='drop' value='<?php echo lang('Drop'); ?>'<?php echo confirm(lang('Drop %s?', $name)); ?>>
<?php } ?>
<?php
if (JUSH != "sqlite") {
	// expand the fieldset only if the name was typed
	print_fieldset("options", lang('Options'), $row["constraint"] != $name && !preg_match("($name_re)", $row["constraint"]));
	echo "<label>" . lang('Name') . ": <input name='constraint' value='" . h($row["constraint"]) . "' autocapitalize='off'></label>\n";
	echo "</div></fieldset>\n";
}
echo input_token();
?>
</form>
