<?php
// Turn off all error reporting
error_reporting(0);

header('Content-Type: text/css; charset=utf-8');

// PHP4.1.0 or later supported
if (phpversion() >= "4.1.0") {
	extract($_GET, EXTR_SKIP);
}

// load language file
require_once __DIR__ . '/../../../defaults.php';

if (!defined('ABS_PATH')) {
	define('ABS_PATH', realpath(__DIR__ . '/../../../') . '/');
}
if (!defined('CONFIG_DIR')) {
	define('CONFIG_DIR', 'fp-content/config/');
}
if (!defined('PLUGINS_DIR')) {
	define('PLUGINS_DIR', 'fp-plugins/');
}

$configFile = ABS_PATH . CONFIG_DIR . 'settings.conf.php';
if (is_readable($configFile)) {
	require_once $configFile;
} else {
	$fp_config = [];
}

$langId = isset($fp_config ['locale'] ['lang']) ? $fp_config ['locale'] ['lang'] : 'en-us';

$langFile = ABS_PATH . PLUGINS_DIR . 'gdprvideoembed/lang/lang.' . $langId . '.php';
if (!file_exists($langFile)) {
	$langFile = ABS_PATH . PLUGINS_DIR . 'gdprvideoembed/lang/lang.en-us.php';
}
if (is_readable($langFile)) {
	require_once $langFile;
}
$cssVars = get_defined_vars();
$cssLang = isset($cssVars ['lang']) && is_array($cssVars ['lang']) ? $cssVars ['lang'] : array();
$pluginLang = isset($cssLang ['plugin']) && is_array($cssLang ['plugin']) ? $cssLang ['plugin'] : array();
$gdprvideoembedLang = isset($pluginLang ['gdprvideoembed']) && is_array($pluginLang ['gdprvideoembed']) ? $pluginLang ['gdprvideoembed'] : array();
$noscript_1 = isset($gdprvideoembedLang ['noscript_1']) ? (string)$gdprvideoembedLang ['noscript_1'] : '';
$noscript_2 = isset($gdprvideoembedLang ['noscript_2']) ? (string)$gdprvideoembedLang ['noscript_2'] : '';
$noscript_3 = isset($gdprvideoembedLang ['noscript_3']) ? (string)$gdprvideoembedLang ['noscript_3'] : '';
?>
/**
 * Name: GDPR video embed
 * Module: ggdpr-video-embed.css
 * Plugin URI: https://www.flatpress.org
 * Author: Fraenkiman
 * Author URI: https://frank-web.dedyn.io
 */

/* The consent placeholder inherits the embed's pixel width from JavaScript. */
.responsive_bbcode_video > article.video-responsive_bbcode_video,
.responsive_bbcode_video > iframe {
	box-sizing: border-box;
	max-width: 100%;
}

.responsive_bbcode_video iframe { display: inline-block }

.responsive_bbcode_video iframe[data-src] {
	background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg"><text text-anchor="middle" alignment-baseline="central" y="50%" font-size="1em" fill="black"><tspan x="50%" dy="-1.5em"><?php echo rawurlencode(htmlspecialchars($noscript_1, ENT_QUOTES | ENT_XML1, 'UTF-8')); ?></tspan><tspan x="50%" dy="1.5em"><?php echo rawurlencode(htmlspecialchars($noscript_2, ENT_QUOTES | ENT_XML1, 'UTF-8')); ?></tspan><tspan x="50%" dy="1.5em"><?php echo rawurlencode(htmlspecialchars($noscript_3, ENT_QUOTES | ENT_XML1, 'UTF-8')); ?></tspan></text></svg>');
}

.responsive_bbcode_video,
.responsive_bbcode_video iframe[data-src] {
	position: relative;
	margin: 0 auto; /* einfügen */
	background-color: transparent;
	color: #333
}

.responsive_bbcode_video iframe[data-src] {
	border: 1px solid #ccc;
	border-radius: 3px
}

@media (max-width: 719px) {
	.responsive_bbcode_video {
		padding-bottom: unset !IMPORTANT;
		overflow: unset !IMPORTANT;
		height: auto !IMPORTANT;
		aspect-ratio: 1.777 / 1
	}
}

.responsive_bbcode_video strong {
	display: block;
	text-align: center;
	font-size: 1em;
	margin: 0.5em 0;
	white-space: nowrap;
	position: absolute;
	left: 50%;
	transform: translateX(-50%)
}

.responsive_bbcode_video div {
	position: absolute;
	width: calc(100% - 1em);
	top: 2em;
	bottom: 5em;
	overflow-y: auto;
	margin: 0.5em;
	background-color: #efefef;
	color: #333;
	scrollbar-width: thin;
	scrollbar-color: #ccc #eee;
	border: 1px solid #ccc;
	border-radius: 3px
}

.responsive_bbcode_video p {
	font-size: 0.8em;
	margin: 0 0 1em;
	text-align: left;
	padding: 0 0 0 6px
}

.responsive_bbcode_video a { color: inherit; background-color: transparent }

.responsive_bbcode_video .video-link {
	display: block;
	white-space: nowrap;
	font-size: 0.8em;
	margin: 0;
	position: absolute;
	left: 50%;
	bottom: 4.5em;
	transform: translateX(-50%)
}

.responsive_bbcode_video button {
	cursor: pointer;
	display: block;
	height: 2.25em;
	text-align: left;
	margin: 0;
	position: absolute;
	left: 50%;
	bottom: 1em;
	transform: translateX(-50%)
}
