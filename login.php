<?php
require_once 'defaults.php';
require_once INCLUDES_DIR . 'includes.php';

$tpl = 'default.tpl';

function sanitize_user($input) {
	global $fp_config;
	$charset = strtoupper($fp_config ['locale'] ['charset'] ?? 'UTF-8');
	return is_string($input) ? htmlspecialchars(trim($input), ENT_QUOTES, $charset) : '';
}

function sanitize_pass($input) {
	return is_string($input) ? $input : '';
}

function login_validate() {
	global $smarty, $lang;

	// Sanitization of the inputs
	$user = sanitize_user(filter_input(INPUT_POST, 'user', FILTER_DEFAULT) ?? '');
	$pass = sanitize_pass(filter_input(INPUT_POST, 'pass', FILTER_DEFAULT) ?? '');

	$error = array();
	$lerr = &$lang ['login'] ['error'];

	// Check whether the user has already made a login attempt in the last 30 seconds
	if (isset($_SESSION ['last_login_attempt']) && (time() - $_SESSION ['last_login_attempt'] < 30)) {
		$error ['timeout'] = $lerr ['timeout'];
	} else {
		// Set the time of the last login attempt
		$_SESSION ['last_login_attempt'] = time();
	}

	if (empty($user)) {
		$error ['user'] = $lerr ['user'];
	}

	if (empty($pass)) {
		$error ['pass'] = $lerr ['pass'];
	}

	if (empty($error) && !user_login($user, $pass)) {
		$reason = sess_remove('login_error');
		$key = is_string($reason) && isset($lerr [$reason]) ? $reason : 'match';
		$error [$key] = $lerr [$key];
	}

	if (!empty($error)) {
		$smarty->assign('error', $error);
		return false;
	} else {
		return true;
	}
}

function login_head() {
	// Don't index any of these forms.
	echo '
		<meta name="robots" content="NOINDEX, NOFOLLOW">
	';
}

add_action('wp_head', 'login_head');

/**
 * Keep legacy logout links as confirmation pages. Only a form submitted
 * from the current authenticated session may end that session.
 */
function login_confirm_logout() {
	global $lang, $smarty;

	// Contact and comment forms rotate csrf_token independently of logout.
	$token = $_SESSION ['logout_token'] ?? null;
	if (!is_string($token) || strlen($token) !== 64) {
		$token = bin2hex(random_bytes(32));
		$_SESSION ['logout_token'] = $token;
	}

	if (($_SERVER ['REQUEST_METHOD'] ?? 'GET') === 'POST') {
		$submitted = $_POST ['logout_token'] ?? null;
		if (($_POST ['do'] ?? null) === 'logout' && is_string($submitted) && hash_equals($token, $submitted)) {
			user_logout();
			header('Location: ' . BLOG_BASEURL, true, 303);
			exit;
		}

		http_response_code(403);
		$key = $submitted === null ? 'csrf_missing' : 'csrf_invalid';
		$smarty->assign('error', [$lang ['login'] ['error'] [$key]]);
	}

	lang_load('admin');
	$lang ['login'] ['head'] = $lang ['admin'] ['general'] ['logout'];
	$smarty->assign('logout_token', $token);
}

function login_main() {
	global $lang, $smarty;
	$smarty->assign('user', isset($_POST ['user']) && is_string($_POST ['user']) ? $_POST ['user'] : '');

	// Ensure session is started
	$sessionReady = sess_setup();
	if ($sessionReady && (!isset($_SESSION ['csrf_token']) || !is_string($_SESSION ['csrf_token']) || strlen($_SESSION ['csrf_token']) !== 64)) {
		// Generate CSRF token
		$_SESSION ['csrf_token'] = bin2hex(random_bytes(32));
	}

	// New login, we (re)set the session data
	utils_nocache_headers();
	header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');

	// Transfer token to Smarty
	$smarty->assign('csrf_token', $_SESSION ['csrf_token'] ?? '');

	$method = $_SERVER ['REQUEST_METHOD'] ?? 'GET';
	$logoutRequested = ($_GET ['do'] ?? null) === 'logout' || ($_POST ['do'] ?? null) === 'logout';

	$authenticated = $sessionReady && user_loggedin();
	if ($authenticated && !$logoutRequested) {
		// Avoid rendering an intermediate page for an existing session.
		utils_redirect('admin.php');
		exit;
	}

	// Initialize modifier functions
	$smarty->registerPlugin('modifier', 'wp_specialchars', 'wp_specialchars');
	$smarty->registerPlugin('modifier', 'function_exists', 'function_exists');
	$smarty->registerPlugin('modifier', 'is_numeric', 'is_numeric');

	if (!$sessionReady) {
		$smarty->assign('error', ['session' => $lang ['login'] ['error'] ['session']]);
		$content = SHARED_TPLS . 'login.tpl';
	} elseif ($authenticated) {
		login_confirm_logout();
		$content = SHARED_TPLS . 'logout.tpl';
	} elseif ($logoutRequested && $method === 'POST') {
		// An expired logout form is not a login attempt.
		utils_redirect('login.php');
		exit;
	} else {
		if (sess_remove('logout_done')) {
			$smarty->assign('logout_done', true);
			$content = (SHARED_TPLS . 'login_success.tpl');
		} elseif ($method !== 'POST') {
			$content = (SHARED_TPLS . 'login.tpl');
		} else {
			// CSRF token verification
			if (!isset($_COOKIE [SESS_COOKIE]) || !is_string($_COOKIE [SESS_COOKIE]) || $_COOKIE [SESS_COOKIE] === '') {
				$smarty->assign('error', ['cookie' => $lang ['login'] ['error'] ['cookie']]);
				$content = (SHARED_TPLS . 'login.tpl');
			} elseif (!isset($_POST ['csrf_token'])) {
				$smarty->assign('error', ['csrf_missing' => $lang ['login'] ['error'] ['csrf_missing']]);
				$content = (SHARED_TPLS . 'login.tpl');
			} elseif (!is_string($_POST ['csrf_token']) || !hash_equals($_SESSION ['csrf_token'], $_POST ['csrf_token'])) {
				$smarty->assign('error', ['csrf_invalid' => $lang ['login'] ['error'] ['csrf_invalid']]);
				$content = (SHARED_TPLS . 'login.tpl');
			} elseif (login_validate()) {
				// Validate after a POST and reset CSRF token after successful verification
				unset($_SESSION ['csrf_token'], $_SESSION ['logout_token']);
				$_SESSION ['csrf_token'] = bin2hex(random_bytes(32));
				// The admin entry point checks the new session on the next request.
				utils_redirect('admin.php');
				exit;
			} else {
				// Assign sanitized inputs here
				$content = (SHARED_TPLS . 'login.tpl');
			}
		}
	}

	// Set page title and content
	// first parameter is Title, second is content.
	// Content can be both a shared tpl or raw html content; in this last case
	// you have to set the third optional parameter to true

	$smarty->assign('subject', $lang ['login'] ['head']);
	$smarty->assign('content', $content);
}

function login_title($title, $sep) {
	global $lang;
	return $title . " " . $sep . " " . $lang ['login'] ['head'];
}

add_filter('wp_title', 'login_title', 10, 2);

function login_display() {
	global $smarty;

	login_main();

	theme_init($smarty);

	$smarty->display('default.tpl');

	unset($smarty);

	do_action('shutdown');
}

// The core query filter expects scalar values. Login has no array parameters.
foreach ($_GET as $value) {
	if (!is_string($value)) {
		http_response_code(400);
		exit;
	}
}

system_init();
login_display();
?>
