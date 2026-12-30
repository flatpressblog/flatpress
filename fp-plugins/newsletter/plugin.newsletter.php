<?php
/**
 * Plugin Name: Newsletter
 * Version: 1.7.6
 * Plugin URI: https://flatpress.org
 * Author: FlatPress
 * Author URI: https://flatpress.org
 * Description: Offers a newsletter subscription widget, stores email addresses in compliance with GDPR and sends the newsletter monthly. <a href="./fp-plugins/newsletter/doc_newsletter.txt" title="Instructions" target="_blank">[Instructions]</a>
 */

// Preventing direct access
defined('FP_CONTENT') or exit;

global $fp_config;

// Constants
if (!defined('PLUGIN_NEWSLETTER_DIR')) {
	define('PLUGIN_NEWSLETTER_DIR', FP_CONTENT . 'plugin_newsletter/');
}
if (!defined('PLUGIN_NEWSLETTER_KEY')) {
	define('PLUGIN_NEWSLETTER_KEY', $fp_config ['general'] ['blogid']);
}

if (!defined('NEWSLETTER_BLOCKLIST_URL')) {
	/**
	 * Remote source of the blocklist
	 * Contains a list of disposable and temporary email address domains to register dummy users or to prevent spam/abuse.
	 * https://github.com/disposable-email-domains/disposable-email-domains/blob/main/LICENSE.txt
	 *
	 * CC0 1.0 Universal (CC0 1.0)
	 * Public Domain Dedication
	 * No Copyright
	 */
	define('NEWSLETTER_BLOCKLIST_URL', 'https://raw.githubusercontent.com/disposable-email-domains/disposable-email-domains/refs/heads/main/disposable_email_blocklist.conf');
}

if (!defined('FP_NEWSLETTER_DEFAULT_OPTIONS')) {
	// Number of subscribers sent per day
	define('FP_NEWSLETTER_DEFAULT_OPTIONS', ['batch_size' => 30]);

	/**
	 * Loads the saved newsletter options or uses the defaults.
	 *
	 * @return array ['batch_size' => int]
	 */
	function plugin_newsletter_get_options() {
		global $fp_config;
		$cfg = $fp_config ['plugins'] ['newsletter'] ?? [];
		// Cast all values as int
		return array_merge(FP_NEWSLETTER_DEFAULT_OPTIONS, array_map('intval', $cfg));
	}
}

// Stack size from configuration or default
$newsletter_opts = plugin_newsletter_get_options();
if (!defined('PLUGIN_NEWSLETTER_BATCH_SIZE')) {
	define('PLUGIN_NEWSLETTER_BATCH_SIZE', (int)$newsletter_opts ['batch_size']);
}

function plugin_newsletter_setup() {
	return function_exists('plugin_lastentries_widget') ? 1 : -2;
}

/**
 * Ensures that the newsletter storage directory exists before state files are
 * touched by request handlers or maintenance tasks.
 */
function plugin_newsletter_ensure_storage_dir(): bool {
	if (is_dir(PLUGIN_NEWSLETTER_DIR)) {
		return true;
	}

	return @mkdir(PLUGIN_NEWSLETTER_DIR, DIR_PERMISSIONS, true);
}

/**
 * Checks the admin CSRF token without mutating newsletter state.
 */
function plugin_newsletter_admin_csrf_is_valid(): bool {
	$expected = $_SESSION ['newsletter_admin_csrf_token'] ?? null;
	$actual = $_POST ['csrf_token'] ?? null;

	return is_string($expected) && $expected !== '' && is_string($actual) && hash_equals($expected, $actual);
}

/**
 * Prepares a manual dispatch after CSRF validation has succeeded.
 *
 * @return bool true when a manual dispatch may start, false when another batch is running
 */
function plugin_newsletter_prepare_manual_dispatch(string $offsetFile, string $subFile, string $manualFlagFile): bool {
	$offsetLines = plugin_newsletter_read_lines($offsetFile);
	$offset = (int) trim($offsetLines [0] ?? '0');

	$subs = plugin_newsletter_read_lines($subFile);
	$total = count($subs);

	if ($offset > 0 && $offset < $total) {
		return false;
	}

	if (!file_exists($manualFlagFile)) {
		return file_put_contents($manualFlagFile, 'manual', LOCK_EX) !== false;
	}

	return true;
}

// Copy bundled static pages (only once) into content/static/
$staticLang = isset($fp_config ['locale'] ['lang']) ? $fp_config ['locale'] ['lang'] : 'en-us';
if ($staticLang) {
	// Where the plugin’s lang files live
	$srcDir  = dirname(__FILE__) . '/static/' . $staticLang . '/';
	// Where your site expects its static pages
	$destDir = FP_CONTENT . 'content/static/';

	if (is_dir($srcDir)) {
		// Only copy if not already present
		foreach (array('throttle-limit.txt', 'check-your-email.txt', 'invalid-email.txt', 'invalid-token.txt', 'subscription-confirmed.txt', 'unsubscribe-success.txt', 'legal-notice.txt', 'privacy-policy.txt') as $file) {
			$src = $srcDir . $file;
			$dest = $destDir . $file;
			if (file_exists($src) && !file_exists($dest)) {
				$tmp = $dest . '.tmp';
				@copy($src, $tmp);
				if (function_exists('chmod')) {
					@chmod($tmp, FILE_PERMISSIONS);
				}
				@rename($tmp, $dest);
			}
		}
	}
}

/**
 * Performs an atomic read/write operation.
 * Locks the file exclusively, reads all lines, passes them to
 * $callback, and writes the result back.
 *
 * @param string $file Path to the file
 * @param callable $callback Function(array $lines): array $newLines
 * @return bool true on success, false on failure
 */
function plugin_newsletter_rmw_file(string $file, callable $callback): bool {
	$dir = dirname($file);
	if ($dir && !is_dir($dir)) {
		$mode = DIR_PERMISSIONS;
		@mkdir($dir, $mode, true);
	}

	$fp = @fopen($file, 'c+');
	if (!$fp || !flock($fp, LOCK_EX)) {
		if ($fp) {
			fclose($fp);
		}
		return false;
	}

	// Determine file size
	$stat = fstat($fp);
	$content = stream_get_contents($fp);
	if ($stat === false || $content === false || strlen($content) !== $stat ['size']) {
		fclose($fp);
		return false;
	}
	// Split into lines and remove empty ones
	$lines = $content === '' ? [] : array_filter(explode("\n", str_replace(["\r\n","\r"], "\n", rtrim($content, "\r\n"))), function ($line) {
		return $line !== '';
	});

	$newLines = $callback($lines);
	$ok = true;
	// Never rewrite the file on a rejected token or another no-op.
	if ($newLines !== $lines) {
		$output = implode(PHP_EOL, $newLines) . (count($newLines) ? PHP_EOL : '');
		$ok = rewind($fp) && fwrite($fp, $output) === strlen($output)
			&& ftruncate($fp, strlen($output)) && fflush($fp);
	}
	flock($fp, LOCK_UN);
	fclose($fp);
	return $ok;
}

/**
 * Read atomically: Shared lock, then return rows.
 *
 * @param string $file
 * @return string[] Array of lines or [] in case of error/not available
 */
function plugin_newsletter_read_lines(string $file): array {
	if (!file_exists($file)) {
		return [];
	}
	$fp = @fopen($file, 'r');
	if (!$fp || !flock($fp, LOCK_SH)) {
		if ($fp) {
			fclose($fp);
		}
		return [];
	}
	$stat = fstat($fp);
	$size = $stat ['size'] ?? 0;
	$content = $size > 0 ? fread($fp, $size) : '';
	flock($fp, LOCK_UN);
	fclose($fp);
	if ($content === '') {
		return [];
	}
	// Normalize to “\n” and split
	$normalized = str_replace(["\r\n", "\r"], "\n", rtrim($content, "\r\n"));
	return array_filter(explode("\n", $normalized), function ($line) {
		return $line !== '';
	});
}

/**
 * Fetch a URL with broad hosting compatibility.
 * Prefers cURL (works even if allow_url_fopen is off), then falls back to streams.
 *
 * @param string      $url
 * @param int|null    $httpCode Filled with the HTTP status code when available
 * @param string|null $error    Filled with a short error description when available
 * @return string|null Response body on success, null on failure
 */
function plugin_newsletter_http_get(string $url, ?int &$httpCode = null, ?string &$error = null): ?string {
	$httpCode = null;
	$error = null;

	// Prefer cURL if available
	if (function_exists('curl_init')) {
		$ch = curl_init($url);
		if ($ch !== false) {
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_MAXREDIRS => 5,
				CURLOPT_CONNECTTIMEOUT => 5,
				CURLOPT_TIMEOUT => 10,
				CURLOPT_USERAGENT => 'FlatPress Newsletter Plugin',
				CURLOPT_HTTPHEADER => [
					'Accept: text/plain, */*;q=0.8'
				],
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
			]);

			$data = curl_exec($ch);
			$errno = curl_errno($ch);
			$errstr = curl_error($ch);
			// @phpstan-ignore argument.type (PHPStan 2.2.10 reports the PHP 7.x cURL resource arm as incompatible in ranged phpVersion analysis)
			$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			if (!is_php85_plus()) {
				curl_close($ch);
			}

			if ($errno === 0 && is_string($data) && $data !== '') {
				$httpCode = $code;
				if ($code >= 200 && $code < 300) {
					return $data;
				}
				$error = 'HTTP ' . $code;
				return null;
			}

			$httpCode = $code ?: null;
			$error = $errno ? ('cURL error ' . $errno . ': ' . $errstr) : ('HTTP ' . $code);
			// continue to stream fallback
		}
	}

	// Fallback: streams (requires allow_url_fopen)
	if (ini_get('allow_url_fopen')) {
		$context = stream_context_create([
			'http' => [
				'method' => 'GET',
				'timeout' => 10,
				'follow_location' => 1,
				'max_redirects' => 5,
				'header' => "User-Agent: FlatPress Newsletter Plugin\r\nAccept: text/plain, */*;q=0.8\r\n",
			],
			'ssl' => [
				'verify_peer' => true,
				'verify_peer_name' => true,
			],
		]);

		/** @var array<int, string> $http_response_header */
		$http_response_header = [];

		$data = @file_get_contents($url, false, $context);

		// Determine final HTTP code (after redirects, if any)
		/** @var array<int, string> $headers */
		$headers = $http_response_header;
		foreach ($headers as $h) {
			if (preg_match('#^HTTP/[\d.]+\s+(\d{3})#', $h, $m)) {
				$httpCode = (int) $m[1];
			}
		}

		if ($data !== false && $data !== '') {
			if ($httpCode === null || ($httpCode >= 200 && $httpCode < 300)) {
				return $data;
			}
			$error = 'HTTP ' . $httpCode;
			return null;
		}

		$error = $httpCode !== null ? ('HTTP ' . $httpCode) : 'stream error';
		return null;
	}

	$error = 'allow_url_fopen disabled and cURL not available';
	return null;
}

