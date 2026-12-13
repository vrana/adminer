#!/usr/bin/env php
<?php
// Test AdminerLoginOtp (single secret, multiple devices, per-user/per-driver maps, JSON file, callback, Post-Redirect-Get).
// Prints found errors, prints nothing and exits with 0 if everything is OK.

namespace Adminer {
	define('Adminer\\DRIVER', 'pgsql');
	define('Adminer\\SERVER', 'PostgreSQL');

	class Plugin {
		protected $translations = array();

		function lang($text) {
			return $text;
		}
	}

	function h($string) {
		return htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8');
	}

	function restart_session() {
	}

	function stop_session() {
	}
}

namespace {
	require __DIR__ . "/../../plugins/login-otp.php";

	$errors = 0;

	function check_otp($cond, $msg) {
		global $errors;
		if (!$cond) {
			echo "FAIL: $msg\n";
			$errors++;
		}
	}

	$_SESSION = array();
	$_POST = array();
	$_GET = array();

	// 1. RFC 6238 / RFC 4226 Base32 decoding & single-secret backwards compatibility
	$rfcSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
	check_otp(AdminerLoginOtp::base32Decode($rfcSecret) === '12345678901234567890', 'Base32 decode matches RFC vector');

	$legacy = new AdminerLoginOtp('12345678901234567890');
	check_otp($legacy->getOtp(1) === '287082', 'RFC 6238 T=59 6-digit code matches 287082');
	check_otp($legacy->otpValid('pgsql', '', 'anyone', '287082', false, 59), 'Legacy single secret accepts valid OTP');
	check_otp(!$legacy->otpValid('pgsql', '', 'anyone', '000000', false, 59), 'Legacy single secret rejects wrong OTP');

	// Legacy base64_decode() binary secret, lowercase raw secret, 0-arg otpValid(), and flat user=>secret map
	$legacyBin = new AdminerLoginOtp(base64_decode('MTIzNDU2Nzg5MDEyMzQ1Njc4OTA='));
	check_otp($legacyBin->getOtp(1) === '287082', 'Legacy base64_decode() secret matches RFC vector');
	$legacyLower = new AdminerLoginOtp('abcdefghijklmnop');
	check_otp($legacyLower->decodeSecret('abcdefghijklmnop') === 'abcdefghijklmnop', 'Lowercase raw secret is not misdetected as Base32');
	$_SESSION = array('otp' => $legacyBin->getOtp((int) floor(time() / 30)));
	check_otp($legacyBin->otpValid(), 'Legacy 0-argument otpValid() validates $_SESSION[otp]');
	$flatSingle = new AdminerLoginOtp(array('alice_db' => $rfcSecret));
	check_otp($flatSingle->otpValid('pgsql', '', 'alice_db', '287082', false, 59), 'Flat per-user single-secret map validates');
	$_SESSION = array();

	// Verify leading-zero padding (find first slot producing a leading zero)
	$leadingZeroSlot = null;
	for ($s = 0; $s < 200; $s++) {
		$code = $legacy->getOtp($s);
		if ($code[0] === '0') {
			$leadingZeroSlot = $s;
			break;
		}
	}
	check_otp($leadingZeroSlot !== null && strlen($legacy->getOtp($leadingZeroSlot)) === 6, 'Leading-zero OTP is zero-padded to 6 digits');
	check_otp($legacy->otpValid('pgsql', '', 'anyone', $legacy->getOtp($leadingZeroSlot), false, $leadingZeroSlot * 30), 'Leading-zero OTP validates');

	// 2. Global multi-device list (single-tenant setup with phone + backup device)
	$phoneRaw = '12345678901234567890';
	$backupSecret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
	$multiDevice = new AdminerLoginOtp(array($phoneRaw, 'base32:' . $backupSecret));
	$now = 1700000000;
	$slot = (int) floor($now / 30);
	$phoneCode = $multiDevice->getOtp($slot, $phoneRaw);
	$backupCode = $multiDevice->getOtp($slot, AdminerLoginOtp::base32Decode($backupSecret));

