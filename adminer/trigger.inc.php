<?php
namespace Adminer;

$TABLE = $_GET["trigger"];
$name = "$_GET[name]";
$trigger_options = trigger_options();
$row = trigger($name, $TABLE);
$not_found = ($name != "" && !$row);
$name_pattern = str_replace("{table}", $TABLE, adminer()->namePattern("TRIGGER"));
$row += array("Trigger" => strtr($name_pattern, array("{timing}" => "b", "{event}" => "i", "{columns}" => "", "{type}" => "row")));

if ($_POST) {
	if (!$error && in_array($_POST["Timing"], $trigger_options["Timing"]) && in_array($_POST["Event"], $trigger_options["Event"]) && in_array($_POST["Type"], $trigger_options["Type"])) {
		// don't use drop_create() because there may not be more triggers for the same action
		$on = " ON " . table($TABLE);
		$drop = "DROP TRIGGER " . idf_escape($name) . (JUSH == "pgsql" ? $on : "");
		$location = ME . "table=" . url_escape($TABLE);
		if ($_POST["drop"]) {
			query_redirect($drop, $location, lang('Trigger has been dropped.'));
		} else {
			if ($name != "") {
				queries($drop);
			}
			queries_redirect(
				$location,
				($name != "" ? lang('Trigger has been altered.') : lang('Trigger has been created.')),
				queries(create_trigger($on, $_POST))
			);
			if ($name != "") {
				queries(create_trigger($on, $row + array("Type" => reset($trigger_options["Type"]))));
			}
		}
	}
	$row = $_POST;
}

page_header(
	($name != "" ? lang('Alter trigger') : lang('Create trigger')),
	$error,
	array("table" => $TABLE),
	h($name != "" ? $name : $TABLE),
	$not_found,
	doc_link(array(
		'sql' => "create-trigger.html",
		'pgsql' => "sql-createtrigger.html",
		'cockroach' => "create-trigger",
		'mssql' => "t-sql/statements/create-trigger-transact-sql",
		'sqlite' => "lang_createtrigger.html",
		'oracle' => "lnpls/CREATE-TRIGGER-statement.html",
	))
);

$name_re = strtr(preg_quote($name_pattern), array('\{timing\}' => '[abi]', '\{event\}' => '[iud]*', '\{columns\}' => '.*', '\{type\}' => '(row|statement)'));
$trigger_change = on('change', 'triggerChange', "^$name_re$", $name_pattern);
$of_input = on('input', 'triggerChange', "^$name_re$", $name_pattern);
?>

<form role="none" method="post" id="form">
<table class="layout">
<tr><th id="label-timing"><?php echo lang('Time'); ?>
<td><?php echo html_select("Timing", $trigger_options["Timing"], $row["Timing"], $trigger_change, "label-timing"); ?>
<tr><th id="label-event"><?php echo lang('Event'); ?><td><?php echo html_select("Event", $trigger_options["Event"], $row["Event"], $trigger_change, "label-event"); ?>
<?php echo (in_array("UPDATE OF", $trigger_options["Event"]) ? " <input name='Of'" . aria_label(lang('Column')) . " value='" . h($row["Of"]) . "' class='hidden'$of_input>": ""); ?>
<tr><th id="label-type"><?php echo lang('Type'); ?><td><?php echo html_select("Type", $trigger_options["Type"], $row["Type"], $trigger_change, "label-type"); ?>
<tr><th><label for="Trigger"><?php echo lang('Name'); ?></label><td><input name="Trigger" id="Trigger" value="<?php echo h($row["Trigger"]); ?>" data-maxlength="64" autocapitalize="off">
</table>
<?php echo script("fire(qs('#form')['Timing'], 'change');"); ?>
<p><?php textarea("Statement", $row["Statement"], 10, 80, JUSH, 0, lang('Definition')); ?>
<p>
<input type='submit' value='<?php echo lang('Save'); ?>'>
<?php if ($name != "") { ?>
<input type='submit' name='drop' value='<?php echo lang('Drop'); ?>'<?php echo confirm(lang('Drop %s?', $name)); ?>>
<?php } ?>
<?php echo input_token(); ?>
</form>