/**
 * Initializes directory, processes forms and checks dispatch date
 */
function plugin_newsletter_init() {
	plugin_newsletter_ensure_storage_dir();

	$sub_file = PLUGIN_NEWSLETTER_DIR . 'subscribers.txt';
	$date_file = PLUGIN_NEWSLETTER_DIR . 'next-send-date.txt';
	$pending_file = PLUGIN_NEWSLETTER_DIR . 'pending.txt';
	$offset_file = PLUGIN_NEWSLETTER_DIR . 'batch-offset.txt';
	$manual_flag_file = PLUGIN_NEWSLETTER_DIR . 'manual-flag.txt';

	// Honeypot throttle: cleanup expired blocks at most once per 24 h
	$blocked_file = PLUGIN_NEWSLETTER_DIR . 'blocked-ips.txt';
	$last_clean_file = PLUGIN_NEWSLETTER_DIR . 'blocked-ips-last-clean.txt';

	// Only retains IPs < 24 hours
	if (!file_exists($last_clean_file) || filemtime($last_clean_file) < time() - 24 * 3600) {
		plugin_newsletter_rmw_file($blocked_file, function(array $lines): array {
			$filtered = [];
			foreach ($lines as $line) {
				// Extract timestamp only
				list(, $ts) = explode('|', $line, 2);
				if (time() - (int)$ts < 24 * 3600) {
					$filtered [] = $line;
				}
			}
			return $filtered;
		});
		touch($last_clean_file);
	}

	// Daily cleanup for pending
	$expiry = 24 * 3600; // 24 hours
	$lines = plugin_newsletter_read_lines($pending_file);
	$now = time();
	// Only keeps entries < $expiry
	plugin_newsletter_rmw_file($pending_file, function(array $lines) use ($expiry, $now): array {
		$filtered = [];
		foreach ($lines as $line) {
			[,, $ts] = explode('|', $line, 3);
			if ($now - (int)$ts < $expiry) {
				$filtered [] = $line;
			}
		}
		return $filtered;
	});

	// Admin: Delete a subscriber via POST, CSRF-protected
	if ($_SERVER ['REQUEST_METHOD'] === 'POST' && isset($_POST ['newsletter_delete'])) {
		// Check CSRF token
		if (!user_loggedin() || !plugin_newsletter_admin_csrf_is_valid() || !is_string($_POST ['newsletter_delete'])) {
			header('HTTP/1.1 400 Bad Request');
			exit('Invalid CSRF token');
		}
		plugin_newsletter_handle_admin_delete($_POST ['newsletter_delete']);
		exit;
	}

	// Admin: Sends the newsletter immediately to now subscribers
	if ($_SERVER ['REQUEST_METHOD'] === 'POST' && isset($_POST ['newsletter_send_now'])) {

		// Check CSRF token before any newsletter state file is changed.
		if (!user_loggedin() || !plugin_newsletter_admin_csrf_is_valid()) {
			header('HTTP/1.1 400 Bad Request');
			exit('Invalid CSRF token');
		}

		if (plugin_newsletter_unsubscribe_key() === null) {
			http_response_code(500);
			exit('Cannot sign newsletter unsubscribe links.');
		}

		// No manual dispatch during a running batch and create the manual flag
		// only after the CSRF token was accepted.
		if (!plugin_newsletter_prepare_manual_dispatch($offset_file, $sub_file, $manual_flag_file)) {
			header('Location: ' . $_SERVER ['REQUEST_URI']);
			exit;
		}

		// Send and then redirect back with a success flag
		plugin_newsletter_send_now($sub_file);
		$redirect = isset($_SERVER ['HTTP_REFERER']) ? $_SERVER ['HTTP_REFERER'] : $_SERVER ['REQUEST_URI'];
		$separator = (strpos($redirect, '?') !== false) ? '&' : '?';
		header('Location: ' . $redirect . $separator . 'success=1');
		exit;
	}

	// Double opt-in: confirmation via link
	if (($_GET ['newsletter_action'] ?? '') === 'confirm' && isset($_GET ['email'], $_GET ['token'])) {
		plugin_newsletter_handle_confirm();
	}

	if ($_SERVER ['REQUEST_METHOD'] === 'POST' && isset($_POST ['newsletter_submit'])) {
		plugin_newsletter_handle_subscribe();
	}

	plugin_newsletter_check_and_send($date_file, $sub_file);
}

// Handle unsubscribe before unrelated maintenance or dispatch can change the list.
if (($_GET ['newsletter_action'] ?? '') === 'unsubscribe') {
	plugin_newsletter_handle_unsubscribe();
}

// Keep disposable-domain protection available before request handlers process subscriptions.
plugin_newsletter_maybe_update_blocklist(true);

// Initialization on every page request
plugin_newsletter_init();

/**
 * Processes the confirmation link (double opt-in).
 */
function plugin_newsletter_handle_confirm() {

	$email = trim((string)($_GET ['email'] ?? ''));
	$token = (string)($_GET ['token'] ?? '');
	if (plugin_newsletter_prepare_email_for_validation($email) === null || $token === '') {
		header('Location: ' . BLOG_BASEURL . '?page=invalid-token');
		exit;
	}

	$confirmed = plugin_newsletter_confirm_pending_token(
		PLUGIN_NEWSLETTER_DIR . 'pending.txt',
		PLUGIN_NEWSLETTER_DIR . 'subscribers.txt',
		$email,
		$token
	);

	// Forwarding depending on the result
	if ($confirmed) {
		header('Location: ' . BLOG_BASEURL . '?page=subscription-confirmed');
	} else {
		header('Location: ' . BLOG_BASEURL . '?page=invalid-token');
	}
	exit;
}

/**
 * Newsletter-Widget
 */
function plugin_newsletter_widget(){
	// Honeypot: Hiding the widget for blocked IPs
	$blocked_file = PLUGIN_NEWSLETTER_DIR . 'blocked-ips.txt';
	$ip = plugin_newsletter_get_client_ip();
	foreach (plugin_newsletter_read_lines($blocked_file) as $line) {
		list($blocked_ip, $ts) = explode('|', $line);
		if ($blocked_ip === $ip && time() - (int)$ts < 24 * 3600) {
			return ['subject' => '', 'content' => ''];
		}
	}

	// Keep open forms valid when the privacy page renders another widget.
	// The first submission consumes the token. Never share it with the admin form.
	$token = $_SESSION ['newsletter_widget_csrf_token'] ?? null;
	if (!is_string($token) || $token === '') {
		$token = bin2hex(random_bytes(32));
		$_SESSION ['newsletter_widget_csrf_token'] = $token;
	}

	// Dynamic honeypot field name to evade simple bots
	$hp_field = 'name_' . substr(hash('sha256', session_id()), 0, 8);
	$_SESSION ['newsletter_hp_field'] = $hp_field;

	$lang = lang_load('plugin:newsletter');
	$html = '<form method="post" action="' . htmlspecialchars(BLOG_BASEURL, ENT_QUOTES) . '">' . //
		'<input type="hidden" name="newsletter_widget_csrf_token" value="' . $token . '"><ul>' . //
		// Honeypot field, hidden from real users
		'<li style="display: none; visibility: hidden; height:0; overflow: hidden;"><input type="text" name="' . $hp_field . '" value="" autocomplete="off" tabindex="-1"></li>' . //
		'<li><input type="email" name="newsletter_email" placeholder="' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['input_email_placeholder'], ENT_QUOTES).'" required></li>' . //
		'<li><label><input type="checkbox" name="newsletter_privacy" required> <a href="' . htmlspecialchars(BLOG_BASEURL.'?page=privacy-policy', ENT_QUOTES).'" target="_blank" rel="noopener">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['accept_privacy_policy'], ENT_QUOTES) . '</a></label></li>' . //
		'<li><input type="submit" name="newsletter_submit" style="cursor: pointer;" value="' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['button'], ENT_QUOTES) . '"></li>' . //
		'</ul>' . //
		'</form>';
	return ['subject' => $lang ['plugin'] ['newsletter'] ['subject'], 'content' => $html];
}

register_widget('newsletter', 'Newsletter', 'plugin_newsletter_widget');

/**
 * Selects encryption method (OpenSSL or Sodium)
 */
function plugin_newsletter_get_crypto() {
	if (function_exists('openssl_encrypt') && function_exists('openssl_decrypt')) {
		$method = 'openssl';
	} elseif (function_exists('sodium_crypto_secretbox')) {
		$method = 'sodium';
	} else {
		throw new Exception('[Newsletter-plugin] No supported encryption library available.');
	}
	$key = PLUGIN_NEWSLETTER_KEY;
	if ($method === 'sodium') {
		$key = hash('sha256', $key, true);
	}
	return ['method' => $method, 'key' => $key];
}

/**
 * Encrypted e-mail address
 */
function plugin_newsletter_encrypt($plaintext) {
	$crypto = plugin_newsletter_get_crypto();
	if ($crypto ['method'] === 'openssl') {
		$iv_len = openssl_cipher_iv_length('AES-256-CBC');
		$iv = openssl_random_pseudo_bytes($iv_len);
		$cipher = openssl_encrypt($plaintext, 'AES-256-CBC', $crypto ['key'], OPENSSL_RAW_DATA, $iv);
		return base64_encode($iv . $cipher);
	} else {
		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$cipher = sodium_crypto_secretbox($plaintext, $nonce, $crypto ['key']);
		return base64_encode($nonce . $cipher);
	}
}

