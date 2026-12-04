<?php
namespace Adminer;

$TABLE = $_GET["dump"];

if ($_POST && !$error) {
	$default = array("auto_increment" => '');
	foreach (array("type", "routine", "event", "trigger") as $support) {
		if (support($support)) {
			$default[$support . "s"] = '';
		}
	}
	save_settings(
		array_intersect_key($_POST + $default, array_flip(array("output", "format", "db_style", "schema_style", "table_style", "data_style")) + $default),
		"adminer_export"
	);
	$all = (DB == "" || $_GET["ns"] === ""); // all tables of the selected databases or schemas, set_schema() changes $_GET["ns"]
	$tables = array_flip((array) $_POST["tables"]) + array_flip((array) $_POST["data"]);
	$ext = dump_headers(
		(count($tables) == 1 ? key($tables) : DB),
		($all || count($tables) > 1)
	);
	$is_sql = preg_match('~sql~', $_POST["format"]);

	if ($is_sql) {
		echo "-- Adminer " . VERSION . " " . get_driver(DRIVER) . " " . str_replace("\n", " ", connection()->server_info) . " dump\n\n";
		if (JUSH == "sql") {
			echo "SET NAMES utf8;
SET time_zone = '+00:00';
SET foreign_key_checks = 0;
" . ($_POST["data_style"] ? "SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';
" : "") . "
";
			connection()->query("SET time_zone = '+00:00'");
			connection()->query("SET sql_mode = ''");
		}
	}

	$style = $_POST["db_style"];
	$databases = array(DB);
	if (DB == "") {
		$databases = $_POST["databases"];
		if (is_string($databases)) {
			$databases = explode("\n", rtrim(str_replace("\r", "", $databases), "\n"));
		}
	}

	foreach ((array) $databases as $db) {
		adminer()->dumpDatabase($db);
		if (connection()->select_db($db)) {
			if ($is_sql && $style) {
				echo use_sql($db, $style) . ";\n\n";
			}

			foreach (($_GET["ns"] === "" ? (array) $_POST["schemas"] : (DB != "" || !support("scheme") ? array("") : adminer()->schemas())) as $schema) {
				if ($schema != "") {
					if (DB == "" && information_schema(DB, $schema)) {
						continue;
					}
					set_schema($schema);
				}
				if ($is_sql && $_POST["schema_style"] && function_exists('Adminer\use_schema_sql')) {
					echo use_schema_sql($_GET["ns"], $_POST["schema_style"]) . ";\n\n";
				}

				$statuses = ($_POST["table_style"] || $_POST["data_style"] ? table_status('', true) : array());
				$exported = array(); // tables and views whose structure is exported
				$data_tables = array(); // tables and views whose data is exported
				foreach ($statuses as $name => $table_status) {
					if ($all || in_array($name, (array) $_POST["tables"])) {
						$exported[$name] = $table_status;
					}
					if ($all || in_array($name, (array) $_POST["data"])) {
						$data_tables[$name] = $table_status;
					}
				}

				if ($is_sql) {
					// the tables are dropped before the types and routines they use
					if ($_POST["table_style"] == "DROP+CREATE" && function_exists('Adminer\drop_sql')) {
						echo drop_sql($exported);
					}
					if ($_POST["data_style"] == "TRUNCATE+INSERT" && function_exists('Adminer\truncate_all_sql')) {
						$truncated = array();
						foreach ($data_tables as $name => $table_status) {
							// tables re-created below are empty, the others exist in the database and can hold data
							if (!is_view($table_status) && !($_POST["table_style"] == "DROP+CREATE" && isset($exported[$name]))) {
								$truncated[] = $name;
							}
						}
						echo truncate_all_sql($truncated);
					}
					$out = "";

					if ($_POST["types"]) {
						//! types are exported in alphabetical order, not in the order of their dependencies
						foreach (types() as $id => $type) {
							$definition = type_definition($id);
							$object = ($definition["kind"] == 'd' ? "DOMAIN" : "TYPE");
							if ($definition["definition"]) {
								$out .= ($style != 'DROP+CREATE' ? "DROP $object IF EXISTS " . table($type) . ";;\n" : "")
									. "CREATE $object " . table($type) . " $definition[definition];\n\n";
							} else {
								$out .= "-- Could not export type " . preg_replace('~[\r\n]+~', ' ', $type) . "\n\n"; // a line break in the name would end the comment
							}
						}
					}

					if ($_POST["routines"]) {
						foreach (routines() as $row) {
							$name = $row["ROUTINE_NAME"];
							$routine = $row["ROUTINE_TYPE"];
							$info = routine($row["SPECIFIC_NAME"], $routine);
							if ($info["definition"] != "") { // empty if only the definer and privileged users can see it, CREATE without it would be invalid
								$create = create_routine($routine, array("name" => $name) + $info);
								set_utf8mb4($create);
								$out .= ($style != 'DROP+CREATE' ? "DROP $routine IF EXISTS " . table($name) . ";;\n" : "") . "$create;\n\n";
							} else {
								$out .= "-- Could not export " . strtolower($routine) . " " . preg_replace('~[\r\n]+~', ' ', $name) . "\n\n"; // a line break in the name would end the comment
							}
						}
					}

					if ($_POST["events"]) {
						foreach (get_rows("SHOW EVENTS", null, "-- ") as $row) {
							$create = remove_definer(get_val("SHOW CREATE EVENT " . idf_escape($row["Name"]), 3));
							set_utf8mb4($create);
							$out .= ($style != 'DROP+CREATE' ? "DROP EVENT IF EXISTS " . idf_escape($row["Name"]) . ";;\n" : "") . "$create;;\n\n";
						}
					}

					echo ($out && JUSH == 'sql' ? "DELIMITER ;;\n\n$out" . "DELIMITER ;\n\n" : $out);
				}

				if ($_POST["table_style"] || $_POST["data_style"]) {
					$views = array();
					// partitions are created after their parent and hold its rows
					$partitions = array();
					$queue = array();
					foreach ($statuses as $name => $table_status) {
						if (isset($statuses[$table_status["partition_of"]])) {
							$partitions[$table_status["partition_of"]][] = $name;
						} else {
							$queue[] = $name;
						}
					}
					$ordered = array();
					while ($queue) {
						$name = array_shift($queue);
						$ordered[$name] = $statuses[$name];
						$queue = array_merge((array) $partitions[$name], $queue);
					}
					foreach ($ordered as $name => $table_status) {
						$table = array_key_exists($name, $exported);
						$data = (array_key_exists($name, $data_tables) && !array_intersect((array) $partitions[$name], array_keys($data_tables)));
						if ($table || $data) {
							$tmp_file = null;
							if ($ext == "tar") {
								$tmp_file = new TmpFile;
								ob_start(array($tmp_file, 'write'), 1e5);
							}

							adminer()->dumpTable($name, ($table ? $_POST["table_style"] : ""), (is_view($table_status) ? 2 : 0));
							if (is_view($table_status)) {
								$views[] = $name;
							} elseif ($data) {
								$fields = fields($name);
								$select = array("*");
								$convert_fields = convert_fields($fields, $fields);
								if ($convert_fields) {
									$select[] = substr($convert_fields, 2); // 2 - strlen(", ")
								}
								adminer()->dumpData($name, $_POST["data_style"], "", $select); // empty query - the driver selects the rows
							}
							if ($is_sql && $_POST["triggers"] && $table && ($triggers = trigger_sql($name))) {
								echo "\nDELIMITER ;;\n$triggers\nDELIMITER ;\n";
							}

							if ($ext == "tar") {
								ob_end_flush();
								tar_file((DB != "" ? "" : "$db/") . "$name.csv", $tmp_file);
							} elseif ($is_sql) {
								echo "\n";
							}
						}
					}

					// add FKs after creating tables (except in MySQL which uses SET FOREIGN_KEY_CHECKS=0)
					if ($is_sql && $_POST["table_style"] && function_exists('Adminer\foreign_keys_sql')) {
						foreach ($exported as $name => $table_status) {
							if (!is_view($table_status)) {
								echo foreign_keys_sql($name);
							}
						}
					}

					if ($is_sql) { // views are exported by the loop above in other formats
						foreach ($views as $view) {
							adminer()->dumpTable($view, $_POST["table_style"], 1);
						}
					}

					if ($ext == "tar") {
						echo pack("x1024"); // TAR ends with two zero blocks
					}
				}
			}
		}
	}

	adminer()->dumpFooter();
	exit;
}

