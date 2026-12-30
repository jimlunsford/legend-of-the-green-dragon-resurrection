<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
//save module settings.
$saved = resurrection_user_module_save((string)httpget('module'), (int)$userid, $returnpetition);
$done = $saved['said'];
$modulerefused = $saved['refused'];
httpset("subop", "module", true);
