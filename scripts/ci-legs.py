#!/usr/bin/env python3
"""The Modern core legs: the one place that names them and decides which of them run (maintenance task 92, Jim's
decision of 2026-12-31). No decision stands in a workflow's own lines.

    python3 scripts/ci-legs.py plan

Reads the event's name, the commits to compare and the last green night's commit from the environment, compares them
itself with Git (three dots for a pull request, two for a push, --no-renames so that a moved file counts under both
names), and writes legs=<JSON list> to the file GITHUB_OUTPUT names. The log says what it chose and why. Whatever it
cannot work out (a missing value, an all-zero commit, a Git error, an unknown event) gives all three, never none.

    EVENT               pull_request, push, schedule or workflow_dispatch
    PR_BASE, PR_HEAD    a pull request's base and head commits
    PUSH_BEFORE         main's commit before a push
    COMMIT              the commit a push or a night runs on
    LAST_GREEN_NIGHT    the commit of the last night's run that succeeded

    python3 scripts/ci-legs.py accepted

Reads the check runs of one commit, as GitHub's API gives them (every page), on standard input. Fails unless each of
the three legs' "result" and Baseline's "provenance" are there and the newest of each is a success. A leg that did not
run is missing, not passed.

Standard library only; no network.
"""
import argparse
import json
import os
import re
import subprocess
import sys

# The supported pairs, in the order CI has run them since maintenance task 10. php stands before database: the order
# of these keys is the order of the values in a check's name, "engineering (8.5, mysql:8.4) / result".
LEGS = [
    {'php': '8.4', 'database': 'mariadb:11.4'},
    {'php': '8.5', 'database': 'mysql:8.4'},
    {'php': '8.4', 'database': 'mariadb:10.11'},
]
# The one leg of a pull request and of a push: the leg with MySQL was red in every real failure since there have been
# three, and the sessions run PHP 8.4 with MariaDB 10.11 before each push.
ONE_LEG = [LEGS[1]]

VERSION_FILE = 'src/Version.php'

# A pull request that touches one of these runs all three. A name ending in "/" is a folder, every file under it.
ALL_THREE_FILES = [
    VERSION_FILE,
    # The upgrade.
    'upgrades/', 'src/Upgrade/', 'lib/upgrade.php', 'scripts/upgrade.php', 'scripts/release-upgrade-check.py',
    # The install and the web setup page.
    'setup.php', 'installer.php', 'lib/installer/', 'lib/setup/', 'scripts/install.php', 'src/Installation/',
    # The database layer.
    'lib/dbwrapper.php', 'lib/dbwrapper_pdo.php', 'lib/database_config.php', 'lib/db_optimize.php',
    'lib/tabledescriptor.php',
    # Tables built outside those: every table's definition, and the three modules that make their own.
    'lib/all_tables.php', 'modules/criersboard.php', 'modules/dag/install.php', 'modules/drinks/install.php',
    # Composer's files, and CI itself.
    'composer.json', 'composer.lock', '.github/', 'scripts/ci-legs.py', 'scripts/tooling-shards.py',
]

# The checks a commit needs before it is released: each leg's "result" (the job id "engineering" in modern-core.yml,
# "result" in modern-core-leg.yml) and Baseline integrity's one job.
REQUIRED_CHECKS = [f'engineering ({leg["php"]}, {leg["database"]}) / result' for leg in LEGS] + ['provenance']


class CannotTell(Exception):
    """A value or a Git answer is missing, so the choice is all three legs."""


def needs_all_three(path):
    return any(path.startswith(item) if item.endswith('/') else path == item for item in ALL_THREE_FILES)


def commit(environ, name):
    value = environ.get(name, '')
    if not re.fullmatch(r'[0-9a-f]{40}', value):
        raise CannotTell(f'{name} is not a commit: "{value}"')
    if value == '0' * 40:
        raise CannotTell(f'{name} is all zeros')
    return value


def git(*arguments):
    done = subprocess.run(['git', *arguments], capture_output=True)
    if done.returncode != 0:
        raise CannotTell(f'git {arguments[0]} failed: ' + done.stderr.decode('utf-8', 'replace').strip())
    return done.stdout.decode('utf-8', 'surrogateescape')


def changed(comparison):
    """The files a comparison changes, a moved file under both of its names."""
    return [path for path in git('diff', '--name-only', '--no-renames', '-z', comparison, '--').split('\0') if path]


