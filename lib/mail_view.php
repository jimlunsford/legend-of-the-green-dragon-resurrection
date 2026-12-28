<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/*
 * The mail's pages (Maintenance task 70, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "Your mail"): your letters, one
 * of them, the ones to delete, who a letter is for and writing it. Each is a paper (paper_header(), lib/pageparts.php): a page
 * in the game's frame, outside forced navigation. The markup is this file's, not the template's, so that a host's own copy of
 * an older template has it too. (Phase 5 task 11 drew these pages as a window's, with tabs.)
 */

require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/../src/Security/MailContent.php';

/** How many letters a page of "Pick Letters to Delete" has: as many as one press may name. */
const RESURRECTION_MAIL_PICK = 100;

/**
 * Translated text without its colour, bold and italic codes, escaped for HTML. With $breaks, each `n inside the text
 * becomes a line break (leading and trailing ones are dropped).
 *
 * @param string $text
 * @param bool $breaks
 * @return string
 */
function resurrection_mail_plain($text, $breaks = false){
	$text = (string)$text;
	if (!$breaks) return resurrection_plain_text($text);
	$lines = array_map(
		fn ($line) => htmlspecialchars(trim(full_sanitize($line)), ENT_QUOTES, 'UTF-8'),
		explode('`n', trim($text))
	);
	return implode('<br>', array_filter($lines, fn ($line) => $line !== ''));
}

/**
 * A row with the game's own words translated: the new day lists its letters by it (lib/newday_page.php), and the mail's pages
 * read it through resurrection_mail_told(), which leaves the sender to them. The name it gives the game's own is "System".
 *
 * @param array<string, mixed> $row
 * @param list<string> $fields the stored fields to translate on the game's own mail
 * @return array<string, mixed>
 */
function resurrection_mail_row(array $row, array $fields){
	if ((string)$row['msgfrom'] === '0') {
		$row['name'] = translate_inline('`i`^System`0`i');
		foreach ($fields as $field) {
			$payload = \Resurrection\Security\MailContent::stored($row[$field]);
			if ($payload !== null) $row[$field] = call_user_func_array('sprintf_translate', $payload);
		}
	} elseif (!ctype_digit((string)$row['msgfrom'])) {
		$row['name'] = $row['msgfrom'];
	}
	return $row;
}