	check_otp($multiDevice->userRequiresOtp('pgsql', '', 'anyone'), 'Multi-device list requires OTP for all users by default');
	$_SESSION = array();
	check_otp($multiDevice->otpValid('pgsql', '', 'anyone', $phoneCode, true, $now), 'Primary device code accepted');
	check_otp(!$multiDevice->otpValid('pgsql', '', 'anyone', $phoneCode, true, $now), 'Replay in same time step rejected');
	$_SESSION = array();
	check_otp($multiDevice->otpValid('pgsql', '', 'anyone', $backupCode, true, $now), 'Backup device code accepted');

	// 3. Per-driver & per-user JSON secrets file with multiple devices
	$tmp = tempnam(sys_get_temp_dir(), 'adminer_otp_') . '.json';
	file_put_contents($tmp, json_encode(array(
		'psql' => array(
			'alice_db' => array($backupSecret, $rfcSecret),
		),
		'mysql' => array(
			'bob_db' => array($backupSecret),
		),
	)));

	$plugin = new AdminerLoginOtp($tmp);
	check_otp(!$plugin->userRequiresOtp('pgsql', '', 'charlie_db'), 'Opt-out user does not require OTP');
	check_otp($plugin->userRequiresOtp('pgsql', '', 'alice_db'), '2FA user requires OTP on pgsql');
	check_otp(!$plugin->userRequiresOtp('server', '', 'alice_db'), 'alice_db is not 2FA on mysql/server');
	check_otp($plugin->userRequiresOtp('server', '', 'bob_db'), 'bob_db requires OTP on mysql/server');

	// 4. Dynamic callable resolver
	$cbPlugin = new AdminerLoginOtp(function ($driver, $server, $username) use ($backupSecret) {
		return ($driver === 'pgsql' && $username === 'alice_db' ? array($backupSecret) : array());
	});
	check_otp($cbPlugin->userRequiresOtp('pgsql', 'PostgreSQL', 'alice_db'), 'Callable enables OTP for matching user');
	check_otp(!$cbPlugin->userRequiresOtp('pgsql', 'PostgreSQL', 'other'), 'Callable skips OTP for non-matching user');
	$_SESSION = array();
	check_otp($cbPlugin->otpValid('pgsql', 'PostgreSQL', 'alice_db', $backupCode, true, $now), 'Callable validates device OTP');

	// 5. Real Adminer Post-Redirect-Get lifecycle with AdminerLoginServers
	$_SESSION = array();
	$_GET = array('pgsql' => 'PostgreSQL', 'username' => 'alice_db');
	$_POST = array('auth' => array('server' => 'PostgreSQL', 'username' => 'alice_db', 'otp' => '', 'permanent' => '1'));
	new AdminerLoginOtp($tmp);
	check_otp(!isset($_POST['auth']['permanent']), 'Permanent login stripped when OTP is empty');
	$_POST = array();
	$pGetEmpty = new AdminerLoginOtp($tmp);
	check_otp($pGetEmpty->login('alice_db', 'pass') === 'One-Time Password required.', 'Redirected GET with empty OTP is rejected');

	// Wrong OTP rejected
	$_POST = array('auth' => array('driver' => 'pgsql', 'server' => 'PostgreSQL', 'username' => 'alice_db', 'otp' => '000000', 'permanent' => '1'));
	new AdminerLoginOtp($tmp);
	check_otp(!isset($_POST['auth']['permanent']), 'Permanent login stripped when OTP is wrong');
	$_POST = array();
	$pGetWrong = new AdminerLoginOtp($tmp);
	check_otp($pGetWrong->login('alice_db', 'pass') === 'Invalid OTP.', 'Redirected GET with wrong OTP returns Invalid OTP');
	check_otp(empty($_SESSION['otp_verified']["pgsql\0PostgreSQL\0alice_db"]), 'Failed OTP does not mark session verified');

