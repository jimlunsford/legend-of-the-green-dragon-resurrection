<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// What home.php and the invitation (referral.php, signed out) share (Maintenance task 49).

require_once __DIR__ . '/commentary.php';

/**
 * One of the template's parts for these two pages. A host's own copy of an older template has none of them, so each one
 * it lacks is the safe frame's: the page stays whole, with no missing-part warning.
 *
 * @param array<string, string> $vals
 */
function resurrection_getting_in_part(string $name, array $vals): string {
	global $template;
	if (isset($template[$name])) return templatereplace($name, $vals);
	require_once __DIR__ . '/../src/Ui/SafeFrame.php';
	$out = \Resurrection\Ui\SafeFrame::parts()[$name];
	$replace = array();
	foreach ($vals as $key => $value) $replace['{' . $key . '}'] = $value;
	return strtr($out, $replace);
}

/** A translated text as plain text for HTML. */
function resurrection_getting_in_text(string $text): string {
	return htmlspecialchars(full_sanitize($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * The r of an invitation, only when it is text a login could be (resurrection_validate_account()'s shape): anything else
 * is passed on nowhere and names nobody.
 *
 * @param mixed $value
 */
function resurrection_invitation_login($value): ?string {
	return is_string($value) && preg_match('/\A[A-Za-z][A-Za-z0-9]{2,24}\z/', $value) === 1 ? $value : null;
}

/** An address that carries an invitation on: $page, with r when there is one. */
function resurrection_invitation_address(string $page, ?string $login): string {
	return $login === null ? $page : $page . '?r=' . rawurlencode($login);
}

/** The first lines of home and of the invitation. */
function resurrection_getting_in_lead(): string {
	return resurrection_getting_in_part('lead', array('text' => resurrection_getting_in_text(translate_inline(
		"A free fantasy game you play in your browser. Fight in the forest, train under the masters, and get strong enough to slay the Green Dragon."))));
}

/** The wide gold Create a Character link. */
function resurrection_getting_in_button(?string $login): string {
	return resurrection_getting_in_part('bigbutton', array(
		'link' => htmlspecialchars(resurrection_invitation_address('create.php', $login), ENT_QUOTES, 'UTF-8'),
		'text' => resurrection_getting_in_text(translate_inline("Create a Character")),
	));
}

/**
 * A player's portrait as the chat shows it (the bought one included), or the unknown portrait.
 *
 * @return array{src: string, alt: string, width: int, height: int}|null
 */
function resurrection_getting_in_portrait(int $acctid, string $race, string $name): ?array {
	return resurrection_comment_portrait($acctid, $race) ?? \Resurrection\Ui\Art::portrait('', $name);
}
