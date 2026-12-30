<?php
/**
 * Style Name: FlatMaas Revisited
 * Style URI: https://www.flatpress.org/
 * Description: The classic FlatPress look – a carefully modernized reissue of the former standard style.
 * Version: 0.710
 * Author: Drudo
 * Author URI: https://www.flatpress.org/
 */
$style ['name'] = 'flatmaas-rev';
$style ['author'] = 'NoWhereMan';
$style ['www'] = 'https://www.flatpress.org/';

$style ['version'] = '0.710';

// FlatPress adds the shared theme version separately.
$style ['style_def'] = 'style.css?style=' . $style ['version'];
$style ['style_admin'] = 'admin.css?admin=' . $style ['version'];
$style ['style_print'] = '../../leggero/res/print.css';
$style ['style'] = 'default';

// Load the shared rules before theme_head_stylesheet (priority 10).
if (function_exists('add_action')) {
	add_action('wp_head', static function () use ($style) {
		$random_hex = RANDOM_HEX;
		$url = theme_style_geturl($style ['name']) . 'res/common.css';
		$href = utils_asset_ver($url, (string)$style ['version']);
		echo '<link nonce="' . $random_hex . '" media="screen" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" type="text/css" rel="stylesheet">' . "\n";
	}, 9, 0);
}
?>