/**
 * Decrypted e-mail address
 */
function plugin_newsletter_decrypt($data) {
	$crypto = plugin_newsletter_get_crypto();
	$bin = base64_decode($data);
	if ($crypto ['method'] === 'openssl') {
		$iv_len = openssl_cipher_iv_length('AES-256-CBC');
		$iv = substr($bin, 0, $iv_len);
		$cipher = substr($bin, $iv_len);
		return openssl_decrypt($cipher, 'AES-256-CBC', $crypto ['key'], OPENSSL_RAW_DATA, $iv);
	} else {
		$nonce = substr($bin, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$cipher = substr($bin, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$plain = sodium_crypto_secretbox_open($cipher, $nonce, $crypto ['key']);
		return $plain === false ? null : $plain;
	}
}

/**
 * Builds a stable comparison key for stored e-mail addresses.
 *
 * The local part is kept unchanged because it can be case-sensitive according
 * to mail standards. The domain part is normalized to lower-case ASCII so that
 * different domain casing or Unicode/IDN notation does not create duplicate
 * pending or subscriber entries.
 *
 * @param string $email Plain e-mail address
 * @return string Normalized comparison key
 */
function plugin_newsletter_email_compare_key(string $email): string {
	$email = trim($email);
	$pos = strrpos($email, '@');
	if ($pos === false) {
		return $email;
	}

	$local = substr($email, 0, $pos);
	$domain = substr($email, $pos + 1);
	$asciiDomain = plugin_newsletter_normalize_domain($domain);

	return $local . '@' . ($asciiDomain ?? strtolower($domain));
}

/**
 * Normalizes a domain name to lower-case ASCII for DNS, cache and comparison use.
 *
 * If ext/intl is available, IDN domains are converted to Punycode using UTS #46
 * when supported by the PHP build. Without ext/intl, non-ASCII domains are
 * rejected because PHP DNS functions cannot query them portably.
 *
 * @param string $domain Domain part without local part
 * @return string|null Lower-case ASCII domain or null when unsupported/invalid
 */
function plugin_newsletter_normalize_domain(string $domain): ?string {
	$domain = trim($domain);
	$domain = rtrim($domain, '.');
	if ($domain === '') {
		return null;
	}

	if (preg_match('//u', $domain) !== 1) {
		return null;
	}

	if (preg_match('/[\x00-\x20\x7F]|\p{Z}/u', $domain) === 1) {
		return null;
	}

	if (function_exists('idn_to_ascii')) {
		$flags = defined('IDNA_DEFAULT') ? IDNA_DEFAULT : 0;
		$variant = defined('INTL_IDNA_VARIANT_UTS46') ? INTL_IDNA_VARIANT_UTS46 : 0;
		$asciiDomain = idn_to_ascii($domain, $flags, $variant);
		if (!is_string($asciiDomain) || $asciiDomain === '') {
			return null;
		}
		$domain = $asciiDomain;
	} elseif (preg_match('/[^\x00-\x7F]/', $domain) === 1) {
		return null;
	}

	$domain = strtolower($domain);
	if (strlen($domain) > 253) {
		return null;
	}

	$labels = explode('.', $domain);
	if (count($labels) < 2) {
		return null;
	}

	foreach ($labels as $label) {
		$length = strlen($label);
		if ($length < 1 || $length > 63) {
			return null;
		}
		if (!preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label)) {
			return null;
		}
	}

	return $domain;
}

/**
 * Extracts and normalizes the domain part from an e-mail address.
 *
 * @param string|null $email Plain e-mail address
 * @return string|null Lower-case ASCII domain or null when unavailable/invalid
 */
function plugin_newsletter_get_email_domain($email): ?string {
	if (!is_string($email)) {
		return null;
	}

	$email = trim($email);
	$pos = strrpos($email, '@');
	if ($pos === false || $pos === 0 || $pos === strlen($email) - 1) {
		return null;
	}

	return plugin_newsletter_normalize_domain(substr($email, $pos + 1));
}

/**
 * Decrypts the e-mail part of a subscriber row.
 *
 * Subscriber rows are stored as encryptedEmail|UnixTimestamp. Older code paths
 * sometimes passed the whole row to the decryptor, which made domain extraction
 * fail for DNS-cache cleanup. This helper always extracts the first column.
 *
 * @param string $line Raw row from subscribers.txt
 * @return string|null Plain e-mail address or null when the row cannot be read
 */
function plugin_newsletter_decrypt_subscriber_email(string $line): ?string {
	$parts = explode('|', $line, 2);
	$encrypted = trim($parts[0] ?? '');
	if ($encrypted === '') {
		return null;
	}

	// A truncated legacy row must not abort removal of a different subscriber.
	$raw = base64_decode($encrypted, true);
	if ($raw === false || strlen($raw) < 32) {
		return null;
	}
	$email = plugin_newsletter_decrypt($encrypted);
	return is_string($email) && $email !== '' ? $email : null;
}

/**
 * Parses an address for syntax validation and returns the normalized DNS form.
 *
 * The primary ASCII path still uses FILTER_VALIDATE_EMAIL. When the local part
 * contains UTF-8 characters, PHP's filter_var() commonly rejects it even though
 * SMTPUTF8/EAI addresses can be valid. In that case this function falls back to
 * a conservative UTF-8 dot-atom validation and keeps DNS lookups on the
 * normalized ASCII domain.
 *
 * @param string $email Plain e-mail address
 * @return array{email:string,local:string,domain:string,is_eai:bool}|null
 */
function plugin_newsletter_prepare_email_for_validation(string $email): ?array {
	$email = trim($email);
	if ($email === '' || preg_match('//u', $email) !== 1) {
		return null;
	}

	if (preg_match('/[\x00-\x20\x7F]|\p{Z}/u', $email) === 1) {
		return null;
	}

	$firstAt = strpos($email, '@');
	$lastAt = strrpos($email, '@');
	if ($firstAt === false || $firstAt !== $lastAt || $firstAt === 0 || $firstAt === strlen($email) - 1) {
		return null;
	}

	$local = substr($email, 0, $firstAt);
	$domain = substr($email, $firstAt + 1);
	$asciiDomain = plugin_newsletter_normalize_domain($domain);
	if ($asciiDomain === null) {
		return null;
	}

	$normalizedEmail = $local . '@' . $asciiDomain;
	if (strlen($local) > 64 || strlen($normalizedEmail) > 254) {
		return null;
	}

	if ($local[0] === '.' || substr($local, -1) === '.' || strpos($local, '..') !== false) {
		return null;
	}

	$isAsciiLocal = preg_match('/^[\x00-\x7F]+$/', $local) === 1;
	$asciiLocalRegex = '/^[A-Za-z0-9.!#$%&\'*+\/=?^_`{|}~-]+$/';
	$eaiLocalRegex = '/^[\p{L}\p{N}\p{M}.!#$%&\'*+\/=?^_`{|}~\-]+$/u';

	if ($isAsciiLocal) {
		if (!preg_match($asciiLocalRegex, $local)) {
			return null;
		}
		if (!filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
			return null;
		}
	} else {
		if (!preg_match($eaiLocalRegex, $local)) {
			return null;
		}
	}

	return [
		'email' => $normalizedEmail,
		'local' => $local,
		'domain' => $asciiDomain,
		'is_eai' => !$isAsciiLocal,
	];
}

/**
 * Compares two plain e-mail addresses using the newsletter storage semantics.
 *
 * @param string|null $storedEmail Decrypted address from a storage file
 * @param string      $email       Address from the current request
 * @return bool true when both addresses identify the same mailbox entry
 */
function plugin_newsletter_email_matches($storedEmail, string $email): bool {
	if (!is_string($storedEmail) || $storedEmail === '') {
		return false;
	}

	return plugin_newsletter_email_compare_key($storedEmail) === plugin_newsletter_email_compare_key($email);
}

/**
 * Checks whether an address is already present in subscribers.txt.
 *
 * @param string $subFile Path to subscribers.txt
 * @param string $email   Plain e-mail address
 * @return bool true if the address is already confirmed
 */
function plugin_newsletter_subscriber_exists(string $subFile, string $email): bool {
	foreach (plugin_newsletter_read_lines($subFile) as $line) {
		if (plugin_newsletter_email_matches(plugin_newsletter_decrypt_subscriber_email($line), $email)) {
			return true;
		}
	}

	return false;
}

/**
 * Adds a confirmed subscriber exactly once and removes duplicate rows for the
 * same e-mail address while preserving the first existing row.
 *
 * @param string $subFile        Path to subscribers.txt
 * @param string $encryptedEmail Encrypted address from pending.txt
 * @param string $timestamp      Subscription timestamp to persist
 * @param string $email          Plain e-mail address for duplicate detection
 * @return bool true when a new subscriber row was appended
 */
function plugin_newsletter_add_subscriber_once(string $subFile, string $encryptedEmail, string $timestamp, string $email): bool {
	$added = false;

	plugin_newsletter_rmw_file($subFile, function(array $lines) use ($encryptedEmail, $timestamp, $email, &$added): array {
		$result = [];
		$exists = false;

		foreach ($lines as $line) {
			if (plugin_newsletter_email_matches(plugin_newsletter_decrypt_subscriber_email($line), $email)) {
				if (!$exists) {
					$result [] = $line;
					$exists = true;
				}
				continue;
			}

			$result [] = $line;
		}

		if (!$exists) {
			$result [] = $encryptedEmail . '|' . $timestamp;
			$added = true;
		}

		return $result;
	});

	return $added;
}

/**
 * Stores a pending confirmation token and replaces older pending tokens for the
 * same address. This keeps exactly one active confirmation link per e-mail.
 *
 * @param string $pendingFile    Path to pending.txt
 * @param string $encryptedEmail Encrypted address to store
 * @param string $token          Confirmation token
 * @param int    $timestamp      Creation timestamp
 * @param string $email          Plain e-mail address for duplicate detection
 * @return bool true when the file update succeeded
 */
function plugin_newsletter_store_pending_token_once(string $pendingFile, string $encryptedEmail, string $token, int $timestamp, string $email): bool {
	$expiry = 24 * 3600;

	return plugin_newsletter_rmw_file($pendingFile, function(array $lines) use ($encryptedEmail, $token, $timestamp, $email, $expiry): array {
		$filtered = [];

		foreach ($lines as $line) {
			$parts = explode('|', $line, 3);
			if (count($parts) < 3) {
				continue;
			}

			list($storedData, , $storedTimestamp) = $parts;
			if ($timestamp - (int)$storedTimestamp > $expiry) {
				continue;
			}

			if (plugin_newsletter_email_matches(plugin_newsletter_decrypt($storedData), $email)) {
				continue;
			}

			$filtered [] = $line;
		}

		$filtered [] = $encryptedEmail . '|' . $token . '|' . $timestamp;
		return $filtered;
	});
}

/**
 * Confirms one pending token, transfers the address to subscribers.txt at most
 * once, and removes every pending token for the confirmed address.
 *
 * @param string $pendingFile Path to pending.txt
 * @param string $subFile     Path to subscribers.txt
 * @param string $email       Plain e-mail address from the confirmation link
 * @param string $token       Token from the confirmation link
 * @return bool true when the token matched a non-expired pending entry
 */
function plugin_newsletter_confirm_pending_token(string $pendingFile, string $subFile, string $email, string $token): bool {
	if (!file_exists($pendingFile)) {
		return false;
	}

	$confirmed = false;
	$now = time();
	$expiry = 24 * 3600; // 24 hours in seconds

	plugin_newsletter_rmw_file($pendingFile, function(array $lines) use ($email, $token, $now, $expiry, $subFile, &$confirmed): array {
		$entries = [];
		$matchedEntry = null;

		foreach ($lines as $line) {
			$parts = explode('|', $line, 3);
			if (count($parts) < 3) {
				continue;
			}

			list($encEmail, $tokenLine, $timestamp) = $parts;

			// Expired: remove from pending.
			if ($now - (int)$timestamp > $expiry) {
				continue;
			}

			$decEmail = plugin_newsletter_decrypt($encEmail);
			$entry = [
				'line' => $line,
				'enc_email' => $encEmail,
				'token' => $tokenLine,
				'timestamp' => $timestamp,
				'email' => $decEmail,
			];

			if ($matchedEntry === null && plugin_newsletter_email_matches($decEmail, $email) && hash_equals($tokenLine, $token)) {
				$matchedEntry = $entry;
			}

			$entries [] = $entry;
		}

		if ($matchedEntry !== null) {
			plugin_newsletter_add_subscriber_once($subFile, $matchedEntry ['enc_email'], $matchedEntry ['timestamp'], $email);
			$confirmed = true;
		}

		$remaining = [];
		foreach ($entries as $entry) {
			// Once a confirmation succeeded, invalidate all other pending tokens for
			// the same address so older links cannot create duplicate subscribers.
			if ($confirmed && plugin_newsletter_email_matches($entry ['email'], $email)) {
				continue;
			}

			$remaining [] = $entry ['line'];
		}

		return $remaining;
	});

	return $confirmed;
}

/**
 * Removes DNS-cache entries whose domains no longer belong to subscribers.
 *
 * @param string $cacheFile  Path to newsletter-dns-cache.txt
 * @param string $markerFile Path to dns-cleanup-marker.txt
 * @param string $subFile    Path to subscribers.txt
 * @param int    $now        Current Unix timestamp
 * @return void
 */
function plugin_newsletter_cleanup_dns_cache(string $cacheFile, string $markerFile, string $subFile, int $now): void {
	$linesCache = plugin_newsletter_read_lines($cacheFile);
	$cacheTmp = [];
	foreach ($linesCache as $lineCache) {
		list($d, $st, $exp) = explode('|', $lineCache, 3) + [null, null, null];
		$cacheDomain = is_string($d) ? plugin_newsletter_normalize_domain($d) : null;
		if ($cacheDomain === null || !in_array($st, ['valid', 'invalid'], true)) {
			continue;
		}
		$cacheTmp [$cacheDomain] = ['status' => $st, 'expires' => (int)$exp];
	}

	$subsLines = plugin_newsletter_read_lines($subFile);
	$subDomains = [];
	foreach ($subsLines as $subscriberLine) {
		$emailDec = plugin_newsletter_decrypt_subscriber_email($subscriberLine);
		$dSub = plugin_newsletter_get_email_domain($emailDec);
		if ($dSub !== null) {
			$subDomains [$dSub] = true;
		}
	}

	foreach ($cacheTmp as $dTmp => $infoTmp) {
		if (!isset($subDomains [$dTmp])) {
			unset($cacheTmp [$dTmp]);
		}
	}

	if ($fpCh = @fopen($cacheFile, 'w')) {
		flock($fpCh, LOCK_EX);
		foreach ($cacheTmp as $dCh => $infoCh) {
			fwrite($fpCh, $dCh . '|' . $infoCh ['status'] . '|' . $infoCh ['expires'] . PHP_EOL);
		}
		flock($fpCh, LOCK_UN);
		fclose($fpCh);
	}

	file_put_contents($markerFile, (string)$now, LOCK_EX);
}

/**
 * Determines the real client IP for rate limiting and Honeypot check
 */
function plugin_newsletter_get_client_ip(): string {
	$ipSources = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP'];
	foreach ($ipSources as $hdr) {
		if (!empty($_SERVER [$hdr])) {
			// X-Forwarded-For can be a list: take the first entry
			$ip = $hdr === 'HTTP_X_FORWARDED_FOR' ? explode(',', $_SERVER [$hdr])[0] : $_SERVER [$hdr];
			$ip = trim($ip);
			if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
				return $ip;
			}
		}
	}
	// Fallback to remote addr (local, proxy or similar)
	return $_SERVER ['REMOTE_ADDR'] ?? '';
}

