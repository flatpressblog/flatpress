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

// Keep the section label available to screen readers in every style.
add_action('wp_head', static function () {
	$random_hex = RANDOM_HEX;
	$href = utils_asset_ver(theme_geturl() . 'headings.css');
	echo '<link nonce="' . $random_hex . '" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" rel="stylesheet">' . "\n";
}, 10, 0);

// Set the viewport for the bundled admin lists, selectors and editors.
if (defined('MOD_ADMIN_PANEL')) {
	add_action('admin_head', static function () {
		global $fp_config;
		if (!defined('ADMIN_PANEL') || !defined('ADMIN_PANEL_ACTION')) {
			return;
		}

		$style = $fp_config ['general'] ['style'] ?? '';
		if (!in_array($style, ['leggero', 'leggero-v2', 'flatmaas-rev', 'stringendo'], true)) {
			return;
		}

		$contentPanel = ADMIN_PANEL === 'entry' || ADMIN_PANEL === 'static';
		$editor = $contentPanel && ADMIN_PANEL_ACTION === 'write';
		$media = ADMIN_PANEL === 'uploader' && in_array(ADMIN_PANEL_ACTION, ['default', 'gallerycaptions', 'mediamanager'], true);
		$overview = $media || ($contentPanel && ADMIN_PANEL_ACTION === 'list') || (ADMIN_PANEL === 'themes' && in_array(ADMIN_PANEL_ACTION, ['default', 'style'], true)) || (ADMIN_PANEL === 'widgets' && ADMIN_PANEL_ACTION === 'default');

		if (!$editor && (!$overview || $style === 'stringendo')) {
			return;
		}

		// Stringendo supplies its own viewport.
		if ($style !== 'stringendo') {
			echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n";
		}

		$random_hex = RANDOM_HEX;
		// Keep the narrow-screen rules separate from the editor preview.
		if ($overview) {
			$href = utils_asset_ver(theme_geturl() . 'admin-viewport.css', SYSTEM_VER);
			echo '<link nonce="' . $random_hex . '" media="screen and (max-width: 771px)" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" rel="stylesheet">' . "\n";
			return;
		}

		if ($style !== 'stringendo') {
			add_filter('admin_body_class', static function ($classes) use ($style) {
				return $classes . ($style === 'flatmaas-rev' ? ' flatmaas-editor' : ' leggero-editor');
			}, 99);
		}

		$href = utils_asset_ver(theme_geturl() . 'stringendo/res/admin-preview.css', SYSTEM_VER);
		echo '<link nonce="' . $random_hex . '" media="screen" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" type="text/css" rel="stylesheet">' . "\n";
	}, 10, 0);
}

// register widgetsets
register_widgetset('right');
register_widgetset('left');
?>
