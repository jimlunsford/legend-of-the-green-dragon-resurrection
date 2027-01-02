<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/commentary.php';
require_once __DIR__ . '/../src/Compatibility/LegacySprintf.php';
/**
 * A player in a list (Maintenance task 57, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "A player in a list"): one
 * row for every list of players, with the portrait, the name, one line about them and what can be done. The markup is this
 * file's, not the template's, so that a host's own copy of an older template has it too.
 */

/**
 * One player's row. The portrait is the one they show, asked as a comment asks it (resurrection_comment_portrait()): the one
 * a module gave them, else their race's, else the empty frame. The name has its own colors on the page's text color, its HTML
 * escaped. The row of the player who is looking says "You" and never has anything to do.
 *
 * - acctid, name, race: the account's.
 * - line: the parts of the line about them, plain text, already translated; empty ones are left out.
 * - link: the page the name and the line lead to, which this allows, but for a paper; null for no link (a visitor's list).
 * - quiet: the link sends no referrer (Maintenance task 97: the players one follows, in the feed).
 * - do: what stands at the row's end, HTML: a button's form, resurrection_player_mail(), a word.
 * - dead: the portrait is gray; the line says it in words.
 * - rank: the player's number in a ranking, which marks the player's own row too.
 * - clanshort, clanrank: the clan's tag after the name, as a comment has it.
 * - chip: a short figure after the name, plain text (Maintenance task 59: the bounty on a wanted player's head).
 * - rankname: a clan rank after the name, in the chip's frame, with its own colors (Maintenance task 68: a host's ranks).
 *
 * @param array{acctid: mixed, name: mixed, race: mixed, line: list<string>, link?: ?string, quiet?: bool, do?: string, dead?: bool, rank?: ?int, clanshort?: mixed, clanrank?: mixed, chip?: string, rankname?: string} $who
 */
function resurrection_player_row(array $who): string {
	$own = resurrection_player_is_me((int)$who['acctid']);
	$rank = $who['rank'] ?? null;
	$art = resurrection_comment_portrait((int)$who['acctid'], (string)($who['race'] ?? ''));
	// The name stands beside it, so the picture says nothing of its own.
	$portrait = $art === null ? '<span class="rz-who-none" aria-hidden="true"></span>'
		: '<img src="' . htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="' . $art['width'] . '" height="' . $art['height'] . '" loading="lazy">';
	// Each part stays in one piece where the line breaks, the point at its end.
	$parts = array_values(array_filter($who['line'], static fn (string $part): bool => trim($part) !== ''));
	$line = '';
	foreach ($parts as $place => $part) $line .= ($place > 0 ? ' ' : '') . '<span>' . resurrection_plain_text($part) . (isset($parts[$place + 1]) ? ' &middot;' : '') . '</span>';
	$chip = (string)($who['chip'] ?? '');
	$rankname = (string)($who['rankname'] ?? '');
	$text = '<span class="rz-who-name"><b>' . resurrection_comment_markup((string)$who['name']) . '</b>' . resurrection_player_clan((string)($who['clanshort'] ?? ''), (int)($who['clanrank'] ?? 0))
		. ($chip === '' ? '' : ' <span class="rz-chip">' . resurrection_plain_text($chip) . '</span>')
		. ($rankname === '' ? '' : ' <span class="rz-chip">' . resurrection_comment_markup($rankname) . '</span>') . '</span>'
		. ($line === '' ? '' : ' <small>' . $line . '</small>');
	$link = $who['link'] ?? null;
	if ($link !== null) {
		// A player's page is a paper, which no page has to allow (maintenance task 98).
		if (!resurrection_paper_address($link)) addnav('', $link);
		$text = '<a class="rz-who-text" href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '"' . (empty($who['quiet']) ? '' : ' rel="noreferrer"') . '>' . $text . '</a>';
	} else $text = '<span class="rz-who-text">' . $text . '</span>';
	return '<li class="rz-who' . (empty($who['dead']) ? '' : ' rz-who-dead') . ($own && $rank !== null ? ' rz-who-me' : '') . '">'
		. ($rank === null ? '' : '<span class="rz-rank">' . $rank . '</span>') . $portrait . $text
		. ($own ? '<span class="rz-you">' . resurrection_plain_text(translate_inline('You')) . '</span>' : ($who['do'] ?? '')) . '</li>';
}

/**
 * The list the rows stand in: two side by side, one on a phone. With $from it is a ranking, whose first row has that number.
 *
 * @param list<string> $rows resurrection_player_row()'s
 */
function resurrection_player_rows(array $rows, ?int $from = null): string {
	if ($rows === []) return '';
	return $from === null ? '<ul class="rz-people">' . implode('', $rows) . '</ul>' : '<ol class="rz-people" start="' . $from . '">' . implode('', $rows) . '</ol>';
}

/** Whether an account is the one that is looking. */
function resurrection_player_is_me(int $acctid): bool {
	global $session;
	return !empty($session['loggedin']) && !empty($session['user']['loggedin']) && $acctid === (int)$session['user']['acctid'];
}

/** "Level 15 Dwarf", or without a race "Level 15", as plain text: the words of the character panel, and the race as every list of players names it. */
function resurrection_player_level(mixed $level, mixed $race = false): string {
	$words = translate_inline($race === false ? 'Level %s' : 'Level %s %s', 'common');
	return (string)\Resurrection\Compatibility\LegacySprintf::format($words, $race === false ? [(int)$level] : [(int)$level, resurrection_player_race($race)]);
}

/** A race's name, translated; without one yet, the name 1.1.2 has for that. */
function resurrection_player_race(mixed $race): string {
	return full_sanitize((string)translate_inline(in_array($race, [null, '', '0', 0], true) ? RACE_UNKNOWN : (string)$race, 'race'));
}

/** The clan's tag after a name, as the chat has it (resurrection_comment_row()): its letters in a border of the rank's color. An applicant has none. */
function resurrection_player_clan(string $short, int $rank): string {
	if ($short === '' || $rank <= CLAN_APPLICANT) return '';
	$color = ['colLtBlue', 'colLtCyan', 'colLtYellow', 'colLtWhite', 'colLtRed'][(int)ceil($rank / 10)] ?? '';
	return ' <span class="' . trim('rz-comment-clan ' . $color) . '"><span class="rz-comment-tag">' . resurrection_comment_markup(comment_sanitize($short)) . '</span></span>';
}

/** The envelope at a row's end: it writes to that player. */
function resurrection_player_mail(string $login, string $name): string {
	return '<a class="rz-who-mail" href="mail.php?op=write&amp;to=' . rawurlencode($login) . '" aria-label="' . resurrection_plain_text((string)\Resurrection\Compatibility\LegacySprintf::format(translate_inline('Write to %s'), [full_sanitize($name)])) . '">'
		. '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
		. '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 6.5 12 13l8.5-6.5"/></svg></a>';
}

/**
 * The quiet links under a list: each an address, which this allows, and its words; without an address the words stand alone
 * ("Page 2 of 5"). An address a module blocks is not shown, as a menu does not show it.
 *
 * @param list<array{0: ?string, 1: string}> $links words are plain text, already translated
 */
function resurrection_player_links(array $links): string {
	$html = '';
	foreach ($links as [$link, $words]) {
		if ($link !== null && is_blocked($link)) continue;
		if ($link !== null) addnav('', $link);
		$html .= $link === null ? '<li class="rz-also-words">' . resurrection_plain_text($words) . '</li>'
			: '<li><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . resurrection_plain_text($words) . '</a></li>';
	}
	return $html === '' ? '' : '<ul class="rz-also rz-people-links">' . $html . '</ul>';
}
