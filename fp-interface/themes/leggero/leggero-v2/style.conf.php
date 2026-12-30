<?php
/**
 * Style Name: Leggero V2
 * Style URI: https://www.flatpress.org/
 * Description: Leggero, taken further: more contrast, clearer typography, and a responsive layout—a strong start for your own themes.
 * Version: 1.0.1
 * Author: NoWhereMan, Drudo, Marc Thibeault and Fraenkiman
 * Author URI: https://www.flatpress.org/
 */
$style ['name'] = 'leggero-v2';
$style ['author'] = 'NoWhereMan';
$style ['www'] = 'https://www.flatpress.org/';

$style ['version'] = '1.0.1';

// Keep the shared modules ahead of theme_head_stylesheet (priority 10).
if (function_exists('add_action')) {
	add_action('wp_head', static function () use ($style) {
		$random_hex = RANDOM_HEX;
		$base = theme_style_geturl($style ['name']) . 'res/';
		$files = array('common.css', 'globals.css');
		if (!defined('MOD_ADMIN_PANEL')) {
			$files[] = 'column.css';
		}
		foreach ($files as $file) {
			$href = utils_asset_ver($base . $file, $style ['version']);
			echo '<link nonce="' . $random_hex . '" media="screen" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" type="text/css" rel="stylesheet">' . "\n";
		}
	}, 9, 0);
}

$style ['style_def'] = 'style.css?style=' . $style ['version'];
$style ['style_admin'] = 'admin.css?admin=' . $style ['version'];
$style ['style_print'] = 'print.css?print=' . $style ['version'];
$style ['style'] = 'default';
?>
