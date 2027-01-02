<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__.'/player_mutation.php';
require_once __DIR__.'/../src/Http/SettingDescriptor.php';

/**
 * @return array<string,mixed> */
function resurrection_editor_module(string $module): array {
    if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $module) || !injectmodule($module, true)) throw new DomainException('Unknown module.');
    return get_module_info($module);
}

/**
 * @return array<string,string> */
function resurrection_settings_values(string $namespace, bool $lock=false): array {
    $rows = $namespace === 'core'
        ? db_query('SELECT setting,value FROM '.db_prefix('settings').' ORDER BY setting'.($lock?' FOR UPDATE':''),true)
        : db_query('SELECT setting,value FROM '.db_prefix('module_settings').' WHERE modulename=? ORDER BY setting'.($lock?' FOR UPDATE':''),true,[$namespace]);
    $values=[];
    foreach ($rows as $row) $values[$row['setting']]=$row['value'];
    return $values;
}

/**
 * @param array<string,array<string,mixed>> $schema
 * @param array<string,mixed> $values */
function resurrection_editor_context(array $schema, array $values): string {
    $contract=[]; $state=[];
    foreach ($schema as $key=>$descriptor) {
        unset($descriptor['label']);
        if (isset($descriptor['options'])) $descriptor['options']=array_keys($descriptor['options']);
        $contract[$key]=$descriptor;
        $state[$key]=$values[$key] ?? $descriptor['default'];
    }
    ksort($state); ksort($contract);
    return hash('sha256',json_encode([$contract,$state],JSON_THROW_ON_ERROR));
}

/** What a potion of Cedrik's gives, none of it below 0 (resurrection_settings_rules()). */
const RESURRECTION_CEDRIK_GAINS = ['charmgain', 'vitalgain', 'tempgain'];

/**
 * The pairs of settings whose first must not be above its second: [lowest, highest].
 * @return list<array{0:string,1:string}> */
function resurrection_settings_pairs(string $namespace): array {
    return match($namespace) {
        'cedrikspotions'=>[['minrand','maxrand']], 'findgold'=>[['mingold','maxgold']],
        // Cities' danger chance is never below its safe chance (its validatesettings hook's check, maintenance task 28).
        'cities'=>[['safechance','dangerchance']],
        'sethsong'=>[['mingold','maxgold'],['mingems','maxgems']], 'dag'=>[['bountymin','bountymax']],
        'core'=>[['mininterest','maxinterest'],['multibasemin','multibasemax'],['multislummin','multislummax'],['multithrillmin','multithrillmax'],['multisuimin','multisuimax']], default=>[]
    };
}

/**
 * Checks the state a save results in: the settings the operator changed ($changed; every one without it), and a rule between settings only when
 * it involves one of them, so a stored value nobody touched never stops a save (the core's settings since maintenance task 12, a module's
 * since task 78b). A page asks resurrection_game_settings_wrong() first, which says why beside each box; this is the guard under it.
 * @param array<string,array<string,mixed>> $schema
 * @param array<string,string> $values
 * @param list<string>|null $changed */
function resurrection_settings_rules(string $namespace,array $schema,array $values,?array $changed=null): void {
    $checks = static fn (string ...$keys): bool => $changed===null || array_intersect($keys,$changed)!==[];
    foreach ($schema as $key=>$descriptor) {
        if (!$checks($key)) continue;
        try {
            $value=$values[$key] ?? $descriptor['default'];
            // Historical core false defaults were stored as empty strings. POST remains strict 0/1.
            if ($namespace==='core' && $descriptor['type']==='bool' && $value==='') $value='0';
            \Resurrection\Http\SettingDescriptor::value($descriptor,$value);
        }
        catch (InvalidArgumentException $error) { throw new InvalidArgumentException('Invalid declared field: '.$key, $error->getCode(), $error); }
    }
    foreach (resurrection_settings_pairs($namespace) as [$low,$high]) {
        if (!$checks($low,$high)) continue;
        if ((float)($values[$low] ?? $schema[$low]['default'])>(float)($values[$high] ?? $schema[$high]['default'])) throw new DomainException('Reversed range.');
    }
    if ($namespace==='core') {
        $days=(int)($values['daysperday'] ?? $schema['daysperday']['default']);
        if ($checks('daysperday','gameoffsetseconds') && (int)($values['gameoffsetseconds'] ?? $schema['gameoffsetseconds']['default'])>86400/$days) throw new DomainException('Invalid day offset.');
        // The View PHP Source link accepts only an http or https URL (lib/source_link.php).
        require_once 'lib/source_link.php';
        if ($checks('sourceurl') && resurrection_valid_source_url((string)($values['sourceurl'] ?? $schema['sourceurl']['default']))===null) throw new InvalidArgumentException('Invalid source URL.');
    }
    if ($namespace==='cedrikspotions') {
        foreach (RESURRECTION_CEDRIK_GAINS as $key) if ($checks($key) && (int)($values[$key] ?? $schema[$key]['default'])<0) throw new DomainException('Negative effect.');
        if ($checks('random','randcost','minrand','maxrand') && ($values['random'] ?? $schema['random']['default'])==='1') {
            $cost=(int)($values['randcost'] ?? $schema['randcost']['default']);
            if ($cost<(int)($values['minrand'] ?? $schema['minrand']['default']) || $cost>(int)($values['maxrand'] ?? $schema['maxrand']['default'])) throw new DomainException('Invalid current random price.');
        }
    }
}

