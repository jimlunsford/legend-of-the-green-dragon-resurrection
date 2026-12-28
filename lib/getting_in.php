<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// What home.php, the invitation (referral.php, signed out) and signing up (create.php) share (Maintenance tasks 49 and 50).

require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/commentary.php';

/**
 * One of the template's parts for these pages. A host's own copy of an older template has none of them, so each one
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
 * The r of an invitation, only when it is text a login could be (resurrection_login_valid()): anything else
 * is passed on nowhere and names nobody.
 *
 * @param mixed $value
 */
function resurrection_invitation_login($value): ?string {
	return is_string($value) && resurrection_login_valid($value) ? $value : null;
}

/** An address that carries an invitation on: $page, with r when there is one. */
function resurrection_invitation_address(string $page, ?string $login): string {
	return $login === null ? $page : $page . '?r=' . rawurlencode($login);
}

/** The first lines of home and of the invitation, and what a search engine reads of home (lib/public_pages.php). */
const RESURRECTION_FIRST_LINES = "A free fantasy game you play in your browser. Fight in the forest, train under the masters, and get strong enough to slay the Green Dragon.";

/** Those lines, as the two pages show them. */
function resurrection_getting_in_lead(): string {
	return resurrection_getting_in_part('lead', array('text' => resurrection_getting_in_text(translate_inline(RESURRECTION_FIRST_LINES))));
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

/**
 * Whether $online players fill the game: as many as maxonline allows, where it sets a limit. Home shows no sign-in form
 * then, and a new character is made but not signed in (create.php).
 */
function resurrection_game_full(int $online): bool {
	return !($online<getsetting("maxonline",0) || getsetting("maxonline",0)==0);
}

/**
 * How many players are online, taken again when the stored count is over a minute old, as home.php takes it. Home keeps its
 * own query: it is on the reviewed list in docs/RESCAN-TASK3-20261023.md. SigningUpTest holds the two to the same count.
 */
function resurrection_online_count(): int {
	if (abs((int)getsetting("OnlineCountLast", 0) - time()) <= 60) return (int)getsetting("OnlineCount", 0);
	$online = (int)db_query("SELECT count(acctid) AS c FROM " . db_prefix("accounts") . " WHERE locked=0 AND loggedin=1 AND laston>?", true,
		[date("Y-m-d H:i:s", time() - (int)getsetting("LOGINTIMEOUT", 900))])[0]['c'];
	savesetting("OnlineCount", $online);
	savesetting("OnlineCountLast", time());
	return $online;
}

/** The account of the player whose invitation a sign-up came with: 0 without one, or when r names nobody or a locked player. */
function resurrection_invitation_account(?string $login): int {
	if ($login === null) return 0;
	return (int)(db_query("SELECT acctid FROM " . db_prefix("accounts") . " WHERE login=? AND locked=0", true, [$login])[0]['acctid'] ?? 0);
}

/**
 * A page that says one thing and has one way on: the small page (resurrection_small_page(), lib/pageparts.php), for a
 * visitor. page_header() has been called; $title, when given, replaces the title it had.
 */
function resurrection_getting_in_say(string $text, string $label, string $address, ?string $title = null): never {
	if ($title !== null) page_header($title);
	output($text);
	resurrection_small_page();
	addnav($label, $address);
	page_footer();
	exit; // page_footer() always exits; this states it for the never return type.
}

/** What a visitor typed, for an attribute: escaped, and with no brace that a template part could take for a tag of its own. */
function resurrection_signup_typed(string $value): string {
	return str_replace(array('{', '}'), array('&#123;', '&#125;'), htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/** What is wrong with a field, in the player's words; the reasons are resurrection_signup_problems()'s (lib/accounts.php). */
function resurrection_signup_why(string $field, string $reason, string $name): string {
	return match ($field . ' ' . $reason) {
		'name shape' => translate_inline("Use 3 to 25 letters and numbers, starting with a letter."),
		'name word' => translate_inline("That name can't be used here. Try another."),
		'name taken' => sprintf_translate("%s is taken. Try another name.", $name),
		'pass1 short' => translate_inline("Too short. Use at least 12 characters. A short sentence works."),
		'pass1 long' => translate_inline("Too long. Use a shorter one."),
		'pass2 differs' => translate_inline("This isn't the same as the one above."),
		'email missing' => translate_inline("This game needs an email address."),
		'email invalid' => translate_inline("That doesn't look like an email address."),
		'sex none' => translate_inline("Pick one."),
	};
}

/** What stands over the form when fields are marked, by how many are. */
function resurrection_signup_marked(int $count): string {
	return translate_inline(match ($count) {
		1 => "Your character isn't made yet. Fix the one thing marked below, and type the password again.",
		2 => "Your character isn't made yet. Fix the two things marked below, and type the password again.",
		3 => "Your character isn't made yet. Fix the three things marked below, and type the password again.",
		4 => "Your character isn't made yet. Fix the four things marked below, and type the password again.",
		5 => "Your character isn't made yet. Fix the five things marked below, and type the password again.",
		default => "Your character isn't made yet. Fix what's marked below, and type the password again.",
	});
}

/**
 * The sign-up form (create.php), new or refused. $typed is what the visitor sent; only the name, the address and Female
 * or Male are read from it, never a password. $problems are the fields to mark (resurrection_signup_problems()). $say is
 * what stands over the form, as HTML; without it, marked fields are counted there.
 *
 * @param array<array-key, mixed> $typed
 * @param array<string, string> $problems
 * @param bool $needed whether the game needs an address
 * @param bool $confirmed whether a link to confirm it is mailed there
 */
function resurrection_signup_form(?string $invited, bool $needed, bool $confirmed, #[\SensitiveParameter] array $typed = [], array $problems = [], ?string $say = null): void {
	require_once __DIR__ . '/account_mail.php';
	$text = static fn (string $field): string => is_string($typed[$field] ?? null) ? $typed[$field] : '';
	if ($say === null && $problems !== []) $say = resurrection_getting_in_text(resurrection_signup_marked(count($problems)));
	if ($say !== null) rawoutput(resurrection_getting_in_part('formalert', array('text' => $say)));

	// A field's line under it: what is wrong with it, else its help, else nothing. The field is tied to the line there is.
	$note = static function (string $field, string $id, string $help = '') use ($problems, $text): array {
		$why = $problems[$field] ?? null;
		if ($why !== null) {
			return array(resurrection_getting_in_part('fieldwhy', array('id' => $id . '-note', 'text' => resurrection_getting_in_text(resurrection_signup_why($field, $why, $text('name'))))),
				' aria-invalid="true" aria-describedby="' . $id . '-note"');
		}
		if ($help === '') return array('', '');
		return array(resurrection_getting_in_part('fieldhelp', array('id' => $id . '-note', 'text' => resurrection_getting_in_text($help))), ' aria-describedby="' . $id . '-note"');
	};
	$field = static function (string $name, string $id, string $type, string $label, string $attributes, string $help = '') use ($note, $problems): string {
		list($line, $tied) = $note($name, $id, $help);
		return resurrection_getting_in_part('signupfield', array('bad' => isset($problems[$name]) ? ' rz-bad' : '', 'label' => resurrection_getting_in_text($label),
			'type' => $type, 'name' => $name, 'attributes' => $attributes . $tied, 'note' => $line, 'id' => $id));
	};
	$value = static fn (string $name): string => $text($name) === '' ? '' : ' value="' . resurrection_signup_typed($text($name)) . '"';

	rawoutput(resurrection_getting_in_part('signupstart', array(
		'action' => htmlspecialchars('create.php?op=create' . ($invited === null ? '' : '&r=' . rawurlencode($invited)), ENT_QUOTES, 'UTF-8'),
		'token' => resurrection_csrf_field('sign-up'))));
	rawoutput($field('name', 'create-name', 'text', translate_inline("Character Name"), $value('name') . ' maxlength="25" autocomplete="username" required',
		translate_inline("3 to 25 letters and numbers. Others see it.")));
	rawoutput($field('pass1', 'create-pass1', 'password', translate_inline("Password"), ' autocomplete="new-password" required',
		translate_inline("At least 12 characters. A short sentence works.")));
	rawoutput($field('pass2', 'create-pass2', 'password', translate_inline("Password, Again"), ' autocomplete="new-password" required'));
	$help = '';
	if ($confirmed) $help = translate_inline("A link to confirm it is mailed there. You can log in once it's confirmed.");
	elseif (resurrection_account_mail_on()) $help = translate_inline("The only way to reset a lost password.");
	rawoutput($field('email', 'create-email', 'email', translate_inline($needed ? "Email" : "Email (Optional)"),
		$value('email') . ' maxlength="128" autocomplete="email"' . ($needed ? ' required' : ''), $help));
	list($line, $tied) = $note('sex', 'create-sex');
	$checked = static fn (string $sex): string => $text('sex') === $sex ? ' checked' : '';
	rawoutput(resurrection_getting_in_part('signuppick', array('bad' => isset($problems['sex']) ? ' rz-bad' : '', 'attributes' => $tied,
		'label' => resurrection_getting_in_text(translate_inline("Your Character Is")),
		'female' => resurrection_getting_in_text(translate_inline("Female")), 'femalechecked' => $checked('1'),
		'male' => resurrection_getting_in_text(translate_inline("Male")), 'malechecked' => $checked('0'), 'note' => $line)));
	modulehook('create-form');
	rawoutput(resurrection_getting_in_part('signupend', array('button' => resurrection_getting_in_text(translate_inline("Create Your Character")),
		'link' => htmlspecialchars(resurrection_invitation_address('home.php', $invited), ENT_QUOTES, 'UTF-8'),
		'text' => resurrection_getting_in_text(translate_inline("Already have a character? Log in")))));
}
