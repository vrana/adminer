<?php
namespace Adminer;

/** Print HTML header
* @param string $title used in title, breadcrumb and heading, should be HTML escaped
* @param mixed $breadcrumb ["key" => "link", "key2" => ["link", "desc"]], "#section" of the database page, null for nothing, false for driver only, true for driver and server
* @param string $title2 used after colon in title and heading, should be HTML escaped
* @param bool|string $not_found the object in the URL doesn't exist - print only the error and finish the page, a string is passed to page_footer()
* @param string $doc HTML code of doc_link()
*/
function page_header(string $title, string $error = "", $breadcrumb = array(), string $title2 = "", $not_found = false, string $doc = ""): void {
	if ($not_found) {
		header("HTTP/1.1 404 Not Found");
		$error = ($error ?: lang('Not found.')); // the error of the driver is more specific
	}
	page_headers();
	if (is_ajax() && $error) {
		page_messages($error);
		exit;
	}
	if (!ob_get_level()) {
		ob_start('ob_gzhandler', 4096);
	}
	$title_all = $title . ($title2 != "" ? ": $title2" : "");
	$title_page = strip_tags($title_all . (SERVER != "" && SERVER != "localhost" ? h(" - " . SERVER) : "") . " - " . adminer()->name());
	// initial-scale=1 is the default but Chrome 134 on iOS is not able to zoom out without it
	?>
<!DOCTYPE html>
<html lang='<?php echo LANG; ?>' dir='<?php echo lang('ltr'); ?>' class='<?php echo lang('ltr'); ?> nojs'>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="robots" content="noindex">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo $title_page; ?></title>
<link rel="stylesheet" href="<?php echo DIR; ?>static/default.css">
<?php

	$css = adminer()->css();
	if (is_int(key($css))) { // legacy return value
		$css = array_fill_keys($css, 'light');
	}
	$has_light = in_array('light', $css) || in_array('', $css);
	$has_dark = in_array('dark', $css) || in_array('', $css);
	$dark = ($has_light
		? ($has_dark ? null : false) // both styles - autoswitching, only adminer.css - light
		: ($has_dark ?: null) // only adminer-dark.css - dark, neither - autoswitching
	);
	$media = " media='(prefers-color-scheme: dark)'";
	if ($dark !== false) {
		echo "<link rel='stylesheet'" . ($dark ? "" : $media) . " href='" . DIR . "static/dark.css'>\n";
	}
	echo "<meta name='color-scheme' content='" . ($dark === null ? "light dark" : ($dark ? "dark" : "light")) . "'>\n";

	echo script_src(DIR . "static/functions.js");
	if (defined('Adminer\DIR')) { // the compiled version merges editing.js and jump.js into functions.js
		// Editor has its own version of the file in its own directory, which is the working directory of every entry point
		echo script_src(str_replace("adminer/", basename(getcwd()) . "/", DIR) . "static/editing.js");
		echo script_src(DIR . "static/jump.js");
	}
	if (adminer()->head($dark)) {
		echo "<link rel='icon' href='data:image/gif;base64,"
			. "R0lGODlhEAAQAJEAAAQCBPz+/PwCBAROZCH5BAEAAAAALAAAAAAQABAAAAI2hI+pGO1rmghihiUdvUBnZ3XBQA7f05mOak1RWXrNq5nQWHMKvuoJ37BhVEEfYxQzHjWQ5qIAADs='>\n";
		echo "<link rel='apple-touch-icon' href='" . DIR . "static/logo.svg'>\n";
	}
	if (adminer()->manifest()) {
		// crossorigin sends the cookies so that the manifest is in the selected language, the URL is without parameters to be the same on all pages
		echo "<link rel='manifest' href='" . h(preg_replace('~\?.*~', '', ME) . "?manifest=") . "' crossorigin='use-credentials'>\n";
	}
	foreach ($css as $url => $mode) {
		$attrs = ($mode == 'dark' && !$dark
			? $media
			: ($mode == 'light' && $has_dark ? " media='(prefers-color-scheme: light)'" : "")
		);
		echo "<link rel='stylesheet'$attrs href='" . h($url) . "'>\n";
	}
	echo "\n<body class='";
	adminer()->bodyClass();
	echo "'>\n";
	// the event handlers and the <html> classes are registered by functions.js
	echo script((isset($_COOKIE["adminer_version"]) || !adminer()->verifyVersion() ? "" : "onload = partial(verifyVersion, '" . VERSION . "');\n") . "
const offlineMessage = '" . js_escape(lang('You are offline.')) . "';
const numberFormat = '" . js_escape(lang('#,##0')) . "';
const numberDigits = '" . js_escape(lang('0123456789')) . "';
const urlSeparators = '" . js_escape(ini_get("arg_separator.input")) . "';");
	echo "<div id='help' class='jush-" . JUSH . " jsonly hidden'" . on('mouseover', 'helpKeep') . on('mouseout', 'helpMouseout') . "></div>\n";
	// #breadcrumb is inside #content for the skins, aria-owns moves it with the form of its search box in front of the main landmark for screen readers
	echo ($breadcrumb !== null ? "<div aria-owns='breadcrumb jump-form'></div>\n" : "");
	echo "<div id='content' role='main'>\n";
	echo "<span id='menuopen' class='jsonly'" . on('click', 'menuToggle') . "><button title='" . lang('Menu') . "' class='icon icon-move' aria-expanded='false'></button></span>\n";
	if ($breadcrumb !== null) {
		$jump = (class_exists('Adminer\Db') && connection()); // not on the page reporting a missing extension
		$link = substr(preg_replace('~\b(username|db|ns)=[^&]*&~', '', ME), 0, -1);
		echo '<p id="breadcrumb" role="navigation">' . ($jump ? jump_input() : '') . '<a href="' . h($link ?: ".") . '">' . get_driver(DRIVER) . '</a> » ';
		$link = substr(preg_replace('~&(db|ns)=[^&]*~', '', ME), 0, -1);
		$server = adminer()->serverName(SERVER);
		$server = ($server != "" ? $server : lang('Server'));
		if ($breadcrumb === false) {
			echo "$server\n";
		} else {
			echo "<a href='" . h($link . (DB != "" && support("single_db") ? "&db=" : "")) . "' accesskey='1' title='Alt+Shift+1'>$server</a> » ";
			$section = "";
			if (is_string($breadcrumb)) {
				$section = $breadcrumb;
				$breadcrumb = array();
			}
			if ($_GET["ns"] != "" || (DB != "" && is_array($breadcrumb))) {
				$db_link = "$link&db=" . url_escape(DB) . (support("scheme") ? "&ns=" : "") . (support("single_table") ? "&select=" : "");
				echo '<a href="' . h($db_link . ($_GET["ns"] == "" ? $section : "")) . '">' . h(DB) . '</a> » '; // with ns, the database link leads to the list of schemas
			}
			if (is_array($breadcrumb)) {
				if ($_GET["ns"] != "") {
					echo '<a href="' . h(substr(ME, 0, -1) . $section) . '">' . h($_GET["ns"]) . '</a> » ';
				}
				foreach ($breadcrumb as $key => $val) {
					$desc = (is_array($val) ? $val[1] : h($val));
					if ($desc != "") {
						echo "<a href='" . h(ME . "$key=") . url_escape(is_array($val) ? $val[0] : $val) . "'>$desc</a> » ";
					}
				}
			}
			echo "$title\n";
		}
		if ($jump) {
			// the fields are outside of #breadcrumb because <form> would close <p>
			echo "<form id='jump-form'>\n";
			hidden_fields_get();
			echo (DB != "" ? input_hidden("db", DB) : "");
			echo (isset($_GET["ns"]) ? input_hidden("ns", $_GET["ns"]) : "");
			echo "</form>\n";
			echo script("jumpSetup();");
		}
	}
	echo "<h2 id='title'>$title_all$doc</h2>\n";
	echo "<div id='ajaxstatus' role='status' class='jsonly'></div>\n";
	restart_session();
	page_messages($error);
	adminer()->serviceWorker();
	$databases = &get_session("dbs");
	if (DB != "" && $databases && !in_array(DB, $databases, true)) {
		$databases = null;
	}
	stop_session();
	define('Adminer\PAGE_HEADER', 1);
	// let the browser download the CSS and JS while we are running the queries for the page body
	ob_flush();
	flush();
	if ($not_found) {
		page_footer($not_found === true ? "" : $not_found);
		exit;
	}
}

/** Print the script maintaining the service worker caching the static files */
function service_worker(): void {
	$register = has_passwords(); // the worker belongs to all connections at once, so it is removed only after logging out of the last one; the login form must not register it back
	if (defined('Adminer\DIR')) { // the development version leaves the static files to the web server, it only removes the worker registered by a compiled version at the same URL
		$register = false;
	}
	$code = ($register
		? "navigator.serviceWorker.register('" . js_escape(preg_replace('~\?.*~', '', ME) . "?file=worker.js&version=" . VERSION) . "', {scope: location.pathname}).catch(() => {});"
		: "navigator.serviceWorker.getRegistration().then(registration => registration && registration.unregister());
	caches.keys().then(keys => keys.forEach(key => key.startsWith('adminer-') && caches.delete(key)));"
	);
	echo script("if (navigator.serviceWorker) {\n\t$code\n}");
}

/** Check whether any connection is logged in */
function has_passwords(): bool {
	foreach ((array) $_SESSION["pwds"] as $servers) {
		foreach ($servers as $usernames) {
			foreach ($usernames as $password) {
				if ($password !== null) { // logging out sets the password to null, it doesn't remove the key
					return true;
				}
			}
		}
	}
	return false;
}

/** Send HTTP headers */
function page_headers(): void {
	header("Content-Type: text/html; charset=utf-8");
	header("Cache-Control: no-cache");
	header("X-Frame-Options: deny"); // ClickJacking protection in IE8, Safari 4, Chrome 2, Firefox 3.6.9
	header("X-XSS-Protection: 0"); // prevents introducing XSS in IE8 by removing safe parts of the page
	header("X-Content-Type-Options: nosniff");
	header("Referrer-Policy: origin-when-cross-origin");
	foreach (adminer()->csp(csp()) as $csp) {
		$header = array();
		foreach ($csp as $key => $val) {
			$header[] = "$key $val";
		}
		header("Content-Security-Policy: " . implode("; ", $header));
	}
	adminer()->headers();
}

/** Get Content Security Policy headers
* @return list<string[]> of arrays with directive name in key, allowed sources in value
*/
function csp(): array {
	return array(
		array(
			// 'self' is a fallback for browsers not supporting 'strict-dynamic', 'unsafe-inline' is a fallback for browsers not supporting 'nonce-'
			"script-src" => "'self' 'unsafe-inline' 'nonce-" . get_nonce() . "' 'strict-dynamic'",
			"connect-src" => "'self' https://www.adminer.org",
			"frame-src" => "https://www.adminer.org", // version check without JS
			"object-src" => "'none'",
			"base-uri" => "'none'",
			"form-action" => "'self'",
		),
	);
}

/** Get names and checksums of the used designs
* @return array<string, string[]> filename in key, [design name, hex crc32] in value, name is empty for designs without the marker
*/
function design_checksums(): array {
	$used = array();
	foreach (array_keys(adminer()->css()) as $url) {
		$used[preg_replace('~\?.*~', '', $url)] = true;
	}
	$return = array();
	foreach (array("adminer.css", "adminer-dark.css") as $filename) {
		if ($used[$filename] && file_exists($filename)) {
			preg_match('~^/\* Adminer design ([-\w]+) \*/~', file_get_contents($filename), $match);
			$return[$filename] = array((string) $match[1], Plugins::checksum($filename));
		}
	}
	return $return;
}

/** Get checksums of official designs shipped with this Adminer version
* @return string[] design name with filename in key, hex crc32 in value
*/
function official_design_checksums(): array {
	// inlined by compile.php
	$return = array();
	foreach (glob("../designs/*/*.css") as $filename) {
		if (preg_match('~^/\* Adminer design ([-\w]+) \*/~', file_get_contents($filename), $match)) {
			$return["$match[1]/" . basename($filename)] = Plugins::checksum($filename);
		}
	}
	return $return;
}

/** Get HTML displaying a new version even without JavaScript
* @return string noscript iframe or empty string
*/
function version_iframe(): string {
	return (isset($_COOKIE["adminer_version"]) || !adminer()->verifyVersion()
		? ""
		: "<noscript><iframe sandbox src='https://www.adminer.org/version/?current=" . VERSION . "&amp;noscript=1'></iframe></noscript>"
	);
}

/** Get HTML link with a countdown to an announced security release
* @return string empty if nothing is announced
*/
function next_release(): string {
	$next = (int) $_COOKIE["adminer_next"];
	if ($next <= 0) {
		return "";
	}
	$minutes = max(0, floor(($next - time()) / 60)); // the release can be late
	$countdown = ($minutes >= 48 * 60 ? floor($minutes / 24 / 60) . " d" : ($minutes >= 60 ? floor($minutes / 60) . " h" : "$minutes min"));
	$title = lang('Security release') . ": " . gmdate("Y-m-d H:i", $next) . " UTC";
	return " <a href='https://www.adminer.org/#download'" . target_blank() . " id='next-release' title='$title'>⏳ $countdown</a>";
}

/** Get a CSP nonce
* @return string Base64 value
*/
function get_nonce(): string {
	static $nonce;
	if (!$nonce) {
		$nonce = base64_encode(rand_string());
	}
	return $nonce;
}

/** Print flash and error messages */
function page_messages(string $error): void {
	$uri = preg_replace('~^[^?]*~', '', $_SERVER["REQUEST_URI"]);
	$messages = idx($_SESSION["messages"], $uri);
	if ($messages) {
		echo "<div class='message'>" . implode("</div>\n<div class='message'>", $messages) . "</div>" . script("messagesPrint();");
		unset($_SESSION["messages"][$uri]);
	}
	if ($error) {
		echo "<div class='error'>$error</div>\n";
	}
	if (adminer()->error) { // separate <div>
		echo "<div class='error'>" . adminer()->error . "</div>\n";
	}
}

/** Print HTML footer
* @param ''|'auth'|'db'|'ns' $missing
*/
function page_footer(string $missing = ""): void {
	echo "</div>\n\n<div id='foot' class='foot'>\n<div id='menu' role='navigation' aria-label='" . lang('Menu') . "'>\n";
	adminer()->navigation($missing);
	echo "</div>\n";
	if ($missing != "auth") {
		?>
<form method="post">
<p class="logout">
<span title="<?php echo lang('Username'); ?>"><?php echo h($_GET["username"]) . "\n"; ?></span>
<input type='submit' name='logout' value='<?php echo lang('Logout'); ?>' id='logout'>
<?php echo adminer()->donation() . "\n"; ?>
<?php echo input_token(); ?>
</form>
<?php
	}
	echo "</div>\n\n";
	echo script("setupSubmitHighlight(document);");
}
