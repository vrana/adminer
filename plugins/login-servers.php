<?php

/** Display a fixed list of servers in the login form
* @link https://www.adminer.org/plugins/#use
* @author Jakub Vrana, https://www.vrana.cz/
* @license https://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
* @license https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License, version 2 (one or other)
*/
class AdminerLoginServers extends Adminer\Plugin {
	protected $servers;

	/** Set supported servers
	* @param array{server:string, driver:string}[] $servers [$description => ["server" => , "driver" => "server|pgsql|sqlite|..."]], note that the driver for MySQL is called 'server'
	*/
	function __construct(array $servers) {
		$this->servers = $servers;
		if ($_POST["auth"]) {
			$key = $_POST["auth"]["server"];
			$_POST["auth"]["driver"] = $this->servers[$key]["driver"];
		}
	}

	function credentials() {
		return array(Adminer\idx($this->servers[Adminer\SERVER], "server"), $_GET["username"], Adminer\get_password());
	}

	function login(
		$login,
		#[\SensitiveParameter]
		$password
	) {
		if (!$this->servers[Adminer\SERVER]) {
			return false;
		}
	}

	function loginFormField($name, $heading, $value) {
		if ($name == 'driver') {
			return '';
		} elseif ($name == 'server') {
			return $heading . Adminer\html_select("auth[server]", array_keys($this->servers), Adminer\SERVER, "", "label-server") . "\n";
		}
	}

	protected $translations = array(
		'cs' => array('' => 'V přihlašovacím formuláři zobrazuje předdefinovaný seznam serverů'),
		'de' => array('' => 'Anzeige einer konstanten Serverliste im Anmeldeformular'),
		'hr' => array('' => 'Prikazuje konstantan popis poslužitelja u obrascu za prijavu'),
		'ja' => array('' => 'ログイン画面に定義済のサーバリストを表示'),
		'pl' => array('' => 'Wyświetlaj stałą listę serwerów w formularzu logowania'),
		'ro' => array('' => 'Afișarea unei liste constante de servere în formularul de conectare'),
		'sk' => array('' => 'V prihlasovacom formulári zobrazuje preddefinovaný zoznam serverov'), // Claude Opus 5
		'zh' => array('' => '在登录表单中显示固定的服务器列表'), // Claude Opus 5
	);
}
