<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// The first press asks on a page of its own, whose way out is the account; the answer does it, and the account's page says so.
if (!array_key_exists('confirmed', $_POST) && ($row = resurrection_admin_account((int)$userid, 'acctid,login,name,title,ctitle')) !== null) {
	resurrection_staff_name_header('%s', resurrection_account_name($row));
	resurrection_staff_way_out("user.php?op=edit&userid=$userid$returnpetition", resurrection_account_short_name($row));
}
$done = resurrection_user_special((int)$userid, $returnpetition);
httpset("subop", "", true);