/**
 * Validates an email address for newsletter subscription.
 */
function plugin_newsletter_is_valid_email(string $email): bool {
	$prepared = plugin_newsletter_prepare_email_for_validation($email);
	if ($prepared === null) {
		return false;
	}

	$email = $prepared ['email'];
	$domain = $prepared ['domain'];
	$logFile = PLUGIN_NEWSLETTER_DIR . 'failed-emails.txt';

	// Prepare cache file, cleanup marker and current time
	$cacheFile = CACHE_DIR . 'newsletter-dns-cache.txt';
	$markerFile = PLUGIN_NEWSLETTER_DIR . 'dns-cleanup-marker.txt';
	$now = time();

	// Last cleanup timestamp (0 if never)
	$markerLines = plugin_newsletter_read_lines($markerFile);
	$lastRun = (int) ($markerLines [0] ?? '0');

	// Monthly cleaning of the DNS-cache: once after the 28th, not more than once a month
	if (date('j', $now) >= 28 && date('Ym', $lastRun) !== date('Ym', $now)) {
		plugin_newsletter_cleanup_dns_cache($cacheFile, $markerFile, PLUGIN_NEWSLETTER_DIR . 'subscribers.txt', $now);
	}

	// Load existing cache
	$cache = [];
	foreach (plugin_newsletter_read_lines($cacheFile) as $lineCache) {
		list($d, $st, $exp) = explode('|', $lineCache, 3) + [null, null, null];
		$cacheDomain = is_string($d) ? plugin_newsletter_normalize_domain($d) : null;
		if ($cacheDomain === null || !in_array($st, ['valid', 'invalid'], true)) {
			continue;
		}
		$cache [$cacheDomain] = ['status' => $st, 'expires' => (int)$exp];
	}

	// Check cached entry
	$fromCache = false;
	if (isset($cache [$domain]) && $cache [$domain] ['expires'] > $now) {
		if ($cache [$domain] ['status'] === 'valid') {
			$mailHosts = [$domain];
			$fromCache = true;
		} else {
			// Negative cache: domain known invalid
			return false;
		}
	}

	if (!$fromCache) {
		$mailHosts = [];
		$weights = [];

		$hasDnsLookup = function_exists('getmxrr') || function_exists('dns_get_record') || function_exists('checkdnsrr');
		if (!$hasDnsLookup) {
			// Restricted hosts may disable DNS functions. Accept syntactically valid
			// addresses instead of rejecting legitimate subscribers.
			return true;
		}

		// MX records via getmxrr()
		if (function_exists('getmxrr') && @getmxrr($domain, $mailHosts, $weights)) {
			array_multisort($weights, $mailHosts);
		} else {
			// Fallback: dns_get_record(), distinction DNS error vs. no record
			$mxRecords = function_exists('dns_get_record') ? @dns_get_record($domain, DNS_MX) : false;
			if ($mxRecords === false) {
				// Temporary DNS error, unavailable DNS API, SERVFAIL or timeout:
				// valid for the time being, without logging.
				return true;
			}
			if (!empty($mxRecords)) {
				foreach ($mxRecords as $mx) {
					if (isset($mx ['target'], $mx ['pri'])) {
						$mailHosts [] = $mx ['target'];
						$weights [] = $mx ['pri'];
					}
				}
				if (!empty($mailHosts)) {
					array_multisort($weights, $mailHosts);
				}
			// Last fallback option: A-Record or AAAA-Record
			} elseif (function_exists('checkdnsrr') && (@checkdnsrr($domain, 'A') || @checkdnsrr($domain, 'AAAA'))) {
				$mailHosts [] = $domain;
			} else {
				// No mail host found - logging with 3 error threshold in 96 days
				$now = time();
				$windowSeconds = 96 * 86400; // 96 days
				$maxFailures = 3; // Permanently invalid from the 3rd error

				// Collect old log entries in the 96-day window
				$recent = [];
				foreach (plugin_newsletter_read_lines($logFile) as $line) {
					list($enc, $ts) = explode('|', $line, 2) + [1 => 0];
					if ($now - (int)$ts < $windowSeconds) {
						$recent [] = ['enc' => $enc, 'ts' => (int)$ts];
					}
				}

				// Count DNS failures for this address
				$sameCount = 0;
				foreach ($recent as $entry) {
					if (plugin_newsletter_decrypt($entry ['enc']) === $email) {
						$sameCount++;
					}
				}

				// Error below the threshold: Add entry and leave valid
				if ($sameCount + 1 < $maxFailures) {
					$recent [] = ['enc' => plugin_newsletter_encrypt($email), 'ts' => $now];
					$lines = array_map(function($e) {
						return $e ['enc'] . '|' . $e ['ts'];
					}, $recent);
					plugin_newsletter_rmw_file($logFile, function(array $_) use ($lines): array {
						return $lines;
					});
					return true;
				}

				// After the 3rd error: permanently invalid
				return false;
			}
		}

		// Update DNS cache entry
		if (!empty($mailHosts)) {
			// Positive result: cache up to 84 days
			$ttlMax = 84 * 86400;
			$expiresDomain = $now + $ttlMax;
			$cache [$domain] = ['status' => 'valid', 'expires' => $expiresDomain];
		} else {
			// Negative result: cache for 7 days
			$expiresDomain = $now + (7 * 86400);
			$cache [$domain] = ['status' => 'invalid', 'expires' => $expiresDomain];
		}
		// Write back cache file
		if ($fpWs = @fopen($cacheFile, 'w')) {
			flock($fpWs, LOCK_EX);
			foreach ($cache as $dWs => $infoWs) {
				fwrite($fpWs, $dWs . '|' . $infoWs ['status'] . '|' . $infoWs ['expires'] . PHP_EOL);
			}
			flock($fpWs, LOCK_UN);
			fclose($fpWs);
		}

		// If successful, clean up any previously logged entries for this address
		if (!empty($mailHosts)) {
			plugin_newsletter_rmw_file($logFile, function(array $lines) use ($email): array {
				return array_filter($lines, function(string $line) use ($email): bool {
					list($enc) = explode('|', $line, 2);
					return plugin_newsletter_decrypt(trim($enc)) !== $email;
				});
			});
		}

	}
	// If at least one entry exists, the address is considered valid
	return !empty($mailHosts);
}

