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
shows, and no address on the Following page, nor the set of them, names a followed player (criersboard_bio_link(),
criersboard_follow_button()), since the account editor shows a player's allowed links.

Maintenance task 41 (docs/history/maintenance/MAINT41-20261221.md): Report on every row that is not the player's own; Block
and Unblock, the blocker's alone as follows are the follower's, hiding each player's notices and replies from the other;
and the staff's page (op=staff, SU_EDIT_COMMENTS) with Remove and Keep, and its audit (op=staffaudit,
SU_AUDIT_MODERATION) with Restore, offered to the staff's pages through the moderatepages hook. One rule says what a
player sees (CRIERSBOARD_SHOWN, with its two joins), and every query that shows or counts notices and replies uses it.

Built from Bonumark Stream (https://bonumark.org/), Jim Lunsford's microblog: its posts, its comments (here the
replies), its comment limit, its paging and its text length were read at Bonumark Stream 0.8.11 (commit 3e97e35) and
rewritten here. Each rewritten piece names its source file. Nothing is shared at run time, and nothing else of Bonumark
Stream ships.

Storage is six tables of its own. criersboard: each notice and each reply a row (noticeid, author, parent: 0 for a
notice or the notice a reply is on, notice: the text, postdate, removed: 0 on the board, else the audit row of its
removal). criersboard_follows: who follows whom, and since when. criersboard_pins: when each notice or reply was pinned,
and by whom, for the limit. criersboard_blocks: who blocks whom, and since when. criersboard_reports: who reported which
row, why, and who closed the report. criersboard_audit: what staff removed and what its author deleted while it was
reported. One preference, repliesseen: the highest reply id the player has seen on the page of replies to their notices.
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
 * (resurrection_comment_limited_message()).
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_limited_message(string $what, int $wait, array $settings): string {
	require_once 'lib/abuse_limits.php';
	return 'Your ' . $what . ' was not pinned: you can pin ' . resurrection_limit_count($settings['postlimit'], 'notice or reply', 'notices and replies')
		. ' in ' . resurrection_limit_duration($settings['postwindow']) . '. Try again in ' . resurrection_limit_duration($wait) . '. Nothing was changed.';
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
				throw criersboard_refusal(409, sprintf("Your reply was not pinned: that notice already has %s replies, the most it can hold. Nothing was changed.", CRIERSBOARD_REPLIES));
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
 * the 500th, every row the player holds counted (409). Returns the other player's name and whether they are hidden from
 * this one ('locked': a locked account or a block), so an Unfollow from an old page ends as it does for a locked player.
 *
 * @return array{name: string, locked: bool}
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
		if (!$follow) {
			db_query('DELETE FROM ' . db_prefix('criersboard_follows') . ' WHERE follower=? AND followed=?', true, array($uid, $id));
		} elseif (!criersboard_follows($uid, $id)) {
			$held = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_follows') . ' WHERE follower=?', true, array($uid))[0]['n'];
			if ($held >= CRIERSBOARD_FOLLOWS) {
				throw criersboard_refusal(409, sprintf("You already follow %s players, the most you can. Unfollow someone first. Nothing was changed.", CRIERSBOARD_FOLLOWS));
			}
			db_query('INSERT INTO ' . db_prefix('criersboard_follows') . ' (follower,followed,followdate) VALUES (?,?,?)', true, array($uid, $id, date('Y-m-d H:i:s')));
		}
		return array('name'=>(string)$accounts[$id]['name'], 'locked'=>$hidden);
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
 * the end, by the board's one rule (CRIERSBOARD_SHOWN). $removed: the signed-in player's own (Your notices), with the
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
		'SELECT a.acctid,a.name FROM ' . db_prefix('criersboard_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.followed WHERE f.follower=? ORDER BY a.name, a.acctid LIMIT ? OFFSET ?',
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
		'SELECT a.acctid,a.name FROM ' . db_prefix('criersboard_blocks') . ' AS k JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=k.blocked WHERE k.blocker=? ORDER BY a.name, a.acctid LIMIT ? OFFSET ?',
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
// The pages.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A POST form of one button: its action, the form token, the action token ($scope '': none, for a button that only opens
 * a page), its hidden fields and its button.
 */
function criersboard_button(string $url, string $scope, array $fields, string $button, string $label): string {
	global $session;
	// bio.php does not load the form and action tokens' helpers; the button is on the bio page since maintenance task 40.
	require_once 'lib/player_mutation.php';
	addnav("", $url);
	$html = "<form action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' method='POST'" . resurrection_presentation("inline-form") . ">"
		. ($scope === '' ? resurrection_csrf_field() : resurrection_action_fields($scope, (string)$session['user']['acctid']));
	foreach ($fields as $name => $value) {
		$html .= "<input type='hidden' name='" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "' value='" . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . "'>";
	}
	return $html . "<button type='submit' class='" . resurrection_button_class() . "' aria-label='" . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>"
		. htmlspecialchars($button, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</button></form>";
}

/**
 * Prints what $draw prints as a part of the page that tells whom the player follows (maintenance task 40), or whom they
 * block or name in a report (maintenance task 41): shown now and never kept. The game keeps each player's last page
 * (accounts_output) and the account editor shows it to staff, so this part goes through the game's one rule for that
 * (resurrection_secret_output(), lib/pageparts.php): the kept copy has a fixed note in its place.
 *
 * The comment put in front keeps the part from ever being empty. The game remembers no empty secret
 * (resurrection_secret_register()), so a page whose only secret part printed nothing was kept as it was, with two bare
 * markers where another player's page has the note, and the two told apart whether the player follows a locked one.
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
	resurrection_secret_output($part, $part);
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

/** Follow or Unfollow for one player, by what the signed-in player does now. $from: the page the change comes back to. */
function criersboard_follow_button(int $acctid, string $name, bool $follows, string $from = ''): string {
	criersboard_follow_links();
	$op = $follows ? "unfollow" : "follow";
	$button = translate_inline($follows ? "Unfollow" : "Follow");
	return criersboard_button("runmodule.php?module=criersboard&op=" . $op, 'criersboard-' . $op,
		array('id'=>$acctid) + ($from === '' ? array() : array('from'=>$from)), $button, $button . ' ' . full_sanitize($name));
}

/** Block or Unblock for one player, by what the signed-in player does now. */
function criersboard_block_button(int $acctid, string $name, bool $blocks): string {
	criersboard_follow_links();
	$op = $blocks ? "unblock" : "block";
	$button = translate_inline($blocks ? "Unblock" : "Block");
	return criersboard_button("runmodule.php?module=criersboard&op=" . $op, 'criersboard-' . $op, array('id'=>$acctid), $button, $button . ' ' . full_sanitize($name));
}

/**
 * Report for a row that is not the player's own, or "Reported" once they did (maintenance task 41): a POST to the one
 * address op=report, so no page's allowed links name a row, and it opens a page that asks before anything is sent.
 *
 * @param array<string, mixed> $row
 */
function criersboard_report_button(array $row, bool $reported): string {
	if ($reported) return "<span class='rz-action-note'>" . htmlspecialchars(translate_inline("Reported"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</span>";
	return criersboard_button("runmodule.php?module=criersboard&op=report", '', array('id'=>(int)$row['noticeid']), translate_inline("Report"),
		sprintf_translate((int)$row['parent'] === 0 ? "Report the notice by %s" : "Report the reply by %s", full_sanitize((string)$row['name'])));
}

/** A text box of the board with its label and button, posting to $op: the board's own box, or a notice's Reply box. */
function criersboard_box(string $op, string $id, string $label, string $button, array $fields, bool $visible): string {
	global $session;
	$url = "runmodule.php?module=criersboard&op=" . $op;
	addnav("", $url);
	$html = "<form action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' method='POST' class='rz-talkform'>"
		. resurrection_action_fields('criersboard-' . $op, (string)$session['user']['acctid'])
		. "<label for='" . $id . "'" . ($visible ? "" : " class='rz-sr'") . ">" . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</label>"
		. "<input type='text' id='" . $id . "' name='text' maxlength='" . CRIERSBOARD_LENGTH . "' size='40' autocomplete='off'>";
	foreach ($fields as $name => $value) {
		$html .= "<input type='hidden' name='" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "' value='" . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . "'>";
	}
	return $html . "<input type='submit' class='" . resurrection_button_class(true) . "' value='" . htmlspecialchars($button, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'></form>";
}

/**
 * One row, the chat's (resurrection_comment_row(), its board form): the portrait, the name linked to the bio, the clan
 * tag, the time and the text, then the board's markup at the end of its body. $private: on the Following page, the name's
 * link is criersboard_bio_link()'s, which names nobody. $ret: the page the bio's way back leads to, never this page's own
 * address: after a follow or a block that would tell which it was, in the kept page and the allowed links. It is the
 * board's front page (maintenance task 41), as op=bio's is, so a bio opened from Following has the same address.
 *
 * @param array<string, mixed> $row
 */
function criersboard_row(array $row, string $board, bool $private = false, string $ret = CRIERSBOARD_ADDRESS): string {
	require_once 'lib/commentary.php';
	$item = resurrection_comment_row($row, true, false, $board);
	$link = $private ? criersboard_bio_link((int)$row['acctid']) : "bio.php?char=" . (int)$row['acctid'] . "&ret=" . urlencode($ret);
	if (!$private) addnav("", $link);
	$item['html'] = str_replace("<a href='" . $item['link'] . "'", "<a href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "'", $item['html']);
	return "<li class='" . $item['class'] . "'>" . $item['html'] . "</li>";
}

/** The signed-in player's own notice or reply that staff removed (maintenance task 41): that it was, and Delete. No text. */
function criersboard_removed_row(string $said, string $delete): string {
	return "<li class='rz-comment rz-comment-own'><div class='rz-comment-body'><div class='rz-comment-text'>" . htmlspecialchars($said, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
		. "</div><div class='rz-comment-head'>" . $delete . "</div></div></li>";
}

/**
 * A list of notices, each with its replies. $forms: the Reply link and box under each notice and Delete on the player's
 * own, with $where (a short name for the list) keeping each box's id unique on the page; without it the list only reads.
 * Every row that is not the player's own has Report, or "Reported", and a row of theirs that staff removed is only that
 * line and Delete, on every list (maintenance task 41).
 * $from: the page of the module a reply or delete made here comes back to ('' for the board; criersboard_from()).
 * $ret: criersboard_row()'s.
 *
 * @param list<array<string, mixed>> $notices
 */
function criersboard_list(array $notices, bool $forms, bool $canpost, string $where, string $from = '', string $ret = CRIERSBOARD_ADDRESS): void {
	global $session;
	require_once 'lib/commentary.php';
	$private = $from === 'following';
	$back = $from === '' ? array() : array('from'=>$from);
	$own = (int)$session['user']['acctid'];
	$standing = array();
	foreach ($notices as $row) if ((int)$row['removed'] === 0) $standing[] = (int)$row['noticeid'];
	$replies = criersboard_replies($standing);
	$others = array();
	foreach (array_merge($notices, ...array_values($replies)) as $row) if ((int)$row['author'] !== $own) $others[] = (int)$row['noticeid'];
	$reported = criersboard_reported($others);
	$reply = translate_inline("Reply");
	$delete = static fn (array $row): string => criersboard_button("runmodule.php?module=criersboard&op=delete", 'criersboard-delete', array('id'=>(int)$row['noticeid']) + $back,
		translate_inline("Delete"), translate_inline((int)$row['parent'] === 0 ? "Delete your notice" : "Delete your reply"));
	$html = "<ul class='rz-comments'>";
	foreach ($notices as $notice) {
		$id = (int)$notice['noticeid'];
		if ((int)$notice['removed'] !== 0) {
			$html .= criersboard_removed_row(translate_inline("This notice was removed by staff."), $delete($notice));
			continue;
		}
		$box = "criersboard-reply-" . $where . "-" . $id;
		$actions = array();
		if ($forms && $canpost) $actions[] = "<a class='button' href='#" . $box . "'>" . htmlspecialchars($reply, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a>";
		if ((int)$notice['author'] !== $own) $actions[] = criersboard_report_button($notice, isset($reported[$id]));
		elseif ($forms) $actions[] = $delete($notice);
		$board = $actions === array() ? "" : "<div class='rz-comment-head'>" . implode(' ', $actions) . "</div>";
		if (isset($replies[$id])) {
			$board .= "<ul class='rz-comments'>";
			foreach ($replies[$id] as $row) {
				if ((int)$row['removed'] !== 0) {
					$board .= criersboard_removed_row(translate_inline("This reply was removed by staff."), $delete($row));
					continue;
				}
				$action = (int)$row['author'] !== $own ? criersboard_report_button($row, isset($reported[(int)$row['noticeid']])) : ($forms ? $delete($row) : "");
				$board .= criersboard_row($row, $action === "" ? "" : "<div class='rz-comment-head'>" . $action . "</div>", $private, $ret);
			}
			$board .= "</ul>";
		}
		if ($forms && $canpost) {
			$board .= criersboard_box("reply", $box, translate_inline("Reply to this notice (280 characters)"), $reply, array('notice'=>$id) + $back, false);
		}
		$html .= criersboard_row($notice, $board, $private, $ret);
	}
	output_notl("`0");
	rawoutput($html . "</ul>");
}

/**
 * Older and Newer for a list: the chat's pager row (resurrection_comment_pager()'s markup), each a link to that page of
 * the board, or the same label marked unavailable.
 *
 * @param array{total:int,page:int,pages:int,rows:list<array<string, mixed>>} $list
 */
function criersboard_pager(array $list, callable $url, string $label): void {
	$older = translate_inline("Older");
	$newer = translate_inline("Newer");
	$out = "<nav class='rz-pager' aria-label='" . htmlspecialchars(translate_inline($label), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>";
	foreach (array(array($older, $list['page'] < $list['pages'] ? $list['page'] + 1 : null), array($newer, $list['page'] > 1 ? $list['page'] - 1 : null)) as [$text, $page]) {
		$text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		if ($page === null) {
			$out .= "<span class='button rz-pager-off' aria-disabled='true'>" . $text . "</span>";
		} else {
			$link = $url($page);
			addnav("", $link);
			$out .= "<a class='button' href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "'>" . $text . "</a>";
		}
	}
	rawoutput($out . "</nav>");
}

/** A heading of the board's pages. */
function criersboard_heading(string $text): void {
	rawoutput("<h3 class='rz-bios-heading'>" . htmlspecialchars(translate_inline($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</h3>");
}

/** A line saying a list is empty. */
function criersboard_empty(string $text): void {
	rawoutput("<p class='rz-empty'>" . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>");
}

/** The line at the foot of the board: what it is built from, the About page's words. */
function criersboard_credit(): void {
	$link = "<a href='https://bonumark.org/' rel='noopener'>" . htmlspecialchars(translate_inline("Bonumark Stream"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a>";
	rawoutput("<p>" . sprintf(htmlspecialchars(translate_inline("This board is built from %s, software for running your own microblog."), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $link) . "</p>");
}

/** The board's pages, and the way back to the village by Barnaby's leaving line. */
function criersboard_navs(): void {
	global $session;
	addnav("The Crier's Board");
	addnav("R?Read the board again", "runmodule.php?module=criersboard");
	addnav("F?Following", "runmodule.php?module=criersboard&op=following");
	addnav("P?Replies to your notices", "runmodule.php?module=criersboard&op=replies");
	addnav("B?Blocked players", "runmodule.php?module=criersboard&op=blocked");
	addnav(array("V?Return to %s", $session['user']['location']), "runmodule.php?module=criersboard&op=leave");
}

/** The address of a page of the board: Recent's page and Your notices' page. */
function criersboard_board_url(int $page, int $mine): string {
	return "runmodule.php?module=criersboard" . ($page > 1 ? "&page=" . $page : "") . ($mine > 1 ? "&mine=" . $mine : "");
}

/**
 * The board: the way to new replies on the player's notices, when there are any (maintenance task 40), Barnaby's line
 * ($line, or his entering line), the box when the player may pin, Recent (every player's
 * notices, newest first, 25 to a page, each with its replies, a Reply box and Delete on the player's own), Your notices
 * the same for the player's own, with the ones staff removed, and the line at the foot. $said: what a report did, in place
 * of Barnaby's line.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_board(?string $line, string $said, int $page, int $mine, array $settings): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	if (criersboard_newest_reply($uid) > (int)get_module_pref('repliesseen', 'criersboard', $uid)) {
		$url = "runmodule.php?module=criersboard&op=replies";
		addnav("", $url);
		rawoutput("<p><a class='button' href='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>"
			. htmlspecialchars(translate_inline("New replies to your notices"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a></p>");
	}
	if ($said !== '') {
		criersboard_said($said);
	} elseif ($line === null) {
		output("`7A tall oak board stands at the edge of the square, shingled against the rain and bristling with notes: pinned, nailed, and in one case stabbed there with a fork. Beside it, `^Barnaby Wick`7, the town crier, clears a throat that has been cleared ten thousand times.`n`n`&\"Hear ye,\"`7 he says, mostly out of habit. `&\"Pin it short, pin it true, and I'll cry it to anyone who cares to listen.\"`0");
	} else {
		output($line);
	}
	if ($said === '') output_notl("`n`n");
	$canpost = criersboard_may_post($session['user'], $settings['postlevel']);
	if ($canpost) {
		rawoutput(criersboard_box("post", "criersboard-notice", translate_inline("Pin a notice (280 characters)"), translate_inline("Post"), array(), true));
	} else {
		criersboard_empty(sprintf_translate("You can pin a notice from level %s, or with a dragon kill.", $settings['postlevel']));
	}
	$recent = criersboard_notices(null, $page, CRIERSBOARD_PAGE);
	$yours = criersboard_notices($uid, $mine, CRIERSBOARD_PAGE, true);
	criersboard_heading("Recent");
	if ($recent['rows'] === array()) {
		output("`&\"Quiet day,\"`7 Barnaby says, and sounds a little disappointed.`0`n");
	} else {
		criersboard_list($recent['rows'], true, $canpost, 'r');
		criersboard_pager($recent, static fn (int $n): string => criersboard_board_url($n, $yours['page']), "Recent notices, pages");
	}
	criersboard_heading("Your notices");
	if ($yours['rows'] === array()) {
		criersboard_empty(translate_inline("You have not pinned a notice."));
	} else {
		criersboard_list($yours['rows'], true, $canpost, 'y');
		criersboard_pager($yours, static fn (int $n): string => criersboard_board_url($recent['page'], $n), "Your notices, pages");
	}
	criersboard_credit();
	criersboard_navs();
}

/** The address of a page of the Following page: the notices' page and the players' page. */
function criersboard_following_url(int $page, int $players): string {
	return "runmodule.php?module=criersboard&op=following" . ($page > 1 ? "&page=" . $page : "") . ($players > 1 ? "&players=" . $players : "");
}

/** What a follow, a block or a report did, or a staff member's change, in plain words. */
function criersboard_said(string $said): void {
	rawoutput("<p role='status'>" . htmlspecialchars($said, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>");
}

/**
 * The Following page (maintenance task 40): the notices of the players the signed-in player follows, newest first, 25 to
 * a page, each with its replies, a Reply box and Delete on the player's own replies, then Players you follow, by name, 25
 * to a page, each linked to the bio with an Unfollow button. It reads the signed-in player's own rows and takes no
 * player id. All of it is private (criersboard_private()).
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_following(?string $line, string $said, int $page, int $players, array $settings): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	$_SESSION['criersboard_bios'] = array();
	if ($line !== null) {
		output($line);
		output_notl("`n`n");
	}
	criersboard_heading("Following");
	criersboard_private(static function () use ($uid, $said, $page, $players, $settings): void {
		global $session;
		if ($said !== '') criersboard_said($said);
		$followed = criersboard_followed_players($uid, $players);
		if ($followed['rows'] === array()) {
			output("`&\"Nobody you're listening for yet,\"`7 Barnaby says. `&\"Find a name you like on the board and follow it. I'll do the shouting.\"`0");
			output_notl("`n");
			return;
		}
		$notices = criersboard_followed_notices($uid, $page);
		if ($notices['rows'] === array()) {
			output("`&\"Quiet day,\"`7 Barnaby says, and sounds a little disappointed.`0`n");
		} else {
			criersboard_list($notices['rows'], true, criersboard_may_post($session['user'], $settings['postlevel']), 'f', 'following');
			criersboard_pager($notices, static fn (int $n): string => criersboard_following_url($n, $followed['page']), "Notices of the players you follow, pages");
		}
		criersboard_heading("Players you follow");
		$html = "<ul class='rz-bios'>";
		foreach ($followed['rows'] as $row) {
			$html .= "<li><a class='rz-tap' href='" . htmlspecialchars(criersboard_bio_link((int)$row['acctid']), ENT_QUOTES, 'UTF-8') . "'>"
				. resurrection_comment_markup("`&" . $row['name']) . "</a> " . criersboard_follow_button((int)$row['acctid'], (string)$row['name'], true, 'following') . "</li>";
		}
		rawoutput($html . "</ul>");
		criersboard_pager($followed, static fn (int $n): string => criersboard_following_url($notices['page'], $n), "Players you follow, pages");
	});
	criersboard_credit();
	criersboard_navs();
}

/**
 * Replies to your notices (maintenance task 40): the player's notices that have a reply by another player, the one with
 * the newest first, 25 to a page, with Reply and Delete as the board has them. The highest such reply is read before the
 * list and, on the first page, stored as seen: a reply that comes in between is still new next time.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_replies_page(?string $line, int $page, array $settings): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	if ($line !== null) {
		output($line);
		output_notl("`n`n");
	}
	$highest = criersboard_newest_reply($uid);
	$list = criersboard_replied_notices($uid, $page);
	criersboard_heading("Replies to your notices");
	if ($list['rows'] === array()) {
		criersboard_empty(translate_inline("Nobody has replied to your notices yet."));
	} else {
		criersboard_list($list['rows'], true, criersboard_may_post($session['user'], $settings['postlevel']), 'a', 'replies');
		criersboard_pager($list, static fn (int $n): string => "runmodule.php?module=criersboard&op=replies" . ($n > 1 ? "&page=" . $n : ""), "Replies to your notices, pages");
	}
	if ($list['page'] === 1) criersboard_seen($highest);
	criersboard_credit();
	criersboard_navs();
}

/**
 * Blocked players (maintenance task 41): the signed-in player's own list, by name, 25 to a page, each a plain name with
 * Unblock. It takes no player id, and all of it is private (criersboard_private()).
 */
function criersboard_blocked(string $said, int $page): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	criersboard_heading("Blocked players");
	criersboard_private(static function () use ($uid, $said, $page): void {
		criersboard_follow_links();
		if ($said !== '') criersboard_said($said);
		$list = criersboard_blocked_players($uid, $page);
		if ($list['rows'] === array()) {
			criersboard_empty(translate_inline("You have not blocked anyone."));
			return;
		}
		$html = "<ul class='rz-bios'>";
		foreach ($list['rows'] as $row) {
			$html .= "<li>" . resurrection_comment_markup("`&" . $row['name']) . " " . criersboard_block_button((int)$row['acctid'], (string)$row['name'], true) . "</li>";
		}
		rawoutput($html . "</ul>");
		criersboard_pager($list, static fn (int $n): string => "runmodule.php?module=criersboard&op=blocked" . ($n > 1 ? "&page=" . $n : ""), "Blocked players, pages");
	});
	criersboard_credit();
	criersboard_navs();
}

/**
 * The page Report opens (maintenance task 41): the notice or reply, a box for a reason, Send the report and Cancel.
 * Nothing is reported yet. All of it is private (criersboard_private()): opened from the Following page, it shows a
 * followed player's line. It says nowhere which page the player came from.
 *
 * @param array<string, mixed> $row criersboard_reportable()'s
 */
function criersboard_ask(array $row): void {
	criersboard_heading((int)$row['parent'] === 0 ? "Report this notice?" : "Report this reply?");
	criersboard_private(static function () use ($row): void {
		global $session;
		$url = "runmodule.php?module=criersboard&op=report";
		$text = static fn (string $words): string => htmlspecialchars(translate_inline($words), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		addnav("", $url);
		addnav("", CRIERSBOARD_ADDRESS);
		$item = resurrection_comment_row($row, false, false, '');
		output_notl("`0");
		rawoutput("<ul class='rz-comments'><li class='" . $item['class'] . "'>" . $item['html'] . "</li></ul>"
			. "<p>" . $text("Staff read every report. The player is not told, and the line stays on the board until staff decide.") . "</p>"
			. "<form action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' method='POST' class='rz-talkform'>"
			. resurrection_action_fields('criersboard-report', (string)$session['user']['acctid'])
			. "<input type='hidden' name='id' value='" . (int)$row['noticeid'] . "'><input type='hidden' name='send' value='1'>"
			. "<label for='criersboard-reason'>" . $text("What is wrong with it? You can leave this empty (100 characters)") . "</label>"
			. "<input type='text' id='criersboard-reason' name='reason' maxlength='" . CRIERSBOARD_REPORT_REASON . "' size='40' autocomplete='off'>"
			. "<input type='submit' class='" . resurrection_button_class(true) . "' value='" . $text("Send the report") . "'>"
			. "<a class='button' href='" . htmlspecialchars(CRIERSBOARD_ADDRESS, ENT_QUOTES, 'UTF-8') . "'>" . $text("Cancel") . "</a></form>");
	});
	criersboard_navs();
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
		if ($blocks) $buttons[] = criersboard_block_button($id, $name, true);
		elseif (!$hidden || $follows) $buttons[] = criersboard_follow_button($id, $name, $follows);
		if (!$hidden) $buttons[] = criersboard_block_button($id, $name, false);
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
 * newest notices with their replies and the way to all of them. Follow or Unfollow, and Block, stand among the page's buttons
 * (criersboard_bio_actions()). For a player in a block with this one, either way, it is what it is for a locked one: the
 * heading and the two counts (maintenance task 41). The names in the list lead to a bio whose way back is the warrior list, as from here
 * before, and their addresses do not carry how this bio was opened.
 */
function criersboard_bio(int $acctid, string $name): void {
	$author = criersboard_author($acctid, true);
	if ($author === null) return;
	$counts = criersboard_counts($acctid);
	$list = criersboard_notices($acctid, 1, CRIERSBOARD_BIO);
	criersboard_heading("Notices on the Crier's Board");
	rawoutput("<p>" . htmlspecialchars(sprintf_translate("Following %s, Followers %s", $counts['following'], $counts['followers']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>");
	criersboard_bio_actions($acctid, true);
	if ($list['rows'] === array()) return;
	criersboard_list($list['rows'], false, false, 'b', '', "bio.php?char=" . $acctid);
	$url = "runmodule.php?module=criersboard&op=notices&id=" . $acctid;
	addnav("", $url);
	rawoutput("<p><a class='button' href='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>"
		. htmlspecialchars(sprintf_translate("All of %s's notices (%s)", full_sanitize($name), $list['total']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a></p>");
}

/**
 * The page of the module a change comes back to, from the form's hidden field: one of the module's own page names, never
 * an address; anything else is '', the page the change comes back to by default.
 */
function criersboard_from(): string {
	$from = $_POST['from'] ?? '';
	return in_array($from, array('following', 'replies'), true) ? $from : '';
}

/** A refused request in the game's frame, with the way back to the board; what the player typed kept, read-only. */
function criersboard_refuse(int $status, string $message, array $kept = array(), ?string $story = null): never {
	resurrection_refuse_page($status, $message, "The Crier's Board", ($story === null ? '' : $story . "`n`n`\$") . $message,
		array("Return to the board", "runmodule.php?module=criersboard"), $kept);
}

/** A whole number of at least 1 from the request, or a refusal (400) that changes nothing. */
function criersboard_number(array $source, string $key, int $default): int {
	try {
		$value = \Resurrection\Http\Input::integer($source, $key, $default, 1);
		if ($value > 2147483647) throw new InvalidArgumentException('Out of range.');
		return $value;
	} catch (InvalidArgumentException $error) {
		criersboard_refuse(400, "That request cannot be read. Nothing was changed.");
	}
}

// ---------------------------------------------------------------------------------------------------------------------
// The staff's page and its audit (maintenance task 41), offered to moderation's pages by the moderatepages hook.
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
		'SELECT n.noticeid,n.author,n.parent,n.notice,n.postdate,a.name,l.reports FROM (SELECT item, COUNT(*) AS reports, MIN(reportdate) AS oldest FROM ' . db_prefix('criersboard_reports') . ' WHERE closed=0 GROUP BY item) AS l JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=l.item JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent'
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
		'SELECT n.noticeid,n.author,n.parent,n.notice,n.postdate,a.name FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent WHERE ' . CRIERSBOARD_STANDING . ' ORDER BY n.postdate DESC, n.noticeid DESC LIMIT ? OFFSET ?',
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
		'SELECT u.auditid,u.author,u.parent,u.notice,u.postdate,u.reports,u.moderator,u.reason,u.auditdate,u.restoredby,u.restoredate,a.name,m.name AS moderatorname,s.name AS restorername,(u.moderator<>0 AND u.restoredby=0 AND a.acctid IS NOT NULL AND n.noticeid IS NOT NULL) AS restorable'
			. ' FROM ' . db_prefix('criersboard_audit') . ' AS u LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=u.author LEFT JOIN ' . db_prefix('accounts') . ' AS m ON m.acctid=u.moderator LEFT JOIN ' . db_prefix('accounts') . ' AS s ON s.acctid=u.restoredby LEFT JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=u.item AND n.removed=u.auditid'
			. ' ORDER BY u.auditid DESC LIMIT ? OFFSET ?',
		array(), $page);
}

/** A value on the staff's pages as plain text: escaped, a backtick as its entity, so no part of it is a colour code. */
function criersboard_plain(string $text): string {
	return resurrection_comment_attribute($text);
}

/** An account's name on the staff's pages, plain, or the words for one that is gone. */
function criersboard_named(?string $name): string {
	return criersboard_plain($name === null ? translate_inline("a deleted character") : full_sanitize($name));
}

/** An author on the staff's pages: their name, linked to the user editor for staff who can open it (SU_EDIT_USERS). */
function criersboard_staff_author(int $acctid, ?string $name): string {
	global $session;
	if ($name === null || ((int)$session['user']['superuser'] & SU_EDIT_USERS) === 0) return criersboard_named($name);
	$url = "user.php?op=edit&userid=" . $acctid;
	addnav("", $url);
	return "<a href='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>" . criersboard_named($name) . "</a>";
}

/** A staff button: a POST with both tokens, $act and $id hidden; with $box, the reason box of that id before the button. */
function criersboard_staff_button(bool $audit, string $act, int $id, string $button, string $label, string $box = ''): string {
	global $session;
	$url = CRIERSBOARD_ADDRESS . ($audit ? "&op=staffaudit" : "&op=staff");
	addnav("", $url);
	$html = "<form method='POST' action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>" . resurrection_action_fields('criersboard-' . $act, (string)$session['user']['acctid'])
		. "<input type='hidden' name='act' value='" . $act . "'><input type='hidden' name='id' value='" . $id . "'>";
	if ($box !== '') {
		$html .= "<span class='rz-field'><label for='" . $box . "'>" . criersboard_plain(translate_inline("Reason")) . "</label><input type='text' id='" . $box . "' name='reason' maxlength='" . CRIERSBOARD_REMOVE_REASON . "' required autocomplete='off'>";
	}
	return $html . "<button type='submit' aria-label='" . criersboard_plain($label) . "'>" . criersboard_plain($button) . "</button>" . ($box !== '' ? "</span>" : "") . "</form>";
}

/** A staff member's refused request, in the game's frame, with the way back to the page it was made on. */
function criersboard_staff_refuse(bool $audit, int $status, string $message, array $kept = array()): never {
	resurrection_refuse_page($status, $message, "The Crier's Board", $message,
		$audit ? array("Return to the audit", CRIERSBOARD_ADDRESS . "&op=staffaudit") : array("Return to the reports", CRIERSBOARD_ADDRESS . "&op=staff"), $kept);
}

/** The change a staff page's POST asks for (criersboard_moderate()), and what it did, in plain words. */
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
	return translate_inline(array('remove'=>"Removed. Its author is told that staff removed it, and nobody else sees it.",
		'keep'=>"Kept. Its reports are closed.", 'restore'=>"Restored. It is back in its place.")[$act]);
}

/**
 * The staff's page (op=staff, SU_EDIT_COMMENTS) and its audit (op=staffaudit, SU_AUDIT_MODERATION), in the staff shell:
 * the flag checked on every request, then the change a POST asks for, then the page.
 */
function criersboard_staff(bool $audit): void {
	global $session;
	check_su_access($audit ? SU_AUDIT_MODERATION : SU_EDIT_COMMENTS);
	require_once 'lib/admin_table.php';
	require_once 'lib/superusernav.php';
	$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	$said = $post ? criersboard_staff_act($audit) : '';
	$number = static function (string $key) use ($audit, $post): int {
		try {
			return $post ? 1 : min(2147483647, \Resurrection\Http\Input::integer($_GET, $key, 1, 1));
		} catch (InvalidArgumentException $error) {
			criersboard_staff_refuse($audit, 400, "That request cannot be read. Nothing was changed.");
		}
	};
	$page = $number('page');
	$reported = $audit ? 1 : $number('reported');
	page_header($audit ? "The Crier's Board: audit" : "The Crier's Board: reports");
	superusernav();
	addnav("The Crier's Board");
	if ((int)$session['user']['superuser'] & SU_EDIT_COMMENTS) addnav("Reports and recent lines", CRIERSBOARD_ADDRESS . "&op=staff");
	if ((int)$session['user']['superuser'] & SU_AUDIT_MODERATION) addnav("Audit of the board", CRIERSBOARD_ADDRESS . "&op=staffaudit");
	if ($said !== '') criersboard_said($said);
	if ($audit) criersboard_staff_audit($page);
	else criersboard_staff_lists($reported, $page);
	page_footer();
}

/** The staff's page: Reported, then Recent, 25 to a page each. */
function criersboard_staff_lists(int $reported, int $page): void {
	$t = static fn (string $text): string => translate_inline($text);
	$list = criersboard_reported_items($reported);
	$recent = criersboard_recent_items($page);
	$url = static fn (int $reported, int $page): string => CRIERSBOARD_ADDRESS . "&op=staff" . ($reported > 1 ? "&reported=" . $reported : "") . ($page > 1 ? "&page=" . $page : "");
	$remove = static fn (array $row, string $where): string => criersboard_staff_button(false, 'remove', (int)$row['noticeid'], translate_inline("Remove"),
		sprintf_translate((int)$row['parent'] === 0 ? "Remove the notice by %s" : "Remove the reply by %s", full_sanitize((string)$row['name'])), "criersboard-" . $where . "-" . (int)$row['noticeid']);
	$cells = static fn (array $row): string => resurrection_admin_cell(translate_inline("Author")) . criersboard_staff_author((int)$row['author'], (string)$row['name']) . "</td>"
		. resurrection_admin_cell(translate_inline("Kind")) . criersboard_plain(translate_inline((int)$row['parent'] === 0 ? "Notice" : "Reply")) . "</td>"
		. resurrection_admin_cell(translate_inline("Text"), 'rz-cell-id') . resurrection_comment_markup(comment_sanitize((string)$row['notice'])) . "</td>"
		. resurrection_admin_cell(translate_inline("Pinned")) . criersboard_plain((string)$row['postdate']) . "</td>";
	$html = resurrection_admin_summary(sprintf_translate("Reported on the board now: %s. The most reports first. Remove takes a line off the board and keeps it in the audit; Keep closes its reports and leaves it up.", $list['total']))
		. resurrection_admin_table_open($t("Reported"), array($t("Reports"), $t("Author"), $t("Kind"), $t("Text"), $t("Pinned"), $t("Reported by"), $t("Actions")));
	$reporters = criersboard_reporters(array_map(static fn (array $row): int => (int)$row['noticeid'], $list['rows']));
	foreach ($list['rows'] as $n => $row) {
		$id = (int)$row['noticeid'];
		$by = "";
		foreach ($reporters[$id] ?? array() as $report) {
			$by .= "<div>" . criersboard_named($report['name']) . ": " . criersboard_plain($report['reason'] === '' ? $t("no reason given") : $report['reason']) . "</div>";
		}
		$html .= resurrection_admin_row($n) . resurrection_admin_cell($t("Reports")) . (int)$row['reports'] . "</td>" . $cells($row)
			. resurrection_admin_cell($t("Reported by"), 'rz-cell-id') . $by . "</td>" . resurrection_admin_actions($t("Actions")) . $remove($row, 'reported')
			. criersboard_staff_button(false, 'keep', $id, $t("Keep"), sprintf_translate((int)$row['parent'] === 0 ? "Keep the notice by %s" : "Keep the reply by %s", full_sanitize((string)$row['name'])))
			. resurrection_admin_actions_close() . "</tr>";
	}
	if ($list['rows'] === array()) $html .= resurrection_admin_empty($t("Nothing on the board has an open report."), 7);
	$html .= resurrection_admin_table_close() . resurrection_admin_pager($list['page'], $list['pages'], static fn (int $n): string => $url($n, $recent['page']), $t("Reported, pages"));
	$html .= resurrection_admin_summary(sprintf_translate("Notices and replies on the board now: %s. The newest first.", $recent['total']))
		. resurrection_admin_table_open($t("Recent"), array($t("Author"), $t("Kind"), $t("Text"), $t("Pinned"), $t("Actions")));
	foreach ($recent['rows'] as $n => $row) {
		$html .= resurrection_admin_row($n) . $cells($row) . resurrection_admin_actions($t("Actions")) . $remove($row, 'recent') . resurrection_admin_actions_close() . "</tr>";
	}
	if ($recent['rows'] === array()) $html .= resurrection_admin_empty($t("Nothing is pinned on the board."), 5);
	rawoutput($html . resurrection_admin_table_close() . resurrection_admin_pager($recent['page'], $recent['pages'], static fn (int $n): string => $url($list['page'], $n), $t("Recent, pages")));
}

/** The audit: what staff removed and what its author deleted while it was reported, 25 to a page. */
function criersboard_staff_audit(int $page): void {
	$t = static fn (string $text): string => translate_inline($text);
	$list = criersboard_audit_rows($page);
	$html = resurrection_admin_summary(sprintf_translate("Lines in the audit: %s. The newest first. Restore puts a line back on the board; its reports stay closed.", $list['total']))
		. resurrection_admin_table_open($t("Audit"), array($t("Date"), $t("Moderator"), $t("Author"), $t("Kind"), $t("Text"), $t("Reason"), $t("Reports"), $t("Restore")));
	foreach ($list['rows'] as $n => $row) {
		$deleted = (int)$row['moderator'] === 0;
		$html .= resurrection_admin_row($n) . resurrection_admin_cell($t("Date")) . criersboard_plain((string)$row['auditdate']) . "</td>"
			. resurrection_admin_cell($t("Moderator")) . ($deleted ? criersboard_plain($t("Deleted by its author while reported")) : criersboard_named($row['moderatorname'])) . "</td>"
			. resurrection_admin_cell($t("Author")) . criersboard_staff_author((int)$row['author'], $row['name']) . "</td>"
			. resurrection_admin_cell($t("Kind")) . criersboard_plain($t((int)$row['parent'] === 0 ? "Notice" : "Reply")) . "</td>"
			. resurrection_admin_cell($t("Text"), 'rz-cell-id') . resurrection_comment_markup(comment_sanitize((string)$row['notice'])) . "</td>"
			. resurrection_admin_cell($t("Reason"), 'rz-cell-id') . criersboard_plain((string)$row['reason']) . "</td>"
			. resurrection_admin_cell($t("Reports")) . (int)$row['reports'] . "</td>" . resurrection_admin_actions($t("Restore"));
		if ((int)$row['restorable'] === 1) {
			$html .= criersboard_staff_button(true, 'restore', (int)$row['auditid'], $t("Restore"),
				sprintf_translate((int)$row['parent'] === 0 ? "Restore the notice by %s" : "Restore the reply by %s", full_sanitize((string)$row['name'])));
		} elseif ((int)$row['restoredby'] !== 0) {
			$html .= "<span class='rz-action-note'>" . criersboard_plain(sprintf_translate("Restored by %s, %s", $row['restorername'] === null ? $t("a deleted character") : full_sanitize((string)$row['restorername']), (string)$row['restoredate'])) . "</span>";
		} else {
			$html .= resurrection_admin_note($t($deleted ? "Its author deleted it" : "The line is gone"));
		}
		$html .= resurrection_admin_actions_close() . "</tr>";
	}
	if ($list['rows'] === array()) $html .= resurrection_admin_empty($t("The audit is empty."), 8);
	rawoutput($html . resurrection_admin_table_close() . resurrection_admin_pager($list['page'], $list['pages'], static fn (int $n): string => CRIERSBOARD_ADDRESS . "&op=staffaudit" . ($n > 1 ? "&page=" . $n : ""), $t("Audit, pages")));
}

function criersboard_run(){
	global $session;
	require_once 'lib/player_mutation.php';
	require_once 'lib/commentary.php';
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
		// the board's own names have (criersboard_row()).
		$word = httpget('to');
		$links = $_SESSION['criersboard_bios'] ?? null;
		if (is_string($word) && is_array($links) && isset($links[$word])) redirect("bio.php?char=" . (int)$links[$word] . "&ret=" . urlencode(CRIERSBOARD_ADDRESS));
		$op = "following";
	}
	$line = null;
	$said = '';
	$show = in_array($op, array("following", "replies", "notices", "blocked", "leave"), true) ? $op : 'board';
	$viewed = 0;
	if ($op == "post" || $op == "reply") {
		resurrection_consume_action('criersboard-' . $op, (string)$uid);
		$what = $op == "post" ? "notice" : "reply";
		$raw = $_POST['text'] ?? '';
		$raw = is_string($raw) ? $raw : '';
		$kept = array(array($op == "post" ? "Your notice, not pinned:" : "Your reply, not pinned:", $raw));
		$parent = $op == "post" ? 0 : criersboard_number($_POST, 'notice', 0);
		if ($op == "reply" && $parent === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.", $kept);
		try {
			$result = criersboard_pin($parent, criersboard_clean($what, $raw));
		} catch (DomainException $error) {
			if (in_array($error->getCode(), array(400, 403, 404, 409), true)) criersboard_refuse($error->getCode(), $error->getMessage(), $kept);
			criersboard_refuse(409, "Your $what was not pinned. Nothing was changed.", $kept);
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			criersboard_refuse(500, "Your $what was not pinned. Nothing was changed.", $kept);
		}
		if ($result['result'] === 'limited') {
			require_once 'lib/abuse_limits.php';
			resurrection_limit_retry_after($result['wait']);
			criersboard_refuse(429, criersboard_limited_message($what, $result['wait'], $settings), $kept,
				"`&\"Breathe, friend,\"`7 Barnaby says. `&\"Even I don't cry that fast.\"`0");
		}
		$line = $op == "post"
			? "`7Barnaby reads your notice twice, nods, and hammers it to the board with more force than it needs.`0"
			: "`7Barnaby pins your note beneath the other, at a respectful angle.`0";
		$show = criersboard_from() ?: 'board';
	} elseif ($op == "delete") {
		resurrection_consume_action('criersboard-delete', (string)$uid);
		$id = criersboard_number($_POST, 'id', 0);
		if ($id === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.");
		try {
			criersboard_delete($id);
		} catch (DomainException $error) {
			if (in_array($error->getCode(), array(403, 404), true)) criersboard_refuse($error->getCode(), $error->getMessage());
			criersboard_refuse(409, "That was not deleted. Nothing was changed.");
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			criersboard_refuse(500, "That was not deleted. Nothing was changed.");
		}
		$line = "`7Barnaby pulls your notice down and pockets the nail.`0";
		$show = criersboard_from() ?: 'board';
	} elseif ($op == "follow" || $op == "unfollow") {
		resurrection_consume_action('criersboard-' . $op, (string)$uid);
		$id = criersboard_number($_POST, 'id', 0);
		if ($id === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.");
		try {
			$other = criersboard_follow($id, $op == "follow");
		} catch (DomainException $error) {
			if (in_array($error->getCode(), array(404, 409), true)) criersboard_refuse($error->getCode(), $error->getMessage());
			criersboard_refuse(409, "That was not done. Nothing was changed.");
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			criersboard_refuse(500, "That was not done. Nothing was changed.");
		}
		$said = sprintf_translate($op == "follow" ? "You now follow %s." : "You no longer follow %s.", full_sanitize($other['name']));
		// The player's notices page, or the Following page the button was on; a locked player has no notices page.
		$show = criersboard_from() === 'following' || $other['locked'] ? 'following' : 'notices';
		$viewed = $id;
	} elseif ($op == "block" || $op == "unblock") {
		resurrection_consume_action('criersboard-' . $op, (string)$uid);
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
		$said = sprintf_translate($op == "block" ? "You blocked %s. Neither of you sees the other's notices or replies." : "You unblocked %s.", full_sanitize($name));
		$show = 'blocked';
	} elseif ($op == "report") {
		// The button's POST changes nothing: it opens the page that asks. Send the report is the second, with send and a
		// one-use token. Neither carries the page the player was on: it would tell whom they follow, in the kept page.
		$send = isset($_POST['send']);
		if ($send) resurrection_consume_action('criersboard-report', (string)$uid);
		else resurrection_require_post();
		$raw = $_POST['reason'] ?? '';
		$raw = $send && is_string($raw) ? $raw : '';
		$kept = $raw === '' ? array() : array(array("Your reason, not sent:", $raw));
		$id = criersboard_number($_POST, 'id', 0);
		if ($id === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.", $kept);
		$asked = array();
		try {
			if ($send) criersboard_report($id, criersboard_reason($raw, CRIERSBOARD_REPORT_REASON, false, "Your report was not sent"));
			else $asked = criersboard_reportable($id);
		} catch (DomainException $error) {
			if (in_array($error->getCode(), array(400, 404, 409), true)) criersboard_refuse($error->getCode(), $error->getMessage(), $kept);
			criersboard_refuse(409, "Your report was not sent. Nothing was changed.", $kept);
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			criersboard_refuse(500, "Your report was not sent. Nothing was changed.", $kept);
		}
		if (!$send) {
			page_header("The Crier's Board");
			output("`c`b`^The Crier's Board`b`c`n");
			criersboard_ask($asked);
			page_footer();
			return;
		}
		$said = translate_inline("Reported. Staff will look at it.");
	}
	if ($show === 'notices') {
		$id = $viewed > 0 ? $viewed : criersboard_number($_GET, 'id', 0);
		$author = $id === 0 ? null : criersboard_author($id);
		if ($author === null) criersboard_refuse(404, "There is no such player on the board.");
		$list = criersboard_notices($id, $viewed > 0 ? 1 : criersboard_number($_GET, 'page', 1), CRIERSBOARD_PAGE);
		page_header("The Crier's Board");
		output("`c`b`^The Crier's Board`b`c`n");
		rawoutput("<h3 class='rz-bios-heading'>" . htmlspecialchars(sprintf_translate("Notices pinned by %s", full_sanitize((string)$author['name'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</h3>");
		criersboard_follow_part($author, $said);
		if ($list['rows'] === array()) {
			criersboard_empty(translate_inline("No notices are pinned in this name."));
		} else {
			criersboard_list($list['rows'], false, false, 'p');
			criersboard_pager($list, static fn (int $n): string => "runmodule.php?module=criersboard&op=notices&id=" . $id . ($n > 1 ? "&page=" . $n : ""), "Notice pages");
		}
		criersboard_credit();
		addnav("Return");
		addnav("Return to the bio", "bio.php?char=" . $id);
		villagenav();
		page_footer();
		return;
	}
	// The page numbers are the address's on a page opened by its link; after a change the page starts at its first.
	$opened = $op == "" || $op === false || $op == "following" || $op == "replies" || $op == "blocked";
	$page = $opened ? criersboard_number($_GET, 'page', 1) : 1;
	$mine = $opened && $show === 'board' ? criersboard_number($_GET, 'mine', 1) : 1;
	$players = $opened && $show === 'following' ? criersboard_number($_GET, 'players', 1) : 1;
	page_header("The Crier's Board");
	output("`c`b`^The Crier's Board`b`c`n");
	if ($show === "leave") {
		output("`7Behind you, Barnaby starts reading the board aloud to a pigeon.`0");
		villagenav();
	} else {
		if ($line === null && $said === '') checkday();
		if ($show === 'following') criersboard_following($line, $said, $page, $players, $settings);
		elseif ($show === 'replies') criersboard_replies_page($line, $page, $settings);
		elseif ($show === 'blocked') criersboard_blocked($said, $page);
		else criersboard_board($line, $said, $page, $mine, $settings);
	}
	page_footer();
}
?>