page_header(lang('Export'), $error, ($_GET["export"] != "" ? array("table" => $_GET["export"]) : array()), h(DB));
?>

<form role="none" method="post">
<table class="layout">
<?php
$db_style = array('', 'USE', 'DROP+CREATE', 'CREATE');
$schema_style = (JUSH == "mssql" ? array('', 'DROP+CREATE', 'CREATE') : $db_style); // MS SQL has nothing like search_path
$table_style = array('', 'DROP+CREATE', 'CREATE');
$data_style = array('', 'TRUNCATE+INSERT', 'INSERT');
if (JUSH == "sql") { //! use insertUpdate() in all drivers
	$data_style[] = 'INSERT+UPDATE';
}
$row = get_settings("adminer_export");
if (!$row) {
	$row = array("output" => "text", "format" => "sql", "db_style" => (DB != "" ? "" : "CREATE"), "schema_style" => "", "table_style" => "DROP+CREATE", "data_style" => "INSERT");
}

echo "<tr><th>" . lang('Output') . "<td>" . html_radios("output", adminer()->dumpOutput(), $row["output"]) . "\n";

echo "<tr><th>" . lang('Format') . "<td>" . html_radios("format", adminer()->dumpFormat(), $row["format"]) . "\n";

echo (JUSH == "sqlite" ? "" : "<tr><th>" . lang('Database') . "<td>" . html_select('db_style', $db_style, $row["db_style"], aria_label(lang('Database')))
	. (support("type") ? checkbox("types", 1, $row["types"], lang('User types')) : "")
	. (support("routine") ? checkbox("routines", 1, $row["routines"], lang('Routines')) : "")
	. (support("event") ? checkbox("events", 1, $row["events"], lang('Events')) : "")
);