/**
 * Writes checked values inside the caller's transaction, against the rows read for it ($old): each value stored, each
 * change logged and the changesetting hook told. A new name for the main village or the inn moves everything stored at
 * the old one: accounts, and for the village companions and (Maintenance task 11) mounts.
 * @param array<string,string> $old
 * @param array<string,string> $patch */
function resurrection_settings_write(string $namespace,array $old,array $patch): void {
    global $session;
    require_once 'lib/gamelog.php';
    foreach ($patch as $key=>$value) {
        // As 1.1.2's configuration.php: a setting is logged, with its old and new value, and the changesetting
        // hook told, only when the submitted value differs from the stored one (or none is stored yet).
        $changed=!array_key_exists($key,$old) || (string)$old[$key]!=(string)$value;
        if ($namespace==='core') {
            if (in_array($key,['villagename','innname'],true) && isset($old[$key]) && $old[$key]!==$value) {
                db_query('UPDATE '.db_prefix('accounts').' SET location=? WHERE location=?',true,[$value,$old[$key]]);
                if ($session['user']['location']===$old[$key]) $session['user']['location']=$value;
                if ($key==='villagename') {
                    db_query('UPDATE '.db_prefix('companions').' SET companionlocation=? WHERE companionlocation=?',true,[$value,$old[$key]]);
                    // Maintenance task 11: a mount sold only in the main village stays sold there.
                    db_query('UPDATE '.db_prefix('mounts').' SET mountlocation=? WHERE mountlocation=?',true,[$value,$old[$key]]);
                }
            }
            savesetting($key,$value);
        } else set_module_setting($key,$value,$namespace);
        if (!$changed) continue;
        $label=$namespace==='core' ? 'core' : 'module(`5'.$namespace.'`@)';
        gamelog('`@Changed '.$label.' setting `^'.$key.'`@ from `#'.(string)($old[$key] ?? '').'`@ to `&'.(string)$value.'`0','settings');
        // Shipped callbacks perform DML only. No network or DDL callback is certified here.
        modulehook('changesetting',['module'=>$namespace,'setting'=>$key,'old'=>$old[$key] ?? '', 'new'=>$value],true);
    }
}

/**
 * The layout's locked settings (Phase 6 task 7; lib/settings.php, resurrection_locked_settings()): key => label. Only a
 * setting the game holds at one value may be declared locked.
 *
 * @param array<int|string,mixed> $layout
 * @return array<string,string> */
function resurrection_editor_locked(array $layout): array {
    $locked=[]; $held=resurrection_locked_settings();
    foreach ($layout as $key=>$declaration) {
        if (is_array($declaration)) $declaration=$declaration[0] ?? '';
        $parts=array_map('trim', explode(',', (string)$declaration));
        if (!is_string($key) || ($parts[1] ?? '')!=='locked') continue;
        if (!array_key_exists($key, $held)) throw new DomainException('A locked setting the game does not hold.');
        $locked[$key]=$parts[0];
    }
    return $locked;
}

/** Why a locked setting is locked, in one line for Game Settings. */
function resurrection_editor_locked_reason(string $key): string {
    return match ($key) {
        'requirevalidemail' => 'Locked off. Turn on account mail first: a sign-up confirms its address by a link the game mails, and the game sends account mail only while it is on.',
        default => 'Locked.',
    };
}

/**
 * The host guide section a locked setting's note links, online at this version's tag (Phase 6 task 16, R2;
 * lib/source_link.php), or null: [path, label, section].
 * @return array{0:string,1:string,2:string}|null */
function resurrection_editor_locked_doc(string $key): ?array {
    return match ($key) {
        'requirevalidemail' => ['docs/HOST-GUIDE.md', '"Mail" in the host guide', '11-mail'],
        default => null,
    };
}

/**
 * A bounded setting's range and why, in one line for Game Settings (Phase 6 task 8; lib/settings.php).
 * @param array<string,mixed> $descriptor */
