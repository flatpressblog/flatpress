<?php

/**
 * Filesystem lib
 * provides basic filesystem handling functions.
 *
 * @author NoWhereMan <nowhereman@phreaker.net>
 */
class fs_filelister {

	var $_list = array();

	var $_directory = null;

	/** @var int|null */
	public $count = null;

	// constructor
	function __construct($directory = null) {
		if ($directory) {
			$this->_directory = $directory;
		}
		$this->_listFiles($this->_directory);
	}

	function _checkFile($directory, $file) {
		if (!is_dir($directory . "/" . $file)) {
			array_push($this->_list, $file);
		}
		return 0;
	}

	function _exitingDir($directory, $file) {
	}

	function _listFiles($directory) {

		// Try to open the directory
		if (!file_exists($directory)) {
			return array();
		}

		if ($dir = opendir($directory)) {
			// Add the files
			while ($file = readdir($dir)) {
				if (!fs_is_directorycomponent($file)) {
					$action = $this->_checkFile($directory, $file);

					// $action == 0: ok, go on
					// $action == 1: recurse
					// $action == 2: exit function

					switch ($action) {
						case (1):
							{
								$this->_listFiles($directory . "/" . $file);
								$this->_exitingDir($directory, $file);
								break;
							}
						case (2):
							{
								return false;
							}
					}
				}
			}

			// Finish off the function
			closedir($dir);
			return true;
		} else {
			return false;
		}
	}

	function getList() {
		// $this->_listFiles($this->_directory);
		return $this->_list;
	}

	function count() {
		if (!isset($this->count)) {
			$this->count = count($this->_list);
		}
		return $this->count;
	}

}

class fs_pathlister extends fs_filelister {

	function _checkFile($directory, $file) {
		$f = $directory . "/" . $file;
		if (!is_dir($f)) {
			array_push($this->_list, $f);
		} else {
			return 1;
		}
	}

}

// dir list
function fs_list_dirs($dir) {
	$files = array();
	$dh = opendir($dir);
	if ($dh === false) {
		return $files;
	}
	while (false !== ($filename = readdir($dh))) {
		if (($filename [0] != '.')) {
			// $id = lang_id($filename);
			$files [] = $filename;
		}
	}
	closedir($dh);
	sort($files);
	return $files;
}

/**
 * Permission decisions must work for new paths too. Compare complete components,
 * including on Windows, without resolving missing paths or probing every ancestor.
 */
function fs_permission_path($path) {
	$path = str_replace('\\', '/', $path);
	if ($path === '' || ($path [0] !== '/' && !preg_match('~^[A-Za-z]:/~', $path))) {
		$base = defined('ABS_PATH') ? ABS_PATH : dirname(__DIR__, 2);
		$path = str_replace('\\', '/', $base) . '/' . $path;
	}
	$parts = [];
	foreach (explode('/', $path) as $part) {
		if ($part === '..') {
			array_pop($parts);
		} elseif ($part !== '' && $part !== '.') {
			$parts [] = $part;
		}
	}
	$key = '/' . implode('/', $parts);
	return DIRECTORY_SEPARATOR === '\\' ? strtolower($key) : $key;
}

function fs_permission_class($path) {
	static $prefixes;
	if ($prefixes === null) {
		$prefixes = [];
		foreach (['USERS_DIR', 'CONFIG_DIR', 'FP_INCLUDES', 'LANG_DIR', 'SHARED_TPLS', 'FP_CONTENT'] as $name) {
			if (defined($name) && constant($name) !== '') {
				$prefixes [$name] = fs_permission_path(constant($name)) . '/';
			}
		}
	}
	$key = fs_permission_path($path) . '/';
	foreach ($prefixes as $name => $prefix) {
		if (strpos($key, $prefix) !== 0) {
			continue;
		}
		if ($name === 'USERS_DIR' && preg_match('~^\.(?:accounts\.lock|login-[a-f0-9]{64}\.php)(?:\.busy|\.lock\.sqlite)?/~D', substr($key, strlen($prefix)))) {
			return 'private';
		}
		return $name === 'FP_CONTENT' ? 'data' : 'core';
	}
	return $key === fs_permission_path('defaults.php') . '/' ? 'core' : 'restricted';
}

