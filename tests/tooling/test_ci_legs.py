"""Which Modern core legs run, and whether a commit may be released (maintenance task 92, Jim's decision of 2026-12-31).

scripts/ci-legs.py is the one place that names the three legs and decides which run. Each line of the rule is held on a
small Git repository the test makes; the release check is held on check runs as GitHub's API gives them; the two
workflows that call the script are read. Standard library only, no network.
"""
import importlib.util
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'scripts' / 'ci-legs.py'
WORKFLOWS = ROOT / '.github' / 'workflows'
SPEC = importlib.util.spec_from_file_location('ci_legs', SCRIPT)
ci_legs = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(ci_legs)

GIT_ENV = {'GIT_AUTHOR_NAME': 't', 'GIT_AUTHOR_EMAIL': 't@example.invalid', 'GIT_COMMITTER_NAME': 't',
           'GIT_COMMITTER_EMAIL': 't@example.invalid', 'GIT_CONFIG_GLOBAL': os.devnull, 'GIT_CONFIG_SYSTEM': os.devnull}
# The rule as the brief has it, written out here and not read from the script.
THREE = [{'php': '8.4', 'database': 'mariadb:11.4'}, {'php': '8.5', 'database': 'mysql:8.4'},
         {'php': '8.4', 'database': 'mariadb:10.11'}]
ONE = [{'php': '8.5', 'database': 'mysql:8.4'}]
LISTED = [
    'src/Version.php', 'upgrades/', 'src/Upgrade/', 'lib/upgrade.php', 'scripts/upgrade.php', 'scripts/release-upgrade-check.py',
    'setup.php', 'installer.php', 'lib/installer/', 'lib/setup/', 'scripts/install.php', 'src/Installation/',
    'lib/dbwrapper.php', 'lib/dbwrapper_pdo.php', 'lib/database_config.php', 'lib/db_optimize.php', 'lib/tabledescriptor.php',
    'lib/all_tables.php', 'modules/criersboard.php', 'modules/dag/install.php', 'modules/drinks/install.php',
    'composer.json', 'composer.lock', '.github/', 'scripts/ci-legs.py', 'scripts/tooling-shards.py',
]
REQUIRED = ['engineering (8.4, mariadb:11.4) / result', 'engineering (8.5, mysql:8.4) / result',
            'engineering (8.4, mariadb:10.11) / result', 'provenance']
ZEROS = '0' * 40


class Repository:
    """A small repository: main with a few of the listed files and a few others."""

    def __init__(self, test):
        self.path = Path(tempfile.mkdtemp(prefix='ci-legs-'))
        test.addCleanup(shutil.rmtree, self.path, True)
        self.git('init', '-q', '-b', 'main')
        self.start = self.commit({'README.md': 'r\n', 'docs/a.md': 'a\n' * 20, 'src/Version.php': 'one\n',
                                  'lib/upgrade.php': 'u\n', 'upgrades/0001.php': 'step\n' * 20})

    def git(self, *arguments):
        done = subprocess.run(['git', *arguments], cwd=self.path, capture_output=True, text=True, env={**os.environ, **GIT_ENV})
        if done.returncode != 0:
            raise AssertionError(f'git {arguments}: {done.stdout}{done.stderr}')
        return done.stdout.strip()

    def commit(self, files):
        for name, body in files.items():
            path = self.path / name
            if body is None:
                path.unlink()
            else:
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_text(body)
        self.git('add', '-A')
        self.git('commit', '-q', '--allow-empty', '-m', 'x')
        return self.git('rev-parse', 'HEAD')

    def branch(self, name, files, at='main'):
        """A branch of one commit; main stays checked out. Returns its head."""
        self.git('checkout', '-q', '-b', name, at)
        head = self.commit(files)
        self.git('checkout', '-q', 'main')
        return head

    def merge(self, name):
        """GitHub's merge button: a merge commit on main, main first."""
        self.git('merge', '-q', '--no-ff', '-m', 'merge', name)
        return self.git('rev-parse', 'HEAD')


