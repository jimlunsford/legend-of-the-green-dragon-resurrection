# Module author guide

For anyone writing a module for Legend of the Green Dragon - Resurrection, or porting one from LoGD 1.1.2. A 1.1.2
module's shape is unchanged: one file `modules/<name>.php` with its `_getmoduleinfo()`, `_install()`, `_uninstall()`,
`_dohook()` and `_run()` functions, the same settings and preferences, and nearly all of the same hooks. What is new
are the rules every page now follows: a Content Security Policy, an entry guard on every internal file, POST and CSRF
for every change, one-use action tokens for game actions, and no secret in a kept page. This guide says what each rule
asks of a module, with the helper to use.

Words in `code font` are functions, hooks, classes, constants, settings or files exactly as the code names them
(`tests/tooling/test_module_author_guide.py` checks that each one exists). `mymodule` stands for your module's name.

**Only the bundled modules install**: 1.1.2's 24; since maintenance task 26, Deimos' Haberdashery
(`modules/haberdasher.php`), the first admitted from the module archive; and since maintenance task 28, Multiple
Cities (`modules/cities.php`), the second, installed off. The Modules page installs a module only if it
is in `resurrection_bundled_modules()` (`resurrection_module_bundled()`); any other installed module may only be
deactivated. A module you write runs on a Resurrection server only after it is admitted into a release (section 9). A
module from the archive is admitted one at a time, only when Jim Lunsford names it in a task (`docs/MODULE-POLICY.md`).

Module code is trusted PHP. It runs with the game's full rights over the database and the server, so these rules are
what keeps a module from undoing the game's protections. They are not a sandbox.

## 1. The entry guard

Every PHP file under `modules/` (the module and any support file in `modules/mymodule/`) must start with this line,
right after `<?php` (and after `declare` and `namespace`, if the file has them):

```php
<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
```

The game's pages (`runmodule.php`, `village.php` and the others) define `RESURRECTION_ENTRY` before anything else, so
the guard passes when the game loads the module. A browser that asks for the module's file directly gets an empty 404:
nothing runs and nothing is printed. The sample server rules (`docs/hosting/nginx.conf`, `docs/hosting/apache.conf`,
`docs/hosting/htaccess`) also refuse `modules/` entirely; the guard protects a host that did not install them.

`tests/unit/EntryGuardTest.php::testEveryInternalFileChecksTheConstantFirst` fails on any file under `modules/`,
`lib/` or `src/` whose first statement is not this check, and
`tests/tooling/test_operator_pages.py::test_internal_files_answer_a_direct_request_with_an_empty_404` asks for them
directly.

## 2. Hooks

A module still registers hooks with `module_addhook()` or `module_addhook_priority()` in its `_install()`, and gets
them in `mymodule_dohook($hookname, $args)`, which returns `$args`. `modulehook()` calls them as in 1.1.2.

### Hooks Resurrection added

- **The `scene` hook.** Each player page shows a scene picture above its text (Phase 5). The hook gets
  `['script' => ..., 'scene' => ..., 'alt' => ...]`: the page's script (such as `runmodule.php`), the scene it will
  show and that scene's alt text. Set `scene` to another scene in `assets/scenes/` (by its file name without the
  extension, such as `forest`), with your own `alt` if you like, or to `''` for no scene. A scene that does not exist is ignored. The
  hook is asked only on player pages. A module's own page shows the fallback scene unless its module is listed in
  `Art::MODULES` or this hook names one.
- **The `creatureportrait` hook.** A foe's card shows a portrait. A creature with no portrait of its own (any creature a
  module adds) gets the portrait of its type. The hook gets `['creature' => ..., 'fight' => ..., 'type' => 'unknown']`;
  set `type` to one of `Art::CREATURE_TYPES`: humanoid, beast, undead, spirit, monster, demon, construct, plant,
  dragon or unknown. Anything else is unknown.
- **The `playerportrait` hook.** The character panel, the phone's header, the strip and the player's card in a fight show the
  player's portrait, their race's by default. Since
  maintenance task 31 (Thornquill's Gallery is the first module to answer it) the hook gets
  `['kind' => 'race', 'id' => ...]`, the player's own race, and a module may set it to another portrait the game's art
  already has: `kind` one of `race` (`id` human, elf, dwarf or troll), `creature` or `master` (`id` the seeded
  creature's or master's id, which has its own portrait in `assets/portraits/creature/kit.json`) or `dragon` (`id`
  `''`, the Green Dragon). Answer with a kind and an id, never a path or markup: core finds the file through
  `\Resurrection\Ui\Art`, names it in the alt text, and shows the race portrait for anything it cannot resolve.
  Since maintenance task 36 the commentary asks it too, for each comment's author: then `$args` also holds `acctid`,
  the author's account id, and the `id` is the author's race. Answer for that account. Since maintenance task 57 every
  list of players and a player's page ask the same way. Without `acctid` (the
  character panel's portrait) the hook means the signed-in player, as before. The game asks once per player on
  a page and keeps the answer for the rest of it.
- **A clan that ends** calls `clan-delete` with `clanid`, once, inside the transaction that deletes it and before its row goes. Since
  maintenance task 89 it is called wherever a clan ends (`resurrection_clan_end()`): when its last member leaves, when the character
  of its last member is deleted, whatever their rank (since maintenance task 89b; until then a leader's alone), and when the list of
  clans finds one with nobody in it.
- **A player's page** (`bio.php`, `lib/player_page.php`; maintenance task 57, and a paper from everywhere since maintenance task 98). Its
  hooks run as often as they did, in the same order and with the same arguments, whichever of its two tabs is open: `biotop`, `clanranks`,
  `specialtynames`, `bio-mount`, `biostat`, `bioinfo`, `bioactions`, `bioend`. `return_link` is where the page's way back leads
  (`badnav.php`, a tab of the feed or `motd.php`), no page of the game's. Where what yours does shows:
  - A number: call `resurrection_bio_number($label, $value)` (`lib/pageparts.php`) in `biostat`, once for each. It is a tile among the
    game's on the tab Honors, after the dragon kills: `$label` is English, translated in your module's namespace, and `$value` plain text, already
    translated ("0 of 288"). The game has the function since `1.2.0`.
  - What you print in `biostat` stands under the tiles, on Honors; what you print in `bioinfo` under the player's own words, and
    what you print in `biotop` and `bioend` at the top and at the foot of the page, on both tabs.
  - `bioactions` stands where the buttons are, after Send Mail, and gets what `bioend` gets. Print a link with the class `button`.
  - **A paper allows nothing, so what leads into the game is left out of what you print** (`resurrection_paper_words()`): a form with its
    button goes, and a link's words stay without the link. A link to another paper (`mail.php`, `motd.php`, `petition.php`, `feed.php`, another
    player's page, a paper of yours in the game's own `runmodule.php?module=cities&op=faq`), to a place on the page or out of the game stays. Until
    task 98 that was so only on a page opened from the feed. A button that changes something belongs on a page of your module.
- **A link to a player's page** is `bio.php?char=` and the account's number, and nothing else (since maintenance task 98): no `ret`, which does
  nothing any more, and no `addnav()`, which would name that player in the links stored for the page. In the game's own pages
  `resurrection_page_address()` (`lib/pageparts.php`) makes it.
- **The portraits a player owns** (maintenance task 98). Edit Your Page (`bio.php?op=edit`) shows the portraits a player may wear, and the game knows none
  but the races' own: a module that gives a player others gives the list and takes the choice. Without a module that answers, the page has no such part.
  - `ownportraits` gets `acctid` (always the signed-in player), `portraits` (an empty array) and `note` (`''`). Add each portrait to `portraits` under a key
    of your own (letters, digits, `:`, `_` and `-`, at most 64): `['kind' => ..., 'id' => ..., 'name' => ..., 'worn' => bool]`, `kind` and `id` as in
    `playerportrait`, `name` plain text already translated, and `worn` for the one they show. One the game's art doesn't have is left out. `note` is a line
    under them, already translated. The page puts the one they wear first, then their race's, then the others by name.
  - `chooseportrait` gets `acctid`, `portrait` (one of those keys, and not the one they wear), `done` (`false`) and `refused` (`''`). Store the choice and set `done` to `true`; or leave it,
    with a sentence in `refused`, already translated, and the page is refused and nothing of it is saved. It runs inside the page's own transaction, with the
    player's account locked: let a database failure through, and don't commit, redirect or print. Check again that the player owns it.
- **The player fight's list** (maintenance task 57). `pvpstart` gets 1.1.2's line whole again as `atkmsg`, with `%s` for the fights left;
  the page shows it in the text color, a number in its own. A row of `pvpmodifytargets` has the player's `race` besides what it had: a row
  you add should have it too, or it shows no portrait. `pvplist()` takes what it took; with an address of your own for `$link` its
  Attack is a link, with the game's own a form that starts the fight.

```php
<?php
function mymodule_dohook($hookname, $args){
	switch ($hookname) {
	case "scene":
		if ($args['script'] === 'runmodule.php' && ($_GET['module'] ?? '') === 'mymodule') $args['scene'] = 'forest';
		break;
	case "creatureportrait":
		if (($args['creature']['creaturename'] ?? '') === 'Lantern Wisp') $args['type'] = 'spirit';
		break;
	case "playerportrait":
		// The author's own preference when the commentary names them, else the signed-in player's.
		if (get_module_pref("showmaster", "mymodule", $args['acctid'] ?? false)) { $args['kind'] = 'master'; $args['id'] = '1'; }
		break;
	}
	return $args;
}
```

The `header-graveyard` hook fires as it did in 1.1.2 (where `page_header()` called it as the graveyard's
`header-{script}`); the graveyard's code now names it itself. The hooks `camplocs` and `stablelocs` still fire, through
`resurrection_object_locations()`: they give the places the pages of a companion and a mount offer under "For hire in" and "Sold in", each a
place where the camps or stables offer it, keyed by the stored value. Since maintenance task 16 the bundled race modules
answer them only while the Cities module is active, as they answer `validlocation`, because only Cities makes their
villages places; a module that adds a place should do the same. A mount or companion stored with a place no hook gives
shows in the editors as available nowhere, with the place named, and a save keeps it until staff choose another.

A module's settings for one mount, one companion, one drink or one creature, declared as `prefs-mounts`, `prefs-companions`, `prefs-drinks`
and `prefs-creatures` in its info, stand on that thing's own page (maintenance task 81; a creature's since task 94, before which they had a
page of their own that the creature's page led to): a line that opens, named as Modules names your module, with what it holds. While your
module is off, staff who manage modules still see and set it there, with a note, and other staff are told it is off. They are saved with the thing, in one press and one transaction, checked by the types you declare; a value
nobody changed is not written, so your declared default stays what an untouched one is. Read one with `get_module_objpref()`. Drinks have
them again, as in 1.1.2 (from the port until this task their address answered "No supported drink object preferences."): `modules/racedwarf.php`
and `modules/cities.php` are the examples.

### Names in the character panel

Since maintenance task 86:

- `getcharstat()` gives a weapon's, an armor's, an animal's and the race's row (`"Equipment Info"`: `"Weapon"`, `"Armor"`,
  `"Creature"`; `"Vital Info"`: `"Race"`) as the panel shows it, ready to print, and `getcharstats()` prints them so. Add to
  such a row and write it back with `setcharstat()`, and the panel shows the result. So it does Multiple Cities' `"Home City"`.
- A buff's name and a companion's name are text with color codes. The panel shows every character of them as typed, and
  what they open ends with them. A companion's row in `"Companions"` is labelled with the name as shown, not as stored.
- A row your module adds or changes is your own, printed as you write it.

### What a module no longer gets

- **No install or upgrade on load.** 1.1.2's `injectmodule()` reinstalled a module whenever its file's date changed.
  Now loading a module never installs or upgrades it: that happens only through the Modules page, the upgrade
  command or `setup.php` (section 8).
- **Module settings are checked by their declared types.** Settings and preferences are declared in
  `_getmoduleinfo()` as in 1.1.2, and `SettingDescriptor::declare()` reads them. A saved value must fit its type
  (`string`, `text`, `textarea`, `bool`, `int`, a bounded `int,LOW,HIGH`, `range`, `floatrange`, `amount`, `enum`,
  `enumpretrans`); `title`, `note`, `viewonly`, `invisible`, `hidden`, `bitfield` and `locked` are shown but never
  saved. Any other type is refused, so a module that declares one cannot be configured.
- **What your settings come to on their page** (`configuration.php?op=modulesettings`, `lib/module_settings_page.php`; since maintenance task
  78b). The page is titled by your module's name, and each setting is a line: your label, "From 1 to 10." under it for a type with a range, and
  its box, or a choice for `bool`, `enum` and `enumpretrans`. A label is one line of plain text: color codes are taken out, and an array label's
  values are filled in. With two `title`s or more each is a heading, without your module's name in front of it ("Lantern Fair - Costs" says
  "Costs"); one alone is left out. A `note` is a quiet line where you wrote it (until then this page left notes out). Only the settings that staff
  changed are stored, logged and told to `changesetting`, all in one save; a stored value your type can't take is shown as it is and kept until another
  is saved. If a rule holds between two settings of yours, such as a lowest and a highest, read them so that your module still works when they are
  stored the wrong way round: the page knows only the pairs of the game's own modules.
