<?php
/**
 * Plugin Name: LastComments
 * Type: Block
 * Version: 1.1.4
 * Plugin URI: https://www.flatpress.org
 * Author: FlatPress
 * Author URI: https://www.flatpress.org
 * Description: Adds a widget, RSS and Atom feed that displays the latest comments. Part of the standard distribution.
 */
define('LASTCOMMENTS_CACHE_FILE', CACHE_DIR . 'lastcomments.tmp');
define('LASTCOMMENTS_MAX', 8);
define('LASTCOMMENTS_TRUNCATE_LENGTH', 64);

/**
 * Keep the order of the last published comments, not a second copy of their
 * text. Older installations may still have full rows in lastcomments.tmp.
 */
function plugin_lastcomments_index() {
	$raw = io_load_file_uncached(LASTCOMMENTS_CACHE_FILE);
	$rows = is_string($raw) ? @unserialize($raw, ['allowed_classes' => false]) : false;
	$index = [];
	if (is_array($rows)) {
		foreach ($rows as $row) {
			if (is_array($row) && isset($row ['entry'], $row ['id']) && is_string($row ['entry']) && is_string($row ['id'])) {
				$index [$row ['entry'] . ':' . $row ['id']] = ['entry' => $row ['entry'], 'id' => $row ['id']];
			}
		}
	}
	return array_slice($index, -LASTCOMMENTS_MAX, null, true);
}

/**
 * Resolve at most LASTCOMMENTS_MAX references once per request. Reload
 * after changes in this request, including edits that keep the same ID.
 */
function plugin_lastcomments_list($reset = false) {
	static $list = null;
	if ($reset) {
		$list = null;
		return [];
	}
	if ($list === null) {
		$list = [];
		foreach (plugin_lastcomments_index() as $ref) {
			$comment = comment_parse($ref ['entry'], $ref ['id'], true);
			if (!is_array($comment) || !isset($comment ['name'], $comment ['content'], $comment ['date'])) {
				continue;
			}
			$list [] = $ref + [
				'name' => $comment ['name'],
				'content' => $comment ['content'],
				'date' => $comment ['date'],
				'email' => $comment ['email'] ?? '',
				'url' => $comment ['url'] ?? ''
			];
		}
	}
	return $list;
}

function plugin_lastcomments_widget() {
	$list = plugin_lastcomments_list();

	$content = '<ul class="last-comments">';
	$subject = '';
	$entry = array();

	// Add string translation

	// Load plugin strings
	// They're located under plugin.PLUGINNAME/lang/LANGID/
	$lang = lang_load('plugin:lastcomments');

	// Initialize number of last comments
	$count = count($list);

	if ($count) {

		while ($arr = array_pop($list)) {
			$q = new FPDB_Query(array(
				'id' => $arr ['entry']
			), null);
			// First element of the array is dropped, as it is the ID, which
			// we already know
			@list (, $entry) = $q->getEntry();

			if (!$entry) {
				$count--;
				continue;
			}

			// Truncate comment for widget display
			$truncatedContent = comment_for_widget($arr ['content'], LASTCOMMENTS_TRUNCATE_LENGTH);

			$content .= '<li>
				<blockquote class="comment-quote" cite="comments.php?entry=' . $arr ['entry'] . '#' . $arr ['id'] . '">' . //
				'<p><a href="' . get_comments_link($arr ['entry']) . '#' . $arr ['id'] . '">' . wp_specialchars($entry ['subject']) . '</a></p>' . //
				'<strong>' . wp_specialchars($arr ['name']) . ':</strong> ' . wp_specialchars($truncatedContent) . //
				'</blockquote></li>' . "\n";
		}
		$subject = $lang ['plugin'] ['lastcomments'] ['last'] . ' ' . $count . ' ' . $lang ['plugin'] ['lastcomments'] ['comments'];
	}

	if (!$count) {
		$content .= '<li>' . $lang ['plugin'] ['lastcomments'] ['no_comments'] . '</li>';
		$subject = $lang ['plugin'] ['lastcomments'] ['no_new_comments'];
	}

	$content .= '</ul>';

	$entry ['subject'] = $subject;
	$entry ['content'] = $content;

	return $entry;
}

