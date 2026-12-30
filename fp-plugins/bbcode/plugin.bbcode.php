<?php
/**
 * Plugin Name: BBCode
 * Version: 2.1.0
 * Plugin URI: https://www.flatpress.org
 * Author: FlatPress
 * Author URI: https://www.flatpress.org
 * Description: Allows using <a href="http://www.phpbb.com/phpBB/faq.php?mode=bbcode">BBCode</a> markup. Part of the standard distribution.
 */
require (plugin_getdir('bbcode') . '/inc/stringparser_bbcode.class.php');
require (plugin_getdir('bbcode') . '/panels/admin.plugin.panel.bbcode.php');

// Include the URL validation
require_once (plugin_getdir('bbcode') . '/inc/isValidFileDownloadUrl.php');

/**
 * Setups the plugin.
 */
function plugin_bbcode_startup() {
	// defintions part
	// load options
	$bbconf = plugin_getoptions('bbcode');
	// get defaults if not configured
	define('BBCODE_ALLOW_HTML', isset($bbconf ['escape-html']) ? $bbconf ['escape-html'] : true);
	define('BBCODE_ENABLE_COMMENTS', isset($bbconf ['comments']) ? $bbconf ['comments'] : false);
	define('BBCODE_USE_EDITOR', isset($bbconf ['editor']) ? $bbconf ['editor'] : true);
	define('BBCODE_MASK_ATTACHS', isset($bbconf ['maskattachs']) ? $bbconf ['maskattachs'] : true);
	define('BBCODE_URL_MAXLEN', isset($bbconf ['url-maxlen']) ? $bbconf ['url-maxlen'] : 40);
	if (!defined('BBCODE_DEFAULT_FONT_FAMILY')) {
		define('BBCODE_DEFAULT_FONT_FAMILY', '"Arial"');
	}
	if (!file_exists('getfile.php')) {
		define('BBCODE_USE_WRAPPER', false);
	} else {
		$funcs = explode(',', ini_get('disable_functions'));
		if (in_array('readfile', $funcs)) {
			define('BBCODE_USE_WRAPPER', false);
		} else {
			define('BBCODE_USE_WRAPPER', true);
		}
	}
	if (BBCODE_MASK_ATTACHS) {
		define('BBCODE_USE_FILEWRAPPER', true);
	} else {
		define('BBCODE_USE_FILEWRAPPER', false);
	}

	// filter part
	add_filter('title_save_pre', 'wp_specialchars', 1);
	if (!BBCODE_ALLOW_HTML) {
		add_filter('content_save_pre', 'plugin_bbcode_escape_disallowed_html_preserving_markdown_autolinks', 1);
	}
	add_filter('pre_comment_author_name', 'wp_specialchars');
	add_filter('pre_comment_content', 'wp_specialchars');
	add_filter('the_content', 'BBCode', 1);
	add_filter('the_excerpt', 'BBCode', 1);
	add_filter('the_content', 'plugin_bbcode_undoHtml', 30);
	if (BBCODE_USE_EDITOR) {
		// initialize the toolbar
		add_filter('editor_toolbar', 'plugin_bbcode_toolbar');
		plugin_bbcode_init_toolbar();
	}
	if (BBCODE_ENABLE_COMMENTS) {
		add_filter('comment_text', 'plugin_bbcode_comment', 1);
		// converts BBCode [url] and [list] tags to HTML
		add_filter('comment_text', 'bbcode2html', 10);
	}
}
plugin_bbcode_startup();

/**
 * Returns true when the given token is a Markdown automatic link that should
 * survive the BBCode save-time HTML escaping.
 *
 * Supported safe targets:
 * - http:// and https:// URLs
 * - mailto: links
 * - bare email addresses
 *
 * Everything else inside angle brackets is escaped so that disabling inline
 * HTML keeps blocking raw markup and script payloads.
 *
 * @param string $token Full token including surrounding angle brackets
 * @return bool
 */
function plugin_bbcode_is_markdown_autolink_token($token) {
	$token = trim((string)$token);
	$length = strlen($token);

	if ($length < 3 || $token [0] !== '<' || $token [$length - 1] !== '>') {
		return false;
	}

	$inner = trim(substr($token, 1, -1));
	if ($inner === '') {
		return false;
	}

	// Markdown autolinks must not contain whitespace or control characters.
	if (preg_match('/[\s\x00-\x1F\x7F]/', $inner)) {
		return false;
	}

	// Bare email address: <user@example.com>
	if (filter_var($inner, FILTER_VALIDATE_EMAIL) !== false) {
		return true;
	}

	// Explicit mailto link: <mailto:user@example.com>
	if (stripos($inner, 'mailto:') === 0) {
		$email = substr($inner, 7);
		return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
	}

	$parts = parse_url($inner);
	if ($parts === false || !isset($parts ['scheme'])) {
		return false;
	}

	$scheme = strtolower((string)$parts ['scheme']);
	if (!in_array($scheme, array('http', 'https'), true)) {
		return false;
	}

	return filter_var($inner, FILTER_VALIDATE_URL) !== false;
}

/**
 * Escapes raw HTML when BBCode inline HTML is disabled, but keeps safe Markdown
 * automatic links (<http://...>, <mailto:...>, <user@example.com>) untouched so
 * that Parsedown can still turn them into links.
 *
 * @param mixed $text
 * @return string
 */
function plugin_bbcode_escape_disallowed_html_preserving_markdown_autolinks($text) {
	if (!is_string($text)) {
		$text = (string)$text;
	}

	if ($text === '' || strpos($text, '<') === false) {
		return $text;
	}

	$pattern = '/<!--[\s\S]*?-->|<!\[CDATA\[[\s\S]*?\]\]>|<\?[\s\S]*?\?>|<![^>\n]*>|<[^<>\n]+>/u';

	$result = preg_replace_callback($pattern, function ($matches) {
		$token = (string)$matches [0];

		if (plugin_bbcode_is_markdown_autolink_token($token)) {
			return $token;
		}

		return wp_specialchars($token);
	}, $text);

	return is_string($result) ? $result : $text;
}

/**
 * Adds the plugin's CSS and JS to the HTML head.
 */
function plugin_bbcode_head() {
	$plugindir = plugin_geturl('bbcode');
	$random_hex = RANDOM_HEX;
	$css = utils_asset_ver($plugindir . 'res/bbcode.css', SYSTEM_VER);
	$js = utils_asset_ver($plugindir . 'res/editor.js', SYSTEM_VER);

	echo '
		<!-- BOF bbcode plugin -->
		<link nonce="' . $random_hex . '" rel="stylesheet" type="text/css" href="' . $css . '">
		<script nonce="' . $random_hex . '" src="' . $js . '" defer></script>
		<!-- EOF bbcode plugin -->';
}
add_action('wp_head', 'plugin_bbcode_head');

/**
 * Normalize a numeric image dimension attribute to a positive integer.
 *
 * @param mixed $value
 * @return int
 */
