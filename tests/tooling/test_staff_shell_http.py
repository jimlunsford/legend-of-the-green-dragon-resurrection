"""The staff shell and its navigation over HTTP (Maintenance task 13; docs/history/maintenance/MAINT13-20261202.md).

Every page only staff can open renders in one staff shell: the game's header with a Staff mark and the Mail control and
no character panel; a side navigation (Staff home; Players, World, Game and Records; Back to the Game) that lists only
the entries the account's flags allow, the current one marked; the page's own links in a "This page" section above its
content; and the game's own footer. Game pages keep the player frame. These tests take the staff member's path: they
sign in through the home page's form, press the actual links (the village's Staff home, the shell's entries, the pages'
own links) and follow every redirect by its Location header. Each fails at b2780d0, where staff pages wear the player
frame and the Grotto holds the links, and passes with the task.

tests/fixtures/staff-links-b2780d0.json is what b2780d0 offered: one page of each kind (kind()) that an administrator and
a moderator reached by links from the Grotto, each with the path of addresses that reached it and its navigation links
(address, hotkey, label), recorded by crawl() on b2780d0 on a fresh install with this class's administrator, moderator
and player, its petition and its modules (docs/history/maintenance/MAINT13-20261202.md, "The record of b2780d0's links"). Addresses are
compared as normal() gives them: the game's c= counter dropped and this class's own rows named ({player}, {petition}).

The test of each entry from each page presses every entry a page shows, one after another, from that page: before each
press the account's kept navigation is put back to what the page itself stored when it rendered, as the staff member's
own tab still showing the page would send it. Every other step is a real request.

As test_game_settings_http.py, the server runs on a symlinked copy of the tree with its own configuration file, on the
installed test database the shard's install left, with mail going to a capture. The class removes the accounts and the
petition it made and puts back the two modules it turned on.

On a phone the navigation is a Menu, a <details> element that opens with no script. CI runs no browser, so the width
of each staff page at 390 and the Menu with scripts off are checked by tests/browser/staff_shell.py, a local check whose
results are in the evidence doc; test_ui_template.py checks the markup and the stylesheet rules it rests on.
"""
import collections
import hashlib
import html
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
import urllib.parse

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_output  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ADMIN as FIXTURE_ADMIN, ERROR, text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402

PASSWORD = 'Synthetic staff shell password'
ADMIN, MODERATOR, PLAYER = 'StaffShellAdmin', 'StaffShellModerator', 'StaffShellPlayer'
# The translator flag, which the installer's administrator (and so ADMIN) lacks, opens the one page of the inventory ADMIN
# cannot: Texts to Translate (Untranslated texts until maintenance task 82b).
TRANSLATOR = 'StaffShellTranslator'
FIXTURE = ROOT / 'tests' / 'fixtures' / 'staff-links-b2780d0.json'
# Turned on for the class (the fresh install leaves them off): their superuser hook gives the Module editors entries
# (maintenance task 32: Thornquill's Gallery's Mottos and Links, "Profiles" until maintenance task 76; maintenance task 87: The Lodge's Book's Lodge Names).
MODULES = ('dag', 'drinks', 'gallery', 'lodgebook')
# Every script only staff can open (MAINT8A's inventory); runmodule.php only for a module's admin pages.
STAFF = {'superuser.php', 'user.php', 'viewpetition.php', 'moderate.php', 'bios.php', 'donators.php', 'untranslated.php',
         'titleedit.php', 'creatures.php', 'taunt.php', 'masters.php', 'mounts.php', 'companions.php', 'weaponeditor.php',
         'armoreditor.php', 'badword.php', 'modules.php', 'configuration.php', 'referers.php', 'stats.php', 'gamelog.php',
         'looteditor.php', 'runmodule.php'}
# Links the crawl never presses: every one that changes something, and the pages that are not a staff page's view.
SKIP = re.compile(r'op=(del|delete|save|saveban|delban|special|savemodule|lasthit|activate|deactivate|install|uninstall|mass|'
                  r'reinstall|webcron_|accountmail_|confirm|keepalive|newsdelete|repair|close|mark|status|addbounty|cleanup|'
                  r'closebounty|grant|rebuild|setstat|block|unblock)|logout|setnewday|fixnavs|\bsubop=|commentid|removecomment|'
                  r'massmod|translatortool', re.I)
# Another row's address: only this class's own rows are followed.
OTHER_ROW = re.compile(r'(?:\A|[?&])(?:userid|char|returnpetition)=[0-9]|\Aviewpetition\.php\?(?:.*&)?id=[0-9]')
# A kind of page is its script and its parameters' names, with the values of these (a module's, only for runmodule.php).
KEEP = {'op', 'act', 'manage', 'admin'}
# The shell's entries, in its order (lib/staff_shell.php): (id, group, label, address, flag). No flag: every staff
# account. The Module editors (World) follow World's entries; Loot is listed only where looteditor.php exists.
ENTRIES = [
    ('home', None, 'Staff Home', 'superuser.php', None),
    ('accounts', 'Players', 'Accounts', 'user.php', 'SU_EDIT_USERS'),
    ('bans', 'Players', 'Bans', 'user.php?op=removeban', 'SU_EDIT_USERS'),
    ('petitions', 'Players', 'Petitions, {waiting} waiting', 'viewpetition.php', 'SU_EDIT_PETITIONS'),
    # One entry since maintenance task 99, with how many reports wait: Bios, Mottos and Links and Moderation Record are its tabs. Who has the record's flag alone gets it too, leading
    # to the record (test_moderation_pages_http.py); each of this class's accounts that has that flag has the other.
    ('moderation', 'Players', 'Moderation, {reported} reported', 'moderate.php', 'SU_EDIT_COMMENTS'),
    ('donators', 'Players', 'Contributor Points', 'donators.php', 'SU_EDIT_DONATIONS'),
    ('motd', 'Players', 'Message of the Day', 'motd.php', 'SU_POST_MOTD'),
    ('creatures', 'World', 'Creatures', 'creatures.php', 'SU_EDIT_CREATURES'),
    ('masters', 'World', 'Masters', 'masters.php', 'SU_EDIT_CREATURES'),
    ('weapons', 'World', 'Weapons', 'weaponeditor.php', 'SU_EDIT_EQUIPMENT'),
    ('armor', 'World', 'Armor', 'armoreditor.php', 'SU_EDIT_EQUIPMENT'),
    ('loot', 'World', 'Loot', 'looteditor.php', 'SU_EDIT_ITEMS'),
    ('mounts', 'World', 'Mounts', 'mounts.php', 'SU_EDIT_MOUNTS'),
    ('companions', 'World', 'Companions', 'companions.php', 'SU_EDIT_MOUNTS'),
    ('titles', 'World', 'Titles', 'titleedit.php', 'SU_EDIT_USERS'),
    ('taunts', 'World', 'Taunts', 'taunt.php', 'SU_EDIT_CREATURES'),
    ('badwords', 'World', 'Rude Words', 'badword.php', 'SU_EDIT_COMMENTS'),
    ('settings', 'Game', 'Settings', 'configuration.php', 'SU_EDIT_CONFIG'),
    ('modules', 'Game', 'Modules', 'modules.php', 'SU_MANAGE_MODULES'),
    ('webcron', 'Game', 'Web Maintenance', 'configuration.php?op=webcron', 'SU_EDIT_CONFIG'),
    ('accountmail', 'Game', 'Account Mail', 'configuration.php?op=accountmail', 'SU_EDIT_CONFIG'),
    # "Untranslated texts" until maintenance task 82b.
    ('untranslated', 'Game', 'Texts to Translate', 'untranslated.php', 'SU_IS_TRANSLATOR'),
    ('gamelog', 'Records', 'Game Log', 'gamelog.php', 'SU_EDIT_CONFIG'),
    ('stats', 'Records', 'Numbers', 'stats.php', 'SU_EDIT_CONFIG'),
    ('referers', 'Records', 'Referring Sites', 'referers.php', 'SU_EDIT_CONFIG'),
    ('back', None, 'Back to the Game', 'village.php', None),
]
# Pages titled other than their entry: Staff Chat, Staff Home's own page since maintenance task 14 (Staff Home is marked).
TITLES = {'superuser.php?op=chat': 'Staff Chat', 'untranslated.php?op=text&ns=staffshell&text=' + hashlib.sha256(b'A text that waits here.').hexdigest()[:32]: 'One Text'}
# Pages that belong to another of the staff's, with their way out beside the title (maintenance task 74): (address, label).
WAYS = {'superuser.php?op=chat': ('superuser.php', 'Staff Home'), 'stats.php?op=graph': ('stats.php', 'Numbers')}
# Moderation's tabs (maintenance task 99), by what each says, and the addresses of the pages that were two until then, which lead to the third.
TABS = {'moderate.php': 'Reported', 'moderate.php?op=said': 'Everything Said', 'moderate.php?op=pages': "Players' Pages", 'moderate.php?op=audit': 'Record'}
OLD_PAGES = ('bios.php', 'bios.php?op=mottos')
WAYOUT = re.compile(r'<a class="rz-wayout" href="([^"]*)"[^>]*>.*?<span class="rz-wayout-label">([^<]*)</span></a>', re.S)
# The two module admin pages, as their modules' superuser hooks add them (SU_EDIT_USERS), and their pages' titles.
BOUNTIES = 'runmodule.php?module=dag&manage=true'
# A text the translator's pages have, waiting in a part of this file's own (maintenance task 82b).
WAITS = ('staffshell', 'A text that waits here.')
TEXT = 'untranslated.php?op=text&ns=staffshell&text=' + hashlib.sha256(WAITS[1].encode()).hexdigest()[:32]
# "Dag's Bounty Lists" until maintenance task 82b.
MODULE_EDITORS = [('Bounties', BOUNTIES),
                  # "Drink Editor" until maintenance task 81.
                  ('Drinks', 'runmodule.php?module=drinks&act=editor'),
                  # Maintenance task 87: The Lodge's Book (on by default) lists its staff Lodge Names page.
                  ('Lodge Names', 'runmodule.php?module=lodgebook&op=names')]