class PlanTests(unittest.TestCase):
    def plan(self, repository, **values):
        """Runs `ci-legs.py plan` as the workflow does; returns the legs it wrote and what the log said."""
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory, 'output')
            env = {'PATH': os.environ['PATH'], 'GITHUB_OUTPUT': str(output), **GIT_ENV, **values}
            path = repository.path if isinstance(repository, Repository) else repository
            done = subprocess.run([sys.executable, '-I', str(SCRIPT), 'plan'], cwd=path, env=env, capture_output=True, text=True)
            self.assertEqual((0, ''), (done.returncode, done.stderr), done.stdout)
            lines = output.read_text().splitlines()
        self.assertEqual(1, len(lines), lines)
        self.assertTrue(lines[0].startswith('legs='), lines[0])
        return json.loads(lines[0][len('legs='):]), done.stdout

    def pull_request(self, repository, base, head):
        return self.plan(repository, EVENT='pull_request', PR_BASE=base, PR_HEAD=head)

    def push(self, repository, before, after):
        return self.plan(repository, EVENT='push', PUSH_BEFORE=before, COMMIT=after)

    def test_a_pull_request_runs_php_8_5_with_mysql(self):
        repository = Repository(self)
        head = repository.branch('work', {'docs/a.md': 'changed\n', 'lib/output.php': 'o\n'})
        # main moved on after the branch left it, in a listed file: three dots, so it is not the pull request's.
        base = repository.commit({'lib/upgrade.php': 'moved on\n'})
        legs, log = self.pull_request(repository, base, head)
        self.assertEqual(ONE, legs)
        self.assertIn('pull_request: a pull request; none of its 2 changed files needs all three.', log)
        self.assertIn('Legs: PHP 8.5 with mysql:8.4.', log)

    def test_a_pull_request_that_touches_a_listed_file_runs_all_three(self):
        self.assertEqual(LISTED, ci_legs.ALL_THREE_FILES)
        repository = Repository(self)
        for number, item in enumerate(LISTED):
            path = item + 'deeper/file.php' if item.endswith('/') else item
            with self.subTest(path=path):
                head = repository.branch(f'work{number}', {path: f'changed {number}\n'})
                legs, log = self.pull_request(repository, repository.start, head)
                self.assertEqual(THREE, legs)
                self.assertIn(f'a pull request that touches {path}, one of the files that need all three.', log)
        # Names that only look like listed ones.
        near = {name: 'x\n' for name in ['lib/upgrade.php.orig', 'lib/installer.php', 'docs/upgrades/notes.md', 'modules/dag.php',
                                         'modules/drinks.php', 'src/Installation.php', 'tests/composer.json', 'scripts/ci-legs.txt']}
        self.assertEqual(ONE, self.pull_request(repository, repository.start, repository.branch('near', near))[0])
        # The log names the first file that made it all three, in Git's order.
        both = repository.branch('both', {'upgrades/0002.php': 'x\n', 'composer.lock': 'x\n', 'README.md': 'x\n'})
        self.assertIn('touches composer.lock,', self.pull_request(repository, repository.start, both)[1])

    def test_a_moved_file_counts_under_both_of_its_names(self):
        repository = Repository(self)
        body = (repository.path / 'upgrades/0001.php').read_text()
        away = repository.branch('away', {'upgrades/0001.php': None, 'docs/moved.php': body})
        legs, log = self.pull_request(repository, repository.start, away)
        self.assertEqual(THREE, legs)
        self.assertIn('touches upgrades/0001.php,', log)
        into = repository.branch('into', {'docs/a.md': None, 'lib/setup/a.md': 'a\n' * 20})
        legs, log = self.pull_request(repository, repository.start, into)
        self.assertEqual(THREE, legs)
        self.assertIn('touches lib/setup/a.md,', log)

    def test_a_push_that_changes_the_version_runs_all_three(self):
        repository = Repository(self)
        # The version commit's merge: its files are the branch head's, and still all three.
        repository.branch('version', {'src/Version.php': 'two\n'})
        merge = repository.merge('version')
        legs, log = self.push(repository, repository.start, merge)
        self.assertEqual(THREE, legs)
        self.assertIn('push: a push to main that changed src/Version.php.', log)
        # And without a merge.
        direct = repository.commit({'src/Version.php': 'three\n'})
        self.assertEqual(THREE, self.push(repository, merge, direct)[0])
        # Anywhere in the push, not only in its last commit.
        after = repository.commit({'README.md': 'later\n'})
        self.assertEqual(THREE, self.push(repository, merge, after)[0])

    def test_a_merge_with_exactly_the_branch_heads_files_runs_nothing(self):
        repository = Repository(self)
        head = repository.branch('work', {'lib/output.php': 'o\n', 'lib/upgrade.php': 'listed, and tested on the pull request\n'})
        legs, log = self.push(repository, repository.start, repository.merge('work'))
        self.assertEqual([], legs)
        self.assertIn(f'a merge whose files are exactly those of the merged branch\'s head, {head}.', log)
        self.assertIn('Legs: none.', log)

    def test_any_other_push_runs_php_8_5_with_mysql(self):
        repository = Repository(self)
        pushed = repository.commit({'README.md': 'a commit pushed as it is\n'})
        legs, log = self.push(repository, repository.start, pushed)
        self.assertEqual(ONE, legs)
        self.assertIn('a push to main whose files are not exactly those of a merged branch\'s head.', log)
        # main moved on after the branch left it: the merge's files are not the branch head's.
        repository.branch('behind', {'docs/a.md': 'branch\n'})
        before = repository.commit({'lib/upgrade.php': 'main moved on\n'})
        self.assertEqual(ONE, self.push(repository, before, repository.merge('behind'))[0])
        # The files are the branch head's, but the push brought main more than that one merge.
        before = repository.git('rev-parse', 'HEAD')
        repository.branch('caught-up', {'docs/b.md': 'b\n'})
        middle = repository.commit({'docs/c.md': 'c\n'})
        repository.git('checkout', '-q', 'caught-up')
        repository.git('merge', '-q', '-m', 'catch up', middle)
        repository.git('checkout', '-q', 'main')
        after = repository.merge('caught-up')
        self.assertEqual(repository.git('rev-parse', 'caught-up^{tree}'), repository.git('rev-parse', f'{after}^{{tree}}'))
        self.assertEqual(ONE, self.push(repository, before, after)[0])
        self.assertEqual([], self.push(repository, middle, after)[0])
        # A branch pushed straight on (no merge commit).
        forward = repository.branch('forward', {'docs/d.md': 'd\n'})
        repository.git('merge', '-q', '--ff-only', 'forward')
        self.assertEqual(ONE, self.push(repository, after, forward)[0])

    def test_the_night_runs_all_three_only_when_main_has_moved(self):
        repository = Repository(self)
        head = repository.commit({'README.md': 'today\n'})
        legs, log = self.plan(repository, EVENT='schedule', COMMIT=head, LAST_GREEN_NIGHT=repository.start)
        self.assertEqual(THREE, legs)
        self.assertIn(f'schedule: main has moved since the last green night, {repository.start}.', log)
        legs, log = self.plan(repository, EVENT='schedule', COMMIT=head, LAST_GREEN_NIGHT=head)
        self.assertEqual([], legs)
        self.assertIn(f'main has not moved since the last green night, {head}.', log)
        # A last green night that is no longer in the history is still a commit main is not on.
        self.assertEqual(THREE, self.plan(repository, EVENT='schedule', COMMIT=head, LAST_GREEN_NIGHT='a' * 40)[0])

    def test_a_run_by_hand_runs_all_three(self):
        legs, log = self.plan(Repository(self), EVENT='workflow_dispatch')
        self.assertEqual(THREE, legs)
        self.assertIn('workflow_dispatch: run by hand.', log)

    def test_whatever_it_cannot_work_out_runs_all_three(self):
        repository = Repository(self)
        head = repository.branch('work', {'docs/a.md': 'changed\n'})
        merged = repository.merge('work')
        good = {'pull_request': {'PR_BASE': repository.start, 'PR_HEAD': head},
                'push': {'PUSH_BEFORE': repository.start, 'COMMIT': merged},
                'schedule': {'COMMIT': merged, 'LAST_GREEN_NIGHT': merged}}
        # Each good case runs less than all three, so each broken one below would be seen.
        for event, values in good.items():
            with self.subTest(event=event):
                self.assertNotEqual(THREE, self.plan(repository, EVENT=event, **values)[0])
        cases = []
        for event, values in good.items():
            for name in values:
                without = {key: value for key, value in values.items() if key != name}
                cases.append((f'{event} without {name}', repository, {'EVENT': event, **without}))
                for bad in ['', ZEROS, 'main', '--output=x', values[name][:12]]:
                    cases.append((f'{event} {name}={bad!r}', repository, {'EVENT': event, **values, name: bad}))
                if not (event == 'schedule' and name == 'LAST_GREEN_NIGHT'):
                    cases.append((f'{event} {name} unknown to Git', repository, {'EVENT': event, **values, name: 'f' * 40}))
        # A branch with no commit in common with the base: a three-dot comparison has no start.
        repository.git('checkout', '-q', '--orphan', 'alone')
        alone = repository.commit({'docs/alone.md': 'x\n'})
        repository.git('checkout', '-q', 'main')
        cases.append(('no merge base', repository, {'EVENT': 'pull_request', 'PR_BASE': repository.start, 'PR_HEAD': alone}))
        empty = Path(tempfile.mkdtemp(prefix='ci-legs-none-'))
        self.addCleanup(shutil.rmtree, empty, True)
        cases.append(('not a repository', empty, {'EVENT': 'push', **good['push'], 'GIT_CEILING_DIRECTORIES': str(empty.parent)}))
        cases.append(('an unknown event', repository, {'EVENT': 'repository_dispatch', **good['push']}))
        cases.append(('no event', repository, dict(good['push'])))
        for label, where, values in cases:
            with self.subTest(case=label):
                legs, log = self.plan(where, **values)
                self.assertEqual(THREE, legs)
                self.assertIn('cannot work out what to run', log)