/**
 * Processes a comment for widget display, including truncation and BBCode conversion.
 *
 * @param string $content The raw comment content.
 * @param int $maxLength The maximum length for the visible text.
 * @return string The processed and truncated comment content.
 */
function comment_for_widget($content, $maxLength) {
	$cleanedText = clean_cmnt($content);
	return truncate_with_bbcode($cleanedText, $maxLength);
}

/**
 * Removes BBCode from text while preserving visible text and basic formatting.
 *
 * @param string $text The text containing BBCode.
 * @return string The cleaned text without BBCode and HTML tags.
 */
function clean_cmnt($text) {
	$text = remove_bb_code($text);
	return strip_tags($text);
}

function remove_bb_code($text) {
	// Remove all BBCode tags, except [...]
	$pattern = '/\[(?!\.\.\.)([^\]]+)\]/';
	return preg_replace($pattern, '', $text);
}

// Keep comment_post as the publication event, including moderation and
// cache rebuilds. Editing an older comment must never promote it.
function plugin_lastcomments_cache($entryid, $comment) {
	$id = $comment [0] ?? null;
	if (!is_string($id) || $id === '') {
		return false;
	}
	$index = plugin_lastcomments_index();
	$index [$entryid . ':' . $id] = ['entry' => $entryid, 'id' => $id];
	plugin_lastcomments_list(true);
	return io_write_file(LASTCOMMENTS_CACHE_FILE, serialize(array_slice(array_values($index), -LASTCOMMENTS_MAX)));
}

function plugin_lastcomments_reset() {
	plugin_lastcomments_list(true);
}

function plugin_lastcomments_deleted($entryid, $id) {
	plugin_lastcomments_list(true);
	$index = plugin_lastcomments_index();
	$key = $entryid . ':' . $id;
	if (isset($index [$key])) {
		unset($index [$key]);
		io_write_file(LASTCOMMENTS_CACHE_FILE, serialize(array_values($index)));
	}
}

/** Prepare current comments for both feeds. */
function plugin_lastcomments_rss() {
	global $smarty, $fp_config;

	$newlist = array();
	foreach (plugin_lastcomments_list() as $c) {
		$q = new FPDB_Query(array(
			'id' => $c ['entry']
		), null);
		@list (, $entry) = $q->getEntry();
		if (!$entry) {
			continue;
		}
		$c ['subject'] = $entry ['subject'] ?? 'Untitled Post';

		$c ['link'] = get_comments_link($c ['entry']);
		$c ['date'] = date('r', $c ['date']);

		$c ['formatted_date'] = strftime_replacement($fp_config ['locale'] ['dateformat'], $c ['date']);
		$c ['formatted_time'] = strftime_replacement($fp_config ['locale'] ['timeformat'], $c ['date']);

		$newlist [] = $c;
	}

	$smarty->assign('lastcomments_list', $newlist);

	// Return whether comments are found
	return !empty($newlist);
}

function plugin_lastcomments_rss_link() {
	return apply_filters('plugin_lastcomments_rss_link', plugin_lastcomments_def_rss_link());
}

function plugin_lastcomments_def_rss_link() {
	return BLOG_BASEURL . '?feed=lastcomments-rss2';
}

function plugin_lastcomments_atom_link() {
	return apply_filters('plugin_lastcomments_atom_link', plugin_lastcomments_def_atom_link());
}

function plugin_lastcomments_def_atom_link() {
	return BLOG_BASEURL . '?feed=lastcomments-atom';
}

