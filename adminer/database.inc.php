<?php
namespace Adminer;

$row = $_POST;

if ($_POST && !$error && !$_POST["add"]) {
	$name = trim($row["name"]);
	if ($_POST["drop"]) {
		$_GET["db"] = ""; // to save in global history
		queries_redirect(remove_from_uri("db|database"), lang('Database has been dropped.'), drop_databases(array(DB)));
	} elseif ($name !== DB) {
		// create or rename database
		if (DB != "") {
			$_GET["db"] = $name;
			queries_redirect(preg_replace('~&db=[^&]*~', '', ME) . "db=" . url_escape($name), lang('Database has been renamed.'), rename_database($name, (string) $row["collation"]));
		} else {
			$databases = explode("\n", str_replace("\r", "", $name));
			$success = true;
			$last = "";
			foreach ($databases as $db) {
				if (count($databases) == 1 || $db != "") { // ignore empty lines but always try to create single database
					if (!create_database($db, (string) $row["collation"])) {
						$success = false;
					}
					$last = $db;
				}
			}
			restart_session();
			set_session("dbs", null);
			queries_redirect(preg_replace('~&db=[^&]*~', '', ME) . "db=" . url_escape($last), lang('Database has been created.'), $success);
		}
	} else {
		// alter database
		if (!$row["collation"]) {
			redirect(substr(ME, 0, -1));
		}
		query_redirect(
			"ALTER DATABASE " . idf_escape($name) . (preg_match('~^[a-z0-9_]+$~i', $row["collation"]) ? " COLLATE $row[collation]" : ""),
			substr(ME, 0, -1),
			lang('Database has been altered.')
		);
	}
}

$statement = (DB != "" ? "alter" : "create");
page_header(DB != "" ? lang('Alter database') : lang('Create database'), $error, array(), h(DB), false, doc_link(array(
	'sql' => "$statement-database.html",
	'mariadb' => (DB != "" ? "" : "$statement-database"), // create-database/ redirects to a search
	'pgsql' => "sql-$statement" . "database.html",
	'cockroach' => "$statement-database",
	'mssql' => "t-sql/statements/$statement-database-transact-sql",
	'oracle' => "sqlrf/" . strtoupper($statement) . "-USER.html", // a database is a user
)));

$collations = collations();
$name = DB;
if ($_POST) {
	$name = $row["name"];
} elseif (DB != "") {
	$row["collation"] = db_collation(DB, $collations);
} elseif (JUSH == "sql") {
	// propose database name with limited privileges
	foreach (get_vals("SHOW GRANTS") as $grant) {
		if (preg_match('~ ON (`(([^\\\\`]|``|\\\\.)*)%`\.\*)?~', $grant, $match) && $match[1]) {
			$name = stripcslashes(idf_unescape("`$match[2]`"));
			break;
		}
	}
}
?>

<form role="none" method="post">
<p>
<?php
echo ($_POST["add"] || strpos($name, "\n")
	? "<textarea autofocus name='name'" . aria_label(lang('Database')) . " rows='10' cols='40'>\n" . h($name) . '</textarea><br>' // \n to preserve the leading newline
	: '<input name="name"' . aria_label(lang('Database')) . ' autofocus value="' . h($name) . '" data-maxlength="64" autocapitalize="off">'
) . "\n";
echo ($collations ? "<datalist id='collations'>" . optionlist(flat_collations()) . "</datalist>"
	. "<input list='collations' name='collation'" . aria_label(lang('Collation')) . " value='" . h($row["collation"]) . "' placeholder='(" . lang('collation') . ")'>" . doc_link(array(
	'sql' => "charset-charsets.html",
	'mariadb' => "supported-character-sets-and-collations/",
	'mssql' => "relational-databases/system-functions/sys-fn-helpcollations-transact-sql",
)) : "") . "\n";
?>
<input type='submit' value='<?php echo lang('Save'); ?>'>
<?php
if (DB != "") {
	echo "<input type='submit' name='drop' value='" . lang('Drop') . "'" . confirm(lang('Drop %s?', DB)) . ">\n";
} elseif (!$_POST["add"] && $_GET["db"] == "") {
	echo icon("plus", "add[0]", "+", lang('Add next')) . "\n";
}
echo input_token();
?>
</form>
