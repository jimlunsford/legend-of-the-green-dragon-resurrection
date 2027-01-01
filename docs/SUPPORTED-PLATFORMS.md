# Supported platforms

The PHP and database versions Resurrection supports, and what the project tests on them. To run the game on a web
server, follow the host guide, [`HOST-GUIDE.md`](HOST-GUIDE.md); to play on your own computer, see
[`MODERN-INSTALLATION.md`](MODERN-INSTALLATION.md).

## PHP

PHP 8.4 or 8.5, nothing older or newer: `composer.json` allows only these two (`~8.4.0 || ~8.5.0`). The web setup
page's check (`setup.php`) fails a PHP older than 8.4 and warns on one newer than 8.5 ("untested; Resurrection supports
PHP 8.4 and 8.5"); after the warning, setup may continue.

| Version | Tested with | PHP's active support | PHP's security support |
|---|---|---|---|
| 8.5 | MySQL 8.4 | Through 2027-12-31 | Through 2029-12-31 |
| 8.4 | MariaDB 11.4 and MariaDB 10.11 | Through 2026-12-31 | Through 2028-12-31 |

The dates are from PHP's [supported versions](https://www.php.net/supported-versions.php) page (checked 2026-11-20).
PHP 8.6, released 2026-11-19, is not supported: `composer.json` does not allow it, and the project does not test it.

The game needs the extensions `composer.json` lists: `ctype`, `filter`, `json`, `mbstring`, `pdo`, `pdo_mysql` and
`session`. A PHP built without sessions cannot run it. It loads no Composer package when it runs, so a hosted copy has
no `vendor/` folder, and it does not depend on PHP's output buffering.

Development also needs Composer 2, the `dom`, `xml`, `xmlwriter` and `tokenizer` extensions, Python 3 and Git. The
development tools are locked in `composer.lock`: PHPUnit 12.5.35 and PHPStan 2.2.14.

## Databases

MariaDB 10.11 or 11.4, or MySQL 8.4. All three are long-term support series: MariaDB 11.4 is maintained through May
2029 and MariaDB 10.11 through February 2028 under the
[MariaDB maintenance policy](https://mariadb.org/about/#maintenance-policy) (10.11's date checked 2026-12-02), and MySQL
8.4 is an LTS series under the [MySQL release model](https://dev.mysql.com/doc/refman/8.4/en/mysql-releases.html).
MariaDB 10.11 is the version Debian 12 and Ubuntu 24.04 ship; it has been a tested pair since maintenance task 10
(Jim's decision of 2026-12-01).

What the game expects of the database:

- An empty database, created with the `utf8mb4` character set, and a user allowed only on that database (never root).
  A fresh install creates 47 tables, InnoDB, `utf8mb4_unicode_ci`.
- Its connection uses PDO with `utf8mb4`, native prepared statements, every value bound, and multi-statement execution
  off.
- It adds `STRICT_TRANS_TABLES`, `NO_ZERO_DATE`, `NO_ZERO_IN_DATE`, `ERROR_FOR_DIVISION_BY_ZERO` and
  `NO_ENGINE_SUBSTITUTION` to the server's SQL mode for its own connection, and keeps the server's other modes. Do not
  weaken the server's SQL mode for it.

## What CI tests

The Modern core workflow tests three pairs:

- PHP 8.4 with MariaDB 11.4
- PHP 8.5 with MySQL 8.4
- PHP 8.4 with MariaDB 10.11

All three are tested before every release: the release cut workflow refuses a commit that has not passed all three. For
a change between releases, `scripts/ci-legs.py` decides which run (Jim's decision of 2026-12-31, maintenance task 92):

- PHP 8.5 with MySQL 8.4 alone on a pull request, and on a push to `main`.
- No pair on a merge whose files are exactly those of the merged branch's head.
- All three on a pull request that touches the upgrade, the install, the database layer, Composer's files or CI itself;
  on a push to `main` that changes the version; on a run started by hand; each night `main` has moved since the last
  green night; and whenever the script can't tell.

On each pair: Composer's checks (`validate --strict`, `audit`), PHP lint, both PHPStan gates, the release upgrade check
(the latest release installed, upgraded to the commit under test and compared with a fresh install; while the newest
release tag is a test build, the latest full release too), the PHPUnit suite, and the HTTP tests in ten shards, which
play the game through PHP's built-in web server: the same jobs and the same suite on each, with no test skipped, 12 jobs
a pair. The Baseline integrity workflow checks the historical 1.1.2 source and runs the tooling tests that need no
database.

CI takes the newest patch release of each version, so the exact versions move. At `deee4e6` (Phase 6 task 30, Modern
core run 44723370052) they were PHP 8.4.28 with MariaDB 11.4.13, and PHP 8.5.13 with MySQL 8.4.13. MariaDB 10.11 joined
in maintenance task 10; in its local runs the `mariadb:10.11` image was MariaDB 10.11.20.

These are the three tested pairs. Other pairings of the same versions may work; they are not tested.

## Not supported

- Any other PHP version or database server.
- A 1.1.2 database. Installs are fresh only: Resurrection never migrates or upgrades a 1.1.2 database.
- Weakened SQL modes, a shared database or a database user with rights beyond the game's database.
