<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// The account's record (maintenance task 75; lib/account_page.php). start is the first entry shown, from 0.
try { $start = \Resurrection\Http\Input::integer($_GET, 'start'); }
catch (InvalidArgumentException $error) { resurrection_account_refuse(400, 'Invalid page.', "That isn't a page of a record.", resurrection_user_editor_way((int)$userid, $returnpetition)); }
$account = resurrection_account_row_or_refuse((int)$userid);
$debuglog = db_prefix('debuglog');
$accounts = db_prefix('accounts');

// The entries the account made, and those somebody else made about it: one it made about itself is one entry. MySQL uses one
// index a query, so each side is read by its own, no further than the page's end. An entry nobody made has no actor.
$total = (int)db_query("SELECT COUNT(id) AS c FROM $debuglog WHERE actor=?", true, [$userid])[0]['c']
	+ (int)db_query("SELECT COUNT(id) AS c FROM $debuglog WHERE target=? AND (actor IS NULL OR actor<>?)", true, [$userid, $userid])[0]['c'];
$end = $start + RESURRECTION_ACCOUNT_RECORD_PAGE;
// A union pairs its columns by place, not by name: both sides name who did it first (until maintenance task 75 the second had
// the two names the other way round).
$entries = db_query("(
			SELECT $debuglog.*, a1.name AS actorname, a2.name AS targetname
				FROM $debuglog
				LEFT JOIN $accounts AS a1 ON a1.acctid = $debuglog.actor
				LEFT JOIN $accounts AS a2 ON a2.acctid = $debuglog.target
				WHERE $debuglog.actor = ?
				ORDER BY date DESC, id DESC LIMIT ?
		) UNION ALL (
			SELECT $debuglog.*, a1.name AS actorname, a2.name AS targetname
				FROM $debuglog
				LEFT JOIN $accounts AS a1 ON a1.acctid = $debuglog.actor
				LEFT JOIN $accounts AS a2 ON a2.acctid = $debuglog.target
				WHERE $debuglog.target = ? AND (actor IS NULL OR actor <> ?)
				ORDER BY date DESC, id DESC LIMIT ?
		)
		ORDER BY date DESC, id DESC
		LIMIT ?,?", true, [$userid, $end, $userid, $userid, $end, $start, RESURRECTION_ACCOUNT_RECORD_PAGE]);
resurrection_account_record_page($account, $start, $total, $entries, $returnpetition);