// Use the feed list itself for the count, even before the widget renders.
function plugin_lastcomments_rsshead() {
	global $smarty;
	$lang = lang_load('plugin:lastcomments');

	// Ugly solution for #517: Type checking and validation for language strings
	$last_key = $lang ['plugin'] ['lastcomments'] ['last'] ?? '';
	$comments_key = $lang ['plugin'] ['lastcomments'] ['comments'] ?? '';

	if (is_array($last_key)) {
		$last_key = implode(', ', $last_key);
	}

	if (is_array($comments_key)) {
		$comments_key = implode(', ', $comments_key);
	}

	if (plugin_lastcomments_rss()) {
		$lastcomments_count = count($smarty->getTemplateVars('lastcomments_list'));
		echo '
			<link rel="alternate" type="application/rss+xml" title="' . htmlspecialchars($last_key) . ' ' . $lastcomments_count . ' ' . htmlspecialchars($comments_key) . ' | RSS 2.0" href="' . plugin_lastcomments_rss_link() . '">' . //
			'
			<link rel="alternate" type="application/atom+xml" title="' . htmlspecialchars($last_key) . ' ' . $lastcomments_count . ' ' . htmlspecialchars($comments_key) . ' | Atom 1.0" href="' . plugin_lastcomments_atom_link() . '">
		';
	}
}

/**
 * Function: plugin_lastcomments_rssinit
 *
 * Handles the initialization of RSS and Atom feeds for the latest comments.
 *
 * This function checks the `$_GET['feed']` parameter to determine if an RSS or Atom feed
 * is requested. If no comments are available, a 404 header is sent. Otherwise, the relevant
 * feed template is loaded and populated using Smarty with data from the comment cache.
 *
 * Feeds Supported:
 *   - RSS 2.0: Displayed using the `plugin.lastcomments-feed` template.
 *   - Atom: Displayed using the `plugin.lastcomments-atom` template.
 */
function plugin_lastcomments_rssinit() {
	global $smarty, $fp_config;

	if (isset($_GET ['feed']) && ($_GET ['feed'] == 'lastcomments-rss2' || $_GET ['feed'] == 'lastcomments-atom')) {

		if (!plugin_lastcomments_rss()) {
			// No comments available
			header("HTTP/1.0 404 Not Found");
			echo 'No comments available for the RSS feed.';
			exit();
		}

		$lang = lang_load('plugin:lastcomments');

		$lastcomments_count = count($smarty->getTemplateVars('lastcomments_list'));
		$dynamic_title = $lang ['plugin'] ['lastcomments'] ['last'] . ' ' . $lastcomments_count . ' ' . $lang ['plugin'] ['lastcomments'] ['comments'];

		// Register all Smarty modifier functions used by the feed-templates
		if (!isset($smarty->registered_plugins['modifier'] ['date'])) {
			$smarty->registerPlugin('modifier', 'date', 'date');
		}
		if (!isset($smarty->registered_plugins['modifier'] ['date_rfc3339'])) {
			$smarty->registerPlugin('modifier', 'date_rfc3339', 'theme_smarty_modifier_date_rfc3339');
		}
		if (!isset($smarty->registered_plugins['modifier'] ['fix_encoding_issues'])) {
			// This modifier converts characters such as Ã¤ to ä or &#8220; to “. See core.language.php
			$smarty->registerPlugin('modifier', 'fix_encoding_issues', 'fix_encoding_issues');
		}
		if (!isset($smarty->registered_plugins['modifier'] ['wp_specialchars'])) {
			$smarty->registerPlugin('modifier', 'wp_specialchars', 'wp_specialchars');
		}
		if (function_exists('BBCode')) {
			register_modifier_bbcode();
		}
		$smarty->registerPlugin('modifier', 'cmnt', 'smarty_modifier_cmnt');
		$smarty->registerPlugin('modifier', 'remove_bb_code', 'remove_bb_code');
		$smarty->registerPlugin('modifier', 'plugin_lastcomments_feed_title', 'plugin_lastcomments_feed_title');
		$smarty->registerPlugin('modifier', 'plugin_lastcomments_feed_comment_rss', 'plugin_lastcomments_feed_comment_rss');
		$smarty->registerPlugin('modifier', 'plugin_lastcomments_feed_comment_atom', 'plugin_lastcomments_feed_comment_atom');

		$smarty->assign('fp_config', $fp_config);
		$smarty->assign('flatpress', array(
			'lang' => $fp_config ['locale'] ['lang'] ?? '',
			'title' => $fp_config ['general'] ['title'] ?? '',
			'www' => $fp_config ['general'] ['www'] ?? '',
			'subtitle' => $fp_config ['general'] ['subtitle'] ?? '',
			'author' => $fp_config ['general'] ['author'] ?? '',
			'email' => $fp_config ['general'] ['email'] ?? '',
		));
		$smarty->assign('rss_link', plugin_lastcomments_rss_link());
		$smarty->assign('atom_link', plugin_lastcomments_atom_link());
		$smarty->assign('dynamic_title', $dynamic_title);

		if ($_GET ['feed'] == 'lastcomments-rss2') {
			header('Content-Type: application/rss+xml; charset=' . $fp_config ['locale'] ['charset']);
			$smarty->display('plugin:lastcomments/plugin.lastcomments-feed');
		} elseif ($_GET ['feed'] == 'lastcomments-atom') {
			header('Content-Type: application/atom+xml; charset=' . $fp_config ['locale'] ['charset']);
			$smarty->display('plugin:lastcomments/plugin.lastcomments-atom');
		}

		exit();
	}
}

