<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/** Fixed shipped registry: 1.1.2's 24 modules, Deimos' Haberdashery (haberdasher), the first module admitted from the
 * archive (maintenance task 26), Multiple Cities (cities), the second (maintenance task 28), Thornquill's Gallery
 * (gallery), the first module Phoenix 2:33 LLC built for the game (maintenance task 31), The Crier's Board
 * (criersboard), the second (maintenance task 39), and The Lodge's Book (lodgebook), the third (maintenance task 87;
 * docs/MODULE-POLICY.md).
 * No other module is discovered or imported.
 * @return list<string>
 */
function resurrection_bundled_modules(): array {
    return ['cedrikspotions','cities','crazyaudrey','criersboard','dag','darkhorse','drinks','fairy','findgem','findgold',
        'foilwench','gallery','game_dice','game_fivesix','game_stones','glowingstream','goldmine','haberdasher','lodgebook','lovers','outhouse',
        'racedwarf','raceelf','racehuman','racetroll','sethsong','specialtydarkarts','specialtymysticpower','specialtythiefskills'];
}

/**
 * Each bundled module's version, as its file's getmoduleinfo() declares it (tests/unit/UpgradeTest.php checks that the
 * two agree). common.php compares the installed modules' stored versions with these on every request, and the upgrade
 * command upgrades a module whose stored version is older (lib/upgrade.php), so a module's version is read here
 * without loading 29 module files per request.
 * @return array<string, string>
 */
function resurrection_bundled_module_versions(): array {
    return ['cedrikspotions' => '2.6', 'cities' => '1.0', 'crazyaudrey' => '1.1', 'criersboard' => '1.0', 'dag' => '1.3', 'darkhorse' => '1.1', 'drinks' => '1.1',
        'fairy' => '1.1', 'findgem' => '1.1', 'findgold' => '1.1', 'foilwench' => '1.1', 'gallery' => '1.1', 'game_dice' => '1.1',
        'game_fivesix' => '1.7', 'game_stones' => '1.1', 'glowingstream' => '1.1', 'goldmine' => '1.0', 'haberdasher' => '2.6', 'lodgebook' => '1.0', 'lovers' => '1.0',
        'outhouse' => '2.0', 'racedwarf' => '1.1', 'raceelf' => '1.0', 'racehuman' => '1.0', 'racetroll' => '1.0',
        'sethsong' => '1.1', 'specialtydarkarts' => '1.1', 'specialtymysticpower' => '1.0', 'specialtythiefskills' => '1.0'];
}

/** Called only inside the locked, empty-database fresh-install path. */
function resurrection_install_bundled_modules(): void {
    foreach (resurrection_bundled_modules() as $module) { resurrection_install_bundled_module($module); }
}

/**
 * Install one bundled module as the fresh install does: its row in `modules` (inactive, installed by "Installer"), its
 * settings' declared defaults and its own _install() (its hooks, its tables). The fresh install calls it for each
 * bundled module; an upgrade step calls it for a module bundled after a release, so an upgraded game holds what a fresh
 * install does (maintenance task 26, upgrades/0011-haberdasher.php). It runs as the installer, whatever the caller's
 * session, and puts that session back.
 */
function resurrection_install_bundled_module(string $module): void {
    global $session, $mostrecentmodule;
    if (!in_array($module, resurrection_bundled_modules(), true)) { throw new RuntimeException('Not a bundled module.'); }
    $previous = $session ?? null;
    $session = ['loggedin' => false, 'user' => ['acctid' => 0, 'name' => 'Installer', 'superuser' => 0, 'loggedin' => false, 'prefs' => []]];
    try {
        $GLOBALS['fresh_install_phase'] = 'bundled-module:' . $module;
        require_once 'modules/' . $module . '.php';
        $info = ($module . '_getmoduleinfo')();
        if (!empty($info['requires'])) { throw new RuntimeException('Bundled dependency plan requires review.'); }
        $mostrecentmodule = $module;
        db_query('INSERT INTO ' . db_prefix('modules') . ' (modulename,formalname,moduleauthor,active,filename,installdate,installedby,category,infokeys,version,download,description,filemoddate) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', true,
            [$module, $info['name'], $info['author'], 0, $module . '.php', date('Y-m-d H:i:s'), 'Installer',
             $info['category'], '|' . implode('|', array_keys($info)) . '|', $info['version'], $info['download'] ?? '', $info['description'] ?? '', date('Y-m-d H:i:s', filemtime('modules/' . $module . '.php'))]);
        foreach ($info['settings'] ?? [] as $key => $descriptor) {
            if (!is_string($key)) { continue; }
            $parts = explode('|', is_array($descriptor) ? $descriptor[0] : $descriptor, 2);
            if (isset($parts[1])) { set_module_setting($key, $parts[1], $module); }
        }
        if (($module . '_install')() === false) { throw new RuntimeException('Bundled module installation failed.'); }
    } finally { $session = $previous; }
}

/**
 * The modules a fresh install activates unless the operator chooses none: 1.1.2's installer list
 * (`$recommended_modules` in installer.php at historical-source-1.1.2), limited to the bundled modules, and the modules
 * Phoenix 2:33 LLC built for the game that are on by default (gallery and lodgebook, below). 1.1.2's
 * installer pre-selected that list on a fresh install (installer_stage_8.php calls chooseRecommendedModules() unless
 * upgrading). Every bundled module from 1.1.2 or the archive is on it except game_fivesix and cities. haberdasher is on 1.1.2's list (after
 * grassyfield), so since maintenance task 26 a fresh install activates it too (Jim's decision of 2026-12-19). cities is
 * not: 1.1.2's installer left it out ("I don't think this is good for most people"), and a fresh install leaves it
 * installed and off, as game_fivesix (Jim's decision of 2026-12-20, maintenance task 28). gallery, not from 1.1.2, is
 * on it too: Jim Lunsford's own module, on by default (Jim's decisions of 2026-12-19 and 2026-12-20, maintenance
 * task 31). lodgebook is his too, and on by default (Jim's decision of 2026-12-25, maintenance task 87).
 * @return list<string>
 */
function resurrection_recommended_modules(): array {
    return ['cedrikspotions','crazyaudrey','dag','darkhorse','drinks','fairy','findgem','findgold',
        'foilwench','gallery','game_dice','game_stones','glowingstream','goldmine','haberdasher','lodgebook','lovers','outhouse',
        'racedwarf','raceelf','racehuman','racetroll','sethsong','specialtydarkarts','specialtymysticpower','specialtythiefskills'];
}

/**
 * Activate installed bundled modules through the module lifecycle API, inside the caller's open transaction, so one
 * failure leaves none of them active once the caller rolls back. Called only by the locked fresh install and by an
 * upgrade step that installs a module bundled after a release (maintenance task 26, upgrades/0011-haberdasher.php).
 * @param list<string> $modules
 */
function resurrection_activate_installed_modules(array $modules): void {
    $connection = $GLOBALS['dbinfo']['connection'];
    if (!$connection instanceof PDO || !$connection->inTransaction()) { throw new LogicException('Module activation needs the install transaction.'); }
    foreach ($modules as $module) {
        $GLOBALS['fresh_install_phase'] = 'activate-module:' . $module;
        if (!in_array($module, resurrection_bundled_modules(), true)) { throw new RuntimeException('Not a bundled module.'); }
        if (!resurrection_activate_module($module)) { throw new RuntimeException('Bundled module activation failed.'); }
    }
}
