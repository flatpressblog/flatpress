<?php
// core.users.php
// This file manages the user login and authentication via PHP sessions.
// Contains functions for user administration, password hashing and session control.

/**
 * Class for managing the user list.
 * The class extends `fs_filelister` to load user profiles from the file system.
 */
class user_lister extends fs_filelister {
	var $_varname = 'cache';
	var $_cachefile = null;
	var $_directory = USERS_DIR;

	/**
	 * Constructor of the class.
	 * Initializes the cache for the user list.
	 */
	function bdb_entrylister() {
		$this->_cachefile = CACHE_DIR . 'userlist.php';
		parent::__construct();
	}

	/**
	 * Checks whether a file is a user profile.
	 * Used to create a list of user names.
	 *
	 * @param string $directory The directory in which to search for files.
	 * @param string $file The file name.
	 * @return int Returns 0 if the file is a user profile.
	 */
	function _checkFile($directory, $file) {
		if (fnmatch('*.php', $file) && is_valid_userid(basename($file, EXT))) {
			// If the file is a PHP file, add it to the list
			array_push($this->_list, basename($file, EXT));
		}
		return 0;
	}
}

/**
 * Returns the list of users.
 *
 * @return array A list of all users who are registered in the system.
 */
function user_list() {
	$obj = new user_lister();
	// Calls the `getList()` method of the `user_lister` class
	return $obj->getList();
}

/**
 * Creates a secure password hash.
 *
 * @param string $pwd The password to be hashed.
 * @return string The hashed password string.
 */
function user_pwd($pwd) {
	// Use `password_hash` for secure password storage
	return password_hash($pwd, PASSWORD_DEFAULT);
}

/**
 * Authenticates a user and starts a session.
 *
 * @param string $userid The user ID.
 * @param string $pwd The user's password.
 * @return bool Returns `true` if the login is successful, otherwise `false`.
 */
function user_login($userid, $pwd) {
	global $loggedin;
	$loggedin = false;
	if (!sess_setup()) {
		$_SESSION ['login_error'] = 'session';
		return false;
	}
	unset($_SESSION ['login_error']);

	// Validate user ID
	if (!is_valid_userid($userid)) {
		return false;
	}

	// Rate limiting using a temporary storage like $_SESSION
	if (!isset($_SESSION ['login_attempts'])) {
		$_SESSION ['login_attempts'] = [];
	}

	$now = time();
	$_SESSION ['login_attempts'] = array_filter($_SESSION ['login_attempts'], function($timestamp) use ($now) {
		// Keep attempts from the last 5 minutes
		return ($now - $timestamp) < 300;
	});

	if (count($_SESSION ['login_attempts']) >= 5) {
		// Too many attempts, deny login
		return false;
	}

	$user = user_get($userid);
	if (!$user || !isset($user ['password'])) {
		$_SESSION ['login_attempts'] [] = $now;
		return false;
	}
	// Use the profile's canonical spelling (important on case-insensitive filesystems).
	if (isset($user ['userid']) && is_string($user ['userid']) && is_valid_userid($user ['userid'])) {
		$userid = $user ['userid'];
	}

	if (user_check_password($userid, $pwd, $user ['password'])) {
		if (!session_regenerate_id(true)) {
			$_SESSION ['login_error'] = 'session';
			return false;
		}

		$_SESSION ['loggedin'] = true;
		$_SESSION ['userid'] = $userid;
		$_SESSION ['auth_fingerprint'] = hash('sha256', $user ['password']);
		unset($_SESSION ['login_attempts'], $_SESSION ['last_login_attempt']);
		return true;
	}

	// Log failed attempt
	$_SESSION ['login_attempts'] [] = $now;
	return false;
}

/**
 * Checks whether a user is logged in.
 *
 * @return bool Returns `true` if the user is logged in, otherwise `false`.
 */
function user_loggedin() {
	if (session_status() !== PHP_SESSION_ACTIVE || session_name() !== SESS_COOKIE) {
		return false;
	}
	if (empty($_SESSION ['loggedin']) || !isset($_SESSION ['userid']) || !is_string($_SESSION ['userid'])) {
		return false;
	}
	$user = user_get($_SESSION ['userid']);
	$fingerprint = $_SESSION ['auth_fingerprint'] ?? null;
	if (!is_array($user) || !isset($user ['password']) || !is_string($fingerprint)
		|| !hash_equals(hash('sha256', $user ['password']), $fingerprint)) {
		// Also invalidate pre-fingerprint sessions and sessions of removed accounts.
		unset($_SESSION ['loggedin'], $_SESSION ['userid'], $_SESSION ['auth_fingerprint']);
		return false;
	}
	return $_SESSION ['loggedin'] === true;
}

