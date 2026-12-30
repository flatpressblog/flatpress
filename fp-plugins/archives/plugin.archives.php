<?php
/**
 * Plugin Name: Archives
 * Plugin URI: https://www.flatpress.org
 * Author: FlatPress
 * Author URI: https://www.flatpress.org
 * Description: Adds an Archive widget element. Part of the standard distribution.
 * Version: 1.1.2
 */
class plugin_archives_monthlist extends fs_filelister {

	var $_directory = CONTENT_DIR;

	var $_list = array();

	var $_htmllist = array();

	var $_months = array();

	var $_year = '';

	function _checkFile($directory, $file) {
		$f = $directory . "/" . $file;

		if (ctype_digit($file)) {
			if ($this->_directory === $directory) {
				// add year to the list (do not closes li, because
				// we may have nested elements)
				$this->_year = $file;
				$lnk = get_year_link($file);
				$this->_htmllist[$this->_year] = "<li class=\"archive-year archive-y20" . $file . "\"> <span role=\"button\" class=\"togglelink toggleplus\" aria-expanded=\"false\" title=\"Expand\">&#9656; </span> <a href=\"" . $lnk . "\">20" . $file . "</a>";
				return 1;
			} elseif (is_dir($f)) {
				$this->_months [] = $file;
				return 0;
			}
		}
	}

	function _exitingDir($directory = null, $file = null) {
		$y = $this->_year;
		$list = '';
		$linearlist = array();

		if ($mos = & $this->_months) {
			sort($mos);
			foreach ($mos as $mth) {
				$lnk = get_month_link($y, $mth);
				$the_month = theme_date_format(mktime(0, 0, 0, $mth, 1, 0), '%B');
				$list = "<li class=\"archive-month archive-m" . $mth . "\"><a href=\"" . $lnk . "\">" . $the_month . ' </a></li>' . $list;
				$linearlist[$the_month . " 20" . $this->_year] = $lnk;
			}
			$list = '<ul>' . $list . '</ul>';
		}

		$mos = array();

		// we close year's li
		$this->_list [$y] = $linearlist;
		$this->_htmllist [$y] .= $list . '</li>';
	}

	function getList() {
		krsort($this->_list);
		return $this->_list;
	}

	function getHtmlList() {
		krsort($this->_htmllist);
		return implode($this->_htmllist);
	}

}

// BOF Caching helpers
function plugin_archives_cache_ns() {
	static $ns = null;
	if ($ns !== null) {
		return $ns;
	}
	$apcu_on = function_exists('is_apcu_on') ? is_apcu_on() : false;
	if (!$apcu_on) {
		return $ns = '';
	}
	$v = apcu_get('fp:archives:v');
	if (!$v) {
		$v = 1;
		@apcu_set('fp:archives:v', $v);
	}
	return $ns = ':v' . (int)$v;
}

// Call this from entry/comment save/delete to invalidate caches.
function plugin_archives_cache_bump() {
	if (!(function_exists('is_apcu_on') && is_apcu_on())) {
		return;
	}
	$ok = false;
	apcu_incr('fp:archives:v', 1, $ok);
	if (!$ok) {
		@apcu_set('fp:archives:v', 1);
	}
}
add_filter('comment_save', 'plugin_archives_cache_bump');
add_filter('comment_deleted', 'plugin_archives_cache_bump');

function plugin_archives_mtime_sig() {
	$root = rtrim(CONTENT_DIR, '/');
	$rt = (int) @filemtime($root);
	$maxY = 0; $maxM = 0;
	if (@is_dir($root) && ($h = @opendir($root))) {
		while (false !== ($y = readdir($h))) {
			if ($y === '.' || $y === '..') {
				continue;
			}
			if (!(ctype_digit($y) && strlen($y) === 4)) {
				continue;
			}
			$ydir = $root . '/' . $y;
			if (!@is_dir($ydir)) {
				continue;
			}
			$ty = @filemtime($ydir);
			if ($ty && $ty > $maxY) {
				$maxY = $ty;
			}
			if (($hh = @opendir($ydir))) {
				while (false !== ($m = readdir($hh))) {
					if ($m === '.' || $m === '..') {
						continue;
					}
					if (!(ctype_digit($m) && strlen($m) === 2 && $m >= '01' && $m <= '12')) {
						continue;
					}
					$mdir = $ydir . '/' . $m;
					if (!@is_dir($mdir)) {
						continue;
					}
					$tm = @filemtime($mdir);
					if ($tm && $tm > $maxM) {
						$maxM = $tm;
					}
				}
				@closedir($hh);
			}
		}
		@closedir($h);
	}
	return $rt . ':' . $maxY . ':' . $maxM;
}

