<?php
/**
 * Theme Name: Leggero
 * Theme URI: http://www.flatpress.org/
 * Description: The standard theme from FlatPress – a piece of FlatPress history. Various styles from classic to modern: FlatMaas Revisited, Leggero, Leggero v2, and Stringendo – <a href="admin.php?p=themes&action=style">try them out</a> :).
 * Version: 0.705
 * Author: NoWhereMan and Drudo
 * Author URI: http://www.flatpress.org/
 */
$theme ['name'] = 'leggero';
$theme ['author'] = 'NoWhereMan and Drudo';
$theme ['www'] = 'https://www.flatpress.org/';
$theme ['description'] = 'Default FlatPress Theme. Brings a breathe of fresh mint air.';

$theme ['version'] = 0.705;

$theme ['style_def'] = 'style.css';
$theme ['style_admin'] = 'admin.css';

$theme ['default_style'] = 'stringendo';

// Other theme settings

// overrides default tabmenu
// and panel layout
remove_filter('admin_head', 'admin_head_action');

// Only these two styles need the responsive editor layout.
if (defined('MOD_ADMIN_PANEL')) {
	add_action('admin_head', static function () {
		global $fp_config;
		if (!defined('ADMIN_PANEL') || !defined('ADMIN_PANEL_ACTION') || ADMIN_PANEL_ACTION !== 'write' ||
				(ADMIN_PANEL !== 'entry' && ADMIN_PANEL !== 'static')) {
			return;
		}

		$style = $fp_config ['general'] ['style'] ?? '';
		if ($style === 'flatmaas-rev') {
			echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n";
			add_filter('admin_body_class', static function ($classes) {
				return $classes . ' flatmaas-editor';
			}, 99);
		} elseif ($style !== 'stringendo') {
			return;
		}

		$href = utils_asset_ver(theme_geturl() . 'stringendo/res/admin-preview.css', SYSTEM_VER);
		echo '<link media="screen" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" type="text/css" rel="stylesheet">' . "\n";
	}, 10, 0);
}

// register widgetsets
register_widgetset('right');
register_widgetset('left');
?>