/**
 * Logs the user out and ends the session.
 */
function user_logout() {
	// Ends the session and deletes the session cookies
	sess_close();
}

/**
 * Retrieves the user data for the given user ID.
 *
 * @param string|null $userid The user ID. If `null`, the current session is used.
 * @return array|null Returns the user data or `null` if the user does not exist.
 */
function user_get($userid = null) {
	// If no user ID is specified, use the ID from the current session
	if ($userid === null && user_loggedin()) {
		$userid = $_SESSION ['userid'];
	}

	// Validate user ID
	if ($userid && is_valid_userid($userid)) {
		$userfile = USERS_DIR . $userid . '.php';

		// Check whether the user file exists
		if (file_exists($userfile)) {
			@include($userfile);

			// Check whether the user data has been loaded correctly
			if (isset($user) && is_array($user)) {
				return $user;
			}
		}
	}
	// User not found or invalid ID
	return null;
}

/**
 * Validates a user ID to ensure it contains only valid characters.
 *
 * @param string $userid The user ID to validate.
 * @return bool True if valid, otherwise false.
 */
function is_valid_userid($userid) {
	return preg_match('/^[a-zA-Z0-9_]+$/', $userid) === 1;
}

/**
 * Adds a new user or updates an existing user.
 *
 * @param array $user An associative array with the user data.
 * @return bool Returns `true` if the user was successfully saved, otherwise `false`.
 */
function user_add($user) {
	if (!isset($user ['userid'], $user ['password']) || !is_string($user ['userid'])
		|| !is_valid_userid($user ['userid']) || !is_string($user ['password'])) {
		return false;
	}
	// Check whether the password has already been hashed
	if (!password_get_info($user ['password']) ['algo']) {
		try {
			$user ['password'] = user_pwd($user ['password']);
		} catch (Throwable $exception) {
			return false;
		}
		if (!is_string($user ['password']) || $user ['password'] === '') {
			return false;
		}
	}
	// Saves the user data in a PHP file
	return system_save(USERS_DIR . $user ['userid'] . '.php', compact('user'), [
		'preserve_existing' => true, 'invalidate_opcache' => true
	]);
}

/**
 * The host fingerprint and PID only restrict recovery. Neither proves death.
 * Refuse recovery if we cannot identify the host or distinguish its workers.
 */
function user_lock_worker() {
	if (function_exists('gethostname') && function_exists('getmypid')) {
		$host = @gethostname();
		$pid = getmypid();
		if ($host && $pid > 0) {
			return [$host, (string)$pid];
		}
	}
	return null;
}

/**
 * Bind recovery to the actual locked file. The same path may later name
 * another file. If the filesystem supplies no identity, only the owner cleans up.
 * @param resource $handle
 */
function user_lock_identity($worker, $handle) {
	if ($worker === null || !function_exists('fstat')) {
		return '';
	}
	$stat = @fstat($handle);
	if (!$stat || !isset($stat['dev']) || empty($stat['ino'])) {
		return '';
	}
	$identity = $worker [0] . ':' . $stat ['dev'] . ':' . $stat ['ino'];
	return substr(hash('sha256', $identity), 0, 16);
}

/**
 * Remove only our exact, empty generation. A delayed cleanup must never
 * remove a successor's directory, even if several workers saw the old name.
 */
function user_remove_lock_guard($marker) {
	$guard = dirname($marker);
	clearstatcache(true, $guard);
	clearstatcache(true, $marker);
	return !is_link($guard) && !is_link($marker) && @rmdir($marker) && @rmdir($guard);
}

/**
 * Optional fallback for hosts with flock disabled. Only opt in on reliable
 * local storage. SQLite owns a separate, persistent, empty file. Never open
 * that file with ordinary PHP streams or unlink it while workers are running.
 * @return SQLite3|null
 */
