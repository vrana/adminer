<?php
namespace Adminer;

page_header(lang('Server'), "", false);

if (adminer()->homepage()) {
	$query = ($_POST ? $_POST["query"] : $_GET["query"]); // GET is used by the Ctrl+K box
	$filter = $_GET["filter"]; // sent by the Ctrl+K box without JavaScript
	echo "<form method='post'>\n";
	echo "<p>" . lang('Search data in tables') . ": <input type='search' name='query' value='" . h($query != "" ? $query : $filter) . "'> <input type='submit' value='" . lang('Search') . "'>\n";
	if ($query != "") {
		search_tables($query);
	}
	echo "<div class='scrollable'>\n";
	echo "<table class='nowrap checkable odds'" . on('click', 'tableClick') . on('dblclick', 'tableClick') . ">\n";
	echo '<thead><tr>';
	echo '<td class="hover"><input id="check-all" type="checkbox" class="jsonly"' . on('click', 'formCheck', '^tables\[') . '>';
	$columns = adminer()->tablesColumns(array(
		"Name" => array(lang('Table'), "select", lang('Select data')),
		"Rows" => array(lang('Rows'), "edit", lang('New item')),
	));
	$name_column = $columns["Name"];
	unset($columns["Name"]); // printed separately, it is always the first column
	echo "<th>$name_column[0]";
	foreach ($columns as $column) {
		echo "<th>$column[0]";
	}
	echo "<tbody>\n";

	$i = 0;
	foreach (table_status() as $table => $row) {
		$name = adminer()->tableName($row);
		if ($name != "" && ($filter == "" || stripos("$table", $filter) !== false || stripos($name, h($filter)) !== false)) {
			$id = "table-" . ($i++);
			echo '<tr><td class="hover">' . checkbox("tables[]", $table, in_array($table, (array) $_POST["tables"], true), "", "", "", $id);
			echo "<th>" . ($name_column[1] ? "<a href='" . h(ME . "$name_column[1]=") . url_escape($table) . "' title='$name_column[2]' id='$id'>$name</a>" : $name);
			foreach ($columns as $key => $column) {
				$val = format_status($row, $key);
				echo "<td align='right'>" . ($column[1] ? "<a href='" . h(ME . "$column[1]=") . url_escape($table) . "' title='$column[2]'>$val</a>" : $val);
			}
		}
	}

	echo "</table>\n";
	echo "</div>\n";
	echo "</form>\n";
	echo script("tableCheck();");
	adminer()->pluginsLinks();
}
