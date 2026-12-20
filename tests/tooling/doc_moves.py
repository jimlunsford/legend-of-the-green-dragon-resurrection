"""Where the dated records moved to (maintenance task 30), and the one rewrite that follows a move.

Jim's decision of 2026-12-20: the dated records in docs/ moved to docs/history/, one folder per group of the index's
"Records" section. Records are kept as written, with one exception: when a document moves, every path to it is updated
to its new place, and nothing else in a record changes. `moved()` is that update. It does exactly three things:

1. Every link, in every form tests/tooling/test_doc_links.py reads (inline, reference definitions, HTML href and src;
   Markdown files only, outside fenced code blocks, code spans not read as links), keeps pointing at the same file and
   anchor. A link to a moved file names its new place; a link in a moved file to a file that did not move is rebased
   from the file's new folder; a link whose relative path comes out the same stays byte for byte.
2. Every repository path docs/<moved name>, not preceded by a letter, digit, ".", "/", "-" or "_", becomes
   docs/history/<folder>/<moved name>.
3. Every github.com/jimlunsford/legend-of-the-green-dragon-resurrection/blob/main/docs/<moved name> or tree/main/ URL
   names the new path.

It never changes text inside a fenced code block (Markdown files), a bare file name with no folder, or a URL pinned to
a tag or a commit. `moved(text, path)` takes a file's text and the path the file had when it had that text, the old
path for a moved file, so it also brings an earlier commit's text forward to today's paths.
"""
import posixpath
import re
from urllib.parse import unquote

from test_doc_links import (ATTRIBUTE, CODE_SPAN, DEFINITION, FENCE, HTML_LINK, INLINE, SCHEME, closes)

