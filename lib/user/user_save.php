<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Only the fields the editor changed are written, and only if they still hold what the form showed. A value that is refused
// comes back with everything that was typed.
$saved = resurrection_user_editor_save((int)$userid, $userinfo, $returnpetition);
if ($saved['wrong'] === []) $done = $saved['said'];
else $refused = $saved;
httpset("subop", "", true);