- **What Modules shows of your module** (`modules.php`, since maintenance task 78b): its `name`, `version`, `author` and `category`, its `description` where it
  has one, and, while it isn't installed, each module in `requires` and whether it's there. Each is plain text: a color code and a `<br>` leave no mark.
- **Nothing your install or uninstall prints.** What `_install()` and `_uninstall()` print is shown to nobody since maintenance task 78b, nor are
  `debug()`'s lines from them; staff read one line by your module's name, "Lantern Fair is installed. It's off until you turn it on.". To say why a step
  failed, throw: the PHP error log gets a line, and staff the small page.
- **No session for a visitor without its cookie.** 1.1.2 started a session for every request. Since maintenance task
  2 a request without the session cookie keeps nothing between pages unless something calls
  `resurrection_session_keep()` (section 5).
- **No counter in a visitor's links.** 1.1.2 ended every link of the menu with `c=` and a number and the time, so that no
  two pages had the same link. Since maintenance task 88 only a signed-in player's have it, and the links stored for them.
  A visitor's are the address you gave `addnav()`, and `appendcount()` gives a visitor's link back as it is: never read
  `c` from a request, and never expect it there.
- **No redirect from the front address.** 1.1.2's `index.php` sent every visitor on to `home.php`. Since maintenance task
  88 the game's folder and `index.php` answer with the home page itself. It runs as `home.php` there: `header-home`,
  `index` and `footer-home` fire as before, `everyheader` and `everyfooter` say `home`, and `$SCRIPT_NAME` and
  `$REQUEST_URI` are `home.php`'s. There is no `header-index` or `footer-index`.
- **No PHP in a buff, and no `<word>` in its text.** 1.1.2 ran any buff field holding `<word>` as PHP code.
  Now `calculate_buff_fields()` reads such a field only through `\Resurrection\Game\Expression`, which knows the
  expressions the bundled game ships and nothing else. So a buff's text (its name, its messages and every other text
  field) must not hold `<word>`, a word in angle brackets such as an HTML tag. Since maintenance task 22 such a text
  keeps its text as written and no longer stops the player's pages, and one debug log line names the buff; a number
  field holding an expression the game cannot read is refused by `apply_buff()` (`\Resurrection\Game\BuffState`). A buff
  needs no texts: since maintenance task 89 one that heals, strikes, gives back or turns damage and has no `effectmsg` or its
  like does what it does in every kind of fight, and the round says nothing of it.
- **No inactive event from a developer's trigger.** 1.1.2's "Special event triggers" started any event in the list, an
  inactive module's too, though only its first page ran. Since maintenance task 22e a trigger starts only an active
  module's event: an inactive one is listed "Turned off" with no button, and a form that names it is refused, 403. Turn
  your module on to test its event from the list.
- **The email address is not saved from the session.** Since Phase 6 task 13c `saveuser()` never writes
  `emailaddress`, `emailverified` or `emailvalidation`: a module that sets `$session['user']['emailaddress']` changes
  nothing in the database. A player changes the address in Preferences (with the current password, and while account
  mail is on only through a link mailed to the new address); an administrator on the Accounts page.

### Every hook that fires

Every hook name the game, its pages and the bundled modules call at this commit. A name in braces is filled in when
it fires (`header-{script}` is `header-village` on `village.php`, `village-{location}` uses the player's location).
A hook not in this list never fires, and a module that registers it is never called.

`about`, `addpetition`, `adjuststats`, `ale`, `alter-companion`, `alter-gemchance`, `apply-specialties`, `armortext`,
`battle`, `battle-defeat`, `battle-victory`, `bio-mount`, `bioactions`, `bioend`, `bioinfo`, `biostat`, `biotop`,
`blockcommentarea`, `boughtarmor`, `boughtmount`, `boughtweapon`, `buffbadguy`, `buffdragon`, `camplocs`, `censor`, `changesetting`, `charstats`,
`check-create`, `check-login`, `check_su_access`, `checkuserpref`, `choose-specialty`, `chooseportrait`, `chooserace`,
`cities-usetravel`, `clan-applymember`, `clan-delete`, `clan-enter`, `clan-setrank`, `clan-withdraw`, `clanhall`,
`clanranks`, `collapse-nav{`, `collapse{`, `collect-events`, `commentary`, `companionsallowed`, `count-travels`,
`create-form`, `creatureencounter`, `creatureportrait`, `dagnav`, `darkhorsegame`, `delete_character`, `dk-preserve`,
`dkpointlabels`, `donation`, `donation_adjustments`, `donator_point_messages`, `dragonkill`, `dragonkilltext`,
`drinks-check`, `drinks-text`, `everyfooter`, `everyfooter-loggedin`, `everyheader`, `everyheader-loggedin`,
`everyhit`, `everyhit-loggedin`, `faq-posttoc`, `faq-pretoc`, `faq-toc`, `fightnav`, `fightnav-specialties`,
`fightoptions`, `footer-popup`, `footer-{module}`, `footer-{script}`, `forest`, `forest-desc`, `forestsearch`,
`gardens`, `graveyard`, `graveyard-desc`, `grottonav`, `gypsy`, `header-graveyard`, `header-popup`, `header-{script}`,
`healmultiply`, `holiday`, `hprecalc`, `incrementspecialty`, `index`, `inn`, `inn-desc`, `innchatter`, `innrooms`,
`insertcomment`, `lodge`, `mailfunctions`, `master-autochallenge`, `mausoleum`, `mercenarycamptext`, `moderate`,
`moderatepages`, `modify-armor`, `modify-buff`, `modify-weapon`, `modifyuserview`, `mountfeatures`, `mundanenav`, `newday`,
`newday-intercept`, `newday-runonce`, `news-intercept`, `notifyuserprefchange`, `onlinecharlist`, `ownportraits`, `pdkpointrecalc`,
`petitionform`, `petitions-descriptions`, `player-login`, `player-logout`, `playerportrait`, `pointsdesc`, `potion`,
`pre-newday`, `pre-travel`, `process-create`, `process-createclan`, `publicplaces`, `pvpadjust`, `pvpcount`, `pvploss`,
`pvpmodifytargets`, `pvpstart`, `pvpwarning`, `pvpwin`, `raceminedeath`, `ramiusfavors`, `rock`, `runevent_{module}`,
`scene`, `set-specialty`, `setrace`, `shades`, `showformextensions`, `showsettings`, `soberup`, `soldmount`,
`specialtycolor`, `specialtynames`, `stable-mount`, `stablelocs`, `stables-desc`, `stables-nav`, `stabletext`,
`superuser`, `template-{fieldname}`, `training-defeat`, `training-victory`, `travel`, `validateprefs`,
`validforestloc`, `validlocation`, `viewcommentary`, `village`, `village-desc`, `village-desc-{location}`,
`village-{location}`, `villagenav`, `villagetext`, `villagetext-{location}`, `weaponstext`, `}collapse`,
`}collapse-nav`

### The petition's two hooks

`petitionform` runs inside the petition's form, after its box and before "Send to the Staff":
print a field or a line there with `output()` and `rawoutput()`. A petition that is refused shows its form again, so the hook
runs again and your field is empty unless you fill it from `$_POST`. `addpetition` gets what will be stored, by name
(`charname`, `email`, `description`, `abuse`, and `unverified` for a visitor), and returns it: what you add is stored after
these. To refuse one, set `cancelpetition` to `true` and `cancelreason` to why, as text `output()` takes. Since maintenance
task 71 the player gets the small page: the game's two sentences, your reason, whole, and what they wrote, to copy (before: the
same sentences, the words lost). What your hook prints there is not shown: a sent petition answers with a redirect. A link to
`petition.php?problem=` with a text fills the box, and with `&abuse=yes` the text stands quoted over it and is stored as
`abuse`, as before. A letter reported from its own page stands in a petition under a field of its own, `reported letter`, the
game's, which `addpetition` doesn't get.

## 3. Presentation

Resurrection has one UI (`templates/resurrection.htm`, styled by `assets/ui/resurrection.css`). A module prints
classes the stylesheet styles, never inline style: no `style` attribute, no `<style>` element, no `<font>` or
`bgcolor` (the policy in section 4 blocks inline style).

- Text goes through `output()` and `output_notl()`, which escape HTML and turn 1.1.2's color and format codes into
  classes (`appoencode()`: `` `2 `` prints `.colDkGreen`, `` `^ `` prints `.colLtYellow`). A mark before a letter that is no
  code shows both. Markup a module builds goes through `rawoutput()`, and the module escapes every value in it
  (`resurrection_attribute_value()` or `htmlspecialchars()`).
- Buttons: `class="button"`, or `resurrection_button_class()` (`resurrection_button_class(true)` gives the primary
  button, `.button` and `.rz-button-primary`).
- Table rows as in 1.1.2: `.trhead`, `.trlight`, `.trdark`, `.trhilight`.
- Labels: `resurrection_control_id()` on the control, and `resurrection_label_open()` / `resurrection_label_close()`
  around its label text.
- `resurrection_presentation()` returns the attribute or tag for each of 1.1.2's inline looks:

| Call | Prints |
| --- | --- |
| `resurrection_presentation('grid')` | `.rz-grid`: an admin or module table drawn as a grid; on a phone it scrolls inside its own box |
| `resurrection_presentation('grid-fit')` | `.rz-grid` and `.rz-fit`: a player-facing list that fits a phone's width |
| `resurrection_presentation('inline-form')` | `.rz-inline`: a form inside a line of text or a table cell |
| `resurrection_presentation('link-button')` | `.rz-link-button`: a button drawn as a link |
| `resurrection_presentation('larger')`, `resurrection_presentation('larger-end')` | `.rz-larger` around a heading-like line |
| `resurrection_presentation('violet')`, `resurrection_presentation('grey')`, `resurrection_presentation('white')`, `resurrection_presentation('gold')` | a narrator's colored line (`.colBlueViolet`, `.colLtBlack`, `.colLtWhite`, `.colLtYellow`) |
| `resurrection_presentation('typed')`, `resurrection_presentation('pre-wrap')` | `.rz-typed`: text shown as the player typed it |
| `resurrection_presentation('indent')` | `.rz-indent` |
| `resurrection_presentation('plain-link')` | `.rz-plain-link`: a link without its underline |

**A line of news.** `addnews()` stores your line as before, a text with `%s` places and its values, and since maintenance task
71 the Daily News and a player's page draw it the same way (`lib/news_line.php`). Its words are yours, letter for letter; its
colors only say what it names. The line stands in the page's text color, and what you color apart from the sentence is bold when
it has a letter in it: in ``addnews("`4%s`3 found a lantern in `^%s`3.", $name, $place)`` the name and the place. The sentence's
color is the one that most of your own words that begin with a small letter have. A number is never bold, and a value keeps the
colors it brings along, which end with it. After a `` `n `` stands what somebody said: a paragraph of its own under the line, in
italics, without any color.

**The T's of a translator.** A text you print where you translate it, with `output()` or `addnav()`, has its T beside it. One you get from
`translate_inline()` for a button, a label or a line you build yourself has it in the line at the end of the page, "Texts in This Page's Buttons
and Labels", since maintenance task 91 (until then wherever the page stood when you called it): you do nothing for it. After `translate()` or
`sprintf_translate()`, print `tlbutton_clear()` right before the text, or call `resurrection_translator_gather()`, which puts the T's in that line. While
the game collects texts, one without a translation is stored as it reaches the translator, so give it a text with `%s` and its values, never one
with a number or a name put in. A message you hand to `resurrection_refuse_page()`, `resurrection_refuse_paper()` or `resurrection_refuse_popup()`
is a text the page translates; one you made with `sprintf_translate()` and its values, or translated already, is shown as it is, and isn't looked up
again (`resurrection_translator_message()`). Of several texts in one message, `resurrection_translator_together()` translates each and puts them
together. A letter your module sends with `systemmail()`, its subject and body given as arrays, goes out by email in its reader's language.

A label-and-field table that should stack on a phone (each label above its field) takes `.rz-stack`.
`tests/unit/PresentationTest.php` lists every key.

### The way out of your page

Since maintenance task 47 a player's page shows its way out beside its title: on a phone or a tablet in place of its row
in the menu, and at every width when it is the page's only link. In the menu it stands last, under "Leave". Your page
needs no new code for it: add the link with `addnav()` as before, in English, its text starting with "Return to" or
"Back to". The title's control then says the rest ("The Forest"), and its accessible name is your whole text. A
translated text is shown whole. Of several, the nearest place wins: anything before the village and the Shades; of two
equally near, the one added last. The link stays an ordinary nav, with the key it had.

Where the wording says something else, or another link is the better one, name it with
`resurrection_way_out($link, $label)`, any time before `page_footer()`. `$link` is the address as `addnav()` takes it,
`$label` what the control says, in English: it is translated for you, and an array with values works as in `addnav()`.
If the page has a nav to that address already, that nav becomes the way out; if it has none, one is added. A blocked link
is never shown.

```php
<?php
	page_header("The Lantern Shop");
	addnav("Lanterns");
	addnav("Look at the lanterns", "runmodule.php?module=mymodule&op=look");
	// The rules find this one: "The Forest" beside the title.
	addnav("Return to the Forest", "forest.php");
	// Or say it yourself, for a link the rules would not pick.
	resurrection_way_out("runmodule.php?module=mymodule", "The lantern shop");
	page_footer();
