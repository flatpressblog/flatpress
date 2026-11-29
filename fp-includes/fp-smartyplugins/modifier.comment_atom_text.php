<?php
/**
 * Convert filtered HTML text to a single XML text node in the Atom XHTML div.
 */
function smarty_modifier_comment_atom_text($text) {
	$text = fix_encoding_issues(trim((string) $text), 'UTF-8', null, false, true, false);
	$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	return htmlspecialchars($text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
}
?>
