"""The release page's links are pinned to the tag at the cut (maintenance task 38, Fix 1).

GitHub renders a release body's relative links against the tag's top folder, so the links in
`docs/RELEASE-NOTES-<version>.md` (relative to `docs/`) led nowhere on the release page. `scripts/release-notes-links.py`
writes the notes with every relative Markdown link pinned to the tag, and `release-cut.yml` publishes that output.
Standard library only, no network; a temporary git repository stands in for the tag.
"""
import os
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'scripts' / 'release-notes-links.py'
WORKFLOW = ROOT / '.github' / 'workflows' / 'release-cut.yml'
REPO = 'owner/name'
BASE = 'https://github.com/owner/name/blob/v9.9.9/'
NOTES = 'docs/RELEASE-NOTES-9.9.9.md'
GIT_ENV = {'GIT_AUTHOR_NAME': 't', 'GIT_AUTHOR_EMAIL': 't@example.invalid', 'GIT_COMMITTER_NAME': 't',
           'GIT_COMMITTER_EMAIL': 't@example.invalid', 'GIT_CONFIG_GLOBAL': os.devnull, 'GIT_CONFIG_SYSTEM': os.devnull}


def pin(notes, cwd, tag='v9.9.9', notes_path=NOTES):
    return subprocess.run([sys.executable, '-I', str(SCRIPT), '--repo', REPO, '--tag', tag, '--notes', notes_path],
                          input=notes.encode(), cwd=cwd, capture_output=True, env={**os.environ, **GIT_ENV})


class ReleaseNotesLinksTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.dir = tempfile.mkdtemp(prefix='notes-links-')
        cls.addClassCleanup(shutil.rmtree, cls.dir, True)
        files = {'README.md': '# r\n', 'docs/a.md': '# a\n', 'docs/history/m/MAINT1-20260101.md': '# m\n',
                 'docs/img/x.png': 'png\n', 'scripts/run.py': 'pass\n', 'docs/space name.md': '# s\n'}
        for name, body in files.items():
            path = Path(cls.dir, name)
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(body)
        for args in (['init', '-q'], ['add', '-A'], ['commit', '-q', '-m', 'x'], ['tag', 'v9.9.9']):
            subprocess.run(['git', *args], cwd=cls.dir, check=True, env={**os.environ, **GIT_ENV})

    def run_ok(self, notes):
        done = pin(notes, self.dir)
        self.assertEqual(0, done.returncode, done.stderr.decode())
        return done.stdout.decode()

    def test_each_kind_of_relative_link_is_pinned_to_the_tag(self):
        cases = {
            '[a](a.md)': '[a](' + BASE + 'docs/a.md)',
            '[a](a.md#top)': '[a](' + BASE + 'docs/a.md#top)',
            '[a](a.md?plain=1)': '[a](' + BASE + 'docs/a.md?plain=1)',
            '[a](a.md?plain=1#L3)': '[a](' + BASE + 'docs/a.md?plain=1#L3)',
            '[a](./a.md)': '[a](' + BASE + 'docs/a.md)',
            '[m](history/m/MAINT1-20260101.md)': '[m](' + BASE + 'docs/history/m/MAINT1-20260101.md)',
            '[r](../README.md)': '[r](' + BASE + 'README.md)',
            '[r](../README.md#install)': '[r](' + BASE + 'README.md#install)',
            '[s](../scripts/run.py)': '[s](' + BASE + 'scripts/run.py)',
            '[t](a.md "A title")': '[t](' + BASE + 'docs/a.md "A title")',
            '[t](a.md \'A title\')': '[t](' + BASE + 'docs/a.md \'A title\')',
            '[t]( a.md )': '[t]( ' + BASE + 'docs/a.md )',
            '[sp](<space name.md>)': '[sp](<' + BASE + 'docs/space%20name.md>)',
            '[p](space%20name.md)': '[p](' + BASE + 'docs/space%20name.md)',
            '![i](img/x.png)': '![i](' + BASE + 'docs/img/x.png)',
            '[![i](img/x.png)](a.md)': '[![i](' + BASE + 'docs/img/x.png)](' + BASE + 'docs/a.md)',
            '[x][ref]\n\n[ref]: a.md\n': '[x][ref]\n\n[ref]: ' + BASE + 'docs/a.md\n',
            '[ref]: ../README.md#install "Title"\n': '[ref]: ' + BASE + 'README.md#install "Title"\n',
            '  [Ref Two]: <a.md>\n': '  [Ref Two]: <' + BASE + 'docs/a.md>\n',
            'see [a](a.md) and [b](a.md#x), then [c](../README.md).\n':
                'see [a](' + BASE + 'docs/a.md) and [b](' + BASE + 'docs/a.md#x), then [c](' + BASE + 'README.md).\n',
        }
        for source, expected in cases.items():
            with self.subTest(source=source):
                self.assertEqual(expected, self.run_ok(source))

    def test_each_kind_of_link_that_is_not_relative_stays_exactly_as_it_is(self):
        text = ('[abs](https://example.org/a.md) [http](http://example.org/x) [anchor](#top) [root](/docs/a.md) '
                '[mail](mailto:a@example.org) [tel](tel:+1) [proto](//example.org/x) [auto](<https://example.org>) '
                '<https://example.org/a.md> [ref]: https://example.org/y\n\n[def]: https://example.org/z "T"\n'
                '[empty]() [only](?x=1) [text only] (a.md)\n[collapsed][] [dangling](a.md\n')
        done = pin(text.replace('[dangling](a.md\n', '[dangling] a.md\n'), self.dir)
        self.assertEqual(0, done.returncode, done.stderr.decode())
        self.assertEqual(text.replace('[dangling](a.md\n', '[dangling] a.md\n'), done.stdout.decode())

    def test_code_is_left_alone(self):
        text = ('Inline `[a](a.md)` and ``[b](a.md) with ` a tick`` stay; [c](a.md) does not.\n'
                '\n```\n[fenced](a.md)\n[ref]: a.md\n```\n\n~~~md\n[tilde](a.md)\n~~~\n\n'
                '````\n```\n[nested](a.md)\n```\n[still](a.md)\n````\n\n'
                '`one\ncode span` [d](a.md)\n\n`unclosed [e](a.md)\n')
        expected = text.replace('[c](a.md)', '[c](' + BASE + 'docs/a.md)').replace('[d](a.md)', '[d](' + BASE + 'docs/a.md)') \
            .replace('`unclosed [e](a.md)', '`unclosed [e](' + BASE + 'docs/a.md)')
        self.assertEqual(expected, self.run_ok(text))

    def test_the_output_differs_from_the_input_only_in_the_rewritten_targets(self):
        text = ('# Title\r\n\r\nSome   text\twith [a](a.md#x) and an <b>html</b> tag, a [bad ref][x], trailing spaces  \r\n'
                '- list [r](../README.md)\r\n> quote [s](../scripts/run.py)\r\n\r\n```py\r\n[f](a.md)\r\n```\r\n'
                'ünïcode [é](a.md) \u2028 end without a newline')
        out = self.run_ok(text)
        self.assertNotEqual(text, out)
        self.assertEqual(text, out.replace(BASE + 'docs/', '').replace(BASE, '../'))
        # With nothing to pin the output is the input, byte for byte.
        plain = 'No links here.\r\n\r\n[a](https://example.org)\n\n\n  indented\n'
        self.assertEqual(plain.encode(), pin(plain, self.dir).stdout)

    def test_a_missing_path_is_refused_with_exit_1_and_named(self):
        for target, named in (('nothere.md', 'docs/nothere.md'), ('../nothere.md', 'nothere.md'),
                              ('img/gone.png#x', 'docs/img/gone.png')):
            with self.subTest(target=target):
                done = pin('[ok](a.md) [bad](' + target + ')\n', self.dir)
                self.assertEqual(1, done.returncode)
                self.assertEqual(b'', done.stdout)
                self.assertIn(named, done.stderr.decode())

    def test_a_missing_reference_definition_is_refused_too(self):
        done = pin('[x]: nothere.md\n', self.dir)
        self.assertEqual((1, b''), (done.returncode, done.stdout))
        self.assertIn('docs/nothere.md', done.stderr.decode())

    def test_a_path_outside_the_repository_is_refused_with_exit_1_and_named(self):
        for target in ('../../outside.md', '../../../etc/passwd', 'history/../../../x.md'):
            with self.subTest(target=target):
                done = pin('[x](' + target + ')\n', self.dir)
                self.assertEqual(1, done.returncode)
                self.assertEqual(b'', done.stdout)
                self.assertIn('leaves the repository', done.stderr.decode())
                self.assertIn(target, done.stderr.decode())

    def test_a_path_that_exists_only_after_the_tag_is_missing_at_the_tag(self):
        Path(self.dir, 'docs', 'later.md').write_text('later\n')
        self.addCleanup(Path(self.dir, 'docs', 'later.md').unlink)
        done = pin('[x](later.md)\n', self.dir)
        self.assertEqual(1, done.returncode)
        self.assertIn('docs/later.md', done.stderr.decode())

    def test_the_real_1_1_0_notes_at_head_are_pinned_with_no_missing_path(self):
        notes = (ROOT / 'docs' / 'RELEASE-NOTES-1.1.0.md').read_text(encoding='utf-8')
        done = pin(notes, ROOT, tag='HEAD', notes_path='docs/RELEASE-NOTES-1.1.0.md')
        self.assertEqual(0, done.returncode, done.stderr.decode())
        out = done.stdout.decode()
        prefix = 'https://github.com/owner/name/blob/HEAD/'
        self.assertGreater(out.count(prefix), 40)
        self.assertEqual(notes, out.replace(prefix + 'docs/', '').replace(prefix, '../'))
        self.assertNotRegex(out, r'\]\((?!https?://|#|mailto:)')
        # The notes file itself keeps its relative links.
        self.assertRegex(notes, r'\]\(CHANGES-FROM-1\.1\.2\.md#')

    def test_the_script_is_standard_library_and_offline(self):
        source = SCRIPT.read_text(encoding='utf-8')
        imports = set(re.findall(r'^(?:import|from) (\w+)', source, re.M))
        self.assertLessEqual(imports, {'argparse', 'posixpath', 're', 'subprocess', 'sys', 'urllib'})
        self.assertNotIn('urllib.request', source)

    def test_the_workflow_pins_the_links_between_git_show_and_gh_release_create(self):
        text = WORKFLOW.read_text(encoding='utf-8')
        step = text[text.index('- name: Publish the release'):text.index('- name: Check the release and download the zip back')]
        show = step.index('git show "$TAG:docs/RELEASE-NOTES-$VERSION.md"')
        pinned = step.index('python3 scripts/release-notes-links.py --repo "$GITHUB_REPOSITORY" --tag "$TAG" '
                            '--notes "docs/RELEASE-NOTES-$VERSION.md"')
        create = step.index('gh release create')
        self.assertTrue(show < pinned < create)
        self.assertIn('set -euo pipefail', step[:show])
        # Its input is what git show wrote, its output is what gh release create publishes, and nothing else is.
        line = step[pinned:step.index('\n', pinned)]
        self.assertIn('< "$RUNNER_TEMP/notes.md" > "$RUNNER_TEMP/notes-pinned.md"', line)
        self.assertEqual(1, step.count('--notes-file'))
        self.assertIn('--notes-file "$RUNNER_TEMP/notes-pinned.md"', step)
        self.assertNotIn('--notes-file "$RUNNER_TEMP/notes.md"', step)


if __name__ == '__main__':
    unittest.main()
