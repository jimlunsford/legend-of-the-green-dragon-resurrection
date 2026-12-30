// Maintenance task 55: the talk on a page that stays open, every kind of row on a page whose own text is green, and the three
// places to talk, in Chromium. Run by talk.py, which installs the game, prepares the accounts and what they said, and serves
// it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node talk.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const STAFF = 1, READER = 4, REAL = 5, NONE = 6, TALKER = 7;
const LOGINS = { [STAFF]: 'CrawlAdmin', [READER]: 'CrawlReader', [REAL]: 'CrawlReal', [NONE]: 'CrawlNone', [TALKER]: 'CrawlTalker' };
const PHONE = { width: 390, height: 844 }, DESK = { width: 1280, height: 650 };
const PLACES = { 'gardens.php': ['In the Gardens', 'whispers'], 'rock.php': ['The Veterans', 'boasts'], 'inn.php?op=converse': ['At the Next Table', ''] };
const LINE = 'New since you were here';
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  // Every page of a player's is in a browser whose clock says 2001: nothing on the page may go by it.
  const open = async (account, options = {}) => {
    const context = await browser.newContext({ viewport: DESK, ...options });
    const page = await context.newPage();
    if (options.javaScriptEnabled !== false) await page.clock.install({ time: new Date('2001-01-01T00:00:00Z') });
    page.messages = [];
    page.on('console', (m) => { if (/Content Security|Refused to/i.test(m.text())) page.messages.push(m.text()); });
    page.on('pageerror', (e) => page.messages.push(String(e)));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGINS[account]);
    await page.fill('input[name=password]', account === STAFF ? 'Synthetic crawl admin password' : 'Synthetic crawl player password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': String(account) });
    return page;
  };
  // What a page's list says: each comment's words and its time, and the line.
  const list = (page) => page.$$eval('ul.rz-comments > li', (all) => all.map((li) => li.classList.contains('rz-comment') ? li.querySelector('.rz-comment-text').textContent.trim() : li.textContent.trim()));
  const times = (page) => page.$$eval('ul.rz-comments time', (all) => all.map((time) => time.textContent));
  const dates = (page) => page.$$eval('ul.rz-comments time', (all) => all.map((time) => Date.parse(time.getAttribute('datetime')) / 1000));
  const age = (seconds) => (seconds < 60 ? 'just now' : seconds < 3600 ? Math.floor(seconds / 60) + 'm' : seconds < 86400 ? Math.floor(seconds / 3600) + 'h' : Math.floor(seconds / 86400) + 'd');
  // The feed's next answer: the server's own, or this one, which never asks it.
  const answers = async (page, answer) => {
    await page.unroute('**/chatfeed.php*');
    if (answer) await page.route('**/chatfeed.php*', (route) => route.fulfill({ json: answer }));
  };
  // Fifteen seconds of the browser's clock, and the feed's answer to them. The server answers a section once in ten seconds.
  const tick = async (page) => {
    const [response] = await Promise.all([page.waitForResponse(/chatfeed\.php/, { timeout: 5000 }), page.clock.fastForward(15000)]);
    await page.waitForTimeout(150);
    return response;
  };
  const row = (id, words, date) => ({ id, class: 'rz-comment', html: "<span class='rz-comment-portrait rz-comment-portrait-none' aria-hidden='true'></span><div class='rz-comment-body'><div class='rz-comment-head'>"
    + `<span class='rz-comment-name'>Someone</span> <time class='rz-comment-time' datetime='${new Date(date * 1000).toISOString()}'>just now</time></div><div class='rz-comment-text'>${words}</div></div>` });
  const color = (page, selector) => page.$eval(selector, (e) => getComputedStyle(e).color);
  const token = (page, name) => page.evaluate((name) => { const e = document.createElement('i'); e.style.color = `var(${name})`; document.body.append(e); const c = getComputedStyle(e).color; e.remove(); return c; }, name);
  const box = (page, selector) => page.$eval(selector, (e) => { const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; });
  const send = '.rz-talkform input[type=submit]';
  const sideways = async (page) => {
    const found = [];
    for (const width of [320, 390, 600, 601, 768, 900, 901, 1024, 1152, 1280, 1440]) {
      await page.setViewportSize({ width, height: 800 });
      if (!(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))) found.push(width);
    }
    return found;
  };
  // The page's own buttons, links and boxes that are less than 44px high or wide, and the names a tap beside them would miss.
  const small = (page) => page.evaluate(() => {
    const found = [...document.querySelectorAll('.rz-content a, .rz-content button, .rz-content input:not([type=hidden])')].filter((e) => {
      const r = e.getBoundingClientRect();
      return r.width > 0 && !e.name?.startsWith('chars') && (r.width < 43.9 || r.height < 43.9);
    }).map((e) => (e.textContent || e.name) + ' ' + JSON.stringify(e.getBoundingClientRect()));
    for (const name of document.querySelectorAll('.rz-content a.rz-comment-name')) {
      name.scrollIntoView({ block: 'center' });
      const r = name.getBoundingClientRect();
      for (const y of [r.top + 2, r.bottom - 2]) if (document.elementFromPoint(r.left + 6, y)?.closest('a') !== name) found.push('missed ' + name.textContent);
    }
    scrollTo(0, 0);
    return found;
  });

  // The three places: the first screen, the heading, the preview, the targets, and nothing sideways.
  let page = await open(READER);
  for (const [address, [heading, verb]] of Object.entries(PLACES)) {
    await page.setViewportSize(DESK);
    await page.goto(base + address);
    const [third, wide] = [await box(page, 'ul.rz-comments > li:last-child'), await box(page, send)];
    check(`1280 x 650, ${address}: the heading and the three comments, the last ends at ${third[1]} (Send ends at ${wide[1]})`, third[1] <= DESK.height, true);
    check(`${address}: the heading first, then three comments with the line over the second`, [await page.$eval('.rz-talkplace h2', (h) => h.textContent), (await list(page)).indexOf(LINE), (await list(page)).length], [heading, 1, 4]);
    await page.setViewportSize(PHONE);
    const [phone, tabs] = [await box(page, send), await box(page, '.rz-tabbar')];
    check(`390 x 844, ${address}: Send ends at ${phone[1]}, the tabs begin at ${tabs[0]}`, phone[1] <= tabs[0], true);
    check(`390, ${address}: every target is 44px or more, and a tap at a name's edge is the name's`, await small(page), []);
    await page.click('.rz-tabbar a[href="#rz-talk"]');
    await page.waitForTimeout(150);
    check(`390, ${address}: the Talk tab leads to the heading, whole and with nothing over it`, await page.$eval('.rz-talkplace h2', (h) => { const r = h.getBoundingClientRect(); return [r.top >= 0 && r.bottom <= innerHeight, document.elementFromPoint(r.left + 5, r.top + r.height / 2) === h]; }), [true, true]);
    await page.locator('#inputinsertcommentary').pressSequentially('Well `%met`0 all');
    check(`${address}: the preview has the words in the text color, a typed color as typed`,
      [await page.$eval('#previewtextinsertcommentary, [id^=previewtext]:not(:empty)', (e) => e.textContent.replace(/\s+/g, ' ').trim()), await color(page, '.rz-preview-words') === await token(page, '--text')],
      [`Farmboy Reader ${verb || 'says'}, "Well met all"`, true]);
    check(`${address}: nothing scrolls sideways at any width`, await sideways(page), []);
  }

  // Every kind of row on the village's page, in a green span, as the inn's pages are in a violet one.
  await page.setViewportSize(DESK);
  await page.goto(base + 'village.php');
  await page.$eval('ul.rz-comments', (ul) => { const span = document.createElement('span'); span.className = 'colLtGreen'; ul.replaceWith(span); span.append(ul); });
  const said = await list(page);
  check("the village: every kind of row, and the line under the player's own", said, ['Good day.', 'waves.', 'bows.', 'hums a tune.', 'Quietly.', 'The gates close.', 'Who drew me?', 'I did.', LINE, 'In pink ink.']);
  const rows = await page.$$eval('ul.rz-comments > li.rz-comment', (all) => all.map((li) => {
    const name = li.querySelector('.rz-comment-name'), words = li.querySelector('.rz-comment-text'), clan = li.querySelector('.rz-comment-clan'), portrait = li.querySelector('.rz-comment-portrait');
    const css = (e) => e && getComputedStyle(e);
    return { name: css(name)?.color, words: css(words).color, style: css(words).fontStyle, tag: css(clan?.firstChild)?.color, border: css(clan)?.borderTopColor, left: css(li).borderLeftWidth, portrait: portrait && [Math.round(portrait.getBoundingClientRect().width), portrait.nodeName],
      inside: [...li.querySelectorAll('.rz-comment-name span, .rz-comment-text span, .rz-comment-tag span')].map((e) => css(e).color), head: li.querySelector('.rz-comment-head').textContent.replace(/\s+/g, ' ').trim() };
  }));
  const [TEXT, GOLD, GREEN, MUTED] = [await token(page, '--text'), await token(page, '--accent'), await token(page, '--health'), await token(page, '--muted')];
  // The game's own colors, as its classes have them.
  const code = async (name) => page.evaluate((name) => { const e = document.createElement('i'); e.className = name; document.body.append(e); const c = getComputedStyle(e).color; e.remove(); return c; }, name);
  const [PINK, NAME1, NAME2, CYAN, YELLOW, RED] = await Promise.all(['colLtMagenta', 'colLtGreen', 'colDkRed', 'colLtCyan', 'colLtYellow', 'colLtRed'].map(code));
  check('the page round the talk is green', await page.$eval('ul.rz-comments', (ul) => getComputedStyle(ul).color), NAME1);
  check('the words are in the text color in every row, a game master\'s muted', rows.map((r) => r.words), said.filter((words) => words !== LINE).map((words) => words === 'The gates close.' ? MUTED : TEXT));
  check("an emote's action and a game master's line are in italics", rows.map((r) => r.style === 'italic'), [false, true, true, true, false, true, false, false, false]);
  check("a name is in the text color, the player's own gold", rows.map((r) => r.name ?? null), [TEXT, TEXT, TEXT, TEXT, TEXT, null, TEXT, GOLD, TEXT]);
  check('a typed color, a name\'s own and a tag\'s own count', [rows[0].inside, rows[3].inside, rows[8].inside], [[NAME1, NAME2, PINK], [PINK], [PINK]]);
  check("a tag's letters are green, its border the rank's color", [rows[0], rows[1], rows[7]].map((r) => [r.tag, r.border]), [[GREEN, YELLOW], [GREEN, RED], [GREEN, CYAN]]);
  check('no bar at the left of any row', rows.map((r) => r.left), rows.map(() => '0px'));
  check('every portrait is 36px wide, an empty frame for no race, none for a game master', rows.map((r) => r.portrait), rows.map((r, n) => n === 5 ? null : [36, n === 6 ? 'SPAN' : 'IMG']));
  check('the head line: the name, the tag, the verb, the time, and no action beside the name', [rows[1].head, rows[4].head].map((head) => head.replace(/\d+[mh]$/, 'N')), ['Yeoman Talker EMBER N', 'Yeoman Talker EMBER whispers N']);
  for (const width of [320, 390, 600, 601, 768, 900, 901, 1024, 1152, 1280, 1440]) {
    await page.setViewportSize({ width, height: 800 });
    const heights = await page.$$eval('ul.rz-comments > li.rz-comment:not(.rz-comment-game)', (all) => all.filter((li) => li.querySelector('.rz-comment-head').offsetHeight < 30 && li.querySelector('.rz-comment-text').offsetHeight < 30).map((li) => Math.round(li.getBoundingClientRect().height)));
    // The village's talk stands beside its words since maintenance task 56, so where that column is narrowest a long name or line wraps.
    check(`${width}: a row with one line of words is 66px (${heights.length} of 8)`, [heights.length >= ({ 320: 6, 601: 5, 901: 6 }[width] ?? 8), [...new Set(heights)]], [true, [66]]);
  }
  await page.setViewportSize(PHONE);
  check('390, the village: a tap at a name\'s edge is the name\'s', (await small(page)).filter((words) => words.startsWith('missed') || /Talker|Reader|Rowan|Blob/.test(words)), []);
  check('the village: nothing scrolls sideways at any width', await sideways(page), []);

  // The gardens stay open while someone else whispers there.
  const talker = await open(TALKER, { javaScriptEnabled: false, viewport: PHONE });
  await page.setViewportSize(DESK);
  await page.goto(base + 'gardens.php');
  await page.$eval('ul.rz-comments', (ul) => {
    window.seen = [];
    window.first = ul.querySelector('time').firstChild;
    new MutationObserver((all) => all.forEach((m) => window.seen.push(m.type))).observe(ul, { childList: true, characterData: true, subtree: true });
  });
  check('the list is announced for what is added alone', await page.$eval('ul.rz-comments', (ul) => [ul.getAttribute('aria-live'), ul.getAttribute('aria-relevant')]), ['polite', 'additions']);
  const say = async (address, words) => {
    await talker.goto(base + address);
    await talker.fill('#inputinsertcommentary', words);
    await Promise.all([talker.waitForNavigation(), talker.press('#inputinsertcommentary', 'Enter')]);
  };
  await say('gardens.php', 'I came in later.');
  const before = await list(page);
  let response = await tick(page);
  const answer = await response.json();
  check("the feed's answer has the server's time, not the browser's", [Object.keys(answer), Math.abs(answer.now - Date.now() / 1000) < 60, answer.rows.length], [['rows', 'more', 'now'], true, 1]);
  check('a comment comes in at the end, with no mark and no line of its own', await list(page), [...before, 'I came in later.']);
  check('it says "just now"', (await times(page)).pop(), 'just now');
  check('it is the page\'s row, with the name not a link', await page.$eval('ul.rz-comments > li:last-child', (li) => [li.className, li.querySelector('.rz-comment-name').nodeName, li.querySelector('.rz-comment-verb').textContent, li.querySelectorAll('button').length]), ['rz-comment', 'SPAN', 'whispers', 0]);

  // The times by the server's time in each answer, to the second.
  await page.evaluate(() => { window.seen.length = 0; });
  const when = await dates(page);
  for (const [seconds, says] of [[-5, 'just now'], [0, 'just now'], [59, 'just now'], [60, '1m'], [3599, '59m'], [3600, '1h'], [23 * 3600, '23h'], [86399, '23h'], [86400, '1d'], [3 * 86400, '3d']]) {
    const now = when[3] + seconds;
    await answers(page, { rows: [], more: false, now });
    await tick(page);
    check(`${seconds} seconds on by the server's time the last says "${says}", the others their own`, await times(page), [...when.slice(0, 3).map((then) => age(now - then)), says]);
  }
  check('only the text that was there changed: nothing for a screen reader', await page.evaluate(() => [[...new Set(window.seen)], window.first === document.querySelector('ul.rz-comments time').firstChild]), [['characterData'], true]);
  check('the line stands where it stood', (await list(page)).indexOf(LINE), 1);

  // "New messages are waiting." has the pager's Refresh: alone, with Older, and with Newer beside it.
  const waiting = async (page) => {
    await answers(page, { rows: [], more: true, now: Math.floor(Date.now() / 1000) });
    await tick(page);
    return page.evaluate(() => {
      const line = document.querySelector('.rz-comment-waiting'), refresh = [...document.querySelectorAll('nav.rz-pager > a')].find((a) => a.textContent === 'Refresh');
      return [line.textContent, line.querySelector('a').getAttribute('href') === refresh.getAttribute('href'), [...document.querySelectorAll('nav.rz-pager > a')].map((a) => a.textContent)];
    });
  };
  check('waiting: Refresh, where the pager has it alone', await waiting(page), ['New messages are waiting. Refresh', true, ['Refresh']]);
  await answers(page);
  await Promise.all([page.waitForNavigation(), page.click('.rz-comment-waiting a')]);
  check('waiting: its Refresh is this page again', [await page.$eval('h1', (h) => h.textContent), (await list(page)).pop()], ['The Gardens', 'I came in later.']);
  await page.$eval('nav.rz-pager', (nav) => { const a = nav.firstElementChild.cloneNode(true); a.removeAttribute('data-rz-refresh'); a.textContent = 'Newer'; a.setAttribute('href', 'village.php'); nav.append(a); });
  check('waiting: with Newer beside it', await waiting(page), ['New messages are waiting. Refresh', true, ['Refresh', 'Newer']]);

  // The Message of the Day has more than a page: ten comments and the line, which is not counted.
  await answers(page);
  await page.goto(base + 'motd.php');
  const motd = ['c3', 'c4', LINE, 'c5', 'c6', 'c7', 'c8', 'c9', 'c10', 'c11', 'c12'];
  check('the list has a page of ten comments and the line', await list(page), motd);
  const [now, last] = [Math.floor(Date.now() / 1000), await page.$eval('ul.rz-comments', (ul) => Number(ul.getAttribute('data-rz-feed-after')))];
  const comes = async (...ids) => { await answers(page, { rows: ids.map((id) => row(last + id, 'n' + id, now)), more: false, now }); await tick(page); };
  await comes(1);
  check('one comes in: ten comments, and the line', await list(page), [...motd.slice(1), 'n1']);
  await comes(2, 3);
  check('two more: the line is at the top now, over the first that is new', await list(page), [LINE, 'c6', 'c7', 'c8', 'c9', 'c10', 'c11', 'c12', 'n1', 'n2', 'n3']);
  await comes(4, 5);
  check('two more: still ten, under the line', await list(page), [LINE, 'c8', 'c9', 'c10', 'c11', 'c12', 'n1', 'n2', 'n3', 'n4', 'n5']);
  check('waiting: Refresh, with Older before it', await waiting(page), ['New messages are waiting. Refresh', true, ['Older', 'Refresh']]);
  check('no message and no error on any of the reader\'s pages', page.messages, []);
  await page.context().close();

  // A player who reads Real Time, and one who reads no time.
  for (const [account, name, shape] of [[REAL, 'Real Time', /^\[\d\d\/\d\d \d\d:\d\d[ap]m\]$/], [NONE, 'None', null]]) {
    page = await open(account);
    await page.goto(base + 'rock.php');
    const [there, count] = [await times(page), (await list(page)).filter((words) => words !== LINE).length];
    check(`${name}: what the page says`, [count, shape ? there.every((time) => shape.test(time)) && there.length === count : there.length], [3 + (account === NONE ? 1 : 0), shape ? true : 0]);
    await say('rock.php', `For ${name}.`);
    response = await tick(page);
    check(`${name}: a comment comes in, as the server says it`, [response.status(), (await list(page)).pop(), shape ? shape.test((await times(page)).pop()) : (await times(page)).length], [200, `For ${name}.`, shape ? true : 0]);
    const all = await times(page);
    await answers(page, { rows: [], more: false, now: Math.floor(Date.now() / 1000) + 5 * 86400 });
    await tick(page);
    check(`${name}: five days on by the server's time nothing changed`, await times(page), all);
    check(`${name}: no message, no error`, page.messages, []);
    await page.context().close();
  }

  // The moderation page, which has the same rows with a moderator's controls in them (staff_shell.py looks at the page itself).
  page = await open(STAFF);
  await page.goto(base + 'moderate.php');
  check('the moderation page: each comment has its controls, and nothing scrolls sideways at any width', [await page.$$eval('li.rz-comment', (all) => all.every((li) => li.querySelectorAll('.rz-comment-mod input[type=checkbox]').length === 1)), await sideways(page)], [true, []]);
  // A tap on a control is its own: Ban's never the name's or the box's, and a box is ticked by a tap anywhere on its row but on a link.
  for (const width of [320, 360, 390, 600]) {
    await page.setViewportSize({ width, height: 800 });
    const missed = await page.$$eval('.rz-comment-mod input[type=checkbox], .rz-comment-mod a', (all) => all.filter((e) => {
      e.scrollIntoView({ block: 'center' });
      const r = e.getBoundingClientRect();
      return [0.15, 0.5, 0.85].some((x) => [0.15, 0.5, 0.85].some((y) => !e.contains(document.elementFromPoint(r.left + r.width * x, r.top + r.height * y))));
    }).length);
    check(`${width}, the moderation page: a tap on a checkbox or Ban is its own`, missed, 0);
    check(`${width}, the moderation page: a tap anywhere else on a row is its box's`, await page.$$eval('.rz-mrow', (all) => all.filter((li) => {
      li.scrollIntoView({ block: 'center' });
      const r = li.getBoundingClientRect(), label = li.querySelector('label');
      return [0.02, 0.15, 0.3, 0.5, 0.7, 0.98].some((x) => [0.05, 0.5, 0.95].some((y) => { const at = document.elementFromPoint(r.left + r.width * x, r.top + r.height * y); return !at.closest('a') && at.closest('label') !== label; }));
    }).length), 0);
  }
  check('the moderation page: no message, no error', page.messages, []);
  await page.context().close();

  // With scripts off a comment is still posted, on each of the three.
  for (const viewport of [PHONE, DESK]) {
    await talker.setViewportSize(viewport);
    for (const address of Object.keys(PLACES)) {
      const words = `No script at ${viewport.width}.`;
      await say(address, words);
      check(`scripts off, ${viewport.width}, ${address}: a comment is posted, and the box is there again`, [(await list(talker)).pop(), await talker.$$eval(send, (all) => all.length), await talker.$$eval('.rz-talkplace h2', (all) => all.length)], [words, 1, 1]);
    }
  }
  check('scripts off: no message, no error', talker.messages, []);
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})().catch((e) => { console.error(e); process.exit(1); });