/** Plain text, escaped. */
function resurrection_mail_escape(string $text): string {
	return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** A text of these pages, translated, without the codes a host's translation may have, escaped. */
function resurrection_mail_text(string $text): string {
	return resurrection_plain_text(translate_inline($text));
}

/** The title and the way out of a page inside the mail. */
function resurrection_mail_page(string $title): void {
	paper_header($title);
	resurrection_way_out('mail.php', 'Your Mail');
}

// ---------------------------------------------------------------------------------------------------------------------
// A letter: who wrote it, when, and what it says.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A page of the player's letters, in Your Mail's order (lib/mail/case_default.php), each with its sender's name and race as
 * they are now.
 *
 * @return list<array<string, mixed>>
 */
function resurrection_mail_letters(int $from, int $count): array {
	global $session;
	$rows = db_query('SELECT m.messageid,m.msgfrom,m.subject,m.sent,m.seen,a.name,a.race FROM ' . db_prefix('mail') . ' AS m LEFT JOIN ' . db_prefix('accounts')
		. ' AS a ON a.acctid=m.msgfrom WHERE m.msgto=? ORDER BY m.seen ASC, m.sent DESC, m.messageid DESC LIMIT ?,?', true, [(int)$session['user']['acctid'], $from, $count]);
	return array_map(static fn (array $row): array => resurrection_mail_told($row, ['subject']), $rows);
}

/**
 * The player's letter of that number, or null.
 *
 * @return array<string, mixed>|null
 */
function resurrection_mail_one(int $id): ?array {
	global $session;
	$rows = db_query('SELECT m.*,a.name,a.race FROM ' . db_prefix('mail') . ' AS m LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=m.msgfrom WHERE m.msgto=? AND m.messageid=?',
		true, [(int)$session['user']['acctid'], $id]);
	return $rows === [] ? null : resurrection_mail_told($rows[0], ['subject', 'body']);
}

/**
 * A letter with the game's own words translated for the one who reads them; a player's never are. The sender's name stays as
 * the account has it.
 *
 * @param array<string, mixed> $row
 * @param list<string> $fields
 * @return array<string, mixed>
 */
function resurrection_mail_told(array $row, array $fields): array {
	return ['name' => $row['name']] + resurrection_mail_row($row, $fields);
}

/** How many letters the player has. */
function resurrection_mail_count(): int {
	global $session;
	return (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('mail') . ' WHERE msgto=?', true, [(int)$session['user']['acctid']])[0]['n'];
}

/**
 * A letter's subject as plain text.
 *
 * @param array<string, mixed> $row
 */
function resurrection_mail_subject_words(array $row): string {
	$subject = trim((string)full_sanitize((string)$row['subject']));
	return $subject !== '' ? $subject : trim((string)full_sanitize(translate_inline('`i(No Subject)`i')));
}

/**
 * Who a letter is from: the name, plain, their picture as HTML, whether it is the game itself, and whether it is a player who
 * is still there. A Game Master who wrote under another name has that name and the game's star.
 *
 * @param array<string, mixed> $row
 * @return array{name: string, picture: string, game: bool, player: bool}
 */
function resurrection_mail_sender(array $row): array {
	require_once __DIR__ . '/../src/Ui/Art.php';
	$from = (string)$row['msgfrom'];
	$game = $from === '0' || trim($from) === '';
	if ($game || !ctype_digit($from)) {
		$star = \Resurrection\Ui\Art::icon('experience');
		return ['name' => $game ? translate_inline('The game') : trim((string)full_sanitize($from)), 'game' => $game, 'player' => false,
			'picture' => $star === null ? resurrection_mail_no_picture() : '<img src="' . resurrection_mail_escape($star['src']) . '" alt="" width="' . $star['width'] . '" height="' . $star['height'] . '">'];
	}
	if (($row['name'] ?? null) === null) return ['name' => translate_inline('A player who is gone'), 'picture' => resurrection_mail_no_picture(), 'game' => false, 'player' => false];
	return ['name' => trim((string)full_sanitize((string)$row['name'])), 'picture' => resurrection_mail_portrait((int)$from, (string)($row['race'] ?? '')), 'game' => false, 'player' => true];
}

/** The empty frame of a player without a portrait. */
function resurrection_mail_no_picture(): string {
	return '<span class="rz-who-none" aria-hidden="true"></span>';
}

/** A player's portrait as every list of players has it; the name stands beside it, so it says nothing of its own. */
function resurrection_mail_portrait(int $acctid, string $race): string {
	$art = resurrection_comment_portrait($acctid, $race);
	return $art === null ? resurrection_mail_no_picture()
		: '<img src="' . resurrection_mail_escape($art['src']) . '" alt="" width="' . (int)$art['width'] . '" height="' . (int)$art['height'] . '" loading="lazy">';
}

/**
 * When a letter was sent, by the player's own hours as the chat's Real Time has them, in a time element with the exact time:
 * "6:09 pm" today, "Yesterday", then "Dec 24", with its year when it is another one. With $whole, on the letter's own page,
 * the hour stands beside the day.
 */
function resurrection_mail_when(string $sent, bool $whole = false): string {
	global $session;
	$stamp = strtotime($sent);
	if ($stamp === false) return '';
	$offset = (int)(round((float)($session['user']['prefs']['timeoffset'] ?? 0), 1) * 3600);
	$then = $stamp + $offset;
	$today = date('Y-m-d', time() + $offset);
	$hour = date('g:i a', $then);
	$day = date('Y-m-d', $then);
	if ($day === $today) $words = $hour;
	else {
		$words = $day === date('Y-m-d', strtotime($today . ' -1 day')) ? translate_inline('Yesterday', 'datetime')
			: translate_inline(date('M', $then), 'datetime') . ' ' . date(date('Y', $then) === substr($today, 0, 4) ? 'j' : 'j, Y', $then);
		if ($whole) $words .= ', ' . $hour;
	}
	return '<time datetime="' . date('c', $stamp) . '">' . resurrection_plain_text($words) . '</time>';
}

/**
 * What a row says: the picture, the subject, who wrote it and when, and "New" on an unread one.
 *
 * @param array<string, mixed> $row
 */
function resurrection_mail_row_inside(array $row): string {
	$sender = resurrection_mail_sender($row);
	return $sender['picture'] . '<span class="rz-letter-text"><b>' . resurrection_mail_escape(resurrection_mail_subject_words($row)) . '</b> <small><span>' . resurrection_mail_escape($sender['name'])
		. ' &middot;</span> ' . resurrection_mail_when((string)$row['sent']) . '</small></span>' . ($row['seen'] ? '' : ' <span class="rz-letter-mark">' . resurrection_mail_text('New') . '</span>');
}

/** A line that says why nothing was done, at the top of the page. */
function resurrection_mail_why(string $why): void {
	if ($why !== '') rawoutput(resurrection_getting_in_part('formalert', ['text' => resurrection_mail_escape($why)]));
}

// ---------------------------------------------------------------------------------------------------------------------
// The pages.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Your Mail. $links are what a module added to the `mailfunctions` hook, each [address, words].
 *
 * @param list<array<string, mixed>> $letters
 * @param list<array{0: string, 1: string}> $links
 */
function resurrection_mail_inbox(array $letters, array $links): void {
	global $session;
	resurrection_tab_title(translate_inline('Ye Olde Poste Office'));
	paper_header('Your Mail');
	// 1.1.2: a text a page left for the mail, once.
	if (($session['message'] ?? '') !== '') output($session['message']);
	$session['message'] = '';
	rawoutput('<div class="rz-mailbar"><a href="mail.php?op=address" class="' . resurrection_button_class(true) . '">' . resurrection_mail_text('Write a Letter') . '</a></div>');
	if ($letters === []) rawoutput('<p class="rz-mail-empty">' . resurrection_mail_text('`iAww, you have no mail, how sad.`i') . '</p>');
	else {
		$html = '';
		foreach ($letters as $row) {
			$html .= '<li><a class="rz-letter' . ($row['seen'] ? '' : ' rz-letter-new') . '" href="mail.php?op=read&amp;id=' . (int)$row['messageid'] . '">' . resurrection_mail_row_inside($row) . '</a></li>';
		}
		rawoutput('<ul class="rz-letters">' . $html . '</ul><div class="rz-daybar"><a href="mail.php?op=pick" class="' . resurrection_button_class() . '">' . resurrection_mail_text('Pick Letters to Delete') . '</a></div>');
	}
	rawoutput('<p class="rz-hint">' . resurrection_mail_rules() . '</p>');
	$html = '';
	foreach ($links as [$link, $words]) $html .= '<li><a href="' . htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false) . '">'
		. htmlspecialchars(trim((string)full_sanitize($words)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false) . '</a></li>';
	if ($html !== '') rawoutput('<ul class="rz-also rz-mail-more">' . $html . '</ul>');
	paper_footer();
}

/** "Letters are deleted after 14 days. With 50 unread, players can't send you more.", from the settings. */
function resurrection_mail_rules(): string {
	$days = (int)getsetting('oldmail', 14);
	$most = (int)getsetting('inboxlimit', 50);
	$kept = $days === 1 ? translate_inline('Letters are deleted after 1 day.') : sprintf_translate('Letters are deleted after %s days.', number_format($days));
	if (getsetting('onlyunreadmails', true)) $full = sprintf_translate("With %s unread, players can't send you more.", number_format($most));
	else $full = $most === 1 ? translate_inline("With 1 letter, players can't send you more.") : sprintf_translate("With %s letters, players can't send you more.", number_format($most));
	return resurrection_plain_text($kept . ' ' . $full);
}

/**
 * One letter: opening it marks it read. Reply on a player's who is still there, then what else can be done with it, then the
 * letters beside it, where there are any.
 *
 * @param array<string, mixed> $row
 * @param array<string, int> $near the words of each link to a letter beside it => that letter's number, 0 for none
 */
function resurrection_mail_read(array $row, array $near): void {
	global $session;
	$id = (int)$row['messageid'];
	$owner = (int)$session['user']['acctid'];
	db_query('UPDATE ' . db_prefix('mail') . ' SET seen=1 WHERE msgto=? AND messageid=?', true, [$owner, $id]);
	invalidatedatacache("mail-$owner");
	$sender = resurrection_mail_sender($row);
	$subject = resurrection_mail_subject_words($row);
	paper_header('%s', $subject);
	resurrection_way_out('mail.php', 'Your Mail');
	$named = static fn (string $words, string $to): string => ' aria-label="' . resurrection_mail_escape(sprintf_translate($words, $to)) . '"';
	rawoutput('<div class="rz-from">' . $sender['picture'] . '<p><b>' . resurrection_mail_escape($sender['name']) . '</b> <span>' . resurrection_mail_when((string)$row['sent'], true) . '</span></p></div>'
		. "<div class='rz-mail-body'>" . resurrection_mail_words((string)$row['body']) . '</div>');
	if ($sender['player']) rawoutput('<div class="rz-daybar"><a href="mail.php?op=write&amp;replyto=' . $id . '" class="' . resurrection_button_class(true) . ' rz-button-big"' . $named('Reply to %s', $sender['name']) . '>'
		. resurrection_mail_text('Reply') . '</a></div>');
	$html = '';
	foreach (['del' => ['Delete', 'Delete: %s'], 'unread' => ['Mark Unread', 'Mark Unread: %s']] as $op => [$words, $label]) {
		$html .= '<form action="mail.php?op=' . $op . '" method="post">' . resurrection_csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><button type="submit" class="' . resurrection_button_class() . '"'
			. $named($label, $subject) . '>' . resurrection_mail_text($words) . '</button></form>';
	}
	// The game's own letters cannot be reported.
	if (!$sender['game']) {
		$html .= '<a href="petition.php?letter=' . $id . '" class="' . resurrection_button_class() . '"' . $named('Report: %s', $subject) . '>' . resurrection_mail_text('Report') . '</a>';
	}
	rawoutput('<div class="rz-letteracts">' . $html . '</div>');
	$html = '';
	foreach ($near as $words => $other) {
		if ($other > 0) $html .= '<li><a href="mail.php?op=read&amp;id=' . $other . '">' . resurrection_mail_text($words) . '</a></li>';
	}
	if ($html !== '') rawoutput('<ul class="rz-also rz-also-two">' . $html . '</ul>');
	paper_footer();
}

/**
 * What a report of this letter tells the staff (Maintenance task 71): the letter with who wrote it, when and its number, line for
 * line what the page of a letter put in the report's address until then, its lines ended as a browser's form ended them.
 *
 * @param array<string, mixed> $row resurrection_mail_one()'s
 */
function resurrection_mail_report(array $row): string {
	$name = ctype_digit((string)$row['msgfrom']) ? (string)$row['name'] : (string)$row['msgfrom'];
	return str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n",
		"Abusive Email Report:\nFrom: $name\nSubject: {$row['subject']}\nSent: {$row['sent']}\nID: {$row['messageid']}\nBody:\n{$row['body']}"));
}

