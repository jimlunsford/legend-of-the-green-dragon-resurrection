"""The approved notes at the top of LICENSE.txt and README.txt (Jim, 2026-12-20, maintenance task 29).

Each note is followed by one blank line and then the authors' text exactly as the historical tag holds it. Lines end
CRLF, as the first line of each of the authors' files does. ASCII only.
"""
RULE = '-' * 78

LICENSE_NOTE = '''This is the license file of Legend of the Green Dragon 1.1.2, written by the
game's original authors, Eric Stevens and JT Traub. It is kept below exactly as
they wrote it. Resurrection's code is released under these same terms.

Resurrection's own files sit beside it:
- NOTICE: Resurrection's credit and copyright.
- assets/LICENSE: the license of Resurrection's original art.
- docs/LICENSING-AND-PROVENANCE.md: every license in the project, and what each
  one covers.

''' + RULE + '\n'

README_NOTE = '''This is the readme of Legend of the Green Dragon 1.1.2, written by the game's
original authors. It is kept below exactly as they wrote it. Its installation
and upgrade steps are 1.1.2's and do not apply to Resurrection.

For Resurrection, read README.md. To install, upgrade or host the game, follow
docs/HOST-GUIDE.md.

''' + RULE + '\n'

NOTES = {
    'LICENSE.txt': LICENSE_NOTE.replace('\n', '\r\n').encode('ascii'),
    'README.txt': README_NOTE.replace('\n', '\r\n').encode('ascii'),
}
