// Maintenance task 69: The Crier's Board in Chromium. Run by board.py, which installs the game, makes the players and
// serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node board.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_BOARD_PICTURES;
const ROWAN = 4, MAREN = 5, BRANNOCK = 6, HESPERA = 7, WIDE = 8, GRUB = 9;
const LOGIN = ['CrawlBoard4', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [690, 900], [768, 1024], [900, 800], [901, 800], [975, 800], [1024, 768], [1280, 650], [1440, 900], [844, 390]];
const BOARD = 'runmodule.php?module=criersboard';
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const visit = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    // A refused press answers with 400, 404, 409 or 429, which the browser notes; nothing else may be said.
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of (400|404|409|429)/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    return page;
  };
  const open = async (options = {}) => {
    const page = await visit(options);
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGIN[0]);
    await page.fill('input[name=password]', LOGIN[1]);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': String(ROWAN) });
    return page;
  };
  const set = async (page, ...queries) => {
    const answer = await (await page.request.post(base + 'crawl-set.php', { data: queries })).text();
    if (answer !== 'ok') throw new Error(answer);
  };

  // Rows, each put as the board stores one. Ids are the test's own, so that a case can name them.
  const at = (ago) => new Date(Date.now() - ago * 1000).toISOString().slice(0, 19).replace('T', ' ');
  const notice = (id, author, words, ago, parent = 0, removed = 0) => ['INSERT INTO criersboard (noticeid,author,parent,notice,postdate,removed) VALUES (?,?,?,?,?,?)', [id, author, parent, words, at(ago), removed]];
  const follow = (who) => ['INSERT INTO criersboard_follows (follower,followed,followdate) VALUES (4,?,?)', [who, at(0)]];
  const block = (who) => ['INSERT INTO criersboard_blocks (blocker,blocked,blockdate) VALUES (4,?,?)', [who, at(0)]];
  const calm = [
    ['DELETE FROM criersboard', []], ['DELETE FROM criersboard_follows', []], ['DELETE FROM criersboard_blocks', []],
    ['DELETE FROM criersboard_reports', []], ['DELETE FROM criersboard_pins', []], ['DELETE FROM criersboard_audit', []],
    ['DELETE FROM module_userprefs WHERE modulename=\'criersboard\'', []],
    ['UPDATE accounts SET gold=1457,gems=6,turns=60,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,weapon=\'Broadsword\',armor=\'Chain Mail\',hashorse=1,level=8,dragonkills=0,alive=1,location=\'Degolburg\',specialinc=\'\',badguy=\'\',superuser=0 WHERE acctid=4', []],
    ['UPDATE accounts SET locked=0 WHERE acctid>3', []],
  ];
  // The drawings' three notices.
  const three = [
    notice(1, MAREN, 'Hunt tonight at dusk. The forest is thick with giants.', 720),
    notice(2, ROWAN, 'Selling nothing. Buying everything. Meet me at the well.', 3600),
    notice(3, HESPERA, 'Another dragon down. Drinks at the inn are on me.', 21600),
    notice(4, BRANNOCK, 'Good. My hammer was getting bored.', 60, 1),
  ];
  const many = [];
  for (let n = 1; n <= 26; n++) many.push(notice(100 + n, n % 2 ? MAREN : ROWAN, `Notice number ${n} on the board, pinned for the second page.`, 40000 - n * 100));
  const mine = [];
  for (let n = 1; n <= 26; n++) mine.push(notice(200 + n, ROWAN, `My notice number ${n}.`, 40000 - n * 100), notice(300 + n, MAREN, `A reply to number ${n}.`, 100, 200 + n));
  const long = 'W'.repeat(280);
  const wide = [
    notice(1, WIDE, long, 60), notice(2, WIDE, long, 30, 1), notice(3, ROWAN, long, 90), notice(4, WIDE, long, 20, 3),
    notice(5, ROWAN, 'Removed by staff, this one.', 500, 0, 9), notice(6, MAREN, 'Reported already.', 800),
    ['INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (6,4,?,?,0)', ['', at(10)]],
  ];
  const full = [notice(1, MAREN, 'A notice with no room for more.', 9000)];
  for (let n = 2; n <= 51; n++) full.push(notice(n, BRANNOCK, `Reply ${n - 1}.`, 9000 - n, 1));

  const picture = async (page, name) => {
    if (!pictures) return;
    await page.evaluate(() => { for (const img of document.querySelectorAll('img')) img.loading = 'eager'; });
    await page.waitForFunction(() => [...document.images].every((img) => img.complete));
    await page.screenshot({ path: `${pictures}/${name}.png` });
    await page.screenshot({ path: `${pictures}/${name}-whole.png`, fullPage: true });
  };

  // What is wrong with the page at this size: too wide, something cut, a word broken, a target too small, text too faint.
  const wrong = (page, width) => page.evaluate((width) => {
    const found = [];
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
    const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
    const main = document.querySelector('.rz-main');
    for (const e of main.querySelectorAll('*')) {
      // A post's dots stand 12px into the card's own edge (maintenance task 96).
      if (shown(e) && !e.closest('select, svg, input, textarea') && e.scrollWidth > e.clientWidth + (e.querySelector('.rz-post-more') ? 13 : 1) && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    if (width <= 600) for (const e of main.querySelectorAll('a, button, summary, input:not([type=hidden]), select, textarea')) {
      const rects = [...e.getClientRects()], w = Math.max(...rects.map((r) => r.width)), h = Math.max(...rects.map((r) => r.height));
      // A name in a row of the chat's and a link inside a sentence are running text, as tap_targets.py has them.
      if (e.matches('.rz-comment-name, .rz-boardcredit a, .rz-content p > a')) continue;
      if (shown(e) && (w < 43.9 || h < 43.9)) found.push(`small ${(e.textContent || e.name || e.value).trim().slice(0, 30)} ${Math.round(w)}x${Math.round(h)}`);
    }
    const parts = (color) => (color.match(/[\d.]+/g) || []).map(Number);
    const light = ([r, g, b]) => [r, g, b].map((v) => (v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4).reduce((sum, v, n) => sum + v * [0.2126, 0.7152, 0.0722][n], 0);
    const walk = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) {
      const e = walk.currentNode.parentElement;
      if (!walk.currentNode.textContent.trim() || !shown(e)) continue;
      let ground = e;
      while (ground && (parts(getComputedStyle(ground).backgroundColor)[3] ?? 1) < 1) ground = ground.parentElement;
      const [a, b] = [light(parts(getComputedStyle(e).color)), light(parts(getComputedStyle(ground).backgroundColor))];
      const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
      if (ratio < 4.5) found.push('faint ' + ratio.toFixed(2) + ' ' + walk.currentNode.textContent.trim().slice(0, 30));
    }
    const texts = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) for (const word of texts.currentNode.data.matchAll(/[^\s-]+/g)) {
      const parent = texts.currentNode.parentElement;
      // A word longer than a line, the stress case's, has to break.
      if (!shown(parent) || word[0].length > 20 || getComputedStyle(parent).hyphens === 'auto') continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, width);

  const rowan = await open();
  const go = (address) => (page) => page.goto(base + address);
  // A phone's fixed tabs cover the last pixels of a page: what is pressed is brought to the middle first.
  const center = async (page, selector) => page.locator(selector).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
  const press = (selector) => async (page) => { await center(page, selector); await Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]); };
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const board = go(BOARD);
  const following = go(BOARD + '&op=following');
  const replies = go(BOARD + '&op=replies');
  const yours = go(BOARD + '&op=yours');
  const typed = (selector, value) => async (page) => { await page.locator(selector).first().evaluate((e, v) => { e.removeAttribute('maxlength'); e.value = v; }, value); };
  const opened = (selector) => async (page) => { await center(page, selector); await page.locator(selector).first().click(); };
  const post = (words) => then(typed('#criersboard-notice', words), press('.rz-pin-foot button'));
  const reply = (words) => then(opened('.rz-reply-box summary'), typed('.rz-reply-box[open] textarea', words), press('.rz-reply-box[open] button'));
  const followPress = press('.rz-notice-acts button[aria-label^="Follow "]');
  const takeDownNotice = press('.rz-notice-acts button[aria-label="Take down your notice"]');
  const report = press('.rz-notice-acts button[aria-label^="Report the notice"]');
  const leave = then(board, press('.rz-wayout'));

  const cases = {
    'everyone': [board, three],
    'everyone-empty': [board],
    'everyone-page2': [go(BOARD + '&page=2'), many],
    'everyone-follow': [then(board, followPress), three],
    'everyone-already': [then(board, followPress, followPress), three],
    'everyone-wide': [board, wide],
    'everyone-full': [board, full],
    'everyone-low': [board, [...three, ['UPDATE accounts SET level=2 WHERE acctid=4', []]]],
    'everyone-dead': [board, [...three, ['UPDATE accounts SET alive=0 WHERE acctid=4', []]]],
    'following': [following, [...three, follow(MAREN), follow(WIDE), follow(HESPERA)]],
    'following-none': [following, three],
    'replies': [replies, mine],
    'replies-page2': [go(BOARD + '&op=replies&page=2'), mine],
    'replies-none': [replies],
    'replies-count': [board, [...three, notice(9, MAREN, 'Meet you there.', 30, 2)]],
    'yours': [yours, [...three, notice(9, MAREN, 'Meet you there.', 30, 2)]],
    'yours-wide': [yours, wide],
    'yours-none': [yours],
    'reply-open': [then(board, opened('.rz-reply-box summary')), three],
    'pinned': [then(board, post('Lost: one goat. Answers to Gerald.'))],
    'replied': [then(board, reply('Seen it by the well.')), three],
    'refused-post': [then(board, post('x'.repeat(281))), three],
    'refused-reply': [then(go(BOARD + '&page=2'), reply('x'.repeat(281))), many],
    'refused-limit': [then(board, post('The sixth.')), [...three, ...Array(5).fill(0).map(() => ['INSERT INTO criersboard_pins (author,pindate) VALUES (4,?)', [at(1)]])]],
    'takedown': [then(yours, takeDownNotice), [notice(2, ROWAN, long, 60), notice(3, MAREN, 'One.', 30, 2), notice(4, BRANNOCK, 'Two.', 20, 2), notice(5, ROWAN, 'Mine.', 10, 2)]],
    'takendown': [then(yours, takeDownNotice, press('.rz-askbar button')), [notice(2, ROWAN, 'Gone now.', 60)]],
    'report': [then(board, report), three],
    'report-wide': [then(board, report), wide],
    'report-refused': [then(board, report, typed('#criersboard-reason', 'x'.repeat(101)), press('.rz-daybar button')), three],
    'reported': [then(board, report, press('.rz-daybar button')), three],
    'blocked': [go(BOARD + '&op=blocked'), [block(MAREN), block(WIDE)]],
    'blocked-none': [go(BOARD + '&op=blocked')],
    'notices': [go(BOARD + '&op=notices&id=' + WIDE), wide],
    'notices-maren': [go(BOARD + '&op=notices&id=' + MAREN), three],
    'bio': [go('bio.php?char=' + MAREN), three],
    'bio-own': [go('bio.php?char=' + ROWAN), [...three, notice(9, MAREN, 'Meet you there.', 30, 2)]],
    'left': [leave],
  };
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(rowan, ...calm, ...queries);
    await rowan.setViewportSize({ width: 1280, height: 900 });
    await reach(rowan);
    const found = [];
    for (const [width, height] of SIZES) {
      await rowan.setViewportSize({ width, height });
      found.push(...(await wrong(rowan, width)).map((what) => `${width}: ${what}`));
      await picture(rowan, `${name}-${width}`);
    }
    check(`${name}: nothing sideways, cut, broken, small or faint at thirteen sizes`, found, []);
  }

  // The first screens: what is whole over the tabs at the bottom, which begin at 791 of 844.
  const rects = async (page, selector, want) => {
    const loc = page.locator(selector);
    const found = [];
    for (let n = 0; n < Math.min(await loc.count(), want); n++) { const r = await loc.nth(n).boundingBox(); found.push([Math.round(r.y), Math.round(r.y + r.height)]); }
    return found;
  };
  const edgeOf = async (page, width, height) => width <= 600 ? page.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
  const screens = [
    ['everyone', board, three], ['following', following, [...three, follow(MAREN), follow(HESPERA)]],
    ['replies', replies, [notice(2, ROWAN, 'Selling nothing. Buying everything. Meet me at the well.', 3600), notice(4, BRANNOCK, 'Good. My hammer was getting bored.', 60, 2)]],
    ['yours', yours, three],
  ];
  for (const [name, reach, queries] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm, ...queries);
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      await rowan.evaluate(() => scrollTo(0, 0));
      const edge = await edgeOf(rowan, width, height);
      const [box, tabs, first, acts] = [await rects(rowan, '.rz-pin', 1), await rects(rowan, '.rz-boardtabs', 1), await rects(rowan, '.rz-notice', 1), await rects(rowan, '.rz-notice:first-child > .rz-comment-body > .rz-notice-acts', 1)];
      const bottom = acts[0]?.[1] ?? Infinity;
      check(`${name} at ${width} x ${height}: box ${JSON.stringify(box[0])}, tabs ${JSON.stringify(tabs[0])}, first notice ${JSON.stringify(first[0])}, its buttons ${JSON.stringify(acts[0])}, over ${edge}`, bottom <= edge, true);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // The board's tabs that list notices: 16px between the tabs and the first (maintenance task 91; 12px before).
  for (const [width, height] of [[320, 640], [390, 844], [601, 900], [1280, 800]]) {
    await rowan.setViewportSize({ width, height });
    await set(rowan, ...calm, ...three);
    await go(BOARD)(rowan);
    const under = await rowan.evaluate(() => Math.round(document.querySelector('.rz-notices > .rz-notice').getBoundingClientRect().top - document.querySelector('.rz-boardtabs').getBoundingClientRect().bottom));
    check(`the first notice at ${width}: ${under}px under the tabs`, under, 16);
  }

  // One player's notices: 16px between Follow and Block and the first of them (maintenance task 89b).
  for (const [width, height] of [[320, 640], [390, 844], [601, 900], [1280, 800]]) {
    await rowan.setViewportSize({ width, height });
    await set(rowan, ...calm, ...three);
    await go(BOARD + '&op=notices&id=' + MAREN)(rowan);
    const under = await rowan.evaluate(() => {
      const buttons = [...document.querySelectorAll('.rz-content button')].filter((b) => /^(Follow|Unfollow|Block)$/.test(b.textContent.trim())), first = document.querySelector('.rz-notice').getBoundingClientRect();
      return [buttons.length, Math.round(first.top - Math.max(...buttons.map((b) => b.getBoundingClientRect().bottom)))];
    });
    check(`one player's notices at ${width}: ${under[1]}px under Follow and Block`, under, [2, 16]);
  }

  // A refused notice and a refused reply on the second page open at the reason, the box on the first screen.
  const refused = [
    ['notice', then(board, post('x'.repeat(281))), three, '#criersboard-notice', 'label[for=criersboard-notice]'],
    ['notice on page 2', then(go(BOARD + '&page=2'), post('x'.repeat(281))), many, '#criersboard-notice', 'label[for=criersboard-notice]'],
    ['reply on page 2', then(go(BOARD + '&page=2'), reply('x'.repeat(281))), many, '.rz-reply-box[open] textarea', '.rz-reply-box[open] summary'],
  ];
  const opensThere = async (who, page) => {
    for (const [name, reach, queries, box, label] of refused) {
      await set(rowan, ...calm, ...queries);
      await page.setViewportSize({ width: 390, height: 844 });
      await reach(page);
      await page.waitForTimeout(300);
      const edge = await edgeOf(page, 390, 844);
      const at = async (selector) => page.locator(selector).first().evaluate((e) => [Math.round(e.getBoundingClientRect().top), Math.round(e.getBoundingClientRect().bottom)]);
      const [l, b, w] = [await at(label), await at(box), await at('#rz-board-answer')];
      const hash = await page.evaluate(() => location.hash);
      check(`a refused ${name}, ${who}: opened at ${hash}, the label ${l}, the box ${b}, the reason ${w}, over ${edge}`,
        [hash, l[0] >= 0 && b[0] >= 0 && b[1] <= edge && w[1] <= edge], ['#rz-board-answer', true]);
      if (pictures) await page.screenshot({ path: `${pictures}/refused-${name.replaceAll(' ', '-')}-${who.replace(' ', '-')}.png` });
    }
    // A new reply's page opens at it, Barnaby's line there.
    await set(rowan, ...calm, ...many);
    await page.goto(base + BOARD + '&page=2');
    await reply('There at dusk.')(page);
    await page.waitForTimeout(300);
    const edge = await edgeOf(page, 390, 844);
    const r = await page.locator('#rz-board-answer').evaluate((e) => [Math.round(e.getBoundingClientRect().top), Math.round(e.getBoundingClientRect().bottom), e.textContent.includes('Barnaby pins your note')]);
    check(`a reply on page 2, ${who}: opened at the reply ${r}, over ${edge}`, [r[0] >= 0 && r[1] <= edge, r[2]], [true, true]);
    if (pictures) await page.screenshot({ path: `${pictures}/replied-page2-${who.replace(' ', '-')}.png` });
  };
  await opensThere('scripts', rowan);
  await set(rowan, ...calm, ...three);
  await leave(rowan);
  check('leaving: the line over the map', await rowan.locator('.rz-parting').count(), 1);

  // Without scripts, in a second browser, whose sign-in ends the first one's.
  const bare = await open({ javaScriptEnabled: false });
  await opensThere('no scripts', bare);
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    for (const [name, address] of [['everyone', BOARD], ['following', BOARD + '&op=following'], ['replies', BOARD + '&op=replies'], ['yours', BOARD + '&op=yours'], ['blocked', BOARD + '&op=blocked']]) {
      await set(rowan, ...calm, ...three, follow(MAREN), block(GRUB), notice(9, MAREN, 'Meet you there.', 30, 2));
      await bare.goto(base + address);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true });
      check(`${name} at ${width}, no scripts: nothing sideways`, await bare.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    }
    await set(rowan, ...calm, ...three);
    await bare.goto(base + BOARD);
    await post('Pinned with no scripts.')(bare);
    check(`a notice at ${width}, no scripts: pinned`, (await bare.locator('.rz-donenote').textContent()).startsWith('Barnaby reads your notice'), true);
    await reply('A reply with no scripts.')(bare);
    check(`a reply at ${width}, no scripts: sent`, await bare.locator('#rz-board-answer .rz-reply-text').textContent(), 'A reply with no scripts.');
    await followPress(bare);
    check(`Follow at ${width}, no scripts`, await bare.locator('.rz-boardline span').textContent(), 'You now follow Page Maren.');
    await bare.goto(base + BOARD + '&op=yours');
    await takeDownNotice(bare);
    await press('.rz-askbar button')(bare);
    check(`Take Down at ${width}, no scripts`, await bare.locator('.rz-donenote').textContent(), 'Barnaby pulls your notice down and pockets the nail.');
    await bare.goto(base + BOARD);
    await report(bare);
    await bare.fill('#criersboard-reason', 'Too loud.');
    await press('.rz-daybar button')(bare);
    check(`Report at ${width}, no scripts`, await bare.locator('.rz-donenote').textContent(), 'Reported. Staff will look at it.');
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