/** A letter's words with their own color codes, closed in it, on the page's text color. */
function resurrection_mail_words(string $body): string {
	return resurrection_appoencode_closed(str_replace("\n", '`n', $body));
}

/** No such letter, or another player's: the same page, so that it tells nothing. */
function resurrection_mail_missing(): never {
	http_response_code(404);
	header('Cache-Control: no-store');
	resurrection_mail_page('Ye Olde Poste Office');
	rawoutput('<p class="rz-mail-empty">' . resurrection_mail_text('Eek, no such message was found!') . '</p>');
	paper_footer(false);
	exit; // page_footer() always exits; this states it for the never return type.
}

/** "Delete" on a letter asks with the game's own question; the answer "1" returns here, and the caller deletes. */
function resurrection_mail_ask_delete(int $id): void {
	require_once __DIR__ . '/admin_table.php';
	$row = resurrection_mail_one($id);
	if (!array_key_exists('confirmed', $_POST)) {
		if ($row === null) resurrection_mail_missing();
		resurrection_mail_page('Ye Olde Poste Office');
	} elseif ($row === null && $_POST['confirmed'] === '1') return;
	$sender = $row === null ? null : resurrection_mail_sender($row);
	resurrection_staff_question('mail.php?op=del', 'Ye Olde Poste Office', translate_inline('Delete this letter?'), $row === null ? '' : resurrection_mail_subject_words($row),
		[$sender === null ? '' : ($sender['game'] ? translate_inline("It's from the game.") : sprintf_translate('It was written by %s.', $sender['player'] || !ctype_digit((string)$row['msgfrom']) ? $sender['name'] : translate_inline('a player who is gone'))),
			translate_inline("It can't be brought back.")],
		translate_inline('Delete It'), $row === null ? 'mail.php' : 'mail.php?op=read&id=' . $id, null, ['id' => (string)$id], true);
}

