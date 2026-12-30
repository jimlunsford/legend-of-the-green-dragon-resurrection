// Maintenance task 53: the forest's searches, a win, a loss and a flight, their keys and their first screens, in Chromium.
// Run by forest_page.py, which installs the game, prepares the crawl's three accounts and serves it (tap_targets.py's
// harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node forest-page.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const FOREST = base + 'forest.php', FIGHT = base + 'forest.php?op=fight';
const PLAYERS = { 1: ['CrawlAdmin', 'Synthetic crawl admin password'], 2: ['CrawlPlayer', 'Synthetic crawl player password'], 3: ['CrawlDead', 'Synthetic crawl player password'] };
const PHONE = { width: 390, height: 844 }, DESK = { width: 1280, height: 650 };
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const open = async (account, options = {}) => {
    const context = await browser.newContext({ viewport: DESK, ...options });
    const page = await context.newPage();
    page.messages = [];
    page.on('console', (m) => { if (/Content Security|Refused to/i.test(m.text())) page.messages.push(m.text()); });
    page.on('pageerror', (e) => page.messages.push(String(e)));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', PLAYERS[account][0]);
    await page.fill('input[name=password]', PLAYERS[account][1]);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': String(account) });
    page.sent = [];
    page.on('request', (r) => {
      if (r.method() !== 'POST') return;
      const fields = new URLSearchParams(r.postData() || '');
      page.sent.push([r.url().slice(base.length), fields.get('type'), fields.get('action_token')]);
    });
    return page;
  };
  // With a hold, a form that is sent is counted and goes nowhere: the page stays as it is.
  const hold = (page) => page.route('**/*', (route) => route.request().method() === 'POST' ? route.fulfill({ status: 204 }) : route.continue());
  const token = (page, key) => page.$eval(`[data-rz-key="${key}"]`, (b) => b.form.querySelector('input[name=action_token]').value);
  const settle = (page) => page.waitForTimeout(250);
  const box = (page, selector) => page.$eval(selector, (e) => { const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; });
  const wide = (page) => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  const shown = (page) => page.evaluate(() => location.href.slice(location.origin.length + 1).replace(/[?&]c=[0-9-]+$/, ''));
  // Every visible button and link of the story and of the bar over the tabs, that is less than 44px high or wide.
  const small = (page) => page.$$eval('.rz-content button, .rz-content a', (all) => all.filter((e) => e.getClientRects().length > 0 && (e.offsetWidth < 44 || e.offsetHeight < 44)).map((e) => e.textContent));
  // The one line of the page that says these words: the colors its words show in, and the color of the text it stands in
  // (maintenance task 83).
  const hues = (page, says) => page.evaluate((words) => {
    const lines = [...document.querySelectorAll('.rz-battle-line, .rz-answer > p, .rz-battle .rz-center')].filter((e) => e.textContent.includes(words) && !e.querySelector('.rz-center'));
    if (lines.length !== 1) return `${lines.length} lines say ${words}`;
    const found = new Set(), walk = document.createTreeWalker(lines[0], NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) if (walk.currentNode.data.trim() !== '') found.add(getComputedStyle(walk.currentNode.parentElement).color);
    return [[...found], getComputedStyle(lines[0].closest('.rz-answer, .rz-battle-log')).color];
  }, says);
  const plain = async (page, where, lines) => {
    const wrong = [];
    for (const says of lines) { const [found, own] = await hues(page, says); if (JSON.stringify(found) !== JSON.stringify([own])) wrong.push([says, found, own]); }
    check(`${where}: in the text color: ${lines.join(' / ')}`, wrong, []);
  };
  // How a card looks: its number, its edge, its number's color, and its portrait's.
  const card = (page, selector) => page.$eval(selector, (e) => {
    const root = getComputedStyle(document.documentElement), named = {};
    for (const name of ['border', 'foe', 'accent', 'muted', 'text']) { const probe = document.createElement('i'); probe.style.color = root.getPropertyValue(`--${name}`); document.body.append(probe); named[getComputedStyle(probe).color] = name; probe.remove(); }
    const value = e.querySelector('.rz-fighterbar-value'), portrait = getComputedStyle(e.querySelector('.rz-fighter-portrait')), track = e.querySelector('.rz-fighterbar-track');
    const wide = (selector) => { const piece = track.querySelector(selector); return piece === null ? 0 : piece.getBoundingClientRect().width; };
    return [value.textContent, named[getComputedStyle(e).borderTopColor], named[getComputedStyle(value).color], portrait.filter, wide('.rz-fighterbar-fill') > 0, wide('.rz-fighterbar-was') > 0];
  });
  // The fight pressed to its end, with its own button.
  const toTheEnd = async (page) => {
    for (let i = 0; i < 60; i++) {
      await Promise.all([page.waitForNavigation(), page.$eval('.rz-fightbar:not(.rz-placebar) button', (b) => b.click())]);
      if (await page.$('.rz-answer')) return;
    }
    throw new Error('the fight does not end');
  };
  // The widths at which the page scrolls sideways.
  const sideways = async (page) => {
    const found = [];
    for (const width of [320, 390, 600, 601, 768, 900, 901, 1024, 1152, 1280, 1440]) {
      await page.setViewportSize({ width, height: 800 });
      if (!(await wide(page))) found.push(width);
    }
    return found;
  };
  // A key follows its link, or presses its button once with the button's own token.
  const follows = async (page, where, key, address) => {
    await page.keyboard.press(key);
    await page.waitForNavigation({ timeout: 3000 }).catch(() => {});
    check(`${where}: ${key} leads to ${address}`, await shown(page), address);
  };
  // The same on a page that has to stay: the address is asked for and not shown.
  const asks = async (page, where, keys) => {
    const asked = [];
    const pattern = /\/(?:healer|village|news)\.php/;
    await page.route(pattern, (route) => { asked.push(route.request().url().slice(base.length).replace(/[?&]c=[0-9-]+$/, '')); route.fulfill({ status: 204 }); });
    for (const key of Object.keys(keys)) { await page.keyboard.press(key); await settle(page); }
    await page.unroute(pattern);
    check(`${where}: ${Object.keys(keys).join(', ')} for ${Object.values(keys).join(', ')}`, asked, Object.values(keys));
  };
  const presses = async (page, where, key, address, type) => {
    page.sent.length = 0;
    const own = await token(page, key.toUpperCase());
    await page.keyboard.press(key);
    await settle(page);
    check(`${where}: ${key} presses its button, once, with the button's own type and token`, page.sent, [[address, type, own]]);
  };

  // The forest at level 15: every search and the Green Dragon.
  let page = await open(1);
  await hold(page);
  const forest = () => page.goto(FOREST);
  for (const [key, type] of [['l', ''], ['L', ''], ['s', 'slum'], ['t', 'thrill'], ['*', 'suicide']]) { await forest(); await presses(page, 'the forest', key, 'forest.php?op=search', type); }
  await forest();
  await presses(page, 'the forest', 'g', 'forest.php?op=dragon', null);
  await forest();
  for (const [key, address] of [['h', 'healer.php'], ['r', 'village.php'], ['v', 'village.php']]) { await follows(page, 'the forest', key, address); await forest(); }
  page.sent.length = 0;
  await page.evaluate(() => { document.querySelector('[data-rz-key="L"]').click(); document.querySelector('[data-rz-key="S"]').click(); });
  await settle(page);
  check('the forest: a second search while the next page loads sends nothing', page.sent.map((s) => s[1]), ['']);
  page.sent.length = 0;
  await forest();
  await page.dblclick('[data-rz-key="T"]');
  await settle(page);
  check('the forest: a double click sends one form', page.sent.map((s) => s[1]), ['thrill']);
  check('the forest: nothing scrolls sideways at any width', await sideways(page), []);
  await page.setViewportSize(PHONE);
  check('the forest at 390: every button and link is 44px or more, no key badge shows', [await small(page), await page.$$eval('.rz-next .rz-key', (all) => all.filter((k) => k.getClientRects().length > 0).length)], [[], 0]);
  check('the forest: no message from the Content Security Policy, no error', page.messages, []);
  await page.context().close();

  // A win over a foe of the player's own level, on a wide screen and on a phone.
  page = await open(2);
  await page.goto(FIGHT);
  await toTheEnd(page);
  check('a win: its heading', await page.$eval('.rz-answer h2', (h) => h.textContent), 'You Have Slain Ettin Warrior!');
  check('a win: the foe has fallen, you have not', [(await card(page, '.rz-fighter-foe')).slice(0, 4), (await card(page, '.rz-fighter-player')).slice(1, 5)],
    [['0 / 84 · DEAD', 'border', 'muted', 'grayscale(1)'], ['border', 'text', 'none', true]]);
  let first = await box(page, '.rz-next-main');
  check(`1280 x 650, a win: the result ${await box(page, '.rz-answer')}, and Look for Something to Kill ${first} is whole`, first[1] <= DESK.height, true);
  check('1280, a win: the two links do not show, the menu has them', [await page.$eval('.rz-placebar', (e) => getComputedStyle(e).display), await page.$$eval('#rz-nav a', (all) => all.length > 1)], ['none', true]);
  await page.setViewportSize(PHONE);
  const [searches, links, tabs] = [await box(page, '.rz-next-ways'), await box(page, '.rz-placebar'), await box(page, '.rz-tabbar')];
  check(`390 x 844, a win: the result ${await box(page, '.rz-answer')}, the three searches ${searches} above the two links ${links}, over the tabs ${tabs}`,
    [await page.$$eval('.rz-next-ways button', (all) => all.length), searches[1] <= links[0], links[1] === tabs[0], tabs[1]], [3, true, true, 844]);
  check('390, a win: your own card does not show, the foe has one', await page.$$eval('.rz-fighter', (all) => all.map((e) => e.getClientRects().length > 0)), [false, true]);
  check('390, a win: every button and link is 44px or more', await small(page), []);
  await page.setViewportSize({ width: 390, height: 470 });
  check('390 x 470, a win: the two links stand in the page', await page.$eval('.rz-placebar', (e) => getComputedStyle(e).position), 'static');
  check('a win: nothing scrolls sideways at any width', await sideways(page), []);
  await page.setViewportSize(DESK);
  await asks(page, 'a win', { h: 'healer.php', r: 'village.php', v: 'village.php' });
  // One press from the win to the next fight; then away from it.
  page.sent.length = 0;
  const own = await token(page, 'L');
  await Promise.all([page.waitForNavigation(), page.keyboard.press('l')]);
  check('a win: one press of l begins the next fight', [page.sent, (await page.$$('.rz-fightbar:not(.rz-placebar)')).length], [[['forest.php?op=search', '', own]], 1]);
  await plain(page, 'a fight begun', ['You have encountered', 'first']);
  let failed = 0;
  for (let i = 0; i < 60 && !(await page.$('.rz-placebar')); i++) {
    if (!(await page.$('.rz-fightbar [data-rz-key="R"]'))) throw new Error('neither fled nor fighting');
    await Promise.all([page.waitForNavigation(), page.keyboard.press('r')]);
    if (!(await page.$('.rz-placebar')) && failed++ === 0) await plain(page, 'a flight that fails', ['You failed to flee your opponent!', 'You are too busy trying to run away']);
  }
  check('a flight: the forest with its story', await page.evaluate(() => [document.querySelector('h1').textContent, ...['You have successfully fled your opponent!', 'home to evil creatures'].map((t) => document.querySelector('main').innerText.includes(t))]), ['The Forest', true, true]);
  check('a flight: nothing scrolls sideways at any width', await sideways(page), []);
  await page.setViewportSize(PHONE);
  check('390, a flight: the two links stand over the tabs, every button and link is 44px or more', [(await box(page, '.rz-placebar'))[1] === (await box(page, '.rz-tabbar'))[0], await small(page)], [true, []]);
  await page.setViewportSize(DESK);
  await follows(page, 'a flight', 'h', 'healer.php');
  check('a win and a flight: no message, no error', page.messages, []);
  await page.context().close();

  // A loss, on a phone and on a wide screen.
  page = await open(3, { viewport: PHONE, isMobile: true, hasTouch: true });
  await page.goto(FIGHT);
  await toTheEnd(page);
  check('a loss: its heading', await page.$eval('.rz-answer-lost h2', (h) => h.textContent), 'You Have Been Slain by Ettin Warrior');
  check('a loss: your card is a fallen foe\'s, muted, gray and edged as every card, its bar empty but for the piece this round took; the foe\'s is not',
    [await card(page, '.rz-fighter-player'), (await card(page, '.rz-fighter-foe')).slice(1, 5)], [['0 / 96 · DEAD', 'border', 'muted', 'grayscale(1)', false, true], ['foe', 'text', 'none', true]]);
  await plain(page, 'a loss', ['All gold on hand has been lost!', '10 % of experience has been lost!', 'You may begin fighting again tomorrow.']);
  const gold = await box(page, '.rz-next-main'), bar = await box(page, '.rz-tabbar');
  check(`390 x 844, a loss: the gold button ${gold} is above the tabs ${bar}`, gold[1] <= bar[0], true);
  check('390, a loss: both sides have a card, every button and link is 44px or more', [await page.$$eval('.rz-fighter', (all) => all.map((e) => e.getClientRects().length > 0)), await small(page)], [[true, true], []]);
  check('a loss: no menu', await page.$('#rz-nav') === null, true);
  check('a loss: nothing scrolls sideways at any width', await sideways(page), []);
  await page.setViewportSize(DESK);
  first = await box(page, '.rz-next-main');
  check(`1280 x 650, a loss: the gold button ${first} is whole`, first[1] <= DESK.height, true);
  check('a loss: L and D are its two links', await page.$eval('script[data-rz-keys]', (s) => JSON.parse(s.dataset.rzKeys)), [['L', 'go', 'shades.php'], ['D', 'go', 'news.php']]);
  await asks(page, 'a loss', { d: 'news.php' });
  await follows(page, 'a loss', 'l', 'shades.php');
  check('a loss: no message, no error', page.messages, []);
  await page.context().close();

  // With scripts off a search is a press of its button all the same.
  page = await open(1, { javaScriptEnabled: false, viewport: PHONE });
  await page.goto(FOREST);
  await Promise.all([page.waitForNavigation(), page.click('button[data-rz-key="S"]')]);
  check('scripts off: Go Slumming begins a fight', [page.sent.map((s) => s.slice(0, 2)), (await page.$$('.rz-fightbar:not(.rz-placebar)')).length], [[['forest.php?op=search', 'slum']], 1]);
  check('scripts off: no message', page.messages, []);
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})().catch((e) => { console.error(e); process.exit(1); });