function user_lock_sqlite($file, $create, &$identity) {
	if (!defined('FP_LOCAL_SQLITE_LOCKS') || FP_LOCAL_SQLITE_LOCKS !== true || !function_exists('extension_loaded') || !extension_loaded('sqlite3') || !class_exists('SQLite3', false) || !function_exists('stat') || !function_exists('filesize') || $identity === '' || substr($file, 0, 2) === '\\\\') {
		return null;
	}
	$path = $file . '.lock.sqlite';
	clearstatcache(true, $path);
	if (is_link($path) || (file_exists($path) ? !is_file($path) || @filesize($path) !== 0 : !$create)) {
		return null;
	}
	foreach (['-journal', '-wal', '-shm'] as $suffix) {
		if (file_exists($path . $suffix) || is_link($path . $suffix)) {
			return null;
		}
	}

	try {
		$flags = SQLITE3_OPEN_READWRITE | ($create ? SQLITE3_OPEN_CREATE : 0);
		$db = @new SQLite3($path, $flags);
		// No data is stored. A disk journal could itself survive a hard kill.
		if (!@$db->busyTimeout(0) || @$db->querySingle('PRAGMA journal_mode=MEMORY') !== 'memory' || !@$db->exec('BEGIN EXCLUSIVE')) {
			return null;
		}
		clearstatcache(true, $path);
		$stat = @stat($path);
		if (!$stat || !isset($stat ['dev']) || empty($stat ['ino']) || $stat ['size'] !== 0 || is_link($path)) {
			return null;
		}
		$identity = substr(hash('sha256', $identity . ':' . $stat ['dev'] . ':' . $stat ['ino']), 0, 16);
		// The connection keeps the transaction open until the guard is released.
		return $db;
	} catch (Throwable $e) {
		return null;
	}
}

/**
 * Optional process-lifetime reservation. The configured ID must be unique
 * to one host and network namespace. Bind only, never listen or connect.
 * @return array|null Socket, bound port and identity of this reservation.
 */
function user_lock_socket($identity, $port = 0, $expected = null) {
	if ($identity === '' || !defined('FP_LOCAL_SOCKET_LOCK_ID') || !is_string(FP_LOCAL_SOCKET_LOCK_ID) || trim(FP_LOCAL_SOCKET_LOCK_ID) === '' || !function_exists('extension_loaded') || !extension_loaded('sockets') || !function_exists('socket_create') || !function_exists('socket_get_option') || !function_exists('socket_bind') || !function_exists('socket_getsockname')) {
		return null;
	}
	$scope = PHP_OS_FAMILY . ':' . FP_LOCAL_SOCKET_LOCK_ID;
	if (PHP_OS_FAMILY === 'Linux') {
		$ns = function_exists('readlink') ? @readlink('/proc/self/ns/net') : false;
		if (!$ns || !preg_match('/^net:\[[0-9]+\]$/D', $ns)) {
			return null;
		}
		$scope .= ':' . $ns;
	} elseif (PHP_OS_FAMILY !== 'Windows' || !defined('SO_EXCLUSIVEADDRUSE') || !function_exists('socket_set_option')) {
		return null;
	}
	$key = $identity . ':' . $scope . ':';
	if ($expected !== null && ($port < 1024 || $port > 65535 || substr(hash('sha256', $key . $port), 0, 16) !== $expected)) {
		return null;
	}
	try {
		$socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
		if (!$socket || @socket_get_option($socket, SOL_SOCKET, SO_REUSEADDR) !== 0) {
			return null;
		}
		if (PHP_OS_FAMILY === 'Windows' && (!@socket_set_option($socket, SOL_SOCKET, SO_EXCLUSIVEADDRUSE, 1) || @socket_get_option($socket, SOL_SOCKET, SO_EXCLUSIVEADDRUSE) !== 1)) {
			return null;
		}
		if (!@socket_bind($socket, '127.0.0.1', $port) || !@socket_getsockname($socket, $address, $bound) || $address !== '127.0.0.1' || $bound < 1024 || ($port !== 0 && $port !== $bound)) {
			return null;
		}
		return [$socket, $bound, substr(hash('sha256', $key . $bound), 0, 16)];
	} catch (Throwable $e) {
		return null;
	}
}

/**
 * Probe only the backend that actually protected the marked generation.
 * Missing evidence, including legacy directory-only markers, fails closed.
 */