/**
 * Keep installations with a locally maintained, older defaults.php usable.
 */
function fs_private_file_mode() {
	return defined('PRIVATE_FILE_PERMISSIONS') ? PRIVATE_FILE_PERMISSIONS : 0600;
}

function fs_path_mode($path, $directory) {
	switch (fs_permission_class($path)) {
		case 'private':
			return $directory ? PRIVATE_DIR_PERMISSIONS : fs_private_file_mode();
		case 'core':
			return $directory ? CORE_DIR_PERMISSIONS : CORE_FILE_PERMISSIONS;
		case 'restricted':
			return $directory ? RESTRICTED_DIR_PERMISSIONS : RESTRICTED_FILE_PERMISSIONS;
		default:
			return $directory ? DIR_PERMISSIONS : FILE_PERMISSIONS;
	}
}

/**
 * Restrict creation even on hosts without chmod. Restore the process mask
 * immediately after opening the stream, including when a wrapper throws.
 * @return resource|false
 */
function fs_open_masked($path, $flags, $mode, &$mask) {
	$mask = null;
	if (DIRECTORY_SEPARATOR === '\\' || !function_exists('umask')) {
		return @fopen($path, $flags);
	}
	$mask = umask();
	$temporary = $mask | (0777 & ~$mode);
	if ($temporary === $mask) {
		return @fopen($path, $flags);
	}
	umask($temporary);
	try {
		return @fopen($path, $flags);
	} finally {
		umask($mask);
	}
}

/**
 * Respect both the server mask and any more restrictive existing target.
 */
function fs_write_mode($path, $mask) {
	$mode = fs_path_mode($path, false) & ~(int)$mask;
	if (function_exists('fileperms')) {
		clearstatcache(true, $path);
		$existing = @fileperms($path);
		if ($existing !== false) {
			$mode &= $existing;
		} elseif (file_exists($path)) {
			$mode &= fs_private_file_mode();
		}
	} else {
		$mode &= fs_private_file_mode();
	}
	return $mode & 0777;
}

/**
 * Only newly created directories receive a mode. Explicit maintenance is separate.
 */
function fs_mkdir($dir, $mode = null) {
	if (defined('FP_SETUP_ACTIVE') && FP_SETUP_ACTIVE && function_exists('setup_filesystem')) {
		return setup_filesystem()->ensure($dir, setup_path_mode($dir, true));
	}
	if ($dir === '' || $dir === '.' || is_dir($dir)) {
		return true;
	}
	$dir = rtrim($dir, "/\\");
	if ($dir === '' || !function_exists('mkdir')) {
		return false;
	}
	$parent = dirname($dir);
	if ($parent === $dir || (!is_dir($parent) && !fs_mkdir($parent, $mode))) {
		return false;
	}
	if ($mode === null) {
		$mode = fs_path_mode($dir, true);
	}
	for ($attempt = 0; $attempt < 10; ++$attempt) {
		if (@mkdir($dir, $mode)) {
			return true;
		}
		clearstatcache(true, $dir);
		if (is_dir($dir)) {
			return true;
		}
		if (!function_exists('usleep')) {
			break;
		}
		usleep(20000);
	}
	return is_dir($dir);
}

/**
 * function fs_delete
 *
 * Deletes a file and recursively deletes dirs, if they're empty
 *
 * @param  string     $path  Path to file or symlink.
 * @return bool|int   true on success, false on error, 2 if path does not exist (and is not a symlink).
 */