function plugin_bbcode_normalize_dimension($value) {
	if (!is_scalar($value)) {
		return 0;
	}

	$value = trim((string) $value);
	if ($value === '' || !preg_match('/^\d+$/', $value)) {
		return 0;
	}

	return (int) $value;
}

/**
 * Escapes a value for use inside an HTML attribute.
 *
 * @param mixed $value
 * @return string
 */
function plugin_bbcode_escape_html_attribute($value) {
	return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Normalizes a [video] width/height attribute to a positive integer string.
 *
 * @param mixed $value
 * @param string $fallback
 * @return string
 */
function plugin_bbcode_video_dimension($value, $fallback) {
	$dimension = plugin_bbcode_normalize_dimension($value);
	return $dimension > 0 ? (string) $dimension : $fallback;
}

/**
 * Returns a safe CSS class suffix for [video] float positioning.
 *
 * @param mixed $value
 * @return string
 */
function plugin_bbcode_video_float_class($value) {
	if (!is_scalar($value)) {
		return 'nofloat';
	}

	$value = strtolower(trim((string) $value));
	$allowed = array(
		'left' => true,
		'right' => true,
		'center' => true,
		'nofloat' => true
	);

	return isset($allowed [$value]) ? $value : 'nofloat';
}

/**
 * Build an inline style override for explicit image dimensions if responsive theme CSS
 * would otherwise override the requested height.
 *
 * For local images with generated thumbnails, the thumbnail bitmap already has the
 * requested aspect ratio. In that case the additional style is not needed.
 *
 * @param array $attributes
 * @param bool $image_is_local
 * @param mixed $thumbpath
 * @return string
 */
function plugin_bbcode_build_image_style(array $attributes, $image_is_local, $thumbpath) {
	$requested_width = isset($attributes ['width']) ? plugin_bbcode_normalize_dimension($attributes ['width']) : 0;
	$requested_height = isset($attributes ['height']) ? plugin_bbcode_normalize_dimension($attributes ['height']) : 0;

	if ($requested_height < 1) {
		return '';
	}

	if ($image_is_local && !empty($thumbpath)) {
		return '';
	}

	$styles = array();

	if ($requested_width > 0) {
		$styles [] = 'width:' . $requested_width . 'px';
		$styles [] = 'height:auto';
		$styles [] = 'aspect-ratio:' . $requested_width . ' / ' . $requested_height;
	} else {
		$styles [] = 'width:auto';
		$styles [] = 'height:' . $requested_height . 'px';
	}

	return ' style="' . implode('; ', $styles) . '"';
}

/**
 * Remaps the URL so that there's no hint to your attachs/ directory.
 *
 * @param string $d
 * @return bool
 */
function bbcode_remap_url(&$d) {
	// nothing to remap if given string is empty
	if (empty($d)) {
		return false;
	}
	// complete the URL if it begins with www. but does not contain a protocol
	if (strpos($d, 'www.') === 0) {
		$d = 'https://' . $d;
	}

	// Validate the URL
	if (!isValidFileDownloadUrl($d)) {
		// Handle invalid URLs
		$d = 'about:blank';
		return false;
	}

	// NWM: "attachs/" is interpreted as a keyword, and it is translated to the actual path of ATTACHS_DIR
	// Attachment downloads can be routed through get.php to hide ATTACHS_DIR.
	// Image paths remain direct filesystem/public paths; get.php is download-only.
	// DMKE: I got an idea about an integer-id based download/media manager... work-in-progress
	if (strpos($d, ':') === false) {
		// if is relative url
		// absolute path, relative to this server
		if ($d [0] == '/') {
			/**
			 * BLOG_BASEURL contains a trailing slash in the end. If
			 * $d begins with a slash, we first strip it otherwise
			 * the string would look like
			 * http://mysite.com/flatpress//path/you/entered
			 * ^^ ugly double slash :P
			 */
			$d = BLOG_BASEURL . substr($d, 1);
		}
		if (substr($d, 0, 8) == 'attachs/') {
			$d = BBCODE_USE_FILEWRAPPER ? 'get.php?f=' . urlencode(basename($d)) : substr_replace($d, ATTACHS_DIR, 0, 8);
			return true;
		}
		if (substr($d, 0, 7) == 'images/') {
			$d = substr_replace($d, IMAGES_DIR, 0, 7);
		}
		return true;
	}
	return false;
}

/**
 * Function to link documents.
 *
 * @param string $action
 * @param array $attributes
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return bool|string
 */
function do_bbcode_url($action, $attributes, $content, $params, $node_object) {
	global $lang;
	static $lang_loaded = false;
	if (!$lang_loaded) {
		lang_load('plugin:bbcode');
		$lang_loaded = true;
	}
	if ($action == 'validate') {
		return true;
	}
	// the code was specified as follows: [url]http://.../[/url]
	if (!isset($attributes ['default'])) {
		// cut url if longer than > BBCODE_URL_MAXLEN
		$url = $content;
		if (($l = strlen($url)) > BBCODE_URL_MAXLEN) {
			$t = (int) (BBCODE_URL_MAXLEN / 2);
			$content = substr($url, 0, $t) . ' &hellip; ' . substr($url, $l - $t);
		}
	} else {
		// else the code was specified as follows: [url=http://.../]Text[/url]
		$url = $attributes ['default'];
	}
	$local = bbcode_remap_url($url);
	$the_url = $local ? (BLOG_BASEURL . $url) : $url;
	// DMKE: uh?
	$content = $content;
	// Use the configured default unless the BBCode explicitly requests a target.
	$bbconf = plugin_getoptions('bbcode');
	$defaultTarget = !empty($bbconf ['url-new-window']) ? '_blank' : '';
	$targetValue = isset($attributes ['target']) ? (string) $attributes ['target'] : $defaultTarget;
	$relValue = isset($attributes ['rel']) ? trim((string) $attributes ['rel']) : '';
	if (strcasecmp($targetValue, '_blank') === 0 && !preg_match('/(?:^|\s)noopener(?:\s|$)/i', $relValue)) {
		$relValue = trim($relValue . ' noopener');
	}
	$rel = $relValue !== '' ? ' rel="' . plugin_bbcode_escape_html_attribute($relValue) . '"' : '';
	$target = $targetValue !== '' ? ' target="' . plugin_bbcode_escape_html_attribute($targetValue) . '"' : '';
	$extern = !$local ? ' class="externlink" title="' . $lang ['plugin'] ['bbcode'] ['go_to'] . ' ' . $the_url . '"' : '';
	return '<a' . $extern . ' href="' . $the_url . '"' . $rel . $target . '>' . $content . '</a>';
}

/**
 * Function to include images.
 *
 * @param string|null $action 'validate' or 'render'
 * @param array $attributes Array of tag attributes like 'alt', 'width', 'popup', etc.
 * @param string|null $content Content between tags (usually empty)
 * @param mixed $params Not used
 * @param mixed $node_object Not used
 * @return string|true Returns rendered HTML or true if validating
 */
function do_bbcode_img($action, $attributes, $content, $params, $node_object) {
	if ($action == 'validate') {
		return true;
	}

	// Lokale Caches und APCu-Check
	static $gi_local = array(); // getimagesize
	static $iptc_local = array(); // IPTC - Metadata
	static $scale_local = array(); // Result of bbcode_img_scale
	$apcu_on = function_exists('is_apcu_on') ? is_apcu_on() : false;

	if (!isset($attributes ['default'])) {
		return '[No valid img specified]';
	}
	$absolutepath = $actualpath = $attributes ['default'];
	// NWM: "images/" is interpreted as a keyword, and it is translated to the actual path of IMAGES_DIR
	$image_is_local = bbcode_remap_url($actualpath);
	$float = ' class="center"';
	$popup_start = '';
	$popup_end = '';

	$alt = $title = basename($actualpath);
	$useimageinfo = true; // use IPTC info

	if (isset($attributes ['alt'])) {
		$alt = wp_specialchars($attributes ['alt']);
		$useimageinfo = false;
	}

	if (isset($attributes ['title'])) {
		$title = wp_specialchars($attributes ['title']);
		$useimageinfo = false;
	}

	$img_size = array();
	// let's disable socket functions for remote files
	// slow remote servers may otherwise lockup the system
	if ($image_is_local) {
		$img_info = array();
		$mt = @filemtime($actualpath);
		$sz = @filesize($actualpath);
		$k = $actualpath . '|' . (string)$mt . '|' . (string)$sz;
		$ak_gi = 'fp:bbcode:imginfo:v1:' . md5($k);
		// getimagesize: lokal -> APCu -> origin
		if (isset($gi_local [$k])) {
			list($img_size, $img_info) = $gi_local [$k];
		} elseif ($apcu_on && ($tmp = @apcu_get($ak_gi))) {
			list($img_size, $img_info) = $tmp;
		} else {
			/** @var array{0?:int,1?:int,2?:int,3?:string,mime?:string,channels?:int,bits?:int}|false $img_size */
			$img_size = @getimagesize($actualpath, $img_info);
			if (!is_array($img_size)) {
				$img_size = array();
			}
			$gi_local [$k] = array($img_size, $img_info);
			if ($apcu_on) {
				@apcu_set($ak_gi, array($img_size, $img_info), 600);
			}
		}
		$absolutepath = BLOG_BASEURL . $actualpath;

		// IPTC: lokal -> APCu -> origin
		if ($useimageinfo && function_exists('iptcparse') && isset($img_size ['mime']) && $img_size ['mime'] === 'image/jpeg') {
			$ak_ip = 'fp:bbcode:iptc:v1:' . md5($k);
			$meta = null;
			if (isset($iptc_local [$k])) {
				$meta = $iptc_local [$k];
			} elseif ($apcu_on && ($tmp = @apcu_get($ak_ip))) {
				$meta = $tmp;
			} else {
				// tiffs won't be supported
				if (is_array($img_info) && isset($img_info ['APP13'])) {
					$iptc = @iptcparse($img_info['APP13']);
					$meta = array(
						'title' => !empty($iptc ['2#005'] [0]) ? wp_specialchars($iptc ['2#005'] [0]) : null,
						'alt' => isset($iptc ['2#120'] [0]) ? wp_specialchars($iptc ['2#120'] [0], 1) : null,
					);
				} else {
					$meta = array('title' => null, 'alt' => null);
				}
				$iptc_local [$k] = $meta;
				if ($apcu_on) {
					@apcu_set($ak_ip, $meta, 600);
				}
			}
			if (!empty($meta ['title'])) {
				$title = $meta ['title'];
			}
			if (array_key_exists('alt', $meta) && $meta ['alt'] !== null) {
				$alt = $meta ['alt'];
			} else {
				$alt = $title;
			}
		}
	}
	$orig_w = $width = isset($img_size [0]) ? $img_size [0] : 0;
	$orig_h = $height = isset($img_size [1]) ? $img_size [1] : 0;
	$thumbpath = null;
	// default: resize to 0, which means leaving it as it is, as width and hight will be ignored ;)
	$scalefact = 0;
	/**
	 * scale attribute has priority over width and height if scale is
	 * set popup is set to true automatically, unless it is explicitly
	 * set to false
	 */
	if (isset($attributes ['scale'])) {
		if (substr($attributes ['scale'], -1, 1) == '%') {
			// Format: NN%. We ignore %
			$val = substr($attributes ['scale'], 0, -1);
		} else {
			$val = $attributes ['scale'];
		}
		$scalefact = $val / 100.0;
		$width = (int) ($scalefact * $width);
		$height = (int) ($scalefact * $height);
	} elseif (isset($attributes ['width']) && isset($attributes ['height'])) {
		// if both width and height are set, we assume proportions are ok
		$width = (int) $attributes ['width'];
		$height = (int) $attributes ['height'];
	} elseif (isset($attributes ['width'])) {
		// if only width is set we calc proportions
		$scalefact = $orig_w ? ($attributes ['width'] / $orig_w) : 0;
		$width = (int) $attributes ['width'];
		$height = (int) ($scalefact * $orig_h);
	} elseif (isset($attributes ['height'])) {
		// if only height is set we calc proportions
		$scalefact = $orig_h ? ($attributes ['height'] / $orig_h) : 0;
		$height = (int) $attributes ['height'];
		$width = (int) ($scalefact * $orig_w);
	}
	if ($height < $orig_h) {
		$attributes ['popup'] = true;
	}
	if ($height != $orig_h) {
		// bbcode_img_scale_filter($actualpath, $img_props, $newsize)
		$sk = $actualpath . '|' . (string)$width . 'x' . (string)$height . '|' . (string)$orig_w . 'x' . (string)$orig_h . '|' . (isset($mt) ? (string)$mt : '') . '|' . (isset($sz) ? (string)$sz : '');
		if (isset($scale_local [$sk])) {
			$thumbpath = $scale_local [$sk];
		} else {
			$thumbpath = apply_filters('bbcode_img_scale', $actualpath, $img_size, array($width, $height));
			$scale_local [$sk] = $thumbpath;
		}
	}

	/**
	 * Calculating the "loading" attribute of the image.
	 * For details, see https://developer.mozilla.org/en-US/docs/Web/HTML/Element/img#attr-loading
	 * -> "lazy" is default (see https://developer.mozilla.org/en-US/docs/Web/Performance/Lazy_loading)
	 */
	$loadingValue = 'lazy';
	// Use img attribute value if explicitly set
	if (isset($attributes ['loading'])) {
		$loadingValue = $attributes ['loading'];
	}
	$loading = ' loading="' . $loadingValue . '"';

	// For popup
	if (isset($attributes ['popup']) && ($attributes ['popup'])) {
		$pop_width = $orig_w ? $orig_w : 800;
		$pop_height = $orig_h ? $orig_h : 600;

		$popup_start = $attributes ['popup'] == 'true' ? '<a title="' . $title . '" href="' . $absolutepath . '" class="bbcode-popup" data-width="' . $pop_width . '" data-height="' . $pop_height . '">' : '';
		$popup_end = $attributes ['popup'] == 'true' ? '</a>' : '';
	}
	$img_width = $width ? ' width="' . $width . '"' : '';
	$img_height = $height ? ' height="' . $height . '"' : '';
	if (isset($attributes ['float'])) {
		$float = ($attributes ['float'] == 'left' || $attributes ['float'] == 'right') ? ' class="float' . $attributes ['float'] . '"' : ' class="center"';
	}
	$src = $thumbpath ? (BLOG_BASEURL . $thumbpath) : $absolutepath;
	$pop = $popup_start ? '' : ' title="' . $title . '"';
	$img_style = plugin_bbcode_build_image_style($attributes, $image_is_local, $thumbpath);

	// Finally: Put together the whole img tag with all its attributes and return it
	return $popup_start . '<img src="' . $src . '" alt="' . $alt . '"' . $pop . $float . $img_width . $img_height . $img_style . $loading . '>' . $popup_end;
}

/**
 * Function for email links
 *
 * @param string $action
 * @param array $attributes
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return bool|string
 */
function do_bbcode_mail($action, $attributes, $content, $params, $node_object) {
	if ($action == 'validate') {
		// not used for now
		return true;
	}

	// obfuscation mode: decimal/hexadecimal ASCII randomly mixed
	$mode = 3;

	// the code was specified as follows: [mail]user@example.org[/mail]
	if (!isset($attributes ['default'])) {
		return "<a href=\"" . obfuscateEmailAddress("mailto:" . $content, $mode) . "\" class=\"maillink\">" . obfuscateEmailAddress($content, $mode) . "</a>";
	} else {
		// else the code was specified as follows: [mail=user@example.org]link text[/url]
		return "<a href=\"" . obfuscateEmailAddress("mailto:" . $attributes ['default'], $mode) . "\" class=\"maillink\">" . $content . "</a>";
	}
}

/**
 * Function for embedding videos
 *
 * @param string $action
 * @param array $attr
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return bool|string
 */
function do_bbcode_video($action, $attr, $content, $params, $node_object) {

	global $lang;

	static $lang_loaded = false;
	if (!$lang_loaded) {
		lang_load('plugin:bbcode');
		$lang_loaded = true;
	}

	if ($action == 'validate') {
		return true;
	}

	$vurl = parse_url($attr ['default']);
	if (isset($attr ['type'])) {
		$type = $attr ['type'];
	} else {
		// no host: must be local file
		if (!array_key_exists('host', $vurl)) {
			$type = 'html5';
		} else {
			// is it http://www.MYSITE.com or http://MYSITE.com ?
			$web = explode('.', $vurl ['host']);
			array_pop($web);
			$type = isset($web [1]) ? $web [1] : $web [0];
		}
	}

	// Check the [video] element's attributes width, height and float
	$width = isset($attr ['width']) ? plugin_bbcode_video_dimension($attr ['width'], '560') : '560';
	$height = isset($attr ['height']) ? plugin_bbcode_video_dimension($attr ['height'], '315') : '315';
	$floatClass = isset($attr ['float']) ? plugin_bbcode_video_float_class($attr ['float']) : 'nofloat';

	$query = array();
	if (array_key_exists('query', $vurl)) {
		$query = utils_kexplode($vurl ['query'], '=&');
	}
	$output = null;

	// Set the video source from YouTube and Vimeo to data-scr if the GDPR-video-embed plugin is active
	if (function_exists('plugin_gdprvideoembed_head')) {
		$src = 'data-src';
	} else {
		$src = 'src';
	}

	// We recognize different video providers by the given video URL.
	switch ($type) {
		// YouTube
		case 'youtube':
			$output = '<div class="responsive_bbcode_video">' . //
					'<iframe class="bbcode_video bbcode_video_youtube ' . $floatClass . '" ' . //
						$src . '="' . plugin_bbcode_escape_html_attribute('https://www.youtube-nocookie.com/embed/' . (isset($query ['v']) ? $query ['v'] : '')) . '" ' . //
						'width="' . $width . '" ' . //
						'height="' . $height . '" ' . //
						'allow="accelerometer; autoplay; fullscreen; encrypted-media; gyroscope; picture-in-picture">' . //
					'</iframe>' . //
				'</div>';
			break;
		// Vimeo
		case 'vimeo':
			$vid = isset($query ['sec']) ? $query ['sec'] : str_replace('/', '', $vurl ['path']);
			$output = '<div class="responsive_bbcode_video">' . //
					'<iframe class="bbcode_video bbcode_video_vimeo ' . $floatClass . '" ' . //
						$src . '="' . plugin_bbcode_escape_html_attribute('https://player.vimeo.com/video/' . $vid . '?dnt=1?color=' . $vid . '&title=0&byline=0&portrait=0') . '" ' . //
						'width="' . $width . '" ' . //
						'height="' . $height . '" ' . //
						'allow="autoplay; fullscreen">' . //
					'</iframe>' . //
				'</div>';
			break;
		// Facebook
		case 'facebook':
			$vid = isset($query ['sec']) ? $query ['sec'] : str_replace('/video/', '', $vurl ['path']);
			$output = '<div class="responsive_bbcode_video">' . //
					'<iframe class="bbcode_video bbcode_video_facebook ' . $floatClass . '" ' . //
						$src . '="' . plugin_bbcode_escape_html_attribute('https://www.facebook.com/plugins/video.php?' . //
						'width=' . $width . //
						'&height=' . $height . //
						'&href=https://www.facebook.com' . $vid . //
						'&show_text=false' . //
						'&t=0') . '" ' . //
						'width="' . $width . '" ' . //
						'height="' . $height . '" ' . //
						'frameborder="0" ' . //
						'scrolling="no" ' . //
						'allowfullscreen="allowfullscreen" ' . //
						'style="border: none; overflow: hidden" ' . //
						'allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share; fullscreen">' . //
					'</iframe>' . //
				'</div>';
			break;
		// Any video file that can be played with HTML5 <video> element
		case 'html5':
		default:
			// get the video path from the default attribute
			$videoPath = $attr ['default'];
			// if it's local ("attachs/video.mp4") ...
			$video_is_local = bbcode_remap_url($videoPath);
			if ($video_is_local) {
				// ... we need to prepend it with the blog base URL
				$videoPath = BLOG_BASEURL . $videoPath;
			}
			$output = '<div class="responsive_bbcode_video"><video class="bbcode_video bbcode_video_html5 ' . $floatClass . '" width="' . $width . '" height="' . $height . '" controls><source src="' . plugin_bbcode_escape_html_attribute($videoPath) . '">Your browser does not support the video tag</video></div>';
			break;
			// $output = null;
	}

	return $output;
}

/**
 * Function to return code
 *
 * @param string $action
 * @param array $attributes
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return bool|string
 */
function do_bbcode_code($action, $attributes, $content, $params, $node_object) {
	if ($action == 'validate') {
		return true;
	}
	$temp_str = (string)$content;

	// Normalize newlines (content may already contain <br> markers).
	$temp_str = str_replace(array("\r\n", "\r"), "\n", $temp_str);
	$temp_str = str_replace(array('<br />', '<br/>', '<br>'), "\n", $temp_str);
	$collapsed = preg_replace("/\n{2,}/", "\n", $temp_str);
	if ($collapsed !== null) {
		$temp_str = $collapsed;
	}

	/**
	 * If HTML is disabled, the post content was pre-escaped (wp_specialchars) on save.
	 * For code blocks we want to show the original characters again before we escape *everything*
	 * (with double-encoding) to prevent entities like "&cent;" being rendered as "¢".
	 */
	if (!BBCODE_ALLOW_HTML) {
		$temp_str = strtr($temp_str, array('&lt;' => '<', '&gt;' => '>', '&#038;' => '&'));
	}

	// Always escape the code block, including existing entities (double-encode).
	$temp_str = htmlspecialchars($temp_str, ENT_NOQUOTES, 'UTF-8', true);

	// Preserve indentation.
	$temp_str = str_replace("\t", '&nbsp;&nbsp;&nbsp;&nbsp;', $temp_str);
	$temp_str = str_replace(' ', '&nbsp;', $temp_str);
	$a = '';
	if (function_exists('plugin_syntaxhighlighter_foot') && function_exists('plugin_syntaxhighlighter_add')) {
		if (isset($attributes ['default'])) {
			$a = $attributes ['default'];
			$p = explode(':', $a);
			plugin_syntaxhighlighter_add($p [0]);
		}
	}
	if ($a) {
		$a = ' class="' . $a . '"';
	}
	return '<pre' . $a . '>' . $temp_str . '</pre>';
}

/**
 * Function to return html
 *
 * @param string $action
 * @param array $attributes
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return bool|string
 */
function do_bbcode_html($action, $attributes, $content, $params, $node_object) {
	if ($action == 'validate') {
		return true;
	}
	static $count = 0;
	// NWM: life is hell -___-'
	if (!isset($GLOBALS ['BBCODE_TEMP_HTML'])) {
		$GLOBALS ['BBCODE_TEMP_HTML'] = array();
	}
	$GLOBALS ['BBCODE_TEMP_HTML'] [$count] = $content;
	$str = '<!-- #HTML_BLOCK_' . $count . '# -->';
	$count++;
	return $str;
}

/**
 * Function to colorize text.
 *
 * @param string $action
 * @param array $attributes
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return bool|string
 */
function do_bbcode_color($action, $attributes, $content, $params, $node_object) {
	if ($action == 'validate') {
		return true;
	}
	$color = isset($attributes ['default']) ? $attributes ['default'] : '';
	return '<span style="color:' . plugin_bbcode_escape_html_attribute($color) . ';">' . $content . '</span>';
}

/**
 * Resolves the font family configured for the BBCode font tag.
 *
 * Empty or missing attributes fall back to the plugin default so that
 * [font]Text[/font] behaves like [font="Arial"]Text[/font].
 *
 * @param array $attributes
 * @return string
 */
function bbcode_get_font_family(array $attributes) {
	$fontFamily = array_key_exists('default', $attributes) ? trim((string) $attributes ['default']) : '';
	$fontFamily = $fontFamily !== '' ? $fontFamily : BBCODE_DEFAULT_FONT_FAMILY;
	$length = strlen($fontFamily);

	if ($length >= 2) {
		$firstCharacter = $fontFamily [0];
		$lastCharacter = $fontFamily [$length - 1];

		if (($firstCharacter === '"' && $lastCharacter === '"') || ($firstCharacter === "'" && $lastCharacter === "'")) {
			$fontFamily = trim(substr($fontFamily, 1, -1));
		}
	}

	return $fontFamily;
}

/**
 * Function to set font.
 *
 * @param string $action
 * @param array  $attributes
 * @param string $content
 * @param array  $params
 * @param object $node_object
 * @return bool|string
 */
function do_bbcode_font($action, $attributes, $content, $params, $node_object) {
	if ($action === 'validate') {
		return true;
	}

	return '<span style="font-family:' . htmlspecialchars(bbcode_get_font_family($attributes), ENT_QUOTES, 'UTF-8') . ';">' . $content . '</span>';
}

/**
 * Function to set font size.
 *
 * @param string $action
 * @param array $attributes
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return bool|string
 */
function do_bbcode_size($action, $attributes, $content, $params, $node_object) {
	if ($action == 'validate') {
		return true;
	}
	$size = isset($attributes ['default']) ? $attributes ['default'] : '';
	return '<span style="font-size:' . plugin_bbcode_escape_html_attribute($size) . ';">' . $content . '</span>';
}

/**
 * Function to align elements.
 *
 * @param string $action
 * @param array $attr
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return string
 */
function do_bbcode_align($action, $attr, $content, $params, $node_object) {
	$align = isset($attr ['default']) ? $attr ['default'] : '';
	return '<div style="text-align:' . plugin_bbcode_escape_html_attribute($align) . '">' . $content . '</div>';
}

/**
 * Function to make a list.
 *
 * @param string $action
 * @param array $attributes
 * @param string $content
 * @param mixed $params
 *        	Not used
 * @param mixed $node_object
 *        	Not used
 * @return bool|string
 */
function do_bbcode_list($action, $attributes, $content, $params, $node_object) {
	if ($action == 'validate') {
		return true;
	}
	if (isset($attributes ['default']) && $attributes ['default'] == '#') {
		$list = 'ol';
	} else {
		$list = 'ul';
	}
	return "<" . $list . ">" . $content . "</" . $list . ">";
}

/**
 * Initializes the BBCode parser.
 *
 * @return object
 */
function &plugin_bbcode_init() {
	static $bbcode = null;

	// have been here already - get outta here :)
	if (defined('BBCODE_INIT_DONE')) {
		return $bbcode;
	}

	// APCu cross-request reuse of parser
	$apcu_on = function_exists('is_apcu_on') ? is_apcu_on() : false;
	$apc_hit = false;
	$sig = null;
	if ($apcu_on) {
		$dir = plugin_getdir('bbcode');
		$sig = 'fp:bbcode:parser:v1:' . md5(implode('|', array(
			(int) (defined('BBCODE_ALLOW_HTML') ? BBCODE_ALLOW_HTML : 1),
			(int) (defined('BBCODE_MASK_ATTACHS') ? BBCODE_MASK_ATTACHS : 1),
			(int) (defined('BBCODE_URL_MAXLEN') ? BBCODE_URL_MAXLEN : 40),
			(string) @filemtime(__FILE__),
			(string) @filemtime($dir . '/inc/stringparser_bbcode.class.php'),
			(string) @filemtime($dir . '/inc/stringparser.class.php'),
			(string) PHP_VERSION_ID
		)));
		$hit = false;
		$val = @apcu_get($sig, $hit);
		if ($hit && $val instanceof StringParser_BBCode) {
			// Get base parser from cache, but do not mutate
			$bbcode = clone $val;
			$apc_hit = true;
		}
	}

	// get the BBCode parser
	if (!isset($bbcode)) {
		$bbcode = new StringParser_BBCode();
	}
	$bbcode->setGlobalCaseSensitive(false); // don't care about case sensitivity: img == IMG == Img
	$bbcode->setMixedAttributeTypes(true);

	/**
	 * Tags that are same in BBCode and HTML ([i]...[/i] => <i>...</i>)
	 */
	$bbcode_tags_simple = array(
		'b' => 'strong',
		'i' => 'em',
		'quote' => 'blockquote',
		'blockquote',
		'strong',
		'em',
		'ins',
		'del',
		'hr',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6'
		// u for underlined: see below
	);
	foreach ($bbcode_tags_simple as $key => $val) {
		if (!is_numeric($key)) {
			$bbtag = $key;
			$htmltag = $val;
		} else {
			$htmltag = $bbtag = $val;
		}
		$bbcode->addCode($bbtag, 'simple_replace', null, array(
			'start_tag' => "<" . $htmltag . ">",
			'end_tag' => "</" . $htmltag . ">"
		), 'inline', array(
			'listitem',
			'block',
			'inline',
			'link'
		), array());
		$bbcode->setCodeFlag($bbtag, 'closetag', BBCODE_CLOSETAG_MUSTEXIST);
	}

	/**
	 * other tags
	 */
	// underlined text
	$bbcode->addCode('u', 'simple_replace', null, array(
		'start_tag' => '<span style="text-decoration: underline">',
		'end_tag' => '</span>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());

	// colored text
	$bbcode->addCode('color', 'callback_replace', 'do_bbcode_color', array(
		'usecontent_param' => array(
			'default'
		)
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->setCodeFlag('color', 'closetag', BBCODE_CLOSETAG_MUSTEXIST);

	// sized text
	$bbcode->addCode('size', 'callback_replace', 'do_bbcode_size', array(
		'usecontent_param' => array(
			'default'
		)
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->setCodeFlag('size', 'closetag', BBCODE_CLOSETAG_MUSTEXIST);

	// Font-Face Tag
	$bbcode->addCode(
		'font',
		'callback_replace',
		'do_bbcode_font',
		array('usecontent_param' => array('default')),
		'inline',
		array('listitem', 'block', 'inline', 'link'),
		array()
	);
	$bbcode->setCodeFlag('font', 'closetag', BBCODE_CLOSETAG_MUSTEXIST);

	// code
	$bbcode->addCode('code', 'usecontent', 'do_bbcode_code', array(), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->setCodeFlag('code', 'closetag', BBCODE_CLOSETAG_MUSTEXIST);

	// plain html content
	$bbcode->addCode('html', 'usecontent', 'do_bbcode_html', array(), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->setCodeFlag('html', 'closetag', BBCODE_CLOSETAG_MUSTEXIST);

	// links
	$bbcode->addCode('url', 'callback_replace', 'do_bbcode_url', array(
		'usecontent_param' => array(
			'default',
			'new'
		)
	), 'link', array(
		'listitem',
		'block',
		'inline'
	), array(
		'link'
	));

	// images
	$bbcode->addCode('img', 'callback_replace_single', 'do_bbcode_img', array(
		'usecontent_param' => array(
			'default',
			'float',
			'alt',
			'popup',
			'width',
			'height',
			'title'
		)
	), 'image', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->setCodeFlag('img', 'closetag', 'BBCODE_CLOSETAG_FORBIDDEN');

	// email links
	$bbcode->addCode('mail', // tag name: this will go between square brackets
	'callback_replace', // type of action: we'll use a callback function
	'do_bbcode_mail', // name of the callback function
	array(
		'usecontent_param' => array(
			'default'
		)
	), // supported parameters: "default" is [acronym=valore]
	'inline', // type of the tag, inline or block, etc
	array(
		'listitem',
		'block',
		'inline',
		'link'
	), // type of elements in which you can use this tag
	array()); // type of elements where this tag CAN'T go (in this case, none, so it can go everywhere)
	$bbcode->setCodeFlag('mail', 'closetag', BBCODE_CLOSETAG_MUSTEXIST); // a closing tag must exist [/tag]

	// video
	$bbcode->addCode('video', 'callback_replace_single', 'do_bbcode_video', array(
		'usecontent_param' => array(
			'default',
			'float',
			'width',
			'height'
		)
	), 'image', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->setCodeFlag('video', 'closetag', 'BBCODE_CLOSETAG_FORBIDDEN');

	// unordered and ordered list
	$bbcode->addCode('list', 'callback_replace', 'do_bbcode_list', array(
		'start_tag' => '<ul>',
		'end_tag' => '</ul>'
	), 'list', array(
		'block',
		'listitem'
	), array());
	$bbcode->setCodeFlag('list', 'closetag', BBCODE_CLOSETAG_MUSTEXIST);
	$bbcode->setCodeFlag('list', 'paragraph_type', BBCODE_PARAGRAPH_BLOCK_ELEMENT);
	$bbcode->setCodeFlag('list', 'opentag.before.newline', BBCODE_NEWLINE_DROP);
	$bbcode->setCodeFlag('list', 'closetag.before.newline', BBCODE_NEWLINE_DROP);

	// list items
	$bbcode->addCode('*', 'simple_replace', null, array(
		'start_tag' => '<li>',
		'end_tag' => '</li>'
	), 'listitem', array(
		'list'
	), array());
	$bbcode->setCodeFlag('*', 'closetag', BBCODE_CLOSETAG_OPTIONAL);
	$bbcode->setCodeFlag('*', 'paragraphs', false);

	// aligned text
	$bbcode->addCode('align', 'callback_replace', 'do_bbcode_align', array(
		'usecontent_param' => array(
			'default'
		)
	), 'block', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());

	if ($apcu_on && isset($sig) && ($bbcode instanceof StringParser_BBCode) && !$apc_hit) {
		// Only persist unfiltered base
		@apcu_set($sig, $bbcode, 300);
	}

	// aaaand we're done!
	define('BBCODE_INIT_DONE', true);

	// Always apply extensions from other plugins
	$bbcode = apply_filters('bbcode_init', $bbcode);

	return $bbcode;
}

/**
 * Enter description here...
 *
 * @param string $text
 * @return string
 */
function BBCode($text) {
	// Request-local memoization for identical texts in the same request
	static $local = array();
	$h = md5((string)$text);
	if (isset($local [$h])) {
		return $local [$h];
	}
	$bbcode = &plugin_bbcode_init();
	$res = $bbcode->parse($text);
	$local [$h] = $res;
	return $res;
}

/**
 * Adds a Toolbar to admin panels write entry.
 *
 * @global $smarty
 */
function plugin_bbcode_init_toolbar() {
	global $smarty;
	$lang = lang_load('plugin:bbcode');
	$selection = $lang ['admin'] ['plugin'] ['bbcode'] ['editor'] ['selection'];

	// Caching
	$apcu_on = function_exists('is_apcu_on') ? is_apcu_on() : false;
	static $img_local = null, $att_local = null, $gal_local = null;

	$placeholder_value = '';

	// Get all available images (cached)
	if ($img_local === null) {
		$mtI = @filemtime(IMAGES_DIR);
		$ckI = 'fp:bbcode:toolbar:images:v1:' . md5(IMAGES_DIR . '|' . (string)$mtI);
		$list = $apcu_on ? @apcu_get($ckI) : null;
		if (!is_array($list)) {
			$indexerI = new fs_filelister(IMAGES_DIR);
			$list = array_filter($indexerI->getList(), function ($file) {
				// Exclude hidden files
				return substr(basename($file), 0, 1) !== '.';
			});
			// Sort by name
			usort($list, 'strnatcasecmp');
			if ($apcu_on) {
				@apcu_set($ckI, $list, 300);
			}
		}
		$img_local = $list;
	}
	$imageslist = $img_local;
	$imagesvalues = $img_local;
	array_unshift($imageslist, $selection);
	array_unshift($imagesvalues, $placeholder_value);
	$smarty->assign('images_list', $imageslist);
	$smarty->assign('images_values', $imagesvalues);

	// Get available galleries (cached) – only if PhotoSwipe's is_rss_feed() exists
	if ($gal_local === null) {
		$mtG = @filemtime(IMAGES_DIR);
		$ckG = 'fp:bbcode:toolbar:galleries:v1:' . md5(IMAGES_DIR . '|' . (string)$mtG);
		$list = $apcu_on ? @apcu_get($ckG) : null;
		if (!is_array($list)) {
			$list = array();
			if (@is_dir(IMAGES_DIR) && ($dh = @opendir(IMAGES_DIR))) {
				while (false !== ($filename = readdir($dh))) {
					if ($filename [0] === '.') {
						continue;
					}
					$path = IMAGES_DIR . $filename;
					if (@is_dir($path)) {
						$list [] = $filename;
					}
				}
				closedir($dh);
			}
			// Sort by name
			usort($list, 'strnatcasecmp');
			if ($apcu_on) {
				@apcu_set($ckG, $list, 300);
			}
		}
		$gal_local = $list;
	}
	$gallerieslist = $gal_local;
	$galleriesvalues = $gal_local;
	array_unshift($gallerieslist, $selection);
	array_unshift($galleriesvalues, $placeholder_value);
	$smarty->assign('galleries_list', $gallerieslist);
	$smarty->assign('galleries_values', $galleriesvalues);

	// Get all available attachments (cached)
	if ($att_local === null) {
		$mtA = @filemtime(ATTACHS_DIR);
		$ckA = 'fp:bbcode:toolbar:attachs:v1:' . md5(ATTACHS_DIR . '|' . (string)$mtA);
		$list = $apcu_on ? @apcu_get($ckA) : null;
		if (!is_array($list)) {
			$indexerA = new fs_filelister(ATTACHS_DIR);
			$list = array_filter($indexerA->getList(), function ($file) {
				// Exclude hidden files
				return substr(basename($file), 0, 1) !== '.';
			});
			// Sort by name
			usort($list, 'strnatcasecmp');
			if ($apcu_on) {
				@apcu_set($ckA, $list, 300);
			}
		}
		$att_local = $list;
	}
	$attachslist = $att_local;
	$attachsvalues = $att_local;
	array_unshift($attachslist, $selection);
	array_unshift($attachsvalues, $placeholder_value);
	$smarty->assign('attachs_list', $attachslist);
	$smarty->assign('attachs_values', $attachsvalues);
}

/**
 * Simplified codes for comments.
 *
 * @param string $text
 * @return string
 */
function plugin_bbcode_comment($text) {

	// Request-local and APCu caching of the comment parser
	static $bb = null;
	static $local = array();
	$h = md5((string)$text);
	if (isset($local [$h])) {
		return $local [$h];
	}
	$apcu_on = function_exists('is_apcu_on') ? is_apcu_on() : false;
	$key = null;
	if ($bb === null && $apcu_on) {
		$dir = plugin_getdir('bbcode');
		$key = 'fp:bbcode:commentparser:v1:' . md5(implode('|', array(
			(string) @filemtime(__FILE__),
			(string) @filemtime($dir . '/inc/stringparser_bbcode.class.php'),
			(string) @filemtime($dir . '/inc/stringparser.class.php'),
			(string) PHP_VERSION_ID
		)));
		$hit = false;
		$val = @apcu_get($key, $hit);
		if ($hit && $val instanceof StringParser_BBCode) {
			$bb = $val;
			$res = $bb->parse($text);
			$local [$h] = $res;
			return $res;
		}
	}

	$bbcode = new StringParser_BBCode();
	// If you set it to false the case-sensitive will be ignored for all codes
	$bbcode->setGlobalCaseSensitive(false);
	$bbcode->setMixedAttributeTypes(true);
	$bbcode->addCode('b', 'simple_replace', null, array(
		'start_tag' => '<strong>',
		'end_tag' => '</strong>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('strong', 'simple_replace', null, array(
		'start_tag' => '<strong>',
		'end_tag' => '</strong>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('i', 'simple_replace', null, array(
		'start_tag' => '<em>',
		'end_tag' => '</em>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('em', 'simple_replace', null, array(
		'start_tag' => '<em>',
		'end_tag' => '</em>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('ins', 'simple_replace', null, array(
		'start_tag' => '<ins>',
		'end_tag' => '</ins>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('u', 'simple_replace', null, array(
		'start_tag' => '<ins>',
		'end_tag' => '</ins>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('del', 'simple_replace', null, array(
		'start_tag' => '<del>',
		'end_tag' => '</del>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('strike', 'simple_replace', null, array(
		'start_tag' => '<del>',
		'end_tag' => '</del>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('blockquote', 'simple_replace', null, array(
		'start_tag' => '<blockquote><p>',
		'end_tag' => '</p></blockquote>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('quote', 'simple_replace', null, array(
		'start_tag' => '<blockquote><p>',
		'end_tag' => '</p></blockquote>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('pre', 'simple_replace', null, array(
		'start_tag' => '<pre>',
		'end_tag' => '</pre>'
	), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$bbcode->addCode('code', 'usecontent', 'do_bbcode_code', array(), 'inline', array(
		'listitem',
		'block',
		'inline',
		'link'
	), array());
	$res = $bbcode->parse($text);
	$bb = $bbcode;
	if ($apcu_on && $key) {
		@apcu_set($key, $bb, 300);
	}
	$local [$h] = $res;
	return $res;
}

/**
 * Modifier BBcode to HTML for comments
 */
function bbcode2html($html) {
	static $preg = null;
	static $previousNewWindow = null;
	$bbconf = plugin_getoptions('bbcode');
	$newWindow = !empty($bbconf ['url-new-window']);
	if ($preg === null || $previousNewWindow !== $newWindow) {
		$previousNewWindow = $newWindow;
		$urlTarget = $newWindow ? ' target="_blank"' : '';
		$urlRel = $newWindow ? 'external noopener' : 'external';
		$preg = array(
			// [url]
			'/(?<!\\\\)\[url(?::\w+)?\]www\.(.*?)\[\/url(?::\w+)?\]/si' => '<a href="https://www.\\1"' . $urlTarget . ' class="externlink" rel="' . $urlRel . '">\\1</a>',
			'/(?<!\\\\)\[url(?::\w+)?\](.*?)\[\/url(?::\w+)?\]/si' => '<a href="\\1"' . $urlTarget . ' class="externlink" rel="' . $urlRel . '">\\1</a>',
			'/(?<!\\\\)\[url(?::\w+)?=(.*?)?\](.*?)\[\/url(?::\w+)?\]/si' => '<a href="\\1"' . $urlTarget . ' class="externlink" rel="' . $urlRel . '">\\2</a>',
			// [list]
			'/(?<!\\\\)(?:\s*<br\s*\/?>\s*)?\[\*(?::\w+)?\](.*?)(?=(?:\s*<br\s*\/?>\s*)?\[\*|(?:\s*<br\s*\/?>\s*)?\[\/?list)/si' => '<li>\\1</li>',
		);
	}

	/**
	 * Convert list items first, then handle list wrappers with a stack so that
	 * ordered lists like [list=#]...[/list] close with </ol> (and not </ul>).
	 */
	$html = preg_replace(array_keys($preg), array_values($preg), $html);

	$stack = array();
	$pattern = '/(?<!\\\\)(?:\s*<br\s*\/?>\s*)?\[(\/)?list(?::(\w+))?(?:=([^\]]+))?\](?:\s*<br\s*\/?>\s*)?/i';

	$html = preg_replace_callback($pattern, function ($m) use (&$stack) {
		$isClose = !empty($m [1]);
		$type = isset($m [2]) ? strtolower((string) $m [2]) : '';
		$param = isset($m [3]) ? (string) $m [3] : null;

		if (!$isClose) {
			$isOrdered = false;

			// [list=#] / [list=1] / [list=a] (or any [list=...]) -> ordered
			if ($type === 'o') {
				$isOrdered = true;
			} elseif ($param !== null) {
				$isOrdered = true;
			}

			if ($isOrdered) {
				$stack[] = 'ol';
				return '<ol class="list-ordered">';
			}

			$stack[] = 'ul';
			return '<ul class="list-unordered">';
		}

		// Closing tag
		$desired = null;
		if ($type === 'o') {
			$desired = 'ol';
		} elseif ($type === 'u') {
			$desired = 'ul';
		}

		if (!empty($stack)) {
			$top = array_pop($stack);
			$close = $desired ? $desired : $top;
		} else {
			$close = $desired ? $desired : 'ul';
		}

		return ($close === 'ol') ? '</ol>' : '</ul>';
	}, $html);

	// If a user forgot to close a list, don't let it bleed into the next comment.
	while (!empty($stack)) {
		$close = array_pop($stack);
		$html .= ($close === 'ol') ? '</ol>' : '</ul>';
	}

	return $html;
}

/**
 * This is for [html] tag postprocess
 *
 * @param array $match Regex match array
 * @return string Cleaned HTML string
 */
function plugin_bbcode_undoHtmlCallback($match) {
	// builtin function (see core.wp-formatting)
	return clean_pre($match [1]);
}

/**
 * Enter description here...
 *
 * @param string $text
 * @return string
 */
function plugin_bbcode_undoHtml($text) {
	// return preg_replace_callback('|<!-- BEGOFHTML -->(.*)<!-- EOFHTML -->|sU', 'plugin_bbcode_undoHtmlCallback', $text);
	if (!isset($GLOBALS ['BBCODE_TEMP_HTML']) || !is_array($GLOBALS ['BBCODE_TEMP_HTML']) || !$GLOBALS ['BBCODE_TEMP_HTML']) {
		return $text;
	}
	$search = array();
	$replace = array();
	foreach ($GLOBALS ['BBCODE_TEMP_HTML'] as $n => $content) {
		$search [] = "<!-- #HTML_BLOCK_" . $n . "# -->";
		$replace [] = strtr((string)$content, array('&lt;' => '<', '&gt;' => '>'));
	}
	$text = str_replace($search, $replace, $text);
	$GLOBALS ['BBCODE_TEMP_HTML'] = array();
	return $text;
}

/**
 * Obfuscates the given email adress with the given mode.
 * Thanks for spam-me-not.php to Rolf Offermanns!
 * Spam-me-not in JavaScript: http://www.zapyon.de
 *
 * @param string $originalString
 *        	the email adress to obfuscate
 * @param int $mode
 *        	the mode (1: decimal ASCII; 2: hexadecimal ASCII; 3: decimal/hexadecimal ASCII randomly mixed)
 * @return string
 */
function obfuscateEmailAddress($originalString, $mode) {
	static $memo = array();
	$key = $mode . '|' . (string)$originalString;
	if (isset($memo [$key])) {
		return $memo [$key];
	}
	$apcu_on = function_exists('is_apcu_on') ? is_apcu_on() : false;
	$ak = 'fp:bbcode:obf:v1:' . md5($key);
	if ($apcu_on && ($mode === 1 || $mode === 2)) {
		$hit = false;
		$val = @apcu_get($ak, $hit);
		if ($hit) {
			$memo [$key] = $val;
			return $val;
		}
	}

	$encodedString = "";
	$nowCodeString = "";

	$originalLength = strlen($originalString);
	$encodeMode = $mode;

	for($i = 0; $i < $originalLength; $i++) {
		if ($mode == 3) {
			$encodeMode = rand(1, 2);
		}
		switch ($encodeMode) {
			case 1: // Decimal code
				$nowCodeString = "&#" . ord($originalString [$i]) . ";";
				break;
			case 2: // Hexadecimal code
				$nowCodeString = "&#x" . dechex(ord($originalString [$i])) . ";";
				break;
			default:
				return "ERROR: wrong encoding mode.";
		}
		$encodedString .= $nowCodeString;
	}

	$memo [$key] = $encodedString;

	if ($apcu_on && ($mode === 1 || $mode === 2) && strlen((string)$originalString) <= 256) {
		@apcu_set($ak, $encodedString, 7200); // 2h
	}

	return $encodedString;
}
?>