function plugin_archives_mtime_sig_cached() {
	static $sig = null;
	if ($sig !== null) {
		return $sig;
	}
	return $sig = plugin_archives_mtime_sig();
}

/**
 * Recursively replace BLOG_BASEURL placeholder or value inside cached archives structures.
 *
 * @param mixed  $value
 * @param string $search
 * @param string $replace
 * @return mixed
 */
function plugin_archives_cache_replace_baseurl_recursive($value, $search, $replace) {
	if (is_array($value)) {
		foreach ($value as $k => $v) {
			$value [$k] = plugin_archives_cache_replace_baseurl_recursive($v, $search, $replace);
		}
		return $value;
	}
	if (is_string($value)) {
		return str_replace($search, $replace, $value);
	}
	return $value;
}

/**
 * Expand the %BLOG_BASEURL% placeholder in cached archives lists.
 *
 * @param mixed $list
 * @return mixed
 */
function plugin_archives_cache_expand_baseurl_list($list) {
	if (!is_array($list)) {
		return $list;
	}
	if (!defined('BLOG_BASEURL') || BLOG_BASEURL === '') {
		return $list;
	}
	return plugin_archives_cache_replace_baseurl_recursive($list, '%BLOG_BASEURL%', BLOG_BASEURL);
}

/**
 * Expand the %BLOG_BASEURL% placeholder in cached archives HTML.
 *
 * @param string $html
 * @return string
 */
function plugin_archives_cache_expand_baseurl_html($html) {
	if (!is_string($html) || $html === '') {
		return $html;
	}
	if (!defined('BLOG_BASEURL') || BLOG_BASEURL === '') {
		return $html;
	}
	return str_replace('%BLOG_BASEURL%', BLOG_BASEURL, $html);
}

/**
 * Prepare archives data for storing in cache: replace BLOG_BASEURL by a placeholder.
 *
 * @param mixed $value
 * @return mixed
 */
function plugin_archives_cache_prepare_for_store($value) {
	if (!defined('BLOG_BASEURL') || BLOG_BASEURL === '') {
		return $value;
	}
	if (is_array($value)) {
		return plugin_archives_cache_replace_baseurl_recursive($value, BLOG_BASEURL, '%BLOG_BASEURL%');
	}
	if (is_string($value)) {
		return str_replace(BLOG_BASEURL, '%BLOG_BASEURL%', $value);
	}
	return $value;
}

/**
 * Cache-key context for localized archive output.
 *
 * Archive labels contain translated month names. Charset is included as well
 * because FlatPress can serve legacy output encodings configured per locale.
 *
 * @return string
 */
function plugin_archives_cache_locale_context() {
	global $fp_config;

	$lang = isset($fp_config ['locale'] ['lang']) ? strtolower((string)$fp_config ['locale'] ['lang']) : 'en-us';
	$charset = isset($fp_config ['locale'] ['charset']) ? strtolower((string)$fp_config ['locale'] ['charset']) : 'utf-8';

	return ':loc-' . sha1($lang . '|' . $charset);
}