MOVES = {
    # docs/history/foundation/
    'docs/FOUNDATION-CHECKPOINT-20260913.md': 'docs/history/foundation/FOUNDATION-CHECKPOINT-20260913.md',
    # docs/history/phases-1-2/
    'docs/MODERN-CORE-CHECKPOINT-20260913-PHASE2.md': 'docs/history/phases-1-2/MODERN-CORE-CHECKPOINT-20260913-PHASE2.md',
    'docs/MODERN-CORE-CHECKPOINT-20260913.md': 'docs/history/phases-1-2/MODERN-CORE-CHECKPOINT-20260913.md',
    # docs/history/phase-3/
    'docs/BAN-ADMIN-AUTHORITY-20261016.md': 'docs/history/phase-3/BAN-ADMIN-AUTHORITY-20261016.md',
    'docs/BAN-MESSAGE-AND-ID-COOKIE-20261016.md': 'docs/history/phase-3/BAN-MESSAGE-AND-ID-COOKIE-20261016.md',
    'docs/BANK-AUTHORITY-20261015.md': 'docs/history/phase-3/BANK-AUTHORITY-20261015.md',
    'docs/BIO-DONATION-ADMIN-AUTHORITY-20261016.md': 'docs/history/phase-3/BIO-DONATION-ADMIN-AUTHORITY-20261016.md',
    'docs/CI-ROLLOVER-STABILITY-20261016.md': 'docs/history/phase-3/CI-ROLLOVER-STABILITY-20261016.md',
    'docs/CLAN-MEMBERSHIP-AUTHORITY-20261015.md': 'docs/history/phase-3/CLAN-MEMBERSHIP-AUTHORITY-20261015.md',
    'docs/CLAN-TEXT-MODERATION-AUTHORITY-20261015.md': 'docs/history/phase-3/CLAN-TEXT-MODERATION-AUTHORITY-20261015.md',
    'docs/COMPLETION-REPORTING-20261017.md': 'docs/history/phase-3/COMPLETION-REPORTING-20261017.md',
    'docs/CONTENT-EDITORS-PART1-AUTHORITY-20261016.md': 'docs/history/phase-3/CONTENT-EDITORS-PART1-AUTHORITY-20261016.md',
    'docs/CONTENT-EDITORS-PART2-AUTHORITY-20261016.md': 'docs/history/phase-3/CONTENT-EDITORS-PART2-AUTHORITY-20261016.md',
    'docs/CONTENT-EDITORS-PART3-AUTHORITY-20261017.md': 'docs/history/phase-3/CONTENT-EDITORS-PART3-AUTHORITY-20261017.md',
    'docs/DARK-ARTS-COMPANION-20260927.md': 'docs/history/phase-3/DARK-ARTS-COMPANION-20260927.md',
    'docs/DELETION-EXPIRATION-AUTHORITY-20261017.md': 'docs/history/phase-3/DELETION-EXPIRATION-AUTHORITY-20261017.md',
    'docs/DRAGON-AUTHORITY-20260926.md': 'docs/history/phase-3/DRAGON-AUTHORITY-20260926.md',
    'docs/DRAGON-POINT-AUTHORITY-20261003.md': 'docs/history/phase-3/DRAGON-POINT-AUTHORITY-20261003.md',
    'docs/EQUIPMENT-PURCHASE-AUTHORITY-20261015.md': 'docs/history/phase-3/EQUIPMENT-PURCHASE-AUTHORITY-20261015.md',
    'docs/GRAVEYARD-COMBAT-AUTHORITY-20260927.md': 'docs/history/phase-3/GRAVEYARD-COMBAT-AUTHORITY-20260927.md',
    'docs/HAUNT-AUTHORITY-20261016.md': 'docs/history/phase-3/HAUNT-AUTHORITY-20261016.md',
    'docs/INN-ECONOMY-AUTHORITY-20261015.md': 'docs/history/phase-3/INN-ECONOMY-AUTHORITY-20261015.md',
    'docs/MAIL-AUTHORITY-20261004.md': 'docs/history/phase-3/MAIL-AUTHORITY-20261004.md',
    'docs/MODERN-CORE-CHECKPOINT-20260913-PHASE3-CLOSURE.md': 'docs/history/phase-3/MODERN-CORE-CHECKPOINT-20260913-PHASE3-CLOSURE.md',
    'docs/MODERN-CORE-CHECKPOINT-20260913-PHASE3.md': 'docs/history/phase-3/MODERN-CORE-CHECKPOINT-20260913-PHASE3.md',
    'docs/MODULE-MANAGER-AUTHORITY-20261017.md': 'docs/history/phase-3/MODULE-MANAGER-AUTHORITY-20261017.md',
    'docs/MYSTICAL-POWERS-20260927.md': 'docs/history/phase-3/MYSTICAL-POWERS-20260927.md',
    'docs/NEWDAY-DAILY-RESET-AUTHORITY-20261003.md': 'docs/history/phase-3/NEWDAY-DAILY-RESET-AUTHORITY-20261003.md',
    'docs/NEWDAY-GRAVEYARD-CI-CORRECTION-20261003.md': 'docs/history/phase-3/NEWDAY-GRAVEYARD-CI-CORRECTION-20261003.md',
    'docs/ORDINARY-FOREST-COMBAT-20260927.md': 'docs/history/phase-3/ORDINARY-FOREST-COMBAT-20260927.md',
    'docs/PETITION-ADMIN-AUTHORITY-20261015.md': 'docs/history/phase-3/PETITION-ADMIN-AUTHORITY-20261015.md',
    'docs/PHASE3-MERGE-GATE-20261023.md': 'docs/history/phase-3/PHASE3-MERGE-GATE-20261023.md',
    'docs/PHASE3-RECOVERY-20260927.md': 'docs/history/phase-3/PHASE3-RECOVERY-20260927.md',
    'docs/PVP-COMBAT-AUTHORITY-20260927.md': 'docs/history/phase-3/PVP-COMBAT-AUTHORITY-20260927.md',
    'docs/RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md': 'docs/history/phase-3/RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md',
    'docs/RESCAN-TASK2-20261022.md': 'docs/history/phase-3/RESCAN-TASK2-20261022.md',
    'docs/RESTORE-PREFS-AUTHORITY-20261016.md': 'docs/history/phase-3/RESTORE-PREFS-AUTHORITY-20261016.md',
    'docs/SERIALIZED-SCHEMAS-PART1-20261017.md': 'docs/history/phase-3/SERIALIZED-SCHEMAS-PART1-20261017.md',
    'docs/SERIALIZED-SCHEMAS-PART2-20261018.md': 'docs/history/phase-3/SERIALIZED-SCHEMAS-PART2-20261018.md',
    'docs/SERIALIZED-SCHEMAS-PART3-20261022.md': 'docs/history/phase-3/SERIALIZED-SCHEMAS-PART3-20261022.md',
    'docs/SERIALIZED-SCHEMAS-PART4-20261022.md': 'docs/history/phase-3/SERIALIZED-SCHEMAS-PART4-20261022.md',
    'docs/SERIALIZED-SCHEMAS-PART5-20261022.md': 'docs/history/phase-3/SERIALIZED-SCHEMAS-PART5-20261022.md',
    'docs/SPECIALTY-ADVERSE-ACCOUNTING-20260915.md': 'docs/history/phase-3/SPECIALTY-ADVERSE-ACCOUNTING-20260915.md',
    'docs/SPECIALTY-EXECUTION-REPORT-20260914.md': 'docs/history/phase-3/SPECIALTY-EXECUTION-REPORT-20260914.md',
    'docs/STABLES-AUTHORITY-20261016.md': 'docs/history/phase-3/STABLES-AUTHORITY-20261016.md',
    'docs/TRAINING-MASTER-AUTHORITY-20260927.md': 'docs/history/phase-3/TRAINING-MASTER-AUTHORITY-20260927.md',
    'docs/USER-EDITOR-AUTHORITY-20261016.md': 'docs/history/phase-3/USER-EDITOR-AUTHORITY-20261016.md',
    # docs/history/phase-4/
    'docs/PHASE4-OUTPUT-BUFFERING-FIX-20261029.md': 'docs/history/phase-4/PHASE4-OUTPUT-BUFFERING-FIX-20261029.md',
    'docs/PHASE4-TASK1B-FRESH-INSTALL-20261029.md': 'docs/history/phase-4/PHASE4-TASK1B-FRESH-INSTALL-20261029.md',
    'docs/PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md': 'docs/history/phase-4/PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md',
    'docs/PHASE4-TASK3-LOCAL-SETUP-20261029.md': 'docs/history/phase-4/PHASE4-TASK3-LOCAL-SETUP-20261029.md',
    'docs/UNNECESSARY-FILES-20261024.md': 'docs/history/phase-4/UNNECESSARY-FILES-20261024.md',
    # docs/history/phase-5/
    'docs/PHASE5-CLOSEOUT-20261105.md': 'docs/history/phase-5/PHASE5-CLOSEOUT-20261105.md',
    'docs/PHASE5-SUMMARY-20261105.md': 'docs/history/phase-5/PHASE5-SUMMARY-20261105.md',
    'docs/PHASE5-TASK1-DIRECTION-20261030.md': 'docs/history/phase-5/PHASE5-TASK1-DIRECTION-20261030.md',
    'docs/PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md': 'docs/history/phase-5/PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md',
    'docs/PHASE5-TASK11-POPUPS-ADMIN-20261101.md': 'docs/history/phase-5/PHASE5-TASK11-POPUPS-ADMIN-20261101.md',
    'docs/PHASE5-TASK12-SCENES-20261105.md': 'docs/history/phase-5/PHASE5-TASK12-SCENES-20261105.md',
    'docs/PHASE5-TASK13-ICONS-20261105.md': 'docs/history/phase-5/PHASE5-TASK13-ICONS-20261105.md',
    'docs/PHASE5-TASK14-PORTRAITS-20261105.md': 'docs/history/phase-5/PHASE5-TASK14-PORTRAITS-20261105.md',
    'docs/PHASE5-TASK15-REMOVE-SKINS-20261105.md': 'docs/history/phase-5/PHASE5-TASK15-REMOVE-SKINS-20261105.md',
    'docs/PHASE5-TASK2-TOKENS-20261030.md': 'docs/history/phase-5/PHASE5-TASK2-TOKENS-20261030.md',
    'docs/PHASE5-TASK3-TEMPLATE-20261030.md': 'docs/history/phase-5/PHASE5-TASK3-TEMPLATE-20261030.md',
    'docs/PHASE5-TASK4-HEADER-FOOTER-20261030.md': 'docs/history/phase-5/PHASE5-TASK4-HEADER-FOOTER-20261030.md',
    'docs/PHASE5-TASK5-IMAGES-20261030.md': 'docs/history/phase-5/PHASE5-TASK5-IMAGES-20261030.md',
    'docs/PHASE5-TASK6-NAVIGATION-20261030.md': 'docs/history/phase-5/PHASE5-TASK6-NAVIGATION-20261030.md',
    'docs/PHASE5-TASK7-CHARACTER-PANEL-20261030.md': 'docs/history/phase-5/PHASE5-TASK7-CHARACTER-PANEL-20261030.md',
    'docs/PHASE5-TASK8-PHONE-20261031.md': 'docs/history/phase-5/PHASE5-TASK8-PHONE-20261031.md',
    'docs/PHASE5-TASK9-FORMS-20261031.md': 'docs/history/phase-5/PHASE5-TASK9-FORMS-20261031.md',
    'docs/PHASE5-UI-PLAN-20261030.md': 'docs/history/phase-5/PHASE5-UI-PLAN-20261030.md',
    # docs/history/phase-6/
    'docs/LEGAL-REVIEW-PACKET-20261107.md': 'docs/history/phase-6/LEGAL-REVIEW-PACKET-20261107.md',
    'docs/PHASE6-RC-READINESS-20261106.md': 'docs/history/phase-6/PHASE6-RC-READINESS-20261106.md',
    'docs/PHASE6-TASK10-20261112.md': 'docs/history/phase-6/PHASE6-TASK10-20261112.md',
    'docs/PHASE6-TASK11-20261112.md': 'docs/history/phase-6/PHASE6-TASK11-20261112.md',
    'docs/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md': 'docs/history/phase-6/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md',
    'docs/PHASE6-TASK13A-20261112.md': 'docs/history/phase-6/PHASE6-TASK13A-20261112.md',
    'docs/PHASE6-TASK13B-20261112.md': 'docs/history/phase-6/PHASE6-TASK13B-20261112.md',
    'docs/PHASE6-TASK13C-20261113.md': 'docs/history/phase-6/PHASE6-TASK13C-20261113.md',
    'docs/PHASE6-TASK14-RC1-VERSION-20261113.md': 'docs/history/phase-6/PHASE6-TASK14-RC1-VERSION-20261113.md',
    'docs/PHASE6-TASK15-RC1-CUT-20261113.md': 'docs/history/phase-6/PHASE6-TASK15-RC1-CUT-20261113.md',
    'docs/PHASE6-TASK16-20261113.md': 'docs/history/phase-6/PHASE6-TASK16-20261113.md',
    'docs/PHASE6-TASK17-20261113.md': 'docs/history/phase-6/PHASE6-TASK17-20261113.md',
    'docs/PHASE6-TASK18-20261114.md': 'docs/history/phase-6/PHASE6-TASK18-20261114.md',
    'docs/PHASE6-TASK19-20261115.md': 'docs/history/phase-6/PHASE6-TASK19-20261115.md',
    'docs/PHASE6-TASK2-FIXES-20261106.md': 'docs/history/phase-6/PHASE6-TASK2-FIXES-20261106.md',
    'docs/PHASE6-TASK20-20261116.md': 'docs/history/phase-6/PHASE6-TASK20-20261116.md',
    'docs/PHASE6-TASK21-RC2-VERSION-20261116.md': 'docs/history/phase-6/PHASE6-TASK21-RC2-VERSION-20261116.md',
    'docs/PHASE6-TASK22-20261116.md': 'docs/history/phase-6/PHASE6-TASK22-20261116.md',
    'docs/PHASE6-TASK23-RC3-VERSION-20261117.md': 'docs/history/phase-6/PHASE6-TASK23-RC3-VERSION-20261117.md',
    'docs/PHASE6-TASK24-20261117.md': 'docs/history/phase-6/PHASE6-TASK24-20261117.md',
    'docs/PHASE6-TASK25-RC4-VERSION-20261117.md': 'docs/history/phase-6/PHASE6-TASK25-RC4-VERSION-20261117.md',
    'docs/PHASE6-TASK26-20261118.md': 'docs/history/phase-6/PHASE6-TASK26-20261118.md',
    'docs/PHASE6-TASK27-20261118.md': 'docs/history/phase-6/PHASE6-TASK27-20261118.md',
    'docs/PHASE6-TASK28-20261119.md': 'docs/history/phase-6/PHASE6-TASK28-20261119.md',
    'docs/PHASE6-TASK29-RC5-VERSION-20261119.md': 'docs/history/phase-6/PHASE6-TASK29-RC5-VERSION-20261119.md',
    'docs/PHASE6-TASK3-HARDENING-20261106.md': 'docs/history/phase-6/PHASE6-TASK3-HARDENING-20261106.md',
    'docs/PHASE6-TASK30-20261120.md': 'docs/history/phase-6/PHASE6-TASK30-20261120.md',
    'docs/PHASE6-TASK31-20261120.md': 'docs/history/phase-6/PHASE6-TASK31-20261120.md',
    'docs/PHASE6-TASK32-20261121.md': 'docs/history/phase-6/PHASE6-TASK32-20261121.md',
    'docs/PHASE6-TASK33-1.0.0-VERSION-20261121.md': 'docs/history/phase-6/PHASE6-TASK33-1.0.0-VERSION-20261121.md',
    'docs/PHASE6-TASK34-20261121.md': 'docs/history/phase-6/PHASE6-TASK34-20261121.md',
    'docs/PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md': 'docs/history/phase-6/PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md',
    'docs/PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md': 'docs/history/phase-6/PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md',
    'docs/PHASE6-TASK5B-SETUP-PAGE-20261106.md': 'docs/history/phase-6/PHASE6-TASK5B-SETUP-PAGE-20261106.md',
    'docs/PHASE6-TASK6-HOST-GUIDE-20261107.md': 'docs/history/phase-6/PHASE6-TASK6-HOST-GUIDE-20261107.md',
    'docs/PHASE6-TASK7-RC-MATERIALS-20261107.md': 'docs/history/phase-6/PHASE6-TASK7-RC-MATERIALS-20261107.md',
    'docs/PHASE6-TASK8-20261112.md': 'docs/history/phase-6/PHASE6-TASK8-20261112.md',
    'docs/PHASE6-TASK9-20261112.md': 'docs/history/phase-6/PHASE6-TASK9-20261112.md',
    # docs/history/maintenance/
    'docs/MAINT1-20261130.md': 'docs/history/maintenance/MAINT1-20261130.md',
    'docs/MAINT10-20261202.md': 'docs/history/maintenance/MAINT10-20261202.md',
    'docs/MAINT11-20261202.md': 'docs/history/maintenance/MAINT11-20261202.md',
    'docs/MAINT12-20261202.md': 'docs/history/maintenance/MAINT12-20261202.md',
    'docs/MAINT13-20261202.md': 'docs/history/maintenance/MAINT13-20261202.md',
    'docs/MAINT14-20261203.md': 'docs/history/maintenance/MAINT14-20261203.md',
    'docs/MAINT15-20261203.md': 'docs/history/maintenance/MAINT15-20261203.md',
    'docs/MAINT16-20261203.md': 'docs/history/maintenance/MAINT16-20261203.md',
    'docs/MAINT17-20261203.md': 'docs/history/maintenance/MAINT17-20261203.md',
    'docs/MAINT18-20261204.md': 'docs/history/maintenance/MAINT18-20261204.md',
    'docs/MAINT19-20261204.md': 'docs/history/maintenance/MAINT19-20261204.md',
    'docs/MAINT2-20261130.md': 'docs/history/maintenance/MAINT2-20261130.md',
    'docs/MAINT20-20261204.md': 'docs/history/maintenance/MAINT20-20261204.md',
    'docs/MAINT21-20261204.md': 'docs/history/maintenance/MAINT21-20261204.md',
    'docs/MAINT22-20261204.md': 'docs/history/maintenance/MAINT22-20261204.md',
    'docs/MAINT22B-20261204.md': 'docs/history/maintenance/MAINT22B-20261204.md',
    'docs/MAINT22C-20261205.md': 'docs/history/maintenance/MAINT22C-20261205.md',
    'docs/MAINT22D-20261205.md': 'docs/history/maintenance/MAINT22D-20261205.md',
    'docs/MAINT22E-20261205.md': 'docs/history/maintenance/MAINT22E-20261205.md',
    'docs/MAINT22F-20261205.md': 'docs/history/maintenance/MAINT22F-20261205.md',
    'docs/MAINT23-1.1.0-VERSION-20261205.md': 'docs/history/maintenance/MAINT23-1.1.0-VERSION-20261205.md',
    'docs/MAINT23B-20261205.md': 'docs/history/maintenance/MAINT23B-20261205.md',
    'docs/MAINT24-20261205.md': 'docs/history/maintenance/MAINT24-20261205.md',
    'docs/MAINT25-20261219.md': 'docs/history/maintenance/MAINT25-20261219.md',
    'docs/MAINT26-20261219.md': 'docs/history/maintenance/MAINT26-20261219.md',
    'docs/MAINT27-20261220.md': 'docs/history/maintenance/MAINT27-20261220.md',
    'docs/MAINT28-20261220.md': 'docs/history/maintenance/MAINT28-20261220.md',
    'docs/MAINT29-20261220.md': 'docs/history/maintenance/MAINT29-20261220.md',
    'docs/MAINT4-20261130.md': 'docs/history/maintenance/MAINT4-20261130.md',
    'docs/MAINT5-20261201.md': 'docs/history/maintenance/MAINT5-20261201.md',
    'docs/MAINT6-20261201.md': 'docs/history/maintenance/MAINT6-20261201.md',
    'docs/MAINT7-20261201.md': 'docs/history/maintenance/MAINT7-20261201.md',
    'docs/MAINT8A-20261201.md': 'docs/history/maintenance/MAINT8A-20261201.md',
    'docs/MAINT9-20261201.md': 'docs/history/maintenance/MAINT9-20261201.md',
    'docs/PUBLIC-HOSTING-GAP-LIST-20261130.md': 'docs/history/maintenance/PUBLIC-HOSTING-GAP-LIST-20261130.md',
}