/**
 * Function: smarty_modifier_cmnt
 *
 * A custom Smarty modifier used to modify or transform specific data within the template.
 *
 * This function allows applying transformations to template variables, such as generating
 * comment links. The modifier is registered globally in Smarty and can be used in feed
 * templates to dynamically generate URLs or apply other operations.
 *
 * Parameters:
 *   - $string: The input string or data.
 *   - $modifier_name: The name of the modifier to apply. For example, 'comments_link'.
 *
 * Returns:
 *   - Transformed string based on the specified modifier.
 */
function smarty_modifier_cmnt($string, $modifier_name) {
	if ($modifier_name === 'comments_link') {
		return get_comments_link($string);
	}
	return $string;
}

/**
 * Applies the standard title filter chain for LastComments feed titles.
 *
 * @param mixed $subject Raw entry title from the cache/query.
 * @return string Filtered title string.
 */
function plugin_lastcomments_feed_title($subject) {
	if (!is_string($subject) || $subject === '') {
		return '';
	}

	return (string) apply_filters('the_title', $subject);
}

/**
 * Applies the standard comment filter chain for LastComments RSS descriptions.
 *
 * @param mixed $content Raw comment content.
 * @return string Filtered comment HTML suitable for RSS descriptions.
 */
function plugin_lastcomments_feed_comment_rss($content) {
	if (!is_string($content) || $content === '') {
		return '';
	}

	return trim((string) apply_filters('comment_text', $content));
}

/**
 * Builds a plain-text Atom summary from the standard comment filter chain.
 *
 * @param mixed $content Raw comment content.
 * @return string Plain-text summary suitable for Atom.
 */
function plugin_lastcomments_feed_comment_atom($content) {
	$filtered = plugin_lastcomments_feed_comment_rss($content);
	if ($filtered === '') {
		return '';
	}

	$summary = strip_tags($filtered);
	$summary = preg_replace('/\s+/u', ' ', trim($summary));

	return is_string($summary) ? $summary : trim($filtered);
}

/**
 * Registers the BBCode modifier in Smarty.
 *
 * This function checks whether the `bbcode` modifier is already registered in the
 * global `$smarty` instance. If it is not registered, it ensures that the BBCode
 * parser is properly initialized and then registers the `BBCode` function as a 
 * Smarty modifier under the name `bbcode`.
 *
 * Usage:
 * - Call this function during plugin initialization or before rendering templates
 *   that require BBCode-to-HTML transformation.
 *
 * Important:
 * - The `ensure_bbcode_init()` function is called internally to ensure that the BBCode
 *   parser is initialized before registration.
 * - This function prevents duplicate registrations by checking the `registered_plugins`
 *   array in the global `$smarty` instance.
 */
