<?php
// The Crier's Board, a module for Legend of the Green Dragon: Resurrection.
// Copyright (c) 2026 Jim Lunsford.
// A Phoenix 2:33 LLC Project.
//
// You may use, change and share this module under either of these licenses, as you choose:
// - the GNU Affero General Public License, version 3 or (at your option) any later version, with the additional permission below; or
// - Creative Commons Attribution-NonCommercial-ShareAlike 2.0, the license of Legend of the Green Dragon 1.1.2.
//
// Additional permission under GNU AGPL version 3 section 7: If you modify this module, or any covered work, by combining it with Legend of the Green Dragon 1.1.2 or a work based on it, such as Legend of the Green Dragon: Resurrection (or a modified version of either), containing parts covered by the terms of Creative Commons Attribution-NonCommercial-ShareAlike 2.0, Jim Lunsford grants you additional permission to convey the resulting work and to run it so that users interact with it over a network.
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/*
Resurrection (maintenance task 39, docs/history/maintenance/MAINT39-20261221.md): a notice board at the edge of every
village's square, kept by Barnaby Wick, the town crier. A player at the module's level, or with a dragon kill, pins
short notices (280 characters) and replies to them, one level deep; every player reads them on the board and on the
bio page. It is bundled, installed and off: a host turns it on in Modules.

Maintenance task 40 (docs/history/maintenance/MAINT40-20261221.md): follows, one-way and instant, with the Following
page; the page of replies to your notices; and the limit counted from what was pinned, not from what is left. Who follows
whom is the follower's alone: no page, link, address, attribute or message shows it to anyone else, staff included. So
the parts of a page that tell it are never in the page's kept copy (criersboard_private()), which the account editor
shows, and no address on the Following tab, nor the set of them, names a followed player (criersboard_bio_link(),
criersboard_board_links()), since the account editor shows a player's allowed links.

Maintenance task 41 (docs/history/maintenance/MAINT41-20261221.md): Report on every row that is not the player's own; Block
and Unblock, the blocker's alone as follows are the follower's, hiding each player's notices and replies from the other;
and the staff's page (op=staff, SU_EDIT_COMMENTS) with Remove and Keep, and its audit (op=staffaudit,
SU_AUDIT_MODERATION) with Restore, offered to the staff's pages through the moderatepages hook. One rule says what a
player sees (CRIERSBOARD_SHOWN, with its two joins), and every query that shows or counts notices and replies uses it.

Maintenance task 69 (docs/history/maintenance/MAINT69-20261227.md) redrew the players' pages: the board's box and its four
tabs (Everyone, Following, Replies, Yours), each notice the chat's row with its replies and its buttons under it, Take
Down asked on a page from the server, and no menu. The rules, the numbers, what each press writes and the staff's pages
did not change.

Built from Bonumark Stream (https://bonumark.org/), Jim Lunsford's microblog: its posts, its comments (here the
replies), its comment limit, its paging and its text length were read at Bonumark Stream 0.8.11 (commit 3e97e35) and
rewritten here. Each rewritten piece names its source file. Nothing is shared at run time, and nothing else of Bonumark
Stream ships.

Storage is six tables of its own. criersboard: each notice and each reply a row (noticeid, author, parent: 0 for a
notice or the notice a reply is on, notice: the text, postdate, removed: 0 on the board, else the audit row of its
removal). criersboard_follows: who follows whom, and since when. criersboard_pins: when each notice or reply was pinned,
and by whom, for the limit. criersboard_blocks: who blocks whom, and since when. criersboard_reports: who reported which
row, why, and who closed the report. criersboard_audit: what staff removed and what its author deleted while it was
reported. One preference, repliesseen: the highest reply id the player has seen on the Replies tab.
*/

require_once("lib/http.php");
require_once("lib/villagenav.php");

/** The longest notice or reply, in characters as typed, colour codes included, as the chat counts them. */
const CRIERSBOARD_LENGTH = 280;
/** The most replies a notice holds; the next is refused. */
const CRIERSBOARD_REPLIES = 50;
/** Notices to a page on the board and on a player's page; on the bio page. */
const CRIERSBOARD_PAGE = 25;
const CRIERSBOARD_BIO = 10;
/** The most players one player follows; the next is refused. */
const CRIERSBOARD_FOLLOWS = 500;
/** The most players one player blocks; the next is refused. */
const CRIERSBOARD_BLOCKS = 500;
/** The most open reports one player holds; the next is refused. */
const CRIERSBOARD_REPORTS = 20;
/** The longest reason, in characters as typed: a player's for a report, a staff member's for a removal. */
const CRIERSBOARD_REPORT_REASON = 100;
const CRIERSBOARD_REMOVE_REASON = 255;
/** The board's own address: the front page, and the way back of every bio opened from the board's pages. */
const CRIERSBOARD_ADDRESS = 'runmodule.php?module=criersboard';
/** Seconds a pin's time is kept: the longest window the limit's setting allows. */
const CRIERSBOARD_PINS_KEPT = 86400;

function criersboard_getmoduleinfo(){
	$info = array(
		"name"=>"The Crier's Board",
		"author"=>"Jim Lunsford",
		"version"=>"1.0",
		"category"=>"Village",
		"description"=>"A notice board in every village, kept by Barnaby Wick, the town crier: short notices and replies, on the board and on the bio page. Built from Bonumark Stream.",
		"settings"=>array(
			"The Crier's Board Settings,title",
			"postlevel"=>"Level from which a player may pin notices and replies (a player with a dragon kill always may),int,1,15|5",
			"postlimit"=>"Notices and replies one player can pin in the time below,int,1,100|5",
			"postwindow"=>"Seconds the limit counts back,int,60,86400|600",
		),
	);
	return $info;
}

/**
 * The board's table: notices and replies in one, an author's acctid, the notice a reply is on (0 for a notice), the text
 * (280 characters in utf8mb4), the post date and, since maintenance task 41, removed (0 on the board, else the id of the
 * audit row of its removal: the row stays, so that it can be restored and its author told), with an index for each of the
 * queries: Recent and a notice's replies
 * (parent, postdate), the limit's count and a deletion (author, postdate), and a player's notices (author, parent,
 * postdate).
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/migrations/0001_initial_schema.php's comments table (id, user_id,
 * parent_id, body, created_at), as _bonumark_stream/app/comments.php reads and writes it; its post, status and hash
 * columns are left out.
 *
 * @return array<string, array<string, string>>
 */