/** "Pick Letters to Delete": the same rows, each a box and its label. This page is the question; $why, why nothing was deleted. */
function resurrection_mail_pick(int $page, string $why = ''): void {
	$total = resurrection_mail_count();
	$pages = max(1, (int)ceil($total / RESURRECTION_MAIL_PICK));
	$page = max(1, min($pages, $page));
	resurrection_mail_page('Pick Letters to Delete');
	resurrection_mail_why($why);
	$letters = resurrection_mail_letters(($page - 1) * RESURRECTION_MAIL_PICK, RESURRECTION_MAIL_PICK);
	if ($letters === []) {
		rawoutput('<p class="rz-mail-empty">' . resurrection_mail_text('`iAww, you have no mail, how sad.`i') . '</p>');
		paper_footer($why === '');
	}
	$html = '';
	foreach ($letters as $row) {
		$html .= '<li><label class="rz-letter' . ($row['seen'] ? '' : ' rz-letter-new') . '"><input type="checkbox" name="msg[]" value="' . (int)$row['messageid'] . '">' . resurrection_mail_row_inside($row) . '</label></li>';
	}
	// "Check All" is shown by the page's script, which does it (assets/ui/behaviors.js, assets/ui/showform.js).
	rawoutput('<form action="mail.php?op=process" method="post">' . resurrection_csrf_field() . '<input type="hidden" name="page" value="' . $page . '">'
		. '<div class="rz-mailbar" hidden data-rz-scripted><button type="button" class="' . resurrection_button_class() . '" data-rz-checkall="msg[]">' . resurrection_mail_text('Check All') . '</button></div>'
		. '<ul class="rz-letters">' . $html . '</ul><p class="rz-mail-gone">' . resurrection_mail_text("They can't be brought back.") . '</p>'
		. '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class() . ' rz-button-danger"' . resurrection_button_once() . '>' . resurrection_mail_text('Delete the Picked Letters') . '</button></div></form>');
	rawoutput(resurrection_form_script());
	$html = '';
	foreach (['Older' => $page < $pages ? $page + 1 : 0, 'Newer' => $page - 1] as $words => $other) {
		if ($other > 0) $html .= '<li><a href="mail.php?op=pick' . ($other > 1 ? '&amp;page=' . $other : '') . '">' . resurrection_mail_text($words) . '</a></li>';
	}
	if ($html !== '') rawoutput('<ul class="rz-also rz-also-two">' . $html . '</ul>');
	paper_footer($why === '');
}

/**
 * What was deleted, kept for Your Mail. A letter gone meanwhile is not counted. A second press that found nothing left leaves
 * the first one's line, which the page has not shown yet.
 */
function resurrection_mail_deleted(int $count): void {
	if ($count === 0 && isset($_SESSION['done_note'])) return;
	resurrection_done_note_keep(match (true) {
		$count === 0 => translate_inline('Nothing was deleted: the letters were gone already.'),
		$count === 1 => translate_inline('The letter is deleted.'),
		default => sprintf_translate('%s letters are deleted.', number_format($count)),
	});
}

/**
 * Who a letter is for: the box, a Game Master's second one, and, under them, $found: the players the name fits, null before
 * anything was looked up.
 *
 * @param array<string, mixed>|null $found resurrection_mail_draft()'s
 */
function resurrection_mail_search(string $to, string $from = '', ?array $found = null, string $why = ''): void {
	global $session;
	resurrection_mail_page('Write a Letter');
	resurrection_mail_why($why);
	if ($found !== null && $found['candidates'] === []) resurrection_mail_why(trim((string)full_sanitize(translate_inline('No one was found who matches your search. Please try again.`n'))));
	$html = '<form action="mail.php?op=write" method="post" class="rz-paperform"><div class="rz-field"><label for="to">' . resurrection_mail_text('Who is it for?') . '</label>'
		. '<input name="to" id="to" maxlength="255" value="' . resurrection_mail_escape($to) . '" aria-describedby="rz-mail-to"><p class="rz-help" id="rz-mail-to">' . resurrection_mail_text('A name, or part of one.') . '</p></div>';
	if ($session['user']['superuser'] & SU_IS_GAMEMASTER) {
		$html .= '<div class="rz-field"><label for="from">' . resurrection_mail_text('`nFrom display identity (Game Master): ') . '</label><input name="from" id="from" maxlength="255" value="' . resurrection_mail_escape($from)
			. '" aria-describedby="rz-mail-from"><p class="rz-help" id="rz-mail-from">' . resurrection_mail_text('`nLeave empty to send from your account. Display identities cannot receive replies.') . '</p></div>';
	}
	rawoutput($html . '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class(true) . ' rz-button-big">' . resurrection_mail_text('Search') . '</button></div></form>');
	if ($found !== null && $found['candidates'] !== []) rawoutput(resurrection_player_rows(resurrection_mail_found($found)));
	paper_footer($why === '');
}

/**
 * The players a name fits, a row each that opens the letter to that player; what the request brought along, a Game Master's
 * other name among it, goes with it.
 *
 * @param array<string, mixed> $found
 * @return list<string>
 */
function resurrection_mail_found(array $found): array {
	$ids = array_map(static fn (array $player): int => (int)$player['acctid'], $found['candidates']);
	$shown = array_column(db_query('SELECT acctid,race,level FROM ' . db_prefix('accounts') . ' WHERE FIND_IN_SET(acctid,?)>0', true, [implode(',', $ids)]), null, 'acctid');
	$with = array_filter(['from' => $found['sender_label'], 'subject' => $_GET['subject'] ?? $_POST['subject'] ?? '', 'body' => $_GET['body'] ?? ''], static fn (mixed $value): bool => is_string($value) && $value !== '');
	return array_map(static function (array $player) use ($shown, $with): string {
		$about = $shown[$player['acctid']] ?? ['race' => '', 'level' => 1];
		return resurrection_player_row(['acctid' => $player['acctid'], 'name' => $player['name'], 'race' => $about['race'], 'line' => [resurrection_player_level($about['level'], $about['race'])],
			'link' => 'mail.php?' . http_build_query(['op' => 'write', 'to' => $player['login']] + $with, '', '&', PHP_QUERY_RFC3986)]);
	}, $found['candidates']);
}

/** "Up to about 1,000 letters.": the cap, which counts bytes, rounded down to its first two digits. */
function resurrection_mail_most(int $limit): string {
	$round = 10 ** max(0, strlen((string)$limit) - 2);
	$about = intdiv($limit, $round) * $round;
	return $about === 1 ? translate_inline('Up to about 1 letter.') : sprintf_translate('Up to about %s letters.', number_format($about));
}

/**
 * The letter's page, to the one player of $draft, which the session holds until it is sent. $why is why it was refused: its
 * words are $body then, exactly as typed.
 *
 * @param array<string, mixed> $draft
 */
function resurrection_mail_letter(array $draft, string $subject, string $body, string $why = ''): void {
	global $output, $session;
	require_once __DIR__ . '/forms.php';
	require_once __DIR__ . '/player_mutation.php';
	$to = $draft['candidates'][0];
	$reply = $draft['reply'];
	$_SESSION['player_mail_draft'] = $draft;
	resurrection_mail_page('Write a Letter');
	resurrection_mail_why($why);
	$race = (string)(db_query('SELECT race FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [(int)$to['acctid']])[0]['race'] ?? '');
	// What the letter's own form says of itself, for the page to stand again after a refusal (resurrection_mail_asked()): the
	// player by number too, since a name can be another's by then.
	$hidden = ['to' => (string)$to['login'], 'player' => (string)$to['acctid']];
	if ($reply !== null) $hidden['replyto'] = (string)$reply['messageid'];
	// The quote without the line's end resurrection_mail_quote() gives it, which it gets again there.
	elseif ($draft['quote'] !== '') $hidden['quote'] = substr($draft['quote'], 0, -1);
	if ($session['user']['superuser'] & SU_IS_GAMEMASTER) $hidden['from'] = $draft['sender_label'];
	$html = '<form action="mail.php?op=send" method="post" class="rz-paperform rz-letterform">' . resurrection_action_fields('player-mail', resurrection_mail_context($draft));
	foreach ($hidden as $name => $value) $html .= '<input type="hidden" name="' . $name . '" value="' . resurrection_mail_escape($value) . '">';
	if ($draft['sender_label'] !== '') $html .= '<p class="rz-mail-as">' . resurrection_plain_text(sprintf_translate('`2From: `^%s`n', $draft['sender_label'])) . '</p>';
	$html .= '<div class="rz-from">' . resurrection_mail_portrait((int)$to['acctid'], $race) . '<p><span>' . resurrection_mail_text('To') . '</span> <b>' . resurrection_plain_text($to['name']) . '</b></p>'
		. ($reply !== null ? '' : '<a class="rz-quietlink" href="mail.php?op=address" aria-label="' . resurrection_mail_text('Change who it is for') . '">' . resurrection_mail_text('Change') . '</a>') . '</div>';
	// The staff's own words to whoever writes to them, whole.
	if (($to['superuser'] & SU_GIVES_YOM_WARNING) && !($to['superuser'] & SU_OVERRIDE_YOM_WARNING)) {
		$html .= '<p class="rz-mail-warning"><b>' . resurrection_mail_text('Before sending:') . '</b> ' . resurrection_appoencode_closed((string)$draft['settings']['superuseryommessage']) . '</p>';
	}
	rawoutput($html . '<div class="rz-field"><label for="subject">' . resurrection_mail_text('Subject') . '</label><input name="subject" id="subject" maxlength="255" value="' . resurrection_mail_escape($subject) . '"></div>'
		. '<div class="rz-field"><label for="inputbody">' . resurrection_mail_text('Letter') . '</label>');
	// previewfield() ends what it puts in a box with a line's end of its own: words typed before go back without one.
	$before = $output;
	$output = '';
	previewfield('body', '`^', false, false, ['type' => 'textarea', 'class' => 'input', 'cols' => '60', 'rows' => '8', 'aria-describedby' => 'rz-mail-most'], 'rz-letter-words');
	$field = str_replace("rz-letter-words\n", $body === '' ? '' : resurrection_mail_escape($body) . ($why === '' ? "\n" : ''), $output);
	$output = $before;
	rawoutput($field . '<p class="rz-help" id="rz-mail-most">' . resurrection_plain_text(resurrection_mail_most((int)$draft['settings']['mailsizelimit'])) . '</p></div>'
		. '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class(true) . ' rz-button-big"' . resurrection_button_once() . ' aria-label="'
		. resurrection_plain_text(sprintf_translate('Send to %s', $to['name'])) . '">' . resurrection_mail_text('Send') . '</button></div></form>');
	$answered = $reply !== null ? (string)$reply['body'] : trim($draft['quote'], "\n");
	if ($answered !== '') rawoutput('<details class="rz-answering"><summary>' . resurrection_mail_text("The letter you're answering") . '</summary><div class="rz-mail-body">' . resurrection_mail_words($answered) . '</div></details>');
	paper_footer($why === '');
}