function register_modifier_bbcode() {
	global $smarty;

	if (isset($smarty->registered_plugins['modifier']['bbcode'])) {
		return;
	}

	ensure_bbcode_init();
	$smarty->registerPlugin('modifier', 'bbcode', 'BBCode');
}

/**
 * Ensures the BBCode parser is properly initialized.
 *
 * This function checks whether the BBCode parser has already been initialized
 * by verifying the `BBCODE_INIT_DONE` constant. If not, it calls `plugin_bbcode_init()`
 * to initialize the parser.
 *
 * Usage:
 * - Call this function before attempting to use the BBCode parser or registering
 *   the BBCode modifier in Smarty.
 *
 * Important:
 * - This function does not return the BBCode parser instance. If you need the
 *   parser instance, you should directly call `plugin_bbcode_init()`.
 */
function ensure_bbcode_init() {
	if (!defined('BBCODE_INIT_DONE') || !BBCODE_INIT_DONE) {
		plugin_bbcode_init();
	}
}

/**
 * Shortens the visible text with BBCode and removes incomplete BBCode tags.
 *
 * @param string $content The complete text with BBCode and HTML.
 * @param int $maxLength Maximum visible length of the text.
 * @return string The shortened text with complete BBCode and HTML.
 */
function truncate_with_bbcode($content, $maxLength) {
	// Extract visible text without BBCode and HTML
	$plainText = strip_tags(remove_bb_code($content));

	// If visible text is longer than permitted, shorten it
	if (strlen($plainText) > $maxLength) {
		$visibleText = substr($plainText, 0, $maxLength);
		$htmlSafeContent = '';
		$visibleCharCount = 0;
		$insideTag = false;
		$insideBBCode = false;
		$bbcodeStack = [];

		// Run through the original text and build the shortened HTML/BBCode text
		for ($i = 0; $i < strlen($content); $i++) {
			$char = $content [$i];

			if ($char === '<') {
				// Start of an HTML tag
				$insideTag = true;
			} elseif ($char === '>') {
				// End of an HTML tag
				$insideTag = false;
			} elseif ($char === '[') {
				// Start of a BBCode tag
				$insideBBCode = true;
			} elseif ($char === ']') {
				// End of a BBCode tag
				$insideBBCode = false;

				// Process BBCode tag
				$bbcodeTag = substr($content, strrpos($htmlSafeContent, '['));
				if (strpos($bbcodeTag, '/') === 1) {
					// Closing tag, remove from stack
					$tag = trim($bbcodeTag, '[]/');
					if (($key = array_search($tag, $bbcodeStack)) !== false) {
						unset($bbcodeStack [$key]);
					}
				} else {
					// Opening tag, add to stack
					$tag = trim($bbcodeTag, '[]');
					$bbcodeStack [] = $tag;
				}
			}

			if (!$insideTag && !$insideBBCode && $char !== '<' && $char !== '>') {
				$visibleCharCount++;
			}

			$htmlSafeContent .= $char;

			// End the setup when visible characters reach the limit
			if ($visibleCharCount >= $maxLength) {
				break;
			}
		}

		// Remove incomplete BBCode tags
		foreach (array_reverse($bbcodeStack) as $unmatchedTag) {
			$htmlSafeContent = preg_replace('/\[' . preg_quote($unmatchedTag, '/') . '[^\]]*\]/', '', $htmlSafeContent);
		}

		return $htmlSafeContent . ' [...]';
	}

	// No shortening required
	return $content;
}

add_action('comment_post', 'plugin_lastcomments_cache', 0, 2);
add_action('comment_saved', 'plugin_lastcomments_reset', 0, 0);
add_action('comment_deleted', 'plugin_lastcomments_deleted', 0, 2);
add_action('init', 'plugin_lastcomments_rssinit', 20);
add_action('wp_head', 'plugin_lastcomments_rsshead');
register_widget('lastcomments', 'LastComments', 'plugin_lastcomments_widget');
?>