	// loginFormField never echoes submitted/failed OTP back into HTML
	$_SESSION['otp'] = '123456';
	$fieldHtml = $pGetWrong->loginFormField('password', '<tr><th>Password<td>', '<input type="password">');
	check_otp(strpos($fieldHtml, "value=''") !== false && strpos($fieldHtml, '123456') === false, 'loginFormField does not echo OTP back into HTML');
	unset($_SESSION['otp']);

	// Valid OTP allows login and marks session verified for subsequent GET clicks
	$liveSlot = (int) floor(time() / 30);
	$liveCode = $plugin->getOtp($liveSlot, AdminerLoginOtp::base32Decode($rfcSecret));
	$_POST = array('auth' => array('driver' => 'pgsql', 'server' => 'PostgreSQL', 'username' => 'alice_db', 'otp' => $liveCode));
	new AdminerLoginOtp($tmp);
	$_POST = array();
	$pGetValid = new AdminerLoginOtp($tmp);
	check_otp($pGetValid->login('alice_db', 'pass') === null, 'Valid OTP on redirected GET allows login');
	check_otp(!isset($_SESSION['otp']), 'Session OTP cleared after verification');
	check_otp(!empty($_SESSION['otp_verified']["pgsql\0PostgreSQL\0alice_db"]), 'Session marked OTP-verified for driver+server+user');

	$pNextClick = new AdminerLoginOtp($tmp);
	check_otp($pNextClick->login('alice_db', 'pass') === null, 'Subsequent GET in verified session succeeds');

	// Logout clears otp_verified
	$_POST = array('logout' => '1');
	new AdminerLoginOtp($tmp);
	$_POST = array();
	$pAfterLogout = new AdminerLoginOtp($tmp);
	check_otp($pAfterLogout->login('alice_db', 'pass') === 'One-Time Password required.', 'Logout requires fresh OTP on next login');

	// Fresh session without OTP (e.g. pre-2FA permanent cookie) is blocked
	$_SESSION = array();
	$_POST = array();
	$pFresh = new AdminerLoginOtp($tmp);
	check_otp($pFresh->login('alice_db', 'pass') === 'One-Time Password required.', 'Fresh session without OTP is blocked');
	check_otp($pFresh->login('charlie_db', 'pass') === null, 'Opt-out user still logs in without OTP');

	// Cross-server isolation: verifying on server A must not verify server B for same driver & username
	$_SESSION = array();
	$_POST = array();
	$multiServer = new AdminerLoginOtp(function ($driver, $server, $username) use ($backupSecret, $rfcSecret) {
		if ($server === 'server-a') {
			return array($backupSecret);
		}
		if ($server === 'server-b') {
			return array($rfcSecret);
		}
		return array();
	});
	check_otp($multiServer->otpValid('pgsql', 'server-a', 'alice_db', $backupCode, true, $now), 'Server A OTP validates');
	$_SESSION['otp_verified']["pgsql\0server-a\0alice_db"] = true;
	check_otp(empty($_SESSION['otp_verified']["pgsql\0server-b\0alice_db"]), 'Server A verification does not grant Server B');
	$serverBCode = $multiServer->getOtp($slot, AdminerLoginOtp::base32Decode($rfcSecret));
	check_otp($multiServer->otpValid('pgsql', 'server-b', 'alice_db', $serverBCode, true, $now), 'Server B replay slot is isolated from Server A');

	// 6. Corrupt JSON secrets file fails closed
	$corrupt = tempnam(sys_get_temp_dir(), 'adminer_otp_bad_') . '.json';
	file_put_contents($corrupt, '{invalid-json');
	$_SESSION = array();
	$_POST = array();
	$pCorrupt = new AdminerLoginOtp($corrupt);
	check_otp($pCorrupt->login('alice_db', 'pass') === '2FA configuration error.', 'Corrupt JSON secrets file fails closed');

	@unlink($tmp);
	@unlink($corrupt);

	exit($errors ? 1 : 0);
}
