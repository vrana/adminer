<?php
namespace Adminer;

$TABLE = $_GET["view"];
$row = $_POST;
$orig_type = "VIEW";
if (JUSH == "pgsql" && $TABLE != "") {
	$status = table_status1($TABLE);
	$orig_type = strtoupper($status["Engine"]);
}

if ($_POST && !$error) {
	$name = trim($row["name"]);
	$as = " AS\n$row[select]";
	$location = ME . "table=" . url_escape($name);
	$message = lang('View has been altered.');

	$type = ($_POST["materialized"] ? "MATERIALIZED VIEW" : "VIEW");

	if (!$_POST["drop"] && $TABLE == $name && JUSH != "sqlite" && $type == "VIEW" && $orig_type == "VIEW") {
		query_redirect((JUSH == "mssql" ? "ALTER" : "CREATE OR REPLACE") . " VIEW " . table($name) . $as, $location, $message);
	} else {
		$temp_name = "adminer_" . uniqid();
		drop_create(
			"DROP $orig_type " . table($TABLE),
			"CREATE $type " . table($name) . $as,
			"DROP $type " . table($name),
			"CREATE $type " . table($temp_name) . $as,
			"DROP $type " . table($temp_name),
			($_POST["drop"] ? substr(ME, 0, -1) : $location),
			lang('View has been dropped.'),
			$message,
			lang('View has been created.'),
			$TABLE,
			$name
		);
	}
}

$not_found = false;
if (!$_POST && $TABLE != "") {
	$row = view($TABLE);
	$not_found = !$row["select"]; // an existing view always has a definition
	$row["name"] = $TABLE;
	$row["materialized"] = ($orig_type != "VIEW");
	if (!$error) {
		$error = adminer()->error();
	}
}

page_header(
	($TABLE != "" ? lang('Alter view') : lang('Create view')),
	$error,
	array("table" => $TABLE),
	h($TABLE),
	$not_found,
	doc_link(array(
		'sql' => "create-view.html",
		'pgsql' => "sql-createview.html",
		'cockroach' => "create-view",
		'mssql' => "t-sql/statements/create-view-transact-sql",
		'sqlite' => "lang_createview.html",
		'oracle' => "sqlrf/CREATE-VIEW.html",
	))
);
?>

<form role="none" method="post">
<p><label><?php echo lang('Name'); ?>: <input name="name" value="<?php echo h($row["name"]); ?>" data-maxlength="64" autocapitalize="off"></label>
<?php echo (support("materializedview") ? " " . checkbox("materialized", 1, $row["materialized"], lang('Materialized view')) : ""); ?>
<p><?php textarea("select", $row["select"], 10, 80, JUSH, 0, lang('Definition')); ?>
<p>
<input type='submit' value='<?php echo lang('Save'); ?>'>
<?php if ($TABLE != "") { ?>
<input type='submit' name='drop' value='<?php echo lang('Drop'); ?>'<?php echo confirm(lang('Drop %s?', $TABLE)); ?>>
<?php } ?>
<?php echo input_token(); ?>
</form>