echo (function_exists('Adminer\use_schema_sql') ? "<tr><th>" . lang('Schema') . "<td>" . html_select('schema_style', $schema_style, $row["schema_style"], aria_label(lang('Schema'))) : "");

echo "<tr><th>" . lang('Tables') . "<td>" . html_select('table_style', $table_style, $row["table_style"], aria_label(lang('Tables')))
	. checkbox("auto_increment", 1, $row["auto_increment"], lang('Auto Increment'))
	. (support("trigger") ? checkbox("triggers", 1, $row["triggers"], lang('Triggers')) : "")
;

echo "<tr><th>" . lang('Data') . "<td>" . html_select('data_style', $data_style, $row["data_style"], aria_label(lang('Data')));
?>
</table>
<?php adminer()->dumpPrint(); ?>
<p><input type='submit' value='<?php echo lang('Export'); ?>'>
<?php echo input_token(); ?>

<table<?php echo on('click', 'dumpClick'); ?>>
<?php
$prefixes = array();
if ($_GET["ns"] === "" && support("scheme")) { // a driver without schemas has none to list even with an empty ns in the URL
	echo "<thead><tr><th style='text-align: left;'>";
	echo "<label class='block'><input type='checkbox' id='check-schemas' checked class='jsonly'" . title_label(lang('All'), lang('Schema')) . ""
		. on('click', 'formCheck', '^schemas\[') . ">" . lang('Schema') . "</label>";
	echo "<tbody>\n";
	foreach (adminer()->schemas() as $schema) {
		if (!information_schema(DB, $schema)) {
			echo "<tr><td>" . checkbox("schemas[]", $schema, true, $schema, "", "block") . "\n";
		}
	}
} elseif (DB != "") {
	$checked = ($TABLE != "" ? "" : " checked");
	echo "<thead><tr>";
	echo "<th style='text-align: left;'><label class='block'><input type='checkbox' id='check-tables'$checked class='jsonly'" . title_label(lang('All'), lang('Table')) . ""
		. on('click', 'formCheck', '^tables\[') . ">" . lang('Table') . "</label>";
	echo "<th style='text-align: right;'><label class='block'>" . lang('Data') . "<input type='checkbox' id='check-data'$checked class='jsonly'" . title_label(lang('All'), lang('Data')) . ""
		. on('click', 'formCheck', '^data\[') . "></label>";
	echo "<tbody>\n";

	$views = "";
	$tables_list = tables_list();
	foreach ($tables_list as $name => $type) {
		$prefix = preg_replace('~_.*~', '', $name);
		$checked = ($TABLE == "" || $TABLE == (substr($TABLE, -1) == "%" ? "$prefix%" : $name)); //! % may be part of table name
		$print = "<tr><td>" . checkbox("tables[]", $name, $checked, $name, "", "block");
		if ($type !== null && !preg_match('~table~i', $type)) {
			$views .= "$print\n";
		} else {
			echo "$print<td align='right'><label class='block'><span id='Rows-" . h($name) . "'></span>" . checkbox("data[]", $name, $checked, "", aria_label(lang('Data'), $name)) . "</label>\n";
		}
		$prefixes[$prefix]++;
	}
	echo $views;

	if ($tables_list) {
		echo script("ajaxSetHtml('" . js_escape(ME) . "script=db');");
	}

} else {
	$databases = adminer()->databases();
	echo "<thead><tr><th style='text-align: left;'>";
	echo "<label class='block'>"
		. ($databases
			? "<input type='checkbox' id='check-databases'" . ($TABLE == "" ? " checked" : "") . " class='jsonly'" . title_label(lang('All'), lang('Database')) . on('click', 'formCheck', '^databases\[') . ">"
			: "")
		. lang('Database')
		. "</label>"
	;
	echo "<tbody>\n";
	if ($databases) {
		foreach ($databases as $db) {
			if (!information_schema($db)) {
				$prefix = preg_replace('~_.*~', '', $db);
				echo "<tr><td>" . checkbox("databases[]", $db, $TABLE == "" || $TABLE == "$prefix%", $db, "", "block") . "\n";
				$prefixes[$prefix]++;
			}
		}
	} else {
		echo "<tr><td><textarea name='databases'" . aria_label(lang('Database')) . " rows='10' cols='20'></textarea>";
	}
}
?>
</table>
</form>
<?php
$first = true;
foreach ($prefixes as $key => $val) {
	if ($key != "" && $val > 1) {
		echo ($first ? "<p>" : " ") . "<a href='" . h(ME) . "dump=" . url_escape("$key%") . "'>" . h($key) . "</a>";
		$first = false;
	}
}
