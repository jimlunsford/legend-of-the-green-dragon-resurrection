// Maintenance tasks 55 and 96: the post and its buttons at four widths, the talk on a page that stays open, every kind of row on a page whose own
// text is green, and the three places to talk, in Chromium. Run by talk.py, which installs the game, prepares the accounts and what they said, and serves
// it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node talk.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const STAFF = 1, READER = 4, REAL = 5, NONE = 6, TALKER = 7, PRESSER = 10;
const LOGINS = { [STAFF]: 'CrawlAdmin', [READER]: 'CrawlReader', [REAL]: 'CrawlReal', [NONE]: 'CrawlNone', [TALKER]: 'CrawlTalker', [PRESSER]: 'CrawlPresser' };
const PHONE = { width: 390, height: 844 }, DESK = { width: 1280, height: 650 };
const PLACES = { 'gardens.php': ['In the Gardens', 'whispers'], 'rock.php': ['The Veterans', 'boasts'], 'inn.php?op=converse': ['At the Next Table', ''] };
const LINE = 'Before your last visit';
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
    page.on('console', (m) => page.messages.push(m.text()));
    page.on('pageerror', (e) => page.messages.push(String(e)));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGINS[account]);
    await page.fill('input[name=password]', account === STAFF ? 'Synthetic crawl admin password' : 'Synthetic crawl player password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': String(account) });
    return page;
  };
  // What a page's list says: each comment's words and its time, and the line.
  const list = (page) => page.$$eval('ul.rz-posts > li', (all) => all.map((li) => li.classList.contains('rz-comment') ? li.querySelector('.rz-comment-text').textContent.trim() : li.textContent.trim()));
  const times = (page) => page.$$eval('ul.rz-posts > li > .rz-comment-body > .rz-post-top time', (all) => all.map((time) => time.textContent));
  const dates = (page) => page.$$eval('ul.rz-posts > li > .rz-comment-body > .rz-post-top time', (all) => all.map((time) => Date.parse(time.getAttribute('datetime')) / 1000));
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
  const row = (id, words, date) => ({ id, class: 'rz-comment rz-post', html: "<span class='rz-comment-portrait rz-comment-portrait-none' aria-hidden='true'></span><div class='rz-comment-body'><div class='rz-post-top'><div class='rz-post-who'><div class='rz-comment-head'>"
    + `<span class='rz-comment-name'>Someone</span> <time class='rz-comment-time' datetime='${new Date(date * 1000).toISOString()}'>just now</time></div></div></div><div class='rz-comment-text'>${words}</div><div class='rz-post-acts'></div></div>` });
  const color = (page, selector) => page.$eval(selector, (e) => getComputedStyle(e).color);
  const token = (page, name) => page.evaluate((name) => { const e = document.createElement('i'); e.style.color = `var(${name})`; document.body.append(e); const c = getComputedStyle(e).color; e.remove(); return c; }, name);
  const box = (page, selector) => page.$eval(selector, (e) => { const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; });
  const send = '.rz-talkform input[type=submit]';
  const sideways = async (page) => {
    const found = [];
    for (const width of [320, 390, 600, 601, 768, 900, 901, 1024, 1152, 1280, 1366, 1440]) {
      await page.setViewportSize({ width, height: 800 });
      if (!(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))) found.push(width);
    }
    return found;
  };
  // The page's own buttons, links and boxes that are less than 44px high or wide, and the names a tap beside them would miss.
  const small = (page) => page.evaluate(() => {
    const found = [...document.querySelectorAll('.rz-content a, .rz-content button, .rz-content summary, .rz-content input:not([type=hidden])')].filter((e) => {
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

  // The post and its buttons (maintenance task 96), at four widths: the heart, See All, the dots with the keyboard, and a reply that is being
  // written while the feed comes in. Another player, without scripts, is the one who answers, likes and speaks.
  const other = await open(TALKER, { javaScriptEnabled: false, viewport: DESK });
  const speaks = async (words) => { await other.goto(base + 'clan.php'); await other.fill('#inputinsertcommentary', words); await Promise.all([other.waitForNavigation(), other.press('#inputinsertcommentary', 'Enter')]); };
  for (const [width, height] of [[320, 700], [390, 844], [768, 1024], [1366, 768]]) {
    const phone = width < 600;
    const page = await open(PRESSER, { viewport: { width, height }, hasTouch: phone });
    await page.goto(base + 'clan.php');
    // Its clock stands still, so that the feed asks when this says, and not of its own accord.
    await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1000));
    const post = async (words) => page.$$eval('ul.rz-posts > li.rz-post', (all, words) => '#' + all.find((li) => li.querySelector('.rz-comment-text').textContent.trim() === words).id, words);
    const [first, second] = [await post('The fire is lit.'), await post('Who keeps the door?')];
    const heart = (at) => page.$eval(`${at} > .rz-comment-body > .rz-post-acts > button.rz-post-act`, (b) => [b.value.split(':')[0], b.getAttribute('aria-pressed'), b.textContent, b.classList.contains('rz-liked'), getComputedStyle(b.querySelector('svg')).fill !== 'none', getComputedStyle(b).color]);
    const replies = (at) => page.$$eval(`${at} .rz-post-replies > li.rz-comment`, (all) => all.map((li) => li.querySelector('.rz-comment-text').textContent.trim()));
    const [GOLD, MUTED] = [await token(page, '--accent'), await token(page, '--muted')];
    await page.evaluate(() => { window.here = true; });
    const settled = (at) => page.waitForFunction((at) => !document.querySelector(at + ' [data-rz-sending]'), at);
    const press = async (at) => { await page.click(`${at} > .rz-comment-body > .rz-post-acts > button.rz-post-act`); await page.mouse.move(1, 1); await settled(at); return heart(at); };
    const liked = await heart(first);
    check(`${width}: a heart nobody pressed says Like`, liked, ['like', 'false', 'Like, Like', false, false, MUTED]);
    check(`${width}: pressed, it is filled and gold, with its count`, await press(first), ['unlike', 'true', 'Like, 1', true, true, GOLD]);
    check(`${width}: pressed again, it is as it was`, await press(first), ['like', 'false', 'Like, Like', false, false, MUTED]);
    check(`${width}: a reply's own heart too`, await (async () => { const at = `${first} .rz-post-replies > li.rz-comment`; await page.click(`${at} button.rz-post-act`); await settled(first); const on = await page.$eval(`${at} button.rz-post-act`, (b) => b.textContent); await page.click(`${at} button.rz-post-act`); await settled(first); return [on, await page.$eval(`${at} button.rz-post-act`, (b) => b.textContent)]; })(), ['Like, 1', 'Like, Like']);

    check(`${width}: three replies, the first and "See All 3 Replies"`, [await replies(first), await page.textContent(`${first} a.rz-post-all`)], [['By the door.'], 'See All 3 Replies']);
    await page.click(`${first} a.rz-post-all`);
    await page.waitForFunction((at) => document.querySelectorAll(at + ' .rz-post-replies > li.rz-comment').length === 3, first);
    check(`${width}: See All opens them in their place, and the focus goes to the first that came`, [await replies(first), await page.$$eval(`${first} a.rz-post-all`, (all) => all.length), await page.evaluate((at) => [...document.querySelectorAll(at + ' .rz-post-replies > li.rz-comment')].findIndex((li) => li.contains(document.activeElement)), first)], [['By the door.', 'And by the gate.', 'All night.'], 0, 1]);

    // The dots, by the keyboard alone.
    const dots = `${second} > .rz-comment-body > .rz-post-top > details.rz-post-more`;
    const at = () => page.evaluate(() => (document.activeElement.textContent || document.activeElement.getAttribute('aria-label') || document.activeElement.nodeName).trim() || document.activeElement.getAttribute('aria-label'));
    await page.focus(`${dots} > summary`);
    await page.keyboard.press('Enter');
    const opened = await page.$eval(dots, (d) => d.open);
    const reached = [];
    for (let n = 0; n < 3; n++) { await page.keyboard.press('Tab'); reached.push(await at()); }
    const menu = await page.$eval(`${dots} .rz-post-menu`, (m) => { const r = m.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth; });
    await page.keyboard.press('Escape');
    check(`${width}: the dots open with Enter, Tab goes through Follow, Block and Report This, and Escape closes them with the focus on the dots`,
      [opened, reached, menu, await page.$eval(dots, (d) => d.open), await page.evaluate((s) => document.activeElement === document.querySelector(s), `${dots} > summary`)], [true, ['Follow Talker', 'Block Talker', 'Report This'], true, false, true]);
    await page.click(`${dots} > summary`);
    await page.click(`${first} > .rz-comment-body > .rz-comment-text`);
    check(`${width}: a click beside an open menu closes it`, await page.$eval(dots, (d) => d.open), false);
    await page.click(`${first} > .rz-comment-body > .rz-post-top > details.rz-post-more > summary`);
    await page.click(`${dots} > summary`);
    check(`${width}: one menu at a time`, await page.$$eval('details.rz-post-more', (all) => all.filter((d) => d.open).length), 1);
    check(`${width}: nothing scrolls sideways with a menu open`, await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    if (phone) check(`${width}: every button, the menu's too, is a target of 44px`, (await small(page)).filter((words) => !words.startsWith('missed')), []);
    await page.keyboard.press('Escape');

    // A reply that is being written is left alone; the post it isn't about, the list and the ages go on.
    await page.click(`${second} > .rz-comment-body > .rz-post-acts > details.rz-post-reply > summary`);
    const field = `${second} input[name=reply]`;
    await page.clock.runFor(20);
    check(`${width}: the bubble's box has the focus`, await page.evaluate((s) => document.activeElement === document.querySelector(s), field), true);
    const words = `Written at ${width} while they talk`;
    await page.keyboard.type(words.slice(0, 12));
    const over = await page.evaluate((at) => { const [box, replies] = [document.querySelector(at + ' .rz-post-reply > form').getBoundingClientRect(), document.querySelector(at + ' .rz-post-replies')?.getBoundingClientRect()]; return [!replies || box.top >= replies.bottom, document.documentElement.scrollWidth <= innerWidth]; }, second);
    check(`${width}: the box stands under the replies, and nothing scrolls sideways`, over, [true, true]);
    if (phone) check(`${width}: the box and its button are targets of 44px`, (await small(page)).filter((words) => !words.startsWith('missed')), []);
    await speaks(`Said at ${width}.`);
    await other.click(`${second} > .rz-comment-body > .rz-post-acts > button.rz-post-act[value^=like]`).catch(() => other.click(`${second} > .rz-comment-body > .rz-post-acts > button.rz-post-act`));
    await other.click(`${first} > .rz-comment-body > .rz-post-acts > button.rz-post-act`);
    const held = [await heart(second), await replies(second)];
    const response = await tick(page);
    check(`${width}: the feed comes in: a post on top, the other's heart as it is now, and the post with the reply as it was`,
      [response.status(), (await list(page))[0], (await heart(first)).slice(0, 3), [await heart(second), await replies(second)]], [200, `Said at ${width}.`, ['like', 'false', 'Like, 1'], held]);
    check(`${width}: the words are there, and the focus`, await page.evaluate((s) => [document.querySelector(s).value, document.activeElement === document.querySelector(s)], field), [words.slice(0, 12), true]);
    await page.keyboard.type(words.slice(12));
    check(`${width}: the page is the one it was all along`, await page.evaluate(() => window.here), true);
    check(`${width}: no message in the console`, page.messages, []);
    await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
    const sent = await page.$$eval('.rz-post-replies > li.rz-comment', (all, words) => all.filter((li) => li.querySelector('.rz-comment-text').textContent.trim() === words).map((li) => { const r = li.getBoundingClientRect(); return ['#' + li.id === location.hash, r.top >= 0 && r.bottom <= innerHeight]; }), words);
    check(`${width}: sent, the page opens at the reply`, sent, [[true, true]]);
    check(`${width}: still no message`, page.messages, []);
    await other.click(`${first} > .rz-comment-body > .rz-post-acts > button.rz-post-act`);
    await page.context().close();
  }
  await other.context().close();

  // The three places: the first screen, the heading, the preview, the targets, and nothing sideways.
  let page = await open(READER);
  for (const [address, [heading, verb]] of Object.entries(PLACES)) {
    await page.setViewportSize(DESK);
    await page.goto(base + address);
    const [first, wide] = [await box(page, 'ul.rz-posts > li:first-child'), await box(page, send)];
    check(`1280 x 650, ${address}: the heading, the box and under it the newest post, which ends at ${first[1]} (Post ends at ${wide[1]})`, [wide[1] < first[0], first[1] <= DESK.height], [true, true]);
    check(`${address}: the heading first, then three posts with the line under the newest two`, [await page.$eval('.rz-talkplace h2', (h) => h.textContent), (await list(page)).indexOf(LINE), (await list(page)).length], [heading, 2, 4]);
    check(`${address}: the foot`, await page.$eval('.rz-talkfoot', (foot) => [[...foot.querySelectorAll('p, nav > a')].map((e) => e.textContent).join(' ').replace(/\s+/g, ' ').trim(), foot.querySelector('a').href]), ['Powered by Bonumark Stream', 'https://bonumark.org/']);
    await page.setViewportSize(PHONE);
    const [phone, tabs] = [await box(page, send), await box(page, '.rz-tabbar')];
    check(`390 x 844, ${address}: Post ends at ${phone[1]}, the tabs begin at ${tabs[0]}`, phone[1] <= tabs[0], true);
    check(`390, ${address}: every target is 44px or more, and a tap at a name's edge is the name's`, await small(page), []);
    // No tab leads to the talk since maintenance task 97, where Feed stands; its anchor is there still.
    check(`390, ${address}: Feed stands where Talk did`, await page.$$eval('.rz-tabbar a', (all) => all.map((a) => a.getAttribute('href')).filter((href) => href !== '#rz-nav' && href !== '#rz-map')), ['feed.php', '#rz-character', '#rz-more']);
    await page.evaluate(() => { location.hash = 'rz-talk'; });
    await page.waitForTimeout(150);
    check(`390, ${address}: the talk's anchor leads to the heading, whole and with nothing over it`, await page.$eval('.rz-talkplace h2', (h) => { const r = h.getBoundingClientRect(); return [r.top >= 0 && r.bottom <= innerHeight, document.elementFromPoint(r.left + 5, r.top + r.height / 2) === h]; }), [true, true]);
    await page.locator('#inputinsertcommentary').pressSequentially('Well `%met`0 all');
    check(`${address}: the preview has the words in the text color, a typed color as typed`,
      [await page.$eval('#previewtextinsertcommentary, [id^=previewtext]:not(:empty)', (e) => e.textContent.replace(/\s+/g, ' ').trim()), await color(page, '.rz-preview-words') === await token(page, '--text')],
      [`Farmboy Reader ${verb || 'says'}, "Well met all"`, true]);
    check(`${address}: nothing scrolls sideways at any width`, await sideways(page), []);
  }

  // Every kind of row on the village's page, in a green span, as the inn's pages are in a violet one.
  await page.setViewportSize(DESK);
  await page.goto(base + 'village.php');
  await page.$eval('ul.rz-posts', (ul) => { const span = document.createElement('span'); span.className = 'colLtGreen'; ul.replaceWith(span); span.append(ul); });
  const said = await list(page);
  check("the village: every kind of row, and the line over the player's own", said, ['In pink ink.', LINE, 'I did.', 'Who drew me?', 'The gates close.', 'Quietly.', 'hums a tune.', 'bows.', 'waves.', 'Good day.']);
  const rows = await page.$$eval('ul.rz-posts > li.rz-post', (all) => all.reverse().map((li) => {
    const name = li.querySelector('.rz-comment-name'), words = li.querySelector('.rz-comment-text'), clan = li.querySelector('.rz-comment-clan'), portrait = li.querySelector('.rz-comment-portrait');
    const css = (e) => e && getComputedStyle(e);
    return { name: css(name)?.color, words: css(words).color, style: css(words).fontStyle, tag: css(clan?.firstChild)?.color, border: css(clan)?.borderTopColor, left: css(li).borderLeftWidth, portrait: portrait && [Math.round(portrait.getBoundingClientRect().width), portrait.nodeName],
      inside: [...li.querySelectorAll('.rz-comment-name span, .rz-comment-text span, .rz-comment-tag span')].map((e) => css(e).color), head: li.querySelector('.rz-comment-head').textContent.replace(/\s+/g, ' ').trim() };
  }));
  const [TEXT, GOLD, GREEN, MUTED] = [await token(page, '--text'), await token(page, '--accent'), await token(page, '--health'), await token(page, '--muted')];
  // The game's own colors, as its classes have them.
  const code = async (name) => page.evaluate((name) => { const e = document.createElement('i'); e.className = name; document.body.append(e); const c = getComputedStyle(e).color; e.remove(); return c; }, name);
  const [PINK, NAME1, NAME2, CYAN, YELLOW, RED] = await Promise.all(['colLtMagenta', 'colLtGreen', 'colDkRed', 'colLtCyan', 'colLtYellow', 'colLtRed'].map(code));
  check('the page round the talk is green', await page.$eval('ul.rz-posts', (ul) => getComputedStyle(ul).color), NAME1);
  check('the words are in the text color in every row, a game master\'s muted', rows.map((r) => r.words), said.filter((words) => words !== LINE).reverse().map((words) => words === 'The gates close.' ? MUTED : TEXT));
  check("an emote's action and a game master's line are in italics", rows.map((r) => r.style === 'italic'), [false, true, true, true, false, true, false, false, false]);
  check("a name is in the text color, the player's own gold", rows.map((r) => r.name ?? null), [TEXT, TEXT, TEXT, TEXT, TEXT, null, TEXT, GOLD, TEXT]);
  check('a typed color, a name\'s own and a tag\'s own count', [rows[0].inside, rows[3].inside, rows[8].inside], [[NAME1, NAME2, PINK], [PINK], [PINK]]);
  check("a tag's letters are green, its border the rank's color", [rows[0], rows[1], rows[7]].map((r) => [r.tag, r.border]), [[GREEN, YELLOW], [GREEN, RED], [GREEN, CYAN]]);
  check('no bar at the left of any row', rows.map((r) => r.left), rows.map(() => '0px'));
  check('every portrait is 36px wide, an empty frame for no race, none for a game master', rows.map((r) => r.portrait), rows.map((r, n) => n === 5 ? null : [36, n === 6 ? 'SPAN' : 'IMG']));
  check('the head line: the name, the tag, the verb, the time, and no action beside the name', [rows[1].head, rows[4].head].map((head) => head.replace(/\d+[mh]$/, 'N')), ['Yeoman Talker EMBER N', 'Yeoman Talker EMBER whispers N']);
  for (const width of [320, 390, 600, 601, 768, 900, 901, 1024, 1152, 1280, 1440]) {
    await page.setViewportSize({ width, height: 800 });
    const heights = await page.$$eval('ul.rz-posts > li.rz-post:not(.rz-comment-game)', (all) => all.filter((li) => li.querySelector('.rz-comment-head').offsetHeight < 30 && li.querySelector('.rz-comment-text').offsetHeight < 30 && li.previousElementSibling).map((li) => Math.round(li.getBoundingClientRect().height)));
    // The village's talk stands beside its words since maintenance task 56, so where that column is narrowest a long name or line wraps.
    check(`${width}: a post with one line of words is as high as every other, ${[...new Set(heights)]}px (${heights.length} of 7)`, [heights.length >= ({ 320: 2, 601: 2, 901: 2 }[width] ?? 6), new Set(heights).size, heights[0] <= 104], [true, 1, true]);
  }
  await page.setViewportSize(PHONE);
  check('390, the village: a tap at a name\'s edge is the name\'s', (await small(page)).filter((words) => words.startsWith('missed') || /Talker|Reader|Rowan|Blob/.test(words)), []);
  check('the village: nothing scrolls sideways at any width', await sideways(page), []);

  // The gardens stay open while someone else whispers there.
  const talker = await open(TALKER, { javaScriptEnabled: false, viewport: PHONE });
  await page.setViewportSize(DESK);
  await page.goto(base + 'gardens.php');
  await page.$eval('ul.rz-posts', (ul) => {
    window.seen = [];
    window.first = ul.querySelector('time').firstChild;
    new MutationObserver((all) => all.forEach((m) => window.seen.push(m.type))).observe(ul, { childList: true, characterData: true, subtree: true });
  });
  check('the list is announced for what is added alone', await page.$eval('ul.rz-posts', (ul) => [ul.getAttribute('aria-live'), ul.getAttribute('aria-relevant')]), ['polite', 'additions']);
  const say = async (address, words) => {
    await talker.goto(base + address);
    await talker.fill('#inputinsertcommentary', words);
    await Promise.all([talker.waitForNavigation(), talker.press('#inputinsertcommentary', 'Enter')]);
  };
  await say('gardens.php', 'I came in later.');
  const before = await list(page);
  let response = await tick(page);
  const answer = await response.json();
  check("the feed's answer has the server's time, not the browser's", [Object.keys(answer), Math.abs(answer.now - Date.now() / 1000) < 60, answer.rows.length], [['rows', 'posts', 'gone', 'more', 'now'], true, 1]);
  check('a post comes in on top, with no mark and no line of its own', await list(page), ['I came in later.', ...before]);
  check('it says "just now"', (await times(page))[0], 'just now');
  check('it is the page\'s post, with the name a link and every button', await page.$eval('ul.rz-posts > li:first-child', (li) => [li.className, li.querySelector('.rz-comment-name').nodeName, li.querySelector('.rz-comment-verb').textContent, [...li.querySelectorAll('button')].map((b) => b.textContent)]),
    ['rz-comment rz-post', 'A', 'whispers', ['Follow Talker', 'Block Talker', 'Report This', 'Like, Like', 'Reply']]);

  // The times by the server's time in each answer, to the second.
  await page.evaluate(() => { window.seen.length = 0; window.first = document.querySelector('ul.rz-posts time').firstChild; });
  const when = await dates(page);
  for (const [seconds, says] of [[-5, 'just now'], [0, 'just now'], [59, 'just now'], [60, '1m'], [3599, '59m'], [3600, '1h'], [23 * 3600, '23h'], [86399, '23h'], [86400, '1d'], [3 * 86400, '3d']]) {
    const now = when[0] + seconds;
    await answers(page, { rows: [], posts: [], gone: [], more: false, now });
    await tick(page);
    check(`${seconds} seconds on by the server's time the newest says "${says}", the others their own`, await times(page), [says, ...when.slice(1).map((then) => age(now - then))]);
  }
  check('only the text that was there changed: nothing for a screen reader', await page.evaluate(() => [[...new Set(window.seen)], window.first === document.querySelector('ul.rz-posts time').firstChild]), [['characterData'], true]);
  check('the line stands where it stood, under what is new', (await list(page)).indexOf(LINE), 3);

  // "New messages are waiting." has a Refresh of its own: the row has none where scripts run.
  const waiting = async (page) => {
    await answers(page, { rows: [], posts: [], gone: [], more: true, now: Math.floor(Date.now() / 1000) });
    await tick(page);
    return page.evaluate(() => {
      const line = document.querySelector('.rz-comment-waiting');
      return [line.textContent, line.querySelector('a').getAttribute('href').split('&c=')[0], [...document.querySelectorAll('.rz-talkfoot nav.rz-pager > a')].map((a) => a.textContent), line.nextElementSibling.className];
    });
  };
  check('waiting: Refresh, over the foot', await waiting(page), ['New messages are waiting. Refresh', 'gardens.php?refresh=1', [], 'rz-talkfoot']);
  await answers(page);
  await Promise.all([page.waitForNavigation(), page.click('.rz-comment-waiting a')]);
  check('waiting: its Refresh is this page again', [await page.$eval('h1', (h) => h.textContent), (await list(page))[0]], ['The Gardens', 'I came in later.']);

  // The Message of the Day has more than a page: ten posts and the line, which is not counted.
  await answers(page);
  await page.goto(base + 'motd.php');
  const motd = ['c12', 'c11', 'c10', 'c9', 'c8', 'c7', 'c6', 'c5', LINE, 'c4', 'c3'];
  check('the list has a page of ten posts and the line', await list(page), motd);
  const [now, last] = [Math.floor(Date.now() / 1000), await page.$eval('ul.rz-posts', (ul) => Number(ul.getAttribute('data-rz-feed-after')))];
  const comes = async (...ids) => { await answers(page, { rows: ids.map((id) => row(last + id, 'n' + id, now)), posts: [], gone: [], more: false, now }); await tick(page); };
  await comes(1);
  check('one comes in: ten posts, and the line', await list(page), ['n1', ...motd.slice(0, -1)]);
  await comes(2);
  check('another: the line goes with the last that was old', await list(page), ['n2', 'n1', ...motd.slice(0, 8)]);
  await comes(3, 4);
  check('two more: still ten', await list(page), ['n4', 'n3', 'n2', 'n1', ...motd.slice(0, 6)]);
  check('waiting: Refresh, over the foot with Older', await waiting(page), ['New messages are waiting. Refresh', 'motd.php?refresh=1', ['Older'], 'rz-talkfoot']);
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
    check(`${name}: a comment comes in, as the server says it`, [response.status(), (await list(page))[0], shape ? shape.test((await times(page))[0]) : (await times(page)).length], [200, `For ${name}.`, shape ? true : 0]);
    const all = await times(page);
    await answers(page, { rows: [], posts: [], gone: [], more: false, now: Math.floor(Date.now() / 1000) + 5 * 86400 });
    await tick(page);
    check(`${name}: five days on by the server's time nothing changed`, await times(page), all);
    check(`${name}: no message, no error`, page.messages, []);
    await page.context().close();
  }

  // The moderation page, which has the same rows with a moderator's controls in them (staff_shell.py looks at the page itself).
  page = await open(STAFF);
  await page.goto(base + 'moderate.php?op=said');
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
      check(`scripts off, ${viewport.width}, ${address}: a comment is posted, and the box is there again`, [(await list(talker))[0], await talker.$$eval(send, (all) => all.length), await talker.$$eval('.rz-talkplace h2', (all) => all.length)], [words, 1, 1]);
    }
  }
  check('scripts off: no message, no error', talker.messages, []);
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})().catch((e) => { console.error(e); process.exit(1); });