function plugin_archives_cached_list() {
	static $local = array();

	$apcu_on = function_exists('is_apcu_on') ? is_apcu_on() : false;
	$ns = plugin_archives_cache_ns();
	$locale_context = plugin_archives_cache_locale_context();
	$sig = plugin_archives_mtime_sig_cached();
	$local_key = $locale_context . ':' . $sig;
	if (isset($local [$local_key])) {
		return $local [$local_key];
	}
	$key = 'fp:archives:list' . $ns . $locale_context . ':' . $sig;
	if ($apcu_on) {
		$hit = false;
		$val = apcu_get($key, $hit);
		if ($hit && is_array($val)) {
			$val = plugin_archives_cache_expand_baseurl_list($val);
			return $local [$local_key] = $val;
		}
	}
	$obj = new plugin_archives_monthlist();
	$list = $obj->getList();
	$local [$local_key] = $list;
	if ($apcu_on) {
		@apcu_set($key, plugin_archives_cache_prepare_for_store($list), 900);
	}
	return $list;
}

function plugin_archives_cached_html() {
	static $local = array();

	$apcu_on = function_exists('is_apcu_on') ? is_apcu_on() : false;
	$ns = plugin_archives_cache_ns();
	$locale_context = plugin_archives_cache_locale_context();
	$sig = plugin_archives_mtime_sig_cached();
	$local_key = $locale_context . ':' . $sig;
	if (isset($local [$local_key])) {
		return $local [$local_key];
	}
	$key = 'fp:archives:html' . $ns . $locale_context . ':' . $sig;
	if ($apcu_on) {
		$hit = false;
		$val = apcu_get($key, $hit);
		if ($hit && is_string($val)) {
			$val = plugin_archives_cache_expand_baseurl_html($val);
			return $local [$local_key] = $val;
		}
	}
	$obj = new plugin_archives_monthlist();
	$html = $obj->getHtmlList();
	$local [$local_key] = $html;
	if ($apcu_on) {
		@apcu_set($key, plugin_archives_cache_prepare_for_store($html), 900);
	}
	return $html;
}
// EOF Caching helpers

function plugin_archives_head() {
	$random_hex = RANDOM_HEX;
	$pdir = plugin_geturl('archives');
	$css = utils_asset_ver($pdir . 'res/togglearchive.css', SYSTEM_VER);
	$js = utils_asset_ver($pdir . 'res/togglearchive.js', SYSTEM_VER);

	echo '
		<!-- BOF archives -->
		<script nonce="' . $random_hex . '" src="' . $js . '" defer></script>
		<link nonce="' . $random_hex . '" rel="stylesheet" type="text/css" href="' . $css . '">
	';

	foreach (plugin_archives_cached_list() as $y => $months) {
		foreach ($months as $ttl => $link) {
			echo "
		<link rel=\"archives\" title=\"" . $ttl . "\" href=\"" . $link . "\">";
		}
	}

	echo '
		<!-- EOF archives -->' . "\n";
}
add_filter('wp_head', 'plugin_archives_head');

function plugin_archives_footer() {
	$random_hex = RANDOM_HEX;

	echo '
		<!-- BOF archives -->
		<script nonce="' . $random_hex . '">
			/**
			 * Making the archive widget interactive
			 */
			var pluginArchive = \'\';
			function toggleArchive(pdir) {
				pluginArchive = pdir;
				$(function () {
					$(\'#widget-archives ul > li.archive-year, #footernav ul > li.archive-year\') .each(function (index) {
						const uniqueId = \'archive-\' + index;
							$(this).find(\'.togglelink\').attr(\'aria-controls\', uniqueId);
						$(this).children(\'ul\').attr(\'id\', uniqueId);
						const toggleEl = $(this).children(\'.togglelink\')[0];
						toggle(toggleEl);
						$(toggleEl).on(\'click\', function () {
							toggle(this);
							return false;
						});
					});
				});
			}
		</script>
		<!-- EOF archives -->
	';
}
add_filter('wp_footer', 'plugin_archives_footer');

function plugin_archives_widget() {
	lang_load('plugin:archives');
	global $lang;

	return array(
		'subject' => $lang ['plugin'] ['archives'] ['subject'],

		'content' => (($list = plugin_archives_cached_html())) ? '<ul>' . $list . '</ul>' : "<p>" . $lang ['plugin'] ['archives'] ['no_posts'] . "</p>"
	);
}
register_widget('archives', 'Archives', 'plugin_archives_widget');
?>