_NAMES = sorted((old.split('/')[-1] for old in MOVES), key=len, reverse=True)
_NEW = {old.split('/')[-1]: new for old, new in MOVES.items()}
_ALTERNATIVE = '|'.join(re.escape(name) for name in _NAMES)
# docs/<moved name>, not preceded by a letter, digit, ".", "/", "-" or "_".
_PATH = re.compile(r'(?<![A-Za-z0-9./_-])docs/(' + _ALTERNATIVE + r')(?![A-Za-z0-9_])')
_URL = re.compile(r'(github\.com/jimlunsford/legend-of-the-green-dragon-resurrection/(?:blob|tree)/main/)docs/('
                  + _ALTERNATIVE + r')(?![A-Za-z0-9_])')
_TARGET = re.compile(r'([^?#]*)(.*)', re.S)


def folder_of(name):
    """The docs/history/ folder a moved file's name belongs to."""
    return _NEW[name].split('/')[2]


def _retarget(target, old_path, new_path):
    """A link target as it reads from the file's new place, or the target itself where nothing changes."""
    bracketed = target.startswith('<') and target.endswith('>')
    inner = target[1:-1] if bracketed else target
    if not inner or inner.startswith(('#', '/')) or SCHEME.match(inner):
        return target
    base, rest = _TARGET.match(inner).groups()
    if not base:
        return target
    resolved = posixpath.normpath(posixpath.join(posixpath.dirname(old_path), unquote(base)))
    if resolved == '..' or resolved.startswith('../'):
        return target
    destination = MOVES.get(resolved, resolved)
    relative = posixpath.relpath(destination, posixpath.dirname(new_path))
    if relative == posixpath.normpath(unquote(base)):
        return target
    if '%' in base:
        raise ValueError(f'a percent-encoded link target changes, not handled: {old_path}: {target}')
    if base.endswith('/') and not relative.endswith('/'):
        relative += '/'
    result = relative + rest
    return f'<{result}>' if bracketed else result