function resurrection_editor_bounds_note(string $key, array $descriptor): string {
    $range='From '.(int)$descriptor['min'].' to '.(int)$descriptor['max'];
    return match ($key) {
        'LOGINTIMEOUT' => $range.' seconds (5 minutes to 1 day). Below that, players are signed out almost at once; above it, a closed browser stays signed in for days. A stored value outside the range is used as the nearest end of it.',
        'account_mail_hourly' => $range.' mails an hour (the default is 100). Many hosts cap mail at 100 to 500 an hour; past this limit account mail waits for the next hour. A stored value outside the range is used as the nearest end of it.',
        // Maintenance task 11: two settings the code read but the form never offered.
        'gravefightsperday' => $range.' (the default is 10). Below 1 the dead could never torment a soul for favor; above 100 it is no limit. A stored value outside the range is used as the nearest end of it.',
        'pvptimeout' => $range.' seconds (the default is 600, 10 minutes). Below a minute a second attacker can reach a player whose fight is still under way; above a day one attack shields a player for days. A stored value outside the range is used as the nearest end of it.',
        'signin_fail_pair' => $range.' failures (the default is 5). Below that, a few typos lock a player out; above it, one guesser gets many tries. A stored value outside the range is used as the nearest end of it.',
        'signin_fail_address' => $range.' failures (the default is 20). Below that, players who share an address lock each other out; above it, one address can guess at many names. A stored value outside the range is used as the nearest end of it.',
        'signin_fail_account' => $range.' failures (the default is 50). Kept high on purpose: below 20, anyone could keep a player out by failing on purpose. A stored value outside the range is used as the nearest end of it.',
        'signup_hourly' => $range.' sign-ups (the default is 5). One the game refuses once its form is in order counts too. Counted for the address the server sees, so behind a proxy every visitor shares one count. A stored value outside the range is used as the nearest end of it.',
        'comment_post_limit' => $range.' comments (the default is 6), in every section together. Moderators are not limited. A stored value outside the range is used as the nearest end of it.',
        'comment_post_window' => $range.' seconds (the default is 60). A stored value outside the range is used as the nearest end of it.',
        'linklevel' => $range.' (the default is 5). A stored value outside the range is used as the nearest end of it.',
        'mail_send_limit' => $range.' messages (the default is 10). The game\'s own mail is never limited. A stored value outside the range is used as the nearest end of it.',
        'mail_send_window' => $range.' seconds (the default is 600, 10 minutes). A stored value outside the range is used as the nearest end of it.',
        // Maintenance task 12: the ranges player mail always worked with, and mail kept at least a day.
        'mailsizelimit' => $range.' bytes (the default is 1024). 65535 bytes is the most a message holds. Player mail stops working while a value outside the range is stored.',
        'inboxlimit' => $range.' messages (the default is 50). Player mail stops working while a value outside the range is stored.',
        'oldmail' => $range.' days (the default is 14). Mail is always deleted after this many days: no value keeps it for good, and 0, which deleted all mail at the next run, is refused. 3650 days is ten years. A stored value outside the range is used as the nearest end of it.',
        default => $range.'.',
    };
}

/**
 * The object types whose modules' settings staff can change: the table and its ID column, the flag that opens them and, for the drinks, the
 * player's preference that does too, as in the drinks' own editor. 'page' is the thing's page, where they stand since maintenance task 81
 * (lib/editor_pages.php), a creature's since task 94, the thing's ID at its end.
 * @return array<string,array{id:string,access:int,pref?:array{0:string,1:string},page:string}> */
function resurrection_object_types(): array {
    return [
        'mounts'=>['id'=>'mountid','access'=>SU_EDIT_MOUNTS,'page'=>'mounts.php?op=edit&id='],
        'creatures'=>['id'=>'creatureid','access'=>SU_EDIT_CREATURES,'page'=>'creatures.php?op=edit&creatureid='],
        'companions'=>['id'=>'companionid','access'=>SU_EDIT_MOUNTS,'page'=>'companions.php?op=edit&id='],
        'drinks'=>['id'=>'drinkid','access'=>SU_EDIT_USERS,'pref'=>['canedit','drinks'],'page'=>'runmodule.php?module=drinks&act=editor&op=edit&drinkid='],
    ];
}

/** Stops whoever may not change this type's settings: they are for whoever may edit the thing itself, and nobody else. */
function resurrection_object_access(string $type): void {
    $object=resurrection_object_types()[$type] ?? null;
    if ($object===null) throw new DomainException('Unsupported object.');
    if (isset($object['pref']) && get_module_pref(...$object['pref'])) return;
    check_su_access($object['access']);
}

/**
 * What a module has stored for one thing, by the setting's name.
 * @return array<string,string> */