/**
 * Sanitizes and validates the sender e-mail used for the newsletter.
 * - Removes control characters and CRLF to prevent header/parameter injection.
 * - Extracts a plain address from "Name <email>" formats.
 * - Provides a safe fallback if the configured address is invalid.
 */
function plugin_newsletter_sanitize_from_email($from) {
	$from = (string) $from;

	// Remove CRLF and other control chars (defense-in-depth)
	$from = preg_replace('/[\x00-\x1F\x7F]+/', '', $from);
	$from = trim($from);

	// Extract address from "Name <email@domain>" if present
	if (preg_match('/<([^>]+)>/', $from, $m)) {
		$from = trim($m [1]);
	}

	if ($from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL)) {
		return $from;
	}

	// Fallback: derive a domain from blog URL / host
	$host = '';
	if (defined('BLOG_BASEURL')) {
		$host = parse_url(BLOG_BASEURL, PHP_URL_HOST);
	}
	if (!$host) {
		$host = $_SERVER ['HTTP_HOST'] ?? $_SERVER ['SERVER_NAME'] ?? '';
	}
	$host = preg_replace('/:\d+$/', '', (string) $host);
	$host = strtolower((string) $host);
	$host = preg_replace('/[^a-z0-9.\-]/', '', $host);

	// Only use a real-looking host; otherwise pick a reserved invalid TLD.
	if ($host === '' || strpos($host, '.') === false) {
		$host = 'example.invalid';
	}

	return 'noreply@' . $host;
}

/**
 * Returns the configured FlatPress character set (validated against a safe allow-list).
 *
 * @return string
 */
function plugin_newsletter_get_charset(): string {
	global $fp_config;

	$charset = strtoupper((string) ($fp_config ['locale'] ['charset'] ?? 'UTF-8'));

	// Keep this allow-list in sync with core.utils.php (utils_mail()).
	$allowed_charsets = [
		'UTF-8',
		'ISO-8859-1',
		'ISO-8859-5',
		'ISO-8859-9',
		'ISO-8859-15',
		'WINDOWS-1252',
		'SHIFT_JIS',
		'EUC-JP',
		'GB2312'
	];

	if (!in_array($charset, $allowed_charsets, true)) {
		$charset = 'UTF-8';
	}

	return $charset;
}

/**
 * Encodes a subject line per RFC 2047, converting from UTF-8 to the requested charset if needed.
 *
 * @param string $subject_text Human-readable subject (expected UTF-8)
 * @param string $charset Target charset (validated)
 * @return string Encoded header value
 */
function plugin_newsletter_encode_subject(string $subject_text, string $charset): string {
	$subject_text = (string) preg_replace('/[\r\n]/', '', $subject_text);
	$charset = strtoupper($charset);

	if ($charset !== 'UTF-8') {
		if (function_exists('mb_convert_encoding')) {
			$converted = @mb_convert_encoding($subject_text, $charset, 'UTF-8');
			if (is_string($converted) && $converted !== '') {
				$subject_text = $converted;
			}
		} elseif (function_exists('iconv')) {
			$converted = @iconv('UTF-8', $charset . '//TRANSLIT', $subject_text);
			if (!is_string($converted) || $converted === '') {
				$converted = @iconv('UTF-8', $charset . '//IGNORE', $subject_text);
			}
			if (is_string($converted) && $converted !== '') {
				$subject_text = $converted;
			}
		}
	}

	return '=?' . $charset . '?B?' . base64_encode($subject_text) . '?=';
}

/**
 * Best-effort mail wrapper for maximum compatibility across hosters.
 * Note: Avoid the 5th parameter of mail() (additional_params, e.g. "-f").
 * On shared hosting it is often blocked, ignored, or forcibly overridden via
 * php.ini (mail.force_extra_parameters). It can also break delivery when users
 * configure external sender addresses (Gmail/GMX, etc.).
 *
 * FlatPress core (utils_mail()) therefore avoids passing additional parameters.
 * Here we only ensure a sane "From:" header is present and call mail().
 */
function plugin_newsletter_mail(string $to, string $subject, string $message, string $headers, string $fromEmail): bool {
	$fromEmail = plugin_newsletter_sanitize_from_email($fromEmail);

	// Ensure required From header exists (mail() requires it; on Windows it can also affect Return-Path)
	if ($fromEmail !== '' && !preg_match('/^From:/mi', $headers)) {
		// Ensure headers end with CRLF before appending
		if ($headers !== '' && substr($headers, -2) !== "\r\n") {
			$headers .= "\r\n";
		}
		$headers .= 'From: ' . $fromEmail . "\r\n";
	}

	return (bool) @mail($to, $subject, $message, $headers);
}

/**
 * Handles new subscriber sign-ups: encrypts and stores their data.
 */
function plugin_newsletter_handle_subscribe() {
	global $fp_config;
	$lang = lang_load('plugin:newsletter');

	$expected = $_SESSION ['newsletter_widget_csrf_token'] ?? null;
	$submitted = $_POST ['newsletter_widget_csrf_token'] ?? null;
	if (!is_string($expected) || $expected === '' || !is_string($submitted) || !hash_equals($expected, $submitted)) {
		die(htmlspecialchars($lang ['plugin'] ['newsletter'] ['csrf_error'], ENT_QUOTES));
	}
	unset($_SESSION ['newsletter_widget_csrf_token']);

	// IP throttling: check immediately whether this IP is already blocked
	$blocked_file = PLUGIN_NEWSLETTER_DIR . 'blocked-ips.txt';
	$blocked = plugin_newsletter_read_lines($blocked_file);
	$ip = plugin_newsletter_get_client_ip();
	foreach (plugin_newsletter_read_lines($blocked_file) as $line) {
		list($blocked_ip, $ts) = explode('|', $line);
		// 24 hour lock
		if ($blocked_ip === $ip && time() - (int)$ts < 24 * 3600) {
			header('Location: ' . BLOG_BASEURL . '?page=throttle-limit');
			exit;
		}
	}

	// Honeypot check: trap bots and throttle for 24 h
	$hp_field = $_SESSION ['newsletter_hp_field'] ?? '';
	$hp = $_POST [$hp_field] ?? '';
	if (!empty($hp)) {
		$blocked_file = PLUGIN_NEWSLETTER_DIR . 'blocked-ips.txt';
		$ip = plugin_newsletter_get_client_ip();

		// Write blocking entry
		plugin_newsletter_rmw_file($blocked_file, function(array $lines) use ($ip): array {
			$new = [];
			// Keep what is less than 24 hours old
			foreach ($lines as $l) {
				list($line_ip, $ts) = explode('|', $l);
				if (time() - (int)$ts < 24 * 3600) {
					$new [] = $l;
				}
			}
			// Append new block entry
			$new [] = $ip . '|' . time();
			return $new;
		});

		// Update last-clean marker
		$last_clean_file = PLUGIN_NEWSLETTER_DIR . 'blocked-ips-last-clean.txt';
		touch($last_clean_file);

		// Remove honeypot session so that the bot does not use the field repeatedly
		unset($_SESSION ['newsletter_hp_field']);
		header('Location: ' . BLOG_BASEURL . '?page=throttle-limit');
		exit;
	}

	// Validate e-mail and consent
	$email = trim($_POST ['newsletter_email'] ?? '');
	$consent = isset($_POST ['newsletter_privacy']);
	if (!plugin_newsletter_is_valid_email($email)) {
		header('Location: ' . BLOG_BASEURL . '?page=invalid-email');
		exit;
	}
	// Check consent
	if (!$consent) {
		header('Location: ' . BLOG_BASEURL . '?page=invalid-email');
		exit;
	}

	// Block disposable and temporary email domains
	$domain = plugin_newsletter_get_email_domain($email);
	$blockfile = PLUGIN_NEWSLETTER_DIR . 'disposable-email-blocklist.txt';
	$blocked = [];
	foreach (plugin_newsletter_read_lines($blockfile) as $blockedDomain) {
		$normalizedBlockedDomain = plugin_newsletter_normalize_domain($blockedDomain);
		if ($normalizedBlockedDomain !== null) {
			$blocked [$normalizedBlockedDomain] = true;
		}
	}
	if ($domain !== null && isset($blocked [$domain])) {
		header('Location: ' . BLOG_BASEURL . '?page=invalid-email');
		exit;
	}

	if (!user_loggedin()) {
		// Rate limiting: max. 3 subscription attempts per IP and day
		$ip = plugin_newsletter_get_client_ip();
		$today = date('Y-m-d');
		// Initialize the counter array in the session
		if (!isset($_SESSION ['newsletter_rate_limit'])) {
			$_SESSION ['newsletter_rate_limit'] = [];
		}
		// Key from date and IP
		$key = $today . '_' . $ip;
		if (!isset($_SESSION ['newsletter_rate_limit'] [$key])) {
			$_SESSION ['newsletter_rate_limit'] [$key] = 0;
		}
		// Forward on ≥ 3 attempts
		if ($_SESSION ['newsletter_rate_limit'] [$key] >= 3) {
			header('Location: ' . BLOG_BASEURL . '?page=throttle-limit');
			exit;
		}
		// Count this attempt
		$_SESSION ['newsletter_rate_limit'] [$key]++;
	}

	// Check if the user is already subscribed
	$sub_file = PLUGIN_NEWSLETTER_DIR . 'subscribers.txt';
	if (plugin_newsletter_subscriber_exists($sub_file, $email)) {
		// Already confirmed – redirect to confirmation page
		header('Location: ' . BLOG_BASEURL . '?page=subscription-confirmed');
		exit;
	}

	// Determine FlatPress character set
	$charset = plugin_newsletter_get_charset();

	// Generate token for the confirmation e-mail
	$token = bin2hex(random_bytes(16));
	$encrypted = plugin_newsletter_encrypt($email);
	$time = time();

	// Write to pending list. Only the newest token for this address remains valid.
	$pending_file = PLUGIN_NEWSLETTER_DIR . 'pending.txt';
	plugin_newsletter_store_pending_token_once($pending_file, $encrypted, $token, $time, $email);

	// Send confirmation e-mail
	$from = plugin_newsletter_sanitize_from_email($fp_config ['general'] ['email'] ?? '');
	$confirm_link = BLOG_BASEURL . '?newsletter_action=confirm&email=' . urlencode($email) . '&token=' . $token;
	$subject_text = $lang ['plugin'] ['newsletter'] ['confirm_subject'] . ' - ' . $fp_config ['general'] ['title'];
	$subject = plugin_newsletter_encode_subject($subject_text, $charset);
	$body = '<p>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['confirm_greeting'], ENT_QUOTES) . '</p>' . //
		'<p><a href="' . htmlspecialchars($confirm_link, ENT_QUOTES) . '">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['confirm_link_text'], ENT_QUOTES) . '</a></p>' . //
		'<p>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['confirm_ignore'], ENT_QUOTES) . '</p>' . //
		'<p><a href="' . BLOG_BASEURL . '?page=legal-notice">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['legal_notice'], ENT_QUOTES) . '</a> | ' . //
		'<a href="' . BLOG_BASEURL . '?page=privacy-policy">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['privacy_policy'], ENT_QUOTES) . '</a></p>';
	$headers = 'Date: ' . date('r') . "\r\n" . //
		'MIME-Version: 1.0' . "\r\n" . //
		'Content-Type: text/html; charset="' . $charset . '"' . "\r\n" . //
		'From: ' . $from . "\r\n";
	plugin_newsletter_mail($email, $subject, $body, $headers, $from);

	// Forwarding to information page
	header('Location: ' . BLOG_BASEURL . '?page=check-your-email');
	exit;
}