```

A staff page has no way out beside its title: its navigation is the staff shell's, below.

A way out can be a press (maintenance task 65): name its address to `resurrection_nav_press()` as well ("A menu row that
is a press", below). Where the page may be shown in a host's older template, which has no control beside the title, add
the link with `addnav()` before you call `resurrection_way_out()`, so that it is a row of the menu there.

A signed-out page (one that allows anonymous visitors) shows a way out only when it names one with
`resurrection_way_out()` and has no other link (maintenance task 49): the control then stands beside the title at every
width and the page has no menu. With any other link, or without the call, a signed-out page is as it was. The words are
never picked for you there, so name both.

A signed-out page of yours tells search engines not to list it (`noindex`, maintenance task 88): only the game's own public
pages are listed (`lib/public_pages.php`). Its tab has the game's name after your title, "The Lantern Shop | Legend of the Green
Dragon: Resurrection". Your page needs no code for either, and a signed-in player's page has neither.

### What just happened

Since maintenance task 48 (`lib/what_happened.php`, loaded on every page) two small parts tell a player what an action
did. A screen reader reads both out when they appear (`role="status"`).

**The done note** is one line with a green edge, for an action whose whole answer is "it is done". It is plain text: a
color code in it is taken out, and HTML is escaped. `resurrection_done_note($text)` shows it on this page, now.
`resurrection_done_note_keep($text)` keeps it for the player's next page, which shows it once at the top of its story, a
paper's or a popup's, and forgets it; use it when your POST answers with a redirect, so a reload repeats nothing. It is kept in the
session only, never in the page `badnav.php` shows again, a refusal leaves it waiting for the page after, and a visitor
without a session gets none. Translate the text first.

```php
<?php
function mymodule_lantern_lit(): never {
	resurrection_done_note_keep(translate_inline("Your lantern is lit."));
	redirect("runmodule.php?module=mymodule&op=shop");
}
```

**The answer** is a box with a gold edge, or the damage color's for something lost: `resurrection_answer($headline,
$lines, $gains, $lost)`. The headline is plain text. The lines are your own story lines, already translated, whole, with
their color codes. Each gain is a list of three: an icon of `assets/icons/` by its name (one that does not exist shows no
icon), the number as it should be read, and the words under it. Pass `true` last when the player lost something. A fight
your module ends with `forestvictory()` or `forestdefeat()` has it already ("A module's fight" in section 5).

```php
<?php
function mymodule_bought(int $price){
	resurrection_answer(translate_inline("A new lantern!"),
		array(translate_inline("`2The old man hands you `^a lantern`2, and it is warm to the touch.")),
		array(array("gold", "-" . number_format($price), translate_inline("gold")),
			array("gems", "+1", translate_inline("gem, found inside"))));
}
```

### A page outside forced navigation: a paper

Since maintenance task 70 the mail, the Message of the day, the petition, the help, the primer and Multiple Cities' part of
the help are **papers**: pages of the game, in its frame and in the same tab, that change nothing of the page the player
left. Until then they opened in a window (`popup_header()`), or on a phone in a new tab.

Make a page of your module's one when a player may open it from anywhere and come back: help, rules, a list to read. Set
`override_forced_nav` to `true` in your module's info (and `allowanonymous`, if a visitor may read it), then call
`paper_header()`, which takes what `page_header()` takes, and end with `paper_footer()`:

```php
<?php
function mymodule_run(){
	if (httpget("op") == "rules") {
		paper_header("The Rules of the Lantern Fair");
		output("`@Bring a lantern. Bring it back.`0`n");
		paper_footer();
	}
	page_header("The Lantern Fair");
	output("The fair is in full swing.");
	addnav("Read the rules", "runmodule.php?module=mymodule&op=rules");
	addnav("Return to the Village", "village.php");
	page_footer();
}
```

- **The way out** is "Back to the Game", to `badnav.php`, which shows the page the player left with its links and forms; for
  a visitor "Home". Name another with `resurrection_way_out()` where your paper has pages inside it.
- **It allows no link of its own.** The links the page the player left allows stay as they were, and so do its kept copy and
  the page they go back to. Link only to papers, or to a page of yours that overrides forced navigation too; `addnav()` on a
  paper shows and allows nothing, and there is no menu and no picture.
- **Everything the frame runs on a page runs there** (`everyheader`, `header-{script}`, `everyfooter`, `footer-{script}`,
  `charstats` and the others), and so do `header-popup` and `footer-popup`, as they did in the window. A due new day does
  not begin there; do not call `checkday()`.
- **Changes** go as in section 5: a POST with a form token. Answer it with a redirect to a paper and
  `resurrection_done_note_keep()`. Refuse with `resurrection_refuse_paper()`.
- `paper_footer(false)` writes nothing to the account.
- **What still is a window**: a page of your own that calls `popup_header()` and `popup_footer()`, which are as they were, and that you
  open with `addnav()`'s fourth argument or `resurrection_popup_attributes()`. The game has none of its own since maintenance task 82b, when the
  page a translator's T opens became a paper. A link with that fourth argument to one of the game's own papers is an ordinary link now,
  with no window and its key on it; write such links without it. A paper's address takes no counter, so a link you print
  yourself needs no `addnav()` for it.

**The mail's own hook**, `mailfunctions`, gets what it always got: a list of `[address, words]`, the mail's own two first
(`mail.php` and `mail.php?op=address`). Add yours to it (`array_push($args, array("runmodule.php?module=mymodule",
"Carrier pigeons"))`). Since maintenance task 70 it runs on Your Mail, and what you add stands at that page's foot as a
quiet link (before: a tab on every page of the mail). The page it leads to must override forced navigation.

### The help and About

Since maintenance task 72 (`lib/help_view.php`):

- **The help's three hooks**, `faq-pretoc`, `faq-toc` and `faq-posttoc`, run in that order as they did, on "New Player Help".
  What you print in any of them stands under the game's topics, in one place, with its own colors and lines (before: over them,
  under them and at the end). `faq-toc` also gets a list to add a topic to, a row like the game's own: the address, the title
  and what it is about, already translated. The address must be a paper's, as above.

```php
<?php
function mymodule_help($args){
	$args['topics'][] = array("runmodule.php?module=mymodule&op=rules", translate_inline("The Lantern Fair"), translate_inline("What to bring, and what to bring back."));
	return $args;
}
```

- **`showsettings`** gets and gives back what it did: `settings`, each "Name,viewonly" under a "Title,title", and `values` by the
  same keys. "Its Settings" shows them as text, a name and a value in a row, after the game's own and before its clock: colors
  go, and HTML in a name or a value shows as it is written. A "bool" is Yes or No, a "note" is a line, and "hidden", "invisible"
  and "password" are not shown. A name with no value stands alone, a title with nothing under it does not stand (before: a form
  of tabs, with HTML in a name rendered). Your rows with no title of your own stand under "Other Settings".
- **On "Its Modules"** your module has its `name` and `version` in a row under its `category`, and your `author` under them as
  you wrote it, with its line breaks and links, without its colors. Your `download` makes the end of the row: an address that
  begins with `http:`, `https:`, `ftp:` or `ftps:` is "Download"; any other words say "Contact Admin for Release"; `core_module`,
  which is for what ships with the game, and nothing at all say nothing (before: "Core Distribution" and "Not publically
  released.").
- **The `about` hook** runs at the end of About, as it did. A link you add there has the page's menu, which has nothing of the
  game's but the way out.

### The forest and its hooks

Since maintenance task 53 the forest's searches are buttons in the page, one press each, and not links in its menu.

- **`forest()`** shows the forest on the page that calls it: the searches, the story, and the menu with the healer, what
  modules add and the way back to the village. `forest(true)` leaves the story out, for a page with words of its own: print
  them first, and the searches stand under them. A second `true`, as in `forest(true, true)`, is for the page of a fight that
  has just ended: a phone then has the healer and the way back over its tabs too.
- **The searches** show only to a player who can search: alive, with no fight stored and no event open, and buffs and
  companions the game can read. With no forest fights left the game says so in their place. They are made when the page is
  finished, so what your hook changes on the player (gold, a turn, a buff) is counted and the first press works. Never print
  a search of your own: its token is the forest's.
- **To hide a search**, block the address it posts to, with its type as 1.1.2's link had it, on a page that shows the forest:
  `blocknav("forest.php?op=search&type=slum")` hides Go Slumming, `blocknav("forest.php?op=search", true)` every one, and
  `blocknav("forest.php?op=dragon")` the Green Dragon's button.
- **The `forest` hook** runs once wherever `forest()` is called: on the forest's page, the healer's with nothing to heal, a
  potion's that left nothing (maintenance task 54), the outhouse's and an event's that ended in the forest, and, as in 1.1.2, on the page of a win in the forest and of a flight,
  after the fight is saved (until this task on neither). The `villagenav` hook runs there too, and `validforestloc` for a
  player who may seek the Green Dragon. Add your links as before. L, S, T, * and G are the searches' keys while they show, so
  a link of yours that asks for one of them gets another. What your hook prints on a win's page stands under the fight's
  lines. For a dead player the hook runs, and the links it adds are left out: the dead have one way on, the Shades.
  Since maintenance task 64, where a bundled event or a visit to the outhouses has just ended, those links stand under the
  searches as quiet links, with their keys, and the page has no menu.
- **The `forest-desc` hook** runs with the story: on the forest's page and a flight's, not on a win's.
- Neither of the two runs during a fight, after a loss, or on the road.

### An event of your module's

An event is what your `_runevent($type, $link)` function does in the forest, on the road, in the graveyard, the village, the
gardens or the inn, registered with `module_addeventhook()` as before. The draw and its chances are as they were. Since
maintenance task 64 it opens by itself (`docs/UI-DESIGN-SPEC.md`, "An event's page").

- **How it opens.** The forest's search, a trip and the graveyard's search save that your event waits
  (`$session['user']['specialinc']`) and lead the player to the page, whose GET runs your function (until this task the search
  showed "Something Special!" and a link the player had to press). So your function first runs on a GET, outside any
  transaction, with no form of the search's in front of it, and `httpget('op')` is `''`. In the village, the gardens and the inn it
  runs on the page itself, as before.
- **A reload runs it again.** Pay nothing on the way in unless your event ends there. While it goes on, set
  `$session['user']['specialinc'] = 'module:mymodule'` and give the page a way on: `addnav("Take the step", $link . "op=step")`, or a
  form of your own that posts to `$link . "op=step"` with `resurrection_csrf_field()` or `resurrection_action_fields()`, and
  `addnav("", $link . "op=step")` to allow it. What changes the player belongs in a POST (section 5).
- **How it ends.** Return with no link on the page. The game clears `specialinc` and `specialmisc` and shows the forest, the road or
  the graveyard under your words. Say what it brought with `resurrection_answer()` ("What just happened" above). A page you end
  yourself with `page_footer()` stays yours, as before.
- **What it looks like.** Your event keeps the page's title and the line "Something Special!". What the search printed before it, a
  `forestsearch` hook's words for example, stands on top of its first page.
- **The `forestsearch` hook** runs in the search's transaction, once a search. What it prints stands there, and links it adds are
  not kept when the search meets an event: that answer leads on and is no page.
- **To listen to an event**, hook the name made of `runevent` and the event's module, `runevent_fairy` for the fairy's. It runs once
  for each page of the event, after its transaction and never inside it, with `type`, `baselink`, `get` and `post` as before. A bundled event has two pages now, its story and its end (until
  this task four, with the two that asked), and gold and a gem one.
- **The bundled events** (the fairy, Foilwench, the stream, the mine, Audrey, gold and a gem) are the game's own: `lib/event_view.php`
  and `lib/event_security.php` draw them and pay them, for those modules alone.

### The healer and the masters

Since maintenance task 54 what the healer sells and the masters' challenge are buttons in the page, one press each, and not
links in its menu.

- **The `potion` hook** runs where it did: on the healer's page while the player's hit points are under the most, and on the
  page a potion gives when it leaves them so. Add your links with `addnav()` as before: they stand in the menu under
  "Potions", which has nothing else in it now. What the hook prints comes last in the page. C and 9 to 1 are the potions' keys
  while they show, so a link of yours that asks for one of them gets another.
- **The `healmultiply` hook** makes every price the page says and takes. It may run once more after a potion, for the prices of
  what is left to heal, so work the factor out from the player as they stand, and change nothing in it.
- **To hide a button** of the healer's, block the address it posts to, as its link had it, before the page ends:
  `blocknav("healer.php?op=buy&pct=50")`.
- **A master's fight.** What your `battle-victory` or `battle-defeat` hook prints stands in the result, right under its heading
  ("You Are Level 10!", "You Have Been Defeated by Dwiredan!"), and what your `training-victory` or `training-defeat` hook
  prints after the master's words and the specialty's, over the button that leads on. Each keeps its words and its colors, and
  each hook runs once, as before. The large numbers are the level's own: say what your module gave in a line.
- **After the fight** `villagenav` runs once (until this task twice), and `validforestloc` is asked where there may be a forest
  to go to. What they print comes last in the page, and the links they add are in the menu.
- **The `master-autochallenge` hook** runs when a truant presses "Fight Your Master", as before, and never when the page is
  shown.

### The shops

Since maintenance task 58 the weapon shop, the armor shop, the stables and the camp show what the player has, then a row for
each thing for sale with its button, then their story (`docs/UI-DESIGN-SPEC.md`, "The shops' card and row").

- **The texts** still come through the `weaponstext`, `armortext`, `stabletext` and `mercenarycamptext` hooks, so a race's or a
  city's words reach the page as before. `desc` and `tradein` are the story under the rows, in the page's text color: their
  color codes are taken out. The words of an answer and a refusal keep theirs.
  - `tryagain` is no longer a link: it is the last line of the answer when a weapon or a piece of armor is not there any more,
    under `nosuchweapon`, with the shop under it.
  - `finebeast`, the stables' five remarks, was the Examine page's: that page is gone, and one of them ends the answer after a
    purchase.
  - `toolittle` is also the answer a quiet link gives for an animal the player cannot pay for.
  - `buynav` is the heading over the camp's rows (until this task a heading of the menu), and `healnav` the heading over the
    wounded. Give them in title case. The camp's own words are now "Hire a Mercenary" and "Heal a Companion".
  - `hire`, new with this task, is the button on each row of the camp: "Hire", and "Buy" in the dwarves' city. Set it and
    `schemas['hire']` to give your camp a word of its own.
- **The `alter-companion` hook** is asked with each companion as a hire would make it at the player's level: `attack`, `defense`,
  `maxhitpoints` and `hitpoints` already have the per-level figures added, once for each row of the camp's page and once in a
  hire, so what your hook changes shows on the row and is what is hired. Until this task the camp's list asked with the stored
  figures and only the hire with the scaled ones. A price your hook changes is the price the button says.
- **The `modify-weapon` and `modify-armor` hooks** run once for each row, as before: `skip` leaves the row out, `unavailable`
  shows it with no button, and `alternatetext` stands in the price's place. The price a button says is bound into its form, so
  a price your hook changes between the page and the press is refused, and nothing is paid.
- **The `boughtweapon` and `boughtarmor` hooks** (new since maintenance task 87) run once in a purchase of a weapon or a piece of
  armor, after the account has it and its strength and before anything is saved, as `boughtmount` does for an animal. They get
  `['old' => ..., 'item' => ...]`: what the account's column held before, and the row bought, of the `weapons` or the `armor`
  table. They run inside the purchase's own transaction (`resurrection_equipment_purchase()`, `lib/equipment_authority.php`): what
  you write commits with it, and an exception undoes the whole purchase, gold and all, so throw only when that is right. What you
  print stands under the shop's own words in the answer. `$session['user']['weapon']` and `['armor']` may be changed there; the
  strength, the worth and the gold are the shop's.
- **A mount with a name of its own.** Core reads two keys of `$playermount` that no table has: `newname` is what a sentence calls
  the animal in place of "your Pony" (`getmountname()`), and `basename` the word Merick puts after "yer". The panel, the bio page
  and the stables' card print `mountname`. `resurrection_mount_named($mount, $name)` (`lib/mountname.php`, maintenance task 87)
  sets all three ("Biscuit", "Biscuit" and "Biscuit the Pony") and keeps what the stables call it as `mountkind`. Set them where the
  row is loaded: in `everyhit-loggedin` for a page, in `boughtmount` for a purchase, on `$args` in `bio-mount` for another player's.
  The new day reads the row again after your hook, and puts the name back itself (`resurrection_mount_name_kept()`). Never write
  any of it to the `mounts` table: that row is every player's.
- **The `stables-desc` hook** prints in its place in the stables' story, and what your `stables-nav` hook adds is in the menu,
  which the page has only when something does. A link you add to the camp is there too.
- **To hide the healing** at the camp, block `mercenarycamp.php?op=heal` as before (`blocknav()` with `true`): the wounded, the
  surgeon's lines and the buttons are then all left out.

### The inn and the bar

Since maintenance task 60 the barkeep's page shows the drinks as rows with a button each, then how drunk the player is,
then "What Else He Has", then his talk; a room is one press; the elixirs are rows (`docs/UI-DESIGN-SPEC.md`, "The inn",
"The barkeep", "The elixirs" and "A room for the night").

- **The `ale` hook** is run where the drinks go: on the barkeep's page and on a bar of your own that calls
  `modulehook("ale")`. The drinks module answers it with the rows (until this task, links of the menu), so what your hook
  prints stands before or after them by its priority. A link your hook adds with `addnav()` stays in the menu under
  "Drinks". It is not run on the page after a drink, which shows the rows alone.
- **The `drinks-text` hook** still gives the bar its words: `title`, `barkeep`, `demand`, `toodrunk`, `toomany`, `return`,
  `returnlink`, `drinksubs` and their `schemas`. `demand` now stands before what is poured and before the line about no
  money, `toodrunk` stands where the rows would when the player is over the limit, and `toomany` is said once. With
  `return` and `returnlink` set, the page after a drink is your bar's: your title (translated under its schema, and shown as it
  is written since maintenance task 91: a `%` in it is a letter; until then the page had no title), the rows, your way back as a link in the
  page under them (its key from the text's `B?`), the village as the way out, and the picture a module's page has.
- **The `drinks-check` hook** is asked as before, for each row drawn and again under the account's lock at a purchase:
  `allowdrink` empty leaves the row out. A drink's line is written from its own row of the `drinks` table
  (`drinks_line()`), so a drink you add describes itself; a modifier that is an expression is not put into words.
- **The inn's links.** A link your `inn` hook adds under "Things to do" is in the inn's one group, now headed "Things to
  Do", before "Get a Room (Log Out)", which stays last with the key it had.
- **Under the barkeep's name.** A link added to the menu section named after him, as
  `addnav_notl(sanitize(getsetting("barkeep","`tCedrik")))` and then `addnav()` by the time
  his drinks are drawn (the bundled elixirs do it in their header hook for the inn), is shown on his page
  under "What Else He Has", with its key; the menu no longer has it.
- **The words.** `inn-desc` and `innchatter` keep their places in the story, which is now in the page's text color; what
  `inn-desc`, `inn` and `innrooms` print keeps its own colors. `innrooms` stands under the room's buttons, before the story.

### The talk

Since maintenance task 55 a page may put its talk first, and a comment's row has a new look. Since maintenance task 96 each line of a talk is a post that can be
liked and answered, its author followed, blocked or reported, the newest on top and the box over it, and a talk of yours gets all of it from the same
call (`docs/UI-DESIGN-SPEC.md`, "Commentary"). Draw no list of lines and no box of your own.

- **`commentdisplay()`, `viewcommentary()` and `talkform()`** take what they took in 1.1.2, and a page of yours that calls them
  shows the talk where it did, with the post, its buttons and its foot. `viewcommentary()` has two more arguments, the last ones, which a place to talk gives it: leave
  them out. `$limit` is how many posts a page shows; a player's share of them is limited no more.
- **`addcommentary()`** comes first on a page that shows a talk, before `page_header()`, as in 1.1.2: it takes a line, and since maintenance task 96 every press on
  a post, each a POST to the address your box posts to (`comment=1` added to your page's). After a press it sends the player back to your page with `refresh=1` in the
  address, or draws a page of its own and ends the request. So let nothing happen on your page before it, and run no event where `comment` or `refresh`
  is in the address.
- **`resurrection_talk_place()`** (`lib/commentary.php`) is for a page whose talk is what a player comes for: a heading, the
  talk, and a short line right under the box. Print it first, and your story under it in an `rz-daystory` block. The heading and
  the short line are plain words, translated in your page's namespace; the arguments between them are `commentdisplay()`'s,
  and so are the hooks that run. It answers false where a module closed the talk: then the heading and the line are not there
  either, and your page leaves out what it says of the talk. The line shows only where the box does.
- **The `viewcommentary` hook** gets each comment once, before it is printed, as `commentline`: the row's own markup, the
  portrait, then the head line (`.rz-comment-head`: the name, the clan's tag, the area's verb, the time) with the three dots beside it, then the words
  (`.rz-comment-text`), where an emote's action stands too now, and the buttons. A reply that is shown passes through it once too, after the post it
  answers, as a row of its own (maintenance task 96). Where a post's replies stand, its row has the comment `<!--rz-post-under-->`, which you leave in. What you return is
  printed. The words and the name hold no color code of the game's any more, only what the player typed: the stylesheet
  gives them their color. No comment is marked as new. "Before your last visit" is an item of the list and no comment, so the
  hook never gets it; a comment that comes in while the page is open does pass through it, as before.
- **A name in the words** may be a link since maintenance task 100: "@Rowan" in a line a player typed at a public place is `<a class='rz-at'>`, to that player's page. The `holiday` hook gets such a line, its
  `type` `comment`, with one character, `"\x1F"`, in the place of each such name, so that your words never change a name that calls somebody. Leave them as many as they are, else your text isn't taken for that line.
- **The time in a row** is one number ("9m", "1h", "3d"), and on a page that stays open the game's script writes it anew. Read
  the comment's date from the `<time>` element's `datetime`, never from its text.
- **The `gardens` and `rock` hooks** run after the talk now: what they print stands under the page's story, the last thing on
  the page. Until this task they ran before the talk.
- **A comment may be an answer to another** since maintenance task 95: `commentary.parent` is the number of the comment it
  answers, 0 for one that answers nothing. Players answer under the post since maintenance task 96, one level deep, at most 50 to a post. A module that reads the lines of `commentary`
  itself, to show them or to count them, takes those with `parent=0`, so that an answer never stands as a line of its own,
  and remembers that `comment` can hold 400 letters. What a player sees also leaves out a locked author and, but in Staff Chat and a
  petition's notes, anyone in a block with the reader: `resurrection_posts_from()` and `resurrection_posts_shown()`
  (`lib/posts.php`) are that rule, for your own query too.
- **A module that deletes lines of `commentary` itself** has nothing more to do: their likes, their reports, whom they call by name and the answers to
  them go at the next daily maintenance, once the line is neither in `commentary` nor in the staff's record of what they took down.
- **A comment is taken only from a page that still stands** (`addcommentary()`). Where the player may not speak at the place any
  more it is refused with 409, what was typed kept. A module that mutes a player (the hook `insertcomment`) takes the box for a reply away too. A line and a reply are
  asked the same questions in the same order, yours first: from a player you mute each is refused with your words, and what was typed is kept.
  Call `viewcommentary()` or `talkform()` on your page as before, and it is right.
- **A post from the feed** (`feed.php`, maintenance task 97) is a line like any other: `insertcomment`, `commentary` and `viewcommentary` run for it with the section it
  goes to. Where that is depends on the page its author stands on. From a page of your module's, with a talk of its own or not, it is the square of the town the player is in
  (the hook `validlocation`), and the capital's where that square isn't public. A place of yours gets its lines from its own page.
- **`recentcomments`** keeps its meaning, the time a new day gives it, for your module. The talk no longer reads it, nor does the
  staff's list of bios since maintenance task 76.

```php
require_once "lib/commentary.php";
addcommentary();
page_header("The Old Mill");
$open = resurrection_talk_place("At the Mill", "mymodule", "Speak up", 25, "shouts", "The wheel is loud.");
rawoutput("<div class='rz-daystory'>");
output("The mill's great wheel turns in the stream, and the flour hangs in the air like fog.");
if ($open) output("Some farmers are leaning on their sacks.");
rawoutput("</div>");
page_footer();
```

### A link in the village

Since maintenance task 56 the village's menu is a map in the page's card (`docs/UI-DESIGN-SPEC.md`, "The village's map"; until
then a column of groups). You add your link as before, with `addnav()` in the `village` hook, under the heading the village
gives in `$args` (`gatenav`, `fightnav`, `marketnav`, `tavernnav`, `infonav`, `othernav`, each in its own schema) or one of your
own. It keeps its key, its address, its entry in the pages the player may open, its translation, its colors and its blocks.
What decides where it shows is its heading:

- **Under Info or Other** (`$args['infonav']`, `$args['othernav']`, whatever the village calls them) it is a quiet link under
  the map, after the game's own and before the log out.
- **Under "Superuser"** (in the `nav` schema) it is one of the staff's links, under those.
- **Under any other heading** it is a tile on the map, after the game's own places, in the order the links were added. The names
  of the headings are not shown there, nor what a `collapse-nav{` hook puts round a section; the hook still runs.
- **Text with no address** (`addnav("text", "")`) and raw HTML (`"!!!addraw!!!"`) stand under the quiet links as they are.

A tile shows your text whole, with its colors, and the small picture of the page it leads to. The game knows the picture by the
page's scene in `src/Ui/Art.php`: a link to a page of the game's shows that page's (`inn.php?op=x` the inn's), and a bundled
module's page the one `Art::MODULES` gives it. Your own module's page has none, so its tile is plain, with the name alone; the
`scene` hook is not asked for a link. A text that begins with "Return to" or "Back to" is the way out beside the title here too.

```php
<?php
function mymodule_dohook($hookname, $args){
	if ($hookname === "village") {
		// A tile on the map, plain: "The Lantern Shop", with the key L if it is free.
		tlschema($args['schemas']['marketnav']);
		addnav($args['marketnav']);
		tlschema();
		addnav("L?The Lantern Shop", "runmodule.php?module=mymodule");
	}
	return $args;
}
```

What your `village-desc` hook prints stands among the village's own lines: after the clock in the main village, after the text
and the clock in a village a module gave its own text. What your `village` hook prints stands last, under the line that leads to
the talk. Both keep their colors; the empty lines round them go. After an event that has ended there are no village lines, and
what the `village` hook prints stands over the talk.

A module that gives a village its own words (`villagetext`) writes them as before. The page shows them in its own text color: in
`text` every color code goes, and in `clock`, `newest` and `talk` the color the line begins with, wherever it comes back, while
the time and the name keep the color you give them. A first line of `text` that is the page's title word for word is not said
twice. `talk` leads to a talk that has a heading of its own, so its last colon shows as a period.

### A game at the Dark Horse

A game your module adds under the old man's "Old Man" heading (the `darkhorsegame` hook, unchanged) is a row on his page
since maintenance task 65, beside the bundled games: your link's words, and "Play". Its page is your own, as before.
While a bundled game holds a bet, the old man asks about it before anything else, so a player with gold on the table does
not reach your row's page from his.

### A menu row that is a press

Since maintenance task 64 a link your module adds can be a press: one tap does it, with no page between that asks. Add the link
with `addnav()` as before, then name it to `resurrection_nav_press($link, $scope, $context)`, with the address exactly as
`addnav()` had it. The row, or the tile on the village's map, keeps its look, its words, its place, its key, its translation, its
colors and its blocks, and is a form with a button that posts to that address with this session's form token and a one-use token.
It works in the menu, in the inn's one group, on the map, on a phone, in a host's own template, and with no script.

- **`$scope`** is a name of your own for the token, your module's for example. **`$context`** is what it is bound to: use what does
  not change while the player stands on the page, the account and its day (`acctid` and `lasthit`). The page may be open for a
  while and its talk goes on, so never bind it to gold or to the time.
- **Your page** spends the token with `resurrection_consume_action($scope, $context)` and checks everything else itself, under the
  lock in `resurrection_player_mutation()`: the price, the limit, whether it may happen at all (section 5).
- **By a GET** the same address must change nothing: show what the press would do, with a button. An old link and a refused press
  lead there.
- **Presses side by side need a scope each** (maintenance task 66). The session keeps one token for a scope, so two presses on a
  page that share one, with different contexts, leave only the last able to work. Name each its own, one for each thing it acts
  on, as `resurrection_healer_companion_scope()` does: `"mymodule-" . hash("sha256", $name)`, for the page and for the route.
- A link that opens a popup cannot be a press. One the page shows as its way out ("Return to ...") can, since maintenance
  task 65: the control beside the title is then the same form with a button.

```php
<?php
function mymodule_dohook($hookname, $args){
	global $session;
	if ($hookname === "inn") {
		addnav("Things to do");
		addnav("P?Pet the Cat", "runmodule.php?module=mymodule&op=pet");
		resurrection_nav_press("runmodule.php?module=mymodule&op=pet", "mymodule",
			$session['user']['acctid'] . ":" . $session['user']['lasthit']);
	}
	return $args;
}
```

### A village on the travel page

Since maintenance task 66 Multiple Cities' travel page lists the villages as rows. A village your module adds (name it in
`validlocation` as the bundled race modules do, with the value `village-` and your race's name, or `village` for a place with no
race, and link it in the `travel` hook with `addnav()` to `runmodule.php?module=cities&op=travel&city=` and the name, encoded
for an address) is a row by itself: its name, who lives there (your race's own word, translated under `race`, with the
unknown portrait), how safe the road is and "Set Out", which pays in one press. Any other link your module adds in the `travel`
hook stays in the menu, and what `pre-travel` prints stands over the rows. A link to where the player stands is not shown.

### The Hunter's Lodge's lists

Since maintenance task 66 the lodge's door and its Points page hold two lists. What your `pointsdesc` hook prints stands under
"What Points Buy": print with `$args['format']` and add to `$args['count']`, as before; with a count of 0 the page says there is
nothing to buy yet. The `donator_point_messages` hook's `messages` still has `default`, the staff's grant: while you leave it as
it is, it is the row "From the Staff". Put another text there or take it out and the row goes; your text, and any message you add,
stand under "How to Get Points", printed as before. Both hooks now run on the door too, the page a player with no point sees.

Since maintenance task 87 the bundled Lodge's Book sells there. While it is on, `resurrection_lodge_ways()` has "Slay the Green
Dragon" first, and the `lodge` hook, for a member inside, prints under the shelf, before the line that says what pays points; until
then it printed at the page's end. A link your hook adds is in the menu under "Use Points", as before, and the page has a menu only
when something does. The hook runs on the page a purchase gives too (`runmodule.php?module=lodgebook`), once a page. With The
Lodge's Book off, the page, the menu and the hook's place are as they were.

### What your new day hook prints

Since maintenance task 51 a choice of a race or a specialty and a begun day answer with a redirect, and the page after it
shows what the hooks printed. For `setrace`, `set-specialty`, `newday-intercept`, `pre-newday` and `newday`:

- Print with `output()` as before. Your lines stand whole on the page after, in the order they were printed: a choice's in
  a box or as the story, a day's under its list and its button. A tag a color code left open is closed for you.
- Your hook runs once, inside the transaction, and never to draw a page: a reload shows the kept lines again. They are kept
  in the session for this player and this game day only.
- Do not call `page_header()`, `addnav()` or `page_footer()` there: there is no page yet, and the title is the page's.
- `newday` and `pre-newday` get `turnstoday`, and since 1.1.2 a module adds its part as `, My Module: 2`. The page's list
  shows it under the forest fights as "2 from My Module", or "1 lost to My Module" for a negative one, as plain text. Use a
  label with no comma or colon in it, and add the same number to `$session['user']['turns']`: when the parts do not add up
  to the turns the day ended on, or one cannot be read, the list shows the number alone. A part of 0 is not shown.

`chooserace` and `choose-specialty` run when the question is drawn, for the bundled modules only: they print their own words,
and the page adds the card, the button and its form.

### A staff page of your own: the staff shell

Since maintenance task 13 every page only staff can open renders in the staff shell (`lib/staff_shell.php`; the design
is in `docs/UI-DESIGN-SPEC.md`, "Staff screens"): the game's header with a Staff mark and the Mail control, a side
navigation in place of the nav column (Staff Home; Players, World, Game and Records; Back to the Game), the page's own
links under "This page" above its content, no character panel, and the game's own footer. 1.1.2's Grotto is gone: its
links are that navigation, on every staff page. A module's admin page gets the shell as the game's own staff pages do:

- **Call `superusernav()`** (`require_once "lib/superusernav.php";`) after `page_header()` and before the page's own
  `addnav()` links. For a signed-in account with a staff flag that gives the Grotto (any flag but debug output,
  infinite days, view source and never expire), that call puts the page in the shell, and the page's own links go under
  "This page" with their keys and headings. For anyone else, such as a player your module lets open its editor, the
  page keeps the player frame and the link `superusernav()` always gave such an account, Return to the Mundane.
- **List the page in the navigation** by adding its link in the `superuser` hook under the "Module Configurations"
  heading, as in 1.1.2. The shell runs the hook once a page and shows each link it adds under World, "Module editors",
  with the key the Grotto gave it, marked as the current entry on any page of the module it names. Name the link as
  the page's title (the text you give `page_header()`), so the entry and the page match, as Bounties (Dag's Bounty Lists until maintenance task 82b) and
  Drinks (the Drink Editor until task 81) do. No page of a module that is off opens, whatever its address says: 1.1.2 opened one
  with `admin=true` in it, and `runmodule.php` has not read the word since 2026-09-13. What the hook prints shows only on Staff Home.
- **Check the account's flag on the page itself**, with `check_su_access()` or your own check, as before. The shell
  only chooses which entries to show; it guards no page.
- **Print no frame of your own and no Return link.** Staff Home (`superuser.php`) and Back to the Game (`village.php`)
  are in the shell on every staff page, at the addresses `superusernav()` gave. The `grottonav` and `mundanenav` hooks
  still run: a module that handles the `mundanenav` hook replaces Back to the Game, as it replaced Return to the
  Mundane; one that handles the `grottonav` hook adds its own link, which goes under "This page", and Staff Home stays.
- Papers (`paper_header()`) and popups (`popup_header()`) never use the shell.

```php
<?php
function mymodule_dohook($hookname, $args){
	if ($hookname == "superuser") {
		addnav("Module Configurations");
		addnav("Lantern Editor", "runmodule.php?module=mymodule&op=editor");
	}
	return $args;
}

function mymodule_run(){
	check_su_access(SU_EDIT_CONFIG);
	page_header("Lantern Editor");
	require_once("lib/superusernav.php");
	superusernav();
	addnav("Lanterns");
	addnav("Add a lantern", "runmodule.php?module=mymodule&op=editor&sub=add");
	output("`2The lanterns of the village.`n");
	page_footer();
}
```

### A staff list: the admin table

`lib/admin_table.php` makes a staff list that is a table (the design is in `docs/UI-DESIGN-SPEC.md`, "Admin tables"): a
caption, header cells, one Actions column of named buttons and links, and a card a row on a phone. From maintenance task 15
the game's own staff lists were made with these helpers. No page of the game's own is built with the table's helpers since the
staff's pages were rebuilt (maintenance tasks 74 to 82b), but they still work for a module's admin page. Each helper returns
markup for `rawoutput()`; a value from the database goes through `output_notl()` (colour codes) or
`resurrection_admin_text()` (escaped once), as before.

The game's own lists are rows now, made with `lib/staff_parts.php`: `resurrection_staff_find()` for the find over a list,
`resurrection_staff_rows()` of `resurrection_staff_row()` for the list, each row with its button and what else is done under
"More" (`resurrection_staff_button()` for a link, `resurrection_staff_press()` for a POST), `resurrection_staff_note()` for a
line over or under it, and `resurrection_admin_pager()` for a long one. What each takes is said over it in the file.

- `resurrection_admin_summary()`: the line over the list, its count in words.
- `resurrection_admin_filter()`: a filter on the page, a row of chips, each a link to an address the page always
  answers, the chosen one marked. It takes the place of a row of `addnav()` links that chose rows. Every chip is offered
  to the navigation check.
- `resurrection_admin_table_open()`: the table, its caption (what the list holds and in what order) and its header row;
  a column given as `[label, address]` is a sort link.
- `resurrection_admin_row()` and `resurrection_admin_cell()`: a row in the game's zebra, and a cell named for its column,
  which is the label a phone shows above the value. `resurrection_admin_group()` heads a group of rows.
- `resurrection_admin_actions()` and `resurrection_admin_actions_close()` around the row's actions:
  `resurrection_admin_link()` for a link, `resurrection_admin_post()` for a POST button with the fields its page checks
  (since maintenance task 20 it never asks in the browser: a one-way action asks in its handler, "Asking first" below),
  and `resurrection_admin_note()` where an action is missing, saying why ("Deactivate first to delete").
- `resurrection_admin_empty()` for an empty list, `resurrection_admin_table_close()`, and `resurrection_admin_pager()`
  for a long list.

```php
<?php
function mymodule_lanterns(array $rows){
	require_once("lib/admin_table.php");
	rawoutput(resurrection_admin_summary(count($rows) . " lanterns."));
	rawoutput(resurrection_admin_table_open("Every lantern, by name", ["Name", "Actions"]));
	if ($rows === []) rawoutput(resurrection_admin_empty("No lantern yet.", 2));
	foreach ($rows as $i => $row) {
		$url = "runmodule.php?module=mymodule&op=editor&sub=del&id=" . (int)$row['id'];
		rawoutput(resurrection_admin_row($i) . resurrection_admin_cell("Name"));
		output_notl("%s", $row['name']);
		rawoutput("</td>" . resurrection_admin_actions("Actions")
			. resurrection_admin_post("Delete", $url, resurrection_action_fields("mymodule-del-" . (int)$row['id'], (string)$row['name']))
			. resurrection_admin_actions_close() . "</tr>");
	}
	rawoutput(resurrection_admin_table_close());
}
```

### Asking first

An action that cannot be undone asks first, on a page from the server, and nowhere else; an action that can be set back
asks nothing. The rule is in `docs/UI-DESIGN-SPEC.md`, "Asking first": maintenance task 20 made it every staff page's,
and maintenance task 21 the whole game's, a player's own actions too (deleting one's character in Preferences, a clan
leader removing a member).

Its handler checks the request (its CSRF token, and its one-use intent with `resurrection_consume_action()`) and then,
before it changes anything, calls `resurrection_staff_question()`. The first press shows the question and ends the
page, having changed nothing: the question names the thing and what is lost, its button posts the same address again
with `confirmed=1`, a fresh token and a fresh one-use intent bound to what the question showed, and Cancel is a link
back. Only that answer returns from the call, and the handler goes on to do the work. The question itself, the page's heading, is
in title case, as every one of the game's is since maintenance task 89b. It asks with JavaScript off, and a
stale or replayed answer is refused (409), as the Modules page, Referring Sites, the title reset, the dangerous Game
Settings and every Delete on the game's own staff lists do.

```php
<?php
function mymodule_delete(int $id){
	require_once("lib/admin_table.php");
	$rows = db_query("SELECT name FROM " . db_prefix("mymodule_lanterns") . " WHERE id=?", true, [$id]);
	if (count($rows) !== 1) return;
	$name = (string)$rows[0]['name'];
	resurrection_consume_action("mymodule-del-" . $id, $name);
	resurrection_staff_question("runmodule.php?module=mymodule&op=editor&sub=del&id=$id", "Lantern Editor",
		"Delete This Lantern?", $name, ["It is deleted for good."], "Delete the lantern",
		"runmodule.php?module=mymodule&op=editor", ["mymodule-del-" . $id, $name]);
	db_query("DELETE FROM " . db_prefix("mymodule_lanterns") . " WHERE id=?", true, [$id]);
}
```

The question's helper is named for the staff pages it was made for, and a player's page uses it the same way. There is
no question in the browser any more: 1.0.0's browser dialog (the data-rz-confirm attribute and its PHP helper) was
removed in maintenance task 21, because with JavaScript off there was no dialog and the action ran without asking. A
module that used it calls `resurrection_staff_question()` instead.

### The hooks staff pages call

Besides `header-{script}` and `footer-{script}` on every page, the staff pages call these. Each is in the list of every
hook that fires (above):

- The `superuser` hook: on every staff page, as the shell builds the navigation's Module editors; what a module prints
  in it shows only on Staff Home.
- The `grottonav` hook and the `mundanenav` hook: from `superusernav()` (above).
- The `check_su_access` hook: from `check_su_access()`, after the flag check passed, with `enabled` and `level`; set
  `enabled` to false to refuse the page (403).
- The `changesetting` hook: when Settings, or a module's settings page, saves a setting that changed, with `module`,
  `setting`, `old` and `new`; the save logs the change in the game log first.
- The `modifyuserview` hook: an account's page in Accounts, with the form's fields and the account, before it is drawn. A title
  you add is a line of its own that opens, after the page's ten, with your fields under it; add read-only fields alone
  (`viewonly`, `viewlist`), since the save refuses a field it does not know.
- The `validateprefs` hook: when staff save a module's preferences for a player in Accounts; set `validation_error` to
  refuse the save with that text. Since maintenance task 94 a refused save answers 400 with the page again and everything
  typed still in it: your text stands at the top, and a value your declaration's type doesn't take never reaches the hook,
  the page saying why beside its box.
- The `delete_character` hook: when an account is deleted, by staff in Accounts, by the player or by expiry, inside
  the deletion's transaction; set `dodel` to false to stop it, and nothing is deleted.
- The `specialtynames` hook and the `clanranks` hook: Accounts' edit form, for the names it shows.
- The `moderate` hook: Moderation's list of places, to add a module's own comment sections. They stand under "Modules" in its choice
  "Where", and the page shows no section that isn't in the choice (maintenance task 76).
- The `publicplaces` hook (maintenance task 95): which places to talk are public. What is said at a public place is in the
  game's one feed (`feed.php`, maintenance task 97) for every player, with your name for the place over its time ("The Old Mill · 9m"); any player may like and report it, and the living may speak there. Since maintenance task 96 it is also kept
  until its author or staff take it down, as long as your module names the place, where the lines of a closed one go after `expirecontent` days. And since maintenance
  task 100 "@Rowan" in what a player types there calls Rowan: it is a link to his page, the line stands in his Replies and counts on his Feed button, and your place's box lists the players while a name is written. A
  place nobody names is closed: what is said there is for who is shown its page. So name yours only when anybody may read it. The
  hook takes the list, a place's section with its name as plain text, and you give it back with your own added:

  ```php
  case "publicplaces":
      $args['mymodule'] = translate_inline("The Old Mill");
      break;
  ```

  A section is at most 20 letters, digits, `-` or `_`, and the name loses its color codes. The game's own closed places stay closed:
  `superuser`, `shade`, `veterans`, `hunterlodge`, and every section that begins with `clan-` or `pet-` is left out, in capitals or not.
  What is on the list already can't be renamed or taken out, in capitals or not. The public places of the game are `village`, `inn`, `gardens`, `motd`
  and `waiting`, and since maintenance task 97 eight pages that show no talk, where a post from the feed goes while its author is there: `at-forest`, `at-healer`,
  `at-bank`, `at-weapons`, `at-armor`, `at-stables`, `at-training` and `at-mercenaries`; `darkhorse` and the four races' villages are on it while their module names them through the `moderate` hook.
- The `moderatepages` hook (maintenance task 41): a staff page of the module's own for moderation, with how many reports
  wait on it. Add one entry under your module's own name:

  ```php
  case "moderatepages":
      $args['mymodule'] = array(
          'name' => translate_inline("My board"),
          'link' => 'runmodule.php?module=mymodule&op=staff',
          'audit' => 'runmodule.php?module=mymodule&op=staffaudit',
          'open' => mymodule_open_reports(),
      );
      break;
  ```

  `link` and `audit` count only as that module's own `runmodule.php?module=mymodule` address: a page with another link is
  left out, and another audit address is dropped. `audit` may be left out; `open` is a whole number. The game calls the
  hook once a page, through `resurrection_moderate_pages()`, and drops what it prints or adds to the navigation; a hook
  that throws is logged and offers nothing. The page is a row on Moderation, under what players reported, and its audit one of the choices under "Show" on its
  tab Record (for staff with the Moderation audit flag); the staff navigation's Moderation entry reads "Moderation,
  3 reported", what waits in the game's own list and every module's `open` together; the module's page and its audit mark Moderation
  there (until maintenance task 99 the audit marked an entry of its own, Moderation Record); and Staff Home counts it under Waiting for You. The hook only offers the addresses: the page itself checks the flag
  on every request, a form's POST included, and calls `superusernav()` for the staff shell. None of the bundled modules has such a page since
  maintenance task 101, so here is the smallest one whole:

  ```php
  <?php
  if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

  function mymodule_getmoduleinfo(){
      return array("name"=>"My Board", "version"=>"1.0", "author"=>"You", "category"=>"Village");
  }

  function mymodule_install(){
      module_addhook("moderatepages");
      return true;
  }

  function mymodule_uninstall(){
      return true;
  }

  function mymodule_dohook($hookname, $args){
      if ($hookname == "moderatepages") {
          $args['mymodule'] = array(
              'name' => translate_inline("My board"),
              'link' => 'runmodule.php?module=mymodule&op=staff',
              'audit' => 'runmodule.php?module=mymodule&op=staffaudit',
              'open' => 0, // how many reports wait on it
          );
      }
      return $args;
  }

  function mymodule_run(){
      $audit = httpget('op') == "staffaudit";
      check_su_access($audit ? SU_AUDIT_MODERATION : SU_EDIT_COMMENTS);
      require_once("lib/superusernav.php");
      require_once("lib/staff_parts.php");
      page_header($audit ? "My Board's Record" : "My Board's Reports");
      superusernav();
      if ($audit) {
          resurrection_staff_way_out("moderate.php?op=audit", translate_inline("Moderation Record"));
          output("Nothing was taken down.");
      } else {
          resurrection_staff_way_out("moderate.php", translate_inline("Moderation"));
          output("Nothing was reported.");
      }
      page_footer();
  }
  ```
- The `petitions-descriptions` hook: under the Petitions list's lines on what each status is for.
- The `mountfeatures` hook: Mounts, once for each row; what a module adds to `features` stands under the mount's "More" since maintenance
  task 81 (in a Features column until then). To give a mount a setting of your module's, declare `prefs-mounts` (section 2).
- The `creatureportrait` hook (section 2): Creatures and Masters, since maintenance task 80, for each that has no portrait of its own, with
  its stored row as `creature`.
- The `stablelocs` hook and the `camplocs` hook: the places on the pages of a mount and a companion (section 2).
- The `donation` hook and the `donation_adjustments` hook: when staff add contributor points.

## 4. The Content Security Policy

Every page is sent with this policy (`SecurityHeaders::POLICY`):

```
default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'
```

A browser runs only the game's own script files, loads only its own stylesheets, images and fonts, and sends forms
only to the game. So a module must not print:

- an inline script (`<script>` without `src`), an event handler attribute (`onclick`, `onchange`, `onsubmit` and the
  others) or a `javascript:` URL;
- inline style (section 3);
- anything from another site: images, fonts, scripts, frames or a form that posts elsewhere.

`tests/unit/InlineContentTest.php::testNoShippedSourcePrintsWhatThePolicyRefuses` scans every shipped PHP file,
modules included, for each of these.

**Behaviors.** 1.1.2's inline scripts became data attributes that `assets/ui/behaviors.js` reads on every page
(`resurrection_behaviors_script()` loads it). Use the helper where there is one:

| What | Attribute | Helper |
| --- | --- | --- |
| Open a link as a popup window | `data-rz-popup` | `resurrection_popup_attributes()` |
| Give a field the focus when the page loads | `data-rz-focus` | `resurrection_focus_marker()` |
| Send a form when its select changes | `data-rz-autosubmit` | |

`assets/ui/behaviors.js` documents the others at its top. Every behavior is an enhancement: the page must still work
without it.

**A behavior of your own** goes in a static script file, loaded with `<script src="..." defer></script>` and driven by
data attributes on your markup. Put the file under `assets/` in its own folder (`assets/<module>/`), not under
`modules/`: the sample server rules refuse every request for `modules/`, so a browser would never get it. Give the
folder its own license file: `assets/LICENSE` covers only the game's art (`assets/scenes/`, `assets/places/`,
`assets/portraits/`, `assets/icons/`, `assets/events/`).

**`csp_mode` is the host's call.** The `csp_mode` setting (Settings, "Content Security Policy") is `enforce` by
default. `report-only` sends the same policy as `Content-Security-Policy-Report-Only`: the browser blocks nothing and
writes each violation to its own console (the policy names no report address, so nothing is sent anywhere). `off`
sends no policy. A host may use report-only for a while to see what a module breaks. A module must work under
`enforce`, must not ask hosts to change the setting, and must not send its own policy header.

## 5. State changes: POST, CSRF and action tokens

A request that changes anything (gold, a preference, a table row, a setting) must be a POST with a valid form token:
the session's CSRF token while a player is signed in, and for a visitor who is not signed in a token signed for that
form and bound to the visit's form cookie, `rzform` (maintenance task 2). `resurrection_csrf_field()` and
`resurrection_require_post()` choose the right one, so the same form works for both. A GET page shows a form and
changes nothing. A game action also carries a one-use action token, so a repeated or replayed form is refused.

| Helper | What it does |
| --- | --- |
| `resurrection_csrf_field()` | the hidden CSRF field for a form: the session's token for a signed-in player, else a visitor's token for the form it names, as in `resurrection_csrf_field('mymodule-form')` (with no name, `AnonymousForm::DEFAULT_PURPOSE`). A name is 1 to 64 lower-case letters, digits and hyphens, starting with a letter |
| `resurrection_require_post()` | stops the request with 403 unless it is a POST with a valid token: the session's while a player is signed in, and a visitor's token never passes for a signed-in player; else a visitor's token for the form named, the name the form gave, as in `resurrection_require_post('mymodule-form')`, whose cookie matches. Refused: on a game page, the small page (see "How a module refuses") titled "Not Now", with "That action has expired. Nothing was changed." and one wide button back to the player's own page, saving nothing; elsewhere the plain text "Invalid form submission." (`resurrection_refuse_action()`), but for the game's own forms outside a game page, which say so in a frame (maintenance task 50, `resurrection_refuse_form()`), to a GET of the form's address too since maintenance task 71. A paper of yours, or a page in a popup, may do the same: name its refusal with `resurrection_form_refusal()`, given a function that ends with `resurrection_refuse_paper()`, or in a popup `resurrection_refuse_popup()`, and status 403, before the check |
| `resurrection_action_fields()` | the CSRF field and a one-use action token for a scope and a context |
| `resurrection_content_form()` | the opening `<form method='POST'>` tag with both, the action allowed as a navigation target (`addnav('', $url)`) |
| `resurrection_consume_action()` | checks both and uses the token up; 409 if it is gone or does not match: on a game page, the same small page with a button to the village (or the Shades), kept as the player's last page; elsewhere the plain text "Expired or repeated action." While a fight is stored that its route can continue, the button leads back to that fight (maintenance task 52). A third argument, `true`, is for a form that starts, fights or leaves a fight: sent again, it gets the page its first press gave ("A module's fight" below) |
| `resurrection_refuse_page()` | refuses your page's request with a status and message: on a game page, the small page: your title, your message in the page's own text color (your color codes in it stay) and one wide button, the way out (your `[label, address]`, or the village, the Shades for the dead), with no picture and no menu, kept as the player's page and made the return page, writing only the navigation; elsewhere your plain text. Use it in place of a bare status and text on a page a player can come back to. Its last argument, optional, is what the player typed into the refused form, a list of `[label, text]`, shown under the message read-only so it is not lost (maintenance task 4) |
| `resurrection_refuse_paper()` | the same for a paper, as `mail.php`, `motd.php` and `petition.php` have it (maintenance task 70; section 3, "A page outside forced navigation"): the game's frame with your title, your message, what the player typed, one wide button, your `[label, address]`, and "Back to the Game" beside the title; nothing of the page the player left changes, and with its last argument `false` nothing is written at all. Your message may be a list, a text with `%s` and its values, as `output()` takes it. A visitor who is not signed in gets the same page, with nothing kept and no session started |
| `resurrection_refuse_popup()` | the same for a page that opens in a window, with the window's own frame and one wide button, a link inside it (maintenance task 4; the game's own mail and Message of the day until maintenance task 70). On a page that called `paper_header()` it is `resurrection_refuse_paper()` |
| `resurrection_checkday_on_rollover()` | on the GET of a page whose form a new day would refuse: begins the due new day first (`checkday()`, whose Continue comes back to your page), else leaves `checkday()`'s mark, so a replay of the page after the rollover (`badnav.php`, as a sign-in does) begins it first. `resurrection_day_rolled_over()` says whether the game day has rolled over since the player's new day (unfinished race or specialty choices are not a rollover); refuse a POST that arrives after it with `resurrection_refuse_page()`, before your action token is used |
| `resurrection_player_mutation()` | runs your change in one transaction with the player's account locked and checked again; a `DomainException` rolls it back |

**A visitor who is not signed in.** Since maintenance task 2 a request without the session cookie (every request from
a crawler or a monitor, and a visitor's first page) runs on a session kept in memory: `$session` and `$_SESSION` work
as usual while the page runs, but nothing in them reaches the next request, and the game sends no session cookie and
leaves no session file. Do not count on them to carry a visitor's state from one page to the next. If a later request
truly needs it (a message to show after a redirect, as a failed sign-in's), call `resurrection_session_keep()` first:
it starts the real session with what the request has put in `$session`, sends the cookie, and returns whether a session
is open (false only where the game keeps none, as in `webcron.php` and `cron.php`). A session file for every
crawler is what this change removed, so keep one only when the visitor needs it. A signed-in player's session is real,
as before. A form a module prints on a page a visitor sees (the `index`, `create-form` and `petitionform` hooks) gets
the visitor's token from `resurrection_csrf_field()`; fields added inside the sign-up form share that form's token. An
action token (`resurrection_action_fields()`) is kept in the session, so a form that carries one on such a page needs
`resurrection_session_keep()` on the page that prints it, or the POST is refused with 409. No bundled module prints a
form on such a page.

**Signing up** (maintenance task 50). The hooks of a sign-up, in the order they run, each once a request:

- `create-form`, inside the form, before its button: whenever the form is shown, so also when a refused sign-up comes back.
  No password is in `$_POST` then.
- `check-create`, when every field of the form is right: `name`, `email` and `sex`. Set `blockaccount` to refuse the sign-up.
  Since this task your reason in `msg` is shown over the form, as in 1.1.2: text with its color codes, never HTML, so
  translate it first. Without `msg`, or with an empty one, the player reads one sentence that names no reason. The game's
  sign-up limit (`signup_hourly`) is asked before it (maintenance task 84): the hook isn't called once the limit is reached,
  and a sign-up it refuses counts.
- `process-create`, when the account is made: the same with `acctid`. The account is read again after it, so what you change
  in its row is what signs in.
- `check-login`, then `player-login`: a good sign-up now signs the player in at once, as `login.php` does
  (`resurrection_sign_in()`, `lib/sign_in.php`), so both follow `process-create` in the same request, with `create.php` the
  page. Neither runs when the address must be confirmed first or the game is full; the player's first sign-in runs them then.
  If your module holds the account back in `process-create` (`locked`, or a text in `emailvalidation`), or a hook throws,
  the player is told that the character is made and to log in.

**The game's limits on comments and mail** (maintenance task 4). A comment a player posts through the comment form
(`addcommentary()`) is refused, with nothing stored, once the player has posted the number the `comment_post_limit`
setting allows within the seconds the `comment_post_window` setting gives; a comment your module stores for the
player with `injectcommentary()` is not checked, but it is counted among them. So is a comment its author took down since. A name in one that you write calls nobody (maintenance task 100). A message a player sends from the mail
form is refused over the `mail_send_limit` setting within the `mail_send_window` setting's seconds; mail your module
sends with `systemmail()` is never refused by that limit, but unless it is the game's own mail (sender 0) it is counted
for the player whose request sent it. Either way, what your module posts or sends for a player uses up that player's
allowance.

**Email** (maintenance task 6). A module that sends an email sends it through `resurrection_send_email()`
(`lib/systemmail.php`), the game's one send function, which `systemmail()` uses for a player's new-mail notice. It
checks both addresses and the subject, sets the fixed headers and sends through the transport the host chose in the
configuration file: PHP's `mail()` or SMTP. Since maintenance task 19, `From` names the sender beside the address: the
host's "Sender name for game mail" (`mailfromname`), unless a fifth argument names another (`''` sends the address
alone); a CR, LF or NUL in it sends nothing. Never call `mail()` yourself or open a connection of your own: such mail
would skip the host's transport and the address checks, and `tests/unit/MailMessageTest.php::testNoPlayerValueInHeaders`
and `tests/unit/MailSmtpTest.php::testTheSmtpClientAndTheUpdateCheckAreTheGamesOnlyNetworkConnections` fail on it. The
function returns true only when the transport accepted the message; mail is best effort, so treat false as "not sent"
and go on, and the PHP error log says why. Build a link in a mail only from `resurrection_server_url()`, never from the
request, and never put a secret in a mail.

**How a module refuses.** Never answer a player with a bare status and text (a status code set, then an exit with a
line of text): the page has no frame and no link, so the player is stuck (Jim's rc.2 to rc.4 server tests found three
such dead ends). A refusal is the small page (maintenance task 48): a title, a message and one wide button, the way out,
which is the page's only link. Refuse with `resurrection_refuse_page()`, or, for an expired or repeated form, let
`resurrection_require_post()` and `resurrection_consume_action()` answer. Give exactly one way out, chosen in this order (Phase 6 task 27):

1. While a fight is stored that its route can continue, that fight. Since maintenance task 52 core does this for every
   refusal on a player's page, whatever way you name: the forest's, the road's, a master's, a torment, a player's and the
   Green Dragon's fight (`resurrection_fight_way()`). For a fight on a route of your own, name it yourself.
2. Else the page the request came from, when a GET of it only shows it (a form page, never an address that acts).
3. Else pass `null`: the village, or the Shades for the dead.

The message says what did not happen and that nothing was changed ("You did not buy a lantern. Nothing was
changed."). It never tells the player to reload, to ask for a fresh form, to repair stored state or to ask an
administrator; that guidance is the host's (host guide, section 12). In this repository,
`tests/tooling/test_no_bare_refusals.py` finds every bare status and text in every PHP file, bundled modules included,
and fails on one outside its listed exceptions.

Every bundled module refuses this way (Phase 6 task 28), and none is listed as an exception; a module file listed there
would need a reason of its own. Their ways out show the order at work:

- The Dark Horse games (`game_dice`, `game_stones`, `game_fivesix`): the game's own page while the tavern is open, since
  its GET only shows the game's form (`resurrection_darkhorse_game_refuse()`); a stored wager the game cannot read goes
  to the tavern's Main Room instead, as do the tavern's own refusals (`resurrection_darkhorse_refuse()`), or the
  forest once the player has left it. The old man and his games leave such a wager as it is, so that it never turns into
  a new one; the way out of the Main Room opens all the same, empties it and writes a line in the debug log (maintenance
  task 93).
- Cedrik's potions and Seth's song: their own page (the potions, the bard). The lovers: the inn, because their page's
  GET checks the same state and would refuse again; but a try that comes after the day's visit, or after the player
  changed, goes back to her page or his, whose GET shows it (maintenance task 61). A drink: the bartender, or the bar a
  race module's `drinks-text` hook names. Each goes through `resurrection_inn_refuse()`, whose title is the inn's name. A drink, an elixir or a room
  refused because something changed says why, in the game's words, and leads back to that place (maintenance task 60).
- Dag's bounty office: Dag's table. Crazy Audrey: the village from the press on its map, her baskets from her game. The outhouses:
  their own page, whose GET shows the visit as it stands (until maintenance task 64 the forest).
- For the dead, each of those passes `null`: the Shades.
- The staff editors a module adds (Bounties, Drinks): their own list, dead or alive, as the game's
  own staff pages are.
- Multiple Cities: the road's fight while one waits there; else the travel page, whose GET only shows the places to go
  (its form page for one place only shows that place's form); another route's fight (the forest's, the Dragon's) is that
  route's to continue, and the way is there.

**A fight on a route of its own** (maintenance task 28, Multiple Cities' road). A module that runs a fight outside the
forest stores it in the player's `badguy` as the forest does, with its own type in the options and on each enemy, and
reads it back with `\Resurrection\Game\ForestCombatState::read()`, naming that type (`'travel'` is the one besides
`'forest'` the class takes): the schema is the forest's, and neither route continues the other's fight. Each round is a
POST with an action token whose context binds the stored fight, as `forest.php`'s does; `battle.php` runs the round
inside `resurrection_player_mutation()`, and the outcomes are `forestvictory()` and `forestdefeat()`, as in the forest.
`resurrection_combat_forms()` prints the special abilities' forms for the fight, posting to the address its second
argument names (by default `{type}.php?op=specialty`), and their POST is consumed with the scope `{type}-specialty`.
A secured event (`resurrection_run_event()`) runs only at the places it names, the forest (`forest.php?`) and, since
maintenance task 28, the road (`RESURRECTION_CITIES_ROAD`), whose refusals lead back to the road; the Dark Horse tavern
returns only to a page in `RESURRECTION_DARKHORSE_RETURNS`. Only these routes are known: a new one is a core change.

**A module's fight** (maintenance task 52). A page that runs `battle.php`, or calls `show_enemies()`, gets the fight page
whole (`docs/UI-DESIGN-SPEC.md`, "The fight page"): the cards with what the request changed, the bar with automatic fighting
under it, the round's lines, the result, then the groups. Whatever your page prints before `battle.php` opens the round's lines.

- **Your lines** keep their words and colors. Print a hit of your own as the round does with
  `resurrection_battle_line()`: a text with a `%s` for each name and the last for the number, the names, the number, and
  whether the damage is yours; a name goes in as a value.
- **A form in the bar.** Give the form's HTML to `resurrection_battle_action()` with a group: `'main'` is the bar, where the
  first button is twice as wide and the others stand beside it; `'auto'` is the row right under it, of equal buttons, whose
  heading only a screen reader has (until maintenance task 89b it stood under the lines); `'special'` and `'other'` are the
  groups under the lines. Only one button of a page is the gold one (`resurrection_button_class()`). Before you call `show_enemies()` on a
  page that only shows a stored fight, set the global `$options` from the stored fight: its `type` picks the portraits.
- **Its win and its loss** (maintenance task 53). `forestvictory()` and `forestdefeat()` take what they took, and give and
  take what they did. Their words are now the answer ("What just happened" in section 3): the foe's name in the heading, a
  heading for each foe of a win, every other line of the game in its order, and the gold, the experience and a gem as
  large numbers. On a page with a battle screen it stands under the cards and over the round's lines, and what your
  `battle-victory` or `battle-defeat` hook printed is in it. On a page with none, it is a box where you called the function.
  - After a win nothing leads on by itself: add your links with `addnav()` as before. A form of yours may stand right under
    the result: give its HTML to `resurrection_battle_next()`.
  - `forestdefeat()` adds the two ways on in the page, the Land of the Shades and the news, allows both, and ends the page,
    unless its third argument is `false`. Add no way back of your own: the dead cannot use the forest or the village.
- **A key.** Put what `resurrection_button_key()` returns, for one letter, one digit or, since maintenance task 53, `*`, in
  the `<button>` tag, in a fight or on any other page. F and R are Fight and Run and 1 to 4 the abilities. The button shows
  the key as the menu does, and the key presses the button. A key a link on the page has stays the link's, and your button
  then has none.
- **Once.** A page sends one of a fight's forms, once: a second press while the next page loads does nothing. For a form
  outside the battle screen, put what `resurrection_button_once()` returns in its `<button>` tag.
- **A form sent twice** (a reload, a double press) gets the page its first press gave, with a 409, and nothing is done,
  when your route calls `resurrection_fight_form_again()` before anything else and spends the form's token with
  `resurrection_consume_action()` and `true` as its third argument. Any other old form gets the small page. Never write your
  own answer for a used form, and never do the action again.

The **scope** names the action (your module's name, or `mymodule-buy`). The **context** binds the token to the state
it was shown for: the account and what the form does, such as the player's id and the step. Never put `authversion` or
anything else that changes on every sign-in in a context, or a page kept from before a new sign-in can never be sent
(Phase 6 task 9). The callback of `resurrection_player_mutation()` may change the player and the database rows. It
must not call `page_footer()` or `saveuser()`, exit, flush output, or change a table's structure.

```php
<?php
function mymodule_run(){
	global $session;
	require_once 'lib/content_editor.php';
	$url = 'runmodule.php?module=mymodule&op=buy';
	$context = (string)$session['user']['acctid'] . ':buy';
	page_header('The Lantern Seller');
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
		output('A lantern costs %s gold.`n', get_module_setting('cost', 'mymodule'));
		rawoutput(resurrection_content_form($url, 'mymodule', $context)
			. '<button class="' . resurrection_button_class(true) . '">'
			. htmlspecialchars(translate_inline('Buy a lantern'), ENT_QUOTES, 'UTF-8') . '</button></form>');
		addnav('Return to the Forest', 'forest.php');
		page_footer();
	}
	resurrection_consume_action('mymodule', $context);
	try {
		resurrection_player_mutation(function () {
			global $session;
			$cost = (int)get_module_setting('cost', 'mymodule');
			if ($session['user']['gold'] < $cost) throw new DomainException('Not enough gold.');
			$session['user']['gold'] -= $cost;
			set_module_pref('lanterns', (int)get_module_pref('lanterns', 'mymodule') + 1, 'mymodule');
			output('You buy a lantern.`n');
		});
	} catch (DomainException $error) {
		// The way out is the seller's page: its GET only shows the form.
		resurrection_refuse_page(409, 'You did not buy a lantern. Nothing was changed.', 'The Lantern Seller',
			'You did not buy a lantern. Nothing was changed.', ['Return to the Lantern Seller', $url]);
	}
	addnav('Return to the Forest', 'forest.php');
	page_footer();
}
```

`page_footer()` ends the request, so the GET branch stops there. Read request values through `\Resurrection\Http\Input`
(`Input::choice()`, `Input::integer()`, `Input::string()`, `Input::boolean()`) and answer 400 to a value it refuses.
Settings and preferences saved from the Settings page (its module settings) and the Accounts page are already POSTs
with CSRF and an action token; a module needs none of this for them.

Every `Resurrection\` class under `src/` loads itself: every page and command requires `src/autoload.php` first, so a
module needs no `require` for `\Resurrection\Http\Input` or any other of them. A module that catches a failure and
answers it with a 5xx writes one line to PHP's error log first, `\Resurrection\Http\FailureLog::record($error)`: it
names the page, the class and the file and line, never the message, which can carry SQL or a submitted value
(`tests/unit/FailureLogTest.php` checks every shipped module).

## 6. Secrets on a page

1.1.2 keeps each signed-in player's last page in the database (`accounts_output`): `badnav.php` shows it again, and the
Accounts page shows it to administrators. Two rules keep secrets out of that copy:

- **Form tokens are handled for you.** `KeptPage::keep()` replaces the CSRF token and every action token in the kept
  copy with a marker, and `KeptPage::replay()` fills the markers from the session that shows the page again. Use the
  helpers in section 5 and print no token any other way.
- **A secret goes through `resurrection_secret_output()`.** A password, a key, a one-time code or anything else the
  player or an administrator must see once: print that part of the page with
  `resurrection_secret_output($html, $secret)`, naming every secret value in it. The page is sent with
  `Cache-Control: no-store`, and the kept copy (`resurrection_secret_kept_copy()`) has the part replaced by a note.

```php
<?php
function mymodule_show_code(string $code){
	resurrection_secret_output('<p>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</p>', $code);
}
```

- **A part that is the player's alone goes through `resurrection_private_output()`** (maintenance task 70). It is no secret to
  the player, but staff must not read it in the kept copy: whom they follow or block. `$html` is shown
  now and never kept, as above. When "Back to the Game" would show the copy without it, the game opens the page again by
  its own address instead, once, if the page was the answer to a GET and showed no real secret. So print it on a page whose
  GET is right to do twice. Print it for every player, with nothing in it (`''`) where there is nothing to tell, and keep
  the addresses your page allows the same for all: otherwise the copy, or the links, tell what the part says.

Mark every parameter that carries a secret `#[\SensitiveParameter]`, so it never shows in a stack trace. Never put a
secret in a URL, a navigation link, `debuglog()`, mail or a module preference.

