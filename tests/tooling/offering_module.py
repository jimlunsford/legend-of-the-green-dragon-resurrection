"""A module that offers Moderation a staff page of its own and a record of it, through the hook moderatepages (docs/MODULE-AUTHOR-GUIDE.md, section 8).

It stands for a host's, in the tests of what the game makes of one: The Crier's Board's module did this until maintenance task 101 took it away. How many reports
wait on it is a setting, and its two pages are the smallest that a module can have: the flag asked for, the staff's frame, the way out, and a line.
"""
NAME = 'resurrectionoffersfixture'
PAGE = f'runmodule.php?module={NAME}&op=staff'
RECORD = PAGE + 'audit'
CALLED, TITLE, RECORD_TITLE = "The Fixture's Notes", "Fixture's Reports", "Fixture's Record"
# What its pages say.
LINE, RECORD_LINE = 'What was reported on the fixture.', 'What was taken down from the fixture.'
WAITING = 'fixture_offers_open'
CODE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>"The Fixture's Notes",'version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if ($hook==='moderatepages') $args['NAME'] = ['name'=>"The Fixture's Notes",'link'=>'runmodule.php?module=NAME&op=staff','audit'=>'runmodule.php?module=NAME&op=staffaudit','open'=>(int)getsetting('fixture_offers_open','0')];
	return $args;
}
function NAME_run(){
	$audit = httpget('op')==='staffaudit';
	check_su_access($audit ? SU_AUDIT_MODERATION : SU_EDIT_COMMENTS);
	require_once 'lib/superusernav.php';
	require_once 'lib/staff_parts.php';
	superusernav();
	page_header($audit ? "Fixture's Record" : "Fixture's Reports");
	resurrection_staff_way_out($audit ? 'moderate.php?op=audit' : 'moderate.php', $audit ? 'Moderation Record' : 'Moderation');
	rawoutput(resurrection_staff_note($audit ? 'What was taken down from the fixture.' : 'What was reported on the fixture.'));
	page_footer();
}
""".replace('NAME', NAME)


def install(root, query):
    """Its file in the tree, and its rows, turned off."""
    with (root / 'modules' / f'{NAME}.php').open('x') as out:
        out.write(CODE)
    query('INSERT INTO modules (modulename,formalname,category,active,version) VALUES (?,?,?,0,?)', [NAME, CALLED, 'Tests', '1'])
    query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,'moderatepages',?,50,'')", [NAME, NAME + '_dohook'])


def uninstall(root, query):
    (root / 'modules' / f'{NAME}.php').unlink(missing_ok=True)
    for table in ('module_hooks', 'modules'):
        query(f'DELETE FROM {table} WHERE modulename=?', [NAME])
    query('DELETE FROM settings WHERE setting=?', [WAITING])


def turn(query, active):
    query('UPDATE modules SET active=? WHERE modulename=?', [int(active), NAME])


def waiting(query, count):
    query('REPLACE INTO settings (setting,value) VALUES (?,?)', [WAITING, str(count)])