/**
 * wp_salt() is loaded after enabled plugins. Read the same installation secret
 * in local scope at include time, without falling back to the public blog ID.
 */
function plugin_newsletter_unsubscribe_key(): ?string {
	static $key = null;
	if ($key === null && defined('HASHSALT_FILE') && is_file(HASHSALT_FILE)) {
		@include HASHSALT_FILE;
		$vars = get_defined_vars();
		$salt = $vars ['fp_hashsalt'] ?? null;
		if (is_string($salt) && $salt !== '') {
			$key = hash_hmac('sha256', 'flatpress/newsletter/unsubscribe/v1', $salt, true);
		}
	}
	return $key;
}

/**
 * Bind the link to the randomized ciphertext and timestamp of this subscription.
 */
function plugin_newsletter_unsubscribe_token(string $line, string $key): string {
	return hash_hmac('sha256', $line, $key);
}

function plugin_newsletter_unsubscribe_url(string $line, string $key): string {
	return BLOG_BASEURL . '?newsletter_action=unsubscribe&token=' . plugin_newsletter_unsubscribe_token($line, $key);
}

/**
 * @param string[] $lines
 */
function plugin_newsletter_unsubscribe_email(array $lines, string $token, string $key): ?string {
	foreach ($lines as $line) {
		if (hash_equals(plugin_newsletter_unsubscribe_token($line, $key), $token)) {
			return plugin_newsletter_decrypt_subscriber_email($line);
		}
	}
	return null;
}

/**
 * Link previews must never unsubscribe a reader. Only accept the token in
 * the POST body when committing, and recheck it under the exclusive lock.
 */
function plugin_newsletter_handle_unsubscribe(): void {
	global $fp_config;
	header('Cache-Control: no-store');
	header('Referrer-Policy: no-referrer');
	header('X-Frame-Options: DENY');

	$file = PLUGIN_NEWSLETTER_DIR . 'subscribers.txt';
	$method = $_SERVER ['REQUEST_METHOD'];
	$token = $method === 'POST' ? ($_POST ['token'] ?? null) : ($_GET ['token'] ?? null);
	$key = plugin_newsletter_unsubscribe_key();
	$valid = $key !== null && is_file($file) && is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)
		&& !isset($_GET ['email']) && !isset($_POST ['email']);

	if ($valid && $method === 'POST') {
		$removed = false;
		$ok = plugin_newsletter_rmw_file($file, function(array $lines) use ($token, $key, &$removed): array {
			$email = plugin_newsletter_unsubscribe_email($lines, $token, $key);
			if ($email === null) {
				return $lines;
			}
			$removed = true;
			// Remove legacy duplicates for this mailbox only.
			return array_filter($lines, function(string $line) use ($email): bool {
				return !plugin_newsletter_email_matches(plugin_newsletter_decrypt_subscriber_email($line), $email);
			});
		});
		if ($ok && $removed) {
			header('Location: ' . BLOG_BASEURL . '?page=unsubscribe-success', true, 303);
			exit;
		}
	}

	$lang = lang_load('plugin:newsletter');
	$label = htmlspecialchars($lang ['plugin'] ['newsletter'] ['unsubscribe'], ENT_QUOTES, 'UTF-8');
	$title = htmlspecialchars($fp_config ['general'] ['title'], ENT_QUOTES, 'UTF-8');
	$url = htmlspecialchars(BLOG_BASEURL . '?newsletter_action=unsubscribe', ENT_QUOTES, 'UTF-8');
	$locale = htmlspecialchars($fp_config ['locale'] ['lang'] ?? 'en-us', ENT_QUOTES, 'UTF-8');
	$html = '<!doctype html><html lang="' . $locale . '"><meta name="viewport" content="width=device-width, initial-scale=1">' .
		'<title>' . $label . ' | ' . $title . '</title><main><h1>' . $title . '</h1>';
	if ($valid && $method === 'GET' && plugin_newsletter_unsubscribe_email(plugin_newsletter_read_lines($file), $token, $key) !== null) {
		echo $html . '<form action="' . $url . '" method="post"><input type="hidden" name="token" value="' .
			$token . '"><button type="submit">' . $label . '</button></form></main>';
	} else {
		http_response_code(400);
		echo $html . '<p>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['unsubscribe_invalid'], ENT_QUOTES, 'UTF-8') . '</p></main>';
	}
	exit;
}

/**
 * Removes a subscriber via the admin panel
 */
function plugin_newsletter_handle_admin_delete($encodedEmail) {
	$file = PLUGIN_NEWSLETTER_DIR . 'subscribers.txt';
	if (!file_exists($file)) {
		// Back to the admin panel in case of errors
		$redirect = isset($_SERVER ['HTTP_REFERER']) ? $_SERVER ['HTTP_REFERER'] : $_SERVER ['REQUEST_URI'];
		header('Location: ' . $redirect);
		exit;
	}

	plugin_newsletter_rmw_file($file, function(array $lines) use ($encodedEmail): array {
		$email = urldecode($encodedEmail);
		$keep = [];
		foreach ($lines as $line) {
			list($data, $time) = explode('|', $line, 2);
			if (plugin_newsletter_decrypt($data) !== $email) {
				$keep [] = $line;
			}
		}
		return $keep;
	});

	$redirect = isset($_SERVER ['HTTP_REFERER']) ? $_SERVER ['HTTP_REFERER'] : $_SERVER ['REQUEST_URI'];
	header('Location: ' . $redirect);
	exit;
}

/**
 * Replaces a cron job to send the monthly newsletter at 03:00 AM.
 */