def decide(environ):
    """The legs to run and the reason, as the table of the rule has them (docs/ARCHITECTURE.md; CLAUDE.md, CI)."""
    event = environ.get('EVENT', '')
    if event == 'workflow_dispatch':
        return LEGS, 'run by hand'
    if event == 'pull_request':
        files = changed(f'{commit(environ, "PR_BASE")}...{commit(environ, "PR_HEAD")}')
        first = next((path for path in files if needs_all_three(path)), None)
        if first is not None:
            return LEGS, f'a pull request that touches {first}, one of the files that need all three'
        return ONE_LEG, f'a pull request; none of its {len(files)} changed files needs all three'
    if event == 'push':
        before, after = commit(environ, 'PUSH_BEFORE'), commit(environ, 'COMMIT')
        if VERSION_FILE in changed(f'{before}..{after}'):
            return LEGS, f'a push to main that changed {VERSION_FILE}'
        parents = git('rev-list', '--parents', '-n', '1', after).split()[1:]
        # The merge of one branch onto main as it was before the push, and nothing of main's own in the result.
        if len(parents) == 2 and parents[0] == before \
                and git('rev-parse', f'{after}^{{tree}}') == git('rev-parse', f'{parents[1]}^{{tree}}'):
            return [], f'a merge whose files are exactly those of the merged branch\'s head, {parents[1]}'
        return ONE_LEG, 'a push to main whose files are not exactly those of a merged branch\'s head'
    if event == 'schedule':
        head = git('rev-parse', '--verify', f'{commit(environ, "COMMIT")}^{{commit}}').strip()
        green = commit(environ, 'LAST_GREEN_NIGHT')
        if head == green:
            return [], f'main has not moved since the last green night, {green}'
        return LEGS, f'main has moved since the last green night, {green}'
    raise CannotTell(f'unknown event: "{event}"')


def plan(environ):
    try:
        legs, why = decide(environ)
    except Exception as error:  # Whatever goes wrong, the answer is all three.
        legs, why = LEGS, f'cannot work out what to run ({error})'
    print(f'{environ.get("EVENT", "") or "(no event)"}: {why}.')
    chosen = ', '.join(f'PHP {leg["php"]} with {leg["database"]}' for leg in legs) or 'none'
    print(f'Legs: {chosen}.')
    with open(environ['GITHUB_OUTPUT'], 'a', encoding='utf-8') as output:
        output.write(f'legs={json.dumps(legs)}\n')
    return 0


def check_runs(text):
    """Every check run in GitHub's answer: one page, pages one after another (gh api --paginate) or a list of them."""
    decoder, pages, index = json.JSONDecoder(), [], 0
    while text[index:].strip():
        index += len(text[index:]) - len(text[index:].lstrip())
        document, index = decoder.raw_decode(text, index)
        pages += document if isinstance(document, list) else [document]
    if not pages:
        raise ValueError('no check runs were given')
    runs = {run['id']: run for page in pages for run in page['check_runs']}
    total = max(page['total_count'] for page in pages)
    if len(runs) < total:
        raise ValueError(f'only {len(runs)} of the commit\'s {total} check runs were given: every page is needed')
    return list(runs.values())


def accepted(text):
    try:
        runs = check_runs(text)
    except (ValueError, KeyError, TypeError) as error:
        print(f'Not accepted: {error}.')
        return 1
    failed = 0
    for name in REQUIRED_CHECKS:
        found = [run for run in runs if run.get('name') == name]
        if not found:
            print(f'MISSING  {name}')
            failed += 1
            continue
        newest = max(found, key=lambda run: run['id'])
        if newest.get('status') == 'completed' and newest.get('conclusion') == 'success':
            print(f'green    {name}')
        else:
            print(f'RED      {name}: {newest.get("conclusion") or newest.get("status")} {newest.get("html_url", "")}'.rstrip())
            failed += 1
    if failed:
        print(f'Not accepted: {failed} of the {len(REQUIRED_CHECKS)} checks a release needs are missing or red.')
        return 1
    print(f'Accepted: all {len(REQUIRED_CHECKS)} checks a release needs are green.')
    return 0


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('command', choices=['plan', 'accepted'])
    if parser.parse_args().command == 'plan':
        return plan(os.environ)
    return accepted(sys.stdin.read())


if __name__ == '__main__':
    sys.exit(main())
