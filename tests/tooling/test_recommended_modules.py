"""The modules a fresh install activates are 1.1.2's recommended modules, limited to the bundled ones, and Jim
Lunsford's own modules that are on by default.

1.1.2's installer.php lists `$recommended_modules`, and its module stage (lib/installer/installer_stage_8.php) selects
that list for activation on a fresh install. Resurrection ships 29 bundled modules (resurrection_bundled_modules()):
1.1.2's 24; since maintenance task 26, Deimos' Haberdashery (haberdasher), the first module admitted from the archive,
which 1.1.2's list names; and since maintenance task 28, Multiple Cities (cities), the second, which 1.1.2's list leaves
out; and since maintenance task 31, Thornquill's Gallery (gallery), the first module Phoenix 2:33 LLC built for the game,
on by default though 1.1.2's list cannot name it; and since maintenance task 39, The Crier's Board (criersboard), the
second, bundled and installed off; and since maintenance task 87, The Lodge's Book (lodgebook), the third, on by default.
resurrection_recommended_modules() must be exactly the bundled modules
on 1.1.2's list, the gallery and the lodge's book, in the bundled order, the list read from the historical tag, not copied by hand.
"""
from pathlib import Path
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
TAG = 'historical-source-1.1.2'
BUNDLED = ROOT / 'lib' / 'installer' / 'bundled_modules.php'


def historical(path):
    return subprocess.run(['git', '-C', str(ROOT), 'show', f'{TAG}:{path}'], capture_output=True, check=True, text=True).stdout


def php_list(source, function):
    """The single-quoted names a PHP function returns as a list literal."""
    body = re.search(r'function ' + function + r'\(\): array \{\s*return \[(.*?)\];', source, re.S)
    if body is None:
        raise AssertionError(function + ' not found')
    return re.findall(r"'([a-z_]+)'", body.group(1))


class RecommendedModuleTests(unittest.TestCase):
    def test_recommended_modules_are_the_bundled_modules_on_the_112_list(self):
        installer = historical('installer.php')
        block = re.search(r'\$recommended_modules = array\((.*?)\);', installer, re.S).group(1)
        # A commented line is not on the list (1.1.2 left "cities" out that way).
        listed = [name for line in block.splitlines() if not line.strip().startswith('//')
                  for name in re.findall(r'"([a-z_]+)"', line)]
        self.assertEqual(59, len(listed))
        self.assertNotIn('cities', listed)
        source = BUNDLED.read_text()
        bundled = php_list(source, 'resurrection_bundled_modules')
        recommended = php_list(source, 'resurrection_recommended_modules')
        self.assertEqual(29, len(bundled))
        # Maintenance task 26 (Jim, 2026-12-19): on by default, because 1.1.2's list names it.
        self.assertIn('haberdasher', listed)
        self.assertIn('haberdasher', recommended)
        # Maintenance task 31 (Jim, 2026-12-19 and 2026-12-20): Jim Lunsford's own module, on by default.
        self.assertNotIn('gallery', listed)
        self.assertIn('gallery', recommended)
        # Maintenance task 87 (Jim, 2026-12-25): Jim Lunsford's third module, on by default.
        self.assertNotIn('lodgebook', listed)
        self.assertIn('lodgebook', recommended)
        self.assertEqual([name for name in bundled if name in listed or name in ('gallery', 'lodgebook')], recommended)
        # Maintenance task 28 (Jim, 2026-12-20): bundled and installed off, because 1.1.2's list leaves it out.
        self.assertIn('cities', bundled)
        self.assertNotIn('cities', recommended)
        # Maintenance task 39 (Jim, 2026-12-19 and 2026-12-21): Jim Lunsford's second module, bundled and installed off.
        self.assertNotIn('criersboard', listed)
        self.assertNotIn('criersboard', recommended)
        self.assertEqual(['cities', 'criersboard', 'gallery', 'game_fivesix', 'lodgebook'], [name for name in bundled if name not in listed])

    def test_112_selected_the_list_on_a_fresh_install(self):
        stage = historical('lib/installer/installer_stage_8.php')
        self.assertIn("thisItem = document.getElementById('activate-$val');", stage)
        # Called on page load unless the install is an upgrade.
        self.assertRegex(stage, r"if \(!\$session\['dbinfo'\]\['upgrade'\]\)\{\s*rawoutput\(\"\s*chooseRecommendedModules\(\);\"\);")


if __name__ == '__main__':
    unittest.main()