class AcceptedTests(unittest.TestCase):
    def run_of(self, identifier, name, conclusion='success', status='completed'):
        return {'id': identifier, 'name': name, 'status': status, 'conclusion': conclusion,
                'html_url': f'https://example.invalid/runs/{identifier}'}

    def green(self):
        return [self.run_of(100 + number, name) for number, name in enumerate(REQUIRED)]

    def page(self, runs, total=None):
        return json.dumps({'total_count': len(runs) if total is None else total, 'check_runs': runs})

    def accepted(self, text):
        done = subprocess.run([sys.executable, '-I', str(SCRIPT), 'accepted'], input=text, capture_output=True, text=True,
                              env={'PATH': os.environ['PATH']})
        self.assertEqual('', done.stderr, done.stdout)
        return done.returncode, done.stdout

    def test_all_green_is_accepted(self):
        self.assertEqual(REQUIRED, ci_legs.REQUIRED_CHECKS)
        others = [self.run_of(1, 'engineering (8.5, mysql:8.4) / http (1)', 'failure'), self.run_of(2, 'cut', None, 'in_progress'),
                  self.run_of(3, 'legs')]
        code, out = self.accepted(self.page(self.green() + others))
        self.assertEqual(0, code, out)
        self.assertIn('Accepted: all 4 checks a release needs are green.', out)
        for name in REQUIRED:
            self.assertIn(f'green    {name}\n', out)

    def test_a_leg_that_is_missing_is_not_passed(self):
        for name in REQUIRED:
            with self.subTest(name=name):
                code, out = self.accepted(self.page([run for run in self.green() if run['name'] != name]))
                self.assertEqual(1, code, out)
                self.assertIn(f'MISSING  {name}\n', out)
                self.assertIn('Not accepted: 1 of the 4 checks', out)
        # A commit that ran one leg, and one whose legs were all skipped.
        code, out = self.accepted(self.page([run for run in self.green() if 'mariadb' not in run['name']]))
        self.assertEqual((1, 2), (code, out.count('MISSING')), out)
        code, out = self.accepted(self.page([self.run_of(1, 'engineering', 'skipped'), self.run_of(2, 'provenance')]))
        self.assertEqual((1, 3), (code, out.count('MISSING')), out)

    def test_a_check_that_is_not_a_success_is_not_passed(self):
        for name in REQUIRED:
            for conclusion, status in [('failure', 'completed'), ('cancelled', 'completed'), ('skipped', 'completed'),
                                       ('timed_out', 'completed'), ('neutral', 'completed'), (None, 'in_progress'), (None, 'queued')]:
                with self.subTest(name=name, conclusion=conclusion, status=status):
                    runs = [self.run_of(run['id'], name, conclusion, status) if run['name'] == name else run for run in self.green()]
                    code, out = self.accepted(self.page(runs))
                    self.assertEqual(1, code, out)
                    self.assertIn(f'RED      {name}: {conclusion or status} https://example.invalid/runs/', out)

    def test_the_newest_run_of_each_check_is_the_one_that_counts(self):
        name = REQUIRED[1]
        # GitHub lists the newest first; the order in the answer decides nothing.
        red_after_green = [self.run_of(900, name, 'failure')] + self.green()
        green_after_red = [self.run_of(900, name)] + [self.run_of(101, name, 'failure') if run['name'] == name else run
                                                      for run in self.green()]
        for runs, expected in [(red_after_green, 1), (red_after_green[::-1], 1), (green_after_red, 0), (green_after_red[::-1], 0)]:
            with self.subTest(expected=expected, first=runs[0]['id']):
                code, out = self.accepted(self.page(runs))
                self.assertEqual(expected, code, out)

    def test_every_page_is_read(self):
        runs = self.green()
        first, second = self.page(runs[:2], 4), self.page(runs[2:], 4)
        # As gh api --paginate prints the pages, one after another; on lines of their own; and as one list (--slurp).
        for text in [first + second, first + '\n' + second + '\n', '[' + first + ',' + second + ']']:
            with self.subTest(text=text[:20]):
                code, out = self.accepted(text)
                self.assertEqual(0, code, out)
        # The first page alone, even one that holds everything it needs, is not the commit's check runs.
        for text in [first, self.page(runs, 5)]:
            with self.subTest(text=text[:20]):
                code, out = self.accepted(text)
                self.assertEqual(1, code, out)
                self.assertIn('check runs were given: every page is needed.', out)

    def test_an_answer_that_is_not_check_runs_is_not_accepted(self):
        for text in ['', '\n', 'Not Found', '{"message": "Not Found", "status": "404"}', '[]', '[1]', self.page([])]:
            with self.subTest(text=text):
                code, out = self.accepted(text)
                self.assertEqual(1, code, out)
                self.assertIn('Not accepted', out)