# What the addresses of the three had at their end, as the record has them, until maintenance tasks 89b (the drinks' entry) and 91; nothing reads it.
UNREAD = '&admin=true'
# The flag each Module editors entry needs: the superuser hook's own check (Dag's and the drink editor's, SU_EDIT_USERS).
MODULE_EDITOR_FLAGS = {'runmodule.php?module=lodgebook&op=names': 'SU_EDIT_COMMENTS'}
# The links superusernav() added at b2780d0, which fold into Staff home and Back to the Game, keeping their addresses.
FOLDED = {('superuser.php', 'Return to the Grotto'): 'home', ('village.php', 'Return to the Mundane'): 'back'}
# Links to the modules admitted after b2780d0, which the record could not hold (maintenance task 26: Deimos' Haberdashery,
# the 25th bundled module; maintenance task 28: Multiple Cities, the 26th, installed off; maintenance task 31: Thornquill's
# Gallery, the 27th, Jim Lunsford's own; maintenance task 39: The Crier's Board, the 28th, his own, installed off;
# maintenance task 87: The Lodge's Book, the 29th, his own): their
# settings links in each Settings page's module list, after the record's, in the list's order (category, then name).
# Each must be there; the page's other links are compared with the record's as before.
ADMITTED = re.compile(r'[?&]module=(?:haberdasher|cities|gallery|criersboard|lodgebook)(?:&|\Z)')
# Links whose number and labels follow the database's rows (other tests' rows too): the gamelog's pages and categories,
# the petition list's pages.
DATA = re.compile(r'\A(?:gamelog\.php\?(?:cat|start)=|viewpetition\.php\?page=)')
# Pages the record reached at an address no link offers any more, reached at the address that shows them now (the old address
# still opens the same page): the Game Log's first page (maintenance task 17); Numbers' totals and who brings players, both on
# the page itself, and Referring Sites in its own order (task 74).
MOVED = {'stats.php?op=stats': 'stats.php', 'stats.php?op=referers': 'stats.php', 'gamelog.php?start=0': 'gamelog.php', 'referers.php?sort=': 'referers.php',
         # The record's first page, which its Refresh had with start=0 (task 75).
         'user.php?op=debuglog&userid={player}&start=0&returnpetition={petition}': 'user.php?op=debuglog&userid={player}&returnpetition={petition}',
         # A new creature's page, which its own "Creature properties" had without a number (task 80); the old address still opens it.
         'creatures.php?op=edit&creatureid=': 'creatures.php?op=add&level=1',
         # Every bounty, whose address carried an order that says nothing any more, and "Return to Bounty Home", the page itself (task 82b).
         BOUNTIES + '&op=viewbounties&type=1&sort=1&dir=1': BOUNTIES + '&op=viewbounties&type=1', BOUNTIES + '&op=bounties': BOUNTIES,
         # The bios are on Players' Pages, and the talk on Everything Said, tabs of Moderation (task 99).
         'bios.php': 'moderate.php?op=pages', 'moderate.php': 'moderate.php?op=said'}
# Links that left This page on the records' pages (maintenance task 74; none of them has any left), each with what does its work
# now: an entry of the staff's menu, which opens the page anew; a link of the page's own, and what it says; an order of
# Referring Sites' choice; or a part of the page itself, by its heading.
REPLACED = {
    'gamelog.php?start=0': ('entry', 'gamelog.php'),
    'referers.php?sort=': ('entry', 'referers.php'),
    'referers.php?sort=count+DESC': ('order', 'count DESC', 'Most visits first'),
    'referers.php?sort=uri': ('order', 'uri', 'By site and address'),
    'referers.php?sort=last+DESC': ('order', 'last DESC', 'Most recently seen first'),
    'referers.php?op=rebuild': ('link', 'referers.php?op=rebuild', 'Sort'),
    'stats.php?op=stats': ('entry', 'stats.php'),
    'stats.php?op=referers': ('part', 'Who Brings Players'),
    'stats.php?op=graph': ('link', 'stats.php?op=graph', 'Every Day'),
}
# The links that left This page on Accounts' pages (maintenance task 75; none of them has any left), each with what does its work now:
# an entry of the staff's menu; a link in the page, and what it says; the way out beside the title; or the way out of the page that
# is this one's way out. The bans' two are where the menu's Bans leads, on This page there, and the record's Refresh is the
# browser's own: its address still opens the page.
ACCOUNT_PAGES = re.compile(r'\Auser\.php(?:\Z|\?op=(?:edit|debuglog)&)')
ACCOUNT = 'user.php?op=edit&userid={player}&returnpetition={petition}'
PETITION = 'viewpetition.php?op=view&id={petition}'
ACCOUNT_LINKS = {
    'user.php?op=setupban': ('entry', 'user.php?op=removeban'),
    'user.php?op=removeban': ('entry', 'user.php?op=removeban'),
    'user.php?op=setupban&userid={player}': ('link', 'Ban'),
    'user.php?op=debuglog&userid={player}&returnpetition={petition}': ('link', 'Debug Log'),
    'user.php?op=debuglog&userid={player}&start=0&returnpetition={petition}': ('itself',),
    'user.php?op=repair&userid={player}&returnpetition={petition}': ('link', 'Repair'),
    # The player's page is a paper since maintenance task 98: its address is whose it is and nothing else.
    'bio.php?char={player}&ret=' + urllib.parse.quote('/' + ACCOUNT, safe=''): ('link', 'Their Page', 'bio.php?char={player}'),
    f'donators.php?op=add1&name={PLAYER}&ret=' + urllib.parse.quote('/' + ACCOUNT, safe=''): ('link', 'Contributor Points'),
    ACCOUNT: ('way',),
    PETITION: ('way',),
}
# The links that left This page on moderation's pages (maintenance task 76; none of them has any left), each with what does its work
# now: an entry of the staff's menu, one of Moderation's tabs (maintenance task 99), or a place of the choice "Where" on Everything Said, and its name there. The other tabs have no such
# choice: its places are where the tab leads. A link whose own page it is is that page's entry, or the browser's own
# reload.
MODERATION_PAGES = re.compile(r'\A(?:moderate|bios)\.php(?:\Z|\?)')
MODERATION_LINKS = {'moderate.php': ('entry', 'moderate.php'), 'bios.php': ('tab', 'moderate.php?op=pages'), 'moderate.php?op=audit': ('tab', 'moderate.php?op=audit')} | {
    'moderate.php?area=' + area: ('place', area, name) for area, name in (
        ('village', 'Degolburg Square'), ('superuser', 'Staff Chat'), ('shade', 'Land of the Shades'), ('grassyfield', 'Grassy Field'), ('inn', "The Boar's Head Inn"), ('motd', 'MotD'),
        ('veterans', 'Veterans Club'), ('hunterlodge', "Hunter's Lodge"), ('gardens', 'Gardens'), ('waiting', 'Clan Hall Waiting Area'))}
# The links that left This page on the petitions' pages, the bans' and Contributor Points' (maintenance task 77; none of them has any left),
# each with what does its work now: an entry of the staff's menu, which opens the page anew; a link of the page's own, its address and
# what it says; a span of the bans' choice, by its value and its name there; the way out beside the title; or the page itself.
CASE_PAGES = re.compile(r'\A(?:viewpetition|donators)\.php(?:\Z|\?)|\Auser\.php\?op=(?:setupban|removeban)')
BANNED = 'user.php?op=setupban&userid={player}'
# The one module's settings page the record has.
FIVE_SIXES = 'configuration.php?op=modulesettings&module=game_fivesix'
FROM_PETITION = f'donators.php?op=add1&name={PLAYER}&ret=' + urllib.parse.quote('/' + PETITION, safe='')
CASE_LINKS = {
    'viewpetition.php': {'viewpetition.php': ('entry', 'viewpetition.php')},
    'donators.php': {},
    PETITION: {
        PETITION + '&viewpageinfo=1': ('link', PETITION + '&viewpageinfo=1', 'Show It'),
        PETITION: ('link', PETITION, 'Hide It'),
        'viewpetition.php': ('way',),
        'bio.php?char={player}&ret=' + urllib.parse.quote('/' + PETITION, safe=''): ('link', 'bio.php?char={player}', 'Their Page'),
        ACCOUNT: ('link', ACCOUNT, 'Their Account'),
        FROM_PETITION: ('link', FROM_PETITION, 'Contributor Points'),
        # From the page with the details the address had them too; it leads back to the petition now.
        FROM_PETITION + urllib.parse.quote('&viewpageinfo=1', safe=''): ('link', FROM_PETITION, 'Contributor Points'),
    },
    FROM_PETITION: {PETITION: ('way',)},
    'user.php?op=removeban': {
        'user.php?op=setupban': ('act', 'user.php?op=setupban', 'Add a Ban'),
        'user.php?op=removeban': ('entry', 'user.php?op=removeban'),
        'user.php?op=removeban&duration=forever': ('span', '', 'Every Ban'),
        **{f'user.php?op=removeban&duration={span.replace(" ", "+")}': ('span', span, f'Ending within {span}') for span in ('1 week', '2 weeks', '3 weeks', '4 weeks', '2 months', '3 months', '4 months', '5 months', '6 months', '1 year', '2 years', '4 years')},
    },
    'user.php?op=setupban': {'user.php?op=setupban': ('itself',), 'user.php?op=removeban': ('way',)},
    # From an account the way out is that account; the list, whose title has "Add a Ban" beside it, is the menu's.
    BANNED: {'user.php?op=setupban': ('entry', 'user.php?op=removeban'), 'user.php?op=removeban': ('entry', 'user.php?op=removeban')},
}
# The links that left This page on Modules, Web Maintenance, Account Mail and a module's settings (maintenance task 78b; none of them has any
# left), each with what does its work now: a list of the choice "Show" on Modules, and its name there (how many it has is after it); an
# entry of the staff's menu; or, for a module's settings, its row on Settings, and the way in to it on Modules' own list. On a module's own
# page the way out leads to that list.
MODULE_PAGES = re.compile(r'\A(?:modules\.php(?:\Z|\?)|configuration\.php\?)')
MODULE_LINKS = {
    'modules.php': ('list', 'modules.php?show=uninstalled', 'Not installed'),
    **{'modules.php?cat=' + kind.replace(' ', '%20'): ('list', 'modules.php?cat=' + kind.replace(' ', '%20'), kind) for kind in ('Darkhorse Game', 'Forest', 'Forest Specials', 'Inn', 'Races', 'Specialties')},
    **{address: ('entry', address) for address in ('configuration.php', 'configuration.php?op=webcron', 'configuration.php?op=accountmail')},
}
CASE_LINKS[PETITION + '&viewpageinfo=1'] = CASE_LINKS[PETITION]
CASE_LINKS['user.php?op=removeban&duration=1+week'] = CASE_LINKS['user.php?op=removeban']
CHIP = re.compile(r"<a class='rz-filter-chip' href=\"([^\"]*)\"[^>]*>([^<]*)</a>")
# The links that left This page on Creatures, Masters, Weapons and Armor (maintenance task 80) and on Mounts, Companions and Drinks (task 81; none of them has any left; the levels' and the
# dragon kills' links were chips of the page's filter from task 16 until then), each with what does its work now: the gold button beside
# the list's title; a level or a set of the list's choice, by its value and its words there (a level's how many it has, which follow the
# rows, left out); an entry of the staff's menu; the way out of a new thing's page; or that page itself.
EDITOR_PAGES = re.compile(r'\A(?:creatures|masters|weaponeditor|armoreditor|mounts|companions|titleedit|taunt|badword)\.php(?:\Z|\?)|\Arunmodule\.php\?module=(?:drinks&act=editor|dag&manage=true)')
SETS = {n: 'No dragon kills' if n == 0 else '1 dragon kill' if n == 1 else f'{n} dragon kills' for n in range(14)}
EDITOR_LINKS = {}
for _list in ('creatures.php', 'creatures.php?level=1'):
    EDITOR_LINKS[_list] = {'creatures.php?op=add&level=1': ('act', 'Add One'), **{f'creatures.php?level={n}': ('choice', str(n), str(n)) for n in range(1, 19)}}
