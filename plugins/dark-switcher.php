<?php
/** Allow switching light and dark mode
* @link https://www.adminer.org/plugins/#use
* @author Jakub Vrana, https://www.vrana.cz/
* @license https://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
* @license https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License, version 2 (one or other)
*/
class AdminerDarkSwitcher extends Adminer\Plugin {
	static $optional = true;

	function head($dark = null) {
		?>
<script <?php echo Adminer\nonce(); ?>>
let adminerTheme = 'auto';

function adminerDarkSwitch(mode) {
	if (mode) {
		adminerDarkSet(mode);
	}
}

function adminerDarkSet(mode) {
	if (mode) {
		adminerTheme = mode;
	}
	const links = document.querySelectorAll('link[href*="dark.css"]');
	const meta = document.querySelector('meta[name="color-scheme"]');
	if (adminerTheme === 'auto') {
		links.forEach(link => {
			link.disabled = false;
			link.media = '(prefers-color-scheme: dark)';
		});
		if (meta) meta.content = 'light dark';
		localStorage.removeItem('adminer_dark');
	} else {
		const isDark = (adminerTheme === 'dark');
		links.forEach(link => {
			link.disabled = !isDark;
			link.media = (isDark ? 'all' : 'never');
		});
		if (meta) meta.content = (isDark ? 'dark' : 'light');
		localStorage.setItem('adminer_dark', adminerTheme);
	}
	document.querySelectorAll('#dark-switcher button[data-theme]').forEach(btn => {
		const active = btn.dataset.theme === adminerTheme;
		btn.classList.toggle('active', active);
		btn.setAttribute('aria-pressed', active ? 'true' : 'false');
	});
}

const savedTheme = localStorage.getItem('adminer_dark');
if (savedTheme === '1' || savedTheme === 'dark') {
	adminerTheme = 'dark';
} else if (savedTheme === '0' || savedTheme === 'light') {
	adminerTheme = 'light';
} else {
	adminerTheme = 'auto';
}
adminerDarkSet();
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
	if (adminerTheme === 'auto') {
		adminerDarkSet();
	}
});
</script>
<?php
	}

	function navigation($missing) {
		$svg = "<svg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24'"
			. " fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>";
		echo "<div id='dark-switcher' class='dark-switcher' role='group' aria-label='Theme'>"
			. "<button type='button' data-theme='auto' title='Auto (Device/Browser)'>{$svg}"
			. "<rect width='20' height='14' x='2' y='3' rx='2'/>"
			. "<line x1='8' x2='16' y1='21' y2='21'/><line x1='12' x2='12' y1='17' y2='21'/></svg></button>"
			. "<button type='button' data-theme='light' title='Light mode'>{$svg}"
			. "<circle cx='12' cy='12' r='4'/><path d='M12 2v2'/><path d='M12 20v2'/>"
			. "<path d='m4.93 4.93 1.41 1.41'/><path d='m17.66 17.66 1.41 1.41'/>"
			. "<path d='M2 12h2'/><path d='M20 12h2'/>"
			. "<path d='m6.34 17.66-1.41 1.41'/><path d='m19.07 4.93-1.41 1.41'/></svg></button>"
			. "<button type='button' data-theme='dark' title='Dark mode'>{$svg}"
			. "<path d='M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z'/></svg></button>"
			. "</div>"
			. Adminer\script(
				"function adminerDarkMount() {\n"
				. "\tconst lang = document.getElementById('lang'), sw = document.getElementById('dark-switcher');\n"
				. "\tif (lang && sw && sw.parentNode !== lang) { lang.prepend(sw); }\n"
				. "\tif (sw) {\n"
				. "\t\tsw.querySelectorAll('button[data-theme]').forEach(btn => {\n"
				. "\t\t\tif (!btn.dataset.bound) {\n"
				. "\t\t\t\tbtn.dataset.bound = '1';\n"
				. "\t\t\t\tbtn.addEventListener('click', () => adminerDarkSwitch(btn.dataset.theme));\n"
				. "\t\t\t}\n"
				. "\t\t});\n"
				. "\t}\n"
				. "\tadminerDarkSet();\n"
				. "}\n"
				. "if (document.readyState === 'loading') {\n"
				. "\tdocument.addEventListener('DOMContentLoaded', adminerDarkMount);\n"
				. "} else {\n"
				. "\tadminerDarkMount();\n"
				. "}"
			) . "\n"
		;
	}

	function screenshot() {
		return "https://www.adminer.org/static/plugins/dark-switcher.gif";
	}

	protected $translations = array(
		'cs' => array('' => 'Dovoluje přepínání světlého a tmavého vzhledu'),
		'de' => array('' => 'Umschalten zwischen hellem und dunklem Design erlauben'),
		'hr' => array('' => 'Omogućuje prebacivanje između svijetlog i tamnog izgleda'),
		'ja' => array('' => 'ダークモードへの切替え'),
		'pl' => array('' => 'Zezwalaj na przełączanie trybu jasnego i ciemnego'),
		'ro' => array('' => 'Permite comutarea între modul luminos și cel întunecat'),
		'sk' => array('' => 'Dovoľuje prepínanie svetlého a tmavého režimu'),
		'zh' => array('' => '允许切换明亮和暗黑模式'),
	);
}
