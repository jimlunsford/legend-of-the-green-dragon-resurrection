# Release Notes: Legend of the Green Dragon - Resurrection 1.2.0-rc.1

2026-12-31. The first test build of `1.2.0`, the release after `1.1.0`. Cut by `docs/RC-CUT-CHECKLIST.md` on the
maintainer's go; the tag is `v1.2.0-rc.1`. Read with the [1.1.0 notes](RELEASE-NOTES-1.1.0.md): everything there still
holds unless this page says otherwise. Every change from 1.1.2, with the old behavior, the new behavior and why, is in
[CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md).

## What This Test Build Is For

Every page of the game was rebuilt after `1.1.0`, the players' and the staff's. Five modules are new, and so is the
art. All of it has run only on local test installs and in CI. This build puts it on a real server.

It's a candidate to try, not the release. Run it on a test server, or on a server whose backup you've taken and can
restore.

## The Short Version

- **Every page is new.** One press where there were two or three, on a phone as on a desktop. The answer stands at the
  top of the page. What you can't do says why. The game's own story, talk and jokes are all still there.
- **The numbers of a fight are 1.1.2's.** The few things that do change play are listed
  [below](#what-changed-in-play).
- **Five new modules.** A hat shop, a gallery for titles and portraits, and names and colors for sale at the Hunter's
  Lodge are on. More than one village, and a notice board, are there for a host to turn on.
- **New art and new fonts:** 25 scenes, 318 portraits and 20 icons.
- **Talk comes in by itself.** No reload.
- **The staff's pages are rebuilt too:** one list, one form and one way to answer.
- **A host has three things to do:** back up, run seven upgrade steps, and add two rules to the server for
  `robots.txt` and the sitemap. If you changed the page template, there's a
  [fourth](#if-you-changed-the-page-template).

The [README](../README.md) has pictures.

## What Changed Since 1.1.0

### The Page

- A page is in the order it's read: its title, the way out, the picture, the menu, the story, the character. On a
  phone the way out stands beside the title. Your numbers are in the header, or in a strip under it, where the
  character panel isn't beside the page.
- A refusal is a small page with a title, what went wrong, what you typed and one button. Almost nothing answers with
  a bare line of text.
- Most actions that can't be undone ask on a page of their own, with what will happen.
- The mail, the Message of the Day, the petition, the help and the primer open in the same tab, not in a small window.
  "Back to the Game" shows the page you left as you left it.
- The game works without scripts, as before. Messages that come in by themselves, the counts under a box and the keys
  need them.

### Getting In

- Home says what the game is, with a new character and the sign-in form side by side, and what's going on right now.
- A sign-up that's refused comes back with what you typed and what to fix. A good one signs you in and goes straight
  on. A new player sees six pages from home to the village, where there were eleven.
- An invited friend sees who asked, and an invitation counts again: the player who sent it gets the points when the
  friend reaches level 4.
- A new day lists what it brought and why, then tells its whole story.

### The Village

- The village is a map: each place a tile with a small picture and its name, with its key and what it's for except on
  a phone, and the forest one wide button.
- The weapon and armor shops and the stables show what you have, then a row for each thing with its price and its
  button, then the story. The camp and the inn's barkeep have the rows too. What you can't pay for says how short you
  are. The bank, the healer, the training yard, Dag and the gypsy show what you came for, then the story.
- A button does what it says or nothing. When a price changed after the page was drawn, the press is refused and
  nothing is paid.
- Talk is one short row a comment, with the player's portrait. A line marks what's new since you were here. New
  messages come in every 15 seconds while the page is in view, until 15 minutes pass without a touch.
- Players have one row on every list. A player's page has their portrait, their numbers and the news about them.

### Fights and the Forest

- Every fight has one page: your side beside theirs, what the round cost each, Fight, and Run where you can run, in
  the same place every round, then what happened, with the damage in bold. The keys F, R, 1 to 4, 5, 0 and U press the
  buttons.
- Against several foes you choose the one to hit, as in 1.1.2.
- The next search stands on the page of a win. A search that meets an event leads straight to it.
- A win or a loss in the forest, a level, a day and a Dragon kill say what they brought or took in large numbers.
- The graveyard, the Shades, the Green Dragon, the dragon points, the Dark Horse and its games have pages of their own
  kind.

### The New Modules

Three are on after an upgrade, as in a fresh install. Two are installed and off. The Modules page has them all, with
their settings.

- **Deimos' Haberdashery (on),** by Red Yates, from the module archive. A shop on Market Street that sells one thing:
  a hat, as large as you can afford. It does nothing else.
- **Thornquill's Gallery (on),** new. Buy back an earlier dragon kill title until your next kill, or show the portrait
  of a creature or a master you've beaten. A player's page gets honors, a motto and up to five links.
- **The Lodge's Book (on),** new. The Hunter's Lodge sells colors in your name (100 points), a name for your weapon,
  your armor or your mount (50 each) and ten nights at the inn (25). Points only, never gold, and nothing in it
  changes a fight. The host sets each price.
- **Multiple Cities (off),** by Eric Stevens, from the module archive. Each race gets its home village, with a road
  between them and its dangers.
- **The Crier's Board (off),** new. A notice board in every village, with notices, replies, follows, reports and
  blocks. Before you turn it on, read the host guide's [section 16](HOST-GUIDE.md#16-what-staff-find-where): somebody
  has to read what players report.

### Clans, Mail and the Rest

- The clans' pages are rebuilt. A player who is accepted, turned down or taken out gets a letter, and so does everyone
  who had asked a clan that's gone.
- A letter that's too long isn't cut any more. It's refused with how many letters too long it is, and your words stay
  in the box. A reply's box starts empty, with the letter folded under it.
- The help is four topics, and its questions open where they stand. Preferences is one page of parts, each saved by
  itself.
- A wrong current password in Preferences counts as a failed sign-in does.

### For Staff

- Staff Home says what waits for somebody, what the server needs and what changed lately.
- Every list is rows, with one find where it has one. A form says all that's wrong at once, each beside its box, and
  keeps what you typed. A save writes only what you changed, and an editor or an account's page says so when somebody
  else changed it meanwhile.
- Moderation is one list in the order things were said, with "Delete" and "Delete and Ban".
- A player's petition can be answered from its own page, by a letter.
- Settings has a find that works without scripts, and each of its ten groups is saved by itself.
- The editors for creatures, masters, weapons, armor, mounts, companions, drinks, titles, taunts, bounties, messages
  and polls are rebuilt on one shared form. Rude Words is rebuilt too.
- Some pages have a new name: Stats is Numbers, "Nasty words" is Rude Words, "Dag's Bounty Lists" is Bounties, and
  "Untranslated texts" is Texts to Translate.

### For Hosts

- The game answers `/robots.txt` and `/sitemap.xml` from its Game address, tells a search engine what each public page
  is, and gives a shared link its picture.
- The setup page has four steps and says everything that's wrong with the install form at once.
- When the game is down it says so in plain words to players, and in a line that opens to you.
- A ban can hold a whole IPv6 address. A setting can hold a long text.
- The platforms are the same: PHP 8.4 or 8.5, with MariaDB 10.11 or 11.4, or MySQL 8.4.

### For Module Authors and Translators

- The [module author guide](MODULE-AUTHOR-GUIDE.md) has every new hook, and these new parts: answers, refusals, a
  page's way out, a link that's one press, and the portrait a player shows.
- A game in another language has many new texts to translate. [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md) names
  many of them, task by task. Collecting them works again: Texts to Translate, "Collect What Has No Translation". Turn
  it off when you're done, since pages are slower while it's on.

## What Changed in Play

Prices, chances, rolls and what a fight pays or takes are 1.1.2's, but for these:

- **Points for a Dragon kill.** While The Lodge's Book is on, each kill gives 25 points. The upgrade pays the same for
  every kill before it.
- **A flawless win gives no extra turn once your master is waiting.** At low levels a strong character could fight in
  the forest without end.
- **A master's challenge asks for its experience once,** when it begins, as in 1.1.2.
- **A fight with another player goes on to its end** when they sign in during it. The winner takes no more than they
  have left by then.
- **A master moved to another level by the staff has that level's numbers.**
- **The staff can put at most 1,000,000,000 gold in bounties on one player.** With more, nobody could win it.
- **A fight that can't go on ends with the next game day,** and nobody won it. The day says so.
- **A clan ends when its last member's character is deleted,** and a Founder who stays keeps the rank when a Leader's
  character is deleted.

## Upgrading From 1.1.0

Follow the host guide's [section 9](HOST-GUIDE.md#9-upgrade): back up the database and the configuration file, upload
this build into a new folder beside the old one, then apply the upgrade with a shell or with `setup.php` and a new
setup file. Until it's done players see "Back Soon".

Seven steps run, in order:

| Step | What It Does |
| --- | --- |
| `0011-haberdasher` | Installs Deimos' Haberdashery and turns it on |
| `0012-cities` | Installs Multiple Cities, off |
| `0013-gallery` | Installs Thornquill's Gallery and turns it on |
| `0014-criersboard` | Installs The Crier's Board, off, with its six tables |
| `0015-lodgebook` | Installs The Lodge's Book and turns it on, and gives each player 25 points for every Dragon killed so far |
| `0016-ban-address-length` | Lets a ban hold an address of 40 letters |
| `0017-longer-values-and-a-comma` | Lets a setting hold a long text and an account a mount numbered above 255, and puts the space in "Vampirus, the Bat God" |

- **See them first.** With a shell, `php scripts/upgrade.php --dry-run` lists what's pending and changes nothing; `php
  scripts/upgrade.php --backup-confirmed` applies it. Without one, `setup.php` lists it before you press Upgrade.
- **From an older version,** upgrade through each release in turn: `1.0.0` to `1.1.0` first, with the 1.1.0 notes,
  then to this. `1.1.0-rc.3` has the same database as `1.1.0`.
- **No 1.1.2 database is upgraded.** Every Resurrection game starts from a fresh install.
- **There's no way back but your backup.** `1.1.0` refuses a database this build has upgraded.

### Two Rules for the Server

`/robots.txt` and `/sitemap.xml` are made by the game, so the server has to send them to it. Copy the new sample
rules, or add the two rules to yours: the host guide's [section 3](HOST-GUIDE.md#sample-server-rules). A `.htaccess`
you carried over lacks them.

### If You Changed the Page Template

Start again from the new `templates/resurrection.htm` and make your changes in it. 68 of its parts are new and 8 are
gone, so `1.1.0`'s file no longer fits the pages. Its credit line is `1.1.0`'s too, which the game's check doesn't
take any more, so until the new file is there the game draws its built-in frame.

### After Upgrading, Check

1. Every page's footer reads "Version: Resurrection 1.2.0-rc.1, based on LoGD 1.1.2 Dragonprime Edition".
2. The host guide's [section 8](HOST-GUIDE.md#8-checks-after-the-install) checks pass.
3. `/robots.txt` answers, and the sitemap address in it does too. If they don't, set the Game address in Settings.
4. Sign in as a player. The village is a map, Market Street has two new shops, and a player with a Dragon kill has
   points at the Hunter's Lodge.
5. Sign in as staff. Staff Home says what the server needs.
6. On Modules, turn Multiple Cities or The Crier's Board on if you want them. With Multiple Cities on, say on each
   drink's page whether the dwarves' bar serves it. None is served there until you do.
7. If your server compresses files, have it compress `image/svg+xml` too. The scenes shrink to about a third.

## Known Issues

Fixed since `1.1.0`, and gone from its list: refusals in plain text, a clan that ended without its hook, the Message
of the Day's archive without its newest month, and texts without a translation that nothing collected.

Still so:

- **Mail is best effort,** through PHP's `mail()` or an SMTP server the host names. A message that can't be handed
  over is logged and the game goes on. Until the host turns account mail on, there's no recovery by email.
- **Sign-ups, comments, player mail and sign-ins have limits.** Anything beyond those, a CAPTCHA or limits at the web
  server, is the host's.
- **People who share one network address share its sign-up count:** a school, an office or a carrier's network can
  make 5 accounts an hour among them. The number is in Settings.
- **Two requests at the same moment can both pass the sign-up or the comment limit.** A comment or a letter that's
  been deleted no longer counts toward its limit.
- **The forgot-password page can be slow** where the server can't finish a page early, which is anything but PHP-FPM
  or LiteSpeed. It sends its mail before it answers, and holds every answer to 1.5 seconds.
- **The name lookups for the SMTP server and for GitHub's update check aren't bounded** by their time limits.
- **Host the game on a domain no other site shares.** A site that can set cookies for the game's domain could plant a
  form cookie of its own.
- **Mail sent while the Game address isn't set** says "(Server URL not set or not valid)" where its link would be.
- **Referring Sites holds what browsers send,** which is most often the site and not the page.
- **The staff's menu beside the page needs a recent browser.** In an older one it's the Menu at every width, and works
  the same.
- **The Grizzly Bear is offered only in Qexelcrag,** the dwarves' village. While Multiple Cities is off that's no
  place, so no camp offers it. The companion editor can give it another.
- **Kept as 1.1.2 has it:** clearing the `lgi` cookie gets around a ban on a browser; the names of weapons, armor and
  titles take color codes; the healer brings hit points above the most back to it when his page opens; and the
  mausoleum sobers the dead.

## Licenses and Credits

- **The game's code and text:** Creative Commons Attribution-NonCommercial-ShareAlike 2.0, with the LoGD terms in
  `LICENSE.txt`. The project is noncommercial. The original authors' notices and credits stay as they are, on every
  page.
- **Resurrection's changes and its art:** Copyright (c) 2026 Jim Lunsford. The changes are under the game's terms, the
  art under Creative Commons Attribution-ShareAlike 4.0 (`assets/LICENSE`).
- **The credit on every page and paper,** under the original authors' own: "Resurrection: Copyright (c) 2026 Jim
  Lunsford. A Phoenix 2:33 LLC Project.", with its two links. It's the credit section 4(d) of CC BY-NC-SA 2.0
  describes, and `NOTICE` quotes that section in full.
- **The three modules built for the game,** Thornquill's Gallery, The Crier's Board and The Lodge's Book, are Jim
  Lunsford's own work, offered under the GNU AGPL, version 3 or later, with an added permission to run them with LoGD,
  or under the game's terms, as you choose. Each file's header has it.
- **The fonts,** Inter and Manrope, are under the SIL Open Font License 1.1
  ([THIRD-PARTY-LICENSES.md](THIRD-PARTY-LICENSES.md)).

## Status

- **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md).
  Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to
  the public. **No independent security review** has been done.
- **This is a test build,** a pre-release on GitHub, never marked Latest. `1.1.0` stays the latest release until
  `1.2.0` is cut.