for _new in ('creatures.php?op=add&level=1', 'creatures.php?op=edit&creatureid='):
    EDITOR_LINKS[_new] = {'creatures.php?level=1': ('way',), 'creatures.php?op=edit&creatureid=': ('itself',), 'creatures.php?op=add&level=1': ('itself',)}
EDITOR_LINKS['masters.php'] = {'masters.php': ('entry',), 'masters.php?op=edit&id=0': ('act', 'Add One')}
EDITOR_LINKS['masters.php?op=edit&id=0'] = {'masters.php': ('way',)}
for _editor in ('weaponeditor.php', 'armoreditor.php'):
    for _list in (_editor, _editor + '?level=0'):
        EDITOR_LINKS[_list] = {f'{_editor}?op=add&level=0': ('act', 'Add One'), **{f'{_editor}?level={n}': ('choice', str(n), words) for n, words in SETS.items()}}
    EDITOR_LINKS[f'{_editor}?op=add&level=0'] = {f'{_editor}?level=0': ('way',), f'{_editor}?op=add&level=0': ('itself',)}
# The new thing's page of these three had "Add a mount" and the like too, which opened it again.
for _list, _add in (('mounts.php', 'mounts.php?op=add'), ('companions.php', 'companions.php?op=add'), (MODULE_EDITORS[1][1], MODULE_EDITORS[1][1] + '&op=add')):
    EDITOR_LINKS[_list] = {_add: ('act', 'Add One')}
    EDITOR_LINKS[_add] = {_list: ('way',), _add: ('itself',)}
# Maintenance task 82: "Reset Users Titles", in plain words since task 17, is "Give" in a row of its own, and the lists' own links are the entry.
EDITOR_LINKS['titleedit.php'] = {'titleedit.php?op=add': ('act', 'Add One'), 'titleedit.php': ('entry',), 'titleedit.php?op=reset': ('row', 'Give', 'Give every player their title again')}
EDITOR_LINKS['titleedit.php?op=add'] = EDITOR_LINKS['titleedit.php?op=reset'] = {'titleedit.php': ('way',)}
EDITOR_LINKS['taunt.php'] = {'taunt.php?op=edit': ('act', 'Add One')}
EDITOR_LINKS['taunt.php?op=edit'] = {'taunt.php': ('way',)}
EDITOR_LINKS['badword.php'] = {'badword.php': ('entry',)}
# Maintenance task 82b: View All, View Open and View Closed Bounties, chips on the page since task 20, are the lists of "Show" in the find of
# Bounties, "Refresh List" and "Return to Bounty Home" are the entry, and the orders are gone: each list has the newest first.
_bounties = lambda type_, sort=1, dir_=1: BOUNTIES + f'&op=viewbounties&type={type_}&sort={sort}&dir={dir_}'
for _page in (BOUNTIES, _bounties(1), BOUNTIES + '&op=bounties'):
    EDITOR_LINKS[_page] = {BOUNTIES: ('entry',), BOUNTIES + '&op=bounties': ('entry', BOUNTIES),
                           **{_bounties(n): ('show', n, words) for n, words in (('1', 'All'), ('2', 'Open'), ('3', 'Closed'))}, **{_bounties(1, sort, 2 if sort == 1 else 1): ('newest',) for sort in range(1, 9)}}

ITEM = (r'<a href="(?P<href>[^"]*)"(?P<pre>[^>]*?)class="rz-navitem nav"(?P<post>[^>]*)><span class="rz-key" aria-hidden="true">'
        r'(?P<key>[^<]*)</span><span class="rz-navlabel">(?P<label>.*?)</span></a>')
STAFFNAV = re.compile(r'<h2 class="rz-staffnav-head">(?P<head>.*?)</h2>|<h3 class="rz-staffnav-sub">(?P<sub>.*?)</h3>|' + ITEM, re.S)
NEWDAY = re.compile(r'<span class="rz-newday">(Next new day in [0-9]+h [0-9]+m)</span>')
PAGEGEN = re.compile(r'<span class="rz-pagegen">(Page gen: [0-9.]+s / [0-9]+ queries \([0-9.]+s\), Ave: [0-9.]+s - [0-9.]+/[0-9.]+)</span>')


def normal(href, ids=None):
    """A link's address as the tests compare it: entities decoded, the game's c= counter dropped (also inside a ret=
    address, which carries the page it came from), and the ids of the class's own rows named: `ids` maps a parameter
    to {value: name} ('id' only on viewpetition.php)."""
    href = html.unescape(href)
    script, _, query = href.partition('?')
    parts = []
    for part in query.split('&') if query else []:
        name, equals, value = part.partition('=')
        if name == 'c' and re.fullmatch(r'[0-9]+-[0-9]{6}', value):
            continue
        if name == 'ret' and value:
            value = urllib.parse.quote(normal(urllib.parse.unquote_plus(value), ids), safe='')
        elif ids and (name != 'id' or script.endswith('viewpetition.php')) and value in ids.get(name, {}):
            value = ids[name][value]
        parts.append(name + equals + value)
    return script + ('?' + '&'.join(parts) if parts else '')


# A module's staff pages, among all of runmodule.php's (until maintenance task 91 by the admin=true in their addresses).
MODULE_STAFF = re.compile(r'module=(?:drinks&act=editor|dag&manage=true|lodgebook&op=names)(?:&|\Z)')


def kind(address):
    """The kind of page an address opens: its script and its parameters' names, with the values that choose a view."""
    script, _, query = address.partition('?')
    names = []
    for part in query.split('&') if query else []:
        name, _, value = part.partition('=')
        names.append(f'{name}={value}' if name in KEEP or (name == 'module' and script == 'runmodule.php') else name)
    return script + '?' + '&'.join(sorted(names))


def follows(address):
    """Whether the crawl presses a link: a staff page's view, never an action, and never another row's page."""
    script = address.split('?')[0]
    if script not in STAFF or SKIP.search(address) or OTHER_ROW.search(address):
        return False
    return script != 'runmodule.php' or MODULE_STAFF.search(address) is not None


# The mail, the Message of the day, the petition and the help: outside the game's navigation.
PAPER = re.compile(r'(?:mail|motd|petition)\.php(?:[?#]|\Z)')


def section(body, start):
    """The markup of the element that opens with `start` up to its own </nav>, or ''."""
    at = body.find(start)
    return '' if at < 0 else body[at:body.index('</nav>', at) + len('</nav>')]


def items(markup, ids=None):
    """The navigation links in `markup`, in order: {address, href, key, label, current, popup}. popup: it leads out of the game's
    navigation, to a window or, since maintenance task 70, to a paper in the same tab."""
    return [{'address': normal(m['href'], ids), 'href': html.unescape(m['href']), 'key': m['key'], 'label': text(m['label']).strip(),
             'current': 'aria-current="page"' in m['post'], 'popup': 'data-rz-popup' in m['post'] or PAPER.match(m['href']) is not None}
            for m in re.finditer(ITEM, markup, re.S)]


def map_items(body, ids=None):
    """The village's links, as items() gives them: since maintenance task 56 they are its map's, in the map's order."""
    nav = ''.join(re.findall(r'<nav class="rz-map".*?</nav>', body, re.S))
    return [{'address': normal(href, ids), 'href': html.unescape(href), 'key': ''.join(re.findall(r'<span class="rz-key" aria-hidden="true">([^<]*)</span>', inside)),
             'label': text(re.sub(r'(?s)<span class="rz-key".*?</span>|<small>.*?</small>', '', inside)).strip(), 'current': False, 'popup': 'data-rz-popup' in rest or PAPER.match(href) is not None}
            for href, rest, inside in re.findall(r'<a (?:class="[^"]*" )?href="([^"]*)"([^>]*)>(.*?)</a>', nav, re.S)]


def staff_nav(body, ids=None):
    """The shell's navigation: [(group, sub, label, address, key, current)] in order."""
    markup = section(body, '<nav class="rz-staffnav"')
    # Back to the Game is in its own block after the groups (a translator's T link before it).
    back = markup.find('<div class="rz-staffnav-back">')
    group, sub, found = None, None, []
    for m in STAFFNAV.finditer(markup):
        if m['head'] is not None:
            group, sub = text(m['head']).strip(), None
        elif m['sub'] is not None:
            sub = text(m['sub']).strip()
        else:
            last = 0 <= back < m.start()
            found.append((None if last else group, None if last else sub, text(m['label']).strip(), normal(m['href'], ids), m['key'],
                          'aria-current="page"' in m['post']))
    return found


def page_links(body, ids=None):
    """The page's own links, in its This page section."""
    return items(section(body, '<nav class="rz-pagenav"'), ids)


def all_links(body, ids=None):
    """Every navigation link on the page (the shell's, the page's, the game's), in order."""
    return items(body, ids) + map_items(body, ids)


def title(body):
    found = re.search(r'<h1 class="rz-title">(.*?)</h1>', body, re.S)
    return text(found.group(1)).strip() if found else None


def footer(body, staff=True):
    """The page's footer, its two lines that change with every request (the time to the next new day, the page
    generation time) checked and replaced by their names. The second is the staff's (maintenance task 47): a player's page
    (`staff` False) has its element, empty."""
    found = re.findall(r'<footer class="rz-footer">.*?</footer>', body, re.S)
    if len(found) != 1:
        return None
    part = found[0]
    if len(NEWDAY.findall(part)) != 1 or len(PAGEGEN.findall(part)) != (1 if staff else 0):
        return None
    if not staff and (part.count('<span class="rz-pagegen"></span>') != 1 or 'Page gen' in part):
        return None
    return PAGEGEN.sub('<span class="rz-pagegen">{pagegen}</span>', NEWDAY.sub('<span class="rz-newday">{newday}</span>', part))


class StaffShellHttpTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-staff-shell-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        try:
            cls.db = subprocess.Popen([cls.php, '-r', DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            admin_flags = int(cls.query('SELECT superuser FROM accounts WHERE login=?', [FIXTURE_ADMIN])[0]['superuser'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: row['active'] for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (' + ','.join('?' * len(MODULES)) + ')', list(MODULES))}
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(MODULES)) + ')', list(MODULES))
            cls.accounts = {}
            for login, flags in ((ADMIN, admin_flags), (MODERATOR, cls.flags['SU_EDIT_COMMENTS']), (PLAYER, 0),
                                 (TRANSLATOR, cls.flags['SU_IS_TRANSLATOR'])):
                cls.accounts[login] = cls.make_account(login, flags)
            cls.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,NOW(),0,?,'','192.0.2.13',?)",
                      [cls.accounts[PLAYER], "[charname] StaffShellPlayer\n[email] staffshellplayer@example.org\n[description] I am lost.", 'shell'])
            cls.petition = int(cls.query('SELECT LAST_INSERT_ID() AS id')[0]['id'])
            cls.ids = {name: {str(cls.accounts[login]): '{' + role + '}' for login, role in ((ADMIN, 'admin'), (MODERATOR, 'moderator'), (PLAYER, 'player'),
                                                                                         (TRANSLATOR, 'translator'))}
                       for name in ('userid', 'char', 'acctid')}
            cls.ids['id'] = cls.ids['returnpetition'] = {str(cls.petition): '{petition}'}
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                statements = [('DELETE FROM petitions WHERE petitionid=?', [getattr(cls, 'petition', 0)])]
                for acctid in getattr(cls, 'accounts', {}).values():
                    statements += [('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid]),
                                   ('DELETE FROM accounts_output WHERE acctid=?', [acctid]), ('DELETE FROM accounts WHERE acctid=?', [acctid])]
                for name, active in getattr(cls, 'modules', {}).items():
                    statements.append(('UPDATE modules SET active=? WHERE modulename=?', [active, name]))
                for sql, parameters in statements:
                    cls.query(sql, parameters)
        finally:
            if cls.db is not None:
                cls.db.stdin.close()
                cls.db.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    @classmethod
    def tearDownClass(cls):
        try:
            cls.server.terminate()
            cls.server.wait(timeout=10)
        finally:
            cls.cleanup()

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        # Nothing in the PHP error log.
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT)))
        return php_output(result, 'php_eval')

    @classmethod
    def query(cls, sql, parameters=()):
        """One statement on the class's own connection (DB_LOOP): its rows."""
        cls.db.stdin.write(json.dumps([sql, list(parameters)]) + '\n')
        cls.db.stdin.flush()
        answer = json.loads(cls.db.stdout.readline() or '{"error": "the database helper stopped"}')
        if isinstance(answer, dict):
            raise AssertionError('Fixture query failed: ' + answer['error'])
        return answer

    @classmethod
    def make_account(cls, login, flags):
        """An account with PASSWORD, seen now (no new day waits), at the village: its acctid."""
        address = login.lower() + '@example.org'
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'superuser': flags, 'emailaddress': address,
                  'emailverified': address, 'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.13', 'uniqueid': hashlib.md5(login.encode()).hexdigest(),
                  'regdate': '2026-12-01 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': ''}
        cls.query('DELETE FROM accounts WHERE login=?', [login])
        columns = ','.join('`' + k + '`' for k in values)
        cls.query('INSERT INTO accounts (' + columns + ',laston,lasthit,lastmotd) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        acctid = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    def waiting(self):
        """The petitions nobody has read yet: the count the Petitions entry says."""
        return int(self.query('SELECT COUNT(*) AS n FROM petitions WHERE status=0')[0]['n'])

    def expected_nav(self, login):
        """The shell's navigation the account's flags allow: [(group, sub, label, address)] in order."""
        flags = int(self.query('SELECT superuser FROM accounts WHERE login=?', [login])[0]['superuser'])
        found = []
        listed = False
        for entry, group, label, address, flag in ENTRIES:
            if flag is not None and not flags & self.flags[flag]:
                continue
            if entry == 'loot' and not (ROOT / 'looteditor.php').exists():
                continue
            # The Module editors follow World's entries, the first entry that is not World's after them (maintenance task 32:
            # an account with only the comment moderation flag has the lodge's Lodge Names, so not only Settings follows them).
            if not listed and group != 'World' and any(entry_[0] == 'World' for entry_ in found):
                found += [('World', 'Module editors', name, link) for name, link in MODULE_EDITORS
                          if flags & self.flags[MODULE_EDITOR_FLAGS.get(link, 'SU_EDIT_USERS')]]
                listed = True
            found.append((group, None, label.format(waiting=self.waiting(), reported=self.reported()), address))
        return found

    def reported(self):
        """How many of the lines and the players' pages have an open report, in words: none, unless another file left one."""
        return sum(int(self.query(f'SELECT COUNT(DISTINCT {column}) AS n FROM {table} WHERE closed=0')[0]['n']) for table, column in (('commentary_reports', 'commentid'), ('account_page_reports', 'acctid')))

    def current(self, address):
        """The entry a staff page belongs to, by its address (lib/staff_shell.php, resurrection_staff_shell_current())."""
        script, _, query = address.partition('?')
        values = dict(urllib.parse.parse_qsl(query))
        op = values.get('op', '')
        if script == 'runmodule.php':
            return next(name for name, link in MODULE_EDITORS if f"module={values.get('module')}&" in link)
        if script == 'user.php':
            return 'Bans' if op in ('setupban', 'saveban', 'removeban', 'delban') else 'Accounts'
        if script in ('moderate.php', 'bios.php'):
            return f'Moderation, {self.reported()} reported'
        if script == 'configuration.php':
            # A module's settings belong to Modules since maintenance task 78b, for staff who may open it, as this file's administrator may.
            return 'Web Maintenance' if op.startswith('webcron') else 'Account Mail' if op.startswith('accountmail') else 'Modules' if op == 'modulesettings' else 'Settings'
        label = next(label for _, _, label, link, _ in ENTRIES if link == script)
        return label.format(waiting=self.waiting())

    def fixture(self, role):
        """The record's pages, at the addresses they have now: without the word nothing reads (UNREAD)."""
        now = lambda address: address.replace(UNREAD, '')  # noqa: E731
        return {now(address): {**page, 'path': [now(step) for step in page['path']], 'navs': [[now(link), *rest] for link, *rest in page['navs']]}
                for address, page in json.loads(FIXTURE.read_text())['roles'][role].items()}

    # The staff member's path ----------------------------------------------------------------------------------------

    def local(self, base, location):
        """A Location header, resolved against the page that sent it, as a path on this server."""
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, browser, path, data=None):
        """The request, then every redirect by its Location header: [(path, status, headers, body)]."""
        hops = []
        while True:
            status, headers, body = browser.request(path, data)
            hops.append((path, status, headers, body))
            if status not in (301, 302, 303, 307, 308):
                self.assertNotRegex(body, ERROR, path)
                return hops
            self.assertLess(len(hops), 10, [hop[:2] for hop in hops])
            path, data = self.local(path, headers['Location']), None

    def form(self, body, action):
        forms = Forms()
        forms.feed(body)
        found = [fields for target, fields in forms.forms if target == action]
        self.assertEqual(1, len(found), f'one form posting to {action}')
        return dict(found[0])

    def link(self, body, address):
        """The page's own link to `address` (as normal() gives it), as the page offers it, or None."""
        hrefs = [html.unescape(h) for h in re.findall(r'<a [^>]*href="([^"]+)"', body)] + [html.unescape(h) for h in re.findall(r"<a [^>]*href='([^']+)'", body)]
        return next((href for href in hrefs if normal(href, self.ids) == address), None)

    def press(self, browser, body, address):
        """Presses the page's link to `address`: the final page's (path, status, body)."""
        href = self.link(body, address)
        self.assertIsNotNone(href, f'no link to {address} on the page: ' + ', '.join(sorted({normal(h, self.ids) for h in re.findall(r'href="([^"]+)"', body)}))[:1500])
        hops = self.follow(browser, href)
        return hops[-1][0], hops[-1][1], hops[-1][3]

    def sign_in(self, login):
        """Signs `login` in through the home page's form, on to the village: (browser, village). The account starts each
        sign-in as a new one does, at the village with no kept page (an earlier test's last page is not replayed)."""
        acctid = self.accounts[login]
        self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [acctid])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': login, 'password': PASSWORD})
        body = hops[-1][3]
        for _ in range(3):
            if re.search(r'href="forest\.php', body):
                return browser, body
            body = self.press(browser, body, 'village.php')[2]
        self.fail('the sign-in did not lead to the village: ' + text(body)[:500])

    def staff_home(self, login):
        """Signs a staff member in and presses the village's link to Staff home: (browser, village, Staff home)."""
        browser, village = self.sign_in(login)
        path, status, body = self.press(browser, village, 'superuser.php')
        self.assertEqual((200, 'superuser.php'), (status, path.split('?')[0]))
        return browser, village, body

    def reach(self, browser, shown, path):
        """The page at `path` (the addresses pressed from Staff home), from the page shown: the deepest step of the path the
        page offers is pressed, then the rest; with none, Staff home first. (path, body) of the page reached."""
        shown_path, body = shown
        moved = []
        for place, step in enumerate(path):
            # The page the bans are on, since maintenance task 75 the menu's own, where Accounts was the way to "Add a ban".
            if step == 'user.php' and path[place + 1:place + 2] == ['user.php?op=setupban']:
                step = 'user.php?op=removeban'
            step = MOVED.get(step, step)
            if step in TABS and (moved == [] or not moved[-1].startswith('moderate.php')):
                # A tab of Moderation's, by the menu's one entry.
                moved.append('moderate.php')
            if not moved or moved[-1] != step:
                moved.append(step)
        path = moved
        if path == shown_path:
            return shown
        start = next((i for i in range(len(path) - 1, -1, -1) if self.link(body, path[i]) is not None), None)
        if start is None:
            if shown_path:
                _, status, body = self.press(browser, body, 'superuser.php')
                self.assertEqual(200, status)
            start = 0
        for step in path[start:]:
            if step.startswith('moderate.php?area='):
                # A place of moderation's, since maintenance task 76 chosen under "Where": a POST whose answer is its address.
                hops = self.follow(browser, 'moderate.php?op=said', {**self.form(body, 'moderate.php?op=said'), 'area': step.partition('=')[2]})
                self.assertEqual([303, 200], [hop[1] for hop in hops], step)
                self.assertEqual(step.replace('?', '?op=said&'), normal(hops[-1][0], self.ids))
                body = hops[-1][3]
                continue
            if step.startswith('user.php?op=removeban&duration='):
                # A span of the bans', since maintenance task 77 chosen under "Show", the same way.
                hops = self.follow(browser, 'user.php?op=removeban', {**self.form(body, 'user.php?op=removeban'), 'duration': step.rpartition('=')[2].replace('+', ' ')})
                self.assertEqual([303, 200], [hop[1] for hop in hops], step)
                self.assertEqual(step, normal(hops[-1][0], self.ids))
                body = hops[-1][3]
                continue
            if re.match(r'(?:creatures|weaponeditor|armoreditor)\.php\?level=', step):
                # A level of the creatures' or a set of the weapons' or armor's, since maintenance task 80 chosen in the list's find, the same way.
                find = 'creatures.php?op=search' if step.startswith('creatures.php') else step.partition('?')[0]
                hops = self.follow(browser, find, {**self.form(body, find), 'level': step.rpartition('=')[2]})
                self.assertEqual([303, 200], [hop[1] for hop in hops], step)
                self.assertEqual(step, normal(hops[-1][0], self.ids))
                body = hops[-1][3]
                continue
            if step.startswith('runmodule.php?module=dag&manage=true&op=viewbounties&type='):
                # A list of the bounties, since maintenance task 82b chosen under "Show", the same way.
                find = BOUNTIES + '&op=viewbounties&type=search'
                hops = self.follow(browser, find, {**self.form(body, find), 'show': re.search(r'type=([123])', step)[1]})
                self.assertEqual([303, 200], [hop[1] for hop in hops], step)
                self.assertEqual(step, normal(hops[-1][0], self.ids))
                body = hops[-1][3]
                continue
            if step.startswith('modules.php?cat='):
                # A kind of module, since maintenance task 78b chosen under "Show", the same way.
                hops = self.follow(browser, 'modules.php', {**self.form(body, 'modules.php'), 'list': step})
                self.assertEqual([303, 200], [hop[1] for hop in hops], step)
                self.assertEqual(step, normal(hops[-1][0], self.ids))
                body = hops[-1][3]
                continue
            _, status, body = self.press(browser, body, step)
            self.assertEqual(200, status, step)
        return path, body

    def crawl(self, browser, home):
        """Every staff page reached by links from Staff home, one of each kind(), in the order reached: {address: {'path',
        'title', 'navs': [[address, key, label], ...]}}. `home` is Staff home's body. Works on b2780d0 (the Grotto) and since."""
        pages = {}
        queue = collections.deque([('superuser.php', [])])
        kinds = {kind('superuser.php')}
        shown = ([], home)
        while queue:
            address, path = queue.popleft()
            shown = self.reach(browser, shown, path)
            body = shown[1]
            found = all_links(body, self.ids)
            pages[address] = {'path': path, 'title': title(body), 'navs': [[n['address'], n['key'], n['label']] for n in found if not n['popup']]}
            content = [normal(h, self.ids) for h in re.findall(r"<a [^>]*href=['\"](viewpetition\.php\?op=view&(?:amp;)?id=[0-9]+|superuser\.php\?op=chat)['\"]", body)]
            for link in [n['address'] for n in found if not n['popup']] + content:
                if follows(link) and kind(link) not in kinds:
                    kinds.add(kind(link))
                    queue.append((link, path + [link]))
        return pages

    # Checks ---------------------------------------------------------------------------------------------------------

    def ways(self):
        """Each page's way out, (address, label): an account's, opened from a petition, is the petition by its number, and its record's is
        the account by the player's name (maintenance task 75; this one has no title to leave out); a petition's is the list, a ban's the
        list or the account, and Contributor Points' the petition it was opened from (task 77)."""
        record = 'user.php?op=debuglog&userid={player}%s&returnpetition={petition}'
        name = self.query('SELECT name FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]['name']
        return {**WAYS, ACCOUNT: (PETITION, f'Petition {self.petition}'), record % '': (ACCOUNT, name), record % '&start=0': (ACCOUNT, name),
                PETITION: ('viewpetition.php', 'Petitions'), PETITION + '&viewpageinfo=1': ('viewpetition.php', 'Petitions'), FROM_PETITION: (PETITION, f'Petition {self.petition}'),
                'user.php?op=setupban': ('user.php?op=removeban', 'Bans'), BANNED: ('user.php?op=edit&userid={player}', 'Their Account'),
                # A module's settings lead to Modules (maintenance task 78b).
                FIVE_SIXES: ('modules.php', 'Modules'),
                # A new thing's page leads to the list it was opened from (maintenance task 80).
                'creatures.php?op=add&level=1': ('creatures.php?level=1', 'Creatures'), 'creatures.php?op=edit&creatureid=': ('creatures.php?level=1', 'Creatures'), 'masters.php?op=edit&id=0': ('masters.php', 'Masters'),
                'weaponeditor.php?op=add&level=0': ('weaponeditor.php?level=0', 'Weapons'), 'armoreditor.php?op=add&level=0': ('armoreditor.php?level=0', 'Armor'),
                'mounts.php?op=add': ('mounts.php', 'Mounts'), 'companions.php?op=add': ('companions.php', 'Companions'),
                'titleedit.php?op=add': ('titleedit.php', 'Titles'), 'titleedit.php?op=reset': ('titleedit.php', 'Titles'), 'taunt.php?op=edit': ('taunt.php', 'Taunts'),
                'runmodule.php?module=drinks&act=editor&op=add': ('runmodule.php?module=drinks&act=editor', 'Drinks'),
                TEXT: (TEXT.split('&text=')[0].replace('op=text', 'op=list'), 'The List')}

    def settings_rows(self, body):
        """[(address, name), ...] of the ways in to the modules' settings on Settings."""
        inside = body[body.index("<summary><b>The Modules&#039; Settings</b>"):]
        return [(normal(href, self.ids), text(name).strip()) for href, name in re.findall(r"<a class='rz-srow-text' href=\"([^\"]*)\"><b>([^<]*)</b>", inside)]

    def titles(self):
        record = 'user.php?op=debuglog&userid={player}%s&returnpetition={petition}'
        name = self.query('SELECT name FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]['name']
        return {ACCOUNT: name, record % '': name + "'s Record", record % '&start=0': name + "'s Record", PETITION: name + ' Asks', PETITION + '&viewpageinfo=1': name + ' Asks',
                'user.php?op=setupban': 'Add a Ban', BANNED: 'Ban ' + name, FIVE_SIXES: 'Five Sixes Dice Game',
                'creatures.php?op=add&level=1': 'A New Creature', 'creatures.php?op=edit&creatureid=': 'A New Creature', 'masters.php?op=edit&id=0': 'A New Master',
                'weaponeditor.php?op=add&level=0': 'A New Weapon', 'armoreditor.php?op=add&level=0': 'A New Piece of Armor',
                'mounts.php?op=add': 'A New Mount', 'companions.php?op=add': 'A New Companion', 'titleedit.php?op=add': 'A New Title', 'taunt.php?op=edit': 'A New Taunt', 'runmodule.php?module=drinks&act=editor&op=add': 'A New Drink'}

    def way_out(self, body):
        return [(normal(href, self.ids), html.unescape(label)) for href, label in WAYOUT.findall(body)]

    def assertShell(self, body, login, address, village):
        """A staff page in the shell: the frame's marks, the account's entries with the page's own marked, the page titled as
        its entry, no character panel and no game navigation, and the footer a player page has."""
        where = address
        self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', body), where)
        self.assertEqual(1, body.count('<span class="rz-staffmark">Staff</span>'), where)
        self.assertIn('rz-control-mail', body, where)
        for absent in ('rz-control-motd', 'rz-control-petition', 'rz-petition-badges', 'rz-statsection', 'rz-statcard', 'rz-tabbar',
                       '<nav class="rz-nav"', 'rz-phonehead', 'rz-strip', 'rz-navout', 'rz-main-player'):
            self.assertNotIn(absent, body, f'{where}: {absent}')
        ways, titles = self.ways(), {**TITLES, **self.titles()}
        self.assertEqual([ways[address]] if address in ways else [], self.way_out(body), where)
        self.assertEqual(1 if address in ways else 0, body.count('rz-wayout"'), where)
        self.assertRegex(body, r'<aside class="rz-character" id="rz-character" aria-label="Character">\s*<div class="rz-character-inner"></div>\s*</aside>', where)
        nav = staff_nav(body, self.ids)
        self.assertEqual(self.expected_nav(login), [entry[:4] for entry in nav], where)
        current = [entry[2] for entry in nav if entry[5]]
        self.assertEqual([self.current(address)], current, where)
        expected_title = re.sub(r', [0-9]+ (?:waiting|reported)\Z', '', current[0])
        # Maintenance task 14: Staff chat, Staff home's own page, is titled as itself.
        self.assertEqual(titles.get(address, expected_title), title(body), where)
        self.assertEqual(1, body.count('<details class="rz-staffmenu">'), where)
        self.assertNotIn('<details class="rz-staffmenu" open', body, where)
        self.assertIsNotNone(footer(village), 'the village has no footer')
        self.assertEqual(footer(village), footer(body), where)
        # No two links on the page share a hotkey.
        keys = [n['key'].lower() for n in all_links(body) if n['key']]
        self.assertEqual(sorted(set(keys)), sorted(keys), where)

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_every_staff_page_reached_from_staff_home_renders_in_the_shell(self):
        """TESTS 1: every page of MAINT8A's inventory an administrator reached by links at b2780d0, reached the same way
        now, is in the shell: no character panel, only the entries the account's flags allow, the page's own entry marked
        and its title, and the footer byte for byte a player page's (the time lines aside). The administrator lacks the
        translator flag, as the installer's does: a translator reaches the rest, Texts to Translate, the same way.
        Maintenance task 20 (TESTS 3): no page asks in the browser (data-rz-confirm, assets/ui/behaviors.js): a one-way
        staff action asks on a page from the server (test_staff_questions_http.py). At 5386b90 the content editors' Delete
        buttons, among others, asked in the browser."""
        browser, village, home = self.staff_home(ADMIN)
        pages = self.fixture('admin')
        self.assertGreater(len(pages), 50)
        shown = ([], home)
        for address, page in pages.items():
            shown = self.reach(browser, shown, page['path'])
            with self.subTest(page=address):
                self.assertShell(shown[1], ADMIN, address, village)
                self.assertNotIn('data-rz-confirm', shown[1])
        # The translator: Staff home, Texts to Translate and, since maintenance task 82b from the page itself, a text that waits and its part's
        # list (the page's own link "Translate by Namespace" until then), each reached by its links, in the shell.
        # The entries keep b2780d0's hotkeys for a translator (the Grotto's U?Untranslated Texts, M?Return to the Mundane;
        # Staff home takes G, Return to the Grotto's). Since maintenance task 14 Staff home's own link, Staff chat, is
        # reached too, and is in the shell with Staff home marked.
        browser, village, home = self.staff_home(TRANSLATOR)
        pages = self.crawl(browser, home)
        self.assertEqual(['superuser.php', 'untranslated.php', 'superuser.php?op=chat'], list(pages))
        self.query("INSERT INTO untranslated (language,namespace,intext) VALUES ('en',?,?)", list(WAITS))
        try:
            lists = TEXT.split('&text=')[0].replace('op=text', 'op=list')
            shown = ([], home)
            for address, path in [*((address, page['path']) for address, page in pages.items()), (TEXT, ['untranslated.php', TEXT]), (lists, ['untranslated.php', TEXT, lists])]:
                shown = self.reach(browser, shown, path)
                with self.subTest(login=TRANSLATOR, page=address):
                    self.assertShell(shown[1], TRANSLATOR, address, village)
                    self.assertEqual({'superuser.php': 'g', 'untranslated.php': 'u', 'village.php': 'm'},
                                     {entry[3]: entry[4].lower() for entry in staff_nav(shown[1], self.ids)})
        finally:
            self.query("DELETE FROM untranslated WHERE namespace=?", [WAITS[0]])

    def test_game_pages_keep_the_player_frame_and_staff_pages_refuse_a_player(self):
        """TESTS 2: a player's game page is the player frame, with nothing of the shell and no staff entry; the same game
        page for a staff member is the player frame too, with Staff home its way in; a player who sends a staff page's
        address, allowed past the navigation check, is refused."""
        player, village = self.sign_in(PLAYER)
        staff, staff_village = self.sign_in(MODERATOR)
        for login, body in ((PLAYER, village), (MODERATOR, staff_village)):
            with self.subTest(login=login):
                self.assertEqual(['rz-page'], re.findall(r'<body class="([^"]*)">', body))
                for present in ('<nav class="rz-map" id="rz-map" aria-label="Navigation">', 'rz-statcard', 'rz-tabbar', '<div class="rz-strip">', '<main class="rz-main rz-main-player">',
                                'rz-control-motd', 'rz-control-petition', 'rz-control-mail'):
                    self.assertIn(present, body, present)
                for absent in ('id="rz-nav"', 'rz-staffmark', 'rz-staffmenu', 'rz-staffnav', 'rz-pagenav'):
                    self.assertNotIn(absent, body, absent)
                self.assertIsNotNone(footer(body, staff=login != PLAYER))
        # The player's links lead to no staff page; the staff member's village names the way in as the page is named.
        # (Thornquill's Gallery, turned on for the class, has its player link on Market Street, a module page for everyone.)
        self.assertEqual([], [n['address'] for n in all_links(village, self.ids)
                              if n['address'].split('?')[0] in STAFF and n['address'] != 'runmodule.php?module=gallery'])
        ways_in = [(n['address'], n['key'], n['label']) for n in all_links(staff_village, self.ids) if n['address'] in ('superuser.php', 'moderate.php')]
        self.assertEqual([('moderate.php', ',', 'Moderation'), ('superuser.php', 'X', 'Staff Home')], ways_in)
        # Staff home, one press away, is the shell.
        path, status, home = self.press(staff, staff_village, 'superuser.php')
        self.assertShell(home, MODERATOR, 'superuser.php', staff_village)
        # The player is refused every staff page: each address allowed past the navigation check, as a tampered link would
        # be, so that what refuses is the page's own access check.
        acctid = self.accounts[PLAYER]
        for address in sorted({link for _, _, _, link, _ in ENTRIES if link.split('?')[0] in STAFF and (ROOT / link.split('?')[0]).exists()}
                              | {link for _, link in MODULE_EDITORS} | set(TABS) | set(OLD_PAGES)):
            with self.subTest(address=address):
                self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(address), address), acctid])
                status, _, body = player.request(address)
                self.assertEqual((403, 'This action is not authorized.'), (status, body))

    def test_a_moderator_sees_only_its_entries_and_is_refused_the_rest(self):
        """TESTS 3: an account with only the comment moderation flag sees Staff home, Moderation (Bios and Mottos and Links too until maintenance task 99), Rude Words and
        Back to the Game, each opening its page in the shell with the Grotto's hotkey of b2780d0, and is refused every other
        staff page, its address allowed past the navigation check."""
        browser, village, home = self.staff_home(MODERATOR)
        nav = staff_nav(home, self.ids)
        # Maintenance task 87: The Lodge's Book (turned on for the class) gives the same flag its Lodge Names page.
        names = 'runmodule.php?module=lodgebook&op=names'
        self.assertEqual([(None, None, 'Staff Home', 'superuser.php'), ('Players', None, f'Moderation, {self.reported()} reported', 'moderate.php'), ('World', None, 'Rude Words', 'badword.php'),
                          ('World', 'Module editors', 'Lodge Names', names),
                          (None, None, 'Back to the Game', 'village.php')], [entry[:4] for entry in nav])
        # The Grotto's hotkeys at b2780d0, for the same addresses (Return to the Mundane is Back to the Game, M); Staff home
        # takes G, the key of b2780d0's Return to the Grotto, which no entry here uses. Bios has no entry since maintenance task 99.
        grotto = {address: key.lower() for address, key, _ in self.fixture('moderator')['superuser.php']['navs']}
        self.assertEqual('b', grotto.pop('bios.php'))
        self.assertEqual({**grotto, 'superuser.php': 'g'}, {entry[3]: entry[4].lower() for entry in nav if entry[3] != names})
        for _, _, label, address, _, _ in nav:
            with self.subTest(entry=label):
                path, status, body = self.press(browser, home, address)
                self.assertEqual(200, status)
                if address == 'village.php':
                    self.assertEqual(['rz-page'], re.findall(r'<body class="([^"]*)">', body))
                else:
                    self.assertShell(body, MODERATOR, address, village)
                # Back on Staff home for the next entry.
                path, status, home = self.press(browser, body, 'superuser.php')
                self.assertEqual(200, status)
        acctid = self.accounts[MODERATOR]
        allowed = {entry[3] for entry in nav}
        refused = sorted({link for _, _, _, link, _ in ENTRIES
                          if link.split('?')[0] in STAFF and (ROOT / link.split('?')[0]).exists() and link not in allowed} | {'moderate.php?op=audit'})
        self.assertGreater(len(refused), 15)
        for address in refused:
            with self.subTest(address=address):
                self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(address), address), acctid])
                status, _, body = browser.request(address)
                self.assertEqual((403, 'This action is not authorized.'), (status, body))

    def each_entry_from_each_page(self, groups):
        """TESTS 4: from the page of each entry in `groups`, every entry the page shows opens its own page (Back to the Game
        the village, the Message of the day its page in the player's frame) and an address the page does not offer is refused."""
        browser, village, home = self.staff_home(ADMIN)
        acctid = self.accounts[ADMIN]
        nav = staff_nav(home, self.ids)
        # Staff home is the page of no group; Back to the Game leads out of the shell.
        pages = [entry for entry in nav if entry[0] in groups and entry[3] != 'village.php']
        self.assertTrue(pages)
        shown = home
        for _, _, label, address, _, _ in pages:
            if address == 'motd.php':
                continue
            path, status, shown = self.press(browser, shown, address)
            self.assertEqual(200, status)
            stored = self.query('SELECT allowednavs FROM accounts WHERE acctid=?', [acctid])[0]['allowednavs']
            entries = staff_nav(shown, self.ids)
            self.assertEqual(self.expected_nav(ADMIN), [entry[:4] for entry in entries], address)
            for _, _, target, link, _, _ in entries:
                with self.subTest(page=address, entry=target):
                    # The staff member's tab still shows the page: its kept navigation is what it stored.
                    self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', [stored, acctid])
                    opened, status, body = self.press(browser, shown, link)
                    self.assertEqual(200, status)
                    if link == 'village.php':
                        self.assertEqual('village.php', opened.split('?')[0])
                        self.assertEqual(['rz-page'], re.findall(r'<body class="([^"]*)">', body))
                        self.assertIn('rz-statcard', body)
                    elif link == 'motd.php':
                        # A paper (maintenance task 70; a window until then), in the same tab, with the way back to the staff's page.
                        self.assertIn('<body class="rz-page">', body)
                        self.assertRegex(body, r'<h1 class="rz-title">Message of the Day</h1><a class="rz-wayout" href="badnav\.php\?c=[0-9-]+"[^>]* aria-label="Back to the Game">')
                        self.assertNotIn('target=', next(tag for tag in re.findall(r'<a [^>]*>', shown) if 'href="motd.php"' in tag))
                    else:
                        self.assertEqual(link.split('?')[0], opened.split('?')[0])
                        self.assertEqual(target, [entry[2] for entry in staff_nav(body, self.ids) if entry[5]][0])
            # A staff page's address this page does not offer: the navigation check refuses it (badnav.php shows the page
            # again). The first of these the page neither links nor allows.
            self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', [stored, acctid])
            missing = next(candidate for candidate in ('user.php?op=edit&userid=' + str(self.accounts[PLAYER]), 'titleedit.php?op=add', 'stats.php?op=graph')
                           if self.link(shown, normal(candidate, self.ids)) is None and '"' + candidate + '"' not in stored)
            status, headers, _ = browser.request(missing)
            self.assertEqual((302, 'badnav.php'), (status, headers.get('Location')), address)
            self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', [stored, acctid])

    def test_each_entry_opens_its_page_from_staff_home_and_the_players_pages(self):
        self.each_entry_from_each_page({None, 'Players'})

    def test_each_entry_opens_its_page_from_the_world_pages(self):
        self.each_entry_from_each_page({'World'})

    def test_each_entry_opens_its_page_from_the_game_and_records_pages(self):
        self.each_entry_from_each_page({'Game', 'Records'})

    def test_every_link_a_staff_page_offered_at_b2780d0_stays_on_it(self):
        """TESTS 5: on every page of the record, for an administrator and a moderator, every link b2780d0 offered is there at
        the same address: the page's own in its This page section (the
        records' pages have what does each one's work since task 74, REPLACED, Accounts' pages since task 75, ACCOUNT_LINKS, and
        moderation's and Bios since task 76, MODERATION_LINKS (one page with four tabs since task 99), the petitions', the bans' and Contributor Points since task 77, CASE_LINKS, and
        Settings since task 78: its two other pages are entries, and each module's settings a row in "The Modules' Settings"; Modules, Web
        Maintenance, Account Mail and a module's settings since task 78b, MODULE_LINKS, and Creatures, Masters, Weapons and Armor since
        task 80 and Mounts, Companions and Drinks since task 81, and Titles, Taunts and Rude Words since task 82 and Bounties since 82b, EDITOR_LINKS),
        Return to the Grotto and Return to the Mundane as Staff home and Back to the Game, the Grotto's as the shell's
        entries. Each keeps its hotkey wherever the page's links are those of the record (the same rows behind them); Return to the Grotto's G goes to Staff home where no entry uses it."""
        for login, role in ((ADMIN, 'admin'), (MODERATOR, 'moderator')):
            browser, village, home = self.staff_home(login)
            pages = self.fixture(role)
            having, others = 0, []
            shown = ([], home)
            for address, page in pages.items():
                shown = self.reach(browser, shown, page['path'])
                body = shown[1]
                # Hotkeys are compared as the game reads them, in either case (assets/ui/keys.js): a shell entry shows the
                # Grotto's key in capitals where its new name lacks the letter.
                entries = {entry[3]: entry[4].lower() for entry in staff_nav(body, self.ids)}
                own = page_links(body, self.ids)
                # The modules admitted after the record: their settings are rows on Settings, and since maintenance task 78b no other page
                # has a list of them.
                if address == 'configuration.php':
                    settings_rows = self.settings_rows(body)
                    self.assertEqual(['configuration.php?op=modulesettings&module=lodgebook', 'configuration.php?op=modulesettings&module=haberdasher', 'configuration.php?op=modulesettings&module=cities',
                                      'configuration.php?op=modulesettings&module=criersboard', 'configuration.php?op=modulesettings&module=gallery'],
                                     [link for link, _ in settings_rows if ADMITTED.search(link)], address)
                # Modules has the way in to every module's settings, the admitted ones' too.
                if address == 'modules.php':
                    # A row there has its version after its name.
                    module_rows = [(normal(href, self.ids), text(name).strip().rpartition(' ')[0]) for href, name in re.findall(r"<a class='rz-srow-text' href=\"([^\"]*)\"><b>([^<]*)</b>", body)]
                accounts = ACCOUNT_PAGES.match(address) is not None
                moderation = MODERATION_PAGES.match(address) is not None
                cases = CASE_PAGES.match(address) is not None
                settings = address == 'configuration.php'
                modules = MODULE_PAGES.match(address) is not None
                editors = EDITOR_PAGES.match(address) is not None
                mine = [] if accounts or moderation or cases or settings or modules or editors else [[n[0], n[1].lower(), n[2]] for n in page['navs']
                        if (n[0], n[2]) not in FOLDED and n[0] not in REPLACED and address != 'superuser.php']
                same = [[n['address'], n['key'].lower(), n['label']] for n in own] == mine
                # A page of Accounts, of moderation's, Bios, the petitions', the bans', Contributor Points, the modules' or the editors' has no link of its own to compare a key of.
                having += not accounts and not moderation and not cases and not settings and not modules and not editors
                if not same and not accounts and not moderation and not cases and not settings and not modules and not editors:
                    others.append(address)
                with self.subTest(role=role, page=address):
                    for link, key, label in page['navs']:
                        if address == 'superuser.php' and link == 'bios.php':
                            # Its page is Players' Pages, a tab of Moderation's, since maintenance task 99.
                            self.assertIn('moderate.php', entries, label)
                            self.assertNotIn(link, entries, label)
                            continue
                        if address == 'superuser.php' or (link, label) in FOLDED:
                            # A Grotto link, or a link superusernav() added: the shell's entry at that address.
                            self.assertIn(link, entries, label)
                            if (link, label) != ('superuser.php', 'Return to the Grotto'):
                                # B was Bios' until maintenance task 99, and is the Bounties' since, which had no key: every letter of theirs was taken.
                                self.assertEqual('b' if link == BOUNTIES else key.lower(), entries[link], label)
                                self.assertTrue(link != BOUNTIES or key == '', label)
                            elif 'modules.php' not in entries:
                                self.assertEqual('g', entries[link])
                            continue
                        if accounts:
                            self.assertEqual([], own, address)
                            does, *what = ACCOUNT_LINKS.get(link, ('link', label) if '&subop=module&' in link else ('none',))
                            links = [(normal(href, self.ids), text(re.sub(r'<small>.*', '', words)).strip()) for href, words in re.findall(r'<a class=["\'](?:button|rz-srow-text)["\'] href="([^"]*)"[^>]*>(.*?)</a>', body, re.S)]
                            if does == 'entry':
                                self.assertIn(what[0], entries, label)
                            elif does == 'link':
                                self.assertIn((what[1] if len(what) > 1 else link, what[0]), links, label)
                            elif does == 'way':
                                # The record's way out is the account, whose own is the petition.
                                self.assertIn((link, self.ways()[address][1] if link == self.ways()[address][0] else self.ways()[ACCOUNT][1]),
                                              [*self.way_out(body), *([self.ways()[ACCOUNT]] if self.way_out(body)[0][0] == ACCOUNT else [])], label)
                            else:
                                self.assertEqual('itself', does, label)
                            continue
                        if moderation:
                            self.assertEqual([], own, address)
                            does, *what = MODERATION_LINKS[link]
                            tabs = {(normal(href, self.ids), words) for href, words in re.findall(r'<a class="button" href="([^"]*)"(?: aria-current="page")?><span>([^<]*)</span>', re.search(r'<nav class="rz-boardtabs rz-modtabs".*?</nav>', body, re.S)[0])}
                            if does == 'tab':
                                self.assertIn((what[0], TABS[what[0]].replace("'", '&#039;')), tabs, label)
                            elif does == 'place' and 'op=audit' not in address and address != 'bios.php':
                                choice = re.search(r'<select name="area" id="rz-find-area">(.*?)</select>', body, re.S)[1]
                                self.assertIn(tuple(what), [(html.unescape(value), html.unescape(words)) for value, words in re.findall(r'<option value="([^"]*)"(?: selected)?>([^<]*)</option>', choice)], label)
                            else:
                                self.assertIn('moderate.php' if does == 'place' else what[0], entries, label)
                                if does == 'place':
                                    self.assertIn(('moderate.php?op=said', 'Everything Said'), tabs, label)
                            continue
                        if settings:
                            self.assertEqual([], page_links(body, self.ids), address)
                            if 'op=modulesettings' in link:
                                # A module that is off says so under its name, where the link's color did.
                                self.assertIn((link, label), settings_rows)
                            else:
                                self.assertIn(link, entries, label)
                            continue
                        if modules:
                            self.assertEqual([], own, address)
                            if 'op=modulesettings' in link:
                                # Both lists of them are one press away: Settings and Modules are entries of every one of these pages.
                                self.assertLess({'configuration.php', 'modules.php'}, set(entries), label)
                                self.assertIn((link, label), settings_rows, label)
                                self.assertIn((link, label), module_rows, label)
                                continue
                            does, *what = MODULE_LINKS[link]
                            if does == 'list':
                                choice = re.search(r'<select name="list" id="rz-find-list">(.*?)</select>', body, re.S)[1]
                                self.assertIn(tuple(what), [(html.unescape(value), re.sub(r' \([0-9]+\)\Z', '', html.unescape(words))) for value, words in re.findall(r'<option value="([^"]*)"(?: selected)?>([^<]*)</option>', choice)], label)
                            else:
                                self.assertIn(what[0], entries, label)
                            continue
                        if editors:
                            self.assertEqual([], own, address)
                            does, *what = EDITOR_LINKS[address][link]
                            if does == 'act':
                                self.assertIn('<a class="button rz-button-primary rz-titleact" href="' + html.escape(link) + '">' + what[0] + '</a>', body, label)
                            elif does == 'choice':
                                choice = re.search(r'<select name="level" id="rz-find-level">(.*?)</select>', body, re.S)[1]
                                self.assertIn(tuple(what), [(value, re.sub(r', with [0-9]+\Z| \((?:[0-9]+|none)\)\Z', '', words)) for value, words in re.findall(r'<option value="([^"]*)"(?: selected)?>([^<]*)</option>', choice)], label)
                            elif does == 'entry':
                                self.assertIn(what[0] if what else link, entries, label)
                            elif does == 'show':
                                choice = re.search(r'<select name="show" id="rz-find-show">(.*?)</select>', body, re.S)[1]
                                self.assertIn(tuple(what), re.findall(r'<option value="([^"]*)"(?: selected)?>([^<]*)</option>', choice), label)
                            elif does == 'newest':
                                # The rows' own numbers are in the addresses of their buttons.
                                closes = [int(n) for n in re.findall(r'op=closebounty&amp;id=([0-9]+)', body)]
                                self.assertEqual(sorted(closes, reverse=True), closes, label)
                            elif does == 'row':
                                self.assertIn(f'<a class="button" href="{html.escape(link)}" aria-label="{what[0]}: {what[1]}">{what[0]}</a>', body, label)
                            elif does == 'way':
                                self.assertEqual([self.ways()[address]], self.way_out(body), label)
                                self.assertEqual(link, self.ways()[address][0], label)
                            else:
                                # A new thing's page, whose old "Add another" opened it again.
                                self.assertEqual(('itself', self.titles()[address]), (does, title(body)), label)
                            continue
                        if cases:
                            self.assertEqual([], own, address)
                            does, *what = CASE_LINKS[address][link]
                            if does == 'entry':
                                self.assertIn(what[0], entries, label)
                            elif does == 'span':
                                choice = re.search(r'<select name="duration" id="rz-find-duration">(.*?)</select>', body)[1]
                                self.assertIn(tuple(what), re.findall(r'<option value="([^"]*)"(?: selected)?>([^<]*)</option>', choice), label)
                            elif does == 'way':
                                self.assertEqual([self.ways()[address]], self.way_out(body), label)
                                self.assertEqual(link, self.ways()[address][0], label)
                            elif does == 'act':
                                self.assertIn('<a class="button rz-button-primary rz-titleact" href="' + html.escape(what[0]) + '">' + what[1] + '</a>', body, label)
                            elif does == 'link':
                                self.assertIn(tuple(what), [(normal(href, self.ids), text(words).strip()) for href, words in re.findall(r'<a (?:class="[^"]*" )?href="([^"]*)"[^>]*>([^<]*)</a>', body)], label)
                            else:
                                self.assertEqual('itself', does, label)
                            continue
                        if link in REPLACED:
                            self.assertEqual([], own, address)
                            does, *what = REPLACED[link]
                            # Every day has a page of its own, whose way out leads to the page with the others.
                            if address == 'stats.php?op=graph':
                                self.assertEqual([WAYS[address]], WAYOUT.findall(body), label)
                            elif does == 'entry':
                                self.assertIn(what[0], entries, label)
                            elif does == 'order':
                                self.assertIn(tuple(what), [(html.unescape(value), words) for value, words in re.findall(r'<option value="([^"]*)"(?: selected)?>([^<]*)</option>', body)], label)
                            elif does == 'part':
                                self.assertIn(f"<div class='rz-shead'><h2>{what[0]}</h2>", body, label)
                            else:
                                self.assertIn(tuple(what), [(normal(href), text(words).strip()) for href, words in re.findall(r'<a (?:class="button" )?href="([^"]*)"[^>]*>([^<]*)</a>', body)], label)
                            continue
                        if DATA.match(link):
                            continue
                        # Two links can share an address: the one with the label.
                        found = [n for n in own if n['address'] == link and n['label'] == label] or [n for n in own if n['address'] == link]
                        self.assertTrue(found, f'{label} ({link}) is not in This page')
                        if same:
                            self.assertEqual(key.lower(), found[0]['key'].lower(), label)
            # The pages that have links of their own, and on each of them every hotkey was compared (three in four of all of them until task 82; Dag's,
            # whose links were chips and sort headers from maintenance tasks 16 and 20 to 82b, had none to compare).
            self.assertEqual({'admin': 9, 'moderator': 1}[role], having, role)
            self.assertEqual([], others, role)

    def test_module_admin_pages_render_in_the_shell_with_their_own_links(self):
        """TESTS 7: Bounties (Dag's Bounty Lists until maintenance task 82b) and Drinks (the Drink Editor until task 81), the module admin pages that call
        superusernav(), are entries under World's Module editors and render in the shell, what does the work of their own links on the page. Since maintenance
        task 32 Thornquill's Gallery's staff page (Mottos and Links since task 76) is a third entry."""
        browser, village, home = self.staff_home(ADMIN)
        recorded = self.fixture('admin')
        body = home
        for name, link in MODULE_EDITORS:
            with self.subTest(module=name):
                self.assertIn(('World', 'Module editors', name, link), [entry[:4] for entry in staff_nav(body, self.ids)])
                path, status, body = self.press(browser, body, link)
                self.assertEqual(200, status)
                self.assertShell(body, ADMIN, link, village)
                own = [[n['address'], n['key'], n['label']] for n in page_links(body, self.ids)]
                if EDITOR_PAGES.match(link):
                    # The one link of Drinks is the gold button beside the title since maintenance task 81; the ones of Bounties are looked for with the
                    # record's others (EDITOR_LINKS).
                    self.assertEqual([], own)
                    for address, key, label in (n for n in recorded[link]['navs'] if (n[0], n[2]) not in FOLDED):
                        if link == BOUNTIES:
                            self.assertIn(address, EDITOR_LINKS[link], label)
                            continue
                        self.assertIn('<a class="button rz-button-primary rz-titleact" href="' + html.escape(address) + '">' + EDITOR_LINKS[link][address][1] + '</a>', body, label)
                else:
                    self.assertNotIn(link, recorded)
                    # A module admitted after b2780d0 has no record: the lodge's Lodge Names has its one Refresh link (R).
                    self.assertEqual([[link, 'R', 'Refresh']], own)

    def test_an_address_with_the_word_nothing_reads_still_opens_its_page(self):
        """No link of the game has admin=true in it (maintenance task 91), and an old address with it, as a page kept from before or a bookmark has, opens the page it did."""
        browser, _, _ = self.staff_home(ADMIN)
        drinks, one = MODULE_EDITORS[1][1], int(self.query('SELECT MIN(drinkid) AS n FROM drinks')[0]['n'])
        pages = [link for _, link in MODULE_EDITORS] + [drinks + '&op=add', f'{drinks}&op=edit&drinkid={one}', *(f'{BOUNTIES}&op=viewbounties&type={n}' for n in (1, 3))]
        for address in pages:
            with self.subTest(address):
                titles = []
                for asked in (address, address + UNREAD):
                    self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(asked), asked), self.accounts[ADMIN]])
                    status, _, body = browser.request(asked)
                    self.assertEqual(200, status)
                    self.assertNotIn(UNREAD.strip('&'), body)
                    titles.append(re.search(r'<h1 class="rz-title">(.*?)</h1>', body)[1])
                self.assertEqual(1, len(set(titles)), titles)
                self.assertNotEqual('Not Now', titles[0])

    def test_moderation_says_how_many_reports_wait_while_a_module_offers_a_page(self):
        """Maintenance task 41: while a module offers a moderation page (the moderatepages hook; The Crier's Board, turned on
        here), the Moderation entry says how many reported items wait, the module's with the game's own, which it always says since maintenance task 99, on every staff page, and nothing else in the
        navigation changes; its staff page and its record mark Moderation, the one reached by its row
        on moderation's page, the other by its name in the record's choice, which needs its own flag (maintenance task 76); and with the board off the navigation is as it was."""
        offered = 'runmodule.php?module=criersboard&op=staff'
        audit = 'runmodule.php?module=criersboard&op=staffaudit'
        me = self.accounts[ADMIN]
        browser, village, home = self.staff_home(ADMIN)
        plain = [entry[:5] for entry in staff_nav(home, self.ids)]
        self.assertEqual(0, self.reported())
        self.assertIn('Moderation, 0 reported', [entry[2] for entry in plain])

        def renamed(count):
            return [entry[:2] + (f'Moderation, {count} reported',) + entry[3:] if entry[2] == 'Moderation, 0 reported' else entry for entry in plain]

        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        try:
            path, status, home = self.press(browser, home, 'superuser.php')
            self.assertEqual(renamed(0), [entry[:5] for entry in staff_nav(home, self.ids)])
            self.query("INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,0,'Reported here',NOW())", [me])
            item = int(self.query('SELECT LAST_INSERT_ID() AS id')[0]['id'])
            for reporter in (me + 1000, me + 1001):
                self.query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,'',NOW(),0)", [item, reporter])
            path, status, body = self.press(browser, home, 'moderate.php')
            nav = staff_nav(body, self.ids)
            self.assertEqual([entry[:4] for entry in renamed(1)], [entry[:4] for entry in nav], 'one item with two reports')
            self.assertEqual(['Moderation, 1 reported'], [entry[2] for entry in nav if entry[5]])
            self.assertEqual([], page_links(body, self.ids))
            self.assertRegex(body, r"<li class='rz-srow'><div class='rz-srow-text'><b>The Crier&#039;s Board</b><small>Reported by players\.</small></div><b class='rz-count' aria-hidden='true'>1</b>"
                                   r"<span class='rz-sr'>1 waiting</span><div class='rz-srow-acts'><a class=\"button\" href=\"runmodule\.php\?module=criersboard&amp;op=staff\"")
            for address, marked, heading, way in ((offered, 'Moderation, 1 reported', "Crier's Board Reports", ('moderate.php', 'Moderation')),
                                                  (audit, 'Moderation, 1 reported', "Crier's Board Record", ('moderate.php?op=audit', 'Moderation Record'))):
                if address == audit:
                    path, status, record = self.press(browser, body, 'moderate.php?op=audit')
                    self.assertIn('<optgroup label="Modules"><option value="runmodule.php?module=criersboard&amp;op=staffaudit">The Crier&#039;s Board</option></optgroup>', record)
                    hops = self.follow(browser, 'moderate.php?op=audit', {**self.form(record, 'moderate.php?op=audit'), 'show': audit})
                    self.assertEqual([303, 200], [hop[1] for hop in hops])
                    path, status, page = hops[-1][0], hops[-1][1], hops[-1][3]
                else:
                    path, status, page = self.press(browser, body, address)
                self.assertEqual(200, status)
                self.assertEqual([way], self.way_out(page))
                nav = staff_nav(page, self.ids)
                self.assertEqual([entry[:4] for entry in renamed(1)], [entry[:4] for entry in nav], address)
                self.assertEqual([marked], [entry[2] for entry in nav if entry[5]], address)
                self.assertEqual(heading, title(page))
                self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', page), address)
                self.assertNotIn('rz-statsection', page, address)
                self.assertNotIn('rz-statcard', page, address)
                self.assertEqual(footer(village), footer(page), address)
                keys = [n['key'].lower() for n in all_links(page) if n['key']]
                self.assertEqual(sorted(set(keys)), sorted(keys), address)
                path, status, body = self.press(browser, page, 'moderate.php')
                self.assertEqual(200, status)
            # Another module's page marks its own entry still.
            path, status, page = self.press(browser, body, 'runmodule.php?module=lodgebook&op=names')
            self.assertEqual(['Lodge Names'], [entry[2] for entry in staff_nav(page, self.ids) if entry[5]])
            # And each of Moderation's tabs Moderation, whose count every one of them has.
            path, status, page = self.press(browser, page, 'moderate.php')
            for tab, words in TABS.items():
                path, status, page = self.press(browser, page, tab)
                self.assertEqual((200, ['Moderation, 1 reported'], 'Moderation'), (status, [entry[2] for entry in staff_nav(page, self.ids) if entry[5]], title(page)), tab)
                self.assertRegex(page, r'aria-current="page"><span>' + re.escape(words.replace("'", '&#039;')) + '</span>')
                self.assertRegex(page, r'<span>Reported</span> <span class="rz-badge">1</span></a>')
            # The comment moderation flag alone: the page, not the record.
            moderator, _, body = self.staff_home(MODERATOR)
            path, status, body = self.press(moderator, body, 'moderate.php')
            self.assertIsNotNone(self.link(body, offered))
            self.assertNotIn('staffaudit', body)
            self.assertNotIn('op=audit', body)
        finally:
            self.query('DELETE FROM criersboard_reports')
            self.query('DELETE FROM criersboard')
            self.query("UPDATE modules SET active=0 WHERE modulename='criersboard'")
        path, status, home = self.press(browser, page, 'superuser.php')
        self.assertEqual(plain, [entry[:5] for entry in staff_nav(home, self.ids)])
        path, status, body = self.press(browser, home, 'moderate.php')
        self.assertNotIn('criersboard', body)


# The class's database connection: one PHP process that runs each JSON line [sql, parameters] it is sent and answers with
# the rows as one JSON line ({"error": ...} on a failure), on the game's own database layer and configuration file.
# One line of JSON in, one line of JSON out: the rows, or {"error": message}. Any PHP message is an error that names it
# (maintenance task 22f: on CI's PHP, display_errors=1, a message would otherwise be printed before the answer's line).
DB_LOOP = r"""
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');
    db_connect($DB_HOST, $DB_USER, $DB_PASS); db_select_db($DB_NAME);
} catch (Throwable $error) {
    echo json_encode(['error' => 'the database helper could not start: ' . $error->getMessage()]), "\n";
    exit(1);
}
while (($line = fgets(STDIN)) !== false) {
    try {
        [$sql, $parameters] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $rows = db_query($sql, true, $parameters);
        echo json_encode(is_array($rows) ? $rows : [], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    } catch (Throwable $error) {
        echo json_encode(['error' => $error->getMessage()]), "\n";
    }
}
"""


if __name__ == '__main__':
    unittest.main()
