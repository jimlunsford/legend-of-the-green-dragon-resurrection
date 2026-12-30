<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// One account, or a module's preferences for it (maintenance task 75; lib/account_page.php). $done, $refused and
// $modulerefused are what a save on this request said (user_save.php, user_special.php, user_savemodule.php).
if (httpget("subop") == "module") resurrection_account_module_page((int)$userid, (string)httpget('module'), $returnpetition, $done, $modulerefused);
else resurrection_account_page((int)$userid, $userinfo, $petition, $done, $refused);
