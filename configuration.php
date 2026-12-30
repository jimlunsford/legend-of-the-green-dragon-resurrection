<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once 'common.php';
check_su_access(SU_EDIT_CONFIG);
// Each of these ends its page, its refusals too (maintenance tasks 78 and 78b).
$op = $_GET['op'] ?? '';
if ($op === 'modulesettings') {
    // One module's settings, opened from Modules and from Settings.
    require_once 'lib/module_settings_page.php';
    tlschema('configuration');
    resurrection_module_settings_page();
}
if (in_array($op, ['webcron', 'webcron_on', 'webcron_new', 'webcron_off'], true)) {
    // Web Maintenance (Phase 6 task 5a).
    require_once 'lib/webcron_page.php';
    tlschema('configuration');
    resurrection_webcron_page($op);
}
if (in_array($op, ['accountmail', 'accountmail_test', 'accountmail_on', 'accountmail_off', 'accountmail_staff_on', 'accountmail_staff_off'], true)) {
    // Account Mail (Phase 6 task 13a, S11).
    require_once 'lib/account_mail_admin.php';
    tlschema('configuration');
    resurrection_account_mail_admin_page($op);
}
// Settings: the find, the ten groups, a group's save and its question, and every address there is not.
require_once 'lib/settings_pages.php';
resurrection_settings_page(is_string($op) ? $op : '-');