def _link_edits(paragraph, old_path, new_path):
    """Replacement (start, end, text) for each link target of a paragraph that changes, read as test_doc_links reads."""
    blanked = CODE_SPAN.sub(lambda m: ' ' * len(m.group(0)), paragraph)
    spans = []
    for match in INLINE.finditer(blanked):
        spans.append((match.start(3), match.end(3)))
    for match in DEFINITION.finditer(blanked):
        spans.append((match.start(2), match.end(2)))
    for match in HTML_LINK.finditer(blanked):
        tag = match.group(1).lower()
        for attribute in ATTRIBUTE.finditer(match.group(2)):
            name = attribute.group(1).lower()
            if (tag == 'a' and name == 'href') or (tag in ('img', 'source') and name == 'src'):
                group = 2 if attribute.group(2) is not None else 3
                spans.append((match.start(2) + attribute.start(group), match.start(2) + attribute.end(group)))
    edits = []
    for start, end in spans:
        replacement = _retarget(paragraph[start:end], old_path, new_path)
        if replacement != paragraph[start:end]:
            edits.append((start, end, replacement))
    return edits


def _rewrite_links(run, old_path, new_path):
    """A run of lines outside fenced code blocks with its links retargeted, paragraph by paragraph."""
    pieces, paragraph = [], []

    def flush():
        if not paragraph:
            return
        text = ''.join(paragraph)
        for start, end, replacement in sorted(_link_edits(text, old_path, new_path), reverse=True):
            text = text[:start] + replacement + text[end:]
        pieces.append(text)
        paragraph.clear()
    for line in run.splitlines(True):
        if line.strip():
            paragraph.append(line)
        else:
            flush()
            pieces.append(line)
    flush()
    return ''.join(pieces)


