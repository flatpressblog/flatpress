<?php
/**
 * Style Name: FlatMaas Revisited
 * Style URI: https://www.flatpress.org/
 * Description: The classic FlatPress look – a carefully modernized reissue of the former standard style.
 * Version: 0.709
 * Author: Drudo
 * Author URI: https://www.flatpress.org/
 */
$style ['name'] = 'flatmaas-rev';
$style ['author'] = 'NoWhereMan';
$style ['www'] = 'https://www.flatpress.org/';

$style ['version'] = '0.709';

// FlatPress adds the shared theme version separately.
$style ['style_def'] = 'style.css?style=' . $style ['version'];
$style ['style_admin'] = 'admin.css?admin=' . $style ['version'];
$style ['style_print'] = '../../leggero/res/print.css';
$style ['style'] = 'default';

// Load the shared rules before theme_head_stylesheet (priority 10).
if (function_exists('add_action')) {
	add_action('wp_head', static function () use ($style) {
		$url = theme_style_geturl($style ['name']) . 'res/common.css';
		$href = utils_asset_ver($url, (string)$style ['version']);
		echo '<link media="screen" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" type="text/css" rel="stylesheet">' . "\n";
	}, 9, 0);
}

// The header is rendered before BBCode. Mark only complete FlatMaas pages
// containing a video wrapper, so the layout also works without JavaScript.
if (isset($GLOBALS ['smarty']) && !defined('MOD_ADMIN_PANEL')) {
	$GLOBALS ['smarty']->registerFilter('output', static function ($html) {
		$body = strpos($html, '<body>');
		if ($body === false || strpos($html, '<div class="responsive_bbcode_video">', $body) === false) {
			return $html;
		}

		return substr_replace($html, '<body class="flatmaas-video">', $body, strlen('<body>'));
	}, 'flatmaas_video_layout');
}
?>
