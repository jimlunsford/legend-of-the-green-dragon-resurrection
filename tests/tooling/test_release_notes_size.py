"""The living 1.1.0 release notes stay short enough to read (maintenance task 20, Jim's brief, DO 6 and TESTS 7).

By maintenance task 19 `docs/RELEASE-NOTES-1.1.0.md` had grown to 50,435 bytes, each task told in full. Task 20 made
room: each task keeps a short summary that links to its full record in `docs/CHANGES-FROM-1.1.2.md` and to the task's
own evidence doc, and nothing a reader needs is dropped. Read without PHP, a database or the network.

Maintenance task 30 moved the records into docs/history/, which added 480 bytes of link paths to the notes and no text a
reader sees, so the limit is 41,000 (Jim, 2026-12-20).
"""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
NOTES = ROOT / 'docs' / 'RELEASE-NOTES-1.1.0.md'
LIMIT = 41_000
# What a reader of the notes needs, each a section of its own.
SECTIONS = ['## What changed since 1.0.0', '## Upgrading', '## After upgrading, check', '## Before 1.1.0',
            '## Known issues', '## Licenses and credits', '## Status']
# The upgrade steps 1.1.0 ships (`git ls-tree v1.1.0 upgrades/`).
STEPS_1_1_0 = ('0001-account-mail', '0002-signin-limits', '0003-utf8-seed-text', '0004-anonymous-form-secret',
               '0005-abuse-limits', '0006-plain-login-banner', '0007-update-check', '0008-game-settings-cleanup',
               '0009-instantexp-stored-as-shown', '0010-mail-from-name')


def slug(text):
    """GitHub's anchor for a heading (tests/tooling/test_doc_links.py)."""
    return re.sub(r'[^\w\- ]', '', text.lower()).replace(' ', '-')


class ReleaseNotesSizeTests(unittest.TestCase):
    def test_the_living_notes_are_under_forty_one_thousand_bytes(self):
        size = len(NOTES.read_bytes())
        self.assertLess(size, LIMIT, f'docs/RELEASE-NOTES-1.1.0.md is {size:,} bytes')

    def test_nothing_a_reader_needs_is_dropped(self):
        text = NOTES.read_text(encoding='utf-8')
        lines = text.splitlines()
        for heading in SECTIONS:
            with self.subTest(heading):
                self.assertIn(heading, lines)
        # Every upgrade path, with its steps by name.
        upgrading = text[text.index('## Upgrading'):text.index('## After upgrading, check')]
        for source in ['1.1.0-rc.3', '1.1.0-rc.2', '1.1.0-rc.1', '1.0.0', '1.0.0-rc.1']:
            self.assertIn(f'**From `{source}`', upgrading)
        # The steps 1.1.0 ships, as at the tag v1.1.0. A step added after it (maintenance task 26's 0011-haberdasher,
        # toward 1.2.0) is not 1.1.0's, so these notes do not name it; every step file in the tree is one of these or
        # sorts after them.
        steps = sorted(path.stem for path in (ROOT / 'upgrades').glob('0*.php'))
        for step in steps:
            self.assertTrue(step in STEPS_1_1_0 or step > STEPS_1_1_0[-1], step)
        for step in STEPS_1_1_0:
            self.assertIn(step, steps)
            if step != '0001-account-mail':
                self.assertIn(f'`{step}`', upgrading)
        # The staff actions that asked only in the browser ask on a page from the server since task 20.
        self.assertNotIn('ask first only in the browser', text)

    def test_each_task_links_its_record_and_its_changes(self):
        text = NOTES.read_text(encoding='utf-8')
        changes = {slug(line.lstrip('#').strip()): line for line in
                   (ROOT / 'docs' / 'CHANGES-FROM-1.1.2.md').read_text(encoding='utf-8').splitlines()
                   if line.startswith('### Maintenance task ')}
        parts = re.split(r'^### ', text, flags=re.M)[1:]
        tasks = [part for part in parts if re.match(r'.*\(maintenance task \d+\)\n', part)]
        self.assertGreaterEqual(len(tasks), 16)
        for part in tasks:
            number = re.match(r'.*\(maintenance task (\d+)\)\n', part).group(1)
            with self.subTest(task=number):
                records = re.findall(rf'\]\(history/maintenance/(MAINT{number}-\d{{8}}\.md)\)', part)
                self.assertEqual(1, len(records))
                self.assertTrue((ROOT / 'docs' / 'history' / 'maintenance' / records[0]).is_file(), records[0])
                anchors = re.findall(r'\]\(CHANGES-FROM-1\.1\.2\.md#([^)]+)\)', part)
                self.assertEqual(1, len(anchors))
                self.assertIn(anchors[0], changes)
                self.assertTrue(changes[anchors[0]].startswith(f'### Maintenance task {number}:'))


if __name__ == '__main__':
    unittest.main()
