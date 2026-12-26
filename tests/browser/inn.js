// Maintenance task 60: the inn, its drinks and its rooms in Chromium. Run by inn.py, which installs the game, makes the
// player and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may
// skip in CI"). node inn.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_INN_PICTURES;
const ROWAN = 4;
const LOGIN = ['CrawlRowan', 'Synthetic crawl player password'];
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
      if (shown(e) && !e.closest('select, svg') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    if (width <= 600) for (const e of main.querySelectorAll('a, button, summary, input:not([type=hidden]):not([type=radio]), label:has(> input[type=radio]), select')) {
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
    const texts = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) for (const word of texts.currentNode.data.matchAll(/[^\s-]+/g)) {
      if (!shown(texts.currentNode.parentElement)) continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, width);

  const rowan = await open();
  const go = (address) => (page) => page.goto(base + address);
  const press = (selector) => async (page) => Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]);
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  // The player as the drawings have them, before each case; a case's own queries follow.
  const pref = (name, value) => [`INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('drinks',?,4,?)`, [name, String(value)]];
  const calm = [
    ["UPDATE accounts SET gold=1457,goldinbank=3741,gems=6,hitpoints=73,maxhitpoints=96,turns=60,level=8,boughtroomtoday=0,loggedin=1,location='Degolburg',charm=3,race='Human',specialty='MP',bufflist='a:0:{}' WHERE acctid=4", []],
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename IN ('drinks','cedrikspotions','cities','dag')", []],
    ["DELETE FROM module_objprefs WHERE modulename='racedwarf'", []],
  ];
  const dwarf = ["UPDATE accounts SET location='Qexelcrag',race='Dwarf' WHERE acctid=4", []];
  const served = ["INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) SELECT 'racedwarf','drinks','servedkeg',drinkid,'1' FROM drinks WHERE active=1", []];
  const barkeep = go('inn.php?op=bartender');
  const drink = (n) => then(barkeep, press(`.rz-ware >> nth=${n} >> button`));
  const elixirs = go('runmodule.php?module=cedrikspotions&op=gems');
  const open_all = async (page) => page.evaluate(() => { for (const d of document.querySelectorAll('.rz-content details')) d.open = true; });
  const cases = {
    'inn': [go('inn.php')],
    'bar': [barkeep],
    'bar-drunk': [barkeep, [pref('drunkeness', 90)]],
    'bar-hard': [barkeep, [pref('harddrinks', 3), pref('drunkeness', 50)]],
    'bar-short': [barkeep, [['UPDATE accounts SET gold=100 WHERE acctid=4', []]]],
    'bar-unbought': [then(barkeep, press('a.rz-short-link')), [['UPDATE accounts SET gold=5 WHERE acctid=4', []]]],
    'drank-ale': [drink(0)],
    'drank-martini': [drink(1)],
    'drank-mule': [drink(2)],
    'dwarf-empty': [go('runmodule.php?module=racedwarf&op=ale'), [dwarf]],
    'dwarf': [go('runmodule.php?module=racedwarf&op=ale'), [dwarf, served]],
    'dwarf-drank': [then(go('runmodule.php?module=racedwarf&op=ale'), press('.rz-ware button')), [dwarf, served]],
    'elixirs': [elixirs],
    'elixirs-open': [then(elixirs, open_all)],
    'elixirs-short': [elixirs, [['UPDATE accounts SET gems=1 WHERE acctid=4', []]]],
    'elixir-drunk': [then(elixirs, press('.rz-ware button'))],
    'elixir-forgot': [then(elixirs, async (page) => page.locator('.rz-sure summary').first().click(), press('.rz-sure button'))],
    'room': [go('inn.php?op=room')],
    'room-bank-only': [go('inn.php?op=room'), [['UPDATE accounts SET gold=20 WHERE acctid=4', []]]],
    'room-poor': [then(go('inn.php?op=room'), press('a.rz-short-link')), [['UPDATE accounts SET gold=20,goldinbank=0 WHERE acctid=4', []]]],
    'room-paid': [go('inn.php?op=room'), [['UPDATE accounts SET boughtroomtoday=1 WHERE acctid=4', []]]],
  };
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(rowan, ...calm, ...queries);
    await rowan.setViewportSize({ width: 1280, height: 650 });
    await reach(rowan);
    const found = [];
    for (const [width, height] of SIZES) {
      await rowan.setViewportSize({ width, height });
      found.push(...(await wrong(rowan, width)).map((what) => `${width}: ${what}`));
      await picture(rowan, `${name}-${width}`);
    }
    await rowan.setViewportSize({ width: 1280, height: 650 });
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, found, []);
  }

  // The first screens: what must be whole over the tabs (390 x 844) and in the window (1280 x 650).
  const box = async (page, selector, nth = 0) => { const r = await page.locator(selector).nth(nth).boundingBox(); return r && [Math.round(r.y), Math.round(r.y + r.height)]; };
  // Seth's row is a button since maintenance task 64.
  const links = ['.rz-nav .rz-navitem >> visible=true >> nth=0', '.rz-nav .rz-navitem >> visible=true >> nth=6'];
  const screens = [
    ['inn', go('inn.php'), { 390: [...links, '.rz-inn-story >> nth=0'], 1280: links }],
    ['bar', barkeep, { 390: ['.rz-ware >> nth=0', '.rz-ware >> nth=1', '.rz-ware >> nth=2', '.rz-banknote'], 1280: ['.rz-ware >> nth=0', '.rz-ware >> nth=1', '.rz-ware >> nth=2'] }],
    ['drank', drink(0), { 390: ['.rz-answer', '.rz-ware button >> nth=0'], 1280: ['.rz-answer'] }],
    ['elixirs', elixirs, { 390: ['.rz-ware >> nth=0', '.rz-ware >> nth=1', '.rz-ware >> nth=2', '.rz-ware >> nth=3'], 1280: ['.rz-ware >> nth=0', '.rz-ware >> nth=1', '.rz-ware >> nth=2'] }],
    ['room', go('inn.php?op=room'), { 390: ['.rz-next button', '.rz-inn-bank button'], 1280: ['.rz-next button', '.rz-inn-bank button'] }],
  ];
  for (const [name, reach, must] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm);
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      const edge = width === 390 ? await rowan.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
      const rects = [];
      for (const selector of must[width]) {
        // The story's first line is the top of its first block.
        const rect = selector.startsWith('.rz-inn-story') ? await box(rowan, selector).then((r) => r && [r[0], r[0] + 28]) : await box(rowan, selector);
        rects.push(rect);
      }
      const over = must[width].filter((_, n) => !rects[n] || rects[n][1] > edge);
      check(`${name} at ${width} x ${height}: ${must[width].map((s, n) => `${s} ${rects[n]}`).join('; ')} (over ${edge})`, over, []);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // Without scripts: the same pages, and the presses go through.
  const bare = await open({ javaScriptEnabled: false });
  const headline = () => bare.locator('.rz-answer h2').textContent();
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    await set(rowan, ...calm);
    await bare.goto(base + 'inn.php');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-inn-${width}.png`, fullPage: true });
    await bare.goto(base + 'inn.php?op=bartender');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-bar-${width}.png`, fullPage: true });
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-ware button >> nth=0')]);
    check(`bar at ${width}, no scripts: an ale`, await headline(), 'Ale');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-drank-${width}.png`, fullPage: true });
    await bare.goto(base + 'runmodule.php?module=cedrikspotions&op=gems');
    await bare.click('.rz-sure summary >> nth=0');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-sure button >> nth=0')]);
    check(`elixirs at ${width}, no scripts: the question opens and Forgetfulness is drunk`, await headline(), 'A Forgetfulness Elixir');
    await bare.click('.rz-atonce summary');
    await bare.fill('#cedrik-gemcount', '2');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-atonce button')]);
    check(`elixirs at ${width}, no scripts: the box for more`, await headline(), 'A Charm Elixir');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-elixirs-${width}.png`, fullPage: true });
    await set(rowan, ...calm);
    await bare.goto(base + 'inn.php?op=room');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-room-${width}.png`, fullPage: true });
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-next button')]);
    check(`room at ${width}, no scripts: taken, and logged out`, /home\.php|index\.php|\/$/.test(new URL(bare.url()).pathname) && (await bare.locator('input[name=password]').count()) > 0, true);
    // Log in again for the next width.
    await bare.goto(base + 'home.php');
    await bare.fill('input[name=name]', LOGIN[0]);
    await bare.fill('input[name=password]', LOGIN[1]);
    await Promise.all([bare.waitForNavigation(), bare.press('input[name=password]', 'Enter')]);
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
