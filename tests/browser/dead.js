// Maintenance task 62: the pages of the dead in Chromium. Run by dead.py, which installs the game, makes the players and
// serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node dead.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_DEAD_PICTURES;
const YSOLDE = 4;
const LOGIN = ['CrawlYsolde', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [690, 900], [768, 1024], [900, 800], [901, 800], [975, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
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
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': String(YSOLDE) });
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
    // The box of a post's three dots reaches into the card's padding, so that the dots end where the words do; nothing else of it may stand out.
    for (const dots of document.querySelectorAll('.rz-post-more')) dots.style.marginRight = '0';
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
    const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
    const main = document.querySelector('.rz-main');
    for (const e of main.querySelectorAll('*')) {
      if (shown(e) && !e.closest('select, svg') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline' && getComputedStyle(e).textOverflow !== 'ellipsis') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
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


  const me = await open();
  const go = (address) => (page) => page.goto(base + address);
  const press = (selector) => async (page) => Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]);
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const state = (fields, values = []) => [`UPDATE accounts SET ${fields} WHERE acctid=4`, values];
  const calm = [
    state("alive=0,hitpoints=0,soulpoints=50,gravefights=6,deathpower=40,badguy='',level=4,hauntedby='',resurrections=0,age=2,turns=0,goldinbank=1000,restorepage='shades.php'"),
    ["UPDATE accounts SET hauntedby='' WHERE acctid<>4", []],
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename='drinks'", []],
  ];
  const graveyard = go('graveyard.php');
  // A torment. Whoever the search finds, it is the one foe the drawings have (crawl-set.php's FOE), and before every press the foe
  // and the player have their points again (maintenance task 89b): one round takes neither the foe's 70 nor the player's 50, so a
  // win is always won, a loss always lost and a flight a flight. Only how many presses it takes is up to the dice.
  const WELL = 70, SOUL = 50;
  const against = async (page, health, soul) => {
    await set(page, ['FOE', [health]], state(`soulpoints=${soul}`));
    await page.goto(base + 'graveyard.php?op=fight');
  };
  const search = then(graveyard, press('form[action="graveyard.php?op=search"] button'), (page) => against(page, WELL, SOUL));
  const until = (button, health, soul) => async (page) => {
    await search(page);
    for (let turn = 0; turn < 200; turn++) {
      await against(page, health, soul);
      await press(`.rz-fightbar form button >> nth=${button}`)(page);
      if (await page.locator('.rz-fightbar:not(.rz-placebar)').count() === 0) return;
    }
    throw new Error('the torment did not end');
  };
  const win = until(0, 1, SOUL), loss = until(0, WELL, 1), flight = until(1, WELL, SOUL);
  const find = (name) => then(go('graveyard.php?op=haunt'), async (page) => page.fill('#name', name), press('.rz-find input[type=submit]'));
  const haunting = (works) => async (page) => {
    for (let turn = 0; turn < 60; turn++) {
      await set(page, ...calm, state('deathpower=140'));
      await find('Corwin')(page);
      await press('.rz-who button')(page);
      const headline = await page.locator('.rz-answer h2').first().textContent();
      if (headline.startsWith('You Haunted') === works) return;
    }
    throw new Error('the dice never came up');
  };
  const resurrect = then(async (page) => set(page, state('deathpower=150')), go('graveyard.php?op=enter'), press('form[action="newday.php?resurrection=true"] button'));
  const cases = {
    'shades': [go('shades.php')],
    'shades-silent': [go('shades.php'), [["DELETE FROM commentary WHERE section='shade'", []]]],
    'graveyard': [graveyard],
    'graveyard-none': [graveyard, [state('gravefights=0')]],
    'round': [then(search, async (page) => press('.rz-fightbar form button >> nth=0')(page))],
    'win': [win],
    'win-ready': [win, [state('deathpower=99')]],
    'loss': [loss],
    'flight': [flight],
    'tomb-0': [go('graveyard.php?op=enter'), [state('deathpower=0')]],
    'tomb-40': [go('graveyard.php?op=enter')],
    'tomb-140': [go('graveyard.php?op=enter'), [state('deathpower=140')]],
    'tomb-restored': [then(go('graveyard.php?op=enter'), press('form[action="graveyard.php?op=restore"] button'))],
    'tomb-cursed': [go('graveyard.php?op=restore'), [state('deathpower=1,soulpoints=10')]],
    'haunt-nobody': [find('Nobody At All'), [state('deathpower=140')]],
    'haunt-one': [find('Yeoman Corwin'), [state('deathpower=140')]],
    'haunt-several': [find('Cor'), [state('deathpower=140')]],
    'haunted': [haunting(true)],
    'haunt-failed': [haunting(false)],
    'resurrected': [resurrect],
  };
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(me, ...calm, ...queries);
    await me.setViewportSize({ width: 1280, height: 650 });
    await reach(me);
    const found = [];
    for (const [width, height] of SIZES) {
      await me.setViewportSize({ width, height });
      found.push(...(await wrong(me, width)).map((what) => `${width}: ${what}`));
      await picture(me, `${name}-${width}`);
    }
    await me.setViewportSize({ width: 1280, height: 650 });
    check(`${name}: nothing sideways, cut, broken, small or faint at fourteen sizes`, found, []);
  }

  // The first screens: what must be whole over the tabs (390 x 844, which begin at 791) and in the window (1280 x 650).
  const box = async (page, selector) => { const r = await page.locator(selector).first().boundingBox(); return r && [Math.round(r.y), Math.round(r.y + r.height)]; };
  const under = '.rz-next-ways > a >> nth=';
  const screens = [
    ['shades', go('shades.php'), { 390: [under + 0, under + 1, under + 2], 1280: [under + 0, under + 1, under + 2] }],
    ['graveyard', graveyard, { 390: ['.rz-next-ways button', '.rz-favor', '.rz-tomb a'], 1280: ['.rz-next-ways button', '.rz-favor', '.rz-tomb a'] }],
    ['round', then(search, press('.rz-fightbar form button >> nth=0')), { 390: ['.rz-fightbar button >> nth=0', '.rz-fightbar button >> nth=1'], 1280: ['.rz-fightbar button >> nth=0', '.rz-fightbar button >> nth=1'] }],
    ['win', win, { 390: ['.rz-answer', '.rz-next-ways button'], 1280: ['.rz-answer', '.rz-next-ways button'] }],
    ['loss', loss, { 390: ['.rz-answer', '.rz-next-ways a >> nth=0'], 1280: ['.rz-answer', '.rz-next-ways a >> nth=0'] }],
    ['tomb', go('graveyard.php?op=enter'), { 390: ['.rz-ware >> nth=0', '.rz-ware >> nth=1', '.rz-ware >> nth=2'], 1280: ['.rz-ware >> nth=0', '.rz-ware >> nth=1'] }],
    ['haunt', then(async (page) => set(page, state('deathpower=140')), find('Cor')), { 390: ['.rz-who >> nth=0', '.rz-who >> nth=1', '.rz-who >> nth=2'], 1280: ['.rz-who >> nth=0', '.rz-who >> nth=2'] }],
    ['haunted', haunting(true), { 390: ['.rz-answer', '.rz-people-links a >> nth=0', '.rz-people-links a >> nth=1'], 1280: ['.rz-answer', '.rz-people-links a >> nth=0', '.rz-people-links a >> nth=1'] }],
    ['resurrected', resurrect, { 390: ['.rz-daybar a'], 1280: ['.rz-daybar a'] }],
  ];
  for (const [name, reach, must] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(me, ...calm);
      await me.setViewportSize({ width, height });
      await reach(me);
      const edge = width === 390 ? await me.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
      const rects = [];
      for (const selector of must[width]) rects.push(await box(me, selector));
      const over = must[width].filter((_, n) => !rects[n] || rects[n][1] > edge);
      check(`${name} at ${width} x ${height}: ${must[width].map((s, n) => `${s} ${rects[n]}`).join('; ')} (over ${edge})`, over, []);
      if (pictures) await me.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // Without scripts: the same pages, and the presses go through.
  const bare = await open({ javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    await set(me, ...calm);
    for (const address of ['shades.php', 'graveyard.php', 'graveyard.php?op=enter', 'graveyard.php?op=haunt']) {
      await bare.goto(base + address);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${address.replace(/\W+/g, '-')}-${width}.png`, fullPage: true });
    }
    await search(bare);
    check(`torment at ${width}, no scripts: it begins`, await bare.locator('.rz-fightbar button').count(), 2);
    await set(me, ...calm);
    await bare.goto(base + 'graveyard.php?op=enter');
    await press('form[action="graveyard.php?op=restore"] button')(bare);
    check(`restore at ${width}, no scripts`, await bare.locator('.rz-answer h2').textContent(), 'Your Soul Is Restored');
    await set(me, ...calm, state('deathpower=140'));
    await find('Cor')(bare);
    await press('.rz-who button')(bare);
    check(`haunting at ${width}, no scripts: an answer`, await bare.locator('.rz-answer').count(), 1);
    await set(me, ...calm);
    await resurrect(bare);
    check(`resurrection at ${width}, no scripts`, (await bare.locator('h1').textContent()).trim(), 'Resurrected!');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-resurrected-${width}.png`, fullPage: true });
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
