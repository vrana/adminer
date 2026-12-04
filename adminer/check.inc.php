<?php
namespace Adminer;

$TABLE = $_GET["check"];
$name = "$_GET[name]"; // drop_create() and idf_escape() don't accept null
$row = $_POST;

if ($row && !$error) {
	$location = ME . "table=" . url_escape($TABLE);
	$message_drop = lang('Check has been dropped.');
	$message_alter = lang('Check has been altered.');
	$message_create = lang('Check has been created.');
	// SQLite supports ADD and DROP CONSTRAINT since 3.53, DROP needs a name
	if (JUSH == "sqlite" && !(min_version(3.53) && ($name == "" || idx(driver()->checkConstraints($TABLE), $name) != $name))) {
		$add = ($row["drop"] ? "" : ($row["name"] != "" ? "CONSTRAINT " . idf_escape($row["name"]) . " " : "") . "CHECK ($row[clause])");
		queries_redirect(
			$location,
			($row["drop"] ? $message_drop : ($name != "" ? $message_alter : $message_create)),
			recreate_table($TABLE, $TABLE, array(), array(), array(), "", array(), "$name", $add)
		);
	} else {
		// there's no ALTER CHECK so the constraint is dropped and created again, the old one must survive an invalid new one
		$alter = "ALTER TABLE " . table($TABLE);
		$check = " CHECK ($row[clause])"; //! SQL injection
		$temp_name = "adminer_" . uniqid();
		drop_create(
			"$alter DROP CONSTRAINT " . idf_escape($name),
			"$alter ADD" . ($row["name"] != "" ? " CONSTRAINT " . idf_escape($row["name"]) : "") . $check,
			"$alter DROP CONSTRAINT " . idf_escape($row["name"]),
			"$alter ADD CONSTRAINT " . idf_escape($temp_name) . $check,
			"$alter DROP CONSTRAINT " . idf_escape($temp_name),
			$location,
			$message_drop,
			$message_alter,
			$message_create,
			$name,
			$row["name"]
		);
	}
}

$not_found = false;
if (!$row) {
	$checks = driver()->checkConstraints($TABLE);
	$not_found = ($name != "" && !$checks[$name]);
	// SQLite identifies unnamed checks by their clause
	$row = array("name" => ($name == "" ? object_name("CHECK", $TABLE, array()) : ($checks[$name] != $name ? $name : "")), "clause" => $checks[$name]);
}

page_header(
	($name != "" ? lang('Alter check') : lang('Create check')),
	$error,
	array("table" => $TABLE),
	h($name != "" ? $name : $TABLE),
	$not_found,
	doc_link(array(
		'sql' => "create-table-check-constraints.html",
		'mariadb' => "constraint/",
		'pgsql' => "ddl-constraints.html#DDL-CONSTRAINTS-CHECK-CONSTRAINTS",
		'cockroach' => "check",
		'mssql' => "relational-databases/tables/create-check-constraints",
		'sqlite' => "lang_createtable.html#check_constraints",
	))
);
?>

<form role="none" method="post">
<p><label><?php echo lang('Name'); ?>: <input name="name" value="<?php echo h($row["name"]); ?>" data-maxlength="64" autocapitalize="off"></label>
<p><?php textarea("clause", $row["clause"], 10, 80, JUSH, 0, lang('Condition')); ?>
<p><input type='submit' value='<?php echo lang('Save'); ?>'>
<?php if ($name != "") { ?>
<input type='submit' name='drop' value='<?php echo lang('Drop'); ?>'<?php echo confirm(lang('Drop %s?', $name)); ?>>
<?php } ?>
<?php echo input_token(); ?>
</form>
