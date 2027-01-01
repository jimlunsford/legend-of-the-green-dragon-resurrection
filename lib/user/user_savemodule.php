<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
//save module settings.
$saved = resurrection_user_module_save((string)httpget('module'), (int)$userid, $returnpetition);
$done = $saved['said'];
$modulerefused = $saved['refused'] === '' ? null : $saved;
// A refused save shows the page again (maintenance task 94); a later sign-in goes by the page's own address.
if ($modulerefused !== null) $session['user']['restorepage'] = $REQUEST_URI = "user.php?op=edit&subop=module&userid=$userid$returnpetition&module=" . rawurlencode((string)httpget('module'));
httpset("subop", "module", true);