## 7. SQL

Every value goes into a query as a bound parameter, never into the SQL text:

```php
<?php
function mymodule_lanterns_of(int $acctid){
	$rows = db_query('SELECT value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=?',
		true, ['mymodule', 'lanterns', $acctid]);
	return (int)($rows[0]['value'] ?? 0);
}
```

- `db_query()` takes the SQL, whether a failure stops the page, and the values for its `?` placeholders.
- `db_prefix()` gives a table's name with the server's prefix; pass it a literal table name.
- A name that is not a literal (a column chosen from a list) goes through `db_identifier()`, which allows only letters,
  digits and underscores, and must be on the reviewed list in `docs/RESCAN-TASK3-20261023.md`.
- `tests/unit/SqlSweepTest.php::testEveryValueInterpolatedIntoSqlIsOnTheReviewedList` scans every shipped PHP file,
  modules included, and fails on any value written into SQL text that is not on that list.
- Create your tables in `_install()` with `synctable()` or after checking `db_table_exists()`, as the bundled `dag` and
  `drinks` modules do. `synctable()` changes a table only where it differs from your descriptor, each column read as the
  server reports it, so a call on a table that already matches changes nothing, on MariaDB and MySQL alike (maintenance
  task 22e; until then each call altered every column declared NOT NULL, and on MySQL 8.4 every integer declared with a
  width, and a NOT NULL `enum` you made with capitals got its values in lower case, the stored ones with them). An
  `enum`'s or a `set`'s values keep the case you write them in, when the game makes, reads or changes a column
  (maintenance task 22f; until then it wrote them in lower case, so a stored `Mage` read back as `mage`). A table the
  game made in lower case before then is changed once, at your next `synctable()`, to your descriptor's values, each
  stored value with them. Name each key `key-<name>`, as 1.1.2 asked.

