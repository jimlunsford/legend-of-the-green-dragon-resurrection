<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");

// Bios, and Mottos and Links with op=mottos, were here until maintenance task 99. What players put on their own page is a tab of Moderation now, and this
// address leads there, whatever was asked of it: nothing is done here any more.
check_su_access(SU_EDIT_COMMENTS);
resurrection_done_go('moderate.php?op=pages');