function plugin_newsletter_check_and_send($dateFile, $subFile) {
	$tz = date_default_timezone_get();
	$now = new DateTime('now', new DateTimeZone($tz));

	// Configure batch dispatch
	$batchSize = PLUGIN_NEWSLETTER_BATCH_SIZE;
	$offsetFile = PLUGIN_NEWSLETTER_DIR . 'batch-offset.txt';

	// Create offset file if not available
	if (!file_exists($offsetFile)) {
		// Initialize with 0
		plugin_newsletter_rmw_file($offsetFile, function(array $lines): array {
			return ['0'];
		});
	}

	$offLines = plugin_newsletter_read_lines($offsetFile);
	$offset = (int) ($offLines [0] ?? '0');

	// Start of month: handle manual vs. auto dispatch
	// (but if a manual send is in progress, defer auto by one month)
	if ($now->format('j') === '1') {
		$offset = (int) (plugin_newsletter_read_lines($offsetFile)[0] ?? '0');
		$subs = plugin_newsletter_read_lines($subFile);
		$total = count($subs);
		$isManual = is_file(PLUGIN_NEWSLETTER_DIR . 'manual-flag.txt');

		// Manual dispatch still in progress - auto-dispatch postponed by one month
		if ($isManual && $offset > 0 && $offset < $total) {
			$next = (clone $now)->modify('first day of next month')->setTime(3, 0, 0);
			// Save next dispatch
			plugin_newsletter_rmw_file($dateFile, function(array $_) use ($next): array {
				return [$next->format('Y-m-d H:i:s')];
			});
			return;
		}

		// No batch running (new or complete) - Delete offset
		if ($offset === 0 || $offset >= $total) {
			@unlink($offsetFile);
			// Remove flag after completing manual dispatch
			if ($isManual) {
				@unlink(PLUGIN_NEWSLETTER_DIR . 'manual-flag.txt');
			}
		}
		// Ongoing partial batches (offset >0 <total) retain their next-day deadline.
	}

	// First entry: next dispatch on the 1st of the next month at 03:00
	if (!file_exists($dateFile)) {
		touch($dateFile);
		$time = (clone $now)->setTime(3, 0, 0);
		if ($now < $time) {
			$next = $time;
		} else {
			$next = (clone $now)->modify('first day of next month')->setTime(3, 0, 0);
		}
		plugin_newsletter_rmw_file($dateFile, function(array $_) use ($next): array {
			return [$next->format('Y-m-d H:i:s')];
		});
	}

	// Check and send
	$stored = trim((plugin_newsletter_read_lines($dateFile)[0] ?? ''));
	$sendTime = DateTime::createFromFormat('Y-m-d H:i:s', $stored, new DateTimeZone($tz));
	if ($now >= $sendTime) {
		// Prepare newsletter content
		global $fp_config;
		$lang = lang_load('plugin:newsletter');
		$title = $fp_config ['general'] ['title'];

		// Last entries
		if (function_exists('plugin_lastentries_widget')) {
			$entries = plugin_lastentries_widget();
			// Small CSS styling - Get raw HTML from the widget
			$entries_content = $entries ['content'];
			$entries_content = preg_replace('/<ul([^>]*)>/i', '<ul$1 style="list-style-type: none;">', $entries_content);
			$entries_content = preg_replace('/<li([^>]*)>/i', '<li$1 style="list-style: none;">', $entries_content);
		} else {
			$entries_content = '<p>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['no_entries'] ?? '') . '</p>';
		}

		// Latest comments
		if (function_exists('plugin_lastcomments_widget')) {
			$comments = plugin_lastcomments_widget();
			// Small CSS styling - Get raw HTML from the widget
			$comments_content = $comments ['content'];
			$comments_content = preg_replace('/<ul([^>]*)>/i', '<ul$1 style="list-style-type: none;">', $comments_content);
			$comments_content = preg_replace('/<li([^>]*)>/i', '<li$1 style="list-style: none;">', $comments_content);
		} else {
			$comments_content = '<p>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['no_comments'] ?? '') . '</p>';
		}

		// Determine FlatPress character set
		$charset = plugin_newsletter_get_charset();

		$subject_text = $title . ' - ' . $lang ['plugin'] ['newsletter'] ['subject'];
		$encoded_subject = plugin_newsletter_encode_subject($subject_text, $charset);
		$from = plugin_newsletter_sanitize_from_email($fp_config ['general'] ['email'] ?? '');
		$headers = 'Date: ' . date('r') . "\r\n";
		$headers .= 'MIME-Version: 1.0' . "\r\n";
		$headers .= 'Content-Type: text/html; charset=' . $charset . "\r\n";
		$headers .= 'From: ' . $from . "\r\n";

		$key = plugin_newsletter_unsubscribe_key();
		if ($key === null) {
			error_log('[Newsletter] Cannot sign unsubscribe links. Check the FlatPress hash salt.');
			return;
		}

		// Perform batch dispatch
		$subscribers = plugin_newsletter_read_lines($subFile);
		$total = count($subscribers);
		// Only get the next batch
		$batch = array_slice($subscribers, $offset, $batchSize);
		foreach ($batch as $line) {
			$email = plugin_newsletter_decrypt_subscriber_email($line);

			// Monthly validation of subscriber e-mail addresses (syntax, and DNS fallback)
			if (!is_string($email) || !plugin_newsletter_is_valid_email($email)) {
				// Removing invalid subscribers from the subscriber list
				plugin_newsletter_rmw_file($subFile, function(array $lines) use ($line): array {
					return array_filter($lines, function($l) use ($line) {
						return $l !== $line;
					});
				});

				// Log removal
				$bounced_log = PLUGIN_NEWSLETTER_DIR . 'bounced-log.txt';
				if (!file_exists($bounced_log)) {
					touch($bounced_log);
				}
				file_put_contents($bounced_log, date('[Y-m-d H:i] ') . 'removed: ' . $email . "\n", FILE_APPEND | LOCK_EX);
				// Skip e-mail dispatch
				continue;
			}

			$unsubscribe = plugin_newsletter_unsubscribe_url($line, $key);
			$body = '<h1>' . htmlspecialchars($title) . ' - ' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['subject']) . '</h1>';
			$body .= '<h2>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['last_entries']) . '</h2>' . $entries_content;
			$body .= '<h2>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['last_comments']) . '</h2>' . $comments_content;
			$body .= '<p><a href="' . htmlspecialchars($unsubscribe) . '">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['unsubscribe']) . '</a></p>';
			$body .= '<p><a href="' . BLOG_BASEURL . '?page=legal-notice">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['legal_notice'], ENT_QUOTES) . '</a> | <a href="' . BLOG_BASEURL . '?page=privacy-policy">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['privacy_policy'], ENT_QUOTES) . '</a></p>';
			plugin_newsletter_mail($email, $encoded_subject, $body, $headers, $from);
		}

		// Update offset
		$offset += count($batch);
		file_put_contents($offsetFile, (string)$offset, LOCK_EX);

		// Schedule next dispatch
		if ($offset < $total) {
			// Next day at 03:00 AM (calculate relative to now, not the old broadcast date)
			$next = (clone $now)->modify('+1 day')->setTime(3, 0, 0);
		} else {
			// All sent: Delete offset and plan next month
			@unlink($offsetFile);
			$next = (clone $now)->modify('first day of next month')->setTime(3, 0, 0);
		}
		// Set date
		plugin_newsletter_rmw_file($dateFile, function(array $_) use ($next): array {
			return [$next->format('Y-m-d H:i:s')];
		});
	}
}

/**
 * Processes and sends the newsletter to all subscribers.
 */
function plugin_newsletter_send_now($subFile) {
	$key = plugin_newsletter_unsubscribe_key();
	if ($key === null) {
		error_log('[Newsletter] Cannot sign unsubscribe links. Check the FlatPress hash salt.');
		return;
	}

	global $fp_config;
	$lang = lang_load('plugin:newsletter');
	$title = $fp_config ['general'] ['title'];

	// Last entries
	if (function_exists('plugin_lastentries_widget')) {
		$entries = plugin_lastentries_widget();
		// Small CSS styling - Get raw HTML from the widget
		$entries_content = $entries ['content'];
		$entries_content = preg_replace('/<ul([^>]*)>/i', '<ul$1 style="list-style-type: none;">', $entries_content);
		$entries_content = preg_replace('/<li([^>]*)>/i', '<li$1 style="list-style: none;">', $entries_content);
	} else {
		$entries_content = '<p>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['no_entries'] ?? '') . '</p>';
	}

	// Latest comments
	if (function_exists('plugin_lastcomments_widget')) {
		$comments = plugin_lastcomments_widget();
		// Small CSS styling - Get raw HTML from the widget
		$comments_content = $comments ['content'];
		$comments_content = preg_replace('/<ul([^>]*)>/i', '<ul$1 style="list-style-type: none;">', $comments_content);
		$comments_content = preg_replace('/<li([^>]*)>/i', '<li$1 style="list-style: none;">', $comments_content);
	} else {
		$comments_content = '<p>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['no_comments'] ?? '') . '</p>';
	}

	// Determine FlatPress character set
	$charset = plugin_newsletter_get_charset();

	$subject_text = $title . ' - ' . $lang ['plugin'] ['newsletter'] ['subject'];
	$encoded_subject = plugin_newsletter_encode_subject($subject_text, $charset);
	$from = plugin_newsletter_sanitize_from_email($fp_config ['general'] ['email'] ?? '');

	$headers = '';
	$headers .= 'Date: ' . date('r') . "\r\n";
	$headers .= 'MIME-Version: 1.0' . "\r\n";
	$headers .= 'Content-Type: text/html; charset="' . $charset . '"' . "\r\n";
	$headers .= 'From: ' . $from . "\r\n";

	// MANUAL BATCHED DISPATCH START
	$batchSize = PLUGIN_NEWSLETTER_BATCH_SIZE;
	$offsetFile = PLUGIN_NEWSLETTER_DIR . 'batch-offset.txt';
	$dateFile = PLUGIN_NEWSLETTER_DIR . 'next-send-date.txt';

	// Init offset
	if (!file_exists($offsetFile)) {
		file_put_contents($offsetFile, '0', LOCK_EX);
	}
	$offsetLines = plugin_newsletter_read_lines($offsetFile);
	$offset = (int) trim($offsetLines [0] ?? '0');

	// Load all subscribers, then slice out next batch
	$allSubs = plugin_newsletter_read_lines($subFile);
	$total = count($allSubs);
	$batch = array_slice($allSubs, $offset, $batchSize);

	// Send only this batch
	foreach ($batch as $line) {
		list($data) = explode('|', $line);
		$email = plugin_newsletter_decrypt($data);

		// Validation of subscriber e-mail addresses (syntax and DNS fallback)
		if (!plugin_newsletter_is_valid_email($email)) {
			// Remove from subscriber list
			plugin_newsletter_rmw_file($subFile, function(array $lines) use ($line): array {
				return array_filter($lines, function($l) use ($line) {
					return $l !== $line;
				});
			});

			// Log distance
			$bounced_log = PLUGIN_NEWSLETTER_DIR . 'bounced-log.txt';
			if (!file_exists($bounced_log)) {
				touch($bounced_log);
			}
			file_put_contents($bounced_log, date('[Y-m-d H:i] ') . 'removed: ' . $email . "\n", FILE_APPEND | LOCK_EX);

			// Skip e-mail dispatch
			continue;
		}

		$unsubscribe = plugin_newsletter_unsubscribe_url($line, $key);
		$body = '<h1>' . htmlspecialchars($title) . ' - ' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['subject']) . '</h1>';
		$body .= '<h2>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['last_entries']) . '</h2>' . $entries_content;
		$body .= '<h2>' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['last_comments']) . '</h2>' . $comments_content;
		$body .= '<p><a href="' . htmlspecialchars($unsubscribe) . '">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['unsubscribe']) . '</a></p>';
		$body .= '<p><a href="' . BLOG_BASEURL . '?page=legal-notice">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['legal_notice'], ENT_QUOTES) . '</a> | <a href="' . BLOG_BASEURL . '?page=privacy-policy">' . htmlspecialchars($lang ['plugin'] ['newsletter'] ['privacy_policy'], ENT_QUOTES) . '</a></p>';
		plugin_newsletter_mail($email, $encoded_subject, $body, $headers, $from);
	}

	// Persist new offset
	$offset += count($batch);
	file_put_contents($offsetFile, (string)$offset, LOCK_EX);

	// Schedule next manual batch (or reset for auto)
	if ($offset < $total) {
		// Next day 03:00 am
		$next = (new DateTime())->modify('+1 day')->setTime(3, 0, 0);
	} else {
		// All manual batches done: clean up and schedule auto for next month
		@unlink($offsetFile);
		// Clear manual batch dispatch flag
		@unlink(PLUGIN_NEWSLETTER_DIR . 'manual-flag.txt');
		$next = (new DateTime())->modify('first day of next month')->setTime(3, 0, 0);
	}

	if (!file_exists($dateFile)) {
		touch($dateFile);
	}
	// Set date
	plugin_newsletter_rmw_file($dateFile, function(array $_) use ($next): array {
		return [$next->format('Y-m-d H:i:s')];
	});
}

