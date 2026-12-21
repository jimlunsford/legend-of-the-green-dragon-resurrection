#!/usr/bin/env python3
"""Pin a release notes file's relative Markdown links to a tag (maintenance task 38).

GitHub renders a release page's body against the tag's top folder, so the links in docs/RELEASE-NOTES-<version>.md,
which are relative to docs/, lead nowhere there. The release cut workflow runs this script on the notes it publishes:

    python3 scripts/release-notes-links.py --repo <owner/name> --tag <tag> --notes docs/RELEASE-NOTES-1.2.0.md \
        < notes.md > pinned.md

It writes the notes to standard output with every relative link turned into
https://github.com/<owner/name>/blob/<tag>/<path>, the path resolved against the notes' own folder and normalized, the
link's ?query and #anchor kept. Inline links, image links and reference definitions are rewritten. Inline code, fenced
code blocks, absolute links, #anchors and every other byte stay as they are. Every resolved path must exist at the tag
(git cat-file -e <tag>:<path>); a path that does not, or one that leaves the repository, stops the script with exit 1
and nothing on standard output. Standard library only, no network; it runs in the repository. A one-line count goes to
standard error.
"""
import argparse
import posixpath
import re
import subprocess
import sys
import urllib.parse

SCHEME = re.compile(r'^[A-Za-z][A-Za-z0-9+.\-]*:')
FENCE = re.compile(r'^\s*(`{3,}|~{3,})')
REFERENCE = re.compile(r'^( {0,3}\[(?:[^\]\\]|\\.)+\]:[ \t]*)(<[^>\n]*>|\S+)')


class Pinner:
    def __init__(self, repo, tag, notes):
        self.prefix = 'https://github.com/' + repo + '/blob/' + tag + '/'
        self.tag = tag
        self.folder = posixpath.dirname(notes)
        self.problems = []
        self.count = 0
        self._exists = {}

    def is_relative(self, target):
        return bool(target) and not SCHEME.match(target) and target[0] not in '#/'

    def exists(self, path):
        if path not in self._exists:
            found = subprocess.run(['git', 'cat-file', '-e', self.tag + ':' + path], stdout=subprocess.DEVNULL,
                                   stderr=subprocess.DEVNULL)
            self._exists[path] = found.returncode == 0
        return self._exists[path]

    def pin(self, target):
        """The pinned address of a link target, or the target itself when it is not relative."""
        angle = target.startswith('<') and target.endswith('>') and len(target) >= 2
        inner = target[1:-1] if angle else target
        if not self.is_relative(inner):
            return target
        cut = re.search(r'[?#]', inner)
        path, rest = (inner[:cut.start()], inner[cut.start():]) if cut else (inner, '')
        if path == '':
            return target
        resolved = posixpath.normpath(posixpath.join(self.folder, urllib.parse.unquote(path)))
        if resolved == '..' or resolved.startswith('../') or resolved.startswith('/'):
            self.problems.append('leaves the repository: ' + inner)
            return target
        if not self.exists(resolved):
            self.problems.append('missing at ' + self.tag + ': ' + resolved + ' (from ' + inner + ')')
            return target
        self.count += 1
        pinned = self.prefix + urllib.parse.quote(resolved, safe="/%@:+,;=~!$&'*") + rest
        return '<' + pinned + '>' if angle else pinned

    def inline(self, text):
        """Rewrite the inline links of a run of text that holds no fence, leaving code spans alone."""
        out = []
        i = 0
        n = len(text)
        while i < n:
            c = text[i]
            if c == '\\':
                out.append(text[i:i + 2])
                i += 2
            elif c == '`':
                run = re.match(r'`+', text[i:]).group(0)
                close = re.compile(r'(?<!`)' + re.escape(run) + r'(?!`)').search(text, i + len(run))
                if close:
                    out.append(text[i:close.end()])
                    i = close.end()
                else:
                    out.append(run)
                    i += len(run)
            elif c == ']' and text[i + 1:i + 2] == '(':
                end = self.destination(text, i + 2)
                if end is None:
                    out.append(c)
                    i += 1
                else:
                    start, stop = end
                    out.append('](' + text[i + 2:start] + self.pin(text[start:stop]))
                    i = stop
            else:
                out.append(c)
                i += 1
        return ''.join(out)

    @staticmethod
    def destination(text, i):
        """Where the destination of the inline link whose "(" is just before i starts and stops, or None."""
        n = len(text)
        j = i
        while j < n and text[j] in ' \t\n':
            j += 1
        start = j
        if text[j:j + 1] == '<':
            k = text.find('>', j)
            nl = text.find('\n', j)
            if k < 0 or (0 <= nl < k):
                return None
            stop = k + 1
        else:
            depth = 0
            while j < n:
                ch = text[j]
                if ch == '\\':
                    j += 2
                    continue
                if ch in ' \t\n':
                    break
                if ch == '(':
                    depth += 1
                elif ch == ')':
                    if depth == 0:
                        break
                    depth -= 1
                j += 1
            stop = j
        k = stop
        while k < n and text[k] in ' \t\n':
            k += 1
        if text[k:k + 1] == ')':
            return start, stop
        if k > stop and text[k:k + 1] in '"\'(':
            closer = ')' if text[k] == '(' else text[k]
            m = text.find(closer, k + 1)
            if m >= 0:
                m += 1
                while m < n and text[m] in ' \t\n':
                    m += 1
                if text[m:m + 1] == ')':
                    return start, stop
        return None

    def chunk(self, lines):
        """A run of lines outside any fence: reference definitions, then the inline links of the rest."""
        out = []
        pending = []

        def flush():
            if pending:
                out.append(self.inline(''.join(pending)))
                del pending[:]

        for line in lines:
            if line.strip() == '':
                flush()
                out.append(line)
                continue
            ref = REFERENCE.match(line)
            if ref:
                flush()
                out.append(ref.group(1) + self.pin(ref.group(2)) + line[ref.end():])
            else:
                pending.append(line)
        flush()
        return ''.join(out)

    def run(self, text):
        out = []
        buffer = []
        fence = None
        for line in text.splitlines(keepends=True):
            m = FENCE.match(line)
            if fence is not None:
                out.append(line)
                if m and m.group(1)[0] == fence[0] and len(m.group(1)) >= len(fence) and line.strip() == m.group(1):
                    fence = None
            elif m:
                out.append(self.chunk(buffer))
                buffer = []
                out.append(line)
                fence = m.group(1)
            else:
                buffer.append(line)
        out.append(self.chunk(buffer))
        return ''.join(out)


def main(argv):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    parser.add_argument('--repo', required=True, help='owner/name')
    parser.add_argument('--tag', required=True)
    parser.add_argument('--notes', required=True, help="the notes file's path in the repository, such as docs/RELEASE-NOTES-1.2.0.md")
    args = parser.parse_args(argv)
    if not re.fullmatch(r'[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+', args.repo):
        parser.error('--repo must be owner/name')
    if posixpath.isabs(args.notes):
        parser.error('--notes is a path in the repository, not an absolute path')
    pinner = Pinner(args.repo, args.tag, posixpath.normpath(args.notes))
    text = sys.stdin.buffer.read().decode('utf-8')
    result = pinner.run(text)
    if pinner.problems:
        for problem in dict.fromkeys(pinner.problems):
            sys.stderr.write('release-notes-links: ' + problem + '\n')
        return 1
    sys.stdout.buffer.write(result.encode('utf-8'))
    sys.stderr.write('release-notes-links: pinned %d link(s) to %s\n' % (pinner.count, args.tag))
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