## 8. Versions and upgrades

A module's version is the `version` in its `_getmoduleinfo()`. Raise it with every release of the module that changes
anything it installs: hooks, tables, settings, preferences or the data it keeps. For a bundled module also raise it in
`resurrection_bundled_module_versions()`; `tests/unit/UpgradeTest.php::testBundledModuleVersionsMatchTheModuleFiles`
fails when the two disagree.

When an installed bundled module's stored version is older than the code's, `resurrection_upgrade_state()` reports the
database as behind and the game stops for an upgrade. `scripts/upgrade.php` or `setup.php` then calls
`resurrection_upgrade_module()`, which wipes the module's hooks with `module_wipehooks()`, runs its `_install()` again
and stores the new version. So:

- `_install()` must be safe to run again on a database that already has the module: register every hook, create a table
  only if it is missing, change a table with `synctable()`, and never reset the players' data.
- A version never goes down. A stored version newer than the code's makes the database "ahead": the game and the
  upgrade command refuse to run on it, and `setup.php` does not answer.
- Every release must upgrade cleanly from the one before (`docs/VERSIONING.md`).

## 9. Admission

`docs/MODULE-POLICY.md` decides which modules ship. Before a module ships in a release:

- **The review.** Its provenance, licensing, author attribution, dependencies, runtime compatibility, database
  behavior, security, gameplay behavior and fit with the release goals are reviewed, with every support file and asset.
  A module is admitted as a specific version, "APPROVED FOR RESURRECTION", with a component record in
  `docs/LICENSING-AND-PROVENANCE.md`. A module from the archive is admitted only when a task names it, and the kinds
  `docs/MODULE-POLICY.md` keeps out are not admitted.