function fs_delete($path) {
	// Normalize path (trailing slashes can confuse dirname() on some setups)
	$path = rtrim($path, "/\\");

	// Not available and no (broken) symlink -> old Sentinel
	if (!file_exists($path) && !is_link($path)) {

		/**
		 * In our particular implementation
		 * you can always delete a non existent file;
		 * anyway, we'll return a value != false
		 * so that we can anyway track it back
		 */

		return 2;
	}

	// Delete only files or symlinks (no directory contents!)
	$fsuccess = false;
	if (is_link($path) || is_file($path)) {
		$fsuccess = @unlink($path);
	} else {
		// Is a real directory: NO recursive deletion here!
		// Behave as before: do not touch
		$fsuccess = false;
	}

	// Clear away parents while they are empty
	$dsuccess = true;
	$prune = dirname($path);
	while ($dsuccess) {
		$dsuccess = @rmdir($prune);
		$parent = dirname($prune);
		if ($parent === $prune) {
			break;
		}
		$prune = $parent;
	}

	return (bool)$fsuccess;
}

/**
 * Class fs_chmodder
 * 
 * An extension of fs_filelister for managing and applying file and directory permissions recursively. 
 * It ensures specific permissions are set for different file types and directories, with special handling for core 
 * and restricted locations. Symlink attacks are prevented by checking and skipping symbolic links.
 *
 * Attributes:
 * - public $_chmod_dir: Default permissions for directories.
 * - public $_chmod_file: Default permissions for files.
 * - public $_core_file: Permissions for critical (core) files.
 * - public $_core_dir: Permissions for critical (core) directories.
 * - public $_restricted_file: Permissions for restricted files.
 * - public $_restricted_dir: Permissions for restricted directories.
 *
 * Methods:
 * - __construct(): Initializes permissions and calls the parent class constructor.
 * - _checkFile(): Verifies and sets appropriate permissions for files and directories, avoiding symlink attacks.
 *
 * Function fs_chmod_recursive:
 * Recursively applies permissions to a specified directory and its contents.
 * 
 * Function restore_chmods:
 * Restores permissions for critical system directories and files.
 * Processes specific paths like BASE_DIR, ADMIN_DIR, FP_CONTENT, CONFIG_DIR, USERS_DIR, FP_INCLUDES, LANG_DIR, SHARED_TPLS and PLUGINS_DIR.
 * Combines results to return a list of problematic files or directories that failed to update.
 *
 * Note:
 * This implementation avoids symbolic link processing and ensures consistent permission settings based on the
 * specified classification of files and directories.
 */

// Class fs_chmodder: Extension of fs_filelister for managing file and directory permissions
class fs_chmodder extends fs_filelister {

	// Attributes for permission values
	public $_chmod_dir;
	public $_chmod_file;
	public $_core_file;
	public $_core_dir;
	public $_restricted_file;
	public $_restricted_dir;

	// Initializes attributes and calls the parent constructor
	function __construct(
		$directory,
		$ch_file = FILE_PERMISSIONS,
		$ch_dir = DIR_PERMISSIONS,
		$core_file = CORE_FILE_PERMISSIONS,
		$core_dir = CORE_DIR_PERMISSIONS,
		$restricted_file = RESTRICTED_FILE_PERMISSIONS,
		$restricted_dir = RESTRICTED_DIR_PERMISSIONS
	) {
		$this->_directory = $directory;
		$this->_chmod_file = $ch_file;
		$this->_chmod_dir = $ch_dir;
		$this->_core_file = $core_file;
		$this->_core_dir = $core_dir;
		$this->_restricted_file = $restricted_file;
		$this->_restricted_dir = $restricted_dir;
		parent::__construct();
	}