def _rewrite_paths(run):
    run = _URL.sub(lambda m: m.group(1) + _NEW[m.group(2)], run)
    return _PATH.sub(lambda m: _NEW[m.group(1)], run)


def _runs(text):
    """The text as (fenced, lines) runs: fenced runs hold a fenced block with its fence lines, as test_doc_links reads."""
    runs, fence, current = [], None, []
    for line in text.splitlines(True):
        mark = FENCE.match(line)
        if fence is not None:
            current.append(line)
            if closes(fence, line.rstrip('\r\n')):
                runs.append((True, ''.join(current)))
                current, fence = [], None
            continue
        if mark:
            if current:
                runs.append((False, ''.join(current)))
            current, fence = [line], mark.group(1)
            continue
        current.append(line)
    if current:
        runs.append((fence is not None, ''.join(current)))
    return runs


def moved(text, path):
    """Text that sat at path (relative to the repository root), with every path to a moved document updated."""
    new_path = MOVES.get(path, path)
    markdown = path.endswith('.md')
    runs = _runs(text) if markdown else [(False, text)]
    result = []
    for fenced, run in runs:
        if not fenced:
            if markdown:
                run = _rewrite_links(run, path, new_path)
            run = _rewrite_paths(run)
        result.append(run)
    return ''.join(result)
