<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// The list of accounts (maintenance task 75; lib/account_list.php): the find, how many there are and which are shown, a row an
// account, the pages. $done is what a deletion says (lib/user/user_del.php).
require_once("lib/lookup_user.php");
require_once("lib/what_happened.php");
try { list($searchresult, $err, $searchtotal, $listpage) = lookup_user($query, $order, false, false, $listpage); }
catch (InvalidArgumentException $error) { resurrection_account_refuse(400, 'Invalid account search.', "That isn't a search this list can make."); }
$q = is_string($query) ? $query : "";
$chosen = is_string($sort) ? $sort : "";
page_header("Accounts");
if ($done !== "") resurrection_done_note($done);
rawoutput(resurrection_account_find($q, $chosen, $m) . resurrection_focus_marker('rz-find-q'));
rawoutput(resurrection_staff_note(resurrection_account_list_summary($searchtotal, $listpage, count($searchresult), $q)));
rawoutput(resurrection_account_rows($searchresult, $order, $m));
rawoutput(resurrection_admin_pager($listpage, max(1, (int)ceil($searchtotal / RESURRECTION_ACCOUNT_PAGE_SIZE)),
	static fn(int $n): string => resurrection_account_list_link($chosen, $q, $n), translate_inline("Account pages")));
