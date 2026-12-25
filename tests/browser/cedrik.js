// Maintenance task 61: a bribe and what it buys, Violet and Seth, and their chats in Chromium. Run by cedrik.py, which
// installs the game, makes the players and serves it (tap_targets.py's harness); CI has no browser, so this is a local check
// (CLAUDE.md, "No test may skip in CI"). node cedrik.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_CEDRIK_PICTURES;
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
      if (shown(e) && !e.closest('select, svg, input') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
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
  const calm = [
    ["UPDATE accounts SET gold=1457,goldinbank=3741,gems=6,hitpoints=73,maxhitpoints=96,turns=60,level=8,loggedin=1,location='Degolburg',charm=3,sex=0,marriedto=0,race='Human',specialty='MP',bufflist='a:0:{}',specialinc='',playerfights=3 WHERE acctid=4", []],
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename IN ('drinks','cedrikspotions','lovers','cities')", []],
    ["UPDATE accounts SET location=\"The Boar's Head Inn\" WHERE login='CrawlBrienne'", []],
    ["UPDATE accounts SET location='Degolburg' WHERE login IN ('CrawlMaren','CrawlCorwin')", []],
  ];
  const woman = ['UPDATE accounts SET sex=1 WHERE acctid=4', []];
  const married = ['UPDATE accounts SET marriedto=4294967295,charm=5 WHERE acctid=4', []];
  const bribe = go('inn.php?op=bartender&act=bribe');
  const offer = (label) => press(`.rz-content button[aria-label="${label}"]`);
  // A bribe he takes, or does not: tried until the dice say so (the dice are not held in a browser).
  const until = (label, wanted) => async (page) => {
    for (let n = 0; n < 60; n++) {
      await set(page, ['UPDATE accounts SET gems=6,gold=1457 WHERE acctid=4', []]);
      await bribe(page);
      await offer(label)(page);
      if ((await page.locator('.rz-answer h2').textContent()) === wanted) return;
    }
    throw new Error('never ' + wanted);
  };
  const worked = until('Offer 3 Gems', 'It Worked');
  const bought = (act) => then(worked, press(`.rz-inn-choices a[href*="act=${act}"]`));
  const upstairs = bought('listupstairs');
  const colors = bought('colors');
  const tried = then(colors, async (page) => { await page.fill('#input', '`^Gold and `@green'); await press('.rz-inn-try button')(page); });
  const specialty = bought('specialty');
  const flirt = go('runmodule.php?module=lovers&op=flirt');
  const attempt = (n) => then(flirt, press(`.rz-inn-tries button >> nth=${n}`));
  // A yes (charm enough) and a no (charm 0, tried until the dice refuse).
  const winner = then(async (page) => set(page, ['UPDATE accounts SET charm=15 WHERE acctid=4', []]), attempt(1));
  const loser = async (page) => {
    for (let n = 0; n < 60; n++) {
      await set(page, ["DELETE FROM module_userprefs WHERE userid=4 AND modulename='lovers'", []], ['UPDATE accounts SET charm=0 WHERE acctid=4', []]);
      await attempt(1)(page);
      if (await page.locator('.rz-answer-lost').count()) return;
    }
    throw new Error('never refused');
  };
  const chat = go('runmodule.php?module=lovers&op=chat');
  const elixirs = go('runmodule.php?module=cedrikspotions&op=gems');
  const cases = {
    'bribe': [bribe],
    'bribe-short': [bribe, [['UPDATE accounts SET gems=1,gold=100 WHERE acctid=4', []]]],
    'bribe-short-answer': [then(bribe, press('a.rz-inn-cant >> nth=0')), [['UPDATE accounts SET gems=1,gold=100 WHERE acctid=4', []]]],
    'bribe-worked': [worked],
    'bribe-gem-gone': [until('Offer 1 Gem', 'Your Gem Is Gone')],
    'bribe-gems-gone': [until('Offer 2 Gems', 'Your Gems Are Gone')],
    'bribe-gold-gone': [until('Offer 80 Gold', 'Your Gold Is Gone')],
    'upstairs': [upstairs],
    'upstairs-nobody': [upstairs, [["UPDATE accounts SET location='Elsewhere' WHERE login IN ('CrawlBrienne','CrawlMaren','CrawlCorwin')", []]]],
    'colors': [colors],
    'colors-tried': [tried],
    'specialty': [specialty],
    'switched': [then(specialty, press('.rz-inn-choices button >> nth=0'))],
    'violet': [flirt],
    'violet-won': [winner],
    'violet-lost': [loser],
    'violet-second': [then(winner, flirt)],
    'violet-married': [flirt, [married]],
    'violet-visited': [then(flirt, press('.rz-inn-visit button')), [married]],
    'seth': [flirt, [woman]],
    'seth-won': [winner, [woman]],
    'seth-lost': [loser, [woman]],
    'seth-second': [then(winner, flirt), [woman]],
    'seth-married': [flirt, [woman, married]],
    'seth-visited': [then(flirt, press('.rz-inn-visit button')), [woman, married]],
    'chat-seth': [chat],
    'chat-seth-answer': [then(chat, press('.rz-inn-choices a >> nth=0'))],
    'chat-violet': [chat, [woman]],
    'chat-violet-answer': [then(chat, press('.rz-inn-choices a >> nth=1')), [woman]],
    'elixirs-asking': [then(elixirs, async (page) => page.evaluate(() => { for (const d of document.querySelectorAll('.rz-sure')) d.open = true; }))],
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

  // The elixirs' two questions: their button stays where it was pressed.
  for (const width of [390, 1280]) {
    await set(rowan, ...calm);
    await rowan.setViewportSize({ width, height: width === 390 ? 844 : 650 });
    await elixirs(rowan);
    for (const nth of [0, 1]) {
      const summary = rowan.locator('.rz-sure > summary').nth(nth);
      const before = await summary.boundingBox();
      await summary.click();
      const after = await summary.boundingBox();
      check(`elixirs at ${width}: question ${nth + 1} opens and its button stays`, [Math.round(after.x), Math.round(after.width)], [Math.round(before.x), Math.round(before.width)]);
    }
  }

  // The keys: 1 to 6 press the offers, as the buttons do.
  await set(rowan, ...calm);
  await rowan.setViewportSize({ width: 1280, height: 650 });
  await bribe(rowan);
  await Promise.all([rowan.waitForNavigation(), rowan.keyboard.press('1')]);
  check('key 1 offers one gem', ['It Worked', 'Your Gem Is Gone'].includes(await rowan.locator('.rz-answer h2').textContent()), true);
  await set(rowan, ...calm, ['UPDATE accounts SET gems=0 WHERE acctid=4', []]);
  await bribe(rowan);
  await Promise.all([rowan.waitForNavigation(), rowan.keyboard.press('3')]);
  check('key 3 with no gems is his answer', await rowan.locator('.rz-answer h2').textContent(), 'Not Enough Gems');

  // The first screens: what must be whole over the tabs (390 x 844) and in the window (1280 x 650).
  const box = async (page, selector, nth = 0) => { const r = await page.locator(selector).nth(nth).boundingBox(); return r && [Math.round(r.y), Math.round(r.y + r.height)]; };
  const all = async (page, selector) => page.$$eval(selector, (list) => list.filter((e) => e.checkVisibility()).map((e) => { const r = e.getBoundingClientRect(); return [Math.round(r.top), Math.round(r.bottom)]; }));
  const six = '.rz-inn-offers button, .rz-inn-offers a';
  const screens = [
    ['bribe', bribe, six, 6],
    ['bribe-worked', worked, '.rz-answer, .rz-inn-choices a', 4],
    ['bribe-failed', until('Offer 1 Gem', 'Your Gem Is Gone'), '.rz-answer, ' + six, 7, '.rz-answer, .rz-inn-offers:first-of-type button', 4],
    ['upstairs', upstairs, '.rz-who button >> first', 1],
    ['colors', colors, '.rz-colors li, .rz-inn-try input, .rz-inn-try button', 16],
    ['specialty', specialty, '.rz-inn-choices button', 2],
    ['violet', flirt, '.rz-inn-tries button', 7],
    ['violet-answer', winner, '.rz-answer', 1],
    ['chat', chat, '.rz-inn-choices a', 2],
  ];
  for (const [name, reach, must, count, desktop, desktopCount] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm);
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      const edge = width === 390 ? await rowan.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
      let rects;
      if (must.endsWith(' >> first')) rects = [await box(rowan, must.slice(0, -9))];
      else if (width === 1280 && desktop) rects = (await all(rowan, '.rz-answer, .rz-inn-offers button, .rz-inn-offers a')).slice(0, desktopCount);
      else rects = await all(rowan, must);
      const wanted = width === 1280 && desktop ? desktopCount : count;
      const first = rects.length ? Math.min(...rects.map((r) => r[0])) : null;
      const last = rects.length ? Math.max(...rects.map((r) => r[1])) : null;
      check(`${name} at ${width} x ${height}: ${rects.length} of ${wanted} from ${first} to ${last} (over ${edge})`, [rects.length, last <= edge], [wanted, true]);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // Without scripts: the same pages, and the presses go through.
  const bare = await open({ javaScriptEnabled: false });
  const headline = () => bare.locator('.rz-answer h2').textContent();
  const shot = async (name, width) => { if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true }); };
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    await set(rowan, ...calm);
    await until('Offer 3 Gems', 'It Worked')(bare);
    await shot('worked', width);
    await press('.rz-inn-choices a[href*="act=specialty"]')(bare);
    await shot('specialty', width);
    await press('.rz-inn-choices button >> nth=0')(bare);
    check(`specialty at ${width}, no scripts`, (await headline()).startsWith('Your New Specialty: '), true);
    await worked(bare);
    await press('.rz-inn-choices a[href*="act=colors"]')(bare);
    await bare.fill('#input', '`4red');
    await press('.rz-inn-try button')(bare);
    check(`colors at ${width}, no scripts`, await bare.locator('.rz-tried .colDkRed').textContent(), 'red');
    await shot('colors', width);
    await set(rowan, ...calm);
    await flirt(bare);
    await shot('violet', width);
    await press('.rz-inn-tries button >> nth=0')(bare);
    check(`violet at ${width}, no scripts: a wink`, await headline(), 'Wink');
    await shot('winked', width);
    await set(rowan, ...calm, married);
    await flirt(bare);
    await press('.rz-inn-visit button')(bare);
    check(`violet married at ${width}, no scripts`, await headline(), 'Visit');
    await set(rowan, ...calm);
    await chat(bare);
    await press('.rz-inn-choices a >> nth=1')(bare);
    check(`chat at ${width}, no scripts`, await headline(), 'Discuss Sports');
    await shot('chat', width);
    await set(rowan, ...calm);
    await elixirs(bare);
    // Clear of the phone's tab bar, which stands over the page's foot.
    const middle = (selector) => bare.locator(selector).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
    await middle('.rz-sure summary >> nth=1');
    await bare.click('.rz-sure summary >> nth=1');
    await shot('elixirs', width);
    await middle('.rz-sure[open] .rz-sure-ask button');
    await press('.rz-sure[open] .rz-sure-ask button')(bare);
    check(`elixirs at ${width}, no scripts: the question opens and the elixir is drunk`, await headline(), 'A Transmutation Elixir');
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