class TreeAndWorkflowTests(unittest.TestCase):
    def test_every_path_of_the_list_is_in_the_tree(self):
        # So that a file that moves cannot fall out of the list unseen.
        listed = subprocess.run(['git', 'ls-files', '-z', '-co', '--exclude-standard'], cwd=ROOT, check=True,
                                capture_output=True).stdout.decode().split('\0')
        for item in ci_legs.ALL_THREE_FILES:
            with self.subTest(item=item):
                found = [path for path in listed if path and (path.startswith(item) if item.endswith('/') else path == item)]
                self.assertTrue(found and all((ROOT / path).is_file() for path in found), item)

    def jobs(self, name):
        text = (WORKFLOWS / name).read_text()
        return dict(re.findall(r'(?ms)^  ([a-z]+):\n(.*?)(?=^  [a-z]+:\n|^  #|\Z)', text[text.index('\njobs:\n'):]))

    def test_the_legs_job_gives_the_script_what_it_reads(self):
        text = (WORKFLOWS / 'modern-core.yml').read_text()
        self.assertIn("\n  schedule:\n    - cron: '20 3 * * *'\n      timezone: 'America/Indiana/Indianapolis'\n", text)
        self.assertIn('\n  workflow_dispatch:\n', text)
        legs = self.jobs('modern-core.yml')['legs']
        self.assertIn('\n    permissions:\n      contents: read\n      actions: read\n', legs)
        self.assertEqual(1, text.count('actions: read'))
        self.assertIn('\npermissions:\n  contents: read\n', text)
        self.assertIn('fetch-depth: 0\n', legs)
        # GitHub is asked for the last green night at night only.
        night = legs[legs.index('- id: night'):legs.index('- id: plan')]
        self.assertIn("\n        if: github.event_name == 'schedule'\n", night)
        self.assertEqual(1, text.count('gh api'))
        self.assertIn('actions/workflows/modern-core.yml/runs?event=schedule&branch=main&status=success&per_page=1', night)
        # Every value the script reads is handed to it, and it is the script that decides.
        plan = legs[legs.index('- id: plan'):]
        read = set(re.findall(r"""(?:environ\.get\(|commit\(environ, )['"]([A-Z_]+)['"]""", SCRIPT.read_text()))
        self.assertEqual({'EVENT', 'PR_BASE', 'PR_HEAD', 'PUSH_BEFORE', 'COMMIT', 'LAST_GREEN_NIGHT'},
                         read)
        self.assertEqual(['EVENT', 'PR_BASE', 'PR_HEAD', 'PUSH_BEFORE', 'COMMIT', 'LAST_GREEN_NIGHT'],
                         re.findall(r'(?m)^          ([A-Z_]+): \$\{\{ [a-z_.]+ \}\}$', plan))
        self.assertIn('\n        run: python3 scripts/ci-legs.py plan\n', plan)

    def test_the_release_cut_checks_the_commit_before_anything_is_written(self):
        cut = (WORKFLOWS / 'release-cut.yml').read_text()
        self.assertIn('\n    permissions:\n      contents: write\n      checks: read\n', cut)
        preflight = cut[cut.index('- name: Preflight'):cut.index('- name: Take the tag message')]
        asked = 'gh api --paginate "repos/$GH_REPO/commits/$COMMIT/check-runs?per_page=100" > "$RUNNER_TEMP/check-runs.json"'
        checked = 'python3 scripts/ci-legs.py accepted < "$RUNNER_TEMP/check-runs.json"'
        self.assertIn(f'\n          {asked}\n          {checked}\n', preflight)
        self.assertIn('set -euo pipefail', preflight)
        for writes in ['git tag -a', 'git push', 'gh release create']:
            self.assertLess(cut.index(checked), cut.index(writes), writes)


if __name__ == '__main__':
    unittest.main()