function resurrection_object_values(string $type,string $module,int $id,bool $lock=false): array {
    $values=[];
    foreach (db_query('SELECT setting,value FROM '.db_prefix('module_objprefs').' WHERE objtype=? AND objid=? AND modulename=? ORDER BY setting'.($lock?' FOR UPDATE':''),true,[$type,$id,$module]) as $row) $values[$row['setting']]=(string)$row['value'];
    return $values;
}

/**
 * The modules that have something to set for a thing of this type (prefs-<type>), by the name the list of modules has for them, for a page that
 * shows their settings with the thing (maintenance task 81): what the module declares, as its own settings' page has it, 'items' and 'schema'
 * (resurrection_module_settings_items()), or 'closed', why there is nothing to change here. A module that can't run now, or has nothing to set,
 * is left out, as is every one for whoever may not change these settings.
 * @return array<string,array{name:string,on:bool,closed:string,items:list<array{kind:string,key:string,text:string}>,schema:array<string,array<string,mixed>>}> */
function resurrection_object_modules(string $type): array {
    global $mostrecentmodule;
    require_once __DIR__.'/module_settings_page.php';
    resurrection_object_access($type);
    // Reading a module makes it the one that runs: the page's own is that again afterwards.
    $running=$mostrecentmodule ?? null;
    $found=[];
    foreach (db_query('SELECT modulename,formalname,active FROM '.db_prefix('modules').' WHERE infokeys LIKE ? ORDER BY formalname,modulename',true,['%|prefs-'.$type.'|%']) as $row) {
        $module=(string)$row['modulename'];
        $on=(int)$row['active']===1;
        $entry=['name'=>resurrection_module_named((string)$row['formalname'],$module),'on'=>$on,'closed'=>'','items'=>[],'schema'=>[]];
        if (!injectmodule($module,true)) {
            // Only staff who manage modules may look into one that is off (injectmodule()), as on its own settings' page.
            if (!$on && !resurrection_module_manager()) $found[$module]=['closed'=>(string)translate_inline("This module is turned off. Until it's on, only staff who manage modules can change what it has here.")]+$entry;
            continue;
        }
        $layout=get_module_info($module)['prefs-'.$type] ?? [];
        try {
            if (!is_array($layout)) throw new DomainException('Invalid declaration.');
            $declared=resurrection_module_settings_items($layout,\Resurrection\Http\SettingDescriptor::declare($layout),$entry['name']);
        } catch (DomainException $error) {
            \Resurrection\Http\FailureLog::record($error);
            $found[$module]=['closed'=>(string)translate_inline("This module declares a setting that this page can't show. The PHP error log says why.")]+$entry;
            continue;
        }
        if ($declared['schema']!==[]) $found[$module]=$declared+$entry;
    }
    $mostrecentmodule=$running;
    return $found;
}

/**
 * Stores what was changed of a module's settings for one thing, inside the caller's transaction, with one line in the game log.
 * @param array<string,string> $patch */
function resurrection_object_settings_write(string $type,string $module,int $id,array $patch): void {
    require_once 'lib/gamelog.php';
    foreach ($patch as $key=>$value) set_module_objpref($type,$id,$key,$value,$module);
    gamelog('Changed '.$module.' preferences for '.$type.' '.$id,'settings');
}

/** A thing's page, open at a module's line. */
function resurrection_object_settings_page(string $type,int $id,string $module): string {
    $page=(resurrection_object_types()[$type]['page'] ?? '').$id;
    return preg_match('/\A[a-z][a-z0-9_]*\z/',$module)===1 ? $page.'&open='.$module.'#module-'.$module : $page;
}

/**
 * An old address of a module's settings for a mount, a companion, a drink or a creature, which had a page of their own until maintenance task 81
 * (a creature's until task 94): to look, it
 * leads to the thing's page, at that module's line, by a 303. A form that was open on the old page is refused, with the way back.
 * @param array{0:string,1:string} $way [label, address] */
function resurrection_object_settings_moved(string $type,int $id,string $module,array $way): never {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') {
        resurrection_require_post();
        resurrection_refuse_action(409,'Expired or repeated action.',$way);
    }
    resurrection_done_go(resurrection_object_settings_page($type,$id,$module));
}

/**
 * A module's settings for one thing stand on the thing's own page (maintenance task 81, a creature's since task 94): whoever
 * asks for the form by its old name (module_objpref_edit(), lib/modules.php) gets the way there.
 */
function resurrection_object_editor(string $type,string $module,int $id): void {
    if (!isset(resurrection_object_types()[$type])) throw new DomainException('Unsupported object.');
    require_once __DIR__.'/staff_parts.php';
    rawoutput(resurrection_staff_links([[(string)translate_inline('Change it on its own page'),resurrection_object_settings_page($type,$id,$module)]]));
}