function criersboard_descriptor(): array {
	return array(
		'noticeid' => array('name' => 'noticeid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'),
		'author' => array('name' => 'author', 'type' => 'int(11) unsigned', 'default' => '0'),
		'parent' => array('name' => 'parent', 'type' => 'int(11) unsigned', 'default' => '0'),
		'notice' => array('name' => 'notice', 'type' => 'varchar(280)', 'default' => ''),
		'postdate' => array('name' => 'postdate', 'type' => 'datetime'),
		'removed' => array('name' => 'removed', 'type' => 'int(11) unsigned', 'default' => '0'),
		'key-PRIMARY' => array('name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'noticeid'),
		'key-recent' => array('name' => 'recent', 'type' => 'key', 'columns' => 'parent,postdate'),
		'key-author' => array('name' => 'author', 'type' => 'key', 'columns' => 'author,postdate'),
		'key-notices' => array('name' => 'notices', 'type' => 'key', 'columns' => 'author,parent,postdate'),
	);
}

/**
 * Who follows whom (maintenance task 40): the follower's acctid, the followed player's and the date, one row a pair, with
 * an index that starts with the followed player for the count of followers and a deletion.
 *
 * @return array<string, array<string, string>>
 */
function criersboard_follows_descriptor(): array {
	return array(
		'follower' => array('name' => 'follower', 'type' => 'int(11) unsigned', 'default' => '0'),
		'followed' => array('name' => 'followed', 'type' => 'int(11) unsigned', 'default' => '0'),
		'followdate' => array('name' => 'followdate', 'type' => 'datetime'),
		'key-PRIMARY' => array('name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'follower,followed'),
		'key-followed' => array('name' => 'followed', 'type' => 'key', 'columns' => 'followed,follower'),
	);
}

/**
 * What the limit counts (maintenance task 40): one row for each notice or reply pinned, its author's acctid and the
 * time and nothing else. Deleting the notice or reply leaves its row here.
 *
 * @return array<string, array<string, string>>
 */
function criersboard_pins_descriptor(): array {
	return array(
		'pinid' => array('name' => 'pinid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'),
		'author' => array('name' => 'author', 'type' => 'int(11) unsigned', 'default' => '0'),
		'pindate' => array('name' => 'pindate', 'type' => 'datetime'),
		'key-PRIMARY' => array('name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'pinid'),
		'key-author' => array('name' => 'author', 'type' => 'key', 'columns' => 'author,pindate'),
	);
}

/**
 * Who blocks whom (maintenance task 41): the blocker's acctid, the blocked player's and the date, one row a pair, with an
 * index that starts with the blocked player: each side of the rule (CRIERSBOARD_SHOWN) reads one row by its key.
 *
 * @return array<string, array<string, string>>
 */
function criersboard_blocks_descriptor(): array {
	return array(
		'blocker' => array('name' => 'blocker', 'type' => 'int(11) unsigned', 'default' => '0'),
		'blocked' => array('name' => 'blocked', 'type' => 'int(11) unsigned', 'default' => '0'),
		'blockdate' => array('name' => 'blockdate', 'type' => 'datetime'),
		'key-PRIMARY' => array('name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'blocker,blocked'),
		'key-blocked' => array('name' => 'blocked', 'type' => 'key', 'columns' => 'blocked,blocker'),
	);
}

/**
 * The reports (maintenance task 41): the notice or reply reported (item), the reporter's acctid, the reason they gave, the
 * date and the staff member who closed it (closed, 0 while it is open). One row a reporter and item, kept once closed, so
 * the same player cannot report it again.
 *
 * @return array<string, array<string, string>>
 */
function criersboard_reports_descriptor(): array {
	return array(
		'item' => array('name' => 'item', 'type' => 'int(11) unsigned', 'default' => '0'),
		'reporter' => array('name' => 'reporter', 'type' => 'int(11) unsigned', 'default' => '0'),
		'reason' => array('name' => 'reason', 'type' => 'varchar(100)', 'default' => ''),
		'reportdate' => array('name' => 'reportdate', 'type' => 'datetime'),
		'closed' => array('name' => 'closed', 'type' => 'int(11) unsigned', 'default' => '0'),
		'key-PRIMARY' => array('name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'item,reporter'),
		'key-open' => array('name' => 'open', 'type' => 'key', 'columns' => 'closed,item'),
		'key-reporter' => array('name' => 'reporter', 'type' => 'key', 'columns' => 'reporter,closed'),
	);
}

/**
 * The board's audit (maintenance task 41): a copy of each notice or reply that staff removed, or that its author deleted
 * while it had an open report (moderator 0): the row's id (item), its author's acctid, its parent, its text and post
 * date, how many open reports it had, who removed it, why and when, and who restored it and when. No author's name.
 *
 * @return array<string, array<string, string>>
 */
function criersboard_audit_descriptor(): array {
	return array(
		'auditid' => array('name' => 'auditid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'),
		'item' => array('name' => 'item', 'type' => 'int(11) unsigned', 'default' => '0'),
		'author' => array('name' => 'author', 'type' => 'int(11) unsigned', 'default' => '0'),
		'parent' => array('name' => 'parent', 'type' => 'int(11) unsigned', 'default' => '0'),
		'notice' => array('name' => 'notice', 'type' => 'varchar(280)', 'default' => ''),
		'postdate' => array('name' => 'postdate', 'type' => 'datetime'),
		'reports' => array('name' => 'reports', 'type' => 'int(11) unsigned', 'default' => '0'),
		'moderator' => array('name' => 'moderator', 'type' => 'int(11) unsigned', 'default' => '0'),
		'reason' => array('name' => 'reason', 'type' => 'varchar(255)', 'default' => ''),
		'auditdate' => array('name' => 'auditdate', 'type' => 'datetime'),
		'restoredby' => array('name' => 'restoredby', 'type' => 'int(11) unsigned', 'default' => '0'),
		'restoredate' => array('name' => 'restoredate', 'type' => 'datetime', 'null' => '1'),
		'key-PRIMARY' => array('name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'auditid'),
	);
}

/**
 * Makes each of the board's tables where it is missing (from its descriptor, table_create_from_descriptor(), printing
 * nothing, as dag makes its table: the install command has no page to print on), or brings one that is there to its
 * descriptor (synctable()): a table that already matches changes nothing, so no table change runs and nothing commits
 * early (docs/MODULE-AUTHOR-GUIDE.md, section 7). Returns the names of the tables it made in this call. When one of its
 * table changes fails it drops those again, all empty, before it throws the failure on, so a failure leaves no table of
 * its own. upgrades/0014-criersboard.php calls it before the step's transaction.
 *
 * @return list<string>
 */
function criersboard_tables(): array {
	require_once 'lib/tabledescriptor.php';
	$tables = array(
		db_prefix('criersboard') => criersboard_descriptor(),
		db_prefix('criersboard_follows') => criersboard_follows_descriptor(),
		db_prefix('criersboard_pins') => criersboard_pins_descriptor(),
		db_prefix('criersboard_blocks') => criersboard_blocks_descriptor(),
		db_prefix('criersboard_reports') => criersboard_reports_descriptor(),
		db_prefix('criersboard_audit') => criersboard_audit_descriptor(),
	);
	$made = array();
	try {
		foreach ($tables as $table => $descriptor) {
			if (db_table_exists($table)) {
				synctable($table, $descriptor, true);
				continue;
			}
			db_query(table_create_from_descriptor($table, $descriptor));
			$made[] = $table;
		}
	} catch (Throwable $error) {
		criersboard_drop_tables($made);
		throw $error;
	}
	return $made;
}

/**
 * Drops the board's tables that $tables names, and only those: the ones criersboard_tables() made in a call that is
 * undone. A drop that fails is passed over, so the failure being undone is the one reported.
 *
 * @param list<string> $tables
 */
function criersboard_drop_tables(array $tables): void {
	if (in_array(db_prefix('criersboard'), $tables, true)) db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard'), false);
	if (in_array(db_prefix('criersboard_follows'), $tables, true)) db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_follows'), false);
	if (in_array(db_prefix('criersboard_pins'), $tables, true)) db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_pins'), false);
	if (in_array(db_prefix('criersboard_blocks'), $tables, true)) db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_blocks'), false);
	if (in_array(db_prefix('criersboard_reports'), $tables, true)) db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_reports'), false);
	if (in_array(db_prefix('criersboard_audit'), $tables, true)) db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_audit'), false);
}

function criersboard_install(){
	module_addhook("village");
	module_addhook("bioactions");
	module_addhook("bioend");
	module_addhook("delete_character");
	module_addhook("newday-runonce");
	module_addhook("scene");
	module_addhook("moderatepages");
	criersboard_tables();
	return true;
}

function criersboard_uninstall(){
	// Every uninstall removes the module's settings; its own step drops its six tables: every notice and reply,
	// every follow, every pin's time, every block, every report and the audit.
	db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard'));
	db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_follows'));
	db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_pins'));
	db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_blocks'));
	db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_reports'));
	db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard_audit'));
	return true;
}

function criersboard_dohook($hookname, $args){
	global $session;
	switch($hookname){
	case "village":
		// Every village's Info section, the capital's and each of Multiple Cities' alike.
		tlschema($args['schemas']['infonav']);
		addnav($args['infonav']);
		tlschema();
		addnav("V?The Crier's Board","runmodule.php?module=criersboard");
		break;
	case "scene":
		// The board's own scene (maintenance task 44). No alt text of its own: the page uses the scene's name
		// (src/Ui/Art.php).
		if (($args['script'] ?? '') === 'runmodule.php' && ($_GET['module'] ?? '') === 'criersboard') {
			$args['scene'] = 'board';
		}
		break;
	case "bioactions":
		// Follow and Block, among the bio page's buttons (maintenance task 57; at its foot until then).
		if (empty($session['user']['loggedin'])) break;
		try {
			criersboard_bio_actions((int)($args['acctid'] ?? 0));
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
		}
		break;
	case "bioend":
		// Only a signed-in player sees a bio page (bio.php); the board's foot is theirs too. A failure to read leaves
		// the bio page whole: it is logged (its class, file and line, no player value).
		if (empty($session['user']['loggedin'])) break;
		try {
			criersboard_bio((int)($args['acctid'] ?? 0), (string)($args['name'] ?? ''));
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
		}
		break;
	case "delete_character":
		// Inside the deletion's own transaction (lib/charcleanup.php): it commits or rolls back with the account.
		criersboard_delete_author((int)($args['acctid'] ?? 0));
		break;
	case "newday-runonce":
		// Once a game day (daily maintenance): the rows of a character deleted while the board was off go now, and
		// the pin times too old for any limit.
		criersboard_sweep();
		break;
	case "moderatepages":
		// The staff's page and its audit, for moderation's navigation, with how many reported items wait.
		$args['criersboard'] = array('name'=>translate_inline("The Crier's Board"), 'link'=>CRIERSBOARD_ADDRESS . '&op=staff',
			'audit'=>CRIERSBOARD_ADDRESS . '&op=staffaudit', 'open'=>criersboard_open_items());
		break;
	}
	return $args;
}

// ---------------------------------------------------------------------------------------------------------------------
// Settings, the level and the limit.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The board's settings as declared, each checked against its declaration (resurrection_settings_rules()), read with
 * locks inside a change. A stored value the declaration refuses closes the board: DomainException.
 *
 * @return array{postlevel:int,postlimit:int,postwindow:int}
 */
function criersboard_settings(bool $lock = false): array {
	require_once 'lib/typed_editor.php';
	$schema = \Resurrection\Http\SettingDescriptor::declare(criersboard_getmoduleinfo()['settings']);
	$values = resurrection_settings_values('criersboard', $lock);
	try {
		resurrection_settings_rules('criersboard', $schema, $values);
	} catch (InvalidArgumentException $error) {
		throw new DomainException('Invalid board settings.', 0, $error);
	}
	$value = static fn (string $key): int => (int)($values[$key] ?? $schema[$key]['default']);
	return array('postlevel'=>$value('postlevel'), 'postlimit'=>$value('postlimit'), 'postwindow'=>$value('postwindow'));
}

/** Whether a player may pin notices and replies: at the board's level, or with a dragon kill. */
function criersboard_may_post(array $player, int $postlevel): bool {
	return (int)($player['level'] ?? 0) >= $postlevel || (int)($player['dragonkills'] ?? 0) > 0;
}

/**
 * The seconds an account must wait before its next notice or reply (0: it may pin now): the notices and replies it
 * pinned in the last postwindow seconds, together, against postlimit, by the game's own limit (lib/abuse_limits.php).
 * Since maintenance task 40 it counts what was pinned (criersboard_pins), not what is left on the board: deleting a
 * notice or reply frees no place.
 * A moderator (SU_EDIT_COMMENTS) never waits, as resurrection_comment_wait() exempts them.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_comment_rate_limits() and
 * bms_comment_throttle_reserve(): at most 5 in 600 seconds per account, every one saved counted, the moderator not
 * limited. Here the numbers are the module's settings, the count is of the board's own pins, and the wait is the
 * game's.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_wait(int $acctid, int $superuser, array $settings, ?int $now = null): int {
	require_once 'lib/abuse_limits.php';
	if (($superuser & SU_EDIT_COMMENTS) !== 0 || $acctid < 1) return 0;
	$now ??= time();
	$rows = db_query('SELECT pindate FROM ' . db_prefix('criersboard_pins') . ' WHERE author=? AND pindate>? ORDER BY pindate', true,
		array($acctid, date('Y-m-d H:i:s', $now - $settings['postwindow'])));
	return resurrection_limit_wait(array_map(static fn (array $row): int => (int)strtotime((string)$row['pindate']), $rows),
		$settings['postlimit'], $settings['postwindow'], $now);
}

/**
 * The limit's refusal: what was not pinned, the limit, how long to wait and that nothing was changed, as the chat's
 * (resurrection_comment_limited_message()): a whole sentence for each case, through the translator with its numbers as values
 * (maintenance task 91).
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_limited_message(string $what, int $wait, array $settings): string {
	require_once 'lib/abuse_limits.php';
	$one = $settings['postlimit'] === 1;
	$sentence = match (true) {
		$what === 'reply' && $one => 'Your reply was not pinned: you can pin %s notice or reply in %s. Try again in %s. Nothing was changed.',
		$what === 'reply' => 'Your reply was not pinned: you can pin %s notices and replies in %s. Try again in %s. Nothing was changed.',
		$one => 'Your notice was not pinned: you can pin %s notice or reply in %s. Try again in %s. Nothing was changed.',
		default => 'Your notice was not pinned: you can pin %s notices and replies in %s. Try again in %s. Nothing was changed.',
	};
	return (string)sprintf_translate(true, 'module-criersboard', $sentence, $settings['postlimit'], resurrection_limit_duration($settings['postwindow']), resurrection_limit_duration($wait));
}

// ---------------------------------------------------------------------------------------------------------------------
// What a notice holds.
// ---------------------------------------------------------------------------------------------------------------------

/** A refusal the player is told, with its status: 400, 403, 404 or 409. */
function criersboard_refusal(int $status, string $message): DomainException {
	return new DomainException($message, $status);
}

/**
 * A notice or reply as it is stored, from what the player typed: at most 280 characters as typed, colour codes
 * included, counted as the chat counts them (mb_strlen(), as injectrawcomment() does); one that is only colour codes is
 * empty, as addcommentary() reads it. Then the chat's own treatment (injectcommentary()): line breaks (`n) out, the
 * word filter (soap(), which reads the soap setting), and the colour codes past maxcolors taken out. comment_sanitize()
 * runs where the row is shown (resurrection_comment_row()), as the chat's. A link is never made of it: every part of the
 * row is escaped text.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_create_comment() (the text trimmed, an empty one
 * refused, a long one refused), counted as _bonumark_stream/app/functions-text.php's bms_text_length() counts.
 */
function criersboard_clean(string $what, string $raw): string {
	require_once 'lib/sanitize.php';
	require_once 'lib/censor.php';
	if (!mb_check_encoding($raw, 'UTF-8')) throw criersboard_refusal(400, "Your $what was not pinned: it is not valid text. Nothing was changed.");
	$raw = trim($raw);
	if (preg_match('/[\x00-\x1f\x7f]/', $raw) === 1) throw criersboard_refusal(400, "Your $what was not pinned: it cannot hold line breaks or control characters. Nothing was changed.");
	$tcom = color_sanitize($raw);
	if (trim($tcom) === '') throw criersboard_refusal(400, "Your $what was not pinned: it is empty. Nothing was changed.");
	if (mb_strlen($raw, 'UTF-8') > CRIERSBOARD_LENGTH) {
		throw criersboard_refusal(400, sprintf("Your %s was not pinned: it is longer than %s characters. Nothing was changed.", $what, CRIERSBOARD_LENGTH));
	}
	// The chat's treatment, as injectcommentary() applies it (lib/commentary.php).
	$text = str_replace("`n", "", soap($raw));
	$colorcount = 0;
	$y = strlen($text);
	for ($x = 0; $x < $y; $x++) {
		if (substr($text, $x, 1) == "`") {
			$colorcount++;
			if ($colorcount >= getsetting("maxcolors", 10)) {
				$text = substr($text, 0, $x) . color_sanitize(substr($text, $x));
				$x = $y;
			}
			$x++;
		}
	}
	// What is left once the chat's `n is out: empty, as the chat refuses an empty comment.
	if (trim(color_sanitize($text)) === '') throw criersboard_refusal(400, "Your $what was not pinned: it is empty. Nothing was changed.");
	if (!mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > CRIERSBOARD_LENGTH) {
		throw criersboard_refusal(400, "Your $what was not pinned: it cannot be read. Nothing was changed.");
	}
	return $text;
}

// ---------------------------------------------------------------------------------------------------------------------
// Changes: pin, delete, follow, block, report, and the staff's remove, keep and restore, each in one transaction.
// ---------------------------------------------------------------------------------------------------------------------

/** Runs $work in one transaction: it commits whole or not at all. */
function criersboard_transaction(callable $work): mixed {
	$connection = $GLOBALS['dbinfo']['connection'];
	if ($connection->inTransaction()) throw new LogicException('Nested board change.');
	$connection->beginTransaction();
	try {
		$result = $work();
		$connection->commit();
		return $result;
	} finally {
		if ($connection->inTransaction()) $connection->rollBack();
	}
}

/** Locks the module's row inside a change, so the board's changes run one after the other: a board that is off is closed. */
function criersboard_lock_module(): void {
	$active = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, array('criersboard'));
	if (count($active) !== 1 || (int)$active[0]['active'] !== 1) throw new DomainException('The board is closed.');
}

/** criersboard_lock_module() for a player's change: a board whose settings cannot be read is closed too. */
function criersboard_lock(): array {
	criersboard_lock_module();
	return criersboard_settings(true);
}

/**
 * Locks the signed-in player's account and another's, in id order: [acctid => the account], the other's left out when
 * there is no such account.
 *
 * @return array<int, array<string, mixed>>
 */
function criersboard_lock_accounts(int $uid, int $id): array {
	$accounts = array();
	foreach (array(min($id, $uid), max($id, $uid)) as $acctid) {
		$rows = db_query('SELECT acctid,name,locked FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, array($acctid));
		if (count($rows) === 1) $accounts[$acctid] = $rows[0];
	}
	if (!isset($accounts[$uid])) throw new DomainException('Player no longer exists.');
	return $accounts;
}

/**
 * Pins a notice ($parent 0) or a reply (on notice $parent) for the signed-in player, in one transaction with the module's
 * row, its settings and the player's account locked, so two posts from one account are counted one after the other.
 * Refused, changing nothing: below the level (403), over the limit ("limited", with the wait), a reply to a notice that
 * the player does not see on the board (404: not there, removed, or hidden by a lock or a block, in the same words), to a
 * reply (409) or to a notice with 50 replies (409), removed ones counted, so a restore never makes a 51st. Returns
 * ['result' => 'pinned', 'id'] or ['result' => 'limited', 'wait'].
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_create_comment() (the account allowed, the post
 * there, the limit checked, the row inserted) and bms_find_published_post_for_comment() and
 * _bonumark_stream/app/interactions.php's bms_stream_post_record_by_slug() (a comment goes only on a post that is
 * there and is a Stream Post: here only on a notice).
 *
 * @return array{result: string, id?: int, wait?: int}
 */
function criersboard_pin(int $parent, string $text): array {
	return criersboard_transaction(function () use ($parent, $text): array {
		global $session;
		$id = (int)$session['user']['acctid'];
		$what = $parent === 0 ? 'notice' : 'reply';
		$settings = criersboard_lock();
		if (count(db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, array($id))) !== 1) {
			throw new DomainException('Player no longer exists.');
		}
		if (!criersboard_may_post($session['user'], $settings['postlevel'])) {
			throw criersboard_refusal(403, sprintf("Your %s was not pinned: you can pin a notice or a reply from level %s, or with a dragon kill. Nothing was changed.", $what, $settings['postlevel']));
		}
		if ($parent !== 0) {
			$target = db_query('SELECT n.noticeid,n.parent FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
				. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND n.noticeid=? FOR UPDATE', true, array($id, $id, $parent));
			if (count($target) !== 1) throw criersboard_refusal(404, "Your reply was not pinned: that notice is not on the board. Nothing was changed.");
			if ((int)$target[0]['parent'] !== 0) throw criersboard_refusal(409, "Your reply was not pinned: you can reply to a notice, not to a reply. Nothing was changed.");
			$replies = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' WHERE parent=?', true, array($parent))[0]['n'];
			if ($replies >= CRIERSBOARD_REPLIES) {
				throw criersboard_refusal(409, "Your reply was not pinned: that notice has no room for more replies. Nothing was changed.");
			}
		}
		$now = time();
		$wait = criersboard_wait($id, (int)$session['user']['superuser'], $settings, $now);
		if ($wait > 0) return array('result'=>'limited', 'wait'=>$wait);
		db_query('INSERT INTO ' . db_prefix('criersboard') . ' (author,parent,notice,postdate) VALUES (?,?,?,?)', true,
			array($id, $parent, $text, date('Y-m-d H:i:s', $now)));
		$pinned = (int)db_insert_id();
		// What the limit counts (maintenance task 40), in the same transaction; the author's times no window reaches go.
		db_query('INSERT INTO ' . db_prefix('criersboard_pins') . ' (author,pindate) VALUES (?,?)', true, array($id, date('Y-m-d H:i:s', $now)));
		db_query('DELETE FROM ' . db_prefix('criersboard_pins') . ' WHERE author=? AND pindate<?', true, array($id, date('Y-m-d H:i:s', $now - CRIERSBOARD_PINS_KEPT)));
		return array('result'=>'pinned', 'id'=>$pinned);
	});
}

/**
 * Deletes one of the signed-in player's own notices, with its replies, or one of their replies, in one transaction.
 * Its time stays in criersboard_pins, so the limit still counts it. A row staff removed can be deleted too, and is then
 * gone for good. Deleting does not hide a row from staff (maintenance task 41): each row that goes with an open report
 * leaves its copy in the audit, marked as deleted by its author (moderator 0), and every report on it goes.
 * Refused, changing nothing: one that is not there (404) and someone else's (403). Returns 'notice' or 'reply'.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_delete_comment_permanently() (deleted by its id,
 * refused when nothing matched), and _bonumark_stream/app/database-posts.php, bms_delete_post_metadata_by_id() (a post
 * deleted with what hangs on it: here a notice's replies).
 */
function criersboard_delete(int $noticeid): string {
	return criersboard_transaction(function () use ($noticeid): string {
		global $session;
		criersboard_lock();
		$rows = db_query('SELECT author,parent FROM ' . db_prefix('criersboard') . ' WHERE noticeid=? FOR UPDATE', true, array($noticeid));
		if (count($rows) !== 1) throw criersboard_refusal(404, "That was not deleted: it is not on the board. Nothing was changed.");
		if ((int)$rows[0]['author'] !== (int)$session['user']['acctid']) throw criersboard_refusal(403, "That was not deleted: it is not yours. Nothing was changed.");
		$notice = (int)$rows[0]['parent'] === 0;
		// The row itself and, for a notice, its replies (a reply has none).
		db_query('INSERT INTO ' . db_prefix('criersboard_audit') . ' (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby)'
			. ' SELECT n.noticeid,n.author,n.parent,n.notice,n.postdate,(SELECT COUNT(*) FROM ' . db_prefix('criersboard_reports') . ' AS r WHERE r.item=n.noticeid AND r.closed=0),0,?,?,0 FROM ' . db_prefix('criersboard') . ' AS n'
			. ' WHERE (n.noticeid=? OR n.parent=?) AND EXISTS (SELECT 1 FROM ' . db_prefix('criersboard_reports') . ' AS o WHERE o.item=n.noticeid AND o.closed=0) ORDER BY n.noticeid',
			true, array('', date('Y-m-d H:i:s'), $noticeid, $noticeid));
		db_query('DELETE r FROM ' . db_prefix('criersboard_reports') . ' AS r JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.item WHERE n.noticeid=? OR n.parent=?', true, array($noticeid, $noticeid));
		if ($notice) db_query('DELETE FROM ' . db_prefix('criersboard') . ' WHERE parent=?', true, array($noticeid));
		db_query('DELETE FROM ' . db_prefix('criersboard') . ' WHERE noticeid=?', true, array($noticeid));
		return $notice ? 'notice' : 'reply';
	});
}

/**
 * Makes the signed-in player follow $id ($follow true) or stop following them, in one transaction with the module's row
 * and both accounts locked, in id order: one-way and at once, at any level, and nobody is told (Jim's decision for
 * maintenance task 40). Already so, nothing changes. Refused, changing nothing: themselves (409), a player who is not
 * there, or to follow one who is locked or in a block with them, either way, in the same words (404), and a follow past
 * the 500th, every row the player holds counted (409). Returns the other player's name, whether they are hidden from
 * this one ('locked': a locked account or a block), so an Unfollow from an old page ends as it does for a locked player,
 * and whether the player followed them already (maintenance task 69, for the board's Follow).
 *
 * @return array{name: string, locked: bool, already: bool}
 */
function criersboard_follow(int $id, bool $follow): array {
	return criersboard_transaction(function () use ($id, $follow): array {
		global $session;
		$uid = (int)$session['user']['acctid'];
		criersboard_lock();
		if ($id === $uid) throw criersboard_refusal(409, "You cannot follow yourself. Nothing was changed.");
		$accounts = criersboard_lock_accounts($uid, $id);
		$hidden = isset($accounts[$id]) && ((int)$accounts[$id]['locked'] !== 0 || criersboard_between($uid, $id));
		if (!isset($accounts[$id]) || ($follow && $hidden)) {
			throw criersboard_refusal(404, "There is no such player on the board. Nothing was changed.");
		}
		$already = $follow && criersboard_follows($uid, $id);
		if (!$follow) {
			db_query('DELETE FROM ' . db_prefix('criersboard_follows') . ' WHERE follower=? AND followed=?', true, array($uid, $id));
		} elseif (!$already) {
			$held = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_follows') . ' WHERE follower=?', true, array($uid))[0]['n'];
			if ($held >= CRIERSBOARD_FOLLOWS) {
				throw criersboard_refusal(409, sprintf("You already follow %s players, the most you can. Unfollow someone first. Nothing was changed.", CRIERSBOARD_FOLLOWS));
			}
			db_query('INSERT INTO ' . db_prefix('criersboard_follows') . ' (follower,followed,followdate) VALUES (?,?,?)', true, array($uid, $id, date('Y-m-d H:i:s')));
		}
		return array('name'=>(string)$accounts[$id]['name'], 'locked'=>$hidden, 'already'=>$already);
	});
}

/** Whether $follower follows $followed: asked only for the signed-in player, as follower. */
function criersboard_follows(int $follower, int $followed): bool {
	return db_query('SELECT followed FROM ' . db_prefix('criersboard_follows') . ' WHERE follower=? AND followed=?', true, array($follower, $followed)) !== array();
}

/**
 * Makes the signed-in player block $id ($block true) or stop blocking them (maintenance task 41), in one transaction with
 * the module's row and both accounts locked, in id order. A block takes away any follow between the two, both ways, and
 * nobody is told. Already so, nothing changes. Refused, changing nothing: themselves (409), a player who is not there, or
 * to block one who is locked (404), and a block past the 500th, every row the player holds counted (409). Returns the
 * other player's name.
 */
function criersboard_block(int $id, bool $block): string {
	return criersboard_transaction(function () use ($id, $block): string {
		global $session;
		$uid = (int)$session['user']['acctid'];
		criersboard_lock();
		if ($id === $uid) throw criersboard_refusal(409, "You cannot block yourself. Nothing was changed.");
		$accounts = criersboard_lock_accounts($uid, $id);
		if (!isset($accounts[$id]) || ($block && (int)$accounts[$id]['locked'] !== 0)) {
			throw criersboard_refusal(404, "There is no such player on the board. Nothing was changed.");
		}
		if (!$block) {
			db_query('DELETE FROM ' . db_prefix('criersboard_blocks') . ' WHERE blocker=? AND blocked=?', true, array($uid, $id));
		} elseif (!criersboard_blocks($uid, $id)) {
			$held = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_blocks') . ' WHERE blocker=?', true, array($uid))[0]['n'];
			if ($held >= CRIERSBOARD_BLOCKS) {
				throw criersboard_refusal(409, sprintf("You already block %s players, the most you can. Unblock someone first. Nothing was changed.", CRIERSBOARD_BLOCKS));
			}
			db_query('INSERT INTO ' . db_prefix('criersboard_blocks') . ' (blocker,blocked,blockdate) VALUES (?,?,?)', true, array($uid, $id, date('Y-m-d H:i:s')));
			db_query('DELETE FROM ' . db_prefix('criersboard_follows') . ' WHERE (follower=? AND followed=?) OR (follower=? AND followed=?)', true, array($uid, $id, $id, $uid));
		}
		return (string)$accounts[$id]['name'];
	});
}

/** Whether $blocker blocks $blocked: shown only to the signed-in player, as blocker. */
function criersboard_blocks(int $blocker, int $blocked): bool {
	return db_query('SELECT blocked FROM ' . db_prefix('criersboard_blocks') . ' WHERE blocker=? AND blocked=?', true, array($blocker, $blocked)) !== array();
}

/** Whether there is a block between two players, either way: neither is on the board for the other. */
function criersboard_between(int $one, int $other): bool {
	return criersboard_blocks($one, $other) || criersboard_blocks($other, $one);
}

/**
 * A reason as it is stored, trimmed, from what was typed: at most $most characters, valid text on one line; $needed: not
 * empty. $not starts the refusal (400): what was not done.
 */
function criersboard_reason(string $raw, int $most, bool $needed, string $not): string {
	require_once 'lib/sanitize.php';
	if (!mb_check_encoding($raw, 'UTF-8')) throw criersboard_refusal(400, "$not: the reason is not valid text. Nothing was changed.");
	$raw = trim($raw);
	if (preg_match('/[\x00-\x1f\x7f]/', $raw) === 1) throw criersboard_refusal(400, "$not: the reason cannot hold line breaks or control characters. Nothing was changed.");
	if (mb_strlen($raw, 'UTF-8') > $most) throw criersboard_refusal(400, "$not: the reason is longer than $most characters. Nothing was changed.");
	if ($needed && trim(color_sanitize($raw)) === '') throw criersboard_refusal(400, "$not: write the reason first. Nothing was changed.");
	return $raw;
}

/**
 * The notice or reply $id that the signed-in player can report (maintenance task 41), or a refusal: one they do not see on
 * the board (404: not there, removed, or hidden by a lock or a block, its own or its notice's, in the same words), their
 * own (409), one they already reported, its report open or closed (409), and one past their 20th open report (409).
 *
 * @return array<string, mixed> the row (CRIERSBOARD_COLUMNS)
 */
function criersboard_reportable(int $id): array {
	global $session;
	$uid = (int)$session['user']['acctid'];
	$own = db_query('SELECT author FROM ' . db_prefix('criersboard') . ' WHERE noticeid=?', true, array($id));
	if (count($own) === 1 && (int)$own[0]['author'] === $uid) throw criersboard_refusal(409, "You cannot report your own notice or reply. Nothing was changed.");
	$row = criersboard_item($id);
	if ($row === null) throw criersboard_refusal(404, "That was not reported: it is not on the board. Nothing was changed.");
	if (criersboard_reported(array($id)) !== array()) throw criersboard_refusal(409, "You already reported that. Nothing was changed.");
	$open = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_reports') . ' WHERE reporter=? AND closed=0', true, array($uid))[0]['n'];
	if ($open >= CRIERSBOARD_REPORTS) {
		throw criersboard_refusal(409, sprintf("You already have %s reports waiting for staff, the most you can. Staff read those first. Nothing was changed.", CRIERSBOARD_REPORTS));
	}
	return $row;
}

/**
 * Reports a notice or reply for the signed-in player, with the reason they gave, in one transaction with the module's row,
 * their account and the reported row locked. Refused as criersboard_reportable() says. Any player may report, at any
 * level, and a report alone hides nothing (Jim's decision for maintenance task 41).
 */
function criersboard_report(int $id, string $reason): void {
	criersboard_transaction(function () use ($id, $reason): void {
		global $session;
		$uid = (int)$session['user']['acctid'];
		criersboard_lock();
		if (count(db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, array($uid))) !== 1) {
			throw new DomainException('Player no longer exists.');
		}
		db_query('SELECT noticeid FROM ' . db_prefix('criersboard') . ' WHERE noticeid=? FOR UPDATE', true, array($id));
		criersboard_reportable($id);
		db_query('INSERT INTO ' . db_prefix('criersboard_reports') . ' (item,reporter,reason,reportdate,closed) VALUES (?,?,?,?,0)', true,
			array($id, $uid, $reason, date('Y-m-d H:i:s')));
	});
}

/**
 * A staff member's Remove or Keep on a notice or reply, or Restore of an audit row (maintenance task 41), in one
 * transaction with the module's row, the staff member's account (its flag read again) and the row locked. $id: the notice
 * or reply, or for a restore the audit row.
 *
 * - remove: the audit row with $reason and how many open reports it had, removed set to that row's id, the open reports
 *   closed. Refused when it is not on the board now (409).
 * - keep: the open reports closed; it stays on the board. Refused when it is not on the board now or has none (409).
 * - restore: back on the board and the audit row marked; closed reports stay closed. Refused for a row restored already,
 *   one its author deleted while it was reported, and one that is gone with its line or its character (409).
 *
 * Each writes a debug log line about the author, as the gallery's staff actions do. Nobody is mailed.
 */
function criersboard_moderate(string $act, int $id, string $reason = ''): void {
	criersboard_transaction(function () use ($act, $id, $reason): void {
		global $session;
		$uid = (int)$session['user']['acctid'];
		criersboard_lock_module();
		$staff = db_query('SELECT superuser FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, array($uid));
		if (((int)($staff[0]['superuser'] ?? 0) & ($act === 'restore' ? SU_AUDIT_MODERATION : SU_EDIT_COMMENTS)) === 0) {
			throw criersboard_refusal(403, "This action is not authorized. Nothing was changed.");
		}
		$now = date('Y-m-d H:i:s');
		if ($act === 'restore') {
			$audit = db_query('SELECT item,author,parent,moderator,restoredby FROM ' . db_prefix('criersboard_audit') . ' WHERE auditid=? FOR UPDATE', true, array($id));
			if (count($audit) !== 1 || (int)$audit[0]['moderator'] === 0) throw criersboard_refusal(409, "That was not restored: staff did not remove it. Nothing was changed.");
			if ((int)$audit[0]['restoredby'] !== 0) throw criersboard_refusal(409, "That was already restored. Nothing was changed.");
			$row = db_query('SELECT n.removed FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author WHERE n.noticeid=? FOR UPDATE', true, array((int)$audit[0]['item']));
			if (count($row) !== 1 || (int)$row[0]['removed'] !== $id) {
				throw criersboard_refusal(409, "That was not restored: it is gone, because its author deleted it or the character was deleted. Nothing was changed.");
			}
			db_query('UPDATE ' . db_prefix('criersboard') . ' SET removed=0 WHERE noticeid=?', true, array((int)$audit[0]['item']));
			db_query('UPDATE ' . db_prefix('criersboard_audit') . ' SET restoredby=?, restoredate=? WHERE auditid=?', true, array($uid, $now, $id));
			debuglog($session['user']['name'] . "`0 restored a " . ((int)$audit[0]['parent'] === 0 ? 'notice' : 'reply') . " on the Crier's Board", (int)$audit[0]['author']);
			return;
		}
		$row = db_query('SELECT author,parent,notice,postdate,removed FROM ' . db_prefix('criersboard') . ' WHERE noticeid=? FOR UPDATE', true, array($id));
		$there = count($row) === 1 && (int)$row[0]['removed'] === 0;
		if ($there && (int)$row[0]['parent'] !== 0) {
			$there = db_query('SELECT noticeid FROM ' . db_prefix('criersboard') . ' WHERE noticeid=? AND removed=0 FOR UPDATE', true, array((int)$row[0]['parent'])) !== array();
		}
		if (!$there) throw criersboard_refusal(409, $act === 'keep' ? "That was not kept: it is no longer on the board. Nothing was changed." : "That was not removed: it is no longer on the board. Nothing was changed.");
		$what = (int)$row[0]['parent'] === 0 ? 'notice' : 'reply';
		$open = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_reports') . ' WHERE item=? AND closed=0', true, array($id))[0]['n'];
		if ($act === 'keep') {
			if ($open === 0) throw criersboard_refusal(409, "That has no open report. Nothing was changed.");
		} else {
			db_query('INSERT INTO ' . db_prefix('criersboard_audit') . ' (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby) VALUES (?,?,?,?,?,?,?,?,?,0)', true,
				array($id, (int)$row[0]['author'], (int)$row[0]['parent'], (string)$row[0]['notice'], (string)$row[0]['postdate'], $open, $uid, $reason, $now));
			db_query('UPDATE ' . db_prefix('criersboard') . ' SET removed=? WHERE noticeid=?', true, array((int)db_insert_id(), $id));
		}
		db_query('UPDATE ' . db_prefix('criersboard_reports') . ' SET closed=? WHERE item=? AND closed=0', true, array($uid, $id));
		debuglog($session['user']['name'] . "`0 " . ($act === 'keep' ? "kept a reported $what" : "removed a $what") . " on the Crier's Board", (int)$row[0]['author']);
	});
}

/**
 * Stores $highest as the highest reply id the signed-in player has seen (the preference repliesseen), read again with
 * the account locked, so it only ever goes up.
 */
function criersboard_seen(int $highest): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	if ($highest <= (int)get_module_pref('repliesseen', 'criersboard', $uid)) return;
	criersboard_transaction(function () use ($uid, $highest): void {
		db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, array($uid));
		$rows = db_query('SELECT value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=? FOR UPDATE', true, array('criersboard', 'repliesseen', $uid));
		if ($highest > (int)($rows[0]['value'] ?? 0)) set_module_pref('repliesseen', (string)$highest, 'criersboard', $uid);
	});
}

/**
 * A deleted character's board (the delete_character hook, inside the deletion's transaction): their notices with every
 * reply on them, their replies on others' notices, their follows both ways, their pin times and, since maintenance task
 * 41, their blocks both ways, the reports they filed and the reports on every row that goes. The audit stays.
 */
function criersboard_delete_author(int $acctid): void {
	if ($acctid < 1) return;
	db_query('DELETE r FROM ' . db_prefix('criersboard_reports') . ' AS r JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.item LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent WHERE n.author=? OR o.author=?', true, array($acctid, $acctid));
	db_query('DELETE FROM ' . db_prefix('criersboard_reports') . ' WHERE reporter=?', true, array($acctid));
	db_query('DELETE FROM ' . db_prefix('criersboard_blocks') . ' WHERE blocker=?', true, array($acctid));
	db_query('DELETE FROM ' . db_prefix('criersboard_blocks') . ' WHERE blocked=?', true, array($acctid));
	db_query('DELETE r FROM ' . db_prefix('criersboard') . ' AS r JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.parent WHERE n.author=? AND n.parent=0', true, array($acctid));
	db_query('DELETE FROM ' . db_prefix('criersboard') . ' WHERE author=?', true, array($acctid));
	db_query('DELETE FROM ' . db_prefix('criersboard_follows') . ' WHERE follower=?', true, array($acctid));
	db_query('DELETE FROM ' . db_prefix('criersboard_follows') . ' WHERE followed=?', true, array($acctid));
	db_query('DELETE FROM ' . db_prefix('criersboard_pins') . ' WHERE author=?', true, array($acctid));
}

/**
 * Once a game day (the newday-runonce hook, from daily maintenance): every row whose author has no account goes, and a
 * notice's replies with it, whoever wrote them. A character deleted while the board was off left their rows, since the
 * delete_character hook runs only while it is on; the pages never show them (each query joins accounts), and they are
 * gone the first game day after the board is turned on again (Jim's decision: a deleted character's board goes with
 * them). So go, since maintenance task 40, the follows where either account is gone, and the pin times whose author is
 * gone or that no window reaches; and since maintenance task 41 the blocks where either account is gone and the reports
 * whose reporter or row is gone. A locked account's rows stay, and the audit is never swept. One DELETE per kind, in one
 * transaction: daily maintenance's own for the hook (resurrection_invoke_module_hook(), which records the day in the same
 * transaction), else the board's.
 */
function criersboard_sweep(): void {
	$work = static function (): void {
		// The replies on a notice whose author has no account.
		db_query('DELETE r FROM ' . db_prefix('criersboard') . ' AS r JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.parent LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author WHERE n.parent=? AND a.acctid IS NULL', true, array(0));
		// The notices and replies whose author has no account.
		db_query('DELETE n FROM ' . db_prefix('criersboard') . ' AS n LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author WHERE a.acctid IS NULL', true);
		// The follows where the follower or the followed player has no account.
		db_query('DELETE f FROM ' . db_prefix('criersboard_follows') . ' AS f LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.follower LEFT JOIN ' . db_prefix('accounts') . ' AS b ON b.acctid=f.followed WHERE a.acctid IS NULL OR b.acctid IS NULL', true);
		// The pin times whose author has no account, and those older than the longest window.
		db_query('DELETE p FROM ' . db_prefix('criersboard_pins') . ' AS p LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=p.author WHERE a.acctid IS NULL OR p.pindate<?', true, array(date('Y-m-d H:i:s', time() - CRIERSBOARD_PINS_KEPT)));
		// The blocks where the blocker or the blocked player has no account.
		db_query('DELETE k FROM ' . db_prefix('criersboard_blocks') . ' AS k LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=k.blocker LEFT JOIN ' . db_prefix('accounts') . ' AS b ON b.acctid=k.blocked WHERE a.acctid IS NULL OR b.acctid IS NULL', true);
		// The reports whose reporter has no account, and those on a row that is gone (the rows above went first).
		db_query('DELETE r FROM ' . db_prefix('criersboard_reports') . ' AS r LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=r.reporter LEFT JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.item WHERE a.acctid IS NULL OR n.noticeid IS NULL', true);
	};
	if ($GLOBALS['dbinfo']['connection']->inTransaction()) {
		$work();
	} else {
		criersboard_transaction($work);
	}
}

// ---------------------------------------------------------------------------------------------------------------------
// Reading: the notices, paged, and their replies.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What a player sees of the board: the one rule (maintenance task 41) of every query that shows a player notices or
 * replies, or counts them. The row (n) is not removed, its author's account (a) is not locked, and there is no block
 * between the author and the viewer, either way. The two joins find the block by its key: k, the viewer blocks the author;
 * m, the author blocks the viewer. Each query names the board's rows n and their authors a, and joins the blocks twice:
 *
 *   ... LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER . ' ... WHERE ' . CRIERSBOARD_SHOWN
 *
 * and each binds the viewer's acctid twice, for the two joins, before its other values.
 */
const CRIERSBOARD_BLOCKED = ' AS k ON k.blocker=? AND k.blocked=a.acctid LEFT JOIN ';
const CRIERSBOARD_BLOCKER = ' AS m ON m.blocker=a.acctid AND m.blocked=?';
const CRIERSBOARD_SHOWN = 'n.removed=0 AND a.locked=0 AND k.blocker IS NULL AND m.blocker IS NULL';

/**
 * What staff see of it (the staff's page and its count): every row on the board now, not removed and not on a removed
 * notice (o, the notice a reply is on). A lock or a block hides nothing from them.
 */
const CRIERSBOARD_STANDING = 'n.removed=0 AND (n.parent=0 OR o.removed=0)';

/**
 * The columns a row of the chat's needs (resurrection_comment_row()), read from the board (n), its author's account (a)
 * and their clan (c): the text as comment, the author's name, clan and race.
 */
const CRIERSBOARD_COLUMNS = 'n.noticeid,n.author,n.parent,n.notice AS comment,n.postdate,n.removed,a.acctid,a.name,a.clanrank,a.race,c.clanshort';

/**
 * One page of notices, newest first, every player's or one author's: the page asked for, or the last when it is past
 * the end, by the board's one rule (CRIERSBOARD_SHOWN). $removed: the signed-in player's own (the Yours tab), with the
 * ones staff removed.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/stream-order.php, bms_stream_query_paged() (the total, the page,
 * the pages; a page past the last shows the last), _bonumark_stream/app/functions-stream.php, bms_sort_stream_posts()
 * (newest first) and bms_stream_posts_per_page() (a page size of 1 to 100).
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_notices(?int $author, int $page, int $size, bool $removed = false): array {
	global $session;
	$uid = (int)$session['user']['acctid'];
	$size = max(1, min(100, $size));
	if ($removed) {
		$total = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS n WHERE n.parent=0 AND n.author=?', true, array($uid))[0]['n'];
	} elseif ($author === null) {
		$total = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND n.parent=0', true, array($uid, $uid))[0]['n'];
	} else {
		$total = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND n.parent=0 AND n.author=?', true, array($uid, $uid, $author))[0]['n'];
	}
	$pages = max(1, (int)ceil($total / $size));
	$page = max(1, min($page, $pages));
	$limit = array($size, ($page - 1) * $size);
	if ($removed) {
		$rows = db_query('SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid'
			. ' WHERE n.parent=0 AND n.author=? ORDER BY n.postdate DESC, n.noticeid DESC LIMIT ? OFFSET ?', true, array_merge(array($uid), $limit));
	} elseif ($author === null) {
		$rows = db_query('SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid WHERE ' . CRIERSBOARD_SHOWN . ' AND n.parent=0 ORDER BY n.postdate DESC, n.noticeid DESC LIMIT ? OFFSET ?', true, array_merge(array($uid, $uid), $limit));
	} else {
		$rows = db_query('SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid WHERE ' . CRIERSBOARD_SHOWN . ' AND n.parent=0 AND n.author=? ORDER BY n.postdate DESC, n.noticeid DESC LIMIT ? OFFSET ?', true, array_merge(array($uid, $uid, $author), $limit));
	}
	return array('total'=>$total, 'page'=>$page, 'pages'=>$pages, 'rows'=>$rows);
}

/**
 * One notice or reply as the signed-in player sees it on the board, by the board's one rule, a reply only while its notice
 * is on the board for them too; null for one they do not see.
 *
 * @return array<string, mixed>|null
 */
function criersboard_item(int $id): ?array {
	global $session;
	$uid = (int)$session['user']['acctid'];
	$rows = db_query('SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
		. ' LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid WHERE ' . CRIERSBOARD_SHOWN . ' AND n.noticeid=?', true, array($uid, $uid, $id));
	if (count($rows) !== 1) return null;
	return (int)$rows[0]['parent'] === 0 || criersboard_item((int)$rows[0]['parent']) !== null ? $rows[0] : null;
}

/**
 * Which of the notices and replies $items the signed-in player has reported, the closed reports too: [id => true].
 *
 * @param list<int> $items
 * @return array<int, true>
 */
function criersboard_reported(array $items): array {
	global $session;
	if ($items === array()) return array();
	$rows = db_query('SELECT item FROM ' . db_prefix('criersboard_reports') . ' WHERE reporter=? AND FIND_IN_SET(item,?)>0', true,
		array((int)$session['user']['acctid'], implode(',', $items)));
	return array_fill_keys(array_map(static fn (array $row): int => (int)$row['item'], $rows), true);
}

/**
 * The replies on each of $notices, oldest first, at most 50 each, by the board's one rule, and the signed-in player's own
 * that staff removed, each in its place.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_list_comments_for_slug() (a post's comments,
 * ORDER BY created_at ASC, id ASC).
 *
 * @param list<int> $notices
 * @return array<int, list<array<string, mixed>>>
 */
function criersboard_replies(array $notices): array {
	global $session;
	$uid = (int)$session['user']['acctid'];
	$replies = array();
	foreach ($notices as $notice) {
		$rows = db_query('SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid WHERE n.parent=? AND ((' . CRIERSBOARD_SHOWN . ') OR (n.removed<>0 AND n.author=?)) ORDER BY n.postdate, n.noticeid LIMIT ?', true,
			array($uid, $uid, (int)$notice, $uid, CRIERSBOARD_REPLIES));
		if ($rows !== array()) $replies[(int)$notice] = $rows;
	}
	return $replies;
}

/**
 * One page of a list of the signed-in player's: its count and its rows, one bound query each ($sql ends with LIMIT and
 * OFFSET), the page asked for, or the last when it is past the end, as criersboard_notices() pages.
 *
 * @param list<int> $values both queries' values
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_page(string $count, string $sql, array $values, int $page): array {
	$total = (int)db_query($count, true, $values)[0]['n'];
	$pages = max(1, (int)ceil($total / CRIERSBOARD_PAGE));
	$page = max(1, min($page, $pages));
	return array('total'=>$total, 'page'=>$page, 'pages'=>$pages,
		'rows'=>$total === 0 ? array() : db_query($sql, true, array_merge($values, array(CRIERSBOARD_PAGE, ($page - 1) * CRIERSBOARD_PAGE))));
}

/**
 * The notices of the players $uid, the signed-in player, follows, newest first, 25 to a page, by the board's one rule.
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_followed_notices(int $uid, int $page): array {
	return criersboard_page(
		'SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_follows') . ' AS f JOIN ' . db_prefix('criersboard') . ' AS n ON n.author=f.followed AND n.parent=0 JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND f.follower=?',
		'SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard_follows') . ' AS f JOIN ' . db_prefix('criersboard') . ' AS n ON n.author=f.followed AND n.parent=0 JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid WHERE ' . CRIERSBOARD_SHOWN . ' AND f.follower=? ORDER BY n.postdate DESC, n.noticeid DESC LIMIT ? OFFSET ?',
		array($uid, $uid, $uid), $page);
}

/**
 * The players $uid follows, by name, 25 to a page, a locked one too, so that they can be unfollowed.
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_followed_players(int $uid, int $page): array {
	return criersboard_page(
		'SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.followed WHERE f.follower=?',
		'SELECT a.acctid,a.name,a.race FROM ' . db_prefix('criersboard_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.followed WHERE f.follower=? ORDER BY a.name, a.acctid LIMIT ? OFFSET ?',
		array($uid), $page);
}

/**
 * The players $uid blocks (maintenance task 41), by name, 25 to a page, a locked one too, so that they can be unblocked.
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_blocked_players(int $uid, int $page): array {
	return criersboard_page(
		'SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_blocks') . ' AS k JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=k.blocked WHERE k.blocker=?',
		'SELECT a.acctid,a.name,a.race FROM ' . db_prefix('criersboard_blocks') . ' AS k JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=k.blocked WHERE k.blocker=? ORDER BY a.name, a.acctid LIMIT ? OFFSET ?',
		array($uid), $page);
}

/**
 * The notices of $uid, the signed-in player, that have a reply by another player, the one with the newest such reply
 * first, 25 to a page: the replies by the board's one rule, on notices staff did not remove.
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_replied_notices(int $uid, int $page): array {
	return criersboard_page(
		'SELECT COUNT(DISTINCT o.noticeid) AS n FROM ' . db_prefix('criersboard') . ' AS o JOIN ' . db_prefix('criersboard') . ' AS n ON n.parent=o.noticeid JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND o.removed=0 AND o.author=? AND o.parent=0 AND n.author<>?',
		'SELECT ' . CRIERSBOARD_COLUMNS . ' FROM (SELECT n.parent, MAX(n.noticeid) AS newest FROM ' . db_prefix('criersboard') . ' AS o JOIN ' . db_prefix('criersboard') . ' AS n ON n.parent=o.noticeid JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND o.removed=0 AND o.author=? AND o.parent=0 AND n.author<>? GROUP BY n.parent) AS l JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=l.parent JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid'
			. ' ORDER BY l.newest DESC LIMIT ? OFFSET ?',
		array($uid, $uid, $uid, $uid), $page);
}

/**
 * The highest id of a reply by another player on the notices of $uid, the signed-in player, 0 for none: by the board's
 * one rule, on notices staff did not remove.
 */
function criersboard_newest_reply(int $uid): int {
	return (int)db_query('SELECT MAX(n.noticeid) AS n FROM ' . db_prefix('criersboard') . ' AS o JOIN ' . db_prefix('criersboard') . ' AS n ON n.parent=o.noticeid JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
		. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND o.removed=0 AND o.author=? AND o.parent=0 AND n.author<>?', true, array($uid, $uid, $uid, $uid))[0]['n'];
}

/**
 * How many players $acctid follows and how many follow them, locked accounts left out: the two numbers of a bio page, all
 * another player ever sees of it.
 *
 * @return array{following:int,followers:int}
 */
function criersboard_counts(int $acctid): array {
	return array(
		'following'=>(int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.followed WHERE f.follower=? AND a.locked=0', true, array($acctid))[0]['n'],
		'followers'=>(int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.follower WHERE f.followed=? AND a.locked=0', true, array($acctid))[0]['n'],
	);
}

// ---------------------------------------------------------------------------------------------------------------------
// The pages (maintenance task 69, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The Crier's Board"). No page
// has a menu: the way out stands beside the title. The board has its box and its four tabs on each of them; a notice is
// the chat's row, its replies behind a line and its buttons under them. A button outside a private part
// (criersboard_private()) never changes with whom the player follows or blocks, and neither does the page around it.
// ---------------------------------------------------------------------------------------------------------------------

/** The four tabs: each its words and its op ('' is the board's own address, Everyone). */
const CRIERSBOARD_TABS = array('everyone'=>array('Everyone', ''), 'following'=>array('Following', 'following'), 'replies'=>array('Replies', 'replies'), 'yours'=>array('Yours', 'yours'));
/**
 * The id only an answered page has: a new reply, or why a box was refused. Each box's form ends its address in it, the
 * same for every notice, so that a phone opens the answered page there, and no address names a notice.
 */
const CRIERSBOARD_ANSWER = 'rz-board-answer';

/** Plain text, escaped. */
function criersboard_escape(string $text): string {
	return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** The address of page $page of a tab. */
function criersboard_tab_url(string $tab, int $page = 1): string {
	$op = CRIERSBOARD_TABS[$tab][1];
	return CRIERSBOARD_ADDRESS . ($op === '' ? '' : '&op=' . $op) . ($page > 1 ? '&page=' . $page : '');
}

/** Hidden fields of a form. */
function criersboard_hidden(array $fields): string {
	$html = '';
	foreach ($fields as $name => $value) {
		$html .= "<input type='hidden' name='" . criersboard_escape((string)$name) . "' value='" . criersboard_escape((string)$value) . "'>";
	}
	return $html;
}

/**
 * A POST form of one button, sent once from a page: its action, the form token, the action token ($scope '': none, for a
 * button that only opens a page or asks), its hidden fields and its button, which $label names to a screen reader.
 */
function criersboard_button(string $url, string $scope, array $fields, string $button, string $label, string $class = '', bool $once = true): string {
	global $session;
	// bio.php does not load the form and action tokens' helpers; the button is on the bio page since maintenance task 40.
	require_once 'lib/player_mutation.php';
	addnav("", $url);
	return "<form action='" . criersboard_escape($url) . "' method='POST'" . resurrection_presentation("inline-form") . ">"
		. ($scope === '' ? resurrection_csrf_field() : resurrection_action_fields($scope, (string)$session['user']['acctid']))
		. criersboard_hidden($fields)
		. "<button type='submit' class='" . trim(resurrection_button_class() . ' ' . $class) . "'" . ($once ? resurrection_button_once() : '')
		. " aria-label='" . criersboard_escape($label) . "'>" . criersboard_escape($button) . "</button></form>";
}

/**
 * Prints what $draw prints as a part of the page that tells whom the player follows (maintenance task 40), or whom they
 * block or name in a report (maintenance task 41): shown now and never kept. The game keeps each player's last page
 * (accounts_output) and the account editor shows it to staff, so this part goes through the game's one rule for that
 * (resurrection_private_output(), lib/pageparts.php): the kept copy has a fixed note in its place, and "Back to the Game"
 * opens the page again by its own address, with the part (maintenance task 70).
 *
 * The comment put in front keeps the part from ever being empty. The game remembers no empty secret
 * (resurrection_secret_register()), so a page whose only secret part printed nothing was kept as it was, with two bare
 * markers where another player's page has the note, and the two told apart whether the player follows a locked one.
 * A private part never holds another: the kept copy would end at the inner one's end.
 */
function criersboard_private(callable $draw): void {
	global $output;
	$before = $output;
	$output = '';
	try {
		$draw();
		$part = $output;
	} finally {
		$output = $before;
	}
	$part = '<!--rz-criersboard-->' . $part;
	resurrection_private_output($part);
}

/**
 * The address of a bio page from the Following page: op=bio with a random word that only this session's last Following
 * page can read, never the player's id, because a player's allowed links are on the account editor (maintenance task 40).
 */
function criersboard_bio_link(int $acctid): string {
	$links = is_array($_SESSION['criersboard_bios'] ?? null) ? $_SESSION['criersboard_bios'] : array();
	$word = array_search($acctid, $links, true);
	if ($word === false) {
		$word = 'b' . bin2hex(random_bytes(8));
		$links[$word] = $acctid;
		$_SESSION['criersboard_bios'] = $links;
	}
	$url = "runmodule.php?module=criersboard&op=bio&to=" . $word;
	addnav("", $url);
	return $url;
}

/**
 * The addresses of Follow, Unfollow, Block and Unblock (maintenance task 41 added the last two): all four are allowed
 * wherever any of the buttons is, so the page's allowed links do not tell which it had.
 */
function criersboard_follow_links(): void {
	addnav("", "runmodule.php?module=criersboard&op=follow");
	addnav("", "runmodule.php?module=criersboard&op=unfollow");
	addnav("", "runmodule.php?module=criersboard&op=block");
	addnav("", "runmodule.php?module=criersboard&op=unblock");
}

/**
 * The addresses of every press a tab can offer, allowed on each tab whether or not it has the button: what Following lists,
 * and so which buttons it has, is the follower's alone, so the allowed links must not tell it (maintenance task 69).
 */
function criersboard_board_links(): void {
	criersboard_follow_links();
	foreach (array("post", "reply", "delete", "report") as $op) addnav("", "runmodule.php?module=criersboard&op=" . $op);
}

/** Follow or Unfollow for one player, by what the signed-in player does now: on a player's page and their notices. */
function criersboard_follow_button(int $acctid, string $name, bool $follows, bool $once = true): string {
	criersboard_follow_links();
	$op = $follows ? "unfollow" : "follow";
	$button = translate_inline($follows ? "Unfollow" : "Follow");
	return criersboard_button("runmodule.php?module=criersboard&op=" . $op, 'criersboard-' . $op, array('id'=>$acctid), $button, $button . ' ' . full_sanitize($name), '', $once);
}

/**
 * The board's Follow on a notice (Everyone and Replies): always "Follow", its fields and its address the same whether or
 * not the player follows the author, so that it tells nothing. The page it comes back to says which it was, privately.
 */
function criersboard_follow_press(int $acctid, string $name, string $tab, int $page): string {
	criersboard_follow_links();
	$button = translate_inline("Follow");
	return criersboard_button("runmodule.php?module=criersboard&op=follow", 'criersboard-follow',
		array('id'=>$acctid, 'from'=>$tab) + ($page > 1 ? array('page'=>$page) : array()), $button, $button . ' ' . full_sanitize($name));
}

/** Block or Unblock for one player, by what the signed-in player does now. */
function criersboard_block_button(int $acctid, string $name, bool $blocks, bool $once = true): string {
	criersboard_follow_links();
	$op = $blocks ? "unblock" : "block";
	$button = translate_inline($blocks ? "Unblock" : "Block");
	return criersboard_button("runmodule.php?module=criersboard&op=" . $op, 'criersboard-' . $op, array('id'=>$acctid), $button, $button . ' ' . full_sanitize($name), '', $once);
}

/**
 * Report for a row that is not the player's own, or "Reported" once they did (maintenance task 41): a POST to the one
 * address op=report, so no page's allowed links name a row, and it opens a page that asks before anything is sent.
 *
 * @param array<string, mixed> $row
 */
function criersboard_report_button(array $row, bool $reported, string $class = ''): string {
	if ($reported) return "<span class='rz-action-note'>" . criersboard_escape(translate_inline("Reported")) . "</span>";
	return criersboard_button("runmodule.php?module=criersboard&op=report", '', array('id'=>(int)$row['noticeid']), translate_inline("Report"),
		sprintf_translate((int)$row['parent'] === 0 ? "Report the notice by %s" : "Report the reply by %s", full_sanitize((string)$row['name'])), $class);
}

/**
 * Take Down on the player's own notice or reply, staff-removed ones too: it asks first. Its fields say where the press
 * was, for Everyone, Replies and Yours; from Following and a player's page it says nothing, as on Everyone's first page.
 *
 * @param array<string, mixed> $row
 */
function criersboard_takedown_button(array $row, string $tab, int $page, string $class = ''): string {
	$fields = array('id'=>(int)$row['noticeid']);
	if ($tab === 'replies' || $tab === 'yours') $fields['from'] = $tab;
	if ($page > 1 && ($tab === 'everyone' || $tab === 'replies' || $tab === 'yours')) $fields['page'] = $page;
	return criersboard_button("runmodule.php?module=criersboard&op=delete", '', $fields, translate_inline("Take Down"),
		translate_inline((int)$row['parent'] === 0 ? "Take down your notice" : "Take down your reply"), $class);
}

/**
 * A notice's Reply, closed until used (it works with no script): a box under the notice's buttons, with Send. A refused
 * reply's is open, with what was typed still in it and why under it.
 *
 * @param array<string, mixed> $notice
 * @param array{box: int, text: string, why: string}|null $refused
 */
function criersboard_reply_box(array $notice, string $tab, int $page, ?array $refused): string {
	global $session;
	$url = "runmodule.php?module=criersboard&op=reply";
	addnav("", $url);
	$id = (int)$notice['noticeid'];
	$own = (int)$notice['author'] === (int)$session['user']['acctid'];
	$name = full_sanitize((string)$notice['name']);
	$mine = $refused !== null && $refused['box'] === $id;
	$box = "criersboard-reply-" . $tab . "-" . $id;
	$typed = $mine ? $refused['text'] : '';
	$fields = array('notice'=>$id) + ($tab === 'replies' || $tab === 'yours' ? array('from'=>$tab) : array()) + ($page > 1 && $tab !== 'following' ? array('page'=>$page) : array());
	return "<details class='rz-reply-box'" . ($mine ? " open" : "") . "><summary class='" . resurrection_button_class() . "' aria-label='"
		. criersboard_escape($own ? translate_inline("Reply to your notice") : sprintf_translate("Reply to %s", $name)) . "'>" . criersboard_escape(translate_inline("Reply")) . "</summary>"
		. "<form action='" . criersboard_escape($url . '#' . CRIERSBOARD_ANSWER) . "' method='POST'>" . resurrection_action_fields('criersboard-reply', (string)$session['user']['acctid'])
		. criersboard_hidden($fields)
		. "<label for='" . $box . "' class='rz-sr'>" . criersboard_escape(translate_inline("Reply to this notice (280 characters)")) . "</label>"
		. "<textarea id='" . $box . "' name='text' rows='2' maxlength='" . CRIERSBOARD_LENGTH . "'"
		. ($mine ? " aria-invalid='true' aria-describedby='" . CRIERSBOARD_ANSWER . "'" : "") . ">" . criersboard_textarea($typed) . "</textarea>"
		. ($mine ? $refused['why'] : '')
		. "<button type='submit' class='" . resurrection_button_class() . "'" . resurrection_button_once() . " aria-label='"
		. criersboard_escape($own ? translate_inline("Send your reply to your notice") : sprintf_translate("Send your reply to %s", $name)) . "'>"
		. criersboard_escape(translate_inline("Send")) . "</button></form></details>";
}

/** What was typed, as a textarea holds it: the parser drops a first line break, so one more stands in its place. */
function criersboard_textarea(string $typed): string {
	return (preg_match('/\A[\r\n]/', $typed) === 1 ? "\n" : '') . criersboard_escape($typed);
}

/**
 * The board's box for a notice, on all four tabs; under the level, today's line in its place. A refused notice is still in
 * it, with why under it. The page it was on goes with it, for a refusal to come back to; the Following page's number is
 * the follower's alone.
 *
 * @param array{box: int, text: string, why: string}|null $refused
 */
function criersboard_post_box(string $tab, int $page, bool $canpost, int $postlevel, ?array $refused): void {
	global $session;
	if (!$canpost) {
		criersboard_empty(sprintf_translate("You can pin a notice from level %s, or with a dragon kill.", $postlevel));
		return;
	}
	$url = "runmodule.php?module=criersboard&op=post";
	addnav("", $url);
	$mine = $refused !== null && $refused['box'] === 0;
	$here = $page > 1 ? array('page'=>$page) : array();
	rawoutput("<form action='" . criersboard_escape($url . '#' . CRIERSBOARD_ANSWER) . "' method='POST' class='rz-pin'>"
		. resurrection_action_fields('criersboard-post', (string)$session['user']['acctid']) . criersboard_hidden($tab === 'everyone' ? array() : array('from'=>$tab)));
	if ($tab === 'following') criersboard_private(static function () use ($here): void { rawoutput(criersboard_hidden($here)); });
	else rawoutput(criersboard_hidden($here));
	rawoutput("<label for='criersboard-notice'>" . criersboard_escape(translate_inline("Pin a Notice")) . "</label>"
		. "<textarea id='criersboard-notice' name='text' rows='2' maxlength='" . CRIERSBOARD_LENGTH . "' aria-describedby='" . ($mine ? CRIERSBOARD_ANSWER . ' ' : '') . "criersboard-notice-help'"
		. ($mine ? " aria-invalid='true'" : "") . ">" . criersboard_textarea($mine ? $refused['text'] : '') . "</textarea>"
		. ($mine ? $refused['why'] : '')
		. "<div class='rz-pin-foot'><span class='rz-hint' id='criersboard-notice-help'>" . criersboard_escape(sprintf_translate("%s letters at most", CRIERSBOARD_LENGTH)) . "</span>"
		. "<button type='submit' class='" . resurrection_button_class(true) . "'" . resurrection_button_once() . " aria-label='" . criersboard_escape(translate_inline("Post your notice")) . "'>"
		. criersboard_escape(translate_inline("Post")) . "</button></div></form>");
}

/** How many replies by others on the player's notices are new since they last opened Replies, by the board's one rule. */
function criersboard_new_replies(int $uid): int {
	$seen = (int)get_module_pref('repliesseen', 'criersboard', $uid);
	return (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS o JOIN ' . db_prefix('criersboard') . ' AS n ON n.parent=o.noticeid JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
		. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND o.removed=0 AND o.author=? AND o.parent=0 AND n.author<>? AND n.noticeid>?', true, array($uid, $uid, $uid, $uid, $seen))[0]['n'];
}

/**
 * The four tabs, the open one marked for a screen reader too. Replies carries how many are new, in the circle Mail has:
 * the player's alone (criersboard_private()), since a block changes it.
 */
function criersboard_tabs(string $current): void {
	rawoutput("<nav class='rz-boardtabs' aria-label='" . criersboard_escape(translate_inline("Notices")) . "'>");
	foreach (CRIERSBOARD_TABS as $tab => [$words, $op]) {
		$url = criersboard_tab_url($tab);
		addnav("", $url);
		rawoutput("<a class='button' href='" . criersboard_escape($url) . "'" . ($tab === $current ? " aria-current='page'" : "") . "><span>" . criersboard_escape(translate_inline($words)) . "</span>");
		if ($tab === 'replies') criersboard_private(static function (): void {
			global $session;
			$new = criersboard_new_replies((int)$session['user']['acctid']);
			if ($new > 0) rawoutput("<span class='rz-badge' aria-hidden='true'>" . $new . "</span><span class='rz-sr'>, " . criersboard_escape(sprintf_translate("%s new", $new)) . "</span>");
		});
		rawoutput("</a>");
	}
	rawoutput("</nav>");
}

/** How many replies each of the notices holds, staff-removed and hidden ones counted, as the limit of 50 counts them. */
function criersboard_reply_counts(array $notices): array {
	if ($notices === array()) return array();
	$rows = db_query('SELECT parent, COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' WHERE parent<>0 AND FIND_IN_SET(parent,?)>0 GROUP BY parent', true, array(implode(',', $notices)));
	return array_column(array_map(static fn (array $row): array => array((int)$row['parent'], (int)$row['n']), $rows), 1, 0);
}

/** A row's name linked: bio.php with the board as the way back, or on a private row criersboard_bio_link()'s, which names nobody. */
function criersboard_linked(string $html, array $item, int $acctid, bool $private, string $ret): string {
	$link = $private ? criersboard_bio_link($acctid) : "bio.php?char=" . $acctid . "&ret=" . urlencode($ret);
	if (!$private) addnav("", $link);
	return str_replace("<a href='" . $item['link'] . "'", "<a href='" . criersboard_escape($link) . "'", $html);
}

/**
 * A list of notices, each the chat's row (resurrection_comment_row(), its board form) with its replies set in behind a line
 * and its buttons under them. $tab is a tab of the board ('everyone', 'following', 'replies', 'yours'), 'bio' (a player's
 * page: no Reply, no Follow) or 'notices' (all of one player's: to read, with Report). Every row that is not the player's
 * own has Report, or "Reported", and a row of theirs that staff removed is only that line and Take Down, on every list
 * (maintenance task 41).
 *
 * $state: what the last press did here, 'answer' a new reply's id and 'line' Barnaby's line beside it, or 'refused' a
 * reply's box with what was typed. $ret: the page a bio's way back leads to, never this page's own address: after a follow
 * or a block that would tell which it was, in the kept page and the allowed links (maintenance task 41).
 *
 * @param list<array<string, mixed>> $notices
 * @param array<string, mixed> $state
 */
function criersboard_list(array $notices, string $tab, int $page = 1, bool $canpost = false, array $state = array(), string $ret = CRIERSBOARD_ADDRESS): void {
	global $session;
	require_once 'lib/commentary.php';
	require_once 'lib/what_happened.php';
	$board = isset(CRIERSBOARD_TABS[$tab]);
	$private = $tab === 'following';
	$own = (int)$session['user']['acctid'];
	$standing = array();
	foreach ($notices as $row) if ((int)$row['removed'] === 0) $standing[] = (int)$row['noticeid'];
	$replies = criersboard_replies($standing);
	$held = $board && $canpost ? criersboard_reply_counts($standing) : array();
	$others = array();
	foreach (array_merge($notices, ...array_values($replies)) as $row) if ((int)$row['author'] !== $own) $others[] = (int)$row['noticeid'];
	$reported = criersboard_reported($others);
	$refused = $state['refused'] ?? null;
	$answer = (int)($state['answer'] ?? 0);
	$html = "<ul class='rz-comments rz-notices'>";
	foreach ($notices as $notice) {
		$id = (int)$notice['noticeid'];
		if ((int)$notice['removed'] !== 0) {
			$html .= "<li class='rz-comment rz-notice rz-comment-own'><div class='rz-comment-body'><div class='rz-comment-text'>" . criersboard_escape(translate_inline("This notice was removed by staff."))
				. "</div><div class='rz-notice-acts'>" . criersboard_takedown_button($notice, $tab, $page) . "</div></div></li>";
			continue;
		}
		$under = '';
		if (isset($replies[$id])) {
			$under .= "<ul class='rz-replies'>";
			foreach ($replies[$id] as $row) $under .= criersboard_reply_row($row, $tab, $page, isset($reported[(int)$row['noticeid']]), $answer, (string)($state['line'] ?? ''), $ret);
			$under .= "</ul>";
		}
		$mine = (int)$notice['author'] === $own;
		$full = ($held[$id] ?? 0) >= CRIERSBOARD_REPLIES;
		$acts = $board && $canpost && !$full ? criersboard_reply_box($notice, $tab, $page, $refused) : '';
		// Everyone and Replies; Replies holds the player's own notices, which have none.
		if (!$mine && ($tab === 'everyone' || $tab === 'replies')) $acts .= criersboard_follow_press((int)$notice['author'], (string)$notice['name'], $tab, $page);
		if (!$mine) $acts .= criersboard_report_button($notice, isset($reported[$id]));
		elseif ($tab !== 'notices') $acts .= criersboard_takedown_button($notice, $tab, $page);
		if ($board && $canpost && $full) $acts .= "<p class='rz-hint rz-full'>" . criersboard_escape(translate_inline("This notice has no room for more replies.")) . "</p>";
		if ($acts !== '') $under .= "<div class='rz-notice-acts'>" . $acts . "</div>";
		$item = resurrection_comment_row($notice, true, false, $under);
		$html .= "<li class='" . $item['class'] . " rz-notice'>" . criersboard_linked($item['html'], $item, (int)$notice['author'], $private, $ret) . "</li>";
	}
	output_notl("`0");
	rawoutput($html . "</ul>");
}

/**
 * One reply under its notice: the author's name, the time and, at the end of the first line, a quiet Report or Take Down;
 * then the words. A new one ($answer) is the place the page opens at, with Barnaby's line there.
 *
 * @param array<string, mixed> $row
 */
function criersboard_reply_row(array $row, string $tab, int $page, bool $reported, int $answer, string $line, string $ret): string {
	global $session;
	$new = (int)$row['noticeid'] === $answer;
	$at = $new ? " id='" . CRIERSBOARD_ANSWER . "'" : "";
	$said = $new && $line !== '' ? resurrection_done_note_html($line) : '';
	if ((int)$row['removed'] !== 0) {
		return "<li class='rz-reply rz-comment-own'" . $at . ">" . $said . "<div class='rz-reply-head'><span class='rz-reply-who rz-reply-gone'>" . criersboard_escape(translate_inline("This reply was removed by staff."))
			. "</span>" . criersboard_takedown_button($row, $tab, $page, 'rz-quiet-press') . "</div></li>";
	}
	$mine = (int)$row['author'] === (int)$session['user']['acctid'];
	$item = resurrection_comment_row($row, true, false, '');
	$press = $mine ? ($tab === 'notices' ? '' : criersboard_takedown_button($row, $tab, $page, 'rz-quiet-press')) : criersboard_report_button($row, $reported, 'rz-quiet-press');
	return "<li class='rz-reply" . ($mine ? " rz-comment-own" : "") . "'" . $at . ">" . $said . "<div class='rz-reply-head'><span class='rz-reply-who'>"
		. criersboard_linked((string)($item['name'] ?? ''), $item, (int)$row['author'], $tab === 'following', $ret) . ' ' . ($item['time'] ?? '') . "</span>" . $press . "</div>"
		. "<div class='rz-reply-text'>" . ($item['words'] ?? '') . "</div></li>";
}

/**
 * Older and Newer for a list, only where they lead somewhere, each a link to that page.
 *
 * @param array{total:int,page:int,pages:int,rows:list<array<string, mixed>>} $list
 */
function criersboard_pager(array $list, callable $url, string $label): void {
	$links = '';
	foreach (array(array("Older", $list['page'] < $list['pages'] ? $list['page'] + 1 : null), array("Newer", $list['page'] > 1 ? $list['page'] - 1 : null)) as [$text, $page]) {
		if ($page === null) continue;
		$link = $url($page);
		addnav("", $link);
		$links .= "<a class='button' href='" . criersboard_escape($link) . "'>" . criersboard_escape(translate_inline($text)) . "</a>";
	}
	if ($links !== '') rawoutput("<nav class='rz-pager' aria-label='" . criersboard_escape(translate_inline($label)) . "'>" . $links . "</nav>");
}

/** A heading of the board's pages. */
function criersboard_heading(string $text): void {
	rawoutput("<h3 class='rz-bios-heading'>" . criersboard_escape(translate_inline($text)) . "</h3>");
}

/** A line saying a list is empty. */
function criersboard_empty(string $text): void {
	rawoutput("<p class='rz-empty'>" . criersboard_escape($text) . "</p>");
}

/** The line at the foot of a page: what the board is built from, the About page's words. */
function criersboard_credit(): void {
	$link = "<a href='https://bonumark.org/' rel='noopener'>" . criersboard_escape(translate_inline("Bonumark Stream")) . "</a>";
	rawoutput("<p class='rz-hint rz-boardcredit'>" . sprintf(criersboard_escape(translate_inline("This board is built from %s, software for running your own microblog.")), $link) . "</p>");
}

/** The foot of each tab: the players the player blocked, a quiet link, and the line about Bonumark Stream. */
function criersboard_foot(): void {
	require_once 'lib/player_row.php';
	rawoutput(resurrection_player_links(array(array(CRIERSBOARD_ADDRESS . '&op=blocked', translate_inline("Players You Blocked")))));
	criersboard_credit();
}

/**
 * Barnaby's story, whole, in the page's text color as the other places' stories stand; his name keeps its own.
 */
function criersboard_story(): void {
	require_once 'lib/village_map.php';
	$words = (string)translate("`7A tall oak board stands at the edge of the square, shingled against the rain and bristling with notes: pinned, nailed, and in one case stabbed there with a fork. Beside it, `^Barnaby Wick`7, the town crier, clears a throat that has been cleared ten thousand times.`n`n`&\"Hear ye,\"`7 he says, mostly out of habit. `&\"Pin it short, pin it true, and I'll cry it to anyone who cares to listen.\"`0");
	$words = (string)preg_replace('/`\^(Barnaby[^`]*)`7/', "\x01\$1\x02", $words);
	$words = str_replace(array("\x01", "\x02"), array('`^', '`0'), resurrection_village_plain($words));
	rawoutput("<div class='rz-shop-story'>" . (string)tlbutton_clear() . resurrection_appoencode_closed(holidayize($words, 'output')) . "</div>");
}

/** What a follow, a block or a report did on a page of its own, or a staff member's change, in plain words. */
function criersboard_said(string $said): void {
	rawoutput("<p role='status'>" . criersboard_escape($said) . "</p>");
}

/**
 * The line over a tab about whom the player follows: what the press did, and Unfollow beside it where $unfollow has its
 * fields. It tells whom the player follows, so it stands in a private part.
 *
 * @param array<string, int|string> $unfollow
 */
function criersboard_follow_line(string $said, array $unfollow, string $name): void {
	criersboard_follow_links();
	$press = $unfollow === array() ? '' : criersboard_button("runmodule.php?module=criersboard&op=unfollow", 'criersboard-unfollow', $unfollow,
		translate_inline("Unfollow"), translate_inline("Unfollow") . ' ' . $name);
	rawoutput("<div class='rz-boardline' role='status'><span>" . criersboard_escape($said) . "</span>" . $press . "</div>");
}

/**
 * One of the board's four tabs: Barnaby's line or what a follow did over it, the box, the tabs, the notices, on Everyone
 * his story, and the foot. Following's list, its players and its page numbers are the follower's alone. Replies stores
 * the highest reply seen on its first page, unless the page answers a refused press, which changes nothing.
 *
 * $state: 'note' Barnaby's line for the top, 'said' what a follow did (the words, Unfollow's fields, the name), 'answer'
 * and 'line' a new reply and its line, 'refused' the box a refusal left full.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 * @param array<string, mixed> $state
 */
function criersboard_board(string $tab, int $page, array $settings, array $state = array(), int $players = 1): void {
	global $session;
	require_once 'lib/what_happened.php';
	require_once 'lib/commentary.php';
	require_once 'lib/player_row.php';
	$uid = (int)$session['user']['acctid'];
	$canpost = criersboard_may_post($session['user'], $settings['postlevel']);
	$refused = $state['refused'] ?? null;
	$said = $state['said'] ?? null;
	if ($tab === 'following') {
		$list = criersboard_followed_notices($uid, $page);
	} elseif ($tab === 'replies') {
		// Read before the list, and stored before the tabs count it: a reply that comes in between is still new next time.
		$highest = criersboard_newest_reply($uid);
		$list = criersboard_replied_notices($uid, $page);
		if ($list['page'] === 1 && $refused === null) criersboard_seen($highest);
	} elseif ($tab === 'yours') {
		$list = criersboard_notices($uid, $page, CRIERSBOARD_PAGE, true);
	} else {
		$list = criersboard_notices(null, $page, CRIERSBOARD_PAGE);
	}
	criersboard_board_links();
	rawoutput("<span class='rz-board-mark' hidden></span>");
	if (($state['note'] ?? '') !== '') resurrection_done_note((string)$state['note']);
	if ($said !== null && $tab !== 'following') criersboard_private(static function () use ($said): void { criersboard_follow_line($said[0], $said[1], $said[2]); });
	criersboard_post_box($tab, $list['page'], $canpost, $settings['postlevel'], $refused);
	criersboard_tabs($tab);
	if ($tab === 'following') {
		criersboard_following($list, $canpost, $state, $players);
	} elseif ($list['rows'] === array()) {
		if ($tab === 'replies') criersboard_empty(translate_inline("Nobody has replied to your notices yet."));
		elseif ($tab === 'yours') criersboard_empty(translate_inline("You have not pinned a notice."));
		else output("`&\"Quiet day,\"`7 Barnaby says, and sounds a little disappointed.`0`n");
	} else {
		criersboard_list($list['rows'], $tab, $list['page'], $canpost, $state);
		criersboard_pager($list, static fn (int $n): string => criersboard_tab_url($tab, $n),
			array('everyone'=>"Recent notices, pages", 'replies'=>"Replies to your notices, pages", 'yours'=>"Your notices, pages")[$tab]);
	}
	if ($tab === 'everyone') criersboard_story();
	criersboard_foot();
}

/** The address of a page of the Following page: the notices' page and the players' page. */
function criersboard_following_url(int $page, int $players): string {
	return "runmodule.php?module=criersboard&op=following" . ($page > 1 ? "&page=" . $page : "") . ($players > 1 ? "&players=" . $players : "");
}

/**
 * The Following tab (maintenance task 40): the notices of the players the signed-in player follows, newest first, 25 to a
 * page, then Players You Follow, by name, 25 to a page, each linked to the bio with Unfollow. It reads the signed-in
 * player's own rows and takes no player id. All of it is private (criersboard_private()).
 *
 * @param array{total:int,page:int,pages:int,rows:list<array<string, mixed>>} $notices
 * @param array<string, mixed> $state
 */
function criersboard_following(array $notices, bool $canpost, array $state, int $players): void {
	criersboard_private(static function () use ($notices, $canpost, $state, $players): void {
		global $session;
		$uid = (int)$session['user']['acctid'];
		$_SESSION['criersboard_bios'] = array();
		if (isset($state['said'])) criersboard_follow_line($state['said'][0], $state['said'][1], $state['said'][2]);
		$followed = criersboard_followed_players($uid, $players);
		if ($followed['rows'] === array()) {
			output("`&\"Nobody you're listening for yet,\"`7 Barnaby says. `&\"Find a name you like on the board and follow it. I'll do the shouting.\"`0");
			output_notl("`n");
			return;
		}
		if ($notices['rows'] === array()) {
			output("`&\"Quiet day,\"`7 Barnaby says, and sounds a little disappointed.`0`n");
		} else {
			criersboard_list($notices['rows'], 'following', $notices['page'], $canpost, $state);
			criersboard_pager($notices, static fn (int $n): string => criersboard_following_url($n, $followed['page']), "Notices of the players you follow, pages");
		}
		criersboard_heading("Players You Follow");
		$rows = array();
		foreach ($followed['rows'] as $row) {
			$name = (string)$row['name'];
			$rows[] = resurrection_player_row(array('acctid'=>$row['acctid'], 'name'=>$name, 'race'=>$row['race'], 'line'=>array(),
				'link'=>criersboard_bio_link((int)$row['acctid']),
				'do'=>criersboard_button("runmodule.php?module=criersboard&op=unfollow", 'criersboard-unfollow', array('id'=>(int)$row['acctid'], 'from'=>'following'),
					translate_inline("Unfollow"), translate_inline("Unfollow") . ' ' . full_sanitize($name))));
		}
		rawoutput(resurrection_player_rows($rows));
		criersboard_pager($followed, static fn (int $n): string => criersboard_following_url($notices['page'], $n), "Players you follow, pages");
	});
}

/**
 * Players You Blocked (maintenance task 41): the signed-in player's own list, by name, 25 to a page, each a row with
 * Unblock and no link. It takes no player id, and all of it is private (criersboard_private()).
 */
function criersboard_blocked(string $said, int $page): void {
	global $session;
	require_once 'lib/player_row.php';
	$uid = (int)$session['user']['acctid'];
	rawoutput("<span class='rz-board-mark' hidden></span>");
	criersboard_private(static function () use ($uid, $said, $page): void {
		criersboard_follow_links();
		if ($said !== '') criersboard_said($said);
		$list = criersboard_blocked_players($uid, $page);
		if ($list['rows'] === array()) {
			criersboard_empty(translate_inline("You have not blocked anyone."));
			return;
		}
		$rows = array();
		foreach ($list['rows'] as $row) {
			$rows[] = resurrection_player_row(array('acctid'=>$row['acctid'], 'name'=>(string)$row['name'], 'race'=>$row['race'], 'line'=>array(),
				'do'=>criersboard_block_button((int)$row['acctid'], (string)$row['name'], true)));
		}
		rawoutput(resurrection_player_rows($rows));
		criersboard_pager($list, static fn (int $n): string => "runmodule.php?module=criersboard&op=blocked" . ($n > 1 ? "&page=" . $n : ""), "Blocked players, pages");
	});
	criersboard_credit();
}

/**
 * The page Report opens (maintenance task 41): the notice or reply and who wrote it, a box for a reason, Report It and
 * Never mind. Nothing is reported yet. All of it is private (criersboard_private()): opened from the Following page, it
 * shows a followed player's line. It says nowhere which page the player came from. A refused reason is back in its box,
 * with why under it.
 *
 * @param array<string, mixed> $row criersboard_reportable()'s
 */
function criersboard_ask(array $row, string $typed = '', string $why = ''): void {
	criersboard_private(static function () use ($row, $typed, $why): void {
		global $session;
		$url = "runmodule.php?module=criersboard&op=report";
		$text = static fn (string $words): string => criersboard_escape(translate_inline($words));
		addnav("", $url);
		addnav("", CRIERSBOARD_ADDRESS);
		$item = resurrection_comment_row($row, false, false, '');
		$name = full_sanitize((string)$row['name']);
		output_notl("`0");
		rawoutput("<blockquote class='rz-reported'><div class='rz-reported-name'>" . ($item['name'] ?? '') . "</div><div class='rz-reported-words'>" . ($item['words'] ?? '') . "</div></blockquote>"
			. "<form action='" . criersboard_escape($url . '#' . CRIERSBOARD_ANSWER) . "' method='POST' class='rz-paperform rz-report'>"
			. resurrection_action_fields('criersboard-report', (string)$session['user']['acctid'])
			. criersboard_hidden(array('id'=>(int)$row['noticeid'], 'send'=>1))
			. "<div class='rz-field'><label for='criersboard-reason'>" . $text("What is wrong with it?") . "</label>"
			. "<input type='text' id='criersboard-reason' name='reason' maxlength='" . CRIERSBOARD_REPORT_REASON . "' autocomplete='off' value='" . criersboard_escape($typed) . "'"
			. ($why === '' ? '' : " aria-invalid='true'") . " aria-describedby='" . ($why === '' ? '' : CRIERSBOARD_ANSWER . ' ') . "criersboard-reason-help'>"
			. ($why === '' ? '' : "<p class='rz-bet-why' id='" . CRIERSBOARD_ANSWER . "'>" . criersboard_escape($why) . "</p>")
			. "<p class='rz-help' id='criersboard-reason-help'>" . criersboard_escape(sprintf_translate("You can leave this empty. %s letters at most.", CRIERSBOARD_REPORT_REASON)) . "</p></div>"
			. "<p class='rz-hint'>" . $text("Staff read every report, and see who sent it. The player is not told, and the line stays on the board until staff decide.") . "</p>"
			. "<div class='rz-daybar'><button type='submit' class='" . resurrection_button_class(true) . " rz-button-big'" . resurrection_button_once() . " aria-label='"
			. criersboard_escape(sprintf_translate((int)$row['parent'] === 0 ? "Report It: the notice by %s" : "Report It: the reply by %s", $name)) . "'>" . $text("Report It") . "</button>"
			. "<a class='rz-quietlink' href='" . criersboard_escape(CRIERSBOARD_ADDRESS) . "'>" . $text("Never mind") . "</a></div></form>");
	});
}

/**
 * What goes with a notice that is taken down: its replies by others and by the player, the ones the player sees under it, by
 * the list's own rule (criersboard_replies(); maintenance task 89). A reply has none.
 */
function criersboard_going(array $row): string {
	global $session;
	if ((int)$row['parent'] !== 0) return '';
	$uid = (int)$session['user']['acctid'];
	$count = db_query('SELECT COALESCE(SUM(n.author<>?),0) AS others, COALESCE(SUM(n.author=?),0) AS own FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
		. ' WHERE n.parent=? AND ((' . CRIERSBOARD_SHOWN . ') OR (n.removed<>0 AND n.author=?))', true,
		array($uid, $uid, $uid, $uid, (int)$row['noticeid'], $uid))[0];
	$others = (int)$count['others'];
	$own = (int)$count['own'];
	$theirs = $others === 1 ? translate_inline("1 reply by others") : sprintf_translate("%s replies by others", $others);
	$yours = $own === 1 ? translate_inline("1 reply of yours") : sprintf_translate("%s replies of yours", $own);
	if ($others > 0 && $own > 0) return sprintf_translate("%s and %s go with it.", $theirs, $yours);
	if ($others > 0) return $others === 1 ? translate_inline("1 reply by others goes with it.") : sprintf_translate("%s replies by others go with it.", $others);
	if ($own > 0) return $own === 1 ? translate_inline("1 reply of yours goes with it.") : sprintf_translate("%s replies of yours go with it.", $own);
	return '';
}

/**
 * The question before a notice or reply is taken down (resurrection_staff_question()): its words and what goes with it. A
 * staff-removed one shows the line its author sees, not its words. $fields say where the press was.
 *
 * @param array<string, mixed> $row noticeid, author, parent, notice, removed
 * @param array<string, int|string> $fields
 */
function criersboard_takedown_question(array $row, array $fields, string $back): void {
	global $session;
	require_once 'lib/admin_table.php';
	$notice = (int)$row['parent'] === 0;
	$words = (int)$row['removed'] !== 0 ? translate_inline($notice ? "This notice was removed by staff." : "This reply was removed by staff.") : criersboard_words((string)$row['notice']);
	$going = criersboard_going($row);
	resurrection_staff_question(CRIERSBOARD_ADDRESS . '&op=delete', "The Crier's Board", translate_inline($notice ? "Take Down Your Notice?" : "Take Down Your Reply?"),
		$words, $going === '' ? array() : array($going), translate_inline("Take It Down"), $back,
		array('criersboard-takedown', (int)$session['user']['acctid'] . ':' . (int)$row['noticeid']), array_map('strval', $fields));
}

/**
 * A player for the bio page's foot and the player's page: one who is there, and, unless $hidden asks for them too, whom
 * the signed-in player sees on the board: not locked, and in no block with them either way.
 */
function criersboard_author(int $acctid, bool $hidden = false): ?array {
	global $session;
	if ($acctid < 1) return null;
	$rows = db_query('SELECT acctid,name,locked FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, array($acctid));
	if (count($rows) !== 1) return null;
	return $hidden || ((int)$rows[0]['locked'] === 0 && !criersboard_between((int)$session['user']['acctid'], $acctid)) ? $rows[0] : null;
}

/**
 * The signed-in player's Follow or Unfollow, and Block (maintenance task 41), for a player on that player's own pages,
 * with what the last follow did: private (criersboard_private()). None on the player's own page. For a player they block,
 * only Unblock; for a locked one, only Unfollow; for one who blocks them, nothing, as for a locked one they do not follow.
 *
 * @param array<string, mixed> $author criersboard_author()'s
 */
function criersboard_follow_part(array $author, string $said = ''): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	$id = (int)$author['acctid'];
	if ($id === $uid) return;
	$follows = criersboard_follows($uid, $id);
	$blocks = criersboard_blocks($uid, $id);
	$hidden = (int)$author['locked'] !== 0 || criersboard_between($uid, $id);
	criersboard_private(static function () use ($id, $author, $follows, $blocks, $hidden, $said): void {
		// With nothing to offer too, the kept page and the allowed links are as they are for every other player.
		criersboard_follow_links();
		$name = (string)$author['name'];
		$buttons = array();
		if ($blocks) $buttons[] = criersboard_block_button($id, $name, true, false);
		elseif (!$hidden || $follows) $buttons[] = criersboard_follow_button($id, $name, $follows, false);
		if (!$hidden) $buttons[] = criersboard_block_button($id, $name, false, false);
		if ($buttons === array()) return;
		if ($said !== '') criersboard_said($said);
		rawoutput("<div>" . implode(' ', $buttons) . "</div>");
	});
}

/**
 * The bio page's buttons (the bioactions hook, maintenance task 57), or with $foot whether they still have to stand at its
 * foot: on a game whose board was installed before it had that hook, until it is reinstalled in Modules.
 */
function criersboard_bio_actions(int $acctid, bool $foot = false): void {
	static $shown = array();
	if ($foot && isset($shown[$acctid])) {
		unset($shown[$acctid]);
		return;
	}
	if (!$foot) $shown[$acctid] = true;
	$author = criersboard_author($acctid, true);
	if ($author !== null) criersboard_follow_part($author);
}

/**
 * The bio page's foot (the bioend hook), on every bio page since maintenance task 40: the two counts, then the player's 10
 * newest notices with their replies, without Reply or Follow, and the way to all of them. Follow or Unfollow, and Block,
 * stand among the page's buttons (criersboard_bio_actions()). For a player in a block with this one, either way, it is what
 * it is for a locked one: the heading and the two counts (maintenance task 41). The names in the list lead to a bio whose
 * way back is the warrior list, as from here before, and their addresses do not carry how this bio was opened.
 */
function criersboard_bio(int $acctid, string $name): void {
	$author = criersboard_author($acctid, true);
	if ($author === null) return;
	$counts = criersboard_counts($acctid);
	$list = criersboard_notices($acctid, 1, CRIERSBOARD_BIO);
	criersboard_heading("Notices on the Crier's Board");
	rawoutput("<p>" . criersboard_escape(sprintf_translate("Following %s, Followers %s", $counts['following'], $counts['followers'])) . "</p>");
	criersboard_bio_actions($acctid, true);
	if ($list['rows'] === array()) return;
	criersboard_list($list['rows'], 'bio', 1, false, array(), "bio.php?char=" . $acctid);
	$url = "runmodule.php?module=criersboard&op=notices&id=" . $acctid;
	addnav("", $url);
	rawoutput("<p><a class='button' href='" . criersboard_escape($url) . "'>"
		. criersboard_escape(sprintf_translate("All of %s's notices (%s)", full_sanitize($name), $list['total'])) . "</a></p>");
}

/**
 * The page of the module a change comes back to, from the form's hidden field: one of the module's own tab names, never
 * an address; anything else is '', the page the change comes back to by default.
 */
function criersboard_from(): string {
	$from = $_POST['from'] ?? '';
	return is_string($from) && isset(CRIERSBOARD_TABS[$from]) ? $from : '';
}

/** A refused request in the game's frame, with the way back to the board; what the player typed kept, read-only. */
function criersboard_refuse(int $status, string $message, array $kept = array(), ?string $story = null): never {
	resurrection_refuse_page($status, $message, "The Crier's Board", $story === null ? $message : resurrection_translator_together(array($story, $message), "`n`n`\$"),
		array("Return to the board", "runmodule.php?module=criersboard"), $kept);
}

/** A whole number of at least 1 from the request, or a refusal (400) that changes nothing. */
function criersboard_number(array $source, string $key, int $default, array $kept = array()): int {
	try {
		$value = \Resurrection\Http\Input::integer($source, $key, $default, 1);
		if ($value > 2147483647) throw new InvalidArgumentException('Out of range.');
		return $value;
	} catch (InvalidArgumentException $error) {
		criersboard_refuse(400, "That request cannot be read. Nothing was changed.", $kept);
	}
}

// ---------------------------------------------------------------------------------------------------------------------
// Where a press comes back to, and what each press answers with.
// ---------------------------------------------------------------------------------------------------------------------

/** A notice pinned later than another: its date, its date again and its number bound. */
const CRIERSBOARD_LATER = ' AND (n.postdate>? OR (n.postdate=? AND n.noticeid>?))';

/** The page of Everyone, Replies or Yours that the notice $noticeid stands on for the signed-in player; null where it does not stand on it. */
function criersboard_notice_page(string $tab, int $noticeid): ?int {
	global $session;
	$uid = (int)$session['user']['acctid'];
	$rows = db_query('SELECT author,postdate,removed FROM ' . db_prefix('criersboard') . ' WHERE noticeid=? AND parent=0', true, array($noticeid));
	if (count($rows) !== 1) return null;
	$mine = (int)$rows[0]['author'] === $uid;
	if ($tab === 'yours' ? !$mine : criersboard_item($noticeid) === null) return null;
	$later = array((string)$rows[0]['postdate'], (string)$rows[0]['postdate'], $noticeid);
	if ($tab === 'yours') {
		$before = db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS n WHERE n.parent=0 AND n.author=?' . CRIERSBOARD_LATER, true, array_merge(array($uid), $later));
	} elseif ($tab === 'replies') {
		if (!$mine) return null;
		$newest = db_query('SELECT MAX(n.noticeid) AS n FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND n.parent=? AND n.author<>?', true, array($uid, $uid, $noticeid, $uid))[0]['n'];
		if ($newest === null) return null;
		$before = db_query('SELECT COUNT(*) AS n FROM (SELECT n.parent, MAX(n.noticeid) AS newest FROM ' . db_prefix('criersboard') . ' AS o JOIN ' . db_prefix('criersboard') . ' AS n ON n.parent=o.noticeid JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND o.removed=0 AND o.author=? AND o.parent=0 AND n.author<>? GROUP BY n.parent) AS l WHERE l.newest>?', true, array($uid, $uid, $uid, $uid, (int)$newest));
	} else {
		$before = db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKED . db_prefix('criersboard_blocks') . CRIERSBOARD_BLOCKER
			. ' WHERE ' . CRIERSBOARD_SHOWN . ' AND n.parent=0' . CRIERSBOARD_LATER, true, array_merge(array($uid, $uid), $later));
	}
	return intdiv((int)$before[0]['n'], CRIERSBOARD_PAGE) + 1;
}

/**
 * Where a reply comes back to: Everyone, at the page its notice stands on now; Replies or Yours for one made there, while its
 * notice stands there too.
 *
 * @return array{0: string, 1: int}
 */
function criersboard_place(string $tab, int $noticeid): array {
	$page = $tab === 'replies' || $tab === 'yours' ? criersboard_notice_page($tab, $noticeid) : null;
	return $page === null ? array('everyone', criersboard_notice_page('everyone', $noticeid) ?? 1) : array($tab, $page);
}

/** The way out of the board: the village, by Barnaby's leaving line (the Shades for the dead). */
function criersboard_village_way(): void {
	global $session;
	require_once 'lib/villagenav.php';
	if (empty($session['user']['alive'])) villagenav();
	else addnav(array("V?Return to %s", $session['user']['location']), "runmodule.php?module=criersboard&op=leave");
}

/** A tab of the board in the game's frame. */
function criersboard_show(string $tab, int $page, array $settings, array $state = array(), int $players = 1): void {
	page_header("The Crier's Board");
	criersboard_village_way();
	criersboard_board($tab, $page, $settings, $state, $players);
	page_footer();
}

/** Players You Blocked in the game's frame, the board beside its title. */
function criersboard_show_blocked(string $said, int $page): void {
	page_header("Players You Blocked");
	resurrection_way_out(CRIERSBOARD_ADDRESS, "The Board");
	resurrection_page_without_picture();
	criersboard_blocked($said, $page);
	page_footer();
}

/** All of one player's notices, their page beside the title, with Follow and Block (private) and Report. */
function criersboard_show_notices(int $id, int $page, string $said = ''): void {
	global $session;
	$author = $id === 0 ? null : criersboard_author($id);
	if ($author === null) criersboard_refuse(404, "There is no such player on the board.");
	$list = criersboard_notices($id, $page, CRIERSBOARD_PAGE);
	page_header("Notices Pinned by %s", full_sanitize((string)$author['name']));
	resurrection_way_out("bio.php?char=" . $id, $id === (int)$session['user']['acctid'] ? "Your Page" : "Their Page");
	rawoutput("<span class='rz-board-mark' hidden></span>");
	criersboard_follow_part($author, $said);
	if ($list['rows'] === array()) {
		criersboard_empty(translate_inline("No notices are pinned in this name."));
	} else {
		criersboard_list($list['rows'], 'notices');
		criersboard_pager($list, static fn (int $n): string => "runmodule.php?module=criersboard&op=notices&id=" . $id . ($n > 1 ? "&page=" . $n : ""), "Notice pages");
	}
	criersboard_credit();
	page_footer();
}

/** The page that asks before a report, with the reason as typed and why it was refused, the board beside its title. */
function criersboard_show_report(array $row, array $settings, string $typed = '', string $why = ''): void {
	page_header((int)$row['parent'] === 0 ? "Report a Notice" : "Report a Reply");
	resurrection_way_out(CRIERSBOARD_ADDRESS, "The Board");
	resurrection_page_without_picture();
	criersboard_ask($row, $typed, $why);
	page_footer();
}

/**
 * Post or a reply. A line break typed becomes a space before anything is counted. Pinned: Everyone with Barnaby's line, or
 * the notice's page, opened at the new reply (criersboard_place()). Refused for what was typed, or by the limit (429,
 * Retry-After): that page, at the refusal's status, with what was typed still in its box and why under it. Where that box
 * cannot stand any more, the small page with what was typed to copy. Every other refusal is that page too.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_press_pin(string $op, array $settings): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	resurrection_consume_action('criersboard-' . $op, (string)$uid);
	$what = $op == "post" ? "notice" : "reply";
	$raw = $_POST['text'] ?? '';
	$raw = is_string($raw) ? $raw : '';
	$kept = array(array($op == "post" ? "Your notice, not pinned:" : "Your reply, not pinned:", $raw));
	$parent = $op == "post" ? 0 : criersboard_number($_POST, 'notice', 0, $kept);
	if ($op == "reply" && $parent === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.", $kept);
	$from = criersboard_from() ?: 'everyone';
	$page = criersboard_number($_POST, 'page', 1, $kept);
	$status = 0;
	$message = '';
	$story = null;
	$result = array();
	try {
		$result = criersboard_pin($parent, criersboard_clean($what, str_replace(array("\r\n", "\r", "\n"), ' ', $raw)));
	} catch (DomainException $error) {
		if ($error->getCode() === 400) {
			$status = 400;
			$message = $error->getMessage();
		} elseif (in_array($error->getCode(), array(403, 404, 409), true)) {
			criersboard_refuse($error->getCode(), $error->getMessage(), $kept);
		} else {
			criersboard_refuse(409, "Your $what was not pinned. Nothing was changed.", $kept);
		}
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		criersboard_refuse(500, "Your $what was not pinned. Nothing was changed.", $kept);
	}
	if (($result['result'] ?? '') === 'limited') {
		require_once 'lib/abuse_limits.php';
		resurrection_limit_retry_after($result['wait']);
		$status = 429;
		$message = criersboard_limited_message($what, $result['wait'], $settings);
		$story = "`&\"Breathe, friend,\"`7 Barnaby says. `&\"Even I don't cry that fast.\"`0";
	}
	if ($status !== 0) {
		// Whether the box can still stand on the page: the player may pin, and the notice is there and has room.
		$stands = criersboard_may_post($session['user'], $settings['postlevel']);
		if ($stands && $parent !== 0) {
			$notice = criersboard_item($parent);
			$stands = $notice !== null && (int)$notice['parent'] === 0 && (criersboard_reply_counts(array($parent))[$parent] ?? 0) < CRIERSBOARD_REPLIES;
		}
		if (!$stands) criersboard_refuse($status, $message, $kept, $story);
		if ($parent !== 0) list($from, $page) = criersboard_place($from, $parent);
		http_response_code($status);
		header('Cache-Control: no-store');
		// Signing in again leads to the page, not to the press.
		$session['user']['restorepage'] = criersboard_tab_url($from, $page);
		$why = "<div class='rz-boardwhy' id='" . CRIERSBOARD_ANSWER . "'>"
			. ($story === null ? '' : "<p class='rz-boardsay'>" . resurrection_appoencode_closed((string)translate($story)) . "</p>")
			// The limit's line is translated already, with its numbers in it, and shown as it is.
			. "<p class='rz-bet-why'>" . criersboard_escape(resurrection_translator_message($message)) . "</p></div>";
		criersboard_show($from, $page, $settings, array('refused'=>array('box'=>$parent, 'text'=>$raw, 'why'=>$why)));
		return;
	}
	if ($parent === 0) {
		criersboard_show('everyone', 1, $settings, array('note'=>translate_inline("`7Barnaby reads your notice twice, nods, and hammers it to the board with more force than it needs.`0")));
		return;
	}
	list($from, $page) = criersboard_place($from, $parent);
	criersboard_show($from, $page, $settings, array('answer'=>(int)$result['id'], 'line'=>translate_inline("`7Barnaby pins your note beneath the other, at a respectful angle.`0")));
}

/**
 * Take Down: the first press asks on a page from the server and changes nothing; its answer, with a one-use token bound to
 * the row, takes it down and says so where the press was, on Everyone, Replies or Yours.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_press_delete(array $settings): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	resurrection_require_post();
	$id = criersboard_number($_POST, 'id', 0);
	if ($id === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.");
	$from = criersboard_from();
	$tab = $from === 'replies' || $from === 'yours' ? $from : 'everyone';
	$page = criersboard_number($_POST, 'page', 1);
	$back = criersboard_tab_url($tab, $page);
	require_once 'lib/admin_table.php';
	if (!array_key_exists('confirmed', $_POST)) {
		$rows = db_query('SELECT noticeid,author,parent,notice,removed FROM ' . db_prefix('criersboard') . ' WHERE noticeid=?', true, array($id));
		if (count($rows) !== 1) criersboard_refuse(404, "That was not deleted: it is not on the board. Nothing was changed.");
		if ((int)$rows[0]['author'] !== $uid) criersboard_refuse(403, "That was not deleted: it is not yours. Nothing was changed.");
		page_header("The Crier's Board");
		resurrection_way_out($back, "The Board");
		resurrection_page_without_picture();
		criersboard_takedown_question($rows[0], array('id'=>$id) + ($tab === 'everyone' ? array() : array('from'=>$tab)) + ($page > 1 ? array('page'=>$page) : array()), $back);
		return;
	}
	// The answer: "1" goes on; anything else is refused there.
	resurrection_staff_question(CRIERSBOARD_ADDRESS . '&op=delete', "The Crier's Board", '', '', array(), '', $back);
	resurrection_consume_action('criersboard-takedown', $uid . ':' . $id);
	try {
		criersboard_delete($id);
	} catch (DomainException $error) {
		if (in_array($error->getCode(), array(403, 404), true)) criersboard_refuse($error->getCode(), $error->getMessage());
		criersboard_refuse(409, "That was not deleted. Nothing was changed.");
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		criersboard_refuse(500, "That was not deleted. Nothing was changed.");
	}
	criersboard_show($tab, $page, $settings, array('note'=>translate_inline("`7Barnaby pulls your notice down and pockets the nail.`0")));
}

/**
 * Follow or Unfollow. From the board's Follow or its line, the tab and page it was on, with what happened in a private
 * line over it, and Unfollow beside "You already follow". From Following, Following; from a player's page or notices,
 * their notices, or Following for a locked player, who has none.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_press_follow(string $op, array $settings): void {
	global $session;
	resurrection_consume_action('criersboard-' . $op, (string)(int)$session['user']['acctid']);
	$id = criersboard_number($_POST, 'id', 0);
	if ($id === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.");
	$from = criersboard_from();
	$page = criersboard_number($_POST, 'page', 1);
	try {
		$other = criersboard_follow($id, $op == "follow");
	} catch (DomainException $error) {
		if (in_array($error->getCode(), array(404, 409), true)) criersboard_refuse($error->getCode(), $error->getMessage());
		criersboard_refuse(409, "That was not done. Nothing was changed.");
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		criersboard_refuse(500, "That was not done. Nothing was changed.");
	}
	$name = full_sanitize($other['name']);
	$board = $from === 'everyone' || $from === 'replies';
	$already = $board && $op == "follow" && $other['already'];
	$said = sprintf_translate($already ? "You already follow %s." : ($op == "follow" ? "You now follow %s." : "You no longer follow %s."), $name);
	if ($board) {
		$unfollow = $already ? array('id'=>$id, 'from'=>$from) + ($page > 1 ? array('page'=>$page) : array()) : array();
		criersboard_show($from, $page, $settings, array('said'=>array($said, $unfollow, $name)));
	} elseif ($from === 'following' || $other['locked']) {
		criersboard_show('following', 1, $settings, array('said'=>array($said, array(), $name)));
	} else {
		criersboard_show_notices($id, 1, $said);
	}
}

/** Block or Unblock: Players You Blocked, saying what happened. */
function criersboard_press_block(string $op): void {
	global $session;
	resurrection_consume_action('criersboard-' . $op, (string)(int)$session['user']['acctid']);
	$id = criersboard_number($_POST, 'id', 0);
	if ($id === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.");
	try {
		$name = criersboard_block($id, $op == "block");
	} catch (DomainException $error) {
		if (in_array($error->getCode(), array(404, 409), true)) criersboard_refuse($error->getCode(), $error->getMessage());
		criersboard_refuse(409, "That was not done. Nothing was changed.");
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		criersboard_refuse(500, "That was not done. Nothing was changed.");
	}
	criersboard_show_blocked(sprintf_translate($op == "block" ? "You blocked %s. Neither of you sees the other's notices or replies." : "You unblocked %s.", full_sanitize($name)), 1);
}

/**
 * Report: the button's POST changes nothing and opens the page that asks; Report It is the second, with send and a one-use
 * token. Neither carries the page the player was on: it would tell whom they follow, in the kept page. A refused reason is
 * back on the page that asks; sent, Everyone says so.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_press_report(array $settings): void {
	global $session;
	$send = isset($_POST['send']);
	if ($send) resurrection_consume_action('criersboard-report', (string)(int)$session['user']['acctid']);
	else resurrection_require_post();
	$raw = $_POST['reason'] ?? '';
	$raw = $send && is_string($raw) ? $raw : '';
	$kept = $raw === '' ? array() : array(array("Your reason, not sent:", $raw));
	$id = criersboard_number($_POST, 'id', 0, $kept);
	if ($id === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.", $kept);
	$asked = array();
	$why = '';
	try {
		if ($send) criersboard_report($id, criersboard_reason($raw, CRIERSBOARD_REPORT_REASON, false, "Your report was not sent"));
		else $asked = criersboard_reportable($id);
	} catch (DomainException $error) {
		if ($send && $error->getCode() === 400) {
			$why = $error->getMessage();
			try {
				$asked = criersboard_reportable($id);
			} catch (DomainException) {
				criersboard_refuse(400, $why, $kept);
			}
		} else {
			if (in_array($error->getCode(), array(404, 409), true)) criersboard_refuse($error->getCode(), $error->getMessage(), $kept);
			criersboard_refuse(409, "Your report was not sent. Nothing was changed.", $kept);
		}
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		criersboard_refuse(500, "Your report was not sent. Nothing was changed.", $kept);
	}
	if ($why !== '') {
		http_response_code(400);
		header('Cache-Control: no-store');
		$session['user']['restorepage'] = CRIERSBOARD_ADDRESS;
		criersboard_show_report($asked, $settings, $raw, (string)translate_inline($why));
		return;
	}
	if (!$send) {
		criersboard_show_report($asked, $settings);
		return;
	}
	criersboard_show('everyone', 1, $settings, array('note'=>translate_inline("Reported. Staff will look at it.")));
}

// ---------------------------------------------------------------------------------------------------------------------
// The staff's page and its record (maintenance task 41), offered to moderation's pages by the moderatepages hook. Since
// maintenance task 76 (approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The board's reports") both are the staff's rows.
// ---------------------------------------------------------------------------------------------------------------------

/** How many notices and replies on the board now have an open report: the staff navigation's and Staff home's count. */
function criersboard_open_items(): int {
	return (int)db_query('SELECT COUNT(DISTINCT r.item) AS n FROM ' . db_prefix('criersboard_reports') . ' AS r JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.item JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent'
		. ' WHERE r.closed=0 AND ' . CRIERSBOARD_STANDING)[0]['n'];
}

/**
 * The reported notices and replies on the board now, 25 to a page: the most open reports first, then the oldest report.
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_reported_items(int $page): array {
	return criersboard_page(
		'SELECT COUNT(DISTINCT r.item) AS n FROM ' . db_prefix('criersboard_reports') . ' AS r JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.item JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent'
			. ' WHERE r.closed=0 AND ' . CRIERSBOARD_STANDING,
		'SELECT n.noticeid,n.author,n.parent,n.notice,n.postdate,a.name,a.race,l.reports FROM (SELECT item, COUNT(*) AS reports, MIN(reportdate) AS oldest FROM ' . db_prefix('criersboard_reports') . ' WHERE closed=0 GROUP BY item) AS l JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=l.item JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent'
			. ' WHERE ' . CRIERSBOARD_STANDING . ' ORDER BY l.reports DESC, l.oldest, n.noticeid LIMIT ? OFFSET ?',
		array(), $page);
}

/**
 * The open reports on the items $items: [item => its reporters, the oldest report first], each a name (null when the
 * account is gone) and a reason.
 *
 * @param list<int> $items
 * @return array<int, list<array{name: string|null, reason: string}>>
 */
function criersboard_reporters(array $items): array {
	$reporters = array();
	if ($items === array()) return $reporters;
	$rows = db_query('SELECT r.item,r.reason,a.name FROM ' . db_prefix('criersboard_reports') . ' AS r LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=r.reporter WHERE r.closed=0 AND FIND_IN_SET(r.item,?)>0 ORDER BY r.reportdate, r.reporter', true, array(implode(',', $items)));
	foreach ($rows as $row) $reporters[(int)$row['item']][] = array('name'=>$row['name'] === null ? null : (string)$row['name'], 'reason'=>(string)$row['reason']);
	return $reporters;
}

/**
 * Every notice and reply on the board now, newest first, 25 to a page.
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_recent_items(int $page): array {
	return criersboard_page(
		'SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent WHERE ' . CRIERSBOARD_STANDING,
		'SELECT n.noticeid,n.author,n.parent,n.notice,n.postdate,a.name,a.race FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent WHERE ' . CRIERSBOARD_STANDING . ' ORDER BY n.postdate DESC, n.noticeid DESC LIMIT ? OFFSET ?',
		array(), $page);
}

/**
 * The audit, newest first, 25 to a page. restorable: staff removed it, nobody restored it, and the row and its author's
 * account are still there.
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_audit_rows(int $page): array {
	return criersboard_page(
		'SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_audit'),
		'SELECT u.auditid,u.author,u.parent,u.notice,u.postdate,u.reports,u.moderator,u.reason,u.auditdate,u.restoredby,u.restoredate,a.name,a.race,m.name AS moderatorname,s.name AS restorername,(u.moderator<>0 AND u.restoredby=0 AND a.acctid IS NOT NULL AND n.noticeid IS NOT NULL) AS restorable'
			. ' FROM ' . db_prefix('criersboard_audit') . ' AS u LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=u.author LEFT JOIN ' . db_prefix('accounts') . ' AS m ON m.acctid=u.moderator LEFT JOIN ' . db_prefix('accounts') . ' AS s ON s.acctid=u.restoredby LEFT JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=u.item AND n.removed=u.auditid'
			. ' ORDER BY u.auditid DESC LIMIT ? OFFSET ?',
		array(), $page);
}

/** An account's name on the staff's pages, as plain text, or the words for one that is gone. The staff's parts escape it. */
function criersboard_named(?string $name): string {
	$name = $name === null ? '' : trim((string)full_sanitize($name));
	return $name === '' ? (string)translate_inline("a deleted character") : $name;
}

/** What was written, as text: the letters the board shows (resurrection_comment_row()), without their colours. */
function criersboard_words(string $text): string {
	return trim(html_entity_decode(strip_tags(resurrection_comment_markup(comment_sanitize($text))), ENT_QUOTES, 'UTF-8'));
}

/** What was written, for the staff's rows: the words as the board shows them, in quotes. */
function criersboard_quoted(string $text): string {
	return '"' . criersboard_words($text) . '"';
}

/** How long ago a stored date was, in one number, for the staff's rows: "just now", "20 minutes ago", "1 day ago". */
function criersboard_since(string $date, int $now): string {
	$seconds = $now - (int)strtotime($date);
	foreach (array(array(86400, "1 day ago", "%s days ago"), array(3600, "1 hour ago", "%s hours ago"), array(60, "1 minute ago", "%s minutes ago")) as list($length, $one, $many)) {
		$count = intdiv($seconds, $length);
		if ($count > 0) return $count === 1 ? (string)translate_inline($one) : (string)sprintf_translate($many, number_format($count));
	}
	return (string)translate_inline("just now");
}

/**
 * The portraits of the authors of the staff's rows, with one query (resurrection_account_portraits()); an author whose account
 * is gone (a row with no name) has none.
 *
 * @param list<array<string, mixed>> $rows
 * @return array<int, string>
 */
function criersboard_pictures(array $rows): array {
	require_once 'lib/account_list.php';
	require_once 'lib/mail_view.php';
	$authors = array();
	foreach ($rows as $row) if ($row['name'] !== null) $authors[(int)$row['author']] = array('acctid'=>(int)$row['author'], 'race'=>(string)$row['race']);
	return resurrection_account_portraits(array_values($authors));
}

/** An address of the staff's page, with the page of each of its two lists, or of the record. */
function criersboard_staff_url(bool $audit, int $reported = 1, int $page = 1): string {
	return CRIERSBOARD_ADDRESS . ($audit ? "&op=staffaudit" : "&op=staff") . ($reported > 1 ? "&reported=" . $reported : "") . ($page > 1 ? "&page=" . $page : "");
}

/** The fields of a staff press: both tokens, $act and $id. */
function criersboard_staff_fields(string $act, int $id): string {
	global $session;
	return resurrection_action_fields('criersboard-' . $act, (string)$session['user']['acctid']) . "<input type='hidden' name='act' value='" . $act . "'><input type='hidden' name='id' value='" . $id . "'>";
}

/** "Take It Down", what its line in the row opens on: the reason, which is needed, and the button that does it. $box is the reason's id. */
function criersboard_staff_takedown(string $url, int $id, string $name, string $box): string {
	addnav("", $url);
	return "<form method='POST' action=\"" . resurrection_admin_text($url) . "\">" . criersboard_staff_fields('remove', $id)
		. "<label for='" . $box . "'>" . resurrection_admin_text((string)translate_inline("Reason")) . "</label><input type='text' id='" . $box . "' name='reason' maxlength='" . CRIERSBOARD_REMOVE_REASON . "' required autocomplete='off'>"
		. "<button type='submit' class='button' aria-label=\"" . resurrection_admin_text(translate_inline("Take It Down") . ': ' . $name) . "\">" . resurrection_admin_text((string)translate_inline("Take It Down")) . "</button></form>";
}

/** A staff member's refused request, in the game's frame, with the way back to the page it was made on. */
function criersboard_staff_refuse(bool $audit, int $status, string $message, array $kept = array()): never {
	resurrection_refuse_page($status, $message, "The Crier's Board", $message,
		$audit ? array("Return to the record", CRIERSBOARD_ADDRESS . "&op=staffaudit") : array("Return to the reports", CRIERSBOARD_ADDRESS . "&op=staff"), $kept);
}

/** The change a staff page's POST asks for (criersboard_moderate()), and what it did, in one line. */
function criersboard_staff_act(bool $audit): string {
	global $session;
	$act = $_POST['act'] ?? '';
	if (!in_array($act, $audit ? array('restore') : array('remove', 'keep'), true)) {
		resurrection_require_post();
		criersboard_staff_refuse($audit, 400, "That request cannot be read. Nothing was changed.");
	}
	resurrection_consume_action('criersboard-' . $act, (string)(int)$session['user']['acctid']);
	$raw = $_POST['reason'] ?? '';
	$raw = $act === 'remove' && is_string($raw) ? $raw : '';
	$kept = $raw === '' ? array() : array(array("Your reason, not used:", $raw));
	try {
		$id = \Resurrection\Http\Input::integer($_POST, 'id', 0, 1);
		if ($id < 1 || $id > 2147483647) throw criersboard_refusal(400, "That request cannot be read. Nothing was changed.");
		criersboard_moderate($act, $id, $act === 'remove' ? criersboard_reason($raw, CRIERSBOARD_REMOVE_REASON, true, "That was not removed") : '');
	} catch (InvalidArgumentException $error) {
		criersboard_staff_refuse($audit, 400, "That request cannot be read. Nothing was changed.", $kept);
	} catch (DomainException $error) {
		if (in_array($error->getCode(), array(400, 403, 409), true)) criersboard_staff_refuse($audit, $error->getCode(), $error->getMessage(), $kept);
		criersboard_staff_refuse($audit, 409, "That was not done. Nothing was changed.", $kept);
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		criersboard_staff_refuse($audit, 500, "That was not done. Nothing was changed.", $kept);
	}
	return translate_inline(array('remove'=>"Taken down. Its author reads that staff removed it, and nobody else sees it.",
		'keep'=>"Kept. Its reports are closed.", 'restore'=>"Put back. It is in its place on the board again.")[$act]);
}

/**
 * The staff's page (op=staff, SU_EDIT_COMMENTS) and its record (op=staffaudit, SU_AUDIT_MODERATION), in the staff shell: the flag
 * checked on every request, then the change a POST asks for, whose answer is the page it was made on, by a 303, with one line
 * on what was done; then the page.
 */
function criersboard_staff(bool $audit): void {
	check_su_access($audit ? SU_AUDIT_MODERATION : SU_EDIT_COMMENTS);
	require_once 'lib/superusernav.php';
	superusernav();
	$number = static function (string $key) use ($audit): int {
		try {
			return min(2147483647, \Resurrection\Http\Input::integer($_GET, $key, 1, 1));
		} catch (InvalidArgumentException $error) {
			criersboard_staff_refuse($audit, 400, "That request cannot be read. Nothing was changed.");
		}
	};
	$page = $number('page');
	$reported = $audit ? 1 : $number('reported');
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		resurrection_done_note_keep(criersboard_staff_act($audit));
		resurrection_done_go(criersboard_staff_url($audit, $reported, $page));
	}
	page_header($audit ? "Crier's Board Record" : "Crier's Board Reports");
	if ($audit) resurrection_staff_way_out('moderate.php?op=audit', (string)translate_inline("Moderation Record"));
	else resurrection_staff_way_out('moderate.php', (string)translate_inline("Moderation"));
	if ($audit) criersboard_staff_audit($page);
	else criersboard_staff_lists($reported, $page);
	page_footer();
}

/** The staff's page: what is reported, then the newest on the board, 25 to a page each. */
function criersboard_staff_lists(int $reported, int $page): void {
	global $session;
	$t = static fn (string $text): string => (string)translate_inline($text);
	$list = criersboard_reported_items($reported);
	$recent = criersboard_recent_items($page);
	$url = criersboard_staff_url(false, $list['page'], $recent['page']);
	$now = time();
	$portraits = criersboard_pictures(array_merge($list['rows'], $recent['rows']));
	$accounts = ((int)$session['user']['superuser'] & SU_EDIT_USERS) !== 0;
	$reporters = criersboard_reporters(array_map(static fn (array $row): int => (int)$row['noticeid'], $list['rows']));
	$row = static function (array $row, bool $open) use ($t, $url, $now, $portraits, $accounts, $reporters): string {
		$id = (int)$row['noticeid'];
		$name = criersboard_named((string)$row['name']);
		$line = array(criersboard_quoted((string)$row['notice']),
			sprintf_translate((int)$row['parent'] === 0 ? "A notice, pinned %s." : "A reply, pinned %s.", criersboard_since((string)$row['postdate'], $now)));
		if ($open) {
			$line[] = (int)$row['reports'] === 1 ? $t("1 report:") : sprintf_translate("%s reports:", number_format((int)$row['reports']));
			foreach ($reporters[$id] ?? array() as $report) $line[] = criersboard_named($report['name']) . ': ' . ($report['reason'] === '' ? $t("no reason given") : '"' . $report['reason'] . '"');
		}
		return resurrection_staff_row(array('picture'=>$portraits[(int)$row['author']] ?? '', 'name'=>$name, 'line'=>$line,
			'opens'=>array($t("Take It Down"), criersboard_staff_takedown($url, $id, $name, 'criersboard-' . ($open ? 'reported-' : 'recent-') . $id)))
			+ ($open ? array('more'=>array_merge(array(resurrection_staff_press($t("Keep It"), $url, criersboard_staff_fields('keep', $id), $name)),
				$accounts ? array(resurrection_staff_button($t("Their Account"), "user.php?op=edit&userid=" . (int)$row['author'], $name)) : array())) : array()));
	};
	// A reason is shown as it was typed, a colour code's mark too, which is written as its entity.
	rawoutput(str_replace('`', '&#96;', resurrection_staff_heading($t("Reported"), null, '', $list['total'] === 0 ? '' : sprintf_translate("%s waiting", number_format($list['total'])))
		. ($list['rows'] === array() ? resurrection_staff_note($t("Nothing on the board is reported.")) : resurrection_staff_rows(array_map(static fn (array $one): string => $row($one, true), $list['rows'])))
		. resurrection_admin_pager($list['page'], $list['pages'], static fn (int $n): string => criersboard_staff_url(false, $n, $recent['page']), $t("Reported, pages"))
		. resurrection_staff_heading($t("Newest on the Board"))
		. ($recent['rows'] === array() ? resurrection_staff_note($t("Nothing is pinned on the board.")) : resurrection_staff_rows(array_map(static fn (array $one): string => $row($one, false), $recent['rows'])))
		. resurrection_admin_pager($recent['page'], $recent['pages'], static fn (int $n): string => criersboard_staff_url(false, $list['page'], $n), $t("Newest on the Board, pages"))
		// Whoever may not open the record can't put anything back (maintenance task 89).
		. (((int)$session['user']['superuser'] & SU_AUDIT_MODERATION) === 0 ? '' : resurrection_staff_note($t("What you take down goes in the moderation record, and you can put it back.")))));
}

/** The record: what staff took down and what its author deleted while it was reported, 25 to a page. */
function criersboard_staff_audit(int $page): void {
	$t = static fn (string $text): string => (string)translate_inline($text);
	$list = criersboard_audit_rows($page);
	$url = criersboard_staff_url(true, 1, $list['page']);
	$now = time();
	$ago = static fn (?string $when): string => criersboard_since((string)$when, $now);
	$portraits = criersboard_pictures($list['rows']);
	$rows = array();
	foreach ($list['rows'] as $row) {
		$name = criersboard_named($row['name']);
		$deleted = (int)$row['moderator'] === 0;
		$what = (int)$row['parent'] === 0 ? $t("A notice.") : $t("A reply.");
		$reports = match ((int)$row['reports']) {
			0 => $t("No reports."),
			1 => $t("1 report."),
			default => sprintf_translate("%s reports.", number_format((int)$row['reports'])),
		};
		$line = array(criersboard_quoted((string)$row['notice']), $what . ' ' . ($deleted ? sprintf_translate("Its author deleted it while it was reported, %s.", $ago($row['auditdate']))
			: sprintf_translate("Taken down by %s, %s.", criersboard_named($row['moderatorname']), $ago($row['auditdate']))) . ' ' . $reports);
		if ((string)$row['reason'] !== '') $line[] = $t("Reason:") . ' ' . $row['reason'];
		$act = array();
		if ((int)$row['restorable'] === 1) $act = array('act'=>resurrection_staff_press($t("Put It Back"), $url, criersboard_staff_fields('restore', (int)$row['auditid']), $name));
		elseif ((int)$row['restoredby'] !== 0) $line[] = sprintf_translate("Put back by %s, %s.", criersboard_named($row['restorername']), $ago($row['restoredate']));
		elseif (!$deleted) $line[] = $t("It is gone: its author deleted it, or the character was deleted.");
		$rows[] = resurrection_staff_row(array('picture'=>$portraits[(int)$row['author']] ?? resurrection_mail_no_picture(), 'name'=>$name, 'line'=>$line) + $act);
	}
	rawoutput(str_replace('`', '&#96;', ($rows === array() ? resurrection_staff_note($t("Nothing was taken down from the board.")) : resurrection_staff_rows($rows))
		. resurrection_admin_pager($list['page'], $list['pages'], static fn (int $n): string => criersboard_staff_url(true, 1, $n), $t("Record, pages"))));
}

function criersboard_run(){
	global $session;
	require_once 'lib/player_mutation.php';
	require_once 'lib/commentary.php';
	require_once 'lib/what_happened.php';
	$uid = (int)$session['user']['acctid'];
	$op = httpget('op');
	if ($op == "staff" || $op == "staffaudit") {
		criersboard_staff($op == "staffaudit");
		return;
	}
	try {
		$settings = criersboard_settings();
	} catch (DomainException $error) {
		resurrection_refuse_page(409, "The Crier's Board is closed. Nothing was changed.", "The Crier's Board", "The Crier's Board is closed. Nothing was changed.", null);
	}
	if ($op == "bio") {
		// A name on the Following page: the word its link holds, read from this session, to the bio page, at the address
		// the board's own names have (criersboard_linked()).
		$word = httpget('to');
		$links = $_SESSION['criersboard_bios'] ?? null;
		if (is_string($word) && is_array($links) && isset($links[$word])) redirect("bio.php?char=" . (int)$links[$word] . "&ret=" . urlencode(CRIERSBOARD_ADDRESS));
		$op = "following";
	}
	if ($op == "post" || $op == "reply") {
		criersboard_press_pin($op, $settings);
	} elseif ($op == "delete") {
		criersboard_press_delete($settings);
	} elseif ($op == "follow" || $op == "unfollow") {
		criersboard_press_follow($op, $settings);
	} elseif ($op == "block" || $op == "unblock") {
		criersboard_press_block($op);
	} elseif ($op == "report") {
		criersboard_press_report($settings);
	} elseif ($op == "leave") {
		// Straight to the village, where Barnaby's line stands over the map (maintenance task 69).
		require_once 'lib/village_map.php';
		resurrection_village_leave("`7Behind you, Barnaby starts reading the board aloud to a pigeon.`0", 'module-criersboard');
	} elseif ($op == "notices") {
		criersboard_show_notices(criersboard_number($_GET, 'id', 0), criersboard_number($_GET, 'page', 1));
	} elseif ($op == "blocked") {
		$page = criersboard_number($_GET, 'page', 1);
		checkday();
		criersboard_show_blocked('', $page);
	} else {
		// A tab opened by its link: the page numbers are the address's. Anything else is Everyone's first page.
		$tab = in_array($op, array("following", "replies", "yours"), true) ? $op : 'everyone';
		$opened = $tab !== 'everyone' || $op == "" || $op === false;
		$page = $opened ? criersboard_number($_GET, 'page', 1) : 1;
		$players = $tab === 'following' ? criersboard_number($_GET, 'players', 1) : 1;
		checkday();
		criersboard_show($tab, $page, $settings, array(), $players);
	}
}
?>