- **Certification.** It is certified as the bundled modules were (`docs/BUNDLED-MODULE-CERTIFICATION.md`): install,
  activate, deactivate, reactivate, reinstall, its settings and preferences, its hooks, events and gameplay, and all
  modules active together, with tests in `tests/unit/ModuleCertificationTest.php`.
- **Registration.** It is added to `resurrection_bundled_modules()` and `resurrection_bundled_module_versions()`, and
  the rules in this guide hold: the entry guard, no inline script or style, POST and CSRF for every change, no secret
  in a kept page and no unreviewed SQL. The tests named in each section must pass.
- **On by default.** A module a fresh install turns on is also in `resurrection_recommended_modules()`. An upgraded game
  gets it from a step in `upgrades/` that installs and activates it with the fresh install's own functions,
  `resurrection_install_bundled_module()` and `resurrection_activate_installed_modules()`, as
  `upgrades/0011-haberdasher.php` does for Deimos' Haberdashery: a module upgrade (section 8) runs only for a module
  already installed. `tests/unit/UpgradeTest.php` holds the upgraded game equal to a fresh install.
- **Off by default.** A module a fresh install installs but leaves off is in `resurrection_bundled_modules()` only. An
  upgraded game gets it from a step that installs it with `resurrection_install_bundled_module()` alone and activates
  nothing, as `upgrades/0012-cities.php` does for Multiple Cities; the host turns it on in Modules.
- **The record.** Every behavior it adds or changes is recorded in `docs/CHANGES-FROM-1.1.2.md`.

## What 1.1.2 had that is gone

These went with the surfaces and skins Resurrection removed. A ported module that relies on one gets nothing.

- **Hooks that no longer fire:** `rawsql-execphp`, `rawsql-execsql`, `rawsql-modphp`, `rawsql-modsql` (with the SQL and
  PHP console), `validatesettings` and `mod-dyn-settings` (with 1.1.2's raw module settings save, replaced by the typed
  settings editor on 2026-09-13).
- **With the skins (Phase 5 task 15):** the `template` cookie and skin selection, the `defaultskin` and `homeskinselect`
  settings, the `theme` setting type, and every 1.1.2 skin in `templates/`. A module that printed markup for a skin
  prints the classes in section 3 instead.
