<?php

/** Check for new versions on GitHub
* @link https://www.adminer.org/plugins/#use
* @author Jakub Vrana, https://www.vrana.cz/
* @license https://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
* @license https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License, version 2 (one or other)
*/
class AdminerVersionGithub extends Adminer\Plugin {

	function head($dark = null) {
		?>
<script <?php echo Adminer\nonce(); ?>>
verifyVersion = () => {
	// dummy value to prevent repeated verifications after AJAX failure
	cookie('adminer_version=0', 1);
	// releases/latest would leave out the pre-releases announcing a security release
	ajax('https://api.github.com/repos/vrana/adminer/releases?per_page=10', request => {
		const releases = JSON.parse(request.responseText);
		const version = releases.find(release => !release.prerelease).tag_name.replace(/^v/, '');
		let next;
		for (const release of releases) {
			// the tag is created by announce.php in the release scripts, the time is in UTC
			const match = /^announcement-(\d{4})-(\d\d)-(\d\d)-(\d\d)(\d\d)$/.exec(release.tag_name);
			if (match && release.prerelease) {
				next = Date.UTC(match[1], match[2] - 1, match[3], match[4], match[5]) / 1000;
				break;
			}
		}
		// we don't display the version here because we don't have version_compare(); design.inc.php will display it on the next load
		versionCookies(version, next);
	}, null, null);
};
</script>
<?php
	}

	function csp(&$csp) {
		$csp[0]["connect-src"] .= " https://api.github.com/repos/vrana/adminer/releases";
	}

	protected $translations = array(
		'cs' => array('' => 'Kontrola nových verzí z GitHubu'),
		'de' => array('' => 'Neue Versionen von GitHub verifizieren'),
		'hr' => array('' => 'Provjera novih verzija s GitHuba'),
		'ja' => array('' => 'GitHub で新しいバージョンを確認'), // Claude Opus 5
		'pl' => array('' => 'Weryfikuj nowe wersje z GitHuba'),
		'ro' => array('' => 'Verifică versiunile noi de pe GitHub'), // Claude Opus 5
		'sk' => array('' => 'Kontrola nových verzií z GitHubu'), // Claude Opus 5
		'zh' => array('' => '在 GitHub 上检查新版本'), // Claude Opus 5
	);
}