	// Verifies and sets permissions for a file or directory, avoiding symlink attacks
	function _checkFile($directory, $file) {
		$retval = 0;
		$path = $directory . "/" . $file;

		// Prevent symlink attacks by verifying the path
		if (is_link($path)) {
			array_push($this->_list, $path);
			return $retval;
		}

		$directoryEntry = is_dir($path);
		$retval = $directoryEntry ? 1 : 0;
		switch (fs_permission_class($path)) {
			case 'private':
				// Never traverse or change a live lock during maintenance.
				return 0;
			case 'core':
				$chmod_value = $directoryEntry ? $this->_core_dir : $this->_core_file;
				break;
			case 'data':
				$chmod_value = $directoryEntry ? $this->_chmod_dir : $this->_chmod_file;
				break;
			default:
				$chmod_value = $directoryEntry ? $this->_restricted_dir : $this->_restricted_file;
		}
		if (function_exists('fileperms')) {
			$current = @fileperms($path);
			if ($current !== false && ($current & 0777) === $chmod_value) {
				return $retval;
			}
		}

		// Attempt to apply permissions and log errors
		if (!function_exists('chmod') || !@chmod($path, $chmod_value)) {
			// If chmod fails, add the path to the list of failed items
			//error_log("Failed to chmod $path to " . decoct($chmod_value));
			array_push($this->_list, $path);
		}

		// Return value (0 for file, 1 for directory)
		return $retval;
	}
}

// Recursively applies permissions to a directory
function fs_chmod_recursive($fpath = BASE_DIR) {
	$obj = new fs_chmodder(
		$fpath,
		FILE_PERMISSIONS,
		DIR_PERMISSIONS,
		CORE_FILE_PERMISSIONS,
		CORE_DIR_PERMISSIONS,
		RESTRICTED_FILE_PERMISSIONS,
		RESTRICTED_DIR_PERMISSIONS
	);
	// Return list of files/directories with permission issues
	return $obj->getList();
}

// Restores permissions for critical directories and files
function restore_chmods() {
	$files_base = fs_chmod_recursive(BASE_DIR);
	$files_content = fs_chmod_recursive(FP_CONTENT);
	$files_config = fs_chmod_recursive(CONFIG_DIR);
	$files_users = fs_chmod_recursive(USERS_DIR);
	$files_includes = fs_chmod_recursive(FP_INCLUDES);
	$files_lang = fs_chmod_recursive(LANG_DIR);
	$files_sharedtpls = fs_chmod_recursive(SHARED_TPLS);

	// Combine results from all directories
	$files = array_merge(
		$files_base,
		$files_content,
		$files_config,
		$files_users,
		$files_includes,
		$files_lang,
		$files_sharedtpls
	);
	//error_log("DEBUG: Files updated: " . print_r($files, true));

	// Return list of problematic files/directories for feedback
	return $files;
}

/**
 * open dir handle prevents directory deletion of php5 (and probably win)
 * thanks to cimangi <cimangi (at) yahoo (dot) it> for noticing and
 * giving a possible solution;
 *
 * paths are now cached and then deleted
 */
function fs_delete_recursive($path) {
	if (file_exists($path)) {

		$obj = new fs_pathlister($path);
		$list = ($obj->getList());

		unset($obj);

		$elem = null;
		while ($elem = array_pop($list)) {
			fs_delete($elem);
		}
	}

	return true;
}

function fs_copy($source, $dest) {
	if ($contents = io_load_file($source)) {
		return io_write_file($dest, $contents);
	}
	return false;
}

/**
 * Checks if the file with the given name is a directory component ('.' or '..').
 *
 * @param string $filename
 *        	the file name
 * @return boolean <code>true</code> if the file is a directory component; otherwise <code>false</code>
 */
function fs_is_directorycomponent($filename) {
	return $filename === '.' || $filename === '..';
}

/**
 * Checks if the file with the given name is a hidden file (i.e., starts with a '.').
 *
 * @param string $filename
 *        	the file name
 * @return boolean <code>true</code> if the file is a hidden file; otherwise <code>false</code>
 */
function fs_is_hidden_file($filename) {
	return strlen($filename) > 0 && substr($filename, 0, 1) === '.';
}
?>