function user_recover_lock_guard($file, $worker) {
	$guard = $file . '.busy';
	if ($worker === null || !function_exists('scandir') || is_link($guard) || !is_dir($guard) || is_link($file) || !is_file($file)) {
		return false;
	}
	$entries = @scandir($guard);
	if (!$entries || count($entries) !== 3 || $entries [0] !== '.' || $entries [1] !== '..') {
		return false;
	}
	$name = $entries[2];
	if (!preg_match('/^fp([123])-([a-f0-9]{16})-([1-9][0-9]*)-(?:([1-9][0-9]{3,4})-)?[a-f0-9]{24}$/D', $name, $owner) || $owner [3] === $worker [1] || ($owner [1] === '3') !== isset($owner [4])) {
		return false;
	}

	$probe = @fopen($file, 'r+b');
	if (!$probe) {
		return false;
	}
	try {
		$identity = user_lock_identity($worker, $probe);
		if ($owner [1] === '3') {
			$reservation = user_lock_socket($identity, (int)$owner [4], $owner [2]);
			if ($reservation === null) {
				return false;
			}
			$identity = $reservation[2];
		} elseif ($owner [1] === '2') {
			$db = user_lock_sqlite($file, false, $identity);
			if ($db === null) {
				return false;
			}
		} elseif (!function_exists('flock') || !@flock($probe, LOCK_EX | LOCK_NB)) {
			return false;
		}
		return $identity === $owner [2] && user_remove_lock_guard($guard . '/' . $name);
	} finally {
		fclose($probe);
	}
}

/**
 * Track ownership per request. PHP shutdown may run after a change of cwd.
 * @return array
 */
function &user_active_locks() {
	static $locks = null;
	if ($locks === null) {
		$locks = [];
		if (!function_exists('register_shutdown_function')) {
			return $locks;
		}
		register_shutdown_function(static function () {
			foreach (user_active_locks() as $entry) {
				user_close_locked_file($entry [0], $entry [1]);
			}
		});
	}
	return $locks;
}

/**
 * All workers share the mkdir gate, including hosts with flock disabled.
 * @return resource|false
 */
function user_open_locked_file($file) {
	if (!function_exists('mkdir') || !function_exists('rmdir') || !function_exists('is_link')) {
		return false;
	}
	$parent = realpath(dirname($file));
	if ($parent === false) {
		return false;
	}
	$path = $parent . DIRECTORY_SEPARATOR . basename($file);
	if (is_link($path)) {
		return false;
	}
	$guard = $path . '.busy';
	$native = function_exists('flock');
	$worker = user_lock_worker();
	$locks = &user_active_locks();

	for ($attempt = 0; !@mkdir($guard, PRIVATE_DIR_PERMISSIONS); ++$attempt) {
		if (($attempt === 0 || $attempt === 50) && user_recover_lock_guard($path, $worker)) {
			continue;
		}
		if ($attempt >= 100 || !function_exists('usleep')) {
			return false;
		}
		usleep(20000);
	}

	$handle = false;
	$ready = false;
	try {
		$mask = null;
		$handle = fs_open_masked($path, 'c+b', fs_private_file_mode(), $mask);
		if ($handle === false || ($native && !@flock($handle, LOCK_EX | LOCK_NB))) {
			return false;
		}
		if (DIRECTORY_SEPARATOR !== '\\' && function_exists('chmod')) {
			$mode = fs_private_file_mode();
			$stat = function_exists('fstat') ? @fstat($handle) : false;
			$current = $stat['mode'] ?? (function_exists('fileperms') ? @fileperms($path) : false);
			if ($current !== false && ($current & 0777 & ~$mode) !== 0) {
				@chmod($path, $current & $mode);
			}
		}
		$identity = user_lock_identity($worker, $handle);
		$lease = $native ? null : user_lock_sqlite($path, true, $identity);
		$prefix = $lease === null ? '/fp1-' : '/fp2-';
		$port = '';
		if (!$native && $lease === null) {
			$reservation = user_lock_socket($identity);
			if ($reservation === null) {
				$identity = '';
			} else {
				[$lease, $number, $identity] = $reservation;
				$prefix = '/fp3-';
				$port = '-' . $number;
			}
		}
		$owner = $identity === '' ? 'local' : $identity . '-' . $worker [1] . $port;
		$marker = $guard . $prefix . $owner . '-' . bin2hex(random_bytes(12));
		if (!@mkdir($marker, PRIVATE_DIR_PERMISSIONS)) {
			return false;
		}
		$locks[(int)$handle] = [$handle, $file, $marker, function_exists('getmypid') ? getmypid() : false, $lease];
		$ready = true;
		return $handle;
	} finally {
		if (!$ready) {
			if (is_resource($handle)) {
				fclose($handle);
			}
			@rmdir($guard);
		}
	}
}

