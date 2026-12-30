<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// addnews ready
// translator ready
// mail ready
require_once("common.php");
check_su_access(SU_MANAGE_MODULES);
tlschema("modulemanage");
// Maintenance task 78b: the lists, the questions and what each press answers are lib/module_pages.php's; what a press may be for and what it
// does are lib/module_manager.php's. Until then this page was a filter of chips over a table (maintenance task 17).
require_once("lib/module_pages.php");
$asked = resurrection_module_page();
$cat = $asked['cat'];
$sortby = $asked['sort'];
$order = $asked['turned'];
// The installed modules, in the order "Show" has, or one of the orders the old lists' headings had.
$rows = $asked['kind'] === 'out' ? [] : ($asked['kind'] === 'cat'
	? db_query("SELECT * FROM " . db_prefix("modules") . " WHERE category=? ORDER BY " . db_identifier($sortby) . " " . ($order ? "ASC" : "DESC") . ", formalname", true, [$cat])
	: db_query("SELECT * FROM " . db_prefix("modules") . " ORDER BY " . db_identifier($sortby) . " " . ($sortby === 'category' ? ($order ? "DESC" : "ASC") : ($order ? "ASC" : "DESC")) . ", category, formalname", true));
resurrection_module_list_page($asked, $rows);