if (class_exists('AdminPanelAction')) {

	/**
	 * Admin panel for Newsletter setup.
	 */
	class admin_plugin_newsletter extends AdminPanelAction {

		var $langres = 'plugin:newsletter';

		/**
		 * Initializes this panel.
		 */
		function setup() {
			global $lang;

			// Current batch size for the template output
			$opts = plugin_newsletter_get_options();
			$this->smarty->assign('batch_size', $opts ['batch_size']);

			// Read subscribers
			$file = PLUGIN_NEWSLETTER_DIR . 'subscribers.txt';
			$subscribers = array();

			$lines = plugin_newsletter_read_lines($file);

			// Current shipping status: We only display icons when a run is active (offset > 0).
			$offsetLines = plugin_newsletter_read_lines(PLUGIN_NEWSLETTER_DIR . 'batch-offset.txt');
			$offset = (int) trim($offsetLines [0] ?? '0');
			$total = count($lines);

			foreach ($lines as $idx => $line) {
				list($data, $time) = explode('|', $line, 2);
				$email = plugin_newsletter_decrypt($data);
				$dt = new DateTime();
				$dt->setTimestamp((int)$time);
				$row = array('email' => $email, 'email_encoded' => urlencode($email), 'date' => $dt->format('Y-m-d'), 'time' => $dt->format('H:i:s'));
				// Only set status when running (offset > 0); NO icon when offset == 0.
				if ($offset > 0) {
					$row ['status'] = ($offset >= $total || $idx < $offset) ? 'sent' : 'queued';
				}
				$subscribers [] = $row;
			}

			$this->smarty->assign('subscribers', $subscribers);

			// Generate CSRF token for deletion/send-all forms (admin scope) and transfer to template
			if (empty($_SESSION ['newsletter_admin_csrf_token'])) {
				$_SESSION ['newsletter_admin_csrf_token'] = bin2hex(random_bytes(32));
			}
			$this->smarty->assign('batch_pending', false);
			$this->smarty->assign('subscribers_remaining', 0);
			// Default batch type (not displayed when no pending)
			$this->smarty->assign('batch_type', $lang ['admin'] ['plugin'] ['newsletter'] ['send_type_monthly']);
			$this->smarty->assign('newsletter_csrf_token', $_SESSION ['newsletter_admin_csrf_token']);

			// If we're coming back after sending, display success message
			if (isset($_GET ['success'])) {
				$this->smarty->assign('success', (int)$_GET ['success']);
			}

			// Check whether a staggered dispatch is currently running and determine remaining subscribers
			$subFile = PLUGIN_NEWSLETTER_DIR . 'subscribers.txt';
			$offsetFile = PLUGIN_NEWSLETTER_DIR . 'batch-offset.txt';
			$offsetLines = plugin_newsletter_read_lines($offsetFile);
			$offset = (int) trim($offsetLines [0] ?? '0');
			$subs = plugin_newsletter_read_lines($subFile);
			$total = count($subs);
			// If partial shipments have already been made and not all have been sent yet
			if ($offset > 0 && $offset < $total) {
				$this->smarty->assign('batch_pending', true);
				$this->smarty->assign('subscribers_remaining', $total - $offset);
				// Assign batch type for template: manual if flag exists, else monthly
				$manualFlag = is_file(PLUGIN_NEWSLETTER_DIR . 'manual-flag.txt');
				$batchTypeKey = $manualFlag ? 'send_type_manual' : 'send_type_monthly';
				$this->smarty->assign('batch_type', $lang ['admin'] ['plugin'] ['newsletter'] [$batchTypeKey]);
			}

			// Template for the admin panel
			$this->smarty->assign('admin_resource', "plugin:newsletter/admin.plugin.newsletter");
		}

		function main() {
			if (!function_exists('plugin_lastentries_widget')) {
				$this->smarty->assign('success', -2);
			}
		}

		/**
		 * Handle the settings form submission and stay on this panel.
		 *
		 * @param array|null $data
		 * @return int
		 */
		function onsubmit($data = null) {
			if (isset($_POST ['newsletter_save_settings'])) {
				// Only accept digits, otherwise default
				$bs = (isset($_POST ['newsletter_batch_size']) && ctype_digit($_POST ['newsletter_batch_size'])) ? (int)$_POST ['newsletter_batch_size'] : FP_NEWSLETTER_DEFAULT_OPTIONS ['batch_size'];
				plugin_addoption('newsletter', 'batch_size', $bs);
				plugin_saveoptions('newsletter');
				// Success message via errorlist.tpl (Index 2)
				$this->smarty->assign('success', 2);
			}
			// Reload and prepare for template
			$opts = plugin_newsletter_get_options();
			$this->smarty->assign('batch_size', $opts ['batch_size']);
			return 0;
		}

	}
	admin_addpanelaction('plugin', 'newsletter', true);
}

/**
 * Update the blocklist from the remote source once a month from the 25th day.
 *
 * @return void
 */
function plugin_newsletter_maybe_update_blocklist(bool $silent = false, ?int $now = null): void {

	if (!plugin_newsletter_ensure_storage_dir()) {
		$message = '[Newsletter plugin] The newsletter storage directory could not be created; blocklist update skipped.';
		if ($silent) {
			error_log($message);
		} else {
			trigger_error($message, E_USER_WARNING);
		}
		return;
	}

	$remote = NEWSLETTER_BLOCKLIST_URL;

	// Local path to the blocklist
	$local = PLUGIN_NEWSLETTER_DIR . 'disposable-email-blocklist.txt';

	// Used to throttle failed attempts (prevents log spam on strict hosts)
	$attemptFile = PLUGIN_NEWSLETTER_DIR . 'disposable-email-blocklist.last_attempt.txt';
	$now = $now ?? time();

	$mode = '';

	// Decide whether we should download now (avoid network calls on every request)
	// Blocklist file does not yet exist? - Obtain immediately from Remote
	if (!file_exists($local)) {
		$mode = 'initial';
		// Retry at most once per hour if it fails
		if (file_exists($attemptFile) && ($now - (int) @filemtime($attemptFile) < 3600)) {
			return;
		}
	} else {

		// Only continue after the 25th day of the month
		if ((int) date('j', $now) < 25) {
			return;
		}

		// Already updated this month?
		$mtime = @filemtime($local);
		if ($mtime && date('Y-m', $mtime) === date('Y-m')) {
			return;
		}

		$mode = 'monthly';
		// Retry at most once per day if it fails
		if (file_exists($attemptFile) && ($now - (int) @filemtime($attemptFile) < 86400)) {
			return;
		}
	}

	// Mark attempt
	@touch($attemptFile);

	$httpCode = null;
	$err = null;
	$remoteUsed = $remote;

	$data = plugin_newsletter_http_get($remote, $httpCode, $err);

	// Fallback for some hosts: try the canonical raw URL without /refs/heads/
	if ($data === null && strpos($remote, '/refs/heads/') !== false) {
		$alt = preg_replace('#/refs/heads/([^/]+)/#', '/$1/', $remote, 1);
		if (is_string($alt) && $alt !== '' && $alt !== $remote) {
			$remoteUsed = $alt;
			$data = plugin_newsletter_http_get($alt, $httpCode, $err);
		}
	}

	if (!is_string($data) || $data === '') {
		$detail = $err ?: 'unknown error';
		$message = sprintf('[Newsletter plugin] The blocklist URL "%s" could not be fetched (%s).', $remoteUsed, $detail);
		if ($silent) {
			error_log($message);
		} else {
			trigger_error($message, E_USER_WARNING);
		}
		return;
	}

	$lines = explode("\n", rtrim($data, "\n"));
	plugin_newsletter_rmw_file($local, function(array $_) use ($lines): array {
		return $lines;
	});
	if (function_exists('chmod')) {
		@chmod($local, FILE_PERMISSIONS);
	}

	// Keep previous behaviour: do not clean subscribers on first download
	if ($mode === 'initial') {
		return;
	}

	// Remove subscribers with blocklist domains
	$subsFile = PLUGIN_NEWSLETTER_DIR . 'subscribers.txt';
	$blocklist = [];
	foreach (plugin_newsletter_read_lines($local) as $blockedDomain) {
		$normalizedBlockedDomain = plugin_newsletter_normalize_domain($blockedDomain);
		if ($normalizedBlockedDomain !== null) {
			$blocklist [$normalizedBlockedDomain] = true;
		}
	}
	plugin_newsletter_rmw_file($subsFile, function(array $lines) use ($blocklist): array {
		// Only keep subscriptions whose domain is not on the block list.
		// Unreadable legacy rows are preserved here and can be handled by dispatch
		// validation later instead of being deleted during a blocklist refresh.
		return array_filter($lines, function(string $line) use ($blocklist): bool {
			$email = plugin_newsletter_decrypt_subscriber_email($line);
			$domain = plugin_newsletter_get_email_domain($email);
			return $domain === null || !isset($blocklist [$domain]);
		});
	});
}
?>