/** @param resource $handle */
function user_close_locked_file($handle, $file) {
	$locks = &user_active_locks();
	$id = (int)$handle;
	if (!isset($locks [$id]) || $locks [$id] [0] !== $handle || $locks [$id] [1] !== $file) {
		return;
	}
	// A forked child must never release the parent's guard.
	if ($locks [$id] [3] && $locks [$id] [3] !== getmypid()) {
		return;
	}
	$marker = $locks [$id] [2];
	if (is_resource($handle)) {
		fclose($handle);
	}
	user_remove_lock_guard($marker);
	// Keep the optional SQLite transaction or socket alive through cleanup.
	unset($locks [$id]);
}

/**
 * Update the current account without deleting it before its replacement is safe.
 * The optional commit saves the associated configuration before removing the old name.
 * @param string $userid
 * @param array $user
 * @param callable|null $commit
 * @return string|null Localized error key, or null on success.
 */
function user_update($userid, $user, $commit = null) {
	if (!is_string($userid) || !is_valid_userid($userid) || !isset($user ['userid']) || !is_string($user ['userid']) || !is_valid_userid($user ['userid'])) {
		return 'account_save';
	}
	$file = USERS_DIR . '.accounts.lock';
	$lock = user_open_locked_file($file);
	if ($lock === false) {
		return 'account_save';
	}
	try {
		$original = user_get($userid);
		if (!is_array($original)) {
			return 'account_save';
		}
		$renamed = $userid !== $user ['userid'];
		if ($renamed && file_exists(USERS_DIR . $user ['userid'] . '.php')) {
			return 'account_exists';
		}
		if (!user_add($user)) {
			return 'account_save';
		}
		if ($commit !== null && !$commit()) {
			// Preserve the original login if the settings could not be committed.
			if ($renamed) {
				user_del($user ['userid']);
			} else {
				user_add($original);
			}
			return 'account_config';
		}
		if ($renamed && !user_del($userid)) {
			user_del($user ['userid']);
			return 'account_rename';
		}
		return null;
	} finally {
		user_close_locked_file($lock, $file);
	}
}

/**
 * Check a real account's password under a persistent, per-account attempt lock.
 * Changing the browser session must not reset the login limit.
 * @param string $userid
 * @param string $pwd
 * @param string $hash
 * @return bool
 */
function user_check_password($userid, $pwd, $hash) {
	$file = USERS_DIR . '.login-' . hash('sha256', $userid) . '.php';
	$lock = user_open_locked_file($file);
	if ($lock === false) {
		$_SESSION ['login_error'] = 'storage';
		return false;
	}
	try {
		$data = stream_get_contents($lock, 8192);
		$prefix = "<?php exit; ?>\n";
		$state = is_string($data) && strpos($data, $prefix) === 0 ? json_decode(substr($data, strlen($prefix)), true) : [];
		if ($data === false || ($data !== '' && (!is_array($state) || !isset($state ['attempts']) || !is_array($state ['attempts'])))) {
			$_SESSION ['login_error'] = 'storage';
			return false;
		}
		$now = time();
		$attempts = isset($state ['attempts']) && is_array($state ['attempts']) ? $state ['attempts'] : [];
		$attempts = array_values(array_filter($attempts, function ($time) use ($now) {
			return is_int($time) && $now - $time < 300;
		}));
		if (count($attempts) >= 5) {
			$_SESSION ['login_error'] = 'attempts';
			return false;
		}
		if ($attempts && $now - max($attempts) < 30) {
			$_SESSION ['login_error'] = 'timeout';
			return false;
		}
		$valid = password_verify($pwd, $hash);
		if ($valid) {
			$attempts = [];
		} else {
			$attempts [] = $now;
		}
		$encoded = $prefix . json_encode(['attempts' => $attempts]);
		rewind($lock);
		if (!ftruncate($lock, 0) || fwrite($lock, $encoded) !== strlen($encoded) || !fflush($lock)) {
			$_SESSION ['login_error'] = 'storage';
			return false;
		}
		return $valid;
	} finally {
		user_close_locked_file($lock, $file);
	}
}

/**
 * Deletes the user file for the given user ID.
 *
 * @param string $userid The user ID whose file should be deleted.
 * @return bool Returns true if the file was successfully deleted, false otherwise.
 */
function user_del($userid) {
	// Validate user ID
	if (!is_valid_userid($userid)) {
		return false;
	}

	// Construct the file path
	$userfile = USERS_DIR . $userid . '.php';

	// Check if the file exists and delete it
	if (file_exists($userfile)) {
		$deleted = @unlink($userfile);
		if ($deleted && function_exists('opcache_invalidate')) {
			@opcache_invalidate($userfile, true);
		}
		return $deleted;
	}

	return false;
}
?>
