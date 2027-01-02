// Maintenance task 57: a player's page and the lists of players, in Chromium. Run by players.py, which installs the game, makes the
// players and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node players.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_PLAYERS_PICTURES;
const STAFF = 1, ROWAN = 4, MAREN = 5, ALARIC = 10, BRIENNE = 14, WYSTAN = 15;
const LOGINS = { [STAFF]: ['CrawlAdmin', 'Synthetic crawl admin password'], [ROWAN]: ['CrawlRowan', 'Synthetic crawl player password'] };
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const visit = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of 409/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    return page;
  };
  const open = async (account, options = {}) => {
    const page = await visit(options);
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGINS[account][0]);
    await page.fill('input[name=password]', LOGINS[account][1]);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': String(account) });
    return page;
  };
  const set = async (page, ...queries) => {
    const answer = await (await page.request.post(base + 'crawl-set.php', { data: queries })).text();
    if (answer !== 'ok') throw new Error(answer);
  };
  const setting = (name, value) => ['REPLACE INTO settings (setting,value) VALUES (?,?)', [name, String(value)]];
  const picture = async (page, name) => {
    if (!pictures) return;
    await page.evaluate(() => { for (const img of document.querySelectorAll('img')) img.loading = 'eager'; });
    await page.waitForFunction(() => [...document.images].every((img) => img.complete));
    await page.screenshot({ path: `${pictures}/${name}.png` });
    await page.screenshot({ path: `${pictures}/${name}-whole.png`, fullPage: true });
  };

  // What is wrong with the page at this size: too wide, something cut, a word broken, a target too small, text too faint, a picture not there.
  const wrong = (page, width) => page.evaluate((width) => {
    const found = [];
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
    const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
    const main = document.querySelector('.rz-main');
    // A post's dots stand 12px into the card's own edge (maintenance task 96).
    for (const e of main.querySelectorAll('*')) {
      if (shown(e) && !e.closest('select, svg') && e.scrollWidth > e.clientWidth + (e.querySelector('.rz-post-more') ? 13 : 1) && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    if (width <= 600) for (const e of main.querySelectorAll('a, button, input:not([type=hidden]), select')) {
      // A link in a line of words has its padding round it.
      const rects = [...e.getClientRects()], w = Math.max(...rects.map((r) => r.width)), h = Math.max(...rects.map((r) => r.height));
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
    // No word is broken in two; one with a hyphen may break after it. The longest name has one of ten letters, wider than its
    // place in the title at 320 and beside the envelope just over 600 and 900 pixels.
    const texts = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) for (const word of texts.currentNode.data.matchAll(/[^\s-]+/g)) {
      if (!shown(texts.currentNode.parentElement) || texts.currentNode.parentElement.closest('select') || (word[0] === 'Uncommonly' && [320, 601, 901].includes(width))) continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    const rows = [...main.querySelectorAll('.rz-people > li')].map((li) => li.getBoundingClientRect());
    if (rows.length > 1 && (Math.abs(rows[0].top - rows[1].top) < 1) !== (width > 600)) found.push('rows side by side: ' + (Math.abs(rows[0].top - rows[1].top) < 1));
    const strip = document.querySelector('.rz-strip');
    if (strip && document.querySelector('.rz-main-player') && !document.querySelector('.rz-main-menu')) {
      const panel = document.querySelector('.rz-character').getBoundingClientRect().top < main.getBoundingClientRect().bottom;
      if ((strip.getBoundingClientRect().height > 0) !== (width > 600 && width <= 900) || panel !== (width > 900)) found.push('the strip and the panel');
    }
    return [...new Set(found)];
  }, width);
  const box = (page, selector, place = 0) => page.$$eval(selector, (all, place) => { const e = all.at(place); if (!e) return null; const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; }, place);
  const whole = async (page, selector, bottom) => page.$$eval(selector, (all, bottom) => all.filter((e) => e.getBoundingClientRect().bottom <= bottom).length, bottom);

  const rowan = await open(ROWAN), staff = await open(STAFF), visitor = await visit();
  const search = (words) => async (page) => {
    await page.goto(base + 'list.php');
    await page.fill('#rz-list-name', words);
    await Promise.all([page.waitForNavigation(), page.click('.rz-find [type=submit]')]);
  };
  const upstairs = async (page) => {
    // The bartender tells it after a bribe he takes.
    for (let n = 0; n < 40; n++) {
      await set(page, ['UPDATE accounts SET gems=60 WHERE acctid=4', []]);
      // One press pays (maintenance task 61).
      await page.goto(base + 'inn.php?op=bartender&act=bribe');
      await Promise.all([page.waitForNavigation(), page.click('.rz-content button[aria-label="Offer 3 Gems"]')]);
      if (await page.getByText('What can I do for you, kid?').count()) break;
    }
    await set(page, ['UPDATE accounts SET gems=6 WHERE acctid=4', []]);
  };
  const go = (address) => (page) => page.goto(base + address);
  const calm = [setting('crawl_lines', 0), ['UPDATE accounts SET playerfights=3 WHERE acctid=4', []], ["UPDATE accounts SET loggedin=0,pvpflag='2000-01-01 00:00:00' WHERE acctid IN (14,15)", []]];
  const attacked = async (page) => {
    await page.goto(base + 'pvp.php');
    await set(page, ['UPDATE accounts SET loggedin=1,laston=NOW() WHERE acctid=14', []]);
    await Promise.all([page.waitForNavigation(), page.click(`form[action$="name=${BRIENNE}"] button`)]);
    await set(page, ['UPDATE accounts SET loggedin=0 WHERE acctid=14', []]);
  };
  const cases = {
    'player': [rowan, go(`bio.php?char=${MAREN}`), 'Page Maren'],
    'player-own': [rowan, go(`bio.php?char=${ROWAN}`), 'Yeoman Rowan'],
    'player-plain': [rowan, go('bio.php?char=16'), 'Lady Isolde the Uncommonly Long-Winded'],
    'player-lines': [rowan, go(`bio.php?char=${MAREN}`), 'Page Maren', [setting('crawl_lines', 1)]],
    'player-staff': [staff, go(`bio.php?char=${MAREN}`), 'Page Maren'],
    'warriors': [rowan, go('list.php'), 'List Warriors'],
    'warriors-clan': [rowan, go('list.php?op=clan'), 'List Warriors'],
    'warriors-everyone': [rowan, go('list.php?page=1'), 'List Warriors'],
    'warriors-search': [rowan, search('maren'), 'List Warriors'],
    'warriors-nobody': [rowan, search('zzz <b>'), 'List Warriors'],
    'warriors-visitor': [visitor, go('list.php'), 'List Warriors'],
    'slay': [rowan, go('pvp.php'), 'Slay Other Players'],
    'slay-tired': [rowan, go('pvp.php'), 'Slay Other Players', [['UPDATE accounts SET playerfights=0 WHERE acctid=4', []], ['UPDATE accounts SET pvpflag=NOW() WHERE acctid=15', []]]],
    'slay-inn': [rowan, go('inn.php?op=bartender&act=listupstairs'), "Who's Upstairs", [], upstairs],
    'slay-refused': [rowan, attacked, 'PvP Combat!'],
    'fame': [rowan, go('hof.php'), 'Hall of Fame'],
    ...Object.fromEntries(['money', 'gems', 'charm', 'tough', 'resurrects', 'days'].map((op) => [`fame-${op}`, [rowan, go(`hof.php?op=${op}&subop=least&page=1`), 'Hall of Fame']])),
  };
  for (const [name, [page, reach, title, queries = [], first]] of Object.entries(cases)) {
    await set(rowan, ...calm, ...queries);
    if (first) await first(page);
    const found = [];
    // The page is the same at every size; only the window changes.
    await reach(page);
    const is = await page.$eval('h1', (h) => h.textContent.trim());
    if (is !== title) found.push(is);
    for (const [width, height] of SIZES) {
      await page.setViewportSize({ width, height });
      found.push(...(await wrong(page, width)).map((what) => `${width}: ${what}`));
      await picture(page, `${name}-${width}`);
    }
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, found, []);
  }

  // The first screens: what is whole over the tabs, and what is first to press.
  await set(rowan, ...calm);
  const screens = {};
  const firsts = {
    player: [`bio.php?char=${MAREN}&tab=honors`, '.rz-pagefacts > div', '.rz-profile-acts > .button', 2], warriors: ['list.php', '.rz-who', '.rz-who-mail', 4],
    slay: ['pvp.php', '.rz-who', '.rz-who .button', 1], fame: ['hof.php', '.rz-who', 'a.rz-who-text', 3],
  };
  for (const [name, [address, row, press, most]] of Object.entries(firsts)) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await rowan.setViewportSize({ width, height });
      await rowan.goto(base + address);
      const edge = width === 390 ? await rowan.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
      screens[`${name}-${width}`] = [await box(rowan, row), await box(rowan, press)];
      const seen = await whole(rowan, row, edge);
      check(`${name} at ${width} x ${height}: the first row ${screens[`${name}-${width}`][0]}, the first thing to press ${screens[`${name}-${width}`][1]}, ${seen} rows whole over ${edge}`,
        [width === 1280 || seen >= most, (await box(rowan, press))[1] <= edge], [true, true]);
    }
  }

  // Without scripts: the same pages, and what is on them still opens.
  const bare = await open(ROWAN, { javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    for (const [name, [address, row]] of Object.entries(firsts)) {
      await bare.goto(base + address);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png` });
      check(`${name} at ${width}, no scripts: its rows`, (await bare.locator(row).count()) > 1, true);
    }
  }
  await bare.goto(base + 'list.php');
  await bare.click('.rz-views a[href="list.php?page=1"]');
  check('no scripts: Everyone', [await bare.locator('.rz-who').count(), await bare.locator('.rz-views [aria-current]').textContent()], [14, 'Everyone (14)']);
  await bare.goto(base + 'hof.php');
  await bare.selectOption('#rz-hof-by', 'charm');
  await bare.click('.rz-find button');
  check('no scripts: a ranking', [bare.url().replace(base, ''), await bare.locator('.rz-fame-line').textContent()], ['hof.php?op=charm&subop=most&page=1', 'The most beautiful warriors in the land.']);
  await bare.click('.rz-who a >> nth=0');
  check('no scripts: a player', await bare.locator('.rz-profile').count(), 1);
  await bare.goto(base + 'pvp.php');
  await bare.click(`form[action$="name=${WYSTAN}"] button`);
  check('no scripts: Attack starts the fight', [await bare.locator('h1').textContent(), await bare.locator('.rz-fightbar').count()], ['PvP Combat!', 1]);
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
