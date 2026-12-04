<?php
namespace Adminer;

if (DB == "" && isset($_GET["ns"])) {	// menu form for changing DB preserves ns which leads to this combination
	redirect(remove_from_uri('ns'), null, 301);
}

if (
	!(DB != ""
		? connection()->select_db(DB)
		: isset($_GET["sql"]) || isset($_GET["dump"]) || isset($_GET["database"]) || isset($_GET["processlist"]) || isset($_GET["privileges"]) || isset($_GET["user"]) || isset($_GET["variables"])
			|| $_GET["script"] == "connect"
	)
) {
	if (DB != "" || $_GET["refresh"]) {
		restart_session();
		set_session("dbs", null);
	}
	if (DB != "") {
		page_header(lang('Database') . ": " . h(DB), adminer()->error(), true, "", "db");
	} else {
		if (!isset($_GET["db"]) && support("single_db")) { // there is nothing to choose from, take the user to the only database
			$databases = adminer()->databases();
			if ($databases) {
				redirect(ME . "db=" . url_escape($databases[0]));
			}
		}

		if ($_POST["db"] && !$error) {
			queries_redirect(substr(ME, 0, -1), lang('Databases have been dropped.'), drop_databases($_POST["db"]));
		}

		page_header(lang('Select database'), $error, false);
		echo "<p class='links'>\n";
		foreach (
			array(
				'database' => lang('Create database'),
				'privileges' => lang('Privileges'),
				'processlist' => lang('Process list'),
				'variables' => lang('Variables'),
				'status' => lang('Status'),
			) as $key => $val
		) {
			if (support($key)) {
				echo "<a href='" . h(ME) . "$key='>$val</a>\n";
			}
		}
		echo "<p>" . lang('%s version: %s through PHP extension %s', get_driver(DRIVER), "<b>" . h(connection()->server_info) . "</b>", "<b>" . connection()->extension . "</b>") . "\n";
		echo "<p>" . lang('Logged in as: %s', "<b>" . h(logged_user()) . "</b>") . "\n";

		$databases = adminer()->databases();
		$filter = $_GET["filter"]; // sent by the Ctrl+K box without JavaScript
		if ($filter != "") {
			foreach ($databases as $key => $db) {
				if (stripos($db, $filter) === false) {
					unset($databases[$key]);
				}
			}
		}
		if ($databases) {
			$scheme = support("scheme");
			echo "<form role='none' method='post'>\n";
			echo "<table class='checkable odds'" . on('click', 'tableClick') . on('dblclick', 'tableClick') . ">\n";
			echo "<thead><tr>"
				. (support("database") ? "<td class='hover'>" : "")
				// the databases are sorted by name, except in MS SQL which doesn't order them at all
				. "<th" . (JUSH != 'mssql' ? " aria-sort='ascending'" : "") . ">" . lang('Database')
				. (get_session("dbs") !== null ? " - <a href='" . h(ME) . "refresh=1'>" . lang('Refresh') . "</a>" : "")
				. "<th><span id='th-collation'>" . lang('Collation') . "</span><span id='action-collation' hidden>" . lang('Alter database') . "</span>"
				. "<th><span id='th-tables'>" . lang('Tables') . "</span><span id='action-tables' hidden>" . lang('Database schema') . "</span>"
				. "<th>" . lang('Size') . " - <a href='" . h(ME) . "dbsize=1'" . on('click', 'ajaxSetHtml', ME . "script=connect") . ">" . lang('Compute') . "</a>"
				. "<tbody>\n"
			;

			$databases = ($_GET["dbsize"] ? count_tables($databases) : array_flip($databases));
			foreach ($databases as $db => $tables) {
				$root = h(preg_replace('~&db=[^&]*~', '', ME)) . "db=" . url_escape($db); // ME contains an empty db= if the user got here from the only database
				$id = h("Db-" . $db);
				echo "<tr>" . (support("database") ? "<td class='hover'>" . checkbox("db[]", $db, in_array($db, (array) $_POST["db"]), "", "", "", $id) : "");
				echo "<th><a href='$root' id='$id'>" . h($db) . "</a>";
				$collation = h(db_collation($db, array()));
				// the visible text of these links is a value so they are named by the action, the database, the column and the value
				echo "<td" . (support("database") ? " title='" . lang('Alter database') . "'><a href='$root" . ($scheme ? "&amp;ns=" : "") . "&amp;database=' aria-labelledby='action-collation $id th-collation collation-" . h($db) . "'><span id='collation-" . h($db) . "'>$collation</span></a>" : ">$collation");
				echo "<td align='right' title='" . lang('Database schema') . "'><a href='$root&amp;schema=' aria-labelledby='action-tables $id th-tables tables-" . h($db) . "'><span id='tables-" . h($db) . "'>" . ($_GET["dbsize"] ? format_number($tables) : sr_symbol('?', lang('unknown'))) . "</span></a>";
				echo "<td align='right' id='size-" . h($db) . "'>" . ($_GET["dbsize"] ? db_size($db) : sr_symbol('?', lang('unknown')));
				echo "\n";
			}

			echo "</table>\n";
			echo (support("database")
				? "<div class='footer'><div>\n"
					. "<fieldset><legend>" . lang('Selected') . " <span id='selected'></span></legend><div>\n"
					. "<input type='hidden' name='all' value=''" . on('click', 'countDbs') . ">\n" // used by trCheck()
					. "<input type='submit' name='drop' value='" . lang('Drop') . "'" . confirm() . ">\n"
					. "</div></fieldset>\n"
					. "</div></div>\n"
				: ""
			);
			echo input_token();
			echo "</form>\n";
			echo script("tableCheck();");
		}

		$adminer = adminer();
		$plugins = ($adminer instanceof Plugins ? $adminer->plugins : array());
		$drivers = ($adminer instanceof Plugins ? $adminer->drivers : array());
		$designs = design_checksums();
		if ($plugins || $drivers || $designs) {
			$checksums = ($adminer instanceof Plugins ? $adminer->checksums() : array());
			$official = Plugins::officialChecksums();

			$update_link = function (string $url): string {
				return " (<a href='$url'" . target_blank() . " class='update'>" . VERSION . "</a>)";
			};

			$plugin_version = function (string $file) use ($checksums, $official, $update_link): string {
				return ($checksums[$file] && $official[$file] && $checksums[$file] !== $official[$file] // unknown plugins are never reported; !== because e.g. '1e5' == '100000'
					? $update_link("https://www.adminer.org/plugins/?version=" . VERSION)
					: ""
				);
			};

			echo "<div class='plugins'>\n";
			echo "<h3 aria-level='2'>" . lang('Loaded plugins') . "</h3>\n<ul>\n";
			foreach ($plugins as $plugin) {
				$reflection = new \ReflectionObject($plugin);
				$description = Plugins::describe($plugin);
				echo "<li><b>" . h(Plugins::pluginName($plugin)) . "</b>" . ($description != "" ? ": $description" : "")
					. $plugin_version(basename((string) $reflection->getFileName(), '.php'))
					. "\n"
				;
			}
			foreach ($drivers as $id => $name) {
				echo "<li><b>" . h($id) . "</b>: " . h($name) . $plugin_version(basename((string) $adminer->driverFiles[$id], '.php')) . "\n";
			}
			if ($designs) {
				$official_designs = official_design_checksums();
				foreach ($designs as $filename => $design) {
					list($name, $checksum) = $design;
					$official_design = $official_designs["$name/$filename"];
					echo "<li><b>" . h($filename) . "</b>" . h($name ? ": $name" : "")
						. ($official_design && $official_design !== $checksum ? $update_link("https://www.adminer.org/?version=" . VERSION . "#extras") : "") // unknown designs are never reported
						. "\n"
					;
				}
			}
			echo "</ul>\n";
			adminer()->pluginsLinks();
			echo "</div>\n";
		}
	}

	page_footer("db");
	exit;
}

if (support("scheme")) {
	if (DB != "" && $_GET["ns"] !== "") {
		if (!isset($_GET["ns"])) { // when the user goes to a database, take him to the default schema
			redirect(preg_replace('~&db=[^&]+~', '\0&ns=' . url_escape(get_schema()), relative_uri()));
		}
		if (!set_schema($_GET["ns"])) {
			page_header(lang('Schema') . h(": $_GET[ns]"), adminer()->error(), true, "", "ns");
		}
	}
}
