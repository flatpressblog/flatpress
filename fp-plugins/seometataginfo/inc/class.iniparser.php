<?php
/**
 * Author: Enrico Reinsdorf (enrico@re-design.de)
 * Author URI: www.re-design.de
 * Changelog: RAM hits instead of I/O
 * Change-Date: 11.12.2025
 */
class iniParser {

	private static $cache = array();

	var $_iniFilename = '';

	var $_iniParsedArray = array();

	/**
	 * Creates a multidimensional array from the INI file
	 */
	function __construct($filename) {
		$this->_iniFilename = $filename;

		$rp = @realpath($this->_iniFilename);
		if ($rp === false) {
			$rp = $this->_iniFilename;
		}
		// A replacement can have the same size and timestamp as its predecessor.
		clearstatcache(true, $rp);
		$stat = function_exists('stat') ? @stat($rp) : false;
		$exists = $stat !== false || @file_exists($rp);
		$token = $stat ? $stat ['dev'] . ':' . $stat ['ino'] . ':' . $stat ['mtime'] . ':' . $stat ['size'] : ($exists ? 'file' : 'missing');
		$local_key = $rp . '|' . $token;
		$apcu_on = $exists && !empty($stat ['ino']) && function_exists('is_apcu_on') && is_apcu_on();
		$apcu_key = $apcu_on ? 'fp:ini:' . sha1($local_key) : null;

		// per-Request-Cache
		if (isset(self::$cache [$local_key])) {
			$this->_iniParsedArray = self::$cache [$local_key];
			return;
		}

		// Optional APCu hot cache
		if ($apcu_on) {
			$v = apcu_get($apcu_key, $hit);
			if ($hit && is_array($v)) {
				$this->_iniParsedArray = self::$cache [$local_key] = $v;
				return;
			}
		}

		// Fallback: parse file now
		$file_content = array();
		if ($exists) {
			$fh = @fopen($rp, "rb");
			if ($fh) {
				// Some shared hosts disable flock. Read through the open handle there.
				if (!function_exists('flock') || @flock($fh, LOCK_SH)) {
					while (($line = fgets($fh)) !== false) {
						$file_content [] = rtrim($line, "\r\n");
					}
				} else {
					$raw = io_load_file($rp);
					$file_content = is_string($raw) ? explode("\n", str_replace(array("\r\n", "\r"), "\n", $raw)) : array();
				}
				fclose($fh);
			} else {
				$raw = io_load_file($rp);
				$file_content = is_string($raw) ? explode("\n", str_replace(array("\r\n", "\r"), "\n", $raw)) : array();
			}
		}

		$this->_iniParsedArray = array();
		$cur_sec = false;

		// Tolerate BOM on first line
		if (isset($file_content [0])) {
			$file_content [0] = ltrim($file_content [0], "\xEF\xBB\xBF");
		}

		foreach ($file_content as $line) {
			$line = trim($line);
			if ($line !== '' && $line [0] === '[' && substr($line, -1) === ']') {
				$sec_name = substr($line, 1, -1);
				// If this section already exists, ignore the line.
				if (!isset($this->_iniParsedArray [$sec_name])) {
					$this->_iniParsedArray [$sec_name] = array();
					$cur_sec = $sec_name;
				}
			} else {
				$line_arr = explode('=', $line, 2);
				$lhs = isset($line_arr [0]) ? trim($line_arr [0]) : '';
				// If the line doesn't match the var=value pattern, or if it's a comment then add it without a key.
				if (isset($line_arr [1]) && !(substr($lhs, 0, 2) === '//' || substr($lhs, 0, 1) === ';')) {
					$this->_iniParsedArray [$cur_sec] [$lhs] = $line_arr [1];
				} else {
					$this->_iniParsedArray [] = $line_arr [0];
				}
			}
		}
		// Fill caches
		self::$cache [$local_key] = $this->_iniParsedArray;
		if ($apcu_on) {
			// Short TTL, keyed by file identity and metadata.
			@apcu_set($apcu_key, $this->_iniParsedArray, 600);
		}
	}

	/**
	 * Returns the entire section
	 */
	function getSection($key) {
		return $this->_iniParsedArray [$key];
	}

	/**
	 * Returns a value from a section
	 */
	function getValue($section, $key) {
		if (!isset($this->_iniParsedArray [$section]) || !array_key_exists($key, $this->_iniParsedArray [$section])) {
			return false;
		}
		return $this->_iniParsedArray [$section] [$key];
	}

	/**
	 * Returns the value of a section or the entire section
	 */
	function get($section, $key = NULL) {
		if (is_null($key)) {
			return $this->getSection($section);
		}
		return $this->getValue($section, $key);
	}

	/**
	 * Seta um valor de acordo com a chave especificada
	 */
	function setSection($section, $array) {
		if (!is_array($array)) {
			return false;
		}
		return $this->_iniParsedArray [$section] = $array;
	}

	/**
	 * Sets a new value in a section
	 */
	function setValue($section, $key, $value) {
		if ($this->_iniParsedArray [$section] [$key] = $value) {
			return true;
		}
	}

	/**
	 * Sets a new value in a section or an entire new section
	 */
	function set($section, $key, $value = NULL) {
		if (is_array($key) && is_null($value)) {
			return $this->setSection($section, $key);
		}
		return $this->setValue($section, $key, $value);
	}

	/**
	 * Saves the entire array to the INI file.
	 *
	 * @param string|null $filename
	 * @return bool
	 */
	function save($filename = null) {
		if ($filename === null || $filename === '') {
			$filename = $this->_iniFilename;
		}
		$dir = dirname($filename);
		if (!@is_dir($dir) || !@is_writable($dir)) {
			return false;
		}
		$data = '';
		foreach ($this->_iniParsedArray as $section => $array) {
			if (!is_array($array)) {
				$data .= $array . "\n";
				continue;
			}
			$data .= '[' . $section . "]\n";
			foreach ($array as $key => $value) {
				$data .= $key . '=' . $value . "\n";
			}
		}

		// Each writer owns a new file. Publish only a complete snapshot.
		// Keep the existing writer lock when supported. Never unlink the target.
		$tmp = $dir . '/.seometa-' . bin2hex(random_bytes(12)) . '.tmp';
		$lock = null;
		$staged = false;
		try {
			if (function_exists('flock')) {
				$lock = @fopen($filename . '.lock', 'c');
				if (!$lock || !@flock($lock, LOCK_EX)) {
					return false;
				}
			}
			$stream = @fopen($tmp, 'xb');
			if (!$stream) {
				return false;
			}
			$staged = true;
			try {
				if (@fwrite($stream, $data) !== strlen($data) || !@fflush($stream)) {
					return false;
				}
			} finally {
				$closed = fclose($stream);
			}
			if (!$closed) {
				return false;
			}
			// A concurrent Windows reader or writer may briefly prevent replacement.
			for ($delay = 1000; !@rename($tmp, $filename); $delay *= 2) {
				if (PHP_OS_FAMILY !== 'Windows' || $delay > 32000 || !function_exists('usleep')) {
					return false;
				}
				usleep($delay);
			}
			$staged = false;
			if (function_exists('chmod')) {
				@chmod($filename, FILE_PERMISSIONS);
			}
			clearstatcache(true, $filename);
			self::$cache = array();
			return true;
		} finally {
			if ($staged) {
				@unlink($tmp);
			}
			if (is_resource($lock)) {
				fclose($lock);
			}
		}
	}

}
?>
