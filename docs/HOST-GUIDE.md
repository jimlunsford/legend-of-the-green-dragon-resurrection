# Host guide

How to run Legend of the Green Dragon - Resurrection on a web server, from an empty hosting account to a game that
runs, upgrades and gets backed up. It is written for a host who has never seen the code. It covers both kinds of
host: one with a shell (SSH) and one with only a hosting panel (cPanel, Plesk or similar).

The steps are short. Where a step depends on your kind of host, it says so. Words in `code font` are file names,
commands, settings or values to type exactly.

This guide is for a web server. To play on your own computer, or to work on the code, use
`docs/MODERN-INSTALLATION.md` in the repository instead: it runs the game locally with Docker and describes the
install and upgrade commands in more depth.

**Known limitations of a hosted game.** The game sends mail through PHP's `mail()`, which needs a working mail
program on the server, or through one SMTP server that you name in the configuration file (section 11). Mail is best
effort. Password recovery by email, email verification and confirmed address changes work only while account mail is
on, and account mail turns on only after the game has proved its mail arrives (section 11); until then an
administrator resets passwords in Accounts (in the staff navigation, under Players).

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

**Opening your game to the public is yours to decide.** Resurrection is a showcase project, released at `1.0.0` and
at `1.1.0`, the latest release (2026-12-05). Two lists say what stands between a server and a public game: the
project's gates, which its code and documents must meet, each marked met with its evidence (`docs/SECURITY-STATUS.md`,
"Public hosting: the project's gates"), and the host checklist, which you complete on your own server
([section 14](#14-the-host-checklist)). What the game keeps about its players is in
[section 15](#15-personal-data-the-game-keeps), and what each staff page opens and records in
[section 16](#16-what-staff-find-where).

## 1. What you need

- **PHP 8.4 or 8.5.** Nothing older or newer: `composer.json` allows only these two.
- **These PHP extensions:** `ctype`, `filter`, `json`, `mbstring`, `pdo`, `pdo_mysql` and `session` (the list in
  `composer.json`). Most hosts have them all on. `setup.php` checks them for you.
- **A database: MariaDB 10.11 or 11.4, or MySQL 8.4.** All three pairs are tested before every release: PHP 8.4 with
  MariaDB 11.4, PHP 8.5 with MySQL 8.4, and PHP 8.4 with MariaDB 10.11, the version Debian 12 and Ubuntu 24.04 ship
  (`docs/SUPPORTED-PLATFORMS.md`). Other versions may work; they are not tested.
- **Strict SQL mode.** The game turns on `STRICT_TRANS_TABLES`, `NO_ZERO_DATE`, `NO_ZERO_IN_DATE`,
  `ERROR_FOR_DIVISION_BY_ZERO` and `NO_ENGINE_SUBSTITUTION` for its own connection and keeps the server's other modes.
  Do not weaken the server's SQL mode for it.
- **An empty database** with its own user, allowed only on that database. Create it with the `utf8mb4` character set
  (most panels do by default). Note the database server, database name, user and password. The privileges the user
  needs are in [section 14](#14-the-host-checklist), "Isolation and least privilege"; a panel's "all privileges" on
  the one database covers them.
- **HTTPS** for the site, with a real certificate (most panels give a free one). `setup.php` refuses plain HTTP, and
  the game marks its session cookie and its form cookie Secure only when PHP sees `HTTPS` set to `on`. Apache's
  mod_ssl and the sample nginx rules set it. Behind a proxy that ends TLS, set it in the site's server configuration;
  never set it from a header a visitor can send. Once HTTPS works, have the server send the Strict-Transport-Security
  header (section 14, "TLS and the proxy"; the sample rules carry it).
- **A way to run maintenance**: a scheduler that runs a PHP command (best), or one that can fetch an address
  ("Daily maintenance", below).
- **PHP settings** (in `php.ini`, or your panel's PHP settings page):
  - `display_errors` off and `log_errors` on, so errors go to the log and never to a player.
  - `error_log` set to a file the site's PHP user can write, so you know where that log is (section 12). With PHP-FPM,
    set it in the site's pool file, for example
    `php_admin_value[error_log] = /var/log/php/resurrection-error.log` with `php_admin_flag[log_errors] = on`, and
    create the folder with the pool's user as its owner. `log_errors` on its own is not enough: with no `error_log`,
    PHP-FPM hands each error to the web server, and nginx writes it into the site's nginx error log.
  - `memory_limit` 32M or more (the game asks for 64M itself where the host allows it).
  - `expose_php` off, so PHP does not announce its version.
  - `zend.exception_ignore_args` on (the game also sets it).
  - `session.save_path` a folder only this site uses, so other sites on the server cannot read its sessions. Make
    sure something also cleans that folder:
    - The game keeps a small session file only for a visit that needs one: a signed-in player (the file is deleted at
      sign-out or time-out), a failed or unconfirmed sign-in, a link from an account mail, a ban's message, or a
      request that brings a session cookie. A client that keeps no cookies, such as a crawler or a monitor, gets
      none; `1.0.0` made one for each of its requests. Players who leave without signing out leave their files
      behind, so the folder stays only as small as its cleanup keeps it.
    - PHP deletes session files idle longer than `session.gc_maxlifetime` only when its own garbage collection runs:
      when `session.gc_probability` is above 0.
    - Some Linux packages (Debian and Ubuntu among them) set `session.gc_probability` to 0 and, on a timer, clean
      only the folders named in each `php.ini`. A folder set in the site's PHP-FPM pool is never cleaned that way, so
      it needs its own cleanup. Either turn garbage collection on in the same pool file, for example
      `php_admin_value[session.save_path] = /home/you/sessions`, `php_admin_value[session.gc_probability] = 1`,
      `php_admin_value[session.gc_divisor] = 1000` and `php_admin_value[session.gc_maxlifetime] = 1440`, with the
      folder owned by the pool's user and mode 0700. Or run a scheduled job that deletes the folder's `sess_*` files
      older than `session.gc_maxlifetime`, for example
      `find /home/you/sessions -name 'sess_*' -type f -mmin +24 -delete` every 30 minutes (24 minutes is 1440
      seconds).
    - Keep `session.gc_maxlifetime` at or above the game's `LOGINTIMEOUT` (Settings, Sign-In and Security, "Sign
      players out after this many idle seconds": 900 seconds unless you change it), or idle players are signed out
      early. `setup.php`'s grant lasts 1,800 seconds and each setup step refreshes it, so a lower value matters only if
      setup sits idle between steps; then start setup again.
  - `output_buffering` may be on or off; the game works either way.

A shell is not required. Every step below has a way through the panel.

## 2. What to upload

Take the files from the release package (or from a clone of the repository). Upload only what the game needs.

A release's package, `legend-of-the-green-dragon-resurrection-<version>.zip`, holds one folder of the same name. In it:

- `upload/`: exactly the list below and nothing else. **Upload the contents of `upload/`** into the empty game folder:
  the files and folders inside it, not the `upload` folder itself.
- `INSTALL.txt`: how to check the zip's SHA-256, what to upload, and this guide's address online for the version.
- This guide (`HOST-GUIDE.md`), the release notes (`RELEASE-NOTES-<version>.md`), `THIRD-PARTY-LICENSES.md`, the sample
  server rules in `hosting/` (section 3), and copies of `LICENSE.txt`, `README.txt`, `NOTICE` and
  `LICENSE-AGPL-3.0.txt`, so the terms can be read before anything is uploaded. These stay on your computer: documents never go in the docroot. `README.txt` is
  1.1.2's own readme, kept as the authors wrote it under a short note; its install steps are 1.1.2's and do not apply.

Check the zip before you unzip it: the release page has its `.sha256` file beside it, and `INSTALL.txt` gives the
command. From a clone of the repository, copy the list below yourself.

### Upload these

Into the site's folder (the docroot, the folder the site's address opens, for example public_html):

- `assets/`
- `images/`
- `templates/`
- `lib/`
- `src/`
- `modules/`
- `upgrades/`
- `scripts/install.php` and `scripts/upgrade.php`, inside a scripts folder: the shell path uses them
- `*.php`: every PHP file in the top folder, including `common.php` and `battle.php`, which the pages include
- `favicon.ico`, `favicon.png`, `favicon.svg` and `apple-touch-icon.png`: the game's icons
- `LICENSE.txt`, `README.txt` and `NOTICE`: the license and the credits (section 6, "The credits")
- `LICENSE-AGPL-3.0.txt`: the text of the GNU Affero General Public License, one of the two licenses Thornquill's
  Gallery (`modules/gallery.php`) is offered under

### Do not upload

The game does not use these. If one is uploaded by mistake, the server rules in section 3 still refuse it.

- `vendor/`: development tools only. The game never loads it, and it shows every package and version. Never run
  `composer install` in the site's folder.
- `.git/`, `.github/`, `.gitignore`: the project's history and its own automation.
- `tests/`, `lab/`, `local/`, `docs/`: tests, the historical lab, local play and the project's documents.
- `scripts/art/`, `scripts/asset-versions.py`, `scripts/build-release-package.py`, `scripts/ci-legs.py`, `scripts/lint-php.py`, `scripts/local-play.py`,
  `scripts/release-notes-links.py`, `scripts/release-upgrade-check.py`, `scripts/tooling-shards.py`, `scripts/validate-project.py`,
  `scripts/verify-historical-baseline.py`: the project's own tools (everything in the scripts folder but the two
  commands above).
- `composer.json`, `composer.lock`, `project.json`, `phpunit.xml`, `phpstan.neon`, `phpstan-new.neon`,
  `phpstan-baseline.neon`: development files.
- `*.md`: the project's Markdown documents in the top folder (`README.md`, `ROADMAP.md`, `CLAUDE.md` and the others).
  The short notes inside `assets/` and `upgrades/` come with their folders: the game needs `upgrades/` to exist, even
  with no upgrade step in it yet, and the server rules refuse Markdown anywhere.

Upload into a new, empty folder. Leaving the files of an older copy beside the new ones mixes two versions.

## 3. The docroot and the paths a server must refuse

The game's folder is the docroot: the folder holding `index.php`. The game can also live in a sub-folder of a larger
site; then that sub-folder is the game's folder.

### Served on purpose

- `/robots.txt` and `/sitemap.xml`: the game serves these through `robots.php` and `sitemap.php` with the rules below.
  Crawling is allowed. With a valid Game address (section 6), robots.txt names the full sitemap address and the
  sitemap lists the public pages there: the game's folder itself, signing up (only while **Allow new sign-ups** is
  on), today's news, who is online, the four pages of About, and four pages of the help. Otherwise robots.txt omits
  that line and the sitemap answers 404.
- `*.php`: the pages in the game's folder (each one starts by marking itself as a page)
- `assets/`: the style sheets, scripts, fonts and art
- `images/`: the few 1.1.2 images still used
- `templates/`: the page template (harmless to serve)
- `favicon.ico`, `favicon.png`, `favicon.svg`, `apple-touch-icon.png`: the game's icons (the dragon eye)
- `LICENSE.txt`, `README.txt`, `NOTICE`: the license and credits
- `LICENSE-AGPL-3.0.txt`: the AGPL's text, for Thornquill's Gallery
- `.well-known/`: certificate renewals (your panel may create it)

### Refused

Each of these answers "not found" (404) or "forbidden" (403). Why, in one line each:

- `lib/`, `src/`, `modules/`: the game's internal code. Each file there already answers a direct request with an empty
  404; the rule makes sure nothing in the folder is ever served.
- `upgrades/`: the upgrade steps, run only by the upgrade, never by a visitor.
- `scripts/`: the install and upgrade commands, for the shell only. They answer 404 over the web anyway.
- `vendor/`, `tests/`, `docs/`, `lab/`, `local/`, `var/`: development material that does not belong on a server.
- Dotfiles and dot folders (`.git/`, `.github/`, `.gitignore`, `.htaccess`, `.env`, `.local-play/`): history,
  automation, server settings and secrets. Except `.well-known/`.
- `dbconnect.php`: the configuration file, with the database password. PHP reads it from the disk; nobody needs to
  request it.
- `prefixes.php`: an optional table prefix map, read the same way.
- `resurrection-setup.php` and `resurrection-setup-failures.php`: the setup file and its failure counter
  (section 5). `setup.php` reads them from the disk; a request for them is refused.
- `common.php`, `battle.php`: included by the pages, never opened directly. They answer 404 anyway.
- `composer.json`, `composer.lock`, `project.json`, `phpunit.xml`, `phpstan.neon`, `phpstan-new.neon`,
  `phpstan-baseline.neon`: development files.
- `*.md`: Markdown documents anywhere, including `assets/README.md`.

### Sample server rules

Three sample files hold these rules. They are samples, not active: the game never reads them. In the release package
they are in `hosting/`, beside `upload/` (in the repository, in `docs/hosting/`), and neither folder is uploaded. Copy
the one you need, change the lines marked CHANGE, and check it.

- `hosting/nginx.conf`: nginx with PHP-FPM. Check with `nginx -t`.
- `hosting/apache.conf`: an Apache 2.4 virtual host, with mod_php or PHP-FPM. Check with `apachectl -t`.
- `hosting/htaccess`: the same rules for a host where you cannot edit the server's configuration. Upload it into
  the game's folder and rename it `.htaccess`. If every page then answers 500, the host does not allow one of its
  directives: delete it again and ask the host (the file's comments say which directives it needs).

**The two rules for robots.txt and the sitemap** are in each sample from 1.2.0, in the places below. They send
the request to PHP inside the server. No text or XML file goes in the game folder. A copy made from a sample before
1.2.0 lacks them: copy the new sample again and redo its CHANGE lines, or add the rules below to your copy where
each one says. Keep the refusals and the PHP handler in place.

**nginx** (`hosting/nginx.conf`). In the HTTPS server block, beside `location /`:

```nginx
location = /robots.txt { rewrite ^ /robots.php last; }
location = /sitemap.xml { rewrite ^ /sitemap.php last; }
```

**Apache 2.4** (`hosting/apache.conf`). With mod_rewrite enabled, in the HTTPS virtual host (the sample wraps
them so that they apply only when mod_rewrite is loaded):

```apache
RewriteEngine On
RewriteRule ^/robots\.txt$ /robots.php [L]
RewriteRule ^/sitemap\.xml$ /sitemap.php [L]
```

**Apache with .htaccess** (`hosting/htaccess`). In the mod_rewrite block, after the refusals:

```apache
RewriteRule ^robots\.txt$ robots.php [END]
RewriteRule ^sitemap\.xml$ sitemap.php [END]
```

For a game under `/game/`, keep robots.txt at the site root. In the nginx and virtual host samples, change the
two rules' targets to `/game/robots.php` and `/game/sitemap.php`. Also route `/game/sitemap.xml` to the latter,
since that is the address robots.txt gives. With .htaccess the sample's rules in the game folder already serve the
nested sitemap. Put the root rules in the site's .htaccess with targets `/game/robots.php` and `/game/sitemap.php`.
If the site already has a robots.txt, keep its rules and add the game's full sitemap address there instead.
Ask the host to set up the routes if you cannot edit the site root or use mod_rewrite.

A panel host that takes none of the three samples can still run the game: the internal code refuses direct requests
itself, the configuration file and the setup file show an empty page, and the files in "Do not upload" are not
there. Keep the configuration file outside the folder when you can (section 4).

## 4. The configuration file

The game keeps its database settings in one PHP file. Where it looks:

1. If the environment variable `LOGD_DBCONNECT` is set, that absolute path, and only it. A `dbconnect.php` in the
   game's folder is then ignored.
2. Otherwise, `dbconnect.php` in the game's folder.

**Use `LOGD_DBCONNECT` when you can**, with the file in a folder outside the docroot, for example a folder named private
beside public_html. The database password then never sits in a folder the web server serves.

How to set it, depending on the server:

- **Apache:** `SetEnv LOGD_DBCONNECT /home/you/private/dbconnect.php` in the virtual host, or in the game's
  `.htaccess` if the host allows it.
- **PHP-FPM:** `env[LOGD_DBCONNECT] = /home/you/private/dbconnect.php` in the site's pool file, or
  `fastcgi_param LOGD_DBCONNECT /home/you/private/dbconnect.php;` in nginx.
- **A hosting panel:** some panels have an environment variables setting for the site or its PHP. If yours has, add
  `LOGD_DBCONNECT` there.
- **The scheduler and the shell** need it too: the commands in sections 5 and 7 show how.

The path must be absolute (start with `/`). If it is not, the game is down until it is (below).

**Owner and mode.** The file holds the database password, so only the site's own user, and the web server where it
must, may read it:

- When PHP runs as your own user (most panels): owner you, mode `0600`.
- When PHP runs as the web server's user (for example www-data) and the file is yours: owner you, group the web
  server's group, mode `0640`.
- Never readable by everyone.

The install writes the file `0600`, owned by whoever ran it: you, when you install from the shell, or PHP's user,
when you install through `setup.php`. If PHP runs as another user than the one who wrote it, change its group and
mode as above, or PHP cannot read it.

**When the game cannot use the file.** Every page then says "The Game Is Down" (status 503), and, under "I Run This Game",
what failed and what to check:

- The game can't read the file: owner, mode, or a folder above it that PHP's user cannot enter.
- The game can't load it: the file is damaged, or was changed by hand. The page gives the line PHP stopped at.
- `LOGD_DBCONNECT` is set, but it isn't an absolute path: fix the variable.

The same reason goes to the PHP error log, with the file and its place, which the page doesn't name. Nothing from the file is
ever shown or logged. A file that does not exist is another page: "Not Installed Yet".

**Mail settings.** The same file holds the mail transport's settings when you send through SMTP (section 11): its
password sits beside the database's, protected by the same owner and mode. The game reads them on every page; nothing
about them is stored in the database.

**Update check settings.** The file may also name where the daily update check asks for the latest release
(`UPDATE_CHECK_URL`, and a CA file in `UPDATE_CHECK_CAFILE`), for a fork that publishes its own releases. Most hosts
leave both out: the game then asks the project's own GitHub releases (section 9, "The update check").

## 5. Install

Choose one: with a shell (5.1) or without one (5.2). Both run the same install.

### 5.1 With a shell

1. Upload the files (section 2) and point the site at the game's folder.
2. Sign in to the shell and go to the game's folder.
3. Put the values in the environment, not on the command line, so they stay out of the shell's history (`read -s`
   asks without showing what you type):

   ```bash
   export LOGD_DBCONNECT=/home/you/private/dbconnect.php
   export DB_HOST=localhost DB_NAME=yourdb DB_USER=youruser
   read -s DB_PASS && export DB_PASS
   export RESURRECTION_ADMIN_LOGIN=admin RESURRECTION_ADMIN_EMAIL=you@example.org
   read -s RESURRECTION_ADMIN_PASSWORD && export RESURRECTION_ADMIN_PASSWORD
   php scripts/install.php
   ```

   With `LOGD_DBCONNECT` set and no file there yet, the command writes the configuration file at that path (`0600`)
   and installs. `DB_PREFIX` is optional (letters, digits and underscores, 20 at most). The administrator's password must be 12
   to 72 bytes. The command prints a one-line summary (tables, modules, the administrator) and never a password.

   Without `LOGD_DBCONNECT` the game reads `dbconnect.php` in its own folder, so the command must write it there:
   `php scripts/install.php --write-config --allow-served-path /home/you/public_html/dbconnect.php` (the full path
   of `dbconnect.php` in the game's folder). The server rules in section 3 then refuse requests for it.

4. `--modules=none` installs every bundled module turned off; the default turns on the recommended ones.
5. Check the file's owner and mode (section 4), set the server URL (section 6), and set up maintenance (section 7).
6. Sign in with the administrator account.

### 5.2 Without a shell: `setup.php`

1. Turn on HTTPS for the site.
2. Create the database and its user in the panel (section 1).
3. Upload the files (section 2).
4. Optional, if you can set `LOGD_DBCONNECT` (section 4): create the private folder now and set the variable. The
   configuration file and the setup file then live there.
5. Open `https://your-site/setup.php`. Four steps stand at the top of every page: Checks, Prove It's Yours, Fill In and Done.
   **Checks** looks at PHP's version and extensions, its memory, the time one page may take, whether the folder for the
   settings (the configuration file) can be written, and HTTPS. Each says "Good", "Look at this" or "Fix this". Fix what says
   so in the panel, then load the page again; you can go on with a "Look at this". A PHP newer than 8.5 is one: the project
   does not test it (section 1). Press Continue.
6. **Prove It's Yours**: the page gives a file of two lines, the setup file. In the panel's file manager, open the game's
   folder, or the `LOGD_DBCONNECT` file's folder when that is set (the page names it then), make `resurrection-setup.php`
   there and paste the two lines ("Copy Both Lines" copies them).
   - Line 1 makes the file show nothing if anyone requests it.
   - Line 2 is the value the page asks for: `rzsetup-` and 32 letters and digits. Use the one the page gives.
   - Set the file to `0600` if the file manager allows.
   - It works once, for 60 minutes from when you save it. Make it in the panel's file manager: some FTP programs
     keep your computer's file time, which can make it look too old.
   - **The optional third line.** If TLS ends at a proxy in front of the site and PHP sees plain HTTP, add a third
     line, exactly `https-terminated-upstream`. The page then trusts the proxy's `X-Forwarded-Proto` header for this
     one install. Without that line the header is never trusted.

   Then paste the second line in the box on the page and press Continue. If it is refused, the page says why, and "If It
   Says No" has the rest of the help.
7. **Fill In**: your database's server, name, user and password (not asked for when the configuration file already exists and
   its database is empty); a prefix (letters, digits and underscores, 20 at most), under "The database is shared", only when
   something else uses the same database; the first administrator's login, password and email; and whether to turn on the usual modules (without the tick every module
   is installed turned off). Press Install and wait: it takes up to a minute. Anything wrong is said beside its box, all of it at
   once, and nothing is changed.
8. **Done** says what it did: the tables and modules, that it wrote the configuration file, and that it deleted the setup
   file. If it says PHP couldn't delete that file, delete it now: the page names it.
9. On the same page, pick what runs the daily maintenance (section 7) and press "Save the Choice".
10. Set the server URL (section 6), then sign in with the administrator account ("Log in as" and its login).

**Rules `setup.php` keeps.** It answers only while the game is not installed, or while its database is behind (an
upgrade). Once the game is installed and current it is an empty 404. Plain HTTP is refused, except from the server
itself. After 10 wrong attempts in 15 minutes against one setup file it refuses that file for the rest of the 15
minutes ("Too Many Attempts"); a new file starts a new count. Install failures are counted in
`resurrection-setup-failures.php` beside the setup file, which the install deletes when it succeeds.

### 5.3 If an install fails

Nothing is ever cleared automatically.

**Emptying the database is for an install nobody has played on yet.** If people have played here, never empty it: their
characters are in it. Section 13, "The Game Is Down", says what to do instead.

- **Refused before it started** ("Installation refused", for example a database that is not empty, a wrong password
  or a weak administrator password): nothing was changed. Fix what it says and try again.
- **Failed partway** ("Installation Failed"): the database now holds part of a game, so `setup.php` and
  `scripts/install.php` refuse it, and the game shows "The Game Is Down": the database isn't a completed
  installation, or, when the install stopped before its settings were in, the game can't read its own tables. Nobody has
  played on it, so empty the database in the panel (for example in phpMyAdmin: select every table, then Drop), then
  run the install again. A configuration file the install already wrote is kept and used.
- **The server stopped answering during the install** (a timeout): look at the database. Empty, try again. Holding
  tables, treat it as failed partway.

The PHP error log has one line for a web install that failed: `Resurrection: web install failed (<phase>) at
<file>:<line>`.

## 6. Settings to check after the install

Sign in as the administrator and open Settings (`configuration.php`). Every staff page has the staff navigation: a
column at the left on a computer, and on a phone the Menu at the top of the page. It lists Staff Home (`superuser.php`,
1.1.2's Grotto); then Players (Accounts, Bans, Petitions, Moderation, Contributor Points, Message of the Day),
World (the content editors, Rude Words and the modules' editors), Game (Settings, Modules, Web Maintenance, Account
Mail, Texts to Translate) and Records (Game Log, Numbers, Referring Sites), each only for staff
whose flags allow it; and last Back to the Game. An account's flags are on its page in Accounts, under Staff Powers, each
named by what it opens (since 1.1.0: the Settings flag is 1.1.2's Edit Game Configurations, the Accounts flag its Edit
Users, the Moderation flag its Moderate Comments; the full list, with the flags that open nothing and are not offered,
is in `docs/history/maintenance/MAINT15-20261203.md`). Settings is under Game.

**Finding a setting.** Settings is ten groups, a row each, which opens the group's page: Server and Mail, Sign-In and Security,
Sign-Ups and Accounts, Talk and Player Mail, Home Page and Names, Game Day, Gameplay, Economy, Housekeeping and Languages. Under a
group's name is what it is set to in a few words, or how many things in it need you. "Find a setting" at the top finds a setting by any words
of its name, its help or its key, such as the ones named here, and each row it finds leads to the setting. On a group's page each setting has
what it does and its default beside its box; Gameplay's settings are under ten lines that open.

**The setup checklist**, under the groups, says line by line whether the game address, the sender address, daily maintenance, the Content
Security Policy, the source code address, account mail and the update check look right, each with its reason and a link to the setting or
page. It stands open while something in it needs you, and the setting says so too. **Updates** and **The Modules' Settings** are lines
under it; Web Maintenance and Account Mail are in the staff navigation. Each module that has settings has a page of its own for them, which its
row under **The Modules' Settings** opens, and its row on Modules (section 16); it is saved as a group is. The settings of a module that is turned
off open only for staff who manage modules.

**Saving.** Each group is saved by itself, with the one Save at the foot of its page, and then says what was saved. A save stores only the
settings you changed: one you did not touch keeps its stored value, even one another staff member changed while you had the page open. A stored
value the page could not save, such as a choice that is not one of the options, is shown as it is and marked, and is kept until you change
it. A change the game cannot take (a number outside its range, a smallest value above its largest, a village or inn name longer than 25
characters, a game address it cannot build links from, a text longer than its setting takes: 255 characters, or what its help says) is refused: nothing is saved, and the page comes back with everything you
typed, what is wrong under each box, and a line at the top that links to each. Nine settings ask you first: the five that delete data, the two that
move the game day, the main village's name and the Content Security Policy. A save that changes one of them saves nothing until you press "Save It" on the page
that follows, which shows each change, from what to what, and what it will do; "Go Back" gives you the form again as you typed it. Check these:

- **Game address** (`serverurl`, under Server and Mail): the game's own address with `https://` and a trailing
  slash, for example `https://game.example.org/`. The install stores the address of the request it ran in
  (`setup.php` over HTTPS: the right one, as PHP saw it; `scripts/install.php`: `http://localhost/`), so check it. The
  game puts it in its mail and in the web maintenance address, so it must be `https://`. A save refuses an address the
  game cannot build links from: it must be the whole address, starting with `https://` or `http://`, with a host name
  or address and no query. Since 1.2.0 it is also what search engines and shared links are told. Each public page gives
  its one address there, and a link to the game that somebody shares shows its name, a sentence and a picture. With no
  valid Game address the pages say neither an address nor a picture. `http://localhost/` is a valid one, so correct it
  before you open the game: it would send search engines there. Pages that are not on the sitemap's list, an older day's
  news for example, ask search engines not to list them.
- **Sender address for game mail** (`gameadminemail`, under Server and Mail): a real address you read. It is the
  sender of the game's mail and receives petition notices when **Mail each new petition to the sender address**
  (`emailpetitions`) is on.
- **Sender name for game mail** (`mailfromname`, under Server and Mail, since 1.1.0): the name a mail program shows
  beside the sender address, "Legend of the Green Dragon" by default. Set your game's own name, or leave it blank to
  send the address alone (section 11).
- **Source code address** (`sourceurl`, under Server and Mail): the "View PHP Source" link in every footer. The
  default points at the project's public repository, which holds this project's unchanged source. `LICENSE.txt` says,
  in its own words, that "if you put this game on a web server and allow people 'outside of a normal circle of family
  and its social acquaintances' to play there, then you are publically performing this work and MUST either a) make
  any and ALL changes which you make to the game available on request (...), b) make arrangements privately with the
  authors wherein they grant you a special license, or c) remove the code entirely from the machine." Read it in full.
  If you change the code and publish your changed source, point this setting at it.
- **The credits.** Every page's footer shows the 1.1.2 copyright line and license block and, on its own line under
  them, "Resurrection: Copyright (c) 2026 Jim Lunsford. A Phoenix 2:33 LLC Project." with its two links. Section 4(d) of CC BY-NC-SA 2.0 (quoted in
  full in `NOTICE`) covers keeping the work's copyright notices intact and giving credit, with the URI the licensor
  names "to the extent reasonably practicable", and in a derivative work "at a minimum such credit will appear where
  any other comparable authorship credit appears and in a manner at least as prominent as such other comparable
  authorship credit". How the game behaves, not a license term: if the page template is changed so that it lacks
  these lines, the game draws its built-in frame with them instead. Since 1.2.0 a template that still carries 1.1.0's
  line, "A Phoenix 2:33 LLC Project by Jim Lunsford", fails the game's check in the same way, and the game draws its
  built-in frame. Putting the new line in isn't enough: 68 of the template's parts are new since 1.1.0 and 8 are gone.
  Start again from the new `templates/resurrection.htm` and make your changes in it. You may change your copy of the
  code under the license.
- **Content Security Policy** (`csp_mode`, under Sign-In and Security): leave it at Enforce (`enforce`). Every page
  the game ships works under it. Choose Report only (`report-only`) only for a third-party module that still prints
  inline script or inline style: its pages break under Enforce. Report only blocks nothing and makes the browser
  report what it would block in its console; Off (`off`) sends no policy. The other protections (frame, content type,
  referrer) are sent whatever it says. It asks you first: a change is saved only once you press "Save It".
- **Sign-in limits** (under Sign-In and Security). The game refuses sign-ins for a while after too many failures,
  counted in the database's `faillog` table. Three limits, each a number Settings keeps inside its range:
  - **Failed sign-ins for one name from one address per 15 minutes** (`signin_fail_pair`): default 5, 3 to 100.
  - **Failed sign-ins from one address per 15 minutes** (`signin_fail_address`): default 20, 5 to 1000.
  - **Failed sign-ins for one name from all addresses per hour** (`signin_fail_account`): default 50, 20 to 1000. It
    is high on purpose: lower, anyone could keep a player out by failing on purpose.

  A wrong current password in Preferences, where a player changes their password or their address, counts as a failed
  sign-in of theirs does, and the same limits hold there.

  Over a limit, every attempt gets the same "Too many attempts. Try again in N minutes." and no password is checked.
  The waits end by themselves; there is nothing to reset. A wrong password and a name no account has get the same
  answer, so the sign-in form does not show which logins exist. The address is the one PHP sees (`REMOTE_ADDR`; for
  IPv6, its /64), never a header the visitor can send such as `X-Forwarded-For`. **Behind a proxy or a CDN**, PHP sees
  the proxy's address for every visitor, so they all share one address's limit (20 failures in 15 minutes, among
  them). Make the server set the visitor's real address from the proxy's header only for requests that come from the
  proxy (in nginx, its real IP module's set_real_ip_from and real_ip_header; in Apache, mod_remoteip's
  RemoteIPHeader and RemoteIPTrustedProxy), or raise `signin_fail_address`.
- **Sign-up, comment and mail limits.** The game also limits floods of new accounts, comments and player mail, each
  with numbers Settings keeps inside their ranges:
  - **Sign-ups one address can make per hour** (`signup_hourly`, under Sign-Ups and Accounts): default 5, 1 to
    100. It holds whether or not new players must confirm their address. It counts the same address as the
    sign-in limits, so behind a proxy set the real address as above, or every visitor shares one count. A sign-up
    counts as soon as its form is in order, whether or not it makes an account.
  - **Comments one player can post in the time below** (`comment_post_limit`), within
    **Seconds the comment limit counts back** (`comment_post_window`), under Talk and Player Mail: default 6 comments
    in 60 seconds, in every place with comments together; 1 to 100 comments, 10 to 3,600 seconds. Staff with the
    Moderation flag are not limited.
  - **Messages one player can send in the time below** (`mail_send_limit`), within
    **Seconds the mail limit counts back** (`mail_send_window`), under Talk and Player Mail: default 10 messages in
    600 seconds (10 minutes); 1 to 100 messages, 60 to 86,400 seconds. The game's own mail is never limited, and
    neither is a player's report of an abusive message.

  Over a limit, the player is told what was not done, how long to wait and "Nothing was changed.", and a comment or
  message they typed is shown again so it is not lost. As with the sign-in limits, the waits end by themselves. 1.1.2's
  own controls stay, but for its limit of half of what a place shows in a day, which is gone with its setting since `1.2.0`: the same comment
  twice in a row is dropped, a comment holds at most 280 characters, an inbox holds at most
  **Most messages in an inbox** (`inboxlimit`, 50 by default, 1 to 10,000) messages, a message holds at most
  **Longest player mail in bytes** (`mailsizelimit`, 1,024 by default, 1 to 65,535), and a network address or a player
  may file at most 5 petitions a day. Anything beyond these, such as a CAPTCHA or limits at the web server, is yours:
  the host checklist's "Abuse control: your part" ([section 14](#14-the-host-checklist)).
- **Check for new releases once a day** (`update_check`, under Server and Mail): on by default. Once a day, daily
  maintenance asks the project's GitHub releases whether a newer release is out, and Staff Home and Settings tell you
  (section 9, "The update check"). Set it to No and the game makes no connection for it.
- **Sign-ups confirm their address by mail** (`requirevalidemail`, under Sign-Ups and Accounts): shown locked off,
  with "Turn on account mail first" and a link to the Account Mail page, until account mail is on (section 11). Then
  you may turn it on: a new player must confirm their address by mail before they can sign in. If account mail goes off
  later, the game reads it as off again whatever is stored.

## 7. Daily maintenance

Once per game day (every 6 hours with the default 4 game days a day) the game runs its daily maintenance: cleanups,
character expiration and the modules' daily events. Something must start it. Ask every 15 minutes; it runs at most
once per game day, and the other requests do nothing.

Among the cleanups: referers not seen for a month (or for `expirecontent` days, when that is shorter), news older than
`expirecontent` days (180 by default) and petitions closed for 7 days, each with a line in the game log (Records, Game
Log) when it deleted something. Until 1.1.0 these three went only when someone opened their pages. Open petitions and
permanent bans are kept.
What players say at the closed places (the clan halls, the Rock, the Hunter's Lodge, the Shades, Staff Chat and the notes
on petitions) goes after `expirecontent` days too; what they say anywhere else stays until its author or staff take it down. So does the record of what
staff took down, lines and parts of players' pages: after that it can't be put back.

Daily maintenance also runs the update check, at most once a day, while **Check for updates** is on (section 9, "The
update check"). It is the only thing that runs it: no page a player or a staff member opens ever does.

The setup checklist in Settings and Staff Home (Edit Game Configurations) agree on whether maintenance runs. Both say so when it
has never run, when its last run failed, or when the last run is more than a game day and an hour old ("Daily maintenance is
late" on Staff Home, under **The Server Needs These**): a schedule every 15 minutes, or even hourly, never gets there, so late
means a game day's maintenance can have been missed. With the default 4 game days a day that is 7 hours. "Fix" leads to the Web
Maintenance page, which says at its top how it last ran (the scheduler, `cron.php`, or web maintenance, `webcron.php`). While all is
well Staff Home says how long ago it ran, among what works.

### With a scheduler that runs PHP (best)

Run `cron.php` with the panel's PHP 8.4 or 8.5, every 15 minutes. Leave web maintenance off.

- **cPanel**, Cron Jobs, "Once Per Fifteen Minutes", command:

  ```sh
  LOGD_DBCONNECT=/home/you/private/dbconnect.php /usr/local/bin/php /home/you/public_html/cron.php > /dev/null
  ```

- **Plesk**, Scheduled Tasks, "Run a command", every 15 minutes, with the site's PHP:

  ```sh
  LOGD_DBCONNECT=/var/www/vhosts/example.org/private/dbconnect.php /opt/plesk/php/8.4/bin/php /var/www/vhosts/example.org/httpdocs/cron.php > /dev/null
  ```

- **A shell's crontab**, as the site's user:

  ```sh
  */15 * * * * LOGD_DBCONNECT=/home/you/private/dbconnect.php php /home/you/public_html/cron.php > /dev/null
  ```

Change the paths to yours; the PHP path differs between hosts (the panel shows it). Leave out the
`LOGD_DBCONNECT=...` part if the configuration file is `dbconnect.php` in the game's folder. Run it as the site's own
user, so it reads the same configuration file as the pages.

On success `cron.php` prints one line of JSON (`complete` or `already-complete`), which `> /dev/null` discards. Its
errors go to the scheduler's error output, which most panels mail to you: for example "Maintenance refused: there is
no configuration file, so the game is not installed. Nothing was run." It then exits with code 1. Over the web,
`cron.php` answers 404.

### With a scheduler that can only fetch an address

For schedulers such as Plesk's "Fetch a URL", cron-job.org or EasyCron:

1. Open Web Maintenance (in the staff navigation, under Game) and, at "A web address", press "Turn On" (or choose it on
   `setup.php`'s last screen). The page that answers shows the secret address and the key once. Copy them then: the game keeps only
   a fingerprint. Reading that page again shows neither, and makes no other address.
2. **Prefer the header.** If the scheduler can send a request header, ask for `https://your-site/webcron.php` and send
   the key in the `X-Resurrection-Maintenance-Key` header. The key then stays out of address logs. The key is under "Your Scheduler
   Can Send a Header" on that page.
3. Otherwise use the whole address, `https://your-site/webcron.php?key=...`. It must start with `https://`. If the
   address shown starts with `http://` or names the wrong site, set the server URL (section 6), then press "Make a
   New One".
4. Every 15 minutes.

A request with the right key answers `OK` whatever happened. Any other request is an empty 404. If the address leaks,
press "Make a New One": the old one stops at once. "Turn Off" stops every address. Both ask first.

### The status line

The Web Maintenance page says at its top how maintenance stands: how long ago it last ran and by which path ("by the command"
or "by the web address"), that it was skipped because another run held the lock, or, as a warning, that it has never run, that the
last run failed (the PHP error log says why) or that it is late, by the same rule as the setup checklist. "Pick One" under it has the
two ways to start it, the scheduler and the web address; the one the last run came from says "Working" or when it was last used.
Check it the day after you set maintenance up.

### With neither

The game still plays: each player's own new day is separate. But the daily cleanups, character expiration and the
modules' daily events never run, and old data piles up.

### What deleting a character removes

A character is deleted by its player (Preferences, while **Players may delete their own character** (`selfdelete`) is
on), by an administrator in Accounts, or by character expiration. All three take the same path, in one database
transaction:

- **Deleted:** the account and what exists only about the player: its saved page, comments with every answer to them, its
  likes, reports, follows and blocks, every mark that a comment called them by name, which replies they had seen, what the player put on their page, the reports of it and the record of what staff took off it, mail sent and received,
  news lines, module preferences, account mail links, debug log lines, poll votes, its petitions with the staff's
  discussion of them, and its account mail log rows older than a day. The rows from the last day lose the account but
  still count toward the sign-up and account mail limits, and daily maintenance deletes them at 30 days.
- **Kept without the player:** what other players and staff rely on. A deleted comment kept for the moderation history
  shows "Deleted character" as its author, and so do the creatures, taunts, translations and modules a deleted staff
  member wrote or installed. Debug log lines about another account, petitions the player closed, clan and MoTD texts
  the player wrote and game log lines stay, with the account taken out. The Crier's Board's audit keeps the text of what
  staff removed, and of what the player deleted while it was reported, and shows "a deleted character" as its author.
- **Kept as they are:** bans, so a ban outlives the account it was made for; and the lines that record the deletion
  and name the player: the Daily News line for a player's own or an administrator's deletion, the administrator's
  debug log line, and the game log line that names the logins character expiration deleted. They go when the news and
  the logs expire.

Copies outside the database are yours to handle: backups, the web server's logs, PHP's error log and the session
folder.

## 8. Checks after the install

Make these checks once the game is installed, and after every upgrade:

1. Open `https://your-site/dbconnect.php` (if the file is in the game's folder) and `https://your-site/resurrection-setup.php`
   (while one exists). Each must give an empty page, or the server's refusal if you added the rules. If you see text
   that starts with `<?php`, the server is showing PHP files as text: stop, and fix the server before anything else.
2. Open a refused path, for example `https://your-site/lib/` or `https://your-site/composer.json`: 404 or 403.
3. Look at the headers of the home page (your browser's developer tools, Network): `Content-Security-Policy`,
   `X-Frame-Options`, `X-Content-Type-Options` and `Referrer-Policy` are there. With `csp_mode` at `report-only` the
   first is `Content-Security-Policy-Report-Only`. The game sends these itself. Strict-Transport-Security comes from
   your server, once you have added it (section 14).
4. The day after: the Web Maintenance page says how long ago maintenance ran (section 7), and the setup
   checklist on Settings says "Passing" for "Daily maintenance ran recently". Staff Home shows the same at
   a glance: what waits for staff (petitions, bans ending this week, what was said today); under **The Server Needs These** every
   line of the checklist that needs attention, each with "Fix", then what works and what is off by choice; and the game log's
   last ten entries. Each part shows only to staff whose flags open its page.
5. Sign in as the administrator, and create a player account in a private window, to see the game play.

## 9. Upgrade

New versions can change the database. Upgrades go one release at a time. Read the release notes first.

1. **Back up** the database and the configuration file (section 10). An upgrade that stops partway cannot be rolled
   back: the backup is the way back.
2. **Upload the new version into a new folder** beside the old one. If the configuration file is `dbconnect.php` in
   the game's folder, copy it into the new folder. Copy any `.htaccess` too. Then swap the folders' names in the
   file manager (the old folder becomes, for example, public_html_old). If the new version changes the database, the
   game now shows "Back Soon" and no one can play until the upgrade is done.
3. **Apply the upgrade**, one of:
   - **With a shell**, in the new folder, with `LOGD_DBCONNECT` set as for the install:
     `php scripts/upgrade.php --dry-run` lists what is pending and changes nothing;
     `php scripts/upgrade.php --backup-confirmed` applies it. If a step fails, the command stops, names the step and
     changes nothing after it: fix the cause and run it again (applied steps are skipped), or restore the backup.
   - **Without a shell**, open `https://your-site/setup.php` and press Continue after the checks. One page then has it all:
     what the new version changes in the database, "Back It Up First", and the setup file. Make a new `resurrection-setup.php`
     as for the install (section 5.2), paste its second line in the box, type an administrator's login and password (an account
     with the top administrator flag, as the first administrator has), tick "I took a backup just now" and press Upgrade. The
     upgrade runs in parts, so no request runs longer than the host allows: "Upgrading" says how many are done of how many, and
     you press Continue until it says "The Upgrade Is Done". A part cut off by the host's time limit is not recorded and runs
     again on the next Continue. The setup file is deleted at the end.
4. **Check**: the "Back Soon" page is gone, the footer shows the new version, and the checks in section 8 pass.
   Browsers fetch the new style sheets, scripts and fonts by themselves: every one of their addresses carries a
   version (`?v=` and part of the file's hash) that changes when the file changes. So the server may let browsers
   cache `assets/ui/` and `assets/fonts/` for a long time. Since 1.2.0 the scenes, portraits, icons,
   the small pictures of the village's map and Crazy Audrey's baskets carry a version too, so it may let browsers cache
   `assets/scenes/`, `assets/places/`, `assets/portraits/`, `assets/icons/` and `assets/events/` for a long time. So does
   the picture of a shared link, `assets/brand/social-preview.png`.
   The other pictures carry none: let browsers check them again (the server's default), or keep their cache short.
   The scenes are drawings of 51 to 124 KB that shrink to about a third when the server compresses them, so compress
   `image/svg+xml` if the server doesn't already. The portraits are up to 38 KB each, and a page can show a couple of
   dozen (Thornquill's Gallery), one more reason to compress `image/svg+xml`.
5. When all is well, delete the old folder.

When upgrading from a version before 1.2.0, your server rules lack the two rules for robots.txt and the sitemap,
and so does a `.htaccess` copied in step 2. Add them once: copy the new sample again and redo its CHANGE lines, or
add the two rules to your copy as section 3, "Sample server rules", shows. Keep them on later upgrades. Check the
Game address in section 6, then open `/robots.txt` and follow its sitemap address. Both should answer 200 when that
setting is valid.

An upgrade to 1.2.0 from an earlier release installs the bundled modules new in it, as a fresh install has them:
Deimos' Haberdashery, Thornquill's Gallery and The Lodge's Book turned on, Multiple Cities and The Crier's Board turned off, with the
board's own tables. Turn a module on or off afterwards on the Modules page, under "More" in its row. With The Crier's Board on, players can
report what others post there, and someone has to read the reports: section 16, "The Crier's Board's reports", says where.

### The update check

The game tells its administrators when a newer release is out. It never downloads or installs anything: upgrading
stays the steps above, done by hand.

- **What it asks.** Once a day, daily maintenance (section 7: `cron.php`, or the web address) makes one HTTPS request
  to GitHub's API (`api.github.com`) for the project's latest release: GET
  /repos/jimlunsford/legend-of-the-green-dragon-resurrection/releases/latest. GitHub answers with the newest full
  release; its test builds (pre-releases) are never that answer. No page ever connects: the pages show what the last
  check stored. Without daily maintenance, no check runs.
- **What it sends.** That request line, the `Host` header, `User-Agent: Resurrection/` with the game's version after the
  slash (GitHub requires a User-Agent), `Accept: application/vnd.github+json`, `Accept-Encoding: identity` and
  `Connection: close`. Nothing else about your server: not the game's address, its settings, a cookie or a login.
  GitHub sees the request come from your server's network address, as it would for any request.
- **How the answer is checked.** TLS, with the certificate and the host name always verified; there is no setting that
  turns that off, and no plain HTTP. The whole check takes at most 10 seconds (the system's name lookup for the host
  comes before and is not bounded by them, as for SMTP), and an answer of more than 64 KB is refused. The answer must
  name a release whose tag is `vMAJOR.MINOR.PATCH` and whose page is on the project's GitHub releases. Anything else is
  a failed check, never a notice, and nothing else in the answer is kept or shown. TLS needs PHP's `openssl`
  extension, as SMTP does; without it every check fails at the configuration stage.
- **What you see.** Signed in with the Settings flag, or as a megauser, at the top of Staff Home, and under
  Updates on Settings: "Resurrection X.Y.Z is available. This server runs A.B.C.", with a link to that release's notes and
  one to this section of the host guide as it reads in that release. The setup checklist and Staff Home's
  list of what the server needs name it too. Players and other staff never see it. Updates
  also says whether the check is on, what it asks, and the last check's time and outcome:
  the latest release, or the stage a failed check stopped at (configuration, connect, TLS, response or version) with
  its reason. A failed check writes one line to the PHP error log (section 12), and the next check is a day later.
- **Versions compare by their numbers.** A `-dev` build or a test build (`-rc.N`) counts as older than the release with
  the same three numbers: a server on `1.1.0-dev` is told about `1.1.0`, not about `1.0.0`.
- **Turning it off.** Settings, Server and Mail, **Check for new releases once a day** (`update_check`): Yes,
  the default, or No. With No,
  the game makes no connection for it at all, and Staff Home and Settings say the check is off. On a server that
  allows no outgoing connections, every check fails at the connect stage: turn it off there.
- **A fork's releases.** A fork that publishes its own releases on GitHub names its repository with `UPDATE_CHECK_URL`
  in the configuration file (section 4), in GitHub's form: https://HOST/repos/OWNER/REPO/releases/latest, always
  HTTPS, with no user, query or fragment. A server whose certificate comes from a private CA needs that CA in
  `UPDATE_CHECK_CAFILE`: the absolute path of a CA certificate file (PEM) that PHP can read, then the only CA trusted.
  The notice then links that repository's release pages and host guide. Values that cannot be used make every check
  fail at the configuration stage, before anything connects, and Settings says which rule.

## 10. Backups and restore

Back up the database and the configuration file. The database holds every account, so keep backups private.

**With a shell:**

```sh
mysqldump --single-transaction --default-character-set=utf8mb4 -h HOST -u USER -p DATABASE > resurrection-backup.sql
```

Check that the file ends with a `-- Dump completed` line. To restore: empty the database (drop and create it again),
then `mysql --default-character-set=utf8mb4 -h HOST -u USER -p DATABASE < resurrection-backup.sql`.

**Without a shell:**

- The panel's own backup tool, if it backs up databases (cPanel Backup, Plesk Backup Manager), or
- phpMyAdmin: select the database, Export, method Custom, every table, format SQL, and save the file.

To restore with phpMyAdmin: select the database, select every table and Drop them, then Import the saved file.

**Either way**, keep a copy of the configuration file (`dbconnect.php` or the `LOGD_DBCONNECT` file): without it the
game cannot reach its database. Restore a backup with the version of the game it was taken with: a database from a
newer version shows "The Game Is Down" in an older one.

## 11. Mail

The game sends mail: new in-game mail for players who asked for it, petition notices to the sender address (when
`emailpetitions` is on), warnings before an inactive character expires, and account mail (below). It sends through one
of two transports, which the configuration file chooses (section 4):

- **PHP's `mail()`,** the default, as in every version before. It needs a mail transport on the server (most hosts have
  one; `sendmail_path` in PHP's settings points to it). On many hosts that mail lands in spam or never leaves the server.
- **SMTP:** one mail server you name, such as your mail provider's or your domain's own, over TLS, usually with a
  login. Mail that arrives is what sign-up confirmation and password recovery need, so a public game should use it.

Either way the sender is Settings' **Sender address for game mail** (`gameadminemail`): a real address on the
site's own domain, and with SMTP an address that the SMTP login may send from. Mail from an address that does not
match the site's domain often lands in spam.

Beside the address, every mail names its sender: Settings' **Sender name for game mail** (`mailfromname`, under Server
and Mail; since 1.1.0, maintenance task 19). A mail program shows that name in the inbox in place of the bare address:
`From: "Legend of the Green Dragon" <game@example.org>` with the default. Set your game's own name; leave it blank and
mail carries the address alone (`From: game@example.org`), as every version before 1.1.0 sent it. The name takes at
most 64 characters on one line, and a save refuses a line break or any other control character. A name outside plain
ASCII, with accents or in another script, is sent encoded (RFC 2047), and mail programs show it as written. The name
is only shown: with SMTP the envelope sender (`MAIL FROM`) stays the address alone, and SPF, DKIM and DMARC check the
address and its domain, never the name.

Mail is best effort. When a message cannot be handed to the transport, the game goes on:

- An in-game mail is still delivered in the game; the PHP error log gets `Mail notification failed after game mail commit.`
- A petition is still filed; the game log (Records, Game Log, petition) says its email notice could not be sent.
- An expiration warning that could not be sent is tried again at the next maintenance; the game log (char expiration)
  counts them.
- With SMTP, each message that was not sent also writes one line to the PHP error log, saying which stage failed
  (section 12).

### SMTP

Add these lines to the configuration file, beside the database settings (section 4: the file `LOGD_DBCONNECT` names,
or `dbconnect.php`). This example sends through a provider's server with STARTTLS on port 587:

```php
$MAIL_TRANSPORT = 'smtp';
$SMTP_HOST = 'smtp.example.org';
$SMTP_PORT = 587;
$SMTP_SECURITY = 'starttls';
$SMTP_USER = 'game@example.org';
$SMTP_PASS = 'the password your mail provider gave you';
```

| Key | Value |
|---|---|
| `MAIL_TRANSPORT` | `smtp` to send through SMTP. `mail`, empty or left out: PHP's `mail()`, as before |
| `SMTP_HOST` | The mail server's host name, or its IP address |
| `SMTP_PORT` | Its port. Empty or left out: 587 for `starttls`, 465 for `tls`, 25 for `none` |
| `SMTP_SECURITY` | `starttls`: the connection starts plain and turns to TLS before anything else is sent (usually port 587). `tls`: TLS from the start (usually port 465). `none`: only to a relay on this machine (below) |
| `SMTP_USER`, `SMTP_PASS` | The login, both set or both left out, at most 255 bytes each. Sent with AUTH PLAIN, or AUTH LOGIN when the server offers only that, and only over TLS |
| `SMTP_CAFILE` | Optional: the absolute path of a CA certificate file (PEM) that PHP can read. When set, it is the only CA trusted. Left out, the system's CAs are trusted |

**Certificates are always checked.** With TLS, the game checks the server's certificate and that it was issued for
`SMTP_HOST`, on every connection; there is no setting that turns this off. A server whose certificate comes from a
private CA needs that CA in `SMTP_CAFILE`. Name the server as its certificate does: a certificate for a host name does
not cover the server's IP address. TLS needs PHP's `openssl` extension, which most builds have; without it every
message fails at the config stage.

**A relay on this machine.** If the server runs its own mail relay (for example Postfix, sending on for you), the game
can hand it mail without TLS:

```php
$MAIL_TRANSPORT = 'smtp';
$SMTP_HOST = '127.0.0.1';
$SMTP_SECURITY = 'none';
```

A connection without TLS goes only to `127.0.0.1`, `::1` or `localhost`, and never with a login. Another host, or a
login, is refused before anything connects, with a line in the error log.

**The password.** `SMTP_PASS` is kept only in the configuration file, which its owner and mode protect (section 4). The
game never shows it in Settings, `setup.php` or any other page, never writes it to a log or to the debug output,
and drops it from the page's variables as soon as the file is read.

**Changing the transport** is an edit to the configuration file: change or remove the lines, and the next page uses
them. There is nothing to change in Settings and nothing to run. Settings that cannot be used (a value the table
above does not allow, a login without its password, a plain connection to another host) do not fall back to `mail()`:
every message fails, each with a line in the PHP error log, until the file is fixed, and the Account Mail page says
why.

**Confirm that it works.** On the Account Mail page (in the staff navigation, under Game), **How mail leaves the server**
says where mail goes and how:
the server, the port, the security and whether a login is used, never the login itself. Press "Send" at "Send yourself a
test" (step 2 below). "A test is on its way to you." means the SMTP server accepted it: open it,
and press Confirm on the page its link shows. "The mail program refused the test." means it did not: the PHP
error log's line says which stage failed (section 12). Changing the transport does not turn account mail off, so send
a new test mail after every change to these lines.

**Time limits.** A message waits at most 10 seconds for the server to connect, finish the TLS handshake when it starts
with one, and greet, and at most 30 seconds in all. All the messages one page sends share those 30 seconds, and a
failure to connect, to finish TLS or to log in, or a server that runs out of time, stops the rest of that page's mail,
so a dead server costs a page one wait, not one per message. (The system's name lookup for `SMTP_HOST` is not bounded
by these limits.) A page that sends mail waits for it, so a slow server makes it slow; the sign-up page and the notices
after a password reset send their mail after the page. Web maintenance (`webcron.php`) is a page too: the expiration
warnings it could not send in its 30 seconds are tried again at the next maintenance, while `cron.php` gives each
message its own 30 seconds. The forgot-password page answers before its mail where the server can finish a response
early (PHP-FPM, LiteSpeed). Elsewhere (Apache's mod_php, for one) it sends first and holds every answer to 1.5 seconds,
so a send that takes longer than that makes the answer slower when an account matched: there, use a server that
answers quickly, or a relay on this machine.

### Account mail

Account mail is the mail that carries a link: password recovery, email verification and the confirmation of a new
address. It is off after the install, and it turns on only when the game has proved that its mail arrives. While it is
off, the game works as 1.1.2 did without its recovery and validation mail: players see no recovery link, Preferences
tells them to use Petition for Help to ask an administrator for a new password, and you reset passwords in the user
editor.

To turn it on, the Account Mail page (in the staff navigation, under Game) has four steps, each "Done" or "To do":

1. In Settings, Server and Mail, set **Game address** (`serverurl`) to the game's `https://` address and
   **Sender address for game mail** (`gameadminemail`) to a real address on the site's own domain (not the default
   `postmaster@localhost.com`). Every link in a mail is built from the game address, never from the request, so a
   wrong game address means dead links. These are the page's first two steps, each with a link to its setting; the setup
   checklist on Settings says whether each is usable too. Add an email address to your own administrator account in Preferences.
2. At "Send yourself a test", press "Send". The page
   says whether the mail transport (PHP's `mail()` or the SMTP server) accepted it. Open the mail and press Confirm on
   the page its link shows. If it does not arrive within a few minutes, check the spam folder, then the panel's mail
   log; on a VPS, point PHP's `sendmail_path` at a working relay client, or send through SMTP (above).
3. At "Turn it on", press "Turn On", which stands there once the first three steps are done. Changing the game address or the sender
   address later takes account mail out of effect until a new test mail is confirmed for them, and the page says that nothing is
   being sent; turning it off is always allowed.

While account mail is on:

- **Password recovery.** The sign-in page links to "Forgot your password?". A recovery link goes only to an address
  the player has verified, works for 30 minutes and once, and every request gets the same answer whatever it matched.
  Staff accounts may recover too, and every other megauser gets a game mail after a staff reset; "Stop That" at "Staff
  can get back in by mail" on the Account Mail page (`account_mail_staff`) turns that off, and you then reset staff
  passwords in Accounts.
- **Verification.** A player verifies their address from Preferences ("Verify", under Email Address); the link works for 24
  hours. A signed-in player whose address is not verified sees a one-line reminder, which they can dismiss.
- **Address changes.** A player changes their address in Preferences with their current password; the address changes
  only when the link mailed to the new address is confirmed, and a verified old address gets a notice of the request
  and of the change, without the new address or a link. While account mail is off, a change takes effect at once
  (still with the current password) and leaves the address unverified. Three changes a day are the most an account can
  make, with account mail off too.
- **Notification mail** (new in-game mail and expiration warnings) goes only to verified addresses.
- **Sign-ups confirm their address by mail** (`requirevalidemail`) can be turned on. A new player must then give
  an address and confirm it by mail before they can sign in; after the right password, the sign-in page offers to send
  the link again. Unconfirmed sign-ups are removed by daily maintenance after
  **Delete accounts never signed in to after this many days** (`expiretrashacct`) days, 1 by default; at 0 they stay
  until you delete them, and their names stay taken. On an account's page in Accounts, "Let them in without confirming" lets
  it sign in at once.
- **Limits.** Each account gets at most 3 recovery or verification mails an hour and 6 a day and 3 address change
  requests a day, each address at most 5 mails a day, and each network address at most 10 recovery requests and 30
  link opens an hour. The whole game sends at most **Most account mail sent per hour**
  (`account_mail_hourly`, 100 by default) account mails an hour; the game log (account mail) says when that limit
  was reached.
  The limits count the connecting address only (`REMOTE_ADDR`), so behind a proxy every player shares one. The
  sign-up limit (section 6, 5 an hour from one network address by default) holds whether account mail is on or off.

If mail stops working, the Account Mail page shows the mails refused in the last 24 hours, under "How It's Doing", and the game log
(account mail) has a line for each. Turn account mail off: new players can sign up without verification, and players
waiting for a confirmation can sign in.

**Access logs.** A link in account mail carries its one-use token in the address. The game never logs or shows it,
but your web server's access log records the address a player opens, with the token, and keeps it for the link's
life: 30 minutes for a recovery link, 24 hours for a verification, address change or test mail link. Keep access logs
and statistics behind the panel login, as for the setup file.

## 12. Logs

- **The PHP error log**: the file named by `error_log` in PHP's settings (section 1; with PHP-FPM, the pool's
  `php_admin_value[error_log]`). Where `error_log` is not set, PHP-FPM sends each error to the web server: nginx writes
  it into the site's nginx error log, in a line with `FastCGI sent in stderr` and then PHP's message, and Apache with
  PHP-FPM writes it into the site's Apache error log. The sample nginx rules name that log on their `error_log` line,
  `error_log /var/log/nginx/resurrection.error.log;` (`docs/hosting/nginx.conf`); without that line it is nginx's own
  log, often `/var/log/nginx/error.log`. Errors are logged with the file and line, never SQL, passwords or keys. An
  error the game does not catch gets PHP's own line, `PHP Fatal error:  Uncaught <class>: <message> in <file>:<line>`.
  Lines the game writes itself:

  | Line | Means |
  |---|---|
  | `Resurrection: the database configuration file cannot be used (...)` | The game is down: the reason and the file follow (section 4) |
  | `Resurrection: the game cannot read its own tables (<file>:<line> SQLSTATE <state> driver <number>). Nothing was changed.` | The game is down: one of its tables is damaged or missing (section 13). The last number is the database's own error number (1146: the table isn't there), and your host can say what it means. Don't empty the database: the characters are in it |
  | `Resurrection: the character of account <number> cannot be opened: a stored part is damaged (<part>). Nothing was changed.` | A player saw "Your Character Can't Be Opened". Find the number in Accounts and press **Repair** (below) |
  | `Resurrection: templates/resurrection.htm was refused; the safe frame is used: ...` | The page template was changed and fails its checks; the game draws its built-in frame. Restore `templates/` from the release |
  | `Resurrection: web install failed (...) at ...` | A `setup.php` install failed partway (section 5.3) |
  | `Resurrection: web upgrade failed (...) at ...` | A `setup.php` upgrade part failed; the page said what was applied |
  | `Resurrection: web maintenance failed at ...` | A web maintenance run failed; the Web Maintenance page says so at its top |
  | `Resurrection: <page> failed: <class> at <file>:<line>` | A page caught a failure and told the player that nothing was changed (a 5xx): report it with the file and line |
  | `Mail notification failed after game mail commit.` | The mail transport refused a new-mail notice (section 11); the game mail itself was delivered |
  | `Resurrection: SMTP mail was not sent: the <stage> stage failed (reply <code>): <reason>.` | An SMTP send failed and nothing was sent (section 11). The stage is `config` (the configuration file's mail lines cannot be used: the reason says which rule), `connect`, `TLS` (the certificate is not trusted, does not name the host, or the handshake failed), `auth` (the login was refused) or `send` (the server refused the sender, the recipient or the message). The code is the server's three-digit reply, or `none`. The line never holds the password, the message or a link |
  | `Resurrection: the update check failed at the <stage> stage: <reason>.` | Daily maintenance's update check failed (section 9, "The update check"); the next one is a day later. The stage is `config` (the configuration file's `UPDATE_CHECK_URL` or `UPDATE_CHECK_CAFILE` cannot be used: the reason says which rule), `connect`, `TLS` (the certificate is not trusted, does not name the host, or the handshake failed or ran out of time), `response` (not HTTP 200, not JSON, more than 64 KB, cut short or out of time) or `version` (the tag is not `vMAJOR.MINOR.PATCH`, the page is elsewhere, or it is a draft or a pre-release). The line holds nothing the server sent but its HTTP status code |
  | `Resurrection: the update check stopped at <file>:<line>.` | Something other than a failed check stopped the update check, such as the database refusing to store its result. Daily maintenance itself had finished and is recorded. Report it with the file and line |
  | `Character expiration failed for one account; it was left unchanged.` | Maintenance could not delete one expired character; it tries again next time |
  | `Runtime error in <file>:<line>` (inside a PHP "Uncaught" line) | A fault in the game or a module: report it with the file and line. The player saw "Something Went Wrong" (500) |

- **A player who keeps meeting the same refusal**: a refusal on the game's own pages says what did not happen and that
  nothing was changed, with one link onward; it never asks the player to repair anything or to contact you. A 5xx writes the `Resurrection: <page> failed` line above. "Your Character Can't Be Opened", or a 409 that comes back on every
  try, means a value stored on the account (the preferences, the buff list, the companions, the Dragon Point history, the return
  page or a stored fight) is not one the game accepts. The first signs the player out, names the part and sends them to the
  petition ("Tell the Staff"). Open the player in Accounts (`user.php`, the Accounts
  flag) and press **Repair** under Stored Records (`user.php?op=repair`), which stands open and says how many values can't be read. The page
  shows only the values that fail, each with what is stored, why it fails and one **Fix It**, which writes a debug log line naming the
  field and the administrator. A stored fight that can't go on also ends with the player's next game day, so Repair is for
  whoever can't wait. The Green Dragon's fight of a player below level 15 is one of these. A slain Dragon whose kill waits to
  be recorded is left by the new day.
- **`cron.php`'s error output**: the scheduler's mail or log (section 7).
- **In the game**, for administrators: the game log (Records, Game Log: `gamelog.php`) for game events such as
  maintenance, settings changes and petitions, with a filter by category, a find in the entries' text and a date range
  that work together; each player's debug log in Accounts; failed sign-ins
  (`invalid_credentials`), sign-ins refused by the limits (`signin_throttled`) and the setup page's failed upgrade
  attempts in the database's `faillog` table. Daily maintenance deletes its rows older than 30 days.
- The game does not rotate or trim the server's logs: that is the host's (most panels do it).

## 13. Troubleshooting

A game that can't answer says so on every page, with status 503, so that no search engine takes the page for the game. The
page says what whoever comes to play needs, and, under "I Run This Game", what failed and what to do. Nobody is signed out by
it.

**"Not Installed Yet".** There is no configuration file where the game looks, or the database it names has no table at all;
"What failed" says which. A new game: install it (section 5). A game that ran before: the configuration file is gone, or
`LOGD_DBCONNECT` points somewhere else than before, or its tables are gone. Put the file back from your backup, or restore your
last backup into the empty database (section 10); never install again over a game you want to keep.

**"Back Soon".** The files are newer than the database. Apply the upgrade (section 9, step 3). Players are
sent back to where they were when it is done.

**"The Game Is Down".** "What failed" says which:

- The game can't read, load or find its settings file, the configuration file (section 4): owner and mode, a folder PHP cannot
  enter, a damaged file, or a `LOGD_DBCONNECT` that is not an absolute path. Fix that and reload.
- The game can't connect to its database server, or the server answers but the game can't open its database there. Check the
  database server's name, the database, the user and its password in the panel against the file.
- The database answers, but the game can't read its own tables there: one is damaged or missing. **Don't empty the database:**
  the characters are in it. Keep a copy of it as it is (section 10; a dump can stop at the damaged table, and then your
  host can copy the database's files). The PHP error log has a line with the database's own error number (section 12): your
  host can say what it means, and may be able to repair the table. If not, restore your last backup (section 10). A database that an install stopped in partway shows this
  too: when nobody has played there, section 5.3 has what to do.
- The database isn't a completed installation. Two things look like this. **If people have played here**, the game's mark of a
  finished install is gone, and the characters are still there: don't empty the database. Keep a copy of it as it is, then
  restore your last backup (section 10). **If an install stopped partway and nobody has played**, find out why, empty the
  database and install again (section 5.3).
- A newer version has upgraded this database (a downgrade): put the newer version's files back, or restore the backup
  taken before that upgrade.
- The database's record of upgrade steps is out of order: `php scripts/upgrade.php --dry-run` names the missing step;
  restore the backup taken before the last upgrade.
- The database holds a 1.1.2 game: Resurrection does not upgrade or migrate a 1.1.2 database. Install fresh into an
  empty database.

**"Your Character Can't Be Opened".** Something stored of that player's character is damaged, and nothing was changed: section
12 says how to repair it.

**"Something Went Wrong" (500).** A page stopped on an error. The PHP error log has it (section 12); what the player did last may
not have been saved.

**"This page needs HTTPS" (`setup.php`, 403).** Open it with `https://`. If HTTPS already ends at a proxy in front of
the site and PHP sees plain HTTP, add the third line `https-terminated-upstream` to the setup file (section 5.2). For
the game itself, make the server tell PHP `HTTPS=on` (the sample rules do), so the session and form cookies are marked
Secure; never decide it from a header the visitor can send.

**`setup.php` answers an empty page (404).** That is on purpose whenever the game is installed and current, or the
configuration file or database cannot be used. Open the home page to see which.

**The setup file is refused.** The page says why: no file yet, a file PHP cannot read, lines that are not exactly as shown,
older than 60 minutes, more than 5 minutes ahead of the server's clock, or already used. Make a new file with a new
value.

**"Too many attempts" on sign-in.** A sign-in limit holds (section 6): wait the minutes it
names. If every player gets it at once, the server probably sees one proxy's address for all of them (section 6,
"Behind a proxy or a CDN").

**Every new character is Human and a student of the mystical powers.** Every race module, or every specialty module, is
turned off. A player's new day then does what 1.1.2 did: it says no races (or no specialties) were installed, makes the
player Human (or a student of the mystical powers) and goes on with one Continue, so nobody is stuck, but nobody chooses
either. A fresh install turns on all four races and all three specialties; to give players the choice again, turn at
least one race module and one specialty module back on in Modules (`modules.php`; in the staff navigation, under Game;
it opens on every installed module, and "Turn On" under "More" in a row turns one on; "Turned off first" under "Show" puts those on top).
The game writes nothing to the error log for this.

**Every page answers 500 right after adding `.htaccess`.** The host does not allow a directive in it. Delete it
(section 3).

**Pages work but look wrong, or buttons do nothing.** A third-party module may print inline script or style; see
`csp_mode` (section 6). The browser's console names what the policy refused.

**The session folder keeps growing.** Nothing cleans the folder named by `session.save_path`. The game leaves a
session file for each signed-in player who goes without signing out and for the other visits
[section 1](#1-what-you-need) lists (`1.0.0` also made one for each request from a client that keeps no cookies), and
some Linux packages turn PHP's own cleanup off and clean only the folders named in `php.ini`, never one set in the
site's PHP-FPM pool. Turn garbage collection on in the pool file, or delete the folder's `sess_*` files older than
`session.gc_maxlifetime` on a schedule, as section 1 shows. With `session.gc_maxlifetime` at or above the game's
`LOGINTIMEOUT`, no file that old holds a player the game would not sign out anyway.

## 14. The host checklist

**Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each
host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the
public. **No independent security review** has been done.

What stands between a server and a public game is in two lists. The project's gates are what its code and documents
must meet, each marked met with its evidence: `docs/SECURITY-STATUS.md`, "Public hosting: the project's gates". This
checklist is the other list: what you complete on your own server, because only you can. The project can describe each
item; it cannot do it or check it for you. Work through it before you open the game to the public, and again after you
move the game or change the server.

- [ ] **TLS and the proxy.** The game answers only over HTTPS with a real certificate; plain HTTP moves to HTTPS
  (except certificate renewals); PHP sees `HTTPS` as `on` (section 1). Once HTTPS works, send the
  Strict-Transport-Security header on every HTTPS answer, so a browser that has seen the site never tries plain HTTP
  for it again. The game does not send it, because only the web server knows that the site is HTTPS for good. The
  sample rules carry it, in these lines:

  ```nginx
  add_header Strict-Transport-Security "max-age=31536000" always;
  ```

  ```apache
  <IfModule mod_headers.c>
      Header always set Strict-Transport-Security "max-age=31536000"
  </IfModule>
  ```

  The first goes in the nginx `server` block that listens on 443 (`docs/hosting/nginx.conf`), the second in Apache's
  `<VirtualHost *:443>` (`docs/hosting/apache.conf`); the `.htaccess` sample (`docs/hosting/htaccess`) sends it only
  over HTTPS. nginx drops a server's add_header lines inside any location that has an add_header of its own; the
  sample's locations have none, so if you add one, repeat the line there. `max-age` is in seconds: 31536000 is a year. A browser keeps the rule for that long even if you take the
  header away, so start with a short value, such as 300, and raise it once HTTPS has worked for a while. Add
  `includeSubDomains` only if every site under the domain is HTTPS. Behind a proxy or a CDN that ends TLS, send the
  header from whichever answers the browser, and make the server set the visitor's real address from the proxy's
  header only for requests that come from the proxy (section 6, "Sign-in limits"). To check: section 8, step 3, shows
  the header in the browser's developer tools.
- [ ] **Sessions and cookies.** `session.save_path` is a folder only this site uses, mode 0700, with its cleanup
  (section 1). The game marks its cookies Secure only while PHP sees `HTTPS` as `on`: in the browser's developer tools
  (Application, Cookies) the session cookie, `rzform` and `lgi` show Secure and HttpOnly. The game is the only site on
  its domain: a site that shares the domain could plant a session or form cookie for it.
- [ ] **Internal files.** The paths section 3 refuses are refused by your server (the sample rules, or your panel's
  own), and section 8's steps 1 and 2 pass. The configuration file sits outside the docroot where your host allows it
  (`LOGD_DBCONNECT`, section 4). Only the files section 2's "Upload these" names are on the server.
- [ ] **Isolation and least privilege.** The game runs as its own user, or its own PHP-FPM pool, that no other site
  shares. It can write only where it must: its session folder, its PHP error log, and while you install, the folder
  that gets the configuration file (section 5). Other sites on the server cannot read its files, sessions or logs. The database user can reach only the game's database, with
  these privileges:

  | What runs | Privileges on the game's database |
  |---|---|
  | Play, staff pages and daily maintenance | `SELECT`, `INSERT`, `UPDATE`, `DELETE`; daily maintenance's `OPTIMIZE TABLE` needs only `SELECT` and `INSERT` |
  | Install (`setup.php` or `scripts/install.php`) | the above, and `CREATE`, `ALTER`, `INDEX`, `DROP` and `LOCK TABLES`: it makes every table, drops a table of the same name left from a failed install, and installs the bundled modules, which add tables and columns and lock the table of the modules' hooks while they register |
  | Upgrade (`setup.php` or `scripts/upgrade.php`) | the same as install: the upgrade steps add tables, columns and keys |
  | Modules: install, uninstall and reinstall | the same as install: a module adds its own tables or columns when installed and drops them when uninstalled |

  The game uses one configuration file, so one database user, for all four. Give that user these on the game's
  database only (`GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, LOCK TABLES ON game_db.* TO
  ...`, with your names). It needs no privilege on any other database and none of the server-wide ones: not `SUPER`,
  `FILE`, `PROCESS`, `RELOAD`, `GRANT OPTION`, `CREATE USER`, nor routines, triggers, events or views. If you take
  `CREATE`, `ALTER`, `INDEX`, `DROP` and `LOCK TABLES` away after the install, the game plays, but the Modules page
  cannot install, reinstall or uninstall a module, and an upgrade fails until you give them back for it.
- [ ] **Backup with a tested restore.** A backup of the database and the configuration file on a schedule, kept
  private and away from the server, and one restore done into an empty database and played, before you need it
  (section 10).
- [ ] **Monitoring.** Something that tells you when the site is down; a look at the PHP error log (section 12), the
  disk and the session folder's size; and Staff Home's list of what the server needs, which says in words when daily maintenance is
  late or has failed, when account mail is held back and when a newer release is out. The project ships no monitoring.
- [ ] **Daily maintenance.** A scheduler runs `cron.php` every 15 minutes, or fetches the web maintenance address
  (section 7), and the status line says it ran.
- [ ] **Abuse control: your part.** The game limits sign-ins, sign-ups, comments and player mail itself (section 6,
  "Sign-in limits" and "Sign-up, comment and mail limits"). Every one of those limits counts the address PHP sees
  (`REMOTE_ADDR`). Behind a proxy or a CDN, make the server set the visitor's real address from the proxy's header,
  only for requests that come from the proxy (section 6 names the nginx and Apache modules), or every visitor shares
  one address's limits. Anything beyond the game's limits, such as a CAPTCHA, limits at the web server or a firewall,
  is yours.
- [ ] **Mail.** For a public game: a transport whose mail arrives (SMTP is best, section 11), a real sender address on
  the site's domain, and account mail turned on, so players can recover their passwords and confirm their addresses.
- [ ] **Logs.** The web server's access logs and the PHP error log are private (behind the panel login or readable
  only by you) and rotated. An access log holds the one-use links from account mail while they work (section 11).
- [ ] **Staff.** Each staff flag granted on purpose, to someone who uses it (section 16); the login banner, the
  Message of the day and the sender address set; someone reads petitions.
- [ ] **What runs.** Only the bundled modules (24 in `1.1.0`, 29 from `1.2.0`); Content Security Policy at Enforce
  (`csp_mode`, section 6); the 1.1.2 data cache off.
- [ ] **The license.** The credits stay on every page, the source code address (`sourceurl`) points at the source
  your server runs, and you have read `LICENSE.txt` and `NOTICE` (section 6, "Source code address" and "The credits").

## 15. Personal data the game keeps

What the game stores about the people who play it, where, for how long, and what removes it. It is a list of facts
about the software, for you and for anyone who advises you; it is not legal advice, and what the law asks of you
depends on where you and your players are. The game asks for no age and stores none (a character's age is in game
days), shows no privacy notice and has no export of a player's data.

| What | Where it is stored | How long it is kept | What removes it |
|---|---|---|---|
| Sign-in name, character name, password (bcrypt hash only), email address and whether it is verified, sign-up date, last time on, the bio, the character's sex (a game choice), who referred the player, contributor points, preferences | `accounts` | until the character is deleted or expires: after 45 days without signing in, 10 for a character still at level 1, 1 for an account never signed in to (Settings, Sign-ups and accounts: `expireoldacct`, `expirenewacct`, `expiretrashacct`); an account with the flag "The account never expires" stays | deleting the character; character expiration |
| The last network address the account came from (`lastip`, each request) and its browser ID (`uniqueid`, the `lgi` cookie's value) | `accounts` | as the account | as the account |
| The last page the player saw, as the game drew it | `accounts_output` | as the account | as the account |
| What players say, with author and time, and which comment one answers | `commentary` | at the closed places (the clan halls, the Rock, the Hunter's Lodge, the Shades, Staff Chat, the notes on petitions and a module's own place that isn't public) 180 days (`expirecontent`); everywhere else for good | at the closed places daily maintenance; its author's own Take Down; staff; deleting the character deletes its comments and every answer to them |
| Who likes which comment, and since when | `commentary_likes` | as long as the comment, or the staff's record of it | the player taking the like back; daily maintenance, once the comment is gone; deleting the character |
| Which comment a player reported, the reason typed, the date, and the staff member who closed the report | `commentary_reports` | as long as the comment, or the staff's record of it | daily maintenance, once the comment is gone; its author taking the comment down; deleting the character |
| When a player posted a comment they took down since, for the limit on comments | `commentary_taken` | an hour, until the next daily maintenance | daily maintenance; deleting the character |
| Whom a comment said in the open calls by "@" and their name: the comment, the player and the name as it was typed | `commentary_names` | as long as the comment, or the staff's record of it | the author taking the comment down; daily maintenance, once the comment is gone; deleting either character |
| Who follows whom, and since when | `account_follows` | until the player stops, blocks the other, or either character is deleted | the player; deleting either character |
| Who blocks whom, and since when | `account_blocks` | until the player stops, or either character is deleted | the player; deleting either character |
| The last reply to their posts, or comment that names them, a player has seen in the feed (a comment's number, no date) | `account_feed` | until the character is deleted | deleting the character; daily maintenance, once the account is gone |
| What a player puts on their page for others to read: a motto, up to five links, a banner and a pinned comment, and when the motto or a link last changed (the few words there are the bio, above) | `account_pages` | as the account | the player, on Edit Your Page; staff, in Moderation; deleting the character |
| Whose page a player reported, the reason typed, the date, the staff member who closed the report, and the page's motto, words and links as they were | `account_page_reports` | until either character is deleted; the copy of the page until staff close the report | deleting either character; daily maintenance, once an account is gone; for the copy, Take It Down and Keep It in Moderation |
| Comments staff took down, kept so staff can see them and put them back, and comments their author took down while they were reported, kept so staff can see them, with the author's name and sign-in name, the reason the staff member gave and whether the author was banned with it | `moderatedcomments` | 180 days (`expirecontent`) | daily maintenance; putting the comment back; deleting the character replaces the author with "Deleted character" |
| What staff took off a player's page (the motto, the words, the links), kept so staff can put it back, with the staff member, the date and the reason | `moderatedpages` | 180 days (`expirecontent`) | daily maintenance; putting it back; deleting the character |
| Player mail, sent and received | `mail` | 14 days (`oldmail`) | daily maintenance; deleting the character deletes what it sent and received |
| Petitions: the text, the name and email typed into the form, the account, the network address, the page the player was on, and the staff's discussion | `petitions`, and `commentary` for the discussion | an open petition until staff close it; a closed one 7 days | daily maintenance (closed for 7 days); deleting the character deletes the petitions it filed |
| The debug log: a player's gold, gems, gear, staff edits to the account and bans entered | `debuglog` | a tenth of `expirecontent`: 18 days by default | daily maintenance; deleting the character deletes its own lines |
| The game log: settings changes, maintenance, the sign-in names of characters that expired | `gamelog` | one month | daily maintenance |
| Failed and throttled sign-ins, a wrong current password in Preferences among them: the network address (an IPv6 address as its /64) and a hash of the name typed; `setup.php`'s failures with the address | `faillog` | 30 days | daily maintenance |
| Account mail events: the account, the network address (IPv6 as its /64) and a hash of the email address | `account_mail_log` | 30 days | daily maintenance; deleting the character deletes its rows older than a day and unlinks the last day's |
| Account mail links: a hash of each link's token, with the address it was sent to | `account_tokens` | 7 days after it is used or expires | daily maintenance; deleting the character |
| Referring sites: the address a visitor came from, its site, the page, and the network address of the last visitor from it | `referers` | until not seen for a month, or for `expirecontent` days when that is shorter | daily maintenance; sorting them again keeps the rows |
| Daily News lines that name players | `news` | `expirecontent` days (180) | daily maintenance; deleting the character deletes its own lines |
| Bans: a network address or the start of one, or a browser ID, the reason, the end date and who entered it | `bans` | until the ban ends; a ban for good until staff lift it | daily maintenance (ended bans); Lift, on Bans |
| Poll votes | `pollresults` | until the poll or the character is deleted | deleting the character; deleting the poll |
| The modules' data about a player (a module's own preferences) | `module_userprefs` | as the account | deleting the character; daily maintenance deletes the preferences of modules no longer installed |
| The Crier's Board (off after the install): notices and replies; who follows and who blocks whom; what a player reported, with the reason typed | the module's own tables, with the times its limit counts | until the player takes the line down, unfollows or unblocks, or the character is deleted; a pin's time at most a day | deleting the character; the player's own Take Down, Unfollow and Unblock; uninstalling the module |
| The Crier's Board's audit: the text of what staff removed, or of what its author deleted while it was reported, with the reason, the staff member and the date | the module's own table for it | until the module is uninstalled | uninstalling the module; deleting the character leaves the row, its author shown as "a deleted character" |
| The browser ID cookie (`lgi`), set for every visitor, signed in or not | the visitor's browser, and `accounts` and `bans` | 365 days in the browser | the visitor |
| The session cookie and the form cookie (`rzform`, 2 hours, for a visitor's forms before signing in); `setup.php`'s own session (`rzsetup`) while you install | the visitor's browser; a session file on your server for a signed-in player (section 1) | the session: until sign-out or time-out, and the file until the session folder's cleanup | sign-out; the session folder's cleanup |

The cleanups of closed places' comments, what staff took down, the debug log and the game log run only while `expirecontent` is above 0;
at 0 those are kept until someone deletes them. What hangs on a comment that is gone goes at either setting.
A like, a report, a follow and a block are a player's own doing at any place to talk. Daily maintenance must run for any of these cleanups (section 7).

**Deleting a player's data.** The game removes a player's data by deleting the character: the player does it in
Preferences while **Players may delete their own character** (`selfdelete`) is on (off after the install), or staff
do it in Accounts (Delete, under More on the player's row, with the Accounts flag). What that deletes, what it keeps without the player and what it keeps
as it is, is section 7, "What deleting a character removes". The rest goes at the times above. There is no tool that
removes a person's data while keeping the character.

**Outside the database.** Your server holds more: the session files, the web server's access logs (with network
addresses, the pages opened and the account mail links), the PHP error log, backups, and the 1.1.2 data cache files
if you turned that cache on. How long these are kept, and who can read them, is yours to set.

## 16. What staff find where

Every staff page is in the staff navigation, under one of four headings, and each opens only for an account whose
flags allow it. You grant flags in Accounts: open the account, then Staff Powers, where each flag is named
by what it opens (below, as that line names them). Only a megauser can grant every flag. Grant each to someone who will
use it: a flag opens everything its line names.

**Staff Home** (`superuser.php`) opens for any flag there but three, which give no staff page: "Debug output at
the foot of every page", "A New Day link in the village and the Shades and the news" and "The account never expires". It shows what needs attention, each part only to staff whose
flags open its page: what waits for staff (petitions, bans ending this week, what was said today and, while The Crier's Board is
on, what players reported there), what the server needs (the Settings flag) and the game log's last ten entries (the same flag).
**Staff Chat**, the staff's own comment section, is a row there. **Back to the Game** returns to the village.

| Heading | Page | The flag that opens it (as Staff Powers names it) | What it records |
|---|---|---|---|
| Players | Accounts (`user.php`) | Accounts and bans and titles; the ban from moderation; bounties and drinks | A debug log line for each change to an account: a new password, the flags, the name and every other field. Deleting an account: a Daily News line and a debug log line |
| Players | Bans (`user.php?op=removeban`) | the same | Entering a ban: a debug log line with the address or ID, the end and the reason. Lifting a ban: nothing |
| Players | Petitions (`viewpetition.php`) | Petitions | The petition's status and the staff's notes are kept with it, and that it was answered by mail; a status change writes no log line. An answer is a letter in the player's mail |
| Players | Moderation (`moderate.php`), its tabs Reported, Everything Said, Players' Pages | Moderation and bios and rude words; delete any comment | What is taken down, a comment or a part of a page, is kept with who took it down, when and why for 180 days, and its player gets a letter with the reason. Clan halls need "Moderate the clan halls' comments" as well, and a petition's notes "Petitions": only what somebody may moderate waits for them. Taking off a part of a page, and letting its player write again: a debug log line |
| Players | Record (`moderate.php?op=audit`), a tab of Moderation | Moderation audit: see and restore deleted comments | Putting something back takes it out of the record and sends its player a letter; a part of a page also writes a debug log line. This flag alone opens the tab, and it lists what was taken down at every place |
| Players | Crier's Board Reports (`runmodule.php?module=criersboard&op=staff`), a row on Moderation, while the board is on | the same | Take It Down: a row in the board's record, with the text, the reason and who did it. Take It Down and Keep It: a debug log line |
| Players | Crier's Board Record (`runmodule.php?module=criersboard&op=staffaudit`), under Show on Moderation's Record, while the board is on | Moderation audit: see and restore deleted comments | Putting a line back: who and when, in its row, which stays, and a debug log line |
| Players | Contributor Points (`donators.php`) | Contributor Points | A debug log line each time points are given or taken, with the reason; the player gets a letter |
| Players | Message of the Day (`motd.php`) | Message of the Day | The item itself, with its author and date |
| World | Creatures, Masters, Taunts | Creatures and masters and taunts | Nothing |
| World | Weapons, Armor | Weapons and armor | Nothing |
| World | Mounts, Companions | Mounts and companions | Nothing; a module's settings for one that were changed: a game log line for each module |
| World | Titles (`titleedit.php`) | Accounts and bans and titles; the ban from moderation; bounties and drinks | Nothing |
| World | Rude Words (`badword.php`) | Moderation and bios and rude words; delete any comment | Nothing |
| World | Module editors (Bounties, 1.1.2's Dag's Bounty Lists; Drinks, also for a player whose "Has access to the drinks editor" is Yes) | Accounts and bans and titles; the ban from moderation; bounties and drinks | Nothing; a module's settings for a drink that were changed: a game log line for each module |
| Game | Settings (`configuration.php`) and each module's settings | Settings and web maintenance and account mail; game log and stats and referring sites | A game log line for each setting changed, old value to new |
| Game | Modules (`modules.php`) | Modules | Nothing; the page says what each operation did |
| Game | Web Maintenance | Settings and web maintenance and account mail; game log and stats and referring sites | A game log line for turning it on or off and for a new address |
| Game | Account Mail | the same | A game log line for turning it on or off, for each test mail and its confirmation, and for the staff recovery choice |
| Game | Texts to Translate (`untranslated.php`) | Texts to translate; a T beside every text while it is turned on | Each translation keeps its author; a game log line for turning collecting on or off |
| Records | Game Log (`gamelog.php`), Numbers (`stats.php`), Referring Sites (`referers.php`) | Settings and web maintenance and account mail; game log and stats and referring sites | Nothing; they show what the game recorded |

**Bounties.** One you set yourself is the Green Dragon's: it costs nobody anything and counts at once. Together with what is open on that player already it can't
pass 1,000,000,000 gold, since nobody can win a fight that would pay more gold than a player can hold. "Clear" deletes the closed ones that are older than a tenth
of the content expiry (18 days as the game ships).

**Message of the day.** "See It First" shows a message as players will see it, and nothing is posted. A poll can't be changed once it's up, and deleting it deletes its votes. "Put
today's date on it" gives every player the mark in the header again only for the message written last.

**Translating.** The game keeps no list of its texts: one waits in Texts to Translate once a page has shown it to somebody in a language that has no translation for it, and only while the game collects them. "Collect the texts players meet", on that page,
turns it on and off for the whole game: it is off as the game ships, and its button is for staff who may change Settings as well as translate. Pages are slower while it is on, so turn it off when enough has come together; what waits stays. English is never collected, since the texts are written in it: play in the language you translate into. "Put a T beside every text"
is each translator's own: a T beside a text opens it, and those of a page's buttons and labels are in one line at its end, "Texts in This Page's Buttons and Labels". A translation may leave out a mark such as `%s` or have it in another place (`%2$s` for the second), but not ask for more of them than its text has: the game would show nothing there. Write a `%` of its own as `%%`. "Delete" takes a translation away,
and players read English there again.

**Petitions.** A petition's page has a box to answer it: the answer is a letter in the game's mail, under the mail's own limits, with the petition
under it. A visitor who left an email address is answered from your own mail program. Take It marks a petition Being Worked On for the other staff,
and a closed one is deleted after 7 days.

**Bans.** A ban stops a network address, or everything that starts the same, or one browser. Add a Ban, on Bans or on an account's page, takes an
address of up to 40 letters, so a whole IPv6 address fits (1.1.0 took 15). An IPv6 address changes from day to day behind the same line, so from an
account the form offers its first four groups, which one home shares. A ban stops nobody who is in the game until they log out, and never staff or an
account whose settings let it in; Bans doesn't count them.

**Modules.** Each installed module has a row under its kind, with "On" or "Off"; "Show" gives other orders, one kind, or the ones not
installed. The row of a module with settings leads to them. "More" has "Turn Off" or "Turn On", "Reinstall" and "Uninstall": turning off keeps
its settings and its players' data, uninstalling deletes both. At the foot of one kind's list "Several at Once" does the same for those you tick. A
module that needs another says so, and can't be turned on without it. A file in `modules/` that isn't one of the game's own can't be installed.

**Mounts, companions and drinks.** Each has a row, and the row leads to its page, whose lines open: what it is, its price, what it does in a
fight, what it says, and a line for each module that has something to set for it. One press saves them all. A new one is off until you press
"Sell It", "Hire It Out" or "Serve It" under "More"; "Delete" is there too, for a mount or a companion once it's off. If you turn on Multiple Cities, say
which drinks the dwarves' bar serves: it has none on tap until you do. On a drink's page, under "Race - Dwarf", choose Yes for "Is this drink
served in the dwarven inn?". Under "Multiple Cities" the same page has whether the capital's inn serves it, which every drink begins with.

**Titles.** A title is for a number of dragon kills, from 0, in words for a man and for a woman, 25 letters each at most with their color codes. Keep one for 0: without
it a new player is called Farmboy, a woman too, and Titles warns you. "Give", under "Put Them Right", gives every player whose title doesn't fit their kills one that
does, after you have changed the titles; it says who was changed and whose name would have been too long, and if it stops, "Give Them Again" goes on.

**Rude words.** The filter masks the words under "Filtered" in talk, bios and player mail, refuses a new name that holds one, and passes those under "Always Allowed". It
is on unless "Filter bad words" in Settings, under Talk and Player Mail, is No; the page says which. "Try some words" shows what a player would read, which word of the
list caught it, and what an allowed word saved. "Add" and "Remove" take one word at a time, and no word is in sight until you open "See All" or look for one.

- A `*` at the start or the end of a filtered word stands for anything: `orc*` also catches "orcs", and `*orc*` "torch". Without one, only the word by itself is caught.
- The words are patterns. `.` is any one letter, `?` says that the letter before it may be missing, `+` that it may come again, and `|` stands between two words that are
  both meant; `( ) [ ] { } ^ $` have a meaning too. A `\` before a mark makes it no more than that mark. A word that ends in such a mark, such as `bad\(`, is caught only
  where a letter or a digit comes right after it. Capitals make no difference, and some letters also catch what is
  written for them, such as a 4 or an @ for an a.
- "Add" refuses a word that can't be used, such as a `(` or a `.` alone, and says why. A word needs a letter that has to be there: a `.` between letters is fine.
  One that was stored before is passed over and named at the top of the page with "Remove": until this version it stopped every line of talk, bio and letter with an error.
- An allowed word is the whole word, letter by letter, in capitals or not: with `*orc*` filtered, allow "torch" and "torches" each. A `*` there is no more than a `*`.
- A staff member with the flag for Rude Words isn't filtered: the game tells them what a player's text would have been.

**The Crier's Board's reports.** If you turn the board on, someone has to read what players report. A report hides
nothing by itself: the line stays up until staff decide. The staff navigation says how many wait ("Moderation, 3
reported"), and Staff Home counts them under Waiting for You. On the board's page, Take It Down takes the line down with a
reason you type (its author sees only that staff removed it) and Keep It, under More, closes its reports and leaves it up. What
was taken down can be put back from the board's record. A player holds at most 20 open reports, so unread ones stop further ones.

A staff action that cannot be undone asks first, on a page from the server: the first press changes nothing and shows
a question that names what it acts on and says what is lost, with the button that does it and Cancel. It asks the
same with JavaScript off. This covers every Delete (an account's, with the list of what deleting a character removes
and keeps from section 7; a creature, master, weapon, piece of armor, mount, companion, title, taunt, drink, Message
of the day item or news line), the three things under Help Them on an account's page (a new day, getting a player
unstuck, letting them in without confirming), Lift on a ban, Block on
a clan's description, Close and Clear on Bounties, Delete on a translation, Web Maintenance's "Make a New One" and "Turn Off",
and, as before, Modules' "Turn Off" and "Uninstall", sorting the referring addresses again, "Give" on Titles and the nine settings that ask you first, whose buttons are "Save It" and "Go Back".
What can be set back asks nothing of the kind: a petition's Close (set its status again), taking something down in Moderation, with
or without a ban (it asks why, and the player reads the answer; put it back from the Record; lift the ban), entering a ban, Let Them Write Again, turning a module on or
reinstalling it (it keeps its settings and its players' data, and is off afterwards), every button on Account Mail, and turning web
maintenance on. In Moderation and its record a clan hall's comments are named by the clan ("Clan hall: " and its name).
Every Place leaves the clan halls' and the petitions' comments out, and says so: each clan hall is one of the places
under Where, for the staff who moderate it, and a petition's comments are on the petition.

A player's own actions that cannot be undone ask the same way: deleting their character in Preferences (while
**Players may delete their own character** is on; the question says what goes and what stays, and a line under it opens what is
deleted and kept, as section 7 has it) and a
clan leader's or officer's Remove From Clan (the question names the member) and Turn Down of an application, a
founder's Step down (the question gives the new rank and says whether another founder of the clan could make them founder
again), and leaving a clan (the question says the rank that is lost, who becomes leader, or that the clan is deleted and
what another would cost). No page of the game asks in the browser.

Accounts opens on a find, with the order beside it, and a row for each account: press the name for the account's page, or More to
ban, read the debug log or delete. A name is found by its letters in order, accents and all.

An account's page has ten lines that open, each with what is in it now: Account, Character, Numbers, Gold and Gear, Today,
While Dead, Clan, Staff Powers, Modules and Stored Records. Each field is named in plain words, with a line
of help under the name where what it does is not plain, and a yes or no field is a Yes and a No to choose. Under Modules is a
link to each module with something to set for that player. Under Stored Records are the values
the game keeps in a stored form (the links the player may follow, dragon points spent, buffs, preferences, contributor
point purchases, companions and the fight in progress), as lines of text that cannot be changed there; a value that
cannot be read shows as "Unreadable" with its size. After the email address, a line says whether the player has
confirmed it. **Save the Account** stores only the fields you changed, with a debug log line for each, and says at the top what
it saved; a save with nothing changed stores and logs nothing. A value it cannot take saves nothing: the page comes back with
all you typed but a password, and says what is wrong beside the field. If something you changed has changed for the player
since you opened the page, nothing is saved, and the page names it.

Under the form, **Help Them** gives a player a new day, gets one unstuck who is on a page with no way out, and lets one in who
never confirmed their email. The debug log is the player's record: what they did and what was done to them, a hundred entries a
page, with who did it and to whom, and the last page they saw.

Two flags reach further than a page. "Megauser: may set and clear every flag here and always has Accounts; runs the
web upgrade; sees the update notice; sets how a creature fights" is for the server's owner. "How a creature fights (its page
in Creatures)" lets its holder choose whether a creature fights the usual way or steals gold, beside the flag for creatures. "Developer tools in play:
force an event; abort a fight; god mode and restart in the dragon fight" and "A New Day link in the village and the
Shades and the news" change play for that account, so a game open to the public gives them to nobody who plays.

The debug log keeps 18 days and the game log a month by default (section 15), so the record of what staff did is
short: keep your own notes of what matters. A staff member reads the debug log from an account's page or its row in Accounts and
the game log in Records.

## Where these facts come from

This guide follows the code of the version it ships with: a task that changes what it describes updates it in the
same commit. The evidence for each part: `docs/history/phase-6/PHASE6-RC-READINESS-20261106.md`
(sections 1.3 to 1.7, 4.3 and 11), `docs/history/phase-6/PHASE6-TASK3-HARDENING-20261106.md` (headers, `csp_mode`, the internal-file
guard, the page of a configuration file that cannot be used, `LOGD_DBCONNECT`, `vendor/`), `docs/history/phase-6/PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md` (section 7
and its decisions), `docs/history/phase-6/PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md` (maintenance, web maintenance),
`docs/history/phase-6/PHASE6-TASK5B-SETUP-PAGE-20261106.md` (`setup.php`) and `docs/history/phase-6/PHASE6-TASK6-HOST-GUIDE-20261107.md` (this guide,
the sample rules and their checks). Section 11's account mail follows `docs/history/phase-6/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md`
(section 11) and the tasks that built it: `docs/history/phase-6/PHASE6-TASK13A-20261112.md`, `docs/history/phase-6/PHASE6-TASK13B-20261112.md` and
`docs/history/phase-6/PHASE6-TASK13C-20261113.md`. The later changes are in the Phase 6 task records that made them, from task 16 on,
and in the maintenance task records after `1.0.0` (`docs/README.md` lists every record). Sections 14 to 16 follow
the public hosting gap list (`docs/history/maintenance/PUBLIC-HOSTING-GAP-LIST-20261130.md`, rows D1 to D10 and O1 to O13) and
`docs/history/maintenance/MAINT18-20261204.md`, which checked each fact against the code. Local play and development are in
`docs/MODERN-INSTALLATION.md`.
